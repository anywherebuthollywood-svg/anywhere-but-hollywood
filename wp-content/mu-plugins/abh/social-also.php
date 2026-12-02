<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_SOCIAL_SEARCH_DB_VER', 1 );

function abh_social_also_enabled() {
	if ( ! function_exists( 'abh_social_enabled' ) || ! abh_social_enabled() ) {
		return false;
	}
	return (string) get_option( 'abh_social_also_enabled', '0' ) === '1';
}

function abh_social_search_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_movie_searches';
}

function abh_social_search_table_ready() {
	global $wpdb;
	$table = abh_social_search_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return $found === $table;
}

function abh_social_search_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_social_search_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		movie_post_id bigint(20) unsigned NOT NULL,
		tmdb_id varchar(20) NOT NULL DEFAULT '',
		searched_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY user_movie (user_id, movie_post_id),
		KEY movie_at (movie_post_id, searched_at),
		KEY tmdb_at (tmdb_id, searched_at)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'abh_social_search_db_ver', ABH_SOCIAL_SEARCH_DB_VER, true );
	return abh_social_search_table_ready();
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_social_search_db_ver', 0 ) !== ABH_SOCIAL_SEARCH_DB_VER ) {
			abh_social_search_install_table();
		}
	},
	6
);

function abh_social_log_search( $user_id, $movie_id = 0, $tmdb_id = '' ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$movie_id = (int) $movie_id;
	$tmdb_id  = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb_id )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $user_id < 1 ) {
		return false;
	}
	if ( $movie_id < 1 && $tmdb_id !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$movie_id = (int) abh_movie_post_id_from_tmdb( $tmdb_id );
	}
	if ( $movie_id < 1 && $tmdb_id !== '' && function_exists( 'abh_movie_id_if_exists' ) ) {
		$movie_id = (int) abh_movie_id_if_exists( $tmdb_id );
	}
	if ( $movie_id < 1 ) {
		return false;
	}
	if ( $tmdb_id === '' && function_exists( 'abh_tmdb_id_from_movie' ) ) {
		$tmdb_id = (string) (int) abh_tmdb_id_from_movie( $movie_id );
		if ( $tmdb_id === '0' ) {
			$tmdb_id = '';
		}
	}
	if ( ! abh_social_search_table_ready() && ! abh_social_search_install_table() ) {
		return false;
	}
	$now   = current_time( 'mysql' );
	$table = abh_social_search_table();
	$sql   = "INSERT INTO {$table} (user_id, movie_post_id, tmdb_id, searched_at) VALUES (%d, %d, %s, %s)
		ON DUPLICATE KEY UPDATE searched_at = VALUES(searched_at), tmdb_id = VALUES(tmdb_id)";
	return false !== $wpdb->query( $wpdb->prepare( $sql, $user_id, $movie_id, $tmdb_id, $now ) );
}

function abh_ajax_social_search() {
	check_ajax_referer( 'abh_ensure_movie', 'nonce' );
	if ( ! is_user_logged_in() ) {
		wp_send_json_success( array( 'ok' => 0 ) );
	}
	$tmdb = isset( $_POST['tmdb_id'] ) ? wp_unslash( $_POST['tmdb_id'] ) : '';
	$ok   = abh_social_log_search( get_current_user_id(), 0, $tmdb );
	wp_send_json_success( array( 'ok' => $ok ? 1 : 0 ) );
}
add_action( 'wp_ajax_abh_social_search', 'abh_ajax_social_search' );

function abh_social_also_exclude_user_id() {
	return (int) get_current_user_id();
}

function abh_social_also_user_row( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return null;
	}
	$exclude = abh_social_also_exclude_user_id();
	if ( $exclude > 0 && $user_id === $exclude ) {
		return null;
	}
	$user = get_userdata( $user_id );
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		return null;
	}
	$name = trim( (string) $user->display_name );
	if ( $name === '' ) {
		$name = (string) $user->user_nicename;
	}
	if ( $name === '' ) {
		return null;
	}
	$url = function_exists( 'abh_profile_url' ) ? abh_profile_url( $user ) : '';
	return array(
		'id'   => $user_id,
		'name' => $name,
		'url'  => is_string( $url ) ? $url : '',
	);
}

function abh_social_also_latest_search( $movie_id, $tmdb_id = '' ) {
	global $wpdb;
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! abh_social_search_table_ready() ) {
		return null;
	}
	$exclude = abh_social_also_exclude_user_id();
	$table   = abh_social_search_table();
	$sql     = "SELECT user_id FROM {$table} WHERE movie_post_id = %d";
	$args    = array( $movie_id );
	if ( $exclude > 0 ) {
		$sql   .= ' AND user_id != %d';
		$args[] = $exclude;
	}
	$sql     .= ' ORDER BY searched_at DESC, id DESC LIMIT 1';
	$user_id  = (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) );
	return abh_social_also_user_row( $user_id );
}

