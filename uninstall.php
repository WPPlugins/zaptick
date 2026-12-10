<?php
/**
 * Removes everything Zaptick stored when the plugin is deleted from the Plugins screen.
 *
 * @package Zaptick
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'zaptick_connections' );
delete_option( 'zaptick_settings' );
delete_option( 'zaptick_account' );
delete_option( 'zaptick_db_version' );
delete_transient( 'zaptick_all_forms_cache' );
wp_unschedule_hook( 'zaptick_async_send' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.NoCaching -- removing the plugin's own table on uninstall.
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'zaptick_logs' ) );
