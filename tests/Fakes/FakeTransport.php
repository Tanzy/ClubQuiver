<?php
/**
 * Scripted HTTP transport: maps "path?pageNumber=N" (or "path") to responses
 * and records every request.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Fakes;

use ClubQuiver\Api\HttpTransport;

final class FakeTransport implements HttpTransport {

	/** @var array<int, array{url:string, headers:array<string,string>}> */
	public $requests = array();

	/** @var array<string, array{status:int, headers:array<string,string>, body:string}> Response per route. */
	private $routes = array();

	/**
	 * Set the response for a route, replacing any earlier one. Routes are
	 * matched on path plus pageNumber, e.g. "api/scores#2"; "#*" matches any
	 * page; a bare path matches requests without paging.
	 *
	 * @param string               $route   Route.
	 * @param mixed                $data    JSON-encodable body, or a raw string.
	 * @param int                  $status  HTTP status.
	 * @param array<string,string> $headers Response headers (lower-case names).
	 */
	public function on( string $route, $data, int $status = 200, array $headers = array() ): self {
		$this->routes[ $route ] = array(
			'status'  => $status,
			'headers' => $headers,
			'body'    => is_string( $data ) ? $data : json_encode( $data ),
		);
		return $this;
	}

	public function get( string $url, array $headers, int $timeout ): array {
		$this->requests[] = array(
			'url'     => $url,
			'headers' => $headers,
		);

		$parts = parse_url( $url );
		$path  = ltrim( $parts['path'] ?? '', '/' );
		parse_str( $parts['query'] ?? '', $query );
		$page = isset( $query['pageNumber'] ) ? (string) $query['pageNumber'] : '';

		foreach ( array( $path . '#' . $page, $path . '#*', $path ) as $route ) {
			if ( isset( $this->routes[ $route ] ) ) {
				return $this->routes[ $route ];
			}
		}

		return array(
			'status'  => 404,
			'headers' => array(),
			'body'    => '{"Message":"No route in FakeTransport for ' . $url . '"}',
		);
	}
}
