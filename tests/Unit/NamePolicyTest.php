<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Privacy\NamePolicy;
use PHPUnit\Framework\TestCase;

final class NamePolicyTest extends TestCase {

	private const ADULT  = array(
		'consent' => true,
		'junior'  => false,
	);
	private const JUNIOR = array(
		'consent' => true,
		'junior'  => true,
	);

	public function test_formats(): void {
		$this->assertSame( 'Jane Smith', NamePolicy::format( '  Jane   Smith ', NamePolicy::FULL ) );
		$this->assertSame( 'Jane S.', NamePolicy::format( 'Jane Smith', NamePolicy::FIRST_INITIAL ) );
		$this->assertSame( 'Mary-Ann W.', NamePolicy::format( 'Mary-Ann de la Wood', NamePolicy::FIRST_INITIAL ) );
		$this->assertSame( 'JS', NamePolicy::format( 'jane smith', NamePolicy::INITIALS ) );
		$this->assertSame( 'Éa', NamePolicy::format( 'Éa', NamePolicy::FIRST_INITIAL ) );
		$this->assertSame( 'ÉÓ', NamePolicy::format( 'éa ó', NamePolicy::INITIALS ) );
		$this->assertSame( '', NamePolicy::format( '   ', NamePolicy::FULL ) );
	}

	public function test_consented_adult_uses_adult_format(): void {
		$policy = new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS );
		$this->assertSame( 'Jane Smith', $policy->display( 'Jane Smith', self::ADULT ) );
	}

	public function test_junior_uses_junior_format(): void {
		$policy = new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS );
		$this->assertSame( 'TS', $policy->display( 'Tom Smith', self::JUNIOR ) );
	}

	public function test_without_consent_is_anonymised_or_hidden(): void {
		$no_consent = array(
			'consent' => false,
			'junior'  => false,
		);
		$this->assertSame( 'Club archer', ( new NamePolicy() )->display( 'Jane Smith', $no_consent ) );
		$this->assertNull( ( new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS, NamePolicy::HIDE ) )->display( 'Jane Smith', $no_consent ) );
	}

	public function test_unknown_archer_has_no_consent(): void {
		$this->assertSame( 'Club archer', ( new NamePolicy() )->display( 'Unknown Person', null ) );
	}

	public function test_unknown_archer_gets_junior_format_when_consent_not_required(): void {
		$policy = new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS, NamePolicy::ANONYMISE, false );
		$this->assertSame( 'UP', $policy->display( 'Unknown Person', null ) );
	}

	public function test_invalid_format_falls_back_to_initials(): void {
		$policy = new NamePolicy( 'bogus', 'bogus' );
		$this->assertSame( 'JS', $policy->display( 'Jane Smith', self::ADULT ) );
	}

	public function test_index_by_name_is_conservative_for_duplicate_names(): void {
		$index = NamePolicy::index_by_name(
			array(
				array(
					'name'    => 'Sam Lee',
					'consent' => 1,
					'junior'  => 0,
				),
				array(
					'name'    => 'sam  LEE',
					'consent' => 0,
					'junior'  => 1,
				),
				array(
					'name'    => 'Ann Ho',
					'consent' => 1,
					'junior'  => 0,
				),
			)
		);

		$this->assertSame(
			array(
				'consent' => false,
				'junior'  => true,
			),
			$index['sam lee']
		);
		$this->assertTrue( $index['ann ho']['consent'] );
	}
}
