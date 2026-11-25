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
					'name'                       => 'Movie categories',
					'singular_name'              => 'Movie category',
					'search_items'               => 'Search movie categories',
					'popular_items'              => 'Popular categories',
					'all_items'                  => 'All movie categories',
					'edit_item'                  => 'Edit category',
					'update_item'                => 'Update category',
					'add_new_item'               => 'Add new category',
					'new_item_name'              => 'New category name',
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
 * Keyword names from a TMDB movie payload (lowercased).
 *
 * @param array $details TMDB movie JSON.
 * @return string[]
 */
function abh_tmdb_keyword_names( $details ) {
	$rows = array();
	if ( isset( $details['keywords']['keywords'] ) && is_array( $details['keywords']['keywords'] ) ) {
		$rows = $details['keywords']['keywords'];
	} elseif ( isset( $details['keywords']['results'] ) && is_array( $details['keywords']['results'] ) ) {
		$rows = $details['keywords']['results'];
	}
	$names = array();
	foreach ( $rows as $row ) {
		$name = isset( $row['name'] ) ? strtolower( trim( (string) $row['name'] ) ) : '';
		if ( $name === 'travestite' ) {
			$name = 'transvestite';
		}
		if ( $name !== '' ) {
			$names[] = $name;
		}
	}
	return $names;
}

/**
 * ISO country codes for origin / production.
 *
 * @param array $details TMDB movie JSON.
 * @return string[]
 */
function abh_tmdb_origin_codes( $details ) {
	$codes = array();
	if ( ! empty( $details['origin_country'] ) && is_array( $details['origin_country'] ) ) {
		foreach ( $details['origin_country'] as $code ) {
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
			if ( strlen( $code ) === 2 ) {
				$codes[] = $code;
			}
		}
	}
	if ( ! $codes && ! empty( $details['production_countries'] ) && is_array( $details['production_countries'] ) ) {
		foreach ( $details['production_countries'] as $row ) {
			$code = isset( $row['iso_3166_1'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $row['iso_3166_1'] ) ) : '';
			if ( strlen( $code ) === 2 ) {
				$codes[] = $code;
			}
		}
	}
	return array_values( array_unique( $codes ) );
}

/**
 * Whether a production company looks like a major studio.
 *
 * @param string $name Company name.
 */
function abh_tmdb_company_norm( $name ) {
	$name = strtolower( html_entity_decode( trim( (string) $name ), ENT_QUOTES, 'UTF-8' ) );
	if ( $name === '' ) {
		return '';
	}
	$name = str_replace( array( '&', '+' ), ' and ', $name );
	$name = str_replace(
		array( 'twentieth', 'twenty-first', 'twenty first', 'warner brothers', 'bros.' ),
		array( '20th', '21st', '21st', 'warner bros', 'bros' ),
		$name
	);
	$name = preg_replace( '/[^a-z0-9]+/', ' ', $name );
	return trim( preg_replace( '/\s+/', ' ', (string) $name ) );
}

