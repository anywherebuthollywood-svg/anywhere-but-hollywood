<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taste — what a member's own history says they will like next.
 *
 * The ranking is built only from what the member did on this site, strongest
 * signal first: a film they loved, a viewing logged for a film, a film added to the
 * library, a public comment on the film, and a private note kept against it.
 *
 * Relatedness between two films is not computed here. It is the fingerprint
 * score "More Like This" already uses (fb-visit.php), so a taste row and a film
 * page row agree about what counts as similar — a shared director, a shared
 * country, a shared collection, a genre that is rare in the catalog.
 *
 * The pool is the catalog, not the list of written-up films: a published film
 * page is worth opening whether or not an editor has written it up yet, so a
 * disc-only film can be recommended (see abh_taste_candidates()). Mainstream
 * Hollywood studio pictures are kept out: a pick has to be International,
 * Independent, or Cult (see abh_taste_fits_site()).
 *
 * The private note is deliberately the quiet signal. It can add weight to the
 * film it is attached to, and a genre or country the member names in writing
 * can be raised a little, but no note text, excerpt, word or length ever leaves
 * this file: abh_taste_item_payload() is a field whitelist, the cache stores
 * that payload and nothing else, and both the REST route and the markup refuse
 * to answer for anyone but the member asking.
 */

define( 'ABH_TASTE_CACHE_TTL', 12 * HOUR_IN_SECONDS );
// Bumped whenever the payload gains or loses a field, so a row cached before the
// change is never served in the old shape.
define( 'ABH_TASTE_CACHE_VERSION', 22 );
// The pool is the whole catalog, so this ceiling is a guard against a runaway
// query rather than a sampling strategy: it truncates nothing at 473 films.
define( 'ABH_TASTE_MAX_POOL', 1200 );
define( 'ABH_TASTE_MAX_SEEDS', 6 );
define( 'ABH_TASTE_MAX_AVOID', 3 );
define( 'ABH_TASTE_MAX_TOPIC_FILMS', 40 );
define( 'ABH_TASTE_LIMIT_DEFAULT', 12 );

/**
 * The weights, in one place, so the knobs are readable rather than buried.
 *
 * Loving a film is the only explicit statement of taste. Everything else is behaviour: a saved film is a
 * stated intention and is worth more than an unwatched film someone logged,
 * which may just be unfinished business. A note and a comment both say "this
 * film mattered to me", so they add to a positive weight and never turn one
 * negative — writing about a film you hated does not make you like it.
 */
function abh_taste_weights() {
	return array(
		'loved'       => 1.50,
		'watchlist'   => 0.50,
		'watched'     => 0.30,
		'comment'     => 0.25,
		'comment_max' => 0.50,
		'rewatch'     => 0.12,
		'rewatch_max' => 0.36,
		'note'        => 0.60,
		'note_bytes'  => 400,
		'topic'         => 0.60,
		'genre_topic'   => 1.20,
		'genre_overlap' => 4.0,
		'genre_miss'    => 0.50,
		'topic_max'     => 4.0,
		'text_weight'   => 1.50,
		'dislike'       => 0.55,
	);
}

/**
 * The member's own rows, including the private notes. Only abh_taste_profile()
 * and the topic reader touch the notes column; nothing downstream sees a row.
 */
function abh_taste_library_rows( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_table_ready' ) || ! abh_library_table_ready() ) {
		return array();
	}
	$table = abh_library_table();
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT id, tmdb_id, movie_post_id, rating, loved, notes, watched FROM {$table} WHERE user_id = %d",
			$user_id
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Viewings per library row, so a film seen three times outweighs one seen once.
 *
 * @return array library row id => number of viewings.
 */
function abh_taste_viewing_counts( $rows ) {
	global $wpdb;
	$ids = array();
	foreach ( (array) $rows as $row ) {
		$ids[] = (int) $row['id'];
	}
	$ids = array_values( array_filter( $ids ) );
	if ( ! $ids || ! function_exists( 'abh_library_viewings_table_ready' ) || ! abh_library_viewings_table_ready() ) {
		return array();
	}
	$table  = abh_library_viewings_table();
	$in     = implode( ',', array_map( 'intval', $ids ) );
	$found  = $wpdb->get_results( "SELECT library_id, COUNT(*) AS n FROM {$table} WHERE library_id IN ({$in}) GROUP BY library_id", ARRAY_A );
	$counts = array();
	foreach ( (array) $found as $row ) {
		$counts[ (int) $row['library_id'] ] = (int) $row['n'];
	}
	return $counts;
}

/**
 * The member's approved public comments on published films.
 *
 * Read for two things: how many comments a film drew from this member (a
 * signal), and the prose itself, which only ever feeds the topic vocabulary —
 * a comment naming "giallo" or "Japan" is the member telling us what they
 * notice. The comment text is public already; the note text below is not.
 */
