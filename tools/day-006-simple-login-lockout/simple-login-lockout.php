<?php
/**
 * Plugin Name:       Simple Login Lockout
 * Description:       Limits failed logins per account and IP, with a higher threshold for shared networks.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       simple-login-lockout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPDT006_OPTION', 'wpdt006_settings' );

function wpdt006_normalize_settings( $settings ) {
	$settings = wp_parse_args(
		is_array( $settings ) ? $settings : array(),
		array(
			'max_attempts'    => 5,
			'ip_max_attempts' => 25,
			'lockout_minutes' => 15,
		)
	);

	return array(
		'max_attempts'    => min( 50, max( 1, absint( $settings['max_attempts'] ) ) ),
		'ip_max_attempts' => min( 500, max( 1, absint( $settings['ip_max_attempts'] ) ) ),
		'lockout_minutes' => min( 1440, max( 1, absint( $settings['lockout_minutes'] ) ) ),
	);
}

function wpdt006_settings() {
	return wpdt006_normalize_settings( get_option( WPDT006_OPTION, array() ) );
}

/**
 * Return a validated client address, or an empty string when it is unavailable.
 *
 * The default uses REMOTE_ADDR. Configure a web server to accept forwarded
 * addresses only from trusted proxies before changing this value with a filter.
 */
function wpdt006_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$ip = apply_filters( 'wpdt006_client_ip', $ip );

	if ( ! is_string( $ip ) || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
		return '';
	}

	return $ip;
}

/**
 * Build an opaque transient key. Usernames are hashed to avoid storing them in keys.
 */
function wpdt006_key( $type, $username = '' ) {
	$ip = wpdt006_ip();
	if ( '' === $ip ) {
		return '';
	}

	$key = 'wpdt006_' . sanitize_key( $type ) . '_' . md5( $ip );
	if ( '' !== (string) $username ) {
		$key .= '_' . md5( strtolower( sanitize_text_field( $username ) ) );
	}

	return $key;
}

/**
 * Read the active IP-wide or account-and-IP lock.
 */
function wpdt006_locked_until( $username = '' ) {
	$ip_key = wpdt006_key( 'lock' );
	if ( '' === $ip_key ) {
		return 0;
	}

	$until = (int) get_transient( $ip_key );
	if ( '' !== (string) $username ) {
		$until = max( $until, (int) get_transient( wpdt006_key( 'account_lock', $username ) ) );
	}

	return $until;
}

/**
 * Remove a stale mutex only when the database still contains its observed value.
 *
 * @param string $mutex     Mutex option name.
 * @param int    $locked_at Timestamp read from the stale mutex.
 * @return bool Whether the stale row was removed.
 */
function wpdt006_remove_stale_mutex( $mutex, $locked_at ) {
	global $wpdb;

	$deleted = $wpdb->delete(
		$wpdb->options,
		array(
			'option_name'  => $mutex,
			'option_value' => (string) $locked_at,
		),
		array( '%s', '%s' )
	);

	// The conditional delete only removes the observed stale value, not a new lock.
	wp_cache_delete( $mutex, 'options' );
	return 1 === (int) $deleted;
}

/**
 * Increment a transient counter while holding a short, atomic option lock.
 *
 * @param string $key    Counter transient key.
 * @param int    $window Counter expiration in seconds.
 * @return int|false Updated count, or false if the lock or write failed.
 */
function wpdt006_increment_counter( $key, $window ) {
	global $wpdb;

	$mutex   = 'wpdt006_mutex_' . md5( $key );
	$expires = microtime( true ) + 2;
	$acquired = false;

	do {
		if ( add_option( $mutex, time(), '', 'no' ) ) {
			$acquired = true;
			break;
		}

		$locked_at = (int) get_option( $mutex );
		if ( $locked_at && ( time() - $locked_at ) > 30 ) {
			wpdt006_remove_stale_mutex( $mutex, $locked_at );
			continue;
		}

		usleep( 10000 );
	} while ( microtime( true ) < $expires );

	if ( ! $acquired ) {
		return false;
	}

	try {
		$count = get_transient( $key );
		$count = false === $count ? 1 : ( (int) $count + 1 );
		if ( ! set_transient( $key, $count, $window ) ) {
			return false;
		}
	} finally {
		delete_option( $mutex );
	}

	return $count;
}

/**
 * Record a short-lived diagnostic and expose counter contention to integrations.
 *
 * @param string $counter_type Either "ip" or "account_ip".
 */
function wpdt006_report_counter_failure( $counter_type ) {
	set_transient( 'wpdt006_counter_warning', time(), 15 * MINUTE_IN_SECONDS );
	do_action( 'wpdt006_counter_update_failed', sanitize_key( $counter_type ) );
}

/**
 * Reject logins from an IP or account/IP pair that is currently locked.
 */
function wpdt006_block_if_locked( $user, $username = '', $password = '' ) {
	$until = wpdt006_locked_until( $username );
	if ( $until > time() ) {
		return new WP_Error(
			'wpdt006_locked',
			sprintf(
				/* translators: %s: time remaining, e.g. "12 mins" */
				__( '<strong>Too many failed attempts.</strong> Please try again in %s.', 'simple-login-lockout' ),
				human_time_diff( time(), $until )
			)
		);
	}

	return $user;
}
add_filter( 'authenticate', 'wpdt006_block_if_locked', 100, 3 );

/**
 * Count failed attempts per account and across the whole IP address.
 */