function abh_tmdb_company_is_major( $name ) {
	$name = abh_tmdb_company_norm( $name );
	if ( $name === '' ) {
		return false;
	}
	// Searchlight stays out: prestige Fox, not the studio tentpole list.
	if ( strpos( $name, 'searchlight' ) !== false ) {
		return false;
	}
	$needles = array(
		'warner bros',
		'universal pictures',
		'universal studios',
		// Universal-International (Magnificent Obsession, 1954, and the rest of
		// the 1946–63 banner) is the studio, not an independent shingle.
		'universal international',
		'universal city',
		'paramount pictures',
		'paramount studios',
		'walt disney',
		'disney pictures',
		'disney productions',
		'columbia pictures',
		'rastar',
		'artists entertainment complex',
		'embassy pictures',
		'embassy films',
		'avco embassy',
		'act iii',
		'motion picture corporation of america',
		'mpca',
		'geffen pictures',
		'geffen film',
		'the geffen company',
		'20th century',
		'fox 2000',
		'metro goldwyn mayer',
		'sony pictures',
		'marvel studios',
		'marvel entertainment',
		'lucasfilm',
		'new line',
		'united artists',
		'rko radio',
		'rko pictures',
		'tristar pictures',
		'tri star pictures',
		'tristar television',
		'tri star television',
		'turner pictures',
		'turner broadcasting',
		'turner network',
		'turner entertainment',
		'orion pictures',
		'lorimar',
		'polygram',
		'touchstone',
		'hollywood pictures',
		'castle rock',
		'cinergi',
		'carolco',
		'morgan creek',
		'new regency',
		'regency enterprises',
		'village roadshow',
		'imagine entertainment',
		'jerry bruckheimer',
		'bruckheimer films',
		'lakeshore entertainment',
		'beacon pictures',
		'savoy pictures',
		'revolution studios',
		'spyglass',
		'dreamworks',
		'pixar',
		'dc studios',
		'dc films',
		'dc entertainment',
		'legendary pictures',
		'legendary entertainment',
		'amblin',
		'skydance',
		'screen gems',
		// Sony's DTV / low-budget theatrical label (Center Stage: Turn It Up).
		// Screen Gems is already on the list; this is the other Sony genre arm.
		'stage 6',
		'lionsgate',
		'summit entertainment',
		'dimension films',
		'the weinstein company',
		'weinstein company',
		'miramax',
		'samuel goldwyn',
		'goldwyn productions',
		'seven arts',
		'wolper',
		'itc entertainment',
		'largo entertainment',
		'salkind',
		'dovemead',
		'brooksfilms',
		'alive films',
		'larry franco',
		'fifth season',
		'endeavor content',
		'hbo films',
		'hbo max',
		'home box office',
		'cbs theatrical',
		'cbs films',
		// Disney+ YA (Clouds) with no Disney on the company line: Justin
		// Baldoni's shingle, not an independent film.
		'wayfarer',
		// Universal comedy (Real Men) with no Universal on the company line:
		// Martin Bregman's shingle, not an independent film.
		'martin bregman',
	);
	$words = array( 'mgm', 'orion', 'disney', 'rko', 'universal' );
	foreach ( $words as $word ) {
		if ( preg_match( '/\b' . preg_quote( $word, '/' ) . '\b/', $name ) ) {
			return true;
		}
	}
	foreach ( $needles as $needle ) {
		if ( strpos( $name, $needle ) !== false ) {
			return true;
		}
	}
	return false;
}

/**
 * Guess Cult / Independent / International slugs from TMDB.
 *
 * International: origin/production is not US (or original language is not English
 * when no country is listed). Independent: TMDB indie keyword, or no major studio
 * in the company list. Cult: TMDB cult/exploitation keywords only.
 *
 * @param array $details TMDB movie JSON.
 * @return string[]
 */
function abh_tmdb_guess_category_slugs( $details ) {
	if ( ! is_array( $details ) || empty( $details ) ) {
		return array();
	}
	$slugs = array();
	$kw    = abh_tmdb_keyword_names( $details );
	$codes = abh_tmdb_origin_codes( $details );
	if ( $codes ) {
		if ( ! in_array( 'US', $codes, true ) ) {
			$slugs[] = 'international';
		}
	} else {
		$lang = isset( $details['original_language'] ) ? strtolower( (string) $details['original_language'] ) : '';
		if ( $lang !== '' && $lang !== 'en' ) {
			$slugs[] = 'international';
		}
	}

	$indie_kw = array( 'independent film', 'indie film', 'independent' );
	$is_indie = false;
	foreach ( $indie_kw as $needle ) {
		if ( in_array( $needle, $kw, true ) ) {
			$is_indie = true;
			break;
		}
	}
	if ( ! $is_indie && ! empty( $details['production_companies'] ) && is_array( $details['production_companies'] ) ) {
		$has_co    = false;
		$has_major = false;
		foreach ( $details['production_companies'] as $co ) {
			$name = isset( $co['name'] ) ? (string) $co['name'] : '';
			if ( $name === '' ) {
				continue;
			}
			$has_co = true;
			if ( abh_tmdb_company_is_major( $name ) ) {
				$has_major = true;
				break;
			}
		}
		$lang   = isset( $details['original_language'] ) ? strtolower( (string) $details['original_language'] ) : '';
		$us_en  = ( $codes && ! array_diff( $codes, array( 'US' ) ) )
			|| ( ! $codes && ( $lang === '' || $lang === 'en' ) );
		if ( $has_co && ! $has_major && ! $us_en ) {
			$is_indie = true;
		}
	}
	if ( $is_indie ) {
		$slugs[] = 'independent';
	}

	$cult_kw = array( 'cult film', 'cult classic', 'midnight movie', 'exploitation', 'grindhouse', 'giallo', 'camp', 'b movie', 'b-movie' );
	foreach ( $cult_kw as $needle ) {
		if ( in_array( $needle, $kw, true ) ) {
			$slugs[] = 'cult';
			break;
		}
	}

	return array_values( array_unique( $slugs ) );
}

