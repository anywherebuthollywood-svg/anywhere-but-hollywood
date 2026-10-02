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
	if ( ! is_string( $path ) ) {
		return "";
	}
	$only = wp_parse_url( $path, PHP_URL_PATH );
	$path = is_string( $only ) && $only !== "" ? $only : $path;
	if ( ! preg_match( '~/movie/([^/?#]+)~', $path, $m ) ) {
		return "";
	}
	$slug = rawurldecode( $m[1] );
	if ( preg_match( "/^[0-9]+$/", $slug ) ) {
		return $slug;
	}
	$id = 0;
	if ( function_exists( "abh_movie_id_from_public_slug" ) ) {
		$id = (int) abh_movie_id_from_public_slug( $slug );
	}
	if ( $id < 1 ) {
		$post = get_page_by_path( $slug, OBJECT, "movie" );
		$id   = $post ? (int) $post->ID : 0;
	}
	if ( $id < 1 || ! function_exists( "abh_tmdb_id_from_movie" ) ) {
		return "";
	}
	$tmdb = (int) abh_tmdb_id_from_movie( $id );
	return $tmdb > 0 ? (string) $tmdb : "";
}
}

if ( ! function_exists( 'abh_movie_avg_rating_query' ) ) {
function abh_movie_avg_rating_query( $tmdb ) {
	if ( function_exists( 'abh_library_avg_rating_query' ) ) {
		return abh_library_avg_rating_query( $tmdb );
	}
	return array( "avg" => 0, "count" => 0 );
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

add_filter(
	"document_title_parts",
	function ( $parts ) {
		if ( ! is_singular( "movie" ) ) {
			return $parts;
		}
		$title = abh_movie_cf( "movie_name" );
		$year  = abh_movie_cf( "release_year" );
		if ( $title === "" ) {
			return $parts;
		}
		$parts["title"] = $year !== "" ? $title . " (" . $year . ")" : $title;
		return $parts;
	}
);

/**
 * Rewrite a poster/still URL so Facebook can fetch it from Live.
 *
 * @param string $url Image URL.
 * @return string
 */
function abh_public_media_url( $url ) {
	$url = trim( (string) $url );
	if ( $url === "" ) {
		return "";
	}
	if ( strpos( $url, "//" ) === 0 ) {
		$url = "https:" . $url;
	}
	$host = function_exists( "abh_url_host" ) ? abh_url_host( $url ) : (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( $host === "image.tmdb.org" ) {
		return preg_replace( "#/t/p/w\\d+/#", "/t/p/w780/", $url, 1 );
	}
	$path = wp_parse_url( $url, PHP_URL_PATH );
	if ( ! is_string( $path ) || $path === "" || ! function_exists( "abh_public_home" ) ) {
		return $url;
	}
	$local  = function_exists( "abh_is_local_only_host" ) && abh_is_local_only_host( $host );
	$kinsta = function_exists( "abh_is_live_kinsta_host" ) && abh_is_live_kinsta_host( $host );
	if ( $local || $kinsta ) {
		return untrailingslashit( abh_public_home() ) . $path;
	}
	return $url;
}

/**
 * Whether an image URL is hosted on the public site (Facebook can fetch it).
 *
 * @param string $url Image URL.
 */
function abh_share_image_is_ours( $url ) {
	$host = function_exists( "abh_url_host" ) ? abh_url_host( $url ) : (string) wp_parse_url( $url, PHP_URL_HOST );
	$host = preg_replace( "/^www\./", "", strtolower( (string) $host ) );
	return $host === "anywherebuthollywood.com";
}

/**
 * Poster Facebook should unfurl: a writeup still (hosted or TMDB CDN), otherwise the catalog CDN poster.
 *
 * @param int $movie_id Movie post ID.
 * @return array{url:string,width:int,height:int}
 */
function abh_movie_share_image( $movie_id ) {
	$movie_id = (int) $movie_id;
	$out      = array(
		"url"    => "",
		"width"  => 0,
		"height" => 0,
	);
	$pick = static function ( $url, $width = 0, $height = 0 ) {
		$url = function_exists( "abh_public_media_url" ) ? abh_public_media_url( $url ) : trim( (string) $url );
		if ( $url === "" ) {
			return array();
		}
		return array(
			"url"    => $url,
			"width"  => (int) $width,
			"height" => (int) $height,
		);
	};

	if ( function_exists( "abh_writeup_gallery_items" ) ) {
		foreach ( abh_writeup_gallery_items( $movie_id ) as $item ) {
			if ( $item["type"] === "tmdb" ) {
				$url = function_exists( "abh_tmdb_image_url" ) ? abh_tmdb_image_url( $item["path"], "w1280" ) : "";
				$row = $url !== "" ? $pick( $url ) : array();
				if ( $row ) {
					return array_merge( $out, $row );
				}
				continue;
			}
			$aid = (int) $item["id"];
			if ( $aid < 1 ) {
				continue;
			}
			$url = function_exists( "abh_usable_attachment_url" ) ? abh_usable_attachment_url( $aid, "full" ) : "";
			if ( $url === "" ) {
				$src = wp_get_attachment_image_src( $aid, "full" );
				$url = ( is_array( $src ) && ! empty( $src[0] ) ) ? (string) $src[0] : "";
			}
			if ( $url === "" ) {
				continue;
			}
			$public = function_exists( "abh_public_media_url" ) ? abh_public_media_url( $url ) : $url;
			if ( ! abh_share_image_is_ours( $public ) ) {
				continue;
			}
			$meta = wp_get_attachment_image_src( $aid, "full" );
			$row  = $pick( $url, is_array( $meta ) && ! empty( $meta[1] ) ? $meta[1] : 0, is_array( $meta ) && ! empty( $meta[2] ) ? $meta[2] : 0 );
			if ( $row ) {
				return array_merge( $out, $row );
			}
		}
	}

	$cdn = function_exists( "abh_movie_catalog_poster_url" ) ? abh_movie_catalog_poster_url( $movie_id ) : "";
	if ( $cdn !== "" ) {
		$row = $pick( $cdn );
		if ( $row ) {
			return array_merge( $out, $row );
		}
	}

	$tid = (int) get_post_thumbnail_id( $movie_id );
	if ( $tid && ( ! function_exists( "abh_fb_attachment_is_writeup_import" ) || ! abh_fb_attachment_is_writeup_import( $tid ) ) ) {
		$url = function_exists( "abh_usable_attachment_url" ) ? abh_usable_attachment_url( $tid, "full" ) : "";
		if ( $url !== "" ) {
			$meta = wp_get_attachment_image_src( $tid, "full" );
			$row  = $pick( $url, is_array( $meta ) && ! empty( $meta[1] ) ? $meta[1] : 0, is_array( $meta ) && ! empty( $meta[2] ) ? $meta[2] : 0 );
			if ( $row ) {
				return array_merge( $out, $row );
			}
		}
	}

	return $out;
}

/**
 * Open Graph fields for a movie page (Facebook comment unfurl).
 *
 * @param int $movie_id Movie post ID.
 * @return array<string,mixed>
 */
function abh_movie_open_graph( $movie_id = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		$movie_id = (int) get_the_ID();
	}
	$title = trim( (string) get_post_meta( $movie_id, "cf_movie_name", true ) );
	$year  = trim( (string) get_post_meta( $movie_id, "cf_release_year", true ) );
	$desc  = "";
	if ( function_exists( "abh_movie_editorial" ) ) {
		$desc = abh_movie_editorial( $movie_id, true );
	}
	if ( $desc === "" ) {
		$desc = trim( (string) get_post_meta( $movie_id, "cf_tagline", true ) );
	}
	if ( $desc === "" ) {
		$desc = trim( (string) get_post_meta( $movie_id, "cf_overview", true ) );
	}
	if ( $desc !== "" ) {
		$desc = wp_trim_words( wp_strip_all_tags( $desc ), 40, "…" );
	} elseif ( function_exists( "abh_fb_watch_offer_line" ) ) {
		$desc = abh_fb_watch_offer_line( $movie_id ) . " on Anywhere But Hollywood.";
	}
	$label = $title;
	if ( $title !== "" && $year !== "" ) {
		$label = $title . " (" . $year . ")";
	}
	$url = function_exists( "abh_public_permalink" ) ? abh_public_permalink( $movie_id ) : get_permalink( $movie_id );
	$url = is_string( $url ) ? $url : "";
	$img = abh_movie_share_image( $movie_id );
	return array(
		"title"        => $label,
		"description"  => $desc,
		"url"          => $url,
		"image"        => $img["url"],
		"image_width"  => (int) $img["width"],
		"image_height" => (int) $img["height"],
		"site_name"    => get_bloginfo( "name", "display" ),
		"type"         => "video.movie",
	);
}

add_action(
	"wp_head",
	function () {
		if ( ! is_singular( "movie" ) ) {
			return;
		}
		$og = abh_movie_open_graph();
		echo '<meta property="og:type" content="' . esc_attr( $og["type"] ) . '" />' . "\n";
		if ( $og["site_name"] !== "" ) {
			echo '<meta property="og:site_name" content="' . esc_attr( $og["site_name"] ) . '" />' . "\n";
		}
		if ( $og["url"] !== "" ) {
			echo '<meta property="og:url" content="' . esc_url( $og["url"] ) . '" />' . "\n";
		}
		if ( $og["title"] !== "" ) {
			echo '<meta property="og:title" content="' . esc_attr( $og["title"] ) . '" />' . "\n";
			echo '<meta name="twitter:title" content="' . esc_attr( $og["title"] ) . '" />' . "\n";
		}
		if ( $og["description"] !== "" ) {
			echo '<meta name="description" content="' . esc_attr( $og["description"] ) . '" />' . "\n";
			echo '<meta property="og:description" content="' . esc_attr( $og["description"] ) . '" />' . "\n";
			echo '<meta name="twitter:description" content="' . esc_attr( $og["description"] ) . '" />' . "\n";
		}
		if ( $og["image"] !== "" ) {
			echo '<meta property="og:image" content="' . esc_url( $og["image"] ) . '" />' . "\n";
			echo '<meta property="og:image:secure_url" content="' . esc_url( $og["image"] ) . '" />' . "\n";
			if ( ! empty( $og["image_width"] ) && ! empty( $og["image_height"] ) ) {
				echo '<meta property="og:image:width" content="' . (int) $og["image_width"] . '" />' . "\n";
				echo '<meta property="og:image:height" content="' . (int) $og["image_height"] . '" />' . "\n";
			}
			if ( $og["title"] !== "" ) {
				echo '<meta property="og:image:alt" content="' . esc_attr( $og["title"] ) . '" />' . "\n";
			}
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
			echo '<meta name="twitter:image" content="' . esc_url( $og["image"] ) . '" />' . "\n";
		}
	},
	5
);

add_shortcode( "abh_avg_rating", function () {
	return abh_avg_rating_markup();
} );

if ( ! function_exists( 'abh_movie_cf' ) ) {
function abh_movie_cf( $key ) {
	$v = get_post_meta( get_the_ID(), "cf_" . $key, true );
	return is_string( $v ) ? trim( $v ) : "";
}
}

if ( ! function_exists( 'abh_url_host' ) ) {
function abh_url_host( $url ) {
	if ( ! is_string( $url ) || $url === '' ) {
		return '';
	}
	$host = wp_parse_url( $url, PHP_URL_HOST );
	return is_string( $host ) ? strtolower( $host ) : '';
}
}

if ( ! function_exists( 'abh_is_fbcdn_url' ) ) {
function abh_is_fbcdn_url( $url ) {
	$host = abh_url_host( $url );
	if ( $host === '' ) {
		return false;
	}
	if ( $host === 'fbcdn.net' || substr( $host, -10 ) === '.fbcdn.net' ) {
		return true;
	}
	if ( $host === 'facebook.com' || substr( $host, -13 ) === '.facebook.com' ) {
		return true;
	}
	return strpos( $host, 'fbcdn' ) !== false;
}
}

if ( ! function_exists( 'abh_is_local_only_host' ) ) {
function abh_is_local_only_host( $host ) {
	$host = strtolower( (string) $host );
	return $host !== '' && ( substr( $host, -6 ) === '.local' || substr( $host, -12 ) === '.localhost' );
}
}

if ( ! function_exists( 'abh_frontend_image_url' ) ) {
function abh_frontend_image_url( $url ) {
	if ( ! is_string( $url ) ) {
		return '';
	}
	$url = trim( $url );
	if ( $url === '' || abh_is_fbcdn_url( $url ) ) {
		return '';
	}
	$host = abh_url_host( $url );
	$home = abh_url_host( home_url() );
	if ( $host === 'image.tmdb.org' ) {
		return $url;
	}
	if ( $host === '' || $home === '' ) {
		return '';
	}
	if ( abh_is_local_only_host( $host ) && $host !== $home ) {
		return '';
	}
	$norm_host = preg_replace( '/^www\./', '', $host );
	$norm_home = preg_replace( '/^www\./', '', $home );
	if ( $norm_host === $norm_home ) {
		return $url;
	}
	return '';
}
}

if ( ! function_exists( 'abh_upload_url_to_path' ) ) {
function abh_upload_url_to_path( $url ) {
	if ( ! is_string( $url ) || $url === '' ) {
		return '';
	}
	$q = strpos( $url, '?' );
	if ( $q !== false ) {
		$url = substr( $url, 0, $q );
	}
	$uploads = wp_get_upload_dir();
	if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
		return '';
	}
	$baseurl = untrailingslashit( $uploads['baseurl'] );
	if ( strpos( $url, $baseurl . '/' ) !== 0 ) {
		return '';
	}
	return $uploads['basedir'] . substr( $url, strlen( $baseurl ) );
}
}

if ( ! function_exists( 'abh_usable_attachment_url' ) ) {
function abh_usable_attachment_url( $attachment_id, $size = 'full' ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 ) {
		return '';
	}
	$path = get_attached_file( $attachment_id );
	if ( ! is_string( $path ) || $path === '' || ! file_exists( $path ) ) {
		return '';
	}
	$orig = abh_frontend_image_url( (string) wp_get_attachment_url( $attachment_id ) );
	if ( $orig === '' ) {
		return '';
	}
	if ( $size === 'full' ) {
		return $orig;
	}
	$src = wp_get_attachment_image_src( $attachment_id, $size );
	if ( ! is_array( $src ) || empty( $src[0] ) ) {
		return $orig;
	}
	$sized = abh_frontend_image_url( $src[0] );
	$spath = $sized !== '' ? abh_upload_url_to_path( $sized ) : '';
	if ( $sized !== '' && $spath !== '' && file_exists( $spath ) ) {
		return $sized;
	}
	return $orig;
}
}

