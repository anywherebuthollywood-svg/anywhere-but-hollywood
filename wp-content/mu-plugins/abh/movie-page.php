<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'abh_movie_tmdb_id' ) ) {
function abh_movie_tmdb_id() {
	if ( ! is_singular( "movie" ) ) {
		return "";
	}
	$tmdb = get_post_field( "post_name", get_queried_object_id() );
	return preg_match( "/^[0-9]+$/", $tmdb ) ? $tmdb : "";
}
}

if ( ! function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
function abh_movie_post_id_from_tmdb( $tmdb ) {
	if ( ! preg_match( "/^[0-9]+$/", (string) $tmdb ) ) {
		return 0;
	}
	$cache_key = "abh_movie_id_" . $tmdb;
	$cached    = wp_cache_get( $cache_key, "abh" );
	if ( $cached ) {
		return (int) $cached;
	}
	global $wpdb;
	$id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'movie' AND post_status = 'publish' AND post_name = %s LIMIT 1",
			$tmdb
		)
	);
	if ( $id ) {
		wp_cache_set( $cache_key, $id, "abh", HOUR_IN_SECONDS );
	}
	return $id;
}
}

if ( ! function_exists( 'abh_tmdb_from_movie_path' ) ) {
function abh_tmdb_from_movie_path( $path ) {
	if ( ! is_string( $path ) || ! preg_match( "#/movie/([0-9]+)#", $path, $m ) ) {
		return "";
	}
	return $m[1];
}
}

if ( ! function_exists( 'abh_movie_avg_rating_query' ) ) {
function abh_movie_avg_rating_query( $tmdb ) {
	global $wpdb;
	$path       = "/movie/" . $tmdb;
	$candidates = array_unique( array( $path, trailingslashit( $path ), untrailingslashit( $path ) ) );
	$in         = implode( ",", array_fill( 0, count( $candidates ), "%s" ) );
	$row        = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT AVG(x.rating) AS avg_rating, COUNT(*) AS rating_count FROM (
				SELECT CAST(SUBSTRING_INDEX(GROUP_CONCAT(r.meta_value ORDER BY e.id DESC), ',', 1) AS DECIMAL(4,2)) AS rating
				FROM {$wpdb->prefix}frm_items e
				INNER JOIN {$wpdb->prefix}frm_item_metas r ON r.item_id = e.id AND r.field_id = %d
				INNER JOIN {$wpdb->prefix}frm_item_metas url ON url.item_id = e.id AND url.field_id = %d
				WHERE e.form_id = %d AND e.is_draft = 0
					AND r.meta_value IN ('1','2','3','4','5')
					AND url.meta_value IN ($in)
				GROUP BY CASE WHEN e.user_id > 0 THEN e.user_id ELSE -e.id END
			) x",
			array_merge(
				array( abh_frm_field_id( "je8io" ), abh_frm_field_id( "zl6lj2" ), abh_frm_form_id( "saved-movies-form" ) ),
				$candidates
			)
		),
		ARRAY_A
	);
	$count = isset( $row["rating_count"] ) ? (int) $row["rating_count"] : 0;
	if ( $count < 1 ) {
		return array( "avg" => 0, "count" => 0 );
	}
	return array(
		"avg"   => round( (float) $row["avg_rating"], 1 ),
		"count" => $count,
	);
}
}

if ( ! function_exists( 'abh_movie_avg_rating_store' ) ) {
function abh_movie_avg_rating_store( $tmdb, $stats ) {
	$post_id = abh_movie_post_id_from_tmdb( $tmdb );
	if ( ! $post_id ) {
		return;
	}
	update_post_meta( $post_id, "_abh_avg_rating", $stats );
	wp_cache_set( "abh_avg_" . $tmdb, $stats, "abh", HOUR_IN_SECONDS );
}
}

if ( ! function_exists( 'abh_refresh_movie_avg_rating' ) ) {
function abh_refresh_movie_avg_rating( $tmdb ) {
	if ( ! preg_match( "/^[0-9]+$/", (string) $tmdb ) ) {
		return;
	}
	abh_movie_avg_rating_store( $tmdb, abh_movie_avg_rating_query( $tmdb ) );
}
}

