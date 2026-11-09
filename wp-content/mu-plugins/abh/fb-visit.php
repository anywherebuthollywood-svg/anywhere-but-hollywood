<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_is_facebook_in_app( $ua = '' ) {
	$ua = $ua !== '' ? $ua : ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '' );
	return (bool) preg_match( '/FBAN|FBAV|FB_IAB|FBIOS|FB4A|Instagram|Messenger/i', $ua );
}

add_filter(
	'body_class',
	function ( $classes ) {
		if ( abh_is_facebook_in_app() ) {
			$classes[] = 'abh-is-fbia';
		}
		return $classes;
	}
);

function abh_guest_log_markup() {
	if ( is_user_logged_in() || ! is_singular( 'movie' ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	if ( $tmdb === '' ) {
		return '';
	}
	$star_svg = function_exists( 'abh_star_svg' ) ? abh_star_svg() : '';
	$html     = '<div class="abh-guest-log" data-tmdb="' . esc_attr( $tmdb ) . '">';
	$html    .= '<button type="button" class="abh-submit button abh-guest-watched abh-gold-hover" aria-pressed="false">I watched this</button>';
	$html    .= '<div class="abh-guest-rate">';
	$html    .= '<div class="abh-guest-stars" role="radiogroup" aria-label="Rate this movie">';
	for ( $i = 1; $i <= 5; $i++ ) {
		$label = $i === 1 ? '1 star' : $i . ' stars';
		$html .= '<button type="button" class="abh-guest-star" data-rating="' . $i . '" role="radio" aria-checked="false" aria-label="' . esc_attr( $label ) . '">' . $star_svg . '</button>';
	}
	$html .= '</div>';
	$html .= '<span class="abh-rate-label">Rate this film</span>';
	$html .= '</div>';
	$html .= '<button type="button" class="abh-library-login abh-login-gate abh-library-notes-link" data-login-title="Save with notes" data-login-copy="Create a free account to keep ratings, notes, and viewing dates.">Save with notes</button>';
	$html .= '<p class="abh-guest-keep" hidden>';
	$html .= '<span class="abh-guest-keep-copy">Saved on this device. <button type="button" class="abh-guest-keep-link abh-login-gate" data-login-title="Keep your log" data-login-copy="Create a free account so this rating stays with you.">Create a free account</button> to keep it.</span>';
	$html .= '<span class="abh-guest-keep-other">Your picks are saved on this device.</span>';
	$html .= '<button type="button" class="abh-guest-clear" hidden>Remove picks</button>';
	$html .= '</p>';
	$html .= '<div class="abh-guest-progress" aria-live="polite">';
	$html .= '<div class="abh-guest-meter">';
	for ( $i = 0; $i < 3; $i++ ) {
		$html .= '<span class="abh-guest-slot" aria-hidden="true"></span>';
	}
	$html .= '</div>';
	$html .= '<p class="abh-guest-meter-copy">Rate 3 films and your recommendations are ready.</p>';
	$html .= '</div>';
	$html .= '</div>';
	return $html;
}

function abh_movie_related_name_set( $raw, $from_cast = false, $limit = 0 ) {
	$raw = is_string( $raw ) ? trim( $raw ) : '';
	if ( $raw === '' ) {
		return array();
	}
	if ( $from_cast && function_exists( 'abh_movie_cast_names' ) ) {
		$names = abh_movie_cast_names( $raw );
	} else {
		$names = array_map( 'trim', explode( ',', $raw ) );
	}
	$set = array();
	foreach ( $names as $name ) {
		$name = strtolower( preg_replace( '/\s+/', ' ', (string) $name ) );
		$name = trim( $name );
		if ( $name !== '' ) {
			$set[ $name ] = true;
		}
		// Billing order is the stored order, so the first N names are the leads.
		if ( $limit > 0 && count( $set ) >= $limit ) {
			break;
		}
	}
	return $set;
}

function abh_movie_related_country_set_from_raw( $raw ) {
	$set = array();
	foreach ( preg_split( '/\s*,\s*/', (string) $raw ) as $part ) {
		$part = trim( (string) $part );
		if ( $part === '' ) {
			continue;
		}
		$code = function_exists( 'abh_disc_match_country' ) ? abh_disc_match_country( $part ) : '';
		$key  = $code !== '' ? $code : strtolower( preg_replace( '/\s+/', ' ', $part ) );
		if ( $key !== '' ) {
			$set[ $key ] = true;
		}
	}
	return $set;
}

function abh_movie_related_country_set( $movie_id ) {
	$raw = trim( (string) get_post_meta( $movie_id, 'cf_production_countries', true ) );
	if ( $raw === '' ) {
		$raw = trim( (string) get_post_meta( $movie_id, 'cf_origin_country', true ) );
	}
	return abh_movie_related_country_set_from_raw( $raw );
}

function abh_movie_related_country_match_set( $codes ) {
	if ( ! $codes ) {
		return array();
	}
	$match = $codes;
	unset( $match['US'], $match['united states'], $match['united states of america'] );
	return $match;
}

function abh_movie_related_fingerprint_from_fields( $fields ) {
	$fields    = is_array( $fields ) ? $fields : array();
	$get       = static function ( $key ) use ( $fields ) {
		return isset( $fields[ $key ] ) ? (string) $fields[ $key ] : '';
	};
	$directors = abh_movie_related_name_set( $get( 'cf_director' ) );
	$writers   = abh_movie_related_name_set( $get( 'cf_writers' ) );
	$camera    = abh_movie_related_name_set( $get( 'cf_cinematography' ) );
	$music     = abh_movie_related_name_set( $get( 'cf_music' ) );
	$cast      = abh_movie_related_name_set( $get( 'cf_cast' ), true, 6 );
	$collection = array();
	$coll_id    = preg_replace( '/\D/', '', $get( 'cf_collection_id' ) );
	if ( $coll_id !== '' ) {
		$collection[ 'id:' . $coll_id ] = true;
	} else {
		$collection = abh_movie_related_name_set( $get( 'cf_collection_name' ) );
	}
	$countries = $get( 'cf_production_countries' );
	if ( $countries === '' ) {
		$countries = $get( 'cf_origin_country' );
	}
	return array(
		'genres'         => abh_movie_related_name_set( $get( 'cf_genres' ) ),
		'directors'      => $directors,
		'writers'        => $writers,
		'cinematography' => $camera,
		'music'          => $music,
		'cast'           => $cast,
		'people'         => $directors + $writers + $camera + $music + $cast,
		'studios'        => abh_movie_related_name_set( $get( 'cf_production_companies' ) ),
		'collection'     => $collection,
		'countries'      => abh_movie_related_country_set_from_raw( $countries ),
		'year'           => (int) $get( 'cf_release_year' ),
	);
}

function abh_movie_related_fingerprint( $movie_id ) {
	$movie_id = (int) $movie_id;
	$keys     = array(
		'cf_director',
		'cf_writers',
		'cf_cinematography',
		'cf_music',
		'cf_cast',
		'cf_collection_id',
		'cf_collection_name',
		'cf_genres',
		'cf_production_companies',
		'cf_production_countries',
		'cf_origin_country',
		'cf_release_year',
	);
	$fields = array();
	foreach ( $keys as $key ) {
		$fields[ $key ] = (string) get_post_meta( $movie_id, $key, true );
	}
	return abh_movie_related_fingerprint_from_fields( $fields );
}

function abh_movie_related_set_count( $left, $right ) {
	if ( ! $left || ! $right ) {
		return 0;
	}
	return count( array_intersect_key( $left, $right ) );
}

function abh_movie_related_fp_set( $fingerprint, $key ) {
	return ( is_array( $fingerprint ) && isset( $fingerprint[ $key ] ) && is_array( $fingerprint[ $key ] ) ) ? $fingerprint[ $key ] : array();
}

/**
 * Document frequency of every term, per category, across the candidate corpus.
 *
 * @param array $fingerprints id => fingerprint.
 * @return array category => term => number of films carrying it.
 */
function abh_movie_related_df( $fingerprints ) {
	$df = array();
	foreach ( $fingerprints as $fingerprint ) {
		foreach ( array( 'genres', 'directors', 'writers', 'cinematography', 'music', 'cast', 'studios', 'countries' ) as $kind ) {
			$set = abh_movie_related_fp_set( $fingerprint, $kind );
			foreach ( $set as $term => $unused ) {
				if ( ! isset( $df[ $kind ][ $term ] ) ) {
					$df[ $kind ][ $term ] = 0;
				}
				$df[ $kind ][ $term ]++;
			}
		}
	}
	return $df;
}

/**
 * Inverse document frequency, normalised to roughly 0..1.
 *
 * A term in every film scores ~0, a term carried by one film scores ~1. This is
 * what separates a shared director from a shared "Comedy", and what deflates
 * boilerplate studios without a hardcoded blocklist.
 */
function abh_movie_related_term_weight( $kind, $term, $df, $corpus ) {
	$corpus = (int) $corpus;
	$seen   = isset( $df[ $kind ][ $term ] ) ? (int) $df[ $kind ][ $term ] : 0;
	if ( $corpus < 2 || $seen < 1 ) {
		return 1.0;
	}
	$weight = log( ( $corpus + 1 ) / ( $seen + 1 ) ) / log( $corpus + 1 );
	if ( $weight < 0.05 ) {
		$weight = 0.05;
	}
	return $weight > 1.0 ? 1.0 : $weight;
}

/**
 * Weighted overlap of two term sets: every shared term contributes its category
 * base weight damped by how common that term is in the corpus.
 *
 * $decay lowers the value of later entries in an ordered set. Cast is stored in
 * billing order, so a shared lead is worth more than a shared bit player.
 */
function abh_movie_related_set_weight( $left, $right, $base, $kind, $df, $corpus, $decay = 0.0 ) {
	if ( ! $left || ! $right ) {
		return 0.0;
	}
	$sum = 0.0;
	$i   = 0;
	foreach ( $left as $term => $unused ) {
		if ( isset( $right[ $term ] ) ) {
			$factor = $decay > 0.0 ? max( 0.3, 1.0 - ( $decay * $i ) ) : 1.0;
			$sum   += $base * $factor * abh_movie_related_term_weight( $kind, $term, $df, $corpus );
		}
		$i++;
	}
	return $sum;
}

/**
 * How much the weak axes are worth across a release-year gap.
 *
 * A shared genre is a real signal between two films of the same decade and
 * close to noise between a 1966 film and a 1992 one, so genres, countries,
 * studios and cast are damped by the distance. The strong axes are not damped:
 * Bergman is Bergman in 1966 and in 1982, and a franchise is a franchise.
 * Unknown years sit at 0.75 — neither endorsed nor punished.
 */
function abh_movie_related_era_factor( $source_year, $other_year ) {
	$source_year = (int) $source_year;
	$other_year  = (int) $other_year;
	if ( $source_year < 1900 || $other_year < 1900 ) {
		return 0.75;
	}
	return max( 0.4, 1.0 - ( 0.02 * abs( $source_year - $other_year ) ) );
}

/**
 * Release-year distance, for ordering candidates that score the same.
 *
 * Not a post date: the newest writeup is not a better recommendation than an
 * older one, and using the date here is what put a film published this morning
 * in a 1966 film's row.
 */
function abh_movie_related_year_gap( $source_year, $other_year ) {
	$source_year = (int) $source_year;
	$other_year  = (int) $other_year;
	if ( $source_year < 1900 || $other_year < 1900 ) {
		return 1000;
	}
	return abs( $source_year - $other_year );
}

/**
 * Weighted affinity of one candidate against the source, before the gate.
 *
 * 'match' is the "this is a relationship" gate the row has always used: a
 * shared collection, one shared person in any credit, or two of genres +
 * countries. 'shared' counts every term in common, whatever the gate says, and
 * is what lets the row fall back on neighbours of the source instead of on the
 * newest films in the catalog.
 *
 * $df and $corpus are the corpus statistics from abh_movie_related_df(). When
 * they are absent the original flat weights are used, so callers that only have
 * two fingerprints still get a sane ordering.
 *
 * @return array{match: bool, score: float, shared: int, gap: int}
 */
function abh_movie_related_affinity( $source, $other, $df = array(), $corpus = 0 ) {
	$source_genres    = abh_movie_related_fp_set( $source, 'genres' );
	$other_genres     = abh_movie_related_fp_set( $other, 'genres' );
	$source_studios   = abh_movie_related_fp_set( $source, 'studios' );
	$other_studios    = abh_movie_related_fp_set( $other, 'studios' );
	$source_countries = abh_movie_related_country_match_set( abh_movie_related_fp_set( $source, 'countries' ) );
	$other_countries  = abh_movie_related_fp_set( $other, 'countries' );
	$genres           = abh_movie_related_set_count( $source_genres, $other_genres );
	$directors        = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'directors' ), abh_movie_related_fp_set( $other, 'directors' ) );
	$people           = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'people' ), abh_movie_related_fp_set( $other, 'people' ) );
	$studios          = abh_movie_related_set_count( $source_studios, $other_studios );
	$collection       = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'collection' ), abh_movie_related_fp_set( $other, 'collection' ) );
	$countries        = $source_countries ? abh_movie_related_set_count( $source_countries, $other_countries ) : 0;
	$source_year      = (int) ( isset( $source['year'] ) ? $source['year'] : 0 );
	$other_year       = (int) ( isset( $other['year'] ) ? $other['year'] : 0 );
	$same_decade      = $source_year >= 1900 && $other_year >= 1900 && (int) floor( $source_year / 10 ) === (int) floor( $other_year / 10 );

	$match = ( $collection > 0 || $people > 0 || ( $genres + $countries ) >= 2 );
	$out   = array(
		'match'  => $match,
		'score'  => 0.0,
		'shared' => $collection + $people + $genres + $countries + $studios,
		'gap'    => abh_movie_related_year_gap( $source_year, $other_year ),
	);

	// The score is computed whether or not the gate is passed. A pair that
	// fails the gate is still a neighbour, and the row needs to know which
	// neighbour is the closest one; abh_movie_related_fingerprint_score() is
	// where the gate turns that distance into a zero.
	if ( ! $df || $corpus < 2 ) {
		$score  = $collection ? 16 : 0;
		$score += 10 * $directors;
		$score += 6 * max( 0, $people - $directors );
		$score += 3 * $genres;
		$score += 4 * $countries;
		$score += 2 * $studios;
		$out['score'] = (float) ( $score + ( $same_decade ? 1 : 0 ) );
		return $out;
	}

	$era   = abh_movie_related_era_factor( $source_year, $other_year );
	$weak  = abh_movie_related_set_weight( $source_genres, $other_genres, 4, 'genres', $df, $corpus );
	$weak += abh_movie_related_set_weight( $source_countries, $other_countries, 5, 'countries', $df, $corpus );
	$weak += abh_movie_related_set_weight( $source_studios, $other_studios, 3, 'studios', $df, $corpus );
	$weak += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'cast' ), abh_movie_related_fp_set( $other, 'cast' ), 5, 'cast', $df, $corpus, 0.14 );

	$score  = $collection ? 24.0 : 0.0;
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'directors' ), abh_movie_related_fp_set( $other, 'directors' ), 14, 'directors', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'writers' ), abh_movie_related_fp_set( $other, 'writers' ), 8, 'writers', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'cinematography' ), abh_movie_related_fp_set( $other, 'cinematography' ), 5, 'cinematography', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'music' ), abh_movie_related_fp_set( $other, 'music' ), 5, 'music', $df, $corpus );
	$score += $weak * $era;
	$score += $same_decade ? 1.0 : 0.0;

	$out['score'] = (float) $score;
	return $out;
}

