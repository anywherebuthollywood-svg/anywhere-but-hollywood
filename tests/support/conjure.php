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
	if ( function_exists( 'abh_conjure_forget_shown' ) ) {
		abh_conjure_forget_shown( $user_id );
	} else {
		delete_user_meta( $user_id, 'abh_conjure_shown' );
	}
	delete_user_meta( $user_id, 'abh_stream_svcs' );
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
	$dark_ids = array_values( array_unique( array_merge( $looked, $unread ) ) );
	return array(
		'pair'     => $pair,
		'spare'    => $spare,
		'dark_ids' => $dark_ids,
		'dark'     => $dark_id > 0 ? array(
			'id'    => $dark_id,
			'title' => (string) get_the_title( $dark_id ),
			'url'   => (string) get_permalink( $dark_id ),
			'hunt'  => function_exists( 'abh_conjure_avail_map' )
				? ! empty( abh_conjure_avail_map( array( $dark_id ) )[ $dark_id ]['hunt'] )
				: ( function_exists( 'abh_avail_state' )
					? ! empty( abh_avail_state( $dark_id, (string) get_post_field( 'post_name', $dark_id ), false )['hunt'] )
					: false ),
		) : null,
	);
}

/**
 * Pad Someday until Conjure unlocks, using films the pool will not offer
 * (nothing to watch) and dummy TMDB rows if the catalog runs out.
 */
function abh_conjure_test_pad_stack( $user_id, $have, $skip_ids = array(), $dark_ids = array(), $want = null ) {
	$need = $want === null
		? ( function_exists( 'abh_conjure_stack_need' ) ? abh_conjure_stack_need() : 10 )
		: max( 0, (int) $want );
	$have = (int) $have;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || $have >= $need ) {
		return $have;
	}
	$skip = array();
	foreach ( (array) $skip_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$skip[ $id ] = true;
		}
	}
	foreach ( (array) $dark_ids as $id ) {
		if ( $have >= $need ) {
			break;
		}
		$id = (int) $id;
		if ( $id < 1 || isset( $skip[ $id ] ) ) {
			continue;
		}
		$result = abh_conjure_test_shelf( $user_id, $id, 'someday' );
		if ( is_wp_error( $result ) ) {
			continue;
		}
		$skip[ $id ] = true;
		$have++;
	}
	$n = 0;
	while ( $have < $need && $n < 250 ) {
		$n++;
		$tmdb = (string) ( 900000000 + $n );
		$result = abh_library_save(
			$user_id,
			array(
				'tmdb_id' => $tmdb,
				'watched' => 0,
				'queued'  => 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			continue;
		}
		$have++;
	}
	return $have;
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
				'format'     => 'Blu-ray',
			),
		);
	}
	return abh_library_save( (int) $user_id, $data );
}

/**
 * Home-country provider ids a film currently streams on.
 *
 * @param int $post_id
 * @return int[]
 */
function abh_conjure_test_home_providers( $post_id ) {
	global $wpdb;
	$post_id = (int) $post_id;
	$tmdb    = preg_replace( '/[^0-9]/', '', (string) get_post_field( 'post_name', $post_id ) );
	if ( $tmdb === '' || ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return array();
	}
	$home = function_exists( 'abh_visitor_country' ) ? strtoupper( (string) abh_visitor_country() ) : 'US';
	if ( strlen( $home ) !== 2 ) {
		$home = 'US';
	}
	$table = abh_offers_table();
	$ids   = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT provider_id FROM {$table} WHERE gone = 0 AND tmdb_id = %s AND country = %s AND provider_id > 0",
			$tmdb,
			$home
		)
	);
	return array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
}

/**
 * A catalog provider the spec can save, plus which Someday films sit on it.
 *
 * Prefers a service only one of the pair streams on, so the toggle can prove
 * it dropped the other. Falls back to a shared service, then to any catalog
 * id neither film has (an empty mine pool).
 *
 * @param array<int,array{id:int}> $someday
 * @return array{provider_id:int,on:int[],off:int[]}|null
 */
