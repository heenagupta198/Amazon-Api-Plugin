<?php
/**
 * WordPress cron schedules (server-cron compatible).
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cron scheduler.
 */
class MMI_CI_Cron_Scheduler {

	/**
	 * Hook init.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_schedules' ) );
		add_action( 'mmi_ci_daily', array( __CLASS__, 'run_daily' ) );
		add_action( 'mmi_ci_weekly', array( __CLASS__, 'run_weekly' ) );
		add_action( 'mmi_ci_monthly', array( __CLASS__, 'run_monthly' ) );
	}

	/**
	 * @param array<string,array> $schedules Schedules.
	 * @return array<string,array>
	 */
	public static function add_schedules( $schedules ) {
		$schedules['mmi_ci_weekly'] = array(
			'interval' => 7 * DAY_IN_SECONDS,
			'display'  => __( 'Once Weekly (MMI CI)', 'mmi-content-intelligence' ),
		);
		$schedules['mmi_ci_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once Monthly (MMI CI)', 'mmi-content-intelligence' ),
		);
		return $schedules;
	}

	/**
	 * Schedule events on activation.
	 */
	public static function schedule_events() {
		if ( ! wp_next_scheduled( 'mmi_ci_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mmi_ci_daily' );
		}
		if ( ! wp_next_scheduled( 'mmi_ci_weekly' ) ) {
			wp_schedule_event( time() + 6 * HOUR_IN_SECONDS, 'mmi_ci_weekly', 'mmi_ci_weekly' );
		}
		if ( ! wp_next_scheduled( 'mmi_ci_monthly' ) ) {
			wp_schedule_event( time() + 12 * HOUR_IN_SECONDS, 'mmi_ci_monthly', 'mmi_ci_monthly' );
		}
	}

	/**
	 * Clear cron on deactivation.
	 */
	public static function clear_events() {
		wp_clear_scheduled_hook( 'mmi_ci_daily' );
		wp_clear_scheduled_hook( 'mmi_ci_weekly' );
		wp_clear_scheduled_hook( 'mmi_ci_monthly' );
	}

	/**
	 * Daily: GSC, GA4, incremental scan.
	 */
	public static function run_daily() {
		if ( MMI_CI_Settings::get( 'automation_paused', false ) ) {
			return;
		}

		MMI_CI_Job_Runner::enqueue( 'daily_gsc', array( 'period' => '28d', 'start_row' => 0 ) );
		MMI_CI_Job_Runner::enqueue( 'daily_ga4' );
		MMI_CI_Job_Runner::enqueue( 'daily_scan' );
		MMI_CI_Cache::invalidate_dashboard();
	}

	/**
	 * Weekly health checks.
	 */
	public static function run_weekly() {
		$gsc = MMI_CI_Gsc_Client::verify_property();
		if ( is_wp_error( $gsc ) ) {
			MMI_CI_Settings::set( 'gsc_sync_status', 'error' );
			MMI_CI_Logger::log( 'warning', 'Weekly GSC health check failed', array( 'error' => $gsc->get_error_message() ) );
		}

		$ga4 = MMI_CI_Ga4_Client::verify_property();
		if ( is_wp_error( $ga4 ) ) {
			MMI_CI_Settings::set( 'ga4_sync_status', 'error' );
			MMI_CI_Logger::log( 'warning', 'Weekly GA4 health check failed', array( 'error' => $ga4->get_error_message() ) );
		}
	}

	/**
	 * Monthly full audit (report-only).
	 */
	public static function run_monthly() {
		MMI_CI_Job_Runner::enqueue( 'monthly_audit', array( 'after_id' => 0 ) );
	}
}