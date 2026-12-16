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

function abh_shelf_queue_limit() {
	$limit = defined( 'ABH_LIBRARY_QUEUE_LIMIT' ) ? (int) ABH_LIBRARY_QUEUE_LIMIT : 4;
	return $limit > 0 ? $limit : 4;
}

function abh_header_nextup_dock_markup() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$limit  = abh_shelf_queue_limit();
	$items  = abh_shelf_collect_items();
	$filled = 0;
	$slots  = '';
	for ( $i = 0; $i < $limit; $i++ ) {
		$item   = isset( $items[ $i ] ) && is_array( $items[ $i ] ) ? $items[ $i ] : null;
		$poster = ( $item && ! empty( $item['poster'] ) ) ? (string) $item['poster'] : '';
		if ( $poster !== '' ) {
			$filled++;
			$slots .= '<img src="' . esc_url( $poster ) . '" alt="" width="44" height="66" />';
		} else {
			$slots .= '<span class="abh-nextup-dock-slot is-empty"></span>';
		}
	}
	$label = __( 'Next Up', 'abh' );
	$compact_label = $filled > 0
		? sprintf(
			/* translators: %d: films in Next Up */
			_n( 'Next Up, %d film in queue', 'Next Up, %d films in queue', $filled, 'abh' ),
			$filled
		)
		: $label;
	$queue = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'queue' ) : '';
	$html  = '<div id="abh-nextup-dock" data-slots="' . esc_attr( (string) $limit ) . '" data-count="' . esc_attr( (string) $filled ) . '"' . ( $filled < 1 ? ' class="is-empty"' : '' ) . '>';
	$html .= '<button type="button" class="abh-nextup-dock-open abh-nextup-dock-strip" data-abh-open-nextup="1" aria-label="' . esc_attr( $label ) . '">';
	$html .= '<span class="abh-nextup-dock-posters" aria-hidden="true">' . $slots . '</span>';
	$html .= '</button>';
	$html .= '<button type="button" class="abh-header-icon abh-nextup-dock-compact" aria-expanded="false" aria-label="' . esc_attr( $compact_label ) . '">';
	$html .= $queue;
	if ( $filled > 0 ) {
		$html .= '<span class="abh-header-icon-badge">' . esc_html( (string) $filled ) . '</span>';
	} else {
		$html .= '<span class="abh-header-icon-badge" hidden>0</span>';
	}
	$html .= '</button>';
	$html .= '<div class="abh-nextup-dock-pop" hidden>';
	$html .= '<div class="abh-nextup-dock-pop-posters" aria-hidden="true">' . $slots . '</div>';
	$html .= '<button type="button" class="abh-nextup-dock-pop-open" data-abh-open-nextup="1">' . esc_html__( 'View queue', 'abh' ) . '</button>';
	$html .= '</div>';
	$html .= '</div>';
	return $html;
}

function abh_shelf_collect_items() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	if ( function_exists( 'abh_library_heal_ephemeral_queue_once' ) ) {
		abh_library_heal_ephemeral_queue_once( get_current_user_id() );
	}
	if ( function_exists( 'abh_library_heal_picks_queue_origin' ) ) {
		abh_library_heal_picks_queue_origin( get_current_user_id() );
	}
	$result = abh_library_query(
		array(
			'user_id'  => get_current_user_id(),
			'watched'  => 'saved',
			'sort'     => 'queue',
			// Paint every queued tape, even past the cap, so a member who
			// already held six can return the surplus to Someday.
			'per_page' => max( abh_shelf_queue_limit(), 24 ),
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
function abh_home_picks_limit() {
	if ( defined( 'ABH_TASTE_LIMIT_DEFAULT' ) ) {
		return max( 12, (int) ABH_TASTE_LIMIT_DEFAULT );
	}
	return 24;
}

/**
 * How many tapes the home carousel holds at once.
 *
 * Next used to append until eighty films sat in user meta, oldest first, so
 * new ranked tapes were the ones that fell off. This is a rolling window:
 * passed tapes drop from the front as fresh ones land, and a bloated row is
 * cut back to the tapes around the cursor.
 */
function abh_home_picks_keep() {
	return max( 24, abh_home_picks_limit() );
}

function abh_home_picks_behind() {
	return 12;
}

function abh_home_picks_cursor_open( $n, $cursor ) {
	$n      = (int) $n;
	$cursor = (int) $cursor;
	if ( $n >= 5 && $cursor < 2 ) {
		return 2;
	}
	if ( $n >= 3 && $cursor < 1 ) {
		return 1;
	}
	if ( $n && $cursor > $n - 1 ) {
		return $n - 1;
	}
	return $cursor < 0 ? 0 : $cursor;
}

function abh_home_picks_item_id( $item ) {
	if ( ! is_array( $item ) ) {
		return 0;
	}
	$id = isset( $item['id'] ) ? (int) $item['id'] : 0;
	if ( $id < 1 && isset( $item['movie_post_id'] ) ) {
		$id = (int) $item['movie_post_id'];
	}
	return $id;
}

/**
 * Cut a stored row down to the rolling window.
 *
 * Keeps the current tape, a run of passed tapes for Previous, and the films
 * still ahead. Tapes the member has already passed are the ones that leave.
 *
 * @param array $items  Payload items.
 * @param int   $cursor Index of the tape in view.
 * @param int   $keep   Window size.
 * @return array{items:array,cursor:int,dropped:array}
 */
function abh_home_picks_window( $items, $cursor, $keep = 0 ) {
	$slots = array();
	foreach ( array_values( (array) $items ) as $item ) {
		if ( ! abh_home_picks_is_slot( $item ) ) {
			$slots[] = $item;
		}
	}
	$n      = count( $slots );
	$cursor = (int) $cursor;
	if ( $cursor < 0 ) {
		$cursor = 0;
	}
	if ( $n && $cursor > $n - 1 ) {
		$cursor = $n - 1;
	} elseif ( ! $n ) {
		$cursor = 0;
	}
	$keep    = max( 3, (int) ( $keep ? $keep : abh_home_picks_keep() ) );
	$behind  = min( abh_home_picks_behind(), max( 1, $keep - 3 ) );
	$dropped = array();
	if ( $n > $keep ) {
		$start = min( max( 0, $cursor - $behind ), max( 0, $n - $keep ) );
		if ( $start > 0 ) {
			$dropped = array_slice( $slots, 0, $start );
			$slots   = array_slice( $slots, $start );
			$cursor -= $start;
			$n       = count( $slots );
		}
		if ( $n > $keep ) {
			$slots = array_slice( $slots, 0, $keep );
			$n     = count( $slots );
			if ( $cursor > $n - 1 ) {
				$cursor = $n - 1;
			}
		}
	}
	return array(
		'items'    => $slots,
		'cursor'   => $cursor,
		'dropped'  => $dropped,
	);
}

function abh_home_picks_request_tmdb( $key = 'now_tmdb' ) {
	$tmdb = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
	$tmdb = is_string( $tmdb ) ? $tmdb : '';
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		return (string) abh_normalize_tmdb_id( $tmdb );
	}
	return (string) preg_replace( '/[^0-9]/', '', $tmdb );
}

/**
 * Index of the tape the member was on, by id first so a trimmed row still
 * opens on the same film.
 *
 * @param array  $items    Payload items.
 * @param int    $cursor   Fallback index.
 * @param int    $movie_id Current tape's post id.
 * @param string $tmdb     Current tape's TMDB id.
 * @return int
 */
function abh_home_picks_index( $items, $cursor, $movie_id = 0, $tmdb = '' ) {
	$slots    = array_values( (array) $items );
	$n        = count( $slots );
	$cursor   = (int) $cursor;
	$movie_id = (int) $movie_id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = (string) preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	if ( $n < 1 ) {
		return 0;
	}
	if ( $movie_id > 0 ) {
		foreach ( $slots as $i => $item ) {
			list( $post ) = abh_home_picks_ids( $item );
			if ( $post === $movie_id ) {
				return (int) $i;
			}
		}
	}
	if ( $tmdb !== '' ) {
		foreach ( $slots as $i => $item ) {
			list( , $item_tmdb ) = abh_home_picks_ids( $item );
			if ( $item_tmdb !== '' && $item_tmdb === $tmdb ) {
				return (int) $i;
			}
		}
	}
	if ( $cursor < 0 ) {
		return 0;
	}
	if ( $cursor > $n - 1 ) {
		return $n - 1;
	}
	return $cursor;
}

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

function abh_home_picks_state( $user_id ) {
	$user_id = (int) $user_id;
	$empty   = array(
		'items'  => array(),
		'cursor' => 0,
	);
	if ( $user_id < 1 ) {
		return $empty;
	}
	$raw = get_user_meta( $user_id, abh_home_picks_meta_key(), true );
	if ( ! is_array( $raw ) || empty( $raw['items'] ) || ! is_array( $raw['items'] ) ) {
		return $empty;
	}
	$items = array();
	foreach ( array_values( $raw['items'] ) as $item ) {
		if ( ! abh_home_picks_is_slot( $item ) ) {
			$items[] = $item;
		}
	}
	$n      = count( $items );
	$cursor = isset( $raw['cursor'] ) ? (int) $raw['cursor'] : ( $n >= 3 ? 1 : 0 );
	$pin    = isset( $raw['movie_id'] ) ? (int) $raw['movie_id'] : 0;
	$tmdb   = isset( $raw['tmdb'] ) ? (string) $raw['tmdb'] : '';
	$cursor = abh_home_picks_index( $items, $cursor, $pin, $tmdb );
	return array(
		'items'  => $items,
		'cursor' => $cursor,
	);
}

function abh_home_picks_read( $user_id ) {
	$state = abh_home_picks_state( $user_id );
	return $state['items'];
}

function abh_home_picks_write( $user_id, $items, $cursor = null ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	if ( $cursor === null ) {
		$prev   = abh_home_picks_state( $user_id );
		$cursor = (int) $prev['cursor'];
	}
	$window = abh_home_picks_window( $items, $cursor );
	$slots  = $window['items'];
	$cursor = $window['cursor'];
	if ( $window['dropped'] && function_exists( 'abh_taste_mark_seen' ) ) {
		$seen = array();
		foreach ( $window['dropped'] as $item ) {
			$id = abh_home_picks_item_id( $item );
			if ( $id > 0 ) {
				$seen[] = $id;
			}
		}
		if ( $seen ) {
			abh_taste_mark_seen( $user_id, $seen );
		}
	}
	$pin  = 0;
	$tmdb = '';
	if ( isset( $slots[ $cursor ] ) ) {
		list( $pin, $tmdb ) = abh_home_picks_ids( $slots[ $cursor ] );
	}
	update_user_meta(
		$user_id,
		abh_home_picks_meta_key(),
		array(
			'items'    => $slots,
			'cursor'   => $cursor,
			'movie_id' => (int) $pin,
			'tmdb'     => (string) $tmdb,
			'saved'    => time(),
		)
	);
}

function abh_home_picks_clear( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id > 0 ) {
		delete_user_meta( $user_id, abh_home_picks_meta_key() );
	}
}

function abh_home_picks_mix_us( $items, $cursor = 0, $user_id = 0 ) {
	$items = array_values( (array) $items );
	if ( ! $items || ! function_exists( 'abh_taste_ensure_american_indie' ) ) {
		return $items;
	}
	$cursor  = (int) $cursor;
	$visible = defined( 'ABH_TASTE_VISIBLE_SEATS' ) ? (int) ABH_TASTE_VISIBLE_SEATS : 6;
	$want    = defined( 'ABH_TASTE_US_INDIE_SEATS' ) ? (int) ABH_TASTE_US_INDIE_SEATS : 2;
	$short   = false;
	for ( $start = 0; $start < count( $items ); $start += $visible ) {
		$end  = min( $start + $visible, count( $items ) );
		$have = 0;
		for ( $i = $start; $i < $end; $i++ ) {
			$id = abh_home_picks_item_id( $items[ $i ] );
			if ( $id && function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $id ) ) {
				$have++;
			}
		}
		if ( $have < $want ) {
			$short = true;
			break;
		}
	}
	if ( ! $short ) {
		return $items;
	}
	$pin = 0;
	if ( isset( $items[ $cursor ] ) ) {
		$pin = abh_home_picks_item_id( $items[ $cursor ] );
	}
	$profile = array();
	if ( $user_id > 0 && function_exists( 'abh_taste_profile' ) ) {
		$profile = abh_taste_profile( $user_id );
	}
	$mixed = abh_taste_ensure_american_indie( $items, $visible, $want, $profile, $pin );
	$out     = array();
	foreach ( (array) $mixed as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$id = function_exists( 'abh_taste_payload_id' ) ? abh_taste_payload_id( $item ) : 0;
		if ( $id > 0 ) {
			if ( empty( $item['id'] ) ) {
				$item['id'] = $id;
			}
			if ( empty( $item['movie_post_id'] ) ) {
				$item['movie_post_id'] = $id;
			}
		}
		$out[] = $item;
	}
	return $out;
}

function abh_home_picks_merge( $user_id, $items, $cursor = null, $mix = false ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	$state = abh_home_picks_state( $user_id );
	$slots = $state['items'];
	$have  = array();
	foreach ( $slots as $item ) {
		$id   = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : ( isset( $item['id'] ) ? (int) $item['id'] : 0 );
		$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		if ( $id > 0 ) {
			$have[ $id ] = true;
		}
		if ( $tmdb !== '' ) {
			$have[ 'tmdb:' . $tmdb ] = true;
		}
	}
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) || abh_home_picks_is_slot( $item ) ) {
			continue;
		}
		$id   = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : ( isset( $item['id'] ) ? (int) $item['id'] : 0 );
		$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		if ( ( $id > 0 && isset( $have[ $id ] ) ) || ( $tmdb !== '' && isset( $have[ 'tmdb:' . $tmdb ] ) ) ) {
			continue;
		}
		$slots[] = $item;
		if ( $id > 0 ) {
			$have[ $id ] = true;
		}
		if ( $tmdb !== '' ) {
			$have[ 'tmdb:' . $tmdb ] = true;
		}
	}
	$cursor = $cursor === null ? $state['cursor'] : $cursor;
	if ( $mix ) {
		$slots = abh_home_picks_mix_us( $slots, $cursor, $user_id );
	}
	abh_home_picks_write( $user_id, $slots, $cursor );
}

function abh_home_picks_ids( $item ) {
	$post = 0;
	$tmdb = '';
	if ( is_array( $item ) ) {
		$post = isset( $item['id'] ) ? (int) $item['id'] : 0;
		if ( $post < 1 && isset( $item['movie_post_id'] ) ) {
			$post = (int) $item['movie_post_id'];
		}
		$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		if ( $tmdb === '' && isset( $item['tmdb_id'] ) ) {
			$tmdb = (string) $item['tmdb_id'];
		}
	}
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
	}
	return array( $post, $tmdb );
}

function abh_home_picks_omit( $items, $cursor, $movie_id = 0, $tmdb = '', $owned = null, $hidden = null, $keep_history = false ) {
	$movie_id = (int) $movie_id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	$keep   = array();
	$before = 0;
	$source = array_values( (array) $items );
	$cursor = (int) $cursor;
	foreach ( $source as $i => $item ) {
		list( $post, $item_tmdb ) = abh_home_picks_ids( $item );
		$explicit = ( $movie_id > 0 && $post === $movie_id )
			|| ( $tmdb !== '' && $item_tmdb !== '' && $item_tmdb === $tmdb );
		$owned_hit  = false;
		$queued_hit = false;
		if ( is_array( $owned ) ) {
			if ( $post > 0 && ! empty( $owned['posts'][ $post ] ) ) {
				$owned_hit = true;
			} elseif ( $item_tmdb !== '' && ! empty( $owned['tmdbs'][ $item_tmdb ] ) ) {
				$owned_hit = true;
			}
			if ( $post > 0 && ! empty( $owned['queued_posts'][ $post ] ) ) {
				$queued_hit = true;
			} elseif ( $item_tmdb !== '' && ! empty( $owned['queued_tmdbs'][ $item_tmdb ] ) ) {
				$queued_hit = true;
			}
		}
		$hidden_hit = is_array( $hidden ) && $post > 0 && isset( $hidden[ $post ] );
		$rejected   = ( $post > 0 && function_exists( 'abh_picks_is_rejected' ) && abh_picks_is_rejected( $post ) )
			|| ( $item_tmdb !== '' && function_exists( 'abh_picks_is_rejected_tmdb' ) && abh_picks_is_rejected_tmdb( $item_tmdb ) );
		$library_hit = $owned_hit || $hidden_hit || $rejected;
		// Next Up and Picks are exclusive: a queued tape never stays as a
		// passed Pick, even behind the cursor. Other library films can remain
		// in history so Previous still walks tapes the member already saw.
		$drop        = $explicit || $queued_hit || ( $library_hit && ( ! $keep_history || $i >= $cursor ) );
		if ( $drop ) {
			if ( $i < $cursor ) {
				$before++;
			}
			continue;
		}
		$keep[] = $item;
	}
	$n      = count( $keep );
	$cursor = max( 0, (int) $cursor - $before );
	if ( $n && $cursor > $n - 1 ) {
		$cursor = $n - 1;
	} elseif ( ! $n ) {
		$cursor = 0;
	}
	return array(
		'items'   => $keep,
		'cursor'  => $cursor,
		'dropped' => count( $source ) - $n,
	);
}

function abh_home_picks_drop_movie( $user_id, $movie_id = 0, $tmdb = '' ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	if ( $user_id < 1 ) {
		return;
	}
	$state = abh_home_picks_state( $user_id );
	if ( ! $state['items'] ) {
		return;
	}
	$out = abh_home_picks_omit( $state['items'], $state['cursor'], $movie_id, $tmdb, null, null, true );
	if ( $out['dropped'] < 1 ) {
		return;
	}
	abh_home_picks_write( $user_id, $out['items'], $out['cursor'] );
}

function abh_home_picks_hole( $user_id, $movie_id, $index = 0 ) {
	$user_id  = (int) $user_id;
	$movie_id = (int) $movie_id;
	$index    = max( 0, (int) $index );
	if ( $user_id < 1 ) {
		return;
	}
	if ( $movie_id > 0 ) {
		abh_home_picks_drop_movie( $user_id, $movie_id );
		return;
	}
	$slots = abh_home_picks_read( $user_id );
	if ( ! $slots ) {
		return;
	}
	$slots = array_values( $slots );
	if ( isset( $slots[ $index ] ) ) {
		unset( $slots[ $index ] );
	}
	abh_home_picks_write( $user_id, array_values( $slots ) );
}

function abh_home_picks_place( $user_id, $item, $index = 0 ) {
	$user_id = (int) $user_id;
	$index   = max( 0, (int) $index );
	if ( $user_id < 1 || ! is_array( $item ) ) {
		return;
	}
	$slots = array_values( (array) abh_home_picks_read( $user_id ) );
	if ( $index >= count( $slots ) ) {
		$slots[] = $item;
	} else {
		$slots[ $index ] = $item;
	}
	abh_home_picks_write( $user_id, $slots );
}

/**
 * Put a film back into the home Picks row as the front selection.
 *
 * Drops any prior copy, inserts at the open cursor, and points the cursor at
 * that slot so the carousel snaps to it as is-picks-now.
 *
 * @param int   $user_id Member id.
 * @param array $item    Pick payload (title/poster/ids).
 * @return array{items:array,cursor:int,item:array}|null
 */
function abh_home_picks_bring_front( $user_id, $item ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! is_array( $item ) ) {
		return null;
	}
	list( $post, $tmdb ) = abh_home_picks_ids( $item );
	if ( $post < 1 && $tmdb === '' ) {
		return null;
	}
	if ( $post > 0 ) {
		if ( empty( $item['id'] ) ) {
			$item['id'] = $post;
		}
		if ( empty( $item['movie_post_id'] ) ) {
			$item['movie_post_id'] = $post;
		}
	}
	$state = abh_home_picks_state( $user_id );
	$out   = abh_home_picks_omit( $state['items'], $state['cursor'], $post, $tmdb, null, null, true );
	$slots = array_values( $out['items'] );
	$n     = count( $slots );
	$cursor = abh_home_picks_cursor_open( $n + 1, (int) $out['cursor'] );
	if ( $cursor > $n ) {
		$cursor = $n;
	}
	if ( $cursor < 0 ) {
		$cursor = 0;
	}
	array_splice( $slots, $cursor, 0, array( $item ) );
	abh_home_picks_write( $user_id, $slots, $cursor );
	return array(
		'items'  => $slots,
		'cursor' => $cursor,
		'item'   => $item,
	);
}

/**
 * Build a home-picks payload from a library row that is leaving for Picks.
 *
 * @param array $row Library row (enriched or raw).
 * @return array|null
 */
function abh_shelf_picks_item_from_library_row( $row ) {
	if ( ! is_array( $row ) ) {
		return null;
	}
	if ( function_exists( 'abh_library_enrich' ) ) {
		$enriched = abh_library_enrich( $row );
		if ( is_array( $enriched ) ) {
			$row = $enriched;
		}
	}
	$post = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : ( isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '' );
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = (string) preg_replace( '/[^0-9]/', '', $tmdb );
	}
	if ( $post < 1 && $tmdb !== '' && function_exists( 'abh_library_resolve_movie_post_id' ) ) {
		$post = (int) abh_library_resolve_movie_post_id( $tmdb );
	}
	$title  = isset( $row['title'] ) ? (string) $row['title'] : '';
	$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
	$link   = isset( $row['permalink'] ) ? (string) $row['permalink'] : '';
	if ( ( $title === '' || $poster === '' ) && $post > 0 && function_exists( 'abh_taste_item_payload' ) ) {
		$from_post = abh_taste_item_payload( $post, 0, array() );
		if ( is_array( $from_post ) && ! empty( $from_post['title'] ) && ! empty( $from_post['poster'] ) ) {
			return abh_shelf_attach_reason(
				abh_shelf_pick_payload(
					$from_post,
					$post,
					$tmdb !== '' ? $tmdb : ( isset( $from_post['tmdb'] ) ? (string) $from_post['tmdb'] : '' ),
					(string) $from_post['title'],
					(string) $from_post['poster'],
					isset( $from_post['url'] ) ? (string) $from_post['url'] : ( isset( $from_post['permalink'] ) ? (string) $from_post['permalink'] : $link )
				)
			);
		}
	}
	if ( $title === '' || $poster === '' ) {
		return null;
	}
	$have = array();
	$item = abh_shelf_pick_try_payload(
		array(
			'id'            => $post,
			'movie_post_id' => $post,
			'tmdb'          => $tmdb,
			'title'         => $title,
			'year'          => isset( $row['year'] ) ? (string) $row['year'] : '',
			'poster'        => $poster,
			'url'           => $link,
			'permalink'     => $link,
		),
		$have,
		true,
		true
	);
	return $item ? abh_shelf_attach_reason( $item ) : null;
}

/**
 * Reinsert a put-back film into Picks and return client restore fields.
 *
 * Call after the library row is gone so omit/owned checks will not drop it.
 *
 * @param int   $user_id Member id.
 * @param array $row     Library row snapshot (pre-delete is fine).
 * @return array{html:string,cursor:int,movie_id:int,tmdb:string}|null
 */
function abh_shelf_picks_return_from_row( $user_id, $row ) {
	$user_id = (int) $user_id;
	$item    = abh_shelf_picks_item_from_library_row( $row );
	if ( $user_id < 1 || ! $item ) {
		return null;
	}
	$brought = abh_home_picks_bring_front( $user_id, $item );
	if ( ! $brought ) {
		return null;
	}
	list( $post, $tmdb ) = abh_home_picks_ids( $item );
	$html = function_exists( 'abh_shelf_boxes_html' )
		? abh_shelf_boxes_html( array( $item ), 'picks', 0 )
		: '';
	return array(
		'html'     => $html,
		'cursor'   => (int) $brought['cursor'],
		'movie_id' => (int) $post,
		'tmdb'     => (string) $tmdb,
	);
}

function abh_shelf_picks_restore_items( $user_id ) {
	$state = abh_home_picks_state( $user_id );
	if ( count( $state['items'] ) < 2 ) {
		return array();
	}
	$items = array();
	$have  = array();
	foreach ( $state['items'] as $item ) {
		if ( is_array( $item ) ) {
			$item['reason']  = '';
			$item['reasons'] = array();
		}
		$payload = abh_shelf_pick_try_payload( $item, $have );
		if ( ! $payload ) {
			continue;
		}
		$items[] = $payload;
	}
	return $items;
}

function abh_shelf_guest_picks_limit() {
	return 20;
}

function abh_shelf_guest_strip_limit() {
	return 11;
}

function abh_shelf_guest_home_day() {
	return function_exists( 'wp_date' ) ? (string) wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
}

function abh_shelf_guest_home_ttl() {
	$tz  = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$now = new DateTimeImmutable( 'now', $tz );
	$end = $now->modify( 'tomorrow' )->setTime( 0, 0, 0 );
	return max( 120, $end->getTimestamp() - $now->getTimestamp() );
}

function abh_shelf_guest_home_cache_key() {
	return 'abh_guest_home_pack_v10_' . abh_shelf_guest_home_day();
}

function abh_shelf_guest_order_ids( array $ids, $salt = 'home' ) {
	$day = abh_shelf_guest_home_day();
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	usort(
		$ids,
		static function ( $a, $b ) use ( $day, $salt ) {
			return strcmp( md5( $day . '|' . $salt . '|' . $a ), md5( $day . '|' . $salt . '|' . $b ) );
		}
	);
	return $ids;
}

function abh_shelf_guest_catalog_pool() {
	$pool = function_exists( 'abh_shelf_picks_pool_ids' ) ? array_values( array_filter( array_map( 'intval', (array) abh_shelf_picks_pool_ids() ) ) ) : array();
	$out  = array();
	$chunk = array();
	$flush = static function () use ( &$chunk, &$out ) {
		if ( ! $chunk ) {
			return;
		}
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $chunk, false, true );
		}
		foreach ( $chunk as $id ) {
			if ( function_exists( 'abh_movie_is_catalog' ) && ! abh_movie_is_catalog( $id ) ) {
				continue;
			}
			if ( function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id ) ) {
				continue;
			}
			$out[] = $id;
		}
		$chunk = array();
	};
	foreach ( $pool as $id ) {
		if ( $id < 1 ) {
			continue;
		}
		$chunk[] = $id;
		if ( count( $chunk ) >= 40 ) {
			$flush();
		}
	}
	$flush();
	return $out;
}

function abh_shelf_guest_payloads_from_ids( array $ids, $want, array &$have ) {
	$want  = max( 0, (int) $want );
	$items = array();
	if ( $want < 1 ) {
		return $items;
	}
	if ( function_exists( '_prime_post_caches' ) && $ids ) {
		_prime_post_caches( array_slice( $ids, 0, min( 160, count( $ids ) ) ), false, true );
	}
	foreach ( $ids as $id ) {
		if ( function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id ) ) {
			continue;
		}
		$payload = function_exists( 'abh_shelf_pick_from_post' )
			? abh_shelf_pick_from_post( $id, $have, false )
			: null;
		if ( ! $payload || empty( $payload['movie_post_id'] ) ) {
			continue;
		}
		$items[] = $payload;
		if ( count( $items ) >= $want ) {
			break;
		}
	}
	return $items;
}

function abh_shelf_guest_cell_row( $item ) {
	if ( ! is_array( $item ) ) {
		return array();
	}
	$title = isset( $item['title'] ) ? (string) $item['title'] : '';
	$year  = isset( $item['year'] ) ? (string) $item['year'] : '';
	$link  = '';
	if ( ! empty( $item['permalink'] ) ) {
		$link = (string) $item['permalink'];
	} elseif ( ! empty( $item['url'] ) ) {
		$link = (string) $item['url'];
	}
	return array(
		'title'         => $title,
		'year'          => $year,
		'poster'        => isset( $item['poster'] ) ? (string) $item['poster'] : '',
		'tmdb_id'       => isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '',
		'id'            => 0,
		'movie_post_id' => isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : ( isset( $item['id'] ) ? (int) $item['id'] : 0 ),
		'permalink'     => $link,
	);
}

function abh_shelf_guest_local_stills( $post_id, $limit = 2, $ensure = false ) {
	$post_id = (int) $post_id;
	$limit   = max( 1, (int) $limit );
	if ( $post_id < 1 || ! function_exists( 'abh_writeup_gallery_items' ) ) {
		return array();
	}
	if ( $ensure && function_exists( 'abh_movie_ensure_catalog_stills' ) ) {
		abh_movie_ensure_catalog_stills( $post_id );
	}
	$out  = array();
	$seen = array();
	foreach ( (array) abh_writeup_gallery_items( $post_id ) as $entry ) {
		$full = '';
		if ( function_exists( 'abh_writeup_gallery_item_urls' ) ) {
			$urls = abh_writeup_gallery_item_urls( $entry, 'w780', 'w1280' );
			$full = isset( $urls['full'] ) ? (string) $urls['full'] : '';
			if ( $full === '' && ! empty( $urls['thumb'] ) ) {
				$full = (string) $urls['thumb'];
			}
		}
		$src = function_exists( 'abh_profile_collage_src_ok' )
			? abh_profile_collage_src_ok( $full )
			: ( preg_match( '#^https?://#i', $full ) ? $full : '' );
		if ( $src === '' || isset( $seen[ $src ] ) ) {
			continue;
		}
		$seen[ $src ] = true;
		$out[]        = $src;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

function abh_shelf_guest_pinboard_pack( $items ) {
	$board_h = function_exists( 'abh_profile_collage_cover_h_pct' )
		? (float) abh_profile_collage_cover_h_pct()
		: 38.049;
	$empty   = array(
		'pins'    => array(),
		'board_h' => $board_h,
	);
	$want       = 14;
	$candidates = array();
	foreach ( (array) $items as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$post  = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : ( isset( $item['id'] ) ? (int) $item['id'] : 0 );
		$title = isset( $item['title'] ) ? (string) $item['title'] : '';
		$year  = isset( $item['year'] ) ? (string) $item['year'] : '';
		$label = $title;
		if ( $title !== '' && $year !== '' ) {
			$label .= ' (' . $year . ')';
		}
		$link = '';
		if ( ! empty( $item['permalink'] ) ) {
			$link = (string) $item['permalink'];
		} elseif ( ! empty( $item['entry_url'] ) ) {
			$link = (string) $item['entry_url'];
		}
		if ( $link === '' && $post > 0 ) {
			$got  = get_permalink( $post );
			$link = is_string( $got ) ? $got : '';
		}
		$kind   = 'still';
		$stills = abh_shelf_guest_local_stills( $post, 2 );
		if ( ! $stills ) {
			$poster = '';
			if ( ! empty( $item['poster'] ) ) {
				$poster = (string) $item['poster'];
			} elseif ( ! empty( $item['src'] ) ) {
				$poster = (string) $item['src'];
			}
			if ( $poster !== '' && function_exists( 'abh_profile_collage_src_ok' ) ) {
				$poster = abh_profile_collage_src_ok( $poster );
			}
			if ( $poster !== '' ) {
				$stills = array( $poster );
				$kind   = 'poster';
			}
		}
		foreach ( $stills as $src ) {
			$candidates[] = array(
				'src'     => $src,
				'kind'    => $kind,
				'tmdb_id' => isset( $item['tmdb'] ) ? (string) $item['tmdb'] : ( isset( $item['tmdb_id'] ) ? (string) $item['tmdb_id'] : '' ),
				'title'   => $title !== '' ? $title : 'Movie',
				'label'   => $label !== '' ? $label : 'Movie',
				'url'     => $link,
			);
		}
	}
	if ( ! $candidates ) {
		return $empty;
	}
	shuffle( $candidates );
	$pins   = array();
	$others = array();
	$z      = 1;
	$scan   = function_exists( 'abh_profile_collage_scan_auto_slots' );
	foreach ( $candidates as $row ) {
		if ( count( $pins ) >= $want ) {
			break;
		}
		$kind   = isset( $row['kind'] ) && $row['kind'] === 'poster' ? 'poster' : 'still';
		$slot   = null;
		$widths = array( (int) wp_rand( 14, 18 ), 16, 14, 12 );
		foreach ( $widths as $w ) {
			$w = (float) $w;
			if ( $scan ) {
				foreach ( array( 'banner', 'any' ) as $region ) {
					$found = abh_profile_collage_scan_auto_slots( $kind, $others, $w, $board_h, $region );
					if ( ! $found ) {
						continue;
					}
					$pick = $found[ wp_rand( 0, count( $found ) - 1 ) ];
					$slot = function_exists( 'abh_profile_collage_jitter_auto_slot' )
						? abh_profile_collage_jitter_auto_slot( $kind, $others, $pick, $board_h, $region )
						: $pick;
					if ( $slot ) {
						break 2;
					}
				}
			} else {
				$slot = array(
					'x' => 2.0 + ( ( wp_rand( 0, 1000 ) / 1000 ) * max( 0.0, 96.0 - $w ) ),
					'y' => 2.0 + ( ( wp_rand( 0, 1000 ) / 1000 ) * 40.0 ),
					'w' => $w,
				);
				break;
			}
		}
		if ( ! $slot ) {
			$w    = 16.0;
			$slot = array(
				'x' => 2.0 + ( ( wp_rand( 0, 1000 ) / 1000 ) * max( 0.0, 96.0 - $w ) ),
				'y' => 2.0 + ( ( wp_rand( 0, 1000 ) / 1000 ) * 40.0 ),
				'w' => $w,
			);
		}
		$z++;
		$pins[] = array(
			'id'      => 'pin' . substr( sha1( $row['src'] . $z ), 0, 10 ),
			'tmdb_id' => $row['tmdb_id'],
			'src'     => $row['src'],
			'kind'    => $kind,
			'placed'  => 1,
			'x'       => round( (float) $slot['x'], 2 ),
			'y'       => round( (float) $slot['y'], 2 ),
			'w'       => (float) $slot['w'],
			'z'       => $z,
			'poster'  => $row['src'],
			'title'   => $row['title'],
			'label'   => $row['label'],
			'url'     => $row['url'],
		);
		if ( function_exists( 'abh_profile_collage_kind_box' ) ) {
			$others[] = abh_profile_collage_kind_box( $kind, $slot['x'], $slot['y'], $slot['w'], $board_h );
		}
	}
	return array(
		'pins'    => $pins,
		'board_h' => $board_h,
	);
}

function abh_shelf_guest_home_pack( $fresh = false ) {
	$key = abh_shelf_guest_home_cache_key();
	if ( ! $fresh ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) && ! empty( $cached['items'] ) && is_array( $cached['items'] ) && count( $cached['items'] ) >= 3 ) {
			return $cached;
		}
	}
	$picks_want     = abh_shelf_guest_picks_limit();
	$strip_want     = abh_shelf_guest_strip_limit();
	$have           = array();
	$pool           = abh_shelf_guest_order_ids( abh_shelf_guest_catalog_pool(), 'catalog' );
	$picks          = abh_shelf_guest_payloads_from_ids( $pool, $picks_want, $have );
	$someday_items  = abh_shelf_guest_payloads_from_ids( $pool, $strip_want, $have );
	$saw_have       = array();
	foreach ( $someday_items as $item ) {
		$sid = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
		if ( $sid > 0 ) {
			$saw_have[ $sid ] = true;
		}
	}
	$saw_items = abh_shelf_guest_payloads_from_ids( abh_shelf_guest_order_ids( $pool, 'saw' ), $strip_want, $saw_have );
	$board          = abh_shelf_guest_pinboard_pack( array_merge( $picks, $someday_items, $saw_items ) );
	$pack           = array(
		'day'     => abh_shelf_guest_home_day(),
		'items'   => $picks,
		'someday' => array_values( array_filter( array_map( 'abh_shelf_guest_cell_row', $someday_items ) ) ),
		'saw'     => array_values( array_filter( array_map( 'abh_shelf_guest_cell_row', $saw_items ) ) ),
		'pins'    => isset( $board['pins'] ) ? $board['pins'] : array(),
		'board_h' => isset( $board['board_h'] ) ? (float) $board['board_h'] : 38.049,
	);
	if ( count( $picks ) >= 3 ) {
		set_transient( $key, $pack, abh_shelf_guest_home_ttl() );
	}
	return $pack;
}

function abh_shelf_guest_picks_items( $fresh = false, $want = 0 ) {
	unset( $want );
	$pack = abh_shelf_guest_home_pack( $fresh );
	return isset( $pack['items'] ) && is_array( $pack['items'] ) ? array_slice( $pack['items'], 0, abh_shelf_guest_picks_limit() ) : array();
}

function abh_shelf_picks_join_html() {
	$join  = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
	$login = wp_login_url( home_url( '/' ) );
	$html  = '<div class="abh-shelf-pick abh-shelf-picks-join" hidden>';
	$html .= '<p class="abh-shelf-picks-join-title">' . esc_html__( 'Join free', 'abh' ) . '</p>';
	$html .= '<p class="abh-shelf-picks-join-copy">' . esc_html__( "That's a sample of Picks. Tell us one film you love and one you've been meaning to see. We'll take it from there.", 'abh' ) . '</p>';
	$html .= '<p class="abh-shelf-picks-join-cta">';
	$html .= '<a class="abh-submit button" href="' . esc_url( $join ) . '">' . esc_html__( 'Join free', 'abh' ) . '</a>';
	$html .= '<a href="' . esc_url( $login ) . '">' . esc_html__( 'Sign in', 'abh' ) . '</a>';
	$html .= '<button type="button" class="abh-shelf-picks-join-back">' . esc_html__( 'Keep looking', 'abh' ) . '</button>';
	$html .= '</p></div>';
	return $html;
}

function abh_shelf_picks_items( $fresh = false, $want = 0 ) {
	if ( ! is_user_logged_in() ) {
		return abh_shelf_guest_picks_items( $fresh, $want );
	}
	$user_id = get_current_user_id();
	$raw     = array();
	if ( $fresh && function_exists( 'abh_taste_clear_desk' ) ) {
		abh_taste_clear_desk( $user_id );
		abh_home_picks_clear( $user_id );
	}
	if ( ! $fresh ) {
		$restored = abh_shelf_picks_restore_items( $user_id );
		if ( count( $restored ) >= 2 ) {
			$state  = abh_home_picks_state( $user_id );
			$owned  = function_exists( 'abh_taste_library_owned' ) ? abh_taste_library_owned( $user_id ) : array( 'posts' => array(), 'tmdbs' => array() );
			$hidden = array();
			if ( function_exists( 'abh_taste_hidden_ids' ) ) {
				foreach ( abh_taste_hidden_ids( $user_id ) as $hid ) {
					$hidden[ (int) $hid ] = true;
				}
			}
			$out = abh_home_picks_omit( $restored, $state['cursor'], 0, '', $owned, $hidden, true );
			if ( count( $out['items'] ) >= 2 ) {
				$mixed  = abh_home_picks_mix_us( $out['items'], $out['cursor'], $user_id );
				$pin    = 0;
				$tmdb   = '';
				if ( isset( $out['items'][ $out['cursor'] ] ) ) {
					list( $pin, $tmdb ) = abh_home_picks_ids( $out['items'][ $out['cursor'] ] );
				}
				$cursor = abh_home_picks_index( $mixed, $out['cursor'], $pin, $tmdb );
				$out    = abh_home_picks_omit( $mixed, $cursor, 0, '', $owned, $hidden, true );
				$mixed  = $out['items'];
				$cursor = abh_home_picks_index( $mixed, $out['cursor'], $pin, $tmdb );
				$cursor = abh_home_picks_cursor_open( count( $mixed ), $cursor );
				abh_home_picks_write( $user_id, $mixed, $cursor );
				return abh_home_picks_read( $user_id );
			}
		}
	}
	// Opening tapes come from the taste desk, not the catalog tail written
	// while the carousel ran. Those fills have no seed, so they would land
	// without a "Because you…" line.
	if ( ! $fresh && function_exists( 'abh_taste_read_desk' ) ) {
		$raw = abh_taste_read_desk( $user_id );
	}
	$profile   = function_exists( 'abh_taste_profile' ) ? abh_taste_profile( $user_id ) : array();
	$has_taste = ! empty( $profile['positives'] );
	$want      = max( (int) $want, abh_home_picks_limit() );
	$solid     = 0;
	foreach ( (array) $raw as $item ) {
		if ( ! abh_home_picks_is_slot( $item ) ) {
			$solid++;
		}
	}
	if ( $solid < $want && $has_taste && function_exists( 'abh_taste_recommend' ) ) {
		$got  = abh_taste_recommend( $user_id, $want, (bool) $fresh, false );
		$more = isset( $got['items'] ) && is_array( $got['items'] ) ? $got['items'] : array();
		$raw  = array_merge( (array) $raw, $more );
	}
	$items = array();
	$have  = array();
	foreach ( (array) $raw as $item ) {
		$payload = abh_shelf_pick_try_payload( $item, $have );
		if ( ! $payload ) {
			continue;
		}
		$items[] = $payload;
		if ( count( $items ) >= $want ) {
			break;
		}
	}
	if ( count( $items ) < $want ) {
		foreach ( abh_shelf_popular_taste_items( $user_id, max( 40, $want * 2 ) ) as $item ) {
			$payload = abh_shelf_pick_try_payload( $item, $have );
			if ( ! $payload ) {
				continue;
			}
			$items[] = $payload;
			if ( count( $items ) >= $want ) {
				break;
			}
		}
	}
	$front = array();
	$tail  = array();
	foreach ( $items as $item ) {
		$has = ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) && trim( (string) $item['reasons'][0] ) !== '' )
			|| ( ! empty( $item['reason'] ) && trim( (string) $item['reason'] ) !== '' );
		if ( $has ) {
			$front[] = $item;
		} else {
			$tail[] = $item;
		}
	}
	$items  = array_merge( $front, $tail );
	$cursor = count( $items ) >= 3 ? 1 : 0;
	if ( $items ) {
		$items = abh_home_picks_mix_us( $items, $cursor, $user_id );
		abh_home_picks_write( $user_id, $items, $cursor );
	}
	return $items;
}

function abh_shelf_pick_try_payload( $item, &$have, $with_reason = true, $allow_owned = false ) {
	if ( ! is_array( $item ) || abh_home_picks_is_slot( $item ) ) {
		return null;
	}
	$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
	$poster = isset( $item['poster'] ) ? (string) $item['poster'] : '';
	if ( $title === '' || $poster === '' ) {
		return null;
	}
	$post_id = isset( $item['id'] ) ? (int) $item['id'] : ( isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0 );
	if ( $post_id > 0 && isset( $have[ $post_id ] ) ) {
		return null;
	}
	$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
	}
	if ( $tmdb === '' && $post_id > 0 && function_exists( 'abh_taste_movie_tmdb' ) ) {
		$tmdb = (string) abh_taste_movie_tmdb( $post_id );
	}
	if ( $tmdb !== '' && isset( $have[ 'tmdb:' . $tmdb ] ) ) {
		return null;
	}
	if ( ! $allow_owned && is_user_logged_in() && function_exists( 'abh_taste_library_owned' ) ) {
		static $owned_by_user = array();
		$uid = get_current_user_id();
		if ( $uid > 0 && ! isset( $owned_by_user[ $uid ] ) ) {
			$owned_by_user[ $uid ] = abh_taste_library_owned( $uid );
		}
		$owned = ( $uid > 0 && isset( $owned_by_user[ $uid ] ) ) ? $owned_by_user[ $uid ] : array();
		if ( $post_id > 0 && ! empty( $owned['queued_posts'][ $post_id ] ) ) {
			return null;
		}
		if ( $tmdb !== '' && ! empty( $owned['queued_tmdbs'][ $tmdb ] ) ) {
			return null;
		}
	}
	$film_key = function_exists( 'abh_taste_film_key' ) ? abh_taste_film_key( $item ) : '';
	if ( $film_key !== '' && isset( $have[ 'film:' . $film_key ] ) ) {
		return null;
	}
	if ( $post_id > 0 && function_exists( 'abh_picks_is_rejected' ) && abh_picks_is_rejected( $post_id ) ) {
		return null;
	}
	if ( $tmdb !== '' && function_exists( 'abh_picks_is_rejected_tmdb' ) && abh_picks_is_rejected_tmdb( $tmdb ) ) {
		return null;
	}
	$link = '';
	if ( ! empty( $item['url'] ) ) {
		$link = (string) $item['url'];
	} elseif ( ! empty( $item['permalink'] ) ) {
		$link = (string) $item['permalink'];
	}
	if ( $link === '' && $post_id > 0 ) {
		$got  = get_permalink( $post_id );
		$link = is_string( $got ) ? $got : '';
	}
	if ( $link === '' && $tmdb !== '' ) {
		$link = home_url( '/movie/' . rawurlencode( $tmdb ) . '/' );
	}
	if ( $post_id > 0 ) {
		$have[ $post_id ] = true;
	}
	if ( $tmdb !== '' ) {
		$have[ 'tmdb:' . $tmdb ] = true;
	}
	if ( $film_key !== '' ) {
		$have[ 'film:' . $film_key ] = true;
	}
	$payload = abh_shelf_pick_payload( $item, $post_id, $tmdb, $title, $poster, $link );
	return $with_reason ? abh_shelf_attach_reason( $payload ) : $payload;
}

function abh_shelf_attach_reason( $payload, $user_id = 0 ) {
	if ( ! is_array( $payload ) ) {
		return $payload;
	}
	if ( ! empty( $payload['reasons'] ) && is_array( $payload['reasons'] ) && trim( (string) $payload['reasons'][0] ) !== '' ) {
		return $payload;
	}
	if ( ! empty( $payload['reason'] ) ) {
		$payload['reasons'] = array( (string) $payload['reason'] );
		return $payload;
	}
	if ( ! function_exists( 'abh_taste_with_seed_reason' ) ) {
		return $payload;
	}
	$id = isset( $payload['movie_post_id'] ) ? (int) $payload['movie_post_id'] : ( isset( $payload['id'] ) ? (int) $payload['id'] : 0 );
	if ( $id < 1 ) {
		return $payload;
	}
	$user_id = (int) $user_id ? (int) $user_id : get_current_user_id();
	static $profiles = array();
	if ( $user_id > 0 && ! isset( $profiles[ $user_id ] ) ) {
		$profiles[ $user_id ] = function_exists( 'abh_taste_profile' ) ? abh_taste_profile( $user_id ) : array();
	}
	$profile = ( $user_id > 0 && isset( $profiles[ $user_id ] ) ) ? $profiles[ $user_id ] : array();
	$got     = abh_taste_with_seed_reason( array_merge( $payload, array( 'id' => $id ) ), $profile );
	if ( empty( $got['reasons'] ) || ! is_array( $got['reasons'] ) ) {
		return $payload;
	}
	$payload['reasons'] = $got['reasons'];
	$payload['reason']  = isset( $got['reason'] ) ? (string) $got['reason'] : (string) $got['reasons'][0];
	$payload['seed']    = isset( $got['seed'] ) ? (int) $got['seed'] : 0;
	return $payload;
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
	if ( $trailer === '' && $post_id > 0 && function_exists( 'abh_movie_ensure_trailer_key' ) ) {
		$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) abh_movie_ensure_trailer_key( $post_id ) );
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
		$user_id = get_current_user_id();
		$keep    = array();
		foreach ( array( 'keep', 'hide' ) as $key ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			$raw = wp_unslash( $_POST[ $key ] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$raw = is_array( $try ) ? $try : explode( ',', $raw );
			}
			foreach ( (array) $raw as $id ) {
				$id = is_string( $id ) ? trim( $id ) : $id;
				if ( is_string( $id ) && $id !== '' && ( $id[0] === 't' || strpos( $id, 'tmdb:' ) === 0 ) ) {
					$tmdb = strpos( $id, 'tmdb:' ) === 0 ? substr( $id, 5 ) : substr( $id, 1 );
					$tmdb = preg_replace( '/\D/', '', $tmdb );
					if ( $tmdb !== '' ) {
						$keep[ 'tmdb:' . $tmdb ] = true;
					}
					continue;
				}
				$id = (int) $id;
				if ( $id > 0 ) {
					$keep[ $id ] = true;
				}
			}
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		$append = ! empty( $_POST['append'] );
		if ( ! $append && $keep && function_exists( 'abh_taste_hide' ) ) {
			foreach ( array_keys( $keep ) as $id ) {
				if ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) {
					abh_taste_hide( $user_id, (int) $id );
				}
			}
		}
		$cursor = isset( $_POST['cursor'] ) ? absint( wp_unslash( $_POST['cursor'] ) ) : null;
		$now_id = isset( $_POST['now_id'] ) ? absint( wp_unslash( $_POST['now_id'] ) ) : 0;
		$now_tm = abh_home_picks_request_tmdb();
		if ( $cursor !== null ) {
			$cursor = abh_home_picks_index( abh_home_picks_read( $user_id ), $cursor, $now_id, $now_tm );
		}
		try {
			if ( $append && ! empty( $_POST['tmdb'] ) ) {
				$one   = abh_shelf_picks_tmdb_one( $user_id, $keep );
				$items = $one ? array( $one ) : array();
				if ( $cursor !== null ) {
					abh_home_picks_write( $user_id, abh_home_picks_read( $user_id ), $cursor );
				}
			} elseif ( $append ) {
				$urgent = ! empty( $_POST['urgent'] );
				$items  = abh_shelf_picks_append_items( $user_id, $keep, false, $urgent );
				if ( $items ) {
					abh_home_picks_merge( $user_id, $items, $cursor, true );
				} elseif ( $cursor !== null ) {
					abh_home_picks_write( $user_id, abh_home_picks_read( $user_id ), $cursor );
				}
			} else {
				$items = abh_shelf_picks_items( true );
			}
		} catch ( Throwable $e ) {
			$items = array();
		}
		wp_send_json_success(
			array(
				'html' => $items ? abh_shelf_boxes_html( $items, $append ? 'picks-more' : 'picks' ) : '',
			)
		);
	}
);

add_action(
	'wp_ajax_abh_shelf_picks_cursor',
	static function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$user_id = get_current_user_id();
		$items   = abh_home_picks_read( $user_id );
		$cursor  = isset( $_POST['cursor'] ) ? absint( wp_unslash( $_POST['cursor'] ) ) : 0;
		$now_id  = isset( $_POST['now_id'] ) ? absint( wp_unslash( $_POST['now_id'] ) ) : 0;
		$now_tm  = abh_home_picks_request_tmdb();
		$drop    = isset( $_POST['drop'] ) ? absint( wp_unslash( $_POST['drop'] ) ) : 0;
		$cursor  = abh_home_picks_index( $items, $cursor, $now_id, $now_tm );
		if ( $drop > 0 ) {
			abh_home_picks_hole( $user_id, $drop, $cursor );
			$items  = abh_home_picks_read( $user_id );
			$cursor = abh_home_picks_index( $items, $cursor, $now_id, $now_tm );
		}
		abh_home_picks_write( $user_id, $items, $cursor );
		wp_send_json_success( array( 'cursor' => $cursor ) );
	}
);

/**
 * Build the skip set for home-picks fills: post IDs plus tmdb:{id} keys.
 *
 * @param array<int|string,mixed> $skip_ids
 * @return array<int|string,true>
 */
function abh_shelf_picks_have( $skip_ids ) {
	$have = array();
	foreach ( (array) $skip_ids as $key => $val ) {
		$tokens = array();
		if ( is_string( $key ) && strpos( $key, 'tmdb:' ) === 0 ) {
			$have[ $key ] = true;
		} elseif ( ( is_int( $key ) || ( is_string( $key ) && ctype_digit( (string) $key ) ) ) && (int) $key > 0 && ( $val === true || $val === 1 ) ) {
			$have[ (int) $key ] = true;
		} elseif ( is_string( $key ) && $key !== '' && ! is_numeric( $key ) ) {
			$tokens[] = $key;
		}
		if ( is_int( $val ) && $val > 0 ) {
			$have[ $val ] = true;
		} elseif ( is_string( $val ) && $val !== '' ) {
			$tokens[] = $val;
		}
		foreach ( $tokens as $token ) {
			$token = trim( (string) $token );
			if ( $token === '' ) {
				continue;
			}
			if ( strpos( $token, 'tmdb:' ) === 0 ) {
				$tmdb = preg_replace( '/\D/', '', substr( $token, 5 ) );
				if ( $tmdb !== '' ) {
					$have[ 'tmdb:' . $tmdb ] = true;
				}
				continue;
			}
			if ( isset( $token[0] ) && $token[0] === 't' && preg_match( '/^t\d+$/', $token ) ) {
				$have[ 'tmdb:' . substr( $token, 1 ) ] = true;
				continue;
			}
			$id = (int) $token;
			if ( $id > 0 ) {
				$have[ $id ] = true;
			}
		}
	}
	return $have;
}

function abh_shelf_picks_tmdb_one( $user_id, $skip_ids ) {
	$user_id = (int) $user_id;
	$have    = abh_shelf_picks_have( $skip_ids );
	if ( function_exists( 'abh_taste_remember_seen_in' ) ) {
		abh_taste_remember_seen_in( $user_id, $have );
	}
	$item = null;
	if ( function_exists( 'abh_taste_tmdb_backfill' ) && function_exists( 'abh_taste_profile' ) ) {
		$profile = abh_taste_profile( $user_id );
		$slot    = function_exists( 'abh_taste_request_slot' ) ? abh_taste_request_slot( $user_id ) : 0;
		$batch   = abh_taste_tmdb_backfill( $profile, $user_id, $have, 1, null, $slot );
		foreach ( (array) $batch as $row ) {
			$payload = abh_shelf_pick_try_payload( $row, $have );
			if ( $payload ) {
				$item = $payload;
				break;
			}
		}
	}
	if ( ! $item ) {
		$batch = abh_shelf_picks_append_items( $user_id, $have, false );
		$item  = $batch ? $batch[0] : null;
	}
	if ( $item ) {
		$slots   = array_values( (array) abh_home_picks_read( $user_id ) );
		$slots[] = $item;
		abh_home_picks_write( $user_id, $slots );
	}
	return $item;
}

function abh_shelf_picks_taste_more( $user_id, array &$have, $need ) {
	$need = (int) $need;
	if ( $need < 1 || ! function_exists( 'abh_taste_profile' ) || ! function_exists( 'abh_taste_rank' ) ) {
		return array();
	}
	if ( ! is_user_logged_in() || get_current_user_id() !== (int) $user_id ) {
		return array();
	}
	$profile = abh_taste_profile( $user_id );
	if ( empty( $profile['positives'] ) ) {
		return array();
	}
	$slot = function_exists( 'abh_taste_request_slot' ) ? (int) abh_taste_request_slot( $user_id ) : 0;
	$out  = array();
	foreach ( (array) abh_taste_rank( $profile, 18, $slot + 1 ) as $item ) {
		$payload = abh_shelf_pick_try_payload( $item, $have );
		if ( ! $payload ) {
			continue;
		}
		$out[] = $payload;
		if ( count( $out ) >= $need ) {
			break;
		}
	}
	return $out;
}

function abh_shelf_picks_append_items( $user_id, $skip_ids, $wrap = false, $urgent = false ) {
	$user_id = (int) $user_id;
	$need    = $urgent ? 4 : 12;
	$have    = abh_shelf_picks_have( $skip_ids );
	if ( function_exists( 'abh_taste_remember_seen_in' ) ) {
		abh_taste_remember_seen_in( $user_id, $have );
	}
	$items = array();
	$weak  = array();
	$take  = static function ( $batch ) use ( &$items, &$weak, &$have, $need, $urgent ) {
		foreach ( (array) $batch as $item ) {
			$payload = abh_shelf_pick_try_payload( $item, $have );
			if ( ! $payload ) {
				continue;
			}
			$has = ! empty( $payload['reasons'] ) && is_array( $payload['reasons'] ) && trim( (string) $payload['reasons'][0] ) !== '';
			if ( $has ) {
				$items[] = $payload;
			} else {
				$weak[] = $payload;
			}
			if ( count( $items ) >= $need || ( $urgent && ( count( $items ) + count( $weak ) ) >= $need ) ) {
				return true;
			}
		}
		return false;
	};
	// Catalog first. taste_rank is too slow to sit in front of an empty slot.
	$fill_have = $have;
	$filled    = abh_shelf_picks_catalog_fill( $user_id, $fill_have, $need - count( $items ), microtime( true ) + ( $urgent ? 2 : 4 ), ! $urgent );
	if ( $take( $filled ) ) {
		foreach ( $weak as $payload ) {
			$items[] = $payload;
			if ( count( $items ) >= $need ) {
				break;
			}
		}
		return array_slice( $items, 0, $need );
	}
	$more_have = $have;
	if ( ! $urgent && $take( abh_shelf_picks_taste_more( $user_id, $more_have, $need ) ) ) {
		return $items;
	}
	if ( ! $urgent || ( ! $items && ! $weak ) ) {
		$take( abh_shelf_popular_taste_items( $user_id, 18 ) );
	}
	foreach ( $weak as $payload ) {
		$items[] = $payload;
		if ( count( $items ) >= $need ) {
			break;
		}
	}
	return array_slice( $items, 0, $need );
}

function abh_shelf_picks_pool_ids() {
	$pool = get_transient( 'abh_shelf_picks_core_pool_ids' );
	if ( is_array( $pool ) && $pool ) {
		return $pool;
	}
	global $wpdb;
	$tax   = function_exists( 'abh_movie_category_taxonomy' ) ? abh_movie_category_taxonomy() : 'movie_category';
	$slugs = function_exists( 'abh_movie_core_category_slugs' ) ? abh_movie_core_category_slugs() : array( 'cult', 'independent', 'international' );
	$in    = implode( ',', array_fill( 0, count( $slugs ), '%s' ) );
	$sql   = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
		INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'
		AND tt.taxonomy = %s AND t.slug IN ($in)";
	$pool  = $wpdb->get_col( $wpdb->prepare( $sql, $tax, ...$slugs ) );
	$pool  = array_values( array_filter( array_map( 'intval', (array) $pool ) ) );
	if ( ! $pool ) {
		$pool = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'movie' AND post_status = 'publish'"
		);
		$pool = array_values( array_filter( array_map( 'intval', (array) $pool ) ) );
	}
	if ( $pool ) {
		shuffle( $pool );
		set_transient( 'abh_shelf_picks_core_pool_ids', $pool, 12 * HOUR_IN_SECONDS );
	}
	return $pool;
}

function abh_shelf_pick_from_post( $id, array &$have, $with_reason = true ) {
	$id = (int) $id;
	if ( $id < 1 || isset( $have[ $id ] ) ) {
		return null;
	}
	$title  = get_the_title( $id );
	$poster = function_exists( 'abh_movie_poster_source_url' ) ? (string) abh_movie_poster_source_url( $id ) : (string) get_post_meta( $id, 'cf_poster_url', true );
	$year   = '';
	if ( function_exists( 'abh_claude_movie_label_parts' ) ) {
		$parts = abh_claude_movie_label_parts( $id );
		if ( ! empty( $parts['title'] ) ) {
			$title = (string) $parts['title'];
		}
		if ( ! empty( $parts['year'] ) ) {
			$year = (string) $parts['year'];
		}
	}
	$tmdb = (string) get_post_meta( $id, 'cf_tmdb_id', true );
	return abh_shelf_pick_try_payload(
		array(
			'id'            => $id,
			'movie_post_id' => $id,
			'title'         => $title,
			'year'          => $year,
			'poster'        => $poster,
			'tmdb'          => $tmdb,
			'permalink'     => (string) get_permalink( $id ),
		),
		$have,
		$with_reason
	);
}

function abh_shelf_picks_catalog_fill( $user_id, array &$have, $need, $deadline = 0.0, $strict = true ) {
	$need = (int) $need;
	if ( $need < 1 ) {
		return array();
	}
	$owned_posts = array();
	$hidden      = array();
	if ( function_exists( 'abh_taste_library_owned' ) ) {
		$owned       = abh_taste_library_owned( $user_id );
		$owned_posts = isset( $owned['posts'] ) ? $owned['posts'] : array();
	}
	if ( function_exists( 'abh_taste_hidden_ids' ) ) {
		$hidden = array_fill_keys( abh_taste_hidden_ids( $user_id ), true );
	}
	if ( function_exists( 'abh_taste_remember_seen_in' ) ) {
		abh_taste_remember_seen_in( $user_id, $have );
	}
	$pool = abh_shelf_picks_pool_ids();
	$n    = count( $pool );
	if ( $n < 1 ) {
		return array();
	}
	$cursor_key = 'abh_shelf_picks_cursor_' . (int) $user_id;
	$start      = (int) get_transient( $cursor_key );
	if ( $start < 0 || $start >= $n ) {
		$start = 0;
	}
	$out       = array();
	$batch     = array();
	$inspected = 0;
	$i         = $start;
	$cap       = min( $n, $strict ? 200 : 400 );
	$deadline  = (float) $deadline;
	$flush     = static function () use ( &$batch, &$out, &$have, $need, $strict ) {
		if ( ! $batch ) {
			return;
		}
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $batch, false, true );
		}
		foreach ( $batch as $id ) {
			if ( $strict && function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id ) ) {
				continue;
			}
			$payload = abh_shelf_pick_from_post( $id, $have, false );
			if ( ! $payload ) {
				continue;
			}
			$out[] = $payload;
			if ( count( $out ) >= $need ) {
				break;
			}
		}
		$batch = array();
	};
	while ( $inspected < $cap && count( $out ) < $need ) {
		if ( $deadline > 0 && microtime( true ) >= $deadline ) {
			break;
		}
		$id = (int) $pool[ $i ];
		$i  = ( $i + 1 ) % $n;
		$inspected++;
		if ( $id < 1 || isset( $have[ $id ] ) || isset( $owned_posts[ $id ] ) || isset( $hidden[ $id ] ) ) {
			continue;
		}
		$batch[] = $id;
		if ( count( $batch ) >= 40 ) {
			$flush();
		}
	}
	$flush();
	set_transient( $cursor_key, $i, DAY_IN_SECONDS );
	return $out;
}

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

/**
 * Cover + spine wear maps. Index 0 is the first scan; later slots are extra
 * sleeves so each tape can pick a stable random pair. The torn-gash spine
 * scans are omitted so no box repeats that bite.
 *
 * @return array<int,array{0:string,1:string}>
 */
function abh_shelf_wear_sets() {
	return array(
		array( 'vhs-wear.webp', 'vhs-spine-wear.webp' ),
		array( 'vhs-wear-1.webp', 'vhs-spine-wear-1.webp' ),
		array( 'vhs-wear-2.webp', 'vhs-spine-wear-8.webp' ),
		array( 'vhs-wear-3.webp', 'vhs-spine-wear-3.webp' ),
		array( 'vhs-wear-4.webp', 'vhs-spine-wear-4.webp' ),
		array( 'vhs-wear-5.webp', 'vhs-spine-wear-7.webp' ),
		array( 'vhs-wear-7.webp', 'vhs-spine-wear-6.webp' ),
	);
}

/**
 * @param string $seed TMDB id, post id, or title.
 * @return array{cover:string,spine:string,i:int}
 */
function abh_shelf_wear_pick( $seed ) {
	$sets = abh_shelf_wear_sets();
	$n    = count( $sets );
	$i    = $n ? ( abs( crc32( (string) $seed ) ) % $n ) : 0;
	$set  = $sets[ $i ];
	$base = content_url( 'mu-plugins/abh/assets/' );
	return array(
		'cover' => $base . $set[0],
		'spine' => $base . $set[1],
		'i'     => $i,
	);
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
	--abh-vhs-h:calc(var(--abh-vhs-w) * 119 / 66);
	--abh-vhs-d:calc(var(--abh-vhs-w) * 17 / 66);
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
.abh-shelf.is-someday .abh-shelf-row{padding-bottom:48px;}
.abh-shelf.is-someday .abh-shelf-caption{z-index:4;}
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
.abh-shelf.is-sortable .abh-shelf-box{cursor:grab;touch-action:none;}
.abh-shelf.is-sortable .abh-shelf-box.is-dragging{opacity:.55;cursor:grabbing;z-index:30;}
.abh-shelf.is-sortable.is-sorting{cursor:grabbing;}
.abh-shelf.is-sortable .abh-shelf-box img,
.abh-shelf.is-sortable .abh-shelf-cover-link{-webkit-user-drag:none;user-select:none;}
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
	isolation:isolate;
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
.abh-shelf:not(.is-picks) .abh-shelf-cover-link{
	position:absolute;
	inset:0;
	z-index:3;
	display:block;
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
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover{
	background:var(--abh-spine,#141414);
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover .abh-shelf-wrap{
	display:none;
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover-link{
	display:flex;
	flex-direction:column;
	align-items:stretch;
	justify-content:flex-start;
	padding:2.4%;
	box-sizing:border-box;
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover-chrome{
	display:none;
}
.abh-shelf-cover-frame{
	position:absolute;
	inset:0;
	display:block;
	width:auto;
	height:auto;
	box-sizing:border-box;
	padding:0;
	background:transparent;
	overflow:hidden;
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover-frame{
	position:relative;
	inset:auto;
	flex:0 0 auto;
	width:100%;
	height:auto;
	aspect-ratio:2 / 3;
	overflow:hidden;
	background:var(--abh-spine,#141414);
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-box.has-cover-frame .abh-shelf-cover-frame::after{
	content:"";
	position:absolute;
	inset:0;
	z-index:2;
	pointer-events:none;
	box-shadow:inset 0 0 0 1.5px var(--abh-frame);
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover-frame img,
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-cover-frame .abh-shelf-noposter{
	position:absolute;
	inset:0;
	width:100%;
	height:100%;
	object-fit:cover;
	object-position:center top;
	background:transparent;
	z-index:1;
}
.abh-shelf-cover-credits{
	position:relative;
	z-index:3;
	flex:1 1 auto;
	min-height:16%;
	margin:3px 2% 0;
	overflow:hidden;
	color:var(--abh-spine-ink,#f4efe2);
	font-size:0;
	text-align:center;
	user-select:none;
	opacity:1;
}
.abh-shelf-cover-credits-line{
	display:block;
	margin:0;
	padding:0;
	overflow:visible;
	color:var(--abh-spine-ink,#f4efe2);
	font-size:4.5px;
	font-weight:600;
	letter-spacing:.03em;
	line-height:1.2;
	text-align:center;
	white-space:nowrap;
}
.abh-shelf-box.is-light-sleeve .abh-shelf-cover-credits,
.abh-shelf-box.is-light-sleeve .abh-shelf-cover-credits-line,
.abh-shelf-box.is-light-sleeve .abh-shelf-spine-label-text{
	color:#1a120c !important;
}
.abh-shelf-cover::before{
	content:"";
	position:absolute;
	inset:0;
	z-index:4;
	pointer-events:none;
	mix-blend-mode:multiply;
	background:
		linear-gradient(90deg,rgba(0,0,0,.18) 0%,rgba(0,0,0,.05) 14%,transparent 32%),
		linear-gradient(180deg,rgba(0,0,0,.08) 0%,transparent 16%,transparent 86%,rgba(0,0,0,.1) 100%);
}
.abh-shelf-cover::after{
	content:none;
}
.abh-shelf-wear{
	display:none;
}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-wear{
	display:block;
	position:absolute;
	inset:-2.4%;
	z-index:5;
	pointer-events:none;
	border-radius:inherit;
	background:var(--abh-wear,url(abh-vhs-wear)) center / 100% 100% no-repeat;
	opacity:.9;
	transform:translateZ(1px);
}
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
		linear-gradient(90deg,rgba(0,0,0,.2) 0%,rgba(0,0,0,.08) 22%,rgba(0,0,0,.02) 55%,rgba(255,255,255,.04) 100%),
		var(--abh-spine);
	-webkit-mask-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 17 119' preserveAspectRatio='none'%3E%3Cpath fill='%23fff' d='M0 0H17V119A10.625 10.625 0 0 0 0 119Z'/%3E%3C/svg%3E");
	mask-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 17 119' preserveAspectRatio='none'%3E%3Cpath fill='%23fff' d='M0 0H17V119A10.625 10.625 0 0 0 0 119Z'/%3E%3C/svg%3E");
	-webkit-mask-size:100% 100%;
	mask-size:100% 100%;
	-webkit-mask-repeat:no-repeat;
	mask-repeat:no-repeat;
}
.abh-shelf-spine::after{
	content:"";
	position:absolute;
	inset:0 0 0 1px;
	z-index:4;
	pointer-events:none;
	opacity:.95;
	background:var(--abh-spine-wear,url(abh-vhs-spine-wear)) center / 100% 100% no-repeat;
}
.abh-shelf-lid::after{
	content:"";
	position:absolute;
	inset:0;
	pointer-events:none;
	mix-blend-mode:multiply;
	opacity:.55;
	background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='140' height='140'%3E%3Cfilter id='p'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.55' numOctaves='4' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 .85 -.15'/%3E%3C/filter%3E%3Crect width='140' height='140' filter='url(%23p)'/%3E%3C/svg%3E");
	background-size:60px 60px;
}
.abh-shelf.is-header .abh-shelf-spine::after,
.abh-shelf.is-header .abh-shelf-lid::after{opacity:.2;}
.abh-shelf:not(.is-picks):not(.is-header) .abh-shelf-spine .abh-shelf-wrap{
	display:none;
}
.abh-shelf-spine .abh-shelf-wrap{
	inset:-45%;
	filter:blur(18px) saturate(1.2);
	transform:scale(1.25);
}
.abh-shelf-spine .abh-shelf-wrap img{
	object-position:center;
	filter:none;
}
.abh-shelf-spine-mark{
	position:absolute;
	top:2.2%;
	left:50%;
	z-index:3;
	display:block;
	width:70%;
	aspect-ratio:1;
	box-sizing:border-box;
	padding:2px;
	transform:translateX(-50%);
	border:1px solid var(--abh-spine-ink,#f4efe2);
	box-shadow:inset 0 0 0 1px var(--abh-spine-ink,#f4efe2);
	background:transparent;
	pointer-events:none;
}
.abh-shelf-spine-mark::before{
	content:"";
	position:absolute;
	inset:14%;
	background-color:var(--abh-spine-ink,#f4efe2);
	-webkit-mask:url(abh-spine-mark) center / contain no-repeat;
	mask:url(abh-spine-mark) center / contain no-repeat;
}
.abh-shelf-box.is-light-sleeve .abh-shelf-spine-mark{
	border-color:#1a120c;
	box-shadow:inset 0 0 0 1px #1a120c;
}
.abh-shelf-box.is-light-sleeve .abh-shelf-spine-mark::before{
	background-color:#1a120c;
}
.abh-shelf-spine-label{
	position:absolute;
	inset:16% 2px 12%;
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
	font-size:12.1px;
	font-weight:800;
	letter-spacing:.06em;
	text-transform:uppercase;
	color:var(--abh-spine-ink);
	line-height:1;
	text-shadow:0 1px 1px rgba(0,0,0,.35);
}
.abh-shelf-spine-vhs{
	position:absolute;
	left:50%;
	bottom:5%;
	z-index:2;
	display:block;
	width:70%;
	height:auto;
	transform:translateX(-50%);
	color:var(--abh-spine-ink,#f4efe2);
	line-height:0;
	pointer-events:none;
}
.abh-shelf-spine-vhs svg{
	display:block;
	width:100%;
	height:auto;
	fill:currentColor;
	overflow:visible;
}
.abh-shelf-box.is-light-sleeve .abh-shelf-spine-vhs{
	color:#1a120c !important;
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
.abh-shelf-avail .abh-avail-icon:hover,.abh-shelf-avail .abh-avail-icon:focus-visible{color:#F4C15A;}
.abh-shelf-avail .abh-avail-icon svg{width:15px;height:15px;}
.abh-shelf-avail .abh-avail-icon--hunt::before{width:15px;height:15px;}
.abh-shelf.is-header .abh-shelf-avail{display:none;}
.abh-shelf-mine{
	position:absolute;
	left:50%;
	right:auto;
	bottom:-28px;
	z-index:6;
	display:flex;
	flex-wrap:nowrap;
	justify-content:center;
	align-items:center;
	gap:3px;
	width:max-content;
	max-width:none;
	margin:0;
	padding:0;
	background:none;
	box-shadow:none;
	transform:translateX(-50%) translateZ(36px);
	pointer-events:none;
}
.abh-shelf-box:hover .abh-shelf-mine,
.abh-shelf-box:focus .abh-shelf-mine,
.abh-shelf-box.is-shelf-peek .abh-shelf-mine{
	transform:translateX(-50%) translateZ(44px);
}
.abh-shelf-mine-chip{
	display:inline-flex;
	align-items:center;
	gap:3px;
	height:16px;
	max-width:100%;
	padding:0 5px 0 3px;
	border-radius:4px;
	background:rgba(16,26,32,.92);
	box-shadow:0 1px 3px rgba(0,0,0,.4);
	color:#eef4f8;
	text-decoration:none;
	pointer-events:auto;
}
a.abh-shelf-mine-chip:hover,
a.abh-shelf-mine-chip:focus{
	color:#F4C15A;
	outline:none;
}
.abh-shelf .abh-shelf-mine-logo{
	display:block;
	width:12px!important;
	height:12px!important;
	max-width:12px!important;
	max-height:12px!important;
	border-radius:2px;
	object-fit:contain;
	background:transparent;
	box-shadow:none;
	flex:0 0 12px;
}
.abh-shelf-mine-name{
	display:inline;
	min-width:0;
	overflow:hidden;
	text-overflow:ellipsis;
	white-space:nowrap;
	color:#eef4f8;
	font-size:9px;
	font-weight:700;
	letter-spacing:.02em;
	line-height:1;
	text-transform:uppercase;
}
.abh-shelf.is-header .abh-shelf-mine{display:none;}
.abh-nextup-frame-bump{display:none;}
.abh-shelf-tape-actions{
	display:none;
	position:absolute;
	left:50%;
	bottom:8px;
	z-index:12;
	flex-direction:row;
	flex-wrap:nowrap;
	align-items:center;
	justify-content:center;
	gap:2px;
	box-sizing:border-box;
	width:max-content;
	max-width:calc(100% - 12px);
	margin:0;
	padding:3px 7px;
	border-radius:999px;
	background:rgba(11,22,32,.62);
	-webkit-backdrop-filter:blur(8px) saturate(1.15);
	backdrop-filter:blur(8px) saturate(1.15);
	box-shadow:0 6px 18px rgba(0,0,0,.4);
	/* Sit in front of the cover face (translateZ half-depth). */
	transform:translateX(-50%) translateZ(calc(var(--abh-vhs-d) / 2 + 12px));
	pointer-events:auto;
}
.abh-shelf:not(.is-header):not(.is-picks):not(.is-home) .abh-shelf-tape-actions{display:flex;}
.abh-shelf:not(.is-header):not(.is-picks):not(.is-home) .abh-shelf-row{padding-bottom:48px;}
.abh-shelf:not(.is-header):not(.is-picks):not(.is-home) .abh-shelf-caption,
.abh-shelf:not(.is-header):not(.is-picks):not(.is-home) .abh-shelf-box:hover .abh-shelf-caption,
.abh-shelf:not(.is-header):not(.is-picks):not(.is-home) .abh-shelf-box:focus .abh-shelf-caption,
.abh-shelf:not(.is-header):not(.is-picks):not(.is-home) .abh-shelf-box.is-shelf-peek .abh-shelf-caption{display:none!important;}
.abh-shelf-tape-actions .abh-icon-btn{
	position:static;
	float:none;
	width:36px;
	height:36px;
	min-width:36px;
	flex:0 0 auto;
	margin:0;
	padding:0;
	background:transparent;
	color:#eef4f8;
	box-shadow:none;
	transform:none;
	pointer-events:auto;
}
.abh-shelf-tape-actions .abh-icon-btn .abh-library-action-svg{width:26px;height:26px;flex:0 0 26px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.65));}
.abh-shelf-tape-actions .abh-icon-btn:hover,
.abh-shelf-tape-actions .abh-icon-btn:focus-visible{
	z-index:40;
	background:transparent;
	color:#F4C15A;
	transform:scale(1.08);
	outline:none;
}
.abh-shelf-tape-actions .abh-icon-btn.abh-icon-btn-active,
.abh-shelf-tape-actions .abh-icon-btn.abh-icon-btn-active:disabled,
.abh-shelf-tape-actions .abh-icon-btn.abh-icon-btn-active[disabled]{
	color:#F4C15A !important;
	-webkit-text-fill-color:#F4C15A;
	opacity:1 !important;
	cursor:pointer;
	pointer-events:auto;
	transform:none;
}
.abh-shelf-tape-actions .abh-icon-btn.abh-icon-btn-active:hover,
.abh-shelf-tape-actions .abh-icon-btn.abh-icon-btn-active:focus-visible,
.abh-shelf-tape-actions .abh-icon-btn.abh-icon-btn-active:disabled:hover{
	color:#FFE08A !important;
	-webkit-text-fill-color:#FFE08A;
	transform:none;
}
.abh-shelf-tape-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active){
	opacity:.55;
	cursor:wait;
	pointer-events:none;
	transform:none;
}
.abh-shelf-tape-actions .abh-icon-btn .abh-icon-tip{z-index:50;}
@media (max-width:640px){
	.abh-shelf-mine{bottom:-22px;gap:2px;}
	.abh-shelf-mine-chip{height:15px;padding:0 4px;}
	.abh-shelf .abh-shelf-mine-logo{display:none!important;}
	.abh-shelf-mine-name{font-size:8px;}
	.abh-shelf-tape-actions{bottom:8px;gap:0;padding:2px 4px;width:calc(100% - 12px);max-width:calc(100% - 12px);}
	.abh-shelf-tape-actions .abh-icon-btn{width:auto;height:32px;min-width:0;flex:1 1 0;max-width:36px;}
	.abh-shelf-tape-actions .abh-icon-btn .abh-library-action-svg{width:22px;height:22px;flex-basis:22px;}
}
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
.abh-shelf-loop-nav .abh-loop-nav-path{gap:.45rem 1.05rem;}
.abh-shelf-loop-nav .abh-loop-nav-notes{gap:.45rem 1.05rem;padding-left:1.05rem;border-left:1px solid rgba(238,244,248,.22);}
.abh-shelf-loop-nav a{display:inline-flex;align-items:center;gap:.42rem;font-size:.78rem;font-weight:600;color:#eef4f8;text-decoration:none;white-space:nowrap;}
.abh-shelf-loop-nav a .abh-library-action-svg,.abh-shelf-loop-nav a .library-view-icon{width:22px;height:22px;flex:0 0 22px;color:#eef4f8;}
.abh-shelf-loop-nav a .library-view-icon-mask{background:#eef4f8;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain;}
.abh-shelf-loop-nav a:hover,.abh-shelf-loop-nav a:focus,.abh-shelf-loop-nav a.is-current{color:#eef4f8;outline:none;}
.abh-shelf-loop-nav a:hover .abh-library-action-svg,.abh-shelf-loop-nav a:focus .abh-library-action-svg,.abh-shelf-loop-nav a.is-current .abh-library-action-svg{color:#F4C15A;}
.abh-shelf-loop-nav a:hover .library-view-icon-mask,.abh-shelf-loop-nav a:focus .library-view-icon-mask,.abh-shelf-loop-nav a.is-current .library-view-icon-mask{background:#F4C15A;}
.abh-conjure-stack-progress{width:min(420px,92%);margin:6px auto 2px;padding:0 12px;box-sizing:border-box;text-align:center;}
.abh-conjure-stack-progress[hidden]{display:none!important;}
.abh-conjure-shelf .abh-conjure-stack-progress{display:none!important;}
.abh-conjure-stack-progress-hero{display:inline-flex;align-items:center;justify-content:center;gap:8px;margin:0;line-height:1;color:#F4C15A;}
.abh-conjure-stack-progress-mark{position:relative;display:flex;align-items:center;justify-content:center;width:30px;height:30px;flex:0 0 30px;color:#F4C15A;}
.abh-conjure-stack-progress-mark .abh-library-action-svg{display:block;width:28px;height:28px;}
.abh-conjure-stack-progress-sparks{position:absolute;inset:0;pointer-events:none;overflow:visible;}
.abh-conjure-stack-progress-count{display:inline-block;min-width:1.2ch;color:#e2e8f0;font-size:2rem;font-weight:800;font-variant-numeric:tabular-nums;letter-spacing:-.02em;line-height:1;transform-origin:50% 70%;}
.abh-conjure-stack-progress:hover .abh-conjure-stack-progress-count,
.abh-conjure-stack-progress:focus-visible .abh-conjure-stack-progress-count,
.abh-conjure-stack-progress.is-current .abh-conjure-stack-progress-count,
.abh-conjure-stack-progress-count.is-bump{color:#F4C15A;}
.abh-conjure-stack-progress-pips{display:flex;align-items:center;justify-content:center;gap:5px;margin:8px 0 0;}
.abh-conjure-stack-progress-pips[hidden]{display:none!important;}
.abh-conjure-stack-progress-pip{display:block;width:16px;height:7px;border-radius:999px;background:#2a3d4a;box-shadow:inset 0 0 0 1px rgba(244,193,90,.12);transform-origin:50% 50%;transition:background .22s ease,box-shadow .22s ease,transform .22s ease;}
.abh-conjure-stack-progress-pip.is-on{background:#F4C15A;box-shadow:0 0 8px rgba(244,193,90,.45);}
.abh-conjure-stack-progress-pip.is-flash{transform:scale(1.35);background:#FFE08A;box-shadow:0 0 12px 3px rgba(244,193,90,.9);}
.abh-conjure-stack-progress-copy{margin:7px 0 0;min-height:1.15em;color:#9fb2bd;font-size:.78rem;font-weight:700;letter-spacing:.04em;line-height:1.25;}
.abh-conjure-stack-progress-hint[hidden],.abh-conjure-stack-progress-cue[hidden]{display:none!important;}
.abh-conjure-stack-progress-cue{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;gap:6px;margin:0;padding:0;border:0;background:transparent;color:#F4C15A;font:inherit;font-size:.82rem;font-weight:800;letter-spacing:.04em;line-height:1.2;cursor:pointer;}
.abh-conjure-stack-progress-cue-mark{display:flex;width:14px;height:14px;color:currentColor;}
.abh-conjure-stack-progress-cue-mark .abh-library-action-svg{display:block;width:14px;height:14px;}
.abh-conjure-stack-progress-cue:hover,.abh-conjure-stack-progress-cue:focus-visible{color:#FFE08A;outline:none;}
.abh-conjure-stack-progress.is-pop .abh-conjure-stack-progress-count,
.abh-conjure-stack-progress.is-pop .abh-conjure-stack-progress-mark{animation:abh-stack-pop .55s cubic-bezier(.22,1.35,.32,1);}
.abh-conjure-stack-progress.is-cue .abh-conjure-stack-progress-cue{animation:abh-stack-cue-in .4s ease;}
@keyframes abh-stack-pop{0%{transform:scale(1);}30%{transform:scale(1.38);}100%{transform:scale(1);}}
@keyframes abh-stack-cue-in{from{opacity:0;transform:translateY(5px);}to{opacity:1;transform:none;}}
@media (max-width:640px){
	.abh-conjure-stack-progress{margin:4px auto 0;padding:0 8px;}
	.abh-conjure-stack-progress-count{font-size:1.65rem;}
	.abh-conjure-stack-progress-mark{width:24px;height:24px;flex-basis:24px;}
	.abh-conjure-stack-progress-mark .abh-library-action-svg{width:22px;height:22px;}
	.abh-conjure-stack-progress-pip{width:11px;height:6px;gap:4px;}
	.abh-conjure-stack-progress-pips{gap:4px;margin-top:6px;}
}
@media (prefers-reduced-motion:reduce){
	.abh-conjure-stack-progress.is-pop .abh-conjure-stack-progress-count,
	.abh-conjure-stack-progress.is-pop .abh-conjure-stack-progress-mark,
	.abh-conjure-stack-progress.is-pop .abh-stack-ring,
	.abh-conjure-stack-progress.is-cue .abh-conjure-stack-progress-cue{animation:none;}
	.abh-conjure-stack-progress-pip{transition:none;}
}
.abh-shelf.is-home .abh-shelf-home-rail{display:flex;align-items:center;justify-content:center;gap:12px 22px;width:100%;box-sizing:border-box;}
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-stage,
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-picks-block{flex:0 1 auto;min-width:0;}
.abh-shelf.is-home.is-picks .abh-shelf-home-rail .abh-shelf-picks-block{flex:1 1 auto;min-width:0;max-width:none;width:100%;overflow:visible;}
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-empty{flex:0 1 auto;margin:0;}
.abh-shelf > h2.abh-front-section-label{
  display:flex;
  align-items:center;
  float:none;
  clear:both;
  box-sizing:border-box;
  width:100%;
  max-width:100%;
  min-height:0;
  height:auto;
  margin:0;
  padding:0 0 14px;
  color:#9aa8b3!important;
  font-family:"DM Sans",system-ui,sans-serif;
  font-size:15px;
  font-weight:600;
  letter-spacing:0;
  text-transform:none;
  line-height:1.2;
  white-space:nowrap;
  text-align:left;
  background:transparent;
  border:0;
  border-radius:0;
  box-shadow:none;
}
.abh-shelf > h2.abh-front-section-label .abh-front-section-link{
  display:flex;
  align-items:center;
  box-sizing:border-box;
  width:100%;
  height:100%;
  margin:0;
  padding:0;
  color:inherit!important;
  font:inherit;
  letter-spacing:inherit;
  text-transform:inherit;
  text-align:left;
  text-decoration:none;
  background:transparent;
  border:0;
  cursor:pointer;
}
.abh-shelf > h2.abh-front-section-label:hover .abh-front-section-link,
.abh-shelf > h2.abh-front-section-label .abh-front-section-link:hover,
.abh-shelf > h2.abh-front-section-label .abh-front-section-link:focus-visible{
  color:#F4C15A!important;
  outline:none;
}
html[data-abh-theme="dark"] .abh-shelf > h2.abh-front-section-label{
  color:#9aa8b3!important;
  background:transparent;
}
.abh-shelf.is-picks{--abh-vhs-w:240px;--abh-vhs-h:360px;--abh-vhs-d:0px;--abh-picks-top:12px;--abh-picks-btn:48px;--abh-picks-bump-pad:10px;--abh-picks-bump-pad-x:14px;--abh-picks-pair-pull:0px;--abh-picks-side-scale:.75;--abh-picks-side-x:.8;--abh-picks-far-scale:.58;--abh-picks-far-x:1.26;}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks,
#abh-picks-modal .abh-shelf.is-home.is-picks{--abh-vhs-w:268px;--abh-vhs-h:402px;--abh-picks-top:0px;--abh-picks-overhang:36px;--abh-picks-btn:48px;--abh-picks-btn-gap:2px;--abh-picks-bump-pad-x:14px;--abh-picks-bump-pad:10px;--abh-picks-bump-w:calc(var(--abh-picks-btn) * 4 + var(--abh-picks-btn-gap) * 3 + var(--abh-picks-bump-pad-x) * 2);}
#primary .abh-shelf.is-home.is-picks > .abh-library-loop-head{margin-bottom:0;}
.abh-shelf.is-picks .abh-shelf-stage,.abh-shelf.is-picks .abh-shelf-row,.abh-shelf.is-picks .abh-shelf-pick,.abh-shelf.is-picks .abh-shelf-box{perspective:none;transform-style:flat;}
.abh-shelf-pick{position:relative;display:flex;flex-direction:column;align-items:center;flex:0 0 var(--abh-vhs-w);width:var(--abh-vhs-w);height:auto!important;min-width:0;z-index:1;padding:0;overflow:visible!important;}
.abh-shelf.is-picks .abh-shelf-pick{isolation:isolate;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-shelf-box{flex:none;width:var(--abh-vhs-w);height:var(--abh-vhs-h);overflow:hidden;border-radius:8px;box-shadow:0 18px 40px rgba(0,0,0,.4);transform:none!important;transform-origin:center center;z-index:1!important;}
.abh-shelf.is-picks .abh-shelf-foot,.abh-shelf.is-picks .abh-shelf-lid,.abh-shelf.is-picks .abh-shelf-base,.abh-shelf.is-picks .abh-shelf-back,.abh-shelf.is-picks .abh-shelf-right,.abh-shelf.is-picks .abh-shelf-spine,.abh-shelf.is-picks .abh-shelf-wear,.abh-shelf.is-picks .abh-shelf-board,.abh-shelf.is-picks .abh-shelf-front,.abh-shelf.is-picks .abh-shelf-cover .abh-shelf-wrap,.abh-shelf.is-picks .abh-shelf-cover-chrome,.abh-shelf.is-picks .abh-shelf-cover-credits,.abh-shelf.is-picks .abh-shelf-cover::after{display:none!important;}
.abh-shelf.is-picks .abh-shelf-cover-frame{position:absolute;inset:0;width:auto;height:auto;aspect-ratio:auto;padding:0;background:none;box-shadow:none;overflow:hidden;}
.abh-shelf.is-picks .abh-shelf-cover-frame::after{content:none;}
.abh-shelf.is-picks .abh-shelf-cover-link::before{content:none;}
.abh-shelf.is-picks .abh-shelf-case{position:absolute;inset:0;transform:none;}
.abh-shelf.is-picks .abh-shelf-cover{position:absolute;inset:0;transform:none;border-radius:8px;overflow:hidden;}
.abh-shelf-pick:focus-within{z-index:24;}
@media (hover:hover) and (pointer:fine){
.abh-shelf-pick:hover{z-index:24;}
}
.abh-shelf.is-picks .abh-shelf-caption,
.abh-shelf.is-picks .abh-shelf-box:hover .abh-shelf-caption,
.abh-shelf.is-picks .abh-shelf-box:focus .abh-shelf-caption,
.abh-shelf.is-picks .abh-shelf-box.is-shelf-peek .abh-shelf-caption{display:none;}
.abh-shelf.is-picks,
.abh-shelf.is-picks .abh-shelf-home-rail,
.abh-shelf.is-picks .abh-shelf-stage,
.abh-shelf.is-picks .abh-shelf-row{overflow:visible;}
.abh-shelf.is-home.is-picks .abh-shelf-home-rail{align-items:center;gap:8px 40px;padding:0;}
.abh-shelf.is-home.is-picks .abh-shelf-picks-block{position:relative;flex:1 1 auto;min-width:0;max-width:none;width:100%;z-index:2;overflow:visible;}
.abh-shelf.is-home.is-picks .abh-shelf-rail-link{margin-top:0;z-index:1;align-self:center;}
.abh-shelf.is-home .abh-shelf-rail-link{margin-top:58px;}
.abh-shelf-rail-link{flex:0 0 auto;display:inline-flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:6px;min-width:56px;margin:0;padding:0;color:#eef4f8;text-decoration:none;}
.abh-shelf-rail-watched{width:64px;}
.abh-saw-tv-icon{position:relative;display:block;width:60px;height:64px;color:#eef4f8;}
.abh-saw-tv-ant{position:absolute;top:0;width:2px;height:20px;background:#6a8494;border-radius:1px;transform-origin:bottom center;}
.abh-saw-tv-ant-l{left:18px;transform:rotate(-28deg);}
.abh-saw-tv-ant-r{right:18px;transform:rotate(28deg);}
.abh-saw-tv-body{position:absolute;top:18px;left:50%;width:56px;height:40px;margin-left:-28px;border-radius:4px;background:linear-gradient(180deg,#22333e,#1e303c);border:1px solid #2d4452;display:flex;align-items:center;justify-content:center;box-sizing:border-box;}
.abh-saw-tv-screen{position:relative;display:flex;align-items:center;justify-content:center;width:40px;height:26px;border-radius:2px;background:#15232c;border:1px solid #3a5868;color:#eef4f8;}
.abh-saw-tv-screen .abh-library-action-svg{width:22px;height:22px;color:inherit;}
.abh-saw-tv-feet{position:absolute;bottom:0;left:50%;width:26px;height:4px;margin-left:-13px;border-radius:1px;background:#2d4452;}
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
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-row,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-row,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-row,
#abh-picks-modal .abh-shelf.is-picks .abh-shelf-row{align-items:flex-start;justify-content:center;gap:0;padding:var(--abh-picks-top) 0 0;position:relative;min-height:calc(var(--abh-vhs-h) + var(--abh-picks-top) + 52px);width:100%;overflow:visible;}
.abh-shelf.is-picks .abh-shelf-pick{pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-pick .abh-shelf-cover-link{pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-picks-reject,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-actions,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-avail,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-because{pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-meta,
#abh-picks-modal .abh-shelf.is-picks .abh-shelf-pick .abh-taste-meta{position:absolute;left:0;top:var(--abh-vhs-h);z-index:11;display:flex;flex-direction:column;justify-content:flex-end;width:100%;height:auto;margin:0;padding:1.6rem 12px 14px;box-sizing:border-box;text-align:center;overflow:hidden;border-radius:0 0 8px 8px;transform:translateY(-100%);opacity:0;visibility:hidden;pointer-events:none;background:linear-gradient(to top,rgba(10,16,22,.92) 0%,rgba(10,16,22,.7) 62%,rgba(10,16,22,0) 100%);transition:opacity .2s ease,visibility .2s ease;}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover .abh-taste-meta,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within .abh-taste-meta,
#abh-picks-modal .abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover .abh-taste-meta,
#abh-picks-modal .abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within .abh-taste-meta,
.abh-conjure-shelf .abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover .abh-taste-meta,
.abh-conjure-shelf .abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within .abh-taste-meta{opacity:1;visibility:visible;pointer-events:auto;}
}
@media (hover:none),(pointer:coarse){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-meta,
#abh-picks-modal .abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-meta,
.abh-conjure-shelf .abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-meta{opacity:1;visibility:visible;pointer-events:auto;}
}
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick .abh-taste-meta{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name{color:#eef4f8;font-size:.95rem;font-weight:700;line-height:1.3;text-shadow:0 1px 2px rgba(0,0,0,.75);}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name:hover,.abh-shelf.is-picks .abh-shelf-pick .abh-taste-name:focus{color:#F4C15A;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-country,.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason{margin:.28rem 0 0;color:#c9d6df;font-size:.8rem;line-height:1.35;text-shadow:0 1px 2px rgba(0,0,0,.75);}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-country{white-space:normal;width:100%;max-width:100%;margin-left:0;transform:none;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason-film{color:inherit;text-decoration:underline;text-underline-offset:2px;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason-film:hover,.abh-shelf.is-picks .abh-shelf-pick .abh-taste-reason-film:focus{color:#F4C15A;}
.abh-shelf.is-picks .abh-shelf-pick{position:absolute;left:50%;top:var(--abh-picks-top);margin-left:calc(var(--abh-vhs-w) / -2);opacity:0;pointer-events:none;z-index:1;transform:translate3d(0,0,0) scale(var(--abh-picks-side-scale));transform-origin:50% calc(var(--abh-vhs-h) / 2);will-change:transform,opacity,top;backface-visibility:hidden;transition:transform .46s cubic-bezier(.22,.7,.2,1),opacity .36s ease,filter .36s ease,top .36s ease;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because{position:absolute;left:50%;top:0;z-index:12;width:min(32rem,calc(var(--abh-vhs-w) * 2.35));margin:0;padding:0;transform:translate(-50%,calc(-100% - 6px));text-align:center;opacity:0;pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-because{opacity:1;pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-kicker{display:none;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason{margin:0;color:#c9d6df;font-size:.92rem;font-weight:600;line-height:1.35;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason-film{display:inline;color:#F4C15A;font-weight:700;text-decoration:none;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason-film:hover,
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason-film:focus{color:#FFE08A;text-decoration:underline;text-underline-offset:2px;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-because .abh-taste-reason + .abh-taste-reason{margin-top:.15rem;}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail{position:absolute;top:8px;left:8px;z-index:12;display:flex;align-items:center;justify-content:flex-start;width:auto;height:auto;margin:0;padding:4px 6px 4px 4px;border-radius:8px;background:rgba(16,26,32,.55);line-height:0;text-decoration:none;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .18s ease,visibility .18s ease;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within > a.abh-taste-avail,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > a.abh-taste-avail:focus-within{opacity:1;visibility:visible;pointer-events:auto;}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover > a.abh-taste-avail{opacity:1;visibility:visible;pointer-events:auto;}
}
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick > a.abh-taste-avail{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icons{margin:0;gap:.35rem;justify-content:flex-start;}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon{width:16px;height:16px;color:#e8eff4;filter:drop-shadow(0 1px 2px rgba(0,0,0,.8));}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon:hover,
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon:focus-visible{color:#F4C15A;}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon svg{width:16px;height:16px;}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon--hunt::before{width:16px;height:16px;}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon .abh-icon-tip{top:50%;left:calc(100% + 10px);bottom:auto;transform:translate(4px,-50%);}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon .abh-icon-tip::before{top:50%;left:0;right:auto;bottom:auto;margin:0 0 0 -5px;transform:translateY(-50%) rotate(45deg);border-right:0;border-bottom:0;border-left:1px solid rgba(244,193,90,.35);border-top:1px solid rgba(244,193,90,.35);}
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon:hover .abh-icon-tip,
.abh-shelf.is-picks .abh-shelf-pick > a.abh-taste-avail .abh-avail-icon:focus-visible .abh-icon-tip{transform:translate(0,-50%);}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-cold{transition:none!important;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-away{transform:translate3d(calc(var(--picks-d, 3) * var(--abh-vhs-w) * .78),0,0) scale(.62);opacity:0;pointer-events:none;z-index:1;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now{transform:translate3d(0,0,0) scale(1);opacity:1;pointer-events:auto;z-index:8;filter:none;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now,.abh-shelf.is-picks .abh-shelf-pick.is-picks-now *{touch-action:pan-y;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-prev{transform:translate3d(calc(var(--abh-vhs-w) * -1 * var(--abh-picks-side-x)),0,0) scale(var(--abh-picks-side-scale));opacity:.72;pointer-events:auto;z-index:4;filter:saturate(.82) brightness(.95);touch-action:pan-y;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-next{transform:translate3d(calc(var(--abh-vhs-w) * var(--abh-picks-side-x)),0,0) scale(var(--abh-picks-side-scale));opacity:.72;pointer-events:auto;z-index:4;filter:saturate(.82) brightness(.95);touch-action:pan-y;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-far-prev{transform:translate3d(calc(var(--abh-vhs-w) * -1 * var(--abh-picks-far-x)),0,0) scale(var(--abh-picks-far-scale));opacity:.32;pointer-events:auto;z-index:2;filter:saturate(.22) brightness(.36);touch-action:pan-y;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-far-next{transform:translate3d(calc(var(--abh-vhs-w) * var(--abh-picks-far-x)),0,0) scale(var(--abh-picks-far-scale));opacity:.32;pointer-events:auto;z-index:2;filter:saturate(.22) brightness(.36);touch-action:pan-y;}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-prev:hover,.abh-shelf.is-picks .abh-shelf-pick.is-picks-next:hover{opacity:.78;filter:saturate(.88) brightness(.98);}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-far-prev:hover,.abh-shelf.is-picks .abh-shelf-pick.is-picks-far-next:hover{opacity:.48;filter:saturate(.4) brightness(.5);}
}
.abh-shelf.is-picks .abh-shelf-picks-ghost{width:var(--abh-vhs-w);height:var(--abh-vhs-h)!important;min-height:var(--abh-vhs-h);border-radius:8px;box-shadow:0 18px 40px rgba(0,0,0,.25);pointer-events:none!important;background:linear-gradient(105deg,#1a2a34 0%,#243844 28%,rgba(244,193,90,.28) 50%,#243844 72%,#1a2a34 100%);background-size:220% 100%;animation:abh-shelf-skel 1.15s ease-in-out infinite;}
.abh-shelf.is-picks .abh-shelf-picks-ghost.is-picks-away{display:none;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within > .abh-shelf-box,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-shelf-box.is-shelf-peek{
	transform:none!important;
	z-index:1!important;
}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover > .abh-shelf-box{
	transform:none!important;
	z-index:1!important;
}
}
.abh-shelf.is-picks .abh-shelf-cover-link{position:absolute;inset:0;z-index:1;display:block;overflow:hidden;}
.abh-shelf.is-picks .abh-shelf-cover .abh-syn-preview{z-index:5;pointer-events:none;padding-left:3rem;padding-right:3rem;color:#fff;}
.abh-shelf.is-picks .abh-syn-preview-copy{max-width:100%;text-align:center;color:#fff;font-weight:600;text-shadow:0 1px 2px rgba(0,0,0,.7);}
.abh-shelf.is-picks .abh-shelf-cover{overflow:hidden;}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-listing-cue{top:8px;right:8px;left:auto;z-index:12;pointer-events:auto;text-decoration:none;}
.abh-shelf.is-picks .abh-shelf-pick:has(.abh-picks-reject) .abh-taste-listing-cue{right:48px;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject{position:absolute;top:8px;right:8px;z-index:16;display:none;align-items:center;justify-content:center;width:34px;height:34px;margin:0;padding:0;border:1px solid rgba(244,193,90,.55);border-radius:8px;background:rgba(16,26,32,.78);color:#F4C15A;cursor:pointer;pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-picks-reject{display:inline-flex;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject:hover,.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject:focus-visible{background:#F4C15A;color:#141c22;outline:none;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject .abh-library-action-svg{width:18px;height:18px;pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject .abh-icon-tip{top:auto;bottom:calc(100% + 8px);transform:translate(-50%,4px);}
.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject .abh-icon-tip::before{top:100%;bottom:auto;margin:-5px 0 0;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}
.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject:hover .abh-icon-tip,.abh-shelf.is-picks .abh-shelf-pick > .abh-picks-reject:focus-visible .abh-icon-tip{transform:translate(-50%,0);}
.abh-shelf.is-picks .abh-shelf-pick .abh-taste-listing-cue .abh-icon-tip{display:none;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-trailer{z-index:12;pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-picks-reject{pointer-events:none!important;}
@media (hover:hover) and (pointer:fine){
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:not(:has(.abh-taste-trailer)):hover .abh-syn-preview{opacity:1;visibility:visible;}
}
}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:not(:has(.abh-taste-trailer)):focus-within .abh-syn-preview{opacity:1;visibility:visible;}
.abh-shelf.is-picks .abh-shelf-pick:has(.abh-taste-trailer) .abh-syn-preview{opacity:0;visibility:hidden;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now.is-syn-open .abh-syn-preview,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:has(.abh-taste-listing-cue:hover) .abh-syn-preview,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:has(.abh-taste-listing-cue:focus-visible) .abh-syn-preview{opacity:1!important;visibility:visible!important;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now.is-syn-open .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:has(.abh-taste-listing-cue:hover) .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:has(.abh-taste-listing-cue:focus-visible) .abh-taste-trailer{opacity:0;visibility:hidden;pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-syn-preview,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-syn-preview *{opacity:0!important;visibility:hidden!important;}
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick .abh-syn-preview{opacity:0!important;visibility:hidden!important;}
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-prev,
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-next,
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-prev:hover,
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-next:hover{opacity:.72;filter:saturate(.82) brightness(.95);}
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-far-prev,
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-far-next,
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-far-prev:hover,
.abh-shelf.is-picks.is-picks-hover-lock .abh-shelf-pick.is-picks-far-next:hover{opacity:.32;filter:saturate(.22) brightness(.36);}
.abh-shelf.is-picks{
  max-width:100%;
  overflow-x:clip;
  overscroll-behavior-x:none;
}
.abh-shelf.is-picks .abh-shelf-picks-block{
  display:flex;
  flex-direction:column;
  align-items:center;
  min-width:0;
  width:100%;
  max-width:100%;
  position:relative;
  overflow-x:clip;
  touch-action:pan-y;
  overscroll-behavior-x:none;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks,
#abh-picks-modal .abh-shelf.is-home.is-picks,
.abh-conjure-shelf .abh-shelf.is-home.is-picks{
  overflow-x:visible;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-picks-block,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-picks-block,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-picks-block{
  overflow-x:visible;
}
.abh-shelf.is-picks .abh-shelf-picks-tools{display:flex;align-items:center;justify-content:center;gap:12px;margin:0;padding:0;position:static;z-index:14;pointer-events:none;min-height:0;height:0;overflow:visible;}
.abh-shelf.is-picks .abh-shelf-picks-prev,.abh-shelf.is-picks .abh-shelf-picks-clear{appearance:none;-webkit-appearance:none;pointer-events:auto;position:absolute;top:calc(var(--abh-picks-top) + (var(--abh-vhs-h) * .5));left:50%;z-index:14;display:flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(16,26,32,.72);color:#F4C15A;cursor:pointer;box-shadow:0 6px 16px rgba(0,0,0,.28);}
.abh-shelf.is-picks .abh-shelf-picks-prev{transform:translate(-50%,-50%) translateX(calc(var(--abh-vhs-w) * -.52));}
.abh-shelf.is-picks .abh-shelf-picks-clear{transform:translate(-50%,-50%) translateX(calc(var(--abh-vhs-w) * .52));}
.abh-shelf.is-picks .abh-shelf-picks-prev::before,.abh-shelf.is-picks .abh-shelf-picks-clear::before{content:"";display:block;width:8px;height:8px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;}
.abh-shelf.is-picks .abh-shelf-picks-prev::before{transform:translateX(1px) rotate(135deg);}
.abh-shelf.is-picks .abh-shelf-picks-clear::before{transform:translateX(-1px) rotate(-45deg);}
.abh-shelf.is-picks .abh-shelf-picks-word{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
.abh-shelf.is-picks .abh-shelf-picks-prev:hover,.abh-shelf.is-picks .abh-shelf-picks-clear:hover,
.abh-shelf.is-picks .abh-shelf-picks-prev:focus-visible,.abh-shelf.is-picks .abh-shelf-picks-clear:focus-visible{background:#F4C15A;color:#141c22;outline:none;}
.abh-shelf.is-picks .abh-shelf-picks-prev:disabled,.abh-shelf.is-picks .abh-shelf-picks-clear:disabled{opacity:.35;cursor:default;background:rgba(16,26,32,.4);}
.abh-shelf.is-picks .abh-shelf-pick.abh-shelf-picks-join{position:absolute;left:50%;top:var(--abh-picks-top);z-index:1;display:none;box-sizing:border-box;overflow:hidden!important;flex:none;width:var(--abh-vhs-w)!important;height:var(--abh-vhs-h)!important;min-width:0;max-width:var(--abh-vhs-w);min-height:0;max-height:var(--abh-vhs-h);margin:0 0 0 calc(var(--abh-vhs-w) / -2);padding:1.1rem .95rem;flex-direction:column;align-items:center;justify-content:center;gap:.55rem;border:1px solid rgba(201,140,40,.55);border-radius:8px;background:#10181e;box-shadow:0 18px 40px rgba(0,0,0,.4);text-align:center;color:#eef4f8;transform-origin:50% calc(var(--abh-vhs-h) / 2);transition:transform .46s cubic-bezier(.22,.7,.2,1),opacity .36s ease,filter .36s ease;}
.abh-shelf.is-picks.is-join-peek .abh-shelf-picks-join,.abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-join,.abh-shelf.is-picks.is-join .abh-shelf-picks-join{display:flex;}
.abh-shelf.is-picks.is-join-peek .abh-shelf-picks-join{z-index:4;opacity:.72;filter:saturate(.82) brightness(.95);cursor:pointer;pointer-events:auto;touch-action:manipulation;transform:translate3d(calc(var(--abh-vhs-w) * var(--abh-picks-side-x)),0,0) scale(var(--abh-picks-side-scale));}
.abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-join{z-index:2;opacity:.32;filter:saturate(.22) brightness(.36);cursor:pointer;pointer-events:auto;touch-action:manipulation;transform:translate3d(calc(var(--abh-vhs-w) * var(--abh-picks-far-x)),0,0) scale(var(--abh-picks-far-scale));}
.abh-shelf.is-picks.is-join .abh-shelf-picks-join{z-index:8;opacity:1;filter:none;cursor:default;pointer-events:auto;transform:translate3d(0,0,0) scale(1);}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks.is-join-peek .abh-shelf-picks-join:hover{opacity:.78;filter:saturate(.88) brightness(.98);}
.abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-join:hover{opacity:.48;filter:saturate(.4) brightness(.5);}
}
.abh-shelf.is-picks.is-join-peek .abh-shelf-picks-join a,.abh-shelf.is-picks.is-join-peek .abh-shelf-picks-join button,
.abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-join a,.abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-join button{pointer-events:none;}
.abh-shelf.is-picks.is-join .abh-shelf-picks-ghost,.abh-shelf.is-picks.is-join-peek .abh-shelf-picks-ghost,.abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-ghost,.abh-shelf.is-picks[data-picks-guest="1"] .abh-shelf-picks-ghost{display:none;}
.abh-shelf.is-picks.is-join .abh-shelf-pick.is-picks-now > .abh-taste-actions{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
.abh-shelf.is-picks .abh-shelf-picks-join-title{margin:0;font-size:1.15rem;font-weight:800;line-height:1.2;color:#F4C15A;}
.abh-shelf.is-picks .abh-shelf-picks-join-copy{margin:0;max-width:100%;font-size:.82rem;line-height:1.4;color:#c9d6df;}
.abh-shelf.is-picks .abh-shelf-picks-join-cta{margin:.15rem 0 0;display:flex;flex-direction:column;gap:.45rem;align-items:center;width:100%;}
.abh-shelf.is-picks .abh-shelf-picks-join-cta .abh-submit.button{margin:0;padding:.45rem 1.1rem;width:auto;max-width:100%;}
.abh-shelf.is-picks .abh-shelf-picks-join-cta a:not(.button),.abh-shelf.is-picks .abh-shelf-picks-join-back{color:#F4C15A;font-weight:700;text-decoration:none;}
.abh-shelf.is-picks .abh-shelf-picks-join-back{appearance:none;-webkit-appearance:none;margin:0;padding:0;border:0;background:none;cursor:pointer;font:inherit;}
.abh-shelf.is-picks .abh-shelf-picks-join-cta a:not(.button):hover,.abh-shelf.is-picks .abh-shelf-picks-join-cta a:not(.button):focus-visible,
.abh-shelf.is-picks .abh-shelf-picks-join-back:hover,.abh-shelf.is-picks .abh-shelf-picks-join-back:focus-visible{color:#fff;outline:none;}
.abh-shelf:not(.is-picks) .abh-shelf-picks-tools{display:none;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions{position:relative;left:auto;right:auto;top:auto;bottom:auto;z-index:30;isolation:isolate;display:flex!important;flex-direction:row;flex-wrap:nowrap;align-items:center;justify-content:center;gap:6px;width:100%;max-width:none;margin:-8px 0 0;padding:0;box-sizing:border-box;opacity:0;visibility:hidden;pointer-events:none;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions{opacity:1!important;visibility:visible!important;pointer-events:auto!important;}
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) > .abh-taste-actions,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) > .abh-taste-actions *{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn{float:none;width:var(--abh-picks-btn,52px);height:var(--abh-picks-btn,52px);min-width:0;flex:0 0 auto;padding:0;background:transparent;box-shadow:none;pointer-events:none;touch-action:manipulation;-webkit-tap-highlight-color:transparent;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn{pointer-events:auto;}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:focus-visible{
	background:transparent !important;
	color:#F4C15A !important;
	transform:scale(1.08);
	outline:none;
}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:hover,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:active{
	background:transparent !important;
	color:#F4C15A !important;
	transform:scale(1.08);
	outline:none;
}
}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active{
	background:transparent !important;
	color:#F4C15A !important;
	opacity:1;
	cursor:pointer;
	pointer-events:auto;
	transform:none !important;
}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:active{
	background:transparent !important;
	color:#FFE08A !important;
	transform:none !important;
}
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active){
	opacity:.55;
	cursor:wait;
	pointer-events:none;
	transform:none !important;
}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn .abh-library-action-svg{width:calc(var(--abh-picks-btn,48px) * .73);height:calc(var(--abh-picks-btn,48px) * .73);flex:0 0 calc(var(--abh-picks-btn,48px) * .73);pointer-events:none;filter:drop-shadow(0 1px 2px rgba(0,0,0,.65));}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn+.abh-icon-btn{margin-left:0}
@media (max-width:900px){
.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions{gap:0;padding:2px 4px;}
.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions .abh-icon-btn{width:auto;height:32px;min-width:0;flex:1 1 0;max-width:36px;}
.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions .abh-icon-btn .abh-library-action-svg{width:22px;height:22px;flex-basis:22px;}
}
@media (max-width:640px){
.abh-shelf.is-picks:not(.is-home) .abh-shelf-pick > .abh-taste-actions{gap:0;padding:2px 4px;}
}
@media (hover:hover) and (pointer:fine){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now.is-syn-open .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:hover .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now:focus-within .abh-taste-trailer{display:flex;}
}
@media (hover:none),(pointer:coarse){
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-trailer{display:flex;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn.abh-login-gate .abh-icon-tip{opacity:0!important;visibility:hidden!important;}
.abh-shelf.is-picks .abh-shelf-pick > .abh-taste-actions .abh-icon-btn.abh-login-gate.is-tip-armed .abh-icon-tip{opacity:1!important;visibility:visible!important;}
}
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-taste-trailer,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-taste-listing-cue,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) .abh-picks-reject,
.abh-shelf.is-picks .abh-shelf-pick:not(.is-picks-now) > a.abh-taste-avail{display:none!important;}
.abh-shelf.is-picks.is-filling{position:relative;}
.abh-shelf.is-picks.is-filling .abh-shelf-row{position:relative;}
.abh-shelf.is-picks.is-filling::after{content:"";position:absolute;left:12%;right:12%;bottom:10px;height:3px;border-radius:2px;background:rgba(244,193,90,.2);overflow:hidden;pointer-events:none;}
.abh-shelf.is-picks.is-filling .abh-shelf-row::before{content:"";position:absolute;left:18%;width:28%;height:3px;bottom:10px;border-radius:2px;background:#F4C15A;animation:abh-shelf-fill 1.1s ease-in-out infinite;pointer-events:none;z-index:8;}
@keyframes abh-shelf-fill{0%{transform:translateX(-40%)}100%{transform:translateX(280%)}}
.abh-shelf.is-picks .abh-shelf-slot{display:none;}
@media (prefers-reduced-motion:reduce){
	.abh-shelf.is-picks .abh-shelf-pick{transition:none;}
}
.abh-shelf.is-picks .abh-shelf-skel{position:absolute;left:50%;top:var(--abh-picks-top);margin-left:calc(var(--abh-vhs-w) / -2);flex:none;width:var(--abh-vhs-w);height:var(--abh-vhs-h);border-radius:8px;transform:none;background:linear-gradient(105deg,#1a2a34 0%,#243844 28%,rgba(244,193,90,.28) 50%,#243844 72%,#1a2a34 100%);background-size:220% 100%;animation:abh-shelf-skel 1.15s ease-in-out infinite;}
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
.abh-shelf.is-header .abh-shelf-caption,
.abh-shelf.is-header .abh-shelf-cover .abh-shelf-wrap,
.abh-shelf.is-header .abh-shelf-cover-chrome,
.abh-shelf.is-header .abh-shelf-cover-credits,
.abh-shelf.is-header .abh-shelf-spine-vhs,
.abh-shelf.is-header .abh-shelf-spine-mark{display:none;}
.abh-shelf.is-header .abh-shelf-cover-link{display:block;padding:0;}
.abh-shelf.is-header .abh-shelf-cover-link::before{content:none;}
.abh-shelf.is-header .abh-shelf-cover-frame{position:absolute;inset:0;width:auto;height:auto;aspect-ratio:auto;padding:0;background:none;box-shadow:none;}
.abh-shelf.is-header .abh-shelf-cover-frame::after{content:none;}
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
.abh-picks-page main .abh-shelf.is-home,
#abh-picks-modal .abh-shelf.is-home,
.abh-conjure-shelf .abh-shelf.is-home{
	width:100%!important;
	max-width:100%!important;
	margin:0;
	padding:0 16px 4px;
	position:relative;
	z-index:2;
	overflow:visible;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks,
#abh-picks-modal .abh-shelf.is-home.is-picks,
.abh-conjure-shelf .abh-shelf.is-home.is-picks{
	padding:0 16px;
	background:none;
	margin-bottom:0;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-home-rail,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-home-rail,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-home-rail{
	position:relative;
	box-sizing:border-box;
	width:100%;
	margin:0;
	padding:2px 28px 0;
	border:1px solid rgba(201,140,40,.5);
	border-top-color:transparent;
	border-radius:16px;
	background-color:var(--abh-card,#1b2a34);
	background-image:linear-gradient(rgba(201,140,40,.5),rgba(201,140,40,.5)),linear-gradient(rgba(201,140,40,.5),rgba(201,140,40,.5));
	background-repeat:no-repeat,no-repeat;
	background-size:var(--abh-picks-notch-x,32%) 1px,calc(100% - var(--abh-picks-notch-x,32%) - var(--abh-picks-notch-w,36%)) 1px;
	background-position:left top,right top;
	box-shadow:0 24px 64px rgba(0,0,0,.55);
	overflow:visible;
}
.abh-picks-frame-bump{display:none;}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-picks-frame-bump,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-picks-frame-bump,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-picks-frame-bump{
	display:block;
	position:absolute;
	left:50%;
	top:100%;
	width:var(--abh-picks-bump-w);
	height:32px;
	margin:0 0 0 calc(var(--abh-picks-bump-w) / -2);
	overflow:visible;
	pointer-events:none!important;
	z-index:1;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top{
	top:auto;
	bottom:100%;
	z-index:4;
	width:calc(var(--abh-vhs-w) + 16px);
	height:var(--abh-picks-overhang, 36px);
	margin:0 0 0 calc((var(--abh-vhs-w) + 16px) / -2);
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.abh-shelf-picks-join,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.abh-shelf-picks-join,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.abh-shelf-picks-join,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-skel,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-skel,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-skel{
	top:calc(var(--abh-picks-top) - var(--abh-picks-overhang, 0px));
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-picks-prev,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-picks-prev,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-picks-prev,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-picks-clear,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-picks-clear,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-picks-clear{
	top:calc(var(--abh-picks-top) - var(--abh-picks-overhang, 0px) + (var(--abh-vhs-h) * .5));
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-picks-frame-bump:not(.abh-picks-frame-bump-top) path,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-picks-frame-bump:not(.abh-picks-frame-bump-top) path,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-picks-frame-bump:not(.abh-picks-frame-bump-top) path{
	fill:rgba(11,22,32,.72);
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top path,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top path,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top path{
	fill:none;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-picks-frame-bump *,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-picks-frame-bump *,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-picks-frame-bump *{
	pointer-events:none!important;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because{
	z-index:20;
	top:0;
	width:min(var(--abh-vhs-w),calc(100vw - 48px));
	max-width:min(var(--abh-vhs-w),calc(100vw - 48px));
	padding:5px 14px 6px;
	border:0!important;
	outline:0!important;
	box-shadow:none!important;
	background:var(--abh-card,#1b2a34);
	box-sizing:border-box;
	white-space:normal;
	overflow:visible;
	transform:translate(-50%,calc(-100% + 8px));
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because::before,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because::before,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because::before{
	content:"";
	position:absolute;
	left:-1px;
	right:-1px;
	top:-1px;
	bottom:6px;
	box-sizing:border-box;
	border:1px solid rgba(201,140,40,.5);
	border-bottom:0;
	border-radius:8px 8px 0 0;
	background:var(--abh-card,#1b2a34);
	pointer-events:none;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because::after,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because::after,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because::after{
	content:"";
	position:absolute;
	left:8px;
	right:8px;
	top:auto;
	bottom:4px;
	z-index:0;
	height:4px;
	margin:0;
	background:var(--abh-card,#1b2a34);
	pointer-events:none;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because > .abh-taste-reason,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because > .abh-taste-reason,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick > .abh-taste-because > .abh-taste-reason{
	position:relative;
	z-index:1;
	display:-webkit-box;
	-webkit-box-orient:vertical;
	-webkit-line-clamp:2;
	overflow:hidden;
	margin:0;
	white-space:normal;
	overflow-wrap:anywhere;
	word-break:break-word;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-row,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-row,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-row{
	/* Poster hangs above the frame; buttons hang below. */
	min-height:calc(var(--abh-vhs-h) - var(--abh-picks-overhang, 0px) + var(--abh-picks-top) + 9px);
	padding-top:0;
	padding-bottom:0;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions{
	width:max-content;
	margin-top:6px;
	margin-left:auto;
	margin-right:auto;
	padding:4px var(--abh-picks-bump-pad-x,14px) 0;
	border:0!important;
	outline:0!important;
	background:transparent;
	box-shadow:none!important;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions::before,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions::before,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions::after,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions::after,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions::before,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions::after{
	content:none;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:focus-visible,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:focus-visible,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:focus-visible{
	background:transparent !important;
	color:#F4C15A !important;
	transform:scale(1.08);
	outline:none;
}
@media (hover:hover) and (pointer:fine){
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:hover,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:hover,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:active,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:active,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:hover,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:active{
	background:transparent !important;
	color:#F4C15A !important;
	transform:scale(1.08);
	outline:none;
}
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active{
	background:transparent !important;
	color:#F4C15A !important;
	opacity:1;
	cursor:pointer;
	pointer-events:auto;
	transform:none !important;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible,
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:active,
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:active,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:hover,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:focus-visible,
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn.abh-icon-btn-active:active{
	background:transparent !important;
	color:#FFE08A !important;
	transform:none !important;
}
:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active),
#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active),
.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn:disabled:not(.abh-icon-btn-active){
	opacity:.55;
	cursor:wait;
	pointer-events:none;
	transform:none !important;
}
.abh-shelf.is-picks:focus,
.abh-shelf.is-picks:focus-visible{
	outline:none;
}
.home main .abh-shelf.is-home .abh-shelf-row,
.abh-conjure-shelf .abh-shelf.is-home .abh-shelf-row{
	justify-content:center;
	padding:12px 8px 20px 16px;
}
.abh-shelf img:not(.abh-shelf-mine-logo){
	width:100%!important;
	height:100%!important;
	max-width:none!important;
	object-fit:cover;
}
@media (max-width:900px){
	.abh-shelf.is-picks{--abh-vhs-w:180px;--abh-vhs-h:270px;--abh-vhs-d:20px;--abh-picks-btn:52px;}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks,
	#abh-picks-modal .abh-shelf.is-home.is-picks{--abh-vhs-w:200px;--abh-vhs-h:300px;--abh-picks-overhang:20px;--abh-picks-btn:56px;--abh-picks-btn-gap:2px;--abh-picks-bump-pad-x:10px;--abh-picks-bump-pad:6px;}
	.abh-shelf.is-home.is-picks .abh-shelf-home-rail{gap:8px 18px;}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-row,
	#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-row,
	.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-row{
		min-height:calc(var(--abh-vhs-h) - var(--abh-picks-overhang, 0px) + var(--abh-picks-top) + 9px);
	}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks,
	#abh-picks-modal .abh-shelf.is-home.is-picks,
	.abh-conjure-shelf .abh-shelf.is-home.is-picks{
		margin-bottom:0;
	}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions,
	#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions,
	.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions{
		width:max-content;
		max-width:none;
		gap:var(--abh-picks-btn-gap,2px);
		justify-content:center;
		padding:4px var(--abh-picks-bump-pad-x,10px) 2px;
		align-self:center;
		margin-top:6px;
		margin-left:0;
		margin-right:0;
	}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn,
	#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn,
	.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn{
		width:var(--abh-picks-btn,56px);
		height:var(--abh-picks-btn,56px);
		min-width:var(--abh-picks-btn,56px);
		flex:0 0 var(--abh-picks-btn,56px);
		max-width:none;
	}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn .abh-library-action-svg,
	#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn .abh-library-action-svg,
	.abh-conjure-shelf .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now > .abh-taste-actions .abh-icon-btn .abh-library-action-svg{
		width:calc(var(--abh-picks-btn,56px) * .73);
		height:calc(var(--abh-picks-btn,56px) * .73);
		flex-basis:calc(var(--abh-picks-btn,56px) * .73);
	}
}
@media (max-width:640px){
	.abh-shelf:not(.is-header):not(.is-picks){--abh-vhs-w:90px;--abh-vhs-h:calc(var(--abh-vhs-w) * 119 / 66);--abh-vhs-d:calc(var(--abh-vhs-w) * 17 / 66);--abh-vhs-r:2.5px;}
	.abh-shelf.is-picks{--abh-vhs-w:176px;--abh-vhs-h:264px;--abh-picks-btn:52px;--abh-picks-pair-pull:10px;--abh-picks-side-scale:.70;--abh-picks-side-x:.62;--abh-picks-far-scale:.52;--abh-picks-far-x:1.08;}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks,
	#abh-picks-modal .abh-shelf.is-home.is-picks{--abh-vhs-w:196px;--abh-vhs-h:294px;--abh-picks-overhang:0px;--abh-picks-top:10px;--abh-picks-btn:56px;--abh-picks-btn-gap:2px;--abh-picks-bump-pad-x:10px;--abh-picks-bump-pad:6px;--abh-picks-pair-pull:0px;--abh-picks-side-scale:.68;--abh-picks-side-x:.62;--abh-picks-far-scale:.50;--abh-picks-far-x:1.08;}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-shelf-home-rail,
	#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-home-rail{
		border-top-color:rgba(201,140,40,.5);
		background-image:none;
	}
	:is(.home, .abh-picks-page) main .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top,
	#abh-picks-modal .abh-shelf.is-home.is-picks .abh-picks-frame-bump-top{display:none;}
	.abh-shelf:not(.is-header) .abh-shelf-row{gap:-12px;padding:28px 24px 0 40px;}
	.abh-shelf.is-someday{overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;scrollbar-width:none;max-width:100%;}
	.abh-shelf.is-someday::-webkit-scrollbar{display:none;}
	.abh-shelf.is-someday .abh-shelf-someday-rail{justify-content:flex-start;width:max-content;min-width:100%;}
	.abh-shelf.is-someday .abh-shelf-row{padding:28px 32px 64px 72px;justify-content:flex-start;}
	.abh-shelf:not(.is-header) .abh-shelf-box{transform:rotateX(4deg) rotateY(22deg) translateY(2px);}
	.abh-shelf:not(.is-header) .abh-shelf-box:hover,
	.abh-shelf:not(.is-header) .abh-shelf-box:focus,
	.abh-shelf:not(.is-header) .abh-shelf-box.is-shelf-peek{
		transform:rotateX(3deg) rotateY(12deg) translateY(-8px) translateZ(28px);
		z-index:20;
	}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label{inset:16% 0 12%;}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label-text{font-size:.682rem;letter-spacing:.05em;}
	.abh-shelf:not(.is-header) .abh-shelf-caption{display:none;}
	.abh-shelf:not(.is-header):not(.is-picks) .abh-shelf-box.is-shelf-peek .abh-shelf-caption,
	.abh-shelf:not(.is-header):not(.is-picks) .abh-shelf-box:hover .abh-shelf-caption{
		display:block;
		opacity:1;
		bottom:-56px;
		width:100%;
		max-width:100%;
	}
	.abh-shelf.is-picks:not(.is-home) .abh-shelf-row{padding-bottom:48px;}
	.abh-shelf.is-header{--abh-vhs-w:31px;--abh-vhs-h:46px;--abh-vhs-d:7px;}
	.abh-shelf.is-header .abh-shelf-row{gap:-8px;padding:4px 2px 0 10px;}
}
@media (prefers-reduced-motion:reduce){
	.abh-shelf-box,.abh-shelf-caption{transition:none;}
}
</style>
CSS;

	$script = '<script>(function(){if(window.__abhShelfInit)return;window.__abhShelfInit=1;function paint(box,img){try{var w=img.naturalWidth,h=img.naturalHeight;if(!w||!h)return;var c=document.createElement("canvas"),x=c.getContext("2d");c.width=24;c.height=36;x.drawImage(img,0,0,24,36);var d=x.getImageData(0,0,24,36).data,bk=[],i,R,G,B,mx,mn,ch,hx,bi,wt,px,lw,nr=0,ng=0,nb=0,nn=0,dr=0,dg=0,db=0,dn=0,fr=0,fg=0,fb=0,fn=0,r,g,b,best=-1,bestN=0,k,score,m,lin,L,light;for(i=0;i<12;i++)bk[i]={r:0,g:0,b:0,n:0};for(i=0;i<d.length;i+=4){R=d[i];G=d[i+1];B=d[i+2];mx=Math.max(R,G,B);mn=Math.min(R,G,B);ch=mx-mn;px=(i/4)%24;lw=px<8?3:1;fr+=R*lw;fg+=G*lw;fb+=B*lw;fn+=lw;if(ch<52){if(mx>=165){nr+=R*lw;ng+=G*lw;nb+=B*lw;nn+=lw;}else{dr+=R*lw;dg+=G*lw;db+=B*lw;dn+=lw;}continue;}if(mx<40){dr+=R*lw;dg+=G*lw;db+=B*lw;dn+=lw;continue;}if(mx===R)hx=((G-B)/ch)*60;else if(mx===G)hx=(2+(B-R)/ch)*60;else hx=(4+(R-G)/ch)*60;if(hx<0)hx+=360;bi=Math.floor(hx/30)%12;wt=ch*lw;bk[bi].r+=R*wt;bk[bi].g+=G*wt;bk[bi].b+=B*wt;bk[bi].n+=wt;}for(k=0;k<12;k++){score=bk[k].n+bk[(k+11)%12].n*0.4+bk[(k+1)%12].n*0.4;if(score>bestN){bestN=score;best=k;}}if(best>=0&&bk[best].n>=1&&bk[best].n>=nn*0.35){r=Math.round(bk[best].r/bk[best].n);g=Math.round(bk[best].g/bk[best].n);b=Math.round(bk[best].b/bk[best].n);}else if(nn>fn*0.25&&nn){r=Math.round(nr/nn);g=Math.round(ng/nn);b=Math.round(nb/nn);}else if(fn){r=Math.round(fr/fn);g=Math.round(fg/fn);b=Math.round(fb/fn);}else return;m=(r+g+b)/3;r=Math.max(0,Math.min(255,Math.round(m+(r-m)*1.2)));g=Math.max(0,Math.min(255,Math.round(m+(g-m)*1.2)));b=Math.max(0,Math.min(255,Math.round(m+(b-m)*1.2)));box.style.setProperty("--abh-spine","rgb("+r+","+g+","+b+")");lin=function(v){v/=255;return v<=0.04045?v/12.92:Math.pow((v+0.055)/1.055,2.4);};L=0.2126*lin(r)+0.7152*lin(g)+0.0722*lin(b);if(dn&&fn&&dn/fn>=0.45){var accR=r,accG=g,accB=b,accL=L;r=Math.round(dr/dn);g=Math.round(dg/dn);b=Math.round(db/dn);L=0.2126*lin(r)+0.7152*lin(g)+0.0722*lin(b);box.style.setProperty("--abh-spine","rgb("+r+","+g+","+b+")");if(accL>L+0.04){box.style.setProperty("--abh-frame","rgb("+accR+","+accG+","+accB+")");box.classList.add("has-cover-frame");}}else if(nn&&fn&&nn/fn>=0.32){var acc=null;if(L<0.78)acc=[r,g,b];else if(best>=0&&bk[best].n>=1){var ar=Math.round(bk[best].r/bk[best].n),ag=Math.round(bk[best].g/bk[best].n),ab=Math.round(bk[best].b/bk[best].n),am=(ar+ag+ab)/3;ar=Math.max(0,Math.min(255,Math.round(am+(ar-am)*1.2)));ag=Math.max(0,Math.min(255,Math.round(am+(ag-am)*1.2)));ab=Math.max(0,Math.min(255,Math.round(am+(ab-am)*1.2)));if(0.2126*lin(ar)+0.7152*lin(ag)+0.0722*lin(ab)<0.78)acc=[ar,ag,ab];}r=Math.round(nr/nn);g=Math.round(ng/nn);b=Math.round(nb/nn);L=0.2126*lin(r)+0.7152*lin(g)+0.0722*lin(b);box.style.setProperty("--abh-spine","rgb("+r+","+g+","+b+")");if(acc){var aL=0.2126*lin(acc[0])+0.7152*lin(acc[1])+0.0722*lin(acc[2]);if(L-aL>0.06){box.style.setProperty("--abh-frame","rgb("+acc[0]+","+acc[1]+","+acc[2]+")");box.classList.add("has-cover-frame");}}}light=L>0.18;box.classList.toggle("is-light-sleeve",light);box.style.setProperty("--abh-spine-ink",light?"#1a120c":"#f4efe2");box.setAttribute("data-abh-spined","1");}catch(e){}}function sample(box,src){var probe=new Image();probe.crossOrigin="anonymous";probe.onload=function(){paint(box,probe);};probe.onerror=function(){var img=box.querySelector(".abh-shelf-cover-frame img")||box.querySelector(".abh-shelf-cover img");if(img)paint(box,img);};probe.src=src;}function boot(){document.querySelectorAll(".abh-shelf-box").forEach(function(box){if(box.getAttribute("data-abh-spined"))return;var img=box.querySelector(".abh-shelf-cover-frame img")||box.querySelector(".abh-shelf-cover img");if(!img)return;if(img.complete&&img.naturalWidth)sample(box,img.src);else img.addEventListener("load",function(){sample(box,img.src);});});document.querySelectorAll(".abh-shelf-spine-label-text").forEach(function(label){if(label.getAttribute("data-abh-fit"))return;var max=label.parentNode.offsetHeight;if(max<8)return;label.setAttribute("data-abh-fit","1");var compact=label.closest(".abh-shelf.is-header");var modal=label.closest(".abh-shelf.is-modal");var size=compact?6.05:(modal?17.6:11.55);var min=compact?4:(modal?12:7.7);label.style.letterSpacing=compact?".04em":(modal?".08em":".06em");label.style.fontSize=size+"px";while(label.scrollWidth>max&&size>min){size-=0.3;label.style.fontSize=size+"px";}if(label.scrollWidth>max&&!compact){var pw=label.parentNode.offsetWidth-4;var full=label.textContent;label.setAttribute("title",full);label.style.whiteSpace="normal";label.style.width=max+"px";label.style.textAlign="center";label.style.lineHeight="1.1";label.style.letterSpacing=".04em";size=min;label.style.fontSize=size+"px";var floor=modal?9:6.5;while((label.offsetHeight>pw||label.scrollWidth>max+1)&&size>floor){size-=0.3;label.style.fontSize=size+"px";}var cut=full;while(label.offsetHeight>pw&&cut.indexOf(" ")>0){cut=cut.replace(/\s+\S+$/,"");label.textContent=cut+"\u2026";}}});}window.abhShelfPaint=boot;window.abhPaintNextUpModal=function(html){var modal=document.getElementById("abh-nextup-modal");if(!modal)return;if(html!=null){var host=modal.querySelector(".abh-shelf-row");var shelfHost=modal.querySelector(".abh-shelf");if(!host){var stageRoot=modal.querySelector(".abh-nextup-modal-stage");if(!shelfHost&&stageRoot){shelfHost=document.createElement("div");shelfHost.className="abh-shelf is-modal is-sortable";var liveShelf=document.querySelector("#abh-nextup-modal .abh-shelf[data-ajax],.abh-shelf.is-sortable[data-ajax]");shelfHost.setAttribute("data-ajax",(liveShelf&&liveShelf.getAttribute("data-ajax"))||"/wp-admin/admin-ajax.php");shelfHost.setAttribute("data-nonce",(liveShelf&&liveShelf.getAttribute("data-nonce"))||"");stageRoot.textContent="";stageRoot.appendChild(shelfHost);}if(!shelfHost){if(typeof window.abhUpdateNextUpCount==="function")window.abhUpdateNextUpCount();return;}var empty=shelfHost.querySelector(".abh-shelf-empty, .abh-nextup-empty");var stage=document.createElement("div");stage.className="abh-shelf-stage";host=document.createElement("div");host.className="abh-shelf-row";stage.appendChild(host);if(empty&&empty.parentNode)empty.parentNode.replaceChild(stage,empty);else{shelfHost.querySelectorAll(".abh-shelf-empty, .abh-nextup-empty").forEach(function(el){el.remove();});shelfHost.appendChild(stage);}shelfHost.classList.add("is-sortable");}else{if(!shelfHost)shelfHost=host.closest(".abh-shelf");if(shelfHost)shelfHost.querySelectorAll(".abh-shelf-empty, .abh-nextup-empty").forEach(function(el){el.remove();});}host.innerHTML=html;}if(typeof window.abhShelfPaint==="function")window.abhShelfPaint();if(typeof window.abhPaintNextUpDock==="function")window.abhPaintNextUpDock();if(typeof window.abhUpdateNextUpCount==="function")window.abhUpdateNextUpCount();};if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot);else boot();})();</script>';

	$script .= <<<'JS'
<script>
(function () {
  if (!window.abhConfirmRich) {
    window.abhConfirmRich = function (html) {
      return new Promise(function (resolve) {
        var root = document.getElementById("abh-rich-confirm");
        if (!root) {
          root = document.createElement("div");
          root.id = "abh-rich-confirm";
          root.className = "abh-confirm";
          root.hidden = true;
          root.innerHTML = '<div class="abh-confirm-card" role="dialog" aria-modal="true"><h2 class="abh-rich-confirm-title"></h2><div class="abh-confirm-actions"><button type="button" class="abh-confirm-cancel">Cancel</button><button type="button" class="abh-confirm-ok">OK</button></div></div>';
          document.body.appendChild(root);
        }
        var title = root.querySelector(".abh-rich-confirm-title");
        var safe = String(html || "").replace(/<(?!\/?em\b)[^>]*>/gi, "");
        title.innerHTML = safe;
        root.hidden = false;
        function done(ok) {
          root.hidden = true;
          root.removeEventListener("click", onClick);
          document.removeEventListener("keydown", onKey, true);
          resolve(!!ok);
        }
        function onClick(e) {
          if (e.target === root || e.target.closest(".abh-confirm-cancel")) done(false);
          else if (e.target.closest(".abh-confirm-ok")) done(true);
        }
        function onKey(e) {
          if (e.key === "Escape") { e.preventDefault(); done(false); }
          else if (e.key === "Enter") { e.preventDefault(); done(true); }
        }
        root.addEventListener("click", onClick);
        document.addEventListener("keydown", onKey, true);
        var okBtn = root.querySelector(".abh-confirm-ok");
        if (okBtn) okBtn.focus();
      });
    };
  }
  var creditMeasure = null;
  function measureCreditLine(text, font, tracking) {
    if (!creditMeasure) {
      var canvas = document.createElement("canvas");
      creditMeasure = canvas.getContext("2d");
    }
    if (!creditMeasure) return 0;
    creditMeasure.font = font;
    var width = creditMeasure.measureText(text).width;
    if (tracking) width += Math.max(0, text.length - 1) * tracking;
    return width;
  }
  function fitCoverCredits(box) {
    var wrap = box && box.querySelector ? box.querySelector(".abh-shelf-cover-credits") : null;
    if (!wrap) return;
    var vhs = parseFloat(window.getComputedStyle(box).getPropertyValue("--abh-vhs-w")) || 0;
    if (!vhs) vhs = 128;
    var maxW = vhs * 0.9;
    wrap.style.transform = "none";
    var lines = wrap.querySelectorAll(".abh-shelf-cover-credits-line");
    if (!lines.length) return;
    var font = "";
    var tracking = 0;
    var widest = 0;
    Array.prototype.forEach.call(lines, function (line) {
      line.style.whiteSpace = "nowrap";
      line.style.overflow = "visible";
      if (!font) {
        var cs = window.getComputedStyle(line);
        font = ((cs.fontWeight || "600") + " " + (cs.fontSize || "4.5px") + " " + (cs.fontFamily || "sans-serif"));
        tracking = parseFloat(cs.letterSpacing) || 0;
      }
      var tw = measureCreditLine((line.textContent || "").trim(), font, tracking);
      if (tw > widest) widest = tw;
    });
    if (widest < 8) return;
    var scale = Math.min(1, maxW / widest);
    wrap.style.transformOrigin = "top center";
    wrap.style.transform = scale < 0.995 ? "scale(" + scale + ")" : "none";
  }
  function fitAllCoverCredits() {
    document.querySelectorAll(".abh-shelf-box").forEach(fitCoverCredits);
  }
  if (!window.__abhCreditFit) {
    window.__abhCreditFit = 1;
    var prevPaint = window.abhShelfPaint;
    window.abhShelfPaint = function () {
      if (typeof prevPaint === "function") prevPaint();
      fitAllCoverCredits();
    };
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", fitAllCoverCredits);
    else fitAllCoverCredits();
  }
  if (window.__abhShelfSort) return;
  window.__abhShelfSort = 1;
  function bind(list) {
    var shelf = list.closest(".abh-shelf");
    if (!shelf || !shelf.classList.contains("is-sortable")) return;
    if (list.__abhBound) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    list.__abhBound = 1;
    var drag = null;
    var hold = null;
    var suppressClick = false;
    function tiles() {
      return Array.prototype.slice.call(list.querySelectorAll(".abh-shelf-box"));
    }
    function ids() {
      return tiles().map(function (el) { return el.getAttribute("data-entry-id") || ""; }).filter(Boolean);
    }
    function posterImg(tile) {
      var img = tile.querySelector(".abh-shelf-cover-frame img");
      if (img) return img;
      var imgs = tile.querySelectorAll(".abh-shelf-cover img, img");
      for (var i = 0; i < imgs.length; i++) {
        if (imgs[i].closest(".abh-shelf-wrap")) continue;
        return imgs[i];
      }
      return null;
    }
    function posterRect(tile) {
      var img = posterImg(tile);
      if (img) {
        var box = img.getBoundingClientRect();
        if (box.width >= 8 && box.height >= 8) return box;
      }
      var frame = tile.querySelector(".abh-shelf-cover-frame") || tile.querySelector(".abh-shelf-case");
      if (frame) {
        var area = frame.getBoundingClientRect();
        if (area.width >= 8 && area.height >= 8) return area;
      }
      return tile.getBoundingClientRect();
    }
    function tileRect(tile) {
      return tile.getBoundingClientRect();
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
        var box = tileRect(others[i]);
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
      if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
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
      var recent = root.querySelector('.library-sort-opt[data-sort-a="recent"], .library-sort-opt[data-sort="recent"]');
      if (!recent) return;
      root.querySelectorAll(".library-sort-opt").forEach(function (el) {
        var on = el === recent;
        el.classList.toggle("is-current", on);
        if (on) el.setAttribute("aria-current", "true");
        else el.removeAttribute("aria-current");
        if (!on && el.getAttribute("data-sort-a")) {
          el.setAttribute("data-sort", el.getAttribute("data-sort-a"));
          el.textContent = el.getAttribute("data-label-a") || el.textContent;
          el.setAttribute("href", el.getAttribute("data-href-a") || el.getAttribute("href") || "");
        }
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
    function emptyShelfIfNeeded(target) {
      var row = (target && target.querySelector) ? target.querySelector(".abh-shelf-row") : list;
      if (!row) row = list;
      if (row.querySelector(".abh-shelf-box")) return;
      var host = row.closest(".abh-shelf") || shelf;
      var stage = row.closest(".abh-shelf-stage");
      if (!stage || !stage.parentNode) return;
      var empty = document.createElement("p");
      empty.className = "abh-shelf-empty";
      empty.textContent = "Nothing in Next Up yet.";
      stage.parentNode.replaceChild(empty, stage);
      if (host) host.classList.remove("is-sortable");
    }
    function paintQueueRows(html, tile, nextup) {
      if (html != null) {
        document.querySelectorAll(".abh-shelf:not(.is-picks):not(.is-modal) .abh-shelf-row").forEach(function (row) {
          row.innerHTML = html;
        });
      } else if (tile && tile.parentNode) {
        tile.remove();
      }
      document.querySelectorAll(".abh-shelf:not(.is-picks):not(.is-modal)").forEach(function (host) {
        emptyShelfIfNeeded(host);
      });
      if (typeof window.abhPaintNextUpModal === "function") {
        window.abhPaintNextUpModal(nextup != null ? nextup : html);
      }
      if (typeof window.abhShelfPaint === "function") window.abhShelfPaint();
      if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
      if (typeof window.abhUpdateNextUpCount === "function") window.abhUpdateNextUpCount();
    }
    function leaveQueueTape(tile, kind, extra) {
      extra = extra || {};
      var tmdb = tile.getAttribute("data-tmdb") || "";
      var entry = tile.getAttribute("data-entry-id") || "";
      if (!tmdb && !entry) {
        if (extra.before) saveOrder(extra.before);
        return;
      }
      if (extra.before) restoreBefore(extra.before);
      var ghost = extra.ghost || null;
      tile.style.visibility = "hidden";
      var body = new URLSearchParams();
      body.set("nonce", nonce);
      body.set("tmdb_id", tmdb);
      body.set("entry_id", entry);
      if (kind === "love") {
        body.set("action", "abh_library_toggle_love");
      } else if (kind === "watch") {
        body.set("action", "abh_library_mark_watch");
        body.set("watched", "1");
        // Keep Next Up; Put back clears the queue manually.
      } else if (kind === "unqueue") {
        body.set("action", "abh_save_library");
        body.set("queued", "0");
        body.set("return_shelf", "1");
      } else {
        body.set("action", "abh_save_library");
        body.set("watched", "0");
        body.set("queued", "0");
        body.set("return_tile", "1");
        body.set("return_shelf", "1");
      }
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
        if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(data.data);
        paintQueueRows(
          data.data && data.data.shelf_html != null ? data.data.shelf_html : null,
          tile,
          data.data && data.data.nextup_html != null ? data.data.nextup_html : null
        );
        markRecentSort();
        // Queue was full: a slot just opened, so admit the waiting film.
        if (typeof window.abhFlushQueueFullPending === "function") {
          window.abhFlushQueueFullPending();
        }
        if (kind !== "someday") {
          if (ghost) ghost.remove();
          return;
        }
        var grid = extra.fly ? ensureStackGrid() : document.querySelector(".abh-library-grid");
        var hold = document.createElement("div");
        hold.innerHTML = (data.data && data.data.tile_html) || "";
        var card = hold.querySelector(".movie-tile");
        if (!card || !grid) {
          if (ghost) ghost.remove();
          return;
        }
        card.classList.add("is-from-shelf");
        if (ghost) {
          card.style.visibility = "hidden";
          grid.insertBefore(card, grid.firstChild);
          flyGhostTo(ghost, posterDest(card), function () {
            card.style.visibility = "";
          });
          return;
        }
        grid.insertBefore(card, grid.firstChild);
      }).catch(function () {
        tile.style.visibility = "";
        if (ghost) ghost.remove();
      });
    }
    function returnTapeToSomeday(tile, extra) {
      leaveQueueTape(tile, "someday", extra);
    }
    function dropToSomeday(d) {
      var ghost = d.ghost;
      d.ghost = null;
      returnTapeToSomeday(d.tile, { before: d.before, ghost: ghost, fly: true });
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
      var img = posterImg(tile);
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
      if (e.pointerType !== "mouse" && window.matchMedia && window.matchMedia("(max-width:720px)").matches && e.target.closest("#abh-nextup-modal")) return;
      if (e.target.closest(".abh-shelf-tape-actions, .abh-nextup-mine, .abh-shelf-mine, .abh-nextup-return")) return;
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
    document.addEventListener("click", function (e) {
      var btn = e.target.closest(".abh-shelf-return-someday, .abh-shelf-queue, .abh-shelf-mark-watch, .abh-shelf-heart, .abh-nextup-return");
      if (!btn || !list.contains(btn)) return;
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      if (btn.disabled) return;
      var tile = btn.closest(".abh-shelf-box");
      if (!tile) return;
      var from = window.abhReadTileState
        ? window.abhReadTileState(btn)
        : {
            inLibrary: true,
            queued: tile.getAttribute("data-queued") === "1",
            watched: tile.getAttribute("data-watched") === "1",
            loved: tile.getAttribute("data-loved") === "1"
          };
      var kind = "someday";
      if (btn.classList.contains("abh-shelf-heart")) {
        kind = "love";
        var turningOn = !btn.classList.contains("abh-icon-btn-active");
        if (turningOn && window.abhConfirmShelfMove) {
          if (!window.abhConfirmShelfMove(from, { inLibrary: true, queued: from.queued, watched: true, loved: true })) return;
        }
      } else if (btn.classList.contains("abh-shelf-mark-watch")) {
        kind = "watch";
        if (window.abhConfirmShelfMove) {
          if (!window.abhConfirmShelfMove(from, { inLibrary: true, queued: from.queued, watched: true, loved: false })) return;
        }
      } else if (btn.classList.contains("abh-shelf-queue") || btn.classList.contains("abh-nextup-return")) {
        // Confirm + destination come from stamped queue origin on the tape.
        var confirmHtml = tile.getAttribute("data-confirm-html") || tile.getAttribute("data-confirm") || "";
        if (!confirmHtml) {
          var dest = tile.getAttribute("data-put-back") || "";
          confirmHtml = dest === "picks" ? "Return to <em>Picks</em>?"
            : (dest === "someday" ? "Return to <em>Someday Stack</em>?"
            : (dest === "catalog" ? "Add to <em>Someday Stack</em>?" : "Remove from <em>Next up</em>?"));
        }
        var finishUnqueue = function () {
          btn.disabled = true;
          leaveQueueTape(tile, "unqueue", { fly: false });
        };
        if (typeof window.abhConfirmRich === "function") {
          window.abhConfirmRich(confirmHtml).then(function (ok) { if (ok) finishUnqueue(); });
          return;
        }
        if (!window.confirm(String(confirmHtml).replace(/<[^>]+>/g, ""))) return;
        kind = "unqueue";
      } else if (window.abhConfirmShelfMove) {
        // Someday from Next Up (or watched → Someday with watch-record wipe).
        if (!window.abhConfirmShelfMove(from, { inLibrary: true, queued: false, watched: false, loved: false })) return;
      }
      btn.disabled = true;
      leaveQueueTape(tile, kind, { fly: false });
    }, true);
    list.addEventListener("click", function (e) {
      if (!suppressClick) return;
      e.preventDefault();
      e.stopPropagation();
    }, true);
  }
  function pickTiles(shelf) {
    return Array.prototype.slice.call(shelf.querySelectorAll(".abh-shelf-pick")).filter(function (el) {
      return !el.classList.contains("abh-shelf-picks-ghost") && !el.classList.contains("abh-shelf-picks-join");
    });
  }
  function picksGuest(shelf) {
    return !!(shelf && shelf.getAttribute("data-picks-guest") === "1");
  }
  function hidePicksJoin(shelf) {
    if (!shelf) return;
    var n = pickTiles(shelf).length;
    var at = parseInt(shelf.getAttribute("data-picks-at") || "0", 10);
    if (!isNaN(at) && at >= n) shelf.setAttribute("data-picks-at", String(Math.max(0, n - 1)));
    shelf.classList.remove("is-join");
  }
  var picksSnapKey = "abh_home_picks_snap_v5";
  var picksSnapTimer = 0;
  function picksSnapCursor(shelf) {
    var at = parseInt(shelf.getAttribute("data-picks-at") || "0", 10);
    return isNaN(at) ? 0 : at;
  }
  function picksNowRef(shelf) {
    var picks = pickTiles(shelf);
    var el = picks[picksSnapCursor(shelf)];
    return {
      id: el ? parseInt(el.getAttribute("data-movie-id") || "0", 10) || 0 : 0,
      tmdb: el ? String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "") : ""
    };
  }
  function findPickIndex(shelf, id, tmdb) {
    var picks = pickTiles(shelf);
    var i;
    id = parseInt(id, 10) || 0;
    tmdb = String(tmdb || "").replace(/\D/g, "");
    if (id) {
      for (i = 0; i < picks.length; i++) {
        if (parseInt(picks[i].getAttribute("data-movie-id") || "0", 10) === id) return i;
      }
    }
    if (tmdb) {
      for (i = 0; i < picks.length; i++) {
        if (String(picks[i].getAttribute("data-tmdb") || "").replace(/\D/g, "") === tmdb) return i;
      }
    }
    return -1;
  }
  function putPicksCursor(body, shelf) {
    var ref = picksNowRef(shelf);
    body.set("cursor", String(picksSnapCursor(shelf)));
    if (ref.id) body.set("now_id", String(ref.id));
    if (ref.tmdb) body.set("now_tmdb", ref.tmdb);
  }
  function picksKeepLimit(shelf) {
    var n = parseInt(shelf.getAttribute("data-picks-keep") || "24", 10);
    return isNaN(n) || n < 12 ? 24 : n;
  }
  function picksBehindLimit(shelf) {
    var keep = picksKeepLimit(shelf);
    var n = parseInt(shelf.getAttribute("data-picks-behind") || "12", 10);
    if (isNaN(n) || n < 1) n = 12;
    var maxBehind = keep - 3;
    if (maxBehind < 1) maxBehind = 1;
    return n > maxBehind ? maxBehind : n;
  }
  function trimPicksWindow(shelf) {
    if (!shelf) return false;
    var keep = picksKeepLimit(shelf);
    var picks = pickTiles(shelf);
    var n = picks.length;
    if (n <= keep) return false;
    var at = picksSnapCursor(shelf);
    if (at < 0) at = 0;
    if (at > n - 1) at = n - 1;
    var start = Math.min(Math.max(0, at - picksBehindLimit(shelf)), Math.max(0, n - keep));
    if (start < 1) return false;
    for (var i = 0; i < start; i++) {
      if (picks[i] && picks[i].parentNode) picks[i].parentNode.removeChild(picks[i]);
    }
    at -= start;
    if (at < 0) at = 0;
    var left = pickTiles(shelf).length;
    if (left && at > left - 1) at = left - 1;
    shelf.setAttribute("data-picks-at", String(at));
    shelf._picksSeen = null;
    return true;
  }
  function writePicksSnap(shelf, beacon, dropId) {
    if (!shelf || !shelf.classList.contains("is-picks")) return;
    var row = shelf.querySelector(".abh-shelf-row");
    if (!row) return;
    var at = picksSnapCursor(shelf);
    var ref = picksNowRef(shelf);
    try {
      sessionStorage.setItem(picksSnapKey, JSON.stringify({
        at: at,
        movieId: ref.id,
        tmdb: ref.tmdb,
        t: Date.now()
      }));
    } catch (err) {}
    if (!beacon) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    var body = new URLSearchParams();
    body.set("action", "abh_shelf_picks_cursor");
    body.set("nonce", nonce);
    body.set("_ajax_nonce", nonce);
    putPicksCursor(body, shelf);
    if (dropId) body.set("drop", String(dropId));
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).catch(function () {});
  }
  function savePicksSnap(shelf, now) {
    if (!shelf) return;
    writePicksSnap(shelf, false);
    if (now) {
      if (picksSnapTimer) { clearTimeout(picksSnapTimer); picksSnapTimer = 0; }
      writePicksSnap(shelf, true);
      return;
    }
    if (picksSnapTimer) clearTimeout(picksSnapTimer);
    picksSnapTimer = setTimeout(function () {
      picksSnapTimer = 0;
      writePicksSnap(shelf, true);
    }, 250);
  }
  function clearPicksSnap() {
    if (picksSnapTimer) { clearTimeout(picksSnapTimer); picksSnapTimer = 0; }
    try { sessionStorage.removeItem(picksSnapKey); } catch (err) {}
  }
  function restorePicksSnap(shelf) {
    if (!shelf) return false;
    var snap;
    try {
      snap = JSON.parse(sessionStorage.getItem(picksSnapKey) || "");
    } catch (err) {
      return false;
    }
    if (!snap || Date.now() - (snap.t || 0) > 7 * 24 * 60 * 60 * 1000) return false;
    var id = parseInt(snap.movieId || snap.movie_id || "0", 10) || 0;
    var tmdb = String(snap.tmdb || "").replace(/\D/g, "");
    if (!id && !tmdb && snap.html) {
      var wrap = document.createElement("div");
      wrap.innerHTML = snap.html;
      var tiles = wrap.querySelectorAll(".abh-shelf-pick:not(.abh-shelf-picks-ghost)");
      var fromAt = parseInt(snap.at, 10);
      var el = (!isNaN(fromAt) && tiles[fromAt]) ? tiles[fromAt] : wrap.querySelector(".abh-shelf-pick.is-picks-now");
      if (el) {
        id = parseInt(el.getAttribute("data-movie-id") || "0", 10) || 0;
        tmdb = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      }
    }
    var snapAt = parseInt(snap.at, 10);
    var picks = pickTiles(shelf);
    var idx = -1;
    if (!isNaN(snapAt) && snapAt >= 0 && picks[snapAt]) {
      var el = picks[snapAt];
      var elId = parseInt(el.getAttribute("data-movie-id") || "0", 10) || 0;
      var elTmdb = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      if ((id && elId === id) || (tmdb && elTmdb === tmdb)) idx = snapAt;
    }
    if (idx < 0) idx = findPickIndex(shelf, id, tmdb);
    if (idx < 0) return false;
    shelf.setAttribute("data-picks-at", String(idx));
    return true;
  }
  function picksSkipSet(shelf) {
    var skip = {};
    (shelf.getAttribute("data-picks-skip") || "").split(",").forEach(function (id) {
      id = String(id || "").trim();
      if (id) skip["p:" + id] = 1;
    });
    (shelf.getAttribute("data-picks-skip-tmdb") || "").split(",").forEach(function (id) {
      id = String(id || "").replace(/\D/g, "");
      if (id) skip["t:" + id] = 1;
    });
    return skip;
  }
  function picksQueuedSkipSet(shelf) {
    var skip = {};
    (shelf.getAttribute("data-picks-skip-queued") || "").split(",").forEach(function (id) {
      id = String(id || "").replace(/\D/g, "");
      if (id) skip["t:" + id] = 1;
    });
    return skip;
  }
  function pickIsSkipped(shelf, el) {
    if (!shelf || !el) return false;
    var skip = picksSkipSet(shelf);
    var id = String(el.getAttribute("data-movie-id") || "").trim();
    var tmdb = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
    return !!(id && skip["p:" + id]) || !!(tmdb && skip["t:" + tmdb]);
  }
  function pickIsQueuedSkip(shelf, el) {
    if (!shelf || !el) return false;
    var skip = picksQueuedSkipSet(shelf);
    var tmdb = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
    return !!(tmdb && skip["t:" + tmdb]);
  }
  function paintPickJournaled(pick, kind) {
    if (!pick) return;
    var actions = pick.querySelector(":scope > .abh-taste-actions") || pick.querySelector(".abh-taste-actions");
    if (!actions) return;
    var setActive = window.abhSetIconActive || function (el, on) {
      if (!el) return;
      el.classList.toggle("abh-icon-btn-active", !!on);
    };
    Array.prototype.forEach.call(actions.querySelectorAll(".abh-icon-btn"), function (el) {
      setActive(el, false);
    });
    var mark = function (sel) {
      var btn = actions.querySelector(sel);
      if (btn) setActive(btn, true);
    };
    if (kind === "love") {
      mark(".abh-heart-watched");
      mark(".abh-mystuff-saw-it, .abh-mystuff-mark-watch[aria-label='Saw it']");
      return;
    }
    if (kind === "watch") {
      mark(".abh-mystuff-saw-it, .abh-mystuff-mark-watch[aria-label='Saw it']");
      return;
    }
    if (kind === "queue") {
      mark(".abh-mystuff-queue");
      return;
    }
    mark(".abh-taste-someday");
  }
  function pruneJournaledPicks(shelf) {
    if (!shelf) return false;
    var skip = picksSkipSet(shelf);
    var queuedSkip = picksQueuedSkipSet(shelf);
    if (!Object.keys(skip).length && !Object.keys(queuedSkip).length) return false;
    var picks = pickTiles(shelf);
    var at = picksSnapCursor(shelf);
    var removed = false;
    picks.forEach(function (el, i) {
      var queued = pickIsQueuedSkip(shelf, el);
      if (!queued && !pickIsSkipped(shelf, el)) return;
      if (!queued && i < at) return;
      if (el.parentNode) el.parentNode.removeChild(el);
      removed = true;
    });
    if (!removed) return false;
    var left = pickTiles(shelf);
    if (left.length && at > left.length - 1) at = left.length - 1;
    if (at < 0) at = 0;
    shelf.setAttribute("data-picks-at", String(at));
    shelf._picksSeen = null;
    return true;
  }
  function skipRemember(shelf, pick) {
    if (!shelf || !pick) return;
    rememberPick(shelf, pick);
    var id = String(pick.getAttribute("data-movie-id") || "").trim();
    var tmdb = String(pick.getAttribute("data-tmdb") || "").replace(/\D/g, "");
    if (id) {
      var posts = (shelf.getAttribute("data-picks-skip") || "").split(",").map(function (s) { return s.trim(); }).filter(Boolean);
      if (posts.indexOf(id) < 0) {
        posts.push(id);
        shelf.setAttribute("data-picks-skip", posts.join(","));
      }
    }
    if (tmdb) {
      var tmdbs = (shelf.getAttribute("data-picks-skip-tmdb") || "").split(",").map(function (s) { return s.replace(/\D/g, ""); }).filter(Boolean);
      if (tmdbs.indexOf(tmdb) < 0) {
        tmdbs.push(tmdb);
        shelf.setAttribute("data-picks-skip-tmdb", tmdbs.join(","));
      }
    }
  }
  function skipRememberQueued(shelf, tmdb) {
    tmdb = String(tmdb || "").replace(/\D/g, "");
    if (!shelf || !tmdb) return;
    var queued = (shelf.getAttribute("data-picks-skip-queued") || "").split(",").map(function (s) { return s.replace(/\D/g, ""); }).filter(Boolean);
    if (queued.indexOf(tmdb) < 0) {
      queued.push(tmdb);
      shelf.setAttribute("data-picks-skip-queued", queued.join(","));
    }
  }
  window.abhPicksDropQueued = function (movieId, tmdb) {
    movieId = String(movieId || "").replace(/\D/g, "");
    tmdb = String(tmdb || "").replace(/\D/g, "");
    if ((!movieId || movieId === "0") && !tmdb) return;
    document.querySelectorAll(".abh-shelf.is-picks").forEach(function (shelf) {
      skipRememberQueued(shelf, tmdb);
      var picks = pickTiles(shelf);
      var dropped = false;
      picks.forEach(function (el) {
        var id = String(el.getAttribute("data-movie-id") || "").replace(/\D/g, "");
        var tm = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
        if ((movieId && movieId !== "0" && id === movieId) || (tmdb && tm === tmdb)) {
          removePickTile(shelf, el);
          dropped = true;
        }
      });
      if (dropped) layoutPicks(shelf);
    });
  };
  function parkJournaledPick(shelf, pick) {
    if (!shelf || !pick) return false;
    skipRemember(shelf, pick);
    var picks = pickTiles(shelf);
    var at = picksSnapCursor(shelf);
    var idx = picks.indexOf(pick);
    if (idx < 0) return false;
    if (idx !== at) {
      removePickTile(shelf, pick);
      return true;
    }
    logPickPass(shelf, pick);
    if (at + 1 < picks.length) {
      shelf.setAttribute("data-picks-at", String(at + 1));
      shelf._picksSeen = null;
      shelf._picksAtEndWrap = false;
      return false;
    }
    removePickTile(shelf, pick);
    return true;
  }
  function removePickTile(shelf, pick) {
    if (!shelf || !pick) return;
    skipRemember(shelf, pick);
    var picks = pickTiles(shelf);
    var at = picksSnapCursor(shelf);
    var idx = picks.indexOf(pick);
    if (pick.parentNode) pick.parentNode.removeChild(pick);
    if (idx >= 0 && idx < at) at -= 1;
    var left = pickTiles(shelf);
    if (left.length && at > left.length - 1) at = left.length - 1;
    if (at < 0) at = 0;
    shelf.setAttribute("data-picks-at", String(at));
    shelf._picksSeen = null;
    shelf._picksAtEndWrap = false;
  }
  function bindPicksHoverLock() {
    if (window.__abhPicksHoverLock) return;
    window.__abhPicksHoverLock = 1;
    document.addEventListener("pointermove", function () {
      var locked = document.querySelectorAll(".abh-shelf.is-picks-hover-lock");
      if (!locked.length) return;
      Array.prototype.forEach.call(locked, function (shelf) {
        shelf.classList.remove("is-picks-hover-lock");
      });
    }, { passive: true });
  }
  function lockPicksHover(shelf) {
    if (!shelf) return;
    bindPicksHoverLock();
    pickTiles(shelf).forEach(function (el) {
      el.classList.remove("is-picks-peek", "is-syn-open");
      var box = el.querySelector(".abh-shelf-box");
      if (box) box.classList.remove("is-shelf-peek");
    });
    var focus = shelf.querySelector(".abh-shelf-pick :focus");
    if (focus && typeof focus.blur === "function") focus.blur();
    shelf.classList.add("is-picks-hover-lock");
  }
  function parkPickAway(el, d) {
    el.classList.remove("is-picks-now", "is-picks-prev", "is-picks-next", "is-picks-far-prev", "is-picks-far-next");
    el.classList.add("is-picks-away", "is-picks-cold");
    el.style.setProperty("--picks-d", String(d == null ? 3 : d));
  }
  function thawPicks(shelf) {
    requestAnimationFrame(function () {
      pickTiles(shelf).forEach(function (el) { el.classList.remove("is-picks-cold"); });
    });
  }
  function preloadNearPicks(shelf) {
    var picks = pickTiles(shelf);
    var at = parseInt(shelf.getAttribute("data-picks-at") || "0", 10);
    if (isNaN(at)) at = 0;
    [-2, -1, 0, 1, 2, 3].forEach(function (off) {
      var el = picks[at + off];
      var img = el && el.querySelector(".abh-shelf-cover img, img");
      if (!img || !img.src) return;
      if (img.loading === "lazy" && Math.abs(off) <= 2) img.loading = "eager";
      if (typeof img.decode === "function") img.decode().catch(function () {});
    });
  }
  function layoutPicks(shelf) {
    if (!shelf || !shelf.classList.contains("is-picks")) return;
    if (shelf._picksLaying) {
      shelf._picksLayAgain = true;
      return;
    }
    shelf._picksLaying = true;
    try {
    bindPicksNav(shelf);
    trimPicksWindow(shelf);
    var picks = pickTiles(shelf);
    var n = picks.length;
    var at = parseInt(shelf.getAttribute("data-picks-at") || "", 10);
    var clamped = false;
    var hasJoin = picksGuest(shelf) && !!shelf.querySelector(".abh-shelf-picks-join");
    var maxAt = hasJoin ? n : Math.max(0, n - 1);
    if (isNaN(at) || at < 0) {
      at = n >= 5 ? 2 : (n >= 3 ? 1 : 0);
      clamped = true;
    }
    if (n && at > maxAt) {
      at = maxAt;
      clamped = true;
    }
    if (clamped) shelf.setAttribute("data-picks-at", String(at));
    var joinNow = hasJoin && at >= n;
    var cursor = joinNow ? n : at;
    var prevI = cursor > 0 ? cursor - 1 : -1;
    var nextI = cursor + 1 < n ? cursor + 1 : -1;
    var prev2I = cursor > 1 ? cursor - 2 : -1;
    var next2I = cursor + 2 < n ? cursor + 2 : -1;
    if ((nextI < 0 || next2I < 0) && n > 1 && !picksGuest(shelf) && recyclePassedPick(shelf)) {
      shelf._picksLayAgain = true;
      return;
    }
    picks.forEach(function (el, i) {
      var isNow = i === cursor;
      var isPrev = i === prevI && i !== cursor;
      var isNext = i === nextI && i !== cursor && i !== prevI;
      var isFarPrev = i === prev2I && !isNow && !isPrev;
      var isFarNext = i === next2I && !isNow && !isNext && !isPrev && !isFarPrev;
      var d = i - cursor;
      if (isFarPrev) d = -2;
      else if (isPrev) d = -1;
      else if (isNext) d = 1;
      else if (isFarNext) d = 2;
      else if (isNow) d = 0;
      else if (d > 3) d = 3;
      else if (d < -3) d = -3;
      if (isPrev && (i - at) > 1) el.classList.add("is-picks-cold");
      el.classList.toggle("is-picks-now", isNow);
      el.classList.toggle("is-picks-prev", isPrev);
      el.classList.toggle("is-picks-next", isNext);
      el.classList.toggle("is-picks-far-prev", isFarPrev);
      el.classList.toggle("is-picks-far-next", isFarNext);
      el.classList.toggle("is-picks-away", !isNow && !isPrev && !isNext && !isFarPrev && !isFarNext);
      el.style.setProperty("--picks-d", String(d));
      var actions = el.querySelector(":scope > .abh-taste-actions");
      if (actions) {
        if (isNow) {
          actions.removeAttribute("inert");
          actions.removeAttribute("aria-hidden");
        } else {
          actions.setAttribute("inert", "");
          actions.setAttribute("aria-hidden", "true");
        }
        Array.prototype.forEach.call(actions.querySelectorAll("button"), function (btn) {
          if (isNow) btn.removeAttribute("tabindex");
          else btn.setAttribute("tabindex", "-1");
        });
      }
    });
    var prevBtn = shelf.querySelector(".abh-shelf-picks-prev");
    var nextBtn = shelf.querySelector(".abh-shelf-picks-clear");
    var peekNext = !!(hasJoin && at === n - 1);
    var peekFar = !!(hasJoin && at === n - 2);
    shelf.classList.toggle("is-join", joinNow);
    shelf.classList.toggle("is-join-peek", peekNext);
    shelf.classList.toggle("is-join-peek-far", peekFar);
    var joinPanel = shelf.querySelector(".abh-shelf-picks-join");
    if (joinPanel) joinPanel.hidden = !(joinNow || peekNext || peekFar);
    if (prevBtn) prevBtn.disabled = joinNow ? false : (n < 2 || at < 1);
    if (nextBtn) nextBtn.disabled = joinNow ? true : (n < 2);
    thawPicks(shelf);
    preloadNearPicks(shelf);
    ensureNextGhost(shelf, nextI < 0 ? "next" : (next2I < 0 ? "far-next" : ""));
    savePicksSnap(shelf);
    if ((n - at < 16 || nextI < 0 || next2I < 0) && !shelf._picksNoMore && !picksGuest(shelf)) {
      appendMorePicks(shelf, nextI < 0 || next2I < 0).then(function (ok) {
        if (ok) return;
        if ((nextI < 0 || next2I < 0) && (shelf._picksMisses || 0) < 2) {
          setTimeout(function () { appendMorePicks(shelf, true); }, 700);
          return;
        }
        if (nextI < 0) {
          shelf._picksNoMore = true;
        }
      });
    }
    } finally {
      shelf._picksLaying = false;
      if (shelf._picksLayAgain) {
        shelf._picksLayAgain = false;
        layoutPicks(shelf);
      } else {
        followPicksBump(shelf);
      }
    }
  }
  function followPicksBump(shelf) {
    if (!shelf) return;
    layoutPicksBump(shelf);
    shelf._picksBumpUntil = performance.now() + 560;
    if (shelf._picksBumpRaf) return;
    function tick(now) {
      layoutPicksBump(shelf);
      if (now < (shelf._picksBumpUntil || 0)) {
        shelf._picksBumpRaf = requestAnimationFrame(tick);
      } else {
        shelf._picksBumpRaf = 0;
      }
    }
    shelf._picksBumpRaf = requestAnimationFrame(tick);
  }
  function layoutPicksBump(shelf) {
    if (!shelf) return;
    var rail = shelf.querySelector(".abh-shelf-home-rail");
    if (!rail) return;
    layoutPicksBumpBottom(shelf, rail);
    layoutPicksBumpTop(shelf, rail);
  }
  function clampPicksBumpLeft(left, w, inner) {
    if (w > inner) w = inner;
    if (left < 0) left = 0;
    if (left + w > inner) left = Math.max(0, inner - w);
    return { left: left, w: w };
  }
  function layoutPicksBumpBottom(shelf, rail) {
    var bump = rail.querySelector(".abh-picks-frame-bump:not(.abh-picks-frame-bump-top)");
    if (!bump) return;
    var actions = shelf.querySelector(".abh-shelf-pick.is-picks-now > .abh-taste-actions");
    var buttons = actions ? actions.querySelectorAll(".abh-icon-btn") : [];
    if (!actions || !buttons.length || getComputedStyle(actions).visibility === "hidden") {
      bump.style.visibility = "hidden";
      return;
    }
    var rr = rail.getBoundingClientRect();
    var icons = actions.querySelectorAll(".abh-library-action-svg");
    var first = (icons[0] || buttons[0]).getBoundingClientRect();
    var last = (icons[icons.length - 1] || buttons[buttons.length - 1]).getBoundingClientRect();
    var cs = getComputedStyle(rail);
    var borderLeft = parseFloat(cs.borderLeftWidth) || 0;
    var borderTop = parseFloat(cs.borderTopWidth) || 0;
    var padY = Math.max(2, Math.round(parseFloat(getComputedStyle(shelf).getPropertyValue("--abh-picks-bump-pad")) || 10));
    var padXParsed = parseFloat(getComputedStyle(shelf).getPropertyValue("--abh-picks-bump-pad-x"));
    var padX = Math.max(padY, Math.round(Number.isFinite(padXParsed) ? padXParsed : padY));
    var pull = Math.max(0, Math.round(parseFloat(getComputedStyle(shelf).getPropertyValue("--abh-picks-pair-pull")) || 0));
    var btnR = Math.max(6, Math.round(Math.min(first.width, first.height) / 2));
    var w = Math.max(48, Math.round(last.right - first.left + padX * 2 + pull * 2));
    var top = rr.bottom - 2;
    var h = Math.max(16, Math.round(last.bottom - top + padY));
    var left = first.left - padX - pull - rr.left - borderLeft;
    var borderRight = parseFloat(cs.borderRightWidth) || 0;
    var inner = Math.max(48, Math.round(rr.width - borderLeft - borderRight));
    var clamped = clampPicksBumpLeft(left, w, inner);
    left = clamped.left;
    w = clamped.w;
    bump.style.visibility = "visible";
    bump.style.left = left + "px";
    bump.style.top = (top - rr.top - borderTop) + "px";
    bump.style.margin = "0";
    bump.style.width = w + "px";
    bump.style.height = h + "px";
    bump.setAttribute("viewBox", "0 0 " + w + " " + h);
    bump.setAttribute("width", String(w));
    bump.setAttribute("height", String(h));
    var x0 = 0.5, x1 = w - 0.5, y0 = 0.5, y1 = h - 0.5;
    var r = Math.min(btnR + padX, Math.max(0, y1 - y0), (x1 - x0) / 2);
    var path = bump.querySelector("path");
    if (path) {
      path.setAttribute("d", "M " + x0 + " " + y0 + " V " + (y1 - r) + " A " + r + " " + r + " 0 0 0 " + (x0 + r) + " " + y1 + " H " + (x1 - r) + " A " + r + " " + r + " 0 0 0 " + x1 + " " + (y1 - r) + " V " + y0);
    }
    var gap = bump.querySelector(".abh-picks-frame-bump-gap");
    if (gap) {
      gap.setAttribute("x", "1");
      gap.setAttribute("y", "0");
      gap.setAttribute("width", String(Math.max(0, w - 2)));
      gap.setAttribute("height", "3");
      gap.setAttribute("fill", cs.backgroundColor || "#1b2a34");
    }
  }
  function layoutPicksBumpTop(shelf, rail) {
    var bump = rail.querySelector(".abh-picks-frame-bump-top");
    if (!bump) return;
    var box = shelf.querySelector(".abh-shelf-pick.is-picks-now > .abh-shelf-box");
    if (!box) {
      bump.style.visibility = "hidden";
      rail.style.setProperty("--abh-picks-notch-x", "0px");
      rail.style.setProperty("--abh-picks-notch-w", "0px");
      return;
    }
    var rr = rail.getBoundingClientRect();
    var br = box.getBoundingClientRect();
    var because = shelf.querySelector(".abh-shelf-pick.is-picks-now > .abh-taste-because");
    var becauseR = because ? because.getBoundingClientRect() : null;
    var topEdge = br.top;
    if (becauseR && becauseR.height > 0 && becauseR.top < topEdge) {
      topEdge = becauseR.top;
    }
    if (br.top >= rr.top - 0.5 && !(becauseR && becauseR.top < rr.top - 0.5)) {
      bump.style.visibility = "hidden";
      rail.style.setProperty("--abh-picks-notch-x", "0px");
      rail.style.setProperty("--abh-picks-notch-w", "0px");
      return;
    }
    var cs = getComputedStyle(rail);
    var borderLeft = parseFloat(cs.borderLeftWidth) || 0;
    var borderTop = parseFloat(cs.borderTopWidth) || 0;
    var borderRight = parseFloat(cs.borderRightWidth) || 0;
    var pad = 8;
    var air = 10;
    var w = Math.max(48, Math.round(br.width + pad * 2));
    if (becauseR && becauseR.width > 0) {
      w = Math.max(w, Math.round(becauseR.width + pad * 2));
    }
    var h = Math.max(16, Math.round(rr.top - topEdge + air));
    var left = br.left - pad - rr.left - borderLeft;
    var inner = Math.max(48, Math.round(rr.width - borderLeft - borderRight));
    var clamped = clampPicksBumpLeft(left, w, inner);
    left = clamped.left;
    w = clamped.w;
    bump.style.visibility = "visible";
    bump.style.left = left + "px";
    bump.style.top = (-h + 1) + "px";
    bump.style.bottom = "auto";
    bump.style.margin = "0";
    bump.style.width = w + "px";
    bump.style.height = h + "px";
    bump.setAttribute("viewBox", "0 0 " + w + " " + h);
    bump.setAttribute("width", String(w));
    bump.setAttribute("height", String(h));
    var x0 = 0.5, x1 = w - 0.5, y0 = 0.5, y1 = h - 0.5;
    var r = Math.min(12, Math.max(0, y1 - y0 - 2), (x1 - x0) / 2);
    var path = bump.querySelector("path");
    if (path) {
      path.setAttribute("fill", "none");
      path.setAttribute("d", "M " + x0 + " " + y1 + " V " + (y0 + r) + " A " + r + " " + r + " 0 0 1 " + (x0 + r) + " " + y0 + " H " + (x1 - r) + " A " + r + " " + r + " 0 0 1 " + x1 + " " + (y0 + r) + " V " + y1);
    }
    var gap = bump.querySelector(".abh-picks-frame-bump-gap");
    if (gap) {
      gap.setAttribute("width", "0");
      gap.setAttribute("height", "0");
    }
    rail.style.setProperty("--abh-picks-notch-x", left + "px");
    rail.style.setProperty("--abh-picks-notch-w", w + "px");
  }
  function ensureNextGhost(shelf, slot) {
    var row = shelf.querySelector(".abh-shelf-row");
    if (!row) return;
    var ghost = row.querySelector(".abh-shelf-picks-ghost");
    if (!ghost) {
      ghost = document.createElement("div");
      ghost.className = "abh-shelf-pick abh-shelf-picks-ghost";
      ghost.setAttribute("aria-hidden", "true");
      row.appendChild(ghost);
    } else if (ghost.nextSibling) {
      row.appendChild(ghost);
    }
    ghost.classList.toggle("is-picks-next", slot === "next");
    ghost.classList.toggle("is-picks-far-next", slot === "far-next");
    ghost.classList.toggle("is-picks-away", !slot);
  }
  function bindPicksNav(shelf) {
    if (!shelf || shelf._picksNav) return;
    shelf._picksNav = true;
    if (!shelf.hasAttribute("tabindex")) shelf.setAttribute("tabindex", "-1");
    shelf.addEventListener("keydown", function (e) {
      if (e.key === "ArrowRight") { e.preventDefault(); stepPicks(shelf, 1); }
      if (e.key === "ArrowLeft") { e.preventDefault(); stepPicks(shelf, -1); }
    });
    var stage = shelf.querySelector(".abh-shelf-picks-block") || shelf;
    shelf.addEventListener("transitionend", function (e) {
      if (!e.target || !e.target.classList || !e.target.classList.contains("abh-shelf-pick")) return;
      if (e.propertyName && e.propertyName !== "transform") return;
      layoutPicksBump(shelf);
    });
    var panX = 0;
    var panY = 0;
    var panLastX = 0;
    var panOn = false;
    var panLock = "";
    var panId = 0;
    var panStepped = false;
    var lastStepAt = 0;
    function picksPanControl(el) {
      if (!el || !el.closest) return false;
      if (el.closest(".abh-taste-trailer, .abh-taste-listing-cue")) return false;
      return !!el.closest("input, textarea, select, .abh-icon-btn, .abh-picks-reject, .abh-taste-avail, .abh-shelf-picks-prev, .abh-shelf-picks-clear, .abh-shelf-picks-join-cta");
    }
    function touchPoint(e) {
      var t = (e.touches && e.touches[0]) || (e.changedTouches && e.changedTouches[0]);
      if (!t) return null;
      return { x: t.clientX, y: t.clientY, id: t.identifier };
    }
    function beginPicksPan(x, y, id, target) {
      if (picksPanControl(target)) {
        panOn = false;
        panLock = "";
        return false;
      }
      if (panOn) return true;
      panX = x;
      panY = y;
      panLastX = x;
      panOn = true;
      panLock = "";
      panId = id;
      panStepped = false;
      return true;
    }
    function movePicksPan(x, y, e) {
      if (!panOn) return;
      panLastX = x;
      var dx = x - panX;
      var dy = y - panY;
      if (!panLock) {
        if (Math.abs(dx) < 8 && Math.abs(dy) < 8) return;
        panLock = Math.abs(dx) > Math.abs(dy) ? "x" : "y";
        if (panLock === "x" && e && e.pointerId != null) {
          try { stage.setPointerCapture(e.pointerId); } catch (err) {}
        }
      }
      if (panLock === "x" && e && e.cancelable) e.preventDefault();
    }
    function finishPicksPan(x) {
      if (!panOn) return;
      var went = panLock === "x";
      var dx = x - panX;
      panOn = false;
      panLock = "";
      try {
        if (panId && stage.releasePointerCapture) stage.releasePointerCapture(panId);
      } catch (err) {}
      panId = 0;
      if (!went || Math.abs(dx) < 36) return;
      var now = Date.now();
      if (now - lastStepAt < 350) return;
      lastStepAt = now;
      panStepped = true;
      stepPicks(shelf, dx < 0 ? 1 : -1);
    }
    stage.addEventListener("pointerdown", function (e) {
      if (e.pointerType === "mouse" && e.button !== 0) return;
      beginPicksPan(e.clientX, e.clientY, e.pointerId, e.target);
    });
    stage.addEventListener("pointermove", function (e) {
      movePicksPan(e.clientX, e.clientY, e);
    }, { passive: false });
    stage.addEventListener("pointerup", function (e) { finishPicksPan(e.clientX); });
    stage.addEventListener("pointercancel", function (e) {
      if (panLock === "x") finishPicksPan(e.clientX != null ? e.clientX : panLastX);
      else {
        panOn = false;
        panLock = "";
        panId = 0;
      }
    });
    stage.addEventListener("touchstart", function (e) {
      var p = touchPoint(e);
      if (!p) return;
      beginPicksPan(p.x, p.y, p.id, e.target);
    }, { passive: true });
    stage.addEventListener("touchmove", function (e) {
      var p = touchPoint(e);
      if (!p) return;
      movePicksPan(p.x, p.y, e);
    }, { passive: false });
    stage.addEventListener("touchend", function (e) {
      var p = touchPoint(e);
      finishPicksPan(p ? p.x : panLastX);
    });
    stage.addEventListener("touchcancel", function (e) {
      var p = touchPoint(e);
      if (panLock === "x") finishPicksPan(p ? p.x : panLastX);
      else {
        panOn = false;
        panLock = "";
        panId = 0;
      }
    });
    stage.addEventListener("click", function (e) {
      if (!panStepped) return;
      e.preventDefault();
      e.stopPropagation();
      panStepped = false;
    }, true);
    var acc = 0;
    stage.addEventListener("wheel", function (e) {
      var dx = e.deltaX;
      var dy = e.deltaY;
      if (e.deltaMode === 1) { dx *= 16; dy *= 16; }
      if (Math.abs(dx) < 6 && Math.abs(dx) <= Math.abs(dy)) return;
      e.preventDefault();
      acc += dx;
      if (Math.abs(acc) < 36) return;
      var dir = acc > 0 ? 1 : -1;
      acc = 0;
      stepPicks(shelf, dir);
    }, { passive: false });
  }
  function pickKeepIds(shelf) {
    var ids = [];
    pickTiles(shelf).forEach(function (el) {
      var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
      if (id > 0) ids.push(id);
    });
    return ids;
  }
  function pickSkipIds(shelf) {
    var seen = pickSeen(shelf);
    var skip = picksSkipSet(shelf);
    var ids = [];
    var have = Object.create(null);
    function add(id) {
      var key = String(id);
      if (!key || have[key]) return;
      have[key] = 1;
      ids.push(id);
    }
    Object.keys(seen).forEach(function (k) {
      if (k.charAt(0) === "t") add(k);
      else {
        var id = parseInt(k, 10);
        if (id > 0) add(id);
      }
    });
    Object.keys(skip).forEach(function (k) {
      if (k.indexOf("t:") === 0) {
        var tmdb = k.slice(2);
        if (tmdb) add("t" + tmdb);
      } else if (k.indexOf("p:") === 0) {
        var id = parseInt(k.slice(2), 10);
        if (id > 0) add(id);
      }
    });
    return ids.length ? ids : pickKeepIds(shelf);
  }
  function pickSeen(shelf) {
    if (!shelf._picksSeen) {
      shelf._picksSeen = Object.create(null);
      pickTiles(shelf).forEach(function (el) { rememberPick(shelf, el); });
    }
    return shelf._picksSeen;
  }
  function rememberPick(shelf, el) {
    var seen = pickSeen(shelf);
    var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
    var tmdb = el.getAttribute("data-tmdb") || "";
    if (id > 0) seen[id] = 1;
    if (tmdb) seen["t" + tmdb] = 1;
  }
  function pickAlreadyQueued(shelf, el) {
    var seen = pickSeen(shelf);
    var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
    var tmdb = el.getAttribute("data-tmdb") || "";
    return (id > 0 && seen[id]) || (tmdb && seen["t" + tmdb]);
  }
  function appendPickEl(row, el, shelf) {
    if (!el || pickAlreadyQueued(shelf, el) || pickIsSkipped(shelf, el)) return false;
    rememberPick(shelf, el);
    parkPickAway(el, 3);
    var ghost = row.querySelector(".abh-shelf-picks-ghost");
    if (ghost) row.insertBefore(el, ghost);
    else row.appendChild(el);
    return true;
  }
  function parseAjaxJson(res) {
    return res.text().then(function (text) {
      if (!text) return null;
      var at = text.indexOf("{");
      if (at < 0) return null;
      try { return JSON.parse(text.slice(at)); } catch (err) { return null; }
    });
  }
  function pickHtmlNodes(html) {
    var wrap = document.createElement("template");
    wrap.innerHTML = html || "";
    var found = wrap.content.querySelectorAll(".abh-shelf-pick");
    if (found.length) return found;
    wrap = document.createElement("div");
    wrap.innerHTML = html || "";
    return wrap.querySelectorAll(".abh-shelf-pick");
  }
  function appendMorePicks(shelf, showFill) {
    if (!shelf) return Promise.resolve(false);
    var waiting = function () {
      if (!showFill) return false;
      var real = ".abh-shelf-pick:not(.abh-shelf-picks-ghost)";
      return !shelf.querySelector(real + ".is-picks-next") || !shelf.querySelector(real + ".is-picks-far-next");
    };
    if (shelf._picksMore) {
      if (waiting() && !shelf._picksUrgent && shelf._picksCtrl) {
        try { shelf._picksCtrl.abort(); } catch (err) {}
        shelf._picksMore = null;
        shelf._picksCtrl = null;
      } else {
        if (waiting()) shelf.classList.add("is-filling");
        return shelf._picksMore;
      }
    }
    var row = shelf.querySelector(".abh-shelf-row");
    var ajax = shelf.getAttribute("data-ajax") || "/wp-admin/admin-ajax.php";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!row || !nonce) return Promise.resolve(false);
    var more = new URLSearchParams();
    more.set("action", "abh_shelf_picks_more");
    more.set("nonce", nonce);
    more.set("_ajax_nonce", nonce);
    more.set("append", "1");
    more.set("keep", pickSkipIds(shelf).join(","));
    putPicksCursor(more, shelf);
    var hole = waiting();
    shelf._picksUrgent = hole;
    if (hole) {
      more.set("urgent", "1");
      shelf.classList.add("is-filling");
    }
    var ctrl = typeof AbortController === "function" ? new AbortController() : null;
    var timer = null;
    if (ctrl) {
      shelf._picksCtrl = ctrl;
      timer = setTimeout(function () { try { ctrl.abort(); } catch (err) {} }, hole ? 4000 : 20000);
    }
    var opts = {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: more.toString()
    };
    if (ctrl) opts.signal = ctrl.signal;
    shelf._picksMoreAt = Date.now();
    var gen = (shelf._picksGen = (shelf._picksGen || 0) + 1);
    shelf._picksMore = fetch(ajax, opts).then(parseAjaxJson).then(function (next) {
      if (timer) clearTimeout(timer);
      if (shelf._picksGen !== gen) return false;
      if (shelf._picksCtrl === ctrl) shelf._picksCtrl = null;
      shelf._picksMore = null;
      shelf._picksUrgent = false;
      shelf.classList.remove("is-filling");
      var html = next && next.success && next.data ? next.data.html : "";
      var added = 0;
      var frag = document.createDocumentFragment();
      Array.prototype.forEach.call(pickHtmlNodes(html), function (el) {
        if (el.classList.contains("abh-shelf-picks-ghost") || pickAlreadyQueued(shelf, el) || pickIsSkipped(shelf, el)) return;
        rememberPick(shelf, el);
        parkPickAway(el, 3);
        frag.appendChild(el);
        added += 1;
      });
      if (added) {
        var atNow = parseInt(shelf.getAttribute("data-picks-at") || "0", 10);
        if (isNaN(atNow)) atNow = 0;
        var extras = pickTiles(shelf);
        for (var i = extras.length - 1; i > atNow; i--) {
          if (extras[i].getAttribute("data-picks-reuse")) extras[i].parentNode.removeChild(extras[i]);
        }
        var ghost = row.querySelector(".abh-shelf-picks-ghost");
        if (ghost) row.insertBefore(frag, ghost);
        else row.appendChild(frag);
        shelf._picksMisses = 0;
        shelf._picksNoMore = false;
        layoutPicks(shelf);
        return true;
      }
      shelf._picksMisses = (shelf._picksMisses || 0) + 1;
      return false;
    }).catch(function () {
      if (timer) clearTimeout(timer);
      if (shelf._picksGen !== gen) return false;
      if (shelf._picksCtrl === ctrl) shelf._picksCtrl = null;
      shelf._picksMore = null;
      shelf._picksUrgent = false;
      shelf.classList.remove("is-filling");
      shelf._picksMisses = (shelf._picksMisses || 0) + 1;
      return false;
    });
    return shelf._picksMore;
  }
  function pickIsReuse(el) {
    return !!(el && el.getAttribute("data-picks-reuse"));
  }
  function logPickSignal(shelf, el, kind) {
    if (!shelf || !el) return;
    if (kind !== "click" && pickIsReuse(el)) return;
    var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
    if (id < 1) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    var body = new URLSearchParams();
    body.set("action", "abh_taste_log");
    body.set("nonce", nonce);
    body.set("kind", kind);
    body.set("movie_id", String(id));
    body.set("tmdb", el.getAttribute("data-tmdb") || "");
    if (kind === "click" && navigator.sendBeacon) {
      try {
        if (navigator.sendBeacon(ajax, body)) return;
      } catch (err) {}
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).catch(function () {});
  }
  function logPickClick(shelf, el) {
    logPickSignal(shelf, el, "click");
  }
  function logPickPass(shelf, el) {
    if (!shelf || !el || pickIsReuse(el)) return;
    var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
    if (id < 1) return;
    if (!shelf._picksPassed) shelf._picksPassed = Object.create(null);
    shelf._picksPassed[id] = 1;
    logPickSignal(shelf, el, "pass");
  }
  function logPickRevisit(shelf, el) {
    if (!shelf || !el || pickIsReuse(el)) return;
    var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
    if (id < 1 || !shelf._picksPassed || !shelf._picksPassed[id]) return;
    if (!shelf._picksRevisited) shelf._picksRevisited = Object.create(null);
    if (shelf._picksRevisited[id]) return;
    shelf._picksRevisited[id] = 1;
    logPickSignal(shelf, el, "revisit");
  }
  function recyclePassedPick(shelf) {
    if (!shelf || picksGuest(shelf)) return false;
    var row = shelf.querySelector(".abh-shelf-row");
    var picks = pickTiles(shelf);
    var n = picks.length;
    var at = parseInt(shelf.getAttribute("data-picks-at") || "0", 10);
    if (!row || !n || isNaN(at)) return false;
    var lastId = shelf._picksReuseLast || 0;
    var blocked = Object.create(null);
    function blockEl(el) {
      if (!el) return;
      var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
      var tmdb = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      var box = el.querySelector(".abh-shelf-box");
      var label = box ? String(box.getAttribute("aria-label") || "") : "";
      if (id > 0) blocked["id:" + id] = 1;
      if (tmdb) blocked["t:" + tmdb] = 1;
      if (label) blocked["l:" + label] = 1;
    }
    function isBlocked(el) {
      var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
      var tmdb = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      var box = el.querySelector(".abh-shelf-box");
      var label = box ? String(box.getAttribute("aria-label") || "") : "";
      return !!(id > 0 && blocked["id:" + id]) || !!(tmdb && blocked["t:" + tmdb]) || !!(label && blocked["l:" + label]);
    }
    [-2, -1, 0, 1].forEach(function (off) {
      var i = at + off;
      if (i >= 0 && i < n) blockEl(picks[i]);
    });
    var pool = [];
    var unpassed = [];
    picks.forEach(function (el) {
      if (pickIsReuse(el) || pickIsSkipped(shelf, el) || pickIsQueuedSkip(shelf, el) || isBlocked(el)) return;
      var id = parseInt(el.getAttribute("data-movie-id") || "0", 10);
      if (id < 1) return;
      pool.push(el);
      if (!(shelf._picksPassed && shelf._picksPassed[id])) unpassed.push(el);
    });
    if (unpassed.length) pool = unpassed;
    if (!pool.length) return false;
    var prefer = pool.filter(function (el) {
      return parseInt(el.getAttribute("data-movie-id") || "0", 10) !== lastId;
    });
    if (prefer.length) pool = prefer;
    var src = pool[Math.floor(Math.random() * pool.length)];
    var copy = src.cloneNode(true);
    copy.setAttribute("data-picks-reuse", "1");
    copy.classList.remove("is-picks-now", "is-picks-prev", "is-picks-next", "is-picks-far-prev", "is-picks-far-next", "is-picks-peek", "is-syn-open");
    copy.querySelectorAll("button[disabled]").forEach(function (btn) {
      btn.disabled = false;
      btn.removeAttribute("disabled");
    });
    parkPickAway(copy, 3);
    var ghost = row.querySelector(".abh-shelf-picks-ghost");
    if (ghost) row.insertBefore(copy, ghost);
    else row.appendChild(copy);
    shelf._picksReuseLast = parseInt(copy.getAttribute("data-movie-id") || "0", 10);
    return true;
  }
  function stepPicks(shelf, dir) {
    if (!shelf) return Promise.resolve();
    var picks = pickTiles(shelf);
    var n = picks.length;
    if (!n) return Promise.resolve();
    var guest = picksGuest(shelf);
    if (shelf._picksStepLock && !guest) return Promise.resolve();
    shelf._picksStepLock = true;
    setTimeout(function () { shelf._picksStepLock = false; }, 500);
    lockPicksHover(shelf);
    var at = parseInt(shelf.getAttribute("data-picks-at") || "0", 10);
    if (isNaN(at)) at = 0;
    if (guest) {
      var maxAt = n;
      if (dir < 0) {
        if (at < 1) {
          layoutPicks(shelf);
          return Promise.resolve();
        }
        var backAt = Math.max(0, at + dir);
        logPickRevisit(shelf, picks[backAt]);
        shelf.setAttribute("data-picks-at", String(backAt));
        layoutPicks(shelf);
        return Promise.resolve();
      }
      if (at >= maxAt) {
        layoutPicks(shelf);
        return Promise.resolve();
      }
      logPickPass(shelf, picks[at]);
      shelf.setAttribute("data-picks-at", String(Math.min(maxAt, at + dir)));
      layoutPicks(shelf);
      return Promise.resolve();
    }
    if (dir < 0) {
      if (at < 1) {
        layoutPicks(shelf);
        return Promise.resolve();
      }
      var backAt = Math.max(0, at + dir);
      logPickRevisit(shelf, picks[backAt]);
      shelf._picksAtEndWrap = false;
      shelf.setAttribute("data-picks-at", String(backAt));
      layoutPicks(shelf);
      savePicksSnap(shelf, true);
      return Promise.resolve();
    }
    shelf._picksAtEndWrap = false;
    logPickPass(shelf, picks[at]);
    if (n - at < 16) appendMorePicks(shelf);
    if (at + 1 < n) {
      shelf.setAttribute("data-picks-at", String(Math.min(n - 1, at + dir)));
      layoutPicks(shelf);
      savePicksSnap(shelf, true);
      return Promise.resolve();
    }
    if (recyclePassedPick(shelf)) {
      shelf.setAttribute("data-picks-at", String(at + 1));
      layoutPicks(shelf);
      savePicksSnap(shelf, true);
      appendMorePicks(shelf);
      return Promise.resolve();
    }
    shelf._picksMisses = 0;
    return appendMorePicks(shelf, true).then(function () {
      var n2 = pickTiles(shelf).length;
      if (at + 1 < n2) {
        shelf.setAttribute("data-picks-at", String(at + 1));
        layoutPicks(shelf);
        savePicksSnap(shelf, true);
        return true;
      }
      layoutPicks(shelf);
      savePicksSnap(shelf, true);
      return false;
    });
  }
  window.abhLayoutPicks = layoutPicks;
  function unskipPick(shelf, movieId, tmdb) {
    if (!shelf) return;
    movieId = String(movieId || "").replace(/\D/g, "");
    tmdb = String(tmdb || "").replace(/\D/g, "");
    if (movieId && movieId !== "0") {
      var posts = (shelf.getAttribute("data-picks-skip") || "").split(",").map(function (s) { return s.trim(); }).filter(function (id) {
        return id && id !== movieId;
      });
      if (posts.length) shelf.setAttribute("data-picks-skip", posts.join(","));
      else shelf.removeAttribute("data-picks-skip");
    }
    if (tmdb) {
      var tmdbs = (shelf.getAttribute("data-picks-skip-tmdb") || "").split(",").map(function (s) { return s.replace(/\D/g, ""); }).filter(function (id) {
        return id && id !== tmdb;
      });
      if (tmdbs.length) shelf.setAttribute("data-picks-skip-tmdb", tmdbs.join(","));
      else shelf.removeAttribute("data-picks-skip-tmdb");
      var queued = (shelf.getAttribute("data-picks-skip-queued") || "").split(",").map(function (s) { return s.replace(/\D/g, ""); }).filter(function (id) {
        return id && id !== tmdb;
      });
      if (queued.length) shelf.setAttribute("data-picks-skip-queued", queued.join(","));
      else shelf.removeAttribute("data-picks-skip-queued");
    }
  }
  /**
   * Put a restored Pick at the carousel front on every open Picks shelf
   * (home + modal), and pin the session snap so a later boot lands on it.
   */
  window.abhHomePicksBringFront = function (payload) {
    if (!payload || !payload.html) return;
    var movieId = String(payload.movie_id || "").replace(/\D/g, "");
    var tmdb = String(payload.tmdb || "").replace(/\D/g, "");
    if ((!movieId || movieId === "0") && !tmdb) return;
    var wantAt = parseInt(payload.cursor, 10);
    var shelves = document.querySelectorAll(".abh-shelf.is-picks");
    var lastAt = isNaN(wantAt) ? 0 : wantAt;
    Array.prototype.forEach.call(shelves, function (shelf) {
      unskipPick(shelf, movieId, tmdb);
      var host = shelf.querySelector(".abh-shelf-row");
      if (!host) return;
      var existing = null;
      var idx = findPickIndex(shelf, movieId, tmdb);
      var picks = pickTiles(shelf);
      if (idx >= 0) existing = picks[idx];
      var at = isNaN(wantAt) ? picksSnapCursor(shelf) : wantAt;
      if (at < 0) at = 0;
      var el = existing;
      if (!el) {
        var wrap = document.createElement("template");
        wrap.innerHTML = payload.html;
        el = wrap.content.querySelector(".abh-shelf-pick");
        if (!el) return;
      } else if (el.parentNode) {
        el.parentNode.removeChild(el);
        picks = pickTiles(shelf);
      }
      if (at > picks.length) at = picks.length;
      if (at < picks.length) host.insertBefore(el, picks[at]);
      else {
        var ghost = host.querySelector(".abh-shelf-picks-ghost");
        if (ghost) host.insertBefore(el, ghost);
        else host.appendChild(el);
      }
      shelf.setAttribute("data-picks-at", String(at));
      shelf._picksSeen = null;
      shelf._picksAtEndWrap = false;
      hidePicksJoin(shelf);
      layoutPicks(shelf);
      lastAt = at;
      writePicksSnap(shelf, true);
    });
    try {
      sessionStorage.setItem(picksSnapKey, JSON.stringify({
        at: lastAt,
        movieId: parseInt(movieId, 10) || 0,
        tmdb: tmdb,
        t: Date.now()
      }));
    } catch (err) {}
  };
  function clearPickUndo(shelf) {
    if (!shelf) return;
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
  function fillPicks(shelf, hideIds) {
    var row = shelf.querySelector(".abh-shelf-row");
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!row || !ajax || !nonce) return Promise.resolve();
    clearPickUndo(shelf);
    clearPicksSnap();
    row.innerHTML = '<span class="abh-shelf-skel is-picks-now" aria-hidden="true"></span>';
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
        shelf._picksSeen = null;
        var added = pickTiles(shelf).length;
        shelf.setAttribute("data-picks-at", added >= 5 ? "2" : (added >= 3 ? "1" : "0"));
        layoutPicks(shelf);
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
    if (typeof window.abhNoteLibraryCounts === "function") {
      window.abhNoteLibraryCounts(counts);
    }
  }
  document.addEventListener("click", function (e) {
    var yank = e.target.closest(".abh-shelf.is-picks .abh-picks-reject");
    if (!yank) return;
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
    if (yank.disabled) return;
    var shelf = yank.closest(".abh-shelf");
    var pick = yank.closest(".abh-shelf-pick");
    if (!shelf || !pick) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    var movieId = pick.getAttribute("data-movie-id") || "";
    var tmdb = pick.getAttribute("data-tmdb") || yank.getAttribute("data-tmdb") || "";
    if (!ajax || !nonce) return;
    yank.disabled = true;
    var body = new URLSearchParams();
    body.set("action", "abh_picks_reject");
    body.set("nonce", nonce);
    body.set("movie_id", movieId);
    body.set("tmdb", tmdb);
    body.set("reason", yank.getAttribute("data-reason") || "");
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (!data || !data.success) {
        yank.disabled = false;
        return;
      }
      rememberPick(shelf, pick);
      var hold = pick.parentNode;
      removePickTile(shelf, pick);
      layoutPicks(shelf);
      writePicksSnap(shelf, true, movieId);
      if (hold && !hold.querySelector(".abh-shelf-pick:not(.abh-shelf-picks-ghost)")) {
        fillPicks(shelf);
      }
    }).catch(function () { yank.disabled = false; });
  }, true);
  document.addEventListener("click", function (e) {
    if (e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var peekJoin = e.target.closest(".abh-shelf.is-picks.is-join-peek .abh-shelf-picks-join, .abh-shelf.is-picks.is-join-peek-far .abh-shelf-picks-join");
    if (peekJoin) {
      var joinShelf = peekJoin.closest(".abh-shelf");
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      stepPicks(joinShelf, joinShelf.classList.contains("is-join-peek-far") ? 2 : 1);
      return;
    }
    var neighbor = e.target.closest(".abh-shelf.is-picks .abh-shelf-pick.is-picks-next, .abh-shelf.is-picks .abh-shelf-pick.is-picks-prev, .abh-shelf.is-picks .abh-shelf-pick.is-picks-far-next, .abh-shelf.is-picks .abh-shelf-pick.is-picks-far-prev");
    if (!neighbor) return;
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
    var dir = 1;
    if (neighbor.classList.contains("is-picks-prev")) dir = -1;
    else if (neighbor.classList.contains("is-picks-far-prev")) dir = -2;
    else if (neighbor.classList.contains("is-picks-far-next")) dir = 2;
    stepPicks(neighbor.closest(".abh-shelf"), dir);
  }, true);
  document.addEventListener("click", function (e) {
    var through = e.target.closest(".abh-shelf.is-picks .abh-shelf-pick.is-picks-now a.abh-shelf-cover-link, .abh-shelf.is-picks .abh-shelf-pick.is-picks-now a.abh-taste-name, .abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-taste-listing-cue, .abh-shelf.is-picks .abh-shelf-pick.is-picks-now a.abh-taste-avail");
    if (through) {
      var shelf = through.closest(".abh-shelf");
      var pick = through.closest(".abh-shelf-pick");
      savePicksSnap(shelf, true);
      logPickClick(shelf, pick);
    }
    var joinBack = e.target.closest(".abh-shelf.is-join .abh-shelf-picks-join-back");
    if (joinBack) {
      e.preventDefault();
      e.stopPropagation();
      var backShelf = joinBack.closest(".abh-shelf");
      hidePicksJoin(backShelf);
      layoutPicks(backShelf);
      return;
    }
    var prev = e.target.closest(".abh-shelf.is-picks .abh-shelf-picks-prev");
    if (prev) {
      e.preventDefault();
      e.stopPropagation();
      if (prev.disabled) return;
      stepPicks(prev.closest(".abh-shelf"), -1);
      return;
    }
    var clear = e.target.closest(".abh-shelf.is-picks .abh-shelf-picks-clear");
    if (clear) {
      e.preventDefault();
      e.stopPropagation();
      if (clear.disabled) return;
      var shelf = clear.closest(".abh-shelf");
      if (!shelf) return;
      clear.disabled = true;
      stepPicks(shelf, 1).then(function () { clear.disabled = false; });
      return;
    }
    var btn = e.target.closest(".abh-shelf.is-picks .abh-taste-someday, .abh-shelf.is-picks .abh-mystuff-queue, .abh-shelf.is-picks .abh-mystuff-mark-watch, .abh-shelf.is-picks .abh-heart-watched");
    if (!btn) return;
    if (btn.classList.contains("abh-login-gate") || (btn.closest && btn.closest(".abh-login-gate"))) return;
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
    if (btn.disabled) return;
    var shelf = btn.closest(".abh-shelf");
    var pick = btn.closest(".abh-shelf-pick");
    if (!shelf) return;
    if (!pick || !pick.classList.contains("is-picks-now")) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    var tmdb = btn.getAttribute("data-tmdb") || (pick && pick.getAttribute("data-tmdb")) || "";
    if (!ajax || !nonce) return;
    var queued = btn.classList.contains("abh-shelf-add-nextup");
    var toQueue = btn.classList.contains("abh-mystuff-queue");
    var kind = btn.classList.contains("abh-heart-watched") ? "love" : (btn.classList.contains("abh-mystuff-mark-watch") ? "watch" : (toQueue ? "queue" : "someday"));
    var row = pick ? pick.parentNode : null;
    var index = pick && row ? [].indexOf.call(row.children, pick) : 0;
    var movieId = pick ? pick.getAttribute("data-movie-id") || "" : "";
    var holdHtml = pick ? pick.outerHTML : "";
    var holdAt = picksSnapCursor(shelf);
    function nextUpLooksFull() {
      var modal = document.getElementById("abh-nextup-modal");
      var dock = document.getElementById("abh-nextup-dock");
      var limit = parseInt((dock && dock.getAttribute("data-slots")) || "4", 10) || 4;
      var n = modal ? modal.querySelectorAll(".abh-shelf-box").length : 0;
      if (!n && dock) n = dock.querySelectorAll(".abh-nextup-dock-posters img").length;
      return n >= limit;
    }
    function copyPickToNextUpModal(from) {
      var box = from && from.querySelector(".abh-shelf-box");
      var modal = document.getElementById("abh-nextup-modal");
      if (!box || !modal) return null;
      var host = modal.querySelector(".abh-shelf-row");
      if (!host) {
        var shelfHost = modal.querySelector(".abh-shelf");
        var stageRoot = modal.querySelector(".abh-nextup-modal-stage");
        if (!shelfHost && stageRoot) {
          shelfHost = document.createElement("div");
          shelfHost.className = "abh-shelf is-modal is-sortable";
          shelfHost.setAttribute("data-ajax", ajax || (window.abhLibraryAjax || "/wp-admin/admin-ajax.php"));
          shelfHost.setAttribute("data-nonce", nonce || (window.abhLibraryNonce || ""));
          stageRoot.textContent = "";
          stageRoot.appendChild(shelfHost);
        }
        if (!shelfHost) return null;
        var empty = shelfHost.querySelector(".abh-shelf-empty, .abh-nextup-empty");
        var stage = document.createElement("div");
        stage.className = "abh-shelf-stage";
        host = document.createElement("div");
        host.className = "abh-shelf-row";
        stage.appendChild(host);
        if (empty && empty.parentNode) empty.parentNode.replaceChild(stage, empty);
        else {
          shelfHost.querySelectorAll(".abh-shelf-empty, .abh-nextup-empty").forEach(function (el) { el.remove(); });
          shelfHost.appendChild(stage);
        }
        shelfHost.classList.add("is-sortable");
      } else {
        shelfHost = host.closest(".abh-shelf");
        if (shelfHost) shelfHost.querySelectorAll(".abh-shelf-empty, .abh-nextup-empty").forEach(function (el) { el.remove(); });
      }
      var id = (from.getAttribute("data-tmdb") || box.getAttribute("data-tmdb") || "").replace(/\D/g, "");
      if (id && host.querySelector('.abh-shelf-box[data-tmdb="' + id + '"]')) {
        if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
        return host.querySelector('.abh-shelf-box[data-tmdb="' + id + '"]');
      }
      var copy = box.cloneNode(true);
      copy.setAttribute("data-put-back", "picks");
      copy.setAttribute("data-put-back-label", "Picks");
      copy.setAttribute("data-origin-label", "From Picks for you");
      copy.setAttribute("data-confirm", "Return to Picks?");
      copy.setAttribute("data-confirm-html", "Return to <em>Picks</em>?");
      copy.setAttribute("data-queued", "1");
      copy.setAttribute("data-watched", "0");
      var originEl = copy.querySelector(".abh-nextup-origin");
      if (originEl) originEl.textContent = "from Picks";
      else {
        originEl = document.createElement("span");
        originEl.className = "abh-nextup-origin";
        originEl.textContent = "from Picks";
        var info = copy.querySelector(".abh-nextup-info");
        var cap = info && info.querySelector(".abh-shelf-caption");
        if (info && cap && cap.nextSibling) info.insertBefore(originEl, cap.nextSibling);
        else if (info) info.insertBefore(originEl, info.firstChild);
      }
      host.appendChild(copy);
      if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
      return copy;
    }
    function restoreHeldPick() {
      if (!holdHtml || (pick && pick.parentNode)) return;
      var host = shelf.querySelector(".abh-shelf-row");
      if (!host) return;
      var wrap = document.createElement("template");
      wrap.innerHTML = holdHtml;
      var el = wrap.content.querySelector(".abh-shelf-pick");
      if (!el) return;
      el.querySelectorAll("button").forEach(function (b) {
        if (window.abhClearIconBusy) window.abhClearIconBusy(b);
        else b.disabled = false;
      });
      var tiles = pickTiles(shelf);
      if (holdAt < tiles.length) host.insertBefore(el, tiles[holdAt]);
      else {
        var ghost = host.querySelector(".abh-shelf-picks-ghost");
        if (ghost) host.insertBefore(el, ghost);
        else host.appendChild(el);
      }
      pick = el;
      row = host;
      shelf.setAttribute("data-picks-at", String(holdAt));
      layoutPicks(shelf);
    }
    btn.disabled = true;
    var body = new URLSearchParams();
    body.set("nonce", nonce);
    body.set("tmdb_id", tmdb);
    body.set("return_recent", "1");
    if (btn.classList.contains("abh-heart-watched")) {
      body.set("action", "abh_library_toggle_love");
      body.set("entry_id", btn.getAttribute("data-entry-id") || "0");
    } else {
      body.set("action", "abh_save_library");
      if (btn.classList.contains("abh-mystuff-mark-watch")) {
        body.set("watched", "1");
      } else if (queued || toQueue) {
        // Never-marked queue row: omit watched so put-back restores Picks.
        body.set("queued", "1");
        body.set("return_shelf", "1");
        body.set("from_picks", "1");
        body.set("queue_origin", "picks");
      } else {
        body.set("watched", "0");
      }
    }
    function leavePickRow() {
      if (!pick || !pick.parentNode) return;
      paintPickJournaled(pick, kind);
      if (kind === "queue") skipRememberQueued(shelf, tmdb);
      removePickTile(shelf, pick);
      layoutPicks(shelf);
      writePicksSnap(shelf, true, movieId);
      if (row && !row.querySelector(".abh-shelf-pick:not(.abh-shelf-picks-ghost)")) {
        fillPicks(shelf);
      }
    }
    var leaveNow = !(queued || toQueue) || (toQueue && !nextUpLooksFull());
    var dockCopy = null;
    if (toQueue && leaveNow) dockCopy = copyPickToNextUpModal(pick);
    if (leaveNow) leavePickRow();
    var logBody = new URLSearchParams();
    logBody.set("action", "abh_taste_log");
    logBody.set("nonce", nonce);
    logBody.set("kind", kind);
    logBody.set("movie_id", movieId);
    logBody.set("tmdb", tmdb);
    logBody.set("index", String(index));
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: logBody.toString()
    }).catch(function () {});
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(parseAjaxJson).then(function (data) {
      if ((queued || toQueue) && data && data.success && data.data && data.data.queue_full) {
        if (dockCopy && dockCopy.parentNode) dockCopy.parentNode.removeChild(dockCopy);
        if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
        restoreHeldPick();
        if (window.abhClearIconBusy) window.abhClearIconBusy(btn);
        else btn.disabled = false;
        if (pick) {
          var again = pick.querySelector(".abh-mystuff-queue");
          if (again) {
            if (window.abhClearIconBusy) window.abhClearIconBusy(again);
            else again.disabled = false;
          }
        }
        if (window.abhOpenQueueFull) {
          window.abhOpenQueueFull(data.data.items || [], tmdb, function () { window.location.reload(); }, { from_picks: "1", from: pick || btn });
        }
        return;
      }
      if (queued && data && data.success && data.data && data.data.shelf_html) {
        var tape = shelf.querySelector(".abh-shelf-row");
        if (tape) {
          tape.innerHTML = data.data.shelf_html;
          shelf.classList.remove("is-picks");
          shelf.classList.add("is-sortable");
          bind(tape);
        }
        if (typeof window.abhPaintNextUpModal === "function") {
          window.abhPaintNextUpModal(data.data.nextup_html || data.data.shelf_html);
        }
        if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
        return;
      }
      if ((queued || toQueue) && data && data.success && data.data && (data.data.nextup_html || data.data.shelf_html)) {
        if (typeof window.abhPaintNextUpModal === "function") {
          window.abhPaintNextUpModal(data.data.nextup_html || data.data.shelf_html);
        }
        if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
      }
      if (data && data.success && data.data) {
        if (data.data.counts) paintRailCounts(shelf, data.data.counts);
        if (Object.prototype.hasOwnProperty.call(data.data, "recent_html") && typeof window.abhPaintHomeRecentStack === "function") {
          window.abhPaintHomeRecentStack(data.data.recent_html);
        }
        if (Object.prototype.hasOwnProperty.call(data.data, "saw_html") && typeof window.abhPaintHomeRecentSaw === "function") {
          window.abhPaintHomeRecentSaw(data.data.saw_html);
        }
        if (Object.prototype.hasOwnProperty.call(data.data, "pinboard_html") && typeof window.abhPaintHomePinboard === "function") {
          window.abhPaintHomePinboard(data.data.pinboard_html);
        }
      }
      if ((queued || toQueue) && data && data.success) {
        if (!leaveNow) {
          if (toQueue && !(data.data && (data.data.nextup_html || data.data.shelf_html))) {
            copyPickToNextUpModal(pick);
          }
          leavePickRow();
        }
        return;
      }
      if (!(queued || toQueue)) return;
      if (window.abhClearIconBusy) window.abhClearIconBusy(btn);
      else btn.disabled = false;
    }).catch(function () {
      if (window.abhClearIconBusy) window.abhClearIconBusy(btn);
      else btn.disabled = false;
    });
  });
  function boot() {
    document.querySelectorAll(".abh-shelf-row").forEach(bind);
    document.querySelectorAll(".abh-shelf.is-picks").forEach(function (shelf) {
      restorePicksSnap(shelf);
      var nBoot = pickTiles(shelf).length;
      if (picksSnapCursor(shelf) < 1 && nBoot >= 3) {
        shelf.setAttribute("data-picks-at", nBoot >= 5 ? "2" : "1");
      }
      pruneJournaledPicks(shelf);
      layoutPicks(shelf);
    });
  }
  function flushPicksSnaps() {
    document.querySelectorAll(".abh-shelf.is-picks").forEach(function (shelf) {
      writePicksSnap(shelf, true);
    });
  }
  window.addEventListener("pagehide", flushPicksSnaps);
  document.addEventListener("visibilitychange", function () {
    if (document.visibilityState === "hidden") flushPicksSnaps();
  });
  document.addEventListener("abh-shelf-rows-updated", boot);
  window.addEventListener("resize", function () {
    document.querySelectorAll(".abh-shelf.is-home.is-picks").forEach(followPicksBump);
  });
  window.addEventListener("scroll", function () {
    document.querySelectorAll(".abh-shelf.is-home.is-picks").forEach(layoutPicksBump);
  }, { passive: true });
  var picksModal = document.getElementById("abh-picks-modal");
  if (picksModal) {
    picksModal.addEventListener("scroll", function () {
      document.querySelectorAll("#abh-picks-modal .abh-shelf.is-home.is-picks").forEach(layoutPicksBump);
    }, { passive: true });
  }
  var prevPaintModal = window.abhPaintNextUpModal;
  window.abhPaintNextUpModal = function (html) {
    if (typeof prevPaintModal === "function") prevPaintModal(html);
    // Empty Next Up boots without is-sortable; first paint must unlock bind.
    document.querySelectorAll("#abh-nextup-modal .abh-shelf").forEach(function (shelf) {
      shelf.classList.add("is-modal", "is-sortable");
      if (!shelf.getAttribute("data-ajax")) {
        var donor = document.querySelector(".abh-shelf[data-ajax]");
        shelf.setAttribute("data-ajax", (donor && donor.getAttribute("data-ajax")) || window.abhLibraryAjax || "/wp-admin/admin-ajax.php");
        shelf.setAttribute("data-nonce", (donor && donor.getAttribute("data-nonce")) || window.abhLibraryNonce || "");
      }
    });
    document.querySelectorAll("#abh-nextup-modal .abh-shelf-row").forEach(bind);
    if (typeof window.abhUpdateNextUpCount === "function") window.abhUpdateNextUpCount();
  };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
</script>
JS;

	$wear       = content_url( 'mu-plugins/abh/assets/vhs-wear.webp' );
	$spine_wear = content_url( 'mu-plugins/abh/assets/vhs-spine-wear.webp' );
	$spine_mark = content_url( 'mu-plugins/abh/icons/abh-mark.png' );
	$css        = str_replace(
		array( 'url(abh-vhs-wear)', 'url(abh-vhs-spine-wear)', 'url(abh-spine-mark)' ),
		array( 'url("' . esc_url( $wear ) . '")', 'url("' . esc_url( $spine_wear ) . '")', 'url("' . esc_url( $spine_mark ) . '")' ),
		$css
	);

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

function abh_shelf_disc_labels( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( 'abh_edition_list' ) || ! function_exists( 'abh_disc_formats' ) ) {
		return array();
	}
	$have = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$key = function_exists( 'abh_disc_meta' ) ? (string) abh_disc_meta( $post->ID, 'abh_disc_format' ) : '';
		if ( $key !== '' ) {
			$have[ $key ] = true;
		}
	}
	if ( ! $have ) {
		return array();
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
	return $labels;
}

function abh_shelf_disc_line( $movie_id ) {
	$labels = abh_shelf_disc_labels( $movie_id );
	return $labels ? 'Disc: ' . implode( ', ', $labels ) : '';
}

function abh_shelf_media_available_line( $movie_id ) {
	$labels = abh_shelf_disc_labels( $movie_id );
	if ( ! $labels ) {
		return '';
	}
	if ( count( $labels ) === 1 && $labels[0] === 'Other' ) {
		return __( 'Available on physical media', 'abh' );
	}
	$phrase = function_exists( 'abh_member_stream_list_phrase' )
		? abh_member_stream_list_phrase( $labels )
		: implode( ', ', $labels );
	return sprintf( __( 'Available on %s', 'abh' ), $phrase );
}

/** Compact disc line for Next Up info cards: "Blu-ray · DVD". */
function abh_shelf_media_compact_line( $movie_id ) {
	$labels = abh_shelf_disc_labels( $movie_id );
	if ( ! $labels ) {
		return '';
	}
	if ( count( $labels ) === 1 && $labels[0] === 'Other' ) {
		return __( 'Physical media', 'abh' );
	}
	return implode( ' · ', $labels );
}

function abh_shelf_in_country_phrase( $name ) {
	$name = trim( (string) $name );
	if ( $name === '' ) {
		return '';
	}
	if ( preg_match( '/^United\s/', $name ) ) {
		return 'the ' . $name;
	}
	return $name;
}

function abh_shelf_watch_listed_keys() {
	return array( 'flatrate', 'ads', 'rent', 'buy' );
}

function abh_shelf_watch_stream_keys() {
	return array( 'flatrate', 'ads', 'free' );
}

function abh_shelf_watch_shop_keys() {
	return array( 'rent', 'buy' );
}

function abh_shelf_shop_storefront_ids() {
	return array( 2, 10, 7, 3, 192, 68 );
}

function abh_shelf_provider_serves_country( $provider_id, $country ) {
	$provider_id = (int) $provider_id;
	$country     = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
	if ( $provider_id < 1 || strlen( $country ) !== 2 ) {
		return false;
	}
	if ( ! function_exists( 'abh_providers_by_ids' ) ) {
		return true;
	}
	$rows = abh_providers_by_ids( array( $provider_id ) );
	if ( ! $rows ) {
		return true;
	}
	$row = reset( $rows );
	$ccs = isset( $row['countries'] ) ? (array) $row['countries'] : array();
	return in_array( $country, $ccs, true );
}

function abh_shelf_shop_rows_for_view( $view ) {
	$view   = is_array( $view ) ? $view : array();
	$groups = isset( $view['groups'] ) ? $view['groups'] : array();
	$intl   = isset( $view['intl'] ) ? $view['intl'] : array();
	$home   = isset( $view['home_code'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $view['home_code'] ) ) : 'US';
	if ( strlen( $home ) !== 2 ) {
		$home = 'US';
	}
	$shop = abh_shelf_groups_listed_providers( $groups, abh_shelf_watch_shop_keys() );
	$want = array_flip( abh_shelf_shop_storefront_ids() );
	$seen = array();
	foreach ( $shop as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id > 0 ) {
			$seen[ $id ] = true;
		}
	}
	foreach ( (array) $intl as $block ) {
		$extra = abh_shelf_groups_listed_providers(
			isset( $block['groups'] ) ? $block['groups'] : array(),
			abh_shelf_watch_shop_keys()
		);
		foreach ( $extra as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id < 1 || isset( $seen[ $id ] ) || ! isset( $want[ $id ] ) ) {
				continue;
			}
			if ( ! abh_shelf_provider_serves_country( $id, $home ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$shop[]      = $row;
		}
	}
	$order = array_flip( abh_shelf_shop_storefront_ids() );
	usort(
		$shop,
		static function ( $a, $b ) use ( $order ) {
			$ia = isset( $a['id'] ) ? (int) $a['id'] : 0;
			$ib = isset( $b['id'] ) ? (int) $b['id'] : 0;
			$pa = isset( $order[ $ia ] ) ? $order[ $ia ] : 99;
			$pb = isset( $order[ $ib ] ) ? $order[ $ib ] : 99;
			if ( $pa !== $pb ) {
				return $pa - $pb;
			}
			$na = isset( $a['name'] ) ? (string) $a['name'] : '';
			$nb = isset( $b['name'] ) ? (string) $b['name'] : '';
			return strcasecmp( $na, $nb );
		}
	);
	return $shop;
}

function abh_shelf_groups_listed_providers( $groups, $keys = null ) {
	$keys = $keys === null ? abh_shelf_watch_listed_keys() : (array) $keys;
	$want = array();
	foreach ( $keys as $key ) {
		$key = sanitize_key( (string) $key );
		if ( $key !== '' ) {
			$want[ $key ] = true;
		}
	}
	$out  = array();
	$seen = array();
	foreach ( (array) $groups as $group ) {
		$key = isset( $group['key'] ) ? sanitize_key( (string) $group['key'] ) : '';
		if ( $key === '' || ! isset( $want[ $key ] ) ) {
			continue;
		}
		foreach ( (array) ( isset( $group['providers'] ) ? $group['providers'] : array() ) as $row ) {
			$id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
			$name = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
			if ( $name === '' ) {
				continue;
			}
			$sk = $id > 0 ? 'id:' . $id : 'n:' . strtolower( $name );
			if ( isset( $seen[ $sk ] ) ) {
				continue;
			}
			$seen[ $sk ] = true;
			$out[]       = array(
				'id'    => $id,
				'name'  => $name,
				'short' => $name,
				'logo'  => isset( $row['logo'] ) ? (string) $row['logo'] : '',
			);
		}
	}
	return $out;
}

function abh_shelf_intl_has_listed( $intl ) {
	foreach ( (array) $intl as $block ) {
		if ( abh_shelf_groups_listed_providers( isset( $block['groups'] ) ? $block['groups'] : array() ) ) {
			return true;
		}
	}
	return false;
}

function abh_nextup_catalog_label( $name ) {
	$label = function_exists( 'abh_watch_provider_spoken_name' )
		? abh_watch_provider_spoken_name( $name )
		: trim( (string) $name );
	$label = trim( (string) $label );
	$label = trim( preg_replace( '/\s+(Amazon Channel|Apple TV Channel|Roku Premium Channel)$/i', '', $label ) );
	return $label;
}

function abh_nextup_chip_rows( $offers, $limit = 4, $catalog = false ) {
	$out   = array();
	$seen  = array();
	$limit = (int) $limit;
	foreach ( (array) $offers as $row ) {
		$id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$name = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
		if ( $name === '' ) {
			continue;
		}
		if ( $catalog ) {
			$label = abh_nextup_catalog_label( $name );
		} else {
			$label = function_exists( 'abh_watch_provider_spoken_name' )
				? abh_watch_provider_spoken_name( $name )
				: ( isset( $row['short'] ) ? trim( (string) $row['short'] ) : $name );
		}
		$label = trim( (string) $label );
		if ( $label === '' ) {
			$label = $name;
		}
		$nk = 'n:' . strtolower( $label );
		$sk = $id > 0 ? 'id:' . $id : $nk;
		if ( isset( $seen[ $sk ] ) || isset( $seen[ $nk ] ) ) {
			continue;
		}
		$seen[ $sk ] = true;
		$seen[ $nk ] = true;
		$row['id']    = $id;
		$row['name']  = $name;
		$row['short'] = $label;
		$out[]        = $row;
		if ( $limit > 0 && count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

function abh_nextup_icon_cap() {
	// One row must fit chip + gap + "+N" inside the info card (~176px).
	return 4;
}

function abh_nextup_disc_svg( $label ) {
	$label = (string) $label;
	// Blu-ray gets a double ring; everything else a single disc.
	if ( stripos( $label, 'blu' ) !== false || stripos( $label, 'uhd' ) !== false || stripos( $label, '4k' ) !== false ) {
		return '<svg class="abh-nextup-disc-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.4"/><circle cx="12" cy="12" r="6.2" fill="none" stroke="currentColor" stroke-width="1.1"/><circle cx="12" cy="12" r="2.2" fill="currentColor"/></svg>';
	}
	return '<svg class="abh-nextup-disc-icon" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.5"/><circle cx="12" cy="12" r="2.4" fill="currentColor"/></svg>';
}

/**
 * Normalize offer rows for the Next Up icon strip.
 *
 * @param array<int,array<string,mixed>> $offers
 * @param array<string,mixed>            $args
 * @return array<int,array<string,mixed>>
 */
function abh_nextup_normalize_chip_entries( $offers, $args = array() ) {
	$args    = is_array( $args ) ? $args : array();
	$linked  = ! empty( $args['linked'] );
	$tip_tpl = isset( $args['tip'] ) ? (string) $args['tip'] : __( 'Watch on %s', 'abh' );
	$catalog = ! empty( $args['catalog'] );
	$mine    = ! empty( $args['mine'] );
	$out     = array();
	foreach ( abh_nextup_chip_rows( $offers, 0, $catalog ) as $row ) {
		$id    = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$name  = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
		$label = isset( $row['short'] ) ? trim( (string) $row['short'] ) : $name;
		$out[] = array(
			'id'     => $id,
			'name'   => $name !== '' ? $name : $label,
			'short'  => $label,
			'logo'   => isset( $row['logo'] ) ? (string) $row['logo'] : '',
			'tip'    => sprintf( $tip_tpl, $name !== '' ? $name : $label ),
			'linked' => $linked && $id > 0,
			'mine'   => $mine,
			'disc'   => false,
		);
	}
	return $out;
}

/**
 * Disc chips for the same Next Up icon strip.
 *
 * @param int $movie_id
 * @return array<int,array<string,mixed>>
 */
function abh_nextup_disc_chip_entries( $movie_id ) {
	$out = array();
	foreach ( abh_shelf_disc_labels( $movie_id ) as $label ) {
		$label = (string) $label;
		$tip   = ( $label === 'Other' )
			? __( 'Available on physical media', 'abh' )
			: sprintf( __( 'Available on %s', 'abh' ), $label );
		$out[] = array(
			'id'     => 0,
			'name'   => $label === 'Other' ? __( 'Physical media', 'abh' ) : $label,
			'short'  => $label === 'Other' ? __( 'Disc', 'abh' ) : $label,
			'logo'   => '',
			'tip'    => $tip,
			'linked' => false,
			'mine'   => false,
			'disc'   => true,
		);
	}
	return $out;
}

/**
 * One-row Next Up icon strip with optional +N overflow.
 *
 * @param array<int,array<string,mixed>> $entries
 * @param int                            $limit
 * @return string
 */
function abh_nextup_render_chip_entries( $entries, $limit = 5 ) {
	$entries = array_values( (array) $entries );
	if ( ! $entries ) {
		return '';
	}
	$limit = max( 1, (int) $limit );
	$show  = $entries;
	$rest  = array();
	// Prefer showing the last icon over a lonely "+1".
	if ( count( $entries ) > $limit + 1 ) {
		$show = array_slice( $entries, 0, $limit );
		$rest = array_slice( $entries, $limit );
	}
	$html = '';
	foreach ( $show as $row ) {
		$id    = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$name  = isset( $row['name'] ) ? (string) $row['name'] : '';
		$label = isset( $row['short'] ) ? (string) $row['short'] : $name;
		$logo  = isset( $row['logo'] ) ? (string) $row['logo'] : '';
		$tip   = isset( $row['tip'] ) ? (string) $row['tip'] : $name;
		$mine  = ! empty( $row['mine'] );
		$disc  = ! empty( $row['disc'] );
		$class = 'abh-shelf-mine-chip';
		if ( $mine ) {
			$class .= ' is-mine';
		}
		if ( $disc ) {
			$class .= ' is-disc';
		}
		$attr = ' class="' . esc_attr( $class ) . '" title="' . esc_attr( $tip ) . '" aria-label="' . esc_attr( $tip ) . '"';
		if ( $id > 0 ) {
			$attr .= ' data-svc="' . esc_attr( (string) $id ) . '"';
		}
		$href = '';
		if ( ! empty( $row['linked'] ) && $id > 0 && function_exists( 'abh_library_someday_svc_url' ) ) {
			$href = abh_library_someday_svc_url( $id );
		}
		if ( $href !== '' ) {
			$html .= '<a' . $attr . ' href="' . esc_url( $href ) . '">';
		} else {
			$html .= '<span' . $attr . '>';
		}
		if ( $disc ) {
			$html .= abh_nextup_disc_svg( $name !== '' ? $name : $label );
		} elseif ( $logo !== '' ) {
			$html .= '<img class="abh-shelf-mine-logo" src="' . esc_url( $logo ) . '" alt="" width="24" height="24" loading="lazy" />';
		} else {
			$html .= '<span class="abh-shelf-mine-name">' . esc_html( $label ) . '</span>';
		}
		$html .= $href !== '' ? '</a>' : '</span>';
	}
	if ( $rest ) {
		$names = array();
		foreach ( $rest as $row ) {
			$names[] = isset( $row['name'] ) ? (string) $row['name'] : ( isset( $row['short'] ) ? (string) $row['short'] : '' );
		}
		$phrase = function_exists( 'abh_member_stream_list_phrase' )
			? abh_member_stream_list_phrase( $names )
			: implode( ', ', array_filter( $names ) );
		$n      = count( $rest );
		$html  .= '<span class="abh-nextup-mine-more" title="' . esc_attr( $phrase ) . '">+' . esc_html( (string) $n ) . '</span>';
	}
	return '<span class="abh-shelf-mine">' . $html . '</span>';
}

function abh_nextup_service_chips( $offers, $args = array() ) {
	$args    = is_array( $args ) ? $args : array();
	$limit   = array_key_exists( 'limit', $args ) ? (int) $args['limit'] : 4;
	$entries = abh_nextup_normalize_chip_entries( $offers, $args );
	if ( $limit <= 0 ) {
		$limit = count( $entries );
	}
	return abh_nextup_render_chip_entries( $entries, $limit );
}

function abh_nextup_chips_block( $label, $offers, $args = array() ) {
	$chips = abh_nextup_service_chips( $offers, $args );
	if ( $chips === '' ) {
		return '';
	}
	$class = 'abh-nextup-mine-chips';
	if ( ! empty( $args['mine'] ) ) {
		$class .= ' is-mine';
	}
	$html = '<div class="' . esc_attr( $class ) . '">';
	$label = trim( (string) $label );
	if ( $label !== '' ) {
		$html .= '<span class="abh-nextup-mine-chips-label">' . esc_html( $label ) . '</span>';
	}
	$html .= $chips;
	$html .= '</div>';
	return $html;
}

/**
 * Rent or buy rows: the member's own rent/buy-only services first, then the
 * storefront rows, one per provider. Anything already shown as streaming is
 * left out.
 */
function abh_nextup_rent_rows( $mine_rent_row, $shop_rows, $exclude_ids ) {
	$out  = array();
	$seen = array();
	foreach ( (array) $exclude_ids as $id => $_flag ) {
		$seen[ (int) $id ] = true;
	}
	foreach ( array_merge( (array) $mine_rent_row, (array) $shop_rows ) as $row ) {
		$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $id > 0 ) {
			if ( isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
		}
		$out[] = $row;
	}
	return $out;
}

function abh_nextup_mine_html( $movie_id, $tmdb, $mine_row, $has_svcs, $services_url, $mine_rent_row = array() ) {
	$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	$view = array();
	if ( $tmdb !== '' && $tmdb !== '0' && function_exists( 'abh_justwatch_view' ) ) {
		$view = abh_justwatch_view( $tmdb, '', '', '', false );
	}
	$groups      = isset( $view['groups'] ) ? $view['groups'] : array();
	$home_rows   = abh_shelf_groups_listed_providers( $groups );
	$stream_rows = abh_shelf_groups_listed_providers( $groups, abh_shelf_watch_stream_keys() );
	$shop_rows   = abh_shelf_shop_rows_for_view( $view );
	$abroad      = abh_shelf_intl_has_listed( isset( $view['intl'] ) ? $view['intl'] : array() );
	$on_mine     = $has_svcs && ! empty( $mine_row );
	$class       = $on_mine ? 'is-on' : ( $home_rows ? 'is-off' : 'is-empty' );
	$status      = '';
	$entries     = array();
	$chip_args   = array(
		'linked'  => false,
		'tip'     => __( 'Listed on %s', 'abh' ),
		'catalog' => true,
	);
	if ( $on_mine ) {
		$entries = array_merge(
			$entries,
			abh_nextup_normalize_chip_entries(
				$mine_row,
				array(
					'linked' => true,
					'tip'    => __( 'Watch on %s', 'abh' ),
					'mine'   => true,
				)
			)
		);
		$mine_ids = array();
		foreach ( (array) $mine_row as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id > 0 ) {
				$mine_ids[ $id ] = true;
			}
		}
		$more_shop = abh_nextup_rent_rows( $mine_rent_row, $shop_rows, $mine_ids );
		if ( $more_shop ) {
			$entries = array_merge( $entries, abh_nextup_normalize_chip_entries( $more_shop, $chip_args ) );
		}
	} elseif ( $home_rows ) {
		if ( $stream_rows ) {
			$entries = array_merge( $entries, abh_nextup_normalize_chip_entries( $stream_rows, $chip_args ) );
		}
		$rent_rows = abh_nextup_rent_rows( $mine_rent_row, $shop_rows, array() );
		if ( $rent_rows ) {
			$entries = array_merge( $entries, abh_nextup_normalize_chip_entries( $rent_rows, $chip_args ) );
		}
	} elseif ( $abroad ) {
		$status = '<p class="abh-nextup-mine-status abh-nextup-mine-note abh-nextup-mine-note--more">' . esc_html__( 'Only streaming abroad', 'abh' ) . '</p>';
	} else {
		$status = '<p class="abh-nextup-mine-status abh-nextup-mine-note abh-nextup-mine-note--more">' . esc_html__( 'No subscription, rental, or purchase options listed in any country right now.', 'abh' ) . '</p>';
	}
	$entries   = array_merge( $entries, abh_nextup_disc_chip_entries( $movie_id ) );
	$chip_html = abh_nextup_render_chip_entries( $entries, abh_nextup_icon_cap() );
	$html      = '<div class="abh-nextup-mine ' . esc_attr( $class ) . '">';
	$html     .= '<div class="abh-nextup-mine-stream">';
	$html     .= $status;
	$html     .= $chip_html;
	$html     .= '</div>';
	$html     .= '</div>';
	return $html;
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

function abh_shelf_cover_credit_name( $part ) {
	$part = trim( wp_strip_all_tags( (string) $part ) );
	$part = trim( preg_replace( '/\s*\([^)]*\)/', '', $part ) );
	$part = trim( preg_replace( '/\s*\([^)]*$/', '', $part ) );
	$part = trim( $part, " \t\n\r\0\x0B-–—," );
	return $part === '' ? '' : strtoupper( $part );
}

function abh_shelf_cover_credit_is_suffix( $part ) {
	return (bool) preg_match( '/^(Jr\.?|Sr\.?|Esq\.?|Inc\.?|Ltd\.?|LLC|LLP|II|III|IV)$/i', trim( (string) $part ) );
}

function abh_shelf_cover_credit_parts( $raw, $limit = 4 ) {
	$out   = array();
	$raw   = (string) $raw;
	$buf   = '';
	$depth = 0;
	$len   = strlen( $raw );
	for ( $i = 0; $i < $len; $i++ ) {
		$ch = $raw[ $i ];
		if ( $ch === '(' ) {
			$depth++;
			$buf .= $ch;
		} elseif ( $ch === ')' ) {
			$depth = max( 0, $depth - 1 );
			$buf  .= $ch;
		} elseif ( $ch === ',' && $depth === 0 ) {
			$rest = substr( $raw, $i + 1 );
			if ( preg_match( '/^\s*((?:Jr|Sr|Esq|Inc|Ltd)\.?|LLC|LLP|II|III|IV)\b\.?/i', $rest, $m ) ) {
				$buf .= ',' . $m[0];
				$i   += strlen( $m[0] );
				continue;
			}
			$name = abh_shelf_cover_credit_name( $buf );
			$buf  = '';
			if ( $name !== '' ) {
				$out[] = $name;
				if ( count( $out ) >= $limit ) {
					return $out;
				}
			}
		} else {
			$buf .= $ch;
		}
	}
	$name = abh_shelf_cover_credit_name( $buf );
	if ( $name !== '' ) {
		$out[] = $name;
	}
	$merged = array();
	foreach ( $out as $name ) {
		if ( $merged && abh_shelf_cover_credit_is_suffix( $name ) ) {
			$merged[ count( $merged ) - 1 ] .= ', ' . $name;
			continue;
		}
		$merged[] = $name;
	}
	return $merged;
}

function abh_shelf_cover_credit_and( $names ) {
	$names = array_values( array_filter( (array) $names ) );
	$n     = count( $names );
	if ( $n < 1 ) {
		return '';
	}
	if ( $n === 1 ) {
		return $names[0];
	}
	if ( $n === 2 ) {
		return $names[0] . ' and ' . $names[1];
	}
	return implode( '  ', array_slice( $names, 0, -1 ) ) . ' and ' . $names[ $n - 1 ];
}

function abh_shelf_cover_credit_named_line( $prefix, $names, $max, $joiner = 'and' ) {
	$names = array_values( array_filter( array_map( 'strval', (array) $names ) ) );
	$max   = max( 12, (int) $max );
	while ( $names ) {
		$body = ( $joiner === 'and' ) ? abh_shelf_cover_credit_and( $names ) : implode( '  ', $names );
		$line = trim( $prefix === '' ? $body : ( $prefix . ' ' . $body ) );
		if ( strlen( $line ) <= $max ) {
			return $line;
		}
		array_pop( $names );
	}
	return '';
}

function abh_shelf_cover_credits_html( $post_id = 0, $title = '', $tmdb = '', $max_chars = 38 ) {
	$dummy = array(
		'A MOTION PICTURE PRESENTATION OF A FEATURE PRODUCTION OF',
		'A DIRECTOR FILM “THE MOTION PICTURE”',
		'Starring LEAD PLAYER  SUPPORTING PLAYER  CO-STAR  FEATURED PLAYER',
		'Introducing NEWCOMER and NEWCOMER  Associate Producer STAFF',
		'Music by COMPOSER and COMPOSER  Screenplay by WRITER  Story by WRITER',
		'Produced by PRODUCER  Directed by DIRECTOR',
	);
	$lines   = array();
	$post_id = (int) $post_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $post_id < 1 && $tmdb !== '' && function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		$post_id = (int) abh_ensure_movie_page_from_tmdb( $tmdb );
	}
	if ( $post_id > 0 ) {
		$cast = trim( (string) get_post_meta( $post_id, 'cf_cast', true ) );
		$dir  = trim( (string) get_post_meta( $post_id, 'cf_director', true ) );
		if ( $cast === '' && $dir === '' && function_exists( 'abh_tmdb_refresh_movie' ) ) {
			abh_tmdb_refresh_movie( $post_id );
		}
	}
	if ( $post_id > 0 ) {
		$meta = static function ( $key ) use ( $post_id ) {
			return trim( (string) get_post_meta( $post_id, $key, true ) );
		};
		$studio    = abh_shelf_cover_credit_parts( $meta( 'cf_production_companies' ), 1 );
		$directors = abh_shelf_cover_credit_parts( $meta( 'cf_director' ), 2 );
		$writers   = abh_shelf_cover_credit_parts( $meta( 'cf_writers' ), 2 );
		$producers = abh_shelf_cover_credit_parts( $meta( 'cf_producers' ), 2 );
		$music     = abh_shelf_cover_credit_parts( $meta( 'cf_music' ), 2 );
		$cast      = abh_shelf_cover_credit_parts( $meta( 'cf_cast' ), 4 );
		$film      = strtoupper( trim( (string) $title ) );
		$max       = max( 24, (int) $max_chars );
		if ( $film === '' ) {
			$film = strtoupper( $meta( 'cf_movie_name' ) );
		}
		if ( $studio ) {
			$head = $studio[0] . ' PRESENTS';
			if ( strlen( $head ) > $max ) {
				$head = $studio[0];
			}
			if ( strlen( $head ) <= $max ) {
				$lines[] = $head;
			}
		}
		if ( $producers ) {
			$prod = abh_shelf_cover_credit_named_line( 'A', array( $producers[0] . ' PRODUCTION OF' ), $max, 'and' );
			if ( $prod !== '' ) {
				$lines[] = $prod;
			}
		}
		$film_line = '';
		$dir_use   = $directors;
		while ( $dir_use && $film !== '' ) {
			$try = 'A ' . abh_shelf_cover_credit_and( $dir_use ) . ' FILM “' . $film . '”';
			if ( strlen( $try ) <= $max ) {
				$film_line = $try;
				break;
			}
			if ( count( $dir_use ) > 1 ) {
				array_pop( $dir_use );
				continue;
			}
			break;
		}
		if ( $film_line === '' && $directors ) {
			$film_line = abh_shelf_cover_credit_named_line( 'A', array( $directors[0] . ' FILM' ), $max );
		}
		if ( $film_line === '' && $film !== '' && strlen( '“' . $film . '”' ) <= $max ) {
			$film_line = '“' . $film . '”';
		}
		if ( $film_line !== '' ) {
			$lines[] = $film_line;
		}
		if ( $cast ) {
			$star = abh_shelf_cover_credit_named_line( 'Starring', array_slice( $cast, 0, 3 ), $max, 'spaced' );
			if ( $star !== '' ) {
				$lines[] = $star;
			}
		}
		$crew_bits = array(
			abh_shelf_cover_credit_named_line( 'Music by', $music, $max ),
			abh_shelf_cover_credit_named_line( 'Screenplay by', $writers, $max ),
			abh_shelf_cover_credit_named_line( 'Directed by', $directors, $max ),
		);
		foreach ( $crew_bits as $bit ) {
			if ( $bit !== '' ) {
				$lines[] = $bit;
			}
		}
	}
	$dummy_class = '';
	if ( ! $lines ) {
		$lines       = $dummy;
		$dummy_class = ' is-dummy';
	}
	$html = '<span class="abh-shelf-cover-credits' . $dummy_class . '" aria-hidden="true">';
	foreach ( $lines as $line ) {
		$html .= '<span class="abh-shelf-cover-credits-line">' . esc_html( $line ) . '</span>';
	}
	$html .= '</span>';
	return $html;
}

function abh_shelf_spine_file( $poster, $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id > 0 ) {
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb > 0 ) {
			$path = get_attached_file( $thumb );
			if ( is_string( $path ) && $path !== '' && file_exists( $path ) ) {
				return $path;
			}
		}
	}
	if ( is_string( $poster ) && $poster !== '' && function_exists( 'abh_upload_url_to_path' ) ) {
		$path = abh_upload_url_to_path( $poster );
		if ( is_string( $path ) && $path !== '' && file_exists( $path ) ) {
			return $path;
		}
	}
	return '';
}

function abh_shelf_spine_url_ok( $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! is_string( $host ) || $host === '' ) {
		return false;
	}
	if ( strcasecmp( $host, 'image.tmdb.org' ) === 0 ) {
		return true;
	}
	$home = wp_parse_url( home_url(), PHP_URL_HOST );
	return is_string( $home ) && $home !== '' && strcasecmp( $host, $home ) === 0;
}

function abh_shelf_spine_sample_gd( $src ) {
	if ( ! $src || ! function_exists( 'imagecreatetruecolor' ) ) {
		return null;
	}
	$tw    = 24;
	$th    = 36;
	$small = imagecreatetruecolor( $tw, $th );
	imagecopyresampled( $small, $src, 0, 0, 0, 0, $tw, $th, imagesx( $src ), imagesy( $src ) );
	imagedestroy( $src );
	$bk = array();
	$bp = array_fill( 0, 12, 0.0 );
	for ( $i = 0; $i < 12; $i++ ) {
		$bk[ $i ] = array(
			'r' => 0.0,
			'g' => 0.0,
			'b' => 0.0,
			'n' => 0.0,
		);
	}
	$nr = 0.0;
	$ng = 0.0;
	$nb = 0.0;
	$nn = 0.0;
	$dr = 0.0;
	$dg = 0.0;
	$db = 0.0;
	$dn = 0.0;
	$fr = 0.0;
	$fg = 0.0;
	$fb = 0.0;
	$fn = 0.0;
	for ( $y = 0; $y < $th; $y++ ) {
		for ( $x = 0; $x < $tw; $x++ ) {
			$rgb = imagecolorat( $small, $x, $y );
			$R   = ( $rgb >> 16 ) & 255;
			$G   = ( $rgb >> 8 ) & 255;
			$B   = $rgb & 255;
			$mx  = max( $R, $G, $B );
			$mn  = min( $R, $G, $B );
			$ch  = $mx - $mn;
			$lw  = ( $x < 8 ) ? 3.0 : 1.0;
			$fr += $R * $lw;
			$fg += $G * $lw;
			$fb += $B * $lw;
			$fn += $lw;
			if ( $ch < 52 ) {
				if ( $mx >= 165 ) {
					$nr += $R * $lw;
					$ng += $G * $lw;
					$nb += $B * $lw;
					$nn += $lw;
				} else {
					$dr += $R * $lw;
					$dg += $G * $lw;
					$db += $B * $lw;
					$dn += $lw;
				}
				continue;
			}
			if ( $mx < 40 ) {
				$dr += $R * $lw;
				$dg += $G * $lw;
				$db += $B * $lw;
				$dn += $lw;
				continue;
			}
			if ( $mx === $R ) {
				$hx = ( ( $G - $B ) / $ch ) * 60;
			} elseif ( $mx === $G ) {
				$hx = ( 2 + ( $B - $R ) / $ch ) * 60;
			} else {
				$hx = ( 4 + ( $R - $G ) / $ch ) * 60;
			}
			if ( $hx < 0 ) {
				$hx += 360;
			}
			$bi  = (int) floor( $hx / 30 ) % 12;
			$wt  = $ch * $lw;
			$bk[ $bi ]['r'] += $R * $wt;
			$bk[ $bi ]['g'] += $G * $wt;
			$bk[ $bi ]['b'] += $B * $wt;
			$bk[ $bi ]['n'] += $wt;
			$bp[ $bi ]     += $lw;
		}
	}
	imagedestroy( $small );
	$best   = -1;
	$best_n = 0.0;
	for ( $k = 0; $k < 12; $k++ ) {
		$score = $bk[ $k ]['n'] + $bk[ ( $k + 11 ) % 12 ]['n'] * 0.4 + $bk[ ( $k + 1 ) % 12 ]['n'] * 0.4;
		if ( $score > $best_n ) {
			$best_n = $score;
			$best   = $k;
		}
	}
	$hue_share   = ( $best >= 0 && $fn > 0 ) ? $bp[ $best ] / $fn : 0.0;
	$light_share = $fn > 0 ? $nn / $fn : 0.0;
	$light_led   = $light_share >= 0.25 && $hue_share < 2 * $light_share;
	if ( $best >= 0 && $bk[ $best ]['n'] >= 1 && $bk[ $best ]['n'] >= $nn * 0.35 && ! $light_led ) {
		$r = (int) round( $bk[ $best ]['r'] / $bk[ $best ]['n'] );
		$g = (int) round( $bk[ $best ]['g'] / $bk[ $best ]['n'] );
		$b = (int) round( $bk[ $best ]['b'] / $bk[ $best ]['n'] );
	} elseif ( $nn > $fn * 0.25 && $nn > 0 ) {
		$r = (int) round( $nr / $nn );
		$g = (int) round( $ng / $nn );
		$b = (int) round( $nb / $nn );
	} elseif ( $fn > 0 ) {
		$r = (int) round( $fr / $fn );
		$g = (int) round( $fg / $fn );
		$b = (int) round( $fb / $fn );
	} else {
		return null;
	}
	$m = ( $r + $g + $b ) / 3;
	$r = (int) max( 0, min( 255, round( $m + ( $r - $m ) * 1.2 ) ) );
	$g = (int) max( 0, min( 255, round( $m + ( $g - $m ) * 1.2 ) ) );
	$b = (int) max( 0, min( 255, round( $m + ( $b - $m ) * 1.2 ) ) );
	$lin = static function ( $v ) {
		$v = $v / 255;
		return $v <= 0.04045 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
	};
	$L = 0.2126 * $lin( $r ) + 0.7152 * $lin( $g ) + 0.0722 * $lin( $b );
	$frame = null;
	if ( $dn > 0 && $fn > 0 && ( $dn / $fn ) >= 0.45 ) {
		$accent = array( $r, $g, $b );
		$aL     = $L;
		$r      = (int) round( $dr / $dn );
		$g      = (int) round( $dg / $dn );
		$b      = (int) round( $db / $dn );
		$L      = 0.2126 * $lin( $r ) + 0.7152 * $lin( $g ) + 0.0722 * $lin( $b );
		if ( $aL > $L + 0.04 ) {
			$frame = $accent;
		}
	} elseif ( $nn > 0 && $fn > 0 && ( $nn / $fn ) >= 0.32 ) {
		$accent = null;
		if ( $L < 0.78 ) {
			$accent = array( $r, $g, $b );
		} elseif ( $best >= 0 && $bk[ $best ]['n'] >= 1 ) {
			$ar = (int) round( $bk[ $best ]['r'] / $bk[ $best ]['n'] );
			$ag = (int) round( $bk[ $best ]['g'] / $bk[ $best ]['n'] );
			$ab = (int) round( $bk[ $best ]['b'] / $bk[ $best ]['n'] );
			$am = ( $ar + $ag + $ab ) / 3;
			$ar = (int) max( 0, min( 255, round( $am + ( $ar - $am ) * 1.2 ) ) );
			$ag = (int) max( 0, min( 255, round( $am + ( $ag - $am ) * 1.2 ) ) );
			$ab = (int) max( 0, min( 255, round( $am + ( $ab - $am ) * 1.2 ) ) );
			$aL = 0.2126 * $lin( $ar ) + 0.7152 * $lin( $ag ) + 0.0722 * $lin( $ab );
			if ( $aL < 0.78 ) {
				$accent = array( $ar, $ag, $ab );
			}
		}
		$r = (int) round( $nr / $nn );
		$g = (int) round( $ng / $nn );
		$b = (int) round( $nb / $nn );
		$L = 0.2126 * $lin( $r ) + 0.7152 * $lin( $g ) + 0.0722 * $lin( $b );
		if ( $accent ) {
			$aL = 0.2126 * $lin( $accent[0] ) + 0.7152 * $lin( $accent[1] ) + 0.0722 * $lin( $accent[2] );
			if ( $L - $aL > 0.06 ) {
				$frame = $accent;
			}
		}
	}
	$out = array(
		'r'     => $r,
		'g'     => $g,
		'b'     => $b,
		'light' => $L > 0.18,
	);
	if ( $frame ) {
		$out['fr'] = $frame[0];
		$out['fg'] = $frame[1];
		$out['fb'] = $frame[2];
	}
	return $out;
}

function abh_shelf_spine_sample_file( $path ) {
	if ( ! is_string( $path ) || $path === '' || ! file_exists( $path ) ) {
		return null;
	}
	$info = @getimagesize( $path );
	if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) ) {
		return null;
	}
	$type = isset( $info[2] ) ? (int) $info[2] : 0;
	$src  = null;
	if ( $type === IMAGETYPE_JPEG && function_exists( 'imagecreatefromjpeg' ) ) {
		$src = @imagecreatefromjpeg( $path );
	} elseif ( $type === IMAGETYPE_PNG && function_exists( 'imagecreatefrompng' ) ) {
		$src = @imagecreatefrompng( $path );
	} elseif ( $type === IMAGETYPE_WEBP && function_exists( 'imagecreatefromwebp' ) ) {
		$src = @imagecreatefromwebp( $path );
	} elseif ( $type === IMAGETYPE_GIF && function_exists( 'imagecreatefromgif' ) ) {
		$src = @imagecreatefromgif( $path );
	}
	if ( ! $src ) {
		return null;
	}
	return abh_shelf_spine_sample_gd( $src );
}

function abh_shelf_spine_sample_url( $url ) {
	if ( ! is_string( $url ) || $url === '' || ! abh_shelf_spine_url_ok( $url ) || ! function_exists( 'imagecreatefromstring' ) ) {
		return null;
	}
	$fetch = preg_replace( '#(/t/p/)w\d+/#', '$1w185/', $url, 1 );
	$res   = wp_remote_get(
		$fetch,
		array(
			'timeout'     => 4,
			'redirection' => 2,
			'headers'     => array( 'Accept' => 'image/jpeg,image/png,image/webp,image/*' ),
		)
	);
	if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
		return null;
	}
	$body = wp_remote_retrieve_body( $res );
	if ( $body === '' ) {
		return null;
	}
	$src = @imagecreatefromstring( $body );
	if ( ! $src ) {
		return null;
	}
	return abh_shelf_spine_sample_gd( $src );
}

function abh_shelf_spine_paint( $poster, $post_id ) {
	$poster  = is_string( $poster ) ? $poster : '';
	$post_id = (int) $post_id;
	$key     = $poster !== '' ? substr( md5( $poster ), 0, 8 ) : '';
	$stamp   = $key !== '' ? 'v6|' . $key . '|' : '';
	if ( $post_id > 0 && $stamp !== '' ) {
		$cached = (string) get_post_meta( $post_id, '_abh_spine', true );
		if ( $cached !== '' && strpos( $cached, $stamp ) === 0 ) {
			$parts = explode( '|', $cached );
			$rgb   = isset( $parts[2] ) ? explode( ',', $parts[2] ) : array();
			if ( count( $rgb ) === 3 ) {
				$got = array(
					'r'     => (int) $rgb[0],
					'g'     => (int) $rgb[1],
					'b'     => (int) $rgb[2],
					'light' => ! empty( $parts[3] ),
				);
				$acc = isset( $parts[4] ) ? explode( ',', $parts[4] ) : array();
				if ( count( $acc ) === 3 ) {
					$got['fr'] = (int) $acc[0];
					$got['fg'] = (int) $acc[1];
					$got['fb'] = (int) $acc[2];
				}
				return $got;
			}
		}
	}
	$path = abh_shelf_spine_file( $poster, $post_id );
	$got  = $path !== '' ? abh_shelf_spine_sample_file( $path ) : abh_shelf_spine_sample_url( $poster );
	if ( ! $got ) {
		return null;
	}
	if ( $post_id > 0 && $stamp !== '' ) {
		$saved = $stamp . $got['r'] . ',' . $got['g'] . ',' . $got['b'] . '|' . ( ! empty( $got['light'] ) ? '1' : '0' );
		if ( isset( $got['fr'], $got['fg'], $got['fb'] ) ) {
			$saved .= '|' . (int) $got['fr'] . ',' . (int) $got['fg'] . ',' . (int) $got['fb'];
		}
		update_post_meta( $post_id, '_abh_spine', $saved );
	}
	return $got;
}

function abh_shelf_boxes_html( $items, $mode = 'queue', $pick_at = null ) {
	$picks      = ( $mode === 'picks' || $mode === 'picks-more' );
	$picks_more = ( $mode === 'picks-more' );
	$modal      = ( $mode === 'modal' );
	$html       = '';
	$icon       = static function ( $name ) {
		return function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( $name ) : '';
	};
	$pick_i    = 0;
	$pick_n    = 0;
	if ( $picks && ! $picks_more ) {
		foreach ( $items as $item ) {
			if ( empty( $item['slot'] ) ) {
				$pick_n++;
			}
		}
	}
	if ( $pick_at === null ) {
		$pick_at = $pick_n >= 5 ? 2 : ( $pick_n >= 3 ? 1 : 0 );
	} else {
		$pick_at = max( 0, (int) $pick_at );
	}
	if ( $pick_n && $pick_at > $pick_n - 1 ) {
		$pick_at = $pick_n - 1;
	}
	$pick_prev  = $pick_at > 0 ? $pick_at - 1 : -1;
	$pick_next  = ( $pick_at + 1 < $pick_n ) ? $pick_at + 1 : -1;
	$pick_prev2 = $pick_at > 1 ? $pick_at - 2 : -1;
	$pick_next2 = ( $pick_at + 2 < $pick_n ) ? $pick_at + 2 : -1;
	$mine_map     = array();
	$mine_rent_map = array();
	$has_svcs     = ! $picks && function_exists( 'abh_member_stream_svc_ids' ) && (bool) abh_member_stream_svc_ids();
	$services_url = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : home_url( '/library/?services=1' );
	if ( ! $picks && function_exists( 'abh_member_stream_offers_for_tmdbs' ) ) {
		$mine_keys = array();
		foreach ( $items as $row ) {
			$key = isset( $row['tmdb'] ) ? preg_replace( '/[^0-9]/', '', (string) $row['tmdb'] ) : '';
			if ( $key !== '' && $key !== '0' ) {
				$mine_keys[] = $key;
			}
		}
		if ( $mine_keys ) {
			$mine_map = abh_member_stream_offers_for_tmdbs(
				$mine_keys,
				get_current_user_id(),
				array( 'any_source' => true, 'types' => array( 'flatrate', 'free', 'ads' ) )
			);
			$mine_rent_map = abh_member_stream_offers_for_tmdbs(
				$mine_keys,
				get_current_user_id(),
				array( 'any_source' => true, 'types' => array( 'rent', 'buy' ) )
			);
		}
	}
	foreach ( $items as $item ) {
		if ( $picks && ! empty( $item['slot'] ) ) {
			$html .= '<span class="abh-shelf-slot" aria-hidden="true"></span>';
			continue;
		}
		$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
		$year   = isset( $item['year'] ) ? (string) $item['year'] : '';
		$poster = isset( $item['poster'] ) ? (string) $item['poster'] : '';
		$entry  = isset( $item['entry_id'] ) ? (int) $item['entry_id'] : 0;
		$tmdb   = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
		$post   = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
		if ( $tmdb === '' && $post > 0 && function_exists( 'abh_taste_movie_tmdb' ) ) {
			$tmdb = (string) abh_taste_movie_tmdb( $post );
		}
		$link = '';
		if ( ! empty( $item['entry_url'] ) ) {
			$link = (string) $item['entry_url'];
		} elseif ( ! empty( $item['permalink'] ) ) {
			$link = (string) $item['permalink'];
		} elseif ( ! empty( $item['url'] ) ) {
			$link = (string) $item['url'];
		}
		if ( $link === '' && $post > 0 ) {
			$got  = get_permalink( $post );
			$link = is_string( $got ) ? $got : '';
		}
		if ( $link === '' && $tmdb !== '' ) {
			$link = home_url( '/movie/' . rawurlencode( $tmdb ) . '/' );
		}
		if ( $link !== '' && ! $picks ) {
			$link = add_query_arg( 'journal', 'watch', $link );
		}
		if ( $picks ) {
			if ( $picks_more ) {
				$d   = 3;
				$pos = ' is-picks-away is-picks-cold';
			} else {
				$d    = $pick_i - $pick_at;
				$half = $pick_n / 2;
				if ( $d > $half ) {
					$d -= $pick_n;
				} elseif ( $d < -$half ) {
					$d += $pick_n;
				}
				$pos = ' is-picks-away';
				if ( $pick_i === $pick_at ) {
					$pos = ' is-picks-now';
				} elseif ( $pick_i === $pick_prev ) {
					$pos = ' is-picks-prev';
				} elseif ( $pick_i === $pick_next ) {
					$pos = ' is-picks-next';
				} elseif ( $pick_i === $pick_prev2 ) {
					$pos = ' is-picks-far-prev';
				} elseif ( $pick_i === $pick_next2 ) {
					$pos = ' is-picks-far-next';
				}
			}
			$html .= '<div class="abh-shelf-pick abh-taste-tile' . $pos . '" data-movie-id="' . esc_attr( (string) $post ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" style="--picks-d:' . esc_attr( (string) $d ) . '">';
			$avail_live = isset( $pos ) && ( strpos( $pos, 'is-picks-now' ) !== false || strpos( $pos, 'is-picks-prev' ) !== false || strpos( $pos, 'is-picks-next' ) !== false || strpos( $pos, 'is-picks-far' ) !== false );
			$avail = function_exists( 'abh_avail_icons_markup' ) ? abh_avail_icons_markup( $post, $tmdb, $avail_live, false ) : '';
			if ( $avail !== '' && $link !== '' ) {
				$watch_label = function_exists( 'abh_where_to_watch_label' ) ? abh_where_to_watch_label( $title ) : $title;
				$html       .= '<a class="abh-taste-avail" href="' . esc_url( $link ) . '" aria-label="' . esc_attr( $watch_label ) . '">' . $avail . '</a>';
			}
			$reasons = array();
			if ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) {
				$reasons = $item['reasons'];
			} elseif ( ! empty( $item['reason'] ) ) {
				$reasons = array( $item['reason'] );
			}
			$reason_html = '';
			foreach ( $reasons as $reason ) {
				$reason = trim( (string) $reason );
				if ( $reason === '' ) {
					continue;
				}
				$seed = ! empty( $item['seed'] ) ? (int) $item['seed'] : 0;
				$reason_html .= '<p class="abh-taste-reason" title="' . esc_attr( wp_strip_all_tags( $reason ) ) . '">' . ( function_exists( 'abh_taste_reason_markup' ) ? abh_taste_reason_markup( $reason, $seed ) : esc_html( $reason ) ) . '</p>';
			}
			if ( $reason_html !== '' ) {
				$html .= '<div class="abh-taste-because">';
				$html .= $reason_html;
				$html .= '</div>';
			}
			if ( function_exists( 'abh_picks_reject_can' ) && abh_picks_reject_can() ) {
				$yank_reason = '';
				if ( $reasons ) {
					$yank_reason = trim( wp_strip_all_tags( (string) $reasons[0] ) );
				}
				$html .= '<button type="button" class="abh-icon-btn abh-picks-reject" data-tmdb="' . esc_attr( $tmdb ) . '" data-reason="' . esc_attr( $yank_reason ) . '" aria-label="' . esc_attr__( 'Not a Pick', 'abh' ) . '">';
				$html .= $icon( 'clear' );
				$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( __( 'Not a Pick', 'abh' ) ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Not a Pick', 'abh' ) . '</span>';
				$html .= '</button>';
			}
			$pick_i++;
		}
		$eager = ! $picks || ( isset( $pos ) && ( strpos( $pos, 'is-picks-now' ) !== false || strpos( $pos, 'is-picks-next' ) !== false || strpos( $pos, 'is-picks-prev' ) !== false || strpos( $pos, 'is-picks-far' ) !== false ) );
		$img   = $poster !== ''
			? '<img src="' . esc_url( $poster ) . '" alt="" decoding="async" loading="' . ( $eager ? 'eager' : 'lazy' ) . '"' . ( $picks && isset( $pos ) && strpos( $pos, 'is-picks-now' ) !== false ? ' fetchpriority="high"' : '' ) . ' />'
			: '';
		$box_tag    = 'span';
		$tmdb_key   = preg_replace( '/[^0-9]/', '', (string) $tmdb );
		$mine_row   = ( ! $picks && $tmdb_key !== '' && isset( $mine_map[ $tmdb_key ] ) ) ? $mine_map[ $tmdb_key ] : array();
		$mine_rent_row = ( ! $picks && $tmdb_key !== '' && isset( $mine_rent_map[ $tmdb_key ] ) ) ? $mine_rent_map[ $tmdb_key ] : array();
		$mine_html  = ( $mine_row && function_exists( 'abh_member_stream_logos_markup' ) )
			? abh_member_stream_logos_markup(
				$mine_row,
				array(
					'linked' => true,
					'tip'    => $modal
						? /* translators: %s: streaming service name */ __( 'Watch on %s', 'abh' )
						: /* translators: %s: streaming service name */ __( 'Someday on %s', 'abh' ),
				)
			)
			: '';
		if ( $modal ) {
			if ( $post < 1 && $tmdb_key !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
				$post = (int) abh_movie_post_id_from_tmdb( $tmdb_key );
			}
			$mine_html = function_exists( 'abh_nextup_mine_html' )
				? abh_nextup_mine_html( $post, $tmdb_key, $mine_row, $has_svcs, $services_url, $mine_rent_row )
				: '';
		}
		$aria       = $title;
		if ( $mine_row && function_exists( 'abh_member_stream_list_phrase' ) ) {
			$mine_names = array();
			foreach ( $mine_row as $svc ) {
				if ( ! empty( $svc['name'] ) ) {
					$mine_names[] = (string) $svc['name'];
				}
			}
			$mine_phrase = abh_member_stream_list_phrase( $mine_names );
			if ( $mine_phrase !== '' ) {
				$aria .= ' — ' . sprintf(
					/* translators: %s: service names */
					__( 'streaming on %s', 'abh' ),
					$mine_phrase
				);
			}
		}
		$box_attrs    = ( $entry > 0 ? ' data-entry-id="' . esc_attr( (string) $entry ) . '"' : '' ) . ( $tmdb !== '' ? ' data-tmdb="' . esc_attr( $tmdb ) . '"' : '' );
		$origin_label = '';
		if ( ! $picks ) {
			$watched_on = ! empty( $item['watched'] );
			$loved_on   = ! empty( $item['loved'] );
			$put_back       = isset( $item['put_back'] ) ? (string) $item['put_back'] : ( $watched_on ? 'watched' : 'someday' );
			$put_back_label = isset( $item['put_back_label'] ) ? (string) $item['put_back_label'] : ( $put_back === 'watched' ? 'Saw it' : ( $put_back === 'picks' ? 'Picks' : ( $put_back === 'none' ? 'Next up' : 'Someday Stack' ) ) );
			$origin_label   = isset( $item['origin_label'] ) ? (string) $item['origin_label'] : '';
			$confirm_msg    = isset( $item['confirm'] ) ? (string) $item['confirm'] : '';
			if ( ! in_array( $put_back, array( 'watched', 'someday', 'picks', 'featured', 'catalog', 'none' ), true ) ) {
				$put_back       = $watched_on ? 'watched' : 'someday';
				$put_back_label = $put_back === 'watched' ? 'Saw it' : 'Someday Stack';
			}
			if ( $origin_label === '' ) {
				$origin_label = $put_back === 'watched' ? 'From <em>Saw it</em>'
					: ( $put_back === 'picks' ? 'From <em>Picks for you</em>'
					: ( $put_back === 'featured' ? 'From <em>Featured</em>'
					: ( $put_back === 'catalog' ? 'From the <em>catalog</em>' : 'From <em>Someday Stack</em>' ) ) );
			}
			if ( $confirm_msg === '' ) {
				$confirm_msg = $put_back === 'watched' ? 'Remove from <em>Next Up</em>? This movie will stay on <em>Saw it</em>.'
					: ( $put_back === 'picks' ? 'Remove from <em>Next Up</em>? This movie will return to <em>Picks</em>.'
					: ( $put_back === 'featured' ? 'Remove from <em>Next Up</em>? This movie will leave your library.'
					: ( $put_back === 'catalog' ? 'Remove from <em>Next Up</em>? This movie will go to <em>Someday Stack</em>.'
					: 'Remove from <em>Next Up</em>? This movie will return to <em>Someday Stack</em>.' ) ) );
			}
			$origin_plain  = wp_strip_all_tags( $origin_label );
			$confirm_plain = wp_strip_all_tags( $confirm_msg );
			$box_attrs    .= ' data-queued="1" data-watched="' . ( $watched_on ? '1' : '0' ) . '" data-loved="' . ( $loved_on ? '1' : '0' ) . '"';
			$box_attrs    .= ' data-put-back="' . esc_attr( $put_back ) . '" data-put-back-label="' . esc_attr( $put_back_label ) . '"';
			$box_attrs    .= ' data-origin-label="' . esc_attr( $origin_plain ) . '" data-confirm="' . esc_attr( $confirm_plain ) . '" data-confirm-html="' . esc_attr( $confirm_msg ) . '"';
		}
		$box_class = 'abh-shelf-box';
		$spine     = abh_shelf_spine_paint( $poster, $post );
		$style     = array();
		if ( $spine ) {
			$box_attrs .= ' data-abh-spined="1"';
			$style[]    = '--abh-spine:rgb(' . (int) $spine['r'] . ',' . (int) $spine['g'] . ',' . (int) $spine['b'] . ')';
			$style[]    = '--abh-spine-ink:' . ( ! empty( $spine['light'] ) ? '#1a120c' : '#f4efe2' );
			if ( ! empty( $spine['light'] ) ) {
				$box_class .= ' is-light-sleeve';
			}
			if ( isset( $spine['fr'], $spine['fg'], $spine['fb'] ) ) {
				$box_class .= ' has-cover-frame';
				$style[]    = '--abh-frame:rgb(' . (int) $spine['fr'] . ',' . (int) $spine['fg'] . ',' . (int) $spine['fb'] . ')';
			}
		}
		if ( ! $picks ) {
			$wear_seed = $tmdb !== '' ? $tmdb : ( $post > 0 ? (string) $post : $title );
			$wear      = abh_shelf_wear_pick( $wear_seed );
			$style[]   = '--abh-wear:url("' . esc_url( $wear['cover'] ) . '")';
			$style[]   = '--abh-spine-wear:url("' . esc_url( $wear['spine'] ) . '")';
		}
		if ( $style ) {
			$box_attrs .= ' style="' . esc_attr( implode( ';', $style ) ) . '"';
		}
		$html .= '<span class="' . esc_attr( $box_class ) . '" aria-label="' . esc_attr( $aria ) . '"' . $box_attrs . '>';
		$html .= '<span class="abh-shelf-foot"></span>';
		$html .= '<span class="abh-shelf-case">';
		$html .= '<span class="abh-shelf-face abh-shelf-lid"></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-base"><span class="abh-shelf-wrap">' . $img . '</span></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-back"></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-right"><span class="abh-shelf-wrap">' . $img . '</span></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-spine">';
		$html .= '<span class="abh-shelf-wrap">' . $img . '</span>';
		$html .= '<span class="abh-shelf-spine-mark" aria-hidden="true"></span>';
		$html .= '<span class="abh-shelf-spine-label"><span class="abh-shelf-spine-label-text">' . esc_html( $title ) . '</span></span>';
		$html .= '<span class="abh-shelf-spine-vhs" aria-hidden="true"><svg viewBox="14 -1430 4177 1450" focusable="false"><path d="M1352 -1409 834 0H535L14 -1409H322L612 -504Q626 -460 644.5 -393.5Q663 -327 686 -238Q719 -363 733.5 -419Q748 -475 758 -504L1047 -1409ZM1828 -604V0H1533V-1409H1828V-848H2442V-1409H2737V0H2442V-604ZM4191 -406Q4191 -199 4037.5 -89.5Q3884 20 3587 20Q3052 20 2964 -367L3249 -414Q3278 -302 3362 -251.5Q3446 -201 3595 -201Q3750 -201 3827 -248Q3904 -295 3904 -389Q3904 -449 3869 -488Q3834 -527 3769 -553Q3737 -566 3675 -581.5Q3613 -597 3521 -616Q3415 -641 3355 -658.5Q3295 -676 3259 -692.5Q3223 -709 3189 -729Q3114 -774 3072 -849Q3030 -924 3030 -1036Q3030 -1227 3173.5 -1328.5Q3317 -1430 3591 -1430Q3853 -1430 3984.5 -1348Q4116 -1266 4154 -1077L3868 -1038Q3846 -1129 3778.5 -1175Q3711 -1221 3585 -1221Q3451 -1221 3384 -1179Q3317 -1137 3317 -1053Q3317 -998 3345.5 -963Q3374 -928 3430 -903Q3483 -879 3657 -842Q3758 -820 3831 -800.5Q3904 -781 3948 -763Q3992 -744 4026.5 -723Q4061 -702 4086 -678Q4137 -629 4164 -561.5Q4191 -494 4191 -406Z"/></svg></span>';
		$html .= '</span>';
		$html .= '<span class="abh-shelf-face abh-shelf-cover">';
		if ( $img !== '' ) {
			$html .= '<span class="abh-shelf-wrap" aria-hidden="true">' . $img . '</span>';
		}
		$preview = '';
		$trailer = '';
		if ( $picks || $modal ) {
			$preview = function_exists( 'abh_tmdb_overview_preview_html' ) ? abh_tmdb_overview_preview_html( $post, $tmdb ) : '';
			$trailer = isset( $item['trailer'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $item['trailer'] ) : '';
			if ( $trailer === '' && $post > 0 ) {
				$trailer = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post, 'cf_trailer_key', true ) );
			}
		}
		if ( $link !== '' ) {
			$html .= '<a class="abh-shelf-cover-link" href="' . esc_url( $link ) . '">';
		}
		if ( $poster !== '' ) {
			$html .= '<span class="abh-shelf-cover-frame">';
			$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" />';
			$html .= '</span>';
		} else {
			$html .= '<span class="abh-shelf-cover-frame"><span class="abh-shelf-noposter">' . esc_html( $title ) . '</span></span>';
		}
		if ( ! $picks ) {
			$html .= '<span class="abh-shelf-wear" aria-hidden="true"></span>';
			$html .= abh_shelf_cover_credits_html( $post, $title, $tmdb, $modal ? 52 : 38 );
		}
		if ( $link !== '' ) {
			$html .= '</a>';
		}
		if ( $picks || $modal ) {
			$html .= $preview;
		}
		if ( $picks || $modal ) {
			if ( $preview !== '' && $link !== '' ) {
				$cue_label = function_exists( 'abh_listing_cue_label' ) ? abh_listing_cue_label( $title ) : $title;
				$html .= '<a class="abh-taste-listing-cue" href="' . esc_url( $link ) . '" aria-label="' . esc_attr( $cue_label ) . '">';
				$html .= '<span aria-hidden="true">&hellip;</span>';
				$html .= '</a>';
			}
			if ( $trailer !== '' ) {
				$play_label = $title;
				if ( $year !== '' ) {
					$play_label .= ' (' . $year . ')';
				}
				$html .= '<button type="button" class="abh-taste-trailer" data-trailer="' . esc_attr( $trailer ) . '" aria-label="' . esc_attr( sprintf( 'Play trailer: %s', $play_label ) ) . '">';
				$html .= '<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><polygon points="8.2,5.8 18.2,12 8.2,18.2" fill="currentColor"/></svg>';
				$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( __( 'Trailer', 'abh' ) ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Trailer', 'abh' ) . '</span>';
				$html .= '</button>';
			}
		}
		$html .= '</span>';
		$tape_actions = '';
		if ( ! $picks && ! $modal ) {
			$tape_attrs    = ' data-tmdb="' . esc_attr( $tmdb ) . '" data-entry-id="' . esc_attr( (string) $entry ) . '"';
			$queue_attrs   = $tape_attrs . ' data-queued="0"';
			$tape_actions  = '<span class="abh-shelf-tape-actions">';
			if ( function_exists( 'abh_journal_icon_button' ) ) {
				$tape_actions .= abh_journal_icon_button( 'abh-icon-btn abh-shelf-return-someday', __( 'Someday', 'abh' ), 'bookmark', false, $tape_attrs );
				$tape_actions .= abh_journal_icon_button( 'abh-icon-btn abh-shelf-queue', __( 'Next Up', 'abh' ), 'queue', true, $queue_attrs );
				$tape_actions .= abh_journal_icon_button( 'abh-icon-btn abh-shelf-mark-watch', __( 'Saw it', 'abh' ), 'eye', ! empty( $watched_on ), $tape_attrs );
				$tape_actions .= abh_journal_icon_button( 'abh-icon-btn abh-shelf-heart abh-heart-watched', __( 'Saw it, loved it!', 'abh' ), 'heart', ! empty( $loved_on ), $tape_attrs );
			} else {
				$tape_actions .= '<button type="button" class="abh-icon-btn abh-shelf-return-someday" data-tmdb="' . esc_attr( $tmdb ) . '" data-entry-id="' . esc_attr( (string) $entry ) . '" aria-label="' . esc_attr__( 'Someday', 'abh' ) . '" aria-pressed="false">';
				$tape_actions .= $icon( 'bookmark' );
				$tape_actions .= '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Someday', 'abh' ) . '</span>';
				$tape_actions .= '</button>';
				$tape_actions .= '<button type="button" class="abh-icon-btn abh-shelf-queue abh-icon-btn-active" data-tmdb="' . esc_attr( $tmdb ) . '" data-entry-id="' . esc_attr( (string) $entry ) . '" data-queued="0" aria-label="' . esc_attr__( 'Next Up', 'abh' ) . '" aria-pressed="true">';
				$tape_actions .= $icon( 'queue' );
				$tape_actions .= '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Next Up', 'abh' ) . '</span>';
				$tape_actions .= '</button>';
				$tape_actions .= '<button type="button" class="abh-icon-btn abh-shelf-mark-watch' . ( ! empty( $watched_on ) ? ' abh-icon-btn-active' : '' ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-entry-id="' . esc_attr( (string) $entry ) . '" aria-label="' . esc_attr__( 'Saw it', 'abh' ) . '" aria-pressed="' . ( ! empty( $watched_on ) ? 'true' : 'false' ) . '">';
				$tape_actions .= $icon( 'eye' );
				$tape_actions .= '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Saw it', 'abh' ) . '</span>';
				$tape_actions .= '</button>';
				$tape_actions .= '<button type="button" class="abh-icon-btn abh-shelf-heart abh-heart-watched' . ( ! empty( $loved_on ) ? ' abh-icon-btn-active' : '' ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-entry-id="' . esc_attr( (string) $entry ) . '" aria-label="' . esc_attr__( 'Saw it, loved it!', 'abh' ) . '" aria-pressed="' . ( ! empty( $loved_on ) ? 'true' : 'false' ) . '">';
				$tape_actions .= $icon( 'heart' );
				$tape_actions .= '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Saw it, loved it!', 'abh' ) . '</span>';
				$tape_actions .= '</button>';
			}
			$tape_actions .= '</span>';
			$html .= '<svg class="abh-nextup-frame-bump" aria-hidden="true" focusable="false"><rect class="abh-nextup-frame-bump-gap" x="1" y="0" width="160" height="3"></rect><path fill="none" stroke="rgba(201,140,40,.5)" stroke-width="1" stroke-linejoin="round"></path></svg>';
			$html .= $tape_actions;
		}
		$html .= '</span>';
		if ( ! $picks ) {
			$caption  = '<span class="abh-shelf-caption"><span class="abh-shelf-name">' . esc_html( $title ) . '</span>';
			if ( $year !== '' ) {
				$caption .= '<span class="abh-shelf-year">' . esc_html( $year ) . '</span>';
			}
			if ( ! $modal ) {
				$caption .= abh_shelf_avail_markup( $item );
			}
			$caption .= '</span>';
			if ( $modal ) {
				$put_label = __( 'Remove', 'abh' );
				$put_aria  = __( 'Remove from Next up', 'abh' );
				$origin_tag = $put_back === 'watched' ? 'Saw it'
					: ( $put_back === 'picks' ? 'Picks'
					: ( $put_back === 'featured' ? 'Featured'
					: ( $put_back === 'catalog' ? 'Catalog' : 'Someday Stack' ) ) );
				// Cover → info card: title, muted provenance, one icon row, Remove pinned.
				$html .= '<div class="abh-nextup-info">';
				$html .= $caption;
				$html .= '<span class="abh-nextup-origin">from ' . esc_html( $origin_tag ) . '</span>';
				if ( $mine_html !== '' ) {
					$html .= $mine_html;
				}
				$html .= '<span class="abh-shelf-tape-actions abh-nextup-putback">';
				$html .= '<button type="button" class="abh-nextup-return" data-entry-id="' . esc_attr( (string) $entry ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr( $put_aria ) . '">';
				$html .= esc_html( $put_label );
				$html .= '</button>';
				$html .= '</span>';
				$html .= '</div>';
			} else {
				if ( $mine_html !== '' ) {
					$html .= $mine_html;
				}
				$html .= $caption;
			}
		}
		$html .= '</' . $box_tag . '>';
		if ( $picks ) {
			$actions_now = isset( $pos ) && strpos( $pos, 'is-picks-now' ) !== false;
			$html .= '<span class="abh-taste-actions"' . ( $actions_now ? '' : ' inert aria-hidden="true"' ) . '>';
			if ( $tmdb !== '' ) {
				if ( function_exists( 'abh_journal_icon_button' ) ) {
					$html .= abh_journal_icon_button( 'abh-icon-btn abh-taste-someday', __( 'Someday', 'abh' ), 'bookmark', false, ' data-tmdb="' . esc_attr( $tmdb ) . '"' );
					$html .= abh_journal_icon_button( 'abh-icon-btn abh-mystuff-queue', __( 'Next Up', 'abh' ), 'queue', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="1"' );
					$html .= abh_journal_icon_button( 'abh-icon-btn abh-mystuff-mark-watch', __( 'Saw it', 'abh' ), 'eye', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1"' );
					$html .= abh_journal_icon_button( 'abh-icon-btn abh-heart-watched', __( 'Saw it, loved it!', 'abh' ), 'heart', false, ' data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '"' );
				} else {
					$guest = ! is_user_logged_in();
					$gate = $guest ? ' abh-login-gate' : '';
					$html .= '<button type="button" class="abh-icon-btn abh-taste-someday' . $gate . '" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr( $guest ? __( 'Add to Someday Stack', 'abh' ) : __( 'Someday', 'abh' ) ) . '" aria-pressed="false">' . $icon( 'bookmark' ) . '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $guest ? __( 'Add to Someday Stack', 'abh' ) : __( 'Someday', 'abh' ) ) . '</span></button>';
					$html .= '<button type="button" class="abh-icon-btn abh-mystuff-queue' . $gate . '" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-queued="1" aria-label="' . esc_attr( $guest ? __( 'Add to Next Up', 'abh' ) : __( 'Next Up', 'abh' ) ) . '" aria-pressed="false">' . $icon( 'queue' ) . '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $guest ? __( 'Add to Next Up', 'abh' ) : __( 'Next Up', 'abh' ) ) . '</span></button>';
					$html .= '<button type="button" class="abh-icon-btn abh-mystuff-mark-watch' . $gate . '" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" data-watched="1" aria-label="' . esc_attr__( 'Saw it', 'abh' ) . '" aria-pressed="false">' . $icon( 'eye' ) . '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Saw it', 'abh' ) . '</span></button>';
					$html .= '<button type="button" class="abh-icon-btn abh-heart-watched' . $gate . '" data-entry-id="0" data-tmdb="' . esc_attr( $tmdb ) . '" aria-label="' . esc_attr__( 'Saw it, loved it!', 'abh' ) . '" aria-pressed="false">' . $icon( 'heart' ) . '<span class="abh-icon-tip" aria-hidden="true">' . esc_html__( 'Saw it, loved it!', 'abh' ) . '</span></button>';
				}
			}
			$html .= '</span>';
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
			$html .= '</div></div>';
		}
	}
	return $html;
}

function abh_shelf_markup( $context = 'page' ) {
	$is_header      = ( $context === 'header' );
	$is_home        = ( $context === 'home' );
	$is_picks_modal = ( $context === 'picks-modal' );
	$is_modal       = ( $context === 'modal' );
	$is_someday     = ( $context === 'someday' );
	$items          = ( $is_home || $is_picks_modal ) ? array() : abh_shelf_collect_items();
	$picks          = array();
	$show_picks     = false;
	$guest_picks    = false;
	if ( $is_home || $is_picks_modal ) {
		$picks       = abh_shelf_picks_items();
		$show_picks  = ! empty( $picks );
		$guest_picks = $show_picks && ! is_user_logged_in();
	}
	$next_href = abh_shelf_next_href();
	$html      = abh_shelf_assets();
	if ( $show_picks && function_exists( 'abh_taste_style' ) ) {
		$html .= abh_taste_style();
	}

	if ( ! $is_header && ! $is_home && ! $is_picks_modal && ! $is_modal && ! is_user_logged_in() ) {
		return '<p class="abh-shelf-empty">Sign in to see your shelf.</p>';
	}

	$wrap = 'abh-shelf';
	if ( $is_header ) {
		$wrap .= ' is-header';
	} elseif ( $is_home || $is_picks_modal ) {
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
	if ( is_user_logged_in() && ( $items || $show_picks || $is_modal ) ) {
		// Modal must stay sortable even when empty so the first Add→Remove
		// path can bind the Remove control after nextup_html is painted.
		if ( ( $items && ! $show_picks ) || $is_modal ) {
			$wrap .= ' is-sortable';
		}
		$sort_attr = ' data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '"';
	}
	$picks_at = count( $picks ) >= 5 ? 2 : ( count( $picks ) >= 3 ? 1 : 0 );
	if ( $show_picks && is_user_logged_in() ) {
		$picks_state = abh_home_picks_state( get_current_user_id() );
		$picks_at    = abh_home_picks_cursor_open( count( $picks ), (int) $picks_state['cursor'] );
	}
	if ( $show_picks ) {
		$sort_attr .= ' data-picks-at="' . esc_attr( (string) $picks_at ) . '" data-picks-keep="' . esc_attr( (string) abh_home_picks_keep() ) . '" data-picks-behind="' . esc_attr( (string) abh_home_picks_behind() ) . '"';
		if ( $guest_picks ) {
			$sort_attr .= ' data-picks-guest="1"';
		}
		if ( is_user_logged_in() && function_exists( 'abh_taste_library_owned' ) ) {
			$owned = abh_taste_library_owned( get_current_user_id() );
			$posts = array();
			$tmdbs = array();
			foreach ( (array) $owned['posts'] as $post ) {
				$post = (int) $post;
				if ( $post > 0 ) {
					$posts[] = (string) $post;
				}
			}
			foreach ( (array) $owned['tmdbs'] as $tmdb ) {
				$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
				if ( $tmdb !== '' ) {
					$tmdbs[] = (string) $tmdb;
				}
			}
			$queued_tmdbs = array();
			foreach ( isset( $owned['queued_tmdbs'] ) ? (array) $owned['queued_tmdbs'] : array() as $tmdb ) {
				$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
				if ( $tmdb !== '' ) {
					$queued_tmdbs[] = (string) $tmdb;
				}
			}
			if ( $posts ) {
				$sort_attr .= ' data-picks-skip="' . esc_attr( implode( ',', $posts ) ) . '"';
			}
			if ( $tmdbs ) {
				$sort_attr .= ' data-picks-skip-tmdb="' . esc_attr( implode( ',', $tmdbs ) ) . '"';
			}
			if ( $queued_tmdbs ) {
				$sort_attr .= ' data-picks-skip-queued="' . esc_attr( implode( ',', $queued_tmdbs ) ) . '"';
			}
		}
	}
	$html .= '<div class="' . $wrap . '"' . $sort_attr . ( $show_picks ? ' aria-labelledby="abh-front-picks-label"' : '' ) . '>';
	if ( $show_picks ) {
		$html .= function_exists( 'abh_front_section_label_html' )
			? abh_front_section_label_html( 'abh-front-picks-label', __( 'Picks', 'abh' ), '', false, 'picks', $is_picks_modal ? 'inactive' : ( $is_home ? 'front' : '' ) )
			: '<h2 id="abh-front-picks-label" class="abh-front-section-label">' . esc_html__( 'Picks', 'abh' ) . '</h2>';
	}

	if ( $is_home || $is_picks_modal ) {
		$html .= '<div class="abh-shelf-home-rail">';
		if ( $show_picks ) {
			$html .= '<svg class="abh-picks-frame-bump abh-picks-frame-bump-top" aria-hidden="true" focusable="false"><rect class="abh-picks-frame-bump-gap" x="1" y="0" height="2" fill="#1b2a34"></rect><path fill="none" stroke="rgba(201,140,40,.5)" stroke-width="1" stroke-linejoin="round"></path></svg>';
			$html .= '<svg class="abh-picks-frame-bump" aria-hidden="true" focusable="false"><rect class="abh-picks-frame-bump-gap" x="1" y="0" height="2" fill="#1b2a34"></rect><path fill="none" stroke="rgba(201,140,40,.5)" stroke-width="1" stroke-linejoin="round"></path></svg>';
		}
	}

	if ( $is_someday ) {
		$html .= '<p class="abh-shelf-label">' . esc_html__( 'Next Up', 'abh' ) . '</p>';
		$html .= '<div class="abh-shelf-someday-rail">';
	}

	if ( $show_picks ) {
		$html .= '<div class="abh-shelf-picks-block">';
		$html .= '<div class="abh-shelf-stage"><div class="abh-shelf-row">';
		$html .= abh_shelf_boxes_html( $picks, 'picks', $picks_at );
		if ( $guest_picks ) {
			$html .= abh_shelf_picks_join_html();
		}
		$html .= '<div class="abh-shelf-pick abh-shelf-picks-ghost is-picks-away" aria-hidden="true"></div>';
		$html .= '</div></div>';
		$html .= '<div class="abh-shelf-picks-tools">';
		$html .= '<button type="button" class="abh-shelf-picks-prev"' . ( count( $picks ) < 2 || $picks_at < 1 ? ' disabled' : '' ) . ' aria-label="' . esc_attr__( 'Previous', 'abh' ) . '"><span class="abh-shelf-picks-word">' . esc_html__( 'Previous', 'abh' ) . '</span></button>';
		$html .= '<button type="button" class="abh-shelf-picks-clear" aria-label="' . esc_attr__( 'Next', 'abh' ) . '"><span class="abh-shelf-picks-word">' . esc_html__( 'Next', 'abh' ) . '</span></button>';
		$html .= '</div>';
		$html .= '</div>';
	} elseif ( empty( $items ) ) {
		if ( $is_home || $is_picks_modal ) {
			if ( ! is_user_logged_in() ) {
				$html .= '<p class="abh-shelf-empty"><a href="' . esc_url( wp_login_url( $next_href ) ) . '">Sign in</a> to see Picks for me.</p>';
			} else {
				$picks_url = function_exists( 'abh_taste_page_url' ) ? abh_taste_page_url() : home_url( '/picks/' );
				$html .= '<p class="abh-shelf-empty">No picks right now. Answer a few questions or <a href="' . esc_url( $picks_url ) . '" data-abh-open-picks="1" aria-haspopup="dialog">open Picks for me</a>.</p>';
			}
		} else {
			if ( 'modal' === $context ) {
				$html .= '<div class="abh-nextup-empty"><strong>' . esc_html__( 'Next Up is empty', 'abh' ) . '</strong><span>' . esc_html__( 'Add films from the Library, or pull one back from the Someday Stack.', 'abh' ) . '</span></div>';
			} else {
				$html .= '<p class="abh-shelf-empty">' . esc_html__( 'Nothing in Next Up yet.', 'abh' ) . '</p>';
			}
		}
	} else {
		$html .= '<div class="abh-shelf-stage"><div class="abh-shelf-row">';
		$html .= abh_shelf_boxes_html( $items, $is_modal ? 'modal' : 'queue' );
		$html .= '</div></div>';
	}
	if ( $is_home || $is_picks_modal ) {
		$html .= '</div>';
	}
	if ( $is_someday ) {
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
		echo '#abh-nextup-modal{position:fixed;inset:0;z-index:100092;display:flex;align-items:center;justify-content:center;padding:12px 16px;background:rgba(6,12,16,.84);overflow:auto;}';
		echo '#abh-nextup-modal[hidden]{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-modal-frame{position:relative;box-sizing:border-box;width:min(1120px,100%);height:auto;max-height:calc(100dvh - 24px);margin:auto;}';
		echo '#abh-nextup-modal .abh-nextup-modal-card{position:relative;overflow:auto;display:flex;flex-direction:column;justify-content:flex-start;box-sizing:border-box;width:100%;height:auto;max-height:calc(100dvh - 24px);margin:0;padding:16px 40px 28px;border:1px solid rgba(201,140,40,.5);border-radius:16px;background:#13202a;box-shadow:0 24px 64px rgba(0,0,0,.55);}';
		echo '#abh-nextup-modal .abh-nextup-modal-heading{flex:0 0 auto;display:flex;flex-direction:column;align-items:center;margin:0 48px 2px;padding:2px 0 0;}';
		echo '#abh-nextup-modal .abh-nextup-modal-title{margin:0;padding:0;color:#F4C15A;font-size:1.1rem;font-weight:700;line-height:1.2;text-align:center;}';
		echo '#abh-nextup-modal .abh-nextup-modal-close{appearance:none;-webkit-appearance:none;position:absolute;top:10px;right:10px;z-index:80;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:0;line-height:0;cursor:pointer;pointer-events:auto;}';
		echo '#abh-nextup-modal .abh-nextup-modal-close svg{display:block;width:16px;height:16px;}';
		echo '#abh-nextup-modal .abh-nextup-modal-close:hover,#abh-nextup-modal .abh-nextup-modal-close:focus-visible{background:#F4C15A;color:#1a2a35;outline:none;}';
		echo '#abh-nextup-modal .abh-nextup-modal-stage{flex:0 0 auto;min-height:0;width:100%;display:flex;flex-direction:column;justify-content:flex-start;align-items:stretch;overflow:visible;padding:0;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal{width:100%;max-width:100%;margin:0;padding:0;--abh-vhs-w:196px;--abh-vhs-h:calc(var(--abh-vhs-w) * 119 / 66);--abh-vhs-d:calc(var(--abh-vhs-w) * 17 / 66);--abh-vhs-r:2px;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-stage{perspective:none;overflow:visible;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-row{display:grid;grid-template-columns:repeat(4,minmax(196px,208px));align-items:start;justify-content:center;gap:16px 8px;padding:10px 16px 28px 36px;width:100%;transform-style:flat;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box{display:flex;flex-direction:column;align-items:center;width:100%;min-width:0;height:auto;overflow:visible;perspective:1100px;perspective-origin:50% 42%;transform:none!important;transform-style:preserve-3d;touch-action:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-nextup-origin{display:block;box-sizing:border-box;width:100%;margin:2px 0 0;padding:0;color:#8a9aa6;font-size:.62rem;font-weight:500;letter-spacing:normal;line-height:1.25;text-align:center;text-transform:none;opacity:.7;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-nextup-origin em{font-style:italic;font-weight:500;}';
		echo '#abh-rich-confirm{position:fixed;inset:0;z-index:100120;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(6,12,16,.72);}';
		echo '#abh-rich-confirm[hidden]{display:none!important;}';
		echo '#abh-rich-confirm .abh-confirm-card{box-sizing:border-box;width:min(22rem,100%);margin:0;padding:22px 22px 18px;border:1px solid rgba(201,140,40,.45);border-radius:14px;background:#13202a;box-shadow:0 18px 48px rgba(0,0,0,.5);color:#e8eff4;}';
		echo '#abh-rich-confirm .abh-rich-confirm-title{margin:0 0 16px;padding:0;color:#e8eff4;font-size:1.05rem;font-weight:650;line-height:1.35;text-align:center;}';
		echo '#abh-rich-confirm .abh-rich-confirm-title em{font-style:italic;color:#F4C15A;}';
		echo '#abh-rich-confirm .abh-confirm-actions{display:flex;justify-content:center;gap:10px;flex-wrap:wrap;}';
		echo '#abh-rich-confirm .abh-confirm-cancel,#abh-rich-confirm .abh-confirm-ok{appearance:none;-webkit-appearance:none;min-width:5.5rem;min-height:40px;margin:0;padding:8px 16px;border-radius:999px;font:inherit;font-size:.9rem;font-weight:700;cursor:pointer;}';
		echo '#abh-rich-confirm .abh-confirm-cancel{border:1px solid rgba(238,244,248,.55);background:transparent;color:#eef4f8;}';
		echo '#abh-rich-confirm .abh-confirm-ok{border:1px solid #F4C15A;background:#F4C15A;color:#1a2a35;}';
		echo '#abh-nextup-modal .abh-shelf.is-sortable .abh-shelf-cover-link{cursor:grab;-webkit-user-drag:none;user-select:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-sortable.is-sorting .abh-shelf-cover-link,#abh-nextup-modal .abh-shelf.is-sortable .abh-shelf-box.is-dragging .abh-shelf-cover-link{cursor:grabbing;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:hover,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:focus,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:focus-within,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box.is-shelf-peek{z-index:8;transform:none!important;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-case{position:relative;inset:auto;width:var(--abh-vhs-w);height:var(--abh-vhs-h);max-width:100%;margin:0 auto;overflow:visible;border:0;border-radius:0;background:transparent;box-sizing:border-box;transform-style:preserve-3d;transform:rotateY(22deg);transform-origin:50% 100%;transition:transform .35s cubic-bezier(.2,.8,.2,1);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:hover .abh-shelf-case,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:focus .abh-shelf-case,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:focus-within .abh-shelf-case,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box.is-shelf-peek .abh-shelf-case{transform:rotateY(10deg) translateZ(16px);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover{overflow:hidden;border-radius:0 var(--abh-vhs-r) var(--abh-vhs-r) 0;box-shadow:1px 8px 18px rgba(0,0,0,.38);background:var(--abh-spine,#141414);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover .abh-shelf-wrap{display:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover-link{padding:2.2%;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover-frame{position:relative;inset:auto;width:100%;height:auto;aspect-ratio:2/3;box-shadow:none;background:var(--abh-spine,#141414);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box.has-cover-frame .abh-shelf-cover-frame{border:0;background:var(--abh-spine,#141414);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box.has-cover-frame .abh-shelf-cover-frame::after{content:"";position:absolute;inset:0;z-index:2;pointer-events:none;box-shadow:inset 0 0 0 2px var(--abh-frame);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover-frame img{object-fit:cover;object-position:center top;background:transparent;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover-chrome{display:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover-credits{margin-top:4px;min-height:16%;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover-credits-line{font-size:5.5px;line-height:1.18;white-space:nowrap;overflow:visible;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-cover::before{background:linear-gradient(90deg,rgba(0,0,0,.2) 0%,rgba(0,0,0,.05) 12%,transparent 28%),linear-gradient(180deg,rgba(0,0,0,.08) 0%,transparent 14%,transparent 88%,rgba(0,0,0,.1) 100%);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-spine .abh-shelf-wrap{display:none!important;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-spine{background:linear-gradient(90deg,rgba(0,0,0,.16) 0%,rgba(0,0,0,.06) 28%,rgba(0,0,0,.015) 58%,rgba(255,255,255,.05) 100%),var(--abh-spine);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-spine-mark{top:2%;width:72%;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-spine-label{inset:16% 1px 42px;background:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-spine-label-text{font-size:17.6px;letter-spacing:.08em;text-shadow:0 1px 2px rgba(0,0,0,.55);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-spine-vhs{bottom:5.2%;width:72%;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-lid{opacity:.92;background:linear-gradient(180deg,#2c2c2c 0%,#111 100%);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-foot{left:8%;right:4%;bottom:-14px;height:22px;background:radial-gradient(ellipse at center,rgba(0,0,0,.45) 0%,transparent 74%);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-caption{position:relative;z-index:5;max-width:var(--abh-vhs-w);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-nextup-mine{position:relative;z-index:5;max-width:100%;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-taste-trailer,#abh-nextup-modal .abh-shelf.is-modal .abh-taste-listing-cue{display:none!important;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-nextup-frame-bump{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-info .abh-nextup-putback{display:flex!important;position:relative;left:auto;bottom:auto;z-index:30;width:100%;max-width:100%;margin-top:auto;padding:8px 0 0;border-radius:0;background:none;box-shadow:none;-webkit-backdrop-filter:none;backdrop-filter:none;transform:none;isolation:isolate;pointer-events:auto;justify-content:center;gap:0;overflow:visible;}';
		echo '#abh-nextup-modal .abh-nextup-putback .abh-nextup-return{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;min-width:0;min-height:0;margin:0;padding:0;border:0;border-radius:0;background:transparent;color:#eef4f8;font:inherit;font-size:.82rem;font-weight:700;line-height:1.2;letter-spacing:.03em;text-align:center;text-decoration:underline;text-underline-offset:3px;cursor:pointer;box-shadow:none;transition:color .15s ease;}';
		echo '#abh-nextup-modal .abh-nextup-putback .abh-nextup-return:hover,#abh-nextup-modal .abh-nextup-putback .abh-nextup-return:focus-visible{background:transparent;border:0;color:#F4C15A;transform:none;outline:none;text-decoration:underline;text-underline-offset:3px;}';
		echo '#abh-nextup-modal .abh-nextup-putback .abh-nextup-return:disabled{opacity:.55;cursor:wait;pointer-events:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-case{z-index:1;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-caption,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:hover .abh-shelf-caption,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box:focus .abh-shelf-caption,#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box.is-shelf-peek .abh-shelf-caption{display:flex!important;flex-direction:row;flex-wrap:wrap;justify-content:center;align-items:baseline;gap:0 .4em;position:static;left:auto;right:auto;bottom:auto;margin:0;padding:0;width:100%;background:none;box-shadow:none;transform:none;opacity:1;visibility:visible;pointer-events:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-name{display:inline;color:#e8eff4;font-size:.8rem;font-weight:650;line-height:1.25;text-decoration:none;text-align:center;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-year{display:inline;margin:0;color:#6a8290;font-size:.72rem;font-weight:500;line-height:1.25;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-conjure-tile-pills{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-mine{display:flex;flex-direction:column;align-items:center;gap:4px;width:100%;max-width:100%;margin:0;text-align:center;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-row{align-items:stretch;}';
		echo '#abh-nextup-modal .abh-nextup-info{display:flex;flex:1 1 auto;flex-direction:column;align-items:center;box-sizing:border-box;width:100%;margin:6px 0 0;padding:8px 10px 8px;border:1px solid rgba(238,244,248,.08);border-radius:10px;background:#172833;cursor:pointer;transition:border-color .15s ease,background-color .15s ease;z-index:1;}';
		echo '#abh-nextup-modal .abh-nextup-info:hover{border-color:rgba(238,244,248,.2);background:#1b2f3c;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-nextup-info > .abh-shelf-caption{margin:0!important;padding-bottom:0;}';
		echo '#abh-nextup-modal .abh-nextup-info .abh-nextup-mine{margin:6px 0 0;padding-top:8px;border-top:1px solid rgba(238,244,248,.08);width:100%;}';
		echo '#abh-nextup-modal .abh-nextup-mine-stream{display:flex;flex-direction:column;align-items:center;gap:4px;width:100%;min-height:0;}';
		echo '#abh-nextup-modal .abh-nextup-mine-status,#abh-nextup-modal .abh-nextup-mine-media{width:100%;min-height:0;}';
		echo '#abh-nextup-modal .abh-nextup-mine-chips{display:flex;flex-wrap:nowrap;justify-content:center;align-items:center;gap:4px 6px;width:100%;}';
		echo '#abh-nextup-modal .abh-nextup-mine-chips-label{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-mine-more{display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;height:24px;min-width:24px;padding:0 5px;border:1px solid rgba(238,244,248,.14);border-radius:6px;background:rgba(238,244,248,.06);color:#8a9aa6;font-size:.6rem;font-weight:700;line-height:1;white-space:nowrap;cursor:default;flex:0 0 auto;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note{margin:0;color:#8a9aa6;font-size:.64rem;font-weight:500;line-height:1.3;text-align:center;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note--lead{color:#F4C15A;font-weight:650;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note--media{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note--media-empty{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note a{color:#F4C15A;font-weight:650;text-decoration:none;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note a:hover,#abh-nextup-modal .abh-nextup-mine-note a:focus-visible{color:#FFE08A;text-decoration:underline;text-underline-offset:2px;outline:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine{position:static;left:auto;right:auto;bottom:auto;z-index:1;display:flex;flex-wrap:nowrap;justify-content:center;align-items:center;gap:4px;width:100%;max-width:100%;height:auto;min-height:24px;margin:0;padding:1px 0;overflow:visible;transform:none;pointer-events:auto;background:none;box-shadow:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-chip{position:relative;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;width:24px;min-width:24px;max-width:24px;height:24px;padding:0;border-radius:6px;flex:0 0 24px;gap:0;overflow:hidden;border:1px solid rgba(238,244,248,.14);background:rgba(238,244,248,.08);box-shadow:none;color:#eef4f8;text-decoration:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-chip.is-mine{border-color:rgba(244,193,90,.7);box-shadow:0 0 0 1px rgba(244,193,90,.25);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-chip.is-disc{color:#c5d0d6;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-nextup-disc-icon{display:block;width:14px;height:14px;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-chip:not(:has(.abh-shelf-mine-logo)):not(.is-disc){width:auto;min-width:0;max-width:100%;padding:0 6px;flex:0 1 auto;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal a.abh-shelf-mine-chip:hover,#abh-nextup-modal .abh-shelf.is-modal a.abh-shelf-mine-chip:focus-visible{border-color:rgba(244,193,90,.55);outline:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-logo{display:block!important;width:16px!important;height:16px!important;max-width:16px!important;max-height:16px!important;flex:0 0 16px;border-radius:3px;object-fit:contain;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-name{display:inline;font-size:.6rem;font-weight:600;line-height:1;color:#d5dee4;white-space:nowrap;}';
		echo '#abh-nextup-modal .abh-taste-actions{display:none!important;}';
		echo 'body.abh-nextup-modal-open{overflow:hidden;}';
		echo '#abh-nextup-modal.is-closing{opacity:0;transition:opacity .18s ease;}';
		echo '#abh-nextup-modal .abh-nextup-nav{display:none;}';
		echo '#abh-nextup-modal .abh-nextup-prev,#abh-nextup-modal .abh-nextup-next{appearance:none;-webkit-appearance:none;display:flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(16,26,32,.72);color:#F4C15A;cursor:pointer;box-shadow:0 6px 16px rgba(0,0,0,.28);flex:0 0 36px;touch-action:manipulation;}';
		echo '#abh-nextup-modal .abh-nextup-prev::before,#abh-nextup-modal .abh-nextup-next::before{content:"";display:block;width:8px;height:8px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;}';
		echo '#abh-nextup-modal .abh-nextup-prev::before{transform:translateX(1px) rotate(135deg);}';
		echo '#abh-nextup-modal .abh-nextup-next::before{transform:translateX(-1px) rotate(-45deg);}';
		echo '#abh-nextup-modal .abh-nextup-prev:hover,#abh-nextup-modal .abh-nextup-next:hover,#abh-nextup-modal .abh-nextup-prev:focus-visible,#abh-nextup-modal .abh-nextup-next:focus-visible{background:#F4C15A;color:#141c22;outline:none;}';
		echo '#abh-nextup-modal .abh-nextup-prev:disabled,#abh-nextup-modal .abh-nextup-next:disabled{opacity:.35;cursor:default;background:rgba(16,26,32,.4);}';
		echo '#abh-nextup-modal .abh-nextup-nav-word{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}';
		echo '#abh-nextup-modal:not([hidden]) .abh-nextup-modal-card{animation:abh-nu-in .24s cubic-bezier(.2,.8,.2,1) both;}';
		echo '@keyframes abh-nu-in{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:none}}';
		echo '#abh-nextup-modal .abh-shelf-cover-link:focus-visible{outline:2px solid #F4C15A;outline-offset:3px;border-radius:4px;}';
		echo '#abh-nextup-modal .abh-nextup-modal-count{margin:4px 0 0;color:#8a9aa6;font-size:.78rem;font-weight:500;line-height:1.3;text-align:center;}';
		echo '#abh-nextup-modal .abh-nextup-modal-count:empty{display:none;}';
		echo '#abh-nextup-modal.is-queue-full .abh-nextup-modal-heading{margin-bottom:14px;padding:12px 18px 14px;border:1px solid rgba(244,193,90,.55);border-radius:12px;background:linear-gradient(180deg,rgba(244,193,90,.16),rgba(244,193,90,.05));box-shadow:0 10px 28px rgba(0,0,0,.28);}';
		echo '#abh-nextup-modal.is-queue-full .abh-nextup-modal-title{color:#F4C15A;font-size:1.35rem;font-weight:800;letter-spacing:.01em;text-shadow:0 1px 0 rgba(0,0,0,.35);}';
		echo '#abh-nextup-modal .abh-nextup-modal-full-msg{display:none;margin:8px 0 0;max-width:34rem;color:#e8eff4;font-size:.95rem;font-weight:600;line-height:1.45;text-align:center;white-space:pre-line;}';
		echo '#abh-nextup-modal.is-queue-full .abh-nextup-modal-full-msg{display:block;}';
		echo '#abh-nextup-modal.is-queue-full .abh-nextup-modal-count{display:none;}';
		/* Gold glow on Remove when Next Up is full — same cue as journal click-through. */
		echo '#abh-nextup-modal.is-queue-full .abh-nextup-putback .abh-nextup-return{position:relative;z-index:2;padding:4px 8px;border-radius:8px;color:#F4C15A;box-shadow:inset 0 0 0 1px rgba(244,193,90,.92),inset 0 0 10px rgba(244,193,90,.28),0 0 10px rgba(244,193,90,.22);animation:abh-nextup-queue-glow 1.7s ease-in-out infinite alternate;}';
		echo '@keyframes abh-nextup-queue-glow{from{box-shadow:inset 0 0 0 1px rgba(244,193,90,.7),inset 0 0 8px rgba(244,193,90,.18),0 0 6px rgba(244,193,90,.14)}to{box-shadow:inset 0 0 0 1px #F4C15A,inset 0 0 14px rgba(244,193,90,.4),0 0 12px rgba(244,193,90,.28)}}';
		echo '@media (prefers-reduced-motion:reduce){#abh-nextup-modal.is-queue-full .abh-nextup-putback .abh-nextup-return{animation:none}}';
		echo '#abh-nextup-modal .abh-nextup-empty{display:flex;flex-direction:column;align-items:center;gap:6px;max-width:320px;margin:32px auto;padding:22px 18px;border:1px solid rgba(238,244,248,.08);border-radius:12px;background:#172833;color:#9aa9b4;text-align:center;font-size:.85rem;line-height:1.45;}';
		echo '#abh-nextup-modal .abh-nextup-empty strong{color:#F4C15A;font-size:1rem;font-weight:700;}';
		echo '@media (prefers-reduced-motion:reduce){#abh-nextup-modal:not([hidden]) .abh-nextup-modal-card{animation:none;}#abh-nextup-modal.is-closing{transition:none;}}';
		echo '#abh-nextup-dock{position:relative;z-index:2;display:flex;align-items:center;margin:0;padding:0;border:0;background:transparent;overflow:visible;isolation:isolate;pointer-events:auto;}';
		echo '#abh-nextup-dock:hover,#abh-nextup-dock:focus-within{z-index:30;}';
		echo '#abh-nextup-dock .abh-nextup-dock-open{appearance:none;-webkit-appearance:none;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:0;margin:0;padding:0;border:0;border-radius:0;background:transparent;box-shadow:none;color:#141c22;font:inherit;cursor:pointer;position:relative;overflow:visible;outline:none;}';
		echo '#abh-nextup-dock .abh-nextup-dock-open:hover,#abh-nextup-dock .abh-nextup-dock-open:focus,#abh-nextup-dock .abh-nextup-dock-open:focus-visible{outline:none;}';
		echo '#abh-nextup-dock .abh-nextup-dock-posters{display:flex;align-items:center;gap:3px;border-radius:4px;overflow:visible;}';
		echo '#abh-nextup-dock .abh-nextup-dock-open:hover .abh-nextup-dock-posters,#abh-nextup-dock .abh-nextup-dock-open:focus-visible .abh-nextup-dock-posters{outline:2px solid #F4C15A;outline-offset:3px;}';
		echo '#abh-nextup-dock .abh-nextup-dock-posters img,#abh-nextup-dock .abh-nextup-dock-slot{display:block;width:26px;height:39px;margin:0;object-fit:cover;object-position:center;border:1px solid rgba(244,193,90,.55);border-radius:3px;box-shadow:0 1px 3px rgba(0,0,0,.35);background:#0c161c;box-sizing:border-box;flex:0 0 26px;min-width:26px;max-width:26px;transform-origin:center center;}';
		echo '#abh-nextup-dock.is-empty .abh-nextup-dock-posters{opacity:.9;}';
		echo '#abh-nextup-dock.is-pop .abh-nextup-dock-posters img.is-pulse{position:relative;z-index:2;animation:abh-nextup-card-pulse .6s cubic-bezier(.22,1.35,.32,1);}';
		echo '@keyframes abh-nextup-card-pulse{0%{transform:scale(1);filter:drop-shadow(0 0 0 transparent);border-color:rgba(244,193,90,.55)}32%{transform:scale(1.18);filter:drop-shadow(0 0 10px rgba(244,193,90,.9));border-color:#F4C15A}100%{transform:scale(1);filter:drop-shadow(0 0 0 transparent);border-color:rgba(244,193,90,.55)}}';
		echo '@media (prefers-reduced-motion:reduce){#abh-nextup-dock.is-pop .abh-nextup-dock-posters img.is-pulse{animation:none;}}';
		echo '@media screen and (max-width:720px){';
		echo '#abh-nextup-modal{padding:0;align-items:stretch;overflow:hidden;background:#13202a;}';
		echo '#abh-nextup-modal .abh-nextup-modal-frame{width:100%;max-width:100%;height:100dvh;max-height:100dvh;overflow:visible;margin:0;}';
		echo '#abh-nextup-modal .abh-nextup-modal-card{overflow:auto;-webkit-overflow-scrolling:touch;overscroll-behavior:contain;width:100%;height:100dvh;max-height:100dvh;margin:0;padding:calc(12px + env(safe-area-inset-top,0px)) 16px calc(16px + env(safe-area-inset-bottom,0px));border:0;border-radius:0;box-shadow:none;}';
		echo '#abh-nextup-modal .abh-nextup-info:hover{border-color:rgba(238,244,248,.08);background:#172833;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-chip{width:36px;min-width:36px;max-width:36px;height:36px;flex:0 0 36px;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-chip:not(:has(.abh-shelf-mine-logo)){width:auto;min-width:36px;height:36px;padding:0 10px;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-logo{width:26px!important;height:26px!important;max-width:26px!important;max-height:26px!important;flex:0 0 26px;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-mine-name{font-size:.72rem;color:#dfe7ec;}';
		echo '#abh-nextup-modal .abh-nextup-mine-note{font-size:.72rem;color:#b3c1cb;}';
		echo '#abh-nextup-modal .abh-nextup-mine-more{height:36px;font-size:.68rem;}';
		echo '#abh-nextup-modal .abh-nextup-modal-heading{margin:0 44px 8px;}';
		echo '#abh-nextup-modal .abh-nextup-modal-stage{overflow:visible;flex:none;width:100%;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal{width:100%;--abh-vhs-w:min(224px,calc(100vw - 120px));--abh-vhs-h:calc(var(--abh-vhs-w) * 119 / 66);--abh-vhs-d:calc(var(--abh-vhs-w) * 17 / 66);}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-row{display:flex;flex-direction:row;flex-wrap:nowrap;grid-template-columns:none;align-items:flex-start;justify-content:flex-start;gap:12px;box-sizing:border-box;width:100%;padding:24px 9% 20px;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;scroll-behavior:smooth;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch;scrollbar-width:none;-ms-overflow-style:none;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-row::-webkit-scrollbar{display:none;}';
		echo '@media (prefers-reduced-motion:reduce){#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-row{scroll-behavior:auto;}}';
		echo '#abh-nextup-modal .abh-nextup-nav{display:flex;align-items:center;justify-content:center;gap:10px;margin-top:auto;padding:6px 0 calc(6px + env(safe-area-inset-bottom,0px));position:sticky;bottom:0;z-index:20;background:linear-gradient(to top,#13202a 65%,rgba(19,32,42,0));}';
		echo '#abh-nextup-modal .abh-nextup-nav[hidden]{display:none!important;}';
		echo '#abh-nextup-modal .abh-nextup-dots{display:flex;justify-content:center;align-items:center;gap:2px;min-width:0;}';
		echo '#abh-nextup-modal .abh-nextup-dots .dot{appearance:none;-webkit-appearance:none;position:relative;width:28px;height:28px;margin:0;padding:0;border:0;background:transparent;cursor:pointer;touch-action:manipulation;}';
		echo '#abh-nextup-modal .abh-nextup-dots .dot::after{content:"";position:absolute;inset:10px;border-radius:50%;background:rgba(255,255,255,.3);transition:background .2s,transform .2s;}';
		echo '#abh-nextup-modal .abh-nextup-dots .dot.active::after{background:rgba(255,255,255,.92);transform:scale(1.15);}';
		echo '#abh-nextup-modal .abh-nextup-dots .dot:focus-visible{outline:2px solid #F4C15A;outline-offset:-4px;border-radius:50%;}';
		echo '#abh-nextup-modal .abh-nextup-empty{max-width:100%;margin:24px 0;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-box{flex:0 0 100%;width:100%;min-width:0;margin:0;scroll-snap-align:center;scroll-snap-stop:always;touch-action:pan-x pan-y;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-name{font-size:1rem;}';
		echo '#abh-nextup-modal .abh-shelf.is-modal .abh-shelf-year{font-size:.78rem;}';
		echo '#abh-nextup-modal .abh-nextup-info .abh-nextup-putback{margin-top:auto;padding-top:10px;}';
		echo '#abh-nextup-modal .abh-nextup-putback .abh-nextup-return{min-height:32px;padding:4px 2px;font-size:.85rem;}';
		echo '#abh-nextup-modal .abh-nextup-modal-close{width:44px;height:44px;top:8px;right:8px;}';
		echo '#abh-nextup-dock .abh-nextup-dock-open{touch-action:manipulation;min-width:44px;min-height:44px;justify-content:center;}';
		echo '#abh-nextup-dock .abh-nextup-dock-posters{gap:2px;}';
		echo '#abh-nextup-dock .abh-nextup-dock-posters img,#abh-nextup-dock .abh-nextup-dock-slot{width:18px;height:27px;margin:0;flex-basis:18px;min-width:18px;max-width:18px;}';
		echo '}';
		echo '</style>';
		echo '<div id="abh-nextup-modal" hidden>';
		echo '<div class="abh-nextup-modal-frame">';
		echo '<div class="abh-nextup-modal-card" role="dialog" aria-modal="true" tabindex="-1" aria-labelledby="abh-nextup-modal-title">';
		echo '<button type="button" class="abh-nextup-modal-close" aria-label="' . esc_attr__( 'Close', 'abh' ) . '">' . $close . '</button>';
		echo '<div class="abh-nextup-modal-heading">';
		echo '<h2 id="abh-nextup-modal-title" class="abh-nextup-modal-title">' . esc_html__( 'Next up', 'abh' ) . '</h2>';
		echo '<p class="abh-nextup-modal-count" aria-live="polite"></p>';
		echo '<p class="abh-nextup-modal-full-msg" hidden></p>';
		echo '</div>';
		echo '<div class="abh-nextup-modal-stage">';
		echo function_exists( 'abh_shelf_markup' ) ? abh_shelf_markup( 'modal' ) : '';
		echo '</div></div></div></div>';
		echo '<script>(function(){';
		echo 'var modal=document.getElementById("abh-nextup-modal");';
		echo 'if(!modal)return;';
		echo 'function layoutBumps(){var card=modal.querySelector(".abh-nextup-modal-card");modal.querySelectorAll(".abh-shelf-box").forEach(function(box){var frame=box.querySelector(".abh-shelf-case");var bump=frame&&frame.querySelector(".abh-nextup-frame-bump");var place=box.querySelector(".abh-shelf-tape-actions");var cover=frame&&frame.querySelector(".abh-shelf-cover");if(!frame||!bump||!place||!cover){if(bump)bump.style.visibility="hidden";return;}var buttons=place.querySelectorAll(".abh-icon-btn");if(!buttons.length){bump.style.visibility="hidden";return;}var fr=frame.getBoundingClientRect();var pr=cover.getBoundingClientRect();var icons=place.querySelectorAll(".abh-library-action-svg");var first=(icons[0]||buttons[0]).getBoundingClientRect();var last=(icons[icons.length-1]||buttons[buttons.length-1]).getBoundingClientRect();var borderBottom=parseFloat(getComputedStyle(frame).borderBottomWidth)||1;var pad=6;var w=Math.max(48,Math.round(last.right-first.left+pad*2));var top=pr.bottom-borderBottom;var h=Math.max(16,Math.round(last.bottom-top+pad));var left=first.left-pad-fr.left;bump.style.visibility="visible";bump.style.left=left+"px";bump.style.top=(top-fr.top)+"px";bump.style.transform="translateZ(calc(var(--abh-vhs-d) / 2 + 10px))";bump.style.margin="0";bump.style.width=w+"px";bump.style.height=h+"px";bump.setAttribute("viewBox","0 0 "+w+" "+h);bump.setAttribute("width",String(w));bump.setAttribute("height",String(h));var x0=0.5,x1=w-0.5,y0=0.5,y1=h-0.5;var r=Math.min(18,Math.max(0,y1-y0),(x1-x0)/2);var path=bump.querySelector("path");if(path){path.setAttribute("d","M "+x0+" "+y0+" V "+(y1-r)+" A "+r+" "+r+" 0 0 0 "+(x0+r)+" "+y1+" H "+(x1-r)+" A "+r+" "+r+" 0 0 0 "+x1+" "+(y1-r)+" V "+y0);}var gap=bump.querySelector(".abh-nextup-frame-bump-gap");if(gap){gap.setAttribute("x","1");gap.setAttribute("y","0");gap.setAttribute("width",String(Math.max(0,w-2)));gap.setAttribute("height","3");gap.setAttribute("fill",(card&&getComputedStyle(card).backgroundColor)||"#13202a");}});};';
		echo 'function equalizeInfo(){var panels=modal.querySelectorAll(".abh-nextup-info");Array.prototype.forEach.call(panels,function(el){el.style.minHeight="";});if(panels.length<2)return;var max=0;Array.prototype.forEach.call(panels,function(el){max=Math.max(max,el.getBoundingClientRect().height);});if(max<1)return;var px=Math.ceil(max)+"px";Array.prototype.forEach.call(panels,function(el){el.style.minHeight=px;});}';
		echo 'function open(){if(window.abhPaintNextUpDock)window.abhPaintNextUpDock();modal.classList.remove("is-closing");updateCount();modal.hidden=false;document.body.classList.add("abh-nextup-modal-open");if(window.abhShelfPaint)window.abhShelfPaint();var card=modal.querySelector(".abh-nextup-modal-card");if(card)card.focus();requestAnimationFrame(function(){var t=nuTrack();if(t)t.scrollLeft=0;updateCount();equalizeInfo();layoutBumps();requestAnimationFrame(function(){equalizeInfo();layoutBumps();});});}';
		echo 'function close(){if(modal.hidden||modal.classList.contains("is-closing"))return;if(typeof window.abhClearQueueFullPending==="function")window.abhClearQueueFullPending();if(window.abhPaintNextUpDock)window.abhPaintNextUpDock();modal.classList.add("is-closing");setTimeout(function(){modal.hidden=true;modal.classList.remove("is-closing");document.body.classList.remove("abh-nextup-modal-open");},180);}';
		echo 'function nuMobile(){return !!(window.matchMedia&&window.matchMedia("(max-width:720px)").matches);}';
		echo 'function nuTrack(){return modal.querySelector(".abh-shelf.is-modal .abh-shelf-row");}';
		echo 'function nuActive(){var t=nuTrack();if(!t)return 0;var bs=t.querySelectorAll(".abh-shelf-box");var mid=t.getBoundingClientRect().left+t.clientWidth/2,best=0,bd=1e9;Array.prototype.forEach.call(bs,function(b,i){var r=b.getBoundingClientRect(),d=Math.abs(r.left+r.width/2-mid);if(d<bd){bd=d;best=i;}});return best;}';
		echo 'var nuNav=document.createElement("div");nuNav.className="abh-nextup-nav";nuNav.hidden=true;var nuPrev=document.createElement("button");nuPrev.type="button";nuPrev.className="abh-nextup-prev";nuPrev.setAttribute("aria-label","Previous");nuPrev.innerHTML=\'<span class="abh-nextup-nav-word">Previous</span>\';var nuDots=document.createElement("div");nuDots.className="abh-nextup-dots";nuDots.setAttribute("aria-label","Card position");var nuNext=document.createElement("button");nuNext.type="button";nuNext.className="abh-nextup-next";nuNext.setAttribute("aria-label","Next");nuNext.innerHTML=\'<span class="abh-nextup-nav-word">Next</span>\';nuNav.appendChild(nuPrev);nuNav.appendChild(nuDots);nuNav.appendChild(nuNext);(modal.querySelector(".abh-nextup-modal-card")||modal).appendChild(nuNav);';
		echo 'function nuGo(dir){var t=nuTrack();if(!t)return;var bs=t.querySelectorAll(".abh-shelf-box");var n=bs.length;if(n<2)return;var a=nuActive();var next=Math.max(0,Math.min(n-1,a+dir));if(next===a)return;var cur=bs[next];if(cur)cur.scrollIntoView({behavior:"smooth",inline:"center",block:"nearest"});}';
		echo 'nuPrev.addEventListener("click",function(){nuGo(-1);});nuNext.addEventListener("click",function(){nuGo(1);});';
		echo 'function nuRenderDots(){var t=nuTrack();var bs=t?t.querySelectorAll(".abh-shelf-box"):[];var n=bs.length;nuNav.hidden=n<1;if(nuDots.children.length!==n){nuDots.innerHTML="";Array.prototype.forEach.call(bs,function(b,i){var d=document.createElement("button");d.type="button";d.className="dot";d.setAttribute("aria-label","Film "+(i+1)+" of "+n);d.addEventListener("click",function(){var tt=nuTrack();var cur=tt&&tt.querySelectorAll(".abh-shelf-box")[i];if(cur)cur.scrollIntoView({behavior:"smooth",inline:"center",block:"nearest"});});nuDots.appendChild(d);});}var a=nuActive();Array.prototype.forEach.call(nuDots.children,function(d,i){d.classList.toggle("active",i===a);if(i===a)d.setAttribute("aria-current","true");else d.removeAttribute("aria-current");});nuPrev.disabled=n<2||a<1;nuNext.disabled=n<2||a>=n-1;}';
		echo 'function updateCount(){var c=modal.querySelector(".abh-nextup-modal-count");if(!c)return;var n=modal.querySelectorAll(".abh-shelf-box").length;nuRenderDots();if(!n){c.textContent="";return;}if(nuMobile()){c.textContent=(nuActive()+1)+" of "+n;return;}var dock=document.getElementById("abh-nextup-dock");var limit=parseInt(dock&&dock.getAttribute("data-slots")||"4",10)||4;c.textContent=n+" of "+limit;}';
		echo 'window.abhUpdateNextUpCount=updateCount;';
		echo 'window.abhLibraryAjax=window.abhLibraryAjax||' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';';
		echo 'window.abhLibraryNonce=window.abhLibraryNonce||' . wp_json_encode( wp_create_nonce( 'abh_library' ) ) . ';';
		echo 'var nuSyncT=null;modal.addEventListener("scroll",function(e){if(e.target&&e.target.classList&&e.target.classList.contains("abh-shelf-row")){clearTimeout(nuSyncT);nuSyncT=setTimeout(updateCount,80);}},true);';
		echo 'window.abhOpenNextUpModal=open;';
		echo 'var nuCard=modal.querySelector(".abh-nextup-modal-card");var nuSy=null,nuSt=0,nuSx=0,nuStx=0;if(nuCard){nuCard.addEventListener("touchstart",function(e){if(window.innerWidth>720||nuCard.scrollTop>0||e.touches.length!==1){nuSy=null;return;}nuSy=e.touches[0].clientY;nuSt=nuSy;nuSx=e.touches[0].clientX;nuStx=nuSx;},{passive:true});nuCard.addEventListener("touchmove",function(e){if(nuSy!==null){nuSt=e.touches[0].clientY;nuStx=e.touches[0].clientX;}},{passive:true});nuCard.addEventListener("touchend",function(){if(nuSy===null)return;var d=nuSt-nuSy;var dx=Math.abs(nuStx-nuSx);nuSy=null;if(d>90&&dx<d/2)close();},{passive:true});}';
		echo 'window.abhPaintNextUpDock=function(){var dock=document.getElementById("abh-nextup-dock");if(!dock)return;var box=dock.querySelector(".abh-nextup-dock-posters");if(!box)return;var limit=parseInt(dock.getAttribute("data-slots")||"4",10)||4;var old=[];box.querySelectorAll("img").forEach(function(img){old.push(img.getAttribute("src")||"");});var prev=parseInt(dock.getAttribute("data-count")||String(old.length),10);if(isNaN(prev))prev=old.length;var posters=[];modal.querySelectorAll(".abh-shelf-box").forEach(function(tape){var img=tape.querySelector(".abh-shelf-cover-frame img");var src=img&&(img.getAttribute("src")||"");if(src)posters.push(src);});var i,n=Math.min(posters.length,limit),added=[];for(i=0;i<n;i++){if(old.indexOf(posters[i])<0)added.push(i);}if(n>prev&&!added.length)added.push(Math.max(0,n-1));var pulse=n>prev||added.length>0;box.innerHTML="";for(i=0;i<limit;i++){if(i<n){var pic=document.createElement("img");pic.src=posters[i];pic.alt="";pic.width=44;pic.height=66;if(pulse&&added.indexOf(i)>=0)pic.className="is-pulse";box.appendChild(pic);}else{var slot=document.createElement("span");slot.className="abh-nextup-dock-slot is-empty";box.appendChild(slot);}}dock.setAttribute("data-count",String(n));dock.classList.toggle("is-empty",n<1);var badge=dock.querySelector(".abh-header-icon-badge");if(badge){badge.textContent=String(n);badge.hidden=n<1;}var popBox=dock.querySelector(".abh-nextup-dock-pop-posters");if(popBox){popBox.innerHTML=box.innerHTML;}var compact=dock.querySelector(".abh-nextup-dock-compact");if(compact){compact.setAttribute("aria-label",n?("Next Up, "+n+" in queue"):"Next Up");}if(!pulse)return;if(window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches)return;dock.classList.remove("is-pop");void dock.offsetWidth;dock.classList.add("is-pop");setTimeout(function(){if(dock)dock.classList.remove("is-pop");},620);};';
		echo 'function stampJournalWatch(a){if(!a||!a.getAttribute)return;var href=a.getAttribute("href")||"";if(!href||href==="#")return;try{var u=new URL(a.href,window.location.origin);if(u.searchParams.get("journal"))return;u.searchParams.set("journal","watch");a.setAttribute("href",u.pathname+u.search+u.hash);}catch(err){}}';
		echo 'modal.addEventListener("pointerdown",function(e){var a=e.target.closest("a.abh-shelf-cover-link");if(a&&modal.contains(a))stampJournalWatch(a);},true);';
		echo 'modal.addEventListener("click",function(e){var info=e.target.closest(".abh-nextup-info");if(!info||!modal.contains(info)||e.defaultPrevented)return;if(e.target.closest("a,button,input,select,textarea,label"))return;var box=info.closest(".abh-shelf-box");var a=box&&box.querySelector("a.abh-shelf-cover-link");if(!a)return;stampJournalWatch(a);a.click();});';
		echo 'document.addEventListener("click",function(e){var btn=e.target.closest("[data-abh-open-nextup]");if(btn){e.preventDefault();open();return;}if(e.target===modal||e.target.closest(".abh-nextup-modal-close")){e.preventDefault();close();}});';
		echo 'document.addEventListener("keydown",function(e){if(modal.hidden)return;if(e.key==="Escape"){close();return;}var dirs={ArrowRight:1,ArrowDown:1,ArrowLeft:-1,ArrowUp:-1};if(!dirs[e.key]||/^(INPUT|TEXTAREA|SELECT)$/.test((document.activeElement||{}).tagName||""))return;var links=modal.querySelectorAll("a.abh-shelf-cover-link");if(!links.length)return;var idx=Array.prototype.indexOf.call(links,document.activeElement);var next=idx<0?(dirs[e.key]>0?0:links.length-1):Math.max(0,Math.min(links.length-1,idx+dirs[e.key]));e.preventDefault();links[next].focus();links[next].scrollIntoView({block:"nearest",inline:"center",behavior:"smooth"});});';
		echo 'document.addEventListener("abh-shelf-rows-updated",function(){if(window.abhPaintNextUpDock)window.abhPaintNextUpDock();updateCount();if(!modal.hidden){equalizeInfo();layoutBumps();}});';
		echo 'window.addEventListener("resize",function(){if(!modal.hidden){equalizeInfo();layoutBumps();}});';
		echo '})();</script>';
	},
	40
);