function abh_conjure_test_mine( $someday ) {
	if ( count( $someday ) < 2 ) {
		return null;
	}
	$a = (int) $someday[0]['id'];
	$b = (int) $someday[1]['id'];
	$pa = abh_conjure_test_home_providers( $a );
	$pb = abh_conjure_test_home_providers( $b );
	$known = function_exists( 'abh_providers_known_ids' ) ? abh_providers_known_ids() : array();
	$pick  = static function ( $candidates ) use ( $known ) {
		foreach ( (array) $candidates as $pid ) {
			$pid = (int) $pid;
			if ( $pid < 1 ) {
				continue;
			}
			if ( $known && ! isset( $known[ $pid ] ) ) {
				continue;
			}
			return $pid;
		}
		return 0;
	};
	$only_a = $pick( array_diff( $pa, $pb ) );
	if ( $only_a > 0 ) {
		return array(
			'provider_id' => $only_a,
			'on'          => array( $a ),
			'off'         => array( $b ),
		);
	}
	$only_b = $pick( array_diff( $pb, $pa ) );
	if ( $only_b > 0 ) {
		return array(
			'provider_id' => $only_b,
			'on'          => array( $b ),
			'off'         => array( $a ),
		);
	}
	$shared = $pick( array_intersect( $pa, $pb ) );
	if ( $shared > 0 ) {
		return array(
			'provider_id' => $shared,
			'on'          => array( $a, $b ),
			'off'         => array(),
		);
	}
	$absent = 0;
	if ( function_exists( 'abh_providers_all' ) ) {
		$have = array_fill_keys( array_merge( $pa, $pb ), true );
		foreach ( abh_providers_all() as $row ) {
			$pid = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
			if ( $pid > 0 && ! isset( $have[ $pid ] ) ) {
				$absent = $pid;
				break;
			}
		}
	}
	if ( $absent < 1 ) {
		return null;
	}
	return array(
		'provider_id' => $absent,
		'on'          => array(),
		'off'         => array( $a, $b ),
	);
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

	$skip = array_merge( $films['pair'], $films['spare'] );
	if ( $dark ) {
		$skip[] = (int) $dark['id'];
	}
	$pad = 100;
	if ( function_exists( 'abh_stack_progression_unlock_at' ) ) {
		$pad = max(
			abh_stack_progression_unlock_at( 'streaming' ),
			abh_stack_progression_unlock_at( 'mood' ),
			abh_stack_progression_unlock_at( 'years' ),
			abh_stack_progression_unlock_at( 'random' )
		);
	}
	abh_conjure_test_pad_stack( $user->ID, count( $someday ) + ( $dark ? 1 : 0 ), $skip, isset( $films['dark_ids'] ) ? $films['dark_ids'] : array(), $pad );

	$here   = array();
	$abroad = array();
	if ( function_exists( 'abh_conjure_avail_map' ) ) {
		$map = abh_conjure_avail_map( wp_list_pluck( $someday, 'id' ) );
		foreach ( $someday as $film ) {
			$id = (int) $film['id'];
			if ( ! empty( $map[ $id ]['local'] ) ) {
				$here[] = $id;
			}
			if ( ! empty( $map[ $id ]['intl'] ) ) {
				$abroad[] = $id;
			}
		}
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
			'mine'     => abh_conjure_test_mine( $someday ),
			'here'     => $here,
			'abroad'   => $abroad,
		)
	) . "\n";
	return;
}

if ( $action === 'pad-seen' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	wp_set_current_user( $user->ID );
	$need = function_exists( 'abh_conjure_saw_need' ) ? abh_conjure_saw_need() : 5;
	$have = 0;
	if ( function_exists( 'abh_library_list_counts' ) ) {
		$counts = abh_library_list_counts();
		$have   = isset( $counts['watched'] ) ? (int) $counts['watched'] : 0;
	}
	$n = 0;
	while ( $have < $need && $n < 20 ) {
		$n++;
		$result = abh_library_save(
			$user->ID,
			array(
				'tmdb_id' => (string) ( 910000000 + $n ),
				'watched' => 1,
				'queued'  => 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			continue;
		}
		$have++;
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'watched' => $have ) ) . "\n";
	return;
}

