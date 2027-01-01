# Contributing to ClubQuiver

Thanks for helping. ClubQuiver is a WordPress plugin that copies an archery club's data from Golden Records Online and shows it with blocks. Bug reports, ideas, documentation fixes and code are all welcome.

## Reporting a problem or suggesting something

[Open an issue](https://github.com/Tanzy/ClubQuiver/issues/new/choose) and pick a template. Please:

- Say which versions of ClubQuiver, WordPress and PHP you use.
- Never paste your API key, or real member details (names, dates of birth, contact details). Describe the problem or use the demo data instead.
- Search existing issues first.

Questions about using the plugin are best asked in the [WordPress.org support forum](https://wordpress.org/support/plugin/clubquiver/). Security problems should not go in a public issue: use [GitHub's private vulnerability reporting](https://github.com/Tanzy/ClubQuiver/security/advisories/new).

## Making a change

1. Fork the repository and create a branch from `main`.
2. Run `composer install`, then make your change. You do not need a Golden Records API key: `composer dev-site` builds a throwaway WordPress site with the demo data (see "For developers" in [README.md](README.md)).
3. Add or update tests in `tests/Unit/` for anything that is not pure markup.
4. Run `composer check`. It runs everything CI runs (tests, coding standards, JS syntax, packaging).
5. If you change something visitors or admins can see, update both `README.md` and `readme.txt`.
6. Open a pull request against `main` and describe what you changed and how you checked it.

`main` is protected: the `lint`, `test (7.4)`, `test (8.1)` and `test (8.3)` checks must pass before merging. Releases are made by the maintainer, so please do not change version numbers.

## Rules that must not be broken

- **Read-only.** The plugin only sends GET requests to Golden Records Online.
- **Privacy.** A new API field is stored only if it is added to the mapper's explicit whitelist. Never store addresses, dates of birth, emails, phone numbers, membership numbers or notes.
- **No API calls on page render.** Blocks read the plugin's own tables.
- **PHP 7.4** compatible code, and no JavaScript build step.
- **Escape on output, sanitise on input.**
- User-facing text is translatable and written in British English.

[AGENTS.md](AGENTS.md) has the full architecture, conventions and common tasks (adding a block, syncing a new API list).

## Licence

By contributing you agree that your work is released under the project's licence (see [LICENSE](LICENSE)).
