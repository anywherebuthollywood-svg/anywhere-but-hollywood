<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taste — what a member's own history says they will like next.
 *
 * The ranking is built only from what the member did on this site, strongest
 * signal first: a film they loved, a film they saw, a film added to the
 * library, a public comment on the film, and a private note kept against it.
 *
 * Seeing a film is a statement of taste even when it was not enjoyed. Someone
 * who sits through a film nobody has voted on is telling the row where to look,
 * and they are telling it louder than someone who sat through a famous one, so
 * the weight of a viewing rises with the obscurity of the film — see
 * abh_taste_obscurity() and abh_taste_watched_weight().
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
// Bumped whenever the payload gains or loses a field, or the ranking changes
// what it would send, so a row cached before the change is never served in the
// old shape. 26: a backfilled find now has to clear the catalog's relation gate,
// and ties in the seed order are broken by id instead of by the sort's whim.
define( 'ABH_TASTE_CACHE_VERSION', 48 );
// The pool is the whole catalog, so this ceiling is a guard against a runaway
// query rather than a sampling strategy: it truncates nothing at 473 films.
define( 'ABH_TASTE_MAX_POOL', 1200 );
define( 'ABH_TASTE_MAX_SEEDS', 6 );
// Two of those six seats are kept for films seen but never hearted — see
// abh_taste_seed_ids() for why weight alone is not enough.
define( 'ABH_TASTE_SEEN_SEEDS', 2 );
// A US picture keeps the benefit of a foreign co-producer only while it is
// still a discovery: 0.5 on the obscurity scale is a hundred votes.
define( 'ABH_TASTE_COPRO_OBSCURITY', 0.5 );
define( 'ABH_TASTE_MAX_TOPIC_FILMS', 40 );
define( 'ABH_TASTE_LIMIT_DEFAULT', 12 );

/**
 * The weights, in one place, so the knobs are readable rather than buried.
 *
 * Loving a film is the only explicit statement of taste. Everything else is
 * behaviour, and the loudest of those is a viewing: a member who sat through a
 * film has shown which shelf they reach for, and they have shown it whether or
 * not they enjoyed the film — where a saved film is only an intention, and an
 * intention is the cheapest thing a shelf can hold. So "saw it" outweighs
 * "saved it", and it is worth more the more obscure the film is (see
 * abh_taste_watched_weight()), because the obscure end of the catalog is where
 * taste has to be looked for. A note and a comment both say "this film mattered
 * to me", so they add to a positive weight and never turn one negative — writing
 * about a film you hated does not make you like it.
 *
 * Nothing here can produce a negative weight. The site dropped star scores, so
 * a member has no way to say they disliked a film beyond hiding it, and a
 * hidden film is excluded rather than scored down.
 */
function abh_taste_weights() {
	return array(
		'loved'           => 1.50,
		'watchlist'       => 0.50,
		'watched'         => 0.80,
		'watched_obscure' => 0.45,
		'comment'         => 0.25,
		'comment_max'     => 0.50,
		'rewatch'         => 0.12,
		'rewatch_max'     => 0.36,
		'note'            => 0.60,
		'note_bytes'      => 400,
		'topic'           => 0.60,
		'genre_topic'     => 1.20,
		'genre_overlap'   => 6.0,
		'genre_miss'      => 0.25,
		'topic_max'       => 4.0,
		'text_weight'     => 1.50,
		'tag_overlap'     => 6.0,
	);
}

/**
 * What "saw it" is worth for a film of this obscurity, before any note, comment
 * or rewatch is added.
 *
 * Two knobs, one line: the weight a viewing carries whatever the film, and the
 * extra it carries for a film at the far end of the obscurity scale. The top of
 * the range is deliberately below abh_taste_weights()['loved']: seeking out an
 * obscure film is strong evidence, but loving one is the member saying so.
 *
 * @param float $obscurity 0 for a film everyone has heard of, 1 for one nobody has.
 */
function abh_taste_watched_weight( $obscurity ) {
	$weights   = abh_taste_weights();
	$obscurity = max( 0.0, min( 1.0, (float) $obscurity ) );
	return (float) $weights['watched'] + ( (float) $weights['watched_obscure'] * $obscurity );
}

/**
 * The films the ranking is built from: six seats, two of them kept for films
 * the member saw but never hearted.
 *
 * Weight alone would not carry "saw it" far enough. A member with six hearts on
 * their shelf fills all six seats with loved films, so the films they sat
 * through without loving them — the ones that say where they go looking — would
 * never seed anything, and the obscurity weight would be spent on nobody. So
 * the strongest films in the seen-not-loved tier take two seats whatever the
 * hearts weigh, and the rest of the shelf — a love first, a film only saved
 * after that — fills the other four. A member with no hearts at all fills every
 * seat from the same tier; a member with nothing seen and unloved loses nothing.
 *
 * The order within each tier is the profile's own (weight, strongest first), so
 * the two seats go to the most obscure of the films that were only seen.
 *
 * @param array $profile As built by abh_taste_profile().
 * @param int   $slot    How far to walk down the shelf; 0 is the strongest
 *                       six, the order tests and a first visit expect.
 * @return int[] Post ids, strongest first.
 */
function abh_taste_seed_ids( $profile, $slot = 0 ) {
	$ordered = array_keys( (array) $profile['positives'] );
	$films   = isset( $profile['films'] ) ? (array) $profile['films'] : array();
	$rest    = array();
	$seen    = array();
	foreach ( $ordered as $id ) {
		$facts = isset( $films[ $id ] ) ? (array) $films[ $id ] : array();
		if ( empty( $facts['loved'] ) && ! empty( $facts['watched'] ) ) {
			$seen[] = (int) $id;
		} else {
			// A love, or a film only saved: the shelf's stated wishes.
			$rest[] = (int) $id;
		}
	}
	$seats = (int) ABH_TASTE_MAX_SEEDS;
	$slot  = max( 0, (int) $slot );
	if ( $slot > 0 ) {
		$loved_step = max( 1, $seats - (int) ABH_TASTE_SEEN_SEEDS );
		$seen_step  = max( 1, (int) ABH_TASTE_SEEN_SEEDS );
		$rest       = abh_taste_rotate_ids( $rest, $slot * $loved_step );
		$seen       = abh_taste_rotate_ids( $seen, $slot * $seen_step );
	}
	$picks = array_slice( $seen, 0, min( (int) ABH_TASTE_SEEN_SEEDS, count( $seen ), $seats ) );
	foreach ( $rest as $id ) {
		if ( count( $picks ) >= $seats ) {
			break;
		}
		$picks[] = $id;
	}
	// Seats still empty mean the shelf had fewer loves than seats: the films
	// behind the reserved two are the next best thing the member has.
	if ( count( $picks ) < $seats ) {
		foreach ( $seen as $id ) {
			if ( count( $picks ) >= $seats ) {
				break;
			}
			if ( ! in_array( $id, $picks, true ) ) {
				$picks[] = $id;
			}
		}
	}
	return $picks;
}

/**
 * Walk a list from a later starting film, wrapping around, so a later visit
 * does not keep asking the same six loves.
 *
 * @param int[] $ids
 * @param int   $slot
 * @return int[]
 */
function abh_taste_rotate_ids( $ids, $slot ) {
	$ids = array_values( (array) $ids );
	$n   = count( $ids );
	if ( $n < 2 ) {
		return $ids;
	}
	$shift = abs( (int) $slot ) % $n;
	if ( $shift < 1 ) {
		return $ids;
	}
	return array_merge( array_slice( $ids, $shift ), array_slice( $ids, 0, $shift ) );
}

/**
 * Seed window for this request. One value is held for the whole page load so
 * the catalog pass and the TMDB top-up agree, then the next visit walks on.
 *
 * @param int $user_id Member.
 */
function abh_taste_request_slot( $user_id ) {
	static $slots = array();
	$user_id      = (int) $user_id;
	if ( $user_id < 1 ) {
		return 0;
	}
	if ( ! isset( $slots[ $user_id ] ) ) {
		$slots[ $user_id ] = (int) get_user_meta( $user_id, 'abh_taste_seed_slot', true ) + 1;
	}
	return $slots[ $user_id ];
}

/**
 * Step the shelf window once per request, after a row has been shown.
 *
 * @param int   $user_id Member.
 * @param array $profile Taste profile.
 */
function abh_taste_advance_slot( $user_id, $profile ) {
	static $bumped = array();
	$user_id       = (int) $user_id;
	if ( $user_id < 1 || isset( $bumped[ $user_id ] ) ) {
		return;
	}
	$bumped[ $user_id ] = true;
	$n                  = max( 1, count( (array) ( isset( $profile['positives'] ) ? $profile['positives'] : array() ) ) );
	$slot               = ( (int) get_user_meta( $user_id, 'abh_taste_seed_slot', true ) + 1 ) % $n;
	update_user_meta( $user_id, 'abh_taste_seed_slot', $slot );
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
			// The rating column is still in the table and still holds what
			// members scored before the site dropped stars; the ranking no
			// longer reads it. Loving a film is a flag now.
			"SELECT id, tmdb_id, movie_post_id, loved, notes, watched FROM {$table} WHERE user_id = %d",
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
 * this member loved, saw, or saved. A note that says "a rainy Sunday giallo"
 * only contributes if "giallo" is a term some film they liked already carries —
 * so this reads their writing without inventing a dictionary of taste, and a
 * word the catalog has never heard of is ignored rather than misread.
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
 * @return array films, positives, topics, counts, signature.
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

	// One meta query for the whole shelf. The weight of a viewing is read off
	// the film's own vote count (see abh_taste_obscurity()), which is post meta,
	// so without this the loop below would run a query per film.
	$shelf_ids = array();
	foreach ( $rows as $row ) {
		if ( (int) $row['movie_post_id'] > 0 ) {
			$shelf_ids[] = (int) $row['movie_post_id'];
		}
	}
	if ( $shelf_ids ) {
		update_meta_cache( 'post', $shelf_ids );
	}

	foreach ( $rows as $row ) {
		$post_id = (int) $row['movie_post_id'];
		if ( $post_id < 1 && function_exists( 'abh_library_resolve_movie_post_id' ) ) {
			$post_id = (int) abh_library_resolve_movie_post_id( $row['tmdb_id'] );
		}
		if ( $post_id < 1 ) {
			continue;
		}
		$loved = ! empty( $row['loved'] );
		if ( $loved ) {
			$weight = (float) $weights['loved'];
			$source = 'loved';
		} elseif ( ! empty( $row['watched'] ) ) {
			// Seen and not loved still says which shelf this member reaches
			// for, and it says it loudest for the films almost nobody has
			// voted on. The obscurity is read once per film per request.
			$weight = abh_taste_watched_weight( abh_taste_obscurity( $post_id ) );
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
				$films[ $post_id ]['loved']  = $loved;
				$films[ $post_id ]['source'] = $source;
			}
			continue;
		}
		$films[ $post_id ] = array(
			'weight'   => round( $weight, 3 ),
			'loved'    => $loved,
			'source'   => $source,
			'watched'  => ! empty( $row['watched'] ),
			'comments' => $said,
			'notes'    => $note_len,
		);
	}

	// Everything a member can do here is a positive: the site has no star score
	// and no dislike, so a shelf can only say "this one" more or less strongly.
	$positives = array();
	$counts    = array( 'films' => count( $films ), 'loved' => 0, 'watchlist' => 0, 'watched' => 0, 'comments' => 0, 'notes' => 0 );
	foreach ( $films as $post_id => $facts ) {
		if ( ! empty( $facts['loved'] ) ) {
			$counts['loved']++;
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
		}
	}
	// Strongest first, and ties by the lower id — the tie-break the row itself
	// already uses. arsort() would leave the order among equals to the sort,
	// and PHP 7 does not sort stably: a shelf with sixty films at one weight
	// put four arbitrary ones in the seed seats, so a save that had nothing to
	// do with them reshuffled the seeds, every reason sentence, and the row.
	uksort(
		$positives,
		static function ( $left, $right ) use ( $positives ) {
			if ( abs( $positives[ $left ] - $positives[ $right ] ) > 0.0001 ) {
				return $positives[ $left ] > $positives[ $right ] ? -1 : 1;
			}
			return (int) $left <=> (int) $right;
		}
	);

	if ( $films ) {
		// One meta query for every film about to be fingerprinted, rather than
		// one per film per signal.
		update_meta_cache( 'post', array_keys( $films ) );
	}

	// Prose only counts for films the member gave weight to: a note on a film
	// they merely saved is not evidence of anything but curiosity.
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

/**
 * Distinctive genre this pick would pull the row into, or "other".
 *
 * Horror, science fiction and the rest are lanes; Drama is not, which is why a
 * row of six 1981 screamers all "because Fear No Evil" is a lane, not a mix.
 *
 * @param array $item Payload item.
 */
function abh_taste_item_lane( $item ) {
	$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
	if ( $id < 1 || ! function_exists( 'abh_movie_related_fingerprint' ) ) {
		return 'other';
	}
	$genres  = abh_movie_related_fp_set( abh_movie_related_fingerprint( $id ), 'genres' );
	$generic = abh_taste_generic_genres();
	foreach ( $genres as $genre => $unused ) {
		if ( ! isset( $generic[ $genre ] ) ) {
			return (string) $genre;
		}
	}
	return 'other';
}

/**
 * Reorder a row so it is not one seed, or one genre, six times.
 *
 * Seeds take turns first, the way abh_taste_rank() already mixed them, then
 * the first six seats keep at most two films of the same distinctive genre.
 * Extra horrors wait behind that window rather than filling every tile.
 *
 * @param array $items Payload items.
 * @param int   $visible Seats the member sees at once.
 * @return array
 */
function abh_taste_spread( $items, $visible = 6 ) {
	$items   = array_values( (array) $items );
	$visible = max( 1, (int) $visible );
	if ( count( $items ) < 2 ) {
		return $items;
	}
	$buckets = array();
	$order   = array();
	foreach ( $items as $item ) {
		$seed = is_array( $item ) && ! empty( $item['seed'] ) ? (string) (int) $item['seed'] : '0';
		if ( $seed === '0' && is_array( $item ) && ! empty( $item['reason'] ) ) {
			$seed = 'r:' . (string) $item['reason'];
		}
		if ( ! isset( $buckets[ $seed ] ) ) {
			$order[] = $seed;
			$buckets[ $seed ] = array();
		}
		$buckets[ $seed ][] = $item;
	}
	$round = array();
	$more  = true;
	while ( $more ) {
		$more = false;
		foreach ( $order as $seed ) {
			if ( ! $buckets[ $seed ] ) {
				continue;
			}
			$round[] = array_shift( $buckets[ $seed ] );
			$more    = true;
		}
	}

	$out  = array();
	$held = array();
	foreach ( $round as $item ) {
		if ( count( $out ) >= $visible ) {
			$out[] = $item;
			continue;
		}
		$seed_key = is_array( $item ) && ! empty( $item['seed'] ) ? (string) (int) $item['seed'] : '';
		if ( $seed_key === '' && is_array( $item ) && ! empty( $item['reason'] ) ) {
			$seed_key = 'r:' . (string) $item['reason'];
		}
		foreach ( $out as $seen ) {
			$have = is_array( $seen ) && ! empty( $seen['seed'] ) ? (string) (int) $seen['seed'] : '';
			if ( $have === '' && is_array( $seen ) && ! empty( $seen['reason'] ) ) {
				$have = 'r:' . (string) $seen['reason'];
			}
			if ( $seed_key !== '' && $seed_key === $have ) {
				$held[] = $item;
				continue 2;
			}
		}
		$lane  = abh_taste_item_lane( $item );
		$count = 0;
		foreach ( $out as $seen ) {
			if ( abh_taste_item_lane( $seen ) === $lane ) {
				$count++;
			}
		}
		if ( $count >= 2 ) {
			$held[] = $item;
			continue;
		}
		$out[] = $item;
	}
	// Held films are extras from seeds already on the row. Keep them behind
	// the visible seats so six neighbours of Stay as You Are cannot refill
	// the seats the unique-seed pass left empty.
	foreach ( $held as $item ) {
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

/**
 * Which of the films a row is holding are no longer picks?
 *
 * A snapshot is markup, not a query: it says what the row was when the tab last
 * saw it, and nothing tells a tab what the journal learned since. A film saved
 * to the Someday Stack from a phone, or from the second tab a member left open
 * on their desktop, leaves its tile standing — and the modal replays that
 * snapshot on the way back in, so a film already on a shelf came back as a
 * recommendation. The row sends the films it is showing, and the server names
 * the ones it would not send now, so the tab can let them go.
 *
 * A film whose page is gone is not answered here: that tile is minted on the
 * way through instead, which is the one case where the row keeps a film the
 * catalog no longer holds a page for.
 *
 * @param int   $user_id Member asking.
 * @param int[] $ids     Movie post ids the row is showing.
 * @return int[] The ids the row would not carry now.
 */
function abh_taste_stale_ids( $user_id, $ids ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$owned  = abh_taste_library_owned( $user_id );
	$hidden = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
	$stale  = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $stale[ $id ] ) ) {
			continue;
		}
		if ( isset( $hidden[ $id ] ) || abh_taste_item_is_owned( $id, $owned ) ) {
			$stale[ $id ] = $id;
			continue;
		}
		// The site's rules are read for a page that still exists. A film whose
		// page is gone keeps its tile, which is minted on the way through.
		if ( 'publish' === (string) get_post_status( $id ) && ! abh_taste_fits_site( $id ) ) {
			$stale[ $id ] = $id;
		}
	}
	return array_values( $stale );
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
 * this matches, so a love, a rewatch, a new note, or a newly published film is
 * never behind a stale list — no save hook has to remember to clear anything.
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
 * Whether the film was made by a Hollywood studio: a major production company,
 * in English or with no language recorded.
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

