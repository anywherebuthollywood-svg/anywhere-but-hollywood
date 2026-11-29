<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'ABH_TMDB_SEARCH_TIMEOUT' ) ) {
	define( 'ABH_TMDB_SEARCH_TIMEOUT', 4 );
}

function abh_tmdb_get_json( $path, $args = array(), $timeout = 20 ) {
	$key = abh_tmdb_api_key();
	if ( $key === '' ) {
		return null;
	}
	$args['api_key'] = $key;
	$url             = add_query_arg( $args, 'https://api.themoviedb.org/3/' . ltrim( $path, '/' ) );
	$timeout         = (int) $timeout;
	if ( $timeout < 1 ) {
		$timeout = 20;
	}
	$res = wp_remote_get( $url, array( 'timeout' => $timeout ) );
	if ( is_wp_error( $res ) ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	return is_array( $data ) ? $data : null;
}

function abh_tmdb_normalize_title( $title ) {
	if ( function_exists( 'abh_normalize_movie_title' ) ) {
		return abh_normalize_movie_title( $title );
	}
	return strtolower( (string) $title );
}

function abh_tmdb_row_matches_title( $row, $title ) {
	$want = abh_tmdb_normalize_title( $title );
	if ( $want === '' || ! is_array( $row ) ) {
		return false;
	}
	$cands = array(
		isset( $row['title'] ) ? $row['title'] : '',
		isset( $row['original_title'] ) ? $row['original_title'] : '',
	);
	foreach ( $cands as $cand ) {
		if ( $cand !== '' && abh_tmdb_normalize_title( $cand ) === $want ) {
			return true;
		}
	}
	return false;
}

function abh_tmdb_pick_result( $results, $title, $year ) {
	$named = array();
	foreach ( (array) $results as $row ) {
		if ( abh_tmdb_row_matches_title( $row, $title ) ) {
			$named[] = $row;
		}
	}
	if ( ! $named ) {
		return null;
	}
	$year = (string) $year;
	if ( $year !== '' ) {
		foreach ( $named as $row ) {
			$rd = isset( $row['release_date'] ) ? substr( (string) $row['release_date'], 0, 4 ) : '';
			if ( $rd === $year ) {
				return $row;
			}
		}
	}
	return $named[0];
}

function abh_tmdb_search_movie( $title, $year ) {
	$title = trim( (string) $title );
	$year  = (string) $year;
	if ( $title === '' ) {
		return null;
	}
	if ( $year !== '' ) {
		$data = abh_tmdb_get_json(
			'search/movie',
			array(
				'query'         => $title,
				'year'          => $year,
				'include_adult' => 'false',
			)
		);
		$results = isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array();
		$hit     = abh_tmdb_pick_result( $results, $title, $year );
		if ( $hit ) {
			return $hit;
		}
	}
	$data = abh_tmdb_get_json(
		'search/movie',
		array(
			'query'         => $title,
			'include_adult' => 'false',
		)
	);
	$all = isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array();
	return abh_tmdb_pick_result( $all, $title, $year );
}

/**
 * TMDB movie payload, memoized for 12h.
 *
 * One click fetches this twice: abh_ensure_movie_page_from_tmdb() needs it to
 * build the post, then abh_ajax_ensure_movie() asks again to guess categories.
 * Failures are deliberately not cached so a transient TMDB error still retries.
 *
 * @param int|string $tmdb_id TMDB id.
 * @return array|null
 */
function abh_tmdb_movie_payload( $tmdb_id ) {
	$tmdb_id = (int) $tmdb_id;
	if ( $tmdb_id < 1 ) {
		return null;
	}
	$cache_key = 'abh_tmdb_payload_' . $tmdb_id;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && ! empty( $cached['id'] ) ) {
		return $cached;
	}
	$data = abh_tmdb_get_json(
		'movie/' . $tmdb_id,
		array(
			'language'                 => 'en-US',
			'append_to_response'       => 'credits,release_dates,keywords,videos',
			'include_video_language'   => 'en,null',
		)
	);
	if ( ! is_array( $data ) || empty( $data['id'] ) ) {
		return null;
	}
	set_transient( $cache_key, $data, 12 * HOUR_IN_SECONDS );
	return $data;
}

/**
 * Best YouTube trailer from a TMDB movie payload.
 *
 * Prefers an official Trailer, then any Trailer, then a Teaser, newest first.
 *
 * @param array $details TMDB movie payload with appended `videos`.
 * @return array{key:string,url:string,site:string,name:string} Empty strings when none.
 */
function abh_tmdb_pick_trailer( $details ) {
	$none    = array( 'key' => '', 'url' => '', 'site' => '', 'name' => '' );
	$results = isset( $details['videos']['results'] ) && is_array( $details['videos']['results'] )
		? $details['videos']['results']
		: array();
	if ( ! $results ) {
		return $none;
	}
	$type_rank = array( 'Trailer' => 3, 'Teaser' => 2 );
	$best      = null;
	$best_key  = array( -1, -1, 0 );
	foreach ( $results as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$site = isset( $row['site'] ) ? (string) $row['site'] : '';
		$key  = isset( $row['key'] ) ? trim( (string) $row['key'] ) : '';
		if ( strtolower( $site ) !== 'youtube' || $key === '' ) {
			continue;
		}
		$type = isset( $row['type'] ) ? (string) $row['type'] : '';
		if ( ! isset( $type_rank[ $type ] ) ) {
			continue;
		}
		$rank = array(
			$type_rank[ $type ],
			! empty( $row['official'] ) ? 1 : 0,
			isset( $row['published_at'] ) ? strtotime( (string) $row['published_at'] ) : 0,
		);
		if ( $rank > $best_key ) {
			$best_key = $rank;
			$best     = array(
				'key'  => $key,
				'url'  => 'https://www.youtube.com/watch?v=' . rawurlencode( $key ),
				'site' => 'YouTube',
				'name' => isset( $row['name'] ) ? trim( (string) $row['name'] ) : '',
			);
		}
	}
	return $best ? $best : $none;
}

/**
 * YouTube id for a movie page, filling it from TMDB when the post was minted
 * without videos (a cache hit from before trailers were appended, or an
 * existing stub that skipped a full meta write).
 *
 * @param int $post_id Movie post ID.
 * @return string YouTube video id, or '' when none.
 */
function abh_movie_ensure_trailer_key( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return '';
	}
	$key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post_id, 'cf_trailer_key', true ) );
	if ( $key !== '' ) {
		return $key;
	}
	$locks = get_post_meta( $post_id, 'abh_film_fact_locks', true );
	if ( is_array( $locks ) && ( in_array( 'cf_trailer_key', $locks, true ) || in_array( 'cf_trailer_url', $locks, true ) ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( get_post_meta( $post_id, 'cf_tmdb_id', true ) )
		: preg_replace( '/[^0-9]/', '', (string) get_post_meta( $post_id, 'cf_tmdb_id', true ) );
	if ( $tmdb === '' ) {
		$slug = (string) get_post_field( 'post_name', $post_id );
		$tmdb = preg_match( '/^[0-9]+$/', $slug ) ? $slug : '';
	}
	if ( $tmdb === '' || ! function_exists( 'abh_tmdb_movie_payload' ) ) {
		return '';
	}
	$details = abh_tmdb_movie_payload( $tmdb );
	if ( ! is_array( $details ) || ! isset( $details['videos'] ) ) {
		delete_transient( 'abh_tmdb_payload_' . (int) $tmdb );
		$details = abh_tmdb_movie_payload( $tmdb );
	}
	$trailer = abh_tmdb_pick_trailer( is_array( $details ) ? $details : array() );
	if ( $trailer['key'] === '' ) {
		return '';
	}
	update_post_meta( $post_id, 'cf_trailer_key', $trailer['key'] );
	update_post_meta( $post_id, 'cf_trailer_url', $trailer['url'] );
	update_post_meta( $post_id, 'cf_trailer_site', $trailer['site'] );
	update_post_meta( $post_id, 'cf_trailer_name', $trailer['name'] );
	return $trailer['key'];
}

/**
 * YouTube video id from a trailer link a person pasted, or '' when it is not YouTube.
 *
 * Inverse of the URL built above. Accepts the shapes staff actually paste:
 * watch links, youtu.be short links, shorts, embeds, live, and a bare video id.
 * The player is YouTube-only, so anything else returns ''.
 *
 * @param string $url Pasted trailer URL or video id.
 * @return string Video id, or '' when the value is not a YouTube video.
 */
function abh_trailer_key_from_url( $url ) {
	$url = trim( (string) $url );
	if ( $url === '' ) {
		return '';
	}
	// A bare video id, with no scheme, host, or query of its own.
	if ( strpos( $url, '/' ) === false && strpos( $url, ':' ) === false ) {
		return preg_match( '/^[A-Za-z0-9_-]{6,}$/', $url ) ? $url : '';
	}
	$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( $host === 'youtu.be' ) {
		return preg_match( '#^/([A-Za-z0-9_-]{6,})#', $path, $m ) ? $m[1] : '';
	}
	if ( ! preg_match( '~(^|\.)youtube(-nocookie)?\.com$~', $host ) ) {
		return '';
	}
	if ( preg_match( '#^/(?:embed|shorts|v|live)/([A-Za-z0-9_-]{6,})#', $path, $m ) ) {
		return $m[1];
	}
	if ( $query !== '' ) {
		$args = array();
		parse_str( $query, $args );
		if ( isset( $args['v'] ) && preg_match( '/^[A-Za-z0-9_-]{6,}$/', (string) $args['v'] ) ) {
			return (string) $args['v'];
		}
	}
	return '';
}

/**
 * Prefer US theatrical certification; fall back to any US cert, then first non-empty.
 */
function abh_tmdb_certification( $details, $prefer_country = 'US' ) {
	$results = isset( $details['release_dates']['results'] ) && is_array( $details['release_dates']['results'] )
		? $details['release_dates']['results']
		: array();
	if ( ! $results ) {
		return '';
	}
	$pick_from = function ( $rows ) {
		$theatrical = '';
		$any        = '';
		foreach ( (array) $rows as $row ) {
			$cert = isset( $row['certification'] ) ? trim( (string) $row['certification'] ) : '';
			if ( $cert === '' ) {
				continue;
			}
			$type = isset( $row['type'] ) ? (int) $row['type'] : 0;
			if ( $any === '' ) {
				$any = $cert;
			}
			// 2 = limited theatrical, 3 = theatrical.
			if ( in_array( $type, array( 2, 3 ), true ) && $theatrical === '' ) {
				$theatrical = $cert;
			}
		}
		return $theatrical !== '' ? $theatrical : $any;
	};

	$fallback = '';
	foreach ( $results as $country ) {
		$code = isset( $country['iso_3166_1'] ) ? strtoupper( (string) $country['iso_3166_1'] ) : '';
		$hit  = $pick_from( isset( $country['release_dates'] ) ? $country['release_dates'] : array() );
		if ( $hit === '' ) {
			continue;
		}
		if ( $code === strtoupper( $prefer_country ) ) {
			return $hit;
		}
		if ( $fallback === '' ) {
			$fallback = $hit;
		}
	}
	return $fallback;
}

/**
 * US theatrical release date (Y-m-d) when present and different enough to keep.
 */
function abh_tmdb_theatrical_release( $details, $prefer_country = 'US' ) {
	$results = isset( $details['release_dates']['results'] ) && is_array( $details['release_dates']['results'] )
		? $details['release_dates']['results']
		: array();
	foreach ( $results as $country ) {
		$code = isset( $country['iso_3166_1'] ) ? strtoupper( (string) $country['iso_3166_1'] ) : '';
		if ( $code !== strtoupper( $prefer_country ) ) {
			continue;
		}
		foreach ( (array) ( isset( $country['release_dates'] ) ? $country['release_dates'] : array() ) as $row ) {
			$type = isset( $row['type'] ) ? (int) $row['type'] : 0;
			if ( ! in_array( $type, array( 2, 3 ), true ) ) {
				continue;
			}
			$raw = isset( $row['release_date'] ) ? (string) $row['release_date'] : '';
			if ( $raw === '' ) {
				continue;
			}
			$ts = strtotime( $raw );
			return $ts ? gmdate( 'Y-m-d', $ts ) : substr( $raw, 0, 10 );
		}
	}
	return '';
}

/**
 * US physical (disc) street date (Y-m-d) when TMDB carries one.
 *
 * Type 5 is the physical release, and it is the only disc date that exists
 * before the disc does: eBay, UPCitemdb and UPCMDB are all lookups that answer
 * with a record or with nothing, so a disc is announced through TMDB or not at
 * all. That is what lets the catalog searches wait for a disc instead of
 * inferring one from the theatrical date.
 *
 * The earliest row is the disc's own street date, as the earliest of the film's
 * own dates is its release: a 4K re-release of a 1999 film does not give the
 * film a 2026 disc date, and the 1999 disc still exists.
 *
 * '' means TMDB says nothing about a disc, which is common for catalog and
 * smaller titles, so callers must read it as unknown rather than as "no disc".
 */
function abh_tmdb_physical_release( $details, $prefer_country = 'US' ) {
	$results = isset( $details['release_dates']['results'] ) && is_array( $details['release_dates']['results'] )
		? $details['release_dates']['results']
		: array();
	$dates = array();
	foreach ( $results as $country ) {
		$code = isset( $country['iso_3166_1'] ) ? strtoupper( (string) $country['iso_3166_1'] ) : '';
		if ( $code !== strtoupper( $prefer_country ) ) {
			continue;
		}
		foreach ( (array) ( isset( $country['release_dates'] ) ? $country['release_dates'] : array() ) as $row ) {
			$type = isset( $row['type'] ) ? (int) $row['type'] : 0;
			if ( $type !== 5 ) {
				continue;
			}
			$raw = isset( $row['release_date'] ) ? (string) $row['release_date'] : '';
			if ( $raw === '' ) {
				continue;
			}
			$ts      = strtotime( $raw );
			$dates[] = $ts ? gmdate( 'Y-m-d', $ts ) : substr( $raw, 0, 10 );
		}
	}
	if ( ! $dates ) {
		return '';
	}
	sort( $dates );
	return $dates[0];
}

/**
 * US digital (buy/rent) street date (Y-m-d) when TMDB carries one.
 *
 * Type 4 is the digital release: the day the film can be bought or rented. It
 * is deliberately not read as "streaming", because it is not one. Subscription
 * and ad-supported availability is not a date at all, it is a set of offers
 * JustWatch tracks per country and abh_tmdb_watch_providers() reads, so the two
 * are kept apart on purpose: a catalog title can sit on a service years before
 * or years after its digital street date, and each answers a different question.
 *
 * The earliest row is the digital street date, by the same rule the disc date
 * uses: the earliest of the film's own dates is its release, so a later
 * re-listing of an old film does not move its date.
 *
 * '' means TMDB says nothing about a digital release, which is common for
 * catalog and smaller titles, so callers must read it as unknown rather than as
 * "never".
 */
function abh_tmdb_digital_release( $details, $prefer_country = 'US' ) {
	$results = isset( $details['release_dates']['results'] ) && is_array( $details['release_dates']['results'] )
		? $details['release_dates']['results']
		: array();
	$dates = array();
	foreach ( $results as $country ) {
		$code = isset( $country['iso_3166_1'] ) ? strtoupper( (string) $country['iso_3166_1'] ) : '';
		if ( $code !== strtoupper( $prefer_country ) ) {
			continue;
		}
		foreach ( (array) ( isset( $country['release_dates'] ) ? $country['release_dates'] : array() ) as $row ) {
			$type = isset( $row['type'] ) ? (int) $row['type'] : 0;
			if ( $type !== 4 ) {
				continue;
			}
			$raw = isset( $row['release_date'] ) ? (string) $row['release_date'] : '';
			if ( $raw === '' ) {
				continue;
			}
			$ts      = strtotime( $raw );
			$dates[] = $ts ? gmdate( 'Y-m-d', $ts ) : substr( $raw, 0, 10 );
		}
	}
	if ( ! $dates ) {
		return '';
	}
	sort( $dates );
	return $dates[0];
}

function abh_tmdb_crew_names( $crew, $jobs ) {
	$names = array();
	$jobs  = array_fill_keys( (array) $jobs, true );
	foreach ( (array) $crew as $c ) {
		$job = isset( $c['job'] ) ? (string) $c['job'] : '';
		if ( ! isset( $jobs[ $job ] ) ) {
			continue;
		}
		$name = isset( $c['name'] ) ? trim( (string) $c['name'] ) : '';
		if ( $name !== '' ) {
			$names[] = $name;
		}
	}
	return array_values( array_unique( $names ) );
}

/**
 * TMDB ids in a collection, earliest theatrical release first.
 *
 * @param int $collection_id TMDB collection id.
 * @return int[]
 */
function abh_tmdb_collection_part_ids( $collection_id ) {
	$collection_id = (int) $collection_id;
	if ( $collection_id < 1 ) {
		return array();
	}
	$key  = 'abh_tmdb_coll_parts_' . $collection_id;
	$have = get_transient( $key );
	if ( is_array( $have ) ) {
		return array_map( 'intval', $have );
	}
	$data = abh_tmdb_get_json(
		'collection/' . $collection_id,
		array( 'language' => 'en-US' )
	);
	$parts = array();
	if ( is_array( $data ) && ! empty( $data['parts'] ) && is_array( $data['parts'] ) ) {
		$rows = $data['parts'];
		usort(
			$rows,
			static function ( $a, $b ) {
				$da = isset( $a['release_date'] ) ? (string) $a['release_date'] : '';
				$db = isset( $b['release_date'] ) ? (string) $b['release_date'] : '';
				if ( $da === $db ) {
					return (int) ( isset( $a['id'] ) ? $a['id'] : 0 ) - (int) ( isset( $b['id'] ) ? $b['id'] : 0 );
				}
				if ( $da === '' ) {
					return 1;
				}
				if ( $db === '' ) {
					return -1;
				}
				return strcmp( $da, $db );
			}
		);
		foreach ( $rows as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id > 0 ) {
				$parts[] = $id;
			}
		}
		$parts = array_values( array_unique( $parts ) );
	}
	set_transient( $key, $parts, 12 * HOUR_IN_SECONDS );
	return $parts;
}

