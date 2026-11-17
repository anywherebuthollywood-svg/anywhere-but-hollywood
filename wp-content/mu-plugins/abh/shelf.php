<?php
/**
 * ABH Shelf — VHS-style Next Up.
 *
 * Shortcode: [abh_shelf]
 * Next Up as standing cardboard sleeves on a wooden board. 3D lives on a
 * stage that does not scroll, because overflow on the perspective parent
 * flattens the spines into nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_shelf_collect_items() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	$result = abh_library_query(
		array(
			'user_id'  => get_current_user_id(),
			'watched'  => 'saved',
			'sort'     => 'queue',
			'per_page' => 6,
			'page'     => 1,
		)
	);
	$items = array();
	if ( ! empty( $result['items'] ) ) {
		foreach ( $result['items'] as $row ) {
			$payload = function_exists( 'abh_library_item_payload' ) ? abh_library_item_payload( $row ) : null;
			if ( $payload ) {
				$items[] = $payload;
			}
		}
	}
	return $items;
}

/**
 * Six Picks for the home shelf when Next Up is empty.
 *
 * Uses the member's current Picks desk, then a catalog-only recommend, then a
 * shuffled sample of high-vote films so a new account still sees tapes.
 *
 * @return array<int,array<string,mixed>>
 */
function abh_home_picks_meta_key() {
	return 'abh_home_picks_row';
}

function abh_home_picks_is_slot( $item ) {
	if ( ! is_array( $item ) ) {
		return true;
	}
	if ( ! empty( $item['slot'] ) ) {
		return true;
	}
	$id = isset( $item['id'] ) ? (int) $item['id'] : ( isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0 );
	return $id < 1 && empty( $item['title'] ) && empty( $item['poster'] );
}

function abh_home_picks_read( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, abh_home_picks_meta_key(), true );
	return is_array( $raw ) && ! empty( $raw['items'] ) && is_array( $raw['items'] ) ? $raw['items'] : array();
}

function abh_home_picks_write( $user_id, $items ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	$slots = array();
	foreach ( array_slice( array_values( (array) $items ), 0, 6 ) as $item ) {
		$slots[] = abh_home_picks_is_slot( $item ) ? array( 'slot' => 1 ) : $item;
	}
	while ( count( $slots ) < 6 ) {
		$slots[] = array( 'slot' => 1 );
	}
	update_user_meta(
		$user_id,
		abh_home_picks_meta_key(),
		array(
			'items' => $slots,
			'at'    => time(),
		)
	);
}

function abh_home_picks_clear( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id > 0 ) {
		delete_user_meta( $user_id, abh_home_picks_meta_key() );
	}
}

function abh_home_picks_hole( $user_id, $movie_id, $index = 0 ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	$index    = max( 0, min( 5, (int) $index ) );
	if ( $user_id < 1 ) {
		return;
	}
	$slots = abh_home_picks_read( $user_id );
	if ( ! $slots ) {
		return;
	}
	$slots = array_values( $slots );
	while ( count( $slots ) < 6 ) {
		$slots[] = array( 'slot' => 1 );
	}
	$at = $index;
	if ( isset( $slots[ $index ] ) && ! abh_home_picks_is_slot( $slots[ $index ] ) ) {
		$id = isset( $slots[ $index ]['id'] ) ? (int) $slots[ $index ]['id'] : ( isset( $slots[ $index ]['movie_post_id'] ) ? (int) $slots[ $index ]['movie_post_id'] : 0 );
		if ( $movie_id > 0 && $id > 0 && $id !== $movie_id ) {
			$at = null;
		}
	}
	if ( $at === null && $movie_id > 0 ) {
		foreach ( $slots as $i => $item ) {
			$id = is_array( $item ) && isset( $item['id'] ) ? (int) $item['id'] : ( is_array( $item ) && isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0 );
			if ( $id === $movie_id ) {
				$at = $i;
				break;
			}
		}
	}
	if ( $at === null ) {
		$at = $index;
	}
	$slots[ $at ] = array( 'slot' => 1 );
	abh_home_picks_write( $user_id, $slots );
}

function abh_home_picks_place( $user_id, $item, $index = 0 ) {
	$user_id = (int) $user_id;
	$index   = max( 0, min( 5, (int) $index ) );
	if ( $user_id < 1 || ! is_array( $item ) ) {
		return;
	}
	$slots = abh_home_picks_read( $user_id );
	$slots = array_values( (array) $slots );
	while ( count( $slots ) < 6 ) {
		$slots[] = array( 'slot' => 1 );
	}
	$slots[ $index ] = $item;
	abh_home_picks_write( $user_id, $slots );
}

function abh_shelf_picks_items( $fresh = false ) {
	if ( ! is_user_logged_in() ) {
		return array();
	}
	$user_id      = get_current_user_id();
	$raw          = array();
	$from_layout  = false;
	if ( $fresh && function_exists( 'abh_taste_clear_desk' ) ) {
		abh_taste_clear_desk( $user_id );
		abh_home_picks_clear( $user_id );
	}
	if ( ! $fresh ) {
		$raw = abh_home_picks_read( $user_id );
		if ( $raw ) {
			$from_layout = true;
			if ( function_exists( 'abh_taste_library_owned' ) && function_exists( 'abh_taste_item_is_owned' ) ) {
				$owned   = abh_taste_library_owned( $user_id );
				$changed = false;
				foreach ( $raw as $i => $item ) {
					if ( abh_home_picks_is_slot( $item ) ) {
						continue;
					}
					if ( abh_taste_item_is_owned( $item, $owned ) ) {
						$raw[ $i ] = array( 'slot' => 1 );
						$changed     = true;
					}
				}
				if ( $changed ) {
					abh_home_picks_write( $user_id, $raw );
				}
			}
		}
	}
	if ( ! $raw && function_exists( 'abh_taste_read_desk' ) ) {
		$raw = abh_taste_read_desk( $user_id );
	}
	$profile = function_exists( 'abh_taste_profile' ) ? abh_taste_profile( $user_id ) : array();
	$has_taste = ! empty( $profile['positives'] );
	if ( ! $raw && $has_taste && function_exists( 'abh_taste_recommend' ) ) {
		$got = abh_taste_recommend( $user_id, 6, (bool) $fresh, false );
		$raw = isset( $got['items'] ) && is_array( $got['items'] ) ? $got['items'] : array();
	}
	if ( count( (array) $raw ) < 6 && ( $fresh || ! $raw ) ) {
		$have = array();
		foreach ( (array) $raw as $item ) {
			if ( ! empty( $item['id'] ) ) {
				$have[ (int) $item['id'] ] = true;
			}
		}
		foreach ( abh_shelf_popular_taste_items( $user_id, 12 ) as $item ) {
			$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( $id < 1 || isset( $have[ $id ] ) ) {
				continue;
			}
			$raw[]         = $item;
			$have[ $id ] = true;
			if ( count( $raw ) >= 6 ) {
				break;
			}
		}
		if ( $raw && function_exists( 'abh_taste_write_desk' ) ) {
			abh_taste_write_desk( $user_id, $raw );
		}
	}
	$items = array();
	$have  = array();
	foreach ( array_slice( (array) $raw, 0, 6 ) as $item ) {
		if ( $from_layout && abh_home_picks_is_slot( $item ) ) {
			$items[] = array( 'slot' => 1 );
			continue;
		}
		if ( ! is_array( $item ) ) {
			if ( $from_layout ) {
				$items[] = array( 'slot' => 1 );
			}
			continue;
		}
		$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
		$poster = isset( $item['poster'] ) ? (string) $item['poster'] : '';
		if ( $title === '' || $poster === '' ) {
			if ( $from_layout ) {
				$items[] = array( 'slot' => 1 );
			}
			continue;
		}
		$post_id = isset( $item['id'] ) ? (int) $item['id'] : ( isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0 );
		$tmdb    = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		$link    = isset( $item['url'] ) ? (string) $item['url'] : '';
		if ( $link === '' && $post_id > 0 ) {
			$got = get_permalink( $post_id );
			$link = is_string( $got ) ? $got : '';
		}
		if ( $post_id > 0 ) {
			$have[ $post_id ] = true;
		}
		$items[] = abh_shelf_pick_payload( $item, $post_id, $tmdb, $title, $poster, $link );
		if ( count( $items ) >= 6 ) {
			break;
		}
	}
	if ( count( $items ) < 6 && ! $from_layout && ( $fresh || ! $items ) ) {
		foreach ( abh_shelf_popular_taste_items( $user_id, 18 ) as $item ) {
			$post_id = isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( $post_id > 0 && isset( $have[ $post_id ] ) ) {
				continue;
			}
			$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
			$poster = isset( $item['poster'] ) ? (string) $item['poster'] : '';
			if ( $title === '' || $poster === '' ) {
				continue;
			}
			$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
			$link = isset( $item['url'] ) ? (string) $item['url'] : '';
			if ( $link === '' && $post_id > 0 ) {
				$got  = get_permalink( $post_id );
				$link = is_string( $got ) ? $got : '';
			}
			$have[ $post_id ] = true;
			$items[]          = abh_shelf_pick_payload( $item, $post_id, $tmdb, $title, $poster, $link );
			if ( count( $items ) >= 6 ) {
				break;
			}
		}
		if ( $items && function_exists( 'abh_taste_write_desk' ) ) {
			abh_taste_write_desk( $user_id, $raw );
		}
	}
	if ( $items && ! $from_layout ) {
		abh_home_picks_write( $user_id, $items );
	}
	return $items;
}

function abh_shelf_pick_payload( $item, $post_id, $tmdb, $title, $poster, $link ) {
	$reasons = array();
	if ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) {
		$reasons = $item['reasons'];
	} elseif ( ! empty( $item['reason'] ) ) {
		$reasons = array( $item['reason'] );
	}
	$trailer = isset( $item['trailer'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $item['trailer'] ) : '';
	if ( $trailer === '' && $post_id > 0 ) {
		$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post_id, 'cf_trailer_key', true ) );
	}
	return array(
		'entry_id'      => 0,
		'movie_post_id' => (int) $post_id,
		'tmdb'          => (string) $tmdb,
		'title'         => (string) $title,
		'year'          => isset( $item['year'] ) ? (string) $item['year'] : '',
		'poster'        => (string) $poster,
		'permalink'     => (string) $link,
		'entry_url'     => (string) $link,
		'reasons'       => $reasons,
		'seed'          => ! empty( $item['seed'] ) ? (int) $item['seed'] : 0,
		'trailer'       => $trailer,
	);
}

add_action(
	'wp_ajax_abh_shelf_picks_more',
	static function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		if ( isset( $_POST['hide'] ) && function_exists( 'abh_taste_hide' ) ) {
			$user_id = get_current_user_id();
			$raw     = wp_unslash( $_POST['hide'] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$raw = is_array( $try ) ? $try : explode( ',', $raw );
			}
			foreach ( (array) $raw as $id ) {
				$id = (int) $id;
				if ( $id > 0 ) {
					abh_taste_hide( $user_id, $id );
				}
			}
		}
		$items = abh_shelf_picks_items( true );
		wp_send_json_success(
			array(
				'html' => $items ? abh_shelf_boxes_html( $items, 'picks' ) : '',
			)
		);
	}
);