/**
 * Score one candidate fingerprint against the source.
 *
 * Returns 0 when the pair is not a relationship at all. The row uses
 * abh_movie_related_affinity() when it wants the ungated distance instead.
 */
function abh_movie_related_fingerprint_score( $source, $other, $df = array(), $corpus = 0 ) {
	$affinity = abh_movie_related_affinity( $source, $other, $df, $corpus );
	return $affinity['match'] ? $affinity['score'] : 0;
}

/**
 * Rank candidate fingerprints against the source.
 *
 * 'related' is the row proper: the gate is passed and the score clears the
 * floor of 1, exactly the films the row has always been allowed to show.
 * 'near' is the neighbourhood the row falls back on when there are fewer
 * matches than slots — films that share at least one axis but not enough to be
 * called related. Every candidate in either list has something in common with
 * the source, which is the point: the old fallback asked the database for the
 * newest writeups instead and answered with films that shared nothing but
 * their publication date.
 *
 * Nothing here looks at a post date. Ties go to the closer year, then to the
 * lower id, so the row is stable from one page load to the next and a film
 * published this morning cannot win a slot over a better neighbour.
 *
 * @param array $source       Source fingerprint.
 * @param array $fingerprints id => fingerprint.
 * @return array{related: int[], near: int[]}
 */
