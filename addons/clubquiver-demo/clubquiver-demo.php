<?php
/**
 * Plugin Name:       ClubQuiver – Demo Data
 * Description:       Shows ClubQuiver for Golden Records working without an API key. Its requests to Golden Records Online are answered on your site with invented data for a made-up club ("Mockingbird Bowmen"). For demonstrations only: deactivate it to use your real club's data.
 * Version:           0.2.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Requires Plugins:  clubquiver
 * Author:            demote
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       clubquiver-demo
 * Update URI:        https://github.com/tanzy/clubquiver
 *
 * @package ClubQuiverDemo
 */

defined( 'ABSPATH' ) || exit;

define( 'CLUBQUIVER_DEMO_VERSION', '0.2.0' );

/*
 * The invented club comes from the main repository's dev/mock-api/src. The
 * build script (bin/build-demo-zip.sh) copies it into mock/; when the add-on
 * is run straight from a checkout of the repository, it is read from there.
 */
$clubquiver_demo_mock = __DIR__ . '/mock';
if ( ! is_readable( $clubquiver_demo_mock . '/MockApi.php' ) && is_readable( dirname( __DIR__, 2 ) . '/clubquiver.php' ) ) {
	// Only inside a checkout of the repository (next to clubquiver.php), never another folder of the site.
	$clubquiver_demo_mock = dirname( __DIR__, 2 ) . '/dev/mock-api/src';
}

if ( ! is_readable( $clubquiver_demo_mock . '/MockApi.php' ) || ! is_readable( $clubquiver_demo_mock . '/Dataset.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'ClubQuiver – Demo Data is incomplete: its demo data files are missing. Build it with bin/build-demo-zip.sh and upload the zip again.', 'clubquiver-demo' ) . '</p></div>';
		}
	);
	return;
}

if ( ! class_exists( 'ClubQuiver\\MockApi\\MockApi' ) ) {
	require_once $clubquiver_demo_mock . '/Dataset.php';
	require_once $clubquiver_demo_mock . '/MockApi.php';
}
require_once __DIR__ . '/src/Interceptor.php';
require_once __DIR__ . '/src/Lifecycle.php';
require_once __DIR__ . '/src/Updater.php';

add_filter( 'clubquiver_api_key', array( 'ClubQuiverDemo\\Interceptor', 'api_key' ) );
add_filter( 'pre_http_request', array( 'ClubQuiverDemo\\Interceptor', 'pre_http_request' ), 10, 3 );

// Updates come from GitHub releases, not WordPress.org.
ClubQuiverDemo\Updater::register();

register_activation_hook( __FILE__, array( 'ClubQuiverDemo\\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClubQuiverDemo\\Lifecycle', 'deactivate' ) );

add_action( 'init', array( 'ClubQuiverDemo\\Lifecycle', 'maybe_start_sync' ) );
add_action( 'admin_notices', array( 'ClubQuiverDemo\\Lifecycle', 'notice' ) );
