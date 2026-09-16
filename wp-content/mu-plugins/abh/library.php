<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'abh_library_pages' ) ) {
function abh_library_pages() {
	return array( 7311, 9014, 9240 );
}
}

if ( ! function_exists( 'abh_library_is_entry' ) ) {
function abh_library_is_entry() {
	if ( ! is_page( abh_library_pages() ) ) {
		return false;
	}
	$entry = get_query_var( "entry" );
	if ( $entry === "" && class_exists( "FrmAppHelper" ) ) {
		$entry = FrmAppHelper::simple_get( "entry", "sanitize_title" );
	}
	if ( $entry === "" && ! empty( $_SERVER["REQUEST_URI"] ) && preg_match( "#/entry/[^/]+#", $_SERVER["REQUEST_URI"] ) ) {
		return true;
	}
	return $entry !== "";
}
}

if ( ! function_exists( 'abh_library_back_url' ) ) {
function abh_library_back_url() {
	$args = array();
	foreach ( array( "sort", "watched", "unwatched", "q" ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== "" ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	if ( empty( $args["sort"] ) ) {
		$args["sort"] = "recent";
	}
	return add_query_arg( $args, get_permalink() );
}
}

if ( ! function_exists( 'abh_library_listing_url' ) ) {
function abh_library_listing_url() {
	$args = array();
	foreach ( array( "sort", "watched", "unwatched" ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== "" ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	if ( empty( $args["sort"] ) ) {
		$args["sort"] = "recent";
	}
	return add_query_arg( $args, get_permalink() );
}
}

if ( ! function_exists( 'abh_library_is_watched_filter' ) ) {
function abh_library_is_watched_filter() {
	return isset( $_GET["watched"] ) && (string) $_GET["watched"] === "1";
}
}

if ( ! function_exists( 'abh_library_is_unwatched_filter' ) ) {
function abh_library_is_unwatched_filter() {
	return isset( $_GET["unwatched"] ) && (string) $_GET["unwatched"] === "1";
}
}

if ( ! function_exists( 'abh_library_search_query' ) ) {
function abh_library_search_query() {
	if ( ! isset( $_GET["q"] ) ) {
		return "";
	}
	$q = sanitize_text_field( wp_unslash( $_GET["q"] ) );
	$q = str_replace( array( "%", "_" ), "", $q );
	$q = trim( $q );
	if ( strlen( $q ) > 80 ) {
		$q = substr( $q, 0, 80 );
	}
	return $q;
}
}

if ( ! function_exists( 'abh_library_query_filters' ) ) {
function abh_library_query_filters() {
	$watched = '';
	if ( abh_library_is_watched_filter() ) {
		$watched = '1';
	} elseif ( abh_library_is_unwatched_filter() ) {
		$watched = 'unwatched';
	}
	$sort = isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : 'recent';
	if ( $sort === '' ) {
		$sort = 'recent';
	}
	$page = 1;
	if ( isset( $_GET['pg'] ) ) {
		$page = (int) $_GET['pg'];
	} elseif ( get_query_var( 'paged' ) ) {
		$page = (int) get_query_var( 'paged' );
	}
	return array(
		'user_id'  => get_current_user_id(),
		'q'        => abh_library_search_query(),
		'watched'  => $watched,
		'sort'     => $sort,
		'page'     => max( 1, $page ),
		'per_page' => 48,
	);
}
}

if ( ! function_exists( 'abh_library_entry_count' ) ) {
function abh_library_entry_count() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return 0;
	}
	$data = abh_library_query( array_merge( abh_library_query_filters(), array( 'count_only' => true ) ) );
	return isset( $data['total'] ) ? (int) $data['total'] : 0;
}
}

if ( ! function_exists( 'abh_library_count_markup' ) ) {
function abh_library_count_markup() {
	if ( ! is_user_logged_in() ) {
		return "";
	}
	$n = abh_library_entry_count();
	if ( abh_library_is_watched_filter() ) {
		$text = sprintf( _n( "%s watched", "%s watched", $n ), number_format_i18n( $n ) );
	} elseif ( abh_library_is_unwatched_filter() ) {
		$text = sprintf( _n( "%s unwatched", "%s unwatched", $n ), number_format_i18n( $n ) );
	} else {
		$text = sprintf( _n( "%s movie", "%s movies", $n ), number_format_i18n( $n ) );
	}
	return '<p class="library-count">' . esc_html( $text ) . "</p>";
}
}

if ( ! function_exists( 'abh_unwrap_notes' ) ) {
function abh_unwrap_notes( $text ) {
	$text = (string) $text;
	$text = preg_replace( "#<br\\s*/?>#i", "\n", $text );
	$text = preg_replace( "#</p>#i", "\n\n", $text );
	$text = wp_strip_all_tags( $text );
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$text = preg_replace( "/([A-Za-z])\n+\\s*([a-z])/", '$1$2', $text );
	$text = preg_replace( "/(?<!\\n)\\n(?!\\n)/", " ", $text );
	$text = preg_replace( "/\\n{3,}/", "\n\n", $text );
	return trim( $text );
}
}

if ( ! function_exists( 'abh_format_notes_html' ) ) {
function abh_format_notes_html( $value ) {
	$text = abh_unwrap_notes( (string) $value );
	if ( $text === "" ) {
		return "";
	}
	$parts = preg_split( "/\n\n+/", $text );
	$parts = array_values( array_filter( array_map( "trim", $parts ) ) );
	if ( ! $parts ) {
		return "";
	}
	$html = "";
	if ( count( $parts ) >= 2 && strlen( $parts[0] ) < 200 ) {
		$lead  = array_shift( $parts );
		$html .= '<p class="journal-note-lead">' . esc_html( $lead ) . "</p>";
		$html .= '<blockquote class="journal-quote"><p>' . esc_html( implode( " ", $parts ) ) . "</p></blockquote>";
		return $html;
	}
	foreach ( $parts as $p ) {
		$html .= "<p>" . esc_html( $p ) . "</p>";
	}
	return $html;
}
}

if ( ! function_exists( 'abh_format_chips_html' ) ) {
function abh_format_chips_html( $value ) {
	$items = array();
	if ( is_array( $value ) ) {
		$items = $value;
	} else {
		$raw = (string) $value;
		$try = maybe_unserialize( $raw );
		if ( is_array( $try ) ) {
			$items = $try;
		} else {
			$items = array_map( "trim", explode( ",", wp_strip_all_tags( $raw ) ) );
		}
	}
	$html = "";
	foreach ( $items as $item ) {
		$item = trim( wp_strip_all_tags( (string) $item ) );
		if ( $item === "" || $item === "other_6" ) {
			continue;
		}
		$html .= '<span class="journal-format-chip">' . esc_html( $item ) . "</span>";
	}
	return $html;
}
}

add_filter( "body_class", function ( $classes ) {
	if ( abh_library_is_entry() ) {
		$classes[] = "library-entry";
	}
	return $classes;
} );

add_action(
	'init',
	function () {
		add_rewrite_tag( '%entry%', '([^&]+)' );
		$slugs = array( 'library', 'library-2', 'my-library' );
		foreach ( $slugs as $slug ) {
			add_rewrite_rule(
				'^' . $slug . '/entry/([0-9]+)/?$',
				'index.php?pagename=' . $slug . '&entry=$matches[1]',
				'top'
			);
		}
	},
	20
);

if ( ! function_exists( 'abh_library_entry_url' ) ) {
function abh_library_entry_url( $id ) {
	$id = (int) $id;
	$base = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	if ( ! $base ) {
		$base = home_url( '/library/' );
	}
	$url = trailingslashit( $base ) . 'entry/' . $id . '/';
	if ( function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() ) ) {
		$url = add_query_arg(
			array_filter(
				array(
					'sort'      => isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '',
					'watched'   => isset( $_GET['watched'] ) ? sanitize_text_field( wp_unslash( $_GET['watched'] ) ) : '',
					'unwatched' => isset( $_GET['unwatched'] ) ? sanitize_text_field( wp_unslash( $_GET['unwatched'] ) ) : '',
					'q'         => function_exists( 'abh_library_search_query' ) ? abh_library_search_query() : '',
				)
			),
			$url
		);
	}
	return $url;
}
}

if ( ! function_exists( 'abh_library_grid_markup' ) ) {
function abh_library_grid_markup( $items ) {
	if ( ! $items ) {
		return '';
	}
	$html = '<div class="abh-library-grid movie-grid">';
	foreach ( $items as $row ) {
		$title = trim( (string) $row['title'] );
		$year  = trim( (string) $row['year'] );
		$label = $title !== '' ? $title : 'Movie';
		if ( $title !== '' && $year !== '' ) {
			$label = $title . ' (' . $year . ')';
		}
		$href   = abh_library_entry_url( $row['id'] );
		$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
		$html  .= '<div class="movie-tile" id="abh-library-' . (int) $row['id'] . '">';
		$html  .= '<a href="' . esc_url( $href ) . '" class="poster-link">';
		if ( $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $label ) . '" loading="lazy" />';
		}
		$html .= '</a></div>';
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_format_runtime' ) ) {
function abh_library_format_runtime( $minutes ) {
	$minutes = (int) $minutes;
	if ( $minutes < 1 ) {
		return '';
	}
	$hours = (int) floor( $minutes / 60 );
	$mins  = $minutes % 60;
	if ( $hours > 0 && $mins > 0 ) {
		return $hours . 'h ' . $mins . 'm';
	}
	if ( $hours > 0 ) {
		return $hours . 'h';
	}
	return $minutes . ' min';
}
}

if ( ! function_exists( 'abh_library_cast_preview' ) ) {
function abh_library_cast_preview( $cast, $limit = 4 ) {
	$cast = trim( wp_strip_all_tags( (string) $cast ) );
	if ( $cast === '' ) {
		return '';
	}
	$parts = preg_split( '/\s*,\s*/', $cast );
	$names = array();
	foreach ( (array) $parts as $part ) {
		$part = trim( (string) $part );
		if ( $part === '' ) {
			continue;
		}
		$part = preg_replace( '/\s*\([^)]*\)\s*$/', '', $part );
		$part = trim( (string) $part );
		if ( $part !== '' ) {
			$names[] = $part;
		}
		if ( count( $names ) >= $limit ) {
			break;
		}
	}
	return implode( ', ', $names );
}
}

if ( ! function_exists( 'abh_library_movie_facts_markup' ) ) {
function abh_library_movie_facts_markup( $row ) {
	$post_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	if ( $post_id < 1 ) {
		return '';
	}
	$director = trim( (string) get_post_meta( $post_id, 'cf_director', true ) );
	$genres   = trim( (string) get_post_meta( $post_id, 'cf_genres', true ) );
	$runtime  = abh_library_format_runtime( get_post_meta( $post_id, 'cf_runtime', true ) );
	$released = trim( (string) get_post_meta( $post_id, 'cf_release_date', true ) );
	if ( $released !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}/', $released ) ) {
		$ts = strtotime( $released );
		$released = $ts ? date_i18n( 'F j, Y', $ts ) : $released;
	}
	$cast = abh_library_cast_preview( get_post_meta( $post_id, 'cf_cast', true ), 4 );
	$overview = trim( (string) get_post_meta( $post_id, 'cf_overview', true ) );
	if ( $overview === '' ) {
		$overview = trim( (string) get_post_meta( $post_id, 'cf_tagline', true ) );
	}
	if ( $overview !== '' ) {
		$overview = wp_trim_words( wp_strip_all_tags( $overview ), 40, '…' );
	}

	$facts = array();
	if ( $director !== '' ) {
		$facts['Director'] = $director;
	}
	if ( $released !== '' ) {
		$facts['Released'] = $released;
	}
	if ( $runtime !== '' ) {
		$facts['Runtime'] = $runtime;
	}
	if ( $genres !== '' ) {
		$facts['Genres'] = $genres;
	}
	if ( $cast !== '' ) {
		$facts['Cast'] = $cast;
	}
	if ( ! $facts && $overview === '' ) {
		return '';
	}

	$html = '<div class="movie-credits abh-library-movie-facts">';
	if ( $facts ) {
		$html .= '<dl class="movie-facts-list">';
		foreach ( $facts as $label => $value ) {
			$html .= '<div class="movie-fact">';
			$html .= '<dt>' . esc_html( $label ) . '</dt>';
			$html .= '<dd>' . esc_html( $value ) . '</dd>';
			$html .= '</div>';
		}
		$html .= '</dl>';
	}
	if ( $overview !== '' ) {
		$html .= '<p class="movie-overview">' . esc_html( $overview ) . '</p>';
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_entry_markup' ) ) {
function abh_library_entry_markup( $row ) {
	$title = trim( (string) $row['title'] );
	$year  = trim( (string) $row['year'] );
	$label = $title !== '' ? $title : 'Movie';
	$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
	$movie  = isset( $row['permalink'] ) ? (string) $row['permalink'] : '';
	$notes  = function_exists( 'abh_format_notes_html' ) ? abh_format_notes_html( $row['notes'] ) : esc_html( $row['notes'] );
	$chips  = function_exists( 'abh_format_chips_html' ) ? abh_format_chips_html( $row['formats'] ) : '';
	$rating = $row['rating'] ? (int) $row['rating'] : 0;
	$html   = '<div class="saved-movie-card">';
	$html  .= '<div class="saved-movie-poster">';
	if ( $movie !== '' ) {
		$html .= '<a href="' . esc_url( $movie ) . '">';
	}
	if ( $poster !== '' ) {
		$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $label ) . ' poster" />';
	}
	if ( $movie !== '' ) {
		$html .= '</a>';
	}
	$html .= '</div><div class="saved-movie-details">';
	$html .= '<p class="movie-title">';
	if ( $movie !== '' ) {
		$html .= '<a href="' . esc_url( $movie ) . '">' . esc_html( $title );
		if ( $year !== '' ) {
			$html .= ' <span class="movie-year">(' . esc_html( $year ) . ')</span>';
		}
		$html .= '</a>';
	} else {
		$html .= esc_html( $label );
	}
	$html .= '</p>';
	$html .= abh_library_movie_facts_markup( $row );
	$html .= '<div class="journal-meta">';
	if ( ! empty( $row['watched'] ) ) {
		$html .= '<p class="journal-status journal-status-watched">Watched</p>';
	} else {
		$html .= '<p class="journal-status">Not Watched</p>';
	}
	if ( $rating && function_exists( 'abh_profile_stars_markup' ) ) {
		$html .= '<div class="movie-rating">' . abh_profile_stars_markup( $rating ) . '</div>';
	} elseif ( $rating ) {
		$html .= '<div class="movie-rating">' . esc_html( (string) $rating ) . ' / 5</div>';
	}
	$html .= '</div>';
	if ( $chips !== '' ) {
		$html .= '<div class="journal-formats">' . $chips . '</div>';
	}
	if ( $notes !== '' ) {
		$html .= '<div class="movie-notes"><strong>Notes</strong><div class="movie-notes-text">' . $notes . '</div></div>';
	}
	$html .= '<div class="movie-actions">';
	$html .= '<button type="button" class="frm_submit button abh-library-edit" data-entry-id="' . (int) $row['id'] . '">Edit Journal</button> ';
	$html .= '<button type="button" class="library-remove-link abh-remove-library" data-entry-id="' . (int) $row['id'] . '">Remove from Library</button>';
	$html .= '</div></div></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_shortcode' ) ) {
function abh_library_shortcode() {
	if ( ! is_user_logged_in() ) {
		return '<p class="library-search-empty">Sign in to see your movie library.</p>';
	}
	if ( ! function_exists( 'abh_library_query' ) ) {
		return '';
	}
	$entry_id = get_query_var( 'entry' );
	if ( $entry_id === '' && isset( $_GET['entry'] ) ) {
		$entry_id = sanitize_text_field( wp_unslash( $_GET['entry'] ) );
	}
	if ( $entry_id !== '' && preg_match( '/^[0-9]+$/', (string) $entry_id ) ) {
		$row = abh_library_enrich( abh_library_get( (int) $entry_id, get_current_user_id() ) );
		if ( ! $row ) {
			return '<p class="library-search-empty">That journal entry was not found. <a href="' . esc_url( abh_library_listing_url() ) . '">Return to My Library</a></p>';
		}
		return abh_library_entry_markup( $row );
	}
	$data = abh_library_query( abh_library_query_filters() );
	$html = '<div class="abh-library-wrap">';
	$html .= abh_library_grid_markup( $data['items'] );
	if ( $data['pages'] > 1 ) {
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( 'pg', '%#%' ) ),
				'format'    => '',
				'current'   => max( 1, $data['page'] ),
				'total'     => $data['pages'],
				'type'      => 'list',
				'prev_text' => 'Previous',
				'next_text' => 'Next',
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-library-pages" aria-label="Library pages">' . $links . '</nav>';
		}
	}
	$html .= '</div>';
	return $html;
}
}
add_shortcode( 'abh_library', 'abh_library_shortcode' );

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
			return;
		}
		$css  = '.abh-library-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:16px;margin:0;padding:0;}';
		$css .= '.abh-library-pages{display:block;width:100%;clear:both;margin:1.5rem 0 0;padding:0;grid-column:1/-1;}';
		$css .= '.abh-library-pages .page-numbers{display:flex;flex-wrap:wrap;gap:.4rem;justify-content:center;align-items:center;list-style:none;margin:0;padding:0;}';
		$css .= '.abh-library-pages .page-numbers li{margin:0;padding:0;list-style:none;}';
		$css .= '.abh-library-pages a.page-numbers,.abh-library-pages span.page-numbers{display:inline-block;padding:.4rem .75rem;border:1px solid #c5d0d6;border-radius:8px;text-decoration:none;color:#2a4657;background:#fff;line-height:1.2;}';
		$css .= '.abh-library-pages a.page-numbers:hover,.abh-library-pages a.page-numbers:focus{border-color:#d48b1f;color:#d48b1f;}';
		$css .= '.abh-library-pages span.page-numbers.current{background:#2a4657;border-color:#2a4657;color:#fff;}';
		$css .= '.abh-library-movie-facts{margin:.35rem 0 0;padding:0;width:100%}';
		$css .= '.movie-facts-list{display:grid;gap:.45rem .85rem;margin:0 0 .75rem;padding:0}';
		$css .= '.movie-fact{display:grid;grid-template-columns:6.5rem minmax(0,1fr);gap:.35rem .75rem;margin:0;align-items:baseline}';
		$css .= '.movie-fact dt{margin:0;font-size:.78rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#5c6f7c}';
		$css .= '.movie-fact dd{margin:0;color:#304657;font-size:.98rem;line-height:1.4}';
		$css .= '.abh-library-movie-facts .movie-overview{margin:.15rem 0 0;color:#304657;font-size:1rem;line-height:1.55}';
		wp_register_style( 'abh-library', false, array(), '1.2' );
		wp_enqueue_style( 'abh-library' );
		wp_add_inline_style( 'abh-library', $css );
	}
);

