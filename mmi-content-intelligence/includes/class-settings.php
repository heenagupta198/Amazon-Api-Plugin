<?php
/**
 * Plugin settings (options + encrypted table storage).
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings API wrapper.
 */
class MMI_CI_Settings {

	const OPTION_KEY = 'mmi_ci_settings';

	/**
	 * Default configuration.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'report_only_mode'           => true,
			'batch_size'                 => 100,
			'new_article_protection_days' => 30,
			'score_weights'              => array(
				'originality'     => 25,
				'completeness'    => 20,
				'gsc_performance' => 15,
				'ga4_engagement'  => 15,
				'internal_links'  => 10,
				'freshness'       => 10,
				'media'           => 5,
			),
			'thresholds'                   => array(
				'keep_indexed_min' => 70,
				'improve_min'      => 40,
			),
			'gsc_property_url'           => '',
			'ga4_property_id'            => '',
			'google_client_id'           => '',
			'google_client_secret'       => '',
			'site_home_url'              => '',
			'gsc_last_sync'              => '',
			'ga4_last_sync'              => '',
			'gsc_sync_status'            => 'never',
			'ga4_sync_status'            => 'never',
			'automation_paused'          => false,
			'thin_content_word_threshold' => 250,
			'similarity_title_threshold'  => 0.85,
		);
	}

	/**
	 * Ensure defaults on activation.
	 */
	public static function ensure_defaults() {
		$current = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION_KEY, self::defaults(), false );
		}
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function all() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * @param string $key Setting key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * @param string $key Key.
	 * @param mixed  $value Value.
	 */
	public static function set( $key, $value ) {
		$all         = self::all();
		$all[ $key ] = $value;
		update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * Merge partial update.
	 *
	 * @param array<string,mixed> $values Values.
	 */
	public static function update( array $values ) {
		$all = array_merge( self::all(), $values );
		update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * Store encrypted refresh token in settings table.
	 *
	 * @param string $service gsc|ga4|oauth.
	 * @param string $token Refresh token.
	 */
	public static function set_encrypted_token( $service, $token ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'settings' );
		$key   = 'refresh_token_' . sanitize_key( $service );
		$enc   = MMI_CI_Encryption::encrypt( $token );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->replace(
			$table,
			array(
				'setting_key'   => $key,
				'setting_value' => $enc,
				'is_encrypted'  => 1,
				'updated_at'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%s' )
		);
	}

	/**
	 * @param string $service Service key.
	 * @return string Empty if missing.
	 */
	public static function get_encrypted_token( $service ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'settings' );
		$key   = 'refresh_token_' . sanitize_key( $service );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT setting_value, is_encrypted FROM {$table} WHERE setting_key = %s LIMIT 1", $key ),
			ARRAY_A
		);

		if ( empty( $row['setting_value'] ) ) {
			return '';
		}

		if ( ! empty( $row['is_encrypted'] ) ) {
			return MMI_CI_Encryption::decrypt( $row['setting_value'] );
		}

		return (string) $row['setting_value'];
	}

	/**
	 * Remove OAuth tokens for disconnect.
	 *
	 * @param string $service oauth|all.
	 */
	public static function delete_tokens( $service = 'all' ) {
		global $wpdb;
		$table = MMI_CI_Database::table( 'settings' );

		if ( 'all' === $service ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE setting_key LIKE %s", 'refresh_token_%' ) );
			self::set( 'gsc_sync_status', 'disconnected' );
			self::set( 'ga4_sync_status', 'disconnected' );
			return;
		}

		$key = 'refresh_token_' . sanitize_key( $service );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'setting_key' => $key ), array( '%s' ) );
	}
}