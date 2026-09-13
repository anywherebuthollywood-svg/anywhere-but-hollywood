<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_tmdb_api_key() {
	$key = get_option( "abh_tmdb_api_key", "" );
	return is_string( $key ) ? trim( $key ) : "";
}

function abh_library_current_entry_id() {
	$entry = get_query_var( "entry" );
	if ( $entry === "" && class_exists( "FrmAppHelper" ) ) {
		$entry = FrmAppHelper::simple_get( "entry", "sanitize_title" );
	}
	if ( $entry === "" && ! empty( $_SERVER["REQUEST_URI"] ) && preg_match( "#/entry/([^/]+)#", $_SERVER["REQUEST_URI"], $m ) ) {
		$entry = rawurldecode( $m[1] );
	}
	if ( $entry === "" ) {
		return 0;
	}
	if ( is_numeric( $entry ) ) {
		return (int) $entry;
	}
	if ( class_exists( "FrmDb" ) ) {
		$id = FrmDb::get_var( "frm_items", array( "item_key" => $entry ), "id" );
		return (int) $id;
	}
	return 0;
}

function abh_entry_tmdb_id( $entry_id ) {
	$entry_id = (int) $entry_id;
	if ( $entry_id < 1 || ! class_exists( "FrmEntryMeta" ) ) {
		return "";
	}
	$tmdb = FrmEntryMeta::get_entry_meta_by_field( $entry_id, abh_frm_field_id( "n64z" ) );
	$tmdb = is_string( $tmdb ) ? trim( $tmdb ) : "";
	if ( preg_match( "/^[0-9]+$/", $tmdb ) ) {
		return $tmdb;
	}
	$url = FrmEntryMeta::get_entry_meta_by_field( $entry_id, abh_frm_field_id( "zl6lj2" ) );
	return abh_tmdb_from_movie_path( is_string( $url ) ? $url : "" );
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
			"ads"      => "Free with ads",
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
					"name" => $name,
					"logo" => $logo !== "" ? "https://image.tmdb.org/t/p/w92/" . $logo : "",
				);
			}
			if ( $providers ) {
				$out["groups"][] = array(
					"label"     => $label,
					"providers" => $providers,
				);
			}
		}
	}
	set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

function abh_justwatch_markup( $tmdb, $title = "" ) {
	$tmdb = preg_match( "/^[0-9]+$/", (string) $tmdb ) ? (string) $tmdb : "";
	if ( $tmdb === "" ) {
		return "";
	}
	$data = abh_tmdb_watch_providers( $tmdb, "US" );
	$link = $data["link"] !== "" ? $data["link"] : "https://www.justwatch.com/us/search?q=" . rawurlencode( $title );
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
				$html .= '<a class="abh-watch-provider" href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">';
				if ( $provider["logo"] !== "" ) {
					$html .= '<img src="' . esc_url( $provider["logo"] ) . '" alt="" width="46" height="46" loading="lazy" />';
				}
				$html .= '<span>' . esc_html( $provider["name"] ) . "</span>";
				$html .= "</a>";
			}
			$html .= "</div></div>";
		}
	}
	$html .= '<p class="abh-justwatch-more">Source: <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">JustWatch</a></p>';
	$html .= "</section>";
	return $html;
}

function abh_library_justwatch_section() {
	$entry_id = abh_library_current_entry_id();
	if ( $entry_id < 1 ) {
		return "";
	}
	$tmdb  = abh_entry_tmdb_id( $entry_id );
	$title = "";
	if ( class_exists( "FrmEntryMeta" ) ) {
		$title = FrmEntryMeta::get_entry_meta_by_field( $entry_id, abh_frm_field_id( "tzsf2" ) );
		$title = is_string( $title ) ? trim( $title ) : "";
	}
	return abh_justwatch_markup( $tmdb, $title );
}
