<?php
/**
 * Auto-discovered by WordPress when block.json points at file:./index.js.
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-element',
		'wp-block-editor',
		'wp-components',
		'wp-server-side-render',
		'wp-i18n',
	),
	'version'      => defined( 'FTSW_VERSION' ) ? FTSW_VERSION : '1.0.0',
);
