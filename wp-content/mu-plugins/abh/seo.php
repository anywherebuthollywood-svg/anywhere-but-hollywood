<?php
/**
 * Indexing: title URLs for published writeups, noindex for catalog pages,
 * canonicals, Movie schema, and redirects off duplicate pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One scheme, one URL. A crawler that finds http:// and https:// serving the
 * same page is being asked to pick between them; the canonical settles it, but
 * a 301 settles it sooner and without spending the crawl.
 *
 * The test is X-Forwarded-Proto and not is_ssl(), because Cloudflare terminates
 * TLS: PHP on this origin cannot see the visitor's scheme, and a redirect that
 * reads is_ssl() either never fires or fires forever. Cloudflare forwards the
 * scheme the visitor asked for, so only an http request is moved, and a POST is
 * left where it is rather than being turned into a GET by the redirect.
 */
add_action(
	'init',
	function () {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : '';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}
		$proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? (string) $_SERVER['HTTP_X_FORWARDED_PROTO'] : '';
		$proto = strtolower( trim( (string) strtok( $proto, ',' ) ) );
		if ( 'http' !== $proto ) {
			return;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		wp_safe_redirect( set_url_scheme( home_url( $uri ), 'https' ), 301 );
		exit;
	},
	1
);

/**
 * A comment a reader left on the film page, once a moderator has approved it.
 *
 * A catalog page is TMDB's record poured into this site's template: the synopsis,
 * the cast and the pressings are all already on the open web, and Google has
 * them. A reader's own words are the first thing on the page that is ours, so
 * an approved comment is what a catalog page has to earn before it is allowed
 * in the index. Pending, spam and trashed comments are not public yet, and a
 * pingback is another page talking rather than a reader.
 *
 * @param int $post_id Movie post ID.
 * @return bool
 */
function abh_movie_has_public_comment( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return false;
	}
	$found = get_comments(
		array(
			'post_id'       => $post_id,
			'status'        => 'approve',
			'type'          => 'comment',
			'number'        => 1,
			'fields'        => 'ids',
			'no_found_rows' => true,
			'orderby'       => 'none',
		)
	);
	return (bool) $found;
}

/**
 * Published writeup Google should keep, and a catalog page a reader has
 * commented on. Drafts, held writeups and untouched catalog pages stay out.
 *
 * @param int $post_id Movie post ID.
 * @return bool
 */
function abh_movie_is_indexable( $post_id ) {
	$post_id = (int) $post_id;
	$post    = get_post( $post_id );
	if ( ! $post || $post->post_type !== 'movie' || $post->post_status !== 'publish' ) {
		return false;
	}
	// The embargo wins over everything: a draft or a held writeup keeps its
	// page quiet whether or not the film has been discussed.
	if ( function_exists( 'abh_writeup_is_unpublished' ) && abh_writeup_is_unpublished( $post_id ) ) {
		return false;
	}
	if ( ! function_exists( 'abh_movie_has_writeup' ) || ! abh_movie_has_writeup( $post_id ) ) {
		return abh_movie_has_public_comment( $post_id );
	}
	return true;
}

/**
 * @param int $post_id Movie post ID.
 * @return string
 */
function abh_movie_slug_base( $post_id ) {
	$post_id = (int) $post_id;
	$name    = get_post_meta( $post_id, 'cf_movie_name', true );
	if ( ! is_string( $name ) || trim( $name ) === '' ) {
		$name = get_the_title( $post_id );
	}
	$name = trim( wp_strip_all_tags( (string) $name ) );
	$year = get_post_meta( $post_id, 'cf_release_year', true );
	$year = is_string( $year ) ? preg_replace( '/[^0-9]/', '', $year ) : '';
	if ( strlen( $year ) !== 4 ) {
		$year = '';
	}
	$base = sanitize_title( $name );
	if ( $base === '' ) {
		$base = 'movie';
	}
	if ( $year !== '' ) {
		$base .= '-' . $year;
	}
	if ( preg_match( '/^[0-9]+$/', $base ) ) {
		$base = 'film-' . $base;
	}
	return $base;
}

