<?php
/**
 * Local-only helpers for the member Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'ensure';
$logins = array( 'abhplay1', 'abhplay2', 'abhplay3' );

function abh_test_member_ids() {
	$ids = array();
	foreach ( array( 'abhplay1', 'abhplay2', 'abhplay3' ) as $login ) {
		$user = get_user_by( 'login', $login );
		if ( $user ) {
			$ids[] = (int) $user->ID;
		}
	}
	return $ids;
}

function abh_test_cleanup_member( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	if ( function_exists( 'abh_library_table' ) && function_exists( 'abh_library_delete_row' ) ) {
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d',
				$user_id
			)
		);
		foreach ( (array) $ids as $row_id ) {
			abh_library_delete_row( (int) $row_id, $user_id );
		}
	}
	$comments = get_comments(
		array(
			'user_id' => $user_id,
			'status'  => 'all',
			'number'  => 0,
		)
	);
	foreach ( (array) $comments as $comment ) {
		wp_delete_comment( $comment->comment_ID, true );
	}
	if ( function_exists( 'abh_follows_table' ) ) {
		$table = abh_follows_table();
		$wpdb->delete( $table, array( 'follower_id' => $user_id ), array( '%d' ) );
		$wpdb->delete( $table, array( 'followed_id' => $user_id ), array( '%d' ) );
	}
	if ( function_exists( 'abh_follow_bust' ) ) {
		abh_follow_bust( $user_id );
	}
	if ( function_exists( 'abh_social_search_table' ) ) {
		$wpdb->delete( abh_social_search_table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}
	delete_user_meta( $user_id, 'abh_profile_public' );
	delete_user_meta( $user_id, 'abh_show_pinboard' );
	delete_user_meta( $user_id, 'abh_show_activity' );
	delete_user_meta( $user_id, 'abh_show_bio' );
	delete_user_meta( $user_id, 'abh_profile_bio' );
	delete_user_meta( $user_id, 'abh_profile_collage' );
	delete_user_meta( $user_id, 'abh_stream_svcs' );
	update_option( 'abh_collage_legacy_seeded', '1', true );
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( abh_test_member_ids() as $user_id ) {
		abh_test_cleanup_member( $user_id );
		wp_delete_user( $user_id );
	}
	$was = getenv( 'ABH_SOCIAL_WAS' );
	if ( $was === '0' || $was === '1' ) {
		update_option( 'abh_social_enabled', $was, true );
		if ( function_exists( 'abh_profile_register_rewrites' ) ) {
			abh_profile_register_rewrites();
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

if ( $action === 'reset' ) {
	foreach ( abh_test_member_ids() as $user_id ) {
		abh_test_cleanup_member( $user_id );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

if ( $action === 'also-off' ) {
	update_option( 'abh_social_also_enabled', '0', true );
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

if ( $action === 'also-seed' ) {
	$other = abh_test_member_by_login( 'abhplay2' );
	if ( $other < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member abhplay2' ) ) . "\n";
		return;
	}
	$q = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'abh_featured_writeups'  => true,
		)
	);
	$post = $q->have_posts() ? $q->posts[0] : null;
	if ( ! $post ) {
		$q = new WP_Query(
			array(
				'post_type'           => 'movie',
				'post_status'         => 'publish',
				'posts_per_page'      => 1,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			)
		);
		$post = $q->have_posts() ? $q->posts[0] : null;
	}
	if ( ! $post ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No movie' ) ) . "\n";
		return;
	}
	$movie_id = (int) $post->ID;
	$tmdb     = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) (int) abh_tmdb_id_from_movie( $movie_id ) : '';
	if ( $tmdb === '0' ) {
		$tmdb = '';
	}
	$title = function_exists( 'abh_movie_listing_title' ) ? abh_movie_listing_title( $movie_id ) : get_the_title( $movie_id );
	update_option( 'abh_social_also_enabled', '1', true );
	if ( function_exists( 'abh_social_log_search' ) ) {
		abh_social_log_search( $other, $movie_id, $tmdb );
	}
	if ( $tmdb !== '' && function_exists( 'abh_library_save' ) ) {
		$saved = abh_library_save(
			$other,
			array(
				'tmdb_id'       => $tmdb,
				'movie_post_id' => $movie_id,
				'watched'       => 1,
				'loved'         => 1,
			)
		);
		if ( is_wp_error( $saved ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $saved->get_error_message() ) ) . "\n";
			return;
		}
	}
	$comment_id = wp_insert_comment(
		array(
			'comment_post_ID'  => $movie_id,
			'comment_content'  => 'Playwright also discussed this film.',
			'comment_approved' => 1,
			'user_id'          => $other,
			'comment_author'   => 'Play Other',
		)
	);
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'      => true,
			'movie'   => $movie_id,
			'tmdb'    => $tmdb,
			'title'   => $title,
			'url'     => get_permalink( $movie_id ),
			'who'     => 'Play Other',
			'profile' => function_exists( 'abh_profile_url' ) ? abh_profile_url( $other ) : '',
			'comment' => (int) $comment_id,
		)
	) . "\n";
	return;
}

if ( $action === 'pinboard-dump' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$raw   = get_user_meta( $user_id, 'abh_profile_collage', true );
	$meta  = function_exists( 'abh_profile_collage_meta_decode' ) ? abh_profile_collage_meta_decode( $raw ) : array();
	$pins  = function_exists( 'abh_profile_collage_read' ) ? abh_profile_collage_read( $user_id ) : array();
	$placed = 0;
	$layout = array();
	$tmdbs  = array();
	foreach ( $pins as $pin ) {
		$tmdb = isset( $pin['tmdb_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $pin['tmdb_id'] ) : '';
		if ( $tmdb !== '' ) {
			$tmdbs[] = $tmdb;
		}
		if ( ! empty( $pin['placed'] ) ) {
			$placed++;
			$layout[] = ( isset( $pin['id'] ) ? $pin['id'] : '' ) . ':' . ( isset( $pin['x'] ) ? $pin['x'] : '' ) . ':' . ( isset( $pin['y'] ) ? $pin['y'] : '' );
		}
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'has_saved' => function_exists( 'abh_profile_collage_has_saved' ) ? abh_profile_collage_has_saved( $user_id ) : false,
			'is_auto'   => function_exists( 'abh_profile_collage_is_auto' ) ? abh_profile_collage_is_auto( $user_id ) : false,
			'auto'      => isset( $meta['auto'] ) ? (int) $meta['auto'] : null,
			'auto_full' => isset( $meta['auto_full'] ) ? (int) $meta['auto_full'] : null,
			'board_h'   => isset( $meta['board_h'] ) ? (float) $meta['board_h'] : null,
			'frame_y'   => isset( $meta['frame_y'] ) ? (float) $meta['frame_y'] : null,
			'pins'      => count( $pins ),
			'placed'    => $placed,
			'tmdbs'     => array_values( array_unique( $tmdbs ) ),
			'layout'    => implode( '|', $layout ),
		)
	) . "\n";
	return;
}

if ( $action === 'library-delete' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$tmdb = preg_replace( '/[^0-9]/', '', abh_test_env_text( 'ABH_TMDB' ) );
	if ( $tmdb === '' ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Missing ABH_TMDB' ) ) . "\n";
		return;
	}
	$n = function_exists( 'abh_library_delete_for_tmdb' ) ? abh_library_delete_for_tmdb( $user_id, $tmdb ) : 0;
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'deleted' => (int) $n, 'tmdb' => $tmdb ) ) . "\n";
	return;
}

function abh_test_env_int( $name, $fallback ) {
	$raw = getenv( $name );
	if ( $raw === false || trim( (string) $raw ) === '' ) {
		return (int) $fallback;
	}
	return (int) $raw;
}

function abh_test_env_text( $name, $fallback = '' ) {
	$raw = getenv( $name );
	return ( $raw === false || trim( (string) $raw ) === '' ) ? $fallback : (string) $raw;
}

/**
 * Published films whose slug is a TMDB id: the writeups that the library rows
 * and the pinboard pins are both built from.
 */
