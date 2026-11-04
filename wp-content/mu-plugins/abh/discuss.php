<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_DISCUSS_CACHE_KEY', 'abh_recent_discuss_v6' );
define( 'ABH_DISCUSS_CACHE_TTL', 10 * MINUTE_IN_SECONDS );
// The rail exists to get a second comment onto a page nobody has written about,
// so catalog threads carry it: two cards, then one writeup card. Writeups are
// the film pages whose conversation is already running (mostly Facebook at this
// point), and they stay in the strip so the rail is never a row of empty rooms.
define( 'ABH_DISCUSS_CATALOG_PER_WRITEUP', 2 );
// The strip is a nudge toward a thread, not the feed itself. Twelve cards fill
// the home rail and the film page's side rail with the same dozen, so the two
// read as one strip wherever a reader meets it.
define( 'ABH_DISCUSS_RAIL_CARDS', 12 );
// The pool has to outrun the strip. The front page spends its own fifteen films
// in the feed under the rail, so a pool that stops at the newest four hundred
// comments can hand the rail nine cards and make a dozen impossible; the walk
// pages further down the same newest-comment-first ordering until the pool is
// this deep, and no further.
define( 'ABH_DISCUSS_POOL_FILMS', 24 );
define( 'ABH_DISCUSS_COMMENT_PAGE', 400 );
define( 'ABH_DISCUSS_COMMENT_PAGES', 6 );

/**
 * Approved comments on a movie, using the same count the film page shows
 * (Facebook page-first posts stripped).
 *
 * @param int $post_id Movie ID.
 * @return int
 */
function abh_discuss_comment_count( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return 0;
	}
	return (int) get_comments_number( $post_id );
}

/**
 * "1 comment" / "N comments", or '' for a film nobody has answered yet. The
 * rail's meta line, the poster badges and the feed's own cards all spell the
 * count this way, so one thread is never described two ways on one page.
 *
 * @param int $n Comment count.
 * @return string
 */
function abh_discuss_count_label( $n ) {
	$n = (int) $n;
	if ( $n < 1 ) {
		return '';
	}
	return 1 === $n ? '1 comment' : $n . ' comments';
}

/**
 * @param int $post_id Movie ID.
 * @return string
 */
function abh_discuss_count_badge( $post_id ) {
	$n     = abh_discuss_comment_count( $post_id );
	$label = abh_discuss_count_label( $n );
	if ( $label === '' ) {
		return '';
	}
	// The badge is a bare number sitting inside a poster link, so screen readers
	// drop it; the spoken count rides along in the link name instead.
	return '<span class="abh-discuss-count" aria-hidden="true">' . esc_html( (string) $n ) . '</span>'
		. '<span class="abh-discuss-count-label">' . esc_html( $label ) . '</span>';
}

/**
 * @param WP_Comment $comment Comment.
 * @return bool
 */
function abh_discuss_comment_is_usable( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || (string) $comment->comment_approved !== '1' ) {
		return false;
	}
	if ( function_exists( 'abh_fb_wp_comment_is_page_first' ) && abh_fb_wp_comment_is_page_first( $comment, (int) $comment->comment_post_ID ) ) {
		return false;
	}
	$text = trim( wp_strip_all_tags( (string) $comment->comment_content ) );
	return $text !== '';
}

function abh_discuss_flush_cache() {
	delete_transient( ABH_DISCUSS_CACHE_KEY );
}

add_action( 'comment_post', 'abh_discuss_flush_cache' );
// The Facebook sync writes with wp_insert_comment(), which never fires
// comment_post, and edits to an existing comment change the quote on a card.
add_action( 'wp_insert_comment', 'abh_discuss_flush_cache' );
add_action( 'edit_comment', 'abh_discuss_flush_cache' );
add_action( 'wp_set_comment_status', 'abh_discuss_flush_cache' );
add_action( 'trash_comment', 'abh_discuss_flush_cache' );
add_action( 'delete_comment', 'abh_discuss_flush_cache' );
add_action( 'spam_comment', 'abh_discuss_flush_cache' );
add_action( 'unspam_comment', 'abh_discuss_flush_cache' );
add_action(
	'transition_post_status',
	function ( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && 'movie' === $post->post_type ) {
			abh_discuss_flush_cache();
		}
	},
	10,
	3
);

