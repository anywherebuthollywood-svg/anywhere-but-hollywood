<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Versioned REST API for a future mobile app. Shares the same DB as the site.
 * TMDB keys stay server-side via abh_tmdb_api_key() / abh_tmdb_get_json().
 */
function abh_rest_namespace() {
	return 'abh/v1';
}

function abh_rest_public_permission() {
	return true;
}

function abh_rest_require_login() {
	if ( ! is_user_logged_in() ) {
		return new WP_Error(
			'abh_login_required',
			'Authentication required.',
			array( 'status' => 401 )
		);
	}
	if ( ! current_user_can( 'read' ) ) {
		return new WP_Error(
			'abh_forbidden',
			'You cannot access this resource.',
			array( 'status' => 403 )
		);
	}
	return true;
}

function abh_rest_overview_snippet( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	if ( $text === '' ) {
		return '';
	}
	return wp_trim_words( $text, 40, '…' );
}

function abh_rest_movie_payload( $post_id ) {
	$post_id = (int) $post_id;
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post || $post->post_type !== 'movie' || $post->post_status !== 'publish' ) {
		return null;
	}
	$tmdb = preg_match( '/^[0-9]+$/', (string) $post->post_name ) ? (string) $post->post_name : '';
	if ( $tmdb === '' && function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = abh_normalize_tmdb_id( get_post_meta( $post_id, 'cf_tmdb_id', true ) );
	}
	$title = trim( (string) get_post_meta( $post_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = trim( wp_strip_all_tags( $post->post_title ) );
	}
	$year = trim( (string) get_post_meta( $post_id, 'cf_release_year', true ) );
	if ( $year === '' ) {
		$rd = trim( (string) get_post_meta( $post_id, 'cf_release_date', true ) );
		$year = $rd !== '' ? substr( $rd, 0, 4 ) : '';
	}
	$poster_path    = trim( (string) get_post_meta( $post_id, 'cf_poster_path', true ) );
	$backdrop_path  = trim( (string) get_post_meta( $post_id, 'cf_backdrop_path', true ) );
	$poster         = function_exists( 'abh_tmdb_image_url' ) ? abh_tmdb_image_url( $poster_path, 'w500' ) : abh_rest_tmdb_poster_url( $poster_path );
	if ( $poster === '' && function_exists( 'abh_movie_catalog_poster_url' ) ) {
		$poster = abh_movie_catalog_poster_url( $post_id );
	}
	$editorial = '';
	if ( function_exists( 'abh_movie_editorial' ) ) {
		$editorial = abh_movie_editorial( $post_id, true );
	} else {
		$editorial = get_post_meta( $post_id, 'abh_editorial', true );
		$editorial = is_string( $editorial ) ? trim( $editorial ) : '';
	}
	return array(
		'id'            => $post_id,
		'tmdb'          => $tmdb !== '' ? (int) $tmdb : 0,
		'title'         => $title,
		'year'          => $year,
		'poster'        => $poster,
		'poster_path'   => $poster_path,
		'backdrop_path' => $backdrop_path,
		'permalink'     => get_permalink( $post_id ),
		'overview'      => abh_rest_overview_snippet( get_post_meta( $post_id, 'cf_overview', true ) ),
		'has_editorial' => $editorial !== '',
	);
}

function abh_rest_find_movie_id( $tmdb_id ) {
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : (string) (int) $tmdb_id;
	if ( $tmdb_id === '' ) {
		return 0;
	}
	if ( function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		return (int) abh_movie_post_id_from_tmdb( $tmdb_id );
	}
	$by_path = get_page_by_path( $tmdb_id, OBJECT, 'movie' );
	return $by_path ? (int) $by_path->ID : 0;
}

function abh_rest_ensure_movie_id( $tmdb_id ) {
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : (string) (int) $tmdb_id;
	if ( $tmdb_id === '' ) {
		return 0;
	}
	if ( function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		return (int) abh_ensure_movie_page_from_tmdb( $tmdb_id );
	}
	return abh_rest_find_movie_id( $tmdb_id );
}

