<?php
/**
 * Plugin Name: MMI Site Guard
 * Description: Keeps PHP notices off the public HTML (important for Google crawlers) and repairs broken wp-admin menu entries that cause “Undefined array key 2” noise.
 * Version:     1.0.0
 * Author:      MyMobileIndia
 * Text Domain: mmi-site-guard
 * Requires PHP: 7.4
 *
 * @package MMI_Site_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Never print PHP diagnostics on front-end responses (Discover / Search parse raw HTML).
 */
add_action(
	'init',
	static function () {
		if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		@ini_set( 'display_errors', '0' );
	},
	0
);

/**
 * Drop malformed admin menu rows (missing slug at index 2) before core renders menus.
 */
add_action(
	'admin_menu',
	static function () {
		global $menu, $submenu;

		if ( is_array( $menu ) ) {
			foreach ( $menu as $position => $item ) {
				if ( ! is_array( $item ) || ! isset( $item[2] ) || '' === (string) $item[2] ) {
					unset( $menu[ $position ] );
				}
			}
		}

		if ( is_array( $submenu ) ) {
			foreach ( $submenu as $parent => $items ) {
				if ( ! is_array( $items ) ) {
					unset( $submenu[ $parent ] );
					continue;
				}
				foreach ( $items as $index => $item ) {
					if ( ! is_array( $item ) || ! isset( $item[2] ) || '' === (string) $item[2] ) {
						unset( $submenu[ $parent ][ $index ] );
					}
				}
				if ( empty( $submenu[ $parent ] ) ) {
					unset( $submenu[ $parent ] );
				}
			}
		}
	},
	9999
);