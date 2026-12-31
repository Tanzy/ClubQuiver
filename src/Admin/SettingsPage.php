<?php
/**
 * Settings → ClubQuiver: API key, sync schedule, privacy and sync status.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Admin;

defined( 'ABSPATH' ) || exit;

use ClubQuiver\Api\ApiException;
use ClubQuiver\Api\Client;
use ClubQuiver\Data\Repository;
use ClubQuiver\Data\Schema;
use ClubQuiver\Plugin;
use ClubQuiver\Privacy\NamePolicy;
use ClubQuiver\Settings;
use ClubQuiver\Sync\Mapper;
use ClubQuiver\Sync\Syncer;
use ClubQuiver\Sync\WeeklySchedule;

final class SettingsPage {

	private const SLUG   = 'clubquiver';
	private const NOTICE = 'clubquiver_admin_notice_';

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_clubquiver_save', array( self::class, 'save' ) );
		add_action( 'admin_post_clubquiver_test', array( self::class, 'test_connection' ) );
		add_action( 'admin_post_clubquiver_sync', array( self::class, 'sync_now' ) );
		add_action( 'admin_post_clubquiver_retry_tables', array( self::class, 'retry_tables' ) );
		add_action( 'admin_notices', array( self::class, 'tables_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CLUBQUIVER_FILE ), array( self::class, 'action_links' ) );
	}

	public static function menu(): void {
		add_options_page(
			__( 'ClubQuiver', 'clubquiver' ),
			__( 'ClubQuiver', 'clubquiver' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * @param string[] $links Plugin row links.
	 * @return string[]
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'clubquiver' ) . '</a>' );
		return $links;
	}

	private static function url(): string {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'clubquiver' ), 403 );
		}
		check_admin_referer( $action );
	}

	public static function save(): void {
		self::guard( 'clubquiver_save' );
		check_admin_referer( 'clubquiver_save' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in guard().
		$in     = wp_unslash( $_POST );
		$before = Settings::all();

		$schedule  = self::choice( $in['schedule'] ?? '', array( Settings::SCHEDULE_INTERVAL, Settings::SCHEDULE_DAYS ), Settings::SCHEDULE_INTERVAL );
		$sync_days = WeeklySchedule::clean_days( $in['sync_days'] ?? array() );
		$sync_time = WeeklySchedule::clean_time( $in['sync_time'] ?? '' );
		$no_days   = Settings::SCHEDULE_DAYS === $schedule && ! $sync_days;
		if ( $no_days ) {
			// Nothing to run on: keep the previous schedule rather than never syncing.
			$schedule  = $before['schedule'];
			$sync_days = $before['sync_days'];
		}

		$values = array(
			'interval_hours'  => in_array( (int) ( $in['interval_hours'] ?? 4 ), Settings::INTERVALS, true ) ? (int) $in['interval_hours'] : 4,
			'schedule'        => $schedule,
			'sync_days'       => $sync_days,
			'sync_time'       => '' !== $sync_time ? $sync_time : $before['sync_time'],
			'name_format'     => self::choice( $in['name_format'] ?? '', array( NamePolicy::FULL, NamePolicy::FIRST_INITIAL, NamePolicy::INITIALS ), NamePolicy::FULL ),
			'junior_format'   => self::choice( $in['junior_format'] ?? '', array( NamePolicy::FULL, NamePolicy::FIRST_INITIAL, NamePolicy::INITIALS ), NamePolicy::INITIALS ),
			'non_consent'     => self::choice( $in['non_consent'] ?? '', array( NamePolicy::ANONYMISE, NamePolicy::HIDE ), NamePolicy::ANONYMISE ),
			'require_consent' => ! empty( $in['require_consent'] ),
		);
		Settings::update( $values );

		$key_changed = false;
		if ( ! empty( $in['remove_api_key'] ) ) {
			Settings::set_api_key( '' );
			$key_changed = true;
		} elseif ( isset( $in['api_key'] ) && '' !== trim( (string) $in['api_key'] ) ) {
			Settings::set_api_key( sanitize_text_field( (string) $in['api_key'] ) );
			$key_changed = true;
		}
		// phpcs:enable

		$schedule_changed = false;
		foreach ( array( 'interval_hours', 'schedule', 'sync_days', 'sync_time' ) as $k ) {
			$schedule_changed = $schedule_changed || $before[ $k ] !== $values[ $k ];
		}
		if ( $key_changed || $schedule_changed ) {
			Plugin::reschedule();
		}
		Plugin::bump_cache_version();

		if ( $no_days ) {
			self::notice( 'warning', __( 'Settings saved, but the sync schedule was not changed: tick at least one day to sync on chosen days.', 'clubquiver' ) );
		} else {
			self::notice( 'success', __( 'Settings saved.', 'clubquiver' ) );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function test_connection(): void {
		self::guard( 'clubquiver_test' );

		try {
			$result   = Plugin::client()->get( 'api/settings' );
			$rows     = Client::rows( $result['data'] );
			$settings = Mapper::club_settings( $rows ? $rows[0] : array() );
			update_option( Syncer::SETTINGS_KEY, $settings, false );
			self::notice(
				'success',
				sprintf(
					/* translators: 1: club name, 2: user the key belongs to. */
					__( 'Connected to Golden Records Online. Club: %1$s. Key belongs to: %2$s.', 'clubquiver' ),
					'' !== $settings['club_name'] ? $settings['club_name'] : __( '(not given)', 'clubquiver' ),
					'' !== $settings['user_name'] ? $settings['user_name'] : __( '(not given)', 'clubquiver' )
				)
			);
		} catch ( ApiException $e ) {
			self::notice( 'error', self::explain( $e ) );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	public static function sync_now(): void {
		self::guard( 'clubquiver_sync' );

		if ( ! Settings::can_connect() ) {
			self::notice( 'error', __( 'Add an API key first.', 'clubquiver' ) );
		} elseif ( Plugin::run_start( false ) ) {
			self::notice( 'success', __( 'Sync started. It runs in the background; refresh this page to follow progress.', 'clubquiver' ) );
		} else {
			self::notice( 'warning', __( 'A sync is already running.', 'clubquiver' ) );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Tell the admin when the tables are missing, on the Plugins screen and
	 * on the settings page, with a button to try creating them again.
	 */
	public static function tables_notice(): void {
		$error = get_option( Schema::ERROR_OPTION );
		if ( ! $error || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ( 'plugins' !== $screen->id && false === strpos( $screen->id, 'clubquiver' ) ) ) {
			return;
		}
		?>
		<div class="notice notice-error"><p>
			<?php
			printf(
				/* translators: %s: database error message. */
				esc_html__( 'ClubQuiver could not create its database tables, so it cannot store data yet. The database said: %s', 'clubquiver' ),
				'<code>' . esc_html( (string) $error ) . '</code>'
			);
			?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="clubquiver_retry_tables">
			<?php wp_nonce_field( 'clubquiver_retry_tables' ); ?>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Try again', 'clubquiver' ); ?></button></p>
		</form></div>
		<?php
	}

	public static function retry_tables(): void {
		self::guard( 'clubquiver_retry_tables' );

		if ( Schema::install() ) {
			self::notice( 'success', __( 'The database tables were created.', 'clubquiver' ) );
		} else {
			self::notice( 'error', __( 'The tables still could not be created. See the message at the top of this page.', 'clubquiver' ) );
		}

		wp_safe_redirect( self::url() );
		exit;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = Settings::all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'ClubQuiver', 'clubquiver' ); ?></h1>
			<?php self::print_notice(); ?>
			<?php if ( ! Settings::uses_default_api() ) : ?>
				<div class="notice notice-warning"><p>
					<?php
					printf(
						/* translators: %s: API address. */
						esc_html__( 'Development mode: the plugin is using the API at %s instead of Golden Records Online. Your API key is sent there. This is set by CLUBQUIVER_API_BASE_URL in wp-config.php or the clubquiver_api_base_url filter.', 'clubquiver' ),
						'<code>' . esc_html( Settings::api_base_url() ) . '</code>'
					);
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( Settings::api_key_unreadable() ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The saved API key can no longer be read (the site\'s security keys may have changed). Please enter it again.', 'clubquiver' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="clubquiver_save" />
				<?php wp_nonce_field( 'clubquiver_save' ); ?>

				<h2><?php esc_html_e( 'Connection', 'clubquiver' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="grc-api-key"><?php esc_html_e( 'API key', 'clubquiver' ); ?></label></th>
						<td>
							<input type="password" id="grc-api-key" name="api_key" class="regular-text" autocomplete="off" value=""
								placeholder="<?php echo esc_attr( Settings::has_api_key() ? __( 'Saved — enter a new key to replace it', 'clubquiver' ) : '' ); ?>" />
							<?php if ( Settings::has_api_key() ) : ?>
								<label><input type="checkbox" name="remove_api_key" value="1" /> <?php esc_html_e( 'Remove saved key', 'clubquiver' ); ?></label>
							<?php endif; ?>
							<p class="description">
								<?php esc_html_e( 'Find it under your account at archery-records.net/account. For a website, ask your Club Admin for a key from a Guest (read-only) user: this plugin never changes data, and a read-only key means it never could.', 'clubquiver' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sync schedule', 'clubquiver' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Sync schedule', 'clubquiver' ); ?></legend>
								<p>
									<label><input type="radio" name="schedule" value="<?php echo esc_attr( Settings::SCHEDULE_INTERVAL ); ?>" <?php checked( $s['schedule'], Settings::SCHEDULE_INTERVAL ); ?> />
										<?php esc_html_e( 'Every', 'clubquiver' ); ?></label>
									<label for="grc-interval" class="screen-reader-text"><?php esc_html_e( 'Hours between syncs', 'clubquiver' ); ?></label>
									<select id="grc-interval" name="interval_hours">
										<?php foreach ( Settings::INTERVALS as $h ) : ?>
											<option value="<?php echo esc_attr( (string) $h ); ?>" <?php selected( (int) $s['interval_hours'], $h ); ?>>
												<?php /* translators: %d: hours. */ echo esc_html( sprintf( _n( '%d hour', '%d hours', $h, 'clubquiver' ), $h ) ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</p>
								<p>
									<label><input type="radio" name="schedule" value="<?php echo esc_attr( Settings::SCHEDULE_DAYS ); ?>" <?php checked( $s['schedule'], Settings::SCHEDULE_DAYS ); ?> />
										<?php esc_html_e( 'On these days:', 'clubquiver' ); ?></label>
								</p>
								<p style="margin-left:1.75em">
									<?php foreach ( self::weekdays() as $d => $name ) : ?>
										<label style="margin-right:1em;white-space:nowrap"><input type="checkbox" name="sync_days[]" value="<?php echo esc_attr( (string) $d ); ?>" <?php checked( in_array( $d, (array) $s['sync_days'], true ) ); ?> />
											<?php echo esc_html( $name ); ?></label>
									<?php endforeach; ?>
								</p>
								<p style="margin-left:1.75em">
									<label for="grc-sync-time"><?php esc_html_e( 'at', 'clubquiver' ); ?></label>
									<input type="time" id="grc-sync-time" name="sync_time" value="<?php echo esc_attr( (string) $s['sync_time'] ); ?>" required />
								</p>
							</fieldset>
							<p class="description">
								<?php
								printf(
									/* translators: %s: the site's time zone, e.g. Europe/London. */
									esc_html__( 'Tick one day to sync once a week. Times are in the site\'s time zone (%s); a sync starts within 10 minutes after the chosen time, or at the first visit to the site after it.', 'clubquiver' ),
									esc_html( wp_timezone_string() )
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Privacy', 'clubquiver' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Consent', 'clubquiver' ); ?></th>
						<td>
							<label><input type="checkbox" name="require_consent" value="1" <?php checked( (bool) $s['require_consent'] ); ?> />
								<?php esc_html_e( 'Only name archers whose consent box is ticked in Golden Records Online (recommended)', 'clubquiver' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="grc-non-consent"><?php esc_html_e( 'Archers without consent', 'clubquiver' ); ?></label></th>
						<td>
							<select id="grc-non-consent" name="non_consent">
								<option value="anonymise" <?php selected( $s['non_consent'], NamePolicy::ANONYMISE ); ?>><?php esc_html_e( 'Show the score as “Club archer”', 'clubquiver' ); ?></option>
								<option value="hide" <?php selected( $s['non_consent'], NamePolicy::HIDE ); ?>><?php esc_html_e( 'Leave the row out', 'clubquiver' ); ?></option>
							</select>
						</td>
					</tr>
					<?php
					self::format_row( 'name_format', __( 'Adult names', 'clubquiver' ), $s['name_format'] );
					self::format_row( 'junior_format', __( 'Junior names', 'clubquiver' ), $s['junior_format'] );
					?>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php self::render_status(); ?>
		</div>
		<?php
	}

	/**
	 * Weekday numbers (0 = Sunday) and names, starting on the site's "Week starts on" day.
	 *
	 * @return array<int, string>
	 */
	private static function weekdays(): array {
		global $wp_locale;
		$start = (int) get_option( 'start_of_week', 1 );
		$days  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$d          = ( $start + $i ) % 7;
			$days[ $d ] = $wp_locale ? $wp_locale->get_weekday( $d ) : (string) $d;
		}
		return $days;
	}

	private static function format_row( string $name, string $label, string $value ): void {
		$options = array(
			NamePolicy::FULL          => __( 'Full name (Jane Smith)', 'clubquiver' ),
			NamePolicy::FIRST_INITIAL => __( 'First name and initial (Jane S.)', 'clubquiver' ),
			NamePolicy::INITIALS      => __( 'Initials (JS)', 'clubquiver' ),
		);
		echo '<tr><th scope="row"><label for="grc-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="grc-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $options as $k => $text ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $value, $k, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	private static function render_status(): void {
		$syncer  = Plugin::syncer();
		$state   = $syncer->state();
		$last_ok = (float) get_option( Syncer::LAST_OK_KEY, 0 );
		$club    = get_option( Syncer::SETTINGS_KEY, array() );
		$counts  = ( new Repository() )->counts();
		?>
		<h2><?php esc_html_e( 'Sync status', 'clubquiver' ); ?></h2>

		<?php if ( ! empty( $club['club_name'] ) ) : ?>
			<p><?php /* translators: %s: club name. */ echo esc_html( sprintf( __( 'Club: %s', 'clubquiver' ), $club['club_name'] ) ); ?></p>
		<?php endif; ?>

		<p>
			<?php
			if ( $syncer->is_running( $state ) ) {
				/* translators: %s: resource being synced. */
				echo esc_html( sprintf( __( 'Sync in progress (currently: %s).', 'clubquiver' ), $state['current'] ?? __( 'starting', 'clubquiver' ) ) );
			} elseif ( $last_ok ) {
				/* translators: %s: human time difference. */
				echo esc_html( sprintf( __( 'Last successful sync: %s ago.', 'clubquiver' ), human_time_diff( (int) $last_ok ) ) );
			} else {
				esc_html_e( 'No successful sync yet.', 'clubquiver' );
			}
			$next = wp_next_scheduled( Plugin::HOOK_START );
			if ( $next ) {
				echo ' ' . esc_html(
					sprintf(
						/* translators: 1: human time difference, 2: date and time. */
						__( 'Next scheduled sync in %1$s (%2$s).', 'clubquiver' ),
						human_time_diff( time(), $next ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $next )
					)
				);
			}
			?>
		</p>

		<?php if ( ! empty( $state['error'] ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $state['error'] ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! empty( $state['results'] ) ) : ?>
			<table class="widefat striped" style="max-width:48rem">
				<thead><tr>
					<th><?php esc_html_e( 'Data', 'clubquiver' ); ?></th>
					<th><?php esc_html_e( 'Result', 'clubquiver' ); ?></th>
					<th><?php esc_html_e( 'Rows', 'clubquiver' ); ?></th>
					<th><?php esc_html_e( 'Detail', 'clubquiver' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $state['results'] as $slug => $r ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $slug ); ?></td>
						<td><?php echo esc_html( self::status_label( (string) $r['status'] ) ); ?></td>
						<td><?php echo esc_html( (string) (int) $r['rows'] ); ?></td>
						<td><?php echo esc_html( 'skipped' === $r['status'] ? __( 'Not available to this key, or not offered for this club (handicaps and classifications are UK only).', 'clubquiver' ) : (string) $r['message'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<p><?php echo esc_html( self::counts_line( $counts ) ); ?></p>

		<p>
			<?php self::action_button( 'clubquiver_test', __( 'Test connection', 'clubquiver' ), 'secondary' ); ?>
			<?php self::action_button( 'clubquiver_sync', __( 'Sync now', 'clubquiver' ), 'primary' ); ?>
		</p>
		<?php
	}

	private static function action_button( string $action, string $label, string $type ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-inline-end:.5em">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action );
		submit_button( $label, $type, 'submit', false );
		echo '</form>';
	}

	/**
	 * @param array<string,int> $counts Row counts.
	 */
	private static function counts_line( array $counts ): string {
		return sprintf(
			/* translators: 1: members, 2: scores, 3: club records, 4: personal bests. */
			__( 'Stored: %1$d members, %2$d scores, %3$d club records, %4$d personal bests.', 'clubquiver' ),
			$counts['members'] ?? 0,
			$counts['scores'] ?? 0,
			$counts['club_records'] ?? 0,
			$counts['personal_bests'] ?? 0
		);
	}

	private static function status_label( string $status ): string {
		switch ( $status ) {
			case 'ok':
				return __( 'Updated', 'clubquiver' );
			case 'skipped':
				return __( 'Skipped', 'clubquiver' );
			default:
				return __( 'Failed', 'clubquiver' );
		}
	}

	private static function explain( ApiException $e ): string {
		switch ( $e->kind() ) {
			case ApiException::AUTH:
				return __( 'Golden Records Online rejected the API key. Check it, or ask your Club Admin to issue a new one.', 'clubquiver' );
			case ApiException::FORBIDDEN:
				return __( 'The key works, but its role isn\'t allowed to read club settings.', 'clubquiver' );
			case ApiException::RATE_LIMITED:
				return __( 'The API rate limit has been reached. Try again in a minute.', 'clubquiver' );
			default:
				/* translators: %s: error detail. */
				return sprintf( __( 'Could not reach Golden Records Online: %s', 'clubquiver' ), $e->getMessage() );
		}
	}

	/**
	 * @param mixed    $value   Submitted value.
	 * @param string[] $allowed Allowed values.
	 * @param string   $fallback Fallback.
	 */
	private static function choice( $value, array $allowed, string $fallback ): string {
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	private static function notice( string $type, string $message ): void {
		set_transient(
			self::NOTICE . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}

	private static function print_notice(): void {
		$key    = self::NOTICE . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $notice['type'] ),
			esc_html( $notice['message'] )
		);
	}
}
