<?php
/**
 * The API address can only be pointed elsewhere on purpose, and only at a plain http(s) URL.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Api\Client;
use ClubQuiver\Settings;
use PHPUnit\Framework\TestCase;

final class SettingsApiBaseUrlTest extends TestCase {

	protected function tearDown(): void {
		unset( $GLOBALS['clubquiver_test_filters'] );
	}

	private function filter_to( string $url ): void {
		$GLOBALS['clubquiver_test_filters']['clubquiver_api_base_url'] = array(
			function () use ( $url ) {
				return $url;
			},
		);
	}

	public function test_defaults_to_the_live_api(): void {
		$this->assertSame( Client::BASE_URL, Settings::api_base_url() );
		$this->assertTrue( Settings::uses_default_api() );
	}

	public function test_filter_points_at_a_local_mock(): void {
		$this->filter_to( 'http://127.0.0.1:8787/' );

		$this->assertSame( 'http://127.0.0.1:8787', Settings::api_base_url() );
		$this->assertFalse( Settings::uses_default_api() );
	}

	/**
	 * @dataProvider invalid_urls
	 */
	public function test_invalid_addresses_fall_back_to_the_live_api( string $url ): void {
		$this->filter_to( $url );

		$this->assertSame( Client::BASE_URL, Settings::api_base_url() );
	}

	public function invalid_urls(): array {
		return array(
			'empty'       => array( '' ),
			'no scheme'   => array( '127.0.0.1:8787' ),
			'ftp'         => array( 'ftp://example.test' ),
			'credentials' => array( 'http://user:pass@example.test' ),
			'query'       => array( 'http://example.test/?x=1' ),
			'fragment'    => array( 'http://example.test/#x' ),
			'javascript'  => array( 'javascript:alert(1)' ),
		);
	}
}
