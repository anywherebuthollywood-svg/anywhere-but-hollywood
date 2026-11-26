<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

require_once __DIR__ . "/disc-geo.php";

function abh_disc_formats() {
	return array(
		"uhd"       => "4K UHD",
		"blu-ray"   => "Blu-ray",
		"dvd"       => "DVD",
		"vhs"       => "VHS",
		"betamax"   => "Betamax",
		"laserdisc" => "LaserDisc",
		"other"     => "Other",
	);
}

function abh_disc_format_label( $key ) {
	$formats = abh_disc_formats();
	return isset( $formats[ $key ] ) ? $formats[ $key ] : "";
}

function abh_disc_shop_links_enabled() {
	return false;
}

/**
 * What a row says about where it sits in a release history.
 *
 * These are relationships, not badges: a reissue is a later pressing of an
 * earlier edition, and a repackage is the same pressing in new packaging. A
 * "limited" run is a separate fact (see abh_disc_limited_flag()) because a
 * limited reissue is both. Empty means the relationship was not confirmed,
 * which is a gap rather than an original edition.
 *
 * @return array
 */
function abh_disc_edition_types() {
	return array(
		"original"  => "Original edition",
		"reissue"   => "Reissue",
		"repackage" => "Repackage",
	);
}

function abh_disc_edition_type_label( $key ) {
	$types = abh_disc_edition_types();
	$key   = sanitize_key( (string) $key );
	return isset( $types[ $key ] ) ? $types[ $key ] : "";
}

function abh_disc_edition_type_key( $value ) {
	$key = sanitize_key( (string) $value );
	$map = array(
		"first-pressing" => "original",
		"first-release"  => "original",
		"original"       => "original",
		"re-release"     => "reissue",
		"rerelease"      => "reissue",
		"reissue"        => "reissue",
		"repackaged"     => "repackage",
		"repackage"      => "repackage",
	);
	return isset( $map[ $key ] ) ? $map[ $key ] : "";
}

/**
 * The three states a row can be in, and the words the page prints.
 *
 * "Unverified" is the default for every row that has not been checked by a
 * person. A catalog row and an AI row arrive unverified, not because they are
 * probably wrong but because nobody has confirmed them: the state is a
 * statement about our evidence, not about the provider's confidence.
 *
 * @return array
 */
function abh_disc_verification_states() {
	return array(
		"unverified" => "Unverified",
		"verified"   => "Verified",
		"disputed"   => "Disputed",
	);
}

function abh_disc_verification_key( $value ) {
	$key   = sanitize_key( (string) $value );
	$state = isset( abh_disc_verification_states()[ $key ] ) ? $key : "";
	return $state !== "" ? $state : "unverified";
}

function abh_disc_verification_label( $key ) {
	$states = abh_disc_verification_states();
	$key    = abh_disc_verification_key( $key );
	return isset( $states[ $key ] ) ? $states[ $key ] : $states["unverified"];
}

/**
 * A catalog or SKU number, kept as the label prints it.
 *
 * Barcodes did not exist for most of the formats this catalog covers, so a
 * catalog number is the canonical identifier for a LaserDisc, VHS, Betamax, or
 * early DVD. Case and punctuation are part of how a label writes it ("BFIB1234"
 * and "BFI BFIB 1234" can both be real), so the display value is left alone;
 * only identity comparisons use abh_disc_catalog_key().
 *
 * @param string $value
 * @return string
 */
function abh_disc_catalog_number( $value ) {
	$text = sanitize_text_field( (string) $value );
	$text = trim( preg_replace( "/\s+/", " ", $text ) );
	if ( $text === "" || abh_disc_placeholder_text( $text ) ) {
		return "";
	}
	$max = 64;
	if ( function_exists( "mb_strlen" ) && mb_strlen( $text ) > $max ) {
		$text = mb_substr( $text, 0, $max );
	} elseif ( strlen( $text ) > $max ) {
		$text = substr( $text, 0, $max );
	}
	return trim( $text );
}

function abh_disc_catalog_key( $value ) {
	$text = strtoupper( abh_disc_catalog_number( $value ) );
	return preg_replace( "/[^A-Z0-9]/", "", $text );
}

function abh_disc_limited_flag( $value ) {
	if ( is_bool( $value ) ) {
		return $value ? "1" : "";
	}
	$text = strtolower( trim( (string) $value ) );
	return in_array( $text, array( "1", "true", "yes", "on", "limited" ), true ) ? "1" : "";
}

function abh_disc_run_size( $value ) {
	$digits = preg_replace( "/\D/", "", (string) $value );
	if ( $digits === "" ) {
		return "";
	}
	$n = (int) $digits;
	return ( $n >= 1 && $n <= 1000000 ) ? (string) $n : "";
}

function abh_disc_runtime_minutes( $value ) {
	$text = trim( (string) $value );
	if ( $text === "" || ! preg_match( "/^(\d{1,4})(?:\s*(?:min|mins|minutes))?$/i", $text, $match ) ) {
		return "";
	}
	$n = (int) $match[1];
	return ( $n >= 1 && $n <= 1500 ) ? (string) $n : "";
}

function abh_disc_staff_note_max() {
	return 2000;
}

function abh_disc_staff_note( $value ) {
	$text = sanitize_textarea_field( (string) $value );
	$text = trim( preg_replace( "/\r\n|\r/", "\n", $text ) );
	if ( $text === "" ) {
		return "";
	}
	$max = abh_disc_staff_note_max();
	if ( function_exists( "mb_strlen" ) && mb_strlen( $text ) > $max ) {
		$text = trim( mb_substr( $text, 0, $max ) );
	} elseif ( strlen( $text ) > $max ) {
		$text = trim( substr( $text, 0, $max ) );
	}
	return $text;
}

function abh_disc_write_staff_note( $disc_id, $note ) {
	$disc_id = (int) $disc_id;
	if ( $disc_id < 1 ) {
		return;
	}
	$note = abh_disc_staff_note( $note );
	if ( $note === "" ) {
		delete_post_meta( $disc_id, "abh_disc_staff_note" );
		return;
	}
	update_post_meta( $disc_id, "abh_disc_staff_note", $note );
}

function abh_disc_public_note( $value ) {
	return abh_disc_staff_note( $value );
}

function abh_disc_write_public_note( $disc_id, $note ) {
	$disc_id = (int) $disc_id;
	if ( $disc_id < 1 ) {
		return;
	}
	$note = abh_disc_public_note( $note );
	if ( $note === "" ) {
		delete_post_meta( $disc_id, "abh_disc_public_note" );
		return;
	}
	update_post_meta( $disc_id, "abh_disc_public_note", $note );
}

function abh_disc_short_text( $value, $max = 240 ) {
	$text = sanitize_text_field( (string) $value );
	$text = trim( preg_replace( "/\s+/", " ", $text ) );
	if ( $text === "" || abh_disc_placeholder_text( $text ) ) {
		return "";
	}
	if ( function_exists( "mb_strlen" ) && mb_strlen( $text ) > $max ) {
		$text = mb_substr( $text, 0, $max );
	} elseif ( strlen( $text ) > $max ) {
		$text = substr( $text, 0, $max );
	}
	return trim( $text );
}

/**
 * A row's evidence, kept apart from its facts.
 *
 * The provider and source URL already say where a row was discovered. This is
 * the later, human claim: someone checked it, or someone found a contradiction.
 * The URL and note are the trail behind that claim, so a verified badge is never
 * just an assertion with nothing behind it.
 *
 * @param array $src
 * @return array state, url, note
 */
function abh_disc_verification( $src ) {
	$src   = is_array( $src ) ? $src : array();
	$state = isset( $src["verification"] ) ? abh_disc_verification_key( $src["verification"] ) : "unverified";
	$url   = isset( $src["verification_url"] ) ? abh_disc_source_url( $src["verification_url"] ) : "";
	$note  = isset( $src["verification_note"] ) ? sanitize_textarea_field( wp_unslash( (string) $src["verification_note"] ) ) : "";
	$note  = trim( preg_replace( "/\s+/", " ", $note ) );
	if ( $note !== "" && function_exists( "mb_strlen" ) && mb_strlen( $note ) > 280 ) {
		$note = trim( mb_substr( $note, 0, 280 ) );
	} elseif ( $note !== "" && strlen( $note ) > 280 ) {
		$note = trim( substr( $note, 0, 280 ) );
	}
	// A confident state without a trail is exactly the failure this field is
	// meant to prevent. Reviewing a copy in hand still needs the note "In hand"
	// (or a page); without either, the row stays unverified.
	if ( $state !== "unverified" && $url === "" && $note === "" ) {
		$state = "unverified";
	}
	return array(
		"state" => $state,
		"url"   => $url,
		"note"  => $note,
	);
}

function abh_disc_verification_from_post( $disc_id ) {
	$disc_id = (int) $disc_id;
	if ( $disc_id < 1 ) {
		$verification = array( "state" => "unverified", "url" => "", "note" => "" );
	} else {
		$verification = abh_disc_verification(
			array(
				"verification"      => abh_disc_meta( $disc_id, "abh_disc_verification" ),
				"verification_url"  => abh_disc_meta( $disc_id, "abh_disc_verification_url" ),
				"verification_note" => abh_disc_meta( $disc_id, "abh_disc_verification_note" ),
			)
		);
	}
	// Two shapes, one reader: state/url/note is how a display reads the record,
	// and the verification_* keys are what the staff row posts back. Returning
	// both keeps a saved claim from turning into an empty select in the editor.
	return array_merge(
		$verification,
		array(
			"verification"      => $verification["state"],
			"verification_url"  => $verification["url"],
			"verification_note" => $verification["note"],
		)
	);
}

function abh_disc_write_verification( $disc_id, $verification, $user_id = 0 ) {
	$disc_id      = (int) $disc_id;
	$verification = is_array( $verification ) ? $verification : array();
	if ( $disc_id < 1 ) {
		return;
	}
	$state = isset( $verification["state"] ) ? abh_disc_verification_key( $verification["state"] ) : "unverified";
	$url   = isset( $verification["url"] ) ? abh_disc_source_url( $verification["url"] ) : "";
	$note  = isset( $verification["note"] ) ? sanitize_textarea_field( (string) $verification["note"] ) : "";
	update_post_meta( $disc_id, "abh_disc_verification", $state );
	update_post_meta( $disc_id, "abh_disc_verification_url", $url );
	update_post_meta( $disc_id, "abh_disc_verification_note", $note );
	if ( $state === "unverified" ) {
		delete_post_meta( $disc_id, "abh_disc_verified_at" );
		delete_post_meta( $disc_id, "abh_disc_verified_by" );
		return;
	}
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	update_post_meta( $disc_id, "abh_disc_verified_at", time() );
	if ( $user_id > 0 ) {
		update_post_meta( $disc_id, "abh_disc_verified_by", $user_id );
	}
}

/**
 * The human-facing provenance line for a row.
 *
 * The verification source wins when there is one, because that is the page a
 * person checked. Otherwise the discovery source is shown, or the row says that
 * no source was recorded. A note can stand in for a URL when the evidence is a
 * copy in hand or a conversation with a label.
 *
 * @param int $disc_id
 * @return string
 */
function abh_disc_public_source( $disc_id ) {
	$disc_id = (int) $disc_id;
	$empty   = array(
		"state" => "unverified",
		"url"   => "",
		"label" => "",
		"note"  => "",
	);
	if ( $disc_id < 1 ) {
		return $empty;
	}
	$verification = abh_disc_verification_from_post( $disc_id );
	$provenance   = abh_disc_provenance_from_post( $disc_id );
	$url          = $verification["url"];
	$label        = "";
	if ( $url !== "" ) {
		$host  = wp_parse_url( $url, PHP_URL_HOST );
		$label = is_string( $host ) && $host !== "" ? $host : "verification source";
	} elseif ( $provenance["source_url"] !== "" ) {
		$url   = $provenance["source_url"];
		$label = abh_disc_provenance_label( $provenance );
	}
	if ( $label === "" ) {
		$label = abh_disc_provenance_label( $provenance );
	}
	return array(
		"state" => $verification["state"],
		"url"   => $url,
		"label" => $label,
		"note"  => $verification["note"],
	);
}

function abh_disc_trust_html( $disc_id, $row_href = "" ) {
	$src = abh_disc_public_source( $disc_id );
	$html  = '<p class="abh-disc-trust">';
	$html .= '<span class="abh-disc-status abh-disc-status--' . esc_attr( $src["state"] ) . '">' . esc_html( abh_disc_verification_label( $src["state"] ) ) . "</span>";
	if ( $src["url"] !== "" && $row_href !== "" && $src["url"] === $row_href ) {
		$html .= '<span class="abh-disc-trust-source abh-disc-trust-source--host">' . esc_html( $src["label"] !== "" ? $src["label"] : "source" ) . "</span>";
	} elseif ( $src["url"] !== "" ) {
		$html .= '<a class="abh-disc-trust-source" href="' . esc_url( $src["url"] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $src["label"] !== "" ? $src["label"] : "source" ) . "</a>";
	} elseif ( $src["label"] !== "" ) {
		$html .= '<span class="abh-disc-trust-source">' . esc_html( $src["label"] ) . "</span>";
	}
	if ( $src["note"] !== "" ) {
		$html .= '<span class="abh-disc-trust-note">' . esc_html( $src["note"] ) . "</span>";
	}
	return $html . "</p>";
}

add_action(
	"init",
	function () {
		register_post_type(
			"abh_disc",
			array(
				"labels"              => array(
					"name"          => "Physical media",
					"singular_name" => "Physical media",
					"menu_name"     => "Physical media",
					"add_new_item"  => "Add disc edition",
					"edit_item"     => "Edit disc edition",
					"search_items"  => "Search disc editions",
					"not_found"     => "No disc editions found.",
				),
				"public"              => false,
				"publicly_queryable"  => false,
				"show_ui"             => true,
				"show_in_menu"        => "edit.php?post_type=movie",
				"show_in_admin_bar"   => false,
				"show_in_nav_menus"   => false,
				"show_in_rest"        => false,
				"exclude_from_search" => true,
				"has_archive"         => false,
				"hierarchical"        => false,
				"capability_type"     => "post",
				"map_meta_cap"        => true,
				"rewrite"             => false,
				"query_var"           => false,
				"supports"            => array( "title", "editor", "author" ),
			)
		);
	},
	1
);

add_filter(
	"wp_insert_post_data",
	function ( $data, $postarr ) {
		if ( empty( $postarr["abh_allow_disc_publish"] ) ) {
			return $data;
		}
		if ( isset( $data["post_type"] ) && $data["post_type"] === "abh_disc" ) {
			$data["post_status"] = "publish";
		}
		return $data;
	},
	99,
	2
);

add_filter(
	"wpseo_sitemap_exclude_post_type",
	function ( $excluded, $post_type ) {
		if ( $post_type === "abh_disc" ) {
			return true;
		}
		return $excluded;
	},
	10,
	2
);

add_filter(
	"map_meta_cap",
	function ( $caps, $cap, $user_id, $args ) {
		if ( ( $cap !== "delete_post" && $cap !== "edit_post" ) || empty( $args[0] ) ) {
			return $caps;
		}
		$post = get_post( $args[0] );
		if ( ! $post || $post->post_type !== "abh_disc" ) {
			return $caps;
		}
		if ( (int) $post->post_author === (int) $user_id ) {
			return array( "read" );
		}
		if ( $user_id && function_exists( "abh_disc_is_imported" ) && abh_disc_is_imported( $post ) ) {
			return array( "read" );
		}
		return $caps;
	},
	10,
	4
);

function abh_disc_meta( $disc_id, $key ) {
	$val = get_post_meta( (int) $disc_id, $key, true );
	return is_string( $val ) ? trim( $val ) : "";
}

function abh_disc_title_from_fields( $fields ) {
	$parts = array();
	if ( ! empty( $fields["format_label"] ) ) {
		$parts[] = $fields["format_label"];
	}
	if ( ! empty( $fields["label"] ) ) {
		$parts[] = $fields["label"];
	}
	$country_label = function_exists( "abh_disc_country_label" ) ? abh_disc_country_label( $fields["country"] ) : (string) $fields["country"];
	if ( $country_label !== "" ) {
		$parts[] = $country_label;
	}
	$title = implode( " · ", $parts );
	return $title !== "" ? $title : "Disc edition";
}

function abh_disc_raw_field( $src, $key ) {
	if ( ! isset( $src[ $key ] ) ) {
		return "";
	}
	return trim( (string) wp_unslash( $src[ $key ] ) );
}

/**
 * Google search for one physical-media row.
 *
 * A barcode names a single pressing, so a row that has one searches for the
 * number by itself. A row without one searches for every term it prints,
 * followed by the film and its year: "DVD · Germany" is too generic to find
 * one edition on its own, and the barcode is what the row would have used
 * instead.
 *
 * @param int    $movie_id
 * @param array  $terms Terms as they appear on the row, in order.
 * @param string $upc
 * @param string $catalog Catalog number, the canonical identifier for pre-barcode formats.
 * @return string
 */
function abh_disc_google_search_url( $movie_id, $terms, $upc = "", $catalog = "" ) {
	$upc     = preg_replace( "/[^0-9]/", "", (string) $upc );
	$catalog = abh_disc_catalog_number( $catalog );
	if ( $upc !== "" ) {
		$query = $upc;
	} else {
		$parts = array();
		if ( $catalog !== "" ) {
			$parts[] = $catalog;
		} else {
			foreach ( (array) $terms as $term ) {
				$term = trim( preg_replace( "/\s+/", " ", wp_strip_all_tags( (string) $term ) ) );
				if ( $term !== "" && ! in_array( $term, $parts, true ) ) {
					$parts[] = $term;
				}
			}
		}
		$title = trim( (string) get_post_meta( (int) $movie_id, "cf_movie_name", true ) );
		if ( $title === "" ) {
			$title = trim( (string) get_the_title( (int) $movie_id ) );
		}
		$title = trim( preg_replace( "/\s+/", " ", wp_strip_all_tags( $title ) ) );
		if ( $title !== "" ) {
			$parts[] = $title;
		}
		$year = trim( (string) get_post_meta( (int) $movie_id, "cf_release_year", true ) );
		if ( $year === "" ) {
			$released = trim( (string) get_post_meta( (int) $movie_id, "cf_release_date", true ) );
			if ( preg_match( "/^(\d{4})/", $released, $match ) ) {
				$year = $match[1];
			}
		}
		if ( ! preg_match( "/^\d{4}$/", $year ) ) {
			$year = "";
		}
		if ( $year !== "" ) {
			$parts[] = $year;
		}
		$query = trim( preg_replace( "/\s+/", " ", implode( " ", $parts ) ) );
	}
	if ( $query === "" ) {
		return "";
	}
	return "https://www.google.com/search?q=" . rawurlencode( $query );
}

/**
 * The name of the box set a pressing ships in, if it ships in one.
 *
 * One edition is one row per film, so a fifteen-film box is fifteen rows that
 * describe the same object. The set's name is what says so: it is written on
 * every row the set was shared onto, and it is the one field a saved row shows
 * under the facts rather than inside them. Empty is the normal case — a
 * standalone pressing has no set, and the field then costs nothing.
 *
 * @param string $value
 * @return string
 */
function abh_disc_set_name( $value ) {
	$text = trim( wp_strip_all_tags( (string) $value ) );
	$text = trim( preg_replace( "/\s+/", " ", $text ) );
	if ( $text === "" || abh_disc_placeholder_text( $text ) ) {
		return "";
	}
	$max = function_exists( "abh_disc_set_max" ) ? abh_disc_set_max() : 120;
	if ( function_exists( "mb_strlen" ) && mb_strlen( $text ) > $max ) {
		$text = mb_substr( $text, 0, $max );
	} elseif ( ! function_exists( "mb_strlen" ) && strlen( $text ) > $max ) {
		$text = substr( $text, 0, $max );
	}
	return $text;
}

/**
 * A title reduced to the words it is made of, so one title can be compared with
 * another: case, accents kept, punctuation gone. "King Kong vs. Godzilla" and
 * "King Kong Vs Godzilla" are the same film to anyone reading the disc
 * editions, and the test for whether a product is named after the film has to
 * say so too.
 *
 * @param string $text
 * @return string
 */
function abh_disc_title_key( $text ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES, "UTF-8" );
	$text = str_replace( "&", " and ", $text );
	$text = preg_replace( "/[^\\p{L}\\p{N}]+/u", " ", $text );
	$text = function_exists( "mb_strtolower" ) ? mb_strtolower( trim( (string) $text ) ) : strtolower( trim( (string) $text ) );
	return trim( preg_replace( "/\\s+/", " ", (string) $text ) );
}

/**
 * A product's title with the shop's own additions taken off: the bracketed
 * format and label ("[Blu-ray]", "(Criterion Collection)") and the format word
 * a retailer bolts on the end ("King Kong Vs Godzilla Blu-ray"). What is left
 * is the name the studio gave the product, which is the name a box is filed
 * under and the name the film is compared with.
 *
 * @param string $title
 * @return string
 */
function abh_disc_product_bare_title( $title ) {
	$text = wp_strip_all_tags( (string) $title );
	for ( $pass = 0; $pass < 4; $pass++ ) {
		$before = $text;
		$text   = preg_replace( "/\\s*[\\(\\[][^\\)\\]]*[\\)\\]]/u", " ", (string) $text );
		$text   = preg_replace(
			"/\\b(?:blu\\s*-?\\s*ray|dvd|4k|uhd|vhs|betamax|laserdisc|laser\\s+disc|digital|widescreen|widescreen\\s+edition|full\\s*screen|special\\s+edition|collector'?s\\s+edition|anniversary\\s+edition|remastered|restored)\\b\\.?\\s*$/i",
			" ",
			(string) $text
		);
		$text = trim( preg_replace( "/\\s+/", " ", (string) $text ) );
		if ( $text === $before ) {
			break;
		}
	}
	return $text;
}

/**
 * How many discs a product's own words count: "2 Discs", "Eight-disc set",
 * "single disc". Zero when it counts none, so a caller can tell "one disc" from
 * "never said".
 *
 * @param string $text
 * @return int
 */
function abh_disc_disc_count_text( $text ) {
	$text = (string) $text;
	if ( preg_match( "/\\b(\\d{1,2})\\s*[\\- ]?discs?\\b/i", $text, $match ) ) {
		return (int) $match[1];
	}
	$words = array(
		"single" => 1,
		"one"    => 1,
		"two"    => 2,
		"three"  => 3,
		"four"   => 4,
		"five"   => 5,
		"six"    => 6,
		"seven"  => 7,
		"eight"  => 8,
		"nine"   => 9,
		"ten"    => 10,
		"eleven" => 11,
		"twelve" => 12,
	);
	foreach ( $words as $word => $count ) {
		if ( preg_match( "/\\b" . $word . "[\\s\\-]+discs?\\b/i", $text ) ) {
			return (int) $count;
		}
	}
	return 0;
}

/**
 * The box a product names, when the product is a box rather than this film's
 * own pressing.
 *
 * A database knows a barcode by the name the studio gave the product, and a box
 * is filed under the box's name: the Criterion Showa set is "Godzilla: The
 * Showa-Era Films 1954-1975", which is what King Kong vs. Godzilla's row has to
 * say while it carries that set's barcode. A product named after the film is
 * that film's pressing and names no box, so the title is compared with the
 * film's own title first, with the shop's format and label noise taken off.
 * What is left has to read like a box as well: a collection, an anthology, a run
 * of films, or a description that calls itself a set. A disc count alone is not
 * enough, because a single film can be sold as a two-disc edition, and reading
 * one as a box would put a phantom set on the film's own page.
 *
 * @param string $title The product's own title.
 * @param string $blob  The product's title and description.
 * @param array  $facts Film facts, for the titles the product must differ from.
 * @return string
 */
function abh_disc_set_from_product( $title, $blob, $facts ) {
	$bare = abh_disc_product_bare_title( $title );
	if ( $bare === "" ) {
		return "";
	}
	$facts = is_array( $facts ) ? $facts : array();
	$key   = abh_disc_title_key( $bare );
	if ( $key === "" ) {
		return "";
	}
	foreach ( array( "title", "original_title" ) as $field ) {
		if ( empty( $facts[ $field ] ) ) {
			continue;
		}
		// The product is this film's own pressing, whatever else it says.
		if ( abh_disc_title_key( $facts[ $field ] ) === $key ) {
			return "";
		}
	}
	$looks = (bool) preg_match( "/\\b(?:collection|box|box\\s*set|boxed\\s*set|anthology|trilogy|films|series)\\b/i", $bare );
	$says  = (bool) preg_match( "/\\b(?:disc\\s*set|set\\s+includes|box\\s*set|boxed\\s*set|films?\\s+collection)\\b/i", (string) $blob );
	if ( ! $looks && ! $says ) {
		return "";
	}
	return abh_disc_set_name( $bare );
}

function abh_disc_sanitize_fields( $src ) {
	$formats = abh_disc_formats();
	$format  = isset( $src["format"] ) ? sanitize_key( wp_unslash( $src["format"] ) ) : "";
	if ( ! isset( $formats[ $format ] ) ) {
		$format = "";
	}
	$country = abh_disc_match_country( abh_disc_raw_field( $src, "country" ) );
	$region  = abh_disc_match_region( abh_disc_raw_field( $src, "region" ) );
	$label   = abh_disc_canonical_label( abh_disc_raw_field( $src, "label" ) );
	$set     = abh_disc_set_name( abh_disc_raw_field( $src, "set" ) );
	$year_raw = abh_disc_raw_field( $src, "release_year" );
	if ( $year_raw === "" ) {
		$year_raw = abh_disc_raw_field( $src, "year" );
	}
	$year     = preg_match( "/^[0-9]{4}$/", $year_raw ) ? $year_raw : "";
	if ( $year !== "" ) {
		$n = (int) $year;
		if ( $n < abh_disc_year_min() || $n > abh_disc_year_max() ) {
			$year = "";
		}
	}
	$upc_raw = preg_replace( "/[\s-]/", "", abh_disc_raw_field( $src, "upc" ) );
	$upc     = preg_match( "/^[0-9]+$/", $upc_raw ) ? $upc_raw : "";
	if ( $upc !== "" && ! in_array( strlen( $upc ), array( 8, 12, 13, 14 ), true ) ) {
		$upc = "";
	}

	$catalog_number = abh_disc_catalog_number( abh_disc_raw_field( $src, "catalog_number" ) );
	$edition_raw    = abh_disc_raw_field( $src, "edition_type" );
	$edition_type   = abh_disc_edition_type_key( $edition_raw );
	$limited        = abh_disc_limited_flag( abh_disc_raw_field( $src, "limited" ) );
	// Some sources use "limited" as the edition type. It is not one: a limited
	// run can be an original pressing or a reissue, so keep the run fact and
	// leave the relationship empty rather than inventing a fourth type.
	if ( sanitize_key( $edition_raw ) === "limited" ) {
		$limited = "1";
	}
	$run_size = abh_disc_run_size( abh_disc_raw_field( $src, "run_size" ) );
	if ( $run_size !== "" ) {
		$limited = "1";
	}

	return array(
		"format"         => $format,
		"format_label"   => $format !== "" ? $formats[ $format ] : "",
		"country"        => $country,
		"region"         => $region,
		"label"          => $label,
		"set"            => $set,
		"year"           => $year,
		"upc"            => $upc,
		"catalog_number" => $catalog_number,
		"edition_type"   => $edition_type,
		"limited"        => $limited,
		"run_size"       => $run_size,
		"transfer"       => abh_disc_short_text( abh_disc_raw_field( $src, "transfer" ), 240 ),
		"mastering"      => abh_disc_short_text( abh_disc_raw_field( $src, "mastering" ), 240 ),
		"cut"            => abh_disc_short_text( abh_disc_raw_field( $src, "cut" ), 120 ),
		"runtime"        => abh_disc_runtime_minutes( abh_disc_raw_field( $src, "runtime" ) ),
		"discs"          => abh_disc_normalize_discs( abh_disc_raw_field( $src, "discs" ) ),
	);
}

function abh_disc_normalize_discs( $raw ) {
	$text = trim( wp_strip_all_tags( (string) $raw ) );
	$text = preg_replace( "/\s+/", " ", $text );
	if ( $text === "" || strcasecmp( $text, "null" ) === 0 ) {
		return "";
	}
	if ( abh_disc_placeholder_text( $text ) ) {
		return "";
	}
	if ( function_exists( "abh_edition_discs_is_generic" ) && abh_edition_discs_is_generic( $text ) ) {
		return "";
	}
	$parts = array_values( array_filter( array_map( "trim", explode( "|", $text ) ) ) );
	$skip  = array(
		"dvd",
		"blu-ray",
		"blu-ray disc",
		"blu ray",
		"blu ray disc",
		"bluray",
		"4k",
		"4k uhd",
		"4k ultra hd",
		"ultra hd",
		"uhd",
		"vhs",
		"betamax",
		"laserdisc",
		"laser disc",
		"other",
	);
	$keep = array();
	foreach ( $parts as $part ) {
		$norm = strtolower( preg_replace( "/\s+/", " ", $part ) );
		if ( in_array( $norm, $skip, true ) ) {
			continue;
		}
		$keep[] = $part;
	}
	$out = $keep ? implode( " · ", $keep ) : $text;
	$max = function_exists( "abh_disc_discs_max" ) ? abh_disc_discs_max() : 200;
	if ( function_exists( "mb_strlen" ) && mb_strlen( $out ) > $max ) {
		$out = mb_substr( $out, 0, $max );
	} elseif ( strlen( $out ) > $max ) {
		$out = substr( $out, 0, $max );
	}
	return $out;
}

