<?php
/**
 * Local-only helpers for the landings Playwright tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * Two things are proved here that a browser cannot show on a local site. The
 * acceptance rule is asked one question at a time, with the host faked to the
 * live one so the environment gate steps aside and the reader rule underneath
 * is what answers — the admin case is the point of it: a dashboard user
 * browsing a movie page is not a landing. And the counter is written directly,
 * because localhost is not a live public host and the beacon records nothing
 * here. Everything written is removed again by `cleanup`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'gate';

function abh_test_landings_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/**
 * A member account, made here so the "library members still count" half of the
 * rule has a real signed-in user with no dashboard behind it.
 *
 * @return int User ID, 0 when it could not be made.
 */
function abh_test_landings_member() {
	$user = get_user_by( 'login', 'abhplayvisitor' );
	if ( $user ) {
		return (int) $user->ID;
	}
	$id = wp_insert_user(
		array(
			'user_login' => 'abhplayvisitor',
			'user_email' => 'abhplayvisitor@example.com',
			'user_pass'  => wp_generate_password( 20 ),
			'role'       => 'subscriber',
		)
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
}

/**
 * An administrator, which is who the dashboard exclusion is about.
 *
 * @return int User ID, 0 when there is none.
 */
function abh_test_landings_admin() {
	$ids = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * The acceptance rule, asked with the request faked to look like each kind of
 * caller in turn. The real host is put back before returning.
 *
 * @return array
 */
function abh_test_landings_gate() {
	$host = isset( $_SERVER['HTTP_HOST'] ) ? (string) $_SERVER['HTTP_HOST'] : '';
	$ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$keep = (string) get_option( 'abh_landing_ignore_ips', '' );

	// Nothing writes on the real local host, whatever the test sends.
	$reply = array( 'local_run' => abh_landing_should_count() );

	// The live host from here on, so only the reader rule can answer.
	$_SERVER['HTTP_HOST']       = 'anywherebuthollywood.com';
	$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';
	$_SERVER['REMOTE_ADDR']     = '198.51.100.7';

	wp_set_current_user( 0 );
	$reply['reader']         = abh_landing_is_reader();
	$reply['reader_counted'] = abh_landing_should_count();

	$member_id = abh_test_landings_member();
	wp_set_current_user( $member_id );
	$reply['member_id']       = $member_id;
	$reply['member']          = abh_landing_is_reader();
	$reply['member_is_admin'] = abh_landing_is_admin_view();

	$admin_id = abh_test_landings_admin();
	wp_set_current_user( $admin_id );
	$reply['admin_id']           = $admin_id;
	$reply['admin']              = abh_landing_is_reader();
	$reply['admin_view']         = abh_landing_is_admin_view();
	$reply['admin_should_count'] = abh_landing_should_count();

	wp_set_current_user( 0 );
	$reply['preview'] = abh_landing_is_reader( true );

	$_SERVER['HTTP_USER_AGENT'] = 'curl/8.4.0';
	$reply['bot']               = abh_landing_is_reader();
	$_SERVER['HTTP_USER_AGENT'] = $ua;

	update_option( 'abh_landing_ignore_ips', "203.0.113.9\n", false );
	$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
	$reply['ignored_ip']    = abh_landing_is_reader();
	update_option( 'abh_landing_ignore_ips', $keep, false );

	$_SERVER['HTTP_HOST']     = $host;
	$_SERVER['REMOTE_ADDR']   = $ip;
	return $reply;
}

/**
 * Published films to count against, oldest first so the choice is stable.
 *
 * @param int $count How many.
 * @return int[]
 */
function abh_test_landings_films( $count = 2 ) {
	$query = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, (int) $count ),
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);
	return array_map( 'intval', (array) $query->posts );
}

/**
 * Write a known set of landings and visitors, then read them back.
 *
 * Three landings by two people for the first film — one of them repeating the
 * same day and one of them on the day before — so a total of 3 with 2 uniques
 * only comes out that way if the repeat and the second day are both handled.
 * The second film goes through the same call the handler uses, plus one beacon
 * with an unusable visitor id, which must add a landing and no person.
 *
 * @return array
 */
