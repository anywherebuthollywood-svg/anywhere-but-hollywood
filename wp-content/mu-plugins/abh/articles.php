<?php
/**
 * Public editorial articles: CPT, archive, singles, homepage row, nav, film links.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_article_post_type() {
	return 'abh_article';
}

function abh_article_taxonomy() {
	return 'article_category';
}

function abh_article_categories() {
	return array(
		'essay'     => __( 'Essay', 'abh' ),
		'deep-dive' => __( 'Deep dive', 'abh' ),
		'list'      => __( 'List', 'abh' ),
		'review'    => __( 'Review', 'abh' ),
		'news'      => __( 'News', 'abh' ),
	);
}

function abh_articles_url() {
	return home_url( '/articles/' );
}

add_action(
	'init',
	function () {
		register_post_type(
			abh_article_post_type(),
			array(
				'labels'              => array(
					'name'          => __( 'Articles', 'abh' ),
					'singular_name' => __( 'Article', 'abh' ),
					'add_new_item'  => __( 'Add article', 'abh' ),
					'edit_item'     => __( 'Edit article', 'abh' ),
					'menu_name'     => __( 'Articles', 'abh' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_nav_menus'   => true,
				'show_in_rest'        => true,
				'exclude_from_search' => false,
				'has_archive'         => 'articles',
				'hierarchical'        => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'rewrite'             => array(
					'slug'       => 'articles',
					'with_front' => false,
				),
				'supports'            => array( 'title', 'editor', 'thumbnail', 'excerpt', 'author', 'custom-fields' ),
				'menu_icon'           => 'dashicons-media-document',
			)
		);
		register_taxonomy(
			abh_article_taxonomy(),
			abh_article_post_type(),
			array(
				'labels'            => array(
					'name'          => __( 'Article categories', 'abh' ),
					'singular_name' => __( 'Article category', 'abh' ),
				),
				'public'            => true,
				'hierarchical'      => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array(
					'slug'         => 'article-category',
					'with_front'   => false,
					'hierarchical' => true,
				),
			)
		);
		$ver = '2';
		if ( ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) && get_option( 'abh_articles_rewrite_v' ) !== $ver ) {
			flush_rewrite_rules( false );
			update_option( 'abh_articles_rewrite_v', $ver, false );
		}
	},
	5
);

add_action(
	'init',
	function () {
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return;
		}
		foreach ( abh_article_categories() as $slug => $label ) {
			if ( ! term_exists( $slug, abh_article_taxonomy() ) ) {
				wp_insert_term( $label, abh_article_taxonomy(), array( 'slug' => $slug ) );
			}
		}
		abh_articles_seed_dummies();
		abh_articles_assign_sample_covers();
	},
	20
);

function abh_article_film_ids( $post_id ) {
	$raw = get_post_meta( (int) $post_id, 'abh_films_mentioned', true );
	if ( is_array( $raw ) ) {
		return array_values( array_filter( array_map( 'intval', $raw ) ) );
	}
	return array_values( array_filter( array_map( 'intval', explode( ',', (string) $raw ) ) ) );
}

function abh_article_category_label( $post_id ) {
	$terms = get_the_terms( (int) $post_id, abh_article_taxonomy() );
	if ( is_wp_error( $terms ) || empty( $terms ) ) {
		return '';
	}
	return (string) $terms[0]->name;
}

function abh_article_cover_url( $post_id ) {
	$url = get_the_post_thumbnail_url( (int) $post_id, 'large' );
	if ( $url ) {
		return $url;
	}
	$sample = trim( (string) get_post_meta( (int) $post_id, 'abh_sample_cover', true ) );
	return $sample !== '' ? $sample : '';
}

function abh_articles_movie_still_url( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return '';
	}
	$back = trim( (string) get_post_meta( $movie_id, 'cf_backdrop_url', true ) );
	if ( $back !== '' ) {
		return $back;
	}
	$path = trim( (string) get_post_meta( $movie_id, 'cf_backdrop_path', true ) );
	if ( $path !== '' ) {
		if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
			return $path;
		}
		if ( $path[0] !== '/' ) {
			$path = '/' . $path;
		}
		return 'https://image.tmdb.org/t/p/w780' . $path;
	}
	return function_exists( 'abh_movie_catalog_poster_url' ) ? (string) abh_movie_catalog_poster_url( $movie_id ) : '';
}

function abh_articles_sample_still_urls( $n = 8 ) {
	$n = max( 1, (int) $n );
	$q = new WP_Query(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 60,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$urls = array();
	foreach ( (array) $q->posts as $id ) {
		$url = abh_articles_movie_still_url( (int) $id );
		if ( $url === '' || in_array( $url, $urls, true ) ) {
			continue;
		}
		$urls[] = $url;
		if ( count( $urls ) >= $n ) {
			break;
		}
	}
	return $urls;
}

function abh_articles_assign_sample_covers() {
	if ( get_option( 'abh_articles_covers_v' ) === '1' ) {
		return;
	}
	$urls = abh_articles_sample_still_urls( 8 );
	if ( ! $urls ) {
		return;
	}
	$q = new WP_Query(
		array(
			'post_type'      => abh_article_post_type(),
			'post_status'    => 'any',
			'posts_per_page' => 50,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$i = 0;
	foreach ( (array) $q->posts as $id ) {
		$id = (int) $id;
		if ( $id < 1 || get_post_thumbnail_id( $id ) ) {
			continue;
		}
		update_post_meta( $id, 'abh_sample_cover', $urls[ $i % count( $urls ) ] );
		$i++;
	}
	update_option( 'abh_articles_covers_v', '1', false );
}

function abh_articles_query( $args = array() ) {
	$cat = isset( $args['category'] ) ? sanitize_title( (string) $args['category'] ) : '';
	$q   = array(
		'post_type'      => abh_article_post_type(),
		'post_status'    => 'publish',
		'posts_per_page' => isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 12,
		'paged'          => isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	if ( $cat !== '' && $cat !== 'all' ) {
		$q['tax_query'] = array(
			array(
				'taxonomy' => abh_article_taxonomy(),
				'field'    => 'slug',
				'terms'    => $cat,
			),
		);
	}
	return new WP_Query( $q );
}

function abh_articles_seed_movie_ids( $n = 4 ) {
	$q = new WP_Query(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => (int) $n,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	return array_map( 'intval', (array) $q->posts );
}

function abh_articles_dummy_paragraphs() {
	return array(
		'<p>Dummy copy for layout. Cult, independent, and international cinema lives in the gaps between the posters everyone already knows. This paragraph is placeholder text so the article template, cards, and sharing strip can be judged with real length instead of an empty editor.</p>',
		'<p>When a title is mentioned in a finished piece it should link into the catalog. Until those links are wired per film, this dummy body keeps the type scale, measure, and gold link treatment visible on staging.</p>',
		'<p>Lists, essays, deep dives, reviews, and news all share this column. Swap this copy for the real piece; the headline, category, date, and films-mentioned row are already in the chrome.</p>',
		'<p>More dummy text: restoration notes, festival rumors, and the kind of production gossip that never belongs in a plot synopsis. Keep scrolling past the share row to the posters this article would tag.</p>',
	);
}

function abh_articles_seed_dummies() {
	if ( get_option( 'abh_articles_seeded' ) === '1' ) {
		return;
	}
	$have = (int) wp_count_posts( abh_article_post_type() )->publish;
	if ( $have > 0 ) {
		update_option( 'abh_articles_seeded', '1', false );
		return;
	}
	$films = abh_articles_seed_movie_ids( 4 );
	$names = array();
	foreach ( $films as $mid ) {
		$name = (string) get_post_meta( $mid, 'cf_movie_name', true );
		if ( $name === '' ) {
			$name = get_the_title( $mid );
		}
		if ( $name !== '' ) {
			$names[] = $name;
		}
	}
	$mention = $names
		? '<p>Dummy catalog links in this piece: ' . esc_html( implode( ', ', $names ) ) . '.</p>'
		: '';
	$body = $mention . implode( "\n", abh_articles_dummy_paragraphs() );
	$now   = time();
	$items = array(
		array(
			'title'    => 'The lost psychedelia of Czech New Wave animation',
			'slug'     => 'lost-psychedelia-czech-new-wave-animation',
			'cat'      => 'essay',
			'excerpt'  => 'Dummy deck: how a handful of animated features treated color, bureaucracy, and dream logic as the same material.',
			'days_ago' => 1,
		),
		array(
			'title'    => 'How a midnight restoration found its missing reel',
			'slug'     => 'midnight-restoration-missing-reel',
			'cat'      => 'deep-dive',
			'excerpt'  => 'Dummy deck: lab notes, a mislabeled can, and the quiet work that puts a film back in front of people.',
			'days_ago' => 5,
		),
		array(
			'title'    => 'Ten films that never needed a sequel',
			'slug'     => 'ten-films-that-never-needed-a-sequel',
			'cat'      => 'list',
			'excerpt'  => 'Dummy deck: closed endings, stubborn worlds, and the pleasure of leaving the theater with nothing left to pitch.',
			'days_ago' => 8,
		),
		array(
			'title'    => 'A stubborn little ghost story, reviewed',
			'slug'     => 'stubborn-little-ghost-story-reviewed',
			'cat'      => 'review',
			'excerpt'  => 'Dummy deck: the scares are modest; the aftertaste is not. Placeholder review copy for the template.',
			'days_ago' => 12,
		),
		array(
			'title'    => 'A 35mm print is touring three cities in April',
			'slug'     => '35mm-print-touring-three-cities-april',
			'cat'      => 'news',
			'excerpt'  => 'Dummy deck: dates, venues, and the usual reminder that the trailer is not the film.',
			'days_ago' => 16,
		),
	);
	$user = (int) get_current_user_id();
	if ( $user < 1 ) {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$user   = ! empty( $admins ) ? (int) $admins[0] : 1;
	}
	foreach ( $items as $item ) {
		$id = wp_insert_post(
			array(
				'post_type'    => abh_article_post_type(),
				'post_status'  => 'publish',
				'post_title'   => $item['title'],
				'post_name'    => $item['slug'],
				'post_content' => $body,
				'post_excerpt' => $item['excerpt'],
				'post_author'  => $user,
				'post_date'    => gmdate( 'Y-m-d H:i:s', $now - ( $item['days_ago'] * DAY_IN_SECONDS ) ),
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			continue;
		}
		wp_set_object_terms( (int) $id, $item['cat'], abh_article_taxonomy() );
		if ( $films ) {
			update_post_meta( (int) $id, 'abh_films_mentioned', ',' . implode( ',', $films ) . ',' );
		}
	}
	update_option( 'abh_articles_seeded', '1', false );
	delete_option( 'abh_articles_covers_v' );
	abh_articles_assign_sample_covers();
}

function abh_article_link_films_in_html( $html, $film_ids ) {
	$film_ids = array_values( array_filter( array_map( 'intval', (array) $film_ids ) ) );
	if ( ! $film_ids ) {
		return $html;
	}
	foreach ( $film_ids as $mid ) {
		$name = (string) get_post_meta( $mid, 'cf_movie_name', true );
		if ( $name === '' ) {
			$name = get_the_title( $mid );
		}
		if ( $name === '' ) {
			continue;
		}
		$url  = get_permalink( $mid );
		$link = '<a class="film-link" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
		$html = preg_replace( '/' . preg_quote( $name, '/' ) . '/', $link, $html, 1 );
	}
	return $html;
}

function abh_article_card_markup( $post ) {
	$post = get_post( $post );
	if ( ! $post ) {
		return '';
	}
	$url   = get_permalink( $post );
	$tag   = abh_article_category_label( $post->ID );
	$cover = abh_article_cover_url( $post->ID );
	$date  = get_the_date( 'M j, Y', $post );
	$html  = '<a class="article-card" href="' . esc_url( $url ) . '">';
	if ( $cover !== '' ) {
		$html .= '<img class="article-card-image" src="' . esc_url( $cover ) . '" alt="" loading="lazy" />';
	} else {
		$html .= '<span class="article-card-image article-card-image-ph" aria-hidden="true"></span>';
	}
	$html .= '<span class="article-card-body">';
	if ( $tag !== '' ) {
		$html .= '<span class="article-card-tag">' . esc_html( $tag ) . '</span>';
	}
	$html .= '<span class="article-card-title">' . esc_html( get_the_title( $post ) ) . '</span>';
	$html .= '<span class="article-card-date">' . esc_html( $date ) . '</span>';
	$html .= '</span>';
	$html .= '</a>';
	return $html;
}

function abh_home_editors_row_markup() {
	$q = abh_articles_query( array( 'posts_per_page' => 3 ) );
	if ( ! $q->have_posts() ) {
		return '';
	}
	$n     = min( 3, max( 1, (int) $q->post_count ) );
	$id    = 'abh-front-editors-label';
	$html  = '<section class="abh-front-editors is-n' . (int) $n . '" aria-labelledby="' . esc_attr( $id ) . '">';
	$html .= '<div class="articles-section-header">';
	$html .= '<h2 id="' . esc_attr( $id ) . '" class="articles-section-label">';
	$html .= '<a class="abh-front-section-link" href="' . esc_url( abh_articles_url() ) . '">' . esc_html__( 'From the editors', 'abh' ) . '</a>';
	$html .= '</h2>';
	$html .= '<a class="articles-see-all" href="' . esc_url( abh_articles_url() ) . '">' . esc_html__( 'See all articles', 'abh' ) . ' →</a>';
	$html .= '</div>';
	$html .= '<div class="articles-row">';
	while ( $q->have_posts() ) {
		$q->the_post();
		$html .= abh_article_card_markup( get_post() );
	}
	wp_reset_postdata();
	$html .= '</div></section>';
	return $html;
}

function abh_articles_archive_markup() {
	$cat   = isset( $_GET['article_category'] ) ? sanitize_title( wp_unslash( (string) $_GET['article_category'] ) ) : '';
	$paged = max( 1, (int) get_query_var( 'paged' ), (int) get_query_var( 'page' ) );
	$q     = abh_articles_query(
		array(
			'posts_per_page' => 12,
			'paged'          => $paged,
			'category'       => $cat,
		)
	);
	$html  = '<section class="abh-articles-archive">';
	$html .= '<div class="abh-articles-archive-head">';
	$html .= '<h1 class="abh-articles-archive-title">' . esc_html__( 'Articles', 'abh' ) . '</h1>';
	$html .= '<div class="article-filter-pills" role="navigation" aria-label="' . esc_attr__( 'Article categories', 'abh' ) . '">';
	$all_on = $cat === '' || $cat === 'all';
	$html  .= '<a class="article-filter-pill' . ( $all_on ? ' active' : '' ) . '" href="' . esc_url( abh_articles_url() ) . '">' . esc_html__( 'All', 'abh' ) . '</a>';
	foreach ( abh_article_categories() as $slug => $label ) {
		$on    = $cat === $slug;
		$href  = add_query_arg( 'article_category', $slug, abh_articles_url() );
		$html .= '<a class="article-filter-pill' . ( $on ? ' active' : '' ) . '" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
	}
	$html .= '</div></div>';
	if ( ! $q->have_posts() ) {
		$html .= '<p class="abh-articles-empty">' . esc_html__( 'No articles in this category yet.', 'abh' ) . '</p>';
		$html .= '</section>';
		return $html;
	}
	$html .= '<div class="articles-grid">';
	while ( $q->have_posts() ) {
		$q->the_post();
		$html .= abh_article_card_markup( get_post() );
	}
	wp_reset_postdata();
	$html .= '</div>';
	if ( (int) $q->max_num_pages > $paged ) {
		$next = add_query_arg(
			array_filter(
				array(
					'article_category' => $cat !== '' ? $cat : null,
					'paged'            => $paged + 1,
				)
			),
			abh_articles_url()
		);
		$html .= '<p class="abh-articles-more"><a class="article-filter-pill" href="' . esc_url( $next ) . '">' . esc_html__( 'Load more', 'abh' ) . '</a></p>';
	}
	$html .= '</section>';
	return $html;
}

function abh_article_mentioned_films_markup( $post_id ) {
	$ids = abh_article_film_ids( $post_id );
	if ( ! $ids ) {
		return '';
	}
	$html  = '<section class="article-mentioned-films" aria-label="' . esc_attr__( 'Films mentioned', 'abh' ) . '">';
	$html .= '<h2 class="section-label">' . esc_html__( 'Films mentioned', 'abh' ) . '</h2>';
	$html .= '<div class="article-mentioned-row">';
	foreach ( $ids as $mid ) {
		$row = function_exists( 'abh_movie_index_row' ) ? abh_movie_index_row( $mid ) : null;
		if ( ! $row ) {
			continue;
		}
		$name = $row['name'];
		$year = $row['year'];
		$label = $name . ( $year !== '' ? ' (' . $year . ')' : '' );
		$html .= '<a class="article-mentioned-poster" href="' . esc_url( $row['url'] ) . '" title="' . esc_attr( $label ) . '">';
		if ( $row['poster'] !== '' ) {
			$html .= '<img src="' . esc_url( $row['poster'] ) . '" alt="' . esc_attr( $label ) . '" loading="lazy" />';
		} else {
			$html .= '<span>' . esc_html( $name ) . '</span>';
		}
		$html .= '</a>';
	}
	$html .= '</div></section>';
	return $html;
}

function abh_article_share_markup( $post ) {
	$url   = get_permalink( $post );
	$title = get_the_title( $post );
	$x     = 'https://twitter.com/intent/tweet?text=' . rawurlencode( $title ) . '&url=' . rawurlencode( $url );
	$fb    = 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url );
	$html  = '<div class="article-share">';
	$html .= '<span class="article-share-label">' . esc_html__( 'Share', 'abh' ) . '</span>';
	$html .= '<a href="' . esc_url( $x ) . '" rel="noopener noreferrer" target="_blank">𝕏</a>';
	$html .= '<a href="' . esc_url( $fb ) . '" rel="noopener noreferrer" target="_blank">Facebook</a>';
	$html .= '<button type="button" class="article-share-copy" data-url="' . esc_attr( $url ) . '">🔗</button>';
	$html .= '</div>';
	return $html;
}

function abh_article_single_markup() {
	$post = get_post();
	if ( ! $post ) {
		return '';
	}
	$tag    = abh_article_category_label( $post->ID );
	$cover  = abh_article_cover_url( $post->ID );
	$author = get_the_author_meta( 'display_name', (int) $post->post_author );
	if ( $author === '' ) {
		$author = 'Adam';
	}
	$date = get_the_date( 'F j, Y', $post );
	$html = '<article class="abh-article-single">';
	if ( $cover !== '' ) {
		$html .= '<img class="article-hero" src="' . esc_url( $cover ) . '" alt="" />';
	} else {
		$html .= '<div class="article-hero article-hero-ph" aria-hidden="true"></div>';
	}
	if ( $tag !== '' ) {
		$html .= '<p class="article-category-tag">' . esc_html( $tag ) . '</p>';
	}
	$html .= '<h1 class="article-headline">' . esc_html( get_the_title( $post ) ) . '</h1>';
	$sub   = (string) get_post_meta( $post->ID, 'abh_subtitle', true );
	if ( $sub !== '' ) {
		$html .= '<p class="article-deck">' . esc_html( $sub ) . '</p>';
	}
	$html .= '<p class="article-byline">' . esc_html( sprintf( 'by %s · %s', $author, $date ) ) . '</p>';
	$body  = apply_filters( 'the_content', $post->post_content );
	$body  = abh_article_link_films_in_html( $body, abh_article_film_ids( $post->ID ) );
	$html .= '<div class="article-body">' . $body . '</div>';
	$html .= abh_article_share_markup( $post );
	$html .= abh_article_mentioned_films_markup( $post->ID );
	$html .= '</article>';
	return $html;
}

function abh_articles_about_film_markup( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return '';
	}
	$q = new WP_Query(
		array(
			'post_type'      => abh_article_post_type(),
			'post_status'    => 'publish',
			'posts_per_page' => 6,
			'meta_query'     => array(
				array(
					'key'     => 'abh_films_mentioned',
					'value'   => ',' . $movie_id . ',',
					'compare' => 'LIKE',
				),
			),
		)
	);
	if ( ! $q->have_posts() ) {
		return '';
	}
	$html  = '<section class="movie-page-articles" aria-label="' . esc_attr__( 'Articles about this film', 'abh' ) . '">';
	$html .= '<h2 class="movie-page-articles-title">' . esc_html__( 'Articles about this film', 'abh' ) . '</h2>';
	while ( $q->have_posts() ) {
		$q->the_post();
		$p    = get_post();
		$tag  = abh_article_category_label( $p->ID );
		$date = get_the_date( 'M j', $p );
		$html .= '<a class="movie-page-article-row" href="' . esc_url( get_permalink( $p ) ) . '">';
		$html .= '<span class="movie-page-article-meta">' . esc_html( trim( $tag . ' · ' . $date, ' ·' ) ) . '</span>';
		$html .= '<span class="movie-page-article-title">' . esc_html( get_the_title( $p ) ) . '</span>';
		$html .= '</a>';
	}
	wp_reset_postdata();
	$html .= '</section>';
	return $html;
}

function abh_articles_nav_link_markup() {
	$on = is_post_type_archive( abh_article_post_type() ) || is_singular( abh_article_post_type() );
	return '<a class="articles-nav-link' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( abh_articles_url() ) . '">' . esc_html__( 'Articles', 'abh' ) . '</a>';
}

add_filter(
	'template_include',
	function ( $template ) {
		if ( is_singular( abh_article_post_type() ) ) {
			$path = __DIR__ . '/templates/article-single.php';
			return file_exists( $path ) ? $path : $template;
		}
		if ( is_post_type_archive( abh_article_post_type() ) ) {
			$path = __DIR__ . '/templates/articles-archive.php';
			return file_exists( $path ) ? $path : $template;
		}
		return $template;
	},
	40
);

add_filter(
	'body_class',
	function ( $classes ) {
		if ( is_singular( abh_article_post_type() ) ) {
			$classes[] = 'abh-article-page';
			$classes[] = 'abh-front-page';
		}
		if ( is_post_type_archive( abh_article_post_type() ) ) {
			$classes[] = 'abh-articles-page';
			$classes[] = 'abh-front-page';
		}
		return $classes;
	}
);

add_action(
	'wp_head',
	function () {
		if ( ! is_singular( abh_article_post_type() ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$title = get_the_title( $post );
		$desc  = wp_strip_all_tags( $post->post_excerpt !== '' ? $post->post_excerpt : wp_trim_words( $post->post_content, 28 ) );
		$url   = get_permalink( $post );
		$img   = abh_article_cover_url( $post->ID );
		$tag   = abh_article_category_label( $post->ID );
		$iso   = get_post_time( 'c', true, $post );
		$author = get_the_author_meta( 'display_name', (int) $post->post_author );
		echo '<meta property="og:type" content="article" />' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		if ( $img !== '' ) {
			echo '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
			echo '<meta name="twitter:image" content="' . esc_url( $img ) . '" />' . "\n";
		}
		echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		echo '<meta property="og:site_name" content="Anywhere But Hollywood" />' . "\n";
		echo '<meta property="article:published_time" content="' . esc_attr( $iso ) . '" />' . "\n";
		if ( $author !== '' ) {
			echo '<meta property="article:author" content="' . esc_attr( $author ) . '" />' . "\n";
		}
		if ( $tag !== '' ) {
			echo '<meta property="article:section" content="' . esc_attr( $tag ) . '" />' . "\n";
		}
		echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
		echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		echo '<link rel="canonical" href="' . esc_url( $url ) . '" />' . "\n";
	},
	6
);

add_action(
	'wp_head',
	function () {
		if ( is_admin() ) {
			return;
		}
		if ( is_singular( abh_article_post_type() ) || is_post_type_archive( abh_article_post_type() ) ) {
			if ( function_exists( 'abh_library_loop_head_css' ) ) {
				echo '<style id="abh-articles-loop-css">' . abh_library_loop_head_css() . '</style>' . "\n";
			}
		}
		echo '<style id="abh-articles-css">'
			. '.abh-front-editors{width:100%;margin:0 0 1.1rem;padding:0 16px 1.1rem;box-sizing:border-box;border-bottom:1px solid #2a3a4a;}'
			. '.articles-section-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;gap:12px;}'
			. '.abh-front-page .abh-front-editors .articles-section-header{position:relative;z-index:3;min-height:48px;margin-bottom:8px;column-gap:min(240px,28vw);align-items:center;}'
			. '.abh-front-page .abh-front-editors .articles-section-label{width:auto!important;max-width:42%;flex:0 1 auto;float:none;clear:none;height:auto;padding:0;background:transparent;border:0;}'
			. '.articles-section-label,h2.articles-section-label,html[data-abh-theme="dark"] .articles-section-label,html[data-abh-theme="dark"] h2.articles-section-label{margin:0;color:#9aa8b3!important;font-family:"DM Sans",system-ui,sans-serif;font-size:15px!important;font-weight:600!important;letter-spacing:0;text-transform:none;line-height:1.2;}'
			. '.articles-section-label .abh-front-section-link,html[data-abh-theme="dark"] .articles-section-label .abh-front-section-link,html[data-abh-theme="dark"] .entry-content .articles-section-label a.abh-front-section-link{color:#9aa8b3!important;font:inherit;letter-spacing:inherit;text-decoration:none;}'
			. '.articles-section-label:hover .abh-front-section-link,.articles-section-label .abh-front-section-link:hover,.articles-section-label .abh-front-section-link:focus-visible,html[data-abh-theme="dark"] .entry-content .articles-section-label a.abh-front-section-link:hover,html[data-abh-theme="dark"] .entry-content .articles-section-label a.abh-front-section-link:focus-visible,html[data-abh-theme="dark"] h2.articles-section-label:hover .abh-front-section-link{color:#F4C15A!important;outline:none;}'
			. '.articles-see-all,html[data-abh-theme="dark"] a.articles-see-all,html[data-abh-theme="dark"] a.articles-see-all:link,html[data-abh-theme="dark"] a.articles-see-all:visited,html[data-abh-theme="dark"] .entry-content a.articles-see-all{flex:0 0 auto;color:#9aa8b3!important;font-family:"DM Sans",system-ui,sans-serif;font-size:15px!important;font-weight:600!important;letter-spacing:0;text-decoration:none;white-space:nowrap;line-height:1.2;}'
			. '.articles-see-all:hover,.articles-see-all:focus-visible,html[data-abh-theme="dark"] a.articles-see-all:hover,html[data-abh-theme="dark"] a.articles-see-all:focus-visible,html[data-abh-theme="dark"] .entry-content a.articles-see-all:hover{color:#F4C15A!important;opacity:1;outline:none;}'
			. '.articles-row{display:flex;gap:12px;}'
			. '.abh-front-editors.is-n2 .articles-row{display:grid;grid-template-columns:1fr 1fr;}'
			. '.article-card{flex:1;min-width:0;display:flex;flex-direction:column;background:transparent;border:0;border-radius:0;overflow:visible;text-decoration:none;color:inherit;}'
			. '.article-card:hover{border-color:transparent;transform:none;}'
			. '.article-card-image{display:block;width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;object-position:center;background:#14222b;border:1px solid rgba(201,140,40,.5);border-radius:8px;box-sizing:border-box;}'
			. '.article-card:hover .article-card-image,.article-card:focus-visible .article-card-image{border-color:#F4C15A;}'
			. '.abh-front-editors.is-n1 .article-card-image{height:auto;aspect-ratio:2.35/1;min-height:280px;max-height:420px;}'
			. '.abh-front-editors.is-n1 .article-card-title{font-size:18px;-webkit-line-clamp:3;}'
			. '.abh-front-editors.is-n2 .article-card-image{height:auto;}'
			. '.article-card-image-ph,.article-hero-ph{background:linear-gradient(135deg,#1a2a34,#243040 55%,#1c2834);}'
			. '.article-card-body{display:flex;flex-direction:column;padding:.7rem 0 .25rem;}'
			. '.article-card-tag{font-size:10px;color:#F4C15A;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;}'
			. '.article-card-title{font-size:1.05rem;font-weight:700;color:#eef4f8;line-height:1.3;margin:0 0 .25rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}'
			. '.article-card:hover .article-card-title,.article-card:focus-visible .article-card-title{color:#F4C15A;}'
			. '.article-card-date{font-size:.82rem;color:#9fb2bd;}'
			. '.abh-articles-page .abh-discovery-tabs,.abh-article-page .abh-discovery-tabs{padding:4px 16px 8px;justify-content:flex-start;}'
			. '.abh-articles-archive{display:block;width:100%;max-width:100%;margin:0;padding:0 16px 36px;box-sizing:border-box;}'
			. '.abh-articles-archive-head{display:block;margin:0 0 14px;}'
			. '.abh-articles-archive-title{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0;}'
			. '.article-filter-pills{display:flex!important;flex-direction:row!important;flex-wrap:wrap!important;align-items:baseline;justify-content:flex-start;float:none!important;width:100%!important;max-width:100%;gap:28px;margin:0;}'
			. '.article-filter-pill{display:inline-flex!important;width:auto!important;float:none!important;padding:0 0 4px;border-radius:0;font-family:"DM Sans",system-ui,sans-serif;font-size:13px;font-weight:400;color:#7a8f9e;background:transparent;border:0;border-bottom:2px solid transparent;text-decoration:none;line-height:1.2;transition:color .15s,border-color .15s;}'
			. '.article-filter-pill:hover,.article-filter-pill:focus-visible{border-color:transparent;color:#F4C15A;outline:none;}'
			. '.article-filter-pill.active{background:transparent;border-bottom-color:#F4C15A;color:#F4C15A;font-size:15px;font-weight:600;}'
			. '.articles-grid{display:flex;flex-direction:column;gap:1.35rem;}'
			. '.abh-articles-archive .article-card{flex-direction:row;align-items:stretch;gap:20px;}'
			. '.abh-articles-archive .article-card-image{flex:0 0 38%;width:38%;max-width:420px;height:auto;aspect-ratio:16/9;}'
			. '.abh-articles-archive .article-card-body{flex:1 1 auto;min-width:0;padding:.2rem 0 .1rem;justify-content:center;}'
			. '.abh-articles-archive .article-card-title{font-size:1.28rem;-webkit-line-clamp:3;}'
			. '.abh-articles-more{margin:1.25rem 0 0;text-align:center;}'
			. '.abh-articles-more .article-filter-pill{padding:.4rem .75rem;border:1px solid rgba(201,140,40,.35);border-radius:8px;border-bottom-width:1px;font-size:13px;font-weight:400;color:#eef4f8;}'
			. '.abh-articles-more .article-filter-pill:hover,.abh-articles-more .article-filter-pill:focus-visible{border-color:#F4C15A;color:#F4C15A;}'
			. '.abh-article-single{max-width:860px;margin:0 auto;padding:8px 0 48px;}'
			. '.article-hero{width:100%;max-height:400px;height:280px;object-fit:cover;border-radius:8px;margin-bottom:24px;background:#243040;}'
			. '.article-category-tag{font-size:11px;color:#F4C15A;text-transform:uppercase;letter-spacing:.8px;margin:0 0 8px;}'
			. '.article-headline{font-size:28px;font-weight:600;color:#e8ecf0;line-height:1.3;margin:0 0 12px;}'
			. '.article-deck{font-size:18px;color:#9fb2bd;line-height:1.4;margin:0 0 12px;}'
			. '.article-byline{font-size:13px;color:#667788;margin:0 0 32px;}'
			. '.article-body{font-size:16px;line-height:1.75;color:#b8c0c8;max-width:680px;}'
			. '.article-body p{margin-bottom:1.25em;}'
			. '.article-body a.film-link{color:#F4C15A;text-decoration:none;border-bottom:1px solid rgba(244,193,90,.3);}'
			. '.article-body a.film-link:hover{border-color:#F4C15A;}'
			. '.article-share{display:flex;align-items:center;gap:16px;padding:16px 0;border-top:1px solid #2a3a4a;margin-top:32px;}'
			. '.article-share-label{font-size:12px;color:#667788;}'
			. '.article-share a,.article-share-copy{font-size:14px;color:#8899aa;text-decoration:none;background:none;border:0;padding:0;cursor:pointer;}'
			. '.article-share a:hover,.article-share-copy:hover{color:#F4C15A;}'
			. '.article-mentioned-films{margin-top:32px;padding-top:24px;border-top:1px solid #2a3a4a;}'
			. '.article-mentioned-films .section-label{color:#9aa8b3;font-size:13px;font-weight:500;margin:0 0 12px;}'
			. '.article-mentioned-row{display:flex;gap:10px;overflow-x:auto;}'
			. '.article-mentioned-poster{flex:0 0 92px;width:92px;aspect-ratio:2/3;border-radius:6px;overflow:hidden;background:#14222b;}'
			. '.article-mentioned-poster img{display:block;width:100%;height:100%;object-fit:cover;}'
			. '.movie-page-articles{margin:0 0 1.2rem;padding:0 0 1rem;border-bottom:1px solid #2a3a4a;}'
			. '.movie-page-articles-title{margin:0 0 10px;color:#9aa8b3;font-size:13px;font-weight:500;}'
			. '.movie-page-article-row{display:block;padding:10px 0;text-decoration:none;border-top:1px solid #2a3a4a;}'
			. '.movie-page-article-meta{display:block;font-size:11px;color:#F4C15A;text-transform:uppercase;letter-spacing:.4px;margin-bottom:4px;}'
			. '.movie-page-article-title{display:block;font-size:15px;color:#d8dde3;line-height:1.35;}'
			. '.movie-page-article-row:hover .movie-page-article-title,.movie-page-article-row:focus-visible .movie-page-article-title{color:#F4C15A;}'
			. '@media (max-width:768px){.abh-articles-archive .article-card{flex-direction:column;gap:10px;}.abh-articles-archive .article-card-image{flex:none;width:100%;max-width:none;}.article-headline{font-size:24px;}'
			. '.abh-front-page .abh-front-editors .articles-section-header{min-height:0;padding-top:64px;margin-bottom:10px;column-gap:12px;}'
			. '.abh-front-page .abh-front-editors .articles-section-label{max-width:none;white-space:nowrap;}'
			. '}'
			. '@media (max-width:640px){.abh-front-editors.is-n3 .articles-row{overflow-x:auto;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;scrollbar-width:none;}.abh-front-editors.is-n3 .articles-row::-webkit-scrollbar{display:none;}.abh-front-editors.is-n3 .article-card{flex:none;width:260px;scroll-snap-align:start;}.abh-front-editors.is-n1 .article-card-image{min-height:180px;}.abh-front-editors.is-n2 .articles-row{grid-template-columns:1fr;}'
			. '.abh-front-page .abh-front-editors .articles-section-header{padding-top:68px;}'
			. '.abh-front-page .abh-front-editors .articles-section-label,.abh-front-page .abh-front-editors .articles-see-all{font-size:14px!important;}'
			. '}'
			. '@media (max-width:480px){.abh-articles-archive .article-card-title{font-size:1.08rem;}}'
			. '</style>' . "\n";
	},
	4
);

add_action(
	'wp_footer',
	function () {
		?>
<script>
(function () {
  document.addEventListener("click", function (e) {
    var btn = e.target.closest && e.target.closest(".article-share-copy");
    if (!btn) return;
    var url = btn.getAttribute("data-url") || "";
    if (url && navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url);
    }
  });
  function ensureArticles() {
    var wrap = document.getElementById("iot-menu-left");
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer && wrap) {
      drawer = document.createElement("ul");
      drawer.className = "iot-menu-left-ul";
      wrap.appendChild(drawer);
    }
    if (!drawer) return;
    if (drawer.querySelector("a[data-abh-articles='1']")) return;
    var li = document.createElement("li");
    var a = document.createElement("a");
    a.href = <?php echo wp_json_encode( abh_articles_url() ); ?>;
    a.setAttribute("data-abh-articles", "1");
    a.textContent = "Articles";
    a.style.color = "#F4C15A";
    a.style.fontWeight = "700";
    li.appendChild(a);
    drawer.insertBefore(li, drawer.firstElementChild);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", ensureArticles);
  else ensureArticles();
  document.addEventListener("click", function (e) {
    if (e.target.closest && e.target.closest(".iot-menu-left-open")) setTimeout(ensureArticles, 0);
  });
})();
</script>
		<?php
	},
	40
);

add_action(
	'pre_get_posts',
	function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() ) {
			return;
		}
		if ( $q->is_feed() && ( $q->is_home() || $q->is_front_page() ) ) {
			$types = (array) $q->get( 'post_type' );
			if ( $types === array( '' ) || $types === array() ) {
				$types = array( 'post' );
			}
			$types[] = abh_article_post_type();
			$q->set( 'post_type', array_unique( $types ) );
		}
	}
);
