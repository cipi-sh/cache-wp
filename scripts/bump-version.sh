#!/usr/bin/env bash
# Brings cipi-cache.php and readme.txt in line with CHANGELOG.md: the version
# of its last entry (or the one given) in the header, CIPI_CACHE_VERSION and
# Stable tag, and an entry in readme.txt's changelog made from CHANGELOG.md's
# when it has none (edit it if you like). The version workflow runs this on
# main by itself after every change of CHANGELOG.md.
#   scripts/bump-version.sh [1.2.3]
set -euo pipefail
cd "$(dirname "$0")/.."

v="${1:-$(php scripts/version.php latest)}"
php scripts/version.php stamp "${v#v}" .
