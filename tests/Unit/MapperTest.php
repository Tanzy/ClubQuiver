<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Sync\Mapper;
use ClubQuiver\Tests\Fakes\Fixtures;
use PHPUnit\Framework\TestCase;

final class MapperTest extends TestCase {

	public function test_member_keeps_only_identity_category_and_consent(): void {
		$row = Mapper::member( Fixtures::member() );

		$this->assertSame(
			array( 'member_id', 'name', 'age_group_id', 'age_group', 'class_id', 'bow_class', 'junior', 'consent', 'archived' ),
			array_keys( $row )
		);

		$flat = json_encode( $row );
		foreach ( array( 'Example Street', '1990-04-01', 'jane@example.invalid', '01234 567890', '07000', 'Medical', 'AGB123456', 'John Smith' ) as $personal ) {
			$this->assertStringNotContainsString( $personal, $flat, "Personal data leaked: $personal" );
		}
		$this->assertSame( 1, $row['consent'] );
		$this->assertSame( 0, $row['junior'] );
	}

	public function test_member_without_id_is_skipped(): void {
		$this->assertNull( Mapper::member( Fixtures::member( array( 'member_id' => '' ) ) ) );
	}

	public function test_score_drops_notes_scoresheet_urls_and_equipment(): void {
		$row  = Mapper::score( Fixtures::score() );
		$flat = json_encode( $row );

		$this->assertStringNotContainsString( 'unwell', $flat );
		$this->assertStringNotContainsString( 'sheet.jpg', $flat );
		$this->assertStringNotContainsString( 'Hoyt', $flat );
		$this->assertStringNotContainsString( 'sightmark', $flat );
		$this->assertSame( 1, $row['scoresheet_count'] );
		$this->assertSame( 4, $row['xs'] );
		$this->assertSame( 598, $row['score'] );
		$this->assertSame( 38, $row['handicap'] );
		$this->assertSame( '2026-05-17 00:00:00', $row['date_shot'] );
		$this->assertSame( 'WA 70m', $row['round_name'] );

		$distances = json_decode( $row['distances'], true );
		$this->assertSame( array( 'distance', 'face', 'score', 'hits', 'golds', 'xs' ), array_keys( $distances[0] ) );
	}

	public function test_field_lookup_is_case_insensitive(): void {
		$record = Fixtures::score();
		unset( $record['Xs'] );
		$record['xs'] = 7;
		$row          = Mapper::score( $record );
		$this->assertSame( 7, $row['xs'] );
	}

	public function test_missing_handicap_is_null_not_zero(): void {
		$this->assertNull( Mapper::score( Fixtures::score( array( 'handicap' => null ) ) )['handicap'] );
	}

	/**
	 * @dataProvider dates
	 */
	public function test_dates_are_normalised( string $in, ?string $out ): void {
		$this->assertSame( $out, Mapper::score( Fixtures::score( array( 'date_shot' => $in ) ) )['date_shot'] );
	}

	public function dates(): array {
		return array(
			'ISO'           => array( '2026-05-17T14:30:00', '2026-05-17 14:30:00' ),
			'UK day first'  => array( '03/04/2026', '2026-04-03 00:00:00' ),
			'empty'         => array( '', null ),
			'garbage'       => array( 'not a date', null ),
		);
	}

	public function test_flags_accept_strings(): void {
		$this->assertSame( 0, Mapper::member( Fixtures::member( array( 'consent' => 'false' ) ) )['consent'] );
		$this->assertSame( 1, Mapper::member( Fixtures::member( array( 'consent' => 'True' ) ) )['consent'] );
	}

	public function test_personal_best_key_is_stable_and_distinguishes_categories(): void {
		$a = Mapper::personal_best( Fixtures::personal_best() );
		$b = Mapper::personal_best( Fixtures::personal_best( array( 'score' => 600 ) ) );
		$c = Mapper::personal_best( Fixtures::personal_best( array( 'bow_class' => 'Compound' ) ) );

		$this->assertSame( $a['pb_key'], $b['pb_key'] );
		$this->assertNotSame( $a['pb_key'], $c['pb_key'] );
		$this->assertSame( 1, $a['rank_pos'] );
	}

	public function test_reference_mapper_flags_archived_and_keeps_extra_fields(): void {
		$map = Mapper::reference( 'rounds', 'round_id', 'round', array( 'max_score' ) );
		$row = $map(
			array(
				'round_id'       => 'rd-1',
				'round'          => 'Portsmouth',
				'max_score'      => 600,
				'round_archived' => true,
			)
		);

		$this->assertSame( 'rounds:rd-1', $row['ref_key'] );
		$this->assertSame( 'Portsmouth', $row['label'] );
		$this->assertSame( 1, $row['archived'] );
		$this->assertSame( array( 'max_score' => 600 ), json_decode( $row['extra'], true ) );
	}

	public function test_club_settings_whitelist(): void {
		$settings = Mapper::club_settings(
			array(
				'club_name'               => 'Example Bowmen',
				'user_name'               => 'Records Officer',
				'score_xs'                => true,
				'scores_must_be_approved' => true,
			)
		);
		$this->assertSame( array( 'club_name', 'user_name', 'score_xs', 'user_1_alias', 'user_2_alias' ), array_keys( $settings ) );
	}
}
