<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Movies they don't want you to see" -- related films that stream somewhere
 * in the world but are blocked in the visitor's own country, ranked by TMDB score.
 *
 * This stands entirely on the data we already own and trust: TMDB
 * watch/providers (JustWatch), stored per country in wp_abh_offers. There is
 * no inference, no scraping, no obscure-service guessing. A film qualifies only
 * when the stored data shows a streaming offer (flatrate/free/ads) abroad, and
 * no listing of any kind at home -- stream, rent, or buy. Apple TV rental is
 * still a way to watch a film, so that title is not being kept from anyone.
 */

define( 'ABH_BEYOND_CACHE_VERSION', 15 );
define( 'ABH_BEYOND_RAIL_LIMIT', 10 );
define( 'ABH_BEYOND_PAGE_LIMIT', 4 );
define( 'ABH_BEYOND_LIBRARY_LIMIT', 6 );
define( 'ABH_BEYOND_CAND_TTL', 14 * DAY_IN_SECONDS );
define( 'ABH_BEYOND_WTD_TTL', 2 * DAY_IN_SECONDS );
// A rail that has not reached its limit is still being assembled, so hold it
// only briefly and let the next look extend it. Two days is for a full rail:
// caching three cards for two days is how live lost its fourth slot.
define( 'ABH_BEYOND_SHORT_TTL', 10 * MINUTE_IN_SECONDS );
// Similar/recommended titles come one TMDB page at a time. Page one is ranked
// by the on-site scorer and is usually the whole pool; when nearly all of those
// neighbours stream at home the rail stops at three, so the next page is pulled
// as an unranked reserve. Three pages is the ceiling -- past it a rail is short
// because the film has no geo-blocked neighbours, not because we stopped early.
define( 'ABH_BEYOND_POOL_PAGES_MAX', 3 );

/** Offer types that count as "streaming" (as opposed to rent/buy). */
function abh_beyond_stream_types() {
	return array( 'flatrate' => true, 'free' => true, 'ads' => true );
}

/**
 * Countries where a film has a streaming offer, read from the stored offers
 * table only -- no network. Fetching is the caller's decision so page renders
 * stay cheap.
 *
 * @return string[] Upper-case country codes.
 */
function abh_beyond_stream_countries( $tmdb ) {
	if ( ! function_exists( 'abh_offers_rows' ) ) {
		return array();
	}
	$stream = abh_beyond_stream_types();
	$out    = array();
	foreach ( abh_offers_rows( (string) $tmdb ) as $row ) {
		$type = isset( $row['offer_type'] ) ? (string) $row['offer_type'] : '';
		if ( isset( $stream[ $type ] ) ) {
			$out[ strtoupper( (string) $row['country'] ) ] = true;
		}
	}
	return array_keys( $out );
}

/**
 * Any listing at home -- stream, ads, rent, or buy -- means the film is not
 * being kept from the visitor. Nine Days on Apple TV rental is still a way
 * to watch it.
 */
function abh_beyond_is_featured( $tmdb ) {
	$movie_id = abh_beyond_movie_id( $tmdb );
	if ( $movie_id < 1 ) {
		return false;
	}
	return function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $movie_id );
}

/**
 * The site's own movie post for a TMDB id, or 0. Memoised: a rail walk asks
 * this once per candidate, and the pool split asks it twice (featured, then
 * catalog), which would otherwise double the lookups on every cold render.
 */
function abh_beyond_movie_id( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return 0;
	}
	static $memo = array();
	if ( ! isset( $memo[ $tmdb ] ) ) {
		$memo[ $tmdb ] = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $tmdb ) : 0;
	}
	return $memo[ $tmdb ];
}

/** True when the site already has a movie page for this TMDB id. */
function abh_beyond_is_catalog_title( $tmdb ) {
	return abh_beyond_movie_id( $tmdb ) > 0;
}