function wpdt006_record_failure( $username = '', $error = null ) {
	$ip = wpdt006_ip();
	if ( '' === $ip || wpdt006_locked_until( $username ) > time() ) {
		return;
	}

	$settings = wpdt006_settings();
	$window   = min( 1440, max( 1, (int) $settings['lockout_minutes'] ) ) * MINUTE_IN_SECONDS;
	$ip_key   = wpdt006_key( 'fails' );
	$ip_count = wpdt006_increment_counter( $ip_key, $window );
	$locked   = false;

	if ( false === $ip_count ) {
		wpdt006_report_counter_failure( 'ip' );
	} elseif ( $ip_count >= $settings['ip_max_attempts'] ) {
		set_transient( wpdt006_key( 'lock' ), time() + $window, $window );
		delete_transient( $ip_key );
		$locked = true;
	}

	if ( '' !== (string) $username ) {
		$account_key   = wpdt006_key( 'account_fails', $username );
		$account_count = wpdt006_increment_counter( $account_key, $window );

		if ( false === $account_count ) {
			wpdt006_report_counter_failure( 'account_ip' );
		} elseif ( $account_count >= $settings['max_attempts'] ) {
			set_transient( wpdt006_key( 'account_lock', $username ), time() + $window, $window );
			delete_transient( $account_key );
			$locked = true;
		}
	}

	if ( $locked ) {
		// Keep the IP as the first argument for existing integrations.
		do_action( 'wpdt006_locked_out', $ip, sanitize_text_field( $username ) );
	}
}
add_action( 'wp_login_failed', 'wpdt006_record_failure', 10, 2 );

/**
 * A successful login clears that account's counter for the current IP.
 */
function wpdt006_clear_failures( $username = '' ) {
	if ( '' === (string) $username ) {
		return;
	}

	$key = wpdt006_key( 'account_fails', $username );
	if ( '' !== $key ) {
		delete_transient( $key );
	}
}
add_action( 'wp_login', 'wpdt006_clear_failures', 10, 2 );

/* ---------- Settings page ---------- */

function wpdt006_menu() {
	add_options_page(
		__( 'Login Lockout', 'simple-login-lockout' ),
		__( 'Login Lockout', 'simple-login-lockout' ),
		'manage_options',
		'simple-login-lockout',
		'wpdt006_render_page'
	);
}
add_action( 'admin_menu', 'wpdt006_menu' );

function wpdt006_register_settings() {
	register_setting(
		'wpdt006_group',
		WPDT006_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'wpdt006_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'wpdt006_register_settings' );

function wpdt006_sanitize( $input ) {
	return wpdt006_normalize_settings( $input );
}

function wpdt006_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s  = wpdt006_settings();
	$ip = wpdt006_ip();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Login Lockout', 'simple-login-lockout' ); ?></h1>
		<?php if ( false !== get_transient( 'wpdt006_counter_warning' ) ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'A recent failed-login counter update could not be saved. Some attempts may not have been counted. Check the database or object-cache health; this warning clears after 15 minutes.', 'simple-login-lockout' ); ?></p></div>
		<?php endif; ?>
		<?php if ( '' === $ip ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'WordPress could not determine a valid client IP address. Login lockout checks are skipped until the server address or trusted-proxy configuration is corrected.', 'simple-login-lockout' ); ?></p></div>
		<?php endif; ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'wpdt006_group' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wpdt006_max"><?php esc_html_e( 'Failed attempts per account and IP', 'simple-login-lockout' ); ?></label></th>
					<td>
						<input type="number" min="1" max="50" id="wpdt006_max" name="<?php echo esc_attr( WPDT006_OPTION ); ?>[max_attempts]" value="<?php echo esc_attr( $s['max_attempts'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'After this many failures for one account from one IP, that account/IP pair is locked.', 'simple-login-lockout' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpdt006_ip_max"><?php esc_html_e( 'Failed attempts per IP across accounts', 'simple-login-lockout' ); ?></label></th>
					<td>
						<input type="number" min="1" max="500" id="wpdt006_ip_max" name="<?php echo esc_attr( WPDT006_OPTION ); ?>[ip_max_attempts]" value="<?php echo esc_attr( $s['ip_max_attempts'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'A higher aggregate threshold helps avoid locking out a whole shared network after a few mistakes.', 'simple-login-lockout' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wpdt006_min"><?php esc_html_e( 'Lockout length (minutes)', 'simple-login-lockout' ); ?></label></th>
					<td>
						<input type="number" min="1" max="1440" id="wpdt006_min" name="<?php echo esc_attr( WPDT006_OPTION ); ?>[lockout_minutes]" value="<?php echo esc_attr( $s['lockout_minutes'] ); ?>" class="small-text">
						<p class="description"><?php esc_html_e( 'Also the sliding window: each failed attempt restarts the counter expiration.', 'simple-login-lockout' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<p class="description">
			<?php
			/* translators: %s: the visitor's current IP address */
			$ip_display = '' !== $ip ? $ip : __( 'unavailable; lockout checks are skipped', 'simple-login-lockout' );
			echo esc_html( sprintf( __( 'Client IP currently seen by WordPress: %s.', 'simple-login-lockout' ), $ip_display ) );
			?>
		</p>
		<p class="description"><?php esc_html_e( 'When using a proxy or CDN, configure the web server to trust forwarded client-IP headers only from that provider, then expose the validated address as REMOTE_ADDR. Do not trust a forwarded header directly from arbitrary requests.', 'simple-login-lockout' ); ?></p>
	</div>
	<?php
}

function wpdt006_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=simple-login-lockout' ) ) . '">' . esc_html__( 'Settings', 'simple-login-lockout' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wpdt006_action_links' );
