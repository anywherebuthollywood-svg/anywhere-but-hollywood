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

function abh_is_featured_writeups_query( $query ) {
	return $query instanceof WP_Query && (bool) $query->get( 'abh_featured_writeups' );
}

function abh_is_writeup_feed_query( $query ) {
	if ( abh_is_featured_writeups_query( $query ) ) {
		return true;
	}
	return abh_home_is_writeup_query( $query );
}

function abh_is_featured_listing() {
	return ! is_admin() && (int) get_query_var( 'abh_featured' ) === 1;
}

function abh_featured_page_per() {
	return 16;
}

function abh_home_trio_slot_limit() {
	return 8;
}

function abh_front_featured_strip_limit() {
	return abh_home_trio_slot_limit();
}

function abh_front_featured_strip_film_slots() {
	// Enough posters to fill the homepage row at the page max width.
	return 14;
}

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'abh_featured';
		return $vars;
	}
);

add_action(
	'init',
	function () {
		add_rewrite_rule( '^featured/?$', 'index.php?abh_featured=1', 'top' );
		add_rewrite_rule( '^featured/page/([0-9]+)/?$', 'index.php?abh_featured=1&paged=$matches[1]', 'top' );
		if ( get_option( 'abh_featured_rewrite' ) === '1' ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( 'abh_featured_rewrite', '1', false );
	},
	20
);

add_action(
	'parse_query',
	function ( $query ) {
		if ( ! $query instanceof WP_Query || is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( (int) $query->get( 'abh_featured' ) !== 1 ) {
			return;
		}
		$query->is_home     = false;
		$query->is_page     = false;
		$query->is_singular = false;
		$query->is_archive  = false;
		$query->is_404      = false;
		$query->set( 'post_type', 'movie' );
		$query->set( 'posts_per_page', 1 );
	}
);

add_filter(
	'pre_handle_404',
	function ( $handled, $wp_query ) {
		if ( $wp_query instanceof WP_Query && (int) $wp_query->get( 'abh_featured' ) === 1 ) {
			status_header( 200 );
			return true;
		}
		return $handled;
	},
	10,
	2
);

add_action(
	'template_redirect',
	function () {
		if ( ! function_exists( 'abh_is_front_movies_listing' ) || ! abh_is_front_movies_listing() || ! is_paged() ) {
			return;
		}
		$paged = max( 2, (int) get_query_var( 'paged' ) );
		$url   = trailingslashit( home_url( '/featured/' ) ) . 'page/' . $paged . '/';
		wp_safe_redirect( $url, 301 );
		exit;
	}
);

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( ! function_exists( 'abh_is_featured_listing' ) || ! abh_is_featured_listing() ) {
			return $parts;
		}
		$parts['title'] = __( 'Featured', 'abh' );
		return $parts;
	}
);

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
		$query->set( 'posts_per_page', 1 );
	}
);

/**
 * Regular post archives (category, tag, date, author, search, posts page):
 * 6 per page. Movie front is 16 (4×4 Featured grid). Movie-category
 * archives keep the Reading setting (15) for the 3-column layout.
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
		if ( ! abh_is_writeup_feed_query( $query ) ) {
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
		if ( ! abh_is_writeup_feed_query( $query ) ) {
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
		if ( ! abh_is_writeup_feed_query( $query ) ) {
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
		if ( ! abh_is_writeup_feed_query( $query ) ) {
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
 * Newest Someday Stack / Watched posters on the front page, above the writeup grid.
 */
function abh_home_recent_stack_limit() {
	return abh_home_trio_slot_limit();
}

function abh_home_recent_stack_film_slots() {
	// Enough to fill a catalog column at the page max width. Extras wrap out of sight.
	return 16;
}

function abh_home_recent_strip_is_saw( $shelf ) {
	return $shelf === 'saw' || $shelf === 'watched';
}

function abh_home_recent_strip_query( $shelf = 'someday', $user_id = 0 ) {
	$empty = array(
		'items' => array(),
		'total' => 0,
	);
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return $empty;
	}
	$saw = abh_home_recent_strip_is_saw( $shelf );
	$q   = abh_library_query(
		array(
			'user_id'  => $user_id,
			'watched'  => $saw ? '1' : 'unwatched',
			'sort'     => $saw ? 'updated' : 'recent',
			'page'     => 1,
			'per_page' => abh_home_recent_stack_film_slots() + 1,
		)
	);
	return array(
		'items' => isset( $q['items'] ) && is_array( $q['items'] ) ? $q['items'] : array(),
		'total' => isset( $q['total'] ) ? (int) $q['total'] : 0,
	);
}

function abh_home_recent_stack_query( $user_id = 0 ) {
	return abh_home_recent_strip_query( 'someday', $user_id );
}

function abh_home_recent_stack_items( $user_id = 0 ) {
	$q = abh_home_recent_stack_query( $user_id );
	return $q['items'];
}

function abh_home_recent_stack_someday_url() {
	if ( function_exists( 'abh_library_someday_url' ) ) {
		return abh_library_someday_url();
	}
	return home_url( '/library/?unwatched=1' );
}

function abh_home_recent_strip_list_url( $shelf = 'someday' ) {
	if ( $shelf === 'calendar' ) {
		if ( function_exists( 'abh_library_calendar_month_url' ) ) {
			return abh_library_calendar_month_url( wp_date( 'Y-m' ) );
		}
		return home_url( '/library/?view=viewings' );
	}
	if ( abh_home_recent_strip_is_saw( $shelf ) ) {
		if ( function_exists( 'abh_library_full_list_url' ) ) {
			return abh_library_full_list_url( 'watched' );
		}
		return home_url( '/library/?watched=1' );
	}
	return abh_home_recent_stack_someday_url();
}

function abh_home_calendar_cell_row( $row ) {
	if ( ! is_array( $row ) ) {
		return array();
	}
	return array(
		'id'            => isset( $row['library_id'] ) ? (int) $row['library_id'] : ( isset( $row['id'] ) ? (int) $row['id'] : 0 ),
		'tmdb_id'       => isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '',
		'title'         => isset( $row['title'] ) ? (string) $row['title'] : '',
		'year'          => isset( $row['year'] ) ? (string) $row['year'] : '',
		'poster'        => isset( $row['poster'] ) ? (string) $row['poster'] : '',
		'permalink'     => isset( $row['permalink'] ) ? (string) $row['permalink'] : '',
		'movie_post_id' => isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0,
		'watched_at'    => isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '',
	);
}

function abh_home_calendar_date_parts( $raw ) {
	$date = function_exists( 'abh_library_sanitize_watched_at' )
		? abh_library_sanitize_watched_at( $raw )
		: trim( (string) $raw );
	if ( $date === '' ) {
		return array();
	}
	if ( preg_match( '/^\d{4}$/', $date ) ) {
		return array(
			'line' => $date,
			'mon'  => '',
			'day'  => $date,
		);
	}
	if ( preg_match( '/^(\d{4})-(\d{2})$/', $date ) ) {
		$ts = strtotime( $date . '-01 12:00:00' );
		if ( ! $ts ) {
			return array();
		}
		return array(
			'line' => date_i18n( 'M Y', $ts ),
			'mon'  => date_i18n( 'M', $ts ),
			'day'  => date_i18n( 'Y', $ts ),
		);
	}
	$ts = strtotime( $date . ' 12:00:00' );
	if ( ! $ts ) {
		return array();
	}
	return array(
		'line' => date_i18n( 'M j', $ts ),
		'mon'  => date_i18n( 'M', $ts ),
		'day'  => date_i18n( 'j', $ts ),
	);
}

function abh_home_calendar_date_overlay_markup( $raw ) {
	$parts = abh_home_calendar_date_parts( $raw );
	if ( ! $parts ) {
		return '';
	}
	$html  = '<span class="abh-home-recent-date" aria-hidden="true">';
	if ( $parts['mon'] !== '' ) {
		$html .= '<span class="abh-home-recent-date-mon">' . esc_html( $parts['mon'] ) . '</span>';
	}
	$html .= '<span class="abh-home-recent-date-day">' . esc_html( $parts['day'] ) . '</span>';
	$html .= '</span>';
	return $html;
}

function abh_home_calendar_fetch_dated_rows( $user_id, $sort, $limit, $today ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$limit   = max( 1, (int) $limit );
	if ( $user_id < 1 || ! function_exists( 'abh_library_table' ) || ! function_exists( 'abh_library_viewings_table' ) ) {
		return array();
	}
	if ( function_exists( 'abh_library_table_ready' ) && ! abh_library_table_ready() ) {
		return array();
	}
	if ( function_exists( 'abh_library_viewings_table_ready' ) && ! abh_library_viewings_table_ready() ) {
		return array();
	}
	$vtable = abh_library_viewings_table();
	$ltable = abh_library_table();
	$order  = $sort === 'date-up' ? 'v.watched_at ASC, v.id ASC' : 'v.watched_at DESC, v.id DESC';
	$sql    = "SELECT v.watched_at, v.created_at AS viewing_created_at, l.id AS library_id, l.tmdb_id, l.movie_post_id, l.watched
		FROM {$vtable} v
		INNER JOIN {$ltable} l ON l.id = v.library_id
		WHERE l.user_id = %d
			AND v.watched_at IS NOT NULL AND v.watched_at <> '' AND v.watched_at <> '0000-00-00'";
	$vals = array( $user_id );
	if ( $sort === 'date-up' ) {
		$sql   .= ' AND v.watched_at >= %s';
		$vals[] = $today;
	}
	$sql   .= ' ORDER BY ' . $order . ' LIMIT %d';
	$vals[] = $limit;
	$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $vals ), ARRAY_A );
	return is_array( $rows ) ? $rows : array();
}

function abh_home_calendar_dated_total( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_table' ) || ! function_exists( 'abh_library_viewings_table' ) ) {
		return 0;
	}
	$vtable = abh_library_viewings_table();
	$ltable = abh_library_table();
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$vtable} v INNER JOIN {$ltable} l ON l.id = v.library_id
			WHERE l.user_id = %d AND v.watched_at IS NOT NULL AND v.watched_at <> '' AND v.watched_at <> '0000-00-00'",
			$user_id
		)
	);
}

function abh_home_calendar_strip_query( $user_id = 0 ) {
	$empty = array(
		'items' => array(),
		'total' => 0,
		'mode'  => 'upcoming',
	);
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 ) {
		return $empty;
	}
	$slots  = abh_home_recent_stack_film_slots() + 1;
	$today  = wp_date( 'Y-m-d' );
	$key_of = static function ( $row ) {
		$id   = isset( $row['id'] ) ? (string) (int) $row['id'] : '0';
		$at   = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		return $id . '|' . $at . '|' . $tmdb;
	};
	$up_rows   = abh_home_calendar_fetch_dated_rows( $user_id, 'date-up', $slots, $today );
	$down_rows = abh_home_calendar_fetch_dated_rows( $user_id, 'date-down', $slots, $today );
	$raw       = array();
	$have      = array();
	$sched_n   = 0;
	foreach ( $up_rows as $row ) {
		$at = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		if ( $at === '' || $at < $today ) {
			continue;
		}
		if ( function_exists( 'abh_library_viewing_is_scheduled_row' ) && ! abh_library_viewing_is_scheduled_row( $row ) ) {
			continue;
		}
		$k = $key_of(
			array(
				'id'         => isset( $row['library_id'] ) ? (int) $row['library_id'] : 0,
				'watched_at' => $at,
				'tmdb_id'    => isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '',
			)
		);
		if ( isset( $have[ $k ] ) ) {
			continue;
		}
		$have[ $k ] = true;
		$raw[]      = $row;
		$sched_n++;
	}
	foreach ( $down_rows as $row ) {
		if ( count( $raw ) >= $slots ) {
			break;
		}
		$at = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		if ( $at === '' ) {
			continue;
		}
		$k = $key_of(
			array(
				'id'         => isset( $row['library_id'] ) ? (int) $row['library_id'] : 0,
				'watched_at' => $at,
				'tmdb_id'    => isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '',
			)
		);
		if ( isset( $have[ $k ] ) ) {
			continue;
		}
		$have[ $k ] = true;
		$raw[]      = $row;
	}
	$post_ids = array();
	foreach ( $raw as $row ) {
		$pid = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		if ( $pid > 0 ) {
			$post_ids[] = $pid;
		}
	}
	if ( $post_ids && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( array_values( array_unique( $post_ids ) ), false, true );
	}
	$items = array();
	foreach ( $raw as $row ) {
		if ( function_exists( 'abh_library_movie_display' ) ) {
			$display = abh_library_movie_display( isset( $row['tmdb_id'] ) ? $row['tmdb_id'] : '', isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0 );
			$row['title']         = isset( $display['title'] ) ? $display['title'] : '';
			$row['year']          = isset( $display['year'] ) ? $display['year'] : '';
			$row['poster']        = isset( $display['poster'] ) ? $display['poster'] : '';
			$row['permalink']     = isset( $display['permalink'] ) ? $display['permalink'] : '';
			$row['movie_post_id'] = isset( $display['post_id'] ) ? (int) $display['post_id'] : ( isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0 );
		}
		$items[] = abh_home_calendar_cell_row( $row );
	}
	$total = abh_home_calendar_dated_total( $user_id );
	if ( $total < count( $items ) ) {
		$total = count( $items );
	}
	return array(
		'items' => $items,
		'total' => $total,
		'mode'  => $sched_n ? 'upcoming' : 'recent',
	);
}