if ( ! function_exists( 'abh_movie_catalog_poster_url' ) ) {
function abh_movie_catalog_poster_url( $post_id = 0 ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		$post_id = (int) get_the_ID();
	}
	if ( $post_id < 1 ) {
		return '';
	}
	$path = get_post_meta( $post_id, 'cf_poster_path', true );
	if ( is_string( $path ) && $path !== '' && function_exists( 'abh_tmdb_image_url' ) ) {
		$url = abh_tmdb_image_url( $path, 'w500' );
		if ( $url !== '' ) {
			return $url;
		}
	}
	if ( function_exists( 'abh_movie_poster_source_url' ) ) {
		$source = abh_movie_poster_source_url( $post_id );
		if ( $source !== '' && strpos( $source, 'image.tmdb.org' ) !== false ) {
			return $source;
		}
		if ( $source !== '' ) {
			$filtered = abh_frontend_image_url( $source );
			if ( $filtered !== '' ) {
				return $filtered;
			}
		}
	}
	$from_meta = abh_frontend_image_url( (string) get_post_meta( $post_id, 'cf_poster_url', true ) );
	if ( $from_meta !== '' ) {
		return $from_meta;
	}
	$thumb_id = (int) get_post_thumbnail_id( $post_id );
	if ( $thumb_id && ( ! function_exists( 'abh_fb_attachment_is_writeup_import' ) || ! abh_fb_attachment_is_writeup_import( $thumb_id ) ) ) {
		$from_thumb = abh_usable_attachment_url( $thumb_id, 'full' );
		if ( $from_thumb !== '' ) {
			return $from_thumb;
		}
	}
	return '';
}
}

