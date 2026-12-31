#!/usr/bin/env bash
#
# Builds the installable plugin package.
#
#   bin/build-zip.sh            stage build/clubquiver/ and write dist/clubquiver-<version>.zip
#
# Only files tracked by git are packaged, minus the paths listed in
# .distignore, so local clutter (vendor/, caches, editor files) never ends
# up in the zip. The zip contains a single clubquiver/ folder, which is what
# WordPress expects from Plugins → Add New → Upload Plugin.
#
# The script also checks the package: version numbers agree, required files
# are present, development files are absent, and every PHP file lints.

set -euo pipefail

SLUG="clubquiver"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

fail() {
	echo "build-zip: $*" >&2
	exit 1
}

# --- Version: plugin header, constant and readme.txt must agree. -------------
header_version="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$SLUG.php" | head -n1)"
const_version="$(sed -nE "s/.*define\( *'CLUBQUIVER_VERSION', *'([^']+)'.*/\1/p" "$SLUG.php" | head -n1)"
readme_version="$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' readme.txt | head -n1)"

[ -n "$header_version" ] || fail "no Version: header in $SLUG.php"
[ "$header_version" = "$const_version" ] || fail "Version header ($header_version) and CLUBQUIVER_VERSION ($const_version) differ"
[ "$header_version" = "$readme_version" ] || fail "Version header ($header_version) and readme.txt Stable tag ($readme_version) differ"
VERSION="$header_version"

# --- Stage tracked files, minus .distignore. --------------------------------
patterns=()
while IFS= read -r line || [ -n "$line" ]; do
	line="${line%%#*}"
	line="$(echo "$line" | xargs)"
	[ -n "$line" ] && patterns+=("${line#/}")
done < .distignore

ignored() {
	local path="$1" p
	for p in "${patterns[@]}"; do
		if [ "$path" = "$p" ] || [[ "$path" == "$p/"* ]]; then
			return 0
		fi
	done
	return 1
}

STAGE="build/$SLUG"
rm -rf build
mkdir -p "$STAGE" dist

count=0
while IFS= read -r -d '' file; do
	ignored "$file" && continue
	[ -e "$file" ] || continue # Deleted in the working tree but not yet committed.
	mkdir -p "$STAGE/$(dirname "$file")"
	cp -p "$file" "$STAGE/$file"
	count=$((count + 1))
done < <(git ls-files -z)

# --- Check the staged package. -----------------------------------------------
for required in "$SLUG.php" uninstall.php readme.txt LICENSE src/Plugin.php blocks/leaderboard/block.json blocks/club-records/block.json; do
	[ -f "$STAGE/$required" ] || fail "missing from package: $required"
done
for forbidden in tests dev addons vendor AGENTS.md CLAUDE.md GEMINI.md .aider.conf.yml composer.json composer.lock .github phpunit.xml.dist phpcs.xml.dist bin build dist; do
	[ ! -e "$STAGE/$forbidden" ] || fail "development file in package: $forbidden"
done

while IFS= read -r -d '' php; do
	php -l "$php" >/dev/null || fail "PHP syntax error in ${php#"$STAGE/"}"
done < <(find "$STAGE" -name '*.php' -print0)

# --- Zip it (for local use; CI uploads the staged folder as an artifact). -----
ZIP="dist/$SLUG-$VERSION.zip"
rm -f "$ZIP"
(cd build && zip -qrX "../$ZIP" "$SLUG")
unzip -tq "$ZIP" >/dev/null || fail "zip integrity check failed"

echo "Packaged $count files, version $VERSION"
echo "  staged: $STAGE/"
echo "  zip:    $ZIP ($(du -h "$ZIP" | cut -f1))"

# Expose the version to GitHub Actions when running there.
if [ -n "${GITHUB_OUTPUT:-}" ]; then
	echo "version=$VERSION" >>"$GITHUB_OUTPUT"
fi
