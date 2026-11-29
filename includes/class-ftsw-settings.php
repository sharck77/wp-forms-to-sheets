<?php
/**
 * Settings API wrapper.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Settings
 */
class FTSW_Settings {

	/**
	 * Singleton.
	 *
	 * @var FTSW_Settings|null
	 */
	private static $instance = null;

	/**
	 * Get singleton.
	 *
	 * @return FTSW_Settings
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'webhook_url'     => '',
			'shared_secret'   => '',
			'enabled_sources' => array( 'contact-form-7', 'wpforms', 'fluent-forms', 'gravity-forms' ),
			'field_maps'      => array(),
			'timeout'         => 15,
			'max_attempts'    => 5,
			'retry_enabled'   => 1,
			'retention_days'  => 30,
			'store_payloads'  => 1,
		);
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_init', array( $this, 'register' ) );
	}

	/**
	 * Register the setting with the Settings API.
	 */
	public function register() {
		register_setting(
			'ftsw_settings_group',
			FTSW_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize and validate submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public function sanitize( $input ) {
		$defaults = self::defaults();
		$current  = self::get_all();
		$input    = is_array( $input ) ? $input : array();
		$output   = $defaults;

		$output['webhook_url'] = isset( $input['webhook_url'] ) ? esc_url_raw( trim( (string) $input['webhook_url'] ) ) : '';
		if ( $output['webhook_url'] && ! self::is_allowed_webhook_url( $output['webhook_url'] ) ) {
			add_settings_error(
				FTSW_OPTION_KEY,
				'ftsw_webhook_https',
				__( 'The webhook URL must use HTTPS (http://localhost and http://127.0.0.1 are allowed for local testing).', 'forms-to-sheets-webhook' )
			);
			$output['webhook_url'] = $current['webhook_url'];
		}

		$secret_in = isset( $input['shared_secret'] ) ? (string) $input['shared_secret'] : '';
		if ( '' === $secret_in || self::is_secret_placeholder( $secret_in ) ) {
			$output['shared_secret'] = $current['shared_secret'];
		} else {
			$output['shared_secret'] = sanitize_text_field( $secret_in );
		}

		$allowed_sources         = array( 'contact-form-7', 'wpforms', 'fluent-forms', 'gravity-forms' );
		$sources                 = isset( $input['enabled_sources'] ) && is_array( $input['enabled_sources'] ) ? $input['enabled_sources'] : array();
		$output['enabled_sources'] = array_values( array_intersect( $allowed_sources, array_map( 'sanitize_key', $sources ) ) );

		$output['field_maps'] = $this->sanitize_field_maps( isset( $input['field_maps_json'] ) ? $input['field_maps_json'] : wp_json_encode( $current['field_maps'] ) );

		$timeout            = isset( $input['timeout'] ) ? absint( $input['timeout'] ) : $defaults['timeout'];
		$output['timeout']  = min( 60, max( 3, $timeout ) );

		$attempts               = isset( $input['max_attempts'] ) ? absint( $input['max_attempts'] ) : $defaults['max_attempts'];
		$output['max_attempts'] = min( 20, max( 1, $attempts ) );

		$output['retry_enabled']  = empty( $input['retry_enabled'] ) ? 0 : 1;
		$days                     = isset( $input['retention_days'] ) ? absint( $input['retention_days'] ) : $defaults['retention_days'];
		$output['retention_days'] = min( 365, max( 0, $days ) );
		$output['store_payloads'] = empty( $input['store_payloads'] ) ? 0 : 1;

		return $output;
	}

	/**
	 * Sanitize the field-mapping JSON textarea.
	 *
	 * @param string $json Raw JSON.
	 * @return array
	 */
	private function sanitize_field_maps( $json ) {
		$json = is_string( $json ) ? trim( $json ) : '';
		if ( '' === $json ) {
			return array();
		}

		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			add_settings_error(
				FTSW_OPTION_KEY,
				'ftsw_maps_json',
				__( 'Field mapping JSON is invalid. The previous mapping was kept.', 'forms-to-sheets-webhook' )
			);
			return self::get( 'field_maps', array() );
		}

		$clean = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$source  = isset( $row['source'] ) ? sanitize_key( $row['source'] ) : '';
			$form_id = isset( $row['form_id'] ) ? sanitize_text_field( (string) $row['form_id'] ) : '';
			$map     = isset( $row['map'] ) && is_array( $row['map'] ) ? $row['map'] : array();
			if ( '' === $source || '' === $form_id || array() === $map ) {
				continue;
			}
			$safe_map = array();
			foreach ( $map as $from => $to ) {
				$from = sanitize_text_field( (string) $from );
				$to   = sanitize_text_field( (string) $to );
				if ( '' !== $from && '' !== $to ) {
					$safe_map[ $from ] = $to;
				}
			}
			if ( array() !== $safe_map ) {
				$clean[] = array(
					'source'  => $source,
					'form_id' => $form_id,
					'map'     => $safe_map,
				);
			}
		}

		return $clean;
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_all() {
		$stored = get_option( FTSW_OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * Whether a source is enabled in settings.
	 *
	 * @param string $source Source slug.
	 * @return bool
	 */
	public static function source_enabled( $source ) {
		$enabled = self::get( 'enabled_sources', array() );
		return in_array( $source, (array) $enabled, true );
	}

	/**
	 * Field map for a source/form, or empty array for pass-through.
	 *
	 * @param string $source  Source slug.
	 * @param string $form_id Form ID.
	 * @return array
	 */
	public static function map_for( $source, $form_id ) {
		foreach ( (array) self::get( 'field_maps', array() ) as $row ) {
			if ( isset( $row['source'], $row['form_id'] ) && $row['source'] === $source && (string) $row['form_id'] === (string) $form_id ) {
				return isset( $row['map'] ) && is_array( $row['map'] ) ? $row['map'] : array();
			}
		}
		return array();
	}

	/**
	 * Whether the connection is ready to send.
	 *
	 * @return bool
	 */

	/**
	 * HTTPS everywhere, except loopback HTTP for local development.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_allowed_webhook_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		$scheme = strtolower( $parts['scheme'] );
		$host   = strtolower( $parts['host'] );
		if ( 'https' === $scheme ) {
			return true;
		}
		if ( 'http' === $scheme && in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
			return true;
		}
		return false;
	}

	public static function is_configured() {
		$url    = self::get( 'webhook_url', '' );
		$secret = self::get( 'shared_secret', '' );
		return (bool) $url && (bool) $secret;
	}

	/**
	 * Placeholder used in the secret input so we never echo the real value.
	 *
	 * @return string
	 */
	public static function secret_placeholder() {
		return '********';
	}

	/**
	 * Is this the placeholder, not a new secret.
	 *
	 * @param string $value Input.
	 * @return bool
	 */
	public static function is_secret_placeholder( $value ) {
		return self::secret_placeholder() === $value;
	}
}
