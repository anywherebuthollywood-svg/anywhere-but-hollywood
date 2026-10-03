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

abh_test_physical_json( array( 'error' => 'Unknown action.' ) );
