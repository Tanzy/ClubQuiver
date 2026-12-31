<?php
/**
 * HTTP transport used by the API client.
 *
 * Deliberately exposes GET only: the plugin is read-only, and keeping write
 * verbs out of the interface means no code path can change data in Golden
 * Records Online. A unit test guards this.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Api;

defined( 'ABSPATH' ) || exit;

interface HttpTransport {

	/**
	 * Perform a GET request.
	 *
	 * @param string               $url     Absolute URL including query string.
	 * @param array<string,string> $headers Request headers.
	 * @param int                  $timeout Timeout in seconds.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 *         Header names are lower-case.
	 * @throws ApiException On a transport-level failure (DNS, TLS, timeout).
	 */
	public function get( string $url, array $headers, int $timeout ): array;
}