if ( $action === 'stream-svcs' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$raw = (string) getenv( 'ABH_SVCS' );
	if ( $raw === '' ) {
		delete_user_meta( $user->ID, 'abh_stream_svcs' );
		if ( function_exists( 'abh_conjure_forget_shown' ) ) {
			abh_conjure_forget_shown( $user->ID );
		} else {
			delete_user_meta( $user->ID, 'abh_conjure_shown' );
		}
		echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'ids' => array() ) ) . "\n";
		return;
	}
	$ids = array();
	foreach ( explode( ',', $raw ) as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	$saved = function_exists( 'abh_member_stream_svc_save' )
		? abh_member_stream_svc_save( $user->ID, $ids )
		: array();
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'ids' => $saved ) ) . "\n";
	return;
}

if ( $action === 'mood-voice' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	$ids = array();
	foreach ( (array) getenv( 'ABH_POST_IDS' ) as $raw ) {
		foreach ( explode( ',', (string) $raw ) as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
	}
	$ids = array_values( array_unique( $ids ) );
	if ( count( $ids ) < 2 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Need at least two films.' ) ) . "\n";
		return;
	}
	_prime_post_caches( $ids, true, true );
	$moods = function_exists( 'abh_conjure_stack_moods' ) ? abh_conjure_stack_moods( $ids ) : array();
	$pool  = count( $ids );
	$cap   = $pool <= 24 ? 2 : 1;
	$labels_on = array();
	foreach ( $ids as $pid ) {
		$labels_on[ $pid ] = array();
		foreach ( abh_conjure_terms_for_post( $pid ) as $term ) {
			$label = abh_conjure_flavor_label( $term );
			if ( $label !== '' ) {
				$labels_on[ $pid ][ $label ] = true;
			}
		}
	}
	$unique_on = array_fill_keys( $ids, 0 );
	foreach ( (array) $moods as $mood ) {
		$label = isset( $mood['label'] ) ? (string) $mood['label'] : '';
		if ( $label === '' ) {
			continue;
		}
		$have = array();
		foreach ( $ids as $pid ) {
			if ( ! empty( $labels_on[ $pid ][ $label ] ) ) {
				$have[] = $pid;
			}
		}
		if ( count( $have ) === 1 ) {
			$unique_on[ $have[0] ]++;
		}
	}
	$max = 0;
	foreach ( $unique_on as $n ) {
		if ( (int) $n > $max ) {
			$max = (int) $n;
		}
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'      => true,
			'pool'    => $pool,
			'cap'     => $cap,
			'max'     => $max,
			'moods'   => count( $moods ),
			'per_film' => $unique_on,
		)
	) . "\n";
	return;
}

if ( $action === 'tone-score' ) {
	if ( ! function_exists( 'abh_conjure_film_funny' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Tone scoring is unavailable.' ) ) . "\n";
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 400,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$comedy = 0;
	$grave  = 0;
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		$g  = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
		if ( ! $comedy && preg_match( '/\bcomedy\b/', $g ) && ! preg_match( '/\b(?:war|documentary)\b/', $g ) ) {
			$comedy = $id;
		}
		if ( ! $grave && preg_match( '/\b(?:war|documentary)\b/', $g ) && strpos( $g, 'comedy' ) === false ) {
			$grave = $id;
		}
		if ( $comedy && $grave ) {
			break;
		}
	}
	if ( $comedy < 1 || $grave < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Need a comedy and a grave film in the catalog.' ) ) . "\n";
		return;
	}
	$comedy_funny = abh_conjure_film_funny( $comedy );
	$grave_funny  = abh_conjure_film_funny( $grave );
	$pair         = array( $comedy, $grave );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'                  => true,
			'comedy'              => $comedy,
			'grave'               => $grave,
			'comedy_funny'        => $comedy_funny,
			'grave_funny'         => $grave_funny,
			'comedy_at_funny'     => abh_conjure_tone_keeps( 100, $comedy_funny ),
			'comedy_at_serious'   => abh_conjure_tone_keeps( 0, $comedy_funny ),
			'grave_at_funny'      => abh_conjure_tone_keeps( 100, $grave_funny ),
			'grave_at_serious'    => abh_conjure_tone_keeps( 0, $grave_funny ),
			'mid_lets_both'       => abh_conjure_tone_keeps( 50, $comedy_funny ) && abh_conjure_tone_keeps( 50, $grave_funny ),
			'funny_pool'          => function_exists( 'abh_conjure_axis_keep_ids' ) ? abh_conjure_axis_keep_ids( $pair, 100, 50 ) : array(),
			'serious_pool'        => function_exists( 'abh_conjure_axis_keep_ids' ) ? abh_conjure_axis_keep_ids( $pair, 0, 50 ) : array(),
			'mid_pool'            => function_exists( 'abh_conjure_axis_keep_ids' ) ? abh_conjure_axis_keep_ids( $pair, 50, 50 ) : array(),
		)
	) . "\n";
	return;
}

