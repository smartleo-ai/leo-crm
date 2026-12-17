#!/bin/sh
# Registers LeoBulkServiceProvider (copied in by the Dockerfile): many people in one call (ticket 244).
# The build stops if what the bulk call leans on has changed in this Relaticle release, so it is never
# left out, or wrong, without anybody knowing. Run once at build time, as root.
set -eu
cd /var/www/html

providers=bootstrap/providers.php
grep -q 'LeoBulkServiceProvider::class' "$providers" || perl -0pi -e 's/(\n    AppServiceProvider::class,\n)/$1    App\\Providers\\LeoBulkServiceProvider::class,\n/' "$providers"
grep -q 'LeoBulkServiceProvider::class' "$providers" || { echo "bulk: bootstrap/providers.php has changed in this Relaticle release" >&2; exit 1; }
grep -q 'public function execute(User $user, array $data): People' app/Actions/People/CreatePeople.php \
  || { echo "bulk: CreatePeople has changed in this Relaticle release" >&2; exit 1; }
grep -q 'public function execute(User $user, People $people, array $data): People' app/Actions/People/UpdatePeople.php \
  || { echo "bulk: UpdatePeople has changed in this Relaticle release" >&2; exit 1; }
grep -q 'public function normalize(string $workspaceId, string $entityType, array $customFields' app/Support/CustomFields/CustomFieldInput.php \
  || { echo "bulk: CustomFieldInput has changed in this Relaticle release" >&2; exit 1; }
grep -q "SetApiWorkspaceContext::class, 'throttle:api', EnsureTokenHasAbility::class, SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class" routes/api.php \
  || { echo "bulk: the API's middleware has changed in this Relaticle release" >&2; exit 1; }
php -l app/Providers/LeoBulkServiceProvider.php >/dev/null && php -l app/Http/Controllers/Leo/PeopleBulkController.php >/dev/null && php -l "$providers" >/dev/null
echo "bulk: many people in one call"
