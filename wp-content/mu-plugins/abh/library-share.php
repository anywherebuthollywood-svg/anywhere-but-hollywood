<?php
/**
 * A shared library is its own movie list. The private library is never opened by the link.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_LIBRARY_SHARE_REWRITE_VER', 2 );
define( 'ABH_SHARED_LIBRARY_DB_VER', 1 );

function abh_shared_libraries_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_shared_libraries';
}

function abh_shared_movies_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_shared_movies';
}

function abh_shared_library_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$libs    = abh_shared_libraries_table();
	$movies  = abh_shared_movies_table();
	dbDelta(
		"CREATE TABLE {$libs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			owner_id bigint(20) unsigned NOT NULL,
			token varchar(64) NOT NULL,
			active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY owner_id (owner_id),
			UNIQUE KEY token (token)
		) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$movies} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			library_id bigint(20) unsigned NOT NULL,
			tmdb_id varchar(20) NOT NULL,
			movie_post_id bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY library_tmdb (library_id, tmdb_id),
			KEY library_id (library_id)
		) {$charset};"
	);
	update_option( 'abh_shared_library_db_ver', ABH_SHARED_LIBRARY_DB_VER, true );
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_shared_library_db_ver', 0 ) < ABH_SHARED_LIBRARY_DB_VER ) {
			abh_shared_library_install();
		}
	},
	1
);

function abh_library_share_token_var() {
	$token = get_query_var( 'abh_share' );
	return is_string( $token ) ? $token : '';
}

function abh_library_share_is_request() {
	return abh_library_share_token_var() !== '';
}

function abh_library_share_is_entry() {
	return false;
}

function abh_shared_library_tmdb( $value ) {
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		return abh_normalize_tmdb_id( $value );
	}
	return preg_replace( '/[^0-9]/', '', (string) $value );
}

function abh_shared_library_new_token() {
	global $wpdb;
	$table = abh_shared_libraries_table();
	for ( $i = 0; $i < 5; $i++ ) {
		$token  = wp_generate_password( 20, false, false );
		$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE token = %s LIMIT 1", $token ) );
		if ( ! $exists ) {
			return $token;
		}
	}
	return wp_generate_password( 32, false, false );
}

function abh_shared_library_row( $row ) {
	if ( ! is_array( $row ) || empty( $row['id'] ) ) {
		return null;
	}
	$row['id']       = (int) $row['id'];
	$row['owner_id'] = (int) $row['owner_id'];
	$row['active']   = (int) $row['active'] === 1 ? 1 : 0;
	$row['token']    = (string) $row['token'];
	return $row;
}

function abh_shared_library_for_user( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return null;
	}
	$row = $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM ' . abh_shared_libraries_table() . ' WHERE owner_id = %d LIMIT 1', $user_id ),
		ARRAY_A
	);
	return abh_shared_library_row( $row );
}

function abh_shared_library_by_token( $token ) {
	global $wpdb;
	$token = (string) $token;
	if ( ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $token ) ) {
		return null;
	}
	$row = $wpdb->get_row(
		$wpdb->prepare( 'SELECT * FROM ' . abh_shared_libraries_table() . ' WHERE token = %s LIMIT 1', $token ),
		ARRAY_A
	);
	return abh_shared_library_row( $row );
}

function abh_shared_library_url( $row ) {
	$row = abh_shared_library_row( $row );
	if ( ! $row || $row['token'] === '' ) {
		return '';
	}
	return home_url( user_trailingslashit( 'shared/' . $row['token'] ) );
}

function abh_shared_library_create( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$existing = abh_shared_library_for_user( $user_id );
	if ( $existing ) {
		return $existing;
	}
	$wpdb->insert(
		abh_shared_libraries_table(),
		array(
			'owner_id'   => $user_id,
			'token'      => abh_shared_library_new_token(),
			'active'     => 1,
			'created_at' => current_time( 'mysql' ),
		),
		array( '%d', '%s', '%d', '%s' )
	);
	return abh_shared_library_for_user( $user_id );
}

function abh_shared_library_set_active( $user_id, $active ) {
	global $wpdb;
	$row = abh_shared_library_for_user( $user_id );
	if ( ! $row ) {
		return null;
	}
	$wpdb->update(
		abh_shared_libraries_table(),
		array( 'active' => $active ? 1 : 0 ),
		array( 'id' => $row['id'] ),
		array( '%d' ),
		array( '%d' )
	);
	return abh_shared_library_for_user( $user_id );
}

function abh_shared_library_rotate( $user_id ) {
	global $wpdb;
	$row = abh_shared_library_for_user( $user_id );
	if ( ! $row ) {
		return abh_shared_library_create( $user_id );
	}
	$wpdb->update(
		abh_shared_libraries_table(),
		array(
			'token'  => abh_shared_library_new_token(),
			'active' => 1,
		),
		array( 'id' => $row['id'] ),
		array( '%s', '%d' ),
		array( '%d' )
	);
	return abh_shared_library_for_user( $user_id );
}

function abh_shared_library_add( $user_id, $tmdb_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$tmdb_id = abh_shared_library_tmdb( $tmdb_id );
	if ( $user_id < 1 || $tmdb_id === '' ) {
		return new WP_Error( 'abh_shared_movie', 'Choose a movie to add.' );
	}
	$lib = abh_shared_library_for_user( $user_id );
	if ( ! $lib ) {
		$lib = abh_shared_library_create( $user_id );
	}
	if ( ! $lib ) {
		return new WP_Error( 'abh_shared_movie', 'Could not open the shared library.' );
	}
	$post_id = function_exists( 'abh_library_resolve_movie_post_id' ) ? (int) abh_library_resolve_movie_post_id( $tmdb_id ) : 0;
	if ( $post_id < 1 && function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		$ensured = abh_ensure_movie_page_from_tmdb( $tmdb_id );
		$post_id = is_numeric( $ensured ) ? (int) $ensured : 0;
		if ( $post_id < 1 && function_exists( 'abh_library_resolve_movie_post_id' ) ) {
			$post_id = (int) abh_library_resolve_movie_post_id( $tmdb_id );
		}
	}
	$exists = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT id FROM ' . abh_shared_movies_table() . ' WHERE library_id = %d AND tmdb_id = %s LIMIT 1',
			$lib['id'],
			$tmdb_id
		)
	);
	if ( $exists ) {
		return $exists;
	}
	$ok = $wpdb->insert(
		abh_shared_movies_table(),
		array(
			'library_id'    => $lib['id'],
			'tmdb_id'       => $tmdb_id,
			'movie_post_id' => $post_id > 0 ? $post_id : null,
			'created_at'    => current_time( 'mysql' ),
		),
		array( '%d', '%s', '%d', '%s' )
	);
	if ( ! $ok ) {
		return new WP_Error( 'abh_shared_movie', 'Could not add that movie.' );
	}
	return (int) $wpdb->insert_id;
}

function abh_shared_library_remove( $user_id, $movie_id ) {
	global $wpdb;
	$lib = abh_shared_library_for_user( $user_id );
	if ( ! $lib ) {
		return false;
	}
	$wpdb->delete(
		abh_shared_movies_table(),
		array(
			'id'         => (int) $movie_id,
			'library_id' => $lib['id'],
		),
		array( '%d', '%d' )
	);
	return true;
}

function abh_shared_library_has_tmdb( $user_id, $tmdb_id ) {
	global $wpdb;
	$lib = abh_shared_library_for_user( $user_id );
	$tmdb_id = abh_shared_library_tmdb( $tmdb_id );
	if ( ! $lib || $tmdb_id === '' ) {
		return false;
	}
	$id = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT id FROM ' . abh_shared_movies_table() . ' WHERE library_id = %d AND tmdb_id = %s LIMIT 1',
			$lib['id'],
			$tmdb_id
		)
	);
	return (int) $id > 0;
}

function abh_shared_library_movies( $library_id, $args = array() ) {
	global $wpdb;
	$library_id = (int) $library_id;
	$page       = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
	$per        = isset( $args['per_page'] ) ? max( 1, min( 48, (int) $args['per_page'] ) ) : 48;
	$q          = isset( $args['q'] ) ? trim( (string) $args['q'] ) : '';
	$q          = str_replace( array( '%', '_' ), '', $q );
	$empty      = array(
		'items' => array(),
		'total' => 0,
		'pages' => 0,
		'page'  => $page,
	);
	if ( $library_id < 1 ) {
		return $empty;
	}
	$table = abh_shared_movies_table();
	$join  = '';
	$where = 'm.library_id = %d';
	$vals  = array( $library_id );
	if ( $q !== '' ) {
		$join   .= " LEFT JOIN {$wpdb->posts} p ON p.ID = m.movie_post_id";
		$join   .= " LEFT JOIN {$wpdb->postmeta} mt ON mt.post_id = m.movie_post_id AND mt.meta_key = 'cf_movie_name'";
		$where  .= ' AND (mt.meta_value LIKE %s OR p.post_title LIKE %s)';
		$like    = '%' . $wpdb->esc_like( $q ) . '%';
		$vals[]  = $like;
		$vals[]  = $like;
	}
	$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT m.id) FROM {$table} m {$join} WHERE {$where}", $vals ) );
	$offset = ( $page - 1 ) * $per;
	$ids    = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT m.id FROM {$table} m {$join} WHERE {$where} ORDER BY m.created_at DESC LIMIT %d OFFSET %d",
			array_merge( $vals, array( $per, $offset ) )
		)
	);
	$items = array();
	foreach ( (array) $ids as $id ) {
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A );
		if ( ! $row ) {
			continue;
		}
		$display = function_exists( 'abh_library_movie_display' )
			? abh_library_movie_display( $row['tmdb_id'], (int) $row['movie_post_id'] )
			: array(
				'title'     => '',
				'year'      => '',
				'poster'    => '',
				'permalink' => '',
			);
		$items[] = array(
			'id'        => (int) $row['id'],
			'tmdb_id'   => (string) $row['tmdb_id'],
			'title'     => (string) $display['title'],
			'year'      => (string) $display['year'],
			'poster'    => (string) $display['poster'],
			'permalink' => (string) $display['permalink'],
		);
	}
	return array(
		'items' => $items,
		'total' => $total,
		'pages' => $total ? (int) ceil( $total / $per ) : 0,
		'page'  => $page,
	);
}

function abh_library_share_current() {
	static $cache = array();
	$token        = abh_library_share_token_var();
	if ( $token === '' ) {
		return null;
	}
	if ( array_key_exists( $token, $cache ) ) {
		return $cache[ $token ];
	}
	$row = abh_shared_library_by_token( $token );
	if ( ! $row ) {
		$cache[ $token ] = null;
		return null;
	}
	$is_owner = is_user_logged_in() && (int) get_current_user_id() === (int) $row['owner_id'];
	if ( ! $is_owner && (int) $row['active'] !== 1 ) {
		$cache[ $token ] = null;
		return null;
	}
	$user = get_userdata( (int) $row['owner_id'] );
	if ( ! ( $user instanceof WP_User ) ) {
		$cache[ $token ] = null;
		return null;
	}
	$row['user']     = $user;
	$row['is_owner'] = $is_owner;
	$cache[ $token ] = $row;
	return $row;
}

function abh_library_share_name( $user ) {
	if ( ! ( $user instanceof WP_User ) ) {
		return 'A member';
	}
	foreach ( array( $user->display_name, $user->user_login ) as $name ) {
		$name = trim( (string) $name );
		if ( $name === '' || strpos( $name, '@' ) !== false || is_email( $name ) ) {
			continue;
		}
		return $name;
	}
	return 'A member';
}

function abh_library_share_possessive( $name ) {
	$name = trim( (string) $name );
	if ( $name === '' ) {
		return 'Shared library';
	}
	$last = substr( $name, -1 );
	if ( $last === 's' || $last === 'S' ) {
		return $name . "' shared library";
	}
	return $name . "'s shared library";
}

function abh_library_share_landing_url( $row ) {
	$url = abh_shared_library_url( $row );
	if ( $url === '' ) {
		return '';
	}
	$args = array();
	foreach ( array( 'pg' ) as $key ) {
		if ( ! isset( $_GET[ $key ] ) || $_GET[ $key ] === '' ) {
			continue;
		}
		$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
	}
	if ( $args ) {
		$url = add_query_arg( $args, $url );
	}
	return $url;
}

function abh_library_share_register_url( $target ) {
	$page = get_permalink( 2112 );
	$base = $page ? $page : wp_registration_url();
	return add_query_arg( 'redirect_to', urlencode( $target ), $base );
}

function abh_library_share_notice() {
	if ( ! isset( $_GET['share_note'] ) ) {
		return '';
	}
	$key      = sanitize_key( wp_unslash( $_GET['share_note'] ) );
	$messages = array(
		'ready'   => 'This shared library is ready. Add movies, then copy the link.',
		'new'     => 'The old link no longer works. Copy this new one.',
		'stopped' => 'Sharing is off. The link no longer opens this library.',
		'added'   => 'Added to the shared library.',
		'removed' => 'Removed from the shared library.',
	);
	if ( ! isset( $messages[ $key ] ) ) {
		return '';
	}
	return '<p class="abh-share-saved">' . esc_html( $messages[ $key ] ) . '</p>';
}

function abh_library_share_link_form( $row, $action ) {
	$public = ( $row && (int) $row['active'] === 1 ) ? abh_shared_library_url( $row ) : '';
	$html   = '<form method="post" action="' . esc_url( $action ) . '" class="abh-library-share-form">';
	$html  .= wp_nonce_field( 'abh_shared_library', 'abh_shared_library_nonce', true, false );
	if ( ! $row ) {
		$html .= '<p>This is a separate list from your private library. Send the link by email, message, or social media. After they create an account, they land on this shared library.</p>';
		$html .= '<p class="abh-library-share-row"><button type="submit" class="frm_submit button" name="abh_library_share" value="on">Create shared library</button></p>';
	} elseif ( $public === '' ) {
		$html .= '<p>Sharing is off, so the link does not open. The movies in this shared library stay here.</p>';
		$html .= '<p class="abh-library-share-row"><button type="submit" class="frm_submit button" name="abh_library_share" value="on">Start sharing</button></p>';
	} else {
		$html .= '<p>Anyone with this link can open this shared library after they create an account. Your private library stays private.</p>';
		$html .= '<div class="abh-library-share-row">';
		$html .= '<label class="screen-reader-text" for="abh-library-share-url">Share link</label>';
		$html .= '<input id="abh-library-share-url" type="text" readonly value="' . esc_attr( $public ) . '" />';
		$html .= '<button type="button" class="frm_submit button abh-library-share-copy">Copy link</button>';
		$html .= '</div>';
		$html .= '<p class="abh-library-share-row abh-library-share-secondary">';
		$html .= '<button type="submit" class="abh-library-share-quiet" name="abh_library_share" value="rotate">New link</button>';
		$html .= '<button type="submit" class="abh-library-share-quiet" name="abh_library_share" value="off">Stop sharing</button>';
		$html .= '</p>';
	}
	$html .= '</form>';
	return $html;
}

function abh_library_share_controls() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$row    = abh_shared_library_for_user( get_current_user_id() );
	$action = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : get_permalink();
	$html   = '<div class="abh-library-share">';
	$html  .= abh_library_share_notice();
	$html  .= '<h2>Shared library</h2>';
	if ( $row ) {
		$html .= '<p class="abh-library-share-open"><a href="' . esc_url( abh_shared_library_url( $row ) ) . '">Open shared library</a></p>';
	}
	$html .= abh_library_share_link_form( $row, $action );
	$html .= '</div>';
	return $html;
}

function abh_shared_library_movie_button() {
	if ( ! is_user_logged_in() || ! is_singular( 'movie' ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_movie_tmdb_id' ) ? abh_shared_library_tmdb( abh_movie_tmdb_id() ) : '';
	if ( $tmdb === '' ) {
		return '';
	}
	$in  = abh_shared_library_has_tmdb( get_current_user_id(), $tmdb );
	$op  = $in ? 'remove' : 'add';
	$label = $in ? 'Remove from Shared Library' : 'Add to Shared Library';
	$html  = '<form method="post" class="abh-shared-movie-form" action="' . esc_url( get_permalink() ) . '">';
	$html .= wp_nonce_field( 'abh_shared_library', 'abh_shared_library_nonce', true, false );
	$html .= '<input type="hidden" name="abh_shared_movie" value="' . esc_attr( $op ) . '" />';
	$html .= '<input type="hidden" name="tmdb_id" value="' . esc_attr( $tmdb ) . '" />';
	$html .= '<button type="submit" class="frm_submit button">' . esc_html( $label ) . '</button>';
	$html .= '</form>';
	return $html;
}

function abh_library_share_invite( $row ) {
	$user   = $row['user'];
	$name   = abh_library_share_name( $user );
	$title  = abh_library_share_possessive( $name );
	$target = abh_library_share_landing_url( $row );
	$open   = (bool) get_option( 'users_can_register' );
	$count  = abh_shared_library_movies( $row['id'], array( 'per_page' => 1 ) );
	$total  = isset( $count['total'] ) ? (int) $count['total'] : 0;
	$html   = '<div class="abh-share-invite">';
	$html  .= '<p class="abh-share-kicker">Shared library</p>';
	$html  .= '<h1>' . esc_html( $title ) . '</h1>';
	$html  .= '<p>' . esc_html( $name ) . ' sent you a shared library. Create an account to open it.</p>';
	if ( $total > 0 ) {
		$html .= '<p class="abh-share-count">' . esc_html( sprintf( _n( '%s movie', '%s movies', $total ), number_format_i18n( $total ) ) ) . '</p>';
	}
	$html .= '<div class="abh-share-actions">';
	if ( $open ) {
		if ( function_exists( 'abh_google_button' ) ) {
			$google = abh_google_button( $target );
			if ( $google !== '' ) {
				$html .= $google;
			}
		}
		$html .= '<a class="frm_submit button abh-share-register" href="' . esc_url( abh_library_share_register_url( $target ) ) . '">Create account</a>';
		$html .= '<a class="abh-share-signin" href="' . esc_url( wp_login_url( $target ) ) . '">Already have an account? Sign in</a>';
	} else {
		$html .= '<p>Sign in to open this shared library.</p>';
		$html .= '<a class="frm_submit button abh-share-register" href="' . esc_url( wp_login_url( $target ) ) . '">Sign in</a>';
	}
	$html .= '</div></div>';
	return $html;
}

function abh_library_share_grid( $items, $is_owner ) {
	if ( ! $items ) {
		return '';
	}
	$html = '<div class="abh-library-grid movie-grid abh-shared-grid">';
	foreach ( $items as $row ) {
		$title = trim( (string) $row['title'] );
		$year  = trim( (string) $row['year'] );
		$label = $title !== '' ? $title : 'Movie';
		if ( $title !== '' && $year !== '' ) {
			$label .= ' (' . $year . ')';
		}
		$html .= '<div class="movie-tile">';
		if ( $row['permalink'] !== '' ) {
			$html .= '<a href="' . esc_url( $row['permalink'] ) . '" class="poster-link">';
		}
		if ( $row['poster'] !== '' ) {
			$html .= '<img src="' . esc_url( $row['poster'] ) . '" alt="' . esc_attr( $label ) . '" loading="lazy" />';
		}
		if ( $row['permalink'] !== '' ) {
			$html .= '</a>';
		}
		if ( $is_owner ) {
			$html .= '<form method="post" class="abh-shared-remove">';
			$html .= wp_nonce_field( 'abh_shared_library', 'abh_shared_library_nonce', true, false );
			$html .= '<input type="hidden" name="abh_shared_remove" value="' . (int) $row['id'] . '" />';
			$html .= '<button type="submit">Remove</button>';
			$html .= '</form>';
		}
		$html .= '</div>';
	}
	$html .= '</div>';
	return $html;
}

function abh_library_share_library( $row ) {
	$user     = $row['user'];
	$name     = abh_library_share_name( $user );
	$title    = abh_library_share_possessive( $name );
	$is_owner = ! empty( $row['is_owner'] );
	$page     = isset( $_GET['pg'] ) ? max( 1, (int) $_GET['pg'] ) : 1;
	$data     = abh_shared_library_movies(
		$row['id'],
		array(
			'page'     => $page,
			'per_page' => 48,
		)
	);
	$mine     = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/' );
	$html     = '<div class="abh-share-banner">';
	$html    .= '<p class="abh-share-kicker">Shared library</p>';
	$html    .= '<h1>' . esc_html( $title ) . '</h1>';
	if ( $is_owner ) {
		$html .= '<p class="abh-share-note">Separate from your private library. <a href="' . esc_url( $mine ) . '">My Library</a></p>';
		if ( (int) $row['active'] !== 1 ) {
			$html .= '<p class="abh-share-note">Sharing is off. Other people cannot open the link.</p>';
		}
	} else {
		$html .= '<p class="abh-share-note"><a href="' . esc_url( $mine ) . '">My Library</a></p>';
	}
	$html .= '</div>';
	$html .= abh_library_share_notice();
	if ( $is_owner ) {
		$html .= '<div class="abh-library-share abh-library-share-on-page">';
		$html .= abh_library_share_link_form( $row, abh_shared_library_url( $row ) );
		if ( function_exists( 'abh_movie_search_markup' ) ) {
			$search = abh_movie_search_markup(
				array(
					'id'          => 'abh-shared-add',
					'placeholder' => 'Add a movie',
				)
			);
			$nonce  = wp_create_nonce( 'abh_shared_library_add' );
			$search = str_replace( '<form class="abh-movie-search"', '<form class="abh-movie-search" data-share-add="1" data-share-nonce="' . esc_attr( $nonce ) . '"', $search );
			$html  .= '<div class="abh-shared-add"><p>Add a movie to this shared library.</p>' . $search . '</div>';
		}
		$html .= '</div>';
	}
	$n = (int) $data['total'];
	$html .= '<p class="library-count">' . esc_html( sprintf( _n( '%s movie', '%s movies', $n ), number_format_i18n( $n ) ) ) . '</p>';
	if ( empty( $data['items'] ) ) {
		if ( $is_owner ) {
			$html .= '<p class="library-search-empty">This shared library is empty. Search above to add a movie.</p>';
		} else {
			$html .= '<p class="library-search-empty">This shared library is empty.</p>';
		}
	} else {
		$html .= abh_library_share_grid( $data['items'], $is_owner );
	}
	if ( ! empty( $data['pages'] ) && (int) $data['pages'] > 1 ) {
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( array( 'pg' => '%#%' ) ) ),
				'format'    => '',
				'current'   => max( 1, (int) $data['page'] ),
				'total'     => (int) $data['pages'],
				'type'      => 'list',
				'prev_text' => 'Previous',
				'next_text' => 'Next',
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-library-pages" aria-label="Library pages">' . $links . '</nav>';
		}
	}
	return $html;
}

function abh_library_share_render() {
	$row = abh_library_share_current();
	if ( ! $row ) {
		return '';
	}
	$html = '<div class="abh-share-wrap">';
	if ( is_user_logged_in() ) {
		$html .= abh_library_share_library( $row );
	} else {
		$html .= abh_library_share_invite( $row );
	}
	$html .= '</div>';
	return $html;
}

function abh_library_share_styles() {
	$css  = '.abh-library-share{margin:0 0 1.25rem;padding:1rem 1.1rem;border:1px solid #e2e8ec;border-radius:12px;background:#f7fafb;}';
	$css .= '.abh-library-share h2{margin:0 0 .35rem;font-size:1.05rem;color:#2a4657;}';
	$css .= '.abh-library-share p{margin:.35rem 0;color:#304657;}';
	$css .= '.abh-library-share-open{margin:.2rem 0 .4rem;}';
	$css .= '.abh-share-saved{margin:0 0 .6rem;font-weight:600;color:#2a4657;}';
	$css .= '.abh-library-share-row{display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-top:.65rem;}';
	$css .= '.abh-library-share-row input[type=text]{flex:1 1 16rem;min-width:0;height:40px;margin:0;padding:0 .9rem;border:1px solid #c5d0d6;border-radius:999px;background:#fff;color:#2a4657;}';
	$css .= '.abh-library-share-secondary{margin-top:.35rem;}';
	$css .= '.abh-library-share-quiet,.abh-shared-remove button{padding:0;border:0;background:transparent;color:#2a4657;font-weight:600;text-decoration:underline;text-underline-offset:2px;cursor:pointer;}';
	$css .= '.abh-library-share-quiet:hover,.abh-library-share-quiet:focus,.abh-shared-remove button:hover,.abh-shared-remove button:focus{color:#d48b1f;}';
	$css .= 'body.abh-shared-library #primary.content-area{width:100%;max-width:100%;}';
	$css .= '.abh-shared-add{margin-top:.9rem;}';
	$css .= '.abh-shared-add .abh-movie-search{max-width:28rem;}';
	$css .= '.abh-shared-remove{margin:.4rem 0 0;text-align:center;}';
	$css .= '.abh-shared-movie-form{margin:.75rem 0 0;}';
	$css .= '.abh-share-invite{max-width:36rem;margin:1.5rem auto 2rem;padding:1.75rem 1.5rem;border:1px solid #e2e8ec;border-radius:16px;background:#fff;text-align:center;}';
	$css .= '.abh-share-kicker{margin:0 0 .4rem;font-size:.75rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#d48b1f;}';
	$css .= '.abh-share-invite h1,.abh-share-banner h1{margin:0 0 .55rem;color:#2a4657;}';
	$css .= '.abh-share-count{font-weight:700;color:#2a4657;}';
	$css .= '.abh-share-actions{display:flex;flex-direction:column;align-items:center;gap:.85rem;margin-top:1.15rem;}';
	$css .= '.abh-share-actions .abh-google-login{max-width:22rem;}';
	$css .= '.abh-share-register{display:inline-flex;align-items:center;justify-content:center;min-width:12rem;text-decoration:none;}';
	$css .= '.abh-share-signin{color:#2a4657;font-weight:600;}';
	$css .= '.abh-share-banner{margin:0 0 1rem;}';
	$css .= '.abh-share-note{margin:.25rem 0 0;color:#5c6f7c;}';
	$css .= '.abh-share-note a,.abh-share-signin{text-underline-offset:2px;}';
	return $css;
}

function abh_shared_library_redirect( $url, $note ) {
	wp_safe_redirect( add_query_arg( 'share_note', $note, $url ) );
	exit;
}

add_action(
	'init',
	function () {
		add_rewrite_rule(
			'^shared/([A-Za-z0-9]{16,64})/?$',
			'index.php?abh_share=$matches[1]',
			'top'
		);
	},
	21
);

add_action(
	'init',
	function () {
		$have = (int) get_option( 'abh_library_share_rewrite_ver', 0 );
		if ( $have === ABH_LIBRARY_SHARE_REWRITE_VER ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( 'abh_library_share_rewrite_ver', ABH_LIBRARY_SHARE_REWRITE_VER, true );
	},
	999
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'abh_share';
		return $vars;
	}
);

add_filter(
	'pre_handle_404',
	function ( $handled, $query ) {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return $handled;
		}
		if ( ! abh_library_share_is_request() || ! abh_library_share_current() ) {
			return $handled;
		}
		$query->is_404      = false;
		$query->is_home     = false;
		$query->is_page     = false;
		$query->is_singular = false;
		$query->is_archive  = false;
		return true;
	},
	10,
	2
);

add_filter(
	'redirect_canonical',
	function ( $redirect ) {
		if ( abh_library_share_is_request() && abh_library_share_current() ) {
			return false;
		}
		return $redirect;
	}
);

add_action(
	'wp',
	function () {
		if ( ! abh_library_share_is_request() || ! abh_library_share_current() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	},
	0
);

add_action(
	'template_redirect',
	function () {
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( empty( $_POST['abh_library_share'] ) && empty( $_POST['abh_shared_remove'] ) && empty( $_POST['abh_shared_movie'] ) ) {
			return;
		}
		if ( ! isset( $_POST['abh_shared_library_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_shared_library_nonce'] ), 'abh_shared_library' ) ) {
			return;
		}
		$me   = get_current_user_id();
		$mine = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/' );
		if ( ! empty( $_POST['abh_shared_remove'] ) ) {
			abh_shared_library_remove( $me, absint( $_POST['abh_shared_remove'] ) );
			$row = abh_shared_library_for_user( $me );
			abh_shared_library_redirect( $row ? abh_shared_library_url( $row ) : $mine, 'removed' );
		}
		if ( ! empty( $_POST['abh_shared_movie'] ) ) {
			$op   = sanitize_key( wp_unslash( $_POST['abh_shared_movie'] ) );
			$tmdb = isset( $_POST['tmdb_id'] ) ? wp_unslash( $_POST['tmdb_id'] ) : '';
			if ( $op === 'remove' ) {
				global $wpdb;
				$lib = abh_shared_library_for_user( $me );
				$tmdb_id = abh_shared_library_tmdb( $tmdb );
				if ( $lib && $tmdb_id !== '' ) {
					$movie_id = (int) $wpdb->get_var(
						$wpdb->prepare(
							'SELECT id FROM ' . abh_shared_movies_table() . ' WHERE library_id = %d AND tmdb_id = %s LIMIT 1',
							$lib['id'],
							$tmdb_id
						)
					);
					if ( $movie_id ) {
						abh_shared_library_remove( $me, $movie_id );
					}
				}
				$back = wp_get_referer();
				abh_shared_library_redirect( $back ? $back : $mine, 'removed' );
			}
			$result = abh_shared_library_add( $me, $tmdb );
			$row    = abh_shared_library_for_user( $me );
			if ( is_wp_error( $result ) || ! $row ) {
				$back = wp_get_referer();
				wp_safe_redirect( $back ? $back : $mine );
				exit;
			}
			abh_shared_library_redirect( abh_shared_library_url( $row ), 'added' );
		}
		$op = sanitize_key( wp_unslash( $_POST['abh_library_share'] ) );
		if ( $op === 'on' ) {
			$row = abh_shared_library_for_user( $me );
			if ( ! $row ) {
				$row = abh_shared_library_create( $me );
			} else {
				$row = abh_shared_library_set_active( $me, true );
			}
			abh_shared_library_redirect( $row ? abh_shared_library_url( $row ) : $mine, 'ready' );
		}
		if ( $op === 'rotate' ) {
			$row = abh_shared_library_rotate( $me );
			abh_shared_library_redirect( $row ? abh_shared_library_url( $row ) : $mine, 'new' );
		}
		if ( $op === 'off' ) {
			$row = abh_shared_library_set_active( $me, false );
			abh_shared_library_redirect( $row ? abh_shared_library_url( $row ) : $mine, 'stopped' );
		}
	},
	1
);

add_action(
	'wp_ajax_abh_shared_library_add',
	function () {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		check_ajax_referer( 'abh_shared_library_add', 'nonce' );
		$tmdb   = isset( $_POST['tmdb_id'] ) ? wp_unslash( $_POST['tmdb_id'] ) : '';
		$result = abh_shared_library_add( get_current_user_id(), $tmdb );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'id' => (int) $result ) );
	}
);

add_action(
	'template_redirect',
	function () {
		if ( ! abh_library_share_is_request() ) {
			return;
		}
		if ( ! abh_library_share_current() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		status_header( 200 );
		nocache_headers();
	},
	0
);

add_filter(
	'template_include',
	function ( $template ) {
		if ( ! abh_library_share_is_request() || is_404() ) {
			return $template;
		}
		$path = __DIR__ . '/templates/shared-library.php';
		return file_exists( $path ) ? $path : $template;
	}
);

add_filter(
	'body_class',
	function ( $classes ) {
		if ( ! abh_library_share_is_request() || is_404() || ! abh_library_share_current() ) {
			return $classes;
		}
		$classes[] = 'abh-shared-library';
		if ( ! is_user_logged_in() ) {
			$classes[] = 'abh-shared-library-invite';
		}
		return $classes;
	}
);

add_filter(
	'document_title_parts',
	function ( $parts ) {
		$row = abh_library_share_current();
		if ( ! $row || is_404() ) {
			return $parts;
		}
		$parts['title'] = abh_library_share_possessive( abh_library_share_name( $row['user'] ) );
		return $parts;
	}
);

add_action(
	'wp_head',
	function () {
		$row = abh_library_share_current();
		if ( ! $row || is_404() || (int) $row['active'] !== 1 ) {
			return;
		}
		$name  = abh_library_share_name( $row['user'] );
		$title = abh_library_share_possessive( $name );
		$desc  = $name . ' shared a movie library on ' . get_bloginfo( 'name' ) . '. Create an account to open it.';
		$url   = abh_shared_library_url( $row );
		echo '<meta name="robots" content="noindex,nofollow" />' . "\n";
		echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		echo '<meta property="og:type" content="website" />' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		echo '<meta name="twitter:card" content="summary" />' . "\n";
		$icon = function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 512 ) : '';
		if ( $icon ) {
			echo '<meta property="og:image" content="' . esc_url( $icon ) . '" />' . "\n";
		}
		if ( $url !== '' ) {
			echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
		}
	},
	4
);

add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_user_logged_in() || ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( function_exists( 'abh_library_is_entry' ) && abh_library_is_entry() ) {
			return $content;
		}
		return abh_library_share_controls() . $content;
	},
	11
);

add_action(
	'wp_enqueue_scripts',
	function () {
		$on_library = function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() );
		$on_share   = abh_library_share_is_request() && ! is_404() && abh_library_share_current();
		$on_movie   = is_singular( 'movie' ) && is_user_logged_in();
		if ( ! $on_library && ! $on_share && ! $on_movie ) {
			return;
		}
		wp_register_style( 'abh-library-share', false, array(), '2' );
		wp_enqueue_style( 'abh-library-share' );
		wp_add_inline_style( 'abh-library-share', abh_library_share_styles() );
	}
);

add_action(
	'wp_footer',
	function () {
		$on_library = is_user_logged_in() && function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() ) && ( ! function_exists( 'abh_library_is_entry' ) || ! abh_library_is_entry() );
		$on_share   = is_user_logged_in() && abh_library_share_is_request() && ! is_404() && abh_library_share_current();
		if ( ! $on_library && ! $on_share ) {
			return;
		}
		?>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var form = document.querySelector(".abh-library-share-form");
  if (form) {
    var input = document.getElementById("abh-library-share-url");
    var copy = form.querySelector(".abh-library-share-copy");
    if (input) {
      input.addEventListener("focus", function () { input.select(); });
    }
    if (copy && input) {
      copy.addEventListener("click", function () {
        var text = input.value || "";
        var done = function () {
          var prev = copy.textContent;
          copy.textContent = "Copied";
          window.setTimeout(function () { copy.textContent = prev; }, 1600);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done).catch(function () {
            input.select();
            document.execCommand("copy");
            done();
          });
        } else {
          input.select();
          document.execCommand("copy");
          done();
        }
      });
    }
    form.addEventListener("submit", function (event) {
      var btn = event.submitter;
      if (!btn) return;
      var value = btn.value || "";
      if (value === "off" && !window.confirm("Stop sharing? Anyone with the current link will no longer be able to open this shared library.")) {
        event.preventDefault();
      }
      if (value === "rotate" && !window.confirm("Create a new link? The current link will stop working.")) {
        event.preventDefault();
      }
    });
  }
  document.querySelectorAll(".abh-shared-remove").forEach(function (removeForm) {
    removeForm.addEventListener("submit", function (event) {
      if (!window.confirm("Remove this movie from the shared library?")) event.preventDefault();
    });
  });
});
</script>
		<?php
	},
	30
);
