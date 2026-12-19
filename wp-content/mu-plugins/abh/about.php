<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_about_page_url() {
	$page = get_page_by_path( 'about' );
	if ( $page instanceof WP_Post ) {
		$link = get_permalink( $page );
		if ( $link ) {
			return $link;
		}
	}
	return home_url( '/about/' );
}

function abh_guest_preview_movies( $limit = 8 ) {
	$limit = max( 1, min( 12, (int) $limit ) );
	$posts = array();
	if ( function_exists( 'abh_featured_writeups_query' ) ) {
		$q = abh_featured_writeups_query(
			array(
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
			)
		);
		$posts = $q->posts;
	}
	if ( count( $posts ) < $limit ) {
		$seen = array();
		foreach ( $posts as $post ) {
			$seen[ (int) $post->ID ] = true;
		}
		$q = new WP_Query(
			array(
				'post_type'           => 'movie',
				'post_status'         => 'publish',
				'posts_per_page'      => $limit,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				'post__not_in'        => array_keys( $seen ),
			)
		);
		$posts = array_merge( $posts, $q->posts );
	}
	return array_slice( $posts, 0, $limit );
}

function abh_guest_preview_poster_url( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return '';
	}
	$url = get_the_post_thumbnail_url( $post_id, 'medium' );
	if ( is_string( $url ) && $url !== '' ) {
		return $url;
	}
	if ( function_exists( 'abh_movie_catalog_poster_url' ) ) {
		$poster = (string) abh_movie_catalog_poster_url( $post_id );
		if ( $poster !== '' ) {
			return $poster;
		}
	}
	return '';
}

function abh_guest_preview_still_url( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id > 0 && function_exists( 'abh_profile_collage_movie_stills' ) ) {
		$stills = abh_profile_collage_movie_stills( $post_id, 1 );
		if ( ! empty( $stills[0] ) ) {
			return (string) $stills[0];
		}
	}
	return abh_guest_preview_poster_url( $post_id );
}

function abh_guest_pinboard_preview_markup() {
	$posts = abh_guest_preview_movies( 8 );
	if ( ! $posts ) {
		return '';
	}
	$html = '<figure class="abh-guest-preview abh-guest-preview--pinboard">';
	$html .= '<div class="abh-guest-preview-mosaic" aria-hidden="true">';
	$i     = 0;
	foreach ( $posts as $post ) {
		$src = abh_guest_preview_still_url( (int) $post->ID );
		if ( $src === '' ) {
			continue;
		}
		$rot = ( ( $i % 5 ) - 2 ) * 4;
		$top = ( $i % 3 ) * 8;
		$html .= '<img src="' . esc_url( $src ) . '" alt="" style="transform:rotate(' . esc_attr( (string) $rot ) . 'deg);margin-top:' . esc_attr( (string) $top ) . 'px" />';
		$i++;
	}
	$html .= '</div>';
	$html .= '<figcaption>Every film you touch adds a still. The pinboard builds itself.</figcaption>';
	$html .= '</figure>';
	return $i > 0 ? $html : '';
}

function abh_guest_picks_preview_markup() {
	$posts = abh_guest_preview_movies( 5 );
	if ( count( $posts ) < 2 ) {
		return '';
	}
	$loved = array_shift( $posts );
	$loved_title = get_the_title( $loved );
	$html  = '<figure class="abh-guest-preview abh-guest-preview--picks">';
	$html .= '<p class="abh-guest-preview-reason">Because you loved ' . esc_html( $loved_title ) . '</p>';
	$html .= '<ul class="abh-guest-preview-row">';
	foreach ( array_slice( $posts, 0, 4 ) as $post ) {
		$src   = abh_guest_preview_poster_url( (int) $post->ID );
		$title = get_the_title( $post );
		$href  = get_permalink( $post );
		$html .= '<li>';
		$html .= '<a href="' . esc_url( $href ) . '">';
		if ( $src !== '' ) {
			$html .= '<img src="' . esc_url( $src ) . '" alt="" width="92" height="138" loading="lazy" />';
		}
		$html .= '<span>' . esc_html( $title ) . '</span></a></li>';
	}
	$html .= '</ul>';
	$html .= '<figcaption>Picks come with a reason, tied to a film you actually loved.</figcaption>';
	$html .= '</figure>';
	return $html;
}

function abh_guest_library_preview_markup() {
	$posts = abh_guest_preview_movies( 6 );
	if ( ! $posts ) {
		return '';
	}
	$html  = '<figure class="abh-guest-preview abh-guest-preview--library">';
	$html .= '<p class="abh-guest-preview-reason">A member library: Picks, Someday Stack, Saw it, Pinboard.</p>';
	$html .= '<ul class="abh-guest-preview-row">';
	foreach ( $posts as $post ) {
		$src   = abh_guest_preview_poster_url( (int) $post->ID );
		$title = get_the_title( $post );
		$href  = get_permalink( $post );
		$html .= '<li><a href="' . esc_url( $href ) . '">';
		if ( $src !== '' ) {
			$html .= '<img src="' . esc_url( $src ) . '" alt="" width="92" height="138" loading="lazy" />';
		}
		$html .= '<span>' . esc_html( $title ) . '</span></a></li>';
	}
	$html .= '</ul>';
	$html .= '</figure>';
	return $html;
}

