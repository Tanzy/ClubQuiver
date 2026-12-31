<?php
/**
 * Renders members' current handicaps as HTML: one table per bow class, one
 * row per archer, one column per archery type (Outdoor, Indoor). Pure apart
 * from WordPress's escaping and translation functions, so it can be unit
 * tested.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Privacy\NamePolicy;

final class HandicapsRenderer {

	/** Types shown first, in this order; any others follow alphabetically. */
	private const TYPE_ORDER = array( 'Outdoor', 'Indoor' );

	/**
	 * @param array<int, array<string,mixed>> $rows    Handicap rows: member_id, name, bow_class, type, handicap, achieved, age_group.
	 * @param MemberIndex                     $members Consent / junior lookup.
	 * @param NamePolicy                      $policy  Name policy.
	 * @param array<string,mixed>             $attrs   Block attributes: order ("handicap" or "name"), showAgeGroup,
	 *                                                 showDate, showFilter, and the bowClass/type/ageGroup presets.
	 */
	public static function render( array $rows, MemberIndex $members, NamePolicy $policy, array $attrs ): string {
		$show_age  = ! empty( $attrs['showAgeGroup'] );
		$show_date = ! empty( $attrs['showDate'] );
		$by_name   = 'name' === ( $attrs['order'] ?? 'handicap' );

		$archers = self::archers( $rows );
		$types   = self::types( $archers );

		$tables = array();
		foreach ( $archers as $archer ) {
			$display = $policy->display( $archer['name'], $members->find( $archer['member_id'], $archer['name'] ) );
			if ( null === $display ) {
				continue;
			}
			$archer['display_name']           = $display;
			$archer['anonymous']              = $display === $policy->anonymous_label();
			$tables[ $archer['bow_class'] ][] = $archer;
		}

		if ( ! $tables ) {
			return '<p class="grc-empty">' . esc_html__( 'No handicaps to show yet.', 'clubquiver' ) . '</p>';
		}
		ksort( $tables, SORT_NATURAL | SORT_FLAG_CASE );

		$html = ! empty( $attrs['showFilter'] ) ? self::filter_form( $tables, $types, $attrs ) : '';
		foreach ( $tables as $bow_class => $list ) {
			usort(
				$list,
				static function ( $a, $b ) use ( $types, $by_name ) {
					if ( ! $by_name ) {
						foreach ( $types as $type ) {
							$cmp = ( $a['types'][ $type ]['handicap'] ?? PHP_INT_MAX ) <=> ( $b['types'][ $type ]['handicap'] ?? PHP_INT_MAX );
							if ( 0 !== $cmp ) {
								return $cmp;
							}
						}
					}
					// Unnamed archers ("Club archer") go after the named ones.
					if ( $a['anonymous'] !== $b['anonymous'] ) {
						return $a['anonymous'] ? 1 : -1;
					}
					return strnatcasecmp( $a['display_name'], $b['display_name'] );
				}
			);

			$html .= '<table class="grc-handicaps__table" data-bow-class="' . esc_attr( (string) $bow_class ) . '">';
			$html .= '<caption>' . esc_html( '' !== (string) $bow_class ? (string) $bow_class : __( 'Handicaps', 'clubquiver' ) ) . '</caption>';
			$html .= '<thead><tr>';
			$html .= '<th scope="col">' . esc_html__( 'Archer', 'clubquiver' ) . '</th>';
			if ( $show_age ) {
				$html .= '<th scope="col">' . esc_html__( 'Age group', 'clubquiver' ) . '</th>';
			}
			foreach ( $types as $type ) {
				$html .= '<th scope="col" class="grc-num" data-type="' . esc_attr( $type ) . '">' . esc_html( $type ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';

			foreach ( $list as $archer ) {
				$html .= '<tr data-age-group="' . esc_attr( $archer['age_group'] ) . '">';
				$html .= '<th scope="row">' . esc_html( $archer['display_name'] ) . '</th>';
				if ( $show_age ) {
					$html .= '<td>' . esc_html( $archer['age_group'] ) . '</td>';
				}
				foreach ( $types as $type ) {
					$entry = $archer['types'][ $type ] ?? null;
					if ( null === $entry ) {
						$html .= '<td class="grc-num" data-type="' . esc_attr( $type ) . '"></td>';
						continue;
					}
					$html .= '<td class="grc-num" data-type="' . esc_attr( $type ) . '" data-has-value="1">';
					$html .= '<span class="grc-handicaps__value">' . esc_html( (string) (int) $entry['handicap'] ) . '</span>';
					if ( $show_date ) {
						$date = Format::date( $entry['achieved'] );
						if ( '' !== $date ) {
							$html .= '<span class="grc-handicaps__date">' . $date . '</span>';
						}
					}
					$html .= '</td>';
				}
				$html .= '</tr>';
			}
			$html .= '</tbody></table>';
		}

		if ( ! empty( $attrs['showFilter'] ) ) {
			$html .= '<p class="grc-filter__empty" hidden>' . esc_html__( 'No handicaps match this filter.', 'clubquiver' ) . '</p>';
		}

		return $html;
	}

	/**
	 * One entry per archer and bow class, with their handicap for each type.
	 * If the feed holds more than one handicap for the same archer, bow class
	 * and type, the most recently achieved one is kept.
	 *
	 * @param array<int, array<string,mixed>> $rows Handicap rows.
	 * @return array<string, array{member_id:string, name:string, bow_class:string, age_group:string, types:array<string, array{handicap:int, achieved:?string}>}>
	 */
	public static function archers( array $rows ): array {
		$archers = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $row['handicap'] ) || '' === (string) $row['handicap'] ) {
				continue;
			}
			$member_id = (string) ( $row['member_id'] ?? '' );
			$name      = (string) ( $row['name'] ?? '' );
			$bow_class = (string) ( $row['bow_class'] ?? '' );
			$type      = (string) ( $row['type'] ?? '' );
			$key       = $bow_class . '|' . ( '' !== $member_id ? $member_id : 'name:' . $name );

			if ( ! isset( $archers[ $key ] ) ) {
				$archers[ $key ] = array(
					'member_id' => $member_id,
					'name'      => $name,
					'bow_class' => $bow_class,
					'age_group' => (string) ( $row['age_group'] ?? '' ),
					'types'     => array(),
				);
			}

			$achieved = isset( $row['achieved'] ) && '' !== (string) $row['achieved'] ? (string) $row['achieved'] : null;
			$current  = $archers[ $key ]['types'][ $type ] ?? null;
			if ( null === $current || strcmp( (string) $achieved, (string) $current['achieved'] ) >= 0 ) {
				$archers[ $key ]['types'][ $type ] = array(
					'handicap' => (int) $row['handicap'],
					'achieved' => $achieved,
				);
			}
		}
		return $archers;
	}

	/**
	 * The types present, Outdoor then Indoor, then any others alphabetically.
	 *
	 * @param array<string, array<string,mixed>> $archers From archers().
	 * @return string[]
	 */
	private static function types( array $archers ): array {
		$found = array();
		foreach ( $archers as $archer ) {
			foreach ( array_keys( $archer['types'] ) as $type ) {
				$found[ (string) $type ] = true;
			}
		}
		$found = array_keys( $found );
		usort(
			$found,
			static function ( $a, $b ) {
				$ia  = array_search( $a, self::TYPE_ORDER, true );
				$ib  = array_search( $b, self::TYPE_ORDER, true );
				$ia  = false === $ia ? count( self::TYPE_ORDER ) : $ia;
				$ib  = false === $ib ? count( self::TYPE_ORDER ) : $ib;
				$cmp = $ia <=> $ib;
				return 0 !== $cmp ? $cmp : strnatcasecmp( $a, $b );
			}
		);
		return $found;
	}

	/**
	 * The visitor filter: one dropdown per dimension that the editor has not
	 * fixed and that has more than one value. The view script hides tables,
	 * columns and rows that don't match; with no JavaScript it does nothing.
	 *
	 * @param array<string, array<int, array<string,mixed>>> $tables Archers grouped by bow class.
	 * @param string[]                                       $types  Types shown as columns.
	 * @param array<string,mixed>                            $attrs  Block attributes.
	 */
	private static function filter_form( array $tables, array $types, array $attrs ): string {
		$age_groups = array();
		foreach ( $tables as $list ) {
			foreach ( $list as $archer ) {
				$age_groups[ $archer['age_group'] ] = true;
			}
		}
		$age_groups = array_map( 'strval', array_keys( $age_groups ) );
		sort( $age_groups, SORT_NATURAL | SORT_FLAG_CASE );

		$dimensions = array(
			array( 'bow-class', 'bowClass', __( 'Bow class', 'clubquiver' ), __( 'All bow classes', 'clubquiver' ), array_map( 'strval', array_keys( $tables ) ) ),
			array( 'type', 'type', __( 'Indoor or outdoor', 'clubquiver' ), __( 'Indoor and outdoor', 'clubquiver' ), $types ),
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
		return '<form class="grc-filter" aria-label="' . esc_attr__( 'Filter handicaps', 'clubquiver' ) . '">' . $selects . '</form>';
	}
}
