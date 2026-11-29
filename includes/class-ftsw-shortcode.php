<?php
/**
 * [ftsw_status] shortcode and shared status markup.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Shortcode
 */
class FTSW_Shortcode {

	/**
	 * Singleton.
	 *
	 * @var FTSW_Shortcode|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return FTSW_Shortcode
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
		add_shortcode( 'ftsw_status', array( $this, 'render' ) );
		add_shortcode( 'fts_status', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	/**
	 * Front-end styles when the shortcode might appear. Kept tiny, always safe to load on singular content.
	 */
	public function maybe_enqueue() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		if ( has_shortcode( $post->post_content, 'ftsw_status' ) || has_shortcode( $post->post_content, 'fts_status' ) || has_block( 'ftsw/status-widget', $post ) ) {
			wp_enqueue_style(
				'ftsw-status-widget',
				FTSW_URL . 'blocks/status-widget/style.css',
				array(),
				FTSW_VERSION
			);
		}
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'days' => '7',
			),
			$atts,
			'ftsw_status'
		);

		return self::markup( absint( $atts['days'] ) );
	}

	/**
	 * Shared markup used by the shortcode and the block.
	 *
	 * Only aggregate counts are shown. No payloads, URLs, or secrets.
	 *
	 * @param int $days Window in days.
	 * @return string
	 */
	public static function markup( $days = 7 ) {
		$days  = $days > 0 ? $days : 7;
		$stats = FTSW_Logger::stats( $days );
		$ready = FTSW_Settings::is_configured();

		$state_label = $ready
			? __( 'Webhook configured', 'forms-to-sheets-webhook' )
			: __( 'Webhook not configured', 'forms-to-sheets-webhook' );

		$last = $stats['last_success_at']
			? $stats['last_success_at'] . ' UTC'
			: __( 'No successful delivery yet', 'forms-to-sheets-webhook' );

		$title = sprintf(
			/* translators: %d: number of days. */
			__( 'Form delivery — last %d days', 'forms-to-sheets-webhook' ),
			$days
		);

		ob_start();
		?>
		<div class="ftsw-status-widget">
			<p class="ftsw-status-widget__title"><?php echo esc_html( $title ); ?></p>
			<p class="ftsw-status-widget__state <?php echo $ready ? 'is-ready' : 'is-pending'; ?>">
				<?php echo esc_html( $state_label ); ?>
			</p>
			<ul class="ftsw-status-widget__counts">
				<li><span><?php echo esc_html__( 'Delivered', 'forms-to-sheets-webhook' ); ?></span> <strong><?php echo esc_html( (string) $stats['success'] ); ?></strong></li>
				<li><span><?php echo esc_html__( 'Pending', 'forms-to-sheets-webhook' ); ?></span> <strong><?php echo esc_html( (string) $stats['pending'] ); ?></strong></li>
				<li><span><?php echo esc_html__( 'Failed', 'forms-to-sheets-webhook' ); ?></span> <strong><?php echo esc_html( (string) $stats['failed'] ); ?></strong></li>
			</ul>
			<p class="ftsw-status-widget__last">
				<?php echo esc_html__( 'Last success:', 'forms-to-sheets-webhook' ); ?>
				<?php echo esc_html( $last ); ?>
			</p>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