function abh_beyond_listed_at_home( $tmdb, $home ) {
	if ( $home === '' || ! function_exists( 'abh_offers_rows' ) ) {
		return false;
	}
	foreach ( abh_offers_rows( (string) $tmdb ) as $row ) {
		if ( strtoupper( (string) $row['country'] ) === $home ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether we have ever pulled watch/providers for this film. The body transient
 * is set whenever a fetch runs (even when the film streams nowhere), so it, not
 * the row count, is what tells us a fetch would hit the network.
 */
function abh_beyond_fetch_attempted( $tmdb ) {
	return get_transient( 'abh_tmdb_watch_body_' . (string) $tmdb ) !== false;
}

/**
 * Whether there is anything on record to judge a film by: a fetch inside the
 * body transient's 12-hour window, or offers rows from an earlier fetch.
 *
 * The rows outlive the transient, so gating on the transient alone made films
 * we do hold data for drop out of the rail every 12 hours -- on live that is
 * how a four-card rail settled at three while six candidates still qualified.
 * The transient still answers "would a fetch hit the network"; this answers
 * "can we say whether this film is kept from the visitor".
 */
function abh_beyond_has_snapshot( $tmdb ) {
	if ( abh_beyond_fetch_attempted( $tmdb ) ) {
		return true;
	}
	if ( ! function_exists( 'abh_offers_rows' ) ) {
		return false;
	}
	foreach ( abh_offers_rows( (string) $tmdb ) as $row ) {
		if ( empty( $row['gone'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether a short rail can still grow. True while the pool holds a name we
 * have never looked up, because that is work an after-paint request can
 * actually do. Stale-but-known candidates do not count -- their rows are
 * already on the rail's ledger and the offers cron refreshes them -- so a
 * rail does not re-ask on every view for two days.
 */
function abh_beyond_has_more( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return false;
	}
	$cands = get_transient( abh_beyond_candidate_cache_key( $tmdb ) );
	if ( ! is_array( $cands ) ) {
		return true; // No list yet: the after-paint request is what builds it.
	}
	foreach ( $cands as $cand ) {
		$id = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
		if ( $id > 0 && ! abh_beyond_has_snapshot( $id ) ) {
			return true;
		}
	}
	// Nothing unknown left in this pool, but TMDB has deeper pages we have never
	// asked for. A three-card rail is worth one more page: that is where the
	// fourth film for a documentary whose neighbours all stream at home lives.
	return abh_beyond_pool_depth( $tmdb ) < ABH_BEYOND_POOL_PAGES_MAX;
}

/** Well-known markets lead the country list; the rest fall in alphabetically. */
function abh_beyond_order_countries( $codes ) {
	$preferred = array( 'GB', 'FR', 'DE', 'JP', 'KR', 'CA', 'AU', 'IT', 'ES', 'BR', 'MX', 'IN' );
	$codes     = array_values( array_unique( array_map( 'strtoupper', (array) $codes ) ) );
	$lead      = array();
	foreach ( $preferred as $code ) {
		if ( in_array( $code, $codes, true ) ) {
			$lead[] = $code;
		}
	}
	$rest = array_diff( $codes, $lead );
	sort( $rest );
	return array_merge( $lead, $rest );
}

function abh_beyond_cron_homes() {
	return array( 'US', 'GB', 'FR', 'DE', 'JP', 'KR', 'CA', 'AU', 'IT', 'ES', 'BR', 'MX', 'IN' );
}

function abh_beyond_wtd_key( $home, $limit, $tmdb ) {
	return 'abh_wtd_v' . ABH_BEYOND_CACHE_VERSION . '_' . $home . '_' . (int) $limit . '_' . $tmdb;
}

/**
 * Build a card when a film streams abroad and has no listing at home. Returns
 * null when it is watchable at home (including rent/buy) or streams nowhere.
 *
 * @return array|null
 */
function abh_beyond_card( $id, $title, $year, $poster_path, $home, $current ) {
	$id    = (int) $id;
	$title = trim( (string) $title );
	if ( $id < 1 || $title === '' ) {
		return null;
	}
	if ( abh_beyond_is_featured( $id ) ) {
		return null;
	}
	$countries = abh_beyond_stream_countries( $id );
	if ( ! $countries ) {
		return null;
	}
	if ( abh_beyond_listed_at_home( $id, $home ) ) {
		return null; // Watchable at home (stream, rent, or buy) -- not kept from them.
	}
	$abroad = abh_beyond_order_countries( array_diff( $countries, array( $home ) ) );
	if ( ! $abroad ) {
		return null;
	}
	$names = array();
	foreach ( $abroad as $code ) {
		$names[] = function_exists( 'abh_offers_country_name' ) ? abh_offers_country_name( $code ) : $code;
	}
	$poster_path = (string) $poster_path;
	$poster      = ( $poster_path !== '' && function_exists( 'abh_tmdb_image_url' ) )
		? abh_tmdb_image_url( $poster_path, 'w500' )
		: '';
	$movie_id  = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( (string) $id ) : 0;
	$permalink = $movie_id > 0 ? (string) get_permalink( $movie_id ) : '';
	return array(
		'tmdb'          => $id,
		'title'         => $title,
		'year'          => (string) $year,
		'poster'        => $poster,
		'permalink'     => $permalink,
		'countries'     => $abroad,
		'country_names' => $names,
		'current'       => (bool) $current,
	);
}

/**
 * TMDB's own similar/recommended films for a title, adult titles removed, so
 * the rail is drawn from a broad pool rather than only our catalogue. Cached.
 *
 * @return array[] Raw TMDB rows.
 */
function abh_beyond_candidate_cache_key( $tmdb ) {
	return 'abh_beyond_cand_v8_' . (string) $tmdb;
}

/** How many TMDB pages of similar/recommended films the pool has been built from. */
function abh_beyond_pool_depth_key( $tmdb ) {
	return 'abh_beyond_cand_depth_v1_' . (string) $tmdb;
}

/**
 * Depth of the candidate pool. Page one is the default: a film whose pool was
 * built before widening existed, or whose depth marker expired, reads as one
 * page -- which is exactly what the next widen step should extend.
 *
 * @return int
 */
function abh_beyond_pool_depth( $tmdb ) {
	$depth = (int) get_transient( abh_beyond_pool_depth_key( $tmdb ) );
	return $depth > 0 ? $depth : 1;
}

function abh_beyond_row_from_movie( $movie_id, $tmdb ) {
	$year = (string) get_post_meta( $movie_id, 'cf_release_year', true );
	$vote = (float) get_post_meta( $movie_id, 'cf_vote_average', true );
	return array(
		'id'            => (int) $tmdb,
		'title'         => wp_strip_all_tags( html_entity_decode( get_the_title( $movie_id ), ENT_QUOTES, 'UTF-8' ) ),
		'release_date'  => $year !== '' ? $year . '-01-01' : '',
		'poster_path'   => (string) get_post_meta( $movie_id, 'cf_poster_path', true ),
		'vote_average'  => $vote,
	);
}

function abh_beyond_cand_score( $cand ) {
	if ( isset( $cand['vote_average'] ) ) {
		return (float) $cand['vote_average'];
	}
	if ( isset( $cand['score'] ) ) {
		return (float) $cand['score'];
	}
	return 0.0;
}

function abh_beyond_sort_best( $cards ) {
	usort(
		$cards,
		static function ( $a, $b ) {
			$sa = abh_beyond_cand_score( $a );
			$sb = abh_beyond_cand_score( $b );
			if ( $sb === $sa ) {
				return 0;
			}
			return $sb > $sa ? 1 : -1;
		}
	);
	return $cards;
}

/**
 * Fingerprint a film that is not on the site yet, from its TMDB payload, so
 * the related/near scorer can rank discovery titles the same way as catalog.
 *
 * @return array|null
 */
function abh_beyond_fingerprint_from_tmdb( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! function_exists( 'abh_tmdb_movie_payload' ) || ! function_exists( 'abh_movie_related_fingerprint_from_fields' ) ) {
		return null;
	}
	$cache_key = 'abh_beyond_fp_' . $tmdb;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$details = abh_tmdb_movie_payload( $tmdb );
	if ( ! is_array( $details ) || ! function_exists( 'abh_movie_meta_from_tmdb' ) ) {
		return null;
	}
	$fp = abh_movie_related_fingerprint_from_fields( abh_movie_meta_from_tmdb( $details ) );
	set_transient( $cache_key, $fp, 12 * HOUR_IN_SECONDS );
	return $fp;
}

function abh_beyond_tmdb_similar_rows( $tmdb, $page = 1 ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$page = max( 1, (int) $page );
	$out  = array();
	if ( $tmdb === '' || ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return $out;
	}
	$cache_key = 'abh_tmdb_sim_' . $tmdb . '_p' . $page;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	foreach ( array( 'recommendations', 'similar' ) as $path ) {
		$url = add_query_arg(
			array(
				'api_key' => abh_tmdb_api_key(),
				'page'    => $page,
			),
			"https://api.themoviedb.org/3/movie/{$tmdb}/{$path}"
		);
		$res = wp_remote_get( $url, array( 'timeout' => 8, 'headers' => array( 'Accept' => 'application/json' ) ) );
		if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
			continue;
		}
		$body    = json_decode( wp_remote_retrieve_body( $res ), true );
		$results = ( isset( $body['results'] ) && is_array( $body['results'] ) ) ? $body['results'] : array();
		foreach ( $results as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id < 1 || isset( $out[ $id ] ) || ! empty( $row['adult'] ) ) {
				continue;
			}
			$out[ $id ] = $row;
		}
	}
	set_transient( $cache_key, $out, $out ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $out;
}

/**
 * Append the next page of TMDB similar/recommended films to the pool.
 *
 * Page one is scored against the film and is often the entire pool: for a
 * documentary whose neighbours nearly all stream at home, only three of them
 * qualify and the rail stops at three cards. Deeper pages are appended in
 * TMDB's own order as a reserve -- no fingerprints, no per-film detail calls,
 * two list calls per page -- so the rail has more titles to qualify instead of
 * settling for a short row. Bounded by ABH_BEYOND_POOL_PAGES_MAX and locked per
 * film so two visitors cannot pull the same page at once.
 *
 * @param array|null $rows Pre-fetched TMDB rows, for tests; null fetches.
 * @return int Rows added to the pool.
 */
function abh_beyond_widen( $tmdb, $rows = null ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return 0;
	}
	$depth = abh_beyond_pool_depth( $tmdb );
	if ( $depth >= ABH_BEYOND_POOL_PAGES_MAX ) {
		return 0;
	}
	$cache_key = abh_beyond_candidate_cache_key( $tmdb );
	$pool      = get_transient( $cache_key );
	if ( ! is_array( $pool ) ) {
		return 0; // Nothing to widen yet: the first build has not run.
	}
	$lock = 'abh_beyond_widen_' . $tmdb;
	if ( get_transient( $lock ) ) {
		return 0;
	}
	set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

	// The lock covers the fetch, not the rest of the visit. Holding it after the
	// page was appended is how live kept a rail at three: the after-paint
	// request widens, the pool still falls short, and the retries that follow
	// find the lock still set -- so they walk the same short pool and give up
	// before reaching the page that holds the fourth film.
	$rows = is_array( $rows ) ? $rows : abh_beyond_tmdb_similar_rows( $tmdb, $depth + 1 );

	// Another request may have widened this pool while this one was fetching.
	// Merge onto the copy as it stands now, and let whoever moved the depth
	// first win: writing our stale copy back would drop their reserve page.
	$now = get_transient( $cache_key );
	if ( is_array( $now ) && $now ) {
		if ( abh_beyond_pool_depth( $tmdb ) > $depth ) {
			delete_transient( $lock );
			return 0;
		}
		$pool = $now;
	}
	$have = array();
	foreach ( $pool as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id > 0 ) {
			$have[ $id ] = true;
		}
	}
	$added = 0;
	foreach ( $rows as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id < 1 || isset( $have[ $id ] ) ) {
			continue;
		}
		$pool[]      = array(
			'id'           => $id,
			'title'        => isset( $row['title'] ) ? (string) $row['title'] : '',
			'release_date' => isset( $row['release_date'] ) ? (string) $row['release_date'] : '',
			'poster_path'  => isset( $row['poster_path'] ) ? (string) $row['poster_path'] : '',
			'vote_average' => isset( $row['vote_average'] ) ? (float) $row['vote_average'] : 0.0,
		);
		$have[ $id ] = true;
		$added++;
	}
	set_transient( $cache_key, $pool, ABH_BEYOND_CAND_TTL );
	set_transient( abh_beyond_pool_depth_key( $tmdb ), $depth + 1, ABH_BEYOND_CAND_TTL );
	delete_transient( $lock );
	return $added;
}

/**
 * Keep the reserve pages a widen appended when the pool is rebuilt.
 *
 * A build only ranks TMDB page one, so a rebuild silently drops pages two and
 * three -- and a film whose fourth card lives there fell back to three cards at
 * the next cron pass until another visitor widened it again. Reserve rows keep
 * their order and their place behind the freshly ranked names.
 *
 * @param array[] $items    The freshly built pool, page one.
 * @param array[] $reserve  The pool as it stood before the rebuild.
 * @return array[]
 */
function abh_beyond_keep_reserve( $items, $reserve ) {
	$items = (array) $items;
	$have  = array();
	foreach ( $items as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id > 0 ) {
			$have[ $id ] = true;
		}
	}
	foreach ( (array) $reserve as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id < 1 || isset( $have[ $id ] ) ) {
			continue;
		}
		$items[]     = $row;
		$have[ $id ] = true;
	}
	return $items;
}

