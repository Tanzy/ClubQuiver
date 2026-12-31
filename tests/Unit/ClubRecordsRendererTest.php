<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Blocks\ClubRecordsRenderer;
use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Privacy\NamePolicy;
use ClubQuiver\Sync\Mapper;
use ClubQuiver\Tests\Fakes\Fixtures;
use PHPUnit\Framework\TestCase;

final class ClubRecordsRendererTest extends TestCase {

	private function rows( array ...$overrides ): array {
		return array_map(
			static function ( $o ) {
				return Mapper::club_record( Fixtures::club_record( $o ) );
			},
			$overrides
		);
	}

	private function members(): MemberIndex {
		return MemberIndex::from_rows(
			array(
				array(
					'member_id' => 'm-jane',
					'name'      => 'Jane Smith',
					'consent'   => 1,
					'junior'    => 0,
				),
				array(
					'member_id' => 'm-tom',
					'name'      => 'Tom Young',
					'consent'   => 1,
					'junior'    => 1,
				),
				array(
					'member_id' => 'm-pat',
					'name'      => 'Pat Private',
					'consent'   => 0,
					'junior'    => 0,
				),
			)
		);
	}

	private function render( array $rows, array $attrs = array(), ?NamePolicy $policy = null ): string {
		return ClubRecordsRenderer::render( $rows, $this->members(), $policy ?? new NamePolicy(), $attrs );
	}

	public function test_one_table_per_bow_class_with_round_and_age_group_rows(): void {
		$html = $this->render(
			$this->rows(
				array( 'record_id' => 'r1', 'member_id' => 'm-jane', 'name' => 'Jane Smith' ),
				array( 'record_id' => 'r2', 'member_id' => 'm-jane', 'name' => 'Jane Smith', 'round' => 'Portsmouth', 'score' => 580 ),
				array( 'record_id' => 'r3', 'member_id' => 'm-tom', 'name' => 'Tom Young', 'bow_class' => 'Compound', 'age_group' => 'Under 15 Men', 'score' => 655 )
			)
		);

		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<caption>Recurve</caption>', $html );
		$this->assertStringContainsString( '<caption>Compound</caption>', $html );
		$this->assertStringContainsString( '<th scope="row">Portsmouth</th>', $html );
		$this->assertStringContainsString( '<td>Under 15 Men</td>', $html );
	}

	public function test_privacy_matches_by_member_id(): void {
		$html = $this->render(
			$this->rows(
				array( 'record_id' => 'r1', 'member_id' => 'm-jane', 'name' => 'Jane Smith' ),
				array( 'record_id' => 'r2', 'member_id' => 'm-tom', 'name' => 'Tom Young', 'round' => 'Portsmouth' ),
				array( 'record_id' => 'r3', 'member_id' => 'm-pat', 'name' => 'Pat Private', 'round' => 'York' ),
				array( 'record_id' => 'r4', 'member_id' => 'm-gone', 'name' => 'Former Member', 'round' => 'Bray I' )
			)
		);

		$this->assertStringContainsString( '<td>Jane Smith</td>', $html );
		$this->assertStringContainsString( '<td>TY</td>', $html );
		$this->assertStringNotContainsString( 'Pat Private', $html );
		$this->assertStringNotContainsString( 'Former Member', $html );
		$this->assertSame( 2, substr_count( $html, 'Club archer' ) );
	}

	public function test_hide_policy_drops_the_record_without_promoting_a_lower_score(): void {
		$html = $this->render(
			$this->rows(
				array( 'record_id' => 'r1', 'member_id' => 'm-pat', 'name' => 'Pat Private', 'score' => 650 ),
				array( 'record_id' => 'r2', 'member_id' => 'm-jane', 'name' => 'Jane Smith', 'score' => 600 )
			),
			array(),
			new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS, NamePolicy::HIDE )
		);

