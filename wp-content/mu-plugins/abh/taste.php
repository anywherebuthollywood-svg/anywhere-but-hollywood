<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taste — what a member's own history says they will like next.
 *
 * The ranking is built only from what the member did on this site, strongest
 * signal first: a film they loved, a film they saved for Someday, a film they
 * saw without loving it, a public comment, a page they opened, and a film they
 * moved past on Picks. Nothing is subtracted, and star scores are not read.
 *
 * Someday is an active wish, so it outranks a viewing that was not loved —
 * sitting through a film still says which shelf they reach for, just more
 * quietly, and an obscure viewing still says it a little louder than a famous
 * one (see abh_taste_obscurity() and abh_taste_watched_weight()).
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
 * Independent, or Cult (see abh_taste_fits_site()). The row then follows the
 * library's own mix: a single anime title is not a fifth of the seats, and
 * independent films keep more of the non-cult half than country overlap
 * would otherwise give international ones.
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
// old shape. 142: Netflix ACE mill romances and 20th Television Animation
// shorts are not Picks. 143: two generic genres (Drama + Romance) are not a
// neighbour, and a teen picture is not a neighbour of an erotic one. 144: a
// pick may not wear "Because you saved X" unless X is actually a neighbour.
define( 'ABH_TASTE_CACHE_VERSION', 144 );
// The pool is the whole catalog, so this ceiling is a guard against a runaway
// query rather than a sampling strategy: it truncates nothing at 473 films.
define( 'ABH_TASTE_MAX_POOL', 1200 );
define( 'ABH_TASTE_MAX_SEEDS', 6 );
// Two of those six seats are kept for Someday films — see abh_taste_seed_ids()
// for why weight alone is not enough.
define( 'ABH_TASTE_SOMEDAY_SEEDS', 2 );
// A US picture keeps the benefit of a foreign co-producer only while it is
// still a discovery: 0.5 on the obscurity scale is a hundred votes.
define( 'ABH_TASTE_COPRO_OBSCURITY', 0.5 );
// Ten thousand TMDB votes is the top of the obscurity scale: a film everyone
// has heard of. Terminator 2 and The Fifth Element sit here. A pick that famous
// needs an editor to file it under Cult, Independent, or International — a
// French co-producer or a non-English original title is not enough.
define( 'ABH_TASTE_HOUSEHOLD_VOTES', 12000 );
// Worldwide box office at this scale is a hit, not a discovery. Dirty Dancing
// is $6M to make and $214M taken: Vestron is not a major, so the company line
// used to walk it into the American-indie seats. An editor can still file a
// genuine independent that happened to explode (Blair Witch) under Cult.
define( 'ABH_TASTE_HIT_REVENUE', 50000000 );
define( 'ABH_TASTE_MAX_TOPIC_FILMS', 40 );
define( 'ABH_TASTE_LIMIT_DEFAULT', 12 );
// How many tapes sit in one glance on Picks: mix and US-indie seats are
// counted per this window, not per the longer stored row.
define( 'ABH_TASTE_VISIBLE_SEATS', 6 );
// Visible seats that should be American independent even when the shelf is
// mostly world cinema, so the row does not only echo what is already saved.
define( 'ABH_TASTE_US_INDIE_SEATS', 2 );
// American pictures in this window outrank earlier and later US films on the row.
define( 'ABH_TASTE_US_ERA_FROM', 1960 );
define( 'ABH_TASTE_US_ERA_TO', 2005 );
define( 'ABH_TASTE_US_INDIE_SHELF_META', 'abh_taste_us_indie_shelf' );
define( 'ABH_TASTE_US_INDIE_PAGE_META', 'abh_taste_us_indie_discover_page' );
define( 'ABH_TASTE_US_INDIE_KEYWORD', '10183' );
define( 'ABH_TASTE_US_INDIE_SHELF_MAX', 200 );

/**
 * The weights, in one place, so the knobs are readable rather than buried.
 *
 * Loving a film is the only explicit statement of taste. Someday is the next
 * loudest: they asked to keep the film, even if they have not seen it yet.
 * A viewing without a heart still counts — they sat through it — but it is
 * quieter than a wish, and quieter still when the film is famous (see
 * abh_taste_watched_weight()). Opening a pick's film page, coming back to one
 * they already moved past, a logged-in page open, and moving past a pick are
 * weaker still. A filler shown again while the next batch loads does not count.
 *
 * A note and a comment both say "this film mattered to me", so they add to a
 * positive weight and never turn one negative — writing about a film you hated
 * does not make you like it.
 *
 * Nothing here can produce a negative weight. The site dropped star scores, so
 * a member has no way to say they disliked a film beyond hiding it, and a
 * hidden film is excluded rather than scored down.
 */
function abh_taste_weights() {
	return array(
		'loved'           => 1.50,
		'watchlist'       => 1.10,
		'watched'         => 0.50,
		'watched_obscure' => 0.18,
		'comment'         => 0.25,
		'comment_max'     => 0.50,
		'rewatch'         => 0.12,
		'rewatch_max'     => 0.36,
		'note'            => 0.60,
		'note_bytes'      => 400,
		'visit'           => 0.22,
		'skip'            => 0.18,
		'revisit'         => 0.32,
		'click'           => 0.36,
		'trailer'         => 0.42,
		'trailer_sec'     => 0.004,
		'trailer_sec_cap' => 0.36,
		'topic'           => 0.60,
		'genre_topic'     => 1.20,
		'genre_overlap'   => 6.0,
		'genre_miss'      => 0.25,
		'topic_max'       => 4.0,
		'text_weight'     => 1.50,
		'tag_overlap'     => 6.0,
		'tag_overlap_cap' => 2,
	);
}

/**
 * What "watched it" is worth for a film of this obscurity, before any note, comment
 * or rewatch is added.
 *
 * Two knobs, one line: the weight a viewing carries whatever the film, and the
 * extra it carries for a film at the far end of the obscurity scale. The top of
 * the range stays below Someday and well below a love: seeking out an obscure
 * film is evidence, but it is not a wish, and it is not the member saying so.
 *
 * @param float $obscurity 0 for a film everyone has heard of, 1 for one nobody has.
 */
function abh_taste_watched_weight( $obscurity ) {
	$weights   = abh_taste_weights();
	$obscurity = max( 0.0, min( 1.0, (float) $obscurity ) );
	return (float) $weights['watched'] + ( (float) $weights['watched_obscure'] * $obscurity );
}

/**
 * The films the ranking is built from: six seats, two of them kept for Someday.
 *
 * Weight alone would not carry a wish far enough. A member with six hearts on
 * their shelf fills all six seats with loved films, so the films they asked to
 * keep — the ones that say where they mean to look — would never seed anything.
 * The strongest Someday films take two seats whatever the hearts weigh, and
 * loves (then viewings, then comments) fill the other four. A member with no
 * Someday films loses nothing; a member with only Someday fills every seat
 * from that shelf.
 *
 * Passes and page visits stay out of these seats: they nudge scoring as hints,
 * they do not write the "Because you…" sentence.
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
	$someday = array();
	foreach ( $ordered as $id ) {
		$facts  = isset( $films[ $id ] ) ? (array) $films[ $id ] : array();
		$source = isset( $facts['source'] ) ? (string) $facts['source'] : '';
		if ( $source === 'pass' || $source === 'visit' || $source === 'revisit' || $source === 'click' || $source === 'trailer' || ! empty( $facts['pass'] ) ) {
			continue;
		}
		if ( $source === 'watchlist' || ( empty( $facts['loved'] ) && empty( $facts['watched'] ) && $source !== 'comment' ) ) {
			$someday[] = (int) $id;
		} else {
			$rest[] = (int) $id;
		}
	}
	$seats = (int) ABH_TASTE_MAX_SEEDS;
	$slot  = max( 0, (int) $slot );
	if ( $slot > 0 ) {
		$loved_step   = max( 1, $seats - (int) ABH_TASTE_SOMEDAY_SEEDS );
		$someday_step = max( 1, (int) ABH_TASTE_SOMEDAY_SEEDS );
		$rest         = abh_taste_rotate_ids( $rest, $slot * $loved_step );
		$someday      = abh_taste_rotate_ids( $someday, $slot * $someday_step );
	}
	$hold  = min( (int) ABH_TASTE_SOMEDAY_SEEDS, count( $someday ), $seats );
	$picks = array_slice( $someday, 0, $hold );
	foreach ( array_slice( $rest, 0, max( 0, $seats - $hold ) ) as $id ) {
		$picks[] = $id;
	}
	$usable = array();
	foreach ( $picks as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		if ( abh_taste_is_tv_centered( $id ) || abh_taste_is_kids_franchise( $id ) || abh_taste_is_kids_book_picture( $id ) || abh_taste_is_holiday_mill( $id ) ) {
			continue;
		}
		$usable[] = $id;
	}
	if ( $usable ) {
		$picks = $usable;
	}
	if ( count( $picks ) < $seats ) {
		foreach ( array_merge( $rest, $someday ) as $id ) {
			$id = (int) $id;
			if ( count( $picks ) >= $seats ) {
				break;
			}
			if ( $id < 1 || in_array( $id, $picks, true ) ) {
				continue;
			}
			if ( abh_taste_is_tv_centered( $id ) || abh_taste_is_kids_franchise( $id ) || abh_taste_is_kids_book_picture( $id ) || abh_taste_is_holiday_mill( $id ) ) {
				continue;
			}
			$picks[] = $id;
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
			"SELECT id, tmdb_id, movie_post_id, loved, notes, watched, queued FROM {$table} WHERE user_id = %d",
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
	// Raw sums made one anime title look like a fifth of the shelf: its
	// genre weight sat next to the handful of seeds, not next to the rest of
	// the library. Shares are the weight on that term over the weight of the
	// films that were read, so 1 of 50 stays 1 of 50.
	$total = 0.0;
	foreach ( $films as $post_id ) {
		$total += (float) $positives[ (int) $post_id ];
	}
	if ( $total > 0 ) {
		foreach ( $topics as $key => $value ) {
			$topics[ $key ] = (float) $value / $total;
		}
	}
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
	static $profiles = array();
	if ( $user_id > 0 && isset( $profiles[ $user_id ] ) ) {
		return $profiles[ $user_id ];
	}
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
			// for, quieter than a Someday wish, loudest for films almost
			// nobody has voted on. The obscurity is read once per request.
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

	foreach ( $comment_counts as $post_id => $said ) {
		$post_id = (int) $post_id;
		$said    = (int) $said;
		if ( $post_id < 1 || isset( $films[ $post_id ] ) || $said < 1 ) {
			continue;
		}
		$films[ $post_id ] = array(
			'weight'   => round( min( (float) $weights['comment_max'], (float) $weights['comment'] * $said ), 3 ),
			'loved'    => false,
			'source'   => 'comment',
			'watched'  => false,
			'comments' => $said,
			'notes'    => 0,
		);
	}

	$passed_ids = abh_taste_passed_ids( $user_id );
	foreach ( $passed_ids as $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || isset( $films[ $post_id ] ) ) {
			continue;
		}
		$films[ $post_id ] = array(
			'weight'   => (float) $weights['skip'],
			'loved'    => false,
			'source'   => 'pass',
			'watched'  => false,
			'pass'     => true,
			'comments' => isset( $comment_counts[ $post_id ] ) ? (int) $comment_counts[ $post_id ] : 0,
			'notes'    => 0,
		);
	}

	$visit_ids = abh_taste_visit_ids( $user_id );
	foreach ( $visit_ids as $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || isset( $films[ $post_id ] ) ) {
			continue;
		}
		$films[ $post_id ] = array(
			'weight'   => (float) $weights['visit'],
			'loved'    => false,
			'source'   => 'visit',
			'watched'  => false,
			'comments' => isset( $comment_counts[ $post_id ] ) ? (int) $comment_counts[ $post_id ] : 0,
			'notes'    => 0,
		);
	}

	$revisit_ids = abh_taste_revisit_ids( $user_id );
	foreach ( $revisit_ids as $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			continue;
		}
		if ( isset( $films[ $post_id ] ) ) {
			$source = isset( $films[ $post_id ]['source'] ) ? (string) $films[ $post_id ]['source'] : '';
			if ( $source !== 'pass' && $source !== 'visit' ) {
				continue;
			}
		}
		$films[ $post_id ] = array(
			'weight'   => (float) $weights['revisit'],
			'loved'    => false,
			'source'   => 'revisit',
			'watched'  => false,
			'pass'     => true,
			'comments' => isset( $comment_counts[ $post_id ] ) ? (int) $comment_counts[ $post_id ] : 0,
			'notes'    => 0,
		);
	}

	$click_ids = abh_taste_click_ids( $user_id );
	foreach ( $click_ids as $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			continue;
		}
		if ( isset( $films[ $post_id ] ) ) {
			$source = isset( $films[ $post_id ]['source'] ) ? (string) $films[ $post_id ]['source'] : '';
			if ( $source !== 'pass' && $source !== 'visit' && $source !== 'revisit' ) {
				continue;
			}
		}
		$films[ $post_id ] = array(
			'weight'   => (float) $weights['click'],
			'loved'    => false,
			'source'   => 'click',
			'watched'  => false,
			'pass'     => ! empty( $films[ $post_id ]['pass'] ),
			'comments' => isset( $comment_counts[ $post_id ] ) ? (int) $comment_counts[ $post_id ] : 0,
			'notes'    => 0,
		);
	}

	$trailer_times = abh_taste_trailer_times( $user_id );
	$trailer_ids   = array_map( 'intval', array_keys( $trailer_times ) );
	foreach ( $trailer_times as $post_id => $seconds ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			continue;
		}
		if ( isset( $films[ $post_id ] ) ) {
			$source = isset( $films[ $post_id ]['source'] ) ? (string) $films[ $post_id ]['source'] : '';
			if ( $source !== 'pass' && $source !== 'visit' && $source !== 'revisit' && $source !== 'click' ) {
				continue;
			}
		}
		$films[ $post_id ] = array(
			'weight'   => abh_taste_trailer_weight( $seconds ),
			'loved'    => false,
			'source'   => 'trailer',
			'watched'  => false,
			'pass'     => ! empty( $films[ $post_id ]['pass'] ),
			'comments' => isset( $comment_counts[ $post_id ] ) ? (int) $comment_counts[ $post_id ] : 0,
			'notes'    => 0,
		);
	}

	// Everything a member can do here is a positive: the site has no star score
	// and no dislike, so a shelf can only say "this one" more or less strongly.
	$positives = array();
	$counts    = array( 'films' => 0, 'loved' => 0, 'watchlist' => 0, 'watched' => 0, 'comments' => 0, 'notes' => 0 );
	foreach ( $films as $post_id => $facts ) {
		$source = isset( $facts['source'] ) ? (string) $facts['source'] : '';
		if ( $source === 'pass' || $source === 'visit' || $source === 'revisit' || $source === 'click' || $source === 'trailer' ) {
			continue;
		}
		$counts['films']++;
		if ( ! empty( $facts['loved'] ) ) {
			$counts['loved']++;
		}
		if ( ! empty( $facts['watched'] ) ) {
			$counts['watched']++;
		} elseif ( $source === 'watchlist' ) {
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

	$topics = $positives ? abh_taste_topics( $positives, $texts ) : array();
	$hints  = array();
	$hint_from = static function ( $ids, $want_source ) use ( &$hints, $films ) {
		foreach ( array_reverse( (array) $ids ) as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id < 1 || isset( $hints[ $post_id ] ) || ! isset( $films[ $post_id ] ) ) {
				continue;
			}
			$source = isset( $films[ $post_id ]['source'] ) ? (string) $films[ $post_id ]['source'] : '';
			if ( $want_source === 'pass' ) {
				if ( $source !== 'pass' && empty( $films[ $post_id ]['pass'] ) ) {
					continue;
				}
				if ( $source === 'revisit' || $source === 'click' || $source === 'trailer' ) {
					continue;
				}
			} elseif ( $source !== $want_source ) {
				continue;
			}
			$hints[ $post_id ] = (float) $films[ $post_id ]['weight'];
			if ( count( $hints ) >= 12 ) {
				return;
			}
		}
	};
	$hint_from( $trailer_ids, 'trailer' );
	if ( count( $hints ) < 12 ) {
		$hint_from( $click_ids, 'click' );
	}
	if ( count( $hints ) < 12 ) {
		$hint_from( $revisit_ids, 'revisit' );
	}
	if ( count( $hints ) < 12 ) {
		$hint_from( $passed_ids, 'pass' );
	}
	if ( count( $hints ) < 12 ) {
		$hint_from( $visit_ids, 'visit' );
	}
	$out    = array(
		'films'     => $films,
		'positives' => $positives,
		'hints'     => $hints,
		'topics'    => $topics,
		'counts'    => $counts,
		'signature' => md5( abh_taste_signature( $rows, $comments, $viewings ) . '#' . implode( ',', $passed_ids ) . '#' . implode( ',', $visit_ids ) . '#' . implode( ',', $revisit_ids ) . '#' . implode( ',', $click_ids ) . '#' . implode( ',', $trailer_ids ) ),
	);
	$out['genre_shares'] = $positives ? abh_taste_genre_shares( $out ) : array();
	if ( $user_id > 0 ) {
		$profiles[ $user_id ] = $out;
	}
	return $out;
}

define( 'ABH_TASTE_HIDDEN_META', 'abh_taste_hidden' );
define( 'ABH_TASTE_HIDDEN_CAP', 200 );
define( 'ABH_TASTE_SEEN_META', 'abh_taste_seen' );
define( 'ABH_TASTE_SEEN_CAP', 400 );
define( 'ABH_TASTE_PASSED_META', 'abh_taste_passed' );
define( 'ABH_TASTE_PASSED_CAP', 200 );
define( 'ABH_TASTE_VISITS_META', 'abh_taste_visits' );
define( 'ABH_TASTE_VISITS_CAP', 80 );
define( 'ABH_TASTE_REVISIT_META', 'abh_taste_revisit' );
define( 'ABH_TASTE_REVISIT_CAP', 80 );
define( 'ABH_TASTE_CLICK_META', 'abh_taste_clicks' );
define( 'ABH_TASTE_CLICK_CAP', 80 );
define( 'ABH_TASTE_TRAILER_META', 'abh_taste_trailers' );
define( 'ABH_TASTE_TRAILER_CAP', 80 );
define( 'ABH_TASTE_UNDO_META', 'abh_taste_undo' );
define( 'ABH_TASTE_UNDO_CAP', 8 );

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

function abh_taste_seen_ids( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_TASTE_SEEN_META, true );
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

/**
 * Mark already-shown picks so a later fill cannot send them again.
 *
 * @param int               $user_id Member.
 * @param array<int|string,true> $have Skip set, post ids and tmdb:{id} keys.
 */
function abh_taste_remember_seen_in( $user_id, array &$have ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	$ids = abh_taste_seen_ids( $user_id );
	if ( ! $ids ) {
		return;
	}
	if ( function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_map( 'intval', $ids ), false, true );
	}
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$have[ $id ] = true;
		$tmdb        = abh_taste_movie_tmdb( $id );
		if ( $tmdb !== '' ) {
			$have[ 'tmdb:' . $tmdb ] = true;
		}
	}
}

function abh_taste_mark_seen( $user_id, $ids ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$have = abh_taste_seen_ids( $user_id );
	foreach ( (array) $ids as $id ) {
		$id = is_array( $id ) && isset( $id['id'] ) ? (int) $id['id'] : (int) $id;
		if ( $id > 0 ) {
			$have[] = $id;
		}
	}
	$have = array_values( array_unique( array_filter( array_map( 'intval', $have ) ) ) );
	if ( count( $have ) > ABH_TASTE_SEEN_CAP ) {
		$have = array_slice( $have, -1 * ABH_TASTE_SEEN_CAP );
	}
	update_user_meta( $user_id, ABH_TASTE_SEEN_META, $have );
	return $have;
}

function abh_taste_id_meta_list( $user_id, $key ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || $key === '' ) {
		return array();
	}
	$raw = get_user_meta( $user_id, $key, true );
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

function abh_taste_id_meta_push( $user_id, $key, $ids, $cap ) {
	$user_id = (int) $user_id;
	$cap     = max( 1, (int) $cap );
	if ( $user_id < 1 || $key === '' ) {
		return array();
	}
	$have = abh_taste_id_meta_list( $user_id, $key );
	foreach ( (array) $ids as $id ) {
		$id = is_array( $id ) && isset( $id['id'] ) ? (int) $id['id'] : (int) $id;
		if ( $id > 0 ) {
			$have[] = $id;
		}
	}
	$have = array_values( array_unique( array_filter( array_map( 'intval', $have ) ) ) );
	if ( count( $have ) > $cap ) {
		$have = array_slice( $have, -1 * $cap );
	}
	update_user_meta( $user_id, $key, $have );
	return $have;
}

function abh_taste_passed_ids( $user_id ) {
	return abh_taste_id_meta_list( $user_id, ABH_TASTE_PASSED_META );
}

function abh_taste_mark_pass( $user_id, $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$have = abh_taste_id_meta_push( $user_id, ABH_TASTE_PASSED_META, array( $movie_id ), ABH_TASTE_PASSED_CAP );
	abh_taste_mark_seen( $user_id, array( $movie_id ) );
	return $have;
}

function abh_taste_visit_ids( $user_id ) {
	return abh_taste_id_meta_list( $user_id, ABH_TASTE_VISITS_META );
}

function abh_taste_mark_visit( $user_id, $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	return abh_taste_id_meta_push( $user_id, ABH_TASTE_VISITS_META, array( $movie_id ), ABH_TASTE_VISITS_CAP );
}

function abh_taste_revisit_ids( $user_id ) {
	return abh_taste_id_meta_list( $user_id, ABH_TASTE_REVISIT_META );
}

function abh_taste_mark_revisit( $user_id, $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	return abh_taste_id_meta_push( $user_id, ABH_TASTE_REVISIT_META, array( $movie_id ), ABH_TASTE_REVISIT_CAP );
}

function abh_taste_click_ids( $user_id ) {
	return abh_taste_id_meta_list( $user_id, ABH_TASTE_CLICK_META );
}

function abh_taste_mark_click( $user_id, $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	return abh_taste_id_meta_push( $user_id, ABH_TASTE_CLICK_META, array( $movie_id ), ABH_TASTE_CLICK_CAP );
}

function abh_taste_trailer_weight( $seconds ) {
	$weights = abh_taste_weights();
	$seconds = max( 0, (int) $seconds );
	return (float) $weights['trailer'] + min( (float) $weights['trailer_sec_cap'], $seconds * (float) $weights['trailer_sec'] );
}

function abh_taste_trailer_times( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_TASTE_TRAILER_META, true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $id => $seconds ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$out[ $id ] = max( 0, (int) $seconds );
	}
	return $out;
}

function abh_taste_mark_trailer( $user_id, $movie_id, $seconds = 0 ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	$seconds  = max( 0, min( 600, (int) $seconds ) );
	if ( $user_id < 1 || $movie_id < 1 ) {
		return array();
	}
	$have = abh_taste_trailer_times( $user_id );
	$prev = isset( $have[ $movie_id ] ) ? (int) $have[ $movie_id ] : 0;
	unset( $have[ $movie_id ] );
	$have[ $movie_id ] = max( $prev, $seconds );
	if ( count( $have ) > ABH_TASTE_TRAILER_CAP ) {
		$have = array_slice( $have, -1 * ABH_TASTE_TRAILER_CAP, null, true );
	}
	update_user_meta( $user_id, ABH_TASTE_TRAILER_META, $have );
	return $have;
}

function abh_taste_unhide( $user_id, $movie_id ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	if ( $user_id < 1 || $movie_id < 1 ) {
		return array();
	}
	$ids = array();
	foreach ( abh_taste_hidden_ids( $user_id ) as $id ) {
		if ( (int) $id !== $movie_id ) {
			$ids[] = (int) $id;
		}
	}
	update_user_meta( $user_id, ABH_TASTE_HIDDEN_META, $ids );
	return $ids;
}

function abh_taste_undo_stack( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_TASTE_UNDO_META, true );
	return is_array( $raw ) ? array_values( $raw ) : array();
}

function abh_taste_undo_push( $user_id, $entry ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! is_array( $entry ) ) {
		return array();
	}
	$kind = isset( $entry['kind'] ) ? (string) $entry['kind'] : '';
	if ( ! in_array( $kind, array( 'hide', 'someday', 'watch', 'love' ), true ) ) {
		return abh_taste_undo_stack( $user_id );
	}
	$stack   = abh_taste_undo_stack( $user_id );
	$stack[] = array(
		'kind'     => $kind,
		'movie_id' => isset( $entry['movie_id'] ) ? (int) $entry['movie_id'] : 0,
		'tmdb'     => isset( $entry['tmdb'] ) ? (string) $entry['tmdb'] : '',
		'index'    => isset( $entry['index'] ) ? max( 0, (int) $entry['index'] ) : 0,
		'library'  => isset( $entry['library'] ) && is_array( $entry['library'] ) ? $entry['library'] : array(),
	);
	if ( count( $stack ) > ABH_TASTE_UNDO_CAP ) {
		$stack = array_slice( $stack, -1 * ABH_TASTE_UNDO_CAP );
	}
	update_user_meta( $user_id, ABH_TASTE_UNDO_META, $stack );
	return $stack;
}

function abh_taste_library_snapshot( $user_id, $tmdb ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 || $tmdb === '' || ! function_exists( 'abh_library_get_by_tmdb' ) ) {
		return array( 'existed' => false );
	}
	$row = abh_library_get_by_tmdb( $user_id, $tmdb );
	if ( ! $row ) {
		return array( 'existed' => false );
	}
	return array(
		'existed' => true,
		'id'      => (int) $row['id'],
		'watched' => function_exists( 'abh_library_row_watched' ) ? (int) abh_library_row_watched( $row ) : 0,
		'loved'   => function_exists( 'abh_library_row_loved' ) ? (int) abh_library_row_loved( $row ) : 0,
		'queued'  => function_exists( 'abh_library_row_queued' ) ? (int) abh_library_row_queued( $row ) : 0,
	);
}

function abh_taste_undo_library( $user_id, $entry ) {
	$user_id = (int) $user_id;
	$tmdb    = isset( $entry['tmdb'] ) ? (string) $entry['tmdb'] : '';
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
	if ( $user_id < 1 || $tmdb === '' || ! function_exists( 'abh_library_get_by_tmdb' ) ) {
		return;
	}
	$prev = isset( $entry['library'] ) && is_array( $entry['library'] ) ? $entry['library'] : array();
	$row  = abh_library_get_by_tmdb( $user_id, $tmdb );
	if ( empty( $prev['existed'] ) ) {
		if ( $row && function_exists( 'abh_library_delete_row' ) ) {
			abh_library_delete_row( (int) $row['id'], $user_id );
		}
		return;
	}
	if ( ! function_exists( 'abh_library_save' ) ) {
		return;
	}
	abh_library_save(
		$user_id,
		array(
			'tmdb_id' => $tmdb,
			'watched' => ! empty( $prev['watched'] ) ? 1 : 0,
			'loved'   => ! empty( $prev['loved'] ) ? 1 : 0,
			'queued'  => ! empty( $prev['queued'] ) ? 1 : 0,
		)
	);
}

