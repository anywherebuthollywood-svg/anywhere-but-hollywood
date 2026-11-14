<?php
/**
 * Local-only helpers for the Conjure Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * The tab promises a pick from the member's own shelf — the Someday stack, films
 * saved and not yet watched — and never one from Next Up, which is already the
 * answer to "what next", nor from the Watched journal, which would be a rerun.
 * Proving that needs a member whose shelf says all of it at once, so the seeder
 * files real catalog films on each and hands the spec their ids: a pair on
 * Someday, which share a vibe label so the pills have something to answer, and
 * one apiece on Watched and Next Up.
 *
 * The shelf also holds one film there is no way to watch anywhere, because a
 * pick carries a + onto Next Up and a queued film nothing streams and nothing
 * was pressed of is a dead end (see abh_conjure_watchable_ids()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'seed';
$login  = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhconjure';
$pass   = getenv( 'ABH_TEST_PASSWORD' ) ? getenv( 'ABH_TEST_PASSWORD' ) : 'Local-playwright-1';

function abh_conjure_test_user( $login, $pass ) {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		return $user;
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.com',
			'user_pass'    => $pass,
			'display_name' => 'Conjure Member',
			'nickname'     => 'Conjure Member',
			'role'         => 'subscriber',
		)
	);
	return is_wp_error( $user_id ) ? false : get_userdata( $user_id );
}

function abh_conjure_test_reset( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_table' ) || ! function_exists( 'abh_library_delete_row' ) ) {
		return;
	}
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d', $user_id ) );
	foreach ( (array) $ids as $row_id ) {
		abh_library_delete_row( (int) $row_id, $user_id );
	}
	if ( function_exists( 'abh_taste_forget' ) ) {
		abh_taste_forget( $user_id );
	}
}

/**
 * The first two films in the list that share a vibe label.
 *
 * The tab's pills are the labels two shelf films have in common (see
 * abh_conjure_stack_moods()), so a one-film shelf answers no pill at all and the
 * pill row comes back empty however healthy the tool is. A pair is what makes a
 * pill something the shelf can answer.
 *
 * @param int[] $ids
 * @return int[] Two film ids, or an empty array when no two share a label.
 */
function abh_conjure_test_pair( $ids ) {
	$seen = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		foreach ( abh_conjure_terms_for_post( $id ) as $term ) {
			$label = abh_conjure_flavor_label( $term );
			if ( $label === '' ) {
				continue;
			}
			if ( isset( $seen[ $label ] ) && $seen[ $label ] !== $id ) {
				return array( $seen[ $label ], $id );
			}
			$seen[ $label ] = $id;
		}
	}
	return array();
}

/**
 * Catalog films a conjure can plausibly offer: a published film with a slug
 * that is its TMDB id, a writeup, and at least one genre — and one there is some
 * way to watch, since that is the pool's own rule (see
 * abh_conjure_watchable_ids()). A shelf film with no offer in any country and no
 * pressing is not a pick, so seeding one would test nothing but the gate.
 *
 * `pair` is two of those films that share a vibe label, which is what the tab's
 * pills are made of; `spare` is two more, for the shelves the pool must not
 * draw from.
 *
 * Films that already carry `cf_keywords` come first, so the vibe pills the tab
 * fetches on load are answered from post meta instead of the network — the
 * suite should not depend on TMDB being reachable to prove a shelf rule.
 *
 * The same sweep hands back one film of the other kind, `dark`: a valid catalog
 * film with nothing to watch it on, which the seed files on the shelf so the
 * spec can prove it never comes back. It is null when the catalog holds none, and
 * the spec skips rather than asserting on a film that does not exist.
 *
 * @return array{pair: int[], spare: int[], dark: array|null}
 */
