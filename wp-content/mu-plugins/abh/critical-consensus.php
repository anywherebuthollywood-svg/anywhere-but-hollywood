<?php
/**
 * A line or two of critical consensus on the movie page.
 *
 * Wikipedia Reception sections are reduced to a short sample of quoted critic
 * lines. Unquoted encyclopedic lead-ins stay off the page, as do aggregator
 * scores and star ratings.
 *
 * Stored on the film so a later view does not ask again. Empty answers retry
 * after the same window production notes use, in case the article grew one.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'ABH_CRITICAL_CONSENSUS_VERSION' ) ) {
	define( 'ABH_CRITICAL_CONSENSUS_VERSION', '4' );
}

function abh_critical_consensus_retry_days() {
	$days = (int) apply_filters( 'abh_critical_consensus_retry_days', 30 );
	return $days > 0 ? $days : 30;
}

function abh_critical_consensus_limit() {
	$limit = (int) apply_filters( 'abh_critical_consensus_limit', 360 );
	return $limit > 80 ? $limit : 360;
}

function abh_critical_consensus_sections() {
	return array(
		'reception',
		'critical reception',
		'critical response',
		'critical reviews',
		'reviews',
	);
}

/**
 * Reception prose from a Wikipedia explaintext extract.
 *
 * @param string $text
 * @return string
 */
