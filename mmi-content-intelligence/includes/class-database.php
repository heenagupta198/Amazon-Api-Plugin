<?php
/**
 * Database schema and helpers.
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

/**
 * Custom tables for MMI Content Intelligence.
 */
class MMI_CI_Database {

	const DB_VERSION_OPTION = 'mmi_ci_db_version';
	const DB_VERSION        = '1.0.0';

	/**
	 * Table names without prefix.
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'audit'    => $wpdb->prefix . 'mmi_ci_audit',
			'gsc'      => $wpdb->prefix . 'mmi_ci_gsc',
			'ga4'      => $wpdb->prefix . 'mmi_ci_ga4',
			'logs'     => $wpdb->prefix . 'mmi_ci_logs',
			'actions'  => $wpdb->prefix . 'mmi_ci_actions',
			'settings' => $wpdb->prefix . 'mmi_ci_settings',
			'jobs'     => $wpdb->prefix . 'mmi_ci_jobs',
			'reports'  => $wpdb->prefix . 'mmi_ci_reports',
			'scan_state' => $wpdb->prefix . 'mmi_ci_scan_state',
		);
	}

	/**
	 * @param string $key Table key from tables().
	 * @return string
	 */
	public static function table( $key ) {
		$tables = self::tables();
		return isset( $tables[ $key ] ) ? $tables[ $key ] : '';
	}

	/**
	 * Install or upgrade schema via dbDelta.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t       = self::tables();

		$sql = array();

		$sql[] = "CREATE TABLE {$t['audit']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			canonical_url varchar(512) NOT NULL DEFAULT '',
			url_hash char(64) NOT NULL DEFAULT '',
			post_title text NOT NULL,
			published_at datetime DEFAULT NULL,
			modified_at datetime DEFAULT NULL,
			word_count int(11) unsigned NOT NULL DEFAULT 0,
			categories longtext NULL,
			tags longtext NULL,
			featured_image_id bigint(20) unsigned NOT NULL DEFAULT 0,
			inline_image_count int(11) unsigned NOT NULL DEFAULT 0,
			internal_link_count int(11) unsigned NOT NULL DEFAULT 0,
			external_link_count int(11) unsigned NOT NULL DEFAULT 0,
			yoast_robots varchar(128) NOT NULL DEFAULT '',
			sitemap_eligible tinyint(1) NOT NULL DEFAULT 1,
			quality_score decimal(5,2) DEFAULT NULL,
			score_components longtext NULL,
			recommendation varchar(64) NOT NULL DEFAULT '',
			classification varchar(64) NOT NULL DEFAULT '',
			review_status varchar(64) NOT NULL DEFAULT 'pending',
			gsc_data_status varchar(32) NOT NULL DEFAULT 'unavailable',
			ga4_data_status varchar(32) NOT NULL DEFAULT 'unavailable',
			is_duplicate_candidate tinyint(1) NOT NULL DEFAULT 0,
			is_thin_content tinyint(1) NOT NULL DEFAULT 0,
			explanations longtext NULL,
			scanned_at datetime DEFAULT NULL,
			score_calculated_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY post_id (post_id),
			KEY url_hash (url_hash),
			KEY classification (classification),
			KEY quality_score (quality_score),
			KEY scanned_at (scanned_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['gsc']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned DEFAULT NULL,
			page_url varchar(512) NOT NULL DEFAULT '',
			url_hash char(64) NOT NULL DEFAULT '',
			period_key varchar(32) NOT NULL DEFAULT '',
			clicks int(11) unsigned DEFAULT NULL,
			impressions int(11) unsigned DEFAULT NULL,
			ctr decimal(10,6) DEFAULT NULL,
			avg_position decimal(10,4) DEFAULT NULL,
			country varchar(8) NOT NULL DEFAULT '',
			device varchar(32) NOT NULL DEFAULT '',
			synced_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_period_dims (url_hash,period_key,country,device),
			KEY post_id (post_id),
			KEY period_key (period_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['ga4']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned DEFAULT NULL,
			landing_page varchar(512) NOT NULL DEFAULT '',
			url_hash char(64) NOT NULL DEFAULT '',
			period_key varchar(32) NOT NULL DEFAULT '',
			total_users int(11) unsigned DEFAULT NULL,
			sessions int(11) unsigned DEFAULT NULL,
			engaged_sessions int(11) unsigned DEFAULT NULL,
			engagement_rate decimal(10,6) DEFAULT NULL,
			avg_engagement_time decimal(12,4) DEFAULT NULL,
			organic_users int(11) unsigned DEFAULT NULL,
			organic_sessions int(11) unsigned DEFAULT NULL,
			synced_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY url_period (url_hash,period_key),
			KEY post_id (post_id),
			KEY period_key (period_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['logs']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			level varchar(16) NOT NULL DEFAULT 'info',
			message text NOT NULL,
			context longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY level (level),
			KEY created_at (created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['actions']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			canonical_url varchar(512) NOT NULL DEFAULT '',
			action_type varchar(64) NOT NULL DEFAULT '',
			original_robots varchar(128) NOT NULL DEFAULT '',
			new_robots varchar(128) NOT NULL DEFAULT '',
			admin_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			reason text NULL,
			verification_status varchar(32) NOT NULL DEFAULT 'pending',
			verification_notes longtext NULL,
			is_rollback tinyint(1) NOT NULL DEFAULT 0,
			related_action_id bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY action_type (action_type),
			KEY created_at (created_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['settings']} (
			setting_key varchar(191) NOT NULL,
			setting_value longtext NULL,
			is_encrypted tinyint(1) NOT NULL DEFAULT 0,
			updated_at datetime DEFAULT NULL,
			PRIMARY KEY  (setting_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['jobs']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_type varchar(64) NOT NULL DEFAULT '',
			status varchar(32) NOT NULL DEFAULT 'pending',
			locked_at datetime DEFAULT NULL,
			lock_token varchar(64) NOT NULL DEFAULT '',
			checkpoint longtext NULL,
			attempts int(11) unsigned NOT NULL DEFAULT 0,
			last_error text NULL,
			scheduled_for datetime DEFAULT NULL,
			started_at datetime DEFAULT NULL,
			completed_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY job_type_status (job_type,status),
			KEY scheduled_for (scheduled_for)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['reports']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			report_month char(7) NOT NULL DEFAULT '',
			file_path varchar(512) NOT NULL DEFAULT '',
			summary longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY report_month (report_month)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['scan_state']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			state_key varchar(64) NOT NULL DEFAULT '',
			state_value longtext NULL,
			updated_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY state_key (state_key)
		) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Run migrations when version changes.
	 */
	public static function maybe_upgrade() {
		$current = get_option( self::DB_VERSION_OPTION, '' );
		if ( self::DB_VERSION !== $current ) {
			self::install();
		}
	}
}