function abh_rest_movie_response( $post_id ) {
	$payload = abh_rest_movie_payload( $post_id );
	if ( ! $payload ) {
		return new WP_Error( 'abh_not_found', 'Movie not found.', array( 'status' => 404 ) );
	}
	return rest_ensure_response( $payload );
}

function abh_rest_tmdb_poster_url( $path ) {
	if ( function_exists( 'abh_tmdb_image_url' ) ) {
		return abh_tmdb_image_url( $path, 'w500' );
	}
	$path = is_string( $path ) ? trim( $path ) : '';
	if ( $path === '' ) {
		return '';
	}
	if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
		return esc_url_raw( $path );
	}
	return esc_url_raw( 'https://image.tmdb.org/t/p/w500' . $path );
}

/**
 * Pull a trailing release year off a typed catalog query.
 *
 * TMDB's search/movie treats the whole string as a title, so "Love Birds 1969"
 * and "The Matrix 1999" miss films that "Love Birds" / year=1969 would hit.
 * Years that are the title ("1984") are left alone.
 *
 * @return array{0:string,1:string} Title remainder and YYYY, or the original query and ''.
 */
function abh_rest_search_split_year( $query ) {
	$query = trim( (string) $query );
	if ( preg_match( '/^(.*?)[\s,]+[\(\[]?(18[8-9]\d|19\d\d|20\d\d)[\)\]]?\s*$/u', $query, $m ) ) {
		$title = trim( $m[1], " \t\"'" );
		if ( $title !== '' ) {
			return array( $title, $m[2] );
		}
	}
	return array( $query, '' );
}

function abh_rest_catalog_local_movies( $query, $limit = 8 ) {
	$limit = max( 1, min( 20, (int) $limit ) );
	if ( ! function_exists( 'abh_search_movie_ids_sql' ) ) {
		return array();
	}
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', (array) $wpdb->get_col( abh_search_movie_ids_sql( $query ) ) ) ) );
	if ( ! $ids ) {
		return array();
	}
	$ids   = array_slice( $ids, 0, $limit );
	$posts = get_posts(
		array(
			'post_type'           => 'movie',
			'post_status'         => 'publish',
			'post__in'            => $ids,
			'orderby'             => 'post__in',
			'posts_per_page'      => $limit,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		)
	);
	$out = array();
	foreach ( $posts as $post ) {
		$payload = abh_rest_movie_payload( $post->ID );
		if ( ! $payload ) {
			continue;
		}
		$out[] = array(
			'id'          => isset( $payload['tmdb'] ) ? (int) $payload['tmdb'] : 0,
			'title'       => isset( $payload['title'] ) ? (string) $payload['title'] : '',
			'year'        => isset( $payload['year'] ) ? (string) $payload['year'] : '',
			'poster_path' => isset( $payload['poster_path'] ) ? (string) $payload['poster_path'] : '',
			'poster_url'  => isset( $payload['poster'] ) ? (string) $payload['poster'] : '',
			'permalink'   => isset( $payload['permalink'] ) ? (string) $payload['permalink'] : '',
		);
	}
	return $out;
}

function abh_rest_tmdb_search_movies( $query, $year = '' ) {
	$query = trim( (string) $query );
	$year  = preg_replace( '/[^0-9]/', '', (string) $year );
	$year  = strlen( $year ) === 4 ? $year : '';
	if ( $query === '' || ! function_exists( 'abh_tmdb_get_json' ) ) {
		return null;
	}
	$args = array(
		'query'         => $query,
		'include_adult' => 'false',
	);
	if ( $year !== '' ) {
		$args['year'] = $year;
	}
	$timeout = defined( 'ABH_TMDB_SEARCH_TIMEOUT' ) ? (int) ABH_TMDB_SEARCH_TIMEOUT : 4;
	$data    = abh_tmdb_get_json( 'search/movie', $args, $timeout );
	if ( ! is_array( $data ) ) {
		return null;
	}
	$out = array();
	foreach ( array_slice( isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array(), 0, 20 ) as $row ) {
		if ( ! is_array( $row ) || empty( $row['id'] ) ) {
			continue;
		}
		$path  = isset( $row['poster_path'] ) ? (string) $row['poster_path'] : '';
		$rd    = isset( $row['release_date'] ) ? (string) $row['release_date'] : '';
		$out[] = array(
			'id'          => (int) $row['id'],
			'title'       => isset( $row['title'] ) ? (string) $row['title'] : '',
			'year'        => $rd !== '' ? substr( $rd, 0, 4 ) : '',
			'poster_path' => $path,
			'poster_url'  => abh_rest_tmdb_poster_url( $path ),
		);
	}
	return $out;
}

