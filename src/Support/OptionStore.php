<?php
/**
 * KeyValueStore backed by non-autoloaded WordPress options.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Support;

defined( 'ABSPATH' ) || exit;

final class OptionStore implements KeyValueStore {

	public function get( string $key, $fallback = null ) {
		return get_option( $key, $fallback );
	}

	public function set( string $key, $value ): void {
		update_option( $key, $value, false );
	}

	public function delete( string $key ): void {
		delete_option( $key );
	}
}
