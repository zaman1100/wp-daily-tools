<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Removes this plugin's data, including tables from the original Day 7 prefix.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpdt007r_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpdt007r_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpdt008_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpdt008_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'wpdt007r_db_version' );
delete_option( 'wpdt008_db_version' );
