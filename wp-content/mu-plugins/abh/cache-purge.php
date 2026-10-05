<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Queue a guest-facing listing cache purge (homepage + related URLs).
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
 * Purge Kinsta page/CDN cache and Breeze HTML so logged-out visitors see new writeups.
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

	if ( $kinsta_purge && is_object( $kinsta_purge ) ) {
		if ( $primary > 0 && method_exists( $kinsta_purge, 'initiate_purge' ) ) {
			$kinsta_purge->initiate_purge( $primary );
		}
		// The homepage is "Your latest posts", not a page ID. A movie-only
		// purge leaves guests on the previous listing.
		$home_id = (int) get_option( 'page_on_front' );
		if ( $home_id > 0 && $home_id !== $primary && method_exists( $kinsta_purge, 'initiate_purge' ) ) {
			$kinsta_purge->initiate_purge( $home_id );
		}
		if ( method_exists( $kinsta_purge, 'purge_complete_caches' ) ) {
			$kinsta_purge->purge_complete_caches( true );
		}
	}

	/*
	 * Breeze's per-post purge intentionally omits the homepage; guests need that URL.
	 * Hourly sync + rare imports: a full Breeze clear is acceptable.
	 */
	if ( has_action( 'breeze_clear_all_cache' ) ) {
		do_action( 'breeze_clear_all_cache' );
	} elseif ( class_exists( 'Breeze_PurgeCache' ) && method_exists( 'Breeze_PurgeCache', 'breeze_cache_flush' ) ) {
		// Don't flush Object Cache Pro — meta invalidation already happened.
		Breeze_PurgeCache::breeze_cache_flush( true, false, true );
	}

	abh_purge_kinsta_edge_cache();
}

/**
 * Kinsta nginx handles these paths even without kinsta-mu-plugins.
 * $kinsta_cache is often missing in cron/CLI, so go-live never cleared guests.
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
