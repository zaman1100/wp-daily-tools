<?php
/**
 * Plugin Name:       WPDT 005 – GitHub Repos Shortcode
 * Description:       Display public GitHub repositories in a responsive card grid with [wpdt_github_repos user="zaman1100"].
 * Version:           1.1.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Text Domain:       wpdt-github-repos-shortcode
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPDT005_MAX_REPOS', 1000 );
define( 'WPDT005_MAX_CACHE_HOURS', 168 );

/**
 * Fetch and cache public repositories for a user.
 *
 * Requests up to 10 pages (1,000 repositories). A short-lived option lock
 * reduces duplicate GitHub calls when several requests miss the cache at once.
 *
 * @return array|WP_Error
 */
function wpdt005_get_repos( $user, $hours ) {
	$user_key  = md5( strtolower( $user ) );
	$cache_key = 'wpdt005_' . $user_key . '_' . (int) $hours;
	$backup_key = 'wpdt005_' . $user_key . '_backup';
	$cached    = get_transient( $cache_key );

	if ( is_array( $cached ) ) {
		return $cached;
	}

	$backup = get_transient( $backup_key );
	$lock   = 'wpdt005_lock_' . $user_key;

	if ( ! add_option( $lock, time(), '', 'no' ) ) {
		$locked_at = (int) get_option( $lock );
		if ( $locked_at && ( time() - $locked_at ) > 30 ) {
			delete_option( $lock );
		}

		if ( add_option( $lock, time(), '', 'no' ) ) {
			// This request acquired a lock that had expired.
		} elseif ( is_array( $backup ) ) {
			return $backup;
		} else {
			return new WP_Error( 'wpdt005_refreshing', __( 'Repositories are being refreshed. Please try again shortly.', 'wpdt-github-repos-shortcode' ) );
		}
	}

	$all_repos = array();
	$failed    = false;
	$args      = apply_filters(
		'wpdt005_request_args',
		array(
			'timeout' => 10,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'wp-daily-tools/' . home_url(),
			),
		)
	);

	for ( $page = 1; $page <= 10; $page++ ) {
		$url = add_query_arg(
			array(
				'per_page' => 100,
				'sort'     => 'pushed',
				'direction' => 'desc',
				'page'     => $page,
			),
			'https://api.github.com/users/' . rawurlencode( $user ) . '/repos'
		);
		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			$failed = true;
			break;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ( ! empty( $data ) && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) ) {
			$failed = true;
			break;
		}

		foreach ( $data as $repo ) {
			if ( ! is_array( $repo ) || empty( $repo['name'] ) || empty( $repo['html_url'] ) || ! isset( $repo['stargazers_count'] ) ) {
				$failed = true;
				break 2;
			}

			$host = wp_parse_url( $repo['html_url'], PHP_URL_HOST );
			if ( 'github.com' !== strtolower( (string) $host ) ) {
				$failed = true;
				break 2;
			}

			$all_repos[] = array(
				'name'             => (string) $repo['name'],
				'html_url'         => (string) $repo['html_url'],
				'description'      => isset( $repo['description'] ) ? (string) $repo['description'] : '',
				'language'         => isset( $repo['language'] ) ? (string) $repo['language'] : '',
				'stargazers_count' => absint( $repo['stargazers_count'] ),
				'fork'             => ! empty( $repo['fork'] ),
				'pushed_at'        => isset( $repo['pushed_at'] ) ? (string) $repo['pushed_at'] : '',
			);
		}

		if ( count( $data ) < 100 ) {
			break;
		}
	}

	delete_option( $lock );

	if ( $failed ) {
		if ( is_array( $backup ) ) {
			return $backup;
		}
		return new WP_Error( 'wpdt005_failed', __( 'Could not load repositories from GitHub.', 'wpdt-github-repos-shortcode' ) );
	}

	set_transient( $cache_key, $all_repos, (int) $hours * HOUR_IN_SECONDS );
	set_transient( $backup_key, $all_repos, WEEK_IN_SECONDS );

	return $all_repos;
}

/**
 * Format a shortcode error without exposing diagnostics to public visitors.
 */
function wpdt005_shortcode_error( $error, $fallback ) {
	if ( current_user_can( 'edit_posts' ) ) {
		return '<p class="wpdt005-notice">' . esc_html( $error ) . '</p>';
	}

	if ( '' !== trim( $fallback ) ) {
		return '<p class="wpdt005-notice">' . esc_html( $fallback ) . '</p>';
	}

	return '';
}

/**
 * [wpdt_github_repos user="zaman1100" title="Recent projects" limit="12" columns="3" show_forks="no" hours="6"]
 */
