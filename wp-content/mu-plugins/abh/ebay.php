<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_ebay_campaign_id() {
	$id = get_option( "abh_ebay_campaign_id", "" );
	$id = is_string( $id ) ? trim( $id ) : "";
	return preg_match( "/^[0-9]{6,20}$/", $id ) ? $id : "";
}

function abh_ebay_movie_title( $movie_id ) {
	$movie_id = (int) $movie_id;
	$title    = trim( (string) get_post_meta( $movie_id, "cf_movie_name", true ) );
	if ( $title === "" ) {
		$title = get_the_title( $movie_id );
	}
	return trim( wp_strip_all_tags( (string) $title ) );
}

function abh_ebay_quoted_title( $movie_id ) {
	$title = abh_ebay_movie_title( $movie_id );
	$title = trim( str_replace( array( '"', "“", "”" ), "", $title ) );
	if ( $title === "" ) {
		return "";
	}
	return '"' . $title . '"';
}

function abh_ebay_search_query( $movie_id, $fields ) {
	$fields = function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
	$upc    = isset( $fields["upc"] ) ? preg_replace( "/[^0-9]/", "", (string) $fields["upc"] ) : "";
	if ( $upc !== "" ) {
		return $upc;
	}
	$title = abh_ebay_quoted_title( $movie_id );
	if ( $title === "" ) {
		return "";
	}
	$parts  = array( $title );
	$format = function_exists( "abh_disc_format_label" ) ? abh_disc_format_label( $fields["format"] ) : "";
	if ( $format !== "" ) {
		$parts[] = $format;
	}
	$label = isset( $fields["label"] ) ? trim( (string) $fields["label"] ) : "";
	if ( $label !== "" ) {
		$parts[] = $label;
	}
	return trim( preg_replace( "/\s+/", " ", implode( " ", $parts ) ) );
}

function abh_ebay_custom_id( $movie_id, $format ) {
	$movie_id = (int) $movie_id;
	$format   = sanitize_key( (string) $format );
	$id       = "abh-" . $movie_id;
	if ( $format !== "" ) {
		$id .= "-" . $format;
	}
	return substr( $id, 0, 256 );
}

function abh_ebay_search_url( $query, $custom_id = "" ) {
	$query = trim( (string) $query );
	if ( $query === "" ) {
		return "";
	}
	$args = array(
		"_nkw" => $query,
	);
	$camp = abh_ebay_campaign_id();
	if ( $camp !== "" ) {
		$args["mkcid"]  = "1";
		$args["mkrid"]  = "711-53200-19255-0";
		$args["siteid"] = "0";
		$args["campid"] = $camp;
		$args["toolid"] = "10001";
		$args["mkevt"]  = "1";
		$custom_id      = preg_replace( "/[^A-Za-z0-9_-]/", "", (string) $custom_id );
		if ( $custom_id !== "" ) {
			$args["customid"] = substr( $custom_id, 0, 256 );
		}
	}
	return add_query_arg( $args, "https://www.ebay.com/sch/i.html" );
}

function abh_ebay_edition_url( $movie_id, $fields ) {
	$query = abh_ebay_search_query( $movie_id, $fields );
	if ( $query === "" ) {
		return "";
	}
	$format = isset( $fields["format"] ) ? $fields["format"] : "";
	return abh_ebay_search_url( $query, abh_ebay_custom_id( $movie_id, $format ) );
}

function abh_ebay_edition_age( $fields ) {
	$year = isset( $fields["year"] ) ? (int) $fields["year"] : 0;
	if ( $year < 1900 ) {
		return 0;
	}
	return (int) gmdate( "Y" ) - $year;
}

function abh_ebay_should_link_edition( $fields ) {
	$format = isset( $fields["format"] ) ? $fields["format"] : "";
	if ( function_exists( "abh_edition_format_is_obsolete" ) && abh_edition_format_is_obsolete( $format ) ) {
		return true;
	}
	return abh_ebay_edition_age( $fields ) > 8;
}

function abh_ebay_earlier_url( $movie_id ) {
	$query = abh_ebay_quoted_title( $movie_id );
	if ( $query === "" ) {
		return "";
	}
	return abh_ebay_search_url( $query, abh_ebay_custom_id( $movie_id, "earlier" ) );
}

