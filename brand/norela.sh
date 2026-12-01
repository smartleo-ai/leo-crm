#!/bin/sh
# No second assistant inside the CRM. Relaticle ships its own, Rela, on every page, with no switch to
# turn it off; Leo is the assistant, reading and writing the CRM through its connection (Mike, 1 Dec
# 2026: "hide Rela"). So, at build time, the four places a person meets it are taken out:
#   - the Ask Rela button in the top bar, and the Chats list in the sidebar (their views emptied);
#   - the Ask anything box on Home (its form removed; the greeting and the rest of Home stay);
#   - the Ask Rela step of the Get started checklist.
# Run once by the Dockerfile, as root, after rebrand.sh.
set -eu
cd /var/www/html
V=packages/Chat/resources/views

echo '<div></div>' > $V/filament/app/chat-topbar-toggle-hook.blade.php
echo '<li hidden></li>' > $V/livewire/app/chat/chat-sidebar-nav.blade.php
perl -0777 -pi -e 's/\{\{-- Chat input --\}\}\s*<form \@submit\.prevent="submit\(\)".*?<\/form>//s' $V/filament/pages/dashboard.blade.php
perl -0777 -pi -e 's/\n\s*\$steps->addStep\(ActivationStep::AskRela->value.*?->completeIf\(.*?\);\n/\n/s' app/Onboarding/ActivationSteps.php

bad=""
grep -q "Ask anything" $V/filament/pages/dashboard.blade.php && bad="$bad dashboard"
grep -q "ActivationStep::AskRela->value" app/Onboarding/ActivationSteps.php && bad="$bad checklist"
grep -q "assistant_name" $V/filament/app/chat-topbar-toggle-hook.blade.php && bad="$bad topbar"
if [ -n "$bad" ]; then echo "norela: still there:$bad" >&2; exit 1; fi
php -l app/Onboarding/ActivationSteps.php >/dev/null
echo "norela: done"
