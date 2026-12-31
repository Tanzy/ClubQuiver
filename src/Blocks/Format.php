<?php
/**
 * Small formatting helpers shared by the block renderers.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

final class Format {

	/**
	 * A <time> element for a stored DATETIME, using the site's date format.
	 *
	 * @param string|null $datetime "Y-m-d H:i:s" or null.
	 */
	public static function date( ?string $datetime ): string {
		$ymd = empty( $datetime ) ? '' : substr( (string) $datetime, 0, 10 );
		if ( '' === $ymd ) {
			return '';
		}
		$label = $ymd;
		if ( function_exists( 'mysql2date' ) && function_exists( 'get_option' ) ) {
			$label = (string) mysql2date( (string) get_option( 'date_format', 'j M Y' ), $ymd );
		}
		return '<time datetime="' . esc_attr( $ymd ) . '">' . esc_html( $label ) . '</time>';
	}
}
