<?php
/**
 * The Golden Records endpoints the plugin syncs, in sync order.
 *
 * Only GET endpoints appear here. Handicaps and classifications exist only
 * for UK clubs, and a key's role may not be allowed to read everything, so
 * every list is "optional": a 403/404 skips it instead of failing the run.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Sync;

defined( 'ABSPATH' ) || exit;

final class Resources {

	public const SETTINGS = 'settings';

	/**
	 * @return array<string, array{path:string, table:string, key:string, mapper:callable, scope?:array<string,string>}>
	 */
	public static function lists(): array {
		return array(
			'rounds'                  => array(
				'path'   => 'api/rounds',
				'table'  => 'reference',
				'key'    => 'ref_key',
				'mapper' => Mapper::reference( 'rounds', 'round_id', 'round', array( 'max_score', 'type', 'type_id', 'active', 'lookup' ) ),
				'scope'  => array( 'resource' => 'rounds' ),
			),
			'classes'                 => array(
				'path'   => 'api/classes',
				'table'  => 'reference',
				'key'    => 'ref_key',
				'mapper' => Mapper::reference( 'classes', 'class_id', 'bow_class', array( 'lookup' ) ),
				'scope'  => array( 'resource' => 'classes' ),
			),
			'age_groups'              => array(
				'path'   => 'api/age-groups',
				'table'  => 'reference',
				'key'    => 'ref_key',
				'mapper' => Mapper::reference( 'age_groups', 'age_group_id', 'age_group', array( 'gender', 'junior', 'age', 'active', 'lookup' ) ),
				'scope'  => array( 'resource' => 'age_groups' ),
			),
			'seasons'                 => array(
				'path'   => 'api/seasons',
				'table'  => 'reference',
				'key'    => 'ref_key',
				'mapper' => Mapper::reference( 'seasons', 'season_id', 'season', array( 'start_date', 'end_date', 'type', 'type_id' ) ),
				'scope'  => array( 'resource' => 'seasons' ),
			),
			'types'                   => array(
				'path'   => 'api/types',
				'table'  => 'reference',
				'key'    => 'ref_key',
				'mapper' => Mapper::reference( 'types', 'type_id', 'type' ),
				'scope'  => array( 'resource' => 'types' ),
			),
			'members'                 => array(
				'path'   => 'api/members',
				'table'  => 'members',
				'key'    => 'member_id',
				'mapper' => array( Mapper::class, 'member' ),
			),
			'scores'                  => array(
				'path'   => 'api/scores',
				'table'  => 'scores',
				'key'    => 'record_id',
				'mapper' => array( Mapper::class, 'score' ),
			),
			'club_records'            => array(
				'path'   => 'api/clubrecords',
				'table'  => 'club_records',
				'key'    => 'record_id',
				'mapper' => array( Mapper::class, 'club_record' ),
			),
			'personal_bests'          => array(
				'path'   => 'api/personalbests',
				'table'  => 'personal_bests',
				'key'    => 'pb_key',
				'mapper' => array( Mapper::class, 'personal_best' ),
			),
			'current_handicaps'       => array(
				'path'   => 'api/currenthandicaps',
				'table'  => 'handicaps',
				'key'    => 'handicap_id',
				'mapper' => array( Mapper::class, 'handicap' ),
			),
			'current_classifications' => array(
				'path'   => 'api/currentclassifications',
				'table'  => 'classifications',
				'key'    => 'classification_id',
				'mapper' => array( Mapper::class, 'classification' ),
			),
			'achievements'            => array(
				'path'   => 'api/achievements',
				'table'  => 'achievements',
				'key'    => 'achievement_id',
				'mapper' => array( Mapper::class, 'achievement' ),
			),
		);
	}

	/**
	 * Sync order: club settings first (doubles as a credentials check), then lists.
	 *
	 * @return string[]
	 */
	public static function order(): array {
		return array_merge( array( self::SETTINGS ), array_keys( self::lists() ) );
	}
}
