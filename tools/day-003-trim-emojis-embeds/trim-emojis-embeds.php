<?php
/**
 * Plugin Name:       WPDT 003 – Trim Emojis & Embeds
 * Description:       Removes emoji assets from the front end and classic editor, plus selected front-end embed assets.
 * Version:           1.1.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       wpdt-trim-emojis-embeds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remove emoji detection script, styles and related filters.
 * Disable with: add_filter( 'wpdt003_disable_emojis', '__return_false' );
 */
function wpdt003_disable_emojis() {
	if ( ! apply_filters( 'wpdt003_disable_emojis', true ) ) {
		return;
	}

	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

	add_filter( 'tiny_mce_plugins', 'wpdt003_filter_tiny_mce_plugins' );
	add_filter( 'wp_resource_hints', 'wpdt003_filter_resource_hints', 10, 2 );
}
add_action( 'init', 'wpdt003_disable_emojis' );

/**
 * Remove the emoji plugin from TinyMCE.
 *
 * @param mixed $plugins TinyMCE plugins.
 * @return array
 */
function wpdt003_filter_tiny_mce_plugins( $plugins ) {
	return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
}

/**
 * Remove the s.w.org DNS prefetch used for emoji assets.
 *
 * @param array  $urls          Resource hints.
 * @param string $relation_type Resource hint relation type.
 * @return array
 */
function wpdt003_filter_resource_hints( $urls, $relation_type ) {
	if ( 'dns-prefetch' !== $relation_type || ! is_array( $urls ) ) {
		return $urls;
	}

	return array_filter(
		$urls,
		function ( $url ) {
			$href = is_array( $url ) && isset( $url['href'] ) ? $url['href'] : $url;
			return ! is_string( $href ) || false === strpos( $href, 's.w.org' );
		}
	);
}

/**
 * Remove oEmbed discovery links.
 *
 * The legacy wpdt003_disable_embeds filter remains the default for this
 * feature. The more specific filter can override that default.
 */
function wpdt003_disable_oembed_discovery() {
	$disable = apply_filters(
		'wpdt003_disable_oembed_discovery',
		apply_filters( 'wpdt003_disable_embeds', true )
	);

	if ( ! $disable ) {
		return;
	}

	// WordPress 6.9+ registers this callback at priority 4, with a priority 10 fallback.
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 4 );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
	remove_action( 'wp_head', 'wp_oembed_add_host_js' );
	add_filter( 'embed_oembed_discover', '__return_false' );
}
add_action( 'init', 'wpdt003_disable_oembed_discovery', 9999 );

/**
 * Deregister the wp-embed script on the front end.
 *
 * The legacy wpdt003_disable_embeds filter remains the default for this
 * feature. The more specific filter can override that default.
 */
function wpdt003_deregister_embed_script() {
	$disable = apply_filters(
		'wpdt003_disable_embed_script',
		apply_filters( 'wpdt003_disable_embeds', true )
	);

	if ( ! $disable || is_admin() ) {
		return;
	}

	wp_deregister_script( 'wp-embed' );
}
add_action( 'wp_enqueue_scripts', 'wpdt003_deregister_embed_script', 100 );