/**
 * @param int $post_id Movie ID.
 * @return WP_Comment|null
 */
function abh_discuss_latest_comment( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return null;
	}
	$comments = get_comments(
		array(
			'post_id' => $post_id,
			'status'  => 'approve',
			'type'    => 'comment',
			'number'  => 8,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		)
	);
	foreach ( $comments as $comment ) {
		if ( abh_discuss_comment_is_usable( $comment ) ) {
			return $comment;
		}
	}
	return null;
}

/**
 * @param mixed $exclude Post ID or list of IDs to skip.
 * @return int[]
 */
function abh_discuss_exclude_ids( $exclude ) {
	if ( is_numeric( $exclude ) ) {
		$id = (int) $exclude;
		return $id > 0 ? array( $id ) : array();
	}
	$ids = array();
	foreach ( (array) $exclude as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	return array_values( $ids );
}

/**
 * The rail's cards: catalog threads carry it and writeup threads sit in the
 * gaps, each pool newest comment first. Volume does not rank a card -- a single
 * comment from an hour ago outranks a hundred-comment thread from last week.
 * $exclude keeps the homepage loop and "Movies we wrote about" from repeating
 * here.
 *
 * @param int   $limit   Cards.
 * @param mixed $exclude Post ID or list of IDs.
 * @return array<int,array{post_id:int,comment:WP_Comment,count:int}>
 */
function abh_recent_discussed_items( $limit = 6, $exclude = 0 ) {
	$limit    = max( 1, min( 24, (int) $limit ) );
	$skip     = array_fill_keys( abh_discuss_exclude_ids( $exclude ), true );
	$cached   = get_transient( ABH_DISCUSS_CACHE_KEY );
	if ( ! is_array( $cached ) || ! isset( $cached['catalog'], $cached['active'] ) ) {
		$cached = abh_discuss_rebuild_pools();
	}
	// Both pools are resolved before the mix is walked, so a film unpublished
	// or a comment trashed since the pools were cached cannot leave a hole in
	// the pattern -- the next card in that pool simply moves up.
	$pools = array(
		'catalog' => array(),
		'active'  => array(),
	);
	$seen  = $skip;
	foreach ( array( 'catalog', 'active' ) as $pool ) {
		foreach ( (array) $cached[ $pool ] as $item ) {
			$id = isset( $item['post_id'] ) ? (int) $item['post_id'] : 0;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}
			$post = get_post( $id );
			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}
			$comment = isset( $item['comment'] ) ? get_comment( $item['comment'] ) : null;
			if ( ! $comment ) {
				$comment = abh_discuss_latest_comment( $id );
			}
			if ( ! $comment || ! abh_discuss_comment_is_usable( $comment ) ) {
				continue;
			}
			$seen[ $id ]      = true;
			$pools[ $pool ][] = array(
				'post_id' => $id,
				'comment' => $comment,
				'count'   => isset( $item['count'] ) ? (int) $item['count'] : abh_discuss_comment_count( $id ),
			);
		}
	}
	return abh_discuss_blend( $pools, $limit );
}

/**
 * Walk a catalog-heavy pattern over the two pools: two catalog cards, then one
 * writeup card, until the rail is full. A dry pool hands its slot to the other
 * rather than leaving the strip short, so a day when no catalog film has been
 * commented on still fills the rail from the writeups.
 *
 * @param array{catalog:array,active:array} $pools Resolved cards, newest first.
 * @param int                               $limit Cards wanted.
 * @return array
 */
function abh_discuss_blend( $pools, $limit ) {
	$limit  = (int) $limit;
	$out    = array();
	$cursor = array(
		'catalog' => 0,
		'active'  => 0,
	);
	for ( $slot = 0; count( $out ) < $limit; $slot++ ) {
		// The pattern is catalog, catalog, writeup; $slot 2 is the writeup one.
		$want = ( 0 === ( $slot + 1 ) % ( ABH_DISCUSS_CATALOG_PER_WRITEUP + 1 ) ) ? 'active' : 'catalog';
		if ( ! isset( $pools[ $want ][ $cursor[ $want ] ] ) ) {
			$want = 'catalog' === $want ? 'active' : 'catalog';
		}
		if ( ! isset( $pools[ $want ][ $cursor[ $want ] ] ) ) {
			break;
		}
		$out[] = $pools[ $want ][ $cursor[ $want ] ];
		$cursor[ $want ]++;
	}
	return $out;
}

