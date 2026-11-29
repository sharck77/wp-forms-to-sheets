<?php
/**
 * Pure helpers for hashing, signatures, and retry backoff.
 *
 * This file has no WordPress dependency so it can be unit-tested with `php`.
 *
 * @package Forms_To_Sheets_Webhook
 */

if ( ! class_exists( 'FTSW_Crypto' ) ) {
	/**
	 * Class FTSW_Crypto
	 */
	class FTSW_Crypto {

		/**
		 * Canonical JSON (sorted keys, unescaped unicode/slashes) for stable hashes.
		 *
		 * @param mixed $data Data to encode.
		 * @return string
		 */
		public static function canonical_json( $data ) {
			$normalized = self::ksort_recursive( $data );
			return wp_json_encode_compat( $normalized );
		}

		/**
		 * Recursively sort array keys.
		 *
		 * @param mixed $data Input.
		 * @return mixed
		 */
		public static function ksort_recursive( $data ) {
			if ( ! is_array( $data ) ) {
				return $data;
			}

			$is_list = self::is_list( $data );
			foreach ( $data as $key => $value ) {
				$data[ $key ] = self::ksort_recursive( $value );
			}
			if ( ! $is_list ) {
				ksort( $data );
			}
			return $data;
		}

		/**
		 * Whether an array is a list (0..n consecutive keys).
		 *
		 * @param array $data Array.
		 * @return bool
		 */
		public static function is_list( array $data ) {
			if ( function_exists( 'array_is_list' ) ) {
				return array_is_list( $data );
			}
			$i = 0;
			foreach ( $data as $key => $_ ) {
				if ( $key !== $i ) {
					return false;
				}
				++$i;
			}
			return true;
		}

		/**
		 * Build a SHA-256 submission hash.
		 *
		 * When a form plugin provides an entry/submission ID, that ID is the
		 * uniqueness key (plus source and form ID). Otherwise the canonical
		 * field payload is hashed, which treats an identical double-submit as
		 * a duplicate.
		 *
		 * @param string $source   Integration slug.
		 * @param string $form_id  Form identifier.
		 * @param array  $fields   Normalized fields.
		 * @param string $entry_id Optional unique entry ID.
		 * @return string 64-char hex digest.
		 */
		public static function submission_hash( $source, $form_id, array $fields, $entry_id = '' ) {
			$source   = (string) $source;
			$form_id  = (string) $form_id;
			$entry_id = (string) $entry_id;

			if ( '' !== $entry_id ) {
				$basis = $source . "\n" . $form_id . "\nentry:" . $entry_id;
			} else {
				$basis = $source . "\n" . $form_id . "\nfields:" . self::canonical_json( $fields );
			}

			return hash( 'sha256', $basis );
		}

		/**
		 * HMAC-SHA256 signature for a timestamped body.
		 *
		 * Signed payload is "{timestamp}.{raw_body}", same scheme as many
		 * webhook providers. The header value is "sha256={hex}".
		 *
		 * @param string $timestamp Unix timestamp as string.
		 * @param string $body      Raw JSON body.
		 * @param string $secret    Shared secret.
		 * @return string
		 */
		public static function signature( $timestamp, $body, $secret ) {
			$digest = hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
			return 'sha256=' . $digest;
		}

		/**
		 * Timing-safe signature comparison.
		 *
		 * @param string $provided Header value.
		 * @param string $expected Computed value.
		 * @return bool
		 */
		public static function signature_equals( $provided, $expected ) {
			if ( ! is_string( $provided ) || ! is_string( $expected ) ) {
				return false;
			}
			if ( function_exists( 'hash_equals' ) ) {
				return hash_equals( $expected, $provided );
			}
			return $provided === $expected;
		}

		/**
		 * Exponential backoff in seconds: 5min, 15min, 45min, 2h15, … capped at 24h.
		 *
		 * @param int $attempts Attempts already made (1-based after a failure).
		 * @return int
		 */
		public static function backoff_seconds( $attempts ) {
			$attempts = max( 1, (int) $attempts );
			$seconds  = 300 * ( 3 ** ( $attempts - 1 ) );
			return (int) min( $seconds, DAY_IN_SECONDS_COMPAT );
		}
	}
}

if ( ! function_exists( 'wp_json_encode_compat' ) ) {
	/**
	 * JSON encode with stable flags. Uses wp_json_encode when available.
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	function wp_json_encode_compat( $data ) {
		$flags = 0;
		if ( defined( 'JSON_UNESCAPED_SLASHES' ) ) {
			$flags |= JSON_UNESCAPED_SLASHES;
		}
		if ( defined( 'JSON_UNESCAPED_UNICODE' ) ) {
			$flags |= JSON_UNESCAPED_UNICODE;
		}
		if ( function_exists( 'wp_json_encode' ) ) {
			$encoded = wp_json_encode( $data, $flags );
			return false === $encoded ? '{}' : $encoded;
		}
		$encoded = json_encode( $data, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return false === $encoded ? '{}' : $encoded;
	}
}

if ( ! defined( 'DAY_IN_SECONDS_COMPAT' ) ) {
	if ( defined( 'DAY_IN_SECONDS' ) ) {
		define( 'DAY_IN_SECONDS_COMPAT', DAY_IN_SECONDS );
	} else {
		define( 'DAY_IN_SECONDS_COMPAT', 86400 );
	}
}
