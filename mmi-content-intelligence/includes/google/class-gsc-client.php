<?php
/**
 * Google Search Console API client.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * GSC searchanalytics.query wrapper.
 */
class MMI_CI_Gsc_Client {

	/**
	 * List verified sites (connection test).
	 *
	 * @return array|WP_Error
	 */
	public static function list_sites() {
		$url = 'https://www.googleapis.com/webmasters/v3/sites';
		return MMI_CI_Google_OAuth::api_request( 'GET', $url );
	}

	/**
	 * Query search analytics for pages.
	 *
	 * @param string               $site_url GSC property URL.
	 * @param string               $start_date Y-m-d.
	 * @param string               $end_date Y-m-d.
	 * @param int                  $row_limit Row limit.
	 * @param string               $start_row Start row.
	 * @param array<string,string> $dimensions Dimensions.
	 * @return array|WP_Error
	 */
	public static function search_analytics_query( $site_url, $start_date, $end_date, $row_limit = 25000, $start_row = 0, array $dimensions = array( 'page' ) ) {
		$site_enc = rawurlencode( MMI_CI_Url_Normalizer::gsc_site_url( $site_url ) );
		$url      = "https://www.googleapis.com/webmasters/v3/sites/{$site_enc}/searchAnalytics/query";

		$body = array(
			'startDate'  => $start_date,
			'endDate'    => $end_date,
			'dimensions' => $dimensions,
			'rowLimit'   => min( 25000, max( 1, (int) $row_limit ) ),
			'startRow'   => max( 0, (int) $start_row ),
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
	 * Verify configured property is accessible.
	 *
	 * @return true|WP_Error
	 */
	public static function verify_property() {
		$property = (string) MMI_CI_Settings::get( 'gsc_property_url' );
		if ( '' === $property ) {
			return new WP_Error( 'mmi_ci_missing_property', __( 'GSC property URL is not configured.', 'mmi-content-intelligence' ) );
		}

		$sites = self::list_sites();
		if ( is_wp_error( $sites ) ) {
			return $sites;
		}

		$entries = isset( $sites['siteEntry'] ) ? $sites['siteEntry'] : array();
		$target  = MMI_CI_Url_Normalizer::gsc_site_url( $property );

		foreach ( $entries as $entry ) {
			if ( empty( $entry['siteUrl'] ) ) {
				continue;
			}
			if ( MMI_CI_Url_Normalizer::match( $entry['siteUrl'], $target ) || $entry['siteUrl'] === $target ) {
				return true;
			}
		}

		return new WP_Error( 'mmi_ci_property_inaccessible', __( 'Configured GSC property was not found in the connected account.', 'mmi-content-intelligence' ) );
	}
}