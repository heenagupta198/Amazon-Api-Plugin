<?php
/**
 * Yoast SEO post-level robots and sitemap integration.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Yoast integration (no global setting changes).
 */
class MMI_CI_Yoast_Integration {

	/**
	 * Whether Yoast is active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Meta' );
	}

	/**
	 * Read current robots/noindex state for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return string Human-readable robots state.
	 */
	public static function get_robots_state( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! self::is_active() ) {
			return 'unknown';
		}

		$noindex = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
		if ( '1' === (string) $noindex ) {
			return 'noindex';
		}
		if ( '2' === (string) $noindex ) {
			return 'default';
		}
		return 'index';
	}

	/**
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_sitemap_eligible( $post_id ) {
		if ( ! self::is_active() ) {
			return true;
		}
		return 'noindex' !== self::get_robots_state( $post_id );
	}

	/**
	 * Apply noindex at post level (approved admin action only).
	 *
	 * @param int    $post_id Post ID.
	 * @param int    $admin_id Admin user.
	 * @param string $reason Reason.
	 * @return array{success:bool,message:string,verification:string}
	 */
	public static function apply_noindex( $post_id, $admin_id, $reason ) {
		if ( MMI_CI_Settings::get( 'report_only_mode', true ) ) {
			return array(
				'success'      => false,
				'message'      => __( 'Report-only mode is enabled; noindex cannot be applied.', 'mmi-content-intelligence' ),
				'verification' => 'blocked',
			);
		}

		if ( ! self::is_active() ) {
			return array(
				'success'      => false,
				'message'      => __( 'Yoast SEO is not active.', 'mmi-content-intelligence' ),
				'verification' => 'failed',
			);
		}

		$post_id  = absint( $post_id );
		$original = self::get_robots_state( $post_id );
		$url      = get_permalink( $post_id );

		update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '1' );

		$html_ok    = self::verify_html_robots( $post_id );
		$sitemap_ok = ! self::is_sitemap_eligible( $post_id );

		$verification = ( $html_ok && $sitemap_ok ) ? 'passed' : 'failed';
		$action_id    = self::record_action( $post_id, $url, 'noindex_apply', $original, 'noindex', $admin_id, $reason, $verification );

		if ( 'failed' === $verification ) {
			MMI_CI_Logger::log( 'error', 'Yoast noindex verification failed', array( 'post_id' => $post_id ) );
		}

		return array(
			'success'      => 'passed' === $verification,
			'message'      => 'passed' === $verification
				? __( 'Noindex applied and verified.', 'mmi-content-intelligence' )
				: __( 'Noindex meta updated but verification failed; review required.', 'mmi-content-intelligence' ),
			'verification' => $verification,
			'action_id'    => $action_id,
		);
	}

	/**
	 * Restore prior robots setting.
	 *
	 * @param int $action_id Prior action ID.
	 * @param int $admin_id Admin.
	 * @return array{success:bool,message:string}
	 */
	public static function rollback_action( $action_id, $admin_id ) {
		global $wpdb;

		$table = MMI_CI_Database::table( 'actions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint( $action_id ) ),
			ARRAY_A
		);

		if ( empty( $row ) ) {
			return array( 'success' => false, 'message' => __( 'Action not found.', 'mmi-content-intelligence' ) );
		}

		$post_id = (int) $row['post_id'];
		$restore = $row['original_robots'];

		self::set_robots_from_state( $post_id, $restore );

		$html_ok    = self::verify_html_robots( $post_id );
		$sitemap_ok = self::is_sitemap_eligible( $post_id ) || 'noindex' === $restore;

		$verification = ( $html_ok ) ? 'passed' : 'failed';

		self::record_action(
			$post_id,
			$row['canonical_url'],
			'rollback',
			$row['new_robots'],
			$restore,
			$admin_id,
			__( 'Rollback of previous noindex action.', 'mmi-content-intelligence' ),
			$verification,
			(int) $row['id']
		);

		return array(
			'success' => 'passed' === $verification,
			'message' => __( 'Rollback completed.', 'mmi-content-intelligence' ),
		);
	}

	/**
	 * @param int    $post_id Post ID.
	 * @param string $state State label.
	 */
	private static function set_robots_from_state( $post_id, $state ) {
		switch ( $state ) {
			case 'noindex':
				update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '1' );
				break;
			case 'default':
				update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '2' );
				break;
			default:
				update_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', '0' );
				break;
		}
	}

	/**
	 * Verify rendered robots contains noindex when expected.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function verify_html_robots( $post_id ) {
		$url = get_permalink( $post_id );
		if ( ! $url ) {
			return false;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 15,
				'sslverify' => true,
				'headers'   => array(
					'User-Agent' => 'MMI-Content-Intelligence-Verifier/1.0',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 400 ) {
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		$expected_noindex = ( 'noindex' === self::get_robots_state( $post_id ) );

		$has_noindex = ( false !== stripos( $body, 'noindex' ) );

		return $expected_noindex ? $has_noindex : ! $has_noindex;
	}

	/**
	 * @param int    $post_id Post ID.
	 * @param string $url URL.
	 * @param string $type Action type.
	 * @param string $original Original robots.
	 * @param string $new_robots New robots.
	 * @param int    $admin_id Admin.
	 * @param string $reason Reason.
	 * @param string $verification Verification.
	 * @param int    $related Related action.
	 * @return int Action ID.
	 */
	private static function record_action( $post_id, $url, $type, $original, $new_robots, $admin_id, $reason, $verification, $related = 0 ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'actions' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'post_id'             => $post_id,
				'canonical_url'       => MMI_CI_Security::sanitize_url( $url ),
				'action_type'         => sanitize_key( $type ),
				'original_robots'     => sanitize_text_field( $original ),
				'new_robots'          => sanitize_text_field( $new_robots ),
				'admin_user_id'       => absint( $admin_id ),
				'reason'              => sanitize_textarea_field( $reason ),
				'verification_status' => sanitize_key( $verification ),
				'is_rollback'         => ( 'rollback' === $type ) ? 1 : 0,
				'related_action_id'   => $related ? absint( $related ) : null,
				'created_at'          => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}
}