#!/usr/bin/env bash
#
# Runs every check CI runs, in one go, and stops at the first failure.
#
#   bin/check.sh            tests, lint, JS syntax, agent docs, both packages
#   bin/check.sh --quick    tests, lint and JS syntax only (no zips)
#
# Also available as `composer check` and `composer check -- --quick`.
# Needs `composer install` first (and COMPOSER_ALLOW_SUPERUSER=1 when running
# as root, or the coding-standards plugin isn't registered and lint fails).

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

QUICK=0
[ "${1:-}" = "--quick" ] && QUICK=1

step() { printf '\n==> %s\n' "$*"; }

if [ ! -x vendor/bin/phpunit ] || [ ! -x vendor/bin/phpcs ]; then
	echo "check: vendor/ is missing; run: COMPOSER_ALLOW_SUPERUSER=1 composer install" >&2
	exit 1
fi

step "PHPUnit"
vendor/bin/phpunit

step "PHP_CodeSniffer (WordPress standards + PHP 7.4 compatibility)"
vendor/bin/phpcs -q

step "JavaScript syntax (blocks/*/*.js)"
if command -v node >/dev/null 2>&1; then
	for f in blocks/*/*.js; do
		node --check "$f"
	done
	echo "ok"
else
	echo "node not found; skipped (CI runs this)"
fi

step "Agent instruction files point to AGENTS.md"
for f in CLAUDE.md GEMINI.md; do
	grep -qx '@AGENTS.md' "$f" || { echo "check: $f must contain a line '@AGENTS.md'" >&2; exit 1; }
done
grep -q 'AGENTS.md' .github/copilot-instructions.md || { echo "check: .github/copilot-instructions.md must point to AGENTS.md" >&2; exit 1; }
echo "ok"

step "block.json files parse"
for f in blocks/*/block.json; do
	php -r 'json_decode(file_get_contents($argv[1]), false, 512, JSON_THROW_ON_ERROR);' "$f" || {
		echo "check: invalid JSON in $f" >&2
		exit 1
	}
done
echo "ok"

if [ "$QUICK" = "0" ]; then
	step "Plugin package (bin/build-zip.sh)"
	bin/build-zip.sh
	step "Demo add-on package (bin/build-demo-zip.sh)"
	bin/build-demo-zip.sh
fi

printf '\nAll checks passed.\n'
