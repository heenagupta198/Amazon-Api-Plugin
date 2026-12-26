<?php
/**
 * Google OAuth 2.0 for GSC + GA4 read-only scopes.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * OAuth handler (server-side only).
 */
class MMI_CI_Google_OAuth {

	const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	const SCOPES = array(
		'https://www.googleapis.com/auth/webmasters.readonly',
		'https://www.googleapis.com/auth/analytics.readonly',
	);

	/**
	 * Build authorization URL.
	 *
	 * @return string|WP_Error
	 */
	public static function get_authorization_url() {
		$client_id = (string) MMI_CI_Settings::get( 'google_client_id' );
		if ( '' === $client_id ) {
			return new WP_Error( 'mmi_ci_missing_client', __( 'Google Client ID is not configured.', 'mmi-content-intelligence' ) );
		}

		$state = wp_generate_password( 32, false );
		update_option( 'mmi_ci_oauth_state', $state, false );

		$redirect = self::redirect_uri();

		$params = array(
			'client_id'             => $client_id,
			'redirect_uri'          => $redirect,
			'response_type'         => 'code',
			'access_type'           => 'offline',
			'prompt'                => 'consent',
			'include_granted_scopes'=> 'true',
			'scope'                 => implode( ' ', self::SCOPES ),
			'state'                 => $state,
		);

		return add_query_arg( $params, self::AUTH_URL );
	}

	/**
	 * OAuth redirect URI.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin.php?page=mmi-ci-api-settings&mmi_ci_oauth=1' );
	}

	/**
	 * Handle OAuth callback code exchange.
	 *
	 * @param string $code Auth code.
	 * @param string $state State param.
	 * @return true|WP_Error
	 */
	public static function handle_callback( $code, $state ) {
		$expected = get_option( 'mmi_ci_oauth_state', '' );
		delete_option( 'mmi_ci_oauth_state' );

		if ( ! is_string( $state ) || ! hash_equals( (string) $expected, $state ) ) {
			return new WP_Error( 'mmi_ci_bad_state', __( 'Invalid OAuth state.', 'mmi-content-intelligence' ) );
		}

		$client_id     = (string) MMI_CI_Settings::get( 'google_client_id' );
		$client_secret = (string) MMI_CI_Settings::get( 'google_client_secret' );

		if ( '' === $client_id || '' === $client_secret ) {
			return new WP_Error( 'mmi_ci_missing_client', __( 'Google API credentials are incomplete.', 'mmi-content-intelligence' ) );
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'code'          => sanitize_text_field( $code ),
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['refresh_token'] ) && empty( $body['access_token'] ) ) {
			return new WP_Error( 'mmi_ci_token_error', __( 'Token exchange failed.', 'mmi-content-intelligence' ) );
		}

		if ( ! empty( $body['refresh_token'] ) ) {
			MMI_CI_Settings::set_encrypted_token( 'oauth', $body['refresh_token'] );
		}

		if ( ! empty( $body['access_token'] ) ) {
			set_transient( 'mmi_ci_google_access_token', $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3500 ) - 60 ) );
		}

		MMI_CI_Settings::set( 'gsc_sync_status', 'connected' );
		MMI_CI_Settings::set( 'ga4_sync_status', 'connected' );
		MMI_CI_Logger::log( 'info', 'Google OAuth connected' );

		return true;
	}

	/**
	 * Disconnect Google account.
	 */
	public static function disconnect() {
		delete_transient( 'mmi_ci_google_access_token' );
		MMI_CI_Settings::delete_tokens( 'all' );
		MMI_CI_Logger::log( 'info', 'Google OAuth disconnected' );
	}

	/**
	 * Get valid access token (refresh if needed).
	 *
	 * @return string|WP_Error
	 */
	public static function get_access_token() {
		$cached = get_transient( 'mmi_ci_google_access_token' );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$refresh = MMI_CI_Settings::get_encrypted_token( 'oauth' );
		if ( '' === $refresh ) {
			return new WP_Error( 'mmi_ci_not_connected', __( 'Google account is not connected.', 'mmi-content-intelligence' ) );
		}

		$client_id     = (string) MMI_CI_Settings::get( 'google_client_id' );
		$client_secret = (string) MMI_CI_Settings::get( 'google_client_secret' );

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'refresh_token' => $refresh,
					'grant_type'    => 'refresh_token',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 || empty( $body['access_token'] ) ) {
			MMI_CI_Logger::log( 'error', 'Google token refresh failed', array( 'http_code' => $code ) );
			return new WP_Error( 'mmi_ci_refresh_failed', __( 'Could not refresh Google access token.', 'mmi-content-intelligence' ) );
		}

		$token = $body['access_token'];
		set_transient( 'mmi_ci_google_access_token', $token, max( 60, (int) ( $body['expires_in'] ?? 3500 ) - 60 ) );

		return $token;
	}

	/**
	 * API request with retries.
	 *
	 * @param string $method HTTP method.
	 * @param string $url URL.
	 * @param array  $args wp_remote_request args.
	 * @param int    $retries Retries.
	 * @return array|WP_Error Decoded JSON array.
	 */
	public static function api_request( $method, $url, array $args = array(), $retries = 2 ) {
		$token = self::get_access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$headers = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		$headers['Authorization'] = 'Bearer ' . $token;
		$args['headers']            = $headers;
		$args['timeout']            = $args['timeout'] ?? 30;

		$attempt = 0;
		while ( $attempt <= $retries ) {
			$response = wp_remote_request( $url, array_merge( array( 'method' => $method ), $args ) );

			if ( is_wp_error( $response ) ) {
				if ( $attempt >= $retries ) {
					return $response;
				}
				++$attempt;
				sleep( min( 5, $attempt * 2 ) );
				continue;
			}

			$http = wp_remote_retrieve_response_code( $response );
			if ( 429 === $http || $http >= 500 ) {
				if ( $attempt >= $retries ) {
					return new WP_Error( 'mmi_ci_api_error', __( 'Google API rate limit or server error.', 'mmi-content-intelligence' ), array( 'status' => $http ) );
				}
				++$attempt;
				sleep( min( 8, $attempt * 3 ) );
				continue;
			}

			$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( $http >= 400 ) {
				return new WP_Error( 'mmi_ci_api_error', __( 'Google API request failed.', 'mmi-content-intelligence' ), array( 'status' => $http, 'body' => $decoded ) );
			}

			return is_array( $decoded ) ? $decoded : array();
		}

		return new WP_Error( 'mmi_ci_api_error', __( 'Google API request failed after retries.', 'mmi-content-intelligence' ) );
	}
}