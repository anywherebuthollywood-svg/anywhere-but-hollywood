<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_tmdb_api_key() {
	$key = get_option( "abh_tmdb_api_key", "" );
	return is_string( $key ) ? trim( $key ) : "";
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
	$url  = add_query_arg(
		array( "api_key" => abh_tmdb_api_key() ),
		"https://api.themoviedb.org/3/movie/{$tmdb}/watch/providers"
	);
	$res  = wp_remote_get(
		$url,
		array(
			"timeout" => 8,
			"headers" => array( "Accept" => "application/json" ),
		)
	);
	$out  = array(
		"link"     => "",
		"groups"   => array(),
		"country"  => $country,
	);
	if ( ! is_wp_error( $res ) && (int) wp_remote_retrieve_response_code( $res ) === 200 ) {
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		$row  = ( isset( $body["results"][ $country ] ) && is_array( $body["results"][ $country ] ) ) ? $body["results"][ $country ] : array();
		$out["link"] = isset( $row["link"] ) ? esc_url_raw( $row["link"] ) : "";
		$labels      = array(
			"flatrate" => "Stream",
			"free"     => "Free",
			"ads"      => "With Ads",
			"rent"     => "Rent",
			"buy"      => "Buy",
		);
		foreach ( $labels as $key => $label ) {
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
	}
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
	);
	return isset( $map[ $name ] ) ? $map[ $name ] : $name;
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

function abh_justwatch_markup( $tmdb, $title = "", $year = "" ) {
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	if ( $tmdb === "" ) {
		return "";
	}
	$data = abh_tmdb_watch_providers( $tmdb, "US" );
	$link = ( ! empty( $data["link"] ) && is_string( $data["link"] ) ) ? $data["link"] : abh_justwatch_search_url( $title, $year );
	$html = '<section class="abh-justwatch" aria-label="Streaming options">';
	$html .= '<p class="abh-justwatch-title">Where to watch</p>';
	if ( empty( $data["groups"] ) ) {
		$html .= '<p class="abh-justwatch-empty">No US streaming, rental, or purchase options listed right now.</p>';
	} else {
		foreach ( $data["groups"] as $group ) {
			$html .= '<div class="abh-watch-group">';
			$html .= '<p class="abh-watch-label">' . esc_html( $group["label"] ) . "</p>";
			$html .= '<div class="abh-watch-providers">';
			foreach ( $group["providers"] as $provider ) {
				$full  = $provider["name"];
				$short = abh_watch_provider_short_name( $full );
				$html .= '<a class="abh-watch-provider" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $full ) . '">';
				if ( $provider["logo"] !== "" ) {
					$html .= '<img src="' . esc_url( $provider["logo"] ) . '" alt="" width="36" height="36" loading="lazy" />';
				}
				$html .= '<span>' . esc_html( $short ) . "</span>";
				$html .= "</a>";
			}
			$html .= "</div></div>";
		}
	}
	$html .= '<p class="abh-justwatch-more">Source: <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">JustWatch</a></p>';
	$html .= "</section>";
	return $html;
}
