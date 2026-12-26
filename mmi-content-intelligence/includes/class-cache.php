<?php
/**
 * Dashboard aggregate caching.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Transient-backed dashboard cache.
 */
class MMI_CI_Cache {

	const KEY = 'mmi_ci_dashboard_cache';
	const TTL = 300;

	/**
	 * Invalidate overview cache.
	 */
	public static function invalidate_dashboard() {
		delete_transient( self::KEY );
	}

	/**
	 * Overview metrics for dashboard cards.
	 *
	 * @return array<string,int|float|string>
	 */
	public static function get_overview() {
		$cached = get_transient( self::KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$audit = MMI_CI_Database::table( 'audit' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$eligible = (int) $wpdb->get_var(
			"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$audited = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$audit}" );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$avg = $wpdb->get_var( "SELECT AVG(quality_score) FROM {$audit} WHERE quality_score IS NOT NULL" );

		$counts = array(
			'keep_indexed'    => 0,
			'improve_content' => 0,
			'manual_review'   => 0,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT classification, COUNT(*) AS c FROM {$audit} GROUP BY classification", ARRAY_A );
		foreach ( $rows as $row ) {
			$key = $row['classification'];
			if ( isset( $counts[ $key ] ) ) {
				$counts[ $key ] = (int) $row['c'];
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$noindex_current = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$audit} WHERE yoast_robots = 'noindex'" );

		$data = array(
			'eligible'          => $eligible,
			'audited'           => $audited,
			'avg_score'         => $avg ? round( (float) $avg, 2 ) : 0,
			'keep_indexed'      => $counts['keep_indexed'],
			'improve_content'   => $counts['improve_content'],
			'manual_review'     => $counts['manual_review'],
			'noindex_candidates'=> $counts['manual_review'],
			'noindex_current'   => $noindex_current,
			'gsc_sync_status'   => (string) MMI_CI_Settings::get( 'gsc_sync_status' ),
			'ga4_sync_status'   => (string) MMI_CI_Settings::get( 'ga4_sync_status' ),
		);

		set_transient( self::KEY, $data, self::TTL );
		return $data;
	}
}