function abh_test_movie_rows( $limit ) {
	global $wpdb;
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_name FROM {$wpdb->posts}
			WHERE post_type = 'movie' AND post_status = 'publish' AND post_name REGEXP '^[0-9]+$'
			ORDER BY ID DESC LIMIT %d",
			max( 1, (int) $limit )
		)
	);
	return is_array( $rows ) ? $rows : array();
}

function abh_test_member_by_login( $login ) {
	$user = get_user_by( 'login', $login );
	return $user ? (int) $user->ID : 0;
}

// Seeds library rows so the journal index, Next up and the pinboard have
// something real to draw. Notes are the flag the journal index filters on.
if ( $action === 'library-seed' ) {
	if ( ! function_exists( 'abh_library_save' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Library store is unavailable.' ) ) . "\n";
		return;
	}
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$want    = abh_test_env_int( 'ABH_ROWS', 2 );
	$watched = abh_test_env_int( 'ABH_WATCHED', 0 );
	$undated = abh_test_env_int( 'ABH_WATCHED_UNDATED', 0 );
	$queued  = abh_test_env_int( 'ABH_QUEUED', 0 );
	$someday = abh_test_env_int( 'ABH_SOMEDAY', 0 );
	$rating  = abh_test_env_int( 'ABH_RATING', 0 );
	$notes   = abh_test_env_text( 'ABH_NOTES' );
	$at      = abh_test_env_text( 'ABH_WATCHED_AT' );
	$format  = abh_test_env_text( 'ABH_FORMAT' );
	$sched   = abh_test_env_int( 'ABH_SCHEDULE', 0 );
	$dates   = array( '2024-05-04', '2023-11-18', '2022-07-09', '2021-03-27' );
	$made    = array();
	$have    = array();
	if ( function_exists( 'abh_library_table' ) && function_exists( 'abh_library_table_ready' ) && abh_library_table_ready() ) {
		global $wpdb;
		$have = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT tmdb_id FROM ' . abh_library_table() . ' WHERE user_id = %d',
				$user_id
			)
		);
	}
	$skip = array();
	foreach ( (array) $have as $tmdb_have ) {
		$skip[ (string) $tmdb_have ] = true;
	}
	foreach ( abh_test_movie_rows( max( 40, $want * 8 ) ) as $row ) {
		if ( count( $made ) >= $want ) {
			break;
		}
		if ( isset( $skip[ (string) $row->post_name ] ) ) {
			continue;
		}
		$data = array(
			'tmdb_id' => (string) $row->post_name,
			'watched' => $watched ? 1 : 0,
			'rating'  => $rating,
			'loved'   => $rating >= 4 ? 1 : 0,
		);
		if ( $queued ) {
			$data['queued'] = 1;
			if ( ! $watched ) {
				// A plain save with watched=0 lands on Someday Stack instead.
				$data['watched'] = null;
			}
		}
		if ( $notes !== '' ) {
			$data['notes'] = $notes . ' ' . ( count( $made ) + 1 );
		}
		if ( $at !== '' ) {
			$data['watched_at'] = $at;
			if ( $format !== '' ) {
				$data['formats'] = array( $format );
			}
			$data['viewings'] = array(
				array(
					'watched_at' => $at,
					'format'     => $format,
				),
			);
		} elseif ( $watched && count( $made ) >= $undated ) {
			$data['watched_at'] = $dates[ count( $made ) % count( $dates ) ];
			$data['viewings']   = array(
				array(
					'watched_at' => $data['watched_at'],
					'format'     => '',
				),
			);
		}
		$saved = abh_library_save( $user_id, $data );
		if ( is_wp_error( $saved ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $saved->get_error_message() ) ) . "\n";
			return;
		}
		$saved  = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $saved ) : $saved;
		if ( $sched && $at !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $at ) && function_exists( 'abh_library_viewings_table' ) && function_exists( 'abh_library_viewings_table_ready' ) && abh_library_viewings_table_ready() ) {
			global $wpdb;
			$planned = gmdate( 'Y-m-d H:i:s', strtotime( $at . ' 12:00:00 -2 days' ) );
			$wpdb->update(
				abh_library_viewings_table(),
				array( 'created_at' => $planned ),
				array( 'library_id' => (int) $saved['id'] ),
				array( '%s' ),
				array( '%d' )
			);
		}
		$made[] = array(
			'id'         => (int) $saved['id'],
			'tmdb_id'    => (string) $row->post_name,
			'title'      => isset( $saved['title'] ) ? (string) $saved['title'] : '',
			'year'       => isset( $saved['year'] ) ? (string) $saved['year'] : '',
			'notes'      => isset( $saved['notes'] ) ? (string) $saved['notes'] : '',
			'watched_at' => isset( $saved['watched_at'] ) ? (string) $saved['watched_at'] : '',
		);
	}
	$used = array();
	foreach ( $made as $row ) {
		$used[ (string) $row['tmdb_id'] ] = true;
	}
	if ( $someday > 0 ) {
		$need = count( $made ) + $someday;
		foreach ( abh_test_movie_rows( max( 40, $need * 3 ) ) as $row ) {
			if ( $someday < 1 ) {
				break;
			}
			$tmdb = (string) $row->post_name;
			if ( isset( $used[ $tmdb ] ) ) {
				continue;
			}
			$saved = abh_library_save(
				$user_id,
				array(
					'tmdb_id' => $tmdb,
					'watched' => 0,
					'queued'  => 0,
				)
			);
			if ( is_wp_error( $saved ) ) {
				continue;
			}
			$used[ $tmdb ] = true;
			$someday--;
		}
	}
	$free = null;
	foreach ( abh_test_movie_rows( 40 ) as $row ) {
		$tmdb = (string) $row->post_name;
		if ( isset( $used[ $tmdb ] ) ) {
			continue;
		}
		$link = get_permalink( (int) $row->ID );
		if ( ! is_string( $link ) || $link === '' ) {
			continue;
		}
		$free = array(
			'id'    => (int) $row->ID,
			'tmdb'  => $tmdb,
			'title' => get_the_title( (int) $row->ID ),
			'url'   => $link,
		);
		break;
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'user_id' => $user_id, 'rows' => $made, 'free' => $free ) ) . "\n";
	return;
}

if ( $action === 'title-sort' ) {
	global $wpdb;
	if ( ! function_exists( 'abh_title_sort_sql' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'abh_title_sort_sql missing.' ) ) . "\n";
		return;
	}
	$key  = abh_title_sort_sql( 't' );
	$sql  = "SELECT t FROM (SELECT 'The Zebra' AS t UNION ALL SELECT 'Apple' UNION ALL SELECT 'The Banana' UNION ALL SELECT 'A Nightmare' UNION ALL SELECT 'An Affair') x ORDER BY {$key} ASC";
	$asc  = $wpdb->get_col( $sql );
	$sqlz = "SELECT t FROM (SELECT 'The Zebra' AS t UNION ALL SELECT 'Apple' UNION ALL SELECT 'The Banana') x ORDER BY {$key} DESC";
	$desc = $wpdb->get_col( $sqlz );
	$norm = function_exists( 'abh_search_norm_title' ) ? array(
		abh_search_norm_title( 'The Godfather' ),
		abh_search_norm_title( 'Godfather' ),
	) : array();
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'asc'  => $asc,
			'desc' => $desc,
			'norm' => $norm,
		)
	) . "\n";
	return;
}

