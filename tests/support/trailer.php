<?php
/**
 * Local-only helpers for the TMDB trailer embed tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 * Does not call TMDB or YouTube: the picker runs against a synthetic
 * payload and the render test borrows an existing movie, snapshotting
 * and restoring its trailer meta so nothing is left behind. The manual
 * trailer test builds a throwaway movie, primes the TMDB payload
 * transient, and deletes the movie and the transient when it is done.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'pick';

define( 'ABH_TEST_TRAILER_KEY', 'dfeUzm6KF4g' );
define( 'ABH_TEST_TRAILER_URL', 'https://www.youtube.com/watch?v=dfeUzm6KF4g' );
define( 'ABH_TEST_TRAILER_NAME', 'Playwright Trailer' );
define( 'ABH_TEST_TRAILER_META', 'abh_playwright_trailer_snapshot' );

function abh_test_trailer_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/**
 * First published movie that renders a two-column page (indexable writeup).
 *
 * The pool is films that already carry prose, not simply the newest films:
 * catalogue pages are made in bulk (search, the geo-blocked rail, the
 * discovery cron), so the newest eighty posts are catalog and would push
 * every writeup past the limit.
 *
 * @return int
 */
function abh_test_trailer_pick_movie() {
	$q = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => 80,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'abh_editorial',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	foreach ( $q->posts as $id ) {
		$id = (int) $id;
		// A writeup, not a catalog page a comment has opened: the trailer
		// tests borrow a film page that has prose of its own.
		if ( function_exists( 'abh_movie_has_writeup' ) && ! abh_movie_has_writeup( $id ) ) {
			continue;
		}
		if ( function_exists( 'abh_movie_is_indexable' ) && ! abh_movie_is_indexable( $id ) ) {
			continue;
		}
		if ( function_exists( 'abh_public_permalink' ) && abh_public_permalink( $id ) === '' ) {
			continue;
		}
		return $id;
	}
	return 0;
}

$trailer_meta_keys = array( 'cf_trailer_key', 'cf_trailer_url', 'cf_trailer_site', 'cf_trailer_name' );

if ( $action === 'pick' ) {
	if ( ! function_exists( 'abh_tmdb_pick_trailer' ) ) {
		abh_test_trailer_json( array( 'error' => 'abh_tmdb_pick_trailer missing.' ) );
		return;
	}
	$details = array(
		'videos' => array(
			'results' => array(
				array( 'site' => 'YouTube', 'key' => 'clipA', 'type' => 'Clip', 'official' => true, 'published_at' => '2020-01-01T00:00:00.000Z' ),
				array( 'site' => 'Vimeo', 'key' => 'vimeoA', 'type' => 'Trailer', 'official' => true, 'published_at' => '2021-01-01T00:00:00.000Z' ),
				array( 'site' => 'YouTube', 'key' => 'teaserA', 'type' => 'Teaser', 'official' => true, 'published_at' => '2019-01-01T00:00:00.000Z' ),
				array( 'site' => 'YouTube', 'key' => 'trailerOld', 'type' => 'Trailer', 'official' => false, 'published_at' => '2018-01-01T00:00:00.000Z' ),
				array( 'site' => 'YouTube', 'key' => 'trailerWinner', 'type' => 'Trailer', 'official' => true, 'name' => 'Official Trailer', 'published_at' => '2022-06-01T00:00:00.000Z' ),
				array( 'site' => 'YouTube', 'key' => 'trailerOfficialOlder', 'type' => 'Trailer', 'official' => true, 'published_at' => '2021-06-01T00:00:00.000Z' ),
				array( 'site' => 'YouTube', 'key' => '', 'type' => 'Trailer', 'official' => true, 'published_at' => '2023-01-01T00:00:00.000Z' ),
			),
		),
	);
	$best  = abh_tmdb_pick_trailer( $details );
	$empty = abh_tmdb_pick_trailer( array() );
	$teaser_only = abh_tmdb_pick_trailer(
		array(
			'videos' => array(
				'results' => array(
					array( 'site' => 'YouTube', 'key' => 'onlyTeaser', 'type' => 'Teaser', 'official' => false, 'published_at' => '2020-01-01T00:00:00.000Z' ),
				),
			),
		)
	);
	abh_test_trailer_json(
		array(
			'best'        => $best,
			'empty'       => $empty,
			'teaser_only' => $teaser_only,
		)
	);
	return;
}

