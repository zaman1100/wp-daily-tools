<?php
/**
 * Plugin Name:       WPDT 004 – Maintenance Toggle
 * Description:       Toggle maintenance mode and configure its visitor message and bypass roles.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       wpdt-maintenance-toggle
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPDT004_OPTION', 'wpdt004_maintenance_on' );
define( 'WPDT004_MESSAGE_OPTION', 'wpdt004_message' );
define( 'WPDT004_ROLES_OPTION', 'wpdt004_allowed_roles' );

function wpdt004_is_on() {
	return (bool) get_option( WPDT004_OPTION, false );
}

function wpdt004_sanitize_roles( $roles ) {
	if ( ! is_array( $roles ) ) {
		return array();
	}

	$valid_roles = wp_roles()->get_names();
	$sanitized   = array();
	foreach ( $roles as $role ) {
		if ( ! is_string( $role ) ) {
			continue;
		}

		$role = sanitize_key( $role );
		if ( isset( $valid_roles[ $role ] ) ) {
			$sanitized[] = $role;
		}
	}

	return array_values( array_unique( $sanitized ) );
}

function wpdt004_allowed_roles() {
	$roles = get_option( WPDT004_ROLES_OPTION, array( 'administrator' ) );
	return is_array( $roles ) ? wpdt004_sanitize_roles( $roles ) : array( 'administrator' );
}

function wpdt004_user_can_bypass() {
	if ( current_user_can( 'manage_options' ) ) {
		return true;
	}

	$user = wp_get_current_user();
	return (bool) array_intersect( wpdt004_allowed_roles(), (array) $user->roles );
}

/**
 * Block front-end visitors who cannot bypass maintenance mode.
 * wp-login.php, wp-admin, AJAX, REST and cron remain available.
 */
function wpdt004_block_visitors() {
	if ( ! wpdt004_is_on() || wpdt004_user_can_bypass() ) {
		return;
	}

	nocache_headers();
	$retry_after = absint( apply_filters( 'wpdt004_retry_after', HOUR_IN_SECONDS ) );
	$retry_after = max( MINUTE_IN_SECONDS, min( DAY_IN_SECONDS, $retry_after ) );
	header( 'Retry-After: ' . $retry_after );

	$message = get_option( WPDT004_MESSAGE_OPTION, __( 'We are doing a bit of maintenance. Please check back shortly.', 'wpdt-maintenance-toggle' ) );
	$message = is_string( $message ) ? $message : '';
	$message = apply_filters( 'wpdt004_message', $message );
	$message = is_string( $message ) ? $message : '';
	wp_die(
		nl2br( wp_kses_post( $message ) ),
		esc_html__( 'Back soon', 'wpdt-maintenance-toggle' ),
		array( 'response' => 503 )
	);
}
add_action( 'template_redirect', 'wpdt004_block_visitors', 0 );

/**
 * Add a link to the maintenance settings in the admin bar.
 */
function wpdt004_admin_bar( $wp_admin_bar ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$on = wpdt004_is_on();
	$wp_admin_bar->add_node(
		array(
			'id'    => 'wpdt004_maintenance',
			'title' => $on ? esc_html__( 'Maintenance: ON', 'wpdt-maintenance-toggle' ) : esc_html__( 'Maintenance: OFF', 'wpdt-maintenance-toggle' ),
			'href'  => admin_url( 'options-general.php?page=wpdt004-maintenance' ),
			'meta'  => array(
				'class' => $on ? 'wpdt004-on' : 'wpdt004-off',
				'title' => esc_attr__( 'Open maintenance mode settings', 'wpdt-maintenance-toggle' ),
			),
		)
	);
}
add_action( 'admin_bar_menu', 'wpdt004_admin_bar', 100 );

function wpdt004_admin_bar_css() {
	if ( ! is_admin_bar_showing() || ! wpdt004_is_on() ) {
		return;
	}
	wp_add_inline_style( 'admin-bar', '#wpadminbar .wpdt004-on > .ab-item{background:#b32d2e;color:#fff;}#wpadminbar .wpdt004-on:hover > .ab-item{background:#8a2424;color:#fff;}' );
}
add_action( 'wp_enqueue_scripts', 'wpdt004_admin_bar_css' );
add_action( 'admin_enqueue_scripts', 'wpdt004_admin_bar_css' );

