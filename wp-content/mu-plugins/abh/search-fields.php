<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a film search reads.
 *
 * The header box has four modes. Catalog is every film: on-site movie records
 * (the same fields Featured and the Library read) plus TMDB for titles the
 * site has not minted yet. Featured, Watched, Someday Stack and Collection stay
 * local. Collection uses the same fields, but only on the pressings a member
 * has claimed. A label, a UPC, or a catalog number are what a collector types
 * when the title is the one thing they already know.
 *
 * A query is read word by word rather than as one phrase, so a format and a
 * country can be asked for together — see abh_search_movie_ids_sql(). Each
 * token is a whole word: "boy" does not reach "boyfriend". Double quotes
 * keep words together: "endless highway" is one token, not two.
 */
function abh_search_movie_meta_keys() {
	return array(
		'cf_movie_name',
		'cf_release_year',
		'cf_director',
		'cf_writers',
		'cf_producers',
		'cf_cinematography',
		'cf_music',
		'cf_cast',
		'cf_production_countries',
		'cf_origin_country',
		'cf_keywords',
		'cf_genres',
		'cf_overview',
		'cf_plot',
		'abh_editorial',
	);
}

function abh_search_disc_meta_keys() {
	return array(
		'abh_disc_label',
		'abh_disc_set',
		'abh_disc_format',
		'abh_disc_country',
		'abh_disc_region',
		'abh_disc_year',
		'abh_disc_upc',
		'abh_disc_catalog_number',
		'abh_disc_discs',
		'abh_disc_public_note',
	);
}

/**
 * Keywords whose on-page Conjure pill uses this word.
 *
 * Pills rewrite "Road Movie" as "Endless highway". The stored CSV still has
 * the TMDB term, so a search that only reads meta misses the label a member
 * typed from the gold chip. Each word of a flavor label is treated as a
 * pointer back to the source keyword.
 *
 * @return string[]
 */