function abh_movie_related_rank_fingerprints( $source, $fingerprints ) {
	$df     = abh_movie_related_df( $fingerprints );
	$corpus = count( $fingerprints );
	$rows   = array(
		'related' => array(),
		'near'    => array(),
	);
	foreach ( $fingerprints as $id => $other ) {
		$affinity = abh_movie_related_affinity( $source, $other, $df, $corpus );
		if ( $affinity['shared'] < 1 ) {
			continue;
		}
		$related = $affinity['match'] && $affinity['score'] >= 1;
		$rows[ $related ? 'related' : 'near' ][] = array(
			'id'    => (int) $id,
			'score' => (float) $affinity['score'],
			'gap'   => (int) $affinity['gap'],
		);
	}
	$order = function ( $a, $b ) {
		if ( abs( $a['score'] - $b['score'] ) > 0.0001 ) {
			return $b['score'] <=> $a['score'];
		}
		if ( $a['gap'] !== $b['gap'] ) {
			return $a['gap'] <=> $b['gap'];
		}
		return $a['id'] <=> $b['id'];
	};
	usort( $rows['related'], $order );
	usort( $rows['near'], $order );
	return array(
		'related' => array_map( 'intval', wp_list_pluck( $rows['related'], 'id' ) ),
		'near'    => array_map( 'intval', wp_list_pluck( $rows['near'], 'id' ) ),
	);
}

/**
 * Rank the catalog against one film.
 *
 * One query and one fingerprint pass, whatever the caller needs: the row walks
 * the result instead of asking for a count, so a short 'related' list is not a
 * reason to go back to the database for unrelated films.
 *
 * @return array{related: int[], near: int[]}
 */
