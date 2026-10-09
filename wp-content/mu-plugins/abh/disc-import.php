<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_fb_label_names() {
	return array(
		"Vinegar Syndrome",
		"Scream Factory",
		"Shout Factory",
		"Media Home Entertainment",
		"Kino Lorber",
		"Twilight Time",
		"Anchor Bay",
		"Image Entertainment",
		"Second Sight",
		"88 Films",
		"Code Red",
		"Arrow Video",
		"Arrow",
		"Criterion",
		"Indicator",
		"Eureka",
		"Severin",
		"Synapse",
		"Radiance",
		"Umbrella",
		"Imprint",
		"Warner",
		"Disney",
		"Universal",
		"Paramount",
		"Sony",
		"MGM",
		"Cannon",
	);
}

function abh_fb_physical_text_from_comment( $message ) {
	$message = html_entity_decode( (string) $message, ENT_QUOTES, "UTF-8" );
	$message = trim( preg_replace( "/[ \t]+/", " ", $message ) );
	if ( $message === "" ) {
		return "";
	}
	if ( preg_match( "/Physical media\\s*:\\s*([\\s\\S]+)/i", $message, $m ) ) {
		return trim( $m[1] );
	}
	if ( preg_match( "/VIEWING OPTIONS\\s*([\\s\\S]+)/i", $message, $m ) ) {
		$text = trim( $m[1] );
		$text = preg_replace( "/^Streaming\\s*:[\\s\\S]*?(?=\\n\\s*\\n|Physical media\\s*:|\\z)/im", "", $text );
		$text = preg_replace( "/^Streaming\\s*:.*$/im", "", $text );
		return trim( $text );
	}
	if ( preg_match( "/\\b(DVD|Blu-?ray|4K|UHD|VHS|Laser\\s*Disc)\\b/i", $message ) ) {
		return $message;
	}
	return "";
}

function abh_fb_physical_chunks( $text ) {
	$text = str_replace( "\r\n", "\n", (string) $text );
	$bits = preg_split( "/\\n+(?=\\d{4},)/", $text );
	$out  = array();
	foreach ( $bits as $bit ) {
		$bit = trim( $bit );
		if ( $bit === "" ) {
			continue;
		}
		$parts = preg_split( "/(?<=[.!?])\\s+(?=[A-Z0-9])/", $bit );
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( $part !== "" ) {
				$out[] = $part;
			}
		}
	}
	return $out;
}

function abh_fb_format_negated( $text, $format ) {
	$words = array(
		"uhd"       => "4k|uhd",
		"blu-ray"   => "blu-?rays?",
		"dvd"       => "dvds?",
		"vhs"       => "vhs",
		"betamax"   => "betamax|beta",
		"laserdisc" => "laser\\s*discs?",
	);
	if ( ! isset( $words[ $format ] ) ) {
		return false;
	}
	$w = $words[ $format ];
	return (bool) preg_match( "/\\b(no|never|not|none)\\b.{0,90}\\b(" . $w . ")\\b/i", $text );
}

function abh_fb_formats_in_text( $text ) {
	if ( preg_match( "/4K\\s*UHD|UHD\\s*4K|\\bUHD\\b/i", $text ) ) {
		return array( "uhd" );
	}
	$out = array();
	if ( preg_match( "/blu-?ray/i", $text ) ) {
		$out[] = "blu-ray";
	}
	if ( preg_match( "/\\bDVD\\b/i", $text ) ) {
		$out[] = "dvd";
	}
	if ( preg_match( "/\\bVHS\\b/i", $text ) ) {
		$out[] = "vhs";
	}
	if ( preg_match( "/\\bBetamax\\b|\\bBeta\\b/i", $text ) ) {
		$out[] = "betamax";
	}
	if ( preg_match( "/laser\\s*disc|\\bLD\\b/i", $text ) ) {
		$out[] = "laserdisc";
	}
	return $out;
}

