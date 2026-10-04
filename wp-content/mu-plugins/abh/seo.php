<?php
/**
 * Indexing: title URLs for published writeups, noindex for catalog pages,
 * canonicals, Movie schema, and redirects off duplicate pages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Published writeup Google should keep. Catalog pages and drafts stay out.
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
	if ( ! function_exists( 'abh_movie_has_writeup' ) || ! abh_movie_has_writeup( $post_id ) ) {
		return false;
	}
	if ( function_exists( 'abh_writeup_is_unpublished' ) && abh_writeup_is_unpublished( $post_id ) ) {
		return false;
	}
	return true;
}

/**
 * Regular posts are parked here, not published — the real blog comes later.
 * While true, posts, their archives and the blog hub stay out of the index
 * and out of the sitemap. Filter abh_seo_hide_blog_posts to false to bring
 * them back.
 *
 * @return bool
 */
function abh_seo_hide_blog_posts() {
	return (bool) apply_filters( 'abh_seo_hide_blog_posts', true );
}

/**
 * Taxonomies that only describe regular posts.
 *
 * @return string[]
 */
function abh_seo_post_taxonomies() {
	return array( 'category', 'post_tag' );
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
	if ( abh_movie_is_indexable( $post_id ) ) {
		abh_movie_ensure_public_slug( $post_id );
	}
	delete_transient( 'abh_seo_movie_links' );
}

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

add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( ! abh_seo_hide_blog_posts() ) {
			return $robots;
		}
		$hide = is_singular( 'post' ) || is_category() || is_tag() || is_date();
		if ( ! $hide && is_page() ) {
			$page = get_queried_object();
			$hide = $page instanceof WP_Post && $page->post_name === 'blog';
		}
		if ( $hide ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

add_action(
	'wp_head',
	function () {
		if ( is_front_page() && ! is_singular() ) {
			echo '<link rel="canonical" href="' . esc_url( home_url( '/' ) ) . "\" />\n";
		}
		if ( ! is_singular( 'movie' ) || ! abh_movie_is_indexable( get_queried_object_id() ) ) {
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
		if ( $post_type === 'post' && abh_seo_hide_blog_posts() ) {
			$args['post__in'] = array( 0 );
			return $args;
		}
		if ( $post_type === 'page' ) {
			$skip = array();
			if ( abh_seo_hide_blog_posts() ) {
				$blog = get_page_by_path( 'blog' );
				if ( $blog ) {
					$skip[] = (int) $blog->ID;
				}
			}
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
		$args['meta_query'] = array(
			'relation' => 'AND',
			array(
				'key'     => 'abh_editorial',
				'value'   => '',
				'compare' => '!=',
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'abh_writeup_draft',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'abh_writeup_draft',
					'value'   => '1',
					'compare' => '!=',
				),
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => 'abh_writeup_hold_until',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'abh_writeup_hold_until',
					'value'   => time(),
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			),
		);
		return $args;
	},
	10,
	2
);

add_filter(
	'wp_sitemaps_posts_pre_max_num_pages',
	function ( $max, $post_type ) {
		if ( $post_type === 'post' && abh_seo_hide_blog_posts() ) {
			return 0;
		}
		return $max;
	},
	10,
	2
);

add_filter(
	'wp_sitemaps_taxonomies_query_args',
	function ( $args, $taxonomy ) {
		if ( abh_seo_hide_blog_posts() && in_array( $taxonomy, abh_seo_post_taxonomies(), true ) ) {
			$args['include'] = array( 0 );
		}
		return $args;
	},
	10,
	2
);

add_filter(
	'wp_sitemaps_taxonomies_pre_max_num_pages',
	function ( $max, $taxonomy ) {
		if ( abh_seo_hide_blog_posts() && in_array( $taxonomy, abh_seo_post_taxonomies(), true ) ) {
			return 0;
		}
		return $max;
	},
	10,
	2
);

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