if ( $action === 'picks-queue-overlap' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	wp_set_current_user( $user_id );
	if ( function_exists( 'abh_shelf_picks_items' ) ) {
		abh_shelf_picks_items();
	}
	$queued = function_exists( 'abh_library_query' )
		? abh_library_query(
			array(
				'user_id'  => $user_id,
				'watched'  => 'saved',
				'sort'     => 'queue',
				'page'     => 1,
				'per_page' => 4,
			)
		)
		: array();
	$row = isset( $queued['items'][0] ) ? $queued['items'][0] : null;
	if ( ! $row && function_exists( 'abh_library_save' ) ) {
		$pick = null;
		$state = function_exists( 'abh_home_picks_state' ) ? abh_home_picks_state( $user_id ) : array( 'items' => array() );
		foreach ( (array) $state['items'] as $item ) {
			$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
			if ( $tmdb !== '' ) {
				$pick = $item;
				break;
			}
		}
		if ( ! $pick ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No Pick to queue.' ) ) . "\n";
			return;
		}
		$saved = abh_library_save(
			$user_id,
			array(
				'tmdb_id' => $pick['tmdb'],
				'watched' => null,
				'queued'  => 1,
			)
		);
		if ( is_wp_error( $saved ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $saved->get_error_message() ) ) . "\n";
			return;
		}
		$row = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $saved ) : $saved;
	}
	$item = function_exists( 'abh_shelf_picks_item_from_library_row' )
		? abh_shelf_picks_item_from_library_row( $row )
		: null;
	if ( ! $item ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not mint a Pick payload.' ) ) . "\n";
		return;
	}
	$state  = abh_home_picks_state( $user_id );
	$slots  = array_values( (array) $state['items'] );
	$cursor = (int) $state['cursor'];
	$at     = $cursor > 0 ? $cursor - 1 : 0;
	array_splice( $slots, $at, 0, array( $item ) );
	if ( $at <= $cursor ) {
		$cursor++;
	}
	abh_home_picks_write( $user_id, $slots, $cursor );
	$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'title'  => isset( $item['title'] ) ? (string) $item['title'] : '',
			'tmdb'   => $tmdb,
			'cursor' => $cursor,
			'at'     => $at,
		)
	) . "\n";
	return;
}

if ( $action === 'treasure-filter' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Library is unavailable.' ) ) . "\n";
		return;
	}
	$treasure = abh_library_query(
		array(
			'user_id'  => $user_id,
			'watched'  => 'treasure',
			'page'     => 1,
			'per_page' => 200,
		)
	);
	$ids  = array();
	$bad  = array();
	foreach ( isset( $treasure['items'] ) ? (array) $treasure['items'] : array() as $row ) {
		$id = isset( $row['entry_id'] ) ? (int) $row['entry_id'] : 0;
		if ( $id > 0 ) {
			$ids[ $id ] = true;
		}
		$post  = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		$tmdb  = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
		$state = function_exists( 'abh_avail_state' ) ? abh_avail_state( $post, $tmdb, false ) : array();
		if ( ! empty( $state['disc'] ) || ! empty( $state['local'] ) || ! empty( $state['intl'] ) ) {
			$bad[] = isset( $row['title'] ) ? (string) $row['title'] : (string) $id;
		}
		if ( $post > 0 && function_exists( 'abh_movie_is_recent_theatrical' ) && abh_movie_is_recent_theatrical( $post ) ) {
			$bad[] = isset( $row['title'] ) ? (string) $row['title'] : (string) $id;
		}
	}
	$shelf = abh_library_query(
		array(
			'user_id'  => $user_id,
			'page'     => 1,
			'per_page' => 200,
		)
	);
	$disc_on_shelf        = 0;
	$disc_in_treasure     = 0;
	$recent_on_shelf      = 0;
	$recent_in_treasure   = 0;
	foreach ( isset( $shelf['items'] ) ? (array) $shelf['items'] : array() as $row ) {
		$post  = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		$tmdb  = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
		$state = function_exists( 'abh_avail_state' ) ? abh_avail_state( $post, $tmdb, false ) : array();
		$id    = isset( $row['entry_id'] ) ? (int) $row['entry_id'] : 0;
		if ( ! empty( $state['disc'] ) ) {
			$disc_on_shelf++;
			if ( $id > 0 && isset( $ids[ $id ] ) ) {
				$disc_in_treasure++;
			}
		}
		if ( $post > 0 && function_exists( 'abh_movie_is_recent_theatrical' ) && abh_movie_is_recent_theatrical( $post ) ) {
			$recent_on_shelf++;
			if ( $id > 0 && isset( $ids[ $id ] ) ) {
				$recent_in_treasure++;
			}
		}
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'total'               => isset( $treasure['total'] ) ? (int) $treasure['total'] : 0,
			'bad'                 => $bad,
			'disc_on_shelf'       => $disc_on_shelf,
			'disc_in_treasure'    => $disc_in_treasure,
			'recent_on_shelf'     => $recent_on_shelf,
			'recent_in_treasure'  => $recent_in_treasure,
		)
	) . "\n";
	return;
}

if ( $action === 'avail-only-filter' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Library is unavailable.' ) ) . "\n";
		return;
	}
	$probe = function ( $avail ) use ( $user_id ) {
		$got = abh_library_query(
			array(
				'user_id'  => $user_id,
				'watched'  => 'unwatched',
				'avail'    => $avail,
				'page'     => 1,
				'per_page' => 200,
			)
		);
		$disc  = 0;
		$local = 0;
		$intl  = 0;
		$hunt  = 0;
		foreach ( isset( $got['items'] ) ? (array) $got['items'] : array() as $row ) {
			$post  = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
			$tmdb  = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
			$state = function_exists( 'abh_avail_state' ) ? abh_avail_state( $post, $tmdb, false ) : array();
			if ( ! empty( $state['disc'] ) ) {
				$disc++;
			}
			if ( ! empty( $state['local'] ) ) {
				$local++;
			}
			if ( ! empty( $state['intl'] ) ) {
				$intl++;
			}
			if ( ! empty( $state['hunt'] ) ) {
				$hunt++;
			}
		}
		return array(
			'total' => isset( $got['total'] ) ? (int) $got['total'] : 0,
			'disc'  => $disc,
			'local' => $local,
			'intl'  => $intl,
			'hunt'  => $hunt,
		);
	};
	$local_only = $probe( 'local-only' );
	$intl_only  = $probe( 'intl-only' );
	$disc_only  = $probe( 'disc-only' );
	$combo      = $probe( 'intl-only,disc-only' );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'local_only'     => $local_only,
			'intl_only'      => $intl_only,
			'disc_only'      => $disc_only,
			'combo'          => $combo,
			'local_has_intl' => $local_only['intl'],
			'intl_has_local' => $intl_only['local'],
			'intl_has_hunt'  => $intl_only['hunt'],
			'combo_has_hunt' => $combo['hunt'],
			'disc_has_stream'=> $disc_only['local'] + $disc_only['intl'],
		)
	) . "\n";
	return;
}

