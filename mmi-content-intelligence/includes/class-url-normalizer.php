<?php
/**
 * Canonical URL normalization for GSC, GA4, and WordPress matching.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * URL normalization utilities.
 */
class MMI_CI_Url_Normalizer {

	/**
	 * Normalize URL for comparison (not for HTTP fetch).
	 *
	 * @param string $url Raw URL.
	 * @param string $preferred_host Optional host to align with site.
	 * @return string Normalized URL or empty.
	 */
	public static function normalize( $url, $preferred_host = '' ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		if ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		}

		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return '';
		}
		// Canonical comparisons treat http/https equivalently on the same host.
		$scheme = 'https';

		$host = strtolower( $parts['host'] );
		if ( '' !== $preferred_host ) {
			$preferred_host = strtolower( $preferred_host );
		}

		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		$path = rawurldecode( $path );
		$path = preg_replace( '#/+#', '/', $path );
		if ( '/' !== $path ) {
			$path = untrailingslashit( $path );
		}

		// Drop query strings and fragments for article matching.
		$normalized = $scheme . '://' . $host . $path;

		return $normalized;
	}

	/**
	 * Hash for indexed lookups.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function hash( $url ) {
		$norm = self::normalize( $url );
		return '' === $norm ? '' : hash( 'sha256', $norm );
	}

	/**
	 * Compare two URLs after normalization.
	 *
	 * @param string $a First URL.
	 * @param string $b Second URL.
	 * @return bool
	 */
	public static function match( $a, $b ) {
		$ha = self::hash( $a );
		$hb = self::hash( $b );
		return '' !== $ha && $ha === $hb;
	}

	/**
	 * GSC site URL format (must match API property URL).
	 *
	 * @param string $site_url Site home URL.
	 * @return string
	 */
	public static function gsc_site_url( $site_url ) {
		$norm = self::normalize( $site_url );
		if ( '' === $norm ) {
			return '';
		}
		// GSC domain properties use sc-domain:example.com — URL properties keep full prefix.
		return trailingslashit( $norm );
	}
}