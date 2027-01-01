# AGENTS.md

Guide for AI coding agents and new contributors working on this repository. **This file is the single source of truth** for every agent: see [Agent instruction files](#agent-instruction-files) for how each tool finds it. Human-facing docs are in `README.md` (admin guide first, then "For developers").

## What this is

**ClubQuiver for Golden Records** (`clubquiver`), a WordPress plugin that copies an archery club's data from the Golden Records Online API into its own tables on a schedule and shows it with server-rendered blocks. It is **read-only** towards the API and **privacy-first** (only whitelisted fields are stored).

There is also a separate plugin in `addons/clubquiver-demo` ("ClubQuiver – Demo Data") that answers the main plugin's API requests in-process with an invented club, so the plugin can be demonstrated without an API key.

## Commands

Run as root in a sandbox? Prefix Composer with `COMPOSER_ALLOW_SUPERUSER=1`, or the coding-standards installer plugin doesn't run and `composer lint` fails with "WordPress standard not installed".

| Command | What it does | Time |
|---|---|---|
| `composer install` | Dev tools only; the plugin itself has no runtime dependencies | first run can take 5 to 10 min in a sandbox (packages are cloned from source) |
| `composer check` | **Everything CI runs**: PHPUnit, phpcs, `node --check` on block JS, agent files point here, block.json parse, both zip builds | ~10 s |
| `composer check -- --quick` | Same without building the zips | ~5 s |
| `composer test` | PHPUnit (no WordPress needed). Filter with `vendor/bin/phpunit --filter HandicapsRendererTest` | <1 s |
| `composer lint` / `composer lint:fix` | WordPress Coding Standards + PHP 7.4 compatibility / auto-fix | ~2 s |
| `composer package` / `composer package-demo` | Build `dist/clubquiver-<v>.zip` / `dist/clubquiver-demo-<v>.zip` | ~2 s |
| `composer mock-api` | Mock Golden Records API on http://127.0.0.1:8787 (see `dev/mock-api/README.md`) | foreground |
| `composer dev-site` | Throwaway WordPress + SQLite site in `/tmp/grc-site` with both plugins symlinked and demo data synced (`composer dev-site -- serve` to serve on :8080, `-- sync` to re-sync, `-- reset` to rebuild). Re-runs take about a second | first run 5 to 10 min |

Before you finish a change, run `composer check`. If you touched rendering, settings or anything that calls WordPress functions the unit tests stub out, also try it on the dev site (below). In the pull request, say what you verified and how.

## Repository map

```
clubquiver.php            plugin header, constants (CLUBQUIVER_VERSION, _DIR, _URL), PSR-4 autoloader, hooks
uninstall.php             drops tables and options
src/Plugin.php            wiring: boot(), cron hooks, schedule, client factory, cache_version()
src/Settings.php          the clubquiver_settings option, defaults, API key (encrypted), base URL override
src/Api/                  Client (GET only, paging, retries), RateLimiter, HttpTransport interface + WpHttpTransport
src/Sync/Resources.php    the list of endpoints synced, in order, and which table/mapper each uses
src/Sync/Mapper.php       API record -> row, from an explicit field whitelist (privacy boundary)
src/Sync/Syncer.php       resumable, time-budgeted sync engine (start/step/state)
src/Sync/WeeklySchedule   "On these days at HH:MM" scheduling maths
src/Data/                 Schema (wp_clubquiver_* tables), RowWriter interface + WpdbWriter, Repository (read queries for blocks)
src/Privacy/              NamePolicy (consent/junior/name format), MemberIndex (member lookups)
src/Blocks/*Block.php     register_block_type + render callback (sanitise attrs, transient cache, Repository query)
src/Blocks/*Renderer.php  pure functions: rows + options -> HTML. Unit tested.
src/Admin/SettingsPage    Settings → Golden Records page, test connection, sync now, status
src/Cli/Command.php       `wp clubquiver sync [--force]`, `wp clubquiver status`
src/Security/KeyVault     libsodium encryption of the API key, keyed from AUTH_KEY
src/Support/              Clock and KeyValueStore seams (System/Option for WP, Fake/Memory for tests)
blocks/<name>/            block.json, index.js (editor), view.js (front-end filter), style.css, *.asset.php
addons/clubquiver-demo/   demo add-on: Interceptor (pre_http_request), Lifecycle (activate/deactivate), Updater (update check against GitHub releases)
dev/mock-api/             mock API server + Dataset/MockApi classes (also bundled into the demo add-on)
tests/Unit/               PHPUnit tests; tests/Fakes/ has FakeTransport, FakeClock, MemoryWriter, MockApiTransport, Fixtures
tests/bootstrap.php       Composer autoload + stubs for the few WP functions the tested classes call
bin/                      build-zip.sh, build-demo-zip.sh, check.sh, dev-site.sh, stamp-release.sh
docs/images/              README screenshots (not packaged)
```

## How it works

```
Golden Records API --(WP-Cron, rate-limited, resumable)--> wp_clubquiver_* tables --> Repository --> *Renderer --> block HTML
```

- **Pages never call the API.** Blocks read only from the plugin's tables, through `Data\Repository`.
- **Sync** (`Sync\Syncer`) walks `Resources::order()`. Each step runs for a time budget (20 s) and saves its cursor, then a single cron event (`clubquiver_sync_step`) continues it. The API allows 1 req/s, 20/min and 200/h; `Api\RateLimiter` enforces that and the syncer pauses and resumes. A 403/404 on a list skips it (role limits, non-UK clubs) instead of failing. Rows from older runs are deleted at the end of a full run (`run_id`).
- **Render cache.** Block output is cached in transients keyed on `Plugin::cache_version()` plus attributes; a finished sync or a settings change bumps the version.
- **Privacy** is applied at two points: at sync time `Mapper` stores only whitelisted fields; at render time `NamePolicy` + `MemberIndex` decide whether and how each archer is named. Changing privacy settings needs no re-sync.
- **Visitor filters** are client-side (`blocks/*/view.js`): `form.grc-filter`, `select[data-grc-filter]`, and `data-round` / `data-bow-class` / `data-age-group` on tables or rows. Handicaps' type filter hides columns (`data-type`, `data-has-value`). Dimensions fixed in block attributes are omitted from the form.
- **Editor dropdowns** get their options from `window.clubQuiverLeaderboard` / `clubQuiverClubRecords` / `clubQuiverHandicaps`, injected by each `*Block::editor_data()` from `Repository::*_facets()`.
- **Extension points:** constant `CLUBQUIVER_API_BASE_URL` and filter `clubquiver_api_base_url` (point at the mock API; plain http(s) only), filter `clubquiver_api_key` (used by the demo add-on when no key is saved).

## Rules that must not be broken

1. **Read-only.** The client and transport only send GET. Never add a request that changes data in Golden Records Online.
2. **Privacy whitelist.** A new API field reaches the database only by being added to the mapper's explicit list. Never store member address, date of birth, email, phone, emergency contact, membership number, notes, equipment or scoresheet URLs. The mock fills these with markers such as `MOCK PII` and `example.invalid`, and `MockApiSyncTest` fails if any are stored. Keep it that way.
3. **No API calls on page render.** Blocks read the local tables only.
4. **PHP 7.4.** No union types, enums, `match`, named arguments, readonly properties, nullsafe `?->` or constructor promotion. `composer lint` checks this; Composer's `platform.php` is pinned to 7.4.33 so locked dev dependencies install everywhere.
5. **No JavaScript build.** Block scripts are plain ES5-compatible code using `wp.*` globals (`wp.element.createElement`, not JSX). `*.asset.php` files are hand-written: if you add a `wp.*` dependency to a script, add its handle there.
6. **Escape on output, sanitise on input.** Renderers use `esc_html` / `esc_attr`; block render callbacks sanitise every attribute before use; queries go through `$wpdb->prepare`.

## Conventions

- **Namespaces / prefixes.** PHP classes are `ClubQuiver\...` (PSR-4 from `src/`), demo add-on `ClubQuiverDemo\...`, mock `ClubQuiver\MockApi\...`. Globals, options, hooks and transients are prefixed `clubquiver_`. Tables are `{$wpdb->prefix}clubquiver_<short>` via `Schema::table()`. Block names are `clubquiver/<name>`.
- **Text domains:** `clubquiver` (main), `clubquiver-demo` (add-on). Every user-facing string is translatable.
- **Coding standard:** WordPress Coding Standards (tabs, spaces inside parentheses, Yoda conditions, `array()` in procedural code is fine, short arrays allowed). File names follow PSR-4 class names, not `class-foo.php`. Docblock rules are relaxed (see `phpcs.xml.dist`); write a comment when the *why* is not obvious.
- **Testability seams.** Keep logic out of the classes that call WordPress. Put it in a pure class (renderers, `Mapper`, `NamePolicy`, `WeeklySchedule`) or behind an interface (`HttpTransport`, `RowWriter`, `KeyValueStore`, `Clock`) so tests can use the fakes in `tests/Fakes/`. If a tested class needs a new WP function, add a minimal stub to `tests/bootstrap.php` guarded with `function_exists`.
- **Tests** live in `tests/Unit/<Class>Test.php`, namespace `ClubQuiver\Tests\Unit`, extend `PHPUnit\Framework\TestCase`. PHPUnit is 9.6 (PHP 7.4 compatible): no attributes, use `@dataProvider` docblocks. `failOnWarning` and `failOnRisky` are on, so every test must assert something.
- **Language:** British English in user-facing text and docs ("colour", "organise", "licence" as a noun).

## Common tasks

**Add a block** (copy the most recent one, `handicaps`):

1. `blocks/<name>/` with `block.json` (`clubquiver/<name>`, `textdomain: clubquiver`, `showFilter` attribute if it has a visitor filter), `index.js`, `index.asset.php`, `view.js`, `view.asset.php`, `style.css`.
2. `src/Blocks/<Name>Block.php` (register, `editor_data`, render with sanitised attrs and transient cache) and `<Name>Renderer.php` (pure HTML).
3. A query and a `*_facets()` method in `Data\Repository`.
4. Register it in `Plugin::boot()` on `init`.
5. `tests/Unit/<Name>RendererTest.php`.
6. Add `blocks/<name>/block.json` to the `required` list in `bin/build-zip.sh`.
7. Document it in both `README.md` and `readme.txt` (see below).

**Sync a new API list:** add an entry to `Resources::lists()` (path, table, key, mapper, optional scope), a whitelisting mapper in `Mapper`, the table in `Schema::install()` (and `short_names()`; bump `Schema::DB_VERSION` so existing sites upgrade), and make the mock serve it (`dev/mock-api/src/Dataset.php`, `MockApi.php`). Check field names against the Swagger spec: `curl -s https://api2.archery-records.net/swagger/docs/v2`.

**Release / version bump:** releases are stamped by the release workflow (see Packaging). The version lives in three places that must match or the build fails: the `Version:` header and `CLUBQUIVER_VERSION` in `clubquiver.php`, and `Stable tag:` in `readme.txt`. Add a `== Changelog ==` entry in `readme.txt`. The demo add-on carries the same version in its own three places (`addons/clubquiver-demo/clubquiver-demo.php` header and `CLUBQUIVER_DEMO_VERSION`, its `readme.txt`); the release stamps them together and the demo build fails if they differ.

## Documentation rules

- **Keep `README.md` and `readme.txt` in sync** whenever a user-visible feature or setting changes. `README.md` is the admin guide first (plain language, step by step) with "For developers" after it; `readme.txt` is the WordPress.org-format summary, FAQ and changelog.
- Screenshots go in `docs/images/` (excluded from the zip via `.distignore`).
- Mock behaviour and its guesses about the real API are documented in `dev/mock-api/README.md`; update it when the mock changes.
- Update this file when you change commands, layout or conventions.

## Packaging

`bin/build-zip.sh` packages **git-tracked files only**, minus `.distignore`, so new files are not in the zip until they are committed, and new development-only files need a `.distignore` line. It fails on version mismatches, missing required files, development files in the package, or PHP syntax errors. The demo add-on build (`bin/build-demo-zip.sh`) copies `dev/mock-api/src` into its `mock/` folder. CI uploads both as workflow artifacts (never releases).

**Releasing to WordPress.org:** publishing a GitHub release (tag = version, e.g. `1.0.1`, notes = changelog) runs `.github/workflows/release.yml`: `composer check`, then `bin/stamp-release.sh` writes the version into `clubquiver.php` and `readme.txt` (Stable tag and a changelog entry from the release notes), `bin/build-zip.sh` builds `build/clubquiver/`, and the pinned `10up/action-wordpress-plugin-deploy` publishes it to SVN `trunk`, `tags/<version>` and (from `.wordpress-org/`) `assets/`. The `release-assets` job attaches the published plugin zip (`clubquiver-<version>.zip`, the exact package sent to WordPress.org) and `clubquiver-demo-<version>.zip` to the release, which the add-on's Updater reads (the add-on always has ClubQuiver's version, stamped by `bin/stamp-release.sh`; `bin/build-demo-zip.sh` fails if they differ). A `sync-main` job then opens a PR to put the same stamp into `main`. Secrets `SVN_USERNAME` and `SVN_PASSWORD` live in the `wordpress-org` environment. Do not bump the version by hand for a release; do keep the three version places equal on `main` (the stamping script and `build-zip.sh` rely on it). Never hand-edit SVN; fix forward with a new version.