function abh_taste_undo_last( $user_id ) {
	$user_id = (int) $user_id;
	$stack   = abh_taste_undo_stack( $user_id );
	if ( $user_id < 1 || ! $stack ) {
		return array();
	}
	$entry = array_pop( $stack );
	update_user_meta( $user_id, ABH_TASTE_UNDO_META, $stack );
	$kind     = isset( $entry['kind'] ) ? (string) $entry['kind'] : '';
	$movie_id = isset( $entry['movie_id'] ) ? (int) $entry['movie_id'] : 0;
	if ( 'hide' === $kind && $movie_id > 0 ) {
		abh_taste_unhide( $user_id, $movie_id );
	} elseif ( in_array( $kind, array( 'someday', 'watch', 'love', 'queue' ), true ) ) {
		abh_taste_undo_library( $user_id, $entry );
	}
	$html  = '';
	$index = isset( $entry['index'] ) ? max( 0, (int) $entry['index'] ) : 0;
	if ( $movie_id > 0 ) {
		$item = abh_taste_item_payload( $movie_id, 0, array() );
		if ( $item ) {
			$html = abh_taste_tile_markup( $item, $user_id );
			$desk = abh_taste_read_desk( $user_id );
			$out  = array();
			foreach ( (array) $desk as $row ) {
				$id = is_array( $row ) && isset( $row['id'] ) ? (int) $row['id'] : 0;
				if ( $id !== $movie_id ) {
					$out[] = $row;
				}
			}
			$at = min( $index, count( $out ) );
			array_splice( $out, $at, 0, array( $item ) );
			abh_taste_write_desk( $user_id, $out );
			if ( function_exists( 'abh_home_picks_place' ) ) {
				abh_home_picks_place( $user_id, $item, $index );
			}
		}
	}
	return array(
		'html'     => $html,
		'can_undo' => (bool) $stack,
		'movie_id' => $movie_id,
		'index'    => $index,
		'counts'   => function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts( $user_id ) : array(),
	);
}

function abh_taste_undo_clear( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	delete_user_meta( $user_id, ABH_TASTE_UNDO_META );
}

function abh_taste_library_owned( $user_id ) {
	static $owned_by_user = array();
	$user_id              = (int) $user_id;
	if ( $user_id > 0 && isset( $owned_by_user[ $user_id ] ) ) {
		return $owned_by_user[ $user_id ];
	}
	$posts         = array();
	$tmdbs         = array();
	$queued_posts  = array();
	$queued_tmdbs  = array();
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
		if ( ! empty( $row['queued'] ) ) {
			if ( $post > 0 ) {
				$queued_posts[ $post ] = $post;
			}
			if ( $tmdb !== '' ) {
				$queued_tmdbs[ $tmdb ] = $tmdb;
			}
		}
	}
	$owned = array(
		'posts'        => $posts,
		'tmdbs'        => $tmdbs,
		'queued_posts' => $queued_posts,
		'queued_tmdbs' => $queued_tmdbs,
	);
	if ( $user_id > 0 ) {
		$owned_by_user[ $user_id ] = $owned;
	}
	return $owned;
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
 * Lane caps come from the library when they are passed in: one animation
 * title is not two of six seats.
 *
 * @param array $items Payload items.
 * @param int   $visible Seats the member sees at once.
 * @param array<string,int> $lane_caps Distinctive genre => max visible seats.
 * @return array
 */
function abh_taste_spread( $items, $visible = 6, $lane_caps = array() ) {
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
		$cap = 2;
		if ( is_array( $lane_caps ) && isset( $lane_caps[ $lane ] ) ) {
			$cap = (int) $lane_caps[ $lane ];
		} elseif ( is_array( $lane_caps ) && $lane_caps && $lane !== 'other' ) {
			$cap = 0;
		}
		if ( $count >= $cap ) {
			$held[] = $item;
			continue;
		}
		$coll = '';
		$cid  = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $cid > 0 ) {
			$coll = strtolower( trim( (string) get_post_meta( $cid, 'cf_collection_name', true ) ) );
		}
		if ( $coll !== '' ) {
			$same_coll = 0;
			foreach ( $out as $seen ) {
				$sid = is_array( $seen ) && isset( $seen['id'] ) ? (int) $seen['id'] : 0;
				if ( $sid > 0 && strtolower( trim( (string) get_post_meta( $sid, 'cf_collection_name', true ) ) ) === $coll ) {
					$same_coll++;
				}
			}
			if ( $same_coll >= 1 ) {
				$held[] = $item;
				continue;
			}
		}
		$origin = abh_taste_item_origin( $item );
		if ( $origin !== '' ) {
			$same = 0;
			foreach ( $out as $seen ) {
				if ( abh_taste_item_origin( $seen ) === $origin ) {
					$same++;
				}
			}
			if ( $same >= 2 ) {
				$held[] = $item;
				continue;
			}
		}
		$out[] = $item;
	}
	while ( count( $out ) < $visible && $held ) {
		$out[] = array_shift( $held );
	}
	foreach ( $held as $item ) {
		$out[] = $item;
	}
	return $out;
}

function abh_taste_item_origin( $item ) {
	$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
	if ( $id < 1 ) {
		return '';
	}
	$codes = array_values(
		array_filter(
			array_map(
				'strtoupper',
				array_map( 'trim', preg_split( '/\s*,\s*/', (string) get_post_meta( $id, 'cf_origin_country', true ) ) )
			)
		)
	);
	if ( isset( $codes[0] ) && $codes[0] !== '' ) {
		return (string) $codes[0];
	}
	return abh_taste_is_us_picture( $id ) ? 'US' : '';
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
	abh_taste_undo_push(
		$user_id,
		array(
			'kind'     => 'hide',
			'movie_id' => $movie_id,
			'tmdb'     => abh_taste_movie_tmdb( $movie_id ),
			'index'    => isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 0,
		)
	);
	if ( function_exists( 'abh_taste_leave_picks' ) ) {
		abh_taste_leave_picks( $user_id, $movie_id, abh_taste_movie_tmdb( $movie_id ) );
	}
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
	// Studio-era American pictures often list only the production shingle
	// (Moulin for Moby Dick, financed by Warner Bros). A multi-million-dollar
	// US budget before 1967 was not an independent film. Later tentpoles do
	// the same trick — Superman II is Dovemead / Salkind, $54M, no Warner on
	// the company line — so a US budget of $15M is studio-scale whenever it
	// shows up (The Fly / The Fly II sit here as Brooksfilms, no Fox on the
	// company line).
	$year   = (int) get_post_meta( $id, 'cf_release_year', true );
	$budget = (int) get_post_meta( $id, 'cf_budget', true );
	$lang   = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	$english = ( $lang === '' || $lang === 'en' );
	// Ella Enchanted is Ireland/UK on paper and $31M; the US-only budget
	// gate treated it as world cinema. English at this scale is studio.
	if ( $english && $budget >= 15000000 ) {
		return true;
	}
	// A studio homepage is the same claim at a lower budget: Focus Features
	// putting The Book of Henry on its own domain is not an independent film
	// just because Sidney Kimmel is the name on the company line. Wet Hot
	// American Summer is also a Focus URL, at $5M, so the floor is $10M —
	// studio-scale on a studio site, not every prestige pickup. Searchlight
	// and Sony Classics stay out of the host list, the same carve-out as
	// abh_tmdb_company_is_major().
	if ( $english && $budget >= 10000000 && abh_taste_homepage_is_major_studio( $id ) ) {
		return true;
	}
	if ( abh_taste_is_us_picture( $id ) ) {
		if ( $year > 0 && $year <= 1966 && $budget >= 3000000 ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the film already made real money: a hit, not a pick from the catalog
 * tail. Budget is the studio-scale test; this is the other side of the ledger.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_box_office_hit( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	return (int) get_post_meta( $id, 'cf_revenue', true ) >= ABH_TASTE_HIT_REVENUE;
}

/**
 * Whether the film's official site is a major studio's own property.
 *
 * Production companies often list only the shingle. The homepage still names
 * the studio that released it. Specialty-label hosts (Searchlight, Sony
 * Classics) are not majors here.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_homepage_is_major_studio( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$home = trim( (string) get_post_meta( $id, 'cf_homepage', true ) );
	if ( $home === '' ) {
		return false;
	}
	$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
	if ( $host === '' ) {
		return false;
	}
	$host = preg_replace( '/^www\./', '', $host );
	if ( strpos( $host, 'searchlight' ) !== false || strpos( $host, 'sonyclassics' ) !== false ) {
		return false;
	}
	foreach ( array(
		'focusfeatures.com',
		'universalpictures.com',
		'universalstudios.com',
		'warnerbros.com',
		'warnerbros.co.uk',
		'paramount.com',
		'paramountpictures.com',
		'paramountmovies.com',
		'paramountplus.com',
		'sonypictures.com',
		'20thcenturystudios.com',
		'foxmovies.com',
		'disney.com',
		'disneyplus.com',
		'disney.go.com',
		'mgm.com',
		'lionsgate.com',
		'dreamworks.com',
		'dreamworksanimation.com',
		'newline.com',
		'newlinecinema.com',
		'miramax.com',
		'columbiapictures.com',
	) as $needle ) {
		if ( $host === $needle || substr( $host, -strlen( $needle ) - 1 ) === '.' . $needle ) {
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
	// A Universal picture shot in Spanish on the same lot (Drácula, 1931) is
	// still a studio film. Language only excuses a major when the picture is
	// not American.
	if ( abh_taste_is_us_picture( $id ) ) {
		return true;
	}
	$lang = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	if ( $lang !== '' && $lang !== 'en' ) {
		return false;
	}
	return true;
}

/**
 * Whether the catalog treats this as an American picture.
 *
 * Origin country is the author; production countries can be financing. US on
 * a short origin list is enough to call it American for mixing, so a US indie
 * that shot in Canada is not filed as world cinema. US as one of three or more
 * origin countries is a co-producer, not the author.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_us_picture( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$origin = array_values(
		array_filter(
			array_map(
				'strtoupper',
				array_map(
					'trim',
					preg_split( '/\s*,\s*/', (string) get_post_meta( $id, 'cf_origin_country', true ) )
				)
			)
		)
	);
	if ( in_array( 'US', $origin, true ) ) {
		return count( $origin ) < 3;
	}
	if ( $origin ) {
		return false;
	}
	$countries = function_exists( 'abh_movie_related_country_set' ) ? abh_movie_related_country_set( $id ) : array();
	return isset( $countries['US'] ) || isset( $countries['us'] )
		|| isset( $countries['united states'] ) || isset( $countries['united states of america'] );
}

function abh_taste_release_year( $id ) {
	return (int) get_post_meta( (int) $id, 'cf_release_year', true );
}

function abh_taste_country_line( $id ) {
	$id    = (int) $id;
	$names = array_filter( array_map( 'trim', preg_split( '/\s*,\s*/', (string) get_post_meta( $id, 'cf_production_countries', true ) ) ) );
	if ( $names ) {
		return implode( ', ', array_values( array_unique( $names ) ) );
	}
	$codes = array_filter( array_map( 'trim', preg_split( '/\s*,\s*/', (string) get_post_meta( $id, 'cf_origin_country', true ) ) ) );
	foreach ( $codes as $code ) {
		$label = ( strlen( $code ) === 2 && function_exists( 'abh_offers_country_name' ) )
			? abh_offers_country_name( $code )
			: $code;
		if ( $label !== '' ) {
			$names[] = $label;
		}
	}
	return implode( ', ', array_values( array_unique( $names ) ) );
}

function abh_taste_in_us_priority_era( $id ) {
	$year = abh_taste_release_year( $id );
	return $year >= (int) ABH_TASTE_US_ERA_FROM && $year <= (int) ABH_TASTE_US_ERA_TO;
}

/**
 * Later entries in a series: Halloween III sits in the Halloween Collection
 * and is tagged a sequel. The first Halloween is still an independent picture.
 * Being in a collection is not enough — Repo Man is in The Repo Collection.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_series_followup( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$kw = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	if ( $kw !== '' && preg_match( '/\bsequels?\b/', $kw ) ) {
		return true;
	}
	$index = (int) get_post_meta( $id, 'cf_collection_part_index', true );
	if ( $index > 0 ) {
		return $index > 1;
	}
	$coll = trim( (string) get_post_meta( $id, 'cf_collection_name', true ) );
	if ( $coll === '' ) {
		return false;
	}
	$base = trim( (string) preg_replace( '/\s+(collection|trilogy|series|filmreihe|triple)$/i', '', $coll ) );
	if ( $base === '' ) {
		return false;
	}
	$title = trim(
		wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) )
	);
	if ( abh_taste_title_is_numbered_followup( $title, $base ) ) {
		return true;
	}
	// "Center Stage: Turn It Up" is still a sequel when the collection is
	// "Center Stage Collection" and the title never carries a II / Part 2.
	$title_w = abh_taste_title_norm_words( $title );
	$base_w  = abh_taste_title_norm_words( $base );
	$n       = count( $base_w );
	return $n > 0 && count( $title_w ) > $n && array_slice( $title_w, 0, $n ) === $base_w;
}

function abh_taste_title_norm_words( $text ) {
	$text = strtolower( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
	$text = preg_replace( '/[^a-z0-9]+/', ' ', $text );
	$stop = array( 'the' => true, 'a' => true, 'an' => true, 'and' => true, 'of' => true );
	$out  = array();
	foreach ( preg_split( '/\s+/', trim( (string) $text ) ) as $word ) {
		if ( $word === '' || isset( $stop[ $word ] ) ) {
			continue;
		}
		$out[] = $word;
	}
	return $out;
}

function abh_taste_has_sequel_mark( $words ) {
	$marks = array(
		'ii' => true, 'iii' => true, 'iv' => true, 'v' => true, 'vi' => true,
		'vii' => true, 'viii' => true, 'ix' => true, 'x' => true,
		'part' => true, 'episode' => true, 'chapter' => true, 'volume' => true, 'vol' => true,
	);
	foreach ( (array) $words as $i => $word ) {
		if ( isset( $marks[ $word ] ) ) {
			return true;
		}
		if ( preg_match( '/^[2-9]$|^1[0-9]$/', $word ) ) {
			return true;
		}
		if ( $i > 0 && preg_match( '/^(part|episode|chapter|vol|volume)$/', (string) $words[ $i - 1 ] ) ) {
			return true;
		}
	}
	return false;
}

function abh_taste_title_is_numbered_followup( $title, $base ) {
	$title_w = abh_taste_title_norm_words( $title );
	$base_w  = abh_taste_title_norm_words( $base );
	if ( ! $title_w || ! $base_w ) {
		return false;
	}
	$share = array_intersect( $title_w, $base_w );
	if ( ! $share ) {
		return false;
	}
	return abh_taste_has_sequel_mark( $title_w ) && ! abh_taste_has_sequel_mark( $base_w );
}

/**
 * Post id on a taste or home-picks payload.
 *
 * Home tapes store `movie_post_id`; ranking items store `id`. Mixers have to
 * read both or a persisted carousel of world cinema never counts as mixed.
 *
 * @param array $item Payload.
 * @return int
 */
function abh_taste_payload_id( $item ) {
	if ( ! is_array( $item ) ) {
		return 0;
	}
	if ( ! empty( $item['id'] ) ) {
		return (int) $item['id'];
	}
	if ( ! empty( $item['movie_post_id'] ) ) {
		return (int) $item['movie_post_id'];
	}
	return 0;
}

/**
 * US-made, not a major studio — the independent American film the row is short of.
 *
 * Year is a ranking preference (`abh_taste_prefer_us_era_window`), not a gate:
 * a 2011 Sundance title is still the American independent the mix is missing.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_american_indie( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! abh_taste_is_us_picture( $id ) || abh_taste_is_hollywood_studio( $id ) ) {
		return false;
	}
	if ( abh_taste_is_event_recording( $id ) || abh_taste_is_tv_centered( $id ) || abh_taste_is_series_followup( $id ) || abh_taste_is_major_franchise( $id ) || abh_taste_is_kids_franchise( $id ) ) {
		return false;
	}
	if ( abh_taste_is_short( $id ) ) {
		return false;
	}
	if ( abh_taste_is_box_office_hit( $id ) ) {
		return false;
	}
	return ! abh_taste_has_major_studio( $id );
}

/**
 * Tagged as anime (the keyword, or animation from manga). Original Japanese
 * animation without a collection sequel still qualifies as world cinema.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_anime_tagged( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$keywords = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	if ( preg_match( '/\banime\b/', $keywords ) ) {
		return true;
	}
	$genres = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	return (bool) ( preg_match( '/\banimation\b/', $genres ) && preg_match( '/\bbased on manga\b/', $keywords ) );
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
 * Wrestling cards, concert tapes, and music documentaries are not movies
 * the row should recommend. A narrative film about wrestling still qualifies;
 * "Pro Wrestling" as a keyword, or an overview that says it was a promoted
 * event, is the Marigold Golden Garden shape. A Music+Documentary tag is a
 * concert film or a band making-of, not a picture.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_event_recording( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$blob = strtolower(
		wp_strip_all_tags(
			html_entity_decode(
				get_the_title( $id ) . ' ' .
				(string) get_post_meta( $id, 'cf_collection_name', true ) . ' ' .
				(string) get_post_meta( $id, 'cf_keywords', true ) . ' ' .
				(string) get_post_meta( $id, 'cf_overview', true ) . ' ' .
				(string) get_post_meta( $id, 'cf_genres', true ),
				ENT_QUOTES,
				'UTF-8'
			)
		)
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
		'stand-up comedy',
		'standup comedy',
		'stand up comedy',
		'comedy special',
		'recorded live performance',
		'opera live performance',
		'metropolitan opera',
		'live from the met',
		'royal opera house',
		'live in hd',
		'television special',
		'tv special',
		'nbc special',
		'sketch comedy',
		// A live Q&A tape (Sold Out: A Threevening with Kevin Smith) is Comedy
		// + Documentary with no "concert" or "stand-up" in the overview.
		'evening with',
		'q&a',
		'q & a',
		'q and a',
	) as $needle ) {
		if ( $needle !== '' && strpos( $blob, $needle ) !== false ) {
			return true;
		}
	}
	if ( preg_match( '/\bconcerts?\b/', $blob ) ) {
		return true;
	}
	$genres = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	if ( preg_match( '/\bmusic\b/', $genres ) && preg_match( '/\bdocumentary\b/', $genres ) ) {
		return true;
	}
	// Jackass / Nitro Circus: a stunt-show tape filed as Comedy+Documentary.
	// "Stuntman" on a narrative film (The Fall, Night Moves) is not this.
	$keywords = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	if ( preg_match( '/\bcomedy\b/', $genres ) && preg_match( '/\bdocumentary\b/', $genres ) && preg_match( '/\bstunt\b/', $keywords ) ) {
		return true;
	}
	$companies = strtolower( (string) get_post_meta( $id, 'cf_production_companies', true ) );
	if ( strpos( $companies, 'metropolitan opera' ) !== false || strpos( $companies, 'royal opera house' ) !== false ) {
		return true;
	}
	$home = trim( (string) get_post_meta( $id, 'cf_homepage', true ) );
	$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	if ( $host === 'metopera.org' || substr( $host, -strlen( 'metopera.org' ) - 1 ) === '.metopera.org' ) {
		return true;
	}
	return false;
}

/**
 * TV specials and series spin-offs: a Steve Martin NBC hour, a Babylon 5
 * pilot. Theatrical films that grew out of a show (Fire Walk With Me) stay in.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_tv_centered( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$title      = strtolower( wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) );
	$genres     = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	$keywords   = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	$overview   = strtolower( (string) get_post_meta( $id, 'cf_overview', true ) );
	$companies  = strtolower( (string) get_post_meta( $id, 'cf_production_companies', true ) );
	$collection = strtolower( (string) get_post_meta( $id, 'cf_collection_name', true ) );
	// Recut TV: "Edited From Tv Series" used to wait for a US network or a
	// TV Movie genre, so a Japanese compilation of season-one episodes
	// (Demon Slayer Mt. Natagumo Arc) walked in as world cinema. Fire Walk
	// With Me is "based on" a series and stays on the later path.
	if ( preg_match( '/\bedited from tv series\b/', $keywords ) ) {
		return true;
	}
	if ( strpos( $collection, 'compilation' ) !== false ) {
		return true;
	}
	if ( preg_match( '/\bcompilation\b/', $keywords ) && preg_match( '/\b(?:animation|anime)\b/', $genres . ' ' . $keywords ) ) {
		return true;
	}
	// "Naruto the Movie:" / "xxxHOLiC The Movie:" is the TV-anime naming
	// for a side story, not Akira or Persepolis.
	if ( preg_match( '/\bthe movie\b/', $title ) && ( preg_match( '/\banime\b/', $keywords ) || ( preg_match( '/\banimation\b/', $genres ) && preg_match( '/\bbased on manga\b/', $keywords ) ) ) ) {
		return true;
	}
	if ( preg_match( '/\bbaywatch\b/', $title ) ) {
		return true;
	}
	if ( preg_match( '/\bsabrina the teenage witch\b/', $title ) ) {
		return true;
	}
	$tv_movie   = (bool) preg_match( '/\btv movie\b/', $genres );
	$from_show  = (bool) preg_match( '/\b(?:based on|edited from) tv series\b/', $keywords );
	if ( $tv_movie && ( preg_match( '/\bbiograph/', $keywords ) || preg_match( '/\bthe .+ story\b/', $title ) ) ) {
		return true;
	}
	if ( $tv_movie ) {
		$plain = array();
		foreach ( preg_split( '/\s*,\s*/', $genres ) as $genre ) {
			$genre = trim( $genre );
			if ( $genre === '' || $genre === 'tv movie' ) {
				continue;
			}
			$plain[ $genre ] = true;
		}
		$movie_of_the_week = array(
			'drama'       => true,
			'romance'     => true,
			'family'      => true,
			'history'     => true,
			'documentary' => true,
		);
		if ( $plain && ! array_diff_key( $plain, $movie_of_the_week ) ) {
			return true;
		}
		// Hallmark / Disney Channel family pictures (Snow Queen, 2002) add
		// Fantasy or Adventure and slip the movie-of-the-week list, then walk
		// into Picks as American independents because the company line is
		// blank. A Soviet teleplay tagged Family is still world cinema.
		if ( isset( $plain['family'] ) && abh_taste_is_us_picture( $id ) ) {
			$lang = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
			if ( $lang === '' || $lang === 'en' ) {
				return true;
			}
		}
	}
	if ( preg_match( '/\bspecial\b/', $title ) && ( $tv_movie || strpos( $genres, 'documentary' ) !== false ) ) {
		return true;
	}
	if ( preg_match( '/\ba .+\bspecial\b/', $title ) ) {
		return true;
	}
	if ( $tv_movie && $from_show ) {
		return true;
	}
	if ( preg_match( '/\b(?:universal|abc|nbc|cbs|fox|disney|warner bros\.?|paramount|sony|mgm|columbia|20th)\s+television\b/', $companies ) ) {
		return true;
	}
	// Streamer and TV houses, even when TMDB files the result as a movie:
	// Girl Haunts Boy is Fifth Season, developed for HBO, sold to Netflix.
	if ( preg_match( '/\b(?:fifth season|endeavor content)\b/', $companies ) ) {
		return true;
	}
	if ( preg_match( '/\b(?:hbo max|hbo films|home box office|\bhbo\b|showtime networks|mtv films|mtv entertainment)\b/', $companies ) ) {
		return true;
	}
	// Hallmark Channel / Movies & Mysteries. The Good Witch's Wonder has a
	// blank company line and a Hallmark URL; Aurora Teagarden Mysteries adds
	// Crime so it is not a movie-of-the-week; both walk in as American
	// independents. A PBS telefilm does not live on a Hallmark host.
	// Front Street is Hallmark's Vancouver mill (Surprised by Love adds Comedy
	// and slips movie-of-the-week). MarVista is the Lifetime / ViX mill
	// (¿Quieres ser mi hijo? is Comedy/Romance with no TV Movie genre at all).
	// ACE Entertainment is the Netflix YA mill (Hello, Goodbye, and Everything
	// in Between; The Kissing Booth) with no TV Movie genre and a netflix.com
	// title URL TMDB copied as the homepage.
	if ( preg_match( '/\b(?:hallmark|marvista|front street pictures|ace entertainment)\b/', $companies ) ) {
		return true;
	}
	$home = trim( (string) get_post_meta( $id, 'cf_homepage', true ) );
	$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	if ( $host !== '' && strpos( $host, 'hallmark' ) !== false ) {
		return true;
	}
	if ( ! $from_show && ! $tv_movie ) {
		return false;
	}
	$network = (bool) preg_match(
		'/\b(sci-fi channel|syfy|nbc|cbs|abc television|fox network|the cw|cartoon network|nickelodeon|disney channel|bbc|itv|channel 4|hbo|showtime|usa network|netflix|hulu|peacock|apple tv)\b/',
		$companies
	);
	$pilot = (bool) preg_match(
		'/\b(feature-length pilot|pilot (?:for|episode)|television (?:movie|film|pilot)|made(?: |-)for(?: |-)tv)\b/',
		$overview
	);
	return $network || $pilot;
}

/**
 * Hallmark / Netflix Christmas rom-coms. A California Christmas is the shape:
 * recent US holiday romance filed as a movie. Die Hard and A Christmas Story
 * are older and stay in.
 */
function abh_taste_is_holiday_mill( $id ) {
	$id = (int) $id;
	if ( $id < 1 || ! abh_taste_is_us_picture( $id ) ) {
		return false;
	}
	$year = abh_taste_release_year( $id );
	if ( $year > 0 && $year < 2012 ) {
		return false;
	}
	$title    = strtolower( wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) );
	$keywords = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	$genres   = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	$blob     = $title . ' ' . $keywords;
	if ( ! preg_match( '/\b(?:christmas|hallmark|holiday romance|holiday movie)\b/', $blob ) ) {
		return false;
	}
	return (bool) preg_match( '/\b(?:comedy|romance)\b/', $genres );
}

function abh_taste_runtime_minutes( $id ) {
	$id  = (int) $id;
	$raw = (string) get_post_meta( $id, 'cf_runtime', true );
	if ( $raw === '' ) {
		$raw = (string) get_post_meta( $id, 'cf_runtime_minutes', true );
	}
	if ( preg_match( '/(\d+)/', $raw, $m ) ) {
		return (int) $m[1];
	}
	return 0;
}

/**
 * Academy-length short, or tagged as one. Features stay out of this gate.
 */
function abh_taste_is_short( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$minutes = abh_taste_runtime_minutes( $id );
	if ( $minutes > 0 && $minutes <= 40 ) {
		return true;
	}
	$blob = strtolower(
		(string) get_post_meta( $id, 'cf_genres', true ) . ' ' . (string) get_post_meta( $id, 'cf_keywords', true )
	);
	return (bool) preg_match( '/\bshort(?:\s+film)?\b/', $blob );
}

