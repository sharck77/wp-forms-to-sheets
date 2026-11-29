<?php
/**
 * Uninstall cleanup for TidyRox Forms to Sheets.
 *
 * Removes the log table, settings, and scheduled events. Nothing is left behind
 * in the WordPress database after a proper uninstall (deleting the plugin from
 * the Plugins screen, not just deactivating it).
 *
 * @package Forms_To_Sheets_Webhook
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$table = $wpdb->prefix . 'ftsw_logs';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

delete_option( 'ftsw_settings' );
delete_option( 'ftsw_db_version' );

$timestamp = wp_next_scheduled( 'ftsw_process_queue' );
if ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'ftsw_process_queue' );
}

$cleanup = wp_next_scheduled( 'ftsw_cleanup_logs' );
if ( $cleanup ) {
	wp_unschedule_event( $cleanup, 'ftsw_cleanup_logs' );
}

wp_clear_scheduled_hook( 'ftsw_process_queue' );
wp_clear_scheduled_hook( 'ftsw_cleanup_logs' );