/**
 * @param string $slug    Candidate public slug.
 * @param int    $post_id Movie that wants it.
 * @return bool
 */
function abh_movie_public_slug_taken( $slug, $post_id ) {
	global $wpdb;
	$post_id = (int) $post_id;
	$slug    = (string) $slug;
	if ( $slug === '' ) {
		return true;
	}
	$other = get_page_by_path( $slug, OBJECT, 'movie' );
	if ( $other && (int) $other->ID !== $post_id ) {
		return true;
	}
	$owner = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('abh_public_slug','abh_public_slug_old') AND meta_value = %s AND post_id <> %d LIMIT 1",
			$slug,
			$post_id
		)
	);
	return $owner > 0;
}

/**
 * @param int $post_id Movie post ID.
 * @return string Empty when this movie should keep its post_name URL.
 */
function abh_movie_desired_public_slug( $post_id ) {
	$post_id = (int) $post_id;
	$post    = get_post( $post_id );
	if ( ! $post || ! preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
		return '';
	}
	if ( ! abh_movie_is_indexable( $post_id ) ) {
		return '';
	}
	$base = abh_movie_slug_base( $post_id );
	if ( ! abh_movie_public_slug_taken( $base, $post_id ) ) {
		return $base;
	}
	return $base . '-' . $post->post_name;
}

/**
 * Store the public slug. TMDB id stays in post_name.
 *
 * @param int $post_id Movie post ID.
 * @return string
 */
function abh_movie_ensure_public_slug( $post_id ) {
	$post_id = (int) $post_id;
	$desired = abh_movie_desired_public_slug( $post_id );
	$current = (string) get_post_meta( $post_id, 'abh_public_slug', true );
	if ( $desired === '' ) {
		if ( $current !== '' ) {
			add_post_meta( $post_id, 'abh_public_slug_old', $current, false );
			delete_post_meta( $post_id, 'abh_public_slug' );
			wp_cache_delete( 'abh_pslug_' . md5( $current ), 'abh' );
		}
		return '';
	}
	if ( $current === $desired ) {
		return $current;
	}
	if ( $current !== '' ) {
		add_post_meta( $post_id, 'abh_public_slug_old', $current, false );
		wp_cache_delete( 'abh_pslug_' . md5( $current ), 'abh' );
	}
	update_post_meta( $post_id, 'abh_public_slug', $desired );
	wp_cache_delete( 'abh_pslug_' . md5( $desired ), 'abh' );
	return $desired;
}

/**
 * @param string $slug Public or retired slug.
 * @return int
 */
function abh_movie_id_from_public_slug( $slug ) {
	global $wpdb;
	$slug = strtolower( trim( rawurldecode( (string) $slug ), '/' ) );
	if ( $slug === '' || preg_match( '/^[0-9]+$/', $slug ) ) {
		return 0;
	}
	$key    = 'abh_pslug_' . md5( $slug );
	$cached = wp_cache_get( $key, 'abh' );
	if ( $cached !== false ) {
		return (int) $cached;
	}
	$id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_public_slug' AND meta_value = %s LIMIT 1",
			$slug
		)
	);
	if ( ! $id ) {
		$id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_public_slug_old' AND meta_value = %s LIMIT 1",
				$slug
			)
		);
	}
	wp_cache_set( $key, $id, 'abh', HOUR_IN_SECONDS );
	return $id;
}

/**
 * @param int $post_id Movie post ID.
 */
function abh_seo_assign_slug_if_indexable( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || get_post_type( $post_id ) !== 'movie' ) {
		return;
	}
	// Not conditional any more. The slug is owed while the page is indexable
	// and must go back when it stops being one -- the writeup back to draft,
	// the last comment deleted -- or a noindex page keeps a pretty URL that
	// competes with the numeric one for no reason.
	abh_movie_ensure_public_slug( $post_id );
	delete_transient( 'abh_seo_movie_links' );
}

