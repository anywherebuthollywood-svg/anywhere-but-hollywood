<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_PROFILE_COLLAGE_CAP', 99 );
define( 'ABH_PROFILE_COLLAGE_META', 'abh_profile_collage' );
define( 'ABH_PROFILE_COLLAGE_PAGE_W', 8.5 );
define( 'ABH_PROFILE_COLLAGE_PAGE_H', 11 );
define( 'ABH_PROFILE_COLLAGE_COVER_W', 1640 );
define( 'ABH_PROFILE_COLLAGE_COVER_H', 624 );

function abh_profile_collage_cover_h_pct() {
	return ABH_PROFILE_COLLAGE_COVER_H / ABH_PROFILE_COLLAGE_COVER_W * 100;
}

function abh_profile_collage_letter_h_pct() {
	return ABH_PROFILE_COLLAGE_PAGE_H / ABH_PROFILE_COLLAGE_PAGE_W * 100;
}

function abh_profile_collage_clamp_board_h( $h, $legacy = false ) {
	$min = abh_profile_collage_cover_h_pct();
	$max = abh_profile_collage_letter_h_pct() * 2;
	$h   = (float) $h;
	if ( $h <= 0 ) {
		$h = $legacy ? abh_profile_collage_letter_h_pct() : $min;
	}
	return max( $min, min( $max, round( $h, 3 ) ) );
}

function abh_profile_collage_frame_height_pct( $board_h = null ) {
	$board_h = $board_h === null ? abh_profile_collage_letter_h_pct() : (float) $board_h;
	if ( $board_h <= 0 ) {
		return 100.0;
	}
	return ( abh_profile_collage_cover_h_pct() / $board_h ) * 100;
}

function abh_profile_collage_clamp_frame_y( $y, $board_h = null ) {
	$max = max( 0, 100 - abh_profile_collage_frame_height_pct( $board_h ) );
	return max( 0, min( $max, round( (float) $y, 2 ) ) );
}

function abh_profile_collage_meta_decode( $raw ) {
	if ( is_string( $raw ) && $raw !== '' ) {
		$try = json_decode( $raw, true );
		$raw = is_array( $try ) ? $try : array();
	}
	if ( ! is_array( $raw ) ) {
		return array(
			'pins'      => array(),
			'frame_y'   => 0.0,
			'board_h'   => abh_profile_collage_cover_h_pct(),
			'auto'      => 1,
			'auto_full' => 0,
		);
	}
	$legacy = ! array_key_exists( 'board_h', $raw );
	if ( isset( $raw['pins'] ) && is_array( $raw['pins'] ) ) {
		$pins    = $raw['pins'];
		$frame_y = isset( $raw['frame_y'] ) ? $raw['frame_y'] : 0;
		$board_h = $legacy ? 0 : $raw['board_h'];
	} else {
		$pins    = $raw;
		$frame_y = 0;
		$board_h = 0;
		$legacy  = true;
	}
	$board_h = abh_profile_collage_clamp_board_h( $board_h, $legacy );
	$auto    = array_key_exists( 'auto', $raw ) ? ( ! empty( $raw['auto'] ) ? 1 : 0 ) : 0;
	return array(
		'pins'      => $pins,
		'frame_y'   => abh_profile_collage_clamp_frame_y( $frame_y, $board_h ),
		'board_h'   => $board_h,
		'auto'      => $auto,
		'auto_full' => ! empty( $raw['auto_full'] ) ? 1 : 0,
	);
}

function abh_profile_collage_enabled() {
	return true;
}

function abh_profile_collage_read( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true );
	$meta = abh_profile_collage_meta_decode( $raw );
	return abh_profile_collage_normalize( $meta['pins'] );
}

function abh_profile_collage_frame_y( $user_id ) {
	$raw  = get_user_meta( (int) $user_id, ABH_PROFILE_COLLAGE_META, true );
	$meta = abh_profile_collage_meta_decode( $raw );
	return $meta['frame_y'];
}

function abh_profile_collage_board_h( $user_id ) {
	if ( ! abh_profile_collage_has_saved( $user_id ) ) {
		return abh_profile_collage_cover_h_pct();
	}
	$raw  = get_user_meta( (int) $user_id, ABH_PROFILE_COLLAGE_META, true );
	$meta = abh_profile_collage_meta_decode( $raw );
	return $meta['board_h'];
}

function abh_profile_collage_pin_h_pct( $pin, $board_h ) {
	$board_h = (float) $board_h;
	$w       = isset( $pin['w'] ) ? (float) $pin['w'] : 0;
	if ( $board_h <= 0 || $w <= 0 ) {
		return 0.0;
	}
	$page_ar = 100 / $board_h;
	$kind    = isset( $pin['kind'] ) && $pin['kind'] === 'still' ? 'still' : 'poster';
	return $kind === 'still' ? $w * ( 9 / 16 ) * $page_ar : $w * 1.5 * $page_ar;
}

function abh_profile_collage_content_bottom_pct( $pins, $board_h ) {
	$bottom = 0.0;
	foreach ( (array) $pins as $pin ) {
		if ( empty( $pin['placed'] ) ) {
			continue;
		}
		$y      = isset( $pin['y'] ) ? (float) $pin['y'] : 0;
		$bottom = max( $bottom, $y + abh_profile_collage_pin_h_pct( $pin, $board_h ) );
	}
	return $bottom;
}

function abh_profile_collage_view_h( $pins, $board_h, $mode = 'page', $frame_y = 0 ) {
	$board_h = (float) $board_h;
	$cover   = abh_profile_collage_cover_h_pct();
	if ( $board_h <= 0 ) {
		return $cover;
	}
	$bottom = abh_profile_collage_content_bottom_pct( $pins, $board_h );
	$pad    = 1.25;
	if ( $mode === 'profile' ) {
		$frame_y = (float) $frame_y;
		$frame_h = abh_profile_collage_frame_height_pct( $board_h );
		$visible = min( $frame_y + $frame_h, max( $bottom, $frame_y ) ) - $frame_y;
		$view_h  = ( $visible / 100 ) * $board_h + $pad;
		return max( 8, min( $cover, round( $view_h, 3 ) ) );
	}
	$view_h = ( $bottom / 100 ) * $board_h + $pad;
	return max( 8, min( $board_h, round( $view_h, 3 ) ) );
}

function abh_profile_collage_write( $user_id, $pins, $frame_y = null, $board_h = null, $flags = array() ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$prev = abh_profile_collage_meta_decode( get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true ) );
	$pins = abh_profile_collage_normalize( $pins );
	if ( $board_h === null ) {
		$board_h = abh_profile_collage_board_h( $user_id );
	}
	$board_h = abh_profile_collage_clamp_board_h( $board_h );
	if ( $frame_y === null ) {
		$frame_y = abh_profile_collage_frame_y( $user_id );
	}
	$flags     = is_array( $flags ) ? $flags : array();
	$auto      = array_key_exists( 'auto', $flags ) ? ( ! empty( $flags['auto'] ) ? 1 : 0 ) : 0;
	$auto_full = array_key_exists( 'auto_full', $flags )
		? ( ! empty( $flags['auto_full'] ) ? 1 : 0 )
		: (int) $prev['auto_full'];
	update_user_meta(
		$user_id,
		ABH_PROFILE_COLLAGE_META,
		wp_json_encode(
			array(
				'pins'      => $pins,
				'frame_y'   => abh_profile_collage_clamp_frame_y( $frame_y, $board_h ),
				'board_h'   => $board_h,
				'auto'      => $auto,
				'auto_full' => $auto_full,
			)
		)
	);
	return $pins;
}

function abh_profile_collage_has_saved( $user_id ) {
	$raw = get_user_meta( (int) $user_id, ABH_PROFILE_COLLAGE_META, true );
	return $raw !== '' && $raw !== false && $raw !== null;
}

function abh_profile_collage_is_auto( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return false;
	}
	if ( ! abh_profile_collage_has_saved( $user_id ) ) {
		return true;
	}
	$meta = abh_profile_collage_meta_decode( get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true ) );
	return ! empty( $meta['auto'] ) && empty( $meta['auto_full'] );
}

function abh_profile_collage_layout_unlocked( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return true;
	}
	if ( ! abh_profile_collage_has_saved( $user_id ) ) {
		return true;
	}
	$meta = abh_profile_collage_meta_decode( get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true ) );
	return ! empty( $meta['auto'] );
}

function abh_profile_collage_random_frame_y( $pins, $board_h ) {
	$board_h = (float) $board_h;
	$frame_h = abh_profile_collage_frame_height_pct( $board_h );
	$bottom  = abh_profile_collage_content_bottom_pct( $pins, $board_h );
	$max     = abh_profile_collage_clamp_frame_y( min( 100 - $frame_h, $bottom - $frame_h ), $board_h );
	if ( $max <= 0 ) {
		return 0.0;
	}
	return round( $max * ( wp_rand( 0, 10000 ) / 10000 ), 2 );
}

function abh_profile_collage_display_frame_y( $user_id, $pins = null, $board_h = null ) {
	$board_h = $board_h === null ? abh_profile_collage_board_h( $user_id ) : (float) $board_h;
	if ( ! abh_profile_collage_layout_unlocked( $user_id ) ) {
		return abh_profile_collage_frame_y( $user_id );
	}
	if ( $pins === null ) {
		$pins = abh_profile_collage_read( $user_id );
	}
	return abh_profile_collage_random_frame_y( $pins, $board_h );
}

function abh_profile_collage_movie_stills( $post_id, $limit = 2 ) {
	$post_id = (int) $post_id;
	$limit   = max( 1, (int) $limit );
	if ( $post_id < 1 ) {
		return array();
	}
	$unpublished = function_exists( 'abh_writeup_is_unpublished' ) && abh_writeup_is_unpublished( $post_id );
	if ( function_exists( 'abh_movie_ensure_catalog_stills' ) && ( $unpublished || ( function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $post_id ) ) ) ) {
		abh_movie_ensure_catalog_stills( $post_id );
	}
	$gallery = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $post_id ) : array();
	if ( ! $gallery ) {
		$ids = get_post_meta( $post_id, 'abh_fb_image_ids', true );
		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				$gallery[] = array( 'type' => 'id', 'id' => (int) $id );
			}
		}
	}
	$out = array();
	foreach ( $gallery as $entry ) {
		if ( $unpublished && function_exists( 'abh_writeup_gallery_item' ) ) {
			$item = abh_writeup_gallery_item( $entry );
			if ( ! is_array( $item ) || empty( $item['type'] ) || $item['type'] !== 'tmdb' ) {
				continue;
			}
		}
		$full = '';
		if ( function_exists( 'abh_writeup_gallery_item_urls' ) ) {
			$urls = abh_writeup_gallery_item_urls( $entry, 'w780', 'w1280' );
			$full = isset( $urls['full'] ) ? (string) $urls['full'] : '';
			if ( $full === '' && ! empty( $urls['thumb'] ) ) {
				$full = (string) $urls['thumb'];
			}
		}
		if ( $full === '' && isset( $entry['type'] ) && $entry['type'] === 'id' && function_exists( 'abh_movie_gallery_image_url' ) ) {
			$full = abh_movie_gallery_image_url( (int) $entry['id'], 'large' );
		}
		$src = abh_profile_collage_src_ok( $full );
		if ( $src !== '' ) {
			$out[] = $src;
		}
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

function abh_profile_collage_library_images( $user_id, $still_limit = 6, $movie_limit = 80 ) {
	$user_id     = (int) $user_id;
	$still_limit = max( 1, (int) $still_limit );
	$movie_limit = max( 1, (int) $movie_limit );
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	$queries = array(
		array(
			'user_id'  => $user_id,
			'watched'  => '0',
			'sort'     => 'recent',
			'page'     => 1,
			'per_page' => $movie_limit,
		),
		array(
			'user_id'  => $user_id,
			'watched'  => 'saved',
			'sort'     => 'recent',
			'page'     => 1,
			'per_page' => $movie_limit,
		),
		array(
			'user_id'  => $user_id,
			'watched'  => '1',
			'sort'     => 'recent',
			'page'     => 1,
			'per_page' => $movie_limit,
		),
	);
	$out  = array();
	$seen = array();
	foreach ( $queries as $query ) {
		$data = abh_library_query( $query );
		foreach ( isset( $data['items'] ) ? $data['items'] : array() as $row ) {
			$tmdb    = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
			$post_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
			if ( $post_id < 1 && isset( $row['post_id'] ) ) {
				$post_id = (int) $row['post_id'];
			}
			$got = false;
			foreach ( abh_profile_collage_movie_stills( $post_id, $still_limit ) as $still ) {
				if ( ! empty( $seen[ $still ] ) ) {
					continue;
				}
				$seen[ $still ] = true;
				$got            = true;
				$out[]          = array(
					'tmdb_id' => $tmdb,
					'src'     => $still,
					'kind'    => 'still',
				);
			}
			if ( $got || $post_id < 1 ) {
				continue;
			}
			$back = abh_profile_collage_src_ok( get_post_meta( $post_id, 'cf_backdrop_url', true ) );
			if ( $back !== '' && empty( $seen[ $back ] ) ) {
				$seen[ $back ] = true;
				$out[]         = array(
					'tmdb_id' => $tmdb,
					'src'     => $back,
					'kind'    => 'still',
				);
			}
		}
	}
	return $out;
}

function abh_profile_collage_default( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	$data = abh_library_query(
		array(
			'user_id'  => $user_id,
			'sort'     => 'recent',
			'page'     => 1,
			'per_page' => 80,
		)
	);
	$movies = isset( $data['items'] ) ? $data['items'] : array();
	usort(
		$movies,
		function ( $a, $b ) {
			$ra = isset( $a['rating'] ) ? (int) $a['rating'] : 0;
			$rb = isset( $b['rating'] ) ? (int) $b['rating'] : 0;
			if ( $ra !== $rb ) {
				return $rb - $ra;
			}
			$ca = isset( $a['created_at'] ) ? (string) $a['created_at'] : '';
			$cb = isset( $b['created_at'] ) ? (string) $b['created_at'] : '';
			return strcmp( $cb, $ca );
		}
	);
	$stills  = array();
	$posters = array();
	foreach ( $movies as $row ) {
		$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		$rate = isset( $row['rating'] ) ? (int) $row['rating'] : 0;
		if ( $rate >= 5 ) {
			$score = 100;
		} elseif ( $rate >= 4 ) {
			$score = 70;
		} elseif ( $rate >= 3 ) {
			$score = 25;
		} elseif ( $rate >= 1 ) {
			$score = 8;
		} else {
			$score = 1;
		}
		$poster = isset( $row['poster'] ) ? abh_profile_collage_src_ok( $row['poster'] ) : '';
		if ( $poster !== '' ) {
			$posters[] = array(
				'tmdb_id' => $tmdb,
				'src'     => $poster,
				'score'   => $score,
				'kind'    => 'poster',
			);
		}
		$post_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		if ( $post_id < 1 && isset( $row['post_id'] ) ) {
			$post_id = (int) $row['post_id'];
		}
		foreach ( abh_profile_collage_movie_stills( $post_id, 2 ) as $still ) {
			$stills[] = array(
				'tmdb_id' => $tmdb,
				'src'     => $still,
				'score'   => $score + 8,
				'kind'    => 'still',
			);
		}
	}
	usort(
		$stills,
		function ( $a, $b ) {
			return (int) $b['score'] - (int) $a['score'];
		}
	);
	usort(
		$posters,
		function ( $a, $b ) {
			return (int) $b['score'] - (int) $a['score'];
		}
	);
	$slots = array(
		array( 'prefer' => 'still', 'x' => -4, 'y' => -16, 'w' => 50, 'z' => 1 ),
		array( 'prefer' => 'poster', 'x' => 70, 'y' => -8, 'w' => 24, 'z' => 2 ),
		array( 'prefer' => 'still', 'x' => 40, 'y' => -6, 'w' => 34, 'z' => 3 ),
		array( 'prefer' => 'still', 'x' => 36, 'y' => 28, 'w' => 36, 'z' => 4 ),
		array( 'prefer' => 'poster', 'x' => 2, 'y' => 22, 'w' => 16, 'z' => 5 ),
		array( 'prefer' => 'poster', 'x' => 78, 'y' => 34, 'w' => 18, 'z' => 6 ),
	);
	$take = function ( &$pool ) {
		while ( $pool ) {
			$item = array_shift( $pool );
			if ( is_array( $item ) && ! empty( $item['src'] ) ) {
				return $item;
			}
		}
		return null;
	};
	$used = array();
	$pins = array();
	foreach ( $slots as $slot ) {
		$item = null;
		if ( $slot['prefer'] === 'still' ) {
			$item = $take( $stills );
			if ( ! $item ) {
				$item = $take( $posters );
			}
		} else {
			$item = $take( $posters );
			if ( ! $item ) {
				$item = $take( $stills );
			}
		}
		if ( ! $item || isset( $used[ $item['src'] ] ) ) {
			continue;
		}
		$used[ $item['src'] ] = true;
		$kind = ! empty( $item['kind'] ) ? $item['kind'] : $slot['prefer'];
		$x    = (float) $slot['x'];
		$y    = (float) $slot['y'];
		$pins[] = array(
			'id'      => 'pin' . substr( sha1( $item['src'] ), 0, 10 ),
			'tmdb_id' => $item['tmdb_id'],
			'src'     => $item['src'],
			'kind'    => $kind,
			'placed'  => 1,
			'x'       => $x,
			'y'       => $y,
			'w'       => $kind === 'still' ? $slot['w'] : min( 24, (float) $slot['w'] ),
			'z'       => $slot['z'],
		);
	}
	return abh_profile_collage_normalize( $pins );
}

function abh_profile_collage_editor_parts( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! ( $user instanceof WP_User ) ) {
		return array( 'board' => '', 'shelf' => '' );
	}
	$pins  = abh_profile_collage_resolve( $user_id, abh_profile_collage_read( $user_id ) );
	$board = '';
	$shelf = '';
	$total = count( $pins );
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['placed'] ) ) {
			$board .= abh_profile_collage_pin_html( $pin, true );
		} else {
			$shelf .= abh_profile_collage_shelf_item_html( $pin, true );
		}
	}
	return array(
		'board' => $board,
		'shelf' => $shelf,
		'total' => $total,
		'cap'     => (int) ABH_PROFILE_COLLAGE_CAP,
		'frame_y' => abh_profile_collage_frame_y( $user_id ),
		'board_h' => abh_profile_collage_board_h( $user_id ),
	);
}