if ( ! function_exists( 'abh_movie_avg_rating_stats' ) ) {
function abh_movie_avg_rating_stats( $tmdb = "" ) {
	$tmdb = $tmdb !== "" ? $tmdb : abh_movie_tmdb_id();
	if ( $tmdb === "" ) {
		return null;
	}
	$cached = wp_cache_get( "abh_avg_" . $tmdb, "abh" );
	if ( ! is_array( $cached ) ) {
		$post_id = abh_movie_post_id_from_tmdb( $tmdb );
		$cached  = $post_id ? get_post_meta( $post_id, "_abh_avg_rating", true ) : "";
	}
	if ( ! is_array( $cached ) || ! isset( $cached["count"] ) ) {
		$cached = abh_movie_avg_rating_query( $tmdb );
		abh_movie_avg_rating_store( $tmdb, $cached );
	}
	if ( (int) $cached["count"] < 1 ) {
		return null;
	}
	return array(
		"avg"   => (float) $cached["avg"],
		"count" => (int) $cached["count"],
	);
}
}

if ( ! function_exists( 'abh_library_entry_tmdb' ) ) {
function abh_library_entry_tmdb( $entry_id, $entry = null ) {
	if ( ! $entry && class_exists( "FrmEntry" ) ) {
		$entry = FrmEntry::getOne( $entry_id, true );
	}
	if ( ! $entry || (int) $entry->form_id !== abh_frm_form_id( "saved-movies-form" ) ) {
		return "";
	}
	$url = "";
	if ( isset( $entry->metas[ abh_frm_field_id( "zl6lj2" ) ] ) ) {
		$url = $entry->metas[ abh_frm_field_id( "zl6lj2" ) ];
	} elseif ( class_exists( "FrmEntryMeta" ) ) {
		$url = FrmEntryMeta::get_entry_meta_by_field( $entry_id, abh_frm_field_id( "zl6lj2" ) );
	}
	return abh_tmdb_from_movie_path( is_string( $url ) ? $url : "" );
}
}

add_action(
	"frm_after_create_entry",
	function ( $entry_id, $form_id ) {
		if ( (int) $form_id !== abh_frm_form_id( "saved-movies-form" ) ) {
			return;
		}
		$tmdb = abh_library_entry_tmdb( $entry_id );
		if ( $tmdb !== "" ) {
			abh_refresh_movie_avg_rating( $tmdb );
		}
	},
	40,
	2
);

add_action(
	"frm_after_update_entry",
	function ( $entry_id, $form_id ) {
		if ( (int) $form_id !== abh_frm_form_id( "saved-movies-form" ) ) {
			return;
		}
		$tmdb = abh_library_entry_tmdb( $entry_id );
		if ( $tmdb !== "" ) {
			abh_refresh_movie_avg_rating( $tmdb );
		}
	},
	40,
	2
);

add_action(
	"frm_after_destroy_entry",
	function ( $id, $entry ) {
		$tmdb = abh_library_entry_tmdb( $id, $entry );
		if ( $tmdb !== "" ) {
			abh_refresh_movie_avg_rating( $tmdb );
		}
	},
	10,
	2
);

if ( ! function_exists( 'abh_star_svg' ) ) {
function abh_star_svg() {
	return '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="m10 .5 2.64 6.36 6.87.55-5.23 4.48 1.6 6.7L10 15l-5.88 3.59 1.6-6.7L.49 7.41l6.86-.55L10 .5Z"/></svg>';
}
}

