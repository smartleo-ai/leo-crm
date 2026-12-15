#!/bin/sh
# Company boards (Mike, 3 Dec 2026): a saved view the workspace's owner makes, such as the Pipeline before
# Launch or Capital Raise board on Opportunities, shows for everybody in the workspace. Relaticle keeps
# every saved view to the person who made it, so Ian could not see the boards Mike made. Everybody else's
# views stay their own. Anybody in the workspace may arrange a company board (collapse a column, change a
# filter), as it is the company's; only the person who made a view may delete it.
#
# Two changes to Relaticle 3.14.1: the scope that lists the views a person sees (`SavedView::visibleTo`)
# and the policy that guards them (`SavedViewPolicy`). Run once at build time, by the Dockerfile, as root.
# If a new Relaticle release has changed either file the build stops here, so the change is looked at
# again rather than lost without anybody knowing.
set -eu
cd /var/www/html

model=app/Models/SavedView.php
policy=app/Policies/SavedViewPolicy.php

perl -0pi -e 's/(->where\(\x27entity\x27, \$entity\)\n\s*)->whereBelongsTo\(\$user\);/$1->where(fn (Builder \$q) => \$q->whereBelongsTo(\$user)\n                ->orWhere(\x27user_id\x27, Workspace::query()->withoutGlobalScopes()->whereKey(\$workspaceId)->value(\x27user_id\x27)));/' "$model"
grep -q "orWhere('user_id', Workspace::query()" "$model" || { echo "company-views: SavedView::visibleTo has changed in this Relaticle release" >&2; exit 1; }

perl -0pi -e 's/(public function view\(User \$user, SavedView \$view\): bool\n    \{\n        return \$user->belongsToWorkspaceId\(\$view->workspace_id\)\n            && )\$view->user_id === \$user->getKey\(\);/$1(\$view->user_id === \$user->getKey()\n                || \$view->user_id === \\App\\Models\\Workspace::query()->withoutGlobalScopes()->whereKey(\$view->workspace_id)->value(\x27user_id\x27));/' "$policy"
perl -0pi -e 's/(public function delete\(User \$user, SavedView \$view\): bool\n    \{\n        return )\$this->view\(\$user, \$view\);/$1\$user->belongsToWorkspaceId(\$view->workspace_id)\n            && \$view->user_id === \$user->getKey();/' "$policy"
grep -q "Workspace::query()->withoutGlobalScopes()->whereKey(\$view->workspace_id)" "$policy" \
  && grep -A3 "public function delete" "$policy" | grep -q "user_id === \$user->getKey()" \
  || { echo "company-views: SavedViewPolicy has changed in this Relaticle release" >&2; exit 1; }

php -l "$model" >/dev/null && php -l "$policy" >/dev/null
echo "company-views: the owner's saved views show for everybody in the workspace"
