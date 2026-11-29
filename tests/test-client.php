<?php
/**
 * Signs and POSTs a payload the same way the plugin does.
 *
 * Usage:
 *   php tests/test-client.php http://127.0.0.1:8787/hook test-secret-value
 *
 * @package Forms_To_Sheets_Webhook
 */

$root = dirname( __DIR__ );
require_once $root . '/includes/class-ftsw-crypto.php';

$url    = isset( $argv[1] ) ? $argv[1] : 'http://127.0.0.1:8787/hook';
$secret = isset( $argv[2] ) ? $argv[2] : 'test-secret-value';

$fields = array(
	'Name'    => 'Demo Visitor',
	'Email'   => 'demo@example.com',
	'Message' => 'Smoke test from tests/test-client.php',
);

$hash = FTSW_Crypto::submission_hash( 'test', 'demo', $fields, 'smoke-1' );

$payload = array(
	'plugin'       => 'forms-to-sheets-webhook',
	'version'      => '1.0.0',
	'source'       => 'test',
	'form_id'      => 'demo',
	'form_title'   => 'Smoke test',
	'entry_id'     => 'smoke-1',
	'submitted_at' => gmdate( 'c' ),
	'site'         => array(
		'name' => 'Local smoke test',
		'url'  => 'http://localhost/',
	),
	'fields'       => $fields,
	'hash'         => $hash,
);

$body      = wp_json_encode_compat( $payload );
$timestamp = (string) time();
$signature = FTSW_Crypto::signature( $timestamp, $body, $secret );
$separator = false === strpos( $url, '?' ) ? '?' : '&';
$target    = $url . $separator . 'ts=' . rawurlencode( $timestamp ) . '&sig=' . rawurlencode( $signature );

$context = stream_context_create(
	array(
		'http' => array(
			'method'        => 'POST',
			'header'        => implode(
				"\r\n",
				array(
					'Content-Type: application/json; charset=utf-8',
					'X-FTSW-Signature: ' . $signature,
					'X-FTSW-Timestamp: ' . $timestamp,
					'X-FTSW-Plugin: forms-to-sheets-webhook/1.0.0',
				)
			),
			'content'       => $body,
			'ignore_errors' => true,
			'timeout'       => 10,
		),
	)
);

$result = file_get_contents( $target, false, $context );
$code   = 0;
if ( isset( $http_response_header[0] ) && preg_match( '/\s(\d{3})\s/', $http_response_header[0], $m ) ) {
	$code = (int) $m[1];
}

echo "POST {$target}\n";
echo "HTTP {$code}\n";
echo $result . "\n";

if ( 200 !== $code ) {
	fwrite( STDERR, "expected HTTP 200\n" );
	exit( 1 );
}

$decoded = json_decode( $result, true );
if ( empty( $decoded['ok'] ) ) {
	fwrite( STDERR, "expected ok=true\n" );
	exit( 1 );
}

exit( 0 );
