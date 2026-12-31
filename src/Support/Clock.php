<?php
/**
 * Time source, injectable so rate limiting can be tested without sleeping.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Support;

defined( 'ABSPATH' ) || exit;

interface Clock {

	/**
	 * Current time in seconds (fractional).
	 */
	public function now(): float;

	/**
	 * Block for the given number of seconds.
	 *
	 * @param float $seconds Seconds to wait.
	 */
	public function sleep( float $seconds ): void;
}