/**
 * Every published catalog film that has a usable comment, newest first.
 *
 * Not limited to comments that happen to fall in the recent-comment walk: a
 * one-comment catalog title from last year is exactly what this rail is for.
 *
 * @return array<int,array{post_id:int,comment:int,count:int}>
 */
function abh_discuss_catalog_pool() {
	global $wpdb;
	$ids = $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'movie' AND post_status = 'publish' AND comment_count > 0"
	);
	$items = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		if ( function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $id ) ) {
			continue;
		}
		$comment = abh_discuss_latest_comment( $id );
		if ( ! $comment ) {
			continue;
		}
		$items[] = array(
			'post_id' => $id,
			'comment' => (int) $comment->comment_ID,
			'count'   => abh_discuss_comment_count( $id ),
			'when'    => (string) $comment->comment_date_gmt,
		);
	}
	usort(
		$items,
		static function ( $a, $b ) {
			return strcmp( (string) $b['when'], (string) $a['when'] );
		}
	);
	foreach ( $items as &$item ) {
		unset( $item['when'] );
	}
	unset( $item );
	return $items;
}

/**
 * Writeups ordered by newest usable comment, not by lifetime volume.
 *
 * Paged rather than capped at one page of the comment walk: the front page has
 * already spent fifteen threaded films in the feed below the rail, and the
 * newest four hundred comments can sit on thirteen of those, which would leave
 * the strip three cards short of its dozen. Extra pages only reach further down
 * the same ordering, so newest still leads.
 *
 * @param int[] $skip Post IDs already taken (catalog pool).
 * @return array<int,array{post_id:int,comment:int,count:int}>
 */
function abh_discuss_recent_writeup_pool( $skip = array() ) {
	$seen  = array_fill_keys( array_map( 'intval', (array) $skip ), true );
	$items = array();
	for ( $page = 0; $page < ABH_DISCUSS_COMMENT_PAGES; $page++ ) {
		$comments = get_comments(
			array(
				'status'    => 'approve',
				'type'      => 'comment',
				'post_type' => 'movie',
				'number'    => ABH_DISCUSS_COMMENT_PAGE,
				'offset'    => $page * ABH_DISCUSS_COMMENT_PAGE,
				'orderby'   => 'comment_date_gmt',
				'order'     => 'DESC',
			)
		);
		if ( ! $comments ) {
			break;
		}
		foreach ( $comments as $comment ) {
			if ( ! abh_discuss_comment_is_usable( $comment ) ) {
				continue;
			}
			$post_id = (int) $comment->comment_post_ID;
			if ( $post_id < 1 || isset( $seen[ $post_id ] ) ) {
				continue;
			}
			$post = get_post( $post_id );
			if ( ! $post || $post->post_type !== 'movie' || $post->post_status !== 'publish' ) {
				continue;
			}
			if ( ! function_exists( 'abh_movie_has_writeup' ) || ! abh_movie_has_writeup( $post_id ) ) {
				continue;
			}
			$seen[ $post_id ] = true;
			$items[]          = array(
				'post_id' => $post_id,
				'comment' => (int) $comment->comment_ID,
				'count'   => abh_discuss_comment_count( $post_id ),
			);
			if ( count( $items ) >= ABH_DISCUSS_POOL_FILMS ) {
				break 2;
			}
		}
		if ( count( $comments ) < ABH_DISCUSS_COMMENT_PAGE ) {
			// The walk ran out of comments before the pool ran deep.
			break;
		}
	}
	return $items;
}

/**
 * @return array{catalog:array,active:array}
 */
function abh_discuss_rebuild_pools() {
	$catalog = abh_discuss_catalog_pool();
	$skip    = array();
	foreach ( $catalog as $item ) {
		$skip[] = (int) $item['post_id'];
	}
	$pools = array(
		'catalog' => $catalog,
		'active'  => abh_discuss_recent_writeup_pool( $skip ),
	);
	set_transient( ABH_DISCUSS_CACHE_KEY, $pools, ABH_DISCUSS_CACHE_TTL );
	return $pools;
}

/**
 * @return string
 */