function abh_guest_preview_styles() {
	$css  = '.abh-guest-preview{margin:1.25rem 0 1rem;padding:0;border:0}';
	$css .= '.abh-guest-preview-mosaic{display:flex;flex-wrap:wrap;gap:6px;align-items:flex-end;min-height:7rem}';
	$css .= '.abh-guest-preview-mosaic img{width:72px;height:52px;object-fit:cover;border-radius:4px;box-shadow:0 4px 10px rgba(0,0,0,.35)}';
	$css .= '.abh-guest-preview-row{display:flex;gap:10px;overflow:auto;margin:0;padding:0;list-style:none}';
	$css .= '.abh-guest-preview-row li{flex:0 0 92px;margin:0}';
	$css .= '.abh-guest-preview-row a{display:flex;flex-direction:column;gap:4px;text-decoration:none;color:inherit;font-size:.78rem;line-height:1.25}';
	$css .= '.abh-guest-preview-row img{display:block;width:92px;height:138px;object-fit:cover;border-radius:6px;background:#1a2a35}';
	$css .= '.abh-guest-preview-reason{margin:0 0 .5rem;font-weight:700;color:#C98C28}';
	$css .= '.abh-guest-preview figcaption{margin:.45rem 0 0;color:#7a8f9e;font-size:.85rem}';
	return $css;
}

function abh_about_markup() {
	$join     = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : home_url( '/register/' );
	$facebook = 'https://www.facebook.com/anywherebuthollywood';
	$html     = '<article class="abh-about">';
	$html    .= '<h1 class="abh-about-title">Unusual Movies and Where to Find Them</h1>';
	$html    .= '<p>Anywhere But Hollywood is a place for the films that fall through the cracks: cult oddities, international cinema that never got a US distributor, independent films that played one festival and disappeared, and the genuinely strange works that don\'t fit in anyone\'s algorithm.</p>';
	$html    .= '<p>We write about these films because we believe they deserve more than a footnote. Every movie on this site has a story behind it, and we tell it: who made it, why it matters, and where you can actually watch it, whether that\'s streaming, on disc, or only available in another country.</p>';
	$html    .= '<p>This isn\'t a review site. We don\'t score films or rank them. When you find something here you love, you mark it as loved, and that tells us something about your taste. We use that to find more films you might not have discovered on your own.</p>';
	$html    .= '<h2>What members get</h2>';
	$html    .= '<ul>';
	$html    .= '<li>Personalized picks based on what you love, not what you rate</li>';
	$html    .= '<li>A Someday Stack for films you want to get to, a Next Up shelf to keep your short list honest, and a pinboard that builds a visual mosaic of your taste as you go</li>';
	$html    .= '<li>Streaming and physical media availability across dozens of countries</li>';
	$html    .= '<li>A community of people who watch the same way you do</li>';
	$html    .= '</ul>';
	$html    .= '<p>Save films you want to see, and when you\'ve saved enough, Conjure opens — our way of pulling the next discovery out of a catalog of almost 600 films.</p>';
	$html    .= function_exists( 'abh_guest_library_preview_markup' ) ? abh_guest_library_preview_markup() : '';
	$html    .= function_exists( 'abh_guest_pinboard_preview_markup' ) ? abh_guest_pinboard_preview_markup() : '';
	$html    .= '<p><a class="abh-submit button" href="' . esc_url( $join ) . '">Join free</a></p>';
	$html    .= '<h2>Where we came from</h2>';
	$html    .= '<p>Anywhere But Hollywood started as a <a href="' . esc_url( $facebook ) . '">Facebook page</a> dedicated to surfacing films most people have never heard of. It grew into a community, then a podcast, and now this site, where everything we\'ve built lives in one place.</p>';
	$html    .= '</article>';
	return $html;
}

add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_page( 'about' ) ) {
			return $content;
		}
		return abh_about_markup();
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_page( 'about' ) ) {
			return;
		}
		$css  = '.abh-about{max-width:40rem;margin:0 auto;padding:8px 0 2rem;line-height:1.55}';
		$css .= '.abh-about-title{margin:0 0 1rem;font-size:1.7rem;line-height:1.2}';
		$css .= '.abh-about h2{margin:1.6rem 0 .6rem;font-size:1.15rem}';
		$css .= '.abh-about ul{margin:0 0 1rem;padding:0 0 0 1.15rem}';
		$css .= '.abh-about li{margin:0 0 .45rem}';
		$css .= function_exists( 'abh_guest_preview_styles' ) ? abh_guest_preview_styles() : '';
		wp_register_style( 'abh-about', false, array(), '1.0' );
		wp_enqueue_style( 'abh-about' );
		wp_add_inline_style( 'abh-about', $css );
	}
);
