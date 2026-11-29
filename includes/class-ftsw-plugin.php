<?php
/**
 * Main plugin orchestrator.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Plugin
 */
class FTSW_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var FTSW_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return FTSW_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire up all hooks.
	 */
	public function init() {
		load_plugin_textdomain( 'forms-to-sheets-webhook', false, dirname( FTSW_BASENAME ) . '/languages' );

		FTSW_Logger::maybe_upgrade();
		FTSW_Settings::instance()->hooks();
		FTSW_Queue::instance()->hooks();
		FTSW_Admin::instance()->hooks();
		FTSW_Shortcode::instance()->hooks();
		FTSW_Block::instance()->hooks();
		FTSW_Integrations::instance()->hooks();

		add_filter( 'plugin_action_links_' . FTSW_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=forms-to-sheets-webhook' );
		array_unshift(
			$links,
			'<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'forms-to-sheets-webhook' ) . '</a>'
		);
		return $links;
	}
}