function wpdt004_add_settings_page() {
	add_options_page(
		__( 'Maintenance Mode', 'wpdt-maintenance-toggle' ),
		__( 'Maintenance Mode', 'wpdt-maintenance-toggle' ),
		'manage_options',
		'wpdt004-maintenance',
		'wpdt004_render_settings_page'
	);
}
add_action( 'admin_menu', 'wpdt004_add_settings_page' );

function wpdt004_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$roles      = wp_roles()->get_names();
	$allowed    = wpdt004_allowed_roles();
	$message    = get_option( WPDT004_MESSAGE_OPTION, __( 'We are doing a bit of maintenance. Please check back shortly.', 'wpdt-maintenance-toggle' ) );
	$message    = is_string( $message ) ? $message : '';
	$is_on      = wpdt004_is_on();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Maintenance Mode', 'wpdt-maintenance-toggle' ); ?></h1>
		<p><?php esc_html_e( 'When enabled, front-end visitors who are not in an allowed role receive a temporary 503 response.', 'wpdt-maintenance-toggle' ); ?></p>

		<h2><?php esc_html_e( 'Status', 'wpdt-maintenance-toggle' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wpdt004_toggle">
			<input type="hidden" name="state" value="<?php echo $is_on ? '0' : '1'; ?>">
			<?php wp_nonce_field( 'wpdt004_toggle' ); ?>
			<?php submit_button( $is_on ? __( 'Turn maintenance mode off', 'wpdt-maintenance-toggle' ) : __( 'Turn maintenance mode on', 'wpdt-maintenance-toggle' ), $is_on ? 'secondary' : 'primary', 'submit', false ); ?>
		</form>

		<hr>
		<h2><?php esc_html_e( 'Settings', 'wpdt-maintenance-toggle' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wpdt004_save_settings">
			<?php wp_nonce_field( 'wpdt004_save_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpdt004-message"><?php esc_html_e( 'Visitor message', 'wpdt-maintenance-toggle' ); ?></label></th>
					<td><textarea id="wpdt004-message" name="message" rows="4" class="large-text"><?php echo esc_textarea( $message ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Roles that can bypass maintenance', 'wpdt-maintenance-toggle' ); ?></th>
					<td>
						<?php foreach ( $roles as $role => $label ) : ?>
							<label><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $role ); ?>" <?php checked( in_array( $role, $allowed, true ) ); ?>> <?php echo esc_html( translate_user_role( $label ) ); ?></label><br>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Users with the manage_options capability can always bypass maintenance mode. If no roles are selected, they are the only users who can bypass it.', 'wpdt-maintenance-toggle' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save settings', 'wpdt-maintenance-toggle' ) ); ?>
		</form>
	</div>
	<?php
}

function wpdt004_handle_toggle() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'wpdt-maintenance-toggle' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'wpdt004_toggle' );

	$state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
	if ( ! in_array( $state, array( '0', '1' ), true ) ) {
		wp_die( esc_html__( 'Invalid maintenance mode state.', 'wpdt-maintenance-toggle' ), '', array( 'response' => 400 ) );
	}
	update_option( WPDT004_OPTION, '1' === $state ? 1 : 0, false );
	wp_safe_redirect( admin_url( 'options-general.php?page=wpdt004-maintenance' ) );
	exit;
}
add_action( 'admin_post_wpdt004_toggle', 'wpdt004_handle_toggle' );

function wpdt004_handle_save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'wpdt-maintenance-toggle' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'wpdt004_save_settings' );

	$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
	update_option( WPDT004_MESSAGE_OPTION, $message, false );

	$submitted = isset( $_POST['roles'] ) ? wp_unslash( $_POST['roles'] ) : array();
	$roles     = wpdt004_sanitize_roles( $submitted );
	update_option( WPDT004_ROLES_OPTION, $roles, false );

	wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=wpdt004-maintenance' ) ) );
	exit;
}
add_action( 'admin_post_wpdt004_save_settings', 'wpdt004_handle_save_settings' );
