<?php
/**
 * Wires the plugin into WordPress.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Admin\SettingsPage;
use ClubQuiver\Api\Client;
use ClubQuiver\Api\RateLimiter;
use ClubQuiver\Api\WpHttpTransport;
use ClubQuiver\Blocks\ClubRecordsBlock;
use ClubQuiver\Blocks\HandicapsBlock;
use ClubQuiver\Blocks\LeaderboardBlock;
use ClubQuiver\Data\Schema;
use ClubQuiver\Data\WpdbWriter;
use ClubQuiver\Support\OptionStore;
use ClubQuiver\Support\SystemClock;
use ClubQuiver\Sync\Syncer;
use ClubQuiver\Sync\WeeklySchedule;

final class Plugin {

	public const HOOK_START = 'clubquiver_sync_start';
	public const HOOK_STEP  = 'clubquiver_sync_step';

	private const CACHE_VERSION = 'clubquiver_cache_version';

	/** Seconds of work per cron step; well under typical PHP time limits. */
	private const STEP_BUDGET = 20.0;

	public static function boot(): void {
		Schema::maybe_install();

		add_filter( 'cron_schedules', array( self::class, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Intervals are 2–24 hours.
		add_action( self::HOOK_START, array( self::class, 'run_scheduled' ) );
		add_action( self::HOOK_STEP, array( self::class, 'run_step' ) );
		add_action( 'init', array( LeaderboardBlock::class, 'register' ) );
		add_action( 'init', array( ClubRecordsBlock::class, 'register' ) );
		add_action( 'init', array( HandicapsBlock::class, 'register' ) );

		if ( is_admin() ) {
			SettingsPage::register();
			add_action( 'admin_init', array( self::class, 'ensure_scheduled' ) );
			add_action( 'admin_init', array( self::class, 'privacy_policy_text' ) );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'clubquiver', Cli\Command::class );
		}
	}

	public static function activate(): void {
		Schema::install();
		add_filter( 'cron_schedules', array( self::class, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Intervals are 2–24 hours.
		self::reschedule();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK_START );
		wp_clear_scheduled_hook( self::HOOK_STEP );
	}

	public static function user_agent(): string {
		return sprintf( 'ClubQuiver/%s (+%s)', CLUBQUIVER_VERSION, home_url( '/' ) );
	}

	public static function client( ?string $api_key = null ): Client {
		$store = new OptionStore();
		$clock = new SystemClock();
		return new Client(
			new WpHttpTransport(),
			new RateLimiter( $store, $clock ),
			null === $api_key ? Settings::api_key() : $api_key,
			self::user_agent(),
			Settings::api_base_url()
		);
	}

	public static function syncer(): Syncer {
		return new Syncer( self::client(), new WpdbWriter(), new OptionStore(), new SystemClock() );
	}

	/**
	 * @param array<string, array{interval:int, display:string}> $schedules Schedules.
	 * @return array<string, array{interval:int, display:string}>
	 */
	public static function cron_schedules( array $schedules ): array {
		foreach ( Settings::INTERVALS as $hours ) {
			$schedules[ 'clubquiver_every_' . $hours . 'h' ] = array(
				'interval' => $hours * HOUR_IN_SECONDS,
				/* translators: %d: number of hours. */
				'display'  => sprintf( __( 'Every %d hours (ClubQuiver sync)', 'clubquiver' ), $hours ),
			);
		}
		return $schedules;
	}

	/**
	 * (Re)create the sync schedule from the settings: a recurring event every
	 * N hours, or a single event at the next chosen day and time (each run
	 * queues the one after it).
	 */
	public static function reschedule(): void {
		wp_clear_scheduled_hook( self::HOOK_START );
		if ( ! Settings::can_connect() ) {
			return;
		}
		$s = Settings::all();
		if ( Settings::SCHEDULE_DAYS === $s['schedule'] ) {
			self::schedule_next_day_run();
			return;
		}
		$hours = (int) $s['interval_hours'];
		if ( ! in_array( $hours, Settings::INTERVALS, true ) ) {
			$hours = 4;
		}
		// Start a few minutes from now, offset randomly so sites don't all hit the API at once.
		wp_schedule_event( time() + wp_rand( 60, 900 ), 'clubquiver_every_' . $hours . 'h', self::HOOK_START );
	}

	/**
	 * The next chosen-day run time (Unix), or null if none can be worked out.
	 */
	public static function next_day_run(): ?int {
		$s = Settings::all();
		return ( new WeeklySchedule( (array) $s['sync_days'], (string) $s['sync_time'] ) )
			->next_run( new \DateTimeImmutable( '@' . time() ), wp_timezone() );
	}

	/**
	 * Queue the next chosen-day run, up to 10 minutes after the chosen time
	 * so sites with the same choice don't all hit the API at once.
	 */
	private static function schedule_next_day_run(): void {
		$next = self::next_day_run();
		if ( null !== $next && ! wp_next_scheduled( self::HOOK_START ) ) {
			wp_schedule_single_event( $next + wp_rand( 0, 600 ), self::HOOK_START );
		}
	}

	/**
	 * Cron callback for the scheduled sync: run it, then queue the next
	 * chosen-day run when syncing on chosen days.
	 */
	public static function run_scheduled(): void {
		if ( Settings::SCHEDULE_DAYS === Settings::all()['schedule'] && Settings::can_connect() ) {
			self::schedule_next_day_run();
		}
		self::run_start();
	}

	/**
	 * Put the schedule back if the event has gone missing (e.g. a cron
	 * failure dropped the single chosen-day event).
	 */
	public static function ensure_scheduled(): void {
		if ( Settings::can_connect() && ! wp_next_scheduled( self::HOOK_START ) ) {
			self::reschedule();
		}
	}

	/**
	 * Start a sync run (cron, "Sync now" button).
	 *
	 * @param bool $force Restart even if a run is in progress.
	 */
	public static function run_start( bool $force = false ): bool {
		if ( ! Settings::can_connect() ) {
			return false;
		}
		$started = self::syncer()->start( $force );
		if ( $started ) {
			self::queue_step( 1 );
		}
		return $started;
	}

	/**
	 * Run one bounded step and queue the next one if needed.
	 */
	public static function run_step(): void {
		$result = self::syncer()->step( self::STEP_BUDGET );
		self::after_step( $result );
	}

	/**
	 * @param array{done: bool, retry_after: int} $result Step result.
	 */
	public static function after_step( array $result ): void {
		if ( $result['done'] ) {
			self::bump_cache_version();
			return;
		}
		self::queue_step( max( 5, $result['retry_after'] ) );
	}

	private static function queue_step( int $delay ): void {
		if ( ! wp_next_scheduled( self::HOOK_STEP ) ) {
			wp_schedule_single_event( time() + $delay, self::HOOK_STEP );
		}
	}

	public static function cache_version(): string {
		return (string) get_option( self::CACHE_VERSION, '1' );
	}

	/**
	 * Invalidate rendered blocks (after a sync or a settings change).
	 */
	public static function bump_cache_version(): void {
		update_option( self::CACHE_VERSION, uniqid( '', true ), true );
	}

	public static function privacy_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . esc_html__(
			'This site shows archery results from our club\'s Golden Records Online account: names, rounds shot, scores, handicaps, classifications and club records. Members\' names appear only if they have given consent in Golden Records Online; juniors are shown by initials. Contact details, dates of birth and other personal information held in Golden Records Online are never copied to this site.',
			'clubquiver'
		) . '</p>';
		wp_add_privacy_policy_content( __( 'ClubQuiver for Golden Records', 'clubquiver' ), $text );
	}
}
