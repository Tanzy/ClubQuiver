<?php
/**
 * Unit test bootstrap. The tested classes avoid WordPress, apart from
 * escaping/translation helpers, which are stubbed here.
 *
 * @package ClubQuiver
 */

require dirname( __DIR__ ) . '/vendor/autoload.php';

// Plugin files exit early unless loaded by WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', sys_get_temp_dir() . '/clubquiver-tests/' );
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $value ) { // phpcs:ignore
		return json_encode( $value ); // phpcs:ignore
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return esc_attr( $text );
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		$filters = $GLOBALS['clubquiver_test_filters'][ $hook ] ?? array();
		foreach ( $filters as $callback ) {
			$value = $callback( $value );
		}
		return $value;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default_value = false ) {
		return $GLOBALS['clubquiver_test_options'][ $name ] ?? $default_value;
	}
}
