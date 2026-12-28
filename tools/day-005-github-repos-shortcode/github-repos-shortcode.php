<?php
/**
 * Plugin Name:       WPDT 005 – GitHub Repos Shortcode
 * Description:       Display public GitHub repositories in a responsive card grid with [wpdt_github_repos user="zaman1100"].
 * Version:           1.2.0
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
define( 'WPDT005_REFRESH_BUDGET', 20 );

/**
 * Check whether a transient contains a repository cache payload.
 *
 * @param mixed $payload Cache value.
 * @return bool
 */
function wpdt005_is_cache_payload( $payload ) {
	return is_array( $payload )
		&& isset( $payload['repos'], $payload['pages_fetched'], $payload['fetched_at'], $payload['complete'] )
		&& is_array( $payload['repos'] )
		&& is_numeric( $payload['pages_fetched'] )
		&& is_numeric( $payload['fetched_at'] );
}

/**
 * Select the requested number of repositories from a cached prefix.
 *
 * @param array $repos      Repository data.
 * @param bool  $show_forks Whether to include forks.
 * @param int   $limit      Maximum results.
 * @return array
 */
function wpdt005_select_repos( $repos, $show_forks, $limit ) {
	if ( ! $show_forks ) {
		$repos = array_filter(
			$repos,
			function ( $repo ) {
				return is_array( $repo ) && empty( $repo['fork'] );
			}
		);
	}

	return array_slice( array_values( $repos ), 0, $limit );
}

/**
 * Fetch enough public repositories for a shortcode and reuse cached pages.
 *
 * The shared per-user cache stores fetched pages so shortcodes with different
 * limits can extend the same cached result instead of restarting at page one.
 * A refresh has a total time budget to keep external requests from stalling a
 * page indefinitely.
 *
 * @return array|WP_Error
 */
