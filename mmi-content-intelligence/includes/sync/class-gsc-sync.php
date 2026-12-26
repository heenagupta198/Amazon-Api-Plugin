<?php
/**
 * Persist GSC metrics by reporting window.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * GSC synchronization.
 */
class MMI_CI_Gsc_Sync {

	/**
	 * Period definitions.
	 *
	 * @return array<string,array{start:string,end:string}>
	 */
	public static function periods() {
		$end = gmdate( 'Y-m-d', strtotime( '-2 days' ) );

		return array(
			'28d'     => array(
				'start' => gmdate( 'Y-m-d', strtotime( '-28 days', strtotime( $end ) ) ),
				'end'   => $end,
			),
			'90d'     => array(
				'start' => gmdate( 'Y-m-d', strtotime( '-90 days', strtotime( $end ) ) ),
				'end'   => $end,
			),
			'prev90d' => array(
				'start' => gmdate( 'Y-m-d', strtotime( '-180 days', strtotime( $end ) ) ),
				'end'   => gmdate( 'Y-m-d', strtotime( '-91 days', strtotime( $end ) ) ),
			),
		);
	}

	/**
	 * Sync one period (paginated).
	 *
	 * @param string $period_key Period key.
	 * @param int    $start_row Pagination.
	 * @return array{fetched:int,next_row:int,done:bool}|WP_Error
	 */
	public static function sync_period_batch( $period_key, $start_row = 0 ) {
		$property = (string) MMI_CI_Settings::get( 'gsc_property_url' );
		if ( '' === $property ) {
			return new WP_Error( 'mmi_ci_missing_property', __( 'GSC property URL missing.', 'mmi-content-intelligence' ) );
		}

		$periods = self::periods();
		if ( ! isset( $periods[ $period_key ] ) ) {
			return new WP_Error( 'mmi_ci_invalid_period', __( 'Invalid GSC period.', 'mmi-content-intelligence' ) );
		}

		$range  = $periods[ $period_key ];
		$limit  = 5000;
		$result = MMI_CI_Gsc_Client::search_analytics_query( $property, $range['start'], $range['end'], $limit, $start_row );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$rows = isset( $result['rows'] ) ? $result['rows'] : array();
		$count = 0;

		foreach ( $rows as $row ) {
			$page = isset( $row['keys'][0] ) ? (string) $row['keys'][0] : '';
			if ( '' === $page ) {
				continue;
			}

			self::store_row(
				$page,
				$period_key,
				isset( $row['clicks'] ) ? (int) $row['clicks'] : null,
				isset( $row['impressions'] ) ? (int) $row['impressions'] : null,
				isset( $row['ctr'] ) ? (float) $row['ctr'] : null,
				isset( $row['position'] ) ? (float) $row['position'] : null
			);
			++$count;
		}

		$done = count( $rows ) < $limit;

		if ( $done && 0 === $start_row ) {
			MMI_CI_Settings::set( 'gsc_last_sync', current_time( 'mysql', true ) );
			MMI_CI_Settings::set( 'gsc_sync_status', 'ok' );
		}

		return array(
			'fetched'  => $count,
			'next_row' => $start_row + count( $rows ),
			'done'     => $done,
		);
	}

	/**
	 * @param string   $page_url Page URL from GSC.
	 * @param string   $period_key Period.
	 * @param int|null $clicks Clicks.
	 * @param int|null $impr Impressions.
	 * @param float|null $ctr CTR.
	 * @param float|null $position Position.
	 */
	public static function store_row( $page_url, $period_key, $clicks, $impr, $ctr, $position ) {
		global $wpdb;

		$norm     = MMI_CI_Url_Normalizer::normalize( $page_url );
		$url_hash = MMI_CI_Url_Normalizer::hash( $page_url );
		$post_id  = self::match_post_id( $norm );

		$table = MMI_CI_Database::table( 'gsc' );

		$data = array(
			'post_id'       => $post_id,
			'page_url'      => $norm ? $norm : MMI_CI_Security::sanitize_url( $page_url ),
			'url_hash'      => $url_hash,
			'period_key'    => sanitize_key( $period_key ),
			'clicks'        => $clicks,
			'impressions'   => $impr,
			'ctr'           => $ctr,
			'avg_position'  => $position,
			'country'       => '',
			'device'        => '',
			'synced_at'     => current_time( 'mysql', true ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->replace( $table, $data );
	}

	/**
	 * Map normalized URL to post ID via audit table.
	 *
	 * @param string $norm Normalized URL.
	 * @return int|null
	 */
	private static function match_post_id( $norm ) {
		if ( '' === $norm ) {
			return null;
		}

		global $wpdb;
		$audit = MMI_CI_Database::table( 'audit' );
		$hash  = hash( 'sha256', $norm );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_id = $wpdb->get_var(
			$wpdb->prepare( "SELECT post_id FROM {$audit} WHERE url_hash = %s LIMIT 1", $hash )
		);

		return $post_id ? (int) $post_id : null;
	}
}