/**
 * Comments are half of the indexable rule, so a comment entering or leaving
 * the public list has to move the page with it: the first approved comment
 * gives a catalog page the public slug it never had, and the last one takes
 * it back.
 *
 * @param int $post_id Movie post ID.
 */
function abh_seo_comment_changed( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return;
	}
	abh_seo_assign_slug_if_indexable( $post_id );
	// A writeup's page does not move when someone comments on it, but a catalog
	// page's does -- robots, URL and sitemap -- and the cached HTML in front of
	// it would go on saying noindex for a day. Only the gate case pays for the
	// purge.
	$catalog = ! function_exists( 'abh_movie_has_writeup' ) || ! abh_movie_has_writeup( $post_id );
	if ( $catalog && function_exists( 'abh_schedule_listing_cache_purge' ) ) {
		abh_schedule_listing_cache_purge( $post_id );
	}
}

add_action(
	'comment_post',
	function ( $comment_id ) {
		$comment = get_comment( (int) $comment_id );
		if ( $comment instanceof WP_Comment ) {
			abh_seo_comment_changed( (int) $comment->comment_post_ID );
		}
	}
);

add_action(
	'transition_comment_status',
	function ( $new_status, $old_status, $comment ) {
		unset( $new_status, $old_status );
		if ( $comment instanceof WP_Comment ) {
			abh_seo_comment_changed( (int) $comment->comment_post_ID );
		}
	},
	10,
	3
);

add_action(
	'deleted_comment',
	function ( $comment_id, $comment = null ) {
		unset( $comment_id );
		if ( $comment instanceof WP_Comment ) {
			abh_seo_comment_changed( (int) $comment->comment_post_ID );
		}
	},
	10,
	2
);

add_action(
	'init',
	function () {
		if ( get_option( 'abh_public_slug_backfill' ) === '1' ) {
			return;
		}
		global $wpdb;
		$ids = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} ed ON ed.post_id = p.ID AND ed.meta_key = 'abh_editorial' AND TRIM(ed.meta_value) <> ''
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'"
		);
		foreach ( $ids as $id ) {
			abh_movie_ensure_public_slug( (int) $id );
		}
		update_option( 'abh_public_slug_backfill', '1', false );
		delete_transient( 'abh_seo_movie_links' );
	},
	30
);

add_action(
	'init',
	function () {
		if ( get_option( 'abh_blog_page_index' ) === '1' ) {
			return;
		}
		$page = get_page_by_path( 'blog' );
		if ( $page && strpos( (string) $page->post_content, 'abh_blog_index' ) === false ) {
			wp_update_post(
				array(
					'ID'           => (int) $page->ID,
					'post_content' => '[abh_blog_index]',
				)
			);
		}
		update_option( 'abh_blog_page_index', '1', false );
	},
	30
);

foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $abh_seo_meta_hook ) {
	add_action(
		$abh_seo_meta_hook,
		function ( $meta_id, $post_id, $meta_key ) {
			unset( $meta_id );
			if ( ! in_array( $meta_key, array( 'abh_editorial', 'abh_writeup_draft', 'abh_writeup_hold_until', 'cf_movie_name', 'cf_release_year' ), true ) ) {
				return;
			}
			abh_seo_assign_slug_if_indexable( (int) $post_id );
		},
		10,
		3
	);
}

add_filter(
	'post_type_link',
	function ( $permalink, $post ) {
		if ( ! $post instanceof WP_Post || $post->post_type !== 'movie' ) {
			return $permalink;
		}
		if ( ! preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
			return $permalink;
		}
		$slug = get_post_meta( $post->ID, 'abh_public_slug', true );
		if ( ! is_string( $slug ) || $slug === '' ) {
			$slug = abh_movie_ensure_public_slug( $post->ID );
		}
		if ( $slug === '' ) {
			return $permalink;
		}
		return home_url( user_trailingslashit( 'movie/' . $slug ) );
	},
	10,
	2
);

