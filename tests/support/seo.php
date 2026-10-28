<?php
/**
 * Local-only helpers for the indexing half of the seo Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * The suite needs a catalog page it can borrow: published, no writeup, no slug
 * of its own, no comments yet and no embargo flag, so the rule under test --
 * a catalog page is noindex until a reader's approved comment gives it
 * something of its own -- is the only thing deciding whether it is indexable.
 * The fixture is written down in options so the cleanup can put the film back
 * exactly as it was found.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'state';

/**
 * @param array<string,mixed> $data Payload for the spec.
 */
function abh_seo_test_json( $data ) {
	echo "\nABH_JSON:" . wp_json_encode( $data ) . "\n";
}

/**
 * @return string Absolute URL on this site, trailing slash and all.
 */
function abh_seo_test_numeric_url( $id ) {
	return home_url( '/movie/' . get_post_field( 'post_name', (int) $id ) . '/' );
}

/**
 * A published film the rule has excluded for every reason but the one under
 * test: no writeup, no public slug now or in its past, no draft or hold flag,
 * comments open and not one comment of any status.
 *
 * @return int
 */
function abh_seo_test_catalog_movie() {
	global $wpdb;
	return (int) $wpdb->get_var(
		"SELECT p.ID FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} ed ON ed.post_id = p.ID AND ed.meta_key = 'abh_editorial' AND TRIM(ed.meta_value) <> ''
		LEFT JOIN {$wpdb->postmeta} sl ON sl.post_id = p.ID AND sl.meta_key IN ( 'abh_public_slug', 'abh_public_slug_old' )
		LEFT JOIN {$wpdb->postmeta} dr ON dr.post_id = p.ID AND dr.meta_key = 'abh_writeup_draft'
		LEFT JOIN {$wpdb->postmeta} ho ON ho.post_id = p.ID AND ho.meta_key = 'abh_writeup_hold_until'
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'
		AND p.post_name REGEXP '^[0-9]+$'
		AND p.comment_status = 'open'
		AND ed.post_id IS NULL AND sl.post_id IS NULL AND dr.post_id IS NULL AND ho.post_id IS NULL
		AND NOT EXISTS ( SELECT 1 FROM {$wpdb->comments} c WHERE c.comment_post_ID = p.ID )
		ORDER BY p.ID DESC
		LIMIT 1"
	);
}

if ( $action === 'comment' ) {
	$id = abh_seo_test_catalog_movie();
	if ( $id < 1 ) {
		abh_seo_test_json( array( 'error' => 'No untouched catalog page to borrow.' ) );
		return;
	}
	update_option( 'abh_seo_test_movie', $id, false );
	// Held for moderation, the way a first comment from a member arrives.
	$comment_id = (int) wp_insert_comment(
		array(
			'comment_post_ID'      => $id,
			'comment_content'      => "Nobody has written this film up here, so what follows is a reader's own note: the print was scratched in reel two and the room laughed anyway.",
			'comment_author'       => 'Seo Probe',
			'comment_author_email' => 'seo-probe@example.com',
			'comment_author_url'   => '',
			'comment_agent'        => 'abh-seo-probe',
			'comment_type'         => 'comment',
			'comment_approved'     => 0,
		)
	);
	update_option( 'abh_seo_test_comment', $comment_id, false );
	abh_seo_test_json(
		array(
			'id'         => $id,
			'comment_id' => $comment_id,
			'url'        => abh_seo_test_numeric_url( $id ),
			'indexable'  => function_exists( 'abh_movie_is_indexable' ) ? abh_movie_is_indexable( $id ) : null,
			'slug'       => (string) get_post_meta( $id, 'abh_public_slug', true ),
		)
	);
	return;
}

if ( $action === 'approve' ) {
	$id         = (int) get_option( 'abh_seo_test_movie', 0 );
	$comment_id = (int) get_option( 'abh_seo_test_comment', 0 );
	if ( $id < 1 || $comment_id < 1 ) {
		abh_seo_test_json( array( 'error' => 'Run the comment action first.' ) );
		return;
	}
	wp_set_comment_status( $comment_id, 'approve' );
	$slug = (string) get_post_meta( $id, 'abh_public_slug', true );
	abh_seo_test_json(
		array(
			'id'         => $id,
			'slug'       => $slug,
			'indexable'  => abh_movie_is_indexable( $id ),
			'numeric'    => abh_seo_test_numeric_url( $id ),
			'pretty'     => $slug !== '' ? home_url( '/movie/' . $slug . '/' ) : '',
			'in_sitemap' => in_array( $id, abh_seo_sitemap_movie_ids(), true ),
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	global $wpdb;
	$id         = (int) get_option( 'abh_seo_test_movie', 0 );
	$comment_id = (int) get_option( 'abh_seo_test_comment', 0 );
	$removed    = 0;
	foreach ( (array) $wpdb->get_col( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = {$id} AND comment_agent = 'abh-seo-probe'" ) as $row ) {
		if ( wp_delete_comment( (int) $row, true ) ) {
			$removed++;
		}
	}
	if ( $id > 0 ) {
		// The probe is the only reason this film ever had a slug.
		foreach ( array( 'abh_public_slug', 'abh_public_slug_old' ) as $key ) {
			$slug = (string) get_post_meta( $id, $key, true );
			if ( $slug !== '' ) {
				wp_cache_delete( 'abh_pslug_' . md5( $slug ), 'abh' );
			}
			delete_post_meta( $id, $key );
		}
	}
	delete_option( 'abh_seo_test_movie' );
	delete_option( 'abh_seo_test_comment' );
	delete_transient( 'abh_seo_movie_links' );
	abh_seo_test_json(
		array(
			'id'        => $id,
			'comment'   => $comment_id,
			'removed'   => $removed,
			'indexable' => $id > 0 && function_exists( 'abh_movie_is_indexable' ) ? abh_movie_is_indexable( $id ) : null,
			'slug'      => $id > 0 ? (string) get_post_meta( $id, 'abh_public_slug', true ) : '',
		)
	);
	return;
}

$id = abh_seo_test_catalog_movie();
abh_seo_test_json(
	array(
		'id'  => $id,
		'url' => $id > 0 ? abh_seo_test_numeric_url( $id ) : '',
	)
);
