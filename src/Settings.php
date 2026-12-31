<?php
/**
 * Plugin settings, stored in one option. The API key is kept encrypted.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Api\Client;
use ClubQuiver\Privacy\NamePolicy;
use ClubQuiver\Security\KeyVault;

final class Settings {

	public const OPTION = 'clubquiver_settings';

	public const INTERVALS = array( 2, 4, 6, 12, 24 );

	/** Sync every N hours (interval_hours). */
	public const SCHEDULE_INTERVAL = 'interval';

	/** Sync on chosen weekdays (sync_days) at a chosen time (sync_time, site time zone). */
	public const SCHEDULE_DAYS = 'days';

	/**
	 * @return array{api_key_enc:string, interval_hours:int, schedule:string, sync_days:int[], sync_time:string, name_format:string, junior_format:string, non_consent:string, require_consent:bool}
	 */
	public static function defaults(): array {
		return array(
			'api_key_enc'     => '',
			'interval_hours'  => 4,
			'schedule'        => self::SCHEDULE_INTERVAL,
			'sync_days'       => array( 1 ),
			'sync_time'       => '03:00',
			'name_format'     => NamePolicy::FULL,
			'junior_format'   => NamePolicy::INITIALS,
			'non_consent'     => NamePolicy::ANONYMISE,
			'require_consent' => true,
		);
	}

	/**
	 * @return array{api_key_enc:string, interval_hours:int, schedule:string, sync_days:int[], sync_time:string, name_format:string, junior_format:string, non_consent:string, require_consent:bool}
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * @param array<string,mixed> $values Values to merge in.
	 */
	public static function update( array $values ): void {
		update_option( self::OPTION, array_merge( self::all(), $values ), false );
	}

	public static function vault(): KeyVault {
		$secret = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : '';
		return new KeyVault( '' !== $secret ? $secret : ( defined( 'AUTH_KEY' ) ? AUTH_KEY : 'clubquiver' ) );
	}

	/**
	 * The API key to send: the saved one, unless the clubquiver_api_key
	 * filter supplies another. The demo data add-on uses that filter so the
	 * plugin runs with no key saved.
	 */
	public static function api_key(): string {
		return trim( (string) apply_filters( 'clubquiver_api_key', self::saved_api_key() ) );
	}

	/**
	 * The key saved on the settings page, decrypted ('' if none or unreadable).
	 */
	public static function saved_api_key(): string {
		$enc = self::all()['api_key_enc'];
		return '' === $enc ? '' : self::vault()->decrypt( $enc );
	}

	/**
	 * The API address. Always the live API unless a developer points the
	 * plugin elsewhere, e.g. at the local mock (dev/mock-api), with
	 * define( 'CLUBQUIVER_API_BASE_URL', 'http://127.0.0.1:8787' ) in
	 * wp-config.php or the clubquiver_api_base_url filter.
	 */
	public static function api_base_url(): string {
		$url = defined( 'CLUBQUIVER_API_BASE_URL' ) ? (string) CLUBQUIVER_API_BASE_URL : Client::BASE_URL;
		$url = (string) apply_filters( 'clubquiver_api_base_url', $url );
		return self::is_valid_base_url( $url ) ? rtrim( $url, '/' ) : Client::BASE_URL;
	}

	public static function uses_default_api(): bool {
		return Client::BASE_URL === self::api_base_url();
	}

	/**
	 * An http(s) address with a host and nothing after the path.
	 *
	 * @param string $url Candidate base URL.
	 */
	public static function is_valid_base_url( string $url ): bool {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		return ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && ! isset( $parts['query'] ) && ! isset( $parts['fragment'] );
	}

	/**
	 * True when a key is saved on the settings page (whether or not it can be read).
	 */
	public static function has_api_key(): bool {
		return '' !== self::all()['api_key_enc'];
	}

	/**
	 * True when there is a key to send, saved or supplied by a filter.
	 */
	public static function can_connect(): bool {
		return '' !== self::api_key();
	}

	/**
	 * True when a key is stored but can no longer be decrypted (salts changed).
	 */
	public static function api_key_unreadable(): bool {
		return self::has_api_key() && '' === self::saved_api_key();
	}

	public static function set_api_key( string $key ): void {
		self::update( array( 'api_key_enc' => '' === trim( $key ) ? '' : self::vault()->encrypt( trim( $key ) ) ) );
	}

	public static function name_policy(): NamePolicy {
		$s = self::all();
		return new NamePolicy(
			$s['name_format'],
			$s['junior_format'],
			$s['non_consent'],
			(bool) $s['require_consent'],
			__( 'Club archer', 'clubquiver' )
		);
	}
}
