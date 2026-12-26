<?php
/**
 * CSV export for audits and reports.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * CSV export helper.
 */
class MMI_CI_Csv_Export {

	/**
	 * Build monthly CSV string for all audited articles.
	 *
	 * @return string
	 */
	public static function build_monthly_rows() {
		global $wpdb;

		$audit = MMI_CI_Database::table( 'audit' );
		$gsc   = MMI_CI_Database::table( 'gsc' );
		$ga4   = MMI_CI_Database::table( 'ga4' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT a.*,
			g.clicks AS gsc_clicks, g.impressions AS gsc_impressions, g.ctr AS gsc_ctr, g.avg_position AS gsc_position,
			q.total_users AS ga4_users, q.sessions AS ga4_sessions, q.engagement_rate AS ga4_engagement_rate
			FROM {$audit} a
			LEFT JOIN {$gsc} g ON g.url_hash = a.url_hash AND g.period_key = '28d' AND g.country = '' AND g.device = ''
			LEFT JOIN {$ga4} q ON q.url_hash = a.url_hash AND q.period_key = '28d'
			ORDER BY a.post_id ASC";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $sql, ARRAY_A );

		$headers = array(
			'post_id',
			'title',
			'url',
			'publish_date',
			'word_count',
			'gsc_clicks',
			'gsc_impressions',
			'ctr',
			'avg_position',
			'ga4_users',
			'sessions',
			'engagement_rate',
			'quality_score',
			'score_components',
			'recommendation',
			'yoast_robots',
			'review_status',
			'approved_action',
		);

		$lines   = array();
		$lines[] = self::csv_line( $headers );

		foreach ( $rows as $row ) {
			$action = self::latest_action_label( (int) $row['post_id'] );
			$lines[] = self::csv_line(
				array(
					$row['post_id'],
					$row['post_title'],
					$row['canonical_url'],
					$row['published_at'],
					$row['word_count'],
					$row['gsc_clicks'],
					$row['gsc_impressions'],
					$row['gsc_ctr'],
					$row['gsc_position'],
					$row['ga4_users'],
					$row['ga4_sessions'],
					$row['ga4_engagement_rate'],
					$row['quality_score'],
					$row['score_components'],
					$row['recommendation'],
					$row['yoast_robots'],
					$row['review_status'],
					$action,
				)
			);
		}

		return implode( "\n", $lines );
	}

	/**
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function latest_action_label( $post_id ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'actions' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$type = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT action_type FROM {$table} WHERE post_id = %d ORDER BY id DESC LIMIT 1",
				$post_id
			)
		);

		return $type ? (string) $type : '';
	}

	/**
	 * @param array<int|string|null> $fields Fields.
	 * @return string
	 */
	private static function csv_line( array $fields ) {
		$escaped = array();
		foreach ( $fields as $field ) {
			$value = is_scalar( $field ) || null === $field ? (string) $field : wp_json_encode( $field );
			$value = str_replace( '"', '""', $value );
			$escaped[] = '"' . $value . '"';
		}
		return implode( ',', $escaped );
	}
}