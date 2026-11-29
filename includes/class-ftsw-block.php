<?php
/**
 * Gutenberg status-widget block.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Block
 */
class FTSW_Block {

	/**
	 * Singleton.
	 *
	 * @var FTSW_Block|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return FTSW_Block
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
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the block from block.json.
	 */
	public function register() {
		register_block_type(
			FTSW_DIR . 'blocks/status-widget',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Server-side render.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$days = isset( $attributes['days'] ) ? absint( $attributes['days'] ) : 7;
		wp_enqueue_style( 'ftsw-status-widget-style' );
		return FTSW_Shortcode::markup( $days );
	}
}
