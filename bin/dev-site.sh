#!/usr/bin/env bash
#
# Sets up a throwaway WordPress site for trying the plugin end to end, with
# no MySQL and no web server to install: WordPress core, WP-CLI and the
# SQLite database integration all come from Composer, and PHP's built-in
# server serves the site.
#
#   bin/dev-site.sh                 install the site and load demo data (reuses an existing site)
#   bin/dev-site.sh serve           ...then serve it on http://127.0.0.1:8080 (foreground)
#   bin/dev-site.sh sync            ...re-sync the demo data (about a minute: the rate limiter still applies)
#   bin/dev-site.sh reset [serve]   delete the site and start again
#
# Environment:
#   GRC_SITE_DIR   where the site lives        (default /tmp/grc-site)
#   GRC_SITE_PORT  port for "serve"            (default 8080)
#   GRC_DEMO       1 = activate the demo add-on and sync its data (default 1)
#
# Log in at /wp-admin as admin / admin. Run WP-CLI against the site with:
#   "$GRC_SITE_DIR/vendor/bin/wp" --path="$GRC_SITE_DIR/wordpress" --allow-root <command>
#
# The plugin and demo add-on are symlinked from this checkout, so edits show
# up on the next page load without reinstalling.
#
# Why Composer: some sandboxes (including Claude's cloud environment) block
# wordpress.org, so `wp core download` fails, but Packagist and GitHub work.
# The first run clones packages and can take 5 to 10 minutes; later runs
# reuse the site.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SITE="${GRC_SITE_DIR:-/tmp/grc-site}"
PORT="${GRC_SITE_PORT:-8080}"
DEMO="${GRC_DEMO:-1}"
URL="http://127.0.0.1:$PORT"
WP_DIR="$SITE/wordpress"

export COMPOSER_ALLOW_SUPERUSER=1

log() { echo "dev-site: $*" >&2; }

wp() {
	"$SITE/vendor/bin/wp" --path="$WP_DIR" --allow-root "$@"
}

if [ "${1:-}" = "reset" ]; then
	log "removing $SITE"
	rm -rf "$SITE"
	shift
fi

mkdir -p "$SITE"

# --- WordPress core, WP-CLI and the SQLite integration, via Composer. --------
if [ ! -x "$SITE/vendor/bin/wp" ] || [ ! -f "$WP_DIR/wp-includes/version.php" ]; then
	log "installing WordPress core, WP-CLI and SQLite integration (first run is slow)"
	cat >"$SITE/composer.json" <<'JSON'
{
    "name": "grc/dev-site",
    "description": "Throwaway WordPress site for developing clubquiver. Created by bin/dev-site.sh.",
    "type": "project",
    "repositories": [
        { "type": "vcs", "url": "https://github.com/WordPress/sqlite-database-integration" }
    ],
    "require": {
        "johnpbloch/wordpress-core": "*",
        "wp-cli/wp-cli-bundle": "*",
        "wordpress/sqlite-database-integration": "dev-main"
    },
    "extra": { "wordpress-install-dir": "wordpress" },
    "config": { "allow-plugins": false }
}
JSON
	(cd "$SITE" && composer install --no-interaction --no-progress --quiet)
	# johnpbloch/wordpress-core installs into vendor/ without its installer plugin.
	if [ ! -f "$WP_DIR/wp-includes/version.php" ]; then
		rm -rf "$WP_DIR"
		cp -r "$SITE/vendor/johnpbloch/wordpress-core" "$WP_DIR"
	fi
fi