function abh_profile_collage_clear_board( $user_id ) {
	$pins = abh_profile_collage_read( $user_id );
	foreach ( $pins as $i => $pin ) {
		$pins[ $i ]['placed'] = 0;
	}
	return abh_profile_collage_write( $user_id, $pins );
}

function abh_profile_collage_random_board( $user_id, $pins = null ) {
	$pins = is_array( $pins ) ? abh_profile_collage_normalize( $pins ) : abh_profile_collage_read( $user_id );
	$total = count( $pins );
	$room  = ABH_PROFILE_COLLAGE_CAP - $total;
	if ( $room < 1 ) {
		return abh_profile_collage_cap_error( true );
	}
	$used = array();
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['src'] ) ) {
			$used[ $pin['src'] ] = true;
		}
		if ( ! empty( $pin['tmdb_id'] ) && ( empty( $pin['kind'] ) || $pin['kind'] === 'poster' ) ) {
			$used[ 'poster:' . $pin['tmdb_id'] ] = true;
		}
	}
	$pool = abh_profile_collage_library_images( $user_id, 4, 200 );
	shuffle( $pool );
	$take  = min( 12, $room );
	$added = array();
	foreach ( $pool as $item ) {
		if ( count( $added ) >= $take ) {
			break;
		}
		if ( ! is_array( $item ) || empty( $item['src'] ) ) {
			continue;
		}
		$kind = ! empty( $item['kind'] ) && $item['kind'] === 'still' ? 'still' : '';
		if ( $kind !== 'still' ) {
			continue;
		}
		if ( isset( $used[ $item['src'] ] ) ) {
			continue;
		}
		$used[ $item['src'] ] = true;
		$added[]              = array(
			'id'      => 'pin' . substr( sha1( $item['src'] . wp_rand() ), 0, 10 ),
			'tmdb_id' => isset( $item['tmdb_id'] ) ? $item['tmdb_id'] : '',
			'src'     => $item['src'],
			'kind'    => 'still',
			'placed'  => 0,
			'x'       => 6,
			'y'       => 6,
			'w'       => 18,
			'z'       => 1,
		);
	}
	if ( ! $added ) {
		return new WP_Error( 'abh_collage', 'No unused library stills left to add.' );
	}
	return $added;
}

function abh_profile_collage_for_user( $user_id, $persist = false ) {
	$user_id = (int) $user_id;
	if ( abh_profile_collage_has_saved( $user_id ) ) {
		return abh_profile_collage_read( $user_id );
	}
	return array();
}

function abh_profile_collage_auto_max_h() {
	return abh_profile_collage_letter_h_pct();
}

function abh_profile_collage_overlap_area( $a, $b ) {
	$x1 = max( $a['x'], $b['x'] );
	$y1 = max( $a['y'], $b['y'] );
	$x2 = min( $a['x'] + $a['w'], $b['x'] + $b['w'] );
	$y2 = min( $a['y'] + $a['h'], $b['y'] + $b['h'] );
	if ( $x2 <= $x1 || $y2 <= $y1 ) {
		return 0.0;
	}
	return ( $x2 - $x1 ) * ( $y2 - $y1 );
}

function abh_profile_collage_clip_boxes( $a, $b ) {
	$x1 = max( $a['x'], $b['x'] );
	$y1 = max( $a['y'], $b['y'] );
	$x2 = min( $a['x'] + $a['w'], $b['x'] + $b['w'] );
	$y2 = min( $a['y'] + $a['h'], $b['y'] + $b['h'] );
	if ( $x2 <= $x1 || $y2 <= $y1 ) {
		return null;
	}
	return array(
		'x' => $x1,
		'y' => $y1,
		'w' => $x2 - $x1,
		'h' => $y2 - $y1,
	);
}

function abh_profile_collage_union_area( $rects ) {
	if ( ! $rects ) {
		return 0.0;
	}
	$xs = array();
	foreach ( $rects as $r ) {
		$xs[] = $r['x'];
		$xs[] = $r['x'] + $r['w'];
	}
	sort( $xs, SORT_NUMERIC );
	$area = 0.0;
	$n    = count( $xs );
	for ( $i = 0; $i < $n - 1; $i++ ) {
		$left  = $xs[ $i ];
		$right = $xs[ $i + 1 ];
		if ( $right - $left < 0.001 ) {
			continue;
		}
		$segs = array();
		foreach ( $rects as $r ) {
			if ( $r['x'] < $right && $r['x'] + $r['w'] > $left ) {
				$segs[] = array( 'y' => $r['y'], 'b' => $r['y'] + $r['h'] );
			}
		}
		if ( ! $segs ) {
			continue;
		}
		usort(
			$segs,
			function ( $a, $b ) {
				return $a['y'] <=> $b['y'];
			}
		);
		$y0 = $segs[0]['y'];
		$y1 = $segs[0]['b'];
		$m  = count( $segs );
		for ( $j = 1; $j < $m; $j++ ) {
			if ( $segs[ $j ]['y'] > $y1 ) {
				$area += ( $right - $left ) * ( $y1 - $y0 );
				$y0    = $segs[ $j ]['y'];
				$y1    = $segs[ $j ]['b'];
			} elseif ( $segs[ $j ]['b'] > $y1 ) {
				$y1 = $segs[ $j ]['b'];
			}
		}
		$area += ( $right - $left ) * ( $y1 - $y0 );
	}
	return $area;
}

function abh_profile_collage_covered_fraction( $box, $others ) {
	$area = $box['w'] * $box['h'];
	if ( $area <= 0.001 ) {
		return 1.0;
	}
	$clips = array();
	foreach ( $others as $other ) {
		$clip = abh_profile_collage_clip_boxes( $box, $other );
		if ( $clip ) {
			$clips[] = $clip;
		}
	}
	return abh_profile_collage_union_area( $clips ) / $area;
}

function abh_profile_collage_box_conflicts( $rect, $others ) {
	$cover_max = 0.33;
	if ( abh_profile_collage_covered_fraction( $rect, $others ) > $cover_max ) {
		return true;
	}
	foreach ( $others as $i => $other ) {
		if ( abh_profile_collage_overlap_area( $rect, $other ) <= 0 ) {
			continue;
		}
		$covers = array( $rect );
		foreach ( $others as $j => $rest ) {
			if ( $j !== $i ) {
				$covers[] = $rest;
			}
		}
		if ( abh_profile_collage_covered_fraction( $other, $covers ) > $cover_max ) {
			return true;
		}
	}
	return false;
}

function abh_profile_collage_kind_box( $kind, $x, $y, $w, $board_h ) {
	$pin = array(
		'kind' => $kind === 'still' ? 'still' : 'poster',
		'w'    => $w,
		'x'    => $x,
		'y'    => $y,
	);
	return array(
		'x' => (float) $x,
		'y' => (float) $y,
		'w' => (float) $w,
		'h' => abh_profile_collage_pin_h_pct( $pin, $board_h ),
	);
}

function abh_profile_collage_banner_bottom_pct( $board_h ) {
	$board_h = (float) $board_h;
	$cover   = abh_profile_collage_cover_h_pct();
	if ( $board_h <= 0 ) {
		return 100.0;
	}
	return min( 100.0, ( $cover / $board_h ) * 100.0 );
}

function abh_profile_collage_scan_auto_slots( $kind, $others, $w, $board_h, $region ) {
	$probe = abh_profile_collage_kind_box( $kind, 0, 0, $w, $board_h );
	$banner = abh_profile_collage_banner_bottom_pct( $board_h );
	$y_min  = 2.0;
	$y_max  = 98.0 - $probe['h'];
	if ( $region === 'banner' ) {
		$y_max = min( $y_max, $banner - $probe['h'] );
	} elseif ( $region === 'below' ) {
		$y_min = max( $y_min, $banner );
	}
	if ( $y_max < $y_min ) {
		return array();
	}
	$found = array();
	for ( $y = $y_min; $y <= $y_max; $y += 3 ) {
		for ( $x = 2.0; $x <= 98.0 - $probe['w']; $x += 3 ) {
			$rect = abh_profile_collage_kind_box( $kind, $x, $y, $w, $board_h );
			if ( $region === 'banner' && $rect['y'] + $rect['h'] > $banner + 0.2 ) {
				continue;
			}
			if ( $region === 'below' && $rect['y'] < $banner - 0.2 ) {
				continue;
			}
			if ( $rect['x'] < 0.5 || $rect['y'] < 0.5 || $rect['x'] + $rect['w'] > 99.5 || $rect['y'] + $rect['h'] > 99.5 ) {
				continue;
			}
			if ( abh_profile_collage_box_conflicts( $rect, $others ) ) {
				continue;
			}
			$found[] = array(
				'x' => $x,
				'y' => $y,
				'w' => $w,
			);
		}
	}
	return $found;
}

function abh_profile_collage_jitter_auto_slot( $kind, $others, $slot, $board_h, $region ) {
	if ( ! $slot ) {
		return null;
	}
	for ( $n = 0; $n < 8; $n++ ) {
		$x    = $slot['x'] + ( ( wp_rand( 0, 1000 ) / 1000 ) - 0.5 ) * 8;
		$y    = $slot['y'] + ( ( wp_rand( 0, 1000 ) / 1000 ) - 0.5 ) * 8;
		$rect = abh_profile_collage_kind_box( $kind, $x, $y, $slot['w'], $board_h );
		$banner = abh_profile_collage_banner_bottom_pct( $board_h );
		if ( $rect['x'] < 0.5 || $rect['y'] < 0.5 || $rect['x'] + $rect['w'] > 99.5 || $rect['y'] + $rect['h'] > 99.5 ) {
			continue;
		}
		if ( $region === 'banner' && $rect['y'] + $rect['h'] > $banner + 0.2 ) {
			continue;
		}
		if ( $region === 'below' && $rect['y'] < $banner - 0.2 ) {
			continue;
		}
		if ( ! abh_profile_collage_box_conflicts( $rect, $others ) ) {
			return array(
				'x' => $x,
				'y' => $y,
				'w' => $slot['w'],
			);
		}
	}
	return $slot;
}

function abh_profile_collage_grow_auto_board( &$pins, &$others, &$board_h, $probe_h ) {
	$max    = abh_profile_collage_auto_max_h();
	$next_h = $board_h * ( 1 + max( $probe_h + 6, 10 ) / 100 );
	$next_h = min( $max, abh_profile_collage_clamp_board_h( $next_h ) );
	if ( $next_h <= $board_h + 0.05 ) {
		return false;
	}
	$scale    = $board_h / $next_h;
	$board_h  = $next_h;
	foreach ( $pins as $i => $pin ) {
		if ( empty( $pin['placed'] ) ) {
			continue;
		}
		$pins[ $i ]['y'] = round( (float) $pin['y'] * $scale, 2 );
	}
	foreach ( $others as $i => $box ) {
		$others[ $i ]['y'] *= $scale;
		$others[ $i ]['h'] *= $scale;
	}
	return true;
}

function abh_profile_collage_find_auto_slot( $kind, &$pins, &$others, &$board_h, $w ) {
	$probe = abh_profile_collage_kind_box( $kind, 0, 0, $w, $board_h );
	$order = array( 'banner', 'below', 'any' );
	for ( $tries = 0; $tries < 16; $tries++ ) {
		foreach ( $order as $region ) {
			$found = abh_profile_collage_scan_auto_slots( $kind, $others, $w, $board_h, $region );
			if ( $found ) {
				$slot = $found[ wp_rand( 0, count( $found ) - 1 ) ];
				return abh_profile_collage_jitter_auto_slot( $kind, $others, $slot, $board_h, $region );
			}
		}
		if ( ! abh_profile_collage_grow_auto_board( $pins, $others, $board_h, $probe['h'] ) ) {
			return null;
		}
		$probe = abh_profile_collage_kind_box( $kind, 0, 0, $w, $board_h );
	}
	return null;
}

function abh_profile_collage_movie_auto_images( $user_id, $row ) {
	$user_id = (int) $user_id;
	$row     = is_array( $row ) ? $row : array();
	if ( $user_id > 0 && function_exists( 'abh_library_enrich' ) ) {
		$row = abh_library_enrich( $row );
	}
	$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
	$post_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	if ( $post_id < 1 && isset( $row['post_id'] ) ) {
		$post_id = (int) $row['post_id'];
	}
	if ( $post_id < 1 && $tmdb !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
	}
	$out = array();
	foreach ( abh_profile_collage_movie_stills( $post_id, 8 ) as $still ) {
		$out[] = array(
			'tmdb_id' => $tmdb,
			'src'     => $still,
			'kind'    => 'still',
		);
	}
	if ( ! $out && $post_id ) {
		$back = abh_profile_collage_src_ok( get_post_meta( $post_id, 'cf_backdrop_url', true ) );
		if ( $back !== '' ) {
			$out[] = array(
				'tmdb_id' => $tmdb,
				'src'     => $back,
				'kind'    => 'still',
			);
		}
	}
	return $out;
}

function abh_profile_collage_auto_from_movie( $user_id, $row ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_profile_collage_enabled() || ! abh_profile_collage_is_auto( $user_id ) ) {
		return false;
	}
	$images = abh_profile_collage_movie_auto_images( $user_id, $row );
	if ( ! $images ) {
		return false;
	}
	$stills = array();
	foreach ( $images as $item ) {
		if ( is_array( $item ) && ! empty( $item['src'] ) && ( empty( $item['kind'] ) || $item['kind'] === 'still' ) ) {
			$stills[] = $item;
		}
	}
	if ( ! $stills ) {
		return false;
	}
	shuffle( $stills );
	$images = $stills;
	$meta    = abh_profile_collage_meta_decode( get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true ) );
	$pins    = abh_profile_collage_has_saved( $user_id ) ? abh_profile_collage_read( $user_id ) : array();
	$board_h = abh_profile_collage_has_saved( $user_id ) ? (float) $meta['board_h'] : abh_profile_collage_cover_h_pct();
	$frame_y = abh_profile_collage_has_saved( $user_id ) ? (float) $meta['frame_y'] : 0.0;
	$used    = array();
	$z       = 1;
	$others  = array();
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['src'] ) ) {
			$used[ $pin['src'] ] = true;
		}
		if ( ! empty( $pin['tmdb_id'] ) && ( empty( $pin['kind'] ) || $pin['kind'] === 'poster' ) ) {
			$used[ 'poster:' . $pin['tmdb_id'] ] = true;
		}
		if ( ! empty( $pin['placed'] ) ) {
			$others[] = abh_profile_collage_kind_box( $pin['kind'], $pin['x'], $pin['y'], $pin['w'], $board_h );
			if ( (int) $pin['z'] > $z ) {
				$z = (int) $pin['z'];
			}
		}
	}
	$take = 0;
	$full = false;
	foreach ( $images as $item ) {
		if ( $take >= 2 ) {
			break;
		}
		if ( count( $pins ) >= ABH_PROFILE_COLLAGE_CAP ) {
			$full = true;
			break;
		}
		if ( ! is_array( $item ) || empty( $item['src'] ) ) {
			continue;
		}
		$kind = ! empty( $item['kind'] ) && $item['kind'] === 'still' ? 'still' : 'poster';
		$key  = $kind === 'poster' && ! empty( $item['tmdb_id'] ) ? 'poster:' . $item['tmdb_id'] : $item['src'];
		if ( isset( $used[ $item['src'] ] ) || isset( $used[ $key ] ) ) {
			continue;
		}
		$w    = $kind === 'still' ? wp_rand( 18, 28 ) : wp_rand( 14, 20 );
		$slot = abh_profile_collage_find_auto_slot( $kind, $pins, $others, $board_h, $w );
		if ( ! $slot ) {
			$full = true;
			break;
		}
		$z++;
		$used[ $item['src'] ] = true;
		$used[ $key ]         = true;
		$pin                  = array(
			'id'      => 'pin' . substr( sha1( $item['src'] . wp_rand() ), 0, 10 ),
			'tmdb_id' => isset( $item['tmdb_id'] ) ? $item['tmdb_id'] : '',
			'src'     => $item['src'],
			'kind'    => $kind,
			'placed'  => 1,
			'x'       => round( (float) $slot['x'], 2 ),
			'y'       => round( (float) $slot['y'], 2 ),
			'w'       => (float) $slot['w'],
			'z'       => $z,
		);
		$pins[]   = $pin;
		$others[] = abh_profile_collage_kind_box( $kind, $pin['x'], $pin['y'], $pin['w'], $board_h );
		$take++;
	}
	if ( $take < 1 && ! $full ) {
		return false;
	}
	if ( $take < 1 && $full && ! abh_profile_collage_has_saved( $user_id ) ) {
		return false;
	}
	abh_profile_collage_write(
		$user_id,
		$pins,
		$frame_y,
		$board_h,
		array(
			'auto'      => 1,
			'auto_full' => $full ? 1 : 0,
		)
	);
	return $take > 0;
}