/**
 * Whether this film belongs in Picked for you: International, Independent, or Cult.
 *
 * Hollywood studio productions stay out even when a Cult checkbox or a UK
 * co-production would otherwise let them in. Staff categories still win for
 * everything else. If none are set, country, language, studio, and genre are
 * read from the film page so a catalog title without a checkbox can qualify.
 *
 * A foreign co-producer is not a passport on its own: a film whose origin
 * country is the United States and nothing else is an American picture, and the
 * partner countries around it are financing. Such a film qualifies the way any
 * other US picture does — on a category an editor set or on its keywords —
 * unless it is obscure enough that nobody has called it mainstream yet.
 */
/**
 * Wrestling cards, concert tapes and other event recordings are not movies
 * the row should recommend. A narrative film about wrestling still qualifies;
 * "Pro Wrestling" as a keyword, or an overview that says it was a promoted
 * event, is the Marigold Golden Garden shape.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_event_recording( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$blob = strtolower(
		get_the_title( $id ) . ' ' .
		(string) get_post_meta( $id, 'cf_keywords', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_overview', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_genres', true )
	);
	foreach ( array(
		'pro wrestling',
		'professional wrestling',
		'wrestling event',
		"women's wrestling",
		'joshi puroresu',
		'puroresu',
		'live concert',
		'concert recording',
		'stand-up special',
		'standup special',
		'comedy special',
	) as $needle ) {
		if ( $needle !== '' && strpos( $blob, $needle ) !== false ) {
			return true;
		}
	}
	return false;
}

function abh_taste_fits_site( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	if ( abh_taste_is_event_recording( $id ) ) {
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
	$lang      = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	// A US picture with a British co-producer is not world cinema. Majestic
	// Films put a little money into Dances With Wolves, the country list came
	// back GB and US, and the film walked in as British: the test below only
	// asks what is left once the US is taken out, so a partner in London or
	// Toronto passes for a passport. With the US among the countries, nobody
	// but the Anglophone co-producers beside it, and an English (or unrecorded)
	// language, the film has to earn its place on its keywords like a US one.
	if ( $foreign && ( $lang === '' || $lang === 'en' ) ) {
		$us = isset( $countries['US'] ) || isset( $countries['us'] )
			|| isset( $countries['united states'] ) || isset( $countries['united states of america'] );
		$rest = array_map( 'strtolower', array_map( 'strval', array_keys( $foreign ) ) );
		$anglophone = array(
			'gb', 'uk', 'ca', 'au', 'ie', 'nz',
			'united kingdom', 'great britain', 'england', 'scotland', 'wales',
			'canada', 'australia', 'ireland', 'new zealand',
		);
		if ( $us && ! array_diff( $rest, $anglophone ) ) {
			$foreign = array();
		}
	}
	// A US picture is a US picture, whatever money came with it. Dentsu and Big
	// Talk stand beside the US in Scott Pilgrim's country list, so the film
	// walked in as world cinema on a co-financing credit — and a studio picture
	// is the one thing a pick cannot be. The difference between a partner and a
	// passport is the origin country: when the US is the whole of it, the other
	// countries are financing rather than authorship, and the film is judged on
	// its keywords like any other American picture. The exception is a film
	// nobody has had the chance to call mainstream yet: under
	// ABH_TASTE_COPRO_OBSCURITY the credit still stands, because a discovery is
	// a discovery whatever paid for it.
	if ( $foreign && ( $lang === '' || $lang === 'en' ) ) {
		$origin = array_values(
			array_filter(
				array_map(
					'trim',
					preg_split( '/\s*,\s*/', strtolower( trim( (string) get_post_meta( $id, 'cf_origin_country', true ) ) ) )
				)
			)
		);
		$us_alone = 1 === count( $origin )
			&& in_array( $origin[0], array( 'us', 'united states', 'united states of america' ), true );
		if ( $us_alone && abh_taste_obscurity( $id ) < ABH_TASTE_COPRO_OBSCURITY ) {
			$foreign = array();
		}
	}
	if ( $foreign ) {
		return true;
	}
	if ( $lang !== '' && $lang !== 'en' ) {
		return true;
	}
	$blob = strtolower(
		(string) get_post_meta( $id, 'cf_genres', true ) . ' ' . (string) get_post_meta( $id, 'cf_keywords', true )
	);
	// Whole words: "Culture Clash" is a keyword on Dances With Wolves, and
	// "cult" sitting inside it was enough to pass a studio Western off as cult.
	foreach ( array( 'cult', 'exploitation', 'grindhouse', 'giallo', 'midnight movie', 'b movie', 'b-movie' ) as $needle ) {
		if ( preg_match( '/\b' . preg_quote( $needle, '/' ) . '\b/', $blob ) ) {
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

/**
 * Does the catalog file this film under Cult?
 *
 * The one lean signal worth trusting. A keyword is a guess — the same word that
 * let a studio Western in as cult — while a category is a judgement an editor
 * made and can be argued with. A film pulled in from TMDB has no terms yet,
 * which is why the backfill falls back to the lean of the seed that surfaced it.
 */
function abh_taste_is_cult( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! function_exists( 'abh_movie_core_category_slugs_for' ) ) {
		return false;
	}
	return in_array( 'cult', (array) abh_movie_core_category_slugs_for( $id ), true );
}

/**
 * How obscure a film is, from its TMDB vote count: 0 for a film everybody has
 * heard of, 1 for a film nobody has voted on at all.
 *
 * Votes are the only popularity reading the catalog keeps (cf_vote_count, saved
 * on every film fetched from TMDB — 1032 of the 1034 published films carry
 * one), and they are not linear: the gap between 3 votes and 30 is a bigger
 * change in obscurity than the gap between 3,000 and 30,000. So the reading is
 * logarithmic, and calibrated on this catalog: a quarter of the films sit under
 * 33 votes, the median is 144, and the top tenth is above 1,900. Ten thousand
 * votes is the top of the scale, where a film reads as mainstream rather than
 * obscure, which is also where a Hollywood picture would sit if it ever got
 * past abh_taste_fits_site().
 *
 * @param int $votes TMDB vote count.
 * @return float Between 0 and 1.
 */
function abh_taste_obscurity_for_votes( $votes ) {
	$votes = (int) $votes;
	if ( $votes < 1 ) {
		// No votes at all is as obscure as the scale goes: 10^0 is 1 vote, and
		// a film under that is a film with nothing recorded.
		return 1.0;
	}
	return max( 0.0, min( 1.0, 1.0 - ( log10( (float) $votes ) / 4.0 ) ) );
}

/**
 * The obscurity of a film in this catalog, cached for the request.
 *
 * A film with no vote count has no answer — it was never fetched from TMDB —
 * and the two candidate defaults are not equal: an editor filing a film under
 * Cult is evidence of obscurity by itself, while anything else is scored down
 * the middle rather than assumed famous.
 */
function abh_taste_obscurity( $id ) {
	static $known = array();
	$id = (int) $id;
	if ( $id < 1 ) {
		return 0.5;
	}
	if ( isset( $known[ $id ] ) ) {
		return $known[ $id ];
	}
	$votes = trim( (string) get_post_meta( $id, 'cf_vote_count', true ) );
	if ( $votes === '' || ! is_numeric( $votes ) ) {
		$known[ $id ] = abh_taste_is_cult( $id ) ? 0.7 : 0.5;
		return $known[ $id ];
	}
	$known[ $id ] = abh_taste_obscurity_for_votes( (int) $votes );
	return $known[ $id ];
}

/**
 * How much of the catalog is cult.
 *
 * The baseline a member's own share is read against: about one film in six. A
 * member whose shelf looks like the catalog is not leaning anywhere, so their
 * row should not swing on the difference. Held for the cache window because it
 * only moves when an editor files something, and the reading wants to be steady
 * between two rows built an hour apart.
 */
function abh_taste_catalog_cult_share() {
	$share = get_transient( 'abh_taste_cult_share' );
	if ( is_numeric( $share ) ) {
		return (float) $share;
	}
	$share = 0.5;
	$total = (int) wp_count_posts( 'movie' )->publish;
	$tax   = function_exists( 'abh_movie_category_taxonomy' ) ? abh_movie_category_taxonomy() : 'movie_category';
	$term  = $tax ? get_term_by( 'slug', 'cult', $tax ) : false;
	if ( $total > 0 && $term instanceof WP_Term ) {
		$share = max( 0.0, min( 1.0, (int) $term->count / $total ) );
	}
	set_transient( 'abh_taste_cult_share', $share, ABH_TASTE_CACHE_TTL );
	return (float) $share;
}

/**
 * The share of this member's row that should lean cult.
 *
 * Read off the films they gave most weight to — the top forty, the same slice
 * the topics are read from — and smoothed toward the catalog's own share with
 * four films of ballast, so a member with seven films on their shelf is not
 * filed as a cult obsessive on the strength of one midnight movie.
 *
 * Clamped to a quarter at each end. Someone who has never marked a cult film
 * still gets one in four, and someone who lives in them still gets three in
 * four, because a row that only agrees with a member has stopped showing them
 * anything. That clamp is the variety rule that replaces a hard half-and-half:
 * the mix follows the shelf, inside limits the site still recognises.
 *
 * @return float Between 0.25 and 0.75.
 */
function abh_taste_cult_ratio( $profile ) {
	$films = array();
	if ( isset( $profile['positives'] ) && is_array( $profile['positives'] ) ) {
		$films = array_slice( array_keys( $profile['positives'] ), 0, ABH_TASTE_MAX_TOPIC_FILMS );
	}
	// abh_taste_is_cult() reads the category terms of each of the forty films,
	// so they are primed together rather than one query apiece.
	if ( $films ) {
		_prime_post_caches( array_map( 'intval', $films ), true, false );
	}
	$cult = 0;
	foreach ( $films as $id ) {
		if ( abh_taste_is_cult( (int) $id ) ) {
			$cult++;
		}
	}
	$ballast = 4;
	$ratio   = ( $cult + $ballast * abh_taste_catalog_cult_share() ) / ( count( $films ) + $ballast );
	return max( 0.25, min( 0.75, $ratio ) );
}

/**
 * How many cult films are on this row already.
 *
 * @param array $items Payload items, as built by abh_taste_rank().
 */
function abh_taste_cult_in( $items ) {
	$cult = 0;
	foreach ( (array) $items as $item ) {
		if ( isset( $item['id'] ) && abh_taste_is_cult( (int) $item['id'] ) ) {
			$cult++;
		}
	}
	return $cult;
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
	// The gates below read film by film: abh_taste_fits_site() wants the
	// category terms of every candidate, and the writeup test wants the post
	// row. Both caches are primed together, in two queries rather than two per
	// film. The order is core's, and it is not the one the first line of this
	// comment suggests: _prime_post_caches( $ids, $terms, $meta ).
	_prime_post_caches( $ids, true, true );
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
 * a film they loved, a film they saw, a film they saved. The private note never
 * becomes a sentence — at most it moves a genre up, and the genre is named, not
 * the note.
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
 * Score films against the member's seeds.
 *
 * The one scorer both surfaces read: abh_taste_rank() builds the Picks row
 * from it, and Conjure asks it to break a tie between the films its mood
 * filters count as equally relevant. Each film is read as a fingerprint and
 * compared with the six seeds abh_taste_seed_ids() chose — the fingerprint
 * score, a nudge for a shared genre and a miss penalty when two films have
 * genres but none in common, all weighted by how strongly the member
 * committed to each seed — plus the topics they wrote about in a note or a
 * comment. Nothing is subtracted: the site has no star score and no dislike.
 *
 * A film that shares nothing with any seed, or scores below one, is left out
 * rather than ranked last, so a caller can read the answer as the films this
 * member's taste actually reaches.
 *
 * @param array $profile    As built by abh_taste_profile().
 * @param int[] $candidates Post ids to score.
 * @param int   $slot       Rotation slot, which chooses the seeds.
 * @param int[] $seed_ids   Seeds to score against instead of the slot's own.
 * @param array $pool       Fingerprints and document frequencies for the pool,
 *                          from abh_taste_pool_fingerprints(); rebuilt here
 *                          when it is not passed.
 * @return array post id => array( 'id', 'score', 'seed', 'topic', 'writeup' )
 */
function abh_taste_score_ids( $profile, $candidates, $slot = 0, $seed_ids = null, $pool = null ) {
	$ids = array();
	foreach ( (array) $candidates as $candidate_id ) {
		$candidate_id = (int) $candidate_id;
		if ( $candidate_id > 0 ) {
			$ids[ $candidate_id ] = $candidate_id;
		}
	}
	if ( ! $ids || empty( $profile['positives'] ) ) {
		return array();
	}
	// The fingerprint reads twelve meta keys per film, so they are primed
	// together rather than one query at a time — and the terms with them, in
	// core's order: _prime_post_caches( $ids, $terms, $meta ). The caller has
	// usually primed both already, and a primed id costs a cache read.
	_prime_post_caches( array_values( $ids ), true, true );

	$weights = abh_taste_weights();
	// Six films carry the ranking, two of them seen and never hearted, so the
	// seats are filled by abh_taste_seed_ids() rather than by weight alone.
	$seeds   = array();
	$source  = is_array( $seed_ids ) && $seed_ids ? $seed_ids : abh_taste_seed_ids( $profile, $slot );
	foreach ( $source as $seed_id ) {
		$seed_id = (int) $seed_id;
		if ( isset( $profile['positives'][ $seed_id ] ) ) {
			$seeds[ $seed_id ] = (float) $profile['positives'][ $seed_id ];
		}
	}
	if ( ! $seeds ) {
		return array();
	}

	// Every seed window reads the same pool, and the row walks up to six of
	// them; rebuilding each candidate's fingerprint and the document-frequency
	// table per window was most of the row's CPU. abh_taste_rank() builds the
	// pair once and hands it in.
	if ( is_array( $pool ) && isset( $pool['fingerprints'], $pool['df'], $pool['corpus'] ) ) {
		$fingerprints = $pool['fingerprints'];
		$df           = $pool['df'];
		$corpus       = $pool['corpus'];
	} else {
		$fingerprints = array();
		foreach ( $ids as $id ) {
			$fingerprints[ $id ] = abh_movie_related_fingerprint( $id );
		}
		$df     = abh_movie_related_df( $fingerprints );
		$corpus = count( $fingerprints );
	}
	$seed_fp   = array();
	$seed_tags = array();
	$union     = array( 'genres' => array(), 'people' => array(), 'countries' => array(), 'collection' => array() );
	foreach ( array_keys( $seeds ) as $seed_id ) {
		$seed_fp[ (int) $seed_id ] = abh_movie_related_fingerprint( (int) $seed_id );
		$seed_tags                += abh_taste_tag_ids( (int) $seed_id );
		foreach ( array_keys( $union ) as $kind ) {
			$union[ $kind ] += abh_movie_related_fp_set( $seed_fp[ (int) $seed_id ], $kind );
		}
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
		if ( ! $linked && $seed_tags && abh_taste_tag_set_count( $seed_tags, abh_taste_tag_ids( (int) $id ) ) > 0 ) {
			$linked = true;
		}
		if ( ! $linked ) {
			continue;
		}

		$score     = 0.0;
		$best      = 0.0;
		$best_seed = 0;
		foreach ( $seed_fp as $seed_id => $seed_print ) {
			$tags = abh_taste_shared_tags( (int) $seed_id, (int) $id );
			if ( ! abh_taste_pair_relates( (int) $seed_id, (int) $id, $seed_print, $fp ) ) {
				continue;
			}
			$affinity = abh_movie_related_affinity( $seed_print, $fp, $df, $corpus );
			$value    = (float) $affinity['score'];
			if ( $value < 1 ) {
				$value = 1.0;
			}
			if ( $tags > 0 ) {
				$value += $tags * (float) $weights['tag_overlap'];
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
		$scored[ (int) $id ] = array(
			'id'      => (int) $id,
			'score'   => $score,
			'seed'    => $best_seed,
			'topic'   => $topic,
			'writeup' => abh_taste_has_writeup( $id ),
		);
	}
	return $scored;
}

/**
 * Fingerprints and document frequencies for a whole candidate pool.
 *
 * Both are read by abh_taste_score_ids(), which the row calls once per seed
 * window, and both depend on the pool and nothing else. Building them once and
 * passing them back is what keeps a thin shelf from reading twelve meta keys per
 * film six times over.
 *
 * @param int[] $ids Candidate ids.
 * @return array{fingerprints: array, df: array, corpus: int}
 */
function abh_taste_pool_fingerprints( $ids ) {
	$fingerprints = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$fingerprints[ $id ] = abh_movie_related_fingerprint( $id );
		}
	}
	return array(
		'fingerprints' => $fingerprints,
		'df'           => abh_movie_related_df( $fingerprints ),
		'corpus'       => count( $fingerprints ),
	);
}

/**
 * Rank the pool against the member's strongest films.
 *
 * Each candidate is scored against the seeds with the same fingerprint score a
 * film page uses, weighted by how strongly the member committed to each seed:
 * loved first, then seen, then only saved (see abh_taste_weights()). A seed
 * that was merely seen still pulls, and one seen in the obscure end of the
 * catalog pulls hardest of all. The seeds are chosen by abh_taste_seed_ids(),
 * which keeps two of its six seats for films seen and never hearted.
 *
 * Nothing is subtracted. The site has no star score and no dislike, so a shelf
 * is a list of films a member chose, and the only way to say "not this one" is
 * to take the film off the shelf — which keeps it out of the pool rather than
 * pushing its neighbours down.
 *
 * The pool includes films with no writeup (see abh_taste_candidates()); when two
 * films score exactly the same the one with a writeup to read comes first. The
 * scoring itself is abh_taste_score_ids(), which Conjure reads as well, so both
 * surfaces agree about what this member likes.
 *
 * @return array ranked items, already in the payload shape.
 */
function abh_taste_rank( $profile, $limit, $slot = 0 ) {
	$limit = max( 1, (int) $limit );
	if ( empty( $profile['positives'] ) ) {
		return array();
	}
	$candidates = abh_taste_candidates( $profile['films'] );
	if ( ! $candidates ) {
		return array();
	}
	// One read of the pool, shared by every seed window below.
	$pool   = abh_taste_pool_fingerprints( $candidates );
	$scored = abh_taste_score_ids( $profile, $candidates, $slot, null, $pool );
	$used   = array();
	foreach ( abh_taste_seed_ids( $profile, $slot ) as $seed_id ) {
		$used[ (int) $seed_id ] = true;
	}
	// Rank is asked for three times the row. Extra seed windows are only to
	// fill empty seats, not to hunt seventy-two neighbours.
	$seed_hits = array();
	foreach ( $scored as $row ) {
		if ( ! empty( $row['seed'] ) ) {
			$seed_hits[ (int) $row['seed'] ] = true;
		}
	}
	$fill_to = 6;
	// The window is six films so the row does not read as one favourite. When
	// that window has too few neighbours, walk the next loves rather than
	// pile on more neighbours of the one seed that relates widely.
	for ( $wave = 1; $wave < 6 && count( $seed_hits ) < $fill_to; $wave++ ) {
		$batch = array();
		foreach ( abh_taste_seed_ids( $profile, $slot + $wave ) as $seed_id ) {
			$seed_id = (int) $seed_id;
			if ( $seed_id < 1 || isset( $used[ $seed_id ] ) ) {
				continue;
			}
			$used[ $seed_id ] = true;
			$batch[]          = $seed_id;
		}
		if ( ! $batch ) {
			continue;
		}
		foreach ( abh_taste_score_ids( $profile, $candidates, $slot, $batch, $pool ) as $id => $row ) {
			if ( ! isset( $scored[ $id ] ) || (float) $row['score'] > (float) $scored[ $id ]['score'] ) {
				$scored[ $id ] = $row;
			}
			if ( ! empty( $row['seed'] ) ) {
				$seed_hits[ (int) $row['seed'] ] = true;
			}
		}
	}
	$scored = array_values( $scored );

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
	$taken = array();
	while ( count( $mixed ) < $limit && $buckets ) {
		$progress = false;
		foreach ( $buckets as $seed_id => $queue ) {
			if ( ! $queue ) {
				unset( $buckets[ $seed_id ] );
				continue;
			}
			$have = isset( $taken[ $seed_id ] ) ? (int) $taken[ $seed_id ] : 0;
			if ( $have >= 2 ) {
				unset( $buckets[ $seed_id ] );
				continue;
			}
			$mixed[] = array_shift( $buckets[ $seed_id ] );
			$taken[ $seed_id ] = $have + 1;
			$progress          = true;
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
		$item    = abh_taste_item_payload( $row['id'], $row['score'], $reasons, (int) $row['seed'] );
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
function abh_taste_item_payload( $id, $score, $reasons, $seed = 0 ) {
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
	$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $id, 'cf_trailer_key', true ) );
	return array(
		'id'      => $id,
		'title'   => $title,
		'year'    => (string) $label['year'],
		'tmdb'    => $tmdb,
		'trailer' => $trailer,
		'url'     => (string) get_permalink( $id ),
		'poster'    => $poster,
		'synopsis'  => $synopsis,
		// Whether the page opens onto a writeup or onto the pressings. A public
		// fact about the film, so the app can label the link honestly.
		'writeup' => abh_taste_has_writeup( $id ),
		'score'   => (int) round( (float) $score ),
		'reason'  => $reasons ? (string) $reasons[0] : '',
		'reasons' => $reasons,
		'seed'    => (int) $seed,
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
 * a love saved a second ago is never behind a stale list and no save hook has
 * to remember to clear it.
 */
function abh_taste_recommend( $user_id, $limit = ABH_TASTE_LIMIT_DEFAULT, $fresh = false, $allow_tmdb = false ) {
	$user_id = (int) $user_id;
	$limit   = max( 1, min( 48, (int) $limit ) );
	$blank   = array(
		'items'   => array(),
		'signals' => array( 'films' => 0, 'loved' => 0, 'watchlist' => 0, 'watched' => 0, 'comments' => 0, 'notes' => 0 ),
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
	$slot    = abh_taste_request_slot( $user_id );
	$key     = abh_taste_cache_key( $user_id, $slot );
	$owned   = abh_taste_library_owned( $user_id );
	$hidden  = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
	if ( $hidden ) {
		// The hidden list is turned into TMDB ids below, one film at a time, and
		// a member who has dismissed a few hundred picks has a few hundred
		// films here: the rows and their meta are primed in one go.
		_prime_post_caches( array_map( 'intval', array_keys( $hidden ) ), false, true );
	}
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
	if ( is_array( $cached ) && ! empty( $cached['items'] ) ) {
		// The filter below tests the pool film by film; prime it once.
		abh_taste_prime_pool( $cached['items'] );
	}
	$items  = array();
	if ( ! $fresh && is_array( $cached ) && isset( $cached['sig'], $cached['items'] ) && $cached['sig'] === $profile['signature'] ) {
		foreach ( (array) $cached['items'] as $item ) {
			if ( $keep( $item ) ) {
				$items[] = $item;
			}
		}
		if ( count( $items ) >= $limit || ( ! $allow_tmdb && count( $items ) >= 6 ) ) {
			// The row the tab now holds is this slot's, and the refill that
			// follows reads its spill.
			abh_taste_hold_slot( $user_id, $slot );
			abh_taste_advance_slot( $user_id, $profile );
			return array(
				'items'   => array_slice( $items, 0, $limit ),
				'signals' => $profile['counts'],
				'basis'   => isset( $cached['basis'] ) ? (string) $cached['basis'] : 'none',
				'cached'  => true,
			);
		}
	}

	// How much of the row should lean cult, read off the member's own shelf.
	$ratio  = ( $allow_tmdb || count( $items ) < $limit ) ? abh_taste_cult_ratio( $profile ) : 0.5;
	$ranked = array();
	if ( count( $items ) < $limit ) {
		// Three times the row, so the mix can reach past a run of one flavour:
		// the films a shelf is short of are usually there, just below the cut,
		// and a row of thirty-six is no reason to look at only thirty-six films.
		// Three because the clamp asks for three quarters of a row of cult for a
		// member whose catalog is mostly prestige, and a minority flavour needs
		// the depth to be found.
		foreach ( abh_taste_rank( $profile, $limit * 3, $slot ) as $item ) {
			if ( $keep( $item ) ) {
				$ranked[] = $item;
			}
		}
		$items = abh_taste_mix( $ranked, $limit, $ratio );
	}
	// A row can be full and still be short of a flavour. The seats the mix could
	// not fill from the catalog are filled from TMDB, and the row makes room for
	// them out of the flavour it has too much of — the mix is what the member's
	// own shelf asked for, not a garnish on the end of a row that ignored it.
	$short_cult = $allow_tmdb ? (int) round( $ratio * $limit ) - abh_taste_cult_in( $items ) : 0;
	if ( $allow_tmdb && ( count( $items ) < $limit || $short_cult > 0 ) ) {
		$have = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['id'] ) ) {
				$have[ (int) $item['id'] ] = true;
			}
		}
		// Empty seats first: they cost the row nothing. Only a row that is
		// already full trades a film it has for one in the right flavour.
		$want  = count( $items ) < $limit ? $limit - count( $items ) : $short_cult;
		$found = array();
		foreach ( abh_taste_tmdb_backfill( $profile, $user_id, $have, $want, min( $short_cult, $want ), $slot ) as $item ) {
			if ( $keep( $item ) ) {
				$found[] = $item;
			}
		}
		if ( $found ) {
			$over = count( $items ) + count( $found ) - $limit;
			if ( $over > 0 ) {
				$items = abh_taste_make_room( $items, $over, $short_cult > 0 );
			}
			$items = array_merge( $items, $found );
		}
	}
	// The ranked films the mix trimmed ride behind the row: they are what the
	// cache hands out when a member asks for more, and a film left out of the
	// mix is not the same as a film rejected.
	if ( $ranked ) {
		$items = array_merge( $items, $ranked );
	}
	$items = abh_taste_spread( abh_taste_unique_items( $items ) );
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
	// The row the tab now holds is this slot's, and the refill that follows
	// reads the films below its visible tiles out of this transient.
	abh_taste_hold_slot( $user_id, $slot );
	abh_taste_advance_slot( $user_id, $profile );
	return array(
		'items'   => array_slice( $items, 0, $limit ),
		'signals' => $profile['counts'],
		'basis'   => $basis,
		'cached'  => false,
	);
}

function abh_taste_movie_tmdb( $id ) {
	static $known = array();
	$id = (int) $id;
	if ( $id < 1 ) {
		return '';
	}
	if ( isset( $known[ $id ] ) ) {
		return $known[ $id ];
	}
	$tmdb = (string) get_post_meta( $id, 'cf_tmdb_id', true );
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
	}
	if ( $tmdb !== '' ) {
		$known[ $id ] = $tmdb;
		return $known[ $id ];
	}
	$slug = (string) get_post_field( 'post_name', $id );
	$known[ $id ] = preg_match( '/^([0-9]+)(?:-[0-9]+)?$/', $slug, $m ) ? $m[1] : '';
	return $known[ $id ];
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

/**
 * Cult or prestige, for mixing what TMDB sends in.
 *
 * Compose offers the same two words as a lean on the suggestion list, and
 * abh_claude_suggestion_rank() reads prestige as "no cult marker", so the two
 * agree: cult is a marker, prestige is its absence.
 *
 * The film's own marker is read off the TMDB payload, with the vocabulary the
 * catalog already uses to decide the Cult category
 * (abh_tmdb_guess_category_slugs()) rather than off terms, because a film
 * pulled in by a pick has no writeup and so no categories yet. That test alone
 * is thin: TMDB keywords name a midnight movie about as often as they name its
 * lead actor, so a payload with no marker falls back to the lean of the seed
 * that surfaced it — the film the member loved, which the catalog has already
 * judged. A prestige seed with a cult-keyword find still counts as cult: the
 * film's own marker wins over where it was found.
 *
 * @param array  $details   TMDB movie payload, with `keywords` appended.
 * @param string $seed_lean 'cult' or 'prestige', the seed's verdict.
 * @return string 'cult' or 'prestige'.
 */
function abh_taste_tmdb_lean( $details, $seed_lean = '' ) {
	$fallback = $seed_lean === 'cult' ? 'cult' : 'prestige';
	if ( ! is_array( $details ) || ! function_exists( 'abh_tmdb_keyword_names' ) ) {
		return $fallback;
	}
	$words = abh_tmdb_keyword_names( $details );
	if ( ! $words ) {
		return $fallback;
	}
	foreach ( array( 'cult film', 'cult classic', 'midnight movie', 'exploitation', 'grindhouse', 'giallo', 'camp', 'b movie', 'b-movie' ) as $needle ) {
		if ( in_array( $needle, $words, true ) ) {
			return 'cult';
		}
	}
	return $fallback;
}

/**
 * Which flavour the batch is owed next.
 *
 * Each side is measured against the places it should have taken by now, and the
 * one further behind goes next: an even split gives strict alternation, and a
 * quarter of cult gives one cult film to every three prestige ones, wherever in
 * the row they fall. A dead heat goes to cult at an even split and to prestige
 * below it, so an even batch still opens on cult the way it always has while a
 * lopsided one does not round itself up.
 *
 * @param int   $cult       Cult films placed so far.
 * @param int   $prestige   Prestige films placed so far.
 * @param float $cult_ratio Share of the batch that should lean cult.
 * @return string 'cult' or 'prestige'.
 */
function abh_taste_lean_behind( $cult, $prestige, $cult_ratio ) {
	$places        = $cult + $prestige + 1;
	$cult_owed     = $cult_ratio * $places - $cult;
	$prestige_owed = ( 1 - $cult_ratio ) * $places - $prestige;
	if ( abs( $cult_owed - $prestige_owed ) < 0.0001 ) {
		return $cult_ratio >= 0.5 ? 'cult' : 'prestige';
	}
	return $cult_owed > $prestige_owed ? 'cult' : 'prestige';
}

/**
 * Cult, prestige, cult, prestige … so a batch reads as a mix rather than one
 * run of each flavour.
 *
 * The order follows the share asked for rather than an even split: a row being
 * topped up for a member whose shelf is mostly prestige should not open on the
 * one midnight movie found for it and then run the rest in a block. Whichever
 * side runs out, the other fills what is left.
 *
 * @param array $found      lean => items, in discovery order.
 * @param int   $need       How many to return.
 * @param float $cult_ratio Share of the batch that should lean cult.
 * @return array
 */
function abh_taste_interleave( $found, $need, $cult_ratio = 0.5 ) {
	$need       = max( 0, (int) $need );
	$cult_ratio = max( 0.0, min( 1.0, (float) $cult_ratio ) );
	$out        = array();
	$cult       = 0;
	while ( count( $out ) < $need ) {
		$have_cult     = ! empty( $found['cult'] );
		$have_prestige = ! empty( $found['prestige'] );
		if ( ! $have_cult && ! $have_prestige ) {
			break;
		}
		$lean = 'prestige';
		if ( $have_cult && ( ! $have_prestige || 'cult' === abh_taste_lean_behind( $cult, count( $out ) - $cult, $cult_ratio ) ) ) {
			$lean = 'cult';
		}
		$out[] = array_shift( $found[ $lean ] );
		if ( 'cult' === $lean ) {
			$cult++;
		}
	}
	return $out;
}

/**
 * Take a row's worth of ranked films, held to the member's mix.
 *
 * The ranking answers "more like the films they love" and knows nothing about
 * flavour, which is why a member's row comes back nearly all cult or nearly all
 * prestige for no better reason than how the fingerprints fell. So the seats are
 * counted as the row is built: a share reserved for cult, the rest for prestige,
 * score order inside each. Whichever side runs out of films first, the other
 * takes the empty seats — the mix trims the row's flavour, never its length.
 *
 * @param array $items      Ranked items, best first.
 * @param int   $limit      Row length.
 * @param float $cult_ratio Share of the row that should lean cult.
 * @return array
 */
function abh_taste_mix( $items, $limit, $cult_ratio ) {
	$items = is_array( $items ) ? array_values( $items ) : array();
	$limit = max( 0, (int) $limit );
	if ( $limit < 1 || ! $items ) {
		return array();
	}
	$cult_ratio = max( 0.0, min( 1.0, (float) $cult_ratio ) );
	$cult_seats = (int) round( $cult_ratio * $limit );
	$seats      = array( 'cult' => $cult_seats, 'prestige' => $limit - $cult_seats );
	$taken      = array( 'cult' => 0, 'prestige' => 0 );
	$keep       = array();
	$spare      = array();
	foreach ( $items as $at => $item ) {
		$id   = isset( $item['id'] ) ? (int) $item['id'] : 0;
		$lean = abh_taste_is_cult( $id ) ? 'cult' : 'prestige';
		if ( $taken[ $lean ] < $seats[ $lean ] ) {
			$keep[ $at ] = $item;
			$taken[ $lean ]++;
		} else {
			$spare[ $at ] = $item;
		}
	}
	foreach ( $spare as $at => $item ) {
		if ( count( $keep ) >= $limit ) {
			break;
		}
		$keep[ $at ] = $item;
	}
	ksort( $keep );
	return array_slice( array_values( $keep ), 0, $limit );
}

/**
 * Drop films from the end of a row, from the flavour the row has too much of.
 *
 * The weakest titles give way, but only the ones on the wrong side of the mix:
 * a row being topped up with cult films should lose prestige for them rather
 * than lose cult films it already had. If the row is somehow all one flavour and
 * that flavour is the short one, the tail goes anyway — a shorter row is worse
 * than an imperfect mix, and the caller only asks for this to make room.
 *
 * @param array $items      Row items, best first.
 * @param int   $over       How many to drop.
 * @param bool  $short_cult Whether the row is short of cult.
 * @return array
 */
function abh_taste_make_room( $items, $over, $short_cult ) {
	$items = array_values( (array) $items );
	$over  = max( 0, (int) $over );
	if ( $over < 1 || ! $items ) {
		return $items;
	}
	$drop = array();
	$last = count( $items ) - 1;
	for ( $at = $last; $at >= 0 && count( $drop ) < $over; $at-- ) {
		$id = isset( $items[ $at ]['id'] ) ? (int) $items[ $at ]['id'] : 0;
		if ( abh_taste_is_cult( $id ) === (bool) $short_cult ) {
			continue;
		}
		$drop[ $at ] = true;
	}
	for ( $at = $last; $at >= 0 && count( $drop ) < $over; $at-- ) {
		$drop[ $at ] = true;
	}
	$out = array();
	foreach ( $items as $at => $item ) {
		if ( ! isset( $drop[ $at ] ) ) {
			$out[] = $item;
		}
	}
	return $out;
}

/**
 * Genres too common to count as a relationship on their own.
 *
 * Drama plus Thriller is how Pi (1998) became a neighbour of Maria Full of
 * Grace: two films that share a mood word, not a film-maker. Horror, science
 * fiction, animation and the rest still count — those are a reason to look.
 * Fantasy does not: it is how a Troma marriage comedy and Valhalla Rising
 * both arrived from Truly Madly Deeply.
 *
 * @return array<string,true>
 */
function abh_taste_generic_genres() {
	return array(
		'drama'     => true,
		'thriller'  => true,
		'comedy'    => true,
		'romance'   => true,
		'action'    => true,
		'adventure' => true,
		'history'   => true,
		'family'    => true,
		'mystery'   => true,
		'crime'     => true,
		'music'     => true,
		'tv movie'  => true,
		'fantasy'   => true,
	);
}

/**
 * Animation next to live action, or a documentary next to a feature, is not a
 * neighbour even when the leftover genres overlap.
 *
 * @param array $left  Genre set.
 * @param array $right Genre set.
 */
function abh_taste_genre_clash( $left, $right ) {
	foreach ( array( 'animation', 'documentary' ) as $genre ) {
		if ( isset( $left[ $genre ] ) !== isset( $right[ $genre ] ) ) {
			return true;
		}
	}
	// Sci-fi, horror and western are the spine of a pick: Solaris is not a
	// neighbour of Three Colors: Red because they share Mystery.
	foreach ( array( 'science fiction', 'sci-fi', 'horror', 'western' ) as $genre ) {
		if ( isset( $left[ $genre ] ) !== isset( $right[ $genre ] ) ) {
			return true;
		}
	}
	// A war film and a comedy sharing "History" is how Downfall arrived from
	// Nezura 1964: one is a kaiju send-up, the other is a bunker drama.
	if ( ( isset( $left['war'] ) && isset( $right['comedy'] ) ) || ( isset( $right['war'] ) && isset( $left['comedy'] ) ) ) {
		return true;
	}
	// Timecrimes is not a neighbour of Three Crazy Jerks II: both are
	// science fiction, one is a German office farce, and "time travel" is
	// a keyword, not a film-maker.
	if ( isset( $left['comedy'] ) !== isset( $right['comedy'] ) ) {
		foreach ( array( 'science fiction', 'sci-fi', 'horror', 'western' ) as $genre ) {
			if ( isset( $left[ $genre ] ) && isset( $right[ $genre ] ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * Shared genre that is not Drama/Thriller/Comedy/Romance/Action/Adventure.
 *
 * @param array $left  Genre set.
 * @param array $right Genre set.
 */
function abh_taste_distinct_genre_overlap( $left, $right ) {
	if ( ! $left || ! $right ) {
		return false;
	}
	$generic = abh_taste_generic_genres();
	foreach ( $left as $genre => $unused ) {
		if ( isset( $right[ $genre ] ) && ! isset( $generic[ $genre ] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * First-billed names only: a shared extra is not a reason to recommend.
 *
 * @param array $fingerprint Related fingerprint.
 * @return array<string,true>
 */
function abh_taste_lead_set( $fingerprint ) {
	$cast = abh_movie_related_fp_set( $fingerprint, 'cast' );
	if ( ! $cast ) {
		return array();
	}
	return array_slice( $cast, 0, 3, true );
}

/**
 * Conjure vibe pills on a film. Raw TMDB keywords (businessman, village) stay
 * off this list: two of those is how Uzumaki sat next to The Road Home.
 *
 * @param int $post_id Movie post ID.
 * @return array<string,true>
 */
function abh_taste_tag_ids( $post_id ) {
	$post_id = (int) $post_id;
	static $cache = array();
	if ( isset( $cache[ $post_id ] ) ) {
		return $cache[ $post_id ];
	}
	$vibes = abh_taste_vibe_tag_ids();
	$ids   = array();
	if ( $post_id > 0 && $vibes && function_exists( 'abh_conjure_pills_for_post' ) ) {
		foreach ( abh_conjure_pills_for_post( $post_id ) as $pill ) {
			$id = isset( $pill['id'] ) ? (string) $pill['id'] : '';
			if ( $id !== '' && isset( $vibes[ $id ] ) ) {
				$ids[ $id ] = true;
			}
		}
	}
	if ( $post_id > 0 && function_exists( 'abh_conjure_editorial_terms' ) ) {
		foreach ( abh_conjure_editorial_terms( $post_id ) as $term ) {
			$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $term ) : sanitize_title( (string) $term );
			if ( $id !== '' ) {
				$ids[ $id ] = true;
			}
		}
	}
	$cache[ $post_id ] = $ids;
	return $ids;
}

/**
 * Staff-written match tags on a film, as pill ids.
 *
 * @param int $post_id Movie post ID.
 * @return array<string,true>
 */
function abh_taste_editorial_tag_ids( $post_id ) {
	$ids = array();
	if ( $post_id < 1 || ! function_exists( 'abh_conjure_editorial_terms' ) ) {
		return $ids;
	}
	foreach ( abh_conjure_editorial_terms( (int) $post_id ) as $term ) {
		$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $term ) : sanitize_title( (string) $term );
		if ( $id !== '' ) {
			$ids[ $id ] = true;
		}
	}
	return $ids;
}

function abh_taste_tag_set_count( $left, $right ) {
	if ( ! $left || ! $right ) {
		return 0;
	}
	return count( array_intersect_key( $left, $right ) );
}

function abh_taste_shared_tags( $seed_id, $other_id ) {
	return abh_taste_tag_set_count( abh_taste_tag_ids( (int) $seed_id ), abh_taste_tag_ids( (int) $other_id ) );
}

/**
 * Which model writes match-tag suggestions. DeepSeek first; Claude if that
 * key is the only one on the site.
 *
 * @return string deepseek|claude|''
 */
function abh_taste_match_tag_provider() {
	if ( function_exists( 'abh_deepseek_api_key' ) && abh_deepseek_api_key() !== '' ) {
		return 'deepseek';
	}
	if ( function_exists( 'abh_claude_api_key' ) && abh_claude_api_key() !== '' ) {
		return 'claude';
	}
	return '';
}

/**
 * @return bool
 */
function abh_taste_match_tag_ready() {
	return abh_taste_match_tag_provider() !== '' && function_exists( 'abh_claude_message' );
}

/**
 * One film as the model sees it.
 *
 * @param int $id Movie post ID.
 * @return string
 */
function abh_taste_match_tag_film_card( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return '';
	}
	$label = function_exists( 'abh_claude_movie_label_parts' )
		? abh_claude_movie_label_parts( $id )
		: array( 'title' => get_the_title( $id ), 'year' => (string) get_post_meta( $id, 'cf_release_year', true ) );
	$name  = trim( (string) $label['title'] );
	if ( $name === '' ) {
		$name = get_the_title( $id );
	}
	if ( (string) $label['year'] !== '' ) {
		$name .= ' (' . $label['year'] . ')';
	}
	$pills = array();
	if ( function_exists( 'abh_conjure_pills_for_post' ) ) {
		foreach ( abh_conjure_pills_for_post( $id ) as $pill ) {
			if ( ! empty( $pill['label'] ) ) {
				$pills[] = (string) $pill['label'];
			}
		}
	}
	$lines   = array();
	$lines[] = $name;
	$lines[] = 'Genres: ' . (string) get_post_meta( $id, 'cf_genres', true );
	$lines[] = 'Countries: ' . (string) get_post_meta( $id, 'cf_production_countries', true );
	$lines[] = 'Pills: ' . ( $pills ? implode( ', ', $pills ) : '(none)' );
	$ed      = (string) get_post_meta( $id, 'cf_match_tags', true );
	$lines[] = 'Staff match tags: ' . ( trim( $ed ) !== '' ? trim( $ed ) : '(none)' );
	$lines[] = 'Overview: ' . wp_trim_words( wp_strip_all_tags( (string) get_post_meta( $id, 'cf_overview', true ) ), 90, '…' );
	$lines[] = 'Keywords: ' . wp_trim_words( (string) get_post_meta( $id, 'cf_keywords', true ), 40, '…' );
	return implode( "\n", $lines );
}

/**
 * Conjure vibe labels the model may reuse.
 *
 * @return string[]
 */
function abh_taste_known_match_labels() {
	$labels = array();
	if ( function_exists( 'abh_conjure_vibe_needles' ) && function_exists( 'abh_conjure_flavor_label' ) ) {
		foreach ( abh_conjure_vibe_needles() as $needle ) {
			$label = abh_conjure_flavor_label( $needle );
			if ( $label !== '' ) {
				$labels[ $label ] = true;
			}
		}
	}
	$labels['New life somewhere else'] = true;
	$out = array_keys( $labels );
	sort( $out, SORT_NATURAL | SORT_FLAG_CASE );
	return $out;
}

/**
 * @param string $text Model output.
 * @return array{tags:string[],why:string}
 */
function abh_taste_parse_match_tag_reply( $text ) {
	$text = trim( (string) $text );
	$tags = array();
	$why  = '';
	$json = '';
	if ( preg_match( '/\{.*\}/s', $text, $match ) ) {
		$json = $match[0];
	}
	$data = $json !== '' ? json_decode( $json, true ) : null;
	if ( is_array( $data ) ) {
		$why = isset( $data['why'] ) ? sanitize_text_field( (string) $data['why'] ) : '';
		$raw = isset( $data['tags'] ) ? $data['tags'] : array();
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\n,;]+/', $raw );
		}
		foreach ( (array) $raw as $tag ) {
			$tag = trim( wp_strip_all_tags( (string) $tag ) );
			if ( $tag !== '' ) {
				$tags[] = $tag;
			}
		}
	}
	return array(
		'tags' => array_values( array_unique( $tags ) ),
		'why'  => $why,
	);
}

/**
 * Drop suggestions that are weak mood words, not a neighbour.
 *
 * @param string[] $tags
 * @return string[]
 */
function abh_taste_filter_suggested_match_tags( $tags ) {
	$weak = function_exists( 'abh_taste_weak_vibe_ids' ) ? abh_taste_weak_vibe_ids() : array();
	$out  = array();
	foreach ( (array) $tags as $tag ) {
		$tag = trim( (string) $tag );
		if ( $tag === '' || strlen( $tag ) > 48 ) {
			continue;
		}
		$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $tag ) : sanitize_title( $tag );
		if ( $id !== '' && isset( $weak[ $id ] ) ) {
			continue;
		}
		$out[] = $tag;
	}
	return array_values( array_unique( $out ) );
}

/**
 * Ask the model for match tags. Does not write them.
 *
 * @param int $movie_id Film on Compose.
 * @param int $other_id Optional film to tie it to.
 * @return array|WP_Error {tags, why, provider}
 */
function abh_taste_request_match_tags( $movie_id, $other_id = 0 ) {
	$movie_id = (int) $movie_id;
	$other_id = (int) $other_id;
	if ( $movie_id < 1 ) {
		return new WP_Error( 'abh_taste_tags', 'Open a movie on Compose first.' );
	}
	$provider = abh_taste_match_tag_provider();
	if ( $provider === '' || ! function_exists( 'abh_claude_message' ) ) {
		return new WP_Error( 'abh_taste_tags_key', 'Add a DeepSeek or Anthropic API key under Settings → Writeup drafts.' );
	}
	$here  = abh_taste_match_tag_film_card( $movie_id );
	$known = implode( ', ', array_slice( abh_taste_known_match_labels(), 0, 80 ) );
	$system = 'You suggest match tags for Anywhere But Hollywood Picks. Tags are how two films become neighbours. Prefer an existing vibe label from the list. A short private label is allowed when two films share a specific rhyme that is not on the list (example: a woman stranded in a foreign city starting over). Never use generic mood words: memory, nostalgia, food, cooking, restaurant, occult, possession, body horror, black comedy, space opera, coming of age, escape, revenge. Never tie a comedy to a straight horror, sci-fi, or western. Never invent people or quotes. Reply with JSON only: {"tags":["..."],"why":"one sentence"}. Use an empty tags array if they should not be neighbours.';
	if ( $other_id > 0 && $other_id !== $movie_id ) {
		$user = "Existing vibe labels:\n" . $known . "\n\nFilm A:\n" . $here . "\n\nFilm B:\n" . abh_taste_match_tag_film_card( $other_id ) . "\n\nIf they are true neighbours, propose 1 to 3 tags both should carry. If not, return no tags.";
	} else {
		$user = "Existing vibe labels:\n" . $known . "\n\nFilm:\n" . $here . "\n\nPropose 1 to 3 match tags that would help Picks find true neighbours of this film.";
	}
	$model = $provider === 'deepseek' && function_exists( 'abh_deepseek_model' ) ? abh_deepseek_model() : '';
	$text  = abh_claude_message( $system, $user, 400, false, $model, 'match tags', $provider );
	if ( is_wp_error( $text ) ) {
		return $text;
	}
	$parsed = abh_taste_parse_match_tag_reply( $text );
	$parsed['tags']     = abh_taste_filter_suggested_match_tags( $parsed['tags'] );
	$parsed['provider'] = $provider;
	return $parsed;
}

/**
 * Catalog movies an editor can tie this film to.
 *
 * @param string $query
 * @param int    $exclude_id
 * @return array<int,array{id:int,title:string,year:string}>
 */
function abh_taste_match_tag_search_movies( $query, $exclude_id = 0 ) {
	$query = trim( (string) $query );
	if ( strlen( $query ) < 2 ) {
		return array();
	}
	$found = get_posts(
		array(
			'post_type'        => 'movie',
			'post_status'      => 'publish',
			's'                => $query,
			'posts_per_page'   => 8,
			'post__not_in'     => array( (int) $exclude_id ),
			'no_found_rows'    => true,
			'suppress_filters' => true,
		)
	);
	$out = array();
	foreach ( $found as $post ) {
		$label = function_exists( 'abh_claude_movie_label_parts' )
			? abh_claude_movie_label_parts( $post->ID )
			: array( 'title' => $post->post_title, 'year' => '' );
		$out[] = array(
			'id'    => (int) $post->ID,
			'title' => (string) $label['title'],
			'year'  => (string) $label['year'],
		);
	}
	return $out;
}

/**
 * Pill ids that are a Conjure vibe (kaiju, giallo, found footage, …), not a
 * leftover TMDB keyword.
 *
 * @return array<string,true>
 */
function abh_taste_vibe_tag_ids() {
	static $set = null;
	if ( is_array( $set ) ) {
		return $set;
	}
	$set = array();
	$add = static function ( $term ) use ( &$set ) {
		$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $term ) : sanitize_title( (string) $term );
		if ( $id !== '' ) {
			$set[ $id ] = true;
		}
	};
	if ( function_exists( 'abh_conjure_vibe_needles' ) ) {
		foreach ( abh_conjure_vibe_needles() as $needle ) {
			$add( $needle );
		}
	}
	if ( function_exists( 'abh_conjure_overlap_clusters' ) ) {
		foreach ( array_keys( abh_conjure_overlap_clusters() ) as $cluster ) {
			$add( $cluster );
		}
	}
	return $set;
}

/**
 * Setting and mood words that are real Conjure pills but not a reason two
 * films belong together. "Memory" put a Portuguese ghost documentary next to
 * A Summer Story; "village" is not even a vibe, and is filtered earlier.
 *
 * @return array<string,true>
 */
function abh_taste_weak_vibe_ids() {
	static $set = null;
	if ( is_array( $set ) ) {
		return $set;
	}
	$set  = array();
	$weak = array(
		'memory', 'nostalgia', 'homecoming', 'dream', 'identity', 'amnesia',
		'childhood', 'teenage', 'old age', 'coming of age', 'summer that never ends',
		'escape', 'revenge', 'prison', 'high school', 'friendship', 'holiday',
		'rain', 'snow', 'blizzard', 'forest', 'woods', 'mountain', 'ocean',
		'desert', 'island', 'jungle', 'rural', 'small town',
		'apartment', 'elevator', 'hotel', 'motel', 'cabin',
		'train', 'railway', 'boat', 'ship',
		'food', 'cooking', 'restaurant',
		'cat', 'dog', 'horse', 'crow', 'raven', 'owl', 'snake', 'rat', 'insect',
		'tokyo', 'paris', 'rome', 'berlin', 'hong kong',
		'wedding', 'funeral', 'christmas', 'new year', 'halloween', 'easter',
		'jazz', 'vacation', 'resort',
		'journalist', 'photographer', 'painter', 'writer', 'poet',
		'past', 'grief', 'rural', 'summer',
		'opera', 'space opera', 'football', 'ballet',
		'black comedy', 'dark comedy', 'black-comedy bruise',
		'body horror', 'body-horror itch',
		'occult', 'possession', 'exorcism', 'occult paperwork',
	);
	foreach ( $weak as $term ) {
		$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $term ) : sanitize_title( $term );
		if ( $id !== '' ) {
			$set[ $id ] = true;
		}
	}
	if ( function_exists( 'abh_conjure_overlap_clusters' ) ) {
		foreach ( array_keys( abh_conjure_overlap_clusters() ) as $cluster ) {
			$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $cluster ) : sanitize_title( (string) $cluster );
			if ( $id !== '' ) {
				$set[ $id ] = true;
			}
		}
	}
	return $set;
}

/**
 * Modes specific enough that one shared pill is a real neighbour.
 *
 * Coming of age is not on this list: that label is "Summer that never ends",
 * which is how Smooth Talk pulled both Haruhi Suzumiya and Wood Job.
 *
 * @return array<string,true>
 */
function abh_taste_signature_vibe_ids() {
	static $set = null;
	if ( is_array( $set ) ) {
		return $set;
	}
	$set   = array();
	$modes = array(
		'giallo', 'kaiju', 'found footage', 'folk horror', 'cosmic horror',
		'grindhouse', 'cyberpunk', 'spaghetti western', 'wuxia', 'samurai',
		'film noir', 'neo-noir', 'silent film', 'stop motion',
		'mockumentary', 'peplum', 'sword and sandal', 'slow cinema',
		'vampire', 'werewolf', 'zombie', 'slasher',
		'time travel', 'mecha', 'cannibal', 'witchcraft',
		'new life somewhere else', 'fish out of water',
		'anthology', 'giallo gloves', 'city-stomping kaiju', 'found-footage fever',
	);
	foreach ( $modes as $term ) {
		$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $term ) : sanitize_title( $term );
		if ( $id !== '' ) {
			$set[ $id ] = true;
		}
	}
	return $set;
}

/**
 * Shared Conjure vibes, used as a neighbour when fingerprints are mute.
 *
 * One strong vibe (giallo, kaiju, found footage) is enough. Two weaker vibes
 * can still count. A single "memory" or two leftover keywords cannot.
 *
 * @param int $seed_id  Seed movie.
 * @param int $other_id Candidate movie.
 */
function abh_taste_tags_relate( $seed_id, $other_id ) {
	$left  = abh_taste_tag_ids( (int) $seed_id );
	$right = abh_taste_tag_ids( (int) $other_id );
	if ( ! $left || ! $right ) {
		return false;
	}
	$weak      = abh_taste_weak_vibe_ids();
	$signature = abh_taste_signature_vibe_ids();
	$vibes     = 0;
	$signed    = 0;
	foreach ( $left as $id => $unused ) {
		if ( ! isset( $right[ $id ] ) ) {
			continue;
		}
		if ( isset( $weak[ $id ] ) ) {
			continue;
		}
		$vibes++;
		if ( isset( $signature[ $id ] ) ) {
			$signed++;
		}
	}
	return $signed >= 1 || $vibes >= 2;
}

/**
 * Neighbour for a pick: Conjure tags, or the fingerprint gate.
 *
 * @param int   $seed_id  Seed movie.
 * @param int   $other_id Candidate movie.
 * @param array $seed_fp  Seed fingerprint.
 * @param array $other_fp Candidate fingerprint.
 */
function abh_taste_spine_genres() {
	return array(
		'horror'           => true,
		'science fiction'  => true,
		'sci-fi'           => true,
		'western'          => true,
	);
}

/**
 * True when the only distinctive genres in common are horror/sci-fi/western.
 *
 * That is The Beyond next to At the Meeting with Joyous Death: both Horror,
 * Italy, eight years apart, and nothing else. A Fulci neighbour needs a
 * shared mode (giallo, zombie) or a shared film-maker, not the genre word.
 *
 * @param array $left  Genre set.
 * @param array $right Genre set.
 */
function abh_taste_spine_only_overlap( $left, $right ) {
	$generic = abh_taste_generic_genres();
	$spine   = abh_taste_spine_genres();
	$shared  = array();
	foreach ( (array) $left as $genre => $unused ) {
		if ( isset( $right[ $genre ] ) && ! isset( $generic[ $genre ] ) ) {
			$shared[ $genre ] = true;
		}
	}
	if ( ! $shared ) {
		return false;
	}
	foreach ( $shared as $genre => $unused ) {
		if ( ! isset( $spine[ $genre ] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * A porn parody or spoof is not a neighbour of the film it is sending up,
 * which is Flesh Gordon arriving from Star Trek III on "space opera".
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_parody( $id ) {
	static $cache = array();
	$id           = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}
	$blob = strtolower(
		(string) get_post_meta( $id, 'cf_keywords', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_overview', true ) . ' ' .
		get_the_title( $id )
	);
	$hit = false;
	foreach ( array( 'porn parody', 'parody', 'spoof' ) as $needle ) {
		if ( strpos( $blob, $needle ) !== false ) {
			$hit = true;
			break;
		}
	}
	$cache[ $id ] = $hit;
	return $hit;
}

function abh_taste_pair_relates( $seed_id, $other_id, $seed_fp, $other_fp ) {
	$seed_genres  = abh_movie_related_fp_set( $seed_fp, 'genres' );
	$other_genres = abh_movie_related_fp_set( $other_fp, 'genres' );
	if ( abh_taste_genre_clash( $seed_genres, $other_genres ) ) {
		return false;
	}
	if ( abh_taste_is_parody( $seed_id ) !== abh_taste_is_parody( $other_id ) ) {
		return false;
	}
	$ed_left  = abh_taste_editorial_tag_ids( $seed_id );
	$ed_right = abh_taste_editorial_tag_ids( $other_id );
	$all_left  = abh_taste_tag_ids( $seed_id );
	$all_right = abh_taste_tag_ids( $other_id );
	// An editor who put the same match tag on both films, or a known vibe on
	// one and the same label on the other, is asking for the neighbour.
	if ( ( $ed_left && $all_right && array_intersect_key( $ed_left, $all_right ) )
		|| ( $ed_right && $all_left && array_intersect_key( $ed_right, $all_left ) ) ) {
		return true;
	}
	$tags  = abh_taste_tags_relate( $seed_id, $other_id );
	$films = abh_taste_films_relate( $seed_fp, $other_fp );
	if ( ! $tags && ! $films ) {
		return false;
	}
	if ( $tags && $seed_genres && $other_genres && abh_movie_related_set_count( $seed_genres, $other_genres ) < 1 ) {
		return false;
	}
	if ( abh_taste_spine_only_overlap( $seed_genres, $other_genres ) ) {
		$people = abh_movie_related_set_count(
			abh_movie_related_fp_set( $seed_fp, 'people' ),
			abh_movie_related_fp_set( $other_fp, 'people' )
		);
		$signed     = 0;
		$weak       = abh_taste_weak_vibe_ids();
		$sig        = abh_taste_signature_vibe_ids();
		$other_tags = abh_taste_tag_ids( $other_id );
		foreach ( abh_taste_tag_ids( $seed_id ) as $tid => $unused ) {
			if ( isset( $other_tags[ $tid ] ) && isset( $sig[ $tid ] ) && ! isset( $weak[ $tid ] ) ) {
				$signed++;
			}
		}
		if ( $people < 1 && $signed < 1 ) {
			return false;
		}
	}
	$gap = function_exists( 'abh_movie_related_year_gap' )
		? abh_movie_related_year_gap(
			isset( $seed_fp['year'] ) ? (int) $seed_fp['year'] : 0,
			isset( $other_fp['year'] ) ? (int) $other_fp['year'] : 0
		)
		: 0;
	// A zombie pill is not a neighbour across seventy-five years: White Zombie
	// (1932) next to Planet Terror (2007). Shared people or a collection can
	// still cross that gap; a tag cannot.
	if ( $gap > 30 ) {
		$crew = abh_movie_related_set_count(
			abh_movie_related_fp_set( $seed_fp, 'directors' ),
			abh_movie_related_fp_set( $other_fp, 'directors' )
		) + abh_movie_related_set_count(
			abh_movie_related_fp_set( $seed_fp, 'writers' ),
			abh_movie_related_fp_set( $other_fp, 'writers' )
		) + abh_movie_related_set_count(
			abh_movie_related_fp_set( $seed_fp, 'people' ),
			abh_movie_related_fp_set( $other_fp, 'people' )
		) + abh_movie_related_set_count(
			abh_movie_related_fp_set( $seed_fp, 'collection' ),
			abh_movie_related_fp_set( $other_fp, 'collection' )
		);
		if ( $crew < 1 ) {
			return false;
		}
	}
	return true;
}

/**
 * Is this pair close enough to say "because you loved X"?
 *
 * The film-page related row still uses a looser gate (two genres, or any shared
 * credit). Picks cannot: that sentence is a claim about the member's taste, and
 * TMDB's similar-list plus two generic genres is how Unforgiven sat next to Pi.
 *
 * A neighbour here is a shared collection or film-maker, a shared lead, a
 * composer/cinematographer with some other overlap, or a distinctive genre
 * (Horror, Science Fiction, …) in a close era. Animation does not sit next to
 * live action, and a 1922 film does not pull a 2000 teen comedy.
 *
 * @param array $seed  Seed fingerprint.
 * @param array $other Candidate fingerprint.
 */
function abh_taste_films_relate( $seed, $other ) {
	if ( ! is_array( $seed ) || ! is_array( $other ) ) {
		return false;
	}
	if ( ! function_exists( 'abh_movie_related_set_count' ) ) {
		return false;
	}
	$collection = abh_movie_related_set_count(
		abh_movie_related_fp_set( $seed, 'collection' ),
		abh_movie_related_fp_set( $other, 'collection' )
	);
	if ( $collection > 0 ) {
		return true;
	}
	$directors = abh_movie_related_set_count(
		abh_movie_related_fp_set( $seed, 'directors' ),
		abh_movie_related_fp_set( $other, 'directors' )
	);
	$writers = abh_movie_related_set_count(
		abh_movie_related_fp_set( $seed, 'writers' ),
		abh_movie_related_fp_set( $other, 'writers' )
	);
	if ( $directors > 0 || $writers > 0 ) {
		return true;
	}

	$seed_genres  = abh_movie_related_fp_set( $seed, 'genres' );
	$other_genres = abh_movie_related_fp_set( $other, 'genres' );
	if ( abh_taste_genre_clash( $seed_genres, $other_genres ) ) {
		return false;
	}

	$leads = abh_movie_related_set_count( abh_taste_lead_set( $seed ), abh_taste_lead_set( $other ) );
	$genres = abh_movie_related_set_count( $seed_genres, $other_genres );
	$gap    = function_exists( 'abh_movie_related_year_gap' )
		? abh_movie_related_year_gap(
			isset( $seed['year'] ) ? (int) $seed['year'] : 0,
			isset( $other['year'] ) ? (int) $other['year'] : 0
		)
		: 1000;

	if ( $leads > 0 && ( $genres > 0 || $gap <= 25 ) ) {
		return true;
	}

	$distinct = abh_taste_distinct_genre_overlap( $seed_genres, $other_genres );
	$music    = abh_movie_related_set_count(
		abh_movie_related_fp_set( $seed, 'music' ),
		abh_movie_related_fp_set( $other, 'music' )
	);
	$camera   = abh_movie_related_set_count(
		abh_movie_related_fp_set( $seed, 'cinematography' ),
		abh_movie_related_fp_set( $other, 'cinematography' )
	);
	// Morricone on two Italian dramas is how Stay as You Are filled a whole
	// row. A composer or DP is a neighbour only with a distinctive genre,
	// not Drama/Romance plus a famous name.
	if ( ( $music > 0 || $camera > 0 ) && $distinct && $gap <= 20 ) {
		return true;
	}
	$source_countries = function_exists( 'abh_movie_related_country_match_set' )
		? abh_movie_related_country_match_set( abh_movie_related_fp_set( $seed, 'countries' ) )
		: array();
	$countries        = $source_countries
		? abh_movie_related_set_count( $source_countries, abh_movie_related_fp_set( $other, 'countries' ) )
		: 0;

	if ( $distinct && $gap <= 15 ) {
		return true;
	}
	if ( $distinct && $countries > 0 && $gap <= 20 ) {
		return true;
	}

	return false;
}

/**
 * Is this TMDB find a neighbour of the seed that surfaced it?
 *
 * The backfill asks TMDB what is similar to a seed, and TMDB's answer is a
 * guess. The find is then minted and dressed in the seed's own sentence —
 * "Because you loved Waitress (2007)" — which is a claim about the member's
 * taste, so it has to pass abh_taste_films_relate(), not only TMDB's list.
 *
 * @param int   $seed_id  The member's film the batch was drawn from.
 * @param int   $movie_id The minted catalog page for the find.
 * @param array $seed_fp  The seed's fingerprint, when the caller already has it.
 */
function abh_taste_backfill_relates( $seed_id, $movie_id, $seed_fp = array() ) {
	$seed_id  = (int) $seed_id;
	$movie_id = (int) $movie_id;
	if ( $seed_id < 1 || $movie_id < 1 ) {
		return false;
	}
	if ( ! function_exists( 'abh_movie_related_fingerprint' ) ) {
		return false;
	}
	$seed = is_array( $seed_fp ) && $seed_fp ? $seed_fp : abh_movie_related_fingerprint( $seed_id );
	return abh_taste_pair_relates( $seed_id, $movie_id, $seed, abh_movie_related_fingerprint( $movie_id ) );
}

/**
 * Films from TMDB, to top a row up when the catalog cannot fill it.
 *
 * Two things keep the batch from reading as one long film. A seed may only
 * supply so many before the next one gets its turn — the catalog's own row is
 * mixed the same way, because the failure that looks like "no variety" is a row
 * filled from two of a member's favourites. And the lean is interleaved, so cult
 * and prestige are mixed down the row rather than arriving in blocks.
 *
 * The caller also says which flavour the row is short of, and that moves two
 * things: the queue opens on the seeds of that flavour, since the lists are read
 * in order and the payload budget runs out from the bottom, and those seeds are
 * allowed more films each, so a row short of cult is not filled evenly by the
 * seeds the catalog already called prestige. It is a pull, not a promise — a
 * similar list is whatever TMDB has, and a film's flavour is not known until its
 * payload is read. A batch that cannot find the flavour comes back mixed as it
 * is rather than short, and the row's length is never traded for its mix.
 *
 * @param array      $profile   Member's taste profile.
 * @param int        $user_id   Member.
 * @param array      $have_ids  Films already on the row, to keep off it.
 * @param int        $need      How many films are missing.
 * @param int|null   $want_cult How many of them should lean cult, if they can;
 *                              null for no preference.
 * @return array Items, cult and prestige mixed.
 */
function abh_taste_tmdb_backfill( $profile, $user_id, $have_ids, $need, $want_cult = null, $slot = 0 ) {
	$need      = max( 0, (int) $need );
	$want_cult = null === $want_cult ? null : max( 0, min( $need, (int) $want_cult ) );
	if (
		$need < 1
		|| ! function_exists( 'abh_beyond_tmdb_similar_rows' )
		|| ! function_exists( 'abh_ensure_movie_page_from_tmdb' )
		|| ! function_exists( 'abh_tmdb_movie_payload' )
	) {
		return array();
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
	// Skipping a hidden film by its TMDB id, before any payload is fetched,
	// keeps the search allowance for films that could actually be taken: a
	// member who has dismissed a couple of hundred picks would otherwise walk
	// their own hidden list on every refill and come back with nothing new.
	$skip_tmdb = isset( $owned['tmdbs'] ) ? $owned['tmdbs'] : array();
	foreach ( array_keys( $skip ) as $skip_id ) {
		$skip_tmdb_id = abh_taste_movie_tmdb( (int) $skip_id );
		if ( $skip_tmdb_id !== '' ) {
			$skip_tmdb[ $skip_tmdb_id ] = $skip_tmdb_id;
		}
	}
	$seeds = array();
	$seen  = array();
	$waves = $need > 2 ? 2 : 1;
	for ( $w = 0; $w < $waves; $w++ ) {
		foreach ( abh_taste_seed_ids( $profile, $slot + $w ) as $seed_id ) {
			$seed_id = (int) $seed_id;
			if ( $seed_id < 1 || isset( $seen[ $seed_id ] ) ) {
				continue;
			}
			$seen[ $seed_id ] = true;
			$seeds[]          = $seed_id;
		}
	}
	// The relation gate below reads twelve meta keys of the seed and of every
	// film TMDB offers. Priming the seeds costs one query for the batch; the
	// fingerprints themselves are held in $seed_fp, one per seed, so a batch of
	// forty finds does not read its seeds forty times.
	if ( $seeds ) {
		update_meta_cache( 'post', $seeds );
	}
	$seed_fp = array();

	// Each seed is already judged by the catalog, so its Cult category is the
	// one lean signal that is reliable this far upstream. A seed with no
	// categories yet counts as prestige until an editor marks it.
	$seed_leans = array( 'cult' => array(), 'prestige' => array() );
	foreach ( $seeds as $seed_id ) {
		$lean = abh_taste_is_cult( (int) $seed_id ) ? 'cult' : 'prestige';
		$seed_leans[ $lean ][] = array( (int) $seed_id, $lean );
	}
	$lean_counts = array( 'cult' => count( $seed_leans['cult'] ), 'prestige' => count( $seed_leans['prestige'] ) );
	// Alternate the seeds, so the batch opens on both flavours instead of
	// running through one member's cult favourites and then their prestige
	// ones — and open on the flavour the row is short of, because the lists are
	// read in this order and the payload budget runs out from the bottom.
	$order = null === $want_cult || $want_cult * 2 >= $need
		? array( 'cult', 'prestige' )
		: array( 'prestige', 'cult' );
	$queue = array();
	while ( $seed_leans['cult'] || $seed_leans['prestige'] ) {
		foreach ( $order as $lean ) {
			if ( $seed_leans[ $lean ] ) {
				$queue[] = array_shift( $seed_leans[ $lean ] );
			}
		}
	}

	// How many films one seed may supply before the next gets its go. The
	// catalog's own row is mixed the same way, a film from each seed in turn.
	// The seeds of the flavour the row is short of get a larger allowance: the
	// target is split among the seeds that can actually meet it, where an even
	// share would spend the batch on seeds whose films are the wrong flavour.
	$share   = max( 1, min( 2, (int) ceil( $need / max( 1, count( $queue ) ) ) ) );
	$cap_for = static function ( $lean ) use ( $share, $need, $want_cult, $lean_counts ) {
		if ( null === $want_cult || empty( $lean_counts[ $lean ] ) ) {
			return $share;
		}
		$want = 'cult' === $lean ? $want_cult : $need - $want_cult;
		if ( $want < 1 ) {
			return $share;
		}
		return max( $share, (int) ceil( $want / $lean_counts[ $lean ] ) );
	};
	$given = array();
	$later = array();
	// One payload per candidate is one TMDB read, and each is cached for twelve
	// hours, so a refill costs mostly cache hits once a film has been looked at.
	// The allowance reaches deeper than the row is short because a find that
	// fails the relation gate is paid for and returns nothing: TMDB's lists are
	// guesses, and a batch that lands one in three still has to fill the row.
	$budget = ( $need + 6 ) * 2;
	$picked = array( 'cult' => array(), 'prestige' => array() );
	$total  = static function () use ( &$picked ) {
		return count( $picked['cult'] ) + count( $picked['prestige'] );
	};
	$take   = static function ( $row, $seed_id, $seed_lean ) use ( &$picked, &$given, &$skip, &$skip_tmdb, &$budget, &$seed_fp, $profile, $owned, $need, $total ) {
		$tid = isset( $row['id'] ) ? (string) (int) $row['id'] : '';
		if ( $tid === '' || isset( $skip_tmdb[ $tid ] ) ) {
			return;
		}
		if ( isset( $given[ (int) $seed_id ] ) && $given[ (int) $seed_id ] >= 2 ) {
			return;
		}
		// Marked before anything is spent on it, so a candidate that fails here
		// is not walked again by the second pass.
		$skip_tmdb[ $tid ] = $tid;
		if ( $budget < 1 || $total() >= $need ) {
			return;
		}
		$budget--;
		$post_id = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $tid ) : 0;
		$details = null;
		if ( $post_id < 1 ) {
			$details = abh_tmdb_movie_payload( $tid );
			if ( ! is_array( $details ) ) {
				return;
			}
			$post_id = abh_ensure_movie_page_from_tmdb( $tid );
		}
		if ( $post_id < 1 || isset( $skip[ $post_id ] ) ) {
			return;
		}
		if ( ! abh_taste_page_has_face( $post_id ) || ! abh_taste_fits_site( $post_id ) ) {
			return;
		}
		if ( abh_taste_item_is_owned( $post_id, $owned ) ) {
			return;
		}
		// TMDB says the film is similar; the catalog's own test says whether it
		// is a neighbour. Without this a tile can carry a favourite's name over
		// a film that shares nothing with it but a genre, which is the one thing
		// a recommendation may not do.
		if ( ! isset( $seed_fp[ $seed_id ] ) ) {
			$seed_fp[ $seed_id ] = abh_movie_related_fingerprint( (int) $seed_id );
		}
		if ( ! abh_taste_backfill_relates( $seed_id, $post_id, $seed_fp[ $seed_id ] ) ) {
			return;
		}
		// Said the way a catalog pick says it: the same helper, the same wording.
		// A backfilled film should not stand out as the vague one, and naming the
		// seed is also what makes a row leaning on one favourite visible.
		$facts = isset( $profile['films'][ $seed_id ] ) ? (array) $profile['films'][ $seed_id ] : array( 'loved' => 1 );
		$label = function_exists( 'abh_claude_movie_label_parts' )
			? abh_claude_movie_label_parts( (int) $seed_id )
			: array( 'title' => get_the_title( (int) $seed_id ), 'year' => '' );
		$name  = trim( (string) $label['title'] );
		if ( $name === '' ) {
			$name = get_the_title( (int) $seed_id );
		}
		if ( (string) $label['year'] !== '' ) {
			$name .= ' (' . $label['year'] . ')';
		}
		$item = abh_taste_item_payload( $post_id, 1, array( abh_taste_reason_for( $facts, $name ) ), (int) $seed_id );
		if ( ! $item ) {
			return;
		}
		$lean = is_array( $details )
			? abh_taste_tmdb_lean( $details, $seed_lean )
			: ( abh_taste_is_cult( $post_id ) ? 'cult' : ( $seed_lean ? $seed_lean : 'prestige' ) );
		$picked[ $lean ][] = $item;
		$given[ (int) $seed_id ] = ( isset( $given[ (int) $seed_id ] ) ? $given[ (int) $seed_id ] : 0 ) + 1;
		$skip[ $post_id ]        = true;
	};
	// Variety first, a full row second: the first pass holds every seed to its
	// share, and a second pass lifts the share for whatever is still missing.
	for ( $pass = 0; $pass < 1 && $total() < $need && $budget > 0; $pass++ ) {
		foreach ( $queue as $queued ) {
			list( $seed_id, $seed_lean ) = $queued;
			$allowance = 0 === $pass ? $cap_for( $seed_lean ) : $need;
			if ( $total() >= $need || $budget < 1 ) {
				break;
			}
			if ( isset( $given[ $seed_id ] ) && $given[ $seed_id ] >= $allowance ) {
				continue;
			}
			$tmdb = abh_taste_movie_tmdb( (int) $seed_id );
			if ( $tmdb === '' ) {
				continue;
			}
			foreach ( abh_beyond_tmdb_similar_rows( $tmdb, 1 ) as $row ) {
				if ( $total() >= $need || $budget < 1 ) {
					break;
				}
				if ( isset( $given[ $seed_id ] ) && $given[ $seed_id ] >= $allowance ) {
					break;
				}
				if ( abh_taste_tmdb_row_fits( $row ) ) {
					$take( $row, $seed_id, $seed_lean );
				} else {
					// An English-language film from America is the last thing
					// taken, and not held to a seed's share: the row is
					// already short by the time this list is reached.
					$later[] = array( $row, $seed_id, $seed_lean );
				}
			}
		}
	}
	foreach ( $later as $pending ) {
		if ( $total() >= $need || $budget < 1 ) {
			break;
		}
		$take( $pending[0], $pending[1], $pending[2] );
	}
	// Mixed in the proportions that were actually found: a batch that came back
	// three cult to five prestige should read that way down the row, rather than
	// opening on a block of one flavour it could not sustain.
	$found = $total();
	return abh_taste_interleave( $picked, $need, $found > 0 ? count( $picked['cult'] ) / $found : 0.5 );
}

/**
 * The transient name for a member's row. The version is in the name so a change
 * to the payload shape expires every old entry at once.
 */
function abh_taste_cache_key( $user_id, $slot = 0 ) {
	return 'abh_taste_u' . ABH_TASTE_CACHE_VERSION . '_' . (int) $user_id . '_s' . (int) $slot;
}

/**
 * Drop the cached row. Nothing has to call this — the signature check already
 * catches every change — but a test or a debug page may want a clean read.
 */
function abh_taste_forget( $user_id = 0 ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id > 0 ) {
		// Both keys: the slot this request would build, and the slot the row a
		// tab is holding was built for.
		delete_transient( abh_taste_cache_key( $user_id, abh_taste_request_slot( $user_id ) ) );
		delete_transient( abh_taste_cache_key( $user_id, (int) get_user_meta( $user_id, 'abh_taste_row_slot', true ) ) );
	}
}

/**
 * Remember which slot the row a tab is holding was built for.
 *
 * The slot steps once per request, so the refill that follows a row asks under
 * a key that has never been written: the row on screen is the previous slot's,
 * and the twelve films below its visible tiles are the cheapest answer a
 * refill can have. Recording the slot is what lets abh_taste_cached_replacements()
 * find them. Written only when it has moved, so a cached row costs no query.
 */
function abh_taste_hold_slot( $user_id, $slot ) {
	$user_id = (int) $user_id;
	$slot    = (int) $slot;
	if ( $user_id < 1 ) {
		return;
	}
	if ( (int) get_user_meta( $user_id, 'abh_taste_row_slot', true ) === $slot ) {
		return;
	}
	update_user_meta( $user_id, 'abh_taste_row_slot', $slot );
}

/**
 * Prime the post rows and meta of a pool of payload items.
 *
 * A refill filters two hundred films by id: abh_taste_item_is_owned() reads the
 * slug and abh_taste_movie_tmdb() the TMDB meta of every one of them. Primed
 * together that is two queries instead of two per film. Terms are not read off
 * a payload, so only the meta cache is asked for — core's order is
 * _prime_post_caches( $ids, $terms, $meta ).
 */
function abh_taste_prime_pool( $items ) {
	$ids = array();
	foreach ( (array) $items as $item ) {
		if ( is_array( $item ) && ! empty( $item['id'] ) ) {
			$ids[ (int) $item['id'] ] = (int) $item['id'];
		}
	}
	if ( $ids ) {
		_prime_post_caches( array_values( $ids ), false, true );
	}
}

function abh_taste_cached_replacements( $user_id, $keep, $need ) {
	$user_id = (int) $user_id;
	$need    = max( 0, (int) $need );
	if ( $user_id < 1 || $need < 1 ) {
		return array();
	}
	// The row the tab is holding first — that is the one with films the member
	// has not been shown yet — and the slot this request would build second,
	// which may still be warm from an hour ago.
	$held   = (int) get_user_meta( $user_id, 'abh_taste_row_slot', true );
	$cached = get_transient( abh_taste_cache_key( $user_id, $held ) );
	if ( ! is_array( $cached ) ) {
		$cached = get_transient( abh_taste_cache_key( $user_id, abh_taste_request_slot( $user_id ) ) );
	}
	$pool   = is_array( $cached ) && isset( $cached['items'] ) ? (array) $cached['items'] : array();
	// The skip lists and the filter below all read films by id; one priming
	// call covers the keep list, the hidden list and the pool.
	abh_taste_prime_pool( $pool );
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
 * The small amount of CSS this row needs, printed once per page.
 *
 * The tiles reuse the theme's movie-tile and poster-link; the caption and its
 * reason line are the only new pieces. It is printed where the row renders —
 * a profile or the picks page — and again by the picks modal's footer block,
 * which covers every other page the modal can open from: the row arrives there
 * as a snapshot of what the tab last saw, and a snapshot is markup only, so a
 * film page that never drew the row would otherwise have nothing to lay it out
 * with and the tiles would paint as a blank card.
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
	$css    .= '.abh-taste-empty{margin:0 0 .75rem;font-size:.95rem;line-height:1.5;color:#5c6f7c;}';
	$css    .= '.abh-taste-reserve{display:none!important;}';
	$css    .= '.abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr));align-items:stretch;gap:16px;width:100%;}';
	$css    .= '.abh-taste-grid .abh-taste-tile,.abh-taste-grid .abh-taste-skel{min-width:0;width:auto;max-width:none;margin:0;}';
	$css    .= '@media (max-width:900px){.abh-taste-grid{grid-template-columns:repeat(3,minmax(0,1fr));}}';
	$css    .= '@media (max-width:520px){.abh-taste-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}';
	$css    .= '.abh-taste-skel{aspect-ratio:2/3;border-radius:8px;background:linear-gradient(90deg,#1a2a34 0%,#2a3d49 45%,#1a2a34 100%);background-size:200% 100%;animation:abh-taste-pulse 1.05s linear infinite;}';
	$css    .= '@keyframes abh-taste-pulse{0%{background-position:100% 0}100%{background-position:-100% 0}}';
	$css    .= '.abh-taste-tile{position:relative;display:flex!important;flex-direction:column;align-self:stretch;height:100%!important;min-width:0;overflow:visible!important;}';
	$css    .= '.abh-taste-poster{position:relative;display:block;}';
	$css    .= '.abh-taste-tile .poster-link{position:relative;display:block;overflow:hidden!important;border-radius:8px;}';
	$css    .= '.abh-taste-trailer{appearance:none;position:absolute;left:50%;top:50%;z-index:5;display:flex;align-items:center;justify-content:center;width:48px;height:48px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(244,193,90,.94);color:#141c22;transform:translate(-50%,-50%) scale(.92);opacity:0;visibility:hidden;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.4);transition:opacity .14s,transform .14s,visibility .14s;}';
	$css    .= '.abh-taste-trailer svg{display:block;width:22px;height:22px;margin-left:2px;}';
	$css    .= '.abh-taste-tile:hover .abh-taste-trailer,.abh-taste-tile:focus-within .abh-taste-trailer,.abh-taste-tile.is-picks-current .abh-taste-trailer{opacity:1;visibility:visible;transform:translate(-50%,-50%) scale(1);}';
	$css    .= '.abh-taste-trailer:hover,.abh-taste-trailer:focus{background:#ffe08a;outline:none;}';
	$css    .= '.abh-taste-tile .poster-link .abh-syn-preview,#abh-picks-modal .abh-taste-tile .abh-syn-preview{display:flex!important;}';
	$css    .= '.abh-taste-tile .poster-link:hover .abh-syn-preview,.abh-taste-tile .poster-link:focus-within .abh-syn-preview,.abh-taste-tile.is-picks-current .abh-syn-preview{opacity:1;visibility:visible;}';
	// A pick whose film lost its page is being minted on the way through: hold
	// the tile still and dim it, so a second click cannot start a second mint.
	$css    .= '.abh-taste-tile.is-minting{opacity:.55;pointer-events:none;}';
	$css    .= '.abh-taste-tile.is-minting .poster-link{cursor:progress;}';
	// The ✕ wears the row's button now instead of a badge over the poster: it is
	// the leftmost slot, so it stands where the thumb already is and answers the
	// keyboard the same way the stacks beside it do.
	$css    .= '.abh-taste-actions .abh-taste-hide:hover,.abh-taste-actions .abh-taste-hide:focus{background:#162129!important;color:#F4C15A!important;outline:none;}';
	$css    .= '.abh-taste-actions .abh-taste-hide:disabled{opacity:.55!important;cursor:wait;}';
	$css    .= '.abh-taste-meta{display:flex;flex-direction:column;flex:1 1 auto;margin-top:8px;overflow:visible;}';
	$css    .= '.abh-taste-name{display:block;font-size:.9rem;font-weight:600;line-height:1.3;color:#2A4657;text-decoration:none;overflow-wrap:break-word;}';
	$css    .= '.abh-taste-name:hover,.abh-taste-name:focus{color:#D48B1F;}';
	$css    .= '.abh-taste-reason{margin:.35rem 0 0;font-size:.82rem;line-height:1.35;color:#5c6f7c;}';
	$css    .= '.abh-taste-reason+.abh-taste-reason{margin-top:.15rem;}';
	$css    .= '.abh-taste-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));align-items:center;justify-items:center;width:100%;margin-top:auto;padding-top:.7rem;overflow:visible;}';
	$css    .= '#abh-picks-modal .abh-taste-actions .abh-icon-btn,.abh-taste-actions .abh-icon-btn{display:inline-flex!important;align-items:center;justify-content:center;float:none!important;visibility:visible!important;opacity:1!important;box-sizing:border-box;width:28px!important;height:28px!important;min-width:28px!important;margin:0!important;padding:0!important;border:0!important;border-radius:50%!important;background:rgba(30,48,60,.88)!important;color:#e8eff4!important;font-size:0!important;line-height:0!important;}';
	$css    .= '.abh-taste-actions .abh-icon-btn .abh-library-action-svg{display:block;width:14px;height:14px;flex:0 0 14px;}';
	// The save is one button now, so it needs nothing of its own: the row's slot
	// styling above gives it the same circle as the ✕ and the marks beside it.
	$css    .= '.abh-taste-meta .abh-mystuff-mark-watch:not(.abh-icon-btn){display:inline;margin:0;padding:.1rem 0;line-height:1.35;}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-name{color:var(--abh-text,#eef4f8);}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-lede,html[data-abh-theme="dark"] .abh-taste-empty,html[data-abh-theme="dark"] .abh-taste-reason{color:var(--abh-muted,#9fb2bd);}';
	$css    .= '#abh-picks-modal .abh-taste-empty{color:#c9d6df;}';
	// The circles and their tooltips are defined once, in library-actions.php,
	// but that file's footer block only prints on pages that draw a writeup or
	// library card. The row reaches the picks modal, and the modal opens from
	// the header on every page, so the row carries the icon CSS with it: an
	// icon still draws without it (the slot rules above pin its size and
	// colour) but the tip would stay at the button's font-size:0 and never
	// appear on hover.
	if ( function_exists( 'abh_library_icon_css' ) ) {
		$css .= abh_library_icon_css();
	}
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
	$html    = '<div class="abh-library-wrap abh-mystuff-desk" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '" data-empty-note="' . esc_attr__( 'No more picks just now. Watch or rate something and this row fills again.', 'abh' ) . '">';
	$html   .= '<section class="abh-mystuff-row abh-mystuff-picked">';
	// An empty row only happens for a viewer who is not the owner, and the same
	// arguments would come back empty again, so there is nothing to retry.
	$html   .= abh_taste_markup( $user_id, 6 );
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

	$html  = '<section class="abh-taste" aria-label="' . esc_attr__( 'Picks for me', 'abh' ) . '" data-limit="' . esc_attr( (string) $want ) . '" data-rest-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">';
	$html .= '<h2 class="abh-taste-title">' . esc_html__( 'Picks for me', 'abh' ) . '</h2>';
	if ( empty( $show ) ) {
		$html .= '<p class="abh-taste-empty">' . esc_html__( 'Finding more picks…', 'abh' ) . '</p>';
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
	$trailer_key = isset( $item['trailer'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $item['trailer'] ) : '';
	if ( $trailer_key === '' ) {
		$trailer_key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( (int) $item['id'], 'cf_trailer_key', true ) );
		$item['trailer'] = $trailer_key;
	}
	$film_key  = abh_taste_film_key( $item );
	// A pick can outlive the page it points at: the row is cached for twelve
	// hours, and a film trashed in the meantime leaves a tile leading to a 404.
	// Read the post now rather than trusting the payload — the cache holds what
	// the film was, not what it is. A film whose page is gone is minted on the
	// way through instead, the same door the header search uses, so the click
	// creates the catalog entry and lands on it. The tile says which it is in
	// its own class too, so a stylesheet or a test can tell them apart.
	$live    = 'publish' === (string) get_post_status( (int) $item['id'] );
	$mint    = ( ! $live && $tmdb_attr !== '' ) ? ' data-abh-mint="' . esc_attr( $tmdb_attr ) . '"' : '';
	$html      = '<div class="movie-tile abh-taste-tile' . ( $mint !== '' ? ' is-picks-gone' : '' ) . '" data-movie-id="' . esc_attr( (string) (int) $item['id'] ) . '" data-tmdb="' . esc_attr( $tmdb_attr ) . '" data-film-key="' . esc_attr( $film_key ) . '">';
	$html  .= '<div class="abh-taste-poster">';
	$html  .= '<a class="poster-link" href="' . esc_url( $url ) . '"' . $mint . '>';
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
	$trailer = isset( $item['trailer'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $item['trailer'] ) : '';
	if ( $trailer === '' ) {
		$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( (int) $item['id'], 'cf_trailer_key', true ) );
	}
	if ( $trailer === '' ) {
		$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( (int) $item['id'], 'cf_trailer_key', true ) );
	}
	if ( $trailer !== '' ) {
		$html .= '<button type="button" class="abh-taste-trailer" data-trailer="' . esc_attr( $trailer ) . '" aria-label="' . esc_attr( sprintf( 'Play trailer: %s', $label ) ) . '">';
		$html .= '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><polygon points="8.2,5.8 18.2,12 8.2,18.2" fill="currentColor"/></svg>';
		$html .= '</button>';
	}
	$html .= '</div>';
	$html .= '<div class="abh-taste-meta">';
	$html .= '<a class="abh-taste-name" href="' . esc_url( $url ) . '"' . $mint . '>' . esc_html( $label ) . '</a>';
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
	$html .= '<div class="abh-taste-actions">';
	// The ✕ takes the leftmost slot: clearing a pick is a promise about the
	// film, not about the stack it went to, so it sits first and it sits on the
	// row instead of floating over the poster where a thumb reaching for the
	// row could not find it. It is the one control every tile can offer, so it
	// is drawn outside the tmdb gate the save and the marks sit behind.
	$html .= '<button type="button" class="abh-icon-btn abh-taste-hide" aria-label="Remove from picks">' . abh_library_action_icon( 'clear' ) . '<span class="abh-icon-tip">Remove from picks</span></button>';
	if ( $tmdb !== '' ) {
		// One save, one stack. A pick goes to the Someday Stack because Next Up
		// is the short queue a member builds by hand for the next evening, and a
		// recommendation has no business taking one of those few seats — a shelf
		// that quietly queued films would be deciding the order of someone's
		// evening. So the bookmark is the whole control, with no menu behind it.
		$html .= '<button type="button" class="abh-icon-btn abh-taste-someday" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Save to Someday Stack">' . abh_library_action_icon( 'bookmark' ) . '<span class="abh-icon-tip">Save to Someday Stack</span></button>';
		$html .= '<button type="button" class="abh-icon-btn abh-mystuff-mark-watch" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1" aria-label="Mark watched">' . abh_library_action_icon( 'eye' ) . '<span class="abh-icon-tip">Saw it</span></button>';
		$html .= '<button type="button" class="abh-icon-btn abh-heart-watched" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Saw it, loved it!">' . abh_library_action_icon( 'heart' ) . '<span class="abh-icon-tip">Saw it, loved it!</span></button>';
	}
	$html .= '</div>';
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
			// The picks page is its own template, not a post: the query must not
			// claim to be singular. Doing so left `$query->post` pointing at the
			// newest film in the catalog, so `is_singular( 'movie' )` answered
			// yes and the page borrowed that film's title, share card, canonical
			// and trailer assets.
			$query->is_404  = false;
			$query->is_home = false;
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
			$parts['title'] = __( 'Picks for me', 'abh' );
		}
		return $parts;
	}
);

add_action(
	'wp_ajax_abh_taste_match_search',
	function () {
		check_ajax_referer( 'abh_claude_draft', 'nonce' );
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			wp_send_json_error( array( 'message' => 'You do not have permission to edit writeups.' ), 403 );
		}
		$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
		$here  = isset( $_POST['movie_id'] ) ? (int) $_POST['movie_id'] : 0;
		wp_send_json_success(
			array(
				'movies' => abh_taste_match_tag_search_movies( $query, $here ),
			)
		);
	}
);

add_action(
	'wp_ajax_abh_taste_suggest_tags',
	function () {
		check_ajax_referer( 'abh_claude_draft', 'nonce' );
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			wp_send_json_error( array( 'message' => 'You do not have permission to edit writeups.' ), 403 );
		}
		$movie_id = isset( $_POST['movie_id'] ) ? (int) $_POST['movie_id'] : 0;
		$other_id = isset( $_POST['other_id'] ) ? (int) $_POST['other_id'] : 0;
		$result   = abh_taste_request_match_tags( $movie_id, $other_id );
		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code() === 'abh_taste_tags_key' ? 400 : 502;
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $code );
		}
		wp_send_json_success( $result );
	}
);