function abh_tmdb_fill_collection_parts_meta( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return;
	}
	if ( (int) get_post_meta( $post_id, 'cf_collection_part_index', true ) > 0 ) {
		return;
	}
	$coll_id = (int) preg_replace( '/\D/', '', (string) get_post_meta( $post_id, 'cf_collection_id', true ) );
	if ( $coll_id < 1 ) {
		return;
	}
	$tmdb  = function_exists( 'abh_tmdb_id_from_movie' ) ? (int) abh_tmdb_id_from_movie( $post_id ) : 0;
	$parts = abh_tmdb_collection_part_ids( $coll_id );
	update_post_meta( $post_id, 'cf_collection_parts', implode( ',', $parts ) );
	$at = ( $tmdb > 0 ) ? array_search( $tmdb, $parts, true ) : false;
	update_post_meta( $post_id, 'cf_collection_part_index', false === $at ? '' : (string) ( (int) $at + 1 ) );
}

function abh_movie_meta_from_tmdb( $details ) {
	$crew = isset( $details['credits']['crew'] ) ? $details['credits']['crew'] : array();
	$cast = isset( $details['credits']['cast'] ) ? $details['credits']['cast'] : array();
	$directors = abh_tmdb_crew_names( $crew, array( 'Director' ) );
	$writers   = abh_tmdb_crew_names(
		$crew,
		array( 'Writer', 'Screenplay', 'Author', 'Story', 'Novel' )
	);
	$producers = abh_tmdb_crew_names(
		$crew,
		array( 'Producer', 'Executive Producer' )
	);
	$camera = abh_tmdb_crew_names(
		$crew,
		array( 'Director of Photography', 'Cinematography' )
	);
	$music = abh_tmdb_crew_names(
		$crew,
		array( 'Original Music Composer', 'Music', 'Music Score' )
	);
	$top_cast = array();
	foreach ( array_slice( $cast, 0, 10 ) as $c ) {
		$top_cast[] = $c['name'] . ( ! empty( $c['character'] ) ? ' (' . $c['character'] . ')' : '' );
	}
	$poster = ! empty( $details['poster_path'] ) ? 'https://image.tmdb.org/t/p/w500' . $details['poster_path'] : '';
	$back   = ! empty( $details['backdrop_path'] ) ? 'https://image.tmdb.org/t/p/w1280' . $details['backdrop_path'] : '';
	$year   = ! empty( $details['release_date'] ) ? substr( $details['release_date'], 0, 4 ) : '';
	$coll   = ( ! empty( $details['belongs_to_collection'] ) && is_array( $details['belongs_to_collection'] ) )
		? $details['belongs_to_collection']
		: array();
	$coll_poster = ! empty( $coll['poster_path'] ) ? 'https://image.tmdb.org/t/p/w500' . $coll['poster_path'] : '';
	$coll_back   = ! empty( $coll['backdrop_path'] ) ? 'https://image.tmdb.org/t/p/w1280' . $coll['backdrop_path'] : '';
	$origin      = isset( $details['origin_country'] ) && is_array( $details['origin_country'] )
		? implode( ', ', $details['origin_country'] )
		: '';
	$tmdb_id = isset( $details['id'] ) ? (int) $details['id'] : 0;
	$coll_parts = array();
	$coll_at    = 0;
	if ( ! empty( $coll['id'] ) && $tmdb_id > 0 ) {
		$coll_parts = abh_tmdb_collection_part_ids( (int) $coll['id'] );
		$found      = array_search( $tmdb_id, $coll_parts, true );
		$coll_at    = false === $found ? 0 : (int) $found + 1;
	}
	$title_key = strtolower( trim( (string) ( isset( $details['title'] ) ? $details['title'] : '' ) ) );
	// TMDB files Walkabout as US because the producers were American. It is
	// a British-Australian picture, shot in the outback.
	if ( $tmdb_id === 36040 || ( $title_key === 'walkabout' && $year === '1971' ) ) {
		$origin = 'AU, GB';
		$details['production_countries'] = array(
			array( 'iso_3166_1' => 'AU', 'name' => 'Australia' ),
			array( 'iso_3166_1' => 'GB', 'name' => 'United Kingdom' ),
		);
	}
	// TMDB origin was Italy/France/UK. Production is France, Germany, Italy, US.
	if ( $tmdb_id === 42216 || ( $title_key === 'who is killing the great chefs of europe?' && $year === '1978' ) ) {
		$origin = 'FR, DE, IT, US';
		$details['production_countries'] = array(
			array( 'iso_3166_1' => 'FR', 'name' => 'France' ),
			array( 'iso_3166_1' => 'DE', 'name' => 'Germany' ),
			array( 'iso_3166_1' => 'IT', 'name' => 'Italy' ),
			array( 'iso_3166_1' => 'US', 'name' => 'United States of America' ),
		);
	}
	$theatrical  = abh_tmdb_theatrical_release( $details );
	$digital     = abh_tmdb_digital_release( $details );
	$physical    = abh_tmdb_physical_release( $details );
	$primary_rd  = isset( $details['release_date'] ) ? (string) $details['release_date'] : '';
	if ( $theatrical !== '' && $theatrical === $primary_rd ) {
		$theatrical = '';
	}
	$trailer = abh_tmdb_pick_trailer( $details );

	return array(
		'cf_movie_name'               => isset( $details['title'] ) ? $details['title'] : '',
		'cf_original_title'           => isset( $details['original_title'] ) ? $details['original_title'] : '',
		'cf_imdb_id'                  => isset( $details['imdb_id'] ) ? $details['imdb_id'] : '',
		'cf_overview'                 => isset( $details['overview'] ) ? $details['overview'] : '',
		'cf_tagline'                  => isset( $details['tagline'] ) ? $details['tagline'] : '',
		'cf_status'                   => isset( $details['status'] ) ? $details['status'] : '',
		'cf_release_date'             => $primary_rd,
		'cf_release_year'             => $year,
		'cf_theatrical_release'       => $theatrical,
		'cf_digital_release'          => $digital,
		'cf_physical_release'         => $physical,
		'cf_certification'            => abh_tmdb_certification( $details ),
		'cf_runtime'                  => isset( $details['runtime'] ) ? (string) $details['runtime'] : '',
		'cf_poster_path'              => isset( $details['poster_path'] ) ? $details['poster_path'] : '',
		'cf_poster_url'               => $poster,
		'cf_backdrop_path'            => isset( $details['backdrop_path'] ) ? $details['backdrop_path'] : '',
		'cf_backdrop_url'             => $back,
		'cf_genres'                   => implode( ', ', wp_list_pluck( isset( $details['genres'] ) ? $details['genres'] : array(), 'name' ) ),
		'cf_keywords'                 => implode( ', ', function_exists( 'abh_tmdb_keyword_names' ) ? array_map( 'ucwords', abh_tmdb_keyword_names( $details ) ) : array() ),
		'cf_production_companies'     => implode( ', ', wp_list_pluck( isset( $details['production_companies'] ) ? $details['production_companies'] : array(), 'name' ) ),
		'cf_production_countries'     => implode( ', ', wp_list_pluck( isset( $details['production_countries'] ) ? $details['production_countries'] : array(), 'name' ) ),
		'cf_spoken_languages'         => implode( ', ', wp_list_pluck( isset( $details['spoken_languages'] ) ? $details['spoken_languages'] : array(), 'english_name' ) ),
		'cf_original_language'        => isset( $details['original_language'] ) ? $details['original_language'] : '',
		'cf_origin_country'           => $origin,
		'cf_adult'                    => ! empty( $details['adult'] ) ? '1' : '0',
		'cf_video'                    => ! empty( $details['video'] ) ? '1' : '0',
		'cf_director'                 => implode( ', ', $directors ),
		'cf_writers'                  => implode( ', ', $writers ),
		'cf_producers'                => implode( ', ', $producers ),
		'cf_cinematography'           => implode( ', ', $camera ),
		'cf_music'                    => implode( ', ', $music ),
		'cf_cast'                     => implode( ', ', $top_cast ),
		'cf_vote_average'             => isset( $details['vote_average'] ) ? (string) $details['vote_average'] : '',
		'cf_vote_count'               => isset( $details['vote_count'] ) ? (string) $details['vote_count'] : '',
		'cf_popularity'               => isset( $details['popularity'] ) ? (string) $details['popularity'] : '',
		'cf_budget'                   => isset( $details['budget'] ) ? (string) $details['budget'] : '',
		'cf_revenue'                  => isset( $details['revenue'] ) ? (string) $details['revenue'] : '',
		'cf_homepage'                 => isset( $details['homepage'] ) ? $details['homepage'] : '',
		'cf_collection_id'            => ! empty( $coll['id'] ) ? (string) (int) $coll['id'] : '',
		'cf_collection_name'          => isset( $coll['name'] ) ? (string) $coll['name'] : '',
		'cf_collection_poster_url'    => $coll_poster,
		'cf_collection_backdrop_url'  => $coll_back,
		'cf_collection_parts'         => implode( ',', $coll_parts ),
		'cf_collection_part_index'    => $coll_at > 0 ? (string) $coll_at : '',
		'cf_trailer_key'              => $trailer['key'],
		'cf_trailer_url'              => $trailer['url'],
		'cf_trailer_site'             => $trailer['site'],
		'cf_trailer_name'             => $trailer['name'],
	);
}

