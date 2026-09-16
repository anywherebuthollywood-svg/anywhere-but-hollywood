<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal library store. Replaces Formidable form 12 (Saved Movies) for
 * reads/writes. Form 12 entries stay in frm_items as backup.
 *
 * Field map from form 12:
 *   n64z / 284   cf_tmdb_id
 *   zl6lj2 / 286 Movie Detail Page URL
 *   tzsf2 / 292  Title (display via movie CPT)
 *   v0y1r / 291  Release Year (display via movie CPT)
 *   xyeb92 / 249 poster_url (display via movie CPT)
 *   kcpb52 / 265 cf_release_date (sort via movie CPT)
 *   je8io / 316  Star Rating
 *   t0fci / 314  Notes
 *   lfov1 / 313  Watched checkbox
 *   vc4fh / 350  Format checkbox
 */
define( 'ABH_LIBRARY_DB_VERSION', 1 );

function abh_library_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_library';
}

function abh_library_format_choices() {
	return array(
		'Theatrical',
		'DVD',
		'Blu-Ray',
		'4K UHD',
		'Digital File',
		'Streaming',
		'Broadcast/Cable',
		'Other',
	);
}

function abh_library_table_ready() {
	global $wpdb;
	$table = abh_library_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return $found === $table;
}

function abh_library_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_library_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		tmdb_id varchar(20) NOT NULL,
		movie_post_id bigint(20) unsigned DEFAULT NULL,
		frm_entry_id bigint(20) unsigned DEFAULT NULL,
		rating tinyint(3) unsigned DEFAULT NULL,
		notes text,
		watched tinyint(1) NOT NULL DEFAULT 0,
		formats longtext,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY user_tmdb (user_id, tmdb_id),
		UNIQUE KEY frm_entry_id (frm_entry_id),
		KEY tmdb_id (tmdb_id),
		KEY user_id (user_id)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'abh_library_db_version', ABH_LIBRARY_DB_VERSION, true );
	if ( ! get_option( 'abh_library_rewrites_flushed' ) ) {
		flush_rewrite_rules( false );
		update_option( 'abh_library_rewrites_flushed', 1, true );
	}
	return abh_library_table_ready();
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_library_db_version', 0 ) < ABH_LIBRARY_DB_VERSION ) {
			abh_library_install_table();
		}
	},
	1
);

function abh_library_standard_formats() {
	return array_values( array_diff( abh_library_format_choices(), array( 'Other' ) ) );
}

function abh_library_other_format_text( $formats ) {
	$standard = array_flip( abh_library_standard_formats() );
	foreach ( (array) $formats as $item ) {
		$item = trim( wp_strip_all_tags( (string) $item ) );
		if ( $item === '' || $item === 'Other' || $item === 'other_6' || isset( $standard[ $item ] ) ) {
			continue;
		}
		return $item;
	}
	return '';
}

function abh_library_normalize_formats( $value ) {
	$items = array();
	if ( is_string( $value ) && $value !== '' ) {
		$try = json_decode( $value, true );
		if ( is_array( $try ) ) {
			$value = $try;
		} else {
			$try = maybe_unserialize( $value );
			$value = is_array( $try ) ? $try : array_map( 'trim', explode( ',', wp_strip_all_tags( $value ) ) );
		}
	}
	if ( ! is_array( $value ) ) {
		return array();
	}
	$standard  = array_flip( abh_library_standard_formats() );
	$chosen    = array();
	$other     = '';
	$has_other = false;
	foreach ( $value as $item ) {
		$item = trim( wp_strip_all_tags( (string) $item ) );
		if ( $item === '' || $item === 'other_6' ) {
			continue;
		}
		if ( $item === 'Other' ) {
			$has_other = true;
			continue;
		}
		if ( isset( $standard[ $item ] ) ) {
			$chosen[] = $item;
			continue;
		}
		$other     = $item;
		$has_other = true;
	}
	if ( $other !== '' ) {
		$chosen[] = $other;
	} elseif ( $has_other ) {
		$chosen[] = 'Other';
	}
	return array_values( array_unique( $chosen ) );
}

function abh_library_formats_json( $value ) {
	$items = abh_library_normalize_formats( $value );
	return wp_json_encode( $items );
}

