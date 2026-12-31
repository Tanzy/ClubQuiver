<?php
/**
 * Client-side rate limiter matching the Golden Records Online API limits
 * (1 request/second, 20/minute, 200/hour), with a small safety margin.
 *
 * Request timestamps are persisted so the limit holds across separate PHP
 * requests (cron steps, admin "test connection", WP-CLI).
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Api;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Support\Clock;
use ClubQuiver\Support\KeyValueStore;

final class RateLimiter {

	public const LOG_KEY   = 'clubquiver_rate_log';
	public const BLOCK_KEY = 'clubquiver_rate_block_until';

	/**
	 * Windows as [seconds, max requests]. Slightly under the published limits
	 * because the server counts from its own clock and requests that exceed a
	 * limit are not served at all.
	 *
	 * @var array<int, array{0: float, 1: int}>
	 */
	private $windows;

	/** @var KeyValueStore */
	private $store;

	/** @var Clock */
	private $clock;

	/**
	 * @param KeyValueStore                            $store   Persistence.
	 * @param Clock                                    $clock   Time source.
	 * @param array<int, array{0: float, 1: int}>|null $windows Override windows (tests).
	 */
	public function __construct( KeyValueStore $store, Clock $clock, ?array $windows = null ) {
		$this->store   = $store;
		$this->clock   = $clock;
		$this->windows = $windows ?? array(
			array( 1.2, 1 ),
			array( 60.0, 19 ),
			array( 3600.0, 190 ),
		);
	}

	/**
	 * Seconds until another request may be made (0 if one may be made now).
	 */
	public function wait_time(): float {
		$now  = $this->clock->now();
		$wait = max( 0.0, (float) $this->store->get( self::BLOCK_KEY, 0 ) - $now );
		$log  = $this->log( $now );

		foreach ( $this->windows as $window ) {
			list( $seconds, $limit ) = $window;
			$in_window               = array_values(
				array_filter(
					$log,
					static function ( $t ) use ( $now, $seconds ) {
						return $t > $now - $seconds;
					}
				)
			);
			$count                   = count( $in_window );
			if ( $count >= $limit ) {
				// The request that has to age out of the window before we can go.
				$oldest_blocking = $in_window[ $count - $limit ];
				$wait            = max( $wait, $oldest_blocking + $seconds - $now );
			}
		}

		return $wait;
	}

	/**
	 * Wait (up to $max_wait seconds) for a slot and claim it.
	 *
	 * @param float $max_wait Longest the caller is willing to block.
	 * @return bool True if a slot was claimed; false if it would take longer than $max_wait.
	 */
	public function acquire( float $max_wait ): bool {
		$wait = $this->wait_time();
		if ( $wait > $max_wait ) {
			return false;
		}
		if ( $wait > 0 ) {
			$this->clock->sleep( $wait );
		}
		$now   = $this->clock->now();
		$log   = $this->log( $now );
		$log[] = $now;
		$this->store->set( self::LOG_KEY, $log );
		return true;
	}

	/**
	 * Back off after the server rejected a request for exceeding its limits.
	 *
	 * @param int $seconds Seconds to block all requests for.
	 */
	public function block_for( int $seconds ): void {
		$this->store->set( self::BLOCK_KEY, $this->clock->now() + max( 1, $seconds ) );
	}

	/**
	 * Timestamps from the last hour, oldest first.
	 *
	 * @param float $now Current time.
	 * @return float[]
	 */
	private function log( float $now ): array {
		$log = $this->store->get( self::LOG_KEY, array() );
		if ( ! is_array( $log ) ) {
			return array();
		}
		$horizon = 0.0;
		foreach ( $this->windows as $window ) {
			$horizon = max( $horizon, $window[0] );
		}
		$log = array_values(
			array_filter(
				array_map( 'floatval', $log ),
				static function ( $t ) use ( $now, $horizon ) {
					return $t > $now - $horizon;
				}
			)
		);
		sort( $log );
		return $log;
	}
}
