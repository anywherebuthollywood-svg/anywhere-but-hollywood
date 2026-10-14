<?php
/**
 * Local-only helpers for the weekly-digest Playwright tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * The ranking is seeded, never assumed: localhost is not a live public host, so
 * abh_landing_should_count() is false and the counter itself records nothing
 * here. The rows this writes are removed again by the `cleanup` action.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'compose';

function abh_test_digest_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/**
 * Published films to seed, newest first so the choice is stable between runs.
 *
 * @param int $count How many.
 * @return int[]
 */
function abh_test_digest_films( $count = 5 ) {
	$query = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, (int) $count ),
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);
	return array_map( 'intval', (array) $query->posts );
}

/**
 * Give each film a descending number of landings on the window's first day.
 *
 * The steps are wide (25 apart) so a row another spec left behind cannot
 * reorder these five; the spec only asserts their order against each other.
 *
 * @param int[] $films Movie post IDs, best first.
 * @return array<int,int> movie_id => hits written
 */
function abh_test_digest_seed( $films ) {
	$window = abh_digest_window();
	$day    = (string) $window['start'];
	$done   = array();
	foreach ( $films as $index => $movie_id ) {
		$wanted = max( 1, 400 - ( (int) $index * 25 ) );
		for ( $n = 0; $n < $wanted; $n++ ) {
			abh_landing_record( (int) $movie_id, $day, 'email', 'digest_test' );
		}
		$done[ (int) $movie_id ] = $wanted;
	}
	update_option( 'abh_playwright_digest_films', array_keys( $done ), false );
	return $done;
}

/**
 * Remove exactly the rows the seed wrote, and forget which films they were.
 *
 * The campaign is the harness's own label, so a row another spec left on the
 * same day for the same film survives this.
 *
 * @return int Rows deleted.
 */
function abh_test_digest_cleanup() {
	global $wpdb;
	$films = array_filter( array_map( 'intval', (array) get_option( 'abh_playwright_digest_films', array() ) ) );
	delete_option( 'abh_playwright_digest_films' );
	if ( ! $films ) {
		return 0;
	}
	$ids = implode( ',', array_map( 'intval', $films ) );
	return (int) $wpdb->query(
		$wpdb->prepare(
			'DELETE FROM ' . abh_landings_table() . " WHERE campaign = %s AND movie_id IN ({$ids})",
			'digest_test'
		)
	);
}

/**
 * The window now, and the window on the day the weekly event fires.
 *
 * The second one is the assertion that matters: on the send day the digest
 * reports the week that closed the day before, never the week in progress.
 *
 * @return array
 */
function abh_test_digest_windows() {
	$now   = abh_digest_window();
	$send  = abh_digest_window( abh_digest_next_run() );
	// The week the first digest reported, built in site time from the date the
	// mail carried: 7 Oct 2026 14:27.
	$first = abh_digest_window( ( new DateTimeImmutable( '2026-10-07 14:27:00', wp_timezone() ) )->getTimestamp() );
	return array(
		'today'            => wp_date( 'D Y-m-d' ),
		'now_start'        => (string) $now['start'],
		'now_end'          => (string) $now['end'],
		'now_start_dow'    => wp_date( 'D', (int) $now['start_ts'] ),
		'now_end_dow'      => wp_date( 'D', (int) $now['end_ts'] ),
		'now_label'        => abh_digest_window_label( $now ),
		'send_day'         => wp_date( 'D Y-m-d', abh_digest_next_run() ),
		'send_start'       => (string) $send['start'],
		'send_end'         => (string) $send['end'],
		'send_start_dow'   => wp_date( 'D', (int) $send['start_ts'] ),
		'send_end_dow'     => wp_date( 'D', (int) $send['end_ts'] ),
		'send_label'       => abh_digest_window_label( $send ),
		'send_after_end'   => ( abh_digest_next_run() - (int) $send['end_ts'] ),
		// Wednesday to Tuesday inclusive is seven days, six days apart.
		'days_covered'     => ( ( (int) $send['end_ts'] - (int) $send['start_ts'] ) / DAY_IN_SECONDS ) + 1,
		'observed_start'   => (string) $first['start'],
		'observed_end'     => (string) $first['end'],
		'observed_label'   => abh_digest_window_label( $first ),
		'month_year_label' => abh_digest_window_label(
			array(
				'start_ts' => mktime( 0, 0, 0, 12, 30, 2025 ),
				'end_ts'   => mktime( 0, 0, 0, 1, 5, 2026 ),
			)
		),
	);
}