if ( ! function_exists( 'abh_movie_listing_poster_img' ) ) {
function abh_movie_listing_poster_img( $post_id, $attr = array() ) {
	$post_id = (int) $post_id;
	$url     = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $post_id ) : '';
	if ( $url === '' ) {
		return '';
	}
	$alt = '';
	if ( function_exists( 'abh_movie_cf' ) ) {
		$alt = (string) get_post_meta( $post_id, 'cf_movie_name', true );
	}
	if ( $alt === '' ) {
		$alt = get_the_title( $post_id );
	}
	$class = 'wp-post-image';
	if ( is_array( $attr ) && ! empty( $attr['class'] ) ) {
		$class = (string) $attr['class'];
	} elseif ( is_string( $attr ) && $attr !== '' ) {
		parse_str( $attr, $parsed );
		if ( ! empty( $parsed['class'] ) ) {
			$class = (string) $parsed['class'];
		}
	}
	return '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" class="' . esc_attr( $class ) . '" decoding="async" />';
}
}

add_filter(
	'has_post_thumbnail',
	function ( $has, $post ) {
		if ( $has ) {
			return $has;
		}
		$post = get_post( $post );
		if ( ! $post || $post->post_type !== 'movie' ) {
			return $has;
		}
		$url = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $post->ID ) : '';
		return $url !== '';
	},
	10,
	2
);

