<?php
/**
 * Persist GA4 landing-page metrics.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * GA4 synchronization.
 */
class MMI_CI_Ga4_Sync {

	/**
	 * @return array<string,array{start:string,end:string}>
	 */
	public static function periods() {
		return MMI_CI_Gsc_Sync::periods();
	}

	/**
	 * Sync GA4 for period (single API call per period per batch run).
	 *
	 * @param string $period_key Period key.
	 * @return array{stored:int}|WP_Error
	 */
	public static function sync_period( $period_key ) {
		$property_id = (string) MMI_CI_Settings::get( 'ga4_property_id' );
		if ( '' === $property_id ) {
			return new WP_Error( 'mmi_ci_missing_property', __( 'GA4 property ID missing.', 'mmi-content-intelligence' ) );
		}

		$periods = self::periods();
		if ( ! isset( $periods[ $period_key ] ) ) {
			return new WP_Error( 'mmi_ci_invalid_period', __( 'Invalid GA4 period.', 'mmi-content-intelligence' ) );
		}

		$range = $periods[ $period_key ];
		$resp  = MMI_CI_Ga4_Client::run_report( $property_id, $range['start'], $range['end'] );
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		$organic = MMI_CI_Ga4_Client::run_organic_report( $property_id, $range['start'], $range['end'] );
		$organic_map = array();
		if ( ! is_wp_error( $organic ) && ! empty( $organic['rows'] ) ) {
			foreach ( $organic['rows'] as $orow ) {
				$dim = isset( $orow['dimensionValues'][0]['value'] ) ? $orow['dimensionValues'][0]['value'] : '';
				if ( '' === $dim ) {
					continue;
				}
				$hash = MMI_CI_Url_Normalizer::hash( $dim );
				$organic_map[ $hash ] = array(
					'users'    => isset( $orow['metricValues'][0]['value'] ) ? (int) $orow['metricValues'][0]['value'] : 0,
					'sessions' => isset( $orow['metricValues'][1]['value'] ) ? (int) $orow['metricValues'][1]['value'] : 0,
				);
			}
		}

		$stored = 0;
		$rows   = isset( $resp['rows'] ) ? $resp['rows'] : array();

		foreach ( $rows as $row ) {
			$landing = isset( $row['dimensionValues'][0]['value'] ) ? (string) $row['dimensionValues'][0]['value'] : '';
			if ( '' === $landing ) {
				continue;
			}

			$metrics = isset( $row['metricValues'] ) ? $row['metricValues'] : array();
			$hash    = MMI_CI_Url_Normalizer::hash( $landing );

			self::store_row(
				$landing,
				$period_key,
				isset( $metrics[0]['value'] ) ? (int) $metrics[0]['value'] : null,
				isset( $metrics[1]['value'] ) ? (int) $metrics[1]['value'] : null,
				isset( $metrics[2]['value'] ) ? (int) $metrics[2]['value'] : null,
				isset( $metrics[3]['value'] ) ? (float) $metrics[3]['value'] : null,
				isset( $metrics[4]['value'] ) ? (float) $metrics[4]['value'] : null,
				isset( $organic_map[ $hash ]['users'] ) ? (int) $organic_map[ $hash ]['users'] : null,
				isset( $organic_map[ $hash ]['sessions'] ) ? (int) $organic_map[ $hash ]['sessions'] : null
			);
			++$stored;
		}

		MMI_CI_Settings::set( 'ga4_last_sync', current_time( 'mysql', true ) );
		MMI_CI_Settings::set( 'ga4_sync_status', 'ok' );

		return array( 'stored' => $stored );
	}

	/**
	 * Store GA4 metrics row.
	 *
	 * @param string $landing_page Landing path or URL.
	 * @param string $period_key Period.
	 * @param int|null    $users Users.
	 * @param int|null    $sessions Sessions.
	 * @param int|null    $engaged_sessions Engaged sessions.
	 * @param float|null  $engagement_rate Rate.
	 * @param float|null  $avg_time Avg duration.
	 * @param int|null    $organic_users Organic users.
	 * @param int|null    $organic_sessions Organic sessions.
	 */
	public static function store_row( $landing_page, $period_key, $users, $sessions, $engaged_sessions, $engagement_rate, $avg_time, $organic_users, $organic_sessions ) {
		global $wpdb;

		if ( 0 === strpos( $landing_page, '/' ) ) {
			$landing_page = home_url( $landing_page );
		}

		$norm     = MMI_CI_Url_Normalizer::normalize( $landing_page );
		$url_hash = MMI_CI_Url_Normalizer::hash( $landing_page );
		$post_id  = self::match_post_id( $norm );

		$table = MMI_CI_Database::table( 'ga4' );

		$data = array(
			'post_id'              => $post_id,
			'landing_page'         => $norm ? $norm : sanitize_text_field( $landing_page ),
			'url_hash'             => $url_hash,
			'period_key'           => sanitize_key( $period_key ),
			'total_users'          => $users,
			'sessions'             => $sessions,
			'engaged_sessions'     => $engaged_sessions,
			'engagement_rate'      => $engagement_rate,
			'avg_engagement_time'  => $avg_time,
			'organic_users'        => $organic_users,
			'organic_sessions'     => $organic_sessions,
			'synced_at'            => current_time( 'mysql', true ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->replace( $table, $data );
	}

	/**
	 * @param string $norm URL.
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