function abh_home_recent_stack_cell_markup( $row, $shelf = 'someday' ) {
	if ( ! is_array( $row ) ) {
		return '';
	}
	$title = trim( isset( $row['title'] ) ? (string) $row['title'] : '' );
	if ( $title === '' ) {
		$title = __( 'Movie', 'abh' );
	}
	$year = trim( isset( $row['year'] ) ? (string) $row['year'] : '' );
	$href = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( $row ) : '';
	if ( $href === '' && function_exists( 'abh_library_entry_url' ) && ! empty( $row['id'] ) ) {
		$href = abh_library_entry_url( $row['id'] );
	}
	if ( $href === '' ) {
		$href = abh_home_recent_strip_list_url( $shelf );
	}
	$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
	$tmdb   = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$entry  = isset( $row['id'] ) ? (int) $row['id'] : 0;
	$label  = $title;
	if ( $year !== '' ) {
		$label .= ' (' . $year . ')';
	}
	$sample = ! is_user_logged_in();
	$cls    = 'abh-home-recent-cell';
	$extra  = ' data-tmdb="' . esc_attr( $tmdb ) . '" data-entry-id="' . esc_attr( (string) $entry ) . '"';
	$date_html = '';
	if ( $shelf === 'calendar' ) {
		$raw       = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		$date_html = abh_home_calendar_date_overlay_markup( $raw );
		$parts     = abh_home_calendar_date_parts( $raw );
		if ( $date_html ) {
			$cls .= ' is-cal-date';
			if ( ! empty( $parts['line'] ) ) {
				$label .= ' · ' . $parts['line'];
			}
		}
	}
	if ( $sample ) {
		$cls   .= ' abh-login-gate';
		$href   = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
		$extra .= ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	}
	if ( $poster !== '' ) {
		$media = '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />';
	} else {
		$media = '<span class="abh-home-recent-ph" aria-hidden="true">' . esc_html( $title ) . '</span>';
	}
	$movie_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	if ( $movie_id < 1 && $tmdb !== '' && function_exists( 'abh_library_resolve_movie_post_id' ) ) {
		$movie_id = (int) abh_library_resolve_movie_post_id( $tmdb );
	}
	if ( $movie_id < 1 && $tmdb !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$movie_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
	}
	$hover = $shelf !== 'calendar' && $tmdb !== '' && function_exists( 'abh_catalog_hover_poster_inner_markup' );
	$inner = $hover
		? abh_catalog_hover_poster_inner_markup( $movie_id, $href, $label, $media, 'abh-home-recent-poster-link poster-link', $tmdb )
		: '';
	if ( $inner === '' ) {
		$html  = '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"' . $extra . '>';
		$html .= '<span class="abh-home-recent-poster">' . $media . $date_html . '</span></a>';
		return $html;
	}
	$html  = '<div class="' . esc_attr( $cls . ' has-hover-actions' ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '" data-movie-id="' . esc_attr( (string) $movie_id ) . '"' . $extra;
	$html .= function_exists( 'abh_catalog_hover_host_attrs' ) ? abh_catalog_hover_host_attrs( $tmdb ) : '';
	$html .= '>';
	$html .= '<div class="abh-home-recent-poster abh-library-tile-poster">';
	$html .= $inner . $date_html;
	$html .= '</div></div>';
	return $html;
}

function abh_home_recent_stack_empty_markup() {
	return '<span class="abh-home-recent-cell is-empty" aria-hidden="true"><span class="abh-home-recent-poster"></span></span>';
}

function abh_home_recent_strip_pad_cells_html( $html, $filled ) {
	$slots = abh_home_recent_stack_film_slots();
	$have  = max( 0, (int) $filled );
	for ( $i = $have; $i < $slots; $i++ ) {
		$html .= abh_home_recent_stack_empty_markup();
	}
	return $html;
}

function abh_home_recent_row_poster_media( $row ) {
	if ( ! is_array( $row ) ) {
		return '';
	}
	$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
	$title  = trim( isset( $row['title'] ) ? (string) $row['title'] : '' );
	if ( $title === '' ) {
		$title = __( 'Movie', 'abh' );
	}
	if ( $poster !== '' ) {
		return '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />';
	}
	return '<span class="abh-home-recent-ph" aria-hidden="true">' . esc_html( $title ) . '</span>';
}

function abh_home_featured_poster_media( $post ) {
	$post = get_post( $post );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return '';
	}
	$id    = (int) $post->ID;
	$title = get_the_title( $post );
	if ( $title === '' ) {
		$title = abh_movie_listing_title( $id );
	}
	if ( $title === '' ) {
		$title = __( 'Movie', 'abh' );
	}
	$img = get_the_post_thumbnail( $id, 'medium', array( 'alt' => '' ) );
	if ( $img === '' && function_exists( 'abh_movie_catalog_poster_url' ) ) {
		$poster = (string) abh_movie_catalog_poster_url( $id );
		if ( $poster !== '' ) {
			$img = '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />';
		}
	}
	return $img !== '' ? $img : '<span class="abh-home-recent-ph" aria-hidden="true">' . esc_html( $title ) . '</span>';
}

function abh_home_recent_more_cell_markup( $url, $label, $aria, $media = '', $total = 0, $aria_tpl = '' ) {
	$cls  = 'abh-home-recent-cell is-more' . ( $media !== '' ? ' has-poster' : '' );
	$html = '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $aria ) . '" data-abh-overflow-total="' . esc_attr( (string) (int) $total ) . '" data-abh-overflow-aria="' . esc_attr( $aria_tpl ) . '">';
	if ( $media !== '' ) {
		$html .= '<span class="abh-home-recent-poster" aria-hidden="true">' . $media . '</span>';
	}
	$html .= '<span class="abh-home-recent-more-face">' . esc_html( $label ) . '</span>';
	$html .= '</a>';
	return $html;
}

function abh_home_recent_stack_more_markup( $rest, $shelf = 'someday', $media = '', $total = 0 ) {
	$rest = (int) $rest;
	if ( $rest < 1 ) {
		return '';
	}
	$url      = abh_home_recent_strip_list_url( $shelf );
	$label    = '+' . number_format_i18n( $rest );
	if ( $shelf === 'calendar' ) {
		$aria_tpl = __( '%s more on the calendar', 'abh' );
	} elseif ( abh_home_recent_strip_is_saw( $shelf ) ) {
		$aria_tpl = __( '%s more in Saw it', 'abh' );
	} else {
		$aria_tpl = __( '%s more in Someday Stack', 'abh' );
	}
	$aria     = sprintf( $aria_tpl, $label );
	return abh_home_recent_more_cell_markup( $url, $label, $aria, $media, $total, $aria_tpl );
}

function abh_home_recent_strip_parts( $shelf = 'someday', $user_id = 0 ) {
	$empty = array(
		'row'  => '',
		'more' => '',
	);
	if ( ! is_user_logged_in() && function_exists( 'abh_shelf_guest_home_pack' ) ) {
		$pack = abh_shelf_guest_home_pack();
		if ( $shelf === 'calendar' ) {
			$key = 'calendar';
			if ( empty( $pack['calendar'] ) || ! is_array( $pack['calendar'] ) ) {
				$key = 'saw';
			}
		} else {
			$key = abh_home_recent_strip_is_saw( $shelf ) ? 'saw' : 'someday';
		}
		$items = isset( $pack[ $key ] ) && is_array( $pack[ $key ] ) ? $pack[ $key ] : array();
		$html  = '';
		$n     = 0;
		foreach ( $items as $row ) {
			if ( $shelf === 'calendar' && is_array( $row ) && empty( $row['watched_at'] ) ) {
				$row['watched_at'] = wp_date( 'Y-m-d', time() + ( DAY_IN_SECONDS * ( $n - 2 ) ) );
			}
			$html .= abh_home_recent_stack_cell_markup( $row, $shelf );
			$n++;
		}
		$empty['row']  = abh_home_recent_strip_pad_cells_html( $html, count( $items ) );
		$empty['mode'] = 'upcoming';
		return $empty;
	}
	if ( $shelf === 'calendar' ) {
		$q      = abh_home_calendar_strip_query( $user_id );
		$items  = isset( $q['items'] ) && is_array( $q['items'] ) ? $q['items'] : array();
		$slots  = abh_home_recent_stack_film_slots();
		$shown  = array_slice( $items, 0, $slots );
		$extra  = count( $items ) > $slots ? $items[ $slots ] : null;
		$html   = '';
		foreach ( $shown as $row ) {
			$html .= abh_home_recent_stack_cell_markup( $row, 'calendar' );
		}
		$total = isset( $q['total'] ) ? (int) $q['total'] : count( $items );
		$rest  = max( 0, $total - count( $shown ) );
		$media = is_array( $extra ) ? abh_home_recent_row_poster_media( $extra ) : '';
		return array(
			'row'  => abh_home_recent_strip_pad_cells_html( $html, count( $shown ) ),
			'more' => abh_home_recent_stack_more_markup( $rest, 'calendar', $media, $total ),
			'mode' => isset( $q['mode'] ) ? (string) $q['mode'] : 'upcoming',
		);
	}
	$q      = abh_home_recent_strip_query( $shelf, $user_id );
	$items  = isset( $q['items'] ) && is_array( $q['items'] ) ? $q['items'] : array();
	$slots  = abh_home_recent_stack_film_slots();
	$shown  = array_slice( $items, 0, $slots );
	$extra  = count( $items ) > $slots ? $items[ $slots ] : null;
	$html   = '';
	foreach ( $shown as $row ) {
		$html .= abh_home_recent_stack_cell_markup( $row, $shelf );
	}
	$total = (int) $q['total'];
	$rest  = max( 0, $total - count( $shown ) );
	$media = is_array( $extra ) ? abh_home_recent_row_poster_media( $extra ) : '';
	return array(
		'row'  => abh_home_recent_strip_pad_cells_html( $html, count( $shown ) ),
		'more' => abh_home_recent_stack_more_markup( $rest, $shelf, $media, $total ),
	);
}

function abh_home_recent_strip_cells_html( $shelf = 'someday', $user_id = 0 ) {
	$parts = abh_home_recent_strip_parts( $shelf, $user_id );
	return $parts['row'] . $parts['more'];
}

function abh_home_recent_stack_cells_html( $user_id = 0 ) {
	return abh_home_recent_strip_cells_html( 'someday', $user_id );
}

function abh_home_recent_saw_cells_html( $user_id = 0 ) {
	return abh_home_recent_strip_cells_html( 'saw', $user_id );
}

function abh_home_recent_cal_cells_html( $user_id = 0 ) {
	return abh_home_recent_strip_cells_html( 'calendar', $user_id );
}