/**
 * Rank the catalog plus TMDB similar/recommended films with the on-site
 * related/near formula. Similar is only the discovery pool; the scorer decides
 * who actually belongs next to this film.
 *
 * @return array[] TMDB-shaped rows.
 */
function abh_beyond_tmdb_candidates( $tmdb, $force = false ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! function_exists( 'abh_movie_related_rank_fingerprints' ) ) {
		return array();
	}
	$cache_key = abh_beyond_candidate_cache_key( $tmdb );
	if ( ! $force ) {
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && $cached ) {
			return $cached;
		}
	}
	// A forced rebuild re-ranks page one only, and the reserve pages a widen
	// appended are not in it. Read them before the rebuild overwrites the pool.
	$prev_depth = 1;
	$prev_pool  = array();
	if ( $force ) {
		$prev_depth = abh_beyond_pool_depth( $tmdb );
		$prev       = get_transient( $cache_key );
		$prev_pool  = is_array( $prev ) ? $prev : array();
	}

	$source_post = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $tmdb ) : 0;
	$source      = $source_post > 0 && function_exists( 'abh_movie_related_fingerprint' )
		? abh_movie_related_fingerprint( $source_post )
		: abh_beyond_fingerprint_from_tmdb( $tmdb );
	if ( ! is_array( $source ) || ( empty( $source['genres'] ) && empty( $source['people'] ) && empty( $source['collection'] ) ) ) {
		return array();
	}

	$fingerprints = array();
	$rows         = array();
	$on_site      = array();
	$q            = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
		)
	);
	if ( $q->posts ) {
		update_meta_cache( 'post', $q->posts );
	}
	foreach ( $q->posts as $id ) {
		$id = (int) $id;
		if ( $id < 1 || $id === $source_post || ! function_exists( 'abh_tmdb_id_from_movie' ) ) {
			continue;
		}
		$tid = (int) abh_tmdb_id_from_movie( $id );
		if ( $tid < 1 || (string) $tid === $tmdb || isset( $fingerprints[ $tid ] ) ) {
			continue;
		}
		$fingerprints[ $tid ] = abh_movie_related_fingerprint( $id );
		if ( function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $id ) ) {
			continue;
		}
		$rows[ $tid ]    = abh_beyond_row_from_movie( $id, $tid );
		$on_site[ $tid ] = true;
	}

	$similar = abh_beyond_tmdb_similar_rows( $tmdb );
	foreach ( $similar as $id => $row ) {
		if ( isset( $fingerprints[ $id ] ) ) {
			continue;
		}
		$fp = abh_beyond_fingerprint_from_tmdb( $id );
		if ( ! is_array( $fp ) ) {
			continue;
		}
		$fingerprints[ $id ] = $fp;
		$rows[ $id ]         = array(
			'id'           => (int) $id,
			'title'        => isset( $row['title'] ) ? (string) $row['title'] : '',
			'release_date' => isset( $row['release_date'] ) ? (string) $row['release_date'] : '',
			'poster_path'  => isset( $row['poster_path'] ) ? (string) $row['poster_path'] : '',
			'vote_average' => isset( $row['vote_average'] ) ? (float) $row['vote_average'] : 0.0,
		);
	}

	$rank = abh_movie_related_rank_fingerprints( $source, $fingerprints );
	$off  = array();
	$on   = array();
	foreach ( array( 'related', 'near' ) as $tier ) {
		foreach ( $rank[ $tier ] as $tid ) {
			if ( ! isset( $rows[ $tid ] ) ) {
				continue;
			}
			if ( isset( $on_site[ $tid ] ) ) {
				$on[] = $rows[ $tid ];
			} else {
				$off[] = $rows[ $tid ];
			}
		}
	}
	// Discovery first, then the whole catalog neighbourhood so the rail can
	// always fill four geo-blocked slots. Similar titles that failed the gate
	// still sit at the end as a last resort.
	$items = array_merge( $off, $on );
	$have  = array();
	foreach ( $items as $row ) {
		$have[ (int) $row['id'] ] = true;
	}
	foreach ( $similar as $id => $row ) {
		if ( isset( $have[ $id ] ) ) {
			continue;
		}
		$items[]        = array(
			'id'           => (int) $id,
			'title'        => isset( $row['title'] ) ? (string) $row['title'] : '',
			'release_date' => isset( $row['release_date'] ) ? (string) $row['release_date'] : '',
			'poster_path'  => isset( $row['poster_path'] ) ? (string) $row['poster_path'] : '',
			'vote_average' => isset( $row['vote_average'] ) ? (float) $row['vote_average'] : 0.0,
		);
		$have[ $id ] = true;
	}
	if ( $items ) {
		// Nothing to carry if the old pool is gone, whatever the depth marker
		// says: the depth has to follow the rows it describes.
		$keep = $prev_depth > 1 && $prev_pool ? true : false;
		if ( $keep ) {
			$items = abh_beyond_keep_reserve( $items, $prev_pool );
		}
		set_transient( $cache_key, $items, ABH_BEYOND_CAND_TTL );
		// A fresh build is page one only; deeper pages come from abh_beyond_widen().
		// A rebuild keeps the depth it already reached, so the reserve pages above
		// are not fetched a second time on the next widen.
		set_transient(
			abh_beyond_pool_depth_key( $tmdb ),
			$keep ? min( $prev_depth, ABH_BEYOND_POOL_PAGES_MAX ) : 1,
			ABH_BEYOND_CAND_TTL
		);
	}
	return $items;
}

