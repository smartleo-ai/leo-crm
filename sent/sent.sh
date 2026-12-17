#!/bin/sh
# Registers LeoSentServiceProvider (copied in by the Dockerfile): Leo reads what was sent to many people.
# The build stops if what it leans on has changed in this Relaticle release, so it is never left out, or
# wrong, without anybody knowing. Run once at build time, as root, after `bulk.sh`.
set -eu
cd /var/www/html

providers=bootstrap/providers.php
grep -q 'LeoSentServiceProvider::class' "$providers" || perl -0pi -e 's/(\n    AppServiceProvider::class,\n)/$1    App\\Providers\\LeoSentServiceProvider::class,\n/' "$providers"
grep -q 'LeoSentServiceProvider::class' "$providers" || { echo "sent: bootstrap/providers.php has changed in this Relaticle release" >&2; exit 1; }
models=packages/EmailIntegration/src/Models
for field in "'workspace_id'" "'user_id'" "'subject'" "'total_recipients'"; do
  grep -q "$field" "$models/EmailBatch.php" || { echo "sent: EmailBatch has changed in this Relaticle release" >&2; exit 1; }
done
for field in "'batch_id'" "'thread_id'" "'sent_at'" "'direction'" "'privacy_tier'" "public function from()"; do
  grep -q "$field" "$models/Email.php" || { echo "sent: Email has changed in this Relaticle release" >&2; exit 1; }
done
grep -q 'public function showsSubject(): bool' packages/EmailIntegration/src/Enums/EmailPrivacyTier.php \
  || { echo "sent: EmailPrivacyTier has changed in this Relaticle release" >&2; exit 1; }
grep -q "SetApiWorkspaceContext::class, 'throttle:api', EnsureTokenHasAbility::class, SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class" routes/api.php \
  || { echo "sent: the API's middleware has changed in this Relaticle release" >&2; exit 1; }
php -l app/Providers/LeoSentServiceProvider.php >/dev/null && php -l app/Http/Controllers/Leo/SentEmailsController.php >/dev/null && php -l "$providers" >/dev/null
echo "sent: Leo reads what went out to many people"
