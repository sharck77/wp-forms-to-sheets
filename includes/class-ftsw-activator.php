<?php
/**
 * Activation hook.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Activator
 */
class FTSW_Activator {

	/**
	 * Create the log table, default settings, and cron events.
	 */
	public static function activate() {
		FTSW_Logger::create_table();

		if ( false === get_option( FTSW_OPTION_KEY ) ) {
			add_option( FTSW_OPTION_KEY, FTSW_Settings::defaults() );
		}

		update_option( 'ftsw_db_version', FTSW_DB_VERSION );
		FTSW_Queue::schedule();
	}
}
