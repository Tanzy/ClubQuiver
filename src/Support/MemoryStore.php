<?php
/**
 * In-memory KeyValueStore, used by tests and the CLI dry runs.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Support;

defined( 'ABSPATH' ) || exit;

final class MemoryStore implements KeyValueStore {

	/** @var array<string, mixed> */
	private $data = array();

	public function get( string $key, $fallback = null ) {
		return array_key_exists( $key, $this->data ) ? $this->data[ $key ] : $fallback;
	}

	public function set( string $key, $value ): void {
		$this->data[ $key ] = $value;
	}

	public function delete( string $key ): void {
		unset( $this->data[ $key ] );
	}
}
