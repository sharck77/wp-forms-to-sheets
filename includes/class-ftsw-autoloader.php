<?php
/**
 * PSR-0-ish autoloader for FTSW_* classes.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class FTSW_Autoloader
 */
class FTSW_Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a class file if it belongs to this plugin.
	 *
	 * @param string $class Class name.
	 */
	public static function load( $class ) {
		if ( 0 !== strpos( $class, 'FTSW_' ) ) {
			return;
		}

		$slug = 'class-' . str_replace( '_', '-', strtolower( $class ) ) . '.php';
		$paths = array(
			FTSW_DIR . 'includes/' . $slug,
			FTSW_DIR . 'includes/admin/' . $slug,
			FTSW_DIR . 'includes/integrations/' . $slug,
		);

		foreach ( $paths as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
}
