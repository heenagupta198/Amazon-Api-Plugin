<?php
/**
 * Manual review and noindex approval workflow.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Approval workflow (never automatic noindex).
 */
class MMI_CI_Approval_Workflow {

	/**
	 * Update review status for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status Status.
	 * @param int    $admin_id Admin user.
	 * @return bool
	 */
	public static function set_review_status( $post_id, $status, $admin_id ) {
		global $wpdb;
		$table  = MMI_CI_Database::table( 'audit' );
		$status = sanitize_key( $status );

		$allowed = array( 'pending', 'approved', 'rejected', 'improve_marked' );
		if ( ! in_array( $status, $allowed, true ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table,
			array( 'review_status' => $status ),
			array( 'post_id' => absint( $post_id ) ),
			array( '%s' ),
			array( '%d' )
		);

		MMI_CI_Logger::log(
			'info',
			'Review status updated',
			array(
				'post_id'  => $post_id,
				'status'   => $status,
				'admin_id' => $admin_id,
			)
		);

		return false !== $updated;
	}

	/**
	 * Apply noindex after explicit confirmation.
	 *
	 * @param int[]  $post_ids Post IDs.
	 * @param int    $admin_id Admin.
	 * @param string $reason Reason.
	 * @param bool   $confirmed Must be true.
	 * @return array{success:int,failed:int,messages:string[]}
	 */
	public static function apply_noindex_bulk( array $post_ids, $admin_id, $reason, $confirmed ) {
		$result = array(
			'success'  => 0,
			'failed'   => 0,
			'messages' => array(),
		);

		if ( ! $confirmed ) {
			$result['messages'][] = __( 'Confirmation required before applying noindex.', 'mmi-content-intelligence' );
			return $result;
		}

		if ( ! MMI_CI_Security::can_apply_noindex() ) {
			$result['messages'][] = __( 'Insufficient permissions.', 'mmi-content-intelligence' );
			return $result;
		}

		foreach ( $post_ids as $post_id ) {
			$post_id = absint( $post_id );
			if ( ! MMI_CI_Security::is_eligible_post( $post_id ) ) {
				++$result['failed'];
				continue;
			}

			$resp = MMI_CI_Yoast_Integration::apply_noindex( $post_id, $admin_id, $reason );
			if ( ! empty( $resp['success'] ) ) {
				++$result['success'];
				self::set_review_status( $post_id, 'approved', $admin_id );
				MMI_CI_Article_Scanner::scan_post( $post_id );
			} else {
				++$result['failed'];
				$result['messages'][] = sprintf(
					/* translators: %d: post ID */
					__( 'Post %d: %s', 'mmi-content-intelligence' ),
					$post_id,
					isset( $resp['message'] ) ? $resp['message'] : 'failed'
				);
			}
		}

		MMI_CI_Cache::invalidate_dashboard();
		return $result;
	}

	/**
	 * Preview URLs for bulk confirmation modal.
	 *
	 * @param int[] $post_ids IDs.
	 * @return array<int,array<string,string>>
	 */
	public static function preview_posts( array $post_ids ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'audit' );
		$out   = array();

		foreach ( $post_ids as $post_id ) {
			$post_id = absint( $post_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT canonical_url, yoast_robots, post_title FROM {$table} WHERE post_id = %d LIMIT 1", $post_id ),
				ARRAY_A
			);

			$out[] = array(
				'post_id'       => (string) $post_id,
				'title'         => $row['post_title'] ?? get_the_title( $post_id ),
				'url'           => $row['canonical_url'] ?? get_permalink( $post_id ),
				'yoast_robots'  => $row['yoast_robots'] ?? MMI_CI_Yoast_Integration::get_robots_state( $post_id ),
			);
		}

		return $out;
	}
}