function abh_test_landings_seed() {
	$films = abh_test_landings_films( 2 );
	if ( count( $films ) < 2 ) {
		return array( 'error' => 'two published movies are needed.' );
	}
	$first  = $films[0];
	$second = $films[1];
	$today  = abh_landing_day();
	// The day before, by the calendar: taking 24 hours off the clock lands on
	// the same date across a daylight-saving change, which merges the second
	// day into the first and makes the counts below wrong once a year.
	$before = ( new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) ) )->modify( '-1 day' )->format( 'Y-m-d' );
	$people = array(
		'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
		'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
		'cccccccccccccccccccccccccccccccc',
	);

	update_option( 'abh_playwright_landings_films', $films, false );
	update_option( 'abh_playwright_landings_people', $people, false );
	$ids = implode( ',', $films );
	global $wpdb;
	// A run killed mid-test cannot leave rows this one would count.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . abh_landings_table() . " WHERE campaign = %s AND movie_id IN ({$ids})", 'landings_test' ) );
	$wpdb->query( 'DELETE FROM ' . abh_landings_visitors_table() . " WHERE movie_id IN ({$ids})" );

	abh_landing_record( $first, $today, 'facebook', 'landings_test' );
	abh_landing_record( $first, $today, 'facebook', 'landings_test' );
	abh_landing_record( $first, $before, 'facebook', 'landings_test' );
	abh_landing_record_visitor( $first, $today, $people[0] );
	abh_landing_record_visitor( $first, $today, $people[0] );
	abh_landing_record_visitor( $first, $before, $people[1] );

	// The handler's own two writes, so the seam the beacon uses is exercised.
	abh_landing_accept( $second, 'direct', 'landings_test', $people[2] );
	abh_landing_accept( $second, 'direct', 'landings_test', 'not-a-visitor-id' );

	$one = abh_landings_get( $first );
	$all = abh_landings_get_many( $films );
	return array(
		'films'          => $films,
		'first'          => array(
			'total'    => (int) $one['total'],
			'unique'   => (int) $one['unique'],
			'channels' => $one['channels'],
			'days'     => (int) $one['days'],
		),
		'second'         => array(
			'total'  => (int) $all[ $second ]['total'],
			'unique' => (int) $all[ $second ]['unique'],
		),
		'rows'           => (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM ' . abh_landings_table() . " WHERE campaign = %s AND movie_id IN ({$ids})", 'landings_test' )
		),
		'visitor_rows'   => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . abh_landings_visitors_table() . " WHERE movie_id IN ({$ids})" ),
		'since'          => abh_landing_visitors_since(),
		'sanitize_bad'   => abh_landing_visitor_id( 'not-a-visitor-id' ),
		'sanitize_upper' => abh_landing_visitor_id( strtoupper( $people[0] ) ),
		'sanitize_short' => abh_landing_visitor_id( 'abc' ),
	);
}

/**
 * Remove exactly what the seed wrote, and the member account with it.
 *
 * @return array
 */
function abh_test_landings_cleanup() {
	global $wpdb;
	$films  = array_filter( array_map( 'intval', (array) get_option( 'abh_playwright_landings_films', array() ) ) );
	$people = array_filter( (array) get_option( 'abh_playwright_landings_people', array() ) );
	delete_option( 'abh_playwright_landings_films' );
	delete_option( 'abh_playwright_landings_people' );
	$rows     = 0;
	$visitors = 0;
	if ( $films ) {
		$ids      = implode( ',', $films );
		$rows     = (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM ' . abh_landings_table() . " WHERE campaign = %s AND movie_id IN ({$ids})", 'landings_test' )
		);
		$visitors = (int) $wpdb->query( 'DELETE FROM ' . abh_landings_visitors_table() . " WHERE movie_id IN ({$ids})" );
	}
	$member = get_user_by( 'login', 'abhplayvisitor' );
	if ( $member ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $member->ID );
	}
	return array(
		'rows'     => $rows,
		'visitors' => $visitors,
		'member'   => $member ? 1 : 0,
	);
}

if ( $action === 'gate' ) {
	abh_test_landings_json( abh_test_landings_gate() );
	return;
}

if ( $action === 'seed' ) {
	abh_test_landings_json( abh_test_landings_seed() );
	return;
}

if ( $action === 'cleanup' ) {
	abh_test_landings_json( abh_test_landings_cleanup() );
	return;
}

abh_test_landings_json( array( 'error' => 'Unknown action: ' . $action ) );