function abh_recent_discussed_markup( $limit = 6, $exclude = 0 ) {
	$items = abh_recent_discussed_items( $limit, $exclude );
	if ( ! $items ) {
		return '';
	}
	$html  = '<section class="abh-recent-discuss">';
	$html .= '<h2 class="abh-recent-discuss-title">We have to talk…</h2>';
	$html .= '<div class="abh-recent-discuss-track">';
	$html .= '<button type="button" class="abh-recent-discuss-prev" aria-label="Previous films">';
	$html .= '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M15.2 4.8 8 12l7.2 7.2" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$html .= '</button>';
	$html .= '<ul class="abh-recent-discuss-list" tabindex="0">';
	foreach ( $items as $item ) {
		$post_id = (int) $item['post_id'];
		$comment = $item['comment'];
		$label   = function_exists( 'abh_claude_movie_label_parts' ) ? abh_claude_movie_label_parts( $post_id ) : array( 'title' => get_the_title( $post_id ), 'year' => '' );
		$title   = $label['title'] !== '' ? $label['title'] : get_the_title( $post_id );
		$year    = isset( $label['year'] ) ? (string) $label['year'] : '';
		$caption = $year !== '' ? $title . ' (' . $year . ')' : $title;
		$poster  = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $post_id ) : '';
		if ( $poster === '' && function_exists( 'abh_movie_poster_source_url' ) ) {
			$poster = abh_movie_poster_source_url( $post_id );
		}
		$excerpt = wp_trim_words( wp_strip_all_tags( (string) $comment->comment_content ), 16, '…' );
		$meta    = abh_discuss_count_label( (int) $item['count'] );
		$html   .= '<li class="abh-recent-discuss-card">';
		$html   .= '<a href="' . esc_url( get_permalink( $post_id ) ) . '#comments">';
		if ( is_string( $poster ) && $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="" width="160" height="240" loading="lazy" />';
		} else {
			$html .= '<span class="abh-recent-discuss-placeholder" aria-hidden="true"></span>';
		}
		$html .= '<span class="abh-recent-discuss-name">' . esc_html( $caption ) . '</span>';
		$html .= '<span class="abh-recent-discuss-quote"><span class="abh-recent-discuss-quote-text">' . esc_html( $excerpt ) . '</span></span>';
		if ( $meta !== '' ) {
			$html .= '<span class="abh-recent-discuss-meta">' . esc_html( $meta ) . '</span>';
		}
		$html .= '</a></li>';
	}
	$html .= '</ul>';
	$html .= '<button type="button" class="abh-recent-discuss-next" aria-label="Next films">';
	$html .= '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M8.8 4.8 16 12l-7.2 7.2" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$html .= '</button>';
	$html .= '</div></section>';
	return $html;
}

