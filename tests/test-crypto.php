<?php
/**
 * Unit tests for FTSW_Crypto (no WordPress required).
 *
 * Run: php tests/test-crypto.php
 *
 * @package Forms_To_Sheets_Webhook
 */

$root = dirname( __DIR__ );
require_once $root . '/includes/class-ftsw-crypto.php';

$failed = 0;
$passed = 0;

/**
 * Assert helper.
 *
 * @param bool   $ok      Condition.
 * @param string $message Message.
 */
function ftsw_assert( $ok, $message ) {
	global $failed, $passed;
	if ( $ok ) {
		++$passed;
		echo "ok  - {$message}\n";
		return;
	}
	++$failed;
	echo "FAIL - {$message}\n";
}

// Canonical JSON is stable regardless of key insertion order.
$a = FTSW_Crypto::canonical_json( array( 'b' => 1, 'a' => 2 ) );
$b = FTSW_Crypto::canonical_json( array( 'a' => 2, 'b' => 1 ) );
ftsw_assert( $a === $b, 'canonical_json sorts object keys' );
ftsw_assert( false !== strpos( $a, '"a"' ), 'canonical_json contains keys' );

// Nested objects are sorted too.
$nested_a = FTSW_Crypto::canonical_json( array( 'z' => array( 'b' => 1, 'a' => 2 ) ) );
$nested_b = FTSW_Crypto::canonical_json( array( 'z' => array( 'a' => 2, 'b' => 1 ) ) );
ftsw_assert( $nested_a === $nested_b, 'canonical_json sorts nested keys' );

// List order is preserved.
$list_a = FTSW_Crypto::canonical_json( array( 'tags' => array( 'b', 'a' ) ) );
$list_b = FTSW_Crypto::canonical_json( array( 'tags' => array( 'a', 'b' ) ) );
ftsw_assert( $list_a !== $list_b, 'canonical_json preserves list order' );

// Hash is 64 hex chars and stable.
$hash1 = FTSW_Crypto::submission_hash( 'contact-form-7', '5', array( 'your-email' => 'a@b.c', 'your-name' => 'Ada' ), '' );
$hash2 = FTSW_Crypto::submission_hash( 'contact-form-7', '5', array( 'your-name' => 'Ada', 'your-email' => 'a@b.c' ), '' );
ftsw_assert( 64 === strlen( $hash1 ) && ctype_xdigit( $hash1 ), 'submission_hash is sha256 hex' );
ftsw_assert( $hash1 === $hash2, 'submission_hash ignores field key order' );

$hash3 = FTSW_Crypto::submission_hash( 'contact-form-7', '5', array( 'your-email' => 'other@b.c', 'your-name' => 'Ada' ), '' );
ftsw_assert( $hash1 !== $hash3, 'submission_hash changes when fields change' );

// Entry ID short-circuits field hashing.
$e1 = FTSW_Crypto::submission_hash( 'wpforms', '9', array( 'x' => '1' ), '42' );
$e2 = FTSW_Crypto::submission_hash( 'wpforms', '9', array( 'x' => '2' ), '42' );
$e3 = FTSW_Crypto::submission_hash( 'wpforms', '9', array( 'x' => '1' ), '43' );
ftsw_assert( $e1 === $e2, 'entry ID hash ignores field changes' );
ftsw_assert( $e1 !== $e3, 'entry ID hash changes with the entry ID' );

// Signature format and verification.
$body      = '{"hello":"world"}';
$ts        = '1700000000';
$secret    = 'test-secret-value';
$sig       = FTSW_Crypto::signature( $ts, $body, $secret );
ftsw_assert( 0 === strpos( $sig, 'sha256=' ), 'signature has sha256= prefix' );
ftsw_assert( 71 === strlen( $sig ), 'signature length is sha256= + 64 hex' );
ftsw_assert( FTSW_Crypto::signature_equals( $sig, $sig ), 'signature_equals accepts a match' );
ftsw_assert( ! FTSW_Crypto::signature_equals( $sig, 'sha256=' . str_repeat( '0', 64 ) ), 'signature_equals rejects a mismatch' );
ftsw_assert( FTSW_Crypto::signature( $ts, $body, $secret ) === $sig, 'signature is deterministic' );
ftsw_assert( FTSW_Crypto::signature( $ts, $body, 'other' ) !== $sig, 'signature changes with the secret' );

// Known vector: HMAC_SHA256("1700000000.{\"hello\":\"world\"}", "test-secret-value")
$expected = 'sha256=' . hash_hmac( 'sha256', $ts . '.' . $body, $secret );
ftsw_assert( $sig === $expected, 'signature matches PHP hash_hmac vector' );

// Backoff: 5m, 15m, 45m, then cap at 24h.
ftsw_assert( 300 === FTSW_Crypto::backoff_seconds( 1 ), 'backoff attempt 1 is 5 minutes' );
ftsw_assert( 900 === FTSW_Crypto::backoff_seconds( 2 ), 'backoff attempt 2 is 15 minutes' );
ftsw_assert( 2700 === FTSW_Crypto::backoff_seconds( 3 ), 'backoff attempt 3 is 45 minutes' );
ftsw_assert( 86400 === FTSW_Crypto::backoff_seconds( 8 ), 'backoff is capped at 24 hours' );
ftsw_assert( 300 === FTSW_Crypto::backoff_seconds( 0 ), 'backoff treats 0 as 1' );

echo "\n{$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