if ( $action === 'picks-seen-skip' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 || ! function_exists( 'abh_shelf_picks_catalog_fill' ) || ! function_exists( 'abh_taste_mark_seen' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Home picks are unavailable.' ) ) . "\n";
		return;
	}
	wp_set_current_user( $user_id );
	$prev_seen = abh_taste_seen_ids( $user_id );
	$probe     = 0;
	foreach ( abh_test_movie_rows( 40 ) as $row ) {
		$id = isset( $row->ID ) ? (int) $row->ID : 0;
		if ( $id > 0 && ( ! function_exists( 'abh_taste_fits_site' ) || abh_taste_fits_site( $id ) ) ) {
			$probe = $id;
			break;
		}
	}
	if ( $probe < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not find a catalog film to mark seen.' ) ) . "\n";
		return;
	}
	abh_taste_mark_seen( $user_id, array( $probe ) );
	$blocked = array();
	if ( function_exists( 'abh_taste_remember_seen_in' ) ) {
		abh_taste_remember_seen_in( $user_id, $blocked );
	}
	$again = abh_shelf_picks_catalog_fill( $user_id, $blocked, 12 );
	$ids     = array();
	foreach ( (array) $again as $item ) {
		$id = function_exists( 'abh_home_picks_item_id' ) ? abh_home_picks_item_id( $item ) : 0;
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	if ( $prev_seen ) {
		update_user_meta( $user_id, ABH_TASTE_SEEN_META, $prev_seen );
	} else {
		delete_user_meta( $user_id, ABH_TASTE_SEEN_META );
	}

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'      => true,
			'probe'   => $probe,
			'skipped' => ! in_array( $probe, $ids, true ),
			'held'    => ! empty( $blocked[ $probe ] ),
		)
	) . "\n";
	return;
}

if ( $action === 'picks-roll' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 || ! function_exists( 'abh_home_picks_write' ) || ! function_exists( 'abh_home_picks_keep' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Home picks are unavailable.' ) ) . "\n";
		return;
	}
	$keep      = abh_home_picks_keep();
	$meta_key  = abh_home_picks_meta_key();
	$prev_row  = get_user_meta( $user_id, $meta_key, true );
	$prev_seen = function_exists( 'abh_taste_seen_ids' ) ? abh_taste_seen_ids( $user_id ) : array();
	$tape      = static function ( $n ) {
		return array(
			'id'            => 910000 + (int) $n,
			'movie_post_id' => 910000 + (int) $n,
			'title'         => 'Roll ' . (int) $n,
			'poster'        => 'https://example.test/p.jpg',
		);
	};
	$ids = static function ( $items ) {
		$out = array();
		foreach ( (array) $items as $item ) {
			$out[] = isset( $item['id'] ) ? (int) $item['id'] : 0;
		}
		return $out;
	};
	$extra = 12;
	$row   = array();
	for ( $i = 1; $i <= $keep + $extra; $i++ ) {
		$row[] = $tape( $i );
	}
	abh_home_picks_write( $user_id, $row, $keep + $extra - 1 );
	$end     = abh_home_picks_state( $user_id );
	$end_ids = $ids( $end['items'] );
	$seen    = function_exists( 'abh_taste_seen_ids' ) ? abh_taste_seen_ids( $user_id ) : array();
	$front   = array();
	for ( $i = 1; $i <= $extra; $i++ ) {
		$front[] = 910000 + $i;
	}
	$dropped_seen = count( array_intersect( $front, $seen ) ) === count( $front );

	$held = array();
	for ( $i = 1; $i <= $keep; $i++ ) {
		$held[] = $tape( $i );
	}
	abh_home_picks_write( $user_id, $held, $keep - 1 );
	$more = array();
	for ( $i = $keep + 1; $i <= $keep + $extra; $i++ ) {
		$more[] = $tape( $i );
	}
	abh_home_picks_merge( $user_id, $more, $keep - 1 );
	$merged     = abh_home_picks_state( $user_id );
	$merged_ids = $ids( $merged['items'] );

	if ( $prev_row ) {
		update_user_meta( $user_id, $meta_key, $prev_row );
	} else {
		delete_user_meta( $user_id, $meta_key );
	}
	if ( function_exists( 'abh_taste_seen_ids' ) ) {
		if ( $prev_seen ) {
			update_user_meta( $user_id, ABH_TASTE_SEEN_META, $prev_seen );
		} else {
			delete_user_meta( $user_id, ABH_TASTE_SEEN_META );
		}
	}

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'keep'            => $keep,
			'end_count'       => count( $end_ids ),
			'end_first'       => $end_ids ? $end_ids[0] : 0,
			'end_last'        => $end_ids ? $end_ids[ count( $end_ids ) - 1 ] : 0,
			'end_cursor'      => (int) $end['cursor'],
			'dropped_seen'    => $dropped_seen,
			'merge_count'     => count( $merged_ids ),
			'merge_first'     => $merged_ids ? $merged_ids[0] : 0,
			'merge_last'      => $merged_ids ? $merged_ids[ count( $merged_ids ) - 1 ] : 0,
			'merge_cursor'    => (int) $merged['cursor'],
		)
	) . "\n";
	return;
}

// Pins films onto the member's board. ABH_PLACED of them land on the board and
// the rest wait on the shelf, which is the state the editor's tools act on.
if ( $action === 'collage-seed' ) {
	if ( ! function_exists( 'abh_profile_collage_add' ) || ! function_exists( 'abh_profile_collage_set_placed' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'The pinboard is unavailable.' ) ) . "\n";
		return;
	}
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$want     = abh_test_env_int( 'ABH_PINS', 3 );
	$place    = abh_test_env_int( 'ABH_PLACED', 0 );
	$rows     = abh_test_env_int( 'ABH_LIBRARY', 0 );
	$width    = abh_test_env_int( 'ABH_PIN_W', 18 );
	$tmdb_ids = array();
	$library  = array();
	// ABH_PINS=0 asks for a board the member has saved with nothing on it. A
	// member who has never saved a board is shown one built from their library,
	// so "no pins" has to be written down rather than left unsaid.
	if ( $want < 1 ) {
		abh_profile_collage_write( $user_id, array() );
	}
	foreach ( abh_test_movie_rows( max( 6, $want * 3 ) ) as $row ) {
		if ( count( $tmdb_ids ) >= $want ) {
			break;
		}
		$tmdb = (string) $row->post_name;
		// Every pin needs a library row: collage_resolve skips a pin that is
		// not on a shelf, so ABH_LIBRARY only used to cap extras and left the
		// board empty when it was 0.
		if ( function_exists( 'abh_library_save' ) ) {
			// A row may already be there from library-seed: reuse it rather than
			// letting the unique key answer with a database error.
			$saved = function_exists( 'abh_library_get_by_tmdb' ) ? abh_library_get_by_tmdb( $user_id, $tmdb ) : null;
			if ( ! $saved ) {
				$saved = abh_library_save(
					$user_id,
					array(
						'tmdb_id'             => $tmdb,
						'watched'             => 1,
						'watched_at'          => '2024-05-04',
						'skip_pinboard_auto'  => 1,
					)
				);
			}
			if ( $saved && ! is_wp_error( $saved ) ) {
				$library[] = $tmdb;
			}
		}
		$added = abh_profile_collage_add( $user_id, $tmdb );
		if ( is_wp_error( $added ) || ! empty( $added['already'] ) ) {
			continue;
		}
		$tmdb_ids[] = $tmdb;
	}
	$pins = abh_profile_collage_read( $user_id );
	foreach ( $pins as $i => $pin ) {
		if ( $i >= $place ) {
			break;
		}
		abh_profile_collage_set_placed( $user_id, $pin['id'], true, 4 + $i * ( $width + 2 ), 6 + $i * 4, $width );
	}
	$frame     = getenv( 'ABH_FRAME_Y' );
	$board     = getenv( 'ABH_BOARD_H' );
	$keep_auto = abh_test_env_int( 'ABH_AUTO', 0 );
	$pins      = abh_profile_collage_read( $user_id );
	if ( $keep_auto && $board !== false && $board !== '' && (float) $board > 50 ) {
		$placed_idx = array();
		foreach ( $pins as $i => $pin ) {
			if ( ! empty( $pin['placed'] ) ) {
				$placed_idx[] = $i;
			}
		}
		$n = count( $placed_idx );
		foreach ( $placed_idx as $k => $i ) {
			$span           = max( 1, $n - 1 );
			$pins[ $i ]['y'] = round( 4 + $k * ( 72 / $span ), 2 );
		}
	}
	if ( $keep_auto || ( $frame !== false && $frame !== '' ) || ( $board !== false && $board !== '' ) ) {
		abh_profile_collage_write(
			$user_id,
			$pins,
			$frame === false || $frame === '' ? null : (float) $frame,
			$board === false || $board === '' ? null : (float) $board,
			$keep_auto ? array( 'auto' => 1 ) : array()
		);
	}
	$show = abh_profile_collage_resolve( $user_id, abh_profile_collage_read( $user_id ) );
	$out  = array(
		'user_id'  => $user_id,
		'total'    => count( $show ),
		'placed'   => 0,
		'shelf'    => 0,
		'tmdb_ids' => $tmdb_ids,
		'library'  => $library,
		'titles'   => array(),
	);
	foreach ( $show as $pin ) {
		$out[ empty( $pin['placed'] ) ? 'shelf' : 'placed' ]++;
		$out['titles'][] = $pin['title'];
	}
	echo "\nABH_JSON:" . wp_json_encode( $out ) . "\n";
	return;
}