/**
 * The film's page address, tagged the way the digest tags it.
 *
 * @param int $movie_id Movie post ID.
 * @return array{host:string,path:string,utm:array}
 */
function abh_test_digest_link_parts( $movie_id ) {
	$link   = (string) abh_digest_movie_link( (int) $movie_id );
	$parsed = array();
	wp_parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $parsed );
	$utm = array();
	foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content' ) as $key ) {
		$utm[ $key ] = isset( $parsed[ $key ] ) ? (string) $parsed[ $key ] : '';
	}
	return array(
		'link' => $link,
		'host' => (string) wp_parse_url( $link, PHP_URL_HOST ),
		'path' => (string) wp_parse_url( $link, PHP_URL_PATH ),
		'utm'  => $utm,
	);
}

/**
 * Everything a spec needs to check what the mail would carry, plus the HTML
 * itself, without any of it having to be sent.
 *
 * @return array
 */
function abh_test_digest_compose() {
	$films = abh_test_digest_films( 5 );
	if ( count( $films ) < 4 ) {
		return array( 'error' => 'Need at least four published movies for the digest test.' );
	}
	$seeded = abh_test_digest_seed( $films );
	$build  = abh_digest_build();
	$window = $build['window'];

	$items = array();
	foreach ( $build['items'] as $item ) {
		$id    = (int) $item['id'];
		$parts = abh_test_digest_link_parts( $id );
		$items[] = array(
			'id'          => $id,
			'title'       => (string) $item['title'],
			'label'       => (string) $item['label'],
			'offer'       => (string) $item['offer'],
			'page_offer'  => function_exists( 'abh_fb_watch_offer_line' ) ? (string) abh_fb_watch_offer_line( $id ) : '',
			'has_trailer' => function_exists( 'abh_fb_movie_has_trailer' ) ? (bool) abh_fb_movie_has_trailer( $id ) : false,
			'excerpt'     => (string) $item['excerpt'],
			'poster'      => (string) $item['poster'],
			'link'        => (string) $parts['link'],
			'host'        => (string) $parts['host'],
			'path'        => (string) $parts['path'],
			'utm'         => (array) $parts['utm'],
			'permalink'   => (string) wp_parse_url( abh_public_permalink( $id ), PHP_URL_PATH ),
			'seeded_hits' => isset( $seeded[ $id ] ) ? (int) $seeded[ $id ] : 0,
		);
	}

	$first    = $items ? $items[0] : array();
	$sentence = $items ? $first['offer'] . ' for ' . $first['label'] : '';

	return array(
		'label'        => (string) $build['label'],
		'subject'      => (string) $build['subject'],
		'heading'      => (string) $build['heading'],
		'category'     => (string) $build['category'],
		'limit'        => (int) abh_digest_limit(),
		'window_start' => (string) $window['start'],
		'window_end'   => (string) $window['end'],
		'start_dow'    => wp_date( 'D', (int) $window['start_ts'] ),
		'end_dow'      => wp_date( 'D', (int) $window['end_ts'] ),
		'seeded_ids'   => array_keys( $seeded ),
		'ids'          => array_map(
			function ( $row ) {
				return (int) $row['id'];
			},
			$items
		),
		'items'        => $items,
		'html'         => (string) $build['html'],
		'has_work'     => count( $items ) > 0,
		'html_has'     => array(
			'brand'     => false !== strpos( $build['html'], strtoupper( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ),
			'table'     => false !== strpos( $build['html'], 'role="presentation"' ),
			// The builder escapes what it interpolates, so an apostrophe reads
			// as &#039; in the source and has to be looked for that way.
			'heading'   => false !== strpos( $build['html'], esc_html( $build['heading'] ) ),
			'label'     => false !== strpos( $build['html'], esc_html( $build['label'] ) ),
			'sentence'  => $sentence !== '' && false !== strpos( $build['html'], esc_html( $sentence ) ),
			'no_script' => false === strpos( $build['html'], '<script' ),
			'no_style'  => false === strpos( $build['html'], '<style' ),
		),
	);
}

/**
 * The schedule with the switch on and then off, leaving the switch's own value
 * the way it was found.
 *
 * @return array
 */
function abh_test_digest_schedule() {
	$hook   = abh_digest_hook();
	$before = get_option( 'abh_digest_enabled', '0' );
	$next   = abh_digest_next_run();

	$reply = array(
		'next_run'      => (int) $next,
		'next_run_dow'  => wp_date( 'D', $next ),
		'next_run_hour' => wp_date( 'G', $next ),
		'next_run_iso'  => wp_date( 'Y-m-d H:i', $next ),
	);

	update_option( 'abh_digest_enabled', '0', false );
	abh_digest_sync_schedule();
	$reply['off_clears'] = ! wp_next_scheduled( $hook );

	update_option( 'abh_digest_enabled', '1', false );
	abh_digest_sync_schedule();
	$stamp                   = wp_next_scheduled( $hook );
	$reply['on_schedules']   = (bool) $stamp;
	$reply['scheduled_dow']  = $stamp ? wp_date( 'D', (int) $stamp ) : '';
	$reply['scheduled_hour'] = $stamp ? wp_date( 'G', (int) $stamp ) : '';

	update_option( 'abh_digest_enabled', $before, false );
	abh_digest_sync_schedule();
	$reply['restored_off'] = ! wp_next_scheduled( $hook );
	return $reply;
}

if ( $action === 'compose' ) {
	abh_test_digest_json( abh_test_digest_compose() );
	return;
}

if ( $action === 'cleanup' ) {
	abh_test_digest_json( array( 'deleted' => abh_test_digest_cleanup() ) );
	return;
}

if ( $action === 'schedule' ) {
	abh_test_digest_json( abh_test_digest_schedule() );
	return;
}

if ( $action === 'window' ) {
	abh_test_digest_json( abh_test_digest_windows() );
	return;
}

if ( $action === 'send' ) {
	abh_test_digest_seed( abh_test_digest_films( 5 ) );
	$sent = abh_digest_send();
	abh_test_digest_json(
		array(
			'sent'    => (bool) $sent['sent'],
			'to'      => (string) $sent['to'],
			'subject' => (string) $sent['subject'],
			'label'   => (string) $sent['label'],
			'ids'     => array_map( 'intval', (array) $sent['ids'] ),
			'error'   => (string) $sent['error'],
			'labels'  => array_map(
				function ( $id ) {
					return function_exists( 'abh_fb_movie_label' ) ? abh_fb_movie_label( (int) $id ) : '';
				},
				(array) $sent['ids']
			),
		)
	);
	return;
}

if ( $action === 'last-run' ) {
	abh_test_digest_json( array( 'last' => get_option( 'abh_digest_last', array() ) ) );
	return;
}

if ( $action === 'rows' ) {
	global $wpdb;
	$campaign = 'digest_test';
	$count    = (int) $wpdb->get_var(
		$wpdb->prepare( 'SELECT COUNT(*) FROM ' . abh_landings_table() . ' WHERE campaign = %s', $campaign )
	);
	abh_test_digest_json(
		array(
			'rows'  => $count,
			'films' => (array) get_option( 'abh_playwright_digest_films', array() ),
		)
	);
	return;
}

abh_test_digest_json( array( 'error' => 'Unknown action: ' . $action ) );