function abh_movie_poster_source_url( $post_id ) {
	$post_id = (int) $post_id;
	$url     = get_post_meta( $post_id, 'cf_poster_url', true );
	if ( is_string( $url ) && $url !== '' ) {
		$host = function_exists( 'abh_url_host' ) ? abh_url_host( $url ) : wp_parse_url( $url, PHP_URL_HOST );
		// Prefer TMDB (or any remote) over a local uploads URL that may be missing after a DB-only push.
		if ( is_string( $host ) && $host === 'image.tmdb.org' ) {
			return esc_url_raw( $url );
		}
		if ( is_string( $host ) && $host !== '' && function_exists( 'abh_frontend_image_url' ) ) {
			$ok = abh_frontend_image_url( $url );
			if ( $ok !== '' ) {
				$path = function_exists( 'abh_upload_url_to_path' ) ? abh_upload_url_to_path( $ok ) : '';
				if ( $path === '' || file_exists( $path ) ) {
					return esc_url_raw( $ok );
				}
			}
		} elseif ( is_string( $url ) && ( strpos( $url, 'http://' ) === 0 || strpos( $url, 'https://' ) === 0 ) ) {
			return esc_url_raw( $url );
		}
	}
	$path = get_post_meta( $post_id, 'cf_poster_path', true );
	if ( is_string( $path ) && $path !== '' ) {
		return function_exists( 'abh_tmdb_image_url' ) ? abh_tmdb_image_url( $path, 'w500' ) : esc_url_raw( 'https://image.tmdb.org/t/p/w500' . $path );
	}
	$content = get_post_field( 'post_content', $post_id );
	if ( is_string( $content ) && preg_match( '/class=["\']poster-hero["\'][^>]*>\s*<img[^>]+src=["\']([^"\']+)/', $content, $m ) ) {
		$src = $m[1];
		if ( strpos( $src, 'image.tmdb.org' ) !== false ) {
			return esc_url_raw( $src );
		}
		if ( function_exists( 'abh_frontend_image_url' ) ) {
			$ok = abh_frontend_image_url( $src );
			if ( $ok !== '' ) {
				return esc_url_raw( $ok );
			}
		}
	}
	return '';
}

/**
 * True when an attachment row points at a real file on disk.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function abh_movie_attachment_file_ok( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 ) {
		return false;
	}
	$post = get_post( $attachment_id );
	if ( ! $post || $post->post_type !== 'attachment' ) {
		return false;
	}
	$file = get_attached_file( $attachment_id );
	return is_string( $file ) && $file !== '' && file_exists( $file );
}

/**
 * Re-download a missing attachment file from $url into its existing path.
 *
 * @param int    $att_id Attachment ID.
 * @param string $url    Source URL.
 * @return int|WP_Error Attachment ID on success.
 */
function abh_movie_restore_attachment_file( $att_id, $url ) {
	$att_id = (int) $att_id;
	$url    = is_string( $url ) ? trim( $url ) : '';
	if ( $att_id < 1 || $url === '' ) {
		return new WP_Error( 'abh_poster_bad_args', 'Missing attachment or URL.' );
	}
	$rel = get_post_meta( $att_id, '_wp_attached_file', true );
	if ( ! is_string( $rel ) || $rel === '' ) {
		return new WP_Error( 'abh_poster_no_path', 'Attachment has no file path.' );
	}
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return new WP_Error( 'abh_poster_uploads', (string) $uploads['error'] );
	}
	$dest = trailingslashit( $uploads['basedir'] ) . ltrim( str_replace( '\\', '/', $rel ), '/' );
	$dir  = dirname( $dest );
	if ( ! wp_mkdir_p( $dir ) ) {
		return new WP_Error( 'abh_poster_mkdir', 'Could not create upload directory.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$tmp = download_url( $url, 25 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$copied = copy( $tmp, $dest );
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	if ( ! $copied || ! file_exists( $dest ) ) {
		return new WP_Error( 'abh_poster_copy', 'Could not save poster file.' );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$meta = wp_generate_attachment_metadata( $att_id, $dest );
	if ( is_array( $meta ) && $meta ) {
		wp_update_attachment_metadata( $att_id, $meta );
	}
	return $att_id;
}

function abh_attach_movie_poster( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return 0;
	}
	$url = abh_movie_poster_source_url( $post_id );
	$existing = (int) get_post_thumbnail_id( $post_id );
	if ( $existing && abh_movie_attachment_file_ok( $existing ) ) {
		return $existing;
	}
	// Thumbnail row exists but file is gone (common after DB-only staging push).
	if ( $existing && $url !== '' ) {
		$restored = abh_movie_restore_attachment_file( $existing, $url );
		if ( ! is_wp_error( $restored ) && abh_movie_attachment_file_ok( $existing ) ) {
			return $existing;
		}
		delete_post_thumbnail( $post_id );
		$existing = 0;
	}
	if ( $url === '' ) {
		return 0;
	}
	$local = (int) attachment_url_to_postid( $url );
	if ( $local && abh_movie_attachment_file_ok( $local ) ) {
		set_post_thumbnail( $post_id, $local );
		return $local;
	}
	if ( $local && ! abh_movie_attachment_file_ok( $local ) ) {
		$restored = abh_movie_restore_attachment_file( $local, $url );
		if ( ! is_wp_error( $restored ) && abh_movie_attachment_file_ok( $local ) ) {
			set_post_thumbnail( $post_id, $local );
			return $local;
		}
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$title = get_the_title( $post_id );
	if ( $title === '' ) {
		$title = (string) get_post_meta( $post_id, 'cf_movie_name', true );
	}
	$att = media_sideload_image( $url, $post_id, $title, 'id' );
	if ( is_wp_error( $att ) ) {
		return 0;
	}
	$att = (int) $att;
	if ( $att < 1 ) {
		return 0;
	}
	set_post_thumbnail( $post_id, $att );
	return $att;
}

/**
 * Catalog posters stay on the TMDB CDN. Do not sideload on save or first view.
 */

function abh_normalize_tmdb_id( $tmdb_id ) {
	$tmdb_id = (string) $tmdb_id;
	if ( ! preg_match( '/^[0-9]+$/', $tmdb_id ) ) {
		return '';
	}
	$tmdb_id = (string) (int) $tmdb_id;
	return $tmdb_id === '0' ? '' : $tmdb_id;
}

function abh_ensure_movie_page_from_tmdb( $tmdb_id, $author = 4 ) {
	$tmdb_id = abh_normalize_tmdb_id( $tmdb_id );
	$author  = (int) $author;
	if ( $tmdb_id === '' ) {
		return 0;
	}
	$existing = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $tmdb_id ) : 0;
	if ( $existing ) {
		// A trashed film has no page, only a permalink that answers 404. Asking
		// for it by TMDB id is how a member asks for it back — a pick that
		// arrived before the trash, a search for a title we once had — so the
		// trashed one is untrashed rather than handed back dead. Every other
		// status is an editorial state in progress (a film being composed) and
		// is left alone.
		if ( 'trash' === (string) get_post_status( $existing ) ) {
			// Only core functions here: this is reached from the front end, from
			// REST and from the admin, and wp_untrash_post() lives in an admin
			// include that is not loaded on all three.
			$revived = wp_update_post(
				array(
					'ID'          => (int) $existing,
					'post_status' => 'publish',
				),
				true
			);
			if ( is_wp_error( $revived ) || ! $revived ) {
				return 0;
			}
			delete_post_meta( (int) $existing, '_wp_trash_meta_status' );
			delete_post_meta( (int) $existing, '_wp_trash_meta_time' );
			clean_post_cache( (int) $existing );
			wp_cache_delete( 'abh_movie_id_' . $tmdb_id, 'abh' );
		}
		// Categories are recorded only when a writeup is published/scheduled, not on search/ensure.
		abh_tmdb_fill_collection_parts_meta( (int) $existing );
		return $existing;
	}
	$by_path = get_page_by_path( $tmdb_id, OBJECT, 'movie' );
	if ( $by_path ) {
		abh_tmdb_fill_collection_parts_meta( (int) $by_path->ID );
		return (int) $by_path->ID;
	}
	$details = abh_tmdb_movie_payload( $tmdb_id );
	if ( ! $details ) {
		return 0;
	}
	$meta = abh_movie_meta_from_tmdb( $details );
	$name = $meta['cf_movie_name'] !== '' ? $meta['cf_movie_name'] : ( isset( $details['title'] ) ? $details['title'] : '' );
	$post_id = wp_insert_post(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'post_author'    => $author,
			'post_title'     => $name,
			'post_name'      => $tmdb_id,
			'post_content'   => '',
			'comment_status' => 'open',
		),
		true
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		$again = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $tmdb_id ) : 0;
		return $again ? $again : 0;
	}
	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, $key, $value );
	}
	if ( function_exists( 'abh_movie_ensure_trailer_key' ) ) {
		abh_movie_ensure_trailer_key( (int) $post_id );
	}
	abh_tmdb_mark_fetched( (int) $post_id );
	if ( function_exists( 'abh_physical_seed_new_movie' ) ) {
		abh_physical_seed_new_movie( (int) $post_id );
	}
	// Categories are recorded only when a writeup is published/scheduled, not on creation from search.
	clean_post_cache( $post_id );
	wp_cache_delete( 'abh_movie_id_' . $tmdb_id, 'abh' );
	return (int) $post_id;
}

function abh_ensure_movie_page( $title, $year ) {
	$existing = abh_find_movie_post_by_title_year( $title, $year );
	if ( $existing ) {
		return $existing;
	}
	$hit = abh_tmdb_search_movie( $title, $year );
	if ( ! $hit || empty( $hit['id'] ) ) {
		return 0;
	}
	return abh_ensure_movie_page_from_tmdb( $hit['id'] );
}

