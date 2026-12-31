<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Blocks\LeaderboardRenderer;
use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Privacy\NamePolicy;
use ClubQuiver\Sync\Mapper;
use ClubQuiver\Tests\Fakes\Fixtures;
use PHPUnit\Framework\TestCase;

final class LeaderboardRendererTest extends TestCase {

	private function rows( array ...$overrides ): array {
		return array_map(
			static function ( $o ) {
				return Mapper::personal_best( Fixtures::personal_best( $o ) );
			},
			$overrides
		);
	}

	private function members(): MemberIndex {
		return MemberIndex::from_rows(
			array(
				array(
					'name'    => 'Jane Smith',
					'consent' => 1,
					'junior'  => 0,
				),
				array(
					'name'    => 'Tom Young',
					'consent' => 1,
					'junior'  => 1,
				),
				array(
					'name'    => 'Private Person',
					'consent' => 0,
					'junior'  => 0,
				),
			)
		);
	}

	public function test_renders_names_according_to_policy(): void {
		$html = LeaderboardRenderer::render(
			$this->rows(
				array( 'name' => 'Jane Smith', 'rank' => 1 ),
				array( 'name' => 'Tom Young', 'rank' => 2 ),
				array( 'name' => 'Private Person', 'rank' => 3 ),
				array( 'name' => 'Not A Member', 'rank' => 4 )
			),
			$this->members(),
			new NamePolicy(),
			array( 'limit' => 10 )
		);

		$this->assertStringContainsString( '<td>Jane Smith</td>', $html );
		$this->assertStringContainsString( '<td>TY</td>', $html );
		$this->assertStringNotContainsString( 'Private Person', $html );
		$this->assertStringNotContainsString( 'Not A Member', $html );
		$this->assertSame( 2, substr_count( $html, 'Club archer' ) );
	}

	public function test_hide_policy_drops_rows(): void {
		$html = LeaderboardRenderer::render(
			$this->rows( array( 'name' => 'Private Person' ) ),
			$this->members(),
			new NamePolicy( NamePolicy::FULL, NamePolicy::INITIALS, NamePolicy::HIDE ),
			array()
		);
		$this->assertStringContainsString( 'No personal bests to show yet.', $html );
	}

	public function test_groups_by_category_and_applies_limit(): void {
		$html = LeaderboardRenderer::render(
			$this->rows(
				array( 'name' => 'Jane Smith', 'rank' => 1 ),
				array( 'name' => 'Tom Young', 'rank' => 2 ),
				array( 'name' => 'Jane Smith', 'bow_class' => 'Compound', 'rank' => 1 )
			),
			$this->members(),
			new NamePolicy(),
			array( 'limit' => 1 )
		);

		$this->assertSame( 2, substr_count( $html, '<table' ) );
		$this->assertStringContainsString( '<caption>WA 70m · Recurve · Senior Women</caption>', $html );
		$this->assertStringNotContainsString( 'TY', $html );
	}

	public function test_output_is_escaped(): void {
		$html = LeaderboardRenderer::render(
			$this->rows( array( 'name' => 'Jane Smith', 'round' => '<script>alert(1)</script>' ) ),
			$this->members(),
			new NamePolicy(),
			array()
		);
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_visitor_filter_lists_values_that_have_a_choice(): void {
		$html = LeaderboardRenderer::render(
			$this->rows(
				array( 'name' => 'Jane Smith' ),
				array( 'name' => 'Jane Smith', 'bow_class' => 'Compound' ),
				array( 'name' => 'Jane Smith', 'round' => 'Portsmouth', 'bow_class' => 'Compound' )
			),
			$this->members(),
			new NamePolicy(),
			array( 'showFilter' => true )
		);

		$this->assertStringContainsString( '<form class="grc-filter" hidden', $html );
		$this->assertStringContainsString( 'data-grc-filter="round"', $html );
		$this->assertStringContainsString( 'data-grc-filter="bow-class"', $html );
		// Only one age group in the data, so there is nothing to choose.
		$this->assertStringNotContainsString( 'data-grc-filter="age-group"', $html );
		$this->assertStringContainsString( '<option value="Compound">Compound</option><option value="Recurve">Recurve</option>', $html );
		$this->assertStringContainsString( 'data-round="Portsmouth" data-bow-class="Compound" data-age-group="Senior Women"', $html );
		$this->assertStringContainsString( 'class="grc-filter__empty" hidden', $html );
	}

	public function test_visitor_filter_skips_preset_dimensions(): void {
		$html = LeaderboardRenderer::render(
			$this->rows(
				array( 'name' => 'Jane Smith' ),
				array( 'name' => 'Jane Smith', 'round' => 'Portsmouth' ),
				array( 'name' => 'Jane Smith', 'age_group' => 'Under 18 Women' )
			),
			$this->members(),
			new NamePolicy(),
			array(
				'showFilter' => true,
				'round'      => 'WA 70m',
			)
		);
		$this->assertStringNotContainsString( 'data-grc-filter="round"', $html );
		$this->assertStringContainsString( 'data-grc-filter="age-group"', $html );
	}

	public function test_visitor_filter_off_or_nothing_to_choose(): void {
		$rows = $this->rows( array( 'name' => 'Jane Smith' ), array( 'name' => 'Jane Smith', 'round' => 'Portsmouth' ) );

		$off = LeaderboardRenderer::render( $rows, $this->members(), new NamePolicy(), array( 'showFilter' => false ) );
		$this->assertStringNotContainsString( 'grc-filter', $off );

		$single = LeaderboardRenderer::render( array( $rows[0] ), $this->members(), new NamePolicy(), array( 'showFilter' => true ) );
		$this->assertStringNotContainsString( 'grc-filter', $single );
	}

	public function test_visitor_filter_values_are_escaped(): void {
		$html = LeaderboardRenderer::render(
			$this->rows( array( 'name' => 'Jane Smith' ), array( 'name' => 'Jane Smith', 'round' => '"><b>x' ) ),
			$this->members(),
			new NamePolicy(),
			array( 'showFilter' => true )
		);
		$this->assertStringNotContainsString( '"><b>', $html );
		$this->assertStringContainsString( 'value="&quot;&gt;&lt;b&gt;x"', $html );
	}

	public function test_rank_change_badges(): void {
		$html = LeaderboardRenderer::render(
			$this->rows( array( 'name' => 'Jane Smith', 'change_in_rank' => '+2' ) ),
			$this->members(),
			new NamePolicy(),
			array( 'showRankChange' => true )
		);
		$this->assertStringContainsString( 'grc-change--up', $html );
		$this->assertStringContainsString( 'Up 2', $html );
	}

	/**
	 * @dataProvider changes
	 */
	public function test_describe_change( string $rank_change, string $change_in_rank, string $dir, int $amount ): void {
		$this->assertSame(
			array(
				'dir'    => $dir,
				'amount' => $amount,
			),
			LeaderboardRenderer::describe_change( $rank_change, $change_in_rank )
		);
	}

	public function changes(): array {
		return array(
			array( '', '3', 'up', 3 ),
			array( '', '-1', 'down', 1 ),
			array( '+4', '', 'up', 4 ),
			array( '', '0', 'same', 0 ),
			array( 'Down', '', 'down', 0 ),
			array( 'NEW', '', 'new', 0 ),
			array( '', '', '', 0 ),
			array( 'sideways', 'x', '', 0 ),
		);
	}
}