function abh_library_is_watched_value( $value ) {
	if ( is_bool( $value ) || is_int( $value ) ) {
		return (bool) $value;
	}
	if ( is_string( $value ) && ( $value === '1' || strtolower( $value ) === 'true' ) ) {
		return true;
	}
	if ( function_exists( 'abh_rest_is_watched_value' ) ) {
		return abh_rest_is_watched_value( $value );
	}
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

function abh_library_sanitize_rating( $value ) {
	if ( $value === null || $value === '' ) {
		return null;
	}
	$rating = (int) $value;
	return ( $rating >= 1 && $rating <= 5 ) ? $rating : null;
}

function abh_library_sanitize_notes( $value ) {
	$notes = sanitize_textarea_field( is_string( $value ) ? $value : (string) $value );
	if ( function_exists( 'abh_unwrap_notes' ) ) {
		$notes = abh_unwrap_notes( $notes );
	}
	if ( strlen( $notes ) > 1000 ) {
		$notes = substr( $notes, 0, 1000 );
	}
	return $notes;
}

function abh_library_decode_row( $row ) {
	if ( ! $row ) {
		return null;
	}
	$row             = (array) $row;
	$row['id']       = (int) $row['id'];
	$row['user_id']  = (int) $row['user_id'];
	$row['tmdb_id']  = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $row['tmdb_id'] ) : preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] );
	$row['movie_post_id'] = ! empty( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$row['frm_entry_id']  = ! empty( $row['frm_entry_id'] ) ? (int) $row['frm_entry_id'] : 0;
	$row['rating']   = abh_library_sanitize_rating( isset( $row['rating'] ) ? $row['rating'] : null );
	$row['notes']    = isset( $row['notes'] ) ? (string) $row['notes'] : '';
	$row['watched']  = ! empty( $row['watched'] ) ? 1 : 0;
	$row['formats']  = abh_library_normalize_formats( isset( $row['formats'] ) ? $row['formats'] : array() );
	return $row;
}

function abh_library_get( $id, $user_id = 0 ) {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return null;
	}
	$id = (int) $id;
	if ( $id < 1 ) {
		return null;
	}
	if ( $user_id > 0 ) {
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . abh_library_table() . ' WHERE id = %d AND user_id = %d LIMIT 1',
				$id,
				$user_id
			),
			ARRAY_A
		);
	} else {
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . abh_library_table() . ' WHERE id = %d LIMIT 1',
				$id
			),
			ARRAY_A
		);
	}
	return abh_library_decode_row( $row );
}

function abh_library_get_by_tmdb( $user_id, $tmdb_id ) {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return null;
	}
	$user_id = (int) $user_id;
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $user_id < 1 || $tmdb_id === '' ) {
		return null;
	}
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT * FROM ' . abh_library_table() . ' WHERE user_id = %d AND tmdb_id = %s LIMIT 1',
			$user_id,
			$tmdb_id
		),
		ARRAY_A
	);
	return abh_library_decode_row( $row );
}

function abh_library_ids_for_tmdb( $user_id, $tmdb_id ) {
	$row = abh_library_get_by_tmdb( $user_id, $tmdb_id );
	return $row ? array( (int) $row['id'] ) : array();
}

