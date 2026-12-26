<?php
/**
 * Main plugin bootstrap.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin singleton.
 */
class MMI_CI_Plugin {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		MMI_CI_Database::maybe_upgrade();
		MMI_CI_Settings::ensure_defaults();
		MMI_CI_Security::init();

		if ( is_admin() ) {
			MMI_CI_Admin::init();
			MMI_CI_Admin_Ajax::init();
		}

		MMI_CI_Cron_Scheduler::init();
		MMI_CI_Job_Runner::init();
	}
}