if ( $action === 'release' ) {
	global $wpdb;
	$when     = gmdate( 'Y-m-d H:i:s', time() - 120 );
	$local    = get_date_from_gmt( $when );
	$hour_ago = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
	$ids      = array();
	foreach ( abh_test_member_ids() as $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			continue;
		}
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_date_gmt >= %s AND ( user_id = %d OR comment_author_email = %s )",
				$hour_ago,
				$user_id,
				$user->user_email
			)
		);
		foreach ( (array) $rows as $comment_id ) {
			$wpdb->update(
				$wpdb->comments,
				array(
					'comment_date'     => $local,
					'comment_date_gmt' => $when,
				),
				array( 'comment_ID' => (int) $comment_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			clean_comment_cache( (int) $comment_id );
			$ids[] = (int) $comment_id;
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ids' => $ids ) ) . "\n";
	return;
}

if ( $action === 'backdate' ) {
	$token = (string) getenv( 'ABH_COMMENT_TOKEN' );
	$ids   = array();
	if ( $token !== '' ) {
		$comments = get_comments(
			array(
				'search' => $token,
				'status' => 'all',
				'number' => 0,
			)
		);
		$when = gmdate( 'Y-m-d H:i:s', time() - 120 );
		foreach ( (array) $comments as $comment ) {
			wp_update_comment(
				array(
					'comment_ID'       => $comment->comment_ID,
					'comment_date'     => get_date_from_gmt( $when ),
					'comment_date_gmt' => $when,
				)
			);
			$ids[] = (int) $comment->comment_ID;
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ids' => $ids ) ) . "\n";
	return;
}

function abh_test_unrated_movie_id() {
	global $wpdb;
	$table = abh_library_table();
	return (int) $wpdb->get_var(
		"SELECT p.ID FROM {$wpdb->posts} p
		LEFT JOIN {$table} l ON l.tmdb_id = p.post_name AND l.rating BETWEEN 1 AND 5
		WHERE p.post_type = 'movie' AND p.post_status = 'publish' AND p.post_name REGEXP '^[0-9]+$'
		GROUP BY p.ID
		HAVING COUNT(l.id) = 0
		ORDER BY p.ID DESC
		LIMIT 1"
	);
}

// A throwaway member whose only job is to hold a library row, like, and follow
// so deleting the account proves those tables are cleaned up with the user.
if ( $action === 'temp-rater' ) {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$login   = 'abhplayrater';
	$post_id = abh_test_unrated_movie_id();
	if ( $post_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No movie without ratings.' ) ) . "\n";
		return;
	}
	$tmdb = (string) get_post_field( 'post_name', $post_id );
	// A leftover from an interrupted run still holds the film's only rating;
	// this plain delete is itself the case the plugin's hook has to survive.
	$stale = get_user_by( 'login', $login );
	if ( $stale ) {
		wp_delete_user( (int) $stale->ID );
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.com',
			'user_pass'    => 'Local-playwright-1',
			'display_name' => 'Play Rater',
			'nickname'     => 'Play Rater',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $user_id->get_error_message() ) ) . "\n";
		return;
	}
	update_user_meta( (int) $user_id, 'abh_email_verified', '1' );
	$row = abh_library_save(
		(int) $user_id,
		array(
			'tmdb_id'    => $tmdb,
			'rating'     => 5,
			'watched'    => 1,
			'watched_at' => '2024-05-04',
		)
	);
	if ( is_wp_error( $row ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $row->get_error_message() ) ) . "\n";
		return;
	}
	// The same account also leaves a like and a follow behind, which are the
	// other two tables that hold a member by id.
	$comment_id = (int) $wpdb->get_var(
		"SELECT c.comment_ID FROM {$wpdb->comments} c
		INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
		WHERE c.comment_approved = '1' AND p.post_type = 'movie'
		ORDER BY c.comment_ID DESC LIMIT 1"
	);
	if ( $comment_id > 0 && function_exists( 'abh_comment_like_toggle' ) ) {
		abh_comment_like_toggle( $comment_id, (int) $user_id );
	}
	$followed = get_user_by( 'login', 'abhplay2' );
	if ( $followed ) {
		$wpdb->insert(
			abh_follows_table(),
			array(
				'follower_id' => (int) $user_id,
				'followed_id' => (int) $followed->ID,
				'created_at'  => current_time( 'mysql', true ),
			)
		);
		if ( function_exists( 'abh_follow_bust' ) ) {
			abh_follow_bust( (int) $followed->ID );
		}
	}
	$path = wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'user_id'    => (int) $user_id,
			'tmdb_id'    => $tmdb,
			'row_id'     => (int) $row['id'],
			'path'       => is_string( $path ) ? $path : '',
			'viewings'   => count( abh_library_viewings_for_row( (int) $row['id'] ) ),
			'comment_id' => $comment_id,
			'followed'   => $followed ? (int) $followed->ID : 0,
		)
	) . "\n";
	return;
}

