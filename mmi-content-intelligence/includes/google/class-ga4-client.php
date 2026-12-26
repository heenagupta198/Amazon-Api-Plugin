<?php
/**
 * Google Analytics Data API (GA4) client.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * GA4 runReport wrapper.
 */
class MMI_CI_Ga4_Client {

	/**
	 * Run report on GA4 property.
	 *
	 * @param string              $property_id Numeric GA4 property ID.
	 * @param string              $start_date Y-m-d.
	 * @param string              $end_date Y-m-d.
	 * @param array<string,mixed> $extra Extra report body fields.
	 * @return array|WP_Error
	 */
	public static function run_report( $property_id, $start_date, $end_date, array $extra = array() ) {
		$property_id = preg_replace( '/[^0-9]/', '', (string) $property_id );
		if ( '' === $property_id ) {
			return new WP_Error( 'mmi_ci_missing_property', __( 'GA4 property ID is not configured.', 'mmi-content-intelligence' ) );
		}

		$url = "https://analyticsdata.googleapis.com/v1beta/properties/{$property_id}:runReport";

		$body = array_merge(
			array(
				'dateRanges' => array(
					array(
						'startDate' => $start_date,
						'endDate'   => $end_date,
					),
				),
				'dimensions' => array(
					array( 'name' => 'landingPagePlusQueryString' ),
				),
				'metrics'    => array(
					array( 'name' => 'totalUsers' ),
					array( 'name' => 'sessions' ),
					array( 'name' => 'engagedSessions' ),
					array( 'name' => 'engagementRate' ),
					array( 'name' => 'averageSessionDuration' ),
				),
				'limit'      => 100000,
			),
			$extra
		);

		return MMI_CI_Google_OAuth::api_request(
			'POST',
			$url,
			array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
	}

	/**
	 * Organic search slice report.
	 *
	 * @param string $property_id Property.
	 * @param string $start_date Start.
	 * @param string $end_date End.
	 * @return array|WP_Error
	 */
	public static function run_organic_report( $property_id, $start_date, $end_date ) {
		return self::run_report(
			$property_id,
			$start_date,
			$end_date,
			array(
				'dimensionFilter' => array(
					'filter' => array(
						'fieldName' => 'sessionDefaultChannelGroup',
						'stringFilter' => array(
							'matchType' => 'EXACT',
							'value'     => 'Organic Search',
						),
					),
				),
				'metrics' => array(
					array( 'name' => 'totalUsers' ),
					array( 'name' => 'sessions' ),
				),
			)
		);
	}

	/**
	 * @return true|WP_Error
	 */
	public static function verify_property() {
		$property_id = (string) MMI_CI_Settings::get( 'ga4_property_id' );
		if ( '' === $property_id ) {
			return new WP_Error( 'mmi_ci_missing_property', __( 'GA4 property ID is not configured.', 'mmi-content-intelligence' ) );
		}

		$end   = gmdate( 'Y-m-d', strtotime( '-2 days' ) );
		$start = gmdate( 'Y-m-d', strtotime( '-4 days' ) );
		$resp  = self::run_report( $property_id, $start, $end, array( 'limit' => 1 ) );

		if ( is_wp_error( $resp ) ) {
			return $resp;
		}

		return true;
	}
}