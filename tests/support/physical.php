<?php
/**
 * Local-only helpers for physical-media Playwright tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 * Does not call UPCMDB, UPCitemdb, eBay, or Claude.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'guards';

function abh_test_physical_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

function abh_test_physical_pick_movies() {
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
		if ( abh_physical_movie_listing_empty( $id ) ) {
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

function abh_test_physical_restore_queue() {
	$snap = get_option( 'abh_playwright_physical_queue', null );
	delete_option( 'abh_playwright_physical_queue' );
	if ( $snap === null ) {
		return;
	}
	abh_physical_empty_queue_save( is_array( $snap ) ? $snap : array() );
}

function abh_test_physical_restore_thin() {
	$snap = get_option( 'abh_playwright_physical_thin', null );
	delete_option( 'abh_playwright_physical_thin' );
	if ( $snap === null ) {
		return;
	}
	$snap = is_array( $snap ) ? $snap : array();
	if ( ! $snap ) {
		delete_option( 'abh_physical_thin_queue' );
		return;
	}
	abh_physical_thin_queue_save( $snap );
}

function abh_test_physical_restore_quota() {
	$snap = get_option( 'abh_playwright_physical_quota', null );
	delete_option( 'abh_playwright_physical_quota' );
	if ( $snap === null ) {
		return;
	}
	if ( is_array( $snap ) && $snap ) {
		update_option( 'abh_physical_quota_alert', $snap, false );
		return;
	}
	abh_physical_quota_alert_clear();
}

function abh_test_physical_restore_last() {
	$snap = get_option( 'abh_playwright_physical_last', null );
	delete_option( 'abh_playwright_physical_last' );
	if ( $snap === null ) {
		return;
	}
	if ( is_array( $snap ) && $snap ) {
		update_option( 'abh_physical_refresh_last', $snap, false );
		return;
	}
	delete_option( 'abh_physical_refresh_last' );
}

function abh_test_physical_delete_play_discs() {
	$posts = get_posts(
		array(
			'post_type'      => 'abh_disc',
			'post_status'    => 'any',
			'posts_per_page' => 20,
			'meta_key'       => 'abh_disc_label',
			'meta_value'     => 'ABH Playwright Physical',
		)
	);
	foreach ( $posts as $post ) {
		wp_delete_post( (int) $post->ID, true );
	}
}

function abh_test_collection_user() {
	$login = 'abhplaycollection';
	$user  = get_user_by( 'login', $login );
	if ( $user ) {
		return (int) $user->ID;
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.com',
			'user_pass'    => 'Local-playwright-1',
			'display_name' => 'Play Collector',
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	update_user_meta( (int) $id, 'abh_email_verified', '1' );
	return (int) $id;
}

function abh_test_collection_cleanup( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$extra   = (int) get_option( 'abh_playwright_collection_correction_disc', 0 );
	if ( $extra > 0 ) {
		wp_delete_post( $extra, true );
		delete_option( 'abh_playwright_collection_correction_disc' );
	}
	if ( $user_id < 1 ) {
		return;
	}
	$discs = get_posts(
		array(
			'post_type'      => 'abh_disc',
			'post_status'    => 'any',
			'author'         => $user_id,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( $discs as $id ) {
		wp_delete_post( (int) $id, true );
	}
	$corrections = get_posts(
		array(
			'post_type'      => 'abh_correction',
			'post_status'    => 'any',
			'author'         => $user_id,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	foreach ( $corrections as $id ) {
		wp_delete_post( (int) $id, true );
	}
	if ( abh_collection_table_ready() ) {
		$wpdb->delete( abh_collection_table(), array( 'user_id' => $user_id ), array( '%d' ) );
	}
}

function abh_test_collection_fixture() {
	$user_id = abh_test_collection_user();
	if ( $user_id < 1 ) {
		return array( 'error' => 'Could not create the collector.' );
	}
	abh_test_collection_cleanup( $user_id );
	$picked = abh_test_physical_pick_movies();
	$movie  = (int) $picked['with'];
	if ( $movie < 1 ) {
		$movie = (int) $picked['without'];
	}
	if ( $movie < 1 ) {
		return array( 'error' => 'No published movie.' );
	}
	$token = (string) time();
	$fields = array(
		'format'         => 'blu-ray',
		'country'        => 'US',
		'region'         => 'A',
		'label'          => 'ABH Playwright Collection',
		'year'           => '2024',
		'upc'            => '',
		'catalog_number' => 'ABHCOL' . $token,
		'discs'          => '1',
	);
	$disc = (int) abh_add_edition(
		$movie,
		$fields,
		array(
			'source' => 'member',
			'author' => $user_id,
		)
	);
	if ( $disc < 1 ) {
		return array( 'error' => 'Could not add the collection edition.' );
	}

	// A second row with no member author. It is the row a member can correct:
	// their own edition carries edit and remove controls instead.
	$correction_fields                   = $fields;
	$correction_fields['label']          = 'ABH Playwright Catalog';
	$correction_fields['catalog_number'] = 'ABHCOLSTAFF' . $token;
	$correction_disc                     = (int) abh_add_edition(
		$movie,
		$correction_fields,
		array(
			'source' => 'catalog',
			'author' => 0,
		)
	);
	if ( $correction_disc < 1 ) {
		return array( 'error' => 'Could not add the correction edition.' );
	}
	update_option( 'abh_playwright_collection_correction_disc', $correction_disc, false );

	$empty_movie = ! empty( $picked['without'] ) && abh_physical_movie_listing_empty( (int) $picked['without'] )
		? (int) $picked['without']
		: 0;

	$parts = function_exists( 'abh_collection_movie_parts' )
		? abh_collection_movie_parts( $movie )
		: array( 'title' => get_the_title( $movie ) );
	return array(
		'movie'           => $movie,
		'disc'            => $disc,
		'correction_disc' => $correction_disc,
		'user'            => $user_id,
		'title'           => html_entity_decode( (string) $parts['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		'path'            => (string) wp_parse_url( get_permalink( $movie ), PHP_URL_PATH ),
		'profile'         => function_exists( 'abh_profile_url' ) ? abh_profile_url( $user_id ) : '',
		'token'           => $token,
		// A published film with no edition at all. The card it renders has no
		// More editions fold, which is what the guest test reads. Re-checked
		// here because an earlier spec can add an edition to the picked film.
		'empty_movie'     => $empty_movie,
		'empty_path'      => $empty_movie
			? (string) wp_parse_url( get_permalink( $empty_movie ), PHP_URL_PATH )
			: '',
	);
}


if ( $action === 'collection' ) {
	$fixture = abh_test_collection_fixture();
	if ( isset( $fixture['error'] ) ) {
		abh_test_physical_json( $fixture );
		return;
	}
	$user_id = (int) $fixture['user'];
	$movie   = (int) $fixture['movie'];
	$disc    = (int) $fixture['disc'];
	$out     = array(
		'movie'       => $movie,
		'disc'        => $disc,
		'user'        => $user_id,
		'added'       => $disc > 0,
		'table_ready' => abh_collection_table_ready(),
		'correction_cpt' => post_type_exists( 'abh_correction' ),
	);
	try {
		wp_set_current_user( $user_id );
		$out['owns_after_add']   = abh_collection_set( $user_id, $disc, true );
		$out['owns_now']         = abh_collection_user_owns( $disc, $user_id );
		$out['collection_count'] = abh_collection_count( $user_id );
		$items                   = abh_collection_items( $user_id );
		$out['collection_items'] = count( $items );
		$out['collection_disc']  = $items && isset( $items[0]['disc_id'] ) ? (int) $items[0]['disc_id'] : 0;
		$out['contribution']     = abh_member_contribution_counts( $user_id );
		$out['contribution_text'] = abh_member_contribution_label( $out['contribution'] );

		$correction = abh_correction_submit(
			$movie,
			$disc,
			'The catalog number on this pressing is wrong.',
			'https://example.com/abh-collection-source',
			$user_id
		);
		$out['correction_pending'] = $correction > 0 && get_post_status( $correction ) === 'pending';
		$out['pending_not_counted'] = abh_member_contribution_counts( $user_id );
		if ( $correction ) {
			wp_update_post(
				array(
					'ID'          => $correction,
					'post_status' => 'publish',
				)
			);
		}
		$out['accepted']            = $correction > 0 && get_post_status( $correction ) === 'publish';
		$out['accepted_contribution'] = abh_member_contribution_counts( $user_id );

		$out['guest_own_refused'] = ! abh_collection_set( 0, $disc, true );
		$signed_in                = get_current_user_id();
		wp_set_current_user( 0 );
		$out['guest_correction_refused'] = 0 === abh_correction_submit( $movie, $disc, 'A guest note.' );
		wp_set_current_user( $signed_in );
		$gaps                             = abh_missing_edition_gaps( 20 );
		$out['gap_total']                 = (int) $gaps['total'];
		$out['gap_rows']                  = count( $gaps['gaps'] );
		$out['gap_has_no_edition_bucket'] = $gaps['no_edition'] + $gaps['thin'] === $gaps['total'];
		$collection_markup                = abh_collection_markup( $user_id );
		$out['collection_heading']        = false !== strpos( $collection_markup, '>Collection</h1>' );
		$film_label                       = function_exists( 'abh_collection_movie_parts' )
			? abh_collection_movie_parts( $movie )['title']
			: get_the_title( $movie );
		$out['collection_has_film']       = $film_label !== '' && (
			false !== strpos( $collection_markup, $film_label )
			|| false !== strpos( $collection_markup, esc_html( $film_label ) )
		);
		$missing_markup                   = abh_missing_editions_markup();
		$out['missing_heading']           = false !== strpos( $missing_markup, 'Missing editions' );
		$out['missing_has_group']         = false !== strpos( $missing_markup, 'abh-missing-group' );

		$out['removed']          = abh_collection_set( $user_id, $disc, false );
		$out['owns_after_remove'] = abh_collection_user_owns( $disc, $user_id );
		$out['collection_after']  = abh_collection_count( $user_id );

		$credited = function_exists( 'abh_member_contribution_label' )
			? abh_member_contribution_label( abh_member_contribution_counts( $user_id ) )
			: '';
		$out['profile_has_contribution'] = $credited !== '' && false !== strpos( $credited, 'correction' );
		$out['card_has_own']             = false !== strpos( abh_disc_card_html( get_post( $disc ), $movie ), 'abh-disc-own' );
	} finally {
		abh_test_collection_cleanup( $user_id );
	}
	abh_test_physical_json( $out );
	return;
}

if ( $action === 'collection-setup' ) {
	// The admin switch is a saved option, so a run that follows someone turning
	// collections off would otherwise fail on state no test in this suite set.
	if ( function_exists( 'abh_collection_set_enabled' ) ) {
		abh_collection_set_enabled( true );
	}
	$enabled = function_exists( 'abh_collection_enabled' ) && abh_collection_enabled();
	abh_test_physical_json( array( 'enabled' => $enabled ) );
	return;
}

if ( $action === 'collection-fixture' ) {
	abh_test_physical_json( abh_test_collection_fixture() );
	return;
}

if ( $action === 'collection-cleanup' ) {
	$user = get_user_by( 'login', 'abhplaycollection' );
	abh_test_collection_cleanup( $user ? (int) $user->ID : 0 );
	abh_test_physical_json( array( 'ok' => true ) );
	return;
}


if ( $action === 'snapshot' ) {
	update_option( 'abh_playwright_physical_queue', abh_physical_empty_queue_get(), false );
	// The thin-catalog notice borrows a published film, so a stale entry from an
	// earlier aborted run would name the same film the empty-listing notice does.
	// Snapshot it like the other queues and start the run with a clean one.
	update_option( 'abh_playwright_physical_thin', abh_physical_thin_queue_get(), false );
	abh_physical_thin_queue_save( array() );
	$quota = abh_physical_quota_alert_get();
	update_option( 'abh_playwright_physical_quota', $quota ? $quota : array(), false );
	$last = get_option( 'abh_physical_refresh_last', array() );
	update_option( 'abh_playwright_physical_last', is_array( $last ) ? $last : array(), false );
	abh_test_physical_json( array( 'ok' => true ) );
	return;
}

if ( $action === 'cleanup' ) {
	abh_test_physical_restore_queue();
	abh_test_physical_restore_thin();
	abh_test_physical_restore_quota();
	abh_test_physical_restore_last();
	abh_test_physical_delete_play_discs();
	abh_test_physical_json( array( 'ok' => true ) );
	return;
}

if ( $action === 'guards' ) {
	$ids  = abh_physical_refresh_due_ids( 8 );
	$imdb = true;
	foreach ( $ids as $id ) {
		if ( trim( (string) get_post_meta( $id, 'cf_imdb_id', true ) ) === '' ) {
			$imdb = false;
		}
	}
	$movie    = $ids ? (int) $ids[0] : 0;
	$fields   = array(
		'format'  => 'uhd',
		'country' => 'US',
		'region'  => '',
		'label'   => 'ABH Playwright Reject',
		'year'    => '1999',
		'upc'     => '',
		'discs'   => '1',
	);
	$rejected = false;
	if ( $movie ) {
		abh_edition_reject( $movie, $fields );
		$rejected = abh_add_edition( $movie, $fields, array( 'source' => 'catalog', 'author' => 0 ) ) === 0;
		abh_edition_clear_rejected( $movie, $fields );
	}
	$prev                  = abh_physical_empty_queue_get();
	$picked                = abh_test_physical_pick_movies();
	$with                  = $picked['with'];
	$without               = $picked['without'];
	abh_physical_empty_queue_save( array( $with, $without ) );
	$pruned                = abh_physical_empty_queue_prune();
	abh_physical_empty_queue_save( $prev );
	abh_test_physical_json(
		array(
			'enabled'                 => abh_physical_refresh_enabled(),
			'scheduled'               => (bool) wp_next_scheduled( 'abh_physical_refresh_cron' ),
			'count'                   => count( $ids ),
			'all_imdb'                => $imdb,
			'rejects_catalog'         => $rejected,
			'with'                    => $with,
			'without'                 => $without,
			'pruned_kept_empty'       => in_array( $without, $pruned, true ),
			'pruned_dropped_listed'   => ! in_array( $with, $pruned, true ),
		)
	);
	return;
}

if ( $action === 'cron-local' ) {
	$queue = abh_physical_empty_queue_get();
	$due   = abh_physical_refresh_due_ids( 12 );
	$stamps = array();
	foreach ( $due as $id ) {
		$stamps[ (string) $id ] = (string) get_post_meta( $id, 'abh_physical_refreshed_at', true );
	}
	abh_physical_refresh_cron();
	$after = array();
	foreach ( $due as $id ) {
		$after[ (string) $id ] = (string) get_post_meta( $id, 'abh_physical_refreshed_at', true );
	}
	abh_test_physical_json(
		array(
			'env'            => function_exists( 'abh_environment_name' ) ? abh_environment_name() : '',
			'queue_same'     => abh_physical_empty_queue_get() === $queue,
			'stamps_same'    => $stamps === $after,
			'due'            => count( $due ),
		)
	);
	return;
}

if ( $action === 'owned' ) {
	$picked = abh_test_physical_pick_movies();
	$movie  = $picked['with'] ? $picked['with'] : $picked['without'];
	if ( ! $movie ) {
		abh_test_physical_json( array( 'error' => 'No published movie.' ) );
		return;
	}
	$fields = array(
		'format'  => 'dvd',
		'country' => 'US',
		'region'  => '1',
		'label'   => 'ABH Playwright Physical',
		'year'    => '1994',
		'upc'     => '190199401234',
		'discs'   => '1',
	);
	$member_id = abh_add_edition( $movie, $fields, array( 'source' => 'member', 'author' => 1 ) );
	$catalog   = $fields;
	unset( $catalog['upc'] );
	$catalog['upc'] = '';
	$skip_member = $member_id ? abh_physical_refresh_skips_owned( $movie, $catalog ) : false;
	if ( $member_id ) {
		wp_delete_post( (int) $member_id, true );
	}
	$staff_id = abh_add_edition( $movie, $fields, array( 'source' => 'staff', 'author' => 1 ) );
	if ( $staff_id ) {
		update_post_meta( $staff_id, 'abh_disc_edited_by', 1 );
	}
	$skip_staff = $staff_id ? abh_physical_refresh_skips_owned( $movie, $catalog ) : false;
	if ( $staff_id ) {
		wp_delete_post( (int) $staff_id, true );
	}
	abh_test_physical_json(
		array(
			'movie'        => (int) $movie,
			'member_id'    => (int) $member_id,
			'skip_member'  => $skip_member,
			'skip_staff'   => $skip_staff,
		)
	);
	return;
}

if ( $action === 'setup-notice' ) {
	$picked = abh_test_physical_pick_movies();
	$id     = (int) $picked['without'];
	if ( $id < 1 ) {
		abh_test_physical_json( array( 'error' => 'No empty physical listing.' ) );
		return;
	}
	abh_physical_empty_queue_save( array( $id ) );
	$edit = get_edit_post_link( $id, 'raw' );
	abh_test_physical_json(
		array(
			'id'    => $id,
			'label' => abh_physical_empty_movie_label( $id ),
			'edit'  => is_string( $edit ) ? $edit : '',
		)
	);
	return;
}

if ( $action === 'mail' ) {
	$picked = abh_test_physical_pick_movies();
	$id     = (int) $picked['without'];
	if ( $id < 1 ) {
		abh_test_physical_json( array( 'error' => 'No empty physical listing.' ) );
		return;
	}
	$label = abh_physical_empty_movie_label( $id );
	$sent  = abh_physical_empty_alert_mail( array( $id ) );
	abh_test_physical_json(
		array(
			'sent'  => (bool) $sent,
			'id'    => $id,
			'label' => $label,
			'to'    => (string) get_option( 'admin_email' ),
		)
	);
	return;
}

if ( $action === 'empty-listing' ) {
	$list = abh_physical_empty_listing();
	$open_empty      = true;
	$open_unscanned  = true;
	foreach ( $list['open'] as $id ) {
		if ( ! abh_physical_movie_listing_empty( $id ) ) {
			$open_empty = false;
		}
		if ( (int) get_post_meta( $id, 'abh_physical_refreshed_at', true ) >= 1 ) {
			$open_unscanned = false;
		}
	}
	$more_empty = true;
	foreach ( $list['more'] as $id ) {
		if ( ! abh_physical_movie_listing_empty( $id ) ) {
			$more_empty = false;
		}
	}
	$open_first = $list['open'] ? abh_physical_empty_movie_label( $list['open'][0] ) : '';
	$more_first = $list['more'] ? abh_physical_empty_movie_label( $list['more'][0] ) : '';
	$rest       = count( $list['more'] );
	abh_test_physical_json(
		array(
			'total'           => (int) $list['total'],
			'open_count'      => count( $list['open'] ),
			'more_count'      => $rest,
			'open_capped'     => count( $list['open'] ) <= 12,
			'open_empty'      => $open_empty,
			'open_unscanned'  => $open_unscanned,
			'more_empty'      => $more_empty,
			'open_first'      => $open_first,
			'more_first'      => $more_first,
			'more_summary'    => $rest === 1 ? '1 more without discs' : ( $rest ? $rest . ' more without discs' : '' ),
			'total_label'     => (int) $list['total'] === 1 ? '1 film without discs.' : (int) $list['total'] . ' films without discs.',
		)
	);
	return;
}

if ( $action === 'last-run-setup' ) {
	$picked  = abh_test_physical_pick_movies();
	$hit     = (int) $picked['with'];
	$miss    = (int) $picked['without'];
	if ( $hit < 1 || $miss < 1 ) {
		abh_test_physical_json( array( 'error' => 'Need one listed film and one empty listing.' ) );
		return;
	}
	$kept = 0;
	$q    = new WP_Query(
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
		if ( $id === $hit || $id === $miss || abh_physical_movie_listing_empty( $id ) ) {
			continue;
		}
		$kept = $id;
		break;
	}
	$results = array(
		array(
			'id'    => $hit,
			'added' => 2,
			'empty' => false,
			'found' => 4,
		),
		array(
			'id'    => $miss,
			'added' => 0,
			'empty' => true,
			'found' => 0,
		),
	);
	if ( $kept ) {
		$results[] = array(
			'id'    => $kept,
			'added' => 0,
			'empty' => false,
			'found' => 1,
		);
	}
	update_option(
		'abh_physical_refresh_last',
		array(
			'at'      => time(),
			'movies'  => count( $results ),
			'added'   => 2,
			'empty'   => 1,
			'error'   => '',
			'pending' => count( $results ),
			'results' => $results,
		),
		false
	);
	$groups = abh_physical_refresh_last_groups();
	abh_test_physical_json(
		array(
			'hit'          => $hit,
			'miss'         => $miss,
			'kept'         => $kept,
			'hit_label'    => abh_physical_empty_movie_label( $hit ),
			'miss_label'   => abh_physical_empty_movie_label( $miss ),
			'kept_label'   => $kept ? abh_physical_empty_movie_label( $kept ) : '',
			'grouped_hit'  => $groups['hits'] === array( $hit ),
			'grouped_miss' => $groups['misses'] === array( $miss ),
			'grouped_kept' => $kept ? $groups['kept'] === array( $kept ) : $groups['kept'] === array(),
		)
	);
	return;
}

if ( $action === 'manual-scan' ) {
	$picked = abh_test_physical_pick_movies();
	$id     = (int) $picked['without'];
	if ( $id < 1 ) {
		abh_test_physical_json( array( 'error' => 'No empty physical listing.' ) );
		return;
	}
	$prev_seen  = (string) get_post_meta( $id, 'abh_physical_refreshed_at', true );
	$prev_rev   = (string) get_post_meta( $id, 'abh_physical_search_rev', true );
	$prev_queue = abh_physical_empty_queue_get();
	$prev_last  = get_option( 'abh_physical_refresh_last', array() );
	delete_post_meta( $id, 'abh_physical_refreshed_at' );

	$no_movie = abh_physical_record_manual_search( 0, array( array( 'format' => 'dvd' ) ) );
	$quota    = abh_physical_record_manual_search( $id, new WP_Error( 'abh_upcmdb_quota', 'UPCMDB monthly request limit reached.' ) );
	$upc      = abh_physical_record_manual_search( $id, new WP_Error( 'abh_upcitemdb_quota', 'UPCitemdb monthly request limit reached.' ) );
	$auth     = abh_physical_record_manual_search( $id, new WP_Error( 'abh_upcmdb_auth', 'UPCMDB rejected the key.' ) );
	$http     = abh_physical_record_manual_search( $id, new WP_Error( 'abh_upcmdb_http', 'Network blip.' ) );
	$failed   = (int) get_post_meta( $id, 'abh_physical_refreshed_at', true );

	$empty       = abh_physical_record_manual_search( $id, new WP_Error( 'abh_claude_empty', 'No disc editions were found.' ) );
	$empty_stamp = (int) get_post_meta( $id, 'abh_physical_refreshed_at', true );
	$after_empty = abh_physical_empty_listing();
	$last_after_empty = get_option( 'abh_physical_refresh_last', array() );

	delete_post_meta( $id, 'abh_physical_refreshed_at' );
	$found       = abh_physical_record_manual_search( $id, array( array( 'format' => 'dvd', 'label' => 'ABH Playwright Physical' ) ) );
	$found_stamp = (int) get_post_meta( $id, 'abh_physical_refreshed_at', true );
	$after_found = abh_physical_empty_listing();
	$last_after_found = get_option( 'abh_physical_refresh_last', array() );

	if ( $prev_seen !== '' ) {
		update_post_meta( $id, 'abh_physical_refreshed_at', $prev_seen );
	} else {
		delete_post_meta( $id, 'abh_physical_refreshed_at' );
	}
	if ( $prev_rev !== '' ) {
		update_post_meta( $id, 'abh_physical_search_rev', $prev_rev );
	} else {
		delete_post_meta( $id, 'abh_physical_search_rev' );
	}
	abh_physical_empty_queue_save( $prev_queue );
	if ( is_array( $prev_last ) && $prev_last ) {
		update_option( 'abh_physical_refresh_last', $prev_last, false );
	} else {
		delete_option( 'abh_physical_refresh_last' );
	}

	abh_test_physical_json(
		array(
			'id'                 => $id,
			'no_movie'           => $no_movie === false,
			'quota_ignored'      => $quota === false,
			'upc_quota_ignored'  => $upc === false,
			'auth_ignored'       => $auth === false,
			'http_ignored'       => $http === false,
			'failed_unstamped'   => $failed < 1,
			'empty_noted'        => (bool) $empty,
			'empty_stamped'      => $empty_stamp >= 1,
			'empty_in_open'      => in_array( $id, $after_empty['open'], true ),
			'empty_in_more'      => in_array( $id, $after_empty['more'], true ),
			'found_noted'        => (bool) $found,
			'found_stamped'      => $found_stamp >= 1,
			'found_in_open'      => in_array( $id, $after_found['open'], true ),
			'found_in_more'      => in_array( $id, $after_found['more'], true ),
			'last_run_untouched' => $last_after_empty === $prev_last && $last_after_found === $prev_last,
		)
	);
	return;
}

if ( $action === 'quota-setup' ) {
	abh_physical_quota_alert_clear();
	$ignored = abh_physical_quota_alert_raise( new WP_Error( 'abh_upcmdb_http', 'Network blip.' ) );
	$error   = new WP_Error( 'abh_upcmdb_quota', 'UPCMDB monthly request limit reached.' );
	$first   = abh_physical_quota_alert_raise( $error );
	$second  = abh_physical_quota_alert_raise( $error );
	$have    = abh_physical_quota_alert_get();
	abh_test_physical_json(
		array(
			'ignored'       => $ignored === array(),
			'mailed'        => ! empty( $first['mailed'] ),
			'source'        => isset( $first['source'] ) ? $first['source'] : '',
			'message'       => isset( $first['message'] ) ? $first['message'] : '',
			'same_alert'    => isset( $first['at'], $second['at'] ) && (int) $first['at'] === (int) $second['at'],
			'stored'        => ! empty( $have['code'] ) && $have['code'] === 'abh_upcmdb_quota',
		)
	);
	return;
}

if ( $action === 'quota-check' ) {
	$have = abh_physical_quota_alert_get();
	abh_test_physical_json(
		array(
			'cleared' => $have === array(),
		)
	);
	return;
}

if ( $action === 'upcitemdb-state' ) {
	$raw = get_option( 'abh_upcitemdb_search', '__missing__' );
	abh_test_physical_json(
		array(
			'switch_option' => is_string( $raw ) ? $raw : '__missing__',
			'switch_gone'   => '__missing__' === $raw,
			'switch_helper' => function_exists( 'abh_upcitemdb_search_enabled' ),
			'ready'         => function_exists( 'abh_upcitemdb_ready' ) && abh_upcitemdb_ready(),
		)
	);
	return;
}

/**
 * The switch on a row: a row that is switched off keeps its saved key and is
 * never asked, a row that is left on is asked as before, and when every row is
 * off the backup button goes dead rather than promising a search it cannot run.
 * Switching the top row off is not a way to empty the list: the lead passes to
 * the first row left on, so 'primary' still has a database to ask.
 *
 * Each provider appears once and is counted by host, so "not asked" is proved
 * by the host that never appeared in a request rather than by a count. The
 * saved list and the cached eBay token are put back before the action answers,
 * which is why the page right after this one is unchanged.
 */
