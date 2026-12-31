<?php
/**
 * Maps Golden Records API records to rows in the plugin's tables.
 *
 * Every mapper builds its row from an explicit list of fields. Anything not
 * listed is dropped before it reaches the database. This matters most for
 * members, whose API records include address, date of birth, email, phone,
 * emergency contact and notes: none of that is ever stored.
 *
 * Field names come from the API's Swagger spec (Golden Records API v2).
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Sync;

defined( 'ABSPATH' ) || exit;

final class Mapper {

	/**
	 * Member: identity, category and consent only.
	 *
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function member( array $r ): ?array {
		$id = self::str( $r, 'member_id' );
		if ( '' === $id ) {
			return null;
		}
		return array(
			'member_id'    => $id,
			'name'         => self::str( $r, 'name' ),
			'age_group_id' => self::str( $r, 'age_group_id' ),
			'age_group'    => self::str( $r, 'age_group' ),
			'class_id'     => self::str( $r, 'class_id' ),
			'bow_class'    => self::str( $r, 'bow_class' ),
			'junior'       => self::flag( $r, 'junior' ),
			'consent'      => self::flag( $r, 'consent' ),
			'archived'     => self::flag( $r, 'member_archived' ),
		);
	}

	/**
	 * Score record. Free-text notes and scoresheet URLs are dropped.
	 *
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function score( array $r ): ?array {
		$id = self::str( $r, 'record_id' );
		if ( '' === $id ) {
			return null;
		}

		$distances = array();
		$raw       = self::get( $r, 'distances' );
		if ( is_array( $raw ) ) {
			foreach ( $raw as $d ) {
				if ( ! is_array( $d ) ) {
					continue;
				}
				$distances[] = array(
					'distance' => self::str( $d, 'distance' ),
					'face'     => self::str( $d, 'face' ),
					'score'    => self::int( $d, 'score' ),
					'hits'     => self::int( $d, 'hits' ),
					'golds'    => self::int( $d, 'golds' ),
					'xs'       => self::int( $d, 'Xs' ),
				);
			}
		}

		$sheets = self::get( $r, 'scoresheets' );

		return array(
			'record_id'        => $id,
			'member_id'        => self::str( $r, 'member_id' ),
			'name'             => self::str( $r, 'name' ),
			'round_id'         => self::str( $r, 'round_id' ),
			'round_name'       => self::str( $r, 'round' ),
			'class_id'         => self::str( $r, 'class_id' ),
			'bow_class'        => self::str( $r, 'bow_class' ),
			'age_group_id'     => self::str( $r, 'age_group_id' ),
			'age_group'        => self::str( $r, 'age_group' ),
			'season_id'        => self::str( $r, 'season_id' ),
			'season'           => self::str( $r, 'season' ),
			'type_id'          => self::str( $r, 'type_id' ),
			'date_shot'        => self::date( $r, 'date_shot' ),
			'score'            => self::int( $r, 'score' ),
			'hits'             => self::int( $r, 'hits' ),
			'golds'            => self::int( $r, 'golds' ),
			'xs'               => self::int( $r, 'Xs' ),
			'handicap'         => self::nullable_int( $r, 'handicap' ),
			'classification'   => self::str( $r, 'classification' ),
			'qualifying'       => self::flag( $r, 'qualifying' ),
			'record_status'    => self::flag( $r, 'record_status' ),
			'status'           => self::str( $r, 'status' ),
			'location'         => self::str( $r, 'location' ),
			'user_1'           => self::str( $r, 'user_1' ),
			'user_2'           => self::str( $r, 'user_2' ),
			'distances'        => self::json( $distances ),
			'scoresheet_count' => is_array( $sheets ) ? count( $sheets ) : 0,
		);
	}

	/**
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function club_record( array $r ): ?array {
		$id = self::str( $r, 'record_id' );
		if ( '' === $id ) {
			return null;
		}
		return array(
			'record_id'    => $id,
			'member_id'    => self::str( $r, 'member_id' ),
			'name'         => self::str( $r, 'name' ),
			'round_id'     => self::str( $r, 'round_id' ),
			'round_name'   => self::str( $r, 'round' ),
			'class_id'     => self::str( $r, 'class_id' ),
			'bow_class'    => self::str( $r, 'bow_class' ),
			'age_group_id' => self::str( $r, 'age_group_id' ),
			'age_group'    => self::str( $r, 'age_group' ),
			'type_id'      => self::str( $r, 'type_id' ),
			'date_shot'    => self::date( $r, 'date_shot' ),
			'score'        => self::int( $r, 'score' ),
			'hits'         => self::int( $r, 'hits' ),
			'golds'        => self::int( $r, 'golds' ),
			'tens'         => self::int( $r, 'tens' ),
			'status'       => self::str( $r, 'status' ),
			'location'     => self::str( $r, 'location' ),
		);
	}

	/**
	 * Ranked personal best. The API gives no id or member_id for these, so
	 * the key is derived from the archer and category.
	 *
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function personal_best( array $r ): ?array {
		$name  = self::str( $r, 'name' );
		$round = self::str( $r, 'round' );
		if ( '' === $name || '' === $round ) {
			return null;
		}
		$bow_class = self::str( $r, 'bow_class' );
		$age_group = self::str( $r, 'age_group' );
		$type      = self::str( $r, 'type' );

		return array(
			'pb_key'         => md5( strtolower( implode( '|', array( $name, $round, $bow_class, $age_group, $type ) ) ) ),
			'name'           => $name,
			'round_name'     => $round,
			'bow_class'      => $bow_class,
			'age_group'      => $age_group,
			'type'           => $type,
			'rank_pos'       => self::int( $r, 'rank' ),
			'rank_change'    => self::str( $r, 'rank_change' ),
			'change_in_rank' => self::str( $r, 'change_in_rank' ),
			'date_shot'      => self::date( $r, 'date_shot' ),
			'score'          => self::int( $r, 'score' ),
			'hits'           => self::int( $r, 'hits' ),
			'golds'          => self::int( $r, 'golds' ),
			'tens_xs'        => self::int( $r, 'tens_xs' ),
			'status'         => self::str( $r, 'status' ),
		);
	}

	/**
	 * Current handicap (UK only).
	 *
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function handicap( array $r ): ?array {
		$id = self::str( $r, 'handicap_id' );
		if ( '' === $id ) {
			return null;
		}
		return array(
			'handicap_id' => $id,
			'member_id'   => self::str( $r, 'member_id' ),
			'name'        => self::str( $r, 'name' ),
			'class_id'    => self::str( $r, 'class_id' ),
			'bow_class'   => self::str( $r, 'bow_class' ),
			'type'        => self::str( $r, 'type' ),
			'season_id'   => self::str( $r, 'season_id' ),
			'handicap'    => self::nullable_int( $r, 'handicap' ),
			'achieved'    => self::date( $r, 'achieved' ),
		);
	}

	/**
	 * Current classification (UK only).
	 *
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function classification( array $r ): ?array {
		$id = self::str( $r, 'classification_id' );
		if ( '' === $id ) {
			return null;
		}
		return array(
			'classification_id' => $id,
			'member_id'         => self::str( $r, 'member_id' ),
			'name'              => self::str( $r, 'name' ),
			'class_id'          => self::str( $r, 'class_id' ),
			'bow_class'         => self::str( $r, 'bow_class' ),
			'age_group_id'      => self::str( $r, 'age_group_id' ),
			'age_group'         => self::str( $r, 'age_group' ),
			'season_id'         => self::str( $r, 'season_id' ),
			'season'            => self::str( $r, 'season' ),
			'type'              => self::str( $r, 'type' ),
			'classification'    => self::str( $r, 'classification' ),
			'achieved'          => self::date( $r, 'achieved' ),
		);
	}

	/**
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>|null
	 */
	public static function achievement( array $r ): ?array {
		$id = self::str( $r, 'achievement_id' );
		if ( '' === $id ) {
			return null;
		}
		return array(
			'achievement_id' => $id,
			'member_id'      => self::str( $r, 'member_id' ),
			'name'           => self::str( $r, 'name' ),
			'achievement'    => self::str( $r, 'achievement' ),
			'round_id'       => self::str( $r, 'round_id' ),
			'round_name'     => self::str( $r, 'round' ),
			'class_id'       => self::str( $r, 'class_id' ),
			'bow_class'      => self::str( $r, 'bow_class' ),
			'age_group_id'   => self::str( $r, 'age_group_id' ),
			'age_group'      => self::str( $r, 'age_group' ),
			'location'       => self::str( $r, 'location' ),
			'achieved'       => self::date( $r, 'achieved' ),
		);
	}

	/**
	 * Builds a mapper for a lookup list (rounds, bow classes, age groups,
	 * seasons, archery types) stored in the shared reference table.
	 *
	 * @param string   $resource_slug  Reference resource name.
	 * @param string   $id_field  Id field in the API record.
	 * @param string   $label     Label field in the API record.
	 * @param string[] $extra     Additional fields kept in the JSON "extra" column.
	 * @return callable(array<string,mixed>): (array<string,mixed>|null)
	 */
	public static function reference( string $resource_slug, string $id_field, string $label, array $extra = array() ): callable {
		return static function ( array $r ) use ( $resource_slug, $id_field, $label, $extra ): ?array {
			$id = self::str( $r, $id_field );
			if ( '' === $id ) {
				return null;
			}
			$kept = array();
			foreach ( $extra as $field ) {
				$kept[ $field ] = self::get( $r, $field );
			}
			$archived = false;
			foreach ( $r as $k => $v ) {
				if ( '_archived' === substr( strtolower( (string) $k ), -9 ) && $v ) {
					$archived = true;
				}
			}
			return array(
				'ref_key'  => $resource_slug . ':' . $id,
				'resource' => $resource_slug,
				'ref_id'   => $id,
				'label'    => self::str( $r, $label ),
				'archived' => $archived ? 1 : 0,
				'extra'    => self::json( $kept ),
			);
		};
	}

	/**
	 * Club settings: only what the plugin displays or needs.
	 *
	 * @param array<string,mixed> $r API record.
	 * @return array<string,mixed>
	 */
	public static function club_settings( array $r ): array {
		return array(
			'club_name'    => self::str( $r, 'club_name' ),
			'user_name'    => self::str( $r, 'user_name' ),
			'score_xs'     => (bool) self::flag( $r, 'score_xs' ),
			'user_1_alias' => self::str( $r, 'user_1_alias' ),
			'user_2_alias' => self::str( $r, 'user_2_alias' ),
		);
	}

	/* ---------------------------------------------------------------- */

	/**
	 * Case-insensitive field lookup (the API isn't consistent: "Xs", "xs").
	 *
	 * @param array<string,mixed> $r     Record.
	 * @param string              $field Field.
	 * @return mixed
	 */
	public static function get( array $r, string $field ) {
		if ( array_key_exists( $field, $r ) ) {
			return $r[ $field ];
		}
		$lower = strtolower( $field );
		foreach ( $r as $k => $v ) {
			if ( strtolower( (string) $k ) === $lower ) {
				return $v;
			}
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $r     Record.
	 * @param string              $field Field.
	 */
	private static function str( array $r, string $field ): string {
		$v = self::get( $r, $field );
		return is_scalar( $v ) ? trim( (string) $v ) : '';
	}

	/**
	 * @param array<string,mixed> $r     Record.
	 * @param string              $field Field.
	 */
	private static function int( array $r, string $field ): int {
		$v = self::get( $r, $field );
		return is_numeric( $v ) ? (int) $v : 0;
	}

	/**
	 * @param array<string,mixed> $r     Record.
	 * @param string              $field Field.
	 */
	private static function nullable_int( array $r, string $field ): ?int {
		$v = self::get( $r, $field );
		return is_numeric( $v ) ? (int) $v : null;
	}

	/**
	 * @param array<string,mixed> $r     Record.
	 * @param string              $field Field.
	 */
	private static function flag( array $r, string $field ): int {
		$v = self::get( $r, $field );
		if ( is_string( $v ) ) {
			return in_array( strtolower( $v ), array( '1', 'true', 'yes' ), true ) ? 1 : 0;
		}
		return $v ? 1 : 0;
	}

	/**
	 * JSON-encode a value, falling back to an empty list.
	 *
	 * @param mixed $value Value.
	 */
	private static function json( $value ): string {
		$json = wp_json_encode( $value );
		return false === $json ? '[]' : $json;
	}

	/**
	 * Parse an API date into MySQL DATETIME format, keeping wall-clock time.
	 *
	 * @param array<string,mixed> $r     Record.
	 * @param string              $field Field.
	 */
	private static function date( array $r, string $field ): ?string {
		$v = self::str( $r, $field );
		if ( '' === $v ) {
			return null;
		}
		// UK-style dates ("31/05/2024") would be misread as US by the parser.
		if ( preg_match( '#^(\d{1,2})/(\d{1,2})/(\d{4})(.*)$#', $v, $m ) ) {
			$v = sprintf( '%04d-%02d-%02d%s', $m[3], $m[2], $m[1], $m[4] );
		}
		try {
			$dt = new \DateTimeImmutable( $v );
		} catch ( \Exception $e ) {
			return null;
		}
		return $dt->format( 'Y-m-d H:i:s' );
	}
}
