#!/usr/bin/env bash
#
# Builds the demo data add-on, a separate plugin for demonstrating
# ClubQuiver without an API key.
#
#   bin/build-demo-zip.sh       stage build-demo/clubquiver-demo/ and write dist/clubquiver-demo-<version>.zip
#
# The add-on's code is in addons/clubquiver-demo/. Its data comes from the
# mock API in dev/mock-api/src, copied into mock/ so the main plugin and the
# add-on are tested against the same invented club.

set -euo pipefail

SLUG="clubquiver-demo"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC="addons/$SLUG"
cd "$ROOT"

fail() {
	echo "build-demo-zip: $*" >&2
	exit 1
}

header_version="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$SRC/$SLUG.php" | head -n1)"
const_version="$(sed -nE "s/.*define\( *'CLUBQUIVER_DEMO_VERSION', *'([^']+)'.*/\1/p" "$SRC/$SLUG.php" | head -n1)"
readme_version="$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' "$SRC/readme.txt" | head -n1)"

[ -n "$header_version" ] || fail "no Version: header in $SRC/$SLUG.php"
[ "$header_version" = "$const_version" ] || fail "Version header ($header_version) and CLUBQUIVER_DEMO_VERSION ($const_version) differ"
[ "$header_version" = "$readme_version" ] || fail "Version header ($header_version) and readme.txt Stable tag ($readme_version) differ"
VERSION="$header_version"

# The add-on always carries ClubQuiver's version (bin/stamp-release.sh keeps them together).
main_version="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' clubquiver.php | head -n1)"
[ "$VERSION" = "$main_version" ] || fail "demo add-on version ($VERSION) must equal ClubQuiver's ($main_version)"

STAGE="build-demo/$SLUG"
rm -rf build-demo
mkdir -p "$STAGE/src" "$STAGE/mock" dist

cp -p "$SRC/$SLUG.php" "$SRC/readme.txt" "$STAGE/"
cp -p "$SRC"/src/*.php "$STAGE/src/"
cp -p LICENSE "$STAGE/"
cp -p dev/mock-api/src/Dataset.php dev/mock-api/src/MockApi.php "$STAGE/mock/"

for required in "$SLUG.php" readme.txt LICENSE src/Interceptor.php src/Lifecycle.php src/Updater.php mock/Dataset.php mock/MockApi.php; do
	[ -f "$STAGE/$required" ] || fail "missing from package: $required"
done

while IFS= read -r -d '' php; do
	php -l "$php" >/dev/null || fail "PHP syntax error in ${php#"$STAGE/"}"
done < <(find "$STAGE" -name '*.php' -print0)

ZIP="dist/$SLUG-$VERSION.zip"
rm -f "$ZIP"
(cd build-demo && zip -qrX "../$ZIP" "$SLUG")
unzip -tq "$ZIP" >/dev/null || fail "zip integrity check failed"

echo "Packaged demo add-on, version $VERSION"
echo "  staged: $STAGE/"
echo "  zip:    $ZIP ($(du -h "$ZIP" | cut -f1))"

if [ -n "${GITHUB_OUTPUT:-}" ]; then
	echo "version=$VERSION" >>"$GITHUB_OUTPUT"
fi
