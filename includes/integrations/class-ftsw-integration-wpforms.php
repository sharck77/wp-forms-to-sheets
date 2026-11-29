<?php
/**
 * WPForms integration.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Integration_WPForms
 */
class FTSW_Integration_WPForms {

	/**
	 * Hook into WPForms.
	 */
	public static function hooks() {
		add_action( 'wpforms_process_complete', array( __CLASS__, 'on_complete' ), 10, 4 );
	}

	/**
	 * Handle a WPForms submission.
	 *
	 * @param array $fields    Field values.
	 * @param array $entry     Entry payload.
	 * @param array $form_data Form data.
	 * @param int   $entry_id  Entry ID.
	 */
	public static function on_complete( $fields, $entry, $form_data, $entry_id ) {
		if ( ! FTSW_Settings::source_enabled( 'wpforms' ) ) {
			return;
		}

		$normalized = array();
		if ( is_array( $fields ) ) {
			foreach ( $fields as $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$name = '';
				if ( ! empty( $field['name'] ) ) {
					$name = (string) $field['name'];
				} elseif ( isset( $field['id'] ) ) {
					$name = 'field_' . $field['id'];
				}
				if ( '' === $name ) {
					continue;
				}
				$value = isset( $field['value'] ) ? $field['value'] : '';
				$normalized[ $name ] = FTSW_Integrations::normalize_value( $value );
				if ( isset( $field['id'] ) ) {
					$normalized[ 'id:' . $field['id'] ] = FTSW_Integrations::normalize_value( $value );
				}
			}
		}

		$form_id    = isset( $form_data['id'] ) ? (string) $form_data['id'] : '';
		$form_title = isset( $form_data['settings']['form_title'] ) ? (string) $form_data['settings']['form_title'] : 'WPForms';

		FTSW_Dispatcher::ingest( 'wpforms', $form_id, $form_title, $normalized, (string) $entry_id );
	}
}