function abh_ebay_earlier_link_html( $movie_id ) {
	if ( function_exists( "abh_disc_shop_links_enabled" ) && ! abh_disc_shop_links_enabled() ) {
		return "";
	}
	$url = abh_ebay_earlier_url( $movie_id );
	if ( $url === "" ) {
		return "";
	}
	$rel = abh_ebay_campaign_id() !== "" ? "noopener noreferrer sponsored" : "noopener noreferrer";
	return '<div class="abh-disc-card abh-disc-ebay-other"><span class="abh-disc-main abh-disc-pill"><span class="abh-disc-format">Other editions</span></span><div class="abh-disc-actions"><a class="abh-disc-shop" href="' . esc_url( $url ) . '" target="_blank" rel="' . esc_attr( $rel ) . '">eBay</a></div></div>';
}

function abh_ebay_link_html( $movie_id, $fields ) {
	if ( function_exists( "abh_disc_shop_links_enabled" ) && ! abh_disc_shop_links_enabled() ) {
		return "";
	}
	if ( ! abh_ebay_should_link_edition( $fields ) ) {
		return "";
	}
	$url = abh_ebay_edition_url( $movie_id, $fields );
	if ( $url === "" ) {
		return "";
	}
	$rel = abh_ebay_campaign_id() !== "" ? "noopener noreferrer sponsored" : "noopener noreferrer";
	return '<a class="abh-disc-shop" href="' . esc_url( $url ) . '" target="_blank" rel="' . esc_attr( $rel ) . '">eBay</a>';
}

function abh_ebay_disclosure_html() {
	if ( function_exists( "abh_disc_shop_links_enabled" ) && ! abh_disc_shop_links_enabled() ) {
		return "";
	}
	if ( abh_ebay_campaign_id() === "" ) {
		return "";
	}
	return '<p class="abh-disc-ebay-note">eBay links are affiliate links. We may earn a commission if you buy through them.</p>';
}

/**
 * The App ID from the first eBay row on Settings → Writeup drafts.
 */
function abh_ebay_app_id() {
	$id = function_exists( "abh_physical_catalog_field" ) ? abh_physical_catalog_field( "ebay", "app_id" ) : "";
	$id = is_string( $id ) ? trim( $id ) : "";
	return preg_match( "/^[A-Za-z0-9._-]{8,128}$/", $id ) ? $id : "";
}

/**
 * The Cert ID from that same eBay row.
 */
function abh_ebay_cert_id() {
	$id = function_exists( "abh_physical_catalog_field" ) ? abh_physical_catalog_field( "ebay", "cert_id" ) : "";
	$id = is_string( $id ) ? trim( $id ) : "";
	return preg_match( "/^[A-Za-z0-9._-]{8,128}$/", $id ) ? $id : "";
}

function abh_ebay_catalog_ready() {
	return abh_ebay_app_id() !== "" && abh_ebay_cert_id() !== "";
}