add_filter(
	'request',
	function ( $qv ) {
		$slug = '';
		if ( isset( $qv['post_type'], $qv['name'] ) && $qv['post_type'] === 'movie' && $qv['name'] !== '' ) {
			$slug = (string) $qv['name'];
		} elseif ( ! empty( $qv['movie'] ) ) {
			$slug = (string) $qv['movie'];
		}
		if ( $slug === '' || preg_match( '/^[0-9]+$/', $slug ) ) {
			return $qv;
		}
		$existing = get_page_by_path( $slug, OBJECT, 'movie' );
		if ( $existing ) {
			return $qv;
		}
		$id = abh_movie_id_from_public_slug( $slug );
		if ( $id < 1 ) {
			return $qv;
		}
		$post = get_post( $id );
		if ( ! $post ) {
			return $qv;
		}
		$qv['post_type'] = 'movie';
		$qv['name']      = $post->post_name;
		$qv['movie']     = $post->post_name;
		return $qv;
	}
);

/**
 * Paths that should not compete with the real page.
 *
 * @return array<string,string> Request path => redirect path.
 */
function abh_seo_legacy_paths() {
	return array(
		'home'        => '/',
		'front'       => '/',
		'about-us'    => '/about/',
		'library-2'   => '/library/',
		'my-library'  => '/library/',
		'blog-2'      => '/blog/',
	);
}

/**
 * @param string $url Absolute or path URL.
 * @return string
 */
function abh_seo_request_path( $url ) {
	$path = wp_parse_url( (string) $url, PHP_URL_PATH );
	$path = is_string( $path ) ? $path : '';
	return untrailingslashit( $path );
}

add_action(
	'template_redirect',
	function () {
		if ( is_admin() ) {
			return;
		}
		if ( function_exists( 'abh_taste_is_page' ) && abh_taste_is_page() ) {
			return;
		}
		$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path    = trim( (string) wp_parse_url( $request, PHP_URL_PATH ), '/' );
		$legacy  = abh_seo_legacy_paths();
		if ( isset( $legacy[ $path ] ) ) {
			wp_safe_redirect( home_url( $legacy[ $path ] ), 301 );
			exit;
		}
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! abh_movie_is_indexable( $post_id ) ) {
			return;
		}
		$pretty = get_permalink( $post_id );
		if ( ! is_string( $pretty ) || $pretty === '' ) {
			return;
		}
		if ( abh_seo_request_path( $request ) !== abh_seo_request_path( $pretty ) ) {
			wp_safe_redirect( $pretty, 301 );
			exit;
		}
	},
	0
);

add_filter(
	'redirect_canonical',
	function ( $redirect_url, $requested_url ) {
		if ( ! is_singular( 'movie' ) ) {
			return $redirect_url;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! abh_movie_is_indexable( $post_id ) ) {
			return $redirect_url;
		}
		$pretty = get_permalink( $post_id );
		if ( ! is_string( $pretty ) || $pretty === '' ) {
			return $redirect_url;
		}
		if ( abh_seo_request_path( $requested_url ) === abh_seo_request_path( $pretty ) ) {
			if ( is_string( $redirect_url ) && abh_seo_request_path( $redirect_url ) === abh_seo_request_path( $pretty ) ) {
				return $pretty;
			}
			return false;
		}
		return $pretty;
	},
	10,
	2
);

