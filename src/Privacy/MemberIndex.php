<?php
/**
 * Looks up an archer's consent and junior status for display decisions.
 *
 * Matches on member_id when the row has one (club records, scores), and
 * falls back to the name (personal bests have no member_id).
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Privacy;

defined( 'ABSPATH' ) || exit;

final class MemberIndex {

	/** @var array<string, array{consent:bool, junior:bool}> */
	private $by_id = array();

	/** @var array<string, array{consent:bool, junior:bool}> */
	private $by_name = array();

	/**
	 * @param array<int, array<string,mixed>> $members Rows with member_id, name, consent, junior.
	 */
	public static function from_rows( array $members ): self {
		$index = new self();
		foreach ( $members as $m ) {
			$id = (string) ( $m['member_id'] ?? '' );
			if ( '' !== $id ) {
				$index->by_id[ $id ] = array(
					'consent' => ! empty( $m['consent'] ),
					'junior'  => ! empty( $m['junior'] ),
				);
			}
		}
		$index->by_name = NamePolicy::index_by_name( $members );
		return $index;
	}

	/**
	 * @param string $member_id Member id from the row ('' if none).
	 * @param string $name      Name from the row.
	 * @return array{consent:bool, junior:bool}|null Null if the archer can't be matched.
	 */
	public function find( string $member_id, string $name ): ?array {
		if ( '' !== $member_id && isset( $this->by_id[ $member_id ] ) ) {
			return $this->by_id[ $member_id ];
		}
		return $this->by_name[ NamePolicy::name_key( $name ) ] ?? null;
	}
}