function abh_disc_validate_fields( $fields, $raw = array() ) {
	if ( $fields["format"] === "" ) {
		return "Choose a format.";
	}
	$year_raw = abh_disc_raw_field( $raw, "release_year" );
	if ( $year_raw === "" ) {
		$year_raw = abh_disc_raw_field( $raw, "year" );
	}
	if ( $year_raw !== "" && ! preg_match( "/^[0-9]{4}$/", $year_raw ) ) {
		return "Release year must be a 4-digit number.";
	}
	if ( $year_raw !== "" && $fields["year"] === "" ) {
		return "Release year must be between " . abh_disc_year_min() . " and " . abh_disc_year_max() . ".";
	}
	$upc_raw = preg_replace( "/[\s-]/", "", abh_disc_raw_field( $raw, "upc" ) );
	if ( $upc_raw !== "" && ! preg_match( "/^[0-9]+$/", $upc_raw ) ) {
		return "UPC must be numbers only.";
	}
	if ( $upc_raw !== "" && ! in_array( strlen( $upc_raw ), array( 8, 12, 13, 14 ), true ) ) {
		return "UPC must be 8, 12, 13, or 14 digits.";
	}
	$catalog_raw = abh_disc_raw_field( $raw, "catalog_number" );
	if ( $catalog_raw !== "" && abh_disc_catalog_number( $catalog_raw ) === "" ) {
		return "Catalog number is not usable.";
	}
	$catalog_clean = trim( preg_replace( "/\s+/", " ", sanitize_text_field( $catalog_raw ) ) );
	$catalog_len   = function_exists( "mb_strlen" ) ? mb_strlen( $catalog_clean ) : strlen( $catalog_clean );
	if ( $catalog_len > 64 ) {
		return "Catalog number must be 64 characters or fewer.";
	}
	$run_raw = abh_disc_raw_field( $raw, "run_size" );
	if ( $run_raw !== "" && abh_disc_run_size( $run_raw ) === "" ) {
		return "Limited run size must be between 1 and 1,000,000.";
	}
	$runtime_raw = abh_disc_raw_field( $raw, "runtime" );
	if ( $runtime_raw !== "" && abh_disc_runtime_minutes( $runtime_raw ) === "" ) {
		return "Runtime must be between 1 and 1,500 minutes.";
	}
	$verification_raw = abh_disc_raw_field( $raw, "verification" );
	$verification_key = sanitize_key( $verification_raw );
	if ( $verification_raw !== "" && ! isset( abh_disc_verification_states()[ $verification_key ] ) ) {
		return "Choose verified, unverified, or disputed.";
	}
	if ( abh_disc_raw_field( $raw, "verification_url" ) !== "" && abh_disc_source_url( abh_disc_raw_field( $raw, "verification_url" ) ) === "" ) {
		return "Verification source must be an http or https page.";
	}
	if ( $fields["country"] === "" ) {
		$submitted = abh_disc_raw_field( $raw, "country" );
		if ( $submitted !== "" && strtoupper( $submitted ) !== "XX" && ! abh_disc_placeholder_text( $submitted ) ) {
			return "Choose a real country of release.";
		}
	}
	$region_raw = abh_disc_raw_field( $raw, "region" );
	if ( $region_raw !== "" && $fields["region"] === "" ) {
		return "Choose a valid disc region.";
	}
	$label_raw = abh_disc_raw_field( $raw, "label" );
	$len       = function_exists( "mb_strlen" ) ? mb_strlen( $label_raw ) : strlen( $label_raw );
	if ( $len > abh_disc_label_max() ) {
		return "Label must be " . abh_disc_label_max() . " characters or fewer.";
	}
	return "";
}

function abh_disc_label_key( $label ) {
	$label = trim( (string) $label );
	if ( $label === "" ) {
		return "";
	}
	return function_exists( "mb_strtolower" ) ? mb_strtolower( $label ) : strtolower( $label );
}

function abh_disc_hidden_labels() {
	$hidden = get_option( "abh_disc_hidden_labels", array() );
	return is_array( $hidden ) ? $hidden : array();
}

function abh_disc_label_is_hidden( $label ) {
	$key = abh_disc_label_key( $label );
	return $key !== "" && in_array( $key, abh_disc_hidden_labels(), true );
}

function abh_disc_hide_label( $label ) {
	$key = abh_disc_label_key( $label );
	if ( $key === "" ) {
		return false;
	}
	$hidden = abh_disc_hidden_labels();
	if ( ! in_array( $key, $hidden, true ) ) {
		$hidden[] = $key;
		update_option( "abh_disc_hidden_labels", $hidden, false );
	}
	return true;
}

function abh_disc_unhide_label( $label ) {
	$key = abh_disc_label_key( $label );
	if ( $key === "" ) {
		return;
	}
	$hidden = abh_disc_hidden_labels();
	$next   = array();
	foreach ( $hidden as $row ) {
		if ( (string) $row !== $key ) {
			$next[] = $row;
		}
	}
	if ( count( $next ) !== count( $hidden ) ) {
		update_option( "abh_disc_hidden_labels", $next, false );
	}
}

function abh_disc_used_labels() {
	static $used = null;
	if ( $used !== null ) {
		return $used;
	}
	global $wpdb;
	$rows = $wpdb->get_col(
		"SELECT DISTINCT pm.meta_value
		FROM {$wpdb->postmeta} pm
		INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		WHERE pm.meta_key = 'abh_disc_label'
			AND pm.meta_value <> ''
			AND p.post_type = 'abh_disc'
			AND p.post_status = 'publish'
		ORDER BY pm.meta_value ASC
		LIMIT 400"
	);
	$used = array();
	foreach ( (array) $rows as $row ) {
		$row = trim( (string) $row );
		if ( $row !== "" && ! abh_disc_label_is_hidden( $row ) ) {
			$used[] = $row;
		}
	}
	return $used;
}

function abh_disc_known_labels( $include_hidden = false ) {
	static $cache = array();
	$cache_key    = $include_hidden ? "all" : "visible";
	if ( isset( $cache[ $cache_key ] ) ) {
		return $cache[ $cache_key ];
	}
	$found = array();
	global $wpdb;
	$rows  = $wpdb->get_col(
		"SELECT DISTINCT pm.meta_value
		FROM {$wpdb->postmeta} pm
		INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		WHERE pm.meta_key = 'abh_disc_label'
			AND pm.meta_value <> ''
			AND p.post_type = 'abh_disc'
			AND p.post_status = 'publish'
		ORDER BY pm.meta_value ASC
		LIMIT 400"
	);
	foreach ( (array) $rows as $row ) {
		$found[] = $row;
	}
	if ( function_exists( "abh_fb_label_names" ) ) {
		$found = array_merge( $found, abh_fb_label_names() );
	}
	$unique = array();
	foreach ( $found as $row ) {
		$row = trim( (string) $row );
		if ( $row === "" ) {
			continue;
		}
		if ( ! $include_hidden && abh_disc_label_is_hidden( $row ) ) {
			continue;
		}
		$key = abh_disc_label_key( $row );
		if ( $key === "" || isset( $unique[ $key ] ) ) {
			continue;
		}
		$unique[ $key ] = $row;
	}
	$labels              = array_values( $unique );
	natcasesort( $labels );
	$labels              = array_values( $labels );
	$cache[ $cache_key ] = $labels;
	return $labels;
}

function abh_disc_canonical_label( $label ) {
	$label = sanitize_text_field( (string) $label );
	$label = preg_replace( "/\s+/", " ", $label );
	$label = trim( $label );
	$max   = abh_disc_label_max();
	if ( function_exists( "mb_substr" ) ) {
		$label = mb_substr( $label, 0, $max );
	} else {
		$label = substr( $label, 0, $max );
	}
	if ( $label === "" ) {
		return "";
	}
	$want = abh_disc_label_key( $label );
	foreach ( abh_disc_known_labels( true ) as $have ) {
		if ( abh_disc_label_key( $have ) === $want ) {
			return $have;
		}
	}
	return $label;
}

/**
 * The order formats are listed in: 4K UHD, Blu-ray, DVD, VHS, Betamax,
 * LaserDisc, then anything unrecognised. A year cannot separate two presses of
 * the same film, so this is what orders releases that share a year — and what
 * orders the whole list when no source dated anything.
 *
 * @param string $format
 * @return int
 */
function abh_disc_format_rank( $format ) {
	$order = array_keys( abh_disc_formats() );
	$rank  = array_search( sanitize_key( (string) $format ), $order, true );
	return $rank === false ? count( $order ) : (int) $rank;
}

/**
 * The year a row with no year is filed at: the earliest year a pressing in that
 * format could be released in, so a Blu-ray is never listed behind a 1997
 * LaserDisc and a DVD never behind a 1996 tape. The tape and disc formats
 * overlap, so the three that shared a floor are nudged apart — VHS 1980,
 * Betamax 1979, LaserDisc 1978 — which keeps the format order while leaving
 * every one of them later than the year it first existed
 * (abh_edition_format_year_floor()). A format nobody recognises is filed at 0,
 * behind everything that carries a year.
 *
 * @param string $format
 * @return int
 */
function abh_disc_format_shelf_year( $format ) {
	$years = array(
		"uhd"       => 2016,
		"blu-ray"   => 2006,
		"dvd"       => 1997,
		"vhs"       => 1980,
		"betamax"   => 1979,
		"laserdisc" => 1978,
	);
	$format = sanitize_key( (string) $format );
	return isset( $years[ $format ] ) ? (int) $years[ $format ] : 0;
}

/**
 * The four facts a release is ordered by, in comparison order: the year it is
 * filed at, whether that year was guessed from the format, the format, the row.
 *
 * @param array $fields
 * @param int   $id
 * @return array
 */
function abh_edition_shelf_key( $fields, $id = 0 ) {
	$year    = isset( $fields["year"] ) ? (int) $fields["year"] : 0;
	$format  = isset( $fields["format"] ) ? (string) $fields["format"] : "";
	$guessed = 0;
	if ( $year < 1 ) {
		$year    = abh_disc_format_shelf_year( $format );
		$guessed = 1;
	}
	return array( $year, $format, (int) $id, $guessed );
}

/**
 * Newest filing year first, and within one year a dated row before a row whose
 * year had to be guessed, then the modern format before the vintage one, so a
 * list no source dated still reads 4K, Blu-ray, DVD, VHS, Betamax, LaserDisc.
 * The guess is the year the format began, so no format is ever filed before its
 * own era: an undated Blu-ray sits above a 1997 LaserDisc, never behind it, and
 * an undated 4K sits above a 1998 tape. The newest row wins whatever is left,
 * so the order does not move between loads.
 *
 * @param array $a from abh_edition_shelf_key()
 * @param array $b from abh_edition_shelf_key()
 * @return int
 */
function abh_edition_shelf_order( $a, $b ) {
	$year_a = isset( $a[0] ) ? (int) $a[0] : 0;
	$year_b = isset( $b[0] ) ? (int) $b[0] : 0;
	if ( $year_a !== $year_b ) {
		return $year_b - $year_a;
	}
	$guess_a = isset( $a[3] ) ? (int) $a[3] : 0;
	$guess_b = isset( $b[3] ) ? (int) $b[3] : 0;
	if ( $guess_a !== $guess_b ) {
		return $guess_a - $guess_b;
	}
	$rank_a = abh_disc_format_rank( isset( $a[1] ) ? $a[1] : "" );
	$rank_b = abh_disc_format_rank( isset( $b[1] ) ? $b[1] : "" );
	if ( $rank_a !== $rank_b ) {
		return $rank_a - $rank_b;
	}
	return ( isset( $b[2] ) ? (int) $b[2] : 0 ) - ( isset( $a[2] ) ? (int) $a[2] : 0 );
}

function abh_disc_query( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$posts = get_posts(
		array(
			"post_type"      => "abh_disc",
			"post_parent"    => $movie_id,
			"post_status"    => "publish",
			"posts_per_page" => 80,
			"orderby"        => "date",
			"order"          => "DESC",
			"no_found_rows"  => true,
		)
	);
	usort(
		$posts,
		function ( $a, $b ) {
			return abh_edition_shelf_order(
				abh_edition_shelf_key(
					array(
						"year"   => abh_disc_meta( $a->ID, "abh_disc_year" ),
						"format" => abh_disc_meta( $a->ID, "abh_disc_format" ),
					),
					$a->ID
				),
				abh_edition_shelf_key(
					array(
						"year"   => abh_disc_meta( $b->ID, "abh_disc_year" ),
						"format" => abh_disc_meta( $b->ID, "abh_disc_format" ),
					),
					$b->ID
				)
			);
		}
	);
	return $posts;
}

/**
 * Vintage tape and LaserDisc formats, summarized rather than listed.
 *
 * @param string $format
 * @return bool
 */
function abh_edition_format_is_obsolete( $format ) {
	return in_array( sanitize_key( (string) $format ), array( "vhs", "betamax", "laserdisc" ), true );
}

/**
 * @param string[] $phrases
 * @return string
 */
function abh_physical_join_phrases( $phrases ) {
	$phrases = array_values( array_filter( array_map( "trim", (array) $phrases ) ) );
	$n       = count( $phrases );
	if ( $n === 0 ) {
		return "";
	}
	if ( $n === 1 ) {
		return $phrases[0];
	}
	if ( $n === 2 ) {
		return $phrases[0] . " and " . $phrases[1];
	}
	$last = array_pop( $phrases );
	return implode( ", ", $phrases ) . ", and " . $last;
}

/**
 * @param array $fields
 * @return string
 */
function abh_edition_place_clause( $fields ) {
	$bits = array();
	if ( function_exists( "abh_disc_country_label" ) && ! empty( $fields["country"] ) ) {
		$country = abh_disc_country_label( $fields["country"] );
		if ( $country !== "" ) {
			$bits[] = $country;
		}
	}
	if ( function_exists( "abh_disc_region_code" ) && ! empty( $fields["region"] ) ) {
		$code = abh_disc_region_code( $fields["region"] );
		if ( $code === "free" ) {
			$bits[] = "region free";
		} elseif ( $code !== "" ) {
			$bits[] = "Region " . $code;
		}
	}
	return implode( ", ", $bits );
}

/**
 * @param array $fields
 * @return string
 */
function abh_edition_summary_phrase( $fields ) {
	$fields = function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
	$format = function_exists( "abh_disc_format_label" ) ? abh_disc_format_label( $fields["format"] ) : "";
	if ( $format === "" ) {
		return "";
	}
	$label = isset( $fields["label"] ) ? trim( (string) $fields["label"] ) : "";
	$year  = isset( $fields["year"] ) ? trim( (string) $fields["year"] ) : "";
	if ( $label !== "" && $year !== "" ) {
		$phrase = "the " . $year . " " . $label . " " . $format;
	} elseif ( $label !== "" ) {
		$phrase = "the " . $label . " " . $format;
	} elseif ( $year !== "" ) {
		$phrase = "a " . $year . " " . $format;
	} else {
		$phrase = "a " . $format;
	}
	$place = abh_edition_place_clause( $fields );
	if ( $place !== "" ) {
		$phrase .= " (" . $place . ")";
	}
	return $phrase;
}

/**
 * @param array $rows
 * @return array{current:array,recent:array,older:array,obsolete:array}
 */
function abh_physical_group_editions( $rows ) {
	$current  = array();
	$obsolete = array();
	foreach ( (array) $rows as $row ) {
		$fields = function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $row ) : $row;
		if ( empty( $fields["format"] ) ) {
			continue;
		}
		if ( abh_edition_format_is_obsolete( $fields["format"] ) ) {
			$obsolete[ $fields["format"] ] = function_exists( "abh_disc_format_label" ) ? abh_disc_format_label( $fields["format"] ) : $fields["format"];
			continue;
		}
		$current[] = $fields;
	}
	usort(
		$current,
		function ( $a, $b ) {
			// Same order the page reads in: newest year first, and within a year
			// the modern format before the vintage one.
			return abh_edition_shelf_order( abh_edition_shelf_key( $a ), abh_edition_shelf_key( $b ) );
		}
	);
	return array(
		"current"  => $current,
		"recent"   => array_slice( $current, 0, 2 ),
		"older"    => array_slice( $current, 2 ),
		"obsolete" => $obsolete,
	);
}

function abh_physical_has_earlier_editions( $rows ) {
	$group = abh_physical_group_editions( $rows );
	return ! empty( $group["older"] ) || ! empty( $group["obsolete"] );
}

/**
 * Edition cards carry the facts. Do not invent a viewing paragraph from them.
 *
 * @param array $rows
 * @return string
 */
function abh_physical_notes_from_editions( $rows ) {
	return "";
}

/**
 * Keep JustWatch or other links from staff notes when replacing the summary.
 *
 * @param string $existing
 * @param string $summary
 * @return string
 */
function abh_physical_notes_keep_links( $existing, $summary ) {
	$summary  = trim( (string) $summary );
	$existing = (string) $existing;
	$links    = array();
	if ( preg_match_all( "#https?://\S+#i", $existing, $match ) ) {
		foreach ( $match[0] as $url ) {
			$url = trim( $url, ".,);\"'" );
			if ( $url !== "" && ! in_array( $url, $links, true ) ) {
				$links[] = $url;
			}
		}
	}
	if ( $summary === "" ) {
		return trim( implode( "\n", $links ) );
	}
	if ( ! $links ) {
		return $summary;
	}
	return $summary . "\n\n" . implode( "\n", $links );
}

/**
 * Viewing paragraph from a movie's saved editions.
 *
 * @param int $movie_id
 * @return string
 */
function abh_physical_notes_for_movie( $movie_id ) {
	if ( ! function_exists( "abh_edition_rows_for_movie" ) ) {
		return "";
	}
	return abh_physical_notes_from_editions( abh_edition_rows_for_movie( $movie_id ) );
}

/**
 * Stored staff viewing links, if any. Not shown on the movie page.
 *
 * @param int $movie_id
 * @return string
 */
function abh_physical_comment_notes( $movie_id ) {
	$movie_id = (int) $movie_id;
	$stored   = (string) get_post_meta( $movie_id, "abh_fb_physical_notes", true );
	$links    = function_exists( "abh_physical_notes_keep_links" )
		? abh_physical_notes_keep_links( $stored, "" )
		: "";
	if ( $links !== "" ) {
		return $links;
	}
	return "";
}

function abh_edition_norm_label( $label ) {
	$label = trim( preg_replace( "/\s+/", " ", (string) $label ) );
	if ( $label === "" ) {
		return "";
	}
	return function_exists( "mb_strtolower" ) ? mb_strtolower( $label ) : strtolower( $label );
}

function abh_edition_label_plain( $label ) {
	$label = abh_edition_norm_label( $label );
	if ( $label === "" ) {
		return "";
	}
	$label = preg_replace( "/\([^)]*\)/", " ", $label );
	return trim( preg_replace( "/\s+/", " ", (string) $label ) );
}

function abh_edition_label_kind( $label ) {
	$plain = abh_edition_label_plain( $label );
	if ( $plain === "" ) {
		return "";
	}
	$kinds = array(
		"limited"     => "/\b(limited|ltd)\b/",
		"special"     => "/\bspecial\b/",
		"collector"   => "/\bcollectors?\b/",
		"deluxe"      => "/\bdeluxe\b/",
		"steelbook"   => "/\bsteel\s*book\b/",
		"exclusive"   => "/\bexclusive\b/",
		"anniversary" => "/\banniversary\b/",
		"standard"    => "/\b(standard|std)\b/",
	);
	foreach ( $kinds as $key => $re ) {
		if ( preg_match( $re, $plain ) ) {
			return $key;
		}
	}
	return "";
}

function abh_edition_label_brand( $label ) {
	$plain = abh_edition_label_plain( $label );
	if ( $plain === "" ) {
		return "";
	}
	$plain = preg_replace( "/\b(limited|ltd|special|collectors?|deluxe|steel\s*book|exclusive|anniversary|standard|std|edition|ed)\b/", " ", $plain );
	return trim( preg_replace( "/[\s\/,.:;-]+/", " ", (string) $plain ) );
}

function abh_edition_brands_compatible( $a, $b ) {
	$ba = abh_edition_label_brand( $a );
	$bb = abh_edition_label_brand( $b );
	if ( $ba === "" || $bb === "" ) {
		return true;
	}
	if ( $ba === $bb ) {
		return true;
	}
	$short = strlen( $ba ) <= strlen( $bb ) ? $ba : $bb;
	$long  = $short === $ba ? $bb : $ba;
	return $short !== "" && preg_match( "/^" . preg_quote( $short, "/" ) . "(\s|$)/", $long );
}

function abh_edition_kinds_compatible( $a, $b ) {
	$ka = abh_edition_label_kind( $a );
	$kb = abh_edition_label_kind( $b );
	if ( $ka === $kb ) {
		return true;
	}
	return ( $ka === "" && $kb === "standard" ) || ( $kb === "" && $ka === "standard" );
}

function abh_edition_labels_compatible( $a, $b ) {
	$a = (string) $a;
	$b = (string) $b;
	if ( ! abh_edition_value_filled( $a, "label" ) || ! abh_edition_value_filled( $b, "label" ) ) {
		return true;
	}
	return abh_edition_brands_compatible( $a, $b ) && abh_edition_kinds_compatible( $a, $b );
}

function abh_edition_choose_label( $keep, $other ) {
	$keep  = trim( (string) $keep );
	$other = trim( (string) $other );
	if ( ! abh_edition_value_filled( $keep, "label" ) ) {
		return $other;
	}
	if ( ! abh_edition_value_filled( $other, "label" ) ) {
		return $keep;
	}
	if ( ! abh_edition_labels_compatible( $keep, $other ) ) {
		return $keep;
	}
	$kk = abh_edition_label_kind( $keep );
	$ok = abh_edition_label_kind( $other );
	if ( $ok !== "" && $kk === "" ) {
		return $other;
	}
	if ( strlen( $other ) > strlen( $keep ) ) {
		return $other;
	}
	return $keep;
}

/**
 * The digits two barcodes are the same product by.
 *
 * A UPC-A is twelve digits and its EAN-13 form is the same code with a leading
 * zero, so a Radiance Blu-ray typed as 760137152804 and the same disc read off
 * a page as 0760137152804 are one release, not two. Every code is therefore
 * left-padded to GTIN-14 before it is compared, which equates the two forms
 * without touching what the row keeps: the barcode is still shown as it was
 * entered. Padding only ever adds zeros, so no two different products meet, and
 * an EAN-8 keeps a space of its own.
 *
 * @param string $upc
 * @return string
 */
function abh_disc_upc_key( $upc ) {
	$digits = preg_replace( "/\D/", "", (string) $upc );
	if ( $digits === "" ) {
		return "";
	}
	return str_pad( $digits, 14, "0", STR_PAD_LEFT );
}

/**
 * The identity of a box set, carried on every row the set was shared onto.
 *
 * The barcode is the set's own: a box has one, it belongs to the whole box, and
 * padding it means a UPC-A and its EAN-13 form name the same set. Two editions
 * of one box in different territories have different barcodes and so stay two
 * sets — the United States and United Kingdom pressings really are different
 * objects, with their own regions and often their own disc counts.
 *
 * A set whose barcode nobody recorded keys by its name instead. That is weaker,
 * so it is spelled differently: the prefix says which reading the key is, and a
 * row that later gains a barcode moves to the stronger key on the next save.
 *
 * @param array $fields
 * @return string
 */
function abh_disc_set_key( $fields ) {
	$fields = is_array( $fields ) ? $fields : array();
	$set    = isset( $fields["set"] ) ? abh_disc_set_name( $fields["set"] ) : "";
	if ( $set === "" ) {
		return "";
	}
	// A catalog number is the canonical identifier for pre-barcode formats, so
	// a boxed LaserDisc or VHS set keys by it before either a UPC or a name.
	$catalog = abh_disc_catalog_key( isset( $fields["catalog_number"] ) ? $fields["catalog_number"] : "" );
	if ( $catalog !== "" ) {
		return "cat:" . $catalog;
	}
	$upc = abh_disc_upc_key( isset( $fields["upc"] ) ? $fields["upc"] : "" );
	if ( $upc !== "" ) {
		return "upc:" . $upc;
	}
	return "name:" . sanitize_title( $set );
}

/**
 * Every disc row that carries a set key, trashed rows aside.
 *
 * Drafts and private rows are read too: staff can build a set before it is
 * published, and an edit to one row should still reach its siblings then.
 *
 * @param string $key
 * @return int[]
 */
function abh_disc_set_rows( $key ) {
	$key = trim( (string) $key );
	if ( $key === "" ) {
		return array();
	}
	return array_map(
		"intval",
		get_posts(
			array(
				"post_type"      => "abh_disc",
				"post_status"    => array( "publish", "draft", "pending", "private" ),
				"posts_per_page" => 200,
				"fields"         => "ids",
				"no_found_rows"  => true,
				"meta_key"       => "abh_disc_set_key",
				"meta_value"     => $key,
			)
		)
	);
}

/**
 * Copy an edited set row's facts onto every other row in the same set.
 *
 * A set is one object, so its year, barcode, disc count, label, region and name
 * cannot differ between the films it holds. The row that was edited decides
 * them; a field it has left blank borrows from a sibling, so a set entered
 * across several sittings ends up whole. Clearing the set name unlinks the
 * whole set, which is what makes the field removable again.
 *
 * The previous key is passed in because the row has already been written: when
 * a set is renamed or cleared, the rows still holding the old key are the ones
 * that need the news.
 *
 * @param int    $disc_id
 * @param string $previous_key
 * @return int Rows changed.
 */
function abh_disc_set_sync( $disc_id, $previous_key = "" ) {
	$disc_id = (int) $disc_id;
	$disc    = $disc_id ? get_post( $disc_id ) : null;
	if ( ! $disc || $disc->post_type !== "abh_disc" ) {
		return 0;
	}
	$fields = abh_edition_fields_from_post( $disc_id );
	$key    = abh_disc_set_key( $fields );
	$old    = trim( (string) $previous_key );
	if ( $key === "" && $old === "" ) {
		return 0;
	}
	$members = array();
	foreach ( array( $key, $old ) as $candidate ) {
		foreach ( abh_disc_set_rows( $candidate ) as $member_id ) {
			if ( $member_id > 0 && $member_id !== $disc_id ) {
				$members[ $member_id ] = true;
			}
		}
	}
	if ( ! $members ) {
		return 0;
	}
	$best = $fields;
	foreach ( array_keys( $members ) as $member_id ) {
		$best = abh_edition_merge_fields( $best, abh_edition_fields_from_post( $member_id ) );
	}
	// The edited row names the set, including when it has just been emptied.
	$best["set"] = $fields["set"];
	$best        = abh_disc_sanitize_fields( $best );
	$changed     = 0;
	foreach ( array_keys( $members ) as $member_id ) {
		$have = abh_edition_fields_from_post( $member_id );
		if ( abh_edition_fields_equal( $have, $best ) && $have["set"] === $best["set"] ) {
			continue;
		}
		abh_disc_write_fields( $member_id, $best );
		$changed++;
		$parent = (int) get_post_field( "post_parent", $member_id );
		if ( $parent > 0 && function_exists( "abh_schedule_listing_cache_purge" ) ) {
			abh_schedule_listing_cache_purge( $parent );
		}
	}
	return $changed;
}

/**
 * Put one edition on the other films a box set holds.
 *
 * The row staff started from is the template: the same format, barcode, disc
 * count and set name are written as their own row on each film named, because
 * an edition of fifteen films is fifteen editions. A film that already holds
 * the set, by name or by barcode, is skipped rather than doubled.
 *
 * @param int   $disc_id
 * @param int[] $movie_ids
 * @param array $args author, dry_run
 * @return array{shared:array[],skipped:array[],error?:string}
 */
