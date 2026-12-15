#!/bin/sh
# A person's Sector as a card under Highlights on their page (Mike, 4 Dec 2026), in place of Phone Number,
# which stays in Details beside it. Relaticle lists a person's Highlights in code (`ViewPeople::highlightNames`).
# The build stops if a Relaticle release has changed that list. Run once at build time, as root.
set -eu
cd /var/www/html
page=app/Filament/Resources/PeopleResource/Pages/ViewPeople.php
perl -pi -e "s/'custom_fields\.phone_number',/'custom_fields.sector',/" "$page"
grep -q "'custom_fields.sector'," "$page" || { echo "people-overview: ViewPeople's Highlights have changed in this Relaticle release" >&2; exit 1; }
php -l "$page" >/dev/null
echo "people-overview: Sector is a Highlight on a person's page"
