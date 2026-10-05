<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Homepage / writeup-listing LCP: first card poster, not the logo.
 */
function abh_perf_listing_lcp_thumb() {
	if ( ! function_exists( 'abh_home_is_writeup_listing' ) || ! abh_home_is_writeup_listing() ) {
		return null;
	}
	global $wp_query;
	if ( ! $wp_query instanceof WP_Query || empty( $wp_query->posts[0] ) ) {
		return null;
	}
	$id = (int) get_post_thumbnail_id( $wp_query->posts[0] );
	if ( ! $id ) {
		return null;
	}
	$src = wp_get_attachment_image_src( $id, 'large' );
	if ( ! is_array( $src ) || empty( $src[0] ) ) {
		return null;
	}
	return array(
		'id'     => $id,
		'src'    => $src[0],
		'srcset' => wp_get_attachment_image_srcset( $id, 'large' ),
		'sizes'  => '(max-width: 700px) 100vw, (max-width: 900px) 50vw, 34vw',
	);
}

function abh_perf_movie_lcp_url() {
	if ( ! is_singular( 'movie' ) || ! function_exists( 'abh_movie_poster_url' ) ) {
		return '';
	}
	return (string) abh_movie_poster_url();
}

add_action(
	'wp_head',
	function () {
		$thumb = abh_perf_listing_lcp_thumb();
		if ( is_array( $thumb ) ) {
			echo '<link rel="preload" as="image" href="' . esc_url( $thumb['src'] ) . '" fetchpriority="high"';
			if ( ! empty( $thumb['srcset'] ) ) {
				echo ' imagesrcset="' . esc_attr( $thumb['srcset'] ) . '" imagesizes="' . esc_attr( $thumb['sizes'] ) . '"';
			}
			echo '>' . "\n";
			return;
		}
		$movie = abh_perf_movie_lcp_url();
		if ( $movie !== '' ) {
			echo '<link rel="preload" as="image" href="' . esc_url( $movie ) . '" fetchpriority="high">' . "\n";
		}
	},
	2
);

add_filter(
	'get_custom_logo_image_attributes',
	function ( $attr ) {
		$attr['fetchpriority'] = false;
		$attr['sizes']         = '(max-width: 600px) 160px, 210px';
		return $attr;
	}
);

add_filter(
	'wp_get_loading_optimization_attributes',
	function ( $attrs, $tag_name, $attr, $context ) {
		if ( $tag_name !== 'img' ) {
			return $attrs;
		}
		$class = isset( $attr['class'] ) ? (string) $attr['class'] : '';
		if ( strpos( $class, 'custom-logo' ) !== false ) {
			unset( $attrs['fetchpriority'] );
			return $attrs;
		}
		if ( $context !== 'wp_get_attachment_image' ) {
			return $attrs;
		}
		if ( ! function_exists( 'abh_home_is_writeup_listing' ) || ! abh_home_is_writeup_listing() || ! in_the_loop() ) {
			return $attrs;
		}
		global $wp_query;
		if ( $wp_query instanceof WP_Query && (int) $wp_query->current_post === 0 ) {
			$attrs['fetchpriority'] = 'high';
			$attrs['loading']       = 'eager';
		}
		return $attrs;
	},
	20,
	4
);

add_filter(
	'wp_get_attachment_image_attributes',
	function ( $attr, $attachment, $size ) {
		if ( ! function_exists( 'abh_home_is_writeup_listing' ) || ! abh_home_is_writeup_listing() || ! in_the_loop() ) {
			return $attr;
		}
		global $wp_query;
		if ( ! $wp_query instanceof WP_Query || (int) $wp_query->current_post !== 0 ) {
			return $attr;
		}
		$attr['fetchpriority'] = 'high';
		$attr['loading']       = 'eager';
		$attr['sizes']         = '(max-width: 700px) 100vw, (max-width: 900px) 50vw, 34vw';
		return $attr;
	},
	20,
	3
);

add_filter(
	'wp_omit_loading_attr_threshold',
	function ( $threshold ) {
		if ( function_exists( 'abh_home_is_writeup_listing' ) && abh_home_is_writeup_listing() ) {
			return 1;
		}
		return $threshold;
	}
);

