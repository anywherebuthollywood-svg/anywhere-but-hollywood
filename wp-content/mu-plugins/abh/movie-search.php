<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Header / page movie search. Thin UI for catalog search
 * (on-site movies plus TMDB; a TMDB pick creates or finds the movie CPT via
 * abh_ensure_movie_page_from_tmdb()), watched films, the Someday Stack, and
 * the published film writeups on the front feed.
 */
function abh_header_combo_search_markup() {
	$logged     = is_user_logged_in();
	$on_library = function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() );
	$home       = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	$library    = $home;
	if ( $on_library && function_exists( 'abh_library_listing_url' ) ) {
		// Library search always targets the listing, never the calendar.
		$library = abh_library_listing_url( '' );
	}
	$mode = 'catalog';
	if ( $logged && function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() ) {
		$mode = 'featured';
	} elseif ( $logged && $on_library ) {
		$on_journal = function_exists( 'abh_library_is_journal_tab' ) && abh_library_is_journal_tab();
		$other_tab  = ( function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab() )
			|| ( function_exists( 'abh_library_is_shelf' ) && abh_library_is_shelf() )
			|| ( function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view() );
		if ( $on_journal || ( ! $other_tab && (
			( function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter() )
			|| ( function_exists( 'abh_library_is_loved_filter' ) && abh_library_is_loved_filter() )
		) ) ) {
			$mode = 'watched';
		} elseif ( ! $other_tab && function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() ) {
			$mode = 'someday';
		}
	}
	return abh_movie_search_markup(
		array(
			'id'          => 'abh-header-search',
			'combo'       => $logged,
			'mode'        => $mode,
			'library_url' => $library,
		)
	);
}

