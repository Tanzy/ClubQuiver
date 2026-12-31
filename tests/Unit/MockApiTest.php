<?php
/**
 * The local mock API behaves like the documented Golden Records API.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\MockApi\Dataset;
use ClubQuiver\MockApi\MockApi;
use PHPUnit\Framework\TestCase;

final class MockApiTest extends TestCase {

	/** @var Dataset */
	private static $data;

	public static function setUpBeforeClass(): void {
		self::$data = new Dataset();
	}

	private function call( MockApi $api, string $path, array $query = array(), string $key = 'mock-guest-key', float $now = 1000.0, ?array &$hits = null ): array {
		$hits    = $hits ?? array();
		$headers = array(
			'User-Agent'    => 'ClubQuiver/test',
			'Authorization' => 'Basic ' . $key,
		);
		return $api->handle( 'GET', $path, $query, $headers, $now, $hits );
	}

	private function api( array $options = array() ): MockApi {
		return new MockApi( self::$data, array_merge( array( 'rate_limit' => false ), $options ) );
	}

	public function test_dataset_is_deterministic_and_has_more_than_one_page_of_scores(): void {
		$again = new Dataset();
		$this->assertSame( self::$data->get( 'scores' ), $again->get( 'scores' ) );
		$this->assertGreaterThan( MockApi::MAX_PAGE_SIZE, count( self::$data->get( 'scores' ) ) );
		$this->assertNotSame( self::$data->get( 'members' ), ( new Dataset( 2 ) )->get( 'members' ) );
	}

	public function test_dataset_covers_the_privacy_cases(): void {
		$members = self::$data->get( 'members' );
		$this->assertContains( false, array_column( $members, 'consent' ) );
		$this->assertContains( true, array_column( $members, 'junior' ) );
		$this->assertContains( true, array_column( $members, 'member_archived' ) );
	}

	public function test_requires_user_agent_and_a_known_key(): void {
		$api  = $this->api();
		$hits = array();

		$no_ua = $api->handle( 'GET', '/api/settings', array(), array( 'Authorization' => 'Basic mock-guest-key' ), 0.0, $hits );
		$this->assertSame( 403, $no_ua['status'] );

		$this->assertSame( 401, $this->call( $api, '/api/settings', array(), 'wrong-key' )['status'] );
		$this->assertSame( 200, $this->call( $api, '/api/settings' )['status'] );
	}

	public function test_is_read_only(): void {
		$hits = array();
		$res  = $this->api()->handle( 'POST', '/api/scores', array(), array( 'User-Agent' => 'x' ), 0.0, $hits );
		$this->assertSame( 405, $res['status'] );
	}

	public function test_pages_with_paging_header(): void {
		$api   = $this->api();
		$total = count( self::$data->get( 'scores' ) );

		$first = $this->call( $api, '/api/scores', array( 'pageNumber' => '1', 'pageSize' => '1000' ) );
		$last  = $this->call( $api, '/api/scores', array( 'pageNumber' => '2', 'pageSize' => '1000' ) );

		$this->assertCount( 1000, json_decode( $first['body'], true ) );
		$this->assertCount( $total - 1000, json_decode( $last['body'], true ) );
		$this->assertSame( 'Yes', json_decode( $first['headers']['Paging-Headers'], true )['nextPage'] );
		$this->assertSame( 'No', json_decode( $last['headers']['Paging-Headers'], true )['nextPage'] );

		$capped = $this->call( $api, '/api/scores', array( 'pageSize' => '5000' ) );
		$this->assertCount( 1000, json_decode( $capped['body'], true ) );

		$no_header = $this->call( $this->api( array( 'paging_header' => false ) ), '/api/scores' );
		$this->assertArrayNotHasKey( 'Paging-Headers', $no_header['headers'] );
	}

	public function test_paths_are_case_insensitive(): void {
		$this->assertSame( 200, $this->call( $this->api(), '/API/ClubRecords' )['status'] );
		$this->assertSame( 404, $this->call( $this->api(), '/api/nothing' )['status'] );
	}

	public function test_enforces_the_documented_rate_limits(): void {
		$api  = $this->api( array( 'rate_limit' => true ) );
		$hits = array();

		$this->assertSame( 200, $this->call( $api, '/api/rounds', array(), 'mock-guest-key', 0.0, $hits )['status'] );
		$second = $this->call( $api, '/api/rounds', array(), 'mock-guest-key', 0.5, $hits );
		$this->assertSame( 429, $second['status'] );
		$this->assertSame( '1', $second['headers']['Retry-After'] );

		// 20 a minute: requests 2..20 a second apart are fine, the 21st waits.
		for ( $i = 1; $i < 20; $i++ ) {
			$this->assertSame( 200, $this->call( $api, '/api/rounds', array(), 'mock-guest-key', (float) $i, $hits )['status'], "request $i" );
		}
		$blocked = $this->call( $api, '/api/rounds', array(), 'mock-guest-key', 20.0, $hits );
		$this->assertSame( 429, $blocked['status'] );
		$this->assertSame( '40', $blocked['headers']['Retry-After'] );
		$this->assertSame( 200, $this->call( $api, '/api/rounds', array(), 'mock-guest-key', 60.0, $hits )['status'] );

		// Limits are per key.
		$this->assertSame( 200, $this->call( $api, '/api/rounds', array(), 'mock-admin-key', 60.0, $hits )['status'] );
	}

	public function test_roles_uk_only_lists_and_faults(): void {
		$this->assertSame( 403, $this->call( $this->api(), '/api/scores', array(), 'mock-membership-key' )['status'] );
		$this->assertSame( 200, $this->call( $this->api(), '/api/members', array(), 'mock-membership-key' )['status'] );

		$this->assertSame( 200, $this->call( $this->api(), '/api/currenthandicaps' )['status'] );
		$this->assertSame( 403, $this->call( $this->api( array( 'uk' => false ) ), '/api/currenthandicaps' )['status'] );

		$faulty = $this->api( array( 'faults' => MockApi::options_from_env( array( 'GR_MOCK_FAULTS' => 'api/scores=500, /api/rounds=404' ) )['faults'] ) );
		$this->assertSame( 500, $this->call( $faulty, '/api/scores' )['status'] );
		$this->assertSame( 404, $this->call( $faulty, '/api/rounds' )['status'] );
	}

	public function test_options_from_env(): void {
		$defaults = MockApi::options_from_env( array() );
		$this->assertTrue( $defaults['rate_limit'] );
		$this->assertTrue( $defaults['uk'] );

		$off = MockApi::options_from_env(
			array(
				'GR_MOCK_RATE_LIMIT'    => 'off',
				'GR_MOCK_UK'            => '0',
				'GR_MOCK_PAGING_HEADER' => 'false',
			)
		);
		$this->assertFalse( $off['rate_limit'] );
		$this->assertFalse( $off['uk'] );
		$this->assertFalse( $off['paging_header'] );
	}
}
