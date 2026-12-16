#!/bin/sh
# Mass email that tells people what is happening (Mike, 16 Dec 2026). Relaticle 3.14.1 said only
# "Mass email queued" for a few seconds. Now, from `mass/MassSendNotice.php`:
#
# 1. Before Send, the line under the composer gives the pace (per hour, per day).
# 2. After Send, a message that stays until closed: how many emails, the pace, roughly how long
#    the last one takes, and how many people were left out for having no email address.
# 3. A send past the outbox cap was a server error with nothing sent. Now it says so and how many
#    would fit. fly.toml raises the cap (EMAIL_MAX_QUEUED_PER_USER) so a send to everyone fits.
#
# The edits are exact text in `mass/patch.php`; if a Relaticle release moves it the build stops.
set -eu
H=${MASS_ROOT:-/var/www/html}
MASS_ROOT=$H php /opt/leo/mass-patch.php
if [ -z "${MASS_ROOT_TEST:-}" ]; then
  php -l "$H/packages/EmailIntegration/src/Livewire/EmailComposer.php" >/dev/null
  php -l "$H/app/Filament/Leo/MassSendNotice.php" >/dev/null
fi