/**
 * Assign TMDB-guessed categories once, if the movie has none yet.
 *
 * @param int        $post_id Movie post ID.
 * @param array|null $details Optional TMDB payload.
 * @return string[] Slugs assigned this call.
 */
function abh_maybe_assign_tmdb_movie_categories( $post_id, $details = null ) {
	$post_id = (int) $post_id;
	$tax     = abh_movie_category_taxonomy();
	if ( $post_id < 1 || ! taxonomy_exists( $tax ) ) {
		return array();
	}
	if ( get_post_meta( $post_id, 'abh_categories_auto_at', true ) ) {
		return array();
	}
	$have = get_the_terms( $post_id, $tax );
	if ( is_array( $have ) && $have ) {
		update_post_meta( $post_id, 'abh_categories_auto_at', time() );
		return array();
	}
	if ( ! is_array( $details ) || empty( $details['id'] ) ) {
		$tmdb = get_post_field( 'post_name', $post_id );
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
		if ( $tmdb === '' || ! function_exists( 'abh_tmdb_movie_payload' ) ) {
			return array();
		}
		$details = abh_tmdb_movie_payload( $tmdb );
	}
	if ( ! is_array( $details ) ) {
		return array();
	}
	$slugs = abh_tmdb_guess_category_slugs( $details );
	if ( $slugs ) {
		wp_set_object_terms( $post_id, $slugs, $tax, true );
	}
	update_post_meta( $post_id, 'abh_categories_auto_at', time() );
	return $slugs;
}

/**
 * Core Movie Category slugs shown on Compose (Cult / Independent / International).
 *
 * @return string[]
 */
function abh_movie_core_category_slugs() {
	return array( 'cult', 'independent', 'international' );
}

/**
 * Core category slugs currently on a movie.
 *
 * @param int $post_id Movie post ID.
 * @return string[]
 */
function abh_movie_core_category_slugs_for( $post_id ) {
	$post_id = (int) $post_id;
	$core    = abh_movie_core_category_slugs();
	if ( $post_id < 1 ) {
		return array();
	}
	$terms = get_the_terms( $post_id, abh_movie_category_taxonomy() );
	if ( ! is_array( $terms ) ) {
		return array();
	}
	$have = array();
	foreach ( $terms as $term ) {
		if ( $term instanceof WP_Term && in_array( $term->slug, $core, true ) ) {
			$have[] = $term->slug;
		}
	}
	return array_values( array_unique( $have ) );
}

/**
 * Replace Cult / Independent / International, keep any other terms, and mark auto-assign done.
 *
 * @param int   $post_id Movie post ID.
 * @param array $slugs   Core slugs to keep (empty = none of the three).
 * @return string[] Applied core slugs.
 */
