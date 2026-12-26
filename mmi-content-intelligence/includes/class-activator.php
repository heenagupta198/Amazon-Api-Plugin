<?php
/**
 * Plugin activation.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Activation routines.
 */
class MMI_CI_Activator {

	/**
	 * Activate plugin.
	 */
	public static function activate() {
		MMI_CI_Database::install();
		MMI_CI_Settings::ensure_defaults();
		MMI_CI_Cron_Scheduler::schedule_events();
		flush_rewrite_rules();
	}
}