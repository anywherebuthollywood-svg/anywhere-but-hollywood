<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue a guest-facing listing cache purge (homepage + the movie URL).
 * Debounced to once per request via shutdown — FB sync often writes many metas.
 *
 * @param int $post_id Movie post that changed (optional; helps selective Kinsta purge).
 */
function abh_schedule_listing_cache_purge( $post_id = 0 ) {
	$post_id = (int) $post_id;
	if ( $post_id > 0 ) {
		if ( ! isset( $GLOBALS['abh_purge_movie_ids'] ) || ! is_array( $GLOBALS['abh_purge_movie_ids'] ) ) {
			$GLOBALS['abh_purge_movie_ids'] = array();
		}
		$GLOBALS['abh_purge_movie_ids'][] = $post_id;
	}

	static $queued = false;
	if ( $queued ) {
		return;
	}
	$queued = true;
	add_action( 'shutdown', 'abh_run_listing_cache_purge', 5 );
}

/**
 * Purge Kinsta page cache for the changed movie and the homepage only.
 *
 * A full-site flush (purge_complete_caches / kinsta-clear-cache-all) dumps every
 * guest onto PHP. Live has two PHP workers; listing edits must not do that.
 */
function abh_run_listing_cache_purge() {
	$ids = array();
	if ( isset( $GLOBALS['abh_purge_movie_ids'] ) && is_array( $GLOBALS['abh_purge_movie_ids'] ) ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $GLOBALS['abh_purge_movie_ids'] ) ) ) );
	}

	foreach ( $ids as $id ) {
		clean_post_cache( $id );
	}

	$primary = $ids ? (int) $ids[0] : 0;

	global $kinsta_cache;
	$kinsta_purge = ( isset( $kinsta_cache ) && is_object( $kinsta_cache ) && isset( $kinsta_cache->kinsta_cache_purge ) )
		? $kinsta_cache->kinsta_cache_purge
		: null;

	if ( $kinsta_purge && is_object( $kinsta_purge ) && method_exists( $kinsta_purge, 'initiate_purge' ) ) {
		if ( $primary > 0 ) {
			$kinsta_purge->initiate_purge( $primary );
		}
		$home_id = (int) get_option( 'page_on_front' );
		if ( $home_id > 0 && $home_id !== $primary ) {
			$kinsta_purge->initiate_purge( $home_id );
		}
	}

	$urls = array( home_url( '/' ) );
	foreach ( $ids as $id ) {
		$link = get_permalink( $id );
		if ( is_string( $link ) && $link !== '' ) {
			$urls[] = $link;
		}
	}
	foreach ( array_unique( $urls ) as $url ) {
		abh_kinsta_purge_url( $url );
	}
}

/**
 * Purge one URL from Kinsta server cache.
 *
 * Nginx treats `{path}/kinsta-clear-cache/` as a per-page purge. Full-site
 * `/kinsta-clear-cache-all` stays on the deploy script, not listing edits.
 *
 * @param string $url Absolute page URL.
 */
function abh_kinsta_purge_url( $url ) {
	$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$path = wp_parse_url( (string) $url, PHP_URL_PATH );
	if ( ! is_string( $host ) || $host === '' ) {
		return;
	}
	if ( ! is_string( $path ) || $path === '' ) {
		$path = '/';
	}
	$purge = trailingslashit( $path ) . 'kinsta-clear-cache/';
	wp_remote_get(
		'http://127.0.0.1' . $purge,
		array(
			'timeout'     => 5,
			'redirection' => 0,
			'sslverify'   => false,
			'headers'     => array(
				'Host' => $host,
			),
		)
	);
}

/**
 * Full-site Kinsta page + CDN purge. Deploy uses this; listing edits must not.
 */
function abh_purge_kinsta_edge_cache() {
	$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	if ( ! is_string( $host ) || $host === '' ) {
		return;
	}
	foreach ( array( '/kinsta-clear-cache-all', '/kinsta-clear-cache-cdn' ) as $path ) {
		wp_remote_get(
			'http://127.0.0.1' . $path,
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'sslverify'   => false,
				'headers'     => array(
					'Host' => $host,
				),
			)
		);
	}
}