/**
 * Preschool Bible cartoons (VeggieTales) are not the row. A family film that
 * is not a ministry franchise still qualifies.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_kids_franchise( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$blob = strtolower(
		get_the_title( $id ) . ' ' .
		(string) get_post_meta( $id, 'cf_production_companies', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_keywords', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_overview', true )
	);
	foreach ( array( 'veggietales', 'veggie tales', 'big idea productions', 'sunday morning values', 'flintstones', 'hanna-barbera', 'hannah barbera', 'asterix', 'obelix', 'smurfs', 'the smurfs' ) as $needle ) {
		if ( $needle !== '' && strpos( $blob, $needle ) !== false ) {
			return true;
		}
	}
	// Pokémon-shaped: a Family animation spun off a game, including Yo-kai Watch.
	$genres = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	if ( preg_match( '/\bfamily\b/', $genres ) && preg_match( '/\banimation\b/', $genres ) ) {
		$kw = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
		if ( strpos( $kw, 'based on video game' ) !== false || strpos( $blob, 'yo-kai' ) !== false || strpos( $blob, 'yokai' ) !== false || strpos( $blob, 'youkai' ) !== false ) {
			return true;
		}
	}
	return false;
}

/**
 * Live-action children's-book adaptations (the 2014 Kiki remake). The Ghibli
 * original is animation without that keyword and still qualifies.
 */
function abh_taste_is_kids_book_picture( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$genres = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	$kw     = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	if ( ! preg_match( '/\bbased on children\'s book\b/', $kw ) ) {
		return false;
	}
	if ( preg_match( '/\banimation\b/', $genres ) ) {
		return false;
	}
	return (bool) preg_match( '/\b(?:family|adventure|fantasy|comedy)\b/', $genres );
}

/**
 * Household toy/TV franchises (Pokémon and its cousins). Godzilla, Zatoichi,
 * Hammer, and other series the catalog is for still qualify.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_major_franchise( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$blob = strtolower(
		wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) . ' ' .
		(string) get_post_meta( $id, 'cf_collection_name', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_keywords', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_production_companies', true )
	);
	foreach ( array(
		'pokemon',
		'pokémon',
		'yo-kai watch',
		'yokai watch',
		'youkai watch',
		'digimon',
		'doraemon',
		'yu-gi-oh',
		'yugioh',
		'yu gi oh',
		'super sentai',
		'power rangers',
		'kamen rider',
		'ultraman',
		'crayon shin',
		'my hero academia',
		'dragon ball',
		'one piece',
		'naruto',
		'demon slayer',
		'kimetsu no yaiba',
		'detective conan',
		'case closed',
		'paw patrol',
		'my little pony',
		'gundam',
		'sazer-x',
		'sazer x',
		'super star fleet',
		'american pie',
		'kissing booth',
		'california christmas',
		'school for good and evil',
		'ella enchanted',
		'jackass',
		'nitro circus',
		'gracie films',
		'asterix',
		'obelix',
		'the pokemon company',
		'the pokémon company',
	) as $needle ) {
		if ( $needle !== '' && strpos( $blob, $needle ) !== false ) {
			return true;
		}
	}
	return false;
}

/**
 * A stream, rent, or buy listing anywhere, or a disc on the page.
 * International-only is enough: the pick only has to be watchable.
 */
function abh_taste_has_watch_path( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	$tmdb = function_exists( 'abh_taste_movie_tmdb' ) ? abh_taste_movie_tmdb( $id ) : '';
	if ( $tmdb !== '' && function_exists( 'abh_offers_rows' ) && abh_offers_rows( $tmdb ) ) {
		return true;
	}
	if ( function_exists( 'abh_edition_list' ) && abh_edition_list( $id ) ) {
		return true;
	}
	return false;
}

function abh_taste_fits_site( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	if ( function_exists( 'abh_picks_is_rejected' ) && abh_picks_is_rejected( $id ) ) {
		return false;
	}
	if ( abh_taste_is_event_recording( $id ) || abh_taste_is_tv_centered( $id ) || abh_taste_is_holiday_mill( $id ) || abh_taste_is_kids_franchise( $id ) || abh_taste_is_kids_book_picture( $id ) || abh_taste_is_major_franchise( $id ) ) {
		return false;
	}
	if ( abh_taste_is_short( $id ) && ! abh_taste_has_watch_path( $id ) ) {
		return false;
	}
	if ( abh_taste_is_hollywood_studio( $id ) ) {
		return false;
	}
	$slugs = function_exists( 'abh_movie_core_category_slugs_for' ) ? abh_movie_core_category_slugs_for( $id ) : array();
	// A sequel does not inherit the original's Independent checkbox. Halloween
	// is an independent picture; Halloween III is a De Laurentiis follow-up
	// that TMDB would also file as indie because Compass is not on the line.
	$followup = abh_taste_is_series_followup( $id );
	$core     = array_intersect( (array) $slugs, array( 'international', 'cult', 'independent' ) );
	if ( $followup ) {
		$core = array_diff( $core, array( 'independent' ) );
	}
	if ( $core ) {
		return true;
	}
	// A 27-minute Disney+ Simpsons special still has a watch path, so the
	// short-without-a-listing gate above lets it through, then the US-indie
	// path treats Gracie Films as independent. Unfiled American shorts are
	// not the row; an editor can still file one Independent.
	if ( abh_taste_is_short( $id ) && abh_taste_is_us_picture( $id ) ) {
		return false;
	}
	if ( (int) get_post_meta( $id, 'cf_vote_count', true ) >= ABH_TASTE_HOUSEHOLD_VOTES ) {
		return false;
	}
	// Same bar as household votes, other ledger. Infinity Castle took $793M
	// and still walked in on Japanese. An editor can file a real discovery
	// that exploded (Blair Witch, Parasite) under Cult or International.
	if ( abh_taste_is_box_office_hit( $id ) ) {
		return false;
	}
	// Language used to walk sequels in as world cinema: Appleseed Alpha is
	// Stage 6 and Japanese; Bungo Stray Dogs: Dead Apple is a TV-anime
	// collection subtitle. Godzilla sequels are neither anime nor a major.
	$skip_world = $followup && ( abh_taste_is_anime_tagged( $id ) || abh_taste_has_major_studio( $id ) );
	$countries = function_exists( 'abh_movie_related_country_set' ) ? abh_movie_related_country_set( $id ) : array();
	$foreign   = function_exists( 'abh_movie_related_country_match_set' ) ? abh_movie_related_country_match_set( $countries ) : array();
	$lang      = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	// English-language pictures from the US, UK, Australia, Canada, Ireland
	// or New Zealand are not "International" on the country line alone.
	// Beyond Thunderdome is Australian and English; that used to walk it in
	// as world cinema. International here means a language or a country that
	// is not that Anglophone circuit. An Ozploitation or kitchen-sink film
	// still qualifies on Cult / Independent keywords, the way Mad Max does.
	if ( $foreign && ( $lang === '' || $lang === 'en' ) ) {
		$rest = array_map( 'strtolower', array_map( 'strval', array_keys( $foreign ) ) );
		$anglophone = array(
			'gb', 'uk', 'ca', 'au', 'ie', 'nz',
			'united kingdom', 'great britain', 'england', 'scotland', 'wales',
			'canada', 'australia', 'ireland', 'new zealand',
		);
		if ( ! array_diff( $rest, $anglophone ) ) {
			$foreign = array();
		}
	}
	// A US picture is a US picture, whatever money came with it. Dentsu and Big
	// Talk stand beside the US in Scott Pilgrim's country list, so the film
	// walked in as world cinema on a co-financing credit — and a studio picture
	// is the one thing a pick cannot be. Terminator 2 listed France next to the
	// US as origin because Canal+ put money in, and that was enough to treat a
	// household-name sequel as world cinema. When the US is on the origin list
	// at all, the other countries are financing rather than authorship, and the
	// film is judged on its keywords like any other American picture. The
	// exception is a film nobody has had the chance to call mainstream yet:
	// under ABH_TASTE_COPRO_OBSCURITY the credit still stands, because a
	// discovery is a discovery whatever paid for it.
	if ( $foreign && ( $lang === '' || $lang === 'en' ) ) {
		$origin = array_values(
			array_filter(
				array_map(
					'trim',
					preg_split( '/\s*,\s*/', strtolower( trim( (string) get_post_meta( $id, 'cf_origin_country', true ) ) ) )
				)
			)
		);
		$us_in_origin = (bool) array_intersect(
			$origin,
			array( 'us', 'united states', 'united states of america' )
		);
		if ( $us_in_origin && abh_taste_obscurity( $id ) < ABH_TASTE_COPRO_OBSCURITY ) {
			$foreign = array();
		}
	}
	if ( $skip_world ) {
		$foreign = array();
	}
	if ( $foreign ) {
		return true;
	}
	if ( ! $skip_world && $lang !== '' && $lang !== 'en' ) {
		return true;
	}
	$blob = strtolower(
		(string) get_post_meta( $id, 'cf_genres', true ) . ' ' . (string) get_post_meta( $id, 'cf_keywords', true )
	);
	// Whole words: "Culture Clash" is a keyword on Dances With Wolves, and
	// "cult" sitting inside it was enough to pass a studio Western off as cult.
	// A sequel also cannot ride a "Cult" keyword the original earned: Halloween
	// III is tagged Cult because it is Halloween, not because it is independent.
	if ( ! $followup ) {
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
		// A US picture with no major studio on it is an American independent, even
		// when TMDB never wrote the word "independent" into the keywords. That is
		// the gap that left the row almost entirely world cinema. A $50M+ hit is
		// not that gap: Dirty Dancing is Vestron, not a major, and still a
		// household picture an editor has to file.
		if ( abh_taste_is_us_picture( $id ) && ! abh_taste_has_major_studio( $id ) ) {
			return ! abh_taste_is_box_office_hit( $id );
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
 * Share of the member's weighted shelf that carries each distinctive genre.
 *
 * One title is not a lane. The denominator is the films that were read plus
 * eight empty seats of ballast, so 1 of 6 is about a tenth rather than a sixth,
 * and 1 of 50 rounds to no visible seat at all.
 *
 * @param array $profile Taste profile.
 * @return array<string,float> Squashed genre => 0..1.
 */
function abh_taste_genre_shares( $profile ) {
	$films = array();
	if ( isset( $profile['positives'] ) && is_array( $profile['positives'] ) ) {
		$films = array_slice( array_keys( $profile['positives'] ), 0, ABH_TASTE_MAX_TOPIC_FILMS );
	}
	$n     = count( $films );
	$tally = array();
	if ( $films ) {
		_prime_post_caches( array_map( 'intval', $films ), false, true );
	}
	foreach ( $films as $id ) {
		$id = (int) $id;
		$fp = function_exists( 'abh_movie_related_fingerprint' ) ? abh_movie_related_fingerprint( $id ) : array();
		foreach ( array_keys( abh_movie_related_fp_set( $fp, 'genres' ) ) as $genre ) {
			$key = abh_taste_squash( $genre );
			if ( $key === '' ) {
				continue;
			}
			$tally[ $key ] = isset( $tally[ $key ] ) ? $tally[ $key ] + 1 : 1;
		}
	}
	$ballast = 8;
	$shares  = array();
	$den     = $n + $ballast;
	if ( $den < 1 ) {
		return $shares;
	}
	foreach ( $tally as $key => $count ) {
		$shares[ $key ] = $count / $den;
	}
	return $shares;
}

/**
 * How many visible seats a distinctive genre may take, from the library mix.
 *
 * @param array $profile Taste profile.
 * @param int   $visible Seats on the row.
 * @return array<string,int>
 */
function abh_taste_lane_caps( $profile, $visible = 6 ) {
	$visible = max( 1, (int) $visible );
	$caps    = array( 'animation' => 0 );
	foreach ( abh_taste_genre_shares( $profile ) as $genre => $share ) {
		if ( isset( abh_taste_generic_genres()[ $genre ] ) ) {
			continue;
		}
		$caps[ $genre ] = min( 2, (int) round( (float) $share * $visible ) );
	}
	if ( isset( $caps['animation'] ) ) {
		$caps['animation'] = min( 2, (int) $caps['animation'] );
	}
	return $caps;
}

/**
 * Independent, international, or cult — one label for mixing the row.
 *
 * Independent wins over international when both are on the film, so an indie
 * that played abroad still fills an independent seat. Cult still wins over
 * both, which keeps the cult mix the shelf already asked for.
 *
 * @param int $id Movie post ID.
 * @return string independent|international|cult
 */
function abh_taste_item_flavor( $id ) {
	$id = (int) $id;
	if ( $id > 0 && abh_taste_is_cult( $id ) ) {
		return 'cult';
	}
	$slugs = $id > 0 && function_exists( 'abh_movie_core_category_slugs_for' )
		? (array) abh_movie_core_category_slugs_for( $id )
		: array();
	if ( in_array( 'independent', $slugs, true ) && ! ( function_exists( 'abh_taste_is_hollywood_studio' ) && abh_taste_is_hollywood_studio( $id ) ) ) {
		return 'independent';
	}
	if ( function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $id ) ) {
		return 'independent';
	}
	if ( in_array( 'international', $slugs, true ) ) {
		return 'international';
	}
	if ( $id < 1 ) {
		return 'independent';
	}
	$lang      = strtolower( trim( (string) get_post_meta( $id, 'cf_original_language', true ) ) );
	$countries = function_exists( 'abh_movie_related_country_set' ) ? abh_movie_related_country_set( $id ) : array();
	$foreign   = function_exists( 'abh_movie_related_country_match_set' ) ? abh_movie_related_country_match_set( $countries ) : array();
	if ( $foreign || ( $lang !== '' && $lang !== 'en' ) ) {
		return 'international';
	}
	return 'independent';
}

/**
 * How the non-cult half of the row should split between independent and
 * international, read off the shelf and nudged toward independent.
 *
 * Country overlap is a loud fingerprint. One foreign title used to pull a
 * fifth of the row into world cinema even when the rest of the library was
 * American indie. The ballast and the 0.35 international cap are what stop
 * that; a shelf that really is mostly international still gets most of those
 * seats.
 *
 * @param array $profile Taste profile.
 * @return float Independent share of the non-cult seats, 0.78..0.92.
 */
function abh_taste_independent_ratio( $profile ) {
	$films = array();
	if ( isset( $profile['positives'] ) && is_array( $profile['positives'] ) ) {
		$films = array_slice( array_keys( $profile['positives'] ), 0, ABH_TASTE_MAX_TOPIC_FILMS );
	}
	if ( $films ) {
		_prime_post_caches( array_map( 'intval', $films ), true, true );
	}
	$indie = 0;
	$intl  = 0;
	foreach ( $films as $id ) {
		$flavor = abh_taste_item_flavor( (int) $id );
		if ( 'independent' === $flavor ) {
			$indie++;
		} elseif ( 'international' === $flavor ) {
			$intl++;
		}
	}
	// Ballast leans independent so a shelf of foreign titles does not lock the
	// row into more of the same. The floor is the site's mix, not the library's.
	$ballast = 8;
	$den     = $indie + $intl + $ballast;
	$ratio   = $den > 0 ? ( $indie + ( $ballast * 0.85 ) ) / $den : 0.85;
	return max( 0.78, min( 0.92, $ratio ) );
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
	$args    = array(
		'post_type'              => 'movie',
		'post_status'            => 'publish',
		'fields'                 => 'ids',
		'no_found_rows'          => true,
		'ignore_sticky_posts'    => true,
		'update_post_term_cache' => true,
		'post__not_in'           => $exclude,
	);
	$newest  = new WP_Query(
		$args + array(
			'posts_per_page' => 800,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	$oldest  = new WP_Query(
		$args + array(
			'posts_per_page' => 400,
			'orderby'        => 'date',
			'order'          => 'ASC',
		)
	);
	$skip = array_fill_keys( $exclude, true );
	$ids  = array();
	foreach ( array( $newest->posts, $oldest->posts ) as $posts ) {
		foreach ( (array) $posts as $id ) {
			$id = (int) $id;
			if ( $id > 0 && ! isset( $skip[ $id ] ) ) {
				$ids[]        = $id;
				$skip[ $id ] = true;
			}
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
	if ( isset( $facts['source'] ) && $facts['source'] === 'watchlist' ) {
		return sprintf( 'Because you saved %s', $title );
	}
	return sprintf( 'Because %s is in your library', $title );
}

function abh_taste_reason_markup( $reason, $seed = 0 ) {
	$reason = trim( (string) $reason );
	if ( $reason === '' ) {
		return '';
	}
	$seed  = (int) $seed;
	$named = '';
	$pre   = '';
	$post  = '';
	if ( preg_match( '/^(Because you (?:loved|watched|saved) )(.+)$/u', $reason, $m ) ) {
		$pre   = $m[1];
		$named = $m[2];
	} elseif ( preg_match( '/^(Because )(.+)( is in your library)$/u', $reason, $m ) ) {
		$pre   = $m[1];
		$named = $m[2];
		$post  = $m[3];
	}
	if ( $named === '' ) {
		return esc_html( $reason );
	}
	$url = $seed > 0 ? get_permalink( $seed ) : '';
	if ( ! $url ) {
		$bare = trim( preg_replace( '/\s*\(\d{4}\)\s*$/', '', $named ) );
		if ( $bare !== '' ) {
			$found = get_posts(
				array(
					'post_type'              => 'movie',
					'post_status'            => 'publish',
					'title'                  => $bare,
					'posts_per_page'         => 1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			if ( $found ) {
				$url = get_permalink( $found[0] );
			}
		}
	}
	if ( ! $url ) {
		return esc_html( $reason );
	}
	$named_html = esc_html( $named );
	$named_html = preg_replace( '/\s+(\(\d{4}\))$/u', '&nbsp;$1', $named_html );
	return esc_html( $pre ) . '<a class="abh-taste-reason-film" href="' . esc_url( $url ) . '">' . $named_html . '</a>' . esc_html( $post );
}

function abh_taste_item_seed( $item ) {
	return is_array( $item ) && ! empty( $item['seed'] ) ? (int) $item['seed'] : 0;
}

function abh_taste_reason_seed_pool( $profile ) {
	$ids     = array();
	$profile = is_array( $profile ) ? $profile : array();
	foreach ( abh_taste_seed_ids( $profile ) as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	if ( ! empty( $profile['positives'] ) && is_array( $profile['positives'] ) ) {
		foreach ( array_keys( $profile['positives'] ) as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
			if ( count( $ids ) >= 48 ) {
				break;
			}
		}
	}
	return array_values( $ids );
}

/**
 * Name a seed only when the catalog agrees the pair is a neighbour.
 *
 * "Because you saved Tender Mercies" is a claim about taste. A sci-fi B-picture
 * that shares a generic Romance tag and the United States is not that film's
 * neighbour, and it does not get the sentence as a last resort.
 */
function abh_taste_with_seed_reason( $item, $profile, $avoid = array() ) {
	if ( ! is_array( $item ) || empty( $item['id'] ) ) {
		return $item;
	}
	$force = (bool) $avoid;
	if ( ! $force && ! empty( $item['reason'] ) ) {
		return $item;
	}
	if ( ! $force && ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) && trim( (string) $item['reasons'][0] ) !== '' ) {
		return $item;
	}
	$profile = is_array( $profile ) ? $profile : array();
	$skip    = array();
	foreach ( (array) $avoid as $sid ) {
		$sid = (int) $sid;
		if ( $sid > 0 ) {
			$skip[ $sid ] = true;
		}
	}
	$ids = abh_taste_reason_seed_pool( $profile );
	if ( ! $ids ) {
		return $item;
	}
	if ( function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_merge( $ids, array( (int) $item['id'] ) ), true, true );
	}
	$fp   = function_exists( 'abh_movie_related_fingerprint' ) ? abh_movie_related_fingerprint( (int) $item['id'] ) : array();
	$pick = static function ( $allow_skip, $mode ) use ( $ids, $skip, $fp, $item ) {
		$seed = 0;
		$best = -1.0;
		$cid  = (int) $item['id'];
		foreach ( $ids as $sid ) {
			if ( $sid < 1 || ( ! $allow_skip && isset( $skip[ $sid ] ) ) ) {
				continue;
			}
			$sfp = function_exists( 'abh_movie_related_fingerprint' ) ? abh_movie_related_fingerprint( $sid ) : array();
			if ( $mode === 'strict' ) {
				if ( function_exists( 'abh_taste_pair_relates' ) && ! abh_taste_pair_relates( $sid, $cid, $sfp, $fp ) ) {
					continue;
				}
			} elseif ( $mode === 'loose' ) {
				if ( function_exists( 'abh_taste_pair_loosely_relates' ) && ! abh_taste_pair_loosely_relates( $sid, $cid, $sfp, $fp ) ) {
					continue;
				}
			} else {
				$seed_g  = function_exists( 'abh_movie_related_fp_set' ) ? abh_movie_related_fp_set( $sfp, 'genres' ) : array();
				$cand_g  = function_exists( 'abh_movie_related_fp_set' ) ? abh_movie_related_fp_set( $fp, 'genres' ) : array();
				if ( function_exists( 'abh_taste_genre_clash' ) && abh_taste_genre_clash( $seed_g, $cand_g ) ) {
					continue;
				}
				if ( function_exists( 'abh_taste_is_parody' ) && abh_taste_is_parody( $sid ) !== abh_taste_is_parody( $cid ) ) {
					continue;
				}
				if ( function_exists( 'abh_taste_tone_clash' ) && abh_taste_tone_clash( $sid, $cid ) ) {
					continue;
				}
				if ( $mode === 'country' ) {
					$seed_c = function_exists( 'abh_movie_related_fp_set' ) ? abh_movie_related_fp_set( $sfp, 'countries' ) : array();
					$cand_c = function_exists( 'abh_movie_related_fp_set' ) ? abh_movie_related_fp_set( $fp, 'countries' ) : array();
					if ( ! $seed_c || ! $cand_c || ! function_exists( 'abh_movie_related_set_count' ) || abh_movie_related_set_count( $seed_c, $cand_c ) < 1 ) {
						continue;
					}
				}
			}
			$score = 0.0;
			if ( $fp && function_exists( 'abh_movie_related_fingerprint_score' ) ) {
				$score = (float) abh_movie_related_fingerprint_score( $sfp, $fp );
			}
			if ( $mode === 'any' && $score < 1 ) {
				continue;
			}
			if ( $score > $best ) {
				$best = $score;
				$seed = $sid;
			}
		}
		return array( $seed, $best );
	};
	list( $seed, $best ) = $pick( false, 'strict' );
	if ( $seed < 1 ) {
		list( $seed, $best ) = $pick( true, 'strict' );
	}
	if ( $seed < 1 ) {
		list( $seed, $best ) = $pick( false, 'loose' );
	}
	if ( $seed < 1 ) {
		list( $seed, $best ) = $pick( true, 'loose' );
	}
	if ( $seed < 1 ) {
		return $item;
	}
	$facts = isset( $profile['films'][ $seed ] ) ? (array) $profile['films'][ $seed ] : array();
	$label = function_exists( 'abh_claude_movie_label_parts' )
		? abh_claude_movie_label_parts( $seed )
		: array( 'title' => get_the_title( $seed ), 'year' => '' );
	$title = trim( (string) $label['title'] );
	if ( $title === '' ) {
		$title = get_the_title( $seed );
	}
	if ( (string) $label['year'] !== '' ) {
		$title .= ' (' . $label['year'] . ')';
	}
	$reason           = abh_taste_reason_for( $facts, $title );
	$item['reason']   = $reason;
	$item['reasons']  = array( $reason );
	$item['seed']     = $seed;
	return $item;
}

function abh_taste_fill_missing_reasons( $items, $profile ) {
	$items   = array_values( (array) $items );
	$profile = is_array( $profile ) ? $profile : array();
	foreach ( $items as $i => $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		if ( ! empty( $item['reason'] ) ) {
			continue;
		}
		if ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) && trim( (string) $item['reasons'][0] ) !== '' ) {
			continue;
		}
		$items[ $i ] = abh_taste_with_seed_reason( $item, $profile );
	}
	return $items;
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
/**
 * One strong neighbour beats a film that is a little like every seed.
 *
 * Extra seeds still count, at a quarter then a sixteenth, so a Palme d'Or
 * hub like Amour cannot pile six modest matches into first place.
 *
 * @param float[] $parts Per-seed contributions, any order.
 */
function abh_taste_fold_contributions( $parts ) {
	$parts = array_values( array_filter( array_map( 'floatval', (array) $parts ) ) );
	if ( ! $parts ) {
		return 0.0;
	}
	rsort( $parts, SORT_NUMERIC );
	$score  = 0.0;
	$weight = 1.0;
	foreach ( $parts as $part ) {
		if ( $part <= 0 ) {
			continue;
		}
		$score += $part * $weight;
		$weight *= 0.25;
	}
	return $score;
}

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

	$weights      = abh_taste_weights();
	$genre_shares = isset( $profile['genre_shares'] ) && is_array( $profile['genre_shares'] )
		? $profile['genre_shares']
		: abh_taste_genre_shares( $profile );
	// Six films carry the ranking, two of them Someday, so the seats are
	// filled by abh_taste_seed_ids() rather than by weight alone.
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
	$hints   = isset( $profile['hints'] ) && is_array( $profile['hints'] ) ? $profile['hints'] : array();
	$hint_fp = array();
	foreach ( $hints as $hid => $hw ) {
		$hid = (int) $hid;
		if ( $hid < 1 || isset( $seeds[ $hid ] ) ) {
			continue;
		}
		$hint_fp[ $hid ] = array();
	}
	if ( $hint_fp ) {
		_prime_post_caches( array_keys( $hint_fp ), true, true );
		foreach ( $hint_fp as $hid => $blank ) {
			$hint_fp[ $hid ] = abh_movie_related_fingerprint( $hid );
		}
	}
	$hint_score = static function ( $id, $fp ) use ( $hint_fp, $hints, $df, $corpus ) {
		$extra = 0.0;
		foreach ( $hint_fp as $hid => $hprint ) {
			if ( ! abh_taste_pair_loosely_relates( (int) $hid, (int) $id, $hprint, $fp ) ) {
				continue;
			}
			$affinity = abh_movie_related_affinity( $hprint, $fp, $df, $corpus );
			$value    = (float) $affinity['score'];
			if ( $value < 1 ) {
				$value = 1.0;
			}
			$extra += $value * (float) $hints[ $hid ];
		}
		return $extra;
	};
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

		$parts     = array();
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
				$cap = isset( $weights['tag_overlap_cap'] ) ? max( 1, (int) $weights['tag_overlap_cap'] ) : 2;
				$value += min( $cap, $tags ) * (float) $weights['tag_overlap'];
			}
			$seed_genres = abh_movie_related_fp_set( $seed_print, 'genres' );
			$cand_genres = abh_movie_related_fp_set( $fp, 'genres' );
			$shared_g    = abh_movie_related_set_count( $seed_genres, $cand_genres );
			if ( $shared_g > 0 ) {
				$overlap = 0.0;
				foreach ( array_keys( $seed_genres ) as $genre ) {
					if ( ! isset( $cand_genres[ $genre ] ) ) {
						continue;
					}
					$key    = abh_taste_squash( $genre );
					$share  = isset( $genre_shares[ $key ] ) ? (float) $genre_shares[ $key ] : 0.0;
					$factor = min( 1.0, $share * 6.0 );
					$overlap += (float) $weights['genre_overlap'] * $factor;
				}
				$value += $overlap;
			} elseif ( $seed_genres && $cand_genres ) {
				$value *= (float) $weights['genre_miss'];
			}
			$parts[] = $value * (float) $seeds[ $seed_id ];
			if ( $value > $best ) {
				$best      = $value;
				$best_seed = (int) $seed_id;
			}
		}
		$score = abh_taste_fold_contributions( $parts );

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
				$strength = min( 1.0, (float) $profile['topics'][ $key ] );
				$scale    = $kind === 'genre' ? (float) $weights['genre_topic'] : (float) $weights['topic'];
				$bonus   += $strength * (float) $weights['topic_max'] * $scale;
				if ( $kind === 'genre' && $topic === '' ) {
					$topic = (string) $term;
				}
			}
		}
		$score += $bonus;
		$score += $hint_score( (int) $id, $fp );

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
	if ( count( $scored ) >= 18 ) {
		return $scored;
	}
	// A shelf of three studio pictures can share nothing the strict gate
	// counts as a neighbour, and the row would then stay empty. Shared crew
	// or a distinctive genre in a close era is enough to put films on the
	// desk. Drama + Romance in the same decade is not — that is how La Boum
	// arrived next to Devil in the Flesh.
	foreach ( $fingerprints as $id => $fp ) {
		if ( isset( $scored[ (int) $id ] ) ) {
			continue;
		}
		$parts     = array();
		$best      = 0.0;
		$best_seed = 0;
		foreach ( $seed_fp as $seed_id => $seed_print ) {
			if ( ! abh_taste_pair_loosely_relates( (int) $seed_id, (int) $id, $seed_print, $fp ) ) {
				continue;
			}
			$affinity = abh_movie_related_affinity( $seed_print, $fp, $df, $corpus );
			$value    = (float) $affinity['score'];
			if ( $value < 1 ) {
				$value = 1.0;
			}
			$parts[] = $value * (float) $seeds[ $seed_id ];
			if ( $value > $best ) {
				$best      = $value;
				$best_seed = (int) $seed_id;
			}
		}
		$score  = abh_taste_fold_contributions( $parts );
		$score += $hint_score( (int) $id, $fp );
		if ( $score < 1 || $best_seed < 1 ) {
			continue;
		}
		$scored[ (int) $id ] = array(
			'id'      => (int) $id,
			'score'   => $score,
			'seed'    => $best_seed,
			'topic'   => '',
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
 * loved first, then Someday, then seen (see abh_taste_weights()). A seed that
 * was merely seen still pulls, and one seen in the obscure end of the catalog
 * pulls a little harder — still quieter than a wish. The seeds are chosen by
 * abh_taste_seed_ids(), which keeps two of its six seats for Someday films.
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
function abh_taste_rank( $profile, $limit, $slot = 0, $pool = null ) {
	$limit = max( 1, (int) $limit );
	if ( empty( $profile['positives'] ) ) {
		return array();
	}
	$candidates = abh_taste_candidates( $profile['films'] );
	if ( ! $candidates ) {
		return array();
	}
	// One read of the pool, shared by every seed window below — and by a
	// neighbour slot being warmed from the same request.
	if ( ! is_array( $pool ) || ! isset( $pool['fingerprints'], $pool['df'], $pool['corpus'] ) ) {
		$pool = abh_taste_pool_fingerprints( $candidates );
	}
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
	while ( count( $mixed ) < 6 && $buckets ) {
		$progress = false;
		foreach ( $buckets as $seed_id => $queue ) {
			if ( ! $queue ) {
				unset( $buckets[ $seed_id ] );
				continue;
			}
			$mixed[]  = array_shift( $buckets[ $seed_id ] );
			$progress = true;
			if ( count( $mixed ) >= 6 ) {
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
		$facts   = isset( $profile['films'][ $row['seed'] ] ) ? (array) $profile['films'][ $row['seed'] ] : array();
		$reasons = array( abh_taste_reason_for( $facts, $title ) );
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
	if ( function_exists( 'abh_critical_consensus' ) ) {
		abh_critical_consensus( $id );
	}
	$synopsis = function_exists( 'abh_tmdb_overview_preview_text' ) ? abh_tmdb_overview_preview_text( $id ) : '';
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( get_post_meta( $id, 'cf_tmdb_id', true ) ) : '';
	if ( $tmdb === '' ) {
		$slug = (string) get_post_field( 'post_name', $id );
		$tmdb = preg_match( '/^[0-9]+$/', $slug ) ? $slug : '';
	}
	$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $id, 'cf_trailer_key', true ) );
	if ( $trailer === '' && function_exists( 'abh_movie_ensure_trailer_key' ) ) {
		$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) abh_movie_ensure_trailer_key( $id ) );
	}
	if ( trim( (string) $title ) === '' || trim( (string) $poster ) === '' ) {
		return array();
	}
	$url = (string) get_permalink( $id );
	if ( $url === '' && $tmdb !== '' ) {
		$url = home_url( '/movie/' . rawurlencode( $tmdb ) . '/' );
	}
	return array(
		'id'      => $id,
		'title'   => $title,
		'year'    => (string) $label['year'],
		'tmdb'    => $tmdb,
		'trailer' => $trailer,
		'url'     => $url,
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
	if ( empty( $profile['positives'] ) ) {
		$blank['signals'] = isset( $profile['counts'] ) ? $profile['counts'] : $blank['signals'];
		return $blank;
	}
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
	$seen_ids = array_fill_keys( abh_taste_seen_ids( $user_id ), true );
	$fresh_pick = static function ( $item ) use ( $keep, $seen_ids ) {
		if ( ! $keep( $item ) ) {
			return false;
		}
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		return $id > 0 && ! isset( $seen_ids[ $id ] );
	};

	$still_a_pick = static function ( $item ) use ( $keep ) {
		if ( ! $keep( $item ) ) {
			return false;
		}
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id < 1 ) {
			return false;
		}
		$status = get_post_status( $id );
		if ( $status && 'publish' === (string) $status && ! abh_taste_fits_site( $id ) ) {
			return false;
		}
		return true;
	};

	if ( $fresh ) {
		abh_taste_clear_desk( $user_id );
	}

	$cached = get_transient( $key );
	if ( is_array( $cached ) && ! empty( $cached['items'] ) ) {
		// The filter below tests the pool film by film; prime it once.
		abh_taste_prime_pool( $cached['items'] );
	}
	$items  = array();
	if ( ! $fresh ) {
		$desk = abh_taste_read_desk( $user_id );
		if ( $desk ) {
			abh_taste_prime_pool( $desk );
			foreach ( $desk as $item ) {
				if ( $still_a_pick( $item ) ) {
					$items[] = $item;
				}
			}
			if ( count( $items ) !== count( $desk ) ) {
				abh_taste_write_desk( $user_id, $items );
			}
			if ( count( $items ) >= $limit ) {
				abh_taste_hold_slot( $user_id, $slot );
				abh_taste_schedule_warm( $user_id, $slot );
				return array(
					'items'   => array_slice( $items, 0, $limit ),
					'signals' => $profile['counts'],
					'basis'   => 'taste',
					'cached'  => true,
				);
			}
		}
	}
	if ( ! $fresh && is_array( $cached ) && isset( $cached['sig'], $cached['items'] ) && $cached['sig'] === $profile['signature'] ) {
		foreach ( (array) $cached['items'] as $item ) {
			if ( $fresh_pick( $item ) ) {
				$items[] = $item;
			}
		}
		$items = abh_taste_unique_items( $items );
		if ( count( $items ) >= $limit ) {
			abh_taste_write_desk( $user_id, $items );
			abh_taste_hold_slot( $user_id, $slot );
			abh_taste_schedule_warm( $user_id, $slot );
			return array(
				'items'   => array_slice( $items, 0, $limit ),
				'signals' => $profile['counts'],
				'basis'   => isset( $cached['basis'] ) ? (string) $cached['basis'] : 'none',
				'cached'  => true,
			);
		}
	}

	// How much of the row should lean cult, read off the member's own shelf.
	$held_desk = $items;
	$ratio     = ( $allow_tmdb || count( $items ) < $limit ) ? abh_taste_cult_ratio( $profile ) : 0.5;
	$ranked    = array();
	$rank_catalog = static function () use ( $profile, $limit, $slot, $fresh_pick, &$ranked, $ratio ) {
		$pool = abh_taste_rank( $profile, $limit * 3, $slot );
		foreach ( $pool as $item ) {
			if ( $fresh_pick( $item ) ) {
				$ranked[] = $item;
			}
		}
		$mixed = abh_taste_mix( $ranked, $limit, $ratio );
		return abh_taste_flavor_mix( $mixed, $ranked, $limit, abh_taste_independent_ratio( $profile ) );
	};
	if ( count( $items ) < $limit ) {
		$items = $rank_catalog();
	}
	// A row can be full and still be short of a flavour. The seats the mix could
	// not fill from the catalog are filled from TMDB, and the row makes room for
	// them out of the flavour it has too much of — the mix is what the member's
	// own shelf asked for, not a garnish on the end of a row that ignored it.
	$short_cult = $allow_tmdb ? (int) round( $ratio * $limit ) - abh_taste_cult_in( $items ) : 0;
	if ( $allow_tmdb ) {
		$have = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['id'] ) ) {
				$have[ (int) $item['id'] ] = true;
			}
		}
		// Empty seats first: they cost the row nothing. Only a row that is
		// already full trades a film it has for one in the right flavour.
		$want  = max( 6, count( $items ) < $limit ? $limit - count( $items ) : $short_cult );
		$found = array();
		foreach ( abh_taste_tmdb_backfill( $profile, $user_id, $have, $want, min( $short_cult, $want ), $slot ) as $item ) {
			if ( $fresh_pick( $item ) ) {
				$found[] = $item;
			}
		}
		if ( $found ) {
			$items = array_merge( $found, $items );
		}
	}
	if ( count( $items ) < $limit ) {
		if ( ! $ranked ) {
			$rank_catalog();
		}
		$items = array_merge( $items, $ranked );
	} elseif ( $ranked ) {
		$items = array_merge( $items, $ranked );
	}
	if ( $held_desk ) {
		$items = array_merge( $items, $held_desk );
	}
	$items = abh_taste_spread( abh_taste_unique_items( $items ), $limit, abh_taste_lane_caps( $profile, $limit ) );
	$items = abh_taste_ensure_american_indie( $items, ABH_TASTE_VISIBLE_SEATS, ABH_TASTE_US_INDIE_SEATS, $profile );
	$basis = $items ? 'taste' : 'none';
	if ( $items ) {
		abh_taste_write_desk( $user_id, $items );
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
	abh_taste_schedule_warm( $user_id, $slot );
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
	if ( (int) ( isset( $row['vote_count'] ) ? $row['vote_count'] : 0 ) >= ABH_TASTE_HOUSEHOLD_VOTES ) {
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
 * Trade surplus international prestige seats for independent ones.
 *
 * Cult seats stay put. Among the rest, the library's independent ratio (already
 * nudged toward indie) is the number of seats world cinema may not occupy.
 *
 * @param array $chosen     Row after the cult mix.
 * @param array $pool       Ranked catalog, best first.
 * @param int   $limit      Row length.
 * @param float $indie_ratio Independent share of non-cult seats.
 * @return array
 */
function abh_taste_flavor_mix( $chosen, $pool, $limit, $indie_ratio ) {
	$chosen      = is_array( $chosen ) ? array_values( $chosen ) : array();
	$pool        = is_array( $pool ) ? array_values( $pool ) : array();
	$limit       = max( 0, (int) $limit );
	$indie_ratio = max( 0.0, min( 1.0, (float) $indie_ratio ) );
	if ( $limit < 1 || ! $chosen ) {
		return $chosen;
	}
	$prestige = array();
	foreach ( $chosen as $at => $item ) {
		$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id > 0 && ! abh_taste_is_cult( $id ) ) {
			$prestige[ $at ] = $item;
		}
	}
	$want_indie = (int) round( $indie_ratio * count( $prestige ) );
	$have_indie = 0;
	foreach ( $prestige as $item ) {
		if ( 'independent' === abh_taste_item_flavor( isset( $item['id'] ) ? (int) $item['id'] : 0 ) ) {
			$have_indie++;
		}
	}
	$need = $want_indie - $have_indie;
	if ( $need < 1 ) {
		return $chosen;
	}
	$have = array();
	foreach ( $chosen as $item ) {
		if ( ! empty( $item['id'] ) ) {
			$have[ (int) $item['id'] ] = true;
		}
	}
	$incoming = array();
	$take     = static function ( $item ) use ( &$incoming, &$have, $need ) {
		$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id < 1 || isset( $have[ $id ] ) || count( $incoming ) >= $need ) {
			return;
		}
		$incoming[]  = $item;
		$have[ $id ] = true;
	};
	foreach ( $pool as $item ) {
		$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id < 1 || isset( $have[ $id ] ) || abh_taste_is_cult( $id ) ) {
			continue;
		}
		if ( abh_taste_is_american_indie( $id ) ) {
			$take( $item );
		}
	}
	if ( count( $incoming ) < $need ) {
		foreach ( $pool as $item ) {
			$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( $id < 1 || isset( $have[ $id ] ) || abh_taste_is_cult( $id ) ) {
				continue;
			}
			if ( 'independent' === abh_taste_item_flavor( $id ) ) {
				$take( $item );
			}
		}
	}
	if ( ! $incoming ) {
		return $chosen;
	}
	$drop = array();
	$keys = array_reverse( array_keys( $prestige ) );
	foreach ( $keys as $at ) {
		$id = isset( $prestige[ $at ]['id'] ) ? (int) $prestige[ $at ]['id'] : 0;
		if ( 'international' !== abh_taste_item_flavor( $id ) ) {
			continue;
		}
		$drop[] = $at;
		if ( count( $drop ) >= count( $incoming ) ) {
			break;
		}
	}
	foreach ( $drop as $i => $at ) {
		if ( ! isset( $incoming[ $i ] ) ) {
			break;
		}
		$chosen[ $at ] = $incoming[ $i ];
	}
	return array_values( $chosen );
}