function wpdt005_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'user'          => '',
			'title'         => '',
			'limit'         => 12,
			'columns'       => 3,
			'show_forks'    => 'no',
			'hours'         => 6,
			'fallback'      => '',
			'empty_message' => '',
		),
		$atts,
		'wpdt_github_repos'
	);

	$user     = sanitize_text_field( $atts['user'] );
	$fallback = sanitize_text_field( $atts['fallback'] );

	if ( '' === $user || ! preg_match( '/^[A-Za-z0-9-]{1,39}$/', $user ) ) {
		return wpdt005_shortcode_error( __( 'GitHub repos: add a valid user="username" attribute.', 'wpdt-github-repos-shortcode' ), $fallback );
	}

	$hours = min( WPDT005_MAX_CACHE_HOURS, max( 1, absint( $atts['hours'] ) ) );
	$repos = wpdt005_get_repos( $user, $hours );

	if ( is_wp_error( $repos ) ) {
		return wpdt005_shortcode_error( $repos->get_error_message(), $fallback );
	}

	$show_forks = in_array( strtolower( (string) $atts['show_forks'] ), array( 'yes', 'true', '1' ), true );
	$repos      = array_filter(
		$repos,
		function ( $repo ) use ( $show_forks ) {
			return $show_forks || empty( $repo['fork'] );
		}
	);
	$limit = min( WPDT005_MAX_REPOS, max( 1, absint( $atts['limit'] ) ) );
	$repos = array_slice( $repos, 0, $limit );

	if ( ! $repos ) {
		$empty_message = sanitize_text_field( $atts['empty_message'] );
		return '' !== $empty_message ? '<p class="wpdt005-notice">' . esc_html( $empty_message ) . '</p>' : '';
	}

	$columns = min( 4, max( 1, absint( $atts['columns'] ) ) );

	wp_register_style( 'wpdt005', false, array(), '1.1.0' );
	wp_enqueue_style( 'wpdt005' );
	wp_add_inline_style(
		'wpdt005',
		'.wpdt005-grid{display:grid;gap:clamp(12px,2vw,20px);grid-template-columns:repeat(var(--wpdt005-cols,3),minmax(0,1fr));align-items:stretch}'
		. '.wpdt005-card{box-sizing:border-box;height:100%;border:1px solid var(--wpdt005-border,rgba(127,127,127,.3));border-radius:12px;padding:clamp(16px,2vw,22px);background:var(--wpdt005-card-bg,transparent);color:inherit;display:flex;flex-direction:column;gap:14px;transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease}'
		. '.wpdt005-card:hover{transform:translateY(-2px);border-color:var(--wpdt005-accent,currentColor);box-shadow:0 8px 24px rgba(0,0,0,.08)}'
		. '.wpdt005-card:focus-within{outline:2px solid var(--wpdt005-accent,#2271b1);outline-offset:2px}'
		. '.wpdt005-card h3{margin:0;font-size:1.1em;line-height:1.35;overflow-wrap:anywhere}'
		. '.wpdt005-card h3 a{color:inherit;text-decoration:none}'
		. '.wpdt005-card h3 a:hover{text-decoration:underline;text-underline-offset:3px}'
		. '.wpdt005-card p{margin:0;line-height:1.55;overflow-wrap:anywhere}'
		. '.wpdt005-description{flex:1}'
		. '.wpdt005-meta{display:flex;align-items:center;gap:8px 12px;flex-wrap:wrap;font-size:.9em;line-height:1.4}'
		. '.wpdt005-language{border:1px solid var(--wpdt005-border,rgba(127,127,127,.3));border-radius:999px;padding:3px 9px;font-size:.85em}'
		. '.wpdt005-stars{font-variant-numeric:tabular-nums}'
		. '.wpdt005-title{margin:0 0 16px}'
		. '.wpdt005-notice{padding:12px 16px;border-left:3px solid currentColor;background:rgba(127,127,127,.08)}'
		. '@media(max-width:900px){.wpdt005-grid[data-columns="3"],.wpdt005-grid[data-columns="4"]{grid-template-columns:repeat(2,minmax(0,1fr))}}'
		. '@media(max-width:560px){.wpdt005-grid{grid-template-columns:1fr}}'
		. '@media(prefers-reduced-motion:reduce){.wpdt005-card{transition:none}.wpdt005-card:hover{transform:none}}'
	);

	$html = '<section class="wpdt005-section" aria-label="' . esc_attr( sprintf( __( 'Repositories for %s', 'wpdt-github-repos-shortcode' ), $user ) ) . '">';
	if ( '' !== trim( $atts['title'] ) ) {
		$html .= '<h2 class="wpdt005-title">' . esc_html( $atts['title'] ) . '</h2>';
	}
	$html .= '<div class="wpdt005-grid" data-columns="' . (int) $columns . '" style="--wpdt005-cols:' . (int) $columns . '">';

	foreach ( $repos as $repo ) {
		$html .= '<article class="wpdt005-card">';
		$html .= '<h3><a href="' . esc_url( $repo['html_url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $repo['name'] ) . '</a></h3>';
		$html .= '<p class="wpdt005-description">' . esc_html( '' !== $repo['description'] ? $repo['description'] : __( 'No description provided.', 'wpdt-github-repos-shortcode' ) ) . '</p>';
		$html .= '<div class="wpdt005-meta">';
		if ( '' !== $repo['language'] ) {
			$html .= '<span class="wpdt005-language">' . esc_html( $repo['language'] ) . '</span>';
		}
		$html .= '<span class="wpdt005-stars" aria-label="' . esc_attr( sprintf( _n( '%s star', '%s stars', $repo['stargazers_count'], 'wpdt-github-repos-shortcode' ), number_format_i18n( $repo['stargazers_count'] ) ) ) . '">&#9733; ' . esc_html( number_format_i18n( $repo['stargazers_count'] ) ) . '</span>';
		$pushed_timestamp = '' !== $repo['pushed_at'] ? strtotime( $repo['pushed_at'] ) : false;
		if ( false !== $pushed_timestamp ) {
			$html .= '<time datetime="' . esc_attr( gmdate( 'c', $pushed_timestamp ) ) . '">' . esc_html( sprintf( __( 'Updated %s ago', 'wpdt-github-repos-shortcode' ), human_time_diff( $pushed_timestamp, time() ) ) ) . '</time>';
		}
		$html .= '</div></article>';
	}

	$html .= '</div></section>';
	return $html;
}
add_shortcode( 'wpdt_github_repos', 'wpdt005_shortcode' );