if ( ! function_exists( 'abh_avg_rating_markup' ) ) {
function abh_avg_rating_markup( $tmdb = "" ) {
	$stats = abh_movie_avg_rating_stats( $tmdb );
	if ( ! $stats ) {
		return "";
	}
	$avg     = $stats["avg"];
	$count   = $stats["count"];
	$pct     = max( 0, min( 100, ( $avg / 5 ) * 100 ) );
	$stars   = str_repeat( abh_star_svg(), 5 );
	$label   = sprintf(
		_n( "%s average · %s rating", "%s average · %s ratings", $count ),
		number_format_i18n( $avg, 1 ),
		number_format_i18n( $count )
	);
	$aria    = sprintf(
		_n( "Average rating %s out of 5 from %s rating", "Average rating %s out of 5 from %s ratings", $count ),
		number_format_i18n( $avg, 1 ),
		number_format_i18n( $count )
	);
	$html  = '<div class="abh-avg-rating" role="img" aria-label="' . esc_attr( $aria ) . '">';
	$html .= '<span class="abh-avg-stars"><span class="abh-avg-stars-empty">' . $stars . '</span>';
	$html .= '<span class="abh-avg-stars-fill" style="width:' . esc_attr( $pct ) . '%">' . $stars . '</span></span>';
	$html .= '<span class="abh-avg-label">' . esc_html( $label ) . "</span></div>";
	return $html;
}
}

add_shortcode( "abh_avg_rating", function () {
	return abh_avg_rating_markup();
} );

if ( ! function_exists( 'abh_movie_cf' ) ) {
function abh_movie_cf( $key ) {
	$v = get_post_meta( get_the_ID(), "cf_" . $key, true );
	return is_string( $v ) ? trim( $v ) : "";
}
}

if ( ! function_exists( 'abh_movie_credit_row' ) ) {
function abh_movie_credit_row( $label, $value ) {
	if ( $value === "" ) {
		return "";
	}
	return '<div><dt>' . esc_html( $label ) . "</dt><dd>" . esc_html( $value ) . "</dd></div>";
}
}

if ( ! function_exists( 'abh_movie_page_body' ) ) {
function abh_movie_page_body() {
	$title   = abh_movie_cf( "movie_name" );
	$year    = abh_movie_cf( "release_year" );
	$tagline = abh_movie_cf( "tagline" );
	$over    = abh_movie_cf( "overview" );
	$runtime = abh_movie_cf( "runtime" );
	$html    = '<div class="movie-page-layout">';
	if ( $title !== "" ) {
		$html .= '<h1 class="movie-page-title">' . esc_html( $title );
		if ( $year !== "" ) {
			$html .= ' <span class="movie-year">(' . esc_html( $year ) . ")</span>";
		}
		$html .= "</h1>";
	}
	$html .= abh_avg_rating_markup();
	if ( $tagline !== "" ) {
		$html .= '<p class="movie-page-tagline">' . esc_html( $tagline ) . "</p>";
	}
	if ( $over !== "" ) {
		$html .= '<div class="movie-overview"><p>' . esc_html( $over ) . "</p></div>";
	}
	$credits  = "";
	$credits .= abh_movie_credit_row( "Genres", abh_movie_cf( "genres" ) );
	if ( $runtime !== "" && $runtime !== "0" ) {
		$credits .= abh_movie_credit_row( "Runtime", $runtime . " minutes" );
	}
	$credits .= abh_movie_credit_row( "Language", abh_movie_cf( "spoken_languages" ) );
	$credits .= abh_movie_credit_row( "Country", abh_movie_cf( "production_countries" ) );
	$credits .= abh_movie_credit_row( "Studios", abh_movie_cf( "production_companies" ) );
	$credits .= abh_movie_credit_row( "Directed by", abh_movie_cf( "director" ) );
	$credits .= abh_movie_credit_row( "Written by", abh_movie_cf( "writers" ) );
	$credits .= abh_movie_credit_row( "Starring", abh_movie_cf( "cast" ) );
	$released = abh_movie_cf( "release_date" );
	if ( $released !== "" ) {
		$ts = strtotime( $released );
		$credits .= abh_movie_credit_row( "Released", $ts ? date_i18n( "F j, Y", $ts ) : $released );
	}
	if ( $credits !== "" ) {
		$html .= '<dl class="movie-page-credits">' . $credits . "</dl>";
	}
	$html .= "</div>";
	return $html;
}
}

