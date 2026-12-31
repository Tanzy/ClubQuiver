<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Api\Client;
use ClubQuiver\Api\RateLimiter;
use ClubQuiver\Support\MemoryStore;
use ClubQuiver\Sync\Resources;
use ClubQuiver\Sync\Syncer;
use ClubQuiver\Tests\Fakes\FakeClock;
use ClubQuiver\Tests\Fakes\FakeTransport;
use ClubQuiver\Tests\Fakes\Fixtures;
use ClubQuiver\Tests\Fakes\MemoryWriter;
use PHPUnit\Framework\TestCase;

final class SyncerTest extends TestCase {

	/** @var FakeTransport */
	private $http;

	/** @var FakeClock */
	private $clock;

	/** @var MemoryStore */
	private $store;

	/** @var MemoryWriter */
	private $writer;

	/** @var Syncer */
	private $syncer;

	protected function setUp(): void {
		$this->http   = new FakeTransport();
		$this->clock  = new FakeClock();
		$this->store  = new MemoryStore();
		$this->writer = new MemoryWriter();

		$client       = new Client( $this->http, new RateLimiter( $this->store, $this->clock ), 'key', 'ClubQuiver/test', Client::BASE_URL, 2 );
		$this->syncer = new Syncer( $client, $this->writer, $this->store, $this->clock );

		// Default: every list endpoint returns nothing.
		foreach ( Resources::lists() as $def ) {
			$this->http->on( $def['path'] . '#*', array() );
		}
		$this->http->on( 'api/settings', array( 'club_name' => 'Example Bowmen' ) );
	}

	/**
	 * Run steps until done, honouring retry_after like the cron loop does.
	 */
	private function run_to_completion( int $max_steps = 200 ): array {
		$this->assertTrue( $this->syncer->start() );
		for ( $i = 0; $i < $max_steps; $i++ ) {
			$result = $this->syncer->step( 20.0 );
			if ( $result['done'] ) {
				return $this->syncer->state();
			}
			$this->clock->advance( max( 1, $result['retry_after'] ) );
		}
		$this->fail( 'Sync did not finish' );
	}

	public function test_full_run_stores_settings_and_rows_across_pages(): void {
		$this->http->on( 'api/scores#1', array( Fixtures::score( array( 'record_id' => 's1' ) ), Fixtures::score( array( 'record_id' => 's2' ) ) ) );
		$this->http->on( 'api/scores#2', array( Fixtures::score( array( 'record_id' => 's3' ) ) ) );
		$this->http->on( 'api/members#1', array( Fixtures::member() ) );

		$state = $this->run_to_completion();

		$this->assertNull( $state['error'] );
		$this->assertSame( 'Example Bowmen', $this->store->get( Syncer::SETTINGS_KEY )['club_name'] );
		$this->assertCount( 3, $this->writer->rows( 'scores' ) );
		$this->assertSame( 3, $state['results']['scores']['rows'] );
		$this->assertSame( 2, $state['results']['scores']['pages'] );
		$this->assertCount( 1, $this->writer->rows( 'members' ) );
		$this->assertSame( Resources::order(), array_keys( $state['results'] ) );
		$this->assertNotNull( $this->store->get( Syncer::LAST_OK_KEY ) );
	}

	public function test_rows_removed_in_golden_records_are_purged_on_the_next_run(): void {
		$this->http->on( 'api/scores#1', array( Fixtures::score( array( 'record_id' => 's1' ) ), Fixtures::score( array( 'record_id' => 's2' ) ) ) );
		$this->http->on( 'api/scores#2', array() );
		$this->run_to_completion();
		$this->assertCount( 2, $this->writer->rows( 'scores' ) );

		$this->clock->advance( 3600 );
		$this->http->on( 'api/scores#1', array( Fixtures::score( array( 'record_id' => 's2' ) ) ) );
		$state = $this->run_to_completion();

		$this->assertSame( array( 's2' ), array_column( $this->writer->rows( 'scores' ), 'record_id' ) );
		$this->assertSame( 1, $state['results']['scores']['deleted'] );
	}

