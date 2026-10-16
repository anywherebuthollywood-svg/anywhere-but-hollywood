<?php
/**
 * Local-only helpers for the administrator Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'ensure';
$login  = 'abhplayadmin';

function abh_test_admin_user() {
	return get_user_by( 'login', 'abhplayadmin' );
}

function abh_test_schedule_movie_slug() {
	return 'abhplay-schedule-pin';
}

function abh_test_golive_stamp_slug() {
	return 'abhplay-golive-stamp';
}

function abh_test_pattern_slot_slug() {
	return 'abhplay-pattern-slot';
}

function abh_test_pattern_slot_movie() {
	$posts = get_posts(
		array(
			'name'           => abh_test_pattern_slot_slug(),
			'post_type'      => 'movie',
			'post_status'    => 'any',
			'posts_per_page' => 1,
		)
	);
	return $posts ? $posts[0] : null;
}

function abh_test_delete_pattern_slot_movie() {
	$post = abh_test_pattern_slot_movie();
	if ( ! $post ) {
		return 0;
	}
	$id = (int) $post->ID;
	delete_post_meta( $id, 'abh_writeup_hold_until' );
	wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $id ) );
	wp_delete_post( $id, true );
	return $id;
}

function abh_test_restore_pattern_clocks( $prev_first, $prev_second ) {
	if ( $prev_first === false ) {
		delete_option( 'abh_writeup_default_time' );
	} else {
		update_option( 'abh_writeup_default_time', $prev_first, false );
	}
	if ( $prev_second === false ) {
		delete_option( 'abh_writeup_default_time_second' );
	} else {
		update_option( 'abh_writeup_default_time_second', $prev_second, false );
	}
}

function abh_test_golive_stamp_movie() {
	$posts = get_posts(
		array(
			'name'           => abh_test_golive_stamp_slug(),
			'post_type'      => 'movie',
			'post_status'    => 'any',
			'posts_per_page' => 1,
		)
	);
	return $posts ? $posts[0] : null;
}

function abh_test_golive_stamp_snapshot_held() {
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
	update_option( 'abh_playwright_golive_snapshot', $snapshot, false );
}

function abh_test_golive_stamp_restore_held() {
	$snapshot = get_option( 'abh_playwright_golive_snapshot', null );
	delete_option( 'abh_playwright_golive_snapshot' );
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

function abh_test_golive_stamp_cleanup() {
	$post = abh_test_golive_stamp_movie();
	if ( $post ) {
		wp_delete_post( (int) $post->ID, true );
	}
	abh_test_golive_stamp_restore_held();
	return array( 'ok' => true, 'deleted' => $post ? (int) $post->ID : 0 );
}

function abh_test_schedule_movie() {
	// 'any' leaves drafts out, and a test that moves the writeup to Draft still
	// has to find the film again — for the check and for cleanup.
	$posts = get_posts(
		array(
			'name'           => abh_test_schedule_movie_slug(),
			'post_type'      => 'movie',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
			'posts_per_page' => 1,
		)
	);
	return $posts ? $posts[0] : null;
}

function abh_test_restore_held_snapshot() {
	$snapshot = get_option( 'abh_playwright_held_snapshot', null );
	if ( ! is_array( $snapshot ) ) {
		return;
	}
	foreach ( $snapshot as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$ts = isset( $row['ts'] ) ? (int) $row['ts'] : 0;
		if ( $id < 1 || $ts < 1 ) {
			continue;
		}
		if ( ! get_post( $id ) ) {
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
	delete_option( 'abh_playwright_held_snapshot' );
}

function abh_test_delete_schedule_movie() {
	$post = abh_test_schedule_movie();
	if ( $post ) {
		$id = (int) $post->ID;
		delete_post_meta( $id, 'abh_writeup_hold_until' );
		wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $id ) );
		wp_delete_post( $id, true );
	}
}

function abh_test_schedule_cleanup() {
	$movie = abh_test_schedule_movie();
	abh_test_delete_schedule_movie();
	abh_test_golive_stamp_cleanup();
	abh_test_delete_pattern_slot_movie();
	abh_test_restore_held_snapshot();
	return array( 'ok' => true, 'deleted' => $movie ? (int) $movie->ID : 0 );
}

if ( $action === 'schedule-cleanup' ) {
	echo "\nABH_JSON:" . wp_json_encode( abh_test_schedule_cleanup() ) . "\n";
	return;
}

if ( $action === 'go-live-stamp-cleanup' ) {
	echo "\nABH_JSON:" . wp_json_encode( abh_test_golive_stamp_cleanup() ) . "\n";
	return;
}

if ( $action === 'go-live-stamp-setup' ) {
	abh_test_golive_stamp_cleanup();
	abh_test_golive_stamp_snapshot_held();

	$title    = 'Playwright Go Live Stamp';
	$movie_id = wp_insert_post(
		array(
			'post_type'    => 'movie',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => abh_test_golive_stamp_slug(),
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $movie_id ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $movie_id->get_error_message() ) ) . "\n";
		return;
	}

	$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$future = ( new DateTimeImmutable( 'now', $tz ) )->modify( '+2 days' )->setTime( 9, 0, 0 );
	$before = $future->getTimestamp();
	update_post_meta( $movie_id, 'abh_editorial', 'Playwright leftover schedule stamp.' );
	update_post_meta( $movie_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO', $before ) );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'         => (int) $movie_id,
			'title'      => $title,
			'today'      => wp_date( 'F j, Y' ),
			'beforeDate' => wp_date( 'F j, Y', $before ),
		)
	) . "\n";
	return;
}

if ( $action === 'go-live-stamp-run' ) {
	$post = abh_test_golive_stamp_movie();
	if ( ! $post ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'missing test movie' ) ) . "\n";
		return;
	}
	abh_writeup_go_live( (int) $post->ID );
	$after    = (string) get_post_meta( $post->ID, 'abh_fb_post_time', true );
	$after_ts = $after !== '' ? strtotime( $after ) : 0;
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'        => (int) $post->ID,
			'today'     => wp_date( 'F j, Y' ),
			'afterDate' => $after_ts ? wp_date( 'F j, Y', $after_ts ) : '',
		)
	) . "\n";
	return;
}

if ( $action === 'schedule-check' ) {
	$post = abh_test_schedule_movie();
	if ( ! $post ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'missing test movie' ) ) . "\n";
		return;
	}
	$hold = (int) get_post_meta( $post->ID, 'abh_writeup_hold_until', true );
	$fb   = (string) get_post_meta( $post->ID, 'abh_fb_post_time', true );
	$fb_ts = $fb !== '' ? strtotime( $fb ) : 0;
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'     => (int) $post->ID,
			'status' => (string) get_post_status( $post->ID ),
			'draft'  => (string) get_post_meta( $post->ID, 'abh_writeup_draft', true ),
			'hold'   => $hold,
			'when'   => $hold ? wp_date( 'Y-m-d\TH:i', $hold ) : '',
			'label'  => $hold ? wp_date( 'D, M j, g:i a', $hold ) : '',
			'fbWhen' => $fb_ts ? wp_date( 'Y-m-d\TH:i', $fb_ts ) : '',
		)
	) . "\n";
	return;
}

if ( $action === 'schedule-lock' ) {
	// A second session editing the film holds the post lock, which is the state
	// the list screen draws as a locked row and the heartbeat reports. Core
	// ignores a lock whose holder has gone, so the holder is a real user here,
	// and it is not the account the tests sign in with: a lock the reader holds
	// themselves is not a lock at all.
	$post = abh_test_schedule_movie();
	if ( ! $post ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'missing test movie' ) ) . "\n";
		return;
	}
	$test_user = abh_test_admin_user();
	$others    = get_users(
		array(
			'role__in' => array( 'administrator', 'editor' ),
			'exclude'  => array( $test_user ? (int) $test_user->ID : 0 ),
			'number'   => 1,
			'fields'   => 'ID',
		)
	);
	$holder    = $others ? (int) $others[0] : 0;
	if ( $holder < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'no second administrator' ) ) . "\n";
		return;
	}
	if ( ! function_exists( 'wp_check_post_lock' ) ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}
	update_post_meta( (int) $post->ID, '_edit_lock', time() . ':' . $holder );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'     => (int) $post->ID,
			'holder' => $holder,
			'check'  => (int) wp_check_post_lock( (int) $post->ID ),
		)
	) . "\n";
	return;
}

if ( $action === 'schedule-unlock' ) {
	// The other session closed the editor: the lock goes with it.
	$post = abh_test_schedule_movie();
	if ( ! $post ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'missing test movie' ) ) . "\n";
		return;
	}
	delete_post_meta( (int) $post->ID, '_edit_lock' );
	if ( ! function_exists( 'wp_check_post_lock' ) ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'    => (int) $post->ID,
			'check' => (int) wp_check_post_lock( (int) $post->ID ),
		)
	) . "\n";
	return;
}

if ( $action === 'schedule-setup' ) {
	abh_test_schedule_cleanup();
	$snapshot = array();
	global $wpdb;
	$held_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value+0 > %d",
			'abh_writeup_hold_until',
			time()
		)
	);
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
	update_option( 'abh_playwright_held_snapshot', $snapshot, false );

	$clock = function_exists( 'abh_writeup_default_clock' ) ? abh_writeup_default_clock() : '09:00';
	$parts = array_map( 'intval', explode( ':', $clock ) );
	$hour  = isset( $parts[0] ) ? $parts[0] : 9;
	$min   = isset( $parts[1] ) ? $parts[1] : 0;
	$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$day   = ( new DateTimeImmutable( 'now', $tz ) )->modify( '+2 days' )->setTime( $hour, $min, 0 );
	$from  = $day->getTimestamp();
	$pin_h = $hour === 0 ? 23 : $hour - 1;
	$pin   = $day->setTime( $pin_h, $min, 0 )->getTimestamp();

	$movie_id = wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'post_title'  => 'Playwright Schedule Pin',
			'post_name'   => abh_test_schedule_movie_slug(),
			'post_content'=> '',
		),
		true
	);
	if ( is_wp_error( $movie_id ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $movie_id->get_error_message() ) ) . "\n";
		return;
	}
	update_post_meta( $movie_id, 'abh_editorial', 'Playwright schedule pin writeup.' );
	update_post_meta( $movie_id, 'abh_writeup_hold_until', $from );
	wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $movie_id ) );
	wp_schedule_single_event( $from, 'abh_writeup_go_live', array( $movie_id ) );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'        => (int) $movie_id,
			'title'     => 'Playwright Schedule Pin',
			'clock'     => $clock,
			'fromWhen'  => wp_date( 'Y-m-d\TH:i', $from ),
			'fromLabel' => wp_date( 'D, M j, g:i a', $from ),
			'fromTs'    => $from,
			'pinWhen'   => wp_date( 'Y-m-d\TH:i', $pin ),
			'pinLabel'  => wp_date( 'D, M j, g:i a', $pin ),
			'pinTs'     => $pin,
		)
	) . "\n";
	return;
}

if ( $action === 'pattern-slot' ) {
	abh_test_delete_pattern_slot_movie();
	if ( ! function_exists( 'abh_writeup_pattern_clocks' ) || ! function_exists( 'abh_writeup_next_free_pattern_slot' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'pattern slot helpers missing.' ) ) . "\n";
		return;
	}
	$prev_first  = get_option( 'abh_writeup_default_time', false );
	$prev_second = get_option( 'abh_writeup_default_time_second', false );
	update_option( 'abh_writeup_default_time', '09:00', false );
	update_option( 'abh_writeup_default_time_second', '15:00', false );
	$clocks = array();
	foreach ( abh_writeup_pattern_clocks() as $hm ) {
		$clocks[] = sprintf( '%02d:%02d', isset( $hm[0] ) ? (int) $hm[0] : 0, isset( $hm[1] ) ? (int) $hm[1] : 0 );
	}
	$first = (string) abh_writeup_next_free_pattern_slot();
	if ( $first === '' ) {
		abh_test_restore_pattern_clocks( $prev_first, $prev_second );
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'no free pattern slot.' ) ) . "\n";
		return;
	}
	$ts = function_exists( 'abh_timestamp_from_site_datetime' )
		? (int) abh_timestamp_from_site_datetime( $first )
		: strtotime( $first );
	if ( $ts < 1 ) {
		abh_test_restore_pattern_clocks( $prev_first, $prev_second );
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'could not parse first slot.' ) ) . "\n";
		return;
	}
	$movie_id = wp_insert_post(
		array(
			'post_type'    => 'movie',
			'post_status'  => 'publish',
			'post_title'   => 'Playwright Pattern Slot',
			'post_name'    => abh_test_pattern_slot_slug(),
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $movie_id ) ) {
		abh_test_restore_pattern_clocks( $prev_first, $prev_second );
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $movie_id->get_error_message() ) ) . "\n";
		return;
	}
	update_post_meta( $movie_id, 'abh_writeup_hold_until', $ts );
	$second = (string) abh_writeup_next_free_pattern_slot();
	abh_test_delete_pattern_slot_movie();
	abh_test_restore_pattern_clocks( $prev_first, $prev_second );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'clocks' => $clocks,
			'first'  => $first,
			'second' => $second,
		)
	) . "\n";
	return;
}

if ( $action === 'borrow-check' ) {
	if ( ! function_exists( 'abh_claude_borrowed_passages' ) || ! function_exists( 'abh_claude_overlap_runs' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'borrow helpers missing.' ) ) . "\n";
		return;
	}
	$source  = 'On an island off the coast of Maine, a lighthouse keeper counts the ships that never arrive, and the winter closes the harbor for good.';
	$copy    = 'At dusk the story opens. ON AN ISLAND OFF THE COAST OF MAINE A LIGHTHOUSE KEEPER COUNTS THE SHIPS THAT NEVER ARRIVE, before it turns to the keeper.';
	$short   = 'The story begins on an island off the coast of Maine, a lighthouse stands alone.';
	$clean   = 'A keeper marks the seasons by the ships that fail to appear, while the harbor ices over and the island empties.';
	$czech   = 'The Czech director Jaromil Jireš filmed Valerie a týden divů in Prague.';
	$czechLc = 'the czech director jaromil jireš filmed valerie a týden divů in prague';
	$sources = array( 'the fixture source' => $source );

	$copyHits   = abh_claude_borrowed_passages( $copy, $sources );
	$shortWide  = abh_claude_borrowed_passages( $short, $sources, 8 );
	$czechHits  = abh_claude_borrowed_passages( $czechLc, array( 'the fixture script' => $czech ) );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'copy'       => array(
				'count'  => count( $copyHits ),
				'words'  => $copyHits ? (int) $copyHits[0]['words'] : 0,
				'start'  => $copyHits ? (int) $copyHits[0]['start'] : -1,
				'text'   => $copyHits ? (string) $copyHits[0]['text'] : '',
				'source' => $copyHits ? (string) $copyHits[0]['source'] : '',
			),
			'short'      => array(
				'atDefault' => count( abh_claude_borrowed_passages( $short, $sources ) ),
				'atEight'   => count( $shortWide ),
				'words'     => $shortWide ? (int) $shortWide[0]['words'] : 0,
			),
			'clean'      => count( abh_claude_borrowed_passages( $clean, $sources ) ),
			'unicode'    => $czechHits ? (int) $czechHits[0]['words'] : 0,
			'tinySource' => count( abh_claude_overlap_runs( $copy, 'Two words' ) ),
			'noMeta'     => count( abh_claude_draft_borrowings( 0, $copy ) ),
		)
	) . "\n";
	return;
}

if ( $action === 'landings-setup' ) {
	if ( ! function_exists( 'abh_landings_table' ) || ! function_exists( 'abh_landing_day' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'landings helpers missing.' ) ) . "\n";
		return;
	}
	global $wpdb;
	$days  = function_exists( 'abh_movie_admin_landing_days' ) ? abh_movie_admin_landing_days() : 90;
	$table = abh_landings_table();
	$since = wp_date( 'Y-m-d', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
	// Above every total already in the window, so a descending sort is provable.
	$max  = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT MAX(n) FROM ( SELECT SUM(hits) AS n FROM {$table} WHERE day >= %s GROUP BY movie_id ) abh_max",
			$since
		)
	);
	$seed = $max + 50;
	// The Published view is published + a writeup, not held and not a draft —
	// the same set abh_movie_admin_status_counts() counts as on_site. The seed
	// has to land in that list for the sort to be provable.
	$now = time();
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND p.post_name NOT LIKE 'abhplay-%%'
			AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = 'abh_editorial' AND TRIM(m.meta_value) <> '' )
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} h WHERE h.post_id = p.ID AND h.meta_key = 'abh_writeup_hold_until' AND h.meta_value+0 > %d )
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} d WHERE d.post_id = p.ID AND d.meta_key = 'abh_writeup_draft' AND d.meta_value = '1' )
			AND p.ID NOT IN ( SELECT movie_id FROM {$table} WHERE day >= %s )
			ORDER BY p.ID ASC LIMIT 1",
			$now,
			$since
		)
	);
	$id = $ids ? (int) $ids[0] : 0;
	if ( $id < 1 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'no published movie without landings.' ) ) . "\n";
		return;
	}
	// campaign is the marker cleanup deletes on; the column never shows it.
	$day      = abh_landing_day();
	$visitors = array(
		'11111111111111111111111111111111',
		'22222222222222222222222222222222',
	);
	$wpdb->query( 'DELETE FROM ' . abh_landings_visitors_table() . $wpdb->prepare( ' WHERE movie_id = %d', $id ) );
	foreach ( array( array( 'facebook', $seed ), array( 'direct', 7 ) ) as $row ) {
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (movie_id, day, channel, campaign, hits) VALUES (%d, %s, %s, %s, %d)",
				$id,
				$day,
				$row[0],
				'playwright-landings',
				$row[1]
			)
		);
	}
	// Two browsers, so the cell can be asserted as a total and a head count.
	foreach ( $visitors as $visitor ) {
		abh_landing_record_visitor( $id, $day, $visitor );
	}
	update_option( 'abh_playwright_landing_movie', $id, false );
	update_option( 'abh_playwright_landing_visitors', $visitors, false );
	$total = $seed + 7;
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'id'         => $id,
			'title'      => get_the_title( $id ),
			'total'      => $total,
			'totalLabel' => number_format_i18n( $total ),
			'unique'     => count( $visitors ),
			'cell'       => number_format_i18n( $total ) . '/' . number_format_i18n( count( $visitors ) ),
			'facebook'   => $seed,
			'days'       => $days,
		)
	) . "\n";
	return;
}

if ( $action === 'landings-cleanup' ) {
	global $wpdb;
	$deleted  = 0;
	$visitors = 0;
	$id       = (int) get_option( 'abh_playwright_landing_movie', 0 );
	$people   = array_filter( (array) get_option( 'abh_playwright_landing_visitors', array() ) );
	delete_option( 'abh_playwright_landing_movie' );
	delete_option( 'abh_playwright_landing_visitors' );
	if ( function_exists( 'abh_landings_table' ) ) {
		$table   = abh_landings_table();
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE campaign = %s", 'playwright-landings' ) );
	}
	if ( $id > 0 && $people && function_exists( 'abh_landings_visitors_table' ) ) {
		$in       = "'" . implode( "','", array_map( 'sanitize_text_field', $people ) ) . "'";
		$visitors = (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM ' . abh_landings_visitors_table() . " WHERE movie_id = %d AND visitor IN ({$in})", $id )
		);
	}
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'deleted'  => $deleted,
			'visitors' => $visitors,
		)
	) . "\n";
	return;
}

if ( $action === 'catalog-url' ) {
	$q = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => 40,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);
	$url = '';
	$id  = 0;
	foreach ( $q->posts as $movie_id ) {
		$movie_id = (int) $movie_id;
		if ( $movie_id < 1 ) {
			continue;
		}
		if ( function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $movie_id ) ) {
			$link = get_permalink( $movie_id );
			if ( $link ) {
				$url = $link;
				$id  = $movie_id;
				break;
			}
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'id' => $id, 'url' => $url ) ) . "\n";
	return;
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	abh_test_schedule_cleanup();
	$user = abh_test_admin_user();
	if ( $user ) {
		wp_delete_user( (int) $user->ID );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

function abh_test_ensure_admin_user() {
	$login = 'abhplayadmin';
	$pass  = 'Local-playwright-1';
	$user  = abh_test_admin_user();
	if ( ! $user ) {
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $login . '@example.com',
				'user_pass'    => $pass,
				'display_name' => 'Play Admin',
				'nickname'     => 'Play Admin',
				'role'         => 'administrator',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			$error = $user_id->get_error_message();
			if ( strpos( $error, 'already exists' ) !== false || strpos( $error, 'exists' ) !== false ) {
				$user = get_user_by( 'login', $login );
				if ( $user ) {
					$user_id = (int) $user->ID;
				} else {
					echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $error ) ) . "\n";
					return;
				}
			} else {
				echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $error ) ) . "\n";
				return;
			}
		}
	} else {
		$user_id = (int) $user->ID;
	}
	wp_set_password( $pass, $user_id );
	wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => 'Play Admin',
			'nickname'     => 'Play Admin',
		)
	);
	$user_obj = new WP_User( $user_id );
	$user_obj->set_role( 'administrator' );
	update_user_meta( $user_id, 'abh_email_verified', '1' );
	// WP sends administrators through /login?action=confirm_admin_email when this is stale.
	update_option( 'admin_email_lifespan', time() + ( 10 * YEAR_IN_SECONDS ) );

	echo "\nABH_JSON:" . wp_json_encode( array( 'id' => (int) $user_id ) ) . "\n";
}

abh_test_ensure_admin_user();