function abh_movie_related_rank( $movie_id, $seen, $pool = 'writeups' ) {
	$empty  = array(
		'related' => array(),
		'near'    => array(),
	);
	$source = abh_movie_related_fingerprint( (int) $movie_id );
	if ( ! $source['genres'] && ! $source['people'] && ! $source['collection'] ) {
		return $empty;
	}
	$query = array(
		'post_type'              => 'movie',
		'post_status'            => 'publish',
		'posts_per_page'         => -1,
		'post__not_in'           => array_map( 'intval', array_keys( $seen ) ),
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'ignore_sticky_posts'    => true,
		'update_post_term_cache' => false,
	);
	if ( $pool !== 'catalog' ) {
		$query['meta_query'] = array(
			array(
				'key'     => 'abh_editorial',
				'value'   => '',
				'compare' => '!=',
			),
		);
	}
	$q = new WP_Query( $query );
	$candidates = array();
	foreach ( $q->posts as $id ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $seen[ $id ] ) ) {
			continue;
		}
		$candidates[] = $id;
	}
	if ( ! $candidates ) {
		return $empty;
	}

	// One bulk meta prime, then one fingerprint per film that is reused for the
	// corpus statistics and for scoring. Without the statistics every shared
	// term is worth its flat weight, which is how "Comedy" ends up ranking
	// alongside a shared cinematographer.
	update_meta_cache( 'post', $candidates );
	$fingerprints = array();
	foreach ( $candidates as $id ) {
		$fingerprints[ $id ] = abh_movie_related_fingerprint( $id );
	}
	return abh_movie_related_rank_fingerprints( $source, $fingerprints );
}

/**
 * The related row's ids, best first.
 *
 * Kept for callers that only want the row proper; the fallback tier lives in
 * abh_movie_related_rank().
 */
function abh_movie_related_tmdb_ids( $movie_id, $seen, $need ) {
	$need = (int) $need;
	if ( $need < 1 ) {
		return array();
	}
	$rank = abh_movie_related_rank( $movie_id, $seen );
	return array_slice( $rank['related'], 0, $need );
}

function abh_movie_related_ids( $movie_id, $limit = 6 ) {
	$movie_id = (int) $movie_id;
	$limit    = max( 1, min( 48, (int) $limit ) );
	$cache_key = 'abh_related_ids_v1_' . $movie_id . '_' . $limit;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return array_values( array_map( 'intval', $cached ) );
	}
	$ids      = array();
	$seen     = array( $movie_id => true );

	$push = function ( $id ) use ( &$ids, &$seen, $limit ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $seen[ $id ] ) || count( $ids ) >= $limit ) {
			return;
		}
		if ( function_exists( 'abh_claude_related_is_on_site' ) && ! abh_claude_related_is_on_site( $id ) ) {
			return;
		}
		$seen[ $id ] = true;
		$ids[]       = $id;
	};

	if ( function_exists( 'abh_claude_related_cards' ) ) {
		$picked = get_post_meta( $movie_id, 'abh_claude_related_ids', true );
		foreach ( abh_claude_related_cards( $picked ) as $card ) {
			$push( isset( $card['id'] ) ? $card['id'] : 0 );
		}
	}

	if ( count( $ids ) < $limit ) {
		// $push, not the ranker, is what enforces on-site, so the whole list is
		// walked: an off-site high scorer must not burn a slot. 'related' is the
		// row proper; 'near' fills what is left from films that still share an
		// axis with this one. There is deliberately no third tier — an honest
		// short row beats a full row of the newest writeups, which is what used
		// to put a film posted this morning beside a 1966 one.
		$rank = abh_movie_related_rank( $movie_id, $seen );
		foreach ( array( 'related', 'near' ) as $tier ) {
			foreach ( $rank[ $tier ] as $id ) {
				$push( $id );
				if ( count( $ids ) >= $limit ) {
					break 2;
				}
			}
		}
	}

	set_transient( $cache_key, $ids, 12 * HOUR_IN_SECONDS );
	return $ids;
}

function abh_movie_more_like_this_markup( $movie_id = 0 ) {
	$movie_id = $movie_id ? (int) $movie_id : (int) get_the_ID();
	if ( $movie_id < 1 ) {
		return '';
	}
	$want = is_user_logged_in() ? 6 : 9;
	$ids  = abh_movie_related_ids( $movie_id, $want );
	if ( ! $ids ) {
		return '';
	}
	$open   = array_slice( $ids, 0, 6 );
	$locked = is_user_logged_in() ? array() : array_slice( $ids, 6, 3 );
	$html   = '<section class="abh-more-like" aria-label="Related movies we\'ve featured">';
	$html  .= '<h2 class="abh-more-like-title">Related movies we\'ve featured</h2>';
	$html  .= '<ul class="abh-more-like-list">';
	foreach ( $open as $id ) {
		$label  = function_exists( 'abh_claude_movie_label_parts' ) ? abh_claude_movie_label_parts( $id ) : array( 'title' => get_the_title( $id ), 'year' => '' );
		$title  = $label['title'] !== '' ? $label['title'] : get_the_title( $id );
		$year   = $label['year'];
		$link   = get_permalink( $id );
		$poster = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $id ) : '';
		if ( $poster === '' && function_exists( 'abh_movie_poster_source_url' ) ) {
			$poster = abh_movie_poster_source_url( $id );
		}
		$caption = $year !== '' ? $title . ' (' . $year . ')' : $title;
		$html   .= '<li class="abh-more-like-card">';
		$html   .= '<a href="' . esc_url( $link ) . '">';
		if ( is_string( $poster ) && $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="" width="160" height="240" loading="lazy" />';
		} else {
			$html .= '<span class="abh-more-like-placeholder" aria-hidden="true"></span>';
		}
		if ( function_exists( 'abh_discuss_count_badge' ) ) {
			$html .= abh_discuss_count_badge( $id );
		}
		$html .= '<span class="abh-more-like-name">' . esc_html( $caption ) . '</span>';
		$html .= '</a></li>';
	}
	$html .= '</ul>';
	if ( $locked ) {
		$html .= '<div class="abh-more-like-locked">';
		$html .= '<p class="abh-more-like-locked-label">Films scored for your taste</p>';
		$html .= '<button type="button" class="abh-more-like-lock abh-login-gate" data-login-title="Films picked for you" data-login-copy="Create a free account and the same scoring uses the films you rate.">';
		foreach ( $locked as $id ) {
			$poster = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $id ) : '';
			if ( $poster === '' && function_exists( 'abh_movie_poster_source_url' ) ) {
				$poster = abh_movie_poster_source_url( $id );
			}
			$html .= '<span class="abh-more-like-frost">';
			if ( is_string( $poster ) && $poster !== '' ) {
				$html .= '<img src="' . esc_url( $poster ) . '" alt="" width="80" height="120" loading="lazy" />';
			}
			$html .= '</span>';
		}
		$html .= '<span class="abh-more-like-lock-icon" aria-hidden="true"></span>';
		$html .= '</button></div>';
	}
	$html .= '</section>';
	return $html;
}

