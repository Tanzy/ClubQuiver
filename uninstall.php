<?php
/**
 * Removes all plugin data when the plugin is deleted.
 *
 * @package ClubQuiver
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Data/Schema.php';

ClubQuiver\Data\Schema::drop();

foreach ( array( 'clubquiver_settings', 'clubquiver_sync_state', 'clubquiver_club_settings', 'clubquiver_last_success', 'clubquiver_cache_version', 'clubquiver_rate_log', 'clubquiver_rate_block_until', 'clubquiver_db_error' ) as $clubquiver_option ) {
	delete_option( $clubquiver_option );
}

wp_clear_scheduled_hook( 'clubquiver_sync_start' );
wp_clear_scheduled_hook( 'clubquiver_sync_step' );

// Rendered block cache.
global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- one-off cleanup of this plugin's own transients.
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( '_transient_clubquiver_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_clubquiver_' ) . '%'
	)
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery
