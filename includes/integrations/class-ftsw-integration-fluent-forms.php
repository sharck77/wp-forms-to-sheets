<?php
/**
 * Fluent Forms integration.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Integration_Fluent_Forms
 */
class FTSW_Integration_Fluent_Forms {

	/**
	 * Hook into Fluent Forms (current and legacy action names).
	 */
	public static function hooks() {
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'on_inserted' ), 10, 3 );
		add_action( 'fluentform_submission_inserted', array( __CLASS__, 'on_inserted' ), 10, 3 );
	}

	/**
	 * Handle a Fluent Forms submission.
	 *
	 * @param int   $entry_id  Entry ID.
	 * @param array $form_data Submitted data.
	 * @param mixed $form      Form object or array.
	 */
	public static function on_inserted( $entry_id, $form_data, $form ) {
		if ( ! FTSW_Settings::source_enabled( 'fluent-forms' ) ) {
			return;
		}

		$fields = array();
		if ( is_array( $form_data ) ) {
			foreach ( $form_data as $key => $value ) {
				if ( 0 === strpos( (string) $key, '_' ) || 'fluent_form' === $key ) {
					continue;
				}
				$fields[ sanitize_text_field( (string) $key ) ] = FTSW_Integrations::normalize_value( $value );
			}
		}

		$form_id    = '';
		$form_title = 'Fluent Forms';
		if ( is_object( $form ) ) {
			if ( isset( $form->id ) ) {
				$form_id = (string) $form->id;
			}
			if ( isset( $form->title ) ) {
				$form_title = (string) $form->title;
			}
		} elseif ( is_array( $form ) ) {
			if ( isset( $form['id'] ) ) {
				$form_id = (string) $form['id'];
			}
			if ( isset( $form['title'] ) ) {
				$form_title = (string) $form['title'];
			}
		}

		FTSW_Dispatcher::ingest( 'fluent-forms', $form_id, $form_title, $fields, (string) $entry_id );
	}
}