function abh_movie_poster_hero_html( $name, $poster ) {
	if ( $poster === '' ) {
		return '';
	}
	if ( function_exists( 'abh_movie_poster_hero_markup' ) ) {
		$html = abh_movie_poster_hero_markup( $poster );
		if ( $html !== '' ) {
			return $html;
		}
	}
	$src = esc_url( $poster );
	return '<div class="poster-hero"><img class="poster-hero-blur" src="' . $src . '" alt="" aria-hidden="true" /><img src="' . $src . '" alt="' . esc_attr( $name ) . '" /></div>';
}

/**
 * Refresh cached TMDB facts onto a movie post. Catalog posters stay on the CDN;
 * $replace_poster is accepted for older callers and ignored.
 */
function abh_apply_tmdb_to_movie_post( $post_id, $tmdb_id, $replace_poster = false ) {
	$post_id = (int) $post_id;
	$tmdb_id = (string) (int) $tmdb_id;
	$post    = get_post( $post_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'not_movie', 'Not a movie post.' );
	}
	$details = abh_tmdb_movie_payload( $tmdb_id );
	if ( ! $details ) {
		return new WP_Error( 'tmdb', 'Could not load TMDB movie ' . $tmdb_id );
	}
	$meta   = abh_movie_meta_from_tmdb( $details );
	$locks  = get_post_meta( $post_id, 'abh_film_fact_locks', true );
	$locks  = is_array( $locks ) ? $locks : array();
	$name   = $meta['cf_movie_name'] !== '' ? $meta['cf_movie_name'] : $post->post_title;
	if ( in_array( 'cf_movie_name', $locks, true ) ) {
		$kept = (string) get_post_meta( $post_id, 'cf_movie_name', true );
		if ( $kept !== '' ) {
			$name = $kept;
		}
	}
	// The slug is the TMDB id, so a film is only renamed when its slug does not
	// already say this id. Re-sending post_name on every refresh hands the value
	// to wp_unique_post_slug(), which appends -2 whenever anything else (a draft,
	// a second post for the same film) holds the plain id: the film's URL moves
	// for no reason, and a slug of the form 11922-2 stops looking like a TMDB id
	// to abh_tmdb_is_manual_movie(). A suffixed slug is left as it is.
	$update = array( 'ID' => $post_id );
	if ( ! preg_match( '/^' . preg_quote( $tmdb_id, '/' ) . '(?:-[0-9]+)?$/', (string) $post->post_name ) ) {
		$update['post_name'] = $tmdb_id;
	}
	if ( ! in_array( 'cf_movie_name', $locks, true ) ) {
		$update['post_title'] = $name;
	}
	$saved = wp_update_post( $update, true );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	foreach ( $meta as $key => $value ) {
		if ( in_array( $key, $locks, true ) ) {
			continue;
		}
		update_post_meta( $post_id, $key, $value );
	}
	// The plot beats are a reduction of cf_overview, so they carry the same cache
	// ceiling as the synopsis and have to be re-derived when it moves. Called here
	// rather than in the batch loop so a refresh by any route keeps it true. The
	// function is opt-in, idempotent, and skips a hand-locked cf_plot, so this is a
	// no-op on a site that has not turned Plot Facts on.
	if ( function_exists( 'abh_claude_ensure_plot_facts' ) ) {
		abh_claude_ensure_plot_facts( $post_id );
	}
	// A synopsis landing is also the moment to distil beats for a film that has
	// none, so a refreshed library fills itself in rather than only staying true
	// for the films an editor already reduced by hand. Same gate, same ceiling,
	// same lock, and free on a film that already has beats. Filter it off if the
	// spend needs to wait for `wp abh seed-plot-facts`.
	if ( function_exists( 'abh_claude_seed_plot_facts' )
		&& apply_filters( 'abh_claude_plot_seed_on_refresh', true, $post_id ) ) {
		abh_claude_seed_plot_facts( $post_id );
	}
	abh_tmdb_mark_fetched( $post_id );
	// Categories are recorded only when a writeup is published/scheduled, not on TMDB refresh.
	clean_post_cache( $post_id );
	wp_cache_delete( 'abh_movie_id_' . $tmdb_id, 'abh' );
	return $post_id;
}

function abh_merge_movie_into( $from_id, $into_id ) {
	$from_id = (int) $from_id;
	$into_id = (int) $into_id;
	$from    = get_post( $from_id );
	$into    = get_post( $into_id );
	if ( ! $from || ! $into || $from->post_type !== 'movie' || $into->post_type !== 'movie' ) {
		return new WP_Error( 'not_movie', 'Both posts must be movies.' );
	}
	$old_slug  = $from->post_name;
	$new_slug  = $into->post_name;
	$copy_keys = array(
		'abh_editorial',
		'abh_fb_post_id',
		'abh_fb_post_url',
		'abh_fb_post_time',
		'abh_fb_image_ids',
		'abh_writeup_gallery',
		'abh_fb_physical_notes',
		'abh_fb_first_comment',
		'abh_fb_first_comment_link',
		'abh_fb_footer_viewing_options',
		'abh_editorial_manual',
		'abh_writeup_draft',
		'abh_writeup_draft_when',
		'abh_writeup_draft_fb',
		'abh_claude_angle',
		'abh_claude_related_ids',
		'abh_claude_physical_prompt',
	);
	foreach ( $copy_keys as $key ) {
		if ( get_post_meta( $into_id, $key, true ) ) {
			continue;
		}
		$val = get_post_meta( $from_id, $key, true );
		if ( $val !== '' && $val !== false && $val !== null ) {
			update_post_meta( $into_id, $key, $val );
		}
	}
	if ( function_exists( 'abh_edition_merge_rejected' ) ) {
		abh_edition_merge_rejected( $from_id, $into_id );
	}
	$kids = get_children(
		array(
			'post_parent' => $from_id,
			'post_type'   => 'abh_disc',
			'numberposts' => -1,
		)
	);
	foreach ( $kids as $kid ) {
		wp_update_post(
			array(
				'ID'          => $kid->ID,
				'post_parent' => $into_id,
			)
		);
	}
	add_post_meta( $into_id, '_wp_old_slug', $old_slug );
	wp_trash_post( $from_id );
	clean_post_cache( $into_id );
	return $into_id;
}

function abh_retarget_movie_tmdb( $old_slug, $new_tmdb ) {
	$old_slug = (string) $old_slug;
	$new_tmdb = (string) (int) $new_tmdb;
	$from_id  = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $old_slug ) : 0;
	if ( ! $from_id ) {
		return new WP_Error( 'missing', 'No movie at /movie/' . $old_slug . '/' );
	}
	$into_id = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $new_tmdb ) : 0;
	if ( $into_id && $into_id !== $from_id ) {
		$filled = abh_apply_tmdb_to_movie_post( $into_id, $new_tmdb, true );
		if ( is_wp_error( $filled ) ) {
			return $filled;
		}
		$merged = abh_merge_movie_into( $from_id, $into_id );
		if ( is_wp_error( $merged ) ) {
			return $merged;
		}
		return array(
			'action'  => 'merged',
			'post_id' => $into_id,
			'from'    => $old_slug,
			'to'      => $new_tmdb,
		);
	}
	$applied = abh_apply_tmdb_to_movie_post( $from_id, $new_tmdb, true );
	if ( is_wp_error( $applied ) ) {
		return $applied;
	}
	wp_cache_delete( 'abh_movie_id_' . $old_slug, 'abh' );
	return array(
		'action'  => 'retargeted',
		'post_id' => $from_id,
		'from'    => $old_slug,
		'to'      => $new_tmdb,
	);
}

function abh_tmdb_id_from_movie( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return 0;
	}
	$raw = get_post_meta( $movie_id, 'cf_tmdb_id', true );
	$id  = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $raw ) : preg_replace( '/[^0-9]/', '', (string) $raw );
	if ( (int) $id > 0 ) {
		return (int) $id;
	}
	$slug = (string) get_post_field( 'post_name', $movie_id );
	if ( preg_match( '/^([0-9]+)(?:-[0-9]+)?$/', $slug, $m ) ) {
		return (int) $m[1];
	}
	$id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $slug ) : preg_replace( '/[^0-9]/', '', $slug );
	return (int) $id;
}

function abh_tmdb_image_url( $path, $size = 'w500' ) {
	$path = trim( (string) $path );
	if ( $path === '' ) {
		return '';
	}
	if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
		return esc_url_raw( $path );
	}
	if ( $path[0] !== '/' ) {
		$path = '/' . $path;
	}
	$size = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $size );
	if ( $size === '' ) {
		$size = 'w500';
	}
	return esc_url_raw( 'https://image.tmdb.org/t/p/' . $size . $path );
}

function abh_tmdb_still_url( $file_path, $size = 'w1280' ) {
	return abh_tmdb_image_url( $file_path, $size !== '' ? $size : 'w1280' );
}

/**
 * Download a TMDB still to a temp file for Facebook upload. Caller must delete it.
 *
 * @param string $file_path TMDB file path.
 * @return array{path:string,mime:string,name:string}|WP_Error
 */
function abh_tmdb_still_temp_file( $file_path ) {
	$url = abh_tmdb_still_url( $file_path, 'w1280' );
	if ( $url === '' ) {
		return new WP_Error( 'abh_tmdb_path', 'That still has no TMDB path.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$tmp = download_url( $url, 30 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	if ( ! is_string( $tmp ) || ! is_readable( $tmp ) ) {
		return new WP_Error( 'abh_tmdb_temp', 'Could not download that TMDB still.' );
	}
	return array(
		'path' => $tmp,
		'mime' => 'image/jpeg',
		'name' => wp_basename( abh_tmdb_still_path_key( $file_path ) ),
	);
}

/**
 * TMDB backdrop paths, stills first, then posters if the set is short.
 *
 * @param int      $tmdb_id
 * @param int      $limit
 * @param string   $skip_path      Poster path already used as the featured image.
 * @param string[] $exclude_paths  Paths already pulled or discarded.
 * @return string[]
 */
function abh_tmdb_pick_still_paths( $tmdb_id, $limit = 4, $skip_path = '', $exclude_paths = array() ) {
	$tmdb_id = (int) $tmdb_id;
	$limit   = max( 1, (int) $limit );
	if ( $tmdb_id < 1 || ! function_exists( 'abh_tmdb_get_json' ) ) {
		return array();
	}
	$data = abh_tmdb_get_json( 'movie/' . $tmdb_id . '/images' );
	if ( ! is_array( $data ) ) {
		return array();
	}
	$skip = array_filter( array_map( 'strval', array_merge( array( trim( (string) $skip_path ) ), (array) $exclude_paths ) ) );
	$rank = function ( $rows ) use ( $skip ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$path = isset( $row['file_path'] ) ? (string) $row['file_path'] : '';
			if ( $path === '' || in_array( $path, $skip, true ) ) {
				continue;
			}
			$width = isset( $row['width'] ) ? (int) $row['width'] : 0;
			if ( $width > 0 && $width < 780 ) {
				continue;
			}
			$lang  = isset( $row['iso_639_1'] ) ? trim( (string) $row['iso_639_1'] ) : '';
			$votes = isset( $row['vote_count'] ) ? (int) $row['vote_count'] : 0;
			$avg   = isset( $row['vote_average'] ) ? (float) $row['vote_average'] : 0.0;
			$out[] = array(
				'path'  => $path,
				'score' => ( $lang === '' ? 10000 : 0 ) + ( $votes * 20 ) + (int) round( $avg * 10 ) + min( $width, 4000 ) / 100,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		return wp_list_pluck( $out, 'path' );
	};
	$paths = $rank( isset( $data['backdrops'] ) ? $data['backdrops'] : array() );
	if ( count( $paths ) < $limit ) {
		foreach ( $rank( isset( $data['posters'] ) ? $data['posters'] : array() ) as $path ) {
			if ( ! in_array( $path, $paths, true ) ) {
				$paths[] = $path;
			}
			if ( count( $paths ) >= $limit ) {
				break;
			}
		}
	}
	return array_slice( $paths, 0, $limit );
}

function abh_movie_existing_tmdb_still( $movie_id, $file_path ) {
	$movie_id  = (int) $movie_id;
	$file_path = (string) $file_path;
	if ( $movie_id < 1 || $file_path === '' ) {
		return 0;
	}
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_parent'    => $movie_id,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_abh_tmdb_file',
			'meta_value'     => $file_path,
		)
	);
	return $found ? (int) $found[0] : 0;
}