add_action(
	'wp_ajax_abh_taste_apply_other_tags',
	function () {
		check_ajax_referer( 'abh_claude_draft', 'nonce' );
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			wp_send_json_error( array( 'message' => 'You do not have permission to edit writeups.' ), 403 );
		}
		$other_id = isset( $_POST['other_id'] ) ? (int) $_POST['other_id'] : 0;
		if ( $other_id < 1 || get_post_type( $other_id ) !== 'movie' ) {
			wp_send_json_error( array( 'message' => 'Pick a film to tie this one to.' ), 400 );
		}
		$incoming = isset( $_POST['tags'] ) ? sanitize_textarea_field( wp_unslash( $_POST['tags'] ) ) : '';
		$have     = function_exists( 'abh_conjure_editorial_terms' ) ? abh_conjure_editorial_terms( $other_id ) : array();
		$labels   = array_values( $have );
		foreach ( preg_split( '/[\n,;]+/', $incoming ) as $part ) {
			$part = trim( (string) $part );
			if ( $part === '' ) {
				continue;
			}
			$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $part ) : sanitize_title( $part );
			$dup = false;
			foreach ( $labels as $have_label ) {
				$hid = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $have_label ) : sanitize_title( $have_label );
				if ( $hid === $id ) {
					$dup = true;
					break;
				}
			}
			if ( ! $dup ) {
				$labels[] = $part;
			}
		}
		update_post_meta( $other_id, 'cf_match_tags', implode( ', ', $labels ) );
		wp_send_json_success( array( 'tags' => implode( ', ', $labels ) ) );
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
		// The row a tab is holding is markup, and markup does not know what the
		// journal learned since it was written: a film saved to the Someday
		// Stack on a phone, or hidden from another tab, is still a tile there.
		// The client sends the films it is showing, so the answer can name the
		// ones the row would not carry now and the tab can let them go.
		$drop = abh_taste_stale_ids( $user_id, array_values( $keep ) );
		wp_send_json_success(
			array(
				'html' => implode( '', $parts ),
				'drop' => $drop,
			)
		);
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
		// The row's CSS travels with the row, and on a page that never draws the
		// row it has to come from here: the modal opens on every page, and what
		// it opens onto is either a fetch (which used to carry the CSS inside the
		// markup) or the tab's own snapshot, which is markup only. Empty when the
		// page already printed it, so a profile or the picks page keeps one copy.
		$row_css = abh_taste_style();
		$here = is_singular( 'movie' ) ? (int) get_the_ID() : 0;
		$tmdb = '';
		if ( $here > 0 && function_exists( 'abh_tmdb_id_from_movie' ) ) {
			$tid = (int) abh_tmdb_id_from_movie( $here );
			$tmdb = $tid > 0 ? (string) $tid : '';
		}
		echo $row_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
