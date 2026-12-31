<?php
/**
 * Minimal persistent key/value storage, backed by WordPress options in production.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Support;

defined( 'ABSPATH' ) || exit;

interface KeyValueStore {

	/**
	 * @param string $key     Key.
	 * @param mixed  $fallback Returned when the key is missing.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null );

	/**
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public function set( string $key, $value ): void;

	/**
	 * @param string $key Key.
	 */
	public function delete( string $key ): void;
}