function abh_fb_guess_country( $text ) {
	if ( preg_match( "/\\bin Japan\\b|\\bJapanese\\b/i", $text ) ) {
		return "Japan";
	}
	if ( preg_match( "/\\bin Germany\\b|\\bGerman\\b/i", $text ) ) {
		return "Germany";
	}
	if ( preg_match( "/\\bin (the )?UK\\b|\\bUnited Kingdom\\b|\\bBritain\\b|\\bBritish\\b|\\bUK\\b/i", $text ) ) {
		return "United Kingdom";
	}
	if ( preg_match( "/\\bUnited States\\b|\\bU\\.S\\.A?\\.?\\b|\\bUS\\b|\\bAmerican\\b|\\bdomestically\\b/i", $text ) ) {
		return "United States";
	}
	if ( preg_match( "/\\bFrance\\b|\\bFrench\\b/i", $text ) ) {
		return "France";
	}
	if ( preg_match( "/\\bAustralia\\b|\\bAustralian\\b/i", $text ) ) {
		return "Australia";
	}
	if ( preg_match( "/\\bCanada\\b/i", $text ) ) {
		return "Canada";
	}
	return "";
}

function abh_fb_guess_region( $text ) {
	if ( preg_match( "/region[- ]free/i", $text ) ) {
		return "free";
	}
	if ( preg_match( "/\\bNTSC\\b/i", $text ) ) {
		return "ntsc";
	}
	if ( preg_match( "/\\bPAL\\b/i", $text ) ) {
		return "pal";
	}
	if ( preg_match( "/Region\\s*(ABC|[ABC]|[0-6])/i", $text, $m ) ) {
		return function_exists( "abh_disc_match_region" ) ? abh_disc_match_region( $m[1] ) : "";
	}
	return "";
}

function abh_fb_guess_label( $text ) {
	foreach ( abh_fb_label_names() as $label ) {
		if ( stripos( $text, $label ) !== false ) {
			if ( function_exists( "mb_substr" ) ) {
				return mb_substr( $label, 0, function_exists( "abh_disc_label_max" ) ? abh_disc_label_max() : 40 );
			}
			return substr( $label, 0, 40 );
		}
	}
	if ( preg_match( "/\\bfrom\\s+((?:[A-Z][A-Za-z0-9'&.-]+(?:\\s+[A-Z][A-Za-z0-9'&.-]+){0,4}))/", $text, $m ) ) {
		return trim( $m[1] );
	}
	return "";
}

function abh_fb_guess_year( $text ) {
	if ( preg_match( "/\\b(19[5-9]\\d|20[0-2]\\d)\\b/", $text, $m ) ) {
		return $m[1];
	}
	return "";
}

function abh_fb_guess_edition( $text ) {
	if ( preg_match( "/\\(([^)]{3,80})\\)/", $text, $m ) ) {
		return trim( $m[1] );
	}
	if ( preg_match( "/limited edition[^.,]{0,40}/i", $text, $m ) ) {
		return trim( $m[0] );
	}
	if ( preg_match( "/steelbook/i", $text ) ) {
		return "Steelbook";
	}
	if ( preg_match( "/slipcover/i", $text ) ) {
		return "Slipcover";
	}
	if ( preg_match( "/box set/i", $text ) ) {
		return "Box set";
	}
	if ( preg_match( "/non-anamorphic/i", $text ) ) {
		return "Non-anamorphic";
	}
	return "";
}

function abh_fb_parse_physical_editions( $text ) {
	$editions = array();
	$seen     = array();
	foreach ( abh_fb_physical_chunks( $text ) as $chunk ) {
		$pieces = preg_split( "/\\s+while\\s+|;\\s+|\\s+and\\s+/i", $chunk );
		$shared_label = abh_fb_guess_label( $chunk );
		foreach ( $pieces as $piece ) {
			$piece = trim( $piece );
			if ( $shared_label !== "" && abh_fb_guess_label( $piece ) === "" ) {
				$piece .= " " . $shared_label;
			}
			$formats = abh_fb_formats_in_text( $piece );
			if ( ! $formats ) {
				continue;
			}
			foreach ( $formats as $format ) {
				if ( abh_fb_format_negated( $piece, $format ) || abh_fb_format_negated( $chunk, $format ) ) {
					continue;
				}
				$fields = array(
					"format"  => $format,
					"country" => abh_fb_guess_country( $piece ),
					"region"  => abh_fb_guess_region( $piece ),
					"label"   => abh_fb_guess_label( $piece ),
					"year"    => abh_fb_guess_year( $piece ),
					"upc"     => "",
				);
				$key = strtolower( $fields["format"] . "|" . $fields["country"] . "|" . $fields["label"] . "|" . $fields["year"] );
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ]     = true;
				$editions[]       = $fields;
			}
		}
	}
	if ( function_exists( "abh_editions_prefer_richer" ) ) {
		return abh_editions_prefer_richer( $editions );
	}
	return $editions;
}