## Working in a cloud sandbox

Hosted agents (Claude Code on the web, Copilot coding agent, Codex, Jules and others) usually run as root in a container with limited network access:

- Run Composer as `COMPOSER_ALLOW_SUPERUSER=1 composer ...`, otherwise the coding-standards plugin is not registered and lint fails.
- The first `composer install` takes several minutes; start it early, in the background if you can, when you will need tests or lint.
- If wordpress.org is blocked, `wp core download` fails: use `composer dev-site`, which gets WordPress through Composer.
- The Golden Records API needs a club's key, which you won't have: use the mock API or the demo add-on.

## Repository and environment quirks

- **Repository.** `Tanzy/ClubQuiver`, a normal SHA-1 repository started fresh from the old SHA-256 `GoldenRecords` repository (archived, kept for history). CI and release jobs use `actions/checkout`.
- **CI** (`.github/workflows/ci.yml`): PHPUnit on PHP 7.4, 8.1 and 8.3; phpcs on 8.3; package jobs on 7.4 after tests and lint pass. Dependabot updates Composer and Actions weekly. Branch protection should require `test (7.4)`, `test (8.1)`, `test (8.3)` and `lint`. The release workflow's sync PR is opened with the default token, which doesn't start workflows, so it runs `gh workflow run ci.yml` on the release branch (workflow_dispatch is the exception) to produce those checks.
- **Sandboxes that block wordpress.org** (Claude's cloud environment does): `wp core download` fails, so `bin/dev-site.sh` installs WordPress core (`johnpbloch/wordpress-core`), WP-CLI (`wp-cli/wp-cli-bundle`) and SQLite (`WordPress/sqlite-database-integration`, a monorepo: the plugin is `packages/plugin-sqlite-database-integration` and its `wp-includes/database` symlink is replaced with a copy of `packages/mysql-on-sqlite/src`) through Composer.
- **WP-CLI** as root needs `--allow-root`. On the dev site: `/tmp/grc-site/vendor/bin/wp --path=/tmp/grc-site/wordpress --allow-root grc status`. `vendor/bin/wp` is a shell script; don't run it with `php`. `wp clubquiver sync --force` runs a full sync in the foreground (with the demo add-on it needs no network).
- **Browser checks:** serve the dev site (`composer dev-site -- serve`) and drive it with Playwright (preinstalled in Claude's cloud environment). Log in as admin / admin. The full leaderboard renders around 200 tables; fix a bow class or age group in demo pages to keep them readable.
- **Block attributes take display names**, not IDs: `bowClass: "Recurve"`, `ageGroup: "Senior Women"`, `type: "Indoor"`, `round: "Portsmouth"`.
- The real API is only reachable with a club's key; there is none in this repo. Develop against the mock or the demo add-on, and list anything that depends on undocumented API behaviour under "To confirm with a real API key" in `README.md`.

## Agent instruction files

`AGENTS.md` is the only file to edit. The others import it or point to it, so every tool gets the same guidance:

| Tool | Reads | How |
|---|---|---|
| OpenAI Codex, Cursor, Windsurf, Zed, JetBrains Junie, Jules, Amp, opencode, Devin, Factory, goose, Warp, Augment, Roo Code, Kilo Code | `AGENTS.md` | natively |
| GitHub Copilot: coding agent, code review, CLI, VS Code chat | `AGENTS.md` | natively |
| GitHub Copilot: chat on github.com, JetBrains, Visual Studio | `.github/copilot-instructions.md` | tells Copilot to read `AGENTS.md`, plus the must-not-break rules as a fallback |
| Claude Code | `CLAUDE.md` | imports `@AGENTS.md` |
| Gemini CLI, Gemini Code Assist | `GEMINI.md` | imports `@AGENTS.md` |
| Aider | `.aider.conf.yml` | loads `AGENTS.md` as read-only context |

Tool-specific notes, if ever needed, go in that tool's own file below the import. `composer check` fails if `CLAUDE.md` or `GEMINI.md` loses its import or the Copilot file stops pointing here. If you change the rules that must not be broken, update the short fallback list in `.github/copilot-instructions.md` too.