if ( $action === 'delete-temp-rater' ) {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$report = array(
		'deleted'         => 0,
		'rows_left'       => 0,
		'viewings_before' => 0,
		'viewings_left'   => 0,
		'likes_before'    => 0,
		'likes_left'      => 0,
		'follows_before'  => 0,
		'follows_left'    => 0,
		'cache_busted'    => 0,
	);
	$user = get_user_by( 'login', 'abhplayrater' );
	if ( $user ) {
		$user_id = (int) $user->ID;
		$ids     = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d',
				$user_id
			)
		);
		$tmdb    = (string) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT tmdb_id FROM ' . abh_library_table() . ' WHERE user_id = %d LIMIT 1',
				$user_id
			)
		);
		$viewings_table = abh_library_viewings_table();
		if ( $ids && abh_library_viewings_table_ready() ) {
			$in                        = implode( ',', array_map( 'intval', (array) $ids ) );
			$report['viewings_before'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$viewings_table} WHERE library_id IN ({$in})" );
		}
		$likes_table = abh_comment_likes_table();
		$report['likes_before'] = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$likes_table} WHERE user_id = %d", $user_id )
		);
		$follows_table = abh_follows_table();
		$report['follows_before'] = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$follows_table} WHERE follower_id = %d OR followed_id = %d", $user_id, $user_id )
		);
		// Prime the followed member's cached follower list, so the delete has a
		// cache to bust: without it the profile keeps naming the account that is
		// about to go.
		$followed = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT followed_id FROM {$follows_table} WHERE follower_id = %d LIMIT 1", $user_id )
		);
		if ( $followed ) {
			abh_follow_ids( $followed, 'in' );
		}
		// No helper cleanup: the account goes exactly the way wp-admin deletes
		// one, so anything still in the tables afterwards is the plugin's fault.
		$report['deleted']    = wp_delete_user( $user_id ) ? 1 : 0;
		$report['rows_left']  = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . abh_library_table() . ' WHERE user_id = %d',
				$user_id
			)
		);
		if ( $ids && abh_library_viewings_table_ready() ) {
			$in                      = implode( ',', array_map( 'intval', (array) $ids ) );
			$report['viewings_left'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$viewings_table} WHERE library_id IN ({$in})" );
		}
		$report['likes_left']   = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$likes_table} WHERE user_id = %d", $user_id )
		);
		$report['follows_left'] = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$follows_table} WHERE follower_id = %d OR followed_id = %d", $user_id, $user_id )
		);
		$report['cache_busted'] = $followed && false === get_transient( abh_follow_cache_key( $followed, 'in' ) ) ? 1 : 0;
		if ( $tmdb !== '' ) {
			$report['tmdb_id'] = $tmdb;
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( $report ) . "\n";
	return;
}

// A journal row for an account that does not exist: what a delete from before
// the plugin's deleted_user hook (or a straight database edit) leaves behind.
if ( $action === 'orphan-rating' ) {
	global $wpdb;
	$post_id = abh_test_unrated_movie_id();
	if ( $post_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No movie without ratings.' ) ) . "\n";
		return;
	}
	$tmdb   = (string) get_post_field( 'post_name', $post_id );
	$orphan = 999999001;
	$wpdb->delete( abh_library_table(), array( 'user_id' => $orphan ), array( '%d' ) );
	$ok = $wpdb->insert(
		abh_library_table(),
		array(
			'user_id'       => $orphan,
			'tmdb_id'       => $tmdb,
			'movie_post_id' => $post_id,
			'rating'        => 2,
			'notes'         => '',
			'watched'       => 0,
			'formats'       => '[]',
			'created_at'    => current_time( 'mysql' ),
			'updated_at'    => current_time( 'mysql' ),
		)
	);
	if ( ! $ok ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not plant an orphan row.' ) ) . "\n";
		return;
	}
	// The other two tables that hold a member by id get the same ghost, so the
	// sweep has one of each to find.
	$likes_table = abh_comment_likes_table();
	$comment_id  = (int) $wpdb->get_var(
		"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = '1' ORDER BY comment_ID DESC LIMIT 1"
	);
	$wpdb->delete( $likes_table, array( 'user_id' => $orphan ), array( '%d' ) );
	if ( $comment_id > 0 ) {
		$wpdb->insert(
			$likes_table,
			array(
				'comment_id' => $comment_id,
				'user_id'    => $orphan,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}
	$follows_table = abh_follows_table();
	$wpdb->delete( $follows_table, array( 'follower_id' => $orphan ), array( '%d' ) );
	$other = get_user_by( 'login', 'abhplay2' );
	if ( $other ) {
		$wpdb->insert(
			$follows_table,
			array(
				'follower_id' => $orphan,
				'followed_id' => (int) $other->ID,
				'created_at'  => current_time( 'mysql', true ),
			)
		);
	}
	$path = wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'row_id'  => (int) $wpdb->insert_id,
			'orphan'  => $orphan,
			'tmdb_id' => $tmdb,
			'path'    => is_string( $path ) ? $path : '',
		)
	) . "\n";
	return;
}

if ( $action === 'sweep-orphans' ) {
	global $wpdb;
	$orphan = 999999001;
	$swept  = abh_library_delete_orphan_rows();
	$swept += abh_comment_likes_delete_orphan_rows();
	$swept += abh_follows_delete_orphan_rows();
	$report = array(
		'swept'        => (int) $swept,
		'rows_left'    => (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . abh_library_table() . ' WHERE user_id = %d',
				$orphan
			)
		),
		'likes_left'   => (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM ' . abh_comment_likes_table() . ' WHERE user_id = %d', $orphan )
		),
		'follows_left' => (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . abh_follows_table() . ' WHERE follower_id = %d OR followed_id = %d',
				$orphan,
				$orphan
			)
		),
	);
	echo "\nABH_JSON:" . wp_json_encode( $report ) . "\n";
	return;
}

if ( $action === 'stream-svcs-clear' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	delete_user_meta( $user_id, 'abh_stream_svcs' );
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'ids' => array() ) ) . "\n";
	return;
}

if ( $action === 'stream-svcs-get' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	$ids     = ( $user_id > 0 && function_exists( 'abh_member_stream_svc_ids' ) )
		? abh_member_stream_svc_ids( $user_id )
		: array();
	echo "\nABH_JSON:" . wp_json_encode( array( 'ids' => $ids ) ) . "\n";
	return;
}

if ( $action === 'stream-svcs-set' ) {
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$ids = array();
	foreach ( explode( ',', (string) getenv( 'ABH_SVCS' ) ) as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	$saved = function_exists( 'abh_member_stream_svc_save' )
		? abh_member_stream_svc_save( $user_id, $ids )
		: array();
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'ids' => $saved ) ) . "\n";
	return;
}

