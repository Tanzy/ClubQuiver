<?php
/**
 * Read-only client for the Golden Records Online API (https://api2.archery-records.net/help).
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Api;

defined( 'ABSPATH' ) || exit;

final class Client {

	public const BASE_URL      = 'https://api2.archery-records.net';
	public const MAX_PAGE_SIZE = 1000;

	/** @var HttpTransport */
	private $http;

	/** @var RateLimiter */
	private $limiter;

	/** @var string */
	private $api_key;

	/** @var string */
	private $user_agent;

	/** @var string */
	private $base_url;

	/** @var int */
	private $page_size;

	/** @var float Longest we will block waiting for a rate-limit slot. */
	private $max_wait = 5.0;

	/**
	 * @param HttpTransport $http       Transport.
	 * @param RateLimiter   $limiter    Shared rate limiter.
	 * @param string        $api_key    Key from https://archery-records.net/account.
	 * @param string        $user_agent Required by the API; identifies the site.
	 * @param string        $base_url   API root.
	 * @param int           $page_size  Records per page (max 1000).
	 */
	public function __construct(
		HttpTransport $http,
		RateLimiter $limiter,
		string $api_key,
		string $user_agent,
		string $base_url = self::BASE_URL,
		int $page_size = self::MAX_PAGE_SIZE
	) {
		$this->http       = $http;
		$this->limiter    = $limiter;
		$this->api_key    = trim( $api_key );
		$this->user_agent = $user_agent;
		$this->base_url   = rtrim( $base_url, '/' );
		$this->page_size  = max( 1, min( self::MAX_PAGE_SIZE, $page_size ) );
	}

	/**
	 * Set how long a single call may block waiting for a rate-limit slot.
	 *
	 * @param float $seconds Seconds.
	 */
	public function set_max_wait( float $seconds ): void {
		$this->max_wait = max( 0.0, $seconds );
	}

	public function page_size(): int {
		return $this->page_size;
	}

	/**
	 * GET an endpoint and decode its JSON body.
	 *
	 * @param string               $path  Path such as "api/settings".
	 * @param array<string,scalar> $query Query parameters.
	 * @return array{data: mixed, headers: array<string,string>}
	 * @throws ApiException On any failure.
	 */
	public function get( string $path, array $query = array() ): array {
		if ( '' === $this->api_key ) {
			throw new ApiException( esc_html( 'No API key is configured.' ), 0, esc_html( ApiException::AUTH ) );
		}

		if ( ! $this->limiter->acquire( $this->max_wait ) ) {
			$retry = (int) ceil( $this->limiter->wait_time() );
			throw new ApiException( esc_html( 'Waiting for the API rate limit.' ), 0, esc_html( ApiException::RATE_LIMITED ), (int) $retry );
		}

		$url = $this->base_url . '/' . ltrim( $path, '/' );
		if ( $query ) {
			$url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		$response = $this->http->get(
			$url,
			array(
				'Authorization' => 'Basic ' . $this->api_key,
				'Accept'        => 'application/json',
				'User-Agent'    => $this->user_agent,
			),
			30
		);

		$status = $response['status'];
		if ( $status < 200 || $status >= 300 ) {
			$kind  = ApiException::kind_for_status( $status );
			$retry = 0;
			if ( ApiException::RATE_LIMITED === $kind ) {
				$retry = isset( $response['headers']['retry-after'] ) ? max( 1, (int) $response['headers']['retry-after'] ) : 60;
				$this->limiter->block_for( $retry );
			}
			throw new ApiException(
				esc_html( sprintf( 'GET %s returned HTTP %d.', $path, $status ) ),
				(int) $status,
				esc_html( $kind ),
				(int) $retry
			);
		}

		$body = trim( $response['body'] );
		$data = '' === $body ? array() : json_decode( $body, true );
		if ( null === $data && 'null' !== $body ) {
			throw new ApiException( esc_html( sprintf( 'GET %s did not return JSON.', $path ) ), (int) $status, esc_html( ApiException::INVALID ) );
		}

		return array(
			'data'    => $data,
			'headers' => $response['headers'],
		);
	}

	/**
	 * Fetch one page of a paged list endpoint.
	 *
	 * @param string               $path  Endpoint path.
	 * @param int                  $page  1-based page number.
	 * @param array<string,scalar> $query Extra query parameters.
	 * @return array{rows: array<int, array<string, mixed>>, has_more: bool}
	 * @throws ApiException On any failure.
	 */
	public function get_page( string $path, int $page, array $query = array() ): array {
		$result = $this->get(
			$path,
			array_merge(
				$query,
				array(
					'pageNumber' => max( 1, $page ),
					'pageSize'   => $this->page_size,
				)
			)
		);

		$rows = self::rows( $result['data'] );

		return array(
			'rows'     => $rows,
			'has_more' => self::has_more( $result['headers'], $page, count( $rows ), $this->page_size ),
		);
	}

	/**
	 * Normalise a response body into a list of records.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array<int, array<string, mixed>>
	 * @throws ApiException If the body isn't a record or list of records.
	 */
	public static function rows( $data ): array {
		if ( ! is_array( $data ) ) {
			throw new ApiException( esc_html( 'Expected a JSON array of records.' ), 200, esc_html( ApiException::INVALID ) );
		}
		if ( array() === $data ) {
			return array();
		}
		// A single object (e.g. api/settings) becomes a one-row list.
		if ( array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) {
			return array( $data );
		}
		return array_values( array_filter( $data, 'is_array' ) );
	}

	/**
	 * Decide whether another page follows.
	 *
	 * The docs say "a header in the response will provide information of the
	 * total records volume and number of pages" without naming it. Earlier
	 * clients read a JSON header called "Paging-Headers" with a "nextPage"
	 * value of "Yes"/"No". We accept that, fall back to totalPages, and
	 * finally to "a full page probably means there is more".
	 *
	 * @param array<string,string> $headers   Lower-cased response headers.
	 * @param int                  $page      Page just fetched.
	 * @param int                  $row_count Rows on that page.
	 * @param int                  $page_size Requested page size.
	 */
	public static function has_more( array $headers, int $page, int $row_count, int $page_size ): bool {
		if ( 0 === $row_count ) {
			return false;
		}

		foreach ( array( 'paging-headers', 'x-pagination', 'x-paging-headers' ) as $name ) {
			if ( empty( $headers[ $name ] ) ) {
				continue;
			}
			$meta = json_decode( $headers[ $name ], true );
			if ( ! is_array( $meta ) ) {
				continue;
			}
			$meta = array_change_key_case( $meta, CASE_LOWER );
			if ( isset( $meta['nextpage'] ) ) {
				$next = $meta['nextpage'];
				return true === $next || in_array( strtolower( (string) $next ), array( 'yes', 'true', '1' ), true );
			}
			if ( isset( $meta['totalpages'] ) ) {
				return $page < (int) $meta['totalpages'];
			}
		}

		return $row_count >= $page_size;
	}
}
