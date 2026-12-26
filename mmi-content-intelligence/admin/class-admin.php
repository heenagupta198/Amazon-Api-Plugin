<?php
/**
 * WordPress admin dashboard UI.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menus and screens.
 */
class MMI_CI_Admin {

	/**
	 * Init hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_oauth_callback' ) );
	}

	/**
	 * Register admin menu.
	 */
	public static function register_menu() {
		if ( ! MMI_CI_Security::can_view() ) {
			return;
		}

		add_menu_page(
			__( 'Content Intelligence', 'mmi-content-intelligence' ),
			__( 'Content Intelligence', 'mmi-content-intelligence' ),
			MMI_CI_Security::CAP_MANAGE,
			'mmi-ci-overview',
			array( __CLASS__, 'render_overview' ),
			'dashicons-analytics',
			58
		);

		$pages = array(
			'mmi-ci-overview'     => array( __( 'Overview', 'mmi-content-intelligence' ), 'render_overview' ),
			'mmi-ci-audit'        => array( __( 'Article Audit', 'mmi-content-intelligence' ), 'render_audit' ),
			'mmi-ci-gsc'          => array( __( 'Google Search Console', 'mmi-content-intelligence' ), 'render_gsc' ),
			'mmi-ci-ga4'          => array( __( 'Google Analytics', 'mmi-content-intelligence' ), 'render_ga4' ),
			'mmi-ci-reports'      => array( __( 'Content Quality Reports', 'mmi-content-intelligence' ), 'render_reports' ),
			'mmi-ci-review'       => array( __( 'Review and Approval', 'mmi-content-intelligence' ), 'render_review' ),
			'mmi-ci-noindex-log'  => array( __( 'Noindex History', 'mmi-content-intelligence' ), 'render_noindex_log' ),
			'mmi-ci-rollback'     => array( __( 'Rollback', 'mmi-content-intelligence' ), 'render_rollback' ),
			'mmi-ci-api-settings' => array( __( 'API Settings', 'mmi-content-intelligence' ), 'render_api_settings' ),
			'mmi-ci-automation'   => array( __( 'Automation Settings', 'mmi-content-intelligence' ), 'render_automation' ),
			'mmi-ci-logs'         => array( __( 'System Logs', 'mmi-content-intelligence' ), 'render_logs' ),
		);

		foreach ( $pages as $slug => $meta ) {
			if ( 'mmi-ci-overview' === $slug ) {
				continue;
			}
			add_submenu_page(
				'mmi-ci-overview',
				$meta[0],
				$meta[0],
				MMI_CI_Security::CAP_MANAGE,
				$slug,
				array( __CLASS__, $meta[1] )
			);
		}
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'mmi-ci' ) ) {
			return;
		}

		wp_enqueue_style(
			'mmi-ci-admin',
			MMI_CI_URL . 'assets/css/admin.css',
			array(),
			MMI_CI_VERSION
		);

		wp_enqueue_script(
			'mmi-ci-admin',
			MMI_CI_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			MMI_CI_VERSION,
			true
		);

		wp_localize_script(
			'mmi-ci-admin',
			'mmiCiAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => MMI_CI_Security::create_nonce(),
				'i18n'    => array(
					'confirmNoindex' => __( 'Apply noindex to the selected articles? This requires explicit confirmation.', 'mmi-content-intelligence' ),
				),
			)
		);
	}

	/**
	 * OAuth redirect handler on API settings screen.
	 */
	public static function handle_oauth_callback() {
		if ( ! is_admin() || ! MMI_CI_Security::can_view() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['page'] ) || 'mmi-ci-api-settings' !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['mmi_ci_oauth'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['code'] ) && ! empty( $_GET['state'] ) ) {
			$result = MMI_CI_Google_OAuth::handle_callback(
				sanitize_text_field( wp_unslash( $_GET['code'] ) ),
				sanitize_text_field( wp_unslash( $_GET['state'] ) )
			);

			$notice = is_wp_error( $result ) ? 'error' : 'success';
			set_transient( 'mmi_ci_admin_notice', $notice, 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=mmi-ci-api-settings' ) );
			exit;
		}
	}

	/**
	 * Overview screen.
	 */
	public static function render_overview() {
		self::render_header( __( 'Overview', 'mmi-content-intelligence' ) );
		$overview = MMI_CI_Cache::get_overview();
		?>
		<div class="mmi-ci-cards">
			<?php self::card( __( 'Eligible articles', 'mmi-content-intelligence' ), (int) $overview['eligible'] ); ?>
			<?php self::card( __( 'Articles audited', 'mmi-content-intelligence' ), (int) $overview['audited'] ); ?>
			<?php self::card( __( 'Average quality score', 'mmi-content-intelligence' ), (float) $overview['avg_score'] ); ?>
			<?php self::card( __( 'Keep Indexed', 'mmi-content-intelligence' ), (int) $overview['keep_indexed'] ); ?>
			<?php self::card( __( 'Improve Content', 'mmi-content-intelligence' ), (int) $overview['improve_content'] ); ?>
			<?php self::card( __( 'Manual Review', 'mmi-content-intelligence' ), (int) $overview['manual_review'] ); ?>
			<?php self::card( __( 'Noindex candidates', 'mmi-content-intelligence' ), (int) $overview['noindex_candidates'] ); ?>
			<?php self::card( __( 'Current noindex', 'mmi-content-intelligence' ), (int) $overview['noindex_current'] ); ?>
			<?php self::card( __( 'GSC sync', 'mmi-content-intelligence' ), esc_html( (string) $overview['gsc_sync_status'] ) ); ?>
			<?php self::card( __( 'GA4 sync', 'mmi-content-intelligence' ), esc_html( (string) $overview['ga4_sync_status'] ) ); ?>
		</div>
		<p class="description"><?php esc_html_e( 'Dashboard uses cached aggregates. Google APIs are not called on page load.', 'mmi-content-intelligence' ); ?></p>
		<?php
		self::render_footer();
	}

	public static function render_audit() {
		self::render_header( __( 'Article Audit', 'mmi-content-intelligence' ) );
		$data = self::fetch_audit_table();
		self::render_audit_table( $data );
		self::render_footer();
	}

	public static function render_gsc() {
		self::render_header( __( 'Google Search Console', 'mmi-content-intelligence' ) );
		$settings = MMI_CI_Settings::all();
		?>
		<p><?php esc_html_e( 'GSC metrics are synced on a schedule and stored locally.', 'mmi-content-intelligence' ); ?></p>
		<ul>
			<li><strong><?php esc_html_e( 'Property:', 'mmi-content-intelligence' ); ?></strong> <?php echo esc_html( (string) $settings['gsc_property_url'] ); ?></li>
			<li><strong><?php esc_html_e( 'Last sync:', 'mmi-content-intelligence' ); ?></strong> <?php echo esc_html( (string) $settings['gsc_last_sync'] ); ?></li>
			<li><strong><?php esc_html_e( 'Status:', 'mmi-content-intelligence' ); ?></strong> <?php echo esc_html( (string) $settings['gsc_sync_status'] ); ?></li>
		</ul>
		<p>
			<button type="button" class="button button-secondary mmi-ci-trigger-sync" data-job="daily_gsc"><?php esc_html_e( 'Queue GSC sync', 'mmi-content-intelligence' ); ?></button>
		</p>
		<?php
		self::render_footer();
	}

	public static function render_ga4() {
		self::render_header( __( 'Google Analytics (GA4)', 'mmi-content-intelligence' ) );
		$settings = MMI_CI_Settings::all();
		?>
		<ul>
			<li><strong><?php esc_html_e( 'Property ID:', 'mmi-content-intelligence' ); ?></strong> <?php echo esc_html( (string) $settings['ga4_property_id'] ); ?></li>
			<li><strong><?php esc_html_e( 'Last sync:', 'mmi-content-intelligence' ); ?></strong> <?php echo esc_html( (string) $settings['ga4_last_sync'] ); ?></li>
			<li><strong><?php esc_html_e( 'Status:', 'mmi-content-intelligence' ); ?></strong> <?php echo esc_html( (string) $settings['ga4_sync_status'] ); ?></li>
		</ul>
		<p>
			<button type="button" class="button button-secondary mmi-ci-trigger-sync" data-job="daily_ga4"><?php esc_html_e( 'Queue GA4 sync', 'mmi-content-intelligence' ); ?></button>
		</p>
		<?php
		self::render_footer();
	}

	public static function render_reports() {
		self::render_header( __( 'Content Quality Reports', 'mmi-content-intelligence' ) );
		$reports = MMI_CI_Reports::list_reports();
		?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=mmi_ci_export_csv' ), MMI_CI_Security::AJAX_ACTION ) ); ?>"><?php esc_html_e( 'Download current audit CSV', 'mmi-content-intelligence' ); ?></a>
			<button type="button" class="button mmi-ci-trigger-sync" data-job="monthly_audit"><?php esc_html_e( 'Queue monthly audit (report-only)', 'mmi-content-intelligence' ); ?></button>
		</p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Month', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Generated', 'mmi-content-intelligence' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $reports as $report ) : ?>
				<tr>
					<td><?php echo esc_html( $report['report_month'] ); ?></td>
					<td><?php echo esc_html( $report['created_at'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::render_footer();
	}

	public static function render_review() {
		self::render_header( __( 'Review and Approval', 'mmi-content-intelligence' ) );
		$report_only = MMI_CI_Settings::get( 'report_only_mode', true );
		?>
		<?php if ( $report_only ) : ?>
			<div class="notice notice-info"><p><?php esc_html_e( 'Report-only mode is enabled. Noindex cannot be applied until an administrator disables report-only mode in Automation Settings.', 'mmi-content-intelligence' ); ?></p></div>
		<?php endif; ?>
		<p class="description"><?php esc_html_e( 'Low traffic alone never triggers noindex. All changes require explicit administrator approval.', 'mmi-content-intelligence' ); ?></p>
		<form method="post" id="mmi-ci-review-form">
			<?php
			$data = self::fetch_audit_table( array( 'classification' => 'manual_review' ) );
			self::render_audit_table( $data, true );
			?>
			<p>
				<input type="text" name="mmi_ci_reason" id="mmi-ci-reason" placeholder="<?php esc_attr_e( 'Reason for action (required for noindex)', 'mmi-content-intelligence' ); ?>" class="regular-text" />
			</p>
			<p>
				<button type="button" class="button" data-mmi-ci-action="improve"><?php esc_html_e( 'Mark for content improvement', 'mmi-content-intelligence' ); ?></button>
				<button type="button" class="button" data-mmi-ci-action="reject"><?php esc_html_e( 'Reject candidate', 'mmi-content-intelligence' ); ?></button>
				<button type="button" class="button button-primary" data-mmi-ci-action="noindex"><?php esc_html_e( 'Apply noindex (confirmed)', 'mmi-content-intelligence' ); ?></button>
			</p>
		</form>
		<?php
		self::render_footer();
	}

	public static function render_noindex_log() {
		self::render_header( __( 'Noindex History', 'mmi-content-intelligence' ) );
		$history = MMI_CI_Rollback::get_history( 100 );
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Post', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'URL', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Action', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Verification', 'mmi-content-intelligence' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $history as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row['created_at'] ); ?></td>
					<td><?php echo esc_html( (string) $row['post_id'] ); ?></td>
					<td><a href="<?php echo esc_url( $row['canonical_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row['canonical_url'] ); ?></a></td>
					<td><?php echo esc_html( $row['action_type'] ); ?></td>
					<td><?php echo esc_html( $row['verification_status'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::render_footer();
	}

	public static function render_rollback() {
		self::render_header( __( 'Rollback', 'mmi-content-intelligence' ) );
		$history = MMI_CI_Rollback::get_history( 50 );
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Action ID', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Post', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Original', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'New', 'mmi-content-intelligence' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $history as $row ) : ?>
				<?php if ( 'noindex_apply' !== $row['action_type'] ) { continue; } ?>
				<tr>
					<td><?php echo esc_html( (string) $row['id'] ); ?></td>
					<td><?php echo esc_html( (string) $row['post_id'] ); ?></td>
					<td><?php echo esc_html( $row['original_robots'] ); ?></td>
					<td><?php echo esc_html( $row['new_robots'] ); ?></td>
					<td><button type="button" class="button mmi-ci-rollback" data-action-id="<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Rollback', 'mmi-content-intelligence' ); ?></button></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::render_footer();
	}

	public static function render_api_settings() {
		self::render_header( __( 'API Settings', 'mmi-content-intelligence' ) );
		$settings = MMI_CI_Settings::all();
		$notice   = get_transient( 'mmi_ci_admin_notice' );
		if ( $notice ) {
			delete_transient( 'mmi_ci_admin_notice' );
			printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $notice ), esc_html__( 'Google connection updated.', 'mmi-content-intelligence' ) );
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mmi_ci_save_api', 'mmi_ci_nonce' ); ?>
			<input type="hidden" name="action" value="mmi_ci_save_api" />
			<table class="form-table">
				<tr>
					<th><label for="google_client_id"><?php esc_html_e( 'Google Client ID', 'mmi-content-intelligence' ); ?></label></th>
					<td><input name="google_client_id" id="google_client_id" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['google_client_id'] ); ?>" autocomplete="off" /></td>
				</tr>
				<tr>
					<th><label for="google_client_secret"><?php esc_html_e( 'Google Client Secret', 'mmi-content-intelligence' ); ?></label></th>
					<td><input name="google_client_secret" id="google_client_secret" type="password" class="regular-text" value="<?php echo esc_attr( (string) $settings['google_client_secret'] ); ?>" autocomplete="new-password" /></td>
				</tr>
				<tr>
					<th><label for="gsc_property_url"><?php esc_html_e( 'GSC property URL', 'mmi-content-intelligence' ); ?></label></th>
					<td><input name="gsc_property_url" id="gsc_property_url" type="url" class="regular-text" value="<?php echo esc_attr( (string) $settings['gsc_property_url'] ); ?>" /></td>
				</tr>
				<tr>
					<th><label for="ga4_property_id"><?php esc_html_e( 'GA4 property ID', 'mmi-content-intelligence' ); ?></label></th>
					<td><input name="ga4_property_id" id="ga4_property_id" type="text" class="regular-text" value="<?php echo esc_attr( (string) $settings['ga4_property_id'] ); ?>" /></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save API settings', 'mmi-content-intelligence' ) ); ?>
		</form>
		<p>
			<?php
			$auth_url = MMI_CI_Google_OAuth::get_authorization_url();
			if ( is_wp_error( $auth_url ) ) :
				?>
				<span class="notice notice-error inline"><p><?php echo esc_html( $auth_url->get_error_message() ); ?></p></span>
			<?php else : ?>
				<a class="button button-primary" href="<?php echo esc_url( $auth_url ); ?>"><?php esc_html_e( 'Connect Google account', 'mmi-content-intelligence' ); ?></a>
			<?php endif; ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mmi_ci_disconnect_google' ), 'mmi_ci_disconnect_google' ) ); ?>"><?php esc_html_e( 'Disconnect', 'mmi-content-intelligence' ); ?></a>
		</p>
		<?php
		self::render_footer();
	}

	public static function render_automation() {
		self::render_header( __( 'Automation Settings', 'mmi-content-intelligence' ) );
		$settings = MMI_CI_Settings::all();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mmi_ci_save_automation', 'mmi_ci_nonce' ); ?>
			<input type="hidden" name="action" value="mmi_ci_save_automation" />
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Report-only mode', 'mmi-content-intelligence' ); ?></th>
					<td><label><input type="checkbox" name="report_only_mode" value="1" <?php checked( ! empty( $settings['report_only_mode'] ) ); ?> /> <?php esc_html_e( 'Recommended for first production deployment', 'mmi-content-intelligence' ); ?></label></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Pause automation', 'mmi-content-intelligence' ); ?></th>
					<td><label><input type="checkbox" name="automation_paused" value="1" <?php checked( ! empty( $settings['automation_paused'] ) ); ?> /></label></td>
				</tr>
				<tr>
					<th><label for="batch_size"><?php esc_html_e( 'Batch size', 'mmi-content-intelligence' ); ?></label></th>
					<td><input type="number" min="10" max="500" name="batch_size" id="batch_size" value="<?php echo esc_attr( (int) $settings['batch_size'] ); ?>" /></td>
				</tr>
			</table>
			<h2><?php esc_html_e( 'Score weights', 'mmi-content-intelligence' ); ?></h2>
			<table class="form-table">
				<?php foreach ( $settings['score_weights'] as $key => $weight ) : ?>
					<tr>
						<th><label for="weight_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $key ); ?></label></th>
						<td><input type="number" min="0" max="100" name="score_weights[<?php echo esc_attr( $key ); ?>]" id="weight_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (int) $weight ); ?>" /></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
		self::render_footer();
	}

	public static function render_logs() {
		self::render_header( __( 'System Logs', 'mmi-content-intelligence' ) );
		global $wpdb;
		$table = MMI_CI_Database::table( 'logs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 200", ARRAY_A );
		?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Time', 'mmi-content-intelligence' ); ?></th><th><?php esc_html_e( 'Level', 'mmi-content-intelligence' ); ?></th><th><?php esc_html_e( 'Message', 'mmi-content-intelligence' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $row['created_at'] ); ?></td>
					<td><?php echo esc_html( $row['level'] ); ?></td>
					<td><?php echo esc_html( $row['message'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		self::render_footer();
	}

	/**
	 * @param string $title Title.
	 */
	private static function render_header( $title ) {
		if ( ! MMI_CI_Security::can_view() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'mmi-content-intelligence' ) );
		}
		echo '<div class="wrap mmi-ci-wrap"><h1>' . esc_html( $title ) . '</h1>';
	}

	private static function render_footer() {
		echo '</div>';
	}

	/**
	 * @param string       $label Label.
	 * @param string|float $value Value.
	 */
	private static function card( $label, $value ) {
		echo '<div class="mmi-ci-card"><span class="mmi-ci-card-label">' . esc_html( $label ) . '</span><span class="mmi-ci-card-value">' . esc_html( (string) $value ) . '</span></div>';
	}

	/**
	 * @param array<string,string> $filters Filters.
	 * @return array{rows:array,total:int,page:int,per_page:int}
	 */
	private static function fetch_audit_table( array $filters = array() ) {
		global $wpdb;

		$per_page = 25;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$offset = ( $page - 1 ) * $per_page;

		$audit = MMI_CI_Database::table( 'audit' );
		$gsc   = MMI_CI_Database::table( 'gsc' );
		$ga4   = MMI_CI_Database::table( 'ga4' );

		$where  = 'WHERE 1=1';
		$params = array();

		if ( ! empty( $filters['classification'] ) ) {
			$where   .= ' AND a.classification = %s';
			$params[] = $filters['classification'];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['s'] ) ) {
			$search   = '%' . $wpdb->esc_like( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) . '%';
			$where   .= ' AND (a.post_title LIKE %s OR a.canonical_url LIKE %s)';
			$params[] = $search;
			$params[] = $search;
		}

		$count_sql = "SELECT COUNT(*) FROM {$audit} a {$where}";
		if ( $params ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) $wpdb->get_var( $count_sql );
		}

		$sql = "SELECT a.*, g.clicks, g.impressions, g.ctr, g.avg_position,
			q.total_users AS ga4_users, q.sessions AS ga4_sessions, q.engagement_rate
			FROM {$audit} a
			LEFT JOIN {$gsc} g ON g.url_hash = a.url_hash AND g.period_key = '28d' AND g.country = '' AND g.device = ''
			LEFT JOIN {$ga4} q ON q.url_hash = a.url_hash AND q.period_key = '28d'
			{$where}
			ORDER BY a.quality_score ASC
			LIMIT %d OFFSET %d";

		$params[] = $per_page;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		return array(
			'rows'     => is_array( $rows ) ? $rows : array(),
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * @param array{rows:array,total:int,page:int,per_page:int} $data Data.
	 * @param bool                                              $bulk Bulk select.
	 */
	private static function render_audit_table( array $data, $bulk = false ) {
		?>
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'mmi-ci-audit' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>" />
			<p class="search-box">
				<label class="screen-reader-text" for="mmi-ci-search"><?php esc_html_e( 'Search articles', 'mmi-content-intelligence' ); ?></label>
				<input type="search" id="mmi-ci-search" name="s" value="<?php echo isset( $_GET['s'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>" />
				<?php submit_button( __( 'Search', 'mmi-content-intelligence' ), '', '', false ); ?>
			</p>
		</form>
		<table class="widefat striped mmi-ci-audit-table">
			<thead>
				<tr>
					<?php if ( $bulk ) : ?><th class="check-column"><input type="checkbox" id="mmi-ci-select-all" /></th><?php endif; ?>
					<th><?php esc_html_e( 'Title', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'GSC clicks', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Impressions', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'CTR', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Position', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'GA4 users', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Engagement', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Score', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Recommendation', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Yoast', 'mmi-content-intelligence' ); ?></th>
					<th><?php esc_html_e( 'Details', 'mmi-content-intelligence' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $data['rows'] as $row ) : ?>
				<tr>
					<?php if ( $bulk ) : ?>
						<th scope="row" class="check-column"><input type="checkbox" class="mmi-ci-bulk" name="post_ids[]" value="<?php echo esc_attr( (string) $row['post_id'] ); ?>" /></th>
					<?php endif; ?>
					<td>
						<strong><?php echo esc_html( $row['post_title'] ); ?></strong><br />
						<a href="<?php echo esc_url( $row['canonical_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $row['canonical_url'] ); ?></a>
					</td>
					<td><?php echo null === $row['clicks'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['clicks'] ); ?></td>
					<td><?php echo null === $row['impressions'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['impressions'] ); ?></td>
					<td><?php echo null === $row['ctr'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['ctr'] ); ?></td>
					<td><?php echo null === $row['avg_position'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['avg_position'] ); ?></td>
					<td><?php echo null === $row['ga4_users'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['ga4_users'] ); ?></td>
					<td><?php echo null === $row['engagement_rate'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['engagement_rate'] ); ?></td>
					<td><?php echo null === $row['quality_score'] ? esc_html__( 'n/a', 'mmi-content-intelligence' ) : esc_html( (string) $row['quality_score'] ); ?></td>
					<td><?php echo esc_html( $row['recommendation'] ); ?></td>
					<td><?php echo esc_html( $row['yoast_robots'] ); ?></td>
					<td><button type="button" class="button-link mmi-ci-details" data-post-id="<?php echo esc_attr( (string) $row['post_id'] ); ?>"><?php esc_html_e( 'View', 'mmi-content-intelligence' ); ?></button></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $data['total'] / max( 1, $data['per_page'] ) );
		if ( $pages > 1 ) {
			echo '<p class="tablenav-pages">' . esc_html( sprintf( 'Page %1$d of %2$d', $data['page'], $pages ) ) . '</p>';
		}
	}
}