if ( $action === 'scare-score' ) {
	if ( ! function_exists( 'abh_conjure_film_scary' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Scare scoring is unavailable.' ) ) . "\n";
		return;
	}
	$ids = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 400,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$horror = 0;
	$calm   = 0;
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		$g  = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
		if ( ! $horror && preg_match( '/\bhorror\b/', $g ) ) {
			$horror = $id;
		}
		if ( ! $calm && preg_match( '/\bcomedy\b/', $g ) && ! preg_match( '/\b(?:horror|thriller)\b/', $g ) ) {
			$calm = $id;
		}
		if ( $horror && $calm ) {
			break;
		}
	}
	if ( $horror < 1 || $calm < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Need a horror film and a calm comedy in the catalog.' ) ) . "\n";
		return;
	}
	$horror_scary = abh_conjure_film_scary( $horror );
	$calm_scary   = abh_conjure_film_scary( $calm );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'                 => true,
			'horror'             => $horror,
			'calm'               => $calm,
			'horror_scary'       => $horror_scary,
			'calm_scary'         => $calm_scary,
			'horror_at_scary'    => abh_conjure_tone_keeps( 100, $horror_scary ),
			'horror_at_calm'     => abh_conjure_tone_keeps( 0, $horror_scary ),
			'calm_at_scary'      => abh_conjure_tone_keeps( 100, $calm_scary ),
			'calm_at_calm'       => abh_conjure_tone_keeps( 0, $calm_scary ),
			'mid_lets_both'      => abh_conjure_tone_keeps( 50, $horror_scary ) && abh_conjure_tone_keeps( 50, $calm_scary ),
		)
	) . "\n";
	return;
}

