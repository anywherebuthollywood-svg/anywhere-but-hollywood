<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'abh_movie_tmdb_id' ) ) {
function abh_movie_tmdb_id() {
	$id = 0;
	if ( is_singular( 'movie' ) ) {
		$id = (int) get_queried_object_id();
	}
	if ( $id < 1 ) {
		$id = (int) get_the_ID();
	}
	if ( $id < 1 ) {
		return '';
	}
	// Writeups keep a public slug in meta and may not have a numeric post_name.
	// Catalog pages usually do. cf_tmdb_id is the shared source of truth so
	// Where to watch and "Movies they don't want you to see" resolve the same
	// film on both page types.
	if ( function_exists( 'abh_tmdb_id_from_movie' ) ) {
		$tmdb = (int) abh_tmdb_id_from_movie( $id );
		if ( $tmdb > 0 ) {
			return (string) $tmdb;
		}
	}
	$slug = (string) get_post_field( 'post_name', $id );
	if ( preg_match( '/^[0-9]+$/', $slug ) ) {
		return $slug;
	}
	if ( preg_match( '/^([0-9]+)(?:-[0-9]+)?$/', $slug, $m ) ) {
		return $m[1];
	}
	return '';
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
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'cf_tmdb_id' AND meta_value = %s LIMIT 1",
			$tmdb
		)
	);
	if ( $id < 1 ) {
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'movie' AND post_status = 'publish' AND (post_name = %s OR post_name LIKE %s) LIMIT 1",
				$tmdb,
				$wpdb->esc_like( $tmdb ) . '-%'
			)
		);
	}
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
	// TMDB's API FAQ specifies this notice verbatim. Do not reword or "improve" it.
	$notice  = 'This product uses the TMDB API but is not endorsed or certified by TMDB.';
	$html    = '<p class="' . esc_attr( $class ) . '">';
	$html   .= '<a class="abh-tmdb-credit-logo" href="https://www.themoviedb.org/" target="_blank" rel="noopener noreferrer">';
	$html   .= '<img src="' . esc_url( abh_tmdb_logo_url() ) . '" alt="The Movie Database (TMDB)" width="72" height="31" />';
	$html   .= '</a>';
	$html   .= '<span class="abh-tmdb-credit-text">' . esc_html( $notice ) . '</span>';
	$html   .= '</p>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_mine_markup' ) ) {
/**
 * Hero line for the member's saved services versus this film.
 *
 * Three states: chips when a saved service is showing it, a not-streaming
 * note when none are, and a prompt to add services when none are saved.
 *
 * @param string $tmdb
 * @return string
 */
function abh_movie_page_mine_markup( $tmdb ) {
	if ( ! is_user_logged_in() ) {
		$join = function_exists( 'abh_join_url' ) ? abh_join_url( get_permalink() ) : ( function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url() );
		$note  = '<p class="movie-page-hero-mine-note abh-guest-nudge">';
		$note .= esc_html__( 'Tell us your streaming services and we\'ll flag which films are ready to watch.', 'abh' );
		$note .= ' <a href="' . esc_url( $join ) . '">' . esc_html__( 'Join free', 'abh' ) . '</a> ';
		$note .= esc_html__( 'to set yours up.', 'abh' );
		$note .= '</p>';
		return '<div class="movie-page-hero-mine is-guest">' . $note . '</div>';
	}
	$services_url = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : home_url( '/library/?services=1' );
	$has_svcs     = function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
	if ( ! $has_svcs ) {
		$note  = '<p class="movie-page-hero-mine-note">';
		$note .= '<a href="' . esc_url( $services_url ) . '">' . esc_html__( 'Add your streaming services', 'abh' ) . '</a>';
		$note .= ' ' . esc_html__( 'to see where you can watch this.', 'abh' );
		$note .= '</p>';
		return '<div class="movie-page-hero-mine is-empty">' . $note . '</div>';
	}
	$key = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $key === '' || ! function_exists( 'abh_member_stream_offers_for_tmdbs' ) || ! function_exists( 'abh_member_stream_logos_markup' ) ) {
		return '';
	}
	// Subscription, free and ad-supported matches are "on your services".
	// Rent/buy-only matches (say Apple TV) are listed apart so a saved store
	// never reads as part of a subscription.
	$stream = abh_member_stream_offers_for_tmdbs( array( $key ), 0, array( 'types' => array( 'flatrate', 'free', 'ads' ) ) );
	$rent   = abh_member_stream_offers_for_tmdbs( array( $key ), 0, array( 'types' => array( 'rent', 'buy' ) ) );
	$offers = ! empty( $stream[ $key ] ) ? $stream[ $key ] : array();
	$have   = array();
	foreach ( $offers as $row ) {
		$have[ isset( $row['id'] ) ? (int) $row['id'] : 0 ] = true;
	}
	$shop = array();
	foreach ( ! empty( $rent[ $key ] ) ? $rent[ $key ] : array() as $row ) {
		$rid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $rid > 0 && ! isset( $have[ $rid ] ) ) {
			$shop[] = $row;
		}
	}
	$chips      = $offers ? abh_member_stream_logos_markup( $offers ) : '';
	$shop_chips = $shop
		? abh_member_stream_logos_markup(
			$shop,
			array(
				'linked' => false,
				'tip'    => /* translators: %s: service name */ __( 'Rent or buy on %s', 'abh' ),
			)
		)
		: '';
	$shop_label = __( 'Rent or buy:', 'abh' );
	$row_html   = static function ( $label, $chip_html ) {
		return '<div class="movie-page-hero-mine-row"><p class="movie-page-hero-mine-label">' . esc_html( $label ) . '</p>' . $chip_html . '</div>';
	};
	$names_of   = static function ( $rows ) {
		$names = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['name'] ) ) {
				$names[] = (string) $row['name'];
			}
		}
		return function_exists( 'abh_member_stream_list_phrase' ) ? abh_member_stream_list_phrase( $names ) : implode( ', ', $names );
	};
	if ( $chips === '' && $shop_chips === '' ) {
		$note  = '<p class="movie-page-hero-mine-note">';
		$note .= esc_html__( 'Not streaming on', 'abh' ) . ' ';
		$note .= '<a href="' . esc_url( $services_url ) . '">' . esc_html__( 'your services', 'abh' ) . '</a>';
		$note .= '.';
		$note .= '</p>';
		return '<div class="movie-page-hero-mine is-off">' . $note . '</div>';
	}
	if ( $chips === '' ) {
		$note  = '<p class="movie-page-hero-mine-note">';
		$note .= esc_html__( 'Not streaming on', 'abh' ) . ' ';
		$note .= '<a href="' . esc_url( $services_url ) . '">' . esc_html__( 'your services', 'abh' ) . '</a>';
		$note .= '.';
		$note .= '</p>';
		$phrase = $names_of( $shop );
		$aria   = $shop_label . ( $phrase !== '' ? ' ' . $phrase : '' );
		return '<div class="movie-page-hero-mine is-off has-shop" role="group" aria-label="' . esc_attr( $aria ) . '">' . $note . $row_html( $shop_label, $shop_chips ) . '</div>';
	}
	$label  = __( 'On your services:', 'abh' );
	$phrase = $names_of( $offers );
	$aria   = $phrase !== '' ? $label . ' ' . $phrase : $label;
	if ( $shop_chips !== '' ) {
		$shop_phrase = $names_of( $shop );
		$aria       .= '. ' . $shop_label . ( $shop_phrase !== '' ? ' ' . $shop_phrase : '' );
	}
	$html   = '<div class="movie-page-hero-mine is-on' . ( $shop_chips !== '' ? ' has-shop' : '' ) . '" role="group" aria-label="' . esc_attr( $aria ) . '">';
	$html  .= $row_html( $label, $chips );
	if ( $shop_chips !== '' ) {
		$html .= $row_html( $shop_label, $shop_chips );
	}
	$html  .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_chrome' ) ) {
function abh_movie_page_chrome() {
	$title = abh_movie_cf( "movie_name" );
	$year  = abh_movie_cf( "release_year" );
	$html  = '<div class="movie-page-hero-identity">';
	if ( $title !== "" ) {
		$html .= '<div class="movie-page-heading">';
		$html .= '<h1 class="movie-page-title">' . esc_html( $title );
		if ( $year !== "" ) {
			// Brackets the way the share text, the library cards and the old
			// heading all print the year, so the title reads the same wherever
			// it is picked up.
			$html .= ' <span class="movie-year">(' . esc_html( $year ) . ")</span>";
		}
		$html .= "</h1></div>";
	}
	$tagline = abh_movie_cf( "tagline" );
	if ( $tagline !== "" ) {
		$html .= '<p class="movie-page-tagline">' . esc_html( $tagline ) . "</p>";
	}
	$html .= "</div>";
	$director = abh_movie_cf( "director" );
	$runtime  = abh_movie_cf( "runtime" );
	$genres   = abh_movie_cf( "genres" );
	$credit   = '';
	if ( $director !== "" ) {
		$credit .= '<span class="movie-page-hero-director">' . esc_html( $director ) . '</span>';
	}
	if ( $runtime !== "" && $runtime !== "0" ) {
		if ( $credit !== '' ) {
			$credit .= '<span class="movie-page-hero-meta-sep"> · </span>';
		}
		$credit .= '<span class="movie-page-hero-runtime">' . esc_html( $runtime . ' min' ) . '</span>';
	}
	if ( $credit !== '' || $genres !== '' ) {
		$html .= '<div class="movie-page-hero-meta">';
		if ( $credit !== '' ) {
			$html .= '<p class="movie-page-hero-meta-row movie-page-hero-meta-line">' . $credit . '</p>';
		}
		if ( $genres !== '' ) {
			$html .= '<p class="movie-page-hero-meta-row movie-page-hero-genres">' . esc_html( $genres ) . '</p>';
		}
		$html .= '</div>';
	}
	$tmdb = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	if ( function_exists( 'abh_movie_page_mine_markup' ) ) {
		$html .= abh_movie_page_mine_markup( $tmdb );
	}
	$avail = function_exists( 'abh_avail_icons_markup' ) ? abh_avail_icons_markup( (int) get_the_ID(), $tmdb, true ) : '';
	$share = function_exists( 'abh_movie_share_markup' ) ? abh_movie_share_markup( (int) get_the_ID() ) : '';
	if ( $share !== '' || $avail !== '' ) {
		$html .= '<div class="movie-page-hero-foot">';
		$html .= $share;
		$html .= $avail;
		$html .= '</div>';
	}
	if ( function_exists( 'abh_critical_consensus_markup' ) ) {
		$html .= abh_critical_consensus_markup( (int) get_the_ID() );
	}
	if ( function_exists( 'abh_social_also_markup' ) ) {
		$html .= abh_social_also_markup( (int) get_the_ID() );
	}
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_hero_actions' ) ) {
function abh_movie_page_hero_actions() {
	$actions = function_exists( 'abh_library_actions_markup' ) ? abh_library_actions_markup() : '';
	if ( $actions === '' ) {
		return '';
	}
	// Logged-in movie pages keep this marker in the aside so the content filter
	// does not inject a second copy as a hero grid sibling.
	if ( is_user_logged_in() ) {
		return '<div class="movie-page-hero-actions" hidden>' . $actions . '</div>';
	}
	return '<div class="movie-page-hero-actions">' . $actions . '</div>';
}
}