function abh_edition_share( $disc_id, $movie_ids, $args = array() ) {
	$disc_id = (int) $disc_id;
	$disc    = $disc_id ? get_post( $disc_id ) : null;
	$out     = array(
		"shared"  => array(),
		"skipped" => array(),
	);
	if ( ! $disc || $disc->post_type !== "abh_disc" ) {
		$out["error"] = "There is no edition #" . $disc_id . ".";
		return $out;
	}
	$fields = abh_edition_fields_from_post( $disc_id );
	if ( $fields["format"] === "" ) {
		$out["error"] = "Edition #" . $disc_id . " has no format, so there is nothing to copy.";
		return $out;
	}
	if ( $fields["set"] === "" ) {
		$out["error"] = "Name the box set on edition #" . $disc_id . " first: the name is how the rows find each other.";
		return $out;
	}
	$dry    = ! empty( $args["dry_run"] );
	$home   = (int) $disc->post_parent;
	$author = isset( $args["author"] ) ? (int) $args["author"] : get_current_user_id();
	// The same physical box is on every film it holds, so its source and any
	// human verification travel with it rather than arriving as ten unverified
	// copies of one checked row.
	$share_fields = array_merge(
		$fields,
		abh_disc_provenance_from_post( $disc_id ),
		abh_disc_verification_from_post( $disc_id )
	);
	foreach ( (array) $movie_ids as $movie_id ) {
		$movie_id = (int) $movie_id;
		if ( $movie_id < 1 ) {
			$out["skipped"][] = array( "movie" => $movie_id, "why" => "not a film id" );
			continue;
		}
		if ( $movie_id === $home ) {
			$out["skipped"][] = array( "movie" => $movie_id, "why" => "that is the edition's own film" );
			continue;
		}
		$movie = get_post( $movie_id );
		if ( ! $movie || $movie->post_type !== "movie" ) {
			$out["skipped"][] = array( "movie" => $movie_id, "why" => "no film with that id" );
			continue;
		}
		$title = (string) get_the_title( $movie_id );
		$have  = 0;
		foreach ( abh_edition_list( $movie_id ) as $post ) {
			$other = abh_edition_fields_from_post( $post->ID );
			if ( $other["set"] === $fields["set"] || abh_edition_matches( $other, $fields ) ) {
				$have = (int) $post->ID;
				break;
			}
		}
		if ( $have ) {
			$out["skipped"][] = array(
				"movie" => $movie_id,
				"why"   => "already holds this edition (#" . $have . ")",
				"title" => $title,
			);
			continue;
		}
		if ( $dry ) {
			$out["shared"][] = array(
				"movie"   => $movie_id,
				"disc"    => 0,
				"title"   => $title,
				"dry_run" => true,
			);
			continue;
		}
		$new_id = abh_add_edition(
			$movie_id,
			$share_fields,
			array(
				"source" => "staff",
				"author" => $author,
			)
		);
		if ( ! $new_id ) {
			$out["skipped"][] = array(
				"movie" => $movie_id,
				"why"   => "the catalog would not write it",
				"title" => $title,
			);
			continue;
		}
		$out["shared"][] = array(
			"movie" => $movie_id,
			"disc"  => (int) $new_id,
			"title" => $title,
		);
	}
	return $out;
}

function abh_edition_likely_duplicate( $a, $b ) {
	$a = abh_disc_sanitize_fields( $a );
	$b = abh_disc_sanitize_fields( $b );
	if ( $a["format"] === "" || $b["format"] === "" || $a["format"] !== $b["format"] ) {
		return false;
	}
	$a_upc = abh_edition_value_filled( $a["upc"], "upc" );
	$b_upc = abh_edition_value_filled( $b["upc"], "upc" );
	if ( $a_upc && $b_upc ) {
		return abh_disc_upc_key( $a["upc"] ) === abh_disc_upc_key( $b["upc"] );
	}
	// A catalog number is the canonical identifier where no barcode exists. Two
	// rows with different catalog numbers are different objects even when the
	// label, format, country and year are identical; that is exactly the two
	// Indicator pressings a flat row used to collapse.
	$a_cat = abh_disc_catalog_key( $a["catalog_number"] );
	$b_cat = abh_disc_catalog_key( $b["catalog_number"] );
	if ( $a_cat !== "" && $b_cat !== "" ) {
		return $a_cat === $b_cat;
	}
	// A confirmed relationship or run is also a difference, not a blank to fill.
	foreach ( array( "edition_type", "limited", "run_size", "transfer", "mastering", "cut", "runtime" ) as $key ) {
		$a_val = abh_edition_field_value( $a, $key );
		$b_val = abh_edition_field_value( $b, $key );
		if ( abh_edition_value_filled( $a_val, $key ) && abh_edition_value_filled( $b_val, $key ) && $a_val !== $b_val ) {
			return false;
		}
	}
	if ( ! abh_edition_labels_compatible( $a["label"], $b["label"] ) ) {
		return false;
	}
	if ( abh_edition_value_filled( $a["country"], "country" ) && abh_edition_value_filled( $b["country"], "country" ) && $a["country"] !== $b["country"] ) {
		return false;
	}
	if ( abh_edition_value_filled( $a["year"], "year" ) && abh_edition_value_filled( $b["year"], "year" ) && $a["year"] !== $b["year"] ) {
		return false;
	}
	// Format alone is not enough: a bare 4K/Blu-ray add must not swallow other editions.
	return abh_edition_value_filled( $a["label"], "label" ) && abh_edition_value_filled( $b["label"], "label" );
}

function abh_edition_lacks_unique_details( $movie_id, $fields ) {
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		if ( abh_edition_is_subset( $fields, abh_edition_fields_from_post( $post->ID ) ) ) {
			return true;
		}
	}
	return false;
}

function abh_edition_poorer_ids( $movie_id, $fields ) {
	$ids = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$have = abh_edition_fields_from_post( $post->ID );
		if ( abh_edition_is_subset( $have, $fields ) && ! abh_edition_is_subset( $fields, $have ) ) {
			$ids[] = (int) $post->ID;
		}
	}
	return $ids;
}

function abh_edition_enrich_ids( $ids, $fields ) {
	$updated = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$have   = abh_edition_fields_from_post( $id );
		$merged = abh_edition_merge_fields( $have, $fields );
		if ( ! abh_edition_fields_equal( $have, $merged ) ) {
			abh_disc_write_fields( $id, $merged );
			if ( function_exists( "abh_disc_record_edit" ) ) {
				abh_disc_record_edit( $id );
			}
			$updated[] = $id;
		}
	}
	return $updated;
}

function abh_edition_identity( $fields ) {
	$fields = abh_disc_sanitize_fields( $fields );
	return array(
		"format"         => $fields["format"],
		"year"           => $fields["year"],
		"country"        => $fields["country"],
		"label"          => abh_edition_norm_label( $fields["label"] ),
		// The barcode answers as the product, not as the string it was typed as,
		// so a reject key and a match agree across UPC-A and its EAN-13 form.
		"upc"            => abh_disc_upc_key( $fields["upc"] ),
		// Pre-barcode formats need a canonical identifier of their own.
		"catalog_number" => abh_disc_catalog_key( $fields["catalog_number"] ),
		"edition_type"   => $fields["edition_type"],
		"limited"        => $fields["limited"],
		"run_size"       => $fields["run_size"],
		"transfer"       => $fields["transfer"],
		"mastering"      => $fields["mastering"],
		"cut"            => $fields["cut"],
		"runtime"        => $fields["runtime"],
	);
}

function abh_edition_fields_from_post( $disc_id ) {
	$disc_id = (int) $disc_id;
	return abh_disc_sanitize_fields(
		array(
			"format"         => abh_disc_meta( $disc_id, "abh_disc_format" ),
			"country"        => abh_disc_meta( $disc_id, "abh_disc_country" ),
			"region"         => abh_disc_meta( $disc_id, "abh_disc_region" ),
			"label"          => abh_disc_meta( $disc_id, "abh_disc_label" ),
			"set"            => abh_disc_meta( $disc_id, "abh_disc_set" ),
			"year"           => abh_disc_meta( $disc_id, "abh_disc_year" ),
			"upc"            => abh_disc_meta( $disc_id, "abh_disc_upc" ),
			"catalog_number" => abh_disc_meta( $disc_id, "abh_disc_catalog_number" ),
			"edition_type"   => abh_disc_meta( $disc_id, "abh_disc_edition_type" ),
			"limited"        => abh_disc_meta( $disc_id, "abh_disc_limited" ),
			"run_size"       => abh_disc_meta( $disc_id, "abh_disc_run_size" ),
			"transfer"       => abh_disc_meta( $disc_id, "abh_disc_transfer" ),
			"mastering"      => abh_disc_meta( $disc_id, "abh_disc_mastering" ),
			"cut"            => abh_disc_meta( $disc_id, "abh_disc_cut" ),
			"runtime"        => abh_disc_meta( $disc_id, "abh_disc_runtime" ),
			"discs"          => abh_disc_meta( $disc_id, "abh_disc_discs" ),
		)
	);
}

function abh_edition_identity_from_post( $disc_id ) {
	return abh_edition_identity( abh_edition_fields_from_post( $disc_id ) );
}

function abh_edition_reject_key( $fields ) {
	return implode( "\n", array_values( abh_edition_identity( $fields ) ) );
}

function abh_edition_matches( $have_fields, $want_fields ) {
	$have_fields = abh_disc_sanitize_fields( $have_fields );
	$want_fields = abh_disc_sanitize_fields( $want_fields );
	if ( $have_fields["format"] === "" || $want_fields["format"] === "" || $have_fields["format"] !== $want_fields["format"] ) {
		return false;
	}
	$have        = abh_edition_identity( $have_fields );
	$want        = abh_edition_identity( $want_fields );
	if ( $want["upc"] !== "" && $have["upc"] !== "" && $want["upc"] === $have["upc"] ) {
		return true;
	}
	if ( $want["catalog_number"] !== "" && $have["catalog_number"] !== "" && $want["catalog_number"] === $have["catalog_number"] ) {
		return true;
	}
	return abh_edition_same_family( $have_fields, $want_fields );
}

function abh_edition_rejected_list( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$raw = get_post_meta( $movie_id, "abh_edition_rejected", true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$fields = abh_disc_sanitize_fields( $row );
		if ( $fields["format"] === "" ) {
			continue;
		}
		$out[] = $fields;
	}
	return $out;
}

function abh_edition_rejected_save( $movie_id, $rows ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return;
	}
	$uniq = array();
	foreach ( (array) $rows as $fields ) {
		$fields = abh_disc_sanitize_fields( $fields );
		if ( $fields["format"] === "" ) {
			continue;
		}
		$uniq[ abh_edition_reject_key( $fields ) ] = $fields;
	}
	if ( $uniq ) {
		update_post_meta( $movie_id, "abh_edition_rejected", array_values( $uniq ) );
		return;
	}
	delete_post_meta( $movie_id, "abh_edition_rejected" );
}

function abh_edition_is_rejected( $movie_id, $fields ) {
	$fields = abh_disc_sanitize_fields( $fields );
	if ( $fields["format"] === "" ) {
		return false;
	}
	foreach ( abh_edition_rejected_list( $movie_id ) as $have_fields ) {
		if ( abh_edition_matches( $have_fields, $fields ) ) {
			return true;
		}
	}
	return false;
}

function abh_edition_reject( $movie_id, $fields ) {
	$movie_id = (int) $movie_id;
	$fields   = abh_disc_sanitize_fields( $fields );
	if ( $movie_id < 1 || $fields["format"] === "" ) {
		return false;
	}
	$rows   = abh_edition_rejected_list( $movie_id );
	$rows[] = $fields;
	abh_edition_rejected_save( $movie_id, $rows );
	return true;
}

function abh_edition_clear_rejected( $movie_id, $fields ) {
	$movie_id = (int) $movie_id;
	$fields   = abh_disc_sanitize_fields( $fields );
	if ( $movie_id < 1 || $fields["format"] === "" ) {
		return;
	}
	$keep = array();
	foreach ( abh_edition_rejected_list( $movie_id ) as $have_fields ) {
		if ( abh_edition_matches( $have_fields, $fields ) ) {
			continue;
		}
		$keep[] = $have_fields;
	}
	abh_edition_rejected_save( $movie_id, $keep );
}

function abh_edition_merge_rejected( $from_id, $into_id ) {
	abh_edition_rejected_save(
		$into_id,
		array_merge(
			abh_edition_rejected_list( $into_id ),
			abh_edition_rejected_list( $from_id )
		)
	);
}

/**
 * Short staff-facing line for a catalog or saved edition.
 *
 * @param array $fields
 * @return string
 */
function abh_edition_summary_line( $fields ) {
	$fields = function_exists( 'abh_disc_sanitize_fields' ) ? abh_disc_sanitize_fields( $fields ) : (array) $fields;
	$bits   = array();
	$format = isset( $fields['format'] ) ? (string) $fields['format'] : '';
	if ( $format !== '' && function_exists( 'abh_disc_format_label' ) ) {
		$label = abh_disc_format_label( $format );
		$bits[] = $label !== '' ? $label : $format;
	} elseif ( $format !== '' ) {
		$bits[] = $format;
	}
	if ( ! empty( $fields['label'] ) ) {
		$bits[] = (string) $fields['label'];
	}
	if ( ! empty( $fields['year'] ) ) {
		$bits[] = (string) $fields['year'];
	}
	if ( ! empty( $fields['catalog_number'] ) ) {
		$bits[] = 'Cat. ' . (string) $fields['catalog_number'];
	}
	if ( ! empty( $fields['upc'] ) ) {
		$bits[] = 'UPC ' . (string) $fields['upc'];
	}
	if ( ! empty( $fields['edition_type'] ) && function_exists( 'abh_disc_edition_type_label' ) ) {
		$kind = abh_disc_edition_type_label( $fields['edition_type'] );
		if ( $kind !== '' ) {
			$bits[] = $kind;
		}
	}
	if ( ! empty( $fields['limited'] ) ) {
		$bits[] = ! empty( $fields['run_size'] ) ? 'Limited to ' . number_format_i18n( (int) $fields['run_size'] ) : 'Limited edition';
	}
	return implode( ' · ', $bits );
}

/**
 * Published edition that matches a search row, if any.
 *
 * @param int   $movie_id
 * @param array $fields
 * @return array{id:int,fields:array}|null
 */
function abh_edition_published_match( $movie_id, $fields ) {
	$movie_id = (int) $movie_id;
	$fields   = abh_disc_sanitize_fields( $fields );
	if ( $movie_id < 1 || $fields['format'] === '' ) {
		return null;
	}
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$have = abh_edition_fields_from_post( $post->ID );
		if ( abh_edition_matches( $have, $fields ) ) {
			return array(
				'id'     => (int) $post->ID,
				'fields' => $have,
			);
		}
	}
	return null;
}

/**
 * @param int $disc_id
 * @return bool
 */
function abh_edition_is_staff_edited( $disc_id ) {
	return (int) get_post_meta( (int) $disc_id, 'abh_disc_edited_by', true ) > 0;
}

/**
 * How a search hit relates to staff history on this movie.
 *
 * @param int   $movie_id
 * @param array $fields
 * @return string new|current|edited|catalog|removed
 */
function abh_edition_search_prior( $movie_id, $fields ) {
	$movie_id = (int) $movie_id;
	$fields   = abh_disc_sanitize_fields( $fields );
	$have     = $movie_id > 0 ? abh_edition_published_match( $movie_id, $fields ) : null;
	if ( $have ) {
		if ( abh_edition_fields_equal( $have['fields'], $fields ) ) {
			return 'current';
		}
		if ( abh_edition_is_staff_edited( $have['id'] ) ) {
			return 'edited';
		}
		return 'catalog';
	}
	if ( $movie_id > 0 && ( abh_edition_is_rejected( $movie_id, $fields ) || abh_edition_trashed_match( $movie_id, $fields ) ) ) {
		return 'removed';
	}
	return 'new';
}

/**
 * @param int   $movie_id
 * @param array $editions
 * @return array
 */
function abh_edition_annotate_search( $movie_id, $editions ) {
	$out = array();
	foreach ( (array) $editions as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$alt             = isset( $row['catalog_alt'] ) && is_array( $row['catalog_alt'] )
			? abh_disc_sanitize_fields( $row['catalog_alt'] )
			: array();
		$fields          = abh_disc_sanitize_fields( $row );
		// The catalog and the page it read ride beside the fields. The editor
		// draws its Sources line from these and posts them back as hidden
		// inputs, so a search that is saved records where each row came from.
		$provenance = abh_disc_provenance( $row );
		$fields     = array_merge( $fields, $provenance );
		$fields["source_label"] = abh_disc_provenance_label( $fields );
		$fields['prior'] = abh_edition_search_prior( $movie_id, $fields );
		$have            = abh_edition_published_match( $movie_id, $fields );
		if ( $have ) {
			// The row this search found takes its blanks from what is already on
			// file, so anything its own geography rules out is dropped before the
			// editor can offer it: a fill that would be refused on save is not a
			// fill. The guard answers with the eight disc fields, so provenance
			// is put back beside them.
			$fields           = array_merge( abh_edition_geography_guard( $fields, $have['fields'] ), $provenance );
			$fields['saved']    = $have['fields'];
			$fields['saved_id'] = $have['id'];
			// What is already on file keeps its own provenance and its human
			// verification, which is what the editor shows when it restores a
			// saved row beside the new one. Losing the state here would let the
			// next save silently turn a verified row unverified.
			$fields['saved'] = array_merge(
				$fields['saved'],
				abh_disc_provenance_from_post( $have['id'] ),
				abh_disc_verification_from_post( $have['id'] )
			);
			$fields['saved']['source_label'] = abh_disc_provenance_label( $fields['saved'] );
		}
		if ( $alt && ! abh_edition_fields_equal( $fields, $alt ) ) {
			$fields['catalog_alt'] = $alt;
			if ( in_array( $fields['prior'], array( 'new', 'current' ), true ) ) {
				$fields['prior'] = 'catalog';
			}
		}
		$out[] = $fields;
	}
	return $out;
}

function abh_edition_restore_trashed( $disc_id, $fields ) {
	$disc_id = (int) $disc_id;
	$fields  = abh_disc_sanitize_fields( $fields );
	if ( $disc_id < 1 || $fields["format"] === "" ) {
		return 0;
	}
	wp_untrash_post( $disc_id );
	$merged = abh_edition_merge_fields( abh_edition_fields_from_post( $disc_id ), $fields );
	abh_disc_write_fields( $disc_id, $merged );
	update_post_meta( $disc_id, "abh_disc_source", "staff" );
	wp_update_post(
		array(
			"ID"                     => $disc_id,
			"post_status"            => "publish",
			"post_title"             => abh_disc_title_from_fields( $merged ),
			"abh_allow_disc_publish" => true,
		)
	);
	return $disc_id;
}

function abh_edition_trashed_match( $movie_id, $fields ) {
	$movie_id = (int) $movie_id;
	$fields   = abh_disc_sanitize_fields( $fields );
	if ( $movie_id < 1 || $fields["format"] === "" ) {
		return 0;
	}
	$trashed = get_posts(
		array(
			"post_type"      => "abh_disc",
			"post_parent"    => $movie_id,
			"post_status"    => "trash",
			"posts_per_page" => -1,
			"no_found_rows"  => true,
		)
	);
	foreach ( $trashed as $post ) {
		$have_fields = abh_edition_fields_from_post( $post->ID );
		if ( abh_edition_matches( $have_fields, $fields ) ) {
			return (int) $post->ID;
		}
	}
	return 0;
}

function abh_edition_country_is_generic( $country ) {
	$country = abh_disc_match_country( $country );
	if ( $country === "" ) {
		return true;
	}
	return function_exists( "abh_disc_placeholder_text" ) && abh_disc_placeholder_text( $country );
}

function abh_edition_label_is_generic( $label ) {
	$label = abh_edition_norm_label( $label );
	if ( $label === "" ) {
		return true;
	}
	return function_exists( "abh_disc_placeholder_text" ) && abh_disc_placeholder_text( $label );
}

function abh_edition_value_filled( $value, $key ) {
	$value = is_string( $value ) ? trim( $value ) : (string) $value;
	if ( $key === "label" ) {
		return ! abh_edition_label_is_generic( $value );
	}
	if ( $key === "country" ) {
		return ! abh_edition_country_is_generic( $value );
	}
	if ( $key === "region" ) {
		return $value !== "" && ! ( function_exists( "abh_disc_placeholder_text" ) && abh_disc_placeholder_text( $value ) );
	}
	if ( $key === "discs" ) {
		return $value !== "" && ! abh_edition_discs_is_generic( $value );
	}
	if ( $key === "limited" ) {
		return $value === "1";
	}
	if ( $key === "edition_type" ) {
		return $value !== "";
	}
	return $value !== "";
}

function abh_edition_discs_is_generic( $value ) {
	$value = strtolower( trim( preg_replace( "/\s+/", " ", (string) $value ) ) );
	if ( $value === "" ) {
		return true;
	}
	return (bool) preg_match( '/^(1|one|single)[\s-]*discs?$/', $value );
}

function abh_edition_detail_keys() {
	return array(
		"year",
		"country",
		"label",
		"region",
		"upc",
		"catalog_number",
		"edition_type",
		"limited",
		"run_size",
		"transfer",
		"mastering",
		"cut",
		"runtime",
		"discs",
	);
}

function abh_edition_field_value( $fields, $key ) {
	if ( $key === "label" ) {
		return abh_edition_norm_label( isset( $fields[ $key ] ) ? $fields[ $key ] : "" );
	}
	if ( $key === "country" ) {
		return abh_disc_match_country( isset( $fields[ $key ] ) ? $fields[ $key ] : "" );
	}
	if ( $key === "catalog_number" ) {
		return abh_disc_catalog_key( isset( $fields[ $key ] ) ? $fields[ $key ] : "" );
	}
	if ( $key === "limited" ) {
		return abh_disc_limited_flag( isset( $fields[ $key ] ) ? $fields[ $key ] : "" );
	}
	return isset( $fields[ $key ] ) ? trim( (string) $fields[ $key ] ) : "";
}

function abh_edition_is_subset( $sparse, $rich ) {
	$sparse = abh_disc_sanitize_fields( $sparse );
	$rich   = abh_disc_sanitize_fields( $rich );
	if ( $sparse["format"] === "" || $rich["format"] === "" || $sparse["format"] !== $rich["format"] ) {
		return false;
	}
	foreach ( abh_edition_detail_keys() as $key ) {
		$sv = abh_edition_field_value( $sparse, $key );
		$rv = abh_edition_field_value( $rich, $key );
		if ( ! abh_edition_value_filled( $sv, $key ) ) {
			continue;
		}
		if ( $sv !== $rv ) {
			return false;
		}
	}
	return true;
}

function abh_edition_covers( $rich, $poor ) {
	return abh_edition_is_subset( $poor, $rich );
}

function abh_edition_is_subsumed( $sparse, $rich ) {
	if ( ! abh_edition_likely_duplicate( $sparse, $rich ) ) {
		return false;
	}
	if ( ! abh_edition_is_subset( $sparse, $rich ) ) {
		return false;
	}
	foreach ( abh_edition_detail_keys() as $key ) {
		$sv = abh_edition_field_value( $sparse, $key );
		$rv = abh_edition_field_value( $rich, $key );
		if ( ! abh_edition_value_filled( $sv, $key ) && abh_edition_value_filled( $rv, $key ) ) {
			return true;
		}
	}
	return false;
}

function abh_edition_is_poorer_than( $poor, $rich ) {
	return abh_edition_is_subsumed( $poor, $rich );
}

function abh_edition_same_family( $a, $b ) {
	return abh_edition_is_subset( $a, $b ) || abh_edition_is_subset( $b, $a );
}

function abh_edition_identities_match( $have, $want, $subset = true ) {
	if ( $subset ) {
		return abh_edition_same_family( $have, $want );
	}
	return abh_edition_fields_equal( $have, $want );
}

