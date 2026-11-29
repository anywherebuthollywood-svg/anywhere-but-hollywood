<?php
/**
 * Local-only probes for listing cache purge and TMDB search timeouts.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'purge';

function abh_test_ok_http( $body = 'ok' ) {
	return array(
		'headers'  => array(),
		'body'     => $body,
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
	);
}

if ( $action === 'purge' ) {
	$ids = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	$movie_id = $ids ? (int) $ids[0] : 0;
	$permalink = $movie_id ? (string) get_permalink( $movie_id ) : '';
	$GLOBALS['abh_purge_movie_ids'] = $movie_id ? array( $movie_id ) : array();

	$urls = array();
	$stub = static function ( $pre, $args, $url ) use ( &$urls ) {
		$urls[] = (string) $url;
		return abh_test_ok_http();
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );
	abh_run_listing_cache_purge();
	remove_filter( 'pre_http_request', $stub, 10 );

	$joined = implode( "\n", $urls );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'movie_id'     => $movie_id,
			'permalink'    => $permalink,
			'urls'         => $urls,
			'clears_all'   => (bool) preg_match( '/kinsta-clear-cache-all/', $joined ),
			'clears_cdn'   => (bool) preg_match( '/kinsta-clear-cache-cdn/', $joined ),
			'clears_home'  => (bool) preg_match( '#/kinsta-clear-cache/?$#', $joined ) || (bool) preg_match( '#/kinsta-clear-cache/#', $joined ),
			'clears_movie' => $permalink !== '' && (bool) preg_match( '/kinsta-clear-cache/', $joined ),
		)
	) . "\n";
	return;
}

if ( $action === 'tmdb-timeout' ) {
	$calls = array();
	$stub  = static function ( $pre, $args, $url ) use ( &$calls ) {
		if ( strpos( (string) $url, 'api.themoviedb.org' ) === false ) {
			return $pre;
		}
		$calls[] = array(
			'path'    => (string) $url,
			'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 0,
		);
		$body = '{"id":550,"results":[]}';
		if ( strpos( (string) $url, 'search/movie' ) !== false ) {
			$body = '{"results":[]}';
		}
		return abh_test_ok_http( $body );
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );
	abh_tmdb_get_json( 'movie/550' );
	$ensure = $calls ? (int) $calls[ count( $calls ) - 1 ]['timeout'] : 0;
	$before = count( $calls );
	abh_rest_tmdb_search_movies( 'matrix' );
	$search = count( $calls ) > $before ? (int) $calls[ count( $calls ) - 1 ]['timeout'] : 0;
	remove_filter( 'pre_http_request', $stub, 10 );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ensure_timeout' => $ensure,
			'search_timeout' => $search,
			'search_cap'     => defined( 'ABH_TMDB_SEARCH_TIMEOUT' ) ? (int) ABH_TMDB_SEARCH_TIMEOUT : 0,
			'calls'          => count( $calls ),
		)
	) . "\n";
	return;
}

if ( $action === 'tmdb-no-retry' ) {
	$query = 'Love Birds 1969';
	delete_transient( 'abh_rest_search_v3_' . md5( $query . '|' ) );
	$calls = 0;
	$stub  = static function ( $pre, $args, $url ) use ( &$calls ) {
		if ( strpos( (string) $url, 'api.themoviedb.org' ) === false ) {
			return $pre;
		}
		++$calls;
		return new WP_Error( 'http_request_failed', 'timeout' );
	};
	add_filter( 'pre_http_request', $stub, 10, 3 );
	$request = new WP_REST_Request( 'GET', '/abh/v1/search' );
	$request->set_param( 'query', $query );
	$out = abh_rest_search( $request );
	remove_filter( 'pre_http_request', $stub, 10 );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'tmdb_calls' => $calls,
			'is_error'   => is_wp_error( $out ),
			'code'       => is_wp_error( $out ) ? $out->get_error_code() : '',
		)
	) . "\n";
	return;
}

echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'unknown action' ) ) . "\n";