add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( ! is_singular( 'movie' ) ) {
			return $robots;
		}
		if ( ! abh_movie_is_indexable( get_queried_object_id() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

/**
 * Pages that exist for the site's own machinery rather than for a reader:
 * registering, a member's library, the search screen, and the privacy policy,
 * which is a legal notice and not something anyone arrives looking for. They
 * belong in neither the index nor the sitemap.
 *
 * @return array<int,string>
 */
function abh_seo_utility_page_slugs() {
	return array( 'register', 'library', 'movie-search', 'privacy-policy-2' );
}

/**
 * @return array<int,int>
 */
function abh_seo_utility_page_ids() {
	$ids = array();
	foreach ( abh_seo_utility_page_slugs() as $slug ) {
		$page = get_page_by_path( $slug );
		if ( $page instanceof WP_Post ) {
			$ids[] = (int) $page->ID;
		}
	}
	return $ids;
}

/**
 * The blog page is a shortcode over the posts, so it has nothing to show while
 * no post is published, and "No blog posts yet." is not a page worth indexing.
 * This flips back on its own the day one is published.
 *
 * @return bool
 */
function abh_seo_blog_page_is_empty() {
	$page = get_page_by_path( 'blog' );
	if ( ! $page instanceof WP_Post || false === strpos( (string) $page->post_content, 'abh_blog_index' ) ) {
		return false;
	}
	$counts = wp_count_posts( 'post' );
	return 0 === ( isset( $counts->publish ) ? (int) $counts->publish : 0 );
}

/**
 * An archive with nothing left in it. The previous version of the site left 778
 * tags and twelve of thirteen categories behind, and every one of them still
 * answered 200 with an empty loop -- so Google indexed those instead of the
 * writeups.
 *
 * @return bool
 */
function abh_seo_archive_is_empty() {
	if ( is_admin() || ! is_archive() ) {
		return false;
	}
	global $wp_query;
	if ( ! $wp_query instanceof WP_Query ) {
		return false;
	}
	return 0 === (int) $wp_query->found_posts;
}

/**
 * An empty archive is not a page: answer 404 so the next crawl drops it instead
 * of filing it again as thin content.
 */
add_action(
	'template_redirect',
	function () {
		if ( is_feed() || is_robots() || is_trackback() ) {
			return;
		}
		if ( ! abh_seo_archive_is_empty() ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	},
	1
);

add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( is_404() || abh_seo_archive_is_empty() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			return $robots;
		}
		if ( is_author() || is_page( abh_seo_utility_page_slugs() ) || ( is_page( 'blog' ) && abh_seo_blog_page_is_empty() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

/**
 * Keep the utility pages out of the page sitemap, and drop the user sitemap
 * entirely: one author means one thin archive that nothing needs to index.
 * The taxonomy sitemaps skip empty terms on their own.
 */
add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args, $post_type ) {
		if ( 'page' !== $post_type ) {
			return $args;
		}
		$ids = abh_seo_utility_page_ids();
		if ( abh_seo_blog_page_is_empty() ) {
			$blog = get_page_by_path( 'blog' );
			if ( $blog instanceof WP_Post ) {
				$ids[] = (int) $blog->ID;
			}
		}
		if ( $ids ) {
			$excluded             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = array_merge( $excluded, $ids );
		}
		return $args;
	},
	10,
	2
);

add_filter(
	'wp_sitemaps_add_provider',
	function ( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	},
	10,
	2
);

/**
 * Canonical URL for the current request, or empty when the request is not a
 * page of its own.
 *
 * @return string
 */
function abh_seo_page_url() {
	if ( is_front_page() ) {
		return home_url( '/' );
	}
	if ( is_singular() ) {
		$url = get_permalink();
		return is_string( $url ) ? $url : '';
	}
	if ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term ) {
			$url = get_term_link( $term );
			return is_string( $url ) ? $url : '';
		}
	}
	return '';
}

/**
 * Canonical URL for a term archive, or empty elsewhere.
 *
 * Core prints rel=canonical on singular pages only, so until now every tag,
 * category and film-category archive went without one and relied on Google
 * picking a URL for it. A paged archive points at itself rather than at page
 * one, which is what Google asks for on a paginated series.
 *
 * @return string
 */
function abh_seo_archive_canonical() {
	if ( ! is_category() && ! is_tag() && ! is_tax() ) {
		return '';
	}
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term ) {
		return '';
	}
	$url = get_term_link( $term );
	if ( ! is_string( $url ) || $url === '' ) {
		return '';
	}
	$paged = (int) get_query_var( 'paged' );
	if ( $paged > 1 ) {
		$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged );
	}
	return $url;
}

