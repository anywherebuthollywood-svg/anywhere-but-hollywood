<?php
/**
 * Check who may distil plot beats when a film is ensured, and what a pick hands
 * back, against the real site and its real handler.
 *
 * The spend is intercepted rather than made: the `abh_claude_plot_seed_on_pick`
 * filter is watched, so the gate can be seen opening for a composer and staying
 * shut for everyone else without a Haiku call. The beats themselves are planted
 * by hand for the copy checks, and the film is put back exactly as it was found
 * before the script exits.
 *
 * Unlike tests/support/claude-meter.php, which stubs WordPress out, this one
 * needs a running site:
 *
 *   docker cp tests/support/plot-pick.php devkinsta_fpm:/tmp/
 *   docker exec -u www-data -w /www/kinsta/public/anywherebuthollywood \
 *     devkinsta_fpm wp eval-file /tmp/plot-pick.php
 *
 * Run it after anything that touches the seeding of beats or the pick response.
 */

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'abh_ajax_ensure_movie' ) ) {
	echo "run this under `wp eval-file` on the site\n";
	exit( 2 );
}

$GLOBALS['plot_pick'] = array( 'pass' => 0, 'fail' => 0 );

function yes( $label, $cond ) {
	if ( $cond ) {
		$GLOBALS['plot_pick']['pass']++;
		echo "  ok   {$label}\n";
		return;
	}
	$GLOBALS['plot_pick']['fail']++;
	echo "  FAIL {$label}\n";
}

// wp_send_json ends the request by design; catch that instead of exiting.
// PHP_INT_MAX so this wins over WP-CLI's own handler, and wp_doing_ajax true
// because wp_send_json only routes through wp_die() on an ajax request — it
// otherwise calls die() outright, which nothing can intercept.
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter( 'wp_die_handler', function () {
	return function () { throw new RuntimeException( 'wp_die' ); };
}, PHP_INT_MAX );
add_filter( 'wp_die_ajax_handler', function () {
	return function () { throw new RuntimeException( 'wp_die' ); };
}, PHP_INT_MAX );

// The gate itself, watched. Returning false means no token is spent by this run.
$fired = 0;
add_filter( 'abh_claude_plot_seed_on_pick', function ( $allow ) use ( &$fired ) {
	$fired++;
	return false;
} );

$call = function ( $tmdb, $source, $user ) {
	wp_set_current_user( (int) $user );
	$_POST    = array(
		'nonce'   => wp_create_nonce( 'abh_ensure_movie' ),
		'tmdb_id' => (string) $tmdb,
		'source'  => (string) $source,
	);
	$_REQUEST = $_POST;
	ob_start();
	try {
		abh_ajax_ensure_movie();
	} catch ( \Throwable $e ) {
		// expected: the response was echoed before the die
	}
	$raw = (string) ob_get_clean();
	return json_decode( $raw, true );
};

// A published TMDB film with a synopsis and no beats yet.
$pick = 0;
foreach ( get_posts( array(
	'post_type'      => 'movie',
	'post_status'    => 'publish',
	'posts_per_page' => 30,
	'fields'         => 'ids',
	'orderby'        => 'ID',
	'order'          => 'ASC',
) ) as $candidate ) {
	if ( get_post_meta( $candidate, 'cf_plot', true ) === ''
		&& get_post_meta( $candidate, 'cf_overview', true ) !== ''
		&& preg_match( '/^[0-9]+$/', (string) get_post_field( 'post_name', $candidate ) ) ) {
		$pick = (int) $candidate;
		break;
	}
}
if ( ! $pick ) {
	echo "no candidate film found on this site\n";
	exit( 2 );
}
$tmdb = (string) get_post_field( 'post_name', $pick );
echo "film {$pick} (tmdb {$tmdb}) " . get_the_title( $pick ) . "\n";

$keys = array( 'cf_plot', 'cf_plot_source', 'cf_plot_source_hash', 'cf_plot_reduced_at', 'cf_plot_origin' );
$snap = array();
foreach ( $keys as $k ) {
	$snap[ $k ] = get_post_meta( $pick, $k, true );
}
$beats_now = function () use ( $pick ) { return (string) get_post_meta( $pick, 'cf_plot', true ); };

$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$admin  = $admins ? (int) $admins[0] : 0;
echo "composer user {$admin}\n";

echo "\n== the public search door ==\n";
$fired = 0;
$r     = $call( $tmdb, 'search', 0 );
yes( 'the catalog creation still answers', ! empty( $r['success'] ) );
yes( 'and distils nothing', 0 === $fired );
yes( 'leaving cf_plot empty', '' === $beats_now() );
yes( 'with no copy in the payload for a visitor', array_key_exists( 'plot_html', $r['data'] ) && '' === $r['data']['plot_html'] );

echo "\n== a draft pick, signed out ==\n";
$fired = 0;
$r     = $call( $tmdb, 'draft', 0 );
yes( 'a signed-out caller cannot seed', 0 === $fired );
yes( 'nothing is written', '' === $beats_now() );
yes( 'and no beats are handed back', '' === (string) $r['data']['plot_html'] );

echo "\n== a draft pick, signed in ==\n";
$fired = 0;
$r     = $call( $tmdb, 'draft', $admin );
yes( 'the gate opens for a composer', 1 === $fired );
$html = (string) $r['data']['plot_html'];
yes( 'and the copy comes back', false !== strpos( $html, 'Plot facts in this request' ) );
yes( 'with no jump control, the panel is not on the page', false === strpos( $html, 'abh-plot-jump' ) );

echo "\n== the copy carries the beats the pick distils ==\n";
update_post_meta( $pick, 'cf_plot', 'A woman steals a car and keeps driving.' );
update_post_meta( $pick, 'cf_plot_source_hash', md5( (string) get_post_meta( $pick, 'cf_overview', true ) ) );
update_post_meta( $pick, 'cf_plot_reduced_at', (string) time() );
update_post_meta( $pick, 'cf_plot_origin', 'seed' );
$fired = 0;
$r     = $call( $tmdb, 'draft', $admin );
$html  = (string) $r['data']['plot_html'];
yes( 'the beats are in the copy', false !== strpos( $html, 'A woman steals a car and keeps driving.' ) );
yes( 'labelled as unread', false !== strpos( $html, 'not yet read by anyone' ) );
yes( 'and nothing is re-distilled while they are level', 1 === $fired );

echo "\n== a search for the same film still gets no copy ==\n";
$r = $call( $tmdb, 'search', $admin );
yes( 'even for a composer, the catalog door is not a pick', '' === (string) $r['data']['plot_html'] );
yes( 'and the beats on file are untouched', 'A woman steals a car and keeps driving.' === $beats_now() );

// Put the film back exactly as it was found.
foreach ( $keys as $k ) {
	if ( '' === $snap[ $k ] ) {
		delete_post_meta( $pick, $k );
	} else {
		update_post_meta( $pick, $k, $snap[ $k ] );
	}
}
$restored = true;
foreach ( $keys as $k ) {
	if ( (string) get_post_meta( $pick, $k, true ) !== (string) $snap[ $k ] ) {
		$restored = false;
	}
}
wp_set_current_user( 0 );
echo "\n== restored ==\n";
yes( 'the film is back as it was found', $restored );

echo "\n------------------------------\n";
echo "passed: {$GLOBALS['plot_pick']['pass']}   failed: {$GLOBALS['plot_pick']['fail']}\n";
exit( $GLOBALS['plot_pick']['fail'] > 0 ? 1 : 0 );