function abh_library_tmdb_from_path( $path ) {
	$path = (string) $path;
	if ( function_exists( 'abh_tmdb_from_movie_path' ) ) {
		$tmdb = abh_tmdb_from_movie_path( $path );
		if ( $tmdb !== '' ) {
			return $tmdb;
		}
	} elseif ( preg_match( '#/movie/([0-9]+)#', $path, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '#/entry/([0-9]+)#', $path, $m ) && is_user_logged_in() ) {
		$row = abh_library_get( (int) $m[1], get_current_user_id() );
		return $row && ! empty( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	}
	return '';
}

function abh_library_resolve_movie_post_id( $tmdb_id ) {
	if ( function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		return (int) abh_movie_post_id_from_tmdb( $tmdb_id );
	}
	$by_path = get_page_by_path( $tmdb_id, OBJECT, 'movie' );
	return $by_path ? (int) $by_path->ID : 0;
}

function abh_library_save( $user_id, $data ) {
	global $wpdb;
	if ( ! abh_library_table_ready() && ! abh_library_install_table() ) {
		return new WP_Error( 'abh_library_table', 'Library table is unavailable.' );
	}
	$user_id = (int) $user_id;
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( isset( $data['tmdb_id'] ) ? $data['tmdb_id'] : '' ) : preg_replace( '/[^0-9]/', '', (string) ( isset( $data['tmdb_id'] ) ? $data['tmdb_id'] : '' ) );
	if ( $user_id < 1 || $tmdb_id === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing user or TMDB id.' );
	}
	$now     = current_time( 'mysql' );
	$existing = abh_library_get_by_tmdb( $user_id, $tmdb_id );
	$post_id  = isset( $data['movie_post_id'] ) ? (int) $data['movie_post_id'] : 0;
	if ( $post_id < 1 ) {
		$post_id = abh_library_resolve_movie_post_id( $tmdb_id );
	}
	$row = array(
		'user_id'        => $user_id,
		'tmdb_id'        => $tmdb_id,
		'movie_post_id'  => $post_id ? $post_id : null,
		'rating'         => array_key_exists( 'rating', $data ) ? abh_library_sanitize_rating( $data['rating'] ) : ( $existing ? $existing['rating'] : null ),
		'notes'          => array_key_exists( 'notes', $data ) ? abh_library_sanitize_notes( $data['notes'] ) : ( $existing ? $existing['notes'] : '' ),
		'watched'        => array_key_exists( 'watched', $data ) ? ( abh_library_is_watched_value( $data['watched'] ) ? 1 : 0 ) : ( $existing ? (int) $existing['watched'] : 0 ),
		'formats'        => array_key_exists( 'formats', $data ) ? abh_library_formats_json( $data['formats'] ) : ( $existing ? abh_library_formats_json( $existing['formats'] ) : '[]' ),
		'updated_at'     => $now,
	);
	if ( ! empty( $data['frm_entry_id'] ) ) {
		$row['frm_entry_id'] = (int) $data['frm_entry_id'];
	}
	if ( $existing ) {
		$ok = $wpdb->update(
			abh_library_table(),
			$row,
			array(
				'id' => (int) $existing['id'],
			)
		);
		if ( false === $ok ) {
			$err = $wpdb->last_error ? $wpdb->last_error : 'Could not save journal.';
			error_log( 'abh_library_save update failed: ' . $err );
			return new WP_Error( 'abh_update_failed', $err );
		}
		$id = (int) $existing['id'];
	} else {
		$row['created_at'] = ! empty( $data['created_at'] ) ? $data['created_at'] : $now;
		if ( empty( $row['frm_entry_id'] ) ) {
			unset( $row['frm_entry_id'] );
		}
		$ok = $wpdb->insert( abh_library_table(), $row );
		if ( ! $ok ) {
			$again = abh_library_get_by_tmdb( $user_id, $tmdb_id );
			if ( $again ) {
				return $again;
			}
			return new WP_Error( 'abh_create_failed', $wpdb->last_error ? $wpdb->last_error : 'Could not add to library.' );
		}
		$id = (int) $wpdb->insert_id;
	}
	if ( function_exists( 'abh_refresh_movie_avg_rating' ) ) {
		abh_refresh_movie_avg_rating( $tmdb_id );
	}
	return abh_library_get( $id );
}

function abh_library_delete_row( $id, $user_id = 0 ) {
	global $wpdb;
	$row = abh_library_get( $id, $user_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.' );
	}
	$wpdb->delete( abh_library_table(), array( 'id' => (int) $row['id'] ), array( '%d' ) );
	if ( function_exists( 'abh_refresh_movie_avg_rating' ) && $row['tmdb_id'] !== '' ) {
		abh_refresh_movie_avg_rating( $row['tmdb_id'] );
	}
	return $row;
}

function abh_library_delete_for_tmdb( $user_id, $tmdb_id ) {
	$row = abh_library_get_by_tmdb( $user_id, $tmdb_id );
	if ( ! $row ) {
		return 0;
	}
	abh_library_delete_row( $row['id'], $user_id );
	return 1;
}

function abh_library_movie_display( $tmdb_id, $post_id = 0 ) {
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	$post_id = (int) $post_id;
	if ( $post_id < 1 && $tmdb_id !== '' ) {
		$post_id = abh_library_resolve_movie_post_id( $tmdb_id );
	}
	$title = '';
	$year  = '';
	$date  = '';
	$poster = '';
	$permalink = $tmdb_id !== '' ? home_url( user_trailingslashit( 'movie/' . $tmdb_id ) ) : '';
	if ( $post_id ) {
		$title = trim( (string) get_post_meta( $post_id, 'cf_movie_name', true ) );
		if ( $title === '' ) {
			$title = trim( wp_strip_all_tags( get_the_title( $post_id ) ) );
		}
		$year = trim( (string) get_post_meta( $post_id, 'cf_release_year', true ) );
		$date = trim( (string) get_post_meta( $post_id, 'cf_release_date', true ) );
		if ( $year === '' && $date !== '' ) {
			$year = substr( $date, 0, 4 );
		}
		if ( function_exists( 'abh_movie_poster_source_url' ) ) {
			$poster = abh_movie_poster_source_url( $post_id );
		}
		if ( $poster === '' ) {
			$thumb = get_the_post_thumbnail_url( $post_id, 'medium' );
			$poster = is_string( $thumb ) ? $thumb : (string) get_post_meta( $post_id, 'cf_poster_url', true );
		}
		$link = get_permalink( $post_id );
		if ( $link ) {
			$permalink = $link;
		}
	}
	return array(
		'title'     => $title,
		'year'      => $year,
		'date'      => $date,
		'poster'    => $poster,
		'permalink' => $permalink,
		'post_id'   => $post_id,
	);
}

function abh_library_enrich( $row ) {
	$row = abh_library_decode_row( $row );
	if ( ! $row ) {
		return null;
	}
	$display = abh_library_movie_display( $row['tmdb_id'], $row['movie_post_id'] );
	$row['title']     = $display['title'];
	$row['year']      = $display['year'];
	$row['date']      = $display['date'];
	$row['poster']    = $display['poster'];
	$row['permalink'] = $display['permalink'];
	if ( $display['post_id'] && ! $row['movie_post_id'] ) {
		$row['movie_post_id'] = $display['post_id'];
	}
	return $row;
}

function abh_library_item_payload( $row ) {
	$row = is_array( $row ) && isset( $row['title'] ) ? $row : abh_library_enrich( $row );
	if ( ! $row ) {
		return null;
	}
	return array(
		'entry_id'   => (int) $row['id'],
		'tmdb'       => $row['tmdb_id'] !== '' ? (int) $row['tmdb_id'] : 0,
		'title'      => isset( $row['title'] ) ? (string) $row['title'] : '',
		'year'       => isset( $row['year'] ) ? (string) $row['year'] : '',
		'poster'     => isset( $row['poster'] ) ? (string) $row['poster'] : '',
		'permalink'  => isset( $row['permalink'] ) ? (string) $row['permalink'] : '',
		'entry_url'  => function_exists( 'abh_library_entry_url' ) ? abh_library_entry_url( $row['id'] ) : '',
		'rating'     => $row['rating'],
		'notes'      => function_exists( 'abh_unwrap_notes' ) ? abh_unwrap_notes( $row['notes'] ) : $row['notes'],
		'watched'    => ! empty( $row['watched'] ),
		'formats'    => $row['formats'],
		'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
	);
}

function abh_library_query_args( $args = array() ) {
	$defaults = array(
		'user_id'   => 0,
		'q'         => '',
		'watched'   => '',
		'sort'      => 'recent',
		'page'      => 1,
		'per_page'  => 48,
		'count_only'=> false,
	);
	$args = array_merge( $defaults, is_array( $args ) ? $args : array() );
	$args['user_id']  = (int) $args['user_id'];
	$args['page']     = max( 1, (int) $args['page'] );
	$args['per_page'] = max( 1, min( 200, (int) $args['per_page'] ) );
	$args['sort']     = sanitize_title( (string) $args['sort'] );
	if ( $args['sort'] === '' ) {
		$args['sort'] = 'recent';
	}
	return $args;
}

function abh_library_query( $args = array() ) {
	global $wpdb;
	$empty = array(
		'items' => array(),
		'total' => 0,
		'pages' => 0,
		'page'  => 1,
	);
	if ( ! abh_library_table_ready() ) {
		return $empty;
	}
	$args = abh_library_query_args( $args );
	if ( $args['user_id'] < 1 ) {
		return $empty;
	}
	$table = abh_library_table();
	$where = array( 'l.user_id = %d' );
	$vals  = array( $args['user_id'] );
	$join  = " FROM {$table} l";
	if ( $args['watched'] === '1' ) {
		$where[] = 'l.watched = 1';
	} elseif ( $args['watched'] === 'unwatched' || $args['watched'] === '0' ) {
		$where[] = 'l.watched = 0';
	}
	$q = trim( (string) $args['q'] );
	$q = str_replace( array( '%', '_' ), '', $q );
	if ( $q !== '' ) {
		$join .= " LEFT JOIN {$wpdb->posts} p ON p.ID = l.movie_post_id
			LEFT JOIN {$wpdb->postmeta} mt ON mt.post_id = l.movie_post_id AND mt.meta_key = 'cf_movie_name'
			LEFT JOIN {$wpdb->postmeta} my ON my.post_id = l.movie_post_id AND my.meta_key = 'cf_release_year'
			LEFT JOIN {$wpdb->postmeta} mc ON mc.post_id = l.movie_post_id AND mc.meta_key IN (
				'cf_director','cf_writers','cf_producers','cf_cinematography','cf_music','cf_cast'
			)";
		$where[] = '(l.notes LIKE %s OR mt.meta_value LIKE %s OR my.meta_value LIKE %s OR p.post_title LIKE %s OR mc.meta_value LIKE %s)';
		$like    = '%' . $wpdb->esc_like( $q ) . '%';
		$vals[]  = $like;
		$vals[]  = $like;
		$vals[]  = $like;
		$vals[]  = $like;
		$vals[]  = $like;
	}
	$sql_where = ' WHERE ' . implode( ' AND ', $where );
	$total     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT l.id)' . $join . $sql_where, $vals ) );
	if ( ! empty( $args['count_only'] ) ) {
		return array(
			'items' => array(),
			'total' => $total,
			'pages' => $total ? (int) ceil( $total / $args['per_page'] ) : 0,
			'page'  => $args['page'],
		);
	}
	$order = 'l.created_at DESC';
	$sort  = $args['sort'];
	if ( $sort === 'alpha-a-z' || $sort === 'alpha-z-a' ) {
		$join .= " LEFT JOIN {$wpdb->postmeta} st ON st.post_id = l.movie_post_id AND st.meta_key = 'cf_movie_name'";
		$order = $sort === 'alpha-z-a' ? 'st.meta_value DESC' : 'st.meta_value ASC';
	} elseif ( $sort === 'release-date-down' || $sort === 'release-date-up' ) {
		$join .= " LEFT JOIN {$wpdb->postmeta} sd ON sd.post_id = l.movie_post_id AND sd.meta_key = 'cf_release_date'";
		$order = $sort === 'release-date-up' ? 'sd.meta_value ASC' : 'sd.meta_value DESC';
	} elseif ( $sort === 'random' ) {
		$order = 'RAND()';
	}
	$offset = ( $args['page'] - 1 ) * $args['per_page'];
	$ids    = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT DISTINCT l.id' . $join . $sql_where . ' ORDER BY ' . $order . ' LIMIT %d OFFSET %d',
			array_merge( $vals, array( $args['per_page'], $offset ) )
		)
	);
	$items = array();
	foreach ( (array) $ids as $id ) {
		$item = abh_library_enrich( abh_library_get( (int) $id ) );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return array(
		'items' => $items,
		'total' => $total,
		'pages' => $total ? (int) ceil( $total / $args['per_page'] ) : 0,
		'page'  => $args['page'],
	);
}