function abh_social_also_latest_library( $tmdb_id, $loved = false ) {
	global $wpdb;
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb_id )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $tmdb_id === '' || ! function_exists( 'abh_library_table' ) ) {
		return null;
	}
	$exclude = abh_social_also_exclude_user_id();
	$table   = abh_library_table();
	$sql     = "SELECT user_id FROM {$table} WHERE tmdb_id = %s";
	$args    = array( $tmdb_id );
	if ( $loved ) {
		$sql .= ' AND loved = 1';
	}
	if ( $exclude > 0 ) {
		$sql   .= ' AND user_id != %d';
		$args[] = $exclude;
	}
	$sql    .= $loved ? ' ORDER BY updated_at DESC, id DESC LIMIT 1' : ' ORDER BY created_at DESC, id DESC LIMIT 1';
	$user_id = (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) );
	return abh_social_also_user_row( $user_id );
}

function abh_social_also_latest_discussed( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return null;
	}
	$exclude  = abh_social_also_exclude_user_id();
	$staff_id = function_exists( 'abh_fb_staff_user_id' ) ? (int) abh_fb_staff_user_id() : 0;
	$comments = get_comments(
		array(
			'post_id' => $movie_id,
			'status'  => 'approve',
			'type'    => 'comment',
			'number'  => 40,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		)
	);
	foreach ( (array) $comments as $comment ) {
		$uid = (int) $comment->user_id;
		if ( $uid < 1 ) {
			continue;
		}
		if ( $staff_id > 0 && $uid === $staff_id ) {
			continue;
		}
		if ( $exclude > 0 && $uid === $exclude ) {
			continue;
		}
		$row = abh_social_also_user_row( $uid );
		if ( $row ) {
			return $row;
		}
	}
	return null;
}

function abh_social_also_movie_title( $movie_id ) {
	$movie_id = (int) $movie_id;
	$title    = '';
	if ( function_exists( 'abh_movie_listing_title' ) ) {
		$title = trim( (string) abh_movie_listing_title( $movie_id ) );
	}
	if ( $title === '' ) {
		$title = get_the_title( $movie_id );
	}
	return is_string( $title ) ? $title : '';
}

function abh_social_also_line_html( $user, $verb, $title ) {
	if ( ! is_array( $user ) || empty( $user['name'] ) ) {
		return '';
	}
	$name = (string) $user['name'];
	$url  = isset( $user['url'] ) ? (string) $user['url'] : '';
	$who  = $url !== ''
		? '<a class="abh-also-who" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>'
		: '<span class="abh-also-who">' . esc_html( $name ) . '</span>';
	$film = $title !== '' ? esc_html( $title ) : esc_html__( 'this movie', 'abh' );
	return '<li class="abh-also-item abh-also-' . esc_attr( $verb ) . '">' . $who . ' also ' . esc_html( $verb ) . ' ' . ( $verb === 'searched' ? 'for ' : '' ) . '<span class="abh-also-film">' . $film . '</span></li>';
}

function abh_social_also_markup( $movie_id = 0 ) {
	if ( ! abh_social_also_enabled() ) {
		return '';
	}
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		$movie_id = (int) get_the_ID();
	}
	if ( $movie_id < 1 ) {
		return '';
	}
	$tmdb = '';
	if ( function_exists( 'abh_tmdb_id_from_movie' ) ) {
		$tmdb = (string) (int) abh_tmdb_id_from_movie( $movie_id );
		if ( $tmdb === '0' ) {
			$tmdb = '';
		}
	}
	$title = abh_social_also_movie_title( $movie_id );
	$lines = '';
	$lines .= abh_social_also_line_html( abh_social_also_latest_search( $movie_id, $tmdb ), 'searched', $title );
	$lines .= abh_social_also_line_html( abh_social_also_latest_library( $tmdb, false ), 'saved', $title );
	$lines .= abh_social_also_line_html( abh_social_also_latest_library( $tmdb, true ), 'loved', $title );
	$lines .= abh_social_also_line_html( abh_social_also_latest_discussed( $movie_id ), 'discussed', $title );
	if ( $lines === '' ) {
		return '';
	}
	return '<ul class="abh-also" aria-label="' . esc_attr__( 'What other members did', 'abh' ) . '">' . $lines . '</ul>';
}

add_action(
	'wp_head',
	function () {
		if ( ! is_singular( 'movie' ) || ! abh_social_also_enabled() ) {
			return;
		}
		echo '<style id="abh-also">
.abh-also{list-style:none;margin:12px 0 0;padding:0;max-width:40rem}
.abh-also-item{margin:0;padding:.15rem 0;color:#9aa8b3;font-size:.88rem;line-height:1.45}
.abh-also-who{color:#F4C15A;font-weight:700;text-decoration:none}
a.abh-also-who:hover,a.abh-also-who:focus-visible{color:#FFE08A;text-decoration:underline;text-underline-offset:2px;outline:none}
.abh-also-film{color:#eef4f8;font-weight:600}
</style>' . "\n";
	},
	40
);
