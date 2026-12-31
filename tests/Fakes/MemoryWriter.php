<?php
/**
 * In-memory RowWriter that mimics the database tables' key/run_id behaviour.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Fakes;

use ClubQuiver\Data\RowWriter;

final class MemoryWriter implements RowWriter {

	/** @var array<string, string> Primary key column per table. */
	private const KEYS = array(
		'reference'       => 'ref_key',
		'members'         => 'member_id',
		'scores'          => 'record_id',
		'club_records'    => 'record_id',
		'personal_bests'  => 'pb_key',
		'handicaps'       => 'handicap_id',
		'classifications' => 'classification_id',
		'achievements'    => 'achievement_id',
	);

	/** @var array<string, array<string, array<string,mixed>>> */
	public $tables = array();

	/** @var string[] */
	public $purged = array();

	public function upsert( string $table, array $rows, string $run_id ): void {
		foreach ( $rows as $row ) {
			$row['run_id']                                        = $run_id;
			$this->tables[ $table ][ (string) $row[ self::KEYS[ $table ] ] ] = $row;
		}
	}

	public function purge_stale( string $table, string $run_id, array $scope = array() ): int {
		$this->purged[] = $table . ( $scope ? ':' . implode( ',', $scope ) : '' );
		$deleted        = 0;
		foreach ( $this->tables[ $table ] ?? array() as $key => $row ) {
			foreach ( $scope as $col => $value ) {
				if ( ( $row[ $col ] ?? null ) !== $value ) {
					continue 2;
				}
			}
			if ( $row['run_id'] !== $run_id ) {
				unset( $this->tables[ $table ][ $key ] );
				$deleted++;
			}
		}
		return $deleted;
	}

	/**
	 * @return array<int, array<string,mixed>>
	 */
	public function rows( string $table ): array {
		return array_values( $this->tables[ $table ] ?? array() );
	}
}
