<?php
/**
 * Gravity Forms integration.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Integration_Gravity_Forms
 */
class FTSW_Integration_Gravity_Forms {

	/**
	 * Hook into Gravity Forms.
	 */
	public static function hooks() {
		add_action( 'gform_after_submission', array( __CLASS__, 'on_after' ), 10, 2 );
	}

	/**
	 * Handle a Gravity Forms submission.
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public static function on_after( $entry, $form ) {
		if ( ! FTSW_Settings::source_enabled( 'gravity-forms' ) ) {
			return;
		}

		$fields = array();
		if ( isset( $form['fields'] ) && is_array( $form['fields'] ) ) {
			foreach ( $form['fields'] as $field ) {
				$id    = is_object( $field ) ? $field->id : ( isset( $field['id'] ) ? $field['id'] : null );
				$label = is_object( $field ) ? $field->label : ( isset( $field['label'] ) ? $field['label'] : '' );
				$type  = is_object( $field ) ? $field->type : ( isset( $field['type'] ) ? $field['type'] : '' );
				if ( null === $id ) {
					continue;
				}
				if ( in_array( $type, array( 'page', 'section', 'html', 'captcha', 'honeypot' ), true ) ) {
					continue;
				}
				$key = $label ? $label : ( 'field_' . $id );
				$val = isset( $entry[ (string) $id ] ) ? $entry[ (string) $id ] : '';
				$fields[ $key ]          = FTSW_Integrations::normalize_value( $val );
				$fields[ 'id:' . $id ] = FTSW_Integrations::normalize_value( $val );
			}
		} elseif ( is_array( $entry ) ) {
			foreach ( $entry as $key => $value ) {
				if ( is_numeric( $key ) ) {
					$fields[ 'id:' . $key ] = FTSW_Integrations::normalize_value( $value );
				}
			}
		}

		$form_id    = isset( $form['id'] ) ? (string) $form['id'] : '';
		$form_title = isset( $form['title'] ) ? (string) $form['title'] : 'Gravity Forms';
		$entry_id   = isset( $entry['id'] ) ? (string) $entry['id'] : '';

		FTSW_Dispatcher::ingest( 'gravity-forms', $form_id, $form_title, $fields, $entry_id );
	}
}
