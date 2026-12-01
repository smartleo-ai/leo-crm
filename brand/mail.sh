#!/bin/sh
# Gmail in Leo CRM signs in through Leo's own Google registration, the one Leo already reads mail
# with, so it asks Google for the same access Leo asks for and nothing more: gmail.modify (which
# covers reading) and calendar.events. Relaticle's own list adds gmail.readonly and gmail.send,
# which that registration is not approved for, and would put Google's "unverified app" screen in
# front of every person connecting (Mike, 1 Dec 2026: "having all the emails under the person is
# the most fundamental part of a CRM for me"). Sending from the CRM stays off: Leo drafts, it does
# not send. Run once at build, after rebrand.sh.
set -e
F=/var/www/html/packages/EmailIntegration/src/Controllers/RedirectController.php

perl -0pi -e "s{'https://www\.googleapis\.com/auth/gmail\.readonly',\s*'https://www\.googleapis\.com/auth/gmail\.send',\s*'https://www\.googleapis\.com/auth/calendar\.events',}{'https://www.googleapis.com/auth/gmail.modify',\n            'https://www.googleapis.com/auth/calendar.events',}" "$F"

grep -q "auth/gmail.modify'" "$F" || { echo "mail.sh: Gmail scopes not changed" >&2; exit 1; }
if grep -q "auth/gmail.send'\|auth/gmail.readonly'" "$F"; then echo "mail.sh: old Gmail scopes still asked for" >&2; exit 1; fi
# Outlook and Microsoft 365 sign in through Leo's own Microsoft app, publisher verified, and the
# same rule holds: no Mail.Send, so the CRM reads the mail and never sends it (Mike, 1 Dec 2026:
# "what about people with microsoft emails").
perl -0pi -e "s{\s*'https://graph\.microsoft\.com/Mail\.Send',}{}" "$F"
if grep -q "Mail.Send'" "$F"; then echo "mail.sh: Outlook still asks to send" >&2; exit 1; fi

php -l "$F" >/dev/null
echo "mail.sh: Gmail asks for gmail.modify and calendar.events; Outlook does not ask to send"
