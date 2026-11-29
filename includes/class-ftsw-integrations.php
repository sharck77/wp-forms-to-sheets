<?php
/**
 * Registers form-plugin integrations when those plugins are present.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Integrations
 */
class FTSW_Integrations {

	/**
	 * Singleton.
	 *
	 * @var FTSW_Integrations|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return FTSW_Integrations
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Known sources and how we detect them.
	 *
	 * @return array
	 */
	public static function catalog() {
		return array(
			'contact-form-7' => array(
				'label'     => 'Contact Form 7',
				'hook'      => 'wpcf7_submit',
				'detect'    => static function () {
					return defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' );
				},
			),
			'wpforms'        => array(
				'label'     => 'WPForms',
				'hook'      => 'wpforms_process_complete',
				'detect'    => static function () {
					return defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' );
				},
			),
			'fluent-forms'   => array(
				'label'     => 'Fluent Forms',
				'hook'      => 'fluentform/submission_inserted',
				'detect'    => static function () {
					return defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' );
				},
			),
			'gravity-forms'  => array(
				'label'     => 'Gravity Forms',
				'hook'      => 'gform_after_submission',
				'detect'    => static function () {
					return class_exists( 'GFForms' ) || class_exists( 'GFAPI' );
				},
			),
		);
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		$catalog = self::catalog();

		if ( call_user_func( $catalog['contact-form-7']['detect'] ) ) {
			FTSW_Integration_CF7::hooks();
		}
		if ( call_user_func( $catalog['wpforms']['detect'] ) ) {
			FTSW_Integration_WPForms::hooks();
		}
		if ( call_user_func( $catalog['fluent-forms']['detect'] ) ) {
			FTSW_Integration_Fluent_Forms::hooks();
		}
		if ( call_user_func( $catalog['gravity-forms']['detect'] ) ) {
			FTSW_Integration_Gravity_Forms::hooks();
		}

		/**
		 * Allow custom code to push a submission:
		 * do_action( 'ftsw_ingest', $source, $form_id, $form_title, $fields, $entry_id );
		 */
		add_action( 'ftsw_ingest', array( $this, 'ingest' ), 10, 5 );
	}

	/**
	 * Public ingest hook.
	 *
	 * @param string $source     Source slug.
	 * @param string $form_id    Form ID.
	 * @param string $form_title Title.
	 * @param array  $fields     Fields.
	 * @param string $entry_id   Entry ID.
	 */
	public function ingest( $source, $form_id, $form_title, $fields = array(), $entry_id = '' ) {
		if ( ! FTSW_Settings::source_enabled( $source ) && 'test' !== $source ) {
			// Still allow unknown custom sources through the action, but honour the checkbox for built-ins.
			$built_in = array_keys( self::catalog() );
			if ( in_array( $source, $built_in, true ) ) {
				return;
			}
		}
		FTSW_Dispatcher::ingest( $source, $form_id, $form_title, (array) $fields, (string) $entry_id );
	}

	/**
	 * Flatten mixed field values to scalars / simple lists for JSON.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function normalize_value( $value ) {
		if ( is_array( $value ) ) {
			$is_list = FTSW_Crypto::is_list( $value );
			if ( $is_list ) {
				$flat = array();
				foreach ( $value as $item ) {
					if ( is_scalar( $item ) || null === $item ) {
						$flat[] = $item;
					} else {
						$flat[] = wp_json_encode( $item );
					}
				}
				return $flat;
			}
			return $value;
		}
		if ( is_object( $value ) ) {
			return wp_json_encode( $value );
		}
		return $value;
	}
}