function abh_front_featured_list_url() {
	return home_url( '/featured/' );
}

function abh_featured_listing_count() {
	static $n = null;
	if ( $n !== null ) {
		return $n;
	}
	$q = abh_featured_writeups_query(
		array(
			'posts_per_page' => 1,
			'paged'          => 1,
		)
	);
	$n = ( $q instanceof WP_Query ) ? (int) $q->found_posts : 0;
	return $n;
}

function abh_featured_writeups_query( $args = array() ) {
	$per   = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : abh_featured_page_per();
	$paged = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
	return new WP_Query(
		array(
			'post_type'           => 'movie',
			'post_status'         => 'publish',
			'posts_per_page'      => max( 1, $per ),
			'paged'               => $paged,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => ! empty( $args['no_found_rows'] ),
			'abh_featured_writeups' => true,
		)
	);
}

function abh_home_featured_cell_markup( $post ) {
	$post = get_post( $post );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return '';
	}
	$id    = (int) $post->ID;
	$title = get_the_title( $post );
	if ( $title === '' ) {
		$title = abh_movie_listing_title( $id );
	}
	if ( $title === '' ) {
		$title = __( 'Movie', 'abh' );
	}
	$url = get_permalink( $post );
	$img = get_the_post_thumbnail( $id, 'medium', array( 'alt' => '' ) );
	if ( $img === '' && function_exists( 'abh_movie_catalog_poster_url' ) ) {
		$poster = (string) abh_movie_catalog_poster_url( $id );
		if ( $poster !== '' ) {
			$img = '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />';
		}
	}
	$media = $img !== '' ? $img : '<span class="abh-home-recent-ph" aria-hidden="true">' . esc_html( $title ) . '</span>';
	$tmdb  = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) (int) abh_tmdb_id_from_movie( $id ) : '';
	if ( $tmdb === '0' ) {
		$tmdb = '';
	}
	$inner = ( $tmdb !== '' && function_exists( 'abh_catalog_hover_poster_inner_markup' ) )
		? abh_catalog_hover_poster_inner_markup( $id, $url, $title, $media, 'abh-home-recent-poster-link poster-link', $tmdb )
		: '';
	if ( $inner === '' ) {
		$html  = '<a class="abh-home-recent-cell" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $title ) . '" title="' . esc_attr( $title ) . '">';
		$html .= '<span class="abh-home-recent-poster">' . $media . '</span></a>';
		return $html;
	}
	$html  = '<div class="abh-home-recent-cell has-hover-actions" aria-label="' . esc_attr( $title ) . '" title="' . esc_attr( $title ) . '" data-movie-id="' . esc_attr( (string) $id ) . '"';
	$html .= function_exists( 'abh_catalog_hover_host_attrs' ) ? abh_catalog_hover_host_attrs( $tmdb ) : ' data-tmdb="' . esc_attr( $tmdb ) . '"';
	$html .= '>';
	$html .= '<div class="abh-home-recent-poster abh-library-tile-poster">';
	$html .= $inner;
	$html .= '</div></div>';
	return $html;
}

function abh_home_featured_more_markup( $rest, $media = '', $total = 0 ) {
	$rest = (int) $rest;
	if ( $rest < 1 ) {
		return '';
	}
	$url      = abh_front_featured_list_url();
	$label    = '+' . number_format_i18n( $rest );
	$aria_tpl = __( '%s more in Featured', 'abh' );
	$aria     = sprintf( $aria_tpl, $label );
	return abh_home_recent_more_cell_markup( $url, $label, $aria, $media, $total, $aria_tpl );
}

function abh_home_featured_strip_markup() {
	$slots = abh_front_featured_strip_film_slots();
	$q     = abh_featured_writeups_query(
		array(
			'posts_per_page' => $slots + 1,
			'paged'          => 1,
		)
	);
	if ( ! $q->have_posts() ) {
		return '';
	}
	$id    = 'abh-front-featured-label';
	$title = __( 'Featured', 'abh' );
	$url   = abh_front_featured_list_url();
	$html  = '<section class="abh-front-featured" aria-labelledby="' . esc_attr( $id ) . '">';
	$html .= abh_front_section_label_html( $id, $title, $url, false, '', '', (int) $q->found_posts );
	$row   = '<div class="abh-home-featured-strip">';
	$row  .= '<div class="abh-home-recent-row abh-home-featured-row">';
	$shown = 0;
	$extra = null;
	while ( $q->have_posts() ) {
		$q->the_post();
		$post = get_post();
		if ( $shown < $slots ) {
			$row .= abh_home_featured_cell_markup( $post );
			$shown++;
		} else {
			$extra = $post;
		}
	}
	wp_reset_postdata();
	$rest  = max( 0, (int) $q->found_posts - $shown );
	$media = $extra ? abh_home_featured_poster_media( $extra ) : '';
	$row  .= abh_home_featured_more_markup( $rest, $media, (int) $q->found_posts );
	$row  .= '</div></div>';
	$html .= abh_home_row_board( $url, $title, $row );
	$html .= '</section>';
	return $html;
}

function abh_featured_index_markup() {
	$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	$q     = abh_featured_writeups_query(
		array(
			'posts_per_page' => abh_featured_page_per(),
			'paged'          => $paged,
		)
	);
	$id    = 'abh-front-featured-label';
	$html  = '<section class="abh-featured-index" aria-labelledby="' . esc_attr( $id ) . '">';
	$html .= abh_front_section_label_html( $id, __( 'Featured', 'abh' ), abh_front_featured_list_url(), false, 'featured' );
	if ( ! $q->have_posts() ) {
		$html .= '<p class="abh-featured-empty">' . esc_html__( 'No featured writeups yet.', 'abh' ) . '</p>';
		$html .= '</section>';
		return $html;
	}
	$html .= '<div class="abh-front-writeups abh-featured-writeups">';
	while ( $q->have_posts() ) {
		$q->the_post();
		$html .= abh_front_writeup_card( get_post() );
	}
	wp_reset_postdata();
	$html .= '</div>';
	if ( (int) $q->max_num_pages > 1 ) {
		$links = paginate_links(
			array(
				'base'      => trailingslashit( home_url( '/featured/' ) ) . 'page/%#%/',
				'format'    => '',
				'current'   => $paged,
				'total'     => (int) $q->max_num_pages,
				'type'      => 'list',
				'prev_text' => __( 'Previous', 'abh' ),
				'next_text' => __( 'Next', 'abh' ),
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-featured-pages" aria-label="' . esc_attr__( 'Featured pages', 'abh' ) . '">' . $links . '</nav>';
		}
	}
	$html .= '</section>';
	return $html;
}

/**
 * Gold homepage section bar. A URL makes the title a link; $open_picks makes
 * it the same control that opens the Picks modal.
 */
function abh_front_section_label_css() {
	$loop = function_exists( 'abh_library_loop_head_css' ) ? abh_library_loop_head_css() : '';
	return $loop . <<<'CSS'
h2.abh-front-section-label{
  display:flex;
  align-items:center;
  float:none;
  clear:both;
  box-sizing:border-box;
  width:100%;
  max-width:100%;
  min-height:0;
  height:auto;
  margin:0;
  padding:0 16px 14px;
  color:#9aa8b3!important;
  font-family:"DM Sans",system-ui,sans-serif;
  font-size:15px;
  font-weight:600;
  letter-spacing:0;
  text-transform:none;
  line-height:1.2;
  white-space:nowrap;
  background:transparent;
  border:0;
  border-radius:0;
  box-shadow:none;
}
.abh-front-page .abh-front-featured > h2.abh-front-section-label,
.abh-front-page .abh-home-recent-stack > h2.abh-front-section-label,
.abh-front-page .abh-home-recent-saw > h2.abh-front-section-label,
.abh-front-page .abh-home-services > h2.abh-front-section-label,
.abh-front-page .abh-home-pinboard > h2.abh-front-section-label{
  margin-top:14px;
  padding:8px 0;
  border-top:1px solid rgba(255,255,255,.06);
}
.abh-front-page .abh-home-trio > .abh-front-featured > h2.abh-front-section-label,
.abh-front-page .abh-home-trio > .abh-home-recent-stack > h2.abh-front-section-label,
.abh-front-page .abh-home-trio > .abh-home-recent-saw > h2.abh-front-section-label{
  margin-top:0;
  padding:6px 0 10px;
  border-top:0;
}
@media (max-width:640px){
.abh-front-page .abh-front-featured > h2.abh-front-section-label,
.abh-front-page .abh-home-recent-stack > h2.abh-front-section-label,
.abh-front-page .abh-home-recent-saw > h2.abh-front-section-label,
.abh-front-page .abh-home-services > h2.abh-front-section-label,
.abh-front-page .abh-home-pinboard > h2.abh-front-section-label{
  margin-top:2px;
  padding:2px 0 4px;
}
.abh-front-page .abh-front-featured > h2.abh-front-section-label{
  margin-top:0;
  padding-top:0;
}
}
.abh-front-page .abh-shelf.is-home.is-picks > h2.abh-front-section-label{
  margin-top:0;
  border-top:none;
}
h2.abh-front-section-label .abh-front-section-link{
  display:flex;
  align-items:center;
  box-sizing:border-box;
  width:100%;
  height:100%;
  margin:0;
  padding:0;
  color:inherit!important;
  font:inherit;
  letter-spacing:inherit;
  text-transform:inherit;
  text-align:left;
  text-decoration:none;
  background:transparent;
  border:0;
  cursor:pointer;
}
h2.abh-front-section-label:hover .abh-front-section-link,
h2.abh-front-section-label .abh-front-section-link:hover,
h2.abh-front-section-label .abh-front-section-link:focus-visible{
  color:#F4C15A!important;
  outline:none;
}
html[data-abh-theme="dark"] h2.abh-front-section-label{
  color:#9aa8b3!important;
  background:transparent;
}
.abh-front-section-tally{font-weight:500;opacity:.72;font-size:.88em;}
CSS;
}

function abh_front_section_label_html( $id, $title, $href = '', $open_picks = false, $loop_current = '', $picks_mode = '', $tally = null ) {
	$loop_current = sanitize_key( (string) $loop_current );
	$picks_mode   = sanitize_key( (string) $picks_mode );
	if ( $picks_mode === '' ) {
		$picks_mode = ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() )
			? 'inactive'
			: 'link';
	}
	// 'front' is the homepage Picks row: Picks is already the page, so the
	// nav item is inactive. 'inactive' alone is the Picks modal.
	$nav_picks = ( $picks_mode === 'front' ) ? 'inactive' : $picks_mode;
	$copy      = esc_html( $title );
	if ( $tally !== null ) {
		$copy .= '<span class="abh-front-section-tally"> (' . esc_html( number_format_i18n( (int) $tally ) ) . ')</span>';
	}
	if ( $loop_current !== '' && function_exists( 'abh_loop_nav_markup' ) ) {
		$guest_loop = ! is_user_logged_in()
			&& (
				$loop_current === 'picks'
				|| $loop_current === 'featured'
				|| $loop_current === 'articles'
				|| ( function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() )
				|| ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() )
			);
		$nav        = abh_loop_nav_markup(
			array(
				'class'   => 'abh-header-loop-nav abh-library-loop-nav',
				'current' => $loop_current,
				'picks'   => $nav_picks,
				'guest'   => $guest_loop,
			)
		);
		if ( $nav !== '' ) {
			$html  = '<div class="abh-front-section-label abh-library-loop-head">';
			$html .= '<h2 id="' . esc_attr( $id ) . '" class="abh-front-section-title">';
			if ( $open_picks ) {
				$html .= '<button type="button" class="abh-front-section-link" data-abh-open-picks="1">' . $copy . '</button>';
			} elseif ( is_string( $href ) && $href !== '' ) {
				$html .= '<a class="abh-front-section-link" href="' . esc_url( $href ) . '">' . $copy . '</a>';
			} else {
				$html .= $copy;
			}
			$html .= '</h2>';
			$html .= $nav;
			$html .= '</div>';
			return $html;
		}
	}
	$html = '<h2 id="' . esc_attr( $id ) . '" class="abh-front-section-label">';
	if ( $open_picks ) {
		$html .= '<button type="button" class="abh-front-section-link" data-abh-open-picks="1">';
		$html .= $copy;
		$html .= '</button>';
	} elseif ( is_string( $href ) && $href !== '' ) {
		$html .= '<a class="abh-front-section-link" href="' . esc_url( $href ) . '">';
		$html .= $copy;
		$html .= '</a>';
	} else {
		$html .= $copy;
	}
	$html .= '</h2>';
	return $html;
}

