<?php
/**
 * Error raised by the API layer.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Api;

defined( 'ABSPATH' ) || exit;

class ApiException extends \RuntimeException {

	public const TRANSPORT    = 'transport';
	public const AUTH         = 'auth';          // 401: key missing, wrong or revoked.
	public const FORBIDDEN    = 'forbidden';     // 403: the key's role can't read this resource.
	public const NOT_FOUND    = 'not_found';     // 404.
	public const RATE_LIMITED = 'rate_limited';  // 429, or our own limiter refused to wait.
	public const SERVER       = 'server';        // 5xx.
	public const INVALID      = 'invalid';       // Unparseable or unexpected response.
	public const HTTP         = 'http';          // Any other non-2xx status.

	/** @var string */
	private $kind;

	/** @var int Seconds the caller should wait before retrying (rate limits only). */
	private $retry_after;

	public function __construct( string $message, int $status, string $kind, int $retry_after = 0 ) {
		parent::__construct( $message, $status );
		$this->kind        = $kind;
		$this->retry_after = $retry_after;
	}

	public function kind(): string {
		return $this->kind;
	}

	public function status(): int {
		return (int) $this->getCode();
	}

	public function retry_after(): int {
		return $this->retry_after;
	}

	/**
	 * Map an HTTP status code to an exception kind.
	 *
	 * @param int $status HTTP status.
	 */
	public static function kind_for_status( int $status ): string {
		if ( 401 === $status ) {
			return self::AUTH;
		}
		if ( 403 === $status ) {
			return self::FORBIDDEN;
		}
		if ( 404 === $status ) {
			return self::NOT_FOUND;
		}
		if ( 429 === $status ) {
			return self::RATE_LIMITED;
		}
		if ( $status >= 500 ) {
			return self::SERVER;
		}
		return self::HTTP;
	}
}
