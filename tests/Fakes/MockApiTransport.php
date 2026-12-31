<?php
/**
 * HttpTransport that answers from the local mock API (dev/mock-api) in
 * process, on the test's FakeClock, so a full sync can run in PHPUnit.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Fakes;

use ClubQuiver\Api\HttpTransport;
use ClubQuiver\MockApi\MockApi;

final class MockApiTransport implements HttpTransport {

	/** @var array<int, array{url:string, status:int}> */
	public $requests = array();

	/** @var MockApi */
	private $api;

	/** @var FakeClock */
	private $clock;

	/** @var array<string, float[]> */
	private $hits = array();

	public function __construct( MockApi $api, FakeClock $clock ) {
		$this->api   = $api;
		$this->clock = $clock;
	}

	public function get( string $url, array $headers, int $timeout ): array {
		$parts = parse_url( $url );
		parse_str( $parts['query'] ?? '', $query );

		$response = $this->api->handle( 'GET', $parts['path'] ?? '/', $query, $headers, $this->clock->now(), $this->hits );

		$this->requests[] = array(
			'url'    => $url,
			'status' => $response['status'],
		);

		return array(
			'status'  => $response['status'],
			'headers' => array_change_key_case( $response['headers'], CASE_LOWER ),
			'body'    => $response['body'],
		);
	}
}