function abh_search_vibe_keywords_for_term( $term ) {
	$term = strtolower( trim( (string) $term ) );
	if ( $term === '' || ! function_exists( 'abh_conjure_flavor_map' ) ) {
		return array();
	}
	$out = array();
	foreach ( abh_conjure_flavor_map() as $keyword => $label ) {
		$label_l = strtolower( (string) $label );
		$words   = preg_split( '/[\s\-\']+/', $label_l );
		if ( $term === $label_l || $term === strtolower( (string) $keyword ) || in_array( $term, $words, true ) ) {
			$out[] = (string) $keyword;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * The stored format keys a query names, e.g. "blu" or "4k".
 *
 * abh_disc_format holds the key ("uhd") while the label a collector knows
 * ("4K UHD") is only written into the edition's title, so a prefix of either
 * one is turned into the stored key. A prefix, not a substring: "the" is not
 * a format even though it sits inside "other".
 */
function abh_search_disc_format_keys( $q ) {
	$q = strtolower( trim( (string) $q ) );
	if ( $q === '' || ! function_exists( 'abh_disc_formats' ) ) {
		return array();
	}
	$keys = array();
	foreach ( abh_disc_formats() as $key => $label ) {
		$key   = (string) $key;
		$label = strtolower( (string) $label );
		if ( strpos( $label, $q ) === 0 || strpos( strtolower( $key ), $q ) === 0 ) {
			$keys[] = $key;
		}
	}
	return $keys;
}

/**
 * A comma-separated list of quoted values, for an IN ( ... ) clause.
 */
function abh_search_sql_list( $values ) {
	global $wpdb;
	$parts = array();
	foreach ( (array) $values as $value ) {
		$parts[] = $wpdb->prepare( '%s', (string) $value );
	}
	return $parts ? implode( ', ', $parts ) : "''";
}

/**
 * True when $expr holds $term as a whole word.
 *
 * REGEXP word edges ([[:<:]] / [[:>:]]) rather than LOCATE(), so "ex" does
 * not hit Explode and "boy" does not hit boyfriend. The pattern is quoted
 * with prepare() the same way the old needle was: no % reaches the library
 * query that later runs through prepare().
 *
 * $expr is a trusted SQL identifier (p.post_title), never a query string.
 */
function abh_search_word_sql( $expr, $term ) {
	global $wpdb;
	$rx      = preg_quote( strtolower( (string) $term ), '/' );
	$pattern = $wpdb->prepare( '%s', '[[:<:]]' . $rx . '[[:>:]]' );
	return 'LOWER(' . $expr . ') REGEXP ' . $pattern;
}

/**
 * The names the movie page prints from cf_cast.
 *
 * TMDB stores "Actor (Character (uncredited))". Starring strips the
 * parentheses, so a search that still read the raw string would hit King Lear
 * for "alien" while the page only showed Woody Allen.
 *
 * Two peels cover the nested "(role (note))" shape; leftover parens are empty.
 */
function abh_search_cast_plain_sql( $expr ) {
	$peel = "REGEXP_REPLACE(%s, '\\\\([^()]*\\\\)', '')";
	return 'TRIM(' . sprintf( $peel, sprintf( $peel, $expr ) ) . ')';
}

/**
 * True when the film has a writeup, so TMDB overview/plot stay out of search.
 */
function abh_search_has_writeup_sql( $post_id_expr = 'p.ID' ) {
	global $wpdb;
	return "EXISTS (SELECT 1 FROM {$wpdb->postmeta} abh_ew WHERE abh_ew.post_id = {$post_id_expr} AND abh_ew.meta_key = 'abh_editorial' AND TRIM(abh_ew.meta_value) <> '')";
}

/**
 * Film meta match for one search word: billed names for cf_cast, writeup instead
 * of TMDB synopsis when both exist.
 */
function abh_search_film_meta_sql( $term ) {
	$meta     = abh_search_word_sql( 'fm.meta_value', $term );
	$cast     = abh_search_word_sql( abh_search_cast_plain_sql( 'fm.meta_value' ), $term );
	$writeup  = abh_search_has_writeup_sql( 'p.ID' );
	$tmdb_prose = "fm.meta_key IN ('cf_overview','cf_plot')";
	return "( CASE WHEN {$tmdb_prose} AND {$writeup} THEN 0 WHEN fm.meta_key = 'cf_cast' THEN {$cast} ELSE {$meta} END )";
}

/**
 * The words a query asks with.
 *
 * "VHS Japan" is two questions, not one phrase: no edition is titled that way
 * — "VHS · Pony Canyon · Japan" is the shape the title takes — so a phrase
 * search answers nothing and a collector who knows both facts gets an empty
 * list. Splitting on whitespace lets each word stand on its own, so a format
 * and a country can be asked for together.
 *
 * Double quotes pin words next to each other: `"Search Fixture"` is one
 * token that has to appear in that order, while the same words without
 * quotes still count separately.
 *
 * @return string[]
 */
function abh_search_terms( $q ) {
	// "%" and "_" are the two LIKE wildcards: the library drops both before
	// building its own LIKE, and dropping them here keeps the three modes
	// asking the same question. Neither character appears in a title, a label
	// or a barcode, so nothing searchable is lost. Curly quotes from a Mac
	// keyboard are treated as the straight quotes that wrap a phrase.
	$q = str_replace(
		array( '%', '_', "\xE2\x80\x9C", "\xE2\x80\x9D" ),
		array( ' ', ' ', '"', '"' ),
		(string) $q
	);
	$terms = array();
	if ( preg_match_all( '/"([^"]*)(?:"|$)|(\S+)/u', $q, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $row ) {
			$part = isset( $row[1] ) && $row[1] !== '' ? $row[1] : ( isset( $row[2] ) ? $row[2] : '' );
			$part = trim( (string) $part );
			$part = trim( $part, "\"'`´" );
			$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $part ) : strlen( $part );
			// Rock 'n' Roll splits into a leftover "n" that AND-matches every
			// other word and hides the film. One-letter tokens are not searches.
			if ( $part !== '' && $len >= 2 ) {
				$terms[] = $part;
			}
		}
	}
	// Past a handful of words it is no longer a search, and every extra word is
	// another pass over the meta table.
	if ( count( $terms ) > 6 ) {
		$terms = array_slice( $terms, 0, 6 );
	}
	return $terms;
}

/**
 * One word's matches, as rows of (movie_id, term_no).
 *
 * Whole-word REGEXP rather than LIKE keeps every % out of this SQL. The
 * library and the featured endpoint splice it into queries that are then
 * handed to wpdb::prepare(), and a '%star%' pattern would make prepare()
 * read the first letter of the term as a placeholder. Both wildcards are
 * therefore dropped before the words are split (see abh_search_terms())
 * and every other character is quoted by prepare().
 *
 * The disc half matches the edition's own title too: it is written from the
 * format label, the label and the country, which is what a collector reads.
 *
 * @param string $term    One word of the query.
 * @param int    $term_no Its position, so the words can be counted together.
 * @return string
 */
function abh_search_term_hits_sql( $term, $term_no ) {
	global $wpdb;
	$title       = abh_search_word_sql( 'p.post_title', $term );
	$content     = abh_search_word_sql( 'p.post_content', $term );
	$meta        = abh_search_film_meta_sql( $term );
	$tag_name    = abh_search_word_sql( 't.name', $term );
	$disc_title  = abh_search_word_sql( 'd.post_title', $term );
	$disc_meta   = abh_search_word_sql( 'dm.meta_value', $term );
	$movie_keys  = abh_search_sql_list( abh_search_movie_meta_keys() );
	$disc_keys   = abh_search_sql_list( abh_search_disc_meta_keys() );
	$formats     = '';
	$format_keys = abh_search_disc_format_keys( $term );
	if ( $format_keys ) {
		$formats = " OR ( dm.meta_key = 'abh_disc_format' AND dm.meta_value IN (" . abh_search_sql_list( $format_keys ) . ') )';
	}
	$vibe     = '';
	$vibe_kw  = abh_search_vibe_keywords_for_term( $term );
	if ( $vibe_kw ) {
		$parts = array();
		foreach ( $vibe_kw as $keyword ) {
			$parts[] = abh_search_word_sql( 'fm.meta_value', $keyword );
		}
		$vibe = ' OR ( fm.meta_key = \'cf_keywords\' AND ( ' . implode( ' OR ', $parts ) . ' ) )';
	}
	$term_no   = (int) $term_no;
	$has_writeup = abh_search_has_writeup_sql( 'p.ID' );
	$movie_sql = "SELECT DISTINCT p.ID AS movie_id, {$term_no} AS term_no FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} fm ON fm.post_id = p.ID AND fm.meta_key IN ({$movie_keys})
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND ( {$title} OR ( NOT ( {$has_writeup} ) AND {$content} ) OR {$meta}{$vibe} )";
	$tag_sql   = "SELECT DISTINCT p.ID AS movie_id, {$term_no} AS term_no FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy IN ('movie_category','post_tag')
		INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND {$tag_name}";
	$disc_sql  = "SELECT DISTINCT d.post_parent AS movie_id, {$term_no} AS term_no FROM {$wpdb->posts} d
		LEFT JOIN {$wpdb->postmeta} dm ON dm.post_id = d.ID AND dm.meta_key IN ({$disc_keys})
		WHERE d.post_type = 'abh_disc' AND d.post_status = 'publish' AND d.post_parent > 0
			AND ( {$disc_title} OR {$disc_meta}{$formats} )";
	return "{$movie_sql} UNION ALL {$tag_sql} UNION ALL {$disc_sql}";
}

/**
 * Lowercased title/query for ranking: collapsed space, leading article dropped.
 *
 * @param string $s
 * @return string
 */
function abh_search_norm_title( $s ) {
	$s = strtolower( trim( (string) $s ) );
	$s = preg_replace( '/\s+/u', ' ', $s );
	if ( ! is_string( $s ) || $s === '' ) {
		return '';
	}
	$stripped = preg_replace( '/^(the|a|an)\s+/', '', $s );
	return ( is_string( $stripped ) && $stripped !== '' ) ? $stripped : $s;
}

/**
 * SQL that sorts a title ignoring a leading English article (The / A / An).
 *
 * Display still shows the full name. "The Godfather" files under G.
 *
 * @param string $expr SQL expression that yields the title.
 * @return string
 */
function abh_title_sort_sql( $expr ) {
	$expr = (string) $expr;
	if ( $expr === '' ) {
		return "''";
	}
	$t = 'TRIM(' . $expr . ')';
	return 'LOWER(CASE'
		. " WHEN LOWER({$t}) LIKE 'the %' THEN TRIM(SUBSTRING({$t}, 5))"
		. " WHEN LOWER({$t}) LIKE 'an %' THEN TRIM(SUBSTRING({$t}, 4))"
		. " WHEN LOWER({$t}) LIKE 'a %' THEN TRIM(SUBSTRING({$t}, 3))"
		. " ELSE {$t} END)";
}

/**
 * Title needle and trailing year, so "Jennifer 1978" ranks the 1978 film first.
 *
 * @param string $query
 * @return array{0:string,1:string}
 */
function abh_search_title_needle( $query ) {
	$query = abh_search_norm_title( $query );
	if ( $query === '' ) {
		return array( '', '' );
	}
	if ( preg_match( '/^(.*?)(?:[\s,]+[\(\[]?(18[8-9]\d|19\d\d|20\d\d)[\)\]]?)$/u', $query, $m ) ) {
		$title = trim( (string) $m[1], " \t\"'" );
		if ( $title !== '' ) {
			return array( $title, $m[2] );
		}
	}
	return array( $query, '' );
}

/**
 * How close a film's name is to the query: 0 exact, 1 prefix, 2 word in title, 3 other.
 *
 * Catalog used to list credit hits (every Jennifer in the cast) ahead of a film
 * actually named Jennifer, because local rows were unranked and filled the
 * first eight slots before TMDB.
 *
 * @param string $title
 * @param string $query
 * @return int
 */
function abh_search_title_rank( $title, $query ) {
	$title = abh_search_norm_title( $title );
	list( $needle ) = abh_search_title_needle( $query );
	if ( $title === '' || $needle === '' ) {
		return 3;
	}
	if ( $title === $needle ) {
		return 0;
	}
	$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $needle ) : strlen( $needle );
	$tlen = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
	$head = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, $len ) : substr( $title, 0, $len );
	if ( $head === $needle ) {
		if ( $tlen === $len ) {
			return 0;
		}
		$next = function_exists( 'mb_substr' ) ? mb_substr( $title, $len, 1 ) : substr( $title, $len, 1 );
		if ( $next !== '' && ! preg_match( '/[a-z0-9]/i', $next ) ) {
			return 1;
		}
	}
	$rx = '/(?:^|[^\p{L}\p{N}])' . preg_quote( $needle, '/' ) . '(?:[^\p{L}\p{N}]|$)/u';
	if ( preg_match( $rx, $title ) ) {
		return 2;
	}
	return 3;
}

