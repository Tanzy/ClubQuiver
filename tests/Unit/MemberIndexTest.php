<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Privacy\MemberIndex;
use PHPUnit\Framework\TestCase;

final class MemberIndexTest extends TestCase {

	private function index(): MemberIndex {
		return MemberIndex::from_rows(
			array(
				array(
					'member_id' => 'm1',
					'name'      => 'Sam Lee',
					'consent'   => 1,
					'junior'    => 0,
				),
				array(
					'member_id' => 'm2',
					'name'      => 'Sam Lee',
					'consent'   => 0,
					'junior'    => 1,
				),
			)
		);
	}

	public function test_member_id_wins_over_name(): void {
		$this->assertSame(
			array(
				'consent' => true,
				'junior'  => false,
			),
			$this->index()->find( 'm1', 'Sam Lee' )
		);
		$this->assertSame(
			array(
				'consent' => false,
				'junior'  => true,
			),
			$this->index()->find( 'm2', 'Sam Lee' )
		);
	}

	public function test_name_fallback_is_conservative_for_shared_names(): void {
		$this->assertSame(
			array(
				'consent' => false,
				'junior'  => true,
			),
			$this->index()->find( '', 'sam  lee' )
		);
	}

	public function test_unknown_id_falls_back_to_name(): void {
		$this->assertNotNull( $this->index()->find( 'left-the-club', 'Sam Lee' ) );
	}

	public function test_unknown_archer_is_null(): void {
		$this->assertNull( $this->index()->find( 'nobody', 'No One' ) );
	}
}
