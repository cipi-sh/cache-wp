#!/usr/bin/env bash
# Builds cipi-cache.zip — the zip WordPress installs: the plugin in a
# cipi-cache/ folder, with the autoloader Composer writes for src/ (vendor/),
# nothing else (no tests, no CI, no composer.json). Needs php, composer, zip.
#
#   scripts/build-zip.sh <version> [plugin dir]
#
# The zip says <version> (cipi-cache.php and readme.txt), whatever the files
# of the plugin dir say: scripts/version.php stamps it there, from the entry
# CHANGELOG.md must have for it. The plugin dir, this repository by default,
# is what goes in the zip: the release builds a tag's checkout with the tools
# of the default branch, so a tag made before a fix here is built all the same.
set -euo pipefail

tools="$(cd "$(dirname "$0")" && pwd)"
root="$(cd "${2:-$tools/..}" && pwd)"
v="${1:-}"
v="${v#v}"
[[ "$v" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "usage: scripts/build-zip.sh <version> [plugin dir] — not a version: '${1:-}'"; exit 1; }

# The changelog with the version's entry: the plugin dir's, or (a tag made
# before its entry was written) the one of these tools.
changelog="$root/CHANGELOG.md"
if ! php "$tools/version.php" notes "$v" "$changelog" >/dev/null 2>&1 && [[ -f "$tools/../CHANGELOG.md" ]]; then
    changelog="$(cd "$tools/.." && pwd)/CHANGELOG.md"
fi
php "$tools/version.php" notes "$v" "$changelog" >/dev/null

# The page in wp-admin, built from js/ (npm run build) and committed.
for f in page.js page.css page-rtl.css page.asset.php; do
    [[ -f "$root/assets/$f" ]] || { echo "assets/$f is missing: npm ci && npm run build"; exit 1; }
done

build="$(mktemp -d)"
trap 'rm -rf "$build"' EXIT
mkdir "$build/cipi-cache"
(cd "$root" && cp -R cipi-cache.php readme.txt README.md LICENSE composer.json src assets "$build/cipi-cache/")
php "$tools/version.php" stamp "$v" "$build/cipi-cache" "$changelog" | sed 's/^/zip: /'
# Only the autoloader: the plugin has no dependencies to install.
composer dump-autoload --quiet --no-dev --classmap-authoritative --working-dir="$build/cipi-cache"
rm "$build/cipi-cache/composer.json"
zip="$root/cipi-cache.zip"
rm -f "$zip"
(cd "$build" && zip -qr -X "$zip" cipi-cache)

# What WordPress needs is there, at the top of the folder, at this version.
unzip -Z1 "$zip" | grep -x 'cipi-cache/cipi-cache.php' >/dev/null || { echo "cipi-cache.php is not in cipi-cache/"; exit 1; }
unzip -Z1 "$zip" | grep -x 'cipi-cache/vendor/autoload.php' >/dev/null || { echo "vendor/autoload.php is not in cipi-cache/"; exit 1; }
# Read whole, then grep -q: at the end of a pipe grep -q stops at the first
# match, unzip can get SIGPIPE, and pipefail made that a failure.
main_php="$(unzip -p "$zip" cipi-cache/cipi-cache.php)"
readme="$(unzip -p "$zip" cipi-cache/readme.txt)"
grep -qE "^ \* Version: +${v//./\\.}$" <<< "$main_php" || { echo "the zip's cipi-cache.php does not say ${v}"; exit 1; }
grep -qE "define\('CIPI_CACHE_VERSION', '${v//./\\.}'\)" <<< "$main_php" || { echo "the zip's CIPI_CACHE_VERSION is not ${v}"; exit 1; }
grep -qE "^Stable tag: ${v//./\\.}$" <<< "$readme" || { echo "the zip's readme.txt does not say ${v}"; exit 1; }
for f in $(unzip -Z1 "$zip" | grep '\.php$'); do
    unzip -p "$zip" "$f" | php -l >/dev/null || { echo "PHP error in ${f}"; exit 1; }
done

says="$(sed -nE "s/^define\('CIPI_CACHE_VERSION', '([^']*)'\);$/\1/p" "$root/cipi-cache.php")"
[[ "$says" == "$v" ]] || echo "note: the repository's files still say ${says}; the zip says ${v} (scripts/bump-version.sh brings them in line)"
echo "cipi-cache.zip ${v}: $(unzip -Z1 "$zip" | grep -vc '/$') files"