function abh_library_avg_rating_query( $tmdb_id ) {
	global $wpdb;
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $tmdb_id === '' || ! abh_library_table_ready() ) {
		return array(
			'avg'   => 0,
			'count' => 0,
		);
	}
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT AVG(rating) AS avg_rating, COUNT(*) AS rating_count FROM ' . abh_library_table() . ' WHERE tmdb_id = %s AND rating BETWEEN 1 AND 5',
			$tmdb_id
		),
		ARRAY_A
	);
	$count = isset( $row['rating_count'] ) ? (int) $row['rating_count'] : 0;
	if ( $count < 1 ) {
		return array(
			'avg'   => 0,
			'count' => 0,
		);
	}
	return array(
		'avg'   => round( (float) $row['avg_rating'], 1 ),
		'count' => $count,
	);
}

function abh_library_frm_meta_map( $item_id, $fields ) {
	global $wpdb;
	$item_id = (int) $item_id;
	$fids    = array_filter( array_map( 'intval', array_values( $fields ) ) );
	$map     = array();
	foreach ( $fields as $key => $unused ) {
		$map[ $key ] = '';
	}
	if ( $item_id < 1 || ! $fids ) {
		return $map;
	}
	$in    = implode( ',', $fids );
	$metas = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT field_id, meta_value FROM {$wpdb->prefix}frm_item_metas WHERE item_id = %d AND field_id IN ({$in})",
			$item_id
		),
		ARRAY_A
	);
	$by_fid = array_flip( $fields );
	foreach ( (array) $metas as $meta ) {
		$fid = (int) $meta['field_id'];
		if ( isset( $by_fid[ $fid ] ) ) {
			$map[ $by_fid[ $fid ] ] = $meta['meta_value'];
		}
	}
	return $map;
}

