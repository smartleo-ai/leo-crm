#!/bin/sh
# Ian's sales table (ticket 238, Mike's go 16 Dec 2026). Two changes to Relaticle 3.14.1, run once at
# build time by the Dockerfile, as root:
#
# 1. The Opportunities list gets the worked out columns in `sales/SalesColumns.php` (Status, Days since
#    sign-up, Comms), hidden until a view shows them. The Sales table view does (`provision.php`).
# 2. Every record's Activity timeline lists its meetings too, beside its emails, notes and tasks, so the
#    Comms count opens on every communication in date order. Meetings were on their own tab only. Seen
#    with the same privacy as the Meetings tab (`VisibleMeetingScope`), and only with email on.
#
# If a new Relaticle release has changed either place the build stops here, so it is looked at again
# rather than lost without anybody knowing.
set -eu
H=${SALES_ROOT:-/var/www/html}
R=$H/app/Filament/Resources/OpportunityResource.php
T=$H/app/Models/Concerns/HasActivityTimeline.php

grep -q "SalesColumns::columns()" "$R" || perl -0pi -e "s{(RecordChipColumn::make\('name'\)\n\s*->label\(__\('Name'\)\)\n\s*->previewable\(\),)}{\$1\n                ...\\\\App\\\\Filament\\\\Leo\\\\SalesColumns::columns(),}" "$R"
grep -q "SalesColumns::columns()" "$R" || { echo "sales.sh: the Opportunities table has changed in this Relaticle release" >&2; exit 1; }

grep -q "fromRelation('meetings'" "$T" || perl -0pi -e "s{(\\\$timeline->fromRelation\('emails', new EmailTimelineSource\(auth\(\)->user\(\)\)\(\.\.\.\)\);)}{\$1\n\n            // Leo CRM: meetings in the timeline too (ticket 238), seen as the Meetings tab sees them.\n            if (method_exists(\\\$this, 'meetings')) {\n                \\\$viewer = auth()->user();\n                \\\$timeline->fromRelation('meetings', fn (RelatedModelSource \\\$source): RelatedModelSource => \\\$source\n                    ->event('starts_at', 'meeting.created')\n                    ->title(fn (\\\$meeting): string => \\\$meeting->title ?: 'Meeting')\n                    ->using(fn (\\\$query) => \\\$viewer instanceof \\\\App\\\\Models\\\\User\n                        ? \\\$query->withGlobalScope('visible', new \\\\Relaticle\\\\EmailIntegration\\\\Models\\\\Scopes\\\\VisibleMeetingScope(\\\$viewer))\n                        : \\\$query->whereRaw('1 = 0')));\n            }}" "$T"
grep -q "fromRelation('meetings'" "$T" || { echo "sales.sh: the activity timeline has changed in this Relaticle release" >&2; exit 1; }

if [ -z "${SALES_ROOT:-}" ]; then
  php -l "$R" >/dev/null && php -l "$T" >/dev/null && php -l "$H/app/Filament/Leo/SalesColumns.php" >/dev/null
fi
echo "sales.sh: Status, Days since sign-up and Comms on Opportunities; meetings on the timeline"
