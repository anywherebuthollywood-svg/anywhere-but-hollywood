<?php
/**
 * Production facts: what the filmmakers did to get the film made.
 *
 * The drafting prompt has no web access. Everything it draws on is the record,
 * and the record's only story-shaped field was the plot beats, so a draft asked
 * to open on "a fact" opened on the premise. Behind-the-scenes material is what
 * fixes that, and the desk already had a habit of finding it by hand: IMDb
 * trivia, read in a browser, pasted into the Angle box.
 *
 * That habit cannot be automated, and this module does not try. IMDb answers
 * this machine with an empty 202 on every title page, trivia included (the fact
 * check has a note about it in claude-draft.php), and no licensed trivia API
 * exists anywhere: OMDb has none, the IMDb datasets are non-commercial and carry
 * none, and TMDB, which the record comes from, has no trivia endpoint. Scraping
 * it would also be against their terms, which is the argument this site's own
 * source register already makes about HTML scraping.
 *
 * What is available is the material trivia is mostly drawn from: the film's
 * encyclopedia article. Its Production, Development, Casting, Filming and
 * Release sections carry the same stories in a form that can be read with a
 * documented API, under a licence that lets the facts be reused. Facts, not
 * sentences: the draft rewrites what it is told, and the fact check holds it to
 * the page.
 *
 * The article is found by IMDb id rather than by title, which is the lesson the
 * disc module already learned. A title and a year find the wrong film often
 * enough to matter, and every movie here carries cf_imdb_id, so one Wikidata
 * lookup for P345 returns the one item, and its enwiki sitelink is the article.
 * No guessing, no disambiguation pages.
 *
 * Read once and kept, because films do not change. The read is stamped on the
 * film either way, so a film with no article is not asked for again on every
 * draft, and an editor can ask again from Compose.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who is asking, and where to complain.
 *
 * Wikimedia answers a user agent it cannot read as a tool with an error page
 * rather than a status, which is how a first probe of this returned HTML where
 * JSON was expected. The same request with a product name, a URL and an address
 * came back clean, so the shape here is the one their policy asks for and it is
 * worth not simplifying.
 *
 * @return string
 */
function abh_production_notes_user_agent() {
	return (string) apply_filters(
		'abh_production_notes_user_agent',
		'AnywhereButHollywoodBot/1.0 (+https://anywherebuthollywood.com; desk@anywherebuthollywood.com)'
	);
}

/**
 * The sections that carry a production story, lower case.
 *
 * Matched against a heading with its parenthetical dropped, at any depth, so
 * "=== Filming ===" under "== Production ==" counts. Everything else is left
 * alone on purpose: the plot, the cast list and the reception are either already
 * on the record or not a fact to open on.
 *
 * @return string[]
 */
function abh_production_notes_sections() {
	$sections = (array) apply_filters(
		'abh_production_notes_sections',
		array( 'production', 'development', 'writing', 'casting', 'filming', 'shooting', 'music', 'soundtrack', 'release' )
	);
	$clean = array();
	foreach ( $sections as $section ) {
		$section = strtolower( trim( (string) $section ) );
		if ( $section !== '' ) {
			$clean[] = $section;
		}
	}
	return $clean;
}

/**
 * The headings whose content a writeup may not use, lower case.
 *
 * A writeup never mentions physical media, disc labels or editions (the drafting
 * rules say so in as many words), so material under these headings is not a
 * production fact however factual it is: it is a sentence the draft has to be
 * told to leave out, and a hook the desk cannot open on. Blood Freak's article
 * is the case that found this: no production section at all, and its Release
 * section holding nothing but three DVD dates under === Home media ===.
 *
 * @return string[]
 */
function abh_production_notes_disc_sections() {
	$sections = (array) apply_filters(
		'abh_production_notes_disc_sections',
		array( 'home media', 'home video', 'home release', 'home releases', 'home entertainment', 'dvd', 'dvd releases', 'blu-ray', 'blu ray', 'vhs', 'laserdisc', 'physical media' )
	);
	$clean = array();
	foreach ( $sections as $section ) {
		$section = strtolower( trim( (string) $section ) );
		if ( $section !== '' ) {
			$clean[] = $section;
		}
	}
	return $clean;
}

/**
 * Whether a sentence is about a disc rather than about the film.
 *
 * Checked on the sentence as well as the heading, because an article can put a
 * disc date under the release heading itself. The match is on the words that can
 * only mean a home edition, so "released in 1972" stays and "released on DVD"
 * does not.
 *
 * @param string $sentence
 * @return bool
 */