if ( $action === 'catalog-toggle' ) {
	$snapshot = get_option( 'abh_physical_catalogs', null );
	$ebay_app = 'ABHPLAYWRIGHTAPPID';
	$ebay_cert = 'ABHPLAYWRIGHTCERTID';
	$upc_key   = 'PWUPCITEMDBKEY00000000000000000001';
	$facts     = array(
		'title' => 'ABH Playwright Catalog Switch',
		'year'  => 1999,
	);
	$asked     = array();
	$reply     = function ( $body ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub      = function ( $preempt, $args, $url ) use ( &$asked, $reply ) {
		$url     = (string) $url;
		$host    = (string) wp_parse_url( $url, PHP_URL_HOST );
		$asked[] = $host;
		if ( false !== strpos( $url, 'identity/v1/oauth2/token' ) ) {
			return $reply( wp_json_encode( array( 'access_token' => 'ABH-PLAYWRIGHT-TOKEN', 'expires_in' => 7200 ) ) );
		}
		if ( false !== strpos( $host, 'ebay' ) ) {
			return $reply( wp_json_encode( array( 'total' => 0, 'itemSummaries' => array() ) ) );
		}
		if ( false !== strpos( $host, 'upcitemdb' ) ) {
			return $reply( wp_json_encode( array( 'code' => 'OK', 'total' => 0, 'items' => array() ) ) );
		}
		return $reply( wp_json_encode( array( 'results' => array() ) ) );
	};
	$hosts     = function ( $urls ) {
		$out = array(
			'upcmdb'    => 0,
			'upcitemdb' => 0,
			'ebay'      => 0,
			'other'     => 0,
		);
		foreach ( $urls as $host ) {
			if ( false !== strpos( $host, 'upcitemdb' ) ) {
				$out['upcitemdb']++;
			} elseif ( false !== strpos( $host, 'ebay' ) ) {
				$out['ebay']++;
			} elseif ( false !== strpos( $host, 'upcmdb' ) ) {
				$out['upcmdb']++;
			} else {
				$out['other']++;
			}
		}
		return $out;
	};

	// Rows as the settings page posts them: every row carries its own switch, the
	// top row included, so the middle row here is the only one unchecked and the
	// eBay row is ticked.
	$one_off = abh_physical_catalog_entries_from_post(
		array(
			'p1' => array(
				'provider' => 'upcmdb',
				'key'      => 'PWUPCMDBKEY0000000000000000000001',
				'enabled'  => '1',
			),
			'b1' => array( 'provider' => 'upcitemdb', 'key' => $upc_key ),
			'b2' => array(
				'provider' => 'ebay',
				'app_id'   => $ebay_app,
				'cert_id'  => $ebay_cert,
				'enabled'  => '1',
			),
		),
		array()
	);
	update_option( 'abh_physical_catalogs', $one_off, false );

	$listed   = abh_physical_catalog_entries();
	$flags    = array();
	foreach ( $listed as $entry ) {
		$flags[] = abh_physical_catalog_enabled( $entry );
	}
	$named      = abh_physical_catalog_named_list();
	$buttons    = abh_physical_search_buttons();
	$any_backup = abh_physical_catalog_any_ready( false );
	$ready_off  = isset( $listed[1] ) && abh_physical_catalog_ready( $listed[1] );
	$kept_key    = abh_physical_catalog_field( 'upcitemdb', 'key', 0 );
	$primary_key = abh_physical_catalog_field( 'upcmdb', 'key', 0 );

	// UPCitemdb caches an answer for an hour, and the stubs answer this title
	// with nothing, so a cached run would read as "never asked" even though the
	// row was asked. Clearing the cache makes the hosts counted below the
	// requests this action really made, which is what the assertions read.
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_abh\\_upcitemdb\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_abh\\_upcitemdb\\_%'"
	);

	delete_transient( 'abh_ebay_oauth_token' );
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$one_run = abh_physical_catalog_run( $facts, '', 'backup' );
	remove_filter( 'pre_http_request', $stub, 10 );
	delete_transient( 'abh_ebay_oauth_token' );
	$one_hits = $hosts( $asked );

	// The same two backups with both switches off: nothing left to ask, so the
	// backup button stops offering a search it cannot run.
	$both_off = abh_physical_catalog_entries_from_post(
		array(
			'p1' => array(
				'provider' => 'upcmdb',
				'key'      => 'PWUPCMDBKEY0000000000000000000001',
				'enabled'  => '1',
			),
			'b1' => array( 'provider' => 'upcitemdb', 'key' => $upc_key ),
			'b2' => array(
				'provider' => 'ebay',
				'app_id'   => $ebay_app,
				'cert_id'  => $ebay_cert,
			),
		),
		array()
	);
	update_option( 'abh_physical_catalogs', $both_off, false );
	$off_named     = abh_physical_catalog_named_list();
	$off_button    = abh_physical_search_buttons();
	$off_any       = abh_physical_catalog_any_ready( false );
	$off_key_saved = abh_physical_catalog_field( 'upcitemdb', 'key', 0 );
	$asked      = array();
	delete_transient( 'abh_ebay_oauth_token' );
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$off_run = abh_physical_catalog_run( $facts, '', 'backup' );
	remove_filter( 'pre_http_request', $stub, 10 );
	delete_transient( 'abh_ebay_oauth_token' );
	$off_hits = $hosts( $asked );

	// The top row switched off. The switch is not a delete, so the primary button
	// is not dead: the lead is the first row left on, which makes UPCitemdb the
	// database a search starts from and eBay the one behind it. 'primary' asks
	// UPCitemdb alone and 'backup' asks eBay alone, so switching a row off hands
	// the lead down the list rather than emptying it.
	$lead_off = abh_physical_catalog_entries_from_post(
		array(
			'p1' => array( 'provider' => 'upcmdb', 'key' => 'PWUPCMDBKEY0000000000000000000001' ),
			'b1' => array( 'provider' => 'upcitemdb', 'key' => $upc_key, 'enabled' => '1' ),
			'b2' => array(
				'provider' => 'ebay',
				'app_id'   => $ebay_app,
				'cert_id'  => $ebay_cert,
				'enabled'  => '1',
			),
		),
		array()
	);
	update_option( 'abh_physical_catalogs', $lead_off, false );
	$lead_named  = abh_physical_catalog_named_list();
	$lead_button = abh_physical_search_buttons();
	// The row that lost the lead is the top row, and its key is read back here so
	// the page can be told a cleared box is not a deleted row.
	$lead_lost_key = abh_physical_catalog_field( 'upcmdb', 'key', 0 );
	$asked       = array();
	delete_transient( 'abh_ebay_oauth_token' );
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$lead_run = abh_physical_catalog_run( $facts, '', 'primary' );
	remove_filter( 'pre_http_request', $stub, 10 );
	delete_transient( 'abh_ebay_oauth_token' );
	$lead_hits = $hosts( $asked );
	$asked     = array();
	delete_transient( 'abh_ebay_oauth_token' );
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$lead_backup_run = abh_physical_catalog_run( $facts, '', 'backup' );
	remove_filter( 'pre_http_request', $stub, 10 );
	delete_transient( 'abh_ebay_oauth_token' );
	$lead_backup_hits = $hosts( $asked );

	if ( is_array( $snapshot ) && $snapshot ) {
		update_option( 'abh_physical_catalogs', $snapshot, false );
	} else {
		delete_option( 'abh_physical_catalogs' );
	}

	abh_test_physical_json(
		array(
			'flags'         => $flags,
			'primary_ready' => $buttons['primary']['ready'],
			'kept_key'      => $kept_key,
			'primary_key'   => $primary_key,
			'off_key'       => $upc_key,
			'ready_off'     => $ready_off,
			'usable_off'    => function_exists( 'abh_physical_catalog_usable' ) && abh_physical_catalog_usable(
				array(
					'provider' => 'upcitemdb',
					'enabled'  => false,
				)
			),
			'naming'        => $named,
			'backup_ready'  => $buttons['backup']['ready'],
			'backup_help'   => $buttons['backup']['help'],
			'backup_any'    => $any_backup,
			'one_hits'      => $one_hits,
			'one_rows'      => is_array( $one_run['editions'] ) ? count( $one_run['editions'] ) : -1,
			'off_naming'    => $off_named,
			'off_ready'     => $off_button['backup']['ready'],
			'off_help'      => $off_button['backup']['help'],
			'off_any'       => $off_any,
			'off_hits'      => $off_hits,
			'off_rows'      => is_array( $off_run['editions'] ) ? count( $off_run['editions'] ) : -1,
			'off_kept_key'  => $off_key_saved,
			'lead_naming'   => $lead_named,
			'lead_ready'    => $lead_button['primary']['ready'],
			'lead_help'     => $lead_button['primary']['help'],
			'lead_backup_ready' => $lead_button['backup']['ready'],
			'lead_lost_key' => $lead_lost_key,
			'lead_hits'     => $lead_hits,
			'lead_rows'     => is_array( $lead_run['editions'] ) ? count( $lead_run['editions'] ) : -1,
			'lead_backup_hits' => $lead_backup_hits,
			'lead_backup_rows' => is_array( $lead_backup_run['editions'] ) ? count( $lead_backup_run['editions'] ) : -1,
			'restored'      => get_option( 'abh_physical_catalogs', null ) === $snapshot,
		)
	);
	return;
}

/**
 * Reordering the list keeps every saved value with the row it belongs to.
 *
 * The page posts the same rows in a new order with every credential field blank,
 * which is what it sends for a key that is already on file. Each row has to come
 * back holding its own value, not the value of the row it changed places with,
 * and a row posted as a different database must not inherit a field of the same
 * name from the database it used to be: UPCMDB and UPCitemdb both call their key
 * "key", so that mix-up would spend the wrong credential. The database that row
 * used to be is still on the list, carried back with its own saved key and an id
 * of its own, so one row per database is what comes out.
 *
 * The page is read as well: one row per database in the registry and no other
 * row, no database picker on a row, no hidden template to add one, and no line
 * or control for adding or removing. The option is put back before the action
 * answers, so the page right after this one is unchanged.
 */
if ( $action === 'catalog-order' ) {
	$snapshot  = get_option( 'abh_physical_catalogs', null );
	$upcmdb    = 'PWUPCMDBKEY0000000000000000000001';
	$upcitemdb = 'PWUPCITEMDBKEY00000000000000000001';
	$app_id    = 'APPID0000000000000001';
	$cert_id   = 'CERTID00000000000001';
	$saved     = array(
		array(
			'id'       => 'o1',
			'provider' => 'upcmdb',
			'fields'   => array( 'key' => $upcmdb ),
			'enabled'  => true,
		),
		array(
			'id'       => 'o2',
			'provider' => 'upcitemdb',
			'fields'   => array( 'key' => $upcitemdb ),
			'enabled'  => true,
		),
		array(
			'id'       => 'o3',
			'provider' => 'ebay',
			'fields'   => array( 'app_id' => $app_id, 'cert_id' => $cert_id ),
			'enabled'  => true,
		),
	);
	update_option( 'abh_physical_catalogs', $saved, false );

	$before = array();
	foreach ( abh_physical_catalog_entries() as $entry ) {
		$before[] = abh_physical_catalog_entry_name( $entry );
	}

	// eBay moves to the top. Every field ships blank and each row posts its own
	// switch, which is the post the page sends when nothing was touched. Every
	// registry database that is not in the post is carried over as well, so this
	// is also the stale-page case.
	$moved = abh_physical_catalog_entries_from_post(
		array(
			'o3' => array( 'provider' => 'ebay', 'app_id' => '', 'cert_id' => '', 'enabled' => '1' ),
			'o1' => array( 'provider' => 'upcmdb', 'key' => '', 'enabled' => '1' ),
			'o2' => array( 'provider' => 'upcitemdb', 'key' => '', 'enabled' => '1' ),
		),
		$saved
	);
	update_option( 'abh_physical_catalogs', $moved, false );

	$order = array();
	$named = array();
	$keys  = array();
	$flags = array();
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		$order[]              = $entry['id'] . ':' . abh_physical_catalog_entry_name( $entry );
		$named[]              = abh_physical_catalog_slot_label( $index ) . ': ' . abh_physical_catalog_entry_name( $entry );
		$keys[ $entry['id'] ] = implode( '|', $entry['fields'] );
		$flags[]              = abh_physical_catalog_enabled( $entry );
	}

	// The same row posted as a different database, which is how a credential used
	// to be carried across providers: the blank key stays blank, because the
	// saved value belongs to the database that issued it.
	$swapped     = abh_physical_catalog_entries_from_post(
		array( 'o1' => array( 'provider' => 'upcitemdb', 'key' => '' ) ),
		$saved
	);
	$swapped_key = isset( $swapped[0]['fields']['key'] ) ? $swapped[0]['fields']['key'] : 'not read';

	$page_html = abh_physical_catalog_settings_html();

	if ( is_array( $snapshot ) && $snapshot ) {
		update_option( 'abh_physical_catalogs', $snapshot, false );
	} else {
		delete_option( 'abh_physical_catalogs' );
	}

	abh_test_physical_json(
		array(
			'before'         => $before,
			'order'          => $order,
			'named'          => $named,
			'keys'           => $keys,
			'flags'          => $flags,
			'upcmdb_key'     => $upcmdb,
			'upcitemdb_key'  => $upcitemdb,
			'ebay_fields'    => $app_id . '|' . $cert_id,
			'swapped_key'    => $swapped_key,
			'swapped_names'  => array_map( 'abh_physical_catalog_entry_name', $swapped ),
			'swapped_ids'    => array_map(
				function ( $entry ) {
					return $entry['id'];
				},
				$swapped
			),
			'rows'           => substr_count( $page_html, 'data-index="' ),
			'templates'      => substr_count( $page_html, 'abh-catalog-template' ),
			'row_count'      => strpos( $page_html, 'id="abh_catalog_rows" data-count="' . count( abh_physical_catalog_providers() ) . '"' ) !== false,
			// No way to add or remove a row: no picker, no button, no line about
			// the list being full, and no Remove on a row.
			'add_gone'       => strpos( $page_html, 'abh_catalog_add' ) === false
				&& strpos( $page_html, 'abh_catalog_new' ) === false
				&& strpos( $page_html, 'abh-catalog-add' ) === false
				&& strpos( $page_html, 'abh-catalog-limit' ) === false
				&& strpos( $page_html, 'abh-catalog-remove' ) === false,
			'providers'      => array_keys( abh_physical_catalog_providers() ),
			'row_select'     => strpos( $page_html, 'abh-catalog-provider' ) !== false,
			'other_database' => strpos( $page_html, 'Other database' ) !== false,
			'restored'       => get_option( 'abh_physical_catalogs', null ) === $snapshot,
		)
	);
	return;
}

/**
 * The list is one row per database in the registry, and there is no way to add or
 * remove a row.
 *
 * Proves the rows come from the registry rather than from the post: a post with a
 * database the registry does not know and a database it already has reads as one
 * row per provider, first row wins. A list written straight to the option reads
 * the same way, in the order it was saved in, and a provider the option does not
 * mention at all still gets a row — which is how a database added to
 * abh_physical_catalog_providers() lands on the page by itself, switched on.
 * Proves the page offers no add and no remove: no picker, no button, no line
 * about a full list, no Remove on a row, and no hidden template.
 */
