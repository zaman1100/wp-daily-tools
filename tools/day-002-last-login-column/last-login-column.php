<?php
/**
 * Plugin Name:       Last Login Column
 * Description:       Records each user's last login and adds a sortable Users column.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       wpdt-last-login-column
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! defined( 'WPDT002_META_KEY' ) ) { define( 'WPDT002_META_KEY', 'wpdt002_last_login' ); }

/**
 * Record successful logins reported by WordPress's wp_signon() flow.
 *
 * @param string  $user_login Username.
 * @param WP_User $user       Authenticated user.
 */
function wpdt002_record_login( $user_login, $user ) {
 if ( $user instanceof WP_User ) { update_user_meta( $user->ID, WPDT002_META_KEY, time() ); }
}
add_action( 'wp_login', 'wpdt002_record_login', 10, 2 );

/**
 * Return a valid, past Unix timestamp or zero for missing/invalid metadata.
 *
 * @param int $user_id User ID.
 * @return int
 */
function wpdt002_get_valid_timestamp( $user_id ) {
 $value = get_user_meta( $user_id, WPDT002_META_KEY, true );
 if ( ! is_scalar( $value ) || ! preg_match( '/^[0-9]+$/', (string) $value ) ) { return 0; }
 $timestamp = (int) $value;
 return ( $timestamp > 0 && $timestamp <= time() ) ? $timestamp : 0;
}

function wpdt002_add_column( $columns ) {
 $columns['wpdt002_last_login'] = __( 'Last Login', 'wpdt-last-login-column' );
 return $columns;
}
add_filter( 'manage_users_columns', 'wpdt002_add_column' );

function wpdt002_render_column( $output, $column_name, $user_id ) {
 if ( 'wpdt002_last_login' !== $column_name ) { return $output; }
 $timestamp = wpdt002_get_valid_timestamp( $user_id );
 if ( ! $timestamp ) {
  return '<span aria-hidden="true">&mdash;</span><span class="screen-reader-text">' . esc_html__( 'No login recorded', 'wpdt-last-login-column' ) . '</span>';
 }
 $exact_date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
 $relative_time = sprintf( __( '%s ago', 'wpdt-last-login-column' ), human_time_diff( $timestamp, time() ) );
 return sprintf(
  '<time datetime="%s" title="%s">%s</time><span class="screen-reader-text"> (%s: %s)</span>',
  esc_attr( gmdate( DATE_ATOM, $timestamp ) ),
  esc_attr( $exact_date ),
  esc_html( $relative_time ),
  esc_html__( 'Exact date', 'wpdt-last-login-column' ),
  esc_html( $exact_date )
 );
}
add_filter( 'manage_users_custom_column', 'wpdt002_render_column', 10, 3 );

function wpdt002_sortable_column( $columns ) {
 $columns['wpdt002_last_login'] = 'wpdt002_last_login';
 return $columns;
}
add_filter( 'manage_users_sortable_columns', 'wpdt002_sortable_column' );

function wpdt002_sort_query( $query ) {
 if ( ! is_admin() || 'wpdt002_last_login' !== $query->get( 'orderby' ) ) { return; }
 $sort_clause = array(
  'relation' => 'OR',
  'wpdt002_login_time' => array( 'key' => WPDT002_META_KEY, 'compare' => 'EXISTS', 'type' => 'NUMERIC' ),
  'wpdt002_login_missing' => array( 'key' => WPDT002_META_KEY, 'compare' => 'NOT EXISTS' ),
 );
 $existing = $query->get( 'meta_query' );
 $meta_query = array( 'relation' => 'AND' );
 if ( is_array( $existing ) && $existing ) { $meta_query[] = $existing; }
 $meta_query[] = $sort_clause;
 $query->set( 'meta_query', $meta_query );
 $query->set( 'orderby', 'wpdt002_login_time' );
}
add_action( 'pre_get_users', 'wpdt002_sort_query' );

function wpdt002_register_settings() {
 register_setting( 'wpdt002_settings', 'wpdt002_delete_data_on_uninstall', array(
  'type' => 'boolean', 'sanitize_callback' => 'wpdt002_sanitize_checkbox', 'default' => false,
 ) );
 add_settings_section( 'wpdt002_data', __( 'Data', 'wpdt-last-login-column' ), '__return_false', 'wpdt002-settings' );
 add_settings_field( 'wpdt002_delete_data_on_uninstall', __( 'Uninstall cleanup', 'wpdt-last-login-column' ), 'wpdt002_render_uninstall_field', 'wpdt002-settings', 'wpdt002_data' );
}
add_action( 'admin_init', 'wpdt002_register_settings' );