/**
 * Pages whose body is a shortcode have no prose of their own to summarise, so
 * they say it here. Every other page still describes itself from its content.
 *
 * @return array<string,string>
 */
function abh_seo_page_description_overrides() {
	return array(
		'movie-index' => 'Every film written up on the site in one sortable table — by title, year, runtime or original language — each with a poster and a page of its own.',
	);
}

/**
 * Description for a page that is not a writeup: the excerpt or the opening
 * words of the page, the term description on an archive, the copy held for a
 * page built from a shortcode, and the tagline when there is nothing else. The
 * front page leads with the site name, so the brand is in the snippet and not
 * only in the title.
 *
 * @return string
 */
function abh_seo_page_description() {
	$text = '';
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			$text = (string) $post->post_excerpt;
			if ( trim( $text ) === '' ) {
				$text = (string) $post->post_content;
			}
		}
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$text = (string) term_description();
	}
	$text = strip_shortcodes( $text );
	$text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
	if ( $text === '' && is_page() ) {
		$overrides = abh_seo_page_description_overrides();
		$slug      = (string) get_post_field( 'post_name', get_queried_object_id() );
		if ( isset( $overrides[ $slug ] ) ) {
			$text = $overrides[ $slug ];
		}
	}
	if ( $text === '' ) {
		$text = trim( (string) get_bloginfo( 'description', 'display' ) );
	}
	if ( $text === '' ) {
		return '';
	}
	if ( is_front_page() ) {
		$name = trim( (string) get_bloginfo( 'name', 'display' ) );
		if ( $name !== '' && stripos( $text, $name ) === false ) {
			$text = $name . ': ' . $text;
		}
	}
	return wp_html_excerpt( $text, 155, '…' );
}

/**
 * Description, share card and, on the front page, the WebSite entity, for every
 * page that is not a writeup. Writeups carry their own, from movie-page.php.
 */