if ( $action === 'catalog-list' ) {
	$snapshot = get_option( 'abh_physical_catalogs', null );

	// A post naming a database the registry does not know, then one database
	// posted twice: the unknown row is dropped and the second eBay row is
	// dropped, so a save carries one row per database and only databases that a
	// search could actually ask.
	$posted = abh_physical_catalog_entries_from_post(
		array(
			'p1' => array(
				'provider' => 'upcmdb',
				'key'      => 'PWUPCMDBKEY0000000000000000000001',
				'enabled'  => '1',
			),
			'x1' => array(
				'provider' => 'nosuchdb',
				'key'      => 'NOSUCHKEY0000000000000000000000001',
				'enabled'  => '1',
			),
			'b1' => array(
				'provider' => 'upcitemdb',
				'key'      => 'PWUPCITEMDBKEY00000000000000000001',
				'enabled'  => '1',
			),
			'b2' => array(
				'provider' => 'ebay',
				'app_id'   => 'APPID0000000000000001',
				'cert_id'  => 'CERTID00000000000001',
				'enabled'  => '1',
			),
			'b3' => array(
				'provider' => 'ebay',
				'app_id'   => 'APPID0000000000000002',
				'cert_id'  => 'CERTID00000000000002',
				'enabled'  => '1',
			),
		),
		array()
	);
	update_option( 'abh_physical_catalogs', $posted, false );
	$post_names = array();
	foreach ( abh_physical_catalog_entries() as $entry ) {
		$post_names[] = abh_physical_catalog_entry_name( $entry );
	}
	// Read while the option still holds what the post saved.
	$post_app   = abh_physical_catalog_field( 'ebay', 'app_id', 0 );
	$full_page  = abh_physical_catalog_settings_html();

	// The same rows written straight to the option, with eBay first so the order
	// they are kept in is visible, and eBay twice so the second row of a database
	// shows up as dropped rather than asked.
	update_option(
		'abh_physical_catalogs',
		array(
			array(
				'id'       => 'cap1',
				'provider' => 'ebay',
				'fields'   => array( 'app_id' => 'APPID0000000000000001', 'cert_id' => 'CERTID00000000000001' ),
				'enabled'  => true,
			),
			array(
				'id'       => 'cap2',
				'provider' => 'upcmdb',
				'fields'   => array( 'key' => 'PWUPCMDBKEY0000000000000000000001' ),
				'enabled'  => true,
			),
			array(
				'id'       => 'cap3',
				'provider' => 'upcitemdb',
				'fields'   => array( 'key' => 'PWUPCITEMDBKEY00000000000000000001' ),
				'enabled'  => true,
			),
			array(
				'id'       => 'cap4',
				'provider' => 'ebay',
				'fields'   => array( 'app_id' => 'APPID0000000000000002', 'cert_id' => 'CERTID00000000000002' ),
				'enabled'  => true,
			),
		),
		false
	);
	$read_names = array();
	$read_app   = '';
	foreach ( abh_physical_catalog_entries() as $entry ) {
		$read_names[] = abh_physical_catalog_entry_name( $entry );
		if ( $entry['provider'] === 'ebay' ) {
			$read_app = isset( $entry['fields']['app_id'] ) ? (string) $entry['fields']['app_id'] : '';
		}
	}
	$read_count = count( abh_physical_catalog_named_list() );

	// Two rows saved. The third database is in the registry and not in the
	// option, so it comes back with a row of its own, switched on and blank.
	update_option(
		'abh_physical_catalogs',
		array(
			array(
				'id'       => 'cap1',
				'provider' => 'upcmdb',
				'fields'   => array( 'key' => 'PWUPCMDBKEY0000000000000000000001' ),
				'enabled'  => true,
			),
			array(
				'id'       => 'cap2',
				'provider' => 'ebay',
				'fields'   => array( 'app_id' => 'APPID0000000000000001', 'cert_id' => 'CERTID00000000000001' ),
				'enabled'  => true,
			),
		),
		false
	);
	$room       = abh_physical_catalog_entries();
	$room_names = array();
	$room_added = isset( $room[2] ) ? $room[2] : array();
	foreach ( $room as $entry ) {
		$room_names[] = abh_physical_catalog_entry_name( $entry );
	}
	$room_page = abh_physical_catalog_settings_html();

	if ( is_array( $snapshot ) && $snapshot ) {
		update_option( 'abh_physical_catalogs', $snapshot, false );
	} else {
		delete_option( 'abh_physical_catalogs' );
	}

	// Every row carries the slot it sits in, which the container that holds them
	// does not, so this counts the rows on the page, switched off or not.
	$row_pattern = 'data-index="';
	$add_gone    = function ( $page ) {
		return strpos( $page, 'abh_catalog_add' ) === false
			&& strpos( $page, 'abh_catalog_new' ) === false
			&& strpos( $page, 'abh-catalog-add' ) === false
			&& strpos( $page, 'abh-catalog-limit' ) === false
			&& strpos( $page, 'abh-catalog-remove' ) === false
			&& strpos( $page, 'abh-catalog-template' ) === false;
	};

	abh_test_physical_json(
		array(
			'max'            => abh_physical_catalog_max_rows(),
			'post_names'     => $post_names,
			'post_count'     => count( $posted ),
			'post_app'       => $post_app,
			'read_names'     => $read_names,
			'read_count'     => $read_count,
			'read_app'       => $read_app,
			'rows_shown'     => substr_count( $full_page, $row_pattern ),
			'row_count_attr' => strpos( $full_page, 'id="abh_catalog_rows" data-count="' . abh_physical_catalog_max_rows() . '"' ) !== false,
			'add_gone'       => $add_gone( $full_page ),
			'room_names'     => $room_names,
			'room_added_id'  => isset( $room_added['id'] ) ? (string) $room_added['id'] : '',
			'room_added_on'  => isset( $room_added['enabled'] ) && abh_physical_catalog_enabled( $room_added ),
			'room_added_blank' => ! isset( $room_added['fields']['key'] ) || trim( (string) $room_added['fields']['key'] ) === '',
			'room_rows'      => substr_count( $room_page, $row_pattern ),
			'room_add_gone'  => $add_gone( $room_page ),
			'restored'       => get_option( 'abh_physical_catalogs', null ) === $snapshot,
		)
	);
	return;
}

/**
 * Proves the catalog-creation seed never asks UPCitemdb, and that the on-demand
 * leg Search Physical Media uses still does. Both provider hosts are stubbed so
 * nothing leaves the box and no quota is spent: UPCMDB answers with an empty
 * but successful payload, which is the one case that used to send the seed on
 * to UPCitemdb (abh_upcitemdb_should_append() is true whenever fewer than three
 * rows came back), while api.upcitemdb.com is counted.
 */
if ( $action === 'upcitemdb-guard' ) {
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_abh\\_upcitemdb\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_abh\\_upcitemdb\\_%'"
	);
	$facts = array(
		'title' => 'ABH Playwright Physical Guard',
		'year'  => 1999,
	);
	$calls = array(
		'upcmdb'    => 0,
		'upcitemdb' => 0,
	);
	$stub  = function ( $preempt, $args, $url ) use ( &$calls ) {
		$url = (string) $url;
		if ( false !== strpos( $url, 'api.upcitemdb.com' ) ) {
			$calls['upcitemdb']++;
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'code' => 'OK', 'total' => 0, 'items' => array() ) ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		if ( false !== strpos( $url, 'upcmdb' ) ) {
			$calls['upcmdb']++;
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'results' => array() ) ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		return $preempt;
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	// The creation seed. It runs UPCMDB and must stop there.
	$create        = array();
	$create_movie  = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Physical Guard',
		)
	);
	if ( $create_movie > 0 && function_exists( 'abh_physical_refill_upcmdb' ) ) {
		update_post_meta( $create_movie, 'cf_imdb_id', 'tt0000001' );
		$create = abh_physical_refill_upcmdb( $create_movie );
	}
	$create_calls  = $calls['upcitemdb'];
	$create_upcmdb = $calls['upcmdb'];
	if ( $create_movie > 0 ) {
		wp_delete_post( $create_movie, true );
	}

	// The on-demand leg: what Search Physical Media reaches.
	$kept = function_exists( 'abh_upcitemdb_append_editions' )
		? abh_upcitemdb_append_editions(
			array(
				array(
					'format' => 'dvd',
					'label'  => 'ABH Playwright Physical',
				),
			),
			$facts,
			''
		)
		: array();
	$on_calls = $calls['upcitemdb'] - $create_calls;

	remove_filter( 'pre_http_request', $stub, 10 );

	abh_test_physical_json(
		array(
			'ready'           => function_exists( 'abh_upcitemdb_ready' ) && abh_upcitemdb_ready(),
			'create_upcmdb'   => $create_upcmdb,
			'create_calls'    => $create_calls,
			'create_rows'     => is_array( $create ) ? count( $create ) : -1,
			'on_demand_calls' => $on_calls,
			'kept_count'      => is_array( $kept ) ? count( $kept ) : -1,
			'kept_row'        => is_array( $kept ) && ! empty( $kept[0]['label'] ) && 'ABH Playwright Physical' === $kept[0]['label'],
		)
	);
	return;
}

/**
 * A film still in theatres has no disc editions, so a search answers empty
 * without asking anyone: an exact title like "Resident Evil" only turns up an
 * earlier film that shares it, which is how the 2002 discs landed on the 2026
 * release. The stub answers every title search with the 2002 film's discs, so an
 * empty answer can only mean the search never ran, and asked=false proves the
 * skip rather than a dropped row.
 *
 * Off the theatrical window the search does run, and every record is checked
 * against the film: one that names another film, by imdbID or by its own altYear
 * (year is the edition's, altYear the film's), is dropped, while the film's own
 * records are kept.
 */
if ( $action === 'film-identity' ) {
	$snapshot = get_option( 'abh_physical_catalogs', null );
	update_option(
		'abh_physical_catalogs',
		abh_physical_catalog_entries_from_post(
			array(
				'p1' => array(
					'provider' => 'upcmdb',
					'key'      => 'PWUPCMDBKEY0000000000000000000001',
					'enabled'  => '1',
				),
			),
			array()
		),
		false
	);

	$reply = function ( $payload ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $payload ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	// The 2002 film the same title keeps answering with: two discs, named by its
	// own imdb id and its own year.
	$earlier = array(
		array( 'format' => 'BLURAY', 'publisher' => 'Sony Pictures', 'upc' => '043396212275', 'title' => 'Resident Evil', 'imdbID' => 'tt0120804', 'altYear' => '2002' ),
		array( 'format' => 'DVD', 'publisher' => 'Sony Pictures', 'upc' => '043396015340', 'title' => 'Resident Evil', 'imdbID' => 'tt0120804', 'altYear' => '2002' ),
	);
	$urls  = array();
	$stub  = function ( $preempt, $args, $url ) use ( &$urls, $reply, $earlier ) {
		unset( $args );
		if ( false === strpos( (string) $url, 'upcmdb' ) ) {
			return $preempt;
		}
		$urls[] = (string) $url;
		if ( false !== strpos( (string) $url, 'lookup/imdb' ) ) {
			return $reply( array( 'results' => array() ) );
		}
		return $reply( array( 'results' => $earlier ) );
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	// Still in theatres: the search answers empty and asks no catalog at all.
	$urls     = array();
	$theatres = abh_claude_request_physical(
		array(
			'title'          => 'Resident Evil',
			'original_title' => 'Resident Evil',
			'year'           => '2026',
			'release_date'   => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ),
			'imdb'           => 'tt35538033',
		),
		array(),
		'',
		'all'
	);
	$theatres_asked = $urls !== array();

	// Off the window, with an IMDb id that is not the earlier film's: the earlier
	// discs are asked for but dropped.
	$urls       = array();
	$wrong_imdb = abh_upcmdb_search_editions( array( 'title' => 'Resident Evil', 'year' => '2026', 'imdb' => 'tt35538033' ), '' );

	// Off the window, no IMDb id: altYear alone names the earlier film, so it is
	// dropped too.
	$urls       = array();
	$wrong_year = abh_upcmdb_search_editions( array( 'title' => 'Resident Evil', 'year' => '2026', 'imdb' => '' ), '' );

	// The film's own records are kept.
	$urls = array();
	$own  = abh_upcmdb_search_editions( array( 'title' => 'Resident Evil', 'year' => '2002', 'imdb' => 'tt0120804' ), '' );

	remove_filter( 'pre_http_request', $stub, 10 );

	// The disc window is shorter than the absence window on purpose: a film 75
	// days out is asked (a disc can exist by then), but an empty answer is still
	// the expected one, so it is not queued as a film missing discs. A film well
	// past both is asked and its empty answer is a real miss.
	$day     = gmdate( 'Y-m-d', time() - 75 * DAY_IN_SECONDS );
	$boundary_facts = array( 'title' => 'ABH Playwright Theatrical Boundary', 'year' => substr( $day, 0, 4 ), 'release_date' => $day );
	$old_facts      = array( 'title' => 'ABH Playwright Old Enough', 'year' => '2000', 'release_date' => gmdate( 'Y-m-d', time() - 400 * DAY_IN_SECONDS ) );
	$boundary       = array(
		'asked'   => ! abh_physical_film_in_theatres( $boundary_facts ),
		'missed'  => abh_physical_film_absence_expected( $boundary_facts ),
		'queued'  => false,
	);
	$old = array(
		'asked'  => ! abh_physical_film_in_theatres( $old_facts ),
		'missed' => abh_physical_film_absence_expected( $old_facts ),
	);
	$prev_queue = abh_physical_empty_queue_get();
	$boundary_id = wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'post_title'  => $boundary_facts['title'],
		)
	);
	$boundary_id = is_wp_error( $boundary_id ) ? 0 : (int) $boundary_id;
	if ( $boundary_id > 0 ) {
		update_post_meta( $boundary_id, 'cf_release_date', $boundary_facts['release_date'] );
		update_post_meta( $boundary_id, 'cf_release_year', $boundary_facts['year'] );
		// True only if the queue guard let a film this new through.
		$boundary['queued'] = abh_physical_empty_queue_add( $boundary_id );
		wp_delete_post( $boundary_id, true );
	}
	abh_physical_empty_queue_save( $prev_queue );

	if ( is_array( $snapshot ) && $snapshot ) {
		update_option( 'abh_physical_catalogs', $snapshot, false );
	} else {
		delete_option( 'abh_physical_catalogs' );
	}

	abh_test_physical_json(
		array(
			'ready'            => function_exists( 'abh_upcmdb_ready' ) && abh_upcmdb_ready(),
			'theatres_count'   => is_array( $theatres ) ? count( $theatres ) : -1,
			'theatres_asked'   => $theatres_asked,
			'wrong_imdb_count' => is_array( $wrong_imdb ) ? count( $wrong_imdb ) : -1,
			'wrong_year_count' => is_array( $wrong_year ) ? count( $wrong_year ) : -1,
			'own_count'        => is_array( $own ) ? count( $own ) : -1,
			'boundary_asked'   => $boundary['asked'],
			'boundary_missed'  => $boundary['missed'],
			'boundary_queued'  => $boundary['queued'],
			'old_asked'        => $old['asked'],
			'old_missed'       => $old['missed'],
		)
	);
	return;
}

/**
 * TMDB's physical row (release_dates type 5) is read, and it is the disc date
 * the window rules run on; the type 4 row beside it is the digital street date.
 *
 * Nothing here calls TMDB or a catalog: abh_tmdb_physical_release(),
 * abh_tmdb_digital_release() and abh_movie_meta_from_tmdb() take the payload,
 * so the shape under test is the documented response with the types the live
 * probe found (2, 3, 4 and 5). The
 * predicate legs are facts arrays, which is what the search paths pass around,
 * plus one legs pair through a real movie post so a stored cf_physical_release
 * is proven to reach them.
 *
 * Dates are relative to today, so a future street date stays future.
 */
if ( $action === 'disc-dates' ) {
	if ( ! function_exists( 'abh_tmdb_physical_release' ) || ! function_exists( 'abh_movie_meta_from_tmdb' ) ) {
		abh_test_physical_json( array( 'error' => 'TMDB readers are missing.' ) );
		return;
	}
	$payload = array(
		'id'           => 1234,
		'release_date' => '2026-08-28',
		'title'        => 'ABH Playwright Disc Dates',
		'release_dates' => array(
			'results' => array(
				array(
					'iso_3166_1'     => 'GB',
					'release_dates'  => array(
						// Not US, so not read even though it is the earliest.
						array( 'type' => 5, 'release_date' => '2020-01-01T00:00:00.000Z' ),
					),
				),
				array(
					'iso_3166_1'     => 'US',
					'release_dates'  => array(
						array( 'type' => 3, 'release_date' => '2026-08-28T00:00:00.000Z' ),
						array( 'type' => 4, 'release_date' => '2026-09-29T00:00:00.000Z' ),
						// A later digital listing of the same film: the
						// digital street date is the earlier one.
						array( 'type' => 4, 'release_date' => '2027-06-01T00:00:00.000Z' ),
						array( 'type' => 5, 'release_date' => '2027-03-15T00:00:00.000Z' ),
						// A later edition of the same film: the disc's own street
						// date is the earlier one, not the re-release.
						array( 'type' => 5, 'release_date' => '2026-12-01T00:00:00.000Z' ),
					),
				),
			),
		),
	);
	$meta    = abh_movie_meta_from_tmdb( $payload );
	$digital = array(
		'release_dates' => array(
			'results' => array(
				array(
					'iso_3166_1'    => 'US',
					'release_dates' => array(
						array( 'type' => 3, 'release_date' => '2026-08-28T00:00:00.000Z' ),
						array( 'type' => 4, 'release_date' => '2026-09-29T00:00:00.000Z' ),
					),
				),
			),
		),
	);

	// A disc date with no type 4 row anywhere: there is no digital date to read.
	$disc_only = array(
		'release_dates' => array(
			'results' => array(
				array(
					'iso_3166_1'    => 'US',
					'release_dates' => array(
						array( 'type' => 5, 'release_date' => '2027-03-15T00:00:00.000Z' ),
					),
				),
			),
		),
	);
	// A digital row that is not US: not read, even though it is the earliest.
	$gb_digital = array(
		'release_dates' => array(
			'results' => array(
				array(
					'iso_3166_1'    => 'GB',
					'release_dates' => array(
						array( 'type' => 4, 'release_date' => '2020-01-01T00:00:00.000Z' ),
					),
				),
			),
		),
	);

	$ahead  = gmdate( 'Y-m-d', time() + 20 * DAY_IN_SECONDS );
	$passed = gmdate( 'Y-m-d', time() - 10 * DAY_IN_SECONDS );
	$recent = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
	$old    = gmdate( 'Y-m-d', time() - 400 * DAY_IN_SECONDS );

	// A disc date ahead of the film, with no release date to fall back on: the
	// date alone has to hold the search closed and keep the miss unreported.
	$announced = array( 'title' => 'ABH Playwright Announced Disc', 'year' => '2026', 'physical' => $ahead );
	// A disc that has already shipped on a film long past both windows: it is
	// asked, and an empty answer is a real gap.
	$shipped = array( 'title' => 'ABH Playwright Shipped Disc', 'year' => '2025', 'release_date' => $old, 'physical' => $passed );
	// The same old film whose first disc is still ahead of it: not asked, and not
	// reported missing until the street date is the past.
	$waiting = array( 'title' => 'ABH Playwright Waiting Disc', 'year' => '2025', 'release_date' => $old, 'physical' => $ahead );
	// A street date that has passed on a film inside the disc window does not
	// open the window on its own: the age rule still decides when to ask.
	$street = array( 'title' => 'ABH Playwright Street Date', 'year' => '2026', 'release_date' => $recent, 'physical' => $passed );
	// Anything that is not a date is ignored rather than trusted.
	$junk = array( 'title' => 'ABH Playwright Junk Disc Date', 'year' => '2025', 'release_date' => $old, 'physical' => 'TBA' );

	$posted_id = wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'post_title'  => 'ABH Playwright Stored Disc Date',
		)
	);
	$posted_id = is_wp_error( $posted_id ) ? 0 : (int) $posted_id;
	$posted    = array( 'asked' => false, 'missed' => false );
	if ( $posted_id > 0 ) {
		update_post_meta( $posted_id, 'cf_release_year', '2026' );
		update_post_meta( $posted_id, 'cf_release_date', gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ) );
		update_post_meta( $posted_id, 'cf_physical_release', $ahead );
		$posted = array(
			'asked'  => ! abh_physical_movie_in_theatres( $posted_id ),
			'missed' => abh_physical_movie_absence_expected( $posted_id ),
		);
		wp_delete_post( $posted_id, true );
	}

	abh_test_physical_json(
		array(
			// US only, earliest first, and never a theatrical or digital row.
			'tmdb_physical'       => abh_tmdb_physical_release( $payload ),
			'tmdb_physical_none'  => abh_tmdb_physical_release( $digital ),
			'meta_physical'       => isset( $meta['cf_physical_release'] ) ? (string) $meta['cf_physical_release'] : 'missing',
			// Digital is the buy/rent street date, read the same way: US only,
			// earliest first, and never a disc or theatrical row.
			'tmdb_digital'        => abh_tmdb_digital_release( $payload ),
			'tmdb_digital_gb'     => abh_tmdb_digital_release( $gb_digital ),
			'tmdb_digital_none'   => abh_tmdb_digital_release( $disc_only ),
			'meta_digital'        => isset( $meta['cf_digital_release'] ) ? (string) $meta['cf_digital_release'] : 'missing',
			// Announced: not asked, not reported missing.
			'announced_asked'     => ! abh_physical_film_in_theatres( $announced ),
			'announced_missed'    => abh_physical_film_absence_expected( $announced ),
			// A disc already on shelves: asked, and a miss is a real gap.
			'shipped_asked'       => ! abh_physical_film_in_theatres( $shipped ),
			'shipped_missed'      => abh_physical_film_absence_expected( $shipped ),
			// The same film waiting on a first disc: held closed until it ships.
			'waiting_asked'       => ! abh_physical_film_in_theatres( $waiting ),
			'waiting_missed'      => abh_physical_film_absence_expected( $waiting ),
			// A passed street date on a film inside the window leaves the window
			// in charge.
			'street_asked'        => ! abh_physical_film_in_theatres( $street ),
			'street_missed'       => abh_physical_film_absence_expected( $street ),
			// A date that does not parse decides nothing, so the age rule does.
			'junk_asked'          => ! abh_physical_film_in_theatres( $junk ),
			// Stored meta reaches the predicates the search paths call.
			'posted_asked'        => $posted['asked'],
			'posted_missed'       => $posted['missed'],
			'posted_had_post'     => $posted_id > 0,
		)
	);
	return;
}

/**
 * A new catalog entry whose seed leaves two or fewer disc editions is queued,
 * mailed once, and dismissible.
 *
 * abh_physical_seed_new_movie() is the only production caller of
 * abh_physical_refill_upcmdb(), so driving it is driving catalog creation.
 * UPCMDB is stubbed and counted; nothing leaves the box. The rows are shaped to
 * survive abh_upcmdb_search_editions()' per-format cap (two per format, bar
 * VHS/Betamax/LaserDisc), which makes the three-row leg a real negative rather
 * than an argument count. three_calls proves UPCMDB was reached, so "no alert
 * at three rows" cannot pass because the seed quietly did nothing.
 */
