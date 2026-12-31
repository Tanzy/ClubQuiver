<?php
/**
 * Activation, deactivation and the admin notice for the demo data add-on.
 *
 * @package ClubQuiverDemo
 */

namespace ClubQuiverDemo;

defined( 'ABSPATH' ) || exit;

final class Lifecycle {

	/** Set on activation; the first sync starts on the next page load, once the main plugin has booted. */
	public const PENDING = 'clubquiver_demo_pending_sync';

	public static function activate(): void {
		update_option( self::PENDING, 1, false );
	}

	/**
	 * Stop sending requests to the demo: from now on the main plugin uses the
	 * saved key, or stops syncing if there isn't one. Data already loaded
	 * stays until the next real sync replaces it.
	 */
	public static function deactivate(): void {
		delete_option( self::PENDING );
		remove_filter( 'clubquiver_api_key', array( Interceptor::class, 'api_key' ) );
		if ( class_exists( '\ClubQuiver\Plugin' ) ) {
			wp_clear_scheduled_hook( \ClubQuiver\Plugin::HOOK_STEP );
			\ClubQuiver\Plugin::reschedule();
		}
	}

	/**
	 * After activation: schedule regular syncs and load the demo data now.
	 */
	public static function maybe_start_sync(): void {
		if ( ! get_option( self::PENDING ) || ! class_exists( '\ClubQuiver\Plugin' ) ) {
			return;
		}
		delete_option( self::PENDING );
		\ClubQuiver\Plugin::reschedule();
		\ClubQuiver\Plugin::run_start( true );
	}

	/**
	 * Say plainly, on the Plugins and ClubQuiver settings pages, that the data is invented.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_clubquiver' ), true ) ) {
			return;
		}

		if ( ! class_exists( '\ClubQuiver\Plugin' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'ClubQuiver – Demo Data needs ClubQuiver for Golden Records. Install and activate it.', 'clubquiver-demo' ) . '</p></div>';
			return;
		}

		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Demo data is on.', 'clubquiver-demo' ) . '</strong> '
			. esc_html__( 'ClubQuiver shows an invented club, "Mockingbird Bowmen". Nothing is sent to Golden Records Online and no API key is needed. Deactivate ClubQuiver – Demo Data to use your own club\'s data; it is replaced at the next sync.', 'clubquiver-demo' )
			. '</p></div>';
	}
}