function abh_seo_head_fallback() {
	if ( is_404() || is_search() ) {
		return;
	}
	$url   = abh_seo_page_url();
	$title = wp_get_document_title();
	$desc  = abh_seo_page_description();
	$icon  = get_site_icon_url( 512 );
	$icon  = is_string( $icon ) ? $icon : '';
	if ( is_front_page() ) {
		$site = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'WebSite',
			'name'       => get_bloginfo( 'name', 'display' ),
			'url'        => home_url( '/' ),
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( $desc !== '' ) {
			$site['description'] = $desc;
		}
		if ( $icon !== '' ) {
			$site['publisher'] = array(
				'@type' => 'Organization',
				'name'  => get_bloginfo( 'name', 'display' ),
				'url'   => home_url( '/' ),
				'logo'  => array(
					'@type' => 'ImageObject',
					'url'   => $icon,
				),
			);
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $site, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}
	if ( $desc !== '' ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . "\" />\n";
	}
	echo '<meta property="og:type" content="' . esc_attr( is_singular( 'post' ) ? 'article' : 'website' ) . "\" />\n";
	echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name', 'display' ) ) . "\" />\n";
	if ( $url !== '' ) {
		echo '<meta property="og:url" content="' . esc_url( $url ) . "\" />\n";
	}
	if ( $title !== '' ) {
		echo '<meta property="og:title" content="' . esc_attr( $title ) . "\" />\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $title ) . "\" />\n";
	}
	if ( $desc !== '' ) {
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . "\" />\n";
		echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . "\" />\n";
	}
	if ( $icon !== '' ) {
		echo '<meta property="og:image" content="' . esc_url( $icon ) . "\" />\n";
		echo '<meta name="twitter:image" content="' . esc_url( $icon ) . "\" />\n";
		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
	} else {
		echo '<meta name="twitter:card" content="summary" />' . "\n";
	}
}

add_action(
	'wp_head',
	function () {
		if ( is_front_page() && ! is_singular() ) {
			echo '<link rel="canonical" href="' . esc_url( home_url( '/' ) ) . "\" />\n";
		}
		$archive_canonical = abh_seo_archive_canonical();
		if ( $archive_canonical !== '' ) {
			echo '<link rel="canonical" href="' . esc_url( $archive_canonical ) . "\" />\n";
		}
		if ( ! is_singular( 'movie' ) ) {
			abh_seo_head_fallback();
			return;
		}
		if ( ! abh_movie_is_indexable( get_queried_object_id() ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		$name    = function_exists( 'abh_movie_cf' ) ? abh_movie_cf( 'movie_name' ) : get_the_title( $post_id );
		if ( $name === '' ) {
			return;
		}
		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Movie',
			'name'     => $name,
			'url'      => function_exists( 'abh_public_permalink' ) ? abh_public_permalink( $post_id ) : get_permalink( $post_id ),
		);
		$date = function_exists( 'abh_movie_cf' ) ? abh_movie_cf( 'release_date' ) : '';
		if ( $date === '' && function_exists( 'abh_movie_cf' ) ) {
			$date = abh_movie_cf( 'release_year' );
		}
		if ( $date !== '' ) {
			$schema['datePublished'] = $date;
		}
		$desc = function_exists( 'abh_movie_editorial' ) ? abh_movie_editorial( $post_id, true ) : '';
		if ( $desc === '' && function_exists( 'abh_movie_cf' ) ) {
			$desc = abh_movie_cf( 'overview' );
		}
		$desc = trim( wp_strip_all_tags( (string) $desc ) );
		if ( $desc !== '' ) {
			if ( function_exists( 'mb_substr' ) ) {
				$desc = mb_substr( $desc, 0, 300 );
			} else {
				$desc = substr( $desc, 0, 300 );
			}
			$schema['description'] = $desc;
		}
		$image = function_exists( 'abh_movie_poster_source_url' ) ? abh_movie_poster_source_url( $post_id ) : '';
		if ( $image === '' && function_exists( 'abh_movie_cf' ) ) {
			$image = abh_movie_cf( 'poster_url' );
		}
		if ( $image !== '' && function_exists( 'abh_public_media_url' ) ) {
			$image = abh_public_media_url( $image );
		}
		if ( $image !== '' ) {
			$schema['image'] = $image;
		}
		$director = function_exists( 'abh_movie_cf' ) ? abh_movie_cf( 'director' ) : '';
		if ( $director !== '' ) {
			$people = array();
			foreach ( preg_split( '/\s*,\s*/', $director ) as $person ) {
				$person = trim( (string) $person );
				if ( $person === '' ) {
					continue;
				}
				$people[] = array(
					'@type' => 'Person',
					'name'  => $person,
				);
			}
			if ( count( $people ) === 1 ) {
				$schema['director'] = $people[0];
			} elseif ( $people ) {
				$schema['director'] = $people;
			}
		}
		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	},
	2
);

add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args, $post_type ) {
		if ( $post_type === 'page' ) {
			$skip = array();
			foreach ( array_keys( abh_seo_legacy_paths() ) as $slug ) {
				$page = get_page_by_path( $slug );
				if ( $page ) {
					$skip[] = (int) $page->ID;
				}
			}
			if ( $skip ) {
				$args['post__not_in'] = isset( $args['post__not_in'] ) ? array_merge( (array) $args['post__not_in'], $skip ) : $skip;
			}
			return $args;
		}
		if ( $post_type !== 'movie' ) {
			return $args;
		}
		$ids              = abh_seo_sitemap_movie_ids();
		$args['post__in'] = $ids ? $ids : array( 0 );
		unset( $args['meta_query'] );
		return $args;
	},
	10,
	2
);

