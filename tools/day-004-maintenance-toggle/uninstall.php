<?php
/**
 * Uninstall cleanup for WPDT 004 – Maintenance Toggle.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpdt004_maintenance_on' );
delete_option( 'wpdt004_message' );
delete_option( 'wpdt004_allowed_roles' );
