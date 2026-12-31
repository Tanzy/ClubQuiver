<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Api {

	/**
	 * Stand-ins for the WordPress HTTP functions, resolved in this namespace
	 * before the global ones. They record the request arguments.
	 */
	function wp_remote_get( $url, $args ) {
		\ClubQuiver\Tests\Unit\WpHttpTransportTest::$calls[] = array( $url, $args );
		return array(
			'headers'  => array( 'X-Test' => 'yes' ),
			'body'     => '[]',
			'response' => array( 'code' => 200 ),
		);
	}

	function is_wp_error( $thing ) {
		return false;
	}

	function wp_remote_retrieve_headers( $response ) {
		return $response['headers'];
	}

	function wp_remote_retrieve_response_code( $response ) {
		return $response['response']['code'];
	}

	function wp_remote_retrieve_body( $response ) {
		return $response['body'];
	}
}

namespace ClubQuiver\Tests\Unit {

	use ClubQuiver\Api\WpHttpTransport;
	use PHPUnit\Framework\TestCase;

	final class WpHttpTransportTest extends TestCase {

		/** @var array<int, array{0: string, 1: array<string, mixed>}> */
		public static $calls = array();

		public function test_redirects_are_not_followed_so_the_key_stays_with_the_api(): void {
			self::$calls = array();

			$response = ( new WpHttpTransport() )->get(
				'https://api.example/api/settings',
				array(
					'Authorization' => 'Basic secret',
					'User-Agent'    => 'ClubQuiver/test',
				),
				30
			);

			$this->assertCount( 1, self::$calls );
			$this->assertSame( 0, self::$calls[0][1]['redirection'] );
			$this->assertSame( 'ClubQuiver/test', self::$calls[0][1]['user-agent'] );
			$this->assertSame( 200, $response['status'] );
			$this->assertSame( array( 'x-test' => 'yes' ), $response['headers'] );
		}
	}
}