function abh_sideload_tmdb_still( $movie_id, $file_path ) {
	$movie_id = (int) $movie_id;
	$have     = abh_movie_existing_tmdb_still( $movie_id, $file_path );
	if ( $have > 0 && function_exists( 'abh_movie_attachment_file_ok' ) && abh_movie_attachment_file_ok( $have ) ) {
		if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
			$safe = abh_fb_prepare_imported_attachment( $have, $movie_id );
			if ( $safe > 0 ) {
				return $safe;
			}
		} else {
			return $have;
		}
	}
	$url = abh_tmdb_still_url( $file_path );
	if ( $url === '' || $movie_id < 1 ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$title = get_the_title( $movie_id );
	if ( $title === '' ) {
		$title = (string) get_post_meta( $movie_id, 'cf_movie_name', true );
	}
	if ( function_exists( 'abh_fb_gallery_importing' ) ) {
		abh_fb_gallery_importing( true );
	}
	$att = media_sideload_image( $url, $movie_id, $title, 'id' );
	if ( is_wp_error( $att ) || (int) $att < 1 ) {
		if ( function_exists( 'abh_fb_gallery_importing' ) ) {
			abh_fb_gallery_importing( false );
		}
		return 0;
	}
	$att = (int) $att;
	if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
		$safe = abh_fb_prepare_imported_attachment( $att, $movie_id );
		if ( $safe < 1 ) {
			if ( function_exists( 'abh_fb_gallery_importing' ) ) {
				abh_fb_gallery_importing( false );
			}
			return 0;
		}
		$att = $safe;
	}
	if ( function_exists( 'abh_fb_gallery_importing' ) ) {
		abh_fb_gallery_importing( false );
	}
	update_post_meta( $att, '_abh_tmdb_file', $file_path );
	update_post_meta( $att, '_abh_writeup_import', '1' );
	// Editorial import for Facebook/writeup gallery only — never the catalog poster.
	return $att;
}

function abh_writeup_gallery_max() {
	return max( 1, (int) apply_filters( 'abh_writeup_gallery_max', 20 ) );
}

function abh_writeup_gallery_batch() {
	return max( 1, (int) apply_filters( 'abh_writeup_gallery_batch', 4 ) );
}

/**
 * TMDB file paths previously skipped by pulls.
 *
 * @param int $movie_id
 * @return string[]
 */
function abh_movie_tmdb_seen_paths( $movie_id ) {
	$raw = get_post_meta( (int) $movie_id, 'abh_tmdb_seen_paths', true );
	return is_array( $raw ) ? array_values( array_unique( array_filter( array_map( 'strval', $raw ) ) ) ) : array();
}

/**
 * @param array $items
 * @return string[]
 */
function abh_writeup_gallery_tmdb_paths( $items ) {
	$out = array();
	foreach ( function_exists( 'abh_writeup_gallery_sanitize' ) ? abh_writeup_gallery_sanitize( $items ) : array() as $item ) {
		if ( isset( $item['type'], $item['path'] ) && $item['type'] === 'tmdb' && $item['path'] !== '' ) {
			$out[] = $item['path'];
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * @param array        $items
 * @param string|array $drop_raw
 * @return array
 */
function abh_writeup_gallery_drop_tokens( $items, $drop_raw ) {
	$items = function_exists( 'abh_writeup_gallery_sanitize' ) ? abh_writeup_gallery_sanitize( $items ) : array();
	$drop  = array();
	$gone  = function_exists( 'abh_writeup_gallery_parse' )
		? abh_writeup_gallery_parse( $drop_raw )
		: array();
	foreach ( $gone as $item ) {
		$token = function_exists( 'abh_writeup_gallery_token' ) ? abh_writeup_gallery_token( $item ) : '';
		if ( $token !== '' ) {
			$drop[ $token ] = true;
		}
	}
	if ( ! $drop ) {
		return $items;
	}
	$out = array();
	foreach ( $items as $item ) {
		$token = function_exists( 'abh_writeup_gallery_token' ) ? abh_writeup_gallery_token( $item ) : '';
		if ( $token !== '' && isset( $drop[ $token ] ) ) {
			continue;
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * Drop marked stills from a gallery list and forget those TMDB paths so they can be drawn again.
 *
 * @param int          $movie_id
 * @param string|array $keep_raw
 * @param string|array $deleted_raw
 * @return array
 */
function abh_movie_apply_gallery_deletes( $movie_id, $keep_raw, $deleted_raw = null ) {
	$movie_id = (int) $movie_id;
	if ( $deleted_raw === null ) {
		$deleted_raw = isset( $_POST['abh_tmdb_deleted_paths'] )
			? sanitize_text_field( wp_unslash( $_POST['abh_tmdb_deleted_paths'] ) )
			: '';
	}
	$keep = function_exists( 'abh_writeup_gallery_parse' )
		? abh_writeup_gallery_parse( $keep_raw )
		: array();
	$keep = abh_writeup_gallery_drop_tokens( $keep, $deleted_raw );
	if ( $movie_id > 0 ) {
		$gone = function_exists( 'abh_writeup_gallery_parse' )
			? abh_writeup_gallery_parse( $deleted_raw )
			: array();
		abh_movie_tmdb_forget_paths( $movie_id, abh_writeup_gallery_tmdb_paths( $gone ) );
	}
	return $keep;
}

function abh_writeup_gallery_had_deletes() {
	if ( ! isset( $_POST['abh_tmdb_deleted_paths'] ) ) {
		return false;
	}
	return trim( (string) wp_unslash( $_POST['abh_tmdb_deleted_paths'] ) ) !== '';
}

/**
 * @param int      $movie_id
 * @param string[] $paths
 */
function abh_movie_tmdb_remember_paths( $movie_id, $paths ) {
	$seen = abh_movie_tmdb_seen_paths( $movie_id );
	foreach ( (array) $paths as $path ) {
		$path = (string) $path;
		if ( $path !== '' && ! in_array( $path, $seen, true ) ) {
			$seen[] = $path;
		}
	}
	update_post_meta( (int) $movie_id, 'abh_tmdb_seen_paths', $seen );
}

/**
 * @param int      $movie_id
 * @param string[] $paths
 */
function abh_movie_tmdb_forget_paths( $movie_id, $paths ) {
	$movie_id = (int) $movie_id;
	$seen     = abh_movie_tmdb_seen_paths( $movie_id );
	if ( $movie_id < 1 || ! $seen ) {
		return;
	}
	$forget = array();
	foreach ( (array) $paths as $path ) {
		$key = function_exists( 'abh_tmdb_still_path_key' ) ? abh_tmdb_still_path_key( $path ) : trim( (string) $path );
		if ( $key !== '' ) {
			$forget[ $key ] = true;
		}
		if ( (string) $path !== '' ) {
			$forget[ (string) $path ] = true;
		}
	}
	if ( ! $forget ) {
		return;
	}
	$kept = array();
	foreach ( $seen as $path ) {
		$key = function_exists( 'abh_tmdb_still_path_key' ) ? abh_tmdb_still_path_key( $path ) : (string) $path;
		if ( isset( $forget[ (string) $path ] ) || ( $key !== '' && isset( $forget[ $key ] ) ) ) {
			continue;
		}
		$kept[] = $path;
	}
	if ( $kept ) {
		update_post_meta( $movie_id, 'abh_tmdb_seen_paths', $kept );
	} else {
		delete_post_meta( $movie_id, 'abh_tmdb_seen_paths' );
	}
}

function abh_tmdb_still_path_key( $path ) {
	$path = trim( (string) $path );
	if ( $path === '' ) {
		return '';
	}
	if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
		$from = wp_parse_url( $path, PHP_URL_PATH );
		$path = is_string( $from ) ? $from : '';
		$path = preg_replace( '#^/t/p/[^/]+#', '', $path );
	}
	$path = preg_replace( '#^/+#', '/', '/' . ltrim( $path, '/' ) );
	if ( ! preg_match( '#^/[A-Za-z0-9_./-]+$#', $path ) ) {
		return '';
	}
	return $path;
}

function abh_writeup_gallery_item( $raw ) {
	if ( is_array( $raw ) ) {
		$type = isset( $raw['type'] ) ? (string) $raw['type'] : '';
		if ( $type === 'tmdb' || isset( $raw['path'] ) ) {
			$path = abh_tmdb_still_path_key( isset( $raw['path'] ) ? $raw['path'] : '' );
			return $path !== '' ? array( 'type' => 'tmdb', 'path' => $path ) : null;
		}
		$id = isset( $raw['id'] ) ? (int) $raw['id'] : 0;
		return $id > 0 ? array( 'type' => 'id', 'id' => $id ) : null;
	}
	$token = trim( (string) $raw );
	if ( $token === '' ) {
		return null;
	}
	if ( strpos( $token, 'tmdb:' ) === 0 ) {
		$path = abh_tmdb_still_path_key( substr( $token, 5 ) );
		return $path !== '' ? array( 'type' => 'tmdb', 'path' => $path ) : null;
	}
	if ( isset( $token[0] ) && $token[0] === '/' ) {
		$path = abh_tmdb_still_path_key( $token );
		return $path !== '' ? array( 'type' => 'tmdb', 'path' => $path ) : null;
	}
	$id = (int) $token;
	return $id > 0 ? array( 'type' => 'id', 'id' => $id ) : null;
}

function abh_writeup_gallery_token( $item ) {
	$item = abh_writeup_gallery_item( $item );
	if ( ! $item ) {
		return '';
	}
	return $item['type'] === 'tmdb' ? 'tmdb:' . $item['path'] : (string) (int) $item['id'];
}

function abh_writeup_gallery_sanitize( $items ) {
	$out  = array();
	$seen = array();
	foreach ( (array) $items as $raw ) {
		$item = abh_writeup_gallery_item( $raw );
		if ( ! $item ) {
			continue;
		}
		$key = abh_writeup_gallery_token( $item );
		if ( $key === '' || isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$out[]        = $item;
	}
	return $out;
}

function abh_writeup_gallery_parse( $raw ) {
	if ( is_array( $raw ) ) {
		return abh_writeup_gallery_sanitize( $raw );
	}
	$parts = preg_split( '/\s*,\s*/', trim( (string) $raw ) );
	return abh_writeup_gallery_sanitize( $parts ? $parts : array() );
}

function abh_writeup_gallery_tokens( $items ) {
	$tokens = array();
	foreach ( abh_writeup_gallery_sanitize( $items ) as $item ) {
		$token = abh_writeup_gallery_token( $item );
		if ( $token !== '' ) {
			$tokens[] = $token;
		}
	}
	return implode( ',', $tokens );
}

function abh_writeup_gallery_attachment_ids( $items ) {
	$ids = array();
	foreach ( abh_writeup_gallery_sanitize( $items ) as $item ) {
		if ( $item['type'] === 'id' ) {
			$ids[] = (int) $item['id'];
		}
	}
	return array_values( array_unique( $ids ) );
}

function abh_writeup_gallery_from_legacy_ids( $movie_id ) {
	$ids = get_post_meta( (int) $movie_id, 'abh_fb_image_ids', true );
	if ( ! is_array( $ids ) ) {
		return array();
	}
	$items = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$path = abh_tmdb_still_path_key( get_post_meta( $id, '_abh_tmdb_file', true ) );
		if ( $path !== '' ) {
			$items[] = array( 'type' => 'tmdb', 'path' => $path );
			continue;
		}
		$items[] = array( 'type' => 'id', 'id' => $id );
	}
	return abh_writeup_gallery_sanitize( $items );
}

function abh_writeup_gallery_save( $movie_id, $items ) {
	$movie_id = (int) $movie_id;
	$items    = abh_writeup_gallery_sanitize( $items );
	if ( $movie_id < 1 ) {
		return $items;
	}
	if ( $items ) {
		update_post_meta( $movie_id, 'abh_writeup_gallery', $items );
	} else {
		delete_post_meta( $movie_id, 'abh_writeup_gallery' );
	}
	$ids = abh_writeup_gallery_attachment_ids( $items );
	if ( function_exists( 'abh_fb_sync_gallery_ids' ) ) {
		abh_fb_sync_gallery_ids( $movie_id, $ids );
	} elseif ( $ids ) {
		update_post_meta( $movie_id, 'abh_fb_image_ids', $ids );
	} else {
		delete_post_meta( $movie_id, 'abh_fb_image_ids' );
	}
	$thumb = (int) get_post_thumbnail_id( $movie_id );
	if ( $thumb && ( in_array( $thumb, $ids, true ) || ( function_exists( 'abh_fb_attachment_is_writeup_import' ) && abh_fb_attachment_is_writeup_import( $thumb ) ) ) ) {
		delete_post_thumbnail( $movie_id );
	}
	return $items;
}

function abh_writeup_gallery_items( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$saved = get_post_meta( $movie_id, 'abh_writeup_gallery', true );
	if ( is_array( $saved ) ) {
		return abh_writeup_gallery_sanitize( $saved );
	}
	$items = abh_writeup_gallery_from_legacy_ids( $movie_id );
	if ( $items ) {
		abh_writeup_gallery_save( $movie_id, $items );
	}
	return $items;
}

function abh_writeup_gallery_item_urls( $item, $thumb_size = 'w185', $full_size = 'w1280' ) {
	$item = abh_writeup_gallery_item( $item );
	if ( ! $item ) {
		return array(
			'token' => '',
			'thumb' => '',
			'full'  => '',
		);
	}
	if ( $item['type'] === 'tmdb' ) {
		return array(
			'token' => abh_writeup_gallery_token( $item ),
			'thumb' => abh_tmdb_image_url( $item['path'], $thumb_size ),
			'full'  => abh_tmdb_image_url( $item['path'], $full_size ),
		);
	}
	$id    = (int) $item['id'];
	$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );
	$full  = wp_get_attachment_image_url( $id, 'large' );
	if ( ! $full ) {
		$full = wp_get_attachment_url( $id );
	}
	if ( ! $thumb ) {
		$thumb = $full;
	}
	return array(
		'token' => (string) $id,
		'thumb' => $thumb ? $thumb : '',
		'full'  => $full ? $full : '',
	);
}

/**
 * Store TMDB still paths on a writeup gallery. Files stay on image.tmdb.org.
 *
 * @param int   $movie_id
 * @param int   $limit
 * @param array $args {
 *   @type bool  $append     Keep current gallery items and add more.
 *   @type array $keep_items Gallery items or tokens to keep when appending.
 *   @type int $max Cap on gallery size after a pull.
 * }
 * @return array[]|WP_Error
 */
function abh_movie_pull_tmdb_writeup_photos( $movie_id, $limit = 0, $args = array() ) {
	$movie_id = (int) $movie_id;
	$max_def  = function_exists( 'abh_writeup_gallery_max' ) ? abh_writeup_gallery_max() : 20;
	$batch    = function_exists( 'abh_writeup_gallery_batch' ) ? abh_writeup_gallery_batch() : 4;
	$limit    = $limit > 0 ? max( 1, (int) $limit ) : $batch;
	$args     = wp_parse_args(
		$args,
		array(
			'append'     => false,
			'keep_items' => null,
			'keep_ids'   => null,
			'max'        => $max_def,
		)
	);
	$post = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}
	$tmdb = abh_tmdb_id_from_movie( $movie_id );
	if ( $tmdb < 1 ) {
		return new WP_Error( 'abh_tmdb', 'This movie has no TMDB id.' );
	}
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return new WP_Error( 'abh_tmdb_key', 'Add a TMDB API key first.' );
	}
	$keep = $args['keep_items'];
	if ( $keep === null && $args['keep_ids'] !== null ) {
		$keep = $args['keep_ids'];
	}
	if ( $keep === null ) {
		$keep = abh_writeup_gallery_items( $movie_id );
	}
	$keep   = abh_writeup_gallery_sanitize( $keep );
	$append = ! empty( $args['append'] ) || $keep;
	$max    = max( $limit, (int) $args['max'] );
	if ( $append ) {
		$room = $max - count( $keep );
		if ( $room < 1 ) {
			return new WP_Error( 'abh_tmdb_full', 'The gallery already has ' . $max . ' photos. Mark some for deletion, save, then pull more.' );
		}
		$limit = min( $limit, $room );
	} else {
		$keep = array();
	}
	$exclude = array();
	foreach ( $keep as $item ) {
		if ( isset( $item['type'], $item['path'] ) && $item['type'] === 'tmdb' && $item['path'] !== '' ) {
			$exclude[] = $item['path'];
		}
	}
	$skip  = (string) get_post_meta( $movie_id, 'cf_poster_path', true );
	$paths = abh_tmdb_pick_still_paths( $tmdb, $limit, $skip, $exclude );
	if ( ! $paths ) {
		return new WP_Error( 'abh_tmdb_stills', $append ? 'TMDB has no more unused stills for this film.' : 'TMDB had no stills for this film.' );
	}
	$new = array();
	foreach ( $paths as $path ) {
		$path = abh_tmdb_still_path_key( $path );
		if ( $path !== '' ) {
			$new[] = array( 'type' => 'tmdb', 'path' => $path );
		}
	}
	if ( ! $new ) {
		return new WP_Error( 'abh_tmdb_stills', 'TMDB had no stills for this film.' );
	}
	$items = abh_writeup_gallery_save( $movie_id, $append ? array_merge( $keep, $new ) : $new );
	abh_movie_mark_tmdb_stills_pulled( $movie_id );
	return $items;
}

function abh_movie_writeup_gallery_ids( $movie_id ) {
	return abh_writeup_gallery_attachment_ids( abh_writeup_gallery_items( $movie_id ) );
}

function abh_movie_mark_tmdb_stills_pulled( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		update_post_meta( $movie_id, 'abh_tmdb_stills_pulled_at', (string) time() );
	}
}

function abh_movie_touch_writeup_draft( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		update_post_meta( $movie_id, 'abh_writeup_draft_touched_at', (string) time() );
	}
}

