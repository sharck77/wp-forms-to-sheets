<?php
/**
 * Accepts a normalized submission, dedupes it, and hands it to the webhook client.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Dispatcher
 */
class FTSW_Dispatcher {

	/**
	 * Ingest a submission from a form integration.
	 *
	 * @param string $source   Integration slug.
	 * @param string $form_id  Form identifier.
	 * @param string $form_title Form title.
	 * @param array  $fields   Associative field values.
	 * @param string $entry_id Optional unique entry ID.
	 * @return array Result.
	 */
	public static function ingest( $source, $form_id, $form_title, array $fields, $entry_id = '' ) {
		$fields = self::apply_map( $source, $form_id, $fields );
		$fields = apply_filters( 'ftsw_submission_fields', $fields, $source, $form_id, $entry_id );

		$hash = FTSW_Crypto::submission_hash( $source, $form_id, $fields, $entry_id );

		$payload = array(
			'plugin'       => 'forms-to-sheets-webhook',
			'version'      => FTSW_VERSION,
			'source'       => $source,
			'form_id'      => (string) $form_id,
			'form_title'   => (string) $form_title,
			'entry_id'     => (string) $entry_id,
			'submitted_at' => gmdate( 'c' ),
			'site'         => array(
				'name' => get_bloginfo( 'name' ),
				'url'  => home_url( '/' ),
			),
			'fields'       => $fields,
			'hash'         => $hash,
		);

		$payload = apply_filters( 'ftsw_submission_payload', $payload, $source, $form_id );

		$store = (int) FTSW_Settings::get( 'store_payloads', 1 );
		$encoded = wp_json_encode( $payload );

		$inserted = FTSW_Logger::insert(
			array(
				'source'          => $source,
				'form_id'         => (string) $form_id,
				'form_title'      => (string) $form_title,
				'submission_hash' => $hash,
				'payload'         => $store ? $encoded : null,
				'status'          => 'pending',
				'attempts'        => 0,
				'next_retry_at'   => current_time( 'mysql', true ),
			)
		);

		if ( empty( $inserted['id'] ) ) {
			return array(
				'ok'     => false,
				'reason' => 'log_insert_failed',
				'error'  => isset( $inserted['error'] ) ? $inserted['error'] : '',
			);
		}

		if ( ! empty( $inserted['duplicate'] ) ) {
			$row = $inserted['row'];
			// A successful (or pending-in-flight) copy is a true duplicate.
			if ( in_array( $row['status'], array( 'success', 'pending', 'skipped_duplicate' ), true ) ) {
				FTSW_Logger::update(
					$inserted['id'],
					array(
						'status'     => 'success' === $row['status'] ? 'success' : $row['status'],
						'last_error' => 'success' === $row['status'] ? $row['last_error'] : $row['last_error'],
					)
				);
				return array(
					'ok'        => true,
					'duplicate' => true,
					'id'        => (int) $inserted['id'],
					'status'    => $row['status'],
				);
			}
			// A previous failure can be retried immediately.
			return self::send_row( $row );
		}

		return self::send_row( $inserted['row'] );
	}

	/**
	 * Apply a per-form field map when one exists; otherwise pass fields through.
	 *
	 * @param string $source  Source.
	 * @param string $form_id Form ID.
	 * @param array  $fields  Fields.
	 * @return array
	 */
	public static function apply_map( $source, $form_id, array $fields ) {
		$map = FTSW_Settings::map_for( $source, $form_id );
		if ( ! $map ) {
			return $fields;
		}

		$out = array();
		foreach ( $map as $from => $to ) {
			if ( array_key_exists( $from, $fields ) ) {
				$out[ $to ] = $fields[ $from ];
			}
		}
		return $out;
	}

	/**
	 * Send (or re-send) one log row.
	 *
	 * @param array $row Log row.
	 * @return array
	 */
	public static function send_row( array $row ) {
		if ( empty( $row['payload'] ) ) {
			FTSW_Logger::update(
				$row['id'],
				array(
					'status'     => 'failed',
					'last_error' => __( 'No stored payload to send. Enable “Store payloads” and retry a new submission.', 'forms-to-sheets-webhook' ),
					'attempts'   => (int) $row['attempts'] + 1,
				)
			);
			return array(
				'ok'     => false,
				'reason' => 'missing_payload',
				'id'     => (int) $row['id'],
			);
		}

		$result   = FTSW_Webhook_Client::post( $row['payload'] );
		$attempts = (int) $row['attempts'] + 1;
		$max      = isset( $row['max_attempts'] ) ? (int) $row['max_attempts'] : (int) FTSW_Settings::get( 'max_attempts', 5 );

		if ( ! empty( $result['ok'] ) ) {
			FTSW_Logger::update(
				$row['id'],
				array(
					'status'        => 'success',
					'attempts'      => $attempts,
					'http_code'     => isset( $result['code'] ) ? (int) $result['code'] : 200,
					'last_error'    => null,
					'response_body' => self::truncate( isset( $result['body'] ) ? $result['body'] : '' ),
					'next_retry_at' => null,
				)
			);
			return array(
				'ok'     => true,
				'id'     => (int) $row['id'],
				'status' => 'success',
				'code'   => isset( $result['code'] ) ? (int) $result['code'] : 200,
			);
		}

		$exhausted = $attempts >= $max;
		$backoff   = FTSW_Crypto::backoff_seconds( $attempts );
		$next      = gmdate( 'Y-m-d H:i:s', time() + $backoff );

		FTSW_Logger::update(
			$row['id'],
			array(
				'status'        => $exhausted ? 'failed' : 'pending',
				'attempts'      => $attempts,
				'http_code'     => isset( $result['code'] ) ? (int) $result['code'] : null,
				'last_error'    => isset( $result['error'] ) ? $result['error'] : __( 'Webhook request failed.', 'forms-to-sheets-webhook' ),
				'response_body' => self::truncate( isset( $result['body'] ) ? $result['body'] : '' ),
				'next_retry_at' => $exhausted ? null : $next,
			)
		);

		return array(
			'ok'       => false,
			'id'       => (int) $row['id'],
			'status'   => $exhausted ? 'failed' : 'pending',
			'error'    => isset( $result['error'] ) ? $result['error'] : '',
			'attempts' => $attempts,
		);
	}

	/**
	 * Truncate stored response bodies.
	 *
	 * @param string $body Body.
	 * @return string
	 */
	private static function truncate( $body ) {
		$body = (string) $body;
		if ( strlen( $body ) > 2000 ) {
			return substr( $body, 0, 2000 ) . '…';
		}
		return $body;
	}
}