/**
 * Queue TMDB similar/providers work off the page request so opening a new
 * catalogue film is not waiting on a pile of watch/provider calls.
 */
function abh_beyond_kick( $tmdb, $ids = array() ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return;
	}
	$lock = 'abh_beyond_kick_' . $tmdb;
	if ( get_transient( $lock ) ) {
		return;
	}
	set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );
	$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
	if ( ! wp_next_scheduled( 'abh_beyond_prefetch', array( $ids, $tmdb ) ) ) {
		wp_schedule_single_event( time() + 1, 'abh_beyond_prefetch', array( $ids, $tmdb ) );
	}
}

/**
 * The rail: similar films that stream abroad and have no listing at home.
 * The film you are already on is omitted -- JustWatch already covers it.
 * Never fetches TMDB on the page request: missing similar lists and missing
 * provider snapshots are filled by abh_beyond_kick() in the background.
 *
 * @return array[]
 */
function abh_beyond_card_from_cand( $cand, $home ) {
	$id   = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
	$card = abh_beyond_card(
		$id,
		isset( $cand['title'] ) && $cand['title'] !== '' ? $cand['title'] : ( isset( $cand['name'] ) ? $cand['name'] : '' ),
		isset( $cand['release_date'] ) ? substr( (string) $cand['release_date'], 0, 4 ) : '',
		isset( $cand['poster_path'] ) ? $cand['poster_path'] : '',
		$home,
		false
	);
	if ( $card ) {
		$card['score'] = abh_beyond_cand_score( $cand );
	}
	return $card;
}

function abh_beyond_take_best( $cards, $limit ) {
	$cards = abh_beyond_sort_best( (array) $cards );
	$cards = array_slice( $cards, 0, max( 1, (int) $limit ) );
	foreach ( $cards as &$card ) {
		unset( $card['score'] );
	}
	unset( $card );
	return array_values( $cards );
}

function abh_beyond_take_random( $cards, $limit ) {
	$cards = array_values( (array) $cards );
	foreach ( $cards as &$card ) {
		unset( $card['score'] );
	}
	unset( $card );
	shuffle( $cards );
	return array_slice( $cards, 0, max( 1, (int) $limit ) );
}

function abh_beyond_take_random_from_top( $cards, $limit, $pool = 30 ) {
	$limit = max( 1, (int) $limit );
	$pool  = max( $limit, (int) $pool );
	$top   = array_slice( abh_beyond_sort_best( (array) $cards ), 0, $pool );
	return abh_beyond_take_random( $top, $limit );
}

function abh_beyond_card_with_score( $card ) {
	if ( ! is_array( $card ) || empty( $card['tmdb'] ) ) {
		return null;
	}
	if ( ! isset( $card['score'] ) ) {
		$movie_id      = abh_beyond_movie_id( $card['tmdb'] );
		$card['score'] = $movie_id > 0 ? (float) get_post_meta( $movie_id, 'cf_vote_average', true ) : 0.0;
	}
	return $card;
}

/**
 * Geo-blocked films for the library desk: neighbours of the visitor's
 * own titles first, then the catalogue. Titles already in the library are
 * skipped. The shown ten are a shuffle of the thirty highest-scoring titles.
 *
 * @return array[]
 */
function abh_beyond_library_best( $user_id = 0, $limit = ABH_BEYOND_LIBRARY_LIMIT ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	$home    = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$home    = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	$limit   = max( 1, min( ABH_BEYOND_LIBRARY_LIMIT, (int) $limit ) );
	if ( $user_id < 1 || $home === '' ) {
		return array();
	}
	$cache_key = 'abh_wtd_lib_pool_v' . ABH_BEYOND_CACHE_VERSION . '_' . $home . '_' . $user_id;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && $cached ) {
		return abh_beyond_take_random_from_top( $cached, $limit, 30 );
	}

	$owned = array();
	if ( function_exists( 'abh_library_table' ) ) {
		global $wpdb;
		$table = abh_library_table();
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT tmdb_id FROM {$table} WHERE user_id = %d AND tmdb_id <> '' ORDER BY updated_at DESC LIMIT 40",
				$user_id
			)
		);
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$owned[ $id ] = true;
			}
		}
	}

	$out  = array();
	$seen = $owned;
	foreach ( array_slice( array_keys( $owned ), 0, 16 ) as $tmdb ) {
		$rail = get_transient( abh_beyond_wtd_key( $home, ABH_BEYOND_RAIL_LIMIT, (string) $tmdb ) );
		if ( ! is_array( $rail ) ) {
			continue;
		}
		foreach ( $rail as $card ) {
			$id = isset( $card['tmdb'] ) ? (int) $card['tmdb'] : 0;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$card = abh_beyond_card_with_score( $card );
			if ( ! $card ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = $card;
		}
	}

	if ( count( $out ) < 50 ) {
		foreach ( abh_beyond_catalog_blocked_ids( $home, 80 ) as $tmdb ) {
			if ( isset( $seen[ $tmdb ] ) ) {
				continue;
			}
			$movie_id = abh_beyond_movie_id( $tmdb );
			if ( $movie_id < 1 ) {
				continue;
			}
			$card = abh_beyond_card_from_cand( abh_beyond_row_from_movie( $movie_id, $tmdb ), $home );
			if ( ! $card ) {
				continue;
			}
			$seen[ $tmdb ] = true;
			$out[]         = $card;
			if ( count( $out ) >= 50 ) {
				break;
			}
		}
	}

	set_transient( $cache_key, $out, 2 * HOUR_IN_SECONDS );
	return abh_beyond_take_random_from_top( $out, $limit, 30 );
}

