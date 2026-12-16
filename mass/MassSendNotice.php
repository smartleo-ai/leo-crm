<?php

declare(strict_types=1);

namespace App\Filament\Leo;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;

/**
 * Leo CRM: what a person sees around a mass email (Mike, 16 Dec 2026). Relaticle said only
 * "Mass email queued" for a few seconds, so nobody knew the emails go out a few at a time, how
 * long that takes, or that people with no address were left out. Patched in by `mass-send.sh`.
 */
final class MassSendNotice
{
    /** The line under the composer, before Send. */
    public static function hint(): string
    {
        [$hourly, $daily] = self::limits(null);

        return "Large sends go out a few at a time, up to {$hourly} an hour and {$daily} a day, so your sending address stays trusted. After you press Send you will see how long it will take.";
    }

    /** After Send: stays on screen until closed. */
    public static function queued(User $user, string $accountId, int $count, int $skipped): void
    {
        [$hourly, $daily] = self::limits($accountId);

        // Everything waiting on this address goes first, ours included.
        $waiting = max($count, Email::query()
            ->where('connected_account_id', $accountId)
            ->where('status', EmailStatus::QUEUED)
            ->count());

        $lines = [];
        $lines[] = $count === 1
            ? '1 email is in your outbox.'
            : "{$count} separate emails are in your outbox, one to each person.";
        $lines[] = "They go out at up to {$hourly} an hour and {$daily} a day, so your sending address stays trusted.";
        $lines[] = self::eta($waiting, $hourly, $daily);
        if ($skipped > 0) {
            $lines[] = $skipped === 1
                ? '1 person was left out because they have no email address.'
                : "{$skipped} people were left out because they have no email address.";
        }
        $lines[] = 'You can close this page. Each one is ticked off in the outbox as it leaves.';

        Notification::make()
            ->success()
            ->title('Your mass email is on its way')
            ->body(implode('<br>', array_map('e', $lines)))
            ->persistent()
            ->actions([
                Action::make('leo_outbox')
                    ->label('View outbox')
                    ->url(EmailInboxPage::getUrl(['tab' => 'outbox'], tenant: filament()->getTenant())),
            ])
            ->send();
    }

    /** The outbox cap was reached. Nothing was queued: the batch is all or nothing. */
    public static function full(User $user, int $count): void
    {
        $max = (int) config('email-integration.outbox.max_queued_per_user');
        $queued = Email::query()
            ->where('user_id', $user->getKey())
            ->where('status', EmailStatus::QUEUED)
            ->count();
        $room = max(0, $max - $queued);

        $lines = ["Nothing was sent. Your outbox holds at most {$max} emails waiting to go, and {$queued} are already waiting."];
        $lines[] = $room > 0
            ? "There is room for {$room} more, so send to {$room} people or fewer, or wait for the outbox to clear and send the rest then."
            : 'Wait for the outbox to clear, then send again.';

        Notification::make()
            ->danger()
            ->title("Could not send to {$count} people")
            ->body(implode('<br>', array_map('e', $lines)))
            ->persistent()
            ->send();
    }

    private static function eta(int $waiting, int $hourly, int $daily): string
    {
        if ($waiting <= $hourly) {
            return 'The last should go within the hour.';
        }
        if ($waiting <= $daily) {
            $hours = (int) ceil($waiting / $hourly);

            return "The last should go in about {$hours} hours.";
        }
        $days = (int) ceil($waiting / $daily);

        return "At {$daily} a day this takes about {$days} days to finish.";
    }

    /** @return array{0: int, 1: int} */
    private static function limits(?string $accountId): array
    {
        $account = $accountId === null ? null : ConnectedAccount::query()->find($accountId);
        $hourly = (int) ($account?->hourly_send_limit ?: config('email-integration.outbox.defaults.hourly_send_limit'));
        $daily = (int) ($account?->daily_send_limit ?: config('email-integration.outbox.defaults.daily_send_limit'));

        return [max(1, $hourly), max(1, $daily)];
    }
}