function abh_critical_consensus_section( $text ) {
	$text  = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
	$wanted = abh_critical_consensus_sections();
	$keep   = false;
	$depth  = 0;
	$lines  = array();
	foreach ( explode( "\n", $text ) as $line ) {
		$heading = function_exists( 'abh_production_notes_heading_parts' )
			? abh_production_notes_heading_parts( $line )
			: array( 0, '' );
		if ( $heading[0] > 0 ) {
			if ( $keep && $heading[0] <= $depth ) {
				$keep = false;
			}
			if ( in_array( $heading[1], $wanted, true ) ) {
				$keep  = true;
				$depth = $heading[0];
			}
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
	$clean = function_exists( 'abh_production_notes_clean' )
		? abh_production_notes_clean( implode( ' ', $lines ) )
		: trim( preg_replace( '/\s+/u', ' ', implode( ' ', $lines ) ) );
	return trim( preg_replace( '/\[\d+\]/', '', $clean ) );
}

/**
 * Whether a sentence is aggregator scores rather than a verdict.
 *
 * @param string $sentence
 * @return bool
 */
function abh_critical_consensus_is_score( $sentence ) {
	$sentence = (string) $sentence;
	if ( preg_match( '/\b(Rotten Tomatoes|Metacritic|CinemaScore|IMDb)\b/iu', $sentence ) ) {
		return true;
	}
	if ( preg_match( '/\b\d{1,3}\s*%\b/', $sentence ) ) {
		return true;
	}
	if ( preg_match( '/\b(\d+(?:\.\d+)?\s*\/\s*\d+|weighted average|approval rating|metascore|certified fresh)\b/iu', $sentence ) ) {
		return true;
	}
	if ( preg_match( '/\b(\d+(?:\.\d+)?|one|two|three|four|five)\s+stars?\b/iu', $sentence ) ) {
		return true;
	}
	return (bool) preg_match(
		'/\b(box office|grossed|opening weekend|word-of-mouth|little advertising)\b/iu',
		$sentence
	);
}

/**
 * Whether a sentence names a review without stating a verdict.
 *
 * @param string $sentence
 * @return bool
 */
function abh_critical_consensus_is_boilerplate( $sentence ) {
	$sentence = (string) $sentence;
	if ( preg_match( '/\b(from contemporary reviews|was reviewed by|reviewed the film on|a critic credited as)\b/iu', $sentence ) ) {
		return true;
	}
	if ( preg_match( '/\bwrote (both )?(favorable|negative|mixed|positive) reviews?\b/iu', $sentence ) && ! preg_match( '/[“"«]/u', $sentence ) ) {
		return true;
	}
	return false;
}

/**
 * Whether a span is usable as the on-page line.
 *
 * @param string $text
 * @return bool
 */
function abh_critical_consensus_is_skip( $text ) {
	return abh_critical_consensus_is_score( $text ) || abh_critical_consensus_is_boilerplate( $text );
}

/**
 * Quoted critic lines from a Reception section, in article order.
 *
 * @param string $section
 * @return string[]
 */
function abh_critical_consensus_quotes( $section ) {
	if ( ! preg_match_all( '/[“"«]([^”"»]+)[”"»]/u', (string) $section, $found ) ) {
		return array();
	}
	$quotes = array();
	foreach ( $found[1] as $quote ) {
		$quote = trim( (string) $quote );
		if ( strlen( $quote ) < 40 || abh_critical_consensus_is_skip( $quote ) ) {
			continue;
		}
		$quotes[] = abh_critical_consensus_finish( $quote );
	}
	return $quotes;
}

/**
 * A short sample of quoted critic lines from a Wikipedia extract.
 *
 * @param string $text Article extract.
 * @return string Newline-separated quotes, empty when there are none.
 */
function abh_critical_consensus_from_article( $text ) {
	$quotes = abh_critical_consensus_quotes( abh_critical_consensus_section( $text ) );
	if ( ! $quotes ) {
		return '';
	}
	$limit  = abh_critical_consensus_limit();
	$sample = array();
	$chars  = 0;
	foreach ( $quotes as $quote ) {
		$need = strlen( $quote );
		if ( $sample && ( $chars + $need ) > $limit ) {
			break;
		}
		$sample[] = $quote;
		$chars   += $need;
		if ( count( $sample ) >= 2 ) {
			break;
		}
	}
	return implode( "\n", $sample );
}

/**
 * @param string $text
 * @return string
 */
function abh_critical_consensus_finish( $text ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return '';
	}
	if ( function_exists( 'abh_production_notes_cap' ) ) {
		$text = abh_production_notes_cap( $text, abh_critical_consensus_limit() );
	}
	if ( $text !== '' && ! preg_match( '/[.!?]["”]?$/u', $text ) ) {
		$text .= '.';
	}
	return $text;
}

/**
 * Wikipedia wording wrapped for the movie page: outer doubles, inner singles.
 *
 * @param string $text
 * @return string
 */
function abh_critical_consensus_display( $text ) {
	$parts = preg_split( "/\n+/", trim( (string) $text ) );
	$out   = array();
	foreach ( (array) $parts as $part ) {
		$one = abh_critical_consensus_display_one( $part );
		if ( $one !== '' ) {
			$out[] = $one;
		}
	}
	return implode( ' ', $out );
}

/**
 * @param string $text
 * @return string
 */
function abh_critical_consensus_display_one( $text ) {
	$text = trim( (string) $text );
	if ( preg_match( '/^[“"«](.+)[”"»]$/us', $text, $wrapped ) ) {
		$text = $wrapped[1];
	}
	$text = strtr(
		$text,
		array(
			'"' => "'",
			'“' => '‘',
			'”' => '’',
			'«' => '‘',
			'»' => '’',
		)
	);
	if ( $text === '' ) {
		return '';
	}
	return "\u{201C}" . $text . "\u{201D}";
}

/**
 * @param int $movie_id
 * @return array Keys text, source, found.
 */
function abh_critical_consensus_read( $movie_id ) {
	$movie_id = (int) $movie_id;
	$result   = array(
		'text'   => '',
		'source' => '',
		'found'  => false,
	);
	if ( $movie_id < 1 || ! function_exists( 'abh_production_notes_imdb' ) ) {
		return $result;
	}
	$imdb = abh_production_notes_imdb( $movie_id );
	update_post_meta( $movie_id, 'cf_critical_consensus_at', (string) time() );
	update_post_meta( $movie_id, 'cf_critical_consensus_imdb', $imdb );
	update_post_meta( $movie_id, 'cf_critical_consensus_v', ABH_CRITICAL_CONSENSUS_VERSION );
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
	$text = abh_critical_consensus_from_article( $article['text'] );
	if ( $text === '' ) {
		return $result;
	}
	$source = 'https://en.wikipedia.org/wiki/' . rawurlencode( str_replace( ' ', '_', $article['title'] ) );
	update_post_meta( $movie_id, 'cf_critical_consensus', $text );
	update_post_meta( $movie_id, 'cf_critical_consensus_source', $source );
	$result['text']   = $text;
	$result['source'] = $source;
	$result['found']  = true;
	return $result;
}

/**
 * @param int  $movie_id
 * @param bool $refresh
 * @return string
 */
function abh_critical_consensus( $movie_id, $refresh = false ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return '';
	}
	$text  = trim( (string) get_post_meta( $movie_id, 'cf_critical_consensus', true ) );
	$at    = (int) get_post_meta( $movie_id, 'cf_critical_consensus_at', true );
	$read  = (string) get_post_meta( $movie_id, 'cf_critical_consensus_imdb', true );
	$imdb  = function_exists( 'abh_production_notes_imdb' ) ? abh_production_notes_imdb( $movie_id ) : '';
	$ver   = (string) get_post_meta( $movie_id, 'cf_critical_consensus_v', true );
	$retry = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
	if ( ! $refresh && $read === $imdb && $at > 0 && $ver === ABH_CRITICAL_CONSENSUS_VERSION ) {
		if ( $text !== '' || ( time() - $at ) < abh_critical_consensus_retry_days() * $retry ) {
			return $text;
		}
	}
	$got = abh_critical_consensus_read( $movie_id );
	return $got['text'] !== '' ? $got['text'] : $text;
}

/**
 * Stored critic quotes trimmed for a tile hover. Does not look Wikipedia up.
 *
 * @param int $movie_id
 * @return string
 */
function abh_critical_consensus_preview_text( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return '';
	}
	$text = trim( (string) get_post_meta( $movie_id, 'cf_critical_consensus', true ) );
	if ( $text === '' ) {
		return '';
	}
	$shown = abh_critical_consensus_display( $text );
	if ( $shown === '' ) {
		return '';
	}
	return wp_trim_words( $shown, 40, '...' );
}

/**
 * @param int $movie_id
 * @return string
 */
function abh_critical_consensus_markup( $movie_id ) {
	$movie_id = (int) $movie_id;
	$text     = abh_critical_consensus( $movie_id );
	if ( $text === '' ) {
		return '';
	}
	$source = (string) get_post_meta( $movie_id, 'cf_critical_consensus_source', true );
	$html   = '<p class="movie-page-consensus">';
	$html  .= esc_html( abh_critical_consensus_display( $text ) );
	if ( $source !== '' ) {
		$html .= ' <a class="movie-page-consensus-src" href="' . esc_url( $source ) . '" rel="noopener noreferrer">Wikipedia</a>';
	}
	$html .= '</p>';
	return $html;
}