function abh_fb_staff_comment_message( $fb_post ) {
	$comments = array();
	if ( ! empty( $fb_post["comments"]["data"] ) && is_array( $fb_post["comments"]["data"] ) ) {
		$comments = $fb_post["comments"]["data"];
	} elseif ( ! empty( $fb_post["id"] ) ) {
		$token = abh_fb_page_token();
		if ( $token === "" ) {
			return "";
		}
		$url  = add_query_arg(
			array(
				"fields"       => "created_time,from{id,name},message",
				"order"        => "chronological",
				"filter"       => "stream",
				"limit"        => 8,
				"access_token" => $token,
			),
			"https://graph.facebook.com/v19.0/" . rawurlencode( (string) $fb_post["id"] ) . "/comments"
		);
		$body = abh_fb_graph_get( $url );
		if ( ! is_wp_error( $body ) && ! empty( $body["data"] ) && is_array( $body["data"] ) ) {
			$comments = $body["data"];
		}
	}
	if ( ! $comments ) {
		return "";
	}
	$page = abh_fb_page_id();
	if ( $page !== "" ) {
		foreach ( $comments as $comment ) {
			$from = isset( $comment["from"]["id"] ) ? (string) $comment["from"]["id"] : "";
			$msg  = isset( $comment["message"] ) ? trim( (string) $comment["message"] ) : "";
			if ( $msg !== "" && $from === $page ) {
				return $msg;
			}
		}
	}
	foreach ( $comments as $comment ) {
		$msg = isset( $comment["message"] ) ? trim( (string) $comment["message"] ) : "";
		if ( $msg !== "" ) {
			return $msg;
		}
	}
	return "";
}

function abh_apply_physical_notes( $movie_id, $text, $source = "staff", $parse_editions = true ) {
	$movie_id = (int) $movie_id;
	$text     = is_string( $text ) ? trim( wp_unslash( $text ) ) : "";
	$text     = sanitize_textarea_field( $text );
	if ( $movie_id < 1 ) {
		return array(
			"notes" => false,
			"added" => 0,
		);
	}
	// Staff notes are saved as typed, including JustWatch or other links.
	// Facebook-import still uses the inbound comment parser.
	if ( $text !== "" && $source !== "staff" && function_exists( "abh_fb_physical_text_from_comment" ) ) {
		$extracted = abh_fb_physical_text_from_comment( $text );
		if ( $extracted !== "" ) {
			$text = $extracted;
		}
	}
	if ( function_exists( "abh_fb_normalize_comment_notes" ) ) {
		$text = abh_fb_normalize_comment_notes( $text );
	}
	update_post_meta( $movie_id, "abh_fb_physical_notes", $text );
	if ( $text === "" ) {
		return array(
			"notes" => false,
			"added" => 0,
		);
	}
	if ( ! $parse_editions || ( function_exists( "abh_writeup_is_unpublished" ) && abh_writeup_is_unpublished( $movie_id ) ) ) {
		return array(
			"notes" => true,
			"added" => 0,
		);
	}
	$source = sanitize_key( (string) $source );
	if ( $source === "" ) {
		$source = "staff";
	}
	$author = 0;
	if ( function_exists( "abh_fb_staff_user_id" ) ) {
		$author = (int) abh_fb_staff_user_id();
	}
	if ( $author < 1 ) {
		$author = get_current_user_id();
	}
	if ( $author < 1 ) {
		$admins = get_users(
			array(
				"role"   => "administrator",
				"number" => 1,
				"fields" => "ID",
			)
		);
		if ( $admins ) {
			$author = (int) $admins[0];
		}
	}
	$added  = 0;
	$wanted = array();
	if ( function_exists( "abh_fb_parse_physical_editions" ) && function_exists( "abh_add_edition" ) ) {
		$wanted = abh_fb_parse_physical_editions( $text );
		foreach ( $wanted as $fields ) {
			$merged_id = abh_physical_merge_parsed_edition( $movie_id, $fields );
			if ( $merged_id ) {
				continue;
			}
			$id = abh_add_edition(
				$movie_id,
				$fields,
				array(
					"author" => $author,
					"source" => $source,
				)
			);
			if ( $id ) {
				$added++;
			}
		}
	}
	if ( function_exists( "abh_collapse_edition_duplicates" ) ) {
		abh_collapse_edition_duplicates( $movie_id );
	}
	return array(
		"notes" => true,
		"added" => $added,
	);
}