function abh_movie_search_markup( $args = array() ) {
	$placeholder = isset( $args['placeholder'] ) ? (string) $args['placeholder'] : 'Search (almost) any movie...';
	$id          = isset( $args['id'] ) ? (string) $args['id'] : 'abh-movie-search';
	$combo       = ! empty( $args['combo'] );
	$mode        = isset( $args['mode'] ) && in_array( $args['mode'], array( 'catalog', 'watched', 'someday', 'featured', 'collection' ), true ) ? (string) $args['mode'] : 'catalog';
	if ( ! $combo ) {
		$mode = 'catalog';
	}
	$library_url = isset( $args['library_url'] ) ? (string) $args['library_url'] : ( function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' ) );
	$watched_ph  = isset( $args['watched_placeholder'] ) ? (string) $args['watched_placeholder'] : 'Search Saw it…';
	$someday_ph  = isset( $args['someday_placeholder'] ) ? (string) $args['someday_placeholder'] : 'Search Someday Stack…';
	$feat_ph     = isset( $args['featured_placeholder'] ) ? (string) $args['featured_placeholder'] : 'Search featured films…';
	$coll_ph     = isset( $args['collection_placeholder'] ) ? (string) $args['collection_placeholder'] : 'Search your collection…';
	$value       = isset( $args['value'] ) ? (string) $args['value'] : '';
	$shown_ph    = $placeholder;
	if ( $mode === 'watched' ) {
		$shown_ph = $watched_ph;
	} elseif ( $mode === 'someday' ) {
		$shown_ph = $someday_ph;
	} elseif ( $mode === 'featured' ) {
		$shown_ph = $feat_ph;
	} elseif ( $mode === 'collection' ) {
		$shown_ph = $coll_ph;
	}
	// The compact "Search..." copy suits the member combo box, whose Catalog /
	// Watched / Someday Stack / Featured toggle already names what is being searched. A
	// signed-out box has no toggle, so on mobile it keeps the full catalog
	// placeholder instead.
	$mobile_ph   = $combo ? 'Search...' : $placeholder;
	$input_label = 'Search movies';
	if ( $mode === 'watched' ) {
		$input_label = 'Search Saw it';
	} elseif ( $mode === 'someday' ) {
		$input_label = 'Search Someday Stack';
	} elseif ( $mode === 'featured' ) {
		$input_label = 'Search featured films';
	} elseif ( $mode === 'collection' ) {
		$input_label = 'Search collection';
	}
	$mode_label = 'Catalog';
	if ( $mode === 'watched' ) {
		$mode_label = 'Saw it';
	} elseif ( $mode === 'someday' ) {
		$mode_label = 'Someday Stack';
	} elseif ( $mode === 'featured' ) {
		$mode_label = 'Featured';
	} elseif ( $mode === 'collection' ) {
		$mode_label = 'Collection';
	}

	$ajax        = admin_url( 'admin-ajax.php' );
	$nonce       = wp_create_nonce( 'abh_ensure_movie' );
	$rest        = rest_url( 'abh/v1/search' );
	$lib_rest    = rest_url( 'abh/v1/library' );
	$feat_rest   = rest_url( 'abh/v1/featured' );
	$coll_rest   = rest_url( 'abh/v1/collection' );
	// Cookie-auth REST requests are treated as signed out without this nonce,
	// and the library list is member-only.
	$rest_nonce  = wp_create_nonce( 'wp_rest' );
	// The combo box is a search affordance, not a surface that shows TMDB data,
	// so its dropdown carries neither the notice nor its template.
	$credit      = $combo ? '' : ( function_exists( 'abh_tmdb_attribution_markup' ) ? abh_tmdb_attribution_markup( 'compact' ) : '' );
	$header      = ! empty( $args['header'] ) || $id === 'abh-header-search';
	$form_class  = 'abh-movie-search';
	if ( $combo ) {
		$form_class .= ' is-combo';
	}
	if ( $header ) {
		$form_class .= ' is-header';
	}
	$save_library  = ! empty( $args['save_library'] ) && is_user_logged_in();
	$save_shelf    = '';
	if ( $save_library && isset( $args['save_shelf'] ) ) {
		$try = sanitize_key( (string) $args['save_shelf'] );
		if ( in_array( $try, array( 'loved', 'someday', 'watched' ), true ) ) {
			$save_shelf = $try;
		}
	}
	$save_watched    = $save_library && ( ! empty( $args['save_watched'] ) || $save_shelf === 'watched' || $save_shelf === 'loved' );
	$reload_on_save  = $save_library && ! empty( $args['reload_on_save'] );
	$library_nonce   = $save_library ? wp_create_nonce( 'abh_library' ) : '';
	ob_start();
	?>
<form class="<?php echo esc_attr( $form_class ); ?>" id="<?php echo esc_attr( $id ); ?>" role="search" data-ajax="<?php echo esc_url( $ajax ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-rest="<?php echo esc_url( $rest ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>" data-library-url="<?php echo esc_url( $library_url ); ?>" data-library-rest="<?php echo esc_url( $lib_rest ); ?>" data-featured-rest="<?php echo esc_url( $feat_rest ); ?>" data-collection-rest="<?php echo esc_url( $coll_rest ); ?>" data-rest-nonce="<?php echo esc_attr( $rest_nonce ); ?>" data-catalog-placeholder="<?php echo esc_attr( $placeholder ); ?>" data-watched-placeholder="<?php echo esc_attr( $watched_ph ); ?>" data-someday-placeholder="<?php echo esc_attr( $someday_ph ); ?>" data-featured-placeholder="<?php echo esc_attr( $feat_ph ); ?>" data-collection-placeholder="<?php echo esc_attr( $coll_ph ); ?>" data-catalog-placeholder-mobile="<?php echo esc_attr( $mobile_ph ); ?>" data-watched-placeholder-mobile="Search..." data-someday-placeholder-mobile="Search..." data-featured-placeholder-mobile="Search..." data-collection-placeholder-mobile="Search..."<?php echo $save_library ? ' data-save-library="1" data-library-nonce="' . esc_attr( $library_nonce ) . '"' : ''; ?><?php echo $save_watched ? ' data-save-watched="1"' : ''; ?><?php echo $save_shelf !== '' ? ' data-save-shelf="' . esc_attr( $save_shelf ) . '"' : ''; ?><?php echo $reload_on_save ? ' data-reload-on-save="1"' : ''; ?>>
	<div class="abh-movie-search-sheet">
		<div class="abh-movie-search-sheet-head">
			<button type="button" class="abh-movie-search-close">Cancel</button>
		</div>
		<div class="abh-movie-search-box<?php echo $combo ? ' has-modes' : ''; ?>">
			<div class="abh-movie-search-field">
			<?php if ( $combo ) : ?>
			<div class="abh-search-mode">
				<details class="abh-search-mode-menu" name="abh-header-menus">
					<summary class="<?php echo $mode === 'catalog' ? 'is-catalog' : 'is-' . esc_attr( $mode ); ?>" aria-label="Search in <?php echo esc_attr( $mode_label ); ?>">
						<span class="abh-search-mode-label"><?php echo esc_html( $mode_label ); ?></span>
					</summary>
					<ul>
						<li>
							<button type="button" class="abh-search-mode-opt" data-mode="catalog" aria-pressed="<?php echo $mode === 'catalog' ? 'true' : 'false'; ?>">Catalog</button>
						</li>
						<li>
							<button type="button" class="abh-search-mode-opt" data-mode="someday" aria-pressed="<?php echo $mode === 'someday' ? 'true' : 'false'; ?>">Someday Stack</button>
						</li>
						<li>
							<button type="button" class="abh-search-mode-opt" data-mode="watched" aria-pressed="<?php echo $mode === 'watched' ? 'true' : 'false'; ?>">Saw it</button>
						</li>
						<li>
							<button type="button" class="abh-search-mode-opt" data-mode="featured" aria-pressed="<?php echo $mode === 'featured' ? 'true' : 'false'; ?>">Featured</button>
						</li>
					</ul>
				</details>
			</div>
			<?php endif; ?>
			<div class="abh-movie-search-query">
			<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-q"><?php echo esc_html( $input_label ); ?></label>
			<input type="search" id="<?php echo esc_attr( $id ); ?>-q" name="q" placeholder="<?php echo esc_attr( $shown_ph ); ?>" value="<?php echo esc_attr( $value ); ?>" autocomplete="off" />
			<input type="hidden" name="tmdb_id" value="" />
			<button type="submit" class="abh-movie-search-submit" aria-label="Search"><?php echo function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'search' ) : ''; ?><span class="screen-reader-text">Search</span></button>
			</div>
			</div>
		</div>
		<ul class="abh-movie-search-results" hidden></ul>
		<?php if ( $credit !== '' ) : ?>
		<template class="abh-movie-search-credit-tpl"><?php echo $credit; ?></template>
		<?php endif; ?>
	</div>
</form>
	<?php
	return trim( ob_get_clean() );
}

function abh_movie_search_shortcode() {
	return abh_movie_search_markup();
}
add_shortcode( 'abh_movie_search', 'abh_movie_search_shortcode' );

class ABH_Movie_Search_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct(
			'abh_movie_search',
			'ABH Movie Search',
			array( 'description' => 'TMDB movie search that opens or creates a movie page.' )
		);
	}

	public function widget( $args, $instance ) {
		echo $args['before_widget'];
		echo abh_movie_search_markup();
		echo $args['after_widget'];
	}
}

