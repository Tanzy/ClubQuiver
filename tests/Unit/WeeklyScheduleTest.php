<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Sync\WeeklySchedule;
use PHPUnit\Framework\TestCase;

final class WeeklyScheduleTest extends TestCase {

	private function next( array $days, string $time, string $now, string $tz = 'Europe/London' ): ?string {
		$zone = new \DateTimeZone( $tz );
		$ts   = ( new WeeklySchedule( $days, $time ) )->next_run( new \DateTimeImmutable( $now, $zone ), $zone );
		return null === $ts ? null : ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( $zone )->format( 'D Y-m-d H:i' );
	}

	public function test_once_a_week_later_the_same_week(): void {
		// Monday 7 Dec 2026, 10:00 → next Saturday.
		$this->assertSame( 'Sat 2026-12-12 03:00', $this->next( array( 6 ), '03:00', '2026-12-07 10:00' ) );
	}

	public function test_same_day_later_today(): void {
		$this->assertSame( 'Mon 2026-12-07 18:30', $this->next( array( 1 ), '18:30', '2026-12-07 10:00' ) );
	}

	public function test_same_day_time_passed_waits_a_week(): void {
		$this->assertSame( 'Mon 2026-12-14 03:00', $this->next( array( 1 ), '03:00', '2026-12-07 10:00' ) );
		$this->assertSame( 'Mon 2026-12-14 03:00', $this->next( array( 1 ), '03:00', '2026-12-07 03:00' ) );
	}

	public function test_several_days_picks_the_soonest(): void {
		$days = array( 5, 1, 3 ); // Fri, Mon, Wed.
		$this->assertSame( 'Wed 2026-12-09 06:00', $this->next( $days, '06:00', '2026-12-07 10:00' ) );
		$this->assertSame( 'Mon 2026-12-14 06:00', $this->next( $days, '06:00', '2026-12-11 07:00' ) );
	}

	public function test_every_day(): void {
		$this->assertSame( 'Tue 2026-12-08 03:00', $this->next( WeeklySchedule::DAYS, '03:00', '2026-12-07 10:00' ) );
	}

	public function test_uses_site_time_zone(): void {
		// 23:00 UTC Sunday is already Monday 08:00 in Tokyo.
		$zone = new \DateTimeZone( 'Asia/Tokyo' );
		$ts   = ( new WeeklySchedule( array( 1 ), '09:00' ) )->next_run( new \DateTimeImmutable( '2026-12-06 23:00', new \DateTimeZone( 'UTC' ) ), $zone );
		$this->assertSame( '2026-12-07 09:00', ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( $zone )->format( 'Y-m-d H:i' ) );
	}

	public function test_keeps_local_time_across_clock_change(): void {
		// UK clocks go forward on Sun 29 Mar 2026.
		$this->assertSame( 'Mon 2026-03-30 03:00', $this->next( array( 1 ), '03:00', '2026-03-27 12:00' ) );
	}

	public function test_no_days_means_no_run(): void {
		$this->assertNull( $this->next( array(), '03:00', '2026-12-07 10:00' ) );
	}

	public function test_cleans_input(): void {
		$this->assertSame( array( 0, 2, 6 ), WeeklySchedule::clean_days( array( '6', 2, '2', 'x', 9, -1, '0' ) ) );
		$this->assertSame( array(), WeeklySchedule::clean_days( 'monday' ) );
		$this->assertSame( '07:05', WeeklySchedule::clean_time( '7:05' ) );
		$this->assertSame( '23:59', WeeklySchedule::clean_time( '23:59' ) );
		$this->assertSame( '', WeeklySchedule::clean_time( '24:00' ) );
		$this->assertSame( '', WeeklySchedule::clean_time( 'noon' ) );
	}
}
