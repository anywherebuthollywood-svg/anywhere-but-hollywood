<?php
/**
 * Local-only helpers for the taste Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * The suite needs a member with a real history — ratings, a viewing, a
 * watchlist row, a public comment and a private note that must never surface —
 * and it needs the pool to contain a film the ranking should reach. Both are
 * built here from the catalog itself rather than from fixed ids, so the test
 * does not break when a film is unpublished.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'seed';
$login  = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhtaste';
$pass   = getenv( 'ABH_TEST_PASSWORD' ) ? getenv( 'ABH_TEST_PASSWORD' ) : 'Local-playwright-1';
$token  = 'abhtastenote';

function abh_taste_test_user( $login, $pass ) {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		return $user;
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.com',
			'user_pass'    => $pass,
			'display_name' => 'Taste Member',
			'nickname'     => 'Taste Member',
			'role'         => 'subscriber',
		)
	);
	return is_wp_error( $user_id ) ? false : get_userdata( $user_id );
}

function abh_taste_test_reset( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	if ( function_exists( 'abh_library_table' ) && function_exists( 'abh_library_delete_row' ) ) {
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d', $user_id ) );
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
		wp_delete_comment( (int) $comment->comment_ID, true );
	}
	if ( function_exists( 'abh_taste_forget' ) ) {
		abh_taste_forget( $user_id );
	}
}

/**
 * The pool the ranking can draw from, in catalog order, films with a readable
 * writeup and at least one genre.
 */
function abh_taste_test_pool() {
	$ids = get_posts(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'fields'      => 'ids',
			'numberposts' => -1,
			'meta_query'  => array(
				array(
					'key'     => 'abh_editorial',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	if ( ! $ids ) {
		return array();
	}
	update_meta_cache( 'post', $ids );
	$pool = array();
	foreach ( $ids as $id ) {
		if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $id ) ) {
			continue;
		}
		if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $id ) ) {
			continue;
		}
		if ( trim( (string) get_post_meta( $id, 'cf_genres', true ) ) === '' ) {
			continue;
		}
		$pool[] = (int) $id;
	}
	return $pool;
}

function abh_taste_test_genres( $id ) {
	$genres = array_map( 'trim', explode( ',', (string) get_post_meta( (int) $id, 'cf_genres', true ) ) );
	return array_values( array_filter( array_map( 'strtolower', $genres ) ) );
}

function abh_taste_test_label( $id ) {
	$label = function_exists( 'abh_claude_movie_label_parts' )
		? abh_claude_movie_label_parts( $id )
		: array( 'title' => get_the_title( $id ), 'year' => '' );
	$title = $label['title'] !== '' ? $label['title'] : get_the_title( $id );
	return $label['year'] !== '' ? $title . ' (' . $label['year'] . ')' : $title;
}

