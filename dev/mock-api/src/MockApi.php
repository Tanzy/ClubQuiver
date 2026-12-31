<?php
/**
 * A local stand-in for the Golden Records Online API (read-only).
 *
 * It answers the same GET paths as https://api2.archery-records.net with
 * synthetic data from Dataset, and imitates the behaviour the plugin has to
 * cope with: API-key auth, roles, the User-Agent requirement, paging, the
 * 1/s, 20/min, 200/h rate limits, UK-only lists and injected faults.
 *
 * Where the real API's behaviour isn't documented (the paging header's name
 * and format, the status code for rate limiting, which lists each role can
 * read) this mock makes a guess. Those guesses are listed in
 * dev/mock-api/README.md. Passing tests here don't prove the real API agrees.
 *
 * This class has no I/O: handle() takes a request and returns a response, so
 * tests can call it directly and server.php only adapts it to HTTP.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\MockApi;

// Inside WordPress (the demo add-on) or on the command line (tests, php -S) only.
if ( ! defined( 'ABSPATH' ) && 'cli' !== PHP_SAPI && 'cli-server' !== PHP_SAPI ) {
	exit;
}

final class MockApi {

	public const MAX_PAGE_SIZE = 1000;

	/** API keys accepted by the mock, and the role each one has. */
	public const KEYS = array(
		'mock-admin-key'      => 'admin',
		'mock-guest-key'      => 'guest',
		'mock-records-key'    => 'records',
		'mock-membership-key' => 'membership',
	);

	/** Rate-limit windows: seconds => requests allowed (as documented). */
	public const LIMITS = array(
		1    => 1,
		60   => 20,
		3600 => 200,
	);

	/**
	 * GET paths => dataset name, whether the list is paged, and the access group.
	 * Paths are matched case-insensitively, as on the real API.
	 */
	private const ROUTES = array(
		'api/settings'               => array( 'settings', false, 'any' ),
		'api/types'                  => array( 'types', true, 'any' ),
		'api/classes'                => array( 'classes', true, 'any' ),
		'api/age-groups'             => array( 'age_groups', true, 'any' ),
		'api/rounds'                 => array( 'rounds', true, 'any' ),
		'api/seasons'                => array( 'seasons', true, 'any' ),
		'api/lookups/rounds'         => array( 'lookup:rounds:round', false, 'any' ),
		'api/lookups/classes'        => array( 'lookup:classes:bow_class', false, 'any' ),
		'api/lookups/age_groups'     => array( 'lookup:age_groups:age_group', false, 'any' ),
		'api/bows'                   => array( 'strings:bows', false, 'any' ),
		'api/arrows'                 => array( 'strings:arrows', false, 'any' ),
		'api/distances'              => array( 'strings:distances', false, 'any' ),
		'api/faces'                  => array( 'strings:faces', false, 'any' ),
		'api/members'                => array( 'members', true, 'members' ),
		'api/scores'                 => array( 'scores', true, 'scores' ),
		'api/scoresheets'            => array( 'scoresheets', false, 'scores' ),
		'api/clubrecords'            => array( 'club_records', true, 'scores' ),
		'api/personalbests'          => array( 'personal_bests', true, 'scores' ),
		'api/achievements'           => array( 'achievements', true, 'scores' ),
		'api/achievementslist'       => array( 'achievements_list', true, 'any' ),
		'api/handicaps'              => array( 'handicaps', true, 'uk' ),
		'api/currenthandicaps'       => array( 'current_handicaps', true, 'uk' ),
		'api/classifications'        => array( 'classifications', true, 'uk' ),
		'api/currentclassifications' => array( 'current_classifications', true, 'uk' ),
	);

	/** Which access groups each role can read. */
	private const ROLE_ACCESS = array(
		'admin'      => array( 'any', 'members', 'scores', 'uk' ),
		'guest'      => array( 'any', 'members', 'scores', 'uk' ),
		'records'    => array( 'any', 'members', 'scores', 'uk' ),
		'membership' => array( 'any', 'members' ),
	);

	/** @var Dataset */
	private $data;

	/** @var array<string, mixed> */
	private $options;

	/**
	 * @param Dataset              $data    Club data.
	 * @param array<string, mixed> $options rate_limit (bool), uk (bool), paging_header (bool),
	 *                                      faults (array<string,int> path => HTTP status).
	 */
	public function __construct( Dataset $data, array $options = array() ) {
		$this->data    = $data;
		$this->options = array_merge(
			array(
				'rate_limit'    => true,
				'uk'            => true,
				'paging_header' => true,
				'faults'        => array(),
			),
			$options
		);
	}

	/**
	 * Read options from environment variables (used by server.php).
	 *
	 * @param array<string, string|false> $env Usually getenv().
	 * @return array<string, mixed>
	 */
	public static function options_from_env( array $env ): array {
		$flag = function ( string $name, bool $fallback ) use ( $env ): bool {
			if ( ! isset( $env[ $name ] ) || false === $env[ $name ] || '' === $env[ $name ] ) {
				return $fallback;
			}
			return ! in_array( strtolower( (string) $env[ $name ] ), array( '0', 'off', 'false', 'no' ), true );
		};

		$faults = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) ( $env['GR_MOCK_FAULTS'] ?? '' ) ) ) ) as $pair ) {
			$parts = array_map( 'trim', explode( '=', $pair, 2 ) );
			if ( 2 === count( $parts ) && ctype_digit( $parts[1] ) ) {
				$faults[ self::normalise_path( $parts[0] ) ] = (int) $parts[1];
			}
		}

		return array(
			'rate_limit'    => $flag( 'GR_MOCK_RATE_LIMIT', true ),
			'uk'            => $flag( 'GR_MOCK_UK', true ),
			'paging_header' => $flag( 'GR_MOCK_PAGING_HEADER', true ),
			'faults'        => $faults,
		);
	}

	/**
	 * Answer one request.
	 *
	 * @param string                $method  HTTP method.
	 * @param string                $path    Request path, e.g. "/api/scores".
	 * @param array<string, string> $query   Query parameters.
	 * @param array<string, string> $headers Request headers (any case).
	 * @param float                 $now     Current time (seconds).
	 * @param array<string, float[]> $hits   Rate-limit state: key => request times. Updated in place.
	 * @return array{status:int, headers:array<string,string>, body:string, role:string}
	 */
	public function handle( string $method, string $path, array $query, array $headers, float $now, array &$hits ): array {
		$headers = array_change_key_case( $headers, CASE_LOWER );
		$path    = self::normalise_path( $path );

		if ( '' === $path ) {
			return $this->json( 200, $this->index() );
		}

		if ( 'GET' !== strtoupper( $method ) ) {
			return $this->json( 405, array( 'Message' => 'This mock is read-only: only GET is supported.' ), array( 'Allow' => 'GET' ) );
		}

		// Bot protection: requests without a User-Agent are refused.
		if ( '' === trim( $headers['user-agent'] ?? '' ) ) {
			return array(
				'status'  => 403,
				'headers' => array( 'Content-Type' => 'text/html; charset=utf-8' ),
				'body'    => '<html><body><h1>Access denied</h1><p>Mock bot protection: send a User-Agent header that identifies your application.</p></body></html>',
				'role'    => '',
			);
		}

		$key = '';
		if ( preg_match( '/^\s*Basic\s+(\S+)\s*$/i', $headers['authorization'] ?? '', $m ) ) {
			$key = $m[1];
		}
		if ( ! isset( self::KEYS[ $key ] ) ) {
			return $this->json( 401, array( 'Message' => 'Authorization has been denied for this request.' ), array( 'WWW-Authenticate' => 'Basic realm="Golden Records mock"' ) );
		}
		$role = self::KEYS[ $key ];

		if ( $this->options['rate_limit'] ) {
			$retry = $this->rate_limit( $key, $now, $hits );
			if ( $retry > 0 ) {
				return $this->json( 429, array( 'Message' => sprintf( 'API calls quota exceeded! Retry in %d second(s).', $retry ) ), array( 'Retry-After' => (string) $retry ), $role );
			}
		}

		$lookup = array_change_key_case( self::ROUTES, CASE_LOWER );
		if ( ! isset( $lookup[ strtolower( $path ) ] ) ) {
			return $this->json( 404, array( 'Message' => 'No HTTP resource was found that matches the request URI.' ), array(), $role );
		}
		list( $source, $paged, $group ) = $lookup[ strtolower( $path ) ];

		$fault = $this->options['faults'][ strtolower( $path ) ] ?? 0;
		if ( $fault ) {
			return $this->json( $fault, array( 'Message' => 'Injected fault (GR_MOCK_FAULTS).' ), array(), $role );
		}

		if ( 'uk' === $group && ! $this->options['uk'] ) {
			return $this->json( 403, array( 'Message' => 'Handicaps and classifications are only available to UK clubs.' ), array(), $role );
		}
		if ( ! in_array( $group, self::ROLE_ACCESS[ $role ], true ) ) {
			return $this->json( 403, array( 'Message' => 'Your role does not allow access to this resource.' ), array(), $role );
		}

		if ( 'settings' === $source ) {
			return $this->json( 200, $this->settings( $role ), array(), $role );
		}

		$rows = $this->rows( $source, $query );
		if ( ! $paged ) {
			return $this->json( 200, $rows, array(), $role );
		}

		$size  = isset( $query['pageSize'] ) && ctype_digit( (string) $query['pageSize'] ) ? (int) $query['pageSize'] : self::MAX_PAGE_SIZE;
		$size  = max( 1, min( self::MAX_PAGE_SIZE, $size ) );
		$page  = isset( $query['pageNumber'] ) && ctype_digit( (string) $query['pageNumber'] ) ? max( 1, (int) $query['pageNumber'] ) : 1;
		$total = count( $rows );
		$pages = (int) ceil( $total / $size );
		$extra = array();
		if ( $this->options['paging_header'] ) {
			$extra['Paging-Headers'] = (string) json_encode(
				array(
					'totalCount'   => $total,
					'pageSize'     => $size,
					'currentPage'  => $page,
					'totalPages'   => $pages,
					'previousPage' => $page > 1 ? 'Yes' : 'No',
					'nextPage'     => $page < $pages ? 'Yes' : 'No',
				)
			);
		}

		return $this->json( 200, array_slice( $rows, ( $page - 1 ) * $size, $size ), $extra, $role );
	}

	/**
	 * @param array<string, string> $query Query parameters.
	 * @return array<int, mixed>
	 */
	private function rows( string $source, array $query ): array {
		if ( 0 === strpos( $source, 'lookup:' ) ) {
			list( , $set, $field ) = explode( ':', $source );
			return array_values( array_unique( array_column( $this->data->get( $set ), $field ) ) );
		}
		if ( 0 === strpos( $source, 'strings:' ) ) {
			$lists = array(
				'bows'      => array( 'MOCK Riser A', 'MOCK Riser B', 'MOCK Longbow' ),
				'arrows'    => array( 'MOCK Carbon 600', 'MOCK Alloy 1916' ),
				'distances' => array( '100yd', '90m', '80yd', '70m', '60yd', '50m', '50yd', '30m', '20yd', '18m' ),
				'faces'     => array( '122cm', '80cm', '60cm', '40cm', '40cm triple' ),
			);
			return $lists[ substr( $source, 8 ) ];
		}

		$rows = $this->data->get( $source );

		// Optional filters on a few endpoints.
		if ( 'scoresheets' === $source ) {
			$id   = (string) ( $query['record_id'] ?? '' );
			$rows = array_values(
				array_filter(
					$rows,
					function ( $r ) use ( $id ) {
						return $r['record_id'] === $id;
					}
				)
			);
		}
		if ( 'achievements' === $source && isset( $query['filter_id'] ) && '' !== $query['filter_id'] ) {
			$id   = (string) $query['filter_id'];
			$rows = array_values(
				array_filter(
					$rows,
					function ( $r ) use ( $id ) {
						return $r['member_id'] === $id || $r['achievement_id'] === $id;
					}
				)
			);
		}
		return $rows;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function settings( string $role ): array {
		return array(
			'club_name'                               => 'Mockingbird Bowmen (mock data)',
			'user_name'                               => 'Mock ' . ucfirst( $role ) . ' User',
			'apply_age_limits'                        => true,
			'club_competitions_qualifies_for_records' => true,
			'editing_allowed'                         => 'guest' !== $role,
			'exclude_2020_outdoor_season'             => false,
			'maintain_separate_club_records'          => false,
			'practice_qualifies_for_records'          => false,
			'score_xs'                                => true,
			'scores_must_be_approved'                 => true,
			'scoresheet_required'                     => false,
			'season_name_style'                       => 'Year',
			'strict_rules'                            => false,
			'submission_allowed'                      => 'guest' !== $role,
			'use_age_groups_for_clubrecords'          => true,
			'user_1_alias'                            => '',
			'user_2_alias'                            => '',
		);
	}

	/**
	 * Count this request against every window; return seconds to wait if a window is full.
	 *
	 * @param array<string, float[]> $hits State, updated in place. Refused requests aren't counted.
	 */
	private function rate_limit( string $key, float $now, array &$hits ): int {
		$mine = array_values(
			array_filter(
				$hits[ $key ] ?? array(),
				function ( $t ) use ( $now ) {
					return $t > $now - max( array_keys( self::LIMITS ) );
				}
			)
		);
		sort( $mine );

		$wait = 0.0;
		foreach ( self::LIMITS as $window => $limit ) {
			$inside = array_values(
				array_filter(
					$mine,
					function ( $t ) use ( $now, $window ) {
						return $t > $now - $window;
					}
				)
			);
			if ( count( $inside ) >= $limit ) {
				// The window frees up when its oldest counted request leaves it.
				$wait = max( $wait, $inside[ count( $inside ) - $limit ] + $window - $now );
			}
		}

		if ( $wait > 0 ) {
			$hits[ $key ] = $mine;
			return max( 1, (int) ceil( $wait ) );
		}

		$mine[]       = $now;
		$hits[ $key ] = $mine;
		return 0;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function index(): array {
		return array(
			'name'      => 'Golden Records Online mock API (synthetic data, read-only)',
			'auth'      => 'Send "Authorization: Basic <key>" and any non-empty User-Agent.',
			'keys'      => self::KEYS,
			'endpoints' => array_map(
				function ( $p ) {
					return '/' . $p;
				},
				array_keys( self::ROUTES )
			),
			'options'   => $this->options,
		);
	}

	/**
	 * @param mixed                 $data    Body to encode.
	 * @param array<string, string> $headers Extra headers.
	 * @return array{status:int, headers:array<string,string>, body:string, role:string}
	 */
	private function json( int $status, $data, array $headers = array(), string $role = '' ): array {
		return array(
			'status'  => $status,
			'headers' => array_merge( array( 'Content-Type' => 'application/json; charset=utf-8' ), $headers ),
			'body'    => (string) json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'role'    => $role,
		);
	}

	private static function normalise_path( string $path ): string {
		$path = (string) parse_url( $path, PHP_URL_PATH );
		return strtolower( trim( $path, '/' ) );
	}
}