function abh_profile_collage_seed_user_from_library( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_table_ready' ) || ! abh_library_table_ready() ) {
		return 0;
	}
	if ( abh_profile_collage_has_saved( $user_id ) && ! abh_profile_collage_is_auto( $user_id ) ) {
		return 0;
	}
	$table = abh_library_table();
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE user_id = %d ORDER BY loved DESC, COALESCE(rating, 0) DESC, watched DESC, created_at DESC",
			$user_id
		),
		ARRAY_A
	);
	if ( ! $rows ) {
		return 0;
	}
	$already = array();
	if ( abh_profile_collage_has_saved( $user_id ) ) {
		foreach ( abh_profile_collage_read( $user_id ) as $pin ) {
			$tmdb = isset( $pin['tmdb_id'] ) ? (string) $pin['tmdb_id'] : '';
			$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
			if ( $tmdb !== '' ) {
				$already[ $tmdb ] = true;
			}
		}
	}
	$pinned = 0;
	foreach ( $rows as $row ) {
		if ( abh_profile_collage_has_saved( $user_id ) && ! abh_profile_collage_is_auto( $user_id ) ) {
			break;
		}
		$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( $tmdb === '' || isset( $already[ $tmdb ] ) ) {
			continue;
		}
		if ( abh_profile_collage_auto_from_movie( $user_id, $row ) ) {
			$already[ $tmdb ] = true;
			$pinned++;
		}
	}
	return $pinned;
}

function abh_profile_collage_migrate_empty_boards() {
	if ( get_option( 'abh_collage_legacy_seeded' ) ) {
		return array(
			'done'    => true,
			'scanned' => 0,
			'filled'  => 0,
		);
	}
	if ( function_exists( 'wp_installing' ) && wp_installing() ) {
		return array( 'done' => false );
	}
	if ( ! function_exists( 'abh_library_table_ready' ) || ! abh_library_table_ready() ) {
		return array( 'done' => false );
	}
	if ( get_transient( 'abh_collage_legacy_seed_lock' ) ) {
		return array(
			'done'   => false,
			'locked' => true,
		);
	}
	set_transient( 'abh_collage_legacy_seed_lock', 1, 5 * MINUTE_IN_SECONDS );
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		@set_time_limit( 90 );
	}
	global $wpdb;
	$table   = abh_library_table();
	$after   = (int) get_option( 'abh_collage_legacy_seed_cursor', 0 );
	$until   = microtime( true ) + ( defined( 'WP_CLI' ) && WP_CLI ? 25 : 12 );
	$ids     = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT user_id FROM {$table} WHERE user_id > %d ORDER BY user_id ASC LIMIT 40",
			$after
		)
	);
	$scanned = 0;
	$filled  = 0;
	$last    = $after;
	if ( ! $ids ) {
		update_option( 'abh_collage_legacy_seeded', 1, true );
		delete_option( 'abh_collage_legacy_seed_cursor' );
		delete_transient( 'abh_collage_legacy_seed_lock' );
		return array(
			'done'    => true,
			'scanned' => 0,
			'filled'  => 0,
		);
	}
	foreach ( $ids as $uid ) {
		$uid = (int) $uid;
		if ( $uid < 1 ) {
			continue;
		}
		if ( $scanned > 0 && microtime( true ) > $until ) {
			break;
		}
		$n = abh_profile_collage_seed_user_from_library( $uid );
		if ( $n > 0 ) {
			$filled++;
		}
		$scanned++;
		$last = $uid;
	}
	update_option( 'abh_collage_legacy_seed_cursor', $last, true );
	$more = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE user_id > %d LIMIT 1",
			$last
		)
	);
	$done = empty( $more );
	if ( $done ) {
		update_option( 'abh_collage_legacy_seeded', 1, true );
		delete_option( 'abh_collage_legacy_seed_cursor' );
	} elseif ( ! wp_next_scheduled( 'abh_collage_legacy_seed' ) ) {
		wp_schedule_single_event( time() + 10, 'abh_collage_legacy_seed' );
	}
	delete_transient( 'abh_collage_legacy_seed_lock' );
	return array(
		'done'    => $done,
		'scanned' => $scanned,
		'filled'  => $filled,
		'cursor'  => $last,
	);
}

function abh_profile_collage_schedule_legacy_seed() {
	if ( get_option( 'abh_collage_legacy_seeded' ) ) {
		return;
	}
	if ( wp_next_scheduled( 'abh_collage_legacy_seed' ) ) {
		return;
	}
	wp_schedule_single_event( time() + 5, 'abh_collage_legacy_seed' );
}

add_action( 'init', 'abh_profile_collage_schedule_legacy_seed', 20 );
add_action( 'abh_collage_legacy_seed', 'abh_profile_collage_migrate_empty_boards' );

function abh_profile_collage_src_ok( $url ) {
	$url = esc_url_raw( (string) $url );
	if ( $url === '' || ! preg_match( '#^https?://#i', $url ) ) {
		return '';
	}
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	if ( $host === '' ) {
		return '';
	}
	$site = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$site = preg_replace( '/^www\./', '', (string) $site );
	if ( $host === 'image.tmdb.org' ) {
		return $url;
	}
	if ( $site !== '' && $host === $site ) {
		return $url;
	}
	if ( $host === 'anywherebuthollywood.com' || substr( $host, -13 ) === '.kinsta.cloud' || substr( $host, -6 ) === '.local' ) {
		return $url;
	}
	return '';
}

function abh_profile_collage_normalize( $pins ) {
	$out  = array();
	$seen = array();
	foreach ( (array) $pins as $row ) {
		if ( count( $out ) >= ABH_PROFILE_COLLAGE_CAP ) {
			break;
		}
		if ( ! is_array( $row ) ) {
			continue;
		}
		$tmdb = function_exists( 'abh_normalize_tmdb_id' )
			? abh_normalize_tmdb_id( isset( $row['tmdb_id'] ) ? $row['tmdb_id'] : '' )
			: preg_replace( '/[^0-9]/', '', (string) ( isset( $row['tmdb_id'] ) ? $row['tmdb_id'] : '' ) );
		$src  = abh_profile_collage_src_ok( isset( $row['src'] ) ? $row['src'] : '' );
		$kind = isset( $row['kind'] ) && $row['kind'] === 'still' ? 'still' : 'poster';
		if ( $src === '' && $tmdb === '' ) {
			continue;
		}
		$key = $src !== '' ? $src : ( $kind . ':' . $tmdb );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		if ( $id === '' ) {
			$id = 'pin' . substr( sha1( $key . wp_generate_password( 8, false, false ) ), 0, 10 );
		}
		$x = isset( $row['x'] ) ? (float) $row['x'] : 6;
		$y = isset( $row['y'] ) ? (float) $row['y'] : 6;
		$w = isset( $row['w'] ) ? (float) $row['w'] : ( $kind === 'still' ? 18 : 14 );
		$z      = isset( $row['z'] ) ? (int) $row['z'] : ( count( $out ) + 1 );
		$placed = array_key_exists( 'placed', $row ) ? (int) ( ! empty( $row['placed'] ) ) : 1;
		$out[]  = array(
			'id'      => $id,
			'tmdb_id' => $tmdb,
			'src'     => $src,
			'kind'    => $kind,
			'placed'  => $placed,
			'x'       => max( -800, min( 400, round( $x, 2 ) ) ),
			'y'       => max( -800, min( 400, round( $y, 2 ) ) ),
			'w'       => max( 8, min( 400, round( $w, 2 ) ) ),
			'z'       => max( 1, min( 200, $z ) ),
		);
		$seen[ $key ] = true;
	}
	return $out;
}

function abh_profile_collage_resolve( $user_id, $pins ) {
	$user_id = (int) $user_id;
	$out     = array();
	foreach ( $pins as $pin ) {
		$src   = isset( $pin['src'] ) ? abh_profile_collage_src_ok( $pin['src'] ) : '';
		$title = 'Movie';
		$label = '';
		$url   = '';
		if ( ! empty( $pin['tmdb_id'] ) ) {
			$row = function_exists( 'abh_library_get_by_tmdb' ) ? abh_library_get_by_tmdb( $user_id, $pin['tmdb_id'] ) : null;
			if ( ! $row ) {
				continue;
			}
			$row = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $row ) : $row;
			if ( $src === '' && ! empty( $row['poster'] ) ) {
				$src = abh_profile_collage_src_ok( $row['poster'] );
			}
			$title = isset( $row['title'] ) ? (string) $row['title'] : 'Movie';
			$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
			if ( $title !== '' && $year !== '' ) {
				$title = $title . ' (' . $year . ')';
			}
			$label = $title;
			if ( function_exists( 'abh_profile_movie_link' ) ) {
				$url = abh_profile_movie_link( $pin['tmdb_id'] );
			}
		}
		if ( $src === '' ) {
			continue;
		}
		$pin['poster'] = $src;
		$pin['title']  = $title;
		$pin['label']  = $label;
		$pin['url']    = $url;
		$pin['placed'] = ! empty( $pin['placed'] ) ? 1 : 0;
		$out[]         = $pin;
	}
	return $out;
}

function abh_profile_collage_candidates( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	$pinned = array();
	foreach ( abh_profile_collage_read( $user_id ) as $pin ) {
		if ( ! empty( $pin['src'] ) ) {
			$pinned[ $pin['src'] ] = true;
		} elseif ( $pin['kind'] === 'poster' && $pin['tmdb_id'] !== '' ) {
			$pinned[ 'poster:' . $pin['tmdb_id'] ] = true;
		}
	}
	$data = abh_library_query(
		array(
			'user_id'  => $user_id,
			'sort'     => 'recent',
			'page'     => 1,
			'per_page' => 48,
		)
	);
	$out = array();
	foreach ( isset( $data['items'] ) ? $data['items'] : array() as $row ) {
		$tmdb   = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		$poster = isset( $row['poster'] ) ? (string) $row['poster'] : '';
		if ( $tmdb === '' || $poster === '' || isset( $pinned[ $poster ] ) || isset( $pinned[ 'poster:' . $tmdb ] ) ) {
			continue;
		}
		$title = isset( $row['title'] ) ? (string) $row['title'] : 'Movie';
		$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
		$label = $title;
		if ( $title !== '' && $year !== '' ) {
			$label = $title . ' (' . $year . ')';
		}
		$out[] = array(
			'tmdb_id' => $tmdb,
			'poster'  => $poster,
			'title'   => $label,
		);
	}
	return $out;
}

function abh_profile_collage_shelf_item_html( $pin, $owner ) {
	$kind  = isset( $pin['kind'] ) && $pin['kind'] === 'still' ? 'still' : 'poster';
	$class = 'abh-profile-shelf-item' . ( $kind === 'still' ? ' is-still' : '' ) . ( $owner ? ' is-owner' : '' );
	$html  = '<div class="' . esc_attr( $class ) . '" data-pin-id="' . esc_attr( $pin['id'] ) . '" data-tmdb="' . esc_attr( $pin['tmdb_id'] ) . '" data-src="' . esc_attr( $pin['src'] ) . '" data-kind="' . esc_attr( $kind ) . '">';
	$img   = '<img src="' . esc_url( $pin['poster'] ) . '" alt="' . esc_attr( $pin['title'] ) . '" draggable="false" />';
	if ( $owner ) {
		$html .= '<div class="abh-profile-shelf-face" title="Drag onto the pinboard">' . $img . '</div>';
		$html .= '<button type="button" class="abh-profile-shelf-pick" aria-pressed="false" aria-label="Select"></button>';
		$html .= '<button type="button" class="abh-profile-shelf-unpin" aria-label="Unpin" title="Unpin">&times;</button>';
	} elseif ( ! empty( $pin['url'] ) ) {
		$html .= '<a class="abh-profile-shelf-face" href="' . esc_url( $pin['url'] ) . '">' . $img . '</a>';
	} else {
		$html .= '<div class="abh-profile-shelf-face">' . $img . '</div>';
	}
	$html .= '<span class="abh-profile-shelf-title">' . esc_html( $pin['title'] ) . '</span>';
	$html .= '</div>';
	return $html;
}

function abh_profile_collage_pin_html( $pin, $owner ) {
	$kind   = isset( $pin['kind'] ) && $pin['kind'] === 'still' ? 'still' : 'poster';
	$src    = isset( $pin['src'] ) ? $pin['src'] : '';
	$style  = 'left:' . esc_attr( (string) $pin['x'] ) . '%;top:' . esc_attr( (string) $pin['y'] ) . '%;width:' . esc_attr( (string) $pin['w'] ) . '%;z-index:' . (int) $pin['z'] . ';';
	$class  = 'abh-profile-pin' . ( $kind === 'still' ? ' is-still' : '' );
	$html   = '<div class="' . esc_attr( $class ) . '" data-pin-id="' . esc_attr( $pin['id'] ) . '" data-tmdb="' . esc_attr( $pin['tmdb_id'] ) . '" data-src="' . esc_attr( $src ) . '" data-kind="' . esc_attr( $kind ) . '" data-x="' . esc_attr( (string) $pin['x'] ) . '" data-y="' . esc_attr( (string) $pin['y'] ) . '" data-w="' . esc_attr( (string) $pin['w'] ) . '" data-z="' . (int) $pin['z'] . '" style="' . $style . '">';
	// A tooltip names the movie, but only where the board cannot be dragged: in
	// the editor a title bubble chases the cursor and fights the drag it is
	// meant to be helping with.
	$tip = ( ! $owner && ! empty( $pin['label'] ) ) ? ' title="' . esc_attr( (string) $pin['label'] ) . '"' : '';
	$img = '<img src="' . esc_url( $pin['poster'] ) . '" alt="' . esc_attr( $pin['title'] ) . '"' . $tip . ' draggable="false" />';
	if ( ! empty( $pin['url'] ) ) {
		$html .= '<a class="abh-profile-pin-face" href="' . esc_url( $pin['url'] ) . '">' . $img . '</a>';
	} else {
		$html .= '<div class="abh-profile-pin-face">' . $img . '</div>';
	}
	if ( $owner ) {
		$front_svg = '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><rect x="3" y="6" width="10" height="10" rx="1.4" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="7" y="3" width="10" height="10" rx="1.4" fill="currentColor"/></svg>';
		$back_svg  = '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><rect x="7" y="3" width="10" height="10" rx="1.4" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="3" y="6" width="10" height="10" rx="1.4" fill="currentColor"/></svg>';
		$shelf_svg = '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M5.5 5.5 14.5 14.5M14.5 5.5 5.5 14.5"/></svg>';
		$html     .= '<button type="button" class="abh-profile-pin-resize" aria-label="Resize"></button>';
		$html     .= '<div class="abh-profile-pin-tools">';
		$html     .= '<button type="button" class="abh-profile-pin-front" aria-label="Bring forward" title="Bring forward">' . $front_svg . '</button>';
		$html     .= '<button type="button" class="abh-profile-pin-back" aria-label="Send back" title="Send back">' . $back_svg . '</button>';
		$html     .= '<button type="button" class="abh-profile-pin-zoom-out" aria-label="Zoom out" title="Zoom out">−</button>';
		$html     .= '<button type="button" class="abh-profile-pin-zoom-in" aria-label="Zoom in" title="Zoom in">+</button>';
		$html     .= '<button type="button" class="abh-profile-pin-unpin" aria-label="Put back on shelf" title="Put back on shelf">' . $shelf_svg . '</button>';
		$html     .= '</div>';
	}
	$html .= '</div>';
	return $html;
}

function abh_profile_collage_markup( $user, $editing = null ) {
	if ( ! abh_profile_collage_enabled() || ! ( $user instanceof WP_User ) ) {
		return '';
	}
	$page    = $editing === 'page';
	$is_edit = $editing === true;
	$owner   = $is_edit || $page
		|| ( $editing === null && function_exists( 'abh_profile_is_owner' ) && abh_profile_is_owner( $user ) );
	$pins = abh_profile_collage_resolve( $user->ID, abh_profile_collage_for_user( $user->ID, false ) );
	$placed = array();
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['placed'] ) ) {
			$placed[] = $pin;
		}
	}
	if ( ! $placed && ! $owner ) {
		return '';
	}
	$board_h = abh_profile_collage_board_h( $user->ID );
	$crop    = ! $is_edit && ! $page;
	$frame_y = $crop
		? abh_profile_collage_display_frame_y( $user->ID, $pins, $board_h )
		: abh_profile_collage_frame_y( $user->ID );
	$frame_h = abh_profile_collage_frame_height_pct( $board_h );
	if ( $is_edit ) {
		$view_h = $board_h;
	} elseif ( $crop ) {
		$view_h = abh_profile_collage_cover_h_pct();
	} else {
		$view_h = abh_profile_collage_view_h( $pins, $board_h, 'page', $frame_y );
	}
	$crop_attr = $crop ? ' data-abh-frame="' . ( abh_profile_collage_layout_unlocked( $user->ID ) ? 'auto' : 'saved' ) . '"' : '';
	$html      = '<section class="abh-profile-collage-wrap" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-user="' . (int) $user->ID . '" aria-label="Poster collage"' . $crop_attr . ' style="--abh-frame-y:' . esc_attr( (string) $frame_y ) . ';--abh-board-h:' . esc_attr( (string) $board_h ) . ';--abh-view-h:' . esc_attr( (string) $view_h ) . '">';
	$edit = $is_edit ? ' is-editing' : '';
	$html .= '<div class="abh-profile-collage' . $edit . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_profile_collage' ) ) . '" data-frame-y="' . esc_attr( (string) $frame_y ) . '" data-board-h="' . esc_attr( (string) $board_h ) . '">';
	foreach ( $pins as $pin ) {
		if ( empty( $pin['placed'] ) ) {
			continue;
		}
		$html .= abh_profile_collage_pin_html( $pin, $is_edit );
	}
	if ( $is_edit ) {
		$html .= '<div class="abh-profile-frame" style="top:' . esc_attr( (string) $frame_y ) . '%;height:' . esc_attr( (string) $frame_h ) . '%">';
		$html .= '<button type="button" class="abh-profile-frame-drag">Profile</button>';
		$html .= '</div>';
		$html .= '<button type="button" class="abh-profile-board-resize" aria-label="Resize pinboard" title="Resize pinboard"></button>';
	}
	$html .= '</div></section>';
	return $html;
}