function abh_taste_comment_rows( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT c.comment_post_ID AS post_id, c.comment_content AS content
			FROM {$wpdb->comments} c
			INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
			WHERE c.user_id = %d AND c.comment_approved = '1'
				AND p.post_type = 'movie' AND p.post_status = 'publish'",
			$user_id
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Lowercase, strip punctuation, collapse whitespace — the form both the written
 * text and the catalog's own terms are compared in.
 */
function abh_taste_squash( $value ) {
	$value = strtolower( wp_strip_all_tags( (string) $value ) );
	$value = preg_replace( '/[^a-z0-9]+/', ' ', $value );
	return trim( preg_replace( '/\s+/', ' ', (string) $value ) );
}

/**
 * Does this text name this term, as whole words?
 *
 * Whole words, so "noir" does not fire on "noirish" by accident and "war" does
 * not fire on "award". Multi-word terms ("science fiction", "hong kong") are
 * squashed the same way and matched as a run of words.
 */
function abh_taste_text_mentions( $squashed_text, $term ) {
	$term = abh_taste_squash( $term );
	if ( $term === '' || $squashed_text === '' ) {
		return false;
	}
	return strpos( ' ' . $squashed_text . ' ', ' ' . $term . ' ' ) !== false;
}

/**
 * Genre and country affinity, from the films the member liked and from the
 * words they wrote about them.
 *
 * The vocabulary is the catalog's own: the genres and countries on the films
 * this member rated or watched. A note that says "a rainy Sunday giallo" only
 * contributes if "giallo" is a term some film they liked already carries — so
 * this reads their writing without inventing a dictionary of taste, and a word
 * the catalog has never heard of is ignored rather than misread.
 *
 * @param array $positives post id => positive weight, strongest first.
 * @param array $texts     squashed prose from positive films (notes and comments).
 * @return array "genre:horror" / "country:jp" => strength.
 */
function abh_taste_topics( $positives, $texts ) {
	$weights = abh_taste_weights();
	$topics  = array();
	$vocab   = array();
	$films   = array_slice( array_keys( (array) $positives ), 0, ABH_TASTE_MAX_TOPIC_FILMS );

	foreach ( $films as $post_id ) {
		$post_id = (int) $post_id;
		$weight  = (float) $positives[ $post_id ];
		$fp      = function_exists( 'abh_movie_related_fingerprint' ) ? abh_movie_related_fingerprint( $post_id ) : array();

		foreach ( array_keys( abh_movie_related_fp_set( $fp, 'genres' ) ) as $genre ) {
			$term = abh_taste_squash( $genre );
			if ( $term === '' ) {
				continue;
			}
			$key            = 'genre:' . $term;
			$topics[ $key ] = isset( $topics[ $key ] ) ? $topics[ $key ] + $weight : $weight;
			$vocab[ $term ] = $key;
		}

		$names = array_filter( array_map( 'trim', preg_split( '/\s*,\s*/', (string) get_post_meta( $post_id, 'cf_production_countries', true ) ) ) );
		if ( $names ) {
			foreach ( $names as $name ) {
				$code           = function_exists( 'abh_disc_match_country' ) ? (string) abh_disc_match_country( $name ) : '';
				$key            = 'country:' . ( $code !== '' ? strtolower( $code ) : abh_taste_squash( $name ) );
				$topics[ $key ] = isset( $topics[ $key ] ) ? $topics[ $key ] + $weight : $weight;
				$term           = abh_taste_squash( $name );
				if ( $term !== '' ) {
					$vocab[ $term ] = $key;
				}
			}
		} else {
			// Origin-only films carry a country code and no readable name; the
			// code still ranks, it just has nothing a sentence can name.
			foreach ( array_keys( abh_movie_related_fp_set( $fp, 'countries' ) ) as $code ) {
				$key            = 'country:' . strtolower( $code );
				$topics[ $key ] = isset( $topics[ $key ] ) ? $topics[ $key ] + $weight : $weight;
			}
		}
	}

	// A term the member names in their own writing is worth more than a term
	// they merely happened to watch: writing is the one place taste is stated
	// in words rather than clicks.
	foreach ( (array) $texts as $squashed ) {
		foreach ( $vocab as $term => $key ) {
			if ( ! abh_taste_text_mentions( $squashed, $term ) ) {
				continue;
			}
			$topics[ $key ] = ( isset( $topics[ $key ] ) ? $topics[ $key ] : 0 ) + (float) $weights['text_weight'];
		}
	}

	arsort( $topics );
	return $topics;
}

/**
 * Everything the ranking needs, in one pass over the member's own history.
 *
 * Internal only. The returned films carry note *lengths* (never text) so the
 * weight calculation can be read back, and that array must not be handed to a
 * client: abh_taste_recommend() is the boundary, and it returns payloads built
 * by abh_taste_item_payload().
 *
 * @return array films, positives, negatives, topics, counts, signature.
 */
function abh_taste_profile( $user_id ) {
	$user_id  = (int) $user_id;
	$weights  = abh_taste_weights();
	$rows     = abh_taste_library_rows( $user_id );
	$comments = abh_taste_comment_rows( $user_id );
	$viewings = abh_taste_viewing_counts( $rows );

	$films          = array();
	$comment_counts = array();
	$comment_text   = array();
	$note_text      = array();

	foreach ( $comments as $comment ) {
		$post_id = (int) $comment['post_id'];
		if ( $post_id < 1 ) {
			continue;
		}
		$comment_counts[ $post_id ] = isset( $comment_counts[ $post_id ] ) ? $comment_counts[ $post_id ] + 1 : 1;
		$text                       = abh_taste_squash( $comment['content'] );
		if ( $text !== '' ) {
			$comment_text[ $post_id ][] = $text;
		}
	}

	foreach ( $rows as $row ) {
		$post_id = (int) $row['movie_post_id'];
		if ( $post_id < 1 && function_exists( 'abh_library_resolve_movie_post_id' ) ) {
			$post_id = (int) abh_library_resolve_movie_post_id( $row['tmdb_id'] );
		}
		if ( $post_id < 1 ) {
			continue;
		}
		$rating = (int) $row['rating'];
		$loved  = ! empty( $row['loved'] ) || $rating >= 4;
		if ( $loved ) {
			$weight = (float) $weights['loved'];
			$source = 'loved';
		} elseif ( ! empty( $row['watched'] ) ) {
			$weight = (float) $weights['watched'];
			$source = 'watched';
		} else {
			$weight = (float) $weights['watchlist'];
			$source = 'watchlist';
		}
		$seen     = isset( $viewings[ (int) $row['id'] ] ) ? (int) $viewings[ (int) $row['id'] ] : 0;
		$notes    = trim( (string) $row['notes'] );
		$note_len = $notes === '' ? 0 : strlen( $notes );
		$said     = isset( $comment_counts[ $post_id ] ) ? (int) $comment_counts[ $post_id ] : 0;

		if ( $note_len > 0 ) {
			$squashed = abh_taste_squash( $notes );
			if ( $squashed !== '' ) {
				$note_text[ $post_id ][] = $squashed;
			}
		}

		if ( $weight > 0 ) {
			if ( $seen > 1 ) {
				$weight += min( (float) $weights['rewatch_max'], (float) $weights['rewatch'] * ( $seen - 1 ) );
			}
			if ( $said > 0 ) {
				$weight += min( (float) $weights['comment_max'], (float) $weights['comment'] * $said );
			}
			if ( $note_len > 0 ) {
				// The note is read for its weight only. Its words are read
				// separately, for topics, with the other prose below.
				$weight += min( (float) $weights['note'], $note_len / (float) $weights['note_bytes'] );
			}
		}

		if ( isset( $films[ $post_id ] ) ) {
			if ( $weight > $films[ $post_id ]['weight'] ) {
				$films[ $post_id ]['weight'] = round( $weight, 3 );
				$films[ $post_id ]['rating'] = $rating;
				$films[ $post_id ]['loved']  = $loved;
				$films[ $post_id ]['source'] = $source;
			}
			continue;
		}
		$films[ $post_id ] = array(
			'weight'   => round( $weight, 3 ),
			'rating'   => $rating,
			'loved'    => $loved,
			'source'   => $source,
			'watched'  => ! empty( $row['watched'] ),
			'comments' => $said,
			'notes'    => $note_len,
		);
	}

	$positives = array();
	$negatives = array();
	$counts    = array( 'films' => count( $films ), 'ratings' => 0, 'watchlist' => 0, 'watched' => 0, 'comments' => 0, 'notes' => 0 );
	foreach ( $films as $post_id => $facts ) {
		if ( ! empty( $facts['loved'] ) ) {
			$counts['ratings']++;
		}
		if ( $facts['watched'] ) {
			$counts['watched']++;
		} else {
			$counts['watchlist']++;
		}
		if ( $facts['comments'] > 0 ) {
			$counts['comments']++;
		}
		if ( $facts['notes'] > 0 ) {
			$counts['notes']++;
		}
		if ( $facts['weight'] > 0 ) {
			$positives[ $post_id ] = (float) $facts['weight'];
		} elseif ( $facts['weight'] < 0 ) {
			$negatives[ $post_id ] = abs( (float) $facts['weight'] );
		}
	}
	arsort( $positives );
	arsort( $negatives );

	if ( $films ) {
		// One meta query for every film about to be fingerprinted, rather than
		// one per film per signal.
		update_meta_cache( 'post', array_keys( $films ) );
	}

	// Prose only counts for films the member liked. A note saying "I hated
	// every minute" is attached to a low weight and cannot raise a genre.
	$texts = array();
	foreach ( array_keys( $positives ) as $post_id ) {
		if ( ! empty( $note_text[ $post_id ] ) ) {
			$texts = array_merge( $texts, $note_text[ $post_id ] );
		}
		if ( ! empty( $comment_text[ $post_id ] ) ) {
			$texts = array_merge( $texts, $comment_text[ $post_id ] );
		}
	}

	return array(
		'films'     => $films,
		'positives' => $positives,
		'negatives' => $negatives,
		'topics'    => $positives ? abh_taste_topics( $positives, $texts ) : array(),
		'counts'    => $counts,
		'signature' => md5( abh_taste_signature( $rows, $comments, $viewings ) ),
	);
}

define( 'ABH_TASTE_HIDDEN_META', 'abh_taste_hidden' );
define( 'ABH_TASTE_HIDDEN_CAP', 200 );

function abh_taste_hidden_ids( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_TASTE_HIDDEN_META, true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$ids = array();
	foreach ( $raw as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	return array_values( $ids );
}

function abh_taste_library_owned( $user_id ) {
	$posts = array();
	$tmdbs = array();
	foreach ( abh_taste_library_rows( $user_id ) as $row ) {
		$post = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
			$tmdb = abh_normalize_tmdb_id( $tmdb );
		} else {
			$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
		}
		if ( $post < 1 && $tmdb !== '' && function_exists( 'abh_library_resolve_movie_post_id' ) ) {
			$post = (int) abh_library_resolve_movie_post_id( $tmdb );
		}
		if ( $post > 0 ) {
			$posts[ $post ] = $post;
		}
		if ( $tmdb !== '' ) {
			$tmdbs[ $tmdb ] = $tmdb;
		}
	}
	return array(
		'posts' => $posts,
		'tmdbs' => $tmdbs,
	);
}

function abh_taste_film_key( $item ) {
	$title = '';
	$year  = '';
	if ( is_array( $item ) ) {
		$title = isset( $item['title'] ) ? (string) $item['title'] : '';
		$year  = isset( $item['year'] ) ? (string) $item['year'] : '';
	}
	$title = strtolower( preg_replace( '/[^a-z0-9]+/i', '', $title ) );
	$year  = preg_replace( '/[^0-9]/', '', $year );
	if ( $title === '' ) {
		return '';
	}
	return $title . '|' . $year;
}

function abh_taste_unique_items( $items ) {
	$out   = array();
	$ids   = array();
	$tmdbs = array();
	$films = array();
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id < 1 || isset( $ids[ $id ] ) ) {
			continue;
		}
		$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		if ( $tmdb === '' ) {
			$tmdb = abh_taste_movie_tmdb( $id );
		}
		if ( $tmdb !== '' && isset( $tmdbs[ $tmdb ] ) ) {
			continue;
		}
		$film = abh_taste_film_key( $item );
		if ( $film !== '' && isset( $films[ $film ] ) ) {
			continue;
		}
		$ids[ $id ] = true;
		if ( $tmdb !== '' ) {
			$tmdbs[ $tmdb ] = true;
			$item['tmdb']   = $tmdb;
		}
		if ( $film !== '' ) {
			$films[ $film ] = true;
		}
		$out[] = $item;
	}
	return $out;
}

function abh_taste_item_is_owned( $item, $owned ) {
	$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : (int) $item;
	if ( $id > 0 && isset( $owned['posts'][ $id ] ) ) {
		return true;
	}
	$tmdb = '';
	if ( is_array( $item ) && isset( $item['tmdb'] ) ) {
		$tmdb = (string) $item['tmdb'];
	} elseif ( $id > 0 ) {
		$tmdb = (string) get_post_field( 'post_name', $id );
		$meta = (string) get_post_meta( $id, 'cf_tmdb_id', true );
		if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
			$meta = abh_normalize_tmdb_id( $meta );
			$tmdb = abh_normalize_tmdb_id( $tmdb );
		}
		if ( $meta !== '' ) {
			$tmdb = $meta;
		}
	}
	return $tmdb !== '' && isset( $owned['tmdbs'][ $tmdb ] );
}

function abh_taste_hide( $user_id, $movie_id ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	if ( $user_id < 1 || $movie_id < 1 ) {
		return array();
	}
	$ids   = abh_taste_hidden_ids( $user_id );
	$ids[] = $movie_id;
	$ids   = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	if ( count( $ids ) > ABH_TASTE_HIDDEN_CAP ) {
		$ids = array_slice( $ids, -1 * ABH_TASTE_HIDDEN_CAP );
	}
	update_user_meta( $user_id, ABH_TASTE_HIDDEN_META, $ids );
	return $ids;
}

/**
 * A hash of everything the ranking reads. The cached row is reused only while
 * this matches, so a rating, a rewatch, or a newly published film is never
 * behind a stale list — no save hook has to remember to clear anything.
 *
 * @param array $viewings library row id => number of logged viewings.
 */
function abh_taste_signature( $rows, $comments, $viewings = array() ) {
	$parts = array();
	foreach ( (array) $rows as $row ) {
		$row_id  = (int) $row['id'];
		$parts[] = implode(
			':',
			array(
				$row_id,
				(string) $row['tmdb_id'],
				(int) $row['movie_post_id'],
				! empty( $row['loved'] ) ? 1 : 0,
				(int) $row['watched'],
				isset( $viewings[ $row_id ] ) ? (int) $viewings[ $row_id ] : 0,
				md5( (string) $row['notes'] ),
			)
		);
	}
	sort( $parts );
	$commented = array();
	foreach ( (array) $comments as $comment ) {
		$commented[] = (int) $comment['post_id'] . ':' . md5( (string) $comment['content'] );
	}
	sort( $commented );
	return md5( implode( '|', $parts ) . '#' . implode( '|', $commented ) . '#' . abh_taste_catalog_stamp() );
}

/**
 * Published-catalog stamp. A new film, or an edit that touches the post row,
 * changes it, so the cached recommendations pick the film up on the next read.
 */
function abh_taste_catalog_stamp() {
	global $wpdb;
	$row = $wpdb->get_row(
		"SELECT COUNT(*) AS n, MAX(post_modified_gmt) AS modified FROM {$wpdb->posts} WHERE post_type = 'movie' AND post_status = 'publish'",
		ARRAY_A
	);
	$n        = is_array( $row ) ? (int) $row['n'] : 0;
	$modified = is_array( $row ) && isset( $row['modified'] ) ? (string) $row['modified'] : '';
	return $n . '@' . $modified;
}

