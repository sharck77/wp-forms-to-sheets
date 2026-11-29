<?php
/**
 * HTTP client that POSTs a signed JSON payload to the configured webhook.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Webhook_Client
 */
class FTSW_Webhook_Client {

	/**
	 * POST a JSON body to the webhook URL.
	 *
	 * @param string $body Raw JSON payload.
	 * @return array { ok, code, body, error }
	 */
	public static function post( $body ) {
		$url     = FTSW_Settings::get( 'webhook_url', '' );
		$secret  = FTSW_Settings::get( 'shared_secret', '' );
		$timeout = (int) FTSW_Settings::get( 'timeout', 15 );

		if ( ! $url ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'body'  => '',
				'error' => __( 'Webhook URL is not configured.', 'forms-to-sheets-webhook' ),
			);
		}

		if ( ! $secret ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'body'  => '',
				'error' => __( 'Shared secret is not configured.', 'forms-to-sheets-webhook' ),
			);
		}

		$timestamp = (string) time();
		$signature = FTSW_Crypto::signature( $timestamp, $body, $secret );

		// Apps Script web apps cannot read custom headers, so the same
		// timestamp and signature travel as query arguments as well.
		$separator = false === strpos( $url, '?' ) ? '?' : '&';
		$url       = $url . $separator . 'ts=' . rawurlencode( $timestamp ) . '&sig=' . rawurlencode( $signature );

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 3,
				'sslverify'   => true,
				'headers'     => array(
					'Content-Type'      => 'application/json; charset=utf-8',
					'Accept'            => 'application/json',
					'X-FTSW-Signature'  => $signature,
					'X-FTSW-Timestamp'  => $timestamp,
					'X-FTSW-Plugin'     => 'forms-to-sheets-webhook/' . FTSW_VERSION,
					'User-Agent'        => 'TidyRox-Forms-To-Sheets/' . FTSW_VERSION . '; ' . home_url( '/' ),
				),
				'body'        => $body,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'code'  => 0,
				'body'  => '',
				'error' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$resp_body = (string) wp_remote_retrieve_body( $response );

		if ( $code >= 200 && $code < 300 ) {
			return array(
				'ok'    => true,
				'code'  => $code,
				'body'  => $resp_body,
				'error' => '',
			);
		}

		return array(
			'ok'    => false,
			'code'  => $code,
			'body'  => $resp_body,
			'error' => sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Webhook responded with HTTP %d.', 'forms-to-sheets-webhook' ),
				$code
			),
		);
	}
}
