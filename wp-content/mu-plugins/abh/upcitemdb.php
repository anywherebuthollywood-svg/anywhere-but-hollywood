<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_upcitemdb_api_key() {
	$key = get_option( "abh_upcitemdb_api_key", "" );
	$key = is_string( $key ) ? trim( $key ) : "";
	return strlen( $key ) >= 8 ? $key : "";
}

function abh_upcitemdb_ready() {
	return true;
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
			"timeout" => 20,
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
	$data = abh_upcitemdb_request(
		"lookup",
		array(
			"upc" => implode( ",", $codes ),
		)
	);
	if ( is_wp_error( $data ) && $data->get_error_code() === "abh_upcitemdb_fast" ) {
		sleep( 3 );
		$data = abh_upcitemdb_request(
			"lookup",
			array(
				"upc" => implode( ",", $codes ),
			)
		);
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
	$data = abh_upcitemdb_request(
		"search",
		array(
			"s"          => $query,
			"match_mode" => 0,
		)
	);
	if ( is_wp_error( $data ) && $data->get_error_code() === "abh_upcitemdb_fast" ) {
		sleep( 3 );
		$data = abh_upcitemdb_request(
			"search",
			array(
				"s"          => $query,
				"match_mode" => 0,
			)
		);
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

function abh_upcitemdb_same_film( $item, $facts, $blob ) {
	$blob = strtolower( (string) $blob );
	$film = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (int) $facts["year"] : 0;
	$years = array();
	if ( preg_match_all( "/\b(19[2-9]\d|20[0-3]\d)\b/", $blob, $match ) ) {
		foreach ( $match[1] as $year ) {
			$years[] = (int) $year;
		}
	}
	if ( $film ) {
		$has_film = in_array( $film, $years, true );
		foreach ( $years as $year ) {
			if ( $year < $film && ! $has_film ) {
				return false;
			}
		}
		if ( $has_film ) {
			return true;
		}
	}
	$genres = isset( $facts["genres"] ) ? strtolower( (string) $facts["genres"] ) : "";
	if ( strpos( $genres, "animation" ) === false && preg_match( "/\b(animated|animation|cartoon)\b/", $blob ) ) {
		return false;
	}
	foreach ( abh_upcitemdb_people_tokens( $facts ) as $name ) {
		if ( strpos( $blob, $name ) !== false ) {
			return true;
		}
	}
	$brand     = isset( $item["brand"] ) ? (string) $item["brand"] : "";
	$studios   = isset( $facts["studios"] ) ? (string) $facts["studios"] : "";
	$item_fam  = abh_upcitemdb_studio_family( $brand . " " . $blob );
	$film_fam  = abh_upcitemdb_studio_family( $studios );
	if ( $item_fam !== "" && $film_fam !== "" && $item_fam !== $film_fam ) {
		return false;
	}
	if ( $item_fam !== "" && $film_fam !== "" && $item_fam === $film_fam ) {
		return true;
	}
	if ( count( abh_upcitemdb_title_tokens( isset( $facts["title"] ) ? $facts["title"] : "" ) ) >= 2 ) {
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
	if ( preg_match( "/\b(\d{1,2})\s*[\- ]?discs?\b/i", (string) $text, $match ) ) {
		$n = (int) $match[1];
		if ( $n === 1 ) {
			return "Single disc";
		}
		if ( $n > 1 && $n < 12 ) {
			return $n . "-disc set";
		}
	}
	return "";
}

function abh_upcitemdb_item_to_fields( $item, $facts ) {
	if ( ! is_array( $item ) || ! abh_upcitemdb_item_matches( $item, $facts ) ) {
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
		$found = array_diff( $match[1], array( $film ) );
		if ( $found ) {
			$year = (string) max( $found );
		}
	}
	$upc = "";
	foreach ( array( "upc", "ean", "gtin" ) as $key ) {
		$digits = preg_replace( "/\D/", "", isset( $item[ $key ] ) ? (string) $item[ $key ] : "" );
		if ( $digits !== "" && in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
			$upc = $digits;
			if ( strlen( $upc ) === 13 && substr( $upc, 0, 1 ) === "0" ) {
				$upc = substr( $upc, 1 );
			}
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
	);
	if ( function_exists( "abh_claude_sanitize_edition_row" ) ) {
		return abh_claude_sanitize_edition_row( $fields );
	}
	return function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
}

function abh_upcitemdb_search_base( $title, $facts ) {
	$title = trim( (string) $title );
	$year  = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (string) $facts["year"] : "";
	if ( $year !== "" && count( abh_upcitemdb_title_tokens( $title ) ) < 2 ) {
		return trim( $title . " " . $year );
	}
	return $title;
}

function abh_upcitemdb_title_without_article( $title ) {
	$bare = preg_replace( "/^(the|a|an)\s+/i", "", trim( (string) $title ) );
	return is_string( $bare ) ? trim( $bare ) : "";
}

function abh_upcitemdb_search_editions( $facts, $prompt = "" ) {
	$facts  = is_array( $facts ) ? $facts : array();
	$prompt = trim( (string) $prompt );
	$title  = isset( $facts["title"] ) ? trim( (string) $facts["title"] ) : "";
	if ( $title === "" ) {
		return array();
	}
	$queries = array();
	$primary = abh_upcitemdb_search_base( $title, $facts );
	if ( $prompt !== "" ) {
		$primary .= " " . $prompt;
	}
	$queries[] = $primary;
	$bare      = abh_upcitemdb_title_without_article( $title );
	if ( $bare !== "" && strcasecmp( $bare, $primary ) !== 0 && strcasecmp( $bare, $title ) !== 0 ) {
		$queries[] = $bare;
	}
	$original = isset( $facts["original_title"] ) ? trim( (string) $facts["original_title"] ) : "";
	if ( $original !== "" && strcasecmp( $original, $title ) !== 0 ) {
		$queries[] = abh_upcitemdb_search_base( $original, $facts );
	}
	$items = array();
	$upcs  = abh_upcitemdb_upc_codes( $prompt );
	if ( $upcs ) {
		$looked = abh_upcitemdb_lookup_items( $upcs );
		if ( ! is_wp_error( $looked ) ) {
			$items = $looked;
		}
	}
	if ( ! $items ) {
		foreach ( $queries as $query ) {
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
			if ( $have_keep ) {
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
	$have_hd = false;
	foreach ( $mapped as $row ) {
		if ( in_array( $row["format"], array( "blu-ray", "uhd" ), true ) ) {
			$have_hd = true;
			break;
		}
	}
	$year = isset( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ? (int) $facts["year"] : 0;
	if ( ! $mapped ) {
		$extra = abh_upcitemdb_search_items( abh_upcitemdb_search_base( $title, $facts ) . " DVD" );
		if ( ! is_wp_error( $extra ) ) {
			$items = array_merge( $items, $extra );
		}
	} elseif ( ! $have_hd && $year >= 1980 ) {
		$extra = abh_upcitemdb_search_items( abh_upcitemdb_search_base( $title, $facts ) . " Blu-ray" );
		if ( ! is_wp_error( $extra ) ) {
			$items = array_merge( $items, $extra );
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
		$out[]            = $fields;
		if ( count( $out ) >= 8 ) {
			break;
		}
	}
	return $out;
}

function abh_upcitemdb_append_editions( $have, $facts, $prompt = "" ) {
	$have = is_array( $have ) ? $have : array();
	$more = abh_upcitemdb_search_editions( $facts, $prompt );
	if ( is_wp_error( $more ) ) {
		return $have ? $have : $more;
	}
	foreach ( $more as $row ) {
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
