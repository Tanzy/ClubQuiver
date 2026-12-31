<?php
/**
 * Registers and server-renders the clubquiver/club-records block.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Data\Repository;
use ClubQuiver\Plugin;
use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Settings;

final class ClubRecordsBlock {

	public static function register(): void {
		register_block_type(
			CLUBQUIVER_DIR . 'blocks/club-records',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_data' ) );
	}

	/**
	 * Give the editor the rounds, bow classes and age groups from the last sync.
	 */
	public static function editor_data(): void {
		$handle = generate_block_asset_handle( 'clubquiver/club-records', 'editorScript' );
		wp_add_inline_script(
			$handle,
			'window.clubQuiverClubRecords = ' . wp_json_encode( ( new Repository() )->club_record_facets(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * @param array<string,mixed> $attrs Block attributes.
	 */
	public static function render( array $attrs ): string {
		$attrs = array(
			'round'        => sanitize_text_field( (string) ( $attrs['round'] ?? '' ) ),
			'bowClass'     => sanitize_text_field( (string) ( $attrs['bowClass'] ?? '' ) ),
			'ageGroup'     => sanitize_text_field( (string) ( $attrs['ageGroup'] ?? '' ) ),
			'showDetail'   => ! empty( $attrs['showDetail'] ),
			'showDate'     => ! empty( $attrs['showDate'] ),
			'showLocation' => ! empty( $attrs['showLocation'] ),
			'showFilter'   => ! isset( $attrs['showFilter'] ) || ! empty( $attrs['showFilter'] ),
		);

		$cache_key = 'clubquiver_cr_' . md5( Plugin::cache_version() . wp_json_encode( $attrs ) );
		$inner     = get_transient( $cache_key );

		if ( false === $inner ) {
			$repo  = new Repository();
			$inner = ClubRecordsRenderer::render(
				$repo->club_records(
					array(
						'round'     => $attrs['round'],
						'bow_class' => $attrs['bowClass'],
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
