<?php
/**
 * Background jobs: locking, checkpoints, resume.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Job runner.
 */
class MMI_CI_Job_Runner {

	const LOCK_OPTION = 'mmi_ci_active_job_lock';

	/**
	 * Init hooks.
	 */
	public static function init() {
		add_action( 'mmi_ci_run_job', array( __CLASS__, 'run_job_by_id' ), 10, 1 );
	}

	/**
	 * Release locks on deactivation.
	 */
	public static function release_locks() {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Enqueue job if not duplicate active job.
	 *
	 * @param string              $type Job type.
	 * @param array<string,mixed> $checkpoint Checkpoint.
	 * @return int|false Job ID.
	 */
	public static function enqueue( $type, array $checkpoint = array() ) {
		global $wpdb;

		$table = MMI_CI_Database::table( 'jobs' );
		$type  = sanitize_key( $type );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$active = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE job_type = %s AND status IN ('pending','running') LIMIT 1",
				$type
			)
		);

		if ( $active ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'job_type'      => $type,
				'status'        => 'pending',
				'checkpoint'    => wp_json_encode( $checkpoint ),
				'scheduled_for' => current_time( 'mysql', true ),
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		$job_id = (int) $wpdb->insert_id;
		wp_schedule_single_event( time() + 10, 'mmi_ci_run_job', array( $job_id ) );

		return $job_id;
	}

	/**
	 * @param int $job_id Job ID.
	 */
	public static function run_job_by_id( $job_id ) {
		if ( MMI_CI_Settings::get( 'automation_paused', false ) ) {
			return;
		}

		if ( ! self::acquire_lock( $job_id ) ) {
			return;
		}

		global $wpdb;
		$table = MMI_CI_Database::table( 'jobs' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$job = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", absint( $job_id ) ),
			ARRAY_A
		);

		if ( empty( $job ) ) {
			self::release_lock();
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'     => 'running',
				'started_at' => current_time( 'mysql', true ),
				'attempts'   => (int) $job['attempts'] + 1,
			),
			array( 'id' => $job_id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);

		try {
			$result = self::dispatch( $job['job_type'], json_decode( (string) $job['checkpoint'], true ) ?: array() );
			if ( ! empty( $result['resume'] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'     => 'pending',
						'checkpoint' => wp_json_encode( $result['checkpoint'] ),
					),
					array( 'id' => $job_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
				wp_schedule_single_event( time() + 30, 'mmi_ci_run_job', array( $job_id ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'       => 'completed',
						'completed_at' => current_time( 'mysql', true ),
					),
					array( 'id' => $job_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
		} catch ( Exception $e ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'status'     => 'failed',
					'last_error' => $e->getMessage(),
				),
				array( 'id' => $job_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			MMI_CI_Logger::log( 'error', 'Job failed', array( 'job_id' => $job_id, 'type' => $job['job_type'] ) );
		}

		self::release_lock();
	}

	/**
	 * @param string              $type Type.
	 * @param array<string,mixed> $checkpoint Checkpoint.
	 * @return array{resume?:bool,checkpoint?:array}
	 */
	private static function dispatch( $type, array $checkpoint ) {
		$batch = (int) MMI_CI_Settings::get( 'batch_size', 100 );

		switch ( $type ) {
			case 'daily_gsc':
				$period = $checkpoint['period'] ?? '28d';
				$row    = (int) ( $checkpoint['start_row'] ?? 0 );
				$resp   = MMI_CI_Gsc_Sync::sync_period_batch( $period, $row );
				if ( is_wp_error( $resp ) ) {
					throw new Exception( $resp->get_error_message() );
				}
				if ( empty( $resp['done'] ) ) {
					return array(
						'resume'     => true,
						'checkpoint' => array( 'period' => $period, 'start_row' => $resp['next_row'] ),
					);
				}
				return array();

			case 'daily_ga4':
				foreach ( array( '28d', '90d', 'prev90d' ) as $period ) {
					$resp = MMI_CI_Ga4_Sync::sync_period( $period );
					if ( is_wp_error( $resp ) ) {
						throw new Exception( $resp->get_error_message() );
					}
				}
				return array();

			case 'daily_scan':
				MMI_CI_Article_Scanner::run_incremental_batch( $batch );
				return array();

			case 'monthly_audit':
				$after = (int) ( $checkpoint['after_id'] ?? 0 );
				$ids   = MMI_CI_Article_Scanner::get_post_ids_after( $after, $batch );
				foreach ( $ids as $pid ) {
					MMI_CI_Article_Scanner::scan_post( $pid );
					MMI_CI_Scoring_Engine::score_post( $pid );
					$after = $pid;
				}
				if ( count( $ids ) >= $batch ) {
					return array(
						'resume'     => true,
						'checkpoint' => array( 'after_id' => $after ),
					);
				}
				MMI_CI_Scoring_Engine::detect_duplicate_candidates( 500 );
				MMI_CI_Reports::generate_monthly_report();
				self::notify_admin_report_ready();
				return array();

			default:
				return array();
		}
	}

	/**
	 * Email admin when monthly report is ready.
	 */
	private static function notify_admin_report_ready() {
		$admin_email = get_option( 'admin_email' );
		if ( ! $admin_email ) {
			return;
		}

		wp_mail(
			$admin_email,
			__( 'MyMobileIndia Content Intelligence: Monthly report ready', 'mmi-content-intelligence' ),
			__( 'The monthly content audit report is ready for review in the WordPress admin (report-only mode).', 'mmi-content-intelligence' )
		);
	}

	/**
	 * @param int $job_id Job ID.
	 * @return bool
	 */
	private static function acquire_lock( $job_id ) {
		$lock = get_option( self::LOCK_OPTION, array() );
		if ( is_array( $lock ) && ! empty( $lock['job_id'] ) ) {
			$ts = isset( $lock['ts'] ) ? (int) $lock['ts'] : 0;
			if ( time() - $ts < 900 ) {
				return false;
			}
		}

		update_option(
			self::LOCK_OPTION,
			array(
				'job_id' => $job_id,
				'ts'     => time(),
			),
			false
		);
		return true;
	}

	private static function release_lock() {
		delete_option( self::LOCK_OPTION );
	}
}