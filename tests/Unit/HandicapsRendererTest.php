<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Blocks\HandicapsRenderer;
use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Privacy\NamePolicy;
use PHPUnit\Framework\TestCase;

final class HandicapsRendererTest extends TestCase {

	private function row( array $o ): array {
		return array_merge(
			array(
				'member_id' => 'm-jane',
				'name'      => 'Jane Smith',
				'bow_class' => 'Recurve',
				'type'      => 'Outdoor',
				'handicap'  => 40,
				'achieved'  => '2025-07-12 00:00:00',
				'age_group' => 'Senior Women',
			),
			$o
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
					'member_id' => 'm-ann',
					'name'      => 'Ann Archer',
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
		return HandicapsRenderer::render( $rows, $this->members(), $policy ?? new NamePolicy(), $attrs + array( 'showAgeGroup' => true ) );
	}

	private function mixed_rows(): array {
		return array(
			$this->row( array() ),
			$this->row( array( 'type' => 'Indoor', 'handicap' => 35 ) ),
			$this->row(
				array(
					'member_id' => 'm-ann',
					'name'      => 'Ann Archer',
					'handicap'  => 30,
				)
			),
			$this->row(
				array(
					'member_id' => 'm-tom',
					'name'      => 'Tom Young',
					'bow_class' => 'Compound',
					'age_group' => 'Under 15 Men',
					'type'      => 'Indoor',
					'handicap'  => 52,
				)
			),
		);
	}

	public function test_one_table_per_bow_class_one_row_per_archer_one_column_per_type(): void {
		$html = $this->render( $this->mixed_rows() );

		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<caption>Recurve</caption>', $html );
		$this->assertStringContainsString( '<caption>Compound</caption>', $html );
		// Outdoor before Indoor in every table.
		$this->assertMatchesRegularExpression( '#data-type="Outdoor">Outdoor</th><th scope="col" class="grc-num" data-type="Indoor">Indoor</th>#', $html );
		// Jane: both types on one row.
		$this->assertStringContainsString( '<tr data-age-group="Senior Women"><th scope="row">Jane Smith</th><td>Senior Women</td><td class="grc-num" data-type="Outdoor" data-has-value="1"><span class="grc-handicaps__value">40</span></td><td class="grc-num" data-type="Indoor" data-has-value="1"><span class="grc-handicaps__value">35</span></td></tr>', $html );
		// Tom has no outdoor handicap: an empty cell.
		$this->assertStringContainsString( '<th scope="row">TY</th><td>Under 15 Men</td><td class="grc-num" data-type="Outdoor"></td>', $html );
	}

	public function test_best_handicap_first_by_default_or_by_name(): void {
		$best = $this->render( $this->mixed_rows() );
		$this->assertLessThan( strpos( $best, 'Jane Smith' ), strpos( $best, 'Ann Archer' ) );

		$rows = $this->mixed_rows();
		array_unshift( $rows, $this->row( array( 'member_id' => 'm-zed', 'name' => 'Zed Zebra', 'handicap' => 20 ) ) );
		$by_name = $this->render( $rows, array( 'order' => 'name' ) );
		$this->assertLessThan( strpos( $by_name, 'Jane Smith' ), strpos( $by_name, 'Ann Archer' ) );
		$this->assertLessThan( strpos( $by_name, 'Club archer' ), strpos( $by_name, 'Jane Smith' ) );
	}

	public function test_privacy_matches_by_member_id(): void {
		$html = $this->render(
			array(
				$this->row( array() ),
				$this->row(
					array(
						'member_id' => 'm-pat',
						'name'      => 'Pat Private',
					)
				),
			)
		);
		$this->assertStringContainsString( 'Jane Smith', $html );
		$this->assertStringNotContainsString( 'Pat Private', $html );
		$this->assertStringContainsString( 'Club archer', $html );

		$hidden = $this->render(
			array( $this->row( array( 'member_id' => 'm-pat', 'name' => 'Pat Private' ) ) ),
			array(),
			new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS, NamePolicy::HIDE )
		);
		$this->assertStringContainsString( 'No handicaps to show yet.', $hidden );
	}

	public function test_latest_handicap_wins_and_null_handicaps_are_skipped(): void {
		$archers = HandicapsRenderer::archers(
			array(
				$this->row( array( 'handicap' => 45, 'achieved' => '2024-05-01 00:00:00' ) ),
				$this->row( array( 'handicap' => 38, 'achieved' => '2025-06-01 00:00:00' ) ),
				$this->row( array( 'handicap' => 50, 'achieved' => '2023-06-01 00:00:00' ) ),
				$this->row( array( 'type' => 'Indoor', 'handicap' => null ) ),
			)
		);
		$this->assertCount( 1, $archers );
		$jane = reset( $archers );
		$this->assertSame( array( 'Outdoor' ), array_keys( $jane['types'] ) );
		$this->assertSame( 38, $jane['types']['Outdoor']['handicap'] );
	}

	public function test_optional_columns(): void {
		$rows  = array( $this->row( array() ) );
		$plain = $this->render( $rows, array( 'showAgeGroup' => false ) );
		$this->assertStringNotContainsString( 'Age group', $plain );
		$this->assertStringNotContainsString( '<time', $plain );

		$dated = $this->render( $rows, array( 'showDate' => true ) );
		$this->assertStringContainsString( '<span class="grc-handicaps__date"><time datetime="2025-07-12">', $dated );
	}

	public function test_visitor_filter(): void {
		$this->assertStringNotContainsString( 'grc-filter', $this->render( $this->mixed_rows() ) );

		$html = $this->render( $this->mixed_rows(), array( 'showFilter' => true ) );
		$this->assertStringContainsString( '<select data-grc-filter="bow-class"><option value="">All bow classes</option><option value="Compound">Compound</option><option value="Recurve">Recurve</option></select>', $html );
		$this->assertStringContainsString( '<select data-grc-filter="type"><option value="">Indoor and outdoor</option><option value="Outdoor">Outdoor</option><option value="Indoor">Indoor</option></select>', $html );
		$this->assertStringContainsString( '<option value="Under 15 Men">Under 15 Men</option>', $html );
		$this->assertStringContainsString( '<p class="grc-filter__empty" hidden>', $html );

		$preset = $this->render(
			$this->mixed_rows(),
			array(
				'showFilter' => true,
				'bowClass'   => 'Recurve',
				'type'       => 'Outdoor',
			)
		);
		$this->assertStringNotContainsString( 'data-grc-filter="bow-class"', $preset );
		$this->assertStringNotContainsString( 'data-grc-filter="type"', $preset );
		$this->assertStringContainsString( 'data-grc-filter="age-group"', $preset );

		$one = $this->render( array( $this->row( array() ) ), array( 'showFilter' => true ) );
		$this->assertStringNotContainsString( '<form', $one );
	}

	public function test_output_is_escaped(): void {
		$html = $this->render(
			array(
				$this->row( array( 'bow_class' => '<img src=x onerror=alert(1)>' ) ),
				$this->row(
					array(
						'member_id' => 'm-ann',
						'name'      => 'Ann Archer',
						'type'      => '"><script>',
						'age_group' => '<b>x</b>',
					)
				),
			),
			array( 'showFilter' => true )
		);
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}
}
