#!/usr/bin/env bash
# Builds cipi-cache.zip — the zip WordPress installs: the plugin in a
# cipi-cache/ folder, with the autoloader Composer writes for src/ (vendor/),
# nothing else (no tests, no CI, no composer.json). Needs composer.
#   scripts/build-zip.sh [version]   the version, when given, must be the
#                                    plugin's (cipi-cache.php and readme.txt),
#                                    with its entry in both changelogs
set -euo pipefail
cd "$(dirname "$0")/.."

v="${1:-}"
v="${v#v}"
if [[ -n "$v" ]]; then
    [[ "$v" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Not a version: ${v} (1.2.3, or v1.2.3)"; exit 1; }
    grep -qE "^ \* Version: +${v//./\\.}$" cipi-cache.php || { echo "cipi-cache.php says another version than ${v}: scripts/bump-version.sh ${v}"; exit 1; }
    grep -qE "^Stable tag: ${v//./\\.}$" readme.txt || { echo "readme.txt says another stable tag than ${v}: scripts/bump-version.sh ${v}"; exit 1; }
    grep -qE "define\('CIPI_CACHE_VERSION', '${v//./\\.}'\)" cipi-cache.php || { echo "CIPI_CACHE_VERSION is not ${v}: scripts/bump-version.sh ${v}"; exit 1; }
    grep -qE "^## \[${v//./\\.}\]" CHANGELOG.md || { echo "CHANGELOG.md has no entry for ${v}"; exit 1; }
    grep -qE "^= ${v//./\\.} =$" readme.txt || { echo "readme.txt has no changelog entry for ${v}"; exit 1; }
fi

# The page in wp-admin, built from js/ (npm run build) and committed.
for f in page.js page.css page-rtl.css page.asset.php; do
    [[ -f "assets/$f" ]] || { echo "assets/$f is missing: npm ci && npm run build"; exit 1; }
done

rm -rf build cipi-cache.zip
mkdir -p build/cipi-cache
cp -r cipi-cache.php readme.txt README.md LICENSE composer.json src assets build/cipi-cache/
# Only the autoloader: the plugin has no dependencies to install.
composer dump-autoload --quiet --no-dev --classmap-authoritative --working-dir=build/cipi-cache
rm build/cipi-cache/composer.json
(cd build && zip -qr -X ../cipi-cache.zip cipi-cache)
rm -rf build

# What WordPress needs is there, at the top of the folder.
unzip -Z1 cipi-cache.zip | grep -x 'cipi-cache/cipi-cache.php' >/dev/null || { echo "cipi-cache.php is not in cipi-cache/"; exit 1; }
unzip -Z1 cipi-cache.zip | grep -x 'cipi-cache/vendor/autoload.php' >/dev/null || { echo "vendor/autoload.php is not in cipi-cache/"; exit 1; }
for f in $(unzip -Z1 cipi-cache.zip | grep '\.php$'); do
    unzip -p cipi-cache.zip "$f" | php -l >/dev/null || { echo "PHP error in ${f}"; exit 1; }
done
echo "cipi-cache.zip: $(unzip -Z1 cipi-cache.zip | grep -vc '/$') files"