function abh_production_notes_disc_sentence( $sentence ) {
	return (bool) preg_match( '/\b(?:DVD|Blu-?ray|VHS|laserdisc|betamax|box set|home (?:media|video|entertainment)|disc releases?|download and stream)\b/i', (string) $sentence );
}

/**
 * Drop the disc sentences, keeping the order and the punctuation of the rest.
 *
 * @param string $notes One paragraph of facts.
 * @return string
 */
function abh_production_notes_drop_disc( $notes ) {
	$notes = trim( (string) $notes );
	if ( $notes === '' || ! abh_production_notes_disc_sentence( $notes ) ) {
		return $notes;
	}
	$kept = array();
	foreach ( (array) preg_split( '/(?<=[.!?])\s+/u', $notes ) as $sentence ) {
		$sentence = trim( (string) $sentence );
		if ( $sentence !== '' && ! abh_production_notes_disc_sentence( $sentence ) ) {
			$kept[] = $sentence;
		}
	}
	return trim( implode( ' ', $kept ) );
}

/**
 * How much of it reaches a prompt.
 *
 * A draft is under 200 words and the hook is one sentence of it, so a few
 * hundred words of material is plenty and more would only crowd the record it
 * sits beside.
 *
 * @return int Characters.
 */
function abh_production_notes_limit() {
	$limit = (int) apply_filters( 'abh_production_notes_limit', 1200 );
	return $limit >= 200 ? $limit : 1200;
}

/**
 * How long an empty read is trusted.
 *
 * A film with no article, or with an article that has nothing about the
 * production in it, is worth asking about again when the article grows one.
 * A film that answered is never asked again by itself.
 *
 * @return int Days.
 */
function abh_production_notes_retry_days() {
	$days = (int) apply_filters( 'abh_production_notes_retry_days', 30 );
	return $days > 0 ? $days : 30;
}

/**
 * The heading a line is, or an empty string when the line is prose.
 *
 * @param string $line
 * @return string Lower case, parenthetical dropped.
 */
function abh_production_notes_heading( $line ) {
	return abh_production_notes_heading_parts( $line )[1];
}

/**
 * How deep a heading sits, or 0 for a line that is not one.
 *
 * The depth is what tells a subsection from the next section: an article that
 * writes its release facts under `=== Home media ===` and nothing under
 * `== Release ==` has no release prose at the top level at all, and one that
 * keeps `=== Filming ===` inside `== Production ==` is still talking about the
 * production when the subsection starts.
 *
 * @param string $line
 * @return int
 */
function abh_production_notes_heading_level( $line ) {
	return abh_production_notes_heading_parts( $line )[0];
}

/**
 * A heading's depth and its name, read once.
 *
 * @param string $line
 * @return array Level, name. Both empty when the line is not a heading.
 */
function abh_production_notes_heading_parts( $line ) {
	if ( ! preg_match( '/^(={2,6})\s*(.+?)\s*\1$/', trim( (string) $line ), $found ) ) {
		return array( 0, '' );
	}
	$heading = preg_replace( '/\s*\([^)]*\)\s*$/', '', $found[2] );
	return array( strlen( $found[1] ), strtolower( trim( (string) $heading ) ) );
}

/**
 * Trim the noise a plain-text article carries.
 *
 * @param string $text
 * @return string
 */