/**
 * Films that could be recommended: the catalog, not only the films that already
 * carry a writeup.
 *
 * A published movie post is a page — the pressings, the search entry, the film
 * a member opens from a row — and it stays readable while its writeup is still a
 * draft or held for a date. editorial.php already has a word for that state,
 * abh_movie_is_catalog(), so a film without a writeup is a recommendation the
 * same way it is a search result: the page exists and opens.
 *
 * The one gate left is that the page has a face: a poster the card can show, or
 * a writeup to read. A stub with neither is a card with no picture opening onto
 * nothing. The pool is the whole catalog rather than the newest few hundred
 * "More Like This" samples, since taste has no single source film to start from.
 *
 * What a recommendation promises is the page, not the prose: the url is the bare
 * permalink and the payload's writeup flag is false when the writeup is a draft
 * or held, so a film whose writeup waits is recommended as its catalog version.
 *
 * @param array $films post id => facts, the member's own library.
 * @return int[]
 */
/**
 * Whether this film belongs in Picked for you: International, Independent, or Cult.
 *
 * Hollywood studio productions stay out even when a Cult checkbox or a UK
 * co-production would otherwise let them in. Staff categories still win for
 * everything else. If none are set, country, language, studio, and genre are
 * read from the film page so a catalog title without a checkbox can qualify.
 */
function abh_taste_has_major_studio( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! function_exists( 'abh_tmdb_company_is_major' ) ) {
		return false;
	}
	$studios = (string) get_post_meta( $id, 'cf_production_companies', true );
	foreach ( preg_split( '/\s*,\s*/', $studios ) as $name ) {
		$name = trim( (string) $name );
		if ( $name !== '' && abh_tmdb_company_is_major( $name ) ) {
			return true;
		}
	}
	return false;
}

function abh_taste_is_hollywood_studio( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! abh_taste_has_major_studio( $id ) ) {
		return false;
	}
	$lang = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	if ( $lang !== '' && $lang !== 'en' ) {
		return false;
	}
	return true;
}

function abh_taste_fits_site( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	if ( abh_taste_is_hollywood_studio( $id ) ) {
		return false;
	}
	$slugs = function_exists( 'abh_movie_core_category_slugs_for' ) ? abh_movie_core_category_slugs_for( $id ) : array();
	if ( array_intersect( $slugs, array( 'international', 'cult', 'independent' ) ) ) {
		return true;
	}
	$countries = function_exists( 'abh_movie_related_country_set' ) ? abh_movie_related_country_set( $id ) : array();
	$foreign   = function_exists( 'abh_movie_related_country_match_set' ) ? abh_movie_related_country_match_set( $countries ) : array();
	if ( $foreign ) {
		return true;
	}
	$lang = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	if ( $lang !== '' && $lang !== 'en' ) {
		return true;
	}
	$blob = strtolower(
		(string) get_post_meta( $id, 'cf_genres', true ) . ' ' . (string) get_post_meta( $id, 'cf_keywords', true )
	);
	foreach ( array( 'cult', 'exploitation', 'grindhouse', 'giallo', 'midnight movie', 'b movie', 'b-movie' ) as $needle ) {
		if ( strpos( $blob, $needle ) !== false ) {
			return true;
		}
	}
	// An Independent checkbox is not enough for a US English film: auto-assign
	// treats any non-major company as indie, which lets studio pictures like
	// Dances With Wolves in on a production-company name that is not Disney.
	foreach ( array( 'independent film', 'indie film', 'independent' ) as $needle ) {
		if ( strpos( $blob, $needle ) !== false ) {
			return true;
		}
	}
	return false;
}

function abh_taste_candidates( $films ) {
	$user_id = get_current_user_id();
	$owned   = abh_taste_library_owned( $user_id );
	$exclude = array_values( array_unique( array_merge(
		array_map( 'intval', array_keys( (array) $films ) ),
		array_map( 'intval', $owned['posts'] ),
		abh_taste_hidden_ids( $user_id )
	) ) );
	$query   = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => ABH_TASTE_MAX_POOL,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => true,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'post__not_in'           => $exclude,
		)
	);
	$skip = array_fill_keys( $exclude, true );
	$ids  = array();
	foreach ( $query->posts as $id ) {
		$id = (int) $id;
		if ( $id > 0 && ! isset( $skip[ $id ] ) ) {
			$ids[] = $id;
		}
	}
	if ( ! $ids ) {
		return array();
	}
	// The meta below is read film by film; prime it, and the post rows the
	// writeup test reads, in two queries rather than two per film.
	_prime_post_caches( $ids, false, true );
	$candidates = array();
	$tmdb_seen  = array();
	foreach ( $ids as $id ) {
		if ( ! abh_taste_page_has_face( $id ) || ! abh_taste_fits_site( $id ) ) {
			continue;
		}
		if ( abh_taste_item_is_owned( $id, $owned ) ) {
			continue;
		}
		$tmdb = abh_taste_movie_tmdb( $id );
		if ( $tmdb !== '' && isset( $tmdb_seen[ $tmdb ] ) ) {
			continue;
		}
		if ( $tmdb !== '' ) {
			$tmdb_seen[ $tmdb ] = true;
		}
		$candidates[] = $id;
	}
	return $candidates;
}

/**
 * Is there something to see when the card is clicked?
 *
 * A poster, or a writeup to read. The poster is read from the same meta
 * abh_taste_item_payload() resolves, so the gate and the tile agree about
 * whether a film has a picture.
 */
function abh_taste_page_has_face( $id ) {
	$id = (int) $id;
	if ( abh_taste_has_writeup( $id ) ) {
		return true;
	}
	if ( trim( (string) get_post_meta( $id, 'cf_poster_path', true ) ) !== '' ) {
		return true;
	}
	return trim( (string) get_post_meta( $id, 'cf_poster_url', true ) ) !== '';
}

/**
 * Does this film carry a writeup a reader can open right now?
 *
 * No longer the pool's gate — a catalog film is a fine recommendation — but it
 * splits a tie in the ranking, and it is what tells the app whether it is
 * linking to a writeup or to a film page.
 */
function abh_taste_has_writeup( $id ) {
	$id = (int) $id;
	if ( get_post_status( $id ) !== 'publish' ) {
		return false;
	}
	if ( ! function_exists( 'abh_movie_has_writeup' ) || ! abh_movie_has_writeup( $id ) ) {
		return false;
	}
	if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $id ) ) {
		return false;
	}
	if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $id ) ) {
		return false;
	}
	return true;
}

/**
 * Why this film is here. Only facts the member already knows about themselves:
 * a rating they gave, a viewing they logged, a library entry they added. The
 * private note never becomes a sentence — at most it moves a genre up, and the
 * genre is named, not the note.
 */
function abh_taste_reason_for( $facts, $title ) {
	$title = trim( (string) $title );
	if ( $title === '' ) {
		$title = 'that film';
	}
	if ( ! empty( $facts['loved'] ) ) {
		return sprintf( 'Because you loved %s', $title );
	}
	if ( ! empty( $facts['watched'] ) ) {
		return sprintf( 'Because you watched %s', $title );
	}
	return sprintf( 'Because %s is in your library', $title );
}

/**
 * Rank the pool against the member's strongest films.
 *
 * Each candidate is scored against the seeds with the same fingerprint score a
 * film page uses, weighted by how strongly the member liked each seed. Films
 * they rated one or two stars are scored the same way and subtracted — the three
 * strongest dislikes, so one bad night cannot outvote six good ones — and a
 * disliked director pushes his other films down rather than merely failing to
 * push anything up.
 *
 * The pool includes films with no writeup (see abh_taste_candidates()); when two
 * films score exactly the same the one with a writeup to read comes first.
 *
 * @return array ranked items, already in the payload shape.
 */
