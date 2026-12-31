<?php
/**
 * Works out when the next "chosen days" sync is due: the first of the
 * chosen weekdays, at the chosen time in the site's time zone, that is
 * still ahead of now. Pure PHP, so it can be tested without WordPress.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Sync;

defined( 'ABSPATH' ) || exit;

final class WeeklySchedule {

	/** Days of the week, numbered as PHP's date( 'w' ): 0 = Sunday … 6 = Saturday. */
	public const DAYS = array( 0, 1, 2, 3, 4, 5, 6 );

	/** @var int[] */
	private $days;

	/** @var int */
	private $hour;

	/** @var int */
	private $minute;

	/**
	 * @param int[]  $days Weekdays (0 = Sunday … 6 = Saturday).
	 * @param string $time Time of day, "HH:MM" (24-hour).
	 */
	public function __construct( array $days, string $time ) {
		$this->days    = self::clean_days( $days );
		$parsed        = self::clean_time( $time );
		list( $h, $m ) = explode( ':', '' !== $parsed ? $parsed : '03:00' );
		$this->hour    = (int) $h;
		$this->minute  = (int) $m;
	}

	/**
	 * Unique, valid weekday numbers in ascending order.
	 *
	 * @param mixed $days Raw input.
	 * @return int[]
	 */
	public static function clean_days( $days ): array {
		if ( ! is_array( $days ) ) {
			return array();
		}
		$out = array();
		foreach ( $days as $d ) {
			if ( is_numeric( $d ) && in_array( (int) $d, self::DAYS, true ) ) {
				$out[ (int) $d ] = (int) $d;
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * A valid "HH:MM" time, or '' if the input isn't one.
	 *
	 * @param mixed $time Raw input.
	 */
	public static function clean_time( $time ): string {
		if ( ! is_string( $time ) || ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $time ), $m ) ) {
			return '';
		}
		return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
	}

	/**
	 * Unix timestamp of the next run strictly after $now, or null if no days are chosen.
	 *
	 * @param \DateTimeImmutable $now      Current time.
	 * @param \DateTimeZone      $timezone The site's time zone.
	 */
	public function next_run( \DateTimeImmutable $now, \DateTimeZone $timezone ): ?int {
		if ( ! $this->days ) {
			return null;
		}
		$local = $now->setTimezone( $timezone );
		// Today plus the next seven days always contains a chosen day still in the future.
		for ( $offset = 0; $offset <= 7; $offset++ ) {
			$day = $local->modify( '+' . $offset . ' days' );
			if ( ! in_array( (int) $day->format( 'w' ), $this->days, true ) ) {
				continue;
			}
			$at = $day->setTime( $this->hour, $this->minute );
			if ( $at->getTimestamp() > $now->getTimestamp() ) {
				return $at->getTimestamp();
			}
		}
		return null;
	}
}