/**
 * SQL CASE matching abh_search_title_rank(), for ORDER BY on local id lists.
 *
 * $title_expr is a trusted identifier such as p.post_title.
 *
 * @param string $title_expr
 * @param string $q
 * @return string
 */
function abh_search_title_rank_sql( $title_expr, $q ) {
	global $wpdb;
	list( $needle ) = abh_search_title_needle( $q );
	if ( $needle === '' ) {
		return '3';
	}
	$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $needle ) : strlen( $needle );
	$exact = $wpdb->prepare( 'LOWER(TRIM(' . $title_expr . ')) = %s', $needle );
	$like  = $wpdb->prepare( 'LOWER(' . $title_expr . ') LIKE %s', $wpdb->esc_like( $needle ) . '%' );
	$next  = 'CHAR_LENGTH(LOWER(TRIM(' . $title_expr . '))) = ' . (int) $len
		. ' OR LOWER(SUBSTRING(TRIM(' . $title_expr . '), ' . ( (int) $len + 1 ) . ', 1)) NOT REGEXP '
		. $wpdb->prepare( '%s', '[a-z0-9]' );
	$word  = abh_search_word_sql( $title_expr, $needle );
	return "CASE WHEN {$exact} THEN 0 WHEN ({$like} AND ({$next})) THEN 1 WHEN {$word} THEN 2 ELSE 3 END";
}

