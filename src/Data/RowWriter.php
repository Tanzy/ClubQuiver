<?php
/**
 * Writes synced rows. Abstracted so the sync engine can be tested without a database.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Data;

defined( 'ABSPATH' ) || exit;

interface RowWriter {

	/**
	 * Insert or replace rows, stamping each with $run_id.
	 *
	 * @param string                           $table  Short table name.
	 * @param array<int, array<string, mixed>> $rows   Rows keyed by column.
	 * @param string                           $run_id Sync run id.
	 */
	public function upsert( string $table, array $rows, string $run_id ): void;

	/**
	 * Delete rows not seen in this run.
	 *
	 * @param string               $table  Short table name.
	 * @param string               $run_id Current run id.
	 * @param array<string,string> $scope  Extra column = value conditions.
	 * @return int Rows deleted.
	 */
	public function purge_stale( string $table, string $run_id, array $scope = array() ): int;
}
