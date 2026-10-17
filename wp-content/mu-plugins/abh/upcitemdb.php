<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

/**
 * The key from the first UPCitemdb row on Settings → Writeup drafts. A blank
 * key still answers '', which is the trial endpoint rather than a failure.
 */
function abh_upcitemdb_api_key() {
	$key = function_exists( "abh_physical_catalog_field" ) ? abh_physical_catalog_field( "upcitemdb", "key" ) : "";
	$key = is_string( $key ) ? trim( $key ) : "";
	return strlen( $key ) >= 8 ? $key : "";
}

/**
 * UPCitemdb asks for UPC codes, so it sits behind the catalogs that search by
 * title. Three paths reach it: Search Physical Media on demand, drafting a
 * writeup for a film that has no editions yet, and any later cron. Page
 * creation is deliberately not one of them: it runs UPCMDB alone, so nobody
 * waiting on a catalog page pays for the trial endpoint's rate-limit refusals,
 * which used to add about a second to every new movie page for a row UPCMDB
 * already had.
 *
 * There is no switch to consult, so this answers true whenever the plugin is
 * loaded. Callers keep their function_exists() guards, and the automatic paths
 * keep their own abh_upcitemdb_should_append() check.
 *
 * @return bool
 */
function abh_upcitemdb_ready() {
	return true;
}

/**
 * UPCitemdb answers 429 TOO_FAST when queries land too close together, which it
 * does constantly on the trial endpoint (no key configured). Waiting it out
 * inside the request used to cost sleep( 3 ) and still fail, so a refusal now
 * just counts a strike: after two the rest of this request stops asking.
 *
 * @param int $add Strikes to add.
 * @return int
 */
function abh_upcitemdb_throttle_count( $add = 0 ) {
	static $count = 0;
	$count      += (int) $add;
	return $count;
}

function abh_upcitemdb_throttled() {
	return abh_upcitemdb_throttle_count() >= 2;
}

function abh_upcitemdb_note_throttle() {
	return abh_upcitemdb_throttle_count( 1 );
}

/**
 * True once the endpoint has refused anything in this request, which is the
 * point where asking again just earns another TOO_FAST.
 *
 * @return bool
 */
function abh_upcitemdb_refused() {
	return abh_upcitemdb_throttle_count() > 0;
}

function abh_upcitemdb_base() {
	return abh_upcitemdb_api_key() !== ""
		? "https://api.upcitemdb.com/prod/v1/"
		: "https://api.upcitemdb.com/prod/trial/";
}