function abh_library_pins_markup() {
	if ( ! abh_profile_collage_enabled() || ! is_user_logged_in() ) {
		return '';
	}
	$me = wp_get_current_user();
	if ( ! ( $me instanceof WP_User ) ) {
		return '';
	}
	$edit = function_exists( 'abh_library_is_pinboard_edit' ) && abh_library_is_pinboard_edit();
	$view = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	$html  = '<div class="abh-library-pins' . ( $edit ? ' is-editing' : ' is-page' ) . '"' . ( $edit ? ' data-view-url="' . esc_url( $view ) . '"' : '' ) . '>';
	if ( $edit ) {
		$html .= '<div class="abh-pinboard-toolbar">';
		$html .= '<button type="button" class="abh-profile-collage-undo" hidden aria-label="Undo" title="Undo">';
		$html .= '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" points="1 4 1 10 7 10"/><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>';
		$html .= '</button>';
		$html .= '<button type="button" class="abh-profile-collage-random">Pull images from saved movies</button>';
		$html .= '<button type="button" class="abh-profile-collage-add-all" hidden>Add all</button>';
		$html .= '<button type="button" class="abh-profile-collage-shuffle" hidden>Shuffle</button>';
		$html .= '<button type="button" class="abh-profile-collage-clear">Clear</button>';
		$html .= '<button type="button" class="abh-profile-collage-save">Save</button>';
		$html .= '</div>';
	}
	if ( $edit ) {
		$html .= abh_profile_collage_shelf_markup( $me );
	}
	$html .= abh_profile_collage_markup( $me, $edit ? true : 'page' );
	if ( $edit && function_exists( 'abh_profile_settings_markup' ) ) {
		$html .= abh_profile_settings_markup( true );
	}
	$html .= '</div>';
	return $html;
}

function abh_profile_collage_shelf_markup( $user ) {
	if ( ! abh_profile_collage_enabled() || ! ( $user instanceof WP_User ) ) {
		return '';
	}
	$owner = function_exists( 'abh_profile_is_owner' ) && abh_profile_is_owner( $user );
	$pins  = abh_profile_collage_resolve( $user->ID, abh_profile_collage_for_user( $user->ID, false ) );
	$shelf = array();
	foreach ( $pins as $pin ) {
		if ( empty( $pin['placed'] ) ) {
			$shelf[] = $pin;
		}
	}
	if ( ! $shelf && ! $owner ) {
		return '';
	}
	$html  = '<section class="abh-profile-shelf" aria-label="Pins">';
	$html .= '<h2 class="abh-profile-shelf-head">Shelf';
	if ( $owner ) {
		$total = count( $pins );
		$html .= ' <span class="abh-profile-shelf-lead"><span class="abh-profile-shelf-count">' . (int) $total . ' of ' . (int) ABH_PROFILE_COLLAGE_CAP . '</span></span>';
		$html .= '<button type="button" class="abh-profile-shelf-add-selected" hidden>Add selected</button>';
	}
	$html .= '</h2>';
	$html .= '<p class="abh-profile-empty"' . ( $shelf ? ' hidden' : '' ) . '>Nothing on the shelf yet.</p>';
	$html .= '<div class="abh-profile-shelf-list">';
	foreach ( $shelf as $pin ) {
		$html .= abh_profile_collage_shelf_item_html( $pin, $owner );
	}
	$html .= '</div></section>';
	return $html;
}

function abh_profile_collage_error( $message, $status = 400, $extra = array() ) {
	if ( is_wp_error( $message ) ) {
		$data    = $message->get_error_data();
		$extra   = is_array( $data ) ? $data : array();
		$message = $message->get_error_message();
	}
	$payload = array( 'message' => $message );
	if ( is_array( $extra ) ) {
		$payload = array_merge( $payload, $extra );
	}
	wp_send_json_error( $payload, $status );
}

function abh_profile_collage_cap_error( $plural = false ) {
	$cap  = (int) ABH_PROFILE_COLLAGE_CAP;
	$url  = function_exists( 'abh_library_pinboard_edit_url' ) ? abh_library_pinboard_edit_url() : '';
	$link = $url !== ''
		? '<a class="abh-collage-notice-link" href="' . esc_url( $url ) . '">Unpin</a>'
		: 'Unpin';
	if ( $plural ) {
		$plain = 'Pins is full (' . $cap . ' on the board and shelf). Unpin some to add more.';
		$html  = 'Pins is full (' . $cap . ' on the board and shelf). ' . $link . ' some to add more.';
	} else {
		$plain = 'Pins is full (' . $cap . '). Unpin one to add another.';
		$html  = 'Pins is full (' . $cap . '). ' . $link . ' one to add another.';
	}
	return new WP_Error( 'abh_collage', $plain, array( 'html' => $html ) );
}

function abh_profile_collage_require_owner() {
	if ( ! abh_profile_collage_enabled() ) {
		abh_profile_collage_error( 'Not found.', 404 );
	}
	if ( ! is_user_logged_in() ) {
		abh_profile_collage_error( 'Please sign in.', 401 );
	}
	check_ajax_referer( 'abh_profile_collage', 'nonce' );
	return get_current_user_id();
}

add_action(
	'wp_ajax_abh_profile_collage_pin_stills',
	function () {
		$uid  = abh_profile_collage_require_owner();
		$tmdb = isset( $_POST['tmdb_id'] ) ? wp_unslash( $_POST['tmdb_id'] ) : '';
		$post = isset( $_POST['movie_id'] ) ? (int) wp_unslash( $_POST['movie_id'] ) : 0;
		$on  = abh_profile_collage_movie_stills_pinned( $tmdb, $post );
		$out = $on
			? abh_profile_collage_remove_movie_stills( $uid, $tmdb, $post )
			: abh_profile_collage_add_movie_stills( $uid, $tmdb, $post );
		if ( is_wp_error( $out ) ) {
			abh_profile_collage_error( $out );
		}
		if ( is_array( $out ) && function_exists( 'abh_library_list_counts' ) ) {
			$out['counts'] = abh_library_list_counts( $uid );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_save',
	function () {
		$uid     = abh_profile_collage_require_owner();
		$raw     = isset( $_POST['pins'] ) ? wp_unslash( $_POST['pins'] ) : '';
		$data    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$frame_y = isset( $_POST['frame_y'] ) ? (float) wp_unslash( $_POST['frame_y'] ) : null;
		$board_h = isset( $_POST['board_h'] ) ? (float) wp_unslash( $_POST['board_h'] ) : null;
		$pins    = abh_profile_collage_write( $uid, is_array( $data ) ? $data : array(), $frame_y, $board_h );
		if ( array_key_exists( 'show_pinboard', $_POST ) ) {
			$on = (string) wp_unslash( $_POST['show_pinboard'] ) === '1' ? '1' : '0';
			update_user_meta( $uid, 'abh_show_pinboard', $on );
		}
		$collage_save = array(
			'pins'    => $pins,
			'frame_y' => abh_profile_collage_frame_y( $uid ),
			'board_h' => abh_profile_collage_board_h( $uid ),
		);
		if ( function_exists( 'abh_library_list_counts' ) ) {
			$collage_save['counts'] = abh_library_list_counts( $uid );
		}
		wp_send_json_success( $collage_save );
	}
);

function abh_profile_collage_add( $user_id, $tmdb, $src = '', $kind = 'poster' ) {
	$user_id = (int) $user_id;
	$kind    = $kind === 'still' ? 'still' : 'poster';
	$src     = abh_profile_collage_src_ok( $src );
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $src === '' && $tmdb !== '' && $kind === 'poster' ) {
		$row = function_exists( 'abh_library_get_by_tmdb' ) ? abh_library_get_by_tmdb( $user_id, $tmdb ) : null;
		if ( $row ) {
			$row = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $row ) : $row;
			$src = ! empty( $row['poster'] ) ? abh_profile_collage_src_ok( $row['poster'] ) : '';
		}
		if ( $src === '' && function_exists( 'abh_movie_post_id_from_tmdb' ) && function_exists( 'abh_movie_catalog_poster_url' ) ) {
			$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
			if ( $post_id ) {
				$src = abh_profile_collage_src_ok( abh_movie_catalog_poster_url( $post_id ) );
			}
		}
	}
	if ( $src === '' && $tmdb === '' ) {
		return new WP_Error( 'abh_collage', 'Missing image.' );
	}
	$pins = abh_profile_collage_read( $user_id );
	foreach ( $pins as $pin ) {
		$same_src  = $src !== '' && ! empty( $pin['src'] ) && $pin['src'] === $src;
		$same_film = $src === '' && $kind === 'poster' && $pin['kind'] === 'poster' && $pin['tmdb_id'] === $tmdb;
		if ( $same_src || $same_film ) {
			return array( 'pins' => $pins, 'html' => '', 'already' => true );
		}
	}
	if ( count( $pins ) >= ABH_PROFILE_COLLAGE_CAP ) {
		return abh_profile_collage_cap_error();
	}
	$n    = count( $pins );
	$pin  = array(
		'id'      => 'pin' . substr( sha1( $src . $tmdb . microtime( true ) ), 0, 10 ),
		'tmdb_id' => $tmdb,
		'src'     => $src,
		'kind'    => $kind,
		'placed'  => 0,
		'x'       => 6,
		'y'       => 6,
		'w'       => $kind === 'still' ? 18 : 14,
		'z'       => $n + 1,
	);
	array_unshift( $pins, $pin );
	$pins = abh_profile_collage_write( $user_id, $pins );
	$show = abh_profile_collage_resolve( $user_id, $pins );
	$html = '';
	$first = $show ? $show[0] : null;
	if ( $first ) {
		$html = abh_profile_collage_shelf_item_html( $first, true );
	}
	if ( $html === '' ) {
		return new WP_Error( 'abh_collage', 'Could not pin that image.' );
	}
	return array( 'pins' => $pins, 'html' => $html, 'already' => false );
}

function abh_profile_collage_write_keep_auto( $user_id, $pins ) {
	$user_id = (int) $user_id;
	$meta    = abh_profile_collage_meta_decode( get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true ) );
	$auto    = abh_profile_collage_has_saved( $user_id ) ? (int) ! empty( $meta['auto'] ) : 1;
	return abh_profile_collage_write(
		$user_id,
		$pins,
		isset( $meta['frame_y'] ) ? $meta['frame_y'] : null,
		isset( $meta['board_h'] ) ? $meta['board_h'] : null,
		array(
			'auto'      => $auto,
			'auto_full' => (int) ! empty( $meta['auto_full'] ),
		)
	);
}

function abh_profile_collage_movie_in_library( $tmdb = '' ) {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_get_by_tmdb' ) ) {
		return false;
	}
	$tmdb = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $tmdb === '' && function_exists( 'abh_movie_tmdb_id' ) ) {
		$tmdb = abh_movie_tmdb_id();
	}
	if ( $tmdb === '' ) {
		return false;
	}
	$row = abh_library_get_by_tmdb( get_current_user_id(), $tmdb );
	return is_array( $row ) && ! empty( $row['id'] );
}

function abh_profile_collage_add_movie_stills( $user_id, $tmdb, $post_id = 0 ) {
	$user_id = (int) $user_id;
	$post_id = (int) $post_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 ) {
		return new WP_Error( 'abh_collage', 'Please sign in.' );
	}
	if ( function_exists( 'abh_library_get_by_tmdb' ) && ( $tmdb === '' || ! abh_library_get_by_tmdb( $user_id, $tmdb ) ) ) {
		return new WP_Error( 'abh_collage', 'Save the film to your library first.' );
	}
	if ( $post_id < 1 && $tmdb !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
	}
	if ( $post_id > 0 && function_exists( 'abh_movie_ensure_catalog_stills' ) ) {
		abh_movie_ensure_catalog_stills( $post_id );
	}
	$srcs = array();
	foreach ( abh_profile_collage_movie_stills( $post_id, 4 ) as $src ) {
		$ok = abh_profile_collage_src_ok( $src );
		if ( $ok !== '' ) {
			$srcs[] = $ok;
		}
	}
	if ( ! $srcs ) {
		return new WP_Error( 'abh_collage', 'No stills for this film.' );
	}
	$pins = abh_profile_collage_has_saved( $user_id ) ? abh_profile_collage_read( $user_id ) : array();
	$used = array();
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['src'] ) ) {
			$used[ $pin['src'] ] = true;
		}
	}
	$new = array();
	$n   = count( $pins );
	foreach ( $srcs as $src ) {
		if ( isset( $used[ $src ] ) ) {
			continue;
		}
		if ( ( $n + count( $new ) ) >= ABH_PROFILE_COLLAGE_CAP ) {
			if ( ! $new ) {
				return abh_profile_collage_cap_error( true );
			}
			break;
		}
		$used[ $src ] = true;
		$new[]        = array(
			'id'      => 'pin' . substr( sha1( $src . $tmdb . microtime( true ) . wp_rand() ), 0, 10 ),
			'tmdb_id' => $tmdb,
			'src'     => $src,
			'kind'    => 'still',
			'placed'  => 0,
			'x'       => 6,
			'y'       => 6,
			'w'       => 18,
			'z'       => $n + count( $new ) + 1,
		);
	}
	$url = function_exists( 'abh_library_pinboard_edit_url' ) ? abh_library_pinboard_edit_url() : '';
	$link = $url !== ''
		? '<a class="abh-collage-notice-link" href="' . esc_url( $url ) . '">Open Pinboard</a>'
		: 'Open Pinboard';
	if ( ! $new ) {
		return array(
			'pins'    => $pins,
			'added'   => 0,
			'already' => true,
			'pinned'  => true,
			'html'    => 'Those stills are already on your pinboard. ' . $link . '.',
		);
	}
	$pins = abh_profile_collage_write_keep_auto( $user_id, array_merge( $new, $pins ) );
	$ids  = array();
	foreach ( $new as $pin ) {
		$ids[ $pin['id'] ] = true;
	}
	$html = '';
	foreach ( abh_profile_collage_resolve( $user_id, $pins ) as $pin ) {
		if ( empty( $ids[ $pin['id'] ] ) ) {
			continue;
		}
		$html .= abh_profile_collage_shelf_item_html( $pin, true );
	}
	$n = count( $new );
	$msg = $n === 1
		? 'Added 1 still to your pinboard shelf. ' . $link . '.'
		: 'Added ' . (int) $n . ' stills to your pinboard shelf. ' . $link . '.';
	return array(
		'pins'    => $pins,
		'added'   => $n,
		'already' => false,
		'pinned'  => true,
		'html'    => $msg,
		'shelf'   => $html,
	);
}

function abh_profile_collage_remove_movie_stills( $user_id, $tmdb, $post_id = 0 ) {
	$user_id = (int) $user_id;
	$post_id = (int) $post_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 ) {
		return new WP_Error( 'abh_collage', 'Please sign in.' );
	}
	if ( $post_id < 1 && $tmdb !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
	}
	$want = array();
	foreach ( abh_profile_collage_movie_stills( $post_id, 4 ) as $src ) {
		$ok = abh_profile_collage_src_ok( $src );
		if ( $ok !== '' ) {
			$want[ $ok ] = true;
		}
	}
	$keep    = array();
	$removed = 0;
	foreach ( abh_profile_collage_read( $user_id ) as $pin ) {
		$src      = ! empty( $pin['src'] ) ? abh_profile_collage_src_ok( $pin['src'] ) : '';
		$pin_tmdb = function_exists( 'abh_normalize_tmdb_id' )
			? abh_normalize_tmdb_id( isset( $pin['tmdb_id'] ) ? $pin['tmdb_id'] : '' )
			: preg_replace( '/[^0-9]/', '', (string) ( isset( $pin['tmdb_id'] ) ? $pin['tmdb_id'] : '' ) );
		$by_src  = $src !== '' && ! empty( $want[ $src ] );
		$by_film = $tmdb !== '' && $pin_tmdb === $tmdb && ( isset( $pin['kind'] ) ? $pin['kind'] : '' ) === 'still';
		if ( $by_src || $by_film ) {
			$removed++;
			continue;
		}
		$keep[] = $pin;
	}
	if ( $removed < 1 ) {
		return array(
			'pins'     => $keep,
			'removed'  => 0,
			'pinned'   => false,
			'html'     => 'Those stills were not on your pinboard.',
		);
	}
	$pins = abh_profile_collage_write_keep_auto( $user_id, $keep );
	$msg  = $removed === 1
		? 'Removed 1 still from your pinboard.'
		: 'Removed ' . (int) $removed . ' stills from your pinboard.';
	return array(
		'pins'    => $pins,
		'removed' => $removed,
		'pinned'  => false,
		'html'    => $msg,
	);
}

