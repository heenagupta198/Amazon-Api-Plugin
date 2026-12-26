<?php
/**
 * Audit and system logging.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logger to custom table.
 */
class MMI_CI_Logger {

	/**
	 * @param string               $level Level.
	 * @param string               $message Message.
	 * @param array<string,mixed>  $context Context (secrets stripped).
	 */
	public static function log( $level, $message, array $context = array() ) {
		global $wpdb;

		$context = self::redact( $context );
		$table   = MMI_CI_Database::table( 'logs' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'level'      => sanitize_key( $level ),
				'message'    => wp_strip_all_tags( $message ),
				'context'    => wp_json_encode( $context ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * @param array<string,mixed> $context Context.
	 * @return array<string,mixed>
	 */
	private static function redact( array $context ) {
		$sensitive = array( 'refresh_token', 'access_token', 'client_secret', 'authorization' );
		foreach ( $context as $key => $value ) {
			$lower = strtolower( (string) $key );
			foreach ( $sensitive as $needle ) {
				if ( false !== strpos( $lower, $needle ) ) {
					$context[ $key ] = '[REDACTED]';
					continue 2;
				}
			}
		}
		return $context;
	}
}