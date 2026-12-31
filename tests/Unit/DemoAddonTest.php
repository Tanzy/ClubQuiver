<?php
/**
 * The demo data add-on: the main plugin runs with no key saved, and its API
 * requests are answered on the site with the mock's invented club.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Api\Client;
use ClubQuiver\Api\HttpTransport;
use ClubQuiver\Api\RateLimiter;
use ClubQuiver\Settings;
use ClubQuiver\Support\MemoryStore;
use ClubQuiver\Sync\Resources;
use ClubQuiver\Sync\Syncer;
use ClubQuiver\Tests\Fakes\FakeClock;
use ClubQuiver\Tests\Fakes\MemoryWriter;
use ClubQuiverDemo\Interceptor;
use PHPUnit\Framework\TestCase;

final class DemoAddonTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['clubquiver_test_filters'] );
	}

	public function test_requests_elsewhere_are_left_alone(): void {
		$this->assertNull( Interceptor::respond( 'https://example.test/api/settings', Client::BASE_URL ) );
		$this->assertNull( Interceptor::respond( 'https://api2.archery-records.net.evil.test/api/settings', Client::BASE_URL ) );
		$this->assertNull( Interceptor::respond( Client::BASE_URL, Client::BASE_URL ) );
	}

	public function test_answers_api_requests_in_the_wordpress_response_shape(): void {
		$response = Interceptor::respond( Client::BASE_URL . '/api/settings', Client::BASE_URL, array( 'user-agent' => 'ClubQuiver/test' ) );

		$this->assertSame( 200, $response['response']['code'] );
		$this->assertSame( 'OK', $response['response']['message'] );
		$this->assertStringStartsWith( 'application/json', $response['headers']['content-type'] );
		$this->assertSame( 'Mockingbird Bowmen (mock data)', json_decode( $response['body'], true )['club_name'] );
	}

	public function test_passes_paging_through(): void {
		$response = Interceptor::respond( Client::BASE_URL . '/api/scores?pageNumber=2&pageSize=1000', Client::BASE_URL );

		$paging = json_decode( $response['headers']['paging-headers'], true );
		$this->assertSame( 2, $paging['currentPage'] );
		$this->assertSame( 'No', $paging['nextPage'] );
		$this->assertNotEmpty( json_decode( $response['body'], true ) );
	}

	public function test_accepts_any_saved_key_and_never_rate_limits(): void {
		for ( $i = 0; $i < 30; $i++ ) {
			$response = Interceptor::respond( Client::BASE_URL . '/api/rounds', Client::BASE_URL );
			$this->assertSame( 200, $response['response']['code'] );
		}
	}

	public function test_supplies_a_key_only_when_none_is_saved(): void {
		$this->assertSame( Interceptor::DEMO_KEY, Interceptor::api_key( '' ) );
		$this->assertSame( 'real-key', Interceptor::api_key( 'real-key' ) );
	}

	public function test_main_plugin_can_connect_with_no_saved_key_when_the_addon_filters_it(): void {
		$GLOBALS['clubquiver_test_filters']['clubquiver_api_key'] = array( array( Interceptor::class, 'api_key' ) );

		$this->assertSame( Interceptor::DEMO_KEY, Settings::api_key() );
		$this->assertTrue( Settings::can_connect() );
		$this->assertFalse( Settings::has_api_key() );
		$this->assertFalse( Settings::api_key_unreadable() );
	}

	public function test_full_sync_through_the_interceptor(): void {

		$clock  = new FakeClock();
		$store  = new MemoryStore();
		$writer = new MemoryWriter();
		$http   = new class() implements HttpTransport {
			public function get( string $url, array $headers, int $timeout ): array {
				$r = Interceptor::respond( $url, Client::BASE_URL, array( 'user-agent' => $headers['User-Agent'] ) );
				if ( null === $r ) {
					throw new \RuntimeException( 'Request escaped to ' . $url );
				}
				return array(
					'status'  => $r['response']['code'],
					'headers' => $r['headers'],
					'body'    => $r['body'],
				);
			}
		};
		$client = new Client( $http, new RateLimiter( $store, $clock ), Interceptor::api_key( '' ), 'ClubQuiver/test (+https://example.test/)' );
		$syncer = new Syncer( $client, $writer, $store, $clock );

		$this->assertTrue( $syncer->start() );
		for ( $i = 0; $i < 500; $i++ ) {
			$result = $syncer->step( 20.0 );
			if ( $result['done'] ) {
				break;
			}
			$clock->advance( max( 1, $result['retry_after'] ) );
		}

		$state = $syncer->state();
		$this->assertTrue( $result['done'] );
		$this->assertNull( $state['error'] );
		foreach ( Resources::order() as $name ) {
			$this->assertSame( 'ok', $state['results'][ $name ]['status'], $name );
		}
		$this->assertSame( 'Mockingbird Bowmen (mock data)', $store->get( Syncer::SETTINGS_KEY )['club_name'] );
	}
}
