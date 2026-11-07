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
	delete_user_meta( $user_id, 'abh_profile_public' );
	delete_user_meta( $user_id, 'abh_show_pinboard' );
	delete_user_meta( $user_id, 'abh_show_activity' );
	delete_user_meta( $user_id, 'abh_show_bio' );
	delete_user_meta( $user_id, 'abh_profile_bio' );
	delete_user_meta( $user_id, 'abh_profile_collage' );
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

// A throwaway member whose only job is to hold a rating on a film nobody else
// has rated, so deleting the account is the only thing that can change that
// film's average.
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
			'stats'      => abh_library_avg_rating_query( $tmdb ),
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
		'stats'           => array(
			'avg'   => 0,
			'count' => 0,
		),
		'meta'            => null,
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
			$report['stats']   = abh_library_avg_rating_query( $tmdb );
			$post_id           = abh_library_resolve_movie_post_id( $tmdb );
			if ( $post_id ) {
				$report['meta'] = get_post_meta( $post_id, '_abh_avg_rating', true );
			}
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
	if ( function_exists( 'abh_refresh_movie_avg_rating' ) ) {
		abh_refresh_movie_avg_rating( $tmdb );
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
			'stats'   => abh_library_avg_rating_query( $tmdb ),
		)
	) . "\n";
	return;
}

if ( $action === 'sweep-orphans' ) {
	global $wpdb;
	$orphan = 999999001;
	$tmdb   = (string) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT tmdb_id FROM ' . abh_library_table() . ' WHERE user_id = %d LIMIT 1',
			$orphan
		)
	);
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
		'stats'        => array(
			'avg'   => 0,
			'count' => 0,
		),
		'meta'         => null,
	);
	if ( $tmdb !== '' ) {
		$report['stats'] = abh_library_avg_rating_query( $tmdb );
		$post_id         = abh_library_resolve_movie_post_id( $tmdb );
		if ( $post_id ) {
			$report['meta'] = get_post_meta( $post_id, '_abh_avg_rating', true );
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( $report ) . "\n";
	return;
}

if ( $action === 'unrated' ) {
	$post_id = abh_test_unrated_movie_id();
	if ( $post_id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No movie without ratings.' ) ) . "\n";
		return;
	}
	$path = wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
	$name = get_post_meta( $post_id, 'cf_movie_name', true );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'path'  => is_string( $path ) ? $path : '',
			'title' => is_string( $name ) && $name !== '' ? $name : get_the_title( $post_id ),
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
