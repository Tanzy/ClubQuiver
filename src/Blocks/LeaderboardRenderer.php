<?php
/**
 * Renders the personal bests leaderboard as HTML. Pure apart from WordPress's
 * escaping and translation functions, so it can be unit tested.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Blocks;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Privacy\MemberIndex;
use ClubQuiver\Privacy\NamePolicy;

final class LeaderboardRenderer {

	/**
	 * @param array<int, array<string,mixed>> $rows    Personal best rows, already sorted.
	 * @param MemberIndex                     $members Consent / junior lookup.
	 * @param NamePolicy                      $policy  Name policy.
	 * @param array<string,mixed>             $attrs   Block attributes: limit, showRankChange, showDate,
	 *                                                 showFilter and the round / bowClass / ageGroup presets.
	 */
	public static function render( array $rows, MemberIndex $members, NamePolicy $policy, array $attrs ): string {
		$limit       = max( 1, (int) ( $attrs['limit'] ?? 10 ) );
		$show_change = ! empty( $attrs['showRankChange'] );
		$show_date   = ! empty( $attrs['showDate'] );

		// Group into one board per round / bow class / age group.
		$groups = array();
		foreach ( $rows as $row ) {
			$key = implode( '|', array( $row['round_name'], $row['bow_class'], $row['age_group'] ) );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array();
			}
			if ( count( $groups[ $key ] ) >= $limit ) {
				continue;
			}
			// Personal bests carry no member_id, so archers are matched by name.
			$display = $policy->display( (string) $row['name'], $members->find( '', (string) $row['name'] ) );
			if ( null === $display ) {
				continue;
			}
			$row['display_name'] = $display;
			$groups[ $key ][]    = $row;
		}
		$groups = array_filter( $groups );

		if ( ! $groups ) {
			return '<p class="grc-empty">' . esc_html__( 'No personal bests to show yet.', 'clubquiver' ) . '</p>';
		}

		$html = ! empty( $attrs['showFilter'] ) ? self::filter_form( $groups, $attrs ) : '';
		foreach ( $groups as $group ) {
			$first   = $group[0];
			$caption = implode( ' · ', array_filter( array( $first['round_name'], $first['bow_class'], $first['age_group'] ) ) );

			$html .= '<table class="grc-leaderboard__table"'
				. ' data-round="' . esc_attr( (string) $first['round_name'] ) . '"'
				. ' data-bow-class="' . esc_attr( (string) $first['bow_class'] ) . '"'
				. ' data-age-group="' . esc_attr( (string) $first['age_group'] ) . '">';
			$html .= '<caption>' . esc_html( $caption ) . '</caption>';
			$html .= '<thead><tr>';
			$html .= '<th scope="col" class="grc-rank">' . esc_html__( 'Rank', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col">' . esc_html__( 'Archer', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col" class="grc-num">' . esc_html__( 'Score', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col" class="grc-num">' . esc_html__( 'Hits', 'clubquiver' ) . '</th>';
			$html .= '<th scope="col" class="grc-num">' . esc_html__( 'Golds', 'clubquiver' ) . '</th>';
			if ( $show_date ) {
				$html .= '<th scope="col">' . esc_html__( 'Date', 'clubquiver' ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';

			foreach ( $group as $row ) {
				$html .= '<tr>';
				$html .= '<td class="grc-rank">' . esc_html( $row['rank_pos'] > 0 ? (string) $row['rank_pos'] : '–' );
				if ( $show_change ) {
					$html .= self::change_badge( (string) $row['rank_change'], (string) $row['change_in_rank'] );
				}
				$html .= '</td>';
				$html .= '<td>' . esc_html( $row['display_name'] ) . '</td>';
				$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['score'] ) . '</td>';
				$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['hits'] ) . '</td>';
				$html .= '<td class="grc-num">' . esc_html( (string) (int) $row['golds'] ) . '</td>';
				if ( $show_date ) {
					$html .= '<td>' . Format::date( $row['date_shot'] ?? null ) . '</td>';
				}
				$html .= '</tr>';
			}
			$html .= '</tbody></table>';
		}

		return $html;
	}

	/**
	 * Visitor filter: one dropdown per dimension that has a choice to make.
	 *
	 * A dimension is left out when the editor fixed it in the block settings,
	 * or when the shown tables only have one value for it. The filtering itself
	 * happens in the browser (view.js), so the cached HTML stays the same for
	 * every visitor. Without JavaScript the form stays hidden and every table
	 * shows.
	 *
	 * @param array<string, array<int, array<string,mixed>>> $groups Tables to show, keyed by category.
	 * @param array<string,mixed>                            $attrs  Block attributes.
	 */
	public static function filter_form( array $groups, array $attrs ): string {
		$dimensions = array(
			'round'     => array(
				'column' => 'round_name',
				'preset' => 'round',
				'label'  => __( 'Round', 'clubquiver' ),
				'any'    => __( 'All rounds', 'clubquiver' ),
			),
			'bow-class' => array(
				'column' => 'bow_class',
				'preset' => 'bowClass',
				'label'  => __( 'Bow class', 'clubquiver' ),
				'any'    => __( 'All bow classes', 'clubquiver' ),
			),
			'age-group' => array(
				'column' => 'age_group',
				'preset' => 'ageGroup',
				'label'  => __( 'Age group', 'clubquiver' ),
				'any'    => __( 'All age groups', 'clubquiver' ),
			),
		);

		$selects = '';
		foreach ( $dimensions as $key => $dim ) {
			if ( '' !== (string) ( $attrs[ $dim['preset'] ] ?? '' ) ) {
				continue;
			}
			$values = array();
			foreach ( $groups as $group ) {
				$value = (string) $group[0][ $dim['column'] ];
				if ( '' !== $value ) {
					$values[ $value ] = true;
				}
			}
			if ( count( $values ) < 2 ) {
				continue;
			}
			$values = array_keys( $values );
			sort( $values, SORT_NATURAL | SORT_FLAG_CASE );

			$options = '<option value="">' . esc_html( $dim['any'] ) . '</option>';
			foreach ( $values as $value ) {
				$options .= '<option value="' . esc_attr( $value ) . '">' . esc_html( $value ) . '</option>';
			}
			$selects .= '<label class="grc-filter__field"><span class="grc-filter__label">' . esc_html( $dim['label'] ) . '</span>'
				. '<select data-grc-filter="' . esc_attr( $key ) . '">' . $options . '</select></label>';
		}

		if ( '' === $selects ) {
			return '';
		}

		return '<form class="grc-filter" hidden aria-label="' . esc_attr__( 'Filter personal bests', 'clubquiver' ) . '">'
			. $selects . '</form>'
			. '<p class="grc-filter__empty" hidden role="status">' . esc_html__( 'No personal bests match these filters.', 'clubquiver' ) . '</p>';
	}

	/**
	 * Interpret the API's rank change fields.
	 *
	 * The spec gives two string fields, rank_change and change_in_rank, without
	 * documenting their values. We accept a signed number in either, or words
	 * such as "up", "down", "new", "same".
	 *
	 * @param string $rank_change    API rank_change.
	 * @param string $change_in_rank API change_in_rank.
	 * @return array{dir: string, amount: int} dir: up | down | new | same | ''.
	 */
	public static function describe_change( string $rank_change, string $change_in_rank ): array {
		foreach ( array( $change_in_rank, $rank_change ) as $value ) {
			$value = trim( $value );
			if ( preg_match( '/^([+-]?)\s*(\d+)$/', $value, $m ) ) {
				$n = (int) $m[2];
				if ( 0 === $n ) {
					return array(
						'dir'    => 'same',
						'amount' => 0,
					);
				}
				return array(
					'dir'    => '-' === $m[1] ? 'down' : 'up',
					'amount' => $n,
				);
			}
		}
		foreach ( array( $rank_change, $change_in_rank ) as $value ) {
			$word = strtolower( trim( $value ) );
			if ( in_array( $word, array( 'up', 'down', 'new', 'same' ), true ) ) {
				return array(
					'dir'    => $word,
					'amount' => 0,
				);
			}
		}
		return array(
			'dir'    => '',
			'amount' => 0,
		);
	}

	/**
	 * @param string $rank_change    API rank_change.
	 * @param string $change_in_rank API change_in_rank.
	 */
	private static function change_badge( string $rank_change, string $change_in_rank ): string {
		$change = self::describe_change( $rank_change, $change_in_rank );
		switch ( $change['dir'] ) {
			case 'up':
				$symbol = '▲';
				/* translators: %d: places moved up. */
				$label = $change['amount'] ? sprintf( __( 'Up %d', 'clubquiver' ), $change['amount'] ) : __( 'Up', 'clubquiver' );
				break;
			case 'down':
				$symbol = '▼';
				/* translators: %d: places moved down. */
				$label = $change['amount'] ? sprintf( __( 'Down %d', 'clubquiver' ), $change['amount'] ) : __( 'Down', 'clubquiver' );
				break;
			case 'new':
				$symbol = '★';
				$label  = __( 'New entry', 'clubquiver' );
				break;
			default:
				return '';
		}
		$amount = $change['amount'] ? (string) $change['amount'] : '';
		return ' <span class="grc-change grc-change--' . esc_attr( $change['dir'] ) . '" title="' . esc_attr( $label ) . '">'
			. '<span aria-hidden="true">' . esc_html( $symbol . $amount ) . '</span>'
			. '<span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
	}
}