	public function test_reference_purge_is_scoped_to_its_resource(): void {
		$this->http->on( 'api/rounds#1', array( array( 'round_id' => 'r1', 'round' => 'Portsmouth' ) ) );
		$this->http->on( 'api/classes#1', array( array( 'class_id' => 'c1', 'bow_class' => 'Recurve' ) ) );

		$this->run_to_completion();

		$this->assertCount( 2, $this->writer->rows( 'reference' ) );
		$this->assertContains( 'reference:rounds', $this->writer->purged );
	}

	public function test_forbidden_or_missing_resources_are_skipped_without_purging(): void {
		$this->http->on( 'api/currenthandicaps#*', '{"Message":"UK only"}', 404 );
		$this->http->on( 'api/members#*', '{"Message":"Denied"}', 403 );

		$state = $this->run_to_completion();

		$this->assertSame( 'skipped', $state['results']['current_handicaps']['status'] );
		$this->assertSame( 'skipped', $state['results']['members']['status'] );
		$this->assertSame( 'ok', $state['results']['scores']['status'] );
		$this->assertNotContains( 'members', $this->writer->purged );
		$this->assertNull( $state['error'] );
	}

	public function test_rejected_key_aborts_the_run(): void {
		$this->http->on( 'api/settings', '{"Message":"Unauthorized"}', 401 );

		$state = $this->run_to_completion();

		$this->assertNotEmpty( $state['error'] );
		$this->assertSame( array( 'settings' ), array_keys( $state['results'] ) );
		$this->assertNull( $this->store->get( Syncer::LAST_OK_KEY ) );
		$this->assertCount( 1, $this->http->requests );
	}

	public function test_step_pauses_at_the_minute_limit_and_resumes(): void {
		// 30 full pages of scores (page size 2) needs more than 19 requests.
		for ( $page = 1; $page <= 30; $page++ ) {
			$this->http->on(
				'api/scores#' . $page,
				array(
					Fixtures::score( array( 'record_id' => "s{$page}a" ) ),
					Fixtures::score( array( 'record_id' => "s{$page}b" ) ),
				)
			);
		}
		$this->syncer->start();

		$result = $this->syncer->step( 300.0 );
		$this->assertFalse( $result['done'] );
		$this->assertGreaterThan( 0, $result['retry_after'] );
		$this->assertLessThanOrEqual( 19, count( $this->http->requests ) );

		$state = $this->run_after_start();
		$this->assertNull( $state['error'] );
		$this->assertCount( 60, $this->writer->rows( 'scores' ) );
		$this->assertSame( 31, $state['results']['scores']['pages'] );
		$this->assertCount( count( Resources::order() ), $state['results'] );
	}

	public function test_server_errors_retry_then_give_up_on_that_resource(): void {
		$this->http->on( 'api/achievements#*', 'oops', 500 );

		$state = $this->run_to_completion();

		$this->assertSame( 'error', $state['results']['achievements']['status'] );
		$this->assertNotContains( 'achievements', $this->writer->purged );
		$achievement_requests = array_filter(
			$this->http->requests,
			static function ( $r ) {
				return false !== strpos( $r['url'], 'api/achievements' );
			}
		);
		$this->assertCount( 3, $achievement_requests );
	}

	public function test_start_does_not_interrupt_a_running_sync(): void {
		$this->assertTrue( $this->syncer->start() );
		$this->assertFalse( $this->syncer->start() );
		$this->assertTrue( $this->syncer->start( true ) );
	}

	public function test_stale_run_can_be_replaced(): void {
		$this->syncer->start();
		$this->clock->advance( 7 * 3600 );
		$this->assertTrue( $this->syncer->start() );
	}

	private function run_after_start(): array {
		for ( $i = 0; $i < 200; $i++ ) {
			$result = $this->syncer->step( 20.0 );
			if ( $result['done'] ) {
				return $this->syncer->state();
			}
			$this->clock->advance( max( 1, $result['retry_after'] ) );
		}
		$this->fail( 'Sync did not finish' );
	}
}
