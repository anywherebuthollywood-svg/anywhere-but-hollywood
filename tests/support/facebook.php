<?php
/**
 * Local-only helpers for Facebook copy and unfurl tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 * Does not post to Facebook or call the Graph API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'copy';

function abh_test_facebook_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

function abh_test_facebook_pick_movies() {
	$with    = 0;
	$without = 0;
	$q       = new WP_Query(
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
		if ( function_exists( 'abh_public_permalink' ) && abh_public_permalink( $id ) === '' ) {
			continue;
		}
		$empty = function_exists( 'abh_physical_movie_listing_empty' )
			? abh_physical_movie_listing_empty( $id )
			: ( ! function_exists( 'abh_edition_list' ) || ! abh_edition_list( $id ) );
		if ( $empty ) {
			if ( ! $without ) {
				$without = $id;
			}
		} elseif ( ! $with ) {
			$with = $id;
		}
		if ( $with && $without ) {
			break;
		}
	}
	return array(
		'with'    => $with,
		'without' => $without,
	);
}

function abh_test_facebook_copy_for( $id ) {
	$id   = (int) $id;
	$prev = (string) get_post_meta( $id, 'abh_fb_first_comment', true );
	delete_post_meta( $id, 'abh_fb_first_comment' );
	$row  = array(
		'id'        => $id,
		'label'     => abh_fb_movie_label( $id ),
		'heading'   => abh_fb_default_first_comment_heading( $id ),
		'click'     => abh_fb_movie_click_url( $id, 'first_comment' ),
		'first'     => abh_fb_format_first_comment( $id ),
		'footer'    => abh_fb_outbound_footer_text( $id ),
		'reply'     => abh_fb_page_reply_text( $id ),
		'has_discs'    => function_exists( 'abh_edition_list' ) && (bool) abh_edition_list( $id ),
		'has_trailer'  => function_exists( 'abh_fb_movie_has_trailer' ) && abh_fb_movie_has_trailer( $id ),
	);
	if ( $prev !== '' ) {
		update_post_meta( $id, 'abh_fb_first_comment', $prev );
	}
	return $row;
}

if ( $action === 'copy' ) {
	$picked = abh_test_facebook_pick_movies();
	$id     = (int) $picked['with'] ? (int) $picked['with'] : (int) $picked['without'];
	if ( $id < 1 ) {
		abh_test_facebook_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	$row     = abh_test_facebook_copy_for( $id );
	$post    = function_exists( 'abh_fb_format_outbound_message' ) ? abh_fb_format_outbound_message( $id ) : '';
	$og      = function_exists( 'abh_movie_open_graph' ) ? abh_movie_open_graph( $id ) : array();
	$cleaned = function_exists( 'abh_fb_clean_writeup' ) ? abh_fb_clean_writeup( $post ) : $post;

	$prev_custom = (string) get_post_meta( $id, 'abh_fb_first_comment', true );
	update_post_meta( $id, 'abh_fb_first_comment', 'Theatrical cut is the listing.' );
	$custom_plain = abh_fb_format_first_comment( $id );
	$public       = abh_fb_movie_public_url( $id );
	update_post_meta( $id, 'abh_fb_first_comment', "Notes\n\n" . $public );
	$custom_linked = abh_fb_format_first_comment( $id );
	if ( $prev_custom !== '' ) {
		update_post_meta( $id, 'abh_fb_first_comment', $prev_custom );
	} else {
		delete_post_meta( $id, 'abh_fb_first_comment' );
	}

	$empty = (int) $picked['without'] ? abh_test_facebook_copy_for( (int) $picked['without'] ) : array();

	abh_test_facebook_json(
		array_merge(
			$row,
			array(
				'permalink'        => get_permalink( $id ),
				'footer_has_site'  => (bool) preg_match( '/anywherebuthollywood\.com/i', $row['footer'] ),
				'footer_points'    => (bool) preg_match( '/first comment/i', $row['footer'] ),
				'post_has_site'    => (bool) preg_match( '/anywherebuthollywood\.com/i', $post ),
				'first_has_utm'    => strpos( $row['first'], 'utm_source=facebook' ) !== false,
				'first_has_label'  => $row['label'] !== '' && strpos( $row['first'], $row['label'] ) !== false,
				'first_is_page'    => function_exists( 'abh_fb_comment_is_page_first_text' ) && abh_fb_comment_is_page_first_text( $row['first'] ),
				'reply_has_utm'    => strpos( $row['reply'], 'utm_content=thread_reply' ) !== false,
				'clean_keeps_body' => $cleaned !== '' && strpos( $cleaned, 'first comment' ) === false,
				'og_host'          => isset( $og['url'] ) ? (string) wp_parse_url( $og['url'], PHP_URL_HOST ) : '',
				'og_title'         => isset( $og['title'] ) ? $og['title'] : '',
				'og_image'         => isset( $og['image'] ) ? (string) $og['image'] : '',
				'og_image_https'   => isset( $og['image'] ) && strpos( (string) $og['image'], 'https://' ) === 0,
				'og_image_is_ours' => isset( $og['image'] ) && function_exists( 'abh_share_image_is_ours' ) && abh_share_image_is_ours( $og['image'] ),
				'og_image_is_tmdb' => isset( $og['image'] ) && (bool) preg_match( '/image\.tmdb\.org/i', (string) $og['image'] ),
				'og_image_is_logo' => isset( $og['image'] ) && (bool) preg_match( '/logo|cameraguy/i', (string) $og['image'] ),
				'custom_got_link'  => strpos( $custom_plain, 'utm_source=facebook' ) !== false && substr_count( strtolower( $custom_plain ), 'anywherebuthollywood.com' ) === 1,
				'custom_kept_one'  => substr_count( strtolower( $custom_linked ), 'anywherebuthollywood.com' ) === 1 && strpos( $custom_linked, 'utm_source=facebook' ) === false,
				'old_first_is_page' => function_exists( 'abh_fb_comment_is_page_first_text' ) && abh_fb_comment_is_page_first_text( "🍿 See viewing options and save to your personal watchlist: https://anywherebuthollywood.com/movie/x/" ),
				'empty'            => $empty,
			)
		)
	);
	return;
}

function abh_test_facebook_link_snapshot( $id ) {
	$id   = (int) $id;
	$keys = array(
		'abh_fb_post_id',
		'abh_fb_post_url',
		'abh_fb_physical_comment_id',
		'abh_fb_first_comment_url',
		'abh_fb_push_at',
		'abh_fb_push_error',
		'abh_fb_insights',
		'abh_fb_insights_at',
		'abh_fb_push_lock',
		'abh_fb_post_time',
		'abh_fb_push_when_live',
		'abh_writeup_hold_until',
		'abh_fb_first_comment',
	);
	$out = array();
	foreach ( $keys as $key ) {
		$out[ $key ] = get_post_meta( $id, $key, true );
	}
	return $out;
}

function abh_test_facebook_restore_snapshot( $id, $snap ) {
	$id = (int) $id;
	if ( $id < 1 || ! is_array( $snap ) ) {
		return;
	}
	foreach ( $snap as $key => $val ) {
		if ( $val === '' || $val === null || $val === false ) {
			delete_post_meta( $id, $key );
		} else {
			update_post_meta( $id, $key, $val );
		}
	}
}

function abh_test_facebook_pick_any() {
	$picked = abh_test_facebook_pick_movies();
	$id     = (int) $picked['with'] ? (int) $picked['with'] : (int) $picked['without'];
	return $id;
}

if ( $action === 'retract' ) {
	$id = abh_test_facebook_pick_any();
	if ( $id < 1 ) {
		abh_test_facebook_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	$snap = abh_test_facebook_link_snapshot( $id );
	update_post_meta( $id, 'abh_fb_post_id', 'TEST_POST_ID' );
	update_post_meta( $id, 'abh_fb_post_url', 'https://www.facebook.com/test' );
	update_post_meta( $id, 'abh_fb_physical_comment_id', 'TEST_COMMENT_ID' );
	update_post_meta( $id, 'abh_fb_first_comment_url', 'https://www.facebook.com/test?comment_id=1' );
	update_post_meta( $id, 'abh_fb_push_at', '123' );
	update_post_meta( $id, 'abh_fb_push_error', 'nope' );
	$hold_until = time() + DAY_IN_SECONDS;
	update_post_meta( $id, 'abh_writeup_hold_until', (string) $hold_until );
	update_post_meta( $id, 'abh_fb_push_when_live', '1' );
	update_post_meta( $id, 'abh_fb_post_time', '2026-10-09T22:30:00+0000' );
	if ( ! function_exists( 'abh_fb_clear_outbound_link' ) ) {
		abh_test_facebook_restore_snapshot( $id, $snap );
		abh_test_facebook_json( array( 'error' => 'abh_fb_clear_outbound_link missing.' ) );
		return;
	}
	abh_fb_clear_outbound_link( $id );
	$after = array(
		'id'            => $id,
		'linked_before' => true,
		'linked_after'  => (string) get_post_meta( $id, 'abh_fb_post_id', true ) !== '',
		'url_after'     => (string) get_post_meta( $id, 'abh_fb_post_url', true ),
		'comment_after' => (string) get_post_meta( $id, 'abh_fb_physical_comment_id', true ),
		'hold_after'    => (int) get_post_meta( $id, 'abh_writeup_hold_until', true ),
		'when_live'     => (string) get_post_meta( $id, 'abh_fb_push_when_live', true ),
		'post_time'     => (string) get_post_meta( $id, 'abh_fb_post_time', true ),
		'keys'          => function_exists( 'abh_fb_outbound_link_meta_keys' ) ? abh_fb_outbound_link_meta_keys() : array(),
	);
	abh_test_facebook_restore_snapshot( $id, $snap );
	abh_test_facebook_json( $after );
	return;
}

if ( $action === 'seed-retract' ) {
	$id = abh_test_facebook_pick_any();
	if ( $id < 1 ) {
		abh_test_facebook_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	update_option( 'abh_playwright_fb_retract', array( 'id' => $id, 'snap' => abh_test_facebook_link_snapshot( $id ) ), false );
	update_post_meta( $id, 'abh_fb_post_id', 'TEST_POST_ID' );
	update_post_meta( $id, 'abh_fb_post_url', 'https://www.facebook.com/test' );
	abh_test_facebook_json(
		array(
			'id'  => $id,
			'url' => admin_url( 'edit.php?post_type=movie&page=abh-compose-writeup&movie=' . $id ),
		)
	);
	return;
}

if ( $action === 'cleanup-retract' ) {
	$stored = get_option( 'abh_playwright_fb_retract', null );
	delete_option( 'abh_playwright_fb_retract' );
	if ( is_array( $stored ) && ! empty( $stored['id'] ) && isset( $stored['snap'] ) ) {
		abh_test_facebook_restore_snapshot( (int) $stored['id'], $stored['snap'] );
	}
	abh_test_facebook_json( array( 'ok' => true ) );
	return;
}

if ( $action === 'repair-link' ) {
	$id = abh_test_facebook_pick_any();
	if ( $id < 1 ) {
		abh_test_facebook_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	if ( ! function_exists( 'abh_fb_first_comment_link_message' ) || ! function_exists( 'abh_fb_repair_first_comment_link' ) ) {
		abh_test_facebook_json( array( 'error' => 'first-comment link repair is missing.' ) );
		return;
	}
	$link  = 'https://www.facebook.com/12345?comment_id=678';
	$other = 'https://www.facebook.com/12345?comment_id=999';
	$stale = 'https://www.facebook.com/12345?comment_id=111';
	$base  = "Where to watch and a place to log it:\n\nhttps://anywherebuthollywood.com/movie/cat/";

	$snap = abh_test_facebook_link_snapshot( $id );

	// Nothing posted to Facebook yet: the repair will not guess at a comment.
	delete_post_meta( $id, 'abh_fb_post_id' );
	delete_post_meta( $id, 'abh_fb_physical_comment_id' );
	$unlinked = abh_fb_repair_first_comment_link( $id );

	// Linked, but outbound posting is off on this environment, so the repair
	// has to stop before it writes anything.
	update_post_meta( $id, 'abh_fb_post_id', 'TEST_POST_ID' );
	update_post_meta( $id, 'abh_fb_physical_comment_id', 'TEST_COMMENT_ID' );
	$off       = abh_fb_repair_first_comment_link( $id );
	$wrote_url = (string) get_post_meta( $id, 'abh_fb_first_comment_url', true );

	abh_test_facebook_restore_snapshot( $id, $snap );

	abh_test_facebook_json(
		array(
			'id'             => $id,
			'base'           => $base,
			'unlinked_error' => is_wp_error( $unlinked ) ? $unlinked->get_error_message() : '',
			'off_error'      => is_wp_error( $off ) ? $off->get_error_message() : '',
			'wrote_url'      => $wrote_url,
			'appended'       => abh_fb_first_comment_link_message( $base, $link ),
			'kept'           => abh_fb_first_comment_link_message( $base . "\n" . $link, $link ),
			'replaced'       => abh_fb_first_comment_link_message( $base . "\n" . $stale, $link, $stale ),
			'stripped'       => abh_fb_first_comment_link_message( $base . "\n" . $other, $link ),
			'no_link'        => abh_fb_first_comment_link_message( $base, '' ),
		)
	);
	return;
}

if ( $action === 'seed-repair' ) {
	$id = abh_test_facebook_pick_any();
	if ( $id < 1 ) {
		abh_test_facebook_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	update_option( 'abh_playwright_fb_repair', array( 'id' => $id, 'snap' => abh_test_facebook_link_snapshot( $id ) ), false );
	update_post_meta( $id, 'abh_fb_post_id', 'TEST_POST_ID' );
	update_post_meta( $id, 'abh_fb_post_url', 'https://www.facebook.com/test' );
	abh_test_facebook_json(
		array(
			'id'  => $id,
			'url' => admin_url( 'edit.php?post_type=movie&page=abh-compose-writeup&movie=' . $id ),
		)
	);
	return;
}

if ( $action === 'cleanup-repair' ) {
	$stored = get_option( 'abh_playwright_fb_repair', null );
	delete_option( 'abh_playwright_fb_repair' );
	if ( is_array( $stored ) && ! empty( $stored['id'] ) && isset( $stored['snap'] ) ) {
		abh_test_facebook_restore_snapshot( (int) $stored['id'], $stored['snap'] );
	}
	abh_test_facebook_json( array( 'ok' => true ) );
	return;
}

function abh_test_facebook_gap_slug( $suffix = '' ) {
	$suffix = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $suffix ) );
	return $suffix !== '' ? 'abhplay-fb-gap-' . $suffix : 'abhplay-fb-gap';
}

function abh_test_facebook_delete_gap_movie( $suffix = '' ) {
	$posts = get_posts(
		array(
			'name'           => abh_test_facebook_gap_slug( $suffix ),
			'post_type'      => 'movie',
			'post_status'    => 'any',
			'posts_per_page' => 5,
		)
	);
	$ids = array();
	foreach ( (array) $posts as $post ) {
		$ids[] = (int) $post->ID;
		wp_clear_scheduled_hook( 'abh_writeup_go_live', array( (int) $post->ID ) );
		wp_delete_post( (int) $post->ID, true );
	}
	return $ids;
}

function abh_test_facebook_snapshot_held() {
	global $wpdb;
	$held_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value+0 > %d",
			'abh_writeup_hold_until',
			time()
		)
	);
	$snapshot = array();
	foreach ( (array) $held_ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$snapshot[] = array(
			'id' => $id,
			'ts' => (int) get_post_meta( $id, 'abh_writeup_hold_until', true ),
			'fb' => (string) get_post_meta( $id, 'abh_fb_push_when_live', true ),
		);
	}
	update_option( 'abh_playwright_fb_held_snapshot', $snapshot, false );
}

function abh_test_facebook_restore_held() {
	$snapshot = get_option( 'abh_playwright_fb_held_snapshot', null );
	delete_option( 'abh_playwright_fb_held_snapshot' );
	if ( ! is_array( $snapshot ) ) {
		return;
	}
	foreach ( $snapshot as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$ts = isset( $row['ts'] ) ? (int) $row['ts'] : 0;
		if ( $id < 1 || $ts < 1 || ! get_post( $id ) ) {
			continue;
		}
		update_post_meta( $id, 'abh_writeup_hold_until', $ts );
		wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $id ) );
		if ( $ts > time() ) {
			wp_schedule_single_event( $ts, 'abh_writeup_go_live', array( $id ) );
		}
		if ( ! empty( $row['fb'] ) ) {
			update_post_meta( $id, 'abh_fb_push_when_live', (string) $row['fb'] );
		} else {
			delete_post_meta( $id, 'abh_fb_push_when_live' );
		}
	}
}

if ( $action === 'outbound' ) {
	$id = abh_test_facebook_pick_any();
	if ( $id < 1 ) {
		abh_test_facebook_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	$snap = abh_test_facebook_link_snapshot( $id );
	update_post_meta( $id, 'abh_fb_post_id', 'TEST_POST_ID' );
	$out = function_exists( 'abh_fb_retract_movie_post' ) ? abh_fb_retract_movie_post( $id ) : array();
	$cleared_id = (string) get_post_meta( $id, 'abh_fb_post_id', true );
	abh_test_facebook_restore_snapshot( $id, $snap );
	$env = function_exists( 'abh_environment_name' ) ? abh_environment_name() : '';
	abh_test_facebook_json(
		array(
			'env'         => $env,
			'is_live'     => $env === 'live',
			'allowed'     => function_exists( 'abh_fb_outbound_allowed' ) && abh_fb_outbound_allowed(),
			'can_push'    => function_exists( 'abh_fb_can_push' ) && abh_fb_can_push(),
			'cleared'     => ! empty( $out['cleared'] ),
			'deleted'     => ! empty( $out['deleted'] ),
			'warning'     => isset( $out['warning'] ) ? (string) $out['warning'] : '',
			'linked_after'=> $cleared_id !== '',
		)
	);
	return;
}

if ( $action === 'lock' ) {
	abh_test_facebook_delete_gap_movie( 'lock' );
	$movie_id = wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'post_title'  => 'Playwright FB Lock',
			'post_name'   => abh_test_facebook_gap_slug( 'lock' ),
		),
		true
	);
	if ( is_wp_error( $movie_id ) ) {
		abh_test_facebook_json( array( 'error' => $movie_id->get_error_message() ) );
		return;
	}
	if ( ! function_exists( 'abh_fb_claim_push_lock' ) || ! function_exists( 'abh_fb_release_push_lock' ) ) {
		wp_delete_post( (int) $movie_id, true );
		abh_test_facebook_json( array( 'error' => 'push lock helpers missing.' ) );
		return;
	}
	abh_fb_release_push_lock( (int) $movie_id );
	$first  = abh_fb_claim_push_lock( (int) $movie_id );
	$second = abh_fb_claim_push_lock( (int) $movie_id );
	update_post_meta( (int) $movie_id, 'abh_fb_push_lock', (string) ( time() - ( 16 * MINUTE_IN_SECONDS ) ) );
	$stale = abh_fb_claim_push_lock( (int) $movie_id );
	abh_fb_release_push_lock( (int) $movie_id );
	wp_delete_post( (int) $movie_id, true );
	abh_test_facebook_json(
		array(
			'first'  => $first,
			'second' => $second,
			'stale'  => $stale,
		)
	);
	return;
}

if ( $action === 'go-live-skip' ) {
	abh_test_facebook_delete_gap_movie( 'golive' );
	abh_test_facebook_snapshot_held();
	$movie_id = wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'post_title'  => 'Playwright FB Go Live Skip',
			'post_name'   => abh_test_facebook_gap_slug( 'golive' ),
		),
		true
	);
	if ( is_wp_error( $movie_id ) ) {
		abh_test_facebook_restore_held();
		abh_test_facebook_json( array( 'error' => $movie_id->get_error_message() ) );
		return;
	}
	update_post_meta( $movie_id, 'abh_editorial', 'Playwright leftover Facebook id.' );
	update_post_meta( $movie_id, 'abh_fb_post_id', 'TEST_POST_ID' );
	update_post_meta( $movie_id, 'abh_fb_push_when_live', '1' );
	abh_writeup_go_live( (int) $movie_id );
	$skipped = array(
		'post_id'    => (string) get_post_meta( $movie_id, 'abh_fb_post_id', true ),
		'when_live'  => (string) get_post_meta( $movie_id, 'abh_fb_push_when_live', true ),
		'push_error' => (string) get_post_meta( $movie_id, 'abh_fb_push_error', true ),
	);
	delete_post_meta( $movie_id, 'abh_fb_post_id' );
	delete_post_meta( $movie_id, 'abh_fb_push_error' );
	update_post_meta( $movie_id, 'abh_fb_push_when_live', '1' );
	abh_writeup_go_live( (int) $movie_id );
	$tried = array(
		'post_id'    => (string) get_post_meta( $movie_id, 'abh_fb_post_id', true ),
		'when_live'  => (string) get_post_meta( $movie_id, 'abh_fb_push_when_live', true ),
		'push_error' => (string) get_post_meta( $movie_id, 'abh_fb_push_error', true ),
	);
	wp_clear_scheduled_hook( 'abh_writeup_go_live', array( (int) $movie_id ) );
	wp_delete_post( (int) $movie_id, true );
	abh_test_facebook_restore_held();
	abh_test_facebook_json(
		array(
			'skipped' => $skipped,
			'tried'   => $tried,
		)
	);
	return;
}

if ( $action === 'og-prefer' ) {
	$still = null;
	$cdn   = null;
	$q     = new WP_Query(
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
	foreach ( $q->posts as $candidate ) {
		$candidate = (int) $candidate;
		$items     = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $candidate ) : array();
		if ( ! $items ) {
			$ids = get_post_meta( $candidate, 'abh_fb_image_ids', true );
			if ( ! is_array( $ids ) || ! $ids ) {
				continue;
			}
		}
		$first = $items ? $items[0] : array( 'type' => 'id', 'id' => (int) $ids[0] );
		if ( empty( $first['type'] ) ) {
			continue;
		}
		if ( $first['type'] === 'id' ) {
			$aid = (int) $first['id'];
			if ( $aid < 1 ) {
				continue;
			}
			$url = function_exists( 'abh_usable_attachment_url' ) ? abh_usable_attachment_url( $aid, 'full' ) : '';
			if ( $url === '' ) {
				continue;
			}
		} elseif ( $first['type'] !== 'tmdb' ) {
			continue;
		}
		$prev_url  = (string) get_post_meta( $candidate, 'cf_poster_url', true );
		$prev_path = (string) get_post_meta( $candidate, 'cf_poster_path', true );
		update_post_meta( $candidate, 'cf_poster_url', 'https://image.tmdb.org/t/p/w500/abhplay-gap-poster.jpg' );
		update_post_meta( $candidate, 'cf_poster_path', '/abhplay-gap-poster.jpg' );
		$img = function_exists( 'abh_movie_share_image' ) ? abh_movie_share_image( $candidate ) : array();
		if ( $prev_url !== '' ) {
			update_post_meta( $candidate, 'cf_poster_url', $prev_url );
		} else {
			delete_post_meta( $candidate, 'cf_poster_url' );
		}
		if ( $prev_path !== '' ) {
			update_post_meta( $candidate, 'cf_poster_path', $prev_path );
		} else {
			delete_post_meta( $candidate, 'cf_poster_path' );
		}
		$share = isset( $img['url'] ) ? (string) $img['url'] : '';
		$still = array(
			'id'      => $candidate,
			'url'     => $share,
			'is_ours' => function_exists( 'abh_share_image_is_ours' ) && abh_share_image_is_ours( $share ),
			'is_tmdb' => (bool) preg_match( '/image\.tmdb\.org/i', $share ),
			'is_logo' => (bool) preg_match( '/logo|cameraguy/i', $share ),
		);
		break;
	}
	foreach ( $q->posts as $candidate ) {
		$candidate = (int) $candidate;
		$items     = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $candidate ) : array();
		$ids       = get_post_meta( $candidate, 'abh_fb_image_ids', true );
		if ( $items || ( is_array( $ids ) && $ids ) ) {
			continue;
		}
		$prev_url  = (string) get_post_meta( $candidate, 'cf_poster_url', true );
		$prev_path = (string) get_post_meta( $candidate, 'cf_poster_path', true );
		update_post_meta( $candidate, 'cf_poster_url', 'https://image.tmdb.org/t/p/w500/abhplay-gap-poster.jpg' );
		update_post_meta( $candidate, 'cf_poster_path', '/abhplay-gap-poster.jpg' );
		$img = function_exists( 'abh_movie_share_image' ) ? abh_movie_share_image( $candidate ) : array();
		if ( $prev_url !== '' ) {
			update_post_meta( $candidate, 'cf_poster_url', $prev_url );
		} else {
			delete_post_meta( $candidate, 'cf_poster_url' );
		}
		if ( $prev_path !== '' ) {
			update_post_meta( $candidate, 'cf_poster_path', $prev_path );
		} else {
			delete_post_meta( $candidate, 'cf_poster_path' );
		}
		$share = isset( $img['url'] ) ? (string) $img['url'] : '';
		$cdn   = array(
			'id'      => $candidate,
			'url'     => $share,
			'is_ours' => function_exists( 'abh_share_image_is_ours' ) && abh_share_image_is_ours( $share ),
			'is_tmdb' => (bool) preg_match( '/image\.tmdb\.org/i', $share ),
			'is_logo' => (bool) preg_match( '/logo|cameraguy/i', $share ),
		);
		break;
	}
	if ( ! $still && ! $cdn ) {
		abh_test_facebook_json( array( 'error' => 'Need a published movie to check share images.' ) );
		return;
	}
	abh_test_facebook_json(
		array(
			'still'        => $still,
			'cdn'          => $cdn,
			'still_wins'   => is_array( $still ) && ( ( ! empty( $still['is_ours'] ) && empty( $still['is_tmdb'] ) ) || ( ! empty( $still['is_tmdb'] ) && empty( $still['is_logo'] ) ) ),
			'cdn_fallback' => is_array( $cdn ) && ! empty( $cdn['is_tmdb'] ),
		)
	);
	return;
}

if ( $action === 'pretty-slug' ) {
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
		$id   = (int) $id;
		$name = (string) get_post_field( 'post_name', $id );
		$slug = (string) get_post_meta( $id, 'abh_public_slug', true );
		if ( $slug === '' && function_exists( 'abh_movie_ensure_public_slug' ) ) {
			$slug = (string) abh_movie_ensure_public_slug( $id );
		}
		if ( ! preg_match( '/^[0-9]+$/', $name ) || $slug === '' || $slug === $name ) {
			continue;
		}
		if ( function_exists( 'abh_movie_is_indexable' ) && ! abh_movie_is_indexable( $id ) ) {
			continue;
		}
		$pretty = function_exists( 'abh_public_permalink' ) ? abh_public_permalink( $id ) : get_permalink( $id );
		abh_test_facebook_json(
			array(
				'id'     => $id,
				'tmdb'   => $name,
				'slug'   => $slug,
				'numeric'=> home_url( '/movie/' . $name . '/' ),
				'pretty' => is_string( $pretty ) ? $pretty : '',
			)
		);
		return;
	}
	abh_test_facebook_json( array( 'error' => 'Need a published movie with a numeric post_name and a pretty public slug.' ) );
	return;
}

abh_test_facebook_json( array( 'error' => 'Unknown action.' ) );