if ( $action === 'year-range' ) {
	if ( ! function_exists( 'abh_conjure_film_year' ) || ! function_exists( 'abh_conjure_year_keeps' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Year range is unavailable.' ) ) . "\n";
		return;
	}
	$make = static function ( $slug, $title, $year ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'movie',
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_name'   => $slug,
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta( $id, 'cf_origin_country', 'US' );
		update_post_meta( $id, 'cf_production_countries', 'United States of America' );
		update_post_meta( $id, 'cf_original_language', 'en' );
		update_post_meta( $id, 'cf_genres', 'Drama' );
		if ( $year > 0 ) {
			update_post_meta( $id, 'cf_release_year', (string) $year );
			update_post_meta( $id, 'cf_release_date', $year . '-06-01' );
		}
		return (int) $id;
	};
	$old   = $make( '9900411', 'Year Range Old Probe', 1954 );
	$new   = $make( '9900412', 'Year Range New Probe', 2024 );
	$blank = $make( '9900413', 'Year Range Blank Probe', 0 );
	$span  = function_exists( 'abh_conjure_year_span' ) ? abh_conjure_year_span() : array( 1895, (int) gmdate( 'Y' ) );
	$pair  = array( $old, $new );
	$trio  = array( $old, $new, $blank );
	$facts = array(
		'ok'            => true,
		'old'           => $old,
		'new'           => $new,
		'blank'         => $blank,
		'span_min'      => (int) $span[0],
		'span_max'      => (int) $span[1],
		'old_year'      => abh_conjure_film_year( $old ),
		'new_year'      => abh_conjure_film_year( $new ),
		'blank_year'    => abh_conjure_film_year( $blank ),
		'full_lets_old' => abh_conjure_year_keeps( $span[0], $span[1], abh_conjure_film_year( $old ) ),
		'full_lets_new' => abh_conjure_year_keeps( $span[0], $span[1], abh_conjure_film_year( $new ) ),
		'full_lets_blank' => abh_conjure_year_keeps( $span[0], $span[1], abh_conjure_film_year( $blank ) ),
		'fifties_old'   => abh_conjure_year_keeps( 1950, 1959, abh_conjure_film_year( $old ) ),
		'fifties_new'   => abh_conjure_year_keeps( 1950, 1959, abh_conjure_film_year( $new ) ),
		'fifties_blank' => abh_conjure_year_keeps( 1950, 1959, abh_conjure_film_year( $blank ) ),
		'twenties_old'  => abh_conjure_year_keeps( 2020, 2026, abh_conjure_film_year( $old ) ),
		'twenties_new'  => abh_conjure_year_keeps( 2020, 2026, abh_conjure_film_year( $new ) ),
		'full_pool'     => function_exists( 'abh_conjure_axis_keep_ids' ) ? abh_conjure_axis_keep_ids( $trio, 50, 50, $span[0], $span[1] ) : array(),
		'fifties_pool'  => function_exists( 'abh_conjure_axis_keep_ids' ) ? abh_conjure_axis_keep_ids( $trio, 50, 50, 1950, 1959 ) : array(),
		'twenties_pool' => function_exists( 'abh_conjure_axis_keep_ids' ) ? abh_conjure_axis_keep_ids( $pair, 50, 50, 2020, 2026 ) : array(),
	);
	foreach ( array( $old, $new, $blank ) as $fid ) {
		if ( get_post( (int) $fid ) ) {
			wp_delete_post( (int) $fid, true );
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'thin-seed' ) {
	$user = abh_conjure_test_user( $login, $pass );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the locked conjure member.' ) ) . "\n";
		return;
	}
	abh_conjure_test_reset( $user->ID );
	$want  = getenv( 'ABH_STACK' );
	$want  = $want === false || $want === '' ? 3 : max( 0, (int) $want );
	$films = abh_conjure_test_films();
	$pool  = array_merge( (array) $films['pair'], (array) $films['spare'] );
	$someday = array();
	foreach ( $pool as $post_id ) {
		if ( count( $someday ) >= $want ) {
			break;
		}
		$result = abh_conjure_test_shelf( $user->ID, $post_id, 'someday' );
		if ( is_wp_error( $result ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $result->get_error_message() ) ) . "\n";
			return;
		}
		$someday[] = abh_conjure_test_entry( $post_id );
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'      => true,
			'login'   => $login,
			'need'    => function_exists( 'abh_conjure_stack_need' ) ? abh_conjure_stack_need() : 10,
			'stack'   => count( $someday ),
			'someday' => $someday,
		)
	) . "\n";
	return;
}