function abh_edition_fields_equal( $a, $b ) {
	$a = abh_disc_sanitize_fields( $a );
	$b = abh_disc_sanitize_fields( $b );
	foreach ( array_merge( array( "format", "set" ), abh_edition_detail_keys() ) as $key ) {
		$a_val = abh_edition_field_value( $a, $key );
		$b_val = abh_edition_field_value( $b, $key );
		if ( (string) $a_val !== (string) $b_val ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether a value may fill a blank on a row we already hold.
 *
 * Filling is the default. A provider that knows a country, a year, a barcode, or
 * a disc count for an edition the row on file left blank is believed, and the
 * blank is closed. Two fields are the exceptions. Geography is one, because the
 * two fields are not independent claims: a country and a region describe the
 * same pressing, so a Region 2 code on a United States row is not a second fact
 * but a contradiction, and writing it would leave the row answering its own
 * question twice. See abh_disc_region_fits_country().
 *
 * The year is the other. No Blu-ray shipped in 1974, so a 1974 film's Blu-ray
 * offered as a 1974 pressing is repeating the film's own year rather than
 * dating the disc, and the row would then file below formats it postdates. See
 * abh_edition_year_plausible().
 *
 * @param array  $base  The row on file, as it stands.
 * @param string $key   country|region|year, or any other field.
 * @param string $value The value that wants to fill it.
 * @return bool
 */
function abh_edition_fill_guard( $base, $key, $value ) {
	$base  = is_array( $base ) ? $base : array();
	$value = trim( (string) $value );
	if ( $value === "" ) {
		return false;
	}
	if ( $key === "year" ) {
		return abh_edition_year_plausible( $value, abh_edition_field_value( $base, "format" ) );
	}
	if ( $key !== "country" && $key !== "region" ) {
		return true;
	}
	if ( $key === "region" ) {
		// The country the row already states decides, and then the format: a DVD
		// code on a Blu-ray is the same kind of contradiction as a Region 2 code
		// on an American pressing.
		return abh_disc_region_fits_country( $value, abh_edition_field_value( $base, "country" ) )
			&& abh_disc_region_fits_format( $value, abh_edition_field_value( $base, "format" ) );
	}
	return abh_disc_region_fits_country( abh_edition_field_value( $base, "region" ), $value );
}

/**
 * Drop the values a row on file rules out.
 *
 * The editor offers an edition's blanks to a search that found it, and that
 * offer is made in the browser, so the contradiction has to be caught on the way
 * out as well as on the way in: what cannot be written is never put in front of
 * anyone as a fill.
 *
 * @param array $fields  The incoming row.
 * @param array $against The row its blanks would be filled into.
 * @return array
 */
function abh_edition_geography_guard( $fields, $against ) {
	$fields  = is_array( $fields ) ? $fields : array();
	$against = is_array( $against ) ? $against : array();
	foreach ( array( "region", "country" ) as $key ) {
		$value = isset( $fields[ $key ] ) ? trim( (string) $fields[ $key ] ) : "";
		if ( $value === "" ) {
			continue;
		}
		// Only a blank is at risk: where the row already carries the key, the
		// incoming value is not a fill, it is a disagreement the editor decides.
		if ( abh_edition_value_filled( abh_edition_field_value( $against, $key ), $key ) ) {
			continue;
		}
		$probe = $against;
		if ( ! abh_edition_fill_guard( $probe, $key, $value ) ) {
			$fields[ $key ] = "";
		}
	}
	return $fields;
}

/**
 * The first year a format could be pressed at all.
 *
 * Used to tell a media year from the theatrical year the provider echoed: no
 * Blu-ray shipped in 1994, so a 1994 film's Blu-ray row claiming 1994 is
 * repeating the film's own year rather than dating the disc. A format with no
 * floor named answers 0 and is trusted with any year.
 *
 * @param string $format
 * @return int
 */
function abh_edition_format_year_floor( $format ) {
	$floors = array(
		"betamax"   => 1975,
		"vhs"       => 1977,
		"laserdisc" => 1978,
		"dvd"       => 1997,
		"blu-ray"   => 2006,
		"uhd"       => 2016,
	);
	$format = sanitize_key( $format );
	return isset( $floors[ $format ] ) ? $floors[ $format ] : 0;
}

/**
 * Whether a year can be the year this pressing was released.
 *
 * @param string $year
 * @param string $format
 * @return bool
 */
function abh_edition_year_plausible( $year, $format ) {
	$year = trim( (string) $year );
	if ( ! preg_match( "/^\d{4}$/", $year ) ) {
		return false;
	}
	$floor = abh_edition_format_year_floor( $format );
	return $floor < 1 || (int) $year >= $floor;
}

function abh_edition_merge_fields( $base, $extra ) {
	$base  = abh_disc_sanitize_fields( $base );
	$extra = abh_disc_sanitize_fields( $extra );
	$base_upc = abh_edition_value_filled( $base["upc"], "upc" );
	$extra_upc = abh_edition_value_filled( $extra["upc"], "upc" );
	$base_cat  = abh_disc_catalog_key( $base["catalog_number"] ) !== "";
	$extra_cat = abh_disc_catalog_key( $extra["catalog_number"] ) !== "";
	if ( ( $extra_upc && ! $base_upc ) || ( ! $base_upc && ! $extra_upc && $extra_cat && ! $base_cat ) ) {
		$swap  = $base;
		$base  = $extra;
		$extra = $swap;
	}
	$label = abh_edition_choose_label( $base["label"], $extra["label"] );
	foreach ( abh_edition_detail_keys() as $key ) {
		if ( ! array_key_exists( $key, $base ) || abh_edition_value_filled( abh_edition_field_value( $base, $key ), $key ) ) {
			continue;
		}
		if ( array_key_exists( $key, $extra ) && abh_edition_value_filled( abh_edition_field_value( $extra, $key ), $key ) && abh_edition_fill_guard( $base, $key, $extra[ $key ] ) ) {
			$base[ $key ] = $extra[ $key ];
		}
	}
	$base["label"] = $label;
	$base["set"]   = isset( $base["set"] ) ? $base["set"] : "";
	if ( $base["set"] === "" && isset( $extra["set"] ) && $extra["set"] !== "" ) {
		$base["set"] = $extra["set"];
	}
	return abh_disc_sanitize_fields( $base );
}

function abh_edition_compare_richness( $a, $b ) {
	$a = abh_disc_sanitize_fields( $a );
	$b = abh_disc_sanitize_fields( $b );
	$ca = 0;
	$cb = 0;
	foreach ( abh_edition_detail_keys() as $key ) {
		if ( abh_edition_value_filled( abh_edition_field_value( $a, $key ), $key ) ) {
			$ca++;
		}
		if ( abh_edition_value_filled( abh_edition_field_value( $b, $key ), $key ) ) {
			$cb++;
		}
	}
	return $ca - $cb;
}

function abh_editions_prefer_richer( $editions ) {
	$out = array();
	foreach ( (array) $editions as $fields ) {
		$fields = abh_disc_sanitize_fields( $fields );
		if ( $fields["format"] === "" ) {
			continue;
		}
		$merged_into = false;
		$kept        = array();
		foreach ( $out as $prev ) {
			if ( ! $merged_into && abh_edition_likely_duplicate( $prev, $fields ) ) {
				$kept[]      = abh_edition_merge_fields( $prev, $fields );
				$merged_into = true;
				continue;
			}
			$kept[] = $prev;
		}
		$out = $kept;
		if ( ! $merged_into ) {
			$out[] = $fields;
		}
	}
	return $out;
}

function abh_edition_list( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	return get_posts(
		array(
			"post_type"      => "abh_disc",
			"post_parent"    => $movie_id,
			"post_status"    => "publish",
			"posts_per_page" => -1,
			"orderby"        => "date",
			"order"          => "ASC",
			"no_found_rows"  => true,
		)
	);
}

function abh_edition_exists( $movie_id, $fields, $ignore_id = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$want = abh_edition_identity( $fields );
	if ( $want["format"] === "" ) {
		return false;
	}
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		if ( $ignore_id && (int) $post->ID === (int) $ignore_id ) {
			continue;
		}
		$have_fields = abh_edition_fields_from_post( $post->ID );
		if ( abh_edition_likely_duplicate( $have_fields, $fields ) ) {
			return true;
		}
	}
	return false;
}

function abh_disc_is_duplicate( $movie_id, $fields, $ignore_id = 0 ) {
	return abh_edition_exists( $movie_id, $fields, $ignore_id );
}

function abh_add_edition( $movie_id, $fields, $args = array() ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return 0;
	}
	// Which catalog answered is read before the fields are reduced, because the
	// reduction keeps the eight disc keys and nothing else: a row that arrived
	// from a catalog carries that catalog's name beside them, along with the
	// page it was read on, and all three are kept on the disc so an edition from
	// a boutique shop can still be told apart later from one a database answered.
	$provenance = abh_disc_provenance( $fields );
	if ( $provenance["provider"] === "" && isset( $args["provider"] ) ) {
		$provenance["provider"] = sanitize_key( (string) $args["provider"] );
	}
	$fields = abh_disc_sanitize_fields( $fields );
	if ( $fields["format"] === "" ) {
		return 0;
	}
	$author = isset( $args["author"] ) ? (int) $args["author"] : get_current_user_id();
	$source = isset( $args["source"] ) ? sanitize_key( $args["source"] ) : "member";
	if ( $source === "" ) {
		$source = "member";
	}
	$verification = abh_disc_verification( $fields );
	if ( $source !== "staff" ) {
		// A catalog or member row is evidence to check, never a verification.
		$verification = array( "state" => "unverified", "url" => "", "note" => "" );
	}
	if ( $source === "staff" ) {
		abh_edition_clear_rejected( $movie_id, $fields );
	} elseif ( $source !== "member" && abh_edition_is_rejected( $movie_id, $fields ) ) {
		return 0;
	}
	$match_ids = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$have_fields = abh_edition_fields_from_post( $post->ID );
		$id          = (int) $post->ID;
		if ( abh_edition_likely_duplicate( $have_fields, $fields ) ) {
			$match_ids[] = $id;
		}
	}
	if ( $match_ids ) {
		if ( $source === "member" ) {
			return 0;
		}
		$keep = 0;
		foreach ( $match_ids as $id ) {
			$have_fields = abh_edition_fields_from_post( $id );
			if ( ! $keep && abh_edition_value_filled( $have_fields["upc"], "upc" ) ) {
				$keep = (int) $id;
			}
		}
		if ( ! $keep ) {
			$keep = (int) $match_ids[0];
		}
		$merged = abh_edition_merge_fields( $fields, abh_edition_fields_from_post( $keep ) );
		if ( ! abh_edition_fields_equal( abh_edition_fields_from_post( $keep ), $merged ) ) {
			abh_disc_write_fields( $keep, $merged );
		}
		// A catalog that agrees with a row already on file does not become what
		// that row came from: the provider and the page are only filled in where
		// nothing is recorded, so the first reading of a pressing is the one kept.
		abh_disc_record_provenance( $keep, $provenance );
		return $keep;
	}
	if ( $source !== "member" ) {
		$trashed_id = abh_edition_trashed_match( $movie_id, $fields );
		if ( $trashed_id ) {
			if ( $source === "staff" ) {
				return abh_edition_restore_trashed( $trashed_id, $fields );
			}
			abh_edition_reject( $movie_id, abh_edition_fields_from_post( $trashed_id ) );
			abh_edition_reject( $movie_id, $fields );
			return 0;
		}
	}
	$disc_id = wp_insert_post(
		array(
			"post_type"              => "abh_disc",
			"post_status"            => "publish",
			"post_parent"            => $movie_id,
			"post_author"            => $author ? $author : 0,
			"post_title"             => abh_disc_title_from_fields( $fields ),
			"post_content"           => "",
			"abh_allow_disc_publish" => true,
		),
		true
	);
	if ( is_wp_error( $disc_id ) || ! $disc_id ) {
		return 0;
	}
	abh_disc_write_fields( $disc_id, $fields );
	update_post_meta( $disc_id, "abh_disc_source", $source !== "" ? $source : "member" );
	abh_disc_record_provenance( $disc_id, $provenance );
	abh_disc_write_verification( $disc_id, $verification, $author );
	if ( $source === "member" ) {
		abh_edition_clear_rejected( $movie_id, $fields );
	}
	return (int) $disc_id;
}

function abh_edition_supersede_poorer( $movie_id, $fields, $ignore_id = 0 ) {
	$trashed  = array();
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return $trashed;
	}
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		if ( $ignore_id && (int) $post->ID === (int) $ignore_id ) {
			continue;
		}
		$have_fields = abh_edition_fields_from_post( $post->ID );
		if ( ! abh_edition_is_subsumed( $have_fields, $fields ) ) {
			continue;
		}
		if ( $ignore_id ) {
			$keep_fields = abh_edition_fields_from_post( (int) $ignore_id );
			$merged      = abh_edition_merge_fields( $keep_fields, $have_fields );
			if ( ! abh_edition_fields_equal( $keep_fields, $merged ) ) {
				abh_disc_write_fields( (int) $ignore_id, $merged );
			}
		}
		wp_trash_post( $post->ID );
		$trashed[] = (int) $post->ID;
	}
	return $trashed;
}

function abh_collapse_edition_duplicates( $movie_id ) {
	$trashed = array();
	$kept    = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$have_fields = abh_edition_fields_from_post( $post->ID );
		$matched     = false;
		foreach ( $kept as $i => $kept_id ) {
			$kept_fields = abh_edition_fields_from_post( $kept_id );
			if ( ! abh_edition_likely_duplicate( $kept_fields, $have_fields ) ) {
				continue;
			}
			$keep_upc  = abh_edition_value_filled( $kept_fields["upc"], "upc" );
			$have_upc  = abh_edition_value_filled( $have_fields["upc"], "upc" );
			$keep_new  = $have_upc && ! $keep_upc;
			$keep_id   = $keep_new ? (int) $post->ID : (int) $kept_id;
			$drop_id   = $keep_new ? (int) $kept_id : (int) $post->ID;
			$merged    = abh_edition_merge_fields( $kept_fields, $have_fields );
			if ( ! abh_edition_fields_equal( abh_edition_fields_from_post( $keep_id ), $merged ) ) {
				abh_disc_write_fields( $keep_id, $merged );
			}
			wp_trash_post( $drop_id );
			$trashed[] = $drop_id;
			$kept[ $i ] = $keep_id;
			$matched    = true;
			break;
		}
		if ( ! $matched ) {
			$kept[] = (int) $post->ID;
		}
	}
	return $trashed;
}

function abh_movies_with_editions() {
	global $wpdb;
	$ids = $wpdb->get_col(
		"SELECT DISTINCT post_parent
		FROM {$wpdb->posts}
		WHERE post_type = 'abh_disc'
			AND post_status = 'publish'
			AND post_parent > 0"
	);
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$out[] = $id;
		}
	}
	return $out;
}

function abh_collapse_all_edition_duplicates() {
	$out = array();
	foreach ( abh_movies_with_editions() as $movie_id ) {
		$trashed = abh_collapse_edition_duplicates( $movie_id );
		if ( $trashed ) {
			$out[ $movie_id ] = $trashed;
		}
	}
	return $out;
}

function abh_disc_user_over_limit( $user_id ) {
	$count = count(
		get_posts(
			array(
				"post_type"      => "abh_disc",
				"author"         => (int) $user_id,
				"post_status"    => array( "publish", "private", "pending" ),
				"posts_per_page" => 12,
				"date_query"     => array(
					array(
						"after" => "24 hours ago",
					),
				),
				"meta_query"     => array(
					array(
						"key"   => "abh_disc_source",
						"value" => "member",
					),
				),
				"fields"         => "ids",
				"no_found_rows"  => true,
			)
		)
	);
	return $count >= 8;
}

function abh_disc_create( $movie_id, $fields, $args = array() ) {
	return abh_add_edition( $movie_id, $fields, $args );
}

function abh_disc_write_fields( $disc_id, $fields ) {
	$disc_id = (int) $disc_id;
	$fields  = abh_disc_sanitize_fields( is_array( $fields ) ? $fields : array() );
	update_post_meta( $disc_id, "abh_disc_format", $fields["format"] );
	update_post_meta( $disc_id, "abh_disc_country", $fields["country"] );
	update_post_meta( $disc_id, "abh_disc_region", $fields["region"] );
	update_post_meta( $disc_id, "abh_disc_label", $fields["label"] );
	update_post_meta( $disc_id, "abh_disc_year", $fields["year"] );
	update_post_meta( $disc_id, "abh_disc_upc", $fields["upc"] );
	update_post_meta( $disc_id, "abh_disc_catalog_number", $fields["catalog_number"] );
	update_post_meta( $disc_id, "abh_disc_edition_type", $fields["edition_type"] );
	update_post_meta( $disc_id, "abh_disc_limited", $fields["limited"] );
	update_post_meta( $disc_id, "abh_disc_run_size", $fields["run_size"] );
	update_post_meta( $disc_id, "abh_disc_transfer", $fields["transfer"] );
	update_post_meta( $disc_id, "abh_disc_mastering", $fields["mastering"] );
	update_post_meta( $disc_id, "abh_disc_cut", $fields["cut"] );
	update_post_meta( $disc_id, "abh_disc_runtime", $fields["runtime"] );
	update_post_meta( $disc_id, "abh_disc_discs", isset( $fields["discs"] ) ? $fields["discs"] : "" );
	update_post_meta( $disc_id, "abh_disc_set", isset( $fields["set"] ) ? $fields["set"] : "" );
	update_post_meta( $disc_id, "abh_disc_set_key", abh_disc_set_key( $fields ) );
	if ( $fields["label"] !== "" ) {
		abh_disc_unhide_label( $fields["label"] );
	}
	wp_update_post(
		array(
			"ID"                     => $disc_id,
			"post_title"             => abh_disc_title_from_fields( $fields ),
			"abh_allow_disc_publish" => true,
		)
	);
}

function abh_disc_update( $movie_id, $disc_id, $fields ) {
	$movie_id = (int) $movie_id;
	$disc_id  = (int) $disc_id;
	$disc     = $disc_id ? get_post( $disc_id ) : null;
	if ( ! $disc || $disc->post_type !== "abh_disc" || (int) $disc->post_parent !== $movie_id ) {
		return 0;
	}
	// Provenance is not an edited field, so it is read before the row is reduced
	// and only ever fills a blank. A row an editor retypes keeps the page it was
	// found on; a row that had none takes the one its first search brought.
	$provenance = abh_disc_provenance( $fields );
	// Verification is a human claim, not a catalog field. A search row carries no
	// verification keys, so an update from a search must preserve what a person
	// already recorded. The staff editor and the disc admin screen post the keys
	// explicitly, including "unverified", which is how a claim is withdrawn.
	$verification_posted = array_key_exists( "verification", $fields )
		|| array_key_exists( "verification_url", $fields )
		|| array_key_exists( "verification_note", $fields );
	$verification = $verification_posted
		? abh_disc_verification(
			array(
				"verification"      => isset( $fields["verification"] ) ? $fields["verification"] : "",
				"verification_url"  => isset( $fields["verification_url"] ) ? $fields["verification_url"] : "",
				"verification_note" => isset( $fields["verification_note"] ) ? $fields["verification_note"] : "",
			)
		)
		: null;
	$fields = abh_disc_sanitize_fields( $fields );
	if ( $fields["format"] === "" ) {
		return 0;
	}
	$previous_set_key = abh_disc_meta( $disc_id, "abh_disc_set_key" );
	abh_disc_write_fields( $disc_id, $fields );
	abh_disc_record_provenance( $disc_id, $provenance );
	if ( $verification !== null ) {
		abh_disc_write_verification( $disc_id, $verification );
	}
	abh_disc_record_edit( $disc_id );
	// A box set is one object told fifteen times, so the edit is not finished
	// until the other films holding it agree.
	abh_disc_set_sync( $disc_id, $previous_set_key );
	abh_edition_supersede_poorer( $movie_id, $fields, $disc_id );
	abh_collapse_edition_duplicates( $movie_id );
	return $disc_id;
}

function abh_disc_record_edit( $disc_id, $user_id = 0 ) {
	$disc_id = (int) $disc_id;
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $disc_id < 1 || $user_id < 1 ) {
		return;
	}
	update_post_meta( $disc_id, "abh_disc_edited_by", $user_id );
	update_post_meta( $disc_id, "abh_disc_edited_at", time() );
}

function abh_disc_short_date( $time ) {
	$ts = is_numeric( $time ) ? (int) $time : strtotime( (string) $time );
	if ( ! $ts ) {
		return "";
	}
	return date_i18n( "n/j/Y", $ts );
}

function abh_disc_redirect( $movie_id, $args = array() ) {
	$url = get_permalink( $movie_id );
	if ( ! $url ) {
		$url = home_url( "/" );
	}
	$url = add_query_arg( $args, $url );
	$url = $url . "#abh-discs";
	wp_safe_redirect( $url );
	exit;
}

function abh_disc_is_imported( $disc ) {
	if ( ! ( $disc instanceof WP_Post ) ) {
		return false;
	}
	$source = abh_disc_meta( $disc->ID, "abh_disc_source" );
	return $source === "facebook" || $source === "import";
}

/**
 * What a recorded provider is called on screen.
 *
 * A slug is what is stored, so an edition keeps its provenance even if a label
 * is reworded later, and this is the one place a slug becomes words. Only the
 * Orbit leg records one today; a slug with no entry is still shown rather than
 * hidden, because a name nobody recognises is better than provenance that
 * disappears.
 */
function abh_disc_provider_label( $provider ) {
	$labels = array(
		"orbit"          => "Orbit DVD",
		"orbit_snapshot" => "Orbit DVD (local copy)",
		"upcmdb"         => "UPCMDB",
		"upcitemdb"      => "UPCitemdb",
		"ebay"           => "eBay",
		"deepseek"       => "DeepSeek search",
		"claude"         => "Claude search",
	);
	$slug   = sanitize_key( (string) $provider );
	if ( $slug === "" ) {
		return "";
	}
	return isset( $labels[ $slug ] ) ? $labels[ $slug ] : ucwords( str_replace( "_", " ", $slug ) );
}

/**
 * A page an edition was read from, kept only when it is a web page.
 *
 * The link is provenance rather than a field: it is written once, when the row
 * first arrives, and an editor changing the row's year does not change where
 * the row came from. Anything that is not http or https is dropped, so a
 * provider's own scheme (or a javascript: URL) never becomes a link in wp-admin.
 *
 * @param mixed $url
 * @return string
 */
function abh_disc_source_url( $url ) {
	if ( ! is_string( $url ) ) {
		return "";
	}
	$url = trim( $url );
	if ( $url === "" ) {
		return "";
	}
	$clean = esc_url_raw( $url, array( "http", "https" ) );
	return is_string( $clean ) ? $clean : "";
}

/**
 * What to call the page a row was read from, such as a search result's title.
 *
 * @param mixed $name
 * @return string
 */
function abh_disc_source_name( $name ) {
	if ( ! is_string( $name ) ) {
		return "";
	}
	$name = trim( preg_replace( "/\\s+/", " ", $name ) );
	if ( $name === "" ) {
		return "";
	}
	return mb_substr( sanitize_text_field( $name ), 0, 120 );
}

/**
 * The provenance a row carries: which catalog answered, and the page it read.
 *
 * Kept apart from the eight disc fields because it is not edited. A row posted
 * by the editor carries these three keys beside the fields it does edit, and
 * the save path keeps them the way it keeps the provider: the first reading of
 * a pressing is the one recorded.
 *
 * @param mixed $fields
 * @return array provider, source_url, source_name
 */
function abh_disc_provenance( $fields ) {
	$fields = is_array( $fields ) ? $fields : array();
	return array(
		"provider"    => isset( $fields["provider"] ) ? sanitize_key( (string) $fields["provider"] ) : "",
		"source_url"  => isset( $fields["source_url"] ) ? abh_disc_source_url( $fields["source_url"] ) : "",
		"source_name" => isset( $fields["source_name"] ) ? abh_disc_source_name( $fields["source_name"] ) : "",
	);
}

/**
 * Store a row's provenance, filling only what is not recorded yet.
 *
 * @param int   $disc_id
 * @param array $provenance
 * @return void
 */
function abh_disc_record_provenance( $disc_id, $provenance ) {
	$disc_id = (int) $disc_id;
	if ( $disc_id < 1 || ! is_array( $provenance ) ) {
		return;
	}
	$meta = array(
		"provider"    => "abh_disc_provider",
		"source_url"  => "abh_disc_source_url",
		"source_name" => "abh_disc_source_name",
	);
	foreach ( $meta as $key => $name ) {
		$value = isset( $provenance[ $key ] ) ? (string) $provenance[ $key ] : "";
		if ( $value === "" || (string) get_post_meta( $disc_id, $name, true ) !== "" ) {
			continue;
		}
		update_post_meta( $disc_id, $name, $value );
	}
}

/**
 * A saved disc's provenance, as the editor reads it.
 *
 * @param int $disc_id
 * @return array provider, source_url, source_name
 */
function abh_disc_provenance_from_post( $disc_id ) {
	$disc_id = (int) $disc_id;
	return array(
		"provider"    => $disc_id ? (string) get_post_meta( $disc_id, "abh_disc_provider", true ) : "",
		"source_url"  => $disc_id ? (string) get_post_meta( $disc_id, "abh_disc_source_url", true ) : "",
		"source_name" => $disc_id ? (string) get_post_meta( $disc_id, "abh_disc_source_name", true ) : "",
	);
}

/**
 * The words on a Sources line: the catalog's name, or the page it read.
 *
 * @param array $provenance
 * @return string
 */
function abh_disc_provenance_label( $provenance ) {
	$provenance = is_array( $provenance ) ? $provenance : array();
	$label      = abh_disc_provider_label( isset( $provenance["provider"] ) ? $provenance["provider"] : "" );
	if ( $label !== "" ) {
		return $label;
	}
	$name = isset( $provenance["source_name"] ) ? (string) $provenance["source_name"] : "";
	if ( $name !== "" ) {
		return $name;
	}
	$url = isset( $provenance["source_url"] ) ? (string) $provenance["source_url"] : "";
	if ( $url !== "" ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( is_string( $host ) && $host !== "" ) {
			return $host;
		}
	}
	return "";
}

function abh_disc_is_staff() {
	if ( function_exists( "abh_user_can_compose_writeup" ) ) {
		return abh_user_can_compose_writeup();
	}
	return current_user_can( "manage_options" );
}

function abh_disc_can_manage( $disc ) {
	if ( ! ( $disc instanceof WP_Post ) || $disc->post_type !== "abh_disc" ) {
		return false;
	}
	if ( abh_disc_is_staff() ) {
		return true;
	}
	return is_user_logged_in() && (int) $disc->post_author === get_current_user_id();
}

function abh_disc_can_remove( $disc ) {
	return abh_disc_can_manage( $disc );
}

function abh_disc_request_id() {
	return ! empty( $_GET["abh_disc_id"] ) ? (int) $_GET["abh_disc_id"] : 0;
}

add_action(
	"template_redirect",
	function () {
		if ( $_SERVER["REQUEST_METHOD"] !== "POST" ) {
			return;
		}
		if ( empty( $_POST["abh_disc_action"] ) ) {
			return;
		}

		$action   = sanitize_key( wp_unslash( $_POST["abh_disc_action"] ) );
		$movie_id = isset( $_POST["abh_disc_movie"] ) ? (int) $_POST["abh_disc_movie"] : 0;
		$movie    = $movie_id ? get_post( $movie_id ) : null;
		if ( ! $movie || $movie->post_type !== "movie" ) {
			return;
		}

		if ( $action === "add" ) {
			if ( ! is_user_logged_in() ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "login" ) );
			}
			if ( ! isset( $_POST["abh_disc_nonce"] ) || ! wp_verify_nonce( wp_unslash( $_POST["abh_disc_nonce"] ), "abh_add_disc_" . $movie_id ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Please try again." ) );
			}
			if ( ! empty( $_POST["abh_disc_website"] ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "added" ) );
			}
			if ( ! current_user_can( "manage_options" ) && abh_disc_user_over_limit( get_current_user_id() ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "You can add up to 8 editions per day." ) );
			}
			$fields = abh_disc_sanitize_fields( $_POST );
			$error  = abh_disc_validate_fields( $fields, $_POST );
			if ( $error !== "" ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => $error ) );
			}
			if ( abh_edition_lacks_unique_details( $movie_id, $fields ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "merged" ) );
			}
			$poorer = abh_edition_poorer_ids( $movie_id, $fields );
			if ( $poorer ) {
				abh_edition_enrich_ids( $poorer, $fields );
				abh_disc_redirect( $movie_id, array( "abh_disc" => "updated" ) );
			}
			$disc_id = abh_disc_create(
				$movie_id,
				$fields,
				array(
					"author" => get_current_user_id(),
					"source" => "member",
				)
			);
			if ( ! $disc_id ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "merged" ) );
			}
			if ( abh_disc_is_staff() && array_key_exists( "staff_note", $_POST ) ) {
				abh_disc_write_staff_note( $disc_id, wp_unslash( $_POST["staff_note"] ) );
			}
			if ( abh_disc_is_staff() && array_key_exists( "public_note", $_POST ) ) {
				abh_disc_write_public_note( $disc_id, wp_unslash( $_POST["public_note"] ) );
			}
			abh_disc_redirect( $movie_id, array( "abh_disc" => "added" ) );
		}

		if ( $action === "update" ) {
			if ( ! is_user_logged_in() ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "login" ) );
			}
			$disc_id = isset( $_POST["abh_disc_id"] ) ? (int) $_POST["abh_disc_id"] : 0;
			$disc    = $disc_id ? get_post( $disc_id ) : null;
			if ( ! $disc || (int) $disc->post_parent !== $movie_id || ! abh_disc_can_manage( $disc ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Could not edit that edition." ) );
			}
			if ( ! isset( $_POST["abh_disc_nonce"] ) || ! wp_verify_nonce( wp_unslash( $_POST["abh_disc_nonce"] ), "abh_update_disc_" . $disc_id ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Please try again.", "abh_disc_id" => $disc_id ) );
			}
			if ( ! empty( $_POST["abh_disc_website"] ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "updated" ) );
			}
			$src = $_POST;
			// The member's form has no set field, so a member editing their own
			// row must not quietly drop it out of the box it belongs to.
			if ( ! array_key_exists( "set", $src ) ) {
				$src["set"] = abh_disc_meta( $disc_id, "abh_disc_set" );
			}
			$fields = abh_disc_sanitize_fields( $src );
			$error  = abh_disc_validate_fields( $fields, $_POST );
			if ( $error !== "" ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => $error, "abh_disc_id" => $disc_id ) );
			}
			if ( ! abh_disc_update( $movie_id, $disc_id, $fields ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Could not save that edition.", "abh_disc_id" => $disc_id ) );
			}
			if ( abh_disc_is_staff() && array_key_exists( "staff_note", $_POST ) ) {
				abh_disc_write_staff_note( $disc_id, wp_unslash( $_POST["staff_note"] ) );
			}
			if ( abh_disc_is_staff() && array_key_exists( "public_note", $_POST ) ) {
				abh_disc_write_public_note( $disc_id, wp_unslash( $_POST["public_note"] ) );
			}
			abh_disc_redirect( $movie_id, array( "abh_disc" => "updated" ) );
		}

		if ( $action === "hide_label" ) {
			if ( ! is_user_logged_in() ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "login" ) );
			}
			if ( ! isset( $_POST["abh_disc_nonce"] ) || ! wp_verify_nonce( wp_unslash( $_POST["abh_disc_nonce"] ), "abh_hide_disc_label" ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Please try again." ) );
			}
			$label = sanitize_text_field( wp_unslash( isset( $_POST["label"] ) ? $_POST["label"] : "" ) );
			if ( $label === "" || ! abh_disc_hide_label( $label ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Could not remove that label." ) );
			}
			abh_disc_redirect( $movie_id, array( "abh_disc" => "label_hidden" ) );
		}

		if ( $action === "remove" ) {
			if ( ! is_user_logged_in() ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "login" ) );
			}
			$disc_id = isset( $_POST["abh_disc_id"] ) ? (int) $_POST["abh_disc_id"] : 0;
			$disc    = $disc_id ? get_post( $disc_id ) : null;
			if ( ! $disc || (int) $disc->post_parent !== $movie_id || ! abh_disc_can_remove( $disc ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Could not remove that edition." ) );
			}
			if ( ! isset( $_POST["abh_disc_nonce"] ) || ! wp_verify_nonce( wp_unslash( $_POST["abh_disc_nonce"] ), "abh_remove_disc_" . $disc_id ) ) {
				abh_disc_redirect( $movie_id, array( "abh_disc" => "error", "abh_disc_msg" => "Please try again." ) );
			}
			abh_edition_reject( $movie_id, abh_edition_fields_from_post( $disc_id ) );
			wp_trash_post( $disc_id );
			abh_disc_redirect( $movie_id, array( "abh_disc" => "removed" ) );
		}
	},
	0
);

function abh_disc_notice_html() {
	if ( empty( $_GET["abh_disc"] ) ) {
		return "";
	}
	$code = sanitize_key( wp_unslash( $_GET["abh_disc"] ) );
	$msg  = "";
	$class = "abh-disc-notice";
	if ( $code === "added" ) {
		$msg = "Edition added. Thanks for helping catalog physical releases.";
	} elseif ( $code === "merged" ) {
		$class .= " abh-disc-notice--error";
		$msg    = "Not enough unique information for new edition.";
	} elseif ( $code === "updated" ) {
		$msg = "Edition updated.";
	} elseif ( $code === "owned" ) {
		$msg = "Added to your collection.";
	} elseif ( $code === "unowned" ) {
		$msg = "Removed from your collection.";
	} elseif ( $code === "corrected" ) {
		$msg = "Correction sent for review. If an editor accepts it, it counts toward your catalog contributions.";
	} elseif ( $code === "label_hidden" ) {
		$msg = "Label removed from the shared list.";
	} elseif ( $code === "removed" ) {
		$msg = "Edition removed.";
	} elseif ( $code === "login" ) {
		$class .= " abh-disc-notice--error";
		$msg    = "Sign in to add a disc edition.";
	} elseif ( $code === "error" ) {
		$class .= " abh-disc-notice--error";
		$msg    = ! empty( $_GET["abh_disc_msg"] ) ? sanitize_text_field( wp_unslash( $_GET["abh_disc_msg"] ) ) : "Something went wrong.";
	}
	if ( $msg === "" ) {
		return "";
	}
	return '<p class="' . esc_attr( $class ) . '" role="status">' . esc_html( $msg ) . "</p>";
}

