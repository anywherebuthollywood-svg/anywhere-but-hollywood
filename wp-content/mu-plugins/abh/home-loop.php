<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front page ("Your latest posts": is_home + is_front_page) lists movie CPT
 * writeups only. Regular blog posts live on the Blog page via [abh_blog_index],
 * not by paging the front page or by category alone.
 */

function abh_is_front_movies_query( $query ) {
	if ( ! $query instanceof WP_Query || is_admin() || ! $query->is_main_query() ) {
		return false;
	}
	if ( $query->is_feed() ) {
		return false;
	}
	// Only the site front when Reading is "Your latest posts".
	return (bool) ( $query->is_home() && $query->is_front_page() );
}

function abh_is_front_movies_listing() {
	return ! is_admin() && is_home() && is_front_page();
}

/**
 * Homepage or movie-category archive (writeup card feed).
 */
function abh_home_is_writeup_listing() {
	if ( function_exists( 'abh_is_movie_writeup_listing' ) ) {
		return abh_is_movie_writeup_listing();
	}
	return abh_is_front_movies_listing();
}

function abh_home_is_writeup_query( $query ) {
	if ( function_exists( 'abh_is_movie_writeup_query' ) ) {
		return abh_is_movie_writeup_query( $query );
	}
	return abh_is_front_movies_query( $query );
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
		if ( ! abh_is_front_movies_query( $query ) ) {
			return;
		}
		$query->set( 'post_type', 'movie' );
		$query->set( 'post_status', 'publish' );
	}
);

/**
 * Regular post archives (category, tag, date, author, search, posts page):
 * 6 per page. Movie front and movie-category archives keep the Reading
 * setting (15).
 */
add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! $query instanceof WP_Query || is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( abh_is_front_movies_query( $query ) ) {
			return;
		}
		$is_posts_feed = $query->is_home()
			|| $query->is_category()
			|| $query->is_tag()
			|| $query->is_date()
			|| $query->is_author()
			|| $query->is_search();
		if ( ! $is_posts_feed ) {
			return;
		}
		$query->set( 'posts_per_page', 6 );
	}
);

add_filter(
	'posts_join',
	function ( $join, $query ) {
		if ( ! abh_home_is_writeup_query( $query ) ) {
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
		if ( ! abh_home_is_writeup_query( $query ) ) {
			return $where;
		}
		global $wpdb;
		$where .= $wpdb->prepare(
			" AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} abh_home_ed WHERE abh_home_ed.post_id = {$wpdb->posts}.ID AND abh_home_ed.meta_key = %s AND abh_home_ed.meta_value <> '' )",
			'abh_editorial'
		);
		$where .= $wpdb->prepare(
			" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} abh_home_hold WHERE abh_home_hold.post_id = {$wpdb->posts}.ID AND abh_home_hold.meta_key = %s AND CAST(abh_home_hold.meta_value AS UNSIGNED) > %d )",
			'abh_writeup_hold_until',
			time()
		);
		$where .= $wpdb->prepare(
			" AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} abh_home_draft WHERE abh_home_draft.post_id = {$wpdb->posts}.ID AND abh_home_draft.meta_key = %s AND abh_home_draft.meta_value = %s )",
			'abh_writeup_draft',
			'1'
		);
		return $where;
	},
	10,
	2
);

add_filter(
	'posts_orderby',
	function ( $orderby, $query ) {
		if ( ! abh_home_is_writeup_query( $query ) ) {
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
		if ( ! abh_home_is_writeup_query( $query ) ) {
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
		if ( ! abh_home_is_writeup_listing() || ! in_the_loop() ) {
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
		$editorial = function_exists( 'abh_movie_editorial' ) ? abh_movie_editorial( $post->ID, true ) : '';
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
		if ( ! abh_home_is_writeup_listing() || ! $post instanceof WP_Post || $post->post_type !== 'movie' ) {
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
		return function_exists( 'wp_date' ) ? wp_date( $format, $ts ) : date_i18n( $format, $ts );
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
		if ( ! abh_home_is_writeup_listing() || ! in_the_loop() || get_post_type() !== 'movie' ) {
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
		$html .= '<div class="entry-meta">' . esc_html( get_the_date( 'F j, Y' ) );
		// A writeup's card says how long its thread is, the way the rail and the
		// poster badges already do: the conversation is the reason to open one.
		$count = function_exists( 'abh_discuss_comment_count' ) ? abh_discuss_comment_count( get_the_ID() ) : (int) get_comments_number();
		$label = function_exists( 'abh_discuss_count_label' ) ? abh_discuss_count_label( $count ) : '';
		if ( $label !== '' ) {
			$html .= ' · <span class="abh-entry-comments">' . esc_html( $label ) . '</span>';
		}
		$html .= '</div>';
		return $html . $excerpt;
	},
	14
);

/**
 * Regular blog posts listing for the Blog page (not the front movie feed).
 */
function abh_blog_index_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'per_page' => 6,
		),
		$atts,
		'abh_blog_index'
	);
	$per_page = max( 1, min( 50, (int) $atts['per_page'] ) );
	$paged    = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	if ( isset( $_GET['pg'] ) ) {
		$paged = max( 1, (int) $_GET['pg'] );
	}
	$q = new WP_Query(
		array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $per_page,
			'paged'               => $paged,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => false,
		)
	);
	if ( ! $q->have_posts() ) {
		return '<p class="abh-blog-empty">No blog posts yet.</p>';
	}
	ob_start();
	echo '<div class="abh-blog-index">';
	while ( $q->have_posts() ) {
		$q->the_post();
		$title = get_the_title();
		$url   = get_permalink();
		$date  = get_the_date();
		$ex    = has_excerpt() ? get_the_excerpt() : wp_trim_words( wp_strip_all_tags( get_the_content( null, false ) ), 28, '…' );
		echo '<article class="abh-blog-card">';
		if ( has_post_thumbnail() ) {
			echo '<a class="abh-blog-thumb" href="' . esc_url( $url ) . '">';
			the_post_thumbnail( 'medium' );
			echo '</a>';
		}
		echo '<div class="abh-blog-body">';
		echo '<h2 class="entry-title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></h2>';
		echo '<div class="entry-meta">' . esc_html( $date ) . '</div>';
		if ( $ex !== '' ) {
			echo '<div class="abh-blog-excerpt">' . esc_html( $ex ) . '</div>';
		}
		echo '</div></article>';
	}
	wp_reset_postdata();
	if ( (int) $q->max_num_pages > 1 ) {
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( 'pg', '%#%' ) ),
				'format'    => '',
				'current'   => $paged,
				'total'     => (int) $q->max_num_pages,
				'type'      => 'list',
				'prev_text' => 'Previous',
				'next_text' => 'Next',
			)
		);
		if ( $links ) {
			echo '<nav class="abh-blog-pages" aria-label="Blog pages">' . $links . '</nav>';
		}
	}
	echo '</div>';
	echo '<style>