/**
 * Guarantee American independents in the seats the member actually sees.
 *
 * Flavour mixing happens on a long ranked list; the visible six are whatever
 * survived spread. Without this pass the row can still open on five foreign
 * films and one US title. Swap international (then anything else) in the
 * window for American indies waiting behind it.
 *
 * @param array $items   Ranked payloads.
 * @param int   $visible Seats on screen.
 * @param int   $want    How many of those seats should be American indie.
 * @return array
 */
function abh_taste_us_indie_major_company_ids() {
	return array(
		2, 3, 4, 5, 12, 14, 17, 21, 24, 25, 33, 34, 56, 60, 79, 97,
		308, 508, 559, 4414, 1632, 420, 7405, 9195, 7, 521, 13252,
	);
}

function abh_taste_us_indie_shelf_ids() {
	$ids = get_option( ABH_TASTE_US_INDIE_SHELF_META, array() );
	if ( ! is_array( $ids ) ) {
		return array();
	}
	$out = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$out[] = $id;
		}
	}
	return $out;
}

function abh_taste_us_indie_shelf_add( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return;
	}
	$ids = abh_taste_us_indie_shelf_ids();
	if ( in_array( $post_id, $ids, true ) ) {
		return;
	}
	array_unshift( $ids, $post_id );
	$ids = array_slice( array_values( array_unique( $ids ) ), 0, ABH_TASTE_US_INDIE_SHELF_MAX );
	update_option( ABH_TASTE_US_INDIE_SHELF_META, $ids, false );
}

function abh_taste_us_indie_discover_args( $page ) {
	return array(
		'include_adult'            => 'false',
		'include_video'            => 'false',
		'language'                 => 'en-US',
		'page'                     => max( 1, (int) $page ),
		'primary_release_date.gte' => ABH_TASTE_US_ERA_FROM . '-01-01',
		'primary_release_date.lte' => ABH_TASTE_US_ERA_TO . '-12-31',
		'sort_by'                  => 'vote_count.desc',
		'vote_count.gte'           => 40,
		'vote_count.lte'           => 8000,
		'with_origin_country'      => 'US',
		'with_original_language'   => 'en',
		'with_keywords'            => ABH_TASTE_US_INDIE_KEYWORD,
		'with_runtime.gte'         => 65,
		'without_genres'           => '16,10770',
		'without_companies'        => implode( '|', array_map( 'strval', abh_taste_us_indie_major_company_ids() ) ),
	);
}

/**
 * Mint a few 1960–2005 US independents from TMDB Discover and keep them on a
 * short shelf the two reserved Picks seats can draw from.
 *
 * @param int  $limit How many new pages to try this pass.
 * @param bool $dry   List TMDB hits without writing posts.
 * @return array{tried:int,kept:int,page:int,titles:array}
 */
function abh_taste_backfill_us_indie( $limit = 24, $dry = false ) {
	$limit = max( 1, min( 40, (int) $limit ) );
	$out   = array(
		'tried'  => 0,
		'kept'   => 0,
		'page'   => 1,
		'titles' => array(),
	);
	if ( ! function_exists( 'abh_tmdb_get_json' ) || ! function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		return $out;
	}
	$page = (int) get_option( ABH_TASTE_US_INDIE_PAGE_META, 1 );
	if ( $page < 1 ) {
		$page = 1;
	}
	$waves = 0;
	while ( $out['tried'] < $limit && $waves < 5 ) {
		$waves++;
		$data  = abh_tmdb_get_json( 'discover/movie', abh_taste_us_indie_discover_args( $page ) );
		$rows  = ( is_array( $data ) && ! empty( $data['results'] ) && is_array( $data['results'] ) )
			? $data['results']
			: array();
		$total = ( is_array( $data ) && isset( $data['total_pages'] ) ) ? max( 1, (int) $data['total_pages'] ) : $page;
		if ( ! $rows ) {
			$page = 1;
			break;
		}
		foreach ( $rows as $row ) {
			if ( $out['tried'] >= $limit ) {
				break;
			}
			$tmdb = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $tmdb < 1 ) {
				continue;
			}
			$out['tried']++;
			$title = isset( $row['title'] ) ? (string) $row['title'] : (string) $tmdb;
			if ( $dry ) {
				$out['kept']++;
				$out['titles'][] = $title;
				continue;
			}
			$post_id = (int) abh_ensure_movie_page_from_tmdb( $tmdb );
			if ( $post_id < 1 ) {
				continue;
			}
			if ( ! abh_taste_is_american_indie( $post_id ) || ! abh_taste_fits_site( $post_id ) || ! abh_taste_page_has_face( $post_id ) ) {
				continue;
			}
			abh_taste_us_indie_shelf_add( $post_id );
			$out['kept']++;
			$out['titles'][] = $title;
		}
		$page++;
		if ( $page > $total ) {
			$page = 1;
			break;
		}
	}
	if ( ! $dry ) {
		update_option( ABH_TASTE_US_INDIE_PAGE_META, $page, false );
	}
	$out['page'] = $page;
	return $out;
}

function abh_taste_us_indie_cron() {
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return;
	}
	abh_taste_backfill_us_indie( 24, false );
	abh_taste_american_indie_catalog_ids();
}

function abh_taste_american_indie_catalog_ids() {
	$stamp  = function_exists( 'abh_taste_catalog_stamp' ) ? abh_taste_catalog_stamp() : '';
	$key    = 'abh_taste_us_indie_ids_' . ABH_TASTE_CACHE_VERSION;
	$cached = get_transient( $key );
	if ( is_array( $cached ) && isset( $cached['stamp'], $cached['ids'] ) && (string) $cached['stamp'] === (string) $stamp ) {
		return array_map( 'intval', (array) $cached['ids'] );
	}
	global $wpdb;
	$raw = $wpdb->get_col(
		"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'cf_origin_country' AND (meta_value = 'US' OR meta_value LIKE 'US,%' OR meta_value LIKE '%,US' OR meta_value LIKE '%,US,%')"
	);
	$raw = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw ) ) ) );
	if ( $raw ) {
		_prime_post_caches( $raw, false, true );
	}
	$ids = array();
	foreach ( $raw as $id ) {
		if ( $id < 1 || get_post_status( $id ) !== 'publish' || get_post_type( $id ) !== 'movie' ) {
			continue;
		}
		if ( ! abh_taste_is_american_indie( $id ) || ! abh_taste_fits_site( $id ) || ! abh_taste_page_has_face( $id ) ) {
			continue;
		}
		$ids[] = $id;
	}
	set_transient( $key, array( 'stamp' => $stamp, 'ids' => $ids ), ABH_TASTE_CACHE_TTL );
	return $ids;
}

function abh_taste_catalog_american_indie_payloads( $exclude ) {
	static $ids_by_user = array();
	$user_id            = get_current_user_id();
	if ( ! isset( $ids_by_user[ $user_id ] ) ) {
		$owned  = abh_taste_library_owned( $user_id );
		$hidden = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
		$seen   = array_fill_keys( abh_taste_seen_ids( $user_id ), true );
		$keep   = static function ( $id ) use ( $hidden, $owned, $seen ) {
			$id = (int) $id;
			if ( $id < 1 || isset( $hidden[ $id ] ) || isset( $seen[ $id ] ) ) {
				return false;
			}
			if ( get_post_status( $id ) !== 'publish' || get_post_type( $id ) !== 'movie' ) {
				return false;
			}
			if ( ! abh_taste_is_american_indie( $id ) || abh_taste_item_is_owned( $id, $owned ) ) {
				return false;
			}
			return abh_taste_page_has_face( $id ) && abh_taste_fits_site( $id );
		};
		$ids  = array();
		$have = array();
		foreach ( abh_taste_us_indie_shelf_ids() as $id ) {
			$id = (int) $id;
			if ( isset( $have[ $id ] ) || ! $keep( $id ) ) {
				continue;
			}
			$ids[]       = $id;
			$have[ $id ] = true;
		}
		if ( count( $ids ) < 24 ) {
			foreach ( abh_taste_american_indie_catalog_ids() as $id ) {
				$id = (int) $id;
				if ( isset( $have[ $id ] ) || ! $keep( $id ) ) {
					continue;
				}
				$ids[]       = $id;
				$have[ $id ] = true;
			}
		}
		$ids_by_user[ $user_id ] = $ids;
	}
	$skip = array();
	foreach ( (array) $exclude as $id ) {
		$skip[ (int) $id ] = true;
	}
	$out = array();
	foreach ( $ids_by_user[ $user_id ] as $id ) {
		if ( isset( $skip[ $id ] ) ) {
			continue;
		}
		$item = abh_taste_item_payload( $id, 0, array() );
		if ( $item ) {
			$out[] = $item;
		}
	}
	return $out;
}

function abh_taste_ensure_american_indie( $items, $visible = 6, $want = 2, $profile = null, $pin_id = 0 ) {
	$items   = array_values( (array) $items );
	$visible = max( 1, (int) $visible );
	$want    = max( 0, min( (int) $want, $visible ) );
	$profile = is_array( $profile ) ? $profile : array();
	$pin_id  = (int) $pin_id;
	if ( $want < 1 || ! $items ) {
		return $items;
	}
	$have_ids = static function ( $rows ) {
		$out = array();
		foreach ( $rows as $item ) {
			$id = abh_taste_payload_id( $item );
			if ( $id > 0 ) {
				$out[] = $id;
			}
		}
		return $out;
	};
	$us_count = static function ( $rows, $from, $to ) {
		$n = 0;
		for ( $i = $from; $i < $to; $i++ ) {
			$id = abh_taste_payload_id( $rows[ $i ] );
			if ( $id && abh_taste_is_american_indie( $id ) ) {
				$n++;
			}
		}
		return $n;
	};
	$base         = count( $items );
	$windows_need = 0;
	for ( $start = 0; $start < $base; $start += $visible ) {
		$end           = min( $start + $visible, $base );
		$windows_need += max( 0, $want - $us_count( $items, $start, $end ) );
	}
	if ( $windows_need > 0 ) {
		$have  = array_fill_keys( $have_ids( $items ), true );
		$added = 0;
		foreach ( abh_taste_catalog_american_indie_payloads( array_keys( $have ) ) as $extra ) {
			$id = abh_taste_payload_id( $extra );
			if ( $id < 1 || isset( $have[ $id ] ) ) {
				continue;
			}
			if ( $profile ) {
				$extra = abh_taste_with_seed_reason( $extra, $profile );
				if ( abh_taste_item_seed( $extra ) < 1 ) {
					continue;
				}
			}
			$items[]     = $extra;
			$have[ $id ] = true;
			$added++;
			if ( $added >= $windows_need ) {
				break;
			}
		}
	}
	for ( $start = 0; $start < $base; $start += $visible ) {
		$end  = min( $start + $visible, $base );
		$need = $want - $us_count( $items, $start, $end );
		if ( $need < 1 ) {
			continue;
		}
		$era  = array();
		$rest = array();
		for ( $i = $end; $i < count( $items ); $i++ ) {
			$id = abh_taste_payload_id( $items[ $i ] );
			if ( ! $id || ! abh_taste_is_american_indie( $id ) ) {
				continue;
			}
			if ( $i < $base ) {
				$w0 = (int) ( floor( $i / $visible ) * $visible );
				$w1 = min( $w0 + $visible, $base );
				if ( $us_count( $items, $w0, $w1 ) <= $want ) {
					continue;
				}
			}
			if ( abh_taste_in_us_priority_era( $id ) ) {
				$era[] = $i;
			} else {
				$rest[] = $i;
			}
		}
		$used = array();
		for ( $i = $start; $i < $end; $i++ ) {
			$id = abh_taste_payload_id( $items[ $i ] );
			if ( ! $id || ! abh_taste_is_american_indie( $id ) ) {
				continue;
			}
			$sid = abh_taste_item_seed( $items[ $i ] );
			if ( $sid > 0 ) {
				$used[ $sid ] = true;
			}
		}
		$rank_from = static function ( $idxs ) use ( $items, $used ) {
			$fresh = array();
			$same  = array();
			foreach ( $idxs as $idx ) {
				$sid = abh_taste_item_seed( $items[ $idx ] );
				if ( $sid > 0 && ! isset( $used[ $sid ] ) ) {
					$fresh[] = $idx;
				} else {
					$same[] = $idx;
				}
			}
			return array_merge( $fresh, $same );
		};
		$from  = $rank_from( array_merge( $era, $rest ) );
		$slots = array();
		$other = array();
		for ( $i = $start; $i < $end; $i++ ) {
			$id = abh_taste_payload_id( $items[ $i ] );
			if ( ! $id || ( $pin_id && $id === $pin_id ) || abh_taste_is_american_indie( $id ) ) {
				continue;
			}
			if ( 'international' === abh_taste_item_flavor( $id ) ) {
				$slots[] = $i;
			} else {
				$other[] = $i;
			}
		}
		$slots = array_merge( $slots, $other );
		foreach ( $slots as $at ) {
			if ( $need < 1 ) {
				break;
			}
			while ( $from ) {
				$src = array_shift( $from );
				if ( $src < $base ) {
					$w0 = (int) ( floor( $src / $visible ) * $visible );
					$w1 = min( $w0 + $visible, $base );
					if ( $us_count( $items, $w0, $w1 ) <= $want ) {
						continue;
					}
				}
				$swap          = $items[ $at ];
				$items[ $at ]  = $items[ $src ];
				$items[ $src ] = $swap;
				$sid           = abh_taste_item_seed( $items[ $at ] );
				if ( $sid > 0 ) {
					$used[ $sid ] = true;
				}
				$need--;
				break;
			}
		}
	}
	$items = array_slice( array_values( $items ), 0, $base );
	$items = abh_taste_prefer_us_era_window( $items, $visible, $pin_id );
	$items = abh_taste_diversify_seeds( $items, $visible, $profile, $pin_id );
	return abh_taste_fill_missing_reasons( $items, $profile );
}

