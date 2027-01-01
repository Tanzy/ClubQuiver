# ClubQuiver for Golden Records

A WordPress plugin that shows your archery club's [Golden Records Online](https://archery-records.net) data on the club website: a personal bests leaderboard, a club records board and a table of members' current handicaps, kept up to date automatically.

**Read-only by design.** The plugin only ever reads from Golden Records Online. It cannot add, change or delete anything there.

This guide is for club website admins. Notes for developers are in [For developers](#for-developers) at the end.

> Status: v1.0.0. Not yet tested against the live API with a real key. To try it without one, use the [demo data add-on](#try-it-without-an-api-key-demo-data).

## Contents

- [Before you start](#before-you-start)
- [Install the plugin](#install-the-plugin)
- [Connect to Golden Records Online](#connect-to-golden-records-online)
- [Choose when it syncs](#choose-when-it-syncs)
- [Privacy settings](#privacy-settings)
- [Add the Personal Bests Leaderboard](#add-the-personal-bests-leaderboard)
- [Add the Club Records board](#add-the-club-records-board)
- [Add the Handicaps table](#add-the-handicaps-table)
- [One page per category](#one-page-per-category)
- [The visitor filter](#the-visitor-filter)
- [Try it without an API key (demo data)](#try-it-without-an-api-key-demo-data)
- [Questions and troubleshooting](#questions-and-troubleshooting)

## Before you start

You need:

- A WordPress site, version 6.3 or later, running PHP 7.4 or later, where you can install plugins (an administrator account).
- An **API key** from Golden Records Online. Ask your club's Golden Records Club Admin to create a **Guest (read-only)** user and issue a key for it. The key is shown under that user's account at <https://archery-records.net/account>. A read-only key means the website could never change your records, even by mistake.

No key yet? You can still set everything up and try it with invented data: see [Try it without an API key](#try-it-without-an-api-key-demo-data).

## Install the plugin

The plugin comes as a zip file named like `clubquiver-1.0.0-<code>.zip`. (If you were not sent one, see [Building the plugin zip](#building-the-plugin-zip).)

1. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**.
2. Choose the zip file and click **Install Now**. Don't unzip it first.
3. Click **Activate**.

To update to a newer version later, upload the new zip the same way and choose **Replace current with uploaded**. Your settings and data are kept.

## Connect to Golden Records Online

1. Go to **Settings → ClubQuiver** (there is also a **Settings** link under the plugin on the Plugins page).
2. Paste your key into **API key** and click **Save Changes**.
3. Click **Test connection**. You should see "Connected to Golden Records Online" with your club's name.
4. Click **Sync now**. The first sync runs in the background and usually takes a few minutes. Refresh the page to follow it under **Sync status**.

The key is stored encrypted and is never shown again on the page. To change it, type a new key over it; to remove it, tick **Remove saved key** and save.

**Sync status** at the bottom of the page shows when the last sync finished, when the next one is due, how many rows are stored, and whether any list was skipped (for example, because the key isn't allowed to read it).

### What the plugin copies

Your pages never wait on Golden Records Online. A background sync copies your club's data into WordPress, and the blocks read that copy.

| Data | What is kept |
|---|---|
| Club settings | Club name and display labels only |
| Rounds, bow classes, age groups, seasons, types | Reference lists |
| Members | **Name, category, junior flag and consent only.** Address, date of birth, email, phone, emergency contact, membership number, coaching level and notes are thrown away before anything is stored. |
| Scores | Free-text notes, scoresheet links and equipment details are thrown away |
| Club records | Used by the Club Records block |
| Ranked personal bests | Used by the Personal Bests Leaderboard |
| Current handicaps | Used by the Handicaps block. UK clubs only; skipped automatically elsewhere |
| Current classifications | UK clubs only; skipped automatically elsewhere |
| Achievements | Kept for a future block |

Records removed in Golden Records are removed from the website after the next full sync.

## Choose when it syncs

Under **Sync schedule** on the settings page, pick one:

- **Every 2, 4, 6, 12 or 24 hours.** The default is every 4 hours.
- **On these days**, at a time you choose. Tick the days and set the time. Tick just one day to sync once a week, for example every Saturday at 7:30 after the club's shoot has been entered.

![The sync schedule setting, set to Saturdays at 7:30](docs/images/sync-schedule.png)

Times are in your site's time zone (set under **Settings → General**). A sync starts within about 10 minutes of the chosen time. WordPress only runs scheduled jobs when someone visits the site, so on a very quiet site it starts at the first visit after that time.

If you choose **On these days** but tick no days, the old schedule is kept and you'll see a warning. **Sync now** always works, whatever the schedule.

## Privacy settings

Also on the settings page:

- **Consent** (on by default, recommended): only archers whose consent box is ticked in Golden Records Online are named.
- **Archers without consent**: show their score as "Club archer", or leave the row out altogether.
- **Adult names**: full name (Jane Smith), first name and initial (Jane S.), or initials (JS).
- **Junior names**: the same choices; initials by default. An archer who can't be matched to a member is treated as a junior.

Changes apply to your pages straight away; no new sync is needed. The plugin also adds suggested wording to WordPress's privacy policy guide (**Settings → Privacy**).

## Add the Personal Bests Leaderboard

1. Edit a page (or create one), click **+** and search for **Personal Bests Leaderboard**.
2. The block shows ranked personal bests, one table per round, bow class and age group, with rank, archer, score, hits, golds and date.
3. Adjust it in the block sidebar (the settings panel on the right; click the block if it isn't showing):
   - **Filter**: fix the round, bow class and/or age group for this block. See [One page per category](#one-page-per-category).
   - **Display**: **Archers per table** (1 to 50, default 10), **Show rank changes**, **Show date shot**.
   - **Visitor filter**: **Show filter to visitors**. See [The visitor filter](#the-visitor-filter).

### Rank change arrows

With **Show rank changes** on, the rank column shows how each archer has moved since Golden Records last ranked them:

- **▲2** (green): up two places
- **▼1** (red): down one place
- **★**: a new entry

No mark means no change. Screen readers announce these as "Up 2", "Down 1" and "New entry".

## Add the Club Records board

1. Edit a page, click **+** and search for **Club Records**.
2. The block shows your club's standing record for each round and age group, one table per bow class.
3. In the block sidebar:
   - **Filter**: fix the bow class, round and/or age group. See [One page per category](#one-page-per-category).
   - **Visitor filter**: **Show filter to visitors**.
   - **Columns**: **Hits, golds and 10s** (off by default), **Date shot** (on), **Where shot** (off).

## Add the Handicaps table

1. Edit a page, click **+** and search for **Handicaps**.
2. The block shows each member's current handicap, one table per bow class, with a column each for outdoor and indoor. Lower is better, so the best handicaps are at the top. An empty cell means the archer has no current handicap of that kind.
3. In the block sidebar:
   - **Filter**: fix the bow class, **Indoor or outdoor** and/or age group. See [One page per category](#one-page-per-category).
   - **Visitor filter**: **Show filter to visitors**.
   - **Display**: **Order** (best handicap first, or by name), **Age group column** (on), **Date achieved** (off; shows the date under each handicap).

Handicaps come from Golden Records Online's current handicaps list, which it only provides for UK clubs. Archers marked as archived in Golden Records are left out. Age groups come from the members list. The privacy settings apply here exactly as they do in the other blocks.

## One page per category

All three blocks have a **Filter** panel in the block sidebar. Whatever you pick there is fixed for that block, so you can build a page per category, for example:

- a "Recurve records" page: Club Records with **Bow class** set to Recurve
- a "Juniors" page: Personal Bests Leaderboard with **Age group** set to a junior age group
- a "Portsmouth" page: Club Records or the leaderboard with **Round** set to Portsmouth
- an "Indoor handicaps" page: Handicaps with **Indoor or outdoor** set to Indoor

Leave a setting on "All …" to show everything. The lists in the sidebar come from your synced data, so run a sync before setting these up.

## The visitor filter

All three blocks show visitors a small filter above the tables, so they can narrow a long page down themselves: by round, bow class and age group, or for Handicaps by bow class, indoor or outdoor, and age group. It works instantly in the browser without reloading the page, and shows "No … match this filter" if nothing fits.

![Club Records with the visitor filter set to Recurve, Senior Women](docs/images/club-records-filter.png)

![Personal Bests Leaderboard with the visitor filter set to Compound, Senior Men, showing rank change arrows](docs/images/personal-bests-filter.png)

![Handicaps with the visitor filter set to Recurve, Outdoor](docs/images/handicaps-filter.png)

- Anything you fixed in the block's **Filter** panel isn't offered to visitors. A page set to Compound only lets visitors choose a round and age group.
- To hide the filter, turn off **Show filter to visitors** under **Visitor filter** in the block sidebar. It is on by default.

## Try it without an API key (demo data)

The separate **ClubQuiver – Demo Data** add-on fills the plugin with an invented club, "Mockingbird Bowmen" (about 40 archers, five seasons of scores, records, personal bests and handicaps), so you can build and show your pages before you have a key. It never contacts Golden Records Online, and if a real key is saved it isn't used or sent anywhere while the add-on is active.

1. Install and activate ClubQuiver first (version 1.0.0 or later).
2. Download `clubquiver-demo-….zip` from the **Assets** of the [latest release](https://github.com/tanzy/clubquiver/releases/latest), then upload it under **Plugins → Add New Plugin → Upload Plugin** and activate it.
3. The demo data loads in the background within a minute or so. Refresh **Settings → ClubQuiver** to follow it; **Sync now** starts it again.
4. Add the blocks to a page as described above.

**Switching to your real data:** deactivate (and delete, if you like) the demo add-on, save your API key under **Settings → ClubQuiver**, then click **Sync now**. The real data replaces the demo data.

## Questions and troubleshooting

**A notice says the plugin's tables could not be created.** ClubQuiver shows this on the Plugins screen and on **Settings → ClubQuiver** when the database refused to create its tables. The notice gives the database's message. Fix the cause (usually database permissions), then click **Try again**. Nothing retries automatically.

**"Test connection" fails.** Check the key was pasted whole, with no spaces, and that the Golden Records user it belongs to still exists. The message on the page says what the API replied.

**An archer's name isn't shown, or shows as "Club archer".** They haven't ticked the consent box in Golden Records Online, or they're a junior (shown as initials by default). Ask your records officer, or change the privacy settings.

**Handicaps and classifications say "skipped".** Golden Records Online only provides these for UK clubs. Outside the UK the Handicaps block stays empty.

**A list says "skipped" in Sync status.** The key's Golden Records user isn't allowed to read that list. Ask your Club Admin about the user's role.

**The page shows "No club records to show yet.", "No personal bests to show yet." or "No handicaps to show yet."** No sync has finished yet, or the block's **Filter** settings match nothing. Check **Sync status**, then the block sidebar.

**New scores aren't showing.** They appear after the next sync. Click **Sync now**, or check the schedule. Golden Records only allows a limited number of requests per hour, so a sync may pause for a while and carry on by itself.

**Removing the plugin.** Deactivating keeps everything. Deleting the plugin from the Plugins page removes its settings, stored data and schedule.

### WP-CLI

If your host gives you WP-CLI:

```sh
wp clubquiver sync          # run a full sync now, waiting out rate limits
wp clubquiver sync --force  # restart even if a sync is in progress
wp clubquiver status        # last run's results and stored row counts
```

---

# For developers

The code is at <https://github.com/Tanzy/ClubQuiver>. Bug reports, ideas and pull requests are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md), and use the issue templates on GitHub.

## How it works

```
Golden Records API ──(WP-Cron on the chosen schedule, rate-limited)──▶ local tables (wp_clubquiver_*) ──▶ blocks
```

- Pages never call the API. Blocks read from the plugin's own tables.
- The API allows 1 request/second, 20/minute and 200/hour. A full sync is roughly 13 requests plus one per extra 1,000 rows, and it pauses and resumes on its own at a limit.
- Settings `schedule` is `interval` or `days`; `sync_days` uses 0 = Sunday … 6 = Saturday, and `sync_time` is HH:MM in the site time zone. Days mode queues single events that are re-queued after each run.
- Archers are matched to members by member ID where the data has one (club records, handicaps, scores), otherwise by name (personal bests).
- The API key is encrypted with libsodium, keyed from the site's `AUTH_KEY` salt.
- The visitor filters are client-side (`blocks/*/view.js`), using `form.grc-filter`, `select[data-grc-filter]` and `data-round` / `data-bow-class` / `data-age-group` on each table or row. The Handicaps block's type filter hides columns instead: its cells carry `data-type`, and `data-has-value` where there is a handicap. The `showFilter` attribute defaults to on, and dimensions fixed by the block's attributes are left out of the form.

## Development

Requires PHP 7.4+ (tested on 8.3) and Composer. There is no JavaScript build step: the block editor script uses WordPress globals directly.

```sh
composer install
composer test        # PHPUnit (unit tests; no WordPress needed)
composer lint        # WordPress coding standards + PHP 7.4 compatibility
composer check       # everything CI runs: tests, lint, JS syntax, both zips
composer dev-site    # throwaway WordPress + SQLite site with the plugin and demo data
```

`composer dev-site` installs WordPress core, WP-CLI and SQLite through Composer into `/tmp/grc-site` (no MySQL or web server needed), symlinks the plugin and demo add-on from your checkout, and syncs the demo data. Add `-- serve` to serve it on <http://127.0.0.1:8080> (admin / admin), `-- sync` to re-sync the demo data, or `-- reset` to start again. The first run takes a few minutes; later runs reuse the site.

Working with an AI coding agent? [AGENTS.md](AGENTS.md) covers the architecture, the rules that must not be broken, conventions, common tasks and repository quirks. It is the one file to edit: Codex, Cursor, Copilot, Windsurf, Junie and most other agents read it directly, `CLAUDE.md` and `GEMINI.md` import it, `.aider.conf.yml` loads it for Aider, and `.github/copilot-instructions.md` tells Copilot Chat to read it. See [Agent instruction files](AGENTS.md#agent-instruction-files).

If `phpcs` says the WordPress standard is not installed, register the sniffs manually:

```sh
vendor/bin/phpcs --config-set installed_paths "$(pwd)/vendor/wp-coding-standards/wpcs,$(pwd)/vendor/phpcompatibility/php-compatibility,$(pwd)/vendor/phpcompatibility/phpcompatibility-paragonie,$(pwd)/vendor/phpcompatibility/phpcompatibility-wp,$(pwd)/vendor/phpcsstandards/phpcsextra,$(pwd)/vendor/phpcsstandards/phpcsutils"
```

### Mock API for local testing

`dev/mock-api` is a small read-only stand-in for the Golden Records API with an invented club's data. It enforces the same keys, User-Agent rule, paging and rate limits. Use it to try the plugin end to end without a real key:

```sh
composer mock-api    # serves http://127.0.0.1:8787
```

Then, on a development site, add `define( 'CLUBQUIVER_API_BASE_URL', 'http://127.0.0.1:8787' );` to `wp-config.php` and save `mock-guest-key` as the API key. See [dev/mock-api/README.md](dev/mock-api/README.md) for the keys, options (non-UK club, injected errors, no paging header) and the points where the mock has to guess how the real API behaves.

### Demo data add-on (no API key)

`addons/clubquiver-demo` is a separate plugin, **ClubQuiver – Demo Data**, for showing the plugin on a hosted or test site before you have an API key. While it is active, the main plugin's requests to Golden Records Online are answered on the site itself (through WordPress's `pre_http_request` filter) with the mock's invented club, "Mockingbird Bowmen". No server, network call or key is needed, and a saved real key is never sent while it is active.

1. Install and activate ClubQuiver (the main zip).
2. Upload the demo zip (`clubquiver-demo-<version>.zip` from the Assets of a GitHub release, `clubquiver-demo-<version>-<commit>` from a CI run's Artifacts, or `composer package-demo` locally) under **Plugins → Add New → Upload Plugin** and activate it.
3. The first sync starts on the next page load and finishes within a minute or so (WP-Cron runs when the site gets visits; refresh **Settings → ClubQuiver** to follow it). Then add the blocks to a page.

To switch to real data, deactivate the add-on, save your API key and click **Sync now**; the real sync replaces the demo rows. With no key saved, deactivating it simply stops syncing.

The add-on is not on WordPress.org. Each GitHub release has its zip attached (the release workflow builds it as `clubquiver-demo-<version>.zip`; it always has the same version as ClubQuiver), and the add-on checks the latest release for updates through the `Update URI` header (`src/Updater.php`), so new versions appear on the Plugins screen with "Update now". The check runs only while the add-on is active, and ClubQuiver itself has none: it updates from WordPress.org.

The main plugin supports this through the `clubquiver_api_key` filter, which the add-on uses to supply a key when none is saved. The add-on's data comes from `dev/mock-api/src`, copied in by `bin/build-demo-zip.sh`, so the plugin, its tests and the demo all use the same invented club.

### Building the plugin zip

Every CI run (push, pull request, or **Actions → CI → Run workflow**) ends with a `package` job, which runs once the tests and lint pass:

1. Open the workflow run in the **Actions** tab.
2. Under **Artifacts** on the run's Summary page, download `clubquiver-<version>-<commit>`.
3. In WordPress, go to **Plugins → Add New → Upload Plugin** and upload that zip as it is.

The zip is only kept as a workflow artifact. It is not published as a release, only people with access to this repository can download it, and GitHub deletes it after 30 days.

To build it locally:

```sh
composer package     # or bin/build-zip.sh; writes dist/clubquiver-<version>.zip
```

The package contains only git-tracked files minus those listed in `.distignore`. The build fails if the version in the plugin header, `CLUBQUIVER_VERSION` and the `readme.txt` Stable tag don't match, if a development file slips in, or if any PHP file has a syntax error.

### Releasing to WordPress.org

Work goes into `main` as normal. When you decide to release, you publish a GitHub release and the plugin is published to the WordPress.org plugin directory for you. You never use SVN and never edit the version by hand.

One-time setup:

1. **Settings → Environments → New environment**, named `wordpress-org`. Add two secrets: `SVN_USERNAME` (your WordPress.org username) and `SVN_PASSWORD` (your WordPress.org SVN password, set under Account & Security on your WordPress.org profile). Optionally add yourself as a required reviewer, so each release waits for your approval.
2. **Settings → Actions → General**: tick "Allow GitHub Actions to create and approve pull requests", so the release can open its follow-up pull request.

To release (works from the GitHub mobile app):

1. **Releases → Draft a new release.** Create a tag that is the new version with no prefix, for example `1.0.1`, targeting `main`. Write the release notes as a bullet list of what changed. These become the changelog on WordPress.org. "Generate release notes" works too.
2. Click **Publish release**. The **Release to WordPress.org** workflow runs the tests, puts the version and your notes into the plugin header, `readme.txt` Stable tag and `readme.txt` changelog, and publishes to `trunk` and `tags/1.0.1`. It also attaches the plugin zip (`clubquiver-1.0.1.zip`, the same package sent to WordPress.org) and the demo add-on zip (`clubquiver-demo-1.0.1.zip`) to the GitHub release.
3. The workflow then opens a pull request called "Release 1.0.1" that puts the same version and changelog into `main`. Merge it.

Pre-releases and drafts do nothing. A version that already exists on WordPress.org is never overwritten, so fix a bad release with a new version. To rehearse, use **Actions → Release to WordPress.org → Run workflow**: it lists what would be committed and commits nothing. Banners, icons and screenshots for the plugin page go in a `.wordpress-org/` folder (copied to SVN `assets/`, not into the plugin zip).

`bin/stamp-release.sh <version> <notes-file>` does the stamping and can be run locally to preview it. The SVN publishing itself uses the [10up deploy action](https://github.com/10up/action-wordpress-plugin-deploy), pinned to a commit.

### Layout

```
clubquiver.php            bootstrap + autoloader
uninstall.php             drops tables and options
src/Api/                  read-only client, rate limiter, GET-only HTTP transport
src/Sync/                 endpoint list, field mappers (privacy whitelist), resumable sync engine
src/Data/                 table schema, writer, read queries
src/Privacy/              NamePolicy (consent / junior / name-format rules), MemberIndex
src/Security/KeyVault     encrypts the API key (libsodium)
src/Support/              clock and key-value store seams, swapped for fakes in tests
src/Blocks/               leaderboard, club records and handicaps blocks (PHP render)
src/Admin/SettingsPage    settings, test connection, sync status
src/Cli/                  WP-CLI commands
dev/mock-api/             local mock of the API (development only, not packaged)
addons/clubquiver-demo/   demo data add-on (its own zip; not in the main package)
bin/build-zip.sh          builds and checks the installable zip
bin/build-demo-zip.sh     builds the demo add-on zip (bundles dev/mock-api/src)
bin/check.sh              runs every CI check locally (composer check)
bin/dev-site.sh           throwaway WordPress + SQLite dev site (composer dev-site)
blocks/*/                 block.json, editor script and styles per block
tests/                    PHPUnit tests, fakes, and end-to-end sync tests against the mock
```

## To confirm with a real API key

The code follows the [API docs](https://api2.archery-records.net/help) and its [Swagger spec](https://api2.archery-records.net/swagger/docs/v2), but some details aren't documented. The code handles each case defensively; these are the things to check:

1. **Paging header:** the docs say a header gives the page count but don't name it. The client reads a JSON `Paging-Headers` header (`nextPage` / `totalPages`), and otherwise keeps paging while pages come back full.
2. **Rank change values:** `rank_change` / `change_in_rank` formats are undocumented. Signed numbers and up/down/new/same are understood.
3. **Guest key access:** which lists a Guest key can read. The sync status table will show any that are skipped.
4. **Date formats:** ISO and UK `dd/mm/yyyy` are both parsed.
5. **Terms of use:** whether Golden Records' terms allow publishing club data on a public website.
6. **Club record status:** the values of `status` aren't documented. All records in the feed are treated as valid, and if it also holds beaten records, only the best score per round, bow class, age group and type is shown.

## License

MIT. See [LICENSE](LICENSE).