/**
 * A shuffled handful of high-vote catalog films for members with no taste yet.
 *
 * Picks refuse an empty profile, so a new account would otherwise get a blank
 * Next Up rail. Vote count is the catalog's popularity signal; the pool is
 * cached, the six that land are drawn per request so the row is not a ranking.
 *
 * @return array<int,array<string,mixed>>
 */
function abh_shelf_popular_taste_items( $user_id, $limit = 6 ) {
	return function_exists( 'abh_taste_popular_items' )
		? abh_taste_popular_items( $user_id, $limit )
		: array();
}

function abh_shelf_next_href() {
	return function_exists( 'abh_library_listing_url' )
		? abh_library_listing_url( 'saved' )
		: add_query_arg( 'list', 'saved', home_url( '/library/' ) );
}

function abh_shelf_assets() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;

	$css = <<<'CSS'
<style id="abh-shelf-css">
.abh-shelf{
	--abh-shelf-gold:#F4C15A;
	--abh-shelf-wood:#4a2c16;
	--abh-shelf-wood-hi:#6b4224;
	--abh-shelf-wood-mid:#3a2112;
	--abh-shelf-wood-lo:#160c06;
	--abh-kraft:#c4a57a;
	--abh-kraft-hi:#d8c09a;
	--abh-kraft-lo:#8a6a42;
	--abh-vhs-w:128px;
	--abh-vhs-h:192px;
	--abh-vhs-d:26px;
	--abh-vhs-r:3px;
	--abh-spine:#141414;
	--abh-spine-ink:#f4efe2;
	width:100%;
	max-width:960px;
	margin:8px auto 36px;
	padding:0 16px;
	box-sizing:border-box;
}
.abh-shelf-label{
	margin:0 0 4px;
	color:var(--abh-shelf-gold);
	font-size:.78rem;
	font-weight:800;
	letter-spacing:.16em;
	text-transform:uppercase;
	text-align:center;
}
.abh-shelf.is-someday{
	max-width:1080px;
	margin:4px auto 18px;
	padding:0;
}
.abh-shelf.is-someday .abh-shelf-someday-rail{
	display:flex;
	align-items:center;
	justify-content:center;
	gap:12px 22px;
	width:100%;
	box-sizing:border-box;
}
.abh-shelf.is-someday .abh-shelf-stage,
.abh-shelf.is-someday .abh-shelf-empty{flex:0 1 auto;min-width:0;margin:0;}
.abh-shelf.is-someday .abh-shelf-row{padding-bottom:72px;}
.abh-shelf.is-someday .abh-shelf-caption{z-index:4;}
.abh-shelf-rail-conjure{appearance:none;-webkit-appearance:none;flex:0 0 auto;display:flex;flex-direction:column;align-items:center;justify-content:center;width:92px;height:92px;margin:0;padding:8px;border:0;border-radius:50%;background:#F4C15A;color:#141c22;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.28);text-decoration:none;transition:opacity .15s,transform .15s;}
.abh-shelf-rail-conjure .abh-conjure-wand{display:block;width:40px;height:40px;flex:0 0 40px;color:#141c22;}
.abh-shelf-rail-conjure:hover,.abh-shelf-rail-conjure:focus-visible{opacity:.92;transform:scale(1.04);outline:none;color:#141c22;}
.abh-shelf-stage{
	perspective:1400px;
	perspective-origin:62% 72%;
	overflow:visible;
}
.abh-shelf-row{
	display:flex;
	align-items:flex-end;
	justify-content:center;
	gap:-20px;
	margin:0;
	padding:36px 40px 0 56px;
	transform-style:preserve-3d;
}
.abh-shelf-box{
	position:relative;
	flex:0 0 var(--abh-vhs-w);
	width:var(--abh-vhs-w);
	height:var(--abh-vhs-h);
	transform-style:preserve-3d;
	transform:rotateX(2deg) rotateY(28deg) translateY(1px);
	transform-origin:50% 100%;
	transition:transform .35s cubic-bezier(.2,.8,.2,1);
	cursor:pointer;
	text-decoration:none;
	color:inherit;
	z-index:1;
	-webkit-user-drag:none;
	user-select:none;
}
.abh-shelf.is-sortable .abh-shelf-box{cursor:grab;}
.abh-shelf.is-sortable .abh-shelf-box.is-dragging{opacity:.55;cursor:grabbing;z-index:30;}
.abh-shelf.is-sortable.is-sorting{cursor:grabbing;}
.abh-shelf.is-sortable .abh-shelf-box img{-webkit-user-drag:none;user-select:none;}
.abh-shelf-drag-ghost.is-flying{z-index:100140;}
body.abh-dropping-stack .abh-library-grid,
body.abh-dropping-stack .library-search-empty{
	box-shadow:inset 0 0 0 2px rgba(244,193,90,.55);
	border-radius:10px;
}
.movie-tile.is-from-shelf{animation:abh-from-shelf .38s ease;}
@keyframes abh-from-shelf{
	from{opacity:0;transform:scale(.92);}
	to{opacity:1;transform:none;}
}
.abh-shelf-box:nth-child(1){--abh-vhs-r:2px;}
.abh-shelf-box:nth-child(2){z-index:2;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(27deg) translateY(1px);}
.abh-shelf-box:nth-child(3){z-index:3;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(26deg) translateY(1px);}
.abh-shelf-box:nth-child(4){z-index:4;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(26deg) translateY(1px);}
.abh-shelf-box:nth-child(5){z-index:5;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(25deg) translateY(1px);}
.abh-shelf-box:nth-child(6){z-index:6;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(24deg) translateY(1px);}
.abh-shelf-box:hover,
.abh-shelf-box:focus,
.abh-shelf-box.is-shelf-peek{
	transform:rotateX(3deg) rotateY(12deg) translateY(-6px) translateZ(28px);
	z-index:20;
	outline:none;
}
.abh-shelf-case{
	position:absolute;
	inset:0;
	transform-style:preserve-3d;
}
.abh-shelf-face{
	position:absolute;
	overflow:hidden;
	background:#1a120c;
	border-radius:0;
	backface-visibility:hidden;
	-webkit-backface-visibility:hidden;
}
.abh-shelf-wrap{
	position:absolute;
	inset:0;
	pointer-events:none;
}
.abh-shelf-wrap img{
	display:block;
	width:100%;
	height:100%;
	object-fit:cover;
}
.abh-shelf-cover{
	inset:0;
	isolation:isolate;
	background:#0a0a0a;
	transform:translateZ(calc(var(--abh-vhs-d) / 2));
	border-radius:0 var(--abh-vhs-r) var(--abh-vhs-r) 0;
	box-shadow:
		6px 10px 14px rgba(0,0,0,.32),
		1px 1px 0 rgba(0,0,0,.18);
}
.abh-shelf-cover img,
.abh-shelf-noposter{
	position:absolute;
	inset:0;
	width:100%;
	height:100%;
	display:block;
	object-fit:cover;
	object-position:center;
}
.abh-shelf-cover::before{
	content:"";
	position:absolute;
	inset:0;
	z-index:2;
	pointer-events:none;
	background:
		linear-gradient(105deg,rgba(255,255,255,.11) 0%,rgba(255,255,255,.03) 18%,transparent 36%),
		linear-gradient(90deg,rgba(0,0,0,.28) 0%,rgba(0,0,0,.08) 10%,transparent 22%),
		linear-gradient(180deg,rgba(255,255,255,.05) 0%,transparent 12%,transparent 88%,rgba(0,0,0,.16) 100%);
}
.abh-shelf-cover::after{
	content:"";
	position:absolute;
	inset:0;
	z-index:3;
	pointer-events:none;
	opacity:.1;
	background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 .65  0 0 0 0 .62  0 0 0 0 .58  0 0 0 .4 0'/%3E%3C/filter%3E%3Crect width='120' height='120' filter='url(%23n)'/%3E%3C/svg%3E");
}
.abh-shelf-wear{
	position:absolute;
	inset:0;
	z-index:4;
	pointer-events:none;
	border-radius:inherit;
	background:
		radial-gradient(ellipse 28% 18% at 6% 4%,rgba(255,255,255,.08),transparent 70%),
		radial-gradient(ellipse 36% 16% at 50% 100%,rgba(0,0,0,.12),transparent 75%);
	opacity:.55;
}
.abh-shelf-box:nth-child(2) .abh-shelf-wear,
.abh-shelf-box:nth-child(3) .abh-shelf-wear,
.abh-shelf-box:nth-child(4) .abh-shelf-wear,
.abh-shelf-box:nth-child(5) .abh-shelf-wear,
.abh-shelf-box:nth-child(6) .abh-shelf-wear{opacity:.4;}
.abh-shelf.is-header .abh-shelf-wear{opacity:.35;}
.abh-shelf-spine{
	top:0;
	left:50%;
	width:var(--abh-vhs-d);
	height:100%;
	margin-left:calc(var(--abh-vhs-d) / -2);
	transform:rotateY(-90deg) translateZ(calc(var(--abh-vhs-w) / 2));
	transform-style:flat;
	overflow:hidden;
	border-radius:var(--abh-vhs-r) 0 0 var(--abh-vhs-r);
	background:
		linear-gradient(90deg,rgba(0,0,0,.42) 0%,rgba(0,0,0,.1) 35%,rgba(255,255,255,.06) 100%),
		var(--abh-spine);
}
.abh-shelf-spine-label{
	position:absolute;
	inset:16px 5px;
	z-index:1;
	overflow:hidden;
	transform-style:flat;
	pointer-events:none;
}
.abh-shelf-spine-label-text{
	position:absolute;
	top:50%;
	left:50%;
	white-space:nowrap;
	transform:translate(-50%,-50%) rotate(90deg);
	font-size:8px;
	font-weight:800;
	letter-spacing:.07em;
	text-transform:uppercase;
	color:var(--abh-spine-ink);
	line-height:1;
	text-shadow:0 1px 1px rgba(0,0,0,.35);
}
.abh-shelf-right{
	top:0;
	left:50%;
	width:var(--abh-vhs-d);
	height:100%;
	margin-left:calc(var(--abh-vhs-d) / -2);
	transform:rotateY(90deg) translateZ(calc(var(--abh-vhs-w) / 2));
	border-radius:0 var(--abh-vhs-r) var(--abh-vhs-r) 0;
}
.abh-shelf-right .abh-shelf-wrap img{
	object-position:right center;
	filter:brightness(.5) saturate(.95);
}
.abh-shelf-lid{
	left:0;
	top:50%;
	width:100%;
	height:var(--abh-vhs-d);
	margin-top:calc(var(--abh-vhs-d) / -2);
	transform:rotateX(90deg) translateZ(calc(var(--abh-vhs-h) / 2));
	border-radius:var(--abh-vhs-r) var(--abh-vhs-r) 0 0;
	background:linear-gradient(180deg,#2a2a2a 0%,#111 45%,#0a0a0a 100%);
	box-shadow:inset 0 1px 0 rgba(255,255,255,.12);
}
.abh-shelf-lid .abh-shelf-wrap{
	display:none;
}
.abh-shelf-base{
	left:0;
	top:50%;
	width:100%;
	height:var(--abh-vhs-d);
	margin-top:calc(var(--abh-vhs-d) / -2);
	transform:rotateX(-90deg) translateZ(calc(var(--abh-vhs-h) / 2));
	border-radius:0 0 var(--abh-vhs-r) var(--abh-vhs-r);
	box-shadow:0 6px 8px rgba(0,0,0,.28);
}
.abh-shelf-base .abh-shelf-wrap img{
	object-position:bottom center;
	filter:brightness(.35) saturate(.8);
}
.abh-shelf-back{
	inset:0;
	transform:rotateY(180deg) translateZ(calc(var(--abh-vhs-d) / 2));
}
.abh-shelf-back .abh-shelf-wrap img{
	object-position:center;
	filter:brightness(.28) saturate(.7);
	transform:scaleX(-1);
}
.abh-shelf-foot{
	position:absolute;
	left:12%;
	right:-6%;
	bottom:-10px;
	height:18px;
	background:radial-gradient(ellipse at center,rgba(0,0,0,.5) 0%,transparent 72%);
	transform:translateZ(-12px);
	pointer-events:none;
	z-index:0;
}
.abh-shelf-caption{
	position:absolute;
	left:0;
	right:0;
	bottom:-58px;
	z-index:2;
	display:flex;
	flex-direction:column;
	align-items:center;
	gap:4px;
	box-sizing:border-box;
	width:100%;
	max-width:100%;
	margin:0;
	padding:0 2px;
	transform:rotateY(-28deg);
	color:#d8c9a8;
	font-size:.68rem;
	font-weight:700;
	letter-spacing:.02em;
	line-height:1.25;
	text-align:center;
	text-shadow:0 1px 2px rgba(0,0,0,.7);
	overflow-wrap:anywhere;
	white-space:normal;
	opacity:0;
	transition:opacity .2s ease;
	pointer-events:none;
}
.abh-shelf-box:hover .abh-shelf-caption,
.abh-shelf-box:focus .abh-shelf-caption,
.abh-shelf-box.is-shelf-peek .abh-shelf-caption{
	opacity:1;
	transform:rotateY(-12deg) translateZ(24px);
}
.abh-shelf-year{display:inline;font-weight:500;opacity:.72;margin-left:.25em;}
.abh-shelf-avail{
	display:flex;
	align-items:center;
	justify-content:center;
	margin:0;
	padding:0;
	background:none;
	opacity:1;
	visibility:visible;
	pointer-events:none;
	transform:none;
}
.abh-shelf-avail .abh-avail-icons{margin:0;gap:.35rem;justify-content:center;}
.abh-shelf-avail .abh-avail-icon{width:15px;height:15px;color:#d8c9a8;filter:none;}
.abh-shelf-avail .abh-avail-icon svg{width:15px;height:15px;}
.abh-shelf-avail .abh-avail-icon--hunt{color:#F4C15A;}
.abh-shelf-avail .abh-avail-icon--hunt::before{width:15px;height:15px;}
.abh-shelf.is-header .abh-shelf-avail{display:none;}
.abh-shelf-noposter{
	display:flex;
	align-items:center;
	justify-content:center;
	padding:10px;
	box-sizing:border-box;
	background:linear-gradient(160deg,#3a2a1c,#1a120c);
	color:#d8c4a0;
	font-size:.78rem;
	font-weight:700;
	text-align:center;
}
.abh-shelf-surface{
	position:relative;
	z-index:0;
	margin-top:-2px;
	box-shadow:0 18px 24px rgba(0,0,0,.4);
}
.abh-shelf-board{
	height:8px;
	border-radius:2px 2px 0 0;
	background:
		linear-gradient(180deg,rgba(255,255,255,.7) 0%,transparent 42%,rgba(0,0,0,.14) 100%),
		repeating-linear-gradient(90deg,rgba(255,255,255,.08) 0 17px,rgba(0,0,0,.035) 17px 18px),
		linear-gradient(90deg,#e6e2da 0%,#f7f4ee 16%,#ebe7df 40%,#faf8f3 62%,#ddd8d0 84%,#efebe4 100%);
	box-shadow:inset 0 1px 0 rgba(255,255,255,.85),0 -10px 18px rgba(0,0,0,.28);
}
.abh-shelf-front{
	height:9px;
	border-radius:0 0 3px 3px;
	background:linear-gradient(180deg,#d4cfc6 0%,#c2bdb4 38%,#9e998f 100%);
	box-shadow:inset 0 1px 0 rgba(255,255,255,.4),inset 0 -1px 0 rgba(0,0,0,.18);
}
.abh-shelf-empty{margin:0;padding:28px 16px 8px;color:#6a8494;font-size:.9rem;text-align:center;}
.abh-shelf-loop-nav{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:.4rem 1.15rem;margin:0 0 .55rem;padding:0;}
.abh-shelf-loop-nav .abh-loop-nav-path,.abh-shelf-loop-nav .abh-loop-nav-notes{display:inline-flex;flex-wrap:wrap;align-items:center;}
.abh-shelf-loop-nav .abh-loop-nav-path{gap:.32rem .38rem;}
.abh-shelf-loop-nav .abh-loop-nav-notes{gap:.45rem 1.05rem;padding-left:1.05rem;border-left:1px solid rgba(238,244,248,.22);}
.abh-shelf-loop-nav .abh-loop-nav-step{display:inline-flex;align-items:center;color:rgba(238,244,248,.34);font-size:1.05rem;font-weight:400;line-height:1;transform:translateY(-1px);pointer-events:none;user-select:none;}
.abh-shelf-loop-nav a{display:inline-flex;align-items:center;gap:.42rem;font-size:.78rem;font-weight:600;color:#eef4f8;text-decoration:none;white-space:nowrap;}
.abh-shelf-loop-nav a .abh-library-action-svg,.abh-shelf-loop-nav a .library-view-icon{width:22px;height:22px;flex:0 0 22px;color:#eef4f8;}
.abh-shelf-loop-nav a .library-view-icon-mask{background:#eef4f8;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain;}
.abh-shelf-loop-nav a:hover,.abh-shelf-loop-nav a:focus,.abh-shelf-loop-nav a.is-current{color:#eef4f8;outline:none;}
.abh-shelf-loop-nav a:hover .abh-library-action-svg,.abh-shelf-loop-nav a:focus .abh-library-action-svg,.abh-shelf-loop-nav a.is-current .abh-library-action-svg{color:#F4C15A;}
.abh-shelf-loop-nav a:hover .library-view-icon-mask,.abh-shelf-loop-nav a:focus .library-view-icon-mask,.abh-shelf-loop-nav a.is-current .library-view-icon-mask{background:#F4C15A;}
.abh-shelf.is-home .abh-shelf-home-rail{display:flex;align-items:center;justify-content:center;gap:12px 22px;width:100%;box-sizing:border-box;}
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-stage,
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-picks-block{flex:0 1 auto;min-width:0;}
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-empty{flex:0 1 auto;margin:0;}
.abh-shelf-pick{position:relative;display:flex;flex-direction:column;align-items:center;flex:0 0 var(--abh-vhs-w);width:var(--abh-vhs-w);height:auto!important;min-width:0;z-index:1;padding:0;overflow:visible!important;transform-style:preserve-3d;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-shelf-box{flex:none;width:var(--abh-vhs-w);height:var(--abh-vhs-h);}
.abh-shelf-pick:hover,.abh-shelf-pick:focus-within{z-index:24;}
.abh-shelf.is-picks .abh-shelf-caption,
.abh-shelf.is-picks .abh-shelf-box:hover .abh-shelf-caption,
.abh-shelf.is-picks .abh-shelf-box:focus .abh-shelf-caption,
.abh-shelf.is-picks .abh-shelf-box.is-shelf-peek .abh-shelf-caption{display:none;}
.abh-shelf.is-picks,
.abh-shelf.is-picks .abh-shelf-home-rail,
.abh-shelf.is-picks .abh-shelf-stage,
.abh-shelf.is-picks .abh-shelf-row{overflow:visible;}
.abh-shelf.is-home.is-picks .abh-shelf-home-rail{align-items:flex-start;}
.abh-shelf.is-home.is-picks .abh-shelf-rail-btn,
.abh-shelf.is-home .abh-shelf-rail-link{margin-top:58px;}
.abh-shelf-rail-link{flex:0 0 auto;display:inline-flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:6px;min-width:56px;margin:0;padding:0;color:#eef4f8;text-decoration:none;}
.abh-shelf-rail-watched{width:64px;}
.abh-saw-tv-icon{position:relative;display:block;width:60px;height:72px;color:#eef4f8;}
.abh-saw-tv-ant{position:absolute;top:4px;width:2px;height:20px;background:#6a8494;border-radius:1px;transform-origin:bottom center;}
.abh-saw-tv-ant-l{left:18px;transform:rotate(-28deg);}
.abh-saw-tv-ant-r{right:18px;transform:rotate(28deg);}
.abh-saw-tv-body{position:absolute;top:22px;left:50%;width:56px;height:40px;margin-left:-28px;border-radius:4px;background:linear-gradient(180deg,#22333e,#1e303c);border:1px solid #2d4452;display:flex;align-items:center;justify-content:center;box-sizing:border-box;}
.abh-saw-tv-screen{display:flex;align-items:center;justify-content:center;width:40px;height:26px;border-radius:2px;background:#15232c;border:1px solid #3a5868;color:#eef4f8;}
.abh-saw-tv-screen .abh-library-action-svg{width:22px;height:22px;color:inherit;}
.abh-saw-tv-feet{position:absolute;bottom:6px;left:50%;width:26px;height:4px;margin-left:-13px;border-radius:1px;background:#2d4452;}
.abh-shelf-rail-watched:hover .abh-saw-tv-ant,
.abh-shelf-rail-watched:focus-visible .abh-saw-tv-ant,
.abh-shelf-rail-watched:hover .abh-saw-tv-feet,
.abh-shelf-rail-watched:focus-visible .abh-saw-tv-feet{background:#F4C15A;}
.abh-shelf-rail-watched:hover .abh-saw-tv-body,
.abh-shelf-rail-watched:focus-visible .abh-saw-tv-body,
.abh-shelf-rail-watched:hover .abh-saw-tv-screen,
.abh-shelf-rail-watched:focus-visible .abh-saw-tv-screen{border-color:#F4C15A;}
.abh-shelf-rail-watched:hover .abh-saw-tv-screen,
.abh-shelf-rail-watched:focus-visible .abh-saw-tv-screen{color:#F4C15A;}
.abh-shelf-rail-someday{width:56px;}
.abh-shelf-rail-count{display:block;color:#F4C15A;font-size:.78rem;font-weight:700;line-height:1;letter-spacing:.02em;}
.abh-shelf-rail-link:hover .abh-library-action-svg,
.abh-shelf-rail-link:focus-visible .abh-library-action-svg{color:#F4C15A;}
.abh-someday-stack-icon{position:relative;display:block;width:52px;height:64px;color:#eef4f8;}
.abh-someday-stack-icon .abh-dvd{position:absolute;left:50%;border-radius:2px;height:8px;}
.abh-someday-stack-icon .abh-dvd-1{bottom:0;width:36px;margin-left:-18px;background:linear-gradient(90deg,#2d4452,#3a5565,#2d4452);border:1px solid #1e303c;}
.abh-someday-stack-icon .abh-dvd-2{bottom:8px;width:40px;margin-left:-20px;background:linear-gradient(90deg,#34505f,#3f606f,#34505f);border:1px solid #1e303c;}
.abh-someday-stack-icon .abh-dvd-3{bottom:16px;width:44px;margin-left:-22px;background:linear-gradient(90deg,#3a5868,#456878,#3a5868);border:1px solid #1e303c;}
.abh-someday-stack-icon .abh-dvd-top{position:absolute;bottom:24px;left:50%;width:48px;margin-left:-24px;height:38px;border-radius:3px;background:linear-gradient(180deg,#22333e,#1e303c);border:1px solid #2d4452;display:flex;align-items:center;justify-content:center;color:#eef4f8;}
.abh-someday-stack-icon .abh-dvd-top svg{display:block;width:18px;height:18px;color:inherit;fill:currentColor;}
.abh-someday-stack-icon .abh-dvd-top svg path{fill:currentColor;}
.abh-shelf-rail-someday:hover .abh-dvd,
.abh-shelf-rail-someday:focus-visible .abh-dvd,
.abh-header-someday:hover .abh-dvd{border-color:#F4C15A;}
.abh-shelf-rail-someday:hover .abh-dvd-top,
.abh-shelf-rail-someday:focus-visible .abh-dvd-top,
.abh-header-someday:hover .abh-dvd-top{color:#F4C15A;}
.abh-shelf-rail-someday:hover .abh-dvd-top svg path,
.abh-shelf-rail-someday:focus-visible .abh-dvd-top svg path,
.abh-header-someday:hover .abh-dvd-top svg path{fill:#F4C15A;}
.abh-shelf-rail-link:focus-visible{outline:none;box-shadow:0 0 0 2px #F4C15A;border-radius:8px;}
.home main .abh-shelf.is-home.is-picks .abh-shelf-row,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-row{align-items:flex-start;gap:-20px;padding:12px 8px 8px 16px;}
.abh-shelf.is-picks .abh-shelf-pick{pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-pick .abh-shelf-cover-link,
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-actions,
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-meta{pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-meta{position:relative;z-index:30;width:100%;margin:10px 0 0;padding:0 2px;box-sizing:border-box;text-align:left;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name{color:#eef4f8;font-size:.78rem;line-height:1.3;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name:hover,.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name:focus{color:#F4C15A;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-country,.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason{margin:.2rem 0 0;color:#9fb2bd;font-size:.72rem;line-height:1.3;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason-film{color:inherit;text-decoration:underline;text-underline-offset:2px;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason-film:hover,.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason-film:focus{color:#F4C15A;}
.abh-shelf.is-picks .abh-shelf-pick:nth-child(2) .abh-shelf-box{z-index:2;transform:rotateX(2deg) rotateY(27deg) translateY(1px);}
.abh-shelf.is-picks .abh-shelf-pick:nth-child(3) .abh-shelf-box{z-index:3;transform:rotateX(2deg) rotateY(26deg) translateY(1px);}
.abh-shelf.is-picks .abh-shelf-pick:nth-child(4) .abh-shelf-box{z-index:4;transform:rotateX(2deg) rotateY(26deg) translateY(1px);}
.abh-shelf.is-picks .abh-shelf-pick:nth-child(5) .abh-shelf-box{z-index:5;transform:rotateX(2deg) rotateY(25deg) translateY(1px);}
.abh-shelf.is-picks .abh-shelf-pick:nth-child(6) .abh-shelf-box{z-index:6;transform:rotateX(2deg) rotateY(24deg) translateY(1px);}
.abh-shelf.is-picks .abh-shelf-pick:hover .abh-shelf-box,
.abh-shelf.is-picks .abh-shelf-pick:focus-within .abh-shelf-box,
.abh-shelf.is-picks .abh-shelf-pick .abh-shelf-box.is-shelf-peek{
	transform:rotateX(3deg) rotateY(12deg) translateY(-6px) translateZ(28px);
	z-index:20;
}
.abh-shelf.is-picks .abh-shelf-cover-link{position:absolute;inset:0;z-index:1;display:block;overflow:hidden;}
.abh-shelf.is-picks .abh-shelf-cover .abh-syn-preview{z-index:5;}
.abh-shelf.is-picks .abh-shelf-cover{overflow:hidden;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-listing-cue{top:8px;left:8px;right:auto;z-index:7;pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-trailer{z-index:6;}
.abh-shelf.is-picks .abh-shelf-pick:not(:has(.abh-taste-trailer)):hover .abh-syn-preview,
.abh-shelf.is-picks .abh-shelf-pick:not(:has(.abh-taste-trailer)):focus-within .abh-syn-preview{opacity:1;visibility:visible;}
.abh-shelf.is-picks .abh-shelf-pick:has(.abh-taste-trailer) .abh-syn-preview{opacity:0;visibility:hidden;}
.abh-shelf.is-picks .abh-shelf-pick.is-syn-open .abh-syn-preview,
.abh-shelf.is-picks .abh-shelf-pick:has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview{opacity:1!important;visibility:visible!important;}
.abh-shelf.is-picks .abh-shelf-pick.is-syn-open .abh-taste-trailer{opacity:0;visibility:hidden;pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-picks-block{display:flex;flex-direction:column;align-items:center;min-width:0;}
.abh-shelf.is-picks .abh-shelf-picks-tools{display:flex;align-items:center;justify-content:center;gap:18px;margin:8px 0 0;}
.abh-shelf.is-picks .abh-shelf-picks-clear,.abh-shelf.is-picks .abh-shelf-picks-undo{appearance:none;-webkit-appearance:none;margin:0;padding:0;border:0;background:none;color:#9fb2bd;font:inherit;font-size:.78rem;font-weight:600;line-height:1.3;cursor:pointer;text-decoration:underline;text-underline-offset:2px;}
.abh-shelf.is-picks .abh-shelf-picks-clear:hover,.abh-shelf.is-picks .abh-shelf-picks-clear:focus-visible,
.abh-shelf.is-picks .abh-shelf-picks-undo:hover,.abh-shelf.is-picks .abh-shelf-picks-undo:focus-visible{color:#F4C15A;outline:none;}
.abh-shelf.is-picks .abh-shelf-picks-undo[hidden]{display:none!important;}
.abh-shelf:not(.is-picks) .abh-shelf-picks-tools{display:none;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-actions{position:absolute;left:8px;right:8px;bottom:10px;z-index:8;display:flex!important;flex-direction:row;flex-wrap:nowrap;align-items:center;justify-content:center;gap:8px;width:auto;max-width:none;margin:0;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .18s ease;}
.abh-shelf.is-picks .abh-shelf-pick:hover .abh-taste-actions,
.abh-shelf.is-picks .abh-shelf-pick:focus-within .abh-taste-actions,
.abh-shelf.is-picks .abh-shelf-pick .abh-shelf-box.is-shelf-peek .abh-taste-actions{opacity:1;visibility:visible;}
.abh-shelf.is-picks .abh-shelf-pick:hover .abh-taste-actions .abh-icon-btn,
.abh-shelf.is-picks .abh-shelf-pick:focus-within .abh-taste-actions .abh-icon-btn,
.abh-shelf.is-picks .abh-shelf-pick .abh-shelf-box.is-shelf-peek .abh-taste-actions .abh-icon-btn{pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-actions .abh-icon-btn{float:none;width:36px;height:36px;min-width:36px;padding:0;background:rgba(30,48,60,.92);color:#eef4f8;box-shadow:0 6px 14px rgba(0,0,0,.35);}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-actions .abh-icon-btn .abh-library-action-svg{width:18px;height:18px;flex:0 0 18px;}
.abh-shelf.is-picks.is-filling{position:relative;}
.abh-shelf.is-picks.is-filling .abh-shelf-row{position:relative;}
.abh-shelf.is-picks.is-filling::after{content:"";position:absolute;left:12%;right:12%;bottom:10px;height:3px;border-radius:2px;background:rgba(244,193,90,.2);overflow:hidden;pointer-events:none;}
.abh-shelf.is-picks.is-filling .abh-shelf-row::before{content:"";position:absolute;left:18%;width:28%;height:3px;bottom:10px;border-radius:2px;background:#F4C15A;animation:abh-shelf-fill 1.1s ease-in-out infinite;pointer-events:none;z-index:8;}
@keyframes abh-shelf-fill{0%{transform:translateX(-40%)}100%{transform:translateX(280%)}}
.abh-shelf.is-picks .abh-shelf-slot{flex:0 0 var(--abh-vhs-w);width:var(--abh-vhs-w);height:var(--abh-vhs-h);pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-skel{flex:0 0 var(--abh-vhs-w);width:var(--abh-vhs-w);height:var(--abh-vhs-h);border-radius:3px;transform:rotateX(2deg) rotateY(26deg);background:linear-gradient(105deg,#1a2a34 0%,#243844 28%,rgba(244,193,90,.28) 50%,#243844 72%,#1a2a34 100%);background-size:220% 100%;animation:abh-shelf-skel 1.15s ease-in-out infinite;}
.abh-shelf.is-picks .abh-shelf-skel:nth-child(2){animation-delay:.12s;transform:rotateX(2deg) rotateY(27deg);}
.abh-shelf.is-picks .abh-shelf-skel:nth-child(3){animation-delay:.24s;transform:rotateX(2deg) rotateY(26deg);}
.abh-shelf.is-picks .abh-shelf-skel:nth-child(4){animation-delay:.36s;transform:rotateX(2deg) rotateY(26deg);}
.abh-shelf.is-picks .abh-shelf-skel:nth-child(5){animation-delay:.48s;transform:rotateX(2deg) rotateY(25deg);}
.abh-shelf.is-picks .abh-shelf-skel:nth-child(6){animation-delay:.6s;transform:rotateX(2deg) rotateY(24deg);}
@keyframes abh-shelf-skel{0%{background-position:100% 0}100%{background-position:-100% 0}}
.abh-shelf-add-nextup{appearance:none;-webkit-appearance:none;position:relative;z-index:4;display:inline-flex;align-items:center;justify-content:center;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#eef4f8;cursor:pointer;}
.abh-shelf-add-nextup .abh-library-action-svg{width:12px;height:12px;}
.abh-shelf-add-nextup:hover,.abh-shelf-add-nextup:focus-visible{background:#F4C15A;color:#1a2a35;outline:none;}
.abh-shelf-rail-btn{appearance:none;-webkit-appearance:none;flex:0 0 auto;display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:transparent;color:#eef4f8;cursor:pointer;text-decoration:none;}
.abh-shelf-rail-btn .abh-library-action-svg{width:28px;height:28px;}
.abh-shelf-rail-btn:hover,.abh-shelf-rail-btn:focus-visible{color:#F4C15A;outline:none;}
.abh-shelf-rail-btn:focus-visible{box-shadow:0 0 0 2px #F4C15A;}
.abh-shelf-empty a{color:var(--abh-shelf-gold);}
.abh-shelf.is-header{
	--abh-vhs-w:42px;
	--abh-vhs-h:63px;
	--abh-vhs-d:9px;
	--abh-vhs-r:2px;
	width:100%;
	max-width:none;
	margin:0;
	padding:0;
}
.abh-shelf.is-header .abh-shelf-label,
.abh-shelf.is-header .abh-shelf-caption{display:none;}
.abh-shelf.is-header .abh-shelf-stage{perspective:720px;perspective-origin:50% 100%;}
.abh-shelf.is-header .abh-shelf-row{gap:-4px;padding:6px 10px 0 14px;}
.abh-shelf.is-header .abh-shelf-box:hover,
.abh-shelf.is-header .abh-shelf-box:focus,
.abh-shelf.is-header .abh-shelf-box.is-shelf-peek{
	transform:rotateX(3deg) rotateY(14deg) translateY(-2px) translateZ(10px);
}
.abh-shelf.is-header .abh-shelf-spine-label{inset:6px 1px;}
.abh-shelf.is-header .abh-shelf-board{height:4px;box-shadow:inset 0 1px 0 rgba(255,255,255,.7),0 -4px 8px rgba(0,0,0,.25);}
.abh-shelf.is-header .abh-shelf-front{height:5px;}
.abh-shelf.is-header .abh-shelf-foot{bottom:-3px;height:8px;}
.abh-shelf.is-header .abh-shelf-empty{padding:8px 6px 4px;font-size:.68rem;}
.home main .abh-shelf.is-home,
.abh-conjure-shelf .abh-shelf.is-home{
	width:100%!important;
	max-width:100%!important;
	margin:0 0 1rem;
	padding:0 0 12px;
	position:relative;
	z-index:2;
	overflow:visible;
}
.home main .abh-shelf.is-home.is-picks,
.abh-conjure-shelf .abh-shelf.is-home.is-picks{
	padding:0 0 8px;
}
.home main .abh-shelf.is-home .abh-shelf-row,
.abh-conjure-shelf .abh-shelf.is-home .abh-shelf-row{
	justify-content:center;
	padding:12px 8px 20px 16px;
}
.abh-shelf img{
	width:100%!important;
	height:100%!important;
	max-width:none!important;
	object-fit:cover;
}
@media (max-width:640px){
	.abh-shelf:not(.is-header){--abh-vhs-w:90px;--abh-vhs-h:135px;--abh-vhs-d:18px;--abh-vhs-r:2.5px;}
	.abh-shelf:not(.is-header) .abh-shelf-row{gap:-12px;padding:28px 24px 0 40px;}
	.abh-shelf:not(.is-header) .abh-shelf-box{transform:rotateX(4deg) rotateY(22deg) translateY(2px);}
	.abh-shelf:not(.is-header) .abh-shelf-box:hover,
	.abh-shelf:not(.is-header) .abh-shelf-box:focus,
	.abh-shelf:not(.is-header) .abh-shelf-box.is-shelf-peek{
		transform:rotateX(3deg) rotateY(12deg) translateY(-8px) translateZ(28px);
		z-index:20;
	}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label{inset:14px 0;}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label-text{font-size:.44rem;letter-spacing:.05em;}
	.abh-shelf:not(.is-header) .abh-shelf-caption{display:none;}
	.abh-shelf:not(.is-header):not(.is-picks) .abh-shelf-box.is-shelf-peek .abh-shelf-caption,
	.abh-shelf:not(.is-header):not(.is-picks) .abh-shelf-box:hover .abh-shelf-caption{
		display:block;
		opacity:1;
		bottom:-56px;
		width:100%;
		max-width:100%;
	}
	.abh-shelf.is-picks .abh-shelf-row{padding-bottom:48px;}
	.abh-shelf.is-header{--abh-vhs-w:31px;--abh-vhs-h:46px;--abh-vhs-d:7px;}
	.abh-shelf.is-header .abh-shelf-row{gap:-8px;padding:4px 2px 0 10px;}
}
@media (prefers-reduced-motion:reduce){
	.abh-shelf-box,.abh-shelf-caption{transition:none;}
}
</style>
CSS;

	$script = '<script>(function(){if(window.__abhShelfInit)return;window.__abhShelfInit=1;function paint(box,img){try{var w=img.naturalWidth,h=img.naturalHeight;if(!w||!h)return;var c=document.createElement("canvas"),x=c.getContext("2d");c.width=6;c.height=12;x.drawImage(img,0,0,Math.max(1,w*0.1),h,0,0,6,12);var d=x.getImageData(0,0,6,12).data,r=0,g=0,b=0,n=0,i;for(i=0;i<d.length;i+=4){r+=d[i];g+=d[i+1];b+=d[i+2];n++;}r=Math.round(r/n);g=Math.round(g/n);b=Math.round(b/n);var m=(r+g+b)/3;r=Math.max(0,Math.min(255,Math.round(m+(r-m)*1.2)));g=Math.max(0,Math.min(255,Math.round(m+(g-m)*1.2)));b=Math.max(0,Math.min(255,Math.round(m+(b-m)*1.2)));box.style.setProperty("--abh-spine","rgb("+r+","+g+","+b+")");box.style.setProperty("--abh-spine-ink",(0.299*r+0.587*g+0.114*b)>150?"#1a120c":"#f4efe2");}catch(e){}}function sample(box,src){var probe=new Image();probe.crossOrigin="anonymous";probe.onload=function(){paint(box,probe);};probe.src=src;}function boot(){document.querySelectorAll(".abh-shelf-box").forEach(function(box){if(box.getAttribute("data-abh-spined"))return;box.setAttribute("data-abh-spined","1");var img=box.querySelector(".abh-shelf-cover img");if(!img)return;if(img.complete&&img.naturalWidth)sample(box,img.src);else img.addEventListener("load",function(){sample(box,img.src);});});document.querySelectorAll(".abh-shelf-spine-label-text").forEach(function(label){if(label.getAttribute("data-abh-fit"))return;label.setAttribute("data-abh-fit","1");var max=label.parentNode.offsetHeight;var compact=label.closest(".abh-shelf.is-header");var size=compact?5.5:10.5;var min=compact?3.6:7;label.style.letterSpacing=compact?".04em":".06em";label.style.fontSize=size+"px";while(label.scrollWidth>max&&size>min){size-=0.3;label.style.fontSize=size+"px";}});}window.abhShelfPaint=boot;if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot);else boot();})();</script>';

	$script .= <<<'JS'
<script>
(function () {
  if (window.__abhShelfSort) return;
  window.__abhShelfSort = 1;
  function bind(list) {
    var shelf = list.closest(".abh-shelf");
    if (!shelf || !shelf.classList.contains("is-sortable")) return;
    if (list.__abhBound) return;
    list.__abhBound = 1;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    var drag = null;
    var hold = null;
    var suppressClick = false;
    function tiles() {
      return Array.prototype.slice.call(list.querySelectorAll(".abh-shelf-box"));
    }
    function ids() {
      return tiles().map(function (el) { return el.getAttribute("data-entry-id") || ""; }).filter(Boolean);
    }
    function posterRect(tile) {
      var img = tile.querySelector(".abh-shelf-cover img") || tile.querySelector("img");
      return (img || tile).getBoundingClientRect();
    }
    function renumber() {
      tiles().forEach(function (el, i) {
        var pos = el.querySelector(".abh-shelf-pos");
        if (pos) pos.textContent = String(i + 1);
      });
    }
    function applyOrder(order) {
      document.querySelectorAll(".abh-shelf-row").forEach(function (row) {
        order.forEach(function (id) {
          var el = row.querySelector('.abh-shelf-box[data-entry-id="' + id + '"]');
          if (el) row.appendChild(el);
        });
        Array.prototype.forEach.call(row.querySelectorAll(".abh-shelf-box"), function (el, i) {
          var pos = el.querySelector(".abh-shelf-pos");
          if (pos) pos.textContent = String(i + 1);
        });
      });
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
    function saveOrder(before) {
      var next = ids();
      if (next.join(",") === before) return;
      applyOrder(next);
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
    function overStack(x, y) {
      if (!shelf.classList.contains("is-someday")) return false;
      var box = shelf.getBoundingClientRect();
      if (y > box.bottom) return true;
      var zone = document.querySelector(".abh-library-grid, .abh-library-wrap .library-search-empty");
      if (!zone) return false;
      var r = zone.getBoundingClientRect();
      return y >= r.top - 16 && x >= r.left - 24 && x <= r.right + 24;
    }
    function markStackHover(on) {
      document.body.classList.toggle("abh-dropping-stack", !!on);
    }
    function restoreBefore(before) {
      if (!before) return;
      applyOrder(before.split(",").filter(Boolean));
    }
    function ensureStackGrid() {
      var grid = document.querySelector(".abh-library-grid");
      if (grid) return grid;
      var empty = document.querySelector(".abh-library-wrap .library-search-empty");
      grid = document.createElement("div");
      grid.className = "abh-library-grid movie-grid";
      if (empty && empty.parentNode) empty.parentNode.replaceChild(grid, empty);
      else {
        var wrap = document.querySelector(".abh-library-wrap");
        if (wrap) wrap.appendChild(grid);
      }
      return grid;
    }
    function markRecentSort() {
      var root = document.querySelector(".library-sort");
      if (!root) return;
      var recent = root.querySelector('.library-sort-opt[data-sort="recent"]');
      if (!recent) return;
      root.querySelectorAll(".library-sort-opt").forEach(function (el) {
        var on = el === recent;
        el.classList.toggle("is-current", on);
        if (on) el.setAttribute("aria-current", "true");
        else el.removeAttribute("aria-current");
      });
      root.setAttribute("data-sort", "recent");
    }
    function posterDest(tileEl) {
      var img = tileEl.querySelector(".abh-library-tile-poster img") || tileEl.querySelector("img") || tileEl;
      return img.getBoundingClientRect();
    }
    function flyGhostTo(ghost, dest, done) {
      if (!ghost || !dest) {
        if (ghost) ghost.remove();
        done();
        return;
      }
      ghost.classList.add("is-flying");
      ghost.style.transition = "left .45s cubic-bezier(.22,.9,.28,1),top .45s cubic-bezier(.22,.9,.28,1),width .45s cubic-bezier(.22,.9,.28,1),height .45s cubic-bezier(.22,.9,.28,1)";
      ghost.style.left = dest.left + "px";
      ghost.style.top = dest.top + "px";
      ghost.style.width = dest.width + "px";
      ghost.style.height = dest.height + "px";
      var ended = false;
      function end() {
        if (ended) return;
        ended = true;
        ghost.remove();
        done();
      }
      ghost.addEventListener("transitionend", end);
      setTimeout(end, 520);
    }
    function emptyShelfIfNeeded() {
      if (list.querySelector(".abh-shelf-box")) return;
      var stage = list.closest(".abh-shelf-stage");
      if (!stage || !stage.parentNode) return;
      var empty = document.createElement("p");
      empty.className = "abh-shelf-empty";
      empty.textContent = "Nothing in Next Up yet.";
      stage.parentNode.replaceChild(empty, stage);
      shelf.classList.remove("is-sortable");
    }
    function dropToSomeday(d) {
      var tile = d.tile;
      var tmdb = tile.getAttribute("data-tmdb") || "";
      var entry = tile.getAttribute("data-entry-id") || "";
      if (!tmdb && !entry) {
        saveOrder(d.before);
        return;
      }
      restoreBefore(d.before);
      var ghost = d.ghost;
      d.ghost = null;
      tile.style.visibility = "hidden";
      var body = new URLSearchParams();
      body.set("action", "abh_save_library");
      body.set("nonce", nonce);
      body.set("tmdb_id", tmdb);
      body.set("entry_id", entry);
      body.set("watched", "0");
      body.set("queued", "0");
      body.set("return_tile", "1");
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (r) { return r.json(); }).then(function (data) {
        if (!data || !data.success) {
          tile.style.visibility = "";
          if (ghost) ghost.remove();
          return;
        }
        if (data.data && data.data.shelf_html != null) {
          list.innerHTML = data.data.shelf_html;
        } else if (tile.parentNode) {
          tile.remove();
        }
        emptyShelfIfNeeded();
        if (typeof window.abhShelfPaint === "function") window.abhShelfPaint();
        markRecentSort();
        var grid = ensureStackGrid();
        var hold = document.createElement("div");
        hold.innerHTML = (data.data && data.data.tile_html) || "";
        var card = hold.querySelector(".movie-tile");
        if (!card || !grid) {
          if (ghost) ghost.remove();
          return;
        }
        card.classList.add("is-from-shelf");
        card.style.visibility = "hidden";
        grid.insertBefore(card, grid.firstChild);
        var dest = posterDest(card);
        flyGhostTo(ghost, dest, function () {
          card.style.visibility = "";
        });
      }).catch(function () {
        tile.style.visibility = "";
        if (ghost) ghost.remove();
      });
    }
    function clearGhost() {
      var ghost = document.querySelector(".abh-shelf-drag-ghost");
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
      var img = tile.querySelector(".abh-shelf-cover img") || tile.querySelector("img");
      var box = posterRect(tile);
      var ghost = document.createElement("div");
      ghost.className = "abh-shelf-drag-ghost";
      ghost.style.cssText = "position:fixed;z-index:100120;pointer-events:none;border-radius:3px;overflow:hidden;box-shadow:0 10px 24px rgba(0,0,0,.45);";
      if (img) {
        var copy = document.createElement("img");
        copy.src = img.currentSrc || img.src || "";
        copy.alt = "";
        copy.style.cssText = "display:block;width:100%;height:100%;object-fit:cover;";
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
      shelf.classList.add("is-sorting");
      startGhost(tile, x, y);
      try { tile.setPointerCapture(pointerId); } catch (err) {}
    }
    function clearHold() {
      if (hold && hold.timer) clearTimeout(hold.timer);
      hold = null;
    }
    var listening = false;
    function onMove(e) {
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
      moveGhost(e.clientX, e.clientY);
      drag.x = e.clientX;
      drag.y = e.clientY;
      var stack = overStack(e.clientX, e.clientY);
      markStackHover(stack);
      if (stack) {
        restoreBefore(drag.before);
        return;
      }
      place(drag.tile, e.clientX, e.clientY);
      renumber();
    }
    function listenDoc() {
      if (listening) return;
      listening = true;
      document.addEventListener("pointermove", onMove, { passive: false });
      document.addEventListener("pointerup", finish);
      document.addEventListener("pointercancel", finish);
    }
    function unlistenDoc() {
      if (!listening) return;
      listening = false;
      document.removeEventListener("pointermove", onMove, { passive: false });
      document.removeEventListener("pointerup", finish);
      document.removeEventListener("pointercancel", finish);
    }
    function finish(e) {
      if (hold && (!e || e.pointerId === hold.id)) clearHold();
      if (!drag || (e && e.pointerId !== undefined && e.pointerId !== drag.id)) return;
      var d = drag;
      var x = (e && e.clientX != null) ? e.clientX : d.x;
      var y = (e && e.clientY != null) ? e.clientY : d.y;
      var stack = !d.armed && overStack(x, y);
      markStackHover(false);
      unlistenDoc();
      drag = null;
      d.tile.classList.remove("is-dragging");
      shelf.classList.remove("is-sorting");
      if (d.armed) {
        clearGhost();
        return;
      }
      suppressClick = true;
      setTimeout(function () { suppressClick = false; }, 0);
      if (stack) {
        dropToSomeday(d);
        return;
      }
      clearGhost();
      saveOrder(d.before);
    }
    list.addEventListener("dragstart", function (e) { e.preventDefault(); });
    list.addEventListener("pointerdown", function (e) {
      if (e.pointerType === "mouse" && e.button !== 0) return;
      var tile = e.target.closest(".abh-shelf-box");
      if (!tile || !list.contains(tile) || !tile.getAttribute("data-entry-id")) return;
      var before = ids().join(",");
      listenDoc();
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
    list.addEventListener("pointermove", onMove, { passive: false });
    list.addEventListener("click", function (e) {
      if (!suppressClick) return;
      e.preventDefault();
      e.stopPropagation();
    }, true);
  }
  function pickUndoStack(shelf) {
    if (!shelf.__abhPickUndo) shelf.__abhPickUndo = [];
    return shelf.__abhPickUndo;
  }
  function showPickUndo(shelf, on) {
    var btn = shelf.querySelector(".abh-shelf-picks-undo");
    if (btn) btn.hidden = !on;
  }
  function clearPickUndo(shelf) {
    if (!shelf) return;
    shelf.__abhPickUndo = [];
    showPickUndo(shelf, false);
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    var body = new URLSearchParams();
    body.set("action", "abh_taste_undo_clear");
    body.set("nonce", nonce);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    });
  }
  function restorePickHtml(row, html, index) {
    if (!row || !html) return;
    var wrap = document.createElement("div");
    wrap.innerHTML = html;
    var tile = wrap.querySelector(".abh-shelf-pick");
    if (!tile) return;
    tile.querySelectorAll("button[disabled]").forEach(function (el) {
      el.disabled = false;
      el.removeAttribute("disabled");
    });
    var kids = row.children;
    index = parseInt(index, 10);
    if (isNaN(index) || index < 0) index = 0;
    var at = kids[index];
    if (at && at.classList.contains("abh-shelf-slot")) {
      row.replaceChild(tile, at);
      return;
    }
    if (at) row.insertBefore(tile, at);
    else row.appendChild(tile);
  }
  function fillPicks(shelf, hideIds) {
    var row = shelf.querySelector(".abh-shelf-row");
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!row || !ajax || !nonce) return Promise.resolve();
    clearPickUndo(shelf);
    var skel = "";
    for (var i = 0; i < 6; i++) {
      skel += '<span class="abh-shelf-skel" aria-hidden="true"></span>';
    }
    row.innerHTML = skel;
    shelf.classList.add("is-filling");
    shelf.setAttribute("aria-busy", "true");
    var more = new URLSearchParams();
    more.set("action", "abh_shelf_picks_more");
    more.set("nonce", nonce);
    if (hideIds && hideIds.length) more.set("hide", JSON.stringify(hideIds));
    return fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: more.toString()
    }).then(function (r) { return r.json(); }).then(function (next) {
      shelf.classList.remove("is-filling");
      shelf.removeAttribute("aria-busy");
      if (next && next.success && next.data && next.data.html) {
        row.innerHTML = next.data.html;
        if (typeof window.abhShelfPaint === "function") window.abhShelfPaint();
      } else {
        row.innerHTML = "";
      }
    }).catch(function () {
      shelf.classList.remove("is-filling");
      shelf.removeAttribute("aria-busy");
      row.innerHTML = "";
    });
  }
  function emptyPickSlot() {
    var el = document.createElement("span");
    el.className = "abh-shelf-slot";
    el.setAttribute("aria-hidden", "true");
    return el;
  }
  function paintRailCounts(shelf, counts) {
    if (!shelf || !counts) return;
    var watched = shelf.querySelector(".abh-shelf-rail-watched .abh-shelf-rail-count");
    var someday = shelf.querySelector(".abh-shelf-rail-someday .abh-shelf-rail-count");
    if (watched && counts.watched != null) {
      watched.textContent = String(counts.watched);
      shelf.querySelector(".abh-shelf-rail-watched").setAttribute("data-count", String(counts.watched));
    }
    if (someday && counts.unwatched != null) {
      someday.textContent = String(counts.unwatched);
      shelf.querySelector(".abh-shelf-rail-someday").setAttribute("data-count", String(counts.unwatched));
    }
  }
  document.addEventListener("click", function (e) {
    var clear = e.target.closest(".abh-shelf.is-picks .abh-shelf-picks-clear");
    if (clear) {
      e.preventDefault();
      e.stopPropagation();
      if (clear.disabled) return;
      var shelf = clear.closest(".abh-shelf");
      if (!shelf) return;
      var hide = [];
      shelf.querySelectorAll(".abh-shelf-pick").forEach(function (el) {
        var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
        if (id > 0) hide.push(id);
      });
      clear.disabled = true;
      fillPicks(shelf, hide).then(function () { clear.disabled = false; });
      return;
    }
    var btn = e.target.closest(".abh-shelf.is-picks .abh-taste-someday, .abh-shelf.is-picks .abh-mystuff-mark-watch, .abh-shelf.is-picks .abh-heart-watched");
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if (btn.disabled) return;
    var shelf = btn.closest(".abh-shelf");
    var pick = btn.closest(".abh-shelf-pick");
    if (!shelf) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    var tmdb = btn.getAttribute("data-tmdb") || (pick && pick.getAttribute("data-tmdb")) || "";
    if (!ajax || !nonce) return;
    var queued = btn.classList.contains("abh-shelf-add-nextup");
    var kind = btn.classList.contains("abh-heart-watched") ? "love" : (btn.classList.contains("abh-mystuff-mark-watch") ? "watch" : "someday");
    var row = pick ? pick.parentNode : null;
    var index = pick && row ? [].indexOf.call(row.children, pick) : 0;
    var html = pick ? pick.outerHTML : "";
    var movieId = pick ? pick.getAttribute("data-movie-id") || "" : "";
    btn.disabled = true;
    var body = new URLSearchParams();
    body.set("nonce", nonce);
    if (btn.classList.contains("abh-heart-watched")) {
      body.set("action", "abh_library_toggle_love");
      body.set("tmdb_id", tmdb);
      body.set("entry_id", btn.getAttribute("data-entry-id") || "0");
    } else {
      body.set("action", "abh_save_library");
      body.set("tmdb_id", tmdb);
      body.set("watched", btn.classList.contains("abh-mystuff-mark-watch") ? "1" : "0");
      if (queued) body.set("queued", "1");
    }
    var logBody = new URLSearchParams();
    logBody.set("action", "abh_taste_log");
    logBody.set("nonce", nonce);
    logBody.set("kind", kind);
    logBody.set("movie_id", movieId);
    logBody.set("tmdb", tmdb);
    logBody.set("index", String(index));
    var logged = fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: logBody.toString()
    }).then(function (r) { return r.json(); }).catch(function () { return null; });
    logged.then(function () {
    return fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (queued && data && data.success && data.data && data.data.queue_full) {
        btn.disabled = false;
        if (window.abhOpenQueueFull) {
          window.abhOpenQueueFull(data.data.items || [], tmdb, function () { window.location.reload(); });
        }
        return;
      }
      if (queued && data && data.success && data.data && data.data.shelf_html) {
        var row = shelf.querySelector(".abh-shelf-row");
        if (row) {
          row.innerHTML = data.data.shelf_html;
          shelf.classList.remove("is-picks");
          shelf.classList.add("is-sortable");
          bind(row);
        }
        return;
      }
      if (pick && pick.parentNode && (!queued || (data && data.success))) {
        if (data && data.success && data.data && data.data.counts) {
          paintRailCounts(shelf, data.data.counts);
        }
        var hold = pick.parentNode;
        pickUndoStack(shelf).push({ html: html, index: index });
        showPickUndo(shelf, true);
        hold.replaceChild(emptyPickSlot(), pick);
        if (hold && !hold.querySelector(".abh-shelf-pick")) {
          fillPicks(shelf);
        }
        return;
      }
      btn.disabled = false;
    }).catch(function () { btn.disabled = false; });
    });
  });
  document.addEventListener("click", function (e) {
    var undo = e.target.closest(".abh-shelf.is-picks .abh-shelf-picks-undo");
    if (!undo) return;
    e.preventDefault();
    e.stopPropagation();
    if (undo.disabled) return;
    var shelf = undo.closest(".abh-shelf");
    if (!shelf) return;
    var stack = pickUndoStack(shelf);
    if (!stack.length) {
      showPickUndo(shelf, false);
      return;
    }
    var last = stack[stack.length - 1];
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    undo.disabled = true;
    var body = new URLSearchParams();
    body.set("action", "abh_taste_undo");
    body.set("nonce", nonce);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      undo.disabled = false;
      if (!data || !data.success) return;
      stack.pop();
      var row = shelf.querySelector(".abh-shelf-row");
      restorePickHtml(row, last.html, last.index);
      if (typeof window.abhShelfPaint === "function") window.abhShelfPaint();
      if (data.data && data.data.counts) paintRailCounts(shelf, data.data.counts);
      showPickUndo(shelf, stack.length > 0);
    }).catch(function () { undo.disabled = false; });
  });
  function boot() {
    document.querySelectorAll(".abh-shelf-row").forEach(bind);
  }
  document.addEventListener("abh-shelf-rows-updated", boot);
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
</script>
JS;

	return $css . $script;
}

function abh_shelf_country_phrase() {
	$code = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
	if ( strlen( $code ) !== 2 ) {
		$code = 'US';
	}
	if ( $code === 'US' ) {
		return array( $code, 'US' );
	}
	$name = function_exists( 'abh_offers_country_name' ) ? abh_offers_country_name( $code ) : '';
	return array( $code, $name !== '' ? $name : $code );
}

function abh_shelf_provider_names( $groups, $want ) {
	$names = array();
	$seen  = array();
	foreach ( (array) $groups as $group ) {
		$key = isset( $group['key'] ) ? sanitize_key( (string) $group['key'] ) : '';
		if ( ! in_array( $key, $want, true ) || empty( $group['providers'] ) || ! is_array( $group['providers'] ) ) {
			continue;
		}
		foreach ( $group['providers'] as $provider ) {
			$full  = isset( $provider['name'] ) ? (string) $provider['name'] : '';
			$short = isset( $provider['short'] ) && $provider['short'] !== ''
				? (string) $provider['short']
				: ( function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $full ) : $full );
			$short = trim( $short );
			if ( $short === '' ) {
				continue;
			}
			$slug = strtolower( $short );
			if ( isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$names[]       = $short;
		}
	}
	return $names;
}

function abh_shelf_stream_line( $tmdb, $country, $place ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return 'Not streaming in ' . $place;
	}
	$groups = array();
	if ( function_exists( 'abh_offers_payload' ) && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready() ) {
		$got = abh_offers_payload( $tmdb, false );
		if ( function_exists( 'abh_offers_is_stale' ) && abh_offers_is_stale( $tmdb ) && ! wp_next_scheduled( 'abh_offers_refresh_one', array( $tmdb ) ) ) {
			wp_schedule_single_event( time(), 'abh_offers_refresh_one', array( $tmdb ) );
		}
		if ( ! is_wp_error( $got ) && is_array( $got ) && ! empty( $got['home']['groups'] ) ) {
			$groups = $got['home']['groups'];
		}
	}
	if ( ! $groups && function_exists( 'abh_tmdb_watch_providers' ) ) {
		$data   = abh_tmdb_watch_providers( $tmdb, $country );
		$groups = isset( $data['groups'] ) ? $data['groups'] : array();
	}
	$stream = abh_shelf_provider_names( $groups, array( 'flatrate', 'free', 'ads' ) );
	if ( $stream ) {
		if ( count( $stream ) > 5 ) {
			$extra  = count( $stream ) - 5;
			$stream = array_slice( $stream, 0, 5 );
			$stream[] = '+' . $extra;
		}
		return 'Streaming in ' . $place . "\n" . implode( ' · ', $stream );
	}
	$rent = abh_shelf_provider_names( $groups, array( 'rent', 'buy' ) );
	if ( $rent ) {
		if ( count( $rent ) > 5 ) {
			$extra = count( $rent ) - 5;
			$rent  = array_slice( $rent, 0, 5 );
			$rent[] = '+' . $extra;
		}
		return 'Rent/buy in ' . $place . "\n" . implode( ' · ', $rent );
	}
	return 'Not streaming in ' . $place;
}

function abh_shelf_disc_line( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( 'abh_edition_list' ) || ! function_exists( 'abh_disc_formats' ) ) {
		return '';
	}
	$have = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$key = function_exists( 'abh_disc_meta' ) ? (string) abh_disc_meta( $post->ID, 'abh_disc_format' ) : '';
		if ( $key !== '' ) {
			$have[ $key ] = true;
		}
	}
	if ( ! $have ) {
		return '';
	}
	$labels = array();
	foreach ( abh_disc_formats() as $key => $label ) {
		if ( isset( $have[ $key ] ) && $key !== 'other' ) {
			$labels[] = $label;
		}
	}
	if ( ! $labels && isset( $have['other'] ) ) {
		$labels[] = 'Other';
	}
	return $labels ? 'Disc: ' . implode( ', ', $labels ) : '';
}

function abh_shelf_avail_markup( $item ) {
	if ( ! function_exists( 'abh_avail_icons_markup' ) ) {
		return '';
	}
	$tmdb  = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	$post  = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
	$icons = abh_avail_icons_markup( $post, $tmdb, false );
	if ( $icons === '' ) {
		return '';
	}
	return '<span class="abh-shelf-avail">' . $icons . '</span>';
}

function abh_shelf_boxes_html( $items, $mode = 'queue' ) {
	$picks = ( $mode === 'picks' );
	$html  = '';
	$icon  = static function ( $name ) {
		return function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( $name ) : '';
	};
	foreach ( $items as $item ) {
		if ( $picks && ! empty( $item['slot'] ) ) {
			$html .= '<span class="abh-shelf-slot" aria-hidden="true"></span>';
			continue;
		}
		$title  = (string) $item['title'];
		$year   = (string) $item['year'];
		$poster = (string) $item['poster'];
		$link   = ! empty( $item['entry_url'] ) ? (string) $item['entry_url'] : (string) $item['permalink'];
		$img    = $poster !== ''
			? '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />'
			: '';

		$entry = isset( $item['entry_id'] ) ? (int) $item['entry_id'] : 0;
		$tmdb  = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		$post  = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
		if ( $picks ) {
			$html .= '<span class="abh-shelf-pick abh-taste-tile" data-movie-id="' . esc_attr( (string) $post ) . '" data-tmdb="' . esc_attr( $tmdb ) . '">';
		}
		$box_tag = $picks ? 'span' : 'a';
		$html .= '<' . $box_tag . ( $picks ? '' : ' href="' . esc_url( $link ) . '"' ) . ' class="abh-shelf-box" aria-label="' . esc_attr( $title ) . '"' . ( $entry > 0 ? ' data-entry-id="' . esc_attr( (string) $entry ) . '"' : '' ) . ( $tmdb !== '' ? ' data-tmdb="' . esc_attr( $tmdb ) . '"' : '' ) . '>';
		$html .= '<span class="abh-shelf-foot"></span>';
		$html .= '<span class="abh-shelf-case">';
		$html .= '<span class="abh-shelf-face abh-shelf-lid"></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-base"><span class="abh-shelf-wrap">' . $img . '</span></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-back"></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-right"><span class="abh-shelf-wrap">' . $img . '</span></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-spine">';
		$html .= '<span class="abh-shelf-spine-label"><span class="abh-shelf-spine-label-text">' . esc_html( $title ) . '</span></span>';
		$html .= '</span>';
		$html .= '<span class="abh-shelf-face abh-shelf-cover">';
		$preview = '';
		$trailer = '';
		if ( $picks ) {
			$preview = function_exists( 'abh_tmdb_overview_preview_html' ) ? abh_tmdb_overview_preview_html( $post, $tmdb ) : '';
			$trailer = isset( $item['trailer'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $item['trailer'] ) : '';
			if ( $trailer === '' && $post > 0 ) {
				$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post, 'cf_trailer_key', true ) );
			}
			$html .= '<a class="abh-shelf-cover-link" href="' . esc_url( $link ) . '">';
		}
		if ( $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" />';
		} else {
			$html .= '<span class="abh-shelf-noposter">' . esc_html( $title ) . '</span>';
		}
		if ( $picks ) {
			$html .= '</a>';
			$html .= $preview;
		}
		$html .= '<span class="abh-shelf-wear" aria-hidden="true"></span>';
		if ( $picks ) {
			if ( $preview !== '' ) {
				$html .= '<button type="button" class="abh-taste-listing-cue" aria-label="' . esc_attr__( 'Synopsis', 'abh' ) . '" aria-pressed="false">';
				$html .= '<span aria-hidden="true">&hellip;</span>';
				$html .= '<span class="abh-icon-tip">' . esc_html__( 'Synopsis', 'abh' ) . '</span>';
				$html .= '</button>';
			}
			if ( $trailer !== '' ) {
				$play_label = $title;
				if ( $year !== '' ) {
					$play_label .= ' (' . $year . ')';
				}
				$html .= '<button type="button" class="abh-taste-trailer" data-trailer="' . esc_attr( $trailer ) . '" aria-label="' . esc_attr( sprintf( 'Play trailer: %s', $play_label ) ) . '">';
				$html .= '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><polygon points="8.2,5.8 18.2,12 8.2,18.2" fill="currentColor"/></svg>';
				$html .= '</button>';
			}
			$html .= '<span class="abh-taste-actions">';
			if ( $tmdb !== '' ) {
				$html .= '<button type="button" class="abh-icon-btn abh-taste-someday" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr__( 'Someday', 'abh' ) . '">' . $icon( 'bookmark' ) . '<span class="abh-icon-tip">' . esc_html__( 'Someday', 'abh' ) . '</span></button>';
				$html .= '<button type="button" class="abh-icon-btn abh-mystuff-mark-watch" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1" aria-label="' . esc_attr__( 'Saw it', 'abh' ) . '">' . $icon( 'eye' ) . '<span class="abh-icon-tip">' . esc_html__( 'Saw it', 'abh' ) . '</span></button>';
				$html .= '<button type="button" class="abh-icon-btn abh-heart-watched" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr__( 'Saw it, loved it!', 'abh' ) . '">' . $icon( 'heart' ) . '<span class="abh-icon-tip">' . esc_html__( 'Saw it, loved it!', 'abh' ) . '</span></button>';
			}
			$html .= '</span>';
		}
		$html .= '</span>';
		$html .= '</span>';
		if ( ! $picks ) {
			$html .= '<span class="abh-shelf-caption"><span class="abh-shelf-name">' . esc_html( $title );
			if ( $year !== '' ) {
				$html .= '<span class="abh-shelf-year">' . esc_html( $year ) . '</span>';
			}
			$html .= '</span>';
			$html .= abh_shelf_avail_markup( $item );
			$html .= '</span>';
		}
		$html .= '</' . $box_tag . '>';
		if ( $picks ) {
			$label = $title;
			if ( $year !== '' ) {
				$label .= ' (' . $year . ')';
			}
			$html .= '<div class="abh-taste-meta">';
			$html .= '<a class="abh-taste-name" href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>';
			$country = ( $post > 0 && function_exists( 'abh_taste_country_line' ) ) ? abh_taste_country_line( $post ) : '';
			if ( $country !== '' ) {
				$html .= '<p class="abh-taste-country">' . esc_html( $country ) . '</p>';
			}
			$reasons = array();
			if ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) {
				$reasons = $item['reasons'];
			}
			foreach ( $reasons as $reason ) {
				$reason = trim( (string) $reason );
				if ( $reason === '' ) {
					continue;
				}
				$seed = ! empty( $item['seed'] ) ? (int) $item['seed'] : 0;
				$html .= '<p class="abh-taste-reason">' . ( function_exists( 'abh_taste_reason_markup' ) ? abh_taste_reason_markup( $reason, $seed ) : esc_html( $reason ) ) . '</p>';
			}
			$html .= '</div></span>';
		}
	}
	if ( $picks ) {
		for ( $n = count( $items ); $n < 6; $n++ ) {
			$html .= '<span class="abh-shelf-slot" aria-hidden="true"></span>';
		}
	}
	return $html;
}

function abh_shelf_markup( $context = 'page' ) {
	$is_header  = ( $context === 'header' );
	$is_home    = ( $context === 'home' );
	$is_modal   = ( $context === 'modal' );
	$is_someday = ( $context === 'someday' );
	$items      = ( $is_home ) ? array() : abh_shelf_collect_items();
	$picks      = array();
	$show_picks = false;
	if ( $is_home && is_user_logged_in() ) {
		$picks      = abh_shelf_picks_items();
		$show_picks = ! empty( $picks );
	}
	$next_href = abh_shelf_next_href();
	$html      = abh_shelf_assets();

	if ( ! $is_header && ! $is_home && ! $is_modal && ! is_user_logged_in() ) {
		return '<p class="abh-shelf-empty">Sign in to see your shelf.</p>';
	}

	$wrap = 'abh-shelf';
	if ( $is_header ) {
		$wrap .= ' is-header';
	} elseif ( $is_home ) {
		$wrap .= ' is-home';
		if ( $show_picks ) {
			$wrap .= ' is-picks';
		}
	} elseif ( $is_modal ) {
		$wrap .= ' is-modal';
	} elseif ( $is_someday ) {
		$wrap .= ' is-someday';
	} else {
		$wrap = 'abh-library-wrap abh-shelf';
	}
	$sort_attr = '';
	if ( is_user_logged_in() && ( $items || $show_picks ) ) {
		if ( $items && ! $show_picks ) {
			$wrap .= ' is-sortable';
		}
		$sort_attr = ' data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '"';
	}
	$html .= '<div class="' . $wrap . '"' . $sort_attr . '>';

	if ( $is_home ) {
		$html .= '<div class="abh-shelf-home-rail">';
		if ( is_user_logged_in() ) {
			$counts      = function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts() : array( 'watched' => 0, 'unwatched' => 0 );
			$watched_n   = isset( $counts['watched'] ) ? (int) $counts['watched'] : 0;
			$watched_url = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
			$tv          = function_exists( 'abh_saw_tv_icon_html' ) ? abh_saw_tv_icon_html() : ( function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'eye' ) : '' );
			$html       .= '<a class="abh-shelf-rail-link abh-shelf-rail-watched" href="' . esc_url( $watched_url ) . '" data-count="' . esc_attr( (string) $watched_n ) . '" aria-label="' . esc_attr__( 'Saw it', 'abh' ) . '" title="' . esc_attr__( 'Saw it', 'abh' ) . '">' . $tv . '<span class="abh-shelf-rail-count">' . esc_html( number_format_i18n( $watched_n ) ) . '</span></a>';
		}
	}

	if ( $is_someday ) {
		$html .= '<p class="abh-shelf-label">' . esc_html__( 'Next Up', 'abh' ) . '</p>';
		$html .= '<div class="abh-shelf-someday-rail">';
	}

	if ( $show_picks ) {
		$html .= '<div class="abh-shelf-picks-block">';
		$html .= '<div class="abh-shelf-stage"><div class="abh-shelf-row">';
		$html .= abh_shelf_boxes_html( $picks, 'picks' );
		$html .= '</div></div>';
		$html .= '<div class="abh-shelf-picks-tools">';
		$html .= '<button type="button" class="abh-shelf-picks-undo" hidden>' . esc_html__( 'Undo', 'abh' ) . '</button>';
		$html .= '<button type="button" class="abh-shelf-picks-clear">' . esc_html__( 'Next', 'abh' ) . '</button>';
		$html .= '</div>';
		$html .= '</div>';
	} elseif ( empty( $items ) ) {
		if ( $is_home ) {
			if ( ! is_user_logged_in() ) {
				$html .= '<p class="abh-shelf-empty"><a href="' . esc_url( wp_login_url( $next_href ) ) . '">Sign in</a> to see Picks for me.</p>';
			} else {
				$html .= '<p class="abh-shelf-empty">No picks right now. Answer a few questions or open Picks for me.</p>';
			}
		} else {
			$html .= '<p class="abh-shelf-empty">Nothing in Next Up yet.</p>';
		}
	} else {
		$html .= '<div class="abh-shelf-stage"><div class="abh-shelf-row">';
		$html .= abh_shelf_boxes_html( $items );
		$html .= '</div></div>';
	}
	if ( $is_home ) {
		if ( is_user_logged_in() ) {
			$counts      = isset( $counts ) && is_array( $counts ) ? $counts : ( function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts() : array( 'watched' => 0, 'unwatched' => 0 ) );
			$someday_n   = isset( $counts['unwatched'] ) ? (int) $counts['unwatched'] : 0;
			$someday_url = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'unwatched' ) : home_url( '/library/?unwatched=1' );
			$stack       = function_exists( 'abh_someday_stack_icon_html' ) ? abh_someday_stack_icon_html() : '';
			$html       .= '<a class="abh-shelf-rail-link abh-shelf-rail-someday" href="' . esc_url( $someday_url ) . '" data-count="' . esc_attr( (string) $someday_n ) . '" aria-label="' . esc_attr__( 'Someday Stack', 'abh' ) . '" title="' . esc_attr__( 'Someday Stack', 'abh' ) . '">' . $stack . '<span class="abh-shelf-rail-count">' . esc_html( number_format_i18n( $someday_n ) ) . '</span></a>';
		}
		$html .= '</div>';
	}
	if ( $is_someday ) {
		$wand  = '<svg class="abh-conjure-wand" width="40" height="40" viewBox="0 0 24 24" fill="none" aria-hidden="true"><g transform="translate(0 2.6)"><path d="M9.5 2l1.2 3.6L14.3 6.8l-3.6 1.2L9.5 11.6 8.3 8 4.7 6.8 8.3 5.6z" fill="currentColor"/><path d="M16 11l.8 2.4 2.4.8-2.4.8-.8 2.4-.8-2.4L13.2 14l2.4-.8z" fill="currentColor"/></g></svg>';
		$html .= '<button type="button" class="abh-shelf-rail-conjure" data-abh-open-conjure="1" aria-label="' . esc_attr__( 'Conjure', 'abh' ) . '" title="' . esc_attr__( 'Conjure', 'abh' ) . '">' . $wand . '</button>';
		$html .= '</div>';
	}
	$html .= '</div>';

	return $html;
}

function abh_shelf_shortcode() {
	return abh_shelf_markup( 'page' );
}
add_shortcode( 'abh_shelf', 'abh_shelf_shortcode' );

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || ! is_user_logged_in() ) {
			return;
		}
		$close = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'clear' ) : '&times;';
		echo '<style id="abh-nextup-modal-css">';
		echo '#abh-nextup-modal{position:fixed;inset:0;z-index:100092;display:flex;align-items:center;justify-content:center;padding:24px 16px;background:rgba(6,12,16,.84);overflow:auto;}';
		echo '#abh-nextup-modal[hidden]{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-modal-card{position:relative;overflow:hidden;display:flex;flex-direction:column;justify-content:center;box-sizing:border-box;width:min(1120px,100%);height:min(720px,calc(100vh - 48px));max-height:min(720px,calc(100vh - 48px));margin:0 auto;padding:22px 36px 18px;border:1px solid rgba(201,140,40,.5);border-radius:16px;background:#13202a;box-shadow:0 24px 64px rgba(0,0,0,.55);}';
		echo '#abh-nextup-modal .abh-nextup-modal-close{appearance:none;-webkit-appearance:none;position:absolute;top:12px;right:12px;z-index:30;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:0;line-height:0;cursor:pointer;}';
		echo '#abh-nextup-modal .abh-nextup-modal-close svg{display:block;width:16px;height:16px;}';
		echo '#abh-nextup-modal .abh-nextup-modal-close:hover,#abh-nextup-modal .abh-nextup-modal-close:focus-visible{background:#F4C15A;color:#1a2a35;outline:none;}';
		echo '#abh-nextup-modal .abh-nextup-modal-stage{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;justify-content:center;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal{width:100%;max-width:100%;margin:0;padding:12px 8px 0;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-row{justify-content:center;padding:12px 24px 16px 40px;}';
		echo 'body.abh-nextup-modal-open{overflow:hidden;}';
		echo '</style>';
		echo '<div id="abh-nextup-modal" hidden>';
		echo '<div class="abh-nextup-modal-card" role="dialog" aria-modal="true" tabindex="-1" aria-label="' . esc_attr__( 'Next Up', 'abh' ) . '">';
		echo '<button type="button" class="abh-nextup-modal-close" aria-label="' . esc_attr__( 'Close', 'abh' ) . '">' . $close . '</button>';
		echo '<div class="abh-nextup-modal-stage">';
		echo function_exists( 'abh_shelf_markup' ) ? abh_shelf_markup( 'modal' ) : '';
		echo '</div></div></div>';
		echo '<script>(function(){';
		echo 'var modal=document.getElementById("abh-nextup-modal");';
		echo 'if(!modal)return;';
		echo 'function open(){modal.hidden=false;document.body.classList.add("abh-nextup-modal-open");var card=modal.querySelector(".abh-nextup-modal-card");if(card)card.focus();}';
		echo 'function close(){modal.hidden=true;document.body.classList.remove("abh-nextup-modal-open");}';
		echo 'window.abhOpenNextUpModal=open;';
		echo 'document.addEventListener("click",function(e){var btn=e.target.closest("[data-abh-open-nextup]");if(btn){e.preventDefault();open();return;}if(e.target===modal||e.target.closest(".abh-nextup-modal-close")){e.preventDefault();close();}});';
		echo 'document.addEventListener("keydown",function(e){if(e.key==="Escape"&&!modal.hidden)close();});';
		echo '})();</script>';
	},
	40
);
