<?php
/**
 * Real clock.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Support;

defined( 'ABSPATH' ) || exit;

final class SystemClock implements Clock {

	public function now(): float {
		return microtime( true );
	}

	public function sleep( float $seconds ): void {
		if ( $seconds > 0 ) {
			usleep( (int) ceil( $seconds * 1000000 ) );
		}
	}
}
