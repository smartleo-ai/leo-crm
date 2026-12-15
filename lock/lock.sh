#!/bin/sh
# Registers LeoHouseFieldsServiceProvider (copied in by the Dockerfile): the fields the house writes deals
# by are locked to the workspace's owner (Mike, 4 Dec 2026). The build stops if Relaticle's provider list
# has changed, so the lock is never left out without anybody knowing. Run once at build time, as root.
set -eu
cd /var/www/html

providers=bootstrap/providers.php
perl -0pi -e 's/(\n    AppServiceProvider::class,\n)/$1    App\\Providers\\LeoHouseFieldsServiceProvider::class,\n/' "$providers"
grep -q 'LeoHouseFieldsServiceProvider::class' "$providers" || { echo "lock: bootstrap/providers.php has changed in this Relaticle release" >&2; exit 1; }
php -l app/Providers/LeoHouseFieldsServiceProvider.php >/dev/null && php -l "$providers" >/dev/null
echo "lock: the house's fields are kept to the workspace's owner"
