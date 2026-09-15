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
	$poster = '';
	if ( function_exists( 'abh_movie_poster_source_url' ) ) {
		$poster = abh_movie_poster_source_url( $post_id );
	}
	if ( $poster === '' ) {
		$thumb = get_the_post_thumbnail_url( $post_id, 'medium' );
		$poster = is_string( $thumb ) ? $thumb : '';
	}
	$editorial = '';
	if ( function_exists( 'abh_movie_editorial' ) ) {
		$editorial = abh_movie_editorial( $post_id );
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
	$path = is_string( $path ) ? trim( $path ) : '';
	if ( $path === '' ) {
		return '';
	}
	if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
		return esc_url_raw( $path );
	}
	return esc_url_raw( 'https://image.tmdb.org/t/p/w500' . $path );
}

function abh_rest_search( $request ) {
	$query = trim( (string) $request->get_param( 'query' ) );
	if ( $query === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing query.', array( 'status' => 400 ) );
	}
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return new WP_Error( 'abh_tmdb_unavailable', 'Movie search is unavailable.', array( 'status' => 503 ) );
	}
	if ( ! function_exists( 'abh_tmdb_get_json' ) ) {
		return new WP_Error( 'abh_tmdb_unavailable', 'Movie search is unavailable.', array( 'status' => 503 ) );
	}
	$year = preg_replace( '/[^0-9]/', '', (string) $request->get_param( 'year' ) );
	$year = strlen( $year ) === 4 ? $year : '';
	$args = array(
		'query'         => $query,
		'include_adult' => 'false',
	);
	if ( $year !== '' ) {
		$args['year'] = $year;
	}
	$cache_key = 'abh_rest_search_' . md5( $query . '|' . $year );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return rest_ensure_response( $cached );
	}
	$data = abh_tmdb_get_json( 'search/movie', $args );
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'abh_tmdb_error', 'Could not search movies.', array( 'status' => 502 ) );
	}
	$out = array();
	foreach ( array_slice( isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array(), 0, 20 ) as $row ) {
		if ( ! is_array( $row ) || empty( $row['id'] ) ) {
			continue;
		}
		$path = isset( $row['poster_path'] ) ? (string) $row['poster_path'] : '';
		$rd   = isset( $row['release_date'] ) ? (string) $row['release_date'] : '';
		$out[] = array(
			'id'          => (int) $row['id'],
			'title'       => isset( $row['title'] ) ? (string) $row['title'] : '',
			'year'        => $rd !== '' ? substr( $rd, 0, 4 ) : '',
			'poster_path' => $path,
			'poster_url'  => abh_rest_tmdb_poster_url( $path ),
		);
	}
	set_transient( $cache_key, $out, 10 * MINUTE_IN_SECONDS );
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

function abh_rest_library_meta( $entry, $key ) {
	$fid = abh_frm_field_id( $key );
	if ( ! $fid || ! isset( $entry->metas[ $fid ] ) ) {
		return '';
	}
	return maybe_unserialize( $entry->metas[ $fid ] );
}

function abh_rest_library_tmdb( $entry ) {
	$raw = abh_rest_library_meta( $entry, 'n64z' );
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $raw ) : preg_replace( '/[^0-9]/', '', (string) $raw );
	if ( $tmdb !== '' ) {
		return $tmdb;
	}
	if ( function_exists( 'abh_library_entry_tmdb' ) ) {
		return abh_library_entry_tmdb( (int) $entry->id, $entry );
	}
	$url = abh_rest_library_meta( $entry, 'zl6lj2' );
	return function_exists( 'abh_tmdb_from_movie_path' ) ? abh_tmdb_from_movie_path( is_string( $url ) ? $url : '' ) : '';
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

function abh_rest_notes_text( $value ) {
	if ( function_exists( 'abh_unwrap_notes' ) ) {
		return abh_unwrap_notes( is_string( $value ) ? $value : (string) $value );
	}
	return trim( wp_strip_all_tags( (string) $value ) );
}

function abh_rest_library_item_from_map( $entry_id, $row, $created_at = '' ) {
	$tmdb = '';
	if ( ! empty( $row['tmdb'] ) ) {
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $row['tmdb'] ) : preg_replace( '/[^0-9]/', '', (string) $row['tmdb'] );
	}
	if ( $tmdb === '' && ! empty( $row['url'] ) && function_exists( 'abh_tmdb_from_movie_path' ) ) {
		$tmdb = abh_tmdb_from_movie_path( (string) $row['url'] );
	}
	$rating = isset( $row['rating'] ) ? trim( (string) $row['rating'] ) : '';
	$rating = preg_match( '/^[1-5]$/', $rating ) ? (int) $rating : null;
	$permalink = '';
	if ( $tmdb !== '' ) {
		$permalink = home_url( user_trailingslashit( 'movie/' . $tmdb ) );
	} elseif ( ! empty( $row['url'] ) ) {
		$path = (string) $row['url'];
		$permalink = ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) ? $path : home_url( $path );
	}
	return array(
		'entry_id'   => (int) $entry_id,
		'tmdb'       => $tmdb !== '' ? (int) $tmdb : 0,
		'title'      => isset( $row['title'] ) ? (string) $row['title'] : '',
		'year'       => isset( $row['year'] ) ? (string) $row['year'] : '',
		'poster'     => isset( $row['poster'] ) ? (string) $row['poster'] : '',
		'permalink'  => $permalink,
		'rating'     => $rating,
		'notes'      => abh_rest_notes_text( isset( $row['notes'] ) ? $row['notes'] : '' ),
		'watched'    => abh_rest_is_watched_value( isset( $row['watched'] ) ? $row['watched'] : '' ),
		'created_at' => $created_at,
	);
}