function abh_rest_search( $request ) {
	$query = trim( (string) $request->get_param( 'query' ) );
	if ( $query === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing query.', array( 'status' => 400 ) );
	}
	$year = preg_replace( '/[^0-9]/', '', (string) $request->get_param( 'year' ) );
	$year = strlen( $year ) === 4 ? $year : '';
	$cache_key = 'abh_rest_search_v4_' . md5( $query . '|' . $year );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return rest_ensure_response( $cached );
	}
	$local       = abh_rest_catalog_local_movies( $query, 8 );
	$tmdb_ok     = function_exists( 'abh_tmdb_api_key' ) && abh_tmdb_api_key() !== '' && function_exists( 'abh_tmdb_get_json' );
	$remote      = array();
	$tmdb_failed = false;
	if ( $tmdb_ok ) {
		$remote = abh_rest_tmdb_search_movies( $query, $year );
		if ( $remote === null ) {
			$tmdb_failed = true;
			$remote      = array();
			if ( ! $local ) {
				return new WP_Error( 'abh_tmdb_error', 'Could not search movies.', array( 'status' => 502 ) );
			}
		}
		if ( ! $tmdb_failed && ! $remote && $year === '' ) {
			list( $title, $split_year ) = abh_rest_search_split_year( $query );
			if ( $split_year !== '' && strcasecmp( $title, $query ) !== 0 ) {
				$remote = abh_rest_tmdb_search_movies( $title, $split_year );
				if ( $remote === null ) {
					$remote      = array();
					$tmdb_failed = true;
				}
				if ( ! $tmdb_failed && ! $remote ) {
					$remote = abh_rest_tmdb_search_movies( $title, '' );
					if ( $remote === null ) {
						$remote = array();
					}
				}
			}
		}
	} elseif ( ! $local ) {
		return new WP_Error( 'abh_tmdb_unavailable', 'Movie search is unavailable.', array( 'status' => 503 ) );
	}
	$seen = array();
	$out  = array();
	foreach ( $local as $row ) {
		$tid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $tid > 0 ) {
			$seen[ $tid ] = true;
		}
		$out[] = $row;
	}
	foreach ( $remote as $row ) {
		$tid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $tid > 0 && isset( $seen[ $tid ] ) ) {
			continue;
		}
		if ( $tid > 0 ) {
			$seen[ $tid ] = true;
			$post_id      = abh_rest_find_movie_id( (string) $tid );
			if ( $post_id ) {
				$row['permalink'] = get_permalink( $post_id );
			}
		}
		$out[] = $row;
		if ( count( $out ) >= 20 ) {
			break;
		}
	}
	if ( function_exists( 'abh_search_sort_movie_rows' ) ) {
		$out = abh_search_sort_movie_rows( $out, $query );
	}
	set_transient( $cache_key, $out, 10 * MINUTE_IN_SECONDS );
	return rest_ensure_response( $out );
}

/**
 * Search the film writeups that make up the front-page feed.
 *
 * The set matches home-loop.php: published movies with a non-empty
 * abh_editorial, minus drafts and writeups still held for a future go-live.
 *
 * The query reads the same fields the Library reads (see search-fields.php)
 * rather than the post title alone: a film named after neither its director
 * nor its release year was unfindable here while the Library found it, and
 * the disc editions filed under a film were not searched anywhere.
 */
