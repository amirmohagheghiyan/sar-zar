<?php
/**
 * Secret encryption at rest.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts API tokens before they are stored in the database.
 *
 * Format prefixes:
 *  - "sz1:" libsodium secretbox (preferred; WordPress ships sodium_compat).
 *  - "sz2:" OpenSSL AES-256-GCM (fallback when sodium is unavailable).
 *  - "sz0:" base64 only (last resort; reported in Site Health).
 */
class Sar_Crypto {

	/**
	 * Raw key material.
	 *
	 * @var string|null
	 */
	private $key_material;

	/**
	 * Constructor.
	 *
	 * @param string|null $key_material Key material; defaults to wp_salt( 'auth' ).
	 */
	public function __construct( $key_material = null ) {
		$this->key_material = $key_material;
	}

	/**
	 * Derived 32-byte key.
	 *
	 * @param string $context Context label.
	 * @return string
	 */
	private function key( $context ) {
		$material = null !== $this->key_material ? $this->key_material : wp_salt( 'auth' );
		return hash_hmac( 'sha256', 'sar-zar|' . $context, (string) $material, true );
	}

	/**
	 * Best available method.
	 *
	 * @return string sodium|openssl|none
	 */
	public static function method() {
		if ( function_exists( 'sodium_crypto_secretbox' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
			return 'sodium';
		}
		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', array_map( 'strtolower', (array) openssl_get_cipher_methods() ), true ) ) {
			return 'openssl';
		}
		return 'none';
	}

	/**
	 * Encrypts a secret.
	 *
	 * @param string      $plain  Plain text.
	 * @param string|null $method Force a method (tests).
	 * @return string Empty string for empty input.
	 */
	public function encrypt( $plain, $method = null ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}
		$method = null === $method ? self::method() : $method;

		if ( 'sodium' === $method ) {
			$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = sodium_crypto_secretbox( $plain, $nonce, $this->key( 'secretbox' ) );
			return 'sz1:' . base64_encode( $nonce . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary-safe storage of ciphertext.
		}
		if ( 'openssl' === $method ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $plain, 'aes-256-gcm', $this->key( 'gcm' ), OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $cipher ) {
				return 'sz2:' . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary-safe storage of ciphertext.
			}
		}
		return 'sz0:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- last-resort storage, flagged in Site Health.
	}

	/**
	 * Decrypts a stored secret.
	 *
	 * @param string $stored Stored value.
	 * @return string Empty string when it cannot be decrypted (e.g. salts changed).
	 */
	public function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored ) {
			return '';
		}
		$prefix  = substr( $stored, 0, 4 );
		$payload = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reverse of encrypt().
		if ( false === $payload ) {
			return '';
		}

		if ( 'sz1:' === $prefix ) {
			if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || strlen( $payload ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}
			$nonce  = substr( $payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$cipher = substr( $payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key( 'secretbox' ) );
			return false === $plain ? '' : $plain;
		}
		if ( 'sz2:' === $prefix ) {
			if ( ! function_exists( 'openssl_decrypt' ) || strlen( $payload ) <= 28 ) {
				return '';
			}
			$iv     = substr( $payload, 0, 12 );
			$tag    = substr( $payload, 12, 16 );
			$cipher = substr( $payload, 28 );
			$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', $this->key( 'gcm' ), OPENSSL_RAW_DATA, $iv, $tag );
			return false === $plain ? '' : $plain;
		}
		if ( 'sz0:' === $prefix ) {
			return $payload;
		}
		return '';
	}

	/**
	 * Masks a secret for display: only the last 4 characters are shown.
	 *
	 * @param string $plain Plain secret.
	 * @return string
	 */
	public static function mask( $plain ) {
		$plain = (string) $plain;
		if ( '' === $plain ) {
			return '';
		}
		$tail = strlen( $plain ) > 8 ? substr( $plain, -4 ) : '';
		return str_repeat( '•', 8 ) . $tail;
	}
}