function abh_home_row_board( $url, $label, $inner, $hit_class = 'abh-home-row-hit', $hit_attrs = '' ) {
	$html  = '<div class="abh-home-row-board">';
	$html .= '<a class="' . esc_attr( $hit_class ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '"' . $hit_attrs . '></a>';
	$html .= $inner;
	$html .= '</div>';
	return $html;
}

function abh_home_empty_copy_html( $url, $before, $cta, $after = '' ) {
	$html  = '<p class="abh-home-empty-copy"><span>';
	$html .= esc_html( $before );
	if ( $cta !== '' ) {
		$html .= ' <a class="abh-home-empty-cta" href="' . esc_url( $url ) . '">' . esc_html( $cta ) . '</a>';
	}
	if ( $after !== '' ) {
		$html .= ' ' . esc_html( $after );
	}
	$html .= '</span></p>';
	return $html;
}

function abh_home_recent_strip_markup( $shelf = 'someday', $user_id = 0 ) {
	$saw   = abh_home_recent_strip_is_saw( $shelf );
	$cells = abh_home_recent_strip_cells_html( $shelf, $user_id );
	$class = $saw ? 'abh-home-recent-saw' : 'abh-home-recent-stack';
	$id    = $saw ? 'abh-home-saw-label' : 'abh-home-recent-label';
	$title = $saw ? __( 'Saw it', 'abh' ) : __( 'Someday Stack', 'abh' );
	$url   = abh_home_recent_strip_list_url( $shelf );
	$tally = null;
	if ( is_user_logged_in() && function_exists( 'abh_library_list_counts' ) ) {
		$counts = abh_library_list_counts();
		$tally  = $saw
			? ( isset( $counts['watched'] ) ? (int) $counts['watched'] : 0 )
			: ( isset( $counts['unwatched'] ) ? (int) $counts['unwatched'] : 0 );
	}
	$html  = '<section class="' . esc_attr( $class ) . ( is_user_logged_in() ? '' : ' is-sample' ) . '" aria-labelledby="' . esc_attr( $id ) . '">';
	$html .= abh_front_section_label_html( $id, $title, $url, false, '', '', $tally );
	$inner = '<div class="abh-home-recent-row">' . $cells . '</div>';
	if ( ! is_user_logged_in() ) {
		$join  = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
		$note  = $saw
			? __( 'Films you have already watched.', 'abh' )
			: __( 'Films you mean to watch.', 'abh' );
		$after = $saw
			? __( 'to keep them here.', 'abh' )
			: __( 'to start a stack.', 'abh' );
		$inner  = '<div class="abh-home-recent-sample">' . $inner;
		$inner .= abh_home_empty_copy_html( $join, $note, __( 'Join free', 'abh' ), $after );
		$inner .= '</div>';
	}
	$html .= abh_home_row_board( $url, $title, $inner );
	$html .= '</section>';
	return $html;
}

function abh_home_recent_stack_markup( $user_id = 0 ) {
	return abh_home_recent_strip_markup( 'someday', $user_id );
}

function abh_home_recent_saw_markup( $user_id = 0 ) {
	return abh_home_recent_strip_markup( 'saw', $user_id );
}

function abh_home_trio_markup( $user_id = 0 ) {
	$featured = function_exists( 'abh_home_featured_strip_markup' ) ? abh_home_featured_strip_markup() : '';
	$someday  = abh_home_recent_stack_markup( $user_id );
	$saw      = abh_home_recent_saw_markup( $user_id );
	if ( $featured === '' && $someday === '' && $saw === '' ) {
		return '';
	}
	return '<div class="abh-home-trio">' . $featured . $someday . $saw . '</div>';
}

/**
 * Gold editorial tabs. Featured and Articles are page destinations; Picks
 * opens the member modal instead of reloading the homepage.
 *
 * @param string $current picks, featured, or articles.
 */
function abh_discovery_tabs_markup( $current = 'picks' ) {
	$current = sanitize_key( (string) $current );
	$feat_n  = function_exists( 'abh_featured_listing_count' ) ? (int) abh_featured_listing_count() : 0;
	$arts    = function_exists( 'abh_articles_url' ) ? abh_articles_url() : home_url( '/articles/' );
	$feat    = function_exists( 'abh_front_featured_list_url' ) ? abh_front_featured_list_url() : home_url( '/featured/' );
	$tabs    = array(
		'picks'    => array( home_url( '/' ), __( 'Picks', 'abh' ), null ),
		'featured' => array( $feat, __( 'Featured', 'abh' ), $feat_n ),
		'articles' => array( $arts, __( 'Articles', 'abh' ), null ),
	);
	$html = '<nav class="abh-discovery-tabs" aria-label="' . esc_attr__( 'Discover', 'abh' ) . '">';
	foreach ( $tabs as $key => $tab ) {
		$on    = ( $current === $key );
		$count = '';
		if ( $tab[2] !== null ) {
			$count = ' <span class="abh-discovery-tabs__count">(' . esc_html( number_format_i18n( (int) $tab[2] ) ) . ')</span>';
		}
		$href  = $tab[0];
		$extra = '';
		if ( $key === 'picks' && is_user_logged_in() ) {
			$href  = '#abh-picks-modal';
			$extra = ' data-abh-open-picks="1" aria-haspopup="dialog"';
		}
		$html .= '<a class="abh-discovery-tabs__tab' . ( $on ? ' is-active' : '' ) . '" href="' . esc_url( $href ) . '"' . ( $on ? ' aria-current="page"' : '' ) . $extra . '>' . esc_html( $tab[1] ) . $count . '</a>';
	}
	$html .= '</nav>';
	return $html;
}

/**
 * Divider plus the compact personal summary under editorial content.
 */
function abh_home_editorial_close_markup() {
	$html  = '<hr class="abh-editorial-personal-divider" />';
	$html .= '<section class="abh-home-mystuff" aria-labelledby="abh-home-mystuff-label">';
	$html .= '<h2 id="abh-home-mystuff-label" class="abh-front-section-label abh-home-mystuff-label">' . esc_html__( 'My stuff', 'abh' ) . '</h2>';
	$html .= abh_home_catalog_markup();
	$html .= function_exists( 'abh_home_pinboard_markup' ) ? abh_home_pinboard_markup() : '';
	$html .= '</section>';
	return $html;
}

/**
 * Someday and Saw it as a glance, with links out to the full shelves.
 */
function abh_home_catalog_markup() {
	$guest   = ! is_user_logged_in();
	$soon = function_exists( 'abh_home_recent_strip_list_url' ) ? abh_home_recent_strip_list_url( 'someday' ) : home_url( '/library/?unwatched=1' );
	$saw  = function_exists( 'abh_home_recent_strip_list_url' ) ? abh_home_recent_strip_list_url( 'saw' ) : home_url( '/library/?watched=1' );
	$join = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
	$gate = '';
	if ( $guest ) {
		$soon = $join;
		$saw  = $join;
		$gate = ' abh-login-gate" data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	}
	$cal = function_exists( 'abh_home_recent_strip_list_url' ) ? abh_home_recent_strip_list_url( 'calendar' ) : home_url( '/library/?view=viewings' );
	if ( $guest ) {
		$cal = $join;
	}
	$counts = ( ! $guest && function_exists( 'abh_library_list_counts' ) ) ? abh_library_list_counts() : array();
	$col = static function ( $class, $label, $href, $sub, $shelf ) use ( $guest, $gate, $counts ) {
		$parts = abh_home_recent_strip_parts( $shelf );
		if ( $shelf === 'calendar' && isset( $parts['mode'] ) && $parts['mode'] === 'recent' ) {
			$sub = __( 'Latest dates', 'abh' );
		}
		$cls   = 'abh-my-catalog__col-label' . ( $guest ? $gate : '"' );
		$tally = '';
		if ( ! $guest ) {
			$key = ( $shelf === 'saw' ) ? 'watched' : ( ( $shelf === 'calendar' ) ? 'calendar' : 'unwatched' );
			$n   = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
			$tally = ' <span class="abh-front-section-tally">(' . esc_html( number_format_i18n( $n ) ) . ')</span>';
		}
		$html  = '<div class="abh-my-catalog__col ' . esc_attr( $class ) . ( $guest ? ' is-sample' : '' ) . '">';
		$html .= '<div class="abh-my-catalog__col-head">';
		$html .= '<a class="' . $cls . ' href="' . esc_url( $href ) . '">' . esc_html( $label ) . $tally . '</a>';
		$html .= '</div>';
		$html .= '<div class="abh-my-catalog__strip">';
		$html .= '<div class="abh-home-recent-row">' . $parts['row'] . $parts['more'] . '</div>';
		$html .= '</div>';
		$html .= '<p class="abh-my-catalog__sub">' . esc_html( $sub ) . '</p>';
		$html .= '</div>';
		return $html;
	};
	$html  = '<section class="abh-my-catalog' . ( $guest ? ' is-sample' : '' ) . '" aria-label="' . esc_attr__( 'Library', 'abh' ) . '">';
	$html .= '<div class="abh-my-catalog__cols">';
	$html .= $col(
		'abh-home-recent-stack',
		__( 'Someday Stack', 'abh' ),
		$soon,
		__( 'Recently added', 'abh' ),
		'someday'
	);
	$html .= $col(
		'abh-home-recent-saw',
		__( 'Saw it', 'abh' ),
		$saw,
		__( 'Recently watched', 'abh' ),
		'saw'
	);
	$html .= $col(
		'abh-home-recent-cal',
		__( 'Calendar', 'abh' ),
		$cal,
		__( 'Coming up', 'abh' ),
		'calendar'
	);
	$html .= '</div></section>';
	return $html;
}

function abh_home_pinboard_has_placed( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! function_exists( 'abh_profile_collage_for_user' ) ) {
		return false;
	}
	foreach ( (array) abh_profile_collage_for_user( $user_id, false ) as $pin ) {
		if ( is_array( $pin ) && ! empty( $pin['placed'] ) ) {
			return true;
		}
	}
	return false;
}

function abh_home_pinboard_empty_html( $url = '' ) {
	if ( $url === '' ) {
		$url = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	}
	$inner  = '<div class="abh-home-pinboard-empty">';
	$inner .= '<span class="abh-home-pinboard-frame" aria-hidden="true"></span>';
	$inner .= abh_home_empty_copy_html(
		$url,
		__( 'Stills from films you save land here.', 'abh' ),
		__( 'Open Pinboard', 'abh' ),
		__( 'to arrange them.', 'abh' )
	);
	$inner .= '</div>';
	return abh_home_row_board( $url, __( 'Open Pinboard', 'abh' ), $inner, 'abh-home-row-hit abh-home-pinboard-hit' );
}

function abh_home_guest_pinboard_html() {
	$pack = function_exists( 'abh_shelf_guest_home_pack' ) ? abh_shelf_guest_home_pack() : array();
	$pins = isset( $pack['pins'] ) && is_array( $pack['pins'] ) ? $pack['pins'] : array();
	$join = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
	if ( count( $pins ) < 1 || ! function_exists( 'abh_profile_collage_pin_html' ) ) {
		return abh_home_pinboard_empty_html( $join );
	}
	$board_h = isset( $pack['board_h'] ) ? (float) $pack['board_h'] : 38.049;
	$view_h  = function_exists( 'abh_profile_collage_cover_h_pct' ) ? (float) abh_profile_collage_cover_h_pct() : $board_h;
	$inner   = '<div class="abh-home-pinboard-sample">';
	$inner  .= '<section class="abh-profile-collage-wrap" aria-label="' . esc_attr__( 'Sample pinboard', 'abh' ) . '" style="--abh-frame-y:0;--abh-board-h:' . esc_attr( (string) $board_h ) . ';--abh-view-h:' . esc_attr( (string) $view_h ) . '">';
	$inner  .= '<div class="abh-profile-collage">';
	foreach ( $pins as $pin ) {
		if ( ! is_array( $pin ) ) {
			continue;
		}
		$inner .= abh_profile_collage_pin_html( $pin, false );
	}
	$inner .= '</div></section>';
	$inner .= abh_home_empty_copy_html(
		$join,
		__( 'An editable collection of stills from films you pick.', 'abh' ),
		__( 'Join free', 'abh' ),
		__( 'to arrange them.', 'abh' )
	);
	$inner .= '</div>';
	$attrs  = ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	return abh_home_row_board( $join, __( 'Join free', 'abh' ), $inner, 'abh-home-row-hit abh-home-pinboard-hit abh-login-gate', $attrs );
}

function abh_home_pinboard_body_html( $user_id = 0 ) {
	if ( ! is_user_logged_in() ) {
		return abh_home_guest_pinboard_html();
	}
	if ( ! function_exists( 'abh_profile_collage_markup' ) ) {
		return '';
	}
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$user = get_userdata( $user_id );
	if ( ! ( $user instanceof WP_User ) ) {
		return '';
	}
	$url = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	if ( ! abh_home_pinboard_has_placed( $user_id ) ) {
		return abh_home_pinboard_empty_html( $url );
	}
	$board = abh_profile_collage_markup( $user, false );
	if ( $board === '' ) {
		return abh_home_pinboard_empty_html( $url );
	}
	return abh_home_row_board( $url, __( 'Open Pinboard', 'abh' ), $board, 'abh-home-row-hit abh-home-pinboard-hit' );
}

function abh_home_recent_ajax_payload() {
	$out = array();
	if ( function_exists( 'abh_home_recent_stack_cells_html' ) ) {
		$out['recent_html'] = abh_home_recent_stack_cells_html();
	}
	if ( function_exists( 'abh_home_recent_saw_cells_html' ) ) {
		$out['saw_html'] = abh_home_recent_saw_cells_html();
	}
	if ( function_exists( 'abh_home_recent_cal_cells_html' ) ) {
		$out['calendar_html'] = abh_home_recent_cal_cells_html();
	}
	if ( function_exists( 'abh_home_pinboard_body_html' ) ) {
		$out['pinboard_html'] = abh_home_pinboard_body_html();
	}
	return $out;
}

function abh_home_pinboard_markup( $user_id = 0 ) {
	if ( ! function_exists( 'abh_home_pinboard_body_html' ) ) {
		return '';
	}
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$url  = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	$html = '<section class="abh-home-pinboard' . ( is_user_logged_in() ? '' : ' is-sample' ) . '" aria-labelledby="abh-home-pinboard-label">';
	$html .= abh_front_section_label_html( 'abh-home-pinboard-label', __( 'Pinboard', 'abh' ), $url );
	$html .= abh_home_pinboard_body_html( $user_id );
	$html .= '</section>';
	return $html;
}

function abh_home_services_chip_html( $row, $sample = false ) {
	if ( ! is_array( $row ) ) {
		return '';
	}
	$id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
	$name = isset( $row['name'] ) ? (string) $row['name'] : '';
	if ( $id < 1 || $name === '' ) {
		return '';
	}
	$html  = '<span class="abh-home-services-chip' . ( $sample ? ' is-sample' : '' ) . '" data-id="' . esc_attr( (string) $id ) . '">';
	if ( ! empty( $row['logo'] ) ) {
		$html .= '<img class="abh-home-services-logo" src="' . esc_url( $row['logo'] ) . '" alt="" width="22" height="22" loading="lazy" />';
	}
	$html .= '<span class="abh-home-services-name">' . esc_html( $name ) . '</span>';
	$html .= '</span>';
	return $html;
}

function abh_home_services_sample_rows() {
	$country = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$catalog = function_exists( 'abh_member_services_catalog' ) ? abh_member_services_catalog( $country, array() ) : array();
	$out     = array();
	foreach ( (array) $catalog as $row ) {
		if ( ! is_array( $row ) || ! empty( $row['addon'] ) ) {
			continue;
		}
		$id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$name = isset( $row['name'] ) ? (string) $row['name'] : '';
		if ( $id < 1 || $name === '' || preg_match( '/justwatch|\bstore\b/i', $name ) ) {
			continue;
		}
		$out[] = $row;
		if ( count( $out ) >= 8 ) {
			break;
		}
	}
	return $out;
}

function abh_home_services_list_html( $rows, $sample = false ) {
	$html = '<div class="abh-home-services-list' . ( $sample ? ' is-sample' : '' ) . '">';
	foreach ( (array) $rows as $row ) {
		$html .= abh_home_services_chip_html( $row, $sample );
	}
	$html .= '</div>';
	return $html;
}

function abh_home_services_body_html( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$url  = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : home_url( '/library/?services=1' );
	$rows = function_exists( 'abh_member_services_selected_rows' ) ? abh_member_services_selected_rows( $user_id ) : array();
	$label = __( 'Streaming services', 'abh' );
	if ( $rows ) {
		return abh_home_row_board( $url, $label, abh_home_services_list_html( $rows ) );
	}
	$country = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : '';
	$place   = ( $country !== '' && function_exists( 'abh_offers_country_name' ) ) ? abh_offers_country_name( $country ) : '';
	$before  = $place !== ''
		? sprintf(
			/* translators: %s: country name */
			__( 'Tell us which services you have in %s. We will remember these.', 'abh' ),
			$place
		)
		: __( 'Tell us which services you have. We will remember these.', 'abh' );
	$inner = '<div class="abh-home-services-empty">';
	if ( ! is_user_logged_in() ) {
		$samples = abh_home_services_sample_rows();
		if ( $samples ) {
			$inner .= abh_home_services_list_html( $samples, true );
		}
	}
	$inner .= abh_home_empty_copy_html( $url, $before, __( 'Choose your services', 'abh' ) );
	$inner .= '</div>';
	return abh_home_row_board( $url, $label, $inner );
}

function abh_home_services_markup( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$url   = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : home_url( '/library/?services=1' );
	$html  = '<section class="abh-home-services' . ( is_user_logged_in() ? '' : ' is-sample' ) . '" aria-labelledby="abh-home-services-label">';
	$html .= abh_front_section_label_html( 'abh-home-services-label', __( 'Streaming services', 'abh' ), $url );
	$html .= abh_home_services_body_html( $user_id );
	$html .= '</section>';
	return $html;
}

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
	$media   = $img !== '' ? $img : '<span class="abh-front-writeup-ph" aria-hidden="true"></span>';
	$tmdb    = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) (int) abh_tmdb_id_from_movie( $id ) : '';
	if ( $tmdb === '0' ) {
		$tmdb = '';
	}
	$inner = ( $tmdb !== '' && function_exists( 'abh_catalog_hover_poster_inner_markup' ) )
		? abh_catalog_hover_poster_inner_markup( $id, $url, $title, $media, 'abh-front-writeup-media poster-link', $tmdb )
		: '';
	if ( $inner !== '' ) {
		$html .= '<div class="abh-front-writeup-media-wrap has-hover-actions" data-movie-id="' . esc_attr( (string) $id ) . '"';
		$html .= function_exists( 'abh_catalog_hover_host_attrs' ) ? abh_catalog_hover_host_attrs( $tmdb ) : ' data-tmdb="' . esc_attr( $tmdb ) . '"';
		$html .= '>';
		$html .= '<div class="abh-library-tile-poster">';
		$html .= $inner;
		$html .= '<svg class="abh-movie-frame-bump" aria-hidden="true" focusable="false" viewBox="0 0 162 50"><rect class="abh-movie-frame-bump-gap" x="1" y="0" width="160" height="3"></rect><path fill="none" stroke="rgba(201,140,40,.5)" stroke-width="1" stroke-linejoin="round" d="M 0.5 0.5 V 31.5 A 18 18 0 0 0 18.5 49.5 H 143.5 A 18 18 0 0 0 161.5 31.5 V 0.5"></path></svg>';
		$html .= '</div></div>';
	} else {
		$html .= '<a class="abh-front-writeup-media" href="' . esc_url( $url ) . '">' . $media . '</a>';
	}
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
		if ( function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() ) {
			$path = __DIR__ . '/templates/featured.php';
			return file_exists( $path ) ? $path : $template;
		}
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
		if ( function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() ) {
			$classes[] = 'abh-featured-page';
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
		if ( ! abh_is_front_movies_listing() && ! ( function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() ) && ! ( function_exists( 'abh_article_post_type' ) && is_post_type_archive( abh_article_post_type() ) ) ) {
			return;
		}
		echo '<style id="abh-front-movie-grid">
html,body.abh-front-page,body.abh-featured-page,body.abh-articles-page{overflow-x:clip;}
.abh-front-page #page,.abh-front-page #page.site,
.abh-featured-page #page,.abh-featured-page #page.site,
.abh-articles-page #page,.abh-articles-page #page.site{display:block!important;margin-top:0!important;margin-left:auto;margin-right:auto;overflow-x:clip;width:100%;max-width:75rem;box-sizing:border-box;}
.abh-front-page #primary,.abh-front-page .abh-front{width:100%!important;max-width:100%!important;float:none!important;margin-top:20px!important;padding-top:18px!important;}
.abh-featured-page #primary,.abh-featured-page .abh-featured-primary{padding-bottom:18px!important;}
.abh-articles-page #secondary{display:none!important;}
.abh-articles-page #primary,.abh-articles-page .abh-articles-primary{width:100%!important;max-width:100%!important;flex:none!important;float:none!important;margin-top:20px!important;padding-top:18px!important;padding-bottom:18px!important;}
.abh-articles-page .abh-front-main{display:block!important;width:100%!important;max-width:100%!important;float:none!important;clear:both;padding-top:0!important;}
.abh-articles-page .abh-home-mystuff,.abh-articles-page .abh-my-catalog,.abh-articles-page .abh-editorial-personal-divider,.abh-articles-page .abh-home-trio,.abh-articles-page .abh-home-recent-stack,.abh-articles-page .abh-home-recent-saw,.abh-articles-page .abh-home-recent-cal{display:none!important;}
.abh-front-page #secondary{display:none}
.abh-front-page.blog main.abh-front-main,
.abh-front-page main.abh-front-main{display:block!important;width:100%!important;max-width:100%!important;float:none!important;clear:both;}
.abh-front-page .abh-shelf.is-home,
.abh-front-page .abh-home-trio,
.abh-front-page .abh-home-recent-stack,
.abh-front-page .abh-home-recent-saw,
.abh-front-page .abh-home-services,
.abh-front-page .abh-home-pinboard,
.abh-front-page .abh-front-featured,
.abh-front-page .abh-front-editors,
.abh-front-page .abh-featured-index,
.abh-front-page .abh-front-writeups{width:100%!important;max-width:100%!important;flex:none!important;float:none!important;clear:both;}
.abh-front-page .abh-shelf.is-home{display:block;}
.abh-front-page main.abh-front-main{overflow-x:clip!important;overflow-y:visible!important;}
.abh-front-page .abh-home-trio,
.abh-front-page .abh-home-recent-stack,
.abh-front-page .abh-home-recent-saw,
.abh-front-page .abh-home-services,
.abh-front-page .abh-home-pinboard,
.abh-front-page .abh-front-featured,
.abh-front-page .abh-front-editors,
.abh-front-page .abh-featured-index{display:block!important;}
.abh-front-page .abh-home-trio{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px 20px;padding:0 16px 8px;box-sizing:border-box;}
.abh-home-trio .abh-front-featured,
.abh-home-trio .abh-home-recent-stack,
.abh-home-trio .abh-home-recent-saw{min-width:0;margin:0;padding:0;}
.abh-home-recent-stack,
.abh-home-recent-saw,
.abh-home-services,
.abh-home-pinboard,
.abh-front-featured,
.abh-front-editors,
.abh-featured-index{position:relative;z-index:1;margin:0;padding:0 16px;box-sizing:border-box;}
.abh-featured-index > .abh-library-loop-head{padding:4px 0 8px;}
.abh-featured-index .abh-library-loop-nav{padding:0!important;background:transparent!important;border-bottom:1px solid #1a2332;}
.abh-front-page .abh-front-editors{padding:0 16px 1.1rem;margin:2px 0 .4rem;z-index:1;}
.abh-front-page .abh-home-pinboard,
.abh-featured-index{margin-bottom:22px;}
.abh-home-recent-stack[hidden],
.abh-home-recent-saw[hidden],
.abh-home-services[hidden],
.abh-home-pinboard[hidden]{display:none!important;}
.abh-home-services-list{display:flex;flex-wrap:wrap;align-items:flex-start;gap:.45rem .5rem;margin:0;padding:0 6px 8px 2px;}
.abh-home-services-chip{display:inline-flex;align-items:center;gap:.38rem;margin:0;padding:.28rem .55rem .28rem .4rem;border-radius:999px;background:#F4C15A;border:1px solid #F4C15A;color:#182533!important;font-size:.78rem;font-weight:600;line-height:1.2;white-space:nowrap;max-width:100%;box-sizing:border-box;}
html[data-abh-theme="dark"] .abh-home-services-chip,html[data-abh-theme="dark"] .abh-home-services-chip span,html[data-abh-theme="dark"] .abh-home-services-chip .abh-home-services-name{color:#182533!important;}
.abh-home-services-logo{display:block;width:22px;height:22px;flex:0 0 22px;border-radius:5px;object-fit:cover;background:#0c151c;}
.abh-home-services-empty{display:block;width:100%;}
.abh-home-services.is-sample .abh-home-services-logo,
.abh-home-services.is-sample .abh-home-services-name{filter:blur(2px) brightness(.55);}
.abh-home-empty-copy{margin:0;padding:4px 6px 12px 2px;font-size:.92rem;line-height:1.45;font-weight:500;color:#9fb2bd;}
.abh-home-empty-cta{color:#F4C15A;text-decoration:underline;text-underline-offset:2px;pointer-events:auto;}
.abh-home-empty-cta:hover,.abh-home-empty-cta:focus-visible{color:#fff;outline:none;}
.abh-home-pinboard-empty .abh-home-empty-copy{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;flex-wrap:wrap;margin:0;padding:1.1rem 1.4rem;text-align:center;box-sizing:border-box;}
.abh-home-row-board,.abh-home-pinboard-board{position:relative;display:block;width:100%;cursor:pointer;}
.abh-home-row-hit,.abh-home-pinboard-hit{position:absolute;inset:0;z-index:2;border-radius:16px;color:inherit;text-decoration:none;}
.abh-home-row-board > .abh-home-recent-row,
.abh-home-row-board > .abh-home-recent-sample{position:relative;z-index:3;pointer-events:none;}
.abh-home-row-board > .abh-home-services-list,
.abh-home-row-board > .abh-home-services-empty,
.abh-home-row-board > .abh-home-pinboard-empty{position:relative;z-index:1;pointer-events:none;}
.abh-home-row-board .abh-home-recent-cell:not(.is-empty){position:relative;z-index:3;pointer-events:auto;}
.abh-home-pinboard .abh-profile-collage-wrap{position:relative;z-index:1;width:100%;max-width:none;margin:0;aspect-ratio:100/var(--abh-view-h,38.049);border-radius:16px;overflow:hidden;background:#162129;cursor:pointer;}
.abh-home-pinboard .abh-profile-collage-wrap,.abh-home-pinboard .abh-profile-collage{pointer-events:none;}
.abh-home-pinboard .abh-profile-collage{position:absolute;left:0;top:0;width:100%;max-width:none;height:auto;aspect-ratio:100/var(--abh-board-h,38.049);border:0;border-radius:0;background:transparent;overflow:visible;transform:translateY(calc(var(--abh-frame-y, 0) * -1%));}
.abh-home-pinboard .abh-profile-pin{position:absolute;aspect-ratio:2/3;touch-action:none;user-select:none;pointer-events:none;}
.abh-home-pinboard .abh-profile-pin.is-still{aspect-ratio:16/9;}
.abh-home-pinboard .abh-profile-pin-face,.abh-home-pinboard .abh-profile-pin-face img{display:block;width:100%;height:100%;object-fit:cover;border-radius:4px;color:inherit;text-decoration:none;box-shadow:none;}
.abh-home-recent-stack.is-sample .abh-home-row-hit,
.abh-home-recent-saw.is-sample .abh-home-row-hit,
.abh-home-recent-cal.is-sample .abh-home-row-hit{pointer-events:none;}
.abh-home-recent-stack.is-sample .abh-home-recent-cell:not(.is-empty) .abh-home-recent-poster img,
.abh-home-recent-stack.is-sample .abh-home-recent-cell:not(.is-empty) .abh-home-recent-ph,
.abh-home-recent-saw.is-sample .abh-home-recent-cell:not(.is-empty) .abh-home-recent-poster img,
.abh-home-recent-saw.is-sample .abh-home-recent-cell:not(.is-empty) .abh-home-recent-ph,
.abh-home-recent-cal.is-sample .abh-home-recent-cell:not(.is-empty) .abh-home-recent-poster img,
.abh-home-recent-cal.is-sample .abh-home-recent-cell:not(.is-empty) .abh-home-recent-ph{filter:blur(2px) brightness(.55);}
.abh-home-recent-sample{position:relative;}
.abh-home-recent-stack.is-sample .abh-home-recent-sample::after,
.abh-home-recent-saw.is-sample .abh-home-recent-sample::after,
.abh-home-recent-cal.is-sample .abh-home-recent-sample::after{content:"";position:absolute;inset:0;z-index:4;background:rgba(12,20,28,.38);pointer-events:none;border-radius:8px;}
.abh-home-recent-stack.is-sample .abh-home-empty-copy,
.abh-home-recent-saw.is-sample .abh-home-empty-copy,
.abh-home-recent-cal.is-sample .abh-home-empty-copy{position:absolute;inset:0;z-index:5;display:flex;align-items:center;justify-content:center;flex-wrap:wrap;margin:0;padding:1rem 1.2rem;text-align:center;box-sizing:border-box;pointer-events:none;color:#eef4f8;}
.abh-home-recent-stack.is-sample .abh-home-empty-cta,
.abh-home-recent-saw.is-sample .abh-home-empty-cta,
.abh-home-recent-cal.is-sample .abh-home-empty-cta{pointer-events:none;}
.abh-home-pinboard.is-sample .abh-profile-collage-wrap{z-index:1;cursor:pointer;}
.abh-home-pinboard.is-sample .abh-profile-pin,.abh-home-pinboard.is-sample .abh-profile-pin-face{pointer-events:none;cursor:pointer;}
.abh-home-pinboard.is-sample .abh-profile-pin-face img{filter:blur(2px) brightness(.55);}
.abh-home-pinboard-sample{position:relative;}
.abh-home-pinboard-sample .abh-profile-collage-wrap::after{content:"";position:absolute;inset:0;z-index:2;background:rgba(12,20,28,.38);pointer-events:none;}
.abh-home-pinboard-sample .abh-home-empty-copy{position:absolute;inset:0;z-index:3;display:flex;align-items:center;justify-content:center;flex-wrap:wrap;margin:0;padding:1.1rem 1.4rem;text-align:center;box-sizing:border-box;pointer-events:none;color:#eef4f8;}
.abh-home-pinboard.is-sample .abh-home-empty-cta{pointer-events:none;}
.abh-home-pinboard .abh-profile-frame,.abh-home-pinboard .abh-profile-board-resize,.abh-home-pinboard .abh-profile-pin-tools,.abh-home-pinboard .abh-profile-pin-resize{display:none;}
' . ( function_exists( 'abh_front_section_label_css' ) ? abh_front_section_label_css() : '' ) . '
.abh-front-featured{position:relative;z-index:1;margin:0;}
.abh-home-recent-row,
.abh-front-writeups{
  display:grid!important;
  grid-template-columns:repeat(12,minmax(0,1fr));
  column-gap:12px;
}
.abh-home-trio .abh-home-recent-row,
.abh-home-trio .abh-home-featured-row{
  grid-template-columns:repeat(2,minmax(0,1fr))!important;
  gap:8px;
}
.abh-featured-writeups{grid-template-columns:repeat(4,minmax(0,1fr))!important;}
.abh-home-recent-row{gap:12px;}
.abh-home-recent-cell{display:block;min-width:0;color:inherit;text-decoration:none;}
.abh-home-recent-cell.has-hover-actions{position:relative;}
.abh-home-recent-poster-link{display:block;color:inherit;text-decoration:none;}
.abh-home-recent-poster{display:block;overflow:hidden;border-radius:6px;background:#14222b;}
.abh-home-recent-cell.has-hover-actions .abh-home-recent-poster{overflow:visible;position:relative;}
.abh-home-recent-cell.has-hover-actions .abh-home-recent-poster-link{display:block;position:relative;width:100%;aspect-ratio:2/3;overflow:hidden;border-radius:6px;background:#14222b;}
.abh-home-recent-cell.has-hover-actions .abh-home-recent-poster-link img,
.abh-home-recent-cell.has-hover-actions .abh-home-recent-poster-link .abh-home-recent-ph{width:100%;height:100%;aspect-ratio:auto;object-fit:cover;}
.abh-front-writeup-media-wrap.has-hover-actions{position:relative;display:block;overflow:visible;}
.abh-front-writeup-media-wrap.has-hover-actions .abh-library-tile-poster{position:relative;overflow:visible;border-radius:8px;}
.abh-front-writeup-media-wrap.has-hover-actions .abh-front-writeup-media{display:block;position:relative;width:100%;aspect-ratio:2/3;overflow:hidden;}
' . ( function_exists( 'abh_hover_poster_chrome_css' ) ? abh_hover_poster_chrome_css( array( '.abh-home-recent-cell.has-hover-actions', '.abh-front-writeup-media-wrap.has-hover-actions' ) ) : '' ) . '
.abh-home-recent-poster img,.abh-home-recent-ph{display:block;width:100%;height:auto;aspect-ratio:2/3;object-fit:cover;}
.abh-home-recent-cell.is-empty{pointer-events:none;}
.abh-home-recent-cell.is-empty .abh-home-recent-poster{aspect-ratio:2/3;box-sizing:border-box;background:var(--abh-card,#1b2a34);border:1px solid rgba(201,140,40,.28);}
.abh-home-pinboard-empty{display:block;position:relative;color:inherit;text-decoration:none;}
.abh-home-pinboard-frame{display:block;width:100%;aspect-ratio:100/38.049;border-radius:16px;box-sizing:border-box;background:#162129;border:1px solid rgba(201,140,40,.35);}
.abh-home-row-board:hover .abh-home-pinboard-frame,
.abh-home-pinboard-empty:hover .abh-home-pinboard-frame,
.abh-home-row-board:focus-within .abh-home-pinboard-frame{border-color:#F4C15A;outline:none;}
.abh-home-recent-ph{display:flex;align-items:center;justify-content:center;padding:.4rem;box-sizing:border-box;background:#1a2a34;color:#9fb2bd;font-size:.68rem;font-weight:700;text-align:center;}
.abh-home-recent-cell.is-more{position:relative;display:block;aspect-ratio:2/3;overflow:hidden;z-index:4;box-sizing:border-box;}
.abh-home-recent-cell.is-more .abh-home-recent-poster{display:block;width:100%;height:100%;}
.abh-home-recent-cell.is-more .abh-home-recent-poster img,.abh-home-recent-cell.is-more .abh-home-recent-ph{width:100%;height:100%;object-fit:cover;filter:brightness(.22) saturate(.7);}
.abh-home-recent-more-face{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;width:auto;height:auto;margin:0;border-radius:6px;background:#eef2f4;border:1px solid #d7e0e6;font-size:1rem;font-weight:800;letter-spacing:.02em;color:#2A4657;pointer-events:none;}
.abh-home-recent-cell.is-more.has-poster .abh-home-recent-more-face{background:rgba(8,14,22,.58);border-color:rgba(244,193,90,.45);color:#F4C15A;}
.abh-home-recent-cell.is-more:hover .abh-home-recent-more-face,
.abh-home-recent-cell.is-more:focus-visible .abh-home-recent-more-face{border-color:#C98C28;color:#C98C28;outline:none;}
.abh-home-recent-cell.is-more.has-poster:hover .abh-home-recent-more-face,
.abh-home-recent-cell.is-more.has-poster:focus-visible .abh-home-recent-more-face{border-color:#F4C15A;color:#F4C15A;background:rgba(8,14,22,.32);}
html[data-abh-theme="dark"] .abh-home-recent-more-face{background:var(--abh-card,#1b2a34);border-color:rgba(201,140,40,.35);color:var(--abh-gold,#C98C28);}
html[data-abh-theme="dark"] .abh-home-recent-cell.is-more.has-poster .abh-home-recent-more-face{background:rgba(8,14,22,.58);border-color:rgba(244,193,90,.45);color:#F4C15A;}
html[data-abh-theme="dark"] .abh-home-recent-cell.is-more:hover .abh-home-recent-more-face,
html[data-abh-theme="dark"] .abh-home-recent-cell.is-more:focus-visible .abh-home-recent-more-face{border-color:#F4C15A;color:#F4C15A;}
.abh-front-writeups{position:relative;z-index:1;row-gap:1.4rem;margin:0;}
.abh-front-page.blog main article.abh-front-writeup,
.abh-front-writeup{display:flex!important;flex-direction:column;flex:none!important;grid-column:span 3;min-width:0;margin:0!important;padding:0;float:none!important;width:auto!important;max-width:none!important;}
.abh-featured-writeups .abh-front-writeup{grid-column:auto;}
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
.abh-featured-pages{display:block;width:100%;clear:both;margin:1.25rem 0 0;padding:0;float:none;}
html[data-abh-theme="dark"] .abh-featured-pages > .page-numbers,
.abh-featured-pages > .page-numbers{display:flex;flex-wrap:wrap;gap:.4rem;justify-content:center;align-items:center;list-style:none;margin:0;padding:0;background:transparent!important;border:0!important;box-shadow:none!important;color:inherit!important;}
.abh-featured-pages .page-numbers li{margin:0;padding:0;list-style:none;background:transparent!important;border:0!important;}
html[data-abh-theme="dark"] .abh-featured-pages a.page-numbers,
.abh-featured-pages a.page-numbers{display:inline-block;padding:.4rem .75rem;border:1px solid rgba(201,140,40,.35)!important;border-radius:8px;text-decoration:none;color:#eef4f8!important;background:transparent!important;line-height:1.2;}
.abh-featured-pages a.page-numbers:hover,.abh-featured-pages a.page-numbers:focus-visible{border-color:#F4C15A!important;color:#F4C15A!important;outline:none;background:transparent!important;}
html[data-abh-theme="dark"] .abh-featured-pages span.page-numbers.current,
.abh-featured-pages span.page-numbers.current{background:#F4C15A!important;border:1px solid #F4C15A!important;color:#162129!important;font-weight:700;opacity:1;}
html[data-abh-theme="dark"] .abh-featured-pages span.page-numbers.dots,
.abh-featured-pages span.page-numbers.dots{border:0!important;padding:.4rem .35rem;background:transparent!important;color:#9fb2bd!important;opacity:1;}
@media screen and (max-width:900px){
html.abh-front-page,body.abh-front-page,.abh-front-page #page,.abh-front-page #page.site{overflow-x:clip;}
.abh-front-page main.abh-front-main{overflow-x:clip!important;}
.abh-front-page .abh-home-trio{grid-template-columns:1fr!important;gap:16px;}
.abh-front-page .abh-home-row-hit{pointer-events:none;}
.abh-front-page .abh-home-pinboard .abh-home-row-hit{pointer-events:auto;}
.abh-front-writeups,.abh-featured-writeups{grid-template-columns:repeat(2,minmax(0,1fr))!important;}
.abh-front-writeup{grid-column:auto;}
}
@media screen and (max-width:768px){.abh-front-page #page,.abh-front-page #page.site{margin-top:0!important;}.abh-front-writeups,.abh-featured-writeups{grid-template-columns:1fr!important;}}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-movie-frame-bump{display:none;}
@media (max-width:768px){
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions{--abh-movie-btn:56px;--abh-movie-btn-pull:0px;padding-bottom:calc(var(--abh-movie-btn) + 22px);overflow:visible;}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-library-tile-poster{overflow:visible;border-radius:0;}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-front-writeup-media{overflow:hidden;border:1px solid rgba(201,140,40,.5)!important;border-radius:12px 12px 0 0;box-sizing:border-box;background:#0b1620;}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-movie-frame-bump{display:block;z-index:7;}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-library-tile-poster > .abh-taste-actions{position:absolute!important;left:50%;right:auto;top:100%;bottom:auto;z-index:8;display:flex!important;width:max-content!important;max-width:none;margin:0!important;padding:6px 14px 8px;gap:2px;justify-content:center;border-radius:0;background:transparent!important;-webkit-backdrop-filter:none!important;backdrop-filter:none!important;box-shadow:none!important;translate:-50% -6px;opacity:1!important;visibility:visible!important;pointer-events:auto!important;}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn{width:var(--abh-movie-btn,56px)!important;height:var(--abh-movie-btn,56px)!important;min-width:var(--abh-movie-btn,56px)!important;flex:0 0 var(--abh-movie-btn,56px)!important;max-width:none;}
.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn .abh-library-action-svg{width:calc(var(--abh-movie-btn,56px) * .73)!important;height:calc(var(--abh-movie-btn,56px) * .73)!important;flex:0 0 calc(var(--abh-movie-btn,56px) * .73)!important;filter:none;}
}
.abh-discovery-tabs{display:flex;align-items:center;justify-content:flex-start;gap:8px;margin:0;padding:4px 16px 8px;border-bottom:1px solid #1a2332;overflow-x:auto;}
.abh-discovery-tabs .abh-my-stuff-slot{margin-left:auto;flex:0 0 auto;position:relative;z-index:12;}
.abh-discovery-tabs .abh-my-stuff>summary{display:inline-flex;align-items:center;gap:8px;margin:0;padding:7px 12px 7px 14px;border:0;border-radius:999px;background:#F4C15A;color:#182533;font-size:13px;font-weight:700;line-height:1;letter-spacing:.01em;white-space:nowrap;list-style:none;cursor:pointer;box-shadow:0 0 0 1px rgba(244,193,90,.4);}
.abh-discovery-tabs .abh-my-stuff>summary::-webkit-details-marker{display:none;}
.abh-discovery-tabs .abh-my-stuff>summary::after{content:"";width:6px;height:6px;margin:0 1px 3px 0;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);}
.abh-discovery-tabs .abh-my-stuff>summary:hover,.abh-discovery-tabs .abh-my-stuff>summary:focus-visible{background:#FFE08A;color:#182533;outline:none;}
.abh-discovery-tabs .abh-my-stuff[open]>summary{background:#182533;color:#F4C15A;box-shadow:inset 0 0 0 1.5px #F4C15A;}
.abh-discovery-tabs .abh-my-stuff[open]>summary::after{margin:3px 1px 0 0;transform:rotate(225deg);}
.abh-discovery-tabs__tab,.abh-discovery-tabs__tab:link,.abh-discovery-tabs__tab:visited{color:#667788!important;font-size:13px;font-weight:600;line-height:1.2;text-decoration:none;padding:8px 12px;border:0;border-radius:0;background:transparent;white-space:nowrap;}
.abh-discovery-tabs__tab:hover,.abh-discovery-tabs__tab:focus-visible{color:#F4C15A!important;background:transparent;outline:none;}
.abh-discovery-tabs__tab.is-active,.abh-discovery-tabs__tab.is-active:link,.abh-discovery-tabs__tab.is-active:visited,.abh-discovery-tabs__tab[aria-current="page"],.abh-discovery-tabs__tab[aria-current="page"]:link,.abh-discovery-tabs__tab[aria-current="page"]:visited,.abh-discovery-tabs__tab[aria-current="page"]:hover{color:#F4C15A!important;background:transparent;border:0;}
.abh-discovery-tabs__count{color:inherit;opacity:.72;font-size:11px;font-weight:500;}
.abh-front-page .abh-front-featured .abh-home-featured-strip{position:relative;z-index:3;display:block;width:100%;min-width:0;pointer-events:none;}
.abh-front-page .abh-front-featured .abh-home-featured-row{display:flex!important;flex-wrap:nowrap;align-items:flex-start;gap:8px;width:100%;min-width:0;overflow:hidden;grid-template-columns:none;}
.abh-front-page .abh-front-featured .abh-home-recent-cell{flex:1 1 0;min-width:104px;width:auto;height:auto;aspect-ratio:2/3;overflow:hidden;pointer-events:auto;border-radius:6px;}
.abh-front-page .abh-front-featured .abh-home-recent-cell .abh-home-recent-poster,
.abh-front-page .abh-front-featured .abh-home-recent-cell .abh-home-recent-poster-link{width:100%;height:100%;aspect-ratio:auto;}
.abh-front-page .abh-front-featured .abh-home-recent-cell .abh-home-recent-poster img,
.abh-front-page .abh-front-featured .abh-home-recent-cell .abh-home-recent-ph{width:100%;height:100%;aspect-ratio:auto;object-fit:cover;}
.abh-front-page .abh-front-featured .abh-home-recent-cell.has-hover-actions .abh-library-tile-poster > .abh-taste-actions,
.abh-front-page .abh-front-featured .abh-taste-actions{display:none!important;opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
@media (hover:none),(pointer:coarse){
.abh-front-page .abh-front-featured .abh-home-recent-cell.has-hover-actions .abh-taste-trailer,
.abh-front-page .abh-front-featured .abh-home-recent-cell.has-hover-actions .abh-taste-listing-cue,
.abh-front-page .abh-front-featured .abh-home-recent-cell.has-hover-actions a.abh-taste-avail,
.abh-front-page .abh-front-featured .abh-home-recent-cell.has-hover-actions .abh-syn-preview{display:none!important;opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
}
.abh-editorial-personal-divider{margin:22px 16px 6px;border:0;height:0;border-top:1px solid rgba(244,193,90,.55);border-bottom:1px solid rgba(20,30,38,.85);}
.abh-home-mystuff{padding:0 0 28px;}
.abh-home-mystuff > h2.abh-home-mystuff-label{margin:4px 16px 6px!important;padding:6px 0 10px!important;border:0!important;color:#e8eff4!important;font-size:22px!important;font-weight:700;letter-spacing:.01em;line-height:1.15;}
.abh-home-mystuff > .abh-home-pinboard > h2.abh-front-section-label{margin:14px 16px 8px!important;padding:0!important;border:0!important;color:#c5d4dc!important;font-size:15px!important;font-weight:600;letter-spacing:0;line-height:1.2;}
.abh-home-mystuff > .abh-home-pinboard > h2.abh-front-section-label .abh-front-section-link{color:inherit!important;font:inherit;text-decoration:none;}
.abh-home-mystuff > .abh-home-pinboard > h2.abh-front-section-label:hover .abh-front-section-link,
.abh-home-mystuff > .abh-home-pinboard > h2.abh-front-section-label .abh-front-section-link:hover,
.abh-home-mystuff > .abh-home-pinboard > h2.abh-front-section-label .abh-front-section-link:focus-visible{color:#F4C15A!important;outline:none;}
.abh-my-catalog{padding:4px 16px 12px;}
.abh-my-catalog__cols{display:flex;flex-direction:column;flex-wrap:nowrap;gap:18px;align-items:stretch;}
.abh-my-catalog__col{flex:1 1 auto;width:100%;min-width:0;}
.abh-my-catalog .abh-home-recent-stack,.abh-my-catalog .abh-home-recent-saw,.abh-my-catalog .abh-home-recent-cal{width:100%!important;max-width:100%!important;flex:1 1 auto!important;clear:none!important;float:none!important;display:block!important;margin:0!important;padding:0!important;}
.abh-my-catalog__col-head{display:flex;align-items:center;gap:8px;margin:0 0 8px;}
.abh-my-catalog__strip{display:block;width:100%;min-width:0;}
.abh-my-catalog__col-label,.abh-my-catalog__col-label:link,.abh-my-catalog__col-label:visited{color:#c5d4dc!important;font-size:15px;font-weight:600;line-height:1.2;text-decoration:none;}
.abh-my-catalog__col-label .abh-front-section-tally{font-weight:500;opacity:.72;font-size:.88em;}
.abh-my-catalog__col-label:hover,.abh-my-catalog__col-label:focus-visible{color:#F4C15A!important;outline:none;}
.abh-my-catalog .abh-home-recent-row{display:flex!important;flex-wrap:nowrap;align-items:flex-start;gap:4px;width:100%;min-width:0;overflow:hidden;grid-template-columns:none;}
.abh-my-catalog .abh-home-recent-cell{flex:1 1 0;min-width:44px;width:auto;height:auto;aspect-ratio:2/3;overflow:hidden;border-radius:4px;}
.abh-my-catalog .abh-home-recent-cell .abh-home-recent-poster,
.abh-my-catalog .abh-home-recent-cell .abh-home-recent-poster-link{width:100%;height:100%;aspect-ratio:auto;}
.abh-my-catalog .abh-home-recent-cell .abh-home-recent-poster img,
.abh-my-catalog .abh-home-recent-cell .abh-home-recent-ph{width:100%;height:100%;aspect-ratio:auto;object-fit:cover;}
.abh-my-catalog .abh-home-recent-cell.is-empty{pointer-events:none;}
.abh-my-catalog .abh-home-recent-cell.is-empty .abh-home-recent-poster{display:block;width:100%;height:100%;aspect-ratio:auto;border-radius:4px;background:rgba(20,34,43,.85);border:1px solid rgba(201,140,40,.35);}
.abh-my-catalog .abh-home-recent-cal .abh-home-recent-poster{position:relative;}
.abh-my-catalog .abh-home-recent-cal .abh-home-recent-cell.is-cal-date .abh-home-recent-poster img,
.abh-my-catalog .abh-home-recent-cal .abh-home-recent-cell.is-cal-date .abh-home-recent-ph{filter:brightness(.38) saturate(.75);}
.abh-my-catalog .abh-home-recent-cal.is-sample .abh-home-recent-cell.is-cal-date .abh-home-recent-poster img,
.abh-my-catalog .abh-home-recent-cal.is-sample .abh-home-recent-cell.is-cal-date .abh-home-recent-ph{filter:blur(2px) brightness(.42) saturate(.75);}
.abh-my-catalog .abh-home-recent-date{position:absolute;inset:0;z-index:5;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;padding:3px 2px;box-sizing:border-box;color:#F4C15A;text-align:center;text-shadow:0 1px 3px rgba(0,0,0,.9);pointer-events:none;line-height:1;}
.abh-my-catalog .abh-home-recent-date-mon{display:block;font-size:clamp(8px,1.6vw,11px);font-weight:700;letter-spacing:.06em;text-transform:uppercase;}
.abh-my-catalog .abh-home-recent-date-day{display:block;font-size:clamp(13px,2.8vw,22px);font-weight:700;letter-spacing:-.02em;}
.abh-my-catalog .abh-home-recent-cell.is-more{display:block;border-radius:4px;}
.abh-my-catalog .abh-home-recent-more-face{border-radius:4px;font-size:11px;font-weight:700;}
.abh-my-catalog .abh-movie-frame-bump{display:none!important;}
.abh-my-catalog .abh-home-recent-cell.has-hover-actions .abh-library-tile-poster > .abh-taste-actions,
.abh-my-catalog .abh-taste-actions,
.abh-my-catalog .abh-home-recent-cell.has-hover-actions .abh-taste-trailer,
.abh-my-catalog .abh-home-recent-cell.has-hover-actions .abh-taste-listing-cue,
.abh-my-catalog .abh-home-recent-cell.has-hover-actions a.abh-taste-avail,
.abh-my-catalog .abh-home-recent-cell.has-hover-actions .abh-syn-preview{display:none!important;opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
.abh-my-catalog__sub{margin:4px 0 0;color:#556677;font-size:10px;line-height:1.2;}
@media (max-width:480px){
.abh-my-catalog__cols{gap:12px;}
}
</style>';
		echo '<script id="abh-home-recent-stack-js">
window.abhLayoutHomeOverflow=function(){
  document.querySelectorAll(".abh-home-featured-row, .abh-my-catalog .abh-home-recent-row").forEach(function(row){
    var more=row.querySelector(":scope > .abh-home-recent-cell.is-more");
    var cells=[].filter.call(row.children, function(el){
      return el.classList.contains("abh-home-recent-cell") && !el.classList.contains("is-more");
    });
    if(!cells.length) return;
    cells.forEach(function(el){ el.style.removeProperty("display"); });
    if(more) more.style.removeProperty("display");
    var styles=getComputedStyle(row);
    var gap=parseFloat(styles.columnGap);
    if(!gap) gap=parseFloat(styles.gap)||0;
    var sample=cells.find(function(el){ return !el.classList.contains("is-empty"); })||cells[0];
    var minW=parseFloat(getComputedStyle(sample).minWidth);
    if(!(minW>0)) minW=row.classList.contains("abh-home-featured-row")?104:44;
    var avail=row.clientWidth;
    if(minW<1||avail<1) return;
    var slots=Math.floor((avail+gap)/(minW+gap));
    var n=more?slots-1:slots;
    if(n<0) n=0;
    var shown=0;
    cells.forEach(function(el,i){
      if(i>=n) el.style.display="none";
      else if(!el.classList.contains("is-empty")) shown+=1;
    });
    if(!more) return;
    var total=parseInt(more.getAttribute("data-abh-overflow-total")||"0",10);
    var rest=total>0?Math.max(0,total-shown):0;
    if(rest<1){
      more.style.display="none";
      n=slots;
      shown=0;
      cells.forEach(function(el,i){
        if(i>=n) el.style.display="none";
        else{ el.style.removeProperty("display"); if(!el.classList.contains("is-empty")) shown+=1; }
      });
      return;
    }
    var label="+"+rest.toLocaleString();
    var face=more.querySelector(".abh-home-recent-more-face");
    if(face) face.textContent=label;
    var tpl=more.getAttribute("data-abh-overflow-aria")||"";
    if(tpl) more.setAttribute("aria-label",tpl.replace("%s",label));
    var next=cells[n];
    if(next){
      var src=next.querySelector("img");
      var dest=more.querySelector(".abh-home-recent-poster img");
      if(src&&dest) dest.src=src.currentSrc||src.src;
    }
  });
};
window.abhPaintHomeRecentStrip=function(sel,html){
  var wrap=document.querySelector(sel);
  if(!wrap)return;
  var row=wrap.querySelector(".abh-home-recent-row");
  if(!row)return;
  row.innerHTML=html||"";
  wrap.hidden=false;
  if(typeof window.abhLayoutHomeOverflow==="function") window.abhLayoutHomeOverflow();
};
window.abhPaintHomeRecentStack=function(html){window.abhPaintHomeRecentStrip(".abh-home-recent-stack",html);};
window.abhPaintHomeRecentSaw=function(html){window.abhPaintHomeRecentStrip(".abh-home-recent-saw",html);};
window.abhPaintHomeRecentCal=function(html){window.abhPaintHomeRecentStrip(".abh-home-recent-cal",html);};
window.abhPaintHomePinboard=function(html){
  var wrap=document.querySelector(".abh-home-pinboard");
  if(!wrap)return;
  var keep=wrap.querySelector(".abh-library-loop-head, #abh-home-pinboard-label");
  Array.prototype.slice.call(wrap.children).forEach(function(el){
    if(el!==keep) el.remove();
  });
  var tmp=document.createElement("div");
  tmp.innerHTML=html||"";
  while(tmp.firstChild) wrap.appendChild(tmp.firstChild);
};
(function(){
  function layoutFeaturedBump(poster){
    var bump=poster.querySelector(".abh-movie-frame-bump");
    var actions=poster.querySelector(":scope > .abh-taste-actions");
    var media=poster.querySelector(".abh-front-writeup-media");
    if(!bump||!actions||!media){if(bump)bump.style.visibility="hidden";return;}
    if(!window.matchMedia("(max-width:768px)").matches){bump.style.visibility="hidden";return;}
    var buttons=actions.querySelectorAll(".abh-icon-btn");
    if(!buttons.length||getComputedStyle(actions).visibility==="hidden"){bump.style.visibility="hidden";return;}
    var fr=media.getBoundingClientRect();
    var pr=poster.getBoundingClientRect();
    var icons=actions.querySelectorAll(".abh-library-action-svg");
    var first=(icons[0]||buttons[0]).getBoundingClientRect();
    var last=(icons[icons.length-1]||buttons[buttons.length-1]).getBoundingClientRect();
    var pad=14;
    var btnR=Math.max(8,Math.round(Math.min(first.width,first.height)/2));
    var w=Math.max(48,Math.round(last.right-first.left+pad*2));
    var top=fr.bottom-1;
    var h=Math.max(16,Math.round(last.bottom-top+pad));
    var left=first.left-pad-pr.left;
    var inner=Math.max(48,Math.round(fr.width));
    if(w>inner)w=inner;
    if(left<0)left=0;
    if(left+w>inner)left=Math.max(0,inner-w);
    bump.style.visibility="visible";
    bump.style.left=left+"px";
    bump.style.top=(top-pr.top)+"px";
    bump.style.transform="none";
    bump.style.margin="0";
    bump.style.width=w+"px";
    bump.style.height=h+"px";
    bump.setAttribute("viewBox","0 0 "+w+" "+h);
    bump.setAttribute("width",String(w));
    bump.setAttribute("height",String(h));
    var x0=0.5,x1=w-0.5,y0=0.5,y1=h-0.5;
    var r=Math.min(btnR+pad,Math.max(0,y1-y0),(x1-x0)/2);
    var path=bump.querySelector("path");
    if(path){path.setAttribute("d","M "+x0+" "+y0+" V "+(y1-r)+" A "+r+" "+r+" 0 0 0 "+(x0+r)+" "+y1+" H "+(x1-r)+" A "+r+" "+r+" 0 0 0 "+x1+" "+(y1-r)+" V "+y0);}
    var gap=bump.querySelector(".abh-movie-frame-bump-gap");
    if(gap){
      var host=poster;
      var fill="#1b2a34";
      while(host){
        var color=getComputedStyle(host).backgroundColor;
        if(color && color!=="transparent" && color!=="rgba(0, 0, 0, 0)"){fill=color;break;}
        host=host.parentElement;
      }
      gap.setAttribute("x","1");
      gap.setAttribute("y","0");
      gap.setAttribute("width",String(Math.max(0,w-2)));
      gap.setAttribute("height","3");
      gap.setAttribute("fill",fill);
    }
  }
  function runFeaturedBumps(){
    document.querySelectorAll(".abh-featured-writeups .abh-library-tile-poster").forEach(layoutFeaturedBump);
  }
  function scheduleFeaturedBumps(){
    runFeaturedBumps();
    requestAnimationFrame(runFeaturedBumps);
  }
  function scheduleHomeOverflow(){
    if(typeof window.abhLayoutHomeOverflow==="function") window.abhLayoutHomeOverflow();
    requestAnimationFrame(function(){
      if(typeof window.abhLayoutHomeOverflow==="function") window.abhLayoutHomeOverflow();
    });
  }
  function onHomeChrome(){
    scheduleHomeOverflow();
    scheduleFeaturedBumps();
  }
  if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",onHomeChrome);}
  else{onHomeChrome();}
  window.addEventListener("resize",onHomeChrome);
  window.addEventListener("load",onHomeChrome);
})();
</script>';
	},
	110
);
