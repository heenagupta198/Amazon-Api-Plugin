<?php
/**
 * Encrypt sensitive values at rest using WordPress salts.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * AES-256-CBC encryption helper.
 */
class MMI_CI_Encryption {

	/**
	 * Derive binary key from WP salts.
	 *
	 * @return string 32 bytes.
	 */
	private static function key() {
		$material = wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) . wp_salt( 'logged_in' );
		return hash( 'sha256', $material, true );
	}

	/**
	 * @param string $plaintext Plain text.
	 * @return string Base64 payload or empty on failure.
	 */
	public static function encrypt( $plaintext ) {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return base64_encode( $plaintext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- fallback only.
		}

		$iv_len = openssl_cipher_iv_length( 'AES-256-CBC' );
		$iv     = random_bytes( $iv_len );
		$cipher = openssl_encrypt( $plaintext, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return '';
		}

		return base64_encode( $iv . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * @param string $payload Encrypted payload.
	 * @return string
	 */
	public static function decrypt( $payload ) {
		if ( '' === $payload ) {
			return '';
		}

		$raw = base64_decode( $payload, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return '';
		}

		if ( ! function_exists( 'openssl_decrypt' ) ) {
			return $raw;
		}

		$iv_len = openssl_cipher_iv_length( 'AES-256-CBC' );
		if ( strlen( $raw ) <= $iv_len ) {
			return '';
		}

		$iv     = substr( $raw, 0, $iv_len );
		$cipher = substr( $raw, $iv_len );
		$plain  = openssl_decrypt( $cipher, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, $iv );

		return false === $plain ? '' : $plain;
	}
}