add_action(
	'widgets_init',
	function () {
		register_widget( 'ABH_Movie_Search_Widget' );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		$css = '
.abh-movie-search{position:relative;margin:0;padding:0;width:100%;}
.abh-movie-search-sheet{position:relative;width:100%;}
.abh-movie-search-sheet-head{display:none;align-items:center;justify-content:flex-start;margin:0 0 10px;}
.abh-movie-search-close{-webkit-appearance:none;appearance:none;margin:0;padding:12px 8px;min-height:44px;border:0;background:transparent;color:#F4C15A;font:inherit;font-size:16px;font-weight:700;line-height:1;cursor:pointer;}
.abh-movie-search-close:hover,.abh-movie-search-close:focus{color:#fff;outline:none;}
.abh-movie-search-box{position:relative;display:flex;align-items:center;gap:0;overflow:visible;background:transparent;border:0;box-shadow:none;min-height:40px;height:40px;box-sizing:border-box;}
.abh-search-mode{display:flex;flex:0 0 auto;align-items:center;margin:0;padding:0 2px 0 4px;height:32px;box-sizing:border-box;overflow:visible;background:transparent;position:relative;}
.abh-movie-search-box.has-modes .abh-search-mode::after{content:"";flex:0 0 1px;width:1px;height:18px;margin:0 6px 0 4px;background:#3d5563;border-radius:1px;}
.abh-search-mode-menu{position:relative;}
.abh-search-mode-menu summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:6px;height:26px;padding:0 22px 0 10px;border:0;border-radius:999px;background:transparent;color:#eef4f8;font:inherit;font-size:12px;font-weight:700;letter-spacing:.02em;line-height:1;position:relative;}
.abh-search-mode-menu summary::-webkit-details-marker{display:none;}
.abh-search-mode-menu summary::after{content:"";position:absolute;right:8px;top:50%;width:0;height:0;border-left:4px solid transparent;border-right:4px solid transparent;border-top:5px solid currentColor;transform:translateY(-40%);}
.abh-search-mode-menu summary:hover,.abh-search-mode-menu summary:focus{color:#F4C15A;outline:none;}
.abh-search-mode-label{white-space:nowrap;color:inherit;}
.abh-movie-search:not([data-mode="catalog"]) .abh-search-mode-menu summary,
.abh-movie-search:not([data-mode="catalog"]) .abh-search-mode-menu summary .abh-search-mode-label{color:#F4C15A!important;}
.abh-movie-search[data-mode="catalog"] .abh-search-mode-menu summary,
.abh-movie-search[data-mode="catalog"] .abh-search-mode-menu summary .abh-search-mode-label{color:#eef4f8;}
.abh-movie-search[data-mode="catalog"] .abh-search-mode-menu summary:hover,
.abh-movie-search[data-mode="catalog"] .abh-search-mode-menu summary:hover .abh-search-mode-label,
.abh-movie-search[data-mode="catalog"] .abh-search-mode-menu summary:focus,
.abh-movie-search[data-mode="catalog"] .abh-search-mode-menu summary:focus .abh-search-mode-label{color:#F4C15A;}
.abh-search-mode-menu ul{position:absolute;z-index:20;left:0;top:calc(100% + 8px);min-width:188px;margin:0;padding:6px 0;list-style:none;background:#1f3442;border:1px solid #C98C28;border-radius:12px;box-shadow:0 12px 28px rgba(0,0,0,.35);}
.abh-search-mode-opt{-webkit-appearance:none!important;appearance:none!important;display:flex!important;align-items:center;gap:8px;width:100%;box-sizing:border-box;margin:0!important;border:0!important;border-radius:0!important;background:transparent!important;padding:8px 14px!important;font-size:14px!important;font-weight:700!important;letter-spacing:.02em;line-height:1.2!important;color:#fff!important;cursor:pointer;font-family:inherit;box-shadow:none!important;outline:none;text-align:left;white-space:nowrap;}
.abh-search-mode-opt:hover,.abh-search-mode-opt:focus{color:#F4C15A!important;background:transparent!important;}
.abh-search-mode-opt[aria-pressed="true"],.abh-search-mode-opt[aria-pressed="true"]:hover,.abh-search-mode-opt[aria-pressed="true"]:focus{color:#F4C15A!important;background:transparent!important;}
.abh-movie-search-field{position:relative;flex:1 1 auto;min-width:0;display:flex;align-items:center;overflow:visible;background:#162129;border:1px solid #3d5563;border-radius:999px!important;min-height:40px;height:40px;box-sizing:border-box;outline:none;}
.abh-movie-search-query{position:relative;flex:1 1 auto;min-width:0;display:flex;align-items:center;height:100%;}
.abh-movie-search-box.has-modes .abh-movie-search-field{padding-left:4px;}
.abh-movie-search-box:focus-within .abh-movie-search-field{border-color:#C98C28;box-shadow:0 0 0 2px rgba(201,140,40,.22);outline:none;}
.abh-movie-search input[type="search"]{flex:1 1 auto;min-width:0;background:transparent!important;border:0!important;border-radius:999px!important;padding:0 88px 0 14px;font-size:16px;line-height:38px;height:38px;width:100%;color:#eef4f8;font-weight:500;box-shadow:none!important;outline:none!important;margin:0;box-sizing:border-box;-webkit-appearance:none;appearance:none;}
.abh-movie-search input[type="search"]:focus,.abh-movie-search input[type="search"]:focus-visible{outline:none!important;box-shadow:none!important;border-radius:999px!important;}
.abh-movie-search-box.has-modes input[type="search"]{padding-left:8px;}
.abh-movie-search input[type="search"]::-webkit-search-decoration,.abh-movie-search input[type="search"]::-webkit-search-cancel-button{-webkit-appearance:none;}
.abh-movie-search input[type="search"]::placeholder{color:#8aa0ac;font-weight:500;opacity:1;}
.abh-movie-search-submit{position:absolute;right:4px;top:50%;transform:translateY(-50%);z-index:4;display:inline-flex!important;align-items:center;justify-content:center;width:36px!important;min-width:36px;height:36px!important;padding:0!important;font-size:0!important;line-height:0!important;color:#e2e8f0!important;overflow:visible;border-radius:999px!important;margin:0!important;border:0!important;background:#2A4657!important;font-weight:700!important;cursor:pointer;box-shadow:none!important;}
.abh-movie-search-submit .abh-library-action-svg{display:block;width:36px;height:36px;overflow:visible;color:inherit;}
.abh-movie-search-submit:hover,.abh-movie-search-submit:focus{color:#F4C15A!important;background:#1f3442!important;filter:none;outline:none;}
/* Same 1.307 / 1.3-scale hairline as the Someday bookmark and Saw it eye.
   Keep opacity at 1 when empty so the mark does not grey beside those chips. */
.abh-movie-search-submit:disabled{opacity:1;cursor:not-allowed;filter:none;}
.abh-movie-search-submit:disabled:hover,.abh-movie-search-submit:disabled:focus{color:#e2e8f0!important;background:#2A4657!important;}
.abh-movie-search-results{position:absolute;left:0;right:0;top:calc(100% + 6px);z-index:9999;margin:0;padding:6px 0;list-style:none;background:#1f3442;border:1px solid #C98C28;border-radius:16px;box-shadow:0 14px 32px rgba(0,0,0,.38);max-height:340px;overflow:auto;}
/* The scope menu and the result list overlap. Whichever was opened last sits
   on top: an open scope menu rises over a result list already showing, and
   focusing the field closes the menu so fresh results are not covered. */
.abh-search-mode-menu[open] ul{z-index:10000;}
.abh-movie-search-results li button{display:flex;align-items:center;gap:10px;width:100%;padding:8px 12px;border:0;background:transparent;text-align:left;cursor:pointer;color:#eef4f8;}
.abh-movie-search-results li button:hover,.abh-movie-search-results li.is-active button{background:#2A4657;}
.abh-movie-search-results img{width:32px;height:48px;object-fit:cover;border-radius:3px;background:#1f3442;flex:0 0 32px;}
.abh-movie-search-results .abh-movie-search-meta{display:flex;flex-direction:column;gap:2px;min-width:0;}
.abh-movie-search-results .abh-movie-search-title{font-weight:700;font-size:13px;line-height:1.25;color:#eef4f8;}
.abh-movie-search-results .abh-movie-search-year{font-size:12px;color:#9aafbb;}
.abh-movie-search-empty,.abh-movie-search-status{padding:10px 12px;font-size:13px;color:#9aafbb;}
.abh-movie-search-status.is-busy{display:flex;align-items:center;gap:9px;color:#eef4f8;}
.abh-movie-search-spin{flex:0 0 auto;width:13px;height:13px;box-sizing:border-box;border:2px solid rgba(244,193,90,.3);border-top-color:#F4C15A;border-radius:50%;animation:abh-movie-search-spin .8s linear infinite;}
@keyframes abh-movie-search-spin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion: reduce){.abh-movie-search-spin{animation:none;border-top-color:rgba(244,193,90,.3);border-left-color:#F4C15A;}}
.abh-movie-search-results .abh-tmdb-credit{border-top:1px solid rgba(244,193,90,.28);padding-top:.5rem;}
.abh-search-try-catalog{border:0;background:none;padding:0;color:#C98C28;font:inherit;font-weight:700;text-decoration:underline;cursor:pointer;}
.abh-search-try-catalog:hover,.abh-search-try-catalog:focus{color:#a5874c;}
body.abh-search-sheet-open{overflow:hidden;}
@media screen and (max-width: 63.9375em){
.abh-movie-search-box,.abh-movie-search-box.has-modes{height:44px;min-height:44px;flex-wrap:nowrap;}
.abh-movie-search-field{flex:1 1 auto;min-width:0;width:auto;height:44px;min-height:44px;}
.abh-movie-search.is-header .abh-movie-search-box.has-modes .abh-search-mode{display:none;}
.abh-movie-search.is-header .abh-movie-search-box.has-modes .abh-movie-search-field{padding-left:0;}
.abh-movie-search.is-header .abh-movie-search-box.has-modes input[type="search"]{padding-left:14px;height:42px;line-height:42px;}
.abh-search-mode{flex:0 0 auto;width:auto;}
.abh-movie-search-box.has-modes .abh-search-mode::after{margin:0 4px 0 2px;}
.abh-movie-search input[type="search"]{padding-right:48px;}
.abh-movie-search-submit{width:36px!important;min-width:36px;height:36px!important;}
.abh-movie-search-submit .abh-library-action-svg{width:36px;height:36px;}
.abh-movie-search.is-header.is-sheet-open{position:fixed;inset:0;z-index:100000;width:auto;height:auto;margin:0;padding:max(10px,env(safe-area-inset-top,0px)) 14px calc(12px + env(safe-area-inset-bottom,0px));background:#10181f;box-sizing:border-box;display:flex;flex-direction:column;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-sheet{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-sheet-head{display:flex;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-box,.abh-movie-search.is-header.is-sheet-open .abh-movie-search-box.has-modes{flex:0 0 auto;height:auto;min-height:0;flex-direction:column;align-items:stretch;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-field{flex-direction:column;align-items:stretch;height:auto;min-height:0;overflow:visible;background:transparent;border:0!important;border-radius:0!important;box-shadow:none;padding:0;gap:10px;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-box.has-modes .abh-search-mode{display:flex;width:100%;height:auto;padding:0;}
.abh-movie-search.is-header.is-sheet-open .abh-search-mode::after{display:none;}
.abh-movie-search.is-header.is-sheet-open .abh-search-mode-menu{width:100%;}
.abh-movie-search.is-header.is-sheet-open .abh-search-mode-menu summary{height:44px;width:100%;box-sizing:border-box;padding:0 28px 0 14px;background:#162129;border:1px solid #3d5563;border-radius:999px;font-size:16px;}
.abh-movie-search.is-header.is-sheet-open .abh-search-mode-menu ul{width:100%;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-query{position:relative;height:44px;background:#162129;border:1px solid #3d5563;border-radius:999px;box-shadow:0 0 0 2px rgba(201,140,40,.22);border-color:#C98C28;}
.abh-movie-search.is-header.is-sheet-open input[type="search"]{height:42px;line-height:42px;padding:0 48px 0 16px;font-size:16px;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-submit{position:absolute;top:50%;right:8px;transform:translateY(-50%);z-index:5;width:36px!important;min-width:36px;height:36px!important;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-submit .abh-library-action-svg{width:36px;height:36px;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-results{position:static;flex:1 1 auto;max-height:none;margin:10px 0 0;padding:4px 0;border:0;border-radius:12px;background:transparent;box-shadow:none;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-results li button{padding:10px 8px;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-results img{width:40px;height:60px;flex-basis:40px;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-results:not([hidden]):has(.abh-movie-search-status.is-busy){display:flex;align-items:center;justify-content:center;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-status.is-busy{font-size:15px;}
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-spin{width:18px;height:18px;}
}
@media screen and (max-width:720px){
.abh-movie-search-submit .abh-library-action-svg,
.abh-movie-search.is-header.is-sheet-open .abh-movie-search-submit .abh-library-action-svg{width:28px;height:28px;}
}
';
		wp_register_style( 'abh-movie-search', false, array(), '1.27' );
		wp_enqueue_style( 'abh-movie-search' );
		wp_add_inline_style( 'abh-movie-search', $css );
	}
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() ) {
			return;
		}
		?>
<script>
(function () {
  function bindSearch(form) {
    if (!form || form.getAttribute("data-abh-bound")) return;
    form.setAttribute("data-abh-bound", "1");
    var input = form.querySelector('input[type="search"]');
    var hidden = form.querySelector('input[name="tmdb_id"]');
    var list = form.querySelector(".abh-movie-search-results");
    var submit = form.querySelector(".abh-movie-search-submit");
    var closeBtn = form.querySelector(".abh-movie-search-close");
    var ajax = form.getAttribute("data-ajax") || "";
    var nonce = form.getAttribute("data-nonce") || "";
    var rest = form.getAttribute("data-rest") || "";
    var libRest = form.getAttribute("data-library-rest") || "";
    var featuredRest = form.getAttribute("data-featured-rest") || "";
    var collectionRest = form.getAttribute("data-collection-rest") || "";
    var restNonce = form.getAttribute("data-rest-nonce") || "";
    var modeMenu = form.querySelector(".abh-search-mode-menu");
    var usesSheet = form.classList.contains("is-header");
    var timer = null;
    var pending = "";
    var items = [];
    var active = -1;

    function currentMode() {
      return form.getAttribute("data-mode") || "catalog";
    }

    function closeModeMenu() {
      if (modeMenu && modeMenu.open) modeMenu.removeAttribute("open");
    }

    function isCompact() {
      return window.matchMedia && window.matchMedia("(max-width: 63.9375em)").matches;
    }

    function sheetOpen() {
      return form.classList.contains("is-sheet-open");
    }

    function modeLabel(mode) {
      if (mode === "watched") return "Saw it";
      if (mode === "someday") return "Someday Stack";
      if (mode === "featured") return "Featured";
      if (mode === "collection") return "Collection";
      return "Catalog";
    }

    function isShelfMode(mode) {
      return mode === "watched" || mode === "someday";
    }

    function placeholderFor(mode) {
      var compact = isCompact() && !sheetOpen();
      if (mode === "watched") {
        return (compact && form.getAttribute("data-watched-placeholder-mobile")) || form.getAttribute("data-watched-placeholder") || "";
      }
      if (mode === "someday") {
        return (compact && form.getAttribute("data-someday-placeholder-mobile")) || form.getAttribute("data-someday-placeholder") || "";
      }
      if (mode === "featured") {
        return (compact && form.getAttribute("data-featured-placeholder-mobile")) || form.getAttribute("data-featured-placeholder") || "";
      }
      if (mode === "collection") {
        return (compact && form.getAttribute("data-collection-placeholder-mobile")) || form.getAttribute("data-collection-placeholder") || "";
      }
      return (compact && form.getAttribute("data-catalog-placeholder-mobile")) || form.getAttribute("data-catalog-placeholder") || "";
    }

    function applyPlaceholder() {
      if (!input) return;
      var ph = placeholderFor(currentMode());
      if (ph) input.placeholder = ph;
    }

    function openSheet() {
      if (document.body.classList.contains("is-abh-header-search")) {
        applyPlaceholder();
        return;
      }
      if (!usesSheet || !isCompact() || sheetOpen()) {
        applyPlaceholder();
        return;
      }
      form.classList.add("is-sheet-open");
      form.setAttribute("aria-modal", "true");
      document.body.classList.add("abh-search-sheet-open");
      applyPlaceholder();
    }

    function closeSheet() {
      if (!sheetOpen()) return;
      form.classList.remove("is-sheet-open");
      form.removeAttribute("aria-modal");
      document.body.classList.remove("abh-search-sheet-open");
      hideList();
      applyPlaceholder();
      if (input) input.blur();
    }

    function setMode(mode) {
      if (mode !== "watched" && mode !== "someday" && mode !== "featured" && mode !== "collection") mode = "catalog";
      form.setAttribute("data-mode", mode);
      form.querySelectorAll(".abh-search-mode-opt").forEach(function (btn) {
        btn.setAttribute("aria-pressed", btn.getAttribute("data-mode") === mode ? "true" : "false");
      });
      var summary = form.querySelector(".abh-search-mode-menu summary");
      var label = form.querySelector(".abh-search-mode-label");
      if (label) label.textContent = modeLabel(mode);
      if (summary) {
        summary.classList.toggle("is-watched", mode === "watched");
        summary.classList.toggle("is-someday", mode === "someday");
        summary.classList.toggle("is-featured", mode === "featured");
        summary.classList.toggle("is-collection", mode === "collection");
        summary.classList.toggle("is-catalog", mode === "catalog");
        summary.setAttribute("aria-label", "Search in " + modeLabel(mode));
      }
      closeModeMenu();
      applyPlaceholder();
      hideList();
      if (submit) submit.disabled = !(input && (input.value || "").trim());
    }

    form.querySelectorAll(".abh-search-mode-opt").forEach(function (btn) {
      btn.addEventListener("click", function () {
        setMode(btn.getAttribute("data-mode"));
        if (input) input.focus();
      });
    });
    if (closeBtn) {
      closeBtn.addEventListener("click", function () {
        closeSheet();
      });
    }

    function hideList() {
      if (list) {
        list.hidden = true;
        list.removeAttribute("aria-busy");
      }
      items = [];
      active = -1;
    }

    // A status row is either an answer ("No movies found.") or work in
    // progress. Only the second gets the spinner: a ring turning beside a
    // finished sentence reads as a page that never settled.
    function showStatus(text, busy) {
      if (!list) return;
      if (busy) list.setAttribute("aria-busy", "true");
      else list.removeAttribute("aria-busy");
      list.innerHTML = '<li class="abh-movie-search-status' + (busy ? " is-busy" : "") + '"' +
        (busy ? ' role="status"' : "") + ">" +
        (busy ? '<span class="abh-movie-search-spin" aria-hidden="true"></span>' : "") +
        text + "</li>";
      list.hidden = false;
    }

    // The providers behind a search, and the details behind a picked film,
    // can take a few seconds. Hold the row the results will land in, so the
    // wait is visible and the dropdown does not blink out from under the tap.
    function showBusy(text) {
      items = [];
      active = -1;
      showStatus(text, true);
    }

    function creditHtml() {
      var tpl = form.querySelector(".abh-movie-search-credit-tpl");
      return tpl ? '<li class="abh-movie-search-credit">' + tpl.innerHTML + "</li>" : "";
    }

    function render(rows, mode) {
      var shelf = isShelfMode(mode);
      var featured = mode === "featured";
      var collection = mode === "collection";
      items = rows || [];
      active = -1;
      if (!list) return;
      list.removeAttribute("aria-busy");
      if (!items.length) {
        var empty = mode === "watched" ? "Nothing in Saw it matches." : (mode === "someday" ? "Nothing in the Someday Stack matches." : (featured ? "No featured films found." : (collection ? "No collection matches." : "No movies found.")));
        list.innerHTML = '<li class="abh-movie-search-empty">' + empty + "</li>" + (shelf || featured || collection ? "" : creditHtml());
        list.hidden = false;
        return;
      }
      list.innerHTML = items.map(function (row, i) {
        var title = (row.title || "Untitled").replace(/</g, "&lt;");
        var year = row.year ? String(row.year).replace(/</g, "&lt;") : "";
        var posterUrl = row.poster_url || row.poster || "";
        var poster = posterUrl ? '<img src="' + String(posterUrl).replace(/"/g, "&quot;") + '" alt="">' : "";
        return '<li data-index="' + i + '"><button type="button">' + poster + '<span class="abh-movie-search-meta"><span class="abh-movie-search-title">' + title + '</span><span class="abh-movie-search-year">' + year + "</span></span></button></li>";
      }).join("") + (shelf || featured || collection ? "" : creditHtml());
      list.hidden = false;
    }

    function logCatalogSearch(tmdbId) {
      tmdbId = String(tmdbId || "").replace(/\D/g, "");
      if (!tmdbId || !ajax || !nonce) return;
      var body = new URLSearchParams();
      body.set("action", "abh_social_search");
      body.set("nonce", nonce);
      body.set("tmdb_id", tmdbId);
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        keepalive: true,
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).catch(function () {});
    }

    function ensureAndGo(tmdbId) {
      tmdbId = String(tmdbId || "").replace(/\D/g, "");
      if (!tmdbId || tmdbId === pending) return;
      pending = tmdbId;
      if (submit) submit.disabled = true;
      showBusy("Loading film details…");
      var body = new URLSearchParams();
      body.set("action", "abh_ensure_movie");
      body.set("nonce", nonce);
      body.set("tmdb_id", tmdbId);
      body.set("source", "search");
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (data && data.success && data.data && data.data.url) {
          window.location.href = data.data.url;
          return;
        }
        pending = "";
        if (submit) submit.disabled = false;
        showStatus("Could not load that movie.");
      }).catch(function () {
        pending = "";
        if (submit) submit.disabled = false;
        showStatus("Could not load that movie.");
      });
    }

    function ensureAndSave(tmdbId, title) {
      tmdbId = String(tmdbId || "").replace(/\D/g, "");
      var libNonce = form.getAttribute("data-library-nonce") || "";
      if (!tmdbId || tmdbId === pending || !libNonce) return;
      var shelf = form.getAttribute("data-save-shelf") || "";
      if (shelf === "someday" && (form.getAttribute("data-skip-tmdb") || "") === tmdbId) {
        hideList();
        form.dispatchEvent(new CustomEvent("abh-library-pick", {
          bubbles: true,
          detail: { tmdbId: tmdbId, title: title || "", skipped: true }
        }));
        return;
      }
      pending = tmdbId;
      if (submit) submit.disabled = true;
      showBusy("Saving…");
      var ensureBody = new URLSearchParams();
      ensureBody.set("action", "abh_ensure_movie");
      ensureBody.set("nonce", nonce);
      ensureBody.set("tmdb_id", tmdbId);
      ensureBody.set("source", "search");
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: ensureBody.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          throw new Error("ensure");
        }
        var saveBody = new URLSearchParams();
        saveBody.set("action", "abh_save_library");
        saveBody.set("nonce", libNonce);
        saveBody.set("tmdb_id", tmdbId);
        if (document.body.classList.contains("abh-front-page")) {
          saveBody.set("return_recent", "1");
        }
        if (shelf === "loved") {
          saveBody.set("watched", "1");
          saveBody.set("queued", "0");
          saveBody.set("loved", "1");
        } else if (shelf === "someday") {
          saveBody.set("watched", "0");
          saveBody.set("queued", "0");
        } else if (form.getAttribute("data-save-watched") === "1") {
          saveBody.set("watched", "1");
          saveBody.set("queued", "0");
        }
        return fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: saveBody.toString()
        });
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (data && data.success) {
          pending = "";
          if (submit) submit.disabled = false;
          hideList();
          if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(data.data);
          form.dispatchEvent(new CustomEvent("abh-library-pick", {
            bubbles: true,
            detail: { tmdbId: tmdbId, title: title || "" }
          }));
          if (form.getAttribute("data-reload-on-save") === "1") {
            window.location.reload();
          }
          return;
        }
        throw new Error("save");
      }).catch(function () {
        pending = "";
        if (submit) submit.disabled = false;
        showStatus("Could not save that movie.");
      });
    }

    function search(query) {
      query = (query || "").trim();
      if (query.length < 2) {
        hideList();
        return;
      }
      showBusy("Searching…");
      fetch(rest + (rest.indexOf("?") === -1 ? "?" : "&") + "query=" + encodeURIComponent(query), {
        credentials: "same-origin"
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (currentMode() !== "catalog" || (input.value || "").trim() !== query) return;
        render(Array.isArray(data) ? data : [], "catalog");
      }).catch(function () {
        showStatus("Could not search movies.");
      });
    }

    // Library mode suggests the member's own rows. The endpoint is member-only,
    // so it needs the REST nonce: core treats a cookie request without one as
    // signed out.
    function searchShelf(query, mode) {
      query = (query || "").trim();
      if (!libRest || query.length < 2) {
        hideList();
        return;
      }
      showBusy("Searching…");
      var watched = mode === "watched" ? "1" : "0";
      fetch(libRest + (libRest.indexOf("?") === -1 ? "?" : "&") + "q=" + encodeURIComponent(query) + "&per_page=8&watched=" + watched, {
        credentials: "same-origin",
        headers: { "X-WP-Nonce": restNonce }
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (currentMode() !== mode || (input.value || "").trim() !== query) return;
        render(Array.isArray(data) ? data : [], mode);
      }).catch(function () {
        showStatus(mode === "watched" ? "Could not search Saw it." : "Could not search Someday Stack.");
      });
    }

    function searchCollection(query) {
      query = (query || "").trim();
      if (!collectionRest || query.length < 2) {
        hideList();
        return;
      }
      showBusy("Searching…");
      fetch(collectionRest + (collectionRest.indexOf("?") === -1 ? "?" : "&") + "query=" + encodeURIComponent(query) + "&per_page=8", {
        credentials: "same-origin",
        headers: { "X-WP-Nonce": restNonce }
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (currentMode() !== "collection" || (input.value || "").trim() !== query) return;
        render(Array.isArray(data) ? data : [], "collection");
      }).catch(function () {
        showStatus("Could not search your collection.");
      });
    }

    // Featured mode searches the published film writeups that make up the
    // front-page feed. Those rows already have a permalink; nothing is resolved.
    function searchFeatured(query) {
      query = (query || "").trim();
      if (!featuredRest || query.length < 2) {
        hideList();
        return;
      }
      showBusy("Searching…");
      fetch(featuredRest + (featuredRest.indexOf("?") === -1 ? "?" : "&") + "query=" + encodeURIComponent(query) + "&per_page=8", {
        credentials: "same-origin"
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (currentMode() !== "featured" || (input.value || "").trim() !== query) return;
        render(Array.isArray(data) ? data : [], "featured");
      }).catch(function () {
        showStatus("Could not search featured films.");
      });
    }

    function choose(index) {
      var row = items[index];
      if (!row) return;
      if (isShelfMode(currentMode())) {
        var dest = row.permalink || row.entry_url || "";
        if (!dest && row.entry_id) {
          var base = form.getAttribute("data-library-url") || "/library/";
          dest = base.replace(/\/?$/, "/") + "entry/" + row.entry_id + "/";
        }
        hideList();
        if (dest) window.location.href = dest;
        return;
      }
      if (currentMode() === "featured" || currentMode() === "collection") {
        var dest = row.permalink || row.url || "";
        hideList();
        logCatalogSearch(row.id || row.tmdb || "");
        if (dest) window.location.href = dest;
        return;
      }
      if (hidden) hidden.value = row.id;
      if (input) input.value = row.title + (row.year ? " (" + row.year + ")" : "");
      hideList();
      var label = row.title + (row.year ? " (" + row.year + ")" : "");
      if (form.getAttribute("data-save-library") === "1") {
        ensureAndSave(row.id, label);
        return;
      }
      logCatalogSearch(row.id);
      if (row.permalink) {
        window.location.href = row.permalink;
        return;
      }
      ensureAndGo(row.id);
    }

    if (input) {
      input.addEventListener("focus", function () {
        closeModeMenu();
        openSheet();
      });
      input.addEventListener("input", function () {
        if (hidden) hidden.value = "";
        if (submit) submit.disabled = !(input.value || "").trim();
        clearTimeout(timer);
        timer = setTimeout(function () {
          if (isShelfMode(currentMode())) {
            searchShelf(input.value, currentMode());
            return;
          }
          if (currentMode() === "featured") {
            searchFeatured(input.value);
            return;
          }
          if (currentMode() === "collection") {
            searchCollection(input.value);
            return;
          }
          search(input.value);
        }, 250);
      });
      input.addEventListener("keydown", function (e) {
        if (!list || list.hidden) return;
        if (e.key === "ArrowDown") {
          e.preventDefault();
          active = Math.min(items.length - 1, active + 1);
        } else if (e.key === "ArrowUp") {
          e.preventDefault();
          active = Math.max(0, active - 1);
        } else if (e.key === "Enter" && active >= 0) {
          e.preventDefault();
          choose(active);
          return;
        } else if (e.key === "Escape") {
          if (sheetOpen()) closeSheet();
          else hideList();
          return;
        } else {
          return;
        }
        Array.prototype.forEach.call(list.querySelectorAll("li[data-index]"), function (li, i) {
          li.classList.toggle("is-active", i === active);
        });
      });
    }
    if (list) {
      list.addEventListener("mousedown", function (e) {
        var li = e.target.closest("li[data-index]");
        if (!li) return;
        e.preventDefault();
        choose(parseInt(li.getAttribute("data-index"), 10));
      });
    }
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      if (isShelfMode(currentMode())) {
        var q = ((input && input.value) || "").trim();
        if (!q) return;
        var base = form.getAttribute("data-library-url") || "/library/";
        var next = new URL(base, window.location.origin);
        next.searchParams.delete("watched");
        next.searchParams.delete("unwatched");
        if (currentMode() === "watched") next.searchParams.set("watched", "1");
        else next.searchParams.set("unwatched", "1");
        next.searchParams.set("q", q);
        window.location.href = next.pathname + next.search + next.hash;
        return;
      }
      if (currentMode() === "featured") {
        var featuredQuery = ((input && input.value) || "").trim();
        if (!featuredQuery) return;
        if (items.length) {
          choose(active >= 0 ? active : 0);
          return;
        }
        searchFeatured(featuredQuery);
        return;
      }
      if (currentMode() === "collection") {
        var collectionQuery = ((input && input.value) || "").trim();
        if (!collectionQuery) return;
        if (items.length) {
          choose(active >= 0 ? active : 0);
          return;
        }
        searchCollection(collectionQuery);
        return;
      }
      var tmdbId = hidden && hidden.value;
      if (tmdbId && /^\d+$/.test(tmdbId)) {
        ensureAndGo(tmdbId);
        return;
      }
      if (items.length) {
        choose(active >= 0 ? active : 0);
        return;
      }
      search(input ? input.value : "");
    });
    if (submit) submit.disabled = !(input && (input.value || "").trim());
    applyPlaceholder();
    if (window.matchMedia) {
      var mq = window.matchMedia("(max-width: 63.9375em)");
      var onBreak = function () {
        if (!isCompact()) closeSheet();
        applyPlaceholder();
      };
      if (mq.addEventListener) mq.addEventListener("change", onBreak);
      else if (mq.addListener) mq.addListener(onBreak);
    }
    document.addEventListener("click", function (e) {
      if (!form.contains(e.target)) hideList();
    });
  }

  document.addEventListener("click", function (e) {
    var btn = e.target && e.target.closest ? e.target.closest(".abh-search-try-catalog") : null;
    if (!btn) return;
    e.preventDefault();
    var form = document.querySelector(".header-library-invite form.abh-movie-search");
    if (!form) form = document.querySelector("form.abh-movie-search");
    if (!form) return;
    var input = form.querySelector('input[type="search"]');
    var q = btn.getAttribute("data-q") || "";
    var modeBtn = form.querySelector('.abh-search-mode-opt[data-mode="catalog"]');
    if (modeBtn) modeBtn.click();
    else form.setAttribute("data-mode", "catalog");
    if (input) {
      input.value = q;
      input.focus();
      input.dispatchEvent(new Event("input", { bubbles: true }));
    }
  });

  function bindAll() {
    document.querySelectorAll("form.abh-movie-search").forEach(bindSearch);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindAll);
  } else {
    bindAll();
  }
})();
</script>
		<?php
	},
	80
);