function abh_profile_collage_movie_stills_pinned( $tmdb = '', $post_id = 0 ) {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$post_id = (int) $post_id ? (int) $post_id : (int) get_the_ID();
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	$srcs    = abh_profile_collage_movie_stills( $post_id, 4 );
	if ( ! $srcs ) {
		return false;
	}
	$have = array();
	foreach ( abh_profile_collage_read( get_current_user_id() ) as $pin ) {
		if ( ! empty( $pin['src'] ) ) {
			$have[ $pin['src'] ] = true;
		}
	}
	foreach ( $srcs as $src ) {
		$src = abh_profile_collage_src_ok( $src );
		if ( $src === '' || empty( $have[ $src ] ) ) {
			return false;
		}
	}
	return true;
}

function abh_profile_collage_stills_pin_button( $tmdb = '', $post_id = 0 ) {
	if ( ! abh_profile_collage_enabled() || ! is_user_logged_in() ) {
		return '';
	}
	$post_id = (int) $post_id ? (int) $post_id : (int) get_the_ID();
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $tmdb === '' && function_exists( 'abh_movie_tmdb_id' ) ) {
		$tmdb = abh_movie_tmdb_id();
	}
	if ( $tmdb === '' ) {
		return '';
	}
	$on      = abh_profile_collage_movie_stills_pinned( $tmdb, $post_id );
	$hidden  = abh_profile_collage_movie_in_library( $tmdb ) ? '' : ' hidden';
	$class   = 'abh-collage-pin' . ( $on ? ' is-pinned' : '' );
	$label   = $on
		? 'Remove this movie\'s stills from the pinboard'
		: 'Add this movie\'s stills to the pinboard shelf';
	$html    = '<button type="button" class="' . esc_attr( $class ) . '"' . $hidden . ' data-tmdb="' . esc_attr( $tmdb ) . '" data-movie="' . esc_attr( (string) $post_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_profile_collage' ) ) . '" aria-label="' . esc_attr( $label ) . '">';
	$html   .= '<span class="abh-collage-pin-icon" aria-hidden="true"></span>';
	$html   .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( $label ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $label ) . '</span>';
	$html   .= '</button>';
	return $html;
}

/**
 * Drop every pin for a film that is no longer on Someday, Next Up, or Watched.
 *
 * One library row is the film on every shelf, so this runs after that row is
 * gone. Auto boards stay auto (and can fill the gap); a saved layout keeps
 * the remaining pictures where they are.
 */
function abh_profile_collage_drop_movie( $user_id, $tmdb_id ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb_id )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $user_id < 1 || $tmdb === '' || ! abh_profile_collage_has_saved( $user_id ) ) {
		return 0;
	}
	if ( function_exists( 'abh_library_get_by_tmdb' ) && abh_library_get_by_tmdb( $user_id, $tmdb ) ) {
		return 0;
	}
	$meta     = abh_profile_collage_meta_decode( get_user_meta( $user_id, ABH_PROFILE_COLLAGE_META, true ) );
	$keep     = array();
	$dropped  = 0;
	foreach ( abh_profile_collage_read( $user_id ) as $pin ) {
		$pin_tmdb = function_exists( 'abh_normalize_tmdb_id' )
			? abh_normalize_tmdb_id( isset( $pin['tmdb_id'] ) ? $pin['tmdb_id'] : '' )
			: preg_replace( '/[^0-9]/', '', (string) ( isset( $pin['tmdb_id'] ) ? $pin['tmdb_id'] : '' ) );
		if ( $pin_tmdb !== '' && $pin_tmdb === $tmdb ) {
			$dropped++;
			continue;
		}
		$keep[] = $pin;
	}
	if ( $dropped < 1 ) {
		return 0;
	}
	$auto = ! empty( $meta['auto'] ) ? 1 : 0;
	abh_profile_collage_write(
		$user_id,
		$keep,
		isset( $meta['frame_y'] ) ? $meta['frame_y'] : null,
		isset( $meta['board_h'] ) ? $meta['board_h'] : null,
		array(
			'auto'      => $auto,
			'auto_full' => $auto ? 0 : (int) ! empty( $meta['auto_full'] ),
		)
	);
	return $dropped;
}

function abh_profile_collage_remove( $user_id, $id = '', $src = '' ) {
	$user_id = (int) $user_id;
	$id      = sanitize_key( (string) $id );
	$src     = abh_profile_collage_src_ok( $src );
	$keep    = array();
	foreach ( abh_profile_collage_read( $user_id ) as $pin ) {
		$by_id  = $id !== '' && $pin['id'] === $id;
		$by_src = $src !== '' && ! empty( $pin['src'] ) && $pin['src'] === $src;
		if ( $by_id || $by_src ) {
			continue;
		}
		$keep[] = $pin;
	}
	return abh_profile_collage_write( $user_id, $keep );
}

function abh_profile_collage_set_placed( $user_id, $id, $placed, $x = null, $y = null, $w = null ) {
	$user_id = (int) $user_id;
	$id      = sanitize_key( (string) $id );
	$placed  = $placed ? 1 : 0;
	$pins    = abh_profile_collage_read( $user_id );
	$z       = 1;
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['placed'] ) && (int) $pin['z'] > $z ) {
			$z = (int) $pin['z'];
		}
	}
	$found = false;
	foreach ( $pins as $i => $pin ) {
		if ( $pin['id'] !== $id ) {
			continue;
		}
		$pins[ $i ]['placed'] = $placed;
		if ( $placed ) {
			if ( $x !== null ) {
				$pins[ $i ]['x'] = (float) $x;
			}
			if ( $y !== null ) {
				$pins[ $i ]['y'] = (float) $y;
			}
			if ( $w !== null ) {
				$pins[ $i ]['w'] = (float) $w;
			}
			$pins[ $i ]['z'] = $z + 1;
		}
		$found = true;
		break;
	}
	if ( ! $found ) {
		return new WP_Error( 'abh_collage', 'Pin not found.' );
	}
	$pins = abh_profile_collage_write( $user_id, $pins );
	$show = abh_profile_collage_resolve( $user_id, $pins );
	$html = '';
	foreach ( $show as $pin ) {
		if ( $pin['id'] !== $id ) {
			continue;
		}
		$html = $placed ? abh_profile_collage_pin_html( $pin, true ) : abh_profile_collage_shelf_item_html( $pin, true );
		break;
	}
	if ( $html === '' ) {
		return new WP_Error( 'abh_collage', 'Could not update that pin.' );
	}
	return array( 'pins' => $pins, 'html' => $html, 'placed' => $placed );
}

function abh_profile_collage_place_many( $user_id, $placements ) {
	$user_id     = (int) $user_id;
	$placements  = is_array( $placements ) ? $placements : array();
	$pins        = abh_profile_collage_read( $user_id );
	$by_id       = array();
	foreach ( $pins as $i => $pin ) {
		$by_id[ $pin['id'] ] = $i;
	}
	$z = 1;
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['placed'] ) && (int) $pin['z'] > $z ) {
			$z = (int) $pin['z'];
		}
	}
	$did = array();
	foreach ( $placements as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		if ( $id === '' || ! isset( $by_id[ $id ] ) ) {
			continue;
		}
		$i                    = $by_id[ $id ];
		$z++;
		$pins[ $i ]['placed'] = 1;
		if ( isset( $row['x'] ) ) {
			$pins[ $i ]['x'] = (float) $row['x'];
		}
		if ( isset( $row['y'] ) ) {
			$pins[ $i ]['y'] = (float) $row['y'];
		}
		if ( isset( $row['w'] ) ) {
			$pins[ $i ]['w'] = (float) $row['w'];
		}
		$pins[ $i ]['z'] = $z;
		$did[]           = $id;
	}
	if ( ! $did ) {
		return new WP_Error( 'abh_collage', 'No images to add.' );
	}
	$pins = abh_profile_collage_write( $user_id, $pins );
	$show = abh_profile_collage_resolve( $user_id, $pins );
	$html = '';
	foreach ( $show as $pin ) {
		if ( empty( $pin['placed'] ) || ! in_array( $pin['id'], $did, true ) ) {
			continue;
		}
		$html .= abh_profile_collage_pin_html( $pin, true );
	}
	return array(
		'pins' => $pins,
		'html' => $html,
		'ids'  => $did,
	);
}