function abh_rest_featured_movies( $request ) {
	global $wpdb;
	$query = trim( (string) $request->get_param( 'query' ) );
	if ( $query === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing query.', array( 'status' => 400 ) );
	}
	$per_page = (int) $request->get_param( 'per_page' );
	$per_page = $per_page > 0 ? min( 20, $per_page ) : 8;
	$query_args = array(
		'post_type'           => 'movie',
		'post_status'         => 'publish',
		'posts_per_page'      => $per_page,
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
		'meta_query'          => array(
			'relation' => 'AND',
			array(
				'key'     => 'abh_editorial',
				'value'   => '',
				'compare' => '!=',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'abh_writeup_draft',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'abh_writeup_draft',
					'value'   => '1',
					'compare' => '!=',
				),
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'abh_writeup_hold_until',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'abh_writeup_hold_until',
					'value'   => time(),
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			),
		),
	);
	// WP_Query's own `s` only looks at the post row. The fields a Library
	// search reads live in postmeta and under the film's disc editions, so the
	// matching ids arrive as one subquery. The filter is added for this query
	// alone and removed straight after it: it would otherwise reach every other
	// query built in the same request.
	$match = function ( $where ) use ( $wpdb, $query ) {
		return $where . " AND {$wpdb->posts}.ID IN (" . abh_search_movie_ids_sql( $query ) . ')';
	};
	add_filter( 'posts_where', $match );
	$posts = new WP_Query( $query_args );
	remove_filter( 'posts_where', $match );
	$out   = array();
	foreach ( $posts->posts as $post ) {
		$row = abh_rest_movie_payload( $post->ID );
		if ( $row ) {
			$out[] = $row;
		}
	}
	if ( function_exists( 'abh_search_sort_movie_rows' ) ) {
		$out = abh_search_sort_movie_rows( $out, $query );
	}
	return rest_ensure_response( $out );
}

/**
 * Search the pressings a member has claimed, on the same fields Catalog,
 * Library and Featured read.
 */
function abh_rest_search_collection( $request ) {
	if ( function_exists( 'abh_collection_enabled' ) && ! abh_collection_enabled() ) {
		return new WP_Error( 'abh_unavailable', 'Collection is unavailable.', array( 'status' => 404 ) );
	}
	if ( ! function_exists( 'abh_collection_table_ready' ) || ! abh_collection_table_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Collection is unavailable.', array( 'status' => 503 ) );
	}
	$query = trim( (string) $request->get_param( 'query' ) );
	if ( $query === '' ) {
		$query = trim( (string) $request->get_param( 'q' ) );
	}
	if ( $query === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing query.', array( 'status' => 400 ) );
	}
	$per_page = (int) $request->get_param( 'per_page' );
	$per_page = $per_page > 0 ? min( 20, $per_page ) : 8;
	global $wpdb;
	$ids = $wpdb->get_col( abh_search_collection_movie_ids_sql( $query, get_current_user_id() ) );
	$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	if ( ! $ids ) {
		return rest_ensure_response( array() );
	}
	$ids   = array_slice( $ids, 0, $per_page );
	$posts = get_posts(
		array(
			'post_type'           => 'movie',
			'post_status'         => 'publish',
			'post__in'            => $ids,
			'orderby'             => 'post__in',
			'posts_per_page'      => $per_page,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		)
	);
	$out = array();
	foreach ( $posts as $post ) {
		$row = abh_rest_movie_payload( $post->ID );
		if ( ! $row ) {
			continue;
		}
		$link = isset( $row['permalink'] ) ? (string) $row['permalink'] : '';
		if ( $link !== '' ) {
			$row['permalink'] = $link . '#abh-discs';
			$row['url']       = $row['permalink'];
		}
		$out[] = $row;
	}
	if ( function_exists( 'abh_search_sort_movie_rows' ) ) {
		$out = abh_search_sort_movie_rows( $out, $query );
	}
	return rest_ensure_response( $out );
}

function abh_rest_get_movie( $request ) {
	$tmdb   = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $request['tmdb'] ) : (string) (int) $request['tmdb'];
	$ensure = rest_sanitize_boolean( $request->get_param( 'ensure' ) );
	if ( $tmdb === '' ) {
		return new WP_Error( 'abh_bad_request', 'Invalid TMDB id.', array( 'status' => 400 ) );
	}
	$post_id = $ensure ? abh_rest_ensure_movie_id( $tmdb ) : abh_rest_find_movie_id( $tmdb );
	if ( ! $post_id ) {
		return new WP_Error(
			'abh_not_found',
			$ensure ? 'Could not load that movie.' : 'Movie not found.',
			array( 'status' => 404 )
		);
	}
	return abh_rest_movie_response( $post_id );
}

