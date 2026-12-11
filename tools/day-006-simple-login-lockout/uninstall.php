<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 * Lockout counters are transients and expire on their own.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpdt006_settings' );

global $wpdb;
$mutex_prefix = $wpdb->esc_like( 'wpdt006_mutex_' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $mutex_prefix ) );
