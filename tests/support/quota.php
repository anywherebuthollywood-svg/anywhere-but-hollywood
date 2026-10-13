<?php
/**
 * Assert Playwright / wp eval-file cannot reach paid AI or catalog APIs.
 * TMDB is allowed (effectively unlimited). Anthropic, UPC, eBay, and Graph are not.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$probes = array(
	'anthropic' => 'https://api.anthropic.com/v1/messages',
	'tmdb'      => 'https://api.themoviedb.org/3/movie/550',
	'upcmdb'    => 'https://us-central1-upcmdb-cbae5.cloudfunctions.net/api/v1/search',
	'upcitemdb' => 'https://api.upcitemdb.com/prod/trial/search',
	'ebay'      => 'https://api.ebay.com/buy/browse/v1/item_summary/search',
	'facebook'  => 'https://graph.facebook.com/v19.0/me',
);

$blocked = array();
$leaked  = array();
foreach ( $probes as $label => $url ) {
	$res = wp_remote_get( $url, array( 'timeout' => 2 ) );
	if ( is_wp_error( $res ) && $res->get_error_code() === 'abh_playwright_paid_api' ) {
		$blocked[] = $label;
		continue;
	}
	$leaked[] = $label;
}

$claude = function_exists( 'abh_claude_message' )
	? abh_claude_message( 'You are a test.', 'Reply with the word ping.', 32 )
	: new WP_Error( 'missing', 'abh_claude_message missing.' );
$tmdb   = function_exists( 'abh_tmdb_get_json' ) ? abh_tmdb_get_json( 'movie/550' ) : 'missing';
$upc    = function_exists( 'abh_upcmdb_request' ) ? abh_upcmdb_request( 'v1/search', array( 'q' => 'abhplay' ) ) : new WP_Error( 'missing', 'missing' );

$claude_blocked = is_wp_error( $claude );
$tmdb_blocked   = in_array( 'tmdb', $blocked, true );
$upc_blocked    = is_wp_error( $upc );

echo "\nABH_JSON:" . wp_json_encode(
	array(
		'playwright'      => function_exists( 'abh_is_playwright_run' ) && abh_is_playwright_run(),
		'blocked'         => $blocked,
		'leaked'          => $leaked,
		'claude_blocked'  => $claude_blocked,
		'tmdb_blocked'    => $tmdb_blocked,
		'tmdb_json'       => is_array( $tmdb ),
		'upc_blocked'     => $upc_blocked,
	)
) . "\n";
