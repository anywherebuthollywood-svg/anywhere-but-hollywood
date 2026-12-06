<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_tmdb_api_key() {
	$key = get_option( "abh_tmdb_api_key", "" );
	return is_string( $key ) ? trim( $key ) : "";
}

/**
 * One TMDB watch/providers call lists every country. Cache the raw map so
 * the site's US block and the offers table share a single request.
 *
 * @return array|false Country code => TMDB row, or false when the request fails.
 */
function abh_tmdb_watch_providers_body( $tmdb ) {
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	if ( $tmdb === "" || abh_tmdb_api_key() === "" ) {
		return false;
	}
	$cache_key = "abh_tmdb_watch_body_{$tmdb}";
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$url = add_query_arg(
		array( "api_key" => abh_tmdb_api_key() ),
		"https://api.themoviedb.org/3/movie/{$tmdb}/watch/providers"
	);
	$res = wp_remote_get(
		$url,
		array(
			"timeout" => 8,
			"headers" => array( "Accept" => "application/json" ),
		)
	);
	if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
		return false;
	}
	$body    = json_decode( wp_remote_retrieve_body( $res ), true );
	$results = ( isset( $body["results"] ) && is_array( $body["results"] ) ) ? $body["results"] : array();
	set_transient( $cache_key, $results, 12 * HOUR_IN_SECONDS );
	return $results;
}

function abh_tmdb_watch_offer_labels() {
	return array(
		"flatrate" => "Subscription",
		"free"     => "Free",
		"ads"      => "With Ads",
		"rent"     => "Rent",
		"buy"      => "Buy",
	);
}

function abh_tmdb_watch_providers_format_country( $results, $country ) {
	$country = strtoupper( preg_replace( "/[^A-Za-z]/", "", (string) $country ) );
	$out     = array(
		"link"    => "",
		"groups"  => array(),
		"country" => $country,
	);
	if ( strlen( $country ) !== 2 || ! is_array( $results ) ) {
		return $out;
	}
	$row = ( isset( $results[ $country ] ) && is_array( $results[ $country ] ) ) ? $results[ $country ] : array();
	$out["link"] = isset( $row["link"] ) ? esc_url_raw( $row["link"] ) : "";
	foreach ( abh_tmdb_watch_offer_labels() as $key => $label ) {
		if ( empty( $row[ $key ] ) || ! is_array( $row[ $key ] ) ) {
			continue;
		}
		$providers = array();
		foreach ( $row[ $key ] as $item ) {
			$name = isset( $item["provider_name"] ) ? sanitize_text_field( $item["provider_name"] ) : "";
			if ( $name === "" ) {
				continue;
			}
			$logo = isset( $item["logo_path"] ) ? ltrim( (string) $item["logo_path"], "/" ) : "";
			$providers[] = array(
				// The id is what survives a rename: "Plex" and "Plex
				// Channel", or "Amazon Prime Video" and its with-Ads
				// twin, are separate ids behind one short name, so
				// anything diffing availability keys on this and not
				// on the label.
				"id"   => isset( $item["provider_id"] ) ? (int) $item["provider_id"] : 0,
				"name" => $name,
				"logo" => $logo !== "" ? "https://image.tmdb.org/t/p/w92/" . $logo : "",
			);
		}
		if ( $providers ) {
			$out["groups"][] = array(
				// The raw TMDB key, so callers can tell a subscription
				// offer from a rental: the label alone flattens
				// "flatrate" and "ads" into two words that read the same.
				"key"       => $key,
				"label"     => $label,
				"providers" => $providers,
			);
		}
	}
	return $out;
}