function abh_production_notes_clean( $text ) {
	$text = (string) $text;
	$text = preg_replace( '/\[(?:citation needed|note \d+|nb \d+|edit)\]/i', '', $text );
	$text = str_replace( array( '()', '( )', '  ' ), array( '', '', ' ' ), $text );
	return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Cut to length at a sentence, or at a word when there is no sentence to cut at.
 *
 * The material is facts for a prompt rather than prose for a page, so a clean
 * cut is the whole requirement: no half word, and a full stop where one lands
 * inside the first half of the allowance.
 *
 * @param string $notes
 * @param int    $limit
 * @return string
 */
function abh_production_notes_cap( $notes, $limit ) {
	$notes = (string) $notes;
	$limit = (int) $limit;
	if ( $limit < 1 || strlen( $notes ) <= $limit ) {
		return $notes;
	}
	$cut = substr( $notes, 0, $limit );
	$end = 0;
	foreach ( array( '. ', '! ', '? ' ) as $stop ) {
		$at = strrpos( $cut, $stop );
		if ( false !== $at && $at > $end ) {
			$end = $at + 1;
		}
	}
	if ( $end > (int) ( $limit / 3 ) ) {
		return trim( substr( $cut, 0, $end ) );
	}
	$space = strrpos( $cut, ' ' );
	return trim( false !== $space ? substr( $cut, 0, $space ) : $cut );
}

/**
 * The production material out of a plain-text article.
 *
 * Takes what `prop=extracts&explaintext=1` returns: headings still marked with
 * their equals signs, prose underneath, no markup. Kept apart from the network
 * so the reading of it can be checked without asking anyone.
 *
 * @param string $text
 * @param int    $limit Characters, 0 for the site's allowance.
 * @return string
 */
function abh_production_notes_extract( $text, $limit = 0 ) {
	$text   = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$limit  = $limit > 0 ? (int) $limit : abh_production_notes_limit();
	$wanted = abh_production_notes_sections();
	$disc   = abh_production_notes_disc_sections();
	$keep   = false;
	$lines  = array();
	$open   = array();
	foreach ( explode( "\n", $text ) as $line ) {
		$heading = abh_production_notes_heading_parts( $line );
		if ( $heading[0] > 0 ) {
			// A heading closes every section at its own depth or deeper, and
			// opens one of its own. What is kept is decided by the whole stack
			// rather than by the nearest heading: a subsection carries the
			// section it sits in, so `=== Home media ===` under a wanted
			// `== Release ==` is release material, and an unwanted `=== Plot
			// summary ===` under it is not the end of the release section.
			//
			// A disc heading is the exception and wins over the stack: it keeps
			// its content out whatever it sits under, because a writeup may not
			// mention any of it.
			foreach ( array_keys( $open ) as $depth ) {
				if ( $depth >= $heading[0] ) {
					unset( $open[ $depth ] );
				}
			}
			$open[ $heading[0] ] = in_array( $heading[1], $disc, true ) ? -1 : ( in_array( $heading[1], $wanted, true ) ? 1 : 0 );
			$keep                = in_array( 1, $open, true ) && ! in_array( -1, $open, true );
			continue;
		}
		$line = trim( $line );
		if ( $keep && $line !== '' ) {
			$lines[] = $line;
		}
	}
	if ( ! $lines ) {
		return '';
	}
	return abh_production_notes_cap( abh_production_notes_drop_disc( abh_production_notes_clean( implode( ' ', $lines ) ) ), $limit );
}

/**
 * One JSON read, with the timeout and the agent this machine is allowed to use.
 *
 * @param string $url
 * @return array|WP_Error
 */
function abh_production_notes_get( $url ) {
	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 8,
			'headers' => array(
				'User-Agent' => abh_production_notes_user_agent(),
				'Accept'     => 'application/json',
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return new WP_Error( 'abh_production_notes_http', 'The source answered ' . $code . '.' );
	}
	$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'abh_production_notes_read', 'The source answered with something other than JSON.' );
	}
	return $data;
}

/**
 * The film's IMDb id, normalised.
 *
 * @param int $movie_id
 * @return string
 */
function abh_production_notes_imdb( $movie_id ) {
	$value = (string) get_post_meta( (int) $movie_id, 'cf_imdb_id', true );
	if ( function_exists( 'abh_upcmdb_imdb_id' ) ) {
		return (string) abh_upcmdb_imdb_id( $value );
	}
	$value = strtolower( trim( $value ) );
	if ( preg_match( '/^tt[0-9]{5,}$/', $value ) ) {
		return $value;
	}
	return preg_match( '/^[0-9]{5,}$/', $value ) ? 'tt' . $value : '';
}

/**
 * The English article for an IMDb id, or an empty string.
 *
 * Two documented lookups and no searching: the IMDb id is a Wikidata statement,
 * so one search returns the item and the item names its article. A title and a
 * year find a different film with the same name often enough to matter, which is
 * the lesson the disc lookup already learned.
 *
 * @param string $imdb_id
 * @return string Article title.
 */