add_filter(
	'wp_resource_hints',
	function ( $urls, $relation ) {
		if ( $relation !== 'preconnect' ) {
			return $urls;
		}
		$urls[] = 'https://fonts.googleapis.com';
		$urls[] = array(
			'href'        => 'https://fonts.gstatic.com',
			'crossorigin' => 'anonymous',
		);
		return $urls;
	},
	10,
	2
);

function abh_perf_uses_slideshow() {
	if ( is_page_template( 'page-templates/slideshow-header.php' ) ) {
		return true;
	}
	$vis = (string) get_theme_mod( 'slideshow_visibility' );
	if ( $vis === 'everywhere' ) {
		return true;
	}
	if ( $vis === 'frontpageonly' && is_front_page() ) {
		return true;
	}
	if ( $vis === 'blogonly' && is_page_template( 'page-templates/landing-page-design.php' ) ) {
		return true;
	}
	return false;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_dequeue_style( 'magazinely-font' );
		wp_deregister_style( 'magazinely-font' );
		wp_dequeue_style( 'magazinely-google-fonts' );
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'classic-theme-styles' );
		wp_dequeue_style( 'magazinely-dashicons' );

		wp_dequeue_style( 'bloggers-magazinely-google-fonts' );
		wp_deregister_style( 'bloggers-magazinely-google-fonts' );
		wp_enqueue_style(
			'bloggers-magazinely-google-fonts',
			'https://fonts.googleapis.com/css?family=Lato:400,400i,700|Open+Sans:300,400,600&display=swap',
			array(),
			null
		);

		if ( ! abh_perf_uses_slideshow() ) {
			wp_dequeue_style( 'magazinely-owl-slider-default' );
			wp_dequeue_style( 'magazinely-owl-slider-theme' );
			wp_dequeue_script( 'magazinely-owl-slider-js-jquery' );
		}

		wp_scripts()->add_data( 'jquery', 'group', 1 );
		wp_scripts()->add_data( 'jquery-core', 'group', 1 );
		wp_scripts()->add_data( 'jquery-migrate', 'group', 1 );
	},
	30
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_customize_preview() ) {
			return;
		}
		remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
	},
	1
);

add_action(
	'wp_head',
	function () {
		if ( is_customize_preview() ) {
			return;
		}
		$hash  = abh_perf_sync_custom_css_file();
		$paths = abh_perf_custom_css_paths();
		if ( $hash !== '' && $paths && file_exists( $paths['dir'] ) ) {
			$ver = (string) filemtime( $paths['dir'] );
			echo '<link rel="stylesheet" id="abh-custom-css" href="' . esc_url( add_query_arg( 'ver', $ver, $paths['url'] ) ) . '" media="all">' . "\n";
			return;
		}
		wp_custom_css_cb();
	},
	101
);

function abh_perf_custom_css_paths() {
	$uploads = wp_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return null;
	}
	return array(
		'dir' => trailingslashit( $uploads['basedir'] ) . 'abh-custom.css',
		'url' => trailingslashit( $uploads['baseurl'] ) . 'abh-custom.css',
	);
}

function abh_perf_sync_custom_css_file() {
	$paths = abh_perf_custom_css_paths();
	if ( ! $paths ) {
		return '';
	}
	$css = (string) wp_get_custom_css();
	if ( $css !== '' && ( str_contains( $css, '&gt;' ) || str_contains( $css, '&lt;' ) || str_contains( $css, '&amp;' ) ) ) {
		$css = html_entity_decode( $css, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	$hash = $css === '' ? '' : hash( 'sha256', $css );
	$prev = (string) get_option( 'abh_custom_css_hash', '' );
	if ( $hash === $prev && ( $hash === '' || file_exists( $paths['dir'] ) ) ) {
		return $hash;
	}
	if ( $hash === '' ) {
		if ( file_exists( $paths['dir'] ) ) {
			unlink( $paths['dir'] );
		}
		update_option( 'abh_custom_css_hash', '', false );
		return '';
	}
	if ( file_put_contents( $paths['dir'], $css ) === false ) {
		return '';
	}
	update_option( 'abh_custom_css_hash', $hash, false );
	return $hash;
}

add_action( 'customize_save_after', 'abh_perf_sync_custom_css_file' );