function wpdt005_get_repos( $user, $hours, $limit, $show_forks ) {
	$user_key   = md5( strtolower( $user ) );
	$cache_key  = 'wpdt005_v2_' . $user_key;
	$backup_key = $cache_key . '_backup';
	$lock       = 'wpdt005_lock_' . $user_key;
	$now        = time();
	$cached     = get_transient( $cache_key );
	$backup     = get_transient( $backup_key );
	$cache_fresh = wpdt005_is_cache_payload( $cached )
		&& ( $now - (int) $cached['fetched_at'] ) >= 0
		&& ( $now - (int) $cached['fetched_at'] ) < ( (int) $hours * HOUR_IN_SECONDS );

	if ( $cache_fresh ) {
		$selected = wpdt005_select_repos( $cached['repos'], $show_forks, $limit );
		if ( count( $selected ) >= $limit || ! empty( $cached['complete'] ) ) {
			return $selected;
		}
	}

	if ( ! add_option( $lock, time(), '', 'no' ) ) {
		$locked_at = (int) get_option( $lock );
		if ( $locked_at && ( time() - $locked_at ) > 30 ) {
			delete_option( $lock );
		}

		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( wpdt005_is_cache_payload( $backup ) ) {
				return wpdt005_select_repos( $backup['repos'], $show_forks, $limit );
			}
			return new WP_Error( 'wpdt005_refreshing', __( 'Repositories are being refreshed. Please try again shortly.', 'wpdt-github-repos-shortcode' ) );
		}
	}

	// Another request may have populated the shared cache while this one waited.
	$cached      = get_transient( $cache_key );
	$now         = time();
	$cache_fresh = wpdt005_is_cache_payload( $cached )
		&& ( $now - (int) $cached['fetched_at'] ) >= 0
		&& ( $now - (int) $cached['fetched_at'] ) < ( (int) $hours * HOUR_IN_SECONDS );

	if ( $cache_fresh ) {
		$selected = wpdt005_select_repos( $cached['repos'], $show_forks, $limit );
		if ( count( $selected ) >= $limit || ! empty( $cached['complete'] ) ) {
			delete_option( $lock );
			return $selected;
		}
		$all_repos    = $cached['repos'];
		$pages_fetched = (int) $cached['pages_fetched'];
	} else {
		$all_repos     = array();
		$pages_fetched = 0;
	}

	$args = apply_filters(
		'wpdt005_request_args',
		array(
			'timeout' => 5,
			'headers' => array(
				'Accept'     => 'application/vnd.github+json',
				'User-Agent' => 'wp-daily-tools/' . home_url(),
			),
		)
	);
	if ( ! is_array( $args ) ) {
		$args = array( 'timeout' => 5 );
	}
	$timeout = isset( $args['timeout'] ) && is_numeric( $args['timeout'] ) ? (float) $args['timeout'] : 5;
	$args['timeout'] = max( 1, min( 10, $timeout ) );

	$deadline = microtime( true ) + WPDT005_REFRESH_BUDGET;
	$failed   = false;
	$complete = false;

	for ( $page = $pages_fetched + 1; $page <= 10; $page++ ) {
		$remaining = $deadline - microtime( true );
		if ( $remaining < 1 ) {
			$failed = true;
			break;
		}

		$url = add_query_arg(
			array(
				'per_page'  => 100,
				'sort'      => 'pushed',
				'direction' => 'desc',
				'page'      => $page,
			),
			'https://api.github.com/users/' . rawurlencode( $user ) . '/repos'
		);
		$request_args           = $args;
		$request_args['timeout'] = min( (float) $args['timeout'], $remaining );
		$response = wp_remote_get( $url, $request_args );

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

		$complete = count( $data ) < 100 || 10 === $page;
		$payload  = array(
			'repos'         => $all_repos,
			'pages_fetched' => $page,
			'fetched_at'    => time(),
			'complete'      => $complete,
		);
		set_transient( $cache_key, $payload, WPDT005_MAX_CACHE_HOURS * HOUR_IN_SECONDS );

		$selected = wpdt005_select_repos( $all_repos, $show_forks, $limit );
		if ( count( $selected ) >= $limit || $complete ) {
			break;
		}
	}

	delete_option( $lock );

	if ( $failed ) {
		if ( wpdt005_is_cache_payload( $backup ) ) {
			return wpdt005_select_repos( $backup['repos'], $show_forks, $limit );
		}
		return new WP_Error( 'wpdt005_failed', __( 'Could not load repositories from GitHub.', 'wpdt-github-repos-shortcode' ) );
	}

	$payload = array(
		'repos'         => $all_repos,
		'pages_fetched' => min( 10, max( $pages_fetched, $page ) ),
		'fetched_at'    => time(),
		'complete'      => $complete,
	);
	set_transient( $cache_key, $payload, WPDT005_MAX_CACHE_HOURS * HOUR_IN_SECONDS );
	set_transient( $backup_key, $payload, WEEK_IN_SECONDS );

	return wpdt005_select_repos( $all_repos, $show_forks, $limit );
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
 * Register and enqueue the card styles once per page request.
 */
function wpdt005_enqueue_styles() {
	static $enqueued = false;
	if ( $enqueued ) {
		return;
	}
	$enqueued = true;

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

	$hours      = min( WPDT005_MAX_CACHE_HOURS, max( 1, absint( $atts['hours'] ) ) );
	$limit      = min( WPDT005_MAX_REPOS, max( 1, absint( $atts['limit'] ) ) );
	$show_forks = in_array( strtolower( (string) $atts['show_forks'] ), array( 'yes', 'true', '1' ), true );
	$repos      = wpdt005_get_repos( $user, $hours, $limit, $show_forks );

	if ( is_wp_error( $repos ) ) {
		return wpdt005_shortcode_error( $repos->get_error_message(), $fallback );
	}

	if ( ! $repos ) {
		$empty_message = sanitize_text_field( $atts['empty_message'] );
		return '' !== $empty_message ? '<p class="wpdt005-notice">' . esc_html( $empty_message ) . '</p>' : '';
	}

	$columns = min( 4, max( 1, absint( $atts['columns'] ) ) );

	wpdt005_enqueue_styles();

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
