<?php
/**
 * Local-only helpers for the TMDB trailer embed tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 * Does not call TMDB or YouTube: the picker runs against a synthetic
 * payload and the render test borrows an existing movie, snapshotting
 * and restoring its trailer meta so nothing is left behind.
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
		)
	);
	foreach ( $q->posts as $id ) {
		$id = (int) $id;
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

abh_test_trailer_json( array( 'error' => 'Unknown action: ' . $action ) );
