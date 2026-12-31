<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Api\ApiException;
use ClubQuiver\Api\Client;
use ClubQuiver\Api\HttpTransport;
use ClubQuiver\Api\RateLimiter;
use ClubQuiver\Support\MemoryStore;
use ClubQuiver\Tests\Fakes\FakeClock;
use ClubQuiver\Tests\Fakes\FakeTransport;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase {

	/** @var FakeTransport */
	private $http;

	/** @var FakeClock */
	private $clock;

	/** @var RateLimiter */
	private $limiter;

	protected function setUp(): void {
		$this->http    = new FakeTransport();
		$this->clock   = new FakeClock();
		$this->limiter = new RateLimiter( new MemoryStore(), $this->clock );
	}

	private function client( string $key = 'secret-key', int $page_size = 1000 ): Client {
		$client = new Client( $this->http, $this->limiter, $key, 'ClubQuiver/0.1.0 (+https://club.example/)', Client::BASE_URL, $page_size );
		$client->set_max_wait( 3600 );
		return $client;
	}

	public function test_sends_basic_auth_user_agent_and_accept_headers(): void {
		$this->http->on( 'api/settings', array( 'club_name' => 'Example Bowmen' ) );

		$this->client()->get( 'api/settings' );

		$request = $this->http->requests[0];
		$this->assertSame( 'https://api2.archery-records.net/api/settings', $request['url'] );
		$this->assertSame( 'Basic secret-key', $request['headers']['Authorization'] );
		$this->assertSame( 'application/json', $request['headers']['Accept'] );
		$this->assertSame( 'ClubQuiver/0.1.0 (+https://club.example/)', $request['headers']['User-Agent'] );
	}

	public function test_page_request_includes_paging_parameters(): void {
		$this->http->on( 'api/scores#3', array() );

		$this->client( 'k', 250 )->get_page( 'api/scores', 3 );

		$this->assertStringEndsWith( 'api/scores?pageNumber=3&pageSize=250', $this->http->requests[0]['url'] );
	}

	public function test_page_size_is_capped_at_the_api_maximum(): void {
		$this->assertSame( 1000, $this->client( 'k', 5000 )->page_size() );
	}

	public function test_has_more_follows_paging_header_next_page(): void {
		$this->http->on( 'api/scores#1', array( array( 'record_id' => 'a' ) ), 200, array( 'paging-headers' => '{"totalCount":3,"pageSize":1,"currentPage":1,"totalPages":3,"previousPage":"No","nextPage":"Yes"}' ) );
		$this->http->on( 'api/scores#3', array( array( 'record_id' => 'c' ) ), 200, array( 'paging-headers' => '{"currentPage":3,"totalPages":3,"nextPage":"No"}' ) );

		$client = $this->client( 'k', 1 );
		$this->assertTrue( $client->get_page( 'api/scores', 1 )['has_more'] );
		$this->assertFalse( $client->get_page( 'api/scores', 3 )['has_more'] );
	}

	public function test_has_more_falls_back_to_total_pages_then_page_fill(): void {
		$this->assertTrue( Client::has_more( array( 'paging-headers' => '{"TotalPages":2}' ), 1, 10, 10 ) );
		$this->assertFalse( Client::has_more( array( 'paging-headers' => '{"TotalPages":2}' ), 2, 10, 10 ) );
		$this->assertTrue( Client::has_more( array(), 1, 10, 10 ) );
		$this->assertFalse( Client::has_more( array(), 1, 9, 10 ) );
		$this->assertFalse( Client::has_more( array( 'paging-headers' => '{"nextPage":"Yes"}' ), 1, 0, 10 ) );
	}

	public function test_single_object_body_becomes_one_row(): void {
		$this->assertSame( array( array( 'club_name' => 'X' ) ), Client::rows( array( 'club_name' => 'X' ) ) );
		$this->assertSame( array(), Client::rows( array() ) );
	}

	/**
	 * @dataProvider status_kinds
	 */
	public function test_http_errors_map_to_exception_kinds( int $status, string $kind ): void {
		$this->http->on( 'api/members', '{"Message":"nope"}', $status );

		try {
			$this->client()->get( 'api/members' );
			$this->fail( 'Expected ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( $kind, $e->kind() );
			$this->assertSame( $status, $e->status() );
		}
	}

	public function status_kinds(): array {
		return array(
			array( 401, ApiException::AUTH ),
			array( 403, ApiException::FORBIDDEN ),
			array( 404, ApiException::NOT_FOUND ),
			array( 429, ApiException::RATE_LIMITED ),
			array( 500, ApiException::SERVER ),
			array( 418, ApiException::HTTP ),
		);
	}

	public function test_server_429_blocks_further_requests_for_retry_after(): void {
		$this->http->on( 'api/scores', '', 429, array( 'retry-after' => '30' ) );

		try {
			$this->client()->get( 'api/scores' );
		} catch ( ApiException $e ) {
			$this->assertSame( 30, $e->retry_after() );
		}
		$this->assertGreaterThanOrEqual( 29.0, $this->limiter->wait_time() );
	}

	public function test_invalid_json_raises_invalid(): void {
		$this->http->on( 'api/settings', '<html>bot check</html>' );

		$this->expectException( ApiException::class );
		$this->client()->get( 'api/settings' );
	}

	public function test_missing_key_fails_without_a_request(): void {
		try {
			$this->client( '  ' )->get( 'api/settings' );
			$this->fail( 'Expected ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( ApiException::AUTH, $e->kind() );
		}
		$this->assertCount( 0, $this->http->requests );
	}

	public function test_refuses_to_wait_longer_than_max_wait(): void {
		$this->http->on( 'api/settings', array() );
		$client = $this->client();
		$client->set_max_wait( 0.5 );

		$client->get( 'api/settings' );
		try {
			$client->get( 'api/settings' );
			$this->fail( 'Expected rate limit exception' );
		} catch ( ApiException $e ) {
			$this->assertSame( ApiException::RATE_LIMITED, $e->kind() );
			$this->assertGreaterThanOrEqual( 1, $e->retry_after() );
		}
		$this->assertCount( 1, $this->http->requests );
	}

	/**
	 * The plugin is read-only by design: the transport can only GET, and the
	 * client exposes no write methods.
	 */
	public function test_api_layer_has_no_write_operations(): void {
		$transport_methods = array_map(
			static function ( \ReflectionMethod $m ) {
				return $m->getName();
			},
			( new \ReflectionClass( HttpTransport::class ) )->getMethods()
		);
		$this->assertSame( array( 'get' ), $transport_methods );

		foreach ( ( new \ReflectionClass( Client::class ) )->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
			$this->assertDoesNotMatchRegularExpression( '/^(post|put|patch|delete|create|update|remove)/i', $method->getName() );
		}
	}
}
