<?php
/**
 * Decides how (and whether) an archer's name appears on the public site.
 *
 * Rules, in order:
 *  1. If consent is required and the archer hasn't consented in Golden
 *     Records (or can't be matched to a member), the row is anonymised or hidden.
 *  2. Juniors use the junior format (initials by default).
 *  3. Everyone else uses the adult format.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Privacy;

defined( 'ABSPATH' ) || exit;

final class NamePolicy {

	public const FULL          = 'full';
	public const FIRST_INITIAL = 'first_initial';
	public const INITIALS      = 'initials';

	public const ANONYMISE = 'anonymise';
	public const HIDE      = 'hide';

	/** @var string */
	private $adult_format;

	/** @var string */
	private $junior_format;

	/** @var string */
	private $non_consent;

	/** @var bool */
	private $require_consent;

	/** @var string */
	private $anonymous_label;

	/**
	 * @param string $adult_format    full | first_initial | initials.
	 * @param string $junior_format   full | first_initial | initials.
	 * @param string $non_consent     anonymise | hide.
	 * @param bool   $require_consent Only name archers with consent set in Golden Records.
	 * @param string $anonymous_label Label for anonymised rows.
	 */
	public function __construct(
		string $adult_format = self::FULL,
		string $junior_format = self::INITIALS,
		string $non_consent = self::ANONYMISE,
		bool $require_consent = true,
		string $anonymous_label = 'Club archer'
	) {
		$this->adult_format    = self::valid_format( $adult_format );
		$this->junior_format   = self::valid_format( $junior_format );
		$this->non_consent     = self::HIDE === $non_consent ? self::HIDE : self::ANONYMISE;
		$this->require_consent = $require_consent;
		$this->anonymous_label = $anonymous_label;
	}

	/**
	 * The label shown in place of an archer who hasn't given consent.
	 */
	public function anonymous_label(): string {
		return $this->anonymous_label;
	}

	/**
	 * @param string                                    $name   Name from Golden Records.
	 * @param array{consent?:mixed, junior?:mixed}|null $member Matching member, or null if unknown.
	 * @return string|null Display name, or null if the row must not be shown.
	 */
	public function display( string $name, ?array $member ): ?string {
		$consent = null !== $member && ! empty( $member['consent'] );
		if ( $this->require_consent && ! $consent ) {
			return self::HIDE === $this->non_consent ? null : $this->anonymous_label;
		}

		// An unmatched archer could be a junior, so they get the junior format.
		$junior = null === $member || ! empty( $member['junior'] );
		return self::format( $name, $junior ? $this->junior_format : $this->adult_format );
	}

	/**
	 * @param string $name   Full name.
	 * @param string $format Format constant.
	 */
	public static function format( string $name, string $format ): string {
		$parts = preg_split( '/\s+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $parts ) {
			return '';
		}

		switch ( $format ) {
			case self::INITIALS:
				$initials = '';
				foreach ( $parts as $part ) {
					$initials .= mb_strtoupper( mb_substr( $part, 0, 1 ) );
				}
				return $initials;

			case self::FIRST_INITIAL:
				if ( 1 === count( $parts ) ) {
					return $parts[0];
				}
				return $parts[0] . ' ' . mb_strtoupper( mb_substr( end( $parts ), 0, 1 ) ) . '.';

			default:
				return implode( ' ', $parts );
		}
	}

	/**
	 * Build a name → member lookup from member rows. When two members share a
	 * name, the result is conservative: consent only if all consented, junior
	 * if any is a junior.
	 *
	 * @param array<int, array<string,mixed>> $members Rows with name, consent, junior.
	 * @return array<string, array{consent:bool, junior:bool}>
	 */
	public static function index_by_name( array $members ): array {
		$index = array();
		foreach ( $members as $m ) {
			$key = self::name_key( (string) ( $m['name'] ?? '' ) );
			if ( '' === $key ) {
				continue;
			}
			$consent = ! empty( $m['consent'] );
			$junior  = ! empty( $m['junior'] );
			if ( isset( $index[ $key ] ) ) {
				$consent = $consent && $index[ $key ]['consent'];
				$junior  = $junior || $index[ $key ]['junior'];
			}
			$index[ $key ] = array(
				'consent' => $consent,
				'junior'  => $junior,
			);
		}
		return $index;
	}

	public static function name_key( string $name ): string {
		$parts = preg_split( '/\s+/u', mb_strtolower( trim( $name ) ), -1, PREG_SPLIT_NO_EMPTY );
		return $parts ? implode( ' ', $parts ) : '';
	}

	private static function valid_format( string $format ): string {
		return in_array( $format, array( self::FULL, self::FIRST_INITIAL, self::INITIALS ), true ) ? $format : self::INITIALS;
	}
}
