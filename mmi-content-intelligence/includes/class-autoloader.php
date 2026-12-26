<?php
/**
 * PSR-4-style autoloader for MMI_CI_* classes.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Autoload plugin classes.
 */
class MMI_CI_Autoloader {

	/**
	 * Register spl autoload.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * @param string $class Class name.
	 */
	public static function load( $class ) {
		if ( 0 !== strpos( $class, 'MMI_CI_' ) ) {
			return;
		}

		$map = array(
			'MMI_CI_Plugin'              => 'includes/class-plugin.php',
			'MMI_CI_Activator'           => 'includes/class-activator.php',
			'MMI_CI_Deactivator'         => 'includes/class-deactivator.php',
			'MMI_CI_Database'            => 'includes/class-database.php',
			'MMI_CI_Security'            => 'includes/class-security.php',
			'MMI_CI_Encryption'          => 'includes/class-encryption.php',
			'MMI_CI_Settings'            => 'includes/class-settings.php',
			'MMI_CI_Logger'              => 'includes/class-logger.php',
			'MMI_CI_Url_Normalizer'      => 'includes/class-url-normalizer.php',
			'MMI_CI_Article_Scanner'     => 'includes/class-article-scanner.php',
			'MMI_CI_Scoring_Engine'      => 'includes/class-scoring-engine.php',
			'MMI_CI_Google_OAuth'        => 'includes/google/class-google-oauth.php',
			'MMI_CI_Gsc_Client'          => 'includes/google/class-gsc-client.php',
			'MMI_CI_Ga4_Client'          => 'includes/google/class-ga4-client.php',
			'MMI_CI_Gsc_Sync'            => 'includes/sync/class-gsc-sync.php',
			'MMI_CI_Ga4_Sync'            => 'includes/sync/class-ga4-sync.php',
			'MMI_CI_Cron_Scheduler'      => 'includes/class-cron-scheduler.php',
			'MMI_CI_Job_Runner'          => 'includes/class-job-runner.php',
			'MMI_CI_Cache'               => 'includes/class-cache.php',
			'MMI_CI_Yoast_Integration'   => 'includes/yoast/class-yoast-integration.php',
			'MMI_CI_Approval_Workflow'   => 'includes/class-approval-workflow.php',
			'MMI_CI_Rollback'            => 'includes/class-rollback.php',
			'MMI_CI_Reports'             => 'includes/class-reports.php',
			'MMI_CI_Csv_Export'          => 'includes/class-csv-export.php',
			'MMI_CI_Admin'               => 'admin/class-admin.php',
			'MMI_CI_Admin_Ajax'          => 'admin/class-admin-ajax.php',
		);

		if ( isset( $map[ $class ] ) ) {
			$path = MMI_CI_PATH . $map[ $class ];
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	}
}