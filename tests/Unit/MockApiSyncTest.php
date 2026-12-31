<?php
/**
 * End to end: the real Client and Syncer against the local mock API.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Api\Client;
use ClubQuiver\Api\RateLimiter;
use ClubQuiver\MockApi\Dataset;
use ClubQuiver\MockApi\MockApi;
use ClubQuiver\Support\MemoryStore;
use ClubQuiver\Sync\Resources;
use ClubQuiver\Sync\Syncer;
use ClubQuiver\Tests\Fakes\FakeClock;
use ClubQuiver\Tests\Fakes\MemoryWriter;
use ClubQuiver\Tests\Fakes\MockApiTransport;
use PHPUnit\Framework\TestCase;

final class MockApiSyncTest extends TestCase {

	/** @var Dataset */
	private static $data;

	public static function setUpBeforeClass(): void {
		self::$data = new Dataset();
	}

	/**
	 * Run a whole sync, honouring retry_after like the cron loop does.
	 *
	 * @param array<string, mixed>     $options Mock options.
	 * @param array<int, int[]>|null   $windows Plugin rate-limit windows (null: the plugin's defaults).
	 * @return array{state: array, writer: MemoryWriter, store: MemoryStore, http: MockApiTransport}
	 */
	private function sync( string $key, array $options = array(), ?array $windows = null ): array {
		$clock  = new FakeClock();
		$store  = new MemoryStore();
		$writer = new MemoryWriter();
		$http   = new MockApiTransport( new MockApi( self::$data, $options ), $clock );
		$client = new Client( $http, new RateLimiter( $store, $clock, $windows ), $key, 'ClubQuiver/test (+https://example.test/)', 'http://127.0.0.1:8787' );
		$syncer = new Syncer( $client, $writer, $store, $clock );

		$this->assertTrue( $syncer->start() );
		for ( $i = 0; $i < 500; $i++ ) {
			$result = $syncer->step( 20.0 );
			if ( $result['done'] ) {
				return array(
					'state'  => $syncer->state(),
					'writer' => $writer,
					'store'  => $store,
					'http'   => $http,
				);
			}
			$clock->advance( max( 1, $result['retry_after'] ) );
		}
		$this->fail( 'Sync did not finish' );
	}

	public function test_guest_key_syncs_everything_within_the_rate_limits(): void {
		$run   = $this->sync( 'mock-guest-key' );
		$state = $run['state'];

		$this->assertNull( $state['error'] );
		foreach ( Resources::order() as $name ) {
			$this->assertSame( 'ok', $state['results'][ $name ]['status'], $name );
		}
		$this->assertSame( 'Mockingbird Bowmen (mock data)', $run['store']->get( Syncer::SETTINGS_KEY )['club_name'] );

		// Every list arrived in full; scores needed a second page.
		$this->assertCount( count( self::$data->get( 'scores' ) ), $run['writer']->rows( 'scores' ) );
		$this->assertSame( 2, $state['results']['scores']['pages'] );
		$this->assertCount( count( self::$data->get( 'members' ) ), $run['writer']->rows( 'members' ) );
		$this->assertCount( count( self::$data->get( 'club_records' ) ), $run['writer']->rows( 'club_records' ) );
		$this->assertCount( count( self::$data->get( 'personal_bests' ) ), $run['writer']->rows( 'personal_bests' ) );

		// The plugin's own limiter kept it under the mock's limits.
		$this->assertNotContains( 429, array_column( $run['http']->requests, 'status' ) );
	}

	public function test_personal_details_never_reach_storage(): void {
		$run = $this->sync( 'mock-guest-key', array( 'rate_limit' => false ) );
		$all = '';
		foreach ( array( 'members', 'scores', 'club_records', 'personal_bests', 'handicaps', 'classifications', 'achievements', 'reference' ) as $table ) {
			$all .= json_encode( $run['writer']->rows( $table ) );
		}

		$this->assertStringContainsString( 'Mockingbird', json_encode( $run['store']->get( Syncer::SETTINGS_KEY ) ) );
		$this->assertStringNotContainsString( 'MOCK PII', $all );
		$this->assertStringNotContainsString( 'example.invalid', $all );
		$this->assertStringNotContainsString( 'must not be stored', $all );
		$this->assertStringNotContainsString( 'MOCK0000', $all, 'membership numbers' );
	}

	public function test_recovers_from_429_when_the_server_is_stricter_than_the_client(): void {
		// A client limiter far looser than the API: the mock answers 429 and the sync waits it out.
		$run = $this->sync( 'mock-guest-key', array(), array( array( 1, 1000 ) ) );

		$this->assertNull( $run['state']['error'] );
		$this->assertContains( 429, array_column( $run['http']->requests, 'status' ) );
		$this->assertCount( count( self::$data->get( 'scores' ) ), $run['writer']->rows( 'scores' ) );
	}

	public function test_membership_key_skips_lists_it_cannot_read(): void {
		$state = $this->sync( 'mock-membership-key', array( 'rate_limit' => false ) )['state'];

		$this->assertNull( $state['error'] );
		$this->assertSame( 'ok', $state['results']['members']['status'] );
		$this->assertSame( 'skipped', $state['results']['scores']['status'] );
		$this->assertSame( 'skipped', $state['results']['club_records']['status'] );
	}

	public function test_non_uk_club_skips_handicaps_and_classifications(): void {
		$state = $this->sync( 'mock-guest-key', array( 'rate_limit' => false, 'uk' => false ) )['state'];

		$this->assertSame( 'skipped', $state['results']['current_handicaps']['status'] );
		$this->assertSame( 'skipped', $state['results']['current_classifications']['status'] );
		$this->assertSame( 'ok', $state['results']['scores']['status'] );
	}

	public function test_pages_without_a_paging_header(): void {
		$run = $this->sync( 'mock-guest-key', array( 'rate_limit' => false, 'paging_header' => false ) );

		$this->assertCount( count( self::$data->get( 'scores' ) ), $run['writer']->rows( 'scores' ) );
	}

	public function test_wrong_key_stops_the_run(): void {
		$state = $this->sync( 'not-a-key', array( 'rate_limit' => false ) )['state'];

		$this->assertNotNull( $state['error'] );
	}
}
