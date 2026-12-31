<?php
/**
 * Renders the club records board as HTML: one table per bow class, one row
 * per round and age group. Pure apart from WordPress's escaping and
 * translation functions, so it can be unit tested.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Privacy\NamePolicy;

final class ClubRecordsRenderer {

	/**
	 * @param array<int, array<string,mixed>> $rows    Club record rows.
	 * @param MemberIndex                     $members Consent / junior lookup.
	 * @param NamePolicy                      $policy  Name policy.
	 * @param array<string,mixed>             $attrs   Block attributes: showDetail, showDate, showLocation,
	 *                                                 showFilter, and the round/bowClass/ageGroup presets.
	 */
	public static function render( array $rows, MemberIndex $members, NamePolicy $policy, array $attrs ): string {
		$show_detail   = ! empty( $attrs['showDetail'] );
		$show_date     = ! empty( $attrs['showDate'] );
		$show_location = ! empty( $attrs['showLocation'] );

		$tables = array();
		foreach ( self::current_records( $rows ) as $row ) {
			// Pick the record first, then apply privacy, so a hidden holder
			// never lets a lower score appear as the record.
			$display = $policy->display( (string) $row['name'], $members->find( (string) ( $row['member_id'] ?? '' ), (string) $row['name'] ) );
			if ( null === $display ) {
				continue;
			}
			$row['display_name']                    = $display;
			$tables[ (string) $row['bow_class'] ][] = $row;
		}

		if ( ! $tables ) {
			return '<p class="grc-empty">' . esc_html__( 'No club records to show yet.', 'clubquiver' ) . '</p>';
		}

		$html = ! empty( $attrs['showFilter'] ) ? self::filter_form( $tables, $attrs ) : '';
		foreach ( $tables as $bow_class => $records ) {
			$html .= '<table class="grc-records__table" data-bow-class="' . esc_attr( (string) $bow_class ) . '">';
			$html .= '<caption>' . esc_html( '' !== $bow_class ? $bow_class : __( 'Records', 'clubquiver' ) ) . '</caption>';
			$html .= '<thead><tr>';
			$html .= '<th scope="col">' . esc_html__( 'Round', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col">' . esc_html__( 'Age group', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col">' . esc_html__( 'Archer', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col" class="grc-num">' . esc_html__( 'Score', 'clubquiver' ) . '</th>';
			if ( $show_detail ) {
				$html .= '<th scope="col" class="grc-num">' . esc_html__( 'Hits', 'clubquiver' ) . '</th>';
				$html .= '<th scope="col" class="grc-num">' . esc_html__( 'Golds', 'clubquiver' ) . '</th>';
				$html .= '<th scope="col" class="grc-num">' . esc_html__( '10s', 'clubquiver' ) . '</th>';
			}
			if ( $show_date ) {
				$html .= '<th scope="col">' . esc_html__( 'Date', 'clubquiver' ) . '</th>';
			}
			if ( $show_location ) {
				$html .= '<th scope="col">' . esc_html__( 'Where', 'clubquiver' ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';

			foreach ( $records as $row ) {
				$html .= '<tr data-round="' . esc_attr( (string) $row['round_name'] ) . '" data-age-group="' . esc_attr( (string) $row['age_group'] ) . '">';
				$html .= '<th scope="row">' . esc_html( (string) $row['round_name'] ) . '</th>';
				$html .= '<td>' . esc_html( (string) $row['age_group'] ) . '</td>';
				$html .= '<td>' . esc_html( $row['display_name'] ) . '</td>';
				$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['score'] ) . '</td>';
				if ( $show_detail ) {
					$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['hits'] ) . '</td>';
					$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['golds'] ) . '</td>';
					$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['tens'] ) . '</td>';
				}
				if ( $show_date ) {
					$html .= '<td>' . Format::date( $row['date_shot'] ?? null ) . '</td>';
				}
				if ( $show_location ) {
					$html .= '<td>' . esc_html( (string) ( $row['location'] ?? '' ) ) . '</td>';
				}
				$html .= '</tr>';
			}
			$html .= '</tbody></table>';
		}

		if ( ! empty( $attrs['showFilter'] ) ) {
			$html .= '<p class="grc-filter__empty" hidden>' . esc_html__( 'No club records match this filter.', 'clubquiver' ) . '</p>';
		}

		return $html;
	}

	/**
	 * The visitor filter: one dropdown per dimension that the editor has not
	 * fixed and that has more than one value on the board. The view script
	 * hides rows and tables that don't match; with no JavaScript it does nothing.
	 *
	 * @param array<string, array<int, array<string,mixed>>> $tables Records grouped by bow class.
	 * @param array<string,mixed>                            $attrs  Block attributes.
	 */
	private static function filter_form( array $tables, array $attrs ): string {
		$rounds     = array();
		$age_groups = array();
		foreach ( $tables as $records ) {
			foreach ( $records as $row ) {
				$rounds[ (string) $row['round_name'] ]    = true;
				$age_groups[ (string) $row['age_group'] ] = true;
			}
		}
		$rounds     = array_keys( $rounds );
		$age_groups = array_keys( $age_groups );
		sort( $rounds, SORT_NATURAL | SORT_FLAG_CASE );
		sort( $age_groups, SORT_NATURAL | SORT_FLAG_CASE );

		$dimensions = array(
			array( 'bow-class', 'bowClass', __( 'Bow class', 'clubquiver' ), __( 'All bow classes', 'clubquiver' ), array_map( 'strval', array_keys( $tables ) ) ),
			array( 'round', 'round', __( 'Round', 'clubquiver' ), __( 'All rounds', 'clubquiver' ), $rounds ),
			array( 'age-group', 'ageGroup', __( 'Age group', 'clubquiver' ), __( 'All age groups', 'clubquiver' ), $age_groups ),
		);

		$selects = '';
		foreach ( $dimensions as list( $key, $preset, $label, $any, $values ) ) {
			$values = array_values( array_filter( $values, 'strlen' ) );
			if ( ! empty( $attrs[ $preset ] ) || count( $values ) < 2 ) {
				continue;
			}
			$selects .= '<label class="grc-filter__field"><span class="grc-filter__label">' . esc_html( $label ) . '</span>';
			$selects .= '<select data-grc-filter="' . esc_attr( $key ) . '"><option value="">' . esc_html( $any ) . '</option>';
			foreach ( $values as $value ) {
				$selects .= '<option value="' . esc_attr( $value ) . '">' . esc_html( $value ) . '</option>';
			}
			$selects .= '</select></label>';
		}

		if ( '' === $selects ) {
			return '';
		}
		return '<form class="grc-filter" aria-label="' . esc_attr__( 'Filter club records', 'clubquiver' ) . '">' . $selects . '</form>';
	}

	/**
	 * Keep the best score in each category (bow class, round, age group and
	 * archery type). If the feed holds older, beaten records too, only the
	 * standing one is shown. Equal best scores are all kept, earliest first.
	 *
	 * @param array<int, array<string,mixed>> $rows Club record rows in display order.
	 * @return array<int, array<string,mixed>> Rows in their original order.
	 */
	public static function current_records( array $rows ): array {
		$best = array();
		foreach ( $rows as $row ) {
			$key          = self::category( $row );
			$best[ $key ] = max( $best[ $key ] ?? PHP_INT_MIN, (int) $row['score'] );
		}

		$kept = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $best ) {
					return (int) $row['score'] === $best[ self::category( $row ) ];
				}
			)
		);

		// Stable sort ties by date shot within each category; other order unchanged.
		$position = array();
		foreach ( $kept as $i => $row ) {
			$key = self::category( $row );
			if ( ! isset( $position[ $key ] ) ) {
				$position[ $key ] = $i;
			}
		}
		usort(
			$kept,
			static function ( $a, $b ) use ( $position ) {
				$by_category = $position[ self::category( $a ) ] <=> $position[ self::category( $b ) ];
				if ( 0 !== $by_category ) {
					return $by_category;
				}
				return strcmp( (string) ( $a['date_shot'] ?? '' ), (string) ( $b['date_shot'] ?? '' ) );
			}
		);

		return $kept;
	}

	/**
	 * @param array<string,mixed> $row Club record row.
	 */
	private static function category( array $row ): string {
		return implode( '|', array( $row['bow_class'] ?? '', $row['round_name'] ?? '', $row['age_group'] ?? '', $row['type_id'] ?? '' ) );
	}
}