function abh_tmdb_watch_providers( $tmdb, $country = "US" ) {
	$tmdb    = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	$country = strtoupper( preg_replace( "/[^A-Za-z]/", "", $country ) );
	if ( $tmdb === "" || strlen( $country ) !== 2 ) {
		return array();
	}
	$cache_key = "abh_tmdb_watch_{$tmdb}_{$country}";
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$body = abh_tmdb_watch_providers_body( $tmdb );
	$out  = abh_tmdb_watch_providers_format_country( is_array( $body ) ? $body : array(), $country );
	set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

function abh_watch_provider_short_name( $name ) {
	$map = array(
		"Amazon Prime Video"              => "Prime",
		"Amazon Prime Video with Ads"     => "Prime Ads",
		"Amazon Prime Video Free with Ads" => "Prime Ads",
		"The Roku Channel"                => "Roku",
		"Plex Channel"                    => "Plex",
		"Google Play Movies"              => "Play",
		"Amazon Video"                    => "Amazon",
		"Apple TV Store"                  => "Apple TV",
		"Apple TV"                        => "Apple TV",
		"Tubi TV"                         => "Tubi",
		"HBO Max"                         => "Max",
		"Max Amazon Channel"              => "Max",
	);
	return isset( $map[ $name ] ) ? $map[ $name ] : $name;
}

function abh_watch_provider_spoken_name( $name ) {
	$name = trim( (string) $name );
	if ( $name === '' ) {
		return '';
	}
	$map = array(
		'Amazon Prime Video'               => 'Amazon Prime',
		'Amazon Prime Video with Ads'      => 'Amazon Prime',
		'Amazon Prime Video Free with Ads' => 'Amazon Prime',
		'Amazon Video'                     => 'Amazon Prime',
		'Disney Plus'                      => 'Disney+',
		'Apple TV Plus'                    => 'Apple TV+',
		'Apple TV Store'                   => 'Apple TV',
		'Paramount Plus'                   => 'Paramount+',
		'Paramount Plus Premium'           => 'Paramount+',
		'Paramount+ Amazon Channel'        => 'Paramount+',
		'HBO Max'                          => 'Max',
		'Max Amazon Channel'               => 'Max',
		'The Criterion Channel'            => 'Criterion Channel',
		'Tubi TV'                          => 'Tubi',
		'The Roku Channel'                 => 'Roku',
		'Google Play Movies'               => 'Google Play',
		'YouTube'                          => 'YouTube',
		'Fandango At Home'                 => 'Fandango at Home',
		'Peacock Premium'                  => 'Peacock',
		'Peacock Premium Plus'             => 'Peacock',
	);
	if ( isset( $map[ $name ] ) ) {
		return $map[ $name ];
	}
	$clean = trim( preg_replace( '/\s+(Amazon Channel|with Ads|Free with Ads)$/i', '', $name ) );
	return $clean !== '' ? $clean : $name;
}

function abh_justwatch_search_url( $title, $year = "" ) {
	$title = trim( wp_strip_all_tags( (string) $title ) );
	$year  = preg_replace( "/[^0-9]/", "", (string) $year );
	if ( strlen( $year ) !== 4 ) {
		$year = "";
	}
	if ( $title === "" ) {
		return "";
	}
	$query = $year !== "" ? $title . " " . $year : $title;
	return "https://www.justwatch.com/us/search?q=" . rawurlencode( $query );
}

/**
 * Offer types that still count as a subscription/free stream abroad. How to
 * see, the globe, and the Someday "Streams abroad" filter now list every
 * foreign offer (rent and buy included); this subset is only for callers
 * that still want subscription-only rows.
 *
 * @return string[]
 */
function abh_justwatch_stream_abroad_kinds() {
	return array( "flatrate", "free" );
}

function abh_justwatch_keep_stream_abroad( $blocks ) {
	$kinds = abh_justwatch_stream_abroad_kinds();
	$out   = array();
	foreach ( (array) $blocks as $block ) {
		if ( ! is_array( $block ) || empty( $block["groups"] ) ) {
			continue;
		}
		$block["groups"] = abh_watch_groups_for_offer( $block["groups"], $kinds );
		if ( ! empty( $block["groups"] ) ) {
			$out[] = $block;
		}
	}
	return $out;
}

function abh_tmdb_watch_body_get( $tmdb, $remote = true ) {
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	if ( $tmdb === "" ) {
		return false;
	}
	$cached = get_transient( "abh_tmdb_watch_body_{$tmdb}" );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( ! $remote || ! function_exists( "abh_tmdb_watch_providers_body" ) ) {
		return false;
	}
	$body = abh_tmdb_watch_providers_body( $tmdb );
	return is_array( $body ) ? $body : false;
}

function abh_justwatch_intl_from_tmdb( $tmdb, $home_code, $remote = true ) {
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	$home_code = strtoupper( (string) $home_code );
	if ( $tmdb === "" ) {
		return array();
	}
	$body = abh_tmdb_watch_body_get( $tmdb, $remote );
	if ( ! is_array( $body ) ) {
		return array();
	}
	$preferred = array( "GB", "FR", "AU", "DE", "CA", "JP", "KR", "IT", "ES" );
	$codes     = array();
	foreach ( $preferred as $code ) {
		if ( isset( $body[ $code ] ) ) {
			$codes[] = $code;
		}
	}
	foreach ( array_keys( $body ) as $code ) {
		$code = strtoupper( (string) $code );
		if ( strlen( $code ) === 2 && ! in_array( $code, $codes, true ) ) {
			$codes[] = $code;
		}
	}
	$blocks = array();
	foreach ( $codes as $code ) {
		if ( $code === $home_code ) {
			continue;
		}
		$block = abh_tmdb_watch_providers_format_country( $body, $code );
		if ( empty( $block["groups"] ) ) {
			continue;
		}
		$block["name"] = function_exists( "abh_offers_country_name" )
			? abh_offers_country_name( $code )
			: $code;
		$blocks[] = $block;
	}
	return $blocks;
}

function abh_justwatch_stream_abroad_from_tmdb( $tmdb, $home_code, $remote = true ) {
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	$home_code = strtoupper( (string) $home_code );
	if ( $tmdb === "" ) {
		return array();
	}
	$body = abh_tmdb_watch_body_get( $tmdb, $remote );
	if ( ! is_array( $body ) ) {
		return array();
	}
	$kinds     = abh_justwatch_stream_abroad_kinds();
	$preferred = array( "GB", "FR", "AU", "DE", "CA", "JP", "KR", "IT", "ES" );
	$codes     = array();
	foreach ( $preferred as $code ) {
		if ( isset( $body[ $code ] ) ) {
			$codes[] = $code;
		}
	}
	foreach ( array_keys( $body ) as $code ) {
		$code = strtoupper( (string) $code );
		if ( strlen( $code ) === 2 && ! in_array( $code, $codes, true ) ) {
			$codes[] = $code;
		}
	}
	$blocks = array();
	foreach ( $codes as $code ) {
		if ( $code === $home_code ) {
			continue;
		}
		$row = ( isset( $body[ $code ] ) && is_array( $body[ $code ] ) ) ? $body[ $code ] : array();
		$has_stream = false;
		foreach ( $kinds as $kind ) {
			if ( ! empty( $row[ $kind ] ) && is_array( $row[ $kind ] ) ) {
				$has_stream = true;
				break;
			}
		}
		if ( ! $has_stream ) {
			continue;
		}
		$block = abh_tmdb_watch_providers_format_country( $body, $code );
		$block["groups"] = abh_watch_groups_for_offer( isset( $block["groups"] ) ? $block["groups"] : array(), $kinds );
		if ( empty( $block["groups"] ) ) {
			continue;
		}
		$block["name"] = function_exists( "abh_offers_country_name" )
			? abh_offers_country_name( $code )
			: $code;
		$blocks[] = $block;
	}
	return $blocks;
}

function abh_watch_groups_for_offer( $groups, $offer ) {
	$want = is_array( $offer ) ? $offer : array( $offer );
	$want = array_values( array_filter( array_map( "sanitize_key", $want ) ) );
	if ( ! $want ) {
		return is_array( $groups ) ? $groups : array();
	}
	$by_label = array_flip( abh_tmdb_watch_offer_labels() );
	$out      = array();
	foreach ( (array) $groups as $group ) {
		$key = isset( $group["key"] ) ? sanitize_key( (string) $group["key"] ) : "";
		if ( $key === "" && isset( $group["label"] ) && isset( $by_label[ (string) $group["label"] ] ) ) {
			$key = (string) $by_label[ (string) $group["label"] ];
		}
		if ( in_array( $key, $want, true ) ) {
			$out[] = $group;
		}
	}
	return $out;
}

function abh_justwatch_render_groups( $groups, $link ) {
	$html = "";
	foreach ( (array) $groups as $group ) {
		if ( empty( $group["providers"] ) || ! is_array( $group["providers"] ) ) {
			continue;
		}
		$label = isset( $group["label"] ) ? (string) $group["label"] : "";
		$key   = isset( $group["key"] ) ? sanitize_key( (string) $group["key"] ) : "";
		$html .= '<div class="abh-watch-group"' . ( $key !== "" ? ' data-offer="' . esc_attr( $key ) . '"' : "" ) . ">";
		$html .= '<p class="abh-watch-label">' . esc_html( $label ) . "</p>";
		$html .= '<div class="abh-watch-providers">';
		foreach ( $group["providers"] as $provider ) {
			$full  = isset( $provider["name"] ) ? (string) $provider["name"] : "";
			$short = isset( $provider["short"] ) && $provider["short"] !== ""
				? (string) $provider["short"]
				: abh_watch_provider_short_name( $full );
			$logo  = isset( $provider["logo"] ) ? (string) $provider["logo"] : "";
			$html .= '<a class="abh-watch-provider" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $full ) . '">';
			if ( $logo !== "" ) {
				$html .= '<img src="' . esc_url( $logo ) . '" alt="" width="36" height="36" loading="lazy" />';
			}
			$html .= '<span>' . esc_html( $short ) . "</span>";
			$html .= "</a>";
		}
		$html .= "</div></div>";
	}
	return $html;
}

function abh_justwatch_render_country( $block, $show_name = true ) {
	if ( ! is_array( $block ) || empty( $block["groups"] ) ) {
		return "";
	}
	$link = isset( $block["link"] ) ? (string) $block["link"] : "";
	$code = isset( $block["country"] ) ? (string) $block["country"] : "";
	$name = isset( $block["name"] ) ? (string) $block["name"] : $code;
	$html = '<div class="abh-watch-country" data-country="' . esc_attr( $code ) . '">';
	if ( $show_name ) {
		$html .= '<p class="abh-watch-country-name">' . esc_html( $name ) . "</p>";
	}
	$html .= abh_justwatch_render_groups( $block["groups"], $link );
	$html .= "</div>";
	return $html;
}

/**
 * Same availability the How to see panel renders. Icons must call this rather
 * than scanning offer rows on their own.
 *
 * @return array{tmdb:string,payload:?array,home_code:string,groups:array,intl:array,home_link:string,home_name:string,nowhere:bool}
 */
function abh_justwatch_view( $tmdb, $title = "", $year = "", $offer = "", $remote = true ) {
	static $memo = array();
	$empty = array(
		"tmdb"      => "",
		"payload"   => null,
		"home_code" => "US",
		"groups"    => array(),
		"intl"      => array(),
		"home_link" => "",
		"home_name" => "US",
		"nowhere"   => true,
	);
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	if ( $tmdb === "" ) {
		return $empty;
	}
	if ( is_array( $offer ) ) {
		$offer_memo = implode( ",", array_map( "sanitize_key", $offer ) );
	} else {
		$offer_memo = (string) $offer;
	}
	$memo_key = $tmdb . "|" . $offer_memo . "|" . ( $remote ? "1" : "0" );
	if ( isset( $memo[ $memo_key ] ) ) {
		return $memo[ $memo_key ];
	}
	$payload = null;
	if ( function_exists( "abh_offers_payload" ) && function_exists( "abh_offers_table_ready" ) && abh_offers_table_ready() ) {
		$got = abh_offers_payload( $tmdb, false, "", false );
		if ( function_exists( "abh_offers_is_stale" ) && abh_offers_is_stale( $tmdb ) && ! wp_next_scheduled( "abh_offers_refresh_one", array( $tmdb ) ) ) {
			wp_schedule_single_event( time(), "abh_offers_refresh_one", array( $tmdb ) );
		}
		if ( ! is_wp_error( $got ) && is_array( $got ) ) {
			$payload = $got;
		}
	}
	$home_code = ( $payload && ! empty( $payload["country"] ) )
		? (string) $payload["country"]
		: ( function_exists( "abh_visitor_country" ) ? abh_visitor_country() : "US" );
	$home     = ( $payload && ! empty( $payload["home"] ) )
		? $payload["home"]
		: ( ( $payload && ! empty( $payload["domestic"] ) ) ? $payload["domestic"] : null );
	$intl     = array();
	if ( $payload && ! empty( $payload["international"] ) && is_array( $payload["international"] ) ) {
		foreach ( $payload["international"] as $block ) {
			if ( ! is_array( $block ) || empty( $block["groups"] ) ) {
				continue;
			}
			$code = isset( $block["country"] ) ? (string) $block["country"] : "";
			if ( $code === $home_code ) {
				continue;
			}
			$intl[] = $block;
		}
	}
	// A stored snapshot — even an empty or stale one — is enough to paint How
	// to see. Live TMDB (and writing every country into the offers table) used
	// to block buried-treasure pages for several seconds; cron refreshes that.
	$use_stored = (bool) $home || (bool) $intl || ( $payload && ! empty( $payload["complete"] ) );
	$home_link = "";
	$groups    = array();
	$home_name = function_exists( "abh_offers_country_name" )
		? abh_offers_country_name( $home_code )
		: $home_code;
	if ( $home ) {
		$home_link = isset( $home["link"] ) ? (string) $home["link"] : "";
		$groups    = isset( $home["groups"] ) ? $home["groups"] : array();
		if ( ! empty( $home["name"] ) ) {
			$home_name = (string) $home["name"];
		}
	} elseif ( ! $use_stored ) {
		$data = array();
		if ( $remote && function_exists( "abh_tmdb_watch_providers" ) ) {
			$data = abh_tmdb_watch_providers( $tmdb, $home_code );
		} else {
			$body = abh_tmdb_watch_body_get( $tmdb, false );
			if ( is_array( $body ) ) {
				$data = abh_tmdb_watch_providers_format_country( $body, $home_code );
			} else {
				$per = get_transient( "abh_tmdb_watch_{$tmdb}_{$home_code}" );
				if ( is_array( $per ) ) {
					$data = $per;
				}
			}
		}
		$home_link = ( ! empty( $data["link"] ) && is_string( $data["link"] ) ) ? $data["link"] : "";
		$groups    = isset( $data["groups"] ) ? $data["groups"] : array();
	}
	if ( $home_link === "" ) {
		$home_link = ( $payload && ! empty( $payload["attribution_url"] ) )
			? (string) $payload["attribution_url"]
			: abh_justwatch_search_url( $title, $year );
	}
	$offer_keys = array();
	if ( is_array( $offer ) ) {
		$offer_keys = $offer;
	} elseif ( is_string( $offer ) && $offer !== "" && $offer !== "disc" ) {
		$offer_keys = array( $offer );
	}
	$offer_keys = array_values( array_intersect( array_map( "sanitize_key", $offer_keys ), array_keys( abh_tmdb_watch_offer_labels() ) ) );
	if ( $offer_keys ) {
		$groups = abh_watch_groups_for_offer( $groups, $offer_keys );
		$kept   = array();
		foreach ( $intl as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$block["groups"] = abh_watch_groups_for_offer( isset( $block["groups"] ) ? $block["groups"] : array(), $offer_keys );
			if ( ! empty( $block["groups"] ) ) {
				$kept[] = $block;
			}
		}
		$intl = $kept;
	} elseif ( ! $intl && ! $use_stored ) {
		$intl = abh_justwatch_intl_from_tmdb( $tmdb, $home_code, $remote );
	}
	$intl_stream = abh_justwatch_keep_stream_abroad( $intl );
	$nowhere     = ! $groups && ! $intl;
	if ( $nowhere && ! $use_stored ) {
		$body = abh_tmdb_watch_body_get( $tmdb, $remote );
		if ( is_array( $body ) ) {
			$anywhere = false;
			foreach ( $body as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				foreach ( array_keys( abh_tmdb_watch_offer_labels() ) as $key ) {
					if ( ! empty( $row[ $key ] ) && is_array( $row[ $key ] ) ) {
						$anywhere = true;
						break 2;
					}
				}
			}
			$nowhere = ! $anywhere;
		}
	}
	$out = array(
		"tmdb"       => $tmdb,
		"payload"    => $payload,
		"home_code"  => $home_code,
		"groups"     => is_array( $groups ) ? $groups : array(),
		"intl"        => is_array( $intl ) ? $intl : array(),
		"intl_stream" => is_array( $intl_stream ) ? $intl_stream : array(),
		"home_link"   => $home_link,
		"home_name"  => $home_name,
		"nowhere"    => $nowhere,
		"offer_keys" => $offer_keys,
	);
	$memo[ $memo_key ] = $out;
	return $out;
}

function abh_justwatch_markup( $tmdb, $title = "", $year = "", $with_beyond = true, $heading = "", $offer = "" ) {
	$view = abh_justwatch_view( $tmdb, $title, $year, $offer, true );
	$tmdb = $view["tmdb"];
	if ( $tmdb === "" ) {
		return "";
	}
	$payload   = $view["payload"];
	$groups    = $view["groups"];
	$intl      = $view["intl"];
	$home_link = $view["home_link"];
	$home_name = $view["home_name"];
	$nowhere   = $view["nowhere"];
	if ( ! empty( $view["offer_keys"] ) && ! $groups && ! $intl ) {
		return "";
	}
	$show_heading = true;
	if ( $heading === false ) {
		$show_heading = false;
		$heading      = "Streaming";
	} elseif ( ! is_string( $heading ) || trim( $heading ) === "" ) {
		// Falls back to naming the film the same way the movie page's h1 does.
		$heading = "How to see";
		$heading_title = trim( (string) $title );
		if ( $heading_title !== "" ) {
			$heading_year = trim( (string) $year );
			$heading     .= " " . $heading_title . ( $heading_year !== "" ? " (" . $heading_year . ")" : "" );
		}
	}
	$html    = '<section class="abh-justwatch" aria-label="' . esc_attr( $heading ) . '">';
	if ( $show_heading ) {
		$html .= '<p class="abh-justwatch-title">' . esc_html( $heading ) . "</p>";
	}
	if ( $nowhere ) {
		// Listed nowhere at all, so name no country: "not in the United States"
		// would read as though the rest of the world had not been checked.
		$html .= '<p class="abh-justwatch-empty abh-justwatch-empty--anywhere">No subscription, rental, or purchase options listed in any country right now.</p>';
	} else {
		$html .= '<p class="abh-watch-country-name">' . esc_html( $home_name ) . "</p>";
		if ( ! $groups ) {
			$html .= '<p class="abh-justwatch-empty">No subscription, rental, or purchase options listed in ' . esc_html( $home_name ) . " right now.</p>";
		} else {
			$html .= abh_justwatch_render_groups( $groups, $home_link );
		}
	}
	if ( $intl ) {
		$label     = $groups ? "Also available internationally" : "Available internationally";
		// Name a country up front so "Streams abroad" matches what the panel
		// actually lists, instead of a closed picker under a US-only block.
		$preselect = (string) $intl[0]["country"];
		$menu_id   = "abh-watch-country-" . $tmdb;
		$label_id  = $menu_id . "-label";
		$chosen    = "";
		foreach ( $intl as $block ) {
			if ( $preselect !== "" && isset( $block["country"] ) && (string) $block["country"] === $preselect ) {
				$chosen = isset( $block["name"] ) ? (string) $block["name"] : $preselect;
			}
		}
		$html .= '<div class="abh-watch-intl">';
		$html .= '<p class="abh-watch-intl-label" id="' . esc_attr( $label_id ) . '">' . esc_html( $label ) . "</p>";
		// A <details> list, not a <select>: the OS paints a native option row, so
		// no stylesheet can turn one gold on hover. Every other dropdown here is
		// a <details> whose rows go gold on hover or focus, and this one now
		// matches them. It sits in the flow rather than absolutely positioned
		// because the watch card clips (overflow: hidden).
		$html .= '<details class="abh-watch-country-menu" id="' . esc_attr( $menu_id ) . '"' . ( $preselect !== "" ? ' data-country="' . esc_attr( $preselect ) . '"' : "" ) . ">";
		$html .= '<summary aria-labelledby="' . esc_attr( $label_id ) . '">' . esc_html( $chosen !== "" ? $chosen : "Choose a country" ) . "</summary>";
		$html .= '<ul class="abh-watch-country-options">';
		foreach ( $intl as $block ) {
			$code    = isset( $block["country"] ) ? (string) $block["country"] : "";
			$name    = isset( $block["name"] ) ? (string) $block["name"] : $code;
			$current = ( $code !== "" && $code === $preselect ) ? " is-current" : "";
			$html   .= '<li class="abh-watch-country-option' . $current . '"><button type="button" class="abh-watch-country-choice" data-country="' . esc_attr( $code ) . '">' . esc_html( $name ) . "</button></li>";
		}
		$html .= "</ul></details>";
		foreach ( $intl as $block ) {
			$html .= abh_justwatch_render_country( $block, false );
		}
		$html .= "</div>";
		$GLOBALS["abh_justwatch_intl_js"] = true;
	}
	$html .= '<p class="abh-justwatch-more">Source: <a href="' . esc_url( $home_link ) . '" target="_blank" rel="noopener noreferrer">JustWatch</a></p>';
	if ( $with_beyond && function_exists( 'abh_beyond_markup' ) ) {
		$beyond = ( $payload && isset( $payload['beyond'] ) && is_array( $payload['beyond'] ) )
			? $payload['beyond']
			: array();
		if ( ( ! $beyond || ! isset( $beyond['blocked'] ) ) && function_exists( 'abh_beyond_for_payload' ) ) {
			$beyond = abh_beyond_for_payload( $tmdb, $view['home_code'] );
		}
		$html .= abh_beyond_markup( $beyond );
	}
	$html .= "</section>";
	return $html;
}

add_action(
	"wp_footer",
	static function () {
		if ( empty( $GLOBALS["abh_justwatch_intl_js"] ) ) {
			return;
		}
		?>
<script>
(function () {
	function bind(root) {
		var menu = root.querySelector(".abh-watch-country-menu");
		if (!menu) {
			return;
		}
		// A film with nothing in the visitor's country lands here with a country
		// already picked (data-country), so the menu opens naming that country
		// rather than sending the reader back to a placeholder.
		var summary = menu.querySelector("summary");
		var placeholder = summary.textContent;
		var choices = menu.querySelectorAll(".abh-watch-country-choice");
		var panels = root.querySelectorAll(".abh-watch-country");
		function show(value, label) {
			menu.setAttribute("data-country", value);
			Array.prototype.forEach.call(panels, function (panel) {
				panel.hidden = !value || panel.getAttribute("data-country") !== value;
			});
			Array.prototype.forEach.call(choices, function (choice) {
				var on = !!value && choice.getAttribute("data-country") === value;
				choice.parentNode.classList.toggle("is-current", on);
				if (on) {
					choice.setAttribute("aria-current", "true");
				} else {
					choice.removeAttribute("aria-current");
				}
			});
			summary.textContent = label || placeholder;
		}
		root.classList.add("is-ready");
		Array.prototype.forEach.call(choices, function (choice) {
			choice.addEventListener("click", function () {
				show(choice.getAttribute("data-country"), choice.textContent);
				menu.open = false;
				// The row that was clicked folds away with the menu, so hand focus
				// back to the trigger instead of dropping it on the document.
				summary.focus();
			});
		});
		var chosen = menu.getAttribute("data-country") || "";
		var current = chosen ? menu.querySelector('.abh-watch-country-choice[data-country="' + chosen + '"]') : null;
		show(chosen, current ? current.textContent : "");
	}
	Array.prototype.forEach.call(document.querySelectorAll(".abh-watch-intl"), bind);
})();
</script>
		<?php
	},
	30
);