/**
 * The movie pages the sitemap advertises, in one query.
 *
 * This is `abh_movie_is_indexable()` in SQL: a published film with a writeup
 * that is neither a draft nor held, or a catalog page a reader has commented
 * on. Asking it post by post would be a handful of meta reads for every film
 * on the site and the sitemap is asked for pages of them, so the rule is
 * written once here instead. Anything that changes it owes this query a look.
 *
 * @return array<int,int>
 */
function abh_seo_sitemap_movie_ids() {
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} ed ON ed.post_id = p.ID AND ed.meta_key = 'abh_editorial' AND TRIM(ed.meta_value) <> ''
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} d WHERE d.post_id = p.ID AND d.meta_key = 'abh_writeup_draft' AND d.meta_value = '1' )
			AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} h WHERE h.post_id = p.ID AND h.meta_key = 'abh_writeup_hold_until' AND CAST(h.meta_value AS SIGNED) > %d )
			AND (
				ed.post_id IS NOT NULL
				OR EXISTS ( SELECT 1 FROM {$wpdb->comments} c WHERE c.comment_post_ID = p.ID AND c.comment_approved = '1' AND c.comment_type = 'comment' )
			)",
			time()
		)
	);
	return array_map( 'intval', (array) $ids );
}

/**
 * Title => permalink for published writeups, longest title first.
 *
 * @return array<string,string>
 */
function abh_seo_movie_link_index() {
	$cached = get_transient( 'abh_seo_movie_links' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$ids = $wpdb->get_col(
		"SELECT p.ID FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} ed ON ed.post_id = p.ID AND ed.meta_key = 'abh_editorial' AND TRIM(ed.meta_value) <> ''
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'"
	);
	$links = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( ! abh_movie_is_indexable( $id ) ) {
			continue;
		}
		$name = get_post_meta( $id, 'cf_movie_name', true );
		if ( ! is_string( $name ) || trim( $name ) === '' ) {
			$name = get_the_title( $id );
		}
		$name = trim( wp_strip_all_tags( (string) $name ) );
		$words = preg_split( '/\s+/', $name );
		$words = is_array( $words ) ? $words : array();
		if ( strlen( $name ) < 8 ) {
			continue;
		}
		if ( count( $words ) < 2 && strlen( $name ) < 12 ) {
			continue;
		}
		$url = get_permalink( $id );
		if ( is_string( $url ) && $url !== '' ) {
			$links[ $name ] = $url;
		}
	}
	uksort(
		$links,
		function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	set_transient( 'abh_seo_movie_links', $links, 12 * HOUR_IN_SECONDS );
	return $links;
}

add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$links = abh_seo_movie_link_index();
		if ( ! $links ) {
			return $content;
		}
		$parts = preg_split( '/(<a\b[^>]*>.*?<\/a>|<[^>]+>)/is', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $content;
		}
		$used = 0;
		foreach ( $links as $title => $url ) {
			if ( $used >= 6 ) {
				break;
			}
			$pattern = '/(?<![\p{L}\p{N}])(' . preg_quote( $title, '/' ) . ')(?![\p{L}\p{N}])/iu';
			for ( $i = 0; $i < count( $parts ); $i += 2 ) {
				if ( ! isset( $parts[ $i ] ) || $parts[ $i ] === '' ) {
					continue;
				}
				$replaced = preg_replace( $pattern, '<a href="' . esc_url( $url ) . '">$1</a>', $parts[ $i ], 1, $count );
				if ( $count > 0 && is_string( $replaced ) ) {
					$parts[ $i ] = $replaced;
					$used++;
					break;
				}
			}
		}
		return implode( '', $parts );
	},
	12
);