if ( $action === 'setup' ) {
	$id = abh_test_trailer_pick_movie();
	if ( $id < 1 ) {
		abh_test_trailer_json( array( 'error' => 'No indexable movie available.' ) );
		return;
	}
	// Snapshot current trailer meta so cleanup restores it exactly.
	$snapshot = array( 'id' => $id, 'meta' => array() );
	foreach ( $trailer_meta_keys as $meta_key ) {
		$snapshot['meta'][ $meta_key ] = get_post_meta( $id, $meta_key, true );
	}
	update_option( ABH_TEST_TRAILER_META, $snapshot, false );

	update_post_meta( $id, 'cf_trailer_key', ABH_TEST_TRAILER_KEY );
	update_post_meta( $id, 'cf_trailer_url', ABH_TEST_TRAILER_URL );
	update_post_meta( $id, 'cf_trailer_site', 'YouTube' );
	update_post_meta( $id, 'cf_trailer_name', ABH_TEST_TRAILER_NAME );

	$path = wp_make_link_relative( get_permalink( $id ) );
	abh_test_trailer_json(
		array(
			'id'   => $id,
			'path' => $path,
			'key'  => ABH_TEST_TRAILER_KEY,
			'url'  => ABH_TEST_TRAILER_URL,
			'name' => ABH_TEST_TRAILER_NAME,
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	$snapshot = get_option( ABH_TEST_TRAILER_META, null );
	delete_option( ABH_TEST_TRAILER_META );
	if ( ! is_array( $snapshot ) || empty( $snapshot['id'] ) ) {
		abh_test_trailer_json( array( 'restored' => false ) );
		return;
	}
	$id = (int) $snapshot['id'];
	foreach ( $trailer_meta_keys as $meta_key ) {
		$prev = isset( $snapshot['meta'][ $meta_key ] ) ? $snapshot['meta'][ $meta_key ] : '';
		if ( $prev === '' ) {
			delete_post_meta( $id, $meta_key );
		} else {
			update_post_meta( $id, $meta_key, $prev );
		}
	}
	abh_test_trailer_json( array( 'restored' => true, 'id' => $id ) );
	return;
}

/**
 * Fill $_POST the way the Compose form posts film facts, with one override.
 *
 * @param int    $id      Movie post ID.
 * @param string $field   Fact key to override.
 * @param string $value   Value for that key.
 */
function abh_test_trailer_post_facts( $id, $field, $value ) {
	$posted = array();
	foreach ( array_keys( abh_compose_film_fact_fields() ) as $key ) {
		$posted[ $key ] = (string) get_post_meta( $id, $key, true );
	}
	$posted[ $field ] = $value;
	$_POST['abh_fact'] = $posted;
}

/**
 * Raw trailer meta on a movie, for assertions.
 *
 * @param int $id Movie post ID.
 * @return array<string,mixed>
 */
function abh_test_trailer_read( $id ) {
	$out = array(
		'key'   => (string) get_post_meta( $id, 'cf_trailer_key', true ),
		'url'   => (string) get_post_meta( $id, 'cf_trailer_url', true ),
		'site'  => (string) get_post_meta( $id, 'cf_trailer_site', true ),
		'name'  => (string) get_post_meta( $id, 'cf_trailer_name', true ),
		'locks' => get_post_meta( $id, 'abh_film_fact_locks', true ),
		'over'  => (string) get_post_meta( $id, 'cf_overview', true ),
	);
	$out['locks'] = is_array( $out['locks'] ) ? array_values( $out['locks'] ) : array();
	return $out;
}

if ( $action === 'url-key' ) {
	if ( ! function_exists( 'abh_trailer_key_from_url' ) ) {
		abh_test_trailer_json( array( 'error' => 'abh_trailer_key_from_url missing.' ) );
		return;
	}
	$samples = array(
		'https://www.youtube.com/watch?v=dfeUzm6KF4g',
		'https://www.youtube.com/watch?v=dfeUzm6KF4g&t=30s',
		'http://youtube.com/watch?v=abc123XYZ_-',
		'https://m.youtube.com/watch?v=dfeUzm6KF4g',
		'https://youtu.be/dfeUzm6KF4g',
		'https://youtu.be/dfeUzm6KF4g?si=xyz',
		'https://www.youtube.com/shorts/dfeUzm6KF4g',
		'https://www.youtube.com/embed/dfeUzm6KF4g',
		'https://www.youtube-nocookie.com/embed/dfeUzm6KF4g',
		'dfeUzm6KF4g',
		'',
		'https://vimeo.com/12345678',
		'https://www.youtube.com/watch?v=',
		'not a url',
		'https://www.youtube.com/',
	);
	$keys = array();
	foreach ( $samples as $sample ) {
		$keys[ $sample ] = abh_trailer_key_from_url( $sample );
	}
	abh_test_trailer_json( array( 'keys' => $keys ) );
	return;
}

if ( $action === 'manual' ) {
	if ( ! function_exists( 'abh_compose_film_fact_fields' ) || ! function_exists( 'abh_trailer_key_from_url' ) ) {
		abh_test_trailer_json( array( 'error' => 'Compose trailer fields missing.' ) );
		return;
	}
	$tmdb_id = 99999999;
	$id      = wp_insert_post(
		array(
			'post_type'    => 'movie',
			'post_status'  => 'draft',
			'post_title'   => 'Playwright Manual Trailer',
			'post_name'    => 'abhplay-manual-trailer',
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		abh_test_trailer_json( array( 'error' => 'Could not create the fixture movie.' ) );
		return;
	}
	$id = (int) $id;
	// No videos: the next refresh would blank whatever trailer is on the post.
	$no_video = array(
		'id'       => $tmdb_id,
		'title'    => 'Playwright Manual Trailer',
		'overview' => 'Playwright overview',
		'videos'   => array( 'results' => array() ),
	);
	// A different trailer, plus a second overview, so a run is visible.
	$tmdb_video = array(
		'id'       => $tmdb_id,
		'title'    => 'Playwright Manual Trailer',
		'overview' => 'Playwright second pass',
		'videos'   => array(
			'results' => array(
				array(
					'site'         => 'YouTube',
					'key'          => 'tmdbTrailerKey',
					'type'         => 'Trailer',
					'official'     => true,
					'name'         => 'Official Trailer',
					'published_at' => '2024-01-01T00:00:00.000Z',
				),
			),
		),
	);
	$cache = 'abh_tmdb_payload_' . $tmdb_id;

	// A hand-set trailer with no lock is what a TMDB refresh throws away.
	update_post_meta( $id, 'cf_trailer_key', 'handKey1234' );
	update_post_meta( $id, 'cf_trailer_url', 'https://www.youtube.com/watch?v=handKey1234' );
	set_transient( $cache, $no_video, HOUR_IN_SECONDS );
	abh_apply_tmdb_to_movie_post( $id, $tmdb_id );
	$unlocked = abh_test_trailer_read( $id );

	// Now the same trailer through Compose: the field must accept it, keep it,
	// and lock the key, site, and label the player reads.
	abh_test_trailer_post_facts( $id, 'cf_trailer_url', 'https://youtu.be/dfeUzm6KF4g' );
	$_POST['abh_fact']['cf_trailer_name'] = 'Playwright Manual';
	$saved  = abh_compose_save_film_facts( $id );
	$result = abh_test_trailer_read( $id );

	set_transient( $cache, $tmdb_video, HOUR_IN_SECONDS );
	abh_apply_tmdb_to_movie_post( $id, $tmdb_id );
	$after = abh_test_trailer_read( $id );

	// A link the player cannot use is refused instead of stored half-working.
	abh_test_trailer_post_facts( $id, 'cf_trailer_url', 'https://vimeo.com/12345678' );
	$rejected = abh_compose_save_film_facts( $id );
	$reject   = abh_test_trailer_read( $id );

	// A bare video id works too, and is stored as a canonical watch URL.
	abh_test_trailer_post_facts( $id, 'cf_trailer_url', 'bareKey12345' );
	$bare_facts = abh_compose_save_film_facts( $id );
	$bare       = abh_test_trailer_read( $id );

	// An empty field is a deliberate removal: trailer goes, lock stays.
	abh_test_trailer_post_facts( $id, 'cf_trailer_url', '' );
	$cleared_facts = abh_compose_save_film_facts( $id );
	$cleared       = abh_test_trailer_read( $id );

	delete_transient( $cache );
	unset( $_POST['abh_fact'] );
	wp_delete_post( $id, true );

	abh_test_trailer_json(
		array(
			'id'       => $id,
			'unlocked' => $unlocked,
			'saved'    => array(
				'warning' => isset( $saved['trailer_warning'] ) ? (string) $saved['trailer_warning'] : null,
				'meta'    => $result,
			),
			'survived' => $after,
			'rejected' => array(
				'warning' => isset( $rejected['trailer_warning'] ) ? (string) $rejected['trailer_warning'] : null,
				'meta'    => $reject,
			),
			'bare'     => array(
				'warning' => isset( $bare_facts['trailer_warning'] ) ? (string) $bare_facts['trailer_warning'] : null,
				'meta'    => $bare,
			),
			'cleared'  => array(
				'warning' => isset( $cleared_facts['trailer_warning'] ) ? (string) $cleared_facts['trailer_warning'] : null,
				'meta'    => $cleared,
			),
		)
	);
	return;
}

abh_test_trailer_json( array( 'error' => 'Unknown action: ' . $action ) );
