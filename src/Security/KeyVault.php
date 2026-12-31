<?php
/**
 * Encrypts the Golden Records API key at rest.
 *
 * The encryption key is derived from a site secret (WordPress's AUTH salt),
 * so a database dump alone doesn't reveal the API key. If the salts are
 * rotated, decryption fails and the admin is asked to enter the key again.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\Security;

defined( 'ABSPATH' ) || exit;

final class KeyVault {

	private const PREFIX = 'grc1:';

	/** @var string 32-byte key. */
	private $key;

	/**
	 * @param string $secret Site secret; must be non-empty.
	 * @throws \InvalidArgumentException If the secret is empty.
	 */
	public function __construct( string $secret ) {
		if ( '' === $secret ) {
			throw new \InvalidArgumentException( 'KeyVault needs a non-empty secret.' );
		}
		$this->key = sodium_crypto_generichash( 'clubquiver-api-key|' . $secret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	public function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::PREFIX . sodium_bin2base64( $nonce . sodium_crypto_secretbox( $plain, $nonce, $this->key ), SODIUM_BASE64_VARIANT_ORIGINAL );
	}

	/**
	 * @param string $stored Value produced by encrypt().
	 * @return string Plain text, or '' if missing or undecryptable.
	 */
	public function decrypt( string $stored ): string {
		if ( 0 !== strpos( $stored, self::PREFIX ) ) {
			return '';
		}
		try {
			$raw = sodium_base642bin( substr( $stored, strlen( self::PREFIX ) ), SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException $e ) {
			return '';
		}
		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$this->key
		);
		return false === $plain ? '' : $plain;
	}
}
