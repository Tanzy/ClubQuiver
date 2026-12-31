<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Api\RateLimiter;
use ClubQuiver\Support\MemoryStore;
use ClubQuiver\Tests\Fakes\FakeClock;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase {

	public function test_spaces_requests_at_least_a_second_apart(): void {
		$clock   = new FakeClock();
		$limiter = new RateLimiter( new MemoryStore(), $clock );

		$this->assertTrue( $limiter->acquire( 10 ) );
		$this->assertTrue( $limiter->acquire( 10 ) );
		$this->assertEqualsWithDelta( 1.2, $clock->slept, 0.001 );
	}

	public function test_stays_under_twenty_per_minute(): void {
		$clock   = new FakeClock();
		$limiter = new RateLimiter( new MemoryStore(), $clock );

		$times = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$this->assertTrue( $limiter->acquire( 3600 ) );
			$times[] = $clock->now();
		}

		// Any 60-second window holds at most 19 requests.
		foreach ( $times as $start ) {
			$in_window = array_filter(
				$times,
				static function ( $t ) use ( $start ) {
					return $t >= $start && $t < $start + 60;
				}
			);
			$this->assertLessThanOrEqual( 19, count( $in_window ) );
		}
	}

	public function test_stays_under_two_hundred_per_hour(): void {
		$clock   = new FakeClock();
		$limiter = new RateLimiter( new MemoryStore(), $clock );

		for ( $i = 0; $i < 190; $i++ ) {
			$limiter->acquire( 3600 );
		}
		$first_hour_end = $clock->now();
		$limiter->acquire( 3600 );

		$this->assertGreaterThan( $first_hour_end, $clock->now() );
		$this->assertLessThan( 3600 + 60, $clock->slept + 1 );
	}

	public function test_refuses_when_wait_exceeds_max_wait(): void {
		$clock   = new FakeClock();
		$limiter = new RateLimiter( new MemoryStore(), $clock );

		$limiter->acquire( 0 );
		$this->assertFalse( $limiter->acquire( 0.5 ) );
		$this->assertSame( 0.0, $clock->slept );
	}

	public function test_state_is_shared_through_the_store(): void {
		$store = new MemoryStore();
		$clock = new FakeClock();

		( new RateLimiter( $store, $clock ) )->acquire( 0 );
		$this->assertGreaterThan( 1.0, ( new RateLimiter( $store, $clock ) )->wait_time() );
	}

	public function test_block_for_delays_all_requests(): void {
		$clock   = new FakeClock();
		$limiter = new RateLimiter( new MemoryStore(), $clock );

		$limiter->block_for( 90 );
		$this->assertEqualsWithDelta( 90.0, $limiter->wait_time(), 0.001 );
		$clock->advance( 91 );
		$this->assertSame( 0.0, $limiter->wait_time() );
	}
}