function abh_conjure_test_films() {
	$ids = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		)
	);
	if ( ! $ids ) {
		return array( 'pair' => array(), 'spare' => array(), 'dark' => null );
	}
	update_meta_cache( 'post', $ids );
	$valid = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $id ) ) {
			continue;
		}
		if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $id ) ) {
			continue;
		}
		if ( trim( (string) get_post_meta( $id, 'cf_genres', true ) ) === '' ) {
			continue;
		}
		if ( ! preg_match( '/^[0-9]+$/', (string) get_post_field( 'post_name', $id ) ) ) {
			continue;
		}
		$valid[] = $id;
	}
	// One batched read of the archive for the whole catalog rather than a pair
	// of queries per film.
	$watchable = array_fill_keys( abh_conjure_watchable_ids( $valid ), true );
	$prepared  = array();
	$bare      = array();
	$dark      = array();
	foreach ( $valid as $id ) {
		if ( ! isset( $watchable[ $id ] ) ) {
			$dark[] = $id;
			continue;
		}
		if ( metadata_exists( 'post', $id, 'cf_keywords' ) ) {
			$prepared[] = $id;
		} else {
			$bare[] = $id;
		}
	}
	// The pair comes off the top of the list, because a shared label is what the
	// pills are made of; the two spares fill the shelves the pool must ignore.
	$pair = abh_conjure_test_pair( $prepared );
	if ( count( $pair ) < 2 ) {
		return array( 'pair' => array(), 'spare' => array(), 'dark' => null );
	}
	$spare = array();
	foreach ( array_merge( $prepared, $bare ) as $id ) {
		if ( in_array( $id, $pair, true ) ) {
			continue;
		}
		$spare[] = $id;
		if ( count( $spare ) >= 2 ) {
			break;
		}
	}
	// Prefer a film something has already looked for and found nothing: its
	// verdict is in, where a film nobody has asked about only has not been read
	// yet. The offers pass may still find one anywhere, which would end the film's
	// spell in this role — the spec reads the answer fresh rather than assuming
	// last week's shelf.
	$looked = array();
	$unread = array();
	foreach ( $dark as $id ) {
		$stamped = (int) get_post_meta( $id, 'abh_physical_refreshed_at', true ) > 0
			|| trim( (string) get_post_meta( $id, 'abh_physical_search_rev', true ) ) !== '';
		if ( $stamped ) {
			$looked[] = $id;
		} else {
			$unread[] = $id;
		}
	}
	$dark_id = $looked ? $looked[0] : ( $unread ? $unread[0] : 0 );
	return array(
		'pair'  => $pair,
		'spare' => $spare,
		'dark'  => $dark_id > 0 ? array(
			'id'    => $dark_id,
			'title' => (string) get_the_title( $dark_id ),
			'url'   => (string) get_permalink( $dark_id ),
		) : null,
	);
}

/**
 * File one film on one shelf: watched, someday (saved, unwatched, unqueued),
 * or Next Up (queued, unwatched).
 */
function abh_conjure_test_shelf( $user_id, $post_id, $state ) {
	$post_id = (int) $post_id;
	$watched = $state === 'watched' ? 1 : 0;
	$queued  = $state === 'nextup' ? 1 : 0;
	$data    = array(
		'tmdb_id'       => (string) get_post_field( 'post_name', $post_id ),
		'movie_post_id' => $post_id,
		'watched'       => $watched,
		'queued'        => $queued,
	);
	if ( $watched ) {
		$data['viewings'] = array(
			array(
				'watched_at' => gmdate( 'Y-m-d' ),
				'format'     => 'Blu-Ray',
			),
		);
	}
	return abh_library_save( (int) $user_id, $data );
}

/**
 * One film as the spec sees it: its id, its title, and its own page — which is
 * where its vibe pills live, so the spec can open one and prove the pill is a
 * door into the modal and not a trip elsewhere.
 */
function abh_conjure_test_entry( $post_id ) {
	$post_id = (int) $post_id;
	return array(
		'id'    => $post_id,
		'title' => (string) get_the_title( $post_id ),
		'url'   => (string) get_permalink( $post_id ),
	);
}

if ( $action === 'seed' ) {
	$user = abh_conjure_test_user( $login, $pass );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the conjure member.' ) ) . "\n";
		return;
	}
	abh_conjure_test_reset( $user->ID );

	$films = abh_conjure_test_films();
	if ( count( $films['pair'] ) < 2 || count( $films['spare'] ) < 2 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Not enough watchable films with writeups to seed from.' ) ) . "\n";
		return;
	}

	// A fourth film on Someday with nothing to watch it on. It is on the shelf
	// and still must never come back: the + on a result files the film on Next
	// Up, so a pick nothing streams and nothing was pressed of has no business
	// in the row.
	$dark = null;
	if ( ! empty( $films['dark'] ) ) {
		$result = abh_conjure_test_shelf( $user->ID, (int) $films['dark']['id'], 'someday' );
		if ( ! is_wp_error( $result ) ) {
			$dark = $films['dark'];
		}
	}

	// The pair shares a vibe label, so the shelf has pills to answer; both are
	// watchable, so both are picks.
	$someday = array();
	foreach ( $films['pair'] as $post_id ) {
		$result = abh_conjure_test_shelf( $user->ID, $post_id, 'someday' );
		if ( is_wp_error( $result ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $result->get_error_message() ) ) . "\n";
			return;
		}
		$someday[] = abh_conjure_test_entry( $post_id );
	}

	$seeded = array();
	foreach ( array( 'watched', 'nextup' ) as $index => $state ) {
		$post_id = (int) $films['spare'][ $index ];
		$result  = abh_conjure_test_shelf( $user->ID, $post_id, $state );
		if ( is_wp_error( $result ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $result->get_error_message() ) ) . "\n";
			return;
		}
		$seeded[ $state ] = abh_conjure_test_entry( $post_id );
	}

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'       => true,
			'login'    => $login,
			'password' => $pass,
			'watched'  => $seeded['watched'],
			'someday'  => $someday,
			'nextup'   => $seeded['nextup'],
			'dark'     => $dark,
		)
	) . "\n";
	return;
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		abh_conjure_test_reset( $user->ID );
		wp_delete_user( $user->ID );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