function abh_taste_rank( $profile, $limit ) {
	$limit = max( 1, (int) $limit );
	if ( empty( $profile['positives'] ) ) {
		return array();
	}
	$weights    = abh_taste_weights();
	$seeds      = array_slice( $profile['positives'], 0, ABH_TASTE_MAX_SEEDS, true );
	$candidates = abh_taste_candidates( $profile['films'] );
	if ( ! $candidates ) {
		return array();
	}

	$fingerprints = array();
	foreach ( $candidates as $id ) {
		$fingerprints[ $id ] = abh_movie_related_fingerprint( $id );
	}
	$df     = abh_movie_related_df( $fingerprints );
	$corpus = count( $fingerprints );

	$seed_fp = array();
	$union   = array( 'genres' => array(), 'people' => array(), 'countries' => array(), 'collection' => array() );
	foreach ( array_keys( $seeds ) as $seed_id ) {
		$seed_fp[ (int) $seed_id ] = abh_movie_related_fingerprint( (int) $seed_id );
		foreach ( array_keys( $union ) as $kind ) {
			$union[ $kind ] += abh_movie_related_fp_set( $seed_fp[ (int) $seed_id ], $kind );
		}
	}
	$avoid = array();
	foreach ( array_keys( array_slice( $profile['negatives'], 0, ABH_TASTE_MAX_AVOID, true ) ) as $neg_id ) {
		$avoid[ (int) $neg_id ] = abh_movie_related_fingerprint( (int) $neg_id );
	}

	$scored = array();
	foreach ( $fingerprints as $id => $fp ) {
		// A film with nothing in common with any seed is not a recommendation,
		// whatever the statistics say; skipping it here keeps the idf pass off
		// the whole catalog.
		$linked = false;
		foreach ( array_keys( $union ) as $kind ) {
			if ( $union[ $kind ] && abh_movie_related_set_count( $union[ $kind ], abh_movie_related_fp_set( $fp, $kind ) ) > 0 ) {
				$linked = true;
				break;
			}
		}
		if ( ! $linked ) {
			continue;
		}

		$score     = 0.0;
		$best      = 0.0;
		$best_seed = 0;
		foreach ( $seed_fp as $seed_id => $seed_print ) {
			$value = abh_movie_related_fingerprint_score( $seed_print, $fp, $df, $corpus );
			if ( $value < 1 ) {
				continue;
			}
			$seed_genres = abh_movie_related_fp_set( $seed_print, 'genres' );
			$cand_genres = abh_movie_related_fp_set( $fp, 'genres' );
			$shared_g    = abh_movie_related_set_count( $seed_genres, $cand_genres );
			if ( $shared_g > 0 ) {
				$value += $shared_g * (float) $weights['genre_overlap'];
			} elseif ( $seed_genres && $cand_genres ) {
				$value *= (float) $weights['genre_miss'];
			}
			$contribution = $value * (float) $seeds[ $seed_id ];
			$score       += $contribution;
			if ( $value > $best ) {
				$best      = $value;
				$best_seed = (int) $seed_id;
			}
		}
		foreach ( $avoid as $neg_id => $neg ) {
			$value = abh_movie_related_fingerprint_score( $neg, $fp, $df, $corpus );
			if ( $value >= 1 ) {
				$score -= $value * (float) $profile['negatives'][ $neg_id ] * (float) $weights['dislike'];
			}
		}

		$bonus = 0.0;
		$topic = '';
		$sets  = array(
			'genre'   => abh_movie_related_fp_set( $fp, 'genres' ),
			'country' => abh_movie_related_fp_set( $fp, 'countries' ),
		);
		foreach ( $sets as $kind => $terms ) {
			foreach ( array_keys( $terms ) as $term ) {
				$key = $kind . ':' . abh_taste_squash( $term );
				if ( ! isset( $profile['topics'][ $key ] ) ) {
					continue;
				}
				$strength = min( (float) $weights['topic_max'], (float) $profile['topics'][ $key ] );
				$scale    = $kind === 'genre' ? (float) $weights['genre_topic'] : (float) $weights['topic'];
				$bonus   += $strength * $scale;
				if ( $kind === 'genre' && $topic === '' ) {
					$topic = (string) $term;
				}
			}
		}
		$score += $bonus;

		if ( $score < 1 || $best_seed < 1 ) {
			continue;
		}
		$scored[] = array(
			'id'      => (int) $id,
			'score'   => $score,
			'seed'    => $best_seed,
			'topic'   => $topic,
			'writeup' => abh_taste_has_writeup( $id ),
		);
	}

	usort(
		$scored,
		function ( $a, $b ) {
			if ( abs( $a['score'] - $b['score'] ) < 0.0001 ) {
				// A dead heat goes to the film with a writeup to read, so the
				// catalog-only films join the row on their own merit rather than
				// displacing the films a member can actually read about.
				if ( $a['writeup'] !== $b['writeup'] ) {
					return $b['writeup'] <=> $a['writeup'];
				}
				return $b['id'] <=> $a['id'];
			}
			return $b['score'] <=> $a['score'];
		}
	);
	if ( ! $scored ) {
		return array();
	}
	$buckets = array();
	foreach ( $scored as $row ) {
		$buckets[ (int) $row['seed'] ][] = $row;
	}
	$mixed = array();
	while ( count( $mixed ) < $limit && $buckets ) {
		$progress = false;
		foreach ( $buckets as $seed_id => $queue ) {
			if ( ! $queue ) {
				unset( $buckets[ $seed_id ] );
				continue;
			}
			$mixed[] = array_shift( $buckets[ $seed_id ] );
			$progress = true;
			if ( count( $mixed ) >= $limit ) {
				break;
			}
		}
		if ( ! $progress ) {
			break;
		}
	}
	$scored = $mixed;
	if ( ! $scored ) {
		return array();
	}

	// One query primes the post rows the payload reads.
	get_posts(
		array(
			'post_type'     => 'movie',
			'post_status'   => 'publish',
			'post__in'      => wp_list_pluck( $scored, 'id' ),
			'numberposts'   => count( $scored ),
			'orderby'       => 'post__in',
			'no_found_rows' => true,
		)
	);

	$items = array();
	foreach ( $scored as $row ) {
		$label = function_exists( 'abh_claude_movie_label_parts' )
			? abh_claude_movie_label_parts( $row['seed'] )
			: array( 'title' => get_the_title( $row['seed'] ), 'year' => '' );
		$title = trim( (string) $label['title'] );
		if ( $title === '' ) {
			$title = get_the_title( $row['seed'] );
		}
		if ( (string) $label['year'] !== '' ) {
			$title .= ' (' . $label['year'] . ')';
		}
		$reasons = array( abh_taste_reason_for( $profile['films'][ $row['seed'] ], $title ) );
		$item    = abh_taste_item_payload( $row['id'], $row['score'], $reasons );
		if ( $item ) {
			$items[] = $item;
		}
	}
	return $items;
}


/**
 * The one shape a recommendation leaves this file in.
 *
 * A whitelist, deliberately: notes are not in it, and no future signal joins
 * the payload by accident. The REST route and the markup read this and nothing
 * else. Everything here is a public fact about the film: its title, year, TMDB
 * id, URL, poster, whether its page carries a writeup, and the reason it was
 * picked.
 */
function abh_taste_item_payload( $id, $score, $reasons ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return array();
	}
	$label = function_exists( 'abh_claude_movie_label_parts' )
		? abh_claude_movie_label_parts( $id )
		: array( 'title' => get_the_title( $id ), 'year' => '' );
	$title = trim( (string) $label['title'] );
	if ( $title === '' ) {
		$title = get_the_title( $id );
	}
	$poster  = function_exists( 'abh_movie_poster_source_url' ) ? (string) abh_movie_poster_source_url( $id ) : (string) get_post_meta( $id, 'cf_poster_url', true );
	$reasons = array_values( array_filter( array_map( 'strval', (array) $reasons ) ) );
	$synopsis = trim( wp_strip_all_tags( (string) get_post_meta( $id, 'cf_overview', true ) ) );
	if ( $synopsis !== '' ) {
		$synopsis = wp_trim_words( $synopsis, 40, '...' );
	}
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( get_post_meta( $id, 'cf_tmdb_id', true ) ) : '';
	if ( $tmdb === '' ) {
		$slug = (string) get_post_field( 'post_name', $id );
		$tmdb = preg_match( '/^[0-9]+$/', $slug ) ? $slug : '';
	}
	return array(
		'id'      => $id,
		'title'   => $title,
		'year'    => (string) $label['year'],
		'tmdb'    => $tmdb,
		'url'     => (string) get_permalink( $id ),
		'poster'    => $poster,
		'synopsis'  => $synopsis,
		// Whether the page opens onto a writeup or onto the pressings. A public
		// fact about the film, so the app can label the link honestly.
		'writeup' => abh_taste_has_writeup( $id ),
		'score'   => (int) round( (float) $score ),
		'reason'  => $reasons ? (string) $reasons[0] : '',
		'reasons' => $reasons,
	);
}

/**
 * The member's recommendations, cached against their own signature.
 *
 * The owner gate lives here rather than in the callers. Taste is derived from
 * private notes, so no code path may ask for anyone else's list: a signed-out
 * visitor and a signed-in member asking about a neighbour both get the empty
 * answer, and the REST route has no user parameter to try.
 *
 * The cache is keyed by the member and validated by abh_taste_signature(), so
 * a rating saved a second ago is never behind a stale list and no save hook has
 * to remember to clear it.
 */
function abh_taste_recommend( $user_id, $limit = ABH_TASTE_LIMIT_DEFAULT, $fresh = false, $allow_tmdb = false ) {
	$user_id = (int) $user_id;
	$limit   = max( 1, min( 48, (int) $limit ) );
	$blank   = array(
		'items'   => array(),
		'signals' => array( 'films' => 0, 'ratings' => 0, 'watchlist' => 0, 'watched' => 0, 'comments' => 0, 'notes' => 0 ),
		'basis'   => 'none',
		'cached'  => false,
	);
	if ( $user_id < 1 || ! is_user_logged_in() || get_current_user_id() !== $user_id ) {
		return $blank;
	}
	if ( ! function_exists( 'abh_movie_related_fingerprint_score' ) ) {
		return $blank;
	}

	$profile = abh_taste_profile( $user_id );
	$key     = abh_taste_cache_key( $user_id );
	$owned   = abh_taste_library_owned( $user_id );
	$hidden  = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
	$hidden_tmdb = array();
	foreach ( array_keys( $hidden ) as $hid ) {
		$tmdb = abh_taste_movie_tmdb( (int) $hid );
		if ( $tmdb !== '' ) {
			$hidden_tmdb[ $tmdb ] = true;
		}
	}
	$keep    = static function ( $item ) use ( $owned, $hidden, $hidden_tmdb ) {
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id > 0 && isset( $hidden[ $id ] ) ) {
			return false;
		}
		$tmdb = is_array( $item ) && ! empty( $item['tmdb'] ) ? (string) $item['tmdb'] : abh_taste_movie_tmdb( $id );
		if ( $tmdb !== '' && isset( $hidden_tmdb[ $tmdb ] ) ) {
			return false;
		}
		return ! abh_taste_item_is_owned( $item, $owned );
	};

	$cached = get_transient( $key );
	$items  = array();
	if ( ! $fresh && is_array( $cached ) && isset( $cached['sig'], $cached['items'] ) && $cached['sig'] === $profile['signature'] ) {
		foreach ( (array) $cached['items'] as $item ) {
			if ( $keep( $item ) ) {
				$items[] = $item;
			}
		}
		if ( count( $items ) >= $limit || ( ! $allow_tmdb && count( $items ) >= 6 ) ) {
			return array(
				'items'   => array_slice( $items, 0, $limit ),
				'signals' => $profile['counts'],
				'basis'   => isset( $cached['basis'] ) ? (string) $cached['basis'] : 'none',
				'cached'  => true,
			);
		}
	}

	if ( count( $items ) < $limit ) {
		$ranked = array();
		foreach ( abh_taste_rank( $profile, 48 ) as $item ) {
			if ( $keep( $item ) ) {
				$ranked[] = $item;
			}
		}
		$items = $ranked;
	}
	if ( $allow_tmdb && count( $items ) < $limit ) {
		$have = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['id'] ) ) {
				$have[ (int) $item['id'] ] = true;
			}
		}
		foreach ( abh_taste_tmdb_backfill( $profile, $user_id, $have, $limit - count( $items ) ) as $item ) {
			if ( $keep( $item ) ) {
				$items[] = $item;
			}
		}
	}
	$items = abh_taste_unique_items( $items );
	$basis = $items ? 'taste' : 'none';
	if ( $items ) {
		set_transient(
			$key,
			array(
				'sig'   => $profile['signature'],
				'items' => $items,
				'basis' => $basis,
			),
			ABH_TASTE_CACHE_TTL
		);
	}
	return array(
		'items'   => array_slice( $items, 0, $limit ),
		'signals' => $profile['counts'],
		'basis'   => $basis,
		'cached'  => false,
	);
}

function abh_taste_movie_tmdb( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return '';
	}
	$tmdb = (string) get_post_meta( $id, 'cf_tmdb_id', true );
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
	}
	if ( $tmdb !== '' ) {
		return $tmdb;
	}
	$slug = (string) get_post_field( 'post_name', $id );
	if ( preg_match( '/^([0-9]+)(?:-[0-9]+)?$/', $slug, $m ) ) {
		return $m[1];
	}
	return '';
}

