<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front page uses Settings → Reading "Your latest posts" (is_home + is_front_page).
 * Mix published posts with movie writeups so new Facebook movies appear in the Magazinely loop.
 */

function abh_is_home_main_query( $query ) {
	if ( ! $query instanceof WP_Query || is_admin() || ! $query->is_main_query() ) {
		return false;
	}
	if ( $query->is_feed() ) {
		return false;
	}
	return (bool) $query->is_home();
}

function abh_is_home_listing() {
	return ! is_admin() && is_home();
}

function abh_movie_listing_title( $post_id ) {
	$post_id = (int) $post_id;
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( ! $post || $post->post_type !== 'movie' ) {
		return '';
	}
	$title = trim( wp_strip_all_tags( $post->post_title ) );
	if ( $title !== '' ) {
		return $title;
	}
	$name = get_post_meta( $post_id, 'cf_movie_name', true );
	return is_string( $name ) ? trim( $name ) : '';
}

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! abh_is_home_main_query( $query ) ) {
			return;
		}
		$query->set( 'post_type', array( 'post', 'movie' ) );
		$query->set( 'post_status', 'publish' );
	}
);

add_filter(
	'posts_join',
	function ( $join, $query ) {
		if ( ! abh_is_home_main_query( $query ) ) {
			return $join;
		}
		global $wpdb;
		$join .= " LEFT JOIN {$wpdb->postmeta} AS abh_home_fb ON (abh_home_fb.post_id = {$wpdb->posts}.ID AND abh_home_fb.meta_key = 'abh_fb_post_time')";
		return $join;
	},
	10,
	2
);

add_filter(
	'posts_where',
	function ( $where, $query ) {
		if ( ! abh_is_home_main_query( $query ) ) {
			return $where;
		}
		global $wpdb;
		$where .= $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_type = %s OR ( {$wpdb->posts}.post_type = %s AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} abh_home_ed WHERE abh_home_ed.post_id = {$wpdb->posts}.ID AND abh_home_ed.meta_key = %s AND abh_home_ed.meta_value <> '' ) ) )",
			'post',
			'movie',
			'abh_editorial'
		);
		return $where;
	},
	10,
	2
);

add_filter(
	'posts_orderby',
	function ( $orderby, $query ) {
		if ( ! abh_is_home_main_query( $query ) ) {
			return $orderby;
		}
		global $wpdb;
		return "COALESCE( NULLIF( abh_home_fb.meta_value, '' ), {$wpdb->posts}.post_date ) DESC, {$wpdb->posts}.ID DESC";
	},
	10,
	2
);

add_filter(
	'posts_groupby',
	function ( $groupby, $query ) {
		if ( ! abh_is_home_main_query( $query ) ) {
			return $groupby;
		}
		global $wpdb;
		return "{$wpdb->posts}.ID";
	},
	10,
	2
);

add_filter(
	'the_title',
	function ( $title, $post_id ) {
		if ( ! abh_is_home_listing() || ! in_the_loop() ) {
			return $title;
		}
		$fallback = abh_movie_listing_title( $post_id );
		if ( $fallback === '' ) {
			return $title;
		}
		if ( trim( wp_strip_all_tags( (string) $title ) ) !== '' ) {
			return $title;
		}
		return $fallback;
	},
	10,
	2
);

add_filter(
	'get_the_excerpt',
	function ( $excerpt, $post ) {
		if ( ! $post instanceof WP_Post || $post->post_type !== 'movie' ) {
			return $excerpt;
		}
		if ( is_admin() ) {
			return $excerpt;
		}
		if ( trim( (string) $post->post_excerpt ) !== '' ) {
			return $excerpt;
		}
		$editorial = function_exists( 'abh_movie_editorial' ) ? abh_movie_editorial( $post->ID ) : '';
		if ( $editorial === '' ) {
			return $excerpt;
		}
		return wp_trim_words( wp_strip_all_tags( $editorial ), 25, '…' );
	},
	11,
	2
);

add_filter(
	'get_the_date',
	function ( $the_date, $format, $post ) {
		if ( ! abh_is_home_listing() || ! $post instanceof WP_Post || $post->post_type !== 'movie' ) {
			return $the_date;
		}
		$fb = get_post_meta( $post->ID, 'abh_fb_post_time', true );
		if ( ! is_string( $fb ) || $fb === '' ) {
			return $the_date;
		}
		$ts = strtotime( $fb );
		if ( ! $ts ) {
			return $the_date;
		}
		if ( $format === '' ) {
			$format = get_option( 'date_format' );
		}
		return date_i18n( $format, $ts );
	},
	10,
	3
);

/**
 * Magazinely content-excerpt.php only prints the title/date when post_type is post.
 * Inject the same heading block for movies so home cards match the blog loop.
 */
add_filter(
	'the_excerpt',
	function ( $excerpt ) {
		if ( ! abh_is_home_listing() || ! in_the_loop() || get_post_type() !== 'movie' ) {
			return $excerpt;
		}
		$title = get_the_title();
		if ( $title === '' ) {
			$title = abh_movie_listing_title( get_the_ID() );
		}
		if ( $title === '' ) {
			return $excerpt;
		}
		$html  = '<h2 class="entry-title">' . esc_html( $title ) . '</h2>';
		$html .= '<div class="entry-meta">' . esc_html( get_the_date( 'F j, Y' ) ) . '</div>';
		return $html . $excerpt;
	},
	14
);