function abh_tmdb_writeup_thumbs( $items ) {
	$thumbs = array();
	foreach ( abh_writeup_gallery_sanitize( $items ) as $item ) {
		$urls = abh_writeup_gallery_item_urls( $item );
		if ( $urls['token'] === '' ) {
			continue;
		}
		$thumbs[] = array(
			'token' => $urls['token'],
			'id'    => $item['type'] === 'id' ? (int) $item['id'] : 0,
			'url'   => $urls['thumb'],
			'full'  => $urls['full'],
		);
	}
	return $thumbs;
}

/**
 * Pull TMDB stills onto an empty writeup gallery. Does not replace photos already chosen.
 *
 * @param int $movie_id
 * @param int $limit
 * @return array[]
 */
function abh_movie_ensure_tmdb_writeup_photos( $movie_id, $limit = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$have = abh_writeup_gallery_items( $movie_id );
	if ( $have ) {
		return $have;
	}
	if ( ! function_exists( 'abh_tmdb_id_from_movie' ) || abh_tmdb_id_from_movie( $movie_id ) < 1 ) {
		return array();
	}
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return array();
	}
	$items = abh_movie_pull_tmdb_writeup_photos( $movie_id, $limit );
	if ( is_wp_error( $items ) || ! is_array( $items ) ) {
		return array();
	}
	return $items;
}

/**
 * Two TMDB stills on a catalog page (search / Picks mint). Stays on the CDN.
 * Writeups keep their own four-still pull. Empty TMDB results are remembered
 * so a catalog page does not ask again on every view.
 *
 * @param int $movie_id
 * @return array[]
 */
function abh_movie_ensure_catalog_stills( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$have = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $movie_id ) : array();
	$tmdb = array();
	if ( function_exists( 'abh_writeup_gallery_item' ) ) {
		foreach ( $have as $entry ) {
			$item = abh_writeup_gallery_item( $entry );
			if ( is_array( $item ) && isset( $item['type'] ) && $item['type'] === 'tmdb' ) {
				$tmdb[] = $item;
			}
		}
	} else {
		$tmdb = $have;
	}
	if ( $tmdb ) {
		return $have;
	}
	$visitor_catalog = function_exists( 'abh_movie_visitor_sees_catalog' ) && abh_movie_visitor_sees_catalog( $movie_id );
	$is_catalog      = function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $movie_id );
	if ( ! $visitor_catalog && ! $is_catalog ) {
		return $have;
	}
	if ( (string) get_post_meta( $movie_id, 'abh_catalog_stills_checked', true ) === '1' ) {
		return $have;
	}
	if ( ! function_exists( 'abh_movie_pull_tmdb_writeup_photos' ) ) {
		return $have;
	}
	$items = abh_movie_pull_tmdb_writeup_photos( $movie_id, 2 );
	if ( is_wp_error( $items ) ) {
		return $have;
	}
	if ( ! is_array( $items ) || ! $items ) {
		update_post_meta( $movie_id, 'abh_catalog_stills_checked', '1' );
		return $have;
	}
	update_post_meta( $movie_id, 'abh_catalog_stills_checked', '1' );
	return $items;
}

function abh_tmdb_draft_stills_ttl() {
	return (int) apply_filters( 'abh_tmdb_draft_stills_ttl', 14 * DAY_IN_SECONDS );
}

function abh_movie_attachment_is_tmdb_still( $attachment_id ) {
	return (string) get_post_meta( (int) $attachment_id, '_abh_tmdb_file', true ) !== '';
}

function abh_movie_has_tmdb_writeup_imports( $movie_id ) {
	foreach ( abh_writeup_gallery_items( $movie_id ) as $item ) {
		if ( $item['type'] === 'tmdb' ) {
			return true;
		}
	}
	return false;
}

function abh_movie_draft_stills_are_stale( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$is_draft = function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id );
	$is_live  = function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $movie_id ) && ! $is_draft;
	if ( $is_live ) {
		return false;
	}
	if ( function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $movie_id ) ) {
		return false;
	}
	if ( function_exists( 'abh_writeup_pending_ts' ) && abh_writeup_pending_ts( $movie_id ) > 0 ) {
		return false;
	}
	if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $movie_id ) ) {
		return false;
	}
	if ( ! abh_movie_has_tmdb_writeup_imports( $movie_id ) ) {
		return false;
	}
	$mark = max(
		(int) get_post_meta( $movie_id, 'abh_tmdb_stills_pulled_at', true ),
		(int) get_post_meta( $movie_id, 'abh_writeup_draft_touched_at', true )
	);
	if ( $mark < 1 ) {
		update_post_meta( $movie_id, 'abh_tmdb_stills_pulled_at', (string) time() );
		return false;
	}
	return $mark < ( time() - abh_tmdb_draft_stills_ttl() );
}

function abh_movie_discard_draft_tmdb_stills( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return 0;
	}
	$keep = array();
	$had  = 0;
	foreach ( abh_writeup_gallery_items( $movie_id ) as $item ) {
		if ( $item['type'] === 'tmdb' ) {
			$had++;
			continue;
		}
		$keep[] = $item;
	}
	if ( $had < 1 ) {
		return 0;
	}
	abh_writeup_gallery_save( $movie_id, $keep );
	delete_post_meta( $movie_id, 'abh_tmdb_stills_pulled_at' );
	delete_post_meta( $movie_id, 'abh_tmdb_seen_paths' );
	return $had;
}

function abh_writeup_gallery_local_ids( $items ) {
	return abh_writeup_gallery_attachment_ids( $items );
}

function abh_movie_is_writeup_post( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	if ( function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $movie_id ) ) {
		return true;
	}
	return function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id );
}

function abh_movie_has_legacy_writeup_stills( $movie_id ) {
	return (bool) abh_writeup_gallery_local_ids( abh_writeup_gallery_items( $movie_id ) );
}

/**
 * Writeup posts whose galleries still hold local files from before path-only TMDB pulls.
 *
 * @return int[]
 */
function abh_movie_legacy_writeup_ids() {
	$ids = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	$out = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( ! abh_movie_is_writeup_post( $id ) || ! abh_movie_has_legacy_writeup_stills( $id ) ) {
			continue;
		}
		$out[] = $id;
	}
	return $out;
}

function abh_movie_delete_legacy_writeup_attachments( $movie_id, $attachment_ids ) {
	$movie_id = (int) $movie_id;
	$deleted  = 0;
	foreach ( array_unique( array_filter( array_map( 'intval', (array) $attachment_ids ) ) ) as $id ) {
		if ( $id < 1 ) {
			continue;
		}
		if ( ! get_post( $id ) ) {
			$deleted++;
			continue;
		}
		if ( function_exists( 'abh_fb_gallery_attachment_used_elsewhere' ) && abh_fb_gallery_attachment_used_elsewhere( $id, $movie_id ) ) {
			continue;
		}
		if ( (int) get_post_thumbnail_id( $movie_id ) === $id ) {
			delete_post_thumbnail( $movie_id );
		}
		wp_delete_attachment( $id, true );
		if ( ! get_post( $id ) ) {
			$deleted++;
		}
	}
	return $deleted;
}

/**
 * Delete pre-pull local writeup stills and replace the gallery with TMDB CDN paths.
 *
 * @param int $movie_id
 * @param int $limit
 * @return array|WP_Error
 */