function abh_rest_ensure_movie( $request ) {
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $request['tmdb'] ) : (string) (int) $request['tmdb'];
	if ( $tmdb === '' ) {
		return new WP_Error( 'abh_bad_request', 'Invalid TMDB id.', array( 'status' => 400 ) );
	}
	$post_id = abh_rest_ensure_movie_id( $tmdb );
	if ( ! $post_id ) {
		return new WP_Error( 'abh_not_found', 'Could not load that movie.', array( 'status' => 404 ) );
	}
	return abh_rest_movie_response( $post_id );
}

function abh_rest_library_form_ready() {
	return function_exists( 'abh_library_table_ready' ) && abh_library_table_ready();
}

function abh_rest_is_watched_value( $value ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $item ) {
			if ( stripos( (string) $item, 'Watched' ) !== false ) {
				return true;
			}
		}
		return false;
	}
	return stripos( (string) $value, 'Watched' ) !== false;
}

function abh_rest_library_lookup( $entry_id ) {
	$entry_id = (int) $entry_id;
	if ( $entry_id < 1 || ! function_exists( 'abh_library_get' ) ) {
		return null;
	}
	$row = abh_library_get( $entry_id );
	if ( $row ) {
		return $row;
	}
	return null;
}

function abh_rest_own_library_entry( $entry_id ) {
	$row = abh_rest_library_lookup( $entry_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.', array( 'status' => 404 ) );
	}
	if ( (int) $row['user_id'] !== get_current_user_id() ) {
		return new WP_Error( 'abh_forbidden', 'Not found.', array( 'status' => 403 ) );
	}
	return function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $row ) : $row;
}

function abh_rest_list_library( $request ) {
	if ( ! abh_rest_library_form_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Library is unavailable.', array( 'status' => 503 ) );
	}
	$page = max( 1, (int) $request->get_param( 'page' ) );
	$per  = (int) $request->get_param( 'per_page' );
	$per  = $per > 0 ? min( 100, $per ) : 50;
	$watched = (string) $request->get_param( 'watched' );
	if ( $watched !== '1' && $watched !== '0' ) {
		$watched = '';
	}
	$data = abh_library_query(
		array(
			'user_id'  => get_current_user_id(),
			'sort'     => 'recent',
			'page'     => $page,
			'per_page' => $per,
			'q'        => (string) $request->get_param( 'q' ),
			'watched'  => $watched,
		)
	);
	$items = array();
	foreach ( $data['items'] as $row ) {
		$items[] = abh_library_item_payload( $row );
	}
	$response = rest_ensure_response( $items );
	$response->header( 'X-WP-Total', (string) $data['total'] );
	$response->header( 'X-WP-TotalPages', (string) $data['pages'] );
	return $response;
}

function abh_rest_get_library_entry( $request ) {
	if ( ! abh_rest_library_form_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Library is unavailable.', array( 'status' => 503 ) );
	}
	$entry = abh_rest_own_library_entry( $request['entry_id'] );
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	return rest_ensure_response( abh_library_item_payload( $entry ) );
}

function abh_rest_sanitize_rating( $value ) {
	if ( $value === null || $value === '' ) {
		return '';
	}
	if ( is_bool( $value ) ) {
		return new WP_Error( 'abh_bad_request', 'Invalid rating.', array( 'status' => 400 ) );
	}
	$rating = (string) (int) $value;
	if ( ! preg_match( '/^[1-5]$/', $rating ) ) {
		return new WP_Error( 'abh_bad_request', 'Rating must be 1–5.', array( 'status' => 400 ) );
	}
	return $rating;
}

function abh_rest_sanitize_notes( $value ) {
	if ( function_exists( 'abh_library_sanitize_notes' ) ) {
		return abh_library_sanitize_notes( $value );
	}
	$notes = sanitize_textarea_field( is_string( $value ) ? $value : (string) $value );
	if ( function_exists( 'abh_unwrap_notes' ) ) {
		$notes = abh_unwrap_notes( $notes );
	}
	if ( strlen( $notes ) > 4000 ) {
		$notes = substr( $notes, 0, 4000 );
	}
	return $notes;
}

