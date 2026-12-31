<?php
/**
 * @package ClubQuiver
 */

namespace ClubQuiver\Tests\Unit;

use ClubQuiver\Security\KeyVault;
use PHPUnit\Framework\TestCase;

final class KeyVaultTest extends TestCase {

	public function test_round_trip(): void {
		$vault  = new KeyVault( 'site-secret' );
		$stored = $vault->encrypt( 'my-api-key' );

		$this->assertStringNotContainsString( 'my-api-key', $stored );
		$this->assertSame( 'my-api-key', $vault->decrypt( $stored ) );
	}

	public function test_encryption_is_randomised(): void {
		$vault = new KeyVault( 'site-secret' );
		$this->assertNotSame( $vault->encrypt( 'k' ), $vault->encrypt( 'k' ) );
	}

	public function test_different_secret_cannot_decrypt(): void {
		$stored = ( new KeyVault( 'old-secret' ) )->encrypt( 'my-api-key' );
		$this->assertSame( '', ( new KeyVault( 'new-secret' ) )->decrypt( $stored ) );
	}

	public function test_garbage_and_empty_values(): void {
		$vault = new KeyVault( 'site-secret' );
		$this->assertSame( '', $vault->encrypt( '' ) );
		$this->assertSame( '', $vault->decrypt( '' ) );
		$this->assertSame( '', $vault->decrypt( 'plain-text-key' ) );
		$this->assertSame( '', $vault->decrypt( 'grc1:!!!' ) );
	}
}
