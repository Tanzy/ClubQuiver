<?php
/**
 * RowWriter using $wpdb with batched REPLACE statements.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Data;

defined( 'ABSPATH' ) || exit;

// Bulk writes to the plugin's own tables, so a direct query is the intended way.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

final class WpdbWriter implements RowWriter {

	private const BATCH = 200;

	public function upsert( string $table, array $rows, string $run_id ): void {
		global $wpdb;
		if ( ! $rows ) {
			return;
		}
		$name = Schema::table( $table );

		foreach ( array_chunk( $rows, self::BATCH ) as $batch ) {
			$columns = array_merge( array_keys( $batch[0] ), array( 'run_id' ) );
			$values  = array();
			$params  = array_merge( array( $name ), $columns );
			foreach ( $batch as $row ) {
				$row['run_id'] = $run_id;
				$holders       = array();
				foreach ( $columns as $col ) {
					$value = array_key_exists( $col, $row ) ? $row[ $col ] : null;
					if ( null === $value ) {
						$holders[] = 'NULL';
					} elseif ( is_int( $value ) ) {
						$holders[] = '%d';
						$params[]  = $value;
					} else {
						$holders[] = '%s';
						$params[]  = (string) $value;
					}
				}
				$values[] = '(' . implode( ',', $holders ) . ')';
			}
			$sql = 'REPLACE INTO %i (' . implode( ',', array_fill( 0, count( $columns ), '%i' ) ) . ') VALUES ' . implode( ',', $values );
			$wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- literals and placeholders only.
		}
	}

	public function purge_stale( string $table, string $run_id, array $scope = array() ): int {
		global $wpdb;
		$where  = '';
		$params = array( Schema::table( $table ), $run_id );
		foreach ( $scope as $col => $value ) {
			$where   .= ' AND %i = %s';
			$params[] = preg_replace( '/[^a-z0-9_]/', '', $col );
			$params[] = $value;
		}
		$sql = 'DELETE FROM %i WHERE run_id <> %s' . $where;
		return (int) $wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- literals and placeholders only.
	}
}
