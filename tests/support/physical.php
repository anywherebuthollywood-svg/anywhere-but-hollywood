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

if ( $action === 'snapshot' ) {
	update_option( 'abh_playwright_physical_queue', abh_physical_empty_queue_get(), false );
	$quota = abh_physical_quota_alert_get();
	update_option( 'abh_playwright_physical_quota', $quota ? $quota : array(), false );
	$last = get_option( 'abh_physical_refresh_last', array() );
	update_option( 'abh_playwright_physical_last', is_array( $last ) ? $last : array(), false );
	abh_test_physical_json( array( 'ok' => true ) );
	return;
}

if ( $action === 'cleanup' ) {
	abh_test_physical_restore_queue();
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

abh_test_physical_json( array( 'error' => 'Unknown action.' ) );
