<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

/**
 * The key from the first UPCMDB row on Settings → Writeup drafts, which may be
 * the primary database or a backup, depending on the saved order.
 */
function abh_upcmdb_api_key() {
	$key = function_exists( "abh_physical_catalog_field" ) ? abh_physical_catalog_field( "upcmdb", "key" ) : "";
	$key = is_string( $key ) ? trim( $key ) : "";
	return strlen( $key ) >= 8 ? $key : "";
}

function abh_upcmdb_ready() {
	return abh_upcmdb_api_key() !== "";
}

function abh_upcmdb_imdb_id( $value ) {
	$value = strtolower( trim( (string) $value ) );
	if ( $value === "" ) {
		return "";
	}
	if ( preg_match( "/^tt[0-9]{5,}$/", $value ) ) {
		return $value;
	}
	if ( preg_match( "/^[0-9]{5,}$/", $value ) ) {
		return "tt" . $value;
	}
	return "";
}

function abh_upcmdb_request( $path, $query = array() ) {
	$key = abh_upcmdb_api_key();
	if ( $key === "" ) {
		return new WP_Error( "abh_upcmdb_key", "Add a UPCMDB API key under Settings → Writeup drafts." );
	}
	$url = "https://us-central1-upcmdb-cbae5.cloudfunctions.net/api/" . ltrim( (string) $path, "/" );
	if ( $query ) {
		$url = add_query_arg( $query, $url );
	}
	$response = wp_remote_get(
		$url,
		array(
			"timeout" => 20,
			"headers" => array(
				"x-api-key" => $key,
				"Accept"    => "application/json",
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( "abh_upcmdb_http", "UPCMDB could not be reached. " . $response->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code === 404 ) {
		return array();
	}
	if ( $code === 401 || $code === 403 ) {
		$msg = "UPCMDB did not accept the API key.";
		if ( is_array( $data ) && ! empty( $data["message"] ) ) {
			$msg = (string) $data["message"];
		}
		return new WP_Error( "abh_upcmdb_auth", $msg );
	}
	if ( $code === 429 ) {
		return new WP_Error( "abh_upcmdb_quota", "UPCMDB monthly request limit reached." );
	}
	if ( $code < 200 || $code >= 300 ) {
		$msg = "UPCMDB request failed.";
		if ( is_array( $data ) && ! empty( $data["message"] ) ) {
			$msg = (string) $data["message"];
		}
		return new WP_Error( "abh_upcmdb_http", $msg );
	}
	return is_array( $data ) ? $data : array();
}

function abh_upcmdb_records( $data ) {
	if ( ! is_array( $data ) ) {
		return array();
	}
	foreach ( array( "results", "records", "data", "items", "editions" ) as $key ) {
		if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
			return abh_upcmdb_records( $data[ $key ] );
		}
	}
	if ( isset( $data["upc"] ) || isset( $data["title"] ) || isset( $data["format"] ) ) {
		return array( $data );
	}
	if ( $data && array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
		$out = array();
		foreach ( $data as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}
	return array();
}

function abh_upcmdb_map_format( $value ) {
	$key = sanitize_key( (string) $value );
	$map = array(
		"uhd"        => "uhd",
		"4k"         => "uhd",
		"4k-uhd"     => "uhd",
		"4kuhd"      => "uhd",
		"ultra-hd"   => "uhd",
		"ultra-hdd"  => "uhd",
		"blu-ray"    => "blu-ray",
		"bluray"     => "blu-ray",
		"bd"         => "blu-ray",
		"dvd"        => "dvd",
		"dvd-video"  => "dvd",
		"vhs"        => "vhs",
		"betamax"    => "betamax",
		"laserdisc"  => "laserdisc",
		"laser-disc" => "laserdisc",
	);
	if ( isset( $map[ $key ] ) ) {
		return $map[ $key ];
	}
	$raw = strtolower( (string) $value );
	if ( preg_match( "/\b(4k|uhd|ultra\s*hd)\b/", $raw ) ) {
		return "uhd";
	}
	if ( preg_match( "/\bbetamax\b/", $raw ) ) {
		return "betamax";
	}
	if ( preg_match( "/\blaser\s*disc\b|\blaserdisc\b/", $raw ) ) {
		return "laserdisc";
	}
	if ( preg_match( "/\bblu[\s-]?ray\b/", $raw ) ) {
		return "blu-ray";
	}
	if ( preg_match( "/\bvhs\b/", $raw ) ) {
		return "vhs";
	}
	if ( preg_match( "/\bdvd\b/", $raw ) ) {
		return "dvd";
	}
	return "";
}

function abh_upcmdb_region_from_record( $row ) {
	if ( ! is_array( $row ) ) {
		return "";
	}
	if ( ! empty( $row["region"] ) ) {
		return trim( (string) $row["region"] );
	}
	$text = implode(
		" ",
		array_filter(
			array(
				isset( $row["playback"] ) ? (string) $row["playback"] : "",
				isset( $row["resolution"] ) ? (string) $row["resolution"] : "",
				isset( $row["videoSpecs"] ) ? (string) $row["videoSpecs"] : "",
			)
		)
	);
	$text = preg_replace( "/\([^)]*untested[^)]*\)/i", "", $text );
	if ( preg_match( "/region\s*free/i", $text ) ) {
		return "free";
	}
	if ( preg_match( "/region\s*([0-8])\b/i", $text, $match ) ) {
		return $match[1];
	}
	if ( preg_match( "/region\s*([ABC](?:\s*,\s*[ABC]){0,2})/i", $text, $match ) ) {
		$letters = strtoupper( preg_replace( "/[^ABC]/", "", $match[1] ) );
		$unique  = implode( "", array_unique( str_split( $letters ) ) );
		if ( $unique === "ABC" ) {
			return "ABC";
		}
		if ( $unique !== "" ) {
			return $unique[0];
		}
	}
	if ( preg_match( "/\bntsc\b/i", $text ) ) {
		return "ntsc";
	}
	if ( preg_match( "/\bpal\b/i", $text ) ) {
		return "pal";
	}
	return "";
}

/**
 * The film's own year, as a four-digit string, or "" when the facts do not
 * carry one.
 *
 * The year is what lets a title search name one film rather than every film
 * that shares its title: without it, a search for "Resident Evil" hands back the
 * 2002 film's discs for a 2026 release.
 *
 * @param array $facts
 * @return string
 */
function abh_upcmdb_film_year( $facts ) {
	$year = isset( $facts["year"] ) ? preg_replace( "/\D/", "", (string) $facts["year"] ) : "";
	return preg_match( "/^\d{4}$/", $year ) ? $year : "";
}

/**
 * The film a UPCMDB record names, as imdb -> id and year -> film year.
 *
 * Every record carries the film's imdbID. Its altYear is the film's own year,
 * which is why a 2023 box set of a 2002 film reads year=2023, altYear=2002: the
 * "year" field is the edition's, not the film's. A record that does not say, or
 * carries an id the plugin does not trust, answers "" so the caller keeps it.
 *
 * @param array $row
 * @return array{imdb:string,year:string}
 */
function abh_upcmdb_record_film( $row ) {
	if ( ! is_array( $row ) ) {
		return array( "imdb" => "", "year" => "" );
	}
	$imdb = "";
	if ( ! empty( $row["imdbID"] ) && function_exists( "abh_upcmdb_imdb_id" ) ) {
		$imdb = abh_upcmdb_imdb_id( $row["imdbID"] );
	}
	$year = "";
	if ( ! empty( $row["altYear"] ) ) {
		$digits = preg_replace( "/\D/", "", (string) $row["altYear"] );
		if ( preg_match( "/^\d{4}$/", $digits ) ) {
			$year = $digits;
		}
	}
	return array( "imdb" => $imdb, "year" => $year );
}

/**
 * Whether a record belongs to the film being searched, not an earlier film that
 * shares its title.
 *
 * A record is dropped only when it names the film and the facts disagree with
 * it: a matching IMDb id wins, and otherwise a year more than a year away is a
 * different film. A record that names neither is kept, so a catalog entry that
 * does not state its film is never hidden.
 *
 * @param array $row
 * @param array $facts
 * @return bool
 */
function abh_upcmdb_record_matches_film( $row, $facts ) {
	$facts = is_array( $facts ) ? $facts : array();
	$film  = abh_upcmdb_record_film( $row );
	$want  = ! empty( $facts["imdb"] ) && function_exists( "abh_upcmdb_imdb_id" ) ? abh_upcmdb_imdb_id( $facts["imdb"] ) : "";
	if ( $want !== "" && $film["imdb"] !== "" && $want !== $film["imdb"] ) {
		return false;
	}
	$year = abh_upcmdb_film_year( $facts );
	if ( $year !== "" && $film["year"] !== "" && abs( (int) $year - (int) $film["year"] ) > 1 ) {
		return false;
	}
	return true;
}

function abh_upcmdb_record_to_fields( $row, $facts ) {
	if ( ! is_array( $row ) || ! abh_upcmdb_record_matches_film( $row, $facts ) ) {
		return null;
	}
	$title = isset( $row["title"] ) ? (string) $row["title"] : "";
	$blob = implode(
		" ",
		array_filter(
			array(
				$title,
				isset( $row["format"] ) ? (string) $row["format"] : "",
				isset( $row["special_features"] ) ? (string) $row["special_features"] : "",
				isset( $row["edition"] ) ? (string) $row["edition"] : "",
				isset( $row["discs"] ) ? (string) $row["discs"] : "",
				isset( $row["playback"] ) ? (string) $row["playback"] : "",
			)
		)
	);
	$format = abh_upcmdb_map_format( isset( $row["format"] ) ? $row["format"] : "" );
	if ( $format === "" ) {
		$format = abh_upcmdb_map_format( $blob );
	}
	$label = "";
	foreach ( array( "publisher", "label", "studio", "brand" ) as $key ) {
		if ( ! empty( $row[ $key ] ) ) {
			$label = trim( (string) $row[ $key ] );
			break;
		}
	}
	$film_year = isset( $facts["year"] ) ? (string) $facts["year"] : "";
	$year      = "";
	foreach ( array( "release_year", "edition_year", "street_year" ) as $key ) {
		if ( empty( $row[ $key ] ) || ! preg_match( "/^(19[5-9]\d|20[0-3]\d)$/", (string) $row[ $key ] ) ) {
			continue;
		}
		// The record's own year is the edition's, but a database that files a
		// 1962 film's Blu-ray under 1962 has filed the film's year, and no
		// Blu-ray shipped then: what the format forbids is not a release date.
		if ( function_exists( "abh_edition_year_plausible" ) && ! abh_edition_year_plausible( (string) $row[ $key ], $format ) ) {
			continue;
		}
		$year = (string) $row[ $key ];
		break;
	}
	if ( $year === "" && $blob !== "" && preg_match_all( "/\b(19[5-9]\d|20[0-3]\d)\b/", $blob, $match ) ) {
		$found = array();
		foreach ( $match[1] as $candidate ) {
			if ( $candidate === $film_year ) {
				continue;
			}
			// The record's words carry the film's year as readily as the disc's,
			// so a year the format could not have shipped in is dropped here too.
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
	foreach ( array( "upc", "ean", "gtin", "id" ) as $key ) {
		$digits = preg_replace( "/\D/", "", isset( $row[ $key ] ) ? (string) $row[ $key ] : "" );
		if ( $digits !== "" && in_array( strlen( $digits ), array( 8, 12, 13, 14 ), true ) ) {
			$upc = $digits;
			break;
		}
	}
	$fields = array(
		"format"  => $format,
		"label"   => $label,
		"year"    => $year,
		"country" => isset( $row["country"] ) ? (string) $row["country"] : "",
		"region"  => abh_upcmdb_region_from_record( $row ),
		"upc"     => $upc,
		"discs"   => isset( $row["discs"] ) ? (string) $row["discs"] : "",
		"set"     => function_exists( "abh_disc_set_from_product" )
			? abh_disc_set_from_product( $title, $title . " " . $blob, $facts )
			: "",
	);
	if ( function_exists( "abh_claude_sanitize_edition_row" ) ) {
		return abh_claude_sanitize_edition_row( $fields );
	}
	return function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
}

function abh_upcmdb_prompt_prefers( $row, $prompt ) {
	$prompt = strtolower( trim( (string) $prompt ) );
	if ( $prompt === "" || ! is_array( $row ) ) {
		return 0;
	}
	$hay = strtolower(
		implode(
			" ",
			array(
				isset( $row["publisher"] ) ? (string) $row["publisher"] : "",
				isset( $row["format"] ) ? (string) $row["format"] : "",
				isset( $row["special_features"] ) ? (string) $row["special_features"] : "",
				isset( $row["title"] ) ? (string) $row["title"] : "",
			)
		)
	);
	$score = 0;
	foreach ( preg_split( "/\s+/", $prompt ) as $word ) {
		$word = trim( $word, ".,;:\"'" );
		if ( strlen( $word ) < 4 ) {
			continue;
		}
		if ( strpos( $hay, $word ) !== false ) {
			$score++;
		}
	}
	return $score;
}

function abh_upcmdb_merge_records( $have, $more ) {
	$seen = array();
	$out  = array();
	foreach ( array_merge( (array) $have, (array) $more ) as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$upc = preg_replace( "/\D/", "", isset( $row["upc"] ) ? (string) $row["upc"] : "" );
		$key = $upc !== ""
			? "u:" . $upc
			: "t:" . strtolower( ( isset( $row["format"] ) ? (string) $row["format"] : "" ) . "|" . ( isset( $row["publisher"] ) ? (string) $row["publisher"] : "" ) . "|" . ( isset( $row["title"] ) ? (string) $row["title"] : "" ) );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$out[]        = $row;
	}
	return $out;
}

function abh_upcmdb_records_have_hd( $rows, $facts ) {
	foreach ( (array) $rows as $row ) {
		$fields = abh_upcmdb_record_to_fields( $row, $facts );
		if ( $fields && in_array( $fields["format"], array( "blu-ray", "uhd" ), true ) ) {
			return true;
		}
	}
	return false;
}

function abh_upcmdb_search_editions( $facts, $prompt = "", $imdb_only = false ) {
	if ( ! abh_upcmdb_ready() ) {
		return new WP_Error( "abh_upcmdb_key", "Add a UPCMDB API key under Settings → Writeup drafts." );
	}
	$facts  = is_array( $facts ) ? $facts : array();
	$prompt = trim( (string) $prompt );
	$rows   = array();
	$imdb   = abh_upcmdb_imdb_id( isset( $facts["imdb"] ) ? $facts["imdb"] : "" );
	if ( $imdb !== "" ) {
		$data = abh_upcmdb_request( "v1/lookup/imdb/" . rawurlencode( $imdb ) );
		if ( is_wp_error( $data ) && $data->get_error_code() !== "abh_upcmdb_http" ) {
			return $data;
		}
		if ( ! is_wp_error( $data ) ) {
			$rows = abh_upcmdb_records( $data );
		}
	}
	$searches = array();
	if ( ! $imdb_only && ! empty( $facts["title"] ) ) {
		$searches[] = (string) $facts["title"];
	}
	if ( ! $imdb_only && ! empty( $facts["original_title"] ) && ! in_array( (string) $facts["original_title"], $searches, true ) ) {
		$searches[] = (string) $facts["original_title"];
	}
	$have_hd = abh_upcmdb_records_have_hd( $rows, $facts );
	if ( ! $imdb_only && ( ! $rows || ! $have_hd || count( $rows ) < 3 ) ) {
		$years = array();
		if ( ! empty( $facts["year"] ) && preg_match( "/^\d{4}$/", (string) $facts["year"] ) ) {
			$years[] = (string) $facts["year"];
			$title   = isset( $facts["title"] ) ? (string) $facts["title"] : "";
			if ( function_exists( "abh_upcitemdb_is_short_title" ) && abh_upcitemdb_is_short_title( $title ) ) {
				$n = (int) $facts["year"];
				$years[] = (string) ( $n + 1 );
				$years[] = (string) ( $n - 1 );
			}
		} else {
			$years[] = "";
		}
		foreach ( $searches as $title ) {
			foreach ( $years as $year ) {
				$query = array(
					"title" => $title,
				);
				if ( $year !== "" ) {
					$query["year"] = $year;
				}
				$data = abh_upcmdb_request( "v1/search", $query );
				if ( is_wp_error( $data ) ) {
					if ( $rows ) {
						break 2;
					}
					return $data;
				}
				$rows = abh_upcmdb_merge_records( $rows, abh_upcmdb_records( $data ) );
				if ( abh_upcmdb_records_have_hd( $rows, $facts ) && count( $rows ) >= 3 ) {
					break 2;
				}
			}
		}
	}
	if ( ! $rows ) {
		return array();
	}
	if ( $prompt !== "" ) {
		usort(
			$rows,
			function ( $a, $b ) use ( $prompt ) {
				return abh_upcmdb_prompt_prefers( $b, $prompt ) - abh_upcmdb_prompt_prefers( $a, $prompt );
			}
		);
	}
	$seen  = array();
	$count = array();
	$out   = array();
	foreach ( $rows as $row ) {
		$fields = abh_upcmdb_record_to_fields( $row, $facts );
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
		// Which catalog answered rides with the row, so an edition added from
		// this database still says so later. UPCMDB is an API rather than a
		// shop, so there is no page to link: the name is the whole receipt.
		$fields["provider"] = "upcmdb";
		$out[]            = $fields;
		if ( count( $out ) >= 8 ) {
			break;
		}
	}
	return $out;
}
