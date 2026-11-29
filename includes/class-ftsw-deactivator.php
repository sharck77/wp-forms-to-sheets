<?php
/**
 * Deactivation hook.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Deactivator
 */
class FTSW_Deactivator {

	/**
	 * Stop cron events. Settings and logs are kept until uninstall.
	 */
	public static function deactivate() {
		FTSW_Queue::unschedule();
	}
}