function abh_disc_placeholder_text( $value ) {
	$value = trim( (string) $value );
	if ( $value === "" ) {
		return true;
	}
	return strcasecmp( $value, "Unknown" ) === 0 || strcasecmp( $value, "N/A" ) === 0 || strcasecmp( $value, "XX" ) === 0;
}

/**
 * The two controls a manager gets in an edition row. They are icons rather
 * than words so they fit at the row's right edge; the words they replaced
 * travel with them as a tooltip and an accessible name.
 */
function abh_disc_edit_icon() {
	return '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" d="M4.5 15.5 5.3 12l8.3-8.3a1.9 1.9 0 0 1 2.7 2.7L8 14.7l-3.5.8Z"/><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" d="m12.3 5 2.7 2.7"/></svg>';
}

function abh_disc_remove_icon() {
	return '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M5.5 5.5 14.5 14.5M14.5 5.5 5.5 14.5"/></svg>';
}

function abh_disc_correct_icon() {
	return abh_disc_edit_icon();
}

function abh_disc_card_html( $disc, $movie_id ) {
	$format      = abh_disc_format_label( abh_disc_meta( $disc->ID, "abh_disc_format" ) );
	$country     = abh_disc_country_label( abh_disc_meta( $disc->ID, "abh_disc_country" ) );
	$region      = abh_disc_region_code( abh_disc_meta( $disc->ID, "abh_disc_region" ) );
	$label       = abh_disc_meta( $disc->ID, "abh_disc_label" );
	$year        = abh_disc_meta( $disc->ID, "abh_disc_year" );
	$upc         = abh_disc_meta( $disc->ID, "abh_disc_upc" );
	$catalog     = abh_disc_catalog_number( abh_disc_meta( $disc->ID, "abh_disc_catalog_number" ) );
	$edition_type = abh_disc_edition_type_label( abh_disc_meta( $disc->ID, "abh_disc_edition_type" ) );
	$limited     = abh_disc_limited_flag( abh_disc_meta( $disc->ID, "abh_disc_limited" ) );
	$run_size    = abh_disc_run_size( abh_disc_meta( $disc->ID, "abh_disc_run_size" ) );
	$transfer    = abh_disc_short_text( abh_disc_meta( $disc->ID, "abh_disc_transfer" ), 240 );
	$mastering   = abh_disc_short_text( abh_disc_meta( $disc->ID, "abh_disc_mastering" ), 240 );
	$cut         = abh_disc_short_text( abh_disc_meta( $disc->ID, "abh_disc_cut" ), 120 );
	$runtime     = abh_disc_runtime_minutes( abh_disc_meta( $disc->ID, "abh_disc_runtime" ) );
	$discs       = abh_disc_normalize_discs( abh_disc_meta( $disc->ID, "abh_disc_discs" ) );
	$set         = abh_disc_set_name( abh_disc_meta( $disc->ID, "abh_disc_set" ) );

	if ( abh_disc_placeholder_text( $country ) ) {
		$country = "";
	}
	if ( abh_disc_placeholder_text( $label ) ) {
		$label = "";
	}
	if ( abh_disc_placeholder_text( $region ) ) {
		$region = "";
	}

	$bits = array();
	$terms = array();
	$format_text = $format !== "" ? $format : "Disc";
	$bits[] = '<span class="abh-disc-format">' . esc_html( $format_text ) . "</span>";
	$terms[] = $format_text;
	if ( $discs !== "" ) {
		$bits[] = '<span class="abh-disc-discs">' . esc_html( $discs ) . "</span>";
		$terms[] = $discs;
	}
	if ( $label !== "" ) {
		$bits[] = '<span class="abh-disc-label">' . esc_html( $label ) . "</span>";
		$terms[] = $label;
	}
	if ( $country !== "" ) {
		$bits[] = '<span class="abh-disc-country">' . esc_html( $country ) . "</span>";
		$terms[] = $country;
	}
	if ( $region !== "" ) {
		$bits[] = '<span class="abh-disc-region">Region ' . esc_html( $region ) . "</span>";
		$terms[] = "Region " . $region;
	}
	if ( $year !== "" ) {
		$bits[] = '<span class="abh-disc-year">' . esc_html( $year ) . "</span>";
		$terms[] = $year;
	}
	if ( $catalog !== "" ) {
		$bits[] = '<span class="abh-disc-catalog">Cat. ' . esc_html( $catalog ) . "</span>";
		$terms[] = "Cat. " . $catalog;
	}
	if ( $upc !== "" ) {
		$bits[] = '<span class="abh-disc-upc">UPC ' . esc_html( $upc ) . "</span>";
		$terms[] = "UPC " . $upc;
	}

	$line   = implode( '<span class="abh-disc-sep" aria-hidden="true">·</span>', $bits );
	$source = abh_disc_public_source( $disc->ID );
	$url    = $source["url"] !== "" ? $source["url"] : abh_disc_google_search_url( $movie_id, $terms, $upc, $catalog );
	$title  = $source["url"] !== "" ? "Open this edition's source" : "Search this edition on Google";
	if ( $url !== "" ) {
		$line = '<a class="abh-disc-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $title ) . '">' . $line . "</a>";
	}

	$can_manage = abh_disc_can_manage( $disc );
	$own        = ( function_exists( "abh_collection_enabled" ) && abh_collection_enabled() && function_exists( "abh_collection_own_form_html" ) )
		? abh_collection_own_form_html( $disc, $movie_id )
		: "";
	$correct    = ( ! $can_manage && function_exists( "abh_disc_correction_form_html" ) ) ? abh_disc_correction_form_html( $disc, $movie_id ) : "";
	// A manager's row reserves room at its right edge for the pencil and the
	// cross. A member's row reserves the same corner for the correction icon.
	$card_class = "abh-disc-card";
	if ( $can_manage ) {
		$card_class .= " abh-disc-card--manage";
	} elseif ( $correct !== "" ) {
		$card_class .= " abh-disc-card--correct";
	}

	$html  = '<div class="' . esc_attr( $card_class ) . '" data-disc-id="' . (int) $disc->ID . '">';
	$html .= '<div class="abh-disc-row">';
	$html .= '<p class="abh-disc-main">' . $line . "</p>";
	$html .= "</div>";
	if ( $set !== "" ) {
		// Why a Blu-ray of a 1962 film carries a fifteen-film box's barcode and
		// disc count: it is not this film's pressing but its share of a set.
		$html .= '<p class="abh-disc-set">Part of ' . esc_html( $set ) . "</p>";
	}
	$edition_bits = array();
	if ( $edition_type !== "" ) {
		$edition_bits[] = $edition_type;
	}
	if ( $limited !== "" ) {
		$edition_bits[] = $run_size !== "" ? "Limited to " . number_format_i18n( (int) $run_size ) : "Limited edition";
	}
	if ( $cut !== "" ) {
		$edition_bits[] = $cut;
	}
	if ( $runtime !== "" ) {
		$edition_bits[] = $runtime . " min";
	}
	if ( $edition_bits ) {
		$html .= '<p class="abh-disc-release">' . esc_html( implode( " · ", $edition_bits ) ) . "</p>";
	}
	if ( $transfer !== "" ) {
		$html .= '<p class="abh-disc-transfer"><span>Transfer</span> ' . esc_html( $transfer ) . "</p>";
	}
	if ( $mastering !== "" ) {
		$html .= '<p class="abh-disc-transfer"><span>Master</span> ' . esc_html( $mastering ) . "</p>";
	}
	$public_note = abh_disc_public_note( abh_disc_meta( $disc->ID, "abh_disc_public_note" ) );
	if ( $public_note !== "" ) {
		$html .= '<p class="abh-disc-public-note">' . nl2br( esc_html( $public_note ) ) . "</p>";
	}
	$shop_fields = array(
		"format" => abh_disc_meta( $disc->ID, "abh_disc_format" ),
		"label"  => $label,
		"year"   => $year,
		"upc"    => $upc,
	);
	$shop = "";
	if ( function_exists( "abh_disc_shop_links_enabled" ) && abh_disc_shop_links_enabled() ) {
		if ( function_exists( "abh_ebay_link_html" ) ) {
			$shop .= abh_ebay_link_html( $movie_id, $shop_fields );
		}
		if ( function_exists( "abh_amazon_link_html" ) ) {
			$shop .= abh_amazon_link_html( $movie_id, $shop_fields );
		}
	}
	if ( $shop !== "" || $can_manage || $own !== "" || $correct !== "" ) {
		$open_edit = ( $can_manage && abh_disc_request_id() === (int) $disc->ID && ! empty( $_GET["abh_disc"] ) && sanitize_key( wp_unslash( $_GET["abh_disc"] ) ) === "error" ) ? " open" : "";
		$html     .= '<div class="abh-disc-actions">';
		$html     .= $own;
		$html     .= $shop;
		$html     .= $correct;
		if ( $can_manage ) {
			$html .= '<details class="abh-disc-edit"' . $open_edit . ">";
			$html .= '<summary aria-label="Edit this edition" data-tooltip="Edit this edition">' . abh_disc_edit_icon() . "</summary>";
			$html .= abh_disc_form_html( $movie_id, $disc );
			$html .= "</details>";
			$html .= '<form class="abh-disc-remove" method="post" action="' . esc_url( get_permalink( $movie_id ) ) . '#abh-discs" onsubmit="return window.confirm(\'Remove this edition from the list?\');">';
			$html .= '<input type="hidden" name="abh_disc_action" value="remove" />';
			$html .= '<input type="hidden" name="abh_disc_movie" value="' . (int) $movie_id . '" />';
			$html .= '<input type="hidden" name="abh_disc_id" value="' . (int) $disc->ID . '" />';
			$html .= wp_nonce_field( "abh_remove_disc_" . $disc->ID, "abh_disc_nonce", true, false );
			$html .= '<button type="submit" aria-label="Remove this edition" data-tooltip="Remove this edition">' . abh_disc_remove_icon() . '</button>';
			$html .= "</form>";
		}
		$html .= "</div>";
	}
	$html .= "</div>";
	return $html;
}

function abh_disc_form_values( $disc = null ) {
	$values = array(
		"format"         => "",
		"country"        => "",
		"region"         => "",
		"label"          => "",
		"year"           => "",
		"upc"            => "",
		"catalog_number" => "",
		"edition_type"   => "",
		"limited"        => "",
		"run_size"       => "",
		"transfer"       => "",
		"mastering"      => "",
		"cut"            => "",
		"runtime"        => "",
		"discs"          => "",
		"staff_note"     => "",
		"public_note"    => "",
	);
	if ( ! ( $disc instanceof WP_Post ) ) {
		return $values;
	}
	$country                   = abh_disc_match_country( abh_disc_meta( $disc->ID, "abh_disc_country" ) );
	$values["format"]          = abh_disc_meta( $disc->ID, "abh_disc_format" );
	$values["country"]         = $country;
	$values["region"]          = abh_disc_match_region( abh_disc_meta( $disc->ID, "abh_disc_region" ) );
	$values["label"]           = abh_disc_meta( $disc->ID, "abh_disc_label" );
	$values["year"]            = abh_disc_meta( $disc->ID, "abh_disc_year" );
	$values["upc"]             = abh_disc_meta( $disc->ID, "abh_disc_upc" );
	$values["catalog_number"]  = abh_disc_catalog_number( abh_disc_meta( $disc->ID, "abh_disc_catalog_number" ) );
	$values["edition_type"]    = abh_disc_edition_type_key( abh_disc_meta( $disc->ID, "abh_disc_edition_type" ) );
	$values["limited"]         = abh_disc_limited_flag( abh_disc_meta( $disc->ID, "abh_disc_limited" ) );
	$values["run_size"]        = abh_disc_run_size( abh_disc_meta( $disc->ID, "abh_disc_run_size" ) );
	$values["transfer"]        = abh_disc_short_text( abh_disc_meta( $disc->ID, "abh_disc_transfer" ), 240 );
	$values["mastering"]       = abh_disc_short_text( abh_disc_meta( $disc->ID, "abh_disc_mastering" ), 240 );
	$values["cut"]             = abh_disc_short_text( abh_disc_meta( $disc->ID, "abh_disc_cut" ), 120 );
	$values["runtime"]         = abh_disc_runtime_minutes( abh_disc_meta( $disc->ID, "abh_disc_runtime" ) );
	$values["discs"]           = abh_disc_normalize_discs( abh_disc_meta( $disc->ID, "abh_disc_discs" ) );
	$values["staff_note"]      = abh_disc_staff_note( abh_disc_meta( $disc->ID, "abh_disc_staff_note" ) );
	$values["public_note"]     = abh_disc_public_note( abh_disc_meta( $disc->ID, "abh_disc_public_note" ) );
	return $values;
}

function abh_disc_form_html( $movie_id, $disc = null ) {
	$movie_id = (int) $movie_id;
	$is_edit  = $disc instanceof WP_Post;
	$uid      = $is_edit ? "abh-disc-" . (int) $disc->ID : "abh-disc-add";
	$values   = abh_disc_form_values( $disc );
	$action   = get_permalink( $movie_id );
	$html     = '<form class="abh-disc-form" method="post" action="' . esc_url( $action ) . '#abh-discs">';
	$html    .= '<input type="hidden" name="abh_disc_action" value="' . ( $is_edit ? "update" : "add" ) . '" />';
	$html    .= '<input type="hidden" name="abh_disc_movie" value="' . $movie_id . '" />';
	if ( $is_edit ) {
		$html .= '<input type="hidden" name="abh_disc_id" value="' . (int) $disc->ID . '" />';
		$html .= wp_nonce_field( "abh_update_disc_" . $disc->ID, "abh_disc_nonce", true, false );
	} else {
		$html .= wp_nonce_field( "abh_add_disc_" . $movie_id, "abh_disc_nonce", true, false );
	}
	$html .= '<p class="abh-disc-honeypot"><label>Website <input type="text" name="abh_disc_website" value="" tabindex="-1" autocomplete="off" /></label></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-format">Format</label>';
	$html .= '<select id="' . esc_attr( $uid ) . '-format" name="format" required>';
	$html .= '<option value="">Choose…</option>';
	foreach ( abh_disc_formats() as $key => $label ) {
		$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $values["format"], $key, false ) . ">" . esc_html( $label ) . "</option>";
	}
	$html .= "</select></p>";

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-country">Country <span>(optional)</span></label>';
	$html .= '<select id="' . esc_attr( $uid ) . '-country" name="country">';
	$html .= '<option value="">Country</option>';
	foreach ( abh_disc_countries() as $code => $name ) {
		$html .= '<option value="' . esc_attr( $code ) . '"' . selected( $values["country"], $code, false ) . ">" . esc_html( $name ) . "</option>";
	}
	$html .= "</select></p>";

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-region">Disc region <span>(optional)</span></label>';
	$html .= '<select id="' . esc_attr( $uid ) . '-region" name="region">';
	$html .= '<option value="">None</option>';
	foreach ( abh_disc_regions() as $key => $name ) {
		$html .= '<option value="' . esc_attr( $key ) . '"' . selected( $values["region"], $key, false ) . ">" . esc_html( $name ) . "</option>";
	}
	$html .= "</select></p>";

	$html .= '<p class="abh-disc-field abh-disc-label-field"><label for="' . esc_attr( $uid ) . '-label">Label <span>(optional)</span></label>';
	$labels_json = wp_json_encode( array_values( abh_disc_known_labels() ) );
	$html       .= '<span class="abh-disc-label-combo" data-labels="' . esc_attr( $labels_json ? $labels_json : "[]" ) . '" data-movie="' . $movie_id . '" data-action="' . esc_url( get_permalink( $movie_id ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( "abh_hide_disc_label" ) ) . '" data-can-hide="' . ( abh_disc_is_staff() ? "1" : "0" ) . '">';
	$html       .= '<input id="' . esc_attr( $uid ) . '-label" name="label" type="text" maxlength="' . (int) abh_disc_label_max() . '" placeholder="Type a label" autocomplete="off" autocapitalize="words" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="' . esc_attr( $uid ) . '-label-list" value="' . esc_attr( $values["label"] ) . '" />';
	$html       .= '<ul class="abh-disc-label-suggest" id="' . esc_attr( $uid ) . '-label-list" hidden></ul>';
	$html       .= "</span>";
	$html       .= '<span class="abh-disc-label-hint">Start typing to pick a saved label, or enter a new one.</span></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-catalog">Catalog number <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-catalog" name="catalog_number" type="text" maxlength="64" autocomplete="off" placeholder="e.g. BFIB1234" value="' . esc_attr( $values["catalog_number"] ) . '" /></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-year">Release year <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-year" name="release_year" type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off" value="' . esc_attr( $values["year"] ) . '" /></p>';

	$staff       = abh_disc_is_staff();
	$staff_note  = $staff ? (string) $values["staff_note"] : "";
	$public_note = $staff ? (string) $values["public_note"] : "";
	$html       .= '<details class="abh-disc-form-more">';
	$html       .= "<summary>More details</summary>";
	$html       .= '<div class="abh-disc-form-more-fields">';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-edition-type">Edition type <span>(optional)</span></label>';
	$html .= '<select id="' . esc_attr( $uid ) . '-edition-type" name="edition_type">';
	$html .= '<option value="">Not recorded</option>';
	$html .= abh_edition_admin_options_html( abh_disc_edition_types(), $values["edition_type"] );
	$html .= "</select></p>";

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-run-size">Limited run size <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-run-size" name="run_size" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="7" autocomplete="off" placeholder="e.g. 3000" value="' . esc_attr( $values["run_size"] ) . '" />';
	$html .= '<label style="display:inline-flex;align-items:center;gap:.35rem;margin-top:.35rem;font-weight:400"><input type="checkbox" name="limited" value="1"' . checked( $values["limited"], "1", false ) . ' /> Limited edition</label></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-upc">UPC / barcode <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-upc" name="upc" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="14" autocomplete="off" value="' . esc_attr( $values["upc"] ) . '" /></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-cut">Cut / runtime <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-cut" name="cut" type="text" maxlength="120" autocomplete="off" placeholder="Director’s cut, theatrical cut…" value="' . esc_attr( $values["cut"] ) . '" />';
	$html .= '<input id="' . esc_attr( $uid ) . '-runtime" name="runtime" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="4" autocomplete="off" placeholder="Minutes" value="' . esc_attr( $values["runtime"] ) . '" style="margin-top:.35rem" /></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-transfer">Transfer <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-transfer" name="transfer" type="text" maxlength="240" autocomplete="off" placeholder="New 4K restoration from the original camera negative" value="' . esc_attr( $values["transfer"] ) . '" /></p>';

	$html .= '<p class="abh-disc-field"><label for="' . esc_attr( $uid ) . '-mastering">Master lineage <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-mastering" name="mastering" type="text" maxlength="240" autocomplete="off" placeholder="Scan, restoration, and mastering chain" value="' . esc_attr( $values["mastering"] ) . '" /></p>';

	$html .= '<p class="abh-disc-field abh-disc-discs-field"><label for="' . esc_attr( $uid ) . '-discs">Discs <span>(optional)</span></label>';
	$html .= '<input id="' . esc_attr( $uid ) . '-discs" name="discs" type="text" maxlength="' . (int) ( function_exists( "abh_disc_discs_max" ) ? abh_disc_discs_max() : 200 ) . '" autocomplete="off" placeholder="Three-disc set (1 BD-100, 2 BD-50)" value="' . esc_attr( $values["discs"] ) . '" /></p>';

	if ( $staff ) {
		$html .= '<p class="abh-disc-field abh-disc-public-note-field"><label for="' . esc_attr( $uid ) . '-public-note">Public note <span>(admin only, shown on the page)</span></label>';
		$html .= '<textarea id="' . esc_attr( $uid ) . '-public-note" name="public_note" rows="3" maxlength="' . (int) abh_disc_staff_note_max() . '" placeholder="A note every visitor can read, e.g. slipcover, booklet, or known issues.">' . esc_textarea( $public_note ) . "</textarea></p>";
		$html .= '<p class="abh-disc-field abh-disc-staff-note-field"><label for="' . esc_attr( $uid ) . '-staff-note">Staff note <span>(admin only, private)</span></label>';
		$html .= '<textarea id="' . esc_attr( $uid ) . '-staff-note" name="staff_note" rows="3" maxlength="' . (int) abh_disc_staff_note_max() . '" placeholder="Private notes about this pressing. Not shown on the public page.">' . esc_textarea( $staff_note ) . "</textarea></p>";
	}

	$html .= "</div></details>";

	$html .= '<p class="abh-disc-submit"><button type="submit" class="abh-submit button">' . ( $is_edit ? "Save changes" : "Add edition" ) . "</button>";
	if ( $is_edit ) {
		$html .= '<button type="button" class="abh-disc-cancel">Cancel</button>';
	}
	$html .= "</p>";
	$html .= "</form>";
	return $html;
}

function abh_disc_label_script() {
	return <<<'JS'
(function () {
  var correctGlobalsBound = false;

  function bindLabelCombo(form) {
    var input = form.querySelector('input[name="label"]');
    var combo = form.querySelector(".abh-disc-label-combo");
    var list = form.querySelector(".abh-disc-label-suggest");
    if (!input || !combo || !list || combo.getAttribute("data-abh-bound")) return;
    combo.setAttribute("data-abh-bound", "1");
    var labels = (typeof abhDiscLabels !== "undefined" && Array.isArray(abhDiscLabels)) ? abhDiscLabels : [];
    if (!labels.length) {
      try {
        labels = JSON.parse(combo.getAttribute("data-labels") || "[]");
      } catch (e) {
        labels = [];
      }
    }
    if (!Array.isArray(labels)) labels = [];
    var canHide = combo.getAttribute("data-can-hide") === "1";
    var shown = [];
    var active = -1;

    function norm(s) {
      return String(s || "").toLowerCase();
    }
    function filter(q) {
      q = norm(q).trim();
      var starts = [];
      var contains = [];
      labels.forEach(function (name) {
        var n = norm(name);
        if (!q) {
          starts.push(name);
          return;
        }
        if (n.indexOf(q) === 0) starts.push(name);
        else if (n.indexOf(q) !== -1) contains.push(name);
      });
      return starts.concat(contains).slice(0, 12);
    }
    function placeList() {
      var r = input.getBoundingClientRect();
      list.style.position = "fixed";
      list.style.left = Math.round(r.left) + "px";
      list.style.top = Math.round(r.bottom + 4) + "px";
      list.style.width = Math.round(r.width) + "px";
      list.style.zIndex = "100000";
    }
    function hideList() {
      list.hidden = true;
      list.innerHTML = "";
      shown = [];
      active = -1;
      input.setAttribute("aria-expanded", "false");
      if (list.parentNode !== combo) {
        combo.appendChild(list);
      }
    }
    function paintActive() {
      Array.prototype.forEach.call(list.querySelectorAll("li[data-index]"), function (li, i) {
        li.classList.toggle("is-active", i === active);
      });
    }
    function showList(html) {
      list.innerHTML = html;
      if (list.parentNode !== document.body) {
        document.body.appendChild(list);
      }
      list.hidden = false;
      placeList();
      input.setAttribute("aria-expanded", "true");
    }
    function render(q) {
      shown = filter(q);
      active = -1;
      if (!shown.length) {
        if (String(q || "").trim()) {
          showList('<li class="abh-disc-label-empty">No saved match — use this name</li>');
          return;
        }
        hideList();
        return;
      }
      showList(shown.map(function (name, i) {
        var safe = String(name).replace(/&/g, "&amp;").replace(/</g, "&lt;");
        var raw = String(name).replace(/&/g, "&amp;").replace(/"/g, "&quot;");
        var del = canHide
          ? '<button type="button" class="abh-disc-label-remove" data-label="' + raw + '" aria-label="Remove ' + safe + ' from saved labels">&times;</button>'
          : "";
        return '<li data-index="' + i + '"><button type="button" class="abh-disc-label-pick">' + safe + "</button>" + del + "</li>";
      }).join(""));
    }
    function choose(index) {
      if (!shown[index]) return;
      input.value = shown[index];
      hideList();
      input.focus();
    }
    function hideLabel(name) {
      if (!name) return;
      if (!window.confirm('Remove "' + name + '" from the shared labels? Editions that already use it will keep the text.')) return;
      var post = document.createElement("form");
      post.method = "post";
      post.action = (combo.getAttribute("data-action") || "") + "#abh-discs";
      function hidden(n, v) {
        var i = document.createElement("input");
        i.type = "hidden";
        i.name = n;
        i.value = v;
        post.appendChild(i);
      }
      hidden("abh_disc_action", "hide_label");
      hidden("abh_disc_movie", combo.getAttribute("data-movie") || "");
      hidden("abh_disc_nonce", combo.getAttribute("data-nonce") || "");
      hidden("label", name);
      document.body.appendChild(post);
      post.submit();
    }

    input.addEventListener("focus", function () {
      render(input.value);
    });
    input.addEventListener("input", function () {
      render(input.value);
    });
    input.addEventListener("keydown", function (e) {
      if (list.hidden && (e.key === "ArrowDown" || e.key === "ArrowUp")) {
        render(input.value);
      }
      if (list.hidden) return;
      if (e.key === "ArrowDown") {
        e.preventDefault();
        active = Math.min(shown.length - 1, active + 1);
        paintActive();
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        active = Math.max(0, active - 1);
        paintActive();
      } else if (e.key === "Enter" && active >= 0) {
        e.preventDefault();
        choose(active);
      } else if (e.key === "Escape") {
        hideList();
      }
    });
    list.addEventListener("mousedown", function (e) {
      var del = e.target.closest(".abh-disc-label-remove");
      if (del) {
        e.preventDefault();
        hideLabel(del.getAttribute("data-label") || "");
        return;
      }
      var li = e.target.closest("li[data-index]");
      if (!li) return;
      e.preventDefault();
      choose(parseInt(li.getAttribute("data-index"), 10));
    });
    document.addEventListener("click", function (e) {
      if (!combo.contains(e.target) && !list.contains(e.target)) hideList();
    });
    window.addEventListener("resize", function () {
      if (!list.hidden) placeList();
    });
    window.addEventListener("scroll", function () {
      if (!list.hidden) placeList();
    }, true);
  }

  function clearCorrectionPlacement(form) {
    form.style.position = "";
    form.style.left = "";
    form.style.right = "";
    form.style.top = "";
    form.style.bottom = "";
    form.style.maxHeight = "";
    form.style.overflowY = "";
  }

  function correctionTopInset() {
    var inset = 8;
    var header = document.querySelector(".navigation-outer-wrapper");
    if (!header) return inset;
    var position = window.getComputedStyle(header).position;
    if (position !== "sticky" && position !== "fixed") return inset;
    var rect = header.getBoundingClientRect();
    if (rect.height > 0 && rect.bottom > 0) {
      inset = Math.max(inset, Math.ceil(rect.bottom) + 8);
    }
    return inset;
  }

  function placeCorrectionForm(box) {
    var form = box && box.querySelector(".abh-disc-correct-form");
    if (!form) return;
    clearCorrectionPlacement(form);
    if (!box.open || window.innerWidth <= 600) return;

    var margin = 8;
    var gap = 6;
    var topInset = correctionTopInset();
    var anchor = box.getBoundingClientRect();
    var formWidth = form.offsetWidth;
    var formHeight = form.offsetHeight;
    var viewportWidth = window.innerWidth;
    var viewportHeight = window.innerHeight;
    var visibleHeight = Math.max(0, viewportHeight - topInset - margin);
    var left = Math.max(margin, Math.min(anchor.right - formWidth, viewportWidth - margin - formWidth));
    var below = anchor.bottom + gap;
    var above = anchor.top - gap;
    var spaceBelow = Math.min(visibleHeight, viewportHeight - margin - below);
    var spaceAbove = Math.min(visibleHeight, above - topInset);
    var openBelow = spaceBelow >= formHeight || spaceBelow >= spaceAbove;
    var available = Math.max(0, openBelow ? spaceBelow : spaceAbove);
    var height = Math.min(formHeight, available);
    var top = openBelow ? below : above - height;

    if (formHeight - available > 1) {
      var formStyle = window.getComputedStyle(form);
      var frameHeight = parseFloat(formStyle.paddingTop) + parseFloat(formStyle.paddingBottom)
        + parseFloat(formStyle.borderTopWidth) + parseFloat(formStyle.borderBottomWidth);
      form.style.maxHeight = Math.max(0, Math.floor(available - frameHeight)) + "px";
      form.style.overflowY = "auto";
    }
    form.style.position = "fixed";
    form.style.left = Math.round(left) + "px";
    form.style.right = "auto";
    form.style.top = Math.round(Math.max(topInset, Math.min(top, viewportHeight - margin - height))) + "px";
    form.style.bottom = "auto";
  }

  function placeOpenCorrectionForm() {
    var open = document.querySelector("details.abh-disc-correct-box[open]");
    if (open) placeCorrectionForm(open);
  }

  function closeCorrectBox(box, focusSummary) {
    if (!box || !box.open) return;
    box.removeAttribute("open");
    if (focusSummary) {
      var summary = box.querySelector("summary");
      if (summary) summary.focus();
    }
  }

  function bindCorrectionBoxes() {
    document.querySelectorAll("details.abh-disc-correct-box").forEach(function (box) {
      if (box.getAttribute("data-abh-bound")) return;
      box.setAttribute("data-abh-bound", "1");
      box.addEventListener("click", function (e) {
        if (e.target.closest(".abh-disc-correct-close")) {
          e.preventDefault();
          closeCorrectBox(box, true);
        }
      });
      box.addEventListener("toggle", function () {
        if (!box.open) return;
        document.querySelectorAll("details.abh-disc-correct-box").forEach(function (other) {
          if (other !== box && other.open) other.removeAttribute("open");
        });
        placeCorrectionForm(box);
      });
    });
    if (correctGlobalsBound) return;
    correctGlobalsBound = true;
    document.addEventListener("keydown", function (e) {
      if (e.key !== "Escape") return;
      var open = document.querySelector("details.abh-disc-correct-box[open]");
      if (!open) return;
      e.preventDefault();
      closeCorrectBox(open, true);
    });
    document.addEventListener("click", function (e) {
      var open = document.querySelector("details.abh-disc-correct-box[open]");
      if (!open || open.contains(e.target)) return;
      closeCorrectBox(open, false);
    });
    window.addEventListener("resize", placeOpenCorrectionForm);
    window.addEventListener("scroll", placeOpenCorrectionForm, { passive: true });
  }

  function bindAll() {
    document.querySelectorAll(".abh-disc-form").forEach(bindLabelCombo);
    bindCorrectionBoxes();
    document.querySelectorAll(".abh-disc-cancel").forEach(function (btn) {
      if (btn.getAttribute("data-abh-bound")) {
        return;
      }
      btn.setAttribute("data-abh-bound", "1");
      btn.addEventListener("click", function (e) {
        e.preventDefault();
        var form = btn.closest("form");
        if (form && form.reset) {
          form.reset();
        }
        var box = btn.closest("details");
        if (box) {
          box.removeAttribute("open");
        }
      });
    });
    document.querySelectorAll("details.abh-disc-edit").forEach(function (box) {
      if (box.getAttribute("data-abh-bound")) {
        return;
      }
      box.setAttribute("data-abh-bound", "1");
      box.addEventListener("toggle", function () {
        if (!box.open) {
          return;
        }
        document.querySelectorAll("details.abh-disc-edit").forEach(function (other) {
          if (other === box || !other.open) {
            return;
          }
          other.removeAttribute("open");
          var form = other.querySelector("form");
          if (form && form.reset) {
            form.reset();
          }
        });
      });
    });
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindAll);
  } else {
    bindAll();
  }
})();
JS;
}