function abh_upcitemdb_request( $path, $query = array() ) {
	$url = abh_upcitemdb_base() . ltrim( (string) $path, "/" );
	if ( $query ) {
		$url = add_query_arg( $query, $url );
	}
	$headers = array(
		"Accept"          => "application/json",
		"Accept-Encoding" => "gzip,deflate",
	);
	$key = abh_upcitemdb_api_key();
	if ( $key !== "" ) {
		$headers["user_key"] = $key;
		$headers["key_type"] = "3scale";
	}
	$response = wp_remote_get(
		$url,
		array(
			// Non-essential fallback for UPCMDB, so it must not hold the page
			// request for the full 20s default when the trial endpoint stalls.
			"timeout" => 8,
			"headers" => $headers,
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( "abh_upcitemdb_http", "UPCitemdb could not be reached. " . $response->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code === 404 ) {
		return array();
	}
	if ( $code === 401 || $code === 403 ) {
		return new WP_Error( "abh_upcitemdb_auth", "UPCitemdb did not accept the API key." );
	}
	if ( $code === 429 ) {
		$err = is_array( $data ) && ! empty( $data["code"] ) ? (string) $data["code"] : "";
		if ( $err === "TOO_FAST" ) {
			return new WP_Error( "abh_upcitemdb_fast", "UPCitemdb asked for a short pause." );
		}
		return new WP_Error( "abh_upcitemdb_quota", "UPCitemdb daily request limit reached." );
	}
	if ( $code < 200 || $code >= 300 ) {
		$msg = "UPCitemdb request failed.";
		if ( is_array( $data ) && ! empty( $data["message"] ) ) {
			$msg = (string) $data["message"];
		}
		return new WP_Error( "abh_upcitemdb_http", $msg );
	}
	return is_array( $data ) ? $data : array();
}

function abh_upcitemdb_items( $data ) {
	if ( ! is_array( $data ) ) {
		return array();
	}
	$items = isset( $data["items"] ) && is_array( $data["items"] ) ? $data["items"] : array();
	$out   = array();
	foreach ( $items as $row ) {
		if ( is_array( $row ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

function abh_upcitemdb_cache_key( $query ) {
	return "abh_upcitemdb_" . md5( strtolower( trim( (string) $query ) ) );
}

function abh_upcitemdb_upc_codes( $text ) {
	$codes = array();
	if ( preg_match_all( "/\b(\d{8}|\d{12,14})\b/", (string) $text, $match ) ) {
		foreach ( $match[1] as $digits ) {
			if ( strlen( $digits ) === 13 && substr( $digits, 0, 1 ) === "0" ) {
				$digits = substr( $digits, 1 );
			}
			$codes[ $digits ] = $digits;
		}
	}
	return array_values( $codes );
}

function abh_upcitemdb_lookup_items( $codes ) {
	$codes = array_values( array_unique( array_filter( (array) $codes ) ) );
	if ( ! $codes ) {
		return array();
	}
	$codes     = array_slice( $codes, 0, 6 );
	$cache_key = abh_upcitemdb_cache_key( "lookup:" . implode( ",", $codes ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( abh_upcitemdb_throttled() ) {
		return new WP_Error( "abh_upcitemdb_fast", "UPCitemdb asked for a short pause." );
	}
	$data = abh_upcitemdb_request(
		"lookup",
		array(
			"upc" => implode( ",", $codes ),
		)
	);
	if ( is_wp_error( $data ) && $data->get_error_code() === "abh_upcitemdb_fast" ) {
		abh_upcitemdb_note_throttle();
	}
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$items = abh_upcitemdb_items( $data );
	set_transient( $cache_key, $items, $items ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $items;
}

function abh_upcitemdb_search_items( $query ) {
	$query = trim( preg_replace( "/\s+/", " ", (string) $query ) );
	if ( $query === "" ) {
		return array();
	}
	$cache_key = abh_upcitemdb_cache_key( $query );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( abh_upcitemdb_throttled() ) {
		return new WP_Error( "abh_upcitemdb_fast", "UPCitemdb asked for a short pause." );
	}
	$data = abh_upcitemdb_request(
		"search",
		array(
			"s"          => $query,
			"match_mode" => 0,
		)
	);
	if ( is_wp_error( $data ) && $data->get_error_code() === "abh_upcitemdb_fast" ) {
		abh_upcitemdb_note_throttle();
	}
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$items = abh_upcitemdb_items( $data );
	set_transient( $cache_key, $items, $items ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $items;
}

function abh_upcitemdb_title_tokens( $title ) {
	$title = strtolower( (string) $title );
	$title = preg_replace( "/[^a-z0-9]+/", " ", $title );
	$stop  = array( "the", "a", "an", "of", "and", "or", "to", "in", "on", "for" );
	$out   = array();
	foreach ( preg_split( "/\s+/", trim( $title ) ) as $word ) {
		if ( strlen( $word ) < 2 || in_array( $word, $stop, true ) ) {
			continue;
		}
		$out[] = $word;
	}
	return array_values( array_unique( $out ) );
}

function abh_upcitemdb_is_short_title( $title ) {
	return count( abh_upcitemdb_title_tokens( $title ) ) < 2;
}

function abh_upcitemdb_film_year( $facts ) {
	$year = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (int) $facts["year"] : 0;
	return $year >= 1920 && $year <= 2039 ? $year : 0;
}

function abh_upcitemdb_nearby_years( $facts ) {
	$year = abh_upcitemdb_film_year( $facts );
	if ( ! $year ) {
		return array();
	}
	$out = array();
	foreach ( array( $year, $year + 1, $year - 1 ) as $n ) {
		if ( $n >= 1920 && $n <= 2039 ) {
			$out[] = (string) $n;
		}
	}
	return $out;
}

function abh_upcitemdb_item_blob( $item ) {
	if ( ! is_array( $item ) ) {
		return "";
	}
	$parts = array(
		isset( $item["title"] ) ? (string) $item["title"] : "",
		isset( $item["description"] ) ? (string) $item["description"] : "",
		isset( $item["brand"] ) ? (string) $item["brand"] : "",
		isset( $item["category"] ) ? (string) $item["category"] : "",
	);
	if ( ! empty( $item["offers"] ) && is_array( $item["offers"] ) ) {
		foreach ( $item["offers"] as $offer ) {
			if ( is_array( $offer ) && ! empty( $offer["title"] ) ) {
				$parts[] = (string) $offer["title"];
			}
		}
	}
	return trim( implode( " ", $parts ) );
}

function abh_upcitemdb_item_heading( $item ) {
	if ( ! is_array( $item ) ) {
		return "";
	}
	$parts = array(
		isset( $item["title"] ) ? (string) $item["title"] : "",
		isset( $item["description"] ) ? (string) $item["description"] : "",
	);
	if ( ! empty( $item["offers"] ) && is_array( $item["offers"] ) ) {
		foreach ( $item["offers"] as $offer ) {
			if ( is_array( $offer ) && ! empty( $offer["title"] ) ) {
				$parts[] = (string) $offer["title"];
			}
		}
	}
	return trim( implode( " ", $parts ) );
}

function abh_upcitemdb_title_pattern( $title ) {
	$tokens = abh_upcitemdb_title_tokens( $title );
	if ( ! $tokens ) {
		return "";
	}
	$bits = array();
	foreach ( $tokens as $word ) {
		$bits[] = preg_quote( $word, "/" );
	}
	return "/\b" . implode( "(?:\s+(?:and|&|the|a|an|of|to|in)\s+|\s+|[\s\/:,-]+)", $bits ) . "\b/i";
}

function abh_upcitemdb_item_matches( $item, $facts ) {
	$heading = abh_upcitemdb_item_heading( $item );
	$blob    = abh_upcitemdb_item_blob( $item );
	if ( $heading === "" && $blob === "" ) {
		return false;
	}
	$titles = array();
	if ( ! empty( $facts["title"] ) ) {
		$titles[] = (string) $facts["title"];
	}
	if ( ! empty( $facts["original_title"] ) ) {
		$titles[] = (string) $facts["original_title"];
	}
	$ok = false;
	foreach ( $titles as $title ) {
		$pattern = abh_upcitemdb_title_pattern( $title );
		if ( $pattern === "" ) {
			continue;
		}
		if ( preg_match( $pattern, $heading ) || preg_match( $pattern, $blob ) ) {
			$ok = true;
			break;
		}
	}
	if ( ! $ok ) {
		return false;
	}
	if ( abh_upcitemdb_is_non_disc( $blob ) ) {
		return false;
	}
	return abh_upcitemdb_same_film( $item, $facts, $blob );
}

function abh_upcitemdb_studio_family( $text ) {
	$text = strtolower( (string) $text );
	$families = array(
		"disney"    => array( "disney", "buena vista", "touchstone", "silver screen partners", "pixar", "lucasfilm", "marvel studios" ),
		"universal" => array( "universal studios", "universal pictures", "universal city", "nbcuniversal", "focus features" ),
		"warner"    => array( "warner", "new line", "hbo max", "dc studios" ),
		"sony"      => array( "sony", "columbia", "tri-star", "tristar", "screen gems" ),
		"paramount" => array( "paramount" ),
		"fox"       => array( "20th century", "twentieth century", "fox searchlight", "searchlight" ),
		"mgm"       => array( "mgm", "metro-goldwyn" ),
		"lionsgate" => array( "lionsgate", "lions gate" ),
	);
	foreach ( $families as $name => $needles ) {
		foreach ( $needles as $needle ) {
			if ( strpos( $text, $needle ) !== false ) {
				return $name;
			}
		}
	}
	return "";
}

function abh_upcitemdb_people_tokens( $facts ) {
	$out = array();
	foreach ( array( "director" => 4, "cast" => 4 ) as $key => $limit ) {
		$raw = isset( $facts[ $key ] ) ? (string) $facts[ $key ] : "";
		$n   = 0;
		foreach ( preg_split( "/\s*,\s*/", $raw ) as $person ) {
			if ( $n >= $limit ) {
				break;
			}
			$person = trim( preg_replace( "/\([^)]*\)/", "", $person ) );
			$parts  = preg_split( "/\s+/", $person );
			$tail   = $parts ? $parts[ count( $parts ) - 1 ] : "";
			$last   = preg_replace( "/[^a-z]/", "", strtolower( $tail ) );
			if ( strlen( $last ) < 4 ) {
				continue;
			}
			$out[] = $last;
			$n++;
		}
	}
	return array_values( array_unique( $out ) );
}

function abh_upcitemdb_has_person_match( $facts, $blob ) {
	$blob = strtolower( (string) $blob );
	foreach ( abh_upcitemdb_people_tokens( $facts ) as $name ) {
		if ( strpos( $blob, $name ) !== false ) {
			return true;
		}
	}
	return false;
}

function abh_upcitemdb_studio_match( $item, $facts, $blob ) {
	$brand    = isset( $item["brand"] ) ? (string) $item["brand"] : "";
	$studios  = isset( $facts["studios"] ) ? (string) $facts["studios"] : "";
	$item_fam = abh_upcitemdb_studio_family( $brand . " " . $blob );
	$film_fam = abh_upcitemdb_studio_family( $studios );
	if ( $item_fam === "" || $film_fam === "" ) {
		return "";
	}
	return $item_fam === $film_fam ? "same" : "conflict";
}

function abh_upcitemdb_same_film( $item, $facts, $blob ) {
	$blob  = strtolower( (string) $blob );
	$film  = abh_upcitemdb_film_year( $facts );
	$years = array();
	if ( preg_match_all( "/\b(19[2-9]\d|20[0-3]\d)\b/", $blob, $match ) ) {
		foreach ( $match[1] as $year ) {
			$years[] = (int) $year;
		}
	}
	$title  = isset( $facts["title"] ) ? (string) $facts["title"] : "";
	$short  = abh_upcitemdb_is_short_title( $title );
	$person = abh_upcitemdb_has_person_match( $facts, $blob );
	$studio = abh_upcitemdb_studio_match( $item, $facts, $blob );
	if ( $film && $years ) {
		$has_film = in_array( $film, $years, true );
		$near     = false;
		$too_old  = false;
		foreach ( $years as $year ) {
			if ( $year >= $film - 1 && $year <= $film + 1 ) {
				$near = true;
			}
			if ( $year < $film - 1 ) {
				$too_old = true;
			}
		}
		if ( $too_old && ! $has_film ) {
			return false;
		}
		if ( $has_film ) {
			return true;
		}
		if ( $near && ( $person || $studio === "same" ) ) {
			return true;
		}
		if ( $near && $studio === "conflict" ) {
			return false;
		}
	}
	$genres = isset( $facts["genres"] ) ? strtolower( (string) $facts["genres"] ) : "";
	if ( strpos( $genres, "animation" ) === false && preg_match( "/\b(animated|animation|cartoon)\b/", $blob ) ) {
		return false;
	}
	if ( $person ) {
		return true;
	}
	if ( $studio === "conflict" ) {
		return false;
	}
	if ( $studio === "same" ) {
		return true;
	}
	if ( ! $short && count( abh_upcitemdb_title_tokens( $title ) ) >= 2 ) {
		return true;
	}
	return false;
}

function abh_upcitemdb_is_non_disc( $text ) {
	$text = strtolower( (string) $text );
	if ( preg_match( "/\b(dvd|blu[\s-]?ray|4k|uhd|vhs|betamax|laser\s*disc|laserdisc|digital\s+video\s+disc)\b/", $text ) ) {
		return false;
	}
	return (bool) preg_match( "/\b(cd|compact disc|poster|8x10|photo|trading cards?|pillow|soundtrack|non-sport card)\b/", $text );
}

function abh_upcitemdb_map_format( $item, $blob ) {
	$map     = function_exists( "abh_upcmdb_map_format" ) ? "abh_upcmdb_map_format" : "";
	$heading = abh_upcitemdb_item_heading( $item );
	$format  = $map !== "" ? $map( $heading ) : "";
	if ( $format !== "" ) {
		return $format;
	}
	$raw = strtolower( (string) $heading . " " . $blob );
	if ( preg_match( "/digital\s+video\s+disc|\bdvdd?\b|\bdvd-?r\b|\bhome\s+video\b|\bdouble\s+feature\b/", $raw ) ) {
		return "dvd";
	}
	$cat = isset( $item["category"] ) ? strtolower( (string) $item["category"] ) : "";
	if ( preg_match( "/\bdvd\b/", $cat ) ) {
		return "dvd";
	}
	if ( $map !== "" ) {
		$format = $map( $blob );
		if ( $format !== "" ) {
			return $format;
		}
	}
	$brand = isset( $item["brand"] ) ? strtolower( (string) $item["brand"] ) : "";
	if ( preg_match( "/home\s+entertainment|home\s+video/", $brand ) || strpos( $cat, "dvds" ) !== false ) {
		return "dvd";
	}
	return "";
}

function abh_upcitemdb_country_from_text( $text ) {
	$text = (string) $text;
	if ( preg_match( "/import[^\n]{0,48}?-\s*([A-Za-z][A-Za-z .]+)/i", $text, $match ) && function_exists( "abh_disc_match_country" ) ) {
		$code = abh_disc_match_country( trim( $match[1] ) );
		if ( $code !== "" ) {
			return $code;
		}
	}
	if ( preg_match( "/\b(united states|u\.s\.a\.|\busa\b|\bus\b)\b/i", $text ) ) {
		return "US";
	}
	if ( preg_match( "/\b(united kingdom|\buk\b|britain|british)\b/i", $text ) ) {
		return "GB";
	}
	return "";
}

function abh_upcitemdb_discs_from_text( $text ) {
	$count = function_exists( "abh_disc_disc_count_text" )
		? abh_disc_disc_count_text( $text )
		: ( preg_match( "/\b(\d{1,2})\s*[\- ]?discs?\b/i", (string) $text, $match ) ? (int) $match[1] : 0 );
	if ( $count === 1 ) {
		return "Single disc";
	}
	if ( $count > 1 && $count < 12 ) {
		return $count . "-disc set";
	}
	return "";
}

function abh_upcitemdb_item_to_fields( $item, $facts, $trusted = false ) {
	if ( ! is_array( $item ) ) {
		return null;
	}
	// A lookup by barcode is the one search where the code is the query and the
	// answer at once, so the title gate that guards a title search is skipped
	// there: there is no title to match, only the barcode that was asked about.
	if ( ! $trusted && ! abh_upcitemdb_item_matches( $item, $facts ) ) {
		return null;
	}
	$blob   = abh_upcitemdb_item_blob( $item );
	$format = abh_upcitemdb_map_format( $item, $blob );
	$film_year = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (int) $facts["year"] : 0;
	if ( $format === "" && $film_year && $film_year < 1935 && preg_match( "/\bsilent\b/i", $blob ) ) {
		$format = "dvd";
	}
	if ( $format === "" ) {
		return null;
	}
	$label = isset( $item["brand"] ) ? trim( (string) $item["brand"] ) : "";
	$film  = isset( $facts["year"] ) ? (string) $facts["year"] : "";
	$year  = "";
	if ( preg_match_all( "/\b(19[5-9]\d|20[0-3]\d)\b/", $blob, $match ) ) {
		$found = array();
		foreach ( $match[1] as $candidate ) {
			if ( $candidate === $film ) {
				continue;
			}
			// The product's own words carry the film's year: a 1962 film's Blu-ray
			// is filed "King Kong vs. Godzilla 1962", and that year dates the film,
			// not the disc. No Blu-ray shipped in 1962, so a year the format could
			// not have shipped in is not the edition's and is dropped.
			if ( function_exists( "abh_edition_year_plausible" ) && ! abh_edition_year_plausible( $candidate, $format ) ) {
				continue;
			}
			$found[] = $candidate;
		}
		if ( $found ) {
			$year = (string) max( $found );
		}
	}
	$upc = "";
	foreach ( array( "upc", "ean", "gtin" ) as $key ) {
		$code = abh_upcitemdb_normalize_upc( isset( $item[ $key ] ) ? (string) $item[ $key ] : "" );
		if ( $code !== "" ) {
			$upc = $code;
			break;
		}
	}
	$region = "";
	if ( function_exists( "abh_upcmdb_region_from_record" ) ) {
		$region = abh_upcmdb_region_from_record(
			array(
				"region"   => "",
				"playback" => $blob,
			)
		);
	}
	if ( $region === "" && preg_match( "/\breg(?:ion)?\.?\s*:?\s*(free|[ABC0-8])(?![A-Za-z])/i", $blob, $match ) ) {
		$region = strcasecmp( $match[1], "free" ) === 0 ? "free" : strtoupper( $match[1] );
	}
	$fields = array(
		"format"  => $format,
		"label"   => $label,
		"year"    => $year,
		"country" => abh_upcitemdb_country_from_text( $blob ),
		"region"  => $region,
		"upc"     => $upc,
		"discs"   => abh_upcitemdb_discs_from_text( $blob ),
		"set"     => function_exists( "abh_disc_set_from_product" )
			? abh_disc_set_from_product( isset( $item["title"] ) ? (string) $item["title"] : "", $blob, $facts )
			: "",
	);
	if ( function_exists( "abh_claude_sanitize_edition_row" ) ) {
		return abh_claude_sanitize_edition_row( $fields );
	}
	return function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
}

/**
 * A barcode in the one spelling the rows use.
 *
 * Tests for a real code rather than a number: eight, twelve, thirteen, or
 * fourteen digits, with the leading zero a thirteen-digit EAN carries dropped so
 * that one pressing has one spelling here.
 *
 * @param string $value
 * @return string
 */
function abh_upcitemdb_normalize_upc( $value ) {
	$digits = preg_replace( "/\D/", "", (string) $value );
	if ( ! in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
		return "";
	}
	if ( strlen( $digits ) === 13 && substr( $digits, 0, 1 ) === "0" ) {
		$digits = substr( $digits, 1 );
	}
	return $digits;
}

/**
 * What UPCitemdb says a barcode is.
 *
 * The lookup endpoint takes the code itself, so this is the one ask that does
 * not need the film to be named, and the item that comes back is the database's
 * reading of the code rather than a title match that happened to look right.
 * An item whose own barcode is not the one asked about is dropped: the endpoint
 * answers about a press of a disc, and a neighbour's code is not an answer to
 * this question.
 *
 * @param string $upc   The barcode, with or without separators.
 * @param array  $facts Film facts, for the year and the format read.
 * @return array|WP_Error Fields for that barcode; empty when it is not on file.
 */
function abh_upcitemdb_upc_lookup_fields( $upc, $facts = array() ) {
	$code = abh_upcitemdb_normalize_upc( $upc );
	if ( $code === "" ) {
		return array();
	}
	$items = abh_upcitemdb_lookup_items( array( $code ) );
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$fields = abh_upcitemdb_item_to_fields( $item, is_array( $facts ) ? $facts : array(), true );
		if ( ! $fields || (string) $fields["upc"] !== $code ) {
			continue;
		}
		return $fields;
	}
	return array();
}

function abh_upcitemdb_search_base( $title, $facts ) {
	$title = trim( (string) $title );
	$year  = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (string) $facts["year"] : "";
	if ( $year !== "" && abh_upcitemdb_is_short_title( $title ) ) {
		return trim( $title . " " . $year );
	}
	return $title;
}

function abh_upcitemdb_title_without_article( $title ) {
	$bare = preg_replace( "/^(the|a|an)\s+/i", "", trim( (string) $title ) );
	return is_string( $bare ) ? trim( $bare ) : "";
}

function abh_upcitemdb_add_query( &$queries, $query ) {
	$query = trim( preg_replace( "/\s+/", " ", (string) $query ) );
	if ( $query === "" ) {
		return;
	}
	foreach ( $queries as $have ) {
		if ( strcasecmp( $have, $query ) === 0 ) {
			return;
		}
	}
	$queries[] = $query;
}

function abh_upcitemdb_disambiguator( $facts ) {
	$best = "";
	foreach ( abh_upcitemdb_people_tokens( $facts ) as $name ) {
		if ( strlen( $name ) > strlen( $best ) ) {
			$best = $name;
		}
	}
	return $best;
}

function abh_upcitemdb_search_queries( $title, $facts, $prompt = "" ) {
	$queries = array();
	$primary = abh_upcitemdb_search_base( $title, $facts );
	$prompt  = trim( (string) $prompt );
	if ( $prompt !== "" && ! abh_upcitemdb_upc_codes( $prompt ) ) {
		abh_upcitemdb_add_query( $queries, $primary . " " . $prompt );
	}
	if ( abh_upcitemdb_is_short_title( $title ) ) {
		abh_upcitemdb_add_query( $queries, $title . " Blu-ray" );
		$years = abh_upcitemdb_nearby_years( $facts );
		if ( isset( $years[1] ) ) {
			abh_upcitemdb_add_query( $queries, $title . " " . $years[1] );
		}
		if ( isset( $years[0] ) ) {
			abh_upcitemdb_add_query( $queries, $title . " " . $years[0] );
		}
		if ( isset( $years[2] ) ) {
			abh_upcitemdb_add_query( $queries, $title . " " . $years[2] );
		}
		$who = abh_upcitemdb_disambiguator( $facts );
		if ( $who !== "" ) {
			abh_upcitemdb_add_query( $queries, $title . " " . $who );
		}
	} else {
		abh_upcitemdb_add_query( $queries, $primary );
	}
	$bare = abh_upcitemdb_title_without_article( $title );
	if ( $bare !== "" && strcasecmp( $bare, $title ) !== 0 ) {
		abh_upcitemdb_add_query( $queries, abh_upcitemdb_search_base( $bare, $facts ) );
	}
	$original = isset( $facts["original_title"] ) ? trim( (string) $facts["original_title"] ) : "";
	if ( $original !== "" && strcasecmp( $original, $title ) !== 0 ) {
		abh_upcitemdb_add_query( $queries, abh_upcitemdb_search_base( $original, $facts ) );
	}
	return $queries;
}

function abh_upcitemdb_items_have_hd( $items, $facts ) {
	foreach ( (array) $items as $item ) {
		$fields = abh_upcitemdb_item_to_fields( $item, $facts );
		if ( $fields && in_array( $fields["format"], array( "blu-ray", "uhd" ), true ) ) {
			return true;
		}
	}
	return false;
}

function abh_upcitemdb_rows_have_hd( $rows ) {
	foreach ( (array) $rows as $row ) {
		if ( ! empty( $row["format"] ) && in_array( $row["format"], array( "blu-ray", "uhd" ), true ) ) {
			return true;
		}
	}
	return false;
}

function abh_upcitemdb_should_append( $have, $facts ) {
	$have = is_array( $have ) ? $have : array();
	if ( count( $have ) < 3 ) {
		return true;
	}
	$title = isset( $facts["title"] ) ? (string) $facts["title"] : "";
	if ( ! abh_upcitemdb_is_short_title( $title ) ) {
		return false;
	}
	foreach ( $have as $row ) {
		if ( ! empty( $row["format"] ) && in_array( $row["format"], array( "blu-ray", "uhd" ), true ) ) {
			return false;
		}
	}
	return true;
}

function abh_upcitemdb_format_query( $title, $facts, $format ) {
	$title = trim( (string) $title );
	if ( $title === "" ) {
		return "";
	}
	if ( abh_upcitemdb_is_short_title( $title ) ) {
		return trim( $title . " " . $format );
	}
	return trim( abh_upcitemdb_search_base( $title, $facts ) . " " . $format );
}

function abh_upcitemdb_search_editions( $facts, $prompt = "" ) {
	$facts  = is_array( $facts ) ? $facts : array();
	$prompt = trim( (string) $prompt );
	$title  = isset( $facts["title"] ) ? trim( (string) $facts["title"] ) : "";
	if ( $title === "" ) {
		return array();
	}
	$queries = abh_upcitemdb_search_queries( $title, $facts, $prompt );
	$items = array();
	$upcs  = abh_upcitemdb_upc_codes( $prompt );
	if ( $upcs ) {
		$looked = abh_upcitemdb_lookup_items( $upcs );
		if ( ! is_wp_error( $looked ) ) {
			$items = $looked;
		}
	}
	if ( ! $items ) {
		// A short title fans out to ~6 variants, but the endpoint refuses a
		// burst long before that, so cap how many we fire.
		foreach ( array_slice( $queries, 0, 4 ) as $query ) {
			$found = abh_upcitemdb_search_items( $query );
			if ( is_wp_error( $found ) ) {
				if ( $items ) {
					break;
				}
				return $found;
			}
			if ( ! $found ) {
				continue;
			}
			$items     = array_merge( $items, $found );
			$have_keep = false;
			foreach ( $found as $item ) {
				if ( abh_upcitemdb_item_to_fields( $item, $facts ) ) {
					$have_keep = true;
					break;
				}
			}
			if ( $have_keep && ( ! abh_upcitemdb_is_short_title( $title ) || abh_upcitemdb_items_have_hd( $items, $facts ) ) ) {
				break;
			}
		}
	}
	$mapped = array();
	foreach ( $items as $item ) {
		$fields = abh_upcitemdb_item_to_fields( $item, $facts );
		if ( $fields ) {
			$mapped[] = $fields;
		}
	}
	$have_hd = abh_upcitemdb_items_have_hd( $items, $facts );
	$year    = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (int) $facts["year"] : 0;
	// Last-ditch format re-ask, but only while the endpoint is still talking to
	// us: a search fired straight after a refusal is what earns the next
	// TOO_FAST and burns the rest of the window for no extra discs.
	if ( ! abh_upcitemdb_refused() ) {
		if ( ! $mapped ) {
			$extra = abh_upcitemdb_search_items( abh_upcitemdb_format_query( $title, $facts, "DVD" ) );
			if ( ! is_wp_error( $extra ) ) {
				$items = array_merge( $items, $extra );
			}
		} elseif ( ! $have_hd && $year >= 1980 ) {
			$extra = abh_upcitemdb_search_items( abh_upcitemdb_format_query( $title, $facts, "Blu-ray" ) );
			if ( ! is_wp_error( $extra ) ) {
				$items = array_merge( $items, $extra );
			}
		}
	}
	$seen  = array();
	$count = array();
	$out   = array();
	foreach ( $items as $item ) {
		$fields = abh_upcitemdb_item_to_fields( $item, $facts );
		if ( ! $fields || empty( $fields["format"] ) ) {
			continue;
		}
		$format = $fields["format"];
		if ( ! isset( $count[ $format ] ) ) {
			$count[ $format ] = 0;
		}
		$limit = in_array( $format, array( "vhs", "betamax", "laserdisc" ), true ) ? 1 : 2;
		if ( $count[ $format ] >= $limit ) {
			continue;
		}
		$key = $format . "|" . strtolower( (string) $fields["label"] ) . "|" . $fields["upc"];
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ]     = true;
		$count[ $format ]++;
		// The barcode names one product, and UPCitemdb serves a page for it, so
		// the row carries both the catalog and the page it can be checked on.
		$fields["provider"] = "upcitemdb";
		if ( $fields["upc"] !== "" ) {
			$fields["source_url"] = "https://www.upcitemdb.com/upc/" . rawurlencode( $fields["upc"] );
		}
		$out[]            = $fields;
		if ( count( $out ) >= 8 ) {
			break;
		}
	}
	return $out;
}

function abh_upcitemdb_merge_rows( $have, $more ) {
	$have = is_array( $have ) ? $have : array();
	foreach ( (array) $more as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$dup_i = null;
		foreach ( $have as $i => $exist ) {
			if ( function_exists( "abh_edition_likely_duplicate" ) && abh_edition_likely_duplicate( $exist, $row ) ) {
				$dup_i = $i;
				break;
			}
			if ( ! empty( $exist["upc"] ) && ! empty( $row["upc"] ) && (string) $exist["upc"] === (string) $row["upc"] ) {
				$dup_i = $i;
				break;
			}
		}
		if ( $dup_i !== null ) {
			if ( function_exists( "abh_edition_fields_equal" ) && ! abh_edition_fields_equal( $have[ $dup_i ], $row ) ) {
				$have[ $dup_i ]["catalog_alt"] = function_exists( "abh_disc_sanitize_fields" )
					? abh_disc_sanitize_fields( $row )
					: $row;
			}
			continue;
		}
		$have[] = $row;
	}
	return $have;
}

function abh_upcitemdb_append_editions( $have, $facts, $prompt = "" ) {
	$have = is_array( $have ) ? $have : array();
	$more = abh_upcitemdb_search_editions( $facts, $prompt );
	if ( is_wp_error( $more ) ) {
		return $more;
	}
	return abh_upcitemdb_merge_rows( $have, $more );
}