function abh_comment_verify_markup() {
	$user = wp_get_current_user();
	if ( ! ( $user instanceof WP_User ) || $user->ID < 1 ) {
		return '';
	}
	$html  = '<div class="abh-comment-verify">';
	$html .= '<p class="abh-comment-verify-copy">Confirm your email to join the discussion. Check your inbox for the link we sent.</p>';
	$html .= '<form class="abh-comment-verify-form" method="post" action="">';
	$html .= wp_nonce_field( 'abh_verify_resend', 'abh_verify_resend_nonce', true, false );
	$html .= '<input type="hidden" name="abh_verify_email" value="' . esc_attr( $user->user_email ) . '" />';
	$html .= '<input type="hidden" name="abh_verify_resend" value="1" />';
	$html .= '<button type="submit" class="abh-submit button">Send a new link</button>';
	$html .= '</form></div>';
	return $html;
}

add_filter(
	'comment_form_fields',
	function ( $fields ) {
		if ( ! is_user_logged_in() || ! function_exists( 'abh_user_email_is_verified' ) ) {
			return $fields;
		}
		if ( abh_user_email_is_verified( wp_get_current_user() ) ) {
			return $fields;
		}
		return array();
	},
	30
);

add_filter(
	'comment_form_defaults',
	function ( $defaults ) {
		if ( ! is_user_logged_in() || ! function_exists( 'abh_user_email_is_verified' ) ) {
			return $defaults;
		}
		if ( abh_user_email_is_verified( wp_get_current_user() ) ) {
			return $defaults;
		}
		$defaults['comment_field']        = '';
		$defaults['submit_field']         = '';
		$defaults['logged_in_as']         = abh_comment_verify_markup();
		$defaults['must_log_in']          = '';
		$defaults['comment_notes_before'] = '';
		$defaults['comment_notes_after']  = '';
		return $defaults;
	},
	30
);