if ( $action === 'thin-alert' ) {
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_abh\\_upcmdb\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_abh\\_upcmdb\\_%'"
	);
	abh_physical_thin_alert_clear();

	$mails  = array();
	$record = function ( $args ) use ( &$mails ) {
		$mails[] = array(
			'to'      => isset( $args['to'] ) ? $args['to'] : '',
			'subject' => isset( $args['subject'] ) ? $args['subject'] : '',
			'body'    => isset( $args['message'] ) ? $args['message'] : '',
		);
		return $args;
	};
	add_filter( 'wp_mail', $record, 5 );

	$row = function ( $format, $upc, $label ) {
		return array(
			'format'    => $format,
			'publisher' => $label,
			'upc'       => $upc,
			'title'     => 'ABH Playwright Thin',
		);
	};
	$rows_for = function ( $n ) use ( $row ) {
		$rows = array();
		if ( $n >= 1 ) {
			$rows[] = $row( 'DVD', '012345678905', 'ABH Thin One' );
		}
		if ( $n >= 2 ) {
			$rows[] = $row( 'DVD', '012345678912', 'ABH Thin Two' );
		}
		if ( $n >= 3 ) {
			$rows[] = $row( 'Blu-ray', '012345678929', 'ABH Thin Three' );
		}
		if ( $n >= 4 ) {
			$rows[] = $row( 'Blu-ray', '012345678936', 'ABH Thin Four' );
		}
		return $rows;
	};

	$payload = $rows_for( 3 );
	$calls   = 0;
	$stub    = function ( $preempt, $args, $url ) use ( &$payload, &$calls ) {
		if ( false !== strpos( (string) $url, 'upcmdb' ) ) {
			$calls++;
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'results' => $payload ) ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		return $preempt;
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	// Create one film through the real creation seed, resetting the mail log.
	$seed = function ( $title, $imdb, $rows ) use ( &$payload, &$mails ) {
		$payload = $rows;
		$mails   = array();
		$id      = (int) wp_insert_post(
			array(
				'post_type'   => 'movie',
				'post_status' => 'draft',
				'post_title'  => $title,
			)
		);
		if ( $id < 1 ) {
			return 0;
		}
		update_post_meta( $id, 'cf_imdb_id', $imdb );
		abh_physical_seed_new_movie( $id );
		return $id;
	};

	// Three rows is not thin.
	$calls     = 0;
	$three     = $seed( 'ABH Playwright Thin Three', 'tt0000103', $rows_for( 3 ) );
	$q3        = abh_physical_thin_queue_get();
	$m3        = count( $mails );
	$c3        = $calls;

	// Two rows is the boundary: still thin.
	$two       = $seed( 'ABH Playwright Thin Two', 'tt0000102', $rows_for( 2 ) );
	$q2        = abh_physical_thin_queue_get();
	$m2        = count( $mails );
	$two_count = isset( $q2[ $two ] ) ? (int) $q2[ $two ] : -1;

	// No rows at all: thin, and the count reads as none.
	$zero       = $seed( 'ABH Playwright Thin Zero', 'tt0000100', array() );
	$q0         = abh_physical_thin_queue_get();
	$m0         = $mails;
	$zero_count = isset( $q0[ $zero ] ) ? (int) $q0[ $zero ] : -1;

	// Re-raising the same film must not queue or mail twice.
	$mails  = array();
	$again  = abh_physical_thin_alert_raise( $zero, 0 );
	$dedupe = count( $mails );
	$queued = abh_physical_thin_queue_get();

	// Dismissal drops one film and leaves the other.
	abh_physical_thin_queue_remove( $zero );
	$after_remove = abh_physical_thin_queue_get();

	// A deleted film is pruned out of the queue.
	if ( $two > 0 ) {
		if ( function_exists( 'abh_edition_list' ) ) {
			foreach ( abh_edition_list( $two ) as $edition ) {
				wp_delete_post( (int) $edition->ID, true );
			}
		}
		wp_delete_post( $two, true );
	}
	$after_prune = abh_physical_thin_queue_prune();

	abh_physical_thin_alert_clear();
	$after_clear = abh_physical_thin_queue_get();

	remove_filter( 'pre_http_request', $stub, 10 );
	remove_filter( 'wp_mail', $record, 5 );

	foreach ( array( $three, $zero ) as $id ) {
		if ( $id > 0 && function_exists( 'abh_edition_list' ) ) {
			foreach ( abh_edition_list( $id ) as $edition ) {
				wp_delete_post( (int) $edition->ID, true );
			}
		}
		if ( $id > 0 ) {
			wp_delete_post( $id, true );
		}
	}

	$first = isset( $m0[0] ) ? $m0[0] : array();
	abh_test_physical_json(
		array(
			'three_calls'   => $c3,
			'three_queued'  => isset( $q3[ $three ] ),
			'three_mails'   => $m3,
			'two_count'     => $two_count,
			'two_mails'     => $m2,
			'zero_count'    => $zero_count,
			'zero_mails'    => count( $m0 ),
			'zero_to'       => isset( $first['to'] ) ? $first['to'] : '',
			'admin_email'   => (string) get_option( 'admin_email' ),
			'zero_subject'  => isset( $first['subject'] ) && false !== strpos( (string) $first['subject'], 'few disc editions' ),
			'zero_body'     => isset( $first['body'] ) && false !== strpos( (string) $first['body'], 'no disc editions' ),
			'label_zero'    => abh_physical_thin_count_label( 0 ),
			'label_one'     => abh_physical_thin_count_label( 1 ),
			'label_two'     => abh_physical_thin_count_label( 2 ),
			'label_three'   => abh_physical_thin_count_label( 3 ),
			'dedupe_queued' => ! empty( $again['queued'] ),
			'dedupe_mailed' => ! empty( $again['mailed'] ),
			'dedupe_mails'  => $dedupe,
			'dedupe_count'  => count( $queued ),
			'removed'       => ! isset( $after_remove[ $zero ] ),
			'others_kept'   => isset( $after_remove[ $two ] ),
			'pruned'        => ! isset( $after_prune[ $two ] ),
			'cleared'       => $after_clear === array(),
		)
	);
	return;
}

/**
 * The daily fallback for films the databases answered with two or fewer disc
 * editions: who is asked, what gets filed, who leaves the notice, who is told.
 *
 * The search is the combined one, so the databases are answered empty here and
 * the provider is answered through `pre_http_request`: no key is spent, and the
 * request that was built can be read back — the host, the key, the model, the
 * search budget — which is what proves there is no Claude call in this path
 * when the disc search is set to DeepSeek. The catalogs are pinned to one
 * database for the run, so the same calls are made on any site, and the switch,
 * the provider, the key slot, the catalogs, the queues, the meter, and the
 * fixture films are all put back as found.
 */