function abh_beyond_catalog_blocked_ids( $home, $cap = 80 ) {
	global $wpdb;
	if ( ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return array();
	}
	$offers = abh_offers_table();
	$home   = strtoupper( (string) $home );
	$cap    = max( 10, min( 120, (int) $cap ) );
	$ids    = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT o.tmdb_id
			FROM {$offers} o
			WHERE o.gone = 0
			AND o.offer_type IN ('flatrate','free','ads')
			AND o.country <> %s
			AND NOT EXISTS (
				SELECT 1 FROM {$offers} h
				WHERE h.tmdb_id = o.tmdb_id AND h.country = %s AND h.gone = 0
			)
			GROUP BY o.tmdb_id
			LIMIT %d",
			$home,
			$home,
			$cap
		)
	);
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$out[] = $id;
		}
	}
	return $out;
}

/**
 * Fill leftover rail slots from the catalogue of geo-blocked films.
 * Related/near neighbours stay first; these are the loose matches so a
 * page is not left with an empty panel when nothing nearby qualifies.
 *
 * @param array<int,true> $seen
 * @return array[]
 */
function abh_beyond_loose_fill( $tmdb, $home, $cards, $limit, $seen ) {
	$limit = max( 1, min( ABH_BEYOND_RAIL_LIMIT, (int) $limit ) );
	$cards = array_values( (array) $cards );
	$seen  = (array) $seen;
	$seen[ (int) $tmdb ] = true;
	if ( count( $cards ) >= $limit ) {
		return $cards;
	}
	$source_post = abh_beyond_movie_id( $tmdb );
	$genres      = array();
	if ( $source_post > 0 && function_exists( 'abh_movie_related_fingerprint' ) ) {
		$fp = abh_movie_related_fingerprint( $source_post );
		foreach ( ( isset( $fp['genres'] ) ? (array) $fp['genres'] : array() ) as $g ) {
			$g = (string) $g;
			if ( $g !== '' ) {
				$genres[ $g ] = true;
			}
		}
	}
	$close = array();
	$rest  = array();
	foreach ( abh_beyond_catalog_blocked_ids( $home, 80 ) as $id ) {
		if ( isset( $seen[ $id ] ) ) {
			continue;
		}
		$movie_id = abh_beyond_movie_id( $id );
		if ( $movie_id < 1 ) {
			continue;
		}
		$row = abh_beyond_row_from_movie( $movie_id, $id );
		$hit = 0;
		if ( $genres && function_exists( 'abh_movie_related_fingerprint' ) ) {
			$other = abh_movie_related_fingerprint( $movie_id );
			foreach ( ( isset( $other['genres'] ) ? (array) $other['genres'] : array() ) as $g ) {
				if ( isset( $genres[ (string) $g ] ) ) {
					$hit++;
				}
			}
		}
		if ( $hit > 0 ) {
			$close[] = array( $hit, $row );
		} else {
			$rest[] = $row;
		}
	}
	usort(
		$close,
		static function ( $a, $b ) {
			return (int) $b[0] <=> (int) $a[0];
		}
	);
	foreach ( array_merge( array_column( $close, 1 ), $rest ) as $cand ) {
		$id = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
		if ( $id < 1 || isset( $seen[ $id ] ) ) {
			continue;
		}
		$seen[ $id ] = true;
		$card        = abh_beyond_card_from_cand( $cand, $home );
		if ( ! $card ) {
			continue;
		}
		$cards[] = $card;
		if ( count( $cards ) >= $limit ) {
			break;
		}
	}
	return $cards;
}

function abh_beyond_blocked_like( $tmdb, $home, $limit = ABH_BEYOND_RAIL_LIMIT ) {
	$tmdb  = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$home  = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	$limit = max( 1, min( ABH_BEYOND_RAIL_LIMIT, (int) $limit ) );
	if ( $tmdb === '' || $home === '' ) {
		return array();
	}
	$cache_key = abh_beyond_wtd_key( $home, $limit, $tmdb );
	$cached    = get_transient( $cache_key );
	// An empty array is a real cache hit, so a first pass that found nothing
	// used to freeze the rail blank until the short TTL expired -- even when
	// the similar-title pool had not been built yet.
	if ( is_array( $cached ) && ( $cached || ! abh_beyond_has_more( $tmdb ) ) ) {
		return $cached;
	}

	$out      = array();
	$seen     = array( (int) $tmdb => true );
	$prefetch = array();
	$cands    = get_transient( abh_beyond_candidate_cache_key( $tmdb ) );
	if ( is_array( $cands ) ) {
		// Discovery titles first. Catalog films already have provider snapshots, so
		// a mixed walk hands the four slots to them whenever the similar titles
		// have not been looked up yet -- which is why the rail read as a catalog
		// sampler. Catalog films now only take slots the discovery pool leaves.
		$pools = abh_beyond_split_candidates( $cands );
		foreach ( array( $pools['off'], $pools['on'] ) as $pool ) {
			foreach ( $pool as $cand ) {
				$id = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
				if ( $id < 1 || isset( $seen[ $id ] ) ) {
					continue;
				}
				$seen[ $id ] = true;
				if ( ! abh_beyond_has_snapshot( $id ) ) {
					$prefetch[] = $id;
					continue;
				}
				$card = abh_beyond_card_from_cand( $cand, $home );
				if ( $card ) {
					$out[] = $card;
					if ( count( $out ) >= $limit ) {
						break 2;
					}
				}
			}
		}
	}
	if ( count( $out ) < $limit && ! is_array( $cands ) ) {
		$out = abh_beyond_loose_fill( $tmdb, $home, $out, $limit, $seen );
	}
	if ( $prefetch ) {
		// Part of the pool has never been pulled, so this list is provisional:
		// hold it briefly and let the background pass widen it.
		abh_beyond_store_rail( $tmdb, $home, $limit, $out );
		abh_beyond_kick( $tmdb, $prefetch );
		return $out;
	}
	if ( ! is_array( $cands ) ) {
		abh_beyond_kick( $tmdb );
	}

	abh_beyond_store_rail( $tmdb, $home, $limit, $out );
	return $out;
}

