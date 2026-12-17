#!/bin/sh
# Registers LeoSignInServiceProvider (copied in by the Dockerfile): Open CRM in Leo signs the person in,
# with no password (Mike, 17 Dec 2026). The build stops if Relaticle's provider list or its sign in
# action has changed, so the sign in is never left out without anybody knowing. Run once at build time,
# as root.
set -eu
cd /var/www/html

providers=bootstrap/providers.php
grep -q 'LeoSignInServiceProvider::class' "$providers" || perl -0pi -e 's/(\n    AppServiceProvider::class,\n)/$1    App\\Providers\\LeoSignInServiceProvider::class,\n/' "$providers"
grep -q 'LeoSignInServiceProvider::class' "$providers" || { echo "signin: bootstrap/providers.php has changed in this Relaticle release" >&2; exit 1; }
grep -q 'public function execute(User $user, AuthMethod $method, ?string $credentialId): string' app/Actions/Auth/BeginAuthentication.php \
  || { echo "signin: BeginAuthentication has changed in this Relaticle release" >&2; exit 1; }
php -l app/Providers/LeoSignInServiceProvider.php >/dev/null && php -l app/Http/Controllers/Leo/SignInController.php >/dev/null && php -l "$providers" >/dev/null
echo "signin: Open CRM in Leo signs the person in"
