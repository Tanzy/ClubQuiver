#!/usr/bin/env bash
#
# Writes a release version and its changelog into the plugin files.
#
#   bin/stamp-release.sh <version> <notes-file> [directory]
#
# Sets the Version: header and CLUBQUIVER_VERSION in clubquiver.php and the
# Stable tag in readme.txt, and adds "= <version> =" with the release notes
# under "== Changelog ==" in readme.txt (an existing entry for that version is left as it is). The release workflow runs it on the
# files it publishes, then again on a branch to open a pull request that
# brings main up to date. Run it by hand to preview the result.
#
# The demo data add-on (addons/clubquiver-demo) always carries the same
# version as ClubQuiver, so it is stamped too: its header, constant, Stable tag
# and a changelog line pointing at the release.
#
# Notes are GitHub release notes (Markdown). Bullets become readme.txt
# bullets; headings, "Full Changelog" links and " by @user in <url>" tails
# (from auto-generated notes) are dropped.

set -euo pipefail

SLUG="clubquiver"
VERSION="${1:-}"
NOTES="${2:-}"
DIR="${3:-.}"

fail() {
	echo "stamp-release: $*" >&2
	exit 1
}

[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+([-.][0-9A-Za-z.]+)?$ ]] || fail "version must look like 1.2.3 (got '$VERSION')"
[ -f "$NOTES" ] || fail "notes file not found: $NOTES"
cd "$DIR"
[ -f "$SLUG.php" ] && [ -f readme.txt ] || fail "$SLUG.php and readme.txt not found in $(pwd)"
# An entry that is already there (for example the 1.0.0 first release, or main
# after a sync) is kept as written.
has_entry=0
grep -q "^= $VERSION =" readme.txt && has_entry=1

# Release notes -> readme.txt bullets.
entry="$(tr -d '\r' <"$NOTES" | awk '
	/^[[:space:]]*#/ { next }
	/^[[:space:]]*\*\*Full Changelog/ { next }
	/^[[:space:]]*$/ { next }
	{
		line = $0
		sub(/^[[:space:]]*[-*][[:space:]]+/, "", line)
		sub(/[[:space:]]+by @[A-Za-z0-9_-]+ in https?:[^[:space:]]*[[:space:]]*$/, "", line)
		print "* " line
	}')"
[ -n "$entry" ] || entry="* Maintenance release."

# clubquiver.php: header and constant.
sed -i -E "s/^([[:space:]]*\*[[:space:]]*Version:[[:space:]]*)[^[:space:]]+/\1$VERSION/" "$SLUG.php"
sed -i -E "s/(define\( *'CLUBQUIVER_VERSION', *')[^']+(')/\1$VERSION\2/" "$SLUG.php"

# readme.txt: Stable tag and changelog entry (newest first).
sed -i -E "s/^(Stable tag:[[:space:]]*).*/\1$VERSION/" readme.txt
grep -q '^== Changelog ==' readme.txt || fail "no '== Changelog ==' heading in readme.txt"
if [ "$has_entry" = "0" ]; then
ENTRY="= $VERSION =
$entry" awk '
	{ print }
	/^== Changelog ==/ && !done { print ""; print ENVIRON["ENTRY"]; print ""; done = 1; getline; if ($0 != "") print }
' readme.txt >readme.txt.new && mv readme.txt.new readme.txt
fi

# The demo add-on, in step with the plugin.
DEMO="addons/$SLUG-demo"
if [ -f "$DEMO/$SLUG-demo.php" ] && [ -f "$DEMO/readme.txt" ]; then
	sed -i -E "s/^([[:space:]]*\*[[:space:]]*Version:[[:space:]]*)[^[:space:]]+/\1$VERSION/" "$DEMO/$SLUG-demo.php"
	sed -i -E "s/(define\( *'CLUBQUIVER_DEMO_VERSION', *')[^']+(')/\1$VERSION\2/" "$DEMO/$SLUG-demo.php"
	sed -i -E "s/^(Stable tag:[[:space:]]*).*/\1$VERSION/" "$DEMO/readme.txt"
	if ! grep -q "^= $VERSION =" "$DEMO/readme.txt"; then
		ENTRY="= $VERSION =
* Released with ClubQuiver $VERSION." awk '
			{ print }
			/^== Changelog ==/ && !done { print ""; print ENVIRON["ENTRY"]; print ""; done = 1; getline; if ($0 != "") print }
		' "$DEMO/readme.txt" >"$DEMO/readme.txt.new" && mv "$DEMO/readme.txt.new" "$DEMO/readme.txt"
	fi
fi

echo "Stamped $VERSION into $SLUG.php, readme.txt and the demo add-on"