function abh_taste_diversify_seeds( $items, $visible, $profile, $pin_id = 0 ) {
	$items   = array_values( (array) $items );
	$visible = max( 1, (int) $visible );
	$pin_id  = (int) $pin_id;
	if ( count( $items ) < 2 ) {
		return $items;
	}
	for ( $start = 0; $start < count( $items ); $start += $visible ) {
		$end  = min( $start + $visible, count( $items ) );
		$used = array();
		for ( $i = $start; $i < $end; $i++ ) {
			$sid = abh_taste_item_seed( $items[ $i ] );
			if ( $sid < 1 || ! isset( $used[ $sid ] ) ) {
				if ( $sid > 0 ) {
					$used[ $sid ] = true;
				}
				continue;
			}
			if ( $pin_id && abh_taste_payload_id( $items[ $i ] ) === $pin_id ) {
				continue;
			}
			$swapped = false;
			$keep    = defined( 'ABH_TASTE_US_INDIE_SEATS' ) ? (int) ABH_TASTE_US_INDIE_SEATS : 2;
			for ( $j = $end; $j < count( $items ); $j++ ) {
				$other = abh_taste_item_seed( $items[ $j ] );
				if ( $other < 1 || isset( $used[ $other ] ) ) {
					continue;
				}
				$here_us  = abh_taste_is_american_indie( abh_taste_payload_id( $items[ $i ] ) );
				$there_us = abh_taste_is_american_indie( abh_taste_payload_id( $items[ $j ] ) );
				if ( $here_us && ! $there_us ) {
					continue;
				}
				if ( $there_us ) {
					$w0 = (int) ( floor( $j / $visible ) * $visible );
					$w1 = min( $w0 + $visible, count( $items ) );
					$have_us = 0;
					for ( $k = $w0; $k < $w1; $k++ ) {
						$kid = abh_taste_payload_id( $items[ $k ] );
						if ( $kid && abh_taste_is_american_indie( $kid ) ) {
							$have_us++;
						}
					}
					if ( $have_us <= $keep ) {
						continue;
					}
				}
				$swap           = $items[ $i ];
				$items[ $i ]    = $items[ $j ];
				$items[ $j ]    = $swap;
				$used[ $other ] = true;
				$swapped        = true;
				break;
			}
			if ( $swapped ) {
				continue;
			}
			$fresh = abh_taste_with_seed_reason( $items[ $i ], $profile, array_keys( $used ) );
			$nsid  = abh_taste_item_seed( $fresh );
			if ( $nsid > 0 && ! isset( $used[ $nsid ] ) ) {
				$items[ $i ]   = $fresh;
				$used[ $nsid ] = true;
			}
		}
	}
	return $items;
}

/**
 * Prefer 1960–early-2000s American pictures in the seats on screen.
 *
 * US films outside that window give way to ones in it waiting behind the row.
 *
 * @param array $items   Ranked payloads.
 * @param int   $visible Seats on screen.
 * @param int   $pin_id  Film that must keep its seat.
 * @return array
 */
