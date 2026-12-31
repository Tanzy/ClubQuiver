<?php
/**
 * Database tables. Every table has a run_id column: each sync stamps the rows
 * it saw, and rows from older runs are removed once a list has been fetched
 * completely, so deletions in Golden Records are mirrored.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Data;

defined( 'ABSPATH' ) || exit;

final class Schema {

	public const DB_VERSION = '1';

	/** Option holding the database's last error while the tables are missing. */
	public const ERROR_OPTION = 'clubquiver_db_error';

	public const VERSION_OPTION = 'clubquiver_db_version';

	/**
	 * Full table name for a short name.
	 *
	 * @param string $short Short table name, e.g. "scores".
	 */
	public static function table( string $short ): string {
		global $wpdb;
		return $wpdb->prefix . 'clubquiver_' . $short;
	}

	/**
	 * @return string[] Short table names.
	 */
	public static function short_names(): array {
		return array( 'reference', 'members', 'scores', 'club_records', 'personal_bests', 'handicaps', 'classifications', 'achievements' );
	}

	/**
	 * Create or upgrade tables when the stored schema version is out of date.
	 * After a failure nothing is retried automatically: the admin is told and
	 * can press "Try again" (see SettingsPage::retry_tables()).
	 */
	public static function maybe_install(): void {
		if ( get_option( self::VERSION_OPTION ) === self::DB_VERSION || get_option( self::ERROR_OPTION ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Create or upgrade tables. The schema version is recorded only once every
	 * table exists, so a failed install is retried instead of being forgotten.
	 *
	 * @return bool True when all tables exist afterwards.
	 */
	public static function install(): bool {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$id      = 'varchar(64) NOT NULL';
		$guid    = "varchar(64) NOT NULL DEFAULT ''";
		$text    = "varchar(191) NOT NULL DEFAULT ''";
		$run     = "varchar(32) NOT NULL DEFAULT ''";

		$sql = array();

		$sql[] = 'CREATE TABLE ' . self::table( 'reference' ) . " (
  ref_key varchar(96) NOT NULL,
  resource varchar(32) NOT NULL,
  ref_id $id,
  label $text,
  archived tinyint(1) NOT NULL DEFAULT 0,
  extra longtext NULL,
  run_id $run,
  PRIMARY KEY  (ref_key),
  KEY resource (resource)
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'members' ) . " (
  member_id $id,
  name $text,
  age_group_id $guid,
  age_group $text,
  class_id $guid,
  bow_class $text,
  junior tinyint(1) NOT NULL DEFAULT 0,
  consent tinyint(1) NOT NULL DEFAULT 0,
  archived tinyint(1) NOT NULL DEFAULT 0,
  run_id $run,
  PRIMARY KEY  (member_id),
  KEY name (name)
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'scores' ) . " (
  record_id $id,
  member_id $guid,
  name $text,
  round_id $guid,
  round_name $text,
  class_id $guid,
  bow_class $text,
  age_group_id $guid,
  age_group $text,
  season_id $guid,
  season $text,
  type_id $guid,
  date_shot datetime NULL,
  score int NOT NULL DEFAULT 0,
  hits int NOT NULL DEFAULT 0,
  golds int NOT NULL DEFAULT 0,
  xs int NOT NULL DEFAULT 0,
  handicap int NULL,
  classification $text,
  qualifying tinyint(1) NOT NULL DEFAULT 0,
  record_status tinyint(1) NOT NULL DEFAULT 0,
  status $text,
  location $text,
  user_1 $text,
  user_2 $text,
  distances longtext NULL,
  scoresheet_count smallint NOT NULL DEFAULT 0,
  run_id $run,
  PRIMARY KEY  (record_id),
  KEY member_date (member_id, date_shot),
  KEY date_shot (date_shot),
  KEY round_class (round_id, class_id)
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'club_records' ) . " (
  record_id $id,
  member_id $guid,
  name $text,
  round_id $guid,
  round_name $text,
  class_id $guid,
  bow_class $text,
  age_group_id $guid,
  age_group $text,
  type_id $guid,
  date_shot datetime NULL,
  score int NOT NULL DEFAULT 0,
  hits int NOT NULL DEFAULT 0,
  golds int NOT NULL DEFAULT 0,
  tens int NOT NULL DEFAULT 0,
  status $text,
  location $text,
  run_id $run,
  PRIMARY KEY  (record_id),
  KEY round_name (round_name)
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'personal_bests' ) . " (
  pb_key char(32) NOT NULL,
  name $text,
  round_name $text,
  bow_class $text,
  age_group $text,
  type $text,
  rank_pos int NOT NULL DEFAULT 0,
  rank_change $text,
  change_in_rank $text,
  date_shot datetime NULL,
  score int NOT NULL DEFAULT 0,
  hits int NOT NULL DEFAULT 0,
  golds int NOT NULL DEFAULT 0,
  tens_xs int NOT NULL DEFAULT 0,
  status $text,
  run_id $run,
  PRIMARY KEY  (pb_key),
  KEY board (round_name(60), bow_class(60), age_group(60))
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'handicaps' ) . " (
  handicap_id $id,
  member_id $guid,
  name $text,
  class_id $guid,
  bow_class $text,
  type $text,
  season_id $guid,
  handicap int NULL,
  achieved datetime NULL,
  run_id $run,
  PRIMARY KEY  (handicap_id),
  KEY member_id (member_id)
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'classifications' ) . " (
  classification_id $id,
  member_id $guid,
  name $text,
  class_id $guid,
  bow_class $text,
  age_group_id $guid,
  age_group $text,
  season_id $guid,
  season $text,
  type $text,
  classification $text,
  achieved datetime NULL,
  run_id $run,
  PRIMARY KEY  (classification_id),
  KEY member_id (member_id)
) $charset;";

		$sql[] = 'CREATE TABLE ' . self::table( 'achievements' ) . " (
  achievement_id $id,
  member_id $guid,
  name $text,
  achievement $text,
  round_id $guid,
  round_name $text,
  class_id $guid,
  bow_class $text,
  age_group_id $guid,
  age_group $text,
  location $text,
  achieved datetime NULL,
  run_id $run,
  PRIMARY KEY  (achievement_id),
  KEY member_id (member_id)
) $charset;";

		// Keep database errors out of the page output (activation must print nothing);
		// they are reported on the settings screen instead.
		$suppressed = $wpdb->suppress_errors( true );
		dbDelta( $sql );
		$wpdb->suppress_errors( $suppressed );

		if ( self::tables_exist() ) {
			update_option( self::VERSION_OPTION, self::DB_VERSION, false );
			delete_option( self::ERROR_OPTION );
			return true;
		}

		update_option( self::ERROR_OPTION, '' !== $wpdb->last_error ? $wpdb->last_error : 'unknown error', false );
		return false;
	}

	/**
	 * Whether every plugin table exists.
	 */
	public static function tables_exist(): bool {
		global $wpdb;
		foreach ( self::short_names() as $short ) {
			$name = self::table( $short );
			if ( $name !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return false;
			}
		}
		return true;
	}

	/**
	 * Drop all plugin tables (uninstall).
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( self::short_names() as $short ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $short ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		delete_option( self::VERSION_OPTION );
		delete_option( self::ERROR_OPTION );
	}
}