/**
 * Stable sort: exact title, then prefix, then word-in-title, then credits.
 * A trailing year in the query wins among otherwise equal rows.
 *
 * @param array<int,array<string,mixed>> $rows
 * @param string                         $query
 * @return array<int,array<string,mixed>>
 */
function abh_search_sort_movie_rows( $rows, $query ) {
	list( , $year ) = abh_search_title_needle( $query );
	$scored         = array();
	$i              = 0;
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$title     = isset( $row['title'] ) ? (string) $row['title'] : '';
		$row_year  = isset( $row['year'] ) ? preg_replace( '/[^0-9]/', '', (string) $row['year'] ) : '';
		$scored[]  = array(
			'rank'     => abh_search_title_rank( $title, $query ),
			'year_hit' => ( $year !== '' && $row_year === $year ) ? 0 : 1,
			'i'        => $i++,
			'row'      => $row,
		);
	}
	usort(
		$scored,
		static function ( $a, $b ) {
			if ( $a['rank'] !== $b['rank'] ) {
				return $a['rank'] - $b['rank'];
			}
			if ( $a['year_hit'] !== $b['year_hit'] ) {
				return $a['year_hit'] - $b['year_hit'];
			}
			return $a['i'] - $b['i'];
		}
	);
	$out = array();
	foreach ( $scored as $item ) {
		$out[] = $item['row'];
	}
	return $out;
}

