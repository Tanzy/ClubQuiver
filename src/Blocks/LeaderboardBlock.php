<?php
/**
 * Registers and server-renders the clubquiver/leaderboard block.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Data\Repository;
use ClubQuiver\Plugin;
use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Settings;

final class LeaderboardBlock {

	public static function register(): void {
		register_block_type(
			CLUBQUIVER_DIR . 'blocks/leaderboard',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_data' ) );
	}

	/**
	 * Give the editor the rounds, bow classes and age groups from the last sync.
	 */
	public static function editor_data(): void {
		$handle = generate_block_asset_handle( 'clubquiver/leaderboard', 'editorScript' );
		wp_add_inline_script(
			$handle,
			'window.clubQuiverLeaderboard = ' . wp_json_encode( ( new Repository() )->personal_best_facets(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * @param array<string,mixed> $attrs Block attributes.
	 */
	public static function render( array $attrs ): string {
		$attrs = array(
			'round'          => sanitize_text_field( (string) ( $attrs['round'] ?? '' ) ),
			'bowClass'       => sanitize_text_field( (string) ( $attrs['bowClass'] ?? '' ) ),
			'ageGroup'       => sanitize_text_field( (string) ( $attrs['ageGroup'] ?? '' ) ),
			'limit'          => max( 1, min( 50, (int) ( $attrs['limit'] ?? 10 ) ) ),
			'showRankChange' => ! empty( $attrs['showRankChange'] ),
			'showDate'       => ! empty( $attrs['showDate'] ),
			'showFilter'     => ! isset( $attrs['showFilter'] ) || ! empty( $attrs['showFilter'] ),
		);

		$cache_key = 'clubquiver_lb_' . md5( Plugin::cache_version() . wp_json_encode( $attrs ) );
		$inner     = get_transient( $cache_key );

		if ( false === $inner ) {
			$repo  = new Repository();
			$rows  = $repo->personal_bests(
				array(
					'round'     => $attrs['round'],
					'bow_class' => $attrs['bowClass'],
					'age_group' => $attrs['ageGroup'],
				)
			);
			$inner = LeaderboardRenderer::render(
				$rows,
				MemberIndex::from_rows( $repo->members_for_privacy() ),
				Settings::name_policy(),
				$attrs
			);
			set_transient( $cache_key, $inner, DAY_IN_SECONDS );
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . $inner . '</div>';
	}
}