function abh_set_movie_core_categories( $post_id, $slugs ) {
	$post_id = (int) $post_id;
	$tax     = abh_movie_category_taxonomy();
	$core    = abh_movie_core_category_slugs();
	if ( $post_id < 1 || ! taxonomy_exists( $tax ) ) {
		return array();
	}

	$want = array();
	foreach ( (array) $slugs as $slug ) {
		$slug = sanitize_key( (string) $slug );
		if ( in_array( $slug, $core, true ) ) {
			$want[] = $slug;
		}
	}
	$want = array_values( array_unique( $want ) );

	$ids   = array();
	$terms = get_the_terms( $post_id, $tax );
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term && ! in_array( $term->slug, $core, true ) ) {
				$ids[] = (int) $term->term_id;
			}
		}
	}
	foreach ( $want as $slug ) {
		$term = get_term_by( 'slug', $slug, $tax );
		if ( $term && ! is_wp_error( $term ) ) {
			$ids[] = (int) $term->term_id;
		}
	}
	$ids = array_values( array_unique( array_filter( $ids ) ) );
	wp_set_object_terms( $post_id, $ids, $tax, false );
	update_post_meta( $post_id, 'abh_categories_auto_at', time() );
	return $want;
}

/**
 * Term IDs to pre-check on the movie editor when no core category is saved yet.
 *
 * @param int $post_id Movie post ID.
 * @return int[]
 */
function abh_movie_editor_category_guess_ids( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || abh_movie_core_category_slugs_for( $post_id ) ) {
		return array();
	}
	$tmdb = (string) get_post_field( 'post_name', $post_id );
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
	}
	if ( $tmdb === '' || $tmdb === '0' || ! function_exists( 'abh_tmdb_movie_payload' ) ) {
		return array();
	}
	$details = abh_tmdb_movie_payload( $tmdb );
	if ( ! is_array( $details ) ) {
		return array();
	}
	$ids  = array();
	$core = abh_movie_core_category_slugs();
	foreach ( abh_tmdb_guess_category_slugs( $details ) as $slug ) {
		if ( ! in_array( $slug, $core, true ) ) {
			continue;
		}
		$term = get_term_by( 'slug', $slug, abh_movie_category_taxonomy() );
		if ( $term instanceof WP_Term ) {
			$ids[] = (int) $term->term_id;
		}
	}
	return array_values( array_unique( $ids ) );
}

add_action(
	'admin_footer-post.php',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' || $screen->post_type !== 'movie' ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		$ids = abh_movie_editor_category_guess_ids( $post->ID );
		if ( ! $ids ) {
			return;
		}
		echo '<script>jQuery(function(){var ids=' . wp_json_encode( array_values( $ids ) ) . ';var box=document.getElementById("movie_categorydiv");if(!box)return;ids.forEach(function(id){box.querySelectorAll("input[type=checkbox][value=\'"+id+"\']").forEach(function(input){input.checked=true;});});var inside=box.querySelector(".inside");if(!inside||inside.querySelector(".abh-cat-suggest"))return;var note=document.createElement("p");note.className="description abh-cat-suggest";note.textContent="Suggested from TMDB. Update the movie to save them.";inside.insertBefore(note,inside.firstChild);});</script>';
	}
);

add_action(
	'wp_head',
	function () {
		if ( ! abh_is_movie_category_listing() ) {
			return;
		}
		echo '<style id="abh-movie-categories">
.tax-movie_category .fp-blog-grid{width:100%!important;max-width:100%!important}
.tax-movie_category main{display:flex;flex-wrap:wrap;justify-content:flex-start;column-gap:2%}
.tax-movie_category #secondary{display:none}
.tax-movie_category main article{flex:0 0 calc((100% - 4%) / 3);max-width:calc((100% - 4%) / 3)}
.tax-movie_category main article.type-movie > a img.wp-post-image{width:100%;height:210px;object-fit:cover;object-position:center 20%;display:block}
.tax-movie_category main article.type-movie .entry-header:empty{display:none}
@media screen and (max-width:900px){.tax-movie_category main article{flex:0 0 calc((100% - 2%) / 2);max-width:calc((100% - 2%) / 2)}}
@media screen and (max-width:700px){.tax-movie_category main{column-gap:0}.tax-movie_category main article{flex:0 0 100%;max-width:100%}}
.tax-movie_category .page-header,
.tax-movie_category .page-title,
.tax-movie_category .archive-description{display:none!important}
.tax-movie_category .navigation.pagination{width:100%;flex:0 0 100%;max-width:100%}
</style>';
	},
	41
);
