<?php

// The emails sent to many people at once from Leo CRM, newest first (Mike, 17 Dec 2026: "I wrote to the
// 20 prospects yesterday and sent it through our CRM mass emails why dont you know that"). Relaticle keeps
// each mass send as a batch and shows it only on its own pages; its API has no emails at all.
//
// POST /api/v1/leo/emails/sent, with the workspace's key and {"sender": "<email>"}, the person asking.
// Answers {"data": [{"subject", "sent_on", "to",
// "sent", "failed", "waiting", "replied"}]}, the last 25. Counts only: no address, no name, no words of any
// email. The key is Leo's own member of the workspace (`provision.php`), never the sender, so Leo says who is
// asking: the subject is given to the person who sent it, or where the sender lets the workspace read
// subjects; otherwise it is null. "replied" is how many of those conversations have had an
// email back that the CRM has synced, leaving out bounces.

declare(strict_types=1);

namespace App\Http\Controllers\Leo;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailBatch;

final readonly class SentEmailsController
{
    public const int MOST = 25;

    public function __invoke(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $workspace = (string) $user->currentWorkspace->getKey();
        $sender = mb_strtolower(trim((string) $request->input('sender')));
        $batches = EmailBatch::query()->with('user')->where('workspace_id', $workspace)->latest()->limit(self::MOST)->get();

        return response()->json(['data' => $batches->map(function (EmailBatch $batch) use ($sender, $workspace): array {
            // Counted from the emails themselves, whatever mailbox is connected today.
            $emails = Email::query()->withoutGlobalScopes()->where('workspace_id', $workspace)
                ->where('batch_id', $batch->getKey())->get(['id', 'status', 'sent_at', 'thread_id', 'privacy_tier']);
            $sent = $emails->filter(fn (Email $e): bool => $e->sent_at !== null);
            $mine = $sender !== '' && mb_strtolower((string) $batch->user?->email) === $sender;
            $open = $emails->isNotEmpty() && $emails->every(fn (Email $e): bool => $e->privacy_tier->showsSubject());

            return [
                'subject' => $mine || $open ? $batch->subject : null,
                'sent_on' => ($sent->min('sent_at') ?? $batch->created_at)?->toIso8601String(),
                'to' => $batch->total_recipients,
                'sent' => $sent->count(),
                'failed' => $emails->where('status', EmailStatus::FAILED)->count(),
                'waiting' => $emails->whereIn('status', [EmailStatus::QUEUED, EmailStatus::SENDING])->count(),
                'replied' => $this->replied($workspace, $sent->pluck('thread_id')->filter()->unique()->values()->all()),
            ];
        })->all()]);
    }

    /** @param  array<int, string>  $threads */
    private function replied(string $workspace, array $threads): int
    {
        if ($threads === []) {
            return 0;
        }

        return Email::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('workspace_id', $workspace)
            ->whereIn('thread_id', $threads)->where('direction', EmailDirection::INBOUND)
            ->whereDoesntHave('from', fn ($q) => $q->where('email_address', 'ilike', 'mailer-daemon@%')
                ->orWhere('email_address', 'ilike', 'postmaster@%'))
            ->distinct()->count('thread_id');
    }
}
