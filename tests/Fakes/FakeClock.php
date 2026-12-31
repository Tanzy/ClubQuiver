<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Fakes;

use ClubQuiver\Support\Clock;

final class FakeClock implements Clock {

	/** @var float */
	public $time;

	/** @var float Total seconds "slept". */
	public $slept = 0.0;

	public function __construct( float $start = 1700000000.0 ) {
		$this->time = $start;
	}

	public function now(): float {
		return $this->time;
	}

	public function sleep( float $seconds ): void {
		$this->slept += $seconds;
		$this->time  += $seconds;
	}

	public function advance( float $seconds ): void {
		$this->time += $seconds;
	}
}