add_action(
	'wp_ajax_abh_profile_collage_place',
	function () {
		$uid = abh_profile_collage_require_owner();
		$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$x   = isset( $_POST['x'] ) ? (float) $_POST['x'] : 8;
		$y   = isset( $_POST['y'] ) ? (float) $_POST['y'] : 8;
		$w   = isset( $_POST['w'] ) ? (float) $_POST['w'] : 14;
		$out = abh_profile_collage_set_placed( $uid, $id, 1, $x, $y, $w );
		if ( is_wp_error( $out ) ) {
			abh_profile_collage_error( $out );
		}
		if ( is_array( $out ) && function_exists( 'abh_library_list_counts' ) ) {
			$out['counts'] = abh_library_list_counts( $uid );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_place_many',
	function () {
		$uid  = abh_profile_collage_require_owner();
		$raw  = isset( $_POST['placements'] ) ? wp_unslash( $_POST['placements'] ) : '';
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$out  = abh_profile_collage_place_many( $uid, is_array( $data ) ? $data : array() );
		if ( is_wp_error( $out ) ) {
			abh_profile_collage_error( $out );
		}
		if ( is_array( $out ) && function_exists( 'abh_library_list_counts' ) ) {
			$out['counts'] = abh_library_list_counts( $uid );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_unplace',
	function () {
		$uid = abh_profile_collage_require_owner();
		$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$out = abh_profile_collage_set_placed( $uid, $id, 0 );
		if ( is_wp_error( $out ) ) {
			abh_profile_collage_error( $out );
		}
		if ( is_array( $out ) && function_exists( 'abh_library_list_counts' ) ) {
			$out['counts'] = abh_library_list_counts( $uid );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_candidates',
	function () {
		$uid = abh_profile_collage_require_owner();
		wp_send_json_success( array( 'items' => abh_profile_collage_candidates( $uid ) ) );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_random',
	function () {
		$uid  = abh_profile_collage_require_owner();
		$raw  = isset( $_POST['pins'] ) ? wp_unslash( $_POST['pins'] ) : '';
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$current = is_array( $data ) ? abh_profile_collage_normalize( $data ) : abh_profile_collage_read( $uid );
		$added   = abh_profile_collage_random_board( $uid, $current );
		if ( is_wp_error( $added ) ) {
			abh_profile_collage_error( $added );
		}
		$shelf = '';
		foreach ( abh_profile_collage_resolve( $uid, $added ) as $pin ) {
			$shelf .= abh_profile_collage_shelf_item_html( $pin, true );
		}
		wp_send_json_success(
			array(
				'shelf' => $shelf,
				'total' => count( $current ) + count( $added ),
				'cap'   => (int) ABH_PROFILE_COLLAGE_CAP,
			)
		);
	}
);

add_action(
	'wp_footer',
	function () {
		if ( ! abh_profile_collage_enabled() || ! is_user_logged_in() ) {
			return;
		}
		$on_edit = function_exists( 'abh_library_is_pinboard_edit' ) && abh_library_is_pinboard_edit();
		if ( ! $on_edit ) {
			return;
		}
		?>
<div id="abh-shelf-lightbox" class="abh-lightbox" hidden>
  <button type="button" class="abh-lightbox-close" aria-label="Close">&times;</button>
  <button type="button" class="abh-lightbox-prev" aria-label="Previous">&#8249;</button>
  <img class="abh-lightbox-img" alt="" />
  <button type="button" class="abh-lightbox-next" aria-label="Next">&#8250;</button>
</div>
<script>
(function () {
  var wrap = document.querySelector(".abh-profile-collage-wrap");
  var board = wrap && wrap.querySelector(".abh-profile-collage");
  var shelf = document.querySelector(".abh-profile-shelf");
  var shelfList = shelf && shelf.querySelector(".abh-profile-shelf-list");
  var shelfEmpty = shelf && shelf.querySelector(".abh-profile-empty");
  var ajax = wrap ? (wrap.getAttribute("data-ajax") || "") : "";
  if (!wrap || !board || !ajax) return;
  function collageNotice(msg, html) {
    var n = document.getElementById("abh-collage-notice");
    if (!n) {
      n = document.createElement("div");
      n.id = "abh-collage-notice";
      n.setAttribute("role", "status");
      document.body.appendChild(n);
    }
    if (html) n.innerHTML = html;
    else n.textContent = msg;
    n.hidden = false;
    clearTimeout(n._t);
    n._t = setTimeout(function () { n.hidden = true; }, html ? 8000 : 4200);
  }
  var nonce = board.getAttribute("data-nonce") || "";
  var drag = null;
  var frameDrag = null;
  var boardDrag = null;
  var COVER_H = 624 / 1640 * 100;
  var LETTER_H = 11 / 8.5 * 100;
  var MIN_BOARD_H = COVER_H;
  var MAX_BOARD_H = LETTER_H * 2;
  var boardH = parseFloat(board.getAttribute("data-board-h") || String(COVER_H)) || COVER_H;
  var frameY = parseFloat(board.getAttribute("data-frame-y") || "0");
  var shelfDrag = null;
  var light = document.getElementById("abh-shelf-lightbox");
  var lightImg = light && light.querySelector(".abh-lightbox-img");
  var lightPrev = light && light.querySelector(".abh-lightbox-prev");
  var lightNext = light && light.querySelector(".abh-lightbox-next");
  var lightIndex = 0;

  function shelfItems() {
    return shelfList ? Array.prototype.slice.call(shelfList.querySelectorAll(".abh-profile-shelf-item")) : [];
  }

  function shelfFullUrl(item) {
    var img = item && item.querySelector("img");
    var src = (img && (img.currentSrc || img.src)) || (item && item.getAttribute("data-src")) || "";
    return src.replace(/\/w\d+\//, "/original/");
  }

  function openShelfLight(item) {
    if (!light || !lightImg || !item) return;
    var items = shelfItems();
    lightIndex = items.indexOf(item);
    if (lightIndex < 0) return;
    var many = items.length > 1;
    if (lightPrev) lightPrev.hidden = !many;
    if (lightNext) lightNext.hidden = !many;
    showShelfLight();
  }

  function showShelfLight() {
    var items = shelfItems();
    if (!items.length) return;
    lightIndex = (lightIndex + items.length) % items.length;
    var item = items[lightIndex];
    var img = item.querySelector("img");
    lightImg.src = shelfFullUrl(item);
    lightImg.alt = (img && img.alt) || "";
    light.hidden = false;
    document.body.style.overflow = "hidden";
  }

  function closeShelfLight() {
    if (!light) return;
    light.hidden = true;
    if (lightImg) lightImg.src = "";
    document.body.style.overflow = "";
  }

  function pinsPayload() {
    var out = Array.prototype.map.call(board.querySelectorAll(".abh-profile-pin"), function (pin) {
      var img = pin.querySelector("img");
      var face = pin.querySelector(".abh-profile-pin-face");
      return {
        id: pin.getAttribute("data-pin-id") || "",
        tmdb_id: pin.getAttribute("data-tmdb") || "",
        src: pin.getAttribute("data-src") || "",
        poster: (img && img.getAttribute("src")) || "",
        title: (img && img.getAttribute("alt")) || "",
        url: (face && face.getAttribute("href")) || "",
        kind: pin.getAttribute("data-kind") || "poster",
        placed: 1,
        x: parseFloat(pin.getAttribute("data-x") || "0"),
        y: parseFloat(pin.getAttribute("data-y") || "0"),
        w: parseFloat(pin.getAttribute("data-w") || "14"),
        z: parseInt(pin.getAttribute("data-z") || "1", 10)
      };
    });
    if (shelfList) {
      Array.prototype.forEach.call(shelfList.querySelectorAll(".abh-profile-shelf-item"), function (item) {
        var kind = item.getAttribute("data-kind") || "poster";
        out.push({
          id: item.getAttribute("data-pin-id") || "",
          tmdb_id: item.getAttribute("data-tmdb") || "",
          src: item.getAttribute("data-src") || "",
          kind: kind,
          placed: 0,
          x: 6,
          y: 6,
          w: kind === "still" ? 18 : 14,
          z: 1
        });
      });
    }
    return out;
  }

  function syncShelfEmpty() {
    if (!shelfEmpty || !shelfList) return;
    shelfEmpty.hidden = !!shelfList.querySelector(".abh-profile-shelf-item");
    syncAddAll();
  }

  function syncAddAll() {
    var btn = pinsRoot.querySelector(".abh-profile-collage-add-all");
    if (!btn) return;
    var n = shelfList ? shelfList.querySelectorAll(".abh-profile-shelf-item").length : 0;
    btn.hidden = n < 1;
    btn.textContent = n > 1 ? "Add all (" + n + ")" : "Add all";
  }

  function post(action, extra) {
    var body = new URLSearchParams();
    body.set("action", action);
    body.set("nonce", nonce);
    if (extra) {
      Object.keys(extra).forEach(function (key) {
        body.set(key, extra[key]);
      });
    }
    return fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); });
  }

  function saveBoard() {
    var extra = { pins: JSON.stringify(pinsPayload()), frame_y: String(frameY), board_h: String(boardH) };
    var box = profileForm && profileForm.querySelector('input[name="abh_show_pinboard"]');
    if (box) extra.show_pinboard = box.checked ? "1" : "0";
    return post("abh_profile_collage_save", extra);
  }

  function frameH() {
    return boardH > 0 ? COVER_H / boardH * 100 : 100;
  }

  function clampBoardH(h) {
    return Math.max(MIN_BOARD_H, Math.min(MAX_BOARD_H, h));
  }

  function clampFrameY(y) {
    return Math.max(0, Math.min(100 - frameH(), y));
  }

  function applyBoardSize() {
    boardH = clampBoardH(boardH);
    board.setAttribute("data-board-h", String(boardH));
    wrap.style.setProperty("--abh-board-h", String(boardH));
    board.style.aspectRatio = "100 / " + boardH;
    applyFrame();
    void board.offsetHeight;
  }

  function scalePinYs(fromH, toH) {
    if (!fromH || fromH === toH) return;
    var f = fromH / toH;
    Array.prototype.forEach.call(board.querySelectorAll(".abh-profile-pin"), function (pin) {
      if (drag && !drag.resize && pin === drag.pin) return;
      var y = parseFloat(pin.getAttribute("data-y") || "0") * f;
      var x = parseFloat(pin.getAttribute("data-x") || "0");
      var w = parseFloat(pin.getAttribute("data-w") || "14");
      var z = parseInt(pin.getAttribute("data-z") || "1", 10);
      applyPin(pin, x, y, w, z);
    });
    frameY = frameY * f;
  }

  function growBoardTo(nextH) {
    nextH = clampBoardH(nextH);
    if (nextH <= boardH + 0.05) return false;
    var from = boardH;
    boardH = nextH;
    scalePinYs(from, boardH);
    applyBoardSize();
    return true;
  }

  function applyFrame() {
    frameY = clampFrameY(frameY);
    var el = board.querySelector(".abh-profile-frame");
    if (el) {
      el.style.top = frameY + "%";
      el.style.height = frameH() + "%";
    }
    board.setAttribute("data-frame-y", String(frameY));
    wrap.style.setProperty("--abh-frame-y", String(frameY));
  }

  function ensureFrame() {
    if (!board.classList.contains("is-editing")) return;
    var el = board.querySelector(".abh-profile-frame");
    if (!el) {
      el = document.createElement("div");
      el.className = "abh-profile-frame";
      el.innerHTML = '<button type="button" class="abh-profile-frame-drag">Profile</button>';
      board.appendChild(el);
    }
    var handle = board.querySelector(".abh-profile-board-resize");
    if (!handle) {
      handle = document.createElement("button");
      handle.type = "button";
      handle.className = "abh-profile-board-resize";
      handle.setAttribute("aria-label", "Resize pinboard");
      handle.title = "Resize pinboard";
      board.appendChild(handle);
    }
    applyBoardSize();
  }

  function applyEditorParts(data) {
    if (!data) return;
    board.innerHTML = data.board || "";
    if (shelfList) shelfList.innerHTML = data.shelf || "";
    var count = document.querySelector(".abh-profile-shelf-count");
    if (count && data.total != null && data.cap != null) {
      count.textContent = String(data.total) + " of " + String(data.cap);
    }
    if (data.frame_y != null) frameY = parseFloat(data.frame_y) || 0;
    if (data.board_h != null) boardH = parseFloat(data.board_h) || COVER_H;
    syncShelfEmpty();
    if (typeof syncShelfSelect === "function") syncShelfSelect();
    fitBoard();
  }

  var pinsRoot = document.querySelector(".abh-library-pins") || wrap;
  var profileForm = document.querySelector(".abh-profile-library-bit form.abh-profile-form");
  var undoBtn = pinsRoot.querySelector(".abh-profile-collage-undo");
  var undoStack = [];
  var UNDO_LIMIT = 8;

  function editorSnapshot() {
    var count = document.querySelector(".abh-profile-shelf-count");
    return {
      board: board.innerHTML,
      shelf: shelfList ? shelfList.innerHTML : "",
      pins: pinsPayload(),
      frameY: frameY,
      boardH: boardH,
      count: count ? count.textContent : ""
    };
  }

  function setUndoAvailable() {
    if (undoBtn) undoBtn.hidden = !undoStack.length;
  }

  function pushUndo(snap) {
    undoStack.push(snap || editorSnapshot());
    if (undoStack.length > UNDO_LIMIT) undoStack.shift();
    setUndoAvailable();
  }

  function markUndo() {
    pushUndo(editorSnapshot());
  }

  function restoreUndo() {
    if (!undoStack.length) return;
    var snap = undoStack.pop();
    setUndoAvailable();
    board.innerHTML = snap.board;
    if (shelfList) shelfList.innerHTML = snap.shelf;
    frameY = snap.frameY;
    boardH = snap.boardH != null ? snap.boardH : boardH;
    var count = document.querySelector(".abh-profile-shelf-count");
    if (count && snap.count) count.textContent = snap.count;
    setOpenChrome(null);
    syncShelfEmpty();
    if (typeof syncShelfSelect === "function") syncShelfSelect();
    ensureFrame();
    fitBoard();
  }

  if (undoBtn) {
    undoBtn.addEventListener("click", function () {
      restoreUndo();
    });
  }
  document.addEventListener("keydown", function (e) {
    if (!(e.metaKey || e.ctrlKey) || e.key !== "z" || e.shiftKey || e.altKey) return;
    var tag = (e.target && e.target.tagName) || "";
    if (tag === "INPUT" || tag === "TEXTAREA" || (e.target && e.target.isContentEditable)) return;
    if (!undoStack.length) return;
    e.preventDefault();
    restoreUndo();
  });

  function pinCap() {
    var el = document.querySelector(".abh-profile-shelf-count");
    var m = el && (el.textContent || "").match(/of\s+(\d+)/);
    return m ? parseInt(m[1], 10) : 99;
  }

  function liveTotal() {
    var n = board.querySelectorAll(".abh-profile-pin").length;
    if (shelfList) n += shelfList.querySelectorAll(".abh-profile-shelf-item").length;
    return n;
  }

  function syncCapCount() {
    var el = document.querySelector(".abh-profile-shelf-count");
    if (el) el.textContent = String(liveTotal()) + " of " + String(pinCap());
  }

  function attr(s) {
    return String(s || "").replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;");
  }

  function pinToolsHtml() {
    return '<button type="button" class="abh-profile-pin-resize" aria-label="Resize"></button>' +
      '<div class="abh-profile-pin-tools">' +
      '<button type="button" class="abh-profile-pin-front" aria-label="Bring forward" title="Bring forward"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><rect x="3" y="6" width="10" height="10" rx="1.4" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="7" y="3" width="10" height="10" rx="1.4" fill="currentColor"/></svg></button>' +
      '<button type="button" class="abh-profile-pin-back" aria-label="Send back" title="Send back"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><rect x="7" y="3" width="10" height="10" rx="1.4" fill="none" stroke="currentColor" stroke-width="1.6"/><rect x="3" y="6" width="10" height="10" rx="1.4" fill="currentColor"/></svg></button>' +
      '<button type="button" class="abh-profile-pin-zoom-out" aria-label="Zoom out" title="Zoom out">−</button>' +
      '<button type="button" class="abh-profile-pin-zoom-in" aria-label="Zoom in" title="Zoom in">+</button>' +
      '<button type="button" class="abh-profile-pin-unpin" aria-label="Put back on shelf" title="Put back on shelf"><svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M5.5 5.5 14.5 14.5M14.5 5.5 5.5 14.5"/></svg></button>' +
      "</div>";
  }

  function pinHtmlFromItem(item, x, y, w) {
    var kind = item.getAttribute("data-kind") || "poster";
    var id = item.getAttribute("data-pin-id") || "";
    var img = item.querySelector("img");
    var src = item.getAttribute("data-src") || (img && img.getAttribute("src")) || "";
    var z = maxZ() + 1;
    var cls = "abh-profile-pin" + (kind === "still" ? " is-still" : "");
    var style = "left:" + x + "%;top:" + y + "%;width:" + w + "%;z-index:" + z + ";";
    var imgHtml = img ? img.outerHTML : '<img src="' + attr(src) + '" alt="" draggable="false" />';
    return '<div class="' + cls + '" data-pin-id="' + attr(id) + '" data-tmdb="' + attr(item.getAttribute("data-tmdb")) + '" data-src="' + attr(src) + '" data-kind="' + attr(kind) + '" data-x="' + x + '" data-y="' + y + '" data-w="' + w + '" data-z="' + z + '" style="' + style + '"><div class="abh-profile-pin-face">' + imgHtml + "</div>" + pinToolsHtml() + "</div>";
  }

  function shelfHtmlFromPin(pin) {
    var kind = pin.getAttribute("data-kind") || "poster";
    var id = pin.getAttribute("data-pin-id") || "";
    var img = pin.querySelector("img");
    var src = pin.getAttribute("data-src") || (img && img.getAttribute("src")) || "";
    var title = (img && img.getAttribute("alt")) || "";
    var cls = "abh-profile-shelf-item is-owner" + (kind === "still" ? " is-still" : "");
    var imgHtml = img ? img.outerHTML : '<img src="' + attr(src) + '" alt="' + attr(title) + '" draggable="false" />';
    return '<div class="' + cls + '" data-pin-id="' + attr(id) + '" data-tmdb="' + attr(pin.getAttribute("data-tmdb")) + '" data-src="' + attr(src) + '" data-kind="' + attr(kind) + '"><div class="abh-profile-shelf-face" title="Drag onto the pinboard">' + imgHtml + '</div><button type="button" class="abh-profile-shelf-pick" aria-pressed="false" aria-label="Select"></button><button type="button" class="abh-profile-shelf-unpin" aria-label="Unpin" title="Unpin">&times;</button><span class="abh-profile-shelf-title">' + String(title || "").replace(/&/g, "&amp;").replace(/</g, "&lt;") + "</span></div>";
  }

  function pullLibraryImages(btn) {
    btn.disabled = true;
    var snap = editorSnapshot();
    post("abh_profile_collage_random", { pins: JSON.stringify(pinsPayload()), frame_y: String(frameY) }).then(function (res) {
      btn.disabled = false;
      if (!res || !res.success) {
        var msg = res && res.data && res.data.message ? res.data.message : "Could not pull library images.";
        collageNotice(msg, res && res.data && res.data.html);
        return;
      }
      var data = res.data || {};
      if (!data.shelf) return;
      pushUndo(snap);
      if (shelfList) {
        shelfList.insertAdjacentHTML("afterbegin", data.shelf);
        shelfList.scrollLeft = 0;
      }
      syncShelfEmpty();
      syncCapCount();
    }).catch(function () {
      btn.disabled = false;
    });
  }

  function clearBoardLocal() {
    var pins = board.querySelectorAll(".abh-profile-pin");
    if (!pins.length) return;
    markUndo();
    Array.prototype.forEach.call(pins, function (pin) {
      if (shelfList) shelfList.insertAdjacentHTML("afterbegin", shelfHtmlFromPin(pin));
      pin.remove();
    });
    setOpenChrome(null);
    boardH = COVER_H;
    frameY = 0;
    syncShelfEmpty();
    if (typeof syncShelfSelect === "function") syncShelfSelect();
    syncCapCount();
    applyBoardSize();
    fitBoard();
  }

  var randomBtn = pinsRoot.querySelector(".abh-profile-collage-random");
  if (randomBtn) {
    randomBtn.addEventListener("click", function () {
      pullLibraryImages(randomBtn);
    });
  }
  var addAllBtn = pinsRoot.querySelector(".abh-profile-collage-add-all");
  if (addAllBtn) {
    addAllBtn.addEventListener("click", function () {
      addAllShelf();
    });
  }
  var shuffleBtn = pinsRoot.querySelector(".abh-profile-collage-shuffle");
  if (shuffleBtn) {
    shuffleBtn.addEventListener("click", function () {
      shuffleBoardPins();
    });
  }
  var clearBtn = pinsRoot.querySelector(".abh-profile-collage-clear");
  if (clearBtn) {
    clearBtn.addEventListener("click", function () {
      clearBoardLocal();
    });
  }
  var saveBtn = pinsRoot.querySelector(".abh-profile-collage-save");
  if (saveBtn) {
    saveBtn.addEventListener("click", function () {
      saveBtn.disabled = true;
      saveBoard().catch(function () { return null; }).then(function (res) {
        if (!finishSave(res)) saveBtn.disabled = false;
      });
    });
  }

  function finishSave(res) {
    if (res && res.success === false) {
      collageNotice((res.data && (res.data.message || res.data.html)) || "Could not save.");
      return false;
    }
    var view = pinsRoot.getAttribute("data-view-url") || "";
    if (view) {
      window.location.href = view;
      return true;
    }
    if (profileForm) {
      HTMLFormElement.prototype.submit.call(profileForm);
      return true;
    }
    return false;
  }
  if (profileForm) {
    profileForm.addEventListener("submit", function (e) {
      e.preventDefault();
      var btn = profileForm.querySelector(".abh-profile-save");
      if (btn) btn.disabled = true;
      saveBoard().catch(function () { return null; }).then(function (res) {
        if (!finishSave(res) && btn) btn.disabled = false;
      });
    });
    var preview = profileForm.querySelector(".abh-profile-view-link");
    if (preview) {
      preview.addEventListener("click", function (e) {
        e.preventDefault();
        var href = preview.getAttribute("href") || "";
        try {
          sessionStorage.setItem("abh_collage_preview", JSON.stringify({
            uid: parseInt(wrap.getAttribute("data-user") || "0", 10) || 0,
            pins: pinsPayload(),
            frame_y: frameY,
            board_h: boardH
          }));
        } catch (err) {}
        if (href) window.location.href = href;
      });
    }
  }

  function keepPinsInView() {
    if (drag) return;
    Array.prototype.forEach.call(board.querySelectorAll(".abh-profile-pin"), function (pin) {
      var x = parseFloat(pin.getAttribute("data-x") || "0");
      var y = parseFloat(pin.getAttribute("data-y") || "0");
      var w = parseFloat(pin.getAttribute("data-w") || "14");
      var z = parseInt(pin.getAttribute("data-z") || "1", 10);
      var nx = clampPos(x, w);
      var ny = clampPos(y, pinHeightPct(pin));
      if (Math.abs(nx - x) > 0.01 || Math.abs(ny - y) > 0.01) {
        applyPin(pin, nx, ny, w, z);
      }
    });
  }

  function fitBoard() {
    board.style.minHeight = "";
    board.style.height = "";
    ensureFrame();
    keepPinsInView();
    adoptAllChrome();
    placeAllChrome();
    syncShuffle();
  }

  function syncShuffle() {
    if (!shuffleBtn) return;
    shuffleBtn.hidden = board.querySelectorAll(".abh-profile-pin").length < 2;
  }

  function applyPin(pin, x, y, w, z) {
    pin.setAttribute("data-x", String(x));
    pin.setAttribute("data-y", String(y));
    pin.setAttribute("data-w", String(w));
    pin.setAttribute("data-z", String(z));
    pin.style.left = x + "%";
    pin.style.top = y + "%";
    pin.style.width = w + "%";
    pin.style.zIndex = String(z);
    placePinChrome(pin);
  }

  function pinIdSel(id) {
    return '.abh-profile-pin[data-pin-id="' + String(id || "").replace(/\\/g, "").replace(/"/g, "") + '"]';
  }

  function chromeLayer() {
    var layer = board.querySelector(".abh-profile-collage-chrome");
    if (!layer) {
      layer = document.createElement("div");
      layer.className = "abh-profile-collage-chrome";
      board.appendChild(layer);
    } else if (layer.nextSibling) {
      board.appendChild(layer);
    }
    return layer;
  }

  function adoptPinChrome(pin) {
    var layer = chromeLayer();
    var id = pin.getAttribute("data-pin-id") || "";
    var tools = pin.querySelector(".abh-profile-pin-tools");
    var handle = pin.querySelector(".abh-profile-pin-resize");
    if (tools) {
      tools.setAttribute("data-pin-id", id);
      layer.appendChild(tools);
    }
    if (handle) {
      handle.setAttribute("data-pin-id", id);
      layer.appendChild(handle);
    }
  }

  function adoptAllChrome() {
    Array.prototype.forEach.call(board.querySelectorAll(".abh-profile-pin"), adoptPinChrome);
    var layer = chromeLayer();
    Array.prototype.forEach.call(layer.querySelectorAll("[data-pin-id]"), function (el) {
      if (!board.querySelector(pinIdSel(el.getAttribute("data-pin-id")))) {
        el.remove();
      }
    });
  }

  function pinFromChrome(el) {
    var host = el && el.closest("[data-pin-id]");
    if (!host) return null;
    return board.querySelector(pinIdSel(host.getAttribute("data-pin-id")));
  }

  function chromeForPin(pin, cls) {
    var id = pin.getAttribute("data-pin-id") || "";
    var layer = board.querySelector(".abh-profile-collage-chrome");
    if (!layer) return pin.querySelector("." + cls);
    return layer.querySelector("." + cls + pinIdSel(id).replace(".abh-profile-pin", ""));
  }

  function placePinChrome(pin) {
    var tools = chromeForPin(pin, "abh-profile-pin-tools");
    var handle = chromeForPin(pin, "abh-profile-pin-resize");
    var visLeft = Math.max(0, pin.offsetLeft);
    var visTop = Math.max(0, pin.offsetTop);
    var visW = Math.min(pin.offsetWidth, board.clientWidth - visLeft);
    var visH = Math.min(pin.offsetHeight, board.clientHeight - visTop);
    if (visW < 8 || visH < 8) return;
    if (tools) {
      tools.style.right = "auto";
      tools.style.left = visLeft + 4 + "px";
      var th = tools.offsetHeight || 28;
      var floatTop = visTop - th - 4;
      tools.style.top = (floatTop >= 2 ? floatTop : visTop + 4) + "px";
    }
    if (handle) {
      handle.style.right = "auto";
      handle.style.bottom = "auto";
      handle.style.left = Math.max(visLeft, visLeft + visW - 16) + "px";
      handle.style.top = Math.max(visTop, visTop + visH - 16) + "px";
    }
  }

  function placeAllChrome() {
    Array.prototype.forEach.call(board.querySelectorAll(".abh-profile-pin"), placePinChrome);
    setOpenChrome(openPin);
  }

  var openPin = null;
  function setOpenChrome(pin) {
    if (pin && !pin.isConnected) pin = null;
    openPin = pin;
    var id = pin ? pin.getAttribute("data-pin-id") || "" : "";
    var layer = board.querySelector(".abh-profile-collage-chrome");
    if (!layer) return;
    Array.prototype.forEach.call(layer.querySelectorAll(".abh-profile-pin-tools, .abh-profile-pin-resize"), function (el) {
      el.classList.toggle("is-open", !!id && el.getAttribute("data-pin-id") === id);
    });
  }

  function clampPos(pos, sizePct) {
    sizePct = Number(sizePct) || 14;
    var keep = Math.max(6, sizePct * 0.12);
    if (keep > 18) keep = 18;
    var min = keep - sizePct;
    var max = 100 - keep;
    if (min > max) {
      return Math.max(100 - sizePct, Math.min(0, pos));
    }
    return Math.max(min, Math.min(max, pos));
  }

  function pinPointFromEvent(e) {
    var rect = board.getBoundingClientRect();
    var w = rect.width || 1;
    var h = rect.height || 1;
    return {
      x: ((e.clientX - drag.grabPxX - rect.left) / w) * 100,
      y: ((e.clientY - drag.grabPxY - rect.top) / h) * 100
    };
  }

  function pinHeightPct(pin) {
    var h = board.clientHeight || 1;
    return (pin.offsetHeight / h) * 100;
  }

  function zoomPin(pin, factor, focusX, focusY) {
    var x = parseFloat(pin.getAttribute("data-x") || "0");
    var y = parseFloat(pin.getAttribute("data-y") || "0");
    var w = parseFloat(pin.getAttribute("data-w") || "14");
    var z = parseInt(pin.getAttribute("data-z") || "1", 10);
    var next = Math.max(8, Math.min(400, w * factor));
    if (next === w) return;
    var scale = next / w;
    x = focusX - (focusX - x) * scale;
    y = focusY - (focusY - y) * scale;
    applyPin(pin, x, y, next, z);
    applyPin(pin, clampPos(x, next), clampPos(y, pinHeightPct(pin)), next, z);
  }

  function maxZ() {
    var z = 1;
    Array.prototype.forEach.call(board.querySelectorAll(".abh-profile-pin"), function (pin) {
      var n = parseInt(pin.getAttribute("data-z") || "1", 10);
      if (n > z) z = n;
    });
    return z;
  }

  function onMove(e) {
    if (boardDrag) {
      var nextPx = Math.max(48, boardDrag.startPx + (e.clientY - boardDrag.startY));
      var nextH = clampBoardH(boardDrag.origH * nextPx / boardDrag.startPx);
      var minH = MIN_BOARD_H;
      var i;
      for (i = 0; i < boardDrag.pins.length; i++) {
        var need = (boardDrag.pins[i].y + boardDrag.pins[i].h) / 100 * boardDrag.origH + 2;
        if (need > minH) minH = need;
      }
      nextH = Math.max(minH, nextH);
      var f = boardDrag.origH / nextH;
      for (i = 0; i < boardDrag.pins.length; i++) {
        var p = boardDrag.pins[i];
        applyPin(p.el, p.x, p.y * f, p.w, p.z);
      }
      boardH = nextH;
      frameY = boardDrag.origFrame * f;
      applyBoardSize();
      fitBoard();
      return;
    }
    if (frameDrag) {
      var dy = ((e.clientY - frameDrag.startY) / frameDrag.rect.height) * 100;
      frameY = clampFrameY(frameDrag.origY + dy);
      applyFrame();
      return;
    }
    if (!drag) return;
    if (Math.abs(e.clientX - drag.startX) > 5 || Math.abs(e.clientY - drag.startY) > 5) {
      drag.moved = true;
    }
    var dx = ((e.clientX - drag.startX) / drag.rect.width) * 100;
    var dy = ((e.clientY - drag.startY) / drag.rect.height) * 100;
    if (drag.resize) {
      var w = Math.max(8, Math.min(400, drag.origW + dx));
      applyPin(drag.pin, drag.origX, drag.origY, w, parseInt(drag.pin.getAttribute("data-z") || "1", 10));
      var y = clampPos(drag.origY, pinHeightPct(drag.pin));
      var x = clampPos(drag.origX, w);
      applyPin(drag.pin, x, y, w, parseInt(drag.pin.getAttribute("data-z") || "1", 10));
    } else {
      var z = parseInt(drag.pin.getAttribute("data-z") || "1", 10);
      var pos = pinPointFromEvent(e);
      var hPct = pinHeightPct(drag.pin);
      if (pos.y + hPct > 100) {
        var nextH = clampBoardH(boardH * (pos.y + hPct + 1.25) / 100);
        if (growBoardTo(nextH)) {
          pos = pinPointFromEvent(e);
          hPct = pinHeightPct(drag.pin);
        }
      }
      applyPin(drag.pin, clampPos(pos.x, drag.origW), clampPos(pos.y, hPct), drag.origW, z);
    }
    fitBoard();
  }

  var pendingUndo = null;

  function commitPendingUndo() {
    if (!pendingUndo) return;
    pushUndo(pendingUndo);
    pendingUndo = null;
  }

  function endDrag() {
    if (boardDrag) {
      var movedBoard = Math.abs(boardH - boardDrag.origH) > 0.2;
      boardDrag = null;
      window.removeEventListener("pointermove", onMove);
      window.removeEventListener("pointerup", endDrag);
      window.removeEventListener("pointercancel", endDrag);
      if (movedBoard) commitPendingUndo();
      else pendingUndo = null;
      return;
    }
    if (frameDrag) {
      var movedFrame = Math.abs(frameY - frameDrag.origY) > 0.2;
      frameDrag = null;
      window.removeEventListener("pointermove", onMove);
      window.removeEventListener("pointerup", endDrag);
      window.removeEventListener("pointercancel", endDrag);
      if (movedFrame) commitPendingUndo();
      else pendingUndo = null;
      return;
    }
    if (!drag) return;
    var d = drag;
    drag = null;
    window.removeEventListener("pointermove", onMove);
    window.removeEventListener("pointerup", endDrag);
    window.removeEventListener("pointercancel", endDrag);
    if (d.moved) commitPendingUndo();
    else pendingUndo = null;
    if (d.toggle && !d.moved) setOpenChrome(null);
    else if (d.pin) setOpenChrome(d.pin);
    fitBoard();
  }

  board.addEventListener("wheel", function (e) {
    if (!board.classList.contains("is-editing")) return;
    if (!e.target.closest(".abh-profile-pin")) return;
    // Two-finger scroll and trackpad pinch both arrive as wheel events here.
    // Zoom stays on the pin's +/− buttons; pinch must not zoom the page.
    if (e.ctrlKey) e.preventDefault();
  }, { passive: false });
  ["gesturestart", "gesturechange", "gestureend"].forEach(function (type) {
    board.addEventListener(type, function (e) {
      if (board.classList.contains("is-editing")) e.preventDefault();
    });
  });

  board.addEventListener("pointerdown", function (e) {
    if (document.body.classList.contains("abh-profile-as-visitor")) return;
    if (e.target.closest(".abh-profile-board-resize")) {
      e.preventDefault();
      pendingUndo = editorSnapshot();
      boardDrag = {
        startY: e.clientY,
        startPx: board.getBoundingClientRect().height || 1,
        origH: boardH,
        origFrame: frameY,
        pins: Array.prototype.map.call(board.querySelectorAll(".abh-profile-pin"), function (pin) {
          var box = pinBoxFromEl(pin);
          return {
            el: pin,
            x: parseFloat(pin.getAttribute("data-x") || "0"),
            y: parseFloat(pin.getAttribute("data-y") || "0"),
            w: parseFloat(pin.getAttribute("data-w") || "14"),
            z: parseInt(pin.getAttribute("data-z") || "1", 10),
            h: box.h
          };
        })
      };
      window.addEventListener("pointermove", onMove);
      window.addEventListener("pointerup", endDrag);
      window.addEventListener("pointercancel", endDrag);
      return;
    }
    if (e.target.closest(".abh-profile-frame-drag")) {
      e.preventDefault();
      pendingUndo = editorSnapshot();
      frameDrag = {
        startY: e.clientY,
        origY: frameY,
        rect: board.getBoundingClientRect()
      };
      window.addEventListener("pointermove", onMove);
      window.addEventListener("pointerup", endDrag);
      window.addEventListener("pointercancel", endDrag);
      return;
    }
    var handle = e.target.closest(".abh-profile-pin-resize");
    if (e.target.closest(".abh-profile-pin-tools")) return;
    var pin = handle ? pinFromChrome(handle) : e.target.closest(".abh-profile-pin");
    if (!pin) {
      setOpenChrome(null);
      return;
    }
    var toggling = openPin === pin;
    setOpenChrome(pin);
    e.preventDefault();
    pendingUndo = editorSnapshot();
    var rect = board.getBoundingClientRect();
    var origX = parseFloat(pin.getAttribute("data-x") || "0");
    var origY = parseFloat(pin.getAttribute("data-y") || "0");
    drag = {
      pin: pin,
      resize: !!handle,
      toggle: toggling,
      moved: false,
      startX: e.clientX,
      startY: e.clientY,
      origX: origX,
      origY: origY,
      origW: parseFloat(pin.getAttribute("data-w") || "14"),
      rect: rect,
      grabPxX: e.clientX - (rect.left + origX / 100 * rect.width),
      grabPxY: e.clientY - (rect.top + origY / 100 * rect.height)
    };
    window.addEventListener("pointermove", onMove);
    window.addEventListener("pointerup", endDrag);
    window.addEventListener("pointercancel", endDrag);
  });

  document.addEventListener("pointerdown", function (e) {
    if (!openPin || drag) return;
    if (board.contains(e.target)) return;
    setOpenChrome(null);
  });

  wrap.addEventListener("click", function (e) {
    var pin = e.target.closest(".abh-profile-pin-tools") || e.target.closest(".abh-profile-pin-resize")
      ? pinFromChrome(e.target)
      : e.target.closest(".abh-profile-pin");
    if (e.target.closest(".abh-profile-pin-front") && pin) {
      markUndo();
      applyPin(pin, parseFloat(pin.getAttribute("data-x")), parseFloat(pin.getAttribute("data-y")), parseFloat(pin.getAttribute("data-w")), maxZ() + 1);
      return;
    }
    if (e.target.closest(".abh-profile-pin-back") && pin) {
      markUndo();
      applyPin(pin, parseFloat(pin.getAttribute("data-x")), parseFloat(pin.getAttribute("data-y")), parseFloat(pin.getAttribute("data-w")), 1);
      return;
    }
    if (e.target.closest(".abh-profile-pin-zoom-in") && pin) {
      markUndo();
      zoomPin(pin, 1.12, 50, 50);
      return;
    }
    if (e.target.closest(".abh-profile-pin-zoom-out") && pin) {
      markUndo();
      zoomPin(pin, 1 / 1.12, 50, 50);
      return;
    }
    if (e.target.closest(".abh-profile-pin-unpin") && pin) {
      markUndo();
      if (shelfList) {
        shelfList.insertAdjacentHTML("afterbegin", shelfHtmlFromPin(pin));
        shelfList.scrollLeft = 0;
      }
      pin.remove();
      setOpenChrome(null);
      syncShelfEmpty();
      if (typeof syncShelfSelect === "function") syncShelfSelect();
      fitBoard();
    }
  });

  var picker = wrap.querySelector(".abh-profile-collage-picker");
  var list = wrap.querySelector(".abh-profile-collage-picker-list");
  var openBtn = wrap.querySelector(".abh-profile-collage-pin-btn");
  var closeBtn = wrap.querySelector(".abh-profile-collage-picker-close");

  function openPicker() {
    if (!picker || !list) return;
    picker.hidden = false;
    list.textContent = "Loading…";
    post("abh_profile_collage_candidates").then(function (data) {
      var items = data && data.success && data.data ? data.data.items : [];
      if (!items.length) {
        list.textContent = "Every library poster is already pinned, or none have art yet.";
        return;
      }
      list.innerHTML = items.map(function (row) {
        var title = String(row.title || "Movie").replace(/</g, "&lt;");
        var poster = String(row.poster || "").replace(/"/g, "&quot;");
        var tmdb = String(row.tmdb_id || "").replace(/[^0-9]/g, "");
        return '<button type="button" class="abh-profile-collage-choice" data-tmdb="' + tmdb + '" data-src="' + poster + '" data-kind="poster"><img src="' + poster + '" alt=""><span>' + title + "</span></button>";
      }).join("");
    }).catch(function () {
      list.textContent = "Could not load your library.";
    });
  }

  if (openBtn) openBtn.addEventListener("click", openPicker);
  if (closeBtn) closeBtn.addEventListener("click", function () { picker.hidden = true; });
  if (list) {
    list.addEventListener("click", function (e) {
      var btn = e.target.closest(".abh-profile-collage-choice");
      if (!btn) return;
      var src = btn.getAttribute("data-src") || "";
      var tmdb = btn.getAttribute("data-tmdb") || "";
      var title = (btn.querySelector("span") && btn.querySelector("span").textContent) || "Movie";
      var used = pinsPayload().some(function (p) { return p.src === src || (tmdb && p.tmdb_id === tmdb && p.kind !== "still"); });
      if (used) {
        picker.hidden = true;
        return;
      }
      if (liveTotal() >= pinCap()) {
        collageNotice("Pins is full (" + pinCap() + "). Unpin one to add another.");
        return;
      }
      markUndo();
      var fake = document.createElement("div");
      fake.setAttribute("data-pin-id", "pin" + Math.random().toString(36).slice(2, 12));
      fake.setAttribute("data-tmdb", tmdb);
      fake.setAttribute("data-src", src);
      fake.setAttribute("data-kind", btn.getAttribute("data-kind") || "poster");
      fake.innerHTML = '<img src="' + attr(src) + '" alt="' + attr(title) + '" draggable="false" />';
      if (shelfList) {
        shelfList.insertAdjacentHTML("afterbegin", shelfHtmlFromPin(fake));
        shelfList.scrollLeft = 0;
      }
      syncShelfEmpty();
      syncCapCount();
      picker.hidden = true;
    });
  }

  function placeShelfItem(item, x, y, w) {
    markUndo();
    board.insertAdjacentHTML("beforeend", pinHtmlFromItem(item, x, y, w));
    item.remove();
    syncShelfEmpty();
    syncShelfSelect();
    fitBoard();
  }

  function syncShelfSelect() {
    var btn = shelf && shelf.querySelector(".abh-profile-shelf-add-selected");
    if (!btn || !shelfList) return;
    var n = shelfList.querySelectorAll(".abh-profile-shelf-item.is-selected").length;
    btn.hidden = n < 1;
    btn.textContent = n > 1 ? "Add selected (" + n + ")" : "Add selected";
  }

  function toggleShelfSelect(item, on) {
    if (!item) return;
    var next = on == null ? !item.classList.contains("is-selected") : !!on;
    item.classList.toggle("is-selected", next);
    var pick = item.querySelector(".abh-profile-shelf-pick");
    if (pick) pick.setAttribute("aria-pressed", next ? "true" : "false");
    syncShelfSelect();
  }

  function pinBoxForKind(kind, x, y, w) {
    var pageAR = 100 / boardH;
    var h = kind === "still" ? w * (9 / 16) * pageAR : w * 1.5 * pageAR;
    return { x: x, y: y, w: w, h: h };
  }

  function pinBoxFromEl(pin) {
    var boardRect = board.getBoundingClientRect();
    var rect = pin.getBoundingClientRect();
    if (boardRect.width > 1 && boardRect.height > 1 && rect.width > 1 && rect.height > 1) {
      return {
        x: (rect.left - boardRect.left) / boardRect.width * 100,
        y: (rect.top - boardRect.top) / boardRect.height * 100,
        w: rect.width / boardRect.width * 100,
        h: rect.height / boardRect.height * 100
      };
    }
    var kind = pin.getAttribute("data-kind") || "poster";
    var w = parseFloat(pin.getAttribute("data-w") || "14");
    var x = parseFloat(pin.getAttribute("data-x") || "0");
    var y = parseFloat(pin.getAttribute("data-y") || "0");
    return pinBoxForKind(kind, x, y, w);
  }

  var COVER_MAX = 0.33;

  function overlapArea(a, b) {
    var x1 = Math.max(a.x, b.x);
    var y1 = Math.max(a.y, b.y);
    var x2 = Math.min(a.x + a.w, b.x + b.w);
    var y2 = Math.min(a.y + a.h, b.y + b.h);
    if (x2 <= x1 || y2 <= y1) return 0;
    return (x2 - x1) * (y2 - y1);
  }

  function clipBoxes(a, b) {
    var x1 = Math.max(a.x, b.x);
    var y1 = Math.max(a.y, b.y);
    var x2 = Math.min(a.x + a.w, b.x + b.w);
    var y2 = Math.min(a.y + a.h, b.y + b.h);
    if (x2 <= x1 || y2 <= y1) return null;
    return { x: x1, y: y1, w: x2 - x1, h: y2 - y1 };
  }

  function unionArea(rects) {
    if (!rects.length) return 0;
    var xs = [];
    var i;
    var j;
    for (i = 0; i < rects.length; i++) {
      xs.push(rects[i].x, rects[i].x + rects[i].w);
    }
    xs.sort(function (a, b) { return a - b; });
    var area = 0;
    for (i = 0; i < xs.length - 1; i++) {
      var left = xs[i];
      var right = xs[i + 1];
      if (right - left < 0.001) continue;
      var segs = [];
      for (j = 0; j < rects.length; j++) {
        var r = rects[j];
        if (r.x < right && r.x + r.w > left) segs.push({ y: r.y, b: r.y + r.h });
      }
      if (!segs.length) continue;
      segs.sort(function (a, b) { return a.y - b.y; });
      var y0 = segs[0].y;
      var y1 = segs[0].b;
      for (j = 1; j < segs.length; j++) {
        if (segs[j].y > y1) {
          area += (right - left) * (y1 - y0);
          y0 = segs[j].y;
          y1 = segs[j].b;
        } else if (segs[j].b > y1) {
          y1 = segs[j].b;
        }
      }
      area += (right - left) * (y1 - y0);
    }
    return area;
  }

  function coveredFraction(box, others) {
    var area = box.w * box.h;
    if (area <= 0.001) return 1;
    var clips = [];
    var i;
    for (i = 0; i < others.length; i++) {
      var clip = clipBoxes(box, others[i]);
      if (clip) clips.push(clip);
    }
    return unionArea(clips) / area;
  }

  function boxConflicts(rect, others) {
    if (coveredFraction(rect, others) > COVER_MAX) return true;
    var i;
    var j;
    for (i = 0; i < others.length; i++) {
      if (overlapArea(rect, others[i]) <= 0) continue;
      var covers = [rect];
      for (j = 0; j < others.length; j++) {
        if (j !== i) covers.push(others[j]);
      }
      if (coveredFraction(others[i], covers) > COVER_MAX) return true;
    }
    return false;
  }

  function overlapsProfileFrame(rect) {
    var top = clampFrameY(frameY);
    var bot = top + frameH();
    return rect.y < bot && rect.y + rect.h > top;
  }

  function jitterSlot(kind, others, outsideOnly, slot) {
    if (!slot) return null;
    var n = 0;
    while (n < 8) {
      var x = slot.x + (Math.random() - 0.5) * 8;
      var y = slot.y + (Math.random() - 0.5) * 8;
      var rect = pinBoxForKind(kind, x, y, slot.w);
      if (rect.x < 0.5 || rect.y < 0.5 || rect.x + rect.w > 99.5 || rect.y + rect.h > 99.5) {
        n += 1;
        continue;
      }
      if (outsideOnly && overlapsProfileFrame(rect)) {
        n += 1;
        continue;
      }
      if (!boxConflicts(rect, others)) return { x: x, y: y, w: slot.w };
      n += 1;
    }
    return slot;
  }

  function scanPinSlots(kind, others, outsideOnly, preferX, preferY, w) {
    w = w || (kind === "still" ? 18 : 14);
    var probe = pinBoxForKind(kind, 0, 0, w);
    var stepX = 3;
    var stepY = 3;
    var best = null;
    var bestD = Infinity;
    var found = [];
    var y;
    var x;
    for (y = 2; y <= 98 - probe.h; y += stepY) {
      for (x = 2; x <= 98 - probe.w; x += stepX) {
        var rect = pinBoxForKind(kind, x, y, w);
        if (outsideOnly && overlapsProfileFrame(rect)) continue;
        if (boxConflicts(rect, others)) continue;
        if (preferX == null) {
          found.push({ x: x, y: y, w: w });
          continue;
        }
        var dx = x - preferX;
        var dy = y - preferY;
        var d = dx * dx + dy * dy;
        if (d < bestD) {
          bestD = d;
          best = { x: x, y: y, w: w };
        }
      }
    }
    if (preferX == null) {
      if (!found.length) return null;
      return jitterSlot(kind, others, outsideOnly, found[Math.floor(Math.random() * found.length)]);
    }
    return best;
  }

  function findOpenPinSlot(kind, others, preferX, preferY, w) {
    var near = preferX != null;
    w = w || (kind === "still" ? 18 : 14);
    var tries = 0;
    while (tries < 16) {
      var slot = near
        ? (scanPinSlots(kind, others, false, preferX, preferY, w) || scanPinSlots(kind, others, true, preferX, preferY, w))
        : (tries === 0
          ? (scanPinSlots(kind, others, true, null, null, w) || scanPinSlots(kind, others, false, null, null, w))
          : scanPinSlots(kind, others, false, null, null, w));
      if (slot) return slot;
      var probe = pinBoxForKind(kind, 0, 0, w);
      var oldH = boardH;
      var nextH = boardH * (1 + Math.max(probe.h + 6, 10) / 100);
      if (!growBoardTo(nextH)) return null;
      var f = oldH / boardH;
      var i;
      for (i = 0; i < others.length; i++) {
        others[i].y *= f;
        others[i].h *= f;
      }
      if (preferX != null) preferY = preferY * f;
      tries += 1;
    }
    return null;
  }

  function shuffleBoardPins() {
    var pins = Array.prototype.slice.call(board.querySelectorAll(".abh-profile-pin"));
    if (pins.length < 2) return;
    markUndo();
    var i;
    for (i = pins.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var swap = pins[i];
      pins[i] = pins[j];
      pins[j] = swap;
    }
    var occupied = [];
    var z = 1;
    for (i = 0; i < pins.length; i++) {
      var pin = pins[i];
      var kind = pin.getAttribute("data-kind") || "poster";
      var w = parseFloat(pin.getAttribute("data-w") || (kind === "still" ? "18" : "14"));
      var slot = findOpenPinSlot(kind, occupied, null, null, w);
      if (!slot) continue;
      applyPin(pin, slot.x, slot.y, w, z);
      occupied.push(pinBoxForKind(kind, slot.x, slot.y, w));
      z += 1;
    }
    fitBoard();
  }

  function addShelfItems(items) {
    if (!items || !items.length) return;
    var added = 0;
    markUndo();
    Array.prototype.forEach.call(items, function (item) {
      var kind = item.getAttribute("data-kind") || "poster";
      var occupied = Array.prototype.map.call(board.querySelectorAll(".abh-profile-pin"), pinBoxFromEl);
      var slot = findOpenPinSlot(kind, occupied);
      if (!slot) return;
      board.insertAdjacentHTML("beforeend", pinHtmlFromItem(item, slot.x, slot.y, slot.w));
      item.remove();
      added += 1;
      fitBoard();
    });
    if (!added) {
      undoStack.pop();
      setUndoAvailable();
      collageNotice("No free space left on the pinboard.");
      return;
    }
    syncShelfEmpty();
    syncShelfSelect();
    fitBoard();
  }

  function addSelectedShelf() {
    if (!shelfList) return;
    addShelfItems(shelfList.querySelectorAll(".abh-profile-shelf-item.is-selected"));
  }

  function addAllShelf() {
    if (!shelfList) return;
    addShelfItems(shelfList.querySelectorAll(".abh-profile-shelf-item"));
  }

  if (shelf) {
    shelf.addEventListener("click", function (e) {
      if (e.target.closest(".abh-profile-shelf-add-selected")) {
        e.preventDefault();
        addSelectedShelf();
        return;
      }
      var pick = e.target.closest(".abh-profile-shelf-pick");
      if (pick) {
        e.preventDefault();
        toggleShelfSelect(pick.closest(".abh-profile-shelf-item"));
        return;
      }
      var unpin = e.target.closest(".abh-profile-shelf-unpin");
      if (!unpin) return;
      e.preventDefault();
      var item = unpin.closest(".abh-profile-shelf-item");
      if (!item) return;
      markUndo();
      item.remove();
      syncShelfEmpty();
      syncCapCount();
    });

    shelf.addEventListener("pointerdown", function (e) {
      if (document.body.classList.contains("abh-profile-as-visitor")) return;
      var item = e.target.closest(".abh-profile-shelf-item.is-owner");
      if (!item || e.target.closest(".abh-profile-shelf-unpin") || e.target.closest(".abh-profile-shelf-pick") || e.target.closest(".abh-profile-shelf-add-selected")) return;
      shelfDrag = {
        item: item,
        startX: e.clientX,
        startY: e.clientY,
        scrollLeft: shelfList ? shelfList.scrollLeft : 0,
        mode: ""
      };
      window.addEventListener("pointermove", onShelfMove);
      window.addEventListener("pointerup", endShelfDrag);
      window.addEventListener("mouseup", endShelfDrag);
      window.addEventListener("pointercancel", endShelfDrag);
    });
  }

  function clearShelfGhost() {
    var ghost = document.querySelector(".abh-profile-drag-ghost");
    if (ghost) ghost.remove();
  }

  function moveShelfGhost(e) {
    if (!shelfDrag || !shelfDrag.ghost) return;
    var kind = shelfDrag.item.getAttribute("data-kind") || "poster";
    var boardRect = board.getBoundingClientRect();
    var wPct = kind === "still" ? 18 : 14;
    var w = Math.max(48, boardRect.width * wPct / 100);
    var h = kind === "still" ? w * 9 / 16 : w * 1.5;
    var ghost = shelfDrag.ghost;
    ghost.style.width = w + "px";
    ghost.style.height = h + "px";
    ghost.style.left = (e.clientX - w / 2) + "px";
    ghost.style.top = (e.clientY - h / 2) + "px";
  }

  function startShelfGhost(item) {
    clearShelfGhost();
    var img = item.querySelector("img");
    var ghost = document.createElement("div");
    ghost.className = "abh-profile-drag-ghost";
    ghost.innerHTML = img ? '<img src="' + attr(img.getAttribute("src") || "") + '" alt="">' : "";
    document.body.appendChild(ghost);
    shelfDrag.ghost = ghost;
  }

  function onShelfMove(e) {
    if (!shelfDrag) return;
    var dx = e.clientX - shelfDrag.startX;
    var dy = e.clientY - shelfDrag.startY;
    if (!shelfDrag.mode) {
      if (Math.abs(dx) < 6 && Math.abs(dy) < 6) return;
      if (Math.abs(dx) >= Math.abs(dy) && shelfList) {
        shelfDrag.mode = "scroll";
      } else {
        shelfDrag.mode = "place";
        shelfDrag.item.classList.add("is-dragging");
        startShelfGhost(shelfDrag.item);
      }
    }
    if (shelfDrag.mode === "scroll") {
      shelfList.scrollLeft = shelfDrag.scrollLeft - dx;
      return;
    }
    e.preventDefault();
    moveShelfGhost(e);
  }

  function endShelfDrag(e) {
    if (!shelfDrag) return;
    var item = shelfDrag.item;
    var place = shelfDrag.mode === "place";
    var tap = !shelfDrag.mode;
    clearShelfGhost();
    shelfDrag = null;
    item.classList.remove("is-dragging");
    window.removeEventListener("pointermove", onShelfMove);
    window.removeEventListener("pointerup", endShelfDrag);
    window.removeEventListener("mouseup", endShelfDrag);
    window.removeEventListener("pointercancel", endShelfDrag);
    if (tap) {
      openShelfLight(item);
      return;
    }
    if (!place) return;
    var rect = board.getBoundingClientRect();
    if (e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom) {
      return;
    }
    var kind = item.getAttribute("data-kind") || "poster";
    var w = kind === "still" ? 18 : 14;
    var box = pinBoxForKind(kind, 0, 0, w);
    var x = ((e.clientX - rect.left) / rect.width) * 100 - w / 2;
    var y = ((e.clientY - rect.top) / rect.height) * 100 - box.h / 2;
    if (y + box.h > 100) {
      growBoardTo(clampBoardH(boardH * (y + box.h + 1.25) / 100));
      rect = board.getBoundingClientRect();
      box = pinBoxForKind(kind, 0, 0, w);
      x = ((e.clientX - rect.left) / rect.width) * 100 - w / 2;
      y = ((e.clientY - rect.top) / rect.height) * 100 - box.h / 2;
    }
    placeShelfItem(item, clampPos(x, w), clampPos(y, box.h), w);
  }

  if (light) {
    light.querySelector(".abh-lightbox-close").addEventListener("click", closeShelfLight);
    light.addEventListener("click", function (e) {
      if (e.target === light) closeShelfLight();
    });
    if (lightPrev) {
      lightPrev.addEventListener("click", function (e) {
        e.stopPropagation();
        lightIndex -= 1;
        showShelfLight();
      });
    }
    if (lightNext) {
      lightNext.addEventListener("click", function (e) {
        e.stopPropagation();
        lightIndex += 1;
        showShelfLight();
      });
    }
    document.addEventListener("keydown", function (e) {
      if (light.hidden) return;
      if (e.key === "Escape") closeShelfLight();
      if (e.key === "ArrowLeft") {
        lightIndex -= 1;
        showShelfLight();
      }
      if (e.key === "ArrowRight") {
        lightIndex += 1;
        showShelfLight();
      }
    });
  }

  syncShelfEmpty();
  fitBoard();
})();
</script>
		<?php
	},
	100
);

add_action(
	'wp_footer',
	function () {
		if ( ! is_singular( 'movie' ) || ! abh_profile_collage_enabled() || ! is_user_logged_in() ) {
			return;
		}
		$pin_url = plugins_url( 'collage-pin.png', __FILE__ );
		?>
<style>
.poster-hero,.movie-editorial-images,.movie-page-stills{position:relative}
.movie-editorial-images,.movie-page-stills{overflow:visible}
.abh-collage-pin{position:absolute;top:6px;right:6px;z-index:5;display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(11,22,32,.78);color:#F4C15A;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.35)}
.movie-editorial-images > .abh-collage-pin{top:50%;right:auto;left:50%;transform:translate(-50%,-50%)}
.abh-collage-pin[hidden]{display:none!important}
.abh-collage-pin-icon{display:block;width:14px;height:14px;background:currentColor;-webkit-mask:url(<?php echo esc_url( $pin_url ); ?>) center / contain no-repeat;mask:url(<?php echo esc_url( $pin_url ); ?>) center / contain no-repeat}
.abh-collage-pin:hover,.abh-collage-pin:focus-visible{background:rgba(11,22,32,.95);color:#fff;outline:none}
.abh-collage-pin.is-pinned{color:#fff;background:#C98C28}
.abh-collage-pin .abh-icon-tip{left:50%;right:auto;top:calc(100% + 8px);bottom:auto;transform:translate(-50%,-4px);max-width:14rem;white-space:normal;text-align:center;letter-spacing:0}
.abh-collage-pin .abh-icon-tip::before{left:50%;right:auto;transform:translateX(-50%) rotate(45deg)}
.abh-collage-pin:hover .abh-icon-tip,.abh-collage-pin:focus-visible .abh-icon-tip{opacity:1;visibility:visible;transform:translate(-50%,0)}
body.single-movie .movie-page-hero .poster-hero.is-playing .abh-collage-pin{display:none!important}
#abh-collage-notice{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:100010;max-width:min(28rem,92vw);margin:0;padding:.7rem 1rem;border-radius:10px;background:#162129;color:#fff;font:600 .9rem/1.35 inherit;box-shadow:0 8px 24px rgba(0,0,0,.35)}
#abh-collage-notice a{color:#F4C15A;text-decoration:underline;text-underline-offset:2px}
#abh-collage-notice[hidden]{display:none!important}
</style>
<script>
(function () {
  var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
  document.addEventListener("click", function (e) {
    var btn = e.target.closest(".abh-collage-pin");
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if (btn.disabled) return;
    btn.disabled = true;
    var body = new URLSearchParams();
    body.set("action", "abh_profile_collage_pin_stills");
    body.set("nonce", btn.getAttribute("data-nonce") || "");
    body.set("tmdb_id", btn.getAttribute("data-tmdb") || "");
    body.set("movie_id", btn.getAttribute("data-movie") || "");
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      btn.disabled = false;
      var fail = "Could not add those stills.";
      var html = "";
      if (data && data.success && data.data) {
        var pinned = !!data.data.pinned;
        btn.classList.toggle("is-pinned", pinned);
        var lab = pinned
          ? "Remove this movie's stills from the pinboard"
          : "Add this movie's stills to the pinboard shelf";
        btn.setAttribute("aria-label", lab);
        var tip = btn.querySelector(".abh-icon-tip");
        if (tip) tip.textContent = lab;
        html = data.data.html || "";
        fail = data.data.message || "";
        if (data.data.counts && typeof window.abhNoteLibraryCounts === "function") {
          window.abhNoteLibraryCounts(data.data.counts);
        }
      } else if (data && data.data) {
        fail = data.data.message || fail;
        html = data.data.html || "";
      }
      var note = document.getElementById("abh-collage-notice");
      if (!note) {
        note = document.createElement("div");
        note.id = "abh-collage-notice";
        note.setAttribute("role", "status");
        document.body.appendChild(note);
      }
      if (html) note.innerHTML = html;
      else note.textContent = fail;
      note.hidden = false;
      clearTimeout(note._t);
      note._t = setTimeout(function () { note.hidden = true; }, html ? 8000 : 4200);
    }).catch(function () {
      btn.disabled = false;
    });
  }, true);
})();
</script>
		<?php
	},
	90
);