.abh-blog-index{display:flex;flex-direction:column;gap:1.25rem;margin:0 0 1.5rem;width:100%}
.abh-blog-card{display:grid;grid-template-columns:140px minmax(0,1fr);gap:1rem;align-items:start;width:100%}
.abh-blog-thumb img{display:block;width:140px;height:100px;object-fit:cover;border-radius:8px}
.abh-blog-body .entry-title{margin:0 0 .35rem;font-size:1.15rem;float:none!important;width:auto!important}
.abh-blog-body .entry-meta{margin:0 0 .5rem;color:#b99266;font-size:.9rem;font-weight:700}
.abh-blog-excerpt{margin:0;color:#304657;line-height:1.45}
.abh-blog-pages{margin:1.25rem 0 0}
.abh-blog-pages .page-numbers{display:flex;flex-wrap:wrap;gap:.4rem;justify-content:center;list-style:none;margin:0;padding:0}
.abh-blog-pages .page-numbers li{margin:0;list-style:none}
.abh-blog-pages a.page-numbers,.abh-blog-pages span.page-numbers{display:inline-block;padding:.4rem .75rem;border:1px solid #c5d0d6;border-radius:8px;text-decoration:none;color:#2a4657;background:#fff}
.abh-blog-pages span.current{background:#2a4657;border-color:#2a4657;color:#fff}
@media(max-width:640px){.abh-blog-card{grid-template-columns:1fr}.abh-blog-thumb img{width:100%;height:160px}}
</style>';
	return ob_get_clean();
}

add_shortcode( 'abh_blog_index', 'abh_blog_index_shortcode' );

/**
 * One writeup card for the ABH front page (not Magazinely's excerpt template).
 *
 * @param WP_Post|null $post Movie post.
 * @return string
 */
function abh_front_writeup_card( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return '';
	}
	$id    = (int) $post->ID;
	$title = get_the_title( $post );
	if ( $title === '' ) {
		$title = abh_movie_listing_title( $id );
	}
	$url = get_permalink( $post );
	$img = get_the_post_thumbnail( $id, 'large', array( 'alt' => $title ) );
	if ( $img === '' && function_exists( 'abh_movie_catalog_poster_url' ) ) {
		$poster = (string) abh_movie_catalog_poster_url( $id );
		if ( $poster !== '' ) {
			$img = '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" />';
		}
	}
	$date  = get_the_date( 'F j, Y', $post );
	$count = function_exists( 'abh_discuss_comment_count' ) ? abh_discuss_comment_count( $id ) : (int) get_comments_number( $id );
	$label = function_exists( 'abh_discuss_count_label' ) ? abh_discuss_count_label( $count ) : '';
	$ex    = '';
	if ( trim( (string) $post->post_excerpt ) !== '' ) {
		$ex = wp_trim_words( wp_strip_all_tags( (string) $post->post_excerpt ), 28, '…' );
	} elseif ( function_exists( 'abh_movie_editorial' ) ) {
		$editorial = abh_movie_editorial( $id, true );
		if ( $editorial !== '' ) {
			$ex = wp_trim_words( wp_strip_all_tags( $editorial ), 25, '…' );
		}
	}
	$classes = implode( ' ', get_post_class( 'abh-front-writeup', $id ) );
	$html    = '<article id="post-' . esc_attr( (string) $id ) . '" class="' . esc_attr( $classes ) . '">';
	$html .= '<a class="abh-front-writeup-media" href="' . esc_url( $url ) . '">';
	$html .= $img !== '' ? $img : '<span class="abh-front-writeup-ph" aria-hidden="true"></span>';
	$html .= '</a>';
	$html .= '<h2 class="entry-title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></h2>';
	$html .= '<div class="entry-meta">' . esc_html( $date );
	if ( $label !== '' ) {
		$html .= ' · <span class="abh-entry-comments">' . esc_html( $label ) . '</span>';
	}
	$html .= '</div>';
	if ( $ex !== '' ) {
		$html .= '<p class="abh-front-writeup-excerpt">' . esc_html( $ex ) . '</p>';
	}
	$html .= '</article>';
	return $html;
}

add_filter(
	'template_include',
	function ( $template ) {
		if ( ! function_exists( 'abh_is_front_movies_listing' ) || ! abh_is_front_movies_listing() ) {
			return $template;
		}
		$path = __DIR__ . '/templates/front.php';
		return file_exists( $path ) ? $path : $template;
	},
	40
);

add_filter(
	'body_class',
	function ( $classes ) {
		if ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() ) {
			$classes[] = 'abh-front-page';
		}
		return $classes;
	}
);

/**
 * Blog/archive feed layout:
 * - Category/archives/search: one post preview per row in the 2/3 column
 *   (child theme defaults to a 2-column flex grid; no Customizer toggle).
 * - Movie front page: keep Magazinely's full-width 3-column card grid.
 */
add_action(
	'wp_head',
	function () {
		echo '<style id="abh-blog-feed-layout">
.archive:not(.tax-movie_category) main,
.search-results main,
body.blog:not(.home) main{
	display:block;
}
.archive:not(.tax-movie_category) main article,
.search-results main article,
body.blog:not(.home) main article{
	flex:0 0 100%!important;
	max-width:100%!important;
	width:100%;
	float:none;
}
</style>';
		if ( ! abh_is_front_movies_listing() ) {
			return;
		}
		echo '<style id="abh-front-movie-grid">
.abh-front-page #page{display:block!important;}
.abh-front-page #primary,.abh-front-page .abh-front{width:100%!important;max-width:100%!important;float:none!important;}
.abh-front-page #secondary{display:none}
.abh-front-page.blog main.abh-front-main,
.abh-front-page main.abh-front-main{display:block!important;width:100%!important;max-width:100%!important;float:none!important;clear:both;}
.abh-front-page .abh-shelf.is-home,
.abh-front-page .abh-front-picks,
.abh-front-page .abh-front-writeups{display:block;width:100%!important;max-width:100%!important;flex:none!important;float:none!important;clear:both;}
.abh-front-page main.abh-front-main{overflow:visible!important;}
.abh-front-picks{position:relative;z-index:3;margin:0 0 1.25rem;padding-bottom:2.4rem;overflow:visible;}
.abh-front-picks .abh-library-wrap,.abh-front-picks .abh-mystuff-desk,.abh-front-picks .abh-taste{width:100%;max-width:100%;float:none;overflow:visible;}
.abh-front-picks .abh-taste{margin:0;}
.abh-front-picks .abh-icon-tip{z-index:90;}
.abh-front-writeups{position:relative;z-index:1;display:grid!important;grid-template-columns:repeat(4,minmax(0,1fr));gap:1.4rem 1.5%;margin:0 0 1.5rem;}
.abh-front-page.blog main article.abh-front-writeup,
.abh-front-writeup{display:flex!important;flex-direction:column;flex:none!important;min-width:0;margin:0!important;padding:0;float:none!important;width:auto!important;max-width:none!important;}
.abh-front-writeup-media{display:block;overflow:hidden;border-radius:8px;background:#14222b;}
.abh-front-writeup-media img,.abh-front-writeup-ph{display:block;width:100%!important;max-width:100%!important;height:auto!important;aspect-ratio:2/3;object-fit:cover;}
.abh-front-writeup-ph{min-height:8rem;background:#1a2a34;}
.abh-front-writeup .entry-title{margin:.7rem 0 .25rem;font-size:1.05rem;font-weight:700;line-height:1.3;float:none!important;width:auto!important;}
.abh-front-writeup .entry-title a{color:inherit;text-decoration:none;}
.abh-front-writeup .entry-meta{margin:0 0 .4rem;color:#b99266;font-size:.82rem;font-weight:700;}
.abh-front-writeup-excerpt{margin:0;font-size:.9rem;line-height:1.45;color:#304657;}
html[data-abh-theme="dark"] .abh-front-writeup .entry-title a{color:var(--abh-text,#eef4f8);}
html[data-abh-theme="dark"] .abh-front-writeup-excerpt{color:#9fb2bd;}
.abh-front-page .navigation.pagination{width:100%;float:none;clear:both;margin:0 0 1.5rem;}
@media screen and (max-width:900px){.abh-front-writeups{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media screen and (max-width:700px){.abh-front-writeups{grid-template-columns:1fr;}}
</style>';
	},
	40
);