/**
 * Fill a same-format edition from the viewing-options text instead of adding a second row.
 * Same label, or a stored row that has no label yet.
 *
 * @param int   $movie_id Movie post ID.
 * @param array $fields   Parsed edition fields.
 * @return int Disc ID that was updated, or 0.
 */
function abh_physical_merge_parsed_edition( $movie_id, $fields ) {
	if ( ! function_exists( "abh_edition_list" ) || ! function_exists( "abh_disc_sanitize_fields" ) || ! function_exists( "abh_edition_merge_fields" ) ) {
		return 0;
	}
	$fields = abh_disc_sanitize_fields( $fields );
	if ( $fields["format"] === "" ) {
		return 0;
	}
	$want_label = function_exists( "abh_edition_norm_label" ) ? abh_edition_norm_label( $fields["label"] ) : strtolower( (string) $fields["label"] );
	foreach ( abh_edition_list( $movie_id ) as $disc ) {
		$have = abh_edition_fields_from_post( $disc->ID );
		if ( $have["format"] !== $fields["format"] ) {
			continue;
		}
		$have_label = function_exists( "abh_edition_norm_label" ) ? abh_edition_norm_label( $have["label"] ) : strtolower( (string) $have["label"] );
		if ( $have_label !== "" && $want_label !== "" && $have_label !== $want_label ) {
			continue;
		}
		$merged = abh_edition_merge_fields( $have, $fields );
		if ( function_exists( "abh_edition_fields_equal" ) && ! abh_edition_fields_equal( $have, $merged ) ) {
			abh_disc_write_fields( $disc->ID, $merged );
		}
		return (int) $disc->ID;
	}
	return 0;
}

function abh_fb_apply_physical_comment( $movie_id, $fb_post ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array(
			"notes" => false,
			"added" => 0,
		);
	}
	$message = abh_fb_staff_comment_message( $fb_post );
	$text    = abh_fb_physical_text_from_comment( $message );
	if ( $text === "" ) {
		return array(
			"notes" => false,
			"added" => 0,
		);
	}
	return abh_apply_physical_notes( $movie_id, $text, "facebook" );
}

function abh_fb_import_physical_comments() {
	$since = strtotime( "2026-04-01 00:00:00 UTC" );
	$posts = abh_fb_fetch_page_posts_since( $since, 500 );
	if ( is_wp_error( $posts ) ) {
		return $posts;
	}
	$notes = 0;
	$added = 0;
	$seen  = 0;
	foreach ( $posts as $post ) {
		$fb_id = isset( $post["id"] ) ? (string) $post["id"] : "";
		if ( $fb_id === "" ) {
			continue;
		}
		$movie_id = 0;
		$query    = new WP_Query(
			array(
				"post_type"      => "movie",
				"post_status"    => "publish",
				"posts_per_page" => 1,
				"fields"         => "ids",
				"meta_key"       => "abh_fb_post_id",
				"meta_value"     => $fb_id,
			)
		);
		if ( $query->posts ) {
			$movie_id = (int) $query->posts[0];
		}
		wp_reset_postdata();
		if ( ! $movie_id ) {
			continue;
		}
		$seen++;
		$result = abh_fb_apply_physical_comment( $movie_id, $post );
		if ( ! empty( $result["notes"] ) ) {
			$notes++;
		}
		$added += (int) $result["added"];
	}
	return array(
		"posts" => $seen,
		"notes" => $notes,
		"added" => $added,
	);
}