/**
 * The movies a query reaches, as SQL ready to sit inside IN ( ... ).
 *
 * Every word of the query has to be found — on the film, or on one of the
 * editions filed under it — so "VHS Japan" is a VHS from Japan, "kubrick
 * criterion" is a Kubrick with a Criterion pressing, and a lone word still
 * behaves exactly as it did. The words are counted over one hit list rather
 * than intersected query by query: the meta table is read once per word
 * instead of once per word per movie.
 *
 * The words are not tied to one pressing: "VHS Japan" also answers a film
 * whose tape came from the US and whose Japanese edition is a DVD. Tying them
 * together would mean a haystack per edition on every keystroke, and a
 * collector asking for a format and a country is asking about the film.
 */
function abh_search_movie_ids_sql( $q ) {
	$terms = abh_search_terms( $q );
	if ( ! $terms ) {
		return 'SELECT 0 AS ID';
	}
	$hits = array();
	foreach ( $terms as $i => $term ) {
		$hits[] = abh_search_term_hits_sql( $term, $i );
	}
	global $wpdb;
	$rank = abh_search_title_rank_sql( 'p.post_title', $q );
	return 'SELECT ranked.ID FROM ( SELECT p.ID AS ID, MIN(' . $rank . ') AS title_rank, MIN(p.post_title) AS title FROM ( '
		. implode( ' UNION ALL ', $hits ) . ' ) hit'
		. " INNER JOIN {$wpdb->posts} p ON p.ID = hit.movie_id"
		. ' GROUP BY p.ID HAVING COUNT(DISTINCT hit.term_no) = ' . count( $terms )
		. ' ) ranked ORDER BY ranked.title_rank ASC, ranked.title ASC';
}

/**
 * One word's matches in a member's library.
 *
 * Film fields still count, but only for a movie the member owns. Disc fields
 * count only on a pressing they have claimed, so a Criterion UPC on someone
 * else's edition does not surface a film they hold on DVD.
 *
 * @param string $term
 * @param int    $term_no
 * @param int    $user_id
 * @return string
 */
