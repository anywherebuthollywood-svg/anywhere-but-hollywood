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

if ( ! function_exists( 'abh_library_search_sql' ) ) {
function abh_library_search_sql() {
	global $wpdb;
	$q = abh_library_search_query();
	if ( $q === "" ) {
		return array(
			"join"  => "",
			"where" => "",
			"args"  => array(),
		);
	}
	$title = (int) abh_frm_field_id( "tzsf2" );
	$year  = (int) abh_frm_field_id( "v0y1r" );
	$notes = (int) abh_frm_field_id( "t0fci" );
	return array(
		"join"  => " INNER JOIN {$wpdb->prefix}frm_item_metas s ON s.item_id = e.id AND s.field_id IN ({$title},{$year},{$notes})",
		"where" => " AND s.meta_value LIKE %s",
		"args"  => array( "%" . $wpdb->esc_like( $q ) . "%" ),
	);
}
}

if ( ! function_exists( 'abh_library_search_entry_ids' ) ) {
function abh_library_search_entry_ids() {
	if ( ! is_user_logged_in() ) {
		return array( 0 );
	}
	$q = abh_library_search_query();
	if ( $q === "" ) {
		return array();
	}
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT e.id FROM {$wpdb->prefix}frm_items e INNER JOIN {$wpdb->prefix}frm_item_metas s ON s.item_id = e.id AND s.field_id IN (%d,%d,%d) WHERE e.form_id = %d AND e.user_id = %d AND e.is_draft = 0 AND s.meta_value LIKE %s",
			abh_frm_field_id( "tzsf2" ),
			abh_frm_field_id( "v0y1r" ),
			abh_frm_field_id( "t0fci" ),
			abh_frm_form_id( "saved-movies-form" ),
			get_current_user_id(),
			"%" . $wpdb->esc_like( $q ) . "%"
		)
	);
	$ids = array_values( array_filter( array_map( "intval", (array) $ids ) ) );
	return $ids ? $ids : array( 0 );
}
}

if ( ! function_exists( 'abh_library_entry_count' ) ) {
function abh_library_entry_count() {
	if ( ! is_user_logged_in() ) {
		return 0;
	}
	global $wpdb;
	$uid    = get_current_user_id();
	$search = abh_library_search_sql();
	$all    = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT e.id) FROM {$wpdb->prefix}frm_items e{$search["join"]} WHERE e.form_id = %d AND e.user_id = %d AND e.is_draft = 0{$search["where"]}",
			array_merge( array( abh_frm_form_id( "saved-movies-form" ), $uid ), $search["args"] )
		)
	);
	$watched_args = array_merge( array( abh_frm_field_id( "lfov1" ), abh_frm_form_id( "saved-movies-form" ), $uid, "%Watched%" ), $search["args"] );
	$watched      = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT e.id) FROM {$wpdb->prefix}frm_items e INNER JOIN {$wpdb->prefix}frm_item_metas m ON m.item_id = e.id AND m.field_id = %d{$search["join"]} WHERE e.form_id = %d AND e.user_id = %d AND e.is_draft = 0 AND m.meta_value LIKE %s{$search["where"]}",
			$watched_args
		)
	);
	if ( abh_library_is_watched_filter() ) {
		return $watched;
	}
	if ( abh_library_is_unwatched_filter() ) {
		return max( 0, $all - $watched );
	}
	return $all;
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
		if ( $item === "" || $item === "Other" ) {
			continue;
		}
		$html .= '<span class="journal-format-chip">' . esc_html( $item ) . "</span>";
	}
	return $html;
}
}

add_filter( "frm_display_value", function ( $value, $field ) {
	$id = is_object( $field ) ? (int) $field->id : 0;
	if ( $id === abh_frm_field_id( "t0fci" ) && abh_library_is_entry() ) {
		return abh_format_notes_html( $value );
	}
	if ( $id === abh_frm_field_id( "vc4fh" ) && abh_library_is_entry() ) {
		return abh_format_chips_html( $value );
	}
	return $value;
}, 20, 2 );

add_filter( "body_class", function ( $classes ) {
	if ( abh_library_is_entry() ) {
		$classes[] = "library-entry";
	}
	return $classes;
} );

add_filter( "frm_filter_view", function ( $view ) {
	$library_views = array( 7325, 7714, 7635, 7658, 7700, 7709 );
	if ( empty( $view->ID ) || ! in_array( (int) $view->ID, $library_views, true ) ) {
		return $view;
	}
	if ( abh_library_is_entry() ) {
		return $view;
	}
	$view->frm_page_size = 48;
	$sort                = isset( $_GET["sort"] ) ? sanitize_title( wp_unslash( $_GET["sort"] ) ) : "recent";
	if ( $sort === "" ) {
		$sort = "recent";
	}
	$orders = array(
		"recent"             => array( array( "created_at" ), array( "DESC" ) ),
		"alpha-a-z"          => array( array( (string) abh_frm_field_id( "tzsf2" ) ), array( "ASC" ) ),
		"alpha-z-a"          => array( array( (string) abh_frm_field_id( "tzsf2" ) ), array( "DESC" ) ),
		"random"             => array( array( "rand" ), array( "DESC" ) ),
		"release-date-down"  => array( array( (string) abh_frm_field_id( "kcpb52" ) ), array( "DESC" ) ),
		"release-date-up"    => array( array( (string) abh_frm_field_id( "kcpb52" ) ), array( "ASC" ) ),
	);
	if ( isset( $orders[ $sort ] ) ) {
		$view->frm_order_by = $orders[ $sort ][0];
		$view->frm_order    = $orders[ $sort ][1];
	}
	$watched   = isset( $_GET["watched"] ) && (string) $_GET["watched"] === "1";
	$unwatched = isset( $_GET["unwatched"] ) && (string) $_GET["unwatched"] === "1";
	$q         = abh_library_search_query();
	if ( $watched && $unwatched ) {
		$unwatched = false;
	}
	if ( ! $watched && ! $unwatched && $q === "" ) {
		return $view;
	}
	$keys = array( "frm_where", "frm_where_is", "frm_where_val", "frm_where_or", "frm_where_group", "frm_where_group_or" );
	foreach ( $keys as $key ) {
		if ( ! isset( $view->$key ) || ! is_array( $view->$key ) ) {
			$view->$key = array();
		}
	}
	$watched_field = (string) abh_frm_field_id( "lfov1" );
	if ( ( $watched || $unwatched ) && ! in_array( $watched_field, $view->frm_where, true ) && ! in_array( (int) $watched_field, $view->frm_where, true ) ) {
		$view->frm_where[]          = $watched_field;
		$view->frm_where_is[]       = $watched ? "LIKE" : "not LIKE";
		$view->frm_where_val[]      = "Watched";
		$view->frm_where_or[]       = 0;
		$view->frm_where_group[]    = 0;
		$view->frm_where_group_or[] = 0;
	}
	if ( $q !== "" && ! in_array( "id", $view->frm_where, true ) ) {
		$ids                        = abh_library_search_entry_ids();
		$view->frm_where[]          = "id";
		$view->frm_where_is[]       = "=";
		$view->frm_where_val[]      = implode( ",", $ids );
		$view->frm_where_or[]       = 0;
		$view->frm_where_group[]    = 0;
		$view->frm_where_group_or[] = 0;
	}
	return $view;
} );

add_filter( "the_content", function ( $content ) {
	if ( ! is_page( abh_library_pages() ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( abh_library_is_entry() ) {
		$back = '<a class="library-back" href="' . esc_url( abh_library_back_url() ) . '">My Library</a>';
		return $back . $content . abh_library_justwatch_section();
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
