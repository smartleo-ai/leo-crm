#!/bin/sh
# Leo CRM's name in place of Relaticle's, where a person reads it: its text in every language and its
# page and email templates. Relaticle's trademark policy (.github/TRADEMARK.md in its repository) asks a
# house that hosts it for others to use its own name and logo, keep every copyright and licence notice,
# and say where it came from. So:
#   - "Relaticle" as a word a person reads becomes "Leo CRM";
#   - its code names (Relaticle\Chat and the like), lower case keys and addresses are left alone;
#   - "Relaticle, Inc." stays wherever it is written: that is a legal notice, not a product name;
#   - the sign in page's footer says what this is built on and where our source is (AGPL section 13).
# Run once at build time, by the Dockerfile, as root.
set -eu
cd /var/www/html

files=$(grep -rlI "Relaticle" lang resources/views packages/*/resources/views 2>/dev/null || true)
for f in $files; do
  perl -pi -e 's/(?<![\\\w\@\/.:-])Relaticle(?![\\\w]|, Inc)/Leo CRM/g' "$f"
done

# The name its panels give the browser tab, and its API pages' title, which are set in code.
for f in $(grep -rlI "brandName('Relaticle')" app packages --include=*.php 2>/dev/null || true); do
  perl -pi -e "s/brandName\('Relaticle'\)/brandName('Leo CRM')/g" "$f"
done
perl -pi -e "s/'title' => 'Relaticle API'/'title' => 'Leo CRM API'/" config/scribe.php

# The footer of the sign in pages, in every language Relaticle ships.
for f in lang/*/auth.php; do
  perl -pi -e "s/'copyright' => '[^']*'/'copyright' => '\xC2\xA9 :year Smart Leo AI. Leo CRM is based on Relaticle, open source under the AGPL. Our source: github.com\/smartleo-ai\/leo-crm'/" "$f"
done

# robots.txt: Relaticle's names its own site's sitemap, and Leo CRM serves none, so that line goes. The
# crawler rules stay. Never block every page: the pages send noindex, and Google has to be able to
# fetch a page to see it.
robots=public/robots.txt
perl -ni -e 'print unless /^\s*Sitemap\s*:/i' "$robots"
if grep -qi "relaticle" "$robots" || grep -qiE '^[[:space:]]*Disallow[[:space:]]*:[[:space:]]*/[*]?[[:space:]]*(#.*)?$' "$robots"; then
  echo "rebrand: robots.txt still names Relaticle, or blocks every page:" >&2
  cat "$robots" >&2
  exit 1
fi

# Nothing a person reads may still say Relaticle as a product name. Code names and legal notices may.
left=$(grep -rnI "Relaticle" lang/en resources/views | perl -ne 'print if /(?<![\\\w\@\/.:-])Relaticle(?![\\\w]|, Inc)/ && !/based on Relaticle/' || true)
if [ -n "$left" ]; then
  echo "rebrand: Relaticle still reads as a product name here:" >&2
  echo "$left" >&2
  exit 1
fi
echo "rebrand: done"