if ( $action === 'thin-fallback' ) {
	$names = array(
		'abh_claude_physical_search',
		'abh_physical_provider',
		'abh_deepseek_api_key',
		'abh_physical_thin_queue',
		'abh_physical_empty_queue',
		'abh_physical_thin_fallback_last',
		'abh_claude_usage',
		'abh_physical_catalogs',
	);
	$was = array();
	foreach ( $names as $name ) {
		$was[ $name ] = get_option( $name, null );
	}
	update_option(
		'abh_physical_catalogs',
		array(
			array(
				'id'       => 'fallback1',
				'provider' => 'upcmdb',
				'fields'   => array( 'key' => 'PWUPCMDBKEY0000000000000000000001' ),
				'enabled'  => true,
			),
		),
		false
	);
	// A cached empty answer would answer UPCitemdb without asking it, so the
	// call counts below would depend on what earlier runs cached. Clear them and
	// every request this run makes is this run's own.
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_abh\\_upcitemdb\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_abh\\_upcitemdb\\_%'"
	);

	$mails  = array();
	$record = function ( $args ) use ( &$mails ) {
		$mails[] = array(
			'to'      => isset( $args['to'] ) ? $args['to'] : '',
			'subject' => isset( $args['subject'] ) ? $args['subject'] : '',
			'body'    => isset( $args['message'] ) ? $args['message'] : '',
		);
		return $args;
	};
	add_filter( 'wp_mail', $record, 5 );

	// The canned answer: rows for a film that should fill up, and nothing at all
	// for the one that should stay thin. A run asks the catalog first, so the
	// catalog's own hosts are answered empty here and only the provider's calls
	// take a canned answer; $asked counts those, not every request.
	$sent   = array();
	$answer = array();
	$asked  = 0;
	$reply  = function ( $body ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub = function ( $preempt, $args, $url ) use ( &$sent, &$answer, &$asked, $reply ) {
		$url    = (string) $url;
		$sent[] = array( 'url' => $url, 'args' => $args );
		if ( false !== strpos( $url, 'upcmdb' ) ) {
			return $reply( wp_json_encode( array( 'results' => array() ) ) );
		}
		if ( false !== strpos( $url, 'upcitemdb' ) ) {
			return $reply( wp_json_encode( array( 'code' => 'OK', 'total' => 0, 'items' => array() ) ) );
		}
		$call   = $asked++;
		$canned = isset( $answer[ $call ] ) ? $answer[ $call ] : array();
		$rows   = array();
		foreach ( $canned as $row ) {
			$rows[] = array(
				'format' => $row[0],
				'label'  => $row[1],
				'upc'    => $row[2],
				'title'  => 'ABH Playwright Fallback',
			);
		}
		return $reply(
			wp_json_encode(
				array(
					'stop_reason' => 'end_turn',
					'content'     => array(
						array(
							'type' => 'text',
							'text' => wp_json_encode( array( 'editions' => $rows ) ),
						),
					),
					'usage'       => array(
						'input_tokens'    => 900,
						'output_tokens'   => 120,
						'server_tool_use' => array( 'web_search_requests' => 2 ),
					),
				)
			)
		);
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	$make = function ( $title, $rows ) {
		$id = (int) wp_insert_post(
			array(
				'post_type'   => 'movie',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		if ( $id < 1 ) {
			return 0;
		}
		update_post_meta( $id, 'cf_imdb_id', 'tt' . $id );
		update_post_meta( $id, 'cf_release_date', '1998-05-01' );
		if ( $rows > 0 ) {
			$seeded = array();
			for ( $i = 1; $i <= $rows; $i++ ) {
				$seeded[] = array(
					'format' => 'DVD',
					'label'  => 'ABH Seeded ' . $i,
					'upc'    => '0999999990' . $i,
					'title'  => $title,
				);
			}
			abh_physical_save_catalog_editions( $id, $seeded );
		}
		return $id;
	};

	$thin  = $make( 'ABH Playwright Fallback Thin', 1 );
	$empty = $make( 'ABH Playwright Fallback Empty', 0 );
	$full  = $make( 'ABH Playwright Fallback Full', 3 );
	$stage = $make( 'ABH Playwright Fallback Window', 2 );

	// The queues the notices fill: one row is thin, no row is empty, and a film
	// still inside the disc window is not a gap at all.
	update_post_meta( $stage, 'cf_release_date', gmdate( 'Y-m-d' ) );
	abh_physical_thin_queue_save( array( $thin => 1, $full => 3, $stage => 2 ) );
	abh_physical_empty_queue_save( array( $empty ) );

	$fixture = array(
		'thin_rows' => count( abh_edition_rows_for_movie( $thin ) ),
		'full_rows' => count( abh_edition_rows_for_movie( $full ) ),
	);

	// What the pass spends is counted by provider call, not by request: the
	// combined search asks a catalog first, and the barcode checks ask one after.
	$provider_calls = function () use ( &$sent ) {
		$n = 0;
		foreach ( $sent as $call ) {
			if ( false !== strpos( (string) $call['url'], 'deepseek' ) ) {
				$n++;
			}
		}
		return $n;
	};

	// Off, the pass spends nothing and leaves the queues as they were.
	update_option( 'abh_claude_physical_search', '0', false );
	update_option( 'abh_physical_provider', 'deepseek', false );
	$sent      = array();
	$asked     = 0;
	$mails     = array();
	$off       = abh_physical_thin_fallback_pass( 12 );
	$off_asked = $provider_calls();
	$off_queue = abh_physical_thin_queue_get();
	$off_mails = count( $mails );
	$off_error = isset( $off['error'] ) ? (string) $off['error'] : '';

	// On, the films with one or two rows are asked about. The full one and the
	// one still inside the window are not.
	update_option( 'abh_claude_physical_search', '1', false );
	if ( trim( (string) get_option( 'abh_deepseek_api_key', '' ) ) === '' ) {
		update_option( 'abh_deepseek_api_key', 'sk-abhplaydeepseek', false );
	}
	$key    = (string) get_option( 'abh_deepseek_api_key', '' );
	$sent   = array();
	$asked  = 0;
	$mails  = array();
	// The first film asked gets three rows and fills up; the second gets nothing
	// and stays thin, which is the case the admin is mailed about.
	$answer = array(
		array(
			array( 'Blu-ray', 'Criterion', '099999999990' ),
			array( 'Blu-ray', 'Arrow', '099999999991' ),
			array( 'DVD', 'Shout Factory', '099999999992' ),
		),
		array(),
	);
	$on      = abh_physical_thin_fallback_pass( 12 );
	$on_body = array();
	$on_url  = '';
	$on_key  = '';
	$on_home = false;
	$on_queue = abh_physical_thin_queue_get();
	$meter    = abh_claude_usage_store();
	// The catalog half, the barcode checks and the provider are counted apart:
	// the combined search asks the database about the film first, the provider
	// once about what it left, and then a database about each barcode the
	// provider named.
	$on_requests = 0;
	$on_catalog  = 0;
	$on_upcmdb   = 0;
	foreach ( $sent as $call ) {
		$url = (string) $call['url'];
		if ( false !== strpos( $url, 'upcmdb' ) ) {
			$on_upcmdb++;
			continue;
		}
		if ( false !== strpos( $url, 'upcitemdb' ) ) {
			$on_catalog++;
			continue;
		}
		if ( false !== strpos( $url, 'deepseek' ) ) {
			$on_requests++;
			$on_url  = $url;
			$on_key  = isset( $call['args']['headers']['x-api-key'] ) ? (string) $call['args']['headers']['x-api-key'] : '';
			$on_home = isset( $call['args']['headers']['anthropic-workspace-id'] );
			$on_body = json_decode( (string) $call['args']['body'], true );
		}
	}
	$on_body     = is_array( $on_body ) ? $on_body : array();
	$on_mails    = count( $mails );
	$first_mail  = $mails ? $mails[0] : array();

	// The film that stayed thin is asked again, and mailed about once only.
	$sent         = array();
	$asked        = 0;
	$answer       = array( array() );
	$second       = abh_physical_thin_fallback_pass( 12 );
	$second_asked = $provider_calls();
	$mail_again   = count( $mails ) - $on_mails;

	// A dry run lists the queue and spends nothing.
	$sent      = array();
	$asked     = 0;
	$answer    = array( array( array( 'Blu-ray', 'Criterion', '099999999993' ) ) );
	$dry       = abh_physical_thin_fallback_pass( 12, true );
	$dry_asked = $provider_calls();
	$dry_kept  = count( abh_physical_thin_queue_get() );

	// One film by id, which is what the notice's button and --id=<n> run.
	$one_line   = $make( 'ABH Playwright Fallback One', 0 );
	$sent       = array();
	$asked      = 0;
	$answer     = array( array() );
	$only       = abh_physical_thin_fallback_pass( 12, false, $one_line );
	$only_asked = $provider_calls();
	$only_films = isset( $only['films'] ) ? count( $only['films'] ) : 0;

	remove_filter( 'pre_http_request', $stub, 10 );
	remove_filter( 'wp_mail', $record, 5 );

	$filled_rows = count( abh_edition_rows_for_movie( $thin ) );
	$out         = array(
		'fixture_thin_rows'    => $fixture['thin_rows'],
		'fixture_full_rows'    => $fixture['full_rows'],
		'off_asked'            => $off_asked,
		'off_error'            => $off_error,
		'off_kept'             => count( $off_queue ),
		'off_mails'            => $off_mails,
		'on_asked'             => isset( $on['asked'] ) ? (int) $on['asked'] : -1,
		'on_films'             => isset( $on['films'] ) ? count( $on['films'] ) : -1,
		'on_requests'          => $on_requests,
		'on_catalog_asks'      => $on_catalog,
		'on_upcmdb_asks'       => $on_upcmdb,
		'on_url'               => $on_url,
		'on_deepseek_key'      => '' !== $on_key && $on_key === $key,
		'on_anthropic_key'     => $on_home,
		'on_url_is_deepseek'   => false !== strpos( $on_url, 'deepseek' ),
		'on_model'             => isset( $on_body['model'] ) ? (string) $on_body['model'] : '',
		'on_model_deepseek'    => isset( $on_body['model'] ) && $on_body['model'] === abh_deepseek_model(),
		'on_searches'          => isset( $on_body['tools'][0]['max_uses'] ) ? (int) $on_body['tools'][0]['max_uses'] : 0,
		'on_surface'           => isset( $meter['recent'][0]['surface'] ) ? (string) $meter['recent'][0]['surface'] : '',
		'on_meter_model'       => isset( $meter['recent'][0]['model'] ) ? (string) $meter['recent'][0]['model'] : '',
		'on_rows'              => isset( $on['rows'] ) ? (int) $on['rows'] : -1,
		'on_filled'            => isset( $on['filled'] ) ? (int) $on['filled'] : -1,
		'on_still'             => isset( $on['still'] ) ? count( $on['still'] ) : -1,
		'filled_rows'          => $filled_rows,
		'thin_cleared'         => ! isset( $on_queue[ $thin ] ),
		'full_dropped'         => ! isset( $on_queue[ $full ] ),
		'window_kept'          => isset( $on_queue[ $stage ] ),
		'empty_kept'           => isset( $on_queue[ $empty ] ),
		'empty_count'          => isset( $on_queue[ $empty ] ) ? (int) $on_queue[ $empty ] : -1,
		'mail_first'           => $on_mails,
		'mail_to'              => isset( $first_mail['to'] ) ? (string) $first_mail['to'] : '',
		'mail_body'            => isset( $first_mail['body'] ) && false !== strpos( (string) $first_mail['body'], 'two or fewer disc editions' ),
		'mail_body_no_claude'  => isset( $first_mail['body'] ) && false === strpos( (string) $first_mail['body'], 'Claude' ),
		'mail_again'           => $mail_again,
		'second_asked'         => $second_asked,
		'dry_asked'            => $dry_asked,
		'dry_films'            => isset( $dry['films'] ) ? count( $dry['films'] ) : -1,
		'dry_kept'             => $dry_kept,
		'only_asked'           => $only_asked,
		'only_films'           => $only_films,
		'only_still'           => isset( $only['still'] ) ? count( $only['still'] ) : -1,
	);

	foreach ( array( $thin, $empty, $full, $stage, $one_line ) as $fixture_id ) {
		if ( $fixture_id > 0 ) {
			foreach ( abh_edition_list( $fixture_id ) as $edition ) {
				wp_delete_post( (int) $edition->ID, true );
			}
			wp_delete_post( $fixture_id, true );
		}
	}
	foreach ( $was as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value, false );
		}
	}

	abh_test_physical_json( $out );
	return;
}

/**
 * Borrow a published film so the creation notice has something to render. The
 * notice prunes anything that is not a movie, so the borrowed id must be real.
 */
if ( $action === 'thin-notice' ) {
	$picked = abh_test_physical_pick_movies();
	$id     = (int) $picked['without'];
	if ( $id < 1 ) {
		$id = (int) $picked['with'];
	}
	if ( $id < 1 ) {
		abh_test_physical_json( array( 'error' => 'No published movie to borrow.' ) );
		return;
	}
	abh_physical_thin_queue_save( array( $id => 0 ) );
	$edit = get_edit_post_link( $id, 'raw' );
	abh_test_physical_json(
		array(
			'id'    => $id,
			'label' => abh_physical_empty_movie_label( $id ),
			'edit'  => is_string( $edit ) ? $edit : '',
		)
	);
	return;
}

/**
 * Orbit DVD is read one film at a time, and what happens when the shop refuses
 * is as much the point as what it answers: nothing in a test may reach a third
 * party, so both are stubbed here.
 *
 * The stub answers the shapes the shop really sends — a search with its products
 * nested under resources.results, a product read with the product on its own —
 * for the case this leg exists for: The Fury, a Twilight Time Blu-ray no in-print
 * catalog carries, where the shop's own SKU is the barcode (851789003443, and
 * 851789003443U on the second-hand copy). The rows below are that harvest's own
 * reading, not an invention.
 *
 * Under test: the reading (format, label, barcode, region), the search (one
 * request, the title alone, unavailable products asked for), the cache (a second
 * call answers with no request at all), the folding (two copies of one pressing
 * are one row), and the padding rule that leaves Orbit switched off until an
 * admin turns it on.
 */
if ( $action === 'orbit-leg' ) {
	// A search files what it read into the copy kept beside this leg, so this
	// pass has to know where the table stood before it began: the rows it adds
	// are its own, and they go back out with it.
	global $wpdb;
	abh_orbit_snapshot_maybe_install();
	$table  = abh_orbit_snapshot_table();
	$max_id = (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . $table );
	// The leg's own caches and any pause are this action's business, and a raw
	// DELETE would not do: get_transient() keeps what it reads for the rest of
	// the request, so clearing has to go through the API to be seen.
	$forget = function () {
		abh_orbit_forget_refusal();
		foreach ( array( 'suggest:The Fury', 'product:the-fury-twilight-time', 'product:the-fury-twilight-time-used' ) as $part ) {
			delete_transient( abh_orbit_cache_key( $part ) );
		}
	};
	$forget();

	$asked   = array();
	$headers = array();
	$reply   = function ( $payload, $code = 200 ) {
		return array(
			'headers'  => array(),
			'body'     => is_string( $payload ) ? $payload : wp_json_encode( $payload ),
			'response' => array( 'code' => (int) $code, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub    = function ( $preempt, $args, $url ) use ( &$asked, &$headers, $reply ) {
		$url = (string) $url;
		if ( false === strpos( $url, 'orbitdvd.com' ) ) {
			return $preempt;
		}
		$asked[]   = $url;
		$headers[] = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		if ( false !== strpos( $url, 'the-fury-twilight-time-used.json' ) ) {
			// The read that turns the second-hand row into a barcode, and names
			// the format the search answer left out.
			return $reply(
				array(
					'product' => array(
						'title'        => 'The Fury (Twilight Time) USED',
						'handle'       => 'the-fury-twilight-time-used',
						'vendor'       => 'Orbit DVD',
						'product_type' => 'Used Blu-Ray',
						'body_html'    => '<p>Region Free.</p>',
						'tags'         => array( 'Used', 'Used Movies' ),
						'variants'     => array(
							array( 'sku' => '851789003443U', 'barcode' => '', 'available' => false ),
						),
					),
				)
			);
		}
		if ( false !== strpos( $url, 'the-fury-twilight-time.json' ) ) {
			return $reply(
				array(
					'product' => array(
						'title'        => 'The Fury (Twilight Time)',
						'handle'       => 'the-fury-twilight-time',
						'vendor'       => 'Orbit DVD',
						'product_type' => 'New Blu-Ray',
						'body_html'    => '<p>Region Free.</p>',
						'tags'         => array( 'Twilight Time' ),
						'variants'     => array(
							array( 'sku' => '851789003443', 'barcode' => '', 'available' => false ),
						),
					),
				)
			);
		}
		return $reply(
			array(
				'resources' => array(
					'results' => array(
						'products' => array(
							array(
								// A search answer's own shape, as the live probe
								// found it: the type under `type`, no variants at
								// all, and the format in the tags.
								'title'    => 'The Fury (Twilight Time)',
								'handle'   => 'the-fury-twilight-time',
								'vendor'   => 'Orbit DVD',
								'type'     => '',
								'body'     => '<p>Region Free.</p>',
								'tags'     => array( 'New Blu-Ray', 'Twilight Time' ),
								'variants' => array(),
							),
							array(
								// A second-hand row as the shop really files it:
								// no type, no variants, and tags that name no
								// format — so its format and its barcode are only
								// in the product read.
								'title'    => 'The Fury (Twilight Time) USED',
								'handle'   => 'the-fury-twilight-time-used',
								'vendor'   => 'Orbit DVD',
								'type'     => '',
								'tags'     => array( 'Used', 'Used Movies' ),
								'variants' => array(),
							),
							array(
								'title'    => 'The Fury Poster Only',
								'handle'   => 'the-fury-poster',
								'vendor'   => 'Orbit DVD',
								'type'     => '',
								'tags'     => array(),
								'variants' => array(),
							),
						),
					),
				),
			)
		);
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	$facts = array( 'title' => 'The Fury', 'year' => '1978' );
	$rows  = abh_orbit_search_editions( $facts, '' );
	$first = count( $asked );
	$row   = is_array( $rows ) && isset( $rows[0] ) ? $rows[0] : array();

	// A second call: the same answer, out of the cache.
	$again  = abh_orbit_search_editions( $facts, '' );
	$second = count( $asked );
	remove_filter( 'pre_http_request', $stub, 10 );

	$raw    = isset( $asked[0] ) ? (string) $asked[0] : '';
	$url    = urldecode( $raw );
	$agent  = isset( $headers[0]['User-Agent'] ) ? (string) $headers[0]['User-Agent'] : '';
	$have   = array( array( 'format' => 'blu-ray', 'label' => 'Twilight Time', 'upc' => '851789003443' ) );
	$merged = abh_orbit_merge_rows( $have, $rows );
	$fury   = abh_orbit_product_to_fields(
		array(
			'title'        => 'The Fury (Twilight Time) USED',
			'vendor'       => 'Orbit DVD',
			'product_type' => 'Used Blu-Ray',
			'tags'         => array(),
			'variants'     => array( array( 'sku' => '851789003443U', 'barcode' => '', 'available' => false ) ),
		),
		$facts
	);

	// How a provider that is not in a saved list arrives: this asks the padding
	// rule directly rather than editing the saved list.
	$fresh = abh_physical_catalog_entries_from_post( array(), array() );
	$pad   = array();
	foreach ( $fresh as $entry ) {
		$pad[ $entry['provider'] ] = abh_physical_catalog_enabled( $entry );
	}

	// Leave nothing behind: not a cached answer, not a pause, and not the row
	// the stub's reading filed in the copy of the shop's catalog.
	$forget();
	$wpdb->query( sprintf( 'DELETE FROM %s WHERE id > %d', $table, $max_id ) );
	$left = (int) $wpdb->get_var( sprintf( 'SELECT COUNT(*) FROM %s WHERE id > %d', $table, $max_id ) );

	abh_test_physical_json(
		array(
			'requests'          => $first,
			'cached_requests'   => $second - $first,
			'title_only'        => $url !== '' && false !== strpos( $url, 'q=The Fury' ) && false === strpos( $url, '1978' ),
			'unavailable_asked' => false !== strpos( $url, '[unavailable_products]=show' ),
			// The title is encoded in the URL itself — a raw space is not a URL,
			// which is why the live probe answered nothing for one — and no
			// `fields` argument is sent, because this shop answers one with 422.
			'encoded_query'     => $raw !== '' && false === strpos( $raw, ' ' ),
			'no_fields_arg'     => $url !== '' && false === strpos( $url, '[fields]' ),
			'named_agent'       => $agent !== '' && false !== stripos( $agent, 'anywherebuthollywood' ),
			'rows'              => is_array( $rows ) ? count( $rows ) : -1,
			'format'            => isset( $row['format'] ) ? (string) $row['format'] : '',
			'label'             => isset( $row['label'] ) ? (string) $row['label'] : '',
			'upc'               => isset( $row['upc'] ) ? (string) $row['upc'] : '',
			'region'            => isset( $row['region'] ) ? (string) $row['region'] : '',
			'second_rows'       => is_array( $again ) ? count( $again ) : -1,
			'merged'            => count( $merged ),
			'fury_upc'          => is_array( $fury ) && isset( $fury['upc'] ) ? (string) $fury['upc'] : '',
			'fury_us_format'    => is_array( $fury ) && isset( $fury['format'] ) ? (string) $fury['format'] : '',
			'fury_us_label'     => is_array( $fury ) && isset( $fury['label'] ) ? (string) $fury['label'] : '',
			'padded_orbit_on'   => isset( $pad['orbit'] ) ? (bool) $pad['orbit'] : true,
			'padded_upcmdb_on'  => isset( $pad['upcmdb'] ) ? (bool) $pad['upcmdb'] : false,
			'left'              => abh_orbit_budget_left(),
			'cooling'           => abh_orbit_cooling_down(),
			// The copy is left as it was found: what this pass filed went back
			// out with it, so no later test reads a stub's row as a real one.
			'snapshot_left'     => $left,
		)
	);
	return;
}

/**
 * When the shop refuses, the leg leaves the cascade alone.
 *
 * Orbit answers a burst with HTTP 429 and a "Verifying your connection…" page,
 * which is what this stub sends — once as a status, and once as a 200 whose body
 * is the challenge, since the shop does both. The leg must answer with no rows
 * rather than with an error (abh_physical_catalog_run() stops asking the
 * databases behind a lead that errors while nothing has been found yet, which is
 * not a cost a bonus source may charge), it must remember the refusal, and while
 * it remembers it must not send one further request.
 */
if ( $action === 'orbit-pause' ) {
	$forget = function () {
		abh_orbit_forget_refusal();
		delete_transient( abh_orbit_cache_key( 'suggest:ABH Playwright Orbit Pause' ) );
	};
	$forget();

	$asked   = array();
	$body    = '<!DOCTYPE html><html><head><title>Verifying your connection...</title></head><body>Checking your browser.</body></html>';
	$answer  = function ( $code ) use ( $body ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => (int) $code, 'message' => 'Whatever' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub    = function ( $preempt, $args, $url ) use ( &$asked, $answer ) {
		unset( $args );
		if ( false === strpos( (string) $url, 'orbitdvd.com' ) ) {
			return $preempt;
		}
		$asked[] = (string) $url;
		return $answer( 429 );
	};
	$facts    = array( 'title' => 'ABH Playwright Orbit Pause', 'year' => 1999 );
	$existing = array( array( 'format' => 'dvd', 'label' => 'ABH Playwright Physical' ) );

	add_filter( 'pre_http_request', $stub, 10, 3 );
	$kept    = abh_physical_catalog_leg( 'orbit', $existing, $facts, '' );
	$refused = count( $asked );
	$paused  = abh_orbit_cooling_down();

	// While the refusal stands, nothing else leaves the box: not the search the
	// cascade would make, and not the product read either.
	$asked = array();
	$again = abh_physical_catalog_leg( 'orbit', $existing, $facts, '' );
	$quiet = count( $asked );
	$rows  = abh_orbit_search_editions( $facts, '' );
	$quiet2 = count( $asked );
	remove_filter( 'pre_http_request', $stub, 10 );

	// A 200 whose body is the challenge is the same refusal.
	$forget();
	$asked = array();
	$soft = function ( $preempt, $args, $url ) use ( &$asked, $answer ) {
		unset( $args );
		if ( false === strpos( (string) $url, 'orbitdvd.com' ) ) {
			return $preempt;
		}
		$asked[] = (string) $url;
		return $answer( 200 );
	};
	add_filter( 'pre_http_request', $soft, 10, 3 );
	$challenged = abh_orbit_search_editions( $facts, '' );
	remove_filter( 'pre_http_request', $soft, 10 );
	$challenge_paused = abh_orbit_cooling_down();
	$challenge_asked  = count( $asked );

	// Hand the site back exactly as it was found.
	$forget();
	$restored = ! abh_orbit_cooling_down();

	abh_test_physical_json(
		array(
			'refused_requests' => $refused,
			'not_error'        => ! is_wp_error( $kept ),
			'kept_rows'        => is_array( $kept ) ? count( $kept ) : -1,
			'kept_same'        => is_array( $kept ) && isset( $kept[0]['label'] ) && 'ABH Playwright Physical' === $kept[0]['label'],
			'paused'           => $paused,
			'quiet_requests'   => $quiet,
			'quiet_search'     => $quiet2 === $quiet,
			'quiet_rows'       => is_array( $rows ) ? count( $rows ) : -1,
			'quiet_same'       => is_array( $again ) && isset( $again[0]['label'] ) && 'ABH Playwright Physical' === $again[0]['label'],
			'challenge_asked'  => $challenge_asked,
			'challenge_paused' => $challenge_paused,
			'challenge_rows'   => is_array( $challenged ) ? count( $challenged ) : -1,
			'restored'         => $restored,
		)
	);
	return;
}

/**
 * The copy of Orbit's catalog that is kept beside this leg: what a search files
 * into it, what it answers with when the shop pauses, and what the admin is told
 * about both.
 *
 * Nothing here reaches the shop. The search, the two product reads and the
 * refusal are all answered by a stub, and every row carries an ABH Playwright
 * handle, so the table can be given back exactly as it was found. The saved
 * catalog list and the two alert options are backed up rather than put back,
 * because the notices they raise are read by the page the next test opens — the
 * check action is what restores them.
 */
if ( $action === 'orbit-snapshot' ) {
	global $wpdb;
	abh_orbit_snapshot_maybe_install();
	$table = abh_orbit_snapshot_table();

	$backup = get_option( 'abh_playwright_orbit_saved', array() );
	if ( ! is_array( $backup ) || $backup === array() ) {
		$backup = array();
		foreach ( array( 'abh_physical_catalogs', 'abh_orbit_used_log', 'abh_orbit_alert_used', 'abh_orbit_alert_blocked' ) as $name ) {
			$backup[ $name ] = get_option( $name, '__missing__' );
		}
	}
	// Saved once and then kept: a re-run must not hand the check action its own
	// modified list to call "as it was".
	update_option( 'abh_playwright_orbit_saved', $backup, false );

	// Only Orbit is left switched on, so nothing else in the cascade can be
	// asked by accident, and the two alert options start empty so the mail this
	// pass sends is really sent rather than suppressed as today's second note.
	$list = array();
	foreach ( abh_physical_catalog_entries() as $entry ) {
		$list[] = array(
			'id'       => $entry['id'],
			'provider' => $entry['provider'],
			'fields'   => isset( $entry['fields'] ) ? $entry['fields'] : array(),
			'enabled'  => 'orbit' === $entry['provider'],
		);
	}
	update_option( 'abh_physical_catalogs', $list );
	$on = false;
	foreach ( $list as $entry ) {
		if ( 'orbit' === $entry['provider'] ) {
			$on = true;
		}
	}
	foreach ( array( 'abh_orbit_used_log', 'abh_orbit_alert_used', 'abh_orbit_alert_blocked' ) as $name ) {
		delete_option( $name );
	}
	$wpdb->query( "DELETE FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	// The leg's own caches and any pause are this action's business: without
	// this, a second run inside the cache's hour would answer the search from
	// the transient and cost no request at all, which is not what is asserted.
	abh_orbit_forget_refusal();
	foreach ( array( 'suggest:ABH Playwright Orbit Copy', 'product:abh-playwright-orbit-copy', 'product:abh-playwright-orbit-copy-used' ) as $part ) {
		delete_transient( abh_orbit_cache_key( $part ) );
	}

	$facts = array( 'title' => 'ABH Playwright Orbit Copy', 'year' => '1978' );
	$asked = array();
	$reply = function ( $payload, $code = 200 ) {
		return array(
			'headers'  => array(),
			'body'     => is_string( $payload ) ? $payload : wp_json_encode( $payload ),
			'response' => array( 'code' => (int) $code, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	// The shop's own shapes: a search answer with its rows nested under
	// resources.results and no variants at all, and a product read with the
	// product on its own. The poster is the row a search answer carries that this
	// leg drops, and the second-hand copy is the row whose format and barcode
	// exist only in the product read.
	$stub = function ( $preempt, $args, $url ) use ( &$asked, $reply ) {
		unset( $args );
		$url = (string) $url;
		if ( false === strpos( $url, 'orbitdvd.com' ) ) {
			return $preempt;
		}
		$asked[] = $url;
		if ( false !== strpos( $url, 'abh-playwright-orbit-copy-used.json' ) ) {
			return $reply(
				array(
					'product' => array(
						'title'        => 'ABH Playwright Orbit Copy USED',
						'handle'       => 'abh-playwright-orbit-copy-used',
						'vendor'       => 'Orbit DVD',
						'product_type' => 'Used Blu-Ray',
						'body_html'    => '<p>Region Free.</p>',
						'tags'         => array( 'Used', 'Used Movies' ),
						'variants'     => array( array( 'sku' => '851789003443U', 'barcode' => '', 'available' => false ) ),
					),
				)
			);
		}
		if ( false !== strpos( $url, 'abh-playwright-orbit-copy.json' ) ) {
			return $reply(
				array(
					'product' => array(
						'title'        => 'ABH Playwright Orbit Copy',
						'handle'       => 'abh-playwright-orbit-copy',
						'vendor'       => 'Orbit DVD',
						'product_type' => 'New Blu-Ray',
						'body_html'    => '<p>Region Free.</p>',
						'tags'         => array( 'Twilight Time' ),
						'variants'     => array( array( 'sku' => '851789003443', 'barcode' => '', 'available' => false ) ),
					),
				)
			);
		}
		return $reply(
			array(
				'resources' => array(
					'results' => array(
						'products' => array(
							array(
								'title'    => 'ABH Playwright Orbit Copy',
								'handle'   => 'abh-playwright-orbit-copy',
								'vendor'   => 'Orbit DVD',
								'type'     => '',
								'body'     => '<p>Region Free.</p>',
								'tags'     => array( 'New Blu-Ray', 'Twilight Time' ),
								'variants' => array(),
							),
							array(
								'title'    => 'ABH Playwright Orbit Copy USED',
								'handle'   => 'abh-playwright-orbit-copy-used',
								'vendor'   => 'Orbit DVD',
								'type'     => '',
								'tags'     => array( 'Used', 'Used Movies' ),
								'variants' => array(),
							),
							array(
								'title'    => 'ABH Playwright Orbit Copy Poster Only',
								'handle'   => 'abh-playwright-orbit-copy-poster',
								'vendor'   => 'Orbit DVD',
								'type'     => '',
								'tags'     => array(),
								'variants' => array(),
							),
						),
					),
				),
			)
		);
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	$enabled  = abh_orbit_snapshot_enabled();
	$live     = abh_physical_catalog_leg( 'orbit', array(), $facts, '' );
	$requests = count( $asked );
	$row      = is_array( $live ) && isset( $live[0] ) ? $live[0] : array();
	$used     = abh_orbit_alert_used_get();
	$filed    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	$formats  = (array) $wpdb->get_col( "SELECT DISTINCT format FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	$poster   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . $table . " WHERE handle = %s", 'abh-playwright-orbit-copy-poster' ) );

	// The pause. The search answer is forgotten so the refusal is really asked
	// for, and the shop answers the way it does when it thinks it is being
	// scraped: a 429, which the leg remembers as a pause rather than as a
	// failure. What comes back is the copy, tagged, and never an error.
	$break = function ( $preempt, $args, $url ) use ( &$asked, $reply ) {
		unset( $args );
		if ( false === strpos( (string) $url, 'orbitdvd.com' ) ) {
			return $preempt;
		}
		$asked[] = (string) $url;
		return $reply( '<!DOCTYPE html><html><head><title>Verifying your connection...</title></head></html>', 429 );
	};
	remove_filter( 'pre_http_request', $stub, 10 );
	add_filter( 'pre_http_request', $break, 10, 3 );
	delete_transient( abh_orbit_cache_key( 'suggest:ABH Playwright Orbit Copy' ) );
	$before = count( $asked );
	$stopped = abh_physical_catalog_leg( 'orbit', array(), $facts, '' );
	$pause_requests = count( $asked ) - $before;
	remove_filter( 'pre_http_request', $break, 10 );
	$cooling = abh_orbit_cooling_down();
	$copy    = is_array( $stopped ) && isset( $stopped[0] ) ? $stopped[0] : array();
	$blocked = abh_orbit_alert_blocked_get();
	$again   = abh_orbit_alert_used_get();
	$report  = function_exists( 'abh_orbit_snapshot_report' ) ? abh_orbit_snapshot_report() : '';
	$counts  = abh_orbit_snapshot_counts();

	// The pause itself is handed back here: the notices are what the page test
	// reads, and a cooldown left behind would only make the next Orbit test wait.
	abh_orbit_forget_refusal();

	abh_test_physical_json(
		array(
			'enabled'           => $enabled,
			'catalog_on'        => $on,
			// The shop is asked first: one search and the two product reads the
			// two real rows cost, with the poster dropped before any read.
			'requests'          => $requests,
			'rows'              => is_array( $live ) ? count( $live ) : -1,
			'not_error'         => ! is_wp_error( $live ),
			'provider'          => isset( $row['provider'] ) ? (string) $row['provider'] : '',
			'format'            => isset( $row['format'] ) ? (string) $row['format'] : '',
			'label'             => isset( $row['label'] ) ? (string) $row['label'] : '',
			'upc'               => isset( $row['upc'] ) ? (string) $row['upc'] : '',
			'region'            => isset( $row['region'] ) ? (string) $row['region'] : '',
			// What the same search filed while it read, which is the copy growing
			// with no extra request: two pressings, and no poster.
			'filed'             => $filed,
			'filed_formats'     => $formats,
			'poster_filed'      => $poster,
			// The receipt.
			'used_alert'        => $used !== array(),
			'used_films'        => isset( $used['films'] ) ? (int) $used['films'] : 0,
			'used_mailed'       => ! empty( $used['mailed'] ),
			'used_total'        => isset( $used['total'] ) ? (int) $used['total'] : 0,
			// The refusal: one request, the pause remembered, and the copy
			// answering with the row the search just filed.
			'pause_requests'    => $pause_requests,
			'cooling'           => $cooling,
			'fallback_rows'     => is_array( $stopped ) ? count( $stopped ) : -1,
			'fallback_error'    => is_wp_error( $stopped ),
			'fallback_provider' => isset( $copy['provider'] ) ? (string) $copy['provider'] : '',
			'fallback_format'   => isset( $copy['format'] ) ? (string) $copy['format'] : '',
			'fallback_label'    => isset( $copy['label'] ) ? (string) $copy['label'] : '',
			'fallback_upc'      => isset( $copy['upc'] ) ? (string) $copy['upc'] : '',
			'used_after'        => isset( $again['total'] ) ? (int) $again['total'] : 0,
			// The warning.
			'blocked_alert'     => $blocked !== array(),
			'blocked_rows'      => isset( $blocked['rows'] ) ? (int) $blocked['rows'] : 0,
			'blocked_mailed'    => ! empty( $blocked['mailed'] ),
			'blocked_pause'     => isset( $blocked['message'] ) && false !== strpos( (string) $blocked['message'], 'pause' ),
			// The line the settings row shows, and the copy's own count.
			'report_orbit'      => false !== strpos( $report, 'Orbit DVD:' ),
			'report_copy'       => false !== strpos( $report, 'copy of its catalog is filed here' ),
			'counts'            => isset( $counts['rows'] ) ? (int) $counts['rows'] : 0,
		)
	);
	return;
}


/**
 * The slow walk: one page at a time, off Live, and the export that puts a table
 * back after a deploy did not carry it.
 *
 * The stub answers a page of two pressings, which is short of the page size, so
 * the walk reads the catalog as covered: it notes the date and writes the copy
 * beside the plugin. That file is put back byte for byte before this answers, so
 * a test run never leaves its own rows in a committed file.
 */
if ( $action === 'orbit-snapshot-walk' ) {
	global $wpdb;
	abh_orbit_snapshot_maybe_install();
	$table = abh_orbit_snapshot_table();

	$saved = array();
	foreach ( array( 'abh_physical_catalogs', 'abh_orbit_snapshot_page', 'abh_orbit_snapshot_at', 'abh_orbit_snapshot_last' ) as $name ) {
		$saved[ $name ] = get_option( $name, '__missing__' );
	}
	$file = abh_orbit_snapshot_export_path();
	$held = is_readable( $file ) ? (string) file_get_contents( $file ) : null;

	$on = array();
	foreach ( abh_physical_catalog_entries() as $entry ) {
		$on[] = array(
			'id'       => $entry['id'],
			'provider' => $entry['provider'],
			'fields'   => isset( $entry['fields'] ) ? $entry['fields'] : array(),
			'enabled'  => 'orbit' === $entry['provider'],
		);
	}
	update_option( 'abh_physical_catalogs', $on );
	delete_option( 'abh_orbit_snapshot_page' );
	delete_option( 'abh_orbit_snapshot_at' );
	$wpdb->query( "DELETE FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	abh_orbit_forget_refusal();

	$asked = array();
	$reply = function ( $payload ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $payload ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub = function ( $preempt, $args, $url ) use ( &$asked, $reply ) {
		unset( $args );
		if ( false === strpos( (string) $url, 'orbitdvd.com' ) ) {
			return $preempt;
		}
		$asked[] = (string) $url;
		return $reply(
			array(
				'products' => array(
					array(
						'title'    => 'ABH Playwright Orbit Walk One',
						'handle'   => 'abh-playwright-walk-one',
						'vendor'   => 'Orbit DVD',
						'type'     => '',
						'tags'     => array( 'New Blu-Ray', 'Twilight Time' ),
						'variants' => array(),
					),
					array(
						'title'    => 'ABH Playwright Orbit Walk Two',
						'handle'   => 'abh-playwright-walk-two',
						'vendor'   => 'Orbit DVD',
						'type'     => '',
						'tags'     => array( 'New DVD' ),
						'variants' => array(),
					),
				),
			)
		);
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );

	// The cron wrapper first: a walk off Live asks the shop for nothing at all.
	abh_orbit_snapshot_walk();
	$cron_run = count( $asked );

	$log    = abh_orbit_snapshot_refill( 1 );
	$walked = count( $asked ) - $cron_run;
	remove_filter( 'pre_http_request', $stub, 10, 3 );


	$written = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . $table . " WHERE handle LIKE 'abh-playwright-walk%'" );
	$at      = abh_orbit_snapshot_at();
	$counts  = abh_orbit_snapshot_counts();
	$next    = (int) get_option( 'abh_orbit_snapshot_page', 0 );
	$load    = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
	$parsed  = '' !== $load ? json_decode( $load, true ) : null;
	$export  = isset( $log['export'] ) && is_array( $log['export'] ) ? $log['export'] : array();
	$path    = isset( $export['path'] ) ? (string) $export['path'] : '';
	$parsed  = is_array( $parsed ) ? $parsed : array();

	// Hand the file back first, then the table and the options.
	if ( null !== $held ) {
		@file_put_contents( $file, $held );
	}
	$wpdb->query( "DELETE FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	foreach ( $saved as $name => $value ) {
		if ( '__missing__' === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value );
		}
	}
	$back = is_readable( $file ) ? (string) file_get_contents( $file ) : null;

	abh_test_physical_json(
		array(
			// The cron wrapper asks for nothing off Live, and one page is one
			// request when it is asked for directly.
			'cron_run'          => $cron_run,
			'walked'            => $walked,
			'rows'              => isset( $log['rows'] ) ? (int) $log['rows'] : -1,
			'pages'             => isset( $log['pages'] ) ? (int) $log['pages'] : -1,
			'done'              => ! empty( $log['done'] ),
			'error'             => isset( $log['error'] ) ? (string) $log['error'] : 'missing',
			// Two rows filed, the page count reset for the next walk, and the
			// date noted, which is what tells the next run the walk is fresh.
			'written'           => $written,
			'page_after'        => $next,
			'at'                => $at,
			'counts'            => isset( $counts['rows'] ) ? (int) $counts['rows'] : 0,
			// The export: written beside the plugin, and readable as the copy.
			'export_rows'       => isset( $export['rows'] ) ? (int) $export['rows'] : -1,
			'export_bytes'      => isset( $export['bytes'] ) ? (int) $export['bytes'] : -1,
			'export_error'      => isset( $export['error'] ) ? (string) $export['error'] : 'missing',
			'export_path'       => $path,
			'export_in_exports' => false !== strpos( $path, 'exports/orbit-products.json' ),
			'export_at'         => isset( $parsed['at'] ) && (int) $parsed['at'] > 0,
			'export_source'     => isset( $parsed['source'] ) ? (string) $parsed['source'] : '',
			'export_products'   => isset( $parsed['products'] ) && is_array( $parsed['products'] ) ? count( $parsed['products'] ) : -1,
			'export_count'      => isset( $parsed['count'] ) ? (int) $parsed['count'] : -1,
			'export_has_walk'   => false !== strpos( $load, 'abh-playwright-walk' ),
			// The committed file is back as it was, and so is the table.
			'export_restored'   => null !== $held && $back === $held,
			'held'              => null !== $held,
		)
	);
	return;
}

/**
 * The last word on the two notices: that the page's own Dismiss links cleared
 * them, and that the site is handed back as it was found.
 *
 * The alerts are left in place by the action that raised them because the
 * notices are read by the page the spec opens next; this reads them after that
 * page has been dismissed, then restores the saved catalog list, clears the two
 * alert options and the running log, and takes the test's own rows out of the
 * filing table.
 */
if ( $action === 'orbit-alert' ) {
	global $wpdb;
	$table = abh_orbit_snapshot_table();

	$used    = abh_orbit_alert_used_get();
	$blocked = abh_orbit_alert_blocked_get();
	$log     = abh_orbit_used_log();
	$saved   = get_option( 'abh_playwright_orbit_saved', array() );

	$restored = false;
	if ( is_array( $saved ) && isset( $saved['abh_physical_catalogs'] ) ) {
		foreach ( $saved as $name => $value ) {
			if ( '__missing__' === $value ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}
		$now      = get_option( 'abh_physical_catalogs', '__missing__' );
		$restored = $now === $saved['abh_physical_catalogs'];
	}
	delete_option( 'abh_playwright_orbit_saved' );
	$wpdb->query( "DELETE FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	abh_orbit_forget_refusal();

	$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . $table . " WHERE handle LIKE 'abh-playwright%'" );
	$on   = false;
	foreach ( abh_physical_catalog_entries() as $entry ) {
		if ( isset( $entry['provider'] ) && 'orbit' === $entry['provider'] ) {
			$on = function_exists( 'abh_physical_catalog_enabled' ) ? (bool) abh_physical_catalog_enabled( $entry ) : false;
		}
	}

	abh_test_physical_json(
		array(
			// Dismissed, not destroyed: the receipt is gone from the screen while
			// the running summary it fed is still there to be read.
			'used_cleared'    => $used === array(),
			'blocked_cleared' => $blocked === array(),
			'log_films'       => (int) $log['films'],
			'log_blocked'     => (int) $log['blocked'],
			// Handed back.
			'restored'        => $restored,
			'had_saved'       => is_array( $saved ) && $saved !== array(),
			'rows_left'       => $left,
			'cooling'         => abh_orbit_cooling_down(),
			'orbit_on'        => $on,
		)
	);
	return;
}

/**
 * The AI disc search on its own provider switch: DeepSeek when the settings say
 * so, Claude otherwise, with the buttons, the status line, and the empty-answer
 * copy all naming whoever is set. The provider is never called — `pre_http_request`
 * answers with a canned DeepSeek reply and keeps the request that was built, so
 * the host, the key header, the model, and the search budget can be read back.
 * The switch, the provider, the key slot and the meter are put back as found, and
 * no key is ever printed: the header is compared, never echoed.
 */
if ( $action === 'search-provider' ) {
	$names = array( 'abh_claude_physical_search', 'abh_physical_provider', 'abh_deepseek_api_key', 'abh_claude_usage' );
	$was   = array();
	foreach ( $names as $name ) {
		$was[ $name ] = get_option( $name, null );
	}

	$facts = array(
		'title'    => 'ABH Playwright Disc Search Probe',
		'year'     => '1998',
		'director' => 'Probe Director',
	);
	$sent  = array();
	$reply = function ( $body ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub  = function ( $preempt, $args, $url ) use ( &$sent, $reply ) {
		$sent[] = array( 'url' => (string) $url, 'args' => $args );
		return $reply(
			wp_json_encode(
				array(
					'stop_reason' => 'end_turn',
					'content'     => array(
						array(
							'type'    => 'web_search_tool_result',
							'content' => array(
								array(
									'type'  => 'web_search_result',
									'url'   => 'https://www.blu-ray.com/movies/ABH-Playwright-Disc-Search-Probe-Blu-ray/123456/',
									'title' => 'ABH Playwright Disc Search Probe Blu-ray',
								),
								array(
									'type'  => 'web_search_result',
									'url'   => 'https://www.amazon.com/dp/B000PLAYWRIGHT',
									'title' => 'ABH Playwright Disc Search Probe DVD',
								),
							),
						),
						array(
							'type' => 'text',
							'text' => '{"editions":[{"format":"blu-ray","label":"Criterion","year":"1998","country":"US","region":"A","upc":"","discs":"1","source":"Blu-ray.com","source_url":"https://www.blu-ray.com/movies/ABH-Playwright-Disc-Search-Probe-Blu-ray/123456/?utm_source=deepseek"}]}',
						),
					),
					'usage'       => array(
						'input_tokens'     => 1100,
						'output_tokens'    => 130,
						'server_tool_use'  => array( 'web_search_requests' => 3 ),
					),
				)
			)
		);
	};

	update_option( 'abh_claude_physical_search', '1', false );
	update_option( 'abh_physical_provider', 'deepseek', false );
	if ( trim( (string) get_option( 'abh_deepseek_api_key', '' ) ) === '' ) {
		update_option( 'abh_deepseek_api_key', 'sk-abhplaydeepseek', false );
	}
	$saved_key       = (string) get_option( 'abh_deepseek_api_key', '' );
	$deepseek_button = abh_physical_search_buttons();
	$deepseek_status = abh_physical_search_status_text();
	$deepseek_empty  = abh_physical_catalog_empty_message( 'primary' );
	$deepseek_ready  = abh_claude_physical_ready();

	add_filter( 'pre_http_request', $stub, 10, 3 );
	$editions = abh_claude_request_physical( $facts, array(), '', 'claude' );
	remove_filter( 'pre_http_request', $stub, 10 );

	$body  = $sent ? json_decode( (string) $sent[0]['args']['body'], true ) : array();
	$body  = is_array( $body ) ? $body : array();
	$meter = abh_claude_usage_store();
	$deep  = array(
		'ready'         => (bool) $deepseek_ready,
		'label'         => (string) $deepseek_button['claude']['label'],
		'help'          => (string) $deepseek_button['claude']['help'],
		'status'        => false !== strpos( $deepseek_status, 'DeepSeek answers automatically when the catalogs come up short.' ),
		'empty_copy'    => false !== strpos( $deepseek_empty, 'ask DeepSeek' ),
		'requests'      => count( $sent ),
		'url'           => $sent ? (string) $sent[0]['url'] : '',
		'deepseek_key'  => $sent && $saved_key !== '' && (string) $sent[0]['args']['headers']['x-api-key'] === $saved_key,
		'anthropic_key' => $sent && (string) $sent[0]['args']['headers']['x-api-key'] === (string) get_option( 'abh_anthropic_api_key', '' ),
		'workspace'     => $sent && isset( $sent[0]['args']['headers']['anthropic-workspace-id'] ),
		'model'         => isset( $body['model'] ) ? (string) $body['model'] : '',
		'deepseek_model'=> isset( $body['model'] ) && $body['model'] === abh_deepseek_model(),
		'thinking'      => isset( $body['thinking']['type'] ) ? (string) $body['thinking']['type'] : '',
		'searches'      => isset( $body['tools'][0]['max_uses'] ) ? (int) $body['tools'][0]['max_uses'] : 0,
		'timeout'       => $sent ? (int) $sent[0]['args']['timeout'] : 0,
		'rows'          => is_array( $editions ) ? count( $editions ) : 0,
		'format'        => ( is_array( $editions ) && isset( $editions[0]['format'] ) ) ? (string) $editions[0]['format'] : '',
		'error'         => is_wp_error( $editions ) ? $editions->get_error_message() : '',
		'surface'       => isset( $meter['recent'][0]['surface'] ) ? (string) $meter['recent'][0]['surface'] : '',
		'meter_model'   => isset( $meter['recent'][0]['model'] ) ? (string) $meter['recent'][0]['model'] : '',
		// Provenance: the provider is stamped on the row, the citation is kept
		// only because the search read that page, and the tracking query the
		// model appended is dropped in favour of the result's own URL.
		'provider'      => ( is_array( $editions ) && isset( $editions[0]['provider'] ) ) ? (string) $editions[0]['provider'] : '',
		'source_url'    => ( is_array( $editions ) && isset( $editions[0]['source_url'] ) ) ? (string) $editions[0]['source_url'] : '',
		'source_name'   => ( is_array( $editions ) && isset( $editions[0]['source_name'] ) ) ? (string) $editions[0]['source_name'] : '',
		'sources'       => count( abh_claude_search_sources() ),
		'source_host'   => ( function () {
			$list = abh_claude_search_sources();
			return isset( $list[0]['host'] ) ? (string) $list[0]['host'] : '';
		} )(),
	);

	// The switch is the automatic side only. Off, the button is still ready on
	// the saved key, still names the provider, and still gets an answer when it
	// is pressed — while the daily pass reads the switch and stands down.
	update_option( 'abh_claude_physical_search', '0', false );
	$off_button   = abh_physical_search_buttons();
	$off_status   = abh_physical_search_status_text();
	$sent         = array();
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$off_editions = abh_claude_request_physical( $facts, array(), '', 'claude' );
	remove_filter( 'pre_http_request', $stub, 10 );
	$off = array(
		'ready'    => (bool) abh_claude_physical_ready(),
		'label'    => (string) $off_button['claude']['label'],
		'help'     => (string) $off_button['claude']['help'],
		'status'   => false !== strpos( $off_status, 'DeepSeek answers only the button above' ),
		'requests' => count( $sent ),
		'rows'     => is_array( $off_editions ) ? count( $off_editions ) : 0,
		'auto'     => (bool) abh_physical_thin_fallback_ready(),
	);
	update_option( 'abh_claude_physical_search', '1', false );

	update_option( 'abh_physical_provider', 'claude', false );
	$claude_button = abh_physical_search_buttons();
	$claude_status = abh_physical_search_status_text();
	$claude_empty  = abh_physical_catalog_empty_message( 'primary' );
	$claude        = array(
		'label'      => (string) $claude_button['claude']['label'],
		'help'       => (string) $claude_button['claude']['help'],
		'status'     => false !== strpos( $claude_status, 'Claude answers automatically when the catalogs come up short.' ),
		'empty_copy' => false !== strpos( $claude_empty, 'ask Claude' ),
		'ready'      => (bool) abh_claude_physical_ready(),
	);

	foreach ( $was as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
			continue;
		}
		update_option( $name, $value, false );
	}
	$back = true;
	foreach ( $was as $name => $value ) {
		if ( get_option( $name, null ) !== $value ) {
			$back = false;
		}
	}

	abh_test_physical_json( array( 'deepseek' => $deep, 'off' => $off, 'claude' => $claude, 'settings_back' => $back ) );
	return;
}

/**
 * The provider leg is told which rows the catalogs already answered.
 *
 * A draft's cascade asks the catalogs first and reaches the provider only when
 * they come up short. Here UPCMDB answers with one DVD and UPCitemdb's quota
 * refuses the HD pass, which is the case that reaches DeepSeek with a catalog
 * row in hand: the prompt it is sent names that row, its barcode and the
 * catalog behind it, and the formats nothing covers. A button press asks the
 * provider alone, so that prompt carries no rows from a catalog its answer is
 * never merged with. Every provider host is stubbed, so no key is spent and
 * the bodies that went out can be read back.
 */
if ( $action === 'search-brief' ) {
	$names = array( 'abh_physical_catalogs', 'abh_claude_physical_search', 'abh_physical_provider', 'abh_deepseek_api_key', 'abh_claude_usage' );
	$was   = array();
	foreach ( $names as $name ) {
		$was[ $name ] = get_option( $name, null );
	}

	// A cached list from an earlier run would answer UPCitemdb without asking
	// its host, and an empty list is not the refusal this test needs.
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '\\_transient\\_abh\\_upcitemdb\\_%'
		    OR option_name LIKE '\\_transient\\_timeout\\_abh\\_upcitemdb\\_%'"
	);

	update_option(
		'abh_physical_catalogs',
		array(
			array(
				'id'       => 'brief1',
				'provider' => 'upcmdb',
				'fields'   => array( 'key' => 'PWUPCMDBKEY0000000000000000000001' ),
				'enabled'  => true,
			),
			array(
				'id'       => 'brief2',
				'provider' => 'upcitemdb',
				'fields'   => array( 'key' => 'PWUPCITEMDBKEY00000000000000000001' ),
				'enabled'  => true,
			),
		),
		false
	);
	update_option( 'abh_claude_physical_search', '1', false );
	update_option( 'abh_physical_provider', 'deepseek', false );
	if ( trim( (string) get_option( 'abh_deepseek_api_key', '' ) ) === '' ) {
		update_option( 'abh_deepseek_api_key', 'sk-abhplaydeepseek', false );
	}

	$facts = array(
		'title'    => 'ABH Playwright Brief Probe',
		'year'     => '1998',
		'director' => 'Probe Director',
	);
	$sent  = array();
	$reply = function ( $body, $code = 200 ) {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array( 'code' => $code, 'message' => $code === 200 ? 'OK' : 'Too Many Requests' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};
	$stub  = function ( $preempt, $args, $url ) use ( &$sent, $reply ) {
		$url    = (string) $url;
		$sent[] = array( 'url' => $url, 'args' => $args );
		if ( false !== strpos( $url, 'api.deepseek.com' ) ) {
			$rows = array(
				array(
					'format'     => 'blu-ray',
					'label'      => '',
					'year'       => '',
					'country'    => '',
					'region'     => '',
					'upc'        => '',
					'set'        => '',
					'source'     => '',
					'source_url' => '',
				),
			);
			return $reply(
				wp_json_encode(
					array(
						'stop_reason' => 'end_turn',
						'content'     => array(
							array( 'type' => 'text', 'text' => wp_json_encode( array( 'editions' => $rows ) ) ),
						),
						'usage'       => array(
							'input_tokens'    => 900,
							'output_tokens'   => 80,
							'server_tool_use' => array( 'web_search_requests' => 2 ),
						),
					)
				)
			);
		}
		if ( false !== strpos( $url, 'api.upcitemdb.com' ) ) {
			return $reply( wp_json_encode( array( 'code' => 'DAILY_LIMIT', 'message' => 'Daily limit reached.' ) ), 429 );
		}
		if ( false !== strpos( $url, 'upcmdb' ) ) {
			$record = array(
				'title'        => 'ABH Playwright Brief Probe',
				'format'       => 'DVD',
				'upc'          => '012345678905',
				'publisher'    => 'Kino Lorber',
				'release_year' => '2004',
				'altYear'      => '1998',
			);
			return $reply( wp_json_encode( array( 'results' => array( $record ) ) ) );
		}
		return $preempt;
	};

	add_filter( 'pre_http_request', $stub, 10, 3 );
	$cascade = abh_claude_request_physical( $facts, array(), '', 'all' );
	$deep    = array();
	foreach ( $sent as $call ) {
		if ( false !== strpos( $call['url'], 'api.deepseek.com' ) && is_string( $call['args']['body'] ) ) {
			$deep = (array) json_decode( $call['args']['body'], true );
		}
	}
	$cascade_user = isset( $deep['messages'][0]['content'] ) ? (string) $deep['messages'][0]['content'] : '';
	$cascade_sys  = isset( $deep['system'] ) ? (string) $deep['system'] : '';
	$rows         = is_array( $cascade ) ? $cascade : array();
	$formats      = array();
	foreach ( $rows as $row ) {
		$formats[] = isset( $row['format'] ) ? (string) $row['format'] : '';
	}

	// The button: the provider is asked alone, so there is nothing on file for
	// it to be briefed on and no catalog is asked at all.
	$sent  = array();
	$alone = abh_claude_request_physical( $facts, array(), '', 'claude' );
	$alone_body = $sent && is_string( $sent[0]['args']['body'] ) ? (array) json_decode( $sent[0]['args']['body'], true ) : array();
	$alone_user = isset( $alone_body['messages'][0]['content'] ) ? (string) $alone_body['messages'][0]['content'] : '';
	$alone_requests = count( $sent );
	$catalog_calls = 0;
	foreach ( $sent as $call ) {
		if ( false !== strpos( $call['url'], 'upcmdb' ) || false !== strpos( $call['url'], 'upcitemdb' ) ) {
			$catalog_calls++;
		}
	}

	// The combined button, with the automatic switch off: the press is what
	// authorizes the spend, so both halves run anyway, and the provider is
	// briefed on the catalog's row as it was in the draft cascade.
	update_option( 'abh_claude_physical_search', '0', false );
	$sent  = array();
	$both  = abh_claude_request_physical( $facts, array(), '', 'both' );
	$both_catalogs = 0;
	$both_provider = 0;
	foreach ( $sent as $call ) {
		if ( false !== strpos( $call['url'], 'upcmdb' ) || false !== strpos( $call['url'], 'upcitemdb' ) ) {
			$both_catalogs++;
			continue;
		}
		if ( false !== strpos( $call['url'], 'api.deepseek.com' ) ) {
			$both_provider++;
		}
	}
	remove_filter( 'pre_http_request', $stub, 10 );

	foreach ( $was as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
			continue;
		}
		update_option( $name, $value, false );
	}
	$back = true;
	foreach ( $was as $name => $value ) {
		if ( get_option( $name, null ) !== $value ) {
			$back = false;
		}
	}

	abh_test_physical_json(
		array(
			'cascade_rows'     => count( $rows ),
			'cascade_formats'  => $formats,
			'briefed'          => false !== strpos( $cascade_user, 'Already on file' ),
			'brief_row'        => false !== strpos( $cascade_user, "\n- DVD · " ),
			'brief_upc'        => false !== strpos( $cascade_user, 'UPC 012345678905' ),
			'brief_source'     => false !== strpos( $cascade_user, 'UPCMDB' ),
			'brief_no_barcode' => false === strpos( $cascade_user, 'no barcode' ),
			'brief_missing'    => false !== strpos( $cascade_user, 'Formats with nothing on file: 4K UHD, Blu-ray.' ),
			'brief_after_film' => strpos( $cascade_user, 'Title: ABH Playwright Brief Probe' ) < strpos( $cascade_user, 'Already on file' ),
			'brief_ends_json'  => 'Search first. Return JSON only.' === substr( $cascade_user, -strlen( 'Search first. Return JSON only.' ) ),
			'system_clean'     => false === strpos( $cascade_sys, 'Already on file' ),
			'alone_requests'   => $alone_requests,
			'alone_rows'       => is_array( $alone ) ? count( $alone ) : 0,
			'alone_briefed'    => false !== strpos( $alone_user, 'Already on file' ),
			'alone_catalogs'   => $catalog_calls,
			'both_catalogs'    => $both_catalogs,
			'both_provider'    => $both_provider,
			'both_rows'        => is_array( $both ) ? count( $both ) : 0,
			'settings_back'    => $back,
		)
	);
	return;
}

/**
 * A barcode a provider names is looked up, and the database that answers it is
 * what the row keeps.
 *
 * The provider leg never sees the film (a real search only ever returns rows for
 * the film it was asked about), so the stub answers the code with a Kino Lorber
 * Blu-ray whose own text says 2019, and the row a provider wrote says 1994: the
 * year the film came out. What the databases say about the code wins, and the
 * row beside it, which named no code, is left alone. With no database set up,
 * nothing is asked and the provider's own reading stands.
 */
if ( $action === 'barcode' ) {
	$barcode = '012345678905';
	$facts   = array( 'title' => 'ABH Playwright Barcode', 'year' => 1994 );
	$rows    = array(
		array(
			'format'  => 'blu-ray',
			'label'   => 'Kino',
			'year'    => '1994',
			'country' => '',
			'region'  => '',
			'upc'     => $barcode,
			'note'    => 'ABH play barcode',
		),
		array(
			'format' => 'vhs',
			'label'  => '',
			'year'   => '1998',
			'upc'    => '',
		),
	);
	$calls  = 0;
	$lookup = '';
	$stub   = function ( $preempt, $args, $url ) use ( &$calls, &$lookup, $barcode ) {
		$url = (string) $url;
		if ( false === strpos( $url, 'api.upcitemdb.com' ) ) {
			return $preempt;
		}
		$calls++;
		$lookup = $url;
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode(
				array(
					'code'  => 'OK',
					'total' => 1,
					'items' => array(
						array(
							'title'       => 'ABH Playwright Barcode Blu-ray',
							'brand'       => 'Kino Lorber',
							'upc'         => $barcode,
							'category'    => 'Movies & TV > Blu-ray',
							'description' => 'United States, Region A, 2019, 2 Discs',
						),
					),
				)
			),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	};

	// A cached answer would read as a database that was never asked, so the code's
	// own cache entry is cleared before the request is counted.
	delete_transient( abh_upcitemdb_cache_key( 'lookup:' . $barcode ) );

	$snapshot = get_option( 'abh_physical_catalogs', null );
	update_option(
		'abh_physical_catalogs',
		abh_physical_catalog_entries_from_post(
			array(
				'a1' => array(
					'provider' => 'upcitemdb',
					'key'      => 'ABHPLAYWRIGHTBARCODEKEY00000001',
					'enabled'  => '1',
				),
			),
			array()
		),
		false
	);
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$confirmed = abh_physical_upc_confirmed_rows( $rows, $facts );
	remove_filter( 'pre_http_request', $stub, 10 );
	$asked        = $calls;
	$asked_lookup = $lookup;
	delete_transient( abh_upcitemdb_cache_key( 'lookup:' . $barcode ) );

	// The code is the only thing that is asked about: a row that named nothing has
	// nothing to check, so it is not looked up, and its own reading stands. The
	// catalog is left saved here — UPCitemdb answers on a blank key, so clearing
	// the list would change nothing — which is what makes this ask count the one
	// thing this rule is about.
	$calls = 0;
	$lookup = '';
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$unasked = abh_physical_upc_confirmed_rows( array( $rows[1] ), $facts );
	remove_filter( 'pre_http_request', $stub, 10 );
	$bare        = $calls;
	$blind_lookup = $lookup;
	delete_transient( abh_upcitemdb_cache_key( 'lookup:' . $barcode ) );
	if ( is_array( $snapshot ) && $snapshot ) {
		update_option( 'abh_physical_catalogs', $snapshot, false );
	} else {
		delete_option( 'abh_physical_catalogs' );
	}

	$row = isset( $confirmed[0] ) && is_array( $confirmed[0] ) ? $confirmed[0] : array();
	$off = isset( $unasked[0] ) && is_array( $unasked[0] ) ? $unasked[0] : array();

	abh_test_physical_json(
		array(
			'asked'          => $asked,
			'lookup_path'    => false !== strpos( $asked_lookup, 'lookup?' ),
			'lookup_code'    => false !== strpos( $asked_lookup, 'upc=' . $barcode ),
			'year'           => isset( $row['year'] ) ? (string) $row['year'] : '',
			'country'        => isset( $row['country'] ) ? (string) $row['country'] : '',
			'label'          => isset( $row['label'] ) ? (string) $row['label'] : '',
			'upc'            => isset( $row['upc'] ) ? (string) $row['upc'] : '',
			'region_read'    => in_array( isset( $row['region'] ) ? (string) $row['region'] : '', array( 'bd-a', 'A' ), true ),
			'format'         => isset( $row['format'] ) ? (string) $row['format'] : '',
			'note_kept'      => isset( $row['note'] ) ? (string) $row['note'] : '',
			'beside_year'    => isset( $confirmed[1]['year'] ) ? (string) $confirmed[1]['year'] : '',
			'rows'           => count( $confirmed ),
			'asked_blind'    => $bare,
			'blind_url'      => $blind_lookup,
			'off_year'       => isset( $off['year'] ) ? (string) $off['year'] : '',
			'restored'       => get_option( 'abh_physical_catalogs', null ) === $snapshot,
		)
	);
	return;
}

if ( $action === 'release-order' ) {
	// The rule itself is pinned in the offline meter. This reads the list the
	// page prints — abh_disc_query(), in the order the markup loops over — and
	// checks the invariants off the result rather than against the comparator's
	// own answer: filing years never step back up the list, a dated row wins its
	// own year against an undated one, and within a year the format ranked 4K,
	// Blu-ray, DVD, VHS, Betamax, LaserDisc, other. The row's filing year is the
	// year it carries, or the year its format began when it carries none, which
	// is what stops a Blu-ray being listed behind a 1997 LaserDisc.
	$checked    = 0;
	$same_year  = 0;
	$undated    = 0;
	$violations = 0;
	$above      = 0;
	$lifted     = '';
	$lift_order = array();
	$sample     = array();
	$widest     = 0;
	foreach ( abh_movies_with_editions() as $movie_id ) {
		$discs = abh_disc_query( $movie_id );
		if ( count( $discs ) < 2 ) {
			continue;
		}
		$checked++;
		$prev = null;
		$read = array();
		foreach ( $discs as $disc ) {
			$format  = (string) abh_disc_meta( $disc->ID, 'abh_disc_format' );
			$year    = (int) abh_disc_meta( $disc->ID, 'abh_disc_year' );
			$guessed = $year < 1;
			$filed   = $guessed ? abh_disc_format_shelf_year( $format ) : $year;
			$rank    = abh_disc_format_rank( $format );
			$read[]  = $year . ':' . $format;
			if ( $prev !== null ) {
				if ( $filed > $prev['filed'] ) {
					$violations++; // a newer filing after an older one
				} elseif ( $filed === $prev['filed'] ) {
					if ( $prev['guessed'] > $guessed ) {
						$violations++; // an undated row ahead of a dated one
					} elseif ( $prev['guessed'] === $guessed && $rank < $prev['rank'] ) {
						$violations++; // the vintage format ahead of the modern one
					}
					if ( $guessed && $prev['guessed'] ) {
						$undated++;
					} else {
						$same_year++;
					}
				}
				if ( $prev['guessed'] && ! $guessed && $prev['filed'] > $year ) {
					// The case that started this: a format with no year filed
					// above a dated row older than the year the format began.
					$above++;
					if ( '' === $lifted ) {
						$lifted     = get_the_title( $movie_id );
						$lift_order = $read;
					}
				}
			}
			$prev = array(
				'filed'   => $filed,
				'guessed' => $guessed,
				'rank'    => $rank,
			);
		}
		if ( count( $discs ) > $widest ) {
			$widest = count( $discs );
			$sample = $read;
		}
	}
	abh_test_physical_json(
		array(
			'movies'     => $checked,
			'same_year'  => $same_year,
			'undated'    => $undated,
			'above'      => $above,
			'lifted'     => $lifted,
			'lift_order' => $lift_order,
			'violations' => $violations,
			'sample'     => $sample,
		)
	);
	return;
}

if ( $action === 'set' ) {
	// A box set is one object and one row per film it holds. This action makes
	// the row on one film, shares it onto a second, checks that the second film's
	// page says which set the row belongs to, edits the first and checks the
	// second followed, then clears the name and checks the set came apart again.
	// The barcode is one no product has, so a run that died mid-way can be swept
	// by it and can never be mistaken for a real box.
	$test_upc = '999999999999';
	$test_key = 'upc:' . abh_disc_upc_key( $test_upc );
	$set_name = 'ABH Playwright Set';
	$cleanup  = array();
	foreach ( abh_disc_set_rows( $test_key ) as $stale ) {
		wp_delete_post( (int) $stale, true );
	}
	$films = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 120,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$empty = array();
	foreach ( (array) $films as $film_id ) {
		$film_id = (int) $film_id;
		if ( $film_id < 1 || abh_edition_list( $film_id ) ) {
			continue;
		}
		$empty[] = $film_id;
		if ( count( $empty ) === 2 ) {
			break;
		}
	}
	$pair = $empty;
	if ( count( $pair ) < 2 ) {
		$pair = array_slice( array_map( 'intval', (array) $films ), 0, 2 );
	}
	if ( count( $pair ) < 2 ) {
		abh_test_physical_json( array( 'error' => 'Two published films are needed.' ) );
		return;
	}
	list( $film_a, $film_b ) = $pair;
	$out                     = array(
		'films'       => array( $film_a, $film_b ),
		'film_titles' => array( get_the_title( $film_a ), get_the_title( $film_b ) ),
		'films_were_empty' => count( $empty ) === 2,
	);
	try {
		$fields        = array(
			'format'  => 'blu-ray',
			'country' => 'US',
			'label'   => 'The Criterion Collection',
			'year'    => '2019',
			'upc'     => $test_upc,
			'discs'   => '8 discs',
			'set'     => $set_name,
		);
		$disc_a        = (int) abh_add_edition( $film_a, $fields, array( 'source' => 'staff' ) );
		$cleanup[]     = $disc_a;
		$out['disc_a'] = $disc_a;
		$out['a_set']  = abh_disc_meta( $disc_a, 'abh_disc_set' );
		$out['a_key_is_the_box_code'] = abh_disc_meta( $disc_a, 'abh_disc_set_key' ) === $test_key;

		$share          = abh_edition_share( $disc_a, array( $film_b ) );
		$out['shared']  = count( $share['shared'] );
		$out['skipped'] = $share['skipped'];
		$disc_b         = isset( $share['shared'][0]['disc'] ) ? (int) $share['shared'][0]['disc'] : 0;
		$cleanup[]      = $disc_b;
		$out['disc_b']  = $disc_b;
		$out['b_set']   = $disc_b ? abh_disc_meta( $disc_b, 'abh_disc_set' ) : '';
		$out['b_key_matches']      = $disc_b && abh_disc_meta( $disc_b, 'abh_disc_set_key' ) === $test_key;
		$out['b_upc_key']          = $disc_b ? abh_disc_upc_key( abh_disc_meta( $disc_b, 'abh_disc_upc' ) ) : '';
		$out['b_parent_is_film_b'] = $disc_b ? (int) get_post_field( 'post_parent', $disc_b ) === $film_b : false;
		$out['b_discs']            = $disc_b ? abh_disc_meta( $disc_b, 'abh_disc_discs' ) : '';

		$listed = array();
		foreach ( abh_disc_query( $film_b ) as $row ) {
			$listed[] = (int) $row->ID;
		}
		$out['b_listed'] = in_array( $disc_b, $listed, true );

		// Read the card as a visitor: the CLI may run as any account, and the
		// visitor's markup is the one that must carry no controls.
		$was_user = get_current_user_id();
		wp_set_current_user( 0 );
		$markup                     = abh_disc_markup( $film_b );
		$out['markup_has_set_line'] = false !== strpos( $markup, 'abh-disc-set' );
		$out['markup_set_text']     = false !== strpos( $markup, 'Part of ' . $set_name );
		$out['markup_has_box_upc']  = false !== strpos( $markup, $test_upc );
		// A visitor gets the row alone; a manager gets a pencil and a cross
		// at its right edge, with the words they replaced kept as tooltips.
		$out['markup_guest_has_controls'] = false !== strpos( $markup, 'abh-disc-edit' ) || false !== strpos( $markup, 'abh-disc-remove' );
		$out['markup_guest_row_room']     = false !== strpos( $markup, 'abh-disc-card--manage' );
		$admins                           = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		$staff_id                         = $admins ? (int) $admins[0] : 0;
		$staff_markup                     = '';
		if ( $staff_id ) {
			wp_set_current_user( $staff_id );
			$staff_markup = abh_disc_markup( $film_b );
		}
		wp_set_current_user( $was_user );
		$out['markup_staff_edit_tooltip']   = false !== strpos( $staff_markup, '<summary aria-label="Edit this edition" data-tooltip="Edit this edition">' );
		$out['markup_staff_remove_tooltip'] = false !== strpos( $staff_markup, '<button type="submit" aria-label="Remove this edition" data-tooltip="Remove this edition">' );
		$out['markup_staff_row_room']       = false !== strpos( $staff_markup, 'abh-disc-card--manage' );
		$out['markup_staff_no_words']       = false === strpos( $staff_markup, '<summary>Edit</summary>' ) && false === strpos( $staff_markup, '<button type="submit">Remove</button>' );
		$out['markup_staff_icons']          = 1 === preg_match( '/<summary aria-label="Edit this edition"[^>]*><svg /', $staff_markup )
			&& 1 === preg_match( '/<button type="submit" aria-label="Remove this edition"[^>]*><svg /', $staff_markup );
		// The card says what the disc is, not which account created the row:
		// every imported row would otherwise credit whoever ran the import.
		$out['markup_has_by_line'] = false !== strpos( $markup, 'abh-disc-by' );
		$out['markup_has_added']   = false !== strpos( $markup, ' added ' );

		$edit         = abh_edition_fields_from_post( $disc_a );
		$edit['year'] = '2020';
		$out['edited'] = (int) abh_disc_update( $film_a, $disc_a, $edit );
		$out['a_year_after_edit'] = abh_disc_meta( $disc_a, 'abh_disc_year' );
		$out['b_year_after_edit'] = abh_disc_meta( $disc_b, 'abh_disc_year' );
		$out['b_set_after_edit']  = abh_disc_meta( $disc_b, 'abh_disc_set' );

		$clear        = abh_edition_fields_from_post( $disc_a );
		$clear['set'] = '';
		abh_disc_update( $film_a, $disc_a, $clear );
		$out['a_set_cleared'] = abh_disc_meta( $disc_a, 'abh_disc_set' ) === '';
		$out['b_set_cleared'] = abh_disc_meta( $disc_b, 'abh_disc_set' ) === '';
		$out['b_key_cleared'] = abh_disc_meta( $disc_b, 'abh_disc_set_key' ) === '';
		$out['b_upc_kept']    = abh_disc_meta( $disc_b, 'abh_disc_upc' ) === $test_upc;

		$refuse = abh_edition_share( $disc_a, array( $film_b ) );
		$out['share_without_set_refused'] = isset( $refuse['error'] );
	} finally {
		foreach ( array_filter( $cleanup ) as $disc_id ) {
			wp_delete_post( (int) $disc_id, true );
		}
		$out['cleaned'] = true;
	}
	abh_test_physical_json( $out );
	return;
}

/**
 * The link on each physical-media row: the barcode alone when the row has one,
 * and the row's visible terms plus the film and year when it does not.
 */
if ( $action === 'row-links' ) {
	$movie = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Row Links',
		)
	);
	if ( $movie < 1 ) {
		abh_test_physical_json( array( 'error' => 'Could not create the film.' ) );
		return;
	}
	update_post_meta( $movie, 'cf_movie_name', 'ABH Playwright Row Links' );
	update_post_meta( $movie, 'cf_release_year', '1985' );

	$read_row = function ( $html ) {
		$row = array(
			'linked' => false,
			'href'   => '',
			'query'  => '',
			'text'   => '',
			'target' => false,
		);
		if ( preg_match( '/<p class="abh-disc-main"><a class="abh-disc-link" href="([^"]+)" target="_blank" rel="noopener noreferrer" title="[^"]+">(.*?)<\/a><\/p>/s', $html, $match ) ) {
			$row['linked'] = true;
			$row['href']   = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
			$row['text']   = trim( wp_strip_all_tags( $match[2] ) );
			$row['target'] = false !== strpos( $html, 'target="_blank" rel="noopener noreferrer"' );
			$query         = wp_parse_url( $row['href'], PHP_URL_QUERY );
			parse_str( (string) $query, $args );
			$row['query'] = isset( $args['q'] ) ? (string) $args['q'] : '';
		}
		return $row;
	};

	$cleanup = array();
	$out     = array(
		'movie' => $movie,
		'title' => 'ABH Playwright Row Links',
		'year'  => '1985',
	);
	try {
		$with_code = (int) abh_add_edition(
			$movie,
			array(
				'format'  => 'uhd',
				'country' => 'US',
				'region'  => 'bd-a',
				'label'   => 'Arrow Video',
				'year'    => '2020',
				'upc'     => '760137275985',
			),
			array( 'source' => 'staff' )
		);
		$cleanup[] = $with_code;

		$without_code = (int) abh_add_edition(
			$movie,
			array(
				'format'  => 'dvd',
				'country' => 'US',
				'region'  => 'free',
				'label'   => 'Euro Video',
				'year'    => '2015',
				'discs'   => '2 discs',
			),
			array( 'source' => 'staff' )
		);
		$cleanup[] = $without_code;

		$with_html    = $with_code ? abh_disc_card_html( get_post( $with_code ), $movie ) : '';
		$without_html = $without_code ? abh_disc_card_html( get_post( $without_code ), $movie ) : '';

		$out['with']    = $read_row( $with_html );
		$out['without'] = $read_row( $without_html );

		$out['with_query_is_code'] = '760137275985' === $out['with']['query'];
		$out['with_text_has_upc']  = false !== strpos( $out['with']['text'], 'UPC 760137275985' );
		$out['without_query']      = $out['without']['query'];
		$out['without_query_is_row_terms'] = 'DVD 2 discs Euro Video United States Region free 2015 ABH Playwright Row Links 1985' === $out['without']['query'];
		$out['one_link_per_row']   = 1 === substr_count( $with_html, '<a ' ) && 1 === substr_count( $without_html, '<a ' );
		$out['both_rows_linked']   = $out['with']['linked'] && $out['without']['linked'];
	} finally {
		foreach ( array_filter( $cleanup ) as $disc_id ) {
			wp_delete_post( (int) $disc_id, true );
		}
		wp_delete_post( $movie, true );
		$out['cleaned'] = ! get_post( $movie );
	}
	abh_test_physical_json( $out );
	return;
}

/**
 * The film page's More editions fold, and when it should not be there at all.
 *
 * The fold earns its place by hiding a third edition (or the link to earlier
 * ones). With one or two editions there is nothing behind it, so the toolbar
 * stands in the open: a guest reads the join prompt to help build the collection
 * without opening anything, and a member sees Add an edition as the summary of
 * its own disclosure rather than a second one wrapped round it.
 *
 * The rows are modern formats only, so no obsolete VHS row drags the eBay
 * earlier-editions link in and gives the fold something to hide before the
 * third edition arrives.
 */
if ( $action === 'fold' ) {
	$movie = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Fold',
		)
	);
	if ( $movie < 1 ) {
		abh_test_physical_json( array( 'error' => 'Could not create the film.' ) );
		return;
	}
	update_post_meta( $movie, 'cf_movie_name', 'ABH Playwright Fold' );
	update_post_meta( $movie, 'cf_release_year', '1994' );

	$read = static function () use ( $movie ) {
		$html = abh_disc_markup( $movie );
		// The manage class rides along on a card for a signed-in editor, so the
		// needle stops before the closing quote.
		$card = '<div class="abh-disc-card';
		$cut  = strpos( $html, '<details class="abh-disc-more"' );
		$open = false === $cut ? $html : substr( $html, 0, $cut );
		$rest = false === $cut ? '' : substr( $html, $cut );
		return array(
			'fold'     => false !== $cut,
			'shown'    => substr_count( $open, $card ),
			'folded'   => substr_count( $rest, $card ),
			'login'    => false !== strpos( $html, 'Join free and help us build the collection.</a>' ),
			'add_link' => false !== strpos( $html, '<summary>Add an edition</summary>' ),
			'empty'    => false !== strpos( $html, 'abh-discs-empty' ),
		);
	};

	$cleanup = array();
	$out     = array( 'movie' => $movie );
	$was     = get_current_user_id();
	$token   = (string) time();
	$admins  = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	$staff   = $admins ? (int) $admins[0] : 0;
	try {
		wp_set_current_user( 0 );
		$out['none'] = $read();

		// No barcodes: the catalog number carries the identity, so a run can
		// never collide with a real product's row and still cleans up after
		// itself if it dies mid-way.
		$rows = array(
			array(
				'format'         => 'blu-ray',
				'country'        => 'GB',
				'region'         => 'b',
				'label'          => 'Second Sight',
				'year'           => '2021',
				'catalog_number' => 'ABHFOLD1' . $token,
			),
			array(
				'format'         => 'dvd',
				'country'        => 'US',
				'region'         => '1',
				'label'          => 'Kino Lorber',
				'year'           => '2016',
				'catalog_number' => 'ABHFOLD2' . $token,
			),
			array(
				'format'         => 'dvd',
				'country'        => 'DE',
				'region'         => '2',
				'label'          => 'Camera Obscura',
				'year'           => '2008',
				'catalog_number' => 'ABHFOLD3' . $token,
			),
		);
		$steps = array( 'one', 'two', 'three' );
		foreach ( $rows as $index => $row ) {
			$cleanup[]               = (int) abh_add_edition( $movie, $row, array( 'source' => 'staff' ) );
			$out[ $steps[ $index ] ] = $read();
			// The editor's view at the same two editions, before the third
			// arrives and the fold is legitimately there.
			if ( 1 === $index && $staff ) {
				wp_set_current_user( $staff );
				$out['two_member'] = $read();
				wp_set_current_user( 0 );
			}
		}
	} finally {
		wp_set_current_user( $was );
		foreach ( array_filter( $cleanup ) as $disc_id ) {
			wp_delete_post( (int) $disc_id, true );
		}
		wp_delete_post( $movie, true );
		$out['cleaned'] = ! get_post( $movie );
	}
	abh_test_physical_json( $out );
	return;
}

/**
 * Provenance on an edition: which catalog answered, the page it read, and how
 * all three keys survive the ways a row is written.
 *
 * The move is the same in every case: the first reading is kept, and a later
 * save only fills what was blank. A search's row reaches the editor with the
 * catalog and page beside its fields, the editor posts them back as hidden
 * inputs, and the save path reads them without ever treating them as fields.
 */
if ( $action === 'edition-provenance' ) {
	$out   = array();
	$movie = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Provenance',
		)
	);
	$url      = 'https://www.upcitemdb.com/upc/012345678905';
	$disc     = 0;
	$second   = 0;
	try {
		$row  = array(
			'format'      => 'blu-ray',
			'label'       => 'Kino Lorber',
			'year'        => '2019',
			'upc'         => '012345678905',
			'provider'    => 'upcitemdb',
			'source_url'  => $url,
			'source_name' => 'Kino Lorber: ABH Playwright Provenance',
		);
		$disc = (int) abh_add_edition( $movie, $row, array( 'source' => 'staff' ) );
		$out['disc']        = $disc;
		$out['provider']    = $disc ? abh_disc_meta( $disc, 'abh_disc_provider' ) : '';
		$out['source_url']  = $disc ? abh_disc_meta( $disc, 'abh_disc_source_url' ) : '';
		$out['source_name'] = $disc ? abh_disc_meta( $disc, 'abh_disc_source_name' ) : '';

		$rows                = abh_edition_rows_for_movie( $movie );
		$first               = $rows ? $rows[0] : array();
		$out['row_provider'] = isset( $first['provider'] ) ? $first['provider'] : '';
		$out['row_url']      = isset( $first['source_url'] ) ? $first['source_url'] : '';
		$out['row_label']    = isset( $first['source_label'] ) ? $first['source_label'] : '';

		$html              = abh_edition_admin_row_html( $first, 0 );
		$out['html_link']  = false !== strpos( $html, 'href="' . $url . '"' );
		$out['html_label'] = false !== strpos( $html, '>UPCitemdb</a>' );
		$out['html_page']  = false !== strpos( $html, 'Kino Lorber: ABH Playwright Provenance' );
		$out['html_hidden'] = false !== strpos( $html, 'name="abh_editions[0][provider]"' )
			&& false !== strpos( $html, 'name="abh_editions[0][source_url]"' )
			&& false !== strpos( $html, 'name="abh_editions[0][source_name]"' );

		// A later catalog that agrees does not become the row's origin.
		$again   = array(
			'format'     => 'blu-ray',
			'label'      => 'Kino Lorber',
			'year'       => '2019',
			'upc'        => '012345678905',
			'provider'   => 'ebay',
			'source_url' => 'https://www.ebay.com/itm/1234567890',
		);
		$merged  = (int) abh_add_edition( $movie, $again, array( 'source' => 'staff' ) );
		$out['merged_into_first'] = $merged === $disc;
		$out['provider_kept']     = $merged && abh_disc_meta( $merged, 'abh_disc_provider' ) === 'upcitemdb';
		$out['url_kept']          = $merged && abh_disc_meta( $merged, 'abh_disc_source_url' ) === $url;

		// An edit is a new year, not a new source.
		$edit        = abh_edition_fields_from_post( $disc );
		$edit['year'] = '2020';
		$out['edited']        = (int) abh_disc_update( $movie, $disc, $edit );
		$out['provider_after_edit'] = abh_disc_meta( $disc, 'abh_disc_provider' );
		$out['url_after_edit']      = abh_disc_meta( $disc, 'abh_disc_source_url' );

		// The row a search answers with, the way the editor posts it back, and
		// the row the save path builds from that post.
		$posted = array(
			array(
				'id'          => $disc,
				'format'      => 'blu-ray',
				'label'       => 'Kino Lorber',
				'year'        => '2021',
				'upc'         => '012345678905',
				'provider'    => 'upcitemdb',
				'source_url'  => $url,
				'source_name' => 'Kino Lorber: ABH Playwright Provenance',
			),
			array(
				'id'          => 0,
				'format'      => 'dvd',
				'label'       => 'Kino Lorber',
				'year'        => '2004',
				'upc'         => '012345678912',
				'provider'    => 'deepseek',
				'source_url'  => 'https://www.blu-ray.com/dvd/ABH-Playwright-Provenance-DVD/654321/',
				'source_name' => 'ABH Playwright Provenance DVD',
			),
		);
		$request = abh_edition_rows_from_request( $posted );
		$out['posted_rows']     = count( $request );
		$out['posted_provider'] = isset( $request[1]['provider'] ) ? $request[1]['provider'] : '';
		$out['posted_url']      = isset( $request[1]['source_url'] ) ? $request[1]['source_url'] : '';
		$saved                  = abh_save_movie_editions( $movie, $request );
		$out['saved']           = (int) $saved;
		foreach ( abh_edition_list( $movie ) as $post ) {
			if ( (int) $post->ID !== (int) $disc ) {
				$second = (int) $post->ID;
			}
		}
		$out['second_disc']       = $second;
		$out['second_provider']   = $second ? abh_disc_meta( $second, 'abh_disc_provider' ) : '';
		$out['second_url']        = $second ? abh_disc_meta( $second, 'abh_disc_source_url' ) : '';
		$out['second_label']      = $second ? abh_disc_provider_label( abh_disc_meta( $second, 'abh_disc_provider' ) ) : '';

		// A page that is not a web page is not a link, and a provider with no
		// page still names itself.
		$out['javascript_dropped'] = abh_disc_source_url( 'javascript:alert(1)' ) === '';
		$out['ftp_dropped']        = abh_disc_source_url( 'ftp://example.com/x' ) === '';
		$labels                    = array();
		foreach ( array( 'upcmdb', 'upcitemdb', 'ebay', 'orbit', 'orbit_snapshot', 'deepseek', 'claude' ) as $slug ) {
			$labels[ $slug ] = abh_disc_provider_label( $slug );
		}
		$out['labels'] = $labels;
	} finally {
		foreach ( array_filter( array( $disc, $second ) ) as $disc_id ) {
			wp_delete_post( (int) $disc_id, true );
		}
		if ( $movie > 0 ) {
			wp_delete_post( $movie, true );
		}
		$out['cleaned'] = true;
	}
	abh_test_physical_json( $out );
	return;
}

/**
 * A disc search's receipt is kept on the film.
 *
 * The panel draws the pages a search read from the answer itself, and the film
 * keeps them: the same list, cleaned, with the provider and the search's own
 * time. What is pinned here is the record's shape, the two ways it is left alone
 * — a search that read nothing, and a film with no receipt at all — the cap, and
 * the markup both panels render when they are opened fresh.
 */
if ( $action === 'search-receipt' ) {
	$out   = array();
	$movie = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Search Receipt',
		)
	);
	$other = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright No Receipt',
		)
	);
	$pages = array(
		array(
			'url'   => 'https://en.wikipedia.org/wiki/Gymkata',
			'title' => 'Gymkata - Wikipedia',
			'host'  => 'en.wikipedia.org',
		),
		array(
			'url'   => 'https://www.blu-ray.com/movies/ABH-Playwright-Receipt/111/',
			'title' => 'ABH Playwright Receipt Blu-ray',
			'host'  => 'www.blu-ray.com',
		),
		// The same page with a tracking query and a fragment is the page already
		// in the list, and a page that is not a web page is not a page.
		array(
			'url'   => 'https://en.wikipedia.org/wiki/Gymkata?utm_source=deepseek#Cast',
			'title' => 'Gymkata again',
		),
		array(
			'url'   => 'javascript:alert(1)',
			'title' => 'Not a page',
		),
	);
	try {
		$out['stored']       = abh_edition_search_receipt_store( $movie, $pages, 'deepseek' );
		$record              = abh_edition_search_receipt( $movie );
		$out['count']        = isset( $record['sources'] ) ? count( $record['sources'] ) : 0;
		$out['provider']     = isset( $record['provider'] ) ? $record['provider'] : '';
		$out['dated']        = ! empty( $record['at'] );
		$out['first_url']    = isset( $record['sources'][0]['url'] ) ? $record['sources'][0]['url'] : '';
		$out['first_host']   = isset( $record['sources'][0]['host'] ) ? $record['sources'][0]['host'] : '';
		$out['second_title'] = isset( $record['sources'][1]['title'] ) ? $record['sources'][1]['title'] : '';
		$note                = abh_edition_search_receipt_note( $record );
		$out['note_head']    = false !== strpos( $note, 'DeepSeek search read 2 pages on ' );
		$out['note_colon']   = ':' === substr( $note, -1 );
		// The receipt is drawn from meta, so a panel opened later still has it,
		// and a film with none keeps its box hidden and empty.
		$html                 = abh_edition_search_receipt_html( $movie );
		$out['html_link']     = false !== strpos( $html, 'href="https://en.wikipedia.org/wiki/Gymkata"' );
		$out['html_title']    = false !== strpos( $html, '>Gymkata - Wikipedia</a>' );
		$out['html_blank']    = false !== strpos( $html, 'target="_blank"' );
		$out['html_dated']    = false !== strpos( $html, ' on ' );
		$editor               = abh_edition_admin_editor_html( array(), $movie );
		$out['editor_shown']  = false !== strpos( $editor, '<div id="abh_edition_sources"><span id="abh_edition_sources_list"><strong>' );
		$out['editor_link']   = false !== strpos( $editor, 'href="https://www.blu-ray.com/movies/ABH-Playwright-Receipt/111/"' );
		$empty_editor         = abh_edition_admin_editor_html( array(), $other );
		$out['editor_hidden'] = false !== strpos( $empty_editor, '<div id="abh_edition_sources" hidden><span id="abh_edition_sources_list"></span></div>' );
		$out['no_receipt']    = abh_edition_search_receipt( $other ) === array() && '' === abh_edition_search_receipt_html( $other );
		// A search that read no pages writes nothing and leaves the dated receipt
		// standing, provider and all.
		$out['empty_store']   = abh_edition_search_receipt_store( $movie, array(), 'claude' );
		$kept                 = abh_edition_search_receipt( $movie );
		$out['kept_count']    = isset( $kept['sources'] ) ? count( $kept['sources'] ) : 0;
		$out['kept_provider'] = isset( $kept['provider'] ) ? $kept['provider'] : '';
		// A later search that read a page replaces it, with its own provider.
		$out['replaced']     = abh_edition_search_receipt_store( $movie, array( array( 'url' => 'https://www.ebay.com/itm/1234567890', 'title' => 'eBay listing' ) ), 'claude' );
		$new                 = abh_edition_search_receipt( $movie );
		$out['new_count']    = isset( $new['sources'] ) ? count( $new['sources'] ) : 0;
		$out['new_provider'] = isset( $new['provider'] ) ? $new['provider'] : '';
		$out['new_note']     = 0 === strpos( abh_edition_search_receipt_note( $new ), 'Claude search read 1 page on ' );
		// The cap is the disc search's own: a search reads more pages in one go
		// than a fact check does.
		$many = array();
		for ( $i = 0; $i < abh_edition_search_receipt_limit() + 5; $i++ ) {
			$many[] = array( 'url' => 'https://example.com/page/' . $i, 'title' => 'Page ' . $i );
		}
		abh_edition_search_receipt_store( $movie, $many, 'deepseek' );
		$capped         = abh_edition_search_receipt( $movie );
		$out['limit']   = abh_edition_search_receipt_limit();
		$out['capped']  = isset( $capped['sources'] ) ? count( $capped['sources'] ) : 0;
		$out['writeup'] = abh_writeup_sources_limit();
		// With no film to hang a receipt on, nothing is stored.
		$out['no_film'] = abh_edition_search_receipt_store( 0, $pages, 'deepseek' );
	} finally {
		foreach ( array_filter( array( $movie, $other ) ) as $movie_id ) {
			wp_delete_post( (int) $movie_id, true );
		}
		$out['cleaned'] = true;
	}
	abh_test_physical_json( $out );
	return;
}

/**
 * The edition schema: catalog numbers, release relationships, and verification.
 *
 * Two Indicator pressings from the same label in consecutive years used to be
 * the example a flat row could not carry. The test writes two rows that differ
 * only by catalog number and edition role, proves the dedupe layer keeps them
 * apart, then proves a verified row survives a later catalog-shaped update.
 */
if ( $action === 'schema' ) {
	$out = array();
	$movie = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Schema',
		)
	);
	if ( $movie < 1 ) {
		abh_test_physical_json( array( 'error' => 'Could not create the film.' ) );
		return;
	}
	$made = array();
	try {
		$base = array(
			'format'         => 'blu-ray',
			'country'        => 'GB',
			'label'          => 'ABH Playwright Schema',
			'year'           => '2020',
			'upc'            => '',
			'catalog_number' => 'PHILTD001',
			'edition_type'   => 'original',
			'limited'        => '1',
			'run_size'       => '3000',
			'transfer'       => 'New 4K restoration from the original camera negative',
			'mastering'      => 'O CN scan, 4K restoration',
			'cut'            => 'Theatrical cut',
			'runtime'        => '134',
			'set'            => '',
		);
		$reissue = array_merge(
			$base,
			array(
				'year'           => '2021',
				'catalog_number' => 'PHILTD002',
				'edition_type'   => 'reissue',
				'run_size'       => '5000',
				'transfer'       => 'Existing 4K master',
			)
		);
		$out['schema_rows'] = array(
			'catalog_number' => abh_disc_catalog_number( ' PHILTD 001 ' ),
			'catalog_key'    => abh_disc_catalog_key( 'philtd-001' ),
			'limited'        => abh_disc_limited_flag( true ),
			'run_size'       => abh_disc_run_size( '3,000' ),
			'runtime'        => abh_disc_runtime_minutes( '134 min' ),
			'edition_type'   => abh_disc_edition_type_key( 're-release' ),
		);
		$out['verified_needs_trail'] = abh_disc_verification( array( 'verification' => 'verified' ) );
		$out['different_catalog'] = ! abh_edition_likely_duplicate( $base, $reissue );
		$out['same_catalog']      = abh_edition_likely_duplicate( $base, array_merge( $base, array( 'year' => '2022' ) ) );
		$out['role_differs']      = ! abh_edition_likely_duplicate(
			array_merge( $base, array( 'catalog_number' => '' ) ),
			array_merge( $reissue, array( 'catalog_number' => '' ) )
		);
		$out['transfer_differs']  = ! abh_edition_likely_duplicate(
			$base,
			array_merge( $base, array( 'catalog_number' => '', 'transfer' => 'Different 2K master' ) )
		);
		$out['catalog_set_key'] = abh_disc_set_key(
			array(
				'set'            => 'ABH Playwright Box',
				'upc'            => '',
				'catalog_number' => 'BOX-001',
			)
		);
		$out['upc_set_key'] = abh_disc_set_key(
			array(
				'set'            => 'ABH Playwright Box',
				'upc'            => '012345678905',
				'catalog_number' => '',
			)
		);

		$id = (int) abh_add_edition( $movie, $base, array( 'source' => 'staff', 'author' => 0 ) );
		$made[] = $id;
		$out['added'] = $id > 0;
		$out['count_after_first'] = count( abh_edition_list( $movie ) );
		$out['default_state'] = abh_disc_verification_from_post( $id );
		$card = $id ? abh_disc_card_html( get_post( $id ), $movie ) : '';
		$out['card_catalog'] = strpos( $card, 'Cat. PHILTD001' ) !== false;
		$out['card_role'] = strpos( $card, 'Original edition' ) !== false;
		$out['card_limited'] = strpos( $card, 'Limited to 3,000' ) !== false;
		$out['card_unverified'] = strpos( $card, 'Unverified' ) !== false;
		$out['card_no_source'] = strpos( $card, 'No source recorded' ) !== false;

		$verified = array_merge(
			$base,
			array(
				'verification'      => 'verified',
				'verification_url'  => 'https://www.blu-ray.com/movies/ABH-Playwright-Schema/123/',
				'verification_note' => 'Checked against the label page and a copy in hand.',
			)
		);
		abh_disc_update( $movie, $id, $verified );
		$out['verified_state'] = abh_disc_verification_from_post( $id );
		$verified_card = abh_disc_card_html( get_post( $id ), $movie );
		// The state and its trail are kept on the row, but the public card no
		// longer prints either one while the trust line is held back.
		$out['verified_card'] = strpos( $verified_card, 'Verified' ) !== false && strpos( $verified_card, 'blu-ray.com' ) !== false;

		// A search-shaped update has no verification keys. It must not turn the
		// human claim back into the catalog's default.
		abh_disc_update( $movie, $id, $base );
		$out['preserved_state'] = abh_disc_verification_from_post( $id );

		// The search panel restores the saved row before a save. That copy must
		// carry the verified state too, or a search would silently withdraw it.
		$annotated = abh_edition_annotate_search( $movie, array( $base ) );
		$out['annotated_saved_state'] = isset( $annotated[0]['saved']['verification'] )
			? $annotated[0]['saved']['verification']
			: '';

		// A row posted from the staff editor carries the verification_* keys.
		// They must survive the request sanitizer and reach the row.
		$posted = abh_edition_rows_from_request(
			array(
				array_merge(
					$base,
					array(
						'id'                => $id,
						'verification'      => 'disputed',
						'verification_note' => 'The label disputes this catalog number.',
					)
				),
			)
		);
		abh_disc_update( $movie, $id, $posted[0] );
		$out['posted_state'] = abh_disc_verification_from_post( $id );

		$id2 = (int) abh_add_edition( $movie, $reissue, array( 'source' => 'staff', 'author' => 0 ) );
		$made[] = $id2;
		$out['second_added'] = $id2 > 0 && $id2 !== $id;
		$out['count_after_second'] = count( abh_edition_list( $movie ) );
		$out['two_indicators'] = $out['second_added'] && $out['count_after_second'] === 2;
		$out['second_catalog'] = abh_disc_meta( $id2, 'abh_disc_catalog_number' );
		$out['second_type'] = abh_disc_meta( $id2, 'abh_disc_edition_type' );

		$admin = abh_edition_admin_row_html(
			array_merge(
				abh_edition_fields_from_post( $id ),
				abh_disc_verification_from_post( $id )
			),
			0
		);
		$out['admin_fields'] = strpos( $admin, '[catalog_number]' ) !== false
			&& strpos( $admin, '[edition_type]' ) !== false
			&& strpos( $admin, '[verification]' ) !== false
			&& strpos( $admin, '[verification_url]' ) !== false;
	} finally {
		foreach ( $made as $made_id ) {
			if ( $made_id > 0 ) {
				wp_delete_post( (int) $made_id, true );
			}
		}
		wp_delete_post( $movie, true );
		$out['cleaned'] = true;
	}
	abh_test_physical_json( $out );
	return;
}