if ( $action === 'shown-retire' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No member ' . $login ) ) . "\n";
		return;
	}
	if ( ! function_exists( 'abh_conjure_remember_shown' ) || ! function_exists( 'abh_conjure_retired_ids' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Shown log is unavailable.' ) ) . "\n";
		return;
	}
	$ids = array();
	foreach ( explode( ',', (string) getenv( 'ABH_POST_IDS' ) ) as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	$ids = array_values( array_unique( $ids ) );
	if ( count( $ids ) < 2 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Need two film ids.' ) ) . "\n";
		return;
	}
	$a = $ids[0];
	$b = $ids[1];
	abh_conjure_forget_shown( $user->ID );
	abh_conjure_remember_shown( $user->ID, array( $a ) );
	abh_conjure_remember_shown( $user->ID, array( $a ) );
	$after_two = abh_conjure_retired_ids( $user->ID );
	abh_conjure_remember_shown( $user->ID, array( $a ) );
	$after_three = abh_conjure_retired_ids( $user->ID );
	$row_a       = (object) array( 'movie_post_id' => $a );
	$row_b       = (object) array( 'movie_post_id' => $b );
	$dropped     = function_exists( 'abh_conjure_drop_retired_rows' )
		? abh_conjure_drop_retired_rows( array( $row_a, $row_b ), $user->ID )
		: array();
	$dropped_ids = array();
	foreach ( $dropped as $row ) {
		$dropped_ids[] = (int) $row->movie_post_id;
	}
	$log          = abh_conjure_shown_log( $user->ID );
	$log[ $a ]['at'] = time() - ( (int) ABH_CONJURE_RETIRE_TTL + DAY_IN_SECONDS );
	update_user_meta( $user->ID, ABH_CONJURE_SHOWN_META, $log );
	$after_rest = abh_conjure_retired_ids( $user->ID );
	abh_conjure_forget_shown( $user->ID );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'          => true,
			'limit'       => (int) ABH_CONJURE_SHOWN_LIMIT,
			'ttl'         => (int) ABH_CONJURE_RETIRE_TTL,
			'after_two'   => array_map( 'intval', $after_two ),
			'after_three' => array_map( 'intval', $after_three ),
			'dropped'     => $dropped_ids,
			'after_rest'  => array_map( 'intval', $after_rest ),
			'a'           => $a,
			'b'           => $b,
		)
	) . "\n";
	return;
}

if ( $action === 'catalog-vibe' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => false, 'reason' => 'No member ' . $login ) ) . "\n";
		return;
	}
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.post_id
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'movie' AND p.post_status = 'publish'
			WHERE pm.meta_key = 'cf_keywords' AND pm.meta_value LIKE %s
			LIMIT 20",
			'%Fistfight%'
		)
	);
	$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
	if ( count( $ids ) < 2 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => false, 'reason' => 'Need two Fistfight catalog films.' ) ) . "\n";
		return;
	}
	$held = array();
	if ( function_exists( 'abh_library_table' ) ) {
		$held = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT movie_post_id FROM ' . abh_library_table() . ' WHERE user_id = %d AND (queued = 1 OR watched != 1)',
				$user->ID
			)
		);
	}
	$held = array_fill_keys( array_map( 'intval', (array) $held ), true );
	$free = array();
	foreach ( $ids as $id ) {
		if ( ! isset( $held[ $id ] ) ) {
			$free[] = $id;
		}
	}
	if ( count( $free ) < 2 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => false, 'reason' => 'Fistfight films sit on Someday.' ) ) . "\n";
		return;
	}
	$from  = $free[0];
	$other = $free[1];
	$result = abh_conjure_test_shelf( $user->ID, $from, 'watched' );
	if ( is_wp_error( $result ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => false, 'reason' => $result->get_error_message() ) ) . "\n";
		return;
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'          => true,
			'mood'        => 'fistfight',
			'label'       => 'Fistfight',
			'from'        => $from,
			'from_title'  => (string) get_the_title( $from ),
			'url'         => (string) get_permalink( $from ),
			'other'       => $other,
			'other_title' => (string) get_the_title( $other ),
		)
	) . "\n";
	return;
}

if ( $action === 'empty-keywords-refill' ) {
	global $wpdb;
	$row = $wpdb->get_row(
		"SELECT post_id, meta_value FROM {$wpdb->postmeta}
		WHERE meta_key = 'cf_keywords' AND meta_value <> ''
		LIMIT 1"
	);
	if ( ! $row ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => false, 'reason' => 'no keyworded film' ) ) . "\n";
		return;
	}
	$id   = (int) $row->post_id;
	$orig = (string) $row->meta_value;
	update_post_meta( $id, 'cf_keywords', '' );
	delete_post_meta( $id, 'abh_keywords_checked_at' );
	$got = function_exists( 'abh_conjure_keyword_list' ) ? abh_conjure_keyword_list( $id ) : array();
	update_post_meta( $id, 'cf_keywords', $orig );
	delete_post_meta( $id, 'abh_keywords_checked_at' );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'       => true,
			'id'       => $id,
			'title'    => (string) get_the_title( $id ),
			'got'      => array_values( (array) $got ),
			'restored' => $orig,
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

