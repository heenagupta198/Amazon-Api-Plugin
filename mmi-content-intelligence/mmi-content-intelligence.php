<?php
/**
 * Plugin Name: MyMobileIndia Content Intelligence
 * Plugin URI:  https://mymobileindia.com
 * Description: Audits published news articles, combines GSC and GA4 data, scores content quality, and supports manual noindex workflows (report-only by default).
 * Version:     1.0.0
 * Author:      MyMobileIndia
 * Text Domain: mmi-content-intelligence
 * Requires at least: 6.0
 * Requires PHP: 8.0
 *
 * @package MMI_Content_Intelligence
 */

defined( 'ABSPATH' ) || exit;

define( 'MMI_CI_VERSION', '1.0.0' );
define( 'MMI_CI_FILE', __FILE__ );
define( 'MMI_CI_PATH', plugin_dir_path( __FILE__ ) );
define( 'MMI_CI_URL', plugin_dir_url( __FILE__ ) );
define( 'MMI_CI_BASENAME', plugin_basename( __FILE__ ) );

require_once MMI_CI_PATH . 'includes/class-autoloader.php';
MMI_CI_Autoloader::register();

register_activation_hook( __FILE__, array( 'MMI_CI_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MMI_CI_Deactivator', 'deactivate' ) );

/**
 * Bootstrap plugin.
 */
function mmi_ci_init() {
	MMI_CI_Plugin::instance();
}
add_action( 'plugins_loaded', 'mmi_ci_init' );