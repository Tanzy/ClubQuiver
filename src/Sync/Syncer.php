<?php
/**
 * Copies Golden Records data into local tables in resumable steps.
 *
 * A run walks Resources::order(), one page per request. Each call to step()
 * works for at most $budget seconds, then saves its position so the next
 * cron event (or WP-CLI loop) carries on. This keeps every PHP request short
 * and lets the run pause whenever the 20/minute or 200/hour limit is reached.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Sync;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Api\ApiException;
use ClubQuiver\Api\Client;
use ClubQuiver\Data\RowWriter;
use ClubQuiver\Support\Clock;
use ClubQuiver\Support\KeyValueStore;

final class Syncer {

	public const STATE_KEY    = 'clubquiver_sync_state';
	public const SETTINGS_KEY = 'clubquiver_club_settings';
	public const LAST_OK_KEY  = 'clubquiver_last_success';

	/** A run that hasn't progressed for this long is treated as dead. */
	private const STALE_AFTER = 6 * 3600;

	private const MAX_PAGES   = 500;
	private const MAX_RETRIES = 3;

	/** @var Client */
	private $client;

	/** @var RowWriter */
	private $writer;

	/** @var KeyValueStore */
	private $store;

	/** @var Clock */
	private $clock;

	public function __construct( Client $client, RowWriter $writer, KeyValueStore $store, Clock $clock ) {
		$this->client = $client;
		$this->writer = $writer;
		$this->store  = $store;
		$this->clock  = $clock;
	}

	/**
	 * Begin a new run unless one is already in progress.
	 *
	 * @param bool $force Start over even if a run is in progress.
	 * @return bool True if a new run was started.
	 */
	public function start( bool $force = false ): bool {
		$state = $this->state();
		$now   = $this->clock->now();

		if ( ! $force && $this->is_running( $state ) && ( $now - (float) $state['touched_at'] ) < self::STALE_AFTER ) {
			return false;
		}

		$this->save(
			array(
				'run_id'      => gmdate( 'YmdHis', (int) $now ) . substr( md5( (string) $now ), 0, 6 ),
				'started_at'  => $now,
				'touched_at'  => $now,
				'finished_at' => null,
				'queue'       => Resources::order(),
				'current'     => null,
				'page'        => 1,
				'rows'        => 0,
				'retries'     => 0,
				'results'     => array(),
				'error'       => null,
				'requests'    => 0,
			)
		);
		return true;
	}

	/**
	 * Do up to $budget seconds of work.
	 *
	 * @param float $budget Seconds.
	 * @return array{done: bool, retry_after: int} retry_after: seconds the
	 *         caller should wait before calling step() again.
	 */
	public function step( float $budget = 20.0 ): array {
		$state = $this->state();
		if ( ! $this->is_running( $state ) ) {
			return array(
				'done'        => true,
				'retry_after' => 0,
			);
		}

		$deadline = $this->clock->now() + $budget;

		while ( true ) {
			if ( null === $state['current'] ) {
				if ( ! $state['queue'] ) {
					$this->finish( $state );
					return array(
						'done'        => true,
						'retry_after' => 0,
					);
				}
				$state['current'] = array_shift( $state['queue'] );
				$state['page']    = 1;
				$state['rows']    = 0;
				$state['retries'] = 0;
			}

			$remaining = $deadline - $this->clock->now();
			if ( $remaining <= 0 ) {
				$this->save( $state );
				return array(
					'done'        => false,
					'retry_after' => 0,
				);
			}
			$this->client->set_max_wait( min( $remaining, 20.0 ) );

			try {
				++$state['requests'];
				$more = $this->fetch_page( $state );
			} catch ( ApiException $e ) {
				$outcome = $this->handle_error( $state, $e );
				if ( null !== $outcome ) {
					return $outcome;
				}
				continue;
			}

			if ( $more && $state['page'] < self::MAX_PAGES ) {
				++$state['page'];
				$state['retries'] = 0;
				continue;
			}

			$this->complete_current( $state, 'ok', '' );
		}
	}

	/**
	 * Current run (or last finished run) state, for status screens.
	 *
	 * @return array<string,mixed>
	 */
	public function state(): array {
		$state = $this->store->get( self::STATE_KEY, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * @param array<string,mixed>|null $state State, or null to load it.
	 */
	public function is_running( ?array $state = null ): bool {
		$state = $state ?? $this->state();
		return ! empty( $state['run_id'] ) && empty( $state['finished_at'] );
	}

	/**
	 * Fetch and store one page of the current resource.
	 *
	 * @param array<string,mixed> $state Run state (modified).
	 * @return bool Whether more pages follow.
	 * @throws ApiException On API failure.
	 */
	private function fetch_page( array &$state ): bool {
		$slug = $state['current'];

		if ( Resources::SETTINGS === $slug ) {
			$result = $this->client->get( 'api/settings' );
			$rows   = Client::rows( $result['data'] );
			$this->store->set( self::SETTINGS_KEY, Mapper::club_settings( $rows ? $rows[0] : array() ) );
			$state['rows'] = 1;
			return false;
		}

		$def  = Resources::lists()[ $slug ];
		$page = $this->client->get_page( $def['path'], (int) $state['page'] );

		$rows = array();
		foreach ( $page['rows'] as $record ) {
			$row = call_user_func( $def['mapper'], $record );
			if ( null !== $row ) {
				$rows[] = $row;
			}
		}
		$this->writer->upsert( $def['table'], $rows, $state['run_id'] );
		$state['rows'] += count( $rows );

		return $page['has_more'];
	}

	/**
	 * Decide what an API error means for the run.
	 *
	 * @param array<string,mixed> $state Run state (modified).
	 * @param ApiException        $e     Error.
	 * @return array{done: bool, retry_after: int}|null Null to keep going in this step.
	 */
	private function handle_error( array &$state, ApiException $e ): ?array {
		switch ( $e->kind() ) {
			case ApiException::RATE_LIMITED:
				--$state['requests'];
				$this->save( $state );
				return array(
					'done'        => false,
					'retry_after' => max( 1, $e->retry_after() ),
				);

			case ApiException::AUTH:
				$state['error'] = 'The API key was rejected. Check it in Settings → ClubQuiver, or ask your Club Admin for a new one.';
				$this->complete_current( $state, 'error', $e->getMessage(), false );
				$this->finish( $state, false );
				return array(
					'done'        => true,
					'retry_after' => 0,
				);

			case ApiException::FORBIDDEN:
			case ApiException::NOT_FOUND:
				// Not available to this key's role, or not offered for this club (e.g. UK-only data).
				$this->complete_current( $state, 'skipped', $e->getMessage(), false );
				return null;

			default:
				++$state['retries'];
				if ( $state['retries'] >= self::MAX_RETRIES ) {
					$this->complete_current( $state, 'error', $e->getMessage(), false );
					return null;
				}
				$this->save( $state );
				return array(
					'done'        => false,
					'retry_after' => 60 * $state['retries'],
				);
		}
	}

	/**
	 * Record the result for the current resource and move on.
	 *
	 * @param array<string,mixed> $state   Run state (modified).
	 * @param string              $status  ok | skipped | error.
	 * @param string              $message Detail.
	 * @param bool                $purge   Remove rows not seen in this run.
	 */
	private function complete_current( array &$state, string $status, string $message, bool $purge = true ): void {
		$slug    = $state['current'];
		$deleted = 0;

		if ( $purge && isset( Resources::lists()[ $slug ] ) ) {
			$def     = Resources::lists()[ $slug ];
			$deleted = $this->writer->purge_stale( $def['table'], $state['run_id'], $def['scope'] ?? array() );
		}

		$state['results'][ $slug ] = array(
			'status'  => $status,
			'rows'    => (int) $state['rows'],
			'pages'   => (int) $state['page'],
			'deleted' => $deleted,
			'message' => $message,
		);
		$state['current']          = null;
		$this->save( $state );
	}

	/**
	 * @param array<string,mixed> $state   Run state.
	 * @param bool                $success Whether the run counts as successful.
	 */
	private function finish( array $state, bool $success = true ): void {
		$state['finished_at'] = $this->clock->now();
		$state['queue']       = array();
		$state['current']     = null;
		$this->save( $state );
		if ( $success ) {
			$this->store->set( self::LAST_OK_KEY, $state['finished_at'] );
		}
	}

	/**
	 * @param array<string,mixed> $state Run state.
	 */
	private function save( array $state ): void {
		$state['touched_at'] = $this->clock->now();
		$this->store->set( self::STATE_KEY, $state );
	}
}
