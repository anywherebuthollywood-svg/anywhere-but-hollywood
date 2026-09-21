<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Movie categories (cult, independent, international, …).
 * Assign on the movie editor; add term archives to Appearance → Menus.
 */

function abh_movie_category_taxonomy() {
	return 'movie_category';
}

add_action(
	'init',
	function () {
		$tax = abh_movie_category_taxonomy();
		register_taxonomy(
			$tax,
			'movie',
			array(
				'labels'            => array(
					'name'                       => 'Movie Categories',
					'singular_name'              => 'Movie Category',
					'search_items'               => 'Search Movie Categories',
					'popular_items'              => 'Popular Categories',
					'all_items'                  => 'All Movie Categories',
					'edit_item'                  => 'Edit Category',
					'update_item'                => 'Update Category',
					'add_new_item'               => 'Add New Category',
					'new_item_name'              => 'New Category Name',
					'separate_items_with_commas' => 'Separate categories with commas',
					'add_or_remove_items'        => 'Add or remove categories',
					'choose_from_most_used'      => 'Choose from the most used categories',
					'not_found'                  => 'No categories found.',
					'menu_name'                  => 'Categories',
					'back_to_items'              => '← Back to categories',
				),
				'public'            => true,
				'publicly_queryable'=> true,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_in_nav_menus' => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'show_tagcloud'      => true,
				'hierarchical'      => true,
				'query_var'         => true,
				'rewrite'           => array(
					'slug'         => 'movies',
					'with_front'   => false,
					'hierarchical' => true,
				),
				'capabilities'      => array(
					'manage_terms' => 'manage_options',
					'edit_terms'   => 'manage_options',
					'delete_terms' => 'manage_options',
					'assign_terms' => 'edit_posts',
				),
			)
		);
	},
	1
);

/**
 * Starter categories — created once. Edit/rename/add freely in Movies → Categories.
 */
add_action(
	'init',
	function () {
		if ( get_option( 'abh_movie_category_seeded' ) === '1' ) {
			return;
		}
		if ( ! taxonomy_exists( abh_movie_category_taxonomy() ) ) {
			return;
		}
		$defaults = array(
			'cult'          => 'Cult',
			'independent'   => 'Independent',
			'international' => 'International',
		);
		foreach ( $defaults as $slug => $name ) {
			if ( ! term_exists( $slug, abh_movie_category_taxonomy() ) ) {
				wp_insert_term( $name, abh_movie_category_taxonomy(), array( 'slug' => $slug ) );
			}
		}
		update_option( 'abh_movie_category_seeded', '1', false );
	},
	20
);

/**
 * Flush rewrite rules once after taxonomy is introduced.
 */
add_action(
	'init',
	function () {
		if ( get_option( 'abh_movie_category_rewrite' ) === '2' ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( 'abh_movie_category_rewrite', '2', false );
	},
	99
);

function abh_is_movie_category_query( $query ) {
	if ( ! $query instanceof WP_Query || is_admin() || ! $query->is_main_query() ) {
		return false;
	}
	if ( $query->is_feed() ) {
		return false;
	}
	return (bool) $query->is_tax( abh_movie_category_taxonomy() );
}

function abh_is_movie_category_listing() {
	return ! is_admin() && is_tax( abh_movie_category_taxonomy() );
}

/**
 * True for homepage movie feed or a movie-category archive.
 */
function abh_is_movie_writeup_listing() {
	if ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() ) {
		return true;
	}
	return abh_is_movie_category_listing();
}

function abh_is_movie_writeup_query( $query ) {
	if ( function_exists( 'abh_is_front_movies_query' ) && abh_is_front_movies_query( $query ) ) {
		return true;
	}
	return abh_is_movie_category_query( $query );
}

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! abh_is_movie_category_query( $query ) ) {
			return;
		}
		$query->set( 'post_type', 'movie' );
		$query->set( 'post_status', 'publish' );
	}
);

/**
 * Category archive chips on the movie page.
 *
 * @param int $post_id Movie post ID.
 * @return string HTML
 */
function abh_movie_categories_markup( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : get_the_ID();
	if ( ! $post_id || ! taxonomy_exists( abh_movie_category_taxonomy() ) ) {
		return '';
	}
	$terms = get_the_terms( $post_id, abh_movie_category_taxonomy() );
	if ( ! $terms || is_wp_error( $terms ) ) {
		return '';
	}
	$links = array();
	foreach ( $terms as $term ) {
		$url = get_term_link( $term );
		if ( is_wp_error( $url ) ) {
			continue;
		}
		$links[] = '<a class="movie-category-chip" href="' . esc_url( $url ) . '">' . esc_html( $term->name ) . '</a>';
	}
	if ( ! $links ) {
		return '';
	}
	return '<div class="movie-categories" aria-label="Categories">' . implode( ' ', $links ) . '</div>';
}

add_action(
	'wp_head',
	function () {
		if ( ! abh_is_movie_category_listing() && ! is_singular( 'movie' ) ) {
			return;
		}
		echo '<style id="abh-movie-categories">
.movie-categories{display:flex;flex-wrap:wrap;gap:.4rem;margin:.35rem 0 1rem}
.movie-category-chip{
  display:inline-block;padding:.2rem .65rem;border:1px solid #c5d0d6;border-radius:999px;
  font-size:.78rem;font-weight:700;letter-spacing:.02em;text-decoration:none;color:#2a4657;background:#fff;
}
.movie-category-chip:hover{border-color:#d48b1f;color:#1a2d38}
.tax-movie_category .fp-blog-grid{width:100%!important;max-width:100%!important}
.tax-movie_category main{display:flex;flex-wrap:wrap;justify-content:flex-start;column-gap:2%}
.tax-movie_category #secondary{display:none}
.tax-movie_category main article{flex:0 0 calc((100% - 4%) / 3);max-width:calc((100% - 4%) / 3)}
.tax-movie_category main article.type-movie > a img.wp-post-image{width:100%;height:210px;object-fit:cover;object-position:center 20%;display:block}
.tax-movie_category main article.type-movie .entry-header:empty{display:none}
@media screen and (max-width:900px){.tax-movie_category main article{flex:0 0 calc((100% - 2%) / 2);max-width:calc((100% - 2%) / 2)}}
@media screen and (max-width:700px){.tax-movie_category main{column-gap:0}.tax-movie_category main article{flex:0 0 100%;max-width:100%}}
.tax-movie_category .page-header,
.tax-movie_category .navigation.pagination,
.tax-movie_category .page-title,
.tax-movie_category .archive-description{width:100%;flex:0 0 100%;max-width:100%}
</style>';
	},
	41
);
