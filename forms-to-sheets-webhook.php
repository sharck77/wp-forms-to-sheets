<?php
/**
 * Plugin Name:       TidyRox Forms to Sheets
 * Plugin URI:        https://github.com/sharck77/wp-forms-to-sheets
 * Description:       Send Contact Form 7, WPForms, Fluent Forms, and Gravity Forms submissions to a webhook (for example a Google Apps Script web app that appends rows to Google Sheets). Includes retries, deduplication, and a delivery log.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Daniel Dorunga
 * Author URI:        https://danieldorunga.ro
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forms-to-sheets-webhook
 * Domain Path:       /languages
 *
 * This plugin is a public portfolio demonstration by Daniel Dorunga / TIDYROX S.R.L.
 * It is released under the GPL so others can learn from and reuse the code.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

define( 'FTSW_VERSION', '1.0.0' );
define( 'FTSW_DB_VERSION', '1.0.0' );
define( 'FTSW_FILE', __FILE__ );
define( 'FTSW_DIR', plugin_dir_path( __FILE__ ) );
define( 'FTSW_URL', plugin_dir_url( __FILE__ ) );
define( 'FTSW_BASENAME', plugin_basename( __FILE__ ) );
define( 'FTSW_OPTION_KEY', 'ftsw_settings' );
define( 'FTSW_CRON_HOOK', 'ftsw_process_queue' );
define( 'FTSW_CLEANUP_HOOK', 'ftsw_cleanup_logs' );

require_once FTSW_DIR . 'includes/class-ftsw-autoloader.php';
FTSW_Autoloader::register();

register_activation_hook( FTSW_FILE, array( 'FTSW_Activator', 'activate' ) );
register_deactivation_hook( FTSW_FILE, array( 'FTSW_Deactivator', 'deactivate' ) );

/**
 * Boot the plugin after WordPress (and other plugins) have loaded.
 */
function ftsw_boot() {
	FTSW_Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'ftsw_boot' );