add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() || ! is_singular( "movie" ) ) {
			return;
		}
		wp_register_script( "abh-disc-labels", false, array(), "1.1", true );
		wp_enqueue_script( "abh-disc-labels" );
		wp_localize_script( "abh-disc-labels", "abhDiscLabels", array_values( abh_disc_known_labels() ) );
		wp_add_inline_script( "abh-disc-labels", abh_disc_label_script() );
	}
);

/**
 * 4K and Blu-ray stay in the open list unless they are already old enough to
 * shop on eBay. DVD is out of print unless the row itself is dated within the
 * last eight years — an undated Miramax DVD is not still on the shelf.
 * Vintage formats always go behind More editions.
 *
 * @param WP_Post $disc
 * @return bool
 */
function abh_disc_is_in_print( $disc ) {
	$fields = array(
		"format" => abh_disc_meta( $disc->ID, "abh_disc_format" ),
		"year"   => abh_disc_meta( $disc->ID, "abh_disc_year" ),
	);
	$format = sanitize_key( (string) $fields["format"] );
	if ( function_exists( "abh_edition_format_is_obsolete" ) && abh_edition_format_is_obsolete( $format ) ) {
		return false;
	}
	if ( function_exists( "abh_ebay_should_link_edition" ) && abh_ebay_should_link_edition( $fields ) ) {
		return false;
	}
	if ( $format === "dvd" ) {
		$year = (int) $fields["year"];
		if ( $year < 1900 ) {
			return false;
		}
		if ( function_exists( "abh_ebay_edition_age" ) && abh_ebay_edition_age( $fields ) > 8 ) {
			return false;
		}
	}
	return true;
}

function abh_disc_markup( $movie_id = 0, $compact = false ) {
	$movie_id = $movie_id ? (int) $movie_id : (int) get_the_ID();
	if ( $movie_id < 1 ) {
		return "";
	}
	$discs  = abh_disc_query( $movie_id );
	$code   = ! $compact && ! empty( $_GET["abh_disc"] ) ? sanitize_key( wp_unslash( $_GET["abh_disc"] ) ) : "";
	$open   = ( ( $code === "error" && abh_disc_request_id() < 1 ) || $code === "label_hidden" ) ? " open" : "";
	$owns_movie = is_user_logged_in()
		&& function_exists( "abh_collection_enabled" )
		&& abh_collection_enabled()
		&& function_exists( "abh_collection_user_owns_movie" )
		&& function_exists( "abh_collection_url" )
		&& abh_collection_user_owns_movie( $movie_id );
	$section_id = $compact ? "abh-discs-" . $movie_id : "abh-discs";
	$html       = '<section class="abh-discs" id="' . esc_attr( $section_id ) . '" aria-label="Physical media">';
	static $disc_styles_printed = false;
	if ( ! $disc_styles_printed ) {
	$html  .= '<style>.abh-disc-fb-notes,.abh-disc-fb-notes p{float:none!important;word-spacing:normal!important;letter-spacing:normal!important}.abh-disc-shop{color:#2A4657!important;font-size:.8rem;font-weight:700;text-decoration:underline!important;text-underline-offset:2px;background:none!important;padding:0!important}.abh-disc-shop:hover,.abh-disc-shop:focus{color:#D48B1F!important}.abh-disc-ebay-note{margin:8px 0 0;color:#919191;font-size:.72rem;line-height:1.3}.abh-disc-own-form{margin:0;display:inline-flex}.abh-disc-own{display:inline-flex;align-items:center;gap:.25rem;padding:2px 0;border:0;background:none!important;color:#2A4657!important;font:inherit;font-size:.72rem;font-weight:700;cursor:pointer;text-decoration:underline;text-underline-offset:2px}button.abh-disc-own:hover,button.abh-disc-own:focus{color:#D48B1F!important}.abh-disc-own span{color:inherit!important;line-height:1}.abh-disc-own.is-owned{display:inline-flex;align-items:center;justify-content:center;gap:4px;height:24px;box-sizing:border-box;padding:0 8px;border:1px solid rgba(42,70,87,.18);border-radius:999px;background:#eef2f4!important;line-height:1;text-decoration:none;white-space:nowrap;cursor:default}.abh-disc-correct-box{position:relative;display:inline-flex;margin:0}.abh-disc-card--correct{position:relative;padding-right:40px!important}.abh-disc-correct-box{position:absolute;top:5px;right:4px;z-index:4;margin:0}.abh-disc-correct-box>summary{list-style:none;display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;padding:0;border:0;border-radius:50%;background:transparent;color:#D48B1F;cursor:pointer}.abh-disc-correct-box>summary::-webkit-details-marker{display:none}.abh-disc-correct-box>summary svg{display:block;width:14px;height:14px}.abh-disc-correct-box>summary:hover,.abh-disc-correct-box>summary:focus,.abh-disc-correct-box[open]>summary{background:rgba(212,139,31,.18);color:#e6a03a;outline:none}html[data-abh-theme=dark] .abh-disc-correct-box>summary{color:var(--abh-gold)}html[data-abh-theme=dark] .abh-disc-correct-box>summary:hover,html[data-abh-theme=dark] .abh-disc-correct-box>summary:focus,html[data-abh-theme=dark] .abh-disc-correct-box[open]>summary{color:var(--abh-gold)}.abh-disc-correct-form{position:absolute;right:0;top:calc(100% + 6px);z-index:50;width:min(320px,80vw);padding:12px;background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:12px;box-shadow:0 12px 28px rgba(0,0,0,.18)}.abh-disc-correct-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 .7rem;padding:0 0 .45rem;border-bottom:1px solid rgba(42,70,87,.12)}.abh-disc-correct-head span{font-size:.8rem;font-weight:800;color:#2A4657}.abh-disc-correct-close{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:32px;height:32px;padding:0;border:0!important;border-radius:50%;background:transparent!important;box-shadow:none!important;color:#6b7c86!important;font-family:inherit;font-size:1.5rem;font-weight:400;line-height:1;cursor:pointer;appearance:none;-webkit-appearance:none;outline:none!important}.abh-disc-correct-close:hover,.abh-disc-correct-close:focus,.abh-disc-correct-close:focus-visible,.abh-disc-correct-close:active{background:transparent!important;box-shadow:none!important;color:#2A4657!important;outline:none!important}.abh-disc-correct-close:focus-visible{outline:2px solid #2A4657!important;outline-offset:2px}.abh-disc-correct-form .abh-disc-field{margin:0 0 .65rem}.abh-disc-correct-form label{display:block;font-size:.76rem;font-weight:700;color:#2A4657}.abh-disc-correct-form textarea,.abh-disc-correct-form input[type=url]{width:100%;box-sizing:border-box;margin-top:.25rem;padding:.45rem .55rem;border:1px solid #c5d0d6;border-radius:8px;font:inherit;font-size:.82rem;color:#304657;background:#fff}.abh-disc-correct-form textarea:focus,.abh-disc-correct-form input[type=url]:focus{outline:2px solid #2a4657;outline-offset:1px;border-color:#2a4657}html[data-abh-theme=dark] .abh-disc-correct-form{background:#142b38;border-color:rgba(238,244,248,.2)}html[data-abh-theme=dark] .abh-disc-correct-head{border-bottom-color:rgba(238,244,248,.16)}html[data-abh-theme=dark] .abh-disc-correct-head span{color:#eef4f8}html[data-abh-theme=dark] .abh-disc-correct-close{color:var(--abh-muted)!important}html[data-abh-theme=dark] .abh-disc-correct-close:hover,html[data-abh-theme=dark] .abh-disc-correct-close:focus,html[data-abh-theme=dark] .abh-disc-correct-close:focus-visible,html[data-abh-theme=dark] .abh-disc-correct-close:active{color:var(--abh-gold)!important}html[data-abh-theme=dark] .abh-disc-correct-close:focus-visible{outline-color:var(--abh-gold)!important}html[data-abh-theme=dark] .abh-disc-correct-form label{color:#eef4f8}html[data-abh-theme=dark] .abh-disc-correct-form textarea,html[data-abh-theme=dark] .abh-disc-correct-form input[type=url]{background:#0b1c26;border-color:rgba(238,244,248,.24);color:#eef4f8}@media (max-width:600px){.abh-disc-correct-form{position:static;width:100%;margin-top:6px;box-shadow:none;}.abh-disc-correct-form .abh-disc-submit{display:block;margin:0;}}.abh-disc-toolbar{display:flex;align-items:flex-start;flex-wrap:wrap;gap:.35rem 1.35rem;margin:8px 0 0}.abh-disc-toolbar .abh-disc-add{margin:0;flex:1 1 auto;min-width:0}.abh-disc-toolbar .abh-discs-login{margin:0;flex:0 1 auto}.abh-disc-correct{flex:0 0 auto;font-size:.88rem;font-weight:600;color:#D48B1F;text-decoration:underline;text-underline-offset:3px;white-space:nowrap}.abh-disc-correct:hover,.abh-disc-correct:focus{color:#2A4657}.abh-disc-label-field{overflow:visible;position:relative;z-index:5}.abh-disc-label-combo{position:relative;display:block}.abh-disc-label-suggest{position:fixed;z-index:100000;margin:0;padding:6px 0;list-style:none;background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:12px;box-shadow:0 12px 28px rgba(0,0,0,.18);max-height:340px;overflow:auto}.abh-disc-label-suggest:not([hidden]){display:block!important}.abh-disc-label-suggest li{display:flex;align-items:center;margin:0;padding:0}.abh-disc-label-suggest .abh-disc-label-pick{flex:1 1 auto;display:block;width:100%;padding:8px 12px;border:0;background:transparent;text-align:left;cursor:pointer;color:#2A4657;font:inherit;font-size:13px;font-weight:700;line-height:1.25}.abh-disc-label-suggest li.is-active .abh-disc-label-pick,.abh-disc-label-suggest .abh-disc-label-pick:hover{background:#f6f1e6}.abh-disc-label-suggest .abh-disc-label-empty{padding:10px 12px;font-size:13px;color:#6b7c86}.abh-disc-label-suggest .abh-disc-label-remove{flex:0 0 auto;margin:0 6px 0 0;padding:4px 8px;border:0;background:transparent;color:#6b7c86;font-size:1rem;line-height:1;cursor:pointer}.abh-disc-label-suggest .abh-disc-label-remove:hover{color:#8a3b2b}.abh-disc-set{margin:4px 0 0;color:#2A4657;font-size:.78rem;font-weight:600}.abh-discs-head{display:flex;align-items:center;justify-content:space-between;gap:8px 14px;flex-wrap:wrap;margin:0 0 8px}.abh-discs-head .abh-discs-title{margin:0}.abh-discs-collection-link{flex:0 0 auto;margin:0;padding:0;border:0;background:none;color:#2A4657!important;font:inherit;font-size:.78rem;font-weight:700;letter-spacing:.02em;text-decoration:underline;text-underline-offset:3px}.abh-discs-collection-link:hover,.abh-discs-collection-link:focus{color:#D48B1F!important}html[data-abh-theme=dark] .abh-discs-collection-link{color:var(--abh-gold)!important}html[data-abh-theme=dark] .abh-disc-own{color:var(--abh-text)!important}html[data-abh-theme=dark] .abh-disc-own.is-owned{background:rgba(255,255,255,.08)!important;border-color:rgba(238,244,248,.22);color:var(--abh-muted)!important}@media (max-width:600px){.abh-discs-head{gap:6px 10px}.abh-disc-row{flex-wrap:wrap}.abh-disc-row .abh-disc-trust{white-space:normal}}</style>';
	$html  .= '<style>.abh-disc-catalog{font-weight:600}.abh-disc-release{margin:4px 0 0!important;color:#2A4657!important;font-size:.82rem!important;font-weight:600!important;line-height:1.35}.abh-disc-transfer{margin:3px 0 0!important;color:#6b7c86!important;font-size:.76rem!important;line-height:1.4}.abh-disc-transfer span{font-weight:700;color:#2A4657}.abh-disc-card{flex-direction:column;flex-wrap:nowrap;align-items:stretch;gap:2px}.abh-disc-row{display:flex;align-items:baseline;gap:8px 12px;width:100%;min-width:0}.abh-disc-row .abh-disc-main{flex:1 1 auto;min-width:0}.abh-disc-row .abh-disc-trust{flex:0 1 auto;margin:0!important;white-space:nowrap}.abh-disc-trust{display:flex;flex-wrap:nowrap;align-items:baseline;gap:3px 8px;margin:0!important;font-size:.72rem!important;line-height:1.35;color:#6b7c86!important}.abh-disc-status{display:inline-block;padding:1px 6px;border-radius:999px;font-weight:700;letter-spacing:.02em;text-transform:uppercase;font-size:.62rem}.abh-disc-status--unverified{background:#f0f0f1;color:#50575e}.abh-disc-status--verified{background:#edfaef;color:#1e6b34}.abh-disc-status--disputed{background:#fcf0f1;color:#b32d2e}.abh-disc-trust-source{color:#6b7c86!important;text-decoration:none!important}.abh-disc-trust-source--host,.abh-disc-trust-source--none{color:#8c8f94!important;text-decoration:none!important}.abh-disc-trust-note{color:#50575e!important}html[data-abh-theme="dark"] .abh-disc-release,html[data-abh-theme="dark"] .abh-disc-transfer span{color:var(--abh-text)!important}html[data-abh-theme="dark"] .abh-disc-transfer,html[data-abh-theme="dark"] .abh-disc-trust,html[data-abh-theme="dark"] .abh-disc-trust-note{color:var(--abh-muted)!important}html[data-abh-theme="dark"] .abh-disc-trust-source,html[data-abh-theme="dark"] .abh-disc-trust-source--host{color:#8fa6b4!important}html[data-abh-theme="dark"] .abh-disc-status--unverified{background:rgba(255,255,255,.1);color:var(--abh-muted)}html[data-abh-theme="dark"] .abh-disc-status--verified{background:rgba(46,160,67,.2);color:#9be3a9}html[data-abh-theme="dark"] .abh-disc-status--disputed{background:rgba(214,54,56,.2);color:#ffb3b5}.abh-disc-shelf{display:flex;flex-wrap:wrap;align-items:center;gap:14px;margin:14px 0 4px;padding:12px 14px;border:1px solid rgba(244,193,90,.35);border-radius:16px;background:linear-gradient(180deg,#1a3342 0%,#122733 100%)}.abh-disc-spines{position:relative;width:46px;height:36px;flex:0 0 auto}.abh-disc-spines span{position:absolute;bottom:0;width:10px;height:32px;border-radius:2px 2px 0 0;background:linear-gradient(180deg,#F4C15A,#8a5a12);box-shadow:inset -2px 0 0 rgba(0,0,0,.25)}.abh-disc-spines span:nth-child(1){left:4px;height:26px;transform:rotate(-8deg)}.abh-disc-spines span:nth-child(2){left:16px;height:34px}.abh-disc-spines span:nth-child(3){left:28px;height:24px;transform:rotate(7deg);background:linear-gradient(180deg,#e8eef2,#6b7c86)}.abh-disc-shelf-copy{display:flex;flex-direction:column;gap:2px;flex:1 1 8rem;min-width:0;color:#eef4f8}.abh-disc-shelf-copy strong{font-size:.95rem}.abh-disc-shelf-copy span{color:#9fb2bd;font-size:.8rem}.abh-disc-shelf .abh-guest-unlock{margin-left:auto}</style>';
		$disc_styles_printed = true;
	}
	$html  .= '<div class="abh-discs-head"><p class="abh-discs-title">Physical media</p>';
	if ( $owns_movie ) {
		$html .= '<a class="abh-discs-collection-link" href="' . esc_url( abh_collection_url() ) . '">View Collection</a>';
	}
	$html .= "</div>";
	if ( ! $compact ) {
		$html .= abh_disc_notice_html();
	}
	$rows = function_exists( "abh_edition_rows_for_movie" ) ? abh_edition_rows_for_movie( $movie_id ) : array();
	$ebay_earlier = function_exists( "abh_disc_shop_links_enabled" ) && abh_disc_shop_links_enabled()
		&& function_exists( "abh_physical_has_earlier_editions" ) && abh_physical_has_earlier_editions( $rows )
		&& function_exists( "abh_ebay_earlier_link_html" );
	$ebay_vintage = false;
	$amazon_shop  = false;
	$in_print     = array();
	$older        = array();
	foreach ( $discs as $disc ) {
		if ( abh_disc_is_in_print( $disc ) ) {
			$in_print[] = $disc;
		} else {
			$older[] = $disc;
		}
	}
	$append_cards = static function ( $list ) use ( &$html, &$ebay_vintage, &$amazon_shop, $movie_id ) {
		foreach ( $list as $disc ) {
			$html       .= abh_disc_card_html( $disc, $movie_id );
			$shop_fields = array(
				"format" => abh_disc_meta( $disc->ID, "abh_disc_format" ),
				"year"   => abh_disc_meta( $disc->ID, "abh_disc_year" ),
			);
			if ( function_exists( "abh_ebay_should_link_edition" ) && abh_ebay_should_link_edition( $shop_fields ) ) {
				$ebay_vintage = true;
			}
			if ( function_exists( "abh_amazon_should_link_edition" ) && abh_amazon_should_link_edition( $shop_fields ) ) {
				$amazon_shop = true;
			}
		}
	};
	// Two editions sit above the fold, not one: a film that exists on both a
	// DVD and a Blu-ray should say so before the reader opens anything, and it
	// is the second card that tells them which of the two to look for. The
	// bench fills in-print first, so capping it never buries a disc you could
	// still buy behind one you could only find used.
	$shown  = array();
	$folded = array();
	foreach ( array_merge( $in_print, $older ) as $disc ) {
		if ( count( $shown ) < 2 ) {
			$shown[] = $disc;
		} else {
			$folded[] = $disc;
		}
	}
	if ( ! $discs && ! $ebay_earlier ) {
		$empty = 'No DVD, Blu-ray, or other disc editions listed yet.';
		if ( is_user_logged_in() ) {
			$empty .= ' Add one if you own it.';
		}
		$html .= '<p class="abh-discs-empty">' . esc_html( $empty ) . '</p>';
	} elseif ( $shown ) {
		$html .= '<div class="abh-disc-list">';
		$append_cards( $shown );
		if ( $compact && $ebay_earlier ) {
			$html .= abh_ebay_earlier_link_html( $movie_id );
		}
		$html .= "</div>";
	} elseif ( $compact && $ebay_earlier ) {
		$html .= abh_ebay_earlier_link_html( $movie_id );
	}
	$toolbar = "";
	if ( $compact ) {
		$movie_url = get_permalink( $movie_id );
		if ( $movie_url ) {
			$toolbar  = '<p class="abh-disc-toolbar">';
			$toolbar .= '<a class="abh-disc-correct" href="' . esc_url( $movie_url . "#abh-discs" ) . '">Add or correct an edition</a>';
			$toolbar .= "</p>";
		}
	} else {
		$toolbar  = '<div class="abh-disc-toolbar">';
		if ( is_user_logged_in() ) {
			$toolbar .= '<details class="abh-disc-add"' . $open . ">";
			$toolbar .= "<summary>Add an edition</summary>";
			$toolbar .= abh_disc_form_html( $movie_id );
			$toolbar .= "</details>";
		} else {
			$login    = wp_login_url( get_permalink( $movie_id ) . "#abh-discs" );
			$toolbar .= '<a class="abh-disc-correct abh-discs-login" href="' . esc_url( $login ) . '">Sign in to add or correct an edition</a>';
		}
		$toolbar .= "</div>";
	}
	// The fold only exists when it hides something: a third edition, or the
	// link to earlier ones. Adding and correcting travel with everything past
	// the first two editions, so they go under More editions when there is
	// anything there to group them with -- but a film with one or two editions
	// has nothing to hide, and More editions would be a summary over an empty
	// shelf with the guest's invitation or the member's Add an edition form
	// waiting behind it. Then the toolbar stands in the open, as it does on a
	// film with nothing listed at all.
	$has_fold     = (bool) $folded || ( ! $compact && $ebay_earlier );
	$fold_toolbar = $has_fold && ! $compact;
	$more_open    = $open !== "" ? " open" : "";
	if ( $has_fold ) {
		$html .= '<details class="abh-disc-more"' . $more_open . ">";
		$html .= "<summary>More editions</summary>";
		$html .= '<div class="abh-disc-list">';
		$append_cards( $folded );
		if ( ! $compact && $ebay_earlier ) {
			$html .= abh_ebay_earlier_link_html( $movie_id );
		}
		$html .= "</div>";
		if ( $fold_toolbar ) {
			$html .= $toolbar;
		}
		$html .= "</details>";
	}
	if ( ! $fold_toolbar ) {
		$html .= $toolbar;
	}
	if ( ! $compact && ! is_user_logged_in() && $discs ) {
		$html .= '<div class="abh-disc-shelf">';
		$html .= '<span class="abh-disc-spines" aria-hidden="true"><span></span><span></span><span></span></span>';
		$html .= '<span class="abh-disc-shelf-copy"><strong>Start your collection</strong><span>Add the editions you own.</span></span>';
		$html .= '<button type="button" class="abh-submit button abh-gold-hover abh-guest-unlock abh-login-gate" data-login-title="Your collection" data-login-copy="Create a free account and add the editions you own to your collection.">Create an account</button>';
		$html .= '</div>';
	}
	if ( $ebay_vintage || $ebay_earlier ) {
		if ( function_exists( "abh_ebay_disclosure_html" ) ) {
			$html .= abh_ebay_disclosure_html();
		}
	}
	if ( $amazon_shop && function_exists( "abh_amazon_disclosure_html" ) ) {
		$html .= abh_amazon_disclosure_html();
	}
	$html .= "</section>";
	return $html;
}

function abh_disc_mention_script() {
	// Mentions are handled by abh/comments.php on movie pages.
	return "";
}