add_filter(
	'preprocess_comment',
	function ( $commentdata ) {
		$user_id = get_current_user_id();
		if ( $user_id && function_exists( 'abh_user_email_is_verified' ) && ! abh_user_email_is_verified( $user_id ) ) {
			wp_die(
				'Confirm your email before commenting. Check your inbox for the confirmation link.',
				'Confirm your email',
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}
		return $commentdata;
	},
	1
);

add_action(
	'wp_ajax_abh_import_guest_library',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		if ( ! function_exists( 'abh_library_save' ) ) {
			wp_send_json_success( array( 'imported' => 0 ) );
		}
		$raw   = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $items ) ) {
			wp_send_json_success( array( 'imported' => 0 ) );
		}
		$user_id = get_current_user_id();
		$n       = 0;
		$failed  = 0;
		foreach ( array_slice( $items, 0, 20 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$tmdb = isset( $item['tmdb_id'] ) ? (string) $item['tmdb_id'] : '';
			$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
			if ( $tmdb === '' ) {
				continue;
			}
			if ( function_exists( 'abh_library_get_by_tmdb' ) && abh_library_get_by_tmdb( $user_id, $tmdb ) ) {
				continue;
			}
			$rating  = isset( $item['rating'] ) ? (int) $item['rating'] : 0;
			$watched = ! empty( $item['watched'] ) || $rating >= 1;
			$row     = abh_library_save(
				$user_id,
				array(
					'tmdb_id'  => $tmdb,
					'rating'   => $rating >= 1 && $rating <= 5 ? $rating : '',
					'watched'  => $watched,
					'viewings' => $watched ? array( array( 'watched_at' => wp_date( 'Y-m-d' ), 'format' => '' ) ) : array(),
				)
			);
			if ( is_wp_error( $row ) ) {
				$failed++;
				continue;
			}
			$n++;
		}
		wp_send_json_success( array( 'imported' => $n, 'failed' => $failed ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() ) {
			return;
		}
		$css  = '.abh-fbia-banner{margin:0;padding:.7rem .9rem;background:#1c3a4a;color:#f7f3ea;font-size:.92rem;line-height:1.4}';
		$css .= '.abh-fbia-banner p{margin:0 0 .45rem}';
		$css .= '.abh-fbia-banner-actions{display:flex;flex-wrap:wrap;gap:.5rem}';
		$css .= '.abh-fbia-banner button,.abh-fbia-banner a{appearance:none;margin:0;padding:.35rem .7rem;border:1px solid #e8c27a;border-radius:999px;background:transparent;color:#e8c27a;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}';
		$css .= '.movie-page-watch,.movie-page-avail{display:block;margin:0;width:100%;align-items:start}';
		$css .= '.movie-page-watch .abh-discs,.movie-page-columns>.movie-page-side>.abh-discs,.movie-page-columns>.movie-page-main>.abh-discs{margin:0;padding:22px 24px 18px;background:#f6f1e6;border-radius:20px;border:1px solid rgba(165,135,76,.38);overflow:visible}';
		$css .= '.movie-page-tmdb .abh-disc-list,.movie-page-columns .abh-disc-list,.movie-page-avail .abh-disc-list{grid-template-columns:1fr}';
		$css .= '.movie-page-avail .abh-justwatch,.movie-page-columns .abh-justwatch{margin:0}';
		$css .= 'body.single-movie .movie-page-hero .abh-library-actions,body.single-movie .movie-page-layout .abh-library-actions{justify-content:flex-start!important;text-align:left!important;margin:0}';
		$css .= 'body.single-movie .movie-page-hero .abh-movie-share{text-align:left}';
		$css .= 'body.single-movie .movie-page-hero .abh-movie-share .abh-movie-share-list{justify-content:flex-start}';
		$css .= 'body.single-movie .movie-page-heading .abh-movie-share{text-align:right}';
		$css .= 'body.single-movie .movie-page-heading .abh-movie-share .abh-movie-share-list{justify-content:flex-end}';
		$css .= '@media (max-width:768px){';
		$css .= '.movie-page-avail{grid-template-columns:1fr;gap:16px}';
		$css .= '.movie-page-watch .abh-discs,.movie-page-columns>.movie-page-side>.abh-discs{margin:0}';
		$css .= 'body.single-movie .movie-page-heading{flex-direction:column;align-items:stretch;justify-content:flex-start;gap:10px}';
		$css .= 'body.single-movie .movie-page-heading .movie-page-title{flex:none;width:100%}';
		$css .= 'body.single-movie .movie-page-heading .abh-movie-share{width:100%;text-align:left;margin:0 0 .5rem}';
		$css .= 'body.single-movie .movie-page-heading .abh-movie-share .abh-movie-share-list{justify-content:flex-start}';
		$css .= '}';
		$css .= '.abh-guest-log{display:flex;flex-wrap:wrap;align-items:center;gap:.55rem .9rem;width:100%;margin:0}';
		$css .= '.abh-guest-watched[aria-pressed="true"]{filter:none!important;box-shadow:inset 0 0 0 2px #2A4657!important}';
		$css .= '.abh-guest-rate{display:inline-flex;align-items:center;flex-wrap:wrap;gap:6px 10px}';
		$css .= '.abh-rate-label{font-size:.9rem;font-weight:700;color:#6b7c86;line-height:1.3;white-space:nowrap}';
		$css .= '.abh-guest-stars{display:flex;gap:2px}';
		$css .= '.abh-guest-star{appearance:none;margin:0;padding:2px;border:0;background:transparent;color:#c5ced4;cursor:pointer;width:32px;height:32px}';
		$css .= '.abh-guest-star svg{width:26px;height:26px;display:block;fill:currentColor}';
		$css .= '.abh-guest-star.is-on{color:#d4a017}';
		$css .= '.abh-library-notes-link,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:hover,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:focus{appearance:none;margin:0;padding:0;border:0;background:none!important;box-shadow:none!important;color:#5c6f7c;font:inherit;font-size:.92rem;font-weight:700;text-decoration:underline;text-underline-offset:3px;cursor:pointer;transform:none}';
		$css .= 'body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:hover,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:focus{color:#a5874c}';
		$css .= '.abh-guest-keep{width:100%;margin:0;color:#5c6f7c;font-size:.88rem}';
		$css .= '.abh-guest-keep[hidden],.abh-guest-keep-copy[hidden],.abh-guest-keep-other[hidden],.abh-guest-clear[hidden]{display:none!important}';
		$css .= '.abh-guest-keep-link{appearance:none;margin:0;padding:0;border:0;background:none;color:#a5874c;font:inherit;font-weight:700;text-decoration:underline;text-underline-offset:2px;cursor:pointer}';
		$css .= '.abh-guest-clear{appearance:none;margin:0 0 0 .6rem;padding:0;border:0;background:none;color:#5c6f7c;font:inherit;font-weight:700;text-decoration:underline;text-underline-offset:2px;cursor:pointer}';
		$css .= '.abh-guest-clear:hover,.abh-guest-clear:focus{color:#a5874c}';
		$css .= '.abh-guest-progress{width:100%;margin:.35rem 0 0}';
		$css .= '.abh-guest-meter{display:flex;gap:8px}';
		$css .= '.abh-guest-slot{width:42px;height:62px;border-radius:6px;border:1px solid rgba(212,160,23,.55);background:linear-gradient(115deg,#163040 28%,#2c5166 48%,#163040 68%);background-size:220% 100%;animation:abh-slot-shimmer 2.6s linear infinite;display:flex;align-items:center;justify-content:center;overflow:hidden;color:#F4C15A;font-weight:800;font-size:.78rem}';
		$css .= '.abh-guest-slot.is-filled{animation:none;background:#142833;box-shadow:inset 0 0 0 1px rgba(244,193,90,.45)}';
		$css .= '.abh-guest-slot img{width:100%;height:100%;object-fit:cover;display:block}';
		$css .= '@keyframes abh-slot-shimmer{to{background-position:-220% 0}}';
		$css .= '.abh-guest-meter-copy{margin:.45rem 0 0;color:#9fb2bd;font-size:.86rem}';
		$css .= '.abh-guest-teaser{display:inline-flex;align-items:center;gap:16px;max-width:100%;padding:12px 14px;border:1px solid rgba(244,193,90,.4);border-radius:16px;background:linear-gradient(180deg,#1a3342 0%,#122733 100%);box-sizing:border-box}';
		$css .= '.abh-guest-teaser-posters{display:flex;flex:0 0 auto;padding-left:6px}';
		$css .= '.abh-guest-teaser-posters img,.abh-guest-teaser-frame{width:46px;height:68px;object-fit:cover;border-radius:5px;filter:blur(1.4px);box-shadow:0 6px 14px rgba(0,0,0,.35);border:1px solid rgba(244,193,90,.7);margin-left:-14px;background:#1c3340}';
		$css .= '.abh-guest-teaser-posters img:first-child,.abh-guest-teaser-frame:first-child{margin-left:0}';
		$css .= '.abh-guest-teaser-copy{margin:0;color:#eef4f8;font-size:.95rem;font-weight:700;line-height:1.3}';
		$css .= 'button.abh-submit.abh-guest-unlock{display:inline-flex!important;align-items:center;justify-content:center;align-self:center;flex:0 0 auto;margin:0!important;padding:9px 18px!important;line-height:1!important;text-transform:none;letter-spacing:0;box-shadow:none}';
		$css .= '.abh-more-like-locked{margin:.9rem 0 0}';
		$css .= '.abh-more-like-locked-label{margin:0 0 .5rem;color:#9fb2bd;font-size:.82rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase}';
		$css .= '.abh-more-like-lock{position:relative;display:flex;gap:10px;margin:0;padding:0;border:0;background:transparent;cursor:pointer}';
		$css .= '.abh-more-like-frost{position:relative;width:78px;aspect-ratio:2/3;border-radius:8px;overflow:hidden;background:#1c3340}';
		$css .= '.abh-more-like-frost img{width:100%;height:100%;object-fit:cover;filter:blur(5px);transform:scale(1.12)}';
		$css .= '.abh-more-like-frost:after{content:"";position:absolute;inset:0;background:rgba(12,28,38,.45);border:1px solid rgba(244,193,90,.45);border-radius:8px}';
		$css .= '.abh-more-like-lock-icon{position:absolute;left:50%;top:50%;width:28px;height:34px;margin:-17px 0 0 -14px;border:2px solid #F4C15A;border-radius:6px;box-shadow:0 0 0 6px rgba(20,40,51,.35)}';
		$css .= '.abh-more-like-lock-icon:before{content:"";position:absolute;left:5px;top:-12px;width:14px;height:12px;border:2px solid #F4C15A;border-bottom:0;border-radius:10px 10px 0 0}';
		$css .= '.abh-more-like{margin:0;padding-top:0;border-top:0}';
		$css .= '.abh-more-like-title{margin:0 0 .55rem;font-size:.92rem;font-weight:700;letter-spacing:0;text-transform:none;color:#6b7c86}';
		$css .= '.abh-more-like-list{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}';
		$css .= '.abh-more-like-list .abh-more-like-card:nth-child(n+5),.abh-more-like-locked{display:none}';
		$css .= '.abh-more-like-card a{display:flex;flex-direction:column;gap:.4rem;color:inherit;text-decoration:none}';
		$css .= '.abh-more-like-card img,.abh-more-like-placeholder{width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:8px;background:#d7e0e6}';
		$css .= '.abh-more-like-name{font-size:.75rem;line-height:1.25;font-weight:600;color:#6b7c86}';
		$css .= '.abh-comment-verify{max-width:26rem;margin:0 0 1rem;padding:.85rem .95rem;border:1px solid #d5dee3;border-radius:10px;background:#f7f9fa}';
		$css .= '.abh-comment-verify-copy{margin:0 0 .7rem;color:#304657;font-weight:600;font-size:.95rem}';
		$css .= '.abh-comment-verify-form{margin:0}';
		$css .= 'html[data-abh-theme="dark"] .abh-comment-verify{background:transparent!important;border-color:transparent!important}';
		$css .= 'html[data-abh-theme="dark"] .abh-comment-verify-copy,html[data-abh-theme="dark"] body.single-movie #comments #respond .abh-comment-verify-copy,html[data-abh-theme="dark"] body.single-movie .site-content .entry-content .abh-comment-verify-copy{color:#eef4f8!important}';
		$css .= 'body.abh-is-fbia .abh-google-login,body.abh-is-fbia .abh-login-social,body.abh-is-fbia .abh-comment-login-social,body.abh-is-fbia .abh-login-divider{display:none!important}';
		wp_register_style( 'abh-fb-visit', false, array(), '2.4' );
		wp_enqueue_style( 'abh-fb-visit' );
		wp_add_inline_style( 'abh-fb-visit', $css );
	}
);