add_filter(
	'post_thumbnail_html',
	function ( $html, $post_id, $thumb_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'movie' ) {
			return $html;
		}
		$path = (string) get_post_meta( $post_id, 'cf_poster_path', true );
		if ( $path === '' && ( $html !== '' || (int) $thumb_id > 0 ) ) {
			return $html;
		}
		$img = function_exists( 'abh_movie_listing_poster_img' ) ? abh_movie_listing_poster_img( $post_id ) : '';
		return $img !== '' ? $img : $html;
	},
	10,
	3
);

add_filter(
	'post_thumbnail_url',
	function ( $url, $post, $size = '' ) {
		$post = get_post( $post );
		if ( ! $post || $post->post_type !== 'movie' ) {
			return $url;
		}
		$path = (string) get_post_meta( $post->ID, 'cf_poster_path', true );
		if ( $path === '' && is_string( $url ) && $url !== '' ) {
			return $url;
		}
		$cdn = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $post->ID ) : '';
		return $cdn !== '' ? $cdn : $url;
	},
	10,
	3
);

if ( ! function_exists( 'abh_movie_poster_url' ) ) {
function abh_movie_poster_url() {
	return abh_movie_catalog_poster_url( (int) get_the_ID() );
}
}

if ( ! function_exists( 'abh_movie_poster_hero_markup' ) ) {
function abh_movie_poster_hero_markup( $url = '' ) {
	$url = $url !== '' ? abh_frontend_image_url( $url ) : abh_movie_poster_url();
	if ( $url === '' ) {
		return '';
	}
	$alt = abh_movie_cf( 'movie_name' );
	$wh  = '';
	$tid = get_post_thumbnail_id();
	if ( $tid && abh_usable_attachment_url( $tid, 'full' ) === $url ) {
		$meta = wp_get_attachment_image_src( $tid, 'full' );
		if ( is_array( $meta ) && ! empty( $meta[1] ) && ! empty( $meta[2] ) ) {
			$wh = ' width="' . (int) $meta[1] . '" height="' . (int) $meta[2] . '"';
		}
	}
	$src  = esc_url( $url );
	$play = function_exists( 'abh_movie_trailer_play_button' ) ? abh_movie_trailer_play_button() : '';
	$attr = '';
	if ( $play !== '' ) {
		$attr = ' data-trailer="' . esc_attr( abh_movie_cf( 'trailer_key' ) ) . '"';
	}
	return '<div class="poster-hero"' . $attr . '><img class="poster-hero-blur" src="' . $src . '" alt="" aria-hidden="true" decoding="async" /><img src="' . $src . '" alt="' . esc_attr( $alt ) . '"' . $wh . ' fetchpriority="high" decoding="async" />' . $play . '</div>';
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

if ( ! function_exists( 'abh_movie_trailer_play_button' ) ) {
/**
 * Play control for the poster hero. No YouTube request until the visitor presses it.
 * Markup uses only spans so existing poster-hero regex replacements stay intact.
 *
 * @return string
 */
function abh_movie_trailer_play_button() {
	$key = abh_movie_cf( "trailer_key" );
	$url = abh_movie_cf( "trailer_url" );
	if ( $key === "" || $url === "" ) {
		return "";
	}
	if ( ! function_exists( "wp_http_validate_url" ) || ! wp_http_validate_url( $url ) ) {
		return "";
	}
	$name = abh_movie_cf( "trailer_name" );
	$name = $name !== "" ? $name : "Official trailer";
	$html  = '<button type="button" class="movie-trailer-play" aria-label="' . esc_attr( "Play trailer: " . $name ) . '">';
	$html .= '<span class="movie-trailer-badge"><span class="movie-trailer-icon" aria-hidden="true"></span>Trailer</span>';
	$html .= "</button>";
	$html .= '<noscript><a class="movie-trailer-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">Watch the trailer on YouTube</a></noscript>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_cast_names' ) ) {
function abh_movie_cast_names( $cast ) {
	$cast = is_string( $cast ) ? trim( $cast ) : "";
	if ( $cast === "" ) {
		return array();
	}
	$names = array();
	foreach ( array_map( "trim", explode( ",", $cast ) ) as $part ) {
		$prev = "";
		while ( $part !== $prev ) {
			$prev = $part;
			$part = trim( preg_replace( "/\s*\([^()]*\)/", "", $part ) );
		}
		if ( $part !== "" ) {
			$names[] = $part;
		}
	}
	return $names;
}
}

if ( ! function_exists( 'abh_tmdb_logo_url' ) ) {
function abh_tmdb_logo_url() {
	return content_url( 'mu-plugins/abh/assets/tmdb-logo.svg' );
}
}

if ( ! function_exists( 'abh_tmdb_attribution_markup' ) ) {
function abh_tmdb_attribution_markup( $variant = 'block' ) {
	$variant = $variant === 'compact' ? 'compact' : 'block';
	$class   = 'abh-tmdb-credit abh-tmdb-credit--' . $variant;
	$notice  = 'This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.';
	$html    = '<p class="' . esc_attr( $class ) . '">';
	$html   .= '<a class="abh-tmdb-credit-logo" href="https://www.themoviedb.org/" target="_blank" rel="noopener noreferrer">';
	$html   .= '<img src="' . esc_url( abh_tmdb_logo_url() ) . '" alt="The Movie Database" width="80" height="36" />';
	$html   .= '</a>';
	$html   .= '<span class="abh-tmdb-credit-text">' . esc_html( $notice ) . '</span>';
	$html   .= '</p>';
	return $html;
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
	if ( function_exists( "abh_movie_previewing" ) && abh_movie_previewing() ) {
		$html .= '<p class="abh-writeup-preview">Preview of the saved writeup. Visitors still see the catalog page.</p>';
	}
	if ( $title !== "" ) {
		$html .= '<div class="movie-page-heading">';
		$html .= '<h1 class="movie-page-title">' . esc_html( $title );
		if ( $year !== "" ) {
			$html .= ' <span class="movie-year">(' . esc_html( $year ) . ")</span>";
		}
		$html .= "</h1>";
		if ( function_exists( 'abh_movie_share_markup' ) ) {
			$html .= abh_movie_share_markup( (int) get_the_ID() );
		}
		$html .= '</div>';
	} elseif ( function_exists( 'abh_movie_share_markup' ) ) {
		$html .= abh_movie_share_markup( (int) get_the_ID() );
	}
	$html .= abh_avg_rating_markup();
	$html .= function_exists( "abh_library_actions_markup" ) ? abh_library_actions_markup() : "";

	$editorial     = function_exists( "abh_movie_editorial_html" ) ? abh_movie_editorial_html() : "";
	$fb_images     = function_exists( "abh_movie_fb_images_html" ) ? abh_movie_fb_images_html( 0, 4 ) : "";
	$has_editorial = ( $editorial !== "" );

	$fb = "";
	if ( $has_editorial ) {
		$fb .= '<div class="movie-editorial">' . $editorial . "</div>";
	}
	if ( $fb_images !== "" ) {
		$fb .= $fb_images;
	}

	$about = "";
	if ( $tagline !== "" ) {
		$about .= '<p class="movie-page-tagline">' . esc_html( $tagline ) . "</p>";
	}

	$released = abh_movie_cf( "release_date" );
	if ( $released !== "" ) {
		$ts       = strtotime( $released );
		$released = $ts ? date_i18n( "F j, Y", $ts ) : $released;
	} elseif ( $year !== "" ) {
		$released = $year;
	}
	$theatrical = abh_movie_cf( "theatrical_release" );
	if ( $theatrical !== "" ) {
		$tts        = strtotime( $theatrical );
		$theatrical = $tts ? date_i18n( "F j, Y", $tts ) : $theatrical;
	}
	$cast_names = abh_movie_cast_names( abh_movie_cf( "cast" ) );
	$cast_head  = array_slice( $cast_names, 0, 5 );
	$cast_rest  = array_slice( $cast_names, 5 );

	$primary  = "";
	$primary .= abh_movie_credit_row( "Directed By", abh_movie_cf( "director" ) );
	if ( $runtime !== "" && $runtime !== "0" ) {
		$primary .= abh_movie_credit_row( "Runtime", $runtime . " minutes" );
	}
	$primary .= abh_movie_credit_row( "Released", $released );
	if ( $theatrical !== "" ) {
		$primary .= abh_movie_credit_row( "US Theatrical", $theatrical );
	}
	$primary .= abh_movie_credit_row( "Certification", abh_movie_cf( "certification" ) );
	$primary .= abh_movie_credit_row( "Country", abh_movie_cf( "production_countries" ) );
	$primary .= abh_movie_credit_row( "Starring", implode( ", ", $cast_head ) );

	$more  = "";
	$more .= abh_movie_credit_row( "Genres", abh_movie_cf( "genres" ) );
	$more .= abh_movie_credit_row( "Language", abh_movie_cf( "spoken_languages" ) );
	$more .= abh_movie_credit_row( "Origin", abh_movie_cf( "origin_country" ) );
	$more .= abh_movie_credit_row( "Studios", abh_movie_cf( "production_companies" ) );
	$more .= abh_movie_credit_row( "Collection", abh_movie_cf( "collection_name" ) );
	$more .= abh_movie_credit_row( "Written By", abh_movie_cf( "writers" ) );
	$more .= abh_movie_credit_row( "Produced By", abh_movie_cf( "producers" ) );
	$more .= abh_movie_credit_row( "Cinematography", abh_movie_cf( "cinematography" ) );
	$more .= abh_movie_credit_row( "Music", abh_movie_cf( "music" ) );
	$more .= abh_movie_credit_row( "Also Starring", implode( ", ", $cast_rest ) );
	$budget  = abh_movie_cf( "budget" );
	$revenue = abh_movie_cf( "revenue" );
	if ( $budget !== "" && (int) $budget > 0 ) {
		$more .= abh_movie_credit_row( "Budget", '$' . number_format_i18n( (int) $budget ) );
	}
	if ( $revenue !== "" && (int) $revenue > 0 ) {
		$more .= abh_movie_credit_row( "Box Office", '$' . number_format_i18n( (int) $revenue ) );
	}

	if ( $primary !== "" || $more !== "" ) {
		if ( $primary !== "" ) {
			$about .= '<dl class="movie-page-credits">' . $primary . "</dl>";
		}
		if ( $more !== "" ) {
			$about .= '<details class="movie-credits-more"><summary>More Credits</summary>';
			$about .= '<dl class="movie-page-credits movie-page-credits--more">' . $more . "</dl></details>";
		}
	}
	$tmdb_credit = function_exists( 'abh_tmdb_attribution_markup' ) ? abh_tmdb_attribution_markup( 'block' ) : '';
	$credited    = false;
	if ( $about !== "" ) {
		$about    = '<h2 class="movie-page-about">About the Film</h2>' . $about . $tmdb_credit;
		$credited = $tmdb_credit !== '';
	}

	$aside = "";
	if ( function_exists( "abh_justwatch_markup" ) ) {
		$aside .= abh_justwatch_markup( abh_movie_tmdb_id(), $title, $year );
	}
	if ( function_exists( "abh_disc_markup" ) ) {
		$aside .= abh_disc_markup( get_the_ID() );
	}
	if ( $aside !== "" ) {
		$html .= '<div class="movie-page-watch">' . $aside . "</div>";
	}

	if ( $has_editorial ) {
		$tmdb = $about;
	} else {
		if ( $over !== "" ) {
			$fb .= '<div class="movie-overview"><p>' . esc_html( $over ) . "</p></div>";
		}
		$fb  .= $about;
		$tmdb = "";
	}

	$has_left  = ( $fb !== "" );
	$has_right = ( $tmdb !== "" );
	if ( $has_left && $has_right ) {
		$html .= '<div class="movie-page-columns">';
		$html .= '<div class="movie-page-fb">' . $fb . "</div>";
		$html .= '<div class="movie-page-tmdb">' . $tmdb . "</div>";
		$html .= "</div>";
	} elseif ( $has_left ) {
		$html .= '<div class="movie-page-columns movie-page-columns--fb-only">';
		$html .= '<div class="movie-page-fb">' . $fb . "</div>";
		$html .= "</div>";
	} elseif ( $has_right ) {
		$html .= '<div class="movie-page-columns movie-page-columns--tmdb-only">';
		$html .= '<div class="movie-page-tmdb">' . $tmdb . "</div>";
		$html .= "</div>";
	}

	if ( ! $credited && $tmdb_credit !== '' ) {
		$html .= $tmdb_credit;
	}

	if ( function_exists( "abh_movie_more_like_this_markup" ) ) {
		$html .= abh_movie_more_like_this_markup( (int) get_the_ID() );
	}

	$html .= "</div>";
	return $html;
}
}

add_filter( "the_content", function ( $content ) {
	if ( ! is_singular( "movie" ) ) {
		return $content;
	}
	$poster = abh_movie_poster_hero_markup();
	if ( $poster === "" && preg_match( '#<div class="poster-hero"[\s\S]*?</div>#', $content, $m ) && preg_match( '#src=["\'](https?://[^"\']+)#i', $m[0], $src ) ) {
		$from_src = abh_movie_poster_hero_markup( $src[1] );
		if ( $from_src !== "" ) {
			$poster = $from_src;
		}
	}
	if ( $poster !== "" && preg_match( '#<div class="poster-hero"[\s\S]*?</div>#', $content ) ) {
		$content = preg_replace( '#<div class="poster-hero"[\s\S]*?</div>#', $poster, $content, 1 );
	} elseif ( $poster !== "" && strpos( $content, "poster-hero" ) === false ) {
		$content = $poster . '<div class="movie-form-spacer"></div>' . $content;
	}
	if ( strpos( $content, "movie-page-layout" ) !== false ) {
		return $content;
	}
	return $poster . '<div class="movie-form-spacer"></div>' . abh_movie_page_body();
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
		$css = '
.abh-tmdb-credit{display:flex;align-items:flex-start;gap:.65rem;margin:1.25rem 0 0;padding:0;font-size:12px;line-height:1.45;color:#6b7c86;font-weight:400;}
.abh-tmdb-credit-logo{flex:0 0 auto;display:block;line-height:0;opacity:.85;}
.abh-tmdb-credit-logo img{display:block;width:72px;height:auto;}
.abh-tmdb-credit-text{min-width:0;}
.abh-tmdb-credit--compact{margin:.35rem .75rem .5rem;align-items:center;}
.abh-tmdb-credit--compact .abh-tmdb-credit-logo img{width:52px;}
.abh-tmdb-footer{max-width:1100px;margin:0 auto;padding:.75rem 1.25rem 1.25rem;}
.abh-tmdb-footer .abh-tmdb-credit{margin:0;}
.movie-page-tmdb .abh-tmdb-credit,.movie-page-fb .abh-tmdb-credit{margin-top:1.1rem;}
body.single-movie .poster-hero::before,.poster-hero::before{display:none!important}
body.single-movie .poster-hero img.poster-hero-blur,.poster-hero img.poster-hero-blur{position:absolute!important;inset:0;z-index:0!important;width:100%!important;height:100%!important;max-width:none!important;max-height:none!important;object-fit:cover!important;transform:scale(1.2);filter:blur(28px) brightness(0.55);pointer-events:none;box-shadow:none!important;cursor:default}
.poster-hero .movie-trailer-play{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);z-index:2;margin:0;padding:0;border:0;background:transparent;cursor:pointer}
.poster-hero .movie-trailer-badge{display:inline-flex;align-items:center;gap:.5rem;padding:.55rem 1rem;background:rgba(11,22,32,.82);color:#fff;font-weight:700;font-size:.95rem;border-radius:999px;box-shadow:0 2px 12px rgba(0,0,0,.35)}
.poster-hero .movie-trailer-play:hover .movie-trailer-badge,.poster-hero .movie-trailer-play:focus-visible .movie-trailer-badge{background:rgba(11,22,32,.95)}
.movie-trailer-icon{display:inline-block;width:0;height:0;border-style:solid;border-width:7px 0 7px 12px;border-color:transparent transparent transparent #fff}
.poster-hero .movie-trailer-link{position:absolute;left:12px;bottom:12px;z-index:2;color:#fff}
.poster-hero.is-playing{max-height:none!important;min-height:0;padding:0;background:#0b1620;display:flex;justify-content:center;align-items:center}
.poster-hero.is-playing:not(.is-expanded){height:var(--abh-trailer-h)}
.poster-hero.is-playing.is-expanded{max-height:none!important;aspect-ratio:16/9;height:auto;min-height:calc(var(--abh-trailer-h, 220px) + 72px)}
.poster-hero.is-playing img{display:none!important}
.poster-hero.is-playing .movie-trailer-frame{position:relative;height:100%;width:auto;aspect-ratio:16/9;max-width:100%;border:0}
.poster-hero.is-playing.is-expanded .movie-trailer-frame{position:absolute;inset:0;width:100%;height:100%}
.abh-writeup-preview{margin:0 0 1rem;padding:.65rem .85rem;background:#fcf9e8;border:1px solid #dba617;border-radius:4px;color:#2a4657}
.movie-trailer-expand{position:absolute;right:10px;bottom:10px;z-index:3;margin:0;padding:.35rem .7rem;border:0;border-radius:999px;background:rgba(11,22,32,.82);color:#fff;font:inherit;font-size:.8rem;font-weight:700;cursor:pointer}
.movie-trailer-expand:hover,.movie-trailer-expand:focus-visible{background:rgba(11,22,32,.95)}
';
		wp_register_style( 'abh-tmdb-credit', false, array(), '1.0' );
		wp_enqueue_style( 'abh-tmdb-credit' );
		wp_add_inline_style( 'abh-tmdb-credit', $css );
	},
	999
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || is_singular( 'movie' ) || ! function_exists( 'abh_tmdb_attribution_markup' ) ) {
			return;
		}
		echo '<div class="abh-tmdb-footer">' . abh_tmdb_attribution_markup( 'block' ) . '</div>';
	},
	20
);

add_action(
	'wp_footer',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		?>
<script id="abh-movie-trailer">
(function(){
	document.addEventListener('click',function(e){
		var btn=e.target.closest('.movie-trailer-play');
		if(!btn){return;}
		var wrap=btn.closest('.poster-hero[data-trailer]');
		if(!wrap){return;}
		var key=wrap.getAttribute('data-trailer');
		if(!key){return;}
		var h=Math.round(wrap.getBoundingClientRect().height);
		if(h>0){wrap.style.setProperty('--abh-trailer-h',h+'px');}
		var frame=document.createElement('iframe');
		frame.className='movie-trailer-frame';
		frame.src='https://www.youtube-nocookie.com/embed/'+encodeURIComponent(key)+'?autoplay=1&rel=0';
		frame.title='Trailer';
		frame.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');
		frame.setAttribute('allowfullscreen','');
		var expand=document.createElement('button');
		expand.type='button';
		expand.className='movie-trailer-expand';
		expand.setAttribute('aria-expanded','false');
		expand.setAttribute('aria-label','Expand trailer');
		expand.textContent='Expand';
		expand.addEventListener('click',function(ev){
			ev.preventDefault();
			ev.stopPropagation();
			var open=wrap.classList.toggle('is-expanded');
			expand.setAttribute('aria-expanded',open?'true':'false');
			expand.setAttribute('aria-label',open?'Shrink trailer':'Expand trailer');
			expand.textContent=open?'Shrink':'Expand';
		});
		wrap.classList.add('is-playing');
		wrap.innerHTML='';
		wrap.appendChild(frame);
		wrap.appendChild(expand);
	});
})();
</script>
		<?php
	},
	21
);
