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
	if ( $entry === "" && isset( $_GET["entry"] ) ) {
		$entry = sanitize_title( wp_unslash( $_GET["entry"] ) );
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

if ( ! function_exists( 'abh_library_is_collection_view' ) ) {
function abh_library_is_collection_view() {
	if ( function_exists( 'abh_collection_enabled' ) && ! abh_collection_enabled() ) {
		return false;
	}
	return isset( $_GET['view'] ) && sanitize_title( wp_unslash( $_GET['view'] ) ) === 'collection';
}
}

if ( ! function_exists( 'abh_library_is_missing_view' ) ) {
function abh_library_is_missing_view() {
	if ( function_exists( 'abh_collection_enabled' ) && ! abh_collection_enabled() ) {
		return false;
	}
	return isset( $_GET['view'] ) && sanitize_title( wp_unslash( $_GET['view'] ) ) === 'missing';
}
}

if ( ! function_exists( 'abh_library_is_catalog_view' ) ) {
function abh_library_is_catalog_view() {
	return abh_library_is_collection_view() || abh_library_is_missing_view();
}
}

/**
 * The shelf, the log and the collection share one shortcode across three
 * pages, so the document title came from whichever page the reader opened
 * rather than from the view in front of them: the collection tab said
 * "Library", and a bookmark saved there came back as the shelf.
 *
 * The view names the page. A plain library URL keeps its own page title, and
 * so does a single entry, which is a note rather than the shelf.
 */
add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( ! is_page( abh_library_pages() ) || abh_library_is_entry() ) {
			return $parts;
		}
		if ( abh_library_is_collection_view() ) {
			$parts['title'] = 'Collection';
		} elseif ( abh_library_is_missing_view() ) {
			$parts['title'] = 'Missing editions';
		} elseif ( abh_library_is_viewings_view() ) {
			$parts['title'] = 'Watch Log';
		} elseif ( function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab() ) {
			$parts['title'] = 'My Pinboard';
		} elseif ( function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab() ) {
			$parts['title'] = 'My Journal';
		} elseif ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
			$parts['title'] = 'Streaming';
		} elseif ( function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view() ) {
			$parts['title'] = 'Your services';
		} elseif ( function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter() ) {
			$parts['title'] = 'Buried treasure';
		} elseif ( function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() && isset( $_GET['svc'] ) ) {
			$who = function_exists( 'abh_library_someday_svc_name' ) ? abh_library_someday_svc_name( function_exists( 'abh_library_stream_svc_id' ) ? abh_library_stream_svc_id() : 0 ) : '';
			$parts['title'] = $who !== '' ? sprintf( 'Someday on %s', $who ) : 'Someday Stack';
		} else {
			$parts['title'] = 'Library';
		}
		return $parts;
	}
);

if ( ! function_exists( 'abh_library_login_url' ) ) {
/**
 * Where a signed-out visitor is sent when they ask for the personal library.
 * After they sign in they land on the front page.
 *
 * @param string $redirect Unused. Kept so callers stay compatible.
 * @return string
 */
function abh_library_login_url( $redirect = '' ) {
	unset( $redirect );
	return wp_login_url( home_url( '/' ) );
}
}

if ( ! function_exists( 'abh_library_guest_target' ) ) {
/**
 * The library URL a signed-out visitor is asking for, or '' when the request
 * has nothing to do with the personal library.
 *
 * @return string
 */
function abh_library_guest_target() {
	if ( is_user_logged_in() || is_admin() || wp_doing_ajax() || is_feed() ) {
		return '';
	}
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return '';
	}
	if ( ! is_page( abh_library_pages() ) ) {
		return '';
	}
	$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path    = (string) wp_parse_url( $request, PHP_URL_PATH );
	if ( $path === '' ) {
		return '';
	}
	$query = (string) wp_parse_url( $request, PHP_URL_QUERY );
	return home_url( $query === '' ? $path : $path . '?' . $query );
}
}

add_action(
	'template_redirect',
	function () {
		$target = abh_library_guest_target();
		if ( $target === '' ) {
			return;
		}
		wp_safe_redirect( abh_library_login_url( $target ), 302 );
		exit;
	},
	20
);

add_action(
	'template_redirect',
	function () {
		if ( ! is_user_logged_in() || is_admin() || ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
			return;
		}
		if ( function_exists( 'abh_library_is_entry' ) && abh_library_is_entry() ) {
			return;
		}
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$list = isset( $_GET['list'] ) ? sanitize_key( wp_unslash( $_GET['list'] ) ) : '';
		$keep = array();
		foreach ( array( 'mood', 'label', 'from', 'q', 'sort', 'pg' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && (string) wp_unslash( $_GET[ $key ] ) !== '' ) {
				$keep[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		$base = function_exists( 'abh_library_desk_url' ) ? abh_library_desk_url() : home_url( '/library/' );
		if ( $view === 'conjure' ) {
			$args = array_merge( array( 'unwatched' => '1', 'sort' => isset( $keep['sort'] ) ? $keep['sort'] : 'recent' ), $keep );
			unset( $args['view'] );
			wp_safe_redirect( add_query_arg( $args, $base ), 301 );
			exit;
		}
		if ( $list === 'saved' ) {
			wp_safe_redirect( add_query_arg( array( 'view' => 'shelf' ), $base ), 301 );
			exit;
		}
		if ( $list === 'favorites' ) {
			wp_safe_redirect( add_query_arg( array( 'watched' => '1', 'loved' => '1', 'sort' => 'watched-down' ), $base ), 301 );
			exit;
		}
		$has_tab   = isset( $_GET['tab'] ) && sanitize_key( wp_unslash( $_GET['tab'] ) ) !== '';
		$has_view  = $view !== '';
		$has_list  = $list !== '';
		$has_watch = ( isset( $_GET['watched'] ) && (string) wp_unslash( $_GET['watched'] ) !== '' )
			|| ( isset( $_GET['unwatched'] ) && (string) wp_unslash( $_GET['unwatched'] ) !== '' )
			|| ( isset( $_GET['loved'] ) && (string) wp_unslash( $_GET['loved'] ) !== '' )
			|| ( isset( $_GET['treasure'] ) && (string) wp_unslash( $_GET['treasure'] ) !== '' )
			|| ( isset( $_GET['streaming'] ) && (string) wp_unslash( $_GET['streaming'] ) !== '' );
		$has_q     = isset( $_GET['q'] ) && (string) wp_unslash( $_GET['q'] ) !== '';
		$has_services = isset( $_GET['services'] ) && (string) wp_unslash( $_GET['services'] ) !== '';
		if ( ! $has_tab && ! $has_view && ! $has_list && ! $has_watch && ! $has_q && ! $has_services ) {
			wp_safe_redirect( function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : add_query_arg( array( 'unwatched' => '1', 'sort' => 'recent' ), $base ), 302 );
			exit;
		}
	},
	21
);

if ( ! function_exists( 'abh_library_back_url' ) ) {
function abh_library_back_url() {
	$args = array();
	foreach ( array( 'sort', 'watched', 'unwatched', 'q', 'view' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== '' ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	if ( empty( $args['sort'] ) ) {
		$args['sort'] = abh_library_is_viewings_view() ? 'date-down' : ( abh_library_is_watched_filter() ? 'watched-down' : 'recent' );
	}
	return add_query_arg( $args, get_permalink() );
}
}

if ( ! function_exists( 'abh_library_page_url' ) ) {
function abh_library_page_url() {
	if ( function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() ) ) {
		$here = get_permalink();
		if ( $here ) {
			return $here;
		}
	}
	if ( function_exists( 'abh_nav_library_url' ) ) {
		return abh_nav_library_url();
	}
	$link = get_permalink( 7311 );
	return $link ? $link : home_url( '/library/' );
}
}

if ( ! function_exists( 'abh_library_listing_url' ) ) {
function abh_library_listing_url( $view = null ) {
	$on_library = function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() );
	$args       = array();
	if ( $on_library ) {
		foreach ( array( 'sort', 'watched', 'unwatched', 'loved', 'treasure', 'streaming', 'list', 'avail', 'svc' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== '' ) {
				$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
	}
	if ( $view === null ) {
		$view = $on_library && abh_library_is_viewings_view() ? 'viewings' : '';
	}
	if ( $view === 'viewings' ) {
		$args['view'] = 'viewings';
		unset( $args['watched'], $args['unwatched'] );
		if ( empty( $args['sort'] ) || ! in_array( $args['sort'], array( 'date-down', 'date-up', 'added-down', 'added-up', 'alpha-a-z', 'alpha-z-a', 'note-a-z', 'note-z-a' ), true ) ) {
			$args['sort'] = 'date-down';
		}
		if ( $on_library && isset( $_GET['month'] ) && $_GET['month'] !== '' ) {
			$month = function_exists( 'abh_library_normalize_calendar_month' ) ? abh_library_normalize_calendar_month( wp_unslash( $_GET['month'] ) ) : '';
			if ( $month !== '' ) {
				$args['month'] = $month;
			}
		}
		if ( $on_library && function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules() ) {
			$args['past'] = '1';
		}
	} else {
		unset( $args['view'], $args['month'], $args['past'] );
		if ( empty( $args['sort'] ) || in_array( $args['sort'], array( 'date-down', 'date-up', 'added-down', 'added-up', 'note-a-z', 'note-z-a' ), true ) ) {
			$args['sort'] = ( $on_library && abh_library_is_watched_filter() ) ? 'watched-down' : 'recent';
		}
	}
	if ( empty( $args['sort'] ) ) {
		$args['sort'] = 'recent';
	}
	$url = remove_query_arg( array( 'view', 'pg', 'q', 'entry', 'watched', 'unwatched', 'sort', 'month', 'calyear', 'past' ), abh_library_page_url() );
	return add_query_arg( $args, $url );
}
}

/**
 * The library listing URL with one sort applied, keeping the current search and
 * watch filters and dropping any page number, so the sort menu can be plain
 * links that work without JavaScript.
 */
if ( ! function_exists( 'abh_library_sort_url' ) ) {
function abh_library_sort_url( $sort ) {
	$args = array();
	foreach ( array( 'watched', 'unwatched', 'loved', 'treasure', 'streaming', 'q', 'view', 'tab', 'list', 'offer', 'stream', 'exclusive', 'svc', 'mine', 'avail', 'past' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== '' ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	$args['sort'] = (string) $sort;
	$url = remove_query_arg( array( 'view', 'pg', 'added_pg', 'q', 'entry', 'watched', 'unwatched', 'sort', 'month', 'calyear', 'list', 'offer' ), get_permalink() );
	return add_query_arg( $args, $url );
}
}

if ( ! function_exists( 'abh_library_offer_keys' ) ) {
function abh_library_offer_keys() {
	return array( 'flatrate', 'free', 'ads', 'rent', 'buy', 'disc' );
}
}

if ( ! function_exists( 'abh_library_offer_filter' ) ) {
function abh_library_offer_filter() {
	return implode( ',', abh_library_offer_keys() );
}
}

if ( ! function_exists( 'abh_library_offer_options' ) ) {
function abh_library_offer_options() {
	return array(
		'flatrate' => 'Subscription',
		'free'     => 'Free',
		'ads'      => 'With Ads',
		'rent'     => 'Rent',
		'buy'      => 'Buy',
		'disc'     => 'Physical media',
	);
}
}

if ( ! function_exists( 'abh_library_offer_filters_markup' ) ) {
function abh_library_offer_filters_markup() {
	$on   = function_exists( 'abh_library_offer_keys' ) ? abh_library_offer_keys() : array( 'flatrate', 'disc' );
	$html = '<form class="abh-offer-filters" method="get" action="' . esc_url( get_permalink() ) . '" aria-label="Filter offers">';
	foreach ( array( 'list', 'sort', 'q' ) as $keep ) {
		if ( isset( $_GET[ $keep ] ) && (string) wp_unslash( $_GET[ $keep ] ) !== '' ) {
			$html .= '<input type="hidden" name="' . esc_attr( $keep ) . '" value="' . esc_attr( sanitize_text_field( wp_unslash( $_GET[ $keep ] ) ) ) . '" />';
		}
	}
	$html .= '<span class="abh-offer-filters-label">Show</span>';
	foreach ( abh_library_offer_options() as $val => $label ) {
		$html .= '<label class="abh-offer-filter-opt"><input type="checkbox" name="offer[]" value="' . esc_attr( $val ) . '"' . ( in_array( $val, $on, true ) ? ' checked' : '' ) . ' /> ' . esc_html( $label ) . '</label>';
	}
	$html .= '<noscript><button type="submit">Apply</button></noscript>';
	$html .= '</form>';
	return $html;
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

if ( ! function_exists( 'abh_library_is_conjure' ) ) {
function abh_library_is_conjure() {
	return false;
}
}

if ( ! function_exists( 'abh_library_someday_url' ) ) {
function abh_library_someday_url() {
	return add_query_arg( array( 'unwatched' => '1', 'sort' => 'recent' ), abh_library_desk_url() );
}
}

if ( ! function_exists( 'abh_library_someday_avail_options' ) ) {
/**
 * Viewing-option filters on Someday Stack.
 *
 * @return array<string,string>
 */
function abh_library_someday_avail_options() {
	return array(
		'local' => __( 'Streams here', 'abh' ),
		'intl'  => __( 'Streams abroad', 'abh' ),
		'disc'  => __( 'Physical media', 'abh' ),
		'hunt'  => __( 'Buried treasure', 'abh' ),
	);
}
}

if ( ! function_exists( 'abh_library_someday_avail_parse' ) ) {
/**
 * Ordered unique viewing-option filters from a query value.
 * Several keys match as OR. A `-only` suffix on a stream pill means not the
 * other country; on Physical media it means no listing anywhere. Discs stay
 * on the stream pills.
 *
 * @param mixed $raw
 * @return array<int,array{key:string,only:bool}>
 */
function abh_library_someday_avail_parse( $raw ) {
	$options = function_exists( 'abh_library_someday_avail_options' ) ? array_keys( abh_library_someday_avail_options() ) : array( 'local', 'intl', 'disc', 'hunt' );
	if ( is_string( $raw ) ) {
		$token = strtolower( trim( $raw ) );
		if ( $token === 'any' || $token === 'all' ) {
			return array();
		}
	}
	$parts   = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
	$want    = array();
	foreach ( $parts as $bit ) {
		$only = false;
		$mine = false;
		if ( is_array( $bit ) ) {
			$key  = isset( $bit['key'] ) ? sanitize_key( (string) $bit['key'] ) : '';
			$only = ! empty( $bit['only'] );
			$mine = ! empty( $bit['mine'] );
		} else {
			$token = strtolower( trim( (string) $bit ) );
			if ( substr( $token, 0, 4 ) === 'any:' || substr( $token, 0, 4 ) === 'all:' ) {
				$token = substr( $token, 4 );
			}
			if ( $token !== '' && $token[0] === '-' ) {
				continue;
			}
			$keep = true;
			while ( $keep && $token !== '' ) {
				$keep = false;
				if ( substr( $token, -5 ) === '-only' ) {
					$only  = true;
					$token = substr( $token, 0, -5 );
					$keep  = true;
				} elseif ( substr( $token, -5 ) === '-mine' ) {
					$mine  = true;
					$token = substr( $token, 0, -5 );
					$keep  = true;
				}
			}
			$key = sanitize_key( $token );
		}
		if ( in_array( $key, $options, true ) ) {
			$want[ $key ] = array(
				'key'  => $key,
				'only' => $only && $key !== 'hunt' && $key !== 'local',
				'mine' => $mine && $key === 'local',
			);
		}
	}
	$items = array();
	foreach ( $options as $key ) {
		if ( isset( $want[ $key ] ) ) {
			$items[] = $want[ $key ];
		}
	}
	return $items;
}
}

if ( ! function_exists( 'abh_library_someday_avail_param' ) ) {
/**
 * @param array<int,array{key:string,only:bool,mine?:bool}> $items
 */
function abh_library_someday_avail_param( $items ) {
	$out = array();
	foreach ( (array) $items as $item ) {
		if ( is_string( $item ) ) {
			$out[] = $item;
			continue;
		}
		$key = isset( $item['key'] ) ? sanitize_key( (string) $item['key'] ) : '';
		if ( $key === '' ) {
			continue;
		}
		$bit = $key;
		if ( ! empty( $item['only'] ) ) {
			$bit .= '-only';
		}
		if ( $key === 'local' && ! empty( $item['mine'] ) ) {
			$bit .= '-mine';
		}
		$out[] = $bit;
	}
	return implode( ',', $out );
}
}

if ( ! function_exists( 'abh_library_someday_avail_keys' ) ) {
/**
 * @param array<int,array{key:string,only:bool}> $items
 * @return string[]
 */
function abh_library_someday_avail_keys( $items ) {
	$keys = array();
	foreach ( (array) $items as $item ) {
		if ( is_string( $item ) ) {
			$keys[] = $item;
			continue;
		}
		if ( ! empty( $item['key'] ) ) {
			$keys[] = (string) $item['key'];
		}
	}
	return $keys;
}
}

if ( ! function_exists( 'abh_library_someday_avail' ) ) {
/**
 * Active Someday viewing-option filters.
 *
 * @return array<int,array{key:string,only:bool}>
 */
function abh_library_someday_avail() {
	if ( ! function_exists( 'abh_library_is_unwatched_filter' ) || ! abh_library_is_unwatched_filter() ) {
		return array();
	}
	if ( ! isset( $_GET['avail'] ) ) {
		$has_svcs = function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
		return array(
			array(
				'key'  => 'local',
				'only' => false,
				'mine' => $has_svcs,
			),
		);
	}
	$raw = wp_unslash( $_GET['avail'] );
	return abh_library_someday_avail_parse( $raw );
}
}

if ( ! function_exists( 'abh_library_someday_avail_url' ) ) {
function abh_library_someday_avail_url( $avail, $toggle_only = false, $toggle_mine = false ) {
	$avail   = sanitize_key( (string) $avail );
	$options = function_exists( 'abh_library_someday_avail_options' ) ? abh_library_someday_avail_options() : array();
	$args    = array();
	foreach ( array( 'unwatched', 'sort', 'q', 'svc' ) as $key ) {
		if ( isset( $_GET[ $key ] ) && $_GET[ $key ] !== '' ) {
			$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
		}
	}
	if ( empty( $args['unwatched'] ) ) {
		$args['unwatched'] = '1';
	}
	if ( empty( $args['sort'] ) ) {
		$args['sort'] = 'recent';
	}
	$current = function_exists( 'abh_library_someday_avail' ) ? abh_library_someday_avail() : array();
	if ( ! is_array( $current ) ) {
		$current = function_exists( 'abh_library_someday_avail_parse' ) ? abh_library_someday_avail_parse( $current ) : array();
	}
	$by = array();
	foreach ( $current as $item ) {
		if ( is_string( $item ) ) {
			$by[ $item ] = array(
				'key'  => $item,
				'only' => false,
				'mine' => false,
			);
			continue;
		}
		if ( ! empty( $item['key'] ) ) {
			$by[ $item['key'] ] = array(
				'key'  => $item['key'],
				'only' => ! empty( $item['only'] ),
				'mine' => ! empty( $item['mine'] ) && $item['key'] === 'local',
			);
		}
	}
	if ( $avail !== '' && isset( $options[ $avail ] ) ) {
		if ( $toggle_mine && $avail === 'local' ) {
			if ( isset( $by['local'] ) ) {
				$by['local']['mine'] = empty( $by['local']['mine'] );
			} else {
				$by['local'] = array(
					'key'  => 'local',
					'only' => false,
					'mine' => true,
				);
			}
		} elseif ( $toggle_only && $avail !== 'local' && $avail !== 'hunt' ) {
			if ( isset( $by[ $avail ] ) ) {
				$by[ $avail ]['only'] = empty( $by[ $avail ]['only'] );
			} else {
				$by[ $avail ] = array(
					'key'  => $avail,
					'only' => true,
					'mine' => false,
				);
			}
		} elseif ( isset( $by[ $avail ] ) ) {
			unset( $by[ $avail ] );
		} else {
			$by[ $avail ] = array(
				'key'  => $avail,
				'only' => false,
				'mine' => false,
			);
		}
	}
	$next = function_exists( 'abh_library_someday_avail_parse' ) ? abh_library_someday_avail_parse( array_values( $by ) ) : array_values( $by );
	if ( $next ) {
		$args['avail'] = function_exists( 'abh_library_someday_avail_param' ) ? abh_library_someday_avail_param( $next ) : implode( ',', abh_library_someday_avail_keys( $next ) );
	} else {
		$args['avail'] = 'any';
	}
	$url = remove_query_arg( array( 'pg', 'avail', 'join' ), function_exists( 'abh_library_desk_url' ) ? abh_library_desk_url() : home_url( '/library/' ) );
	return add_query_arg( $args, $url );
}
}

if ( ! function_exists( 'abh_library_shows_loop_title' ) ) {
function abh_library_shows_loop_title() {
	if ( function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view() ) {
		return true;
	}
	if ( function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab() ) {
		return true;
	}
	if ( function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view() ) {
		return true;
	}
	if ( function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter() ) {
		return true;
	}
	if ( function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() ) {
		return true;
	}
	return false;
}
}

if ( ! function_exists( 'abh_library_loop_title_markup' ) ) {
function abh_library_loop_title_markup() {
	if ( ! function_exists( 'abh_library_shows_loop_title' ) || ! abh_library_shows_loop_title() ) {
		return '';
	}
	$calendar = function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view();
	$pinboard = ! $calendar && function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab();
	$services = ! $calendar && ! $pinboard && function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view();
	$saw      = ! $calendar && ! $pinboard && ! $services && function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter();
	if ( $calendar ) {
		$label_id = 'abh-library-calendar-label';
		$label    = __( 'Calendar', 'abh' );
	} elseif ( $pinboard ) {
		$label_id = 'abh-library-pinboard-label';
		$label    = __( 'Pinboard', 'abh' );
	} elseif ( $services ) {
		$label_id = 'abh-library-services-label';
		$label    = __( 'Streaming services', 'abh' );
	} elseif ( $saw ) {
		$label_id = 'abh-library-saw-label';
		$label    = __( 'Saw it', 'abh' );
	} else {
		$label_id = 'abh-library-someday-label';
		$label    = __( 'Someday Stack', 'abh' );
	}
	$html  = '<div class="abh-library-loop-head' . ( $calendar ? ' abh-library-loop-head-cal' : '' ) . '">';
	$html .= '<h2 id="' . esc_attr( $label_id ) . '" class="screen-reader-text">' . esc_html( $label ) . '</h2>';
	if ( function_exists( 'abh_loop_nav_markup' ) ) {
		$html .= abh_loop_nav_markup(
			array(
				'class' => 'abh-header-loop-nav abh-library-loop-nav',
			)
		);
	}
	if ( $calendar && function_exists( 'abh_library_log_cal_nav_markup' ) ) {
		$cal_month = function_exists( 'abh_library_requested_calendar_month' ) ? abh_library_requested_calendar_month() : '';
		$html     .= abh_library_log_cal_nav_markup( $cal_month );
	}
	if ( $pinboard && function_exists( 'abh_library_pinboard_edit_markup' ) ) {
		$html .= abh_library_pinboard_edit_markup();
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_movie_shows_loop_nav' ) ) {
function abh_movie_shows_loop_nav() {
	return is_singular( 'movie' );
}
}

if ( ! function_exists( 'abh_movie_loop_title_markup' ) ) {
function abh_movie_loop_title_markup() {
	if ( ! function_exists( 'abh_movie_shows_loop_nav' ) || ! abh_movie_shows_loop_nav() ) {
		return '';
	}
	if ( ! function_exists( 'abh_loop_nav_markup' ) ) {
		return '';
	}
	$nav = abh_loop_nav_markup(
		array(
			'class'   => 'abh-header-loop-nav abh-library-loop-nav',
			'current' => 'none',
			'guest'   => ! is_user_logged_in(),
		)
	);
	if ( $nav === '' ) {
		return '';
	}
	return '<div class="abh-library-loop-head abh-movie-loop-head">' . $nav . '</div>';
}
}

if ( ! function_exists( 'abh_library_someday_title_markup' ) ) {
function abh_library_someday_title_markup() {
	return function_exists( 'abh_library_loop_title_markup' ) ? abh_library_loop_title_markup() : '';
}
}

if ( ! function_exists( 'abh_library_someday_avail_markup' ) ) {
function abh_library_someday_avail_markup() {
	if ( ! function_exists( 'abh_library_is_unwatched_filter' ) || ! abh_library_is_unwatched_filter() ) {
		return '';
	}
	$options = abh_library_someday_avail_options();
	$current = abh_library_someday_avail();
	if ( ! is_array( $current ) ) {
		$current = function_exists( 'abh_library_someday_avail_parse' ) ? abh_library_someday_avail_parse( $current ) : array();
	}
	$by = array();
	foreach ( $current as $item ) {
		if ( is_string( $item ) ) {
			$by[ $item ] = array(
				'only' => false,
				'mine' => false,
			);
			continue;
		}
		if ( ! empty( $item['key'] ) ) {
			$by[ $item['key'] ] = array(
				'only' => ! empty( $item['only'] ),
				'mine' => ! empty( $item['mine'] ) && $item['key'] === 'local',
			);
		}
	}
	$picked = array();
	foreach ( $options as $key => $label ) {
		if ( ! array_key_exists( $key, $by ) ) {
			continue;
		}
		$shown = (string) $label;
		if ( ! empty( $by[ $key ]['only'] ) ) {
			$shown = sprintf(
				/* translators: %s: viewing option name, e.g. Streams here */
				__( '%s only', 'abh' ),
				$label
			);
		}
		if ( $key === 'local' && ! empty( $by[ $key ]['mine'] ) ) {
			$shown .= ' · ' . __( 'On my services', 'abh' );
		}
		$picked[] = $shown;
	}
	if ( ! $picked ) {
		$summary = __( 'Viewing', 'abh' );
	} elseif ( count( $picked ) === 1 ) {
		$summary = $picked[0];
	} else {
		$summary = sprintf(
			/* translators: 1: first viewing filter, 2: how many more are on */
			__( '%1$s +%2$d', 'abh' ),
			$picked[0],
			count( $picked ) - 1
		);
	}
	$has_svcs = function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
	$html    = '<div class="library-avail-switch" role="group" aria-label="' . esc_attr__( 'Viewing options', 'abh' ) . '" data-has-services="' . ( $has_svcs ? '1' : '0' ) . '">';
	$html   .= '<details class="library-avail-menu">';
	$html   .= '<summary>' . esc_html( $summary ) . '</summary>';
	$html   .= '<div class="library-avail-menu-list">';
	foreach ( $options as $key => $label ) {
		$on       = array_key_exists( $key, $by );
		$only     = $on && ! empty( $by[ $key ]['only'] );
		$mine     = $on && $key === 'local' && ! empty( $by[ $key ]['mine'] );
		$can_only = ( $key !== 'hunt' && $key !== 'local' );
		$cls      = 'library-avail-opt' . ( $on ? ' is-current' : '' ) . ( $only ? ' is-only' : '' ) . ( $mine ? ' is-mine' : '' );
		$html    .= '<span class="' . esc_attr( $cls ) . '" data-avail="' . esc_attr( $key ) . '" data-label="' . esc_attr( (string) $label ) . '">';
		$html    .= '<a class="library-avail-main' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( abh_library_someday_avail_url( $key ) ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '">';
		$html    .= '<span class="abh-avail-icon abh-avail-icon--' . esc_attr( $key ) . '" aria-hidden="true">';
		$html    .= function_exists( 'abh_avail_icon_svg' ) ? abh_avail_icon_svg( $key ) : '';
		if ( $key === 'hunt' ) {
			$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( __( 'No viewing options available', 'abh' ) ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'No viewing options available', 'abh' ) . '</span>';
		}
		$html    .= '</span>';
		$html    .= esc_html( $label );
		$html    .= '</a>';
		if ( $can_only || $key === 'local' ) {
			$html .= '<span class="library-avail-extras">';
		}
		if ( $can_only ) {
			$only_label = sprintf(
				/* translators: %s: viewing option name, e.g. Streams abroad */
				__( '%s only', 'abh' ),
				$label
			);
			$tips = array(
				'local' => __( 'Does not stream abroad', 'abh' ),
				'intl'  => __( 'Does not stream here', 'abh' ),
				'disc'  => __( 'Does not stream anywhere', 'abh' ),
			);
			$tip = isset( $tips[ $key ] ) ? $tips[ $key ] : '';
			$html .= '<a class="library-avail-only" href="' . esc_url( abh_library_someday_avail_url( $key, true ) ) . '" role="checkbox" aria-checked="' . ( $only ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $only_label ) . '">' . esc_html__( 'Only', 'abh' );
			if ( $tip !== '' ) {
				$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( $tip ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $tip ) . '</span>';
			}
			$html .= '</a>';
		}
		if ( $key === 'local' ) {
			$mine_label = __( 'On my services', 'abh' );
			$mine_tip   = __( 'Listed on the services you picked', 'abh' );
			$html      .= '<a class="library-avail-mine" href="' . esc_url( abh_library_someday_avail_url( 'local', false, true ) ) . '" role="checkbox" aria-checked="' . ( $mine ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $mine_label ) . '">' . esc_html( $mine_label );
			$html      .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( $mine_tip ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $mine_tip ) . '</span>';
			$html      .= '</a>';
		}
		if ( $can_only || $key === 'local' ) {
			$html .= '</span>';
		}
		$html .= '</span>';
	}
	$html .= '</div></details></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_conjure_url' ) ) {
function abh_library_conjure_url() {
	$url = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : add_query_arg( array( 'unwatched' => '1' ), abh_library_desk_url() );
	return $url . '#abh-conjure';
}
}

if ( ! function_exists( 'abh_library_is_loved_filter' ) ) {
function abh_library_is_loved_filter() {
	return isset( $_GET['loved'] ) && (string) wp_unslash( $_GET['loved'] ) === '1';
}
}

if ( ! function_exists( 'abh_library_is_treasure_filter' ) ) {
function abh_library_is_treasure_filter() {
	return isset( $_GET['treasure'] ) && (string) wp_unslash( $_GET['treasure'] ) === '1';
}
}

if ( ! function_exists( 'abh_library_is_streaming_filter' ) ) {
function abh_library_is_streaming_filter() {
	return isset( $_GET['streaming'] ) && (string) wp_unslash( $_GET['streaming'] ) === '1';
}
}

if ( ! function_exists( 'abh_library_streaming_url' ) ) {
function abh_library_streaming_url() {
	return function_exists( 'abh_library_full_list_url' )
		? abh_library_full_list_url( 'streaming' )
		: add_query_arg( array( 'streaming' => '1', 'sort' => 'recent' ), abh_library_desk_url() );
}
}

if ( ! function_exists( 'abh_library_is_services_view' ) ) {
function abh_library_is_services_view() {
	return isset( $_GET['services'] ) && (string) wp_unslash( $_GET['services'] ) === '1';
}
}

if ( ! function_exists( 'abh_library_services_url' ) ) {
function abh_library_services_url() {
	$base = function_exists( 'abh_library_desk_url' ) ? abh_library_desk_url() : home_url( '/library/' );
	return add_query_arg( 'services', '1', $base );
}
}

if ( ! function_exists( 'abh_library_is_stream_exclusive' ) ) {
function abh_library_is_stream_exclusive() {
	return isset( $_GET['exclusive'] ) && (string) wp_unslash( $_GET['exclusive'] ) === '1';
}
}

if ( ! function_exists( 'abh_library_is_stream_mine_off' ) ) {
function abh_library_is_stream_mine_off() {
	return isset( $_GET['mine'] ) && (string) wp_unslash( $_GET['mine'] ) === '0';
}
}

if ( ! function_exists( 'abh_library_stream_using_mine' ) ) {
/**
 * Streaming is scoped to the member's registered services: they have some,
 * they have not turned that off, and they have not picked a custom svc list.
 */
function abh_library_stream_using_mine() {
	if ( isset( $_GET['svc'] ) || ( function_exists( 'abh_library_is_stream_mine_off' ) && abh_library_is_stream_mine_off() ) ) {
		return false;
	}
	return function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
}
}

if ( ! function_exists( 'abh_library_stream_svc_ids' ) ) {
function abh_library_stream_svc_ids() {
	$cap = defined( 'ABH_MEMBER_STREAM_SVCS_CAP' ) ? (int) ABH_MEMBER_STREAM_SVCS_CAP : 48;
	if ( $cap < 1 ) {
		$cap = 48;
	}
	if ( isset( $_GET['svc'] ) ) {
		$raw   = wp_unslash( $_GET['svc'] );
		$parts = is_array( $raw ) ? $raw : preg_split( '/[,\s]+/', (string) $raw );
		$ids   = array();
		foreach ( (array) $parts as $part ) {
			$id = (int) $part;
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		$ids = array_values( $ids );
		if ( count( $ids ) > $cap ) {
			$ids = array_slice( $ids, 0, $cap );
		}
		return $ids;
	}
	if ( function_exists( 'abh_library_is_stream_mine_off' ) && abh_library_is_stream_mine_off() ) {
		return array();
	}
	if ( function_exists( 'abh_member_stream_svc_ids' ) ) {
		return abh_member_stream_svc_ids();
	}
	return array();
}
}

if ( ! function_exists( 'abh_library_stream_svc_query' ) ) {
function abh_library_stream_svc_query( $ids = null ) {
	if ( $ids === null ) {
		$ids = function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	}
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$out[ $id ] = $id;
		}
	}
	return $out ? implode( ',', array_values( $out ) ) : '';
}
}

if ( ! function_exists( 'abh_library_stream_svc_id' ) ) {
function abh_library_stream_svc_id() {
	$ids = function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	return $ids ? (int) $ids[0] : 0;
}
}

if ( ! function_exists( 'abh_library_someday_svc_url' ) ) {
function abh_library_someday_svc_url( $svc = 0 ) {
	$svc = (int) $svc;
	$url = function_exists( 'abh_library_full_list_url' )
		? abh_library_full_list_url( 'unwatched' )
		: add_query_arg( array( 'unwatched' => '1', 'sort' => 'recent' ), abh_library_desk_url() );
	if ( $svc < 1 ) {
		return $url;
	}
	return add_query_arg(
		array(
			'svc'  => (string) $svc,
			'sort' => 'alpha-a-z',
		),
		$url
	);
}
}

if ( ! function_exists( 'abh_library_someday_svc_name' ) ) {
function abh_library_someday_svc_name( $svc = 0 ) {
	$svc = (int) $svc;
	if ( $svc < 1 ) {
		return '';
	}
	$rows = function_exists( 'abh_providers_by_ids' ) ? abh_providers_by_ids( array( $svc ) ) : array();
	$name = isset( $rows[ $svc ]['provider_name'] ) ? trim( (string) $rows[ $svc ]['provider_name'] ) : '';
	if ( $name === '' ) {
		return '';
	}
	$short = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
	return $short !== '' ? $short : $name;
}
}

if ( ! function_exists( 'abh_library_someday_svc_markup' ) ) {
function abh_library_someday_svc_markup() {
	if ( ! function_exists( 'abh_library_is_unwatched_filter' ) || ! abh_library_is_unwatched_filter() ) {
		return '';
	}
	if ( ! isset( $_GET['svc'] ) ) {
		return '';
	}
	$ids = function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	if ( ! $ids ) {
		return '';
	}
	$names = array();
	foreach ( $ids as $id ) {
		$name = function_exists( 'abh_library_someday_svc_name' ) ? abh_library_someday_svc_name( $id ) : '';
		if ( $name !== '' ) {
			$names[] = $name;
		}
	}
	$who = $names ? ( function_exists( 'abh_member_stream_list_phrase' ) ? abh_member_stream_list_phrase( $names ) : implode( ', ', $names ) ) : '';
	if ( $who === '' ) {
		return '';
	}
	$label = sprintf(
		/* translators: %s: streaming service name(s) */
		__( 'Someday on %s', 'abh' ),
		$who
	);
	$html  = '<p class="abh-someday-svc">';
	$html .= '<span class="abh-someday-svc-label">' . esc_html( $label ) . '</span>';
	$html .= ' <a class="abh-someday-svc-clear" href="' . esc_url( function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : abh_library_full_list_url( 'unwatched' ) ) . '">' . esc_html__( 'All Someday', 'abh' ) . '</a>';
	$html .= '</p>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_treasure_url' ) ) {
function abh_library_treasure_url() {
	return function_exists( 'abh_library_full_list_url' )
		? abh_library_full_list_url( 'treasure' )
		: add_query_arg( array( 'treasure' => '1', 'sort' => 'recent' ), abh_library_desk_url() );
}
}

if ( ! function_exists( 'abh_library_is_summary_view' ) ) {
function abh_library_is_summary_view() {
	return isset( $_GET['view'] ) && sanitize_key( wp_unslash( $_GET['view'] ) ) === 'summary';
}
}

if ( ! function_exists( 'abh_library_is_shelf' ) ) {
function abh_library_is_shelf() {
	return isset( $_GET['view'] ) && sanitize_key( wp_unslash( $_GET['view'] ) ) === 'shelf';
}
}
if ( ! function_exists( 'abh_library_shelf_url' ) ) {
function abh_library_shelf_url() {
	return add_query_arg( 'view', 'shelf', abh_library_desk_url() );
}
}

if ( ! function_exists( 'abh_library_desk_url' ) ) {
function abh_library_desk_url() {
	return function_exists( 'abh_library_page_url' ) ? abh_library_page_url() : home_url( '/library/' );
}
}

if ( ! function_exists( 'abh_library_pinboard_url' ) ) {
function abh_library_pinboard_url() {
	return add_query_arg( 'tab', 'pinboard', abh_library_desk_url() );
}
}

if ( ! function_exists( 'abh_library_pinboard_edit_url' ) ) {
function abh_library_pinboard_edit_url() {
	return add_query_arg( 'edit', '1', abh_library_pinboard_url() );
}
}

if ( ! function_exists( 'abh_library_is_pinboard_edit' ) ) {
function abh_library_is_pinboard_edit() {
	return abh_library_is_pinboard_tab()
		&& isset( $_GET['edit'] )
		&& (string) wp_unslash( $_GET['edit'] ) === '1';
}
}

if ( ! function_exists( 'abh_library_full_list_url' ) ) {
function abh_library_full_list_url( $which = 'saved' ) {
	$base = remove_query_arg( array( 'loved', 'unwatched', 'watched', 'treasure', 'streaming', 'services', 'view', 'tab', 'list' ), abh_library_desk_url() );
	if ( $which === 'watched' ) {
		return add_query_arg( array( 'watched' => '1', 'sort' => 'watched-down' ), $base );
	}
	if ( $which === 'unwatched' ) {
		return add_query_arg( array( 'unwatched' => '1', 'sort' => 'recent' ), $base );
	}
	if ( $which === 'loved' ) {
		return add_query_arg( array( 'watched' => '1', 'loved' => '1', 'sort' => 'watched-down' ), $base );
	}
	if ( $which === 'treasure' ) {
		return add_query_arg( array( 'treasure' => '1', 'sort' => 'recent' ), $base );
	}
	if ( $which === 'streaming' ) {
		return add_query_arg( array( 'streaming' => '1', 'sort' => 'recent' ), $base );
	}
	return function_exists( 'abh_library_shelf_url' ) ? abh_library_shelf_url() : add_query_arg( array( 'view' => 'shelf' ), $base );
}
}

if ( ! function_exists( 'abh_someday_stack_icon_html' ) ) {
function abh_someday_stack_icon_html() {
	$html  = '<span class="abh-someday-stack-icon" aria-hidden="true">';
	$html .= '<span class="abh-dvd abh-dvd-1"></span>';
	$html .= '<span class="abh-dvd abh-dvd-2"></span>';
	$html .= '<span class="abh-dvd abh-dvd-3"></span>';
	$html .= '<span class="abh-dvd abh-dvd-top"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4-6 4V4z" fill="currentColor"/></svg></span>';
	$html .= '</span>';
	return $html;
}
}

if ( ! function_exists( 'abh_saw_tv_icon_html' ) ) {
function abh_saw_tv_icon_html() {
	$open  = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'eye' ) : '';
	$shut  = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'eye-shut' ) : '';
	$html  = '<span class="abh-saw-tv-icon" aria-hidden="true">';
	$html .= '<span class="abh-saw-tv-eye abh-saw-tv-eye-open">' . $open . '</span>';
	$html .= '<span class="abh-saw-tv-eye abh-saw-tv-eye-shut">' . $shut . '</span>';
	$html .= '</span>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_current_shelf' ) ) {
function abh_library_current_shelf() {
	if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
		return '';
	}
	if ( function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view() ) {
		return 'calendar';
	}
	if ( function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab() ) {
		return 'pinboard';
	}
	if ( function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view() ) {
		return 'services';
	}
	if ( function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab() ) {
		return 'saw';
	}
	if ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
		return 'streaming';
	}
	if ( function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter() ) {
		return 'treasure';
	}
	if ( ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() )
		|| ( function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter() ) ) {
		return 'saw';
	}
	if ( function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() ) {
		return 'someday';
	}
	return '';
}
}

if ( ! function_exists( 'abh_loop_nav_markup' ) ) {
/**
 * Compact shelf links for the sticky top bar.
 */
function abh_loop_nav_markup( $args = array() ) {
	$allow_guest = ! empty( $args['guest'] );
	if ( ! is_user_logged_in() && ! $allow_guest ) {
		return '';
	}
	$class      = isset( $args['class'] ) ? (string) $args['class'] : 'abh-loop-nav';
	$someday    = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1' );
	$saw        = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
	$pin        = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	$calendar   = function_exists( 'abh_library_calendar_month_url' )
		? abh_library_calendar_month_url( wp_date( 'Y-m' ) )
		: ( function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'viewings' ) : home_url( '/library/?view=viewings' ) );
	$shelf      = function_exists( 'abh_library_current_shelf' ) ? abh_library_current_shelf() : '';
	$is_journal = function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab();
	$current    = isset( $args['current'] ) ? sanitize_key( (string) $args['current'] ) : '';
	if ( $current === '' && function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() ) {
		$current = 'featured';
	}
	$on_front   = ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() ) || is_front_page();
	$picks_mode = isset( $args['picks'] ) ? (string) $args['picks'] : 'auto';
	if ( $picks_mode === 'auto' ) {
		$picks_mode = $on_front ? 'hide' : 'link';
	}
	$show_mystuff = ! array_key_exists( 'mystuff', $args ) || ! empty( $args['mystuff'] );
	$guest = ! is_user_logged_in();
	$join  = $guest
		? ( function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url() )
		: '';
	$gate  = $guest
		? ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"'
		: '';
	$is = static function ( $key ) use ( $current, $shelf, $is_journal ) {
		if ( $current === 'none' ) {
			return false;
		}
		if ( $key === 'articles' ) {
			if ( $current !== '' ) {
				return $current === 'articles';
			}
			return function_exists( 'abh_article_post_type' )
				&& ( is_singular( abh_article_post_type() ) || is_post_type_archive( abh_article_post_type() ) );
		}
		if ( $current !== '' ) {
			return $current === $key;
		}
		if ( $key === 'saw' ) {
			return $shelf === 'saw' && ! $is_journal;
		}
		return $shelf === $key;
	};
	$item = static function ( $cls, $href, $label, $on, $extra = '', $gated = false, $short = '', $tally = null, $tally_mod = '' ) use ( $guest, $join, $gate ) {
		if ( $gated && $guest ) {
			$cls  .= ' abh-login-gate';
			$href  = $join;
			$extra .= $gate;
		}
		$label = (string) $label;
		$short = (string) $short;
		if ( $short === '' ) {
			$short = $label;
		}
		$text  = '<span class="abh-loop-nav-long">' . esc_html( $label ) . '</span>';
		$text .= '<span class="abh-loop-nav-short">' . esc_html( $short ) . '</span>';
		$aria  = $label;
		if ( $tally !== null && ( ! $guest || ! $gated ) ) {
			$n     = (int) $tally;
			$text .= '<span class="abh-loop-nav-tally tab-count' . ( $tally_mod !== '' ? ' ' . esc_attr( $tally_mod ) : '' ) . '"> (' . esc_html( (string) $n ) . ')</span>';
			$aria .= ' (' . $n . ')';
		}
		return '<a class="' . esc_attr( $cls ) . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $aria ) . '"' . ( $on ? ' aria-current="page"' : '' ) . $extra . '>' . $text . '</a>';
	};
	$counts    = ( ! $guest && function_exists( 'abh_library_list_counts' ) ) ? abh_library_list_counts() : array();
	$someday_n = isset( $counts['unwatched'] ) ? (int) $counts['unwatched'] : 0;
	$saw_n     = isset( $counts['watched'] ) ? (int) $counts['watched'] : 0;
	$html = '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr__( 'Picks and shelves', 'abh' ) . '">';
	$search_mark = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'search' ) : '';
	$html       .= '<a class="abh-loop-nav-search" href="#abh-header-search" aria-label="' . esc_attr__( 'Search', 'abh' ) . '">';
	$html       .= $search_mark; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	$html       .= '<span class="screen-reader-text">' . esc_html__( 'Search', 'abh' ) . '</span></a>';
	$html .= '<span class="abh-loop-nav-scroll nav-combined">';
	$html .= '<span class="nav-editorial">';
	if ( $picks_mode === 'link' ) {
		if ( $guest ) {
			$html .= $item( 'abh-loop-nav-picks', home_url( '/' ), __( 'Picks', 'abh' ), $is( 'picks' ) );
		} else {
			$html .= $item( 'abh-loop-nav-picks', '#abh-picks-modal', __( 'Picks', 'abh' ), $is( 'picks' ), ' data-abh-open-picks="1" aria-haspopup="dialog"' );
		}
	} elseif ( $picks_mode === 'inactive' ) {
		$on    = $is( 'picks' );
		$picks = esc_html__( 'Picks', 'abh' );
		$html .= '<span class="abh-loop-nav-picks' . ( $on ? ' is-current' : '' ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '><span class="abh-loop-nav-long">' . $picks . '</span><span class="abh-loop-nav-short">' . $picks . '</span></span>';
	}
	$feat   = function_exists( 'abh_front_featured_list_url' ) ? abh_front_featured_list_url() : home_url( '/featured/' );
	$feat_n = function_exists( 'abh_featured_listing_count' ) ? abh_featured_listing_count() : 0;
	$html  .= $item( 'abh-loop-nav-featured', $feat, __( 'Featured', 'abh' ), $is( 'featured' ), '', false, '', $feat_n );
	$arts   = function_exists( 'abh_articles_url' ) ? abh_articles_url() : home_url( '/articles/' );
	$html  .= $item( 'abh-loop-nav-articles', $arts, __( 'Articles', 'abh' ), $is( 'articles' ) );
	$html .= '</span>';
	$html .= '</span>';
	$on_collection = function_exists( 'abh_library_is_collection_view' ) && abh_library_is_collection_view();
	$on_missing    = function_exists( 'abh_library_is_missing_view' ) && abh_library_is_missing_view();
	$on_profile    = false;
	$profile       = '';
	$due_count     = 0;
	$due_label     = '';
	$due_url       = '';
	$account       = '';
	$admin_html    = '';
	$signout       = '';
	$who           = '';
	if ( $guest ) {
		$who = '<a class="nav-mystuff-who" href="' . esc_url( $join ) . '"' . $gate . '>' . esc_html__( 'Join free', 'abh' ) . '</a>';
	} else {
		$user = wp_get_current_user();
		if ( $user instanceof WP_User && $user->ID > 0 ) {
			$name = trim( (string) $user->display_name );
			if ( $name === '' || ( function_exists( 'abh_profile_nicename_looks_like_email' ) && abh_profile_nicename_looks_like_email( $name ) ) ) {
				$name = trim( (string) $user->user_nicename );
			}
			if ( $name === '' ) {
				$name = (string) $user->user_login;
			}
			$profile = function_exists( 'abh_profile_url' ) ? abh_profile_url( $user ) : '';
			if ( function_exists( 'abh_profile_is_request' ) && abh_profile_is_request() && function_exists( 'abh_profile_queried_user' ) && function_exists( 'abh_profile_is_owner' ) ) {
				$on_profile = abh_profile_is_owner( abh_profile_queried_user() );
			}
			if ( $profile !== '' ) {
				$who  = '<a class="nav-mystuff-who" href="' . esc_url( $profile ) . '">';
				$who .= get_avatar( $user->ID, 32, '', $name, array( 'class' => 'nav-mystuff-avatar' ) );
				$who .= '<span class="nav-mystuff-who-copy"><span class="nav-mystuff-who-name">' . esc_html( $name ) . '</span></span></a>';
			}
			if ( function_exists( 'abh_library_due_watch_count' ) ) {
				$due_count = (int) abh_library_due_watch_count( (int) $user->ID );
			}
			if ( $due_count > 0 && function_exists( 'abh_library_calendar_month_url' ) ) {
				$today     = wp_date( 'Y-m-d' );
				$due_label = $due_count === 1
					? __( 'Scheduled today', 'abh' )
					: sprintf(
						/* translators: %s: number of watches scheduled for today */
						__( 'Scheduled today · %s', 'abh' ),
						number_format_i18n( $due_count )
					);
				$due_url = abh_library_calendar_month_url( substr( $today, 0, 7 ) ) . '#day-' . rawurlencode( $today );
			}
			$account = '<span class="nav-mystuff-account">';
			if ( function_exists( 'abh_collection_enabled' ) && abh_collection_enabled() ) {
				if ( function_exists( 'abh_collection_url' ) ) {
					$account .= $item( 'abh-loop-nav-collection', abh_collection_url(), __( 'Collection', 'abh' ), $on_collection );
				}
				if ( function_exists( 'abh_missing_editions_url' ) ) {
					$account .= $item( 'abh-loop-nav-missing', abh_missing_editions_url(), __( 'Missing editions', 'abh' ), $on_missing );
				}
			}
			if ( $due_count > 0 && $due_url !== '' ) {
				$account .= '<a class="nav-mystuff-due" href="' . esc_url( $due_url ) . '">' . esc_html( $due_label ) . '</a>';
			}
			$journal_url = function_exists( 'abh_library_journal_url' ) ? abh_library_journal_url() : '';
			if ( $journal_url !== '' ) {
				$account .= $item( 'abh-loop-nav-journal', $journal_url, __( 'Journal', 'abh' ), $is_journal );
			}
			if ( $profile !== '' ) {
				$account .= $item( 'abh-loop-nav-profile', $profile, __( 'Profile', 'abh' ), $on_profile );
			}
			$account .= '</span>';
			if ( function_exists( 'abh_user_can_use_wp_admin' ) && abh_user_can_use_wp_admin() && function_exists( 'abh_nav_admin_links' ) ) {
				$admin_links = abh_nav_admin_links();
				if ( $admin_links ) {
					$admin_html = '<span class="nav-mystuff-admin">';
					foreach ( $admin_links as $link ) {
						$admin_html .= '<a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a>';
					}
					$admin_html .= '</span>';
				}
			}
			$signout = '<a class="nav-mystuff-signout" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Sign out', 'abh' ) . '</a>';
		}
	}
	if ( $show_mystuff && function_exists( 'abh_header_my_stuff_markup' ) ) {
		$html .= abh_header_my_stuff_markup();
	}
	$html .= '</nav>';
	return $html;
}
}

if ( ! function_exists( 'abh_loop_nav_cluster_css' ) ) {
function abh_loop_nav_cluster_css() {
	return '.abh-loop-nav-path{display:none;}'
		. '.abh-loop-nav-notes{display:inline-flex;flex-wrap:wrap;align-items:center;gap:.45rem 1.05rem;padding-left:0;border-left:0;}'
		. '.abh-loop-nav-count{font-weight:600;opacity:.72;}'
		. '.abh-loop-nav-short{display:none;}'
		. '.abh-loop-nav-long,.abh-loop-nav-short{font:inherit!important;font-size:inherit!important;font-weight:inherit!important;color:inherit!important;letter-spacing:inherit;line-height:inherit;}'
		. '.abh-loop-nav-tally{display:inline;font-size:inherit;font-weight:inherit;line-height:inherit;margin-left:0;color:inherit;}'
		. '@media (max-width:720px){.abh-loop-nav-long{display:none;}.abh-loop-nav-short{display:inline;}}'
		. '.abh-loop-nav-scroll{display:flex;flex-direction:column;width:100%;}'
		. 'a.abh-loop-nav-search,a.abh-loop-nav-search:link,a.abh-loop-nav-search:visited{display:none!important;}';
}
}

if ( ! function_exists( 'abh_library_loop_head_css' ) ) {
function abh_library_loop_head_css() {
	$head  = '.abh-library-loop-head';
	$nav   = $head . ' .abh-library-loop-nav';
	$item  = $nav . ' a:not(.abh-loop-nav-search),' . $nav . ' .abh-loop-nav-picks';
	$cur   = $nav . ' a.is-current,' . $nav . ' a[aria-current="page"],' . $nav . ' .abh-loop-nav-picks.is-current,' . $nav . ' .abh-loop-nav-picks[aria-current="true"]';
	$later = '.abh-front-page .abh-front-featured > ' . $head
		. ',.abh-front-page .abh-home-recent-stack > ' . $head
		. ',.abh-front-page .abh-home-recent-saw > ' . $head
		. ',.abh-front-page .abh-home-services > ' . $head
		. ',.abh-front-page .abh-home-pinboard > ' . $head;
	return '.abh-loop-nav-short{display:none;}'
		. '.abh-loop-nav-long,.abh-loop-nav-short{font:inherit!important;font-size:inherit!important;font-weight:inherit!important;color:inherit!important;letter-spacing:inherit;line-height:inherit;}'
		. '@media (max-width:720px){.abh-loop-nav-long{display:none;}.abh-loop-nav-short{display:inline;}}'
		. $head . '{display:flex;align-items:center;float:none;clear:both;box-sizing:border-box;width:100%;max-width:100%;min-height:0;margin:0;padding:0 16px 14px;background:transparent;border:0;border-radius:0;box-shadow:none;}'
		. $later . '{margin-top:14px;padding-top:8px;padding-bottom:8px;border-top:1px solid rgba(255,255,255,.06);}'
		. '@media (max-width:640px){' . $later . '{margin-top:2px;padding-top:2px;padding-bottom:4px;}}'
		. $head . ' > .abh-front-section-title{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);white-space:nowrap;border:0;}'
		. '@media (max-width:640px){'
		. '.abh-front-page .abh-front-featured > ' . $head . ' > .abh-front-section-title,'
		. '.abh-front-page .abh-home-recent-stack > ' . $head . ' > .abh-front-section-title,'
		. '.abh-front-page .abh-home-recent-saw > ' . $head . ' > .abh-front-section-title,'
		. '.abh-front-page .abh-home-services > ' . $head . ' > .abh-front-section-title,'
		. '.abh-front-page .abh-home-pinboard > ' . $head . ' > .abh-front-section-title{'
		. 'position:static!important;width:auto!important;height:auto!important;margin:0!important;padding:0!important;overflow:visible!important;clip:unset!important;clip-path:none!important;white-space:nowrap;color:#9aa8b3;font-family:"DM Sans",system-ui,sans-serif;font-size:15px;font-weight:600;line-height:1.2;}'
		. $later . ' > .abh-front-section-title .abh-front-section-link{display:inline;color:inherit!important;text-decoration:none;}'
		. $later . ' > .abh-front-section-title .abh-front-section-link:hover,' . $later . ' > .abh-front-section-title .abh-front-section-link:focus-visible{color:#F4C15A!important;}'
		. $later . ' .abh-library-loop-nav{display:none!important;}'
		. '}'
		. '.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . '{margin-top:0;margin-bottom:0;padding:2px 16px 0;border-top:none;position:relative;z-index:5;pointer-events:none;}'
		. '.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . ' a,' . '.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . ' details,' . '.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . ' summary,' . '.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . ' button{pointer-events:auto;}'
		. '@media (max-width:640px){.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . '{padding-bottom:0;}}'
		. $head . ' .abh-pinboard-head-actions{margin-left:auto;flex:0 0 auto;align-self:center;}'
		. $head . ' .abh-mystuff-edit{margin-left:auto;flex:0 0 auto;align-self:center;padding:0 6px;color:#7a8f9e!important;font-size:13px;font-weight:400;line-height:1;text-decoration:none;white-space:nowrap;}'
		. $head . ' .abh-pinboard-head-actions .abh-mystuff-edit{margin-left:0;}'
		. $head . ' .abh-mystuff-edit:hover,' . $head . ' .abh-mystuff-edit:focus{color:#F4C15A!important;}'
		. $nav . '{display:inline-flex!important;flex:1 1 auto;flex-wrap:nowrap;justify-content:flex-start;align-items:baseline!important;gap:28px;margin:0;padding:0;border:0;border-radius:0;background:transparent;max-width:none;overflow:visible;}'
		. $item . ',' . $nav . ' a:not(.abh-loop-nav-search):link,' . $nav . ' a:not(.abh-loop-nav-search):visited{display:inline-flex!important;align-items:baseline;justify-content:flex-start;height:auto;padding:0 0 4px;border-radius:0;border:0;border-bottom:2px solid transparent;background:transparent!important;color:#7a8f9e!important;font-size:13px;font-weight:400;letter-spacing:0;line-height:1.2;text-transform:none;text-decoration:none;white-space:nowrap;box-shadow:none;cursor:pointer;transition:color .15s,border-color .15s;}'
		. $nav . ' a.abh-loop-nav-search,' . $nav . ' a.abh-loop-nav-search:link,' . $nav . ' a.abh-loop-nav-search:visited{display:none!important;}'
		. $nav . ' a:not(.abh-loop-nav-search):hover,' . $nav . ' a:not(.abh-loop-nav-search):focus,' . $nav . ' a:not(.abh-loop-nav-search):focus-visible{color:#F4C15A!important;background:transparent!important;outline:none;}'
		. $cur . ',' . $nav . ' a.is-current:link,' . $nav . ' a.is-current:visited,' . $nav . ' a.is-current:hover,' . $nav . ' a.is-current:focus,' . $nav . ' a.is-current:focus-visible,' . $nav . ' a[aria-current="page"]:link,' . $nav . ' a[aria-current="page"]:visited,' . $nav . ' a[aria-current="page"]:hover,' . $nav . ' a[aria-current="page"]:focus,' . $nav . ' a[aria-current="page"]:focus-visible,html[data-abh-theme="dark"] .entry-content ' . $nav . ' a.is-current,html[data-abh-theme="dark"] .entry-content ' . $nav . ' a.is-current:link,html[data-abh-theme="dark"] .entry-content ' . $nav . ' a.is-current:visited,html[data-abh-theme="dark"] .entry-content ' . $nav . ' a[aria-current="page"],' . $nav . ' a.is-current .abh-loop-nav-long,' . $nav . ' a.is-current .abh-loop-nav-short,' . $nav . ' a.is-current .abh-loop-nav-tally,' . $nav . ' a[aria-current="page"] .abh-loop-nav-long,' . $nav . ' a[aria-current="page"] .abh-loop-nav-short,' . $nav . ' a[aria-current="page"] .abh-loop-nav-tally,html[data-abh-theme="dark"] .entry-content ' . $nav . ' a.is-current span,html[data-abh-theme="dark"] .entry-content ' . $nav . ' a[aria-current="page"] span{color:#F4C15A!important;background:transparent!important;font-size:15px;font-weight:600;border-bottom-color:#F4C15A;box-shadow:none;}'
		. '.abh-loop-nav-tally{display:inline;font-size:inherit;font-weight:inherit;line-height:inherit;margin-left:0;color:inherit;}'
		. '@media (max-width:720px){'
		. $head . '{width:100%;max-width:100%;margin-left:0;margin-right:0;padding-left:12px;padding-right:12px;box-sizing:border-box;}'
		. '.abh-front-page .abh-shelf.is-home.is-picks > ' . $head . '{padding-right:0;}'
		. $nav . '{flex:1 1 auto;min-width:0;flex-wrap:nowrap;justify-content:flex-start;align-items:center!important;gap:12px;max-width:none;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;-webkit-overflow-scrolling:touch;}'
		. $nav . '::-webkit-scrollbar{display:none;}'
		. '}'
		. '.abh-loop-nav-scroll{display:flex;flex-direction:column;flex:1 1 auto;min-width:0;width:100%;gap:0;}'
		. $nav . '{flex-direction:column;align-items:stretch!important;gap:0;}'
		. $nav . ' .nav-editorial,' . $nav . ' .nav-personal{display:flex;align-items:center;flex-wrap:wrap;gap:20px 24px;width:100%;box-sizing:border-box;}'
		. $nav . ' .nav-editorial{padding:8px 0;background:transparent;border-bottom:1px solid #1a2332;}'
		. $nav . ' .nav-personal{padding:8px 0;border-bottom:1px solid #1a2332;}'
		. $nav . ' .nav-divider{display:none;width:1px;height:16px;background:#2a3a4a;flex-shrink:0;}'
		. $nav . ' .nav-editorial a,' . $nav . ' .nav-editorial a:link,' . $nav . ' .nav-editorial a:visited,' . $nav . ' .nav-editorial .abh-loop-nav-picks{color:#7a8f9e!important;font-size:12px;font-weight:400;border-bottom-width:1.5px;}'
		. $nav . ' .nav-editorial a:hover,' . $nav . ' .nav-editorial a:focus-visible{color:#F4C15A!important;}'
		. $nav . ' .nav-editorial a.is-current,' . $nav . ' .nav-editorial a[aria-current="page"],' . $nav . ' .nav-editorial .abh-loop-nav-picks.is-current{color:#F4C15A!important;font-weight:500;font-size:12px;border-bottom-color:#F4C15A;}'
		. $nav . ' .nav-personal a,' . $nav . ' .nav-personal a:link,' . $nav . ' .nav-personal a:visited{color:#7a8f9e!important;font-size:12px;font-weight:400;border-bottom-width:1.5px;}'
		. $nav . ' .nav-personal a:hover,' . $nav . ' .nav-personal a:focus-visible{color:#F4C15A!important;}'
		. $nav . ' .nav-personal a.is-current,' . $nav . ' .nav-personal a[aria-current="page"]{color:#F4C15A!important;font-weight:500;font-size:12px;border-bottom-color:#F4C15A;}'
		. $nav . ' .tab-count{color:inherit;opacity:.6;font-size:11px;margin-left:2px;}'
		. '@media (max-width:768px){'
		. $nav . '{flex-direction:row;align-items:center!important;}'
		. $nav . ' .abh-loop-nav-scroll{flex-direction:row;align-items:center;gap:20px;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;-webkit-overflow-scrolling:touch;white-space:nowrap;}'
		. $nav . ' .abh-loop-nav-scroll::-webkit-scrollbar{display:none;}'
		. $nav . ' .nav-editorial,' . $nav . ' .nav-personal{flex:0 0 auto;flex-wrap:nowrap;width:auto;padding:8px 0;background:transparent;border-bottom:0;gap:20px;}'
		. $nav . ' .nav-divider{display:block;}'
		. '}'
		. '@media (max-width:640px){'
		. $nav . '{overflow:hidden;align-items:center!important;gap:10px;}'
		. $nav . ' .abh-loop-nav-scroll{display:flex;flex:1 1 auto;min-width:0;align-items:center;gap:20px;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;-webkit-overflow-scrolling:touch;}'
		. $nav . ' .abh-loop-nav-scroll::-webkit-scrollbar{display:none;}'
		. '}'
		// One bar: editorial links on the left, My Stuff on the right. The old
		// personal row lives inside that menu.
		. $nav . '{flex-direction:row;align-items:center!important;justify-content:flex-start;gap:16px;width:100%;overflow:visible;padding:8px 0;background:transparent;border-bottom:1px solid #1a2332;}'
		. $nav . ' .abh-loop-nav-scroll{flex-direction:row;flex:1 1 auto;align-items:center;width:auto;min-width:0;gap:20px 24px;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;-webkit-overflow-scrolling:touch;}'
		. $nav . ' .abh-loop-nav-scroll::-webkit-scrollbar{display:none;}'
		. $nav . ' .nav-editorial{flex:0 1 auto;width:auto;padding:0;background:transparent;border-bottom:0;}'
		. $nav . ' .nav-divider{display:none;}'
		. $nav . ' .abh-my-stuff-slot{position:relative;z-index:12;flex:0 0 auto;margin-left:auto;}'
		. $nav . ' .abh-my-stuff>summary{display:inline-flex;align-items:center;gap:8px;margin:0;padding:7px 12px 7px 14px;border:0;border-radius:999px;background:#F4C15A;color:#182533;font-size:13px;font-weight:700;line-height:1;letter-spacing:.01em;white-space:nowrap;list-style:none;cursor:pointer;box-shadow:0 0 0 1px rgba(244,193,90,.4);}'
		. $nav . ' .abh-my-stuff>summary::-webkit-details-marker{display:none;}'
		. $nav . ' .abh-my-stuff>summary::after{content:"";width:6px;height:6px;margin:0 1px 3px 0;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);}'
		. $nav . ' .abh-my-stuff>summary:hover,' . $nav . ' .abh-my-stuff>summary:focus-visible{background:#FFE08A;color:#182533;outline:none;}'
		. $nav . ' .abh-my-stuff[open]>summary{background:#182533;color:#F4C15A;box-shadow:inset 0 0 0 1.5px #F4C15A;}'
		. $nav . ' .abh-my-stuff[open]>summary::after{margin:3px 1px 0 0;transform:rotate(225deg);}'
		. $nav . ' .abh-my-stuff-menu a,' . $nav . ' .abh-my-stuff-menu a:link,' . $nav . ' .abh-my-stuff-menu a:visited{display:block!important;height:auto;padding:8px 14px!important;border:0!important;border-bottom:0!important;border-radius:0!important;background:transparent!important;color:#e8eff4!important;font-size:12px!important;font-weight:500!important;line-height:1.2;}'
		. $nav . ' .abh-my-stuff-menu a:hover,' . $nav . ' .abh-my-stuff-menu a:focus-visible{color:#F4C15A!important;background:transparent!important;}'
		. $nav . ' .abh-my-stuff-menu a[aria-current="page"],' . $nav . ' .abh-my-stuff-menu a[aria-current="page"]:link,' . $nav . ' .abh-my-stuff-menu a[aria-current="page"]:visited,' . $nav . ' .abh-my-stuff-menu a[aria-current="page"]:hover{background:#F4C15A!important;color:#182533!important;}'
		. $nav . ' .nav-mystuff{position:relative;flex:0 0 auto;margin-left:auto;}'
		. $nav . ' .nav-mystuff>summary{display:inline-flex;align-items:center;gap:8px;margin:0;padding:7px 12px 7px 14px;border:0;border-radius:999px;background:#F4C15A;color:#182533;font-size:13px;font-weight:700;line-height:1;letter-spacing:.01em;white-space:nowrap;list-style:none;cursor:pointer;box-shadow:0 0 0 1px rgba(244,193,90,.4);}'
		. $nav . ' .nav-mystuff>summary::-webkit-details-marker{display:none;}'
		. $nav . ' .nav-mystuff>summary::after{content:"";width:6px;height:6px;margin:0 1px 3px 0;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);}'
		. $nav . ' .nav-mystuff>summary:hover,' . $nav . ' .nav-mystuff>summary:focus-visible{background:#FFE08A;color:#182533;outline:none;}'
		. $nav . ' .nav-mystuff[open]>summary{background:#182533;color:#F4C15A;box-shadow:inset 0 0 0 1.5px #F4C15A;}'
		. $nav . ' .nav-mystuff[open]>summary::after{margin:3px 1px 0 0;transform:rotate(225deg);}'
		. $nav . ' .nav-mystuff-panel{display:none;}'
		. $nav . ' .nav-mystuff[open]>.nav-mystuff-panel{display:flex;flex-direction:column;position:absolute;z-index:40;top:calc(100% + 8px);right:0;left:auto;width:max-content;min-width:220px;max-width:min(280px,calc(100vw - 24px));max-height:min(70vh,520px);overflow-x:hidden;overflow-y:auto;margin:0;padding:6px 0;background:#162129;border:1px solid #C98C28;border-radius:12px;box-shadow:0 12px 28px rgba(0,0,0,.35);}'
		. $nav . ' .nav-mystuff .nav-personal{display:flex;flex-direction:column;align-items:stretch;flex-wrap:nowrap;width:100%;gap:0;margin:0;padding:0;background:transparent;border:0;}'
		. $nav . ' .nav-mystuff-panel a,' . $nav . ' .nav-mystuff-panel a:link,' . $nav . ' .nav-mystuff-panel a:visited{display:flex!important;align-items:center;justify-content:flex-start;width:100%;height:auto;margin:0;padding:10px 14px!important;border:0!important;border-radius:0!important;background:transparent!important;color:#e8eff4!important;font-size:14px!important;font-weight:500!important;line-height:1.2;text-decoration:none;white-space:nowrap;}'
		. $nav . ' .nav-mystuff-panel a:hover,' . $nav . ' .nav-mystuff-panel a:focus-visible{color:#F4C15A!important;background:transparent!important;outline:none;}'
		. $nav . ' .nav-mystuff-panel a.nav-mystuff-who{gap:10px;padding:8px 14px 12px!important;border:0!important;border-bottom:1px solid rgba(255,255,255,.08)!important;margin-bottom:4px;}'
		. $nav . ' .nav-mystuff-avatar{width:32px;height:32px;border-radius:50%;flex:0 0 32px;}'
		. $nav . ' .nav-mystuff-who-copy{display:flex;flex-direction:column;align-items:flex-start;gap:2px;min-width:0;}'
		. $nav . ' .nav-mystuff-who-name{font-size:14px;font-weight:600;color:#e8eff4;line-height:1.2;}'
		. $nav . ' .nav-mystuff-who-meta{font-size:11px;font-weight:500;color:#8aa0ae;line-height:1.2;}'
		. $nav . ' .nav-mystuff-account,' . $nav . ' .nav-mystuff-admin{display:flex;flex-direction:column;align-items:stretch;margin-top:4px;padding-top:4px;border-top:1px solid rgba(255,255,255,.08);}'
		. $nav . ' .nav-mystuff-panel a.nav-mystuff-signout{margin-top:4px;border-top:1px solid rgba(255,255,255,.08)!important;color:#8aa0ae!important;}'
		. $nav . ' .nav-mystuff-panel a.nav-mystuff-signout:hover,' . $nav . ' .nav-mystuff-panel a.nav-mystuff-signout:focus-visible{color:#F4C15A!important;}'
		. $nav . ' .nav-mystuff-panel a.nav-mystuff-due,' . $nav . ' .nav-mystuff-panel a.nav-mystuff-due:link,' . $nav . ' .nav-mystuff-panel a.nav-mystuff-due:visited{color:#F4C15A!important;}'
		. $nav . ' .nav-mystuff-alert{display:inline-flex;align-items:center;justify-content:center;min-width:16px;height:16px;margin-left:2px;padding:0 4px;border-radius:999px;background:#182533;color:#F4C15A;font-size:10px;font-weight:800;line-height:1;}'
		. $nav . ' .nav-mystuff[open]>summary .nav-mystuff-alert{background:#F4C15A;color:#182533;}'
		. $nav . ' .nav-mystuff .abh-loop-nav-long{display:inline!important;}'
		. $nav . ' .nav-mystuff .abh-loop-nav-short{display:none!important;}'
		. $nav . ' .nav-mystuff .tab-count{font-size:inherit;opacity:.72;}'
		. $nav . ' .nav-mystuff-panel a.is-current,' . $nav . ' .nav-mystuff-panel a.is-current:link,' . $nav . ' .nav-mystuff-panel a.is-current:visited,' . $nav . ' .nav-mystuff-panel a.is-current:hover,' . $nav . ' .nav-mystuff-panel a.is-current:focus-visible,' . $nav . ' .nav-mystuff-panel a[aria-current="page"],' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:link,' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:visited,' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:hover,' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:focus-visible{color:#182533!important;background:#F4C15A!important;border:0!important;font-size:14px!important;font-weight:600!important;}'
		. 'html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a.is-current,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a.is-current:link,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a.is-current:visited,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a.is-current:hover,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a[aria-current="page"],html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:link,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:visited,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a[aria-current="page"]:hover,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a.is-current span,html[data-abh-theme="dark"] .entry-content ' . $nav . ' .nav-mystuff-panel a[aria-current="page"] span{color:#182533!important;background:#F4C15A!important;border:0!important;font-size:14px!important;font-weight:600!important;}'
		. '.abh-library-loop-head:has(.nav-mystuff[open]){position:relative;z-index:6;}'
		. '.abh-library-loop-head-cal{--abh-cal-bump:3.15rem;display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:8px 16px;margin-bottom:0;padding:4px 16px 0;background:transparent;border:0;position:relative;z-index:2;}'
		. '.abh-library-loop-head-cal + .abh-library-wrap{margin-top:0;}'
		. '.abh-library-loop-head-cal > .abh-library-loop-nav{grid-column:1;grid-row:1;z-index:1;width:100%;max-width:100%;min-width:0;overflow:visible;padding:0!important;background:transparent!important;border-bottom:0;}'
		. '.abh-library-loop-head-cal > .abh-library-loop-nav .nav-editorial{background:transparent;border-bottom:0;}'
		. '.abh-library-loop-head-cal > .abh-library-loop-nav .abh-my-stuff-slot,.abh-library-loop-head-cal > .abh-library-loop-nav .nav-mystuff{margin-left:auto;z-index:3;pointer-events:auto;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form{grid-column:1/-1;grid-row:1;z-index:2;width:100%;margin:0;padding:0;pointer-events:none;}'
		. '.abh-library-loop-head-cal .abh-log-cal-nav{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:8px 16px;margin:0;padding:8px 0 10px;pointer-events:none;}'
		. '.abh-library-loop-head-cal .abh-log-cal-nav-core{grid-column:2;display:grid;grid-template-columns:28px auto 28px auto;align-items:center;justify-items:center;column-gap:10px;pointer-events:auto;position:relative;z-index:1;}'
		. '.abh-library-loop-head-cal .abh-log-cal-heading{font-size:12px;font-weight:500;color:#7a8f9e;gap:.7rem;align-items:baseline;justify-content:center;flex:0 0 auto;min-width:0;width:auto;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-wrap,.abh-library-loop-head-cal .abh-log-cal-year-wrap{position:relative;display:inline-flex;align-items:center;gap:.28rem;color:#7a8f9e;border-bottom:1.5px solid transparent;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-face,.abh-library-loop-head-cal .abh-log-cal-year-face{color:inherit;font-size:12px;font-weight:500;line-height:1.2;pointer-events:none;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-full{display:inline-block;min-width:9ch;text-align:center;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-short{min-width:3.2ch;text-align:center;}'
		. '.abh-library-loop-head-cal .abh-log-cal-year-face{display:inline-block;min-width:4ch;text-align:center;}'
		. '.abh-library-loop-head-cal .abh-log-cal-caret{display:block;width:10px;height:6px;margin-top:.12em;flex:0 0 auto;pointer-events:none;overflow:visible;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-wrap:hover,.abh-library-loop-head-cal .abh-log-cal-month-wrap:focus-within,.abh-library-loop-head-cal .abh-log-cal-year-wrap:hover,.abh-library-loop-head-cal .abh-log-cal-year-wrap:focus-within{color:#F4C15A;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-wrap #abh-log-cal-month,.abh-library-loop-head-cal .abh-log-cal-year-wrap #abh-log-cal-year{position:absolute;inset:0;z-index:1;display:block;box-sizing:border-box;width:100%;height:100%;margin:0;padding:0;opacity:0;cursor:pointer;font-size:12px;line-height:1.2;appearance:none;-webkit-appearance:none;border:0;background:transparent;color-scheme:light;}'
		. '.abh-library-loop-head-cal .abh-log-cal-prev,.abh-library-loop-head-cal .abh-log-cal-next{width:28px;height:28px;min-width:28px;padding:0;border:0;border-bottom:0;border-radius:0;background:transparent;color:#c3d2dc;font-size:22px;font-weight:700;line-height:1;}'
		. '.abh-library-loop-head-cal .abh-log-cal-prev:hover,.abh-library-loop-head-cal .abh-log-cal-prev:focus,.abh-library-loop-head-cal .abh-log-cal-next:hover,.abh-library-loop-head-cal .abh-log-cal-next:focus{background:transparent;border-color:transparent;color:#F4C15A;}'
		. '.abh-library-loop-head-cal .abh-log-cal-next.is-disabled{opacity:.35;background:transparent;border-color:transparent;color:#7a8f9e;}'
		. '.abh-library-loop-head-cal .abh-log-cal-today{height:auto;padding:0;border:0;border-bottom:1.5px solid transparent;border-radius:0;background:transparent;color:#7a8f9e;font-size:12px;font-weight:400;line-height:1.2;cursor:pointer;}'
		. '.abh-library-loop-head-cal a.abh-log-cal-today:hover,.abh-library-loop-head-cal a.abh-log-cal-today:focus,.abh-library-loop-head-cal a.abh-log-cal-today.is-current:hover,.abh-library-loop-head-cal a.abh-log-cal-today.is-current:focus{background:transparent;border-bottom-color:#F4C15A;color:#F4C15A;}'
		. '.abh-library-loop-head-cal .abh-log-cal-today.is-current{background:transparent;border-bottom-color:#F4C15A;color:#F4C15A;font-weight:500;cursor:pointer;}'
		. '.entry-content .abh-library-loop-head-cal a.abh-log-cal-today{background:transparent!important;border-color:transparent!important;color:#7a8f9e!important;text-decoration:none;}'
		. '.entry-content .abh-library-loop-head-cal a.abh-log-cal-prev,.entry-content .abh-library-loop-head-cal a.abh-log-cal-next{background:transparent!important;border-color:transparent!important;color:#c3d2dc!important;font-size:22px;font-weight:700;text-decoration:none;}'
		. '.entry-content .abh-library-loop-head-cal a.abh-log-cal-today:hover,.entry-content .abh-library-loop-head-cal a.abh-log-cal-today:focus,.entry-content .abh-library-loop-head-cal a.abh-log-cal-today.is-current,.entry-content .abh-library-loop-head-cal a.abh-log-cal-prev:hover,.entry-content .abh-library-loop-head-cal a.abh-log-cal-prev:focus,.entry-content .abh-library-loop-head-cal a.abh-log-cal-next:hover,.entry-content .abh-library-loop-head-cal a.abh-log-cal-next:focus{color:#F4C15A!important;}'
		. '.entry-content .abh-library-loop-head-cal a.abh-log-cal-today:hover,.entry-content .abh-library-loop-head-cal a.abh-log-cal-today:focus,.entry-content .abh-library-loop-head-cal a.abh-log-cal-today.is-current{border-bottom:1.5px solid #F4C15A!important;cursor:pointer;}'
		. '@media (max-width:768px){.abh-library-loop-head-cal .abh-log-cal-month-full{display:none;}.abh-library-loop-head-cal .abh-log-cal-month-short{display:inline-block;}}'
		. '@media (max-width:720px){'
		. '.abh-library-loop-head-cal{display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:auto auto;align-items:stretch;gap:0;padding:4px 12px 0;--abh-cal-bump:3.6rem;}'
		. '.abh-library-loop-head-cal > .abh-library-loop-nav{grid-column:1;grid-row:1;z-index:1;width:100%;max-width:100%;overflow-x:auto;overflow-y:hidden;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form{grid-column:1;grid-row:2;z-index:2;width:100%;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form .abh-log-cal-nav{display:flex;flex-direction:column;align-items:stretch;gap:2px;padding:6px 0 2px;width:100%;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form .abh-log-cal-nav-core{display:grid;grid-template-columns:44px minmax(0,1fr) 44px;align-items:center;justify-items:center;column-gap:4px;width:100%;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form .abh-log-cal-today{grid-column:1/-1;justify-self:center;padding:4px 0 0;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form .abh-log-cal-month-full{display:inline-block;min-width:9ch;width:9ch;text-align:center;}'
		. '.abh-library-loop-head-cal > .abh-log-cal-year-form .abh-log-cal-month-short{display:none;}'
		. '.abh-library-loop-head-cal .abh-log-cal-heading{gap:.85rem;width:100%;justify-content:center;font-size:15px;font-weight:500;color:#c3d2dc;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-wrap,.abh-library-loop-head-cal .abh-log-cal-year-wrap{min-height:36px;padding:4px 6px;box-sizing:border-box;}'
		. '.abh-library-loop-head-cal .abh-log-cal-month-face,.abh-library-loop-head-cal .abh-log-cal-year-face{font-size:15px;font-weight:500;}'
		. '.abh-library-loop-head-cal .abh-log-cal-year-face{min-width:4.5ch;}'
		. '.abh-library-loop-head-cal .abh-log-cal-caret{width:9px;height:6px;margin-top:.1em;opacity:.75;}'
		. '.abh-library-loop-head-cal .abh-log-cal-prev,.abh-library-loop-head-cal .abh-log-cal-next{width:44px;height:44px;min-width:44px;font-size:26px;}'
		. '.abh-library-loop-head-cal .abh-log-cal-today{font-size:11px;font-weight:500;}'
		. '}';
}
}

if ( ! function_exists( 'abh_library_sort_pills_markup' ) ) {
/**
 * Sort pills. Direction pairs share one control: the first click picks that
 * sort, the next click reverses it. Random stays selected and reshuffles.
 */
function abh_library_sort_pills_markup( $options, $current, $count = null ) {
	$options = is_array( $options ) ? $options : array();
	$current = (string) $current;
	if ( ! $options ) {
		return '';
	}
	if ( $count === null && function_exists( 'abh_library_sort_listing_count' ) ) {
		$count = abh_library_sort_listing_count();
	}
	$off = (int) $count < 2;
	$pairs = array(
		'recent'            => 'recent-up',
		'watched-down'      => 'watched-up',
		'release-date-down' => 'release-date-up',
		'alpha-a-z'         => 'alpha-z-a',
		'rating-down'       => 'rating-up',
		'updated-down'      => 'updated-up',
	);
	$second = array();
	foreach ( $pairs as $down => $up ) {
		if ( isset( $options[ $down ] ) && isset( $options[ $up ] ) ) {
			$second[ $up ] = $down;
		}
	}
	$items         = array();
	$current_label = '';
	foreach ( $options as $sort_val => $sort_label ) {
		$sort_val = (string) $sort_val;
		if ( isset( $second[ $sort_val ] ) ) {
			continue;
		}
		$up = ( isset( $pairs[ $sort_val ] ) && isset( $second[ $pairs[ $sort_val ] ] ) ) ? $pairs[ $sort_val ] : '';
		if ( $up !== '' ) {
			$on    = ( $current === $sort_val || $current === $up );
			$shown = $on ? $current : $sort_val;
			$click = $on ? ( $shown === $sort_val ? $up : $sort_val ) : $sort_val;
			if ( $on ) {
				$current_label = (string) $options[ $shown ];
			}
			$items[] = array(
				'on'   => $on,
				'html' => '<a class="library-sort-opt' . ( $on ? ' is-current' : '' ) . '" data-sort="' . esc_attr( $shown ) . '" data-sort-a="' . esc_attr( $sort_val ) . '" data-sort-b="' . esc_attr( $up ) . '" data-label-a="' . esc_attr( (string) $options[ $sort_val ] ) . '" data-label-b="' . esc_attr( (string) $options[ $up ] ) . '" data-href-a="' . esc_url( abh_library_sort_url( $sort_val ) ) . '" data-href-b="' . esc_url( abh_library_sort_url( $up ) ) . '" href="' . esc_url( abh_library_sort_url( $click ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . ( $off ? ' aria-disabled="true" tabindex="-1"' : '' ) . '>' . esc_html( (string) $options[ $shown ] ) . '</a>',
			);
			continue;
		}
		$cur = ( $sort_val === $current );
		if ( $cur ) {
			$current_label = (string) $sort_label;
		}
		$items[] = array(
			'on'   => $cur,
			'html' => '<a class="library-sort-opt' . ( $cur ? ' is-current' : '' ) . '" data-sort="' . esc_attr( $sort_val ) . '" href="' . esc_url( abh_library_sort_url( $sort_val ) ) . '"' . ( $cur ? ' aria-current="true"' : '' ) . ( $off ? ' aria-disabled="true" tabindex="-1"' : '' ) . '>' . esc_html( (string) $sort_label ) . '</a>',
		);
	}
	if ( $current_label === '' && isset( $options[ $current ] ) ) {
		$current_label = (string) $options[ $current ];
	}
	if ( $current_label === '' ) {
		$current_label = __( 'Sort', 'abh' );
	}
	$html  = '<div class="library-sort' . ( $off ? ' is-sort-off' : '' ) . '" data-sort="' . esc_attr( $current ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '" role="group" aria-label="' . esc_attr__( 'Sort by', 'abh' ) . '"' . ( $off ? ' aria-disabled="true"' : '' ) . '>';
	$html .= '<details class="library-sort-menu" name="abh-header-menus" open>';
	$html .= '<summary>' . esc_html( $current_label ) . '</summary>';
	$html .= '<ul>';
	foreach ( $items as $item ) {
		$html .= '<li' . ( ! empty( $item['on'] ) ? ' class="is-current"' : '' ) . '>' . $item['html'] . '</li>';
	}
	$html .= '</ul></details></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_grid_sort_options' ) ) {
/**
 * Sort pills for a library grid. Recently watched only belongs on Watched /
 * Saw it, loved it. Someday Stack and Buried treasure keep the rest.
 *
 * @param bool $has_watched_sort Offer last-watched order.
 * @return array<string,string>
 */
function abh_library_grid_sort_options( $has_watched_sort = false ) {
	$options = array(
		'recent'    => 'Added ↓',
		'recent-up' => 'Added ↑',
	);
	if ( $has_watched_sort ) {
		$options['watched-down'] = 'Watched ↓';
		$options['watched-up']   = 'Watched ↑';
	}
	$options['alpha-a-z']         = 'A-Z';
	$options['alpha-z-a']         = 'Z-A';
	$options['release-date-down'] = 'Released ↓';
	$options['release-date-up']   = 'Released ↑';
	$options['random']            = 'Random';
	return $options;
}
}

if ( ! function_exists( 'abh_library_shelf_switch_href' ) ) {
/**
 * URL for a library shelf, keeping the current sort when that shelf offers it.
 *
 * @param string $which unwatched|watched|loved|treasure
 * @param string $sort  Current sort key.
 * @return string
 */
function abh_library_shelf_switch_href( $which, $sort = '' ) {
	if ( $which === 'pinboard' ) {
		return function_exists( 'abh_library_pinboard_url' )
			? abh_library_pinboard_url()
			: home_url( '/library/?tab=pinboard' );
	}
	if ( $which === 'journal' ) {
		return function_exists( 'abh_library_journal_url' )
			? abh_library_journal_url()
			: home_url( '/library/?tab=journal' );
	}
	$url = function_exists( 'abh_library_full_list_url' )
		? abh_library_full_list_url( $which )
		: home_url( '/library/' );
	$sort = sanitize_title( (string) $sort );
	if ( $sort === '' ) {
		return $url;
	}
	$has_watched = ( $which === 'watched' || $which === 'loved' );
	$options     = function_exists( 'abh_library_grid_sort_options' )
		? abh_library_grid_sort_options( $has_watched )
		: array();
	if ( isset( $options[ $sort ] ) ) {
		return add_query_arg( 'sort', $sort, $url );
	}
	return $url;
}
}

if ( ! function_exists( 'abh_library_shelf_switch_markup' ) ) {
/**
 * Page-local shelf chrome. Cross-shelf hops live in the header.
 */
function abh_library_shelf_switch_markup() {
	$pinboard  = function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab();
	$journal   = ! $pinboard && function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab();
	$streaming = ! $pinboard && ! $journal && function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter();
	$loved     = ! $journal && ! $pinboard && function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter();
	$treasure  = ! $pinboard && ! $journal && function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter();
	$saw_page  = ! $pinboard && ! $journal && function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter();
	$someday   = ! $treasure && ! $pinboard && ! $streaming && ! $saw_page && ! $journal && function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter();
	$sort = isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '';
	if ( $sort === '' && function_exists( 'abh_library_query_filters' ) ) {
		$filters = abh_library_query_filters();
		$sort    = isset( $filters['sort'] ) ? sanitize_title( (string) $filters['sort'] ) : '';
	}
	$current = $pinboard ? 'pinboard' : ( $journal ? 'journal' : ( $streaming ? 'streaming' : ( $treasure ? 'treasure' : ( $loved ? 'loved' : ( $saw_page ? 'saw' : ( $someday ? 'someday' : '' ) ) ) ) ) );
	if ( $journal || $saw_page ) {
		$loved_href = function_exists( 'abh_library_shelf_switch_href' )
			? abh_library_shelf_switch_href( $loved ? 'watched' : 'loved', $sort )
			: home_url( '/library/?watched=1&loved=1' );
		$saw_keys   = function_exists( 'abh_library_grid_sort_options' )
			? array_keys( abh_library_grid_sort_options( true ) )
			: array();
		$sorts      = esc_attr( implode( ',', $saw_keys ) );
		$html       = '<div class="library-shelf-switch" role="group" aria-label="' . esc_attr__( 'Library shelves', 'abh' ) . '">';
		$html      .= '<a class="library-shelf-opt library-shelf-loved' . ( $loved ? ' is-current' : '' ) . '" href="' . esc_url( $loved_href ) . '" data-sorts="' . $sorts . '" role="checkbox" aria-checked="' . ( $loved ? 'true' : 'false' ) . '" aria-label="' . esc_attr__( 'Loved it', 'abh' ) . '">' . esc_html__( 'Loved it', 'abh' ) . '</a>';
		$html      .= '</div>';
		return $html;
	}
	if ( $treasure ) {
		$items = array(
			array(
				'key'   => 'treasure',
				'which' => 'treasure',
				'label' => __( 'Buried treasure', 'abh' ),
			),
		);
	} elseif ( $streaming ) {
		$items = array(
			array(
				'key'   => 'streaming',
				'which' => 'streaming',
				'label' => __( 'Streaming', 'abh' ),
			),
		);
	} elseif ( $pinboard ) {
		return '';
	} elseif ( $someday ) {
		return '';
	} else {
		return '';
	}
	$html = '<div class="library-shelf-switch" role="group" aria-label="' . esc_attr__( 'Library shelves', 'abh' ) . '">';
	foreach ( $items as $item ) {
		$href = function_exists( 'abh_library_shelf_switch_href' )
			? abh_library_shelf_switch_href( $item['which'], $sort )
			: home_url( '/library/' );
		$on   = ( $item['key'] === 'loved' ) ? $loved : ( $current !== '' && $current === $item['key'] );
		$keys = array();
		if ( $item['which'] !== 'pinboard' && $item['which'] !== 'journal' && function_exists( 'abh_library_grid_sort_options' ) ) {
			$keys = array_keys( abh_library_grid_sort_options( $item['key'] === 'saw' || $item['key'] === 'loved' ) );
		}
		$pressed = '';
		if ( $item['key'] === 'loved' ) {
			$pressed = ' aria-pressed="' . ( $loved ? 'true' : 'false' ) . '"';
		}
		$html .= '<a class="library-shelf-opt' . ( $on ? ' is-current' : '' ) . '" href="' . esc_url( $href ) . '" data-sorts="' . esc_attr( implode( ',', $keys ) ) . '"' . ( $on ? ' aria-current="true"' : '' ) . $pressed . '>' . esc_html( $item['label'] ) . '</a>';
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_pinboard_edit_markup' ) ) {
function abh_library_pinboard_edit_markup() {
	$board = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	$html  = '<div class="abh-pinboard-head-actions">';
	if ( function_exists( 'abh_library_is_pinboard_edit' ) && abh_library_is_pinboard_edit() ) {
		$html .= '<a class="abh-mystuff-edit" href="' . esc_url( $board ) . '">' . esc_html__( 'Done', 'abh' ) . '</a>';
	} else {
		$edit  = function_exists( 'abh_library_pinboard_edit_url' ) ? abh_library_pinboard_edit_url() : $board;
		$html .= '<a class="abh-mystuff-edit" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'abh' ) . '</a>';
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_saw_toggle_markup' ) ) {
function abh_library_saw_toggle_markup() {
	return function_exists( 'abh_library_shelf_switch_markup' ) ? abh_library_shelf_switch_markup() : '';
}
}

add_action(
	'wp_ajax_abh_library_listing',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Sign in required.' ), 401 );
		}
		$keys = array( 'sort', 'watched', 'unwatched', 'loved', 'treasure', 'streaming', 'q', 'tab', 'view', 'list', 'pg', 'offer', 'stream', 'exclusive', 'svc', 'mine', 'avail' );
		foreach ( $keys as $key ) {
			if ( isset( $_POST[ $key ] ) && (string) wp_unslash( $_POST[ $key ] ) !== '' ) {
				$_GET[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			} else {
				unset( $_GET[ $key ] );
			}
		}
		if ( ! function_exists( 'abh_library_shortcode' ) ) {
			wp_send_json_error( array( 'message' => 'Missing listing.' ), 500 );
		}
		wp_send_json_success(
			array(
				'html' => abh_library_shortcode(),
			)
		);
	}
);

if ( ! function_exists( 'abh_library_is_pinboard_tab' ) ) {
function abh_library_is_pinboard_tab() {
	return isset( $_GET['tab'] ) && sanitize_key( wp_unslash( $_GET['tab'] ) ) === 'pinboard';
}
}

if ( ! function_exists( 'abh_library_is_journal_tab' ) ) {
function abh_library_is_journal_tab() {
	return isset( $_GET['tab'] ) && sanitize_key( wp_unslash( $_GET['tab'] ) ) === 'journal';
}
}

if ( ! function_exists( 'abh_library_journal_url' ) ) {
function abh_library_journal_url() {
	return add_query_arg( 'tab', 'journal', abh_library_desk_url() );
}
}

if ( ! function_exists( 'abh_library_is_saved_list' ) ) {
function abh_library_is_saved_list() {
	return isset( $_GET['list'] ) && sanitize_key( wp_unslash( $_GET['list'] ) ) === 'saved';
}
}

if ( ! function_exists( 'abh_library_is_favorites_list' ) ) {
function abh_library_is_favorites_list() {
	return isset( $_GET['list'] ) && sanitize_key( wp_unslash( $_GET['list'] ) ) === 'favorites';
}
}

if ( ! function_exists( 'abh_library_is_movies_desk' ) ) {
function abh_library_is_movies_desk() {
	if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_entry' ) && abh_library_is_entry() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_collection_view' ) && abh_library_is_collection_view() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_missing_view' ) && abh_library_is_missing_view() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_catalog_view' ) && abh_library_is_catalog_view() ) {
		return false;
	}
	if ( abh_library_is_pinboard_tab() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_summary_view' ) && abh_library_is_summary_view() ) {
		return true;
	}
	if ( abh_library_is_watched_filter() || abh_library_is_unwatched_filter() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_conjure' ) && abh_library_is_conjure() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_shelf' ) && abh_library_is_shelf() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_saved_list' ) && abh_library_is_saved_list() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() ) {
		return false;
	}
	if ( function_exists( 'abh_library_search_query' ) && abh_library_search_query() !== '' ) {
		return false;
	}
	return true;
}
}

if ( ! function_exists( 'abh_mystuff_tabs_html' ) ) {
function abh_mystuff_tabs_html( $current = 'movies' ) {
	return '';
}
}

if ( ! function_exists( 'abh_library_journal_index_markup' ) ) {
function abh_library_journal_index_markup() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return '';
	}
	$filters = function_exists( 'abh_library_query_filters' ) ? abh_library_query_filters() : array();
	$sort    = isset( $filters['sort'] ) ? (string) $filters['sort'] : 'watched-down';
	$data    = abh_library_query(
		array(
			'user_id'     => get_current_user_id(),
			'watched'     => '1',
			'has_journal' => true,
			'sort'        => $sort,
			'per_page'    => 200,
			'page'        => 1,
		)
	);
	$items = isset( $data['items'] ) ? (array) $data['items'] : array();
	$html  = '<div class="abh-library-wrap abh-journal-index" data-count="' . (int) count( $items ) . '">';
	if ( ! $items ) {
		$html .= '<p class="library-search-empty library-empty-guide">No journal notes yet. Mark a film watched and write a note to see it here.</p>';
		$html .= '</div>';
		return $html;
	}
	$html .= '<ol class="abh-journal-index-list">';
	foreach ( $items as $row ) {
		$title = trim( isset( $row['title'] ) ? (string) $row['title'] : '' );
		$year  = trim( isset( $row['year'] ) ? (string) $row['year'] : '' );
		$label = $title !== '' ? $title : 'Untitled';
		if ( $title !== '' && $year !== '' ) {
			$label = $title . ' (' . $year . ')';
		}
		$href   = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( $row ) : ( isset( $row['permalink'] ) ? (string) $row['permalink'] : '' );
		$notes  = function_exists( 'abh_format_notes_html' ) ? abh_format_notes_html( isset( $row['notes'] ) ? $row['notes'] : '' ) : '';
		$html  .= '<li class="abh-journal-index-row">';
		$html  .= '<div class="abh-journal-index-head">';
		$html  .= $href !== ''
			? '<a class="abh-journal-index-title" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>'
			: '<span class="abh-journal-index-title">' . esc_html( $label ) . '</span>';
		if ( function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row ) ) {
			$html .= function_exists( 'abh_loved_mark_html' )
				? abh_loved_mark_html( 'abh-journal-index-stars abh-loved-mark' )
				: '<div class="abh-journal-index-stars abh-loved-mark">Loved</div>';
		}
		$html .= '</div>';
		$watched_label = function_exists( 'abh_library_format_watched_at' )
			? abh_library_format_watched_at( isset( $row['watched_at'] ) ? $row['watched_at'] : '' )
			: '';
		$added_label = function_exists( 'abh_library_format_added_at' )
			? abh_library_format_added_at( isset( $row['created_at'] ) ? $row['created_at'] : '' )
			: '';
		if ( $watched_label !== '' || $added_label !== '' ) {
			$html .= '<p class="abh-journal-index-dates">';
			if ( $watched_label !== '' ) {
				// format_watched_at already says "Scheduled:" for future dates.
				$prefix = ( strpos( $watched_label, 'Scheduled: ' ) === 0 ) ? '' : 'Last watched ';
				$html  .= '<span>' . esc_html( $prefix . $watched_label ) . '</span>';
			}
			if ( $added_label !== '' ) {
				$html .= '<span>Added ' . esc_html( $added_label ) . '</span>';
			}
			$html .= '</p>';
		}
		if ( $notes !== '' ) {
			$html .= '<div class="abh-journal-index-notes movie-notes-text">' . $notes . '</div>';
		}
		$html .= '</li>';
	}
	$html .= '</ol></div>';
	return $html;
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
	if ( function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter() ) {
		$watched = 'treasure';
	} elseif ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
		$watched = 'streaming';
	} elseif ( ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() ) || ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() ) ) {
		$watched = 'favorites';
	} elseif ( abh_library_is_watched_filter() ) {
		$watched = '1';
	} elseif ( abh_library_is_unwatched_filter() ) {
		$watched = 'unwatched';
	} elseif ( function_exists( 'abh_library_is_saved_list' ) && abh_library_is_saved_list() ) {
		$watched = 'saved';
	}
	$sort = isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '';
	if ( $sort === 'recent-down' ) {
		$sort = 'recent';
	}
	$journal_sorts = array(
		'watched-down',
		'watched-up',
		'updated-down',
		'updated-up',
		'alpha-a-z',
		'alpha-z-a',
		'release-date-down',
		'release-date-up',
	);
	$on_journal = function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab();
	if ( $sort === '' ) {
		if ( $on_journal ) {
			$sort = 'watched-down';
		} elseif ( abh_library_is_viewings_view() ) {
			$sort = 'date-down';
		} elseif ( abh_library_is_watched_filter() || ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() ) || ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() ) ) {
			$sort = 'watched-down';
		} elseif ( function_exists( 'abh_library_is_saved_list' ) && abh_library_is_saved_list() ) {
			$sort = 'queue';
		} else {
			$sort = 'recent';
		}
	}
	if ( $on_journal ) {
		if ( ! in_array( $sort, $journal_sorts, true ) ) {
			$sort = 'watched-down';
		}
	} else {
		// A stale My rating value from an old URL drops back to the
		// neutral order on the film grids.
		$rating_list = abh_library_is_watched_filter() || ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() ) || ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() );
	if ( ! abh_library_is_viewings_view() && ( $sort === 'rating-down' || $sort === 'rating-up' ) ) {
			$sort = 'recent';
	}
	if ( ! abh_library_is_viewings_view() && ( $sort === 'watched-down' || $sort === 'watched-up' ) ) {
			if ( ! $rating_list ) {
				$sort = 'recent';
			} elseif ( abh_library_is_watched_filter() && function_exists( 'abh_library_user_has_watched' ) && ! abh_library_user_has_watched() ) {
				$sort = 'recent';
			}
		}
		if ( ! abh_library_is_viewings_view() && $sort === 'queue' && ( ! function_exists( 'abh_library_is_saved_list' ) || ! abh_library_is_saved_list() ) ) {
			$sort = 'recent';
		}
	}
	$page = 1;
	if ( isset( $_GET['pg'] ) ) {
		$page = (int) $_GET['pg'];
	} elseif ( get_query_var( 'paged' ) ) {
		$page = (int) get_query_var( 'paged' );
	}
	$month = '';
	if ( abh_library_is_viewings_view() && function_exists( 'abh_library_requested_calendar_month' ) ) {
		$month = abh_library_requested_calendar_month();
	}
	$svc = array();
	if ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
		$svc = function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	} elseif ( isset( $_GET['svc'] ) && function_exists( 'abh_library_stream_svc_ids' ) ) {
		$svc = abh_library_stream_svc_ids();
	}
	return array(
		'user_id'        => get_current_user_id(),
		'q'              => abh_library_is_viewings_view() ? '' : abh_library_search_query(),
		'watched'        => $watched,
		'sort'           => $sort,
		'month'          => $month,
		'page'           => abh_library_is_viewings_view() ? 1 : max( 1, $page ),
		'per_page'       => abh_library_is_viewings_view() ? 1000 : 36,
		'exclusive'      => function_exists( 'abh_library_is_stream_exclusive' ) && abh_library_is_stream_exclusive(),
		'svc'            => $svc,
		'avail'          => function_exists( 'abh_library_someday_avail' ) ? abh_library_someday_avail() : array(),
		'past_schedules' => function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules(),
	);
}
}

if ( ! function_exists( 'abh_library_sort_listing_count' ) ) {
function abh_library_sort_listing_count() {
	if ( ! is_user_logged_in() ) {
		return 0;
	}
	if ( function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab() && function_exists( 'abh_library_query' ) ) {
		$data = abh_library_query(
			array(
				'user_id'     => get_current_user_id(),
				'watched'     => '1',
				'has_journal' => true,
				'count_only'  => true,
				'per_page'    => 1,
			)
		);
		return isset( $data['total'] ) ? (int) $data['total'] : 0;
	}
	return function_exists( 'abh_library_entry_count' ) ? abh_library_entry_count() : 0;
}
}

if ( ! function_exists( 'abh_library_entry_count' ) ) {
function abh_library_entry_count() {
	if ( ! is_user_logged_in() ) {
		return 0;
	}
	if ( abh_library_is_viewings_view() ) {
		if ( ! function_exists( 'abh_library_viewings_query' ) ) {
			return 0;
		}
		$filters               = abh_library_query_filters();
		$filters['month']      = '';
		$filters['count_only'] = true;
		$data                  = abh_library_viewings_query( $filters );
		return isset( $data['total'] ) ? (int) $data['total'] : 0;
	}
	if ( ! function_exists( 'abh_library_query' ) ) {
		return 0;
	}
	$data = abh_library_query( array_merge( abh_library_query_filters(), array( 'count_only' => true ) ) );
	return isset( $data['total'] ) ? (int) $data['total'] : 0;
}
}

if ( ! function_exists( 'abh_library_view_icon' ) ) {
function abh_library_view_icon( $kind ) {
	if ( $kind === 'calendar' ) {
		// A filled page with two binding rings and one marked day, tipped like the
		// leaning volumes so the pair reads as the same set.
		return '<svg class="library-view-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><g transform="rotate(-6 12 13)" fill="currentColor"><rect x="7" y="2.6" width="2" height="4.4" rx="1"/><rect x="15" y="2.6" width="2" height="4.4" rx="1"/><path fill-rule="evenodd" d="M5 7.2h14a2 2 0 0 1 2 2v9.2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9.2a2 2 0 0 1 2-2zm1.2 2.6h11.6v1.7H6.2zm.6 4.2h2.3v2.3H6.8zm4 0h2.3v2.3h-2.3zm4.1 0h2.3v2.3h-2.3z"/></g></svg>';
	}
	if ( $kind === 'collection' ) {
		return '<svg class="library-view-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" d="M12 3.8v2M12 18.2v2M3.8 12h2M18.2 12h2"/></svg>';
	}
	if ( $kind === 'missing' ) {
		return '<svg class="library-view-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="m15.5 15.5 4 4M10.5 7.8v5.4M7.8 10.5h5.4"/></svg>';
	}
	if ( $kind === 'treasure' ) {
		$shovel_url = plugins_url( 'icons/shovel.png', __DIR__ . '/library.php' ) . '?v=7';
		return '<span class="library-view-icon library-view-icon-mask library-view-icon-treasure" aria-hidden="true" style="-webkit-mask-image:url(' . esc_url( $shovel_url ) . ');mask-image:url(' . esc_url( $shovel_url ) . ')"></span>';
	}
	if ( $kind === 'journal' ) {
		$journal_url = plugins_url( 'journal-icon.png', __DIR__ . '/library.php' );
		return '<span class="library-view-icon library-view-icon-mask library-view-icon-journal" aria-hidden="true" style="-webkit-mask-image:url(' . esc_url( $journal_url ) . ');mask-image:url(' . esc_url( $journal_url ) . ')"></span>';
	}
	if ( $kind === 'pinboard' ) {
		$pin_url = plugins_url( 'collage-pin-solid.png', __DIR__ . '/library.php' );
		return '<span class="library-view-icon library-view-icon-mask" aria-hidden="true" style="-webkit-mask-image:url(' . esc_url( $pin_url ) . ');mask-image:url(' . esc_url( $pin_url ) . ')"></span>';
	}
	return '<svg class="library-view-icon library-view-icon-library" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M6.2 2.2h11.6c.9 0 1.6.7 1.6 1.6v16.5c0 .5-.6.8-1 .5L12 16.2 5.6 20.8c-.4.3-1 0-1-.5V3.8c0-.9.7-1.6 1.6-1.6zM6.5 2.45h1.9v1.9H6.5V2.45zm0 3.5h1.9v1.9H6.5V5.95zm0 3.5h1.9v1.9H6.5v-1.9zm0 3.5h1.9v1.9H6.5v-1.9zm0 3.5h1.9v1.9H6.5v-1.9zM15.6 2.45h1.9v1.9h-1.9V2.45zm0 3.5h1.9v1.9h-1.9V5.95zm0 3.5h1.9v1.9h-1.9v-1.9zm0 3.5h1.9v1.9h-1.9v-1.9zm0 3.5h1.9v1.9h-1.9v-1.9z"/></svg>';
}
}

if ( ! function_exists( 'abh_tv_icon_svg' ) ) {
	/**
	 * One 16:9 TV drawing for the Next Up glyph and the header preview.
	 * viewBox 24×24: screen 20×11.25 at (2,4.5), T-stand below.
	 * The 22px glyph uses stroke 1.7; the 64px header preview passes a
	 * thinner stroke so the hairline stays the same visual weight.
	 *
	 * @param array $args {
	 *     @type string $class       SVG class list.
	 *     @type int    $width       width attr; omitted when $sized is false.
	 *     @type int    $height      height attr; omitted when $sized is false.
	 *     @type bool   $sized       Whether to emit width/height. Default true.
	 *     @type bool   $screen_fill Inner fill rect for the active glyph.
	 *     @type float  $stroke      Stroke in viewBox units. Default 1.7.
	 * }
	 */
	function abh_tv_icon_svg( $args = array() ) {
		$cls    = isset( $args['class'] ) ? (string) $args['class'] : 'abh-library-action-svg abh-queue-svg';
		$w      = isset( $args['width'] ) ? (int) $args['width'] : 22;
		$h      = isset( $args['height'] ) ? (int) $args['height'] : 22;
		$stroke = isset( $args['stroke'] ) ? (float) $args['stroke'] : 1.7;
		if ( $stroke <= 0 ) {
			$stroke = 1.7;
		}
		$fmt = static function ( $n ) {
			$s = rtrim( rtrim( number_format( (float) $n, 3, '.', '' ), '0' ), '.' );
			return $s === '' || $s === '-' ? '0' : $s;
		};
		$sw    = $fmt( $stroke );
		$half  = $stroke / 2;
		$size  = ( ! isset( $args['sized'] ) || $args['sized'] ) ? ' width="' . $w . '" height="' . $h . '"' : '';
		$html  = '<svg class="' . esc_attr( $cls ) . '" viewBox="0 0 24 24"' . $size . ' aria-hidden="true" focusable="false">';
		$html .= '<rect class="abh-tv-screen" x="2" y="4.5" width="20" height="11.25" rx="1.6" fill="none" stroke="currentColor" stroke-width="' . esc_attr( $sw ) . '"/>';
		if ( ! empty( $args['screen_fill'] ) ) {
			$html .= '<rect class="abh-icon-fill abh-tv-screen-fill" x="' . esc_attr( $fmt( 2 + $half ) ) . '" y="' . esc_attr( $fmt( 4.5 + $half ) ) . '" width="' . esc_attr( $fmt( 20 - $stroke ) ) . '" height="' . esc_attr( $fmt( 11.25 - $stroke ) ) . '" rx=".75" fill="none"/>';
		}
		$html .= '<path class="abh-tv-stand" d="M12 15.75v2.45M8 19.55h8" fill="none" stroke="currentColor" stroke-width="' . esc_attr( $sw ) . '" stroke-linecap="round"/>';
		$html .= '</svg>';
		return $html;
	}
}

if ( ! function_exists( 'abh_library_action_icon' ) ) {
function abh_library_action_icon( $kind ) {
	$w = 22;
	$h = 22;
	$cls = 'abh-library-action-svg';
	if ( $kind === 'watched' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.1 12.2 10.6 14.7 16 9.3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
	if ( $kind === 'someday' ) {
		$kind = 'bookmark';
	}
	if ( $kind === 'picks' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><rect x="4.2" y="4.2" width="15.6" height="15.6" rx="4" fill="none" stroke="currentColor" stroke-width="1.7" stroke-dasharray="3.2 2.4"/></svg>';
	}
	if ( $kind === 'prompts' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><path d="M4.4 5.2h11.4c.9 0 1.6.7 1.6 1.6v6.2c0 .9-.7 1.6-1.6 1.6H10L6.4 17.6v-3H4.4c-.9 0-1.6-.7-1.6-1.6V6.8c0-.9.7-1.6 1.6-1.6z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M8.2 3.6h11.2c.9 0 1.6.7 1.6 1.6v5.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>';
	}
	if ( $kind === 'conjure' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><path d="M9.5 2l1.2 3.6L14.3 6.8l-3.6 1.2L9.5 11.6 8.3 8 4.7 6.8 8.3 5.6z" fill="currentColor"/><path d="M16 11l.8 2.4 2.4.8-2.4.8-.8 2.4-.8-2.4L13.2 14l2.4-.8z" fill="currentColor"/></svg>';
	}
	if ( $kind === 'queue' ) {
		// Open play ring with a standalone plus in the bottom-right gap.
		return '<svg class="' . $cls . ' abh-queue-svg" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><g transform="translate(12 12) scale(.9) translate(-12 -12)"><path class="abh-queue-ring" d="M14.26 22.64A10.88 10.88 0 1 1 22.64 14.26" fill="none" stroke="currentColor" stroke-width="2.24" stroke-linecap="round"/><path class="abh-icon-play" d="M8.77 7.62v8.66L17.32 12z" fill="currentColor" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path class="abh-queue-plus" d="M19.1 16.2v5.8M16.2 19.1h5.8" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/></g></svg>';
	}
	if ( $kind === 'tv' ) {
		return function_exists( 'abh_tv_icon_svg' ) ? abh_tv_icon_svg() : '';
	}
	if ( $kind === 'streaming' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><rect x="3.2" y="4.6" width="17.6" height="11.6" rx="1.6" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M8 18.6h8" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>';
	}
	if ( $kind === 'eye' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" overflow="visible" aria-hidden="true" focusable="false"><g transform="translate(12 12) scale(1.3) translate(-12 -12)"><path class="abh-icon-fill" d="M2.2 12s4.3-6.5 9.8-6.5S21.8 12 21.8 12 17.5 18.5 12 18.5 2.2 12 2.2 12z" fill="none" stroke="currentColor" stroke-width="1.307" stroke-linejoin="round"/><circle cx="12" cy="12" r="2.5" fill="none" stroke="currentColor" stroke-width="1.307"/></g></svg>';
	}
	if ( $kind === 'eye-shut' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" overflow="visible" aria-hidden="true" focusable="false"><g transform="translate(12 12) scale(1.3) translate(-12 -12)"><path fill="currentColor" d="M2.4 12c2.8-1.15 6-1.75 9.6-1.75s6.8.6 9.6 1.75c-2.8 1.15-6 1.75-9.6 1.75S5.2 13.15 2.4 12z"/></g></svg>';
	}
	if ( $kind === 'bookmark' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" overflow="visible" aria-hidden="true" focusable="false"><g transform="translate(12 12) scale(1.3) translate(-12 -12)"><path class="abh-icon-fill" d="M7.2 4.4h9.6c.5 0 .9.4.9.9V20l-5.7-3.2L6.3 20V5.3c0-.5.4-.9.9-.9z" fill="none" stroke="currentColor" stroke-width="1.307" stroke-linejoin="round"/></g></svg>';
	}
	// Magnifier: same hollow stroke as bookmark / eye, scaled to match those marks.
	if ( $kind === 'search' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" overflow="visible" aria-hidden="true" focusable="false"><g transform="translate(12 12) scale(1.3) translate(-12 -12)"><circle cx="10.5" cy="10.5" r="6.2" fill="none" stroke="currentColor" stroke-width="1.307"/><path fill="none" stroke="currentColor" stroke-width="1.307" stroke-linecap="round" d="m15.2 15.2 4.1 4.1"/></g></svg>';
	}
	if ( $kind === 'heart' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" overflow="visible" aria-hidden="true" focusable="false"><g transform="translate(12 2.12) scale(1.38) translate(-12 -5.7)"><path class="abh-icon-fill" d="M12 20.4S4.6 15.4 4.6 10.2c0-2.5 2-4.5 4.5-4.5 1.5 0 2.8.7 3 1.9.4-1.2 1.6-1.9 3-1.9 2.5 0 4.5 2 4.5 4.5 0 5.2-7.4 10.2-7.4 10.2z" fill="none" stroke="currentColor" stroke-width="1.232" stroke-linejoin="round"/></g></svg>';
	}
	if ( $kind === 'timer' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><circle cx="12" cy="13" r="7.4" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M9 3.2h6M12 3.2v2.4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path d="M12 13V8.8M12 13l3.4 2.3" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
	// ✕ cross: destructive "Clear" / remove.
	if ( $kind === 'clear' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
	}
	// Trash can: remove a watch or note from the journal.
	if ( $kind === 'trash' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><path d="M4.5 7h15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M9.2 7V5.4c0-.8.6-1.4 1.4-1.4h2.8c.8 0 1.4.6 1.4 1.4V7" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M7.2 7l.8 12.2c.1.8.7 1.4 1.5 1.4h5c.8 0 1.4-.6 1.5-1.4L16.8 7" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M10 10.2v6.2M14 10.2v6.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>';
	}
	// Pencil: edit journal entry.
	if ( $kind === 'pencil' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><path d="M17 3a2.85 2.85 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
	// Calendar: add a watch date.
	if ( $kind === 'calendar' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><rect x="4.2" y="5.8" width="15.6" height="14.2" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M8 3.8v4.2M16 3.8v4.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M4.2 10.2h15.6" fill="none" stroke="currentColor" stroke-width="1.7"/></svg>';
	}
	if ( $kind === 'pinboard' || $kind === 'pin' ) {
		$pin_url = plugins_url( 'collage-pin-solid.png', __DIR__ . '/library.php' );
		return '<span class="' . $cls . ' abh-pinboard-glyph" aria-hidden="true" style="-webkit-mask-image:url(' . esc_url( $pin_url ) . ');mask-image:url(' . esc_url( $pin_url ) . ');-webkit-mask-size:contain;mask-size:contain;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;background-color:currentColor;"></span>';
	}
	// Note page: add a journal note.
	if ( $kind === 'note' ) {
		return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><path d="M7 4.2h7.1L18.8 9v10.2c0 .9-.7 1.6-1.6 1.6H7c-.9 0-1.6-.7-1.6-1.6V5.8C5.4 4.9 6.1 4.2 7 4.2z" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M14.1 4.4v4.8h4.7" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M8.4 13h7.2M8.4 16.2h4.8" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>';
	}
	return '<svg class="' . $cls . '" viewBox="0 0 24 24" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false"><rect x="5" y="4.5" width="14" height="15" rx="1.6" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M8 8.2h8M8 11.4h8M8 14.6h5.2" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="m15.4 14.2 3.3 2.1-3.3 2.1z" fill="currentColor"/></svg>';
}
}

if ( ! function_exists( 'abh_icon_tip_html' ) ) {
	function abh_icon_tip_html( $text ) {
		return '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $text ) . '</span>';
	}
}

if ( ! function_exists( 'abh_icon_pressed_attr' ) ) {
	function abh_icon_pressed_attr( $on ) {
		return ' aria-pressed="' . ( $on ? 'true' : 'false' ) . '"';
	}
}

if ( ! function_exists( 'abh_journal_icon_button' ) ) {
	/**
	 * Named toggle: decorative SVG, visible tip hidden from AT, aria-pressed for state.
	 *
	 * @param string $class   Button classes.
	 * @param string $label   Accessible name and tip text.
	 * @param string $icon    Kind for abh_library_action_icon().
	 * @param bool   $pressed Whether the control is on.
	 * @param string $attrs   Extra attributes, already escaped.
	 * @return string
	 */
	function abh_journal_icon_button( $class, $label, $icon, $pressed, $attrs = '' ) {
		if ( $pressed && strpos( $class, 'abh-icon-btn-active' ) === false ) {
			$class .= ' abh-icon-btn-active';
		}
		if ( ! is_user_logged_in() ) {
			if ( strpos( $class, 'abh-login-gate' ) === false ) {
				$class .= ' abh-login-gate';
			}
			if ( strpos( $attrs, 'data-login-title' ) === false ) {
				$attrs .= ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
			}
			$guest_tip = array(
				'bookmark' => __( 'Add to Someday Stack', 'abh' ),
				'queue'    => __( 'Add to Next Up', 'abh' ),
				'tv'       => __( 'Add to Next Up', 'abh' ),
				'eye'      => __( 'Saw it', 'abh' ),
				'heart'    => __( 'Saw it, loved it!', 'abh' ),
			);
			if ( isset( $guest_tip[ $icon ] ) ) {
				$label = $guest_tip[ $icon ];
			}
		}
		// Active icons stay gold and clickable (toggle / leave via Put back).
		if ( strpos( $class, 'abh-icon-btn-locked' ) !== false && strpos( $attrs, 'aria-disabled' ) === false ) {
			$attrs .= ' aria-disabled="true" tabindex="-1"';
		}
		$html  = '<button type="button" class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( $label ) . '"' . abh_icon_pressed_attr( $pressed ) . $attrs . '>';
		$html .= function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( $icon ) : '';
		$html .= abh_icon_tip_html( $label );
		$html .= '</button>';
		return $html;
	}
}

if ( ! function_exists( 'abh_loved_mark_html' ) ) {
	function abh_loved_mark_html( $class = 'abh-loved-mark' ) {
		$icon = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'heart' ) : '';
		return '<span class="' . esc_attr( $class ) . '" title="' . esc_attr__( 'Loved', 'abh' ) . '">'
			. $icon
			. '<span class="screen-reader-text">' . esc_html__( 'Loved', 'abh' ) . '</span></span>';
	}
}

if ( ! function_exists( 'abh_listing_cue_label' ) ) {
	function abh_listing_cue_label( $title ) {
		return sprintf(
			/* translators: %s: film title */
			__( 'Synopsis of %s', 'abh' ),
			$title
		);
	}
}

if ( ! function_exists( 'abh_where_to_watch_label' ) ) {
	function abh_where_to_watch_label( $title ) {
		return sprintf(
			/* translators: %s: film title */
			__( 'Where to watch: %s', 'abh' ),
			$title
		);
}
}

if ( ! function_exists( 'abh_library_view_toggle_html' ) ) {
/**
 * Icon strip that switches Library, Log, and Collection.
 *
 * @param string $current One of watchlist, viewings, collection, missing.
 * @return string
 */
function abh_library_view_toggle_html( $current = 'watchlist' ) {
	$current   = (string) $current;
	$shelf_url = function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'shelf' ) : home_url( '/library/' );
	$view_url  = function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'viewings' ) : add_query_arg( 'view', 'viewings', $shelf_url );
	$html      = '<div class="library-view-toggle" role="navigation" aria-label="Library view">';
	$opts      = array(
		'watchlist' => array( function_exists( 'abh_library_desk_url' ) ? abh_library_desk_url() : $shelf_url, 'Library', 'library' ),
		'viewings'  => array( $view_url, 'Log', 'calendar' ),
	);
	if ( function_exists( 'abh_collection_enabled' ) && abh_collection_enabled() ) {
		if ( function_exists( 'abh_collection_url' ) ) {
			$opts['collection'] = array( abh_collection_url(), 'Collection', 'collection' );
		}
	}
	foreach ( $opts as $key => $opt ) {
		$active = $key === $current;
		$html  .= '<a class="library-view-opt' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( $opt[0] ) . '" aria-label="' . esc_attr( $opt[1] ) . '" data-tooltip="' . esc_attr( $opt[1] ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>' . abh_library_view_icon( $opt[2] ) . '</a>';
	}
	return $html . '</div>';
}
}

if ( ! function_exists( 'abh_library_list_counts' ) ) {
function abh_library_list_counts( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return array(
			'watched'    => 0,
			'unwatched'  => 0,
			'calendar'   => 0,
		);
	}
	$base      = array(
		'user_id'    => $user_id,
		'sort'       => 'recent',
		'count_only' => true,
		'page'       => 1,
	);
	$watched   = abh_library_query( array_merge( $base, array( 'watched' => '1' ) ) );
	$unwatched = abh_library_query( array_merge( $base, array( 'watched' => '0' ) ) );
	return array(
		'watched'    => isset( $watched['total'] ) ? (int) $watched['total'] : 0,
		'unwatched'  => isset( $unwatched['total'] ) ? (int) $unwatched['total'] : 0,
		'calendar'   => function_exists( 'abh_library_past_watched_date_count' ) ? abh_library_past_watched_date_count( $user_id ) : 0,
	);
}
}

if ( ! function_exists( 'abh_library_watch_filter_counts' ) ) {
function abh_library_watch_filter_counts() {
	$empty = array(
		'watched'    => 0,
		'unwatched'  => 0,
		'saved'      => 0,
		'favorites'  => 0,
	);
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return $empty;
	}
	$base = abh_library_query_filters();
	$base['sort']       = 'recent';
	$base['count_only'] = true;
	$base['page']       = 1;
	$base['avail']      = array();
	$watched = abh_library_query( array_merge( $base, array( 'watched' => '1' ) ) );
	$unwatched = abh_library_query( array_merge( $base, array( 'watched' => '0' ) ) );
	$saved = abh_library_query( array_merge( $base, array( 'watched' => 'saved', 'sort' => 'queue' ) ) );
	$favorites = abh_library_query( array_merge( $base, array( 'watched' => 'favorites' ) ) );
	return array(
		'watched'    => isset( $watched['total'] ) ? (int) $watched['total'] : 0,
		'unwatched'  => isset( $unwatched['total'] ) ? (int) $unwatched['total'] : 0,
		'saved'      => isset( $saved['total'] ) ? (int) $saved['total'] : 0,
		'favorites'  => isset( $favorites['total'] ) ? (int) $favorites['total'] : 0,
	);
}
}

if ( ! function_exists( 'abh_library_count_markup' ) ) {
function abh_library_count_markup() {
	return '';
}
}

if ( ! function_exists( 'abh_notes_html_to_plain' ) ) {
/**
 * Keep iframe and link URLs when HTML notes are flattened.
 *
 * Video srcs become their own paragraph so they still embed. Conventional
 * hrefs stay in the sentence so they still linkify.
 *
 * @param string $text Note HTML or plain text.
 * @return string
 */
function abh_notes_html_to_plain( $text ) {
	$text = (string) $text;
	if ( $text === '' || strpos( $text, '<' ) === false ) {
		return $text;
	}
	$text = preg_replace_callback(
		'#<iframe\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1[^>]*(?:/>|>.*?</iframe>)#is',
		function ( $m ) {
			$url = trim( html_entity_decode( (string) $m[2], ENT_QUOTES, 'UTF-8' ) );
			return $url !== '' ? "\n\n" . $url . "\n\n" : '';
		},
		$text
	);
	$text = preg_replace_callback(
		'#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
		function ( $m ) {
			$url   = trim( html_entity_decode( (string) $m[2], ENT_QUOTES, 'UTF-8' ) );
			$label = trim( wp_strip_all_tags( (string) $m[3] ) );
			if ( $url === '' ) {
				return $label;
			}
			if ( $label === '' || strcasecmp( $label, $url ) === 0 ) {
				return $url;
			}
			return $label . ' ' . $url;
		},
		$text
	);
	return $text;
}
}

if ( ! function_exists( 'abh_unwrap_notes' ) ) {
function abh_unwrap_notes( $text ) {
	$text = (string) $text;
	if ( function_exists( 'abh_notes_html_to_plain' ) ) {
		$text = abh_notes_html_to_plain( $text );
	}
	$text = preg_replace( "#<br\\s*/?>#i", "\n", $text );
	$text = preg_replace( "#</p>#i", "\n\n", $text );
	$text = wp_strip_all_tags( $text );
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	$held = array();
	$text = preg_replace_callback(
		'~(https?://[^\s<>"\']+|www\.[^\s<>"\']+)~i',
		function ( $m ) use ( &$held ) {
			$token          = "\x1eABHURL" . count( $held ) . "\x1e";
			$held[ $token ] = $m[1];
			return $token;
		},
		$text
	);
	$text = preg_replace( "/([A-Za-z])\n[ \\t]*([a-z])/", '$1$2', $text );
	$text = preg_replace( "/(?<!\\n)\\n(?!\\n)/", " ", $text );
	$text = preg_replace( "/\\n{3,}/", "\n\n", $text );
	if ( $held ) {
		$text = strtr( $text, $held );
	}
	return trim( $text );
}
}

if ( ! function_exists( 'abh_notes_trim_url_trail' ) ) {
/**
 * Peel sentence punctuation off the end of a matched URL.
 *
 * @param string $url Matched URL candidate.
 * @return array{0:string,1:string} The bare URL, then the trailing run.
 */
function abh_notes_trim_url_trail( $url ) {
	$url   = (string) $url;
	$trail = '';
	while ( $url !== '' && preg_match( '/[.,;:!?)\\]}"\']$/', $url ) ) {
		$trail = substr( $url, -1 ) . $trail;
		$url   = substr( $url, 0, -1 );
	}
	return array( $url, $trail );
}
}

if ( ! function_exists( 'abh_notes_normalize_url' ) ) {
/**
 * Turn a note URL candidate into a safe absolute http(s) address.
 *
 * @param string $url Candidate; a bare "www." host is upgraded to https.
 * @return string Absolute URL, or '' when it is not a public http(s) address.
 */
function abh_notes_normalize_url( $url ) {
	$url = trim( (string) $url );
	if ( $url === '' ) {
		return '';
	}
	if ( stripos( $url, 'www.' ) === 0 ) {
		$url = 'https://' . $url;
	}
	if ( ! preg_match( '~^https?://~i', $url ) ) {
		return '';
	}
	if ( ! function_exists( 'wp_http_validate_url' ) || ! wp_http_validate_url( $url ) ) {
		return '';
	}
	return $url;
}
}

if ( ! function_exists( 'abh_notes_video_embed_src' ) ) {
/**
 * Player source for a supported video URL, without an oEmbed round trip.
 *
 * Handles YouTube (watch, youtu.be, shorts, embed) and Vimeo, and points
 * YouTube at the privacy-friendly youtube-nocookie host.
 *
 * @param string $url Absolute http(s) URL.
 * @return string iframe src, or '' when the URL is not a known video.
 */
function abh_notes_video_embed_src( $url ) {
	$host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	if ( $host === '' ) {
		return '';
	}
	if ( preg_match( '~(^|\.)youtube(-nocookie)?\.com$~', $host ) ) {
		$id = '';
		if ( preg_match( '#^/(?:embed|shorts|v)/([A-Za-z0-9_-]{6,})#', $path, $m ) ) {
			$id = $m[1];
		} elseif ( $query !== '' ) {
			$args = array();
			parse_str( $query, $args );
			if ( isset( $args['v'] ) && preg_match( '/^[A-Za-z0-9_-]{6,}$/', (string) $args['v'] ) ) {
				$id = (string) $args['v'];
			}
		}
		return $id === '' ? '' : 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $id ) . '?rel=0';
	}
	if ( $host === 'youtu.be' ) {
		if ( preg_match( '#^/([A-Za-z0-9_-]{6,})#', $path, $m ) ) {
			return 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $m[1] ) . '?rel=0';
		}
		return '';
	}
	if ( preg_match( '~(^|\.)vimeo\.com$~', $host ) && preg_match( '#/(?:video/)?(\d{6,})#', $path, $m ) ) {
		return 'https://player.vimeo.com/video/' . rawurlencode( $m[1] );
	}
	return '';
}
}

if ( ! function_exists( 'abh_notes_video_provider' ) ) {
/**
 * Friendly provider label for a video URL.
 *
 * @param string $url Absolute http(s) URL.
 * @return string "YouTube", "Vimeo", or ''.
 */
function abh_notes_video_provider( $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( $host === '' ) {
		return '';
	}
	if ( preg_match( '~(^|\.)youtu\.?be(\.com)?$~', $host ) || preg_match( '~(^|\.)youtube(-nocookie)?\.com$~', $host ) ) {
		return 'YouTube';
	}
	if ( preg_match( '~(^|\.)vimeo\.com$~', $host ) ) {
		return 'Vimeo';
	}
	return '';
}
}

if ( ! function_exists( 'abh_notes_video_title' ) ) {
/**
 * Cached video title. Read-only: never makes a request, so page renders stay
 * fast. Titles are warmed at save time by abh_notes_warm_video_titles().
 *
 * @param string $url Video URL.
 * @return string Title, or '' when unknown.
 */
function abh_notes_video_title( $url ) {
	$url = trim( (string) $url );
	if ( $url === '' ) {
		return '';
	}
	$cached = get_transient( 'abh_note_vtitle_' . md5( $url ) );
	return is_string( $cached ) ? $cached : '';
}
}

if ( ! function_exists( 'abh_notes_fetch_video_title' ) ) {
/**
 * Resolve a video title through WordPress oEmbed and cache the answer.
 *
 * @param string $url Video URL.
 * @return string Title, or '' when the provider could not be reached.
 */
function abh_notes_fetch_video_title( $url ) {
	$url = trim( (string) $url );
	if ( $url === '' ) {
		return '';
	}
	$key = 'abh_note_vtitle_' . md5( $url );
	$hit = get_transient( $key );
	if ( is_string( $hit ) ) {
		return $hit;
	}
	$title = '';
	if ( function_exists( '_wp_oembed_get_object' ) ) {
		$data = _wp_oembed_get_object()->get_data( $url, array( 'timeout' => 5 ) );
		if ( is_object( $data ) && isset( $data->title ) ) {
			$title = (string) $data->title;
		}
	}
	$title = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $title ) ) );
	if ( function_exists( 'mb_substr' ) && mb_strlen( $title ) > 120 ) {
		$title = rtrim( mb_substr( $title, 0, 120 ) ) . '…';
	} elseif ( strlen( $title ) > 120 ) {
		$title = rtrim( substr( $title, 0, 120 ) ) . '…';
	}
	// Misses are cached briefly so a busy note does not retry on every save.
	set_transient( $key, $title, $title === '' ? HOUR_IN_SECONDS : 30 * DAY_IN_SECONDS );
	return $title;
}
}

if ( ! function_exists( 'abh_notes_warm_video_titles' ) ) {
/**
 * Resolve titles for the video links inside a note. Called from the save path
 * so the request cost lands on the save, not on somebody loading the entry.
 *
 * @param string $notes Stored notes text.
 * @param int    $limit Maximum lookups per save.
 * @return void
 */
function abh_notes_warm_video_titles( $notes, $limit = 3 ) {
	$text = trim( (string) $notes );
	if ( $text === '' || ! preg_match_all( '~(https?://[^\s<>"\']+)~i', $text, $m ) ) {
		return;
	}
	$limit = max( 1, (int) $limit );
	$done  = 0;
	foreach ( $m[1] as $candidate ) {
		if ( $done >= $limit ) {
			break;
		}
		list( $bare ) = abh_notes_trim_url_trail( $candidate );
		$href         = abh_notes_normalize_url( $bare );
		if ( $href === '' || abh_notes_video_embed_src( $href ) === '' ) {
			continue;
		}
		if ( abh_notes_video_title( $href ) !== '' ) {
			continue;
		}
		abh_notes_fetch_video_title( $href );
		$done++;
	}
}
}

if ( ! function_exists( 'abh_notes_embed_markup' ) ) {
/**
 * Click-to-load player. No third-party request until the visitor presses it.
 *
 * Uses spans so the block stays valid inside the note paragraphs.
 *
 * @param string $embed_src iframe source.
 * @param string $url       Original video URL, for the no-JS fallback link.
 * @param string $label     Link text.
 * @return string
 */
function abh_notes_embed_markup( $embed_src, $url, $label ) {
	$label = $label !== '' ? $label : $url;
	$name  = abh_notes_video_title( $url );
	if ( $name === '' ) {
		$name = abh_notes_video_provider( $url );
	}
	$aria  = $name !== '' ? 'Play video: ' . $name : 'Play video';
	$html  = '<span class="abh-note-embed" data-embed-src="' . esc_url( $embed_src ) . '" data-embed-title="' . esc_attr( $aria ) . '">';
	$html .= '<button type="button" class="abh-note-embed-play" aria-label="' . esc_attr( $aria ) . '">';
	$html .= '<span class="abh-note-embed-icon" aria-hidden="true"></span>';
	$html .= '<span class="abh-note-embed-text">';
	if ( $name !== '' ) {
		$html .= '<span class="abh-note-embed-name">' . esc_html( $name ) . '</span>';
	}
	$html .= '<span class="abh-note-embed-hint">Play video</span>';
	$html .= '</span></button>';
	$html .= '<noscript><a class="abh-note-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $label ) . '</a></noscript>';
	$html .= '</span>';
	return $html;
}
}

if ( ! function_exists( 'abh_notes_linkify' ) ) {
/**
 * Escape note text and turn any URLs into links (and, optionally, players).
 *
 * @param string $text         Plain-text note fragment.
 * @param bool   $allow_embeds Render known video URLs as players.
 * @return string Safe HTML.
 */
function abh_notes_linkify( $text, $allow_embeds = true ) {
	$text = (string) $text;
	if ( $text === '' ) {
		return '';
	}
	$pattern  = '~(https?://[^\s<>"\']+|www\.[^\s<>"\']+)~i';
	$segments = preg_split( $pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $segments ) ) {
		return esc_html( $text );
	}
	$html = '';
	foreach ( $segments as $i => $segment ) {
		if ( $segment === '' ) {
			continue;
		}
		if ( $i % 2 === 0 ) {
			$html .= esc_html( $segment );
			continue;
		}
		list( $bare, $trail ) = abh_notes_trim_url_trail( $segment );
		$href                 = abh_notes_normalize_url( $bare );
		if ( $href === '' ) {
			$html .= esc_html( $segment );
			continue;
		}
		$embed = $allow_embeds ? abh_notes_video_embed_src( $href ) : '';
		if ( $embed !== '' ) {
			$html .= abh_notes_embed_markup( $embed, $href, $bare );
		} else {
			$html .= '<a class="abh-note-link" href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer nofollow">' . esc_html( $bare ) . '</a>';
		}
		$html .= esc_html( $trail );
	}
	return $html;
}
}
if ( ! function_exists( 'abh_format_notes_html' ) ) {
function abh_format_notes_html( $value, $unattached_only = false ) {
	$parsed = function_exists( 'abh_library_parse_journal_notes' )
		? abh_library_parse_journal_notes( $value )
		: array();
	if ( ! $parsed ) {
		return '';
	}
	// Each blank-line separated part is one note row, so they render as
	// sibling paragraphs. (The old "lead + pull quote" pairing was for a
	// single textarea and would fight the repeater.) Watch-slot markers are
	// stripped so a note pinned between dates still reads as the note itself.
	$html = '';
	foreach ( $parsed as $part ) {
		if ( $unattached_only && isset( $part['key'] ) && $part['key'] !== '' ) {
			continue;
		}
		$text = isset( $part['text'] ) ? trim( (string) $part['text'] ) : '';
		if ( $text === '' ) {
			continue;
		}
		$html .= '<p>' . abh_notes_linkify( $text ) . '</p>';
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
		$item = function_exists( 'abh_library_canonical_format_label' )
			? abh_library_canonical_format_label( $item )
			: trim( wp_strip_all_tags( (string) $item ) );
		if ( $item === "" || $item === "other_6" ) {
			continue;
		}
		$html .= '<span class="journal-format-chip">' . esc_html( $item ) . "</span>";
	}
	return $html;
}
}

if ( ! function_exists( 'abh_library_viewing_note_html' ) ) {
function abh_library_viewing_note_html( $text, $comment_id = 0 ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return '';
	}
	$body = function_exists( 'abh_notes_linkify' ) ? abh_notes_linkify( $text ) : esc_html( $text );
	$attr = (int) $comment_id > 0 ? ' data-comment-id="' . esc_attr( (string) (int) $comment_id ) . '"' : '';
	return '<div class="journal-viewing-note"' . $attr . '>' . $body . '</div>';
}
}

if ( ! function_exists( 'abh_library_journal_pencil_html' ) ) {
/**
 * Hover/focus pencil that opens in-place edit on a movie-page journal card.
 *
 * @param string $kind  `watch` or `note`.
 * @param string $label Optional watch summary for the accessible name.
 * @return string
 */
function abh_library_journal_pencil_html( $kind, $label = '' ) {
	if ( $kind === 'note' ) {
		$name = __( 'Edit note', 'abh' );
	} elseif ( $label !== '' ) {
		$name = sprintf( __( 'Edit watch: %s', 'abh' ), $label );
	} else {
		$name = __( 'Edit watch', 'abh' );
	}
	return '<button type="button" class="journal-viewing-pencil" aria-label="' . esc_attr( $name ) . '">' . esc_html__( 'edit', 'abh' ) . '</button>';
}
}

if ( ! function_exists( 'abh_library_journal_note_item_html' ) ) {
/**
 * One journal-view note as a sibling of the watch-date cards.
 *
 * Notes live in the same list as dates so they can be dragged above or below
 * any watch. Dates keep their own order; a note card carries the raw text so
 * a drop can be persisted without opening the editor.
 *
 * @param string $text     Note text.
 * @param bool   $sortable When true, the card gets a dedicated reorder handle.
 * @param bool   $editable When true, a hover pencil opens in-place edit.
 * @param string $format   Optional format tag when this note has no date.
 * @param int    $comment_id Linked public comment, if any.
 * @param bool   $pinned   When true, the note stays on the preceding watch until dragged away.
 * @return string
 */
function abh_library_journal_note_item_html( $text, $sortable = false, $editable = false, $format = '', $comment_id = 0, $pinned = false ) {
	$text = trim( (string) $text );
	if ( $text === '' ) {
		return '';
	}
	$class = 'journal-viewing journal-viewing--note';
	$attrs = ' data-note-text="' . esc_attr( $text ) . '"';
	if ( (int) $comment_id > 0 ) {
		$attrs .= ' data-comment-id="' . esc_attr( (string) (int) $comment_id ) . '"';
	}
	if ( $pinned ) {
		$attrs .= ' data-pinned-to-watch="1"';
	}
	if ( $sortable ) {
		$class .= ' is-sortable';
		$attrs .= ' tabindex="0"';
	}
	$html  = '<li class="' . esc_attr( $class ) . '"' . $attrs . '>';
	if ( $sortable && function_exists( 'abh_library_note_handle_markup' ) ) {
		$html .= abh_library_note_handle_markup();
	}
	if ( $format !== '' ) {
		$html .= '<div class="journal-viewing-format">' . esc_html( $format ) . '</div>';
	}
	$html .= abh_library_viewing_note_html( $text );
	$html .= '<button type="button" class="journal-viewing-note-more" aria-expanded="false" data-more="' . esc_attr__( 'more', 'abh' ) . '" data-less="' . esc_attr__( 'less', 'abh' ) . '">' . esc_html__( 'more', 'abh' ) . '</button>';
	if ( $editable ) {
		$html .= abh_library_journal_pencil_html( 'note' );
	}
	$html .= '</li>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_viewings_markup' ) ) {
function abh_library_viewings_markup( $viewings, $heading = 'Log', $notes = null, $editable = false, $post_id = 0 ) {
	$parsed = ( is_string( $notes ) && function_exists( 'abh_library_parse_journal_notes' ) )
		? abh_library_parse_journal_notes( $notes )
		: array();
	$shown = array();
	if ( ! is_array( $viewings ) ) {
		$viewings = array();
	}
	foreach ( $viewings as $viewing ) {
		$date   = function_exists( 'abh_library_format_watched_at' ) ? abh_library_format_watched_at( isset( $viewing['watched_at'] ) ? $viewing['watched_at'] : '' ) : '';
		$format = isset( $viewing['format'] ) ? trim( (string) $viewing['format'] ) : '';
		if ( $date === '' && $format === '' ) {
			continue;
		}
		$shown[] = array(
			'viewing' => $viewing,
			'date'    => $date,
			'format'  => $format,
		);
	}
	$note_count = 0;
	foreach ( $parsed as $part ) {
		if ( ! empty( $part['text'] ) ) {
			$note_count++;
		}
	}
	if ( ! $shown && $note_count < 1 ) {
		return '';
	}
	$sortable = $note_count > 0;
	$post_id  = (int) $post_id;
	if ( $post_id < 1 && is_singular( 'movie' ) ) {
		$post_id = (int) get_the_ID();
	}
	$note_cid = function ( $text ) use ( $post_id ) {
		return function_exists( 'abh_library_note_linked_comment_id' )
			? abh_library_note_linked_comment_id( $text, $post_id )
			: 0;
	};
	$html     = '<div class="journal-viewings">';
	if ( is_string( $heading ) && $heading !== '' ) {
		$html .= '<strong>' . esc_html( $heading ) . '</strong>';
	}
	$html    .= '<ul class="journal-viewings-list">';
	$emitted  = array();
	foreach ( $parsed as $i => $part ) {
		if ( isset( $part['key'] ) && $part['key'] === '^' && ! empty( $part['text'] ) ) {
			$html       .= abh_library_journal_note_item_html( $part['text'], $sortable, $editable, '', $note_cid( $part['text'] ) );
			$emitted[ $i ] = true;
		}
	}
	$seen_watch = array();
	foreach ( $shown as $item ) {
		$viewing = $item['viewing'];
		$date    = $item['date'];
		$format  = $item['format'];
		$meta    = array();
		if ( $date !== '' ) {
			$meta[] = $date;
		}
		if ( $format !== '' ) {
			$meta[] = $format;
		}
		$base = function_exists( 'abh_library_watch_base' ) ? abh_library_watch_base( $viewing ) : '';
		$occ  = isset( $seen_watch[ $base ] ) ? (int) $seen_watch[ $base ] : 0;
		$seen_watch[ $base ] = $occ + 1;
		$key  = $occ > 0 ? $base . '|' . $occ : $base;
		$li_class = 'journal-viewing';
		if ( $editable ) {
			$li_class .= ' journal-viewing--edit';
		}
		$raw_for_sched = isset( $viewing['watched_at'] ) ? $viewing['watched_at'] : '';
		$created_for_sched = isset( $viewing['created_at'] ) ? $viewing['created_at'] : null;
		$is_scheduled = $date !== '' && function_exists( 'abh_library_viewing_is_schedule' )
			&& abh_library_viewing_is_schedule( $raw_for_sched, $created_for_sched );
		if ( ! $is_scheduled && $date !== '' && function_exists( 'abh_library_watched_at_is_future' )
			&& abh_library_watched_at_is_future( $raw_for_sched ) ) {
			$is_scheduled = true;
		}
		if ( $is_scheduled ) {
			$li_class .= ' is-scheduled';
		}
		if ( $date === '' && $format === '' ) {
			foreach ( $parsed as $i => $part ) {
				if ( isset( $part['key'] ) && $part['key'] === $key && ! empty( $part['text'] ) ) {
					$html         .= abh_library_journal_note_item_html( $part['text'], $sortable, $editable, $format, $note_cid( $part['text'] ) );
					$emitted[ $i ] = true;
				}
			}
			continue;
		}
		$html .= '<li class="' . esc_attr( $li_class ) . '" data-watch-key="' . esc_attr( $key ) . '">';
		if ( $meta ) {
			$raw    = function_exists( 'abh_library_sanitize_watched_at' ) ? abh_library_sanitize_watched_at( isset( $viewing['watched_at'] ) ? $viewing['watched_at'] : '' ) : ( isset( $viewing['watched_at'] ) ? (string) $viewing['watched_at'] : '' );
			$month  = '';
			$day_id = '';
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
				$month  = substr( $raw, 0, 7 );
				$day_id = $raw;
			} elseif ( preg_match( '/^\d{4}-\d{2}$/', $raw ) ) {
				$month = $raw;
			}
			$cal_url = '';
			if ( $date !== '' && $month !== '' && function_exists( 'abh_library_calendar_month_url' ) ) {
				$cal_url = abh_library_calendar_month_url( $month );
				if ( $day_id !== '' ) {
					$cal_url .= '#day-' . rawurlencode( $day_id );
				}
			}
			$meta_class = 'journal-viewing-meta' . ( $is_scheduled ? ' is-scheduled' : '' );
			$html .= '<div class="' . esc_attr( $meta_class ) . '">';
			if ( $date !== '' ) {
				if ( $cal_url !== '' ) {
					$html .= '<a class="journal-viewing-date" href="' . esc_url( $cal_url ) . '">' . esc_html( $date ) . '</a>';
				} else {
					$html .= '<span class="journal-viewing-date">' . esc_html( $date ) . '</span>';
				}
				if ( $format !== '' ) {
					$html .= ' <span class="journal-viewing-format">· ' . esc_html( $format ) . '</span>';
				}
			} else {
				$html .= esc_html( implode( ' · ', $meta ) );
			}
			if ( $is_scheduled ) {
				$html .= ' <span class="journal-scheduled-tag">' . esc_html__( 'Scheduled', 'abh' ) . '</span>';
			}
			$html .= '</div>';
			if ( $editable ) {
				$html .= abh_library_journal_pencil_html( 'watch', implode( ' · ', $meta ) );
			}
		}
		$html .= '</li>';
		foreach ( $parsed as $i => $part ) {
			if ( isset( $part['key'] ) && $part['key'] === $key && ! empty( $part['text'] ) ) {
				$html         .= abh_library_journal_note_item_html( $part['text'], $sortable, $editable, '', $note_cid( $part['text'] ), true );
				$emitted[ $i ] = true;
			}
		}
	}
	foreach ( $parsed as $i => $part ) {
		if ( isset( $emitted[ $i ] ) || empty( $part['text'] ) ) {
			continue;
		}
		$html .= abh_library_journal_note_item_html( $part['text'], $sortable, $editable, '', $note_cid( $part['text'] ) );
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
	if ( is_page( abh_library_pages() ) && abh_library_is_collection_view() && ! abh_library_is_entry() ) {
		$classes[] = "library-collection";
	}
	if ( is_page( abh_library_pages() ) && abh_library_is_missing_view() && ! abh_library_is_entry() ) {
		$classes[] = "library-missing";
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

add_action(
	'template_redirect',
	function () {
		if ( ! function_exists( 'abh_library_is_entry' ) || ! abh_library_is_entry() ) {
			return;
		}
		$id  = get_query_var( 'entry' );
		$url = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( (int) $id ) : '';
		if ( $url === '' ) {
			return;
		}
		wp_safe_redirect( $url, 301 );
		exit;
	},
	1
);

if ( ! function_exists( 'abh_library_movie_url' ) ) {
function abh_library_movie_url( $row_or_id = 0 ) {
	$row = null;
	if ( is_array( $row_or_id ) ) {
		$row = $row_or_id;
	} elseif ( (int) $row_or_id > 0 && is_user_logged_in() && function_exists( 'abh_library_get' ) ) {
		$row = abh_library_get( (int) $row_or_id, get_current_user_id() );
	}
	if ( $row && empty( $row['permalink'] ) && function_exists( 'abh_library_enrich' ) ) {
		$row = abh_library_enrich( $row );
	}
	if ( $row && ! empty( $row['permalink'] ) ) {
		return (string) $row['permalink'];
	}
	if ( $row && function_exists( 'abh_library_movie_display' ) && ( ! empty( $row['tmdb_id'] ) || ! empty( $row['movie_post_id'] ) ) ) {
		$display = abh_library_movie_display(
			isset( $row['tmdb_id'] ) ? $row['tmdb_id'] : '',
			isset( $row['movie_post_id'] ) ? $row['movie_post_id'] : 0
		);
		if ( ! empty( $display['permalink'] ) ) {
			return (string) $display['permalink'];
		}
	}
	return '';
}
}

if ( ! function_exists( 'abh_library_entry_url' ) ) {
function abh_library_entry_url( $id ) {
	$url = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( $id ) : '';
	if ( $url !== '' ) {
		return $url;
	}
	$id = (int) $id;
	$base = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	if ( ! $base ) {
		$base = home_url( '/library/' );
	}
	return trailingslashit( $base ) . 'entry/' . $id . '/';
}
}

/* ── Someday Stack Conjure UI ── */
if ( ! function_exists( 'abh_conjure_locked_preview_moods' ) ) {
function abh_conjure_locked_preview_moods() {
	$ids = array();
	if ( function_exists( 'abh_shelf_guest_home_pack' ) ) {
		$pack = abh_shelf_guest_home_pack();
		foreach ( array( 'items', 'someday', 'saw' ) as $key ) {
			if ( empty( $pack[ $key ] ) || ! is_array( $pack[ $key ] ) ) {
				continue;
			}
			foreach ( $pack[ $key ] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$pid = 0;
				if ( ! empty( $row['movie_post_id'] ) ) {
					$pid = (int) $row['movie_post_id'];
				} elseif ( ! empty( $row['id'] ) ) {
					$pid = (int) $row['id'];
				}
				if ( $pid > 0 ) {
					$ids[ $pid ] = $pid;
				}
			}
		}
	}
	$moods = array();
	if ( $ids && function_exists( 'abh_conjure_stack_moods' ) ) {
		$moods = abh_conjure_stack_moods( array_values( $ids ) );
	}
	$out = array();
	foreach ( (array) $moods as $mood ) {
		$label = is_array( $mood ) && isset( $mood['label'] ) ? trim( (string) $mood['label'] ) : trim( (string) $mood );
		if ( $label === '' ) {
			continue;
		}
		$out[] = $label;
		if ( count( $out ) >= 36 ) {
			break;
		}
	}
	if ( count( $out ) >= 8 ) {
		return $out;
	}
	return array(
		'1970s',
		'Dream',
		'Kids',
		'Tight little picture',
		'New York City',
		'Berlin',
		'Rural',
		'Revenge',
		'Thoughtful',
		'Nomad',
		'Teenage',
		'Feminism',
		'Morality',
		'Money',
		'Revolution',
		'England',
		'London',
		'Germany',
		'Divorce',
		'Artist',
		'Summer that never ends',
		'Witching-hour',
		'Gay Theme',
		'Fortune Teller',
		'Vampire nightclub',
		'Race Against Time',
		'Cat that knows too much',
		'Creatures after midnight',
		'Rise And Fall',
		'Something not from here',
		'Nobody speaks English',
		'Adult Animation',
	);
}
}

if ( ! function_exists( 'abh_conjure_locked_preview_markup' ) ) {
function abh_conjure_locked_preview_markup() {
	$moods = function_exists( 'abh_conjure_locked_preview_moods' ) ? abh_conjure_locked_preview_moods() : array();
	if ( ! $moods ) {
		return '';
	}
	$html  = '<div class="abh-conjure-locked-preview" aria-hidden="true">';
	$html .= '<div class="abh-conjure-pills is-dummy">';
	foreach ( $moods as $i => $label ) {
		$on    = in_array( (int) $i, array( 1, 4, 11 ), true );
		$html .= '<span class="abh-conjure-pill' . ( $on ? ' is-active' : '' ) . '">' . esc_html( $label ) . '</span>';
	}
	$html .= '</div></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_conjure_markup' ) ) {
function abh_library_conjure_markup( $stack_count = 0, $args = array() ) {
	$stack_count = (int) $stack_count;
	$guest       = ! is_user_logged_in();
	$show_shelf  = ! isset( $args['shelf'] ) || ! empty( $args['shelf'] );
	$anchor      = ! empty( $args['anchor'] ) ? ' id="abh-conjure"' : '';
	$someday_url = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1' );
	$avail_default = function_exists( 'abh_conjure_default_avail' ) ? abh_conjure_default_avail() : 'local';
	$has_svcs    = function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
	$services_url = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : add_query_arg( 'services', '1', home_url( '/library/' ) );
	$need          = function_exists( 'abh_conjure_stack_need' ) ? abh_conjure_stack_need() : 10;
	$stack_ready   = function_exists( 'abh_conjure_stack_ready' ) ? abh_conjure_stack_ready( $stack_count ) : ( $stack_count >= $need );
	// The wheel is usable before ten films. Featured tags fill it until Someday takes over.
	$ready         = true;
	$featured_fill = ! $guest && ! $stack_ready;
	$cloud_count   = $stack_count;
	$prog          = function_exists( 'abh_stack_progression' ) ? abh_stack_progression( $stack_count ) : null;
	$home_url      = home_url( '/' );
	$list_counts   = ( ! $guest && function_exists( 'abh_library_list_counts' ) ) ? abh_library_list_counts() : array();
	$saw_count     = isset( $list_counts['watched'] ) ? (int) $list_counts['watched'] : 0;
	$feat_count    = function_exists( 'abh_conjure_featured_post_ids' ) ? count( abh_conjure_featured_post_ids( 200 ) ) : 0;
	$unlocks       = function_exists( 'abh_conjure_unlock_thresholds' ) ? abh_conjure_unlock_thresholds() : array();
	$html          = '<section' . $anchor . ' class="abh-conjure is-awaiting' . ( $featured_fill ? ' is-featured-fill' : '' ) . ( $guest ? ' is-sample' : '' ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '" data-stack="' . esc_attr( (string) $stack_count ) . '" data-need="' . esc_attr( (string) $need ) . '" data-someday="' . esc_url( $someday_url ) . '" data-avail-default="' . esc_attr( $avail_default ) . '" data-has-services="' . ( $has_svcs ? '1' : '0' ) . '" data-services="' . esc_url( $services_url ) . '" data-feat-count="' . esc_attr( (string) $feat_count ) . '" data-saw-count="' . esc_attr( (string) $saw_count ) . '" data-unlocks="' . esc_attr( wp_json_encode( $unlocks ) ) . '"' . ( $prog ? ' data-tier="' . esc_attr( $prog['tier_key'] ) . '"' : '' ) . '>';
	if ( $show_shelf && function_exists( 'abh_shelf_markup' ) ) {
		$html .= '<div class="abh-conjure-shelf">';
		$html .= abh_shelf_markup( 'home' );
		$html .= '</div>';
	}
	$year_min = 1895;
	$year_max = (int) gmdate( 'Y' );
	if ( function_exists( 'abh_conjure_year_span' ) ) {
		$span     = abh_conjure_year_span();
		$year_min = (int) $span[0];
		$year_max = (int) $span[1];
	}
	$stack_n         = (int) $stack_count;
	$src_featured_on = $guest || ! $stack_ready;
	$src_stack_on    = ! $guest && $stack_ready;
	$html .= '<aside class="abh-conjure-rail">';
	$html .= '<div class="abh-conjure-rail-section abh-conjure-includes" role="group" aria-label="' . esc_attr__( 'Draw from', 'abh' ) . '">';
	$html .= '<p class="abh-conjure-rail-label">' . esc_html__( 'Draw from', 'abh' ) . '</p>';
	$srcs = array(
		array(
			'key'   => 'featured',
			'label' => __( 'Featured', 'abh' ),
			'count' => $feat_count,
			'on'    => $src_featured_on,
			'off'   => false,
			'tip'   => '',
		),
		array(
			'key'   => 'stack',
			'label' => __( 'Someday Stack', 'abh' ),
			'count' => $stack_n,
			'on'    => $src_stack_on,
			'off'   => $guest || $stack_n < 1,
			'tip'   => __( 'Save films to your Someday Stack to draw from it', 'abh' ),
		),
		array(
			'key'   => 'seen',
			'label' => __( 'Saw it', 'abh' ),
			'count' => $saw_count,
			'on'    => false,
			'off'   => $guest || $saw_count < 1,
			'tip'   => __( "Log films you've seen to draw from Saw It", 'abh' ),
		),
	);
	foreach ( $srcs as $src ) {
		$cls = 'abh-conjure-include abh-conjure-' . $src['key'];
		if ( $src['on'] ) {
			$cls .= ' is-current';
		}
		if ( $src['off'] ) {
			$cls .= ' is-disabled';
		}
		$html .= '<button type="button" class="' . esc_attr( $cls ) . '" data-include="' . esc_attr( $src['key'] ) . '" aria-pressed="' . ( $src['on'] ? 'true' : 'false' ) . '"' . ( $src['off'] ? ' aria-disabled="true" data-tip="' . esc_attr( $src['tip'] ) . '"' : '' ) . '>';
		$html .= '<span class="abh-conjure-check" aria-hidden="true"></span>';
		$html .= '<span class="abh-conjure-include-label">' . esc_html( $src['label'] ) . '</span>';
		$html .= '<span class="abh-conjure-source-count">' . esc_html( number_format_i18n( (int) $src['count'] ) ) . '</span>';
		$html .= '</button>';
	}
	$html .= '</div>';
	$html .= '<div class="abh-conjure-rail-divider" aria-hidden="true"></div>';
	$html .= '<div class="abh-conjure-rail-section abh-conjure-scope">';
	$html .= '<p class="abh-conjure-rail-label">' . esc_html__( 'Availability', 'abh' ) . '</p>';
	$html .= '<div class="abh-conjure-scope-avail" role="group" aria-label="' . esc_attr__( 'Viewing availability', 'abh' ) . '">';
	$avail_bits = array(
		'mine'  => __( 'My services', 'abh' ),
		'local' => __( 'Streams here', 'abh' ),
		'intl'  => __( 'Streams abroad', 'abh' ),
		'disc'  => __( 'Physical media', 'abh' ),
		'hunt'  => __( 'Buried treasure', 'abh' ),
	);
	$avail_on = ( $avail_default === 'mine' && $has_svcs ) ? 'mine' : 'local';
	$unlock_n = function_exists( 'abh_conjure_source_unlock_count' )
		? abh_conjure_source_unlock_count(
			$stack_n,
			$saw_count,
			array(
				'featured' => $src_featured_on,
				'stack'    => $src_stack_on,
				'seen'     => false,
			)
		)
		: $stack_n;
	foreach ( $avail_bits as $key => $label ) {
		$need     = isset( $unlocks[ $key ] ) ? (int) $unlocks[ $key ] : 0;
		$mine_off = ( $key === 'mine' && ! $has_svcs );
		$gated    = ( $need > 0 && $unlock_n < $need );
		$locked   = $mine_off || $gated;
		$pressed  = ( $key === $avail_on && ! $locked );
		$tip      = '';
		if ( $mine_off ) {
			$tip = __( 'Set up your streaming services in Account', 'abh' );
		} elseif ( $gated && function_exists( 'abh_conjure_unlock_tip' ) ) {
			$tip = abh_conjure_unlock_tip( $need, $unlock_n );
		}
		$html .= '<button type="button" class="abh-conjure-scope-btn' . ( $locked ? ' is-disabled abh-conjure-locked' : '' ) . '" data-avail="' . esc_attr( $key ) . '"' . ( $need ? ' data-unlock="' . esc_attr( (string) $need ) . '"' : '' ) . ' aria-pressed="' . ( $pressed ? 'true' : 'false' ) . '"' . ( $locked ? ' aria-disabled="true"' : '' ) . ( $tip !== '' ? ' data-tip="' . esc_attr( $tip ) . '"' : '' ) . '>';
		$html .= '<span class="abh-conjure-check" aria-hidden="true"></span>';
		$html .= '<span>' . esc_html( $label ) . '</span>';
		$html .= '</button>';
	}
	$html .= '</div>';
	$html .= '<p class="abh-conjure-services-note" hidden>';
	$html .= '<a href="' . esc_url( $services_url ) . '">' . esc_html__( 'Add your streaming services', 'abh' ) . '</a> ';
	$html .= esc_html__( 'to use this filter.', 'abh' );
	$html .= '</p>';
	$html .= '</div>';
	$html .= '<div class="abh-conjure-rail-divider" aria-hidden="true"></div>';
	$html .= '<div class="abh-conjure-rail-section abh-conjure-vibes">';
	$html .= '<p class="abh-conjure-rail-label">' . esc_html__( 'Vibes', 'abh' ) . '</p>';
	$html .= '<p class="abh-conjure-vibe-hint">' . esc_html__( 'Save 50+ films to unlock vibe sliders', 'abh' ) . '</p>';
	$html .= '</div>';
	$html .= '<div class="abh-conjure-rail-divider" aria-hidden="true"></div>';
	$html .= '<details class="abh-conjure-advanced" open>';
	$html .= '<summary class="abh-conjure-advanced-toggle">' . esc_html__( 'Advanced', 'abh' ) . '</summary>';
	$html .= '<div class="abh-conjure-advanced-body">';
	$html .= function_exists( 'abh_conjure_control_open' ) ? abh_conjure_control_open( 'mood', $unlock_n ) : '<div>';
	$html .= '<div class="abh-conjure-sliders">';
	$html .= '<div class="abh-conjure-axis abh-conjure-tone">';
	$html .= '<span class="abh-conjure-axis-label is-start">' . esc_html__( 'Serious', 'abh' ) . '</span>';
	$html .= '<span class="abh-conjure-axis-rail">';
	$html .= '<input type="range" class="abh-conjure-axis-range abh-conjure-tone-range" min="0" max="100" value="50" step="1" aria-label="' . esc_attr__( 'Serious to funny', 'abh' ) . '"' . ( $guest ? ' disabled' : '' ) . ' />';
	$html .= '</span>';
	$html .= '<span class="abh-conjure-axis-label is-end">' . esc_html__( 'Funny', 'abh' ) . '</span>';
	$html .= '</div>';
	$html .= '<div class="abh-conjure-axis abh-conjure-scare">';
	$html .= '<span class="abh-conjure-axis-label is-start">' . esc_html__( 'Not scary at all', 'abh' ) . '</span>';
	$html .= '<span class="abh-conjure-axis-rail">';
	$html .= '<input type="range" class="abh-conjure-axis-range abh-conjure-scare-range" min="0" max="100" value="50" step="1" aria-label="' . esc_attr__( 'Not scary to very scary', 'abh' ) . '"' . ( $guest ? ' disabled' : '' ) . ' />';
	$html .= '</span>';
	$html .= '<span class="abh-conjure-axis-label is-end">' . esc_html__( 'Very scary', 'abh' ) . '</span>';
	$html .= '</div>';
	$html .= '</div></div>';
	$html .= function_exists( 'abh_conjure_control_open' ) ? abh_conjure_control_open( 'years', $unlock_n ) : '<div>';
	$html .= '<div class="abh-conjure-sliders">';
	$html .= '<div class="abh-conjure-axis abh-conjure-years" data-year-min="' . esc_attr( (string) $year_min ) . '" data-year-max="' . esc_attr( (string) $year_max ) . '">';
	$html .= '<span class="abh-conjure-axis-label is-start abh-conjure-year-from-label">' . esc_html( (string) $year_min ) . '</span>';
	$html .= '<span class="abh-conjure-axis-rail abh-conjure-years-rail">';
	$html .= '<input type="range" class="abh-conjure-axis-range abh-conjure-year-from" min="' . esc_attr( (string) $year_min ) . '" max="' . esc_attr( (string) $year_max ) . '" value="' . esc_attr( (string) $year_min ) . '" step="1" aria-label="' . esc_attr__( 'From year', 'abh' ) . '"' . ( $guest ? ' disabled' : '' ) . ' />';
	$html .= '<input type="range" class="abh-conjure-axis-range abh-conjure-year-to" min="' . esc_attr( (string) $year_min ) . '" max="' . esc_attr( (string) $year_max ) . '" value="' . esc_attr( (string) $year_max ) . '" step="1" aria-label="' . esc_attr__( 'To year', 'abh' ) . '"' . ( $guest ? ' disabled' : '' ) . ' />';
	$html .= '</span>';
	$html .= '<span class="abh-conjure-axis-label is-end abh-conjure-year-to-label">' . esc_html( (string) $year_max ) . '</span>';
	$html .= '</div></div></div>';
	$html .= '<button type="button" class="abh-conjure-sliders-reset" hidden aria-label="' . esc_attr__( 'Reset sliders', 'abh' ) . '">' . esc_html__( 'Reset', 'abh' ) . '</button>';
	$html .= '</div></details>';
	$html .= '<p class="abh-conjure-pool-count">' . esc_html__( 'Titles in pool', 'abh' ) . '</p>';
	$html .= '</aside>';
	$html .= '<div class="abh-conjure-main">';
	$html .= '<header class="abh-conjure-deskbar">';
	$html .= '<div class="abh-conjure-status">';
	$html .= '<p class="abh-conjure-status-primary"></p>';
	$html .= '</div>';
	$html .= '<button type="button" class="abh-conjure-filters-toggle" aria-pressed="false">' . esc_html__( 'Filters', 'abh' ) . '</button>';
	$html .= '</header>';
	$html .= '<div class="abh-conjure-cloud">';
	$html .= '<div class="abh-conjure-tools">';
	$html .= '<button type="button" class="abh-conjure-random" aria-label="' . esc_attr__( 'Random', 'abh' ) . '" title="' . esc_attr__( 'Random', 'abh' ) . '">';
	$html .= '<svg class="abh-conjure-dice" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="3.5" width="10" height="10" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><rect x="10.5" y="10.5" width="10" height="10" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="6.6" cy="6.6" r="1.1" fill="currentColor"/><circle cx="10.4" cy="10.4" r="1.1" fill="currentColor"/><circle cx="6.6" cy="10.4" r="1.1" fill="currentColor"/><circle cx="14.2" cy="14.2" r="1.1" fill="currentColor"/><circle cx="17.8" cy="17.8" r="1.1" fill="currentColor"/></svg>';
	$html .= '</button>';
	$html .= '<button type="button" class="abh-conjure-clear" aria-label="' . esc_attr__( 'Clear', 'abh' ) . '" title="' . esc_attr__( 'Clear', 'abh' ) . '">';
	$html .= '<svg class="abh-conjure-clear-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="1.8"/><path d="M9.2 9.2l5.6 5.6M14.8 9.2l-5.6 5.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
	$html .= '</button>';
	$html .= '</div>';
	$html .= '<div class="abh-conjure-locked-note" hidden></div>';
	$html .= '<div class="abh-conjure-orbit">';
	$html .= function_exists( 'abh_stack_progression_control_open' ) ? abh_stack_progression_control_open( 'cloud', $cloud_count, 'abh-conjure-cloud-lock' ) : '<div>';
	$html .= '<div class="abh-conjure-filters" aria-label="Vibe pills">';
	$html .= '<div class="abh-conjure-row" data-group="moods"><div class="abh-conjure-pills"></div></div>';
	$html .= '</div></div>';
	$html .= '<div class="abh-conjure-hub">';
	$hub_label = __( 'Hocus Focus', 'abh' );
	$hub_icon  = function_exists( 'abh_conjure_hub_face_markup' ) ? abh_conjure_hub_face_markup( 92 ) : '';
	$html .= '<button type="button" class="abh-conjure-btn" aria-label="' . esc_attr( $hub_label ) . '" title="' . esc_attr( $hub_label ) . '">';
	$html .= $hub_icon;
	$html .= '</button>';
	$html .= '<span class="abh-conjure-hub-flash" aria-hidden="true"></span>';
	$html .= '<div class="abh-conjure-sparkles" aria-hidden="true"></div>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '</div>';
	if ( $guest ) {
		$html .= '<p class="abh-conjure-sample-note">';
		$html .= '<button type="button" class="abh-login-gate" data-login-title="' . esc_attr__( 'Personalized recs', 'abh' ) . '" data-login-copy="' . esc_attr__( 'Join free and Conjure pulls from the films you save.', 'abh' ) . '">';
		$html .= esc_html__( 'Join for personalized recs', 'abh' );
		$html .= '</button></p>';
	}
	$html .= '<div class="abh-conjure-results"></div>';
	$html .= '<footer class="abh-conjure-desk-actions">';
	$html .= '<div class="abh-conjure-nav" hidden></div>';
	$html .= '</footer>';
	$html .= '</div>';
	$html .= '</section>';
	return $html;
}
}

/**
 * How many films the member is holding unwatched. The page prints it as
 * `data-stack` and the modal's panel arrives with the same number, because it
 * is the same section of markup either way.
 */
if ( ! function_exists( 'abh_library_conjure_stack_count' ) ) {
function abh_library_conjure_stack_count() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return 0;
	}
	$count = abh_library_query(
				array(
			'user_id'    => get_current_user_id(),
			'watched'    => 'unwatched',
			'count_only' => true,
		)
	);
	return isset( $count['total'] ) ? (int) $count['total'] : 0;
}
}

if ( ! defined( 'ABH_CONJURE_STACK_NEED' ) ) {
	define( 'ABH_CONJURE_STACK_NEED', 10 );
}

if ( ! function_exists( 'abh_conjure_stack_need' ) ) {
function abh_conjure_stack_need() {
	return max( 1, (int) ABH_CONJURE_STACK_NEED );
}
}

if ( ! function_exists( 'abh_conjure_stack_ready' ) ) {
function abh_conjure_stack_ready( $count = null ) {
	if ( $count === null ) {
		$count = function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0;
	}
	return (int) $count >= abh_conjure_stack_need();
}
}

if ( ! function_exists( 'abh_conjure_unlock_thresholds' ) ) {
/**
 * Conjure modal unlocks. Count is the currently selected Draw-from source.
 *
 * @return array<string,int>
 */
function abh_conjure_unlock_thresholds() {
	return array(
		'intl'  => 10,
		'years' => 10,
		'disc'  => 25,
		'hunt'  => 25,
		'mood'  => 50,
		'nav'   => 5,
	);
}
}

if ( ! function_exists( 'abh_conjure_source_unlock_count' ) ) {
/**
 * @param int|null               $stack   Someday count.
 * @param int|null               $saw     Saw it count.
 * @param array<string,bool>|null $include Featured / stack / seen.
 * @return int
 */
function abh_conjure_source_unlock_count( $stack = null, $saw = null, $include = null ) {
	if ( $stack === null ) {
		$stack = function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0;
	}
	if ( $saw === null ) {
		$counts = function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts() : array();
		$saw    = isset( $counts['watched'] ) ? (int) $counts['watched'] : 0;
	}
	if ( ! is_array( $include ) ) {
		$include = array(
			'featured' => ! isset( $_POST['featured'] ) || (string) wp_unslash( $_POST['featured'] ) !== '0',
			'stack'    => ! isset( $_POST['someday'] ) || (string) wp_unslash( $_POST['someday'] ) !== '0',
			'seen'     => ! empty( $_POST['seen'] ),
		);
	}
	$n = 0;
	if ( ! empty( $include['stack'] ) ) {
		$n += (int) $stack;
	}
	if ( ! empty( $include['seen'] ) ) {
		$n += (int) $saw;
	}
	if ( ! empty( $include['featured'] ) && $n < 1 ) {
		$n += (int) $stack;
	}
	return $n;
}
}

if ( ! function_exists( 'abh_conjure_unlock_allows' ) ) {
function abh_conjure_unlock_allows( $feature, $count = null ) {
	$map  = function_exists( 'abh_conjure_unlock_thresholds' ) ? abh_conjure_unlock_thresholds() : array();
	$need = isset( $map[ $feature ] ) ? (int) $map[ $feature ] : 0;
	if ( $need < 1 ) {
		return true;
	}
	if ( $count === null ) {
		$count = function_exists( 'abh_conjure_source_unlock_count' ) ? abh_conjure_source_unlock_count() : 0;
	}
	return (int) $count >= $need;
}
}

if ( ! function_exists( 'abh_conjure_unlock_tip' ) ) {
function abh_conjure_unlock_tip( $need, $count ) {
	$left = max( 0, (int) $need - (int) $count );
	if ( $left < 1 ) {
		return '';
	}
	return sprintf(
		/* translators: %s: films still needed */
		_n( 'Save %s more film to unlock', 'Save %s more films to unlock', $left, 'abh' ),
		number_format_i18n( $left )
	);
}
}

if ( ! function_exists( 'abh_conjure_control_open' ) ) {
function abh_conjure_control_open( $feature, $count ) {
	$map    = function_exists( 'abh_conjure_unlock_thresholds' ) ? abh_conjure_unlock_thresholds() : array();
	$need   = isset( $map[ $feature ] ) ? (int) $map[ $feature ] : 0;
	$locked = (int) $count < $need;
	$tip    = $locked && function_exists( 'abh_conjure_unlock_tip' ) ? abh_conjure_unlock_tip( $need, $count ) : '';
	$cls    = 'abh-conjure-control' . ( $locked ? ' locked-control' : '' );
	$html   = '<div class="' . esc_attr( $cls ) . '" data-feature="' . esc_attr( $feature ) . '" data-unlock="' . esc_attr( (string) $need ) . '" data-conjure-unlock="1"' . ( $locked ? ' aria-disabled="true"' : '' ) . ( $tip !== '' ? ' data-tip="' . esc_attr( $tip ) . '"' : '' ) . '>';
	$html  .= '<div class="abh-lock-overlay" aria-hidden="true"><span class="abh-lock-label">' . esc_html( $tip ) . '</span></div>';
	return $html;
}
}

if ( ! defined( 'ABH_STACK_RING_MAX' ) ) {
	define( 'ABH_STACK_RING_MAX', 300 );
}

if ( ! function_exists( 'abh_stack_progression_unlock_at' ) ) {
/**
 * Films needed on the Someday Stack before a Conjure feature turns on.
 *
 * @param string $feature conjure|cloud|random|streaming|mood|years|archivist
 * @return int
 */
function abh_stack_progression_unlock_at( $feature ) {
	$map = array(
		'conjure'   => function_exists( 'abh_conjure_stack_need' ) ? abh_conjure_stack_need() : 10,
		'cloud'     => 0,
		'random'    => 25,
		'streaming' => 50,
		'mood'      => 50,
		'years'     => 100,
		'archivist' => 250,
	);
	$feature = sanitize_key( (string) $feature );
	return isset( $map[ $feature ] ) ? (int) $map[ $feature ] : 0;
}
}

if ( ! function_exists( 'abh_stack_progression_tiers' ) ) {
/**
 * Ordered stack tiers. Index 0 is Explorer; later rows are unlock milestones.
 *
 * @return array<int,array<string,mixed>>
 */
function abh_stack_progression_tiers() {
	return array(
		array(
			'at'     => 0,
			'name'   => __( 'Explorer', 'abh' ),
			'key'    => 'explorer',
			'unlock' => '',
		),
		array(
			'at'          => abh_stack_progression_unlock_at( 'conjure' ),
			'name'        => __( 'Curious', 'abh' ),
			'key'         => 'curious',
			'unlock'      => 'conjure',
			'title'       => __( 'Someday Stack', 'abh' ),
			'toast_title' => __( '✦ Now from your Someday Stack', 'abh' ),
			'toast_desc'  => __( 'Featured films step aside', 'abh' ),
			'teaser'      => __( 'your Someday Stack', 'abh' ),
		),
		array(
			'at'          => abh_stack_progression_unlock_at( 'random' ),
			'name'        => __( 'Collector', 'abh' ),
			'key'         => 'collector',
			'unlock'      => 'random',
			'title'       => __( 'Random', 'abh' ),
			'toast_title' => __( '✦ Random', 'abh' ),
			'toast_desc'  => __( 'Roll a random hand', 'abh' ),
			'teaser'      => __( 'random', 'abh' ),
		),
		array(
			'at'          => abh_stack_progression_unlock_at( 'streaming' ),
			'name'        => __( 'Cinephile', 'abh' ),
			'key'         => 'cinephile',
			'unlock'      => 'streaming',
			'title'       => __( 'Filters & sliders', 'abh' ),
			'toast_title' => __( '✦ Filters & sliders', 'abh' ),
			'toast_desc'  => __( 'Availability, tone, and scare', 'abh' ),
			'teaser'      => __( 'filters and sliders', 'abh' ),
		),
		array(
			'at'          => abh_stack_progression_unlock_at( 'years' ),
			'name'        => __( 'Connoisseur', 'abh' ),
			'key'         => 'connoisseur',
			'unlock'      => 'years',
			'title'       => __( 'Date range', 'abh' ),
			'toast_title' => __( '✦ Date range', 'abh' ),
			'toast_desc'  => __( 'Dial in decade', 'abh' ),
			'teaser'      => __( 'date range', 'abh' ),
		),
		array(
			'at'          => abh_stack_progression_unlock_at( 'archivist' ),
			'name'        => __( 'Archivist', 'abh' ),
			'key'         => 'archivist',
			'unlock'      => 'archivist',
			'title'       => __( 'Archivist mode', 'abh' ),
			'toast_title' => __( '✦ Archivist mode', 'abh' ),
			'toast_desc'  => __( 'Deep-cut discovery', 'abh' ),
			'teaser'      => __( 'archivist mode', 'abh' ),
		),
	);
}
}

if ( ! function_exists( 'abh_stack_progression' ) ) {
/**
 * Current Someday Stack tier, next milestone, ring fill, and unlock flags.
 *
 * @param int $count Films on the unwatched stack.
 * @return array<string,mixed>
 */
function abh_stack_progression( $count = 0 ) {
	$count    = max( 0, (int) $count );
	$tiers    = abh_stack_progression_tiers();
	$current  = $tiers[0];
	$index    = 0;
	foreach ( $tiers as $i => $tier ) {
		if ( $count >= (int) $tier['at'] ) {
			$current = $tier;
			$index   = (int) $i;
		}
	}
	$next = null;
	foreach ( $tiers as $tier ) {
		if ( (int) $tier['at'] > $count ) {
			$next = $tier;
			break;
		}
	}
	$remaining = $next ? ( (int) $next['at'] - $count ) : 0;
	$ring_max  = max( 1, (int) ABH_STACK_RING_MAX );
	$ring      = min( 1, $count / $ring_max );
	$unlocks   = array(
		'conjure'   => $count >= abh_stack_progression_unlock_at( 'conjure' ),
		'cloud'     => $count >= abh_stack_progression_unlock_at( 'cloud' ),
		'random'    => $count >= abh_stack_progression_unlock_at( 'random' ),
		'streaming' => $count >= abh_stack_progression_unlock_at( 'streaming' ),
		'mood'      => $count >= abh_stack_progression_unlock_at( 'mood' ),
		'years'     => $count >= abh_stack_progression_unlock_at( 'years' ),
		'archivist' => $count >= abh_stack_progression_unlock_at( 'archivist' ),
	);
	if ( $next ) {
		$teaser = sprintf(
			/* translators: 1: films still needed, 2: next unlock */
			__( '%1$s more to %2$s', 'abh' ),
			number_format_i18n( $remaining ),
			$next['teaser']
		);
		$teaser_html = '<strong>' . esc_html( number_format_i18n( $remaining ) ) . '</strong> ' . esc_html(
			sprintf(
				/* translators: %s: next unlock */
				__( 'more to %s', 'abh' ),
				$next['teaser']
			)
		);
	} else {
		$teaser      = __( 'All features unlocked', 'abh' );
		$teaser_html = esc_html( $teaser );
	}
	if ( $unlocks['conjure'] ) {
		$tooltip = __( 'Hocus Focus', 'abh' );
	} else {
		$tooltip = sprintf(
			/* translators: %s: films still needed to unlock Conjure */
			__( 'Add %s more to unlock Hocus Focus', 'abh' ),
			number_format_i18n( max( 1, $remaining ) )
		);
	}
	$conjure_need = abh_stack_progression_unlock_at( 'conjure' );
	if ( $count < $conjure_need ) {
		$conjure_ring = $conjure_need > 0 ? min( 1, $count / $conjure_need ) : 0;
	} elseif ( $next ) {
		$span         = max( 1, (int) $next['at'] - $conjure_need );
		$conjure_ring = min( 1, ( $count - $conjure_need ) / $span );
	} else {
		$conjure_ring = 1;
	}
	return array(
		'count'        => $count,
		'tier'         => $index,
		'tier_name'    => $current['name'],
		'tier_key'     => $current['key'],
		'next'         => $next,
		'remaining'    => $remaining,
		'ring'         => $ring,
		'conjure_ring' => $conjure_ring,
		'unlocks'      => $unlocks,
		'teaser'       => $teaser,
		'teaser_html'  => $teaser_html,
		'tooltip'      => $tooltip,
		'ring_max'     => $ring_max,
	);
}
}

if ( ! function_exists( 'abh_stack_progression_allows' ) ) {
/**
 * Whether a Conjure feature is unlocked for this stack size.
 *
 * @param string   $feature conjure|cloud|random|streaming|mood|years|archivist
 * @param int|null $count   Stack count, or null to read the current member.
 * @return bool
 */
function abh_stack_progression_allows( $feature, $count = null ) {
	if ( $count === null ) {
		$count = function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0;
	}
	$prog    = abh_stack_progression( $count );
	$feature = sanitize_key( (string) $feature );
	return ! empty( $prog['unlocks'][ $feature ] );
}
}

if ( ! function_exists( 'abh_stack_progression_ring_markup' ) ) {
/**
 * SVG progress ring. Stack header is 72×72 (r=30); Conjure dock is 42×42 (r=19).
 *
 * @param int    $count Films on the stack.
 * @param string $kind  stack|conjure
 * @return string
 */
function abh_stack_progression_ring_markup( $count, $kind = 'stack' ) {
	$count = max( 0, (int) $count );
	$prog  = abh_stack_progression( $count );
	if ( $kind === 'conjure' ) {
		$size       = 48;
		$r          = 22;
		$cx         = 24;
		$progress   = (float) $prog['ring'];
		$svg_class  = 'abh-conjure-ring-mini abh-stack-ring-svg';
		$track_cls  = 'abh-stack-ring-track';
		$fill_class = 'abh-stack-ring-fill';
	} elseif ( $kind === 'nav' ) {
		$size       = 28;
		$r          = 12;
		$cx         = 14;
		$progress   = (float) $prog['ring'];
		$svg_class  = 'abh-stack-ring-svg';
		$track_cls  = 'abh-stack-ring-track';
		$fill_class = 'abh-stack-ring-fill';
	} else {
		$size       = 72;
		$r          = 30;
		$cx         = 36;
		$progress   = (float) $prog['ring'];
		$svg_class  = 'abh-stack-ring-svg';
		$track_cls  = 'abh-stack-ring-track';
		$fill_class = 'abh-stack-ring-fill';
	}
	$circ   = 2 * M_PI * $r;
	$offset = $circ * ( 1 - $progress );
	$html   = '<svg class="' . esc_attr( $svg_class ) . '" viewBox="0 0 ' . (int) $size . ' ' . (int) $size . '" width="' . (int) $size . '" height="' . (int) $size . '" aria-hidden="true" focusable="false">';
	$html  .= '<circle class="' . esc_attr( $track_cls ) . '" cx="' . esc_attr( (string) $cx ) . '" cy="' . esc_attr( (string) $cx ) . '" r="' . esc_attr( (string) $r ) . '" />';
	$html  .= '<circle class="' . esc_attr( $fill_class ) . '" cx="' . esc_attr( (string) $cx ) . '" cy="' . esc_attr( (string) $cx ) . '" r="' . esc_attr( (string) $r ) . '" style="stroke-dasharray:' . esc_attr( (string) $circ ) . ';stroke-dashoffset:' . esc_attr( (string) $offset ) . '" />';
	$html  .= '</svg>';
	return $html;
}
}

if ( ! function_exists( 'abh_stack_progression_lock_overlay' ) ) {
function abh_stack_progression_lock_overlay( $need, $count ) {
	$left = max( 0, (int) $need - (int) $count );
	$html  = '<div class="abh-lock-overlay" aria-hidden="true">';
	$html .= '<span class="abh-lock-label">';
	$html .= esc_html(
		sprintf(
			/* translators: %s: films still needed on Someday Stack */
			__( 'Add %s more to Someday Stack', 'abh' ),
			number_format_i18n( $left )
		)
	);
	$html .= '</span></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_stack_progression_control_open' ) ) {
function abh_stack_progression_control_open( $feature, $count, $extra_class = '' ) {
	$need   = abh_stack_progression_unlock_at( $feature );
	$locked = (int) $count < $need;
	$cls    = 'abh-conjure-control' . ( $extra_class !== '' ? ' ' . $extra_class : '' ) . ( $locked ? ' locked-control' : '' );
	$html   = '<div class="' . esc_attr( $cls ) . '" data-feature="' . esc_attr( $feature ) . '" data-unlock="' . esc_attr( (string) $need ) . '"' . ( $locked ? ' aria-disabled="true"' : '' ) . '>';
	$html  .= abh_stack_progression_lock_overlay( $need, $count );
	return $html;
}
}

if ( ! function_exists( 'abh_stack_progression_js_config' ) ) {
function abh_stack_progression_js_config() {
	$milestones = array();
	foreach ( abh_stack_progression_tiers() as $tier ) {
		if ( (int) $tier['at'] < 1 ) {
			continue;
		}
		$milestones[] = array(
			'at'    => (int) $tier['at'],
			'key'   => $tier['unlock'],
			'name'  => $tier['name'],
			'title' => isset( $tier['toast_title'] ) ? $tier['toast_title'] : $tier['title'],
			'desc'  => isset( $tier['toast_desc'] ) ? $tier['toast_desc'] : '',
			'teaser'=> $tier['teaser'],
		);
	}
	$tiers = array();
	foreach ( abh_stack_progression_tiers() as $tier ) {
		$tiers[] = array(
			'at'   => (int) $tier['at'],
			'name' => $tier['name'],
			'key'  => $tier['key'],
		);
	}
	return array(
		'need'        => abh_stack_progression_unlock_at( 'conjure' ),
		'ringMax'     => (int) ABH_STACK_RING_MAX,
		'unlocks'     => array(
			'cloud'     => abh_stack_progression_unlock_at( 'cloud' ),
			'random'    => abh_stack_progression_unlock_at( 'random' ),
			'streaming' => abh_stack_progression_unlock_at( 'streaming' ),
			'mood'      => abh_stack_progression_unlock_at( 'mood' ),
			'years'     => abh_stack_progression_unlock_at( 'years' ),
			'archivist' => abh_stack_progression_unlock_at( 'archivist' ),
		),
		'tiers'       => $tiers,
		'milestones'  => $milestones,
		'allUnlocked' => __( 'All features unlocked', 'abh' ),
		'readyTip'    => __( 'Hocus Focus', 'abh' ),
		'lockedTip'   => __( 'Add %s more to unlock Hocus Focus', 'abh' ),
		'moreFilms'   => __( 'Add %s more to Someday Stack', 'abh' ),
	);
}
}

if ( ! function_exists( 'abh_stack_progression_css' ) ) {
function abh_stack_progression_css() {
	return <<<'CSS'
:root{
	--abh-gold:#F4C15A;
	--abh-gold-glow:rgba(244,193,90,.35);
	--abh-ring-track:rgba(255,255,255,.08);
	--abh-locked:#3a4f5e;
	--abh-fg:#e2e8f0;
	--abh-fg-muted:#7a8f9e;
	--abh-surface-raised:#22374a;
}
.abh-conjure-stack-progress{
	display:flex;
	align-items:center;
	justify-content:center;
	gap:20px;
	width:min(520px,94%);
	margin:8px auto 6px;
	padding:8px 12px 4px;
	box-sizing:border-box;
	text-align:left;
	text-decoration:none;
	color:inherit;
	cursor:pointer;
}
a.abh-conjure-stack-progress:hover .abh-stack-title,
a.abh-conjure-stack-progress:focus-visible .abh-stack-title{
	color:var(--abh-gold);
}
a.abh-conjure-stack-progress:focus-visible{
	outline:2px solid var(--abh-gold);
	outline-offset:6px;
	border-radius:10px;
}
.abh-conjure-stack-progress-hero,
.abh-conjure-stack-progress-pips,
.abh-conjure-stack-progress-copy{display:none!important;}
.abh-stack-ring{
	position:relative;
	width:72px;
	height:72px;
	flex:0 0 72px;
}
.abh-stack-ring-svg{
	width:100%;
	height:100%;
	transform:rotate(-90deg);
	display:block;
}
.abh-stack-ring-track{
	fill:none;
	stroke:var(--abh-ring-track);
	stroke-width:4;
}
.abh-stack-ring-fill{
	fill:none;
	stroke:var(--abh-gold);
	stroke-width:4;
	stroke-linecap:round;
	transition:stroke-dashoffset .6s cubic-bezier(.34,1.56,.64,1);
	filter:drop-shadow(0 0 4px var(--abh-gold-glow));
}
.abh-stack-ring-center{
	position:absolute;
	inset:0;
	display:flex;
	align-items:center;
	justify-content:center;
}
.abh-stack-ring-count,
.abh-conjure-stack-progress-count{
	font-family:"JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,monospace;
	font-size:22px;
	font-weight:600;
	line-height:1;
	color:var(--abh-fg);
	font-variant-numeric:tabular-nums;
	transition:transform .15s ease,color .15s ease,font-size .15s ease;
}
.abh-stack-ring-count[data-digits="4"]{font-size:16px;letter-spacing:-.04em;}
.abh-stack-ring-count[data-digits="5"]{font-size:13px;letter-spacing:-.06em;}
.abh-stack-ring-count[data-digits="6"]{font-size:11px;letter-spacing:-.08em;}
a.abh-conjure-stack-progress:hover .abh-stack-ring-count,
a.abh-conjure-stack-progress:hover .abh-conjure-stack-progress-count,
a.abh-conjure-stack-progress:focus-visible .abh-stack-ring-count,
a.abh-conjure-stack-progress:focus-visible .abh-conjure-stack-progress-count,
a.abh-conjure-stack-progress.is-current .abh-stack-ring-count,
a.abh-conjure-stack-progress.is-current .abh-conjure-stack-progress-count{
	color:var(--abh-gold);
}
.abh-stack-ring-count.is-bump{
	color:var(--abh-gold);
	animation:abh-stack-count-bump .55s cubic-bezier(.22,1.35,.32,1);
}
@keyframes abh-stack-count-bump{
	0%{transform:scale(1);}
	28%{transform:scale(1.38);}
	100%{transform:scale(1);}
}
.abh-conjure-stack-progress.is-pop .abh-stack-ring{
	animation:abh-stack-ring-pop .6s cubic-bezier(.22,1.35,.32,1);
}
@keyframes abh-stack-ring-pop{
	0%{transform:scale(1);filter:drop-shadow(0 0 0 transparent);}
	32%{transform:scale(1.2);filter:drop-shadow(0 0 12px rgba(244,193,90,.9));}
	100%{transform:scale(1);filter:drop-shadow(0 0 0 transparent);}
}
.abh-stack-info{display:flex;flex-direction:column;gap:2px;min-width:0;}
.abh-stack-title{font-size:18px;font-weight:700;color:var(--abh-fg);line-height:1.2;}
.abh-stack-tier{
	font-family:"JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,monospace;
	font-size:11px;
	letter-spacing:1px;
	text-transform:uppercase;
	color:var(--abh-gold);
}
.abh-stack-next{font-size:12px;color:var(--abh-fg-muted);}
.abh-stack-next strong{color:var(--abh-gold);font-weight:600;}
.abh-stack-tick-flash{
	position:absolute;
	inset:0;
	border-radius:50%;
	border:2px solid var(--abh-gold);
	opacity:0;
	pointer-events:none;
}
.abh-stack-tick-flash.is-fire{animation:abh-stack-tick-ring .7s ease-out forwards;}
@keyframes abh-stack-tick-ring{
	0%{transform:scale(1);opacity:1;box-shadow:0 0 0 0 rgba(244,193,90,.7);}
	100%{transform:scale(1.7);opacity:0;box-shadow:0 0 18px 6px rgba(244,193,90,0);}
}
.abh-header-loop-nav .abh-conjure-stack-progress{
	display:inline-flex;
	align-items:center;
	justify-content:flex-start;
	width:auto;
	max-width:none;
	margin:0;
	padding:0;
	gap:.42rem;
	text-decoration:none;
	color:inherit;
}
.abh-header-loop-nav .abh-stack-ring{
	width:28px;
	height:28px;
	flex:0 0 28px;
}
.abh-header-loop-nav .abh-stack-ring-track,
.abh-header-loop-nav .abh-stack-ring-fill{stroke-width:2.5;}
.abh-header-loop-nav .abh-stack-ring-count,
.abh-header-loop-nav .abh-conjure-stack-progress-count{
	font-size:9px;
	font-weight:600;
}
.abh-header-loop-nav .abh-stack-ring-count[data-digits="4"]{font-size:7px;letter-spacing:-.05em;}
.abh-header-loop-nav .abh-stack-ring-count[data-digits="5"],
.abh-header-loop-nav .abh-stack-ring-count[data-digits="6"]{font-size:6px;letter-spacing:-.08em;}
.abh-header-loop-nav .abh-stack-tier,
.abh-header-loop-nav .abh-stack-next{display:none;}
.abh-header-loop-nav .abh-stack-title{
	font-family:"DM Sans",system-ui,sans-serif;
	font-size:.78rem;
	font-weight:600;
	letter-spacing:0;
	text-transform:none;
	color:inherit;
	line-height:1;
}
.abh-header-loop-nav a.abh-conjure-stack-progress:focus-visible{
	outline:2px solid var(--abh-gold);
	outline-offset:3px;
	border-radius:999px;
}
.header-library-invite-stack{
	flex:0 0 auto;
	display:flex;
	align-items:center;
	align-self:center;
	gap:8px;
}
.header-library-invite .abh-conjure-stack-progress{
	width:auto;
	max-width:none;
	margin:0;
	padding:0;
	gap:8px;
	justify-content:flex-start;
	flex:0 0 auto;
}
.header-library-invite .abh-conjure-stack-progress .abh-stack-info{
	display:none !important;
}
.header-library-invite .abh-stack-title{display:none;}
.header-library-invite .abh-stack-tier{
	display:block;
	font-size:10px;
	font-weight:700;
	letter-spacing:.14em;
	line-height:1.2;
	color:var(--abh-gold);
	white-space:nowrap;
}
.header-library-invite .abh-stack-next{
	display:block;
	font-size:12px;
	font-weight:500;
	line-height:1.25;
	color:var(--abh-fg-muted);
	white-space:nowrap;
	overflow:hidden;
	text-overflow:ellipsis;
}
.header-library-invite .abh-stack-next strong{
	display:inline;
	font-size:inherit;
	line-height:inherit;
	color:var(--abh-gold);
	font-weight:700;
}
html[data-abh-theme="dark"] .header-library-invite .abh-stack-tier{color:#F4C15A!important;}
html[data-abh-theme="dark"] .header-library-invite .abh-stack-next{color:#9fb2bd!important;}
html[data-abh-theme="dark"] .header-library-invite .abh-stack-next strong{color:#F4C15A!important;}
.header-library-invite .abh-stack-ring{
	width:var(--abh-invite-chip,52px);
	height:var(--abh-invite-chip,52px);
	flex:0 0 var(--abh-invite-chip,52px);
	border-radius:50%;
	box-shadow:inset 0 0 0 2px #C98C28;
}
.header-library-invite .abh-stack-ring-svg{
	display:none;
}
.header-library-invite .abh-stack-ring-count,
.header-library-invite .abh-conjure-stack-progress-count{font-size:14px;}
.header-library-invite .abh-stack-ring-count[data-digits="4"]{font-size:11px;letter-spacing:-.05em;}
.header-library-invite .abh-stack-ring-count[data-digits="5"]{font-size:9px;letter-spacing:-.07em;}
.header-library-invite .abh-stack-ring-count[data-digits="6"]{font-size:8px;letter-spacing:-.08em;}
.header-library-invite a.abh-conjure-stack-progress:focus-visible{
	outline:2px solid var(--abh-gold);
	outline-offset:3px;
	border-radius:999px;
}
#abh-conjure-dock .abh-conjure-dock-open{overflow:visible;}
.abh-conjure-ring-track{fill:none;stroke:var(--abh-ring-track);stroke-width:2.5;}
.abh-conjure-ring-fill{
	fill:none;
	stroke:var(--abh-gold);
	stroke-width:2.5;
	stroke-linecap:round;
	transition:stroke-dashoffset .6s cubic-bezier(.34,1.56,.64,1);
}
#abh-conjure-dock.is-locked .abh-conjure-dock-open{cursor:default;}
#abh-conjure-dock .abh-conjure-dock-tooltip{
	position:absolute;
	top:calc(100% + 8px);
	bottom:auto;
	right:auto;
	left:50%;
	transform:translateX(-50%);
	background:var(--abh-surface-raised);
	border:1px solid rgba(255,255,255,.1);
	border-radius:8px;
	padding:8px 12px;
	white-space:nowrap;
	font-size:12px;
	color:var(--abh-fg-muted);
	opacity:0;
	visibility:hidden;
	pointer-events:none;
	transition:opacity .2s;
	z-index:30;
	box-shadow:0 8px 20px rgba(0,0,0,.45);
}
#abh-conjure-dock .abh-conjure-dock-open:hover .abh-conjure-dock-tooltip,
#abh-conjure-dock .abh-conjure-dock-open:focus-visible .abh-conjure-dock-tooltip{opacity:1;visibility:visible;}
.abh-conjure-control{position:relative;isolation:isolate;margin:0 0 10px;overflow:visible;transition:opacity .35s ease,filter .35s ease;}
.abh-conjure-control .abh-conjure-scope{margin-bottom:0;}
.abh-conjure.is-locked .abh-conjure-cloud-lock{display:none;}
.abh-conjure-cloud-lock.locked-control{display:none!important;}
.abh-conjure-control.locked-control{cursor:default;}
.abh-conjure-control.locked-control > :not(.abh-lock-overlay){
  opacity:.35;
  filter:grayscale(.5);
  pointer-events:none;
}
.abh-conjure:not(.is-locked):not(.is-revealed):has(.abh-conjure-cloud-lock.locked-control) .abh-conjure-cloud{
	display:flex;
	flex-direction:column;
	align-items:center;
	justify-content:center;
	gap:20px;
}
.abh-conjure:not(.is-locked):not(.is-revealed):has(.abh-conjure-cloud-lock.locked-control) .abh-conjure-orbit{
	width:92px!important;
	height:92px!important;
	min-height:92px;
	margin:0 auto;
}
.abh-lock-overlay{
	position:absolute;
	inset:-4px;
	border:1.5px dashed rgba(244,193,90,.55);
	border-radius:10px;
	display:flex;
	align-items:center;
	justify-content:center;
	z-index:12;
	pointer-events:none;
	cursor:default;
	opacity:0;
	background:rgba(15,26,34,.72);
	transition:opacity .2s,background .2s;
}
.abh-conjure-control:not(.locked-control) .abh-lock-overlay{display:none;}
.abh-conjure-control.locked-control .abh-lock-overlay{opacity:1;pointer-events:auto;}
.abh-lock-label{
	float:none;
	display:inline-block;
	max-width:12.5rem;
	font-family:"JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,monospace;
	font-size:11px;
	font-weight:700;
	letter-spacing:.08em;
	text-transform:uppercase;
	text-align:center;
	line-height:1.3;
	color:#F4C15A;
	background:#22374a;
	padding:6px 12px;
	border-radius:4px;
	white-space:normal;
	box-shadow:0 4px 16px rgba(0,0,0,.45);
}
html[data-abh-theme="dark"] .abh-lock-label{color:#F4C15A!important;}
.abh-conjure-orbit{position:relative;}
.abh-conjure-cloud-lock{
	position:absolute;
	inset:0;
	z-index:1;
	margin:0;
	pointer-events:none;
}
@media (max-width:720px){
.abh-conjure:not(.is-locked):not(.is-revealed) .abh-conjure-cloud-lock{
	position:static;
	inset:auto;
	width:100%;
	z-index:auto;
}
}
.abh-conjure-cloud-lock .abh-conjure-filters,
.abh-conjure-cloud-lock .abh-conjure-pill{pointer-events:auto;}
.abh-conjure-cloud-lock.locked-control,
.abh-conjure-cloud-lock.locked-control .abh-conjure-pill{pointer-events:none;}
.abh-conjure-cloud-lock .abh-lock-overlay{pointer-events:all;}
.abh-conjure-hub{z-index:5;}
.abh-stack-toast{
	position:fixed;
	top:calc(env(safe-area-inset-top,0px) + 16px);
	left:50%;
	transform:translateX(-50%) translateY(-100px);
	background:var(--abh-surface-raised);
	border:1px solid var(--abh-gold);
	border-radius:12px;
	padding:12px 20px;
	text-align:center;
	z-index:100080;
	pointer-events:none;
	opacity:0;
	transition:transform .5s cubic-bezier(.34,1.56,.64,1),opacity .4s;
	box-shadow:0 8px 32px rgba(0,0,0,.5),0 0 24px var(--abh-gold-glow);
}
.abh-stack-toast.is-show{transform:translateX(-50%) translateY(0);opacity:1;}
.abh-stack-toast-title{
	font-family:"JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,monospace;
	font-size:12px;
	font-weight:600;
	color:var(--abh-gold);
	letter-spacing:1px;
	text-transform:uppercase;
}
.abh-stack-toast-desc{font-family:"DM Sans",system-ui,sans-serif;font-size:12px;color:var(--abh-fg);margin-top:2px;}
.abh-stack-particle{
	position:fixed;
	border-radius:50%;
	background:var(--abh-gold);
	pointer-events:none;
	z-index:100079;
}
@media screen and (max-width:768px){
	.abh-conjure-stack-progress{gap:14px;padding:4px 8px 2px;}
	.abh-stack-ring{width:64px;height:64px;flex-basis:64px;}
	.abh-stack-ring-count,.abh-conjure-stack-progress-count{font-size:18px;}
	.abh-stack-ring-count[data-digits="4"]{font-size:14px;letter-spacing:-.04em;}
	.abh-stack-ring-count[data-digits="5"]{font-size:11px;letter-spacing:-.06em;}
	.abh-stack-ring-count[data-digits="6"]{font-size:9px;letter-spacing:-.08em;}
	.abh-stack-title{font-size:16px;}
	.abh-header-loop-nav .abh-conjure-stack-progress{padding:0;gap:.42rem;width:auto;margin:0;}
	.abh-header-loop-nav .abh-stack-ring{width:40px;height:40px;flex-basis:40px;}
	.abh-header-loop-nav .abh-stack-ring-count,
	.abh-header-loop-nav .abh-conjure-stack-progress-count{font-size:12px;}
	.abh-header-loop-nav .abh-stack-ring-count[data-digits="4"]{font-size:10px;letter-spacing:-.04em;}
	.abh-header-loop-nav .abh-stack-ring-count[data-digits="5"],
	.abh-header-loop-nav .abh-stack-ring-count[data-digits="6"]{font-size:9px;letter-spacing:-.06em;}
	.header-library-invite .abh-conjure-stack-progress{padding:0;gap:0;}
	.header-library-invite .abh-conjure-stack-progress .abh-stack-info{display:none;}
	.header-library-invite .abh-stack-ring-count,
	.header-library-invite .abh-conjure-stack-progress-count{font-size:13px;}
	.header-library-invite .abh-stack-ring-count[data-digits="4"]{font-size:11px;letter-spacing:-.04em;}
	.header-library-invite .abh-stack-ring-count[data-digits="5"],
	.header-library-invite .abh-stack-ring-count[data-digits="6"]{font-size:10px;letter-spacing:-.06em;}
	#abh-conjure-dock .abh-conjure-dock-wrap{width:var(--abh-invite-chip,44px);height:var(--abh-invite-chip,44px);flex-basis:var(--abh-invite-chip,44px);}
	#abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex-basis:auto;}
}
@media (prefers-reduced-motion:reduce){
	.abh-stack-ring-fill,.abh-conjure-ring-fill{transition:none;}
	.abh-stack-ring-count,.abh-conjure-stack-progress-count{transition:none;}
	.abh-stack-ring-count.is-bump,
	.abh-conjure-stack-progress.is-pop .abh-stack-ring{animation:none;}
	.abh-stack-tick-flash.is-fire{animation:none;}
	.abh-stack-toast{transition:opacity .2s;}
}
CSS;
}
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_style(
			'abh-stack-progression-fonts',
			'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=DM+Sans:wght@400;500;600;700&display=swap',
			array(),
			null
		);
		wp_register_style( 'abh-stack-progression', false, array(), '1.3' );
		wp_enqueue_style( 'abh-stack-progression' );
		wp_add_inline_style( 'abh-stack-progression', abh_stack_progression_css() );
	},
	19
);

add_action(
	'wp_footer',
	function () {
		if ( ! is_user_logged_in() || is_admin() ) {
			return;
		}
		$config = function_exists( 'abh_stack_progression_js_config' ) ? abh_stack_progression_js_config() : array();
		echo '<div class="abh-stack-toast" id="abh-stack-toast" role="status" aria-live="polite"><div class="abh-stack-toast-title"></div><div class="abh-stack-toast-desc"></div></div>';
		echo '<script id="abh-stack-progression-js">';
		echo 'window.abhStackProgression=' . wp_json_encode( $config ) . ';';
		?>
(function () {
  var cfg = window.abhStackProgression || {};
  var milestones = cfg.milestones || [];
  var tiers = cfg.tiers || [];
  var need = parseInt(cfg.need, 10) || 10;
  var ringMax = parseInt(cfg.ringMax, 10) || 300;
  var toastTO = null;
  var lastCount = null;

  function reduceMotion() {
    return !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  }
  function formatN(n) {
    try { return n.toLocaleString(); } catch (err) { return String(n); }
  }
  function ringDigits(n) {
    var len = String(Math.max(0, parseInt(n, 10) || 0)).length;
    return Math.min(6, Math.max(1, len));
  }
  function paintRingCount(el, n) {
    if (!el) return;
    el.textContent = String(Math.max(0, parseInt(n, 10) || 0));
    el.setAttribute("data-digits", String(ringDigits(n)));
  }
  function readCount() {
    var bar = document.querySelector(".abh-conjure-stack-progress");
    if (bar) {
      var n = parseInt(bar.getAttribute("data-count") || "", 10);
      if (!isNaN(n)) return n;
    }
    var dock = document.getElementById("abh-conjure-dock");
    if (dock) {
      var d = parseInt(dock.getAttribute("data-stack") || "", 10);
      if (!isNaN(d)) return d;
    }
    var wrap = document.querySelector(".abh-conjure");
    if (wrap) {
      var s = parseInt(wrap.getAttribute("data-stack") || "", 10);
      if (!isNaN(s)) return s;
    }
    return 0;
  }
  function getTier(count) {
    var t = tiers[0] || { at: 0, name: "Explorer", key: "explorer" };
    for (var i = 0; i < tiers.length; i++) {
      if (count >= tiers[i].at) t = tiers[i];
    }
    return t;
  }
  function getNext(count) {
    for (var i = 0; i < milestones.length; i++) {
      if (count < milestones[i].at) return milestones[i];
    }
    return null;
  }
  function setRing(el, progress) {
    if (!el) return;
    var r = parseFloat(el.getAttribute("r") || "0");
    if (!r) return;
    var circ = 2 * Math.PI * r;
    var p = Math.max(0, Math.min(1, progress));
    el.style.strokeDasharray = String(circ);
    el.style.strokeDashoffset = String(circ * (1 - p));
  }
  function conjureFill(count) {
    if (count < need) return need > 0 ? Math.min(1, count / need) : 0;
    var next = getNext(count);
    if (next) return Math.min(1, (count - need) / Math.max(1, next.at - need));
    return 1;
  }
  function teaserHtml(count) {
    var next = getNext(count);
    if (!next) return cfg.allUnlocked || "All features unlocked";
    return "<strong>" + formatN(next.at - count) + "</strong> more to " + next.teaser;
  }
  function teaserText(count) {
    var next = getNext(count);
    if (!next) return cfg.allUnlocked || "All features unlocked";
    return formatN(next.at - count) + " more to " + next.teaser;
  }
  function tooltipText(count) {
    if (count >= need) return cfg.readyTip || "Hocus Focus";
    var left = Math.max(1, need - count);
    var tpl = cfg.lockedTip || "Add %s more to unlock Hocus Focus";
    return tpl.replace("%s", formatN(left));
  }
  function lockLabel(needAt, count) {
    var left = Math.max(0, needAt - count);
    var tpl = cfg.moreFilms || "Add %s more to Someday Stack";
    return tpl.replace("%s", formatN(left));
  }
  function showToast(title, desc) {
    var toast = document.getElementById("abh-stack-toast");
    if (!toast) return;
    var tEl = toast.querySelector(".abh-stack-toast-title");
    var dEl = toast.querySelector(".abh-stack-toast-desc");
    if (tEl) tEl.textContent = title || "";
    if (dEl) dEl.textContent = desc || "";
    if (toastTO) clearTimeout(toastTO);
    toast.classList.add("is-show");
    toastTO = setTimeout(function () { toast.classList.remove("is-show"); }, 2800);
  }
  function burstFrom(el) {
    if (!el || reduceMotion() || typeof el.getBoundingClientRect !== "function") return;
    var rect = el.getBoundingClientRect();
    var cx = rect.left + rect.width / 2;
    var cy = rect.top + rect.height / 2;
    var n = 18 + Math.floor(Math.random() * 6);
    for (var i = 0; i < n; i++) {
      var p = document.createElement("div");
      p.className = "abh-stack-particle";
      var angle = (i / n) * Math.PI * 2 + (Math.random() - 0.5) * 0.5;
      var dist = 32 + Math.random() * 56;
      var size = 3 + Math.random() * 6;
      p.style.cssText = "width:" + size + "px;height:" + size + "px;left:" + cx + "px;top:" + cy + "px";
      document.body.appendChild(p);
      (function (particle, ang, d) {
        if (particle.animate) {
          particle.animate(
            [
              { transform: "translate(0,0) scale(1)", opacity: 1 },
              { transform: "translate(" + (Math.cos(ang) * d) + "px," + (Math.sin(ang) * d) + "px) scale(0)", opacity: 0 }
            ],
            { duration: 500 + Math.random() * 400, easing: "ease-out" }
          ).onfinish = function () { if (particle.parentNode) particle.parentNode.removeChild(particle); };
        } else if (particle.parentNode) {
          particle.parentNode.removeChild(particle);
        }
      })(p, angle, dist);
    }
  }
  function flashRing(bar) {
    var flash = bar && bar.querySelector(".abh-stack-tick-flash");
    if (!flash || reduceMotion()) return;
    flash.classList.remove("is-fire");
    void flash.offsetWidth;
    flash.classList.add("is-fire");
  }
  function bumpCount(bar) {
    var num = bar && bar.querySelector(".abh-conjure-stack-progress-count");
    if (!num || reduceMotion()) return;
    num.classList.remove("is-bump");
    void num.offsetWidth;
    num.classList.add("is-bump");
    setTimeout(function () { num.classList.remove("is-bump"); }, 560);
  }
  function paintLocks(count) {
    var groups = document.querySelectorAll(".abh-conjure-control[data-unlock]");
    Array.prototype.forEach.call(groups, function (group) {
      if (group.getAttribute("data-conjure-unlock") === "1") return;
      var at = parseInt(group.getAttribute("data-unlock") || "0", 10) || 0;
      var locked = count < at;
      group.classList.toggle("locked-control", locked);
      if (locked) group.setAttribute("aria-disabled", "true");
      else group.removeAttribute("aria-disabled");
      Array.prototype.forEach.call(group.querySelectorAll("input, button"), function (el) {
        el.disabled = locked;
      });
      var label = group.querySelector(".abh-lock-label");
      if (label && locked) label.textContent = lockLabel(at, count);
    });
  }
  function paint(count, opts) {
    opts = opts || {};
    count = parseInt(count, 10);
    if (isNaN(count) || count < 0) return;
    var prev = lastCount;
    if (prev === null) prev = readCount();
    var animate = !!opts.animate && prev !== null && count !== prev;
    var gained = animate && count > prev;
    var tier = getTier(count);
    var bars = document.querySelectorAll(".abh-conjure-stack-progress");
    Array.prototype.forEach.call(bars, function (bar) {
      bar.setAttribute("data-count", String(count));
      bar.setAttribute("data-tier", tier.key || "");
      var lab = "Someday Stack, " + formatN(count) + " films. " + teaserText(count);
      bar.setAttribute("aria-label", lab);
      bar.setAttribute("title", lab);
      bar.classList.toggle("is-ready", count >= need);
      var num = bar.querySelector(".abh-conjure-stack-progress-count");
      if (num) paintRingCount(num, count);
      var name = bar.querySelector(".abh-stack-tier");
      if (name) name.textContent = tier.name || "";
      var nextEl = bar.querySelector(".abh-stack-next");
      if (nextEl) nextEl.innerHTML = teaserHtml(count);
      if (gained) {
        bumpCount(bar);
        flashRing(bar);
      }
    });
    var fill = Math.min(count / ringMax, 1);
    Array.prototype.forEach.call(document.querySelectorAll(".abh-stack-ring-fill"), function (el) {
      setRing(el, fill);
    });
    Array.prototype.forEach.call(document.querySelectorAll(".abh-conjure-ring-fill"), function (el) {
      setRing(el, conjureFill(count));
    });
    var dock = document.getElementById("abh-conjure-dock");
    if (dock) {
      var tip = dock.querySelector(".abh-conjure-dock-tooltip");
      var text = cfg.readyTip || "Hocus Focus";
      if (tip) tip.textContent = text;
      var open = dock.querySelector(".abh-conjure-dock-open");
      if (open) {
        open.setAttribute("title", text);
        var tease = teaserText(count);
        open.setAttribute("aria-label", text + (tease ? ". " + tease : ""));
      }
      dock.setAttribute("data-tier", tier.key || "");
      dock.classList.add("is-ready");
      dock.classList.remove("is-locked");
      dock.setAttribute("aria-label", open ? open.getAttribute("aria-label") : text);
      if (gained) bumpCount(dock);
    }
    Array.prototype.forEach.call(document.querySelectorAll(".abh-conjure-lede"), function (lede) {
      var num = lede.querySelector(".abh-conjure-lede-count");
      if (num) num.textContent = formatN(count);
      var noun = lede.querySelector(".abh-conjure-lede-noun");
      if (noun) noun.textContent = count === 1 ? "movie" : "movies";
    });
    Array.prototype.forEach.call(document.querySelectorAll(".abh-conjure"), function (wrap) {
      wrap.setAttribute("data-stack", String(count));
      if (tier.key) wrap.setAttribute("data-tier", tier.key);
    });
    paintLocks(count);
    Array.prototype.forEach.call(document.querySelectorAll(".abh-conjure"), function (wrap) {
      var bound = wrap._abhConjure;
      if (bound && typeof bound.syncFeatures === "function") bound.syncFeatures();
    });
    if (gained) {
      for (var i = 0; i < milestones.length; i++) {
        var m = milestones[i];
        if (prev < m.at && count >= m.at) {
          (function (ms) {
            setTimeout(function () {
              showToast(ms.title, ms.desc);
              if (ms.at === need) {
                var wrapEl = document.querySelector("#abh-conjure-dock .abh-conjure-dock-wrap") || document.getElementById("abh-conjure-dock");
                if (wrapEl) burstFrom(wrapEl);
              }
            }, 250);
          })(m);
        }
      }
    }
    lastCount = count;
  }
  window.abhPaintStackProgression = paint;
  var orig = window.abhSyncConjureStack;
  window.abhSyncConjureStack = function (count) {
    if (typeof orig === "function") orig(count);
    paint(count, { animate: true });
  };
  paint(readCount(), { animate: false });
})();
		<?php
		echo '</script>';
	},
	110
);

if ( ! function_exists( 'abh_conjure_stack_progress_copy' ) ) {
/**
 * Visible copy under the Someday Stack meter.
 *
 * @param int $count Films on the stack.
 * @param int $need  Films needed to unlock Conjure.
 * @return array{hint:string,cue:string}
 */
function abh_conjure_stack_progress_copy( $count, $need = null ) {
	$count = (int) $count;
	$need  = $need === null ? abh_conjure_stack_need() : max( 1, (int) $need );
	$prog  = function_exists( 'abh_stack_progression' ) ? abh_stack_progression( $count ) : null;
	if ( $prog && $prog['teaser'] !== '' ) {
		return array(
			'hint' => $prog['teaser'],
			'cue'  => '',
		);
	}
	if ( $count < $need ) {
		if ( $count < 1 ) {
			return array(
				'hint' => __( 'Save films you want to watch', 'abh' ),
				'cue'  => '',
			);
		}
		$left = $need - $count;
		return array(
			'hint' => sprintf(
				/* translators: %s: films still needed to unlock Conjure */
				__( '%s more to your Someday Stack', 'abh' ),
				number_format_i18n( $left )
			),
			'cue' => '',
		);
	}
	return array(
		'hint' => __( 'Someday Stack', 'abh' ),
		'cue'  => '',
	);
}
}

if ( ! function_exists( 'abh_conjure_stack_progress_label' ) ) {
function abh_conjure_stack_progress_label( $count, $need = null ) {
	$count = (int) $count;
	$need  = $need === null ? abh_conjure_stack_need() : max( 1, (int) $need );
	$copy  = abh_conjure_stack_progress_copy( $count, $need );
	if ( $copy['cue'] !== '' ) {
		return sprintf(
			/* translators: 1: films saved, 2: conjure call to action */
			__( 'Someday Stack, %1$s films. %2$s', 'abh' ),
			number_format_i18n( $count ),
			$copy['cue']
		);
	}
	if ( $count < $need ) {
		return sprintf(
			/* translators: 1: films saved, 2: films needed */
			__( '%1$s of %2$s in your Someday Stack', 'abh' ),
			number_format_i18n( $count ),
			number_format_i18n( $need )
		);
	}
	return sprintf(
		/* translators: %s: films saved */
		__( 'Someday Stack, %s films', 'abh' ),
		number_format_i18n( $count )
	);
}
}

if ( ! function_exists( 'abh_stack_count_digits' ) ) {
/**
 * Digit length for ring type size. Caps at 6 so 100000+ shares the smallest type.
 *
 * @param int $count
 * @return int
 */
function abh_stack_count_digits( $count ) {
	$n = strlen( (string) max( 0, (int) $count ) );
	return min( 6, max( 1, $n ) );
}
}

if ( ! function_exists( 'abh_conjure_stack_progress_markup' ) ) {
function abh_conjure_stack_progress_markup( $count = null, $args = array() ) {
	$args  = is_array( $args ) ? $args : array();
	$extra = isset( $args['class'] ) ? trim( (string) $args['class'] ) : '';
	$compact = ! empty( $args['compact'] );
	$ring  = isset( $args['ring'] ) ? sanitize_key( (string) $args['ring'] ) : 'stack';
	if ( $ring === '' ) {
		$ring = 'stack';
	}
	$count = $count === null
		? ( function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0 )
		: (int) $count;
	$need  = abh_conjure_stack_need();
	$ready = $count >= $need;
	$prog  = function_exists( 'abh_stack_progression' ) ? abh_stack_progression( $count ) : array(
		'tier_name'   => '',
		'tier_key'    => '',
		'teaser_html' => '',
	);
	$label   = abh_conjure_stack_progress_label( $count, $need );
	$someday = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1&sort=recent' );
	$cls     = 'abh-conjure-stack-progress' . ( $ready ? ' is-ready' : '' );
	if ( $extra !== '' ) {
		$cls .= ' ' . $extra;
	}
	$on_someday = function_exists( 'abh_library_current_shelf' ) && abh_library_current_shelf() === 'someday';
	if ( $on_someday && strpos( $cls, 'is-current' ) === false ) {
		$cls .= ' is-current';
	}
	$gate    = '';
	$href    = $someday;
	if ( ! is_user_logged_in() ) {
		$cls  .= ' abh-login-gate';
		$href  = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
		$gate  = ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	}
	$html    = '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $href ) . '" data-count="' . esc_attr( (string) $count ) . '" data-need="' . esc_attr( (string) $need ) . '" data-tier="' . esc_attr( (string) $prog['tier_key'] ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"' . ( $on_someday ? ' aria-current="page"' : '' ) . $gate . '>';
	if ( $compact ) {
		$html .= '<span class="header-library-invite-stack-mark">';
		$html .= function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'bookmark' ) : '';
		$html .= '<span class="abh-stack-tick-flash" aria-hidden="true"></span>';
		$html .= '</span>';
		$html .= '<span class="abh-conjure-stack-progress-count abh-stack-ring-count" data-digits="' . esc_attr( (string) abh_stack_count_digits( $count ) ) . '">' . esc_html( (string) $count ) . '</span>';
	} else {
		$html .= '<div class="abh-stack-ring">';
		$html .= function_exists( 'abh_stack_progression_ring_markup' ) ? abh_stack_progression_ring_markup( $count, $ring ) : '';
		$html .= '<span class="abh-stack-tick-flash" aria-hidden="true"></span>';
		$html .= '<div class="abh-stack-ring-center">';
		$html .= '<span class="abh-conjure-stack-progress-count abh-stack-ring-count" data-digits="' . esc_attr( (string) abh_stack_count_digits( $count ) ) . '">' . esc_html( (string) $count ) . '</span>';
		$html .= '</div></div>';
	}
	if ( ! $compact ) {
		$html .= '<div class="abh-stack-info">';
		$html .= '<div class="abh-stack-title">' . esc_html__( 'Someday Stack', 'abh' ) . '</div>';
		$html .= '<div class="abh-stack-tier">' . esc_html( (string) $prog['tier_name'] ) . '</div>';
		$html .= '<div class="abh-stack-next">' . $prog['teaser_html'] . '</div>';
		$html .= '</div>';
	}
	$html   .= '</a>';
	return $html;
}
}

if ( ! function_exists( 'abh_header_saw_it_markup' ) ) {
function abh_header_saw_it_markup() {
	$counts = function_exists( 'abh_library_list_counts' ) && is_user_logged_in() ? abh_library_list_counts() : array( 'watched' => 0 );
	$count  = isset( $counts['watched'] ) ? (int) $counts['watched'] : 0;
	$url    = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
	$on_saw = function_exists( 'abh_library_current_shelf' ) && abh_library_current_shelf() === 'saw';
	$label  = sprintf(
		/* translators: %s: number of watched films */
		_n( 'Saw it, %s film', 'Saw it, %s films', $count, 'abh' ),
		number_format_i18n( $count )
	);
	$cls = 'header-library-invite-sawit' . ( $on_saw ? ' is-current' : '' );
	$gate = '';
	if ( ! is_user_logged_in() ) {
		$cls  .= ' abh-login-gate';
		$url   = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
		$gate  = ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	}
	$digits = function_exists( 'abh_stack_count_digits' ) ? abh_stack_count_digits( $count ) : strlen( (string) max( 0, (int) $count ) );
	$html  = '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '" data-count="' . esc_attr( (string) $count ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"' . ( $on_saw ? ' aria-current="page"' : '' ) . $gate . '>';
	$html .= '<span class="header-library-invite-sawit-count" data-digits="' . esc_attr( (string) $digits ) . '">' . esc_html( (string) $count ) . '</span>';
	$html .= '<span class="header-library-invite-sawit-mark">';
	$html .= function_exists( 'abh_saw_tv_icon_html' ) ? abh_saw_tv_icon_html() : '';
	$html .= '<span class="abh-saw-tick-flash" aria-hidden="true"></span>';
	$html .= '</span>';
	$html .= '</a>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_grid_markup' ) ) {
function abh_library_saved_title_count() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return 0;
	}
	$data = abh_library_query(
		array(
			'user_id'    => get_current_user_id(),
			'count_only' => true,
		)
	);
	return isset( $data['total'] ) ? (int) $data['total'] : 0;
}

function abh_library_first_run_markup() {
	$search = function_exists( 'abh_movie_search_markup' )
		? abh_movie_search_markup(
			array(
				'id'          => 'abh-library-first-run-search',
				'placeholder' => 'Search for a film',
				'combo'       => false,
				'mode'        => 'catalog',
			)
		)
		: '';
	$html   = '<div class="abh-library-first-run library-empty-guide">';
	$html  .= '<p class="abh-library-first-run-lead">Love any of these and your personal picks will appear. The more you love, the better your picks get.</p>';
	if ( function_exists( 'abh_guest_library_preview_markup' ) ) {
		$html .= abh_guest_library_preview_markup();
	}
	if ( $search !== '' ) {
		$html .= '<div class="abh-library-first-run-search">' . $search . '</div>';
	}
	$html .= '<p class="abh-library-first-run-browse"><a href="' . esc_url( home_url( '/' ) ) . '">Or browse what\'s on now</a></p>';
	$html .= '</div>';
	return $html;
}

function abh_library_empty_markup() {
	if ( function_exists( 'abh_library_search_query' ) && abh_library_search_query() !== '' ) {
		return '';
	}
	$member = is_user_logged_in();
	if ( function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter() ) {
		if ( $member ) {
			return '<p class="library-search-empty library-empty-guide">No watched films yet. Open a film and tap Saw it, or Saw it, loved it.</p>';
		}
		return '<p class="library-search-empty library-empty-guide">No watched films yet. Open a film and tap Saw it.</p>';
	}
	if ( function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() ) {
		if ( isset( $_GET['svc'] ) ) {
			$who = function_exists( 'abh_library_someday_svc_name' ) ? abh_library_someday_svc_name( abh_library_stream_svc_id() ) : '';
			if ( $who !== '' ) {
				return '<p class="library-search-empty library-empty-guide">' . esc_html( sprintf( __( 'Nothing in your Someday Stack is listed on %s right now.', 'abh' ), $who ) ) . '</p>';
			}
			return '<p class="library-search-empty library-empty-guide">' . esc_html__( 'Nothing in your Someday Stack is listed on that service right now.', 'abh' ) . '</p>';
		}
		$avail = function_exists( 'abh_library_someday_avail' ) ? abh_library_someday_avail() : array();
		if ( ! is_array( $avail ) ) {
			$avail = function_exists( 'abh_library_someday_avail_parse' ) ? abh_library_someday_avail_parse( $avail ) : array();
		}
		$first_key  = '';
		$first_only = false;
		$first_mine = false;
		if ( isset( $avail[0] ) ) {
			if ( is_string( $avail[0] ) ) {
				$first_key = $avail[0];
			} else {
				$first_key  = isset( $avail[0]['key'] ) ? (string) $avail[0]['key'] : '';
				$first_only = ! empty( $avail[0]['only'] );
				$first_mine = ! empty( $avail[0]['mine'] );
			}
		}
		if ( count( $avail ) > 1 ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack matches those viewing options right now.</p>';
		}
		if ( $first_key === 'local' && $first_mine ) {
			$has_svcs = function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
			if ( ! $has_svcs ) {
				$services_url = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : add_query_arg( 'services', '1', home_url( '/library/' ) );
				return '<p class="library-search-empty library-empty-guide"><a href="' . esc_url( $services_url ) . '">' . esc_html__( 'Add your streaming services', 'abh' ) . '</a> ' . esc_html__( 'to use this filter.', 'abh' ) . '</p>';
			}
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack is listed on your services right now.</p>';
		}
		if ( $first_key === 'local' && $first_only ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack is listed as streaming, renting, or buying only here right now.</p>';
		}
		if ( $first_key === 'local' ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack is listed as streaming, renting, or buying here right now.</p>';
		}
		if ( $first_key === 'intl' && $first_only ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack is listed only abroad right now.</p>';
		}
		if ( $first_key === 'intl' ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack is listed abroad right now.</p>';
		}
		if ( $first_key === 'disc' && $first_only ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack has physical media without streaming right now.</p>';
		}
		if ( $first_key === 'disc' ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your Someday Stack has physical media in the catalog yet.</p>';
		}
		if ( $first_key === 'hunt' ) {
			return '<p class="library-search-empty library-empty-guide">No buried treasure in your Someday Stack. Films with no streaming anywhere and no physical media land here, once they are past their theatrical window.</p>';
		}
		$picks = function_exists( 'abh_taste_page_url' ) ? abh_taste_page_url() : home_url( '/picks/' );
		if ( $member ) {
			$ask = function_exists( 'abh_movie_search_markup' )
				? abh_movie_search_markup(
					array(
						'id'           => 'abh-someday-empty-search',
						'placeholder'  => 'Type a title…',
						'combo'        => false,
						'mode'         => 'catalog',
						'save_library'   => true,
						'save_shelf'     => 'someday',
						'reload_on_save' => true,
					)
				)
				: '';
			$html  = '<div class="library-search-empty library-empty-guide">';
			$html .= '<p>Nothing in the Someday Stack yet. Look up a movie you\'d like to see, or <a href="' . esc_url( $picks ) . '" data-abh-open-picks="1" aria-haspopup="dialog">use Picks</a>.</p>';
			if ( $ask !== '' ) {
				$html .= '<div class="abh-library-first-run-search">' . $ask . '</div>';
			}
			$html .= '</div>';
			return $html;
		}
		return '<p class="library-search-empty library-empty-guide">Nothing saved to watch later. Join free to start a Someday Stack.</p>';
	}
	if ( function_exists( 'abh_library_is_saved_list' ) && abh_library_is_saved_list() ) {
		return '<p class="library-search-empty library-empty-guide">Nothing in Next Up yet.</p>';
	}
	if ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() ) {
		return '<p class="library-search-empty library-empty-guide">Nothing loved yet. Tap the heart on a film to add it here.</p>';
	}
	if ( function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter() ) {
		return '<p class="library-search-empty library-empty-guide">No buried treasure yet. Films with no streaming anywhere and no physical media land here, once they are past their theatrical window.</p>';
	}
	if ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
		$svcs = function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
		if ( $svcs ) {
			return '<p class="library-search-empty library-empty-guide">None of the selected services list films that way here. Click a highlighted service to drop it, or choose All.</p>';
		}
		$keys = function_exists( 'abh_library_stack_stream_filter_keys' ) ? abh_library_stack_stream_filter_keys() : array();
		if ( $keys === array( 'free' ) ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your library is listed as free to stream here right now.</p>';
		}
		if ( $keys === array( 'ads' ) ) {
			return '<p class="library-search-empty library-empty-guide">Nothing in your library is listed as free with ads here right now.</p>';
		}
		return '<p class="library-search-empty library-empty-guide">Nothing in your library is listed as streaming, renting, or buying here right now.</p>';
	}
	$browse = home_url( '/' );
	if ( $member ) {
		return abh_library_first_run_markup();
	}
	return '<p class="library-search-empty library-empty-guide">Nothing in your library yet. <a href="' . esc_url( $browse ) . '">Find a film</a>, then join free to save it.</p>';
}

/**
 * Journal-style overlay: Someday, Next Up, Watched, Loved it.
 *
 * The current shelf's icon is gold; clicking it again drops the film the same
 * way the old corner ✕ did. Next Up is gold while the film is queued.
 *
 * @param array $row Library row.
 * @return string
 */
function abh_library_tile_hover_actions_markup( $row ) {
	if ( ! function_exists( 'abh_library_action_icon' ) ) {
		return '';
	}
	$eid     = (string) (int) ( isset( $row['id'] ) ? $row['id'] : ( isset( $row['entry_id'] ) ? $row['entry_id'] : 0 ) );
	$tmdb    = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : ( isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '' );
	$watched = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) === 1 : ! empty( $row['watched'] );
	$queued  = function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row );
	$loved   = function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row );
	$someday = ! $watched && ! $queued;
	$html    = '<span class="abh-taste-actions">';
	if ( $someday ) {
		$html .= abh_journal_icon_button(
			'abh-icon-btn abh-mystuff-remove',
			__( 'Someday', 'abh' ),
			'bookmark',
			true,
			' data-entry-id="' . esc_attr( $eid ) . '" data-someday="1" data-confirm-delete="1"'
		);
	} else {
		$html .= abh_journal_icon_button(
			'abh-icon-btn abh-mystuff-mark-watch abh-mystuff-to-someday' . ( $watched ? ' abh-icon-btn-locked' : '' ),
			__( 'Someday', 'abh' ),
			'bookmark',
			false,
			' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="0" data-queued="0"'
		);
	}
	$html .= abh_journal_icon_button(
		'abh-icon-btn abh-mystuff-queue',
		__( 'Next Up', 'abh' ),
		'queue',
		$queued,
		' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="' . ( $queued ? '0' : '1' ) . '"' . ( $queued && function_exists( 'abh_library_put_back_data_attr' ) ? abh_library_put_back_data_attr( $row ) : '' )
	);
	$html .= abh_journal_icon_button(
		'abh-icon-btn abh-mystuff-mark-watch abh-mystuff-saw-it',
		__( 'Saw it', 'abh' ),
		'eye',
		$watched,
		' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="' . ( $watched ? '0' : '1' ) . '"' . ( $watched ? ( $queued ? ' data-queued="1"' : ' data-queued="0"' ) : '' )
	);
	$html .= abh_journal_icon_button(
		'abh-icon-btn abh-heart-watched',
		__( 'Saw it, loved it!', 'abh' ),
		'heart',
		$loved,
		' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '"'
	);
	$html .= '</span>';
	return $html;
}

function abh_catalog_library_row_for_tmdb( $tmdb, $user_id = 0 ) {
	if ( ! is_user_logged_in() ) {
		return null;
	}
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $tmdb === '' ) {
		return null;
	}
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! function_exists( 'abh_library_get_by_tmdb' ) ) {
		return null;
	}
	return abh_library_get_by_tmdb( $user_id, $tmdb );
}

function abh_catalog_hover_host_attrs( $tmdb, $user_id = 0 ) {
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $tmdb === '' ) {
		return '';
	}
	$attrs = ' data-tmdb="' . esc_attr( $tmdb ) . '"';
	$row   = abh_catalog_library_row_for_tmdb( $tmdb, $user_id );
	if ( ! $row ) {
		return $attrs;
	}
	$watched = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) === 1 : ! empty( $row['watched'] );
	$queued  = function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row );
	$loved   = function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row );
	$attrs  .= ' data-watched="' . ( $watched ? '1' : '0' ) . '" data-queued="' . ( $queued ? '1' : '0' ) . '" data-loved="' . ( $loved ? '1' : '0' ) . '"';
	return $attrs;
}

/**
 * Someday / Next Up / Watched / Loved overlay for catalog posters (Featured).
 *
 * Logged-in only. In-library films reuse the library-tile buttons so gold
 * state and remove-on-second-click match Someday Stack.
 *
 * @param string $tmdb    TMDB id.
 * @param int    $user_id Optional user.
 * @return string
 */
function abh_catalog_hover_actions_markup( $tmdb, $user_id = 0 ) {
	if ( ! function_exists( 'abh_library_action_icon' ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $tmdb === '' ) {
		return '';
	}
	$row = abh_catalog_library_row_for_tmdb( $tmdb, $user_id );
	if ( $row && function_exists( 'abh_library_tile_hover_actions_markup' ) ) {
		return abh_library_tile_hover_actions_markup( $row );
	}
	$html  = '<span class="abh-taste-actions">';
	$html .= abh_journal_icon_button( 'abh-icon-btn abh-taste-someday', __( 'Someday', 'abh' ), 'bookmark', false, ' data-tmdb="' . esc_attr( $tmdb ) . '"' );
	$html .= abh_journal_icon_button( 'abh-icon-btn abh-mystuff-queue', __( 'Next Up', 'abh' ), 'queue', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="1"' );
	$html .= abh_journal_icon_button( 'abh-icon-btn abh-mystuff-mark-watch', __( 'Saw it', 'abh' ), 'eye', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1"' );
	$html .= abh_journal_icon_button( 'abh-icon-btn abh-heart-watched', __( 'Saw it, loved it!', 'abh' ), 'heart', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '"' );
	$html .= '</span>';
	return $html;
}

/**
 * Picks-style poster chrome: availability, ellipsis, and trailer or synopsis.
 *
 * @param array  $row    Library row.
 * @param string $href   Film URL.
 * @param string $label  Title with year.
 * @param string $preview Synopsis overlay HTML.
 * @return string
 */
function abh_library_tile_poster_chrome_markup( $row, $href, $label, $preview, $args = array() ) {
	$post = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$html = '';
	$avail = '';
	if ( empty( $args['no_avail'] ) && ( $post > 0 || $tmdb !== '' ) && function_exists( 'abh_avail_icons_markup' ) ) {
		$avail = abh_avail_icons_markup( $post, $tmdb, false, false );
	}
	if ( $avail !== '' && $href !== '' ) {
		$watch_label = function_exists( 'abh_where_to_watch_label' ) ? abh_where_to_watch_label( $label ) : $label;
		$html       .= '<a class="abh-taste-avail" href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $watch_label ) . '">' . $avail . '</a>';
	}
	if ( $preview !== '' && $href !== '' ) {
		$cue_label = function_exists( 'abh_listing_cue_label' ) ? abh_listing_cue_label( $label ) : $label;
		$html     .= '<a class="abh-taste-listing-cue" href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $cue_label ) . '"><span aria-hidden="true">&hellip;</span></a>';
	}
	$trailer = isset( $row['trailer'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $row['trailer'] ) : '';
	if ( $trailer === '' && $post > 0 ) {
		$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post, 'cf_trailer_key', true ) );
	}
	if ( $trailer !== '' ) {
		$html .= '<button type="button" class="abh-taste-trailer" data-trailer="' . esc_attr( $trailer ) . '" aria-label="' . esc_attr( sprintf( 'Play trailer: %s', $label ) ) . '">';
		$html .= '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><polygon points="8.2,5.8 18.2,12 8.2,18.2" fill="currentColor"/></svg>';
		$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( __( 'Trailer', 'abh' ) ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Trailer', 'abh' ) . '</span>';
		$html .= '</button>';
	}
	return $html;
}

function abh_css_with_hosts( $hosts, $suffix ) {
	$out = array();
	foreach ( (array) $hosts as $host ) {
		$host = trim( (string) $host );
		if ( $host !== '' ) {
			$out[] = $host . $suffix;
		}
	}
	return implode( ',', $out );
}

/**
 * Hover chrome shared by Someday Stack tiles and Featured posters:
 * journal icons, availability, ellipsis, trailer, synopsis.
 *
 * @param string[] $tiles Tile host selectors (e.g. .movie-tile.has-hover-actions).
 * @return string
 */
function abh_hover_poster_chrome_css( $tiles ) {
	$tiles  = (array) $tiles;
	$t      = function ( $suffix ) use ( $tiles ) {
		return abh_css_with_hosts( $tiles, $suffix );
	};
	$poster = $t( ' .abh-library-tile-poster' );
	$act    = $t( ' .abh-library-tile-poster > .abh-taste-actions' );
	$avail  = $t( ' .abh-library-tile-poster > a.abh-taste-avail' );
	$css    = $t( '' ) . '{z-index:1;}';
	$css   .= $t( ':hover' ) . ',' . $t( ':focus-within' ) . ',' . $t( '.is-poster-peek' ) . '{z-index:8;}';
	$css   .= $poster . '{overflow:visible;position:relative;}';
	$css   .= $act . '{position:absolute!important;left:50%;right:auto;bottom:8px;z-index:8;display:flex!important;flex-direction:row;flex-wrap:nowrap;align-items:center;justify-content:center;gap:2px;box-sizing:border-box;width:max-content!important;max-width:calc(100% - 12px);margin:0!important;padding:3px 7px;border-radius:999px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 6px 18px rgba(0,0,0,.4);translate:-50% 0;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .18s ease,visibility .18s ease;}';
	$css   .= $t( ':hover .abh-library-tile-poster > .abh-taste-actions' ) . ',' . $t( ':focus-within .abh-library-tile-poster > .abh-taste-actions' ) . ',' . $t( '.is-poster-peek .abh-library-tile-poster > .abh-taste-actions' ) . '{opacity:1;visibility:visible;pointer-events:auto;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn' ) . '{float:none;width:36px;height:36px;min-width:36px;padding:0;background:transparent;color:#eef4f8;box-shadow:none;pointer-events:auto;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn:hover' ) . ',' . $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn:focus-visible' ) . ',' . $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn:active' ) . '{background:transparent;color:#F4C15A;transform:scale(1.08);outline:none;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.is-hover-quiet' ) . ',' . $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.is-hover-quiet:hover' ) . '{color:#eef4f8;transform:none;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active' ) . '{background:transparent;color:#F4C15A;opacity:1;cursor:pointer;pointer-events:auto;transform:none;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover' ) . '{color:#FFE08A;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover' ) . ',' . $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible' ) . '{background:transparent;color:#F4C15A;transform:none;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active)' ) . '{opacity:.55;cursor:wait;pointer-events:none;transform:none;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked' ) . ',' . $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked:hover' ) . '{color:#9aa8b3;opacity:.35;transform:none;cursor:default;pointer-events:none;}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn .abh-library-action-svg' ) . '{width:26px;height:26px;flex:0 0 26px;pointer-events:none;filter:drop-shadow(0 1px 2px rgba(0,0,0,.65));}';
	$css   .= '@media (max-width:768px){' . $act . '{width:calc(100% - 12px)!important;max-width:calc(100% - 12px);padding:2px 4px;gap:0;}'
		. $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn' ) . '{width:auto;height:32px;min-width:0;flex:1 1 0;max-width:36px;}'
		. $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn .abh-library-action-svg' ) . '{width:22px;height:22px;flex:0 0 22px;}}';
	$css   .= '@media (hover:none),(pointer:coarse){' . $t( ' .abh-library-tile-poster > .abh-taste-actions' ) . '{opacity:1;visibility:visible;pointer-events:auto;}}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-tip' ) . '{top:auto;bottom:calc(100% + 9px);transform:translate(-50%,4px);}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-tip::before' ) . '{top:100%;bottom:auto;margin:-5px 0 0;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}';
	$css   .= $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn:hover .abh-icon-tip' ) . ',' . $t( ' .abh-library-tile-poster > .abh-taste-actions .abh-icon-btn:focus-visible .abh-icon-tip' ) . '{transform:translate(-50%,0);}';
	$css   .= $avail . '{position:absolute;top:8px;left:8px;z-index:12;display:flex;align-items:center;justify-content:flex-start;width:auto;height:auto;margin:0;padding:4px 6px 4px 4px;border-radius:8px;background:rgba(16,26,32,.55);line-height:0;text-decoration:none;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .18s ease,visibility .18s ease;}';
	$css   .= $t( ':hover .abh-library-tile-poster > a.abh-taste-avail' ) . ',' . $t( ':focus-within .abh-library-tile-poster > a.abh-taste-avail' ) . ',' . $t( ' .abh-library-tile-poster > a.abh-taste-avail:focus-within' ) . ',' . $t( '.is-poster-peek .abh-library-tile-poster > a.abh-taste-avail' ) . '{opacity:1;visibility:visible;pointer-events:auto;}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icons' ) . '{margin:0;gap:.35rem;justify-content:flex-start;}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon' ) . '{width:16px;height:16px;color:#e8eff4;filter:drop-shadow(0 1px 2px rgba(0,0,0,.8));}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:hover' ) . ',' . $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:focus-visible' ) . '{color:#F4C15A;}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon svg' ) . '{width:16px;height:16px;}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon--hunt::before' ) . '{width:16px;height:16px;}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon .abh-icon-tip' ) . '{top:50%;left:calc(100% + 10px);bottom:auto;transform:translate(4px,-50%);}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon .abh-icon-tip::before' ) . '{top:50%;left:0;right:auto;bottom:auto;margin:0 0 0 -5px;transform:translateY(-50%) rotate(45deg);border-right:0;border-bottom:0;border-left:1px solid rgba(244,193,90,.35);border-top:1px solid rgba(244,193,90,.35);}';
	$css   .= $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:hover .abh-icon-tip' ) . ',' . $t( ' .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:focus-visible .abh-icon-tip' ) . '{transform:translate(0,-50%);}';
	$css   .= $t( ' .abh-taste-listing-cue' ) . '{appearance:none;-webkit-appearance:none;position:absolute;top:8px;right:8px;left:auto;z-index:12;display:none;align-items:center;justify-content:center;box-sizing:border-box;min-width:26px;height:26px;margin:0;padding:0 6px 3px;border:0;border-radius:8px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 4px 12px rgba(0,0,0,.35);color:#e8eff4;font:inherit;font-size:1.35rem;font-weight:700;line-height:1;letter-spacing:.08em;text-decoration:none;text-shadow:none;cursor:pointer;}';
	$css   .= $t( ':hover .abh-taste-listing-cue' ) . ',' . $t( ':focus-within .abh-taste-listing-cue' ) . ',' . $t( '.is-poster-peek .abh-taste-listing-cue' ) . '{display:flex;}';
	$css   .= $t( ' .abh-taste-listing-cue:hover' ) . ',' . $t( ' .abh-taste-listing-cue:focus-visible' ) . '{color:#F4C15A;outline:none;}';
	$css   .= $t( ' .abh-taste-trailer' ) . '{appearance:none;position:absolute;left:50%;top:50%;z-index:12;display:flex;align-items:center;justify-content:center;width:42px;height:42px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(30,48,60,.88);color:#e8eff4;transform:translate(-50%,-50%) scale(.92);opacity:0;visibility:hidden;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.4);transition:opacity .14s,transform .14s,visibility .14s,background .2s,color .2s;}';
	$css   .= $t( ' .abh-taste-trailer svg' ) . '{display:block;width:20px;height:20px;margin-left:2px;}';
	$css   .= $t( ':hover .abh-taste-trailer' ) . ',' . $t( ':focus-within .abh-taste-trailer' ) . ',' . $t( '.is-poster-peek .abh-taste-trailer' ) . '{opacity:1;visibility:visible;transform:translate(-50%,-50%) scale(1);}';
	$css   .= $t( ' .abh-taste-trailer:hover' ) . ',' . $t( ' .abh-taste-trailer:focus-visible' ) . '{background:#F4C15A;color:#1a2a35;transform:translate(-50%,-50%) scale(1.08);outline:none;}';
	$css   .= $t( ':not(:has(.abh-taste-trailer)):hover .abh-syn-preview' ) . ',' . $t( ':not(:has(.abh-taste-trailer)):focus-within .abh-syn-preview' ) . '{opacity:1;visibility:visible;}';
	$css   .= $t( ':has(.abh-taste-trailer) .abh-syn-preview' ) . '{opacity:0!important;visibility:hidden!important;}';
	$css   .= $t( ':has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview' ) . ',' . $t( ':has(.abh-taste-trailer):has(.abh-taste-listing-cue:focus-visible) .abh-syn-preview' ) . '{opacity:1!important;visibility:visible!important;}';
	$css   .= $t( ':has(.abh-taste-listing-cue:hover) .abh-taste-trailer' ) . ',' . $t( ':has(.abh-taste-listing-cue:focus-visible) .abh-taste-trailer' ) . '{opacity:0;visibility:hidden;pointer-events:none;}';
	return $css;
}

function abh_catalog_hover_poster_inner_markup( $movie_id, $url, $title, $media_html, $link_class, $tmdb = '' ) {
	$movie_id = (int) $movie_id;
	$tmdb     = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $tmdb === '' && $movie_id > 0 && function_exists( 'abh_tmdb_id_from_movie' ) ) {
		$tmdb = (string) (int) abh_tmdb_id_from_movie( $movie_id );
		if ( $tmdb === '0' ) {
			$tmdb = '';
		}
	}
	$preview = ( function_exists( 'abh_tmdb_overview_preview_html' ) ) ? abh_tmdb_overview_preview_html( $movie_id, $tmdb ) : '';
	$row     = array(
		'id'            => 0,
		'tmdb_id'       => $tmdb,
		'movie_post_id' => $movie_id,
	);
	$have    = function_exists( 'abh_catalog_library_row_for_tmdb' ) ? abh_catalog_library_row_for_tmdb( $tmdb ) : null;
	if ( is_array( $have ) ) {
		$row                  = array_merge( $row, $have );
		$row['movie_post_id'] = $movie_id;
	}
	$chrome  = function_exists( 'abh_library_tile_poster_chrome_markup' ) ? abh_library_tile_poster_chrome_markup( $row, $url, $title, $preview ) : '';
	$actions = function_exists( 'abh_catalog_hover_actions_markup' ) ? abh_catalog_hover_actions_markup( $tmdb ) : '';
	$html    = '<a class="' . esc_attr( $link_class ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $title ) . '">';
	$html   .= $media_html;
	$html   .= $preview;
	$html   .= '</a>';
	$html   .= $chrome;
	$html   .= $actions;
	return $html;
}

function abh_library_tile_markup( $row, $args = array() ) {
	$title = trim( isset( $row['title'] ) ? (string) $row['title'] : '' );
	$year  = trim( isset( $row['year'] ) ? (string) $row['year'] : '' );
		$label = $title !== '' ? $title : 'Movie';
		if ( $title !== '' && $year !== '' ) {
			$label = $title . ' (' . $year . ')';
		}
	$href   = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( $row ) : abh_library_entry_url( $row['id'] );
	if ( $href === '' ) {
		$href = abh_library_entry_url( $row['id'] );
	}
		$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
	$tmdb   = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$tile_n = (int) $row['id'] > 0 ? (int) $row['id'] : (int) $tmdb;
	$tile_w = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : ( ! empty( $row['watched'] ) ? 1 : 0 );
	$tile_q = function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row ) ? 1 : 0;
	$tile_l = function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row ) ? 1 : 0;
	$hover    = ! empty( $args['hover_icons'] );
	$movie_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$preview  = '';
	if ( empty( $args['no_preview'] ) && function_exists( 'abh_tmdb_overview_preview_html' ) ) {
		$preview = abh_tmdb_overview_preview_html( $movie_id, $tmdb );
	}
	$tile_put = ( $tile_q && function_exists( 'abh_library_put_back_data_attr' ) ) ? abh_library_put_back_data_attr( $row ) : '';
	$hold     = $tile_q && ( ! empty( $args['someday'] ) || ! empty( $args['watched_list'] ) );
	$html  = '<div class="movie-tile' . ( $hover ? ' has-hover-actions' : '' ) . ( $hold ? ' is-nextup-hold' : '' ) . '" id="abh-library-' . $tile_n . '" data-entry-id="' . esc_attr( (string) (int) $row['id'] ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-movie-id="' . esc_attr( (string) $movie_id ) . '" data-watched="' . ( $tile_w === 1 ? '1' : '0' ) . '" data-queued="' . esc_attr( (string) $tile_q ) . '" data-loved="' . esc_attr( (string) $tile_l ) . '"' . $tile_put . ( $hold ? ' aria-label="' . esc_attr( $label . ' — In Next up' ) . '"' : '' ) . '">';
	$html .= '<div class="abh-library-tile-poster">';
	$html .= '<a href="' . esc_url( $href ) . '" class="poster-link">';
		if ( $poster !== '' ) {
		$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $label ) . '" loading="lazy" draggable="false" />';
		}
	$html .= $preview;
		$html .= '</a>';
	if ( $hold ) {
		$html .= '<span class="abh-library-tile-nextup" aria-hidden="true">' . esc_html__( 'In Next up', 'abh' ) . '</span>';
	}
	if ( $hover ) {
		$html .= abh_library_tile_poster_chrome_markup( $row, $href, $label, $preview, $args );
		$html .= abh_library_tile_hover_actions_markup( $row );
	}
	if ( ! $hover && ! empty( $args['remove'] ) ) {
		$watched_state = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : ( ! empty( $row['watched'] ) ? 1 : 0 );
		$unqueue       = ! empty( $args['unqueue'] ) && $watched_state === 1;
		$someday       = ! empty( $args['someday'] );
		$unwatch       = ! empty( $args['watched_list'] );
		if ( $someday && function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row ) ) {
			$someday    = false;
			$unqueue    = true;
			$drop_entry = false;
		} else {
			$drop_entry = ( ! empty( $args['unqueue'] ) && $watched_state !== 1 ) || $someday;
		}
		$x_label       = $unqueue ? 'Remove from Next Up' : ( $someday ? 'Remove from Someday Stack' : ( $unwatch ? 'Remove from Saw it' : 'Remove from library' ) );
		if ( $drop_entry ) {
			$x_label = 'Remove from library';
		}
		$html .= '<button type="button" class="abh-mystuff-remove" data-entry-id="' . esc_attr( (string) (int) $row['id'] ) . '"' . ( $unqueue ? ' data-unqueue="1"' : '' ) . ( $someday ? ' data-someday="1"' : '' ) . ( $unwatch ? ' data-unwatch="1"' : '' ) . ( ( $drop_entry || $unwatch ) ? ' data-confirm-delete="1"' : '' ) . ' aria-label="' . esc_attr( $x_label ) . '" title="' . esc_attr( $x_label ) . '">&times;</button>';
	}
	$html .= '</div>';
	$mine_html = '';
	if ( ! empty( $args['mine_offers'] ) && function_exists( 'abh_member_stream_logos_markup' ) ) {
		$mine_html = abh_member_stream_logos_markup( $args['mine_offers'] );
	}
	if ( $mine_html !== '' ) {
		$html .= $mine_html;
	}
		$watched_html = '';
		$watched_raw  = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		if ( $watched_raw !== '' && function_exists( 'abh_library_format_watched_at' ) ) {
			$watched_full    = abh_library_format_watched_at( $watched_raw );
			$watched_compact = abh_library_format_watched_at( $watched_raw, true );
			if ( $watched_full !== '' ) {
				// Future dates already carry "Scheduled:"; don't also say "Watched".
				$tile_prefix   = ( strpos( $watched_full, 'Scheduled: ' ) === 0 ) ? ' - ' : ' - Watched ';
				$watched_html  = '<span class="abh-library-tile-watched">' . $tile_prefix;
				$watched_html .= '<span class="abh-watched-full">' . esc_html( $watched_full ) . '</span>';
				$watched_html .= '<span class="abh-watched-compact">' . esc_html( $watched_compact ) . '</span>';
				$watched_html .= '</span>';
			}
		}
	$actions = '';
	if ( ! empty( $args['mark_watched'] ) ) {
		$eid     = (string) (int) $row['id'];
		$state   = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : ( ! empty( $row['watched'] ) ? 1 : 0 );
		$show_w  = $state !== 1;
		$show_u  = $state !== 0 && ( ! array_key_exists( 'mark_unwatched', $args ) || ! empty( $args['mark_unwatched'] ) );
		$actions .= '<span class="abh-mystuff-watch">';
		$icon_actions = ! empty( $args['avail'] ) || ! empty( $args['icons'] );
		$queued  = function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row );
		$someday = $state === 0 && ! $queued;
		if ( $icon_actions ) {
			/* 🔖 Someday — click again (unwatched) confirms deletion */
			if ( $someday ) {
				$actions .= abh_journal_icon_button(
					'abh-icon-btn abh-mystuff-remove',
					__( 'Someday', 'abh' ),
					'bookmark',
					true,
					' data-entry-id="' . esc_attr( $eid ) . '" data-someday="1" data-confirm-delete="1"'
				);
			} else {
				$actions .= abh_journal_icon_button(
					'abh-icon-btn abh-mystuff-mark-watch abh-mystuff-to-someday' . ( $state === 1 ? ' abh-icon-btn-locked' : '' ),
					__( 'Someday', 'abh' ),
					'bookmark',
					false,
					' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="0" data-queued="0"'
				);
			}
			$actions .= abh_journal_icon_button(
				'abh-icon-btn abh-mystuff-queue',
				__( 'Next Up', 'abh' ),
				'queue',
				$queued,
				' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="' . ( $queued ? '0' : '1' ) . '"' . ( $queued && function_exists( 'abh_library_put_back_data_attr' ) ? abh_library_put_back_data_attr( $row ) : '' )
			);
			$w_on     = $state === 1;
			$actions .= abh_journal_icon_button(
				'abh-icon-btn abh-mystuff-mark-watch abh-mystuff-saw-it',
				__( 'Saw it', 'abh' ),
				'eye',
				$w_on,
				' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="' . ( $w_on ? '0' : '1' ) . '"' . ( $w_on ? ( $queued ? ' data-queued="1"' : ' data-queued="0"' ) : '' ) . ( $someday ? ' data-from-someday="1"' : '' )
			);
			$loved    = function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row );
			$actions .= abh_journal_icon_button(
				'abh-icon-btn abh-heart-watched',
				__( 'Saw it, loved it!', 'abh' ),
				'heart',
				$loved,
				' data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '"'
			);
		} else {
			/* ── Text fallback (non-avail grids) ── */
			if ( $show_w ) {
				$actions .= '<button type="button" class="abh-mystuff-mark-watch" data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1">Saw it</button>';
			}
			if ( ! empty( $args['to_someday'] ) && $state !== 1 ) {
				$actions .= '<button type="button" class="abh-mystuff-mark-watch" data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="0" data-queued="0">Someday Stack</button>';
			}
			if ( ! empty( $args['queue_add'] ) && ! $queued ) {
				$actions .= '<button type="button" class="abh-mystuff-queue" data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '">Next Up</button>';
			}
			if ( $show_u ) {
				$actions .= '<button type="button" class="abh-mystuff-mark-watch" data-entry-id="' . esc_attr( $eid ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="0">Saw it</button>';
			}
		}
		$actions .= '</span>';
	}
		$html .= '<div class="abh-library-tile-meta' . ( $watched_html !== '' ? ' has-watched' : '' ) . '">';
		$html .= '<a class="abh-library-tile-title" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
	if ( ! $hover && empty( $args['avail'] ) && function_exists( 'abh_avail_icons_markup' ) ) {
		$avail_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		$html    .= abh_avail_icons_markup( $avail_id, $tmdb, false );
	}
		$html .= $watched_html;
	if ( empty( $args['avail'] ) ) {
		$html .= $actions;
	}
	$html .= '</div>';
	if ( ! empty( $args['avail'] ) ) {
		$html .= '<div class="abh-library-tile-actions">' . $actions . '</div>';
		$html .= '<div class="abh-library-tile-avail">' . abh_library_tile_avail_markup( $row ) . '</div>';
	}
	$html .= '</div>';
	return $html;
}

function abh_library_tile_avail_markup( $row ) {
	$tmdb  = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$title = trim( isset( $row['title'] ) ? (string) $row['title'] : '' );
	$year  = trim( isset( $row['year'] ) ? (string) $row['year'] : '' );
	$post  = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$offers = function_exists( 'abh_library_offer_keys' ) ? abh_library_offer_keys() : array( 'flatrate', 'disc' );
	$stream = array_values( array_intersect( $offers, array( 'flatrate', 'free', 'ads', 'rent', 'buy' ) ) );
	$html   = '';
	if ( $stream ) {
		$watch = ( $tmdb !== '' && function_exists( 'abh_justwatch_markup' ) )
			? abh_justwatch_markup( $tmdb, $title, $year, false, false, $stream )
			: '';
		$html .= '<div class="abh-library-tile-stream">' . $watch . '</div>';
	}
	if ( in_array( 'disc', $offers, true ) ) {
		$discs = ( $post > 0 && function_exists( 'abh_disc_markup' ) )
			? abh_disc_markup( $post, true )
			: '';
		$html .= $discs !== '' ? $discs : '<section class="abh-discs abh-discs-slot" aria-hidden="true"></section>';
	}
	return $html;
}

function abh_library_grid_markup( $items ) {
	if ( ! $items ) {
		return abh_library_empty_markup();
	}
	$sortable = false;
	$args = array();
	if ( ( function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() )
		|| ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() )
		|| ( function_exists( 'abh_library_is_treasure_filter' ) && abh_library_is_treasure_filter() ) ) {
		$args['someday']      = true;
		$args['hover_icons']  = true;
		if ( function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() ) {
			$args['no_avail'] = true;
		}
	} elseif ( ( function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter() )
		|| ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() )
		|| ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() ) ) {
		$args['watched_list'] = true;
		$args['hover_icons']  = true;
	} elseif ( function_exists( 'abh_library_is_saved_list' ) && abh_library_is_saved_list() ) {
		$args['unqueue']        = true;
		$args['mark_watched']   = true;
		$args['mark_unwatched'] = false;
		$args['to_someday']     = true;
		$args['avail']          = true;
		$sort_filters           = function_exists( 'abh_library_query_filters' ) ? abh_library_query_filters() : array();
		$sortable               = ! isset( $sort_filters['sort'] ) || (string) $sort_filters['sort'] === 'queue';
	}
	$offer_attr = '';
	$offer_keys = array();
	if ( ! empty( $args['avail'] ) && function_exists( 'abh_library_offer_keys' ) ) {
		$offer_keys = abh_library_offer_keys();
		$offer_attr = implode( ',', $offer_keys );
	}
	$html = '';
	$stream_n = count( array_intersect( $offer_keys, array( 'flatrate', 'free', 'ads', 'rent', 'buy' ) ) );
	$grid_cls = 'abh-library-grid movie-grid';
	if ( $sortable ) {
		$grid_cls .= ' is-sortable';
	}
	if ( ! empty( $args['avail'] ) ) {
		$grid_cls .= ' has-avail';
		if ( $stream_n > 0 ) {
			$grid_cls .= ' has-stream-row';
		}
		if ( in_array( 'disc', $offer_keys, true ) ) {
			$grid_cls .= ' has-disc-row';
		}
	}
	$html    .= '<div class="' . $grid_cls . '"' . ( $sortable ? ' aria-label="Next Up"' : '' ) . ( $offer_attr !== '' ? ' data-offer="' . esc_attr( $offer_attr ) . '"' : '' ) . '>';
	if ( in_array( 'disc', $offer_keys, true ) ) {
		$html .= '<p class="abh-library-disc-heading">Physical media</p>';
	}
	$mine_map = array();
	if ( ! empty( $args['someday'] ) && function_exists( 'abh_member_stream_offers_for_tmdbs' ) ) {
		$mine_keys = array();
		foreach ( $items as $row ) {
			$key = isset( $row['tmdb_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] ) : '';
			if ( $key !== '' && $key !== '0' ) {
				$mine_keys[] = $key;
			}
		}
		if ( $mine_keys ) {
			$mine_map = abh_member_stream_offers_for_tmdbs( $mine_keys );
		}
	}
	foreach ( $items as $row ) {
		$tile_args = $args;
		$key       = isset( $row['tmdb_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] ) : '';
		if ( $key !== '' && ! empty( $mine_map[ $key ] ) ) {
			$tile_args['mine_offers'] = $mine_map[ $key ];
		}
		$html .= abh_library_tile_markup( $row, $tile_args );
	}
	$html .= '</div>';
	return $html;
}

function abh_library_scroller_row_markup( $title, $href, $items, $total = null, $tile_args = array() ) {
	$items  = array_values( (array) $items );
	$linked = is_string( $href ) && $href !== '';
	if ( ! $linked ) {
		$items = array_slice( $items, 0, 6 );
		$total = count( $items );
	}
	$count = $total !== null ? (int) $total : count( $items );
	$slug  = sanitize_title( $title );
	$html  = '<section class="abh-mystuff-row"' . ( $slug !== '' ? ' id="' . esc_attr( $slug ) . '"' : '' ) . '>';
	$html .= '<h2 class="abh-mystuff-row-title">';
	if ( $linked ) {
		$html .= '<a href="' . esc_url( $href ) . '">';
	}
	$html .= esc_html( $title );
	if ( $linked ) {
		$html .= ' (<span class="abh-mystuff-row-count">' . esc_html( number_format_i18n( $count ) ) . '</span>)';
		$html .= ' <span class="abh-mystuff-row-more" aria-hidden="true">›</span></a>';
	}
	$html .= '</h2>';
	if ( ! $items ) {
		$html .= '<p class="abh-mystuff-row-empty">Nothing here yet.</p>';
	} else {
		$shown = $items;
		$rest  = 0;
		if ( $linked && $count > 6 ) {
			$shown = array_slice( $shown, 0, 5 );
			$rest  = $count - 5;
		} else {
			$shown = $items;
		}
		$sortable = ( ! $linked ) || ! empty( $tile_args['sortable'] );
		$html    .= '<div class="abh-mystuff-preview' . ( $sortable ? ' is-sortable' : '' ) . '"' . ( $sortable ? ' aria-label="' . esc_attr( $title ) . '"' : '' ) . '>';
		foreach ( $shown as $row ) {
			$html .= abh_library_tile_markup(
				$row,
				is_array( $tile_args ) ? $tile_args : array()
			);
		}
		if ( $rest > 0 ) {
			$label = '+' . number_format_i18n( $rest );
			$html .= '<a class="abh-mystuff-preview-more" href="' . esc_url( $href ) . '" aria-label="' . esc_attr( $label . ' more in ' . $title ) . '">';
			$html .= '<span class="abh-mystuff-preview-more-face">' . esc_html( $label ) . '</span>';
			$html .= '</a>';
		}
		$html .= '</div>';
	}
	$html .= '</section>';
	return $html;
}

function abh_library_desk_calendar_markup( $user_id = 0 ) {
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	$href    = function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'viewings' ) : home_url( '/library/?view=viewings' );
	$items   = array();
	$total   = 0;
	if ( function_exists( 'abh_library_viewings_query' ) ) {
		$data  = abh_library_viewings_query(
			array(
				'user_id'  => $user_id,
				'month'    => '',
				'page'     => 1,
				'per_page' => 500,
				'sort'     => 'date-down',
			)
		);
		$items = isset( $data['items'] ) ? (array) $data['items'] : array();
		$total = isset( $data['dated_total'] ) ? (int) $data['dated_total'] : count( $items );
	}
	$by_day = array();
	foreach ( $items as $row ) {
		$date = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			continue;
		}
		if ( ! isset( $by_day[ $date ] ) ) {
			$by_day[ $date ] = array();
		}
		$by_day[ $date ][] = $row;
	}
	$today = wp_date( 'Y-m-d' );
	$html  = '<section class="abh-mystuff-row abh-mystuff-cal">';
	$html .= '<h2 class="abh-mystuff-row-title"><a href="' . esc_url( $href ) . '">';
	$html .= 'Watch log';
	if ( $total > 0 ) {
		$html .= ' (<span class="abh-mystuff-row-count">' . esc_html( number_format_i18n( $total ) ) . '</span>)';
	}
	$html .= ' <span class="abh-mystuff-row-more" aria-hidden="true">›</span></a>';
	$html .= '<a class="abh-mystuff-cal-full" href="' . esc_url( $href ) . '">Full watch log</a></h2>';
	$html .= '<div class="abh-mystuff-cal-scroll" tabindex="0" aria-label="Recent watch dates">';
	$today_ts = strtotime( $today . ' 12:00:00' );
	$start_ts = strtotime( '-41 days', $today_ts );
	for ( $ts = $start_ts; $ts <= $today_ts; $ts += DAY_IN_SECONDS ) {
		$iso   = gmdate( 'Y-m-d', $ts );
		$class = 'abh-mystuff-cal-day';
		$films = isset( $by_day[ $iso ] ) ? $by_day[ $iso ] : array();
		if ( $iso === $today ) {
			$class .= ' is-today';
		}
		if ( $films ) {
			$class .= ' is-filled';
		}
		$label   = date_i18n( 'l, F j', $ts );
		$wd      = date_i18n( 'D', $ts );
		$num     = date_i18n( 'j', $ts );
		$mon     = date_i18n( 'M', $ts );
		$day_url = function_exists( 'abh_library_calendar_month_url' )
			? abh_library_calendar_month_url( substr( $iso, 0, 7 ) )
			: add_query_arg( 'month', substr( $iso, 0, 7 ), $href );
		$html .= '<div class="' . esc_attr( $class ) . '" data-date="' . esc_attr( $iso ) . '">';
		$html .= '<a class="abh-mystuff-cal-head" href="' . esc_url( $day_url ) . '" aria-label="' . esc_attr( $label ) . '">';
		$html .= '<span class="abh-mystuff-cal-wd">' . esc_html( $wd ) . '</span>';
		$html .= '<span class="abh-mystuff-cal-num">' . esc_html( $num ) . '</span>';
		$html .= '<span class="abh-mystuff-cal-mon">' . esc_html( $mon ) . '</span>';
		$html .= '</a>';
		if ( $films ) {
			$first = $films[0];
			$poster = isset( $first['poster'] ) ? (string) $first['poster'] : '';
			$entry  = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( $first ) : '';
			if ( $entry === '' && function_exists( 'abh_library_entry_url' ) ) {
				$entry = abh_library_entry_url( $first['library_id'] );
			}
			$title  = isset( $first['title'] ) ? (string) $first['title'] : 'Movie';
			$html  .= $entry !== '' ? '<a class="abh-mystuff-cal-poster" href="' . esc_url( $entry ) . '">' : '<span class="abh-mystuff-cal-poster">';
			if ( $poster !== '' ) {
				$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" />';
			}
			$html .= $entry !== '' ? '</a>' : '</span>';
			$extra = count( $films ) - 1;
			if ( $extra > 0 ) {
				$day_label = date_i18n( 'l, F j', $ts );
				$aria      = sprintf( 'Show %1$d more film%2$s watched on %3$s', $extra, $extra === 1 ? '' : 's', $day_label );
				$html     .= '<button type="button" class="abh-log-cal-more abh-mystuff-cal-more" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr( $aria ) . '">+' . esc_html( number_format_i18n( $extra ) ) . '</button>';
			}
		}
		$html .= '</div>';
	}
	$html .= '</div>';
	$payload = array();
	foreach ( $by_day as $date => $day_rows ) {
		if ( count( $day_rows ) < 2 ) {
			continue;
		}
		$chips = array();
		foreach ( $day_rows as $row ) {
			$chips[] = function_exists( 'abh_library_viewing_chip_html' ) ? abh_library_viewing_chip_html( $row ) : '';
		}
		$payload[] = array(
			'watched_at' => $date,
			'chips'      => $chips,
		);
	}
	$html .= '<script type="application/json" id="abh-mystuff-cal-data">' . wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
	$html .= '</section>';
	return $html;
}

function abh_library_movies_desk_markup() {
	$user_id = get_current_user_id();
	$base    = array(
		'user_id'  => $user_id,
		'q'        => '',
		'page'     => 1,
		'per_page' => 6,
	);
	$watched = function_exists( 'abh_library_query' )
		? abh_library_query( array_merge( $base, array( 'watched' => '1', 'sort' => 'updated' ) ) )
		: array( 'items' => array() );
	$unwatched = function_exists( 'abh_library_query' )
		? abh_library_query( array_merge( $base, array( 'watched' => '0', 'sort' => 'updated' ) ) )
		: array( 'items' => array() );
	$html  = '<div class="abh-library-wrap abh-mystuff-desk" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '" data-today="' . esc_attr( wp_date( 'Y-m-d' ) ) . '">';
	if ( function_exists( 'abh_taste_markup' ) ) {
		$taste = abh_taste_markup( $user_id, 6 );
		if ( $taste !== '' ) {
			$html .= '<section class="abh-mystuff-row abh-mystuff-picked">' . $taste . '</section>';
		}
	}
	$html .= abh_library_scroller_row_markup( 'Someday Stack', abh_library_full_list_url( 'unwatched' ), isset( $unwatched['items'] ) ? $unwatched['items'] : array(), isset( $unwatched['total'] ) ? $unwatched['total'] : null, array( 'hover_icons' => true, 'someday' => true ) );
	$html .= abh_library_scroller_row_markup( 'Saw it', abh_library_full_list_url( 'watched' ), isset( $watched['items'] ) ? $watched['items'] : array(), isset( $watched['total'] ) ? $watched['total'] : null, array( 'hover_icons' => true, 'watched_list' => true ) );
	$html .= abh_library_desk_calendar_markup( $user_id );
	$html .= abh_library_cant_stream_markup();
	$html .= '</div>';
	return $html;
}

function abh_library_stack_stream_filters() {
	return array(
		'all'      => __( 'All', 'abh' ),
		'flatrate' => __( 'Paid', 'abh' ),
		'free'     => __( 'Free', 'abh' ),
		'ads'      => __( 'With ads', 'abh' ),
		'rent'     => __( 'Rent', 'abh' ),
		'buy'      => __( 'Buy', 'abh' ),
	);
}

function abh_library_stack_stream_type_keys() {
	return array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
}

function abh_library_stack_stream_filter_keys() {
	if ( ! isset( $_GET['stream'] ) ) {
		return array();
	}
	$raw   = wp_unslash( $_GET['stream'] );
	$parts = is_array( $raw ) ? $raw : preg_split( '/[,\s]+/', (string) $raw );
	$allow = array_flip( abh_library_stack_stream_type_keys() );
	$keys  = array();
	foreach ( (array) $parts as $part ) {
		$key = sanitize_key( (string) $part );
		if ( $key === 'all' ) {
			return array();
		}
		if ( isset( $allow[ $key ] ) ) {
			$keys[ $key ] = $key;
		}
	}
	$keys = array_values( $keys );
	if ( count( $keys ) === 5 ) {
		return array();
	}
	return $keys;
}

function abh_library_stack_stream_filter_query( $keys = null ) {
	if ( $keys === null ) {
		$keys = abh_library_stack_stream_filter_keys();
	}
	$allow = array_flip( abh_library_stack_stream_type_keys() );
	$out   = array();
	foreach ( (array) $keys as $key ) {
		$key = sanitize_key( (string) $key );
		if ( isset( $allow[ $key ] ) ) {
			$out[ $key ] = $key;
		}
	}
	$out = array_values( $out );
	if ( ! $out || count( $out ) === 5 ) {
		return '';
	}
	return implode( ',', $out );
}

function abh_library_stack_stream_filter_key() {
	$keys = abh_library_stack_stream_filter_keys();
	return $keys ? $keys[0] : 'all';
}

function abh_library_stack_stream_filter_types( $key = '' ) {
	$all = abh_library_stack_stream_type_keys();
	if ( $key !== '' ) {
		$key = sanitize_key( $key );
		if ( $key === '' || $key === 'all' ) {
			return $all;
		}
		return in_array( $key, $all, true ) ? array( $key ) : $all;
	}
	$keys = abh_library_stack_stream_filter_keys();
	return $keys ? $keys : $all;
}

function abh_library_streaming_state_url( $overrides = array() ) {
	$overrides = is_array( $overrides ) ? $overrides : array();
	$base      = function_exists( 'abh_library_streaming_url' )
		? abh_library_streaming_url()
		: add_query_arg( array( 'streaming' => '1' ), abh_library_desk_url() );
	$keep = array();
	if ( array_key_exists( 'sort', $overrides ) ) {
		if ( (string) $overrides['sort'] !== '' ) {
			$keep['sort'] = sanitize_title( $overrides['sort'] );
		}
	} elseif ( isset( $_GET['sort'] ) && (string) wp_unslash( $_GET['sort'] ) !== '' ) {
		$keep['sort'] = sanitize_title( wp_unslash( $_GET['sort'] ) );
	}
	$url = add_query_arg( $keep, $base );
	$url = remove_query_arg( array( 'pg', 'stream', 'svc', 'exclusive', 'mine' ), $url );
	$stream = array_key_exists( 'stream', $overrides )
		? (string) $overrides['stream']
		: ( function_exists( 'abh_library_stack_stream_filter_query' ) ? abh_library_stack_stream_filter_query() : '' );
	if ( $stream !== '' ) {
		$url = add_query_arg( 'stream', $stream, $url );
	}
	$svc = array_key_exists( 'svc', $overrides )
		? (string) $overrides['svc']
		: ( isset( $_GET['svc'] ) && function_exists( 'abh_library_stream_svc_query' ) ? abh_library_stream_svc_query() : '' );
	if ( $svc !== '' ) {
		$url = add_query_arg( 'svc', $svc, $url );
	}
	$ex = array_key_exists( 'exclusive', $overrides )
		? ! empty( $overrides['exclusive'] )
		: ( function_exists( 'abh_library_is_stream_exclusive' ) && abh_library_is_stream_exclusive() );
	if ( $ex ) {
		$url = add_query_arg( 'exclusive', '1', $url );
	}
	$mine_off = false;
	if ( array_key_exists( 'mine', $overrides ) ) {
		$mine_off = (string) $overrides['mine'] === '0';
	} elseif ( function_exists( 'abh_library_is_stream_mine_off' ) && abh_library_is_stream_mine_off() ) {
		$mine_off = true;
	}
	if ( $svc !== '' ) {
		$mine_off = false;
	}
	if ( $mine_off ) {
		$url = add_query_arg( 'mine', '0', $url );
	}
	return $url;
}

function abh_library_stack_stream_filter_url( $key ) {
	$key = sanitize_key( $key );
	if ( $key === '' || $key === 'all' ) {
		return abh_library_streaming_state_url( array( 'stream' => '' ) );
	}
	$on = abh_library_stack_stream_filter_keys();
	$pos = array_search( $key, $on, true );
	if ( $pos === false ) {
		$on[] = $key;
	} else {
		unset( $on[ $pos ] );
		$on = array_values( $on );
	}
	return abh_library_streaming_state_url(
		array(
			'stream' => abh_library_stack_stream_filter_query( $on ),
		)
	);
}

function abh_library_streaming_focus_url( $svc = 0 ) {
	$svc  = (int) $svc;
	$ids  = function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	$had  = (bool) $ids;
	if ( $svc > 0 ) {
		$pos = array_search( $svc, $ids, true );
		if ( $pos === false ) {
			$ids[] = $svc;
		} else {
			unset( $ids[ $pos ] );
			$ids = array_values( $ids );
		}
	}
	$svcq = function_exists( 'abh_library_stream_svc_query' ) ? abh_library_stream_svc_query( $ids ) : '';
	$over = array(
		'svc'  => $svcq,
		'mine' => $svcq === '' ? '0' : '',
	);
	if ( ! $had && $svcq !== '' ) {
		$sort = isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '';
		if ( $sort === '' || $sort === 'recent' ) {
			$over['sort'] = 'alpha-a-z';
		}
	}
	return abh_library_streaming_state_url( $over );
}

function abh_library_streaming_exclusive_url( $on ) {
	return abh_library_streaming_state_url( array( 'exclusive' => ! empty( $on ) ) );
}

function abh_library_streaming_mine_url( $on ) {
	if ( ! empty( $on ) ) {
		return abh_library_streaming_state_url(
			array(
				'svc'  => '',
				'mine' => '',
			)
		);
	}
	return abh_library_streaming_state_url(
		array(
			'svc'  => '',
			'mine' => '0',
		)
	);
}

function abh_library_stack_stream_rows_for_types( $by, $types ) {
	$by    = is_array( $by ) ? $by : array();
	$all   = abh_library_stack_stream_type_keys();
	$types = array_values( array_intersect( $all, array_map( 'sanitize_key', (array) $types ) ) );
	if ( ! $types || count( $types ) === 5 ) {
		return isset( $by['all'] ) ? $by['all'] : array();
	}
	if ( count( $types ) === 1 ) {
		$key = $types[0];
		return isset( $by[ $key ] ) ? $by[ $key ] : array();
	}
	$merged = array();
	foreach ( $types as $type ) {
		foreach ( isset( $by[ $type ] ) ? (array) $by[ $type ] : array() as $row ) {
			$pid = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $pid < 1 ) {
				continue;
			}
			if ( ! isset( $merged[ $pid ] ) ) {
				$merged[ $pid ]          = $row;
				$merged[ $pid ]['films'] = array();
			}
			foreach ( isset( $row['films'] ) ? (array) $row['films'] : array() as $film ) {
				$tmdb = isset( $film['tmdb'] ) ? (int) $film['tmdb'] : 0;
				$key  = $tmdb > 0 ? (string) $tmdb : ( isset( $film['title'] ) ? (string) $film['title'] : '' );
				if ( $key === '' || isset( $merged[ $pid ]['films'][ $key ] ) ) {
					continue;
				}
				$merged[ $pid ]['films'][ $key ] = $film;
			}
		}
	}
	$n = array();
	foreach ( $merged as $row ) {
		foreach ( $row['films'] as $film ) {
			$tmdb = isset( $film['tmdb'] ) ? (int) $film['tmdb'] : 0;
			$fk   = $tmdb > 0 ? (string) $tmdb : ( isset( $film['title'] ) ? (string) $film['title'] : '' );
			if ( $fk === '' ) {
				continue;
			}
			$n[ $fk ] = isset( $n[ $fk ] ) ? $n[ $fk ] + 1 : 1;
		}
	}
	$out = array();
	foreach ( $merged as $row ) {
		foreach ( $row['films'] as $fk => $film ) {
			$tmdb = isset( $film['tmdb'] ) ? (int) $film['tmdb'] : 0;
			$id   = $tmdb > 0 ? (string) $tmdb : $fk;
			$row['films'][ $fk ]['exclusive'] = isset( $n[ $id ] ) && (int) $n[ $id ] === 1;
		}
		$row['films'] = array_values( $row['films'] );
		$row['count'] = count( $row['films'] );
		if ( $row['count'] < 1 ) {
			continue;
		}
		$out[] = $row;
	}
	usort(
		$out,
		static function ( $a, $b ) {
			if ( $a['count'] !== $b['count'] ) {
				return $b['count'] - $a['count'];
			}
			return strcasecmp( (string) $a['short'], (string) $b['short'] );
		}
	);
	return array_slice( $out, 0, 24 );
}

function abh_library_stack_streams_list_html( $rows, $interactive = true ) {
	$rows = is_array( $rows ) ? $rows : array();
	if ( ! $rows ) {
		return '<p class="abh-stack-streams-empty">' . esc_html__( 'None of these films are listed that way here.', 'abh' ) . '</p>';
	}
	$exclusive = $interactive && function_exists( 'abh_library_is_stream_exclusive' ) && abh_library_is_stream_exclusive();
	$current   = $interactive && function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	$mine_set  = array();
	if ( $interactive && function_exists( 'abh_member_stream_svc_ids' ) ) {
		foreach ( abh_member_stream_svc_ids() as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 ) {
				$mine_set[ $pid ] = true;
			}
		}
	}
	$paint = static function ( $list ) use ( $interactive, $exclusive, $current, $mine_set ) {
		$html  = '';
		$shown = 0;
		foreach ( (array) $list as $row ) {
			$label = isset( $row['short'] ) ? (string) $row['short'] : (string) $row['name'];
			$full  = isset( $row['name'] ) ? (string) $row['name'] : $label;
			$logo  = isset( $row['logo'] ) ? (string) $row['logo'] : '';
			$pid   = isset( $row['id'] ) ? (int) $row['id'] : 0;
			$n     = isset( $row['count'] ) ? (int) $row['count'] : 0;
			if ( $exclusive ) {
				$n = 0;
				foreach ( isset( $row['films'] ) ? (array) $row['films'] : array() as $film ) {
					if ( ! empty( $film['exclusive'] ) ) {
						$n++;
					}
				}
			}
			if ( $n < 1 ) {
				continue;
			}
			$shown++;
			$aria = sprintf(
				/* translators: 1: film count, 2: service name */
				_n( '%1$d film on %2$s', '%1$d films on %2$s', $n, 'abh' ),
				$n,
				$full
			);
			$open  = ( $interactive && $pid > 0 && in_array( $pid, $current, true ) );
			$mine  = $interactive && $pid > 0 && isset( $mine_set[ $pid ] );
			$html .= '<li>';
			$cls   = 'abh-stack-streams-item' . ( $open ? ' is-open' : '' ) . ( $mine ? ' is-mine' : '' );
			if ( $interactive ) {
				$html .= '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( abh_library_streaming_focus_url( $pid ) ) . '" data-id="' . esc_attr( (string) $pid ) . '" title="' . esc_attr( $full ) . '" aria-label="' . esc_attr( $aria ) . '" aria-pressed="' . ( $open ? 'true' : 'false' ) . '"' . ( $open ? ' aria-current="true"' : '' ) . '>';
			} else {
				$html .= '<span class="' . esc_attr( $cls ) . '" title="' . esc_attr( $full ) . '" aria-label="' . esc_attr( $aria ) . '">';
			}
			$html .= '<span class="abh-stack-streams-count">' . esc_html( number_format_i18n( $n ) ) . '</span>';
			if ( $logo !== '' ) {
				$html .= '<img class="abh-stack-streams-logo" src="' . esc_url( $logo ) . '" alt="" width="28" height="28" loading="lazy" />';
			}
			$html .= '<span class="abh-stack-streams-name">' . esc_html( $label ) . '</span>';
			$html .= $interactive ? '</a>' : '</span>';
			$html .= '</li>';
		}
		return array( $html, $shown );
	};
	$mine_rows = array();
	$rest_rows = array();
	foreach ( $rows as $row ) {
		$pid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $pid > 0 && isset( $mine_set[ $pid ] ) ) {
			$mine_rows[] = $row;
		} else {
			$rest_rows[] = $row;
		}
	}
	list( $mine_html, $mine_shown ) = $paint( $mine_rows );
	list( $rest_html, $rest_shown ) = $paint( $rest_rows );
	$shown = $mine_shown + $rest_shown;
	if ( $interactive && $shown < 1 ) {
		return '<p class="abh-stack-streams-empty">' . esc_html__( 'None of these are exclusives that way here.', 'abh' ) . '</p>';
	}
	$wrap = static function ( $inner ) {
		return '<ol class="abh-stack-streams-list">' . $inner . '</ol>';
	};
	if ( $mine_shown && $rest_shown ) {
		$html  = '<p class="abh-stack-streams-kicker">' . esc_html__( 'Your services', 'abh' ) . '</p>';
		$html .= $wrap( $mine_html );
		$html .= '<p class="abh-stack-streams-kicker">' . esc_html__( 'Also streaming', 'abh' ) . '</p>';
		$html .= $wrap( $rest_html );
		return $html;
	}
	if ( $mine_shown ) {
		return $wrap( $mine_html );
	}
	return $wrap( $rest_html );
}

function abh_library_stack_streams_films_html( $rows, $exclusive = false ) {
	if ( isset( $rows['films'] ) || isset( $rows['id'] ) ) {
		$rows = array( $rows );
	}
	$rows  = is_array( $rows ) ? $rows : array();
	$films = array();
	$names = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$name = isset( $row['name'] ) ? (string) $row['name'] : ( isset( $row['short'] ) ? (string) $row['short'] : '' );
		if ( $name !== '' ) {
			$names[] = $name;
		}
		foreach ( isset( $row['films'] ) ? (array) $row['films'] : array() as $film ) {
			if ( $exclusive && empty( $film['exclusive'] ) ) {
				continue;
			}
			$tmdb = isset( $film['tmdb'] ) ? (int) $film['tmdb'] : 0;
			$key  = $tmdb > 0 ? (string) $tmdb : ( isset( $film['title'] ) ? (string) $film['title'] : '' );
			if ( $key === '' || isset( $films[ $key ] ) ) {
				continue;
			}
			$films[ $key ] = $film;
		}
	}
	$films = array_values( $films );
	usort(
		$films,
		static function ( $a, $b ) {
			return strcasecmp( (string) ( isset( $a['title'] ) ? $a['title'] : '' ), (string) ( isset( $b['title'] ) ? $b['title'] : '' ) );
		}
	);
	if ( ! $films ) {
		return '';
	}
	$n    = count( $films );
	$who  = $names ? wp_sprintf_l( '%l', $names ) : '';
	$head = $who !== ''
		? sprintf(
			/* translators: 1: film count, 2: service name(s) */
			_n( '%1$d film on %2$s', '%1$d films on %2$s', $n, 'abh' ),
			$n,
			$who
		)
		: sprintf(
			/* translators: %d: film count */
			_n( '%d film', '%d films', $n, 'abh' ),
			$n
		);
	$html  = '<div class="abh-stack-streams-films">';
	$html .= '<div class="abh-stack-streams-films-toolbar"><p class="abh-stack-streams-films-head">' . esc_html( $head ) . '</p></div>';
	$html .= '<ul class="abh-stack-streams-films-list">';
	foreach ( $films as $film ) {
		$title = isset( $film['title'] ) ? (string) $film['title'] : '';
		$href  = isset( $film['href'] ) ? (string) $film['href'] : '';
		$poster = isset( $film['poster'] ) ? (string) $film['poster'] : '';
		$year  = isset( $film['year'] ) ? (string) $film['year'] : '';
		$label = $title;
		if ( $year !== '' ) {
			$label .= ' (' . $year . ')';
		}
		$html .= '<li>';
		$open  = $href !== '' ? '<a href="' . esc_url( $href ) . '">' : '<span class="abh-stack-streams-film">';
		$close = $href !== '' ? '</a>' : '</span>';
		$html .= $open;
		if ( $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="" width="92" height="138" loading="lazy" />';
		}
		$html .= '<span class="abh-stack-streams-film-title">' . esc_html( $label !== '' ? $label : __( 'Untitled', 'abh' ) ) . '</span>';
		$html .= $close;
		$html .= '</li>';
	}
	$html .= '</ul></div>';
	return $html;
}

function abh_library_stack_streams_markup( $args = array() ) {
	$args     = is_array( $args ) ? $args : array();
	$compact  = ! empty( $args['compact'] );
	$user_id  = isset( $args['user_id'] ) ? (int) $args['user_id'] : get_current_user_id();
	if ( $user_id < 1 || ! function_exists( 'abh_library_stack_stream_ranks' ) ) {
		return '';
	}
	$types  = abh_library_stack_stream_filter_types();
	$picked = abh_library_stack_stream_filter_keys();
	$focus  = ! $compact && function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	$ex_on  = ! $compact && function_exists( 'abh_library_is_stream_exclusive' ) && abh_library_is_stream_exclusive();
	$using_mine = ! $compact && function_exists( 'abh_library_stream_using_mine' ) && abh_library_stream_using_mine();
	$by = array();
	if ( $ex_on && function_exists( 'abh_library_stack_stream_ranks_by_filter' ) ) {
		$by = abh_library_stack_stream_ranks_by_filter( $user_id );
	}
	if ( $by && function_exists( 'abh_library_stack_stream_rows_for_types' ) ) {
		$rows = abh_library_stack_stream_rows_for_types( $by, $types );
	} else {
		$rows = function_exists( 'abh_library_stack_stream_ranks' )
			? abh_library_stack_stream_ranks( $user_id, '', $types, ! $compact )
			: array();
		if ( $focus && ! $using_mine && function_exists( 'abh_library_stack_stream_attach_provider_films' ) ) {
			$rows = abh_library_stack_stream_attach_provider_films( $rows, $user_id, $focus, $types );
		}
	}
	if ( $compact && ! $rows ) {
		return '';
	}
	$home = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$place = ( $home !== '' && function_exists( 'abh_offers_country_name' ) ) ? abh_offers_country_name( $home ) : '';
	$cls   = 'abh-stack-streams' . ( $compact ? ' is-compact' : '' );
	$html  = '<section class="' . esc_attr( $cls ) . '" aria-label="' . esc_attr__( 'Streaming services for your stack', 'abh' ) . '">';
	if ( ! $compact ) {
		$html .= '<div class="abh-stack-streams-top">';
		$html .= '<div class="abh-stack-streams-intro">';
		$html .= '<h2 class="abh-stack-streams-title">' . esc_html__( 'Streaming', 'abh' ) . '</h2>';
		$using_mine = function_exists( 'abh_library_stream_using_mine' ) && abh_library_stream_using_mine();
		$has_mine   = function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
		if ( $using_mine ) {
			$lede = __( 'Films in your library on the services you have. Click a service to add or drop it.', 'abh' );
			if ( $place !== '' ) {
				$lede = sprintf(
					/* translators: %s: country name */
					__( 'Films in your library on the services you have in %s. Click a service to add or drop it.', 'abh' ),
					$place
				);
			}
		} else {
			$lede = __( 'Films in your library that stream, rent, or buy here. Click services to focus the list.', 'abh' );
			if ( $place !== '' ) {
				$lede = sprintf(
					/* translators: %s: country name */
					__( 'Films in your library that stream, rent, or buy in %s. Click services to focus the list.', 'abh' ),
					$place
				);
			}
		}
		$yours = function_exists( 'abh_library_services_url' )
			? ' <a class="abh-stack-streams-yours" href="' . esc_url( abh_library_services_url() ) . '">' . esc_html__( 'Your services', 'abh' ) . '</a>'
			: '';
		$html .= '<p class="abh-stack-streams-lede">' . esc_html( $lede ) . $yours . '</p>';
		$html .= '</div>';
		$ex_on = function_exists( 'abh_library_is_stream_exclusive' ) && abh_library_is_stream_exclusive();
		$html .= '<div class="abh-stack-streams-tools">';
		if ( $has_mine ) {
			$mine_on = $using_mine;
			$html   .= '<a class="abh-stack-streams-mine" href="' . esc_url( abh_library_streaming_mine_url( ! $mine_on ) ) . '" role="checkbox" aria-checked="' . ( $mine_on ? 'true' : 'false' ) . '" aria-pressed="' . ( $mine_on ? 'true' : 'false' ) . '"><input type="checkbox" tabindex="-1" aria-hidden="true"' . ( $mine_on ? ' checked' : '' ) . ' /> ' . esc_html__( 'My services', 'abh' ) . '</a>';
		}
		$html .= '<a class="abh-stack-streams-exclusive" href="' . esc_url( abh_library_streaming_exclusive_url( ! $ex_on ) ) . '" role="checkbox" aria-checked="' . ( $ex_on ? 'true' : 'false' ) . '"' . ( $ex_on ? ' aria-pressed="true"' : ' aria-pressed="false"' ) . '><input type="checkbox" tabindex="-1" aria-hidden="true"' . ( $ex_on ? ' checked' : '' ) . ' /> ' . esc_html__( 'Exclusives', 'abh' ) . '</a>';
		$html .= '</div></div>';
		$html .= '<div class="abh-stack-streams-filters" role="group" aria-label="' . esc_attr__( 'Filter by how you can watch', 'abh' ) . '">';
		foreach ( abh_library_stack_stream_filters() as $key => $label ) {
			$on = ( $key === 'all' ) ? ( ! $picked ) : in_array( $key, $picked, true );
			$html .= '<a class="abh-stack-streams-filter' . ( $on ? ' is-current' : '' ) . '" data-stream="' . esc_attr( $key ) . '" href="' . esc_url( abh_library_stack_stream_filter_url( $key ) ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"' . ( $on ? ' aria-current="true"' : '' ) . '>' . esc_html( $label ) . '</a>';
	}
	$html .= '</div>';
	}
	$html .= '<div class="abh-stack-streams-body">';
	$html .= abh_library_stack_streams_list_html( $rows, ! $compact );
	$focus = ! $compact && function_exists( 'abh_library_stream_svc_ids' ) ? abh_library_stream_svc_ids() : array();
	if ( $focus && ! ( function_exists( 'abh_library_stream_using_mine' ) && abh_library_stream_using_mine() ) ) {
		$ex_on   = function_exists( 'abh_library_is_stream_exclusive' ) && abh_library_is_stream_exclusive();
		$picked  = array();
		$want    = array_fill_keys( $focus, true );
		foreach ( (array) $rows as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id > 0 && isset( $want[ $id ] ) ) {
				$picked[] = $row;
			}
		}
		if ( $picked ) {
			if ( function_exists( 'abh_library_stack_stream_hydrate_films' ) ) {
				$picked = abh_library_stack_stream_hydrate_films( $picked );
			}
			$html .= abh_library_stack_streams_films_html( $picked, $ex_on );
		}
	}
	$html .= '</div></section>';
	return $html;
}

function abh_library_cant_stream_markup() {
	if ( ! function_exists( 'abh_beyond_library_best' ) ) {
		return '';
	}
	$cards = abh_beyond_library_best( get_current_user_id(), defined( 'ABH_BEYOND_LIBRARY_LIMIT' ) ? ABH_BEYOND_LIBRARY_LIMIT : 6 );
	if ( ! $cards ) {
		return '';
	}
	$html  = '<section class="abh-mystuff-row abh-mystuff-cant-stream">';
	$html .= '<h2 class="abh-mystuff-row-title">Movies they don&#8217;t want me to see</h2>';
	$html .= '<p class="abh-mystuff-row-lede">Only streaming in other territories</p>';
	$html .= '<div class="abh-mystuff-preview is-scroll" aria-label="Movies they don\'t want me to see">';
	foreach ( $cards as $card ) {
		$row = array(
			'id'            => 0,
			'tmdb_id'       => isset( $card['tmdb'] ) ? (string) (int) $card['tmdb'] : '',
			'title'         => isset( $card['title'] ) ? (string) $card['title'] : '',
			'year'          => isset( $card['year'] ) ? (string) $card['year'] : '',
			'poster'        => isset( $card['poster'] ) ? (string) $card['poster'] : '',
			'movie_post_id' => 0,
			'permalink'     => isset( $card['permalink'] ) ? (string) $card['permalink'] : '',
		);
		$html .= abh_library_tile_markup(
			$row,
			array(
				'mark_watched' => true,
				'queue_add'    => true,
				'no_preview'   => true,
			)
		);
	}
	$html .= '</div></section>';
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

if ( ! function_exists( 'abh_library_normalize_calendar_month' ) ) {
function abh_library_normalize_calendar_month( $value ) {
	$value = trim( (string) $value );
	if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $value, $m ) ) {
		return '';
	}
	$year  = (int) $m[1];
	$month = (int) $m[2];
	if ( $year < 1888 || $month < 1 || $month > 12 ) {
		return '';
	}
	return sprintf( '%04d-%02d', $year, $month );
}
}

if ( ! function_exists( 'abh_library_requested_calendar_month' ) ) {
function abh_library_requested_calendar_month() {
	$month = '';
	if ( isset( $_GET['month'] ) ) {
		$month = abh_library_normalize_calendar_month( wp_unslash( $_GET['month'] ) );
	}
	// Without the calendar script the year dropdown submits on its own, so it
	// arrives as a bare year: retarget the month the reader was looking at.
	// The field is named "calyear" because WordPress claims "year" for date
	// archives, and a "?year=" request would 404 the library page.
	$year_arg = ( isset( $_GET['calyear'] ) && is_scalar( $_GET['calyear'] ) ) ? trim( (string) wp_unslash( $_GET['calyear'] ) ) : '';
	$month_arg = ( isset( $_GET['calmonth'] ) && is_scalar( $_GET['calmonth'] ) ) ? trim( (string) wp_unslash( $_GET['calmonth'] ) ) : '';
	$base      = $month !== '' ? $month : wp_date( 'Y-m' );
	$yy        = preg_match( '/^\d{4}$/', $year_arg ) ? $year_arg : substr( $base, 0, 4 );
	$mm        = preg_match( '/^\d{1,2}$/', $month_arg ) ? sprintf( '%02d', (int) $month_arg ) : substr( $base, 5, 2 );
	if ( preg_match( '/^\d{4}$/', $year_arg ) || preg_match( '/^\d{1,2}$/', $month_arg ) ) {
		$month = abh_library_normalize_calendar_month( $yy . '-' . $mm );
	}
	if ( $month === '' ) {
		$month = wp_date( 'Y-m' );
	}
	$past = function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules();
	$max  = function_exists( 'abh_library_calendar_max_month' ) ? abh_library_calendar_max_month( get_current_user_id(), $past ) : wp_date( 'Y-m' );
	if ( $month > $max ) {
		$month = $max;
	}
	return $month;
}
}

if ( ! function_exists( 'abh_library_show_past_schedules' ) ) {
/**
 * Calendar filter: include unconfirmed schedules whose day has already passed.
 * Query param `past=1` so the URL can be shared and survives reload.
 *
 * @return bool
 */
function abh_library_show_past_schedules() {
	if ( ! isset( $_GET['past'] ) || ! is_scalar( $_GET['past'] ) ) {
		return false;
	}
	$raw = strtolower( trim( (string) wp_unslash( $_GET['past'] ) ) );
	return in_array( $raw, array( '1', 'true', 'yes', 'on' ), true );
}
}

if ( ! function_exists( 'abh_library_calendar_month_url' ) ) {
function abh_library_calendar_month_url( $month, $opts = array() ) {
	$month = abh_library_normalize_calendar_month( $month );
	$url   = function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'viewings' ) : add_query_arg( 'view', 'viewings' );
	$args  = array();
	if ( $month !== '' ) {
		$args['month'] = $month;
	}
	$past = array_key_exists( 'past', $opts )
		? ! empty( $opts['past'] )
		: ( function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules() );
	if ( $past ) {
		$args['past'] = '1';
	} else {
		$url = remove_query_arg( 'past', $url );
	}
	return $args ? add_query_arg( $args, $url ) : $url;
}
}

if ( ! function_exists( 'abh_library_calendar_chrome_stats' ) ) {
function abh_library_calendar_chrome_stats( $set = null ) {
	static $stats = null;
	if ( func_num_args() > 0 ) {
		$stats = $set;
	}
	return $stats;
}
}

if ( ! function_exists( 'abh_library_log_cal_nav_markup' ) ) {
function abh_library_log_cal_nav_markup( $month ) {
	$month = function_exists( 'abh_library_normalize_calendar_month' ) ? abh_library_normalize_calendar_month( $month ) : $month;
	if ( $month === '' ) {
		$month = wp_date( 'Y-m' );
	}
	try {
		$start = new DateTimeImmutable( $month . '-01', wp_timezone() );
	} catch ( Exception $e ) {
		$start = new DateTimeImmutable( wp_date( 'Y-m' ) . '-01', wp_timezone() );
		$month = $start->format( 'Y-m' );
	}
	$month_year = substr( $month, 0, 4 );
	$now_month  = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today( 'Y-m' ) : wp_date( 'Y-m' );
	$prev       = $start->modify( '-1 month' )->format( 'Y-m' );
	$next       = $start->modify( '+1 month' )->format( 'Y-m' );
	// Render both forms and let CSS pick: the full name ("October") reads better
	// on desktop, the abbreviation ("Oct") keeps the toolbar row from wrapping on
	// phones. The grid's own aria-label stays a full-name string regardless.
	$month_stamp = strtotime( $month . '-15 12:00:00' );
	$month_long  = date_i18n( 'F', $month_stamp );
	$month_short = date_i18n( 'M', $month_stamp );
	$form_sort = isset( $_GET['sort'] ) ? sanitize_title( wp_unslash( $_GET['sort'] ) ) : '';
	if ( ! in_array( $form_sort, array( 'date-down', 'date-up', 'added-down', 'added-up', 'alpha-a-z', 'alpha-z-a', 'note-a-z', 'note-z-a' ), true ) ) {
		$form_sort = 'date-down';
	}
	$html   = '<form class="abh-log-cal-year-form" method="get" action="' . esc_url( abh_library_calendar_month_url( $month ) ) . '" autocomplete="off">';
	$html  .= '<input type="hidden" name="view" value="viewings" />';
	$html  .= '<input type="hidden" name="sort" value="' . esc_attr( $form_sort ) . '" />';
	$html  .= '<input type="hidden" name="month" value="' . esc_attr( $month ) . '" />';
	$show_past = function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules();
	if ( $show_past ) {
		$html .= '<input type="hidden" name="past" value="1" />';
	}
	$html .= '<div class="abh-log-cal-nav">';
	$html .= '<div class="abh-log-cal-nav-core">';
	$html .= '<a class="abh-log-cal-prev" href="' . esc_url( abh_library_calendar_month_url( $prev ) ) . '"><span aria-hidden="true">‹</span><span class="screen-reader-text">Previous month</span></a>';
	$bounds    = function_exists( 'abh_library_viewings_year_bounds' ) ? abh_library_viewings_year_bounds( get_current_user_id(), $show_past ) : array( 'min' => 1888, 'max' => (int) wp_date( 'Y' ) );
	$cur_year  = (int) $month_year;
	$min_year  = 1888;
	$max_year  = max( (int) wp_date( 'Y' ), (int) $bounds['max'], $cur_year );
	if ( $cur_year < $min_year ) {
		$min_year = $cur_year;
	}
	$caret = '<svg class="abh-log-cal-caret" width="10" height="6" viewBox="0 0 10 6" aria-hidden="true" focusable="false"><path d="M1 1l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$html .= '<h2 class="abh-log-cal-heading">';
	$html .= '<label class="screen-reader-text" for="abh-log-cal-month">' . esc_html__( 'Month', 'abh' ) . '</label>';
	$html .= '<span class="abh-log-cal-month-wrap">';
	$html .= '<span class="abh-log-cal-month-face" aria-hidden="true"><span class="abh-log-cal-month-full">' . esc_html( $month_long ) . '</span><span class="abh-log-cal-month-short">' . esc_html( $month_short ) . '</span></span>' . $caret;
	$html .= '<select id="abh-log-cal-month" name="calmonth" autocomplete="off">';
	$max_m = 12;
	if ( (string) $cur_year === substr( $now_month, 0, 4 ) ) {
		$max_m = (int) substr( $now_month, 5, 2 );
	}
	$cur_m = (int) substr( $month, 5, 2 );
	for ( $mi = 1; $mi <= $max_m; $mi++ ) {
		$val       = sprintf( '%02d', $mi );
		$stamp     = strtotime( sprintf( '%04d-%02d-15 12:00:00', $cur_year, $mi ) );
		$opt_label = date_i18n( 'F', $stamp );
		$html     .= '<option value="' . esc_attr( $val ) . '"' . selected( $mi, $cur_m, false ) . '>' . esc_html( $opt_label ) . '</option>';
	}
	$html .= '</select></span>';
	$html .= '<label class="screen-reader-text" for="abh-log-cal-year">Year</label>';
	$html .= '<span class="abh-log-cal-year-wrap">';
	$html .= '<span class="abh-log-cal-year-face" aria-hidden="true">' . esc_html( (string) $cur_year ) . '</span>' . $caret;
	$html .= '<select id="abh-log-cal-year" name="calyear" autocomplete="off" data-month="' . esc_attr( substr( $month, 5, 2 ) ) . '">';
	for ( $y = $max_year; $y >= $min_year; $y-- ) {
		$html .= '<option value="' . esc_attr( (string) $y ) . '"' . selected( $y, $cur_year, false ) . '>' . esc_html( (string) $y ) . '</option>';
	}
	$html .= '</select>';
	$html .= '</span>';
	$html .= '</h2>';
	$max_month = function_exists( 'abh_library_calendar_max_month' ) ? abh_library_calendar_max_month( get_current_user_id(), $show_past ) : $now_month;
	$html .= '<a class="abh-log-cal-next' . ( $next <= $max_month ? '' : ' is-disabled' ) . '" href="' . esc_url( abh_library_calendar_month_url( $next ) ) . '"><span aria-hidden="true">›</span><span class="screen-reader-text">Next month</span></a>';
	$html .= '<a class="abh-log-cal-today' . ( $month === $now_month ? ' is-current' : '' ) . '" href="' . esc_url( abh_library_calendar_month_url( $now_month ) ) . '" title="' . esc_attr__( 'This month', 'abh' ) . '">Today</a>';
	$html .= '</div>';
	$html .= '</div>';
	$html .= '<noscript><button type="submit" class="abh-log-cal-year-go">Show year</button></noscript>';
	$html .= '</form>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_calendar_past_filter_markup' ) ) {
function abh_library_calendar_past_filter_markup( $month ) {
	$show_past    = function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules();
	$past_on_url  = function_exists( 'abh_library_calendar_month_url' ) ? abh_library_calendar_month_url( $month, array( 'past' => true ) ) : add_query_arg( 'past', '1' );
	$past_off_url = function_exists( 'abh_library_calendar_month_url' ) ? abh_library_calendar_month_url( $month, array( 'past' => false ) ) : remove_query_arg( 'past' );
	$past_label   = __( 'Show past schedules', 'abh' );
	$html         = '<div class="abh-log-cal-foot">';
	$html        .= '<a class="abh-log-cal-filter' . ( $show_past ? ' is-on' : '' ) . '" href="' . esc_url( $show_past ? $past_off_url : $past_on_url ) . '" role="switch" aria-checked="' . ( $show_past ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $past_label ) . '">' . esc_html( $past_label ) . '</a>';
	$html        .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_viewing_label' ) ) {
function abh_library_viewing_label( $row ) {
	$title = trim( (string) ( isset( $row['title'] ) ? $row['title'] : '' ) );
	$year  = trim( (string) ( isset( $row['year'] ) ? $row['year'] : '' ) );
	$label = $title !== '' ? $title : 'Untitled';
	if ( $title !== '' && $year !== '' ) {
		$label = $title . ' (' . $year . ')';
	}
	return $label;
}
}

if ( ! function_exists( 'abh_library_viewing_is_scheduled_row' ) ) {
/**
 * Calendar / journal helper: unconfirmed or still-upcoming dated watches.
 *
 * @param array $row Viewing query row.
 * @return bool
 */
function abh_library_viewing_is_scheduled_row( $row ) {
	if ( ! is_array( $row ) ) {
		return false;
	}
	$watched_at = isset( $row['watched_at'] ) ? $row['watched_at'] : '';
	if ( $watched_at === '' ) {
		return false;
	}
	if ( function_exists( 'abh_library_watched_at_is_active_or_future' ) && ! abh_library_watched_at_is_active_or_future( $watched_at ) ) {
		return false;
	}
	// Not marked Saw it → still a schedule on the calendar.
	if ( empty( $row['watched'] ) || (int) $row['watched'] !== 1 ) {
		return true;
	}
	$created = isset( $row['viewing_created_at'] ) ? $row['viewing_created_at'] : ( isset( $row['created_at'] ) ? $row['created_at'] : null );
	if ( function_exists( 'abh_library_viewing_is_schedule' ) && abh_library_viewing_is_schedule( $watched_at, $created ) ) {
		return true;
	}
	return function_exists( 'abh_library_watched_at_is_future' ) && abh_library_watched_at_is_future( $watched_at );
}
}

if ( ! function_exists( 'abh_library_viewing_is_planned_row' ) ) {
/**
 * Planned watch (today/future or a missed schedule). Used for the calendar timer.
 *
 * @param array $row Viewing query row.
 * @return bool
 */
function abh_library_viewing_is_planned_row( $row ) {
	if ( function_exists( 'abh_library_viewing_is_scheduled_row' ) && abh_library_viewing_is_scheduled_row( $row ) ) {
		return true;
	}
	if ( ! is_array( $row ) ) {
		return false;
	}
	$created = isset( $row['viewing_created_at'] ) ? $row['viewing_created_at'] : ( isset( $row['created_at'] ) ? $row['created_at'] : null );
	return function_exists( 'abh_library_viewing_is_expired_schedule' )
		&& abh_library_viewing_is_expired_schedule( isset( $row['watched_at'] ) ? $row['watched_at'] : '', $created );
}
}

if ( ! function_exists( 'abh_library_calendar_sort_day_rows' ) ) {
function abh_library_calendar_sort_day_rows( $day_rows ) {
	if ( ! is_array( $day_rows ) ) {
		return array();
	}
	if ( ! function_exists( 'abh_library_viewing_is_scheduled_row' ) ) {
		return $day_rows;
	}
	usort(
		$day_rows,
		static function ( $a, $b ) {
			$as = abh_library_viewing_is_scheduled_row( $a ) ? 0 : 1;
			$bs = abh_library_viewing_is_scheduled_row( $b ) ? 0 : 1;
			if ( $as !== $bs ) {
				return $as - $bs;
			}
			$at = isset( $a['title'] ) ? (string) $a['title'] : '';
			$bt = isset( $b['title'] ) ? (string) $b['title'] : '';
			return strcasecmp( $at, $bt );
		}
	);
	return $day_rows;
}
}

if ( ! function_exists( 'abh_library_calendar_title_sort_key' ) ) {
function abh_library_calendar_title_sort_key( $row ) {
	$title = isset( $row['title'] ) ? trim( (string) $row['title'] ) : '';
	$lower = strtolower( $title );
	if ( strpos( $lower, 'the ' ) === 0 ) {
		$title = substr( $title, 4 );
	} elseif ( strpos( $lower, 'an ' ) === 0 ) {
		$title = substr( $title, 3 );
	} elseif ( strpos( $lower, 'a ' ) === 0 ) {
		$title = substr( $title, 2 );
	}
	return strtolower( trim( $title ) );
}
}

if ( ! function_exists( 'abh_library_calendar_sort_title_rows' ) ) {
function abh_library_calendar_sort_title_rows( $rows ) {
	if ( ! is_array( $rows ) ) {
		return array();
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			$cmp = strcasecmp(
				abh_library_calendar_title_sort_key( $a ),
				abh_library_calendar_title_sort_key( $b )
			);
			if ( $cmp !== 0 ) {
				return $cmp;
			}
			$ay = isset( $a['year'] ) ? (string) $a['year'] : '';
			$by = isset( $b['year'] ) ? (string) $b['year'] : '';
			return strcasecmp( $ay, $by );
		}
	);
	return $rows;
}
}

if ( ! function_exists( 'abh_library_calendar_sort_recent_rows' ) ) {
function abh_library_calendar_sort_recent_rows( $rows ) {
	if ( ! is_array( $rows ) ) {
		return array();
	}
	usort(
		$rows,
		static function ( $a, $b ) {
			$au = isset( $a['updated_at'] ) ? (string) $a['updated_at'] : '';
			$bu = isset( $b['updated_at'] ) ? (string) $b['updated_at'] : '';
			$aa = isset( $a['created_at'] ) ? (string) $a['created_at'] : '';
			$ba = isset( $b['created_at'] ) ? (string) $b['created_at'] : '';
			$akey = $au !== '' ? $au : $aa;
			$bkey = $bu !== '' ? $bu : $ba;
			$cmp  = strcmp( $bkey, $akey );
			if ( $cmp !== 0 ) {
				return $cmp;
			}
			$aid = isset( $a['library_id'] ) ? (int) $a['library_id'] : 0;
			$bid = isset( $b['library_id'] ) ? (int) $b['library_id'] : 0;
			if ( $bid !== $aid ) {
				return $bid - $aid;
			}
			return strcasecmp(
				abh_library_calendar_title_sort_key( $a ),
				abh_library_calendar_title_sort_key( $b )
			);
		}
	);
	return $rows;
}
}

if ( ! function_exists( 'abh_library_viewing_chip_html' ) ) {
function abh_library_viewing_chip_html( $row ) {
	$label  = abh_library_viewing_label( $row );
	$title  = trim( (string) ( isset( $row['title'] ) ? $row['title'] : '' ) );
	$year   = trim( (string) ( isset( $row['year'] ) ? $row['year'] : '' ) );
	$href   = function_exists( 'abh_library_movie_url' ) ? abh_library_movie_url( $row ) : '';
	if ( $href === '' && function_exists( 'abh_library_entry_url' ) ) {
		$href = abh_library_entry_url( $row['library_id'] );
	}
	$format = trim( (string) ( isset( $row['format'] ) ? $row['format'] : '' ) );
	$scheduled = function_exists( 'abh_library_viewing_is_scheduled_row' ) && abh_library_viewing_is_scheduled_row( $row );
	$planned   = function_exists( 'abh_library_viewing_is_planned_row' ) && abh_library_viewing_is_planned_row( $row );
	$entry_id  = isset( $row['library_id'] ) ? (int) $row['library_id'] : ( isset( $row['id'] ) ? (int) $row['id'] : 0 );
	$watch_at  = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
	$undated    = ( $watch_at === '' );
	$year_only  = (bool) preg_match( '/^\d{4}$/', $watch_at );
	$month_only = (bool) preg_match( '/^\d{4}-\d{2}$/', $watch_at );
	$day_dated  = (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $watch_at );
	$chip_attrs = '';
	if ( $entry_id > 0 ) {
		$chip_attrs .= ' data-entry-id="' . esc_attr( (string) $entry_id ) . '"';
	}
	$chip_attrs .= ' data-watched-at="' . esc_attr( $watch_at ) . '"';
	if ( $title !== '' ) {
		$chip_attrs .= ' data-title="' . esc_attr( $title ) . '"';
	}
	if ( $year !== '' ) {
		$chip_attrs .= ' data-year="' . esc_attr( $year ) . '"';
	}
	$html      = '<span class="abh-log-cal-item' . ( $scheduled ? ' is-scheduled' : '' ) . ( $planned ? ' is-planned' : '' ) . ( $undated ? ' is-cal-drag' : '' ) . ( $year_only ? ' is-cal-year-move' : '' ) . ( $month_only ? ' is-cal-month-move' : '' ) . ( $day_dated ? ' is-cal-day-move' : '' ) . '"' . $chip_attrs . '>';
	if ( $entry_id > 0 && ( $undated || $year_only || $month_only || $day_dated ) ) {
		$grip = '<svg viewBox="0 0 12 20" aria-hidden="true" focusable="false"><circle cx="3" cy="4" r="1.5"/><circle cx="9" cy="4" r="1.5"/><circle cx="3" cy="10" r="1.5"/><circle cx="9" cy="10" r="1.5"/><circle cx="3" cy="16" r="1.5"/><circle cx="9" cy="16" r="1.5"/></svg>';
		if ( $undated ) {
			$move = __( 'Move to a year', 'abh' );
		} elseif ( $day_dated ) {
			$move = __( 'Move to another day this month', 'abh' );
		} elseif ( $month_only ) {
			$move = __( 'Move to a date on the calendar', 'abh' );
		} else {
			$move = __( 'Move to another year or no date', 'abh' );
		}
		$html .= '<button type="button" class="abh-log-cal-handle" aria-label="' . esc_attr( $move ) . '">' . $grip . '</button>';
	}
	if ( $href === '' ) {
		$html .= '<span class="abh-log-cal-name">';
	} else {
		$html .= '<a class="abh-log-cal-name" href="' . esc_url( $href ) . '" draggable="false">';
	}
	$html  .= '<span class="abh-log-cal-title">' . esc_html( $title !== '' ? $title : $label ) . '</span>';
	$html .= ( $href === '' ) ? '</span>' : '</a>';
	if ( $year !== '' ) {
		$html .= '<span class="abh-log-cal-item-year"> (' . esc_html( $year ) . ')</span>';
	}
	if ( $format !== '' ) {
		$html .= '<span class="abh-log-cal-format">' . esc_html( $format ) . '</span>';
	}
	if ( function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row ) ) {
		$html .= function_exists( 'abh_loved_mark_html' )
			? abh_loved_mark_html( 'abh-log-cal-rating abh-loved-mark' )
			: '<span class="abh-log-cal-rating abh-loved-mark">Loved</span>';
	}
	if ( $planned ) {
		$timer = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'timer' ) : '';
		$html .= '<span class="abh-log-cal-timer" title="' . esc_attr__( 'Scheduled', 'abh' ) . '">' . $timer
			. '<span class="screen-reader-text">' . esc_html__( 'Scheduled', 'abh' ) . '</span></span>';
	}
	$html .= '</span>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_viewing_more_html' ) ) {
function abh_library_viewing_more_html( $count, $iso ) {
	$extra = (int) $count - 1;
	if ( $extra < 1 ) {
		return '';
	}
	$day_label = date_i18n( 'l, F j', strtotime( $iso . ' 12:00:00' ) );
	$label     = sprintf( 'Show %1$d more film%2$s watched on %3$s', $extra, $extra === 1 ? '' : 's', $day_label );
	return '<button type="button" class="abh-log-cal-more" aria-haspopup="dialog" aria-expanded="false" aria-label="' . esc_attr( $label ) . '">+' . esc_html( number_format_i18n( $extra ) ) . '</button>';
}
}

if ( ! function_exists( 'abh_library_calendar_dots_html' ) ) {
function abh_library_calendar_dots_html( $count ) {
	$count = (int) $count;
	if ( $count < 1 ) {
		return '';
	}
	$dots = min( 2, $count );
	$html = '<span class="abh-log-cal-dots" aria-hidden="true">';
	for ( $i = 0; $i < $dots; $i++ ) {
		$html .= '<span class="abh-log-cal-dot"></span>';
	}
	$html .= '</span>';
	if ( $count > 2 ) {
		$html .= '<span class="abh-log-cal-dot-more">+' . esc_html( (string) ( $count - 2 ) ) . '</span>';
	}
	return $html;
}
}

if ( ! function_exists( 'abh_library_calendar_payload_row' ) ) {
function abh_library_calendar_payload_row( $row ) {
	return array(
		'watched_at'         => isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '',
		'title'              => isset( $row['title'] ) ? (string) $row['title'] : '',
		'year'               => isset( $row['year'] ) ? (string) $row['year'] : '',
		'library_id'         => isset( $row['library_id'] ) ? (int) $row['library_id'] : 0,
		'created_at'         => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
		'updated_at'         => isset( $row['updated_at'] ) ? (string) $row['updated_at'] : '',
		'viewing_created_at' => isset( $row['viewing_created_at'] ) ? (string) $row['viewing_created_at'] : '',
		'chip'               => abh_library_viewing_chip_html( $row ),
		'scheduled'          => ( function_exists( 'abh_library_viewing_is_scheduled_row' ) && abh_library_viewing_is_scheduled_row( $row ) ) ? 1 : 0,
	);
}
}

if ( ! function_exists( 'abh_library_calendar_undated_sort_markup' ) ) {
function abh_library_calendar_undated_sort_markup( $count = 0 ) {
	$off   = (int) $count < 2;
	$html  = '<div class="abh-log-cal-undated-sort' . ( $off ? ' is-sort-off' : '' ) . '" role="group" aria-label="' . esc_attr__( 'Sort', 'abh' ) . '"' . ( $off ? ' aria-disabled="true"' : '' ) . '>';
	$dis   = $off ? ' disabled' : '';
	$html .= '<button type="button" class="abh-log-cal-undated-sort-opt is-current" data-sort="recent" data-sort-a="recent" data-sort-b="recent-up" data-label-a="Added ↓" data-label-b="Added ↑" aria-pressed="true"' . $dis . '>Added ↓</button>';
	$html .= '<button type="button" class="abh-log-cal-undated-sort-opt" data-sort="alpha" data-sort-a="alpha" data-sort-b="alpha-za" data-label-a="A-Z" data-label-b="Z-A" aria-pressed="false"' . $dis . '>A-Z</button>';
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_calendar_move_here_html' ) ) {
function abh_library_calendar_move_here_html() {
	return '<span class="abh-log-cal-move-here" hidden>＋ Move here</span>';
}
}

if ( ! function_exists( 'abh_library_calendar_undate_button_html' ) ) {
function abh_library_calendar_undate_button_html( $from ) {
	$from  = (string) $from;
	$label = sprintf( __( 'Remove from %s', 'abh' ), $from );
	return '<button type="button" class="abh-log-cal-undate" disabled aria-label="' . esc_attr( $label ) . '">Remove<span class="abh-log-cal-undate-from"> from ' . esc_html( $from ) . '</span></button>';
}
}

if ( ! function_exists( 'abh_library_calendar_bucket_count_html' ) ) {
function abh_library_calendar_bucket_count_html( $n ) {
	return '<span class="abh-log-cal-bucket-n"> (' . esc_html( (string) (int) $n ) . ')</span>';
}
}

if ( ! function_exists( 'abh_library_calendar_year_bucket_markup' ) ) {
function abh_library_calendar_year_bucket_markup( $year_key, $rows ) {
	$year_key = (string) $year_key;
	$rows     = is_array( $rows ) ? $rows : array();
	/* translators: %s: year, e.g. "2025" */
	$field = sprintf( __( 'Sometime in %s', 'abh' ), $year_key );
	$html  = '<div class="abh-log-cal-bucket" data-kind="year" data-year="' . esc_attr( $year_key ) . '">';
	$html .= '<div class="abh-log-cal-bucket-head"><h3><span class="abh-log-cal-year-field">' . esc_html( $field ) . '</span>' . abh_library_calendar_bucket_count_html( count( $rows ) ) . '</h3>';
	$html .= '<div class="abh-log-cal-bucket-tools">' . abh_library_calendar_move_here_html() . abh_library_calendar_undated_sort_markup( count( $rows ) ) . '</div></div>';
	$html .= '<div class="abh-log-cal-year-films">';
	foreach ( $rows as $row ) {
		$html .= abh_library_viewing_chip_html( $row );
	}
	$html .= '</div>';
	$html .= '<div class="abh-log-cal-bucket-foot">' . abh_library_calendar_undate_button_html( $year_key ) . '</div>';
	$html .= '<span class="abh-log-cal-year-drop" aria-hidden="true"></span>';
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_calendar_month_bucket_markup' ) ) {
function abh_library_calendar_month_bucket_markup( $month, $rows ) {
	$month = (string) $month;
	$rows  = is_array( $rows ) ? $rows : array();
	if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
		return '';
	}
	try {
		$start = new DateTimeImmutable( $month . '-01', wp_timezone() );
	} catch ( Exception $e ) {
		return '';
	}
	$field  = 'Sometime in <span class="abh-log-cal-month-long">' . esc_html( $start->format( 'F' ) ) . '</span><span class="abh-log-cal-month-abbr">' . esc_html( $start->format( 'M' ) ) . '</span>, ' . esc_html( $start->format( 'Y' ) );
	$html   = '<div class="abh-log-cal-open-month">';
	$html  .= '<div class="abh-log-cal-bucket' . ( $rows ? '' : ' is-cal-empty' ) . '" data-kind="month" data-month="' . esc_attr( $month ) . '">';
	$html  .= '<div class="abh-log-cal-bucket-head"><h3><span class="abh-log-cal-month-field">' . $field . '</span>' . abh_library_calendar_bucket_count_html( count( $rows ) ) . '</h3>';
	$html  .= '<div class="abh-log-cal-bucket-tools">' . abh_library_calendar_move_here_html() . abh_library_calendar_undated_sort_markup( count( $rows ) ) . '</div></div>';
	$html  .= '<div class="abh-log-cal-month-films">';
	foreach ( $rows as $row ) {
		$html .= abh_library_viewing_chip_html( $row );
	}
	$html .= '</div>';
	$html .= '<div class="abh-log-cal-bucket-foot">' . abh_library_calendar_undate_button_html( $start->format( 'F, Y' ) ) . '</div>';
	$html .= '<span class="abh-log-cal-month-drop" aria-hidden="true"></span>';
	$html .= '</div></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_viewings_table_markup' ) ) {
function abh_library_viewings_table_markup( $items, $month = '' ) {
	if ( $month === '' && function_exists( 'abh_library_requested_calendar_month' ) ) {
		$month = abh_library_requested_calendar_month();
	}
	if ( $month === '' ) {
		$month = wp_date( 'Y-m' );
	}
	$by_day      = array();
	$month_only  = array();
	$years       = array();
	$undated     = array();
	$month_year  = substr( $month, 0, 4 );
	$show_past   = function_exists( 'abh_library_show_past_schedules' ) && abh_library_show_past_schedules();
	if ( ! $show_past && function_exists( 'abh_library_viewing_is_expired_schedule' ) ) {
		$kept = array();
		foreach ( (array) $items as $row ) {
			$created = isset( $row['viewing_created_at'] ) ? $row['viewing_created_at'] : ( isset( $row['created_at'] ) ? $row['created_at'] : null );
			if ( abh_library_viewing_is_expired_schedule( isset( $row['watched_at'] ) ? $row['watched_at'] : '', $created ) ) {
				continue;
			}
			$kept[] = $row;
		}
		$items = $kept;
	}
	foreach ( (array) $items as $row ) {
		$date = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			if ( substr( $date, 0, 7 ) !== $month ) {
				continue;
			}
			$day = substr( $date, 8, 2 );
			if ( ! isset( $by_day[ $day ] ) ) {
				$by_day[ $day ] = array();
			}
			$by_day[ $day ][] = $row;
		} elseif ( preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
			if ( $date === $month ) {
				$month_only[] = $row;
			}
		} elseif ( preg_match( '/^\d{4}$/', $date ) ) {
			if ( $date !== $month_year ) {
				continue;
			}
			if ( ! isset( $years[ $date ] ) ) {
				$years[ $date ] = array();
			}
			$years[ $date ][] = $row;
		} elseif ( $date === '' ) {
			$lid = isset( $row['library_id'] ) ? (int) $row['library_id'] : 0;
			if ( $lid > 0 && isset( $undated[ $lid ] ) ) {
				continue;
			}
			$row['format'] = '';
			if ( $lid > 0 ) {
				$undated[ $lid ] = $row;
			} else {
				$undated[] = $row;
			}
		}
	}
	if ( function_exists( 'abh_library_calendar_sort_day_rows' ) ) {
		foreach ( $by_day as $day_key => $day_rows ) {
			$by_day[ $day_key ] = abh_library_calendar_sort_day_rows( $day_rows );
		}
	}
	if ( function_exists( 'abh_library_calendar_sort_title_rows' ) ) {
		$sort_loose = function_exists( 'abh_library_calendar_sort_recent_rows' )
			? 'abh_library_calendar_sort_recent_rows'
			: 'abh_library_calendar_sort_title_rows';
		$month_only = $sort_loose( $month_only );
		foreach ( $years as $year_key => $year_rows ) {
			$years[ $year_key ] = $sort_loose( $year_rows );
		}
		$undated = $sort_loose( array_values( $undated ) );
	} else {
		$undated = array_values( $undated );
	}
	try {
		$start = new DateTimeImmutable( $month . '-01', wp_timezone() );
	} catch ( Exception $e ) {
		$start = new DateTimeImmutable( wp_date( 'Y-m' ) . '-01', wp_timezone() );
		$month = $start->format( 'Y-m' );
	}
	$days_in_month = (int) $start->format( 't' );
	$lead          = (int) $start->format( 'w' );
	$today         = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$now_month     = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today( 'Y-m' ) : wp_date( 'Y-m' );
	$month_name    = date_i18n( 'F', strtotime( $month . '-15 12:00:00' ) );
	$heading       = $month_name . ' ' . $month_year;
	$max_month     = function_exists( 'abh_library_calendar_max_month' ) ? abh_library_calendar_max_month( get_current_user_id(), $show_past ) : $now_month;
	$year_min      = 1888;
	$year_max      = function_exists( 'abh_library_watched_at_max_year' ) ? (int) abh_library_watched_at_max_year() : ( (int) wp_date( 'Y' ) + 5 );
	$html          = '<div class="abh-log-calendar" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '" data-month="' . esc_attr( $month ) . '" data-now="' . esc_attr( $now_month ) . '" data-today="' . esc_attr( $today ) . '" data-max-month="' . esc_attr( $max_month ) . '" data-year-min="' . esc_attr( (string) $year_min ) . '" data-year-max="' . esc_attr( (string) $year_max ) . '">';
	$stats         = function_exists( 'abh_library_calendar_stat_counts' )
		? abh_library_calendar_stat_counts( get_current_user_id(), $show_past )
		: array(
			'dated'     => 0,
			'scheduled' => 0,
			'undated'   => 0,
		);
	$undated_n = max( isset( $stats['undated'] ) ? (int) $stats['undated'] : 0, count( $undated ) );
	$html .= '<div class="abh-log-cal-card"><div class="abh-log-cal-card-stroke" aria-hidden="true"><div class="abh-log-cal-card-edge"></div></div>';
	$html .= '<div class="abh-log-cal-bucket" data-kind="cal">';
	$html .= '<div class="abh-log-cal-weekdays" aria-hidden="true">';
	$weekdays = array(
		array( 'Sun', 'S' ),
		array( 'Mon', 'M' ),
		array( 'Tue', 'T' ),
		array( 'Wed', 'W' ),
		array( 'Thu', 'T' ),
		array( 'Fri', 'F' ),
		array( 'Sat', 'S' ),
	);
	foreach ( $weekdays as $wd ) {
		$html .= '<span><span class="abh-log-cal-wd-full">' . esc_html( $wd[0] ) . '</span><span class="abh-log-cal-wd-short">' . esc_html( $wd[1] ) . '</span></span>';
	}
	$html .= '</div>';
	$html .= '<div class="abh-log-cal-days" role="grid" aria-label="' . esc_attr( $heading ) . '">';
	for ( $i = 0; $i < $lead; $i++ ) {
		$html .= '<div class="abh-log-cal-day is-pad"></div>';
	}
	for ( $d = 1; $d <= $days_in_month; $d++ ) {
		$key   = sprintf( '%02d', $d );
		$iso   = $month . '-' . $key;
		$class = 'abh-log-cal-day';
		if ( $iso === $today ) {
			$class .= ' is-today';
		}
		$day_items = isset( $by_day[ $key ] ) ? $by_day[ $key ] : array();
		if ( $day_items ) {
			$class .= ' is-filled';
		}
		$html .= '<div class="' . esc_attr( $class ) . '" data-date="' . esc_attr( $iso ) . '" data-count="' . esc_attr( (string) count( $day_items ) ) . '">';
		$html .= '<span class="abh-log-cal-num">' . esc_html( (string) $d ) . '</span>';
		$html .= abh_library_calendar_dots_html( count( $day_items ) );
		if ( $day_items ) {
			// A crowded day clips its list to the cell height, so the cell
			// shows its first film only and a More… opener reveals the rest in
			// a popup. Keeping the opener off the film links leaves those free
			// to navigate, on a phone tap and on a keyboard alike.
			$html .= abh_library_viewing_chip_html( $day_items[0] );
			if ( count( $day_items ) > 1 ) {
				$html .= abh_library_viewing_more_html( count( $day_items ), $iso );
			}
		}
		$html .= '</div>';
	}
	$html .= '</div>';
	$html .= abh_library_calendar_past_filter_markup( $month );
	$html .= '</div></div>';
	$html .= '<div class="abh-log-cal-agenda" hidden></div>';
	$html .= '<div class="abh-log-cal-assign" hidden>';
	$html .= '<div class="abh-log-cal-assign-label"><span class="abh-log-cal-assign-count">0</span> films selected</div>';
	$html .= '<div class="abh-log-cal-assign-btns">';
	$html .= '<button type="button" class="abh-log-cal-assign-today is-gold">Today</button>';
	$html .= '<button type="button" class="abh-log-cal-assign-date">Pick date</button>';
	$html .= '<button type="button" class="abh-log-cal-assign-month">This month</button>';
	$html .= '<button type="button" class="abh-log-cal-assign-year" hidden>This year</button>';
	$html .= '<button type="button" class="abh-log-cal-assign-reschedule" hidden>Reschedule</button>';
	$html .= '<button type="button" class="abh-log-cal-assign-remove" hidden>Remove</button>';
	$html .= '<button type="button" class="abh-log-cal-assign-undate" hidden>Remove date</button>';
	$html .= '</div></div>';
	$open_year = substr( $month, 0, 4 );
	if ( ! isset( $years[ $open_year ] ) ) {
		$years[ $open_year ] = array();
	}
	$html .= '<div class="abh-log-cal-extras">';
	$html .= abh_library_calendar_month_bucket_markup( $month, $month_only );
	$html .= '<div class="abh-log-cal-open-year">';
	$html .= abh_library_calendar_year_bucket_markup( $open_year, $years[ $open_year ] );
	$html .= '</div>';
	if ( $undated ) {
		$html .= '<div class="abh-log-cal-bucket" data-kind="undated">';
		$html .= '<div class="abh-log-cal-bucket-head"><h3>No watch date (' . esc_html( (string) (int) $undated_n ) . ')</h3>';
		$html .= '<div class="abh-log-cal-bucket-tools">';
		$html .= abh_library_calendar_move_here_html();
		$html .= abh_library_calendar_undated_sort_markup( (int) $undated_n );
		$html .= '</div></div>';
		$html .= '<div class="abh-log-cal-undated-body">';
		$html .= '<div class="abh-log-cal-undated-films">';
		foreach ( $undated as $row ) {
			$html .= abh_library_viewing_chip_html( $row );
		}
		$html .= '</div></div></div>';
	}
	$html .= '</div>';
	if ( ! $items && abh_library_search_query() === '' ) {
		$html .= '<p class="library-search-empty">No watched films yet. Mark a movie watched in your journal to start the list.</p>';
	}
	$payload        = array();
	$payload_by_day = array();
	$payload_loose  = array();
	foreach ( (array) $items as $row ) {
		$date = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			if ( ! isset( $payload_by_day[ $date ] ) ) {
				$payload_by_day[ $date ] = array();
			}
			$payload_by_day[ $date ][] = $row;
		} else {
			if ( $date === '' ) {
				$lid = isset( $row['library_id'] ) ? (int) $row['library_id'] : 0;
				if ( $lid > 0 && isset( $payload_loose[ 'u' . $lid ] ) ) {
					continue;
				}
				$row['format'] = '';
				if ( $lid > 0 ) {
					$payload_loose[ 'u' . $lid ] = $row;
					continue;
				}
			}
			$payload_loose[] = $row;
		}
	}
	$payload_loose = array_values( $payload_loose );
	if ( function_exists( 'abh_library_calendar_sort_day_rows' ) ) {
		foreach ( $payload_by_day as $day_key => $day_rows ) {
			$payload_by_day[ $day_key ] = abh_library_calendar_sort_day_rows( $day_rows );
		}
	}
	ksort( $payload_by_day );
	foreach ( $payload_by_day as $day_rows ) {
		foreach ( $day_rows as $row ) {
			$payload[] = abh_library_calendar_payload_row( $row );
		}
	}
	if ( function_exists( 'abh_library_calendar_sort_title_rows' ) ) {
		$payload_loose = abh_library_calendar_sort_title_rows( $payload_loose );
	}
	foreach ( $payload_loose as $row ) {
		$payload[] = abh_library_calendar_payload_row( $row );
	}
	$html .= '<script type="application/json" id="abh-log-cal-data">' . wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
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
function abh_library_entry_markup( $row ) {
	$title = trim( (string) $row['title'] );
	$year  = trim( (string) $row['year'] );
	$label = $title !== '' ? $title : 'Movie';
	$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
	$movie  = isset( $row['permalink'] ) ? (string) $row['permalink'] : '';
	$notes  = function_exists( 'abh_format_notes_html' ) ? abh_format_notes_html( $row['notes'] ) : esc_html( $row['notes'] );
	$chips  = function_exists( 'abh_format_chips_html' ) ? abh_format_chips_html( $row['formats'] ) : '';
	$html   = '<div class="saved-movie-card">';
	$html  .= '<div class="saved-movie-poster">';
	if ( $movie !== '' ) {
		$html .= '<a href="' . esc_url( $movie ) . '" data-tooltip="View public page" aria-label="' . esc_attr( 'View public page for ' . $label ) . '">';
	}
	if ( $poster !== '' ) {
		$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $label ) . ' poster" />';
	}
	if ( $movie !== '' ) {
		$html .= '</a>';
	}
	$html .= '</div><div class="saved-movie-details">';
	$html .= '<p class="saved-movie-kicker">Private</p>';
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
	if ( $movie !== '' ) {
		$html .= '<p class="saved-movie-public"><a href="' . esc_url( $movie ) . '">View public page</a></p>';
	}
	$html .= abh_library_movie_facts_markup( $row );
	$html .= '<div class="journal-meta">';
	$edit_id = (int) $row['id'];
	if ( ! empty( $row['watched'] ) ) {
		$html .= '<button type="button" class="journal-status journal-status-watched abh-library-edit" data-entry-id="' . $edit_id . '">Saw it</button>';
	} else {
		$html .= '<button type="button" class="journal-status abh-library-edit" data-entry-id="' . $edit_id . '">Unwatched</button>';
	}
	if ( function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $row ) ) {
		$html .= function_exists( 'abh_loved_mark_html' )
			? abh_loved_mark_html( 'movie-rating abh-loved-mark' )
			: '<div class="movie-rating abh-loved-mark">Loved</div>';
	}
	$html .= '</div>';
	$viewings_html = function_exists( 'abh_library_viewings_markup' ) ? abh_library_viewings_markup( isset( $row['viewings'] ) ? $row['viewings'] : array(), 'Log', isset( $row['notes'] ) ? $row['notes'] : '' ) : '';
	if ( $viewings_html !== '' ) {
		$html .= $viewings_html;
	} elseif ( $chips !== '' ) {
		$html .= '<div class="journal-formats">' . $chips . '</div>';
	}
	if ( $viewings_html === '' && $notes !== '' ) {
		$html .= '<div class="movie-notes"><strong>Notebook</strong><div class="movie-notes-text">' . $notes . '</div></div>';
	}
	$html .= '<div class="movie-actions">';
	$html .= '<button type="button" class="abh-submit button abh-library-edit abh-gold-hover" data-entry-id="' . (int) $row['id'] . '">Edit entry</button> ';
	$html .= '<button type="button" class="abh-remove-library abh-library-remove-link" data-entry-id="' . (int) $row['id'] . '">Clear</button>';
	$html .= '</div></div></div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_split_section_markup' ) ) {
function abh_library_split_section_markup( $title, $items, $data, $page_arg, $aria ) {
	if ( ! $items ) {
		return '';
	}
	$html  = '<section class="abh-library-split" aria-label="' . esc_attr( $aria ) . '">';
	if ( $title !== '' ) {
		$html .= '<h2 class="abh-library-split-title">' . esc_html( $title ) . '</h2>';
	}
	$html .= abh_library_grid_markup( $items );
	$pages = isset( $data['pages'] ) ? (int) $data['pages'] : 0;
	$page  = isset( $data['page'] ) ? (int) $data['page'] : 1;
	if ( $pages > 1 ) {
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( array( $page_arg => '%#%' ) ) ),
				'format'    => '',
				'current'   => max( 1, $page ),
				'total'     => $pages,
				'type'      => 'list',
				'prev_text' => 'Previous',
				'next_text' => 'Next',
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-library-pages" aria-label="' . esc_attr( $title . ' pages' ) . '">' . $links . '</nav>';
		}
	}
	$html .= '</section>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_shortcode' ) ) {
function abh_library_shortcode() {
	if ( ! is_user_logged_in() ) {
		return '<p class="library-search-empty">Sign in to see your library.</p>';
	}
	if ( abh_library_is_collection_view() ) {
		return function_exists( 'abh_collection_markup' ) ? abh_collection_markup() : '';
	}
	if ( abh_library_is_missing_view() ) {
		return function_exists( 'abh_missing_editions_markup' ) ? abh_missing_editions_markup() : '';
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
			return '<p class="library-search-empty">That journal entry was not found. <a href="' . esc_url( abh_library_desk_url() ) . '">Return to Library</a></p>';
		}
		return abh_library_entry_markup( $row );
	}
	if ( function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab() ) {
		$html = '<div class="abh-library-wrap abh-mystuff-pinboard">';
		$html .= function_exists( 'abh_library_pins_markup' ) ? abh_library_pins_markup() : '';
		$html .= '</div>';
		return $html;
	}
	if ( function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab() ) {
		return abh_library_journal_index_markup();
	}
	if ( function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view() ) {
		return function_exists( 'abh_member_services_markup' ) ? abh_member_services_markup() : '';
	}
	if ( function_exists( 'abh_library_is_movies_desk' ) && abh_library_is_movies_desk() ) {
		return abh_library_movies_desk_markup();
	}
	if ( function_exists( 'abh_library_is_shelf' ) && abh_library_is_shelf() ) {
		return abh_shelf_shortcode();
	}
	$filters = abh_library_query_filters();
	if ( abh_library_is_viewings_view() ) {
		if ( ! function_exists( 'abh_library_viewings_query' ) ) {
			return '';
		}
		$all  = abh_library_viewings_query( array_merge( $filters, array( 'month' => '', 'page' => 1, 'per_page' => 500 ) ) );
		$html = '<div class="abh-library-wrap abh-library-viewings-mode" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '">';
		$html .= abh_library_viewings_table_markup( isset( $all['items'] ) ? $all['items'] : array(), isset( $filters['month'] ) ? $filters['month'] : '' );
		$data = $all;
	} else {
		if ( ! function_exists( 'abh_library_query' ) ) {
			return '';
		}
		$split = ! empty( $filters['sort'] ) && ( $filters['sort'] === 'watched-down' || $filters['sort'] === 'watched-up' );
		$html  = '<div class="abh-library-wrap" data-count="' . (int) ( function_exists( 'abh_library_sort_listing_count' ) ? abh_library_sort_listing_count() : 0 ) . '" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '">';
		if ( $split ) {
			$page        = isset( $filters['page'] ) ? max( 1, (int) $filters['page'] ) : 1;
			$per         = isset( $filters['per_page'] ) ? max( 1, (int) $filters['per_page'] ) : 36;
			$offset      = ( $page - 1 ) * $per;
			$dated_count = abh_library_query(
				array_merge(
					$filters,
					array(
						'dated'      => '1',
						'count_only' => true,
					)
				)
			);
			$added_count = abh_library_query(
				array_merge(
					$filters,
					array(
						'dated'      => '0',
						'sort'       => 'updated-down',
						'count_only' => true,
					)
				)
			);
			$dated_total = isset( $dated_count['total'] ) ? (int) $dated_count['total'] : 0;
			$added_total = isset( $added_count['total'] ) ? (int) $added_count['total'] : 0;
			$dated       = array( 'items' => array(), 'total' => $dated_total, 'pages' => 0 );
			$added       = array( 'items' => array(), 'total' => $added_total, 'pages' => 0 );
			if ( $offset < $dated_total ) {
				$dated_take = min( $per, $dated_total - $offset );
				$dated      = abh_library_query(
					array_merge(
						$filters,
						array(
							'dated'    => '1',
							'offset'   => $offset,
							'per_page' => $dated_take,
						)
					)
				);
				$dated['total'] = $dated_total;
				$remain         = $per - $dated_take;
				if ( $remain > 0 && $added_total > 0 ) {
					$added = abh_library_query(
						array_merge(
							$filters,
							array(
								'dated'    => '0',
								'sort'     => 'updated-down',
								'offset'   => 0,
								'per_page' => $remain,
							)
						)
					);
					$added['total'] = $added_total;
				}
			} elseif ( $added_total > 0 ) {
				$added = abh_library_query(
					array_merge(
						$filters,
						array(
							'dated'    => '0',
							'sort'     => 'updated-down',
							'offset'   => $offset - $dated_total,
							'per_page' => $per,
						)
					)
				);
				$added['total'] = $added_total;
			}
			$html .= abh_library_split_section_markup(
				'',
				isset( $dated['items'] ) ? $dated['items'] : array(),
				array_merge( $dated, array( 'pages' => 0 ) ),
				'pg',
				'Films with a watch date'
			);
			$html .= abh_library_split_section_markup(
				'No watch date',
				isset( $added['items'] ) ? $added['items'] : array(),
				array_merge( $added, array( 'pages' => 0 ) ),
				'pg',
				'Films without a watch date, most recently marked first'
			);
			$combined = $dated_total + $added_total;
			$data     = array(
				'page'  => $page,
				'pages' => $combined > 0 ? (int) ceil( $combined / $per ) : 0,
			);
		} else {
			$data  = abh_library_query( $filters );
		$html .= abh_library_grid_markup( $data['items'] );
	}
		}
	if ( ! empty( $data['pages'] ) && $data['pages'] > 1 && ! abh_library_is_viewings_view() ) {
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( array( 'pg' => '%#%' ) ) ),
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
		if ( is_admin() ) {
			return;
		}
		/* Conjure UI */
		$css  = 'body:has(.abh-conjure) .controls-bar{margin-bottom:8px;}';
		$css .= '.abh-conjure{position:relative;display:flex;flex-direction:column;align-items:stretch;clear:both;width:100%;margin:0 0 24px 0;padding:0;}';
		$css .= '.abh-conjure-header{margin:0 0 8px 0;width:100%;float:none;}';
		$css .= '.abh-conjure-title{margin:0;font-size:1.1rem;font-weight:700;color:#F4C15A;float:none;}';
		$css .= '.abh-conjure-lede{display:none;}';
		$css .= '.abh-conjure-cloud{position:relative;width:100%;}';
		$css .= '.abh-conjure-orbit{position:relative;margin:0 auto 16px;min-height:140px;width:100%;max-width:100%;overflow:visible;}';
		$css .= '.abh-conjure-hub{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);z-index:3;display:flex;align-items:center;justify-content:center;pointer-events:none;overflow:visible;}';
		$css .= '.abh-conjure-hub .abh-conjure-btn{pointer-events:auto;}';
		$css .= '.abh-conjure-tools{position:absolute;top:0;left:0;width:var(--abh-orbit-size,66%);height:var(--abh-orbit-size,66%);margin:0;transform:none;box-sizing:border-box;padding:0;z-index:8;pointer-events:none;}';
		$css .= '.abh-conjure-advanced{display:flex;flex-direction:column;align-items:center;width:100%;margin:0 0 8px;padding:0;border:0;background:transparent;box-sizing:border-box;flex:0 0 auto;position:relative;z-index:6;}';
		$css .= '.abh-conjure-advanced-toggle{display:inline-flex;align-items:center;gap:7px;margin:0;padding:4px 0;list-style:none;cursor:pointer;color:#8aa0ae;font-family:inherit;font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;line-height:1.2;user-select:none;}';
		$css .= '.abh-conjure-advanced-toggle::-webkit-details-marker{display:none;}';
		$css .= '.abh-conjure-advanced-toggle::after{content:"";width:0;height:0;border-left:4px solid transparent;border-right:4px solid transparent;border-top:5px solid currentColor;transform:translateY(1px);transition:transform .15s;}';
		$css .= '.abh-conjure-advanced[open] .abh-conjure-advanced-toggle{color:#F4C15A;}';
		$css .= '.abh-conjure-advanced[open] .abh-conjure-advanced-toggle::after{transform:translateY(1px) rotate(180deg);}';
		$css .= '.abh-conjure-advanced-toggle:hover,.abh-conjure-advanced-toggle:focus-visible{color:#F4C15A;outline:none;}';
		$css .= '.abh-conjure-advanced-body{align-self:stretch;width:100%;max-width:100%;box-sizing:border-box;padding:10px 0 4px;}';
		$css .= '.abh-conjure-scope{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 12px;width:100%;margin:0 0 10px;padding:0;box-sizing:border-box;position:relative;z-index:0;}';
		$css .= '.abh-conjure-scope-avail{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:6px;}';
		$css .= '.abh-conjure-scope-btn{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;gap:6px;margin:0;padding:5px 11px;border:1.5px solid #2d4452;border-radius:18px;background:transparent;color:#8aa0ae;font-family:inherit;font-size:.72rem;font-weight:600;line-height:1;white-space:nowrap;cursor:pointer;transition:border-color .15s,color .15s,background .15s;}';
		$css .= '.abh-conjure-scope-btn:hover,.abh-conjure-scope-btn:focus-visible{border-color:#4a6575;color:#e8eff4;outline:none;}';
		$css .= '.abh-conjure-scope-btn[aria-pressed="true"]{border-color:#F4C15A;background:#F4C15A;color:#182533;}';
		$css .= '.abh-conjure-scope-btn .abh-avail-icon{width:14px;height:14px;color:currentColor;flex:0 0 14px;}';
		$css .= '.abh-conjure-scope-btn .abh-avail-icon svg{width:14px;height:14px;}';
		$css .= '.abh-conjure-scope-btn .abh-avail-icon--hunt::before{width:14px;height:14px;}';
		$css .= '.abh-conjure-includes{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:2px;width:max-content;max-width:100%;margin:0 auto 10px;padding:3px;border:1px solid #3d5563;border-radius:999px;background:#162129;box-sizing:border-box;}';
		$css .= '.abh-conjure-include{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;height:32px;margin:0;padding:0 12px;border:0;border-radius:999px;background:transparent;color:#9aafbb;font-family:inherit;font-size:.78rem;font-weight:700;line-height:1;white-space:nowrap;cursor:pointer;box-shadow:none;}';
		$css .= '.abh-conjure-include.is-current,.abh-conjure-include[aria-pressed="true"]{background:#F4C15A;color:#182533;}';
		$css .= '.abh-conjure-include:hover,.abh-conjure-include:focus,.abh-conjure-include:focus-visible{outline:none;}';
		$css .= '.abh-conjure-include:not(.is-current):hover,.abh-conjure-include:not(.is-current):focus-visible{color:#F4C15A;}';
		$css .= '.abh-conjure-lede-fill,.abh-conjure-lede-featured,.abh-conjure-lede-seen-only,.abh-conjure-lede-featured-seen{display:none;}';
		$css .= '.abh-conjure.is-featured-fill .abh-conjure-lede-stack,.abh-conjure.is-seen-only .abh-conjure-lede-stack,.abh-conjure.is-featured-seen .abh-conjure-lede-stack{display:none;}';
		$css .= '.abh-conjure.is-featured-fill .abh-conjure-lede-fill{display:inline;}';
		$css .= '.abh-conjure.is-seen-only .abh-conjure-lede-seen-only{display:inline;}';
		$css .= '.abh-conjure.is-featured-seen .abh-conjure-lede-featured-seen{display:inline;}';
		$css .= '.abh-conjure.is-including-featured .abh-conjure-lede-featured{display:inline;}';
		$css .= '.abh-conjure.is-including-seen .abh-conjure-lede-seen{display:inline;}';
		$css .= '.abh-conjure-services-note{width:100%;margin:2px 0 10px;padding:0 8px;box-sizing:border-box;text-align:center;color:#8aa0ae;font-size:.72rem;font-weight:600;line-height:1.4;}';
		$css .= '.abh-conjure-services-note[hidden]{display:none!important;}';
		$css .= '.abh-conjure-services-note a,.abh-conjure-empty a{color:#F4C15A;font-weight:700;text-decoration:none;}';
		$css .= '.abh-conjure-services-note a:hover,.abh-conjure-services-note a:focus-visible,.abh-conjure-empty a:hover,.abh-conjure-empty a:focus-visible{text-decoration:underline;outline:none;}';
		$css .= '.abh-conjure-sliders,.abh-conjure-tone,.abh-conjure-scare,.abh-conjure-years{display:none;}';
		$css .= '.abh-conjure.is-awaiting .abh-conjure-advanced{margin:0 0 8px;}';
		$css .= '.abh-conjure.is-awaiting .abh-conjure-orbit{min-height:120px;}';
		$css .= '.abh-conjure-filters{margin:0;}';
		$css .= '.abh-conjure-row{display:block;}';
		$css .= '.abh-conjure-pills{position:relative;margin:0 auto;}';
		$css .= '.abh-conjure-pill{appearance:none;border:1.5px solid #2d4452;background:transparent;color:#8aa0ae;font-family:inherit;font-size:calc(.9rem * var(--abh-pill-scale,1));font-weight:600;padding:calc(7px * var(--abh-pill-scale,1)) calc(14px * var(--abh-pill-scale,1));border-radius:999px;cursor:pointer;transition:border-color .15s,color .15s,background .15s;line-height:1;display:inline-flex;align-items:center;gap:6px;white-space:nowrap;position:absolute;left:50%;top:50%;z-index:1;}';
		$css .= '.abh-conjure-pill:hover{border-color:#4a6575;color:#e8eff4;z-index:2;}';
		$css .= '.abh-conjure-pill.is-active{border-color:#F4C15A;background:rgba(244,193,90,.12);color:#F4C15A;z-index:2;}';
		$css .= '.abh-conjure-tile-pills{display:flex;flex-wrap:wrap;gap:4px;margin:8px 0 0;flex:0 0 auto;overflow:visible;}';
		$css .= '.abh-conjure-tile-pills .abh-conjure-pill{position:static;left:auto;top:auto;transform:none!important;float:none!important;flex:0 0 auto;height:auto;cursor:pointer;padding:4px 9px;font-size:.62rem;line-height:1.25;pointer-events:auto;visibility:visible!important;background:transparent;color:#8aa0ae;border-color:#2d4452;}';
		$css .= '.abh-conjure-tile-pills .abh-conjure-pill.is-active{border-color:#F4C15A;background:rgba(244,193,90,.12);color:#F4C15A;}';
		$css .= '.abh-conjure-tile-pills .abh-conjure-pill:hover{border-color:#F4C15A;color:#F4C15A;}';
		$css .= '.abh-conjure-btn{appearance:none;border:0!important;background:transparent!important;color:#13202A!important;font-family:inherit;font-size:.72rem!important;font-weight:700!important;letter-spacing:.02em;width:92px;height:92px;padding:0;border-radius:50%;cursor:pointer;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;line-height:1.1;text-align:center;transition:opacity .15s,transform .15s,box-shadow .2s;box-shadow:none;overflow:hidden;}';
		$css .= function_exists( 'abh_conjure_aperture_css' ) ? abh_conjure_aperture_css() : ( function_exists( 'abh_conjure_reel_css' ) ? abh_conjure_reel_css() : '' );
		$css .= '.abh-conjure-btn{position:relative;}';
		$css .= '.abh-conjure-btn .abh-conjure-wand{width:100%;height:100%;flex-basis:auto;z-index:2;}';
		$css .= '.abh-conjure-hub .abh-conjure-bolt{width:28px;height:28px;color:#fff;}';
		$css .= '.abh-conjure-btn:disabled{opacity:.4;cursor:default;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-btn:disabled{opacity:1;cursor:default;}';
		$css .= '.abh-conjure-btn:not(:disabled):hover,.abh-conjure-btn:not(:disabled):focus-visible{opacity:.92;transform:scale(1.04);box-shadow:0 0 0 2px #F4C15A;}';
		$css .= '.abh-conjure-locked-note{display:none;max-width:22rem;margin:0 auto 16px;padding:0 12px;color:#c5d4dc;font-size:1rem;font-weight:500;line-height:1.45;text-align:center;}';
		$css .= '.abh-conjure-locked-note p{margin:0 0 10px;}';
		$css .= '.abh-conjure-locked-note a{color:#F4C15A;font-weight:700;text-decoration:none;}';
		$css .= '.abh-conjure-locked-note a:hover,.abh-conjure-locked-note a:focus-visible{text-decoration:underline;outline:none;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-locked-note{display:block;position:absolute;left:50%;top:50%;z-index:4;margin:0;transform:translate(-50%,58px);padding:12px 16px;border-radius:14px;background:rgba(16,26,34,.78);-webkit-backdrop-filter:blur(8px);backdrop-filter:blur(8px);}';
		$css .= '.abh-conjure.is-locked .abh-conjure-advanced,.abh-conjure.is-locked .abh-conjure-filters,.abh-conjure.is-locked .abh-conjure-tools{display:none;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-results{display:none!important;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-locked-note{display:none!important;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-cloud{position:relative;display:flex;align-items:center;justify-content:center;min-height:360px;}';
		$css .= '.abh-conjure-locked-preview{display:none;position:absolute;inset:0;z-index:1;overflow:visible;pointer-events:none;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-locked-preview{display:flex;align-items:center;justify-content:center;opacity:.52;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pills{position:relative;margin:0 auto;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pill{cursor:default;pointer-events:none;}';
		$css .= '.abh-conjure:not(.is-locked) .abh-conjure-locked-preview{display:none!important;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-orbit{position:relative;z-index:2;margin:0 auto;overflow:visible;min-height:92px;}';
		$css .= '.abh-conjure.is-locked .abh-conjure-hub{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);pointer-events:auto;z-index:3;}';
		$css .= '.abh-conjure-locked-note[hidden]{display:none!important;}';
		$css .= '.abh-conjure-btn .abh-conjure-wand,.abh-conjure-btn .abh-conjure-dice{position:relative;display:block;width:100%;height:100%;flex:0 0 auto;color:#13202A;}';
		$css .= '.abh-conjure-btn .abh-conjure-wand img:not(.abh-iris-strip){position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none;}';
		$css .= '.abh-conjure.is-casting .abh-conjure-aperture{animation:abh-iris-cast .95s cubic-bezier(.15,.75,.25,1) forwards;}';
		$css .= '.abh-conjure-btn .abh-conjure-wand-cast{opacity:0;}';
		$css .= '.abh-conjure-random,.abh-conjure-clear{appearance:none;position:absolute;float:none!important;pointer-events:auto;display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;margin:0;padding:0;border:1.5px solid #2d4452;border-radius:50%;background:transparent;color:#8aa0ae;font-family:inherit;cursor:pointer;transition:border-color .15s,color .15s,transform .15s;}';
		$css .= '.abh-conjure-random{left:0;top:0;transform:none;}';
		$css .= '.abh-conjure-clear{right:0;left:auto;top:0;transform:none;}';
		$css .= '.abh-conjure-random svg,.abh-conjure-clear svg{display:block;width:24px;height:24px;}';
		$css .= '.abh-conjure-random:hover,.abh-conjure-clear:hover{border-color:#F4C15A;color:#F4C15A;transform:scale(1.06);}';
		$css .= '.abh-conjure-random:disabled{opacity:.4;cursor:default;}';
		$css .= '.abh-conjure-random:disabled:hover{border-color:#2d4452;color:#8aa0ae;transform:none;}';
		// The circles set display:inline-flex, which would otherwise out-shout the
		// browser's [hidden]{display:none}: Clear would never leave the orbit.
		$css .= '.abh-conjure-clear[hidden],.abh-conjure-random[hidden]{display:none;}';
		$css .= '.abh-conjure-sparkles{position:absolute;inset:0;pointer-events:none;z-index:4;overflow:visible;}';
		$css .= '.abh-conjure-spark{position:absolute;left:50%;top:50%;width:5px;height:5px;margin:-2px 0 0 -2px;border-radius:50%;background:#F4C15A;box-shadow:0 0 8px 2px rgba(244,193,90,.85);opacity:0;animation:abh-spark .75s ease-out forwards;}';
		$css .= '.abh-conjure-spark.is-star{width:9px;height:9px;margin:-4px 0 0 -4px;border-radius:0;background:transparent;box-shadow:none;clip-path:polygon(50% 0,62% 38%,100% 50%,62% 62%,50% 100%,38% 62%,0 50%,38% 38%);background:#F4EFE2;}';
		// Cast: word ring clockwise; pills then fade so sparkles can rise from center.
		$css .= '.abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pills{animation:abh-orbit-cast .95s cubic-bezier(.15,.75,.25,1) forwards;transform-origin:center center;pointer-events:none;will-change:transform,opacity,filter;}';
		$css .= '.abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pill{animation:none;}';
		$css .= '.abh-conjure.is-casting .abh-conjure-tools{opacity:0;transition:opacity .28s ease;pointer-events:none;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-filters{display:none;}';
		$css .= '.abh-conjure.is-revealed{position:relative;}';
		$css .= '.abh-conjure.is-revealed > .abh-conjure-advanced{display:flex;align-items:flex-start;width:100%;margin:0 0 8px;padding-right:min(40rem,calc(100% - 8.25rem));box-sizing:border-box;}';
		$css .= '.abh-conjure.is-revealed > .abh-conjure-includes{position:absolute;top:0;right:0;z-index:12;width:min(38rem,calc(100% - 8.25rem));max-width:none;margin:0;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-include{flex:1 1 0;}';
		$css .= '.abh-conjure-rail .abh-conjure-includes{display:flex;flex-direction:column;flex-wrap:nowrap;align-items:stretch;gap:2px;width:100%;max-width:none;height:auto;margin:0;padding:0;border:0;border-radius:0;background:transparent;}';
		$css .= '.abh-conjure-rail .abh-conjure-include,.abh-conjure.is-revealed .abh-conjure-rail .abh-conjure-include{display:flex;flex:0 0 auto;float:none;position:relative;align-items:center;justify-content:flex-start;gap:7px;width:100%;height:auto;min-height:28px;margin:0;padding:4px 0;border:0;border-radius:0;background:transparent;color:#8aa0ae;font-size:11px;font-weight:600;line-height:1.2;white-space:nowrap;}';
		$css .= '.abh-conjure-rail .abh-conjure-include[aria-pressed="true"]{background:transparent;color:#F4C15A;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-advanced-toggle{min-height:38px;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-cloud{min-height:92px;margin:0;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-orbit{position:relative;min-height:92px;height:92px!important;width:100%!important;overflow:visible;padding-top:0;margin:0 0 8px;z-index:4;float:none;pointer-events:none;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-hub{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);display:flex;justify-content:center;width:auto;margin:0;float:none;z-index:5;pointer-events:auto;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-btn{float:none!important;margin:0;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-sparkles{display:none;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-tools{display:none;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-advanced{display:flex;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-results{margin-top:0;padding-top:12px;position:relative;z-index:8;}';
		$css .= '@media (max-width:720px){.abh-conjure.is-revealed > .abh-conjure-advanced{padding-right:0;}.abh-conjure.is-revealed > .abh-conjure-includes{position:static;width:100%;max-width:100%;margin:0 0 10px;}}';
		$css .= '@keyframes abh-spark{0%{opacity:1;transform:translate(0,0) scale(.3);}70%{opacity:1;}100%{opacity:0;transform:translate(var(--dx),var(--dy)) scale(.1);}}';
		$css .= '@keyframes abh-orbit-cast{0%{transform:rotate(0deg);opacity:1;filter:blur(0)}38%{opacity:1;filter:blur(0)}100%{transform:rotate(340deg);opacity:0;filter:blur(7px)}}';
		$css .= '@keyframes abh-iris-cast{from{transform:rotate(0deg)}to{transform:rotate(-360deg)}}';
		$css .= '@keyframes abh-pill-blow{0%{transform:translate(0,0) rotate(0deg) scale(1);opacity:1;filter:blur(0)}28%{opacity:1;filter:blur(0)}100%{transform:translate(var(--abh-blow-x,0px),var(--abh-blow-y,-56px)) rotate(var(--abh-blow-r,12deg)) scale(.82);opacity:0;filter:blur(6px)}}';
		$css .= '@media (prefers-reduced-motion:reduce){.abh-conjure-spark{animation:none;opacity:0;}.abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pills{animation:none;opacity:0;filter:none;transform:none;}.abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pill{animation:none;opacity:0;}.abh-conjure.is-casting .abh-conjure-tools{opacity:0;transition:none;}}';
		$css .= '@media (max-width:720px){.abh-conjure-pills{display:flex;flex-wrap:wrap;gap:6px;justify-content:center;}.abh-conjure-pill.is-parked{display:none!important;}.abh-conjure:not(.is-locked):not(.is-casting) .abh-conjure-pill{position:static;left:auto;top:auto;transform:none!important;pointer-events:auto;}.abh-conjure:not(.is-revealed):not(.is-locked) .abh-conjure-hub{position:relative;left:auto;top:auto;transform:none;margin:0 auto 16px;pointer-events:auto;flex:0 0 auto;}.abh-conjure-hub .abh-conjure-btn{pointer-events:auto;}.abh-conjure:not(.is-revealed):not(.is-locked) .abh-conjure-orbit{display:flex;flex-direction:column;align-items:center;min-height:0;pointer-events:none;}.abh-conjure:not(.is-revealed):not(.is-locked) .abh-conjure-cloud-lock{position:static;inset:auto;width:100%;z-index:auto;}.abh-conjure-tools{position:static;transform:none;width:100%;height:auto;padding:0 12px;margin:0 0 8px;display:flex;justify-content:space-between;}.abh-conjure-random,.abh-conjure-clear{position:static;left:auto;top:auto;transform:none;pointer-events:auto;}.abh-conjure-random:hover,.abh-conjure-clear:hover{transform:scale(1.06);}.abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pills{animation:none;opacity:1;filter:none;transform:none;overflow:visible;}.abh-conjure.is-casting:not(.is-locked) .abh-conjure-filters .abh-conjure-pill{position:static;left:auto;top:auto;animation:abh-pill-blow .85s cubic-bezier(.15,.75,.25,1) forwards;pointer-events:none;will-change:transform,opacity,filter;}}';
		$css .= '@media (max-width:720px){.abh-conjure.is-locked .abh-conjure-cloud{overflow:visible;min-height:320px;}.abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pills{display:block;width:auto;height:auto;}.abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pill{position:absolute!important;left:50%;top:50%;pointer-events:none;}}';
		$css .= '.abh-conjure-shelf{display:block;width:100%;margin:0 0 8px;padding:0;overflow:visible;position:relative;z-index:2;clear:both;flex:0 0 auto;}';
		$css .= '.abh-conjure-shelf .abh-shelf.is-home{width:100%!important;max-width:100%!important;margin:0;padding:0;position:relative;z-index:1;}';
		$css .= '.abh-conjure-shelf .abh-shelf.is-home .abh-shelf-row{justify-content:center;padding:12px 24px 16px 40px;}';
		$css .= '.abh-conjure.is-revealed .abh-conjure-shelf{margin-top:0;}';
		$css .= '.abh-conjure-results{display:flex;gap:16px;flex-wrap:wrap;}';
		$css .= '.abh-conjure-results .movie-tile{opacity:0;animation:abh-conjure-in .35s ease forwards;}';
		$css .= '.abh-conjure-results .movie-tile.is-leaving{animation:abh-conjure-out .28s ease forwards;pointer-events:none;}';
		$css .= '.abh-conjure-results{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;}';
		$css .= '.abh-conjure-results .movie-tile{overflow:visible!important;position:relative;display:flex!important;flex-direction:column;}';
		$css .= '.abh-conjure-results .abh-library-tile-poster{position:relative;}';
		$css .= '.abh-conjure-results .poster-link{display:block;width:100%;aspect-ratio:2/3;border-radius:4px;overflow:hidden;position:relative;}';
		$css .= '.abh-conjure-results .poster-link img{display:block;width:100%;height:100%;object-fit:cover;}';
		$css .= '.abh-conjure-results .abh-taste-trailer{appearance:none;position:absolute;left:50%;top:50%;z-index:5;display:flex;align-items:center;justify-content:center;width:48px;height:48px;margin:0;padding:0;border:0;border-radius:50%;background:rgba(30,48,60,.88);color:#e8eff4;transform:translate(-50%,-50%) scale(.92);opacity:0;visibility:hidden;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.4);transition:opacity .14s,transform .14s,visibility .14s,background .2s,color .2s;}';
		$css .= '.abh-conjure-results .abh-taste-trailer svg{display:block;width:22px;height:22px;margin-left:2px;}';
		$css .= '.abh-conjure-results .movie-tile:hover .abh-taste-trailer,.abh-conjure-results .movie-tile:focus-within .abh-taste-trailer,.abh-conjure-results .movie-tile.is-poster-peek .abh-taste-trailer{opacity:1;visibility:visible;transform:translate(-50%,-50%) scale(1);}';
		$css .= '.abh-conjure-results .abh-taste-trailer:hover,.abh-conjure-results .abh-taste-trailer:focus-visible{background:#F4C15A;color:#1a2a35;transform:translate(-50%,-50%) scale(1.08);outline:none;}';
		$css .= '.abh-conjure-results .movie-tile:has(.abh-taste-trailer) .abh-syn-preview{opacity:0!important;visibility:hidden!important;}';
		$css .= '.abh-conjure-results .movie-tile:has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview,.abh-conjure-results .movie-tile:has(.abh-taste-trailer):has(.abh-taste-listing-cue:focus-visible) .abh-syn-preview{opacity:1!important;visibility:visible!important;}';
		$css .= '.abh-conjure-results .movie-tile:has(.abh-taste-listing-cue:hover) .abh-taste-trailer,.abh-conjure-results .movie-tile:has(.abh-taste-listing-cue:focus-visible) .abh-taste-trailer{opacity:0;visibility:hidden;pointer-events:none;}';
		$css .= '.abh-conjure-results .abh-shelf-mine{position:relative!important;left:auto!important;right:auto!important;bottom:auto!important;z-index:1;display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:4px;width:100%;max-width:100%;margin:.45rem 0 0;padding:0;background:none;box-shadow:none;transform:none!important;pointer-events:auto;}';
		$css .= '.abh-conjure-results .abh-shelf-mine-chip{display:inline-flex;align-items:center;gap:3px;height:16px;max-width:100%;padding:0 5px 0 3px;border-radius:4px;background:rgba(16,26,32,.92);box-shadow:0 1px 3px rgba(0,0,0,.4);color:#eef4f8;}';
		$css .= '.abh-conjure-results .abh-shelf-mine-logo{display:block;width:12px!important;height:12px!important;max-width:12px!important;max-height:12px!important;border-radius:2px;object-fit:contain;flex:0 0 12px;}';
		$css .= '.abh-conjure-results .abh-shelf-mine-name{display:inline;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#eef4f8;font-size:9px;font-weight:700;letter-spacing:.02em;line-height:1;text-transform:uppercase;}';
		$css .= '.abh-conjure-results .abh-library-tile-meta{margin-top:6px;}';
		$css .= '.abh-conjure-results .abh-library-tile-title{font-size:.78rem;font-weight:600;color:#e8eff4;text-decoration:none;display:block;line-height:1.3;}';
		$css .= '.abh-conjure-results .abh-library-tile-title:hover{color:#F4C15A;}';
		$css .= '.abh-conjure-results .abh-library-tile-year{font-size:.66rem;color:#4a6575;display:block;}';
		$css .= '.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail{position:absolute;top:8px;left:8px;z-index:12;margin:0;opacity:0;visibility:hidden;pointer-events:none;}';
		$css .= '.abh-conjure-results .movie-tile:hover .abh-library-tile-poster > a.abh-taste-avail,.abh-conjure-results .movie-tile:focus-within .abh-library-tile-poster > a.abh-taste-avail,.abh-conjure-results .movie-tile.is-poster-peek .abh-library-tile-poster > a.abh-taste-avail{opacity:1;visibility:visible;pointer-events:auto;}';
		$css .= '.abh-conjure-results .abh-taste-listing-cue{position:absolute;top:8px;right:8px;z-index:12;display:none;align-items:center;justify-content:center;box-sizing:border-box;min-width:26px;height:26px;padding:0 6px 3px;border-radius:8px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 4px 12px rgba(0,0,0,.35);}';
		$css .= '.abh-conjure-results .movie-tile:hover .abh-taste-listing-cue,.abh-conjure-results .movie-tile:focus-within .abh-taste-listing-cue,.abh-conjure-results .movie-tile.is-poster-peek .abh-taste-listing-cue{display:flex;}';
		$css .= '.abh-conjure-results .abh-library-tile-poster{margin-bottom:54px;}';
		$css .= '.abh-conjure-results .abh-library-tile-poster > .abh-taste-actions{position:absolute;top:100%;left:0;right:0;bottom:auto;z-index:14;display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:100%;max-width:214px;margin:-8px auto 0;padding:4px 8px;border-radius:999px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 6px 18px rgba(0,0,0,.4);translate:none;transform:none;opacity:1!important;visibility:visible!important;pointer-events:auto!important;}';
		$css .= '.abh-conjure-results .movie-tile:hover .abh-library-tile-poster > .abh-taste-actions,.abh-conjure-results .movie-tile:focus-within .abh-library-tile-poster > .abh-taste-actions,.abh-conjure-results .movie-tile.is-poster-peek .abh-library-tile-poster > .abh-taste-actions{opacity:1;visibility:visible;pointer-events:auto!important;}';
		$css .= '.abh-conjure-empty{font-size:.82rem;color:#6b8494;grid-column:1/-1;text-align:center;line-height:1.45;}';
		$css .= '@media (max-width:720px){.abh-conjure-results{grid-template-columns:1fr;gap:20px;width:100%;}.abh-conjure-results .movie-tile{width:100%;max-width:none;}.abh-conjure-results .poster-link{border-radius:8px;}.abh-conjure-results .abh-library-tile-title{font-size:1rem;}.abh-conjure-results .abh-library-tile-year{font-size:.78rem;}}';
		$css .= '@keyframes abh-conjure-in{to{opacity:1;}}';
		$css .= '@keyframes abh-conjure-out{to{opacity:0;transform:scale(.92);}}';
		wp_register_style( 'abh-library-conjure', false, array(), '36' );
		wp_enqueue_style( 'abh-library-conjure' );
		wp_add_inline_style( 'abh-library-conjure', $css );
	},
	20
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
			return;
		}
		$css  = 'body:not(.library-entry) #page,body:not(.library-entry) #page.site{margin-top:0!important;}';
		$css .= 'body:not(.library-entry) #primary,body:not(.library-entry) #primary.content-area{margin-top:20px!important;padding-top:18px!important;}';
		$css .= 'body:not(.library-entry) .entry-content,body:not(.library-entry) article{margin-top:0;padding-top:0;}';
		$css .= '.abh-loop-nav,.abh-library-loop-nav{display:flex!important;flex-wrap:wrap;justify-content:flex-start;align-items:center;gap:.45rem 1.15rem;width:100%;margin:0 0 .85rem;padding:0;list-style:none;}';
		$css .= function_exists( 'abh_loop_nav_cluster_css' ) ? abh_loop_nav_cluster_css() : '';
		$css .= '.abh-loop-nav a,.abh-library-loop-nav a{display:inline-flex!important;align-items:center;gap:.42rem;font-size:.82rem;font-weight:600;color:#eef4f8;text-decoration:none;white-space:nowrap;}';
		$css .= '.abh-loop-nav a .abh-library-action-svg,.abh-library-loop-nav a .abh-library-action-svg{width:22px;height:22px;flex:0 0 22px;color:#eef4f8;}';
		$css .= '.abh-loop-nav a .library-view-icon,.abh-library-loop-nav a .library-view-icon{display:block;width:22px;height:22px;flex:0 0 22px;}';
		$css .= '.abh-loop-nav a .library-view-icon-mask,.abh-library-loop-nav a .library-view-icon-mask{background:#eef4f8;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain;}';
		$css .= '.abh-loop-nav a.is-current,.abh-library-loop-nav a.is-current,.abh-loop-nav a:hover,.abh-loop-nav a:focus,.abh-library-loop-nav a:hover,.abh-library-loop-nav a:focus{color:#eef4f8;outline:none;}';
		$css .= '.abh-loop-nav a.is-current .abh-library-action-svg,.abh-loop-nav a:hover .abh-library-action-svg,.abh-loop-nav a:focus .abh-library-action-svg,.abh-library-loop-nav a.is-current .abh-library-action-svg,.abh-library-loop-nav a:hover .abh-library-action-svg,.abh-library-loop-nav a:focus .abh-library-action-svg{color:#F4C15A;}';
		$css .= '.abh-loop-nav a.is-current .library-view-icon-mask,.abh-loop-nav a:hover .library-view-icon-mask,.abh-loop-nav a:focus .library-view-icon-mask,.abh-library-loop-nav a.is-current .library-view-icon-mask,.abh-library-loop-nav a:hover .library-view-icon-mask,.abh-library-loop-nav a:focus .library-view-icon-mask{background:#F4C15A;}';
		$css .= '.abh-mystuff-nav{display:flex;align-items:center;gap:.75rem;margin:0 0 1rem;flex-wrap:wrap;}';
		$css .= '.abh-mystuff-tabs{display:inline-flex;align-items:stretch;gap:0;height:40px;box-shadow:inset 0 -2px 0 #e7eef2;}';
		$css .= '.abh-mystuff-tab{display:inline-flex;align-items:center;gap:.4rem;padding:0 .85rem;height:100%;border:0;border-radius:0;border-bottom:2px solid transparent;background:transparent;color:#7a8b95;font-weight:700;font-size:.78rem;letter-spacing:.06em;text-transform:uppercase;text-decoration:none;line-height:1.2;box-sizing:border-box;}';
		$css .= '.abh-mystuff-tab .library-view-icon{display:block;width:15px;height:15px;flex:0 0 auto;}';
		$css .= '.abh-mystuff-tab .library-view-icon-journal{width:18px;height:18px;}';
		$css .= '.abh-mystuff-tab .library-view-icon-library{width:23px;height:28px;}';
		$css .= '.abh-mystuff-tab .library-view-icon-mask{background:currentColor;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain;}';
		$css .= '.abh-mystuff-tab:hover,.abh-mystuff-tab:focus{color:#d48b1f;background:transparent;text-decoration:none;}';
		$css .= '.abh-mystuff-tab.is-current,.abh-mystuff-tab.is-current:hover,.abh-mystuff-tab.is-current:focus{background:transparent;color:#d48b1f;border-bottom-color:#d48b1f;}';
		$css .= '.abh-mystuff-tab:hover .library-view-icon-mask,.abh-mystuff-tab:focus .library-view-icon-mask,.abh-mystuff-tab.is-current .library-view-icon-mask{background:#d48b1f;}';
		$css .= '.abh-mystuff-edit{margin:0;padding:0;border:0;background:none;color:#5c6f7c;font-weight:600;font-size:.85rem;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-mystuff-edit:hover,.abh-mystuff-edit:focus{color:#C98C28;}';
		$css .= '.abh-mystuff-desk,.abh-mystuff-row,.abh-mystuff-ask,.abh-mystuff-picked{display:block;width:100%;max-width:100%;float:none;clear:both;min-width:0;}';
		$css .= '.abh-mystuff-row{margin:0 0 1.4rem;scroll-margin-top:88px;}';
		$css .= '.abh-mystuff-row-title{margin:0 0 10px;font-size:1.2rem;font-weight:700;color:#2A4657;}';
		$css .= '.abh-mystuff-row-title a{display:inline-flex;align-items:baseline;gap:.35em;color:#2A4657;text-decoration:none;}';
		$css .= '.abh-mystuff-row-title a:hover,.abh-mystuff-row-title a:focus{color:#d48b1f;}';
		$css .= '.abh-mystuff-row-count{font-size:.78em;font-weight:600;color:#5c6f7c;}';
		$css .= '.abh-mystuff-row-more{font-size:.95em;font-weight:500;line-height:1;color:#8aa0ae;}';
		$css .= '.abh-mystuff-row-title a:hover .abh-mystuff-row-count,.abh-mystuff-row-title a:focus .abh-mystuff-row-count,.abh-mystuff-row-title a:hover .abh-mystuff-row-more,.abh-mystuff-row-title a:focus .abh-mystuff-row-more{color:#d48b1f;}';
		$css .= '.abh-mystuff-row-empty{margin:0;color:#5c6f7c;font-size:.95rem;}';
		$css .= '.abh-mystuff-preview{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr))!important;gap:14px;width:100%;float:none;overflow:visible;}';
		$css .= '.abh-mystuff-preview.is-scroll{display:flex!important;flex-wrap:nowrap;grid-template-columns:none!important;overflow-x:auto;padding:2px 2px 2.6rem;scroll-snap-type:x proximity;-webkit-overflow-scrolling:touch;}';
		$css .= '.abh-mystuff-preview.is-scroll.is-sorting{scroll-snap-type:none;cursor:grabbing;}';
		$css .= '.abh-mystuff-preview.is-scroll .movie-tile{flex:0 0 calc((100% - 70px) / 6);scroll-snap-align:start;}';
		$css .= '.abh-mystuff-preview.is-sortable .movie-tile{cursor:grab;}';
		$css .= '.abh-mystuff-preview.is-sortable .movie-tile.is-dragging{opacity:.55;cursor:grabbing;z-index:3;}';
		$css .= '.abh-mystuff-preview.is-sortable .movie-tile .poster-link,.abh-mystuff-preview.is-sortable .movie-tile img{-webkit-user-drag:none;user-select:none;}';
		$css .= '.abh-mystuff-drag-ghost{position:fixed;z-index:100040;margin:0;padding:0;border:0;border-radius:4px;overflow:hidden;pointer-events:none;box-shadow:0 14px 32px rgba(0,0,0,.45);opacity:.94;}';
		$css .= '.abh-mystuff-drag-ghost img{display:block;width:100%;height:100%;object-fit:cover;}';
		$css .= '@media (max-width:900px){.abh-mystuff-preview:not(.is-scroll){grid-template-columns:repeat(3,minmax(0,1fr))!important;}.abh-mystuff-preview.is-scroll .movie-tile{flex-basis:calc((100% - 28px) / 3);}}';
		$css .= '@media (max-width:520px){.abh-mystuff-preview:not(.is-scroll){grid-template-columns:repeat(2,minmax(0,1fr))!important;}.abh-mystuff-preview.is-scroll .movie-tile{flex-basis:calc((100% - 14px) / 2);}}';
		$css .= '.abh-mystuff-preview .movie-tile,.abh-library-grid .movie-tile,.abh-library-split .movie-tile{overflow:visible!important;}';
		$css .= '.abh-mystuff-preview .movie-tile{position:relative;display:flex!important;flex-direction:column;width:auto!important;max-width:none!important;float:none!important;margin:0!important;}';
		$css .= '.abh-mystuff-remove:not(.abh-icon-btn){appearance:none;-webkit-appearance:none;position:absolute;top:6px;right:6px;z-index:2;display:flex;align-items:center;justify-content:center;width:22px;height:22px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(16,24,31,.72);color:#eef4f8;font:inherit;font-size:1.05rem;line-height:1;cursor:pointer;}';
		$css .= '.abh-mystuff-remove:not(.abh-icon-btn):hover,.abh-mystuff-remove:not(.abh-icon-btn):focus-visible{background:#F4C15A;color:#1a2a35;outline:none;}';
		$css .= '.abh-mystuff-remove:not(.abh-icon-btn):disabled{opacity:.55;cursor:wait;}';
		$css .= function_exists( 'abh_hover_poster_chrome_css' ) ? abh_hover_poster_chrome_css( array( '.movie-tile.has-hover-actions' ) ) : '';
		$css .= '.abh-mystuff-preview .movie-tile .poster-link,.abh-mystuff-preview .movie-tile>a{width:100%!important;aspect-ratio:2/3;height:auto!important;}';
		$css .= '.abh-mystuff-preview .abh-library-tile-meta{margin-top:6px;}';
		$css .= '.abh-mystuff-preview .abh-library-tile-title{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:.8rem;}';
		$css .= '.abh-mystuff-preview .abh-library-tile-watched{display:none;}';
		$css .= '.abh-mystuff-watch{display:flex!important;flex-direction:row!important;flex-wrap:nowrap;align-items:center;gap:.3rem;margin-top:.35rem;padding-bottom:2.2rem;overflow:visible;width:auto!important;float:none!important;}';
		$css .= '.abh-mystuff-watch .abh-icon-btn{float:none!important;flex:0 0 auto;}';
		$css .= '.abh-mystuff-mark-watch:not(.abh-icon-btn),.abh-mystuff-queue:not(.abh-icon-btn){appearance:none;-webkit-appearance:none;display:inline;margin:0;padding:.1rem 0;border:0;background:none;color:#8aa0ae;font:inherit;font-size:.78rem;font-weight:600;line-height:1.35;text-align:left;text-decoration:underline;text-underline-offset:2px;cursor:pointer;}';
		$css .= '.abh-mystuff-mark-watch:not(.abh-icon-btn):hover,.abh-mystuff-mark-watch:not(.abh-icon-btn):focus,.abh-mystuff-queue:not(.abh-icon-btn):hover,.abh-mystuff-queue:not(.abh-icon-btn):focus{color:#C98C28;outline:none;}';
		$css .= '.abh-mystuff-mark-watch:disabled,.abh-mystuff-queue:disabled{opacity:.6;cursor:wait;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-mark-watch:not(.abh-icon-btn),html[data-abh-theme="dark"] .abh-mystuff-queue:not(.abh-icon-btn){color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-mark-watch:not(.abh-icon-btn):hover,html[data-abh-theme="dark"] .abh-mystuff-mark-watch:not(.abh-icon-btn):focus,html[data-abh-theme="dark"] .abh-mystuff-queue:not(.abh-icon-btn):hover,html[data-abh-theme="dark"] .abh-mystuff-queue:not(.abh-icon-btn):focus{color:var(--abh-gold,#C98C28);}';
		$css .= '.abh-mystuff-preview-more{display:flex;flex-direction:column;min-width:0;color:#2A4657;text-decoration:none;}';
		$css .= '.abh-mystuff-preview-more-face{display:flex;align-items:center;justify-content:center;width:100%;aspect-ratio:2/3;border-radius:8px;background:#eef2f4;border:1px solid #d7e0e6;font-size:1.35rem;font-weight:800;letter-spacing:.02em;color:#2A4657;}';
		$css .= '.abh-mystuff-preview-more:hover .abh-mystuff-preview-more-face,.abh-mystuff-preview-more:focus .abh-mystuff-preview-more-face{border-color:#C98C28;color:#C98C28;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-preview-more{color:var(--abh-text,#eef4f8);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-preview-more-face{background:var(--abh-card,#1b2a34);border-color:rgba(201,140,40,.35);color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-preview-more:hover .abh-mystuff-preview-more-face,html[data-abh-theme="dark"] .abh-mystuff-preview-more:focus .abh-mystuff-preview-more-face{border-color:#F4C15A;color:#F4C15A;}';
		$css .= '.abh-mystuff-picked .abh-taste{margin:0;width:100%;overflow:visible;}';
		$css .= '.abh-mystuff-picked .abh-taste-tile,.abh-mystuff-picked .movie-tile{overflow:visible!important;}';
		$css .= '.abh-mystuff-picked .abh-taste-head{margin:0 0 10px;padding-bottom:8px;}';
		$css .= '.abh-mystuff-picked .abh-taste-title{margin:0;font-size:1.2rem;font-weight:700;line-height:inherit;color:#2A4657;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-picked .abh-taste-title{color:var(--abh-gold,#C98C28);}';
		$css .= '.abh-mystuff-picked .abh-taste-lede{display:none;}';
		$css .= '.abh-mystuff-cant-stream .abh-mystuff-row-lede{margin:-4px 0 10px;color:#5c6f7c;font-size:.9rem;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cant-stream .abh-mystuff-row-lede{color:#9aafbc;}';
		$css .= '.abh-mystuff-cal{margin-bottom:.85rem;}';
		$css .= '.abh-mystuff-cal .abh-mystuff-row-title{display:flex;align-items:baseline;gap:.75rem;flex-wrap:wrap;margin-bottom:6px;}';
		$css .= '.abh-mystuff-cal-full{margin-left:auto;font-size:.82rem;font-weight:600;color:#5c6f7c;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-mystuff-cal-full:hover,.abh-mystuff-cal-full:focus{color:#C98C28;}';
		$css .= '.abh-mystuff-cal-scroll{display:flex;gap:6px;overflow-x:auto;overflow-y:hidden;padding:1px 1px 4px;scroll-snap-type:x proximity;-webkit-overflow-scrolling:touch;}';
		$css .= '.abh-mystuff-cal-day{flex:0 0 68px;scroll-snap-align:end;display:flex;flex-direction:column;min-height:108px;border:1px solid #d7e0e6;border-radius:8px;background:#f7f9fa;overflow:hidden;}';
		$css .= '.abh-mystuff-cal-day.is-today{border-color:#C98C28;box-shadow:inset 0 0 0 1px #C98C28;}';
		$css .= '.abh-mystuff-cal-head{display:flex;flex-direction:column;align-items:center;padding:4px 2px 2px;text-decoration:none;color:#5c6f7c;line-height:1.1;}';
		$css .= '.abh-mystuff-cal-wd{font-size:.62rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;}';
		$css .= '.abh-mystuff-cal-num{font-size:.92rem;font-weight:800;color:#2A4657;}';
		$css .= '.abh-mystuff-cal-mon{font-size:.62rem;font-weight:600;}';
		$css .= '.abh-mystuff-cal-poster{display:block;margin:0 5px 4px;height:64px;aspect-ratio:auto;border-radius:5px;overflow:hidden;background:#e7eef2;}';
		$css .= '.abh-mystuff-cal-poster img{display:block;width:100%;height:100%;object-fit:cover;}';
		$css .= 'button.abh-mystuff-cal-more{display:block;width:100%;margin:0 0 4px;padding:0;border:0;background:none;text-align:center;font:inherit;font-size:.68rem;font-weight:700;color:#C98C28;text-decoration:underline;text-underline-offset:2px;cursor:pointer;appearance:none;-webkit-appearance:none;}';
		$css .= 'button.abh-mystuff-cal-more:hover,button.abh-mystuff-cal-more:focus{color:#a5874c;outline:none;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-full{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-full:hover,html[data-abh-theme="dark"] .abh-mystuff-cal-full:focus{color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-day{background:var(--abh-card,#1b2a34);border-color:rgba(201,140,40,.28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-day.is-today{border-color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-head{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] button.abh-mystuff-cal-more{color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] button.abh-mystuff-cal-more:hover,html[data-abh-theme="dark"] button.abh-mystuff-cal-more:focus{color:#F4C15A;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-num{color:var(--abh-text,#eef4f8);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-cal-poster{background:#13202a;}';
		$css .= '.abh-mystuff-picked .abh-taste-grid{display:grid!important;grid-template-columns:repeat(6,minmax(0,1fr))!important;gap:14px;width:100%;float:none;}';
		$css .= '@media (max-width:900px){.abh-mystuff-picked .abh-taste-grid{grid-template-columns:repeat(3,minmax(0,1fr))!important;}}';
		$css .= '@media (max-width:520px){.abh-mystuff-picked .abh-taste-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;}}';
		$css .= '.abh-mystuff-ask .abh-library-first-run,.abh-mystuff-ask .abh-library-prompt{margin:0;max-width:none;width:100%;text-align:left;}';
		$css .= '.abh-mystuff-ask .abh-library-first-run-lead,.abh-mystuff-ask .abh-library-first-run-browse{display:none;}';
		$css .= '.abh-mystuff-ask .abh-movie-search{width:100%;max-width:36rem;display:block;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-row-title,html[data-abh-theme="dark"] .abh-mystuff-row-title a{color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-row-title a .abh-mystuff-row-count,html[data-abh-theme="dark"] .abh-mystuff-row-title a .abh-mystuff-row-more{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-row-title a:hover,html[data-abh-theme="dark"] .abh-mystuff-row-title a:focus,html[data-abh-theme="dark"] .abh-mystuff-row-title a:hover .abh-mystuff-row-count,html[data-abh-theme="dark"] .abh-mystuff-row-title a:focus .abh-mystuff-row-count,html[data-abh-theme="dark"] .abh-mystuff-row-title a:hover .abh-mystuff-row-more,html[data-abh-theme="dark"] .abh-mystuff-row-title a:focus .abh-mystuff-row-more{color:#F4C15A;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-tabs{box-shadow:inset 0 -2px 0 rgba(244,193,90,.18);}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab{color:var(--abh-text,#eef4f8)!important;background:transparent;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab:hover,html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab:focus,html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab.is-current,html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab.is-current:hover,html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab.is-current:focus{color:var(--abh-gold,#C98C28)!important;background:transparent;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab:hover .library-view-icon-mask,html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab:focus .library-view-icon-mask,html[data-abh-theme="dark"] .abh-mystuff-tabs .abh-mystuff-tab.is-current .library-view-icon-mask{background:var(--abh-gold,#C98C28)!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-edit{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-mystuff-edit:hover,html[data-abh-theme="dark"] .abh-mystuff-edit:focus{color:var(--abh-gold,#C98C28);}';
		$css .= '.abh-journal-index-list{margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:14px;}';
		$css .= '.abh-journal-index-row{padding:14px 16px;border:1px solid #d5dee4;border-radius:12px;background:#fff;}';
		$css .= '.abh-journal-index-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;}';
		$css .= '.abh-journal-index-title{font-size:1.05rem;font-weight:700;color:#2A4657;text-decoration:none;line-height:1.3;}';
		$css .= '.abh-journal-index-title:hover,.abh-journal-index-title:focus{color:#D48B1F;}';
		$css .= '.abh-journal-index-stars{flex:0 0 auto;}';
		$css .= '.abh-journal-index-dates{display:flex;flex-wrap:wrap;gap:.35rem 1rem;margin:6px 0 0;color:#7a8b95;font-size:.8rem;line-height:1.35;}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-index-dates{color:#9aa8b3;}';
		$css .= '.abh-journal-index-notes{margin:10px 0 0;display:flex;flex-direction:column;gap:6px;}';
		$css .= '.abh-journal-index-notes p{margin:0;font-size:.92rem;line-height:1.45;color:#2A4657;}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-index-row{background:var(--abh-card,#162129);border-color:rgba(244,193,90,.22);}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-index-title{color:var(--abh-text,#eef4f8);}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-index-title:hover,html[data-abh-theme="dark"] .abh-journal-index-title:focus{color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-index-notes p{color:#c3d2dc;}';
		$css .= '.abh-library-wrap.is-sorting{opacity:.45;pointer-events:none;}';
		$css .= '.abh-library-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:16px;margin:0;padding:0;}';
		$css .= '.abh-library-tile-poster{position:relative;}';
		$css .= '.abh-library-grid.has-avail{display:flex;flex-direction:column;gap:22px;align-items:stretch;}';
		$css .= '.abh-library-grid.has-avail .movie-tile{display:grid;grid-template-columns:120px minmax(0,1fr);grid-template-rows:auto auto auto;column-gap:18px;row-gap:6px;align-items:start;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-poster{grid-column:1;grid-row:1;min-width:0;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-poster .poster-link{aspect-ratio:2/3;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-meta{grid-column:1;grid-row:2;min-width:0;margin-top:2px;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-title{overflow-wrap:break-word;word-break:normal;font-size:.82rem;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-actions{grid-column:1;grid-row:3;min-width:0;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-avail{grid-column:2;grid-row:1 / span 3;min-width:0;display:grid!important;grid-template-columns:repeat(5,minmax(0,1fr)) minmax(0,1.45fr);column-gap:.85rem;row-gap:.35rem;align-items:start;}';
		$css .= '.abh-library-grid.has-avail.has-stream-row .abh-library-tile-stream{margin-top:0;padding-top:0;border-top:0;}';
		$css .= '.abh-library-grid.has-avail .abh-library-disc-heading{display:none;}';
		$css .= '.abh-library-grid.has-avail.is-sortable .movie-tile.is-dragging{opacity:.55;}';
		$css .= '.abh-library-grid.has-avail .abh-library-tile-stream,.abh-library-grid.has-avail .abh-justwatch,.abh-library-grid.has-avail .abh-watch-country{display:contents!important;}';
		$css .= '.abh-library-grid.has-avail .abh-discs{width:auto;min-width:0;grid-column:6;}';
		$css .= '.abh-library-grid.has-avail .abh-justwatch,.abh-library-grid.has-avail .abh-discs{margin:0!important;padding:0!important;background:transparent!important;border:0!important;border-radius:0!important;overflow:visible;}';
		$css .= '.abh-library-grid.has-avail.has-disc-row .abh-discs{padding-top:0!important;border-top:0!important;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-intl,.abh-library-grid.has-avail .abh-justwatch-empty,.abh-library-grid.has-avail .abh-watch-country-name{display:none!important;}';
		$css .= '.abh-library-grid.has-avail .abh-justwatch-title{display:none!important;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-country-name,.abh-library-grid.has-avail .abh-discs-title,.abh-library-grid.has-avail .abh-watch-label,.abh-library-grid.has-avail .abh-watch-group h3,.abh-library-grid.has-avail .abh-watch-intl-label{margin:0 0 .2rem;font-size:.68rem;font-weight:700;letter-spacing:.04em;line-height:1.3;color:#6b7c86;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-country-name{margin:0 0 .45rem;}';
		$css .= '.abh-library-grid.has-avail .abh-discs-head{display:block!important;margin:0 0 .2rem;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-group{display:flex!important;flex-direction:column!important;flex-wrap:nowrap!important;align-items:flex-start;grid-template-columns:none!important;gap:.3rem;margin:0!important;overflow:visible;width:auto!important;min-width:0;max-width:none;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-group[data-offer="flatrate"]{grid-column:1;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-group[data-offer="free"]{grid-column:2;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-group[data-offer="ads"]{grid-column:3;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-group[data-offer="rent"]{grid-column:4;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-group[data-offer="buy"]{grid-column:5;}';
		$css .= '.abh-library-grid.has-avail .abh-mystuff-watch{display:flex;flex-direction:row;flex-wrap:wrap;align-items:center;gap:4px;margin-top:.15rem;}';
		$css .= '.abh-library-grid.has-avail .abh-library-action-icon{display:inline-flex!important;align-items:center;justify-content:center;width:30px;height:30px;padding:0;text-decoration:none!important;color:#8aa0ae;}';
		$css .= '.abh-library-grid.has-avail .abh-library-action-icon svg{display:block;width:22px;height:22px;}';
		$css .= '.abh-library-grid.has-avail .abh-library-action-icon:hover,.abh-library-grid.has-avail .abh-library-action-icon:focus{color:#C98C28!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-library-action-icon{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-library-action-icon:hover,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-library-action-icon:focus{color:var(--abh-gold,#C98C28)!important;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-providers{display:flex!important;flex-direction:column!important;flex-wrap:nowrap!important;justify-content:flex-start!important;gap:.35rem;align-items:flex-start;width:auto!important;max-width:100%;}';
		$css .= '.abh-library-grid.has-avail .abh-justwatch-more{display:none!important;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-providers img{display:block!important;width:28px;height:28px;border-radius:6px;object-fit:cover;flex:0 0 28px;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-provider span{display:inline;min-width:0;overflow-wrap:break-word;word-break:normal;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-provider,.abh-library-grid.has-avail .abh-watch-providers a{display:inline-flex!important;flex-direction:row;align-items:flex-start;width:auto!important;max-width:100%;margin:0;padding:0;gap:7px;white-space:normal;color:#8aa0ae!important;font:inherit;font-size:.78rem;font-weight:600;line-height:1.25;text-decoration:none;background:none!important;}';
		$css .= '@media (max-width:760px){.abh-library-grid.has-avail .movie-tile{grid-template-columns:96px minmax(0,1fr);}.abh-library-grid.has-avail .abh-library-tile-poster{grid-column:1;grid-row:1;}.abh-library-grid.has-avail .abh-library-tile-meta,.abh-library-grid.has-avail .abh-library-tile-actions{grid-column:2;}.abh-library-grid.has-avail .abh-library-tile-meta{grid-row:1;}.abh-library-grid.has-avail .abh-library-tile-actions{grid-row:2;}.abh-library-grid.has-avail .abh-library-tile-avail{grid-column:1 / -1;grid-row:3;grid-template-columns:repeat(auto-fit,minmax(8.5rem,1fr));}.abh-library-grid.has-avail .abh-watch-group[data-offer],.abh-library-grid.has-avail .abh-discs{grid-column:auto;}}';
		$css .= '.abh-library-grid.has-avail .abh-watch-provider:hover,.abh-library-grid.has-avail .abh-watch-provider:focus,.abh-library-grid.has-avail .abh-watch-providers a:hover,.abh-library-grid.has-avail .abh-watch-providers a:focus{color:#C98C28!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-country-name,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-discs-title,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-label,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-group h3,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-intl-label{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-provider,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-providers a{color:#9aa8b3!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-provider:hover,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-provider:focus,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-providers a:hover,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-providers a:focus{color:var(--abh-gold,#C98C28)!important;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-intl{margin:.35rem 0 0;}';
		$css .= '.abh-library-grid.has-avail .abh-watch-country-menu summary{font-size:.78rem;font-weight:600;color:#8aa0ae;text-decoration:underline;text-underline-offset:2px;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-watch-country-menu summary{color:#9aa8b3;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-list{display:flex!important;flex-direction:column!important;flex-wrap:nowrap!important;grid-template-columns:none!important;gap:8px;align-items:flex-start;width:100%;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-card,.abh-library-grid.has-avail .abh-disc-card + .abh-disc-card{padding:0!important;margin:0!important;background:transparent!important;border:0!important;box-shadow:none!important;min-width:0;width:100%;}';
		$css .= '.abh-library-grid.has-avail .abh-discs-collection-link{display:none;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-toolbar{margin:.35rem 0 0;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-row,.abh-library-grid.has-avail .abh-disc-main,.abh-library-grid.has-avail .abh-disc-link{min-width:0;max-width:100%;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-catalog,.abh-library-grid.has-avail .abh-discs-empty,.abh-library-grid.has-avail .abh-disc-shop,.abh-library-grid.has-avail .abh-disc-correct,.abh-library-grid.has-avail .abh-disc-main,.abh-library-grid.has-avail .abh-disc-link{font-size:.78rem;font-weight:600;line-height:1.35;overflow-wrap:break-word;word-break:normal;hyphens:none;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-more{margin:.35rem 0 0;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-more > summary{list-style:none;font-size:.78rem;font-weight:600;color:#8aa0ae;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-more > summary::-webkit-details-marker{display:none;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-more > summary:hover,.abh-library-grid.has-avail .abh-disc-more > summary:focus{color:#C98C28;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-more > summary{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-more > summary:hover,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-more > summary:focus{color:var(--abh-gold,#C98C28);}';
		$css .= '.abh-library-grid.has-avail .abh-disc-shop,.abh-library-grid.has-avail .abh-disc-correct{color:#8aa0ae!important;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-shop:hover,.abh-library-grid.has-avail .abh-disc-shop:focus,.abh-library-grid.has-avail .abh-disc-correct:hover,.abh-library-grid.has-avail .abh-disc-correct:focus{color:#C98C28!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-shop,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-correct{color:#9aa8b3!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-shop:hover,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-shop:focus,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-correct:hover,html[data-abh-theme="dark"] .abh-library-grid.has-avail .abh-disc-correct:focus{color:var(--abh-gold,#C98C28)!important;}';
		$css .= '.abh-library-grid.has-avail .abh-disc-trust,.abh-library-grid.has-avail .abh-disc-transfer,.abh-library-grid.has-avail .abh-disc-correct-box{display:none;}';
		$css .= '.abh-library-grid .movie-tile{position:relative;}';
		$css .= '.abh-library-grid:not(.has-avail) .movie-tile,.abh-mystuff-preview .movie-tile{display:flex!important;flex-direction:column;height:100%;}';
		$css .= '.abh-library-grid .movie-tile[hidden],.abh-library-grid .movie-tile.is-stream-hidden{display:none!important;}';
		$css .= '.abh-library-grid:not(.has-avail) .abh-library-tile-poster,.abh-mystuff-preview .abh-library-tile-poster{flex:0 0 auto;}';
		$css .= '.abh-library-grid:not(.has-avail) .abh-library-tile-meta,.abh-mystuff-preview .abh-library-tile-meta{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;}';
		$css .= '.abh-library-grid:not(.has-avail) .abh-library-tile-meta.has-watched .abh-library-tile-title,.abh-mystuff-preview .abh-library-tile-meta.has-watched .abh-library-tile-title{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}';
		$css .= '.abh-library-grid:not(.has-avail) .abh-library-tile-watched{display:block;margin:.2rem 0 0;}';
		$css .= '.abh-library-grid:not(.has-avail) .abh-mystuff-watch,.abh-mystuff-preview .abh-mystuff-watch{margin-top:auto;}';
		$css .= '.abh-library-grid.is-sortable .movie-tile{cursor:grab;}';
		$css .= '.abh-library-grid.is-sortable .movie-tile.is-dragging{opacity:.55;cursor:grabbing;z-index:3;}';
		$css .= '.abh-library-grid.is-sortable .movie-tile .poster-link,.abh-library-grid.is-sortable .movie-tile img{-webkit-user-drag:none;user-select:none;}';
		$css .= '.abh-library-grid.is-sortable.is-sorting{cursor:grabbing;}';
		$css .= '.movie-tile.is-nextup-hold .abh-library-tile-poster{position:relative;}';
		$css .= '.movie-tile.is-nextup-hold .poster-link img,.movie-tile.is-nextup-hold .abh-library-tile-poster img{filter:grayscale(1) brightness(.42);}';
		$css .= '.movie-tile.is-nextup-hold .abh-library-tile-nextup{position:absolute;inset:0;z-index:5;display:flex;align-items:center;justify-content:center;padding:.7rem;box-sizing:border-box;text-align:center;font-size:.92rem;font-weight:800;letter-spacing:.03em;line-height:1.2;color:#eef4f8;text-shadow:0 1px 10px rgba(0,0,0,.7);background:rgba(12,20,28,.38);pointer-events:none;}';
		$css .= '.movie-tile.is-nextup-hold .abh-taste-actions,.movie-tile.is-nextup-hold .abh-library-tile-poster > .abh-taste-actions{display:none!important;}';
		$css .= '.movie-tile.is-nextup-hold .abh-taste-avail,.movie-tile.is-nextup-hold .abh-taste-listing-cue,.movie-tile.is-nextup-hold .abh-taste-trailer,.movie-tile.is-nextup-hold .abh-syn-preview{visibility:hidden!important;pointer-events:none;}';
		$css .= '.movie-tile.is-nextup-hold .abh-library-tile-title{opacity:.55;}';
		$css .= '.movie-tile.is-nextup-hold .abh-member-stream-logos,.movie-tile.is-nextup-hold .abh-avail-icons{opacity:.4;}';
		$css .= 'html[data-abh-theme="dark"] .movie-tile.is-nextup-hold .abh-library-tile-nextup{color:var(--abh-text,#eef4f8);background:rgba(8,14,20,.5);}';
		$css .= '.abh-library-grid .abh-mystuff-remove:not(.abh-icon-btn){z-index:6;}';
		$css .= '.abh-library-grid.has-avail .abh-mystuff-watch{margin-top:.35rem;}';
		$css .= '.abh-library-tile-meta{margin-top:8px;}';
		$css .= '.abh-library-tile-title{display:block;font-size:.9rem;font-weight:600;color:#2A4657;line-height:1.3;text-decoration:none;overflow-wrap:anywhere;}';
		$css .= '.abh-library-tile-title:hover,.abh-library-tile-title:focus{color:#D48B1F;}';
		// Watch date set off from the title by a dash. The title drops from a
		// block to an inline box only on tiles that carry a date, so the two
		// flow on one line; the phone breakpoint trims the date to its
		// compact form. Muted so the gold title stays the loud part.
		$css .= '.abh-library-tile-meta.has-watched .abh-library-tile-title{display:inline;}';
		$css .= '.library-empty-guide{margin:28px auto;max-width:36rem;text-align:center;font-size:1.05rem;line-height:1.45;font-weight:500;}';
		$css .= 'html[data-abh-theme="dark"] .library-empty-guide{color:var(--abh-text);}';
		$css .= 'html[data-abh-theme="dark"] .library-empty-guide a{color:var(--abh-gold);}';
		$css .= '.abh-library-first-run{margin:20px auto 8px;max-width:36rem;text-align:left;}';
		$css .= '.abh-library-first-run-lead{margin:0 0 18px;text-align:center;}';
		$css .= '.abh-library-first-run-search{position:relative;z-index:5;margin:0 0 12px;text-align:left;}';
		$css .= '.abh-library-first-run-browse{margin:16px 0 0;font-size:.95rem;font-weight:500;text-align:center;}';
		$css .= '.abh-library-first-run-browse a{color:#C98C28;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-library-first-run-browse a:hover,.abh-library-first-run-browse a:focus{color:#D48B1F;}';
		$css .= '.abh-library-tile-watched{font-size:.8rem;font-weight:500;color:#5c6f7c;line-height:1.3;overflow-wrap:anywhere;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-tile-watched{color:var(--abh-muted);}';
		$css .= '.abh-watched-compact{display:none;}';
		$css .= '@media (max-width:480px){.abh-watched-full{display:none;}.abh-watched-compact{display:inline;}}';
		$css .= '.abh-library-split{display:block;width:100%;max-width:100%;margin:0 0 2.25rem;float:none;clear:both;}';
		$css .= '.abh-library-split-title{display:block!important;float:none!important;clear:both;width:100%!important;max-width:100%;margin:0 0 12px;font-size:1.15rem;font-weight:700;line-height:1.3;color:#2A4657;}';
		$css .= '.abh-library-split-count{font-weight:600;color:#7a8b95;}';
		$css .= '.abh-library-split .abh-library-grid:not(.has-avail),.abh-library-split .movie-grid:not(.has-avail){display:grid!important;grid-template-columns:repeat(auto-fill,minmax(160px,1fr))!important;width:100%!important;max-width:100%!important;float:none!important;clear:both;}';
		$css .= '@media (max-width:480px){.abh-library-grid:not(.has-avail),.abh-library-split .abh-library-grid:not(.has-avail),.abh-library-split .movie-grid:not(.has-avail){grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:12px;}}';
		$css .= '.abh-library-split .movie-tile{float:none!important;width:auto!important;max-width:none!important;}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-split-title{color:var(--abh-gold,#C98C28);}';
		$css .= 'html[data-abh-theme="dark"] .abh-library-split-count{color:#9aa8b3;}';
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
		$css .= '.journal-status{display:inline-flex!important;float:none!important;align-items:center;margin:0;padding:.4rem .9rem;border:1px solid #c5d0d6;border-radius:999px;background:#eef2f4;font:inherit;font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;line-height:1.2;color:#5c6f7c!important;cursor:pointer;appearance:none;-webkit-appearance:none;}';
		$css .= '.journal-status:hover,.journal-status:focus,.journal-status:focus-visible{border-color:#C98C28!important;color:#2A4657!important;outline:none;}';
		$css .= '.journal-status.journal-status-watched{border-color:#2A4657!important;background:#2A4657!important;color:#fff!important;}';
		$css .= '.journal-status.journal-status-watched:hover,.journal-status.journal-status-watched:focus,.journal-status.journal-status-watched:focus-visible{border-color:#C98C28!important;background:#1f3442!important;color:#fff!important;}';
		$css .= '.movie-actions{display:flex;align-items:center;justify-content:flex-start;gap:12px;flex-wrap:wrap;margin-top:22px;padding-top:16px;border-top:1px solid rgba(0,0,0,.08);width:100%;}';
		$css .= '.movie-actions button.abh-submit.button{border-radius:999px!important;display:inline-block!important;transition:background .25s ease,border-color .25s ease,box-shadow .25s ease,transform .25s ease;}';
		$css .= '.movie-actions button.abh-submit.button.abh-library-edit:hover{background:linear-gradient(180deg,#FFD67A 0%,#E1A33B 100%)!important;border-color:#C98C28!important;color:#2A4657!important;transform:translateY(-2px)!important;box-shadow:0 4px 10px rgba(0,0,0,.15)!important;}';
		$css .= '.movie-actions button.abh-submit.button.abh-library-edit:focus,.movie-actions button.abh-submit.button.abh-library-edit:focus-visible{outline:none!important;}';
		$css .= '.movie-actions button.abh-submit.button.abh-library-edit:focus:not(:hover){background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;border-color:#B67818!important;transform:none!important;box-shadow:none!important;}';
		$css .= '.movie-actions .abh-submit.button{margin:0!important;display:inline-flex!important;align-items:center;line-height:1!important;}';
		$css .= '.movie-actions .abh-library-remove-link,.movie-actions button.abh-remove-library{appearance:none!important;display:inline-flex!important;align-items:center;width:auto!important;min-height:0!important;margin:0!important;padding:12px 0!important;border:2px solid transparent!important;border-radius:0!important;background:none!important;box-shadow:none!important;transform:none!important;color:#8aa0ae!important;font:inherit!important;font-size:16px!important;font-weight:600!important;line-height:1!important;text-decoration:underline!important;text-underline-offset:3px!important;cursor:pointer;}';
		$css .= '.movie-actions .abh-library-remove-link:hover,.movie-actions button.abh-remove-library:hover,.movie-actions .abh-library-remove-link:focus,.movie-actions button.abh-remove-library:focus{background:none!important;border:0!important;color:#e8c27a!important;box-shadow:none!important;transform:none!important;}';
		$css .= '@media (max-width:63.9375em){.movie-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px 12px;margin-top:10px;padding-top:10px;}.movie-actions .abh-submit.button.abh-gold-hover{width:auto;}}';
		$css .= '.library-toolbar-modes{display:inline-flex;align-items:center;gap:14px;flex:0 0 auto;padding-right:12px;margin-right:2px;border-right:1px solid #e2e8ec;}';
		$css .= '.controls-bar-viewings{align-items:center;flex-wrap:wrap;}';
		$css .= '.library-view-toggle{display:inline-flex;align-items:stretch;gap:0;border:0;border-radius:0;overflow:visible;background:transparent;flex:0 0 auto;height:40px;box-shadow:inset 0 -2px 0 #e7eef2;}';
		$css .= '.library-view-opt{display:inline-flex;align-items:center;justify-content:center;padding:0 .65rem;height:100%;color:#7a8b95;text-decoration:none;border-bottom:2px solid transparent;box-sizing:border-box;position:relative;}';
		$css .= '.library-view-opt svg{display:block;flex:0 0 auto;}';
		$css .= '.library-view-opt:hover,.library-view-opt:focus{color:#F4C15A;text-decoration:none;}';
		$css .= '.library-view-opt.is-active{background:transparent;color:#F4C15A;border-bottom-color:#F4C15A;}';
		$css .= '.library-view-opt.is-active:hover,.library-view-opt.is-active:focus{color:#F4C15A;}';
		// Hover/focus tooltips for the Library and Log view icons. The bubble
		// and its arrow sit below the icon and draw from the same theme tokens the
		// rest of the dark UI uses so they read on the locked dark theme.
		// The theme's Additional CSS still stamps text-transform:uppercase onto
		// .library-view-opt, and a pseudo-element inherits that, which would shout
		// the label; the bubble pins its own casing so it matches the header's
		// Library link.
		$css .= '.library-view-opt::after{content:attr(data-tooltip);position:absolute;top:calc(100% + 9px);left:50%;transform:translate(-50%,-4px);padding:.3rem .58rem;border-radius:6px;background:var(--abh-card-2,#22333e);border:1px solid rgba(244,193,90,.35);color:var(--abh-text,#eef4f8);font-size:.68rem;font-weight:700;letter-spacing:.04em;text-transform:none;line-height:1.2;white-space:nowrap;box-shadow:0 8px 20px rgba(0,0,0,.5);opacity:0;visibility:hidden;pointer-events:none;transition:opacity .14s ease,transform .14s ease;z-index:60;}';
		$css .= '.library-view-opt::before{content:"";position:absolute;top:calc(100% + 4px);left:50%;width:9px;height:9px;transform:translate(-50%,-4px) rotate(45deg);background:var(--abh-card-2,#22333e);border-left:1px solid rgba(244,193,90,.35);border-top:1px solid rgba(244,193,90,.35);opacity:0;visibility:hidden;pointer-events:none;transition:opacity .14s ease,transform .14s ease;z-index:59;}';
		$css .= '.library-view-opt:hover::after,.library-view-opt:focus-visible::after{opacity:1;visibility:visible;transform:translate(-50%,0);}';
		$css .= '.library-view-opt:hover::before,.library-view-opt:focus-visible::before{opacity:1;visibility:visible;transform:translate(-50%,0) rotate(45deg);}';
		$css .= '.journal-viewings{margin:.75rem 0 1rem;}';
		$css .= '.saved-movie-kicker{display:block;margin:0 0 .35rem;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7c86;}';
		$css .= '.saved-movie-public{margin:.35rem 0 .9rem;font-size:.92rem;font-weight:600;line-height:1.3;}';
		$css .= '.saved-movie-public a{color:#C98C28;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.saved-movie-public a:hover,.saved-movie-public a:focus{color:#a5874c;}';
		$css .= '.saved-movie-poster a{display:block;position:relative;}';
		// Poster hover/focus tooltip. A native title= bubble only appears after the
		// browser's own delay, so the poster link carries data-tooltip instead. The
		// theme clips the poster anchor with overflow:hidden (and drops the poster
		// to position:static on small screens), so the bubble has to live inside the
		// poster's own box, pinned to its bottom edge.
		$css .= '.saved-movie-poster a[data-tooltip]::after{content:attr(data-tooltip);position:absolute;left:50%;bottom:10px;z-index:60;padding:.3rem .62rem;border-radius:999px;background:rgba(15,28,38,.88);border:1px solid rgba(244,193,90,.4);color:#eef4f8;font-size:.68rem;font-weight:700;letter-spacing:.04em;line-height:1.2;white-space:nowrap;box-shadow:0 6px 16px rgba(0,0,0,.45);opacity:0;visibility:hidden;pointer-events:none;transform:translate(-50%,4px);transition:opacity .14s ease,transform .14s ease;}';
		$css .= '.saved-movie-poster a[data-tooltip]:hover::after,.saved-movie-poster a[data-tooltip]:focus-visible::after{opacity:1;visibility:visible;transform:translate(-50%,0);}';
		$css .= '.journal-viewings strong{display:block;margin-bottom:8px;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7c86;}';
		$css .= '.journal-viewings-list{display:flex;flex-direction:column;gap:.5rem;margin:0;padding:0;list-style:none;}';
		$css .= '.journal-viewings-list li,.journal-viewing{margin:0;padding:.55rem .75rem;border:1px solid #e2e8ec;border-radius:10px;background:#f7fafb;color:#2A4657;font-size:.95rem;line-height:1.35;}';
		$css .= '.journal-viewing-meta{font-weight:600;color:#2A4657;}';
		$css .= '.journal-viewing.is-scheduled .journal-viewing-meta,.journal-viewing-meta.is-scheduled{color:#B67818;}';
		$css .= '.journal-viewing-edit{appearance:none;-webkit-appearance:none;display:block;width:100%;margin:0;padding:0;border:0;background:transparent;color:inherit;font:inherit;font-weight:inherit;text-align:left;cursor:pointer;}';
		$css .= '.journal-viewing-date{color:inherit;font-weight:inherit;text-decoration:none;}';
		$css .= 'a.journal-viewing-date:hover,a.journal-viewing-date:focus{color:#D48B1F;}';
		$css .= '.journal-viewing-note{margin:.15rem 0 0;font-weight:500;color:#5c6f7c;font-size:.92rem;line-height:1.45;overflow-wrap:anywhere;}';
		$css .= '.journal-viewing-note-more{display:none;}';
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
		$css .= '.abh-mystuff-pinboard,.abh-library-pins{display:flex;flex-direction:column;align-items:stretch;width:100%;max-width:100%;min-width:0;}';
		$css .= '.abh-profile-library-bit{margin:.35rem 0 0;width:100%;}';
		$css .= '.abh-profile-library-bit .abh-profile-form{flex-direction:row;flex-wrap:wrap;align-items:center;max-width:none;width:100%;}';
		$css .= '.abh-profile-library-bit .abh-profile-checks{margin:0;}';
		$css .= '.abh-profile-library-bit .abh-profile-view-link{display:inline-flex;align-items:center;margin:0;padding:0;line-height:1.2;font-size:inherit;font-weight:600;}';
		$css .= '.abh-library-pins{margin:0;}';
		$css .= '.abh-log-calendar{width:100%;max-width:100%;margin:0 0 1.5rem;min-width:0;overflow:visible;}';
		$css .= '.abh-log-cal-filters{display:none;}';
		$css .= '.abh-log-cal-summary{display:flex;flex-wrap:wrap;align-items:center;gap:.3rem .95rem;margin:0;padding:0;font-size:.82rem;font-weight:700;color:#5c6f7c;line-height:1.2;}';
		$css .= '.abh-log-cal-stat{white-space:nowrap;}';
		$css .= '.abh-log-cal-stat.is-quiet{visibility:hidden;}';
		$css .= '.abh-log-cal-foot{display:flex;align-items:center;justify-content:flex-end;margin:.55rem 0 0;padding:0 2px;min-width:0;}';
		$css .= '.abh-log-cal-filter{display:inline-flex;align-items:center;margin:0;padding:0;border:0;background:transparent;color:#7a8f9e;font-size:12px;font-weight:400;line-height:1.2;text-decoration:none;cursor:pointer;}';
		$css .= '.abh-log-cal-filter:hover,.abh-log-cal-filter:focus{color:#F4C15A;outline:none;}';
		$css .= '.abh-log-cal-filter.is-on{color:#F4C15A;}';
		$css .= '.abh-log-cal-filter::before{content:"";display:inline-block;width:12px;height:12px;margin-right:6px;border:1.5px solid currentColor;border-radius:3px;background:transparent;box-sizing:border-box;flex:0 0 auto;}';
		$css .= '.abh-log-cal-filter.is-on::before{background:#F4C15A;border-color:#F4C15A;box-shadow:inset 0 0 0 2px #fff;}';
		$css .= '.entry-content .abh-log-cal-foot a.abh-log-cal-filter{background:transparent!important;border-color:transparent!important;color:#7a8f9e!important;text-decoration:none;}';
		$css .= '.entry-content .abh-log-cal-foot a.abh-log-cal-filter:hover,.entry-content .abh-log-cal-foot a.abh-log-cal-filter:focus,.entry-content .abh-log-cal-foot a.abh-log-cal-filter.is-on{color:#F4C15A!important;}';
		$css .= '.abh-library-viewings-mode{min-width:0;max-width:100%;overflow:visible;margin-top:0;padding-top:0;}';
		$css .= '.abh-log-cal-wd-short{display:none;}';
		$css .= '.abh-log-cal-nav{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);align-items:center;gap:8px 12px;margin:0 0 12px;}';
		$css .= '.abh-log-cal-nav-core{display:flex;align-items:baseline;justify-content:center;gap:8px;min-width:0;grid-column:2;}';
		$css .= '.abh-log-cal-nav .abh-log-cal-summary{min-width:0;grid-column:1;}';
		$css .= '.abh-log-cal-heading{margin:0;flex:1;display:flex;align-items:center;justify-content:center;gap:.5rem;font-size:1.15rem;font-weight:700;color:#2A4657;line-height:1.2;}';
		$css .= '.abh-log-cal-month{display:inline-block;}';
		$css .= '.abh-log-cal-month-full{display:inline;}.abh-log-cal-month-short{display:none;}';
		$css .= '.abh-log-cal-year-form{margin:0;padding:0;border:0;background:none;max-width:none;}';
		$css .= '.abh-log-cal-year-go{display:inline-block;height:36px;margin:0 0 12px;padding:0 .9rem;border:1px solid #c5d0d6;border-radius:999px;background:#fff;color:#7a8b95;font-size:.85rem;font-weight:700;line-height:34px;cursor:pointer;}';
		$css .= '#abh-log-cal-year{display:inline-block;box-sizing:border-box;width:auto!important;max-width:7.5rem;flex:0 0 auto;height:36px;margin:0;padding:0 2rem 0 .75rem;border:1px solid #c5d0d6;border-radius:999px;background:#fff;color:#7a8b95;font-size:.95rem;font-weight:700;line-height:34px;cursor:pointer;appearance:none;-webkit-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'20\' height=\'20\' viewBox=\'0 0 20 20\' fill=\'%237a8b95\'%3E%3Cpath d=\'M5 7l5 5 5-5\'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right .55rem center;background-size:12px 12px;}';
		$css .= '.abh-log-cal-today{display:inline-flex;align-items:center;justify-content:center;height:36px;padding:0 .9rem;border-radius:999px;border:1px solid #c5d0d6;background:#fff;color:#7a8b95;text-decoration:none;font-size:.85rem;font-weight:700;line-height:1;white-space:nowrap;}';
		$css .= 'a.abh-log-cal-today:hover,a.abh-log-cal-today:focus,#abh-log-cal-year:hover,#abh-log-cal-year:focus,.abh-log-cal-year-go:hover,.abh-log-cal-year-go:focus{color:#F4C15A;background:#fff;border-color:#F4C15A;outline:none;}';
		$css .= '.abh-log-cal-today.is-current{color:#F4C15A;border-color:#F4C15A;cursor:pointer;}';
		$css .= '.abh-log-cal-prev,.abh-log-cal-next{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:999px;border:1px solid #c5d0d6;background:#fff;color:#7a8b95;text-decoration:none;font-size:1.25rem;line-height:1;}';
		$css .= '.abh-log-cal-prev:hover,.abh-log-cal-prev:focus,.abh-log-cal-next:hover,.abh-log-cal-next:focus{color:#F4C15A;background:#fff;border-color:#F4C15A;outline:none;}';
		$css .= '.abh-log-cal-next.is-disabled{opacity:.35;border-color:#c5d0d6;background:#fff;color:#7a8b95;pointer-events:none;}';
		$css .= '.controls-bar-viewings .abh-log-cal-year-form{flex:1 1 auto;min-width:0;margin:0;}';
		$css .= '.controls-bar-viewings .abh-log-cal-nav{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);width:100%;margin:0;align-items:center;gap:8px 12px;}';
		$css .= '.controls-bar-viewings .abh-log-cal-heading{flex:0 1 auto;justify-content:center;}';
		$css .= '.controls-bar-viewings .abh-log-cal-prev,.controls-bar-viewings .abh-log-cal-next{flex:0 0 auto;}';
		$css .= '.controls-bar-viewings .abh-log-cal-year-go{margin:0;}';
		$css .= '.abh-log-cal-weekdays,.abh-log-cal-days{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));width:100%;box-sizing:border-box;}';
		$css .= '.abh-log-cal-days{border:1px solid #e2e8ec;border-radius:8px;overflow:hidden;background:transparent;}';
		$css .= '.abh-log-cal-dots,.abh-log-cal-dot-more,.abh-log-cal-agenda,.abh-log-cal-assign{display:none;}';
		$css .= '.abh-log-cal-weekdays span{text-align:center;font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#5c6f7c;padding:.35rem 0;}';
		$css .= '.abh-log-cal-day{min-height:4.75rem;border:0;border-right:1px solid #e2e8ec;border-bottom:1px solid #e2e8ec;padding:.28rem .32rem .32rem;background:transparent;box-sizing:border-box;min-width:0;overflow:hidden;}';
		$css .= '.abh-log-cal-day:nth-child(7n){border-right:0;}';
		$css .= '.abh-log-cal-item-year{font-weight:500;}';
		$css .= '.abh-log-cal-day.is-pad{background:transparent;min-height:0;padding:0;}';
		$css .= '.abh-log-cal-day.is-today{box-shadow:none;}';
		$css .= '.abh-log-cal-day.is-today .abh-log-cal-num{color:#F4C15A;}';
		$css .= '.abh-log-cal-day.is-drop{background:rgba(244,193,90,.12);box-shadow:inset 0 0 0 2px #F4C15A;}';
		$css .= '.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad){cursor:pointer;}';
		$css .= '@media (hover:hover) and (pointer:fine){.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad):hover,.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad):focus-visible{background:rgba(244,193,90,.12);box-shadow:inset 0 0 0 2px #F4C15A;outline:none;}.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad):hover .abh-log-cal-num,.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad):focus-visible .abh-log-cal-num{color:#F4C15A;}}';
		$css .= '.abh-log-cal-day.is-jump{box-shadow:inset 0 0 0 2px #D48B1F;}';
		$css .= '.abh-log-cal-num{display:block;font-size:.78rem;font-weight:700;color:#2A4657;margin:0 0 .18rem;}';
		// A busy day clips its list to the cell height, so the cell shows its
		// first film and this More… opener for the rest. It is a button, so
		// strip the button chrome and style it as the small link it reads as.
		$css .= '.abh-log-cal-more{display:inline-block;margin:0;padding:0;border:0;border-radius:4px;background:transparent;font:inherit;font-size:.72rem;font-weight:700;color:#7a8b95;line-height:1.3;text-align:left;text-decoration:underline;text-underline-offset:2px;cursor:pointer;appearance:none;-webkit-appearance:none;}';
		$css .= '.abh-log-cal-more:hover,.abh-log-cal-more:focus-visible,.abh-log-cal-more[aria-expanded="true"]{color:#F4C15A;}';
		$css .= '.abh-log-cal-more:focus-visible{outline:2px solid #F4C15A;outline-offset:2px;}';
		$css .= '.abh-log-cal-item{display:block;margin:0 0 .28rem;padding:.22rem .38rem;border-radius:999px;background:#f3f7f9;color:#2A4657;text-decoration:none;font-size:.78rem;line-height:1.25;font-weight:600;box-shadow:inset 0 0 0 1px #c5d0d6;}';
		$css .= '.abh-log-cal-item.is-scheduled{background:rgba(244,193,90,.14);color:#B67818;box-shadow:inset 0 0 0 1px rgba(182,120,24,.35);}';
		$css .= '.abh-log-cal-timer{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:18px;height:18px;margin:0 0 0 .2rem;color:#F4C15A;vertical-align:middle;}';
		$css .= '.abh-log-cal-timer svg{display:block;width:18px;height:18px;}';
		$css .= '.abh-log-cal-item{display:inline-flex;align-items:center;flex-wrap:wrap;gap:.28rem;cursor:pointer;}';
		$css .= '.abh-log-cal-name,.abh-log-cal-title{flex:0 1 auto;color:inherit;text-decoration:none;cursor:pointer;}';
		$css .= '.abh-log-cal-item-year{padding:0 .05rem;}';
		$css .= '.abh-log-cal-item[data-entry-id]{cursor:pointer;}';
		$css .= '.abh-log-cal-item.is-cal-drag{-webkit-user-select:none;user-select:none;cursor:pointer;}';
		$css .= '.abh-log-cal-item.is-cal-drag .abh-log-cal-name{-webkit-user-drag:none;}';
		$css .= '.abh-log-cal-item.is-cal-day-move{-webkit-user-select:none;user-select:none;cursor:pointer;touch-action:none;}';
		$css .= '.abh-log-cal-item.is-cal-day-move .abh-log-cal-name{-webkit-user-drag:none;}';
		$css .= '.abh-log-cal-item.is-cal-day-move.is-cal-dragging{cursor:grabbing;}';
		$css .= '.abh-log-cal-check{display:none;}';
		$css .= '.abh-log-cal-handle{appearance:none;-webkit-appearance:none;display:none;align-items:center;justify-content:center;flex:0 0 auto;width:18px;min-width:18px;min-height:22px;margin:0 .05rem 0 -.18rem;padding:0;border:0;border-radius:999px;background:transparent;color:#8a9aa4;cursor:grab;vertical-align:middle;touch-action:none;}';
		$css .= '.abh-log-cal-handle svg{display:block;width:10px;height:16px;fill:currentColor;}';
		$css .= '.abh-log-cal-handle:hover,.abh-log-cal-handle:focus-visible{color:#F4C15A;outline:none;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-handle,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-handle,.abh-log-cal-month-films .abh-log-cal-handle,.abh-log-cal-day .abh-log-cal-handle,#abh-log-cal-pop .abh-log-cal-handle{display:inline-flex;}';
		$css .= '.abh-log-cal-day .abh-log-cal-handle,#abh-log-cal-pop .abh-log-cal-handle{width:14px;min-width:14px;min-height:18px;margin:0 .04rem 0 -.08rem;}';
		$css .= '.abh-log-cal-day .abh-log-cal-handle svg,#abh-log-cal-pop .abh-log-cal-handle svg{width:8px;height:13px;}';
		$css .= '@media (max-width:700px){.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-handle,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-handle,.abh-log-cal-month-films .abh-log-cal-handle{width:22px;min-width:22px;min-height:22px;margin:.12em .08rem 0 0;align-self:flex-start;}.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-handle svg,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-handle svg,.abh-log-cal-month-films .abh-log-cal-handle svg{width:12px;height:18px;}}';
		$css .= '.abh-log-cal-item.is-cal-dragging .abh-log-cal-handle,.abh-log-cal-ghost .abh-log-cal-handle{cursor:grabbing;color:#F4C15A;}';
		$css .= '.abh-log-cal-day .abh-log-cal-item{display:block;max-height:none;-webkit-line-clamp:unset;overflow:visible;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-item{display:inline-flex;align-items:center;flex-wrap:wrap;gap:.1rem;max-height:none;-webkit-line-clamp:unset;overflow:visible;}';
		$css .= '.abh-log-cal-item.is-cal-dragging{opacity:.4;}';
		$css .= '.abh-log-cal-ghost{position:fixed;z-index:100140;margin:0;pointer-events:none;opacity:.92;box-shadow:0 10px 24px rgba(0,0,0,.35);cursor:grabbing;}';
		$css .= '.abh-log-cal-ghost-n{position:absolute;top:-.45rem;right:-.45rem;min-width:1.15rem;height:1.15rem;padding:0 .28rem;border-radius:999px;background:#F4C15A;color:#1a2a35;font-size:.68rem;font-weight:800;line-height:1.15rem;text-align:center;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"],.abh-log-cal-bucket[data-kind="month"],.abh-log-cal-bucket[data-kind="undated"]{min-height:0;padding:.85rem .95rem .75rem;border:1px solid #dbe4ea;border-radius:14px;background:#f6f8fa;box-sizing:border-box;transition:background-color .12s ease,box-shadow .12s ease;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"],.abh-log-cal-bucket[data-kind="month"]{margin:0;}';
		$css .= '.abh-log-cal-card{--abh-cal-bump:3.15rem;--abh-cal-r:14px;--abh-cal-notch-start:calc(50% - 10rem);--abh-cal-notch-end:calc(50% + 10rem);--abh-cal-clip:polygon('
		. 'calc(var(--abh-cal-notch-start) + var(--abh-cal-r)) 0,'
		. 'calc(var(--abh-cal-notch-end) - var(--abh-cal-r)) 0,'
		. 'calc(var(--abh-cal-notch-end) - var(--abh-cal-r) * 0.293) calc(var(--abh-cal-r) * 0.293),'
		. 'var(--abh-cal-notch-end) var(--abh-cal-r),'
		. 'var(--abh-cal-notch-end) calc(var(--abh-cal-bump) - var(--abh-cal-r)),'
		. 'calc(var(--abh-cal-notch-end) + var(--abh-cal-r) * 0.293) calc(var(--abh-cal-bump) - var(--abh-cal-r) * 0.293),'
		. 'calc(var(--abh-cal-notch-end) + var(--abh-cal-r)) var(--abh-cal-bump),'
		. 'calc(100% - var(--abh-cal-r)) var(--abh-cal-bump),'
		. 'calc(100% - var(--abh-cal-r) * 0.293) calc(var(--abh-cal-bump) + var(--abh-cal-r) * 0.293),'
		. '100% calc(var(--abh-cal-bump) + var(--abh-cal-r)),'
		. '100% calc(100% - var(--abh-cal-r)),'
		. 'calc(100% - var(--abh-cal-r) * 0.293) calc(100% - var(--abh-cal-r) * 0.293),'
		. 'calc(100% - var(--abh-cal-r)) 100%,'
		. 'var(--abh-cal-r) 100%,'
		. 'calc(var(--abh-cal-r) * 0.293) calc(100% - var(--abh-cal-r) * 0.293),'
		. '0 calc(100% - var(--abh-cal-r)),'
		. '0 calc(var(--abh-cal-bump) + var(--abh-cal-r)),'
		. 'calc(var(--abh-cal-r) * 0.293) calc(var(--abh-cal-bump) + var(--abh-cal-r) * 0.293),'
		. 'var(--abh-cal-r) var(--abh-cal-bump),'
		. 'calc(var(--abh-cal-notch-start) - var(--abh-cal-r)) var(--abh-cal-bump),'
		. 'calc(var(--abh-cal-notch-start) - var(--abh-cal-r) * 0.293) calc(var(--abh-cal-bump) - var(--abh-cal-r) * 0.293),'
		. 'var(--abh-cal-notch-start) calc(var(--abh-cal-bump) - var(--abh-cal-r)),'
		. 'var(--abh-cal-notch-start) var(--abh-cal-r),'
		. 'calc(var(--abh-cal-notch-start) + var(--abh-cal-r) * 0.293) calc(var(--abh-cal-r) * 0.293)'
		. ');position:relative;z-index:0;margin:calc(-1 * var(--abh-cal-bump)) 0 0;overflow:visible;}'
		. '.abh-library-loop-head-cal + .abh-library-wrap .abh-log-cal-card,.abh-library-viewings-mode .abh-log-cal-card{margin-top:calc(-1 * var(--abh-cal-bump));}'
		. '.abh-log-cal-card-stroke{position:absolute;inset:0;z-index:0;pointer-events:none;overflow:visible;filter:drop-shadow(0 1px 0 #dbe4ea) drop-shadow(0 -1px 0 #dbe4ea) drop-shadow(1px 0 0 #dbe4ea) drop-shadow(-1px 0 0 #dbe4ea);}'
		. '.abh-log-cal-card-edge{position:absolute;inset:0;background:#f6f8fa;clip-path:var(--abh-cal-clip);}'
		. '.abh-log-cal-bucket[data-kind="cal"]{position:relative;z-index:1;margin:0;padding:calc(var(--abh-cal-bump) + .35rem) .95rem .75rem;border:0;border-radius:14px;background:transparent;box-sizing:border-box;clip-path:var(--abh-cal-clip);}'
		. '@media (max-width:720px){.abh-log-cal-card{--abh-cal-bump:3.6rem;--abh-cal-clip:inset(0 round 14px);}.abh-log-cal-bucket[data-kind="cal"]{padding-left:.7rem;padding-right:.7rem;padding-bottom:.55rem;}.abh-log-cal-foot{justify-content:center;margin-top:.4rem;}.entry-content .abh-library-loop-head-cal a.abh-log-cal-prev,.entry-content .abh-library-loop-head-cal a.abh-log-cal-next{font-size:26px!important;width:44px;min-width:44px;height:44px;}}';
		$css .= '.abh-log-cal-month-films{min-height:2.6rem;}';
		$css .= '.abh-log-cal-bucket[data-kind="month"].is-cal-empty{padding-top:.55rem;padding-bottom:.55rem;}';
		$css .= '.abh-log-cal-bucket[data-kind="month"].is-cal-empty .abh-log-cal-bucket-head{margin-bottom:0;}';
		$css .= '.abh-log-cal-bucket[data-kind="month"].is-cal-empty .abh-log-cal-month-films{min-height:0;height:0;overflow:hidden;margin:0;padding:0;border:0;}';
		$css .= '.abh-log-cal-month-films.is-drop{background:rgba(244,193,90,.12);box-shadow:inset 0 0 0 2px #F4C15A;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"].is-drop,.abh-log-cal-bucket[data-kind="undated"].is-drop,.abh-log-cal-bucket[data-kind="month"].is-drop{background:rgba(244,193,90,.12);box-shadow:inset 0 0 0 2px #F4C15A;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"],.abh-log-cal-bucket[data-kind="month"]{position:relative;}';
		$css .= '.abh-log-cal-move-here{display:none;}';
		$css .= '.abh-log-cal-year-drop,.abh-log-cal-month-drop{display:none;position:absolute;inset:0;z-index:4;margin:0;padding:0;border:0;border-radius:inherit;background:transparent;cursor:pointer;pointer-events:auto;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"].is-cal-assign .abh-log-cal-year-drop,.abh-log-cal-bucket[data-kind="month"].is-cal-assign .abh-log-cal-month-drop{display:block;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item,.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-bucket-tools,.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item,.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-bucket-tools{position:relative;z-index:5;}';
		$css .= '.abh-log-cal-year-field,.abh-log-cal-month-field{pointer-events:auto;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"].is-cal-assign,.abh-log-cal-bucket[data-kind="month"].is-cal-assign{-webkit-user-select:none;user-select:none;cursor:pointer;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"].is-cal-assign .abh-log-cal-year-field,.abh-log-cal-bucket[data-kind="month"].is-cal-assign .abh-log-cal-month-field{position:relative;z-index:5;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"].is-drop .abh-log-cal-year-field,.abh-log-cal-year-field.is-drop,.abh-log-cal-bucket[data-kind="month"].is-drop .abh-log-cal-month-field,.abh-log-cal-month-field.is-drop{color:#F4C15A;}';
		$css .= '@media (hover:hover) and (pointer:fine){.abh-log-cal-bucket[data-kind="year"].is-cal-assign:hover:not(:has(.abh-log-cal-bucket-tools:hover)),.abh-log-cal-bucket[data-kind="month"].is-cal-assign:hover:not(:has(.abh-log-cal-bucket-tools:hover)),.abh-log-cal-bucket[data-kind="undated"].is-cal-assign:hover:not(:has(.abh-log-cal-item:hover)):not(:has(.abh-log-cal-undated-sort:hover)){background:rgba(244,193,90,.12);box-shadow:inset 0 0 0 2px #F4C15A;}.abh-log-cal-bucket[data-kind="year"].is-cal-assign:hover:not(:has(.abh-log-cal-bucket-tools:hover)) .abh-log-cal-year-field,.abh-log-cal-bucket[data-kind="month"].is-cal-assign:hover:not(:has(.abh-log-cal-bucket-tools:hover)) .abh-log-cal-month-field,.abh-log-cal-bucket[data-kind="undated"].is-cal-assign:hover:not(:has(.abh-log-cal-item:hover)):not(:has(.abh-log-cal-undated-sort:hover)) .abh-log-cal-bucket-head h3{color:#F4C15A;}}';
		$css .= '.abh-log-cal-open-month,.abh-log-cal-open-year{margin:1.1rem 0 0;}'
		. '.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"],.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]{margin:0;}'
		. '.abh-log-cal-extras .abh-log-cal-bucket[data-kind="undated"]{margin:1.1rem 0 0;}';
		$css .= '.abh-log-cal-year-films{min-height:2.6rem;}';
		$css .= '.abh-log-cal-year-clear{display:none;}';
		$css .= '.abh-log-cal-year-clear:hover,.abh-log-cal-year-clear:focus-visible{color:#F4C15A;outline:none;}';
		$css .= '.abh-log-cal-undated-sort{display:inline-flex;align-items:center;gap:2px;margin:0;padding:3px;border:1px solid #3d5563;border-radius:999px;background:#162129;box-sizing:border-box;overflow:hidden;}';
		$css .= 'button.abh-log-cal-undated-sort-opt,.abh-log-cal-undated-sort-opt{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;height:32px;min-height:32px;margin:0;padding:0 14px;border:0;border-radius:999px;background:transparent;color:#9aafbb;font:inherit;font-size:.78rem;font-weight:700;letter-spacing:0;line-height:32px;text-transform:none;white-space:nowrap;cursor:pointer;}';
		$css .= 'button.abh-log-cal-undated-sort-opt:hover,button.abh-log-cal-undated-sort-opt:focus-visible,.abh-log-cal-undated-sort-opt:hover,.abh-log-cal-undated-sort-opt:focus-visible{color:#F4C15A;background:transparent;outline:none;}';
		$css .= 'button.abh-log-cal-undated-sort-opt.is-current,button.abh-log-cal-undated-sort-opt.is-current:hover,button.abh-log-cal-undated-sort-opt.is-current:focus-visible,.abh-log-cal-undated-sort-opt.is-current,.abh-log-cal-undated-sort-opt.is-current:hover,.abh-log-cal-undated-sort-opt.is-current:focus-visible{color:#182533;background:#F4C15A;}';
		$css .= '.abh-log-cal-undated-sort.is-sort-off{opacity:.45;pointer-events:none;}';
		$css .= 'button.abh-log-cal-undated-sort-opt:disabled,button.abh-log-cal-undated-sort-opt:disabled:hover,button.abh-log-cal-undated-sort-opt:disabled:focus-visible,.abh-log-cal-undated-sort.is-sort-off .abh-log-cal-undated-sort-opt,.abh-log-cal-undated-sort.is-sort-off .abh-log-cal-undated-sort-opt.is-current,.abh-log-cal-undated-sort.is-sort-off .abh-log-cal-undated-sort-opt:hover,.abh-log-cal-undated-sort.is-sort-off .abh-log-cal-undated-sort-opt.is-current:hover{cursor:default;color:#9aafbb;background:transparent;}';
		$css .= '.abh-log-cal-undated-body{display:flex;flex-direction:column;align-items:stretch;gap:0;width:100%;box-sizing:border-box;}';
		$css .= '.abh-log-cal-undated-films{flex:1 1 auto;min-width:0;}';
		$css .= '@media (hover:hover) and (pointer:fine){.abh-log-cal-item:hover{background:#eef3f6;color:#F4C15A;}.abh-log-cal-item.is-scheduled:hover{background:rgba(244,193,90,.22);}.abh-log-cal-item:hover .abh-log-cal-name,.abh-log-cal-name:hover,.abh-log-cal-name:focus{color:#F4C15A!important;}}';
		$css .= '.abh-log-cal-item.is-cal-selected,.abh-log-cal-item.is-cal-selected:hover,.abh-log-cal-item.is-cal-selected:focus-within{box-shadow:inset 0 0 0 2px #F4C15A;background:rgba(244,193,90,.18);color:#F4C15A;}';
		$css .= '.abh-log-cal-format{display:block;font-weight:500;color:#6b7c86;font-size:.7rem;}';
		$css .= '.abh-log-cal-day .abh-log-cal-format{display:none;}';
		$css .= '.abh-log-cal-rating{display:inline-flex;align-items:center;margin:0 0 0 .15rem;color:#F4C15A;vertical-align:middle;}';
		$css .= '.abh-log-cal-rating svg{width:12px;height:12px;display:block;}';
		$css .= '.abh-log-cal-rating .abh-icon-fill{fill:currentColor;}';
		$css .= '.abh-log-cal-bucket{margin:1.1rem 0 0;padding-top:.85rem;border-top:1px solid #e2e8ec;}';
		$css .= '.abh-log-cal-bucket h3{margin:0 0 .55rem;font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#7a8b95;}';
		$css .= '.abh-log-cal-bucket-head{display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:0 0 .55rem;}';
		$css .= '.abh-log-cal-bucket-head h3{margin:0;width:auto;max-width:none;flex:1 1 auto;min-width:0;}';
		$css .= '.abh-log-cal-undate{appearance:none;-webkit-appearance:none;height:26px;margin:0;padding:0;border:0;border-radius:6px;background:transparent;color:#7a8b95;font:inherit;font-size:.72rem;font-weight:700;letter-spacing:.04em;line-height:26px;white-space:nowrap;cursor:pointer;}';
		$css .= '.abh-log-cal-undate:hover,.abh-log-cal-undate:focus-visible{color:#F4C15A;outline:none;}';
		$css .= '.abh-log-cal-undate.is-active,.abh-log-cal-undate:not(:disabled){color:#F4C15A;opacity:1;}';
		$css .= '.abh-log-cal-undate:disabled{opacity:.4;cursor:default;color:#7a8b95;}';
		$css .= '.abh-log-cal-undate:disabled:hover,.abh-log-cal-undate:disabled:focus-visible{color:#7a8b95;}';
		$css .= '.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-bucket-head,.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-bucket-head,.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-bucket-head{display:flex;align-items:center;flex-wrap:wrap;gap:.45rem .5rem;}';
		$css .= '.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-bucket-head h3,.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-bucket-head h3,.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-bucket-head h3{width:auto;max-width:none;margin:0;white-space:nowrap;flex:1 1 auto;}';
		$css .= '.abh-log-cal-month-abbr{display:none;}';
		$css .= '@media (max-width:720px){.abh-log-cal-month-long{display:none;}.abh-log-cal-month-abbr{display:inline;}}';
		$css .= '.abh-log-cal-bucket-tools{display:flex;align-items:center;gap:.4rem;margin-left:auto;}';
		$css .= '.abh-log-cal-bucket-foot{display:flex;justify-content:flex-end;position:relative;z-index:5;margin:.15rem 0 0;padding:0;}';
		$css .= '.abh-log-cal-bucket.is-cal-empty .abh-log-cal-bucket-foot{margin-top:0;}';
		$css .= '.abh-log-cal-bucket.is-cal-empty .abh-log-cal-undated-sort{display:none;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item,.abh-log-cal-month-films .abh-log-cal-item{display:inline-flex;flex-wrap:nowrap;align-items:flex-start;gap:.3rem;margin:0 .5rem .5rem 0;padding:.34rem .72rem;border-radius:999px;box-sizing:border-box;max-width:100%;max-height:none;overflow:visible;-webkit-line-clamp:unset;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-name,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-name,.abh-log-cal-month-films .abh-log-cal-name{flex:1 1 auto;min-width:0;}';
		$css .= '.abh-log-cal-day .abh-log-cal-item,.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-day .abh-log-cal-item{display:block;margin:0;max-width:100%;padding:.16rem .32rem;border-radius:8px;box-sizing:border-box;max-height:none;overflow:visible;-webkit-line-clamp:unset;box-shadow:inset 0 0 0 1px #c5d0d6;}';
		$css .= '.abh-log-cal-day .abh-log-cal-handle{display:inline-flex;vertical-align:top;margin:.12em .2rem 0 0;}';
		$css .= '.abh-log-cal-day .abh-log-cal-name,.abh-log-cal-day .abh-log-cal-title,.abh-log-cal-day .abh-log-cal-item-year{display:inline;vertical-align:top;}';
		$css .= '.abh-log-cal-day .abh-log-cal-timer,.abh-log-cal-day .abh-log-cal-rating{display:inline-flex;vertical-align:top;margin:.05em 0 0 .15rem;}';
		$css .= '.abh-log-cal-bucket .abh-log-cal-name,.abh-log-cal-bucket .abh-log-cal-title,.abh-log-cal-bucket .abh-log-cal-item-year{display:inline;line-height:1.35;vertical-align:middle;}';
		$css .= '.abh-log-cal-bucket .abh-log-cal-year-clear{align-self:center;margin:0 0 0 .05rem;}';
		// The full-list popup lives on <body> (not in the cell) so the grid's
		// own overflow:hidden never clips it. It reuses the day chips, but shows
		// the year, format and rating that a phone hides inline.
		$css .= '#abh-log-cal-pop{position:fixed;left:0;top:0;z-index:900;display:none;box-sizing:border-box;width:max-content;min-width:12rem;max-width:min(22rem,calc(100vw - 1rem));max-height:min(70vh,26rem);overflow:auto;-webkit-overflow-scrolling:touch;padding:.55rem .6rem .6rem;border:1px solid #c5d0d6;border-radius:12px;background:#fff;box-shadow:0 14px 34px rgba(0,0,0,.26);}';
		$css .= '#abh-log-cal-pop.is-open{display:block;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-pop-head{margin:0 0 .5rem;font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#7a8b95;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-pop-list{display:flex;flex-direction:column;gap:.3rem;margin:0;padding:0;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-item{margin:0;padding:.36rem .55rem;font-size:.8rem;line-height:1.3;max-height:none;overflow:visible;display:inline-flex;align-items:center;gap:.28rem;-webkit-line-clamp:unset;white-space:normal;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-timer{margin:0 0 0 .2rem;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-item-year{display:inline;font-weight:500;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-format{display:block;font-size:.72rem;}';
		$css .= '#abh-log-cal-pop .abh-log-cal-rating{display:inline-flex;}';
		$css .= '@media (max-width:700px){';
		$css .= '.abh-log-cal-nav{gap:6px;margin:0 0 8px;}';
		$css .= '.abh-log-cal-heading{font-size:.95rem;gap:.35rem;min-width:0;}';
		$css .= '.abh-log-cal-prev,.abh-log-cal-next{width:32px;height:32px;flex:0 0 auto;}';
		$css .= '.abh-log-cal-today{height:32px;padding:0 .65rem;font-size:.75rem;}';
		$css .= '.abh-log-cal-nav .abh-log-cal-summary{font-size:.72rem;}';
		$css .= '.abh-log-cal-summary{font-size:.75rem;gap:.25rem .75rem;}';
		$css .= '.abh-log-cal-filter{font-size:11px;font-weight:500;}';
		$css .= '.abh-log-cal-filter::before{width:11px;height:11px;margin-right:5px;}';
		$css .= '#abh-log-cal-year{height:32px;line-height:30px;font-size:.85rem;padding:0 1.6rem 0 .55rem;}';
		$css .= '.abh-log-cal-year-go{height:32px;line-height:30px;font-size:.75rem;padding:0 .65rem;margin:0 0 8px;}';
		$css .= '.abh-log-cal-wd-full{display:none;}';
		$css .= '.abh-log-cal-wd-short{display:inline;}';
		$css .= '.abh-log-cal-weekdays span{font-size:.62rem;letter-spacing:0;padding:.2rem 0;}';
		$css .= '.abh-log-cal-day{min-height:3.5rem;padding:.16rem .12rem .2rem;}';
		$css .= '.abh-log-cal-num{font-size:.68rem;margin:0 0 .12rem;}';
		$css .= '.abh-log-cal-more{font-size:.62rem;margin:0 0 .1rem;}';
		$css .= '.abh-log-cal-item{font-size:.62rem;padding:.1rem .15rem;margin:0 0 .15rem;line-height:1.15;max-height:3.6em;overflow:hidden;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:3;}';
		$css .= '.abh-log-cal-day .abh-log-cal-handle,.abh-log-cal-day .abh-log-cal-item-year,.abh-log-cal-day .abh-log-cal-timer,.abh-log-cal-day .abh-log-cal-rating,.abh-log-cal-day .abh-log-cal-format{display:none;}';
		$css .= '.abh-log-cal-day .abh-log-cal-item{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:3;max-height:3.7em;overflow:hidden;padding:.1rem .2rem;font-size:.68rem;line-height:1.2;word-break:normal;overflow-wrap:break-word;}';
		$css .= '.abh-log-cal-day .abh-log-cal-name,.abh-log-cal-day .abh-log-cal-title{display:inline;vertical-align:top;}';
		$css .= '.abh-log-cal-item-year,.abh-log-cal-format,.abh-log-cal-rating{display:none;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item,.abh-log-cal-month-films .abh-log-cal-item{font-size:.78rem;padding:.3rem .55rem;margin:0 .4rem .4rem 0;line-height:1.3;max-height:none;overflow:visible;display:inline-flex;flex-wrap:nowrap;align-items:flex-start;gap:.28rem;max-width:100%;-webkit-line-clamp:unset;}';
		$css .= '.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item-year,.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item-year,.abh-log-cal-month-films .abh-log-cal-item-year{display:inline;font-weight:500;}';
		$css .= '.library-toolbar-modes{gap:8px;flex-wrap:nowrap;width:100%;justify-content:flex-start;padding-right:0;margin-right:0;border-right:0;}';
		// The theme's own Additional CSS stacks the toolbar under 768px (it wraps
		// .controls-bar and stretches .library-toolbar-modes to a full row) and
		// that file loads after this inline block, so the viewings row has to
		// out-specify it: the doubled class beats the theme's single .controls-bar
		// on the same element and keeps the calendar in step with the
		// Library/Log icons instead of dropping to its own line.
		$css .= '.controls-bar.controls-bar-viewings{flex-direction:row;align-items:center;flex-wrap:nowrap;}';
		$css .= '.controls-bar-viewings .library-toolbar-modes{width:auto;flex:0 1 auto;min-width:0;padding-right:8px;margin-right:0;border-right:1px solid #e2e8ec;}';
		// The theme's Additional CSS loads after this block and re-pins the modes
		// box to flex:0 0 auto, which is what let the pill row push the month nav
		// past the right edge. The doubled class carries the specificity needed
		// to keep the box shrinkable on a phone, so the toolbar shrinks the pill
		// row instead of scrolling the whole page sideways.
		$css .= '.controls-bar.controls-bar-viewings .library-toolbar-modes{flex:0 1 auto;min-width:0;}';
		// Six pills and a month nav cannot both fit 360px, and the nav's own
		// controls do not survive being squeezed: the Today pill slid over the
		// next arrow while the empty heading shrank to 35px. On a phone the nav
		// keeps the width its controls need and the pill strip, which scrolls its
		// own overflow, gives up the rest.
		$css .= '.controls-bar.controls-bar-viewings .abh-log-cal-heading{min-width:max-content;}';
		$css .= '.controls-bar.controls-bar-viewings .abh-log-cal-year-form{flex:0 0 auto;min-width:0;}';
		$css .= '.controls-bar.controls-bar-viewings .library-toolbar-modes{flex:1 1 auto;min-width:0;}';
		$css .= '.controls-bar-viewings .library-view-toggle{width:auto;flex:0 0 auto;}';
		$css .= '.controls-bar-viewings .library-view-opt{flex:0 0 auto;}';
		$css .= '.controls-bar-viewings .abh-log-cal-year-form{flex:1 1 auto;width:auto;min-width:0;}';
		$css .= '.controls-bar.controls-bar-viewings .abh-log-cal-nav{display:grid;grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);flex-wrap:nowrap;width:100%;gap:6px;}';
		$css .= '.controls-bar-viewings .abh-log-cal-heading{flex-wrap:nowrap;gap:.25rem;}';
		$css .= '.controls-bar:not(.controls-bar-viewings) .library-toolbar-modes{justify-content:space-between;}';
		$css .= '.library-view-toggle{height:36px;flex:0 1 auto;min-width:0;}';
		$css .= '.library-view-opt{padding:0 .45rem;}';
		// The six pills run to about 490px and a phone gives the row far less, so
		// an unshrinkable row overflowed the page and, on the Watch Log, squeezed
		// the month nav to zero width behind them: the toolbar scrolled sideways
		// and the arrows could not be tapped at all. Keep the one compact line the
		// toolbar is designed around, but let the row shrink into the space it is
		// given and scroll its own overflow, so the page stays exactly one screen
		// wide and every pill is a swipe away.
		$css .= '.watch-filter{flex:0 1 auto!important;width:auto!important;max-width:100%;min-width:0!important;height:36px;padding:2px;gap:0;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;}';
		$css .= '.watch-filter::-webkit-scrollbar{display:none;}';
		$css .= '.watch-filter-opt{flex:0 0 auto!important;padding:0 5px;font-size:.58rem;}';
		$css .= '.watch-loved-chip{display:inline-flex;align-items:center;margin-left:0;padding:0 12px;height:32px;border-radius:999px;border:1px solid rgba(244,193,90,.35);color:#e8eff4;font-size:.72rem;font-weight:600;text-decoration:none;}';
		$css .= '.watch-loved-chip.is-current,.watch-loved-chip:hover{color:#182533;background:#F4C15A;border-color:#F4C15A;}';
		$css .= '}';
		$css .= '@media (max-width:700px){';
		$css .= '.abh-log-cal-days{border:0;border-radius:0;overflow:visible;gap:0;}';
		$css .= '.abh-log-cal-weekdays span{font-size:10px;font-weight:500;letter-spacing:.04em;color:#7a8f9e;padding:.35rem 0 .15rem;}';
		$css .= '.abh-log-cal-day{min-height:36px;padding:6px 2px;border:0;border-radius:6px;overflow:visible;display:flex;flex-direction:column;align-items:center;gap:3px;cursor:pointer;}';
		$css .= '.abh-log-cal-day.is-pad{min-height:0;padding:0;cursor:default;}';
		$css .= '.abh-log-cal-day:nth-child(7n){border-right:0;}';
		$css .= '.abh-log-cal-day .abh-log-cal-item,.abh-log-cal-day .abh-log-cal-more{display:none!important;}';
		$css .= '.abh-log-cal-num{font-size:12px;font-weight:500;color:#7a8f9e;margin:0;line-height:1;}';
		$css .= '.abh-log-cal-day.is-today .abh-log-cal-num{color:#F4C15A;}';
		$css .= '.abh-log-cal-day.is-today{box-shadow:inset 0 0 0 1px rgba(244,193,90,.45);}';
		$css .= '.abh-log-cal-day.is-picked{background:rgba(244,193,90,.1);}';
		$css .= '.abh-log-cal-day.is-picked .abh-log-cal-num{color:#F4C15A;font-weight:600;}';
		$css .= '.abh-log-cal-day:not(.is-pad):active{background:rgba(244,193,90,.06);}';
		$css .= '.abh-log-cal-dots{display:flex;gap:2px;justify-content:center;min-height:5px;}';
		$css .= '.abh-log-cal-dot{display:block;width:5px;height:5px;border-radius:50%;background:#F4C15A;flex:0 0 auto;}';
		$css .= '.abh-log-cal-dot-more{display:block;font-size:8px;line-height:1;color:#7a8f9e;font-weight:600;}';
		$css .= '.abh-log-cal-agenda[hidden],.abh-log-cal-assign[hidden]{display:none!important;}';
		$css .= '.abh-log-cal-agenda{display:block;margin:8px 0 0;padding:0 4px 4px;}';
		$css .= '.abh-log-cal-agenda-head{padding:10px 4px 6px;border-top:1px solid rgba(244,193,90,.16);font-size:10px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:#7a8f9e;}';
		$css .= '.abh-log-cal-agenda-empty{margin:0;padding:8px 4px 4px;font-size:12px;color:#7a8f9e;}';
		$css .= '.abh-log-cal-agenda-list{display:flex;flex-direction:column;gap:4px;}';
		$css .= '.abh-log-cal-agenda .abh-log-cal-item{display:flex;flex-wrap:nowrap;align-items:center;gap:8px;width:100%;max-width:none;margin:0;padding:7px 10px;border-radius:8px;font-size:12px;line-height:1.3;box-sizing:border-box;}';
		$css .= '.abh-log-cal-agenda .abh-log-cal-handle{display:inline-flex;width:22px;min-width:22px;min-height:22px;margin:0;}';
		$css .= '.abh-log-cal-agenda .abh-log-cal-name{flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;}';
		$css .= '.abh-log-cal-agenda .abh-log-cal-title{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}';
		$css .= '.abh-log-cal-agenda .abh-log-cal-item-year{display:inline;flex:0 0 auto;font-size:11px;font-weight:500;color:#7a8f9e;}';
		$css .= '.abh-log-cal-agenda .abh-log-cal-timer,.abh-log-cal-agenda .abh-log-cal-rating{display:inline-flex;}';
		$css .= '.abh-log-cal-move-here{display:none;align-items:center;gap:4px;font-size:10px;font-weight:600;letter-spacing:.02em;color:#182533;white-space:nowrap;}';
		$css .= '.abh-log-cal-bucket.is-cal-assign:not([data-kind="cal"]){transition:background .2s ease,box-shadow .2s ease;background:rgba(244,193,90,.14);box-shadow:inset 0 0 0 2px #F4C15A;}';
		$css .= '.abh-log-cal-bucket.is-cal-assign .abh-log-cal-move-here{display:flex;color:#F4C15A;}';
		$css .= '.abh-log-cal-bucket.is-cal-assign .abh-log-cal-undated-sort{display:none;}';
		$css .= '.abh-log-cal-bucket.is-cal-assign .abh-log-cal-bucket-head h3,.abh-log-cal-bucket.is-cal-assign .abh-log-cal-month-field,.abh-log-cal-bucket.is-cal-assign .abh-log-cal-year-field{color:#F4C15A;}';
		$css .= '.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad){background:rgba(244,193,90,.16);box-shadow:inset 0 0 0 2px #F4C15A;border-radius:6px;}';
		$css .= '.abh-log-cal-days.is-cal-assign .abh-log-cal-day:not(.is-pad) .abh-log-cal-num{color:#F4C15A;font-weight:600;}';
		$css .= '.abh-log-cal-item.is-cal-selected .abh-log-cal-handle{color:#F4C15A;}';
		$css .= '.abh-log-cal-assign{display:block;position:fixed;left:0;right:0;bottom:0;z-index:100;margin:0;padding:10px 12px calc(20px + env(safe-area-inset-bottom,0px));background:#0e1a28;border-top:1px solid rgba(42,58,74,.95);transform:translateY(0);transition:transform .2s ease-out;}';
		$css .= '.abh-log-cal-assign-label{display:flex;align-items:center;gap:6px;margin:0 0 6px;font-size:10px;font-weight:600;letter-spacing:.5px;text-transform:uppercase;color:#F4C15A;}';
		$css .= '.abh-log-cal-assign-count{display:inline-block;padding:1px 6px;border-radius:8px;background:rgba(244,193,90,.15);font-weight:500;}';
		$css .= '.abh-log-cal-assign-btns{display:flex;gap:6px;}';
		$css .= '.abh-log-cal-assign button{flex:1;padding:9px 0;border-radius:8px;border:.5px solid #2a3a4a;background:rgba(26,35,50,.5);color:#7a8f9e;font-size:11px;font-weight:600;line-height:1.2;text-align:center;cursor:pointer;}';
		$css .= '.abh-log-cal-assign button[hidden]{display:none!important;}';
		$css .= '.abh-log-cal-assign .abh-log-cal-assign-today,.abh-log-cal-assign button.is-gold{border-color:rgba(244,193,90,.3);color:#F4C15A;}';
		$css .= 'body.abh-cal-has-bar .abh-log-calendar{padding-bottom:88px;}';
		$css .= '.abh-log-cal-toast{position:fixed;left:50%;bottom:84px;z-index:101;transform:translateX(-50%);padding:8px 16px;border-radius:8px;border:.5px solid rgba(244,193,90,.3);background:rgba(244,193,90,.15);color:#F4C15A;font-size:12px;font-weight:600;white-space:nowrap;animation:abh-cal-toast 2s ease forwards;pointer-events:none;}';
		$css .= '@keyframes abh-cal-toast{0%,70%{opacity:1;}100%{opacity:0;}}';
		$css .= '.abh-log-cal-undate-from{display:none;}';
		$css .= '.abh-log-cal-open-month,.abh-log-cal-open-year{margin:.65rem 0 0;}';
		$css .= '.abh-log-cal-extras .abh-log-cal-bucket[data-kind="undated"]{margin:.65rem 0 0;}';
		$css .= '}';
		// Between 700px and the theme's 768px breakpoint only the theme's mobile
		// rules fire, so repeat the one-row override across that gap to stop the
		// calendar dropping below the view icons on small tablets and landscape
		// phones. The doubled class again carries the extra specificity it needs.
		$css .= '@media (min-width:701px) and (max-width:768px){.controls-bar.controls-bar-viewings{flex-wrap:nowrap;}.controls-bar.controls-bar-viewings .library-toolbar-modes{width:auto;flex:0 0 auto;}}';
		// Below the theme's 768px breakpoint the toolbar is mobile-stacked, so swap
		// the month to its abbreviation there to keep the row on a single line.
		$css .= '@media (max-width:768px){.abh-log-cal-month-full{display:none;}.abh-log-cal-month-short{display:inline;}}';

		if ( function_exists( 'abh_front_section_label_css' ) ) {
			$css .= abh_front_section_label_css();
		}
		$css .= '.controls-bar:not(.controls-bar-viewings){justify-content:space-between;flex-wrap:wrap;gap:10px 16px;}';
		$css .= '.controls-bar .watch-loved-chip,.controls-bar .library-journal-chip{display:inline-flex;align-items:center;justify-content:center;align-self:center;margin:0 0 0 8px;padding:0 12px;height:32px;border-radius:999px;border:1px solid rgba(244,193,90,.45);background:transparent;color:#9aafbb;font-size:.78rem;font-weight:700;line-height:1;text-decoration:none;white-space:nowrap;box-sizing:border-box;}';
		$css .= '.controls-bar .watch-loved-chip:hover,.controls-bar .watch-loved-chip:focus,.controls-bar .library-journal-chip:hover,.controls-bar .library-journal-chip:focus{color:#F4C15A;outline:none;}';
		$css .= '.controls-bar .watch-loved-chip.is-current,.controls-bar .watch-loved-chip[aria-pressed="true"],.controls-bar .library-journal-chip.is-current,.controls-bar .library-journal-chip[aria-current="page"]{color:#182533;background:#F4C15A;border-color:#F4C15A;}';
		$css .= '.library-sort{position:relative;display:inline-flex!important;flex:0 0 auto;flex-wrap:wrap;align-items:center;gap:2px;max-width:100%;margin-left:auto!important;padding:3px;border:1px solid #3d5563!important;border-radius:999px;background:#162129!important;box-sizing:border-box;}';
		$css .= '.library-sort::after{content:none!important;display:none!important;background:none!important;}';
		$css .= '.library-sort .library-sort-menu{display:flex;flex-wrap:wrap;align-items:center;gap:2px;margin:0;padding:0;border:0;background:transparent;}';
		$css .= '.library-sort .library-sort-menu>summary{display:none!important;}';
		$css .= '.library-sort .library-sort-menu ul{display:flex!important;flex-wrap:wrap;align-items:center;gap:2px;position:static!important;inset:auto!important;min-width:0!important;width:auto!important;margin:0!important;padding:0!important;list-style:none;border:0!important;background:transparent!important;box-shadow:none!important;border-radius:0!important;}';
		$css .= '.library-sort .library-sort-menu li{display:inline-flex;margin:0;padding:0;background:transparent!important;list-style:none;}';
		// Closed <details> hide their contents. On a wide screen the summary is
		// hidden and the sort pills stay in the row, so the closed menu stays painted.
		$css .= '@media (min-width:769px){.library-sort .library-sort-menu::details-content{content-visibility:visible;display:contents;}.library-sort .library-sort-menu:not([open]) ul{display:flex!important;}.library-sort .library-sort-menu ul{z-index:auto!important;}}';
		$css .= '.controls-bar .library-sort .library-sort-opt,.controls-bar .library-sort a.library-sort-opt:link,.controls-bar .library-sort a.library-sort-opt:visited{display:inline-flex!important;align-items:center;justify-content:center;height:32px;margin:0;padding:0 14px!important;border-radius:999px;background:transparent!important;color:#9aafbb!important;font-size:.78rem!important;font-weight:700!important;line-height:1;text-decoration:none!important;white-space:nowrap;}';
		$css .= '.controls-bar .library-sort .library-sort-opt:hover,.controls-bar .library-sort .library-sort-opt:focus{color:#F4C15A!important;outline:none;}';
		$css .= '.controls-bar .library-sort .library-sort-opt.is-current,.controls-bar .library-sort .library-sort-opt[aria-current="true"],.controls-bar .library-sort a.library-sort-opt.is-current:link,.controls-bar .library-sort a.library-sort-opt.is-current:visited,.controls-bar .library-sort a.library-sort-opt[aria-current="true"]:link,.controls-bar .library-sort a.library-sort-opt[aria-current="true"]:visited,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort a.library-sort-opt.is-current,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort a.library-sort-opt.is-current:link,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort a.library-sort-opt.is-current:visited,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort a.library-sort-opt[aria-current="true"]{color:#182533!important;background:#F4C15A!important;}';
		$css .= '.controls-bar .library-sort .library-sort-opt.is-current:hover,.controls-bar .library-sort .library-sort-opt.is-current:focus,.controls-bar .library-sort .library-sort-opt[aria-current="true"]:hover,.controls-bar .library-sort .library-sort-opt[aria-current="true"]:focus,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort a.library-sort-opt.is-current:hover,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort a.library-sort-opt.is-current:focus{color:#182533!important;background:#F4C15A!important;}';
		$css .= '.library-sort.is-sort-off{opacity:.45;pointer-events:none;}';
		$css .= '.controls-bar .library-sort.is-sort-off .library-sort-opt,.controls-bar .library-sort.is-sort-off .library-sort-opt:hover,.controls-bar .library-sort.is-sort-off .library-sort-opt:focus,.controls-bar .library-sort.is-sort-off .library-sort-opt.is-current,.controls-bar .library-sort.is-sort-off .library-sort-opt[aria-current="true"],.controls-bar .library-sort.is-sort-off a.library-sort-opt.is-current:link,.controls-bar .library-sort.is-sort-off a.library-sort-opt.is-current:visited,html[data-abh-theme="dark"] .entry-content .controls-bar .library-sort.is-sort-off a.library-sort-opt.is-current{color:#9aafbb!important;background:transparent!important;cursor:default;}';
		$css .= '.library-shelf-switch{position:relative;display:inline-flex!important;flex:0 1 auto;flex-wrap:nowrap;align-items:center;gap:2px;min-width:0;max-width:100%;padding:3px;border:1px solid #3d5563;border-radius:999px;background:#162129;box-sizing:border-box;overflow:visible;}';
		$css .= '.controls-bar .library-shelf-switch .library-shelf-opt{display:inline-flex!important;flex:0 0 auto;align-items:center;justify-content:center;height:32px;margin:0;padding:0 12px!important;border-radius:999px;background:transparent!important;color:#9aafbb!important;font-size:.78rem!important;font-weight:700!important;line-height:1;text-decoration:none!important;white-space:nowrap;overflow:visible;}';
		$css .= '.controls-bar .abh-mystuff-edit{margin-left:auto;align-self:center;padding:0 4px;white-space:nowrap;}';
		$css .= '.controls-bar .library-shelf-switch .library-shelf-opt:hover,.controls-bar .library-shelf-switch .library-shelf-opt:focus{color:#F4C15A!important;outline:none;}';
		$css .= '.controls-bar .library-shelf-switch .library-shelf-opt.is-current,.controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"],.controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]{color:#182533!important;background:#F4C15A!important;}';
		$css .= '.controls-bar .library-shelf-switch .library-shelf-opt.is-current:hover,.controls-bar .library-shelf-switch .library-shelf-opt.is-current:focus,.controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"]:hover,.controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"]:focus,.controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]:hover,.controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]:focus{color:#182533!important;background:#F4C15A!important;}';
		$css .= function_exists( 'abh_library_loop_head_css' ) ? abh_library_loop_head_css() : '';
		$css .= '.abh-someday-svc{display:flex;flex-wrap:wrap;align-items:baseline;gap:.45rem .7rem;width:100%;margin:.15rem 0 .55rem;color:#eef4f8;}';
		$css .= '.abh-someday-svc-label{font-size:.92rem;font-weight:700;line-height:1.3;}';
		$css .= '.abh-someday-svc-clear,html[data-abh-theme="dark"] .entry-content a.abh-someday-svc-clear{color:#F4C15A!important;font-size:.78rem;font-weight:700;text-decoration:none!important;}';
		$css .= '.abh-someday-svc-clear:hover,.abh-someday-svc-clear:focus{text-decoration:underline!important;}';
		$css .= '.library-avail-switch{position:relative;display:inline-flex!important;flex:1 1 auto;flex-wrap:wrap;align-items:center;gap:2px;min-width:0;max-width:100%;margin:0 8px 0 0;padding:3px;border:1px solid #3d5563;border-radius:999px;background:#162129;box-sizing:border-box;overflow:visible;}';
		$css .= '.library-avail-switch .library-avail-menu{display:flex;flex-wrap:wrap;align-items:center;gap:2px;min-width:0;max-width:100%;margin:0;padding:0;border:0;background:transparent;}';
		$css .= '.library-avail-switch .library-avail-menu>summary{display:none!important;}';
		$css .= '.library-avail-switch .library-avail-menu-list{display:flex!important;flex-wrap:wrap;align-items:center;gap:2px;}';
		$css .= '.library-avail-switch .library-avail-opt{display:inline-flex!important;flex:0 0 auto;align-items:center;justify-content:center;gap:6px;height:32px;margin:0;padding:0 10px!important;border-radius:999px;background:transparent!important;color:#9aafbb!important;font-size:.78rem!important;font-weight:700!important;line-height:1;text-decoration:none!important;white-space:nowrap;overflow:visible;}';
		$css .= '.library-avail-switch .library-avail-main,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main:focus{position:relative;display:inline-flex;flex:0 0 auto;align-items:center;gap:6px;height:32px;color:inherit!important;font:inherit;text-decoration:none!important;}';
		$css .= '.library-avail-switch .library-avail-main .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .abh-avail-icon svg{width:20px;height:20px;margin:0;color:currentColor!important;flex:0 0 20px;}';
		$css .= '.library-avail-switch .library-avail-main .abh-avail-icon svg{width:20px;height:20px;}';
		$css .= '.library-avail-switch .library-avail-main .abh-avail-icon--hunt::before{width:20px;height:20px;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current .abh-avail-icon svg{color:#182533!important;}';
		$css .= '.library-avail-switch .library-avail-main .abh-icon-tip{position:absolute;left:50%;top:auto;bottom:calc(100% + 8px);transform:translate(-50%,4px);text-transform:none;letter-spacing:0;font-weight:700;}';
		$css .= '.library-avail-switch .library-avail-main .abh-icon-tip::before{top:100%;bottom:auto;margin:-5px 0 0;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}';
		$css .= '.library-avail-switch .library-avail-main:hover .abh-icon-tip,.library-avail-switch .library-avail-main:focus .abh-icon-tip,.library-avail-switch .library-avail-main:focus-visible .abh-icon-tip{opacity:1;visibility:visible;transform:translate(-50%,0);}';
		$css .= '.library-avail-switch .library-avail-extras{display:inline-flex;flex:0 0 auto;align-items:center;gap:4px;}';
		$css .= '.library-avail-switch .library-avail-only,.library-avail-switch .library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-only,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-only:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-mine:visited{position:relative;display:inline-flex!important;flex:0 0 auto;align-items:center;justify-content:center;margin:0;padding:0 8px;min-width:max-content;height:26px;border-radius:999px;border:1.5px solid rgba(154,175,187,.1)!important;background:transparent!important;color:rgba(154,175,187,.22)!important;font-size:.7rem!important;font-weight:800!important;letter-spacing:.04em;text-transform:uppercase;text-decoration:none!important;line-height:1!important;}';
		$css .= '.library-avail-switch .library-avail-mine{letter-spacing:.02em;text-transform:none;font-weight:700!important;}';
		$css .= '.library-avail-switch .library-avail-only[hidden],.library-avail-switch .library-avail-mine[hidden]{display:inline-flex!important;}';
		$css .= '.library-avail-switch .library-avail-only .abh-icon-tip,.library-avail-switch .library-avail-mine .abh-icon-tip{top:auto;bottom:calc(100% + 8px);transform:translate(-50%,4px);text-transform:none;letter-spacing:0;font-weight:700;}';
		$css .= '.library-avail-switch .library-avail-only .abh-icon-tip::before,.library-avail-switch .library-avail-mine .abh-icon-tip::before{top:100%;bottom:auto;margin:-5px 0 0;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}';
		$css .= '.library-avail-switch .library-avail-only:hover .abh-icon-tip,.library-avail-switch .library-avail-only:focus .abh-icon-tip,.library-avail-switch .library-avail-only:focus-visible .abh-icon-tip,.library-avail-switch .library-avail-mine:hover .abh-icon-tip,.library-avail-switch .library-avail-mine:focus .abh-icon-tip,.library-avail-switch .library-avail-mine:focus-visible .abh-icon-tip{opacity:1;visibility:visible;transform:translate(-50%,0);}';
		$css .= '.library-avail-switch .library-avail-opt:hover,.library-avail-switch .library-avail-main:hover,.library-avail-switch .library-avail-main:focus-visible{color:#F4C15A!important;outline:none;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current{color:#182533!important;background:#F4C15A!important;padding:3px 3px 3px 12px!important;gap:6px;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current:not(:has(.library-avail-extras)){padding:3px 12px!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-main{color:#182533!important;background:transparent!important;border-radius:0;padding:0;height:auto;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current:hover,.library-avail-switch .library-avail-opt.is-current:focus-within,.library-avail-switch .library-avail-opt.is-current:hover .library-avail-main,.library-avail-switch .library-avail-opt.is-current:focus-within .library-avail-main,.library-avail-switch .library-avail-opt.is-current .library-avail-main:hover,.library-avail-switch .library-avail-opt.is-current .library-avail-main:focus{color:#182533!important;background:transparent!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current:hover{background:#F4C15A!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current:focus-within{background:#F4C15A!important;}';
		$css .= '.library-avail-switch .library-avail-only:hover,.library-avail-switch .library-avail-only:focus,.library-avail-switch .library-avail-mine:hover,.library-avail-switch .library-avail-mine:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-only:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-only:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-mine:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-mine:focus{color:rgba(154,175,187,.55)!important;border-color:rgba(154,175,187,.22)!important;background:transparent!important;outline:none;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-only,.library-avail-switch .library-avail-opt.is-current .library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine:visited{color:rgba(24,37,51,.5)!important;border-color:rgba(24,37,51,.28)!important;background:transparent!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-only:hover,.library-avail-switch .library-avail-opt.is-current .library-avail-only:focus,.library-avail-switch .library-avail-opt.is-current .library-avail-mine:hover,.library-avail-switch .library-avail-opt.is-current .library-avail-mine:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine:focus{color:rgba(24,37,51,.75)!important;border-color:rgba(24,37,51,.45)!important;background:transparent!important;outline:none;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-only[aria-checked="true"],.library-avail-switch .library-avail-opt.is-current .library-avail-only[aria-checked="true"]:hover,.library-avail-switch .library-avail-opt.is-current .library-avail-only[aria-checked="true"]:focus,.library-avail-switch .library-avail-opt.is-current .library-avail-mine[aria-checked="true"],.library-avail-switch .library-avail-opt.is-current .library-avail-mine[aria-checked="true"]:hover,.library-avail-switch .library-avail-opt.is-current .library-avail-mine[aria-checked="true"]:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only[aria-checked="true"],html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only[aria-checked="true"]:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only[aria-checked="true"]:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only[aria-checked="true"]:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine[aria-checked="true"],html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine[aria-checked="true"]:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine[aria-checked="true"]:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine[aria-checked="true"]:focus{color:#F4C15A!important;background:#182533!important;border-color:#182533!important;}';
		$css .= '.abh-library-grid .abh-shelf-mine{position:static;left:auto;right:auto;bottom:auto;z-index:1;display:flex;flex-wrap:wrap;justify-content:flex-start;align-items:center;gap:4px;width:auto;max-width:100%;margin:.35rem 0 0;padding:0;background:none;box-shadow:none;transform:none;pointer-events:auto;}';
		$css .= '.abh-library-grid .abh-shelf-mine-chip{display:inline-flex;align-items:center;gap:3px;height:16px;max-width:100%;padding:0 5px 0 3px;border-radius:4px;background:rgba(16,26,32,.92);box-shadow:0 1px 3px rgba(0,0,0,.4);color:#eef4f8;}';
		$css .= '.abh-library-grid .abh-shelf-mine-logo{display:block;width:12px!important;height:12px!important;max-width:12px!important;max-height:12px!important;border-radius:2px;object-fit:contain;flex:0 0 12px;}';
		$css .= '.abh-library-grid .abh-shelf-mine-name{display:inline;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#eef4f8;font-size:9px;font-weight:700;letter-spacing:.02em;line-height:1;text-transform:uppercase;}';
		$css .= '@media (max-width:1100px){.library-avail-switch{flex:1 1 100%;margin:0;}}';
		$css .= '@media (max-width:768px){';
		$css .= '.controls-bar:has(.library-avail-switch):has(.library-sort){position:relative;flex-wrap:nowrap!important;flex-direction:row!important;align-items:center!important;gap:8px!important;overflow:visible!important;}';
		$css .= '.library-avail-switch{position:static!important;display:block!important;flex:1 1 0!important;width:auto!important;min-width:0!important;max-width:none!important;height:40px;margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:#162129!important;overflow:visible!important;}';
		$css .= '.library-avail-switch .library-avail-menu{position:static!important;display:block!important;width:100%!important;height:40px;overflow:visible!important;}';
		$css .= '.library-avail-switch .library-avail-menu>summary{display:flex!important;align-items:center;justify-content:flex-start!important;position:relative;box-sizing:border-box;width:100%;height:40px;padding:0 2.6rem 0 14px!important;overflow:hidden;border:1px solid #3d5563!important;border-radius:999px!important;background:#162129!important;color:#e8eff4!important;font-size:.8rem;font-weight:700;line-height:1;white-space:nowrap;text-overflow:ellipsis;cursor:pointer;list-style:none;}';
		$css .= '.library-avail-switch .library-avail-menu>summary::-webkit-details-marker{display:none;}';
		$css .= '.library-avail-switch .library-avail-menu>summary::after{content:"";position:absolute;right:14px;top:50%;width:8px;height:8px;margin-top:-6px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);}';
		$css .= '.library-avail-switch .library-avail-menu[open]>summary,.library-avail-switch .library-avail-menu:has(.is-current)>summary{border-color:#F4C15A!important;color:#F4C15A!important;background:#162129!important;}';
		$css .= '.library-avail-switch .library-avail-menu-list{display:flex!important;flex-direction:column!important;align-items:stretch!important;gap:0!important;position:absolute!important;z-index:700!important;left:0!important;right:0!important;top:calc(100% + 8px)!important;width:auto!important;min-width:0!important;max-width:none!important;margin:0!important;padding:8px 0!important;background:#162129!important;border:1px solid #C98C28!important;border-radius:14px!important;box-shadow:0 12px 28px rgba(0,0,0,.35)!important;box-sizing:border-box;}';
		$css .= '.library-avail-switch .library-avail-opt,.library-avail-switch .library-avail-opt:hover,.library-avail-switch .library-avail-opt:focus,.library-avail-switch .library-avail-opt:focus-within{display:flex!important;flex:0 0 auto!important;align-items:center;align-self:stretch!important;width:100%!important;min-width:0!important;height:48px!important;padding:0 16px!important;justify-content:space-between;gap:8px;border-radius:0!important;background:transparent!important;color:#e8eff4!important;box-sizing:border-box!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current,.library-avail-switch .library-avail-opt.is-current:hover,.library-avail-switch .library-avail-opt.is-current:focus,.library-avail-switch .library-avail-opt.is-current:focus-within{padding:0 16px!important;border-radius:0!important;background:transparent!important;color:#F4C15A!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current:not(:has(.library-avail-extras)){padding:0 16px!important;}';
		$css .= '.library-avail-switch .library-avail-main,.library-avail-switch .library-avail-main:hover,.library-avail-switch .library-avail-main:focus,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main:focus{color:inherit!important;background:transparent!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-main,.library-avail-switch .library-avail-opt.is-current .library-avail-main:hover,.library-avail-switch .library-avail-opt.is-current .library-avail-main:focus,.library-avail-switch .library-avail-opt.is-current:hover .library-avail-main,.library-avail-switch .library-avail-opt.is-current:focus-within .library-avail-main,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-main,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-main:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-main:hover,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-main:focus{color:#F4C15A!important;background:transparent!important;}';
		$css .= '.library-avail-switch .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .abh-avail-icon svg{color:currentColor!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current .abh-avail-icon,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current .abh-avail-icon svg{color:#F4C15A!important;}';
		$css .= '.library-avail-switch .library-avail-main,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-main{flex:1 1 auto;min-width:0;height:auto;gap:8px;font-size:.9rem;}';
		$css .= '.library-avail-switch .library-avail-only,.library-avail-switch .library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-only,html[data-abh-theme="dark"] .entry-content .library-avail-switch a.library-avail-mine{flex:0 0 auto;padding:0 10px;height:26px;font-size:.68rem!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-only,.library-avail-switch .library-avail-opt.is-current .library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only:visited,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine,html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine:visited{color:rgba(154,175,187,.55)!important;border-color:rgba(154,175,187,.22)!important;background:transparent!important;}';
		$css .= '.library-avail-switch .library-avail-opt.is-current .library-avail-only[aria-checked="true"],.library-avail-switch .library-avail-opt.is-current .library-avail-mine[aria-checked="true"],html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-only[aria-checked="true"],html[data-abh-theme="dark"] .entry-content .library-avail-switch .is-current a.library-avail-mine[aria-checked="true"]{color:#F4C15A!important;background:#182533!important;border-color:#182533!important;}';
		$css .= '.controls-bar:has(.library-shelf-switch):has(.library-sort){flex-wrap:nowrap!important;flex-direction:row!important;align-items:center!important;gap:8px!important;}';
		$css .= '.controls-bar .library-shelf-switch{flex:0 0 auto!important;width:auto!important;max-width:none!important;margin:0!important;padding:0;border:0;background:transparent;}';
		$css .= '.controls-bar .library-shelf-switch .library-shelf-opt,.controls-bar .library-shelf-switch .library-shelf-opt:hover,.controls-bar .library-shelf-switch .library-shelf-opt:focus,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt:hover,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt:focus{height:40px;padding:0 16px!important;border:1px solid #3d5563!important;border-radius:999px;background:#162129!important;color:#e8eff4!important;font-size:.8rem!important;box-sizing:border-box;outline:none;}';
		$css .= '.controls-bar .library-shelf-switch .library-shelf-opt.is-current,.controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"],.controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"],.controls-bar .library-shelf-switch .library-shelf-opt.is-current:hover,.controls-bar .library-shelf-switch .library-shelf-opt.is-current:focus,.controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"]:hover,.controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"]:focus,.controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]:hover,.controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]:focus,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt.is-current,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt[aria-current="true"],html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"],html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt.is-current:hover,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-opt.is-current:focus,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]:hover,html[data-abh-theme="dark"] .controls-bar .library-shelf-switch .library-shelf-loved[aria-checked="true"]:focus{color:#F4C15A!important;background:#162129!important;border-color:#F4C15A!important;}';
		$css .= '.controls-bar .library-sort{display:flex!important;flex:1 1 0!important;flex-wrap:nowrap;align-items:stretch;min-width:0!important;width:auto!important;max-width:none!important;margin-left:0!important;padding:0;border:0!important;background:transparent!important;border-radius:0;}';
		$css .= '.library-sort .library-sort-menu{position:relative;display:block;width:100%;}';
		$css .= '.library-sort .library-sort-menu>summary{display:flex!important;align-items:center;justify-content:center;position:relative;box-sizing:border-box;width:100%;height:40px;padding:0 2.4rem 0 1rem;border:1px solid #3d5563!important;border-radius:999px;background:#162129!important;color:#e8eff4!important;font-size:.8rem;font-weight:700;line-height:1;white-space:nowrap;cursor:pointer;list-style:none;}';
		$css .= '.library-sort .library-sort-menu>summary::-webkit-details-marker{display:none;}';
		$css .= '.library-sort .library-sort-menu>summary::after{content:"";position:absolute;right:14px;top:50%;width:8px;height:8px;margin-top:-6px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;transform:rotate(45deg);}';
		$css .= '.library-sort .library-sort-menu[open]>summary{border-color:#F4C15A!important;color:#F4C15A!important;}';
		$css .= '.library-sort .library-sort-menu ul{display:block!important;position:absolute!important;z-index:600;left:0;right:0;top:calc(100% + 6px);min-width:0!important;width:auto!important;margin:0!important;padding:6px 0!important;list-style:none;background:#162129!important;border:1px solid #C98C28!important;border-radius:12px!important;box-shadow:0 12px 28px rgba(0,0,0,.35)!important;}';
		$css .= '.library-sort .library-sort-menu li{display:block;}';
		$css .= '.controls-bar .library-sort .library-sort-opt,.controls-bar .library-sort .library-sort-menu a{display:flex!important;width:100%;min-width:0;height:auto;justify-content:flex-start;padding:10px 14px!important;border:0;border-radius:0;background:transparent!important;color:#e8eff4!important;font-size:.85rem!important;}';
		$css .= '.controls-bar .library-sort .library-sort-opt.is-current,.controls-bar .library-sort .library-sort-opt[aria-current="true"],.controls-bar .library-sort .library-sort-menu li.is-current a{color:#182533!important;background:#F4C15A!important;}';
		$css .= '}';
		$css .= '.abh-offer-filters{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem 1.1rem;margin:0 0 16px;}';
		$css .= '.abh-offer-filters-label{margin:0;font-size:.68rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6b7c86;}';
		$css .= '.abh-offer-filter-opt{display:inline-flex;align-items:center;gap:.4rem;margin:0;font-size:.78rem;font-weight:600;color:#8aa0ae;cursor:pointer;}';
		$css .= '.abh-offer-filter-opt:hover,.abh-offer-filter-opt:focus-within{color:#C98C28;}';
		$css .= '.abh-offer-filter-opt input{width:1rem;height:1rem;margin:0;accent-color:#C98C28;cursor:pointer;}';
		$css .= 'html[data-abh-theme="dark"] .abh-offer-filters-label{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-offer-filter-opt{color:#9aa8b3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-offer-filter-opt:hover,html[data-abh-theme="dark"] .abh-offer-filter-opt:focus-within{color:var(--abh-gold,#C98C28);}';
		$css .= '.movie-notes-text a,.journal-viewing-note a,.abh-note-link{color:#C98C28;text-decoration:underline;text-underline-offset:2px;word-break:break-word;}';
		$css .= '.movie-notes-text a:hover,.movie-notes-text a:focus,.journal-viewing-note a:hover,.journal-viewing-note a:focus,.abh-note-link:hover,.abh-note-link:focus{color:#a5874c;}';
		$css .= '.movie-notes-text{display:flex;flex-direction:column;gap:8px;margin-top:6px;}';
		$css .= '.movie-notes-text p{margin:0;padding:.8rem 1rem;border:1px solid #e2e8ec;border-radius:12px;background:#f7fafb;color:#2A4657;font-size:.95rem;line-height:1.5;overflow-wrap:anywhere;}';
		$css .= '.movie-notes-text p:has(> .abh-note-embed:only-child){padding:0;border:0;background:transparent;}';
		$css .= '.abh-note-embed{display:block;margin:0;}';
		$css .= '.abh-note-embed.is-loaded{display:flex;flex-direction:column;gap:8px;}';
		$css .= '.abh-note-embed-play{display:flex;align-items:center;gap:.6rem;width:100%;box-sizing:border-box;padding:.8rem 1rem;border:1px solid #c5d0d6;border-radius:12px;background:#f4f7f9;color:#2A4657;font:inherit;font-weight:700;text-align:left;cursor:pointer;appearance:none;-webkit-appearance:none;transition:border-color .2s ease,color .2s ease,background .2s ease;}';
		$css .= '.abh-note-embed-play:hover,.abh-note-embed-play:focus{border-color:#C98C28;background:#fdf6e9;color:#a5874c;outline:none;}';
		$css .= '.abh-note-embed-text{display:flex;flex-direction:column;gap:2px;min-width:0;}';
		$css .= '.abh-note-embed-name{font-size:.95rem;font-weight:700;color:#2A4657;overflow-wrap:anywhere;}';
		$css .= '.abh-note-embed-play:hover .abh-note-embed-name,.abh-note-embed-play:focus .abh-note-embed-name{color:#a5874c;}';
		$css .= '.abh-note-embed-hint{font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#7a8b95;}';
		$css .= '.abh-note-embed-icon{position:relative;flex:0 0 auto;width:26px;height:26px;border-radius:999px;background:#C98C28;}';
		$css .= '.abh-note-embed-icon::after{content:"";position:absolute;left:50%;top:50%;transform:translate(-40%,-50%);border-style:solid;border-width:6px 0 6px 10px;border-color:transparent transparent transparent #fff;}';
		$css .= '.abh-note-embed.is-loaded .abh-note-embed-play{display:none;}';
		$css .= '.abh-note-embed-stage{display:block;position:relative;padding-top:56.25%;background:#0b1c26;border-radius:12px;overflow:hidden;}';
		$css .= '.abh-note-embed-frame{position:absolute;inset:0;width:100%;height:100%;border:0;display:block;}';
		$css .= '.abh-note-embed-close{align-self:flex-start;width:auto;height:auto;margin:0;padding:0;border:0;border-radius:0;background:transparent;color:#7a8b95;font:inherit;font-size:.82rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;appearance:none;-webkit-appearance:none;}';
		$css .= '.abh-note-embed-close:hover,.abh-note-embed-close:focus{color:#a5874c;background:transparent;outline:none;}';
		// A playing note can ride in a floating window of its own, the way a
		// writeup's trailer does: the toggle sits in the player's top corner and
		// carries its own name for screen readers, and the window keeps the
		// notebook's column so it never hangs over the page's gutter.
		$css .= '.abh-note-embed.is-loaded{position:relative;}';
		$css .= '.abh-note-embed-toggle{position:absolute;right:8px;top:8px;z-index:3;display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(11,22,32,.82);color:#fff;cursor:pointer;appearance:none;-webkit-appearance:none;}';
		$css .= '.abh-note-embed-toggle svg{display:block;width:19px;height:19px;}';
		$css .= '.abh-note-embed-toggle:hover,.abh-note-embed-toggle:focus-visible{background:rgba(11,22,32,.95);}';
		$css .= '.abh-note-embed-toggle:focus{outline:2px solid #F4C15A!important;outline-offset:2px;}';
		$css .= '.abh-note-embed.is-floating{position:fixed!important;top:var(--abh-note-float-top,76px);left:var(--abh-note-float-left,16px);right:auto!important;bottom:auto;z-index:480;display:block;width:min(var(--abh-note-float-w,340px),calc(100vw - 32px))!important;height:auto!important;max-width:calc(100vw - 32px)!important;margin:0!important;padding:0;overflow:hidden;background:#0b1620;border:1px solid rgba(244,193,90,.45);border-radius:12px;box-shadow:0 18px 44px rgba(0,0,0,.55);}';
		$css .= '.abh-note-embed.is-floating .abh-note-embed-close{display:none;}';
		$css .= '.abh-note-embed.is-floating .abh-note-embed-toggle{right:6px;top:6px;width:26px;height:26px;opacity:.88;}';
		$css .= '.abh-note-embed.is-floating .abh-note-embed-toggle svg{width:16px;height:16px;}';
		$css .= '.abh-note-embed.is-floating .abh-note-embed-toggle:hover,.abh-note-embed.is-floating .abh-note-embed-toggle:focus-visible{opacity:1;}';
		// While the player is out of the flow its note row holds the height it
		// had, so the notebook does not jump up under a reader and the window
		// still knows which column to line up with. The label is drawn as
		// generated content on the row itself, which keeps the row's only child
		// the player and leaves the note card's own rules untouched. A note that
		// carries words keeps them showing and only holds the empty space.
		$css .= '.movie-notes-text p.is-float-slot{position:relative;box-sizing:border-box;}';
		$css .= '.movie-notes-text p.is-float-slot::before{content:"";position:absolute;inset:0;display:flex;align-items:center;justify-content:center;box-sizing:border-box;padding:.5rem;border:1px dashed rgba(201,140,40,.45);border-radius:8px;color:inherit;font-size:.85rem;font-weight:600;line-height:1.4;text-align:center;opacity:.65;pointer-events:none;}';
		$css .= '.movie-notes-text p.is-float-slot-bare::before{content:"Video playing in the floating window";}';
		$css .= '.abh-stack-streams{margin:0 0 1.1rem;padding:.85rem 1rem .95rem;border:1px solid rgba(244,193,90,.28);border-radius:14px;background:rgba(15,23,30,.45);}';
		$css .= '.abh-stack-streams-top{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.45rem 1rem;margin:0 0 .55rem;}';
		$css .= '.abh-stack-streams-intro{min-width:0;flex:1 1 12rem;}';
		$css .= '.abh-stack-streams-title{margin:0 0 .25rem;font-size:.92rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#F4C15A;}';
		$css .= '.abh-stack-streams-lede{margin:0;font-size:.78rem;line-height:1.4;color:#9fb2bd;}';
		$css .= '.abh-stack-streams-top .abh-stack-streams-tools{display:flex;align-items:center;gap:.7rem;margin:.1rem 0 0;flex:0 0 auto;}';
		$css .= '.abh-stack-streams-conjure{appearance:none;display:inline-flex;align-items:center;gap:.35rem;margin:0;padding:.22rem .7rem .22rem .5rem;border:1px solid rgba(244,193,90,.55);border-radius:999px;background:rgba(244,193,90,.12);color:#F4C15A;font:inherit;font-size:.75rem;font-weight:700;line-height:1;cursor:pointer;}';
		$css .= '.abh-stack-streams-conjure:hover,.abh-stack-streams-conjure:focus{background:#F4C15A;color:#141c22;outline:none;}';
		$css .= '.abh-stack-streams-conjure .abh-conjure-wand{display:block;width:14px;height:14px;flex:0 0 14px;}';
		$css .= '.abh-stack-streams-films-toolbar .abh-stack-streams-conjure{flex:0 0 auto;}';
		$css .= '.abh-stack-streams:has(.abh-stack-streams-films) .abh-stack-streams-top .abh-stack-streams-conjure{display:none;}';
		$css .= '.abh-stack-streams-top .abh-stack-streams-exclusive,.abh-stack-streams-top .abh-stack-streams-mine{margin:0;flex:0 0 auto;}';
		$css .= '.abh-stack-streams-kicker{display:block!important;float:none!important;clear:both;width:auto!important;margin:.55rem 0 .35rem;font-size:.72rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#F4C15A;}';
		$css .= '.abh-stack-streams-body > .abh-stack-streams-kicker:first-child{margin-top:0;}';
		$css .= '.abh-stack-streams-mine{display:inline-flex;align-items:center;gap:.4rem;margin:0;color:#9fb2bd;font-size:.75rem;font-weight:600;cursor:pointer;user-select:none;text-decoration:none;}';
		$css .= '.abh-stack-streams-mine input{margin:0;accent-color:#F4C15A;pointer-events:none;}';
		$css .= '.abh-stack-streams-data{display:none;}';
		$css .= '.abh-stack-streams-filters{display:flex;flex-wrap:wrap;gap:.35rem .4rem;margin:0 0 .75rem;}';
		$css .= '.abh-stack-streams-filter{display:inline-flex;align-items:center;height:28px;padding:0 .75rem;border-radius:999px;background:transparent;color:#9aafbb;font-size:.75rem;font-weight:700;line-height:1;text-decoration:none;white-space:nowrap;}';
		$css .= '.abh-stack-streams-filter:hover,.abh-stack-streams-filter:focus{color:#F4C15A;outline:none;}';
		$css .= '.abh-stack-streams-filter.is-current,.abh-stack-streams-filter.is-current:hover,.abh-stack-streams-filter.is-current:focus{color:#182533;background:#F4C15A;outline:none;}';
		$css .= '.abh-stack-streams-empty{margin:0;font-size:.82rem;color:#9fb2bd;}';
		$css .= '.abh-stack-streams-list{display:flex;flex-wrap:wrap;gap:.45rem .55rem;margin:0;padding:0;list-style:none;}';
		$css .= '.abh-stack-streams-item{display:inline-flex;align-items:center;gap:.38rem;padding:.28rem .55rem .28rem .45rem;border-radius:999px;background:rgba(30,48,60,.88);border:1px solid rgba(238,244,248,.12);color:#eef4f8;font:inherit;font-size:.78rem;font-weight:600;line-height:1.2;cursor:pointer;}';
		$css .= 'a.abh-stack-streams-item,button.abh-stack-streams-item{text-decoration:none;color:#eef4f8;}';
		$css .= 'a.abh-stack-streams-item:hover,a.abh-stack-streams-item:focus,button.abh-stack-streams-item:hover,button.abh-stack-streams-item:focus{border-color:rgba(244,193,90,.55);outline:none;color:#eef4f8;}';
		$css .= 'a.abh-stack-streams-item.is-open,button.abh-stack-streams-item.is-open{border-color:#F4C15A;background:#2A4657;}';
		$css .= '.abh-stack-streams-films{margin:.7rem 0 0;padding:.55rem 0 0;border-top:1px solid rgba(238,244,248,.1);}';
		$css .= '.abh-stack-streams-films-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.45rem .8rem;margin:0 0 .5rem;}';
		$css .= '.abh-stack-streams-films-head{margin:0;font-size:.78rem;font-weight:700;color:#F4C15A;}';
		$css .= '.abh-stack-streams-films-head a{color:#F4C15A;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-stack-streams-films-head a:hover,.abh-stack-streams-films-head a:focus{color:#fff;}';
		$css .= '.abh-stack-streams-exclusive{display:inline-flex;align-items:center;gap:.4rem;margin:0;color:#9fb2bd;font-size:.75rem;font-weight:600;cursor:pointer;user-select:none;text-decoration:none;}';
		$css .= '.abh-stack-streams-exclusive input{margin:0;accent-color:#F4C15A;pointer-events:none;}';
		$css .= '.abh-stack-streams-films-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(92px,1fr));gap:.55rem .45rem;margin:0;padding:0;list-style:none;}';
		$css .= '.abh-stack-streams-films-list a,.abh-stack-streams-films-list span.abh-stack-streams-film{display:flex;flex-direction:column;gap:.28rem;color:#eef4f8;text-decoration:none;}';
		$css .= '.abh-stack-streams-films-list img{display:block;width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:6px;background:#0c151c;}';
		$css .= '.abh-stack-streams-film-title{font-size:.7rem;line-height:1.25;font-weight:600;}';
		$css .= '.abh-stack-streams-logo{display:block;width:22px;height:22px;border-radius:5px;object-fit:cover;background:#0c151c;}';
		$css .= '.abh-stack-streams-count{color:#F4C15A;font-variant-numeric:tabular-nums;min-width:1.15rem;}';
		$css .= '.abh-stack-streams.is-compact{margin:.35rem 0 0;padding:.45rem .2rem 0;border:0;background:transparent;border-radius:0;}';
		$css .= '.abh-stack-streams.is-compact .abh-stack-streams-list{justify-content:center;}';
		$css .= '.abh-stack-streams.is-compact .abh-stack-streams-item{padding:.2rem .45rem .2rem .3rem;font-size:.72rem;}';
		$css .= '.abh-stack-streams.is-compact .abh-stack-streams-logo{width:18px;height:18px;}';
		$css .= '.abh-log-cal-item.is-cal-selected{color:#F4C15A!important;box-shadow:inset 0 0 0 2px #F4C15A;}';
		$css .= '.abh-log-cal-item.is-cal-selected .abh-log-cal-name,.abh-log-cal-item.is-cal-selected a.abh-log-cal-name,.abh-log-cal-item.is-cal-selected .abh-log-cal-title{color:#F4C15A!important;}';
		$css .= '@media (hover:hover) and (pointer:fine){.abh-log-cal-item:hover{color:#F4C15A!important;box-shadow:inset 0 0 0 2px #F4C15A;}.abh-log-cal-item:hover .abh-log-cal-name,.abh-log-cal-item:hover a.abh-log-cal-name,.abh-log-cal-item:hover .abh-log-cal-title,.abh-log-cal-item:hover .abh-log-cal-item-year{color:#F4C15A!important;}}';
		wp_register_style( 'abh-library', false, array(), '7.53' );
		wp_enqueue_style( 'abh-library' );
		wp_add_inline_style( 'abh-library', $css );
	}
);

add_action(
	'wp_footer',
	function () {
		$on_entry   = function_exists( 'abh_library_is_entry' ) && abh_library_is_entry();
		$on_movie   = is_singular( 'movie' );
		$on_front   = function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing();
		$on_picks   = function_exists( 'abh_taste_is_page' ) && abh_taste_is_page();
		$on_library = function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() );
		if ( ! $on_entry && ! $on_movie && ! $on_front && ! $on_picks && ! $on_library && ! is_user_logged_in() ) {
			return;
		}
		?>
<style id="abh-video-lightbox-css">
.abh-trailer-lightbox{position:fixed;inset:0;z-index:100110;display:flex;align-items:center;justify-content:center;padding:max(56px,calc(env(safe-area-inset-top,0px) + 44px)) 16px max(24px,env(safe-area-inset-bottom,0px));background:rgba(6,12,16,.84)}
.abh-trailer-lightbox[hidden]{display:none!important}
.abh-trailer-lightbox-card{position:relative;width:min(960px,calc(100vw - 32px));aspect-ratio:16/9;background:#000;border-radius:12px;overflow:visible;box-shadow:0 24px 64px rgba(0,0,0,.55)}
.abh-trailer-lightbox-stage{position:absolute;inset:0;overflow:hidden;border-radius:12px}
.abh-trailer-lightbox-stage iframe,.abh-trailer-lightbox-card iframe{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
.abh-trailer-lightbox-close{position:absolute;top:auto;right:0;bottom:calc(100% + 10px);z-index:2;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:1.4rem;line-height:1;cursor:pointer;transition:background .2s,color .2s,transform .15s}
.abh-trailer-lightbox-close:hover,.abh-trailer-lightbox-close:focus-visible{background:#F4C15A;color:#1a2a35;transform:scale(1.08);outline:none}
.abh-trailer-lightbox-close:focus-visible{outline:2px solid #F4C15A;outline-offset:2px}
</style>
<script id="abh-note-embeds">
(function(){
  var box=null;
  var prevOverflow='';
  var watch=null;
  var ytWait=[];
  var ytLoading=false;
  function withAutoplay(src){
    if(!src){return src;}
    if(/[?&]autoplay=/.test(src)){return src;}
    return src+(src.indexOf('?')>=0?'&':'?')+'autoplay=1';
  }
  function withJsapi(src){
    src=withAutoplay(src);
    if(/[?&]enablejsapi=/.test(src)){return src;}
    return src+'&enablejsapi=1&origin='+encodeURIComponent(location.origin);
  }
  function whenYt(cb){
    if(window.YT&&window.YT.Player){cb();return;}
    ytWait.push(cb);
    if(ytLoading){return;}
    ytLoading=true;
    var prev=window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady=function(){
      if(typeof prev==='function'){prev();}
      var q=ytWait.slice();
      ytWait=[];
      q.forEach(function(fn){try{fn();}catch(err){}});
    };
    var s=document.createElement('script');
    s.src='https://www.youtube.com/iframe_api';
    s.async=true;
    document.head.appendChild(s);
  }
  function logTrailer(opts,seconds){
    if(!opts||!opts.ajax||!opts.nonce){return;}
    var id=parseInt(opts.movieId||'0',10);
    if(id<1){return;}
    var body=new URLSearchParams();
    body.set('action','abh_taste_log');
    body.set('nonce',opts.nonce);
    body.set('kind','trailer');
    body.set('movie_id',String(id));
    body.set('tmdb',opts.tmdb||'');
    body.set('seconds',String(Math.max(0,Math.round(seconds||0))));
    if(navigator.sendBeacon){
      try{if(navigator.sendBeacon(opts.ajax,body)){return;}}catch(err){}
    }
    fetch(opts.ajax,{method:'POST',credentials:'same-origin',keepalive:true,headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()}).catch(function(){});
  }
  function watchTrailer(iframe,opts){
    var acc=0,last=0,playing=false,sawPlay=false,opened=Date.now(),timer=0,flushed=false;
    function pulse(){
      if(!playing){return;}
      var now=Date.now();
      if(last){acc+=(now-last)/1000;}
      last=now;
    }
    function setPlaying(on){
      if(flushed){return;}
      pulse();
      playing=!!on;
      last=playing?Date.now():0;
      if(playing){sawPlay=true;}
    }
    function checkpoint(){
      if(flushed){return;}
      pulse();
      var sec=sawPlay?acc:0;
      if(sec>0){logTrailer(opts,sec);}
    }
    function onHide(){
      if(document.hidden){setPlaying(false);checkpoint();}
    }
    function flush(){
      if(flushed){return;}
      flushed=true;
      pulse();
      setPlaying(false);
      if(timer){clearInterval(timer);timer=0;}
      document.removeEventListener('visibilitychange',onHide);
      window.removeEventListener('pagehide',flush);
      var sec=sawPlay?acc:((Date.now()-opened)/1000);
      logTrailer(opts,sec);
    }
    logTrailer(opts,0);
    timer=setInterval(pulse,1000);
    iframe.id=iframe.id||('abh-yt-'+Date.now());
    whenYt(function(){
      try{
        new window.YT.Player(iframe.id,{events:{onStateChange:function(e){
          if(!window.YT||!window.YT.PlayerState){return;}
          if(e.data===window.YT.PlayerState.PLAYING){setPlaying(true);}
          else{setPlaying(false);checkpoint();}
        }}});
      }catch(err){}
    });
    document.addEventListener('visibilitychange',onHide);
    window.addEventListener('pagehide',flush);
    return {flush:flush};
  }
  window.abhTasteWatchTrailer=watchTrailer;
  function lightbox(){
    if(box){return box;}
    box=document.createElement('div');
    box.id='abh-trailer-lightbox';
    box.className='abh-trailer-lightbox';
    box.hidden=true;
    box.innerHTML='<div class="abh-trailer-lightbox-card" role="dialog" aria-modal="true" aria-label="Video"><button type="button" class="abh-trailer-lightbox-close" aria-label="Close video">&times;</button><div class="abh-trailer-lightbox-stage"></div></div>';
    document.body.appendChild(box);
    box.addEventListener('click',function(e){
      if(e.target===box||e.target.closest('.abh-trailer-lightbox-close')){
        e.preventDefault();
        closeLightbox();
      }
    });
    return box;
  }
  function closeLightbox(){
    if(watch&&watch.flush){try{watch.flush();}catch(err){}watch=null;}
    if(!box||box.hidden){return;}
    var stage=box.querySelector('.abh-trailer-lightbox-stage');
    if(stage){stage.innerHTML='';}
    box.hidden=true;
    document.body.style.overflow=prevOverflow;
  }
  function openLightbox(src,title,taste){
    if(!src){return;}
    if(watch&&watch.flush){try{watch.flush();}catch(err){}watch=null;}
    var root=lightbox();
    var stage=root.querySelector('.abh-trailer-lightbox-stage');
    var card=root.querySelector('.abh-trailer-lightbox-card');
    if(card){card.setAttribute('aria-label',title||'Video');}
    var close=root.querySelector('.abh-trailer-lightbox-close');
    if(close){close.setAttribute('aria-label',title==='Trailer'?'Close trailer':'Close video');}
    stage.innerHTML='';
    var frame=document.createElement('iframe');
    frame.className='movie-trailer-frame';
    frame.src=taste?withJsapi(src):withAutoplay(src);
    frame.title=title||'Video';
    frame.setAttribute('allow','accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share');
    frame.setAttribute('allowfullscreen','');
    stage.appendChild(frame);
    prevOverflow=document.body.style.overflow;
    document.body.style.overflow='hidden';
    root.hidden=false;
    if(close){close.focus();}
    if(taste&&taste.movieId&&window.abhTasteWatchTrailer){
      watch=window.abhTasteWatchTrailer(frame,taste);
    }
  }
  window.abhOpenVideoLightbox=openLightbox;
  window.abhCloseVideoLightbox=closeLightbox;
  document.addEventListener('keydown',function(e){
    if(e.key!=='Escape'||!box||box.hidden){return;}
    e.stopPropagation();
    closeLightbox();
  });
  document.addEventListener('mouseover',function(e){
    var tile=e.target.closest('.abh-taste-tile');
    if(!tile){return;}
    var from=e.relatedTarget&&e.relatedTarget.closest?e.relatedTarget.closest('.abh-taste-tile'):null;
    if(from===tile){return;}
    var scope=tile.closest('.abh-mystuff-desk, .abh-taste, #abh-picks-modal')||tile.parentNode;
    Array.prototype.forEach.call(scope.querySelectorAll('.is-picks-current'),function(el){
      if(el!==tile){el.classList.remove('is-picks-current');}
    });
    var active=document.activeElement;
    if(active&&active.blur&&!tile.contains(active)&&active.closest&&active.closest('.abh-taste-tile')){
      active.blur();
    }
  });
  document.addEventListener('click',function(e){
    var play=e.target.closest('.abh-taste-trailer');
    if(play){
      if(play.closest('#abh-conjure-modal, #abh-picks-modal')){return;}
      var key=String(play.getAttribute('data-trailer')||'').replace(/[^A-Za-z0-9_-]/g,'');
      if(!key){return;}
      e.preventDefault();
      e.stopPropagation();
      var tile=play.closest('.abh-taste-tile, .movie-tile, .abh-home-recent-cell, .abh-front-writeup-media-wrap');
      if(tile && tile.classList.contains('abh-taste-tile')){
        var scope=tile.closest('.abh-mystuff-desk, .abh-taste, #abh-picks-modal')||tile.parentNode;
        Array.prototype.forEach.call(scope.querySelectorAll('.is-picks-current'),function(el){
          el.classList.remove('is-picks-current');
        });
        tile.classList.add('is-picks-current');
      }
      var name=tile?((tile.querySelector('.abh-taste-name, .abh-library-tile-title')||{}).textContent||tile.getAttribute('aria-label')||tile.getAttribute('title')||''):'';
      var pick=play.closest('.abh-shelf-pick, .abh-taste-tile, .movie-tile, .abh-home-recent-cell, .abh-front-writeup-media-wrap');
      var host=play.closest('[data-ajax]')||play.closest('.abh-shelf, .abh-mystuff-desk, .abh-taste');
      openLightbox('https://www.youtube-nocookie.com/embed/'+encodeURIComponent(key)+'?rel=0&autoplay=1',name||'Trailer',{
        movieId:pick?pick.getAttribute('data-movie-id')||'':'',
        tmdb:pick?pick.getAttribute('data-tmdb')||'':'',
        ajax:host?host.getAttribute('data-ajax')||'':'',
        nonce:host?host.getAttribute('data-nonce')||'':''
      });
      return;
    }
    var btn=e.target.closest('.abh-note-embed-play');
    if(!btn){return;}
    var note=btn.closest('.abh-note-embed');
    if(!note){return;}
    var src=note.getAttribute('data-embed-src');
    if(!src){return;}
    e.preventDefault();
    openLightbox(src,note.getAttribute('data-embed-title')||'Video');
  },true);
})();
</script>
		<?php
	},
	22
);

add_action(
	'wp_footer',
	function () {
		$on_picks = function_exists( 'abh_taste_is_page' ) && abh_taste_is_page();
		$on_front = function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing();
		if ( ! $on_picks && ! $on_front && ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) ) {
			return;
		}
		if ( ! $on_picks && function_exists( 'abh_library_is_entry' ) && abh_library_is_entry() ) {
			return;
		}
		?>
<script>
(function () {
  if (!window.abhConfirmShelfMove) {
    window.abhReadTileState = function (el) {
      var tile = el && el.closest ? el.closest(".movie-tile, .abh-taste-tile, .abh-shelf-box, .abh-home-recent-cell.has-hover-actions, .abh-front-writeup-media-wrap.has-hover-actions") : null;
      var inLibrary = !!(tile && (tile.hasAttribute("data-watched") || tile.hasAttribute("data-queued")));
      return {
        inLibrary: inLibrary,
        queued: !!(tile && tile.getAttribute("data-queued") === "1"),
        watched: !!(tile && tile.getAttribute("data-watched") === "1"),
        loved: !!(tile && tile.getAttribute("data-loved") === "1")
      };
    };
    if (!window.abhConfirmWatchedToSomeday) {
      window.abhConfirmWatchedToSomeday = function () {
        return window.confirm("Move this movie to Someday Stack? This will delete all past watch dates.");
      };
    }
    if (!window.abhLeaveNextUpMessage) {
      window.abhLeaveNextUpMessage = function (from, el) {
        var put = "";
        var node = el && el.closest ? (el.closest("[data-put-back]") || el) : el;
        if (node && node.getAttribute) put = node.getAttribute("data-put-back") || "";
        var sawOn = !!(from && from.watched);
        if (!sawOn && el && el.closest) {
          var place = el.closest(".movie-page-hero-journal-place");
          if (place && place.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active, .abh-heart-watched.abh-icon-btn-active, .abh-mystuff-saw-it.abh-icon-btn-active")) {
            sawOn = true;
          }
        }
        if (sawOn || put === "watched") return "Remove from Next Up? This movie will stay on Saw it.";
        if (put === "picks") return "Remove from Next Up? This movie will return to Picks.";
        if (put === "featured") return "Remove from Next Up? This movie will leave your library.";
        if (put === "catalog") return "Remove from Next Up? This movie will go to Someday Stack.";
        return "Remove from Next Up? This movie will return to Someday Stack.";
      };
      window.abhConfirmLeaveNextUp = function (from, el) {
        return window.confirm(window.abhLeaveNextUpMessage(from, el));
      };
    }
    window.abhWatchButtonTarget = function (from, btn) {
      var to = { inLibrary: true, queued: !!(from && from.queued), watched: !!(from && from.watched), loved: !!(from && from.loved) };
      if (!btn) return to;
          to.watched = btn.getAttribute("data-watched") !== "0";
          if (to.watched) {
            // Keep Next Up when marking Saw it.
            to.queued = !!(from && from.queued);
          } else if (from && from.queued) {
            to.queued = true;
            to.loved = false;
          } else if (btn.hasAttribute("data-queued")) {
            to.queued = btn.getAttribute("data-queued") === "1";
            if (!to.queued) to.loved = false;
          } else {
            to.queued = false;
            to.loved = false;
          }
      return to;
    };
    window.abhConfirmShelfMove = function (from, to, el) {
      if (!from || !from.inLibrary) return true;
      if (from.queued && to.queued) return true;
      // Saw it ∩ Next Up is allowed; joining the queue is not leaving Saw it.
      if (from.watched && to.queued && to.watched) return true;
      // Leave Next Up: Saw it stays on Saw it; otherwise put back to source.
      if (from.queued && !to.queued) {
        return window.abhConfirmLeaveNextUp(from, el);
      }
      if (from.watched && !to.watched && !to.queued) {
        return window.abhConfirmWatchedToSomeday();
      }
      function label(state) {
        if (state.watched) return "Saw it";
        if (state.queued) return "Next Up";
        return "Someday Stack";
      }
      var a = label(from);
      var b = label(to);
      if (a === b) return true;
      return window.confirm("Move this film from " + a + " to " + b + "?");
    };
  }
  var desk = document.querySelector(".abh-mystuff-desk");
  var wrap = document.querySelector(".abh-library-wrap");
  function bindQueueSort(list, ajax, nonce) {
    if (!list || !ajax || !nonce) return;
    var drag = null;
    var hold = null;
    var suppressClick = false;
    function tiles() {
      return Array.prototype.slice.call(list.querySelectorAll(".movie-tile"));
    }
    function ids() {
      return tiles().map(function (el) { return el.getAttribute("data-entry-id") || ""; }).filter(Boolean);
    }
    function place(tile, x, y) {
      var others = tiles().filter(function (el) { return el !== tile; });
      var before = null;
      for (var i = 0; i < others.length; i++) {
        var box = posterRect(others[i]);
        if (y < box.top) { before = others[i]; break; }
        if (y <= box.bottom && x < box.left + box.width / 2) { before = others[i]; break; }
      }
      if (before) list.insertBefore(tile, before);
      else list.appendChild(tile);
    }
    function autoScroll(x, y) {
      var box = list.getBoundingClientRect();
      var edge = 48;
      if (list.scrollWidth > list.clientWidth + 4) {
        if (x < box.left + edge) list.scrollLeft -= 18;
        else if (x > box.right - edge) list.scrollLeft += 18;
      }
      if (y < edge) window.scrollBy(0, -18);
      else if (y > window.innerHeight - edge) window.scrollBy(0, 18);
    }
    function saveOrder(before) {
      var next = ids();
      if (next.join(",") === before) return;
      var body = new URLSearchParams();
      body.set("action", "abh_library_queue_order");
      body.set("nonce", nonce);
      body.set("ids", JSON.stringify(next));
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      });
    }
    function posterRect(tile) {
      var img = tile.querySelector("img");
      return (img || tile).getBoundingClientRect();
    }
    function clearGhost() {
      var ghost = document.querySelector(".abh-mystuff-drag-ghost");
      if (ghost) ghost.remove();
      if (drag) drag.ghost = null;
    }
    function moveGhost(x, y) {
      if (!drag || !drag.ghost) return;
      var box = posterRect(drag.tile);
      drag.ghost.style.width = box.width + "px";
      drag.ghost.style.height = box.height + "px";
      drag.ghost.style.left = (x - drag.grabX) + "px";
      drag.ghost.style.top = (y - drag.grabY) + "px";
    }
    function startGhost(tile, x, y) {
      clearGhost();
      var img = tile.querySelector("img");
      var box = posterRect(tile);
      var ghost = document.createElement("div");
      ghost.className = "abh-mystuff-drag-ghost";
      if (img) {
        var copy = document.createElement("img");
        copy.src = img.currentSrc || img.src || "";
        copy.alt = "";
        ghost.appendChild(copy);
      }
      document.body.appendChild(ghost);
      drag.ghost = ghost;
      drag.grabX = x - box.left;
      drag.grabY = y - box.top;
      moveGhost(x, y);
    }
    function startDrag(tile, pointerId, x, y, before) {
      drag = { tile: tile, id: pointerId, x: x, y: y, before: before };
      tile.classList.add("is-dragging");
      list.classList.add("is-sorting");
      startGhost(tile, x, y);
      try { tile.setPointerCapture(pointerId); } catch (err) {}
    }
    function clearHold() {
      if (hold && hold.timer) clearTimeout(hold.timer);
      hold = null;
    }
    list.addEventListener("pointerdown", function (e) {
      if (e.pointerType === "mouse" && e.button !== 0) return;
      if (e.target.closest && e.target.closest("button, .abh-mystuff-watch, .abh-mystuff-remove, .abh-library-tile-stream, .abh-discs, .abh-taste-avail, .abh-taste-listing-cue, .abh-taste-trailer")) return;
      var tile = e.target.closest(".movie-tile");
      if (!tile || !list.contains(tile)) return;
      var before = ids().join(",");
      if (e.pointerType === "mouse") {
        drag = { tile: tile, id: e.pointerId, x: e.clientX, y: e.clientY, before: before, armed: true };
        return;
      }
      hold = {
        tile: tile,
        id: e.pointerId,
        x: e.clientX,
        y: e.clientY,
        before: before,
        timer: setTimeout(function () {
          if (!hold || hold.id !== e.pointerId) return;
          startDrag(hold.tile, hold.id, hold.x, hold.y, hold.before);
          hold = null;
        }, 320)
      };
    });
    list.addEventListener("pointermove", function (e) {
      if (hold && e.pointerId === hold.id) {
        var hdx = e.clientX - hold.x, hdy = e.clientY - hold.y;
        if (hdx * hdx + hdy * hdy > 64) clearHold();
        return;
      }
      if (!drag || e.pointerId !== drag.id) return;
      var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
      if (drag.armed) {
        if (dx * dx + dy * dy < 64) return;
        drag.armed = false;
        startDrag(drag.tile, drag.id, drag.x, drag.y, drag.before);
      }
      e.preventDefault();
      autoScroll(e.clientX, e.clientY);
      moveGhost(e.clientX, e.clientY);
      place(drag.tile, e.clientX, e.clientY);
    }, { passive: false });
    function finish(e) {
      if (hold && (!e || e.pointerId === hold.id)) clearHold();
      if (!drag || (e && e.pointerId !== undefined && e.pointerId !== drag.id)) return;
      var d = drag;
      clearGhost();
      drag = null;
      d.tile.classList.remove("is-dragging");
      list.classList.remove("is-sorting");
      if (d.armed) return;
      suppressClick = true;
      setTimeout(function () { suppressClick = false; }, 0);
      saveOrder(d.before);
    }
    list.addEventListener("pointerup", finish);
    list.addEventListener("pointercancel", finish);
    list.addEventListener("click", function (e) {
      if (!suppressClick) return;
      e.preventDefault();
      e.stopPropagation();
    }, true);
  }
  window.abhPaintNextUpHold = function (tile) {
    if (!tile) return;
    tile.classList.add("is-nextup-hold");
    tile.setAttribute("data-queued", "1");
    var poster = tile.querySelector(".abh-library-tile-poster");
    if (poster && !poster.querySelector(".abh-library-tile-nextup")) {
      var mark = document.createElement("span");
      mark.className = "abh-library-tile-nextup";
      mark.setAttribute("aria-hidden", "true");
      mark.textContent = "In Next up";
      poster.appendChild(mark);
    }
  };
  window.abhClearNextUpHold = function (item) {
    if (!item) return;
    var tmdb = String(item.tmdb || item.tmdb_id || "").replace(/\D/g, "");
    var id = item.entry_id != null ? String(item.entry_id) : (item.id != null ? String(item.id) : "");
    if (!tmdb && !id) return;
    document.querySelectorAll(".movie-tile.is-nextup-hold").forEach(function (tile) {
      var tileTmdb = String(tile.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      var tileId = tile.getAttribute("data-entry-id") || "";
      if (!((tmdb && tileTmdb === tmdb) || (id && tileId === id))) return;
      tile.classList.remove("is-nextup-hold");
      tile.setAttribute("data-queued", "0");
      if (tile.getAttribute("aria-label") && /In Next up/.test(tile.getAttribute("aria-label"))) {
        tile.removeAttribute("aria-label");
      }
      var overlay = tile.querySelector(".abh-library-tile-nextup");
      if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
      if (tile.querySelector(".abh-taste-actions")) tile.classList.add("has-hover-actions");
      var q = tile.querySelector(".abh-mystuff-queue");
      if (q) {
        q.setAttribute("data-queued", "1");
        q.classList.remove("abh-icon-btn-active");
        q.setAttribute("aria-pressed", "false");
        q.disabled = false;
      }
    });
  };
  window.abhSyncListingNextUpHolds = function () {
    var modal = document.getElementById("abh-nextup-modal");
    if (!modal) return;
    var still = {};
    modal.querySelectorAll(".abh-shelf-box").forEach(function (box) {
      var t = String(box.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      if (t) still[t] = true;
      var eid = box.getAttribute("data-entry-id") || "";
      if (eid) still["e" + eid] = true;
    });
    document.querySelectorAll(".movie-tile.is-nextup-hold").forEach(function (tile) {
      var t = String(tile.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      var eid = tile.getAttribute("data-entry-id") || "";
      if ((t && still[t]) || (eid && still["e" + eid])) return;
      if (typeof window.abhClearNextUpHold === "function") {
        window.abhClearNextUpHold({ tmdb: t, entry_id: eid });
      }
    });
  };
  function bindLibraryListing() {
    var listing = document.querySelector(".abh-library-wrap:not(.abh-mystuff-desk)");
    if (!listing) return;
    bindQueueSort(
      listing.querySelector(".abh-library-grid.is-sortable"),
      listing.getAttribute("data-ajax"),
      listing.getAttribute("data-nonce")
    );
    if (listing.getAttribute("data-abh-actions-bound") === "1") return;
    listing.setAttribute("data-abh-actions-bound", "1");
    if (!listing.querySelector(".abh-library-grid")) return;
    var ajax = listing.getAttribute("data-ajax") || "";
    var nonce = listing.getAttribute("data-nonce") || "";
      if (!ajax || !nonce) return;
      function inListing(el) {
        return !!(el && listing.contains(el) && el.closest(".abh-library-grid"));
      }
      function dropListingTile(btn) {
        var tile = btn && btn.closest(".movie-tile");
        if (tile && tile.parentNode) tile.parentNode.removeChild(tile);
      }
      function paintNextUpHold(tile) {
        if (typeof window.abhPaintNextUpHold === "function") window.abhPaintNextUpHold(tile);
      }
      function post(body, btn, drop) {
        fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            if (btn) btn.disabled = false;
            return;
          }
          if (data.data && data.data.queue_full) {
            if (btn) btn.disabled = false;
            if (window.abhOpenQueueFull) {
              window.abhOpenQueueFull(data.data.items || [], btn ? (btn.getAttribute("data-tmdb") || "") : "", function () {
                window.location.reload();
              }, { from: btn });
            }
            return;
          }
          if (drop) dropListingTile(btn);
          if (typeof window.abhApplyLibrarySave === "function") {
            window.abhApplyLibrarySave(data.data, function () {
              if (!drop) window.location.reload();
            });
          } else if (!drop) {
            window.location.reload();
          }
        }).catch(function () {
          if (btn) btn.disabled = false;
        });
      }
      listing.addEventListener("click", function (e) {
        var remove = e.target.closest(".abh-mystuff-remove");
        if (remove && inListing(remove)) {
          e.preventDefault();
          e.stopPropagation();
          if (remove.disabled) return;
          if (remove.getAttribute("data-confirm-delete") === "1" && !(remove.getAttribute("data-unwatch") === "1" ? window.abhConfirmWatchedToSomeday() : window.confirm("Remove this movie from your library?"))) return;
          remove.disabled = true;
          var rm = new URLSearchParams();
          rm.set("action", "abh_remove_from_library");
          rm.set("nonce", nonce);
          rm.set("entry_id", remove.getAttribute("data-entry-id") || "");
          if (remove.getAttribute("data-unqueue") === "1") rm.set("unqueue", "1");
          if (remove.getAttribute("data-someday") === "1") rm.set("someday", "1");
          if (remove.getAttribute("data-unwatch") === "1") rm.set("unwatch", "1");
          post(rm, remove, true);
          return;
        }
        var queue = e.target.closest(".abh-mystuff-queue");
        if (queue && inListing(queue)) {
          e.preventDefault();
          e.stopPropagation();
          if (queue.disabled) return;
          var fromQ = window.abhReadTileState ? window.abhReadTileState(queue) : { inLibrary: true, queued: false, watched: false, loved: false };
          var leaveQ = queue.getAttribute("data-queued") === "0";
          var onSawPage = /(?:^|[?&])watched=1(?:&|$)/.test(location.search);
          var onSomedayPage = /(?:^|[?&])unwatched=1(?:&|$)/.test(location.search) || /(?:^|[?&])treasure=1(?:&|$)/.test(location.search);
          // Leave Next Up only — keep Watched / love. Joining Next Up keeps Saw it.
          var toQ = leaveQ
            ? { inLibrary: true, queued: false, watched: fromQ.watched, loved: fromQ.loved }
            : { inLibrary: true, queued: true, watched: !!(fromQ.watched || onSawPage), loved: fromQ.loved };
          if (leaveQ) {
            if (!window.abhConfirmLeaveNextUp(fromQ, queue)) return;
          } else if (window.abhConfirmShelfMove && !window.abhConfirmShelfMove(fromQ, toQ, queue)) {
            return;
          }
          queue.disabled = true;
          var q = new URLSearchParams();
          q.set("action", "abh_save_library");
          q.set("nonce", nonce);
          q.set("tmdb_id", queue.getAttribute("data-tmdb") || "");
          q.set("entry_id", queue.getAttribute("data-entry-id") || "");
          if (queue.getAttribute("data-queued") === "0") {
            q.set("queued", "0");
          } else if (queue.hasAttribute("data-queued")) {
            q.set("queued", queue.getAttribute("data-queued") || "0");
          }
          // Stay on Saw it when queueing a watched film (rewatch).
          if (!leaveQ && toQ.watched) {
            q.set("watched", "1");
            q.set("queue_origin", "watched");
          } else if (!leaveQ) {
            q.set("watched", "0");
            q.set("queue_origin", "someday");
          }
          // On Someday or Saw it, keep the tile as a grey Next Up placeholder.
          if ((onSawPage || onSomedayPage) && !leaveQ) {
            fetch(ajax, {
              method: "POST",
              credentials: "same-origin",
              headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
              body: q.toString()
            }).then(function (res) { return res.json(); }).then(function (data) {
              if (!data || !data.success) {
                if (window.abhClearIconBusy) window.abhClearIconBusy(queue);
                else queue.disabled = false;
                return;
              }
              if (data.data && data.data.queue_full) {
                if (window.abhClearIconBusy) window.abhClearIconBusy(queue);
                else queue.disabled = false;
                if (window.abhOpenQueueFull) {
                  var qPending = { from: queue };
                  if (q.get("queue_origin")) qPending.queue_origin = q.get("queue_origin");
                  if (q.get("watched") != null) qPending.watched = q.get("watched");
                  window.abhOpenQueueFull(data.data.items || [], queue.getAttribute("data-tmdb") || "", function () {
                    window.location.reload();
                  }, qPending);
                }
                return;
              }
              var tile = queue.closest(".movie-tile");
              paintNextUpHold(tile);
              if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(data.data);
              if (window.abhClearIconBusy) window.abhClearIconBusy(queue);
              else queue.disabled = false;
            }).catch(function () {
              if (window.abhClearIconBusy) window.abhClearIconBusy(queue);
              else queue.disabled = false;
            });
            return;
          }
          post(q, queue);
          return;
        }
        var mark = e.target.closest(".abh-mystuff-mark-watch");
        if (mark && inListing(mark)) {
          e.preventDefault();
          e.stopPropagation();
          if (mark.disabled || mark.classList.contains("abh-icon-btn-locked") || mark.getAttribute("aria-disabled") === "true") return;
          if (window.abhConfirmShelfMove) {
            var fromM = window.abhReadTileState(mark);
            var toM = window.abhWatchButtonTarget ? window.abhWatchButtonTarget(fromM, mark) : { inLibrary: true, queued: fromM.queued, watched: fromM.watched, loved: fromM.loved };
            if (!window.abhConfirmShelfMove(fromM, toM)) return;
          }
          mark.disabled = true;
          var w = new URLSearchParams();
          w.set("action", "abh_library_mark_watch");
          w.set("nonce", nonce);
          w.set("entry_id", mark.getAttribute("data-entry-id") || "");
          w.set("tmdb_id", mark.getAttribute("data-tmdb") || "");
          w.set("watched", mark.getAttribute("data-watched") === "0" ? "0" : "1");
          // Keep Next Up when marking Saw it; Put back clears the queue.
          if (mark.getAttribute("data-watched") === "0" && mark.hasAttribute("data-queued")) {
            w.set("queued", mark.getAttribute("data-queued") || "0");
          }
          var leaveSaw = mark.getAttribute("data-watched") === "0" && /(?:^|[?&])watched=1(?:&|$)/.test(location.search);
          post(w, mark, leaveSaw);
          return;
        }
        var heart = e.target.closest(".abh-heart-watched");
        if (heart && inListing(heart)) {
          e.preventDefault();
          e.stopPropagation();
          if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
          if (heart.disabled) return;
          var turningOn = !heart.classList.contains("abh-icon-btn-active");
          if (turningOn && window.abhConfirmShelfMove) {
            var fromH = window.abhReadTileState(heart);
            var toH = { inLibrary: true, queued: fromH.queued, watched: true, loved: true };
            if (!window.abhConfirmShelfMove(fromH, toH)) return;
          }
          if (!turningOn) {
            if (window.abhSetIconActive) window.abhSetIconActive(heart, false);
            else heart.classList.remove("abh-icon-btn-active");
          }
          heart.disabled = true;
          var onLovedFilter = /(?:^|[?&])loved=1(?:&|$)/.test(location.search);
          var h = new URLSearchParams();
          h.set("action", "abh_library_toggle_love");
          h.set("nonce", nonce);
          h.set("entry_id", heart.getAttribute("data-entry-id") || "");
          h.set("tmdb_id", heart.getAttribute("data-tmdb") || "");
          fetch(ajax, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: h.toString()
          }).then(function (res) { return res.json(); }).then(function (data) {
            if (!data || !data.success) {
              if (window.abhClearIconBusy) window.abhClearIconBusy(heart);
              else heart.disabled = false;
              return;
            }
            var loved = !!(data.data && data.data.loved);
            var item = data.data && data.data.item ? data.data.item : null;
            var id = item && (item.entry_id || item.id) ? String(item.entry_id || item.id) : "";
            if (id) heart.setAttribute("data-entry-id", id);
            var tile = heart.closest(".movie-tile");
            if (tile) {
              tile.setAttribute("data-loved", loved ? "1" : "0");
              if (loved) tile.setAttribute("data-watched", "1");
            }
            if (window.abhSetIconActive) window.abhSetIconActive(heart, loved);
            else {
              heart.classList.toggle("abh-icon-btn-active", loved);
              heart.disabled = false;
            }
            // Someday and Saw it both used .abh-mystuff-mark-watch; pick by role.
            var sawBtn = tile ? tile.querySelector(".abh-mystuff-saw-it, .abh-mystuff-mark-watch[aria-label='Saw it']") : null;
            var somedayBtn = tile ? tile.querySelector(".abh-mystuff-to-someday, .abh-mystuff-remove[data-someday='1'], .abh-mystuff-mark-watch[aria-label='Someday']") : null;
            if (loved) {
              if (sawBtn) {
                if (window.abhSetIconActive) window.abhSetIconActive(sawBtn, true);
                else sawBtn.classList.add("abh-icon-btn-active");
                sawBtn.setAttribute("data-watched", "0");
              }
              if (somedayBtn) {
                if (window.abhSetIconActive) window.abhSetIconActive(somedayBtn, false);
                else somedayBtn.classList.remove("abh-icon-btn-active");
              }
            }
            if (typeof window.abhApplyLibrarySave === "function") {
              window.abhApplyLibrarySave(data.data);
            }
            // Loved-it filter: unloving leaves that list. Elsewhere keep place.
            if (!loved && onLovedFilter) dropListingTile(heart);
            if (window.abhClearIconBusy) window.abhClearIconBusy(heart);
            else heart.disabled = false;
          }).catch(function () {
            if (window.abhClearIconBusy) window.abhClearIconBusy(heart);
            else heart.disabled = false;
          });
        }
      });
  }
  window.abhBindLibraryListing = bindLibraryListing;
  bindLibraryListing();
  if (!desk) {
    return;
  }
  var calScroll = desk.querySelector(".abh-mystuff-cal-scroll");
  var calToday = calScroll && calScroll.querySelector(".abh-mystuff-cal-day.is-today");
  if (calScroll && calToday) {
    calScroll.scrollLeft = Math.max(0, calToday.offsetLeft - calScroll.clientWidth + calToday.offsetWidth + 12);
  }
  (function deskCalPop() {
    var dataEl = document.getElementById("abh-mystuff-cal-data");
    if (!calScroll || !dataEl) return;
    var days = [];
    try { days = JSON.parse(dataEl.textContent || "[]") || []; } catch (err) { days = []; }
    var popEl = null;
    var popCell = null;
    function prettyDate(iso) {
      var p = String(iso || "").split("-");
      if (p.length !== 3) return iso;
      var dt = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
      try {
        return dt.toLocaleDateString(undefined, { weekday: "long", month: "long", day: "numeric" });
      } catch (e) {
        return iso;
      }
    }
    function chipsFor(iso) {
      var i;
      for (i = 0; i < days.length; i++) {
        if (days[i] && String(days[i].watched_at || "") === iso && days[i].chips) return days[i].chips;
      }
      return [];
    }
    function ensurePop() {
      if (popEl && document.body.contains(popEl)) return popEl;
      popEl = document.createElement("div");
      popEl.id = "abh-log-cal-pop";
      popEl.className = "abh-log-cal-pop";
      popEl.setAttribute("role", "dialog");
      popEl.setAttribute("aria-label", "More films watched on this day");
      document.body.appendChild(popEl);
      return popEl;
    }
    function setExpanded(cell, on) {
      var btn = cell ? cell.querySelector("button.abh-mystuff-cal-more") : null;
      if (btn) btn.setAttribute("aria-expanded", on ? "true" : "false");
    }
    function isOpen() {
      return !!(popEl && popEl.classList.contains("is-open"));
    }
    function hide() {
      if (popEl) popEl.classList.remove("is-open");
      setExpanded(popCell, false);
      popCell = null;
    }
    function pageBox() {
      var host = desk.querySelector(".abh-mystuff-cal") || desk;
      var wrap = host.getBoundingClientRect();
      var edge = 10;
      return {
        left: Math.max(edge, wrap.left + 8),
        right: Math.min(window.innerWidth - edge, wrap.right - 8),
        top: Math.max(edge, wrap.top + 8),
        bottom: Math.min(window.innerHeight - edge, wrap.bottom - 8)
      };
    }
    function position(cell) {
      var pop = popEl;
      if (!pop) return;
      var overlap = 2;
      var r = cell.getBoundingClientRect();
      var box = pageBox();
      pop.style.maxWidth = "";
      pop.style.maxHeight = "";
      pop.style.left = "0px";
      pop.style.top = "0px";
      var availW = Math.max(140, box.right - box.left);
      pop.style.maxWidth = availW + "px";
      var w = pop.offsetWidth;
      var h = pop.offsetHeight;
      var left = r.right - w;
      if (left < box.left) left = box.left;
      if (left + w > box.right) left = box.right - w;
      if (left < box.left) left = box.left;
      var below = box.bottom - (r.bottom - overlap);
      var above = (r.top + overlap) - box.top;
      var top;
      if (below >= Math.min(h, 140) || below >= above) {
        top = r.bottom - overlap;
        pop.style.maxHeight = Math.max(96, below) + "px";
      } else {
        pop.style.maxHeight = Math.max(96, above) + "px";
        h = pop.offsetHeight;
        top = r.top - h + overlap;
        if (top < box.top) top = box.top;
      }
      pop.style.left = Math.round(left) + "px";
      pop.style.top = Math.round(top) + "px";
    }
    function show(cell) {
      if (!cell) return;
      var iso = cell.getAttribute("data-date") || "";
      var chips = chipsFor(iso);
      if (chips.length < 2) return;
      var pop = ensurePop();
      pop.innerHTML = '<p class="abh-log-cal-pop-head">' + prettyDate(iso) + '</p>' +
        '<div class="abh-log-cal-pop-list">' + chips.join("") + '</div>';
      pop.classList.add("is-open");
      setExpanded(popCell, false);
      popCell = cell;
      position(cell);
      setExpanded(cell, true);
    }
    calScroll.addEventListener("click", function (event) {
      var btn = typeof event.target.closest === "function"
        ? event.target.closest("button.abh-mystuff-cal-more")
        : null;
      if (!btn || !calScroll.contains(btn)) return;
      event.preventDefault();
      var cell = typeof btn.closest === "function" ? btn.closest(".abh-mystuff-cal-day") : null;
      if (!cell) return;
      if (cell === popCell && isOpen()) {
        hide();
        return;
      }
      show(cell);
    });
    document.addEventListener("click", function (event) {
      if (!isOpen()) return;
      if (typeof event.target.closest !== "function") return;
      if (event.target.closest("#abh-log-cal-pop") || event.target.closest("button.abh-mystuff-cal-more")) return;
      hide();
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape") hide();
    });
    calScroll.addEventListener("scroll", function () {
      if (isOpen()) hide();
    });
  })();
  var ajax = desk.getAttribute("data-ajax") || "";
  var nonce = desk.getAttribute("data-nonce") || "";
  if (!ajax || !nonce) return;
  bindQueueSort(desk.querySelector(".abh-mystuff-preview.is-sortable"), ajax, nonce);
  function tasteTileId(el) {
    return parseInt((el && el.getAttribute("data-movie-id")) || "0", 10);
  }
  function tasteTileKey(el) {
    var tmdb = ((el && el.getAttribute("data-tmdb")) || "").replace(/\D/g, "");
    if (tmdb) return "t:" + tmdb;
    var film = ((el && el.getAttribute("data-film-key")) || "").toLowerCase();
    if (film) return "f:" + film;
    var id = tasteTileId(el);
    return id ? "i:" + id : "";
  }
  function tasteKeep(skip) {
    var ids = [];
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      if (el === skip) return;
      var id = tasteTileId(el);
      if (id) ids.push(id);
    });
    return ids;
  }
  function tasteReserve() {
    var box = desk.querySelector(".abh-taste-reserve");
    if (box) return box;
    var taste = desk.querySelector(".abh-taste");
    if (!taste) return null;
    box = document.createElement("div");
    box.className = "abh-taste-reserve";
    box.hidden = true;
    taste.appendChild(box);
    return box;
  }
  function pruneTaste() {
    var grid = desk.querySelector(".abh-taste-grid");
    var box = tasteReserve();
    var seen = {};
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      var key = tasteTileKey(el);
      var img = el.querySelector(".abh-taste-poster img");
      var name = (el.querySelector(".abh-taste-name") || {}).textContent || "";
      if (!key || seen[key] || !img || /^\s*Movie\b/i.test(name)) {
        if (el.parentNode) el.parentNode.removeChild(el);
        return;
      }
      seen[key] = true;
    });
    if (!grid || !box) return;
    while (grid.querySelectorAll(".abh-taste-tile").length > 6) {
      var extra = grid.lastElementChild;
      if (!extra) break;
      box.appendChild(extra);
    }
    while (grid.querySelectorAll(".abh-taste-tile").length < 6) {
      var next = box.querySelector(".abh-taste-tile");
      if (!next) break;
      grid.appendChild(next);
    }
    var empty = desk.querySelector(".abh-taste-empty");
    if (empty && grid.querySelector(".abh-taste-tile") && empty.parentNode) {
      empty.parentNode.removeChild(empty);
    }
    paintTasteSkel();
  }
  function paintTasteSkel() {
    var grid = desk.querySelector(".abh-taste-grid");
    if (!grid) return;
    var real = grid.querySelectorAll(".abh-taste-tile").length;
    Array.prototype.forEach.call(grid.querySelectorAll(".abh-taste-skel"), function (el) {
      if (el.parentNode) el.parentNode.removeChild(el);
    });
    var filling = desk.getAttribute("data-topup") === "1" && real < 6;
    var taste = desk.querySelector(".abh-taste");
    if (taste) {
      taste.classList.toggle("is-filling", filling);
      if (filling) taste.setAttribute("aria-busy", "true");
      else taste.removeAttribute("aria-busy");
    }
    if (!filling) {
      if (real < 1) {
        var empty = desk.querySelector(".abh-taste-empty");
        var note = desk.getAttribute("data-empty-note") || "No more picks just now.";
        if (!empty && grid.parentNode) {
          empty = document.createElement("p");
          empty.className = "abh-taste-empty";
          grid.parentNode.insertBefore(empty, grid);
        }
        if (empty) empty.textContent = note;
      }
      return;
    }
    for (var i = real; i < 6; i++) {
      var skel = document.createElement("div");
      skel.className = "abh-taste-skel";
      skel.setAttribute("aria-hidden", "true");
      skel.style.animationDelay = ((i - real) * 0.12) + "s";
      grid.appendChild(skel);
    }
  }
  function absorbTaste(html, fillGrid) {
    if (!html) return;
    var wrap = document.createElement("div");
    wrap.innerHTML = html;
    var grid = desk.querySelector(".abh-taste-grid");
    var box = tasteReserve();
    var seen = {};
    Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
      var key = tasteTileKey(el);
      if (key) seen[key] = true;
    });
    Array.prototype.forEach.call(wrap.querySelectorAll(".abh-taste-tile"), function (tile) {
      var key = tasteTileKey(tile);
      if (!key || seen[key]) return;
      seen[key] = true;
      if (fillGrid && grid && grid.querySelectorAll(".abh-taste-tile").length < 6) {
        grid.appendChild(tile);
      } else if (box) {
        box.appendChild(tile);
      }
    });
    pruneTaste();
  }
  function topupTaste(deep, extraKeep) {
    if (desk.getAttribute("data-topup") === "1") return;
    var grid = desk.querySelector(".abh-taste-grid");
    var real = grid ? grid.querySelectorAll(".abh-taste-tile").length : 0;
    var box = tasteReserve();
    if (box && box.querySelectorAll(".abh-taste-tile").length >= 18 && real >= 6) return;
    desk.setAttribute("data-topup", "1");
    paintTasteSkel();
    var beforeGrid = real;
    var body = new URLSearchParams();
    body.set("action", "abh_taste_topup");
    body.set("nonce", nonce);
    body.set("keep", JSON.stringify(tasteKeep(null)));
    if (extraKeep && extraKeep.length) {
      body.set("omit", JSON.stringify(extraKeep));
    }
    // The films the row already carries below its visible tiles come back in a
    // transient read; the full refill walks TMDB and mints a page per find, so
    // it is asked for only once the cheap answer is empty.
    if (!deep) body.set("fast", "1");
    var ctrl = typeof AbortController === "function" ? new AbortController() : null;
    var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, deep ? 20000 : 12000);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString(),
      signal: ctrl ? ctrl.signal : undefined
    }).then(function (res) { return res.json(); }).then(function (data) {
      clearTimeout(timer);
      desk.removeAttribute("data-topup");
      if (!data || !data.success) {
        paintTasteSkel();
        return;
      }
      var drop = data.data && data.data.drop ? data.data.drop : [];
      if (drop && drop.length) {
        var gone = {};
        drop.forEach(function (id) {
          id = parseInt(id, 10);
          if (id) gone[id] = true;
        });
        Array.prototype.forEach.call(desk.querySelectorAll(".abh-taste-tile"), function (el) {
          var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
          if (id && gone[id] && el.parentNode) el.parentNode.removeChild(el);
        });
      }
      absorbTaste(data.data && data.data.html ? data.data.html : "", true);
      paintTasteSkel();
      var gridN = desk.querySelectorAll(".abh-taste-grid .abh-taste-tile").length;
      var reserveN = box ? box.querySelectorAll(".abh-taste-tile").length : 0;
      if (gridN < 6 && gridN > beforeGrid) {
        topupTaste(deep, extraKeep);
        return;
      }
      if (!deep && (gridN < 6 || reserveN < 6)) {
        topupTaste(true, extraKeep);
      }
    }).catch(function () {
      clearTimeout(timer);
      desk.removeAttribute("data-topup");
      paintTasteSkel();
    });
  }
  pruneTaste();
  topupTaste(false);
  desk.addEventListener("mouseover", function (e) {
    var tile = e.target.closest(".abh-taste-tile");
    if (!tile || !desk.contains(tile)) return;
    Array.prototype.forEach.call(desk.querySelectorAll(".is-picks-current"), function (el) {
      if (el !== tile) el.classList.remove("is-picks-current");
    });
    var active = document.activeElement;
    if (active && active.blur && !tile.contains(active) && active.closest && active.closest(".abh-taste-tile")) {
      active.blur();
    }
  });
  desk.addEventListener("click", function (e) {
    if (e.target.closest && e.target.closest(".abh-login-gate")) return;
    var hoverBtn = e.target.closest(".movie-tile.has-hover-actions .abh-mystuff-remove, .movie-tile.has-hover-actions .abh-mystuff-mark-watch, .movie-tile.has-hover-actions .abh-mystuff-queue, .movie-tile.has-hover-actions .abh-heart-watched");
    if (hoverBtn && desk.contains(hoverBtn)) {
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      if (hoverBtn.disabled) return;
      var hoverBody = new URLSearchParams();
      hoverBody.set("nonce", nonce);
      if (hoverBtn.classList.contains("abh-heart-watched")) {
        var turningOn = !hoverBtn.classList.contains("abh-icon-btn-active");
        if (turningOn && window.abhConfirmShelfMove) {
          var fromH = window.abhReadTileState(hoverBtn);
          var toH = { inLibrary: true, queued: fromH.queued, watched: true, loved: true };
          if (!window.abhConfirmShelfMove(fromH, toH)) return;
        }
        hoverBody.set("action", "abh_library_toggle_love");
        hoverBody.set("entry_id", hoverBtn.getAttribute("data-entry-id") || "");
        hoverBody.set("tmdb_id", hoverBtn.getAttribute("data-tmdb") || "");
      } else if (hoverBtn.classList.contains("abh-mystuff-queue")) {
        var fromQ = window.abhReadTileState ? window.abhReadTileState(hoverBtn) : { inLibrary: true, queued: false, watched: false, loved: false };
        var leaveQ = hoverBtn.getAttribute("data-queued") === "0";
        // Leave Next Up only — keep Watched / love. Joining Next Up keeps Saw it.
        var toQ = leaveQ
          ? { inLibrary: true, queued: false, watched: fromQ.watched, loved: fromQ.loved }
          : { inLibrary: true, queued: true, watched: fromQ.watched, loved: fromQ.loved };
        if (window.abhConfirmShelfMove && !window.abhConfirmShelfMove(fromQ, toQ, hoverBtn)) return;
        hoverBody.set("action", "abh_save_library");
        hoverBody.set("entry_id", hoverBtn.getAttribute("data-entry-id") || "");
        hoverBody.set("tmdb_id", hoverBtn.getAttribute("data-tmdb") || "");
        if (hoverBtn.getAttribute("data-queued") === "0") {
          hoverBody.set("queued", "0");
        } else if (hoverBtn.hasAttribute("data-queued")) {
          hoverBody.set("queued", hoverBtn.getAttribute("data-queued") || "0");
        }
        if (!leaveQ && toQ.watched) {
          hoverBody.set("watched", "1");
          hoverBody.set("queue_origin", "watched");
        } else if (!leaveQ) {
          hoverBody.set("watched", "0");
          hoverBody.set("queue_origin", "someday");
        }
      } else if (hoverBtn.classList.contains("abh-mystuff-remove")) {
        if (hoverBtn.getAttribute("data-confirm-delete") === "1" && !(hoverBtn.getAttribute("data-unwatch") === "1" ? window.abhConfirmWatchedToSomeday() : window.confirm("Remove this movie from your library?"))) return;
        hoverBody.set("action", "abh_remove_from_library");
        hoverBody.set("entry_id", hoverBtn.getAttribute("data-entry-id") || "");
        if (hoverBtn.getAttribute("data-unqueue") === "1") hoverBody.set("unqueue", "1");
        if (hoverBtn.getAttribute("data-someday") === "1") hoverBody.set("someday", "1");
        if (hoverBtn.getAttribute("data-unwatch") === "1") hoverBody.set("unwatch", "1");
      } else {
        if (window.abhConfirmShelfMove) {
          var fromM = window.abhReadTileState(hoverBtn);
          var toM = window.abhWatchButtonTarget ? window.abhWatchButtonTarget(fromM, hoverBtn) : { inLibrary: true, queued: fromM.queued, watched: fromM.watched, loved: fromM.loved };
          if (!window.abhConfirmShelfMove(fromM, toM)) return;
        }
        hoverBody.set("action", "abh_library_mark_watch");
        hoverBody.set("entry_id", hoverBtn.getAttribute("data-entry-id") || "");
        hoverBody.set("tmdb_id", hoverBtn.getAttribute("data-tmdb") || "");
        hoverBody.set("watched", hoverBtn.getAttribute("data-watched") === "0" ? "0" : "1");
        // Keep Next Up when marking Saw it; Put back clears the queue.
        if (hoverBtn.getAttribute("data-watched") === "0" && hoverBtn.hasAttribute("data-queued")) {
          hoverBody.set("queued", hoverBtn.getAttribute("data-queued") || "0");
        }
      }
      hoverBtn.disabled = true;
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: hoverBody.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          hoverBtn.disabled = false;
          return;
        }
        if (data.data && data.data.queue_full) {
          hoverBtn.disabled = false;
          if (window.abhOpenQueueFull) {
            var hoverPending = { from: hoverBtn };
            if (hoverBody.get("queue_origin")) hoverPending.queue_origin = hoverBody.get("queue_origin");
            if (hoverBody.get("watched") != null) hoverPending.watched = hoverBody.get("watched");
            window.abhOpenQueueFull(data.data.items || [], hoverBtn.getAttribute("data-tmdb") || "", function () {
              window.location.reload();
            }, hoverPending);
          }
          return;
        }
        if (hoverBtn.classList.contains("abh-mystuff-queue") && hoverBtn.getAttribute("data-queued") !== "0") {
          if (typeof window.abhPaintNextUpHold === "function") {
            window.abhPaintNextUpHold(hoverBtn.closest(".movie-tile"));
          }
          if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(data.data);
          hoverBtn.disabled = false;
          return;
        }
        if (typeof window.abhApplyLibrarySave === "function") {
          window.abhApplyLibrarySave(data.data, function () { window.location.reload(); });
        } else {
          window.location.reload();
        }
      }).catch(function () {
        hoverBtn.disabled = false;
      });
      return;
    }
    var hide = e.target.closest(".abh-taste-hide");
    if (hide) {
      e.preventDefault();
      e.stopPropagation();
      if (hide.disabled) return;
      var tile = hide.closest(".abh-taste-tile");
      var grid = desk.querySelector(".abh-taste-grid");
      if (!tile || !grid) return;
      hide.disabled = true;
      var keep = tasteKeep(tile);
      var body = new URLSearchParams();
      body.set("action", "abh_taste_hide");
      body.set("nonce", nonce);
      body.set("movie_id", tile.getAttribute("data-movie-id") || "");
      body.set("keep", JSON.stringify(keep));
      body.set("limit", "6");
      body.set("index", String([].indexOf.call(grid.querySelectorAll(".abh-taste-tile"), tile)));
      var hideDrop = tasteTileId(tile);
      if (tile.parentNode) tile.parentNode.removeChild(tile);
      pruneTaste();
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) return;
        absorbTaste(data.data && data.data.html ? data.data.html : "", true);
        if (window.abhPicksShowUndo) window.abhPicksShowUndo();
      }).catch(function () {});
      topupTaste(false, hideDrop ? [hideDrop] : []);
      return;
    }
    var heartPick = e.target.closest(".abh-heart-watched");
    if (heartPick && desk.contains(heartPick)) {
      e.preventDefault();
      e.stopPropagation();
      if (heartPick.disabled) return;
      heartPick.disabled = true;
      var heartTile = heartPick.closest(".abh-taste-tile");
      var heartBody = new URLSearchParams();
      heartBody.set("action", "abh_library_toggle_love");
      heartBody.set("nonce", nonce);
      heartBody.set("tmdb_id", heartPick.getAttribute("data-tmdb") || "");
      heartBody.set("entry_id", heartPick.getAttribute("data-entry-id") || "");
      var heartLog = window.abhPicksLogAction
        ? window.abhPicksLogAction("love", heartTile ? heartTile.getAttribute("data-movie-id") : "", heartPick.getAttribute("data-tmdb") || "", ajax, nonce, heartTile ? [].indexOf.call(desk.querySelectorAll(".abh-taste-grid .abh-taste-tile"), heartTile) : 0)
        : Promise.resolve();
      var heartDrop = heartTile ? tasteTileId(heartTile) : 0;
      if (heartTile && heartTile.parentNode) heartTile.parentNode.removeChild(heartTile);
      pruneTaste();
      topupTaste(false, heartDrop ? [heartDrop] : []);
      heartLog.then(function () {
      return fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: heartBody.toString()
      });
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) heartPick.disabled = false;
      }).catch(function () { heartPick.disabled = false; });
      return;
    }
    var savePick = e.target.closest(".abh-taste-someday, .abh-mystuff-queue");
    if (savePick && savePick.classList && savePick.classList.contains("abh-login-gate")) return;
    if (savePick) {
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      if (savePick.disabled || savePick.classList.contains("abh-icon-btn-locked") || savePick.getAttribute("aria-disabled") === "true") return;
      var saveTile = savePick.closest(".abh-taste-tile");
      if (saveTile && saveTile.getAttribute("data-picks-busy") === "1") return;
      if (window.abhConfirmShelfMove) {
        var fromS = window.abhReadTileState(savePick);
        var toS = { inLibrary: true, queued: fromS.queued, watched: fromS.watched, loved: fromS.loved };
        if (savePick.classList.contains("abh-taste-someday")) {
          toS.queued = false;
          toS.watched = false;
          toS.loved = false;
        } else if (savePick.getAttribute("data-queued") === "0") {
          // Leave Next Up only — keep Watched / love.
          toS.queued = false;
        } else if (savePick.hasAttribute("data-queued")) {
          toS.queued = savePick.getAttribute("data-queued") === "1";
        }
        if (!window.abhConfirmShelfMove(fromS, toS)) return;
      }
      savePick.disabled = true;
      if (saveTile) saveTile.setAttribute("data-picks-busy", "1");
      var body = new URLSearchParams();
      body.set("action", "abh_save_library");
      body.set("nonce", nonce);
      body.set("tmdb_id", savePick.getAttribute("data-tmdb") || "");
      body.set("entry_id", savePick.getAttribute("data-entry-id") || "");
      if (savePick.classList.contains("abh-taste-someday")) {
        body.set("watched", "0");
        body.set("queued", "0");
      } else if (savePick.getAttribute("data-queued") === "0") {
        body.set("queued", "0");
      } else if (savePick.hasAttribute("data-queued")) {
        body.set("queued", savePick.getAttribute("data-queued") || "0");
      }
      var saveLog = (saveTile && window.abhPicksLogAction)
        ? window.abhPicksLogAction("someday", saveTile.getAttribute("data-movie-id") || "", savePick.getAttribute("data-tmdb") || "", ajax, nonce, [].indexOf.call(desk.querySelectorAll(".abh-taste-grid .abh-taste-tile"), saveTile))
        : Promise.resolve();
      var saveDrop = saveTile ? tasteTileId(saveTile) : 0;
      if (saveTile && saveTile.parentNode) saveTile.parentNode.removeChild(saveTile);
      pruneTaste();
      topupTaste(false, saveDrop ? [saveDrop] : []);
      saveLog.then(function () {
      return fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      });
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          savePick.disabled = false;
          return;
        }
        if (data.data && data.data.counts && typeof window.abhNoteLibraryCounts === "function") {
          window.abhNoteLibraryCounts(data.data.counts, data.data.item);
        }
        if (data.data && data.data.queue_full) {
          savePick.disabled = false;
          if (window.abhOpenQueueFull) {
            window.abhOpenQueueFull(data.data.items || [], savePick.getAttribute("data-tmdb") || "", function () {
              window.location.reload();
            }, { from: savePick });
          }
        }
      }).catch(function () {
        savePick.disabled = false;
      });
      return;
    }
    var remove = e.target.closest(".abh-mystuff-remove");
    if (remove) {
      e.preventDefault();
      e.stopPropagation();
      if (remove.disabled) return;
      if (remove.getAttribute("data-confirm-delete") === "1" && !(remove.getAttribute("data-unwatch") === "1" ? window.abhConfirmWatchedToSomeday() : window.confirm("Remove this movie from your library?"))) return;
      remove.disabled = true;
      var body = new URLSearchParams();
      body.set("action", "abh_remove_from_library");
      body.set("nonce", nonce);
      body.set("entry_id", remove.getAttribute("data-entry-id") || "");
      if (remove.getAttribute("data-unqueue") === "1") body.set("unqueue", "1");
      if (remove.getAttribute("data-someday") === "1") body.set("someday", "1");
      if (remove.getAttribute("data-unwatch") === "1") body.set("unwatch", "1");
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          remove.disabled = false;
          return;
        }
        if (typeof window.abhApplyLibrarySave === "function") {
          window.abhApplyLibrarySave(data.data, function () { window.location.reload(); });
        } else {
          window.location.reload();
        }
      }).catch(function () {
        remove.disabled = false;
      });
      return;
    }
    var btn = e.target.closest(".abh-mystuff-mark-watch");
    if (!btn || btn.disabled) return;
    e.preventDefault();
    e.stopPropagation();
    if (window.abhConfirmShelfMove) {
      var fromB = window.abhReadTileState(btn);
      var toB = window.abhWatchButtonTarget ? window.abhWatchButtonTarget(fromB, btn) : { inLibrary: true, queued: fromB.queued, watched: fromB.watched, loved: fromB.loved };
      if (!window.abhConfirmShelfMove(fromB, toB)) return;
    }
    btn.disabled = true;
    var body = new URLSearchParams();
    body.set("action", "abh_library_mark_watch");
    body.set("nonce", nonce);
    body.set("entry_id", btn.getAttribute("data-entry-id") || "");
    body.set("tmdb_id", btn.getAttribute("data-tmdb") || "");
    body.set("watched", btn.getAttribute("data-watched") === "0" ? "0" : "1");
    // Keep Next Up when marking Saw it; Put back clears the queue.
    if (btn.getAttribute("data-watched") === "0" && btn.hasAttribute("data-queued")) {
      body.set("queued", btn.getAttribute("data-queued") || "0");
    }
    var watchTile = btn.closest(".abh-taste-tile");
    var watchLog = (watchTile && window.abhPicksLogAction)
      ? window.abhPicksLogAction("watch", watchTile.getAttribute("data-movie-id") || "", btn.getAttribute("data-tmdb") || "", ajax, nonce, [].indexOf.call(desk.querySelectorAll(".abh-taste-grid .abh-taste-tile"), watchTile))
      : Promise.resolve();
    var watchDrop = watchTile ? tasteTileId(watchTile) : 0;
    if (watchTile && watchTile.parentNode) watchTile.parentNode.removeChild(watchTile);
    pruneTaste();
    topupTaste(false, watchDrop ? [watchDrop] : []);
    watchLog.then(function () {
    return fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    });
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (!data || !data.success) {
        if (window.abhClearIconBusy) window.abhClearIconBusy(btn);
        else btn.disabled = false;
      }
    }).catch(function () {
      if (window.abhClearIconBusy) window.abhClearIconBusy(btn);
      else btn.disabled = false;
    });
  });
})();
</script>
		<?php
	},
	40
);

add_filter( "the_content", function ( $content ) {
	if ( ! is_page( abh_library_pages() ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( abh_library_is_entry() ) {
		// The header already offers library navigation, so the entry no
		// longer repeats it as an in-page back link.
		return $content;
	}
	$q         = abh_library_search_query();
	$viewings  = abh_library_is_viewings_view();
	$catalog   = abh_library_is_catalog_view();
	$desk      = function_exists( 'abh_library_is_movies_desk' ) && abh_library_is_movies_desk();
	$pinboard  = function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab();
	$journal   = function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab();
	$conjure   = function_exists( 'abh_library_is_conjure' ) && abh_library_is_conjure();
	$shelf     = function_exists( 'abh_library_is_shelf' ) && abh_library_is_shelf();
	$services  = function_exists( 'abh_library_is_services_view' ) && abh_library_is_services_view();
	$current   = 'watchlist';
	if ( $viewings ) {
		$current = 'viewings';
	} elseif ( function_exists( 'abh_library_is_collection_view' ) && abh_library_is_collection_view() ) {
		$current = 'collection';
	} elseif ( function_exists( 'abh_library_is_missing_view' ) && abh_library_is_missing_view() ) {
		$current = 'missing';
	}
	$back = "";
	if ( $q !== "" && ! $catalog ) {
		$home = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : abh_library_desk_url();
		$back = '<a class="library-back" href="' . esc_url( $home ) . '">Library</a>';
	}
	$tabs = '';
	if ( $pinboard || $journal || $viewings || ( ! $catalog && $current === 'watchlist' ) ) {
		$tab_current = 'movies';
		if ( $pinboard ) {
			$tab_current = 'pinboard';
		} elseif ( $journal ) {
			$tab_current = 'journal';
		}
		$tabs = abh_mystuff_tabs_html( $tab_current );
	}
	$toolbar = '';
	$toolbar .= $tabs;
	if ( $pinboard || $services ) {
		if ( function_exists( 'abh_library_loop_title_markup' ) ) {
			$toolbar .= abh_library_loop_title_markup();
		}
	}
	if ( $journal ) {
		$sort_options = array(
			'watched-down'       => 'Watched ↓',
			'watched-up'         => 'Watched ↑',
			'updated-down'       => 'Modified ↓',
			'updated-up'         => 'Modified ↑',
			'alpha-a-z'          => 'A-Z',
			'alpha-z-a'          => 'Z-A',
			'release-date-down'  => 'Released ↓',
			'release-date-up'    => 'Released ↑',
		);
		$sort_filters = function_exists( 'abh_library_query_filters' ) ? abh_library_query_filters() : array();
		$sort_current = isset( $sort_filters['sort'] ) ? (string) $sort_filters['sort'] : 'watched-down';
		if ( ! isset( $sort_options[ $sort_current ] ) ) {
			$sort_current = 'watched-down';
		}
		$toolbar .= '<div class="controls-bar">';
		if ( function_exists( 'abh_library_shelf_switch_markup' ) ) {
			$toolbar .= abh_library_shelf_switch_markup();
		}
		$toolbar .= abh_library_sort_pills_markup( $sort_options, $sort_current );
	$toolbar .= '</div>';
	}
	if ( ! $pinboard && ! $journal && ! $services ) {
	if ( function_exists( 'abh_library_loop_title_markup' ) ) {
		$toolbar .= abh_library_loop_title_markup();
	}
	if ( ! $viewings ) {
	$toolbar .= '<div class="controls-bar' . ( $catalog ? ' controls-bar-viewings' : '' ) . '">';
	if ( ! $catalog && ! $desk && ! $pinboard && ! $journal && ! $shelf ) {
		// Recently watched only says something about rows that have been
		// watched, so the library keeps that pair under Saw it / Loved it and
		// leaves it off Someday. The count guards it, too: a view with nothing
		// to show gets no option for it.
		$is_watched_filter = abh_library_is_watched_filter();
		$is_favorites_list = ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() ) || ( function_exists( 'abh_library_is_favorites_list' ) && abh_library_is_favorites_list() );
		$is_saved_list     = function_exists( 'abh_library_is_saved_list' ) && abh_library_is_saved_list();
		$has_watched = ( $is_watched_filter || $is_favorites_list )
			&& ( $is_favorites_list || ( function_exists( 'abh_library_user_has_watched' ) && abh_library_user_has_watched() ) );
		if ( function_exists( 'abh_library_shelf_switch_markup' ) ) {
			$toolbar .= abh_library_shelf_switch_markup();
		}
		if ( function_exists( 'abh_library_someday_avail_markup' ) ) {
			$toolbar .= abh_library_someday_avail_markup();
		}
		if ( function_exists( 'abh_library_someday_svc_markup' ) ) {
			$toolbar .= abh_library_someday_svc_markup();
		}
		if ( ! $is_saved_list ) {
		$sort_options = function_exists( 'abh_library_grid_sort_options' )
			? abh_library_grid_sort_options( $has_watched )
			: array(
				'recent'             => 'Added ↓',
				'recent-up'          => 'Added ↑',
				'alpha-a-z'          => 'A-Z',
				'alpha-z-a'          => 'Z-A',
				'release-date-down'  => 'Released ↓',
				'release-date-up'    => 'Released ↑',
				'random'             => 'Random',
			);
		$sort_filters = function_exists( 'abh_library_query_filters' ) ? abh_library_query_filters() : array();
		$sort_current = isset( $sort_filters['sort'] ) ? (string) $sort_filters['sort'] : 'recent';
		if ( ! isset( $sort_options[ $sort_current ] ) ) {
			$sort_current = 'recent';
		}
		$toolbar .= abh_library_sort_pills_markup( $sort_options, $sort_current );
		}
	}
	$toolbar .= '</div>';
	}
	}
	if ( ! $services && function_exists( 'abh_library_is_streaming_filter' ) && abh_library_is_streaming_filter() && function_exists( 'abh_library_stack_streams_markup' ) ) {
		$toolbar .= abh_library_stack_streams_markup();
	}
	$empty = "";
	if ( $q !== "" && ! $catalog && abh_library_entry_count() === 0 ) {
		$empty  = '<p class="library-search-empty">Nothing in your library matches that search. ';
		$empty .= '<button type="button" class="abh-search-try-catalog" data-q="' . esc_attr( $q ) . '">Search the Catalog?</button> ';
		$empty .= '<a href="' . esc_url( function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : abh_library_desk_url() ) . '">Return to Library</a></p>';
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
  var sortRoot = document.querySelector(".library-sort");
  var sortCurrent = (sortRoot && sortRoot.getAttribute("data-sort")) || "";
  var listingSeq = 0;
  function desktopAvailPills() {
    return window.matchMedia("(min-width: 769px)").matches;
  }
  function paintAvailMenu() {
    var menu = document.querySelector("details.library-avail-menu");
    if (!menu) return;
    if (desktopAvailPills()) menu.open = true;
  }
  paintAvailMenu();
  function paintSortMenu(root) {
    if (!root) return;
    var menu = root.querySelector("details.library-sort-menu");
    if (!menu) return;
    var cur = root.querySelector(".library-sort-opt.is-current");
    var summary = menu.querySelector("summary");
    if (summary && cur) summary.textContent = (cur.textContent || "").trim();
    menu.querySelectorAll("li").forEach(function (li) {
      li.classList.toggle("is-current", !!li.querySelector(".library-sort-opt.is-current"));
    });
    menu.open = window.matchMedia("(min-width: 769px)").matches;
  }
  paintSortMenu(sortRoot);
  function librarySortCount() {
    var wrap = document.querySelector(".abh-library-wrap");
    if (!wrap) return 0;
    var attr = wrap.getAttribute("data-count");
    if (attr !== null && attr !== "") {
      var n = parseInt(attr, 10);
      return isNaN(n) ? 0 : n;
    }
    return wrap.querySelectorAll(".movie-tile, .abh-journal-index-row").length;
  }
  function paintLibrarySortLock(root) {
    root = root || document.querySelector(".library-sort");
    if (!root) return;
    var off = librarySortCount() < 2;
    root.classList.toggle("is-sort-off", off);
    if (off) root.setAttribute("aria-disabled", "true");
    else root.removeAttribute("aria-disabled");
    root.querySelectorAll("a.library-sort-opt").forEach(function (a) {
      if (off) {
        a.setAttribute("aria-disabled", "true");
        a.setAttribute("tabindex", "-1");
      } else {
        a.removeAttribute("aria-disabled");
        a.removeAttribute("tabindex");
      }
    });
  }
  paintLibrarySortLock(sortRoot);
  function paintSortPill(el, key, on) {
    var a = el.getAttribute("data-sort-a");
    var b = el.getAttribute("data-sort-b");
    if (!a) return;
    var shown = on && b && (key === a || key === b) ? key : a;
    var isB = !!(b && shown === b);
    el.setAttribute("data-sort", shown);
    el.textContent = el.getAttribute(isB ? "data-label-b" : "data-label-a") || el.textContent;
    if (on && b) {
      el.setAttribute("href", el.getAttribute(isB ? "data-href-a" : "data-href-b") || el.getAttribute("href") || "");
    } else {
      el.setAttribute("href", el.getAttribute("data-href-a") || el.getAttribute("href") || "");
    }
  }
  function fetchLibraryListing(href) {
    var root = document.querySelector(".library-sort");
    var ajax = root && root.getAttribute("data-ajax") || "";
    var nonce = root && root.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) {
      window.location.href = href;
      return;
    }
    var listing = document.querySelector(".abh-library-wrap");
    if (listing) listing.classList.add("is-sorting");
    var seq = ++listingSeq;
    var url = new URL(href, window.location.origin);
    var body = new URLSearchParams();
    body.set("action", "abh_library_listing");
    body.set("nonce", nonce);
    ["sort", "watched", "unwatched", "loved", "treasure", "streaming", "q", "tab", "view", "list", "pg", "offer", "stream", "exclusive", "svc", "mine", "avail", "reshuffle"].forEach(function (key) {
      var val = url.searchParams.get(key);
      if (val) body.set(key, val);
    });
    var displayHref = href;
    try {
      var display = new URL(href, window.location.origin);
      display.searchParams.delete("reshuffle");
      displayHref = display.toString();
    } catch (err) {}
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (seq !== listingSeq) return;
      if (!data || !data.success || !data.data || !data.data.html) {
        window.location.href = href;
        return;
      }
      var hold = document.createElement("div");
      hold.innerHTML = data.data.html;
      var nextWrap = hold.querySelector(".abh-library-wrap");
      var live = document.querySelector(".abh-library-wrap");
      if (nextWrap && live) live.replaceWith(nextWrap);
      if (window.history && history.replaceState) history.replaceState({}, "", displayHref);
      if (typeof window.abhBindLibraryListing === "function") window.abhBindLibraryListing();
      paintAvailMenu();
      paintLibrarySortLock();
    }).catch(function () {
      if (seq !== listingSeq) return;
      window.location.href = href;
    });
  }
  document.addEventListener("click", function (e) {
    var exclusive = e.target.closest ? e.target.closest("a.abh-stack-streams-exclusive, a.abh-stack-streams-mine") : null;
    if (exclusive) {
      var on = exclusive.getAttribute("aria-checked") !== "true";
      exclusive.setAttribute("aria-checked", on ? "true" : "false");
      exclusive.setAttribute("aria-pressed", on ? "true" : "false");
      var box = exclusive.querySelector("input[type=checkbox]");
      if (box) box.checked = on;
    }
    var availOnly = e.target.closest ? e.target.closest(".library-avail-switch a.library-avail-only") : null;
    var availMine = e.target.closest ? e.target.closest(".library-avail-switch a.library-avail-mine") : null;
    var availMain = e.target.closest ? e.target.closest(".library-avail-switch a.library-avail-main") : null;
    if ((availOnly || availMine || availMain) && !(e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button)) {
      var ajax = (document.querySelector(".library-sort") || {}).getAttribute ? document.querySelector(".library-sort").getAttribute("data-ajax") : "";
      var nonce = (document.querySelector(".library-sort") || {}).getAttribute ? document.querySelector(".library-sort").getAttribute("data-nonce") : "";
      if (ajax && nonce) {
        e.preventDefault();
        var href = (availOnly || availMine || availMain).getAttribute("href") || "";
        var order = ["local", "intl", "disc", "hunt"];
        function parseAvail(raw) {
          raw = String(raw || "").trim();
          if (raw === "any" || raw === "all") return [];
          var want = {};
          raw.split(",").forEach(function (bit) {
            bit = (bit || "").trim().replace(/^any:/, "").replace(/^all:/, "");
            var only = false;
            var mine = false;
            var keep = true;
            while (keep && bit) {
              keep = false;
              if (/-only$/.test(bit)) { only = true; bit = bit.replace(/-only$/, ""); keep = true; }
              else if (/-mine$/.test(bit)) { mine = true; bit = bit.replace(/-mine$/, ""); keep = true; }
            }
            var key = bit;
            if (order.indexOf(key) !== -1) want[key] = { key: key, only: only && key !== "hunt" && key !== "local", mine: mine && key === "local" };
          });
          return order.filter(function (key) { return want[key]; }).map(function (key) { return want[key]; });
        }
        function encodeAvail(items) {
          return items.map(function (it) {
            var bit = it.key;
            if (it.only) bit += "-only";
            if (it.mine && it.key === "local") bit += "-mine";
            return bit;
          }).join(",");
        }
        function writeAvail(u, items) {
          var val = encodeAvail(items);
          u.searchParams.set("avail", val || "any");
          u.searchParams.delete("join");
        }
        function findItem(items, key) {
          for (var i = 0; i < items.length; i++) if (items[i].key === key) return items[i];
          return null;
        }
        var nextAvail = [];
        try {
          nextAvail = parseAvail(new URL(href, window.location.origin).searchParams.get("avail") || "");
        } catch (err) {}
        document.querySelectorAll(".library-avail-switch .library-avail-opt").forEach(function (el) {
          var key = el.getAttribute("data-avail") || "";
          var item = findItem(nextAvail, key);
          var on = !!item;
          var only = !!(item && item.only);
          var mine = !!(item && item.mine && key === "local");
          el.classList.toggle("is-current", on);
          el.classList.toggle("is-only", only);
          el.classList.toggle("is-mine", mine);
          var main = el.querySelector("a.library-avail-main");
          var onlyLink = el.querySelector("a.library-avail-only");
          var mineLink = el.querySelector("a.library-avail-mine");
          if (main) {
            main.classList.toggle("is-current", on);
            main.setAttribute("aria-pressed", on ? "true" : "false");
          }
          if (onlyLink) {
            onlyLink.setAttribute("aria-checked", only ? "true" : "false");
            onlyLink.removeAttribute("hidden");
          }
          if (mineLink) {
            mineLink.setAttribute("aria-checked", mine ? "true" : "false");
            mineLink.removeAttribute("hidden");
          }
          try {
            var without = nextAvail.filter(function (it) { return it.key !== key; });
            var keepMine = key === "local" && mine;
            var withOn = without.concat(key ? [{ key: key, only: false, mine: keepMine }] : []);
            var withOnly = without.concat(key ? [{ key: key, only: key !== "hunt" && key !== "local", mine: keepMine }] : []);
            var withMine = without.concat(key === "local" ? [{ key: "local", only: only, mine: !mine }] : []);
            var orderedOn = parseAvail(encodeAvail(withOn));
            var orderedOnly = parseAvail(encodeAvail(withOnly));
            var orderedMine = parseAvail(encodeAvail(withMine));
            if (main) {
              var mu = new URL(main.getAttribute("href") || "", window.location.origin);
              writeAvail(mu, on ? without : orderedOn);
              main.setAttribute("href", mu.toString());
            }
            if (onlyLink) {
              var ou = new URL(onlyLink.getAttribute("href") || "", window.location.origin);
              writeAvail(ou, only ? orderedOn : orderedOnly);
              onlyLink.setAttribute("href", ou.toString());
            }
            if (mineLink) {
              var nu = new URL(mineLink.getAttribute("href") || "", window.location.origin);
              writeAvail(nu, orderedMine);
              mineLink.setAttribute("href", nu.toString());
            }
          } catch (err) {}
        });
        var availRoot = document.querySelector(".library-avail-switch");
        var availSummary = availRoot && availRoot.querySelector("details.library-avail-menu > summary");
        if (availSummary) {
          var labels = [];
          document.querySelectorAll(".library-avail-switch .library-avail-opt.is-current").forEach(function (el) {
            var label = (el.getAttribute("data-label") || "").trim();
            if (!label) return;
            if (el.classList.contains("is-only")) label += " only";
            if (el.classList.contains("is-mine")) label += " · On my services";
            labels.push(label);
          });
          if (!labels.length) availSummary.textContent = "Viewing";
          else if (labels.length === 1) availSummary.textContent = labels[0];
          else availSummary.textContent = labels[0] + " +" + (labels.length - 1);
        }
        document.querySelectorAll(".library-sort .library-sort-opt").forEach(function (el) {
          ["href", "data-href-a", "data-href-b"].forEach(function (attr) {
            var raw = el.getAttribute(attr);
            if (!raw) return;
            try {
              var u = new URL(raw, window.location.origin);
              writeAvail(u, nextAvail);
              el.setAttribute(attr, u.toString());
            } catch (err) {}
          });
        });
        if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
        fetchLibraryListing(href);
        return;
      }
    }
    var shelf = e.target.closest ? e.target.closest(".library-shelf-switch a.library-shelf-opt, .library-shelf-switch a.library-shelf-loved") : null;
    if (shelf && !(e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button)) {
      var sortEl = document.querySelector(".library-sort");
      var liveSort = sortEl ? (sortEl.getAttribute("data-sort") || "") : "";
      var allowed = (shelf.getAttribute("data-sorts") || "").split(",");
      try {
        var next = new URL(shelf.getAttribute("href") || "", window.location.origin);
        if (liveSort && allowed.indexOf(liveSort) !== -1) next.searchParams.set("sort", liveSort);
        else next.searchParams.delete("sort");
        shelf.setAttribute("href", next.toString());
      } catch (err) {}
    }
    var a = e.target.closest ? e.target.closest("a.library-sort-opt") : null;
    var root = a && a.closest ? a.closest(".library-sort") : null;
    if (!a || !root) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button) return;
    if (root.classList.contains("is-sort-off") || a.getAttribute("aria-disabled") === "true") {
      e.preventDefault();
      return;
    }
    var pairB = a.getAttribute("data-sort-b") || "";
    var isRandom = (a.getAttribute("data-sort") || "") === "random";
    if (a.classList.contains("is-current") && !pairB && !isRandom) {
      e.preventDefault();
      return;
    }
    var ajax = root.getAttribute("data-ajax") || "";
    var nonce = root.getAttribute("data-nonce") || "";
    var href = a.getAttribute("href") || "";
    if (isRandom && a.classList.contains("is-current")) {
      try {
        var ru = new URL(href, window.location.origin);
        ru.searchParams.set("reshuffle", String(Date.now()));
        href = ru.toString();
      } catch (err) {}
    }
    if (!ajax || !nonce) {
      if (isRandom && a.classList.contains("is-current")) {
        e.preventDefault();
        window.location.href = href;
      }
      return;
    }
    e.preventDefault();
    var nextSort = a.getAttribute("data-sort") || "";
    if (a.classList.contains("is-current") && pairB) {
      nextSort = a.getAttribute("data-sort") === a.getAttribute("data-sort-a")
        ? pairB
        : (a.getAttribute("data-sort-a") || nextSort);
    } else if (a.getAttribute("data-sort-a")) {
      nextSort = a.getAttribute("data-sort-a");
    }
    root.querySelectorAll(".library-sort-opt").forEach(function (el) {
      var on = el === a;
      el.classList.toggle("is-current", on);
      if (on) el.setAttribute("aria-current", "true");
      else el.removeAttribute("aria-current");
      if (el.getAttribute("data-sort-b")) {
        paintSortPill(el, on ? nextSort : el.getAttribute("data-sort-a"), on);
      }
    });
    root.setAttribute("data-sort", nextSort);
    paintSortMenu(root);
    fetchLibraryListing(href);
  });
  window.addEventListener("popstate", function () {
    if (document.querySelector(".library-sort")) window.location.reload();
  });
  var radios = document.querySelectorAll("input[name=watch-filter]");
  var searchForm = document.getElementById("library-search-form");
  var searchInput = document.getElementById("library-search");
  // The calendar view carries no sort, watch-status or search controls; it is
  // the log calendar below that needs this script.
  var logCal = document.querySelector(".abh-log-calendar");
  if (!sortRoot && !radios.length && !searchForm && !logCal) return;
  var params = new URLSearchParams(window.location.search);
  (function initLogCalendar() {
    var cal = document.querySelector(".abh-log-calendar");
    var dataEl = document.getElementById("abh-log-cal-data");
    if (!cal || !dataEl) return;
    var items = [];
    try { items = JSON.parse(dataEl.textContent || "[]") || []; } catch (e) { items = []; }
    var calBucketSort = { undated: "recent", month: "recent", year: "recent" };
    var calSelected = {};
    var calSelectAnchor = "";
    var calSelectStamp = { t: 0, id: "" };
    var calPointerDownId = "";
    var calDrag = null;
    var calPickIso = "";
    var nowMonth = cal.getAttribute("data-now") || "";
    var maxMonth = cal.getAttribute("data-max-month") || nowMonth;
    var serverToday = cal.getAttribute("data-today") || "";
    var todayIso = serverToday;
    var month = cal.getAttribute("data-month") || nowMonth;
    var monthNames = ["January","February","March","April","May","June","July","August","September","October","November","December"];
    var monthShort = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];
    function pad(n) { return n < 10 ? "0" + n : String(n); }
    function calIsPhone() {
      return window.matchMedia && window.matchMedia("(max-width:700px)").matches;
    }
    function calDotsHtml(count) {
      count = parseInt(count, 10) || 0;
      if (count < 1) return "";
      var n = Math.min(2, count);
      var html = '<span class="abh-log-cal-dots" aria-hidden="true">';
      var i;
      for (i = 0; i < n; i++) html += '<span class="abh-log-cal-dot"></span>';
      html += "</span>";
      if (count > 2) html += '<span class="abh-log-cal-dot-more">+' + (count - 2) + "</span>";
      return html;
    }
    function calAgendaDateLabel(iso, scheduled) {
      var p = String(iso || "").split("-");
      if (p.length !== 3) return iso;
      var y = parseInt(p[0], 10);
      var m = parseInt(p[1], 10);
      var d = parseInt(p[2], 10);
      var dt = new Date(y, m - 1, d);
      var wd = ["SUN", "MON", "TUE", "WED", "THU", "FRI", "SAT"][dt.getDay()] || "";
      var mon = (monthShort[m - 1] || "").toUpperCase();
      var label = wd + ". " + mon + " " + d;
      return scheduled ? ("SCHEDULED: " + label) : label;
    }
    function calSyncPickedDay() {
      if (calPickIso && calPickIso.slice(0, 7) === month) return;
      if (todayIso && todayIso.slice(0, 7) === month) calPickIso = todayIso;
      else calPickIso = "";
    }
    function calPaintPickedDay() {
      cal.querySelectorAll(".abh-log-cal-day[data-date]").forEach(function (day) {
        day.classList.toggle("is-picked", (day.getAttribute("data-date") || "") === calPickIso);
      });
    }
    function calPaintAgenda() {
      var box = cal.querySelector(".abh-log-cal-agenda");
      if (!box) return;
      if (!calIsPhone() || !calPickIso || calPickIso.slice(0, 7) !== month) {
        box.hidden = true;
        box.innerHTML = "";
        return;
      }
      var rows = items.filter(function (row) {
        return String(row.watched_at || "") === calPickIso;
      });
      var scheduled = rows.some(function (row) {
        return row && (parseInt(row.scheduled, 10) || (todayIso && calPickIso > todayIso));
      });
      var html = '<div class="abh-log-cal-agenda-head">' + calEscAttr(calAgendaDateLabel(calPickIso, scheduled)) + "</div>";
      if (!rows.length) {
        html += '<p class="abh-log-cal-agenda-empty">' + (todayIso && calPickIso < todayIso ? "No films watched" : "No films scheduled") + "</p>";
      } else {
        html += '<div class="abh-log-cal-agenda-list">' + calChips(rows) + "</div>";
      }
      box.innerHTML = html;
      box.hidden = false;
    }
    function calSelectionKind() {
      var ids = calSelectedIds();
      if (!ids.length) return "";
      var at = calRowWatchedAt(ids[0]);
      if (at === "") return "undated";
      if (/^\d{4}-\d{2}-\d{2}$/.test(at)) return "day";
      if (/^\d{4}-\d{2}$/.test(at)) return "month";
      if (/^\d{4}$/.test(at)) return "year";
      return "";
    }
    function calDestPhrase(year) {
      year = String(year || "");
      if (!year) return "No watch date";
      if (/^\d{4}-\d{2}-\d{2}$/.test(year)) {
        var p = year.split("-");
        return (monthShort[parseInt(p[1], 10) - 1] || "") + " " + parseInt(p[2], 10);
      }
      if (/^\d{4}-\d{2}$/.test(year)) {
        var label = calMonthFieldLabel(year);
        return label.replace(/^Sometime in /, "Sometime in ");
      }
      if (/^\d{4}$/.test(year)) return "Sometime in " + year;
      return year;
    }
    function calToast(msg) {
      if (!calIsPhone() || !msg) return;
      document.querySelectorAll(".abh-log-cal-toast").forEach(function (el) {
        if (el.parentNode) el.parentNode.removeChild(el);
      });
      var el = document.createElement("div");
      el.className = "abh-log-cal-toast";
      el.textContent = msg;
      document.body.appendChild(el);
      window.setTimeout(function () {
        if (el.parentNode) el.parentNode.removeChild(el);
      }, 2100);
    }
    function calPaintAssignBar() {
      var bar = cal.querySelector(".abh-log-cal-assign");
      if (!bar) return;
      var ids = calSelectedIds();
      var on = calIsPhone() && ids.length > 0;
      bar.hidden = !on;
      document.body.classList.toggle("abh-cal-has-bar", on);
      if (!on) return;
      var kind = calSelectionKind();
      var count = bar.querySelector(".abh-log-cal-assign-count");
      var label = bar.querySelector(".abh-log-cal-assign-label");
      if (count) count.textContent = String(ids.length);
      if (label) {
        var rest = label.childNodes[label.childNodes.length - 1];
        if (rest && rest.nodeType === 3) rest.textContent = ids.length === 1 ? " film selected" : " films selected";
      }
      function show(sel, vis) {
        var btn = bar.querySelector(sel);
        if (btn) btn.hidden = !vis;
      }
      show(".abh-log-cal-assign-today", kind === "undated" || kind === "month" || kind === "year");
      show(".abh-log-cal-assign-date", kind === "undated" || kind === "month" || kind === "year");
      show(".abh-log-cal-assign-month", kind === "undated" || kind === "year");
      show(".abh-log-cal-assign-year", kind === "undated");
      show(".abh-log-cal-assign-reschedule", kind === "day");
      show(".abh-log-cal-assign-remove", kind === "month" || kind === "year");
      show(".abh-log-cal-assign-undate", kind === "day");
      bar.querySelectorAll(".abh-log-cal-assign-btns button").forEach(function (btn) {
        btn.classList.toggle("is-gold", false);
      });
      var goldSel = kind === "day" ? ".abh-log-cal-assign-reschedule" : ".abh-log-cal-assign-today";
      var goldBtn = bar.querySelector(goldSel);
      if (goldBtn && !goldBtn.hidden) goldBtn.classList.add("is-gold");
    }
    function calAssignSelectedToThisYear() {
      var yk = String(month || "").slice(0, 4);
      var ids = [];
      var fromAt = "";
      calSelectedIds().forEach(function (id) {
        var at = calRowWatchedAt(id);
        if (!calCanDropOnYear(at, yk)) return;
        if (!ids.length) fromAt = at;
        if (at === fromAt) ids.push(id);
      });
      if (!ids.length) return false;
      return !!calAssignIdsToYear(ids, yk, fromAt);
    }
    function calUndateSelected() {
      var ids = calSelectedIds().filter(function (id) {
        return calRowWatchedAt(id) !== "";
      });
      if (!ids.length) return false;
      if (!calUndateConfirm(ids, calUndateFromLabel(ids))) return false;
      ids.forEach(function (id) {
        var from = calRowWatchedAt(id);
        calStampYear(id, "", true, from);
        delete calSelected[id];
        calSaveYear(id, "", from);
      });
      render();
      if (calIsPhone()) calToast((ids.length === 1 ? "1 film" : ids.length + " films") + " → No watch date");
      return true;
    }
    function calPickDay(iso, scroll) {
      iso = String(iso || "");
      if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return;
      calPickIso = iso;
      calPaintPickedDay();
      calPaintAgenda();
      calEnsureHandles();
      calPaintSelected();
      if (scroll) {
        var box = cal.querySelector(".abh-log-cal-agenda");
        if (box && box.scrollIntoView) box.scrollIntoView({ block: "nearest" });
      }
    }
    function calCanAssignIso(from, iso) {
      from = calNormAt(from);
      iso = String(iso || "");
      if (!/^\d{4}-\d{2}-\d{2}$/.test(iso) || iso === from) return false;
      if (maxMonth && iso.slice(0, 7) > maxMonth) return false;
      if (/^\d{4}-\d{2}-\d{2}$/.test(from)) return iso.slice(0, 7) === from.slice(0, 7);
      if (/^\d{4}-\d{2}$/.test(from) || /^\d{4}$/.test(from) || from === "") return true;
      return false;
    }
    function calAssignSelectedToIso(iso) {
      iso = String(iso || "");
      var pickIds = [];
      var fromAt = "";
      calSelectedIds().forEach(function (id) {
        var at = calRowWatchedAt(id);
        if (!calCanAssignIso(at, iso)) return;
        if (!pickIds.length) fromAt = at;
        if (at === fromAt) pickIds.push(id);
      });
      if (!pickIds.length) return false;
      if (!calDayMoveConfirm(pickIds, iso)) return false;
      calPickIso = iso;
      calStampYears(pickIds, iso, fromAt);
      pickIds.forEach(function (id) { calSaveYear(id, iso, fromAt); });
      if (iso.slice(0, 7) !== month) setMonth(iso.slice(0, 7));
      return true;
    }
    function calAssignSelectedToThisMonth() {
      var ym = String(month || "");
      var ids = [];
      var fromAt = "";
      calSelectedIds().forEach(function (id) {
        var at = calRowWatchedAt(id);
        if (!calCanDropOnMonth(at, ym)) return;
        if (!ids.length) fromAt = at;
        if (at === fromAt) ids.push(id);
      });
      if (!ids.length) return false;
      return !!calAssignIdsToMonth(ids, ym, fromAt, false);
    }
    function calPromptPickDate() {
      var inp = document.createElement("input");
      inp.type = "date";
      inp.value = calPickIso || todayIso || "";
      if (maxMonth) {
        var last = new Date(parseInt(maxMonth.slice(0, 4), 10), parseInt(maxMonth.slice(5, 7), 10), 0);
        inp.max = last.getFullYear() + "-" + pad(last.getMonth() + 1) + "-" + pad(last.getDate());
      }
      inp.setAttribute("aria-label", "Pick date");
      inp.style.cssText = "position:fixed;left:12px;top:12px;opacity:0;width:1px;height:1px;";
      document.body.appendChild(inp);
      inp.addEventListener("change", function () {
        var iso = inp.value;
        if (inp.parentNode) inp.parentNode.removeChild(inp);
        if (iso) calAssignSelectedToIso(iso);
      });
      try {
        if (typeof inp.showPicker === "function") inp.showPicker();
        else inp.click();
      } catch (err) {
        inp.click();
      }
    }
    function calViewerToday() {
      var d = new Date();
      return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
    }
    function calRememberTimezone() {
      try {
        var tz = Intl.DateTimeFormat().resolvedOptions().timeZone || "";
        if (!tz) return;
        document.cookie = "abh_tz=" + encodeURIComponent(tz) + ";path=/;max-age=31536000;samesite=lax";
      } catch (err) {}
    }
    function calShowPastSchedules() {
      try {
        return new URLSearchParams(window.location.search).get("past") === "1";
      } catch (err) {
        return false;
      }
    }
    function calCreatedDay(row) {
      return String((row && (row.viewing_created_at || row.created_at)) || "").slice(0, 10);
    }
    function calIsExpiredSchedule(row) {
      var date = row && row.watched_at ? String(row.watched_at) : "";
      if (!/^\d{4}-\d{2}-\d{2}$/.test(date) || !todayIso || date >= todayIso) return false;
      var created = calCreatedDay(row);
      if (!/^\d{4}-\d{2}-\d{2}$/.test(created)) return false;
      return created < date;
    }
    calRememberTimezone();
    todayIso = calViewerToday();
    nowMonth = todayIso.slice(0, 7) || nowMonth;
    cal.setAttribute("data-today", todayIso);
    cal.setAttribute("data-now", nowMonth);
    function shiftMonth(ym, delta) {
      var p = (ym || "").split("-");
      var y = parseInt(p[0], 10);
      var m = parseInt(p[1], 10) + delta;
      if (!y || !m) return ym;
      while (m < 1) { m += 12; y -= 1; }
      while (m > 12) { m -= 12; y += 1; }
      return y + "-" + pad(m);
    }
    function monthUrl(ym) {
      var next = new URLSearchParams(window.location.search);
      next.set("view", "viewings");
      next.set("month", ym);
      return window.location.pathname + "?" + next.toString();
    }
    function replaceUrl(ym) {
      var next = new URLSearchParams(window.location.search);
      next.set("view", "viewings");
      next.set("month", ym);
      history.replaceState(null, "", window.location.pathname + "?" + next.toString());
    }
    function calTitleKey(row) {
      var t = String(row && row.title ? row.title : "").trim();
      var low = t.toLowerCase();
      if (low.indexOf("the ") === 0) t = t.slice(4);
      else if (low.indexOf("an ") === 0) t = t.slice(3);
      else if (low.indexOf("a ") === 0) t = t.slice(2);
      return t.trim().toLowerCase();
    }
    function calSortTitleRows(rows) {
      return rows.slice().sort(function (a, b) {
        var c = calTitleKey(a).localeCompare(calTitleKey(b), undefined, { sensitivity: "base" });
        if (c) return c;
        return String((a && a.year) || "").localeCompare(String((b && b.year) || ""));
      });
    }
    function calAddedKey(row) {
      var updated = String(row && row.updated_at ? row.updated_at : "");
      var added = String(row && row.created_at ? row.created_at : "");
      return updated || added || "";
    }
    function calBucketSortKey(kind) {
      kind = kind === "month" || kind === "year" ? kind : "undated";
      return calBucketSort[kind] || "recent";
    }
    function calSortUndatedRows(rows, kind) {
      var sort = calBucketSortKey(kind);
      if (sort === "alpha" || sort === "alpha-za") {
        var titled = calSortTitleRows(rows);
        return sort === "alpha-za" ? titled.reverse() : titled;
      }
      var newestFirst = sort !== "recent-up";
      return rows.slice().sort(function (a, b) {
        var cmp = calAddedKey(b).localeCompare(calAddedKey(a));
        if (!newestFirst) cmp = -cmp;
        if (cmp) return cmp;
        var idb = parseInt(b && b.library_id, 10) || 0;
        var ida = parseInt(a && a.library_id, 10) || 0;
        if (idb !== ida) return newestFirst ? (idb - ida) : (ida - idb);
        var titledCmp = calTitleKey(a).localeCompare(calTitleKey(b), undefined, { sensitivity: "base" });
        return newestFirst ? titledCmp : -titledCmp;
      });
    }
    function calChips(rows, mode) {
      var sorted = (mode === "undated" || mode === "month" || mode === "year" || mode === "loose")
        ? calSortUndatedRows(rows, mode === "loose" ? "month" : mode)
        : calSortTitleRows(rows);
      return sorted.map(function (row) { return row && row.chip ? row.chip : ""; }).join("");
    }
    function setMonth(ym) {
      if (!/^\d{4}-\d{2}$/.test(ym)) return;
      if (maxMonth && ym > maxMonth) ym = maxMonth;
      month = ym;
      // The re-render replaces the cells the popup was anchored to.
      calHidePop();
      var sx = window.scrollX || 0;
      var sy = window.scrollY || 0;
      render();
      // Rebuilding extras (year buckets, the undated cloud) must not yank the
      // page down; the month arrows sit above the grid so a jump would hide them.
      if (window.scrollTo) window.scrollTo(sx, sy);
    }
    function render() {
      var parts = month.split("-");
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10);
      var daysIn = new Date(y, m, 0).getDate();
      var lead = new Date(y, m - 1, 1).getDay();
      var heading = monthNames[m - 1] + " " + y;
      var prev = shiftMonth(month, -1);
      var next = shiftMonth(month, 1);
      var monthFullEl = document.querySelector(".abh-log-cal-month-full");
      var monthShortEl = document.querySelector(".abh-log-cal-month-short");
      var yearSel = document.getElementById("abh-log-cal-year");
      var daysEl = cal.querySelector(".abh-log-cal-days");
      var extras = cal.querySelector(".abh-log-cal-extras");
      var prevA = document.querySelector(".abh-log-cal-prev");
      var nextA = document.querySelector(".abh-log-cal-next");
      var todayA = document.querySelector(".abh-log-cal-today");
      if (monthFullEl) monthFullEl.textContent = monthNames[m - 1];
      if (monthShortEl) monthShortEl.textContent = monthShort[m - 1];
      var monthSel = document.getElementById("abh-log-cal-month");
      if (monthSel) {
        var maxM = 12;
        if (String(y) === String(maxMonth || "").slice(0, 4)) {
          maxM = parseInt(String(maxMonth).slice(5, 7), 10) || 12;
        }
        var html = "";
        var mi;
        for (mi = 1; mi <= maxM; mi++) {
          html += '<option value="' + pad(mi) + '"' + (mi === m ? " selected" : "") + ">" + monthNames[mi - 1] + "</option>";
        }
        monthSel.innerHTML = html;
        monthSel.value = pad(m);
      }
      var monthHidden = document.querySelector(".abh-log-cal-year-form input[name=\"month\"]");
      if (monthHidden) monthHidden.value = month;
      if (yearSel) {
        var wantYear = String(y);
        var hasYear = false;
        var yi;
        for (yi = 0; yi < yearSel.options.length; yi++) {
          if (yearSel.options[yi].value === wantYear) {
            hasYear = true;
            break;
          }
        }
        if (!hasYear) {
          var yearOpt = document.createElement("option");
          yearOpt.value = wantYear;
          yearOpt.textContent = wantYear;
          var placed = false;
          for (yi = 0; yi < yearSel.options.length; yi++) {
            if (parseInt(yearSel.options[yi].value, 10) < y) {
              yearSel.insertBefore(yearOpt, yearSel.options[yi]);
              placed = true;
              break;
            }
          }
          if (!placed) yearSel.appendChild(yearOpt);
        }
        yearSel.value = wantYear;
        yearSel.setAttribute("data-month", pad(m));
        var yearFace = document.querySelector(".abh-log-cal-year-face");
        if (yearFace) yearFace.textContent = wantYear;
      }
      cal.setAttribute("data-month", month);
      if (daysEl) daysEl.setAttribute("aria-label", heading);
      if (prevA) prevA.href = monthUrl(prev);
      if (nextA) {
        nextA.href = monthUrl(next);
        if (next <= maxMonth) nextA.classList.remove("is-disabled");
        else nextA.classList.add("is-disabled");
      }
      if (todayA) {
        todayA.href = monthUrl(nowMonth);
        if (month === nowMonth) todayA.classList.add("is-current");
        else todayA.classList.remove("is-current");
      }
      var byDay = {};
      var monthOnly = [];
      var years = {};
      var undated = [];
      var yearStr = String(y);
      items.forEach(function (row) {
        var date = row && row.watched_at ? String(row.watched_at) : "";
        var chip = row && row.chip ? row.chip : "";
        if (/^\d{4}-\d{2}-\d{2}$/.test(date)) {
          if (date.slice(0, 7) !== month) return;
          if (calIsExpiredSchedule(row) && !calShowPastSchedules()) return;
          var day = date.slice(8, 10);
          if (!byDay[day]) byDay[day] = [];
          byDay[day].push(chip);
        } else if (/^\d{4}-\d{2}$/.test(date)) {
          if (date === month) monthOnly.push(row);
        } else if (/^\d{4}$/.test(date)) {
          if (date !== yearStr) return;
          if (!years[date]) years[date] = [];
          years[date].push(row);
        } else if (date === "") {
          var lid = row && row.library_id ? String(row.library_id) : "";
          if (lid && undated.some(function (other) { return String(other.library_id || "") === lid; })) return;
          undated.push(row);
        }
      });
      if (daysEl) {
        var html = "";
        var i, d, key, iso, cls, chips, cell;
        for (i = 0; i < lead; i++) html += '<div class="abh-log-cal-day is-pad"></div>';
        for (d = 1; d <= daysIn; d++) {
          key = pad(d);
          iso = month + "-" + key;
          cls = "abh-log-cal-day";
          if (iso === todayIso) cls += " is-today";
          chips = byDay[key] || [];
          if (chips.length) cls += " is-filled";
          // A day with films shows its first film and a More… opener for the
          // rest, matching the server pass so the cell survives a client-side
          // month change.
          cell = '<span class="abh-log-cal-num">' + d + "</span>" + calDotsHtml(chips.length);
          if (chips.length) {
            cell += chips[0];
            if (chips.length > 1) cell += calMoreHtml(chips.length, iso);
          }
          html += '<div class="' + cls + '" data-date="' + iso + '" data-count="' + chips.length + '">' + cell + "</div>";
        }
        daysEl.innerHTML = html;
      }
      calSyncMonthCard(monthOnly);
      if (extras) {
        var ex = "";
        var openYear = String(month || "").slice(0, 4);
        if (!years[openYear]) years[openYear] = [];
        ex += calOpenMonthHtml(monthOnly);
        ex += calOpenYearHtml(years[openYear] || []);
        if (undated.length) ex += calUndatedHtml(calChips(undated, "undated"), undated.length);
        extras.innerHTML = ex;
      }
      calSyncPickedDay();
      calPaintPickedDay();
      calPaintAgenda();
      calEnsureHandles();
      calPaintSelected();
      calPaintAssignBar();
      calSyncSummary();
      calSyncNotch();
      replaceUrl(month);
    }
    function calSyncNotch() {
      var card = cal.querySelector(".abh-log-cal-card");
      var core = document.querySelector(".abh-library-loop-head-cal .abh-log-cal-nav-core");
      if (!card || !core) return;
      if (window.matchMedia && window.matchMedia("(max-width:720px)").matches) {
        card.style.removeProperty("--abh-cal-notch-start");
        card.style.removeProperty("--abh-cal-notch-end");
        return;
      }
      var cardBox = card.getBoundingClientRect();
      var coreBox = core.getBoundingClientRect();
      if (!cardBox.width) return;
      var pad = 14;
      var start = Math.max(0, coreBox.left - cardBox.left - pad);
      var end = Math.min(cardBox.width, coreBox.right - cardBox.left + pad);
      if (!(end - start > 64)) return;
      card.style.setProperty("--abh-cal-notch-start", Math.round(start) + "px");
      card.style.setProperty("--abh-cal-notch-end", Math.round(end) + "px");
    }
    function calSyncSummary() {
      var past = document.querySelector(".abh-log-cal-filter");
      if (past && past.href) {
        try {
          var url = new URL(past.getAttribute("href"), window.location.href);
          url.searchParams.set("month", month);
          past.setAttribute("href", url.pathname + "?" + url.searchParams.toString());
        } catch (err) {}
      }
    }
    // A day cell only has room for one film, so the cell shows its first film
    // and a More… opener for the films it hides. The opener is the only way in
    // (no hover), so the popup stays put until it is dismissed. It lives on
    // <body>, outside the grid, so the calendar's overflow:hidden never clips
    // it and the film links stay free to navigate.
    var popCell = null;
    var popEl = null;
    function calPrettyDate(iso) {
      var p = String(iso).split("-");
      if (p.length !== 3) return iso;
      var dt = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
      try {
        return dt.toLocaleDateString(undefined, { weekday: "long", month: "long", day: "numeric" });
      } catch (e) {
        return iso;
      }
    }
    function calEscAttr(value) {
      return String(value)
        .replace(/&/g, "&amp;")
        .replace(/"/g, "&quot;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;");
    }
    function calMoreHtml(count, iso) {
      var extra = count - 1;
      var label = "Show " + extra + " more film" + (extra === 1 ? "" : "s") + " watched on " + calPrettyDate(iso);
      return '<button type="button" class="abh-log-cal-more" aria-haspopup="dialog" aria-expanded="false" aria-label="' +
        calEscAttr(label) + '">+' + extra + '</button>';
    }
    function calDayChips(iso) {
      var out = [];
      items.forEach(function (row) {
        if (row && String(row.watched_at || "") === iso && row.chip) out.push(row.chip);
      });
      return out;
    }
    function calEnsurePop() {
      if (popEl && document.body.contains(popEl)) return popEl;
      popEl = document.createElement("div");
      popEl.id = "abh-log-cal-pop";
      popEl.className = "abh-log-cal-pop";
      popEl.setAttribute("role", "dialog");
      popEl.setAttribute("aria-label", "More films watched on this day");
      document.body.appendChild(popEl);
      return popEl;
    }
    function calPageBox() {
      var wrap = (document.querySelector(".abh-library-wrap") || cal).getBoundingClientRect();
      var edge = 10;
      return {
        left: Math.max(edge, wrap.left + 8),
        right: Math.min(window.innerWidth - edge, wrap.right - 8),
        top: Math.max(edge, wrap.top + 8),
        bottom: Math.min(window.innerHeight - edge, wrap.bottom - 8)
      };
    }
    function calPositionPop(cell) {
      var pop = popEl;
      if (!pop) return;
      var overlap = 2;
      var r = cell.getBoundingClientRect();
      var box = calPageBox();
      pop.style.maxWidth = "";
      pop.style.maxHeight = "";
      pop.style.left = "0px";
      pop.style.top = "0px";
      var availW = Math.max(140, box.right - box.left);
      pop.style.maxWidth = availW + "px";
      var w = pop.offsetWidth;
      var h = pop.offsetHeight;
      var left = r.right - w;
      if (left < box.left) left = box.left;
      if (left + w > box.right) left = box.right - w;
      if (left < box.left) left = box.left;
      var below = box.bottom - (r.bottom - overlap);
      var above = (r.top + overlap) - box.top;
      var top;
      if (below >= Math.min(h, 140) || below >= above) {
        top = r.bottom - overlap;
        pop.style.maxHeight = Math.max(96, below) + "px";
      } else {
        pop.style.maxHeight = Math.max(96, above) + "px";
        h = pop.offsetHeight;
        top = r.top - h + overlap;
        if (top < box.top) top = box.top;
      }
      pop.style.left = Math.round(left) + "px";
      pop.style.top = Math.round(top) + "px";
    }
    function calSetExpanded(cell, on) {
      var btn = cell ? cell.querySelector("button.abh-log-cal-more") : null;
      if (btn) btn.setAttribute("aria-expanded", on ? "true" : "false");
    }
    function calPopOpen() {
      return !!(popEl && popEl.classList.contains("is-open"));
    }
    var calPopFromHover = false;
    function calShowPop(cell, fromHover) {
      if (!cell) return;
      var iso = cell.getAttribute("data-date") || "";
      var chips = calDayChips(iso);
      // The cell already shows the first film, so there is nothing to reveal
      // unless the day has more than one.
      if (chips.length < 2) return;
      var pop = calEnsurePop();
      calBindPopHover(pop);
      pop.innerHTML = '<p class="abh-log-cal-pop-head">' + calPrettyDate(iso) + '</p>' +
        '<div class="abh-log-cal-pop-list">' + chips.join("") + '</div>';
      pop.querySelectorAll(".abh-log-cal-item[data-entry-id]").forEach(function (el) {
        calEnsureHandle(el, "Move to another day this month");
        calStripDateClear(el);
      });
      pop.classList.add("is-open");
      calSetExpanded(popCell, false);
      popCell = cell;
      calPopFromHover = !!fromHover;
      calPositionPop(cell);
      calSetExpanded(cell, true);
    }
    function calHidePop() {
      calCancelPopHide();
      if (popEl) popEl.classList.remove("is-open");
      calSetExpanded(popCell, false);
      popCell = null;
      calPopFromHover = false;
    }
    var calPopHideTimer = 0;
    function calCancelPopHide() {
      if (calPopHideTimer) {
        clearTimeout(calPopHideTimer);
        calPopHideTimer = 0;
      }
    }
    function calSchedulePopHide() {
      calCancelPopHide();
      calPopHideTimer = setTimeout(function () {
        calPopHideTimer = 0;
        calHidePop();
      }, 180);
    }
    function calFineHover() {
      if (calIsPhone()) return false;
      try {
        return !window.matchMedia || window.matchMedia("(hover: hover) and (pointer: fine)").matches;
      } catch (err) {
        return true;
      }
    }
    function calDayHasMore(cell) {
      return !!(cell && cell.querySelector && cell.querySelector("button.abh-log-cal-more"));
    }
    function calBindPopHover(pop) {
      if (!pop || pop.getAttribute("data-cal-hover") === "1") return;
      pop.setAttribute("data-cal-hover", "1");
      pop.addEventListener("pointerenter", function () {
        if (calFineHover()) calCancelPopHide();
      });
      pop.addEventListener("pointerleave", function (event) {
        if (!calFineHover() || !calPopOpen()) return;
        var next = event.relatedTarget;
        if (next && popCell && popCell.contains(next)) {
          calCancelPopHide();
          return;
        }
        calSchedulePopHide();
      });
    }
    var calDragJustMoved = false;
    function calMonthFieldLabel(ym) {
      ym = String(ym || month || "");
      var parts = ym.split("-");
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10);
      var name = monthNames[m - 1] || "";
      return name && y ? ("Sometime in " + name + ", " + y) : "Sometime this month";
    }
    function calMonthFieldHtml(ym) {
      ym = String(ym || month || "");
      var parts = ym.split("-");
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10);
      var name = monthNames[m - 1] || "";
      var abbr = monthShort[m - 1] || "";
      if (!name || !y) return "Sometime this month";
      return "Sometime in <span class=\"abh-log-cal-month-long\">" + name + "</span><span class=\"abh-log-cal-month-abbr\">" + abbr + "</span>, " + y;
    }
    function calCanDropOnMonth(from, ym) {
      from = calNormAt(from);
      ym = String(ym || "");
      if (!/^\d{4}-\d{2}$/.test(ym) || ym === from) return false;
      if (maxMonth && ym > maxMonth) return false;
      if (/^\d{4}-\d{2}-\d{2}$/.test(from)) return from.slice(0, 7) === ym;
      if (/^\d{4}-\d{2}$/.test(from) || /^\d{4}$/.test(from) || from === "") return true;
      return false;
    }
    function calAssignSelectedToMonthBucket(bucket) {
      if (!bucket || !cal.contains(bucket)) return false;
      var ym = bucket.getAttribute("data-month") || month || "";
      var monthIds = [];
      var monthFrom = "";
      calSelectedIds().forEach(function (id) {
        var at = calRowWatchedAt(id);
        if (!calCanDropOnMonth(at, ym)) return;
        if (!monthIds.length) monthFrom = at;
        if (at === monthFrom) monthIds.push(id);
      });
      if (!monthIds.length) return false;
      return !!calAssignIdsToMonth(monthIds, ym, monthFrom, false);
    }
    function calMonthAssignFromEvent(event) {
      if (!event || !event.target || typeof event.target.closest !== "function") return false;
      if (calDrag) return false;
      var monthHit = event.target.closest(".abh-log-cal-month-drop")
        || event.target.closest(".abh-log-cal-month-field")
        || event.target.closest('.abh-log-cal-bucket[data-kind="month"].is-cal-assign');
      if (!monthHit || !cal.contains(monthHit)) return false;
      var monthBucketHit = monthHit.closest('.abh-log-cal-bucket[data-kind="month"]');
      var monthClickBlocked = event.target.closest(".abh-log-cal-item")
        || event.target.closest(".abh-log-cal-undate")
        || event.target.closest(".abh-log-cal-handle")
        || event.target.closest(".abh-log-cal-check");
      if (!monthBucketHit || monthClickBlocked) return false;
      if (!calAssignSelectedToMonthBucket(monthBucketHit)) return false;
      event.preventDefault();
      return true;
    }
    function calAssignSelectedToYearBucket(bucket) {
      if (!bucket || !cal.contains(bucket)) return false;
      var yk = bucket.getAttribute("data-year") || "";
      var yearIds = [];
      var yearFrom = "";
      calSelectedIds().forEach(function (id) {
        var at = calRowWatchedAt(id);
        if (!calCanDropOnYear(at, yk)) return;
        if (!yearIds.length) yearFrom = at;
        if (at === yearFrom) yearIds.push(id);
      });
      if (!yearIds.length) return false;
      return !!calAssignIdsToYear(yearIds, yk, yearFrom);
    }
    function calUndatedAssignFromEvent(event) {
      if (!event || !event.target || typeof event.target.closest !== "function") return false;
      if (calDrag) return false;
      var bucket = event.target.closest('.abh-log-cal-bucket[data-kind="undated"]');
      if (!bucket || !cal.contains(bucket) || !bucket.classList.contains("is-cal-assign")) return false;
      if (event.target.closest(".abh-log-cal-item") || event.target.closest(".abh-log-cal-undated-sort")) return false;
      if (!calUndateSelected()) return false;
      event.preventDefault();
      return true;
    }
    function calYearAssignFromEvent(event) {
      if (!event || !event.target || typeof event.target.closest !== "function") return false;
      if (calDrag) return false;
      var yearHit = event.target.closest(".abh-log-cal-year-drop")
        || event.target.closest(".abh-log-cal-year-field")
        || event.target.closest('.abh-log-cal-bucket[data-kind="year"].is-cal-assign');
      if (!yearHit || !cal.contains(yearHit)) return false;
      var yearBucketHit = yearHit.closest('.abh-log-cal-bucket[data-kind="year"]');
      var yearClickBlocked = event.target.closest(".abh-log-cal-item")
        || event.target.closest(".abh-log-cal-undate")
        || event.target.closest(".abh-log-cal-handle")
        || event.target.closest(".abh-log-cal-check");
      if (!yearBucketHit || yearClickBlocked) return false;
      if (!calAssignSelectedToYearBucket(yearBucketHit)) return false;
      event.preventDefault();
      return true;
    }
    cal.addEventListener("click", function (event) {
      if (calDragJustMoved) {
        calDragJustMoved = false;
        if (typeof event.target.closest === "function" && event.target.closest(".abh-log-cal-day")) {
          event.preventDefault();
          return;
        }
      }
      var assignToday = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-today")
        : null;
      if (assignToday && cal.contains(assignToday)) {
        event.preventDefault();
        calAssignSelectedToIso(todayIso);
        return;
      }
      var assignDate = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-date")
        : null;
      if (assignDate && cal.contains(assignDate)) {
        event.preventDefault();
        calPromptPickDate();
        return;
      }
      var assignMonth = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-month")
        : null;
      if (assignMonth && cal.contains(assignMonth)) {
        event.preventDefault();
        calAssignSelectedToThisMonth();
        return;
      }
      var assignYear = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-year")
        : null;
      if (assignYear && cal.contains(assignYear)) {
        event.preventDefault();
        calAssignSelectedToThisYear();
        return;
      }
      var assignReschedule = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-reschedule")
        : null;
      if (assignReschedule && cal.contains(assignReschedule)) {
        event.preventDefault();
        calPromptPickDate();
        return;
      }
      var assignRemove = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-remove")
        : null;
      if (assignRemove && cal.contains(assignRemove)) {
        event.preventDefault();
        calUndateSelected();
        return;
      }
      var assignUndate = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-assign-undate")
        : null;
      if (assignUndate && cal.contains(assignUndate)) {
        event.preventDefault();
        calUndateSelected();
        return;
      }
      if (calMonthAssignFromEvent(event)) return;
      if (calYearAssignFromEvent(event)) return;
      if (calUndatedAssignFromEvent(event)) return;
      var sortOpt = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-undated-sort-opt")
        : null;
      if (sortOpt && cal.contains(sortOpt)) {
        event.preventDefault();
        if (sortOpt.disabled || (sortOpt.closest && sortOpt.closest(".abh-log-cal-undated-sort.is-sort-off"))) return;
        var sortBucket = sortOpt.closest(".abh-log-cal-bucket");
        var sortKind = sortBucket ? (sortBucket.getAttribute("data-kind") || "undated") : "undated";
        if (sortKind !== "month" && sortKind !== "year") sortKind = "undated";
        var nextSort = sortOpt.getAttribute("data-sort") || "alpha";
        if (sortOpt.classList.contains("is-current")) {
          var sortA = sortOpt.getAttribute("data-sort-a") || nextSort;
          var sortB = sortOpt.getAttribute("data-sort-b") || "";
          if (sortB) nextSort = calBucketSortKey(sortKind) === sortA ? sortB : sortA;
        } else {
          nextSort = sortOpt.getAttribute("data-sort-a") || nextSort;
        }
        calSetUndatedSort(sortKind, nextSort);
        return;
      }
      var yearClear = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-year-clear")
        : null;
      if (yearClear && (cal.contains(yearClear) || (popEl && popEl.contains(yearClear)))) {
        event.preventDefault();
        var clearItem = yearClear.closest(".abh-log-cal-item[data-entry-id]");
        if (clearItem) calRemoveDate(clearItem);
        return;
      }
      var chipPick = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-item[data-entry-id]")
        : null;
      if (chipPick && cal.contains(chipPick) && chipPick.getAttribute("data-cal-dragged") !== "1") {
        var inList = chipPick.closest('.abh-log-cal-bucket[data-kind="undated"]')
          || chipPick.closest('.abh-log-cal-bucket[data-kind="year"]')
          || chipPick.closest('.abh-log-cal-bucket[data-kind="month"]')
          || chipPick.closest(".abh-log-cal-agenda")
          || chipPick.closest(".abh-log-cal-day");
        if (inList && cal.contains(inList) && calClickChip(event, chipPick)) return;
      }
      var undateBtn = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-undate")
        : null;
      if (undateBtn && cal.contains(undateBtn)) {
        event.preventDefault();
        if (undateBtn.disabled) return;
        calUndateBucket(undateBtn.closest(".abh-log-cal-bucket"));
        return;
      }
      var dayPick = typeof event.target.closest === "function"
        ? event.target.closest(".abh-log-cal-day[data-date]")
        : null;
      if (dayPick && cal.contains(dayPick) && !dayPick.classList.contains("is-pad")) {
        var dayBlocked = event.target.closest(".abh-log-cal-item")
          || event.target.closest("a")
          || event.target.closest("button.abh-log-cal-more")
          || event.target.closest(".abh-log-cal-year-clear")
          || event.target.closest(".abh-log-cal-handle")
          || event.target.closest(".abh-log-cal-check");
        if (!dayBlocked) {
          var iso = dayPick.getAttribute("data-date") || "";
          var pickIds = [];
          var fromAt = "";
          calSelectedIds().forEach(function (id) {
            var at = calRowWatchedAt(id);
            if (!calCanDropOnDay(at, iso)) return;
            if (!pickIds.length) fromAt = at;
            if (at === fromAt) pickIds.push(id);
          });
          if (pickIds.length) {
            event.preventDefault();
            calAssignIdsToDay(pickIds, iso, fromAt);
            return;
          }
          if (calIsPhone()) {
            event.preventDefault();
            calPickDay(iso, true);
            return;
          }
        }
      }
      var yearPick = typeof event.target.closest === "function"
        ? event.target.closest('.abh-log-cal-bucket[data-kind="year"]')
        : null;
      if (yearPick && cal.contains(yearPick)) {
        var yearBlocked = event.target.closest(".abh-log-cal-item")
          || event.target.closest(".abh-log-cal-bucket-tools")
          || event.target.closest(".abh-log-cal-handle")
          || event.target.closest(".abh-log-cal-check");
        if (!yearBlocked) {
          var yk = yearPick.getAttribute("data-year") || "";
          var yearIds = [];
          var yearFrom = "";
          calSelectedIds().forEach(function (id) {
            var at = calRowWatchedAt(id);
            if (!calCanDropOnYear(at, yk)) return;
            if (!yearIds.length) yearFrom = at;
            if (at === yearFrom) yearIds.push(id);
          });
          if (yearIds.length) {
            event.preventDefault();
            calAssignIdsToYear(yearIds, yk, yearFrom);
            return;
          }
        }
      }
      if (calIsPhone() && calSelectedIds().length) {
        var keep = typeof event.target.closest === "function"
          ? event.target.closest(".abh-log-cal-item, .abh-log-cal-handle, .abh-log-cal-assign, .abh-log-cal-bucket.is-cal-assign, .abh-log-cal-day[data-date], .abh-log-cal-undate, .abh-log-cal-undated-sort, .abh-library-loop-head-cal, button, a, select, input")
          : null;
        if (!keep) {
          calClearSelected();
          return;
        }
      }
      var btn = typeof event.target.closest === "function"
        ? event.target.closest("button.abh-log-cal-more")
        : null;
      if (!btn || !cal.contains(btn)) return;
      event.preventDefault();
      var cell = typeof btn.closest === "function" ? btn.closest(".abh-log-cal-day") : null;
      if (!cell || !cal.contains(cell)) return;
      // Tapping the opener again closes the popup it opened.
      if (cell === popCell && calPopOpen()) {
        if (calPopFromHover) {
          calPopFromHover = false;
          return;
        }
        calHidePop();
        return;
      }
      calShowPop(cell, false);
    });
    cal.addEventListener("pointerover", function (event) {
      if (calDrag || !calFineHover()) return;
      if (event.pointerType && event.pointerType !== "mouse" && event.pointerType !== "pen") return;
      if (!event.target || typeof event.target.closest !== "function") return;
      var cell = event.target.closest(".abh-log-cal-day");
      if (!cell || !cal.contains(cell) || cell.classList.contains("is-pad") || !calDayHasMore(cell)) return;
      calCancelPopHide();
      if (cell === popCell && calPopOpen()) return;
      calShowPop(cell, true);
    });
    cal.addEventListener("pointerout", function (event) {
      if (!calFineHover() || !calPopOpen()) return;
      if (!event.target || typeof event.target.closest !== "function") return;
      var cell = event.target.closest(".abh-log-cal-day");
      if (!cell || cell !== popCell) return;
      var next = event.relatedTarget;
      if (next && (cell.contains(next) || (popEl && popEl.contains(next)))) {
        calCancelPopHide();
        return;
      }
      calSchedulePopHide();
    });
    document.addEventListener("click", function (event) {
      var popClear = typeof event.target.closest === "function"
        ? event.target.closest("#abh-log-cal-pop .abh-log-cal-year-clear")
        : null;
      if (popClear) {
        event.preventDefault();
        var popItem = popClear.closest(".abh-log-cal-item[data-entry-id]");
        if (popItem) calRemoveDate(popItem);
        return;
      }
      var popChip = typeof event.target.closest === "function"
        ? event.target.closest("#abh-log-cal-pop .abh-log-cal-item[data-entry-id]")
        : null;
      if (popChip && popChip.getAttribute("data-cal-dragged") !== "1") {
        if (calClickChip(event, popChip)) return;
      }
      if (!calPopOpen()) return;
      if (typeof event.target.closest !== "function") return;
      // The opener's own handler above already toggled the popup it owns, so
      // only a click elsewhere (the popup itself included) closes it.
      if (event.target.closest("#abh-log-cal-pop") || event.target.closest("button.abh-log-cal-more")) return;
      calHidePop();
    });
    document.addEventListener("keydown", function (event) {
      if (event.key === "Escape") {
        calClearSelected();
        calHidePop();
      }
    });
    document.addEventListener("pointerdown", calDragPointerDown);
    document.addEventListener("pointerdown", function (event) {
      if (event.button && event.button !== 0) return;
      if (!event.target || typeof event.target.closest !== "function") return;
      if (event.target.closest(".abh-log-cal-handle") || event.target.closest(".abh-log-cal-check") || event.target.closest(".abh-log-cal-year-clear")) return;
      var item = event.target.closest(".abh-log-cal-item[data-entry-id]");
      if (item && cal.contains(item)) {
        var undated = item.closest('.abh-log-cal-bucket[data-kind="undated"]');
        if (undated && cal.contains(undated)) return;
      }
      if (event.target.closest(".abh-log-cal-undated-sort")
        || event.target.closest('.abh-log-cal-bucket[data-kind="undated"]')
        || event.target.closest('.abh-log-cal-bucket[data-kind="month"]')
        || event.target.closest('.abh-log-cal-bucket[data-kind="year"]')
        || event.target.closest(".abh-log-cal-open-year")
        || event.target.closest(".abh-log-cal-open-month")
        || event.target.closest(".abh-log-cal-days")
        || event.target.closest(".abh-log-cal-agenda")
        || event.target.closest(".abh-log-cal-assign")
        || event.target.closest(".abh-library-loop-head-cal")
        || event.target.closest(".abh-log-cal-year-form")) {
        return;
      }
      calClearSelected();
    }, true);
    function calAnchorInView(cell) {
      var r = cell.getBoundingClientRect();
      return r.bottom > 0 && r.top < window.innerHeight;
    }
    window.addEventListener("scroll", function (event) {
      if (!calPopOpen()) return;
      var t = event.target;
      // Scrolling inside the popup's own list must leave it where it is.
      if (t && (t === popEl || (t.nodeType === 1 && popEl.contains(t)))) return;
      if (!popCell || !document.body.contains(popCell) || !calAnchorInView(popCell)) {
        calHidePop();
        return;
      }
      // The popup is fixed, so a page scroll would leave it floating away from
      // the day it belongs to: follow that day instead. A click that has to
      // scroll its opener into view fires its scroll event after the click, so
      // dismissing here would close the popup the click just opened.
      calPositionPop(popCell);
    }, true);
    window.addEventListener("resize", function () {
      if (calPopOpen()) calHidePop();
      calSyncNotch();
    });
    document.addEventListener("click", function (event) {
      var a = event.target.closest("a");
      if (!a) return;
      if (a.classList.contains("abh-log-cal-prev")) {
        event.preventDefault();
        setMonth(shiftMonth(month, -1));
      } else if (a.classList.contains("abh-log-cal-next")) {
        event.preventDefault();
        if (a.classList.contains("is-disabled")) return;
        setMonth(shiftMonth(month, 1));
      } else if (a.classList.contains("abh-log-cal-today")) {
        event.preventDefault();
        setMonth(nowMonth);
      }
    });
    var yearSel = document.getElementById("abh-log-cal-year");
    var monthSelNav = document.getElementById("abh-log-cal-month");
    if (monthSelNav) {
      monthSelNav.addEventListener("change", function () {
        var mm = monthSelNav.value || "";
        if (!/^\d{2}$/.test(mm)) return;
        var y = yearSel && yearSel.value ? yearSel.value : String(month).slice(0, 4);
        setMonth(y + "-" + mm);
      });
    }
    if (yearSel) {
      yearSel.addEventListener("change", function () {
        var mm = (monthSelNav && monthSelNav.value) || yearSel.getAttribute("data-month") || "01";
        var year = parseInt(yearSel.value, 10);
        setMonth(year + "-" + mm);
      });
      if (yearSel.form) {
        // The year lives in a GET form so it still navigates without this
        // script; with it, the change above renders in place instead.
        yearSel.form.addEventListener("submit", function (event) {
          event.preventDefault();
        });
      }
    }
    if (serverToday && serverToday !== todayIso) render();
    else {
      calSyncPickedDay();
      calPaintPickedDay();
      calPaintAgenda();
      calEnsureHandles();
      calPaintSelected();
      calPaintAssignBar();
      calSyncSummary();
      calSyncNotch();
    }
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () { calSyncNotch(); }).catch(function () {});
    }
    window.requestAnimationFrame(function () { calSyncNotch(); });
    function calNowYear() {
      return String(nowMonth || "").slice(0, 4);
    }
    function calNowYearInt() {
      var now = parseInt(String(calNowYear() || ""), 10);
      return now > 0 ? now : new Date().getFullYear();
    }
    function calUndatedSortHtml(kind, count) {
      var sort = calBucketSortKey(kind);
      var recentOn = sort === "recent" || sort === "recent-up";
      var alphaOn = sort === "alpha" || sort === "alpha-za";
      var recentVal = recentOn ? sort : "recent";
      var alphaVal = alphaOn ? sort : "alpha";
      var recentLabel = recentVal === "recent-up" ? "Added ↑" : "Added ↓";
      var alphaLabel = alphaVal === "alpha-za" ? "Z-A" : "A-Z";
      var off = (count || 0) < 2;
      var dis = off ? " disabled" : "";
      return '<div class="abh-log-cal-undated-sort' + (off ? " is-sort-off" : "") + '" role="group" aria-label="Sort"' + (off ? ' aria-disabled="true"' : "") + ">" +
        '<button type="button" class="abh-log-cal-undated-sort-opt' + (recentOn ? " is-current" : "") + '" data-sort="' + recentVal + '" data-sort-a="recent" data-sort-b="recent-up" data-label-a="Added ↓" data-label-b="Added ↑" aria-pressed="' + (recentOn ? "true" : "false") + '"' + dis + ">" + recentLabel + "</button>" +
        '<button type="button" class="abh-log-cal-undated-sort-opt' + (alphaOn ? " is-current" : "") + '" data-sort="' + alphaVal + '" data-sort-a="alpha" data-sort-b="alpha-za" data-label-a="A-Z" data-label-b="Z-A" aria-pressed="' + (alphaOn ? "true" : "false") + '"' + dis + ">" + alphaLabel + "</button>" +
        "</div>";
    }
    function calBucketCountHtml(n) {
      return '<span class="abh-log-cal-bucket-n"> (' + n + ")</span>";
    }
    function calPaintBucketCount(bucket) {
      if (!bucket) return;
      var n = bucket.querySelectorAll(".abh-log-cal-item").length;
      var h3 = bucket.querySelector(".abh-log-cal-bucket-head h3");
      if (!h3) return;
      var field = h3.querySelector(".abh-log-cal-year-field, .abh-log-cal-month-field");
      var countEl = h3.querySelector(".abh-log-cal-bucket-n");
      if (field) {
        if (!countEl) {
          countEl = document.createElement("span");
          countEl.className = "abh-log-cal-bucket-n";
          h3.appendChild(countEl);
        }
        countEl.textContent = " (" + n + ")";
        return;
      }
      if (bucket.getAttribute("data-kind") === "undated") {
        h3.textContent = "No watch date (" + n + ")";
      }
    }
    function calPaintBucketSort(bucket) {
      if (!bucket) return;
      calPaintBucketCount(bucket);
      var sort = bucket.querySelector(".abh-log-cal-undated-sort");
      if (!sort) return;
      var n = bucket.querySelectorAll(".abh-log-cal-item").length;
      var off = n < 2;
      sort.classList.toggle("is-sort-off", off);
      if (off) sort.setAttribute("aria-disabled", "true");
      else sort.removeAttribute("aria-disabled");
      sort.querySelectorAll(".abh-log-cal-undated-sort-opt").forEach(function (btn) {
        btn.disabled = off;
      });
    }
    function calUndatedHtml(chips, count) {
      var head = '<div class="abh-log-cal-bucket-head"><h3>No watch date (' + count + ")</h3>" +
        '<div class="abh-log-cal-bucket-tools"><span class="abh-log-cal-move-here" hidden>＋ Move here</span>' + calUndatedSortHtml("undated", count) + "</div></div>";
      return '<div class="abh-log-cal-bucket" data-kind="undated">' + head +
        '<div class="abh-log-cal-undated-body">' +
        '<div class="abh-log-cal-undated-films">' + (chips || "") + "</div></div></div>";
    }
    function calSetUndatedSort(kind, next) {
      kind = kind === "month" || kind === "year" ? kind : "undated";
      if (next !== "recent" && next !== "recent-up" && next !== "alpha" && next !== "alpha-za") {
        next = "alpha";
      }
      if (calBucketSort[kind] === next) return;
      calBucketSort[kind] = next;
      render();
    }
    function calYearMoveConfirm(ids, year) {
      if (ids.length === 1) {
        var row = items.filter(function (it) { return String(it.library_id) === String(ids[0]); })[0];
        var title = row && row.title ? String(row.title) : "this movie";
        var ry = row && row.year ? " (" + row.year + ")" : "";
        return window.confirm("Move " + title + ry + " to " + year + "?");
      }
      return window.confirm("Move " + ids.length + " movies to " + year + "?");
    }
    function calAssignIdsToYear(ids, year, fromAt) {
      year = String(year || "");
      fromAt = calNormAt(fromAt);
      ids = ids || [];
      if (!/^\d{4}$/.test(year) || parseInt(year, 10) > calNowYearInt() || !ids.length || year === fromAt) return false;
      if (!calYearMoveConfirm(ids, year)) return false;
      calStampYears(ids, year, fromAt);
      ids.forEach(function (id) {
        calSaveYear(id, year, fromAt);
      });
      return true;
    }
    function calMonthUndateFrom() {
      var parts = String(month || "").split("-");
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10);
      var name = monthNames[m - 1] || "";
      return name && y ? (name + ", " + y) : "this month";
    }
    function calUndateButtonHtml(from) {
      from = String(from || "");
      return 'Remove<span class="abh-log-cal-undate-from"> from ' + calEscAttr(from) + "</span>";
    }
    function calPaintUndateButton(btn, from) {
      if (!btn) return;
      from = String(from || "");
      btn.setAttribute("aria-label", "Remove from " + from);
      btn.innerHTML = calUndateButtonHtml(from);
    }
    function calSyncMonthCard(rows) {
      var card = cal.querySelector('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
      if (!card) return;
      var ym = String(month || "");
      card.setAttribute("data-month", ym);
      var field = card.querySelector(".abh-log-cal-month-field");
      if (field) field.innerHTML = calMonthFieldHtml(ym);
      var btn = card.querySelector(".abh-log-cal-undate");
      if (btn) calPaintUndateButton(btn, calMonthUndateFrom());
      var films = card.querySelector(".abh-log-cal-month-films");
      if (!films) return;
      films.hidden = false;
        films.innerHTML = calChips(rows || [], "month");
      card.classList.toggle("is-cal-empty", !films.querySelector(".abh-log-cal-item"));
      calPaintBucketSort(card);
    }
    function calSelectedIdsInBucket(bucket) {
      if (!bucket) return [];
      return calSelectedIds().filter(function (id) {
        return !!bucket.querySelector('.abh-log-cal-item[data-entry-id="' + id + '"]');
      });
    }
    function calSelectedMonthCardIds() {
      var ids = calSelectedIdsInBucket(cal.querySelector('.abh-log-cal-bucket[data-kind="month"]'));
      calSelectedIds().forEach(function (id) {
        if (ids.indexOf(id) !== -1) return;
        var row = items.filter(function (it) { return String(it.library_id) === String(id); })[0];
        var at = row && row.watched_at ? String(row.watched_at) : "";
        if (at === month || (at.slice(0, 7) === month && /^\d{4}-\d{2}-\d{2}$/.test(at))) ids.push(id);
      });
      return ids;
    }
    function calJumpToCalendar() {
      var target = document.querySelector(".abh-library-loop-head-cal")
        || document.querySelector(".abh-log-cal-nav")
        || cal.querySelector(".abh-log-cal-days")
        || cal;
      if (!target || !target.getBoundingClientRect) return;
      var top = (window.pageYOffset || 0) + target.getBoundingClientRect().top;
      window.scrollTo(0, Math.max(0, top - 8));
    }
    function calMonthMoveConfirm(ids, ym) {
      var parts = String(ym || "").split("-");
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10);
      var label = (monthNames[m - 1] || "") + (y ? (", " + y) : "");
      if (ids.length === 1) {
        var row = items.filter(function (it) { return String(it.library_id) === String(ids[0]); })[0];
        var title = row && row.title ? String(row.title) : "this movie";
        var ry = row && row.year ? " (" + row.year + ")" : "";
        return window.confirm("Move " + title + ry + " to " + label + "?");
      }
      return window.confirm("Move " + ids.length + " movies to " + label + "?");
    }
    function calDayLabel(iso) {
      var p = String(iso || "").split("-");
      var y = parseInt(p[0], 10);
      var m = parseInt(p[1], 10);
      var d = parseInt(p[2], 10);
      var name = monthNames[m - 1] || "";
      if (!name || !y || !d) return String(iso || "");
      return name + " " + d + ", " + y;
    }
    function calDayMoveConfirm(ids, iso) {
      var label = calDayLabel(iso);
      var future = !!(todayIso && /^\d{4}-\d{2}-\d{2}$/.test(String(iso || "")) && String(iso) > todayIso);
      var who;
      if (ids.length === 1) {
        var row = items.filter(function (it) { return String(it.library_id) === String(ids[0]); })[0];
        var title = row && row.title ? String(row.title) : "this movie";
        var ry = row && row.year ? " (" + row.year + ")" : "";
        who = title + ry;
      } else {
        who = ids.length + " movies";
      }
      if (future) {
        return window.confirm("Schedule " + who + " on " + label + "?");
      }
      return window.confirm("Move " + who + " to " + label + "?");
    }
    function calAssignIdsToDay(ids, iso, fromAt) {
      iso = String(iso || "");
      fromAt = String(fromAt || "");
      ids = ids || [];
      if (!ids.length || !calCanDropOnDay(fromAt, iso)) return false;
      if (!calDayMoveConfirm(ids, iso)) return false;
      calStampYears(ids, iso, fromAt);
      ids.forEach(function (id) {
        calSaveYear(id, iso, fromAt);
      });
      return true;
    }
    function calAssignIdsToMonth(ids, ym, fromAt, jump) {
      ym = String(ym || "");
      fromAt = calNormAt(fromAt);
      ids = ids || [];
      if (!ids.length || !calCanDropOnMonth(fromAt, ym)) return false;
      if (!calMonthMoveConfirm(ids, ym)) return false;
      calStampYears(ids, ym, fromAt);
      ids.forEach(function (id) {
        calSaveYear(id, ym, fromAt);
      });
      if (jump) {
        if (ym !== month) setMonth(ym);
        calJumpToCalendar();
      }
      return true;
    }
    function calOpenMonthHtml(rows) {
      var ym = String(month || "");
      if (!/^\d{4}-\d{2}$/.test(ym)) return "";
      rows = rows || [];
      var label = calMonthFieldHtml(ym);
      var remove = calMonthUndateFrom();
      return '<div class="abh-log-cal-open-month"><div class="abh-log-cal-bucket' + (rows.length ? "" : " is-cal-empty") + '" data-kind="month" data-month="' + ym + '">' +
        '<div class="abh-log-cal-bucket-head"><h3><span class="abh-log-cal-month-field">' + label + "</span>" + calBucketCountHtml(rows.length) + "</h3>" +
        '<div class="abh-log-cal-bucket-tools"><span class="abh-log-cal-move-here" hidden>＋ Move here</span>' + calUndatedSortHtml("month", rows.length) + "</div></div>" +
        '<div class="abh-log-cal-month-films">' + calChips(rows, "month") + "</div>" +
        '<div class="abh-log-cal-bucket-foot"><button type="button" class="abh-log-cal-undate" disabled aria-label="Remove from ' + calEscAttr(remove) + '">' + calUndateButtonHtml(remove) + "</button></div>" +
        '<span class="abh-log-cal-month-drop" aria-hidden="true"></span></div></div>';
    }
    function calOpenYearHtml(rows) {
      var year = String(month || "").slice(0, 4);
      if (!/^\d{4}$/.test(year)) return "";
      rows = rows || [];
      return '<div class="abh-log-cal-open-year">' + calYearBucketHtml(year, calChips(rows, "year"), rows.length) + "</div>";
    }
    function calYearBucketHtml(year, chips, count) {
      year = String(year || "");
      var title = "Sometime in " + year;
      var tools = '<span class="abh-log-cal-move-here" hidden>＋ Move here</span>' + calUndatedSortHtml("year", count);
      var heading = '<span class="abh-log-cal-year-field">' + title + "</span>" + calBucketCountHtml(count || 0);
      var head = '<div class="abh-log-cal-bucket-head"><h3>' + heading + "</h3>" +
        '<div class="abh-log-cal-bucket-tools">' + tools + "</div></div>";
      return '<div class="abh-log-cal-bucket" data-kind="year" data-year="' + year + '">' + head +
        '<div class="abh-log-cal-year-films">' + (chips || "") + "</div>" +
        '<div class="abh-log-cal-bucket-foot"><button type="button" class="abh-log-cal-undate" disabled aria-label="Remove from ' + calEscAttr(year) + '">' + calUndateButtonHtml(year) + "</button></div>" +
        '<span class="abh-log-cal-year-drop" aria-hidden="true"></span></div>';
    }
    function calFollowMovieLink(event, item) {
      if (!item || !event.target || typeof event.target.closest !== "function") return false;
      return !!event.target.closest(".abh-log-cal-title");
    }
    function calClickChip(event, item) {
      if (!item) return false;
      if (item.getAttribute("data-cal-dragged") === "1") return true;
      if (event.target.closest(".abh-log-cal-year-clear")) return false;
      if (event.target.closest("button.abh-log-cal-more")) return false;
      if (!calIsPhone() && calFollowMovieLink(event, item)) return true;
      event.preventDefault();
      calSelectItem(item, { range: !!event.shiftKey });
      return true;
    }
    function calStripCheck(el) {
      if (!el) return;
      el.querySelectorAll("label.abh-log-cal-check, button.abh-log-cal-check").forEach(function (old) {
        if (old && old.parentNode) old.parentNode.removeChild(old);
      });
    }
    function calGripHtml() {
      return '<svg viewBox="0 0 12 20" aria-hidden="true" focusable="false"><circle cx="3" cy="4" r="1.5"/><circle cx="9" cy="4" r="1.5"/><circle cx="3" cy="10" r="1.5"/><circle cx="9" cy="10" r="1.5"/><circle cx="3" cy="16" r="1.5"/><circle cx="9" cy="16" r="1.5"/></svg>';
    }
    function calEnsureHandle(el, label) {
      if (!el) return;
      calStripCheck(el);
      if (el.querySelector(".abh-log-cal-handle")) return;
      var btn = document.createElement("button");
      btn.type = "button";
      btn.className = "abh-log-cal-handle";
      btn.setAttribute("aria-label", label || "Move");
      btn.innerHTML = calGripHtml();
      el.insertBefore(btn, el.firstChild);
    }
    function calEnsureHandles() {
      var undated = cal.querySelector('.abh-log-cal-bucket[data-kind="undated"]');
      if (undated) {
        undated.querySelectorAll(".abh-log-cal-item[data-entry-id]").forEach(function (el) {
          el.classList.add("is-cal-drag");
          calEnsureHandle(el, "Move to a year");
        });
      }
      cal.querySelectorAll('.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item[data-entry-id]').forEach(function (el) {
        el.classList.add("is-cal-year-move");
        calEnsureHandle(el, "Move to another year or no date");
        el.querySelectorAll(".abh-log-cal-year-clear").forEach(function (old) {
          if (old && old.parentNode) old.parentNode.removeChild(old);
        });
      });
      cal.querySelectorAll(".abh-log-cal-day .abh-log-cal-item[data-entry-id], .abh-log-cal-agenda .abh-log-cal-item[data-entry-id]").forEach(function (el) {
        var at = el.getAttribute("data-watched-at") || "";
        if (!/^\d{4}-\d{2}-\d{2}$/.test(at)) return;
        el.classList.add("is-cal-day-move");
        calEnsureHandle(el, "Move to another day this month");
        calStripDateClear(el);
      });
      if (popEl) {
        popEl.querySelectorAll(".abh-log-cal-item[data-entry-id]").forEach(function (el) {
          calEnsureHandle(el, "Move to another day this month");
          calStripDateClear(el);
        });
      }
      cal.querySelectorAll(".abh-log-cal-month-films .abh-log-cal-item[data-entry-id]").forEach(function (el) {
        el.classList.add("is-cal-month-move");
        calEnsureHandle(el, "Move to a date on the calendar");
        el.querySelectorAll(".abh-log-cal-year-clear").forEach(function (old) {
          if (old && old.parentNode) old.parentNode.removeChild(old);
        });
      });
    }
    function calAjaxMeta() {
      var wrap = cal.closest(".abh-library-wrap");
      return {
        ajax: cal.getAttribute("data-ajax") || (wrap ? wrap.getAttribute("data-ajax") : "") || "",
        nonce: cal.getAttribute("data-nonce") || (wrap ? wrap.getAttribute("data-nonce") : "") || ""
      };
    }
    function calClearDrop() {
      cal.querySelectorAll(".abh-log-cal-bucket.is-drop, .abh-log-cal-day.is-drop, .abh-log-cal-month-films.is-drop, .abh-log-cal-year-field.is-drop, .abh-log-cal-month-field.is-drop").forEach(function (el) {
        el.classList.remove("is-drop");
      });
    }
    function calDayAt(x, y) {
      var el = document.elementFromPoint(x, y);
      if (!el || typeof el.closest !== "function") return null;
      var day = el.closest(".abh-log-cal-day[data-date]");
      if (!day || !cal.contains(day) || day.classList.contains("is-pad")) return null;
      var iso = day.getAttribute("data-date") || "";
      return /^\d{4}-\d{2}-\d{2}$/.test(iso) ? day : null;
    }
    function calNormAt(value) {
      value = String(value == null ? "" : value).trim();
      if (!value || value.indexOf("0000-00-00") === 0) return "";
      return value;
    }
    function calRowWatchedAt(id) {
      var row = items.filter(function (it) { return String(it.library_id) === String(id); })[0];
      if (row) return calNormAt(row.watched_at != null ? String(row.watched_at) : "");
      var el = cal.querySelector('.abh-log-cal-item[data-entry-id="' + id + '"]')
        || (popEl ? popEl.querySelector('.abh-log-cal-item[data-entry-id="' + id + '"]') : null);
      return calNormAt(el ? el.getAttribute("data-watched-at") : "");
    }
    function calCanDropOnDay(from, iso) {
      from = calNormAt(from);
      iso = String(iso || "");
      if (!/^\d{4}-\d{2}-\d{2}$/.test(iso) || iso === from) return false;
      if (maxMonth && iso.slice(0, 7) > maxMonth) return false;
      if (month && iso.slice(0, 7) !== month) return false;
      if (/^\d{4}-\d{2}-\d{2}$/.test(from)) return iso.slice(0, 7) === from.slice(0, 7);
      if (/^\d{4}-\d{2}$/.test(from) || /^\d{4}$/.test(from) || from === "") return true;
      return false;
    }
    function calHitAt(x, y) {
      var list = document.elementsFromPoint ? document.elementsFromPoint(x, y) : [document.elementFromPoint(x, y)];
      var i;
      for (i = 0; i < list.length; i++) {
        if (!list[i] || !list[i].classList || list[i].classList.contains("abh-log-cal-ghost")) continue;
        return list[i];
      }
      return null;
    }
    function calMonthBucketAt(x, y) {
      var bucket = cal.querySelector('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
      if (!bucket || !cal.contains(bucket)) return null;
      var box = bucket.getBoundingClientRect();
      if (x < box.left || x > box.right || y < box.top || y > box.bottom) return null;
      var tools = bucket.querySelector(":scope > .abh-log-cal-bucket-head .abh-log-cal-bucket-tools");
      if (tools) {
        var t = tools.getBoundingClientRect();
        if (x >= t.left && x <= t.right && y >= t.top && y <= t.bottom) return null;
      }
      return bucket;
    }
    function calCanDropOnYear(from, year) {
      from = calNormAt(from);
      year = String(year || "");
      if (!/^\d{4}$/.test(year) || year === from) return false;
      if (parseInt(year, 10) > calNowYearInt()) return false;
      if (/^\d{4}-\d{2}-\d{2}$/.test(from) || /^\d{4}-\d{2}$/.test(from) || /^\d{4}$/.test(from) || from === "") return true;
      return false;
    }
    function calYearBucketAt(x, y) {
      var buckets = cal.querySelectorAll('.abh-log-cal-bucket[data-kind="year"]');
      var i;
      for (i = 0; i < buckets.length; i++) {
        var bucket = buckets[i];
        var box = bucket.getBoundingClientRect();
        if (x < box.left || x > box.right || y < box.top || y > box.bottom) continue;
        var tools = bucket.querySelector(":scope > .abh-log-cal-bucket-head .abh-log-cal-bucket-tools");
        if (tools) {
          var t = tools.getBoundingClientRect();
          if (x >= t.left && x <= t.right && y >= t.top && y <= t.bottom) continue;
        }
        return bucket;
      }
      return null;
    }
    function calYearLabelAt(x, y) {
      var bucket = calYearBucketAt(x, y);
      return bucket ? bucket.querySelector(".abh-log-cal-year-field") : null;
    }
    function calUndatedBucketAt(x, y) {
      var el = document.elementFromPoint(x, y);
      if (!el || typeof el.closest !== "function") return null;
      var bucket = el.closest('.abh-log-cal-bucket[data-kind="undated"]');
      return bucket && cal.contains(bucket) ? bucket : null;
    }
    function calSelectedIds() {
      return Object.keys(calSelected).filter(function (id) { return calSelected[id]; });
    }
    function calUndatedItems() {
      var bucket = cal.querySelector('.abh-log-cal-bucket[data-kind="undated"]');
      if (!bucket) return [];
      return Array.prototype.slice.call(bucket.querySelectorAll(".abh-log-cal-item.is-cal-drag[data-entry-id]"));
    }
    function calPaintChipSelected(el) {
      if (!el) return;
      var id = el.getAttribute("data-entry-id") || "";
      var on = !!calSelected[id];
      el.classList.toggle("is-cal-selected", on);
      el.setAttribute("aria-selected", on ? "true" : "false");
    }
    function calDateRank(at) {
      at = String(at || "");
      if (/^\d{4}-\d{2}-\d{2}$/.test(at)) return 3;
      if (/^\d{4}-\d{2}$/.test(at)) return 2;
      if (/^\d{4}$/.test(at)) return 1;
      return 0;
    }
    function calPaintSelected() {
      cal.querySelectorAll('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item[data-entry-id], .abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item[data-entry-id], .abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item[data-entry-id], .abh-log-cal-day .abh-log-cal-item[data-entry-id], .abh-log-cal-agenda .abh-log-cal-item[data-entry-id]').forEach(calPaintChipSelected);
      if (popEl) popEl.querySelectorAll(".abh-log-cal-item[data-entry-id]").forEach(calPaintChipSelected);
      var daysEl = cal.querySelector(".abh-log-cal-days");
      var canDay = calSelectedIds().some(function (id) {
        var at = calRowWatchedAt(id);
        if (/^\d{4}-\d{2}-\d{2}$/.test(at)) return at.slice(0, 7) === month;
        return /^\d{4}-\d{2}$/.test(at) || /^\d{4}$/.test(at) || at === "";
      });
      if (daysEl) daysEl.classList.toggle("is-cal-assign", canDay);
      cal.querySelectorAll('.abh-log-cal-bucket[data-kind="year"]').forEach(function (bucket) {
        var year = bucket.getAttribute("data-year") || "";
        var canYear = calSelectedIds().some(function (id) {
          var at = calRowWatchedAt(id);
          return calDateRank(at) === 0 && calCanDropOnYear(at, year);
        });
        bucket.classList.toggle("is-cal-assign", canYear);
        if (canYear && !bucket.querySelector(":scope > .abh-log-cal-year-drop")) {
          var drop = document.createElement("span");
          drop.className = "abh-log-cal-year-drop";
          drop.setAttribute("aria-hidden", "true");
          bucket.appendChild(drop);
        }
      });
      cal.querySelectorAll('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]').forEach(function (bucket) {
        var ym = bucket.getAttribute("data-month") || month || "";
        var canMonth = calSelectedIds().some(function (id) {
          var at = calRowWatchedAt(id);
          return calDateRank(at) < 2 && calCanDropOnMonth(at, ym);
        });
        bucket.classList.toggle("is-cal-assign", canMonth);
        if (canMonth && !bucket.querySelector(":scope > .abh-log-cal-month-drop")) {
          var monthDrop = document.createElement("span");
          monthDrop.className = "abh-log-cal-month-drop";
          monthDrop.setAttribute("aria-hidden", "true");
          bucket.appendChild(monthDrop);
        }
      });
      cal.querySelectorAll(".abh-log-cal-undate").forEach(function (btn) {
        var bucket = btn.closest(".abh-log-cal-bucket");
        var n = bucket && bucket.getAttribute("data-kind") === "month"
          ? calSelectedMonthCardIds().length
          : calSelectedIdsInBucket(bucket).length;
        btn.disabled = n === 0;
        btn.classList.toggle("is-active", n > 0);
      });
      var undatedBucket = cal.querySelector('.abh-log-cal-bucket[data-kind="undated"]');
      if (undatedBucket) {
        undatedBucket.classList.remove("is-cal-assign");
      }
      cal.querySelectorAll(".abh-log-cal-move-here").forEach(function (hint) {
        var bucket = hint.closest(".abh-log-cal-bucket");
        hint.hidden = !(bucket && bucket.classList.contains("is-cal-assign"));
      });
      calPaintAssignBar();
    }
    function calItemScope(item) {
      if (!item) return "";
      if (popEl && popEl.contains(item)) return "month";
      if (!cal.contains(item)) return "";
      var yearBucket = item.closest('.abh-log-cal-bucket[data-kind="year"]');
      if (yearBucket && cal.contains(yearBucket)) return "year:" + (yearBucket.getAttribute("data-year") || "");
      var undated = item.closest('.abh-log-cal-bucket[data-kind="undated"]');
      if (undated && cal.contains(undated)) return "undated";
      var monthBucket = item.closest('.abh-log-cal-bucket[data-kind="month"]');
      if (monthBucket && cal.contains(monthBucket)) return "month";
      var dayCell = item.closest(".abh-log-cal-day");
      if (dayCell && cal.contains(dayCell)) return "day";
      var agenda = item.closest(".abh-log-cal-agenda");
      if (agenda && cal.contains(agenda)) return "day";
      return "";
    }
    function calItemsInScope(scope) {
      if (scope === "undated") return calUndatedItems();
      if (scope === "day") {
        var dayList = [];
        cal.querySelectorAll(".abh-log-cal-day .abh-log-cal-item[data-entry-id], .abh-log-cal-agenda .abh-log-cal-item[data-entry-id]").forEach(function (el) {
          dayList.push(el);
        });
        if (popEl) {
          popEl.querySelectorAll(".abh-log-cal-item[data-entry-id]").forEach(function (el) {
            var id = el.getAttribute("data-entry-id") || "";
            if (id && !dayList.some(function (other) { return (other.getAttribute("data-entry-id") || "") === id; })) {
              dayList.push(el);
            }
          });
        }
        return dayList;
      }
      if (scope === "month") {
        var monthBucket = cal.querySelector('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
        return monthBucket
          ? Array.prototype.slice.call(monthBucket.querySelectorAll(".abh-log-cal-item[data-entry-id]"))
          : [];
      }
      if (scope && scope.indexOf("year:") === 0) {
        var year = scope.slice(5);
        var bucket = cal.querySelector('.abh-log-cal-bucket[data-kind="year"][data-year="' + year + '"]');
        if (!bucket) return [];
        return Array.prototype.slice.call(bucket.querySelectorAll(".abh-log-cal-item[data-entry-id]"));
      }
      return [];
    }
    function calClearSelected() {
      calSelected = {};
      calSelectAnchor = "";
      calSelectStamp = { t: 0, id: "", fromHandle: false };
      calPaintSelected();
    }
    function calSelectItem(item, opts) {
      var id = item.getAttribute("data-entry-id") || "";
      var scope = calItemScope(item);
      if (!id || !scope) return;
      opts = opts || {};
      var now = Date.now();
      // A handle tap selects on pointerup, then the click can land on the chip
      // that slid under the finger (assign bar / padding). Ignore that ghost.
      // Chip taps (including a second film) always count.
      if (!opts.range && calSelectStamp.fromHandle && calSelectStamp.id !== id && now - calSelectStamp.t < 450 && calPointerDownId !== id) {
        return;
      }
      var existing = calSelectedIds();
      var same = !existing.length || existing.every(function (eid) {
        var el = cal.querySelector('.abh-log-cal-item[data-entry-id="' + eid + '"]')
          || (popEl ? popEl.querySelector('.abh-log-cal-item[data-entry-id="' + eid + '"]') : null);
        return el && calItemScope(el) === scope;
      });
      if (!same) {
        calSelected = {};
        calSelectAnchor = "";
      }
      if (opts.range && calSelectAnchor) {
        var list = calItemsInScope(scope);
        var a = -1;
        var b = -1;
        list.forEach(function (el, i) {
          var eid = el.getAttribute("data-entry-id") || "";
          if (eid === calSelectAnchor) a = i;
          if (eid === id) b = i;
        });
        if (a !== -1 && b !== -1) {
          var lo = Math.min(a, b);
          var hi = Math.max(a, b);
          var i;
          for (i = lo; i <= hi; i++) {
            calSelected[list[i].getAttribute("data-entry-id")] = true;
          }
          calPaintSelected();
          return;
        }
      }
      if (calSelected[id]) {
        delete calSelected[id];
        calSelectAnchor = "";
        calSelectStamp = { t: Date.now(), id: id, fromHandle: !!opts.fromHandle };
        calPaintSelected();
        if (item.blur) item.blur();
        var focused = document.activeElement;
        if (focused && item.contains(focused) && focused.blur) focused.blur();
        return;
      }
      calSelected[id] = true;
      calSelectAnchor = id;
      calSelectStamp = { t: Date.now(), id: id, fromHandle: !!opts.fromHandle };
      calPaintSelected();
    }
    function calIsLooseAt(at) {
      at = String(at || "");
      return at === "" || /^\d{4}$/.test(at) || /^\d{4}-\d{2}$/.test(at);
    }
    function calStampNow() {
      var d = new Date();
      return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()) + " " +
        pad(d.getHours()) + ":" + pad(d.getMinutes()) + ":" + pad(d.getSeconds());
    }
    function calTimerHtml() {
      return '<span class="abh-log-cal-timer" title="Scheduled"><svg class="abh-library-action-svg" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><circle cx="12" cy="13" r="7.4" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M9 3.2h6M12 3.2v2.4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/><path d="M12 13V8.8M12 13l3.4 2.3" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="screen-reader-text">Scheduled</span></span>';
    }
    function calScheduleMarkHtml() {
      return calTimerHtml();
    }
    function calRewriteChip(chip, year) {
      chip = String(chip || "");
      chip = chip.replace(/\s*is-cal-drag/g, "").replace(/\s*is-cal-year-move/g, "").replace(/\s*is-cal-month-move/g, "").replace(/\s*is-cal-day-move/g, "").replace(/\s*is-cal-dragging/g, "").replace(/\s*is-cal-selected/g, "").replace(/\s*is-scheduled/g, "").replace(/\s*is-planned/g, "");
      chip = chip.replace(/<button type="button" class="abh-log-cal-handle"[^>]*>[\s\S]*?<\/button>/g, "");
      chip = chip.replace(/<label class="abh-log-cal-check"[^>]*>[\s\S]*?<\/label>/g, "");
      chip = chip.replace(/<button type="button" class="abh-log-cal-check"[^>]*>[\s\S]*?<\/button>/g, "");
      chip = chip.replace(/<button type="button" class="abh-log-cal-year-clear"[^>]*>[\s\S]*?<\/button>/g, "");
      chip = chip.replace(/<span class="abh-log-cal-timer"[^>]*>[\s\S]*?<span class="screen-reader-text">[\s\S]*?<\/span><\/span>/g, "");
      if (/data-watched-at="[^"]*"/.test(chip)) {
        chip = chip.replace(/data-watched-at="[^"]*"/, 'data-watched-at="' + year + '"');
      } else {
        chip = chip.replace("class=\"abh-log-cal-item", 'data-watched-at="' + year + '" class="abh-log-cal-item');
      }
      var futureDay = /^\d{4}-\d{2}-\d{2}$/.test(year) && todayIso && year > todayIso;
      if (year === "") chip = chip.replace("abh-log-cal-item", "abh-log-cal-item is-cal-drag");
      else if (/^\d{4}$/.test(year)) chip = chip.replace("abh-log-cal-item", "abh-log-cal-item is-cal-year-move");
      else if (/^\d{4}-\d{2}$/.test(year)) chip = chip.replace("abh-log-cal-item", "abh-log-cal-item is-cal-month-move");
      else if (/^\d{4}-\d{2}-\d{2}$/.test(year)) chip = chip.replace("abh-log-cal-item", "abh-log-cal-item is-cal-day-move" + (futureDay ? " is-scheduled is-planned" : ""));
      if (futureDay) {
        chip = chip.replace(/<\/span>\s*$/, calScheduleMarkHtml() + "</span>");
      }
      return chip;
    }
    function calStampYear(entryId, year, skipRender, fromAt) {
      var id = String(entryId || "");
      var from = fromAt === undefined ? null : String(fromAt || "");
      items.forEach(function (row) {
        if (!row || String(row.library_id || "") !== id) return;
        var at = String(row.watched_at || "");
        if (from !== null) {
          if (at !== from) return;
        } else if (!calIsLooseAt(at)) {
          return;
        }
        row.watched_at = year;
        row.scheduled = (/^\d{4}-\d{2}-\d{2}$/.test(year) && todayIso && year > todayIso) ? 1 : 0;
        row.updated_at = calStampNow();
        if (row.chip) row.chip = calRewriteChip(row.chip, year);
      });
      if (!skipRender) render();
    }
    function calStripDateClear(el) {
      if (!el) return;
      el.querySelectorAll(".abh-log-cal-year-clear").forEach(function (old) {
        if (old && old.parentNode) old.parentNode.removeChild(old);
      });
    }
    function calRemoveDate(item) {
      var id = item.getAttribute("data-entry-id") || "";
      var from = item.getAttribute("data-watched-at") || "";
      if (!id || !/^\d{4}(?:-\d{2}(?:-\d{2})?)?$/.test(from)) return;
      calStampYear(id, "", false, from);
      calSaveYear(id, "", from);
    }
    function calUndateFromLabel(ids) {
      var at = "";
      (ids || []).some(function (id) {
        at = calRowWatchedAt(id);
        return !!at;
      });
      if (/^\d{4}-\d{2}-\d{2}$/.test(at)) return calDayLabel(at);
      if (/^\d{4}-\d{2}$/.test(at)) return calMonthUndateFrom();
      if (/^\d{4}$/.test(at)) return at;
      return "this date";
    }
    function calUndateConfirm(ids, fromLabel) {
      fromLabel = String(fromLabel || calUndateFromLabel(ids) || "this date");
      if (ids.length === 1) {
        var row = items.filter(function (it) { return String(it.library_id) === String(ids[0]); })[0];
        var title = row && row.title ? String(row.title) : "this movie";
        var ry = row && row.year ? " (" + row.year + ")" : "";
        return window.confirm("Remove " + title + ry + " from " + fromLabel + "?");
      }
      return window.confirm("Remove " + ids.length + " movies from " + fromLabel + "?");
    }
    function calUndateBucket(bucket) {
      if (!bucket || !cal.contains(bucket)) return;
      var ids = bucket.getAttribute("data-kind") === "month"
        ? calSelectedMonthCardIds()
        : calSelectedIdsInBucket(bucket);
      if (!ids.length) return;
      var fromLabel = bucket.getAttribute("data-kind") === "month"
        ? calMonthUndateFrom()
        : (bucket.getAttribute("data-year") || calUndateFromLabel(ids));
      if (!calUndateConfirm(ids, fromLabel)) return;
      ids.forEach(function (id) {
        var el = bucket.querySelector('.abh-log-cal-item[data-entry-id="' + id + '"]')
          || (popEl ? popEl.querySelector('.abh-log-cal-item[data-entry-id="' + id + '"]') : null);
        var from = el ? (el.getAttribute("data-watched-at") || "") : "";
        if (!from) {
          items.forEach(function (row) {
            if (!row || String(row.library_id || "") !== String(id) || from) return;
            from = String(row.watched_at || "");
          });
        }
        calStampYear(id, "", true, from);
        delete calSelected[id];
        calSaveYear(id, "", from);
      });
      render();
    }
    function calStampYears(ids, year, fromAt) {
      var n = (ids || []).length;
      (ids || []).forEach(function (id) {
        calStampYear(id, year, true, fromAt);
        delete calSelected[id];
      });
      render();
      if (calIsPhone() && n) calToast((n === 1 ? "1 film" : n + " films") + " → " + calDestPhrase(year));
    }
    function calSaveYear(entryId, year, undoAt) {
      var meta = calAjaxMeta();
      if (!meta.ajax || !meta.nonce) return;
      var body = new URLSearchParams();
      body.set("action", "abh_library_calendar_year");
      body.set("nonce", meta.nonce);
      body.set("entry_id", String(entryId));
      body.set("year", String(year));
      body.set("from", String(undoAt || ""));
      fetch(meta.ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (json) {
        if (!json || !json.success) throw new Error((json && json.data && json.data.message) || "Could not save.");
      }).catch(function () {
        items.forEach(function (row) {
          if (!row || String(row.library_id || "") !== String(entryId)) return;
          if (String(row.watched_at || "") !== String(year)) return;
          row.watched_at = undoAt;
          if (row.chip) row.chip = calRewriteChip(row.chip, undoAt);
        });
        render();
      });
    }
    function calScrollRoots() {
      var roots = [];
      var el = cal.parentElement;
      while (el && el !== document.body && el !== document.documentElement) {
        var style = window.getComputedStyle(el);
        var oy = style.overflowY;
        if ((oy === "auto" || oy === "scroll") && el.scrollHeight > el.clientHeight + 4) {
          roots.push(el);
        }
        el = el.parentElement;
      }
      roots.push(document.scrollingElement || document.documentElement);
      return roots;
    }
    function calRootCanScroll(node, dir) {
      var top = 0;
      var max = 0;
      if (node === document.documentElement || node === document.body || node === document.scrollingElement) {
        var root = document.scrollingElement || document.documentElement;
        top = root.scrollTop;
        max = root.scrollHeight - root.clientHeight;
      } else {
        top = node.scrollTop;
        max = node.scrollHeight - node.clientHeight;
      }
      if (dir < 0) return top > 0;
      return top < max - 1;
    }
    function calScrollRootBy(node, step) {
      if (node === document.documentElement || node === document.body || node === document.scrollingElement) {
        window.scrollBy(0, step);
        return;
      }
      node.scrollTop += step;
    }
    function calStopDragScroll(drag) {
      drag = drag || calDrag;
      if (!drag) return;
      drag.scrollDir = 0;
      if (drag.scrollRaf) {
        cancelAnimationFrame(drag.scrollRaf);
        drag.scrollRaf = 0;
      }
    }
    function calPaintDropAt(x, y) {
      calClearDrop();
      var from = calDrag ? (calDrag.watchedAt || "") : "";
      cal.querySelectorAll('.abh-log-cal-bucket[data-kind="year"]').forEach(function (bucket) {
        bucket.classList.toggle("is-cal-assign", calCanDropOnYear(from, bucket.getAttribute("data-year") || ""));
      });
      cal.querySelectorAll('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]').forEach(function (bucket) {
        bucket.classList.toggle("is-cal-assign", calCanDropOnMonth(from, bucket.getAttribute("data-month") || month || ""));
      });
      if (/^\d{4}-\d{2}-\d{2}$/.test(from)) {
        var monthDrop = calMonthBucketAt(x, y);
        if (monthDrop && calCanDropOnMonth(from, monthDrop.getAttribute("data-month") || month || "")) {
          monthDrop.classList.add("is-drop");
          var datedField = monthDrop.querySelector(".abh-log-cal-month-field");
          if (datedField) datedField.classList.add("is-drop");
          return monthDrop;
        }
      }
      if (calDrag) {
        var yearLabel = calYearLabelAt(x, y);
        var labelBucket = yearLabel ? yearLabel.closest('.abh-log-cal-bucket[data-kind="year"]') : null;
        var labelYear = labelBucket ? (labelBucket.getAttribute("data-year") || "") : "";
        if (yearLabel && calCanDropOnYear(from, labelYear)) {
          yearLabel.classList.add("is-drop");
          if (labelBucket) labelBucket.classList.add("is-drop");
          return yearLabel;
        }
        var hoverDay = calDayAt(x, y);
        if (hoverDay && calCanDropOnDay(from, hoverDay.getAttribute("data-date") || "")) {
          hoverDay.classList.add("is-drop");
          return hoverDay;
        }
      }
      var yearBucket = calYearBucketAt(x, y);
      if (yearBucket && calCanDropOnYear(from, yearBucket.getAttribute("data-year") || "")) {
        yearBucket.classList.add("is-drop");
        var bucketField = yearBucket.querySelector(".abh-log-cal-year-field");
        if (bucketField) bucketField.classList.add("is-drop");
        return yearBucket;
      }
      var undatedBucket = calUndatedBucketAt(x, y);
      if (undatedBucket) {
        undatedBucket.classList.add("is-drop");
        return undatedBucket;
      }
      var monthBucket = calMonthBucketAt(x, y);
      if (monthBucket && calCanDropOnMonth(from, monthBucket.getAttribute("data-month") || month || "")) {
        monthBucket.classList.add("is-drop");
        var monthField = monthBucket.querySelector(".abh-log-cal-month-field");
        if (monthField) monthField.classList.add("is-drop");
      }
      return monthBucket;
    }
    function calDragAutoScroll(x, y) {
      if (!calDrag || !calDrag.moved) return;
      var edge = 88;
      var vh = window.innerHeight || 0;
      var dir = 0;
      var amp = 0;
      if (y < edge) {
        dir = -1;
        amp = (edge - y) / edge;
      } else if (y > vh - edge) {
        dir = 1;
        amp = (y - (vh - edge)) / edge;
      }
      if (!dir || calYearLabelAt(x, y) || calYearBucketAt(x, y) || calUndatedBucketAt(x, y)) {
        calStopDragScroll();
        return;
      }
      calDrag.scrollDir = dir;
      calDrag.scrollAmp = Math.min(1, Math.max(0.2, amp));
      if (calDrag.scrollRaf) return;
      var tick = function () {
        if (!calDrag || !calDrag.moved || !calDrag.scrollDir) {
          if (calDrag) calDrag.scrollRaf = 0;
          return;
        }
        var step = Math.round(calDrag.scrollAmp * 22) * calDrag.scrollDir;
        calScrollRoots().forEach(function (node) {
          if (calRootCanScroll(node, calDrag.scrollDir)) calScrollRootBy(node, step);
        });
        calPaintDropAt(calDrag.lastX, calDrag.lastY);
        if (calYearLabelAt(calDrag.lastX, calDrag.lastY) || calYearBucketAt(calDrag.lastX, calDrag.lastY) || calDayAt(calDrag.lastX, calDrag.lastY)) {
          calStopDragScroll();
          return;
        }
        calDrag.scrollRaf = requestAnimationFrame(tick);
      };
      calDrag.scrollRaf = requestAnimationFrame(tick);
    }
    function calEndDrag(event) {
      if (!calDrag) return;
      calStopDragScroll();
      var state = calDrag;
      calDrag = null;
      if (state.ghost && state.ghost.parentNode) state.ghost.parentNode.removeChild(state.ghost);
      (state.items || []).forEach(function (el) {
        if (!el) return;
        el.classList.remove("is-cal-dragging");
        if (state.moved) el.setAttribute("data-cal-dragged", "1");
      });
      calClearDrop();
      try { if (state.item && state.item.releasePointerCapture) state.item.releasePointerCapture(state.pointerId); } catch (err) {}
      document.removeEventListener("pointermove", calDragMove);
      document.removeEventListener("pointerup", calEndDrag);
      document.removeEventListener("pointercancel", calEndDrag);
      if (!state.moved) {
        if (state.item) {
          state.item.setAttribute("data-cal-dragged", "1");
          calSelectItem(state.item, { range: state.range, fromHandle: true });
        }
        return;
      }
      calDragJustMoved = true;
      if (event) event.preventDefault();
      var fromYear = calNormAt(state.watchedAt || "");
      var ids = state.ids || [];
      if (!ids.length) return;
      var dropX = event ? event.clientX : state.lastX;
      var dropY = event ? event.clientY : state.lastY;
      if (state.lastX != null && calYearLabelAt(state.lastX, state.lastY) && !calYearLabelAt(dropX, dropY) && !calYearBucketAt(dropX, dropY)) {
        dropX = state.lastX;
        dropY = state.lastY;
      }
      var bucket = calYearBucketAt(dropX, dropY);
      var year = bucket ? (bucket.getAttribute("data-year") || "") : "";
      var undatedBucket = calUndatedBucketAt(dropX, dropY);
      var yearLabel = calYearLabelAt(dropX, dropY);
      var labelBucket = yearLabel ? yearLabel.closest('.abh-log-cal-bucket[data-kind="year"]') : null;
      var labelYear = labelBucket ? (labelBucket.getAttribute("data-year") || "") : "";
      var dropYear = labelYear || year || "";
      if (calCanDropOnYear(fromYear, dropYear)) {
        calAssignIdsToYear(ids, dropYear, fromYear);
        return;
      }
      var day = calDayAt(dropX, dropY);
      var iso = day ? (day.getAttribute("data-date") || "") : "";
      if (/^\d{4}-\d{2}-\d{2}$/.test(fromYear)) {
        var monthDrop = calMonthBucketAt(dropX, dropY);
        var monthDropYm = monthDrop ? (monthDrop.getAttribute("data-month") || month || "") : "";
        if (monthDrop && calCanDropOnMonth(fromYear, monthDropYm)) {
          calAssignIdsToMonth(ids, monthDropYm, fromYear, false);
          return;
        }
        if (calCanDropOnMonth(fromYear, ym)) {
          calAssignIdsToMonth(ids, ym, fromYear, true);
          return;
        }
      }
      if (calCanDropOnDay(fromYear, iso)) {
        calAssignIdsToDay(ids, iso, fromYear);
        return;
      }
      if (/^\d{4}-\d{2}-\d{2}$/.test(fromYear)) {
        return;
      }
      if (calMonthBucketAt(dropX, dropY) && calCanDropOnMonth(fromYear, month)) {
        calAssignIdsToMonth(ids, month, fromYear, false);
        return;
      }
      if (year && year !== fromYear) {
        calAssignIdsToYear(ids, year, fromYear);
        return;
      }
      if (undatedBucket && /^\d{4}$/.test(fromYear)) {
        calStampYears(ids, "", fromYear);
        ids.forEach(function (id) {
          calSaveYear(id, "", fromYear);
        });
        return;
      }
      calPaintSelected();
    }
    function calDragMove(event) {
      if (!calDrag) return;
      var dx = event.clientX - calDrag.x;
      var dy = event.clientY - calDrag.y;
      if (!calDrag.moved && (dx * dx + dy * dy) < 64) return;
      if (!calDrag.moved) {
        calDrag.moved = true;
        if (popEl && calDrag.item && popEl.contains(calDrag.item) && typeof calHidePop === "function") calHidePop();
        try { calDrag.item.setPointerCapture(calDrag.pointerId); } catch (err) {}
        (calDrag.items || []).forEach(function (el) {
          if (el) el.classList.add("is-cal-dragging");
        });
        var ghost = calDrag.item.cloneNode(true);
        ghost.classList.add("abh-log-cal-ghost");
        ghost.classList.remove("is-cal-dragging");
        ghost.style.width = calDrag.item.getBoundingClientRect().width + "px";
        if ((calDrag.ids || []).length > 1) {
          var badge = document.createElement("span");
          badge.className = "abh-log-cal-ghost-n";
          badge.textContent = String(calDrag.ids.length);
          ghost.appendChild(badge);
        }
        document.body.appendChild(ghost);
        calDrag.ghost = ghost;
      }
      event.preventDefault();
      calDrag.lastX = event.clientX;
      calDrag.lastY = event.clientY;
      if (calDrag.ghost) {
        calDrag.ghost.style.left = Math.round(event.clientX - calDrag.ox) + "px";
        calDrag.ghost.style.top = Math.round(event.clientY - calDrag.oy) + "px";
      }
      calPaintDropAt(event.clientX, event.clientY);
      calDragAutoScroll(event.clientX, event.clientY);
    }
    function calDragPointerDown(event) {
      if (event.button && event.button !== 0) return;
      if (!event.target || typeof event.target.closest !== "function") return;
      if (event.target.closest(".abh-log-cal-year-clear") || event.target.closest("button.abh-log-cal-more") || event.target.closest(".abh-log-cal-check")) return;
      var handle = event.target.closest(".abh-log-cal-handle");
      if (!handle) return;
      var item = handle.closest(".abh-log-cal-item[data-entry-id]");
      if (!item) return;
      if (!cal.contains(item) && !(popEl && popEl.contains(item))) return;
      var undated = item.closest('.abh-log-cal-bucket[data-kind="undated"]');
      var yearBucket = item.closest('.abh-log-cal-bucket[data-kind="year"]');
      var monthBucket = item.closest('.abh-log-cal-bucket[data-kind="month"]');
      var dayCell = item.closest(".abh-log-cal-day");
      var inPop = !!(popEl && popEl.contains(item));
      if ((!undated || !cal.contains(undated)) && (!yearBucket || !cal.contains(yearBucket)) && (!monthBucket || !cal.contains(monthBucket)) && (!dayCell || !cal.contains(dayCell)) && !inPop) return;
      event.preventDefault();
      var box = item.getBoundingClientRect();
      var entryId = item.getAttribute("data-entry-id") || "";
      var ids = (entryId && calSelected[entryId]) ? calSelectedIds() : (entryId ? [entryId] : []);
      var dragItems = ids.map(function (id) {
        if (item.getAttribute("data-entry-id") === id) return item;
        return cal.querySelector('.abh-log-cal-item[data-entry-id="' + id + '"]');
      }).filter(Boolean);
      if (!dragItems.length && item) dragItems = [item];
      calDrag = {
        item: item,
        items: dragItems,
        ids: ids,
        entryId: entryId,
        watchedAt: calNormAt(item.getAttribute("data-watched-at") || ""),
        pointerId: event.pointerId,
        x: event.clientX,
        y: event.clientY,
        ox: event.clientX - box.left,
        oy: event.clientY - box.top,
        moved: false,
        range: !!event.shiftKey,
        ghost: null,
        lastX: event.clientX,
        lastY: event.clientY,
        scrollDir: 0,
        scrollAmp: 0,
        scrollRaf: 0
      };
      document.addEventListener("pointermove", calDragMove, { passive: false });
      document.addEventListener("pointerup", calEndDrag);
      document.addEventListener("pointercancel", calEndDrag);
    }
    document.addEventListener("pointerdown", function (event) {
      if (!event.target || typeof event.target.closest !== "function") return;
      var down = event.target.closest(".abh-log-cal-item[data-entry-id]");
      calPointerDownId = down ? (down.getAttribute("data-entry-id") || "") : "";
    }, true);
    cal.addEventListener("click", function (event) {
      if (!event.target || typeof event.target.closest !== "function") return;
      var item = event.target.closest(".abh-log-cal-item[data-entry-id]");
      if (item && cal.contains(item) && item.getAttribute("data-cal-dragged") === "1") {
        event.preventDefault();
        event.stopPropagation();
        item.removeAttribute("data-cal-dragged");
      }
    }, true);
    (function focusFromHash() {
      var hash = (location.hash || "").replace(/^#/, "");
      if (!/^day-\d{4}-\d{2}-\d{2}$/.test(hash)) return;
      var iso = hash.slice(4);
      var ym = iso.slice(0, 7);
      if (ym && ym !== month) setMonth(ym);
      var cell = cal.querySelector('.abh-log-cal-day[data-date="' + iso + '"]');
      if (!cell) return;
      cell.classList.add("is-jump");
      cell.scrollIntoView({ block: "nearest" });
    })();
  })();
  if (searchInput && params.get("q") && !searchInput.value) searchInput.value = params.get("q");
  var current = params.get("view") === "viewings" ? "log" : (params.get("view") === "shelf" ? "shelf" : (params.get("watched") === "1" || params.get("loved") === "1" ? "watched" : (params.get("unwatched") === "1" ? "unwatched" : (params.get("tab") || params.get("q") ? "" : "unwatched"))));
  radios.forEach(function (radio) {
    radio.checked = current !== "" && radio.value === current;
  });
  // "Recently watched" is the Watched filter's own sort, so leaving it drops
  // back to the neutral order instead of stranding a sort the All and Someday
  // Stack views no longer offer.
  function nextSortForWatch(filter) {
    var sort = params.get("sort") || sortCurrent || "recent";
    var watchedOnly = ["watched-down", "watched-up"];
    if (filter !== "watched" && watchedOnly.indexOf(sort) !== -1) {
      return "recent";
    }
    if (filter !== "shelf" && sort === "queue") {
      return "recent";
    }
    return sort;
  }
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
  radios.forEach(function (radio) {
    radio.addEventListener("change", function () {
      if (!radio.checked) return;
      var filterEl = document.querySelector(".watch-filter");
      if (radio.value === "log") {
        window.location.href = (filterEl && filterEl.getAttribute("data-log")) || "/library/?view=viewings";
      } else if (radio.value === "shelf") {
        radios.forEach(function (r) {
          r.checked = current !== "" && r.value === current;
        });
        if (typeof window.abhOpenNextUpModal === "function") {
          window.abhOpenNextUpModal();
          return;
        }
        window.location.href = (filterEl && filterEl.getAttribute("data-shelf")) || "/library/?view=shelf";
      } else if (radio.value === "watched") go({ watched: "1", unwatched: null, loved: null, list: null, view: null, sort: "watched-down", offer: null });
      else if (radio.value === "unwatched") {
        var sort = nextSortForWatch("unwatched");
        go({ unwatched: "1", watched: null, loved: null, list: null, view: null, sort: sort, offer: null });
      }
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