function abh_rest_sanitize_formats( $value ) {
	if ( function_exists( 'abh_library_normalize_formats' ) ) {
		return abh_library_normalize_formats( $value );
	}
	if ( ! is_array( $value ) ) {
		return array();
	}
	$out = array();
	foreach ( $value as $item ) {
		$item = trim( wp_strip_all_tags( (string) $item ) );
		if ( $item !== '' ) {
			$out[] = $item;
		}
	}
	return $out;
}

function abh_rest_add_library( $request ) {
	if ( ! abh_rest_library_form_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Library is unavailable.', array( 'status' => 503 ) );
	}
	$raw  = $request->get_param( 'tmdb_id' );
	if ( $raw === null || $raw === '' ) {
		$raw = $request->get_param( 'tmdb' );
	}
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $raw ) : (string) (int) $raw;
	if ( $tmdb === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing tmdb_id.', array( 'status' => 400 ) );
	}
	$existing = abh_library_get_by_tmdb( get_current_user_id(), $tmdb );
	if ( $existing ) {
		return rest_ensure_response( abh_library_item_payload( $existing ) );
	}
	$post_id = abh_rest_ensure_movie_id( $tmdb );
	if ( ! $post_id ) {
		return new WP_Error( 'abh_not_found', 'Could not load that movie.', array( 'status' => 404 ) );
	}
	$data = array(
		'tmdb_id'       => $tmdb,
		'movie_post_id' => $post_id,
	);
	if ( $request->has_param( 'rating' ) ) {
		$rating = abh_rest_sanitize_rating( $request->get_param( 'rating' ) );
		if ( is_wp_error( $rating ) ) {
			return $rating;
		}
		$data['rating'] = $rating;
	}
	if ( $request->has_param( 'notes' ) ) {
		$data['notes'] = abh_rest_sanitize_notes( $request->get_param( 'notes' ) );
	}
	if ( $request->has_param( 'watched' ) ) {
		$data['watched'] = rest_sanitize_boolean( $request->get_param( 'watched' ) );
	}
	if ( $request->has_param( 'viewings' ) ) {
		$data['viewings'] = $request->get_param( 'viewings' );
	}
	if ( $request->has_param( 'watched_at' ) ) {
		$data['watched_at'] = $request->get_param( 'watched_at' );
	}
	if ( $request->has_param( 'formats' ) ) {
		$data['formats'] = abh_rest_sanitize_formats( $request->get_param( 'formats' ) );
	}
	$row = abh_library_save( get_current_user_id(), $data );
	if ( is_wp_error( $row ) ) {
		return new WP_Error( 'abh_create_failed', $row->get_error_message(), array( 'status' => 500 ) );
	}
	$response = rest_ensure_response( abh_library_item_payload( $row ) );
	$response->set_status( 201 );
	return $response;
}

function abh_rest_update_library_entry( $request ) {
	if ( ! abh_rest_library_form_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Library is unavailable.', array( 'status' => 503 ) );
	}
	$entry = abh_rest_own_library_entry( $request['entry_id'] );
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	$data    = array( 'tmdb_id' => $entry['tmdb_id'] );
	$changed = false;
	if ( $request->has_param( 'rating' ) ) {
		$rating = abh_rest_sanitize_rating( $request->get_param( 'rating' ) );
		if ( is_wp_error( $rating ) ) {
			return $rating;
		}
		$data['rating'] = $rating;
		$changed        = true;
	}
	if ( $request->has_param( 'notes' ) ) {
		$data['notes'] = abh_rest_sanitize_notes( $request->get_param( 'notes' ) );
		$changed       = true;
	}
	if ( $request->has_param( 'watched' ) ) {
		$data['watched'] = rest_sanitize_boolean( $request->get_param( 'watched' ) );
		$changed         = true;
	}
	if ( $request->has_param( 'viewings' ) ) {
		$data['viewings'] = $request->get_param( 'viewings' );
		$changed          = true;
	}
	if ( $request->has_param( 'watched_at' ) ) {
		$data['watched_at'] = $request->get_param( 'watched_at' );
		$changed            = true;
	}
	if ( $request->has_param( 'formats' ) ) {
		$data['formats'] = abh_rest_sanitize_formats( $request->get_param( 'formats' ) );
		$changed         = true;
	}
	if ( ! $changed ) {
		return new WP_Error( 'abh_bad_request', 'Nothing to update.', array( 'status' => 400 ) );
	}
	$row = abh_library_save( get_current_user_id(), $data );
	if ( is_wp_error( $row ) ) {
		return $row;
	}
	return rest_ensure_response( abh_library_item_payload( $row ) );
}