/**
 * A film already carrying a search receipt, for the two panels to open.
 *
 * The receipt is written the way a search writes it, and the film is left in
 * place for the browser to load: `receipt-drop` takes it away again, from the
 * id kept in an option so an aborted run cannot leave the film behind.
 */
if ( $action === 'receipt-panel' ) {
	$was = (int) get_option( 'abh_playwright_receipt_movie', 0 );
	if ( $was > 0 ) {
		wp_delete_post( $was, true );
		delete_option( 'abh_playwright_receipt_movie' );
	}
	$movie = (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => 'ABH Playwright Receipt Panel',
		)
	);
	if ( $movie < 1 ) {
		abh_test_physical_json( array( 'error' => 'Could not create the film.' ) );
		return;
	}
	update_option( 'abh_playwright_receipt_movie', $movie, false );
	$stored = abh_edition_search_receipt_store(
		$movie,
		array(
			array(
				'url'   => 'https://en.wikipedia.org/wiki/Gymkata',
				'title' => 'Gymkata - Wikipedia',
			),
			array(
				'url'   => 'https://www.blu-ray.com/movies/ABH-Playwright-Receipt/111/',
				'title' => 'ABH Playwright Receipt Blu-ray',
			),
		),
		'deepseek'
	);
	abh_test_physical_json(
		array(
			'id'     => $movie,
			'stored' => (bool) $stored,
			'note'   => abh_edition_search_receipt_note( abh_edition_search_receipt( $movie ) ),
		)
	);
	return;
}

if ( $action === 'receipt-drop' ) {
	$movie = (int) get_option( 'abh_playwright_receipt_movie', 0 );
	if ( $movie > 0 ) {
		wp_delete_post( $movie, true );
	}
	delete_option( 'abh_playwright_receipt_movie' );
	abh_test_physical_json(
		array(
			'dropped' => $movie,
			'gone'    => $movie > 0 && ! get_post( $movie ),
		)
	);
	return;
}

abh_test_physical_json( array( 'error' => 'Unknown action.' ) );