if ( ! function_exists( 'abh_movie_page_place_markup' ) ) {
/**
 * Someday / Next Up / Saw it / Loved it under the movie poster.
 *
 * @return string
 */
function abh_movie_page_place_markup() {
	if ( ! function_exists( 'abh_journal_icon_button' ) && ! function_exists( 'abh_library_action_icon' ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_movie_tmdb_id' ) ? (string) abh_movie_tmdb_id() : '';
	$row  = ( $tmdb !== '' && function_exists( 'abh_library_get_by_tmdb' ) )
		? abh_library_get_by_tmdb( get_current_user_id(), $tmdb )
		: null;
	if ( $row && function_exists( 'abh_library_enrich' ) ) {
		$row = abh_library_enrich( $row );
	}
	$watched = 0;
	$queued  = false;
	if ( $row ) {
		$watched = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : ( ! empty( $row['watched'] ) ? 1 : 0 );
		$queued  = function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row );
	}
	$someday = $row && ! $queued && $watched === 0;
	if ( $tmdb === '' && $row && ! empty( $row['tmdb_id'] ) ) {
		$tmdb = (string) $row['tmdb_id'];
	}
	$eid     = $row && ! empty( $row['id'] ) ? (string) (int) $row['id'] : '0';
	$icon_fn = function_exists( 'abh_library_action_icon' ) ? 'abh_library_action_icon' : null;
	$loved   = $row && function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row );
	$put_back_attr = ( $queued && function_exists( 'abh_library_put_back_data_attr' ) ) ? abh_library_put_back_data_attr( $row ) : '';
	$someday_url = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1' );
	$watched_url = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
	$html    = '<div class="movie-page-hero-journal-place"'
		. ( $tmdb !== '' ? ' data-tmdb="' . esc_attr( $tmdb ) . '"' : '' )
		. $put_back_attr
		. ' data-someday-url="' . esc_url( $someday_url ) . '"'
		. ' data-watched-url="' . esc_url( $watched_url ) . '"'
		. '>';
	$html   .= '<div class="movie-page-hero-journal-place-icons">';
	$btn     = function_exists( 'abh_journal_icon_button' ) ? 'abh_journal_icon_button' : null;
	if ( $someday ) {
		$html .= $btn
			? $btn( 'abh-icon-btn movie-page-hero-journal-someday', __( 'Remove from library', 'abh' ), 'bookmark', true, ' data-entry-id="' . esc_attr( $eid ) . '" data-someday="1" data-confirm-delete="1"' )
			: '<button type="button" class="abh-icon-btn abh-icon-btn-active movie-page-hero-journal-someday" data-entry-id="' . esc_attr( $eid ) . '" data-someday="1" data-confirm-delete="1" aria-label="' . esc_attr__( 'Remove from library', 'abh' ) . '" aria-pressed="true">'
				. ( $icon_fn ? $icon_fn( 'bookmark' ) : '' )
				. '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Remove from library', 'abh' ) . '</span></button>';
	} else {
		$lock_someday = ( $watched === 1 || $loved );
		$html        .= $btn
			? $btn( 'abh-icon-btn abh-taste-someday' . ( $lock_someday ? ' abh-icon-btn-locked' : '' ), __( 'Someday', 'abh' ), 'bookmark', false, ' data-tmdb="' . esc_attr( $tmdb ) . '"' )
			: '<button type="button" class="abh-icon-btn abh-taste-someday' . ( $lock_someday ? ' abh-icon-btn-locked' : '' ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr__( 'Someday', 'abh' ) . '" aria-pressed="false"' . ( $lock_someday ? ' aria-disabled="true" tabindex="-1"' : '' ) . '>'
				. ( $icon_fn ? $icon_fn( 'bookmark' ) : '' )
				. '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Someday', 'abh' ) . '</span></button>';
	}
	$html .= $btn
		? $btn( 'abh-icon-btn abh-mystuff-queue', __( 'Next Up', 'abh' ), 'queue', $queued, ' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="' . ( $queued ? '0' : '1' ) . '"' . $put_back_attr )
		: '<button type="button" class="abh-icon-btn abh-mystuff-queue' . ( $queued ? ' abh-icon-btn-active' : '' ) . '" data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="' . ( $queued ? '0' : '1' ) . '"' . $put_back_attr . ' aria-label="' . esc_attr__( 'Next Up', 'abh' ) . '" aria-pressed="' . ( $queued ? 'true' : 'false' ) . '">'
			. ( $icon_fn ? $icon_fn( 'queue' ) : '' )
			. '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Next Up', 'abh' ) . '</span></button>';
	$html .= $btn
		? $btn( 'abh-icon-btn movie-page-hero-journal-open', __( 'Saw it', 'abh' ), 'eye', $watched === 1, ' data-status="watched"' )
		: '<button type="button" class="abh-icon-btn movie-page-hero-journal-open' . ( $watched === 1 ? ' abh-icon-btn-active' : '' ) . '" data-status="watched" aria-label="' . esc_attr__( 'Saw it', 'abh' ) . '" aria-pressed="' . ( $watched === 1 ? 'true' : 'false' ) . '">'
			. ( $icon_fn ? $icon_fn( 'eye' ) : '' )
			. '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Saw it', 'abh' ) . '</span></button>';
	$html .= $btn
		? $btn( 'abh-icon-btn abh-heart-watched', __( 'Saw it, loved it!', 'abh' ), 'heart', $loved, ' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '"' )
		: '<button type="button" class="abh-icon-btn abh-heart-watched' . ( $loved ? ' abh-icon-btn-active' : '' ) . '" data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr__( 'Saw it, loved it!', 'abh' ) . '" aria-pressed="' . ( $loved ? 'true' : 'false' ) . '">'
			. ( $icon_fn ? $icon_fn( 'heart' ) : '' )
			. '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Saw it, loved it!', 'abh' ) . '</span></button>';
	$html .= '</div>';
	if ( function_exists( 'abh_movie_page_journal_shelf_markup' ) ) {
		$html .= abh_movie_page_journal_shelf_markup( $queued, $someday, $watched, $loved );
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_hero_poster_column' ) ) {
function abh_movie_page_hero_poster_column( $poster ) {
	$place = function_exists( 'abh_movie_page_place_markup' ) ? abh_movie_page_place_markup() : '';
	if ( $poster === '' && $place === '' ) {
		return '';
	}
	$html = '<div class="movie-page-hero-poster">';
	if ( $poster !== '' ) {
		$html .= '<div class="movie-page-hero-poster-frame">' . $poster;
		if ( $place !== '' ) {
			$html .= '<svg class="abh-movie-frame-bump" aria-hidden="true" focusable="false" viewBox="0 0 162 50"><rect class="abh-movie-frame-bump-gap" x="1" y="0" width="160" height="3"></rect><path fill="none" stroke="rgba(201,140,40,.5)" stroke-width="1" stroke-linejoin="round" d="M 0.5 0.5 V 31.5 A 18 18 0 0 0 18.5 49.5 H 143.5 A 18 18 0 0 0 161.5 31.5 V 0.5"></path></svg>';
		}
		$html .= '</div>';
	}
	$html .= $place;
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_journal_view_markup' ) ) {
function abh_movie_page_journal_view_markup( $row ) {
	$html  = '<div class="movie-page-hero-journal-view">';
	$watched = 0;
	$queued  = false;
	if ( $row ) {
		$watched = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : ( ! empty( $row['watched'] ) ? 1 : 0 );
		$queued  = function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row );
	}
	$someday = $row && ! $queued && $watched === 0;
	$html   .= '<div class="movie-page-hero-journal-meta">';
	$post_id = 0;
	if ( $row && ! empty( $row['tmdb_id'] ) && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $row['tmdb_id'] );
	}
	if ( $post_id < 1 && is_singular( 'movie' ) ) {
		$post_id = (int) get_the_ID();
	}
	$viewings = function_exists( 'abh_library_viewings_markup' ) ? abh_library_viewings_markup( isset( $row['viewings'] ) ? $row['viewings'] : array(), '', isset( $row['notes'] ) ? $row['notes'] : '', true, $post_id ) : '';
	if ( $viewings !== '' ) {
		$html .= $viewings;
	}
	$html .= '</div>';
	if ( $viewings === '' ) {
		$notes = function_exists( 'abh_format_notes_html' ) ? abh_format_notes_html( isset( $row['notes'] ) ? $row['notes'] : '' ) : '';
		if ( $notes !== '' ) {
			$html .= '<div class="movie-notes"><div class="movie-notes-text">' . $notes . '</div></div>';
		} else {
			$placeholder = function_exists( 'abh_library_note_placeholder' )
				? abh_library_note_placeholder()
				: __( 'Add a date and/or a note, URL, or YouTube video', 'abh' );
			$html .= '<textarea class="movie-page-hero-journal-empty" rows="3" readonly placeholder="' . esc_attr( $placeholder ) . '" aria-label="' . esc_attr( $placeholder ) . '"></textarea>';
		}
	}
	$html   .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_journal_shelf_markup' ) ) {
/**
 * One-line shelf status under the movie-page action icons.
 *
 * @param bool $queued  In Next Up.
 * @param bool $someday On the Someday Stack.
 * @param int  $watched 1 when marked Saw it.
 * @param bool $loved   Loved it.
 * @return string
 */
function abh_movie_page_journal_shelf_markup( $queued, $someday, $watched, $loved ) {
	$someday_url = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1' );
	$watched_url = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
	$saw         = (int) $watched === 1 || $loved;
	$label       = '';
	$href        = '';
	if ( $saw && $queued && $loved ) {
		$label = __( 'Saw it, loved it, wanna see it again', 'abh' );
		$href  = $watched_url;
	} elseif ( $saw && $queued ) {
		$label = __( 'Saw it, wanna see it again', 'abh' );
		$href  = $watched_url;
	} elseif ( $queued ) {
		$label = __( 'In Next Up', 'abh' );
		$href  = $someday_url;
	} elseif ( $someday ) {
		$label = __( 'In my Someday Stack', 'abh' );
		$href  = $someday_url;
	} elseif ( $loved ) {
		$label = __( 'Saw it, loved it', 'abh' );
		$href  = $watched_url;
	} elseif ( $saw ) {
		$label = __( 'Saw it', 'abh' );
		$href  = $watched_url;
	}
	$html  = '<p class="movie-page-hero-journal-shelf"' . ( $label === '' ? ' hidden' : '' ) . '>';
	$html .= '<a class="movie-page-hero-journal-shelf-link" href="' . esc_url( $href !== '' ? $href : '#' ) . '">' . esc_html( $label ) . '</a>';
	$html .= '</p>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_journal_markup' ) ) {
function abh_movie_page_journal_markup() {
	if ( is_user_logged_in() && ! function_exists( 'abh_library_journal_form_markup' ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	$row  = ( $tmdb !== '' && function_exists( 'abh_library_get_by_tmdb' ) )
		? abh_library_get_by_tmdb( get_current_user_id(), $tmdb )
		: null;
	if ( $row && function_exists( 'abh_library_enrich' ) ) {
		$row = abh_library_enrich( $row );
	}
	$someday_url = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1' );
	$watched_url = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
	$html  = '<aside class="movie-page-hero-journal" aria-label="Journal (private)" data-someday-url="' . esc_url( $someday_url ) . '" data-watched-url="' . esc_url( $watched_url ) . '">';
	$html .= '<div class="movie-page-hero-journal-head">';
	$html .= '<div class="movie-page-hero-journal-label">';
	$html .= '<h2 class="movie-page-hero-journal-title">Journal</h2>';
	$lock_tip = __( 'This panel is private', 'abh' );
	$html .= '<span class="movie-page-hero-journal-lock" tabindex="0">';
	$html .= '<svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true" focusable="false"><rect x="6.2" y="11" width="11.6" height="9.2" rx="1.6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.6 11V8.4a3.4 3.4 0 0 1 6.8 0V11" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
	$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( $lock_tip ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $lock_tip ) . '</span>';
	$html .= '<span class="screen-reader-text">' . esc_html( $lock_tip ) . '</span>';
	$html .= '</span>';
	$html .= '</div>';
	$gate_class = '';
	$gate_attrs = '';
	if ( ! is_user_logged_in() ) {
		$gate_class = ' abh-login-gate';
		$gate_attrs = ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	}
	$html .= '<div class="movie-page-hero-journal-start">';
	$html .= '<button type="button" class="movie-page-hero-journal-add-watch' . esc_attr( $gate_class ) . '" aria-expanded="false"' . $gate_attrs . '>' . esc_html__( 'Add watch', 'abh' ) . '</button>';
	$html .= '<button type="button" class="movie-page-hero-journal-add-note' . esc_attr( $gate_class ) . '" aria-expanded="false"' . $gate_attrs . '>' . esc_html__( 'Add note', 'abh' ) . '</button>';
	$html .= '</div>';
	$html .= '<button type="button" class="movie-page-hero-journal-cancel" hidden>Cancel</button>';
	$html .= '</div>';
	$html .= abh_movie_page_journal_view_markup( $row );
	if ( is_user_logged_in() && function_exists( 'abh_library_journal_form_markup' ) ) {
		$html .= '<div class="movie-page-hero-journal-editor" hidden>';
		$html .= abh_library_journal_form_markup( $row, $row ? 'edit' : 'add' );
		$html .= '</div>';
	}
	$html .= '</aside>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_watch_markup' ) ) {
function abh_movie_page_watch_markup() {
	$title   = abh_movie_cf( 'movie_name' );
	$year    = abh_movie_cf( 'release_year' );
	$tmdb_id = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	$watch   = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb_id, $title, $year, false, 'Streaming options' ) : '';
	if ( $watch === '' ) {
		$watch = '<p class="abh-justwatch-empty abh-justwatch-empty--anywhere">No subscription, rental, or purchase options listed in any country right now.</p>';
	}
	$discs      = function_exists( 'abh_disc_markup' ) ? abh_disc_markup( get_the_ID() ) : '';
	$film_label = $title !== '' ? ( $title . ( $year !== '' ? ' (' . $year . ')' : '' ) ) : '';
	$view       = ( $tmdb_id !== '' && function_exists( 'abh_justwatch_view' ) )
		? abh_justwatch_view( $tmdb_id, $title, $year, '', true )
		: array();
	$treasure   = ! empty( $view['nowhere'] ) && function_exists( 'abh_avail_state' ) && ! empty( abh_avail_state( (int) get_the_ID(), $tmdb_id, true )['hunt'] );
	$html       = '<div class="movie-page-watch">';
	if ( $treasure && $film_label !== '' ) {
		$avail_heading = $film_label . ' is buried treasure';
		$html         .= '<section class="movie-page-avail" aria-label="' . esc_attr( $avail_heading ) . '">';
		$html         .= '<p class="abh-justwatch-title abh-justwatch-title--treasure">';
		$html         .= '<span class="abh-avail-icon abh-avail-icon--hunt" aria-hidden="true"></span>';
		$html         .= esc_html( $avail_heading );
		$html         .= '</p>';
	} else {
		$avail_heading = 'How to see';
		if ( $film_label !== '' ) {
			$avail_heading .= ' ' . $film_label;
		}
		$html .= '<section class="movie-page-avail" aria-label="' . esc_attr( $avail_heading ) . '">';
		$html .= '<p class="abh-justwatch-title">' . esc_html( $avail_heading ) . '</p>';
	}
	if ( $watch !== '' ) {
		$html .= '<div class="movie-page-avail-stream">' . $watch . '</div>';
	}
	$html .= $discs;
	$html .= '</section></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_page_body' ) ) {
function abh_movie_page_body() {
	$title   = abh_movie_cf( "movie_name" );
	$year    = abh_movie_cf( "release_year" );
	$over    = abh_movie_cf( "overview" );
	$runtime = abh_movie_cf( "runtime" );
	$html    = '<div class="movie-page-layout">';
	if ( function_exists( "abh_movie_previewing" ) && abh_movie_previewing() ) {
		$html .= '<p class="abh-writeup-preview">Preview of the saved writeup. Visitors still see the catalog page.</p>';
	}

	$editorial     = function_exists( "abh_movie_editorial_html" ) ? abh_movie_editorial_html() : "";
	$has_editorial = ( $editorial !== "" );
	$is_catalog    = ! $has_editorial;
	$fb_images     = function_exists( "abh_movie_fb_images_html" ) ? abh_movie_fb_images_html( 0, $is_catalog ? 2 : 4 ) : "";

	$fb = "";
	if ( $has_editorial ) {
		$fb .= '<div class="movie-editorial">' . $editorial . "</div>";
		// The pages the fact check read, collapsed under the writeup. Only a
		// writeup the film page itself is showing gets one: $has_editorial is
		// already false for a draft or a held writeup no visitor may read.
		if ( function_exists( "abh_writeup_sources_published_html" ) ) {
			$fb .= abh_writeup_sources_published_html( (int) get_the_ID() );
		}
	}
	$about = "";
	if ( ! $has_editorial && $over !== "" ) {
		$about .= '<div class="movie-overview"><p>' . esc_html( $over ) . "</p></div>";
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
	$cast_head  = $has_editorial ? array_slice( $cast_names, 0, 5 ) : $cast_names;
	$cast_rest  = $has_editorial ? array_slice( $cast_names, 5 ) : array();

	$primary  = "";
	// The hero prints the director's name bare ("François Ozon · 102 min ·
	// Crime"), which says who but never what: a reader who does not already
	// know the name has to infer it from its place in the line. The credits are
	// where the label belongs, and they carried every other hand -- writer,
	// producer, cinematographer, composer -- while the one credit the film is
	// usually known by went unlabelled.
	$primary .= abh_movie_credit_row( "Directed by", abh_movie_cf( "director" ) );
	$primary .= abh_movie_credit_row( "Released", $released );
	if ( $theatrical !== "" ) {
		$primary .= abh_movie_credit_row( "US theatrical", $theatrical );
	}
	$primary .= abh_movie_credit_row( "Certification", abh_movie_cf( "certification" ) );
	$primary .= abh_movie_credit_row( "Country", abh_movie_cf( "production_countries" ) );
	$primary .= abh_movie_credit_row( "Starring", implode( ", ", $cast_head ) );

	$more  = "";
	$language = abh_movie_cf( "spoken_languages" );
	if ( $language !== "" && strcasecmp( $language, "No Language" ) !== 0 ) {
		$more .= abh_movie_credit_row( "Language", $language );
	}
	$more .= abh_movie_credit_row( "Origin", abh_movie_cf( "origin_country" ) );
	$more .= abh_movie_credit_row( "Studios", abh_movie_cf( "production_companies" ) );
	$more .= abh_movie_credit_row( "Belongs to", abh_movie_cf( "collection_name" ) );
	$more .= abh_movie_credit_row( "Written by", abh_movie_cf( "writers" ) );
	$more .= abh_movie_credit_row( "Produced by", abh_movie_cf( "producers" ) );
	$more .= abh_movie_credit_row( "Cinematography", abh_movie_cf( "cinematography" ) );
	$more .= abh_movie_credit_row( "Music", abh_movie_cf( "music" ) );
	$more .= abh_movie_credit_row( "Also starring", implode( ", ", $cast_rest ) );
	$budget  = abh_movie_cf( "budget" );
	$revenue = abh_movie_cf( "revenue" );
	if ( $budget !== "" && (int) $budget > 0 ) {
		$more .= abh_movie_credit_row( "Budget", '$' . number_format_i18n( (int) $budget ) );
	}
	if ( $revenue !== "" && (int) $revenue > 0 ) {
		$more .= abh_movie_credit_row( "Box office", '$' . number_format_i18n( (int) $revenue ) );
	}

	if ( $primary !== "" || $more !== "" ) {
		if ( $has_editorial ) {
			if ( $primary !== "" ) {
				$about .= '<dl class="movie-page-credits">' . $primary . "</dl>";
			}
			if ( $more !== "" ) {
				$about .= '<details class="movie-credits-more"><summary>More credits</summary>';
				$about .= '<dl class="movie-page-credits movie-page-credits--more">' . $more . "</dl></details>";
			}
		} else {
			$about .= '<dl class="movie-page-credits">' . $primary . $more . "</dl>";
		}
	}
	if ( $about !== "" ) {
		$about = '<h2 class="movie-page-about">About the film</h2>' . $about;
	}

	$tmdb_id = abh_movie_tmdb_id();
	$beyond  = "";
	if ( $tmdb_id !== "" && function_exists( "abh_beyond_for_payload" ) && function_exists( "abh_beyond_markup" ) ) {
		$beyond = abh_beyond_markup( abh_beyond_for_payload( $tmdb_id ) );
	}

	// Watch options sit in their own band under the hero. Left: about, writeup,
	// stills. Right: related rails.
	$left = "";
	if ( $about !== "" ) {
		$left .= '<div class="movie-page-tmdb">' . $about . "</div>";
	}
	if ( $fb !== "" ) {
		$left .= '<div class="movie-page-fb">' . $fb . "</div>";
	}
	if ( $fb_images !== "" ) {
		$stills_class = 'movie-page-stills' . ( $is_catalog ? ' movie-page-stills--catalog' : '' );
		$left .= '<div class="' . esc_attr( $stills_class ) . '">' . $fb_images . "</div>";
	}
	if ( function_exists( 'abh_conjure_movie_pills_markup' ) ) {
		$vibes = abh_conjure_movie_pills_markup( (int) get_the_ID() );
		if ( $vibes !== '' ) {
			$left .= $vibes;
		}
	}
	$right_inner = $beyond;
	if ( function_exists( "abh_movie_more_like_this_markup" ) ) {
		$right_inner .= abh_movie_more_like_this_markup( (int) get_the_ID() );
	}
	if ( function_exists( "abh_recent_discussed_markup" ) ) {
		// The rail sits under Featured movies: skip this film and the posters
		// already shown in that grid instead of repeating them.
		$rail_skip = array( (int) get_the_ID() );
		if ( function_exists( "abh_movie_related_ids" ) ) {
			$rail_skip = array_merge( $rail_skip, (array) abh_movie_related_ids( (int) get_the_ID(), is_user_logged_in() ? 6 : 9 ) );
		}
		$right_inner .= abh_recent_discussed_markup( defined( 'ABH_DISCUSS_RAIL_CARDS' ) ? (int) ABH_DISCUSS_RAIL_CARDS : 12, $rail_skip );
	}
	$articles_band = function_exists( 'abh_articles_about_film_markup' ) ? abh_articles_about_film_markup( (int) get_the_ID() ) : '';
	if ( $articles_band !== '' ) {
		$html .= $articles_band;
	}
	$watch_band = function_exists( 'abh_movie_page_watch_markup' ) ? abh_movie_page_watch_markup() : '';
	$html      .= $watch_band;
	if ( $left !== "" || $right_inner !== "" ) {
		$html .= '<div class="movie-page-columns">';
		if ( $left !== "" ) {
			$html .= '<div class="movie-page-main">' . $left . "</div>";
		}
		if ( $right_inner !== "" ) {
			$html .= '<div class="movie-page-side">' . $right_inner . "</div>";
		}
		$html .= "</div>";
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
		$content = preg_replace( '#<div class="poster-hero"[\s\S]*?</div>#', '', $content, 1 );
	}
	$chrome  = function_exists( 'abh_movie_page_chrome' ) ? abh_movie_page_chrome() : '';
	$journal = function_exists( 'abh_movie_page_journal_markup' ) ? abh_movie_page_journal_markup() : '';
	$actions = function_exists( 'abh_movie_page_hero_actions' ) ? abh_movie_page_hero_actions() : '';
	$aside   = $journal . $actions;
	$hero    = '';
	if ( $poster !== '' || $chrome !== '' || $aside !== '' ) {
		$class = 'movie-page-hero' . ( $aside !== '' ? ' has-aside' : '' ) . ( $journal !== '' ? ' has-journal' : '' );
		$col   = function_exists( 'abh_movie_page_hero_poster_column' ) ? abh_movie_page_hero_poster_column( $poster ) : $poster;
		$hero  = '<div class="' . esc_attr( $class ) . '">' . $col . '<div class="movie-page-hero-bar">' . $chrome . '</div>';
		if ( $aside !== '' ) {
			$hero .= '<div class="movie-page-hero-aside">' . $aside . '</div>';
		}
		$hero .= '</div>';
	}
	$loop = function_exists( 'abh_movie_loop_title_markup' ) ? abh_movie_loop_title_markup() : '';
	$body = strpos( $content, "movie-page-layout" ) !== false ? $content : abh_movie_page_body();
	if ( $poster !== '' && strpos( $body, 'abh-collage-pin' ) === false && function_exists( 'abh_profile_collage_stills_pin_button' ) ) {
		$pin = abh_profile_collage_stills_pin_button();
		if ( $pin !== '' ) {
			$poster = preg_replace( '#</div>\s*$#', $pin . '</div>', $poster, 1 );
			$class  = 'movie-page-hero' . ( $aside !== '' ? ' has-aside' : '' ) . ( $journal !== '' ? ' has-journal' : '' );
			$col    = function_exists( 'abh_movie_page_hero_poster_column' ) ? abh_movie_page_hero_poster_column( $poster ) : $poster;
			$hero   = '<div class="' . esc_attr( $class ) . '">' . $col . '<div class="movie-page-hero-bar">' . $chrome . '</div>';
			if ( $aside !== '' ) {
				$hero .= '<div class="movie-page-hero-aside">' . $aside . '</div>';
			}
			$hero .= '</div>';
		}
	}
	return $loop . $hero . $body;
}, 18 );

add_action(
	"wp_enqueue_scripts",
	function () {
		wp_dequeue_script( "table-sorter" );
		wp_dequeue_script( "table-sorter-metadata" );
		wp_dequeue_script( "table-sorter-custom-js" );
		wp_dequeue_style( "table-sorter-custom-css" );
		$css = ( is_singular( 'movie' ) && function_exists( 'abh_library_loop_head_css' ) )
			? abh_library_loop_head_css()
			: '';
		$css .= '
.abh-tmdb-credit{display:flex;align-items:flex-start;gap:.65rem;margin:1.25rem 0 0;padding:0;font-size:12px;line-height:1.45;color:#6b7c86;font-weight:400;}
.abh-tmdb-credit-logo{flex:0 0 auto;display:block;line-height:0;opacity:.85;}
.abh-tmdb-credit-logo img{display:block;width:72px;height:auto;}
.abh-tmdb-credit-text{min-width:0;}
.abh-tmdb-credit--compact{margin:.35rem .75rem .5rem;align-items:center;}
.abh-tmdb-credit--compact .abh-tmdb-credit-logo img{width:52px;}
.abh-tmdb-footer{max-width:1100px;margin:0 auto;padding:.4rem 1rem .55rem;}
.abh-tmdb-footer .abh-tmdb-credit{margin:0;}
.movie-page-tmdb .abh-tmdb-credit,.movie-page-fb .abh-tmdb-credit{margin-top:1.1rem;}
body.single-movie .poster-hero::before,.poster-hero::before{display:none!important}
body.single-movie .poster-hero img.poster-hero-blur,.poster-hero img.poster-hero-blur{position:absolute!important;inset:0;z-index:0!important;width:100%!important;height:100%!important;max-width:none!important;max-height:none!important;object-fit:cover!important;transform:scale(1.2);filter:blur(28px) brightness(0.55);pointer-events:none;box-shadow:none!important;cursor:default}
.movie-page-picks{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:.4rem 1.15rem;margin:0 0 .7rem;padding:0;text-align:center;}
.movie-page-picks .abh-loop-nav-path,.movie-page-picks .abh-loop-nav-notes{display:inline-flex;flex-wrap:wrap;align-items:center;}
.movie-page-picks .abh-loop-nav-path{gap:.45rem 1.05rem;}
.movie-page-picks .abh-loop-nav-notes{gap:.45rem 1.05rem;padding-left:1.05rem;border-left:1px solid rgba(238,244,248,.22);}
.movie-page-picks a{display:inline-flex;align-items:center;gap:.42rem;font-size:.82rem;font-weight:600;color:#eef4f8;text-decoration:none;}
.movie-page-picks a .abh-library-action-svg,.movie-page-picks a .library-view-icon{width:22px;height:22px;flex:0 0 22px;color:#eef4f8}
.movie-page-picks a .library-view-icon-mask{background:#eef4f8;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain}
.movie-page-picks a:hover,.movie-page-picks a:focus,.movie-page-picks a.is-current{color:#eef4f8;outline:none;}
.movie-page-picks a:hover .abh-library-action-svg,.movie-page-picks a:focus .abh-library-action-svg,.movie-page-picks a.is-current .abh-library-action-svg{color:#F4C15A}
.movie-page-picks a:hover .library-view-icon-mask,.movie-page-picks a:focus .library-view-icon-mask,.movie-page-picks a.is-current .library-view-icon-mask{background:#F4C15A}
.movie-page-hero{display:grid!important;grid-template-columns:240px minmax(0,1fr);align-items:start;overflow:visible;border-radius:12px;background:#1b2a34}
.movie-page-watch{margin:0 0 28px;width:100%}
.movie-page-columns{padding-top:20px}
.movie-page-watch .movie-page-avail{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,.9fr);column-gap:28px;row-gap:8px;align-items:start}
.movie-page-watch .movie-page-avail > .abh-justwatch-title{grid-column:1/-1}
.movie-page-watch .movie-page-avail-stream{min-width:0}
.movie-page-watch .movie-page-avail .abh-discs{margin:0!important;padding:0 0 0 24px!important;background:transparent!important;border:0!important;border-left:1px solid rgba(201,140,40,.22)!important;border-radius:0!important}
@media (max-width:720px){.movie-page-watch .movie-page-avail{grid-template-columns:1fr}.movie-page-watch .movie-page-avail .abh-discs{padding:16px 0 0!important;border-left:0!important;border-top:1px solid rgba(201,140,40,.22)!important}}
.movie-page-hero.has-aside,.movie-page-hero.has-journal{grid-template-columns:240px minmax(0,1fr) minmax(240px,360px)!important;align-items:start}
.movie-page-hero-aside{display:flex;flex-direction:column;min-width:0;min-height:0;align-self:stretch;overflow:visible;background:#1b2a34;border-left:1px solid rgba(201,140,40,.28);color:#eef4f8}
.movie-page-hero-aside:has(.movie-page-hero-journal.is-nextup-arrive){position:relative;z-index:3;border-left-color:transparent}
.movie-page-hero-aside:has(.movie-page-hero-journal.is-nextup-arrive)::after{content:"";position:absolute;inset:0;z-index:4;pointer-events:none;border-radius:0 12px 12px 0;box-shadow:inset 0 0 0 1px rgba(244,193,90,.92),inset 0 0 18px rgba(244,193,90,.35),0 0 14px rgba(244,193,90,.28);animation:abh-journal-arrive-glow 1.7s ease-in-out infinite alternate}
@keyframes abh-journal-arrive-glow{from{box-shadow:inset 0 0 0 1px rgba(244,193,90,.7),inset 0 0 12px rgba(244,193,90,.22),0 0 8px rgba(244,193,90,.16)}to{box-shadow:inset 0 0 0 1px #F4C15A,inset 0 0 24px rgba(244,193,90,.48),0 0 18px rgba(244,193,90,.32)}}
@media (prefers-reduced-motion:reduce){.movie-page-hero-aside:has(.movie-page-hero-journal.is-nextup-arrive)::after{animation:none}}
.movie-page-hero-bar{display:flex;flex-direction:column;justify-content:flex-start;gap:0;min-width:0;padding:12px 24px 16px}
.movie-page-hero .movie-page-hero-meta{display:flex;flex-direction:column;align-items:flex-start;gap:.15rem;margin:8px 0 0;max-width:none;color:#7a8f9e;font-size:14px;line-height:1.5}
.movie-page-hero .movie-page-hero-meta-row{margin:0}
.movie-page-hero .movie-page-hero-director{color:#e2e8f0}
.movie-page-hero .movie-page-hero-runtime,.movie-page-hero .movie-page-hero-genres,.movie-page-hero .movie-page-hero-meta-sep{color:#7a8f9e}
.movie-page-hero-mine{margin:12px 0 0;max-width:100%}
.movie-page-hero-mine.is-on,.movie-page-hero-mine.is-off.has-shop{display:flex;flex-direction:column;align-items:flex-start;gap:8px}
.movie-page-hero-mine-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;max-width:100%}
.movie-page-hero .movie-page-hero-mine-label,.movie-page-hero .movie-page-hero-mine-note{margin:0;color:#9aa8b3;font-size:.82rem;font-weight:600;line-height:1.35}
.movie-page-hero .movie-page-hero-mine-note a{color:#F4C15A;font-weight:700;text-decoration:underline;text-underline-offset:2px}
.movie-page-hero .movie-page-hero-mine-note a:hover,.movie-page-hero .movie-page-hero-mine-note a:focus{color:#FFE08A;outline:none}
.movie-page-hero-foot{display:flex;flex-wrap:wrap;align-items:center;gap:10px 14px;margin:12px 0 0;min-width:0}
.movie-page-hero-foot .abh-movie-share{margin:0}
.movie-page-hero-foot .abh-avail-icons{margin:0}
.movie-page-hero-mine .abh-shelf-mine{position:static;left:auto;right:auto;bottom:auto;z-index:1;display:flex;flex-wrap:wrap;justify-content:flex-start;align-items:center;gap:6px;width:auto;max-width:100%;margin:0;padding:0;background:none;box-shadow:none;transform:none;pointer-events:auto}
.movie-page-hero-mine .abh-shelf-mine-chip{display:inline-flex;align-items:center;gap:5px;height:22px;max-width:100%;padding:0 8px 0 5px;border-radius:6px;border:1px solid rgba(238,244,248,.16);background:rgba(238,244,248,.08);box-shadow:none;color:#eef4f8;text-decoration:none}
.movie-page-hero-mine a.abh-shelf-mine-chip:hover,.movie-page-hero-mine a.abh-shelf-mine-chip:focus{border-color:rgba(244,193,90,.55);color:#F4C15A;outline:none}
.movie-page-hero-mine a.abh-shelf-mine-chip:hover .abh-shelf-mine-name,.movie-page-hero-mine a.abh-shelf-mine-chip:focus .abh-shelf-mine-name{color:#F4C15A!important}
.movie-page-hero-mine .abh-shelf-mine-logo{display:block;width:14px!important;height:14px!important;max-width:14px!important;max-height:14px!important;border-radius:3px;object-fit:contain;flex:0 0 14px}
.movie-page-hero-mine .abh-shelf-mine-name,html[data-abh-theme="dark"] .entry-content .movie-page-hero-mine .abh-shelf-mine-name{display:inline;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#eef4f8!important;font-size:10px;font-weight:700;letter-spacing:.03em;line-height:1;text-transform:uppercase}
.movie-page-hero-toolbar{margin:12px 0 0}
.movie-page-consensus{margin:12px 0 0;max-width:38rem;color:#c8d6de;font-size:.86rem;line-height:1.45;font-style:italic}
.movie-page-consensus-src{margin-left:.25rem;color:#8aa0ae;font-size:.72rem;font-style:normal;text-decoration:none}
.movie-page-consensus-src:hover,.movie-page-consensus-src:focus{color:#F4C15A;outline:none}
.movie-page-hero .abh-movie-share{margin:0;min-width:0}
.movie-page-hero .abh-movie-share[open]{margin-bottom:.15rem}
.movie-page-hero-bar:has(.abh-movie-share[open]){padding-bottom:20px}
.movie-page-hero .abh-movie-share-toggle{background:rgba(11,22,32,.35);border-color:rgba(244,193,90,.4);color:#F4C15A;box-shadow:none}
.movie-page-hero .abh-movie-share-toggle:hover,.movie-page-hero .abh-movie-share-toggle:focus-visible,.movie-page-hero .abh-movie-share[open] .abh-movie-share-toggle{background:rgba(244,193,90,.16);border-color:#F4C15A;color:#F4C15A}
.movie-page-hero .abh-movie-share-list{flex-wrap:nowrap;justify-content:flex-start;gap:8px}
.movie-page-hero .abh-movie-share-list li:has(>[hidden]){display:none}
.movie-page-hero .abh-movie-share-btn{width:36px;height:36px;flex:0 0 36px;background:#243744;border-color:rgba(244,193,90,.45);color:#f4c15a;box-shadow:none}
.movie-page-hero .abh-movie-share-btn svg{width:16px;height:16px}
.movie-page-hero .abh-movie-share-note{color:#eef4f8}
.movie-page-hero-journal{display:flex;flex-direction:column;min-width:0;min-height:0;padding:12px 14px 8px;background:transparent;border:0;color:#eef4f8;flex:1 1 auto;overflow:visible}
.movie-page-hero-journal-view{flex:1 1 auto;min-width:0;min-height:0;overflow:visible}
.movie-page-hero-actions{display:flex;flex-direction:column;align-items:flex-start;gap:10px;margin-top:auto;padding:8px 14px 14px}
.movie-page-hero-quick{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.movie-page-hero-journal-head{display:flex;align-items:center;justify-content:flex-start;gap:8px;margin:0 0 8px;--abh-movie-btn:28px;overflow:visible}
.movie-page-hero-journal-start{display:flex;align-items:center;justify-content:flex-end;gap:8px;margin:0 0 0 auto;flex:0 0 auto;flex-wrap:wrap}
.movie-page-hero-journal-add-watch,.movie-page-hero-journal-add-note{appearance:none;-webkit-appearance:none;height:28px;margin:0;padding:0 12px;border:1px solid rgba(238,244,248,.18);border-radius:999px;background:transparent;color:#9aa8b3;font:inherit;font-size:.72rem;font-weight:700;letter-spacing:.02em;line-height:26px;cursor:pointer;white-space:nowrap}
.movie-page-hero-journal-add-watch:hover,.movie-page-hero-journal-add-watch:focus-visible,.movie-page-hero-journal-add-note:hover,.movie-page-hero-journal-add-note:focus-visible,.movie-page-hero-journal-add-watch.is-open,.movie-page-hero-journal-add-note.is-open{border-color:#F4C15A;color:#F4C15A;outline:none}
.movie-page-hero-journal-add{display:none!important}
.movie-page-hero-journal-label{display:flex;align-items:center;gap:6px;min-width:0;flex:1 1 auto;overflow:visible}
h2.movie-page-hero-journal-title,.movie-page-hero-journal-title{margin:0!important;width:auto!important;float:none!important;flex:0 0 auto;min-width:0;font-size:.82rem!important;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#9aa8b3!important;white-space:nowrap;line-height:1.2}
html[data-abh-theme="dark"] h2.movie-page-hero-journal-title{color:#9aa8b3!important}
.movie-page-hero-journal-lock{position:relative;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:22px;height:22px;margin:0;padding:0;color:#9aa8b3;line-height:0;cursor:default;overflow:visible;z-index:12}
.movie-page-hero-journal-lock svg{display:block;width:12px;height:12px}
.movie-page-hero-journal-lock .abh-icon-tip{position:absolute;left:50%;top:calc(100% + 8px);z-index:70;padding:.3rem .58rem;border-radius:6px;background:var(--abh-card-2,#22333e);border:1px solid rgba(244,193,90,.35);color:var(--abh-text,#eef4f8);font-family:inherit;font-size:.68rem;font-weight:700;letter-spacing:.04em;text-transform:none;line-height:1.2;white-space:nowrap;box-shadow:0 8px 20px rgba(0,0,0,.5);pointer-events:none;opacity:0;visibility:hidden;transform:translate(-50%,0);transition:none}
.movie-page-hero-journal-lock .abh-icon-tip::before{content:"";position:absolute;left:50%;bottom:100%;width:9px;height:9px;margin-bottom:-5px;transform:translateX(-50%) rotate(45deg);background:var(--abh-card-2,#22333e);border-left:1px solid rgba(244,193,90,.35);border-top:1px solid rgba(244,193,90,.35)}
.movie-page-hero-journal-lock:hover .abh-icon-tip,.movie-page-hero-journal-lock:focus-visible .abh-icon-tip{opacity:1!important;visibility:visible!important}
.movie-page-hero-journal-lede{margin:0;font-size:.75rem;line-height:1.3;color:#9aa8b3}
.movie-page-hero-journal-cancel{appearance:none;-webkit-appearance:none;flex:0 0 auto;margin:0;padding:4px 0;border:0;background:none;color:#F4C15A;font:inherit;font-size:.78rem;font-weight:700;cursor:pointer;text-decoration:underline;text-underline-offset:2px}
.movie-page-hero-journal-cancel[hidden]{display:none!important}
.movie-page-hero-journal-cancel:hover{color:#fff}
.movie-page-hero-journal-empty{display:block;width:100%;box-sizing:border-box;min-height:76px;margin:6px 0 8px;padding:10px 12px;border:1px solid rgba(201,140,40,.35);border-radius:12px;background:#162129;color:#eef4f8;font:inherit;font-size:16px;font-weight:500;line-height:1.45;resize:none;cursor:text;outline:none}
.movie-page-hero-journal-empty::placeholder{color:#8aa0ac;opacity:1}
.movie-page-hero-journal.is-inplace .movie-page-hero-journal-empty{display:none}
.movie-page-hero-journal-meta{display:flex;flex-direction:column;align-items:flex-start;gap:8px;margin:0 0 8px}
.movie-page-hero-poster{display:flex;flex-direction:column;align-items:center;width:240px;max-width:240px;min-width:240px;align-self:start;justify-self:start;overflow:visible;background:transparent;padding:0 0 8px;--abh-movie-btn:48px;--abh-movie-btn-pull:0px}
.movie-page-hero-poster-frame{position:relative;width:240px;max-width:100%;overflow:visible}
.abh-movie-frame-bump{display:block;position:absolute;left:50%;top:100%;width:var(--abh-movie-bump-w,162px);height:calc(var(--abh-movie-btn,48px) + 10px);margin:0;transform:translate(-50%,-1px);overflow:visible;pointer-events:none;z-index:7}
.abh-movie-frame-bump-gap{fill:var(--abh-card,#1b2a34)}
.movie-page-hero-journal-place{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;margin:-6px auto 0;padding:6px 14px 10px;width:max-content;max-width:100%;box-sizing:border-box;position:relative;left:auto;bottom:auto;z-index:8;overflow:visible;border:0;border-radius:0;background:transparent;-webkit-backdrop-filter:none;backdrop-filter:none;box-shadow:none;transform:none}
.movie-page-hero-journal-place-icons{display:flex;flex-wrap:nowrap;align-items:center;justify-content:center;gap:2px}
.movie-page-hero-journal-remove{appearance:none;-webkit-appearance:none;display:inline;margin:0;padding:0;border:0;background:none;color:#9aa8b3;font:inherit;font-size:.72rem;font-weight:600;line-height:1.3;text-decoration:underline;text-underline-offset:2px;cursor:pointer}
.movie-page-hero-journal-remove:hover,.movie-page-hero-journal-remove:focus-visible{color:#F4C15A;outline:none}
.movie-page-hero-journal-remove[hidden]{display:none!important}
.movie-page-hero-journal-place .movie-page-hero-journal-shelf{margin:10px 0 0;padding:0 4px;font-size:.78rem;line-height:1.25;text-align:center;max-width:100%}
.movie-page-hero-journal-shelf[hidden]{display:none!important}
.movie-page-hero-journal-shelf-link{color:#F4C15A;font-weight:700;text-decoration:none}
.movie-page-hero-journal-shelf-link:hover,.movie-page-hero-journal-shelf-link:focus-visible{color:#fff;text-decoration:underline;text-underline-offset:2px;outline:none}
.movie-page-hero-journal-place .abh-icon-btn{appearance:none!important;-webkit-appearance:none!important;width:var(--abh-movie-btn,48px)!important;height:var(--abh-movie-btn,48px)!important;min-width:0;flex:0 0 auto;margin:0;padding:0;border:0!important;border-radius:0!important;background:transparent!important;color:#eef4f8!important;box-shadow:none!important;transform:none}
.movie-page-hero-journal-place .abh-icon-btn+.abh-icon-btn{margin-left:calc(0px - var(--abh-movie-btn-pull,6px))}
.movie-page-hero-journal-place .abh-icon-btn .abh-library-action-svg{width:calc(var(--abh-movie-btn,48px) * .73)!important;height:calc(var(--abh-movie-btn,48px) * .73)!important;flex:0 0 calc(var(--abh-movie-btn,48px) * .73)!important;pointer-events:none;filter:none}
.movie-page-hero-journal-place .abh-icon-btn:hover,.movie-page-hero-journal-place .abh-icon-btn:active{background:transparent!important;color:#F4C15A!important;transform:scale(1.08);outline:none}
.movie-page-hero-journal-place .abh-icon-btn.is-hover-quiet,.movie-page-hero-journal-place .abh-icon-btn.is-hover-quiet:hover,.movie-page-hero-journal-place .abh-icon-btn.is-hover-quiet:focus-visible,.movie-page-hero-journal-place .abh-icon-btn.is-hover-quiet:active,.movie-page-hero-journal-place .abh-icon-btn.is-hover-quiet:disabled{color:#eef4f8!important;-webkit-text-fill-color:#eef4f8;transform:none!important;opacity:1!important;cursor:pointer;pointer-events:auto}
.movie-page-hero-journal-place .abh-icon-btn.is-hover-quiet .abh-icon-fill{fill:none!important}
.movie-page-hero-journal-place .abh-icon-btn:focus{background:transparent!important;outline:none!important;transform:none}
.movie-page-hero-journal-place .abh-icon-btn:focus-visible{background:transparent!important;outline:none!important;transform:none}
.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active.is-hover-quiet,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active.is-hover-quiet:hover,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active.is-hover-quiet:focus,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active.is-hover-quiet:focus-visible{color:#eef4f8!important;-webkit-text-fill-color:#eef4f8}
.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active:disabled,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active[disabled]{background:transparent!important;color:#F4C15A!important;-webkit-text-fill-color:#F4C15A;opacity:1!important;cursor:pointer;pointer-events:auto;transform:none!important}
.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active:hover,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active:focus-visible,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active:active,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-active:disabled:hover{background:transparent!important;color:#FFE08A!important;-webkit-text-fill-color:#FFE08A;transform:none!important}
.movie-page-hero-journal-place .abh-icon-btn:disabled:not(.abh-icon-btn-active){cursor:wait;opacity:.55;pointer-events:none;transform:none!important}
.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-locked,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-locked:hover,.movie-page-hero-journal-place .abh-icon-btn.abh-icon-btn-locked:focus-visible{color:#9aa8b3!important;opacity:.35;transform:none!important;cursor:default;pointer-events:none}
.movie-page-hero-journal-place .abh-icon-btn-active .abh-icon-fill{fill:currentColor!important}
.movie-page-hero-journal-place .abh-icon-tip{top:auto;bottom:calc(100% + 8px);left:50%;transform:translate(-50%,4px);z-index:70}
.movie-page-hero-journal-place .abh-icon-tip::before{top:100%;bottom:auto;left:50%;margin:-5px 0 0;transform:translateX(-50%) rotate(45deg);border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35)}
.movie-page-hero-journal-place .abh-icon-btn:hover .abh-icon-tip,.movie-page-hero-journal-place .abh-icon-btn:focus-visible .abh-icon-tip{transform:translate(-50%,0)}
/* First/last tips are long ("Remove from library" / "Saw it, loved it!") — keep them inside the poster column. */
.movie-page-hero-journal-place .abh-icon-btn:first-child .abh-icon-tip{left:0;transform:translate(0,4px)}
.movie-page-hero-journal-place .abh-icon-btn:first-child .abh-icon-tip::before{left:calc(var(--abh-movie-btn,48px) / 2);transform:translateX(-50%) rotate(45deg)}
.movie-page-hero-journal-place .abh-icon-btn:first-child:hover .abh-icon-tip,.movie-page-hero-journal-place .abh-icon-btn:first-child:focus-visible .abh-icon-tip{transform:translate(0,0)}
.movie-page-hero-journal-place .abh-icon-btn:last-child .abh-icon-tip{left:auto;right:0;transform:translate(0,4px)}
.movie-page-hero-journal-place .abh-icon-btn:last-child .abh-icon-tip::before{left:auto;right:calc(var(--abh-movie-btn,48px) / 2);transform:translateX(50%) rotate(45deg)}
.movie-page-hero-journal-place .abh-icon-btn:last-child:hover .abh-icon-tip,.movie-page-hero-journal-place .abh-icon-btn:last-child:focus-visible .abh-icon-tip{transform:translate(0,0)}
.movie-page-hero .journal-status.movie-page-hero-journal-status{appearance:none!important;-webkit-appearance:none!important;display:inline-flex!important;align-items:center;width:auto!important;min-height:0!important;margin:0!important;padding:.4rem .9rem!important;border:1px solid rgba(238,244,248,.28)!important;border-radius:999px!important;background:rgba(238,244,248,.12)!important;box-shadow:none!important;transform:none!important;filter:none!important;color:#c3d2dc!important;font:inherit!important;font-size:.72rem!important;font-weight:700!important;letter-spacing:.06em!important;text-transform:uppercase!important;text-decoration:none!important;text-align:center!important;line-height:1.2!important;cursor:pointer;opacity:1!important}
.movie-page-hero .journal-status.movie-page-hero-journal-status:hover,.movie-page-hero .journal-status.movie-page-hero-journal-status:focus{border-color:#C98C28!important;color:#F4C15A!important;outline:none}
.movie-page-hero .journal-status-watched.movie-page-hero-journal-status{border-color:#2A4657!important;background:#2A4657!important;color:#fff!important}
.movie-page-hero .journal-status-watched.movie-page-hero-journal-status:hover,.movie-page-hero .journal-status-watched.movie-page-hero-journal-status:focus{border-color:#C98C28!important;background:#1f3442!important;color:#fff!important}
.movie-page-hero button.movie-page-hero-journal-stars{appearance:none!important;-webkit-appearance:none!important;display:inline-flex!important;align-items:center;width:auto!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:none!important;box-shadow:none!important;transform:none!important;filter:none!important;color:#eef4f8!important;font:inherit!important;letter-spacing:normal!important;text-transform:none!important;text-decoration:none!important;line-height:0!important;cursor:pointer;opacity:1!important}
.movie-page-hero-journal .journal-viewings{margin:0;width:100%;max-width:100%;min-width:0;font-size:.88rem}
.movie-page-hero-journal .journal-viewings-list{position:relative;display:flex;flex-direction:column;gap:0;margin:0;padding:0 0 0 16px;list-style:none;min-width:0;max-width:100%}
.movie-page-hero-journal .journal-viewings-list::before{content:"";position:absolute;left:0;top:8px;bottom:8px;width:1px;background:#2a3a4a;border-radius:0}
.movie-page-hero-journal .journal-viewings-list:has(> .journal-viewing.is-inplace:only-child)::before{display:none}
.movie-page-hero-journal .journal-viewings-list:has(> .journal-viewing.is-inplace:only-child){padding-left:0}
.movie-page-hero-journal .journal-viewing-note{margin:.2rem 0 0;padding:0;border:0;background:transparent;color:#99aabb;font-size:13px;line-height:1.5;font-weight:500;overflow-wrap:anywhere;word-break:break-word}
.movie-page-hero-journal .journal-viewing-note a{color:#6aafdd;text-decoration:none}
.movie-page-hero-journal .journal-viewing-note a:hover{text-decoration:underline}
.movie-page-hero-journal .journal-viewing{position:relative;margin:0;padding:10px 3.4rem 12px 10px;border:0;border-radius:0;background:transparent;color:#eef4f8;min-width:0;max-width:100%}
.movie-page-hero-journal .journal-viewing:not(.is-inplace)::before{content:"";position:absolute;left:-20px;top:6px;z-index:1;width:8px;height:8px;border-radius:50%;background:#F4C15A;box-shadow:0 0 0 3px var(--abh-card,#1b2a34);border:0}
.movie-page-hero-journal .journal-viewing:not(.is-inplace){padding-right:3.4rem}
.movie-page-hero-journal .journal-viewing--edit:hover,.movie-page-hero-journal .journal-viewing--edit:focus-within{border-color:rgba(201,140,40,.55)}
.movie-page-hero-journal .journal-viewing--edit:hover .journal-viewing-meta,.movie-page-hero-journal .journal-viewing--edit:hover .journal-viewing-date,.movie-page-hero-journal .journal-viewing--edit:focus-within .journal-viewing-meta{color:#F4C15A!important}
.movie-page-hero-journal .journal-viewing.is-scheduled .journal-viewing-meta,.movie-page-hero-journal .journal-viewing-meta.is-scheduled,.movie-page-hero-journal .journal-viewing.is-scheduled .journal-viewing-date{color:#F4C15A!important}
.movie-page-hero-journal button.journal-viewing-edit{appearance:none!important;-webkit-appearance:none!important;display:block!important;width:100%!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;transform:none!important;filter:none!important;color:inherit!important;font:inherit!important;font-weight:inherit!important;letter-spacing:normal!important;text-transform:none!important;text-decoration:none!important;text-align:left!important;line-height:inherit!important;cursor:pointer;opacity:1!important}
.movie-page-hero-journal button.journal-viewing-edit:hover,.movie-page-hero-journal button.journal-viewing-edit:focus{outline:none;color:#F4C15A!important;background:transparent!important}
.movie-page-hero-journal a.journal-viewing-date{cursor:pointer}
.movie-page-hero-journal .journal-viewing--note{padding:.65rem 3.4rem .8rem 10px;cursor:default}
.movie-page-hero-journal .journal-viewing--note:not(.is-inplace)::before{width:8px;height:8px;left:-20px;top:6px;background:#556677;box-shadow:0 0 0 3px var(--abh-card,#1b2a34);border:0}
.movie-page-hero-journal .journal-viewing.is-scheduled:not(.is-inplace)::before{background:#F4C15A;border:2px solid var(--abh-card,#1b2a34);box-shadow:0 0 0 1px #F4C15A}
.movie-page-hero-journal .journal-scheduled-tag{display:inline-block;margin-left:6px;padding:2px 6px;border-radius:4px;background:#3a6a9922;color:#6aafdd;font-size:10px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;vertical-align:middle}
.movie-page-hero-journal .journal-viewing-format{font-size:12px;font-weight:500;color:#556677}
.movie-page-hero-journal .journal-viewing--note .journal-viewing-note{margin:0;padding:0;border:0;background:transparent;color:#99aabb;font-size:13px;line-height:1.5;font-weight:500;overflow-wrap:anywhere;word-break:break-word}
.movie-page-hero-journal .journal-viewing--note.is-clamped:not(.is-note-open) .journal-viewing-note{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:5;line-clamp:5;overflow:hidden}
.movie-page-hero-journal button.journal-viewing-note-more{appearance:none!important;-webkit-appearance:none!important;display:none!important;margin:4px 0 0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;color:#F4C15A!important;font:inherit!important;font-size:12px!important;font-weight:700!important;letter-spacing:.02em!important;text-transform:none!important;text-decoration:underline!important;text-underline-offset:2px!important;line-height:1.3!important;cursor:pointer}
.movie-page-hero-journal .journal-viewing--note.is-clamped button.journal-viewing-note-more{display:inline!important}
.movie-page-hero-journal button.journal-viewing-note-more:hover,.movie-page-hero-journal button.journal-viewing-note-more:focus,.movie-page-hero-journal button.journal-viewing-note-more:focus-visible{color:#FFE08A!important;outline:none;background:transparent!important}
.movie-page-hero-journal .journal-viewing-meta{font-size:13px;font-weight:500;color:#F4C15A}
.movie-page-hero-journal .journal-viewing--note.is-sortable{position:relative;cursor:pointer;touch-action:auto;-webkit-user-select:none;user-select:none;padding-left:8px}
.movie-page-hero-journal .journal-viewing--note.is-sortable .abh-library-note-handle{position:absolute;left:-18px;top:0;bottom:0;z-index:2;width:16px;min-width:16px;min-height:44px;margin:0;padding:0;opacity:0}
.movie-page-hero-journal .journal-viewing--note.is-sortable .abh-library-note-handle svg{margin:auto}
.movie-page-hero-journal .journal-viewing--note.is-sortable:hover .abh-library-note-handle,.movie-page-hero-journal .journal-viewing--note.is-sortable:focus-within .abh-library-note-handle,.movie-page-hero-journal .journal-viewing--note.is-dragging .abh-library-note-handle{opacity:1}
@media (hover:none){.movie-page-hero-journal .journal-viewing--note.is-sortable{padding-left:2.6rem}.movie-page-hero-journal .journal-viewing--note.is-sortable .abh-library-note-handle{left:0;opacity:.85;width:44px;min-width:44px}}
.movie-page-hero-journal .journal-viewing--note.is-sortable:hover,.movie-page-hero-journal .journal-viewing--note.is-sortable:focus-visible{outline:none;border-color:rgba(201,140,40,.55)}
.movie-page-hero-journal .journal-viewing--note.is-dragging{cursor:grabbing;z-index:2}
.movie-page-hero-journal .journal-viewing--note.is-sortable a,.movie-page-hero-journal .journal-viewing--note.is-sortable button{cursor:pointer}
.movie-page-hero-journal .movie-notes-text{gap:6px}
.movie-page-hero-journal .movie-notes-text p{padding:.65rem .85rem;font-size:.95rem;line-height:1.5;background:rgba(15,23,30,.55);border-color:rgba(201,140,40,.28);color:#eef4f8}
.movie-page-hero-journal .movie-notes-text p:has(> .abh-note-embed:only-child){padding:0!important;border:0!important;background:transparent!important}
.movie-page-hero-journal .abh-note-embed{display:block;margin:0}
.movie-page-hero-journal .abh-note-embed.is-loaded{display:flex;flex-direction:column;gap:8px;position:relative;overflow:visible}
.movie-page-hero-journal button.abh-note-embed-play{appearance:none!important;-webkit-appearance:none!important;display:flex!important;align-items:center!important;gap:.6rem!important;width:100%!important;min-height:0!important;box-sizing:border-box!important;margin:0!important;padding:.8rem 1rem!important;border:1px solid rgba(201,140,40,.35)!important;border-radius:12px!important;background:rgba(15,23,30,.55)!important;box-shadow:none!important;transform:none!important;color:#eef4f8!important;font:inherit!important;font-weight:700!important;letter-spacing:normal!important;text-transform:none!important;text-decoration:none!important;text-align:left!important;line-height:1.3!important;cursor:pointer;opacity:1!important}
.movie-page-hero-journal button.abh-note-embed-play:hover,.movie-page-hero-journal button.abh-note-embed-play:focus{border-color:#C98C28!important;background:rgba(201,140,40,.16)!important;color:#F4C15A!important}
.movie-page-hero-journal .abh-note-embed-text{display:flex;flex-direction:column;gap:2px;min-width:0}
.movie-page-hero-journal .abh-note-embed-name{display:block;font-size:.95rem;font-weight:700;color:#eef4f8;overflow-wrap:anywhere}
.movie-page-hero-journal button.abh-note-embed-play:hover .abh-note-embed-name,.movie-page-hero-journal button.abh-note-embed-play:focus .abh-note-embed-name{color:#F4C15A}
.movie-page-hero-journal .abh-note-embed-hint{display:block;font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#9aa8b3}
.movie-page-hero-journal .abh-note-embed-icon{position:relative;flex:0 0 auto;width:26px;height:26px;border-radius:999px;background:#C98C28}
.movie-page-hero-journal .abh-note-embed-icon::after{content:"";position:absolute;left:50%;top:50%;transform:translate(-40%,-50%);border-style:solid;border-width:6px 0 6px 10px;border-color:transparent transparent transparent #fff}
.movie-page-hero-journal .abh-note-embed.is-loaded .abh-note-embed-play{display:none!important}
.movie-page-hero-journal .abh-note-embed-stage{display:block;position:relative;padding-top:56.25%;background:#0b1c26;border-radius:12px;overflow:hidden}
.movie-page-hero-journal .abh-note-embed-frame{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
.movie-page-hero-journal button.abh-note-embed-close{appearance:none!important;-webkit-appearance:none!important;align-self:flex-start;width:auto!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;color:#9aa8b3!important;font:inherit!important;font-size:.82rem!important;font-weight:700!important;letter-spacing:.04em;text-transform:uppercase!important;text-decoration:none!important;cursor:pointer}
.movie-page-hero-journal button.abh-note-embed-close:hover,.movie-page-hero-journal button.abh-note-embed-close:focus{color:#F4C15A!important;background:transparent!important}
.movie-page-hero-journal .abh-note-embed-toggle{position:absolute;right:0;top:auto;bottom:calc(100% + 10px);z-index:5;display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;cursor:pointer;appearance:none;-webkit-appearance:none}
.movie-page-hero-journal .abh-note-embed-toggle svg{display:block;width:19px;height:19px}
.movie-page-hero-journal textarea,.movie-page-hero-journal .abh-library-note-input{font-size:16px;line-height:1.5}
.movie-page-hero-journal.is-editing .journal-viewings,.movie-page-hero-journal.is-editing .movie-notes{display:none}
.movie-page-hero-journal.is-editing-watch .abh-library-note-row,.movie-page-hero-journal.is-editing-watch .abh-library-notes{display:none!important}
.movie-page-hero-journal.is-editing-note .abh-library-viewing,.movie-page-hero-journal.is-editing-note .abh-library-watched-fields{display:none!important}
.movie-page-hero-journal.is-editing-one .abh-library-viewing:not(.is-editing-this){display:none!important}
.movie-page-hero-journal.is-editing-one .abh-library-viewing-add{display:none!important}
.movie-page-hero-journal.is-editing-one .abh-library-note-row:not(.is-editing-this){display:none!important}
.movie-page-hero-journal.is-editing-one .abh-library-note-add,.movie-page-hero-journal.is-editing-one .abh-library-note-handle{display:none!important}
.movie-page-hero-journal.is-editing-one .abh-library-note-row.is-editing-this{grid-template-columns:minmax(0,1fr) 28px!important}
.movie-page-hero-journal.is-editing-one .abh-library-note-row.is-editing-this .abh-library-note-input,.movie-page-hero-journal.is-editing-one .abh-library-note-row.is-editing-this .abh-library-note-post{grid-column:1}
.movie-page-hero-journal.is-editing-one .abh-library-note-row.is-editing-this .abh-library-note-remove{grid-column:2}
.movie-page-hero-journal:not(.is-editing) .abh-library-journal-scroll,.movie-page-hero-journal:not(.is-editing) .abh-library-journal > button[type="submit"],.movie-page-hero-journal:not(.is-editing) .abh-library-journal-clear,.movie-page-hero-journal:not(.is-editing) .abh-journal-error{display:none!important}
.movie-page-hero-journal .abh-journal-notice:not([hidden]){display:block!important;margin:8px 0 0}
.abh-library-inplace-slot{display:none!important}
.movie-page-hero-journal button.journal-viewing-pencil{appearance:none!important;-webkit-appearance:none!important;position:absolute;right:10px;top:10px;z-index:2;display:inline-flex!important;align-items:center;justify-content:center;width:auto!important;min-width:0!important;height:auto!important;min-height:0!important;margin:0!important;padding:4px 2px!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;transform:none!important;filter:none!important;color:#9aa8b3!important;font:inherit!important;font-size:12px!important;font-weight:700!important;letter-spacing:normal!important;text-transform:none!important;text-decoration:none!important;line-height:1.2!important;cursor:pointer;opacity:0;transition:opacity .12s ease,color .12s ease}
.movie-page-hero-journal button.journal-viewing-pencil .abh-library-action-svg{display:none}
.movie-page-hero-journal .journal-viewing:hover button.journal-viewing-pencil,.movie-page-hero-journal .journal-viewing:focus-within button.journal-viewing-pencil,.movie-page-hero-journal button.journal-viewing-pencil:focus-visible{opacity:1}
.movie-page-hero-journal button.journal-viewing-pencil:hover,.movie-page-hero-journal button.journal-viewing-pencil:focus,.movie-page-hero-journal button.journal-viewing-pencil:focus-visible{color:#F4C15A!important;outline:none;background:transparent!important}
.movie-page-hero-journal .journal-viewing.is-inplace .journal-viewing-pencil{display:none!important}
@media (hover:none){.movie-page-hero-journal button.journal-viewing-pencil{opacity:1;width:auto!important;min-width:44px!important;height:auto!important;min-height:44px!important;padding:10px 8px!important;right:8px;top:4px}}
.movie-page-hero-journal .journal-viewing.is-inplace{cursor:default;display:flex;flex-direction:column;gap:10px;margin-left:-16px;width:calc(100% + 16px);box-sizing:border-box;border:1px solid rgba(201,140,40,.5);border-radius:12px;background:rgba(15,23,30,.55);padding:12px;overflow:visible}
.movie-page-hero-journal .journal-viewings-list:has(> .journal-viewing.is-inplace:only-child) .journal-viewing.is-inplace{margin-left:0;width:100%}
.movie-page-hero-journal .journal-viewing.is-inplace.is-sortable{padding-left:.65rem;touch-action:auto;-webkit-user-select:auto;user-select:auto}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-row{order:1}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-inplace-chips{order:2;display:flex;flex-wrap:wrap;align-items:center;gap:8px;overflow:visible;position:relative;z-index:3}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing{order:3}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-journal-scheduled-hint{order:4;margin:0;font-size:12px;font-style:italic;color:#556677;line-height:1.35}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-journal-scheduled-hint[hidden]{display:none!important}
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-library-inplace-chips,
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-journal-scheduled-hint,
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-library-inplace-actions,
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-library-inplace-save,
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-library-inplace-cancel,
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-library-viewing,
.movie-page-hero-journal .journal-viewing:not(.is-inplace) .abh-library-note-row{display:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-inplace-actions{order:5}
.movie-page-hero-journal .journal-chip,.movie-page-hero-journal .abh-journal-chip{display:inline-flex;align-items:center;gap:2px;background:#2a3a4a;border:1px solid #2a3a4a;border-radius:16px;color:#8899aa}
.movie-page-hero-journal .abh-journal-chip.is-active{background:rgba(200,164,78,.22)!important;border-color:rgba(244,193,90,.45)!important;color:#F4C15A!important}
.movie-page-hero-journal button.abh-journal-chip-main{appearance:none!important;-webkit-appearance:none!important;display:inline-flex!important;align-items:center;gap:4px;margin:0;padding:4px 10px;border:0!important;background:transparent!important;box-shadow:none!important;color:inherit!important;-webkit-text-fill-color:currentColor;font:inherit!important;font-size:12px!important;font-weight:600!important;line-height:1.2;cursor:pointer}
.movie-page-hero-journal .abh-journal-chip.is-active button.abh-journal-chip-main,.movie-page-hero-journal .abh-journal-chip.is-active button.abh-journal-chip-dismiss{color:#F4C15A!important;-webkit-text-fill-color:#F4C15A}
.movie-page-hero-journal .abh-journal-chip-main svg{display:block;flex:0 0 auto}
.movie-page-hero-journal button.abh-journal-chip-dismiss{appearance:none!important;-webkit-appearance:none!important;display:inline-flex!important;align-items:center;justify-content:center;width:22px;height:22px;margin:0 4px 0 0;padding:0;border:0!important;border-radius:999px;background:transparent!important;box-shadow:none!important;color:inherit!important;-webkit-text-fill-color:currentColor;font-size:10px;line-height:1;opacity:.7;cursor:pointer}
.movie-page-hero-journal .abh-journal-chip-dismiss[hidden]{display:none!important}
.movie-page-hero-journal .abh-journal-chip-dismiss:hover,.movie-page-hero-journal .abh-journal-chip-dismiss:focus-visible{opacity:1;outline:none}
.movie-page-hero-journal .abh-journal-today-chip:hover,.movie-page-hero-journal .abh-journal-today-chip.is-active{background:rgba(200,164,78,.22)!important;border-color:rgba(244,193,90,.45)!important;color:#F4C15A!important}
.movie-page-hero-journal .abh-journal-today-chip:hover button.abh-journal-chip-main,.movie-page-hero-journal .abh-journal-today-chip.is-active button.abh-journal-chip-main{color:#F4C15A!important;-webkit-text-fill-color:#F4C15A}
.movie-page-hero-journal .abh-journal-format-chip{position:relative}
.movie-page-hero-journal .abh-journal-format-chip.is-open,.movie-page-hero-journal .abh-journal-format-chip:hover{background:rgba(200,164,78,.22)!important;border-color:rgba(244,193,90,.45)!important;color:#F4C15A!important}
.movie-page-hero-journal .abh-journal-format-chip.is-open button.abh-journal-chip-main,.movie-page-hero-journal .abh-journal-format-chip:hover button.abh-journal-chip-main{color:#F4C15A!important;-webkit-text-fill-color:#F4C15A}
.movie-page-hero-journal .abh-journal-format-menu{position:absolute;top:calc(100% + 6px);left:0;z-index:40;min-width:10.5rem;max-height:14rem;overflow:auto;padding:4px;border:1px solid #2a3a4a;border-radius:10px;background:#162129;box-shadow:0 8px 24px rgba(0,0,0,.35)}
.movie-page-hero-journal .abh-journal-format-menu[hidden]{display:none!important}
.movie-page-hero-journal button.abh-journal-format-opt{appearance:none!important;-webkit-appearance:none!important;display:block!important;width:100%;margin:0;padding:7px 10px;border:0!important;border-radius:8px;background:transparent!important;box-shadow:none!important;color:#eef4f8!important;-webkit-text-fill-color:#eef4f8;font:inherit!important;font-size:13px!important;font-weight:600!important;line-height:1.25;text-align:left;cursor:pointer}
.movie-page-hero-journal button.abh-journal-format-opt:hover,.movie-page-hero-journal button.abh-journal-format-opt:focus-visible,.movie-page-hero-journal button.abh-journal-format-opt.is-current{background:rgba(200,164,78,.22)!important;color:#F4C15A!important;-webkit-text-fill-color:#F4C15A;outline:none}
.movie-page-hero-journal .abh-library-journal-scroll.is-format-menu-open{overflow:visible}
.movie-page-hero-journal .journal-viewing.is-inplace:not(.is-date-open) .abh-library-viewing{display:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-format-input{position:absolute!important;left:0;width:1px!important;height:1px!important;margin:0!important;padding:0!important;opacity:0!important;pointer-events:none}
/* Chip Today is the stamp; hide the duplicate row button. Clear sits beside the selects. */
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing{padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important;grid-template-columns:minmax(0,1fr) auto!important;grid-template-areas:"date-input date-label"!important;column-gap:8px;row-gap:6px!important;align-items:center}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-date-label{width:auto!important;gap:6px}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-today{display:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-clear{padding:10px 4px 10px 0}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-date-input{gap:5px;width:100%}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-date-input select{flex:1 1 0;min-width:0;padding:6px 4px;font-size:15px;text-overflow:clip}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-year{flex:1.1 1 3.6em;min-width:3.6em}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-month{flex:1 1 3.4em;min-width:3.4em}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-day{flex:1.25 1 5em;min-width:5em}
/* Future years (through +5) read gold so they stand apart from past/current. */
.movie-page-hero-journal .abh-library-viewing-year.is-future-year{color:#F4C15A!important}
.movie-page-hero-journal .abh-library-viewing-year option.is-future-year{color:#F4C15A}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-handle{display:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-row{grid-template-columns:minmax(0,1fr)!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing + .abh-library-note-row{margin-top:10px}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-input,.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-post,.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-hint{grid-column:1}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-hint{margin:6px 0 0;color:#e8c27a;font-size:.8rem;line-height:1.35;text-transform:none}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-input{display:block!important;width:100%!important;max-width:100%;height:auto!important;min-height:76px!important;max-height:160px;margin:0!important;padding:10px 12px!important;border:1px solid rgba(201,140,40,.35)!important;border-radius:12px!important;background:#162129!important;box-shadow:none!important;color:#eef4f8!important;font:inherit!important;font-size:16px!important;line-height:1.45!important;font-weight:500!important;text-transform:none!important;outline:none!important;resize:vertical;field-sizing:content}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-input:focus,.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-input:focus-visible{outline:none!important;border-color:#a5874c!important;box-shadow:0 0 0 3px rgba(165,135,76,.22)!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-post{margin:8px 0 0;color:#9aa8b3}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-remove,.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-remove{display:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace:has(.abh-library-note-row){display:flex;flex-direction:column;gap:10px;padding:12px!important;border:1px solid rgba(201,140,40,.5)!important;border-radius:12px!important;background:rgba(15,23,30,.55)!important;box-shadow:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace:has(.abh-library-note-row) .abh-library-viewing{padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important}
.movie-page-hero-journal .journal-viewing.is-inplace:has(.abh-library-note-row) .abh-library-note-row{margin-top:0!important;padding:0;border:0;border-radius:0;background:transparent;box-sizing:border-box}
.movie-page-hero-journal .journal-viewing.is-inplace:has(.abh-library-note-row) .abh-library-note-input{border-color:rgba(201,140,40,.35)!important;background:#0f171e!important}
.movie-page-hero-journal .journal-viewing.is-inplace:has(.abh-library-note-row) .abh-library-inplace-actions{margin:2px 0 0}
.movie-page-hero-journal .abh-library-viewing-today{color:#F4C15A;border:1px solid rgba(244,193,90,.27);border-radius:6px;padding:4px 8px;min-height:0;background:rgba(200,164,78,.2);font-size:11px;font-weight:600;letter-spacing:.02em}
.movie-page-hero-journal .abh-library-viewing-today.is-current{background:rgba(244,193,90,.28)}
.movie-page-hero-journal .abh-library-viewing-clear{color:#556677;font-size:11px;text-decoration:underline;text-underline-offset:2px}
.movie-page-hero-journal .abh-library-viewing-date-input select,.movie-page-hero-journal .abh-library-viewing-format-input{background:#0f171e!important;color:#eef4f8!important;border-color:rgba(201,140,40,.4)!important}
.movie-page-hero-journal .journal-viewing.is-inplace .abh-library-viewing-date-input select{background:#0d1620!important;border:1px solid #2a3a4a!important;border-radius:6px!important;padding:5px 10px!important;font-size:12px!important}
.movie-page-hero-journal .abh-library-note-post{color:#9aa8b3}
.movie-page-hero-journal .abh-library-viewing-remove,.movie-page-hero-journal .abh-library-note-remove{color:#9aa8b3}
.movie-page-hero-journal .abh-library-inplace-actions{display:flex;align-items:center;gap:10px;margin:2px 0 0;width:100%}
.movie-page-hero-journal .abh-library-inplace-actions .abh-library-note-post{margin:0 auto 0 0;color:#556677;font-size:12px;font-weight:600}
.movie-page-hero-journal .abh-library-inplace-actions .abh-library-note-post input{accent-color:#c8a44e}
.movie-page-hero-journal button.abh-library-inplace-save,.movie-page-hero-journal button.abh-library-inplace-cancel{appearance:none!important;-webkit-appearance:none!important;display:inline-flex!important;align-items:center;width:auto!important;min-width:0!important;min-height:0!important;margin:0!important;border:0!important;box-shadow:none!important;transform:none!important;filter:none!important;font:inherit!important;font-size:12px!important;font-weight:600!important;letter-spacing:normal!important;text-transform:none!important;text-decoration:none!important;text-align:center!important;line-height:1.3!important;cursor:pointer;opacity:1!important}
.movie-page-hero-journal button.abh-library-inplace-save{padding:5px 14px!important;border-radius:6px!important;background:#F4C15A!important;color:#0d1620!important}
.movie-page-hero-journal button.abh-library-inplace-cancel{padding:5px 8px!important;border-radius:6px!important;background:transparent!important;color:#556677!important}
.movie-page-hero-journal button.abh-library-inplace-save:hover,.movie-page-hero-journal button.abh-library-inplace-save:focus{color:#0d1620!important;background:#FFD36A!important;outline:none}
.movie-page-hero-journal button.abh-library-inplace-cancel:hover,.movie-page-hero-journal button.abh-library-inplace-cancel:focus{color:#8899aa!important;outline:none;background:transparent!important}
.movie-page-hero-journal button.abh-library-inplace-remove{appearance:none!important;-webkit-appearance:none!important;display:inline-flex!important;align-items:center;justify-content:center;width:28px!important;min-width:28px!important;height:28px!important;min-height:0!important;margin:0 0 0 auto!important;padding:0!important;border:0!important;border-radius:999px!important;background:transparent!important;box-shadow:none!important;transform:none!important;filter:none!important;color:#9aa8b3!important;cursor:pointer;opacity:1!important;line-height:0!important}
.movie-page-hero-journal button.abh-library-inplace-remove .abh-library-action-svg{display:block;width:16px;height:16px}
.movie-page-hero-journal button.abh-library-inplace-remove:hover,.movie-page-hero-journal button.abh-library-inplace-remove:focus{color:#F4C15A!important;outline:none;background:transparent!important}
.movie-page-hero-journal .abh-library-viewing-add,.movie-page-hero-journal .abh-library-note-add{color:#eef4f8}
.movie-page-hero-journal .abh-library-viewing-add:hover,.movie-page-hero-journal .abh-library-note-add:hover,.movie-page-hero-journal .abh-library-viewing-add:focus,.movie-page-hero-journal .abh-library-note-add:focus{color:#F4C15A}
.movie-page-hero-journal-editor{margin-top:10px}
.movie-page-hero-journal-editor[hidden]{display:none!important}
.movie-page-hero-journal .abh-library-journal{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;gap:8px;width:100%;margin:0;padding:0;background:transparent;border:0;box-shadow:none}
.movie-page-hero-journal .abh-library-journal-scroll{flex:1 1 auto;min-height:0;overflow:auto;display:flex;flex-direction:column;gap:8px;padding-right:2px}
.movie-page-hero-journal .abh-library-watch-toggle[hidden]{display:none!important}
.movie-page-hero-journal .abh-library-journal > button[type="submit"]{flex:0 0 auto;width:100%;margin:0;padding:10px 16px!important;border-radius:999px!important}
.movie-page-hero-journal .abh-library-journal-clear{color:#9aa8b3;font-size:.78rem;font-weight:700}
.movie-page-hero-journal .abh-library-journal-clear:hover,.movie-page-hero-journal .abh-library-journal-clear:focus{color:#F4C15A}
.movie-page-hero-journal .abh-library-journal-clear[hidden]{display:none!important}
.movie-page-hero-journal .abh-journal-notice,.movie-page-hero-journal .abh-journal-error{font-size:.8rem;line-height:1.3;text-transform:none}
@media (max-width:768px){.movie-page-hero.has-aside,.movie-page-hero.has-journal{grid-template-columns:1fr!important}.movie-page-hero-aside{grid-column:1/-1;border-left:0;border-top:1px solid rgba(201,140,40,.28)}.movie-page-hero-aside:has(.movie-page-hero-journal.is-nextup-arrive){border-top-color:transparent}.movie-page-hero-aside:has(.movie-page-hero-journal.is-nextup-arrive)::after{border-radius:0 0 12px 12px}.movie-page-hero-journal-head{--abh-movie-btn:56px}.movie-page-hero-journal-place{padding:6px 14px 8px;gap:0}}
/* Desktop: the aside is taken out of hero height so long notes scroll
   inside the panel instead of stretching the poster column. The journal is
   absolutely filled, so the grid row is sized by the poster and copy. The
   lock tooltip lives on the head, so the journal itself stays overflow
   visible; the view is the scroll box. A short journal still lets a wheel
   or swipe chain to the page (overscroll-behavior:auto).
   Phone: the sheet keeps its 52vh clamp and scrolls on the journal, so a
   note list taller than the clamp cannot paint over the action row below. */
@media (min-width:769px){
.movie-page-hero.has-aside .movie-page-hero-aside,.movie-page-hero.has-journal .movie-page-hero-aside{position:relative;overflow:hidden;align-self:stretch}
.movie-page-hero-journal{position:absolute;inset:0;max-height:none;overflow:visible}
.movie-page-hero-journal-view{overflow-y:auto;overflow-x:hidden;overscroll-behavior:auto;scrollbar-width:thin}
}
@media (max-width:768px){.movie-page-hero-journal{max-height:min(52vh,420px);overflow-y:auto;overflow-x:hidden;overscroll-behavior:auto;scrollbar-width:thin}}
body.single-movie .movie-page-hero .poster-hero,.movie-page-hero .poster-hero{position:relative;display:block!important;align-self:start!important;justify-self:start;width:240px!important;max-width:240px!important;min-width:240px;min-height:0!important;height:360px!important;max-height:360px!important;aspect-ratio:2/3!important;padding:0!important;margin:0!important;overflow:hidden;background:#0b1620;box-sizing:border-box;border:1px solid rgba(201,140,40,.5)!important;border-radius:12px 0 0 0!important}
body.single-movie .movie-page-hero .poster-hero img.poster-hero-blur,.movie-page-hero .poster-hero img.poster-hero-blur{display:none!important}
body.single-movie .movie-page-hero .poster-hero img:not(.poster-hero-blur),.movie-page-hero .poster-hero img:not(.poster-hero-blur){position:absolute!important;inset:0;z-index:1;width:100%!important;height:100%!important;max-height:none!important;max-width:none!important;object-fit:cover!important;box-shadow:none!important}
@media (max-width:768px){.movie-page-hero,.movie-page-hero.has-aside,.movie-page-hero.has-journal{grid-template-columns:1fr!important}.movie-page-hero-poster,.movie-page-hero-poster-frame{width:100%;max-width:none;min-width:0}.movie-page-hero-poster{--abh-movie-btn:56px;--abh-movie-btn-pull:0px}body.single-movie .movie-page-hero .poster-hero,.movie-page-hero .poster-hero{width:100%!important;max-width:none!important;min-width:0;height:auto!important;max-height:none!important}body.single-movie .movie-page-hero .poster-hero img:not(.poster-hero-blur),.movie-page-hero .poster-hero img:not(.poster-hero-blur){object-fit:cover!important}body.single-movie .movie-page-hero.has-journal:has(.poster-hero.is-playing:not(.is-floating)),body.single-movie .movie-page-hero.has-aside:has(.poster-hero.is-playing:not(.is-floating)){grid-template-columns:1fr!important}}
.poster-hero .movie-trailer-play{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);z-index:2;margin:0;padding:0;border:0;background:transparent;cursor:pointer}
.poster-hero .movie-trailer-badge{display:inline-flex;align-items:center;gap:.5rem;padding:.55rem 1rem;background:rgba(11,22,32,.82);color:#fff;font-weight:700;font-size:.95rem;border-radius:999px;box-shadow:0 2px 12px rgba(0,0,0,.35)}
.poster-hero .movie-trailer-play:hover .movie-trailer-badge,.poster-hero .movie-trailer-play:focus-visible .movie-trailer-badge{background:rgba(11,22,32,.95)}
.movie-trailer-icon{display:inline-block;width:0;height:0;border-style:solid;border-width:7px 0 7px 12px;border-color:transparent transparent transparent #fff}
.poster-hero .movie-trailer-link{position:absolute;left:12px;bottom:12px;z-index:2;color:#fff}
@media (min-width:769px){body.single-movie .movie-page-hero.has-journal:has(.poster-hero.is-playing:not(.is-floating)),body.single-movie .movie-page-hero.has-aside:has(.poster-hero.is-playing:not(.is-floating)){grid-template-columns:240px minmax(0,1fr) minmax(240px,360px)!important}}
body.single-movie .movie-page-hero:has(.poster-hero.is-playing:not(.is-floating)) .movie-page-hero-bar{display:flex!important;flex-direction:column!important}
body.single-movie .movie-page-hero .poster-hero.is-playing:not(.is-floating){width:240px!important;max-width:240px!important;min-width:240px;height:360px!important;max-height:360px!important;aspect-ratio:2/3!important;display:block!important;padding:0!important}
.poster-hero.is-playing{padding:0;background:#0b1620}
body.single-movie .movie-page-hero .poster-hero.is-playing img,body.single-movie .movie-page-hero .poster-hero.is-playing img:not(.poster-hero-blur),body.single-movie .movie-page-hero .poster-hero.is-playing .movie-trailer-play{display:none!important;visibility:hidden!important}
.movie-page-hero .poster-hero.is-playing:not(.is-floating) .movie-trailer-frame{position:absolute!important;inset:0;z-index:4;width:100%!important;height:100%!important;max-width:none!important;max-height:none!important;aspect-ratio:auto!important;border:0;display:block}
.poster-hero.is-playing.is-floating{position:fixed!important;top:var(--abh-float-top,76px);left:var(--abh-float-left,16px);right:auto!important;bottom:auto;width:min(var(--abh-float-w,340px),calc(100vw - 32px))!important;height:auto!important;min-height:0!important;max-height:none!important;max-width:calc(100vw - 32px)!important;margin:0!important;padding:0!important;clear:none;box-sizing:border-box;overflow:visible;aspect-ratio:16/9;border:1px solid rgba(244,193,90,.45);border-radius:12px;box-shadow:0 18px 44px rgba(0,0,0,.55);z-index:480}
.poster-hero.is-playing.is-floating .movie-trailer-frame{position:absolute;inset:0;width:100%;height:100%;max-width:none;aspect-ratio:auto}
.movie-page-hero > .movie-trailer-slot{width:240px;max-width:240px;min-width:240px;height:360px;align-self:start;justify-self:start}
.movie-trailer-slot{display:flex;align-items:center;justify-content:center;box-sizing:border-box;margin:0;padding:.5rem;border:1px dashed rgba(244,193,90,.35);border-radius:8px;background:rgba(11,22,32,.55);color:rgba(255,255,255,.6);font-size:.85rem;font-weight:600;text-align:center}
.abh-writeup-preview{margin:0 0 1rem;padding:.65rem .85rem;background:#fcf9e8;border:1px solid #dba617;border-radius:4px;color:#2a4657}
.movie-page-stills--catalog{width:100%;max-width:100%;min-width:0}
.movie-page-stills--catalog .movie-editorial-images{aspect-ratio:auto!important;width:100%;max-width:100%;min-width:0;grid-template-columns:minmax(0,1fr)!important;grid-template-rows:none!important;gap:10px}
.movie-page-stills--catalog .movie-editorial-thumb{display:block;width:100%;max-width:100%;min-width:0;aspect-ratio:16/9;overflow:hidden}
.movie-page-stills--catalog img{width:100%;height:100%;object-fit:cover}
.abh-movie-vibes{display:flex;flex-wrap:wrap;gap:6px;margin:12px 0 0;padding:0}
.abh-movie-vibes .abh-conjure-pill{position:static;left:auto;top:auto;transform:none;display:inline-flex;align-items:center;border:1.5px solid rgba(244,193,90,.45);background:transparent;color:#F4C15A;font-size:.72rem;font-weight:600;padding:5px 12px;border-radius:18px;line-height:1;white-space:nowrap;text-decoration:none;cursor:pointer}
.abh-movie-vibes .abh-conjure-pill:hover{border-color:#F4C15A;background:rgba(244,193,90,.12);color:#F4C15A}
.movie-trailer-float{position:absolute;right:0;top:auto;bottom:calc(100% + 10px);left:auto;z-index:6;display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;cursor:pointer;pointer-events:auto;transition:background .2s,color .2s,transform .15s}
.movie-trailer-float svg{display:block;width:19px;height:19px}
.movie-trailer-float:hover,.movie-trailer-float:focus-visible{background:#F4C15A;color:#1a2a35;transform:scale(1.08)}
.movie-trailer-float:focus-visible{outline:2px solid #F4C15A;outline-offset:2px}
.poster-hero.is-playing.is-floating .movie-trailer-float{right:0;top:auto;bottom:calc(100% + 10px);width:44px;height:44px;opacity:.88}
.poster-hero.is-playing.is-floating .movie-trailer-float svg{width:16px;height:16px}
.poster-hero.is-playing.is-floating .movie-trailer-float:hover,.poster-hero.is-playing.is-floating .movie-trailer-float:focus-visible{opacity:1}
';
		wp_register_style( 'abh-tmdb-credit', false, array(), '1.9' );
		wp_enqueue_style( 'abh-tmdb-credit' );
		wp_add_inline_style( 'abh-tmdb-credit', $css );
	},
	999
);

add_action(
	'wp_head',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		echo '<style id="abh-trailer-playing">';
		echo '.abh-trailer-lightbox{position:fixed;inset:0;z-index:100110;display:flex;align-items:center;justify-content:center;padding:max(56px,calc(env(safe-area-inset-top,0px) + 44px)) 16px max(24px,env(safe-area-inset-bottom,0px));background:rgba(6,12,16,.84);overflow:visible}';
		echo '.abh-trailer-lightbox[hidden]{display:none!important}';
		echo '.abh-trailer-lightbox-card{position:relative;width:min(960px,calc(100vw - 32px));aspect-ratio:16/9;background:#000;border-radius:12px;overflow:visible;box-shadow:0 24px 64px rgba(0,0,0,.55)}';
		echo '.abh-trailer-lightbox-stage{position:absolute;inset:0;overflow:hidden;border-radius:12px}';
		echo '.abh-trailer-lightbox-stage iframe,.abh-trailer-lightbox-card .movie-trailer-frame{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}';
		echo '.abh-trailer-lightbox-close{position:absolute;top:auto;right:0;bottom:calc(100% + 10px);left:auto;z-index:5;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:1.4rem;line-height:1;cursor:pointer;transition:background .2s,color .2s,transform .15s}';
		echo '.abh-trailer-lightbox-close:hover,.abh-trailer-lightbox-close:focus-visible{background:#F4C15A;color:#1a2a35;transform:scale(1.08);outline:none}';
		echo '.abh-trailer-lightbox-close:focus-visible{outline:2px solid #F4C15A;outline-offset:2px}';
		echo '</style>';
	},
	200
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || ! function_exists( 'abh_tmdb_attribution_markup' ) ) {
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
	var box=null;
	var prevOverflow='';
	function lightbox(){
		if(box){return box;}
		box=document.createElement('div');
		box.id='abh-trailer-lightbox';
		box.className='abh-trailer-lightbox';
		box.hidden=true;
		box.innerHTML='<div class="abh-trailer-lightbox-card" role="dialog" aria-modal="true" aria-label="Trailer"><button type="button" class="abh-trailer-lightbox-close" aria-label="Close trailer">&times;</button><div class="abh-trailer-lightbox-stage"></div></div>';
		document.body.appendChild(box);
		box.addEventListener('click',function(e){
			if(e.target===box||e.target.closest('.abh-trailer-lightbox-close')){
				e.preventDefault();
				closeLightbox();
			}
		});
		return box;
	}
	function closeLightbox(){
		if(!box||box.hidden){return;}
		var stage=box.querySelector('.abh-trailer-lightbox-stage');
		if(stage){stage.innerHTML='';}
		box.hidden=true;
		document.body.style.overflow=prevOverflow;
	}
	function openLightbox(key){
		var src='https://www.youtube-nocookie.com/embed/'+encodeURIComponent(key)+'?autoplay=1&rel=0';
		if(typeof window.abhOpenVideoLightbox==='function'){
			window.abhOpenVideoLightbox(src,'Trailer');
			return;
		}
		var root=lightbox();
		var stage=root.querySelector('.abh-trailer-lightbox-stage');
		stage.innerHTML='';
		var frame=document.createElement('iframe');
		frame.className='movie-trailer-frame';
		frame.src=src;
		frame.title='Trailer';
		frame.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');
		frame.setAttribute('allowfullscreen','');
		stage.appendChild(frame);
		prevOverflow=document.body.style.overflow;
		document.body.style.overflow='hidden';
		root.hidden=false;
		var close=root.querySelector('.abh-trailer-lightbox-close');
		if(close){close.focus();}
	}
	document.addEventListener('keydown',function(e){
		if(e.key!=='Escape'||!box||box.hidden){return;}
		closeLightbox();
	});
	document.addEventListener('click',function(e){
		var btn=e.target&&e.target.closest&&e.target.closest('.movie-trailer-play');
		if(!btn){return;}
		var wrap=btn.closest('.poster-hero[data-trailer]');
		if(!wrap){return;}
		var key=wrap.getAttribute('data-trailer');
		if(!key){return;}
		e.preventDefault();
		openLightbox(key);
	});
	document.addEventListener('abh-media-play',function(e){
		if(e.detail==='note'){closeLightbox();}
	});
})();
(function(){
	function layoutMovieBump(){
		var frame=document.querySelector('.movie-page-hero-poster-frame');
		var bump=frame&&frame.querySelector('.abh-movie-frame-bump');
		var place=document.querySelector('.movie-page-hero-journal-place');
		var poster=frame&&frame.querySelector('.poster-hero');
		if(!frame||!bump||!place||!poster){if(bump)bump.style.visibility='hidden';return;}
		var buttons=place.querySelectorAll('.abh-icon-btn');
		if(!buttons.length){bump.style.visibility='hidden';return;}
		var fr=frame.getBoundingClientRect();
		var pr=poster.getBoundingClientRect();
		var icons=place.querySelectorAll('.abh-library-action-svg');
		var first=(icons[0]||buttons[0]).getBoundingClientRect();
		var last=(icons[icons.length-1]||buttons[buttons.length-1]).getBoundingClientRect();
		var hero=document.querySelector('.movie-page-hero');
		var borderBottom=parseFloat(getComputedStyle(poster).borderBottomWidth)||1;
		var pad=14;
		var pull=Math.max(0,Math.round(parseFloat(getComputedStyle(place).getPropertyValue('--abh-movie-btn-pull'))||0));
		var btnR=Math.max(8,Math.round(Math.min(first.width,first.height)/2));
		var w=Math.max(48,Math.round(last.right-first.left+pad*2+pull*2));
		var top=pr.bottom-borderBottom;
		var h=Math.max(16,Math.round(last.bottom-top+pad));
		var left=first.left-pad-pull-fr.left;
		bump.style.visibility='visible';
		bump.style.left=left+'px';
		bump.style.top=(top-fr.top)+'px';
		bump.style.transform='none';
		bump.style.margin='0';
		bump.style.width=w+'px';
		bump.style.height=h+'px';
		bump.setAttribute('viewBox','0 0 '+w+' '+h);
		bump.setAttribute('width',String(w));
		bump.setAttribute('height',String(h));
		var x0=0.5,x1=w-0.5,y0=0.5,y1=h-0.5;
		var r=Math.min(btnR+pad,Math.max(0,y1-y0),(x1-x0)/2);
		var path=bump.querySelector('path');
		if(path){path.setAttribute('d','M '+x0+' '+y0+' V '+(y1-r)+' A '+r+' '+r+' 0 0 0 '+(x0+r)+' '+y1+' H '+(x1-r)+' A '+r+' '+r+' 0 0 0 '+x1+' '+(y1-r)+' V '+y0);}
		var gap=bump.querySelector('.abh-movie-frame-bump-gap');
		if(gap){
			gap.setAttribute('x','1');
			gap.setAttribute('y','0');
			gap.setAttribute('width',String(Math.max(0,w-2)));
			gap.setAttribute('height','3');
			gap.setAttribute('fill',(hero&&getComputedStyle(hero).backgroundColor)||'#1b2a34');
		}
	}
	function runMovieBump(){layoutMovieBump();requestAnimationFrame(layoutMovieBump);}
	if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',runMovieBump);}
	else{runMovieBump();}
	window.addEventListener('resize',runMovieBump);
})();
</script>
		<?php
	},
	21
);
