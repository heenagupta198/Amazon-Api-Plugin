<?php
/**
 * Minimal bootstrap for unit tests (no full WordPress stack).
 *
 * @package MMI_Content_Intelligence
 */

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://www.mymobileindia.com' . (string) $path;
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $string ) {
		return rtrim( (string) $string, '/' );
	}
}

if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $string ) {
		return rtrim( (string) $string, '/' ) . '/';
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-url-normalizer.php';
require_once dirname( __DIR__ ) . '/includes/class-scoring-engine.php';