function abh_taste_tmdb_row_fits( $row ) {
	if ( ! is_array( $row ) ) {
		return false;
	}
	$lang = strtolower( (string) ( isset( $row['original_language'] ) ? $row['original_language'] : '' ) );
	if ( $lang !== '' && $lang !== 'en' ) {
		return true;
	}
	$codes = array();
	if ( ! empty( $row['origin_country'] ) && is_array( $row['origin_country'] ) ) {
		$codes = $row['origin_country'];
	}
	foreach ( $codes as $code ) {
		if ( strtoupper( (string) $code ) !== 'US' ) {
			return true;
		}
	}
	return $lang !== 'en';
}

function abh_taste_tmdb_backfill( $profile, $user_id, $have_ids, $need ) {
	$need = max( 0, (int) $need );
	$out  = array();
	if ( $need < 1 || ! function_exists( 'abh_beyond_tmdb_similar_rows' ) || ! function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		return $out;
	}
	$owned = abh_taste_library_owned( $user_id );
	$skip  = array();
	foreach ( (array) $have_ids as $key => $val ) {
		$id = is_numeric( $key ) && (int) $key > 0 ? (int) $key : (int) $val;
		if ( $id > 0 ) {
			$skip[ $id ] = true;
		}
	}
	foreach ( abh_taste_hidden_ids( $user_id ) as $id ) {
		$skip[ (int) $id ] = true;
	}
	$skip_tmdb = isset( $owned['tmdbs'] ) ? $owned['tmdbs'] : array();
	$seeds     = array();
	foreach ( array( 'positives', 'films' ) as $bucket ) {
		if ( empty( $profile[ $bucket ] ) || ! is_array( $profile[ $bucket ] ) ) {
			continue;
		}
		foreach ( array_keys( $profile[ $bucket ] ) as $seed_id ) {
			$seeds[ (int) $seed_id ] = (int) $seed_id;
		}
	}
	$seeds = array_slice( array_values( $seeds ), 0, 16 );
	$seen  = array();
	$later = array();
	$take  = static function ( $row ) use ( &$out, &$skip, &$skip_tmdb, $need, $owned ) {
		if ( count( $out ) >= $need ) {
			return;
		}
		$tid = isset( $row['id'] ) ? (string) (int) $row['id'] : '';
		if ( $tid === '' || isset( $skip_tmdb[ $tid ] ) ) {
			return;
		}
		$post_id = abh_ensure_movie_page_from_tmdb( $tid );
		if ( $post_id < 1 || isset( $skip[ $post_id ] ) ) {
			return;
		}
		if ( ! abh_taste_page_has_face( $post_id ) || ! abh_taste_fits_site( $post_id ) ) {
			return;
		}
		if ( abh_taste_item_is_owned( $post_id, $owned ) ) {
			return;
		}
		$item = abh_taste_item_payload( $post_id, 1, array( 'Because it is like films you already like' ) );
		if ( ! $item ) {
			return;
		}
		$out[]             = $item;
		$skip[ $post_id ]  = true;
		$skip_tmdb[ $tid ] = $tid;
	};
	foreach ( $seeds as $seed_id ) {
		if ( count( $out ) >= $need ) {
			break;
		}
		$tmdb = abh_taste_movie_tmdb( (int) $seed_id );
		if ( $tmdb === '' || isset( $seen[ $tmdb ] ) ) {
			continue;
		}
		$seen[ $tmdb ] = true;
		foreach ( array( 1, 2 ) as $page ) {
			if ( count( $out ) >= $need ) {
				break;
			}
			foreach ( abh_beyond_tmdb_similar_rows( $tmdb, $page ) as $row ) {
				if ( abh_taste_tmdb_row_fits( $row ) ) {
					$take( $row );
				} else {
					$later[] = $row;
				}
			}
		}
	}
	foreach ( $later as $row ) {
		if ( count( $out ) >= $need ) {
			break;
		}
		$take( $row );
	}
	return $out;
}

/**
 * The transient name for a member's row. The version is in the name so a change
 * to the payload shape expires every old entry at once.
 */
function abh_taste_cache_key( $user_id ) {
	return 'abh_taste_u' . ABH_TASTE_CACHE_VERSION . '_' . (int) $user_id;
}

/**
 * Drop the cached row. Nothing has to call this — the signature check already
 * catches every change — but a test or a debug page may want a clean read.
 */
function abh_taste_forget( $user_id = 0 ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id > 0 ) {
		delete_transient( abh_taste_cache_key( $user_id ) );
	}
}

function abh_taste_cached_replacements( $user_id, $keep, $need ) {
	$user_id = (int) $user_id;
	$need    = max( 0, (int) $need );
	if ( $user_id < 1 || $need < 1 ) {
		return array();
	}
	$cached = get_transient( abh_taste_cache_key( $user_id ) );
	$pool   = is_array( $cached ) && isset( $cached['items'] ) ? (array) $cached['items'] : array();
	$skip   = array();
	foreach ( (array) $keep as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$skip[ $id ] = true;
		}
	}
	foreach ( abh_taste_hidden_ids( $user_id ) as $id ) {
		$skip[ (int) $id ] = true;
	}
	$skip_tmdb = array();
	foreach ( array_keys( $skip ) as $id ) {
		$tmdb = abh_taste_movie_tmdb( (int) $id );
		if ( $tmdb !== '' ) {
			$skip_tmdb[ $tmdb ] = true;
		}
	}
	$owned = abh_taste_library_owned( $user_id );
	$out   = array();
	foreach ( $pool as $item ) {
		if ( count( $out ) >= $need ) {
			break;
		}
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id < 1 || isset( $skip[ $id ] ) ) {
			continue;
		}
		$tmdb = is_array( $item ) && ! empty( $item['tmdb'] ) ? (string) $item['tmdb'] : abh_taste_movie_tmdb( $id );
		if ( $tmdb !== '' && isset( $skip_tmdb[ $tmdb ] ) ) {
			continue;
		}
		if ( abh_taste_item_is_owned( $item, $owned ) ) {
			continue;
		}
		$out[] = $item;
		$skip[ $id ] = true;
		if ( $tmdb !== '' ) {
			$skip_tmdb[ $tmdb ] = true;
		}
	}
	return $out;
}

/**
 * The small amount of CSS this row needs, printed once and only when the row
 * itself renders. The tiles reuse the theme's movie-tile and poster-link; the
 * caption and its reason line are the only new pieces.
 */
function abh_taste_style() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	$css     = '.abh-picks-page #page{display:block!important;}';
	$css    .= '.abh-taste{margin:2rem 0 0;}';
	$css    .= '.abh-taste-title{font-size:1.4rem;margin:0 0 .35rem;}';
	$css    .= '.abh-taste-lede{margin:0 0 1rem;max-width:60ch;font-size:.95rem;line-height:1.5;color:#5c6f7c;}';
	$css    .= '.abh-taste-reserve{display:none!important;}';
	$css    .= '.abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr));align-items:stretch;gap:16px;width:100%;}';
	$css    .= '.abh-taste-grid .abh-taste-tile,.abh-taste-grid .abh-taste-skel{min-width:0;width:auto;max-width:none;margin:0;}';
	$css    .= '@media (max-width:900px){.abh-taste-grid{grid-template-columns:repeat(3,minmax(0,1fr));}}';
	$css    .= '@media (max-width:520px){.abh-taste-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}';
	$css    .= '.abh-taste-skel{aspect-ratio:2/3;border-radius:8px;background:linear-gradient(90deg,#1a2a34 0%,#2a3d49 45%,#1a2a34 100%);background-size:200% 100%;animation:abh-taste-pulse 1.05s linear infinite;}';
	$css    .= '@keyframes abh-taste-pulse{0%{background-position:100% 0}100%{background-position:-100% 0}}';
	$css    .= '.abh-taste-tile{position:relative;display:flex!important;flex-direction:column;align-self:stretch;height:100%!important;min-width:0;overflow:visible!important;}';
	$css    .= '.abh-taste-tile .poster-link{position:relative;display:block;overflow:hidden!important;border-radius:8px;}';
	$css    .= '.abh-taste-tile .poster-link .abh-syn-preview,#abh-picks-modal .abh-taste-tile .abh-syn-preview{display:flex!important;}';
	$css    .= '.abh-taste-tile .poster-link:hover .abh-syn-preview,.abh-taste-tile .poster-link:focus-within .abh-syn-preview,.abh-taste-tile.is-picks-current .abh-syn-preview{opacity:1;visibility:visible;}';
	$css    .= '.abh-taste-hide{appearance:none;-webkit-appearance:none;position:absolute;top:6px;right:6px;z-index:4;display:flex!important;align-items:center;justify-content:center;box-sizing:border-box;width:22px;height:22px;margin:0;padding:0!important;border:0!important;border-radius:999px;background:rgba(16,24,31,.72)!important;color:#eef4f8!important;font:inherit;font-size:1.05rem;line-height:1;cursor:pointer;}';
	$css    .= '.abh-taste-hide:hover,.abh-taste-hide:focus{background:#162129;color:#F4C15A;outline:none;}';
	$css    .= '.abh-taste-hide:disabled{opacity:.55;cursor:wait;}';
	$css    .= '.abh-taste-meta{display:flex;flex-direction:column;flex:1 1 auto;margin-top:8px;overflow:visible;}';
	$css    .= '.abh-taste-name{display:block;font-size:.9rem;font-weight:600;line-height:1.3;color:#2A4657;text-decoration:none;overflow-wrap:break-word;}';
	$css    .= '.abh-taste-name:hover,.abh-taste-name:focus{color:#D48B1F;}';
	$css    .= '.abh-taste-reason{margin:.35rem 0 0;font-size:.82rem;line-height:1.35;color:#5c6f7c;}';
	$css    .= '.abh-taste-reason+.abh-taste-reason{margin-top:.15rem;}';
	$css    .= '.abh-taste-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));align-items:center;justify-items:center;width:100%;margin-top:auto;padding-top:.7rem;overflow:visible;}';
	$css    .= '#abh-picks-modal .abh-taste-actions .abh-icon-btn,.abh-taste-actions .abh-icon-btn{display:inline-flex!important;align-items:center;justify-content:center;float:none!important;visibility:visible!important;opacity:1!important;box-sizing:border-box;width:28px!important;height:28px!important;min-width:28px!important;margin:0!important;padding:0!important;border:0!important;border-radius:50%!important;background:rgba(30,48,60,.88)!important;color:#e8eff4!important;font-size:0!important;line-height:0!important;}';
	$css    .= '.abh-taste-actions .abh-icon-btn .abh-library-action-svg{display:block;width:14px;height:14px;flex:0 0 14px;}';
	$css    .= '.abh-taste-save:not(.abh-icon-btn),.abh-taste-someday:not(.abh-icon-btn){appearance:none;-webkit-appearance:none;display:inline;margin:0;padding:.1rem 0;border:0;background:none;color:#8aa0ae;font:inherit;font-size:.78rem;font-weight:600;line-height:1.35;text-align:left;text-decoration:underline;text-underline-offset:2px;cursor:pointer;}';
	$css    .= '.abh-taste-save:not(.abh-icon-btn):hover,.abh-taste-save:not(.abh-icon-btn):focus,.abh-taste-someday:not(.abh-icon-btn):hover,.abh-taste-someday:not(.abh-icon-btn):focus{color:#C98C28;outline:none;}';
	$css    .= '.abh-taste-save:disabled,.abh-taste-someday:disabled{opacity:.6;cursor:wait;}';
	$css    .= '.abh-taste-meta .abh-mystuff-mark-watch:not(.abh-icon-btn){display:inline;margin:0;padding:.1rem 0;line-height:1.35;}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-save:not(.abh-icon-btn),html[data-abh-theme="dark"] .abh-taste-someday:not(.abh-icon-btn){color:#9aa8b3;}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-save:not(.abh-icon-btn):hover,html[data-abh-theme="dark"] .abh-taste-save:not(.abh-icon-btn):focus,html[data-abh-theme="dark"] .abh-taste-someday:not(.abh-icon-btn):hover,html[data-abh-theme="dark"] .abh-taste-someday:not(.abh-icon-btn):focus{color:var(--abh-gold,#C98C28);}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-name{color:var(--abh-text,#eef4f8);}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-lede,html[data-abh-theme="dark"] .abh-taste-reason{color:var(--abh-muted,#9fb2bd);}';
	return '<style id="abh-taste-css">' . $css . '</style>';
}

