#!/bin/sh
# An Opportunities tab on each person's and company's page in Leo CRM, with New opportunity there
# (Mike, 2 Dec 2026). The two relation managers are copied in by the Dockerfile; this gives People
# the opportunities() relation Company already has (a person is a deal's contact), and lists the tab
# on both pages after Activity (person) and People (company). Run once at build, after mail.sh.
set -e
H=${DEALS_ROOT:-/var/www/html}
P=$H/app/Models/People.php
PR=$H/app/Filament/Resources/PeopleResource.php
CR=$H/app/Filament/Resources/CompanyResource.php

grep -q "function opportunities()" "$P" || perl -0pi -e 's{(\n    /\*\*\n     \* \@return MorphToMany<Task)}{\n    /** The deals this person is the contact on (Leo CRM). */\n    public function opportunities(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany\n    {\n        return \$this->hasMany(\\App\\Models\\Opportunity::class, "contact_id");\n    }\n$1}' "$P"

grep -q "OpportunitiesRelationManager" "$PR" || perl -0pi -e 's{(ActivityLogRelationManager::class,)}{$1\n            \\App\\Filament\\Resources\\PeopleResource\\RelationManagers\\OpportunitiesRelationManager::class,}' "$PR"
grep -q "OpportunitiesRelationManager" "$CR" || perl -0pi -e 's{(PeopleRelationManager::class,)}{$1\n            \\App\\Filament\\Resources\\CompanyResource\\RelationManagers\\OpportunitiesRelationManager::class,}' "$CR"

grep -q "function opportunities()" "$P" || { echo "deals.sh: People has no opportunities()" >&2; exit 1; }
grep -q "PeopleResource.RelationManagers.OpportunitiesRelationManager::class" "$PR" || { echo "deals.sh: person page not given the tab" >&2; exit 1; }
grep -q "CompanyResource.RelationManagers.OpportunitiesRelationManager::class" "$CR" || { echo "deals.sh: company page not given the tab" >&2; exit 1; }
if [ -z "$DEALS_ROOT" ]; then
  for f in "$P" "$PR" "$CR" $H/app/Filament/Resources/PeopleResource/RelationManagers/OpportunitiesRelationManager.php \
           $H/app/Filament/Resources/CompanyResource/RelationManagers/OpportunitiesRelationManager.php; do
    php -l "$f" >/dev/null
  done
fi
echo "deals.sh: Opportunities tab on person and company pages"
