# Mock Golden Records API

A local, read-only stand-in for `https://api2.archery-records.net`, for developing and testing the plugin (or poking at the API with Bruno, Postman or curl) without a real API key.

It serves an invented club, "Mockingbird Bowmen", with about 40 members and 1,200 scores. The data is generated from a fixed seed, so it's the same every time. It needs only PHP (7.4+) and has no dependencies.

**Development only.** The `dev/` folder is never put in the plugin zip; `bin/build-zip.sh` fails if it is. The separate demo data add-on (`addons/clubquiver-demo`, see the main README) bundles `src/` to answer the plugin's requests in-process on sites without a key.

## Start it

```sh
composer mock-api
# or, without Composer:
php -S 127.0.0.1:8787 dev/mock-api/server.php
```

Open <http://127.0.0.1:8787/> for a list of endpoints and keys. Each request is logged in the terminal with its status and role.

## Keys

Send `Authorization: Basic <key>` and any non-empty `User-Agent`, as with the real API.

| Key | Role | Can read |
|---|---|---|
| `mock-guest-key` | Guest | everything (the setup the plugin recommends) |
| `mock-admin-key` | Club Admin | everything |
| `mock-records-key` | Records Officer | everything |
| `mock-membership-key` | Membership Officer | settings, reference lists and members only; everything else is `403` |

Any other key gets `401`.

## Point WordPress at it

In `wp-config.php` on a **development** site:

```php
define( 'CLUBQUIVER_API_BASE_URL', 'http://127.0.0.1:8787' );
```

Then go to **Settings → ClubQuiver**, save `mock-guest-key` as the API key, and click **Test connection** and **Sync now**. While the constant is set, the settings page shows a "Development mode" warning with the address in use.

The address can also be changed with the `clubquiver_api_base_url` filter. It must be a plain `http://` or `https://` URL; anything else is ignored and the live API is used.

Things that commonly get in the way:

- **`WP_HTTP_BLOCK_EXTERNAL`**: if your site sets this, WordPress blocks `127.0.0.1`. Add `define( 'WP_ACCESSIBLE_HOSTS', '127.0.0.1' );`.
- **WordPress in Docker (wp-env, Local, DDEV...)**: inside the container `127.0.0.1` is the container itself. Start the mock on all interfaces (`php -S 0.0.0.0:8787 dev/mock-api/server.php`) and use `http://host.docker.internal:8787` or your tool's equivalent.
- **Rate limits**: the plugin spaces requests about 1.2 s apart, so a full sync takes 20 seconds or more, just as it would against the real API.

## Bruno, Postman, curl

```sh
curl -H 'Authorization: Basic mock-guest-key' -H 'User-Agent: me/1.0' \
  'http://127.0.0.1:8787/api/scores?pageNumber=2&pageSize=1000' -i
```

If you imported the OpenAPI spec into Bruno, add `http://127.0.0.1:8787` as a second environment's base URL and use a mock key.

## Options

Set these as environment variables when starting the server, e.g. `GR_MOCK_UK=0 composer mock-api`.

| Variable | Default | Effect |
|---|---|---|
| `GR_MOCK_RATE_LIMIT` | `on` | Enforce 1 request/second, 20/minute and 200/hour per key; answer `429` with `Retry-After` when exceeded. |
| `GR_MOCK_UK` | `on` | `0` behaves like a non-UK club: handicaps and classifications return `403`. |
| `GR_MOCK_PAGING_HEADER` | `on` | `0` leaves out the `Paging-Headers` header, so clients must page by row count. |
| `GR_MOCK_FAULTS` | none | Force errors, e.g. `api/scores=500,api/rounds=404`. |
| `GR_MOCK_SEED` | `1` | A different number generates a different club. |
| `GR_MOCK_MEMBERS` | `40` | Club size; scores are about 30 per member. |
| `GR_MOCK_STATE_FILE` | temp dir | Where rate-limit counters are kept between requests. Delete it to reset the limits. |

## What's in the data

- All 25 GET operations in the API's Swagger spec, including lookups, scoresheets (`api/Scoresheets?record_id=`) and achievements filtered by member (`api/Achievements?filter_id=`). Paths are case-insensitive.
- Scores across five seasons, indoor and outdoor; more than 1,000 so `api/scores` has two pages.
- Club records and ranked personal bests derived from the approved scores, so they agree with each other.
- Members with and without consent, juniors and archived members, to exercise the privacy rules.
- Personal details (address, email, phone, notes, membership number, equipment, scoresheet URLs) filled with obvious markers such as `MOCK PII` and `example.invalid`. The plugin must discard them; if one appears on a page, that's a bug.

## Where the mock guesses

The real API doesn't document everything. The mock's choices are listed below. **If tests pass against the mock, that doesn't prove the plugin works with the real API.** Check these with a real key (see "To confirm with a real API key" in the main README):

- The paging header's name and format (`Paging-Headers`, JSON with `totalPages` and `nextPage`).
- Rate limiting answering `429` with a `Retry-After` header, and refused requests not counting towards the limits.
- Which lists each role can read, especially a Guest key.
- The values of `rank_change`/`change_in_rank` and club record `status`.
- The exact bot-protection response to a missing User-Agent.

## Tests

`tests/Unit/MockApiTest.php` checks the mock itself. `tests/Unit/MockApiSyncTest.php` runs the plugin's real client and sync engine against it in-process, on a fake clock. Those tests cover:

- full sync and paging;
- recovery after a `429`;
- role and non-UK skips;
- confirming that no personal details are stored.
