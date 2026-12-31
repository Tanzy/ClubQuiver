<?php
/**
 * WP-CLI commands: `wp clubquiver sync`, `wp clubquiver status`.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Cli;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Data\Repository;
use ClubQuiver\Plugin;
use ClubQuiver\Settings;
use ClubQuiver\Sync\Syncer;

final class Command {

	/**
	 * Run a full sync in the foreground, waiting out rate limits.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Restart even if a sync is already in progress.
	 *
	 * @param string[]             $args  Positional args.
	 * @param array<string,string> $assoc Options.
	 */
	public function sync( array $args, array $assoc ): void {
		if ( ! Settings::can_connect() ) {
			\WP_CLI::error( 'No API key configured (Settings → ClubQuiver).' );
		}

		$syncer = Plugin::syncer();
		if ( ! $syncer->start( ! empty( $assoc['force'] ) ) ) {
			\WP_CLI::error( 'A sync is already running. Use --force to restart it.' );
		}

		do {
			$result = $syncer->step( 60.0 );
			$state  = $syncer->state();
			if ( ! $result['done'] && $result['retry_after'] > 0 ) {
				\WP_CLI::log( sprintf( 'Rate limit: waiting %ds (at %s)…', $result['retry_after'], $state['current'] ?? '-' ) );
				sleep( $result['retry_after'] );
			}
		} while ( ! $result['done'] );

		Plugin::bump_cache_version();
		$this->print_results( $syncer->state() );

		if ( ! empty( $syncer->state()['error'] ) ) {
			\WP_CLI::error( $syncer->state()['error'] );
		}
		\WP_CLI::success( 'Sync complete.' );
	}

	/**
	 * Show the last sync's results and stored row counts.
	 */
	public function status(): void {
		$state = Plugin::syncer()->state();
		if ( ! $state ) {
			\WP_CLI::log( 'No sync has run yet.' );
		} else {
			\WP_CLI::log( Plugin::syncer()->is_running( $state ) ? 'Sync in progress.' : 'Last sync finished.' );
			$this->print_results( $state );
		}
		$last = (float) get_option( Syncer::LAST_OK_KEY, 0 );
		\WP_CLI::log( 'Last success: ' . ( $last ? gmdate( 'Y-m-d H:i:s', (int) $last ) . ' UTC' : 'never' ) );

		$rows = array();
		foreach ( ( new Repository() )->counts() as $table => $count ) {
			$rows[] = array(
				'table' => $table,
				'rows'  => $count,
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'table', 'rows' ) );
	}

	/**
	 * @param array<string,mixed> $state Sync state.
	 */
	private function print_results( array $state ): void {
		$rows = array();
		foreach ( (array) ( $state['results'] ?? array() ) as $slug => $r ) {
			$rows[] = array(
				'data'    => $slug,
				'status'  => $r['status'],
				'rows'    => $r['rows'],
				'removed' => $r['deleted'],
				'message' => $r['message'],
			);
		}
		if ( $rows ) {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'data', 'status', 'rows', 'removed', 'message' ) );
		}
	}
}
