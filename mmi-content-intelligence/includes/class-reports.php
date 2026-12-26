<?php
/**
 * Monthly report generation and storage.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Monthly reports.
 */
class MMI_CI_Reports {

	/**
	 * Generate CSV monthly report for current month.
	 *
	 * @return int|false Report ID.
	 */
	public static function generate_monthly_report() {
		$month = gmdate( 'Y-m' );
		$csv   = MMI_CI_Csv_Export::build_monthly_rows();

		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'mmi-content-intelligence/reports';
		wp_mkdir_p( $dir );

		$filename = "mmi-ci-report-{$month}.csv";
		$path     = trailingslashit( $dir ) . $filename;

		$written = file_put_contents( $path, $csv ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_put_contents
		if ( false === $written ) {
			MMI_CI_Logger::log( 'error', 'Failed to write monthly CSV report' );
			return false;
		}

		global $wpdb;
		$table = MMI_CI_Database::table( 'reports' );

		$summary = MMI_CI_Cache::get_overview();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->replace(
			$table,
			array(
				'report_month' => $month,
				'file_path'    => $path,
				'summary'      => wp_json_encode( $summary ),
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * List stored reports.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function list_reports() {
		global $wpdb;
		$table = MMI_CI_Database::table( 'reports' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY report_month DESC", ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}