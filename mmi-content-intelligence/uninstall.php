<?php
/**
 * Uninstall: remove plugin data tables and options (never touches posts or Yoast meta).
 *
 * @package MMI_Content_Intelligence
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$prefix = $wpdb->prefix . 'mmi_ci_';
$tables = array(
	'audit',
	'gsc',
	'ga4',
	'logs',
	'actions',
	'settings',
	'jobs',
	'reports',
	'scan_state',
);

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are fixed at uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS {$prefix}{$table}" );
}

$options = array(
	'mmi_ci_db_version',
	'mmi_ci_settings',
	'mmi_ci_oauth_state',
	'mmi_ci_dashboard_cache',
	'mmi_ci_automation_paused',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

$upload_dir = wp_upload_dir();
$reports_dir = trailingslashit( $upload_dir['basedir'] ) . 'mmi-content-intelligence/reports';
if ( is_dir( $reports_dir ) ) {
	$files = glob( $reports_dir . '/*' );
	if ( is_array( $files ) ) {
		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}
}