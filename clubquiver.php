<?php
/**
 * Plugin Name:       ClubQuiver for Golden Records
 * Description:       Shows your archery club's Golden Records Online data (personal bests, club records, scores, handicaps and classifications) on your WordPress site. Read-only.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            demote
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       clubquiver
 *
 * @package ClubQuiver
 */

defined( 'ABSPATH' ) || exit;

define( 'CLUBQUIVER_VERSION', '1.0.0' );
define( 'CLUBQUIVER_FILE', __FILE__ );
define( 'CLUBQUIVER_DIR', plugin_dir_path( __FILE__ ) );
define( 'CLUBQUIVER_URL', plugin_dir_url( __FILE__ ) );

/*
 * PSR-4 autoloader for the ClubQuiver namespace, so the plugin runs without
 * Composer in production. Composer is only used for development tools.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'ClubQuiver\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$file = CLUBQUIVER_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'ClubQuiver\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClubQuiver\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'ClubQuiver\\Plugin', 'boot' ) );
