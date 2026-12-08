#!/usr/bin/env bash
# Sets the plugin's version everywhere the release checks it: cipi-cache.php
# (the header and CIPI_CACHE_VERSION) and readme.txt (Stable tag). Then says
# which changelog still has no entry for it: CHANGELOG.md and readme.txt's
# == Changelog == are written by hand.
#   scripts/bump-version.sh 1.2.3
set -euo pipefail
cd "$(dirname "$0")/.."

v="${1:-}"
v="${v#v}"
[[ "$v" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "usage: scripts/bump-version.sh 1.2.3"; exit 1; }

# -i.bak works with the sed of macOS and of Linux.
sed -i.bak -E "s/^( \* Version: +)[0-9]+\.[0-9]+\.[0-9]+$/\1${v}/" cipi-cache.php
sed -i.bak -E "s/define\('CIPI_CACHE_VERSION', '[0-9]+\.[0-9]+\.[0-9]+'\)/define('CIPI_CACHE_VERSION', '${v}')/" cipi-cache.php
sed -i.bak -E "s/^Stable tag: .*/Stable tag: ${v}/" readme.txt
rm -f cipi-cache.php.bak readme.txt.bak
echo "cipi-cache.php and readme.txt say ${v}"

missing=0
grep -qE "^## \[${v//./\\.}\]" CHANGELOG.md || { echo "CHANGELOG.md has no entry yet: add \"## [${v}] — $(date +%F)\""; missing=1; }
grep -qE "^= ${v//./\\.} =$" readme.txt || { echo "readme.txt has no entry yet: add \"= ${v} =\" under == Changelog =="; missing=1; }
exit "$missing"