add_filter( "the_content", function ( $content ) {
	if ( ! is_singular( "movie" ) || strpos( $content, "movie-page-layout" ) !== false ) {
		return $content;
	}
	$poster = "";
	if ( preg_match( '#<div class="poster-hero"[\s\S]*?</div>#', $content, $m ) ) {
		$poster = $m[0];
	}
	$library = "";
	if ( preg_match( '#<div class="abh-library-actions"[\s\S]*?</div>#', $content, $m ) ) {
		$library = $m[0];
	} elseif ( preg_match( '#<div style="text-align:\s*center;">[\s\S]*?</div>#', $content, $m ) ) {
		$library = $m[0];
	}
	if ( $poster === "" && $library === "" ) {
		$html = abh_avg_rating_markup();
		if ( $html === "" ) {
			return $content;
		}
		$updated = preg_replace( "#</i></b>(<br\\s*/?>)?#i", '$0' . $html, $content, 1 );
		return is_string( $updated ) ? $updated : $content;
	}
	return $poster . '<div class="movie-form-spacer"></div>' . $library . abh_movie_page_body();
}, 18 );

if ( ! function_exists( 'abh_library_keep_field_ids' ) ) {
function abh_library_keep_field_ids() {
		return array_map(
		"abh_frm_field_id",
		array( "xyeb92", "kcpb52", "n64z", "zl6lj2", "3fwyg2", "v0y1r", "tzsf2", "lfov1", "t0fci", "je8io", "vc4fh" )
	);
}
}

if ( ! function_exists( 'abh_library_strip_item_meta' ) ) {
function abh_library_strip_item_meta( $values ) {
	if ( (int) ( $values["form_id"] ?? 0 ) !== abh_frm_form_id( "saved-movies-form" ) || empty( $values["item_meta"] ) || ! is_array( $values["item_meta"] ) ) {
		return $values;
	}
	$keep = array_flip( abh_library_keep_field_ids() );
	foreach ( $values["item_meta"] as $id => $unused ) {
		if ( $id === 0 || $id === "0" ) {
			continue;
		}
		if ( ! isset( $keep[ (int) $id ] ) ) {
			unset( $values["item_meta"][ $id ] );
		}
	}
	return $values;
}
}

add_filter( "frm_pre_create_entry", "abh_library_strip_item_meta" );
add_filter( "frm_pre_update_entry", "abh_library_strip_item_meta" );

add_filter(
	"frm_fields_in_form",
	function ( $fields, $args ) {
		$form = isset( $args["form"] ) ? $args["form"] : null;
		$fid  = is_object( $form ) ? (int) $form->id : 0;
		if ( $fid !== abh_frm_form_id( "saved-movies-form" ) || ! is_array( $fields ) ) {
			return $fields;
		}
		$keep = array_flip( abh_library_keep_field_ids() );
		$out  = array();
		foreach ( $fields as $field ) {
			$id   = is_array( $field ) ? (int) ( $field["id"] ?? 0 ) : (int) $field->id;
			$type = is_array( $field ) ? ( $field["type"] ?? "" ) : ( $field->type ?? "" );
			if ( $type === "submit" || isset( $keep[ $id ] ) ) {
				$out[] = $field;
			}
		}
		return $out;
	},
	10,
	2
);

add_filter(
	"frm_get_paged_fields",
	function ( $fields, $form_id ) {
		if ( (int) $form_id !== abh_frm_form_id( "saved-movies-form" ) || ! is_array( $fields ) ) {
			return $fields;
		}
		$keep = array_flip( abh_library_keep_field_ids() );
		$out  = array();
		foreach ( $fields as $field ) {
			$id   = is_object( $field ) ? (int) $field->id : (int) ( $field["id"] ?? 0 );
			$type = is_object( $field ) ? $field->type : ( $field["type"] ?? "" );
			if ( $type === "submit" || isset( $keep[ $id ] ) ) {
				$out[] = $field;
			}
		}
		return $out;
	},
	10,
	2
);

add_action(
	"wp_enqueue_scripts",
	function () {
		wp_dequeue_script( "table-sorter" );
		wp_dequeue_script( "table-sorter-metadata" );
		wp_dequeue_script( "table-sorter-custom-js" );
		wp_dequeue_style( "table-sorter-custom-css" );
	},
	999
);
