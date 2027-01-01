=== ClubQuiver – Demo Data ===
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: clubquiver
Stable tag: 1.0.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Shows ClubQuiver for Golden Records working without an API key, using invented data.

== Description ==

An add-on for demonstrating ClubQuiver for Golden Records, for example on a test or hosted site before your club has an API key.

While it is active, every request ClubQuiver makes to Golden Records Online is answered on your own site with invented data for a made-up club, "Mockingbird Bowmen" (about 40 members, 1,200 scores over five seasons, club records, personal bests, handicaps and classifications). Nothing is sent over the network and no API key is needed. If a real key is saved, it is not sent anywhere while the add-on is active.

The names are invented. Personal details in the demo data (addresses, emails, phone numbers) are obvious placeholders that ClubQuiver discards, as it does with real data.

== Installation ==

1. Install and activate ClubQuiver for Golden Records, version 1.0.0 or later.
2. Download clubquiver-demo-….zip from the Assets of the latest release at https://github.com/tanzy/clubquiver/releases/latest and upload it under Plugins → Add New → Upload Plugin, and activate it.
3. The demo data loads in the background within a minute or so. Settings → ClubQuiver shows progress; "Sync now" starts it again.
4. Add the Personal Bests Leaderboard, Club Records or Handicaps block to a page.

To switch to your club's real data, deactivate this add-on, save your API key under Settings → ClubQuiver and click "Sync now". The real sync replaces the demo data.

Updates: this add-on is not on WordPress.org. While it is active, new versions published on GitHub appear on the Plugins screen as usual.

== Changelog ==

= 1.0.0 =
* Updates now come from GitHub releases, shown on the Plugins screen.
* From now on the add-on carries the same version as ClubQuiver.

= 0.1.0 =
* First version.