function abh_production_notes_wiki_title( $imdb_id ) {
	$imdb_id = strtolower( trim( (string) $imdb_id ) );
	if ( ! preg_match( '/^tt[0-9]{5,}$/', $imdb_id ) ) {
		return '';
	}
	$found = abh_production_notes_get(
		'https://www.wikidata.org/w/api.php?action=query&format=json&list=search&srlimit=1&srsearch='
		. rawurlencode( 'haswbstatement:P345=' . $imdb_id )
	);
	if ( is_wp_error( $found ) ) {
		return '';
	}
	$item = isset( $found['query']['search'][0]['title'] ) ? (string) $found['query']['search'][0]['title'] : '';
	if ( ! preg_match( '/^Q[0-9]+$/', $item ) ) {
		return '';
	}
	$entity = abh_production_notes_get(
		'https://www.wikidata.org/w/api.php?action=wbgetentities&format=json&props=sitelinks&sitefilter=enwiki&ids=' . $item
	);
	if ( is_wp_error( $entity ) ) {
		return '';
	}
	$title = isset( $entity['entities'][ $item ]['sitelinks']['enwiki']['title'] )
		? (string) $entity['entities'][ $item ]['sitelinks']['enwiki']['title']
		: '';
	return trim( $title );
}

/**
 * The plain text of an article, and the title it resolved to.
 *
 * @param string $title
 * @return array|WP_Error Keys text, title.
 */
function abh_production_notes_article( $title ) {
	$data = abh_production_notes_get(
		'https://en.wikipedia.org/w/api.php?action=query&format=json&redirects=1&prop=extracts&explaintext=1&titles='
		. rawurlencode( (string) $title )
	);
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$page = isset( $data['query']['pages'] ) && is_array( $data['query']['pages'] ) ? reset( $data['query']['pages'] ) : null;
	if ( ! is_array( $page ) || ! empty( $page['missing'] ) || ! isset( $page['extract'] ) ) {
		return new WP_Error( 'abh_production_notes_missing', 'That film has no article.' );
	}
	return array(
		'text'  => (string) $page['extract'],
		'title' => isset( $page['title'] ) ? (string) $page['title'] : (string) $title,
	);
}

/**
 * Read a film's production facts and keep them.
 *
 * Never overwrites what it finds with nothing. A film whose article has no
 * production sections, or no article at all, keeps whatever is already in the
 * box: a read that comes back empty is weather, and the sentences an editor put
 * there by hand are not.
 *
 * @param int $movie_id
 * @return array Keys notes, source, title, found, imdb.
 */
function abh_production_notes_read( $movie_id ) {
	$movie_id = (int) $movie_id;
	$result   = array(
		'notes'  => '',
		'source' => '',
		'title'  => '',
		'found'  => false,
		'imdb'   => '',
	);
	if ( $movie_id < 1 ) {
		return $result;
	}
	$imdb = abh_production_notes_imdb( $movie_id );
	// Stamped before the reads rather than after them, so a source that is down
	// or slow is not asked again on the next draft of the same film.
	update_post_meta( $movie_id, 'cf_production_notes_at', (string) time() );
	update_post_meta( $movie_id, 'cf_production_notes_imdb', $imdb );
	$result['imdb'] = $imdb;
	if ( $imdb === '' ) {
		return $result;
	}
	$title = abh_production_notes_wiki_title( $imdb );
	if ( $title === '' ) {
		return $result;
	}
	$article = abh_production_notes_article( $title );
	if ( is_wp_error( $article ) ) {
		return $result;
	}
	$result['title'] = $article['title'];
	$notes           = abh_production_notes_extract( $article['text'] );
	if ( $notes === '' ) {
		return $result;
	}
	$result['notes']  = $notes;
	$result['source'] = 'https://en.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $article['title'] ) );
	$result['found']  = true;
	update_post_meta( $movie_id, 'cf_production_notes', $notes );
	update_post_meta( $movie_id, 'cf_production_notes_source', $result['source'] );
	return $result;
}

/**
 * The film's production facts, reading them once when the record has none.
 *
 * This is what the drafting path calls. A film that has answered is answered
 * for good, because an article's production section does not move; a film that
 * answered with nothing is asked again after the retry window, in case it has
 * grown one. A corrected IMDb id counts as a new question.
 *
 * @param int  $movie_id
 * @param bool $refresh Read again even when the record holds an answer.
 * @return string
 */
