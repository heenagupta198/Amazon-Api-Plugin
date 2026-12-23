<?php
/**
 * Admin AJAX endpoints (authenticated editors only).
 *
 * @package MMI_Related_Articles
 */

defined( 'ABSPATH' ) || exit;

/**
 * AJAX handler.
 */
class MMI_RA_Ajax_Handler {

	/**
	 * Register hooks — wp_ajax only (no nopriv = no public access).
	 */
	public static function init() {
		add_action( 'wp_ajax_mmi_ra_search_posts', array( __CLASS__, 'search_posts' ) );
		add_action( 'wp_ajax_mmi_ra_auto_suggest', array( __CLASS__, 'auto_suggest' ) );
	}

	/**
	 * Verify capability and nonce.
	 *
	 * @return void
	 */
	private static function verify_request() {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mmi-related-articles' ) ), 403 );
		}

		check_ajax_referer( 'mmi_ra_admin', 'nonce' );
		MMI_RA_Security::enforce_ajax_rate_limit();
	}

	/**
	 * Search posts.
	 */
	public static function search_posts() {
		self::verify_request();

		$search     = isset( $_POST['search'] ) ? MMI_RA_Security::sanitize_search_term( wp_unslash( $_POST['search'] ) ) : '';
		$priority   = isset( $_POST['priority'] ) ? sanitize_key( wp_unslash( $_POST['priority'] ) ) : '7';
		$exclude_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		if ( $exclude_id ) {
			MMI_RA_Security::require_edit_post( $exclude_id );
		}

		if ( ! in_array( $priority, array( '7', '15', 'all' ), true ) ) {
			$priority = '7';
		}

		if ( mb_strlen( $search ) < 2 ) {
			wp_send_json_success( array( 'results' => array() ) );
		}

		$results = MMI_RA_Query::search( $search, $exclude_id, $priority );

		wp_send_json_success(
			array(
				'results' => $results,
			)
		);
	}

	/**
	 * Auto-suggest related posts for current article.
	 */
	public static function auto_suggest() {
		self::verify_request();

		$post_id  = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$priority = isset( $_POST['priority'] ) ? sanitize_key( wp_unslash( $_POST['priority'] ) ) : '7';

		MMI_RA_Security::require_edit_post( $post_id );

		if ( ! in_array( $priority, array( '7', '15', 'all' ), true ) ) {
			$priority = '7';
		}

		$results = MMI_RA_Query::auto_suggest( $post_id, $priority );

		wp_send_json_success(
			array(
				'results' => $results,
			)
		);
	}
}