/**
 * The profile's "Picked for you" row.
 *
 * Owner-only twice over: the page passes the profile's user id, and
 * abh_taste_recommend() refuses anyone but the current user, so a profile page
 * viewed by someone else renders nothing. The lede says out loud what the row
 * is built from, because a recommendation that cannot explain itself is a
 * mystery — and it says what is *not* in it, since the notes shape the order
 * without ever appearing in it.
 *
 * The row carries data-rest-nonce because a cookie-authenticated REST call has
 * to send the wp_rest nonce; without it WordPress sees an anonymous request and
 * the route answers 401 even for the signed-in owner.
 */
function abh_taste_desk_html( $user_id = 0 ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	$taste   = abh_taste_markup( $user_id, 6 );
	$html    = '<div class="abh-library-wrap abh-mystuff-desk" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '">';
	$html   .= '<section class="abh-mystuff-row abh-mystuff-picked">';
	$html   .= $taste !== '' ? $taste : abh_taste_markup( $user_id, 6 );
	$html   .= '</section></div>';
	return $html;
}

function abh_taste_markup( $user_id = 0, $limit = ABH_TASTE_LIMIT_DEFAULT ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 || get_current_user_id() !== $user_id ) {
		return '';
	}
	$want  = max( 1, (int) $limit );
	$data  = abh_taste_recommend( $user_id, max( 24, $want * 4 ), false, false );
	$items = isset( $data['items'] ) ? (array) $data['items'] : array();
	$items = abh_taste_unique_items( $items );
	$show  = array_slice( $items, 0, $want );
	$rest  = array_slice( $items, $want );

	$html  = '<section class="abh-taste" aria-label="Picks for me" data-limit="' . esc_attr( (string) $want ) . '" data-rest-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">';
	$html .= '<h2 class="abh-taste-title">Picks for me</h2>';
	if ( empty( $show ) ) {
		$html .= '<p class="abh-taste-empty">Finding more picks…</p>';
	}
	$html .= '<div class="movie-grid abh-taste-grid">';
	foreach ( $show as $item ) {
		$html .= abh_taste_tile_markup( $item, $user_id );
	}
	$html .= '</div>';
	if ( $rest ) {
		$html .= '<div class="abh-taste-reserve" hidden>';
		foreach ( $rest as $item ) {
			$html .= abh_taste_tile_markup( $item, $user_id );
		}
		$html .= '</div>';
	}
	$html .= '</section>';
	return abh_taste_style() . $html;
}

function abh_taste_tile_markup( $item, $user_id ) {
	if ( ! is_array( $item ) || empty( $item['id'] ) ) {
		return '';
	}
	$label = isset( $item['title'] ) ? (string) $item['title'] : 'Movie';
	if ( ! empty( $item['year'] ) ) {
		$label .= ' (' . $item['year'] . ')';
	}
	$url    = isset( $item['url'] ) ? (string) $item['url'] : '';
	$poster = isset( $item['poster'] ) ? (string) $item['poster'] : '';
	$tmdb_attr = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	$film_key  = abh_taste_film_key( $item );
	$html      = '<div class="movie-tile abh-taste-tile" data-movie-id="' . esc_attr( (string) (int) $item['id'] ) . '" data-tmdb="' . esc_attr( $tmdb_attr ) . '" data-film-key="' . esc_attr( $film_key ) . '">';
	$html  .= '<a class="poster-link" href="' . esc_url( $url ) . '">';
	if ( $poster !== '' ) {
		$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $label ) . '" loading="lazy" />';
	}
	$preview = '';
	if ( function_exists( 'abh_tmdb_overview_preview_html' ) ) {
		$preview = abh_tmdb_overview_preview_html( (int) $item['id'], $tmdb_attr );
	}
	if ( $preview === '' && ! empty( $item['synopsis'] ) ) {
		$preview = '<span class="abh-syn-preview"><span class="abh-syn-preview-copy">' . esc_html( (string) $item['synopsis'] ) . '</span></span>';
	}
	$html .= $preview;
	$html .= '</a>';
	$html .= '<button type="button" class="abh-taste-hide" aria-label="Remove from picks" title="Remove from picks">&times;</button>';
	$html .= '<div class="abh-taste-meta">';
	$html .= '<a class="abh-taste-name" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	$reasons = array();
	if ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) {
		$reasons = $item['reasons'];
	} elseif ( ! empty( $item['reason'] ) ) {
		$reasons = array( $item['reason'] );
	}
	foreach ( $reasons as $reason ) {
		$reason = trim( (string) $reason );
		if ( $reason === '' ) {
			continue;
		}
		$html .= '<p class="abh-taste-reason">' . esc_html( $reason ) . '</p>';
	}
	$html .= '</div>';
	$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	if ( $tmdb !== '' ) {
		$html .= '<div class="abh-taste-actions">';
		$html .= '<button type="button" class="abh-icon-btn abh-taste-save" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Next Up">' . abh_library_action_icon( 'queue' ) . '<span class="abh-icon-tip">Move to Next Up</span></button>';
		$html .= '<button type="button" class="abh-icon-btn abh-taste-someday" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Someday">' . abh_library_action_icon( 'bookmark' ) . '<span class="abh-icon-tip">Save to Someday Stack</span></button>';
		$html .= '<button type="button" class="abh-icon-btn abh-mystuff-mark-watch" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1" aria-label="Mark watched">' . abh_library_action_icon( 'eye' ) . '<span class="abh-icon-tip">Saw it</span></button>';
		$html .= '<button type="button" class="abh-icon-btn abh-heart-watched" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Saw it, loved it!">' . abh_library_action_icon( 'heart' ) . '<span class="abh-icon-tip">Saw it, loved it!</span></button>';
		$html .= '</div>';
	}
	$html .= '</div>';
	return $html;
}

add_action(
	'wp_ajax_abh_taste_hide',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$user_id  = get_current_user_id();
		$movie_id = isset( $_POST['movie_id'] ) ? absint( $_POST['movie_id'] ) : 0;
		if ( $movie_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Missing film.' ), 400 );
		}
		abh_taste_hide( $user_id, $movie_id );
		$keep = array();
		if ( isset( $_POST['keep'] ) ) {
			$raw = wp_unslash( $_POST['keep'] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$raw = is_array( $try ) ? $try : explode( ',', $raw );
			}
			foreach ( (array) $raw as $id ) {
				$id = (int) $id;
				if ( $id > 0 && $id !== $movie_id ) {
					$keep[ $id ] = $id;
				}
			}
		}
		$limit = isset( $_POST['limit'] ) ? max( 1, min( 12, absint( $_POST['limit'] ) ) ) : 6;
		$shown = 0;
		foreach ( $keep as $id ) {
			if ( (int) $id !== $movie_id ) {
				$shown++;
			}
		}
		$need = max( 0, $limit - $shown );
		$next = '';
		if ( $need > 0 ) {
			foreach ( abh_taste_cached_replacements( $user_id, $keep + array( $movie_id => $movie_id ), $need ) as $item ) {
				$next .= abh_taste_tile_markup( $item, $user_id );
			}
		}
		wp_send_json_success(
			array(
				'html' => $next,
				'kept' => count( $keep ) + ( $next !== '' ? 1 : 0 ),
				'want' => $limit,
			)
		);
	}
);

/**
 * GET /wp-json/abh/v1/taste — the same row, for the app.
 *
 * Login-gated and owner-only: the callback never reads a user parameter, so
 * there is nothing to point at someone else. signals are counts, not content.
 */
function abh_taste_rest_read( $request ) {
	$user_id = get_current_user_id();
	$limit   = (int) $request->get_param( 'limit' );
	$data    = abh_taste_recommend(
		$user_id,
		$limit > 0 ? $limit : ABH_TASTE_LIMIT_DEFAULT,
		(bool) $request->get_param( 'fresh' )
	);
	return rest_ensure_response(
		array(
			'user_id' => (int) $user_id,
			'basis'   => $data['basis'],
			'cached'  => (bool) $data['cached'],
			'signals' => array_map( 'intval', $data['signals'] ),
			'items'   => $data['items'],
		)
	);
}

add_action(
	'rest_api_init',
	function () {
		if ( ! function_exists( 'abh_rest_namespace' ) ) {
			return;
		}
		register_rest_route(
			abh_rest_namespace(),
			'/taste',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'abh_taste_rest_read',
				'permission_callback' => 'abh_rest_require_login',
				'args'                => array(
					'limit' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => ABH_TASTE_LIMIT_DEFAULT,
						'sanitize_callback' => 'absint',
					),
					'fresh' => array(
						'required' => false,
						'type'     => 'boolean',
						'default'  => false,
					),
				),
			)
		);
	}
);

add_shortcode(
	'abh_taste',
	function ( $atts ) {
		$atts = shortcode_atts( array( 'limit' => ABH_TASTE_LIMIT_DEFAULT ), $atts, 'abh_taste' );
		return abh_taste_markup( get_current_user_id(), (int) $atts['limit'] );
	}
);

