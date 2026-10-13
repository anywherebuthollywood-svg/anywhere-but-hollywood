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
	delete_user_meta( $user_id, 'abh_profile_bio' );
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

if ( $action === 'unrated' ) {
	global $wpdb;
	$table   = abh_library_table();
	$post_id = (int) $wpdb->get_var(
		"SELECT p.ID FROM {$wpdb->posts} p
		LEFT JOIN {$table} l ON l.tmdb_id = p.post_name AND l.rating BETWEEN 1 AND 5
		WHERE p.post_type = 'movie' AND p.post_status = 'publish' AND p.post_name REGEXP '^[0-9]+$'
		GROUP BY p.ID
		HAVING COUNT(l.id) = 0
		ORDER BY p.ID DESC
		LIMIT 1"
	);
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
