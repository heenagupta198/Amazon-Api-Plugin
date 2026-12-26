<?php
/**
 * Security: capabilities, nonces, rate limits, validation.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Security helpers.
 */
class MMI_CI_Security {

	const CAP_MANAGE   = 'manage_options';
	const CAP_NOINDEX  = 'manage_options';
	const AJAX_ACTION  = 'mmi_ci_admin';
	const RATE_LIMIT   = 30;
	const RATE_WINDOW  = 60;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_capability' ), 5 );
	}

	/**
	 * Optional custom capability mapping (uses manage_options).
	 */
	public static function register_capability() {
		// Reserved for future custom role support.
	}

	/**
	 * @return bool
	 */
	public static function can_view() {
		return current_user_can( self::CAP_MANAGE );
	}

	/**
	 * @return bool
	 */
	public static function can_apply_noindex() {
		return current_user_can( self::CAP_NOINDEX );
	}

	/**
	 * Verify admin nonce.
	 *
	 * @param string $nonce Nonce value.
	 * @return bool
	 */
	public static function verify_nonce( $nonce ) {
		return (bool) wp_verify_nonce( $nonce, self::AJAX_ACTION );
	}

	/**
	 * Create nonce for forms/AJAX.
	 *
	 * @return string
	 */
	public static function create_nonce() {
		return wp_create_nonce( self::AJAX_ACTION );
	}

	/**
	 * Rate limit admin operations per user.
	 *
	 * @param string $bucket Bucket name.
	 * @return bool True if allowed.
	 */
	public static function rate_limit( $bucket ) {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}

		$key    = 'mmi_ci_rl_' . sanitize_key( $bucket ) . '_' . $user_id;
		$record = get_transient( $key );

		if ( ! is_array( $record ) ) {
			$record = array(
				'count' => 0,
				'start' => time(),
			);
		}

		if ( time() - (int) $record['start'] > self::RATE_WINDOW ) {
			$record = array(
				'count' => 0,
				'start' => time(),
			);
		}

		++$record['count'];
		set_transient( $key, $record, self::RATE_WINDOW );

		return $record['count'] <= self::RATE_LIMIT;
	}

	/**
	 * Validate post ID is eligible published news post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_eligible_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		return true;
	}

	/**
	 * Sanitize URL for storage/display.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function sanitize_url( $url ) {
		return esc_url_raw( trim( (string) $url ) );
	}
}