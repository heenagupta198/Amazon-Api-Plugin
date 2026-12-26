<?php
/**
 * Rollback manager for noindex actions.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Rollback service.
 */
class MMI_CI_Rollback {

	/**
	 * List recent actions for history UI.
	 *
	 * @param int $limit Limit.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_history( $limit = 50 ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'actions' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", absint( $limit ) ),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Rollback a recorded action.
	 *
	 * @param int $action_id Action ID.
	 * @param int $admin_id Admin user ID.
	 * @return array{success:bool,message:string}
	 */
	public static function rollback( $action_id, $admin_id ) {
		if ( ! MMI_CI_Security::can_apply_noindex() ) {
			return array(
				'success' => false,
				'message' => __( 'Insufficient permissions.', 'mmi-content-intelligence' ),
			);
		}

		return MMI_CI_Yoast_Integration::rollback_action( absint( $action_id ), absint( $admin_id ) );
	}
}