function abh_production_notes( $movie_id, $refresh = false ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return '';
	}
	$notes = trim( (string) get_post_meta( $movie_id, 'cf_production_notes', true ) );
	$at    = (int) get_post_meta( $movie_id, 'cf_production_notes_at', true );
	$read  = (string) get_post_meta( $movie_id, 'cf_production_notes_imdb', true );
	$imdb  = abh_production_notes_imdb( $movie_id );
	// A locked field is one an editor corrected by hand, and this site reads that
	// as the editor owning the box. The button in Compose is the way back: it asks
	// for the read by name rather than leaving it to the next draft.
	$locks = get_post_meta( $movie_id, 'abh_film_fact_locks', true );
	if ( ! $refresh && is_array( $locks ) && in_array( 'cf_production_notes', $locks, true ) ) {
		return $notes;
	}
	if ( ! $refresh && $read === $imdb && $at > 0 ) {
		if ( $notes !== '' || ( time() - $at ) < abh_production_notes_retry_days() * DAY_IN_SECONDS ) {
			return $notes;
		}
	}
	$result = abh_production_notes_read( $movie_id );
	return $result['notes'] !== '' ? $result['notes'] : $notes;
}

/**
 * The page the notes were read from, for the box they sit in.
 *
 * @param int $movie_id
 * @return string
 */
function abh_production_notes_source( $movie_id ) {
	return (string) get_post_meta( (int) $movie_id, 'cf_production_notes_source', true );
}

/**
 * The first fact in the notes, for the Angle box.
 *
 * The Angle box is the one part of a request that is staff words rather than
 * record fields, so it is where a hook the desk picked goes: the button on
 * Compose and on the Editorial screen writes this line there, and the draft is
 * told to follow the angle's framing. The fact is picked by the read rather
 * than by the writer, so it is a starting point and the box stays editable.
 *
 * One sentence, because a fact runs to one; when the first sentence is longer
 * than a box's worth, it is cut at a word rather than mid-word. No full stop is
 * added to a cut, so a line that ends without one reads as unfinished and the
 * editor finishes it.
 *
 * @param int $movie_id
 * @return string
 */
function abh_production_notes_hook( $movie_id ) {
	$notes = trim( (string) get_post_meta( (int) $movie_id, 'cf_production_notes', true ) );
	if ( $notes === '' ) {
		return '';
	}
	$notes = trim( (string) preg_replace( '/\s+/u', ' ', $notes ) );
	// The first sentence that is about the film rather than about a disc: the
	// notes are already filtered at the read, and a box filled by hand is not,
	// so the hook checks for itself rather than trusting the box.
	$hook  = '';
	foreach ( (array) preg_split( '/(?<=[.!?])\s+/u', $notes ) as $sentence ) {
		$sentence = trim( (string) $sentence );
		if ( $sentence !== '' && ! abh_production_notes_disc_sentence( $sentence ) ) {
			$hook = $sentence;
			break;
		}
	}
	if ( $hook === '' ) {
		return '';
	}
	if ( strlen( $hook ) <= 400 ) {
		return $hook;
	}
	$cut   = substr( $hook, 0, 400 );
	$space = strrpos( $cut, ' ' );
	return rtrim( false !== $space ? substr( $cut, 0, $space ) : $cut, ' ,;:' );
}

/**
 * Read again, on request, from the Compose panel.
 *
 * The button exists because the read is a guess about where the material is.
 * It is staff-only, it costs nothing, and it writes the field the draft reads
 * rather than a copy of it.
 *
 * @return void
 */
function abh_ajax_production_notes_read() {
	check_ajax_referer( 'abh_claude_draft', 'nonce' );
	if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to read production notes.' ), 403 );
	}
	$movie_id = isset( $_POST['movie_id'] ) ? (int) $_POST['movie_id'] : 0;
	if ( $movie_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Pick a film first.' ), 400 );
	}
	$read = abh_production_notes_read( $movie_id );
	if ( $read['notes'] !== '' ) {
		$message = 'Production facts read from ' . $read['title'] . '. The next draft opens on them.';
	} elseif ( $read['imdb'] === '' ) {
		$message = 'This film has no IMDb id on its record, so there is no article to find. Write the fact here by hand.';
	} elseif ( $read['title'] === '' ) {
		$message = 'No article was found for ' . $read['imdb'] . '. Write the fact here by hand.';
	} else {
		$message = $read['title'] . ' has nothing about the production in it yet. What is in the box is kept.';
	}
	wp_send_json_success(
		array(
			'notes'   => $read['notes'],
			'source'  => $read['source'],
			'title'   => $read['title'],
			// The line the Use This Hook button writes into the Angle box, taken
			// from what the film holds now rather than from what this read found,
			// so a read that came back empty still leaves a hook from a box an
			// editor filled by hand.
			'hook'    => abh_production_notes_hook( $movie_id ),
			'message' => $message,
		)
	);
}
add_action( 'wp_ajax_abh_production_notes_read', 'abh_ajax_production_notes_read' );
