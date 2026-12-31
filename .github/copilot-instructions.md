# Copilot instructions

Before answering questions about this repository or changing any code, read [AGENTS.md](../AGENTS.md) in the repository root and follow it. It is the single guide for every coding agent: architecture, commands, rules, conventions and common tasks.

If you can't open AGENTS.md, at least follow these rules, which are never to be broken:

- The plugin only reads from the Golden Records Online API (GET requests only).
- Member contact details, dates of birth, notes and similar personal data are never stored. New API fields reach the database only through the explicit whitelist in `src/Sync/Mapper.php`.
- Pages never call the API; blocks read the plugin's own tables.
- Code must run on PHP 7.4, and block scripts are plain JavaScript with no build step.
- Run `composer check` before finishing a change.