add_action(
	"add_meta_boxes",
	function () {
		add_meta_box(
			"abh_disc_details",
			"Disc details",
			function ( $post ) {
				wp_nonce_field( "abh_disc_admin", "abh_disc_admin_nonce" );
				$fields = array(
					"format"         => abh_disc_meta( $post->ID, "abh_disc_format" ),
					"country"        => abh_disc_match_country( abh_disc_meta( $post->ID, "abh_disc_country" ) ),
					"region"         => abh_disc_match_region( abh_disc_meta( $post->ID, "abh_disc_region" ) ),
					"label"          => abh_disc_meta( $post->ID, "abh_disc_label" ),
					"set"            => abh_disc_set_name( abh_disc_meta( $post->ID, "abh_disc_set" ) ),
					"year"           => abh_disc_meta( $post->ID, "abh_disc_year" ),
					"upc"            => abh_disc_meta( $post->ID, "abh_disc_upc" ),
					"catalog_number" => abh_disc_catalog_number( abh_disc_meta( $post->ID, "abh_disc_catalog_number" ) ),
					"edition_type"   => abh_disc_edition_type_key( abh_disc_meta( $post->ID, "abh_disc_edition_type" ) ),
					"limited"        => abh_disc_limited_flag( abh_disc_meta( $post->ID, "abh_disc_limited" ) ),
					"run_size"       => abh_disc_run_size( abh_disc_meta( $post->ID, "abh_disc_run_size" ) ),
					"transfer"       => abh_disc_short_text( abh_disc_meta( $post->ID, "abh_disc_transfer" ), 240 ),
					"mastering"      => abh_disc_short_text( abh_disc_meta( $post->ID, "abh_disc_mastering" ), 240 ),
					"cut"            => abh_disc_short_text( abh_disc_meta( $post->ID, "abh_disc_cut" ), 120 ),
					"runtime"        => abh_disc_runtime_minutes( abh_disc_meta( $post->ID, "abh_disc_runtime" ) ),
					"discs"          => abh_disc_normalize_discs( abh_disc_meta( $post->ID, "abh_disc_discs" ) ),
					"staff_note"     => abh_disc_staff_note( abh_disc_meta( $post->ID, "abh_disc_staff_note" ) ),
					"public_note"    => abh_disc_public_note( abh_disc_meta( $post->ID, "abh_disc_public_note" ) ),
				);
				$verification = abh_disc_verification_from_post( $post->ID );
				$parent       = (int) $post->post_parent;
				echo '<p><label>Movie post ID<br /><input type="number" name="abh_disc_parent" value="' . $parent . '" /></label></p>';
				echo '<p><label>Format<br /><select name="abh_disc_format">';
				foreach ( abh_disc_formats() as $key => $label ) {
					echo '<option value="' . esc_attr( $key ) . '"' . selected( $fields["format"], $key, false ) . ">" . esc_html( $label ) . "</option>";
				}
				echo "</select></label></p>";
				echo '<p><label>Country<br /><select name="abh_disc_country">';
				echo '<option value="">Country</option>';
				foreach ( abh_disc_countries() as $code => $name ) {
					echo '<option value="' . esc_attr( $code ) . '"' . selected( $fields["country"], $code, false ) . ">" . esc_html( $name ) . "</option>";
				}
				echo "</select></label></p>";
				echo '<p><label>Region<br /><select name="abh_disc_region">';
				echo '<option value="">None</option>';
				foreach ( abh_disc_regions() as $key => $name ) {
					echo '<option value="' . esc_attr( $key ) . '"' . selected( $fields["region"], $key, false ) . ">" . esc_html( $name ) . "</option>";
				}
				echo "</select></label></p>";
				echo '<p><label>Label<br /><input type="text" name="abh_disc_label" list="abh-disc-label-admin" value="' . esc_attr( $fields["label"] ) . '" class="widefat" maxlength="' . (int) abh_disc_label_max() . '" /></label></p>';
				echo '<datalist id="abh-disc-label-admin">';
				foreach ( abh_disc_known_labels() as $name ) {
					echo '<option value="' . esc_attr( $name ) . '"></option>';
				}
				echo "</datalist>";
				echo '<p><label>Catalog number<br /><input type="text" name="abh_disc_catalog_number" value="' . esc_attr( $fields["catalog_number"] ) . '" class="widefat" maxlength="64" placeholder="The label’s own catalog or SKU" /></label></p>';
				echo '<p><label>Box set<br /><input type="text" name="abh_disc_set" value="' . esc_attr( $fields["set"] ) . '" class="widefat" maxlength="' . (int) abh_disc_set_max() . '" placeholder="Only when this pressing ships in one" /></label></p>';
				echo '<p class="description">Name the set once, then put this edition on the other films it holds with <code>wp abh edition-share ' . (int) $post->ID . ' &lt;film-id&gt;…</code>. Every row in a set carries the box’s barcode or catalog number, so the set is the rows with that identifier.</p>';
				echo '<p><label>Edition type<br /><select name="abh_disc_edition_type">';
				echo '<option value="">Not recorded</option>';
				foreach ( abh_disc_edition_types() as $key => $label ) {
					echo '<option value="' . esc_attr( $key ) . '"' . selected( $fields["edition_type"], $key, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select></label></p>';
				echo '<p><label>Year<br /><input type="text" name="abh_disc_year" value="' . esc_attr( $fields["year"] ) . '" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" /></label></p>';
				echo '<p><label>UPC<br /><input type="text" name="abh_disc_upc" value="' . esc_attr( $fields["upc"] ) . '" inputmode="numeric" pattern="[0-9]*" maxlength="14" /></label></p>';
				echo '<p><label>Limited run size<br /><input type="text" name="abh_disc_run_size" value="' . esc_attr( $fields["run_size"] ) . '" inputmode="numeric" maxlength="7" placeholder="e.g. 3000" /> <span><input type="checkbox" name="abh_disc_limited" value="1"' . checked( $fields["limited"], "1", false ) . ' /> Limited edition</span></label></p>';
				echo '<p><label>Discs<br /><input type="text" name="abh_disc_discs" value="' . esc_attr( $fields["discs"] ) . '" class="widefat" maxlength="' . (int) ( function_exists( "abh_disc_discs_max" ) ? abh_disc_discs_max() : 200 ) . '" /></label></p>';
				echo '<p><label>Cut / runtime<br /><input type="text" name="abh_disc_cut" value="' . esc_attr( $fields["cut"] ) . '" class="widefat" maxlength="120" placeholder="Theatrical cut, director’s cut…" /> <input type="text" name="abh_disc_runtime" value="' . esc_attr( $fields["runtime"] ) . '" inputmode="numeric" maxlength="4" placeholder="Minutes" /></label></p>';
				echo '<p><label>Transfer<br /><input type="text" name="abh_disc_transfer" value="' . esc_attr( $fields["transfer"] ) . '" class="widefat" maxlength="240" placeholder="New 4K restoration from the original camera negative" /></label></p>';
				echo '<p><label>Master lineage<br /><input type="text" name="abh_disc_mastering" value="' . esc_attr( $fields["mastering"] ) . '" class="widefat" maxlength="240" placeholder="Scan, restoration, and mastering chain" /></label></p>';
				echo '<p><label>Public note (shown on the movie page)<br /><textarea name="abh_disc_public_note" class="widefat" rows="3" maxlength="' . (int) abh_disc_staff_note_max() . '">' . esc_textarea( $fields["public_note"] ) . "</textarea></label></p>";
				echo '<p><label>Staff note (admin only, not shown on the public page)<br /><textarea name="abh_disc_staff_note" class="widefat" rows="4" maxlength="' . (int) abh_disc_staff_note_max() . '">' . esc_textarea( $fields["staff_note"] ) . "</textarea></label></p>";
				echo '<p><label>Verification<br /><select name="abh_disc_verification">';
				foreach ( abh_disc_verification_states() as $key => $label ) {
					echo '<option value="' . esc_attr( $key ) . '"' . selected( $verification["state"], $key, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select></label></p>';
				echo '<p><label>Verification source<br /><input type="url" name="abh_disc_verification_url" value="' . esc_attr( $verification["url"] ) . '" class="widefat" placeholder="https://… (one trail is required for Verified or Disputed)" /></label></p>';
				echo '<p><label>Verification note<br /><textarea name="abh_disc_verification_note" class="widefat" rows="2" maxlength="280" placeholder="What was checked, or what contradicts the row">' . esc_textarea( $verification["note"] ) . '</textarea></label></p>';
				$editor_id = (int) get_post_meta( $post->ID, "abh_disc_edited_by", true );
				$edited_at = (int) get_post_meta( $post->ID, "abh_disc_edited_at", true );
				if ( $editor_id > 0 && $edited_at > 0 ) {
					$editor = get_userdata( $editor_id );
					$who    = $editor && $editor->user_login !== "" ? $editor->user_login : "#" . $editor_id;
					echo "<p>Last edited by <strong>" . esc_html( $who ) . "</strong> on " . esc_html( date_i18n( "F j, Y g:i a", $edited_at ) ) . ".</p>";
				}
				echo "<p>Move a published edition to <strong>Private</strong> or trash it to hide it from the movie page.</p>";
			},
			"abh_disc",
			"normal",
			"high"
		);
	}
);

add_action(
	"save_post_abh_disc",
	function ( $post_id ) {
		if ( defined( "DOING_AUTOSAVE" ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST["abh_disc_admin_nonce"] ) || ! wp_verify_nonce( wp_unslash( $_POST["abh_disc_admin_nonce"] ), "abh_disc_admin" ) ) {
			return;
		}
		if ( ! current_user_can( "edit_post", $post_id ) ) {
			return;
		}
		if ( isset( $_POST["abh_disc_parent"] ) ) {
			global $wpdb;
			$parent = (int) $_POST["abh_disc_parent"];
			$movie  = $parent ? get_post( $parent ) : null;
			if ( $movie && $movie->post_type === "movie" && (int) get_post_field( "post_parent", $post_id ) !== $parent ) {
				$wpdb->update(
					$wpdb->posts,
					array( "post_parent" => $parent ),
					array( "ID" => $post_id ),
					array( "%d" ),
					array( "%d" )
				);
				clean_post_cache( $post_id );
			}
		}
		$fields = abh_disc_sanitize_fields(
			array(
				"format"         => isset( $_POST["abh_disc_format"] ) ? $_POST["abh_disc_format"] : "",
				"country"        => isset( $_POST["abh_disc_country"] ) ? $_POST["abh_disc_country"] : "",
				"region"         => isset( $_POST["abh_disc_region"] ) ? $_POST["abh_disc_region"] : "",
				"label"          => isset( $_POST["abh_disc_label"] ) ? $_POST["abh_disc_label"] : "",
				"set"            => isset( $_POST["abh_disc_set"] ) ? $_POST["abh_disc_set"] : "",
				"year"           => isset( $_POST["abh_disc_year"] ) ? $_POST["abh_disc_year"] : "",
				"upc"            => isset( $_POST["abh_disc_upc"] ) ? $_POST["abh_disc_upc"] : "",
				"catalog_number" => isset( $_POST["abh_disc_catalog_number"] ) ? $_POST["abh_disc_catalog_number"] : "",
				"edition_type"   => isset( $_POST["abh_disc_edition_type"] ) ? $_POST["abh_disc_edition_type"] : "",
				"limited"        => isset( $_POST["abh_disc_limited"] ) ? $_POST["abh_disc_limited"] : "",
				"run_size"       => isset( $_POST["abh_disc_run_size"] ) ? $_POST["abh_disc_run_size"] : "",
				"transfer"       => isset( $_POST["abh_disc_transfer"] ) ? $_POST["abh_disc_transfer"] : "",
				"mastering"      => isset( $_POST["abh_disc_mastering"] ) ? $_POST["abh_disc_mastering"] : "",
				"cut"            => isset( $_POST["abh_disc_cut"] ) ? $_POST["abh_disc_cut"] : "",
				"runtime"        => isset( $_POST["abh_disc_runtime"] ) ? $_POST["abh_disc_runtime"] : "",
				"discs"          => isset( $_POST["abh_disc_discs"] ) ? $_POST["abh_disc_discs"] : "",
			)
		);
		$previous_set_key = abh_disc_meta( $post_id, "abh_disc_set_key" );
		update_post_meta( $post_id, "abh_disc_format", $fields["format"] );
		update_post_meta( $post_id, "abh_disc_country", $fields["country"] );
		update_post_meta( $post_id, "abh_disc_region", $fields["region"] );
		update_post_meta( $post_id, "abh_disc_label", $fields["label"] );
		update_post_meta( $post_id, "abh_disc_year", $fields["year"] );
		update_post_meta( $post_id, "abh_disc_upc", $fields["upc"] );
		update_post_meta( $post_id, "abh_disc_catalog_number", $fields["catalog_number"] );
		update_post_meta( $post_id, "abh_disc_edition_type", $fields["edition_type"] );
		update_post_meta( $post_id, "abh_disc_limited", $fields["limited"] );
		update_post_meta( $post_id, "abh_disc_run_size", $fields["run_size"] );
		update_post_meta( $post_id, "abh_disc_transfer", $fields["transfer"] );
		update_post_meta( $post_id, "abh_disc_mastering", $fields["mastering"] );
		update_post_meta( $post_id, "abh_disc_cut", $fields["cut"] );
		update_post_meta( $post_id, "abh_disc_runtime", $fields["runtime"] );
		update_post_meta( $post_id, "abh_disc_discs", $fields["discs"] );
		update_post_meta( $post_id, "abh_disc_set", $fields["set"] );
		update_post_meta( $post_id, "abh_disc_set_key", abh_disc_set_key( $fields ) );
		if ( abh_disc_is_staff() ) {
			abh_disc_write_verification(
				$post_id,
				abh_disc_verification(
					array(
						"verification"      => isset( $_POST["abh_disc_verification"] ) ? $_POST["abh_disc_verification"] : "",
						"verification_url"  => isset( $_POST["abh_disc_verification_url"] ) ? $_POST["abh_disc_verification_url"] : "",
						"verification_note" => isset( $_POST["abh_disc_verification_note"] ) ? $_POST["abh_disc_verification_note"] : "",
					)
				)
			);
			if ( array_key_exists( "abh_disc_staff_note", $_POST ) ) {
				abh_disc_write_staff_note( $post_id, wp_unslash( $_POST["abh_disc_staff_note"] ) );
			}
			if ( array_key_exists( "abh_disc_public_note", $_POST ) ) {
				abh_disc_write_public_note( $post_id, wp_unslash( $_POST["abh_disc_public_note"] ) );
			}
		}
		if ( $fields["label"] !== "" ) {
			abh_disc_unhide_label( $fields["label"] );
		}
		abh_disc_record_edit( $post_id );
		abh_disc_set_sync( $post_id, $previous_set_key );
	}
);

add_filter(
	"manage_abh_disc_posts_columns",
	function ( $cols ) {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( $key === "title" ) {
				$new["abh_movie"]  = "Movie";
				$new["abh_format"] = "Format";
			}
		}
		return $new;
	}
);

add_action(
	"manage_abh_disc_posts_custom_column",
	function ( $col, $post_id ) {
		if ( $col === "abh_movie" ) {
			$parent = (int) get_post_field( "post_parent", $post_id );
			$movie  = $parent ? get_post( $parent ) : null;
			if ( $movie ) {
				echo '<a href="' . esc_url( get_edit_post_link( $parent ) ) . '">' . esc_html( get_the_title( $parent ) ) . "</a>";
			} else {
				echo "—";
			}
		}
		if ( $col === "abh_format" ) {
			$label = abh_disc_format_label( abh_disc_meta( $post_id, "abh_disc_format" ) );
			echo esc_html( $label !== "" ? $label : "—" );
		}
	},
	10,
	2
);

/**
 * Disc edition rows already saved on a movie.
 *
 * @param int $movie_id
 * @return array[]
 */
function abh_edition_rows_for_movie( $movie_id ) {
	$rows = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$fields       = abh_edition_fields_from_post( $post->ID );
		$fields["id"] = (int) $post->ID;
		// Provenance rides beside the fields for the editor to draw a Sources
		// line, and is never posted back as a field: the save path reads it from
		// the row and keeps the first reading. See abh_disc_provenance().
		$fields = array_merge( $fields, abh_disc_provenance_from_post( $post->ID ) );
		$fields = array_merge( $fields, abh_disc_verification_from_post( $post->ID ) );
		$fields["source_label"] = abh_disc_provenance_label( $fields );
		$rows[] = $fields;
	}
	return $rows;
}

/**
 * Disc edition rows posted from Compose or the movie editor.
 *
 * @param array|null $src
 * @return array[]
 */
function abh_edition_rows_from_request( $src = null ) {
	if ( $src === null ) {
		$src = isset( $_POST["abh_editions"] ) ? wp_unslash( $_POST["abh_editions"] ) : array();
	}
	if ( ! is_array( $src ) ) {
		return array();
	}
	$out = array();
	foreach ( $src as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$fields       = abh_disc_sanitize_fields( $row );
		$fields["id"] = isset( $row["id"] ) ? (int) $row["id"] : 0;
		if ( $fields["format"] === "" && $fields["label"] === "" && $fields["year"] === "" ) {
			continue;
		}
		// The row carries its provenance in hidden inputs, so a search result
		// saved from the editor keeps the catalog and page it came from.
		$fields = array_merge( $fields, abh_disc_provenance( $row ) );
		// Verification is posted only by the staff row editor. A search result
		// has no such keys, so it cannot overwrite a human claim by omission.
		if ( array_key_exists( "verification", $row ) || array_key_exists( "verification_url", $row ) || array_key_exists( "verification_note", $row ) ) {
			$verification = abh_disc_verification( $row );
			$fields       = array_merge(
				$fields,
				$verification,
				array(
					"verification"      => $verification["state"],
					"verification_url"  => $verification["url"],
					"verification_note" => $verification["note"],
				)
			);
		}
		$out[] = $fields;
	}
	return $out;
}

/**
 * IDs staff marked for removal in Compose or the movie editor.
 *
 * @param array|null $src
 * @return int[]
 */
function abh_edition_removed_ids_from_request( $src = null ) {
	if ( $src === null ) {
		$src = isset( $_POST["abh_editions_removed"] ) ? wp_unslash( $_POST["abh_editions_removed"] ) : array();
	}
	$ids = array();
	foreach ( (array) $src as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	return array_values( array_unique( $ids ) );
}

/**
 * Add or update disc editions from the staff form. Existing editions stay
 * unless staff removed them.
 *
 * @param int   $movie_id
 * @param array $rows
 * @param int[] $remove_ids
 * @return int Saved row count.
 */
function abh_save_movie_editions( $movie_id, $rows, $remove_ids = array() ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( "abh_add_edition" ) ) {
		return 0;
	}
	if ( $remove_ids === array() && isset( $_POST["abh_editions_removed"] ) ) {
		$remove_ids = abh_edition_removed_ids_from_request();
	}
	$keep  = array();
	$saved = 0;
	foreach ( (array) $rows as $row ) {
		$id     = isset( $row["id"] ) ? (int) $row["id"] : 0;
		$fields = abh_disc_sanitize_fields( $row );
		if ( $fields["format"] === "" ) {
			continue;
		}
		if ( $id > 0 ) {
			$updated = function_exists( "abh_disc_update" ) ? abh_disc_update( $movie_id, $id, $row ) : 0;
			if ( $updated ) {
				$keep[] = (int) $updated;
				$saved++;
				continue;
			}
			$disc = get_post( $id );
			if ( $disc && $disc->post_type === "abh_disc" && (int) $disc->post_parent === $movie_id ) {
				$keep[] = $id;
			}
			continue;
		}
		$new_id = abh_add_edition(
			$movie_id,
			$row,
			array(
				"source" => "staff",
			)
		);
		if ( $new_id ) {
			$keep[] = (int) $new_id;
			$saved++;
			continue;
		}
		if ( function_exists( "abh_edition_exists" ) ) {
			$have_id = 0;
			foreach ( abh_edition_list( $movie_id ) as $post ) {
				if ( abh_edition_covers( abh_edition_fields_from_post( $post->ID ), $fields ) ) {
					$have_id = (int) $post->ID;
					break;
				}
			}
			if ( $have_id ) {
				$keep[] = $have_id;
			}
		}
	}
	foreach ( (array) $remove_ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 || in_array( $id, $keep, true ) ) {
			continue;
		}
		$disc = get_post( $id );
		if ( $disc && $disc->post_type === "abh_disc" && (int) $disc->post_parent === $movie_id ) {
			abh_edition_reject( $movie_id, abh_edition_fields_from_post( $id ) );
			wp_trash_post( $id );
		}
	}
	if ( function_exists( "abh_collapse_edition_duplicates" ) ) {
		abh_collapse_edition_duplicates( $movie_id );
	}
	return $saved;
}

/**
 * Option tags for a disc edition select.
 *
 * @param array  $choices key => label
 * @param string $current
 * @return string
 */
function abh_edition_admin_options_html( $choices, $current = "" ) {
	$html = "";
	foreach ( (array) $choices as $key => $label ) {
		$html .= '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $current, (string) $key, false ) . ">" . esc_html( (string) $label ) . "</option>";
	}
	return $html;
}

/**
 * The Sources line on one staff disc-edition row.
 *
 * It names the catalog that answered and links the page the row was read on.
 * A row added by hand has neither, and says nothing rather than claiming a
 * source it does not have. The page's own title rides beside the link when it
 * says something the catalog's name does not.
 *
 * @param array $row
 * @return string
 */
function abh_edition_admin_source_html( $row = array() ) {
	$row   = is_array( $row ) ? $row : array();
	$url   = isset( $row["source_url"] ) ? abh_disc_source_url( $row["source_url"] ) : "";
	$name  = isset( $row["source_name"] ) ? abh_disc_source_name( $row["source_name"] ) : "";
	$label = isset( $row["source_label"] ) ? trim( (string) $row["source_label"] ) : "";
	if ( $label === "" ) {
		$label = abh_disc_provenance_label( $row );
	}
	if ( $label === "" && $url === "" ) {
		return '<p class="abh-edition-source" data-label="" hidden><span class="abh-edition-source-label">Source: </span></p>';
	}
	$html = '<p class="abh-edition-source" data-label="' . esc_attr( $label ) . '"><span class="abh-edition-source-label">Source: </span>';
	if ( $url !== "" ) {
		$text  = $label !== "" ? $label : $url;
		$html .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"' . ( $name !== "" && $name !== $text ? ' title="' . esc_attr( $name ) . '"' : '' ) . '>' . esc_html( $text ) . "</a>";
	} else {
		$html .= esc_html( $label );
	}
	if ( $name !== "" && $name !== $label ) {
		$html .= ' <span class="abh-edition-source-page">' . esc_html( $name ) . "</span>";
	}
	return $html . "</p>";
}

/**
 * One staff disc-edition row.
 *
 * @param array $row
 * @param int   $index
 * @return string
 */
function abh_edition_admin_row_html( $row = array(), $index = 0 ) {
	$row = wp_parse_args(
		$row,
		array(
			"id"                => 0,
			"format"            => "",
			"country"           => "",
			"region"            => "",
			"label"             => "",
			"set"               => "",
			"year"              => "",
			"upc"               => "",
			"catalog_number"    => "",
			"edition_type"      => "",
			"limited"           => "",
			"run_size"          => "",
			"transfer"          => "",
			"mastering"         => "",
			"cut"               => "",
			"runtime"           => "",
			"discs"             => "",
			"provider"          => "",
			"source_url"        => "",
			"source_name"       => "",
			"source_label"      => "",
			"verification"      => "unverified",
			"verification_url"  => "",
			"verification_note" => "",
		)
	);
	$index = (int) $index;
	$base  = "abh_editions[" . $index . "]";
	$html  = '<div class="abh-edition-row">';
	$html .= '<input type="hidden" name="' . esc_attr( $base . "[id]" ) . '" value="' . esc_attr( (string) (int) $row["id"] ) . '" />';
	// Provenance is carried, not edited: the hidden keys are how a row found by
	// a search keeps the catalog and the page it came from through the save.
	$html .= '<input type="hidden" name="' . esc_attr( $base . "[provider]" ) . '" value="' . esc_attr( (string) $row["provider"] ) . '" />';
	$html .= '<input type="hidden" name="' . esc_attr( $base . "[source_url]" ) . '" value="' . esc_attr( (string) $row["source_url"] ) . '" />';
	$html .= '<input type="hidden" name="' . esc_attr( $base . "[source_name]" ) . '" value="' . esc_attr( (string) $row["source_name"] ) . '" />';
	$html .= abh_edition_admin_source_html( $row );
	$html .= '<p class="abh-edition-field"><label>Format</label>';
	$html .= '<select name="' . esc_attr( $base . "[format]" ) . '">';
	$html .= '<option value="">Choose…</option>';
	$html .= abh_edition_admin_options_html( abh_disc_formats(), $row["format"] );
	$html .= "</select></p>";
	$html .= '<p class="abh-edition-field"><label>Country</label>';
	$html .= '<select name="' . esc_attr( $base . "[country]" ) . '">';
	$html .= '<option value="">Country</option>';
	$html .= abh_edition_admin_options_html( function_exists( "abh_disc_countries" ) ? abh_disc_countries() : array(), $row["country"] );
	$html .= "</select></p>";
	$html .= '<p class="abh-edition-field"><label>Region</label>';
	$html .= '<select name="' . esc_attr( $base . "[region]" ) . '">';
	$html .= '<option value="">None</option>';
	$html .= abh_edition_admin_options_html( function_exists( "abh_disc_regions" ) ? abh_disc_regions() : array(), $row["region"] );
	$html .= "</select></p>";
	$html .= '<p class="abh-edition-field abh-edition-label"><label>Label</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[label]" ) . '" value="' . esc_attr( $row["label"] ) . '" list="abh-edition-label-options" maxlength="' . (int) abh_disc_label_max() . '" placeholder="Label" autocomplete="off" title="' . esc_attr( $row["label"] ) . '" /></p>';
	$html .= '<p class="abh-edition-field"><label>Catalog number</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[catalog_number]" ) . '" value="' . esc_attr( $row["catalog_number"] ) . '" maxlength="64" placeholder="e.g. BFIB1234" title="The label’s own catalog or SKU" /></p>';
	$html .= '<p class="abh-edition-field abh-edition-set"><label>Box set</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[set]" ) . '" value="' . esc_attr( $row["set"] ) . '" maxlength="' . (int) ( function_exists( "abh_disc_set_max" ) ? abh_disc_set_max() : 120 ) . '" placeholder="Part of a set" title="' . esc_attr( $row["set"] ) . '" /></p>';
	$html .= '<p class="abh-edition-field"><label>Edition type</label>';
	$html .= '<select name="' . esc_attr( $base . "[edition_type]" ) . '">';
	$html .= '<option value="">Not recorded</option>';
	$html .= abh_edition_admin_options_html( abh_disc_edition_types(), $row["edition_type"] );
	$html .= '</select></p>';
	$html .= '<p class="abh-edition-field"><label>Year</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[year]" ) . '" value="' . esc_attr( $row["year"] ) . '" inputmode="numeric" maxlength="4" placeholder="Year" /></p>';
	$html .= '<p class="abh-edition-field"><label>UPC</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[upc]" ) . '" value="' . esc_attr( $row["upc"] ) . '" inputmode="numeric" maxlength="14" placeholder="UPC" /></p>';
	$html .= '<p class="abh-edition-field"><label>Limited run</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[run_size]" ) . '" value="' . esc_attr( $row["run_size"] ) . '" inputmode="numeric" maxlength="7" placeholder="e.g. 3000" />';
	$html .= '<span style="display:flex;align-items:center;gap:.35rem;margin-top:.25rem;font-size:12px"><input type="checkbox" name="' . esc_attr( $base . "[limited]" ) . '" value="1"' . checked( $row["limited"], "1", false ) . ' /> Limited</span></p>';
	$html .= '<p class="abh-edition-field abh-edition-discs"><label>Discs</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[discs]" ) . '" value="' . esc_attr( $row["discs"] ) . '" maxlength="' . (int) ( function_exists( "abh_disc_discs_max" ) ? abh_disc_discs_max() : 200 ) . '" placeholder="Discs" /></p>';
	$html .= '<p class="abh-edition-field"><label>Cut</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[cut]" ) . '" value="' . esc_attr( $row["cut"] ) . '" maxlength="120" placeholder="Theatrical, director’s cut…" /></p>';
	$html .= '<p class="abh-edition-field"><label>Runtime (min)</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[runtime]" ) . '" value="' . esc_attr( $row["runtime"] ) . '" inputmode="numeric" maxlength="4" placeholder="Minutes" /></p>';
	$html .= '<p class="abh-edition-field" style="grid-column:span 2"><label>Transfer</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[transfer]" ) . '" value="' . esc_attr( $row["transfer"] ) . '" maxlength="240" placeholder="New 4K restoration from the original camera negative" /></p>';
	$html .= '<p class="abh-edition-field" style="grid-column:span 2"><label>Master lineage</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[mastering]" ) . '" value="' . esc_attr( $row["mastering"] ) . '" maxlength="240" placeholder="Scan, restoration, and mastering chain" /></p>';
	$html .= '<p class="abh-edition-field"><label>Verification</label>';
	$html .= '<select name="' . esc_attr( $base . "[verification]" ) . '">';
	$html .= abh_edition_admin_options_html( abh_disc_verification_states(), abh_disc_verification_key( $row["verification"] ) );
	$html .= '</select></p>';
	$html .= '<p class="abh-edition-field" style="grid-column:span 2"><label>Verification source</label>';
	$html .= '<input type="url" name="' . esc_attr( $base . "[verification_url]" ) . '" value="' . esc_attr( $row["verification_url"] ) . '" maxlength="240" placeholder="https://… (one trail is required for Verified or Disputed)" /></p>';
	$html .= '<p class="abh-edition-field" style="grid-column:span 3"><label>Verification note</label>';
	$html .= '<input type="text" name="' . esc_attr( $base . "[verification_note]" ) . '" value="' . esc_attr( $row["verification_note"] ) . '" maxlength="280" placeholder="What was checked, or what contradicts the row" /></p>';
	$html .= '<p class="abh-edition-remove-wrap"><button type="button" class="button-link-delete abh-edition-remove">Remove</button></p>';
	$html .= "</div>";
	return $html;
}

/**
 * How many pages a film's disc-search receipt keeps.
 *
 * A disc search reads a page for every result it opens and one real search
 * answered with twenty-seven, so this cap follows what a search reads rather
 * than the fact check's, whose check reads a handful. It is a ceiling on the
 * meta, not a ranking: the provider's own order is kept.
 *
 * @return int
 */
function abh_edition_search_receipt_limit() {
	return 40;
}

/**
 * The pages a disc search read, cleaned for the film's receipt.
 *
 * The same list the panel is handed with the answer, kept: the provider's own
 * pages, with anything that is not a web page dropped and a page never listed
 * twice. See abh_search_sources_clean().
 *
 * @param array $sources Rows as abh_claude_search_sources() returns them.
 * @return array[] Rows of url, title, host.
 */
function abh_edition_search_receipt_clean( $sources ) {
	if ( ! function_exists( "abh_search_sources_clean" ) ) {
		return array();
	}
	return abh_search_sources_clean( $sources, abh_edition_search_receipt_limit() );
}

/**
 * Keep the pages a disc search read on the film.
 *
 * A row keeps the one page it came from; this is everything the search looked
 * at to answer, which is more than the rows and cannot be put back together
 * from them. Without it the receipt exists only in the response that listed
 * it, and closes with the panel.
 *
 * A search that read no pages writes nothing and leaves the older receipt
 * standing: the receipt describes a search, not the film, and carries that
 * search's own date. A search with no film behind it — a title typed by hand
 * in Compose — has nowhere to put one and stores nothing.
 *
 * @param int    $movie_id
 * @param array  $sources  Rows as abh_claude_search_sources() returns them.
 * @param string $provider The disc-search provider's slug, deepseek or claude.
 * @return bool Whether a receipt was written.
 */
function abh_edition_search_receipt_store( $movie_id, $sources, $provider = "" ) {
	$movie_id = (int) $movie_id;
	$sources  = abh_edition_search_receipt_clean( $sources );
	if ( $movie_id < 1 || ! $sources ) {
		return false;
	}
	update_post_meta( $movie_id, "abh_edition_search_sources", $sources );
	update_post_meta( $movie_id, "abh_edition_search_at", time() );
	update_post_meta( $movie_id, "abh_edition_search_provider", sanitize_key( (string) $provider ) );
	return true;
}

/**
 * The pages the last disc search that read any left on a film.
 *
 * Read defensively, like the writeup record: nothing here is edited by hand,
 * so a URL that is not http(s) on the way back is dropped rather than linked.
 *
 * @param int $movie_id
 * @return array Keys: sources, provider, at; empty when none is on file.
 */
function abh_edition_search_receipt( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$sources = abh_edition_search_receipt_clean( get_post_meta( $movie_id, "abh_edition_search_sources", true ) );
	if ( ! $sources ) {
		return array();
	}
	return array(
		"sources"  => $sources,
		"provider" => sanitize_key( (string) get_post_meta( $movie_id, "abh_edition_search_provider", true ) ),
		"at"       => max( 0, (int) get_post_meta( $movie_id, "abh_edition_search_at", true ) ),
	);
}

/**
 * What a disc-search receipt says about itself, in one line.
 *
 * "DeepSeek search read 27 pages on 17 Oct 2026, 16:05:" — the date is the
 * search's own, so a receipt left standing under a later search that read
 * nothing says which search read it instead of reading as the newer one's.
 * The panel's own script draws the same line without the date, because a
 * search that has just answered cannot be mistaken for an older one.
 *
 * @param array $receipt As abh_edition_search_receipt() returns it.
 * @return string One line, or "" when the receipt holds no pages.
 */
function abh_edition_search_receipt_note( $receipt ) {
	$sources = ( is_array( $receipt ) && ! empty( $receipt["sources"] ) && is_array( $receipt["sources"] ) ) ? $receipt["sources"] : array();
	if ( ! $sources ) {
		return "";
	}
	$count = count( $sources );
	$label = isset( $receipt["provider"] ) ? abh_disc_provider_label( (string) $receipt["provider"] ) : "";
	$line  = $label !== "" ? $label : "The search";
	$line .= " read " . $count . ( 1 === $count ? " page" : " pages" );
	if ( ! empty( $receipt["at"] ) ) {
		$line .= " on " . wp_date( "j M Y, H:i", (int) $receipt["at"] );
	}
	return $line . ":";
}

/**
 * A receipt as the editor draws it: the line, then every page linked.
 *
 * The shape the panel's own script builds after a search, so the box reads the
 * same whether it was filled live or read back from the film.
 *
 * @param array $receipt As abh_edition_search_receipt() returns it.
 * @return string "" when the receipt holds no pages.
 */
function abh_edition_search_receipt_markup( $receipt ) {
	$sources = ( is_array( $receipt ) && ! empty( $receipt["sources"] ) && is_array( $receipt["sources"] ) ) ? $receipt["sources"] : array();
	if ( ! $sources ) {
		return "";
	}
	$html = "<strong>" . esc_html( abh_edition_search_receipt_note( $receipt ) ) . "</strong> ";
	foreach ( array_values( $sources ) as $i => $row ) {
		if ( $i ) {
			$html .= " · ";
		}
		$label = isset( $row["title"] ) && "" !== $row["title"] ? (string) $row["title"] : (string) $row["url"];
		$html .= '<a href="' . esc_url( (string) $row["url"] ) . '" target="_blank" rel="noopener noreferrer"';
		if ( ! empty( $row["title"] ) && ! empty( $row["host"] ) ) {
			$html .= ' title="' . esc_attr( (string) $row["host"] ) . '"';
		}
		$html .= ">" . esc_html( $label ) . "</a>";
	}
	return $html;
}

/**
 * A film's receipt as markup, for a panel that is rendering fresh.
 *
 * @param int $movie_id
 * @return string
 */
function abh_edition_search_receipt_html( $movie_id ) {
	return abh_edition_search_receipt_markup( abh_edition_search_receipt( $movie_id ) );
}

/**
 * Staff disc-edition editor for Compose and the movie writeup box.
 *
 * The film's last search receipt is drawn from its own meta rather than left to
 * the script, so the pages a search read are still on screen when the panel is
 * opened again. An editor with no film behind it passes 0 and starts with the
 * box empty and hidden until a search fills it.
 *
 * @param array $rows
 * @param int   $movie_id
 * @return string
 */
function abh_edition_admin_editor_html( $rows = array(), $movie_id = 0 ) {
	$rows = array_values( (array) $rows );
	if ( ! $rows ) {
		$rows[] = array();
	}
	$html  = '<div class="abh-edition-editor" id="abh_edition_editor">';
	$html .= '<style>.abh-edition-prior{grid-column:1/-1;margin:.45rem 0 0;color:#646970;font-size:12px;line-height:1.45}.abh-edition-prior-head{margin:0 0 .35rem}.abh-edition-diffs{margin:0;padding:0;list-style:none}.abh-edition-diffs li{display:flex;align-items:baseline;justify-content:space-between;gap:.75rem;flex-wrap:wrap;margin:0 0 .3rem}.abh-edition-diffs .abh-edition-diff-text{flex:1 1 16rem}.abh-edition-restore-field,.abh-edition-restore-all{padding:0;border:0;background:none;color:#2271b1;cursor:pointer;font-size:12px;text-decoration:underline}.abh-edition-restore-field:hover,.abh-edition-restore-all:hover{color:#135e96}.abh-edition-row.is-edited{box-shadow:inset 3px 0 0 #d48b1f}.abh-edition-row.is-catalog{box-shadow:inset 3px 0 0 #2A4657}.abh-edition-source{grid-column:1/-1;margin:-.15rem 0 .35rem;color:#646970;font-size:12px;line-height:1.45}.abh-edition-source[hidden]{display:none!important}.abh-edition-source .abh-edition-source-page{margin-left:.35rem;color:#8c8f94}.abh-edition-source .abh-edition-source-page:before{content:"· ";}#abh_edition_sources{margin:.5rem 0 .75rem;padding:.5rem .75rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;font-size:12px;line-height:1.5;color:#50575e}#abh_edition_sources[hidden]{display:none!important}#abh_edition_sources a{text-decoration:none}#abh_edition_sources a:hover{text-decoration:underline}#abh_edition_prior{margin:.75rem 0;padding:.75rem 1rem;background:#fff8e8;border:1px solid #e6d3a3;border-radius:6px}#abh_edition_prior[hidden]{display:none!important}#abh_edition_prior_list{margin:.4rem 0 0;padding:0;list-style:none}#abh_edition_prior_list li{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:0 0 .45rem;flex-wrap:wrap}#abh_edition_prior_list .abh-edition-prior-text{flex:1 1 16rem}</style>';
	$html .= '<div id="abh_edition_rows">';
	foreach ( $rows as $i => $row ) {
		$html .= abh_edition_admin_row_html( $row, $i );
	}
	$html .= "</div>";
	// The pages the film's last search read, when one is on file: drawn from
	// meta rather than the script, so a panel opened later still carries the
	// receipt, and replaced by the script's own line when a search answers.
	$receipt = abh_edition_search_receipt_html( (int) $movie_id );
	$html .= '<div id="abh_edition_sources"' . ( $receipt !== "" ? "" : " hidden" ) . '><span id="abh_edition_sources_list">' . $receipt . "</span></div>";
	$html .= '<div id="abh_edition_prior" hidden><p class="description" style="margin:0 0 .35rem">Search found editions you previously removed. Restore one to put it back in the list before you save.</p><ul id="abh_edition_prior_list"></ul></div>';
	$html .= '<div id="abh_edition_removed"></div>';
	$html .= '<p><button type="button" class="button" id="abh_edition_add">Add edition</button></p>';
	$html .= '<datalist id="abh-edition-label-options">';
	if ( function_exists( "abh_disc_known_labels" ) ) {
		foreach ( abh_disc_known_labels() as $name ) {
			$html .= '<option value="' . esc_attr( $name ) . '"></option>';
		}
	}
	$html .= "</datalist>";
	$html .= '<template id="abh_edition_row_tpl">' . abh_edition_admin_row_html( array(), 0 ) . "</template>";
	$html .= "</div>";
	return $html;
}

/**
 * Bind add/remove/replace for the staff disc-edition editor.
 *
 * @return string
 */
function abh_edition_admin_script() {
	return <<<'JS'
<script>
(function () {
  var list = document.getElementById("abh_edition_rows");
  var tpl = document.getElementById("abh_edition_row_tpl");
  var addBtn = document.getElementById("abh_edition_add");
  var removedBox = document.getElementById("abh_edition_removed");
  var priorBox = document.getElementById("abh_edition_prior");
  var priorList = document.getElementById("abh_edition_prior_list");
  if (!list || !tpl) return;
  var next = list.querySelectorAll(".abh-edition-row").length + 1;
  var removedSnaps = [];
  function field(row, name) {
    return row ? row.querySelector('[name$="[' + name + ']"]') : null;
  }
  function get(row, name) {
    var el = field(row, name);
    if (!el) return "";
    if (el.type === "checkbox") return el.checked ? String(el.value || "1") : "";
    return String(el.value || "").trim();
  }
  function setVal(row, name, value) {
    var el = field(row, name);
    if (!el) return;
    if (el.type === "checkbox") {
      el.checked = !!value;
      return;
    }
    el.value = value || "";
  }
  // Provenance is drawn, not edited: the catalog's name and the page it read
  // are kept in hidden inputs beside the fields, and the line above them says
  // where the row came from. A hand-made row has neither and shows nothing.
  function paintSource(row, label, url, name, provider) {
    var line = row ? row.querySelector(".abh-edition-source") : null;
    if (!line) return;
    var oldLink = line.querySelector("a");
    if (oldLink) oldLink.remove();
    var oldPage = line.querySelector(".abh-edition-source-page");
    if (oldPage) oldPage.remove();
    var text = String(label || "").trim();
    var link = String(url || "").trim();
    var page = String(name || "").trim();
    if (!text) text = provider ? String(provider) : "";
    line.setAttribute("data-label", text);
    if (!text && !link) {
      line.hidden = true;
      return;
    }
    line.hidden = false;
    if (link) {
      var a = document.createElement("a");
      a.href = link;
      a.target = "_blank";
      a.rel = "noopener";
      a.textContent = text || link;
      if (page && page !== text) a.title = page;
      line.appendChild(a);
    } else {
      line.appendChild(document.createTextNode(text));
    }
    if (page && page !== text) {
      var span = document.createElement("span");
      span.className = "abh-edition-source-page";
      span.textContent = page;
      line.appendChild(span);
    }
  }
  function setProvenance(row, data) {
    if (!row || !data) return;
    var provider = String(data.provider || "").trim();
    var url = String(data.source_url || "").trim();
    var name = String(data.source_name || "").trim();
    var label = String(data.source_label || "").trim();
    if (provider || url) {
      setVal(row, "provider", provider);
      setVal(row, "source_url", url);
      setVal(row, "source_name", name);
    }
    paintSource(row, label, url, name, provider);
  }
  function fillRow(row, data) {
    if (!row || !data) return;
    setVal(row, "id", "");
    setVal(row, "format", data.format || "");
    setVal(row, "country", data.country || "");
    setVal(row, "region", data.region || "");
    setVal(row, "label", data.label || "");
    // A box set is a field like any other, so a search that names the box puts
    // the name in the row the editor saves: without this the row landed as one
    // more single-film pressing, with an empty Box set and the box's barcode.
    setVal(row, "set", data.set || "");
    setVal(row, "year", data.year || "");
    setVal(row, "upc", data.upc || "");
    setVal(row, "catalog_number", data.catalog_number || "");
    setVal(row, "edition_type", data.edition_type || "");
    setVal(row, "limited", data.limited || "");
    setVal(row, "run_size", data.run_size || "");
    setVal(row, "transfer", data.transfer || "");
    setVal(row, "mastering", data.mastering || "");
    setVal(row, "cut", data.cut || "");
    setVal(row, "runtime", data.runtime || "");
    setVal(row, "discs", data.discs || "");
    // A search row is evidence, not a verification. Only a saved row carries a
    // human claim, and it posts the state back so the next edit can change it.
    setVal(row, "verification", data.verification || "unverified");
    setVal(row, "verification_url", data.verification_url || "");
    setVal(row, "verification_note", data.verification_note || "");
    setProvenance(row, data);
  }
  function addRow(data) {
    var node = tpl.content.cloneNode(true);
    var row = node.querySelector(".abh-edition-row");
    if (!row) return null;
    row.querySelectorAll("[name]").forEach(function (el) {
      el.name = String(el.name || "").replace(/abh_editions\[\d+\]/, "abh_editions[" + next + "]");
    });
    next += 1;
    fillRow(row, data || {});
    list.appendChild(row);
    return row;
  }
  function rowEmpty(row) {
    return !["format", "label", "set", "year", "upc", "catalog_number", "edition_type", "limited", "run_size", "transfer", "mastering", "cut", "runtime", "discs"].some(function (name) {
      return get(row, name);
    });
  }
  function hasValues() {
    var found = false;
    list.querySelectorAll(".abh-edition-row").forEach(function (row) {
      if (!rowEmpty(row)) found = true;
    });
    return found;
  }
  function norm(s) {
    return String(s || "").toLowerCase().replace(/[^a-z0-9]+/g, "");
  }
  function rowData(row) {
    return {
      id: get(row, "id"),
      format: get(row, "format"),
      country: get(row, "country"),
      region: get(row, "region"),
      label: get(row, "label"),
      set: get(row, "set"),
      year: get(row, "year"),
      upc: get(row, "upc"),
      catalog_number: get(row, "catalog_number"),
      edition_type: get(row, "edition_type"),
      limited: get(row, "limited"),
      run_size: get(row, "run_size"),
      transfer: get(row, "transfer"),
      mastering: get(row, "mastering"),
      cut: get(row, "cut"),
      runtime: get(row, "runtime"),
      discs: get(row, "discs"),
      verification: get(row, "verification"),
      verification_url: get(row, "verification_url"),
      verification_note: get(row, "verification_note"),
      // A removed row restored from the list below the editor keeps where it
      // came from, because the snapshot is the whole row, provenance included.
      provider: get(row, "provider"),
      source_url: get(row, "source_url"),
      source_name: get(row, "source_name"),
      source_label: (function () {
        var line = row.querySelector(".abh-edition-source");
        return line ? String(line.getAttribute("data-label") || "") : "";
      })()
    };
  }
  function upcKey(v) {
    var d = String(v || "").replace(/\D/g, "");
    if (!d) return "";
    while (d.length < 14) d = "0" + d;
    return d;
  }
  function dataMatch(a, b) {
    // A UPC-A and its EAN-13 form are one product: the code with a leading zero
    // is not a second release, so both are padded to GTIN-14 before comparing.
    var upcA = upcKey(a && a.upc);
    var upcB = upcKey(b && b.upc);
    if (upcA && upcB && upcA === upcB) return true;
    var catA = norm(a && a.catalog_number);
    var catB = norm(b && b.catalog_number);
    // A catalog number is canonical where there is no barcode, and two
    // different ones are two different pressings.
    if (catA && catB) return catA === catB;
    var identityFields = ["edition_type", "run_size", "transfer", "mastering", "cut", "runtime"];
    for (var fi = 0; fi < identityFields.length; fi += 1) {
      var fieldName = identityFields[fi];
      var va = norm(a && a[fieldName]);
      var vb = norm(b && b[fieldName]);
      if (va && vb && va !== vb) return false;
    }
    if (String(a && a.format ? a.format : "") !== String(b && b.format ? b.format : "")) return false;
    var la = norm(a && a.label);
    var lb = norm(b && b.label);
    if (la && lb && la !== lb) return false;
    // Two boxes from one label in one year are still two objects, so a set name
    // is compared the same way. A blank one is not a mismatch: that is the row a
    // search fills a box into.
    var sa = norm(a && a.set);
    var sb = norm(b && b.set);
    if (sa && sb && sa !== sb) return false;
    var y1 = String(a && a.year ? a.year : "");
    var y2 = String(b && b.year ? b.year : "");
    if (y1 && y2 && y1 !== y2) return false;
    return !!(la || lb || upcA || upcB || catA || catB);
  }
  function rowsMatch(row, data) {
    return dataMatch(rowData(row), data);
  }
  function fieldLabels() {
    return {
      format: "Format",
      country: "Country",
      region: "Region",
      label: "Label",
      set: "Box set",
      year: "Year",
      upc: "UPC",
      catalog_number: "Catalog number",
      edition_type: "Edition type",
      limited: "Limited edition",
      run_size: "Run size",
      transfer: "Transfer",
      mastering: "Master lineage",
      cut: "Cut",
      runtime: "Runtime",
      discs: "Discs"
    };
  }
  function optionLabel(row, name, value) {
    value = String(value || "").trim();
    if (!value) return "(blank)";
    var el = field(row, name);
    if (el && el.options) {
      for (var i = 0; i < el.options.length; i++) {
        if (el.options[i].value === value) return el.options[i].textContent;
      }
    }
    return value;
  }
  function fieldDiffs(row, data) {
    var diffs = [];
    Object.keys(fieldLabels()).forEach(function (name) {
      var have = get(row, name);
      var want = String(data && data[name] ? data[name] : "").trim();
      if (have === want) return;
      diffs.push({ name: name, label: fieldLabels()[name], have: have, want: want });
    });
    return diffs;
  }
  function rowDiffers(row, data) {
    return fieldDiffs(row, data).length > 0;
  }
  function summary(data) {
    var bits = [];
    if (data && data.format) bits.push(data.format);
    if (data && data.label) bits.push(data.label);
    if (data && data.year) bits.push(data.year);
    if (data && data.catalog_number) bits.push("Cat. " + data.catalog_number);
    if (data && data.upc) bits.push("UPC " + data.upc);
    return bits.join(" · ") || "Edition";
  }
  function markDiffs(row, data, kind) {
    if (!row) return;
    kind = kind === "edited" ? "edited" : "catalog";
    var diffs = fieldDiffs(row, data);
    var note = row.querySelector(".abh-edition-prior");
    if (!diffs.length) {
      row.classList.remove("is-edited", "is-catalog");
      if (note) note.remove();
      return;
    }
    row.classList.toggle("is-edited", kind === "edited");
    row.classList.toggle("is-catalog", kind === "catalog");
    if (!note) {
      note = document.createElement("div");
      note.className = "abh-edition-prior";
      row.appendChild(note);
    }
    note.innerHTML = "";
    var head = document.createElement("p");
    head.className = "abh-edition-prior-head";
    head.appendChild(document.createTextNode(
      kind === "edited"
        ? "You edited this listing. Search found different catalog values. "
        : "Catalog sources disagree on this listing. Current fields were kept. "
    ));
    var all = document.createElement("button");
    all.type = "button";
    all.className = "abh-edition-restore-all";
    all.textContent = "Restore all";
    all.addEventListener("click", function () {
      diffs.forEach(function (diff) { setVal(row, diff.name, diff.want); });
      markDiffs(row, data, kind);
    });
    head.appendChild(all);
    note.appendChild(head);
    var ul = document.createElement("ul");
    ul.className = "abh-edition-diffs";
    var left = kind === "edited" ? "yours" : "current";
    var right = kind === "edited" ? "catalog" : "other catalog";
    diffs.forEach(function (diff) {
      var li = document.createElement("li");
      var text = document.createElement("span");
      text.className = "abh-edition-diff-text";
      text.textContent = diff.label + ": " + left + " “" + optionLabel(row, diff.name, diff.have) + "” · " + right + " “" + optionLabel(row, diff.name, diff.want) + "”";
      var btn = document.createElement("button");
      btn.type = "button";
      btn.className = "abh-edition-restore-field";
      btn.textContent = "Restore field";
      btn.addEventListener("click", function () {
        setVal(row, diff.name, diff.want);
        markDiffs(row, data, kind);
      });
      li.appendChild(text);
      li.appendChild(btn);
      ul.appendChild(li);
    });
    note.appendChild(ul);
  }
  function otherFields(data) {
    return data && data.catalog_alt ? data.catalog_alt : data;
  }
  function clearPrior() {
    if (priorList) priorList.innerHTML = "";
    if (priorBox) priorBox.hidden = true;
  }
  function forgetRemoved(data) {
    var match = null;
    removedSnaps.forEach(function (snap) {
      if (!match && dataMatch(snap, data)) match = snap;
    });
    removedSnaps = removedSnaps.filter(function (snap) { return !dataMatch(snap, data); });
    if (!removedBox) return;
    var id = String((match && match.id) || (data && data.id) || "");
    if (!id) return;
    removedBox.querySelectorAll('input[name="abh_editions_removed[]"]').forEach(function (input) {
      if (input.value === id) input.remove();
    });
  }
  function sessionRemoved(data) {
    return removedSnaps.some(function (snap) { return dataMatch(snap, data); });
  }
  function addPrior(data) {
    if (!priorBox || !priorList) return;
    priorBox.hidden = false;
    var li = document.createElement("li");
    var text = document.createElement("span");
    text.className = "abh-edition-prior-text";
    text.textContent = "Previously removed: " + summary(data);
    var btn = document.createElement("button");
    btn.type = "button";
    btn.className = "button";
    btn.textContent = "Restore";
    btn.addEventListener("click", function () {
      forgetRemoved(data);
      var row = addRow(data);
      if (row) {
        var note = document.createElement("p");
        note.className = "abh-edition-prior";
        note.textContent = "Restored from a previous removal. Save to keep it.";
        row.appendChild(note);
      }
      li.remove();
      if (!priorList.children.length) priorBox.hidden = true;
    });
    li.appendChild(text);
    li.appendChild(btn);
    priorList.appendChild(li);
  }
  function mergeRows(editions) {
    var incoming = Array.isArray(editions) ? editions : [];
    var stats = { total: incoming.length, added: 0, edited: 0, catalog: 0, removed: 0, kept: 0 };
    clearPrior();
    list.querySelectorAll(".abh-edition-row").forEach(function (row) {
      if (rowEmpty(row)) row.remove();
    });
    incoming.forEach(function (data) {
      if (!data) return;
      var prior = data.prior || "new";
      if (sessionRemoved(data)) prior = "removed";
      var matched = null;
      list.querySelectorAll(".abh-edition-row").forEach(function (row) {
        if (!matched && rowsMatch(row, data)) matched = row;
      });
      if (prior === "removed" && !matched) {
        addPrior(data);
        stats.removed += 1;
        return;
      }
      if (matched) {
        var other = otherFields(data);
        if (prior === "edited" && rowDiffers(matched, data)) {
          markDiffs(matched, data, "edited");
          stats.edited += 1;
        } else if ((prior === "catalog" || rowDiffers(matched, other)) && rowDiffers(matched, other)) {
          markDiffs(matched, other, "catalog");
          stats.catalog += 1;
        } else {
          ["country", "region", "label", "set", "year", "upc", "catalog_number", "edition_type", "limited", "run_size", "transfer", "mastering", "cut", "runtime", "discs"].forEach(function (name) {
            if (!get(matched, name) && data[name]) setVal(matched, name, data[name]);
          });
          // The row stays what it was, but a row with no provenance yet takes
          // the first search's, which is the same rule the save path keeps.
          if (!get(matched, "provider") && !get(matched, "source_url") && (data.provider || data.source_url)) {
            setProvenance(matched, data);
          }
          stats.kept += 1;
        }
        return;
      }
      if (prior === "edited" && data.saved) {
        var editedRow = addRow(data.saved);
        if (editedRow && data.saved_id) setVal(editedRow, "id", String(data.saved_id));
        markDiffs(editedRow, data, "edited");
        stats.edited += 1;
        return;
      }
      if (prior === "catalog" && data.saved) {
        var catalogRow = addRow(data.saved);
        if (catalogRow && data.saved_id) setVal(catalogRow, "id", String(data.saved_id));
        markDiffs(catalogRow, otherFields(data), "catalog");
        stats.catalog += 1;
        return;
      }
      var row = addRow(data);
      if (prior === "catalog" && data.catalog_alt && rowDiffers(row, data.catalog_alt)) {
        markDiffs(row, data.catalog_alt, "catalog");
        stats.catalog += 1;
      } else {
        stats.added += 1;
      }
    });
    if (!list.querySelector(".abh-edition-row")) addRow({});
    return stats;
  }
  function rememberRemoved(row) {
    var snap = rowData(row);
    removedSnaps.push(snap);
    var id = parseInt(snap.id, 10) || 0;
    if (!id || !removedBox) return;
    var input = document.createElement("input");
    input.type = "hidden";
    input.name = "abh_editions_removed[]";
    input.value = String(id);
    removedBox.appendChild(input);
  }
  if (addBtn) {
    addBtn.addEventListener("click", function (e) {
      e.preventDefault();
      addRow({});
    });
  }
  list.addEventListener("click", function (e) {
    var btn = e.target.closest(".abh-edition-remove");
    if (!btn) return;
    e.preventDefault();
    var row = btn.closest(".abh-edition-row");
    if (row) {
      rememberRemoved(row);
      row.remove();
    }
    if (!list.querySelector(".abh-edition-row")) addRow({});
  });
  function hostOf(url) {
    var match = String(url || "").match(/^https?:\/\/([^\/?#]+)/i);
    return match ? match[1].replace(/^www\./i, "") : "";
  }
  // The pages a searching provider actually read, listed above the list. It is
  // the search's own receipt rather than a row's: a row keeps the single page it
  // came from, and this is everything the provider looked at to answer. The film
  // keeps the same list, so the box is drawn from meta when the panel opens and
  // this is only what a search that just answered replaces it with.
  function showSources(list, label) {
    var box = document.getElementById("abh_edition_sources");
    var out = document.getElementById("abh_edition_sources_list");
    if (!box || !out) return;
    var rows = Array.isArray(list) ? list.filter(function (src) { return src && src.url; }) : [];
    // A search that read no pages leaves whatever receipt is already there
    // standing: it carries the date of the search that read those pages, and
    // hiding it would say the film never had one.
    if (!rows.length) return;
    out.innerHTML = "";
    var head = document.createElement("strong");
    head.textContent = (label ? String(label) : "The search") + " read " + rows.length + (rows.length === 1 ? " page" : " pages") + ": ";
    out.appendChild(head);
    rows.forEach(function (src, i) {
      if (i) out.appendChild(document.createTextNode(" · "));
      var a = document.createElement("a");
      a.href = src.url;
      a.target = "_blank";
      a.rel = "noopener";
      a.textContent = src.title || src.host || hostOf(src.url) || src.url;
      if (src.title && src.host) a.title = src.host;
      out.appendChild(a);
    });
    box.hidden = false;
  }
  window.abhEditionEditor = {
    replace: mergeRows,
    merge: mergeRows,
    hasValues: hasValues,
    showSources: showSources,
    describe: function (stats) {
      stats = stats || {};
      var n = stats.total || 0;
      var parts = ["Found " + n + " disc edition" + (n === 1 ? "" : "s")];
      if (stats.added) parts.push(stats.added + " new");
      if (stats.catalog) parts.push(stats.catalog + " have catalog disagreements");
      if (stats.edited) parts.push(stats.edited + " match edited listings");
      if (stats.removed) parts.push(stats.removed + " previously removed — restore below if you want them back");
      if (parts.length === 1) {
        return parts[0] + ". Existing editions were kept.";
      }
      return parts[0] + ". " + parts.slice(1).join(". ") + ".";
    }
  };
})();
</script>
JS;
}

if ( defined( "WP_CLI" ) && WP_CLI ) {
	/**
	 * Put one box-set edition on the other films the box holds.
	 *
	 * A fifteen-film box is fifteen disc rows that describe one object, so staff
	 * name the set on the row they made, then share that row onto the films the
	 * box contains. Each film gets its own row, carrying the box's barcode, disc
	 * count and set name; the set line on the movie page is that name. Editing
	 * any of the rows writes the corrected facts to the rest of the set.
	 *
	 * ## OPTIONS
	 *
	 * <disc-id>
	 * : The edition to copy. It must already carry a set name.
	 *
	 * <movie-id>...
	 * : The films the box also holds.
	 *
	 * [--dry-run]
	 * : Say what would be written, and write nothing.
	 *
	 * [--author=<id>]
	 * : User the new rows are attributed to. Defaults to the current user.
	 *
	 * ## EXAMPLES
	 *
	 *     wp abh edition-share 48213 15324 15325 --dry-run
	 *     wp abh edition-share 48213 15324 15325
	 *
	 * @param array $args
	 * @param array $assoc_args
	 */
	WP_CLI::add_command(
		"abh edition-share",
		function ( $args, $assoc_args ) {
			$disc_id   = isset( $args[0] ) ? (int) $args[0] : 0;
			$movie_ids = array_slice( (array) $args, 1 );
			if ( $disc_id < 1 || ! $movie_ids ) {
				WP_CLI::error( "Give an edition id and at least one film id: wp abh edition-share <disc-id> <movie-id>..." );
			}
			$result = abh_edition_share(
				$disc_id,
				$movie_ids,
				array(
					"dry_run" => ! empty( $assoc_args["dry-run"] ),
					"author"  => isset( $assoc_args["author"] ) ? (int) $assoc_args["author"] : get_current_user_id(),
				)
			);
			if ( isset( $result["error"] ) ) {
				WP_CLI::error( $result["error"] );
			}
			foreach ( $result["shared"] as $row ) {
				$where = "#" . (int) $row["movie"] . " " . $row["title"];
				WP_CLI::log( ( ! empty( $row["dry_run"] ) ? "would add to " : "added to " ) . $where . ( ! empty( $row["disc"] ) ? " as #" . (int) $row["disc"] : "" ) );
			}
			foreach ( $result["skipped"] as $row ) {
				WP_CLI::log( "skipped #" . (int) $row["movie"] . ": " . $row["why"] );
			}
			$n = count( $result["shared"] );
			if ( ! empty( $assoc_args["dry-run"] ) ) {
				WP_CLI::success( $n . " film" . ( $n === 1 ? "" : "s" ) . " would receive edition #" . $disc_id . ". Nothing was written." );
				return;
			}
			WP_CLI::success( $n . " film" . ( $n === 1 ? "" : "s" ) . " received edition #" . $disc_id . "." );
		}
	);
}
