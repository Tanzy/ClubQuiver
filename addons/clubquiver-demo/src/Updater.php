<?php
/**
 * Update check for the demo data add-on.
 *
 * The add-on is not on WordPress.org: each ClubQuiver release on GitHub has
 * its zip attached, named clubquiver-demo-<version>.zip. Through WordPress's
 * Update URI header this class offers the newest one on the Plugins screen,
 * with the usual "Update now" link and auto-updates. The version is read from
 * the asset's file name, because the release tag is ClubQuiver's version, not
 * the add-on's. ClubQuiver itself has no such check: it updates from
 * WordPress.org.
 *
 * @package ClubQuiverDemo
 */

namespace ClubQuiverDemo;

defined( 'ABSPATH' ) || exit;

final class Updater {

	/** Must match the Update URI header in clubquiver-demo.php. */
	public const UPDATE_URI = 'https://github.com/tanzy/clubquiver';

	public const API_URL = 'https://api.github.com/repos/tanzy/clubquiver/releases/latest';

	public const CACHE_KEY = 'clubquiver_demo_latest_release';

	public static function register(): void {
		// The hook name is update_plugins_<host of the Update URI>.
		add_filter( 'update_plugins_github.com', array( self::class, 'filter' ), 10, 3 );
	}

	/**
	 * @param mixed                $update      Update data so far, or false.
	 * @param array<string, mixed> $plugin_data Plugin header data.
	 * @param string               $plugin_file Plugin file relative to the plugins folder.
	 * @return mixed
	 */
	public static function filter( $update, $plugin_data, $plugin_file ) {
		if ( ! is_array( $plugin_data ) || ( $plugin_data['UpdateURI'] ?? '' ) !== self::UPDATE_URI ) {
			return $update;
		}
		$release = self::latest_release();
		$found   = null === $release ? null : self::from_release( $release );
		if ( null === $found ) {
			return $update;
		}
		return array(
			'id'           => self::UPDATE_URI . '#clubquiver-demo',
			'slug'         => 'clubquiver-demo',
			'plugin'       => $plugin_file,
			'version'      => $found['version'],
			'url'          => (string) ( $release['html_url'] ?? self::UPDATE_URI ),
			'package'      => $found['package'],
			'tested'       => '',
			'requires_php' => '7.4',
		);
	}

	/**
	 * Picks the demo zip out of a GitHub release (as decoded from the API).
	 *
	 * @param array<string, mixed> $release GitHub release.
	 * @return array{version: string, package: string}|null
	 */
	public static function from_release( array $release ): ?array {
		if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) || empty( $release['assets'] ) || ! is_array( $release['assets'] ) ) {
			return null;
		}
		foreach ( $release['assets'] as $asset ) {
			if ( ! is_array( $asset ) ) {
				continue;
			}
			$name = (string) ( $asset['name'] ?? '' );
			$url  = (string) ( $asset['browser_download_url'] ?? '' );
			if ( 1 === preg_match( '/^clubquiver-demo-(\d+\.\d+\.\d+)\.zip$/', $name, $m )
				&& 0 === strpos( $url, 'https://github.com/tanzy/clubquiver/releases/download/' ) ) {
				return array(
					'version' => $m[1],
					'package' => $url,
				);
			}
		}
		return null;
	}

	/** The latest release, cached for twelve hours (an empty result for an hour, so failures don't hammer GitHub). */
	private static function latest_release(): ?array {
		$cached = get_site_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}
		$response = wp_remote_get(
			self::API_URL,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		$data     = array();
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $decoded ) ) {
				$data = $decoded;
			}
		}
		set_site_transient( self::CACHE_KEY, $data, $data ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $data ? $data : null;
	}
}
