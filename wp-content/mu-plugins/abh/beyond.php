<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "What they don't want you to see" -- a "more like this" rail of films that
 * stream somewhere in the world but are blocked in the visitor's own country.
 *
 * This stands entirely on the data we already own and trust: TMDB
 * watch/providers (JustWatch), stored per country in wp_abh_offers. There is
 * no inference, no scraping, no obscure-service guessing. A film qualifies only
 * when the stored data shows a streaming offer (flatrate/free/ads) abroad, and
 * no listing of any kind at home -- stream, rent, or buy. Apple TV rental is
 * still a way to watch a film, so that title is not being kept from anyone.
 */

define( 'ABH_BEYOND_CACHE_VERSION', 3 );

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
	$movie_id = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( (string) $id ) : 0;
	return array(
		'tmdb'          => $id,
		'title'         => $title,
		'year'          => (string) $year,
		'poster'        => $poster,
		'permalink'     => $movie_id > 0 ? (string) get_permalink( $movie_id ) : '',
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
function abh_beyond_tmdb_candidates( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return array();
	}
	$cache_key = 'abh_beyond_cand_' . $tmdb;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$items = array();
	$seen  = array();
	foreach ( array( 'recommendations', 'similar' ) as $path ) {
		$url = add_query_arg(
			array( 'api_key' => abh_tmdb_api_key() ),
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
			if ( $id < 1 || isset( $seen[ $id ] ) || ! empty( $row['adult'] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$items[]     = $row;
		}
	}
	set_transient( $cache_key, $items, 12 * HOUR_IN_SECONDS );
	return $items;
}

/**
 * The rail: the current film first when it is itself blocked at home, then
 * similar films that are. A small fetch budget keeps the first render cheap --
 * films we have never pulled providers for beyond the budget are queued for a
 * background refresh so later renders see them. The whole list is cached per
 * home country.
 *
 * @return array[]
 */
function abh_beyond_blocked_like( $tmdb, $home, $limit = 4 ) {
	$tmdb  = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$home  = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	$limit = max( 1, min( 12, (int) $limit ) );
	if ( $tmdb === '' || $home === '' ) {
		return array();
	}
	$cache_key = 'abh_wtd_v' . ABH_BEYOND_CACHE_VERSION . '_' . $home . '_' . $limit . '_' . $tmdb;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$out      = array();
	$seen     = array( (int) $tmdb => true );
	$budget   = 8;
	$prefetch = array();

	// The current film leads when it is blocked at home. Its providers were
	// already refreshed by the offers payload, so no fetch is needed here.
	if ( function_exists( 'abh_tmdb_movie_payload' ) ) {
		$self = abh_tmdb_movie_payload( (int) $tmdb );
		if ( is_array( $self ) && empty( $self['adult'] ) ) {
			$card = abh_beyond_card(
				$tmdb,
				isset( $self['title'] ) ? $self['title'] : ( isset( $self['name'] ) ? $self['name'] : '' ),
				isset( $self['release_date'] ) ? substr( (string) $self['release_date'], 0, 4 ) : '',
				isset( $self['poster_path'] ) ? $self['poster_path'] : '',
				$home,
				true
			);
			if ( $card ) {
				$out[] = $card;
			}
		}
	}

	foreach ( abh_beyond_tmdb_candidates( $tmdb ) as $cand ) {
		if ( count( $out ) >= $limit ) {
			break;
		}
		$id = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
		if ( $id < 1 || isset( $seen[ $id ] ) ) {
			continue;
		}
		$seen[ $id ] = true;
		if ( ! abh_beyond_fetch_attempted( $id ) ) {
			if ( $budget > 0 && function_exists( 'abh_offers_refresh' ) ) {
				abh_offers_refresh( (string) $id );
				$budget--;
			} else {
				$prefetch[] = $id; // Seen later, once the background job catches up.
				continue;
			}
		}
		$card = abh_beyond_card(
			$id,
			isset( $cand['title'] ) && $cand['title'] !== '' ? $cand['title'] : ( isset( $cand['name'] ) ? $cand['name'] : '' ),
			isset( $cand['release_date'] ) ? substr( (string) $cand['release_date'], 0, 4 ) : '',
			isset( $cand['poster_path'] ) ? $cand['poster_path'] : '',
			$home,
			false
		);
		if ( $card ) {
			$out[] = $card;
		}
	}

	if ( $prefetch ) {
		$prefetch = array_slice( array_values( array_unique( $prefetch ) ), 0, 40 );
		if ( ! wp_next_scheduled( 'abh_beyond_prefetch', array( $prefetch, $tmdb ) ) ) {
			wp_schedule_single_event( time() + 30, 'abh_beyond_prefetch', array( $prefetch, $tmdb ) );
		}
		// Incomplete: more candidates still need a providers fetch. Do not pin
		// an empty (or short) rail for 12 hours -- that is why Suburbia showed
		// nothing after the first render used up its fetch budget.
		if ( $out ) {
			set_transient( $cache_key, $out, 10 * MINUTE_IN_SECONDS );
		}
		return $out;
	}

	set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

add_action(
	'abh_beyond_prefetch',
	static function ( $ids, $source = '' ) {
		if ( ! function_exists( 'abh_offers_refresh' ) ) {
			return;
		}
		foreach ( (array) $ids as $id ) {
			if ( preg_match( '/^[0-9]+$/', (string) $id ) ) {
				abh_offers_refresh( (string) $id );
			}
		}
		if ( $source !== '' && function_exists( 'abh_beyond_forget' ) ) {
			abh_beyond_forget( $source );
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
	$like = $wpdb->esc_like( '_transient_abh_wtd_v' . ABH_BEYOND_CACHE_VERSION . '_' ) . '%' . $wpdb->esc_like( '_' . $tmdb );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '_transient_timeout' . substr( $like, 10 ) ) );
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
		'home'      => $home,
		'home_name' => function_exists( 'abh_offers_country_name' ) ? abh_offers_country_name( $home ) : $home,
		'blocked'   => $tmdb !== '' ? abh_beyond_blocked_like( $tmdb, $home, 4 ) : array(),
	);
}

/**
 * Site markup: the heading plus the rail. Rendered under the JustWatch card by
 * abh_justwatch_markup(). Nothing shows when no film qualifies.
 */
function abh_beyond_markup( $beyond ) {
	if ( ! is_array( $beyond ) || empty( $beyond['blocked'] ) || ! is_array( $beyond['blocked'] ) ) {
		return '';
	}
	$beyond['blocked'] = array_slice( $beyond['blocked'], 0, 4 );
	if ( ! $beyond['blocked'] ) {
		return '';
	}
	$html  = '<div class="abh-beyond">';
	$html .= '<p class="abh-justwatch-title">What they don&#8217;t want you to see</p>';
	$html .= '<p class="abh-justwatch-empty">Similar movies only streaming in other territories</p>';
	$html .= abh_beyond_blocked_markup( $beyond['blocked'] );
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
	$html = '<div class="abh-beyond-mlt"><ul class="abh-beyond-mlt-list">';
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
		$link    = ! empty( $card['permalink'] )
			? (string) $card['permalink']
			: 'https://www.themoviedb.org/movie/' . (int) $card['tmdb'];

		$inner = '';
		if ( $poster !== '' ) {
			$inner .= '<img src="' . esc_url( $poster ) . '" alt="" width="120" height="180" loading="lazy" />';
		} else {
			$inner .= '<span class="abh-beyond-mlt-placeholder" aria-hidden="true"></span>';
		}
		if ( $current ) {
			$inner .= '<span class="abh-beyond-mlt-this">This film</span>';
		}
		$inner .= '<span class="abh-beyond-mlt-name">' . esc_html( $caption ) . '</span>';
		$inner .= '<span class="abh-beyond-mlt-services">' . esc_html( 'Streaming in ' . $where ) . '</span>';

		$html .= '<li class="abh-beyond-mlt-card' . ( $current ? ' is-current' : '' ) . '">';
		$target = ! empty( $card['permalink'] ) ? '' : ' target="_blank" rel="noopener noreferrer"';
		$html  .= '<a class="abh-beyond-mlt-link" href="' . esc_url( $link ) . '"' . $target . '>' . $inner . '</a>';
		$html  .= '</li>';
	}
	$html .= '</ul></div>';
	return $html;
}
