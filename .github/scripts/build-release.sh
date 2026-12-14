#!/usr/bin/env bash
#
# Package one plugin for production.
#
#   .github/scripts/build-release.sh <plugin-slug> [--build] [--out <dir>]
#
#   <plugin-slug>  zoctech-mcp-manager or zoctech-abilities-manager
#   --build        rebuild first: composer install --no-dev, npm ci + npm run build
#                  (without it, the committed vendor/ and build/ are packaged as-is)
#   --out <dir>    where to write the result (default: ./dist)
#
# Produces:
#   <out>/<slug>/                 the production plugin folder (what goes on the release branch)
#   <out>/<slug>-<version>.zip    an installable ZIP whose top folder is <slug>/
#
# Development files are left out according to <slug>/.distignore.
# Prints the version on the last line as "version=<x.y.z>".

set -euo pipefail

usage() { sed -n '3,17p' "$0" | sed 's/^# \{0,1\}//'; exit 1; }

[ $# -ge 1 ] || usage
SLUG="$1"; shift
BUILD=0
OUT="dist"
while [ $# -gt 0 ]; do
	case "$1" in
		--build) BUILD=1 ;;
		--out) OUT="$2"; shift ;;
		*) usage ;;
	esac
	shift
done

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SRC="$ROOT/$SLUG"
MAIN="$SRC/$SLUG.php"

[ -f "$MAIN" ] || { echo "error: $MAIN not found" >&2; exit 1; }
[ -f "$SRC/.distignore" ] || { echo "error: $SRC/.distignore not found" >&2; exit 1; }

VERSION="$(grep -m1 -E '^[[:space:]/*#@]*Version:' "$MAIN" | sed -E 's/.*Version:[[:space:]]*//; s/[[:space:]]*$//')"
[ -n "$VERSION" ] || { echo "error: no Version: header in $MAIN" >&2; exit 1; }

if [ "$BUILD" -eq 1 ]; then
	echo "==> Building $SLUG"
	( cd "$SRC" && composer install --no-dev --optimize-autoloader --no-interaction --ignore-platform-req=php )
	if [ -f "$SRC/package.json" ]; then
		( cd "$SRC" && { npm ci --legacy-peer-deps || npm install --legacy-peer-deps; } && npm run build )
	fi
fi

for required in vendor/autoload_packages.php build; do
	[ -e "$SRC/$required" ] || { echo "error: $SLUG/$required is missing — run with --build" >&2; exit 1; }
done

mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"
DEST="$OUT/$SLUG"
ZIP="$OUT/$SLUG-$VERSION.zip"
rm -rf "$DEST" "$ZIP"

echo "==> Copying production files for $SLUG $VERSION"
# .distignore uses rsync-compatible patterns: a leading "/" anchors to the plugin root.
rsync -a --delete \
	--exclude-from="$SRC/.distignore" \
	--exclude='.DS_Store' \
	--exclude='node_modules/' \
	"$SRC/" "$DEST/"

# Sanity checks: the plugin must still have its entry file, autoloader and built assets,
# and must not carry development folders.
[ -f "$DEST/$SLUG.php" ]                   || { echo "error: main file missing from package" >&2; exit 1; }
[ -f "$DEST/vendor/autoload_packages.php" ] || { echo "error: vendor autoloader missing from package" >&2; exit 1; }
[ -d "$DEST/build" ]                       || { echo "error: build/ missing from package" >&2; exit 1; }
for dev in node_modules src specs tests .git; do
	[ ! -e "$DEST/$dev" ] || { echo "error: development folder $dev/ ended up in the package" >&2; exit 1; }
done

if command -v php >/dev/null 2>&1; then
	echo "==> Checking PHP syntax"
	BAD="$(find "$DEST" -name '*.php' -not -path '*/vendor/*' -print0 | xargs -0 -n1 -P4 php -l 2>&1 | grep -v '^No syntax errors' || true)"
	[ -z "$BAD" ] || { echo "$BAD" >&2; exit 1; }
fi

echo "==> Zipping"
( cd "$OUT" && zip -qr -X "$ZIP" "$SLUG" )

FILES="$(find "$DEST" -type f | wc -l | tr -d ' ')"
SIZE="$(du -h "$ZIP" | cut -f1)"
echo "==> $ZIP ($SIZE, $FILES files)"
echo "version=$VERSION"