add_action(
	'wp_body_open',
	function () {
		if ( is_admin() || is_user_logged_in() || ! abh_is_facebook_in_app() ) {
			return;
		}
		echo '<div class="abh-fbia-banner" role="status">';
		echo '<p>Google sign-in often fails inside Facebook. Open this page in Safari or Chrome, or use email.</p>';
		echo '<div class="abh-fbia-banner-actions">';
		echo '<button type="button" class="abh-fbia-open">Open in browser</button>';
		echo '<button type="button" class="abh-fbia-copy">Copy link</button>';
		echo '</div></div>';
	}
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() ) {
			return;
		}
		$ajax   = admin_url( 'admin-ajax.php' );
		$nonce  = is_user_logged_in() ? wp_create_nonce( 'abh_library' ) : '';
		$reload = ( is_user_logged_in() && isset( $_GET['abh_joined'] ) ) ? '0' : '1';
		?>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var KEY = "abh_guest_library";
  var RELOAD = <?php echo wp_json_encode( $reload ); ?>;
  function loadGuest() {
    try {
      var raw = localStorage.getItem(KEY);
      return raw ? JSON.parse(raw) : {};
    } catch (err) {
      return {};
    }
  }
  function saveGuest(data) {
    try {
      localStorage.setItem(KEY, JSON.stringify(data));
    } catch (err) {}
  }
  var box = document.querySelector(".abh-guest-log");
  if (box) {
    var tmdb = box.getAttribute("data-tmdb") || "";
    var data = loadGuest();
    var row = tmdb && data[tmdb] ? data[tmdb] : { watched: false, rating: 0 };
    var watchedBtn = box.querySelector(".abh-guest-watched");
    var keep = box.querySelector(".abh-guest-keep");
    var keepCopy = box.querySelector(".abh-guest-keep-copy");
    var keepOther = box.querySelector(".abh-guest-keep-other");
    var clearBtn = box.querySelector(".abh-guest-clear");
    var progress = box.querySelector(".abh-guest-progress");
    var GOAL = 3;
    function guestFilms() {
      var all = loadGuest();
      return Object.keys(all).filter(function (id) {
        var item = all[id];
        return item && (item.watched || (item.rating | 0) >= 1);
      }).map(function (id) { return all[id]; });
    }
    function pagePoster() {
      var hero = document.querySelector(".poster-hero img:not(.poster-hero-blur)");
      return hero ? (hero.getAttribute("src") || "") : "";
    }
    function paintProgress() {
      if (!progress) return;
      var films = guestFilms();
      var n = films.length;
      if (n >= GOAL) {
        var thumbs = "";
        document.querySelectorAll(".abh-more-like-list img").forEach(function (img, i) {
          if (i < 3 && img.getAttribute("src")) thumbs += '<img src="' + img.getAttribute("src").replace(/"/g, "") + '" alt="" />';
        });
        if (!thumbs) {
          films.slice(0, 3).forEach(function (item) {
            if (item.poster) thumbs += '<img src="' + String(item.poster).replace(/"/g, "") + '" alt="" />';
          });
        }
        if (!thumbs) thumbs = '<span class="abh-guest-teaser-frame"></span><span class="abh-guest-teaser-frame"></span><span class="abh-guest-teaser-frame"></span>';
        progress.innerHTML = '<div class="abh-guest-teaser"><div class="abh-guest-teaser-posters">' + thumbs + '</div><p class="abh-guest-teaser-copy">3 films picked for your taste</p><button type="button" class="abh-submit button abh-gold-hover abh-guest-unlock abh-login-gate" data-login-title="Your recommendations" data-login-copy="Create a free account to see recommendations based on the films you rated.">Unlock</button></div>';
        return;
      }
      var meter = progress.querySelector(".abh-guest-meter");
      var copy = progress.querySelector(".abh-guest-meter-copy");
      if (!meter || !copy) {
        progress.innerHTML = '<div class="abh-guest-meter"><span class="abh-guest-slot"></span><span class="abh-guest-slot"></span><span class="abh-guest-slot"></span></div><p class="abh-guest-meter-copy"></p>';
        meter = progress.querySelector(".abh-guest-meter");
        copy = progress.querySelector(".abh-guest-meter-copy");
      }
      var slots = meter.querySelectorAll(".abh-guest-slot");
      for (var i = 0; i < slots.length; i++) {
        var film = films[i];
        slots[i].classList.toggle("is-filled", !!film);
        slots[i].textContent = "";
        if (!film) continue;
        if (film.poster) {
          var pic = document.createElement("img");
          pic.src = film.poster;
          pic.alt = "";
          slots[i].appendChild(pic);
        } else if ((film.rating | 0) >= 1) {
          slots[i].textContent = String(film.rating | 0);
        } else {
          slots[i].textContent = "✓";
        }
      }
      var left = GOAL - n;
      var noun = left === 1 ? "film" : "films";
      var more = n > 0 ? " more" : "";
      copy.textContent = "Rate " + left + more + " " + noun + " and your recommendations are ready.";
      progress.setAttribute("aria-label", n + " of " + GOAL + " films logged");
    }
    function paint() {
      if (watchedBtn) watchedBtn.setAttribute("aria-pressed", row.watched ? "true" : "false");
      box.querySelectorAll(".abh-guest-star").forEach(function (btn) {
        var n = parseInt(btn.getAttribute("data-rating"), 10);
        btn.classList.toggle("is-on", n <= (row.rating || 0));
        btn.setAttribute("aria-checked", n === (row.rating || 0) ? "true" : "false");
      });
      var rateLabel = box.querySelector(".abh-rate-label");
      if (rateLabel) rateLabel.textContent = row.rating ? "Your rating" : "Rate this film";
      var saved = !!(row.watched || row.rating);
      var hasPicks = guestFilms().length > 0;
      // The remove control rides with the device note, so the note stays up
      // whenever the device holds a pick, even on a film not rated yet.
      if (keep) keep.hidden = !hasPicks;
      if (keepCopy) keepCopy.hidden = !saved;
      if (keepOther) keepOther.hidden = saved;
      if (clearBtn) clearBtn.hidden = !hasPicks;
      paintProgress();
    }
    function persist() {
      if (!tmdb) return;
      var all = loadGuest();
      if (row.watched || row.rating) all[tmdb] = { watched: !!row.watched, rating: row.rating || 0, poster: pagePoster() };
      else delete all[tmdb];
      saveGuest(all);
      paint();
    }
    paint();
    if (watchedBtn) {
      watchedBtn.addEventListener("click", function () {
        row.watched = !row.watched;
        persist();
      });
    }
    box.addEventListener("click", function (e) {
      var clear = e.target.closest(".abh-guest-clear");
      if (clear) {
        if (!window.confirm("Remove the picks saved on this device? Ratings saved here will be cleared.")) return;
        saveGuest({});
        row.watched = false;
        row.rating = 0;
        paint();
        return;
      }
      var star = e.target.closest(".abh-guest-star");
      if (!star) return;
      var next = parseInt(star.getAttribute("data-rating"), 10) || 0;
      row.rating = next === row.rating ? 0 : next;
      if (row.rating) row.watched = true;
      persist();
    });
  }
  <?php if ( is_user_logged_in() ) : ?>
  (function importGuest() {
    var ajax = <?php echo wp_json_encode( $ajax ); ?>;
    var nonce = <?php echo wp_json_encode( $nonce ); ?>;
    var data = loadGuest();
    var items = Object.keys(data).map(function (tmdb) {
      return { tmdb_id: tmdb, watched: !!data[tmdb].watched, rating: data[tmdb].rating || 0 };
    }).filter(function (item) { return item.tmdb_id && (item.watched || item.rating); });
    if (!items.length) return;
    var body = new URLSearchParams();
    body.set("action", "abh_import_guest_library");
    body.set("nonce", nonce);
    body.set("items", JSON.stringify(items));
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (payload) {
      if (!payload || !payload.success || !payload.data) return;
      var failed = parseInt(payload.data.failed, 10) || 0;
      if (failed) return;
      try { localStorage.removeItem(KEY); } catch (err) {}
      var imported = parseInt(payload.data.imported, 10) || 0;
      if (imported > 0 && !sessionStorage.getItem("abh_guest_imported")) {
        sessionStorage.setItem("abh_guest_imported", "1");
        if (RELOAD === "1") window.location.reload();
      }
    }).catch(function () {});
  })();
  <?php endif; ?>
  var banner = document.querySelector(".abh-fbia-banner");
  if (banner) {
    var openBtn = banner.querySelector(".abh-fbia-open");
    var copyBtn = banner.querySelector(".abh-fbia-copy");
    if (openBtn) {
      openBtn.addEventListener("click", function () {
        var url = window.location.href;
        var ua = navigator.userAgent || "";
        if (/Android/i.test(ua)) {
          var path = window.location.host + window.location.pathname + window.location.search + window.location.hash;
          window.location.href = "intent://" + path + "#Intent;scheme=" + window.location.protocol.replace(":", "") + ";package=com.android.chrome;S.browser_fallback_url=" + encodeURIComponent(url) + ";end";
          return;
        }
        window.location.href = "x-safari-" + url;
      });
    }
    if (copyBtn) {
      copyBtn.addEventListener("click", function () {
        var url = window.location.href;
        var done = function () { copyBtn.textContent = "Copied"; };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(done).catch(function () {
            window.prompt("Copy this link", url);
          });
        } else {
          window.prompt("Copy this link", url);
        }
      });
    }
  }
});
</script>
		<?php
	},
	20
);
