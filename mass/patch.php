<?php

// Leo CRM mass email patch (Mike, 16 Dec 2026), run by mass-send.sh at build time. Exact text
// replacements: if Relaticle has moved any of it, stop the build so it is looked at again.

$h = getenv('MASS_ROOT') ?: '/var/www/html';
$composer = "$h/packages/EmailIntegration/src/Livewire/EmailComposer.php";
$hint = "$h/packages/EmailIntegration/resources/views/components/composer-mass-send-outbox-hint.blade.php";

function leo_patch(string $file, string $done, string $old, string $new): void
{
    $text = file_get_contents($file);
    if (str_contains($text, $done)) {
        return;
    }
    if (substr_count($text, $old) !== 1) {
        fwrite(STDERR, "mass-send.sh: ".basename($file)." has changed in this Relaticle release\n");
        exit(1);
    }
    file_put_contents($file, str_replace($old, $new, $text));
}

// 1. A batch past the outbox cap threw OutboxFull out of sendMass: a server error, nothing sent.
leo_patch($composer, 'MassSendNotice::full(', <<<'OLD'
        resolve(SendEmailBatchAction::class)->execute(
            user: $this->authUser(),
            recipients: $recipients,
            payload: [
                'connected_account_id' => (string) $this->accountId,
                'subject' => (string) $this->subject,
                'body_html' => $bodyHtml,
                'attachments' => $attachmentPaths,
                'attachment_file_names' => $attachmentNames,
                'attachment_attributes' => $attachmentAttributes,
            ],
        );
OLD, <<<'NEW'
        try {
            resolve(SendEmailBatchAction::class)->execute(
                user: $this->authUser(),
                recipients: $recipients,
                payload: [
                    'connected_account_id' => (string) $this->accountId,
                    'subject' => (string) $this->subject,
                    'body_html' => $bodyHtml,
                    'attachments' => $attachmentPaths,
                    'attachment_file_names' => $attachmentNames,
                    'attachment_attributes' => $attachmentAttributes,
                ],
            );
        } catch (OutboxFull) {
            \App\Filament\Leo\MassSendNotice::full($this->authUser(), count($recipients));

            return;
        }
NEW);

// 2. Say what happens next, and keep saying it until it is closed.
leo_patch($composer, 'MassSendNotice::queued(', <<<'OLD'
        Notification::make()
            ->success()
            ->title(__('filament/emails/composer.notifications.mass_queued.title'))
            ->body(trans_choice('filament/emails/composer.notifications.mass_queued.body', count($recipients)))
            ->send();
OLD, <<<'NEW'
        \App\Filament\Leo\MassSendNotice::queued($this->authUser(), (string) $this->accountId, count($recipients), $result->skipped);
NEW);

// 3. The line under the composer gives the pace before anyone presses Send.
leo_patch($hint, 'MassSendNotice::hint()', <<<'OLD'
    {{ __('filament/emails/composer.mass_send.outbox_hint') }}
OLD, <<<'NEW'
    {{ \App\Filament\Leo\MassSendNotice::hint() }}
NEW);

// 4. Only an empty message had an error on screen. An empty subject, no recipients or no From
//    account failed in silence: Send did nothing and the window stayed open (Mike, 16 Dec 2026).
$view = "$h/packages/EmailIntegration/resources/views/livewire/email-composer.blade.php";
leo_patch($view, 'leo-composer-errors', <<<'OLD'
                    @error('bodyHtml')
                        <p class="px-4 pb-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
OLD, <<<'NEW'
                    @if ($errors->any())
                        <div class="leo-composer-errors px-4 pb-1">
                            @foreach ($errors->all() as $leoMessage)
                                <p class="text-sm font-medium text-danger-600 dark:text-danger-400">{{ $leoMessage }}</p>
                            @endforeach
                        </div>
                    @endif
NEW);

echo "mass-send.sh: mass email says how long it takes, who was left out, and when the outbox is full\n";
