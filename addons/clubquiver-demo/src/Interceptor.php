<?php
/**
 * Answers the main plugin's Golden Records API requests with invented data.
 *
 * Hooked to WordPress's pre_http_request filter: a request for the API
 * address never leaves the site. It is answered in-process by the same mock
 * the plugin is developed against (dev/mock-api), so no server, network
 * access or API key is needed.
 *
 * @package ClubQuiverDemo
 */

namespace ClubQuiverDemo;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\MockApi\Dataset;
use ClubQuiver\MockApi\MockApi;

final class Interceptor {

	/** The key the mock accepts. Sent nowhere: every request stays on the site. */
	public const DEMO_KEY = 'mock-guest-key';

	/** @var MockApi|null */
	private static $api;

	/**
	 * Filter for clubquiver_api_key: supply the demo key when none is saved.
	 *
	 * @param string $key Saved key ('' if none).
	 */
	public static function api_key( $key ): string {
		$key = is_string( $key ) ? trim( $key ) : '';
		return '' === $key ? self::DEMO_KEY : $key;
	}

	/**
	 * Filter for pre_http_request.
	 *
	 * @param false|array|\WP_Error $preempt Response from an earlier filter, or false.
	 * @param array<string, mixed>  $args    Request arguments.
	 * @param string                $url     Request URL.
	 * @return false|array|\WP_Error
	 */
	public static function pre_http_request( $preempt, $args, $url ) {
		if ( false !== $preempt || ! is_string( $url ) || ! class_exists( '\ClubQuiver\Settings' ) ) {
			return $preempt;
		}
		$response = self::respond( $url, \ClubQuiver\Settings::api_base_url(), is_array( $args ) ? $args : array() );
		return null === $response ? $preempt : $response;
	}

	/**
	 * Build a WordPress HTTP API response for a request to the API, or null
	 * if the URL is not an API URL (the request then goes ahead as normal).
	 *
	 * @param string               $url      Request URL.
	 * @param string               $base_url API address the main plugin uses.
	 * @param array<string, mixed> $args     Request arguments.
	 * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: array<int, mixed>, filename: null}|null
	 */
	public static function respond( string $url, string $base_url, array $args = array() ): ?array {
		$base = rtrim( $base_url, '/' ) . '/';
		if ( '' === $base_url || 0 !== strpos( $url, $base ) ) {
			return null;
		}
		$method = isset( $args['method'] ) ? strtoupper( (string) $args['method'] ) : 'GET';

		$rest  = (string) substr( $url, strlen( $base ) );
		$parts = explode( '?', $rest, 2 );
		$query = array();
		if ( isset( $parts[1] ) ) {
			parse_str( $parts[1], $query );
		}

		$agent = isset( $args['user-agent'] ) && '' !== (string) $args['user-agent'] ? (string) $args['user-agent'] : 'ClubQuiverDemo';
		$hits  = array();

		$out = self::api()->handle(
			$method,
			'/' . $parts[0],
			array_map( 'strval', array_filter( $query, 'is_scalar' ) ),
			array(
				'Authorization' => 'Basic ' . self::DEMO_KEY,
				'User-Agent'    => $agent,
			),
			microtime( true ),
			$hits
		);

		return array(
			'headers'  => array_change_key_case( $out['headers'], CASE_LOWER ),
			'body'     => $out['body'],
			'response' => array(
				'code'    => $out['status'],
				'message' => self::reason( $out['status'] ),
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * The mock, built once per PHP request. Rate limits are off: nothing is
	 * sent to the real API, and the main plugin still spaces its requests.
	 */
	private static function api(): MockApi {
		if ( null === self::$api ) {
			self::$api = new MockApi( new Dataset( 1, 40 ), array( 'rate_limit' => false ) );
		}
		return self::$api;
	}

	private static function reason( int $status ): string {
		$reasons = array(
			200 => 'OK',
			401 => 'Unauthorized',
			403 => 'Forbidden',
			404 => 'Not Found',
			405 => 'Method Not Allowed',
			429 => 'Too Many Requests',
			500 => 'Internal Server Error',
		);
		return $reasons[ $status ] ?? '';
	}
}