function abh_movie_replace_legacy_writeup_stills( $movie_id, $limit = 8 ) {
	$movie_id = (int) $movie_id;
	$limit    = max( 1, (int) $limit );
	if ( $movie_id < 1 ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}
	if ( ! abh_movie_is_writeup_post( $movie_id ) ) {
		return new WP_Error( 'abh_writeup', 'Not a writeup.' );
	}
	$local = abh_writeup_gallery_local_ids( abh_writeup_gallery_items( $movie_id ) );
	if ( ! $local ) {
		return new WP_Error( 'abh_legacy', 'No pre-pull local stills.' );
	}
	delete_post_meta( $movie_id, 'abh_tmdb_seen_paths' );
	$items = abh_movie_pull_tmdb_writeup_photos(
		$movie_id,
		$limit,
		array(
			'append'     => false,
			'keep_items' => array(),
			'max'        => max( function_exists( 'abh_writeup_gallery_max' ) ? abh_writeup_gallery_max() : 20, $limit ),
		)
	);
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	$deleted = abh_movie_delete_legacy_writeup_attachments( $movie_id, $local );
	return array(
		'deleted' => $deleted,
		'pulled'  => count( $items ),
		'items'   => $items,
	);
}

/**
 * Store a TMDB poster path without sideloading the file or rewriting the slug.
 *
 * @param int $movie_id
 * @return string Poster path, or empty when TMDB has none.
 */
function abh_movie_ensure_tmdb_poster_path( $movie_id ) {
	$movie_id = (int) $movie_id;
	$path     = trim( (string) get_post_meta( $movie_id, 'cf_poster_path', true ) );
	if ( $path !== '' ) {
		return $path;
	}
	$tmdb = function_exists( 'abh_tmdb_id_from_movie' ) ? abh_tmdb_id_from_movie( $movie_id ) : 0;
	if ( $tmdb < 1 || ! function_exists( 'abh_tmdb_movie_payload' ) ) {
		return '';
	}
	$details = abh_tmdb_movie_payload( $tmdb );
	$path    = is_array( $details ) && ! empty( $details['poster_path'] ) ? trim( (string) $details['poster_path'] ) : '';
	if ( function_exists( 'abh_tmdb_still_path_key' ) ) {
		$path = abh_tmdb_still_path_key( $path );
	}
	if ( $path === '' ) {
		return '';
	}
	update_post_meta( $movie_id, 'cf_poster_path', $path );
	if ( function_exists( 'abh_tmdb_image_url' ) ) {
		update_post_meta( $movie_id, 'cf_poster_url', abh_tmdb_image_url( $path, 'w500' ) );
	}
	return $path;
}

/**
 * Delete a leftover local featured poster once a TMDB CDN path exists.
 *
 * @param int $movie_id
 * @return array|WP_Error
 */
function abh_movie_replace_legacy_poster( $movie_id ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}
	$thumb = (int) get_post_thumbnail_id( $movie_id );
	if ( $thumb < 1 ) {
		return new WP_Error( 'abh_poster', 'No featured image.' );
	}
	$path = abh_movie_ensure_tmdb_poster_path( $movie_id );
	if ( $path === '' ) {
		return new WP_Error( 'abh_tmdb_poster', 'TMDB has no poster for this film.' );
	}
	$gallery = function_exists( 'abh_writeup_gallery_items' )
		? abh_writeup_gallery_attachment_ids( abh_writeup_gallery_items( $movie_id ) )
		: array();
	delete_post_thumbnail( $movie_id );
	if ( in_array( $thumb, $gallery, true ) ) {
		return array(
			'deleted'   => 0,
			'detached'  => 1,
			'path'      => $path,
		);
	}
	if ( function_exists( 'abh_fb_gallery_attachment_used_elsewhere' ) && abh_fb_gallery_attachment_used_elsewhere( $thumb, $movie_id ) ) {
		return array(
			'deleted'  => 0,
			'detached' => 1,
			'path'     => $path,
		);
	}
	wp_delete_attachment( $thumb, true );
	return array(
		'deleted'  => get_post( $thumb ) ? 0 : 1,
		'detached' => 1,
		'path'     => $path,
	);
}

function abh_tmdb_purge_stale_draft_stills_batch( $limit = 20 ) {
	$limit = max( 1, min( 40, (int) $limit ) );
	$ids   = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 80,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => 'abh_writeup_draft',
					'value' => '1',
				),
				array(
					'key'     => 'abh_tmdb_stills_pulled_at',
					'compare' => 'EXISTS',
				),
			),
		)
	);
	$purged = 0;
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( ! abh_movie_draft_stills_are_stale( $id ) ) {
			continue;
		}
		if ( abh_movie_discard_draft_tmdb_stills( $id ) > 0 ) {
			$purged++;
		}
		if ( $purged >= $limit ) {
			break;
		}
	}
	return $purged;
}

function abh_tmdb_draft_stills_cron() {
	abh_tmdb_purge_stale_draft_stills_batch( 20 );
}

function abh_tmdb_cache_ttl() {
	return (int) apply_filters( 'abh_tmdb_cache_ttl', 90 * DAY_IN_SECONDS );
}

function abh_tmdb_is_manual_movie( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return true;
	}
	if ( (string) get_post_meta( $post_id, 'abh_manual_movie', true ) === '1' ) {
		return true;
	}
	$slug = (string) get_post_field( 'post_name', $post_id );
	// A suffixed slug (11922-2) is still a TMDB id: WordPress appended the number
	// when a duplicate held the plain slug, and abh_tmdb_id_from_movie() reads it
	// back the same way. Treating it as hand-added would quietly drop the film out
	// of refresh, staleness and the catalog stills pass.
	return ! preg_match( '/^[0-9]+(?:-[0-9]+)?$/', $slug );
}

function abh_tmdb_mark_fetched( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return;
	}
	update_post_meta( $post_id, 'abh_tmdb_fetched_at', (string) time() );
}

function abh_tmdb_is_stale( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || abh_tmdb_is_manual_movie( $post_id ) ) {
		return false;
	}
	$seen = (int) get_post_meta( $post_id, 'abh_tmdb_fetched_at', true );
	return $seen < ( time() - abh_tmdb_cache_ttl() );
}

function abh_tmdb_refresh_due_ids( $limit = 20 ) {
	global $wpdb;
	$limit = max( 1, min( 40, (int) $limit ) );
	$cutoff = (string) max( 0, time() - abh_tmdb_cache_ttl() );
	$sql    = $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} seen ON seen.post_id = p.ID AND seen.meta_key = %s
		LEFT JOIN {$wpdb->postmeta} manual ON manual.post_id = p.ID AND manual.meta_key = %s AND manual.meta_value = %s
		WHERE p.post_type = %s AND p.post_status = %s
		AND p.post_name REGEXP '^[0-9]+$'
		AND manual.post_id IS NULL
		AND CAST(COALESCE(seen.meta_value,'0') AS UNSIGNED) < %d
		GROUP BY p.ID
		ORDER BY MIN(CAST(COALESCE(seen.meta_value,'0') AS UNSIGNED)) ASC, p.ID ASC
		LIMIT %d",
		'abh_tmdb_fetched_at',
		'abh_manual_movie',
		'1',
		'movie',
		'publish',
		(int) $cutoff,
		$limit
	);
	return array_values( array_filter( array_map( 'intval', (array) $wpdb->get_col( $sql ) ) ) );
}

function abh_tmdb_refresh_movie( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || abh_tmdb_is_manual_movie( $post_id ) ) {
		return new WP_Error( 'abh_tmdb_skip', 'Not a TMDB catalog movie.' );
	}
	$tmdb = abh_tmdb_id_from_movie( $post_id );
	if ( $tmdb < 1 ) {
		return new WP_Error( 'abh_tmdb_id', 'This movie has no TMDB id.' );
	}
	$applied = abh_apply_tmdb_to_movie_post( $post_id, (string) $tmdb, false );
	if ( ! is_wp_error( $applied ) && function_exists( 'abh_offers_refresh' ) ) {
		abh_offers_refresh( (string) $tmdb );
	}
	return $applied;
}

function abh_tmdb_refresh_batch( $limit = 20 ) {
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return array(
			'ok'    => 0,
			'fail'  => 0,
			'error' => 'TMDB API key is not set.',
		);
	}
	$ids  = abh_tmdb_refresh_due_ids( $limit );
	$ok   = 0;
	$fail = 0;
	$error = '';
	foreach ( $ids as $id ) {
		$result = abh_tmdb_refresh_movie( $id );
		if ( is_wp_error( $result ) ) {
			$fail++;
			$error = $result->get_error_message();
			continue;
		}
		$ok++;
	}
	$log = array(
		'at'    => time(),
		'ok'    => $ok,
		'fail'  => $fail,
		'error' => $error,
		'pending' => count( $ids ),
	);
	update_option( 'abh_tmdb_refresh_last', $log, false );
	return $log;
}

function abh_tmdb_refresh_cron() {
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return;
	}
	abh_tmdb_refresh_batch( 40 );
}

function abh_tmdb_enqueue_refresh( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || ! abh_tmdb_is_stale( $post_id ) ) {
		return;
	}
	if ( wp_next_scheduled( 'abh_tmdb_refresh_one', array( $post_id ) ) ) {
		return;
	}
	wp_schedule_single_event( time() + 45, 'abh_tmdb_refresh_one', array( $post_id ) );
}

add_action( 'abh_tmdb_refresh_cron', 'abh_tmdb_refresh_cron' );
add_action(
	'abh_tmdb_refresh_one',
	function ( $post_id ) {
		abh_tmdb_refresh_movie( (int) $post_id );
	}
);

add_action(
	'init',
	function () {
		if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
			wp_clear_scheduled_hook( 'abh_tmdb_refresh_cron' );
			return;
		}
		if ( ! wp_next_scheduled( 'abh_tmdb_refresh_cron' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'abh_tmdb_refresh_cron' );
		}
	}
);

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || ! is_singular( 'movie' ) ) {
			return;
		}
		abh_tmdb_enqueue_refresh( (int) get_queried_object_id() );
	},
	5
);

