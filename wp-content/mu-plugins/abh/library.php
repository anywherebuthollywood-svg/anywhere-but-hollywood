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

if ( ! function_exists( 'abh_library_is_viewings_view' ) ) {
function abh_library_is_viewings_view() {
	return isset( $_GET['view'] ) && sanitize_title( wp_unslash( $_GET['view'] ) ) === 'viewings';
}
}

if ( ! function_exists( 'abh_library_back_url' ) ) {
function abh_library_back_url( $base = '' ) {
	$args = array();
	foreach ( array( 'sort', 'watched', 'unwatched', 'q', 'view' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== '' ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	if ( empty( $args['sort'] ) ) {
		$args['sort'] = abh_library_is_viewings_view() ? 'date-down' : 'recent';
	}
	$target = $base !== '' ? $base : get_permalink();
	return add_query_arg( $args, $target );
}
}

if ( ! function_exists( 'abh_library_listing_url' ) ) {
function abh_library_listing_url( $view = null, $base = '' ) {
	$args = array();
	foreach ( array( 'sort', 'watched', 'unwatched' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== '' ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	if ( $view === null ) {
		$view = abh_library_is_viewings_view() ? 'viewings' : '';
	}
	if ( $view === 'viewings' ) {
		$args['view'] = 'viewings';
		unset( $args['watched'], $args['unwatched'] );
		if ( empty( $args['sort'] ) || ! in_array( $args['sort'], array( 'date-down', 'date-up', 'added-down', 'added-up', 'alpha-a-z', 'alpha-z-a', 'note-a-z', 'note-z-a' ), true ) ) {
			$args['sort'] = 'date-down';
		}
	} else {
		unset( $args['view'] );
		if ( empty( $args['sort'] ) || in_array( $args['sort'], array( 'date-down', 'date-up', 'added-down', 'added-up', 'note-a-z', 'note-z-a' ), true ) ) {
			$args['sort'] = 'recent';
		}
	}
	if ( empty( $args['sort'] ) ) {
		$args['sort'] = 'recent';
	}
	$target = $base !== '' ? $base : get_permalink();
	$url    = remove_query_arg( array( 'view', 'pg', 'q', 'entry', 'watched', 'unwatched', 'sort' ), $target );
	return add_query_arg( $args, $url );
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
function abh_library_query_filters( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$watched = '';
	if ( abh_library_is_watched_filter() ) {
		$watched = '1';
	} elseif ( abh_library_is_unwatched_filter() ) {
		$watched = 'unwatched';
	}
	$sort = isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '';
	if ( $sort === '' ) {
		$sort = abh_library_is_viewings_view() ? 'date-down' : 'recent';
	}
	if ( ! abh_library_is_viewings_view() && ( $sort === 'rating-down' || $sort === 'rating-up' ) ) {
		if ( abh_library_is_unwatched_filter() || ! function_exists( 'abh_library_user_has_ratings' ) || ! abh_library_user_has_ratings( $user_id ) ) {
			$sort = 'recent';
		}
	}
	$page = 1;
	if ( isset( $_GET['pg'] ) ) {
		$page = (int) $_GET['pg'];
	} elseif ( get_query_var( 'paged' ) ) {
		$page = (int) get_query_var( 'paged' );
	}
	return array(
		'user_id'  => $user_id,
		'q'        => abh_library_search_query(),
		'watched'  => $watched,
		'sort'     => $sort,
		'page'     => max( 1, $page ),
		'per_page' => abh_library_is_viewings_view() ? 50 : 48,
	);
}
}

if ( ! function_exists( 'abh_library_entry_count' ) ) {
function abh_library_entry_count( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 ) {
		return 0;
	}
	$filters = abh_library_query_filters( $user_id );
	if ( abh_library_is_viewings_view() ) {
		if ( ! function_exists( 'abh_library_viewings_query' ) ) {
			return 0;
		}
		$data = abh_library_viewings_query( array_merge( $filters, array( 'count_only' => true ) ) );
		return isset( $data['total'] ) ? (int) $data['total'] : 0;
	}
	if ( ! function_exists( 'abh_library_query' ) ) {
		return 0;
	}
	$data = abh_library_query( array_merge( $filters, array( 'count_only' => true ) ) );
	return isset( $data['total'] ) ? (int) $data['total'] : 0;
}
}

if ( ! function_exists( 'abh_library_count_markup' ) ) {
function abh_library_count_markup( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 ) {
		return "";
	}
	$n = abh_library_entry_count( $user_id );
	if ( abh_library_is_viewings_view() ) {
		$text = sprintf( _n( "%s entry", "%s entries", $n ), number_format_i18n( $n ) );
	} elseif ( abh_library_is_watched_filter() ) {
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

if ( ! function_exists( 'abh_library_viewings_markup' ) ) {
function abh_library_viewings_markup( $viewings ) {
	if ( ! is_array( $viewings ) || ! $viewings ) {
		return '';
	}
	$html = '<div class="journal-viewings"><strong>Log</strong><ul class="journal-viewings-list">';
	foreach ( $viewings as $viewing ) {
		$date   = function_exists( 'abh_library_format_watched_at' ) ? abh_library_format_watched_at( isset( $viewing['watched_at'] ) ? $viewing['watched_at'] : '' ) : '';
		$format = isset( $viewing['format'] ) ? trim( (string) $viewing['format'] ) : '';
		$note   = isset( $viewing['note'] ) ? trim( (string) $viewing['note'] ) : '';
		if ( $date === '' && $format === '' && $note === '' ) {
			continue;
		}
		$meta = array();
		if ( $date !== '' ) {
			$meta[] = $date;
		}
		if ( $format !== '' ) {
			$meta[] = $format;
		}
		$html .= '<li class="journal-viewing">';
		if ( $meta ) {
			$html .= '<div class="journal-viewing-meta">' . esc_html( implode( ' · ', $meta ) ) . '</div>';
		}
		if ( $note !== '' ) {
			$html .= '<div class="journal-viewing-note">' . esc_html( $note ) . '</div>';
		}
		$html .= '</li>';
	}
	$html .= '</ul></div>';
	return strpos( $html, '<li' ) === false ? '' : $html;
}
}

add_filter( "body_class", function ( $classes ) {
	if ( abh_library_is_entry() ) {
		$classes[] = "library-entry";
	}
	if ( is_page( abh_library_pages() ) && abh_library_is_viewings_view() && ! abh_library_is_entry() ) {
		$classes[] = "library-viewings";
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
function abh_library_entry_url( $id, $base = '' ) {
	$id = (int) $id;
	if ( $base === '' ) {
		$base = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	}
	if ( ! $base ) {
		$base = home_url( '/library/' );
	}
	$url = trailingslashit( $base ) . 'entry/' . $id . '/';
	$on_share = function_exists( 'abh_library_share_is_request' ) && abh_library_share_is_request();
	if ( ( function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() ) ) || $on_share ) {
		$kept = array(
			'sort'      => isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '',
			'watched'   => isset( $_GET['watched'] ) ? sanitize_text_field( wp_unslash( $_GET['watched'] ) ) : '',
			'unwatched' => isset( $_GET['unwatched'] ) ? sanitize_text_field( wp_unslash( $_GET['unwatched'] ) ) : '',
			'q'         => function_exists( 'abh_library_search_query' ) ? abh_library_search_query() : '',
		);
		if ( $on_share && isset( $_GET['view'] ) ) {
			$kept['view'] = sanitize_title( wp_unslash( $_GET['view'] ) );
		}
		$url = add_query_arg( array_filter( $kept ), $url );
	}
	return $url;
}
}

if ( ! function_exists( 'abh_library_grid_markup' ) ) {
function abh_library_grid_markup( $items, $base = '' ) {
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
		$href   = abh_library_entry_url( $row['id'], $base );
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

if ( ! function_exists( 'abh_library_notes_preview' ) ) {
function abh_library_notes_preview( $notes, $limit = 90 ) {
	$text = function_exists( 'abh_unwrap_notes' ) ? abh_unwrap_notes( (string) $notes ) : trim( wp_strip_all_tags( (string) $notes ) );
	$text = preg_replace( '/\s+/u', ' ', $text );
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return '';
	}
	$limit = max( 20, (int) $limit );
	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		if ( mb_strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $limit );
		$cut = preg_replace( '/\s+\S*$/u', '', $cut );
		if ( $cut === '' ) {
			$cut = mb_substr( $text, 0, $limit );
		}
		return rtrim( $cut, " \t.,;:!-–—" ) . '...';
	}
	if ( strlen( $text ) <= $limit ) {
		return $text;
	}
	$cut = substr( $text, 0, $limit );
	$cut = preg_replace( '/\s+\S*$/', '', $cut );
	if ( $cut === '' ) {
		$cut = substr( $text, 0, $limit );
	}
	return rtrim( $cut, " \t.,;:!-–—" ) . '...';
}
}

if ( ! function_exists( 'abh_library_viewings_table_markup' ) ) {
function abh_library_viewings_table_markup( $items, $base = '' ) {
	if ( ! $items ) {
		if ( abh_library_search_query() !== '' ) {
			return '';
		}
		if ( $base !== '' ) {
			return '<p class="library-search-empty">No watched films in this library yet.</p>';
		}
		return '<p class="library-search-empty">No watched films yet. Mark a movie watched in your journal to start the list.</p>';
	}
	$html  = '<div class="abh-library-viewings-table-wrap">';
	$html .= '<table class="abh-library-viewings-table">';
	$html .= '<thead><tr><th scope="col" class="abh-viewing-date">Watched</th><th scope="col">Title</th><th scope="col" class="abh-viewing-format">Format</th><th scope="col">Notes</th></tr></thead><tbody>';
	foreach ( $items as $row ) {
		if ( ! empty( $row['divider_before'] ) ) {
			$html .= '<tr class="abh-viewings-divider"><td colspan="4"><span>No Watch Date</span></td></tr>';
		}
		$viewed = function_exists( 'abh_library_format_watched_at' ) ? abh_library_format_watched_at( $row['watched_at'], true ) : '';
		$title  = trim( (string) $row['title'] );
		$year   = trim( (string) $row['year'] );
		$format = trim( (string) $row['format'] );
		$notes  = abh_library_notes_preview( isset( $row['note'] ) ? $row['note'] : '' );
		$href   = function_exists( 'abh_library_entry_url' ) ? abh_library_entry_url( $row['library_id'], $base ) : '';
		$label  = $title !== '' ? $title : 'Untitled';
		if ( $title !== '' && $year !== '' ) {
			$label = $title . ' (' . $year . ')';
		}
		$html .= '<tr>';
		$html .= '<td class="abh-viewing-date" data-label="Watched">' . esc_html( $viewed !== '' ? $viewed : '—' ) . '</td>';
		$html .= '<td class="abh-viewing-title" data-label="Title">';
		if ( $href !== '' ) {
			$html .= '<a href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
		} else {
			$html .= esc_html( $label );
		}
		$html .= '</td>';
		$html .= '<td class="abh-viewing-format" data-label="Format">' . esc_html( $format !== '' ? $format : '—' ) . '</td>';
		$html .= '<td class="abh-viewing-notes" data-label="Notes">' . esc_html( $notes !== '' ? $notes : '—' ) . '</td>';
		$html .= '</tr>';
	}
	$html .= '</tbody></table></div>';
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
		$overview = trim( wp_strip_all_tags( $overview ) );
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
function abh_library_entry_markup( $row, $editable = true ) {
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
		$html .= '<p class="journal-status journal-status-watched" role="status">Watched</p>';
	} else {
		$html .= '<p class="journal-status" role="status">Unwatched</p>';
	}
	if ( $rating && function_exists( 'abh_profile_stars_markup' ) ) {
		$html .= '<div class="movie-rating">' . abh_profile_stars_markup( $rating ) . '</div>';
	} elseif ( $rating ) {
		$html .= '<div class="movie-rating">' . esc_html( (string) $rating ) . ' / 5</div>';
	}
	$html .= '</div>';
	$viewings_html = function_exists( 'abh_library_viewings_markup' ) ? abh_library_viewings_markup( isset( $row['viewings'] ) ? $row['viewings'] : array() ) : '';
	if ( $viewings_html !== '' ) {
		$html .= $viewings_html;
	} elseif ( $chips !== '' ) {
		$html .= '<div class="journal-formats">' . $chips . '</div>';
	}
	if ( $notes !== '' ) {
		$html .= '<div class="movie-notes"><strong>Notes</strong><div class="movie-notes-text">' . $notes . '</div></div>';
	}
	if ( $editable ) {
		$html .= '<div class="movie-actions">';
		$html .= '<button type="button" class="frm_submit button abh-library-edit abh-gold-hover" data-entry-id="' . (int) $row['id'] . '" autofocus>Edit Log</button> ';
		$html .= '<button type="button" class="frm_submit button abh-remove-library" data-entry-id="' . (int) $row['id'] . '">Remove from Library</button>';
		$html .= '</div>';
	}
	$html .= '</div></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_shortcode' ) ) {
function abh_library_shortcode() {
	if ( ! is_user_logged_in() ) {
		return '<p class="library-search-empty">Sign in to see your movie library.</p>';
	}
	$entry_id = get_query_var( 'entry' );
	if ( $entry_id === '' && isset( $_GET['entry'] ) ) {
		$entry_id = sanitize_text_field( wp_unslash( $_GET['entry'] ) );
	}
	if ( $entry_id !== '' && preg_match( '/^[0-9]+$/', (string) $entry_id ) ) {
		if ( ! function_exists( 'abh_library_get' ) ) {
			return '';
		}
		$row = abh_library_enrich( abh_library_get( (int) $entry_id, get_current_user_id() ) );
		if ( ! $row ) {
			return '<p class="library-search-empty">That journal entry was not found. <a href="' . esc_url( abh_library_listing_url() ) . '">Return to My Library</a></p>';
		}
		return abh_library_entry_markup( $row );
	}
	$filters = abh_library_query_filters();
	if ( abh_library_is_viewings_view() ) {
		if ( ! function_exists( 'abh_library_viewings_query' ) ) {
			return '';
		}
		$data = abh_library_viewings_query( $filters );
		$html = '<div class="abh-library-wrap abh-library-viewings-mode">';
		$html .= abh_library_viewings_table_markup( $data['items'] );
	} else {
		if ( ! function_exists( 'abh_library_query' ) ) {
			return '';
		}
		$data = abh_library_query( $filters );
		$html = '<div class="abh-library-wrap">';
		$html .= abh_library_grid_markup( $data['items'] );
	}
	if ( $data['pages'] > 1 ) {
		$base_args = array();
		if ( abh_library_is_viewings_view() ) {
			$base_args['view'] = 'viewings';
		}
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( array_merge( $base_args, array( 'pg' => '%#%' ) ) ) ),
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

if ( ! function_exists( 'abh_library_toolbar_markup' ) ) {
function abh_library_toolbar_markup( $user_id = 0, $base = '' ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$q         = abh_library_search_query();
	$viewings  = abh_library_is_viewings_view();
	$shelf_url = abh_library_listing_url( 'shelf', $base );
	$view_url  = abh_library_listing_url( 'viewings', $base );
	$toolbar   = '<div class="controls-bar' . ( $viewings ? ' controls-bar-viewings' : '' ) . '">';
	$toolbar  .= '<div class="library-toolbar-modes">';
	$toolbar  .= '<div class="library-view-toggle" role="navigation" aria-label="Library view">';
	$toolbar  .= '<a class="library-view-opt' . ( $viewings ? '' : ' is-active' ) . '" href="' . esc_url( $shelf_url ) . '"' . ( $viewings ? '' : ' aria-current="page"' ) . '>Library</a>';
	$toolbar  .= '<a class="library-view-opt' . ( $viewings ? ' is-active' : '' ) . '" href="' . esc_url( $view_url ) . '"' . ( $viewings ? ' aria-current="page"' : '' ) . '>Log</a>';
	$toolbar  .= '</div>';
	if ( ! $viewings ) {
		$toolbar .= '<div class="watch-filter" role="radiogroup" aria-label="Watch status">';
		$toolbar .= '<label class="watch-filter-opt"><input type="radio" name="watch-filter" value="all" /> All</label>';
		$toolbar .= '<label class="watch-filter-opt"><input type="radio" name="watch-filter" value="watched" /> Watched</label>';
		$toolbar .= '<label class="watch-filter-opt"><input type="radio" name="watch-filter" value="unwatched" /> Unwatched</label>';
		$toolbar .= '</div>';
	}
	$toolbar .= '</div>';
	$toolbar .= '<form class="library-search" id="library-search-form" role="search">';
	$toolbar .= '<label class="screen-reader-text" for="library-search">Search library</label>';
	$toolbar .= '<input type="search" id="library-search" name="q" placeholder="' . esc_attr( $viewings ? 'Search viewings' : 'Search Library' ) . '" value="' . esc_attr( $q ) . '" autocomplete="off" />';
	$toolbar .= '<button type="submit" class="library-search-submit"' . ( $q === '' ? ' disabled' : '' ) . '>Search</button>';
	$toolbar .= '</form>';
	if ( $viewings ) {
		$toolbar .= '<div class="library-sort"><select id="sort-dropdown"><option value="date-down">Date Watched ↓</option><option value="date-up">Date Watched ↑</option><option value="alpha-a-z">Title A-Z</option><option value="alpha-z-a">Title Z-A</option><option value="note-a-z">Notes A-Z</option><option value="note-z-a">Notes Z-A</option></select></div>';
	} else {
		$has_ratings = ! abh_library_is_unwatched_filter()
			&& function_exists( 'abh_library_user_has_ratings' )
			&& abh_library_user_has_ratings( $user_id );
		$rating_down = $base !== '' ? 'Rating ↓' : 'My Rating ↓';
		$rating_up   = $base !== '' ? 'Rating ↑' : 'My Rating ↑';
		$toolbar    .= '<div class="library-sort"><select id="sort-dropdown"><option value="recent">Recently Added</option><option value="alpha-a-z">Alphabetical A-Z</option><option value="alpha-z-a">Alphabetical Z-A</option><option value="release-date-down">Release Date ↓</option><option value="release-date-up">Release Date ↑</option>';
		if ( $has_ratings ) {
			$toolbar .= '<option value="rating-down">' . esc_html( $rating_down ) . '</option><option value="rating-up">' . esc_html( $rating_up ) . '</option>';
		}
		$toolbar .= '<option value="random">Random</option></select></div>';
	}
	$toolbar .= '</div>';
	return $toolbar;
}
}

if ( ! function_exists( 'abh_library_styles_active' ) ) {
function abh_library_styles_active() {
	if ( function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() ) ) {
		return true;
	}
	return function_exists( 'abh_library_share_is_request' ) && abh_library_share_is_request() && ! is_404();
}
}

add_action(
	'wp_head',
	function () {
		if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) || abh_library_is_entry() ) {
			return;
		}
		echo '<style id="abh-hide-library-title">body.page-id-7311:not(.library-entry) h1.entry-title,body.page-id-9014:not(.library-entry) h1.entry-title,body.page-id-9240:not(.library-entry) h1.entry-title{display:none!important}</style>';
	},
	200
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'abh_library_styles_active' ) || ! abh_library_styles_active() ) {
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
		$css .= '.journal-meta{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;width:100%;margin:1rem 0 0;}';
		$css .= '.journal-status{display:inline-flex!important;float:none!important;align-items:center;margin:0;padding:.4rem .9rem;border:1px solid #c5d0d6;border-radius:999px;background:#eef2f4;font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;line-height:1.2;color:#5c6f7c!important;}';
		$css .= '.journal-status.journal-status-watched{border-color:#2A4657!important;background:#2A4657!important;color:#fff!important;}';
		$css .= '.movie-actions{display:flex;align-items:center;justify-content:flex-start;gap:12px;flex-wrap:wrap;margin-top:22px;padding-top:16px;border-top:1px solid rgba(0,0,0,.08);width:100%;}';
		$css .= '.movie-actions button.frm_submit.button{border-radius:999px!important;display:inline-block!important;transition:background .25s ease,border-color .25s ease,box-shadow .25s ease,transform .25s ease;}';
		$css .= '.movie-actions button.frm_submit.button.abh-library-edit:hover{background:linear-gradient(180deg,#FFD67A 0%,#E1A33B 100%)!important;border-color:#C98C28!important;color:#2A4657!important;transform:translateY(-2px)!important;box-shadow:0 4px 10px rgba(0,0,0,.15)!important;}';
		$css .= '.movie-actions button.frm_submit.button.abh-library-edit:focus,.movie-actions button.frm_submit.button.abh-library-edit:focus-visible{outline:none!important;}';
		$css .= '.movie-actions button.frm_submit.button.abh-library-edit:focus:not(:hover){background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;border-color:#B67818!important;transform:none!important;box-shadow:none!important;}';
		$css .= '.movie-actions button.frm_submit.button.abh-remove-library{background:#fff!important;color:#2A4657!important;border:1px solid rgba(42,70,87,.28)!important;box-shadow:none!important;transform:none!important;}';
		$css .= '.movie-actions button.frm_submit.button.abh-remove-library:hover,.movie-actions button.frm_submit.button.abh-remove-library:focus{border-color:#C98C28!important;color:#2A4657!important;background:#fff!important;box-shadow:none!important;transform:none!important;}';
		$css .= '.library-toolbar-modes{display:inline-flex;align-items:center;gap:14px;flex:0 0 auto;padding-right:12px;margin-right:2px;border-right:1px solid #e2e8ec;}';
		$css .= '.library-view-toggle{display:inline-flex;align-items:stretch;gap:0;border:0;border-radius:0;overflow:visible;background:transparent;flex:0 0 auto;height:40px;box-shadow:inset 0 -2px 0 #e7eef2;}';
		$css .= '.library-view-opt{display:inline-flex;align-items:center;padding:0 .85rem;height:100%;font-size:.78rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;text-decoration:none;color:#7a8b95;line-height:1.2;border-bottom:2px solid transparent;box-sizing:border-box;}';
		$css .= '.library-view-opt:hover,.library-view-opt:focus{color:#2a4657;text-decoration:none;}';
		$css .= '.library-view-opt.is-active{background:transparent;color:#2a4657;border-bottom-color:#d48b1f;}';
		$css .= '.library-view-opt.is-active:hover,.library-view-opt.is-active:focus{color:#2a4657;}';
		$css .= '.journal-viewings{margin:.75rem 0 1rem;}';
		$css .= '.journal-viewings strong{display:block;margin-bottom:8px;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7c86;}';
		$css .= '.journal-viewings-list{display:flex;flex-direction:column;gap:.5rem;margin:0;padding:0;list-style:none;}';
		$css .= '.journal-viewings-list li,.journal-viewing{margin:0;padding:.55rem .75rem;border:1px solid #e2e8ec;border-radius:10px;background:#f7fafb;color:#2A4657;font-size:.95rem;line-height:1.35;}';
		$css .= '.journal-viewing-meta{font-weight:600;color:#2A4657;}';
		$css .= '.journal-viewing-note{margin:.15rem 0 0;font-weight:500;color:#5c6f7c;font-size:.92rem;}';
		$css .= '.journal-viewing-meta+.journal-viewing-note{margin-top:.25rem;}';
		$css .= '.abh-library-viewings-table-wrap{width:100%;overflow-x:auto;margin:0;padding:0;}';
		$css .= '.abh-library-viewings-table{width:100%;border-collapse:collapse;table-layout:fixed;font-size:.98rem;color:#304657;}';
		$css .= '.abh-library-viewings-table th{text-align:left;font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#5c6f7c;padding:.55rem .5rem;border-bottom:2px solid #d7e0e6;}';
		$css .= '.abh-library-viewings-table td{padding:.7rem .5rem;border-bottom:1px solid #e7eef2;vertical-align:middle;word-wrap:break-word;}';
		$css .= '.abh-library-viewings-table tbody tr:hover{background:#f7fafb;}';
		$css .= '.abh-library-viewings-table tr.abh-viewings-divider,.abh-library-viewings-table tr.abh-viewings-divider:hover{background:transparent;}';
		$css .= '.abh-library-viewings-table tr.abh-viewings-divider td{padding:1.1rem .5rem .45rem;border-bottom:0;color:#7a8b95;font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;vertical-align:bottom;}';
		$css .= '.abh-library-viewings-table tr.abh-viewings-divider span{display:inline-block;padding:.15rem 0;border-bottom:1px solid #d7e0e6;}';
		$css .= '.abh-library-viewings-table .abh-viewing-date{width:6.4rem;max-width:6.4rem;white-space:nowrap;overflow:hidden;text-overflow:clip;color:#2a4657;font-variant-numeric:tabular-nums;font-size:.9rem;line-height:1.3;box-sizing:border-box;padding-left:.65rem;padding-right:.5rem;}';
		$css .= '.abh-library-viewings-table .abh-viewing-format{width:5.75rem;max-width:5.75rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:.9rem;line-height:1.3;box-sizing:border-box;}';
		$css .= '.abh-library-viewings-table .abh-viewing-title{width:34%;font-size:.9rem;line-height:1.3;}';
		$css .= '.abh-viewing-notes{color:#5c6f7c;font-size:.9rem;line-height:1.3;}';
		$css .= '.abh-viewing-title a{color:#2a4657;text-decoration:none;font-weight:600;}';
		$css .= '.abh-viewing-title a:hover,.abh-viewing-title a:focus{color:#d48b1f;}';
		$css .= '@media (max-width:640px){.abh-library-viewings-table thead{display:none;}.abh-library-viewings-table,.abh-library-viewings-table tbody,.abh-library-viewings-table tr,.abh-library-viewings-table td{display:block;width:100%;max-width:none;}.abh-library-viewings-table tr{margin:0 0 .85rem;padding:.75rem .85rem;border:1px solid #e2e8ec;border-radius:12px;background:#fff;}.abh-library-viewings-table tr.abh-viewings-divider{margin:0 0 .5rem;padding:.35rem 0;border:0;background:transparent;border-radius:0;}.abh-library-viewings-table tr.abh-viewings-divider td{padding:.2rem 0;}.abh-library-viewings-table tr.abh-viewings-divider td::before{display:none;}.abh-library-viewings-table td{padding:.2rem 0;border:0;vertical-align:top;}.abh-library-viewings-table td::before{content:attr(data-label);display:block;font-size:.68rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#7a8b95;margin:0 0 .1rem;}.abh-library-viewings-table .abh-viewing-date,.abh-library-viewings-table .abh-viewing-format,.abh-library-viewings-table .abh-viewing-title{width:auto;max-width:none;white-space:normal;overflow:visible;padding-left:0;padding-right:0;}}';
		$css .= '#sort-dropdown{display:block;box-sizing:border-box!important;width:auto!important;min-width:0;max-width:100%;height:40px;margin:0;padding:0 2.75rem 0 1rem!important;border:1px solid #1f3442!important;border-radius:999px;background:#2A4657!important;background-image:none!important;color:#fff!important;font-size:14px;font-weight:600;line-height:38px;cursor:pointer;appearance:none!important;-webkit-appearance:none!important;-moz-appearance:none!important;}';
		$css .= '#sort-dropdown::-ms-expand{display:none;}';
		$css .= '.library-sort{position:relative;display:inline-flex;flex:0 0 auto;align-items:center;max-width:100%;}';
		$css .= '.library-sort::after{content:"";position:absolute;right:14px;top:50%;width:12px;height:12px;margin-top:-2px;transform:translateY(-50%);pointer-events:none;z-index:1;background:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'20\' height=\'20\' viewBox=\'0 0 20 20\' fill=\'white\'%3E%3Cpath d=\'M5 7l5 5 5-5\'/%3E%3C/svg%3E") center/12px 12px no-repeat;}';
		$css .= '.library-sort:focus-within{border-radius:999px;box-shadow:0 0 0 3px rgba(42,70,87,.12);}';
		$css .= '#sort-dropdown:hover,#sort-dropdown:focus{border-color:#2A4657;outline:none;}';
		$css .= '#sort-dropdown option{background-color:#2A4657;color:#fff;}';
		wp_register_style( 'abh-library', false, array(), '3.1' );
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
	$q       = abh_library_search_query();
	$back    = "";
	if ( $q !== "" ) {
		$back = '<a class="library-back" href="' . esc_url( abh_library_listing_url() ) . '">My Library</a>';
	}
	$toolbar = abh_library_toolbar_markup();
	$empty = "";
	if ( $q !== "" && abh_library_entry_count() === 0 ) {
		$empty = '<p class="library-search-empty">Nothing in your library matches that search. <a href="' . esc_url( abh_library_listing_url() ) . '">Return to My Library</a></p>';
	}
	return $back . abh_library_count_markup() . $toolbar . $empty . $content;
}, 12 );

add_action( "wp_footer", function () {
	if ( ! function_exists( 'abh_library_styles_active' ) || ! abh_library_styles_active() || abh_library_is_entry() ) {
		return;
	}
	if ( function_exists( 'abh_library_share_is_entry' ) && abh_library_share_is_entry() ) {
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
  function fitSortDropdown() {
    if (!dropdown) return;
    var opt = dropdown.options[dropdown.selectedIndex];
    if (!opt) return;
    var probe = document.createElement("span");
    var cs = window.getComputedStyle(dropdown);
    probe.textContent = opt.text;
    probe.style.cssText = "position:absolute;left:-99999px;top:0;white-space:nowrap;visibility:hidden;font-size:" + cs.fontSize + ";font-weight:" + cs.fontWeight + ";font-family:" + cs.fontFamily + ";letter-spacing:" + cs.letterSpacing + ";text-transform:" + cs.textTransform + ";";
    document.body.appendChild(probe);
    var textW = probe.getBoundingClientRect().width;
    document.body.removeChild(probe);
    var pad = (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0);
    var border = (parseFloat(cs.borderLeftWidth) || 0) + (parseFloat(cs.borderRightWidth) || 0);
    dropdown.style.width = Math.ceil(textW + pad + border + 4) + "px";
  }
  if (dropdown) fitSortDropdown();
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
    if (!next.get("sort")) {
      next.set("sort", next.get("view") === "viewings" ? "date-down" : "recent");
    }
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