<style id="abh-picks-modal-css">
#abh-picks-modal{position:fixed;inset:0;z-index:100090;display:flex;align-items:flex-start;justify-content:center;padding:24px 16px;background:rgba(6,12,16,.84);overflow:auto;}
#abh-picks-modal[hidden]{display:none!important;}
#abh-picks-modal .abh-picks-modal-card{position:relative;width:min(1120px,100%);margin:24px auto;padding:22px 22px 18px;border:1px solid rgba(201,140,40,.5);border-radius:16px;background:#13202a;box-shadow:0 24px 64px rgba(0,0,0,.55);}
#abh-picks-modal .abh-picks-modal-close{position:absolute;top:10px;right:10px;z-index:7;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(11,22,32,.88);color:#eef4f8;font-size:1.4rem;line-height:1;cursor:pointer;}
#abh-picks-modal .abh-picks-modal-close:hover,#abh-picks-modal .abh-picks-modal-close:focus{background:#162129;color:#F4C15A;outline:none;}
#abh-picks-modal .abh-picks-modal-stage{min-height:220px;}
#abh-picks-modal .abh-taste{margin:0;}
body.abh-picks-modal-open{overflow:hidden;}
.header-library-invite-picks{appearance:none;-webkit-appearance:none;background:none;border:0;margin:0;padding:4px 2px;color:#fff;font:inherit;font-weight:700;line-height:1;cursor:pointer;white-space:nowrap;}
.header-library-invite-picks:hover,.header-library-invite-picks:focus{color:#F4C15A;outline:none;}
#abh-picks-modal .abh-taste-tile .poster-link{box-shadow:0 0 0 0 transparent;transition:box-shadow .14s;}
#abh-picks-modal .abh-taste-tile:hover .poster-link,#abh-picks-modal .abh-taste-tile:focus-within .poster-link,#abh-picks-modal .abh-taste-tile.is-picks-current .poster-link{box-shadow:0 0 0 3px #F4C15A;}
#abh-picks-modal .abh-taste-tile.is-picks-current .abh-taste-trailer,#abh-picks-modal .abh-taste-tile.is-picks-current .abh-syn-preview{opacity:0!important;visibility:hidden!important;}
#abh-picks-modal .abh-taste-tile:hover .abh-taste-trailer,#abh-picks-modal .abh-taste-tile:focus-within .abh-taste-trailer{opacity:1!important;visibility:visible!important;transform:translate(-50%,-50%) scale(1);}
#abh-picks-modal .abh-taste-tile:hover .poster-link .abh-syn-preview,#abh-picks-modal .abh-taste-tile:focus-within .poster-link .abh-syn-preview{opacity:1!important;visibility:visible!important;}
#abh-picks-modal .abh-taste-tile:has(.abh-taste-trailer) .abh-syn-preview{display:none!important;}
#abh-picks-modal .abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr));align-items:stretch;overflow:visible;}
#abh-picks-modal .abh-taste-tile{height:100%;}
#abh-picks-modal .abh-taste-meta{flex:1 1 auto;}
#abh-picks-modal .abh-taste-tile{display:flex!important;flex-direction:column;height:100%!important;}
#abh-picks-modal .abh-taste-actions{display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));justify-items:center;margin-top:auto;width:100%;}
#abh-picks-modal .abh-picks-trailer{display:none;position:absolute;inset:0;z-index:6;margin:0;background:#000;border-radius:16px;overflow:hidden;container-type:size;}
#abh-picks-modal .abh-picks-trailer iframe{position:relative;width:min(100cqw,calc(100cqh * 16 / 9));height:min(100cqh,calc(100cqw * 9 / 16));border:0;display:block;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-picks-modal-stage{opacity:0;pointer-events:none;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-taste-trailer{opacity:0!important;visibility:hidden!important;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-picks-trailer{display:flex;align-items:center;justify-content:center;}
</style>
<div id="abh-picks-modal" hidden>
  <div class="abh-picks-modal-card" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__( 'Picks for me', 'abh' ); ?>">
    <button type="button" class="abh-picks-modal-close" aria-label="<?php echo esc_attr__( 'Close', 'abh' ); ?>">&times;</button>
    <div class="abh-picks-modal-stage"></div>
    <div class="abh-picks-trailer" hidden></div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById("abh-picks-modal");
  if (!modal) return;
  var stage = modal.querySelector(".abh-picks-modal-stage");
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  var mintNonce = <?php echo wp_json_encode( wp_create_nonce( 'abh_ensure_movie' ) ); ?>;
  var currentId = <?php echo (int) $here; ?>;
  var currentTmdb = <?php echo wp_json_encode( $tmdb ); ?>;
  // The version is in the key so a change to what the server would send leaves
  // yesterday's markup behind instead of replaying it: v6 is the row that holds
  // a backfilled find to the catalog's relation gate, and the seed order that no
  // longer moves between reads.
  var snapKey = "abh_picks_snap_v23";
  var loaded = false;
  var card = modal.querySelector(".abh-picks-modal-card");
  var trailerBox = modal.querySelector(".abh-picks-trailer");
  var trailerTile = null;
  function isPlayingTrailer() {
    return !!(card && card.classList.contains("is-playing-trailer"));
  }
  function hoverTile(tile) {
    var desk = stage.querySelector(".abh-mystuff-desk");
    if (!desk) return;
    Array.prototype.forEach.call(desk.querySelectorAll(".is-picks-current"), function (el) {
      el.classList.remove("is-picks-current");
    });
    if (!tile || !desk.contains(tile)) return;
    tile.classList.add("is-picks-current");
  }
  function stopTrailer() {
    if (trailerBox) trailerBox.innerHTML = "";
    if (card) {
      card.classList.remove("is-playing-trailer");
      card.setAttribute("aria-label", "Picks for me");
    }
    if (trailerBox) trailerBox.hidden = true;
    if (trailerTile) hoverTile(trailerTile);
  }
  function playTrailer(key, title, tile) {
    key = String(key || "").replace(/[^A-Za-z0-9_-]/g, "");
    if (!key || !trailerBox || !card) return;
    trailerTile = tile || null;
    var frame = document.createElement("iframe");
    frame.src = "https://www.youtube-nocookie.com/embed/" + encodeURIComponent(key) + "?rel=0&autoplay=1";
    frame.title = title || "Trailer";
    frame.setAttribute("allow", "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share");
    frame.setAttribute("allowfullscreen", "");
    trailerBox.innerHTML = "";
    trailerBox.appendChild(frame);
    trailerBox.hidden = false;
    card.classList.add("is-playing-trailer");
    card.setAttribute("aria-label", title || "Trailer");
  }
  function close() {
    stopTrailer();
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
    // A shimmering rectangle is a promise that a tile is on its way. Keep it
    // only while a refill is in flight. A finished topup that found nothing
    // used to leave five grey columns next to the one real pick.
    if (!desk._topup) {
      if (real < 1) {
        var taste = desk.querySelector(".abh-taste") || desk;
        if (!taste.querySelector(".abh-taste-empty") && grid.parentNode) {
          var note = document.createElement("p");
          note.className = "abh-taste-empty";
          note.textContent = desk.getAttribute("data-empty-note") || "No more picks just now.";
          grid.parentNode.insertBefore(note, grid);
        }
      }
      return;
    }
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
    if (!html) return 0;
    var wrap = document.createElement("div");
    wrap.innerHTML = html;
    var grid = desk.querySelector(".abh-taste-grid");
    var box = ensureReserve(desk);
    var seen = {};
    var added = 0;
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
      desk._dry = false;
      added += 1;
    });
    pruneDesk(desk);
    saveSnap(desk);
    return added;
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
  function topup(desk, deep) {
    if (!desk || desk._topup) return;
    if (reserveCount(desk) >= 12) return;
    desk._topup = true;
    paintSkeletons(desk);
    // The cheapest answer first. A cached refill is a read of the films the row
    // already carries below its visible tiles; the full one walks TMDB and
    // mints a page for whatever it finds, which is seconds of work. Only a
    // pool that has run dry pays for that walk.
    requestTopup(desk, keepIds(desk, null), !deep).then(function (data) {
      desk._topup = false;
      var html = data && data.success && data.data ? data.data.html : "";
      var added = absorbHtml(desk, html || "", true);
      if (added < 1 && !deep) {
        topup(desk, true);
        return;
      }
      // Ask again only while the answers bring something new: a pool that can
      // only repeat what the row already holds would be asked for ever.
      var gridN = desk.querySelectorAll(".abh-taste-grid .abh-taste-tile").length;
      if (added > 0 && gridN < 6) {
        topup(desk, deep);
        return;
      }
      if (added < 1 && !desk.querySelector(".abh-taste-grid .abh-taste-tile")) {
        desk._dry = true;
      }
      paintSkeletons(desk);
    }).catch(function () {
      desk._topup = false;
      paintSkeletons(desk);
    });
  }
  function stripStyles(html) {
    return String(html || "").replace(/<style[\s\S]*?<\/style>/gi, "");
  }
  function snapHtml(root) {
    // A snapshot is replayed exactly as it was saved, and the desk it is taken
    // from carries the row's own <style> alongside its tiles. Saving that would
    // let a tab paint the row with whatever the markup looked like the day it
    // was saved, so only the tiles are kept: the CSS comes from the page, or
    // from the fetch that follows a dropped snapshot.
    var clone = root.cloneNode(true);
    Array.prototype.forEach.call(clone.querySelectorAll("style"), function (el) {
      if (el.parentNode) el.parentNode.removeChild(el);
    });
    return clone.outerHTML;
  }
  function saveSnap(desk) {
    if (!desk || !window.sessionStorage) return;
    try {
      Array.prototype.forEach.call(desk.querySelectorAll(".is-picks-current"), function (el) {
        el.classList.remove("is-picks-current");
      });
      desk.removeAttribute("data-picks-bound");
      sessionStorage.setItem(snapKey, snapHtml(desk));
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
  function dropTilesById(root, ids) {
    var drop = {};
    var n = 0;
    (ids || []).forEach(function (id) {
      id = parseInt(id, 10);
      if (id) {
        drop[id] = true;
        n += 1;
      }
    });
    if (!n) return 0;
    var gone = 0;
    Array.prototype.forEach.call(root.querySelectorAll(".abh-taste-tile"), function (el) {
      if (drop[tileId(el)] && el.parentNode) {
        el.parentNode.removeChild(el);
        gone += 1;
      }
    });
    return gone;
  }
  function reconcile(desk) {
    // A desk is markup, and markup does not know what the journal learned since
    // it was written: the film saved to the Someday Stack on a phone, or hidden
    // from another tab, is still a tile here, and opening the modal put it back
    // in front of the member as a recommendation. This holds for the snapshot a
    // tab replays and for the desk it is still holding in memory, so both go
    // past the server: the tiles on show are named, and the ones it would not
    // send now are let go. A saved pick coming back on reopen is the row
    // disagreeing with the journal.
    if (!desk || desk._reconciling) return;
    desk._reconciling = true;
    requestTopup(desk, keepIds(desk, null), true).then(function (data) {
      desk._reconciling = false;
      if (!data || !data.success || !data.data) return;
      var gone = dropTilesById(desk, data.data.drop);
      if (gone < 1) return;
      absorbHtml(desk, data.data.html || "", true);
      pruneDesk(desk);
      saveSnap(desk);
      topup(desk);
    }).catch(function () {
      desk._reconciling = false;
    });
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
      sessionStorage.setItem(snapKey, snapHtml(snapDesk));
    } catch (err) {}
  };
  function bindDesk(desk) {
    if (!desk || desk.getAttribute("data-picks-bound") === "1") return;
    desk.setAttribute("data-picks-bound", "1");
    var deskAjax = desk.getAttribute("data-ajax") || ajax;
    var deskNonce = desk.getAttribute("data-nonce") || nonce;
    pruneDesk(desk);
    paintSkeletons(desk);
    desk.addEventListener("mouseover", function (e) {
      var tile = e.target.closest(".abh-taste-tile");
      if (!tile || !desk.contains(tile) || tile.classList.contains("is-picks-current")) return;
      Array.prototype.forEach.call(desk.querySelectorAll(".is-picks-current"), function (el) {
        el.classList.remove("is-picks-current");
      });
    });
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
      var play = e.target.closest(".abh-taste-trailer");
      if (play) {
        e.preventDefault();
        e.stopPropagation();
        var tile = play.closest(".abh-taste-tile");
        var name = tile ? (tile.querySelector(".abh-taste-name") || {}).textContent : "";
        playTrailer(play.getAttribute("data-trailer") || "", name || "Trailer", tile);
        return;
      }
      var go = e.target.closest("a.poster-link, a.abh-taste-name");
      if (go && desk.contains(go)) {
        saveSnap(desk);
        close();
        return;
      }
      var savePick = e.target.closest(".abh-taste-someday, .abh-mystuff-mark-watch");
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
      } else {
        // The row's one save is Someday Stack: saved, unwatched, unqueued.
        body.set("watched", "0");
        body.set("queued", "0");
      }
      if (tile && tile.parentNode) tile.parentNode.removeChild(tile);
      takeReserve(desk, grid);
      pruneDesk(desk);
      // The row this tab is holding is now short a tile, and the snapshot has
      // to say so: a saved pick that came back on reopen would be the row
      // disagreeing with the journal.
      saveSnap(desk);
      fetch(deskAjax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) savePick.disabled = false;
      }).catch(function () { savePick.disabled = false; });
    });
  }
  function open(force) {
    modal.hidden = false;
    document.body.classList.add("abh-picks-modal-open");
    if (loaded && !force) {
      var desk = stage.querySelector(".abh-mystuff-desk");
      markCurrent(desk);
      // The desk in memory is the row this tab last saw, and the member may have
      // saved a film to a shelf from somewhere else since. Reopening it is the
      // moment the row is read again, so it is the moment it agrees with the
      // journal again.
      reconcile(desk);
      return;
    }
    var snap = readSnap();
    if (snap && !force) {
      stage.innerHTML = snap;
      var snapDesk = stage.querySelector(".abh-mystuff-desk");
      // A snapshot outlives the markup that wrote it, and this one is a whole
      // desk, so a tab that saved the row before the save control changed
      // replays buttons this script has no handler for: the row looks alive,
      // nothing is wired, and no click ever reaches the server. A snapshot
      // still carrying the retired Next Up button or its menu is dropped.
      var retired = snapDesk && snapDesk.querySelector(".abh-taste-save, .abh-taste-toggle, .abh-taste-savecombo, .abh-taste-save-menu");
      // The snapshot is whatever this tab last saw, and that includes a row the
      // member had already picked clean: an emptied desk is saved as an emptied
      // desk. It is not what the server would send now, so a snapshot with no
      // tiles is dropped instead of bound — binding it restored six skeletons
      // that nothing ever filled, which is what "not refilling" looked like.
      if (snapDesk && !retired && snapDesk.querySelector(".abh-taste-tile")) {
        loaded = true;
        bindDesk(snapDesk);
        markCurrent(snapDesk);
        // The tiles are the row this tab last saw, not the row the journal
        // would send now, so they are checked before the member reads them.
        reconcile(snapDesk);
        topup(snapDesk);
        return;
      }
      try {
        sessionStorage.removeItem(snapKey);
      } catch (err) {}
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
      // The page carries the row's CSS now (the modal's footer prints it), so
      // the row is inserted as markup alone: the copy it travels with would be
      // a second stylesheet for the same rules.
      stage.innerHTML = stripStyles(data.data.html);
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
  // A pick can outlive its film: the row is cached for twelve hours, so a page
  // trashed after it was built leaves a tile pointing at a 404. Such a tile
  // arrives with data-abh-mint, and the click mints the entry through the same
  // door the header search uses before it navigates. The href stays as it was,
  // so a reader without this script still asks the server for the film.
  var minting = "";
  function mintAndGo(link) {
    var tmdb = (link.getAttribute("data-abh-mint") || "").replace(/\D/g, "");
    if (!tmdb || minting) return false;
    minting = tmdb;
    var tile = link.closest(".abh-taste-tile");
    if (tile) tile.classList.add("is-minting");
    var body = new URLSearchParams();
    body.set("action", "abh_ensure_movie");
    body.set("nonce", mintNonce);
    body.set("tmdb_id", tmdb);
    body.set("source", "picks");
    var release = function () {
      minting = "";
      if (tile) tile.classList.remove("is-minting");
    };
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
      // Left where they are rather than sent to the dead permalink: the tile
      // comes back and the click can be tried again.
      release();
    }).catch(release);
    return true;
  }
  document.addEventListener("click", function (e) {
    if (e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var mintLink = e.target && e.target.closest ? e.target.closest("[data-abh-mint]") : null;
    if (!mintLink) return;
    if (mintAndGo(mintLink)) e.preventDefault();
  }, true);
  window.abhOpenPicksModal = function () { open(false); };
  document.addEventListener("click", function (e) {
    var openBtn = e.target.closest("[data-abh-open-picks]");
    if (openBtn) {
      e.preventDefault();
      open(false);
      return;
    }
    if (e.target === modal || e.target.closest(".abh-picks-modal-close")) {
      if (isPlayingTrailer()) {
        e.preventDefault();
        stopTrailer();
        return;
      }
      close();
    }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape" || modal.hidden) return;
    if (isPlayingTrailer()) {
      stopTrailer();
      return;
    }
    close();
  });
})();
</script>
		<?php
	},
	45
);