if ( $action === 'shelf-mine-seed' ) {
	global $wpdb;
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	if ( ! function_exists( 'abh_library_save' ) || ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Library or offers table is unavailable.' ) ) . "\n";
		return;
	}
	$made = array();
	foreach ( abh_test_movie_rows( 24 ) as $row ) {
		if ( count( $made ) >= 3 ) {
			break;
		}
		$saved = abh_library_save(
			$user_id,
			array(
				'tmdb_id' => (string) $row->post_name,
				'watched' => null,
				'queued'  => 1,
			)
		);
		if ( is_wp_error( $saved ) ) {
			continue;
		}
		$saved  = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $saved ) : $saved;
		$made[] = array(
			'tmdb_id' => (string) $row->post_name,
			'title'   => isset( $saved['title'] ) ? (string) $saved['title'] : '',
		);
	}
	if ( count( $made ) < 2 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Need two Next Up films.' ) ) . "\n";
		return;
	}
	$country = function_exists( 'abh_visitor_country' ) ? strtoupper( (string) abh_visitor_country() ) : 'US';
	if ( strlen( $country ) !== 2 ) {
		$country = 'US';
	}
	$svc      = 8;
	$svc_name = 'Netflix';
	$svc_logo = '/t2yhUYKgRraW1tyBRYHTT6nKSQ8.png';
	$known    = function_exists( 'abh_providers_known_ids' ) ? abh_providers_known_ids() : array();
	if ( $known && ! isset( $known[ $svc ] ) ) {
		$ids = array_keys( $known );
		$svc = isset( $ids[0] ) ? (int) $ids[0] : 0;
	}
	if ( $svc > 0 && function_exists( 'abh_providers_by_ids' ) ) {
		$meta = abh_providers_by_ids( array( $svc ) );
		if ( ! empty( $meta[ $svc ]['provider_name'] ) ) {
			$svc_name = (string) $meta[ $svc ]['provider_name'];
		}
		if ( ! empty( $meta[ $svc ]['logo_path'] ) ) {
			$svc_logo = (string) $meta[ $svc ]['logo_path'];
		}
	}
	if ( $svc < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No streaming provider ids.' ) ) . "\n";
		return;
	}
	$saved_svcs = function_exists( 'abh_member_stream_svc_save' )
		? abh_member_stream_svc_save( $user_id, array( $svc ) )
		: array();
	$tmdb_on = (string) $made[0]['tmdb_id'];
	$now     = current_time( 'mysql' );
	$table   = abh_offers_table();
	$ok      = $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$table} (tmdb_id, country, offer_type, provider_id, provider_name, logo_path, justwatch_link, source, first_seen, last_seen, gone)
			VALUES (%s, %s, 'flatrate', %d, %s, %s, '', 'tmdb', %s, %s, 0)
			ON DUPLICATE KEY UPDATE gone = 0, last_seen = VALUES(last_seen), provider_name = VALUES(provider_name), logo_path = VALUES(logo_path), source = VALUES(source)",
			$tmdb_on,
			$country,
			$svc,
			$svc_name,
			ltrim( $svc_logo, '/' ),
			$now,
			$now
		)
	);
	if ( false === $ok ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not write a test offer.' ) ) . "\n";
		return;
	}
	wp_set_current_user( $user_id );
	$items = function_exists( 'abh_shelf_collect_items' ) ? abh_shelf_collect_items() : array();
	$tmdbs = array();
	foreach ( $items as $item ) {
		$key = isset( $item['tmdb'] ) ? preg_replace( '/[^0-9]/', '', (string) $item['tmdb'] ) : '';
		if ( $key !== '' ) {
			$tmdbs[] = $key;
		}
	}
	$map = function_exists( 'abh_member_stream_offers_for_tmdbs' )
		? abh_member_stream_offers_for_tmdbs( $tmdbs, $user_id )
		: array();
	$expect = array();
	foreach ( $items as $item ) {
		$key  = isset( $item['tmdb'] ) ? preg_replace( '/[^0-9]/', '', (string) $item['tmdb'] ) : '';
		$ids  = array();
		if ( $key !== '' && ! empty( $map[ $key ] ) ) {
			foreach ( $map[ $key ] as $row ) {
				$ids[] = (int) $row['id'];
			}
		}
		$expect[] = array(
			'tmdb'  => $key,
			'title' => isset( $item['title'] ) ? (string) $item['title'] : '',
			'ids'   => $ids,
		);
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'         => true,
			'svc'        => $svc,
			'svc_name'   => $svc_name,
			'tmdb_on'    => $tmdb_on,
			'saved_svcs' => $saved_svcs,
			'expect'     => $expect,
		)
	) . "\n";
	return;
}

if ( $action === 'shelf-catalog-seed' ) {
	global $wpdb;
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	if ( ! function_exists( 'abh_library_save' ) || ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Library or offers table is unavailable.' ) ) . "\n";
		return;
	}
	$row = null;
	foreach ( abh_test_movie_rows( 24 ) as $candidate ) {
		$row = $candidate;
		break;
	}
	if ( ! $row ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No catalog film.' ) ) . "\n";
		return;
	}
	$tmdb     = preg_replace( '/[^0-9]/', '', (string) $row->post_name );
	$movie_id = (int) $row->ID;
	if ( $tmdb === '' || $movie_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Catalog film has no TMDB id.' ) ) . "\n";
		return;
	}
	$saved = abh_library_save(
		$user_id,
		array(
			'tmdb_id'       => $tmdb,
			'movie_post_id' => $movie_id,
			'watched'       => null,
			'queued'        => 1,
		)
	);
	if ( is_wp_error( $saved ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $saved->get_error_message() ) ) . "\n";
		return;
	}
	// Clear member services so the tape uses catalog avail lines, not "On your services".
	if ( function_exists( 'abh_member_stream_svc_save' ) ) {
		abh_member_stream_svc_save( $user_id, array() );
	} else {
		delete_user_meta( $user_id, 'abh_stream_svcs' );
	}
	$country = function_exists( 'abh_visitor_country' ) ? strtoupper( (string) abh_visitor_country() ) : 'US';
	if ( strlen( $country ) !== 2 ) {
		$country = 'US';
	}
	$svc      = 8;
	$svc_name = 'Netflix';
	$svc_logo = '/t2yhUYKgRraW1tyBRYHTT6nKSQ8.png';
	$known    = function_exists( 'abh_providers_known_ids' ) ? abh_providers_known_ids() : array();
	if ( $known && ! isset( $known[ $svc ] ) ) {
		$ids = array_keys( $known );
		$svc = isset( $ids[0] ) ? (int) $ids[0] : 0;
	}
	if ( $svc > 0 && function_exists( 'abh_providers_by_ids' ) ) {
		$meta = abh_providers_by_ids( array( $svc ) );
		if ( ! empty( $meta[ $svc ]['provider_name'] ) ) {
			$svc_name = (string) $meta[ $svc ]['provider_name'];
		}
		if ( ! empty( $meta[ $svc ]['logo_path'] ) ) {
			$svc_logo = (string) $meta[ $svc ]['logo_path'];
		}
	}
	if ( $svc < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No streaming provider ids.' ) ) . "\n";
		return;
	}
	$now   = current_time( 'mysql' );
	$table = abh_offers_table();
	$ok    = $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$table} (tmdb_id, country, offer_type, provider_id, provider_name, logo_path, justwatch_link, source, first_seen, last_seen, gone)
			VALUES (%s, %s, 'flatrate', %d, %s, %s, '', 'tmdb', %s, %s, 0)
			ON DUPLICATE KEY UPDATE gone = 0, last_seen = VALUES(last_seen), provider_name = VALUES(provider_name), logo_path = VALUES(logo_path), source = VALUES(source)",
			$tmdb,
			$country,
			$svc,
			$svc_name,
			ltrim( $svc_logo, '/' ),
			$now,
			$now
		)
	);
	if ( false === $ok ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not write a catalog offer.' ) ) . "\n";
		return;
	}
	$disc = 0;
	if ( function_exists( 'abh_add_edition' ) ) {
		$disc = (int) abh_add_edition(
			$movie_id,
			array(
				'format'  => 'blu-ray',
				'country' => 'US',
				'region'  => 'A',
				'label'   => 'Playwright Next Up Disc',
				'year'    => '2012',
				'discs'   => '1',
			),
			array(
				'source' => 'staff',
				'author' => 1,
			)
		);
	}
	$home_name = 'United States';
	if ( function_exists( 'abh_justwatch_view' ) ) {
		$view = abh_justwatch_view( $tmdb, '', '', '', false );
		if ( ! empty( $view['home_name'] ) ) {
			$home_name = trim( (string) $view['home_name'] );
		}
	}
	$mine = function_exists( 'abh_nextup_mine_html' )
		? abh_nextup_mine_html( $movie_id, $tmdb, array(), false, '' )
		: '';
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'        => true,
			'tmdb'      => $tmdb,
			'movie'     => $movie_id,
			'svc'       => $svc,
			'svc_name'  => $svc_name,
			'home_name' => $home_name,
			'disc'      => $disc,
			'mine_html' => $mine,
		)
	) . "\n";
	return;
}

