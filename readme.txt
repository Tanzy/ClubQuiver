=== ClubQuiver for Golden Records ===
Contributors: demote
Tags: archery, sports club, leaderboard, scores, golden records
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Show your archery club's Golden Records Online personal bests, records and handicaps on your website. Read-only.

== Description ==

ClubQuiver copies your club's data from Golden Records Online into WordPress on a schedule and displays it with blocks.

* Personal bests leaderboard block, one table per round, bow class and age group, with rank change arrows.
* Club records block: your standing records, one table per bow class, with optional hits, golds, 10s, date and venue.
* Handicaps block: members' current handicaps, one table per bow class, with outdoor and indoor columns (UK clubs).
* Fix a round, bow class or age group in the block sidebar to make one page per category.
* A filter above the tables lets visitors narrow the page themselves, instantly. It can be turned off per block.
* Sync every 2 to 24 hours, or on chosen days of the week at a chosen time.
* Try it without an API key with the separate ClubQuiver – Demo Data add-on.
* Read-only: the plugin only reads from Golden Records Online and never changes your club's data.
* Respects the API's rate limits; your pages never wait on the API.
* Privacy first: only members who have given consent in Golden Records Online are named, juniors are shown by initials, and contact details, dates of birth and notes are never copied.

Source code, issue tracker and contributing guide: https://github.com/Tanzy/ClubQuiver

Found a bug or have an idea? Open an issue on GitHub. Pull requests are welcome: see CONTRIBUTING.md in the repository. Help with using the plugin goes in the support forum.

This plugin is not made or endorsed by Golden Records Online or Toxik Software Ltd.

= External service =

This plugin connects to the Golden Records Online API (https://api2.archery-records.net) using an API key you provide. It requests your club's settings, members, scores, records, personal bests, handicaps, classifications, achievements and reference lists. Requests are sent on the schedule you choose (every 2–24 hours, or on chosen days of the week at a chosen time) and when you click "Test connection" or "Sync now". Each request includes your site's address in the User-Agent header, as the API requires.

* Golden Records Online terms: https://archery-records.net/terms-and-conditions
* Golden Records Online privacy policy: https://archery-records.net/privacy-policy

== Installation ==

1. Go to Plugins → Add New Plugin → Upload Plugin, upload the clubquiver zip and activate it.
2. Ask your Club Admin for an API key, ideally from a Guest (read-only) user in Golden Records Online.
3. Go to Settings → ClubQuiver, enter the key and save, then click "Test connection" and "Sync now".
4. Choose a sync schedule on the same page: every few hours, or on chosen days at a chosen time.
5. Add the "Personal Bests Leaderboard", "Club Records" or "Handicaps" block to any page, and adjust it in the block sidebar.

== Frequently Asked Questions ==

= Why isn't my name shown? =

Archers are named only if their consent box is ticked in Golden Records Online. Ask your club's records officer.

= A notice says the tables could not be created =

The database refused to create the plugin's tables (usually a permissions problem). Fix the cause, then click "Try again" on the notice. Nothing retries automatically.

= Handicaps and classifications are "skipped" =

Golden Records Online provides these for UK clubs only, so the Handicaps block stays empty elsewhere.

= How do I make a page for one bow class, round or age group? =

Select the block and, in the block sidebar under Filter, choose the bow class, round or age group (for Handicaps: bow class, indoor or outdoor, or age group). That choice is fixed for the block, and it is left out of the visitor filter.

= How do I hide the filter above the tables? =

In the block sidebar, turn off "Show filter to visitors" under Visitor filter.

= What do the arrows next to the rank mean? =

▲ means the archer moved up that many places since Golden Records last ranked them, ▼ means down, and ★ marks a new entry. Turn them off with "Show rank changes" in the block sidebar.

= When does the sync run? =

On the schedule set under Settings → ClubQuiver, in the site's time zone. WordPress runs scheduled jobs when the site gets visits, so on a quiet site a sync starts at the first visit after the chosen time. "Sync now" runs one straight away.

= Can I try it before we have an API key? =

Yes. Install the ClubQuiver – Demo Data add-on alongside this plugin. It fills the blocks with an invented club. Deactivate it, save your key and click "Sync now" to switch to real data.

== Changelog ==

= 1.0.0 =
* First release: sync engine with a flexible schedule, settings page, privacy controls, and the Personal Bests Leaderboard, Club Records and Handicaps blocks with visitor filters.
