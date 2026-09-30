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
		'has_discs' => function_exists( 'abh_edition_list' ) && (bool) abh_edition_list( $id ),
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
				'og_image_is_logo' => isset( $og['image'] ) && (bool) preg_match( '/logo|cameraguy/i', (string) $og['image'] ),
				'custom_got_link'  => strpos( $custom_plain, 'utm_source=facebook' ) !== false && substr_count( strtolower( $custom_plain ), 'anywherebuthollywood.com' ) === 1,
				'custom_kept_one'  => substr_count( strtolower( $custom_linked ), 'anywherebuthollywood.com' ) === 1 && strpos( $custom_linked, 'utm_source=facebook' ) === false,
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

abh_test_facebook_json( array( 'error' => 'Unknown action.' ) );