if ( $action === 'mine-rent-chip' ) {
	global $wpdb;
	$login   = abh_test_env_text( 'ABH_TEST_LOGIN', 'abhplay1' );
	$user_id = abh_test_member_by_login( $login );
	if ( $user_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$row = null;
	foreach ( abh_test_movie_rows( 12 ) as $candidate ) {
		$row = $candidate;
		break;
	}
	if ( ! $row ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No catalog film.' ) ) . "\n";
		return;
	}
	$saved = abh_library_save(
		$user_id,
		array(
			'tmdb_id' => (string) $row->post_name,
			'watched' => 0,
			'queued'  => 0,
		)
	);
	if ( is_wp_error( $saved ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $saved->get_error_message() ) ) . "\n";
		return;
	}
	$country = function_exists( 'abh_visitor_country' ) ? strtoupper( (string) abh_visitor_country() ) : 'US';
	if ( strlen( $country ) !== 2 ) {
		$country = 'US';
	}
	$svc      = 10;
	$svc_name = 'Amazon Video';
	$svc_logo = '/jn6TLbtaTZntTRX9UYucHJvpQx1.png';
	$known    = function_exists( 'abh_providers_known_ids' ) ? abh_providers_known_ids() : array();
	if ( $known && ! isset( $known[ $svc ] ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Amazon Video is not in the catalog.' ) ) . "\n";
		return;
	}
	if ( function_exists( 'abh_providers_by_ids' ) ) {
		$meta = abh_providers_by_ids( array( $svc ) );
		if ( ! empty( $meta[ $svc ]['provider_name'] ) ) {
			$svc_name = (string) $meta[ $svc ]['provider_name'];
		}
		if ( ! empty( $meta[ $svc ]['logo_path'] ) ) {
			$svc_logo = (string) $meta[ $svc ]['logo_path'];
		}
	}
	$saved_svcs = function_exists( 'abh_member_stream_svc_save' )
		? abh_member_stream_svc_save( $user_id, array( $svc ) )
		: array();
	$tmdb = preg_replace( '/[^0-9]/', '', (string) $row->post_name );
	$now  = current_time( 'mysql' );
	$table = abh_offers_table();
	$ok    = $wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$table} (tmdb_id, country, offer_type, provider_id, provider_name, logo_path, justwatch_link, source, first_seen, last_seen, gone)
			VALUES (%s, %s, 'rent', %d, %s, %s, '', 'tmdb', %s, %s, 0)
			ON DUPLICATE KEY UPDATE gone = 0, last_seen = VALUES(last_seen), provider_name = VALUES(provider_name), logo_path = VALUES(logo_path), source = VALUES(source)",
			$tmdb,
			$country,
			$svc,
			$svc_name,
			ltrim( $svc_logo, '/' ),
			$now,
			$now
		)
	);
	if ( false === $ok ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not write a rent offer.' ) ) . "\n";
		return;
	}
	wp_set_current_user( $user_id );
	$map  = function_exists( 'abh_member_stream_offers_for_tmdbs' )
		? abh_member_stream_offers_for_tmdbs( array( $tmdb ), $user_id )
		: array();
	$html = ( ! empty( $map[ $tmdb ] ) && function_exists( 'abh_member_stream_logos_markup' ) )
		? abh_member_stream_logos_markup( $map[ $tmdb ] )
		: '';
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'         => true,
			'svc'        => $svc,
			'svc_name'   => $svc_name,
			'tmdb'       => $tmdb,
			'saved_svcs' => $saved_svcs,
			'html'       => $html,
		)
	) . "\n";
	return;
}

if ( $action === 'stream-svcs-catalog' ) {
	$country = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$rows    = function_exists( 'abh_providers_all' ) ? abh_providers_all( $country ) : array();
	$prefer  = array( 8 => true, 337 => true, 15 => true, 9 => true, 350 => true );
	$by_id   = array();
	$picks   = array();
	foreach ( (array) $rows as $row ) {
		$name = isset( $row['provider_name'] ) ? (string) $row['provider_name'] : '';
		$id   = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
		if ( $id < 1 || $name === '' ) {
			continue;
		}
		if ( function_exists( 'abh_providers_is_channel_addon' ) && abh_providers_is_channel_addon( $name ) ) {
			continue;
		}
		$item = array(
			'id'   => $id,
			'name' => $name,
		);
		$by_id[ $id ] = $item;
	}
	foreach ( array_keys( $prefer ) as $id ) {
		if ( isset( $by_id[ $id ] ) ) {
			$picks[] = $by_id[ $id ];
			unset( $by_id[ $id ] );
		}
		if ( count( $picks ) >= 2 ) {
			break;
		}
	}
	foreach ( $by_id as $item ) {
		if ( count( $picks ) >= 2 ) {
			break;
		}
		$picks[] = $item;
	}
	$addon = '';
	foreach ( (array) $rows as $row ) {
		$name = isset( $row['provider_name'] ) ? (string) $row['provider_name'] : '';
		if ( $name !== '' && function_exists( 'abh_providers_is_channel_addon' ) && abh_providers_is_channel_addon( $name ) ) {
			$addon = $name;
			break;
		}
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'country' => $country,
			'picks'   => $picks,
			'addon'   => $addon,
		)
	) . "\n";
	return;
}

if ( $action === 'approve' ) {
	global $wpdb;
	$token = (string) getenv( 'ABH_COMMENT_TOKEN' );
	$ids   = array();
	if ( $token !== '' ) {
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_content LIKE %s",
				'%' . $wpdb->esc_like( $token ) . '%'
			)
		);
		foreach ( (array) $found as $comment_id ) {
			wp_set_comment_status( (int) $comment_id, 'approve' );
			$ids[] = (int) $comment_id;
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ids' => $ids ) ) . "\n";
	return;
}

function abh_test_ensure_member( $login, $pass ) {
	$names = array(
		'abhplay1' => 'Play Member',
		'abhplay2' => 'Play Other',
		'abhplay3' => 'Play Third',
	);
	$email = $login . '@example.com';
	$user  = get_user_by( 'login', $login );
	if ( ! $user ) {
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => $pass,
				'display_name' => $names[ $login ],
				'nickname'     => $names[ $login ],
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			$error = $user_id->get_error_message();
			if ( strpos( $error, 'already exists' ) !== false || strpos( $error, 'exists' ) !== false ) {
				$user = get_user_by( 'login', $login );
				if ( $user ) {
					$user_id = (int) $user->ID;
				} else {
					echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $error ) ) . "\n";
					return null;
				}
			} else {
				echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $error ) ) . "\n";
				return null;
			}
		}
	} else {
		$user_id = (int) $user->ID;
	}
	wp_set_password( $pass, $user_id );
	wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => $names[ $login ],
			'nickname'     => $names[ $login ],
		)
	);
	$user_obj = new WP_User( $user_id );
	$user_obj->set_role( 'subscriber' );
	update_user_meta( $user_id, 'abh_email_verified', '1' );
	return (int) $user_id;
}

$social = (string) get_option( 'abh_social_enabled', '0' );
update_option( 'abh_social_enabled', '1', true );
// The suite reads the Collection and Missing editions view titles, and both
// views disappear when the admin switch is off. That switch is a saved option,
// so a run that follows someone turning collections off would otherwise fail on
// state no test in this suite set.
if ( function_exists( 'abh_collection_set_enabled' ) ) {
	abh_collection_set_enabled( true );
}
if ( function_exists( 'abh_profile_register_rewrites' ) ) {
	abh_profile_register_rewrites();
}

$pass  = 'Local-playwright-1';
$made  = array();
foreach ( $logins as $login ) {
	$user_id = abh_test_ensure_member( $login, $pass );
	if ( $user_id === null ) {
		return;
	}
	$made[ $login ] = (int) $user_id;
}

echo "\nABH_JSON:" . wp_json_encode(
	array(
		'social' => $social,
		'users'  => $made,
	)
) . "\n";