add_action(
	'abh_beyond_prefetch',
	static function ( $ids, $source = '' ) {
		$source = preg_match( '/^[0-9]+$/', (string) $source ) ? (string) $source : '';
		if ( $source !== '' ) {
			abh_beyond_tmdb_candidates( $source );
			if ( ! $ids ) {
				$ids = array();
				foreach ( abh_beyond_tmdb_candidates( $source ) as $row ) {
					$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
					if ( $id > 0 && ! abh_beyond_fetch_attempted( $id ) ) {
						$ids[] = $id;
					}
				}
			}
		}
		if ( function_exists( 'abh_offers_refresh' ) ) {
			foreach ( array_slice( array_values( array_unique( array_map( 'intval', (array) $ids ) ) ), 0, 20 ) as $id ) {
				if ( $id > 0 ) {
					abh_offers_refresh( (string) $id );
				}
			}
		}
		if ( $source !== '' && function_exists( 'abh_beyond_forget' ) ) {
			abh_beyond_forget( $source );
		}
		if ( $source !== '' ) {
			delete_transient( 'abh_beyond_kick_' . $source );
		}
	},
	10,
	2
);

/** Drop the cached rails for a film (every home country). Used by tests and refreshes. */
function abh_beyond_forget( $tmdb ) {
	global $wpdb;
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return;
	}
	$like  = $wpdb->esc_like( '_transient_abh_wtd_v' . ABH_BEYOND_CACHE_VERSION . '_' ) . '%' . $wpdb->esc_like( '_' . $tmdb );
	$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	foreach ( (array) $names as $name ) {
		if ( strpos( (string) $name, '_transient_' ) === 0 ) {
			delete_transient( substr( (string) $name, 11 ) );
		}
	}
}

/**
 * Payload for the TV app and the site markup. Shape is deliberately small: the
 * home country and a list of "blocked" cards.
 *
 * @return array{home:string,home_name:string,blocked:array[]}
 */
function abh_beyond_for_payload( $tmdb, $home = '' ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$home = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	if ( $home === '' && function_exists( 'abh_visitor_country' ) ) {
		$home = abh_visitor_country();
	}
	return array(
		'tmdb'      => $tmdb,
		'home'      => $home,
		'home_name' => function_exists( 'abh_offers_country_name' ) ? abh_offers_country_name( $home ) : $home,
		'blocked'   => $tmdb !== '' ? abh_beyond_blocked_like( $tmdb, $home, ABH_BEYOND_PAGE_LIMIT ) : array(),
	);
}

/**
 * Site markup: the heading plus the rail. Always rendered on a film page so
 * new catalogue titles keep the column even before similar films qualify.
 */
function abh_beyond_markup( $beyond ) {
	if ( ! is_array( $beyond ) ) {
		return '';
	}
	$cards = ( isset( $beyond['blocked'] ) && is_array( $beyond['blocked'] ) )
		? array_slice( $beyond['blocked'], 0, ABH_BEYOND_PAGE_LIMIT )
		: array();
	$tmdb    = isset( $beyond['tmdb'] ) ? preg_replace( '/[^0-9]/', '', (string) $beyond['tmdb'] ) : '';
	$pending = false;
	$html    = '<div class="abh-beyond"';
	if ( $tmdb !== '' ) {
		$html .= ' data-tmdb="' . esc_attr( $tmdb ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_beyond_rail' ) ) . '"';
		// A rail short of four asks for the rest after paint. Loose catalogue
		// fills still ask once the similar-title pool has not been built, so a
		// closer neighbour can replace them.
		$pool_ready = is_array( get_transient( abh_beyond_candidate_cache_key( $tmdb ) ) );
		$pending    = ( count( $cards ) < ABH_BEYOND_PAGE_LIMIT && abh_beyond_has_more( $tmdb ) ) || ! $pool_ready;
		if ( $pending ) {
			$html .= ' data-pending="1"';
		}
	}
	$html .= '>';
	$html .= '<p class="abh-justwatch-title">Movies they don&#8217;t want you to see</p>';
	$html .= '<p class="abh-justwatch-empty">Related movies only streaming in other territories</p>';
	if ( $cards ) {
		$html .= abh_beyond_blocked_markup( $cards );
	} elseif ( $pending ) {
		$html .= '<div class="abh-beyond-wait" role="status">';
		$html .= '<div class="abh-beyond-bar" aria-hidden="true"><span></span></div>';
		$html .= '<p class="abh-beyond-wait-copy">Looking for matches&hellip;</p>';
		$html .= '</div>';
	}
	$html .= abh_beyond_ensure_script();
	$html .= '</div>';
	return $html;
}

function abh_beyond_blocked_markup( $cards ) {
	$cards = array_filter( (array) $cards, static function ( $card ) {
		return is_array( $card ) && ! empty( $card['country_names'] );
	} );
	if ( ! $cards ) {
		return '';
	}
	$n    = count( $cards );
	$html = '<div class="abh-beyond-mlt"><ul class="abh-beyond-mlt-list" style="--abh-wtd-n:' . (int) $n . '">';
	foreach ( $cards as $card ) {
		$title   = isset( $card['title'] ) ? (string) $card['title'] : '';
		$year    = isset( $card['year'] ) ? (string) $card['year'] : '';
		$caption = $year !== '' ? $title . ' (' . $year . ')' : $title;
		$poster  = isset( $card['poster'] ) ? (string) $card['poster'] : '';
		$current = ! empty( $card['current'] );
		$names   = (array) $card['country_names'];
		$shown   = array_slice( $names, 0, 4 );
		$more    = count( $names ) - count( $shown );
		$where   = implode( ' · ', $shown ) . ( $more > 0 ? ' +' . $more . ' more' : '' );
		$tmdb    = (int) $card['tmdb'];
		$link    = ! empty( $card['permalink'] ) ? (string) $card['permalink'] : '#abh-beyond';
		$ensure  = empty( $card['permalink'] ) && $tmdb > 0;

		$inner = '';
		if ( $poster !== '' ) {
			$inner .= '<img src="' . esc_url( $poster ) . '" alt="" width="120" height="180" loading="lazy" />';
		} else {
			$inner .= '<span class="abh-beyond-mlt-placeholder" aria-hidden="true"></span>';
		}
		if ( $current ) {
			$inner .= '<span class="abh-beyond-mlt-this">This film</span>';
		}
		if ( ! empty( $card['permalink'] ) && function_exists( 'abh_discuss_count_badge' ) ) {
			$movie_id = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $tmdb ) : 0;
			if ( $movie_id > 0 ) {
				$inner .= abh_discuss_count_badge( $movie_id );
			}
		}
		$inner .= '<span class="abh-beyond-mlt-name">' . esc_html( $caption ) . '</span>';
		$inner .= '<span class="abh-beyond-mlt-services">' . esc_html( 'Streaming in ' . $where ) . '</span>';

		$html .= '<li class="abh-beyond-mlt-card' . ( $current ? ' is-current' : '' ) . '">';
		$html .= '<a class="abh-beyond-mlt-link" href="' . esc_url( $link ) . '"';
		if ( $ensure ) {
			$html .= ' data-ensure-tmdb="' . esc_attr( (string) $tmdb ) . '"';
		}
		$html .= '>' . $inner . '</a>';
		$html .= '</li>';
	}
	$html .= '</ul></div>';
	return $html;
}