# --- SQLite drop-in. ----------------------------------------------------------
# sqlite-database-integration is a monorepo: the plugin is in
# packages/plugin-sqlite-database-integration, and its wp-includes/database is a
# symlink to packages/mysql-on-sqlite/src that doesn't survive being copied.
SQLITE_PLUGIN="$WP_DIR/wp-content/plugins/sqlite-database-integration"
if [ ! -f "$WP_DIR/wp-content/db.php" ]; then
	log "installing the SQLite database drop-in"
	PKG="$SITE/vendor/wordpress/sqlite-database-integration"
	SRC="$PKG"
	[ -d "$PKG/packages/plugin-sqlite-database-integration" ] && SRC="$PKG/packages/plugin-sqlite-database-integration"
	rm -rf "$SQLITE_PLUGIN"
	mkdir -p "$WP_DIR/wp-content/plugins"
	cp -rL "$SRC" "$SQLITE_PLUGIN" 2>/dev/null || cp -r "$SRC" "$SQLITE_PLUGIN"
	if [ -L "$SQLITE_PLUGIN/wp-includes/database" ] || [ ! -e "$SQLITE_PLUGIN/wp-includes/database" ]; then
		if [ -d "$PKG/packages/mysql-on-sqlite/src" ]; then
			rm -rf "$SQLITE_PLUGIN/wp-includes/database"
			cp -r "$PKG/packages/mysql-on-sqlite/src" "$SQLITE_PLUGIN/wp-includes/database"
		fi
	fi
	sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE_PLUGIN#" \
		-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
		"$SQLITE_PLUGIN/db.copy" >"$WP_DIR/wp-content/db.php"
fi

# --- wp-config and install. ---------------------------------------------------
if [ ! -f "$WP_DIR/wp-config.php" ]; then
	log "writing wp-config.php"
	wp config create --dbname=wordpress --dbuser=unused --dbpass=unused --dbhost=localhost --skip-check --quiet \
		--extra-php <<'PHP'
define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', 'wordpress.sqlite' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
// No update checks or other calls out: sandboxes often block wordpress.org and
// every page would wait for it to time out. 127.0.0.1 (the mock API) still works.
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
PHP
fi

FRESH=0
if ! wp core is-installed 2>/dev/null; then
	FRESH=1
	log "installing WordPress at $URL"
	wp core install --url="$URL" --title="ClubQuiver dev" --admin_user=admin --admin_password=admin \
		--admin_email=admin@example.invalid --skip-email --quiet
	wp rewrite structure '/%postname%/' --quiet
fi

# --- Answer WordPress.org requests locally (they only fail in a sandbox). ----
mkdir -p "$WP_DIR/wp-content/mu-plugins"
cat >"$WP_DIR/wp-content/mu-plugins/grc-dev-site.php" <<'PHP'
<?php
// Created by bin/dev-site.sh. Answers WordPress.org update and directory
// requests with an empty reply, so they don't fail and fill the debug log.
add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'wordpress.org' !== $host && '.wordpress.org' !== substr( $host, -14 ) ) {
			return $pre;
		}
		return array( 'headers' => array(), 'body' => '{}', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
	},
	1,
	3
);
PHP

# --- This checkout's plugins, symlinked. -------------------------------------
ln -sfn "$ROOT" "$WP_DIR/wp-content/plugins/clubquiver"
ln -sfn "$ROOT/addons/clubquiver-demo" "$WP_DIR/wp-content/plugins/clubquiver-demo"

wp plugin activate clubquiver --quiet
if [ "$DEMO" = "1" ]; then
	wp plugin activate clubquiver-demo --quiet
	if [ "$FRESH" = "1" ] || [ "${1:-}" = "sync" ]; then
		log "syncing demo data (about a minute: requests are spaced out as for the real API)"
		wp clubquiver sync --force
	fi
fi

log "ready: $WP_DIR (admin / admin)"
log "WP-CLI: $SITE/vendor/bin/wp --path=$WP_DIR --allow-root ..."
log "debug log: $WP_DIR/wp-content/debug.log"

if [ "${1:-}" = "serve" ]; then
	# The address is stored in the database; follow GRC_SITE_PORT if it changed.
	if [ "$(wp option get home)" != "$URL" ]; then
		wp option update home "$URL" --quiet
		wp option update siteurl "$URL" --quiet
	fi
	log "serving $URL (Ctrl+C to stop)"
	exec php -S "127.0.0.1:$PORT" -t "$WP_DIR"
fi