function abh_search_collection_term_hits_sql( $term, $term_no, $user_id ) {
	global $wpdb;
	$user_id     = (int) $user_id;
	$table       = function_exists( 'abh_collection_table' ) ? abh_collection_table() : $wpdb->prefix . 'abh_collection';
	$title       = abh_search_word_sql( 'p.post_title', $term );
	$content     = abh_search_word_sql( 'p.post_content', $term );
	$meta        = abh_search_film_meta_sql( $term );
	$tag_name    = abh_search_word_sql( 't.name', $term );
	$disc_title  = abh_search_word_sql( 'd.post_title', $term );
	$disc_meta   = abh_search_word_sql( 'dm.meta_value', $term );
	$movie_keys  = abh_search_sql_list( abh_search_movie_meta_keys() );
	$disc_keys   = abh_search_sql_list( abh_search_disc_meta_keys() );
	$formats     = '';
	$format_keys = abh_search_disc_format_keys( $term );
	if ( $format_keys ) {
		$formats = " OR ( dm.meta_key = 'abh_disc_format' AND dm.meta_value IN (" . abh_search_sql_list( $format_keys ) . ') )';
	}
	$vibe    = '';
	$vibe_kw = abh_search_vibe_keywords_for_term( $term );
	if ( $vibe_kw ) {
		$parts = array();
		foreach ( $vibe_kw as $keyword ) {
			$parts[] = abh_search_word_sql( 'fm.meta_value', $keyword );
		}
		$vibe = ' OR ( fm.meta_key = \'cf_keywords\' AND ( ' . implode( ' OR ', $parts ) . ' ) )';
	}
	$term_no     = (int) $term_no;
	$has_writeup = abh_search_has_writeup_sql( 'p.ID' );
	$movie_sql   = "SELECT DISTINCT p.ID AS movie_id, {$term_no} AS term_no FROM {$wpdb->posts} p
		INNER JOIN {$table} c ON c.movie_id = p.ID AND c.user_id = {$user_id}
		LEFT JOIN {$wpdb->postmeta} fm ON fm.post_id = p.ID AND fm.meta_key IN ({$movie_keys})
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND ( {$title} OR ( NOT ( {$has_writeup} ) AND {$content} ) OR {$meta}{$vibe} )";
	$tag_sql   = "SELECT DISTINCT p.ID AS movie_id, {$term_no} AS term_no FROM {$wpdb->posts} p
		INNER JOIN {$table} c ON c.movie_id = p.ID AND c.user_id = {$user_id}
		INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy IN ('movie_category','post_tag')
		INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND {$tag_name}";
	$disc_sql  = "SELECT DISTINCT d.post_parent AS movie_id, {$term_no} AS term_no FROM {$wpdb->posts} d
		INNER JOIN {$table} c ON c.disc_id = d.ID AND c.user_id = {$user_id}
		LEFT JOIN {$wpdb->postmeta} dm ON dm.post_id = d.ID AND dm.meta_key IN ({$disc_keys})
		WHERE d.post_type = 'abh_disc' AND d.post_status = 'publish' AND d.post_parent > 0
			AND ( {$disc_title} OR {$disc_meta}{$formats} )";
	return "{$movie_sql} UNION ALL {$tag_sql} UNION ALL {$disc_sql}";
}

/**
 * Movies in a member's library that match every word of the query.
 *
 * @param string $q
 * @param int    $user_id
 * @return string
 */
function abh_search_collection_movie_ids_sql( $q, $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return 'SELECT 0 AS ID';
	}
	$terms = abh_search_terms( $q );
	if ( ! $terms ) {
		return 'SELECT 0 AS ID';
	}
	$hits = array();
	foreach ( $terms as $i => $term ) {
		$hits[] = abh_search_collection_term_hits_sql( $term, $i, $user_id );
	}
	global $wpdb;
	$rank = abh_search_title_rank_sql( 'p.post_title', $q );
	return 'SELECT ranked.ID FROM ( SELECT p.ID AS ID, MIN(' . $rank . ') AS title_rank, MIN(p.post_title) AS title FROM ( '
		. implode( ' UNION ALL ', $hits ) . ' ) hit'
		. " INNER JOIN {$wpdb->posts} p ON p.ID = hit.movie_id"
		. ' GROUP BY p.ID HAVING COUNT(DISTINCT hit.term_no) = ' . count( $terms )
		. ' ) ranked ORDER BY ranked.title_rank ASC, ranked.title ASC';
}
