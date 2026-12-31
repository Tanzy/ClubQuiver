<?php
/**
 * HttpTransport using the WordPress HTTP API.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Api;

defined( 'ABSPATH' ) || exit;

final class WpHttpTransport implements HttpTransport {

	public function get( string $url, array $headers, int $timeout ): array {
		$response = wp_remote_get(
			$url,
			array(
				'headers'     => $headers,
				'timeout'     => $timeout,
				// Never follow redirects: the Authorization header (the API key)
				// would be sent on to wherever the redirect points.
				'redirection' => 0,
				// The User-Agent header must reach the API unchanged (bot protection).
				'user-agent'  => isset( $headers['User-Agent'] ) ? $headers['User-Agent'] : '',
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new ApiException( esc_html( $response->get_error_message() ), 0, esc_html( ApiException::TRANSPORT ) );
		}

		$out_headers = array();
		foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
			$out_headers[ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		return array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $out_headers,
			'body'    => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