function wpdt002_sanitize_checkbox( $value ) { return in_array( $value, array( 1, '1', true ), true ); }
function wpdt002_render_uninstall_field() {
 $checked = (bool) get_option( 'wpdt002_delete_data_on_uninstall', false );
 echo '<input type="hidden" name="wpdt002_delete_data_on_uninstall" value="0" />';
 echo '<label><input type="checkbox" name="wpdt002_delete_data_on_uninstall" value="1" ' . checked( $checked, true, false ) . ' /> ';
 esc_html_e( 'Delete saved timestamps when uninstalling this plugin', 'wpdt-last-login-column' );
 echo '</label><p class="description">';
 esc_html_e( 'If unchecked, timestamps remain in user meta after uninstall.', 'wpdt-last-login-column' );
 echo '</p>';
}
function wpdt002_add_settings_page() {
 add_options_page( __( 'Last Login Column', 'wpdt-last-login-column' ), __( 'Last Login Column', 'wpdt-last-login-column' ), 'manage_options', 'wpdt002-settings', 'wpdt002_render_settings_page' );
}
add_action( 'admin_menu', 'wpdt002_add_settings_page' );
function wpdt002_render_settings_page() {
 if ( ! current_user_can( 'manage_options' ) ) { return; }
 echo '<div class="wrap"><h1>' . esc_html__( 'Last Login Column', 'wpdt-last-login-column' ) . '</h1><form action="options.php" method="post">';
 settings_fields( 'wpdt002_settings' );
 do_settings_sections( 'wpdt002-settings' );
 submit_button();
 echo '</form></div>';
}
function wpdt002_plugin_action_links( $links ) {
 $links[] = '<a href="' . esc_url( admin_url( 'options-general.php?page=wpdt002-settings' ) ) . '">' . esc_html__( 'Settings', 'wpdt-last-login-column' ) . '</a>';
 return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wpdt002_plugin_action_links' );

function wpdt002_register_exporter( $exporters ) {
 $exporters['wpdt002-last-login'] = array( 'exporter_friendly_name' => __( 'Last Login Column', 'wpdt-last-login-column' ), 'callback' => 'wpdt002_export_personal_data' );
 return $exporters;
}
add_filter( 'wp_privacy_personal_data_exporters', 'wpdt002_register_exporter' );
function wpdt002_export_personal_data( $email_address, $page = 1 ) {
 $data = array();
 $user = get_user_by( 'email', $email_address );
 if ( $user ) {
  $timestamp = wpdt002_get_valid_timestamp( $user->ID );
  if ( $timestamp ) {
   $data[] = array( 'group_id' => 'wpdt002-last-login', 'group_label' => __( 'Last Login', 'wpdt-last-login-column' ), 'item_id' => 'wpdt002-last-login-' . $user->ID, 'data' => array(
    array( 'name' => __( 'Last login', 'wpdt-last-login-column' ), 'value' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) ),
   ) );
  }
 }
 return array( 'data' => $data, 'done' => true );
}
function wpdt002_register_eraser( $erasers ) {
 $erasers['wpdt002-last-login'] = array( 'eraser_friendly_name' => __( 'Last Login Column', 'wpdt-last-login-column' ), 'callback' => 'wpdt002_erase_personal_data' );
 return $erasers;
}
add_filter( 'wp_privacy_personal_data_erasers', 'wpdt002_register_eraser' );
function wpdt002_erase_personal_data( $email_address, $page = 1 ) {
 $user = get_user_by( 'email', $email_address );
 $removed = false;
 if ( $user && metadata_exists( 'user', $user->ID, WPDT002_META_KEY ) ) { $removed = delete_user_meta( $user->ID, WPDT002_META_KEY ); }
 return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

function wpdt002_uninstall() {
 if ( get_option( 'wpdt002_delete_data_on_uninstall', false ) ) {
  delete_metadata( 'user', 0, WPDT002_META_KEY, '', true );
 }
 delete_option( 'wpdt002_delete_data_on_uninstall' );
}
register_uninstall_hook( __FILE__, 'wpdt002_uninstall' );