function abh_rest_library_item_from_entry( $entry ) {
	$watched = abh_rest_library_meta( $entry, 'lfov1' );
	$row     = array(
		'tmdb'    => abh_rest_library_meta( $entry, 'n64z' ),
		'url'     => abh_rest_library_meta( $entry, 'zl6lj2' ),
		'title'   => abh_rest_library_meta( $entry, 'tzsf2' ),
		'year'    => abh_rest_library_meta( $entry, 'v0y1r' ),
		'poster'  => abh_rest_library_meta( $entry, 'xyeb92' ),
		'rating'  => abh_rest_library_meta( $entry, 'je8io' ),
		'notes'   => abh_rest_library_meta( $entry, 't0fci' ),
		'watched' => $watched,
	);
	$created = isset( $entry->created_at ) ? (string) $entry->created_at : '';
	return abh_rest_library_item_from_map( $entry->id, $row, $created );
}

function abh_rest_own_library_entry( $entry_id ) {
	$entry_id = (int) $entry_id;
	if ( $entry_id < 1 || ! function_exists( 'abh_library_get' ) ) {
		return new WP_Error( 'abh_not_found', 'Not found.', array( 'status' => 404 ) );
	}
	$row = abh_library_enrich( abh_library_get( $entry_id, get_current_user_id() ) );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.', array( 'status' => 404 ) );
	}
	return $row;
}

function abh_rest_library_entry_ids_for_tmdb( $tmdb_id ) {
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : (string) (int) $tmdb_id;
	if ( $tmdb_id === '' || ! is_user_logged_in() ) {
		return array();
	}
	$path = '/movie/' . $tmdb_id . '/';
	if ( function_exists( 'abh_library_entry_ids_for_path' ) ) {
		$ids = abh_library_entry_ids_for_path( $path );
		if ( $ids ) {
			return $ids;
		}
	}
	global $wpdb;
	$tmdb_field = (int) abh_frm_field_id( 'n64z' );
	if ( ! $tmdb_field ) {
		return array();
	}
	$sql = "SELECT e.id FROM {$wpdb->prefix}frm_items e INNER JOIN {$wpdb->prefix}frm_item_metas m ON m.item_id = e.id AND m.field_id = %d WHERE e.form_id = %d AND e.user_id = %d AND e.is_draft = 0 AND m.meta_value = %s";
	return array_map(
		'intval',
		(array) $wpdb->get_col(
			$wpdb->prepare(
				$sql,
				$tmdb_field,
				abh_frm_form_id( 'saved-movies-form' ),
				get_current_user_id(),
				$tmdb_id
			)
		)
	);
}

function abh_rest_list_library( $request ) {
	if ( ! abh_rest_library_form_ready() ) {
		return new WP_Error( 'abh_unavailable', 'Library is unavailable.', array( 'status' => 503 ) );
	}
	$page = max( 1, (int) $request->get_param( 'page' ) );
	$per  = (int) $request->get_param( 'per_page' );
	$per  = $per > 0 ? min( 100, $per ) : 50;
	$data = abh_library_query(
		array(
			'user_id'  => get_current_user_id(),
			'sort'     => 'recent',
			'page'     => $page,
			'per_page' => $per,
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
	$notes = is_string( $value ) ? $value : (string) $value;
	$notes = sanitize_textarea_field( $notes );
	if ( function_exists( 'abh_unwrap_notes' ) ) {
		$notes = abh_unwrap_notes( $notes );
	}
	if ( strlen( $notes ) > 1000 ) {
		$notes = substr( $notes, 0, 1000 );
	}
	return $notes;
}

function abh_rest_library_item_meta_for_movie( $post_id, $tmdb_id, $extra = array() ) {
	$post_id = (int) $post_id;
	$title   = trim( (string) get_post_meta( $post_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = trim( wp_strip_all_tags( get_the_title( $post_id ) ) );
	}
	$year = trim( (string) get_post_meta( $post_id, 'cf_release_year', true ) );
	$date = trim( (string) get_post_meta( $post_id, 'cf_release_date', true ) );
	if ( $year === '' && $date !== '' ) {
		$year = substr( $date, 0, 4 );
	}
	$poster = function_exists( 'abh_movie_poster_source_url' ) ? abh_movie_poster_source_url( $post_id ) : '';
	$meta   = array();
	$map    = array(
		'tzsf2'  => $title,
		'v0y1r'  => $year,
		'kcpb52' => $date,
		'xyeb92' => $poster,
		'n64z'   => $tmdb_id,
		'zl6lj2' => '/movie/' . $tmdb_id . '/',
		'3fwyg2' => (string) get_current_user_id(),
	);
	foreach ( $map as $key => $value ) {
		$fid = (int) abh_frm_field_id( $key );
		if ( $fid && $value !== '' ) {
			$meta[ $fid ] = $value;
		}
	}
	if ( array_key_exists( 'rating', $extra ) && $extra['rating'] !== '' ) {
		$fid = (int) abh_frm_field_id( 'je8io' );
		if ( $fid ) {
			$meta[ $fid ] = $extra['rating'];
		}
	}
	if ( array_key_exists( 'notes', $extra ) && $extra['notes'] !== '' ) {
		$fid = (int) abh_frm_field_id( 't0fci' );
		if ( $fid ) {
			$meta[ $fid ] = $extra['notes'];
		}
	}
	if ( ! empty( $extra['watched'] ) ) {
		$fid = (int) abh_frm_field_id( 'lfov1' );
		if ( $fid ) {
			$meta[ $fid ] = array( 'Watched' );
		}
	}
	return $meta;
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
	if ( $request->has_param( 'formats' ) ) {
		$data['formats'] = $request->get_param( 'formats' );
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
	if ( $request->has_param( 'formats' ) ) {
		$data['formats'] = $request->get_param( 'formats' );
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
