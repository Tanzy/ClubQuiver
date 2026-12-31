<?php
/**
 * Registers and server-renders the clubquiver/handicaps block.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Data\Repository;
use ClubQuiver\Plugin;
use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Settings;

final class HandicapsBlock {

	public static function register(): void {
		register_block_type(
			CLUBQUIVER_DIR . 'blocks/handicaps',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_data' ) );
	}

	/**
	 * Give the editor the bow classes, types and age groups from the last sync.
	 */
	public static function editor_data(): void {
		$handle = generate_block_asset_handle( 'clubquiver/handicaps', 'editorScript' );
		wp_add_inline_script(
			$handle,
			'window.clubQuiverHandicaps = ' . wp_json_encode( ( new Repository() )->handicap_facets(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * @param array<string,mixed> $attrs Block attributes.
	 */
	public static function render( array $attrs ): string {
		$attrs = array(
			'bowClass'     => sanitize_text_field( (string) ( $attrs['bowClass'] ?? '' ) ),
			'type'         => sanitize_text_field( (string) ( $attrs['type'] ?? '' ) ),
			'ageGroup'     => sanitize_text_field( (string) ( $attrs['ageGroup'] ?? '' ) ),
			'order'        => 'name' === ( $attrs['order'] ?? '' ) ? 'name' : 'handicap',
			'showAgeGroup' => ! isset( $attrs['showAgeGroup'] ) || ! empty( $attrs['showAgeGroup'] ),
			'showDate'     => ! empty( $attrs['showDate'] ),
			'showFilter'   => ! isset( $attrs['showFilter'] ) || ! empty( $attrs['showFilter'] ),
		);

		$cache_key = 'clubquiver_hc_' . md5( Plugin::cache_version() . wp_json_encode( $attrs ) );
		$inner     = get_transient( $cache_key );

		if ( false === $inner ) {
			$repo  = new Repository();
			$inner = HandicapsRenderer::render(
				$repo->handicaps(
					array(
						'bow_class' => $attrs['bowClass'],
						'type'      => $attrs['type'],
						'age_group' => $attrs['ageGroup'],
					)
				),
				MemberIndex::from_rows( $repo->members_for_privacy() ),
				Settings::name_policy(),
				$attrs
			);
			set_transient( $cache_key, $inner, DAY_IN_SECONDS );
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . $inner . '</div>';
	}
}