add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_page( abh_library_pages() ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( strpos( $content, 'display-frm-data' ) !== false || strpos( $content, '[formidable' ) !== false ) {
			$content = preg_replace( '/\[display-frm-data[^\]]*\]/', '[abh_library]', $content );
			$content = preg_replace( '/\[formidable[^\]]*\]/', '', $content );
		}
		return $content;
	},
	5
);

add_filter( "the_content", function ( $content ) {
	if ( ! is_page( abh_library_pages() ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( abh_library_is_entry() ) {
		$back = '<a class="library-back" href="' . esc_url( abh_library_back_url() ) . '">My Library</a>';
		return $back . $content;
	}
	$q        = abh_library_search_query();
	$back     = "";
	if ( $q !== "" ) {
		$back = '<a class="library-back" href="' . esc_url( abh_library_listing_url() ) . '">My Library</a>';
	}
	$toolbar  = '<div class="controls-bar">';
	$toolbar .= '<div class="watch-filter" role="radiogroup" aria-label="Watch status">';
	$toolbar .= '<label class="watch-filter-opt"><input type="radio" name="watch-filter" value="all" /> All</label>';
	$toolbar .= '<label class="watch-filter-opt"><input type="radio" name="watch-filter" value="watched" /> Watched</label>';
	$toolbar .= '<label class="watch-filter-opt"><input type="radio" name="watch-filter" value="unwatched" /> Unwatched</label>';
	$toolbar .= '</div>';
	$toolbar .= '<form class="library-search" id="library-search-form" role="search">';
	$toolbar .= '<label class="screen-reader-text" for="library-search">Search library</label>';
	$toolbar .= '<input type="search" id="library-search" name="q" placeholder="Search Library" value="' . esc_attr( $q ) . '" autocomplete="off" />';
	$toolbar .= '<button type="submit" class="library-search-submit"' . ( $q === "" ? " disabled" : "" ) . ">Submit</button>";
	$toolbar .= '</form>';
	$toolbar .= '<select id="sort-dropdown"><option value="recent">Recently Added</option><option value="alpha-a-z">Alphabetical A-Z</option><option value="alpha-z-a">Alphabetical Z-A</option><option value="release-date-down">Release Date ↓</option><option value="release-date-up">Release Date ↑</option><option value="random">Random</option></select></div>';
	$empty = "";
	if ( $q !== "" && abh_library_entry_count() === 0 ) {
		$empty = '<p class="library-search-empty">Nothing in your library matches that search. <a href="' . esc_url( abh_library_listing_url() ) . '">Return to My Library</a></p>';
	}
	return $back . abh_library_count_markup() . $toolbar . $empty . $content;
}, 12 );

add_action( "wp_footer", function () {
	if ( ! is_page( abh_library_pages() ) || abh_library_is_entry() ) {
		return;
	}
	?>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var dropdown = document.getElementById("sort-dropdown");
  var radios = document.querySelectorAll("input[name=watch-filter]");
  var searchForm = document.getElementById("library-search-form");
  var searchInput = document.getElementById("library-search");
  if (!dropdown && !radios.length && !searchForm) return;
  var params = new URLSearchParams(window.location.search);
  if (dropdown && params.get("sort")) dropdown.value = params.get("sort");
  if (searchInput && params.get("q") && !searchInput.value) searchInput.value = params.get("q");
  var current = params.get("watched") === "1" ? "watched" : (params.get("unwatched") === "1" ? "unwatched" : "all");
  radios.forEach(function (radio) {
    radio.checked = radio.value === current;
  });
  function go(updates) {
    var next = new URLSearchParams(window.location.search);
    Object.keys(updates).forEach(function (key) {
      var val = updates[key];
      if (val === null || val === false || val === "") next.delete(key);
      else next.set(key, val);
    });
    if (!next.get("sort")) next.set("sort", "recent");
    window.location.search = next.toString();
  }
  if (dropdown) {
    dropdown.addEventListener("change", function () {
      go({ sort: dropdown.value || "recent" });
    });
  }
  radios.forEach(function (radio) {
    radio.addEventListener("change", function () {
      if (!radio.checked) return;
      if (radio.value === "watched") go({ watched: "1", unwatched: null });
      else if (radio.value === "unwatched") go({ unwatched: "1", watched: null });
      else go({ watched: null, unwatched: null });
    });
  });
  if (searchForm && searchInput) {
    var searchBtn = searchForm.querySelector(".library-search-submit");
    function syncSearchBtn() {
      if (searchBtn) searchBtn.disabled = !(searchInput.value || "").trim();
    }
    syncSearchBtn();
    searchInput.addEventListener("input", syncSearchBtn);
    searchForm.addEventListener("submit", function (event) {
      event.preventDefault();
      var q = (searchInput.value || "").trim();
      if (!q) return;
      go({ q: q });
    });
    searchInput.addEventListener("search", function () {
      syncSearchBtn();
      if ((searchInput.value || "").trim() === "" && params.get("q")) go({ q: null });
    });
  }
});
</script>
	<?php
}, 99 );