function abh_ebay_access_token() {
	$cached = get_transient( "abh_ebay_oauth_token" );
	if ( is_string( $cached ) && $cached !== "" ) {
		return $cached;
	}
	$app  = abh_ebay_app_id();
	$cert = abh_ebay_cert_id();
	if ( $app === "" || $cert === "" ) {
		return new WP_Error( "abh_ebay_keys", "Add an eBay App ID and Cert ID under Settings → Writeup drafts." );
	}
	$response = wp_remote_post(
		"https://api.ebay.com/identity/v1/oauth2/token",
		array(
			"timeout" => 20,
			"headers" => array(
				"Content-Type"  => "application/x-www-form-urlencoded",
				"Authorization" => "Basic " . base64_encode( $app . ":" . $cert ),
			),
			"body"    => array(
				"grant_type" => "client_credentials",
				"scope"      => "https://api.ebay.com/oauth/api_scope",
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( "abh_ebay_http", "eBay could not be reached. " . $response->get_error_message() );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	$token = is_array( $data ) && ! empty( $data["access_token"] ) ? (string) $data["access_token"] : "";
	if ( $token === "" ) {
		$msg = "eBay did not accept the App ID / Cert ID.";
		if ( is_array( $data ) && ! empty( $data["error_description"] ) ) {
			$msg = (string) $data["error_description"];
		} elseif ( is_array( $data ) && ! empty( $data["error"] ) ) {
			$msg = (string) $data["error"];
		}
		return new WP_Error( "abh_ebay_auth", $msg );
	}
	$ttl = isset( $data["expires_in"] ) ? (int) $data["expires_in"] : 7200;
	set_transient( "abh_ebay_oauth_token", $token, max( 60, $ttl - 60 ) );
	return $token;
}

function abh_ebay_browse_get( $path, $query = array(), $retried = false ) {
	$token = abh_ebay_access_token();
	if ( is_wp_error( $token ) ) {
		return $token;
	}
	$url = "https://api.ebay.com/buy/browse/v1/" . ltrim( (string) $path, "/" );
	if ( $query ) {
		$url = add_query_arg( $query, $url );
	}
	$response = wp_remote_get(
		$url,
		array(
			"timeout" => 20,
			"headers" => array(
				"Authorization"            => "Bearer " . $token,
				"X-EBAY-C-MARKETPLACE-ID"  => "EBAY_US",
				"X-EBAY-C-ENDUSERCTX"      => "contextualLocation=country=US,zip=10001",
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( "abh_ebay_http", "eBay could not be reached. " . $response->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code === 401 && ! $retried ) {
		delete_transient( "abh_ebay_oauth_token" );
		return abh_ebay_browse_get( $path, $query, true );
	}
	if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
		$msg = "eBay search failed.";
		if ( is_array( $data ) && ! empty( $data["errors"][0]["message"] ) ) {
			$msg = (string) $data["errors"][0]["message"];
		} elseif ( is_array( $data ) && ! empty( $data["error_description"] ) ) {
			$msg = (string) $data["error_description"];
		}
		return new WP_Error( "abh_ebay_http", $msg );
	}
	return $data;
}

function abh_ebay_norm_text( $value ) {
	$value = strtolower( (string) $value );
	$value = str_replace( array( "’", "‘", "“", "”" ), array( "'", "'", '"', '"' ), $value );
	$value = preg_replace( "/[^a-z0-9]+/i", " ", $value );
	return trim( preg_replace( "/\s+/", " ", (string) $value ) );
}

function abh_ebay_title_matches_film( $listing_title, $facts ) {
	$hay = abh_ebay_norm_text( $listing_title );
	if ( $hay === "" ) {
		return false;
	}
	$candidates = array();
	if ( ! empty( $facts["title"] ) ) {
		$candidates[] = (string) $facts["title"];
	}
	if ( ! empty( $facts["original_title"] ) ) {
		$candidates[] = (string) $facts["original_title"];
	}
	foreach ( $candidates as $want ) {
		$norm = abh_ebay_norm_text( $want );
		if ( $norm === "" || strlen( $norm ) < 2 ) {
			continue;
		}
		if ( strpos( $hay, $norm ) !== false ) {
			return true;
		}
		$stripped = preg_replace( "/^(the|a|an)\s+/", "", $norm );
		if ( $stripped !== $norm && $stripped !== "" && strpos( $hay, $stripped ) !== false ) {
			return true;
		}
	}
	return false;
}

function abh_ebay_listing_is_junk( $title ) {
	return (bool) preg_match(
		"/\b(lot of|bulk lot|\d+\s+movies?\b|digital copy only|download code|streaming only|t-?shirt|poster only|soundtrack cd|ost cd|funko|action figure)\b/i",
		(string) $title
	);
}

function abh_ebay_detect_format( $title, $hint = "" ) {
	$t = strtolower( (string) $title );
	if ( preg_match( "/\b(4k|uhd|ultra\s*hd)\b/", $t ) ) {
		return "uhd";
	}
	if ( preg_match( "/\bbetamax\b|\bbeta\s*max\b/", $t ) ) {
		return "betamax";
	}
	if ( preg_match( "/\blaser\s*disc\b|\blaserdisc\b/", $t ) ) {
		return "laserdisc";
	}
	if ( preg_match( "/\bblu[\s-]?ray\b/", $t ) ) {
		return "blu-ray";
	}
	if ( preg_match( "/\bvhs\b/", $t ) ) {
		return "vhs";
	}
	if ( preg_match( "/\bdvd\b/", $t ) ) {
		return "dvd";
	}
	return sanitize_key( (string) $hint );
}

function abh_ebay_catalog_labels() {
	$labels = function_exists( "abh_fb_label_names" ) ? abh_fb_label_names() : array();
	$labels = array_merge(
		$labels,
		array(
			"The Criterion Collection",
			"Criterion Collection",
			"Masters of Cinema",
			"Arrow Video",
			"Arrow Academy",
			"Shout! Factory",
			"Scream Factory",
			"Vinegar Syndrome",
			"Severin Films",
			"Synapse Films",
			"Kino Lorber",
			"Olive Films",
			"Twilight Time",
			"Indicator",
			"Eureka Entertainment",
			"Radiance Films",
			"Second Run",
			"88 Films",
			"Imprint",
			"Umbrella Entertainment",
			"BFI",
			"StudioCanal",
			"Artificial Eye",
			"Blue Underground",
			"Something Weird",
			"MPI Home Video",
			"Media Home Entertainment",
			"Thorn EMI",
			"RCA/Columbia",
			"CBS/Fox",
			"GoodTimes",
			"New Yorker",
			"Fox Lorber",
			"Wellspring",
			"Zeitgeist",
			"Janus Films",
			"Voyager",
			"Pioneer",
			"Elite Entertainment",
			"Vestron",
			"HBO Video",
			"Warner Home Video",
			"Warner Bros",
			"Universal",
			"Paramount",
			"Sony Pictures",
			"Columbia",
			"MGM",
			"Disney",
			"Lionsgate",
			"New Line",
			"Orion",
			"Miramax",
			"Anchor Bay",
			"Image Entertainment",
			"Code Red",
			"Grindhouse",
		)
	);
	$unique = array();
	foreach ( $labels as $label ) {
		$label = trim( (string) $label );
		if ( $label === "" ) {
			continue;
		}
		$unique[ strtolower( $label ) ] = $label;
	}
	$out = array_values( $unique );
	usort(
		$out,
		function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	if ( function_exists( "abh_disc_known_labels" ) ) {
		$known = abh_disc_known_labels( true );
		usort(
			$known,
			function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$out = array_merge( $known, $out );
	}
	return $out;
}

function abh_ebay_label_from_text( $text ) {
	$hay = " " . abh_ebay_norm_text( $text ) . " ";
	foreach ( abh_ebay_catalog_labels() as $label ) {
		$needle = " " . abh_ebay_norm_text( $label ) . " ";
		if ( $needle !== "  " && strpos( $hay, $needle ) !== false ) {
			return $label;
		}
	}
	return "";
}

function abh_ebay_year_from_text( $text, $film_year = "" ) {
	if ( ! preg_match_all( "/\b(19[5-9]\d|20[0-3]\d)\b/", (string) $text, $match ) ) {
		return "";
	}
	$years = $match[1];
	$keep  = array();
	foreach ( $years as $year ) {
		if ( $film_year !== "" && $year === (string) $film_year ) {
			continue;
		}
		$keep[] = $year;
	}
	if ( ! $keep ) {
		return "";
	}
	return (string) max( $keep );
}

function abh_ebay_region_from_text( $text ) {
	if ( preg_match( "/region\s*(free|0|1|2|3|4|5|6|a|b|c|abc)\b/i", (string) $text, $match ) ) {
		return $match[1];
	}
	if ( preg_match( "/\b(ntsc|pal)\b/i", (string) $text, $match ) ) {
		return $match[1];
	}
	return "";
}

function abh_ebay_aspect_map( $item ) {
	$map = array();
	if ( empty( $item["localizedAspects"] ) || ! is_array( $item["localizedAspects"] ) ) {
		return $map;
	}
	foreach ( $item["localizedAspects"] as $aspect ) {
		if ( ! is_array( $aspect ) || empty( $aspect["name"] ) ) {
			continue;
		}
		$key         = strtolower( trim( (string) $aspect["name"] ) );
		$map[ $key ] = isset( $aspect["value"] ) ? trim( (string) $aspect["value"] ) : "";
	}
	return $map;
}

function abh_ebay_upc_from_item( $item, $aspects ) {
	foreach ( array( "gtin", "upc", "ean" ) as $key ) {
		$raw = "";
		if ( isset( $item[ $key ] ) ) {
			$raw = (string) $item[ $key ];
		} elseif ( isset( $aspects[ $key ] ) ) {
			$raw = (string) $aspects[ $key ];
		}
		$digits = preg_replace( "/\D/", "", $raw );
		if ( $digits !== "" && in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
			return $digits;
		}
	}
	return "";
}

function abh_ebay_item_to_fields( $item, $facts, $format_hint ) {
	$title   = isset( $item["title"] ) ? (string) $item["title"] : "";
	$aspects = abh_ebay_aspect_map( $item );
	$blob    = $title;
	foreach ( $aspects as $value ) {
		$blob .= " " . $value;
	}
	$format = abh_ebay_detect_format( $blob, $format_hint );
	if ( $format === "" ) {
		$format = $format_hint;
	}
	$label = "";
	foreach ( array( "edition", "studio", "brand", "publisher" ) as $key ) {
		if ( ! empty( $aspects[ $key ] ) ) {
			$label = abh_ebay_label_from_text( $aspects[ $key ] );
			if ( $label === "" ) {
				$label = $aspects[ $key ];
			}
			break;
		}
	}
	if ( $label === "" ) {
		$label = abh_ebay_label_from_text( $title );
	}
	$film_year = isset( $facts["year"] ) ? (string) $facts["year"] : "";
	$year      = "";
	foreach ( array( "release year", "year" ) as $key ) {
		if ( ! empty( $aspects[ $key ] ) && preg_match( "/^(19[5-9]\d|20[0-3]\d)$/", $aspects[ $key ] ) ) {
			$year = $aspects[ $key ];
			break;
		}
	}
	if ( $year === "" ) {
		$year = abh_ebay_year_from_text( $blob, $film_year );
	}
	$region = "";
	foreach ( array( "region code", "region", "dvd region", "blu-ray region" ) as $key ) {
		if ( ! empty( $aspects[ $key ] ) ) {
			$region = $aspects[ $key ];
			break;
		}
	}
	if ( $region === "" ) {
		$region = abh_ebay_region_from_text( $blob );
	}
	$country = "";
	if ( ! empty( $item["itemLocation"]["country"] ) ) {
		$country = (string) $item["itemLocation"]["country"];
	}
	$fields = array(
		"format"  => $format,
		"label"   => $label,
		"year"    => $year,
		"country" => $country,
		"region"  => $region,
		"upc"     => abh_ebay_upc_from_item( $item, $aspects ),
	);
	if ( function_exists( "abh_claude_sanitize_edition_row" ) ) {
		return abh_claude_sanitize_edition_row( $fields );
	}
	return function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
}

function abh_ebay_format_searches() {
	return array(
		"uhd"       => array(
			"category" => "182982",
			"extra"    => "4K",
		),
		"blu-ray"   => array(
			"category" => "617",
			"extra"    => "Blu-ray",
		),
		"dvd"       => array(
			"category" => "617",
			"extra"    => "DVD",
		),
		"vhs"       => array(
			"category" => "308",
			"extra"    => "VHS",
		),
		"betamax"   => array(
			"category" => "11232",
			"extra"    => "Betamax",
		),
		"laserdisc" => array(
			"category" => "2288",
			"extra"    => "LaserDisc",
		),
	);
}

function abh_ebay_search_listings( $query, $category ) {
	$args = array(
		"q"     => $query,
		"limit" => 15,
	);
	if ( $category !== "" ) {
		$args["category_ids"] = $category;
	}
	$data = abh_ebay_browse_get( "item_summary/search", $args );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$items = isset( $data["itemSummaries"] ) && is_array( $data["itemSummaries"] ) ? $data["itemSummaries"] : array();
	return $items;
}

function abh_ebay_get_item( $item_id ) {
	$item_id = rawurlencode( (string) $item_id );
	$data    = abh_ebay_browse_get( "item/" . $item_id );
	return is_wp_error( $data ) ? array() : $data;
}

function abh_ebay_search_query_for_film( $facts, $extra, $prompt ) {
	$title = isset( $facts["title"] ) ? trim( (string) $facts["title"] ) : "";
	$title = trim( str_replace( array( '"', "“", "”" ), "", $title ) );
	if ( $title === "" ) {
		return "";
	}
	$parts = array( '"' . $title . '"' );
	$extra = trim( (string) $extra );
	if ( $extra !== "" ) {
		$parts[] = $extra;
	}
	$prompt = trim( preg_replace( "/\s+/", " ", (string) $prompt ) );
	if ( $prompt !== "" ) {
		$parts[] = $prompt;
	}
	return trim( implode( " ", $parts ) );
}

function abh_ebay_search_editions( $facts, $prompt = "" ) {
	if ( ! abh_ebay_catalog_ready() ) {
		return new WP_Error( "abh_ebay_keys", "Add an eBay App ID and Cert ID under Settings → Writeup drafts." );
	}
	$token = abh_ebay_access_token();
	if ( is_wp_error( $token ) ) {
		return $token;
	}
	$facts  = is_array( $facts ) ? $facts : array();
	$prompt = trim( (string) $prompt );
	$seen   = array();
	$out    = array();
	foreach ( abh_ebay_format_searches() as $format => $spec ) {
		$queries = array();
		$primary = abh_ebay_search_query_for_film( $facts, $spec["extra"], $prompt );
		if ( $primary !== "" ) {
			$queries[] = $primary;
		}
		$original = isset( $facts["original_title"] ) ? trim( (string) $facts["original_title"] ) : "";
		$title    = isset( $facts["title"] ) ? trim( (string) $facts["title"] ) : "";
		if ( $original !== "" && strcasecmp( $original, $title ) !== 0 ) {
			$alt_facts            = $facts;
			$alt_facts["title"]   = $original;
			$queries[]            = abh_ebay_search_query_for_film( $alt_facts, $spec["extra"], $prompt );
		}
		$candidates = array();
		foreach ( $queries as $query ) {
			$listings = abh_ebay_search_listings( $query, $spec["category"] );
			if ( is_wp_error( $listings ) ) {
				$code = $listings->get_error_code();
				if ( in_array( $code, array( "abh_ebay_keys", "abh_ebay_auth" ), true ) ) {
					return $listings;
				}
				$listings = abh_ebay_search_listings( $query, "" );
				if ( is_wp_error( $listings ) ) {
					if ( in_array( $listings->get_error_code(), array( "abh_ebay_keys", "abh_ebay_auth" ), true ) ) {
						return $listings;
					}
					$listings = array();
				}
			}
			foreach ( $listings as $listing ) {
				if ( ! is_array( $listing ) || empty( $listing["title"] ) ) {
					continue;
				}
				if ( abh_ebay_listing_is_junk( $listing["title"] ) ) {
					continue;
				}
				if ( ! abh_ebay_title_matches_film( $listing["title"], $facts ) ) {
					continue;
				}
				$detected = abh_ebay_detect_format( $listing["title"], $format );
				if ( $format === "dvd" && in_array( $detected, array( "uhd", "blu-ray" ), true ) ) {
					continue;
				}
				if ( $format === "blu-ray" && $detected === "uhd" ) {
					continue;
				}
				if ( $detected !== "" && $detected !== $format ) {
					continue;
				}
				$candidates[] = $listing;
			}
			if ( $candidates ) {
				break;
			}
		}
		$limit = in_array( $format, array( "vhs", "betamax", "laserdisc" ), true ) ? 1 : 2;
		$picked = 0;
		foreach ( $candidates as $listing ) {
			if ( $picked >= $limit ) {
				break;
			}
			$item   = $listing;
			$item_id = isset( $listing["itemId"] ) ? (string) $listing["itemId"] : "";
			if ( $item_id !== "" ) {
				$detail = abh_ebay_get_item( $item_id );
				if ( $detail ) {
					$item = array_merge( $listing, $detail );
				}
			}
			$fields = abh_ebay_item_to_fields( $item, $facts, $format );
			if ( ! $fields || empty( $fields["format"] ) ) {
				continue;
			}
			$key = $fields["format"] . "|" . strtolower( (string) $fields["label"] ) . "|" . $fields["year"];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			// A listing is a page as well as a reading, so the row carries the
			// item it came from. The Browse API answers with its own URL; the id
			// builds one when a tightened response leaves the URL out.
			$fields["provider"] = "ebay";
			$url = isset( $item["itemWebUrl"] ) && function_exists( "abh_disc_source_url" ) ? abh_disc_source_url( $item["itemWebUrl"] ) : "";
			if ( $url === "" && $item_id !== "" ) {
				$url = "https://www.ebay.com/itm/" . rawurlencode( $item_id );
			}
			if ( $url !== "" ) {
				$fields["source_url"] = $url;
			}
			$out[]        = $fields;
			$picked++;
		}
	}
	return $out;
}