		$this->assertStringNotContainsString( 'Jane Smith', $html );
		$this->assertStringContainsString( 'No club records to show yet.', $html );
	}

	public function test_only_the_standing_record_is_shown_and_ties_are_kept(): void {
		$current = ClubRecordsRenderer::current_records(
			$this->rows(
				array( 'record_id' => 'old', 'score' => 600, 'date_shot' => '2019-05-01T00:00:00' ),
				array( 'record_id' => 'tie-late', 'score' => 640, 'date_shot' => '2025-08-01T00:00:00' ),
				array( 'record_id' => 'tie-early', 'score' => 640, 'date_shot' => '2024-06-01T00:00:00' ),
				array( 'record_id' => 'other-round', 'round' => 'York', 'score' => 900 ),
				array( 'record_id' => 'other-type', 'type_id' => 'ty-indoor', 'score' => 300 )
			)
		);

		$this->assertSame( array( 'tie-early', 'tie-late', 'other-round', 'other-type' ), array_column( $current, 'record_id' ) );
	}

	public function test_optional_columns(): void {
		$rows = $this->rows( array( 'member_id' => 'm-jane', 'name' => 'Jane Smith' ) );

		$plain = $this->render( $rows );
		$this->assertStringNotContainsString( '10s', $plain );
		$this->assertStringNotContainsString( 'County Championships', $plain );
		$this->assertStringNotContainsString( '<time', $plain );

		$full = $this->render(
			$rows,
			array(
				'showDetail'   => true,
				'showDate'     => true,
				'showLocation' => true,
			)
		);
		$this->assertStringContainsString( '<td class="grc-num">18</td>', $full );
		$this->assertStringContainsString( '<td>County Championships</td>', $full );
		$this->assertStringContainsString( '<time datetime="2025-07-12">', $full );
	}

	public function test_output_is_escaped(): void {
		$html = $this->render(
			$this->rows(
				array(
					'member_id' => 'm-jane',
					'name'      => 'Jane Smith',
					'round'     => '<img src=x onerror=alert(1)>',
					'location'  => '"><script>',
				)
			),
			array( 'showLocation' => true )
		);
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	private function mixed_rows(): array {
		return $this->rows(
			array( 'record_id' => 'r1', 'member_id' => 'm-jane', 'name' => 'Jane Smith' ),
			array( 'record_id' => 'r2', 'member_id' => 'm-jane', 'name' => 'Jane Smith', 'round' => 'Portsmouth', 'score' => 580 ),
			array( 'record_id' => 'r3', 'member_id' => 'm-tom', 'name' => 'Tom Young', 'bow_class' => 'Compound', 'age_group' => 'Under 15 Men', 'score' => 655 )
		);
	}

	public function test_no_visitor_filter_unless_asked(): void {
		$html = $this->render( $this->mixed_rows() );
		$this->assertStringNotContainsString( 'grc-filter', $html );
	}

	public function test_visitor_filter_lists_values_from_the_board(): void {
		$html = $this->render( $this->mixed_rows(), array( 'showFilter' => true ) );

		$this->assertStringContainsString( '<form class="grc-filter"', $html );
		$this->assertStringContainsString( '<select data-grc-filter="bow-class"><option value="">All bow classes</option><option value="Recurve">Recurve</option><option value="Compound">Compound</option></select>', $html );
		$this->assertStringContainsString( '<select data-grc-filter="round"><option value="">All rounds</option><option value="Portsmouth">Portsmouth</option><option value="WA 70m">WA 70m</option></select>', $html );
		$this->assertStringContainsString( '<option value="Under 15 Men">Under 15 Men</option>', $html );
		$this->assertStringContainsString( '<p class="grc-filter__empty" hidden>', $html );

		// Rows and tables carry what the view script matches on.
		$this->assertStringContainsString( '<table class="grc-records__table" data-bow-class="Compound">', $html );
		$this->assertStringContainsString( '<tr data-round="Portsmouth" data-age-group="Senior Women">', $html );
	}

	public function test_visitor_filter_leaves_out_preset_and_single_value_dimensions(): void {
		$html = $this->render(
			$this->mixed_rows(),
			array(
				'showFilter' => true,
				'bowClass'   => 'Recurve',
			)
		);
		$this->assertStringNotContainsString( 'data-grc-filter="bow-class"', $html );
		$this->assertStringContainsString( 'data-grc-filter="round"', $html );

		// One record: nothing to choose between, so no form at all.
		$one = $this->render( $this->rows( array( 'member_id' => 'm-jane', 'name' => 'Jane Smith' ) ), array( 'showFilter' => true ) );
		$this->assertStringNotContainsString( '<form', $one );
	}

	public function test_visitor_filter_values_are_escaped(): void {
		$html = $this->render(
			$this->rows(
				array( 'record_id' => 'r1', 'member_id' => 'm-jane', 'name' => 'Jane Smith', 'round' => '"><script>' ),
				array( 'record_id' => 'r2', 'member_id' => 'm-jane', 'name' => 'Jane Smith', 'round' => 'York' )
			),
			array( 'showFilter' => true )
		);
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_empty(): void {
		$this->assertStringContainsString( 'No club records to show yet.', $this->render( array() ) );
	}
}