function abh_rest_delete_library_entry( $request ) {
	if ( ! abh_rest_library_form_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Library is unavailable.', array( 'status' => 503 ) );
	}
	$entry = abh_rest_own_library_entry( $request['entry_id'] );
	if ( is_wp_error( $entry ) ) {
		return $entry;
	}
	$ok = abh_library_delete_row( (int) $entry['id'], get_current_user_id() );
	if ( is_wp_error( $ok ) ) {
		return new WP_Error( 'abh_delete_failed', 'Could not remove from library.', array( 'status' => 500 ) );
	}
	return rest_ensure_response(
		array(
			'deleted'  => true,
			'entry_id' => (int) $entry['id'],
		)
	);
}

add_action(
	'rest_api_init',
	function () {
		$ns = abh_rest_namespace();
		register_rest_route(
			$ns,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'abh_rest_search',
				'permission_callback' => 'abh_rest_public_permission',
				'args'                => array(
					'query' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'year'  => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/collection',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'abh_rest_search_collection',
				'permission_callback' => 'abh_rest_require_login',
				'args'                => array(
					'query'    => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'q'        => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'per_page' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 8,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/featured',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'abh_rest_featured_movies',
				'permission_callback' => 'abh_rest_public_permission',
				'args'                => array(
					'query'    => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'per_page' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 8,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/movies/(?P<tmdb>[0-9]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'abh_rest_get_movie',
				'permission_callback' => 'abh_rest_public_permission',
				'args'                => array(
					'tmdb'   => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'ensure' => array(
						'required'          => false,
						'type'              => 'boolean',
						'default'           => false,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/movies/(?P<tmdb>[0-9]+)/ensure',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => 'abh_rest_ensure_movie',
				'permission_callback' => 'abh_rest_public_permission',
				'args'                => array(
					'tmdb' => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/library',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => 'abh_rest_list_library',
					'permission_callback' => 'abh_rest_require_login',
					'args'                => array(
						'page'     => array(
							'required'          => false,
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'required'          => false,
							'type'              => 'integer',
							'default'           => 50,
							'sanitize_callback' => 'absint',
						),
						'q'        => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'watched'  => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => 'abh_rest_add_library',
					'permission_callback' => 'abh_rest_require_login',
					'args'                => array(
						'tmdb_id' => array(
							'required'          => false,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'tmdb'    => array(
							'required'          => false,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'rating'  => array(
							'required' => false,
						),
						'notes'   => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'watched' => array(
							'required' => false,
							'type'     => 'boolean',
						),
						'viewings' => array(
							'required' => false,
						),
						'watched_at' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'formats' => array(
							'required' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/library/(?P<entry_id>[0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => 'abh_rest_get_library_entry',
					'permission_callback' => 'abh_rest_require_login',
					'args'                => array(
						'entry_id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => array( 'PATCH', 'PUT' ),
					'callback'            => 'abh_rest_update_library_entry',
					'permission_callback' => 'abh_rest_require_login',
					'args'                => array(
						'entry_id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'rating'   => array(
							'required' => false,
						),
						'notes'    => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
						'watched'  => array(
							'required' => false,
							'type'     => 'boolean',
						),
						'viewings' => array(
							'required' => false,
						),
						'watched_at' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'formats'  => array(
							'required' => false,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => 'abh_rest_delete_library_entry',
					'permission_callback' => 'abh_rest_require_login',
					'args'                => array(
						'entry_id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}
);