function abh_library_migrate_from_form12() {
	global $wpdb;
	if ( ! abh_library_install_table() ) {
		return new WP_Error( 'abh_library_table', 'Could not create library table.' );
	}
	$form = function_exists( 'abh_frm_form_id' ) ? (int) abh_frm_form_id( 'saved-movies-form' ) : 12;
	if ( $form < 1 ) {
		$form = 12;
	}
	$fields = array(
		'tmdb'    => function_exists( 'abh_frm_field_id' ) ? (int) abh_frm_field_id( 'n64z' ) : 284,
		'url'     => function_exists( 'abh_frm_field_id' ) ? (int) abh_frm_field_id( 'zl6lj2' ) : 286,
		'rating'  => function_exists( 'abh_frm_field_id' ) ? (int) abh_frm_field_id( 'je8io' ) : 316,
		'notes'   => function_exists( 'abh_frm_field_id' ) ? (int) abh_frm_field_id( 't0fci' ) : 314,
		'watched' => function_exists( 'abh_frm_field_id' ) ? (int) abh_frm_field_id( 'lfov1' ) : 313,
		'formats' => function_exists( 'abh_frm_field_id' ) ? (int) abh_frm_field_id( 'vc4fh' ) : 350,
	);
	$entries = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, user_id, created_at, updated_at FROM {$wpdb->prefix}frm_items WHERE form_id = %d AND is_draft = 0 ORDER BY id ASC",
			$form
		),
		ARRAY_A
	);
	$created = 0;
	$updated = 0;
	$skipped = 0;
	$errors  = 0;
	$missing = 0;
	foreach ( (array) $entries as $entry ) {
		$entry_id = (int) $entry['id'];
		$user_id  = (int) $entry['user_id'];
		$meta     = abh_library_frm_meta_map( $entry_id, $fields );
		$tmdb     = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $meta['tmdb'] ) : preg_replace( '/[^0-9]/', '', (string) $meta['tmdb'] );
		if ( $tmdb === '' ) {
			$tmdb = abh_library_tmdb_from_path( $meta['url'] );
		}
		if ( $user_id < 1 || $tmdb === '' ) {
			$missing++;
			continue;
		}
		$existing = abh_library_get_by_tmdb( $user_id, $tmdb );
		$result   = abh_library_save(
			$user_id,
			array(
				'tmdb_id'       => $tmdb,
				'rating'        => $meta['rating'],
				'notes'         => $meta['notes'],
				'watched'       => $meta['watched'],
				'formats'       => $meta['formats'],
				'frm_entry_id'  => $entry_id,
				'created_at'    => $entry['created_at'],
			)
		);
		if ( is_wp_error( $result ) ) {
			$errors++;
			continue;
		}
		if ( $existing ) {
			$updated++;
		} else {
			$created++;
		}
	}
	return array(
		'source'  => count( (array) $entries ),
		'created' => $created,
		'updated' => $updated,
		'skipped' => $skipped,
		'missing' => $missing,
		'errors'  => $errors,
		'table'   => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . abh_library_table() ),
	);
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh migrate-library',
		function () {
			$result = abh_library_migrate_from_form12();
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			WP_CLI::log(
				sprintf(
					'form12=%d created=%d updated=%d missing_tmdb=%d errors=%d table=%d',
					$result['source'],
					$result['created'],
					$result['updated'],
					$result['missing'],
					$result['errors'],
					$result['table']
				)
			);
			WP_CLI::success( 'Library migrated to ' . abh_library_table() . '. Form 12 entries were not deleted.' );
		}
	);
}