define( 'ABH_TASTE_PAGE_REWRITE_VER', 2 );

function abh_taste_page_url() {
	return home_url( '/picks/' );
}

function abh_taste_request_is_picks() {
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	return trim( $path, '/' ) === 'picks';
}

function abh_taste_is_page() {
	if ( (string) get_query_var( 'abh_picks' ) === '1' ) {
		return true;
	}
	return abh_taste_request_is_picks();
}

add_action(
	'init',
	function () {
		add_rewrite_tag( '%abh_picks%', '([0-9]+)' );
		add_rewrite_rule( '^picks/?$', 'index.php?abh_picks=1', 'top' );
		$have = (int) get_option( 'abh_taste_page_rewrite_ver', 0 );
		if ( $have !== ABH_TASTE_PAGE_REWRITE_VER ) {
			flush_rewrite_rules( false );
			update_option( 'abh_taste_page_rewrite_ver', ABH_TASTE_PAGE_REWRITE_VER, true );
		}
	},
	6
);

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'abh_picks';
		return $vars;
	}
);

add_action(
	'parse_request',
	function ( $wp ) {
		if ( ! $wp instanceof WP || ! abh_taste_request_is_picks() ) {
			return;
		}
		$wp->query_vars = array( 'abh_picks' => '1' );
	},
	0
);

add_filter(
	'pre_handle_404',
	function ( $handled, $query ) {
		if ( $query instanceof WP_Query && $query->is_main_query() && abh_taste_is_page() ) {
			$query->is_404      = false;
			$query->is_home     = false;
			$query->is_page     = true;
			$query->is_singular = true;
			return true;
		}
		return $handled;
	},
	10,
	2
);

add_filter(
	'redirect_canonical',
	function ( $redirect ) {
		return abh_taste_is_page() ? false : $redirect;
	}
);

add_action(
	'template_redirect',
	function () {
		if ( ! abh_taste_is_page() ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( abh_taste_page_url() ) );
			exit;
		}
		status_header( 200 );
		nocache_headers();
		$path = __DIR__ . '/templates/picks.php';
		if ( file_exists( $path ) ) {
			include $path;
			exit;
		}
	},
	-20
);

add_filter(
	'body_class',
	function ( $classes ) {
		if ( abh_taste_is_page() ) {
			$classes[] = 'abh-picks-page';
		}
		return $classes;
	}
);

add_filter(
	'has_post_thumbnail',
	function ( $has ) {
		return abh_taste_is_page() ? false : $has;
	}
);

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( abh_taste_is_page() ) {
			$parts['title'] = 'Picks for me';
		}
		return $parts;
	}
);

add_action(
	'wp_ajax_abh_taste_row',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		wp_send_json_success( array( 'html' => abh_taste_desk_html( get_current_user_id() ) ) );
	}
);

add_action(
	'wp_ajax_abh_taste_topup',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$user_id = get_current_user_id();
		$keep    = array();
		if ( isset( $_POST['keep'] ) ) {
			$raw = wp_unslash( $_POST['keep'] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$raw = is_array( $try ) ? $try : explode( ',', $raw );
			}
			foreach ( (array) $raw as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					$keep[ $id ] = $id;
				}
			}
		}
		$fast = ! empty( $_POST['fast'] );
		if ( ! $fast ) {
			abh_taste_recommend( $user_id, 36, false, true );
		}
		$parts = array();
		foreach ( abh_taste_cached_replacements( $user_id, $keep, 18 ) as $item ) {
			$html = abh_taste_tile_markup( $item, $user_id );
			if ( $html !== '' ) {
				$parts[] = $html;
			}
		}
		if ( ! $parts && ! $fast ) {
			abh_taste_forget( $user_id );
			abh_taste_recommend( $user_id, 36, true, true );
			foreach ( abh_taste_cached_replacements( $user_id, $keep, 18 ) as $item ) {
				$html = abh_taste_tile_markup( $item, $user_id );
				if ( $html !== '' ) {
					$parts[] = $html;
				}
			}
		}
		wp_send_json_success( array( 'html' => implode( '', $parts ) ) );
	}
);

