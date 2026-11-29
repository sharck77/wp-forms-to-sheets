<?php
/**
 * WP-Cron retry queue.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Queue
 */
class FTSW_Queue {

	/**
	 * Singleton.
	 *
	 * @var FTSW_Queue|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return FTSW_Queue
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( FTSW_CRON_HOOK, array( $this, 'process' ) );
		add_action( FTSW_CLEANUP_HOOK, array( 'FTSW_Logger', 'purge_expired' ) );
	}

	/**
	 * Add a five-minute cron interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function schedules( $schedules ) {
		if ( ! isset( $schedules['ftsw_five_minutes'] ) ) {
			$schedules['ftsw_five_minutes'] = array(
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every five minutes (Forms to Sheets)', 'forms-to-sheets-webhook' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule recurring events if they are missing.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( FTSW_CRON_HOOK ) ) {
			wp_schedule_event( time(), 'ftsw_five_minutes', FTSW_CRON_HOOK );
		}
		if ( ! wp_next_scheduled( FTSW_CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', FTSW_CLEANUP_HOOK );
		}
	}

	/**
	 * Clear scheduled events.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( FTSW_CRON_HOOK );
		wp_clear_scheduled_hook( FTSW_CLEANUP_HOOK );
	}

	/**
	 * Process due queue items.
	 */
	public function process() {
		if ( ! FTSW_Settings::get( 'retry_enabled', 1 ) ) {
			return;
		}

		$due = FTSW_Logger::due( 20 );
		foreach ( $due as $row ) {
			FTSW_Dispatcher::send_row( $row );
		}
	}
}