add_action( 'abh_tmdb_draft_stills_cron', 'abh_tmdb_draft_stills_cron' );

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'abh_tmdb_draft_stills_cron' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'abh_tmdb_draft_stills_cron' );
		}
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh attach-posters',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$ids   = array();
			if ( $movie > 0 ) {
				$ids = array( $movie );
			} else {
				$ids = get_posts(
					array(
						'post_type'      => 'movie',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
			}
			$attached = 0;
			$repaired = 0;
			$skipped  = 0;
			$failed   = 0;
			foreach ( $ids as $id ) {
				$id    = (int) $id;
				$thumb = (int) get_post_thumbnail_id( $id );
				if ( $thumb && abh_movie_attachment_file_ok( $thumb ) ) {
					$skipped++;
					continue;
				}
				if ( abh_movie_poster_source_url( $id ) === '' ) {
					$skipped++;
					WP_CLI::log( 'skip (no poster source): ' . $id . ' ' . get_the_title( $id ) );
					continue;
				}
				$had_broken = ( $thumb > 0 && ! abh_movie_attachment_file_ok( $thumb ) );
				$att        = abh_attach_movie_poster( $id );
				if ( $att && abh_movie_attachment_file_ok( $att ) ) {
					if ( $had_broken ) {
						$repaired++;
						WP_CLI::log( 'repaired ' . $att . ' on ' . $id . ' ' . get_the_title( $id ) );
					} else {
						$attached++;
						WP_CLI::log( 'attached ' . $att . ' to ' . $id . ' ' . get_the_title( $id ) );
					}
				} else {
					$failed++;
					WP_CLI::warning( 'failed: ' . $id . ' ' . get_the_title( $id ) );
				}
			}
			WP_CLI::success( 'Attached ' . $attached . ', repaired ' . $repaired . ', skipped ' . $skipped . ', failed ' . $failed . '.' );
		}
	);
	WP_CLI::add_command(
		'abh refresh-tmdb',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$ids   = array();
			if ( $movie > 0 ) {
				$ids = array( $movie );
			} elseif ( ! empty( $args[0] ) && preg_match( '/^[0-9]+$/', (string) $args[0] ) ) {
				$by = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $args[0] ) : 0;
				if ( ! $by ) {
					WP_CLI::error( 'No movie post for TMDB ' . $args[0] );
				}
				$ids = array( $by );
			} else {
				$ids = get_posts(
					array(
						'post_type'      => 'movie',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
			}
			$ok   = 0;
			$fail = 0;
			foreach ( $ids as $id ) {
				$id   = (int) $id;
				$tmdb = get_post_field( 'post_name', $id );
				if ( ! preg_match( '/^[0-9]+$/', (string) $tmdb ) ) {
					$fail++;
					WP_CLI::warning( 'skip (bad tmdb slug): ' . $id );
					continue;
				}
				$result = abh_apply_tmdb_to_movie_post( $id, $tmdb, false );
				if ( is_wp_error( $result ) ) {
					$fail++;
					WP_CLI::warning( $id . ' ' . get_the_title( $id ) . ': ' . $result->get_error_message() );
					continue;
				}
				$ok++;
				WP_CLI::log( 'refreshed ' . $id . ' ' . get_the_title( $id ) . ' cert=' . get_post_meta( $id, 'cf_certification', true ) );
			}
			WP_CLI::success( 'Refreshed ' . $ok . ', failed ' . $fail . '.' );
		}
	);
	// A film stays in the catalog for years while TMDB keeps adding to it — a
	// trailer, a backdrop, a certification, release dates — and this site keeps
	// widening the row of facts it stores. This is the one pass that brings an
	// existing library level again: the refresh above, plus the two catalog
	// stills the movie page shows, which no refresh route fills because the page
	// pulls them on first view and remembers an empty answer forever.
	//
	// Manual movies (a slug that carries no TMDB id) are skipped, and so are
	// the plot beats: a synopsis landing normally seeds them through
	// abh_claude_seed_plot_facts(), which on a library this size is one model
	// call per film that has none. `wp abh seed-plot-facts` is that spend's own
	// door, so the filter is closed here and left closed.
	WP_CLI::add_command(
		'abh backfill-catalog',
		function ( $args, $assoc ) {
			$dry     = ! empty( $assoc['dry-run'] );
			$limit   = isset( $assoc['limit'] ) ? max( 1, (int) $assoc['limit'] ) : 0;
			$movie   = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$sleep   = isset( $assoc['sleep'] ) ? max( 0, (float) $assoc['sleep'] ) : 0;
			$refresh = empty( $assoc['skip-tmdb'] );
			$stills  = empty( $assoc['skip-stills'] );
			$retry   = ! empty( $assoc['retry-checked'] );
			add_filter( 'abh_claude_plot_seed_on_refresh', '__return_false' );
			$ids = $movie > 0
				? array( $movie )
				: get_posts(
					array(
						'post_type'      => 'movie',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'orderby'        => 'ID',
						'order'          => 'ASC',
					)
				);
			$done       = 0;
			$ok         = 0;
			$fail       = 0;
			$skipped    = 0;
			$trailer    = 0;
			$pulled     = 0;
			$would_pull = 0;
			$empty      = 0;
			foreach ( $ids as $id ) {
				if ( $limit > 0 && $done >= $limit ) {
					break;
				}
				$id   = (int) $id;
				$name = get_the_title( $id );
				if ( abh_tmdb_is_manual_movie( $id ) ) {
					$skipped++;
					WP_CLI::log( 'skip (manual): ' . $id . ' ' . $name );
					continue;
				}
				$done++;
				$note = array();
				if ( $refresh ) {
					$tmdb = abh_tmdb_id_from_movie( $id );
					if ( $tmdb < 1 ) {
						$fail++;
						WP_CLI::warning( $id . ' ' . $name . ': no TMDB id' );
						continue;
					}
					if ( $dry ) {
						$note[] = 'would refresh tmdb ' . $tmdb;
					} else {
						$result = abh_apply_tmdb_to_movie_post( $id, $tmdb, false );
						if ( is_wp_error( $result ) ) {
							$fail++;
							WP_CLI::warning( $id . ' ' . $name . ': ' . $result->get_error_message() );
							continue;
						}
						$ok++;
						$note[] = 'refreshed tmdb ' . $tmdb;
					}
				}
				$key = (string) get_post_meta( $id, 'cf_trailer_key', true );
				if ( $key !== '' ) {
					$trailer++;
					$note[] = 'trailer ' . $key;
				} else {
					$note[] = 'no trailer';
				}
				$note[] = 'backdrop ' . ( (string) get_post_meta( $id, 'cf_backdrop_path', true ) !== '' ? 'yes' : 'no' );
				if ( $stills && abh_movie_is_catalog( $id ) ) {
					$have = abh_writeup_gallery_items( $id );
					if ( $have ) {
						$note[] = 'stills ' . count( $have );
					} elseif ( ! $retry && (string) get_post_meta( $id, 'abh_catalog_stills_checked', true ) === '1' ) {
						// Already asked, and TMDB had nothing. Only --retry-checked
						// spends another request on it.
						$empty++;
						$note[] = 'stills none (checked)';
					} elseif ( $dry ) {
						$would_pull++;
						$note[] = 'would pull 2 stills';
					} else {
						delete_post_meta( $id, 'abh_catalog_stills_checked' );
						$items = abh_movie_ensure_catalog_stills( $id );
						$count = is_array( $items ) ? count( $items ) : 0;
						if ( $count > 0 ) {
							$pulled++;
						} else {
							$empty++;
						}
						$note[] = 'stills ' . $count;
					}
				}
				WP_CLI::log( $id . ' ' . $name . ' — ' . implode( ', ', $note ) );
				// A pass over the whole library holds every post, term, and meta
				// row it touches, so drop the cache now and then rather than
				// running the CLI process out of memory three thousand films in.
				if ( 0 === $done % 200 ) {
					wp_cache_flush();
				}
				if ( $sleep > 0 ) {
					usleep( (int) round( $sleep * 1000000 ) );
				}
			}
			WP_CLI::success(
				( $dry ? 'Would backfill ' : 'Backfilled ' ) . $done . ' films: '
				. $ok . ' refreshed, ' . $trailer . ' with a trailer, '
				. $pulled . ' given stills, ' . ( $would_pull > 0 ? $would_pull . ' would pull stills, ' : '' )
				. $empty . ' with no stills on TMDB, ' . $skipped . ' skipped, ' . $fail . ' failed.'
			);
		}
	);
	WP_CLI::add_command(
		'abh purge-tmdb-posters',
		function ( $args, $assoc ) {
			$dry = ! empty( $assoc['dry-run'] );
			$ids = get_posts(
				array(
					'post_type'      => 'movie',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$removed = 0;
			$skipped = 0;
			foreach ( $ids as $id ) {
				$id = (int) $id;
				if ( function_exists( 'abh_tmdb_is_manual_movie' ) && abh_tmdb_is_manual_movie( $id ) ) {
					$skipped++;
					continue;
				}
				if ( (string) get_post_meta( $id, 'cf_poster_path', true ) === '' ) {
					$skipped++;
					continue;
				}
				$thumb = (int) get_post_thumbnail_id( $id );
				if ( $thumb < 1 ) {
					$skipped++;
					continue;
				}
				$gallery = get_post_meta( $id, 'abh_fb_image_ids', true );
				$gallery = is_array( $gallery ) ? array_map( 'intval', $gallery ) : array();
				if ( in_array( $thumb, $gallery, true ) ) {
					$skipped++;
					continue;
				}
				if ( function_exists( 'abh_fb_attachment_is_writeup_import' ) && abh_fb_attachment_is_writeup_import( $thumb ) ) {
					$skipped++;
					continue;
				}
				WP_CLI::log( ( $dry ? 'would detach ' : 'detach ' ) . $thumb . ' from ' . $id . ' ' . get_the_title( $id ) );
				if ( ! $dry ) {
					delete_post_thumbnail( $id );
					wp_delete_attachment( $thumb, true );
				}
				$removed++;
			}
			WP_CLI::success( ( $dry ? 'Would remove ' : 'Removed ' ) . $removed . ', skipped ' . $skipped . '.' );
		}
	);
	WP_CLI::add_command(
		'abh replace-legacy-stills',
		function ( $args, $assoc ) {
			$dry   = ! empty( $assoc['dry-run'] );
			$limit = isset( $assoc['limit'] ) ? max( 1, (int) $assoc['limit'] ) : 8;
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$sleep = isset( $assoc['sleep'] ) ? max( 0, (float) $assoc['sleep'] ) : 0.15;
			$ids   = $movie > 0 ? array( $movie ) : abh_movie_legacy_writeup_ids();
			$ok    = 0;
			$fail  = 0;
			$skip  = 0;
			$files = 0;
			$stills = 0;
			foreach ( $ids as $id ) {
				$id    = (int) $id;
				$local = abh_writeup_gallery_local_ids( abh_writeup_gallery_items( $id ) );
				if ( ! $local ) {
					$skip++;
					WP_CLI::log( 'skip (no local stills): ' . $id . ' ' . get_the_title( $id ) );
					continue;
				}
				if ( $dry ) {
					WP_CLI::log( 'would replace ' . count( $local ) . ' local stills on ' . $id . ' ' . get_the_title( $id ) );
					$ok++;
					$files += count( $local );
					continue;
				}
				$result = abh_movie_replace_legacy_writeup_stills( $id, $limit );
				if ( is_wp_error( $result ) ) {
					$fail++;
					WP_CLI::warning( $id . ' ' . get_the_title( $id ) . ': ' . $result->get_error_message() );
					continue;
				}
				$ok++;
				$files  += (int) $result['deleted'];
				$stills += (int) $result['pulled'];
				WP_CLI::log( 'replaced ' . $result['deleted'] . ' files / ' . $result['pulled'] . ' TMDB stills on ' . $id . ' ' . get_the_title( $id ) );
				if ( $sleep > 0 ) {
					usleep( (int) round( $sleep * 1000000 ) );
				}
			}
			WP_CLI::success(
				( $dry ? 'Would replace ' : 'Replaced ' ) . $ok . ' writeups, deleted ' . $files . ' files, pulled ' . $stills . ' stills, skipped ' . $skip . ', failed ' . $fail . '.'
			);
		}
	);
	WP_CLI::add_command(
		'abh replace-legacy-posters',
		function ( $args, $assoc ) {
			$dry   = ! empty( $assoc['dry-run'] );
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$ids   = $movie > 0
				? array( $movie )
				: get_posts(
					array(
						'post_type'      => 'movie',
						'post_status'    => array( 'publish', 'draft' ),
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
			$ok    = 0;
			$fail  = 0;
			$skip  = 0;
			$files = 0;
			foreach ( $ids as $id ) {
				$id    = (int) $id;
				$thumb = (int) get_post_thumbnail_id( $id );
				if ( $thumb < 1 ) {
					$skip++;
					continue;
				}
				if ( $dry ) {
					$path = (string) get_post_meta( $id, 'cf_poster_path', true );
					WP_CLI::log( 'would replace featured ' . $thumb . ' on ' . $id . ' ' . get_the_title( $id ) . ( $path !== '' ? ' (has CDN path)' : '' ) );
					$ok++;
					continue;
				}
				$result = abh_movie_replace_legacy_poster( $id );
				if ( is_wp_error( $result ) ) {
					$fail++;
					WP_CLI::warning( $id . ' ' . get_the_title( $id ) . ': ' . $result->get_error_message() );
					continue;
				}
				$ok++;
				$files += (int) $result['deleted'];
				WP_CLI::log( 'replaced featured on ' . $id . ' ' . get_the_title( $id ) . ' path=' . $result['path'] . ' deleted=' . $result['deleted'] );
			}
			WP_CLI::success(
				( $dry ? 'Would replace ' : 'Replaced ' ) . $ok . ' featured posters, deleted ' . $files . ' files, skipped ' . $skip . ', failed ' . $fail . '.'
			);
		}
	);
	WP_CLI::add_command(
		'abh retarget-tmdb',
		function ( $args ) {
			if ( count( $args ) < 2 || count( $args ) % 2 !== 0 ) {
				WP_CLI::error( 'Usage: wp abh retarget-tmdb <old-slug> <tmdb-id> [<old-slug> <tmdb-id> ...]' );
			}
			for ( $i = 0, $n = count( $args ); $i < $n; $i += 2 ) {
				$result = abh_retarget_movie_tmdb( $args[ $i ], $args[ $i + 1 ] );
				if ( is_wp_error( $result ) ) {
					WP_CLI::warning( $args[ $i ] . ' -> ' . $args[ $i + 1 ] . ': ' . $result->get_error_message() );
					continue;
				}
				WP_CLI::log( $result['action'] . ' ' . $result['from'] . ' -> ' . $result['to'] . ' (post ' . $result['post_id'] . ')' );
			}
			wp_cache_flush();
			WP_CLI::success( 'Done.' );
		}
	);
}