/**
 * Split a ranked pool into the titles that have no movie page yet (discovery)
 * and the ones that already do (catalog). Order inside each half is the rank
 * order it came in with.
 *
 * The split exists because the two halves are not equally ready to judge:
 * catalog films already hold provider snapshots, so a walk over the mixed pool
 * answered with catalog cast -- four solid cards that were all films the site
 * already covers. Discovery titles without a snapshot were skipped instead of
 * fetched, because the pool order put catalog films ahead of them and the four
 * slots filled first. Walking discovery first spends the fetch budget where a
 * new film can actually be found.
 *
 * @return array{off:array[],on:array[]} off = no movie page, on = catalog.
 */
function abh_beyond_split_candidates( $cands ) {
	$off = array();
	$on  = array();
	foreach ( (array) $cands as $cand ) {
		$id = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
		if ( $id < 1 || abh_beyond_is_featured( $id ) ) {
			continue;
		}
		if ( abh_beyond_is_catalog_title( $id ) ) {
			$on[] = $cand;
		} else {
			$off[] = $cand;
		}
	}
	return array( 'off' => $off, 'on' => $on );
}

/**
 * Fetch similar titles and their providers now. Used by the after-paint
 * request so the first HTML of a new catalogue page stays cheap.
 *
 * @return array[]
 */
function abh_beyond_cards_from_candidates( $tmdb, $cands, $home, $limit, $refresh = 0 ) {
	$tmdb    = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$home    = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	$limit   = max( 1, min( ABH_BEYOND_RAIL_LIMIT, (int) $limit ) );
	$refresh = max( 0, (int) $refresh );
	$seen    = array( (int) $tmdb => true );
	$out     = array();
	$look    = 0;
	// Discovery first, catalog as backfill: the whole refresh budget goes to
	// titles that have no movie page yet, and a catalog film only takes a slot
	// the discovery pool leaves empty.
	$pools   = abh_beyond_split_candidates( $cands );
	foreach ( array( $pools['off'], $pools['on'] ) as $pool ) {
		foreach ( $pool as $cand ) {
			$id = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			if ( ! abh_beyond_has_snapshot( $id ) ) {
				if ( $look >= $refresh || ! function_exists( 'abh_offers_refresh' ) ) {
					continue;
				}
				abh_offers_refresh( (string) $id );
				$look++;
				if ( ! abh_beyond_has_snapshot( $id ) ) {
					continue;
				}
			}
			$card = abh_beyond_card_from_cand( $cand, $home );
			if ( $card ) {
				$out[] = $card;
				if ( count( $out ) >= $limit ) {
					break 2;
				}
			}
		}
	}
	if ( count( $out ) < $limit && ! is_array( $cands ) ) {
		$out = abh_beyond_loose_fill( $tmdb, $home, $out, $limit, $seen );
	}
	return $out;
}

function abh_beyond_store_rail( $tmdb, $home, $limit, $cards ) {
	$cards = (array) $cards;
	$full  = count( $cards ) >= max( 1, (int) $limit );
	set_transient(
		abh_beyond_wtd_key( $home, $limit, $tmdb ),
		$cards,
		$full ? ABH_BEYOND_WTD_TTL : ABH_BEYOND_SHORT_TTL
	);
}

function abh_beyond_rescore( $tmdb, $homes = array(), $limit = ABH_BEYOND_RAIL_LIMIT ) {
	$tmdb  = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$limit = max( 1, min( ABH_BEYOND_RAIL_LIMIT, (int) $limit ) );
	if ( $tmdb === '' ) {
		return;
	}
	$cands = get_transient( abh_beyond_candidate_cache_key( $tmdb ) );
	if ( ! is_array( $cands ) || ! $cands ) {
		return;
	}
	$homes = $homes ? $homes : abh_beyond_cron_homes();
	foreach ( $homes as $home ) {
		$home = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
		if ( $home === '' ) {
			continue;
		}
		abh_beyond_store_rail( $tmdb, $home, $limit, abh_beyond_cards_from_candidates( $tmdb, $cands, $home, $limit, 0 ) );
	}
}

function abh_beyond_populate( $tmdb, $home = '', $limit = ABH_BEYOND_RAIL_LIMIT, $force = false, $refresh = 40 ) {
	$tmdb  = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$limit = max( 1, min( ABH_BEYOND_RAIL_LIMIT, (int) $limit ) );
	if ( $tmdb === '' ) {
		return array();
	}
	$home = $home !== '' ? $home : ( function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US' );
	$home = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	$cands = abh_beyond_tmdb_candidates( $tmdb, $force );
	$out   = abh_beyond_cards_from_candidates( $tmdb, $cands, $home, $limit, $refresh );
	// A pool that ran dry without filling the rail is the one case worth another
	// TMDB page: append it as a reserve and walk the wider pool with the rest of
	// the lookup budget, so a three-card rail can still reach four on this pass.
	if ( count( $out ) < $limit && abh_beyond_widen( $tmdb ) > 0 ) {
		$wider = get_transient( abh_beyond_candidate_cache_key( $tmdb ) );
		if ( is_array( $wider ) && $wider ) {
			$cands = $wider;
			$out   = abh_beyond_cards_from_candidates( $tmdb, $cands, $home, $limit, max( 4, (int) ( $refresh / 2 ) ) );
		}
	}
	abh_beyond_forget( $tmdb );
	if ( $cands ) {
		set_transient( abh_beyond_candidate_cache_key( $tmdb ), $cands, ABH_BEYOND_CAND_TTL );
	}
	abh_beyond_store_rail( $tmdb, $home, $limit, $out );
	return $out;
}

function abh_ajax_beyond_rail() {
	check_ajax_referer( 'abh_beyond_rail', 'nonce' );
	$tmdb = isset( $_POST['tmdb'] ) ? preg_replace( '/[^0-9]/', '', (string) wp_unslash( $_POST['tmdb'] ) ) : '';
	if ( $tmdb === '' ) {
		wp_send_json_error( array( 'message' => 'Missing film.' ), 400 );
	}
	$home = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	// Twelve fresh lookups per request keeps the after-paint call quick, plus one
	// extra TMDB page when that pool runs dry; a rail still short afterwards asks
	// again on the next view.
	$cards = abh_beyond_populate( $tmdb, $home, ABH_BEYOND_PAGE_LIMIT, false, 20 );
	wp_send_json_success(
		array(
			'html' => abh_beyond_blocked_markup( $cards ),
			// Tells the script a deeper page or an unlooked-up name is left, so
			// it asks once or twice more instead of settling for a short rail.
			'more' => count( (array) $cards ) < ABH_BEYOND_PAGE_LIMIT && abh_beyond_has_more( $tmdb ),
		)
	);
}

add_action( 'wp_ajax_abh_beyond_rail', 'abh_ajax_beyond_rail' );
add_action( 'wp_ajax_nopriv_abh_beyond_rail', 'abh_ajax_beyond_rail' );

function abh_beyond_movies_after( $after_id, $limit ) {
	global $wpdb;
	$after_id = (int) $after_id;
	$limit    = max( 1, min( 80, (int) $limit ) );
	$ids      = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'movie' AND post_status = 'publish' AND ID > %d ORDER BY ID ASC LIMIT %d",
			$after_id,
			$limit * 3
		)
	);
	$out = array();
	foreach ( (array) $ids as $post_id ) {
		$post_id = (int) $post_id;
		$tmdb    = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) abh_tmdb_id_from_movie( $post_id ) : '';
		if ( $tmdb === '' ) {
			continue;
		}
		$out[] = array(
			'post_id' => $post_id,
			'tmdb'    => $tmdb,
		);
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