if ( $action === 'seed' ) {
	$user = abh_taste_test_user( $login, $pass );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the taste member.' ) ) . "\n";
		return;
	}
	abh_taste_test_reset( $user->ID );
	update_user_meta( $user->ID, 'abh_profile_public', '1' );

	$pool = abh_taste_test_pool();
	if ( count( $pool ) < 8 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Not enough films with writeups to seed from.' ) ) . "\n";
		return;
	}

	$groups = array();
	foreach ( $pool as $id ) {
		foreach ( abh_taste_test_genres( $id ) as $genre ) {
			$groups[ $genre ][] = $id;
		}
	}
	uasort(
		$groups,
		function ( $a, $b ) {
			return count( $b ) <=> count( $a );
		}
	);

	// A hub is only useful when the ranking has something to reach for: a film
	// outside the seeds that shares at least two genres with them, which is what
	// clears the fingerprint score's own floor.
	$hub       = '';
	$seeds     = array();
	$expected  = 0;
	$shared    = 0;
	foreach ( $groups as $genre => $ids ) {
		if ( count( $ids ) < 5 ) {
			continue;
		}
		$trio   = array_slice( $ids, 0, 3 );
		$wanted = array();
		foreach ( $trio as $id ) {
			foreach ( abh_taste_test_genres( $id ) as $term ) {
				$wanted[ $term ] = true;
			}
		}
		$best_id = 0;
		$best    = 0;
		foreach ( $pool as $id ) {
			if ( in_array( $id, $trio, true ) ) {
				continue;
			}
			$hits = 0;
			foreach ( abh_taste_test_genres( $id ) as $term ) {
				if ( isset( $wanted[ $term ] ) ) {
					$hits++;
				}
			}
			if ( $hits > $best ) {
				$best    = $hits;
				$best_id = $id;
			}
		}
		if ( $best >= 2 ) {
			$hub      = $genre;
			$seeds    = $trio;
			$expected = $best_id;
			$shared   = $best;
			break;
		}
	}
	if ( ! $seeds ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No genre hub with a two-genre neighbour.' ) ) . "\n";
		return;
	}

	$avoid = 0;
	foreach ( $pool as $id ) {
		if ( ! in_array( $id, $seeds, true ) && $id !== $expected ) {
			$avoid = $id;
		}
	}

	$token   = $token . substr( md5( (string) $user->ID . microtime() ), 0, 6 );
	$ratings = array( 5, 5, 4 );
	$saved   = array();
	foreach ( $seeds as $index => $post_id ) {
		$result = abh_library_save(
			$user->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $post_id ),
				'movie_post_id' => (int) $post_id,
				'rating'        => $ratings[ $index ],
				// The private note: read by the ranking, never to be printed.
				'notes'         => 0 === $index
					? $token . ' — a ' . $hub . ' night. The print was rough, the room was cold, and it was still the best two hours of the month.'
					: '',
				'watched'       => 1,
				'viewings'      => array(
					array(
						'watched_at' => gmdate( 'Y-m-d' ),
						'format'     => 'Blu-Ray',
					),
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $result->get_error_message() ) ) . "\n";
			return;
		}
		$saved[] = (int) $post_id;
	}

	// One watchlist row: intent rather than memory.
	foreach ( $groups[ $hub ] as $id ) {
		if ( in_array( $id, $saved, true ) ) {
			continue;
		}
		abh_library_save(
			$user->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $id ),
				'movie_post_id' => (int) $id,
				'watched'       => 0,
			)
		);
		break;
	}

	// One one-star film, so the ranking has something to push down.
	if ( $avoid ) {
		abh_library_save(
			$user->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $avoid ),
				'movie_post_id' => (int) $avoid,
				'rating'        => 1,
				'watched'       => 1,
			)
		);
	}

	$comment_id = wp_insert_comment(
		array(
			'comment_post_ID'      => $saved[0],
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'comment_content'      => 'Second time round and the ending still lands.',
			'comment_approved'     => 1,
			'user_id'              => $user->ID,
		)
	);
	update_user_meta( $user->ID, 'abh_taste_test_token', $token );

	$path = wp_parse_url( abh_profile_url( $user ), PHP_URL_PATH );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'                     => true,
			'user_id'                => (int) $user->ID,
			'login'                  => $login,
			'password'               => $pass,
			'profile'                => is_string( $path ) ? $path : '',
			'hub'                    => $hub,
			'seeds'                  => array_map( 'abh_taste_test_label', $saved ),
			'expected_id'            => (int) $expected,
			'expected'               => abh_taste_test_label( $expected ),
			'expected_shared_genres' => (int) $shared,
			'comment'                => (int) $comment_id,
			'token'                  => $token,
		)
	) . "\n";
	return;
}


if ( $action === 'probe' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}
	$token = (string) get_user_meta( $user->ID, 'abh_taste_test_token', true );
	wp_set_current_user( $user->ID );

	$started = microtime( true );
	$data    = abh_taste_recommend( $user->ID, 12, true );
	$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );

	$profile = abh_taste_profile( $user->ID );
	$items   = array();
	foreach ( $data['items'] as $item ) {
		$items[] = array(
			'id'      => (int) $item['id'],
			'title'   => (string) $item['title'],
			'reason'  => (string) $item['reason'],
			'reasons' => array_values( (array) $item['reasons'] ),
		);
	}
	$encoded = wp_json_encode( $data );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'            => true,
			'items'         => $items,
			'count'         => count( $items ),
			'signals'       => array_map( 'intval', $data['signals'] ),
			'basis'         => (string) $data['basis'],
			'ms'            => $elapsed,
			'leak'          => $token !== '' && strpos( $encoded, $token ) !== false,
			'topics'        => array_slice( array_keys( $profile['topics'] ), 0, 8 ),
			'library_ids'   => array_map( 'intval', array_keys( $profile['films'] ) ),
			// A different user id must never rank, even while this one is signed in.
			'foreign_basis' => (string) abh_taste_recommend( 999999, 12 )['basis'],
		)
	) . "\n";
	return;
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		abh_taste_test_reset( $user->ID );
		delete_user_meta( $user->ID, 'abh_taste_test_token' );
		wp_delete_user( $user->ID );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Unknown action ' . $action ) ) . "\n";