add_action(
	'loop_start',
	function ( $query ) {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( ! function_exists( 'abh_is_front_movies_listing' ) || ! abh_is_front_movies_listing() ) {
			return;
		}
		// The rail is a front-door prompt; page 2 of the feed would only repeat it.
		if ( is_paged() ) {
			return;
		}
		$exclude = array();
		foreach ( (array) $query->posts as $post ) {
			$exclude[] = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
		}
		// Twelve cards: the rail is a prompt, and a visitor who wants more scrolls
		// the feed under it rather than a strip that never ends.
		echo abh_recent_discussed_markup( ABH_DISCUSS_RAIL_CARDS, $exclude ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	},
	5
);

add_action(
	'admin_menu',
	function () {
		if ( ! post_type_exists( 'movie' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=movie',
			'Catalog comments',
			'Catalog comments',
			'edit_posts',
			'abh-catalog-comments',
			'abh_catalog_comments_admin_page'
		);
	}
);

function abh_catalog_comments_admin_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'You cannot view this list.' ) );
	}
	$comments = get_comments(
		array(
			'status'    => 'approve',
			'type'      => 'comment',
			'post_type' => 'movie',
			'number'    => 200,
			'orderby'   => 'comment_date_gmt',
			'order'     => 'DESC',
		)
	);
	$rows = array();
	foreach ( $comments as $comment ) {
		if ( ! abh_discuss_comment_is_usable( $comment ) ) {
			continue;
		}
		$id = (int) $comment->comment_post_ID;
		if ( $id < 1 || isset( $rows[ $id ] ) ) {
			continue;
		}
		if ( function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $id ) ) {
			continue;
		}
		$n = abh_discuss_comment_count( $id );
		if ( $n < 1 ) {
			continue;
		}
		$rows[ $id ] = array(
			'id'    => $id,
			'title' => get_the_title( $id ),
			'n'     => $n,
		);
	}
	uasort(
		$rows,
		static function ( $a, $b ) {
			return (int) $b['n'] <=> (int) $a['n'];
		}
	);
	echo '<div class="wrap">';
	echo '<h1>Catalog comments</h1>';
	echo '<p>Published movie pages with no writeup that already have a thread. Volume is a signal for what to write next — these titles stay off the front page until there is a piece.</p>';
	if ( ! $rows ) {
		echo '<p>No catalog pages have comments yet.</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr>';
	echo '<th>Film</th><th>Comments</th><th>Open</th>';
	echo '</tr></thead><tbody>';
	foreach ( $rows as $row ) {
		echo '<tr>';
		echo '<td><a href="' . esc_url( get_edit_post_link( $row['id'] ) ) . '">' . esc_html( $row['title'] ) . '</a></td>';
		echo '<td>' . esc_html( (string) $row['n'] ) . '</td>';
		echo '<td><a href="' . esc_url( get_permalink( $row['id'] ) ) . '#comments">View page</a></td>';
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

add_action(
	'wp_enqueue_scripts',
	function () {
		$css  = '.abh-discuss-count{position:absolute;top:6px;right:6px;z-index:2;display:inline-flex;align-items:center;justify-content:center;min-width:1.4rem;padding:.12rem .38rem;border-radius:999px;background:rgba(11,22,32,.82);color:#eef4f8;font-size:.68rem;font-weight:700;line-height:1.2;pointer-events:none}';
		$css .= '.abh-discuss-count-label{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}';
		$css .= '.abh-more-like-card a,.abh-beyond-mlt-link{position:relative}';
		$css .= '.abh-catalog-discuss{margin:0 0 12px}';
		$css .= '.abh-catalog-discuss-title{margin:0 0 .35rem;font-size:1.05rem}';
		$css .= '.abh-catalog-discuss-copy{margin:0;color:#5c6f7c;font-size:.95rem;line-height:1.45}';
		$css .= '.abh-recent-discuss,.abh-recent-discuss *{float:none!important;clear:none}';
		$css .= '.abh-recent-discuss{display:block!important;width:100%!important;max-width:100%!important;min-width:0!important;margin:0 0 1.5rem;padding:0;box-sizing:border-box}';
		$css .= '.home main .abh-recent-discuss{flex:0 0 100%!important;max-width:100%!important;width:100%!important;min-width:0!important;margin:0 0 .9rem;padding:16px 18px 12px;background:#f6f1e6;border:1px solid rgba(165,135,76,.38);border-radius:20px}';
		$css .= '.abh-recent-discuss-title{display:block!important;float:none!important;width:auto!important;margin:0 0 .75rem!important;font-size:1.18rem!important;font-weight:600;font-style:italic;line-height:1.25;letter-spacing:0;color:#2A4657}';
		$css .= '.abh-recent-discuss-title:before{content:"“";font-style:normal;font-weight:700;color:#2A4657;margin-right:.28rem}';
		$css .= '.abh-recent-discuss-track{position:relative;min-width:0}';
		$css .= '.abh-recent-discuss-prev,.abh-recent-discuss-next{position:absolute;top:96px;z-index:4;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(11,22,32,.86);color:#F4C15A;box-shadow:0 4px 14px rgba(0,0,0,.28);cursor:pointer}';
		$css .= '.abh-recent-discuss-prev{left:4px}';
		$css .= '.abh-recent-discuss-next{right:4px}';
		$css .= '.abh-recent-discuss-prev:hover,.abh-recent-discuss-next:hover,.abh-recent-discuss-prev:focus-visible,.abh-recent-discuss-next:focus-visible{background:#0b1620;color:#f3d79a}';
		$css .= '.abh-recent-discuss-prev:focus-visible,.abh-recent-discuss-next:focus-visible{outline:2px solid #F4C15A;outline-offset:2px}';
		// The arrows carry display:inline-flex, which outranks the browser's
		// [hidden] rule, so the script's prev.hidden = true would leave a dead
		// arrow sitting on a strip that already fits.
		$css .= '.abh-recent-discuss-prev[hidden],.abh-recent-discuss-next[hidden]{display:none!important}';
		$css .= '.abh-recent-discuss-prev:disabled,.abh-recent-discuss-next:disabled{opacity:.28;cursor:default;pointer-events:none}';
		$css .= '.abh-recent-discuss-prev svg,.abh-recent-discuss-next svg{display:block}';
		$css .= '.movie-page-side .abh-recent-discuss-prev,.movie-page-side .abh-recent-discuss-next{top:78px;width:32px;height:32px}';
		$css .= '.abh-recent-discuss-list{list-style:none!important;margin:0!important;padding:0 0 10px!important;display:flex!important;flex-wrap:nowrap!important;gap:12px;width:100%;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x proximity;-webkit-overflow-scrolling:touch;scrollbar-width:thin}';
		$css .= '.abh-recent-discuss-list:focus{outline:2px solid #a5874c;outline-offset:4px}';
		$css .= '.abh-recent-discuss-card{display:flex!important;flex:0 0 148px!important;width:148px!important;max-width:148px!important;margin:0!important;padding:0!important;min-width:148px!important;scroll-snap-align:start}';
		$css .= '.abh-recent-discuss-card a{display:flex!important;flex:1 1 auto;flex-direction:column;gap:.35rem;color:inherit;text-decoration:none;position:relative}';
		$css .= '.abh-recent-discuss-card > a > img,.abh-recent-discuss-placeholder{display:block!important;float:none!important;width:100%!important;max-width:100%!important;height:auto!important;aspect-ratio:2/3;object-fit:cover;border-radius:8px;background:#d7e0e6}';
		// WordPress's emoji script swaps a character in the quote for an img.emoji
		// after the page loads, and the poster rule above caught it: a comment
		// ending on 🥹 printed a face the size of the poster above it. An emoji is
		// text, so it takes the line's font size and sits on the baseline.
		$css .= '.abh-recent-discuss-card img.emoji,.abh-recent-discuss-card .abh-recent-discuss-quote img,.abh-recent-discuss-card .abh-recent-discuss-name img{display:inline!important;float:none!important;width:1em!important;height:1em!important;max-width:none!important;aspect-ratio:auto!important;object-fit:fill;border-radius:0;background:none;box-shadow:none;vertical-align:-.12em;margin:0 .04em}';
		$css .= '.abh-recent-discuss-name,.abh-recent-discuss-quote,.abh-recent-discuss-meta{display:block!important;float:none!important;position:static!important;width:auto!important}';
		$css .= '.abh-recent-discuss-name{font-size:.8rem;font-weight:700;line-height:1.25;color:#2A4657;display:-webkit-box!important;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:calc(2 * 1.25em)}';
		$css .= '.abh-recent-discuss-quote{font-size:.78rem;line-height:1.35;color:#5c6f7c;font-style:italic;display:block!important;overflow:hidden;padding:.4rem .5rem;background:rgba(42,70,87,.07);border-radius:10px 10px 10px 3px;min-height:calc(3 * 1.35em + .8rem)}';
		// The clamp rides on an inner span: padding on the clamped box itself lets
		// the next line peek through the bottom padding as a sliced half-line.
		$css .= '.abh-recent-discuss-quote-text{display:-webkit-box!important;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}';
		$css .= '.abh-recent-discuss-meta{font-size:.72rem;font-weight:600;color:#8aa0ae;margin-top:auto}';
		$css .= '.movie-page-side .abh-recent-discuss{margin:0;padding:18px 20px 16px;background:#f6f1e6;border:1px solid rgba(165,135,76,.38);border-radius:20px}';
		$css .= '.movie-page-side .abh-recent-discuss-list{gap:8px}';
		$css .= '.movie-page-side .abh-recent-discuss-card{flex-basis:120px!important;width:120px!important;max-width:120px!important;min-width:120px!important}';
		$css .= 'html[data-abh-theme="dark"] .abh-recent-discuss-name{color:#eef4f8}';
		$css .= 'html[data-abh-theme="dark"] .abh-recent-discuss-title{color:#eef4f8}';
		// The panel's gold stays on its border and the arrows; the quote mark is
		// part of the sentence, so it wears the heading's colour instead of
		// reading as an ornament laid on top of it.
		$css .= 'html[data-abh-theme="dark"] .abh-recent-discuss-title:before{color:#eef4f8}';
		$css .= 'html[data-abh-theme="dark"] .abh-recent-discuss-quote,html[data-abh-theme="dark"] .abh-catalog-discuss-copy{color:#9aafbc}';
		$css .= 'html[data-abh-theme="dark"] .abh-recent-discuss-quote{background:rgba(238,244,248,.07)}';
		$css .= 'html[data-abh-theme="dark"] .home main .abh-recent-discuss{background:#14222b;border-color:rgba(244,193,90,.32)}';
		$css .= 'html[data-abh-theme="dark"] .movie-page-side .abh-recent-discuss{background:#14222b;border-color:rgba(244,193,90,.32)}';
		// A phone fits barely two 148px cards, so the posters fill the screen and
		// the rail reads as the feed rather than a prompt. Below 480px the card
		// drops to 104px -- three in view on a 390px screen -- and the quote
		// shortens to two lines to keep the strip a strip.
		$css .= '@media (max-width:480px){';
		$css .= '.home main .abh-recent-discuss,.movie-page-side .abh-recent-discuss{padding:13px 14px 10px;border-radius:16px}';
		$css .= '.abh-recent-discuss-title{font-size:1rem!important;margin:0 0 .5rem!important}';
		$css .= '.abh-recent-discuss-list{gap:8px;padding-bottom:8px!important}';
		$css .= '.abh-recent-discuss-card{flex:0 0 104px!important;width:104px!important;max-width:104px!important;min-width:104px!important}';
		$css .= '.movie-page-side .abh-recent-discuss-card{flex:0 0 104px!important;width:104px!important;max-width:104px!important;min-width:104px!important}';
		$css .= '.abh-recent-discuss-card > a > img,.abh-recent-discuss-placeholder{border-radius:7px}';
		$css .= '.abh-recent-discuss-name{font-size:.74rem}';
		$css .= '.abh-recent-discuss-quote{font-size:.68rem;line-height:1.3;padding:.3rem .4rem;border-radius:8px 8px 8px 3px;min-height:calc(2 * 1.3em + .6rem)}';
		$css .= '.abh-recent-discuss-quote-text{-webkit-line-clamp:2}';
		$css .= '.abh-recent-discuss-meta{font-size:.64rem}';
		// 104px card, 2:3 poster: centre the 30px arrow on its 156px height.
		$css .= '.abh-recent-discuss-prev,.abh-recent-discuss-next,.movie-page-side .abh-recent-discuss-prev,.movie-page-side .abh-recent-discuss-next{top:63px;width:30px;height:30px}';
		$css .= '}';
		wp_register_style( 'abh-discuss', false, array(), '1.6' );
		wp_enqueue_style( 'abh-discuss' );
		wp_add_inline_style( 'abh-discuss', $css );
		$js = <<<'JS'
(function(){
	document.querySelectorAll(".abh-recent-discuss").forEach(function(section){
		var list=section.querySelector(".abh-recent-discuss-list");
		var prev=section.querySelector(".abh-recent-discuss-prev");
		var next=section.querySelector(".abh-recent-discuss-next");
		if(!list||!prev||!next){return;}
		function step(){return Math.max(Math.round(list.clientWidth*0.85),160);}
		// Smooth glides are motion, so honour the reader's preference.
		function motion(){return (window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches)?"auto":"smooth";}
		function sync(){
			var max=list.scrollWidth-list.clientWidth-4;
			var overflow=max>8;
			prev.hidden=!overflow;
			next.hidden=!overflow;
			prev.disabled=list.scrollLeft<=4;
			next.disabled=list.scrollLeft>=max;
		}
		prev.addEventListener("click",function(){list.scrollBy({left:-step(),behavior:motion()});});
		next.addEventListener("click",function(){list.scrollBy({left:step(),behavior:motion()});});
		list.addEventListener("scroll",sync,{passive:true});
		window.addEventListener("resize",sync);
		if(window.ResizeObserver){new ResizeObserver(sync).observe(list);}
		sync();
	});
})();
JS;
		wp_register_script( 'abh-discuss', false, array(), '1.4', true );
		wp_enqueue_script( 'abh-discuss' );
		wp_add_inline_script( 'abh-discuss', $js );
	}
);