function abh_taste_prefer_us_era_window( $items, $visible = 6, $pin_id = 0 ) {
	$items   = array_values( (array) $items );
	$visible = max( 1, (int) $visible );
	$pin_id  = (int) $pin_id;
	$keep    = defined( 'ABH_TASTE_US_INDIE_SEATS' ) ? (int) ABH_TASTE_US_INDIE_SEATS : 2;
	if ( count( $items ) < 2 ) {
		return $items;
	}
	$us_indie_in = static function ( $rows, $from, $to ) {
		$n = 0;
		for ( $i = $from; $i < $to; $i++ ) {
			$id = abh_taste_payload_id( $rows[ $i ] );
			if ( $id && abh_taste_is_american_indie( $id ) ) {
				$n++;
			}
		}
		return $n;
	};
	for ( $start = 0; $start < count( $items ); $start += $visible ) {
		$end  = min( $start + $visible, count( $items ) );
		$from = array();
		for ( $i = $end; $i < count( $items ); $i++ ) {
			$id = abh_taste_payload_id( $items[ $i ] );
			if ( ! $id || ! abh_taste_is_us_picture( $id ) || ! abh_taste_in_us_priority_era( $id ) ) {
				continue;
			}
			$w0 = (int) ( floor( $i / $visible ) * $visible );
			$w1 = min( $w0 + $visible, count( $items ) );
			if ( $us_indie_in( $items, $w0, $w1 ) <= $keep ) {
				continue;
			}
			$from[] = $i;
		}
		if ( ! $from ) {
			continue;
		}
		for ( $i = $start; $i < $end && $from; $i++ ) {
			$id = abh_taste_payload_id( $items[ $i ] );
			if ( ! $id || ( $pin_id && $id === $pin_id ) || ! abh_taste_is_us_picture( $id ) || abh_taste_in_us_priority_era( $id ) ) {
				continue;
			}
			$src           = array_shift( $from );
			$swap          = $items[ $i ];
			$items[ $i ]   = $items[ $src ];
			$items[ $src ] = $swap;
		}
	}
	return $items;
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
 * True when both films share horror, sci-fi, or western.
 *
 * That genre word is not a neighbour on its own — Eraserhead next to
 * Frankenstein Unbound — even when Fantasy or Thriller is also in common.
 * A shared mode (folk horror, monster) or a shared film-maker still is.
 *
 * @param array $left  Genre set.
 * @param array $right Genre set.
 */
function abh_taste_spine_genre_overlap( $left, $right ) {
	$spine = abh_taste_spine_genres();
	foreach ( (array) $left as $genre => $unused ) {
		if ( ! isset( $right[ $genre ] ) ) {
			continue;
		}
		$key = strtolower( (string) $genre );
		if ( isset( $spine[ $key ] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * True when the only distinctive genres in common are horror/sci-fi/western.
 *
 * @param array $left  Genre set.
 * @param array $right Genre set.
 */
function abh_taste_spine_only_overlap( $left, $right ) {
	return abh_taste_spine_genre_overlap( $left, $right );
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

/**
 * Keywords and title, lowercased. Overview stays out: "high school student"
 * in a logline is not the same signal as TMDB tagging the film Teen Movie.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_tone_blob( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return '';
	}
	return strtolower(
		(string) get_post_meta( $id, 'cf_keywords', true ) . ' ' .
		(string) get_post_meta( $id, 'cf_genres', true ) . ' ' .
		get_the_title( $id )
	);
}

/**
 * True when the blob carries any of these phrases as whole words.
 *
 * @param string   $blob    Lowercased text.
 * @param string[] $needles Phrases to look for.
 */
function abh_taste_blob_has_phrase( $blob, $needles ) {
	$blob = (string) $blob;
	if ( $blob === '' ) {
		return false;
	}
	foreach ( (array) $needles as $needle ) {
		$needle = strtolower( trim( (string) $needle ) );
		if ( $needle === '' ) {
			continue;
		}
		$pattern = '/\b' . str_replace( '\\ ', '[\\s-]+', preg_quote( $needle, '/' ) ) . '\b/u';
		if ( preg_match( $pattern, $blob ) ) {
			return true;
		}
	}
	return false;
}

/**
 * A coming-of-age or teen picture: TMDB's own teen tags, not every film
 * whose logline mentions a student.
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_youth_picture( $id ) {
	static $cache = array();
	$id           = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}
	$cache[ $id ] = abh_taste_blob_has_phrase(
		abh_taste_tone_blob( $id ),
		array(
			'teen movie',
			'teen film',
			'teenage',
			'teenager',
			'puberty',
			'coming of age',
			'childhood',
			'high school',
			'boarding school',
			'teenage crush',
			'teen crush',
		)
	);
	return $cache[ $id ];
}

/**
 * An erotic picture. TMDB's adult flag is for porn; art-house eroticism
 * lands here as a keyword instead (Eroticism on Devil in the Flesh).
 *
 * @param int $id Movie post ID.
 */
function abh_taste_is_erotic_picture( $id ) {
	static $cache = array();
	$id           = (int) $id;
	if ( $id < 1 ) {
		return false;
	}
	if ( isset( $cache[ $id ] ) ) {
		return $cache[ $id ];
	}
	if ( (string) get_post_meta( $id, 'cf_adult', true ) === '1' ) {
		$cache[ $id ] = true;
		return true;
	}
	$cache[ $id ] = abh_taste_blob_has_phrase(
		abh_taste_tone_blob( $id ),
		array(
			'eroticism',
			'erotic',
			'erotica',
			'softcore',
			'unsimulated',
			'pornography',
			'pornographic',
			'explicit sex',
			'sexual content',
		)
	);
	return $cache[ $id ];
}

/**
 * La Boum is not a neighbour of Devil in the Flesh: one is a teen comedy,
 * the other is an erotic drama, and Drama + Romance is not a reason.
 *
 * @param int $left  Movie post ID.
 * @param int $right Movie post ID.
 */
function abh_taste_tone_clash( $left, $right ) {
	$left  = (int) $left;
	$right = (int) $right;
	if ( $left < 1 || $right < 1 ) {
		return false;
	}
	$left_youth   = abh_taste_is_youth_picture( $left );
	$right_youth  = abh_taste_is_youth_picture( $right );
	$left_erotic  = abh_taste_is_erotic_picture( $left );
	$right_erotic = abh_taste_is_erotic_picture( $right );
	if ( $left_youth && $right_erotic && ! $left_erotic ) {
		return true;
	}
	if ( $right_youth && $left_erotic && ! $right_erotic ) {
		return true;
	}
	return false;
}

/**
 * Years two films may sit apart on genre overlap alone.
 *
 * Shared crew or a collection may still cross this. Horror + science fiction
 * without that is not a neighbour across sixty years (Starfish next to
 * Missile to the Moon).
 */
function abh_taste_genre_era_years() {
	return 12;
}

/**
 * Years a tag match without crew may sit apart.
 */
function abh_taste_tag_era_years() {
	return 20;
}

function abh_taste_pair_year_gap( $seed_fp, $other_fp ) {
	if ( ! function_exists( 'abh_movie_related_year_gap' ) ) {
		return 1000;
	}
	return abh_movie_related_year_gap(
		isset( $seed_fp['year'] ) ? (int) $seed_fp['year'] : 0,
		isset( $other_fp['year'] ) ? (int) $other_fp['year'] : 0
	);
}

function abh_taste_pair_crew_count( $seed_fp, $other_fp ) {
	if ( ! function_exists( 'abh_movie_related_set_count' ) ) {
		return 0;
	}
	return abh_movie_related_set_count( abh_movie_related_fp_set( $seed_fp, 'people' ), abh_movie_related_fp_set( $other_fp, 'people' ) )
		+ abh_movie_related_set_count( abh_movie_related_fp_set( $seed_fp, 'directors' ), abh_movie_related_fp_set( $other_fp, 'directors' ) )
		+ abh_movie_related_set_count( abh_movie_related_fp_set( $seed_fp, 'writers' ), abh_movie_related_fp_set( $other_fp, 'writers' ) )
		+ abh_movie_related_set_count( abh_movie_related_fp_set( $seed_fp, 'collection' ), abh_movie_related_fp_set( $other_fp, 'collection' ) );
}

function abh_taste_pair_era_allows( $seed_fp, $other_fp, $max_gap ) {
	if ( abh_taste_pair_crew_count( $seed_fp, $other_fp ) > 0 ) {
		return true;
	}
	return abh_taste_pair_year_gap( $seed_fp, $other_fp ) <= (int) $max_gap;
}

/**
 * Shared people, crew, a collection, or two genres in a close era — enough
 * to fill a row when the strict neighbour gate finds nothing for a thin shelf.
 */
function abh_taste_pair_loosely_relates( $seed_id, $other_id, $seed_fp, $other_fp ) {
	$seed_id  = (int) $seed_id;
	$other_id = (int) $other_id;
	if ( $seed_id < 1 || $other_id < 1 ) {
		return false;
	}
	$seed_genres  = abh_movie_related_fp_set( $seed_fp, 'genres' );
	$other_genres = abh_movie_related_fp_set( $other_fp, 'genres' );
	if ( abh_taste_genre_clash( $seed_genres, $other_genres ) ) {
		return false;
	}
	if ( abh_taste_is_parody( $seed_id ) !== abh_taste_is_parody( $other_id ) ) {
		return false;
	}
	if ( abh_taste_tone_clash( $seed_id, $other_id ) ) {
		return false;
	}
	if ( abh_taste_pair_crew_count( $seed_fp, $other_fp ) > 0 ) {
		return true;
	}
	$shared  = 0;
	$named   = 0;
	$generic = abh_taste_generic_genres();
	foreach ( array_keys( (array) $seed_genres ) as $genre ) {
		if ( ! isset( $other_genres[ $genre ] ) ) {
			continue;
		}
		$shared++;
		$key = abh_taste_squash( $genre );
		if ( ! isset( $generic[ $key ] ) ) {
			$named++;
		}
	}
	if ( $shared < 2 || $named < 1 ) {
		return false;
	}
	return abh_taste_pair_era_allows( $seed_fp, $other_fp, abh_taste_genre_era_years() );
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
	if ( abh_taste_tone_clash( $seed_id, $other_id ) ) {
		return false;
	}
	$tags  = abh_taste_tags_relate( $seed_id, $other_id );
	$films = abh_taste_films_relate( $seed_fp, $other_fp );
	if ( ! $tags && ! $films ) {
		return false;
	}
	if ( $tags && $seed_genres && $other_genres && abh_movie_related_set_count( $seed_genres, $other_genres ) < 1 ) {
		return false;
	}
	if ( abh_taste_spine_genre_overlap( $seed_genres, $other_genres ) ) {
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
	// A zombie pill is not a neighbour across seventy-five years: White Zombie
	// (1932) next to Planet Terror (2007). Shared people or a collection can
	// still cross that gap; a tag cannot.
	if ( ! abh_taste_pair_era_allows( $seed_fp, $other_fp, abh_taste_tag_era_years() ) ) {
		return false;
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

	if ( $leads > 0 && ( $genres > 0 || $gap <= abh_taste_tag_era_years() ) ) {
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
	if ( ( $music > 0 || $camera > 0 ) && $distinct && $gap <= 15 ) {
		return true;
	}
	$source_countries = function_exists( 'abh_movie_related_country_match_set' )
		? abh_movie_related_country_match_set( abh_movie_related_fp_set( $seed, 'countries' ) )
		: array();
	$countries        = $source_countries
		? abh_movie_related_set_count( $source_countries, abh_movie_related_fp_set( $other, 'countries' ) )
		: 0;

	if ( $distinct && $gap <= abh_taste_genre_era_years() ) {
		return true;
	}
	if ( $distinct && $countries > 0 && $gap <= 15 ) {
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
	$other = abh_movie_related_fingerprint( $movie_id );
	return abh_taste_pair_relates( $seed_id, $movie_id, $seed, $other );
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
	$until  = microtime( true ) + 5;
	$picked = array( 'cult' => array(), 'prestige' => array() );
	$total  = static function () use ( &$picked ) {
		return count( $picked['cult'] ) + count( $picked['prestige'] );
	};
	$take   = static function ( $row, $seed_id, $seed_lean ) use ( &$picked, &$given, &$skip, &$skip_tmdb, &$budget, &$seed_fp, $profile, $owned, $need, $total, $until ) {
		if ( microtime( true ) > $until ) {
			return;
		}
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
			if ( microtime( true ) > $until ) {
				break 2;
			}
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

function abh_taste_desk_meta_key() {
	return 'abh_taste_desk_' . ABH_TASTE_CACHE_VERSION;
}

/**
 * The ordered picks last shown to this member, including the reserve.
 *
 * Leaving the Picks page used to ask the ranker again and get a new six.
 * This list is the row they already had, so coming back is the same films
 * in the same order until they hide one, save one, or drain the reserve.
 *
 * @param int $user_id Member.
 * @return array Payload items.
 */
function abh_taste_read_desk( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, abh_taste_desk_meta_key(), true );
	return is_array( $raw ) && ! empty( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array();
}

/**
 * @param int   $user_id Member.
 * @param array $items   Payload items, best-first including reserve.
 */
function abh_taste_write_desk( $user_id, $items ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	$items = function_exists( 'abh_taste_unique_items' ) ? abh_taste_unique_items( $items ) : array_values( (array) $items );
	if ( ! $items ) {
		delete_user_meta( $user_id, abh_taste_desk_meta_key() );
		return;
	}
	update_user_meta(
		$user_id,
		abh_taste_desk_meta_key(),
		array(
			'items' => $items,
			'at'    => time(),
		)
	);
	abh_taste_mark_seen( $user_id, array_slice( $items, 0, 6 ) );
}

function abh_taste_clear_desk( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id > 0 ) {
		delete_user_meta( $user_id, abh_taste_desk_meta_key() );
	}
}

function abh_taste_leave_picks( $user_id, $movie_id = 0, $tmdb = '' ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	if ( $user_id < 1 || ( $movie_id < 1 && $tmdb === '' ) ) {
		return;
	}
	abh_taste_drop_desk_movie( $user_id, $movie_id, $tmdb );
	if ( function_exists( 'abh_home_picks_drop_movie' ) ) {
		abh_home_picks_drop_movie( $user_id, $movie_id, $tmdb );
	}
}

function abh_taste_drop_desk_movie( $user_id, $movie_id, $tmdb = '' ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	if ( $user_id < 1 || ( $movie_id < 1 && $tmdb === '' ) || ! function_exists( 'abh_taste_read_desk' ) ) {
		return;
	}
	$desk = abh_taste_read_desk( $user_id );
	if ( ! $desk ) {
		return;
	}
	$keep = array();
	foreach ( $desk as $row ) {
		$id = is_array( $row ) && isset( $row['id'] ) ? (int) $row['id'] : 0;
		$row_tmdb = '';
		if ( is_array( $row ) && isset( $row['tmdb'] ) ) {
			$row_tmdb = function_exists( 'abh_normalize_tmdb_id' )
				? (string) abh_normalize_tmdb_id( $row['tmdb'] )
				: preg_replace( '/[^0-9]/', '', (string) $row['tmdb'] );
		}
		if ( $movie_id > 0 && $id === $movie_id ) {
			continue;
		}
		if ( $tmdb !== '' && $row_tmdb !== '' && $row_tmdb === $tmdb ) {
			continue;
		}
		$keep[] = $row;
	}
	if ( count( $keep ) === count( $desk ) ) {
		return;
	}
	abh_taste_write_desk( $user_id, $keep );
}

/**
 * Keep the on-screen order after a refill: films still showing, then new
 * tiles, then whatever was waiting in the reserve.
 *
 * @param int   $user_id Member.
 * @param int[] $keep_ids Movie ids the tab is holding, in order.
 * @param array $added    New payload items.
 */
function abh_taste_remember_desk( $user_id, $keep_ids, $added = array() ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	$by_id = array();
	foreach ( array_merge( abh_taste_read_desk( $user_id ), (array) $added ) as $item ) {
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id > 0 && ! isset( $by_id[ $id ] ) ) {
			$by_id[ $id ] = $item;
		}
	}
	$out  = array();
	$seen = array();
	foreach ( (array) $keep_ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $seen[ $id ] ) || ! isset( $by_id[ $id ] ) ) {
			continue;
		}
		$out[]         = $by_id[ $id ];
		$seen[ $id ] = true;
	}
	foreach ( (array) $added as $item ) {
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id < 1 || isset( $seen[ $id ] ) ) {
			continue;
		}
		$out[]         = $item;
		$seen[ $id ] = true;
	}
	foreach ( $by_id as $id => $item ) {
		if ( isset( $seen[ $id ] ) ) {
			continue;
		}
		$out[] = $item;
	}
	abh_taste_write_desk( $user_id, $out );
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
		abh_taste_clear_desk( $user_id );
		delete_user_meta( $user_id, ABH_TASTE_SEEN_META );
		delete_user_meta( $user_id, ABH_TASTE_PASSED_META );
		delete_user_meta( $user_id, ABH_TASTE_VISITS_META );
		delete_user_meta( $user_id, ABH_TASTE_REVISIT_META );
		delete_user_meta( $user_id, ABH_TASTE_CLICK_META );
		delete_user_meta( $user_id, ABH_TASTE_TRAILER_META );
		delete_user_meta( $user_id, ABH_TASTE_UNDO_META );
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
 * Rank the next seed windows after the response has gone out.
 *
 * Going through the six on screen used to wait on a fresh rank (and often a
 * TMDB walk) because this request's slot had already been spent. The spill
 * for the next windows is catalog-only and is written once the member can
 * already see the current row.
 *
 * @param int $user_id Member.
 * @param int $from_slot Slot the row on screen was built for.
 */
function abh_taste_schedule_warm( $user_id, $from_slot ) {
	$user_id   = (int) $user_id;
	$from_slot = (int) $from_slot;
	if ( $user_id < 1 ) {
		return;
	}
	static $queued = array();
	if ( isset( $queued[ $user_id ] ) ) {
		return;
	}
	$queued[ $user_id ] = true;
	register_shutdown_function(
		static function () use ( $user_id, $from_slot ) {
			if ( function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
			}
			abh_taste_warm_slots( $user_id, $from_slot, 2 );
		}
	);
}

/**
 * Write catalog rows for upcoming seed windows, without minting from TMDB.
 *
 * @param int $user_id Member.
 * @param int $from_slot Slot already shown.
 * @param int $count     How many later windows to fill.
 */
function abh_taste_warm_slots( $user_id, $from_slot, $count = 2 ) {
	$user_id   = (int) $user_id;
	$from_slot = (int) $from_slot;
	$count     = max( 1, min( 4, (int) $count ) );
	if ( $user_id < 1 || get_current_user_id() !== $user_id ) {
		return;
	}
	$profile = abh_taste_profile( $user_id );
	if ( empty( $profile['positives'] ) ) {
		return;
	}
	$owned  = abh_taste_library_owned( $user_id );
	$hidden = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
	if ( $hidden ) {
		_prime_post_caches( array_map( 'intval', array_keys( $hidden ) ), false, true );
	}
	$hidden_tmdb = array();
	foreach ( array_keys( $hidden ) as $hid ) {
		$tmdb = abh_taste_movie_tmdb( (int) $hid );
		if ( $tmdb !== '' ) {
			$hidden_tmdb[ $tmdb ] = true;
		}
	}
	$seen_ids = array_fill_keys( abh_taste_seen_ids( $user_id ), true );
	$keep = static function ( $item ) use ( $owned, $hidden, $hidden_tmdb, $seen_ids ) {
		$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $id > 0 && ( isset( $hidden[ $id ] ) || isset( $seen_ids[ $id ] ) ) ) {
			return false;
		}
		$tmdb = is_array( $item ) && ! empty( $item['tmdb'] ) ? (string) $item['tmdb'] : abh_taste_movie_tmdb( $id );
		if ( $tmdb !== '' && isset( $hidden_tmdb[ $tmdb ] ) ) {
			return false;
		}
		return ! abh_taste_item_is_owned( $item, $owned );
	};
	$candidates = abh_taste_candidates( isset( $profile['films'] ) ? $profile['films'] : array() );
	if ( ! $candidates ) {
		return;
	}
	$pool  = abh_taste_pool_fingerprints( $candidates );
	$ratio = abh_taste_cult_ratio( $profile );
	$indie = abh_taste_independent_ratio( $profile );
	$n     = max( 1, count( (array) $profile['positives'] ) );
	for ( $i = 1; $i <= $count; $i++ ) {
		$slot = $from_slot + $i;
		$keys = array( abh_taste_cache_key( $user_id, $slot ) );
		$alt  = ( $from_slot + $i ) % $n;
		if ( $alt !== $slot ) {
			$keys[] = abh_taste_cache_key( $user_id, $alt );
		}
		$fresh = false;
		foreach ( $keys as $key ) {
			$have = get_transient( $key );
			if ( ! is_array( $have ) || empty( $have['items'] ) || ! isset( $have['sig'] ) || $have['sig'] !== $profile['signature'] ) {
				$fresh = true;
				break;
			}
		}
		if ( ! $fresh ) {
			continue;
		}
		$ranked = array();
		foreach ( abh_taste_rank( $profile, 36, $slot, $pool ) as $item ) {
			if ( $keep( $item ) ) {
				$ranked[] = $item;
			}
		}
		if ( ! $ranked ) {
			continue;
		}
		$items = abh_taste_mix( $ranked, 36, $ratio );
		$items = abh_taste_flavor_mix( $items, $ranked, 36, $indie );
		$items = abh_taste_spread( abh_taste_unique_items( array_merge( $items, $ranked ) ), ABH_TASTE_VISIBLE_SEATS, abh_taste_lane_caps( $profile, ABH_TASTE_VISIBLE_SEATS ) );
		$items = abh_taste_ensure_american_indie( $items, ABH_TASTE_VISIBLE_SEATS, ABH_TASTE_US_INDIE_SEATS, $profile );
		if ( $items ) {
			$payload = array(
				'sig'   => $profile['signature'],
				'items' => $items,
				'basis' => 'taste',
			);
			foreach ( $keys as $key ) {
				set_transient( $key, $payload, ABH_TASTE_CACHE_TTL );
			}
		}
	}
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
	// has not been shown yet — then later seed windows warmed after that row
	// was shown, so going through the six on screen is a cache read rather than
	// a TMDB walk.
	$held = (int) get_user_meta( $user_id, 'abh_taste_row_slot', true );
	$try  = array( $held, (int) abh_taste_request_slot( $user_id ) );
	for ( $i = 1; $i <= 8; $i++ ) {
		$try[] = $held + $i;
		$try[] = $i;
	}
	$pool = array();
	$seen = array();
	foreach ( array_unique( array_map( 'intval', $try ) ) as $slot ) {
		$cached = get_transient( abh_taste_cache_key( $user_id, $slot ) );
		if ( ! is_array( $cached ) || empty( $cached['items'] ) || ! is_array( $cached['items'] ) ) {
			continue;
		}
		foreach ( $cached['items'] as $item ) {
			$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$pool[]      = $item;
		}
	}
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
	$css     = '.abh-picks-page #page,.abh-front-page #page{display:block!important;}';
	$css    .= '.abh-taste{margin:2rem 0 0;}';
	$css    .= '.abh-taste-head{position:relative;display:flex;align-items:center;gap:10px;margin:0 0 .35rem;padding-bottom:8px;}';
	$css    .= '.abh-taste-head-lead{display:flex;align-items:center;gap:8px;flex:0 1 auto;min-width:0;}';
	$css    .= '.abh-taste-head .abh-taste-title{margin:0;flex:0 0 auto;width:auto;}';
	$css    .= '.abh-taste-fill{display:none;position:absolute;left:0;right:0;bottom:0;height:3px;overflow:hidden;border-radius:2px;background:rgba(244,193,90,.2);}';
	$css    .= '.abh-taste.is-filling .abh-taste-fill{display:block;}';
	$css    .= '.abh-taste-fill i{display:block;height:100%;width:38%;border-radius:2px;background:#F4C15A;animation:abh-taste-fill 1.1s ease-in-out infinite;}';
	$css    .= '@keyframes abh-taste-fill{0%{transform:translateX(-110%)}100%{transform:translateX(280%)}}';
	$css    .= '.abh-taste-title{font-size:1.4rem;margin:0 0 .35rem;}';
	$css    .= '.abh-taste-undo{flex:0 0 auto;}';
	$css    .= '.abh-taste-undo[hidden]{display:none!important;}';
	$css    .= '.abh-taste-lede{margin:0 0 1rem;max-width:60ch;font-size:.95rem;line-height:1.5;color:#5c6f7c;}';
	$css    .= '.abh-taste-empty{margin:0 0 .75rem;font-size:.95rem;line-height:1.5;color:#5c6f7c;}';
	$css    .= '.abh-taste-reserve{display:none!important;}';
	$css    .= '.abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr));align-items:stretch;gap:16px;width:100%;}';
	$css    .= '.abh-taste-grid .abh-taste-tile,.abh-taste-grid .abh-taste-skel{min-width:0;width:auto;max-width:none;margin:0;}';
	$css    .= '@media (max-width:900px){.abh-taste-grid{grid-template-columns:repeat(3,minmax(0,1fr));}}';
	$css    .= '@media (max-width:520px){.abh-taste-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}';
	$css    .= '.abh-taste-skel{aspect-ratio:2/3;border-radius:8px;background:linear-gradient(105deg,#1a2a34 0%,#243844 28%,rgba(244,193,90,.28) 50%,#243844 72%,#1a2a34 100%);background-size:220% 100%;animation:abh-taste-pulse 1.15s ease-in-out infinite;}';
	$css    .= 'html:not([data-abh-theme="dark"]) .abh-taste-skel{background:linear-gradient(105deg,#e4ecef 0%,#eef3f5 28%,rgba(244,193,90,.45) 50%,#eef3f5 72%,#e4ecef 100%);}';
	$css    .= '@keyframes abh-taste-pulse{0%{background-position:100% 0}100%{background-position:-100% 0}}';
	$css    .= '.abh-taste-tile{position:relative;display:flex!important;flex-direction:column;align-self:stretch;height:100%!important;min-width:0;overflow:visible!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.abh-taste-tile{flex:0 0 var(--abh-vhs-w);width:var(--abh-vhs-w);height:auto!important;align-self:flex-start;overflow:visible!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-shelf-box{flex:none!important;width:var(--abh-vhs-w)!important;height:var(--abh-vhs-h)!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-shelf-box{z-index:1!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions{position:relative;left:auto;right:auto;top:auto;bottom:auto;z-index:30;isolation:isolate;display:flex!important;flex-direction:row;flex-wrap:nowrap;align-items:center;justify-content:center;gap:2px;width:100%;max-width:none;margin:-8px 0 0;box-sizing:border-box;opacity:0;visibility:hidden;pointer-events:none;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions{opacity:1!important;visibility:visible!important;pointer-events:auto!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) > .abh-taste-actions,.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) > .abh-taste-actions *{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn{width:var(--abh-picks-btn,48px)!important;height:var(--abh-picks-btn,48px)!important;min-width:0!important;flex:0 0 auto;pointer-events:none;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn+.abh-icon-btn{margin-left:0;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn .abh-library-action-svg{width:calc(var(--abh-picks-btn,48px) * .73)!important;height:calc(var(--abh-picks-btn,48px) * .73)!important;flex-basis:calc(var(--abh-picks-btn,48px) * .73)!important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn{pointer-events:auto;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:focus-visible{background:transparent !important;color:#F4C15A !important;transform:scale(1.08);outline:none;}';
	$css    .= '@media (hover:hover) and (pointer:fine){.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:hover,.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:active{background:transparent !important;color:#F4C15A !important;transform:scale(1.08);outline:none;}}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active{background:transparent !important;color:#F4C15A !important;opacity:1;cursor:pointer;pointer-events:auto;transform:none !important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover{color:#FFE08A !important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover,.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible,.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:active{background:transparent !important;color:#F4C15A !important;transform:none !important;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active){opacity:.55;cursor:wait;pointer-events:none;transform:none !important;}';
	$css    .= '@media (max-width:900px){.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions{gap:0;padding:2px 4px;}.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions .abh-icon-btn{width:auto!important;height:32px!important;min-width:0!important;flex:1 1 0;max-width:36px;}.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions .abh-icon-btn .abh-library-action-svg{width:22px!important;height:22px!important;flex-basis:22px!important;}}';
	$css    .= '@media (max-width:640px){.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions{gap:0;padding:2px 4px;}}';
	$css    .= '@media (max-width:900px){.abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions{gap:var(--abh-picks-btn-gap,2px)!important;width:max-content!important;max-width:none!important;justify-content:center!important;padding:6px var(--abh-picks-bump-pad-x,14px) 8px!important;align-self:center!important;margin-left:0!important;margin-right:0!important;}.abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn{width:var(--abh-picks-btn,56px)!important;height:var(--abh-picks-btn,56px)!important;min-width:var(--abh-picks-btn,56px)!important;flex:0 0 var(--abh-picks-btn,56px)!important;max-width:none!important;}}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name{color:#eef4f8;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick .abh-taste-country{color:#9fb2bd;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason{color:#c9d6df;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason-film{color:#F4C15A;}';
	$css    .= '.abh-taste-poster{position:relative;display:block;border-radius:8px;box-shadow:0 0 0 0 transparent;transition:box-shadow .14s;}';
	$css    .= '.abh-taste-tile .poster-link{position:relative;display:block;overflow:hidden!important;border-radius:8px;}';
	$css    .= '.abh-taste-tile:focus-within .abh-taste-poster,.abh-taste-tile.is-picks-current .abh-taste-poster,.abh-taste-tile.is-picks-peek .abh-taste-poster{box-shadow:0 0 0 3px #F4C15A;}';
	$css    .= '@media (hover:hover) and (pointer:fine){.abh-taste-tile:hover .abh-taste-poster{box-shadow:0 0 0 3px #F4C15A;}}';
	$css    .= '.abh-taste-trailer{appearance:none;position:absolute;left:50%;top:50%;z-index:5;display:none;align-items:center;justify-content:center;width:48px;height:48px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(30,48,60,.88);color:#e8eff4;transform:translate(-50%,-50%) scale(1);cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.4);transition:background .2s,color .2s,transform .15s;}';
	$css    .= '.abh-taste-trailer svg{display:block;width:22px;height:22px;margin-left:2px;}';
	$css    .= '.abh-taste-tile.is-picks-peek .abh-taste-trailer,.abh-taste-tile:focus-within .abh-taste-trailer{display:flex;}';
	$css    .= '@media (hover:hover) and (pointer:fine){.abh-taste-tile:hover .abh-taste-trailer{display:flex;}}';
	$css    .= '.abh-taste-trailer:hover,.abh-taste-trailer:focus-visible{background:#F4C15A;color:#1a2a35;transform:translate(-50%,-50%) scale(1.08);outline:none;}';
	$css    .= '.abh-taste-trailer:focus-visible{outline:2px solid #F4C15A;outline-offset:2px;}';
	$css    .= '.abh-taste-listing-cue{appearance:none;-webkit-appearance:none;position:absolute;top:6px;right:6px;z-index:8;display:none;align-items:center;justify-content:center;box-sizing:border-box;min-width:26px;height:26px;margin:0;padding:0 6px 3px;border:0;border-radius:8px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 4px 12px rgba(0,0,0,.35);color:#e8eff4;font:inherit;font-size:1.35rem;font-weight:700;line-height:1;letter-spacing:.08em;text-decoration:none;text-shadow:none;cursor:pointer;transition:color .2s;}';
	$css    .= '.abh-taste-listing-cue span{color:inherit;}';
	$css    .= '.abh-taste-tile.is-picks-peek .abh-taste-listing-cue,.abh-taste-tile:focus-within .abh-taste-listing-cue{display:flex;}';
	$css    .= '@media (hover:hover) and (pointer:fine){.abh-taste-tile:hover .abh-taste-listing-cue{display:flex;}}';
	$css    .= '.abh-taste-listing-cue:hover,.abh-taste-listing-cue:focus,.abh-taste-listing-cue:focus-visible,.abh-taste-listing-cue:active,.abh-taste-tile.is-syn-open .abh-taste-listing-cue{color:#F4C15A;outline:none;}';
	$css    .= '.abh-taste-photos svg{display:block;width:14px;height:14px;}';
	$css    .= '.abh-taste-tile .poster-link .abh-syn-preview,#abh-picks-modal .abh-taste-tile .abh-syn-preview{display:flex!important;}';
	$css    .= '.abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)) .poster-link:hover .abh-syn-preview,.abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)) .poster-link:focus-within .abh-syn-preview,.abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)).is-picks-current .abh-syn-preview,.abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)).is-picks-peek .abh-syn-preview{opacity:1;visibility:visible;}';
	$css    .= '.abh-taste-tile:has(.abh-taste-trailer) .abh-syn-preview{opacity:0;visibility:hidden;}';
	$css    .= '.abh-taste-tile:not(.abh-shelf-pick):has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview,.abh-taste-tile:not(.abh-shelf-pick):has(.abh-taste-trailer):has(.abh-taste-listing-cue:focus-visible) .abh-syn-preview,.abh-taste-tile:not(.abh-shelf-pick).is-syn-open .abh-syn-preview{opacity:1!important;visibility:visible!important;}';
	$css    .= '.abh-taste-tile:not(.abh-shelf-pick):has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-taste-trailer,.abh-taste-tile:not(.abh-shelf-pick).is-syn-open .abh-taste-trailer{opacity:0;visibility:hidden;pointer-events:none;}';
	$css    .= '.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-syn-preview,.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-syn-preview *{opacity:0!important;visibility:hidden!important;}';
	// A pick whose film lost its page is being minted on the way through: hold
	// the tile still and dim it, so a second click cannot start a second mint.
	$css    .= '.abh-taste-tile.is-minting{opacity:.55;pointer-events:none;}';
	$css    .= '.abh-taste-tile.is-minting .poster-link{cursor:progress;}';
	// The ✕ wears the row's button now instead of a badge over the poster: it is
	// the leftmost slot, so it stands where the thumb already is and answers the
	// keyboard the same way the stacks beside it do.
	$css    .= '.abh-taste-actions .abh-taste-hide:disabled{opacity:.55;cursor:wait;}';
	$css    .= '.abh-taste-avail{display:flex;align-items:center;justify-content:center;min-height:18px;margin:0 0 8px;line-height:0;}';
	$css    .= '.abh-taste-avail .abh-avail-icons{margin:0;justify-content:center;}';
	$css    .= '.abh-taste-avail .abh-avail-icon .abh-icon-tip{top:auto;bottom:calc(100% + 8px);transform:translate(-50%,4px);}';
	$css    .= '.abh-taste-avail .abh-avail-icon .abh-icon-tip::before{bottom:auto;top:100%;margin-bottom:0;margin-top:-5px;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}';
	$css    .= '.abh-taste-avail .abh-avail-icon:hover .abh-icon-tip,.abh-taste-avail .abh-avail-icon:focus-visible .abh-icon-tip{transform:translate(-50%,0);}';
	$css    .= '.abh-taste-meta{display:flex;flex-direction:column;flex:1 1 auto;margin-top:6px;overflow:visible;}';
	$css    .= '.abh-taste-name{display:block;font-size:.9rem;font-weight:600;line-height:1.3;color:#2A4657;text-decoration:none;overflow-wrap:break-word;}';
	$css    .= '.abh-taste-name:hover,.abh-taste-name:focus{color:#D48B1F;}';
	$css    .= '.abh-taste-country{margin:.2rem 0 0;font-size:.78rem;line-height:1.3;color:#5c6f7c;}';
	$css    .= '.abh-taste-reason{margin:.35rem 0 0;font-size:.82rem;line-height:1.35;color:#5c6f7c;}';
	$css    .= '.abh-taste-reason-film{color:inherit;text-decoration:underline;text-underline-offset:2px;}';
	$css    .= '.abh-taste-reason-film:hover,.abh-taste-reason-film:focus{color:#F4C15A;}';
	$css    .= '.abh-taste-reason+.abh-taste-reason{margin-top:.15rem;}';
	$css    .= '.abh-taste-actions{position:static;z-index:6;display:flex!important;flex-direction:row;flex-wrap:nowrap;align-items:center;justify-content:center;gap:4px;width:100%;margin:8px 0 0;padding:0;border-radius:0;background:none;overflow:visible;}';
	$css    .= '#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick) .abh-taste-actions .abh-icon-btn,.abh-taste-tile:not(.abh-shelf-pick) .abh-taste-actions .abh-icon-btn{float:none;width:32px;height:32px;min-width:32px;font-size:0;line-height:0;}';
	$css    .= '.abh-taste-actions .abh-icon-btn .abh-library-action-svg{display:block;width:20px;height:20px;flex:0 0 20px;}';
	$css    .= '.abh-taste-actions .abh-icon-btn:hover,.abh-taste-actions .abh-icon-btn:focus-visible{background:transparent;color:#F4C15A;transform:scale(1.08);}';
	$css    .= '.abh-taste-actions .abh-icon-btn.abh-icon-btn-active{background:transparent;color:#F4C15A;opacity:1;cursor:pointer;pointer-events:auto;transform:none;}';
	$css    .= '.abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover{color:#FFE08A;}';
	$css    .= '.abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover,.abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible{background:transparent;color:#F4C15A;transform:none;}';
	$css    .= '.abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active){opacity:.55;cursor:wait;pointer-events:none;transform:none;}';
	$css    .= '.abh-taste-actions .abh-icon-tip{top:auto;bottom:calc(100% + 8px);transform:translate(-50%,4px);}';
	$css    .= '.abh-taste-actions .abh-icon-tip::before{bottom:auto;top:100%;margin-bottom:0;margin-top:-5px;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}';
	$css    .= '.abh-taste-actions .abh-icon-btn:hover .abh-icon-tip,.abh-taste-actions .abh-icon-btn:focus-visible .abh-icon-tip{transform:translate(-50%,0);}';
	// The save is one button now, so it needs nothing of its own: the row's slot
	// styling above gives it the same circle as the ✕ and the marks beside it.
	$css    .= '.abh-taste-meta .abh-mystuff-mark-watch:not(.abh-icon-btn){display:inline;margin:0;padding:.1rem 0;line-height:1.35;}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-name{color:var(--abh-text,#eef4f8);}';
	$css    .= 'html[data-abh-theme="dark"] .abh-taste-lede,html[data-abh-theme="dark"] .abh-taste-empty,html[data-abh-theme="dark"] .abh-taste-reason,html[data-abh-theme="dark"] .abh-taste-country{color:var(--abh-muted,#9fb2bd);}';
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
	$css .= '.abh-taste-tile .abh-icon-btn.abh-taste-photos{position:absolute;top:6px;left:6px;z-index:7;display:none;width:28px;height:28px;min-width:28px;transform:none;}';
	$css .= '.abh-taste-tile.is-picks-peek .abh-icon-btn.abh-taste-photos,.abh-taste-tile:focus-within .abh-icon-btn.abh-taste-photos{display:inline-flex;}';
	$css .= '@media (hover:hover) and (pointer:fine){.abh-taste-tile:hover .abh-icon-btn.abh-taste-photos{display:inline-flex;}}';
	$css .= '.abh-taste-tile .abh-icon-btn.abh-taste-photos:hover,.abh-taste-tile .abh-icon-btn.abh-taste-photos:focus-visible{transform:scale(1.08);}';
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
	if ( function_exists( 'abh_shelf_markup' ) ) {
		return abh_shelf_markup( 'picks-modal' );
	}
	$html  = '<div class="abh-library-wrap abh-mystuff-desk" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '" data-empty-note="' . esc_attr__( 'No more picks just now.', 'abh' ) . '">';
	$html .= '<section class="abh-mystuff-row abh-mystuff-picked">';
	$html .= abh_taste_markup( $user_id, 6 );
	$html .= '</section></div>';
	return $html;
}

function abh_taste_popular_items( $user_id, $limit = 6 ) {
	global $wpdb;
	$limit   = max( 1, min( 18, (int) $limit ) );
	$user_id = (int) $user_id;
	$pool    = get_transient( 'abh_shelf_popular_ids_400' );
	if ( ! is_array( $pool ) || ! $pool ) {
		$pool = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} v ON v.post_id = p.ID AND v.meta_key = 'cf_vote_count'
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			ORDER BY CAST(v.meta_value AS UNSIGNED) DESC
			LIMIT 400"
		);
		$pool = array_values( array_filter( array_map( 'intval', (array) $pool ) ) );
		if ( $pool ) {
			set_transient( 'abh_shelf_popular_ids_400', $pool, 12 * HOUR_IN_SECONDS );
		}
	}
	$owned = abh_taste_library_owned( $user_id );
	$owned_posts = isset( $owned['posts'] ) ? $owned['posts'] : array();
	$hidden = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
	if ( $pool && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $pool, false, true );
	}
	shuffle( $pool );
	$out  = array();
	$seen = array_fill_keys( abh_taste_seen_ids( $user_id ), true );
	foreach ( $pool as $id ) {
		if ( isset( $owned_posts[ $id ] ) || isset( $hidden[ $id ] ) || isset( $seen[ $id ] ) ) {
			continue;
		}
		if ( function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id ) ) {
			continue;
		}
		$item = abh_taste_item_payload( $id, 0, array() );
		if ( ! $item ) {
			continue;
		}
		$out[] = $item;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	if ( $out && function_exists( 'abh_taste_profile' ) ) {
		$out = abh_taste_fill_missing_reasons( $out, abh_taste_profile( $user_id ) );
	}
	return $out;
}

function abh_taste_markup( $user_id = 0, $limit = ABH_TASTE_LIMIT_DEFAULT ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 || get_current_user_id() !== $user_id ) {
		return '';
	}
	$want  = max( 1, (int) $limit );
	$items = abh_taste_unique_items( abh_taste_read_desk( $user_id ) );
	$items = array_values( array_filter( (array) $items ) );
	if ( $items ) {
		$hidden = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
		$owned  = function_exists( 'abh_taste_library_owned' ) ? abh_taste_library_owned( $user_id ) : array(
			'posts' => array(),
			'tmdbs' => array(),
		);
		$before = count( $items );
		$items  = array_values(
			array_filter(
				$items,
				static function ( $item ) use ( $hidden, $owned ) {
					$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : 0;
					if ( $id > 0 && isset( $hidden[ $id ] ) ) {
						return false;
					}
					return ! abh_taste_item_is_owned( $item, $owned );
				}
			)
		);
		if ( count( $items ) !== $before && function_exists( 'abh_taste_write_desk' ) ) {
			abh_taste_write_desk( $user_id, $items );
		}
	}
	if ( ! $items ) {
		$got   = abh_taste_recommend( $user_id, $want, false, false );
		$items = isset( $got['items'] ) && is_array( $got['items'] ) ? $got['items'] : array();
	}
	if ( ! $items ) {
		$items = abh_taste_popular_items( $user_id, $want );
		if ( $items ) {
			abh_taste_write_desk( $user_id, $items );
		}
	}
	$show  = array_slice( $items, 0, $want );
	$rest  = array_slice( $items, $want );

	$html  = '<section class="abh-taste' . ( empty( $show ) ? ' is-filling' : '' ) . '" aria-label="' . esc_attr__( 'Picks for me', 'abh' ) . '" data-limit="' . esc_attr( (string) $want ) . '" data-rest-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"' . ( empty( $show ) ? ' aria-busy="true"' : '' ) . '>';
	$html .= '<div class="abh-taste-head">';
	$html .= '<div class="abh-taste-head-lead">';
	$html .= '<h2 class="abh-taste-title">' . esc_html__( 'Picks for me', 'abh' ) . '</h2>';
	$html .= '<button type="button" class="abh-icon-btn abh-taste-undo"' . ( abh_taste_undo_stack( $user_id ) ? '' : ' hidden' ) . ' aria-label="' . esc_attr__( 'Undo', 'abh' ) . '">';
	$html .= '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M4 9h11a5 5 0 0 1 0 10H9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M7 5L4 9l3 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$html .= ( function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( __( 'Undo', 'abh' ) ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Undo', 'abh' ) . '</span>' ) . '</button>';
	$html .= '</div>';
	$html .= '<div class="abh-taste-fill" aria-hidden="true"><i></i></div>';
	$html .= '</div>';
	if ( empty( $show ) ) {
		$profile = function_exists( 'abh_taste_profile' ) ? abh_taste_profile( $user_id ) : array();
		$waiting = ! empty( $profile['positives'] );
		$html   .= '<p class="abh-taste-empty">' . esc_html(
			$waiting
				? __( 'Finding more picks…', 'abh' )
				: __( 'Love a film and this row fills again.', 'abh' )
		) . '</p>';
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

/**
 * Still URLs for a pick's photo lightbox. Saved gallery first; a fetch
 * pulls TMDB stills only when the film has none yet.
 *
 * @return array<int,array{url:string,alt:string}>
 */
function abh_taste_photo_list( $movie_id, $fetch = false ) {
	$movie_id = (int) $movie_id;
	$out      = array();
	if ( $movie_id < 1 ) {
		return $out;
	}
	$items = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $movie_id ) : array();
	if ( $fetch && ! $items && function_exists( 'abh_movie_ensure_catalog_stills' ) ) {
		$pulled = abh_movie_ensure_catalog_stills( $movie_id );
		if ( is_array( $pulled ) && $pulled ) {
			$items = $pulled;
		}
	}
	if ( $fetch && ! $items && function_exists( 'abh_movie_pull_tmdb_writeup_photos' ) ) {
		$pulled = abh_movie_pull_tmdb_writeup_photos( $movie_id, 2 );
		if ( is_array( $pulled ) && ! is_wp_error( $pulled ) ) {
			$items = $pulled;
		}
	}
	foreach ( (array) $items as $item ) {
		if ( count( $out ) >= 2 ) {
			break;
		}
		$urls = function_exists( 'abh_writeup_gallery_item_urls' )
			? abh_writeup_gallery_item_urls( $item, 'w500', 'w1280' )
			: array();
		if ( empty( $urls['full'] ) ) {
			continue;
		}
		$out[] = array(
			'url' => (string) $urls['full'],
			'alt' => '',
		);
	}
	return $out;
}

function abh_taste_tile_markup( $item, $user_id ) {
	if ( ! is_array( $item ) || empty( $item['id'] ) ) {
		return '';
	}
	if ( empty( $item['title'] ) ) {
		$item['title'] = get_the_title( (int) $item['id'] );
	}
	if ( empty( $item['poster'] ) && function_exists( 'abh_movie_poster_source_url' ) ) {
		$item['poster'] = (string) abh_movie_poster_source_url( (int) $item['id'] );
	}
	if ( trim( (string) $item['title'] ) === '' || trim( (string) $item['poster'] ) === '' ) {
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
	$avail = function_exists( 'abh_avail_icons_markup' ) ? abh_avail_icons_markup( (int) $item['id'], $tmdb_attr, false ) : '';
	$html .= '<div class="abh-taste-avail">' . $avail . '</div>';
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
	if ( $preview !== '' && $url !== '' ) {
		$cue_label = function_exists( 'abh_listing_cue_label' ) ? abh_listing_cue_label( $label ) : $label;
		$html .= '<a class="abh-taste-listing-cue" href="' . esc_url( $url ) . '"' . $mint . ' aria-label="' . esc_attr( $cue_label ) . '">';
		$html .= '<span aria-hidden="true">&hellip;</span>';
		$html .= '</a>';
	}
	$photos = function_exists( 'abh_taste_photo_list' ) ? abh_taste_photo_list( (int) $item['id'], false ) : array();
	$photo_urls = array();
	foreach ( $photos as $photo ) {
		if ( ! empty( $photo['url'] ) ) {
			$photo_urls[] = (string) $photo['url'];
		}
	}
	if ( $photo_urls || $tmdb_attr !== '' ) {
		$html .= '<button type="button" class="abh-icon-btn abh-taste-photos" data-movie-id="' . esc_attr( (string) (int) $item['id'] ) . '"';
		if ( $photo_urls ) {
			$html .= ' data-photos="' . esc_attr( wp_json_encode( $photo_urls ) ) . '"';
		}
		$html .= ' aria-label="' . esc_attr( sprintf( 'Photos: %s', $label ) ) . '">';
		$html .= '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="8.2" cy="10.4" r="1.4" fill="currentColor"/><path d="M7 17.2l3.6-3.8 2.6 2.5 2.2-2.2 4.6 3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';
		$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( 'Photos' ) : '<span class="abh-icon-tip" aria-hidden="true">Photos</span>';
		$html .= '</button>';
	}
	$trailer = $trailer_key;
	if ( $trailer !== '' ) {
		$html .= '<button type="button" class="abh-taste-trailer" data-trailer="' . esc_attr( $trailer ) . '" aria-label="' . esc_attr( sprintf( 'Play trailer: %s', $label ) ) . '">';
		$html .= '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><polygon points="8.2,5.8 18.2,12 8.2,18.2" fill="currentColor"/></svg>';
		$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( __( 'Trailer', 'abh' ) ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Trailer', 'abh' ) . '</span>';
		$html .= '</button>';
	}
	$html .= '</div>';
	$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	$html .= '<div class="abh-taste-actions">';
	$html .= '<button type="button" class="abh-icon-btn abh-taste-hide" aria-label="Dismiss">' . abh_library_action_icon( 'clear' ) . ( function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( 'Dismiss' ) : '<span class="abh-icon-tip" aria-hidden="true">Dismiss</span>' ) . '</button>';
	if ( $tmdb !== '' ) {
		$jbtn = function_exists( 'abh_journal_icon_button' ) ? 'abh_journal_icon_button' : null;
		if ( $jbtn ) {
			$html .= $jbtn( 'abh-icon-btn abh-taste-someday', 'Someday Stack', 'bookmark', false, ' data-tmdb="' . esc_attr( $tmdb ) . '"' );
			$html .= $jbtn( 'abh-icon-btn abh-mystuff-mark-watch', 'Saw it', 'eye', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1"' );
			$html .= $jbtn( 'abh-icon-btn abh-heart-watched', 'Saw it, loved it!', 'heart', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '"' );
		} else {
			$html .= '<button type="button" class="abh-icon-btn abh-taste-someday" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Someday Stack" aria-pressed="false">' . abh_library_action_icon( 'bookmark' ) . '<span class="abh-icon-tip" aria-hidden="true">Someday Stack</span></button>';
			$html .= '<button type="button" class="abh-icon-btn abh-mystuff-mark-watch" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1" aria-label="Saw it" aria-pressed="false">' . abh_library_action_icon( 'eye' ) . '<span class="abh-icon-tip" aria-hidden="true">Saw it</span></button>';
			$html .= '<button type="button" class="abh-icon-btn abh-heart-watched" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="Saw it, loved it!" aria-pressed="false">' . abh_library_action_icon( 'heart' ) . '<span class="abh-icon-tip" aria-hidden="true">Saw it, loved it!</span></button>';
		}
	}
	$html .= '</div>';
	$html .= '<div class="abh-taste-meta">';
	$html .= '<a class="abh-taste-name" href="' . esc_url( $url ) . '"' . $mint . '>' . esc_html( $label ) . '</a>';
	$country = function_exists( 'abh_taste_country_line' ) ? abh_taste_country_line( (int) $item['id'] ) : '';
	if ( $country !== '' ) {
		$html .= '<p class="abh-taste-country">' . esc_html( $country ) . '</p>';
	}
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
		$seed = ! empty( $item['seed'] ) ? (int) $item['seed'] : 0;
		$html .= '<p class="abh-taste-reason">' . ( function_exists( 'abh_taste_reason_markup' ) ? abh_taste_reason_markup( $reason, $seed ) : esc_html( $reason ) ) . '</p>';
	}
	$html .= '</div>';
	$html .= '</div>';
	return $html;
}

add_action(
	'wp_ajax_abh_taste_photos',
	static function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		$movie_id = isset( $_POST['movie_id'] ) ? absint( $_POST['movie_id'] ) : 0;
		if ( $movie_id < 1 ) {
			wp_send_json_error( array( 'message' => 'Missing film.' ), 400 );
		}
		$photos = abh_taste_photo_list( $movie_id, true );
		$urls   = array();
		foreach ( $photos as $photo ) {
			if ( ! empty( $photo['url'] ) ) {
				$urls[] = (string) $photo['url'];
			}
		}
		if ( ! $urls ) {
			$poster = function_exists( 'abh_movie_poster_source_url' ) ? (string) abh_movie_poster_source_url( $movie_id ) : '';
			if ( $poster !== '' ) {
				$urls[] = $poster;
			}
		}
		wp_send_json_success( array( 'photos' => $urls ) );
	}
);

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
		if ( $need > 0 && empty( $_POST['shelf'] ) ) {
			foreach ( abh_taste_cached_replacements( $user_id, $keep + array( $movie_id => $movie_id ), $need ) as $item ) {
				$next .= abh_taste_tile_markup( $item, $user_id );
			}
		}
		wp_send_json_success(
			array(
				'html'     => $next,
				'kept'     => count( $keep ) + ( $next !== '' ? 1 : 0 ),
				'want'     => $limit,
				'can_undo' => true,
			)
		);
	}
);

add_action(
	'wp_ajax_abh_taste_log',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$user_id  = get_current_user_id();
		$kind     = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$movie_id = isset( $_POST['movie_id'] ) ? absint( $_POST['movie_id'] ) : 0;
		$tmdb     = isset( $_POST['tmdb'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb'] ) ) : '';
		if ( $kind === 'pass' || $kind === 'revisit' || $kind === 'click' || $kind === 'trailer' ) {
			if ( $movie_id < 1 ) {
				wp_send_json_error( array( 'message' => 'Missing action.' ), 400 );
			}
			if ( $kind === 'click' ) {
				abh_taste_mark_click( $user_id, $movie_id );
			} elseif ( $kind === 'trailer' ) {
				abh_taste_mark_trailer( $user_id, $movie_id, isset( $_POST['seconds'] ) ? absint( wp_unslash( $_POST['seconds'] ) ) : 0 );
			} elseif ( $kind === 'revisit' ) {
				abh_taste_mark_revisit( $user_id, $movie_id );
			} else {
				abh_taste_mark_pass( $user_id, $movie_id );
			}
			wp_send_json_success( array( 'can_undo' => false ) );
		}
		if ( $movie_id < 1 || ! in_array( $kind, array( 'someday', 'watch', 'love', 'queue' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Missing action.' ), 400 );
		}
		abh_taste_undo_push(
			$user_id,
			array(
				'kind'     => $kind,
				'movie_id' => $movie_id,
				'tmdb'     => $tmdb !== '' ? $tmdb : abh_taste_movie_tmdb( $movie_id ),
				'index'    => isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 0,
				'library'  => abh_taste_library_snapshot( $user_id, $tmdb !== '' ? $tmdb : abh_taste_movie_tmdb( $movie_id ) ),
			)
		);
		abh_taste_drop_desk_movie( $user_id, $movie_id );
		if ( function_exists( 'abh_home_picks_hole' ) ) {
			abh_home_picks_hole( $user_id, $movie_id, isset( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : 0 );
		}
		wp_send_json_success( array( 'can_undo' => true ) );
	}
);

add_action(
	'wp_ajax_abh_taste_undo',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$out = abh_taste_undo_last( get_current_user_id() );
		if ( empty( $out['html'] ) && empty( $out['can_undo'] ) ) {
			wp_send_json_error( array( 'message' => 'Nothing to undo.' ), 400 );
		}
		if ( isset( $_POST['return_recent'] ) && (string) wp_unslash( $_POST['return_recent'] ) === '1' ) {
			$home_html = function_exists( 'abh_home_recent_ajax_payload' ) ? abh_home_recent_ajax_payload() : array();
			$out       = array_merge( $out, $home_html );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_taste_undo_clear',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		abh_taste_undo_clear( get_current_user_id() );
		wp_send_json_success( array( 'can_undo' => false ) );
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

add_action(
	'template_redirect',
	function () {
		if ( ! is_user_logged_in() || is_preview() || ! is_singular( 'movie' ) ) {
			return;
		}
		$movie_id = (int) get_queried_object_id();
		if ( $movie_id < 1 ) {
			return;
		}
		abh_taste_mark_visit( get_current_user_id(), $movie_id );
	}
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
		$omit = array();
		if ( isset( $_POST['omit'] ) ) {
			$raw = wp_unslash( $_POST['omit'] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$raw = is_array( $try ) ? $try : explode( ',', $raw );
			}
			foreach ( (array) $raw as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					$omit[ $id ] = $id;
				}
			}
		}
		$skip = $keep + $omit;
		$fast = ! empty( $_POST['fast'] );
		$added = array();
		$fill  = static function () use ( $user_id, $skip, &$added ) {
			$parts = array();
			$added = array();
			foreach ( abh_taste_cached_replacements( $user_id, $skip, 18 ) as $item ) {
				$html = abh_taste_tile_markup( $item, $user_id );
				if ( $html !== '' ) {
					$parts[] = $html;
					$added[] = $item;
				}
			}
			return $parts;
		};
		$parts = $fill();
		if ( ! $parts ) {
			abh_taste_recommend( $user_id, 36, false, false );
			$parts = $fill();
		}
		if ( ! $parts ) {
			$parts = array();
			$added = array();
			foreach ( abh_taste_popular_items( $user_id, 18 ) as $item ) {
				$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
				if ( $id > 0 && isset( $skip[ $id ] ) ) {
					continue;
				}
				$html = abh_taste_tile_markup( $item, $user_id );
				if ( $html === '' ) {
					continue;
				}
				$parts[] = $html;
				$added[] = $item;
			}
		}
		if ( ! $parts && ! $fast ) {
			abh_taste_recommend( $user_id, 36, false, true );
			$parts = $fill();
		}
		if ( ! $parts && ! $keep ) {
			abh_taste_forget( $user_id );
			abh_taste_recommend( $user_id, 36, false, false );
			$parts = $fill();
		}
		$drop_keep = array();
		if ( ! $keep ) {
			$profile = function_exists( 'abh_taste_profile' ) ? abh_taste_profile( $user_id ) : array();
			$pool    = $added;
			$have    = array();
			foreach ( $pool as $item ) {
				if ( ! empty( $item['id'] ) ) {
					$have[ (int) $item['id'] ] = true;
				}
			}
			$ensured = abh_taste_ensure_american_indie( $pool, ABH_TASTE_VISIBLE_SEATS, ABH_TASTE_US_INDIE_SEATS, $profile );
			$parts   = array();
			$added   = array();
			foreach ( $ensured as $item ) {
				$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
				if ( $id < 1 ) {
					continue;
				}
				$html = abh_taste_tile_markup( $item, $user_id );
				if ( $html === '' ) {
					continue;
				}
				$parts[] = $html;
				$added[] = $item;
			}
		}
		// The row a tab is holding is markup, and markup does not know what the
		// journal learned since it was written: a film saved to the Someday
		// Stack on a phone, or hidden from another tab, is still a tile there.
		// The client sends the films it is showing, so the answer can name the
		// ones the row would not carry now and the tab can let them go.
		abh_taste_remember_desk( $user_id, array_values( $keep ), $added );
		$drop = array_values(
			array_unique(
				array_merge(
					array_map( 'intval', (array) $drop_keep ),
					array_map( 'intval', (array) abh_taste_stale_ids( $user_id, array_values( $keep ) ) )
				)
			)
		);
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
		if ( function_exists( 'abh_shelf_assets' ) ) {
			echo abh_shelf_assets(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		$here = is_singular( 'movie' ) ? (int) get_the_ID() : 0;
		$tmdb = '';
		if ( $here > 0 && function_exists( 'abh_tmdb_id_from_movie' ) ) {
			$tid = (int) abh_tmdb_id_from_movie( $here );
			$tmdb = $tid > 0 ? (string) $tid : '';
		}
		echo $row_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
<style id="abh-picks-modal-css" data-abh-picks-skin="15">
#abh-picks-modal{--abh-picks-chrome:116px;--abh-picks-gutter:16px;--abh-picks-gutter-right:16px;position:fixed;inset:0;z-index:100090;display:flex;align-items:flex-start;justify-content:flex-start;padding:var(--abh-picks-chrome) var(--abh-picks-gutter-right) 24px var(--abh-picks-gutter);background:rgba(6,12,16,.84);overflow:auto;box-sizing:border-box;}
#abh-picks-modal[hidden]{display:none!important;}
#abh-picks-modal .abh-picks-modal-card{position:relative;overflow:visible;display:flex;flex-direction:column;justify-content:flex-start;box-sizing:border-box;width:100%;height:auto;max-height:none;min-height:0;margin:0;padding:0 0 48px;border:0;border-radius:0;background:transparent;box-shadow:none;}
#abh-picks-modal .abh-picks-modal-card:focus,#abh-picks-modal .abh-picks-modal-card:focus-visible{outline:none;}
#abh-picks-modal .abh-picks-modal-close{appearance:none;-webkit-appearance:none;position:absolute;top:0;right:0;z-index:40;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:0;line-height:0;cursor:pointer;overflow:hidden;transition:background .2s,color .2s;}
#abh-picks-modal .abh-picks-modal-close svg{display:block;width:16px;height:16px;}
#abh-picks-modal .abh-picks-modal-close::before,#abh-picks-modal .abh-picks-modal-close::after{content:none!important;display:none!important;}
#abh-picks-modal .abh-picks-modal-close:hover,#abh-picks-modal .abh-picks-modal-close:focus-visible{background:#F4C15A;color:#1a2a35;outline:none;}
#abh-picks-modal .abh-picks-modal-close:focus-visible{outline:2px solid #F4C15A;outline-offset:2px;}
#abh-picks-modal .abh-taste-head{min-height:36px;padding-right:0;justify-content:flex-start;}
#abh-picks-modal .abh-taste-head-lead{flex:0 1 auto;}
#abh-picks-modal .abh-taste-head .abh-taste-title,#abh-picks-modal h2.abh-taste-title{width:auto!important;max-width:none;flex:0 0 auto;margin:0;float:none;}
#abh-picks-modal .abh-taste-undo{flex:0 0 auto;margin:0;width:auto;min-width:36px;height:36px;padding:0 10px 0 8px;gap:6px;z-index:20;font-size:.78rem;font-weight:700;line-height:1;}
#abh-picks-modal .abh-taste-undo .abh-icon-tip{position:static;left:auto;top:auto;transform:none;padding:0;border:0;background:none;box-shadow:none;opacity:1;visibility:visible;color:inherit;font-size:inherit;font-weight:inherit;letter-spacing:0;text-transform:none;white-space:nowrap;}
#abh-picks-modal .abh-taste-undo .abh-icon-tip::before{display:none;}
#abh-picks-modal .abh-taste-listing-cue{z-index:6;}
#abh-picks-photo-lightbox[hidden]{display:none!important;}
#abh-picks-photo-lightbox{z-index:100130;}
#abh-picks-photo-lightbox .abh-lightbox-close,
#abh-picks-photo-lightbox .abh-lightbox-prev,
#abh-picks-photo-lightbox .abh-lightbox-next{appearance:none;-webkit-appearance:none;position:absolute;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;margin:0;padding:0;border:0;border-radius:50%;background:rgba(30,48,60,.88)!important;color:#e8eff4!important;font-size:0;line-height:0;overflow:hidden;box-shadow:none;}
#abh-picks-photo-lightbox .abh-lightbox-close svg,
#abh-picks-photo-lightbox .abh-lightbox-prev svg,
#abh-picks-photo-lightbox .abh-lightbox-next svg{display:block;width:18px;height:18px;}
#abh-picks-photo-lightbox .abh-lightbox-close{top:12px;right:16px;width:44px;height:44px;}
#abh-picks-photo-lightbox .abh-lightbox-prev,
#abh-picks-photo-lightbox .abh-lightbox-next{top:50%;width:44px;height:44px;transform:translateY(-50%);}
#abh-picks-photo-lightbox .abh-lightbox-prev{left:8px;}
#abh-picks-photo-lightbox .abh-lightbox-next{right:8px;}
#abh-picks-photo-lightbox .abh-lightbox-close:hover,
#abh-picks-photo-lightbox .abh-lightbox-close:focus-visible{background:#F4C15A!important;color:#1a2a35!important;outline:none;}
#abh-picks-photo-lightbox .abh-lightbox-prev:hover,
#abh-picks-photo-lightbox .abh-lightbox-next:hover,
#abh-picks-photo-lightbox .abh-lightbox-prev:focus-visible,
#abh-picks-photo-lightbox .abh-lightbox-next:focus-visible{background:#F4C15A!important;color:#1a2a35!important;transform:translateY(-50%);outline:none;}
#abh-picks-modal .abh-picks-modal-stage{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;justify-content:flex-start;overflow:visible;}
body.abh-front-page #abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head,
body.abh-picks-has-page-nav #abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head{display:none;}
body.abh-picks-modal-open.abh-picks-has-page-nav #primary > .abh-library-loop-head,
body.abh-picks-modal-open.abh-picks-has-page-nav .abh-featured-index > .abh-library-loop-head,
body.abh-picks-modal-open.abh-picks-has-page-nav .abh-profile-wrap > .abh-library-loop-head,
body.abh-picks-modal-open.abh-picks-has-page-nav .abh-library-wrap > .abh-library-loop-head,
body.abh-picks-modal-open.abh-picks-has-page-nav .abh-movie-loop-head,
body.abh-picks-modal-open.abh-picks-has-page-nav .abh-discovery-tabs{position:relative;z-index:100100;}
#abh-picks-modal .abh-taste{margin:0;width:100%;}
#abh-picks-modal .abh-shelf.is-picks{--abh-vhs-w:268px;--abh-vhs-h:402px;--abh-picks-top:0px;--abh-picks-overhang:36px;--abh-picks-btn:52px;--abh-picks-btn-gap:6px;--abh-picks-bump-pad-x:14px;--abh-picks-bump-pad:10px;width:100%;margin:0;padding:0;background:none;}
#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head{width:calc(100% + 24px);max-width:none;margin:0 -12px;padding:2px 52px 0 14px;box-sizing:border-box;background:transparent;position:relative;z-index:5;pointer-events:none;}
#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head a,
#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head details,
#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head summary,
#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head button{pointer-events:auto;}
#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head .abh-library-loop-nav{max-width:100%;}
#abh-picks-modal .header-account-area{display:none!important;}
@media (max-width:720px){#abh-picks-modal .abh-shelf.is-picks > .abh-library-loop-head{width:100%;margin-left:0;margin-right:0;padding-left:0;padding-right:0;}}
#abh-picks-modal .abh-taste-head{display:none;}
body.abh-picks-modal-open{overflow:hidden;}
body.abh-picks-modal-open .abh-top-bar{position:relative;z-index:100100;}
body.abh-picks-modal-open .navigation-outer-wrapper{z-index:100100;}
.header-library-invite-picks{appearance:none;-webkit-appearance:none;background:none;border:0;margin:0;padding:4px 2px;color:#fff;font:inherit;font-weight:700;line-height:1;cursor:pointer;white-space:nowrap;}
.header-library-invite-picks:hover,.header-library-invite-picks:focus{color:#F4C15A;outline:none;}
#abh-picks-modal .abh-taste-poster{box-shadow:0 0 0 0 transparent;transition:box-shadow .14s;}
#abh-picks-modal .abh-taste-tile:focus-within .abh-taste-poster,#abh-picks-modal .abh-taste-tile.is-picks-current .abh-taste-poster,#abh-picks-modal .abh-taste-tile.is-picks-peek .abh-taste-poster{box-shadow:0 0 0 3px #F4C15A;}
@media (hover:hover) and (pointer:fine){#abh-picks-modal .abh-taste-tile:hover .abh-taste-poster{box-shadow:0 0 0 3px #F4C15A;}}
#abh-picks-modal .abh-taste-tile:not(:has(.abh-taste-trailer)).is-picks-current .abh-syn-preview{opacity:0!important;visibility:hidden!important;}
#abh-picks-modal .abh-shelf-pick.is-picks-now.is-picks-peek .abh-taste-trailer,#abh-picks-modal .abh-shelf-pick.is-picks-now:focus-within .abh-taste-trailer,#abh-picks-modal .abh-taste-tile.is-picks-now.is-picks-peek .abh-taste-trailer,#abh-picks-modal .abh-taste-tile.is-picks-now:focus-within .abh-taste-trailer{display:flex!important;}
@media (hover:hover) and (pointer:fine){#abh-picks-modal .abh-shelf-pick.is-picks-now:hover .abh-taste-trailer,#abh-picks-modal .abh-taste-tile.is-picks-now:hover .abh-taste-trailer{display:flex!important;}}
#abh-picks-modal .abh-shelf-pick.is-picks-now:not(:has(.abh-taste-trailer)):focus-within .abh-syn-preview,#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)):focus-within .poster-link .abh-syn-preview,#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)).is-picks-peek .poster-link .abh-syn-preview{opacity:1!important;visibility:visible!important;}
@media (hover:hover) and (pointer:fine){#abh-picks-modal .abh-shelf-pick.is-picks-now:not(:has(.abh-taste-trailer)):hover .abh-syn-preview,#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick):not(:has(.abh-taste-trailer)):hover .poster-link .abh-syn-preview{opacity:1!important;visibility:visible!important;}}
#abh-picks-modal .abh-taste-tile:has(.abh-taste-trailer) .abh-syn-preview{display:flex!important;opacity:0;visibility:hidden;}
#abh-picks-modal .abh-shelf-pick:not(.is-picks-now) .abh-syn-preview,#abh-picks-modal .abh-shelf-pick:not(.is-picks-now) .abh-syn-preview *{opacity:0!important;visibility:hidden!important;}
#abh-picks-modal .abh-taste-listing-cue:hover,#abh-picks-modal .abh-taste-listing-cue:focus,#abh-picks-modal .abh-taste-listing-cue:focus-visible,#abh-picks-modal .abh-taste-listing-cue:active,#abh-picks-modal .abh-taste-tile.is-syn-open .abh-taste-listing-cue{color:#F4C15A;}
#abh-picks-modal .abh-shelf-pick.is-picks-now:has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview,#abh-picks-modal .abh-shelf-pick.is-picks-now.is-syn-open .abh-syn-preview,#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick):has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview,#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick).is-syn-open .abh-syn-preview{opacity:1!important;visibility:visible!important;}
#abh-picks-modal .abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr));align-items:stretch;overflow:visible;}
#abh-picks-modal .abh-taste-tile{height:100%;}
#abh-picks-modal .abh-taste-meta{flex:1 1 auto;}
#abh-picks-modal .abh-taste-tile{display:flex!important;flex-direction:column;height:100%!important;}
#abh-picks-modal .abh-taste-tile:not(.abh-shelf-pick).is-picks-now > .abh-taste-actions{position:relative;display:flex!important;margin:-8px 0 0;padding:0;background:none;width:100%;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer{overflow:visible!important;}
#abh-picks-modal .abh-picks-trailer{display:none;position:absolute;inset:0;z-index:20;margin:0;background:#000;border-radius:16px;overflow:visible;}
#abh-picks-modal .abh-picks-trailer[hidden]{display:none!important;}
#abh-picks-modal .abh-picks-trailer-stage{position:absolute;inset:0;overflow:hidden;border-radius:16px;}
#abh-picks-modal .abh-picks-trailer iframe{position:absolute;inset:0;width:100%;height:100%;border:0;display:block;}
#abh-picks-modal .abh-picks-trailer-close{position:absolute;top:auto;right:0;bottom:calc(100% + 10px);left:auto;z-index:5;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:1.4rem;line-height:1;cursor:pointer;transition:background .2s,color .2s,transform .15s;}
#abh-picks-modal .abh-picks-trailer-close:hover,#abh-picks-modal .abh-picks-trailer-close:focus-visible{background:#F4C15A;color:#1a2a35;transform:scale(1.08);outline:none;}
#abh-picks-modal .abh-picks-trailer-close:focus-visible{outline:2px solid #F4C15A;outline-offset:2px;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-picks-modal-stage{visibility:hidden;pointer-events:none;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-picks-modal-close{visibility:hidden;}
#abh-picks-modal .abh-taste-tile .abh-icon-btn.abh-taste-photos{display:none;}
#abh-picks-modal .abh-shelf-pick.is-picks-now.is-picks-peek .abh-icon-btn.abh-taste-photos,#abh-picks-modal .abh-shelf-pick.is-picks-now:focus-within .abh-icon-btn.abh-taste-photos,#abh-picks-modal .abh-taste-tile.is-picks-now.is-picks-peek .abh-icon-btn.abh-taste-photos,#abh-picks-modal .abh-taste-tile.is-picks-now:focus-within .abh-icon-btn.abh-taste-photos{display:inline-flex!important;}
@media (hover:hover) and (pointer:fine){#abh-picks-modal .abh-shelf-pick.is-picks-now:hover .abh-icon-btn.abh-taste-photos,#abh-picks-modal .abh-taste-tile.is-picks-now:hover .abh-icon-btn.abh-taste-photos{display:inline-flex!important;}}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-taste-trailer{opacity:0!important;visibility:hidden!important;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-taste-photos,#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-taste-listing-cue{opacity:0!important;visibility:hidden!important;}
#abh-picks-modal .abh-picks-modal-card.is-playing-trailer .abh-picks-trailer{display:block!important;}
</style>
<div id="abh-picks-modal" hidden data-abh-picks-skin="3">
  <div class="abh-picks-modal-card" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__( 'Picks for me', 'abh' ); ?>">
    <button type="button" class="abh-picks-modal-close" aria-label="<?php echo esc_attr__( 'Close', 'abh' ); ?>"><?php echo function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'clear' ) : '&times;'; ?></button>
    <div class="abh-picks-modal-stage"></div>
    <div class="abh-picks-trailer" hidden>
      <div class="abh-picks-trailer-stage"></div>
      <button type="button" class="abh-picks-trailer-close" aria-label="<?php echo esc_attr__( 'Close trailer', 'abh' ); ?>">&times;</button>
    </div>
  </div>
</div>
<div id="abh-picks-photo-lightbox" class="abh-lightbox" hidden>
  <button type="button" class="abh-lightbox-close" aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
  <button type="button" class="abh-lightbox-prev" aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline points="15 6 9 12 15 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
  <img class="abh-lightbox-img" alt="" />
  <button type="button" class="abh-lightbox-next" aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline points="9 6 15 12 9 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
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
  var snapKey = "abh_picks_snap_v36";
  var loaded = false;
  var homePark = null;
  var card = modal.querySelector(".abh-picks-modal-card");
  var trailerBox = modal.querySelector(".abh-picks-trailer");
  var trailerTile = null;
  var trailerWatch = null;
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
    if (trailerWatch && trailerWatch.flush) {
      try { trailerWatch.flush(); } catch (err) {}
      trailerWatch = null;
    }
    if (trailerBox) {
      var trailerStage = trailerBox.querySelector(".abh-picks-trailer-stage");
      if (trailerStage) {
        trailerStage.innerHTML = "";
        trailerStage.removeAttribute("style");
      } else {
        trailerBox.innerHTML = "";
      }
      trailerBox.hidden = true;
      trailerBox.removeAttribute("style");
    }
    if (card) {
      card.classList.remove("is-playing-trailer");
      card.setAttribute("aria-label", "Picks for me");
      card.style.removeProperty("position");
      card.style.removeProperty("overflow");
    }
    if (trailerTile) hoverTile(trailerTile);
  }
  function lightboxOpen() {
    var trail = document.getElementById("abh-trailer-lightbox");
    var photos = document.getElementById("abh-picks-photo-lightbox");
    return !!(trail && !trail.hidden) || !!(photos && !photos.hidden);
  }
  function photoLightbox() {
    return document.getElementById("abh-picks-photo-lightbox");
  }
  var photoUrls = [];
  var photoIndex = 0;
  function closePhotos() {
    var box = photoLightbox();
    if (!box) return;
    box.hidden = true;
    var img = box.querySelector(".abh-lightbox-img");
    if (img) img.src = "";
    document.body.style.overflow = "";
  }
  function showPhoto(i) {
    if (!photoUrls.length) return;
    photoIndex = (i + photoUrls.length) % photoUrls.length;
    var box = photoLightbox();
    if (!box) return;
    var img = box.querySelector(".abh-lightbox-img");
    var prev = box.querySelector(".abh-lightbox-prev");
    var next = box.querySelector(".abh-lightbox-next");
    if (img) img.src = photoUrls[photoIndex];
    if (prev) prev.hidden = photoUrls.length < 2;
    if (next) next.hidden = photoUrls.length < 2;
    box.hidden = false;
    document.body.style.overflow = "hidden";
  }
  function openPhotos(urls) {
    photoUrls = (urls || []).map(function (u) { return String(u || ""); }).filter(Boolean).slice(0, 2);
    if (!photoUrls.length) return;
    showPhoto(0);
  }
  (function bindPhotoBox() {
    var box = photoLightbox();
    if (!box || box.getAttribute("data-bound") === "1") return;
    box.setAttribute("data-bound", "1");
    box.addEventListener("click", function (e) {
      if (e.target === box || e.target.closest(".abh-lightbox-close")) {
        closePhotos();
        return;
      }
      if (e.target.closest(".abh-lightbox-prev")) {
        showPhoto(photoIndex - 1);
        return;
      }
      if (e.target.closest(".abh-lightbox-next")) {
        showPhoto(photoIndex + 1);
      }
    });
    document.addEventListener("keydown", function (e) {
      if (!box || box.hidden) return;
      if (e.key === "Escape") {
        e.preventDefault();
        e.stopImmediatePropagation();
        closePhotos();
        return;
      }
      if (e.key === "ArrowLeft") {
        e.preventDefault();
        showPhoto(photoIndex - 1);
      }
      if (e.key === "ArrowRight") {
        e.preventDefault();
        showPhoto(photoIndex + 1);
      }
    });
  })();
  function playTrailer(key, title, tile) {
    key = String(key || "").replace(/[^A-Za-z0-9_-]/g, "");
    if (!key || !trailerBox || !card) return;
    if (trailerWatch && trailerWatch.flush) {
      try { trailerWatch.flush(); } catch (err) {}
      trailerWatch = null;
    }
    trailerTile = tile || null;
    var src = "https://www.youtube-nocookie.com/embed/" + encodeURIComponent(key) + "?rel=0&autoplay=1&enablejsapi=1&origin=" + encodeURIComponent(location.origin);
    var trailerStage = trailerBox.querySelector(".abh-picks-trailer-stage") || trailerBox;
    var frame = document.createElement("iframe");
    frame.src = src;
    frame.title = title || "Trailer";
    frame.setAttribute("allow", "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share");
    frame.setAttribute("allowfullscreen", "");
    frame.style.cssText = "position:absolute;inset:0;width:100%;height:100%;border:0;display:block;";
    trailerStage.innerHTML = "";
    trailerStage.appendChild(frame);
    if (window.abhTasteWatchTrailer) {
      var desk = tile && tile.closest("[data-ajax]");
      trailerWatch = window.abhTasteWatchTrailer(frame, {
        movieId: tile ? tile.getAttribute("data-movie-id") || "" : "",
        tmdb: tile ? tile.getAttribute("data-tmdb") || "" : "",
        ajax: (desk && desk.getAttribute("data-ajax")) || ajax,
        nonce: (desk && desk.getAttribute("data-nonce")) || nonce
      });
    }
    if (trailerStage !== trailerBox) {
      trailerStage.style.cssText = "position:absolute;inset:0;width:auto;height:auto;overflow:hidden;border-radius:16px;";
    }
    trailerBox.hidden = false;
    trailerBox.style.cssText = "display:block;position:absolute;top:0;left:0;right:0;bottom:0;width:100%;height:100%;z-index:20;background:#000;overflow:visible;border-radius:16px;";
    card.style.position = "relative";
    card.style.overflow = "visible";
    card.classList.add("is-playing-trailer");
    card.setAttribute("aria-label", title || "Trailer");
  }
  function stealHomePicks() {
    var home = document.querySelector("main .abh-shelf.is-home.is-picks");
    if (!home || !home.parentNode) return false;
    var slot = home.getBoundingClientRect();
    var spacer = document.createElement("div");
    spacer.className = "abh-picks-home-slot";
    spacer.setAttribute("aria-hidden", "true");
    spacer.style.height = Math.round(slot.height) + "px";
    spacer.style.width = "100%";
    homePark = { parent: home.parentNode, next: home.nextSibling, spacer: spacer };
    home.parentNode.insertBefore(spacer, home);
    stage.innerHTML = "";
    stage.appendChild(home);
    loaded = true;
    return true;
  }
  function restoreHomePicks() {
    if (!homePark || !homePark.parent) {
      homePark = null;
      return;
    }
    var shelf = stage.querySelector(".abh-shelf.is-picks");
    if (shelf) {
      if (homePark.next && homePark.next.parentNode === homePark.parent) {
        homePark.parent.insertBefore(shelf, homePark.next);
      } else {
        homePark.parent.appendChild(shelf);
      }
    }
    if (homePark.spacer && homePark.spacer.parentNode) {
      homePark.spacer.parentNode.removeChild(homePark.spacer);
    }
    homePark = null;
  }
  function mountFetchedPicks(html) {
    stage.innerHTML = stripStyles(html);
    loaded = true;
    var shelf = stage.querySelector(".abh-shelf.is-picks");
    if (shelf) {
      document.dispatchEvent(new Event("abh-shelf-rows-updated"));
      if (window.abhShelfPaint) window.abhShelfPaint();
      requestAnimationFrame(function () { window.dispatchEvent(new Event("resize")); });
      return true;
    }
    var desk = stage.querySelector(".abh-mystuff-desk");
    if (desk) {
      bindDesk(desk);
      markCurrent(desk);
      saveSnap(desk);
      topup(desk);
      return true;
    }
    return false;
  }
  function close() {
    if (typeof window.abhCloseVideoLightbox === "function") window.abhCloseVideoLightbox();
    stopTrailer();
    restoreHomePicks();
    pageNavPicks(false);
    modal.hidden = true;
    document.body.classList.remove("abh-picks-modal-open");
    document.body.classList.remove("abh-picks-has-page-nav");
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
    var taste = desk.querySelector(".abh-taste");
    var filling = !!desk._topup && real < 6;
    if (taste) {
      taste.classList.toggle("is-filling", filling);
      if (filling) taste.setAttribute("aria-busy", "true");
      else taste.removeAttribute("aria-busy");
    }
    if (!desk._topup) {
      if (real < 1) {
        var root = taste || desk;
        if (!root.querySelector(".abh-taste-empty") && grid.parentNode) {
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
      skel.style.animationDelay = ((i - real) * 0.12) + "s";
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
  function requestTopup(desk, keep, fast, signal) {
    var body = new URLSearchParams();
    body.set("action", "abh_taste_topup");
    body.set("nonce", (desk && desk.getAttribute("data-nonce")) || nonce);
    body.set("keep", JSON.stringify(keep || []));
    if (fast) body.set("fast", "1");
    var opts = {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    };
    if (signal) opts.signal = signal;
    return fetch((desk && desk.getAttribute("data-ajax")) || ajax, opts).then(function (res) { return res.json(); });
  }
  function topup(desk, deep) {
    if (!desk || desk._topup) return;
    if (reserveCount(desk) >= 18 && desk.querySelectorAll(".abh-taste-grid .abh-taste-tile").length >= 6) return;
    desk._topup = true;
    paintSkeletons(desk);
    // The cheapest answer first. A cached refill is a read of the films the row
    // already carries below its visible tiles; the full one walks TMDB and
    // mints a page for whatever it finds, which is seconds of work. Only a
    // pool that has run dry pays for that walk.
    requestTopup(desk, keepIds(desk, null), !deep).then(function (data) {
      desk._topup = false;
      if (data && data.success && data.data && data.data.drop) dropTilesById(desk, data.data.drop);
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
      if (!deep && (gridN < 6 || reserveCount(desk) < 6)) {
        topup(desk, true);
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
      if (!tile || !desk.contains(tile)) return;
      Array.prototype.forEach.call(desk.querySelectorAll(".is-picks-current"), function (el) {
        if (el !== tile) el.classList.remove("is-picks-current");
      });
      var active = document.activeElement;
      if (active && active.blur && !tile.contains(active) && active.closest && active.closest(".abh-taste-tile")) {
        active.blur();
      }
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
        body.set("index", String([].indexOf.call(grid.querySelectorAll(".abh-taste-tile"), tile)));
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
          if (window.abhPicksShowUndo) window.abhPicksShowUndo();
        }).catch(function () {});
        topup(desk);
        saveSnap(desk);
        return;
      }
      var heartPick = e.target.closest(".abh-heart-watched");
      if (heartPick) {
        var heartTile = heartPick.closest(".abh-taste-tile");
        if (heartTile && heartTile.classList.contains("abh-shelf-pick") && !heartTile.classList.contains("is-picks-now")) return;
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
        var logged = window.abhPicksLogAction
          ? window.abhPicksLogAction("love", tile ? tile.getAttribute("data-movie-id") : "", heartPick.getAttribute("data-tmdb") || "", deskAjax, deskNonce, tile && grid ? [].indexOf.call(grid.querySelectorAll(".abh-taste-tile"), tile) : 0)
          : Promise.resolve();
        if (tile && tile.parentNode) tile.parentNode.removeChild(tile);
        takeReserve(desk, grid);
        pruneDesk(desk);
        paintSkeletons(desk);
        logged.then(function () {
        return fetch(deskAjax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        });
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            if (window.abhClearIconBusy) window.abhClearIconBusy(heartPick);
            else heartPick.disabled = false;
            return;
          }
          if (window.abhPicksForgetMovie) {
            window.abhPicksForgetMovie(tile ? tile.getAttribute("data-movie-id") : 0, heartPick.getAttribute("data-tmdb") || "");
          }
          saveSnap(desk);
        }).catch(function () {
          if (window.abhClearIconBusy) window.abhClearIconBusy(heartPick);
          else heartPick.disabled = false;
        });
        topup(desk);
        return;
      }
      var play = e.target.closest(".abh-taste-trailer");
      if (play) {
        var tile = play.closest(".abh-taste-tile");
        if (tile && tile.classList.contains("abh-shelf-pick") && !tile.classList.contains("is-picks-now")) return;
        e.preventDefault();
        e.stopPropagation();
        var name = tile ? (tile.querySelector(".abh-taste-name") || {}).textContent : "";
        playTrailer(play.getAttribute("data-trailer") || "", name || "Trailer", tile);
        return;
      }
      var go = e.target.closest("a.poster-link, a.abh-taste-name, a.abh-taste-listing-cue");
      if (go && desk.contains(go)) {
        saveSnap(desk);
        close();
        return;
      }
      var savePick = e.target.closest(".abh-taste-someday, .abh-mystuff-mark-watch");
      if (!savePick) return;
      var saveTile = savePick.closest(".abh-taste-tile");
      if (saveTile && saveTile.classList.contains("abh-shelf-pick") && !saveTile.classList.contains("is-picks-now")) return;
      e.preventDefault();
      e.stopPropagation();
      if (savePick.disabled || savePick.classList.contains("abh-icon-btn-locked") || savePick.getAttribute("aria-disabled") === "true") return;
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
        // Keep Next Up when marking Saw it; Put back clears the queue.
      } else {
        // The row's one save is Someday Stack: saved, unwatched, unqueued.
        body.set("watched", "0");
        body.set("queued", "0");
      }
      var logged = window.abhPicksLogAction
        ? window.abhPicksLogAction(isWatch ? "watch" : "someday", tile ? tile.getAttribute("data-movie-id") : "", savePick.getAttribute("data-tmdb") || "", deskAjax, deskNonce, tile && grid ? [].indexOf.call(grid.querySelectorAll(".abh-taste-tile"), tile) : 0)
        : Promise.resolve();
      if (tile && tile.parentNode) tile.parentNode.removeChild(tile);
      takeReserve(desk, grid);
      pruneDesk(desk);
      // The row this tab is holding is now short a tile, and the snapshot has
      // to say so: a saved pick that came back on reopen would be the row
      // disagreeing with the journal.
      saveSnap(desk);
      logged.then(function () {
      return fetch(deskAjax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      });
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          if (window.abhClearIconBusy) window.abhClearIconBusy(savePick);
          else savePick.disabled = false;
        } else if (data.data && data.data.counts && typeof window.abhNoteLibraryCounts === "function") {
          window.abhNoteLibraryCounts(data.data.counts, data.data.item);
        }
      }).catch(function () {
        if (window.abhClearIconBusy) window.abhClearIconBusy(savePick);
        else savePick.disabled = false;
      });
    });
  }
  function pageLoopHead() {
    var tabs = document.querySelector(".abh-discovery-tabs");
    if (tabs && !modal.contains(tabs)) return tabs;
    var heads = document.querySelectorAll(".abh-library-loop-head");
    var i;
    for (i = 0; i < heads.length; i++) {
      if (modal.contains(heads[i])) continue;
      if (heads[i].closest(".abh-front-featured, .abh-home-recent-stack, .abh-home-recent-saw, .abh-home-services, .abh-home-pinboard")) continue;
      return heads[i];
    }
    return null;
  }
  function loopHeadBox(head) {
    if (!head) return null;
    var hr = head.getBoundingClientRect();
    return { top: hr.top, left: hr.left, width: hr.width };
  }
  function pinChrome() {
    var vw = document.documentElement.clientWidth || window.innerWidth;
    var top = 0;
    var left = 16;
    var width = Math.max(0, vw - 32);
    var shelf = document.querySelector("main .abh-shelf.is-home.is-picks");
    var spacer = document.querySelector(".abh-picks-home-slot");
    var primary = document.querySelector("#primary") || document.querySelector("main");
    var head = pageLoopHead();
    var box = null;
    if (head) {
      var hr = head.getBoundingClientRect();
      box = { top: hr.bottom, left: hr.left, width: hr.width };
    }
    if (!box && shelf && !modal.contains(shelf)) {
      box = loopHeadBox(shelf.querySelector(".abh-library-loop-head")) || shelf.getBoundingClientRect();
    } else if (!box && spacer) {
      box = spacer.getBoundingClientRect();
    } else if (!box && primary) {
      var pr2 = primary.getBoundingClientRect();
      var cs = window.getComputedStyle(primary);
      var padT = parseFloat(cs.paddingTop) || 0;
      var padL = parseFloat(cs.paddingLeft) || 0;
      var padR = parseFloat(cs.paddingRight) || 0;
      box = { top: pr2.top + padT, left: pr2.left + padL, width: pr2.width - padL - padR };
    } else if (!box) {
      var bar = document.querySelector(".abh-top-bar");
      var nav = document.querySelector(".navigation-outer-wrapper");
      var bottom = 0;
      if (bar) bottom = Math.max(bottom, bar.getBoundingClientRect().bottom);
      if (nav) bottom = Math.max(bottom, nav.getBoundingClientRect().bottom);
      box = { top: bottom + 18, left: left, width: width };
    }
    top = Math.max(0, Math.round(box.top));
    left = Math.max(0, Math.round(box.left));
    width = Math.max(0, Math.round(box.width));
    modal.style.setProperty("--abh-picks-chrome", top + "px");
    modal.style.setProperty("--abh-picks-gutter", left + "px");
    modal.style.setProperty("--abh-picks-gutter-right", Math.max(0, vw - left - width) + "px");
    var modalNav = modal.querySelector(".abh-library-loop-nav");
    if (modalNav) modalNav.scrollLeft = 0;
  }
  function pageNavPicks(on) {
    if (document.body.classList.contains("abh-front-page")) {
      document.body.classList.remove("abh-picks-has-page-nav");
      return;
    }
    var head = pageLoopHead();
    document.body.classList.toggle("abh-picks-has-page-nav", !!head);
    if (!head) return;
    var links = head.querySelectorAll("a, .abh-loop-nav-picks");
    var i;
    for (i = 0; i < links.length; i++) {
      var el = links[i];
      var isPicks = el.classList.contains("abh-loop-nav-picks") || el.getAttribute("data-abh-open-picks") === "1";
      if (on) {
        if (!el.hasAttribute("data-abh-nav-was-current")) {
          el.setAttribute("data-abh-nav-was-current", el.classList.contains("is-current") || el.getAttribute("aria-current") ? "1" : "0");
        }
        if (isPicks) {
          el.classList.add("is-current");
          if (el.tagName === "A") el.setAttribute("aria-current", "page");
          else el.setAttribute("aria-current", "true");
        } else {
          el.classList.remove("is-current");
          el.removeAttribute("aria-current");
        }
      } else if (el.hasAttribute("data-abh-nav-was-current")) {
        if (el.getAttribute("data-abh-nav-was-current") === "1") {
          el.classList.add("is-current");
          if (el.tagName === "A") el.setAttribute("aria-current", "page");
          else el.setAttribute("aria-current", "true");
        } else {
          el.classList.remove("is-current");
          el.removeAttribute("aria-current");
        }
        el.removeAttribute("data-abh-nav-was-current");
      }
    }
  }
  function open(force) {
    modal.hidden = false;
    document.body.classList.add("abh-picks-modal-open");
    pageNavPicks(true);
    pinChrome();
    if (!force && stealHomePicks()) {
      document.dispatchEvent(new Event("abh-shelf-rows-updated"));
      requestAnimationFrame(function () { window.dispatchEvent(new Event("resize")); });
      return;
    }
    if (loaded && !force && stage.querySelector(".abh-shelf.is-picks") && homePark) {
      document.dispatchEvent(new Event("abh-shelf-rows-updated"));
      requestAnimationFrame(function () { window.dispatchEvent(new Event("resize")); });
      return;
    }
    if (loaded && !force && stage.querySelector(".abh-mystuff-desk") && !stage.querySelector(".abh-shelf.is-picks")) {
      loaded = false;
      stage.innerHTML = "";
    }
    var snap = readSnap();
    if (snap && !force) {
      stage.innerHTML = snap;
      if (stage.querySelector(".abh-shelf.is-picks")) {
        try {
          sessionStorage.removeItem(snapKey);
        } catch (err) {}
        loaded = true;
        document.dispatchEvent(new Event("abh-shelf-rows-updated"));
        if (window.abhShelfPaint) window.abhShelfPaint();
        requestAnimationFrame(function () { window.dispatchEvent(new Event("resize")); });
        return;
      }
      try {
        sessionStorage.removeItem(snapKey);
      } catch (err) {}
      stage.innerHTML = "";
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
      if (!mountFetchedPicks(data.data.html)) {
        stage.innerHTML = "<p>Could not load picks.</p>";
      }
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
  document.addEventListener("click", function (e) {
    var photosBtn = e.target.closest(".abh-taste-photos");
    if (!photosBtn) return;
    e.preventDefault();
    e.stopPropagation();
    var cached = [];
    try {
      cached = JSON.parse(photosBtn.getAttribute("data-photos") || "[]");
    } catch (err) {
      cached = [];
    }
    if (cached && cached.length) {
      openPhotos(cached);
      return;
    }
    var desk = photosBtn.closest(".abh-mystuff-desk");
    var deskAjax = (desk && desk.getAttribute("data-ajax")) || ajax;
    var deskNonce = (desk && desk.getAttribute("data-nonce")) || nonce;
    photosBtn.disabled = true;
    var body = new URLSearchParams();
    body.set("action", "abh_taste_photos");
    body.set("nonce", deskNonce);
    body.set("movie_id", photosBtn.getAttribute("data-movie-id") || "");
    fetch(deskAjax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      photosBtn.disabled = false;
      var urls = data && data.success && data.data && data.data.photos ? data.data.photos : [];
      if (urls && urls.length) {
        urls = urls.slice(0, 2);
        photosBtn.setAttribute("data-photos", JSON.stringify(urls));
        openPhotos(urls);
      }
    }).catch(function () { photosBtn.disabled = false; });
  });
  window.abhOpenPicksModal = function () { open(false); };
  window.abhClosePicksModal = close;
  document.addEventListener("click", function (e) {
    if (modal.hidden) return;
    if (lightboxOpen()) return;
    var openBtn = e.target.closest("[data-abh-open-picks]");
    if (openBtn) {
      e.preventDefault();
      e.stopPropagation();
      close();
      return;
    }
    if (e.target.closest(".abh-picks-modal-card")) return;
    close();
  }, true);
  document.addEventListener("click", function (e) {
    if (modal.hidden) return;
    var play = e.target.closest("#abh-picks-modal .abh-taste-trailer");
    if (!play) return;
    var pick = play.closest(".abh-shelf-pick, .abh-taste-tile");
    if (pick && pick.classList.contains("abh-shelf-pick") && !pick.classList.contains("is-picks-now")) return;
    e.preventDefault();
    e.stopPropagation();
    var name = pick ? ((pick.querySelector(".abh-taste-name") || {}).textContent || "") : "";
    playTrailer(play.getAttribute("data-trailer") || "", name || "Trailer", pick);
  }, true);
  document.addEventListener("click", function (e) {
    var openBtn = e.target.closest("[data-abh-open-picks]");
    if (openBtn) {
      e.preventDefault();
      open(false);
      return;
    }
    var trailerClose = e.target.closest(".abh-picks-trailer-close");
    if (trailerClose && modal.contains(trailerClose)) {
      e.preventDefault();
      stopTrailer();
      return;
    }
    if (e.target === modal || e.target.closest(".abh-picks-modal-close")) {
      if (lightboxOpen()) {
        e.preventDefault();
        if (typeof window.abhCloseVideoLightbox === "function") window.abhCloseVideoLightbox();
        return;
      }
      if (isPlayingTrailer()) {
        e.preventDefault();
        stopTrailer();
        return;
      }
      close();
    }
  });
  window.addEventListener("resize", function () {
    if (!modal.hidden) pinChrome();
  });
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape" || modal.hidden) return;
    if (lightboxOpen()) return;
    if (isPlayingTrailer()) {
      stopTrailer();
      return;
    }
    close();
  });
})();
</script>
<script>
(function () {
  if (window.__abhTouchPeek) return;
  window.__abhTouchPeek = 1;
  function coarse() {
    try {
      return window.matchMedia("(hover: none)").matches || window.matchMedia("(pointer: coarse)").matches;
    } catch (err) {
      return false;
    }
  }
  function clearPeek(except) {
    Array.prototype.forEach.call(document.querySelectorAll(".abh-taste-tile.is-picks-peek"), function (el) {
      if (el !== except) el.classList.remove("is-picks-peek");
    });
    Array.prototype.forEach.call(document.querySelectorAll(".abh-shelf-box.is-shelf-peek"), function (el) {
      if (el !== except) el.classList.remove("is-shelf-peek");
    });
    Array.prototype.forEach.call(document.querySelectorAll(".is-poster-peek"), function (el) {
      if (el !== except) el.classList.remove("is-poster-peek");
    });
  }
  function closest(el, sel) {
    while (el && el.nodeType !== 1) el = el.parentElement || el.parentNode;
    if (!el) return null;
    try {
      if (el.closest) return el.closest(sel);
    } catch (err) {}
    while (el && el.nodeType === 1) {
      if (el.matches && el.matches(sel)) return el;
      el = el.parentElement;
    }
    return null;
  }
  function eventPath(e) {
    if (e && typeof e.composedPath === "function") {
      try { return e.composedPath(); } catch (err) {}
    }
    var path = [];
    var el = e && e.target;
    while (el) {
      path.push(el);
      el = el.parentElement || el.parentNode;
      if (el && el.nodeType !== 1) el = el.parentElement;
    }
    return path;
  }
  function pathHas(e, sel) {
    return eventPath(e).some(function (n) {
      return n && n.nodeType === 1 && n.matches && n.matches(sel);
    });
  }
  function isPeekControl(e) {
    var sel = ".abh-taste-actions, .abh-shelf-tape-actions, .abh-taste-trailer, .abh-taste-photos, .abh-taste-listing-cue, .abh-taste-avail, .abh-conjure-nextup, .abh-conjure-someday, .abh-conjure-tile-pills, .abh-icon-btn, .abh-picks-reject";
    if (pathHas(e, sel)) return true;
    try {
      var hit = document.elementFromPoint(e.clientX, e.clientY);
      if (hit && hit.closest && hit.closest(sel)) return true;
    } catch (err) {}
    return false;
  }
  document.addEventListener("click", function (e) {
    var cue = closest(e.target, ".abh-taste-listing-cue");
    if (!cue || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (cue.tagName === "A" && cue.getAttribute("href")) return;
    var pick = closest(cue, ".abh-shelf-pick, .abh-taste-tile");
    var link = pick && pick.querySelector("a.abh-shelf-cover-link, a.poster-link, a.abh-taste-name");
    if (!link || !link.href) return;
    e.preventDefault();
    e.stopPropagation();
    window.location.href = link.href;
  }, true);
  document.addEventListener("click", function (e) {
    if (!coarse() || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var tile = closest(e.target, ".abh-taste-tile");
    var box = closest(e.target, ".abh-shelf-box");
    if (tile) {
      if (isPeekControl(e)) {
        return;
      }
      if (tile.classList.contains("abh-shelf-pick") && tile.classList.contains("is-picks-now")) {
        return;
      }
      if (closest(e.target, "a.abh-taste-name")) return;
      if (tile.classList.contains("is-picks-prev") || tile.classList.contains("is-picks-next") || tile.classList.contains("is-picks-far-prev") || tile.classList.contains("is-picks-far-next")) {
        return;
      }
      if (!tile.classList.contains("is-picks-peek")) {
        e.preventDefault();
        e.stopPropagation();
        clearPeek(tile);
        tile.classList.add("is-picks-peek");
      }
      return;
    }
    if (box && !closest(box, ".abh-shelf.is-header")) {
      if (isPeekControl(e)) return;
      var pick = closest(box, ".abh-shelf-pick");
      if (pick && (pick.classList.contains("is-picks-prev") || pick.classList.contains("is-picks-next") || pick.classList.contains("is-picks-far-prev") || pick.classList.contains("is-picks-far-next"))) {
        return;
      }
      if (!box.classList.contains("is-shelf-peek")) {
        e.preventDefault();
        e.stopPropagation();
        clearPeek(box);
        box.classList.add("is-shelf-peek");
      }
      return;
    }
    var poster = closest(e.target, ".movie-tile, .abh-home-recent-cell.has-hover-actions, .abh-front-writeup-media-wrap.has-hover-actions");
    if (poster && poster.classList.contains("abh-home-recent-cell")) {
      return;
    }
    if (poster && poster.querySelector(".abh-taste-actions, .abh-taste-trailer, .abh-taste-listing-cue")) {
      if (isPeekControl(e)) return;
      if (closest(e.target, "a.abh-library-tile-title")) return;
      if (!poster.classList.contains("is-poster-peek")) {
        e.preventDefault();
        e.stopPropagation();
        clearPeek(poster);
        poster.classList.add("is-poster-peek");
      }
      return;
    }
    clearPeek(null);
  }, true);
  function showPicksUndo(on) {
    Array.prototype.forEach.call(document.querySelectorAll(".abh-taste-undo"), function (btn) {
      btn.hidden = !on;
    });
  }
  function restorePickTile(desk, html, index) {
    if (!desk || !html) return;
    var grid = desk.querySelector(".abh-taste-grid");
    if (!grid) return;
    var wrap = document.createElement("div");
    wrap.innerHTML = html;
    var tile = wrap.querySelector(".abh-taste-tile");
    if (!tile) return;
    var tiles = grid.querySelectorAll(".abh-taste-tile");
    index = parseInt(index, 10);
    if (isNaN(index) || index < 0) index = 0;
    var before = index < tiles.length ? tiles[index] : null;
    if (before) grid.insertBefore(tile, before);
    else grid.appendChild(tile);
    var box = desk.querySelector(".abh-taste-reserve");
    while (grid.querySelectorAll(".abh-taste-tile").length > 6) {
      var last = grid.querySelector(".abh-taste-tile:last-child");
      if (!last) break;
      if (box) box.insertBefore(last, box.firstChild);
      else last.parentNode.removeChild(last);
    }
  }
  window.abhPicksShowUndo = function () { showPicksUndo(true); };
  window.abhPicksLogAction = function (kind, movieId, tmdb, ajaxUrl, nonceVal, index) {
    var body = new URLSearchParams();
    body.set("action", "abh_taste_log");
    body.set("nonce", nonceVal || nonce);
    body.set("kind", kind);
    body.set("movie_id", String(movieId || ""));
    body.set("tmdb", String(tmdb || ""));
    if (index !== undefined && index !== null && index !== "") body.set("index", String(index));
    return fetch(ajaxUrl || ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (data && data.success) showPicksUndo(true);
      return data;
    });
  };
  document.addEventListener("click", function (e) {
    var btn = e.target.closest(".abh-taste-undo");
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if (btn.disabled) return;
    btn.disabled = true;
    var desk = btn.closest(".abh-mystuff-desk") || document.querySelector(".abh-mystuff-desk");
    var body = new URLSearchParams();
    body.set("action", "abh_taste_undo");
    body.set("nonce", (desk && desk.getAttribute("data-nonce")) || nonce);
    fetch((desk && desk.getAttribute("data-ajax")) || ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      btn.disabled = false;
      if (!data || !data.success || !data.data) return;
      restorePickTile(desk, data.data.html || "", data.data.index);
      showPicksUndo(!!data.data.can_undo);
      if (desk) saveSnap(desk);
    }).catch(function () { btn.disabled = false; });
  });
})();
</script>
		<?php
	},
	45
);

add_action( 'abh_taste_us_indie_cron', 'abh_taste_us_indie_cron' );

add_action(
	'init',
	static function () {
		if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
			wp_clear_scheduled_hook( 'abh_taste_us_indie_cron' );
			return;
		}
		if ( ! wp_next_scheduled( 'abh_taste_us_indie_cron' ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', 'abh_taste_us_indie_cron' );
		}
	}
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh backfill-us-indie',
		function ( $args, $assoc ) {
			$limit = isset( $assoc['limit'] ) ? (int) $assoc['limit'] : 24;
			$dry   = ! empty( $assoc['dry-run'] );
			$out   = abh_taste_backfill_us_indie( $limit, $dry );
			foreach ( $out['titles'] as $title ) {
				WP_CLI::log( ( $dry ? 'would keep: ' : 'kept: ' ) . $title );
			}
			WP_CLI::success(
				( $dry ? 'Listed ' : 'Kept ' ) . $out['kept'] . ' of ' . $out['tried'] . ' (next page ' . $out['page'] . ').'
			);
		}
	);
}

