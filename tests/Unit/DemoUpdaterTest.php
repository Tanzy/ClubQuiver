<?php
/**
 * The demo add-on's update check: which release asset counts as an update.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiverDemo\Updater;
use PHPUnit\Framework\TestCase;

final class DemoUpdaterTest extends TestCase {

	private const BASE = 'https://github.com/tanzy/clubquiver/releases/download/1.1.0/';

	public function test_version_comes_from_the_asset_name_not_the_release_tag(): void {
		$found = Updater::from_release(
			array(
				'tag_name' => '1.1.0',
				'assets'   => array(
					array( 'name' => 'other.zip', 'browser_download_url' => self::BASE . 'other.zip' ),
					array( 'name' => 'clubquiver-demo-0.2.0.zip', 'browser_download_url' => self::BASE . 'clubquiver-demo-0.2.0.zip' ),
				),
			)
		);
		$this->assertSame( '0.2.0', $found['version'] );
		$this->assertSame( self::BASE . 'clubquiver-demo-0.2.0.zip', $found['package'] );
	}

	public function test_plugin_zip_next_to_the_demo_zip_is_not_mistaken_for_it(): void {
		$assets = array(
			array( 'name' => 'clubquiver-1.1.0.zip', 'browser_download_url' => self::BASE . 'clubquiver-1.1.0.zip' ),
			array( 'name' => 'clubquiver-demo-1.1.0.zip', 'browser_download_url' => self::BASE . 'clubquiver-demo-1.1.0.zip' ),
		);
		$found  = Updater::from_release( array( 'assets' => $assets ) );
		$this->assertSame( '1.1.0', $found['version'] );
		$this->assertSame( self::BASE . 'clubquiver-demo-1.1.0.zip', $found['package'] );
		$this->assertNull( Updater::from_release( array( 'assets' => array( $assets[0] ) ) ) );
	}

	public function test_release_without_the_zip_offers_nothing(): void {
		$this->assertNull( Updater::from_release( array( 'assets' => array() ) ) );
		$this->assertNull( Updater::from_release( array( 'tag_name' => '1.0.0' ) ) );
	}

	public function test_drafts_and_prereleases_are_ignored(): void {
		$assets = array( array( 'name' => 'clubquiver-demo-0.2.0.zip', 'browser_download_url' => self::BASE . 'clubquiver-demo-0.2.0.zip' ) );
		$this->assertNull( Updater::from_release( array( 'prerelease' => true, 'assets' => $assets ) ) );
		$this->assertNull( Updater::from_release( array( 'draft' => true, 'assets' => $assets ) ) );
	}

	public function test_downloads_from_other_places_are_refused(): void {
		$this->assertNull(
			Updater::from_release(
				array( 'assets' => array( array( 'name' => 'clubquiver-demo-0.2.0.zip', 'browser_download_url' => 'https://evil.test/clubquiver-demo-0.2.0.zip' ) ) )
			)
		);
	}

	public function test_filter_leaves_other_plugins_alone(): void {
		$this->assertFalse( Updater::filter( false, array( 'UpdateURI' => 'https://github.com/someone/else' ), 'x/x.php' ) );
	}
}