function abh_beyond_discover_due( $limit = 40 ) {
	$limit = max( 1, min( 80, (int) $limit ) );
	$after = (int) get_option( 'abh_beyond_discover_after', 0 );
	$batch = abh_beyond_movies_after( $after, $limit );
	if ( count( $batch ) < $limit ) {
		$have = array();
		foreach ( $batch as $row ) {
			$have[ (int) $row['post_id'] ] = true;
		}
		foreach ( abh_beyond_movies_after( 0, $limit ) as $row ) {
			if ( isset( $have[ (int) $row['post_id'] ] ) ) {
				continue;
			}
			$batch[] = $row;
			if ( count( $batch ) >= $limit ) {
				break;
			}
		}
	}
	if ( ! $batch ) {
		return array();
	}
	$last = $batch[ count( $batch ) - 1 ];
	update_option( 'abh_beyond_discover_after', (int) $last['post_id'], false );
	return $batch;
}

function abh_beyond_rescore_cron() {
	$query = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'ignore_sticky_posts'    => true,
		)
	);
	foreach ( $query->posts as $post_id ) {
		$tmdb = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) abh_tmdb_id_from_movie( $post_id ) : '';
		if ( $tmdb !== '' ) {
			abh_beyond_rescore( $tmdb );
		}
	}
}

function abh_beyond_discover_cron() {
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return;
	}
	foreach ( abh_beyond_discover_due( 40 ) as $row ) {
		abh_beyond_populate( $row['tmdb'], 'US', 4, true );
		abh_beyond_rescore( $row['tmdb'] );
	}
}

add_action( 'abh_beyond_rescore_cron', 'abh_beyond_rescore_cron' );
add_action( 'abh_beyond_discover_cron', 'abh_beyond_discover_cron' );

add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( 'abh_beyond_rescore_cron' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'abh_beyond_rescore_cron' );
		}
		if ( function_exists( 'abh_tmdb_api_key' ) && abh_tmdb_api_key() !== '' ) {
			if ( ! wp_next_scheduled( 'abh_beyond_discover_cron' ) ) {
				wp_schedule_event( time() + 4 * HOUR_IN_SECONDS, 'daily', 'abh_beyond_discover_cron' );
			}
		} else {
			wp_clear_scheduled_hook( 'abh_beyond_discover_cron' );
		}
	}
);

function abh_beyond_ensure_script() {
	static $done = false;
	if ( $done ) {
		return '';
	}
	$done = true;
	return <<<'JS'
<script>
(function () {
  var box = document.querySelector(".abh-beyond[data-pending]");
  if (box) {
    var tmdb = String(box.getAttribute("data-tmdb") || "").replace(/\D/g, "");
    var ajax = box.getAttribute("data-ajax");
    var nonce = box.getAttribute("data-nonce");
    if (tmdb && ajax && nonce) {
      box.setAttribute("aria-busy", "true");
      var tries = 0;
      var ask = function () {
        tries++;
        var body = new URLSearchParams();
        body.set("action", "abh_beyond_rail");
        body.set("nonce", nonce);
        body.set("tmdb", tmdb);
        fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          var pack = data && data.success && data.data ? data.data : null;
          if (pack && pack.html) {
            // A rail that rendered short is topped up here, so replace the list
            // it already has instead of stacking a second one under it.
            var have = box.querySelector(".abh-beyond-mlt");
            if (have) {
              have.outerHTML = pack.html;
            } else {
              box.insertAdjacentHTML("beforeend", pack.html);
            }
          }
          var cards = box.querySelectorAll(".abh-beyond-mlt-card").length;
          if (cards) {
            var wait = box.querySelector(".abh-beyond-wait");
            if (wait) wait.remove();
            box.removeAttribute("aria-busy");
          }
          // The pool ran dry short of four but TMDB has another page: ask again
          // rather than leave the row at three. Capped so a film with no
          // geo-blocked neighbours cannot keep the request going.
          if (pack && pack.more && cards < 4 && tries < 3) {
            setTimeout(ask, 2500);
            return;
          }
          box.removeAttribute("aria-busy");
          box.removeAttribute("data-pending");
          var wait = box.querySelector(".abh-beyond-wait");
          if (wait) wait.remove();
        }).catch(function () {
          if (tries < 3) {
            setTimeout(ask, 2500);
            return;
          }
          box.removeAttribute("aria-busy");
          box.removeAttribute("data-pending");
          var wait = box.querySelector(".abh-beyond-wait");
          if (wait) wait.remove();
        });
      };
      ask();
    }
  }
  document.addEventListener("click", function (e) {
    var a = e.target.closest("a.abh-beyond-mlt-link[data-ensure-tmdb]");
    if (!a) return;
    var tmdb = String(a.getAttribute("data-ensure-tmdb") || "").replace(/\D/g, "");
    var form = document.querySelector(".abh-movie-search");
    var ajax = form && form.getAttribute("data-ajax");
    var nonce = form && form.getAttribute("data-nonce");
    if (!tmdb || !ajax || !nonce) return;
    e.preventDefault();
    if (a.getAttribute("aria-busy")) return;
    a.setAttribute("aria-busy", "true");
    var body = new URLSearchParams();
    body.set("action", "abh_ensure_movie");
    body.set("nonce", nonce);
    body.set("tmdb_id", tmdb);
    body.set("source", "search");
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (data && data.success && data.data && data.data.url) {
        window.location.href = data.data.url;
        return;
      }
      a.removeAttribute("aria-busy");
    }).catch(function () { a.removeAttribute("aria-busy"); });
  });
})();
</script>
JS;
}
