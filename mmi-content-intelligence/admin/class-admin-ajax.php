<?php
/**
 * Admin AJAX and admin-post handlers.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * AJAX + form handlers.
 */
class MMI_CI_Admin_Ajax {

	/**
	 * Init hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_mmi_ci_trigger_job', array( __CLASS__, 'trigger_job' ) );
		add_action( 'wp_ajax_mmi_ci_article_details', array( __CLASS__, 'article_details' ) );
		add_action( 'wp_ajax_mmi_ci_review_action', array( __CLASS__, 'review_action' ) );
		add_action( 'wp_ajax_mmi_ci_rollback', array( __CLASS__, 'rollback' ) );
		add_action( 'wp_ajax_mmi_ci_export_csv', array( __CLASS__, 'export_csv' ) );

		add_action( 'admin_post_mmi_ci_save_api', array( __CLASS__, 'save_api' ) );
		add_action( 'admin_post_mmi_ci_save_automation', array( __CLASS__, 'save_automation' ) );
		add_action( 'admin_post_mmi_ci_disconnect_google', array( __CLASS__, 'disconnect_google' ) );
	}

	/**
	 * Queue background job.
	 */
	public static function trigger_job() {
		self::authorize_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$job = isset( $_POST['job'] ) ? sanitize_key( wp_unslash( $_POST['job'] ) ) : '';
		$map = array(
			'daily_gsc'    => array( 'daily_gsc', array( 'period' => '28d', 'start_row' => 0 ) ),
			'daily_ga4'    => array( 'daily_ga4', array() ),
			'daily_scan'   => array( 'daily_scan', array() ),
			'monthly_audit'=> array( 'monthly_audit', array( 'after_id' => 0 ) ),
		);

		if ( ! isset( $map[ $job ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown job.', 'mmi-content-intelligence' ) ), 400 );
		}

		$id = MMI_CI_Job_Runner::enqueue( $map[ $job ][0], $map[ $job ][1] );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Job already queued or running.', 'mmi-content-intelligence' ) ), 409 );
		}

		wp_send_json_success( array( 'job_id' => $id ) );
	}

	/**
	 * Article scoring explanation JSON.
	 */
	public static function article_details() {
		self::authorize_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

		global $wpdb;
		$table = MMI_CI_Database::table( 'audit' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_title, quality_score, score_components, explanations, recommendation FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );

		if ( ! $row ) {
			wp_send_json_error( array( 'message' => __( 'Not found.', 'mmi-content-intelligence' ) ), 404 );
		}

		wp_send_json_success(
			array(
				'title'          => $row['post_title'],
				'score'          => $row['quality_score'],
				'components'     => json_decode( (string) $row['score_components'], true ),
				'explanations'   => json_decode( (string) $row['explanations'], true ),
				'recommendation' => $row['recommendation'],
			)
		);
	}

	/**
	 * Review actions: improve, reject, noindex.
	 */
	public static function review_action() {
		self::authorize_ajax();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$action   = isset( $_POST['review_action'] ) ? sanitize_key( wp_unslash( $_POST['review_action'] ) ) : '';
		$reason   = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
		$confirm  = ! empty( $_POST['confirmed'] );
		$post_ids = isset( $_POST['post_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['post_ids'] ) ) : array();

		if ( ! $post_ids ) {
			wp_send_json_error( array( 'message' => __( 'No articles selected.', 'mmi-content-intelligence' ) ), 400 );
		}

		$user_id = get_current_user_id();

		switch ( $action ) {
			case 'improve':
				foreach ( $post_ids as $pid ) {
					MMI_CI_Approval_Workflow::set_review_status( $pid, 'improve_marked', $user_id );
				}
				wp_send_json_success();
			case 'reject':
				foreach ( $post_ids as $pid ) {
					MMI_CI_Approval_Workflow::set_review_status( $pid, 'rejected', $user_id );
				}
				wp_send_json_success();
			case 'noindex':
				if ( '' === $reason ) {
					wp_send_json_error( array( 'message' => __( 'Reason is required.', 'mmi-content-intelligence' ) ), 400 );
				}
				$result = MMI_CI_Approval_Workflow::apply_noindex_bulk( $post_ids, $user_id, $reason, $confirm );
				wp_send_json_success( $result );
			default:
				wp_send_json_error( array( 'message' => __( 'Invalid action.', 'mmi-content-intelligence' ) ), 400 );
		}
	}

	/**
	 * Rollback action.
	 */
	public static function rollback() {
		self::authorize_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$action_id = isset( $_POST['action_id'] ) ? absint( $_POST['action_id'] ) : 0;
		$result    = MMI_CI_Rollback::rollback( $action_id, get_current_user_id() );
		if ( empty( $result['success'] ) ) {
			wp_send_json_error( $result, 400 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * CSV download.
	 */
	public static function export_csv() {
		if ( ! MMI_CI_Security::can_view() ) {
			wp_die( esc_html__( 'Forbidden.', 'mmi-content-intelligence' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['_wpnonce'] ) || ! MMI_CI_Security::verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'mmi-content-intelligence' ), 403 );
		}

		if ( ! MMI_CI_Security::rate_limit( 'csv_export' ) ) {
			wp_die( esc_html__( 'Rate limit exceeded.', 'mmi-content-intelligence' ), 429 );
		}

		$csv = MMI_CI_Csv_Export::build_monthly_rows();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=mmi-ci-audit-' . gmdate( 'Y-m-d' ) . '.csv' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Save API settings form.
	 */
	public static function save_api() {
		self::authorize_post( 'mmi_ci_save_api' );

		MMI_CI_Settings::update(
			array(
				'google_client_id'     => isset( $_POST['google_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['google_client_id'] ) ) : '',
				'google_client_secret' => isset( $_POST['google_client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['google_client_secret'] ) ) : '',
				'gsc_property_url'     => isset( $_POST['gsc_property_url'] ) ? MMI_CI_Security::sanitize_url( wp_unslash( $_POST['gsc_property_url'] ) ) : '',
				'ga4_property_id'      => isset( $_POST['ga4_property_id'] ) ? sanitize_text_field( wp_unslash( $_POST['ga4_property_id'] ) ) : '',
			)
		);

		wp_safe_redirect( admin_url( 'admin.php?page=mmi-ci-api-settings&updated=1' ) );
		exit;
	}

	/**
	 * Save automation settings.
	 */
	public static function save_automation() {
		self::authorize_post( 'mmi_ci_save_automation' );

		$weights = isset( $_POST['score_weights'] ) && is_array( $_POST['score_weights'] )
			? array_map( 'absint', wp_unslash( $_POST['score_weights'] ) )
			: array();

		MMI_CI_Settings::update(
			array(
				'report_only_mode'  => ! empty( $_POST['report_only_mode'] ),
				'automation_paused' => ! empty( $_POST['automation_paused'] ),
				'batch_size'        => isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 100,
				'score_weights'     => array_merge( MMI_CI_Settings::get( 'score_weights' ), $weights ),
			)
		);

		wp_safe_redirect( admin_url( 'admin.php?page=mmi-ci-automation&updated=1' ) );
		exit;
	}

	/**
	 * Disconnect Google OAuth.
	 */
	public static function disconnect_google() {
		self::authorize_post( 'mmi_ci_disconnect_google' );
		MMI_CI_Google_OAuth::disconnect();
		wp_safe_redirect( admin_url( 'admin.php?page=mmi-ci-api-settings&disconnected=1' ) );
		exit;
	}

	/**
	 * AJAX auth guard.
	 */
	private static function authorize_ajax() {
		if ( ! MMI_CI_Security::can_view() ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden.', 'mmi-content-intelligence' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! MMI_CI_Security::verify_nonce( $nonce ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid nonce.', 'mmi-content-intelligence' ) ), 403 );
		}

		if ( ! MMI_CI_Security::rate_limit( 'ajax' ) ) {
			wp_send_json_error( array( 'message' => __( 'Rate limit exceeded.', 'mmi-content-intelligence' ) ), 429 );
		}
	}

	/**
	 * @param string $action Nonce action.
	 */
	private static function authorize_post( $action ) {
		if ( ! MMI_CI_Security::can_view() ) {
			wp_die( esc_html__( 'Forbidden.', 'mmi-content-intelligence' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_POST['mmi_ci_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mmi_ci_nonce'] ) ), $action ) ) {
			wp_die( esc_html__( 'Invalid nonce.', 'mmi-content-intelligence' ), 403 );
		}
	}
}