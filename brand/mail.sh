#!/bin/sh
# Gmail in Leo CRM signs in through Leo's own Google registration, the one Leo already reads mail
# with, so it asks Google for the access Leo asks for and nothing more: gmail.modify (which covers
# reading), gmail.compose (drafts and sending) and calendar.events. Relaticle's own list asks for
# gmail.readonly and gmail.send instead, which that registration is not approved for, and would put
# Google's "unverified app" screen in front of every person connecting (Mike, 1 Dec 2026: "having
# all the emails under the person is the most fundamental part of a CRM for me").
#
# Sending from the CRM is the person sending, by their own hand, one email or a group (Mike, 1 Dec
# 2026: "not allowing me to send email from the CRM ... is not the same as Leo sending emails"), so
# gmail.compose counts as send permission here, and Outlook keeps Relaticle's Mail.Send. Leo itself
# still only drafts. Run once at build, after rebrand.sh.
set -e
R=/var/www/html/packages/EmailIntegration/src/Controllers/RedirectController.php
C=/var/www/html/packages/EmailIntegration/src/Controllers/CallbackController.php

perl -0pi -e "s{'https://www\.googleapis\.com/auth/gmail\.readonly',\s*'https://www\.googleapis\.com/auth/gmail\.send',\s*'https://www\.googleapis\.com/auth/calendar\.events',}{'https://www.googleapis.com/auth/gmail.modify',\n            'https://www.googleapis.com/auth/gmail.compose',\n            'https://www.googleapis.com/auth/calendar.events',}" "$R"
perl -0pi -e "s{(GMAIL_SEND_SCOPES = \[\s*)'https://www\.googleapis\.com/auth/gmail\.send',}{\$1'https://www.googleapis.com/auth/gmail.send',\n        'https://www.googleapis.com/auth/gmail.compose',}" "$C"

grep -q "auth/gmail.compose'" "$R" || { echo "mail.sh: Gmail scopes not changed" >&2; exit 1; }
if grep -q "auth/gmail.send'\|auth/gmail.readonly'" "$R"; then echo "mail.sh: old Gmail scopes still asked for" >&2; exit 1; fi
grep -A3 "GMAIL_SEND_SCOPES = \[" "$C" | grep -q "gmail.compose'" || { echo "mail.sh: compose not taken as send" >&2; exit 1; }
php -l "$R" >/dev/null
php -l "$C" >/dev/null
echo "mail.sh: Gmail asks for gmail.modify, gmail.compose and calendar.events; compose sends"
