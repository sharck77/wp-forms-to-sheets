<?php
/**
 * Contact Form 7 integration.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Integration_CF7
 */
class FTSW_Integration_CF7 {

	/**
	 * Hook into CF7. `wpcf7_submit` also fires in demo mode (useful in Playground).
	 */
	public static function hooks() {
		add_action( 'wpcf7_submit', array( __CLASS__, 'on_submit' ), 10, 2 );
	}

	/**
	 * Handle a CF7 submission.
	 *
	 * @param WPCF7_ContactForm $contact_form Form object.
	 * @param array             $result       Result array.
	 */
	public static function on_submit( $contact_form, $result ) {
		if ( ! FTSW_Settings::source_enabled( 'contact-form-7' ) ) {
			return;
		}

		$status = isset( $result['status'] ) ? $result['status'] : '';
		$ok     = array( 'mail_sent', 'mail_failed', 'demo_mode' );
		if ( ! in_array( $status, $ok, true ) ) {
			return;
		}

		if ( ! class_exists( 'WPCF7_Submission' ) ) {
			return;
		}

		$submission = WPCF7_Submission::get_instance();
		if ( ! $submission ) {
			return;
		}

		$posted = $submission->get_posted_data();
		if ( ! is_array( $posted ) ) {
			$posted = array();
		}

		$fields = array();
		foreach ( $posted as $key => $value ) {
			if ( 0 === strpos( (string) $key, '_' ) ) {
				continue;
			}
			$fields[ sanitize_text_field( (string) $key ) ] = FTSW_Integrations::normalize_value( $value );
		}

		$form_id    = method_exists( $contact_form, 'id' ) ? (string) $contact_form->id() : '';
		$form_title = method_exists( $contact_form, 'title' ) ? (string) $contact_form->title() : 'Contact Form 7';

		// CF7 has no durable entry ID unless Flamingo is present, so uniqueness
		// falls back to a hash of the field payload (catches double-clicks).
		FTSW_Dispatcher::ingest( 'contact-form-7', $form_id, $form_title, $fields, '' );
	}
}