add_action(
	'wp_footer',
	function () {
		if ( ! is_user_logged_in() || is_admin() ) {
			return;
		}
		$ajax  = admin_url( 'admin-ajax.php' );
		$nonce = wp_create_nonce( 'abh_library' );
		$here = is_singular( 'movie' ) ? (int) get_the_ID() : 0;
		$tmdb = '';
		if ( $here > 0 && function_exists( 'abh_tmdb_id_from_movie' ) ) {
			$tid = (int) abh_tmdb_id_from_movie( $here );
			$tmdb = $tid > 0 ? (string) $tid : '';
		}
		?>
<style id="abh-picks-modal-css">
#abh-picks-modal{position:fixed;inset:0;z-index:100090;display:flex;align-items:flex-start;justify-content:center;padding:24px 16px;background:rgba(6,12,16,.84);overflow:auto;}
#abh-picks-modal[hidden]{display:none!important;}
#abh-picks-modal .abh-picks-modal-card{position:relative;width:min(1120px,100%);margin:24px auto;padding:22px 22px 18px;border:1px solid rgba(201,140,40,.5);border-radius:16px;background:#13202a;box-shadow:0 24px 64px rgba(0,0,0,.55);}
#abh-picks-modal .abh-picks-modal-close{position:absolute;top:10px;right:10px;z-index:2;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(11,22,32,.88);color:#eef4f8;font-size:1.4rem;line-height:1;cursor:pointer;}
#abh-picks-modal .abh-picks-modal-close:hover,#abh-picks-modal .abh-picks-modal-close:focus{background:#162129;color:#F4C15A;outline:none;}
#abh-picks-modal .abh-picks-modal-stage{min-height:220px;}
#abh-picks-modal .abh-taste{margin:0;}
body.abh-picks-modal-open{overflow:hidden;}
.header-library-invite-picks{appearance:none;-webkit-appearance:none;background:none;border:0;margin:0;padding:4px 2px;color:#fff;font:inherit;font-weight:700;line-height:1;cursor:pointer;white-space:nowrap;}
.header-library-invite-picks:hover,.header-library-invite-picks:focus{color:#F4C15A;outline:none;}
#abh-picks-modal .abh-taste-tile.is-picks-current .abh-syn-preview{opacity:1!important;visibility:visible!important;display:flex!important;}
#abh-picks-modal .abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr));align-items:stretch;overflow:visible;}
#abh-picks-modal .abh-taste-tile{height:100%;}
#abh-picks-modal .abh-taste-meta{flex:1 1 auto;}
#abh-picks-modal .abh-taste-tile{display:flex!important;flex-direction:column;height:100%!important;}
#abh-picks-modal .abh-taste-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));justify-items:center;margin-top:auto;width:100%;}
</style>
<div id="abh-picks-modal" hidden>
  <div class="abh-picks-modal-card" role="dialog" aria-modal="true" aria-label="Picks for me">
    <button type="button" class="abh-picks-modal-close" aria-label="Close">&times;</button>
    <div class="abh-picks-modal-stage"></div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById("abh-picks-modal");
  if (!modal) return;
  var stage = modal.querySelector(".abh-picks-modal-stage");
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  var currentId = <?php echo (int) $here; ?>;
  var currentTmdb = <?php echo wp_json_encode( $tmdb ); ?>;
  var snapKey = "abh_picks_snap_v4";
  var loaded = false;
  function close() {
    modal.hidden = true;
    document.body.classList.remove("abh-picks-modal-open");
  }
  function tileId(el) {
    return parseInt((el && el.getAttribute("data-movie-id")) || "0", 10);
  }
  function tileTmdb(el) {
    return ((el && el.getAttribute("data-tmdb")) || "").replace(/\D/g, "");
  }
  function tileKey(el) {
    var tmdb = tileTmdb(el);
    if (tmdb) return "t:" + tmdb;
    var film = ((el && el.getAttribute("data-film-key")) || "").toLowerCase();
    if (film) return "f:" + film;
    var id = tileId(el);
    return id ? "i:" + id : "";
  }
  function keepIds(desk, skip) {
    var ids = [];
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      if (el === skip) return;
      var id = tileId(el);
      if (id) ids.push(id);
    });
    return ids;
  }
  function ensureReserve(desk) {
    var box = desk.querySelector(".abh-taste-reserve");
    if (box) return box;
    box = document.createElement("div");
    box.className = "abh-taste-reserve";
    box.hidden = true;
    desk.appendChild(box);
    return box;
  }
  function pruneDesk(desk) {
    var grid = desk.querySelector(".abh-taste-grid");
    var box = ensureReserve(desk);
    var seen = {};
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      var key = tileKey(el);
      if (!key || seen[key]) {
        if (el.parentNode) el.parentNode.removeChild(el);
        return;
      }
      seen[key] = true;
    });
    if (!grid) return;
    while (grid.querySelectorAll(".abh-taste-tile").length > 6) {
      var extra = grid.lastElementChild;
      if (!extra) break;
      box.appendChild(extra);
    }
    while (grid.querySelectorAll(".abh-taste-tile").length < 6) {
      var next = box.querySelector(".abh-taste-tile");
      if (!next) break;
      grid.appendChild(next);
    }
    var empty = desk.querySelector(".abh-taste-empty");
    if (empty && grid.querySelector(".abh-taste-tile") && empty.parentNode) {
      empty.parentNode.removeChild(empty);
    }
    paintSkeletons(desk);
  }
  function paintSkeletons(desk) {
    var grid = desk.querySelector(".abh-taste-grid");
    if (!grid) return;
    var real = grid.querySelectorAll(".abh-taste-tile").length;
    Array.prototype.forEach.call(grid.querySelectorAll(".abh-taste-skel"), function (el) {
      if (el.parentNode) el.parentNode.removeChild(el);
    });
    for (var i = real; i < 6; i++) {
      var skel = document.createElement("div");
      skel.className = "abh-taste-skel";
      skel.setAttribute("aria-hidden", "true");
      grid.appendChild(skel);
    }
  }
  function reserveCount(desk) {
    var box = desk.querySelector(".abh-taste-reserve");
    return box ? box.querySelectorAll(".abh-taste-tile").length : 0;
  }
  function absorbHtml(desk, html, fillGrid) {
    if (!html) return;
    var wrap = document.createElement("div");
    wrap.innerHTML = html;
    var grid = desk.querySelector(".abh-taste-grid");
    var box = ensureReserve(desk);
    var seen = {};
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      var key = tileKey(el);
      if (key) seen[key] = true;
    });
    Array.prototype.forEach.call(wrap.querySelectorAll(".abh-taste-tile"), function (tile) {
      var key = tileKey(tile);
      if (!key || seen[key]) return;
      seen[key] = true;
      if (fillGrid && grid && grid.querySelectorAll(".abh-taste-tile").length < 6) {
        grid.appendChild(tile);
      } else {
        box.appendChild(tile);
      }
    });
    pruneDesk(desk);
    saveSnap(desk);
  }
  function takeReserve(desk, grid) {
    var box = desk.querySelector(".abh-taste-reserve");
    if (!box || !grid) return false;
    var seen = {};
    Array.prototype.forEach.call(grid.querySelectorAll(".abh-taste-tile"), function (el) {
      var key = tileKey(el);
      if (key) seen[key] = true;
    });
    var node = box.firstElementChild;
    while (node) {
      var next = node.nextElementSibling;
      if (!node.classList || !node.classList.contains("abh-taste-tile")) {
        node = next;
        continue;
      }
      var key = tileKey(node);
      if (!key || seen[key]) {
        box.removeChild(node);
        node = next;
        continue;
      }
      grid.appendChild(node);
      return true;
    }
    return false;
  }
  function requestTopup(desk, keep, fast) {
    var body = new URLSearchParams();
    body.set("action", "abh_taste_topup");
    body.set("nonce", (desk && desk.getAttribute("data-nonce")) || nonce);
    body.set("keep", JSON.stringify(keep || []));
    if (fast) body.set("fast", "1");
    return fetch((desk && desk.getAttribute("data-ajax")) || ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); });
  }
  function topup(desk) {
    if (!desk || desk._topup) return;
    if (reserveCount(desk) >= 12) return;
    desk._topup = true;
    requestTopup(desk, keepIds(desk, null), false).then(function (data) {
      desk._topup = false;
      var html = data && data.success && data.data ? data.data.html : "";
      absorbHtml(desk, html || "", true);
      if (html && reserveCount(desk) < 12) topup(desk);
    }).catch(function () { desk._topup = false; });
  }
  function saveSnap(desk) {
    if (!desk || !window.sessionStorage) return;
    try {
      Array.prototype.forEach.call(desk.querySelectorAll(".is-picks-current"), function (el) {
        el.classList.remove("is-picks-current");
      });
      desk.removeAttribute("data-picks-bound");
      sessionStorage.setItem(snapKey, desk.outerHTML);
    } catch (err) {}
  }
  function readSnap() {
    try {
      return window.sessionStorage ? sessionStorage.getItem(snapKey) : "";
    } catch (err) {
      return "";
    }
  }
  function markCurrent(desk) {
    if (!desk) return;
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      el.classList.remove("is-picks-current");
      var id = tileId(el);
      var tmdb = tileTmdb(el);
      if ((currentId && id === currentId) || (currentTmdb && tmdb && tmdb === currentTmdb)) {
        el.classList.add("is-picks-current");
      }
    });
  }
  function tileMatchesMovie(el, movieId, tmdb) {
    movieId = parseInt(movieId || "0", 10);
    tmdb = String(tmdb || "").replace(/\D/g, "");
    if (movieId && tileId(el) === movieId) return true;
    if (tmdb && tileTmdb(el) === tmdb) return true;
    return false;
  }
  function dropMovieFromRoot(root, movieId, tmdb) {
    if (!root) return;
    Array.prototype.forEach.call(root.querySelectorAll(".abh-taste-tile"), function (el) {
      if (tileMatchesMovie(el, movieId, tmdb) && el.parentNode) el.parentNode.removeChild(el);
    });
    var grid = root.querySelector(".abh-taste-grid");
    var box = root.querySelector(".abh-taste-reserve");
    if (!grid || !box) return;
    while (grid.querySelectorAll(".abh-taste-tile").length < 6) {
      var next = box.querySelector(".abh-taste-tile");
      if (!next) break;
      grid.appendChild(next);
    }
  }
  window.abhPicksForgetMovie = function (movieId, tmdb) {
    var desk = stage.querySelector(".abh-mystuff-desk");
    if (desk) {
      dropMovieFromRoot(desk, movieId, tmdb);
      pruneDesk(desk);
      saveSnap(desk);
      return;
    }
    var html = readSnap();
    if (!html) return;
    var wrap = document.createElement("div");
    wrap.innerHTML = html;
    var snapDesk = wrap.querySelector(".abh-mystuff-desk");
    if (!snapDesk) return;
    dropMovieFromRoot(snapDesk, movieId, tmdb);
    try {
      sessionStorage.setItem(snapKey, snapDesk.outerHTML);
    } catch (err) {}
  };
  function bindDesk(desk) {
    if (!desk || desk.getAttribute("data-picks-bound") === "1") return;
    desk.setAttribute("data-picks-bound", "1");
    var deskAjax = desk.getAttribute("data-ajax") || ajax;
    var deskNonce = desk.getAttribute("data-nonce") || nonce;
    pruneDesk(desk);
    paintSkeletons(desk);
    desk.addEventListener("click", function (e) {
      var hide = e.target.closest(".abh-taste-hide");
      if (hide) {
        e.preventDefault();
        e.stopPropagation();
        if (hide.disabled) return;
        var tile = hide.closest(".abh-taste-tile");
        var grid = desk.querySelector(".abh-taste-grid");
        if (!tile || !grid) return;
        hide.disabled = true;
        var keep = keepIds(desk, tile);
        var body = new URLSearchParams();
        body.set("action", "abh_taste_hide");
        body.set("nonce", deskNonce);
        body.set("movie_id", tile.getAttribute("data-movie-id") || "");
        body.set("keep", JSON.stringify(keep));
        body.set("limit", "6");
        if (tile.parentNode) tile.parentNode.removeChild(tile);
        takeReserve(desk, grid);
        pruneDesk(desk);
        paintSkeletons(desk);
        fetch(deskAjax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) return;
          absorbHtml(desk, data.data && data.data.html ? data.data.html : "", true);
        }).catch(function () {});
        topup(desk);
        saveSnap(desk);
        return;
      }
      var heartPick = e.target.closest(".abh-heart-watched");
      if (heartPick) {
        e.preventDefault();
        e.stopPropagation();
        if (heartPick.disabled) return;
        heartPick.disabled = true;
        var tile = heartPick.closest(".abh-taste-tile");
        var grid = desk.querySelector(".abh-taste-grid");
        var body = new URLSearchParams();
        body.set("action", "abh_library_toggle_love");
        body.set("nonce", deskNonce);
        body.set("tmdb_id", heartPick.getAttribute("data-tmdb") || "");
        body.set("entry_id", heartPick.getAttribute("data-entry-id") || "");
        if (tile && tile.parentNode) tile.parentNode.removeChild(tile);
        takeReserve(desk, grid);
        pruneDesk(desk);
        paintSkeletons(desk);
        fetch(deskAjax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            heartPick.disabled = false;
            return;
          }
          if (window.abhPicksForgetMovie) {
            window.abhPicksForgetMovie(tile ? tile.getAttribute("data-movie-id") : 0, heartPick.getAttribute("data-tmdb") || "");
          }
          saveSnap(desk);
        }).catch(function () { heartPick.disabled = false; });
        topup(desk);
        return;
      }
      var go = e.target.closest("a.poster-link, a.abh-taste-name");
      if (go && desk.contains(go)) {
        saveSnap(desk);
        close();
        return;
      }
      var savePick = e.target.closest(".abh-taste-save, .abh-taste-someday, .abh-mystuff-mark-watch");
      if (!savePick) return;
      e.preventDefault();
      e.stopPropagation();
      if (savePick.disabled) return;
      savePick.disabled = true;
      var tile = savePick.closest(".abh-taste-tile");
      var grid = desk.querySelector(".abh-taste-grid");
      var body = new URLSearchParams();
      var isWatch = savePick.classList.contains("abh-mystuff-mark-watch");
      body.set("action", isWatch ? "abh_library_mark_watch" : "abh_save_library");
      body.set("nonce", deskNonce);
      body.set("tmdb_id", savePick.getAttribute("data-tmdb") || "");
      body.set("entry_id", savePick.getAttribute("data-entry-id") || "");
      if (isWatch) {
        body.set("watched", savePick.getAttribute("data-watched") === "0" ? "0" : "1");
      } else if (savePick.classList.contains("abh-taste-someday")) {
        body.set("watched", "0");
        body.set("queued", "0");
      } else {
        body.set("queued", "1");
      }
      if (tile && tile.parentNode) tile.parentNode.removeChild(tile);
      takeReserve(desk, grid);
      pruneDesk(desk);
      fetch(deskAjax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          savePick.disabled = false;
          return;
        }
        if (data.data && data.data.queue_full) {
          savePick.disabled = false;
          if (window.abhOpenQueueFull) {
            window.abhOpenQueueFull(data.data.items || [], savePick.getAttribute("data-tmdb") || "", function () {});
          }
        }
      }).catch(function () { savePick.disabled = false; });
    });
  }
  function open(force) {
    modal.hidden = false;
    document.body.classList.add("abh-picks-modal-open");
    if (loaded && !force) {
      var desk = stage.querySelector(".abh-mystuff-desk");
      markCurrent(desk);
      return;
    }
    var snap = readSnap();
    if (snap && !force) {
      stage.innerHTML = snap;
      loaded = true;
      var desk = stage.querySelector(".abh-mystuff-desk");
      bindDesk(desk);
      markCurrent(desk);
      return;
    }
    stage.innerHTML = "<p>Loading picks…</p>";
    var body = new URLSearchParams();
    body.set("action", "abh_taste_row");
    body.set("nonce", nonce);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (!data || !data.success || !data.data || !data.data.html) {
        stage.innerHTML = "<p>Could not load picks.</p>";
        return;
      }
      stage.innerHTML = data.data.html;
      loaded = true;
      var desk = stage.querySelector(".abh-mystuff-desk");
      bindDesk(desk);
      markCurrent(desk);
      saveSnap(desk);
      topup(desk);
    }).catch(function () {
      stage.innerHTML = "<p>Could not load picks.</p>";
    });
  }
  window.abhOpenPicksModal = function () { open(false); };
  document.addEventListener("click", function (e) {
    var openBtn = e.target.closest("[data-abh-open-picks]");
    if (openBtn) {
      e.preventDefault();
      open(false);
      return;
    }
    if (e.target === modal || e.target.closest(".abh-picks-modal-close")) close();
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && !modal.hidden) close();
  });
})();
</script>
		<?php
	},
	45
);

