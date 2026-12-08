<?php
/**
 * Security helpers: rate limits, input validation, meta protection.
 *
 * @package MMI_Related_Articles
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin security utilities.
 */
class MMI_RA_Security {

	const MAX_SEARCH_LENGTH = 80;
	const MAX_SEARCH_WORDS  = 8;
	const MAX_RELATED_IDS     = 30;
	const AJAX_RATE_LIMIT     = 40;
	const AJAX_RATE_WINDOW    = 60;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_meta' ), 20 );
	}

	/**
	 * Hide related IDs from REST / block unauthorized meta updates.
	 */
	public static function register_post_meta() {
		register_post_meta(
			'post',
			MMI_RA_META_KEY,
			array(
				'type'              => 'array',
				'single'            => true,
				'show_in_rest'      => false,
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				'sanitize_callback' => array( __CLASS__, 'sanitize_stored_ids' ),
			)
		);
	}

	/**
	 * @param bool   $allowed Whether the user can add this meta.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	public static function meta_auth_callback( $allowed, $meta_key, $post_id ) {
		unset( $allowed, $meta_key );
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * @param mixed $value Raw meta value.
	 * @return int[]
	 */
	public static function sanitize_stored_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return self::validate_related_ids(
			array_map( 'absint', $value ),
			0
		);
	}

	/**
	 * Throttle admin AJAX search (per logged-in user).
	 *
	 * @return void Dies with JSON error if limited.
	 */
	public static function enforce_ajax_rate_limit() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'mmi-related-articles' ) ), 401 );
		}

		$key = 'mmi_ra_rl_' . $user_id;
		$hit = (int) get_transient( $key );

		if ( $hit >= self::AJAX_RATE_LIMIT ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please wait a moment.', 'mmi-related-articles' ) ), 429 );
		}

		set_transient( $key, $hit + 1, self::AJAX_RATE_WINDOW );
	}

	/**
	 * @param string $search Raw search string.
	 * @return string Safe search or empty.
	 */
	public static function sanitize_search_term( $search ) {
		$search = wp_strip_all_tags( (string) $search );
		$search = preg_replace( '/[^\p{L}\p{N}\s+\-\.#]/u', '', $search );
		$search = trim( preg_replace( '/\s+/u', ' ', $search ) );

		if ( mb_strlen( $search ) > self::MAX_SEARCH_LENGTH ) {
			$search = mb_substr( $search, 0, self::MAX_SEARCH_LENGTH );
		}

		$words = preg_split( '/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $words ) ) {
			return '';
		}

		if ( count( $words ) > self::MAX_SEARCH_WORDS ) {
			$words = array_slice( $words, 0, self::MAX_SEARCH_WORDS );
			$search = implode( ' ', $words );
		}

		return $search;
	}

	/**
	 * Only published posts the editor may read; cap count; exclude self.
	 *
	 * @param int[] $ids Candidate IDs.
	 * @param int   $exclude_post_id Current post ID (0 to skip).
	 * @return int[]
	 */
	public static function validate_related_ids( array $ids, $exclude_post_id = 0 ) {
		$exclude_post_id = absint( $exclude_post_id );
		$out             = array();

		foreach ( $ids as $id ) {
			$id = absint( $id );
			if ( ! $id || $id === $exclude_post_id ) {
				continue;
			}
			if ( in_array( $id, $out, true ) ) {
				continue;
			}

			$related = get_post( $id );
			if ( ! $related || 'post' !== $related->post_type ) {
				continue;
			}

			if ( 'publish' !== $related->post_status ) {
				if ( ! current_user_can( 'read_post', $id ) ) {
					continue;
				}
				if ( ! current_user_can( 'edit_post', $id ) ) {
					continue;
				}
			}

			$out[] = $id;
			if ( count( $out ) >= self::MAX_RELATED_IDS ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * @param int $post_id Post being edited.
	 * @return void Dies if user cannot edit.
	 */
	public static function require_edit_post( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'mmi-related-articles' ) ), 403 );
		}
	}
}