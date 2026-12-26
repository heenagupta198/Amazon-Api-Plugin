<?php
/**
 * Plugin deactivation.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deactivation routines.
 */
class MMI_CI_Deactivator {

	/**
	 * Deactivate plugin.
	 */
	public static function deactivate() {
		MMI_CI_Cron_Scheduler::clear_events();
		MMI_CI_Job_Runner::release_locks();
	}
}