<?php
/**
 * Read queries against the plugin's tables. Pages read from here, never from the API.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Data;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery

final class Repository {

	/**
	 * Runs a prepared query. Table and column names are passed as %i identifiers.
	 *
	 * @param string            $sql    Query with placeholders (always at least one, for the table).
	 * @param array<int,string> $params Values for the placeholders, in order.
	 * @return array<int, array<string,mixed>>
	 */
	private function rows( string $sql, array $params ): array {
		global $wpdb;
		// The query is built from literals and %i/%s placeholders only; every value goes through prepare().
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Distinct non-empty values of one column, for editor dropdowns.
	 *
	 * @param string $short  Table short name.
	 * @param string $column Column name.
	 * @return string[]
	 */
	private function distinct( string $short, string $column ): array {
		global $wpdb;
		return (array) $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT %i FROM %i WHERE %i <> '' ORDER BY %i", $column, Schema::table( $short ), $column, $column )
		);
	}

	/**
	 * Members for privacy checks (name, consent, junior only).
	 *
	 * @return array<int, array<string,mixed>>
	 */
	public function members_for_privacy(): array {
		return $this->rows( 'SELECT member_id, name, consent, junior FROM %i', array( Schema::table( 'members' ) ) );
	}

	/**
	 * Ranked personal bests.
	 *
	 * @param array{round?:string, bow_class?:string, age_group?:string} $filters Exact-match filters; empty = any.
	 * @return array<int, array<string,mixed>>
	 */
	public function personal_bests( array $filters ): array {
		list( $where, $params ) = $this->exact_filters(
			$filters,
			array(
				'round'     => 'round_name',
				'bow_class' => 'bow_class',
				'age_group' => 'age_group',
			)
		);
		array_unshift( $params, Schema::table( 'personal_bests' ) );

		return $this->rows(
			'SELECT name, round_name, bow_class, age_group, type, rank_pos, rank_change, change_in_rank, date_shot, score, hits, golds, tens_xs
			FROM %i WHERE 1=1' . $where . '
			ORDER BY round_name, bow_class, age_group, CASE WHEN rank_pos > 0 THEN rank_pos ELSE 999999 END, score DESC',
			$params
		);
	}

	/**
	 * Distinct values present in the personal bests table, for editor dropdowns.
	 *
	 * @return array{rounds: string[], bow_classes: string[], age_groups: string[]}
	 */
	public function personal_best_facets(): array {
		return array(
			'rounds'      => $this->distinct( 'personal_bests', 'round_name' ),
			'bow_classes' => $this->distinct( 'personal_bests', 'bow_class' ),
			'age_groups'  => $this->distinct( 'personal_bests', 'age_group' ),
		);
	}

	/**
	 * Club records, sorted by bow class, round, age group, then best score first.
	 *
	 * @param array{round?:string, bow_class?:string, age_group?:string} $filters Exact-match filters; empty = any.
	 * @return array<int, array<string,mixed>>
	 */
	public function club_records( array $filters ): array {
		list( $where, $params ) = $this->exact_filters(
			$filters,
			array(
				'round'     => 'round_name',
				'bow_class' => 'bow_class',
				'age_group' => 'age_group',
			)
		);
		array_unshift( $params, Schema::table( 'club_records' ) );

		return $this->rows(
			'SELECT record_id, member_id, name, round_name, bow_class, age_group, type_id, date_shot, score, hits, golds, tens, status, location
			FROM %i WHERE 1=1' . $where . '
			ORDER BY bow_class, round_name, age_group, score DESC, date_shot',
			$params
		);
	}

	/**
	 * Distinct values present in the club records table, for editor dropdowns.
	 *
	 * @return array{rounds: string[], bow_classes: string[], age_groups: string[]}
	 */
	public function club_record_facets(): array {
		return array(
			'rounds'      => $this->distinct( 'club_records', 'round_name' ),
			'bow_classes' => $this->distinct( 'club_records', 'bow_class' ),
			'age_groups'  => $this->distinct( 'club_records', 'age_group' ),
		);
	}

	/**
	 * Current handicaps, with each archer's age group from the members list.
	 * Archived members are left out. Rows with no handicap are skipped.
	 *
	 * @param array{bow_class?:string, type?:string, age_group?:string} $filters Exact-match filters; empty = any.
	 * @return array<int, array<string,mixed>>
	 */
	public function handicaps( array $filters ): array {
		$where  = '';
		$params = array( Schema::table( 'handicaps' ), Schema::table( 'members' ) );
		if ( ! empty( $filters['bow_class'] ) ) {
			$where   .= ' AND h.bow_class = %s';
			$params[] = $filters['bow_class'];
		}
		if ( ! empty( $filters['type'] ) ) {
			$where   .= ' AND h.type = %s';
			$params[] = $filters['type'];
		}
		if ( ! empty( $filters['age_group'] ) ) {
			$where   .= " AND COALESCE( m.age_group, '' ) = %s";
			$params[] = $filters['age_group'];
		}

		return $this->rows(
			"SELECT h.member_id, h.name, h.bow_class, h.type, h.handicap, h.achieved, COALESCE( m.age_group, '' ) AS age_group
			FROM %i h LEFT JOIN %i m ON m.member_id = h.member_id
			WHERE h.handicap IS NOT NULL AND ( m.archived IS NULL OR m.archived = 0 )" . $where . '
			ORDER BY h.bow_class, h.name, h.type, h.achieved',
			$params
		);
	}

	/**
	 * Distinct bow classes, types (Outdoor, Indoor) and age groups among the
	 * current handicaps, for editor dropdowns.
	 *
	 * @return array{bow_classes: string[], types: string[], age_groups: string[]}
	 */
	public function handicap_facets(): array {
		global $wpdb;
		return array(
			'bow_classes' => $this->distinct( 'handicaps', 'bow_class' ),
			'types'       => $this->distinct( 'handicaps', 'type' ),
			'age_groups'  => (array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT m.age_group FROM %i h JOIN %i m ON m.member_id = h.member_id WHERE m.age_group <> '' ORDER BY m.age_group",
					Schema::table( 'handicaps' ),
					Schema::table( 'members' )
				)
			),
		);
	}

	/**
	 * Row counts per table, for the status screen.
	 *
	 * @return array<string,int>
	 */
	public function counts(): array {
		global $wpdb;
		$out = array();
		foreach ( Schema::short_names() as $short ) {
			$out[ $short ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( $short ) ) );
		}
		return $out;
	}

	/**
	 * Builds "AND `column` = %s" fragments for the filters that are set.
	 * Column names come from the fixed map, never from input.
	 *
	 * @param array<string,string> $filters Filter values by key.
	 * @param array<string,string> $map     Filter key => column name.
	 * @return array{0:string, 1:array<int,string>} SQL fragment and its placeholder values.
	 */
	private function exact_filters( array $filters, array $map ): array {
		$where  = '';
		$params = array();
		foreach ( $map as $key => $column ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$where   .= ' AND %i = %s';
				$params[] = $column;
				$params[] = $filters[ $key ];
			}
		}
		return array( $where, $params );
	}
}
