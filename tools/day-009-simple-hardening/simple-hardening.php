<?php
/**
 * Plugin Name:       Simple Hardening
 * Description:       Remove WordPress generator tags, block selected user enumeration routes, and remove XML-RPC methods.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       simple-hardening
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPDT009_OPTION', 'wpdt009_settings' );

/**
 * Defaults are the low-risk options. XML-RPC is off by default because
 * Jetpack, the WordPress mobile app and some integrations need it.
 */
function wpdt009_settings() {
	$saved = get_option( WPDT009_OPTION, array() );
	return wp_parse_args(
		is_array( $saved ) ? $saved : array(),
		array(
			'hide_version'  => 1,
			'block_enum'    => 1,
			'disable_xmlrpc' => 0,
		)
	);
}

/* ---------- 1. Hide the WordPress version ---------- */

function wpdt009_hide_version() {
	$s = wpdt009_settings();
	if ( empty( $s['hide_version'] ) ) {
		return;
	}
	remove_action( 'wp_head', 'wp_generator' );
	add_filter( 'the_generator', '__return_empty_string' );
}
add_action( 'init', 'wpdt009_hide_version' );

/* ---------- 2. Remove XML-RPC methods ---------- */

function wpdt009_disable_xmlrpc() {
	$s = wpdt009_settings();
	if ( empty( $s['disable_xmlrpc'] ) ) {
		return;
	}
	// xmlrpc_enabled alone only disables authenticated methods; remove all registered methods too.
	add_filter( 'xmlrpc_enabled', '__return_false' );
	add_filter( 'xmlrpc_methods', '__return_empty_array', PHP_INT_MAX );
	add_filter(
		'wp_headers',
		function ( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		}
	);
}
add_action( 'init', 'wpdt009_disable_xmlrpc' );

/* ---------- 3. Stop user enumeration ---------- */

function wpdt009_block_enumeration() {
	$s = wpdt009_settings();
	if ( empty( $s['block_enum'] ) ) {
		return;
	}

	// Public REST user list for logged-out visitors.
	add_filter(
		'rest_endpoints',
		function ( $endpoints ) {
			if ( ! is_user_logged_in() ) {
				unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
			}
			return $endpoints;
		}
	);

	// Return a non-cacheable 404 for logged-out numeric author queries to avoid username-revealing redirects.
	add_action(
		'template_redirect',
		function () {
			if ( is_admin() || is_user_logged_in() ) {
				return;
			}
			$author = isset( $_GET['author'] ) ? wp_unslash( $_GET['author'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( is_scalar( $author ) && preg_match( '/^\\d+$/', (string) $author ) ) {
				nocache_headers();
				wp_die(
					esc_html__( 'Not found.', 'simple-hardening' ),
					'',
					array( 'response' => 404 )
				);
			}
		},
		0
	);
}
add_action( 'init', 'wpdt009_block_enumeration' );

/* ---------- Settings page ---------- */

function wpdt009_menu() {
	add_options_page(
		__( 'Hardening', 'simple-hardening' ),
		__( 'Hardening', 'simple-hardening' ),
		'manage_options',
		'simple-hardening',
		'wpdt009_render_page'
	);
}
add_action( 'admin_menu', 'wpdt009_menu' );

function wpdt009_sanitize( $input ) {
	$input = is_array( $input ) ? $input : array();
	return array(
		'hide_version'   => empty( $input['hide_version'] ) ? 0 : 1,
		'block_enum'     => empty( $input['block_enum'] ) ? 0 : 1,
		'disable_xmlrpc' => empty( $input['disable_xmlrpc'] ) ? 0 : 1,
	);
}

function wpdt009_register_settings() {
	register_setting(
		'wpdt009_group',
		WPDT009_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'wpdt009_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'wpdt009_register_settings' );

function wpdt009_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$s      = wpdt009_settings();
	$fields = array(
		'hide_version'   => array(
			__( 'Remove WordPress generator tags', 'simple-hardening' ),
			__( 'Removes WordPress generator tags from page and feed output. It does not remove version query strings from enqueued asset URLs.', 'simple-hardening' ),
		),
		'block_enum'     => array(
			__( 'Block user name enumeration', 'simple-hardening' ),
			__( 'Blocks the public REST users routes and returns a 404 for logged-out numeric ?author=ID requests. Other endpoints and public content may still reveal author information.', 'simple-hardening' ),
		),
		'disable_xmlrpc' => array(
			__( 'Remove XML-RPC methods', 'simple-hardening' ),
			__( 'Removes registered methods from xmlrpc.php, including pingback methods. The endpoint may still respond; use server or firewall rules to block it completely. Leave off if you use Jetpack, the WordPress mobile app, or remote publishing tools.', 'simple-hardening' ),
		),
	);
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Hardening', 'simple-hardening' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'wpdt009_group' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $fields as $key => $field ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $field[0] ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( WPDT009_OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $s[ $key ] ) ); ?>>
								<?php esc_html_e( 'Enabled', 'simple-hardening' ); ?>
							</label>
							<p class="description"><?php echo esc_html( $field[1] ); ?></p>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

function wpdt009_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=simple-hardening' ) ) . '">' . esc_html__( 'Settings', 'simple-hardening' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'wpdt009_action_links' );
