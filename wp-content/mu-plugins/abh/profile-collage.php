<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_PROFILE_COLLAGE_CAP', 100 );
define( 'ABH_PROFILE_COLLAGE_META', 'abh_profile_collage' );
define( 'ABH_PROFILE_COLLAGE_PAGE_W', 8.5 );
define( 'ABH_PROFILE_COLLAGE_PAGE_H', 11 );
define( 'ABH_PROFILE_COLLAGE_COVER_W', 1640 );
define( 'ABH_PROFILE_COLLAGE_COVER_H', 624 );

function abh_profile_collage_frame_height_pct() {
	$page  = ABH_PROFILE_COLLAGE_PAGE_W / ABH_PROFILE_COLLAGE_PAGE_H;
	$cover = ABH_PROFILE_COLLAGE_COVER_W / ABH_PROFILE_COLLAGE_COVER_H;
	return ( $page / $cover ) * 100;
}

function abh_profile_collage_clamp_frame_y( $y ) {
	$max = max( 0, 100 - abh_profile_collage_frame_height_pct() );
	return max( 0, min( $max, round( (float) $y, 2 ) ) );
}

function abh_profile_collage_meta_decode( $raw ) {
	if ( is_string( $raw ) && $raw !== '' ) {
		$try = json_decode( $raw, true );
		$raw = is_array( $try ) ? $try : array();
	}
	if ( ! is_array( $raw ) ) {
		return array(
			'pins'    => array(),
			'frame_y' => 0.0,
		);
	}
	if ( isset( $raw['pins'] ) && is_array( $raw['pins'] ) ) {
		$pins    = $raw['pins'];
		$frame_y = isset( $raw['frame_y'] ) ? $raw['frame_y'] : 0;
	} else {
		$pins    = $raw;
		$frame_y = 0;
	}
	return array(
		'pins'    => $pins,
		'frame_y' => abh_profile_collage_clamp_frame_y( $frame_y ),
	);
}

function abh_profile_collage_enabled() {
	return function_exists( 'abh_social_enabled' ) && abh_social_enabled();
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

function abh_profile_collage_write( $user_id, $pins, $frame_y = null ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$pins = abh_profile_collage_normalize( $pins );
	if ( $frame_y === null ) {
		$frame_y = abh_profile_collage_frame_y( $user_id );
	}
	update_user_meta(
		$user_id,
		ABH_PROFILE_COLLAGE_META,
		wp_json_encode(
			array(
				'pins'    => $pins,
				'frame_y' => abh_profile_collage_clamp_frame_y( $frame_y ),
			)
		)
	);
	return $pins;
}

function abh_profile_collage_has_saved( $user_id ) {
	$raw = get_user_meta( (int) $user_id, ABH_PROFILE_COLLAGE_META, true );
	return $raw !== '' && $raw !== false && $raw !== null;
}

function abh_profile_collage_movie_stills( $post_id, $limit = 2 ) {
	$post_id = (int) $post_id;
	$limit   = max( 1, (int) $limit );
	if ( $post_id < 1 ) {
		return array();
	}
	if ( function_exists( 'abh_writeup_is_unpublished' ) && abh_writeup_is_unpublished( $post_id ) ) {
		return array();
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
	$data = abh_library_query(
		array(
			'user_id'  => $user_id,
			'sort'     => 'recent',
			'page'     => 1,
			'per_page' => $movie_limit,
		)
	);
	$out = array();
	foreach ( isset( $data['items'] ) ? $data['items'] : array() as $row ) {
		$tmdb   = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		$poster = isset( $row['poster'] ) ? abh_profile_collage_src_ok( $row['poster'] ) : '';
		if ( $poster !== '' ) {
			$out[] = array(
				'tmdb_id' => $tmdb,
				'src'     => $poster,
				'kind'    => 'poster',
			);
		}
		$post_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		if ( $post_id < 1 && isset( $row['post_id'] ) ) {
			$post_id = (int) $row['post_id'];
		}
		foreach ( abh_profile_collage_movie_stills( $post_id, $still_limit ) as $still ) {
			$out[] = array(
				'tmdb_id' => $tmdb,
				'src'     => $still,
				'kind'    => 'still',
			);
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
		$y    = (float) $slot['y'] * ( abh_profile_collage_frame_height_pct() / 100 );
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
	$take  = $room;
	$added = array();
	foreach ( $pool as $item ) {
		if ( count( $added ) >= $take ) {
			break;
		}
		if ( ! is_array( $item ) || empty( $item['src'] ) ) {
			continue;
		}
		$kind = ! empty( $item['kind'] ) ? $item['kind'] : 'poster';
		$key  = $kind === 'poster' && ! empty( $item['tmdb_id'] ) ? 'poster:' . $item['tmdb_id'] : $item['src'];
		if ( isset( $used[ $item['src'] ] ) || isset( $used[ $key ] ) ) {
			continue;
		}
		$used[ $item['src'] ] = true;
		$used[ $key ]         = true;
		$added[]              = array(
			'id'      => 'pin' . substr( sha1( $item['src'] . wp_rand() ), 0, 10 ),
			'tmdb_id' => isset( $item['tmdb_id'] ) ? $item['tmdb_id'] : '',
			'src'     => $item['src'],
			'kind'    => $kind,
			'placed'  => 0,
			'x'       => 6,
			'y'       => 6,
			'w'       => $kind === 'still' ? 18 : 14,
			'z'       => 1,
		);
	}
	if ( ! $added ) {
		return new WP_Error( 'abh_collage', 'No unused library stills or posters left to add.' );
	}
	return abh_profile_collage_write( $user_id, array_merge( $added, $pins ) );
}

function abh_profile_collage_for_user( $user_id, $persist = false ) {
	$user_id = (int) $user_id;
	if ( abh_profile_collage_has_saved( $user_id ) ) {
		return abh_profile_collage_read( $user_id );
	}
	$pins = abh_profile_collage_default( $user_id );
	if ( $persist && $pins ) {
		return abh_profile_collage_write( $user_id, $pins );
	}
	return $pins;
}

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
			'x'       => max( -800, min( 100, round( $x, 2 ) ) ),
			'y'       => max( -800, min( 100, round( $y, 2 ) ) ),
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
			if ( $row ) {
				$row = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $row ) : $row;
				if ( $src === '' && ! empty( $row['poster'] ) ) {
					$src = abh_profile_collage_src_ok( $row['poster'] );
				}
				$title = isset( $row['title'] ) ? (string) $row['title'] : 'Movie';
				$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
				if ( $title !== '' && $year !== '' ) {
					$title = $title . ' (' . $year . ')';
				}
				// What the pin is, named the way the rest of the site names it.
				// Left empty when the movie behind the pin cannot be found, so a
				// "Movie" placeholder never ends up in a tooltip.
				$label = $title;
			}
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
	$persist = $is_edit;
	$pins    = abh_profile_collage_resolve( $user->ID, abh_profile_collage_for_user( $user->ID, $persist ) );
	$placed = array();
	foreach ( $pins as $pin ) {
		if ( ! empty( $pin['placed'] ) ) {
			$placed[] = $pin;
		}
	}
	if ( ! $placed && ! $owner ) {
		return '';
	}
	$frame_y = abh_profile_collage_frame_y( $user->ID );
	$frame_h = abh_profile_collage_frame_height_pct();
	$html    = '<section class="abh-profile-collage-wrap" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" aria-label="Poster collage" style="--abh-frame-y:' . esc_attr( (string) $frame_y ) . '">';
	$edit = $is_edit ? ' is-editing' : '';
	$html .= '<div class="abh-profile-collage' . $edit . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_profile_collage' ) ) . '" data-frame-y="' . esc_attr( (string) $frame_y ) . '">';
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
	$html  = '<div class="abh-library-pins' . ( $edit ? ' is-editing' : ' is-page' ) . '">';
	if ( $edit ) {
		$html .= '<div class="abh-pinboard-toolbar">';
		$html .= '<button type="button" class="abh-profile-collage-undo" hidden aria-label="Undo" title="Undo">';
		$html .= '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M7.2 4.4A6 6 0 1 1 3.6 9.2M7.2 4.4 4.6 2.2M7.2 4.4 4.4 7"/></svg>';
		$html .= '</button>';
		$html .= '<button type="button" class="abh-profile-collage-random">Pull Library Images</button>';
		$html .= '<button type="button" class="abh-profile-collage-clear">Clear</button>';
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
	$html .= '<p class="abh-profile-empty"' . ( $shelf ? ' hidden' : '' ) . '>Nothing pinned yet.</p>';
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
	'wp_ajax_abh_profile_collage_save',
	function () {
		$uid     = abh_profile_collage_require_owner();
		$raw     = isset( $_POST['pins'] ) ? wp_unslash( $_POST['pins'] ) : '';
		$data    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$frame_y = isset( $_POST['frame_y'] ) ? (float) wp_unslash( $_POST['frame_y'] ) : null;
		$pins    = abh_profile_collage_write( $uid, is_array( $data ) ? $data : array(), $frame_y );
		wp_send_json_success( array( 'pins' => $pins, 'frame_y' => abh_profile_collage_frame_y( $uid ) ) );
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

function abh_profile_collage_src_is_pinned( $src ) {
	$src = abh_profile_collage_src_ok( $src );
	if ( $src === '' || ! is_user_logged_in() ) {
		return false;
	}
	foreach ( abh_profile_collage_read( get_current_user_id() ) as $pin ) {
		if ( ! empty( $pin['src'] ) && $pin['src'] === $src ) {
			return true;
		}
	}
	return false;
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
	'wp_ajax_abh_profile_collage_pin',
	function () {
		$uid  = abh_profile_collage_require_owner();
		$tmdb = isset( $_POST['tmdb_id'] ) ? wp_unslash( $_POST['tmdb_id'] ) : '';
		$src  = isset( $_POST['src'] ) ? wp_unslash( $_POST['src'] ) : '';
		$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'poster';
		if ( function_exists( 'abh_profile_collage_movie_in_library' ) && ! abh_profile_collage_movie_in_library( $tmdb ) ) {
			abh_profile_collage_error( 'Save the film to your library first.' );
		}
		$out  = abh_profile_collage_add( $uid, $tmdb, $src, $kind );
		if ( is_wp_error( $out ) ) {
			abh_profile_collage_error( $out );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_unpin',
	function () {
		$uid = abh_profile_collage_require_owner();
		$id  = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		$src = isset( $_POST['src'] ) ? wp_unslash( $_POST['src'] ) : '';
		$pins = abh_profile_collage_remove( $uid, $id, $src );
		wp_send_json_success( array( 'pins' => $pins ) );
	}
);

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
	'wp_ajax_abh_profile_collage_clear',
	function () {
		$uid = abh_profile_collage_require_owner();
		abh_profile_collage_clear_board( $uid );
		wp_send_json_success( abh_profile_collage_editor_parts( $uid ) );
	}
);

add_action(
	'wp_ajax_abh_profile_collage_random',
	function () {
		$uid  = abh_profile_collage_require_owner();
		$raw     = isset( $_POST['pins'] ) ? wp_unslash( $_POST['pins'] ) : '';
		$data    = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$frame_y = isset( $_POST['frame_y'] ) ? (float) wp_unslash( $_POST['frame_y'] ) : null;
		$current = is_array( $data ) ? abh_profile_collage_write( $uid, $data, $frame_y ) : null;
		$out     = abh_profile_collage_random_board( $uid, $current );
		if ( is_wp_error( $out ) ) {
			abh_profile_collage_error( $out );
		}
		wp_send_json_success( abh_profile_collage_editor_parts( $uid ) );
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
  var FRAME_H = (8.5 / 11) / (1640 / 624) * 100;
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
      return {
        id: pin.getAttribute("data-pin-id") || "",
        tmdb_id: pin.getAttribute("data-tmdb") || "",
        src: pin.getAttribute("data-src") || "",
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
    return post("abh_profile_collage_save", { pins: JSON.stringify(pinsPayload()), frame_y: String(frameY) });
  }

  function clampFrameY(y) {
    return Math.max(0, Math.min(100 - FRAME_H, y));
  }

  function applyFrame() {
    frameY = clampFrameY(frameY);
    var el = board.querySelector(".abh-profile-frame");
    if (el) {
      el.style.top = frameY + "%";
      el.style.height = FRAME_H + "%";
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
    applyFrame();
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
    syncShelfEmpty();
    if (typeof syncShelfSelect === "function") syncShelfSelect();
    fitBoard();
  }

  var pinsRoot = document.querySelector(".abh-library-pins") || wrap;
  var undoBtn = pinsRoot.querySelector(".abh-profile-collage-undo");
  var undoSnap = null;

  function editorSnapshot() {
    var count = document.querySelector(".abh-profile-shelf-count");
    return {
      board: board.innerHTML,
      shelf: shelfList ? shelfList.innerHTML : "",
      pins: pinsPayload(),
      frameY: frameY,
      count: count ? count.textContent : ""
    };
  }

  function markUndo() {
    undoSnap = editorSnapshot();
    if (undoBtn) undoBtn.hidden = false;
  }

  function restoreUndo() {
    if (!undoSnap) return;
    var snap = undoSnap;
    undoSnap = null;
    if (undoBtn) undoBtn.hidden = true;
    board.innerHTML = snap.board;
    if (shelfList) shelfList.innerHTML = snap.shelf;
    frameY = snap.frameY;
    var count = document.querySelector(".abh-profile-shelf-count");
    if (count && snap.count) count.textContent = snap.count;
    setOpenChrome(null);
    syncShelfEmpty();
    if (typeof syncShelfSelect === "function") syncShelfSelect();
    ensureFrame();
    fitBoard();
    saveBoard();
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
    if (!undoSnap) return;
    e.preventDefault();
    restoreUndo();
  });

  function bindBoardAction(btn, action, fail) {
    if (!btn) return;
    btn.addEventListener("click", function () {
      btn.disabled = true;
      var snap = editorSnapshot();
      var extra = action === "abh_profile_collage_random" ? { pins: JSON.stringify(pinsPayload()), frame_y: String(frameY) } : null;
      post(action, extra).then(function (res) {
        btn.disabled = false;
        if (!res || !res.success) {
          var msg = res && res.data && res.data.message ? res.data.message : fail;
          collageNotice(msg, res && res.data && res.data.html);
          return;
        }
        undoSnap = snap;
        if (undoBtn) undoBtn.hidden = false;
        applyEditorParts(res.data);
      }).catch(function () {
        btn.disabled = false;
      });
    });
  }
  bindBoardAction(pinsRoot.querySelector(".abh-profile-collage-random"), "abh_profile_collage_random", "Could not pull library images.");
  bindBoardAction(pinsRoot.querySelector(".abh-profile-collage-clear"), "abh_profile_collage_clear", "Could not clear the pinboard.");

  var profileForm = document.querySelector(".abh-profile-library-bit form.abh-profile-form");
  if (profileForm) {
    profileForm.addEventListener("submit", function (e) {
      e.preventDefault();
      var btn = profileForm.querySelector(".abh-profile-save");
      if (btn) btn.disabled = true;
      saveBoard().catch(function () { return null; }).then(function () {
        HTMLFormElement.prototype.submit.call(profileForm);
      });
    });
    var preview = profileForm.querySelector(".abh-profile-view-link");
    if (preview) {
      preview.addEventListener("click", function (e) {
        e.preventDefault();
        var href = preview.getAttribute("href") || "";
        saveBoard().catch(function () { return null; }).then(function () {
          if (href) {
            window.location.href = href;
          }
        });
      });
    }
  }

  function fitBoard() {
    board.style.minHeight = "";
    board.style.height = "";
    ensureFrame();
    adoptAllChrome();
    placeAllChrome();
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
      var w = drag.origW;
      applyPin(drag.pin, drag.origX + dx, drag.origY + dy, w, parseInt(drag.pin.getAttribute("data-z") || "1", 10));
      var x = clampPos(drag.origX + dx, w);
      var y = clampPos(drag.origY + dy, pinHeightPct(drag.pin));
      applyPin(drag.pin, x, y, w, parseInt(drag.pin.getAttribute("data-z") || "1", 10));
    }
    fitBoard();
  }

  var pendingUndo = null;

  function commitPendingUndo() {
    if (!pendingUndo) return;
    undoSnap = pendingUndo;
    pendingUndo = null;
    if (undoBtn) undoBtn.hidden = false;
  }

  function endDrag() {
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

  var wheelUndo = false;
  board.addEventListener("wheel", function (e) {
    var pin = e.target.closest(".abh-profile-pin");
    if (!pin || !board.classList.contains("is-editing")) return;
    e.preventDefault();
    if (!wheelUndo) {
      markUndo();
      wheelUndo = true;
      setTimeout(function () { wheelUndo = false; }, 500);
    }
    var rect = board.getBoundingClientRect();
    var fx = ((e.clientX - rect.left) / rect.width) * 100;
    var fy = ((e.clientY - rect.top) / rect.height) * 100;
    zoomPin(pin, e.deltaY < 0 ? 1.08 : 1 / 1.08, fx, fy);
  }, { passive: false });

  board.addEventListener("pointerdown", function (e) {
    if (document.body.classList.contains("abh-profile-as-visitor")) return;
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
    drag = {
      pin: pin,
      resize: !!handle,
      toggle: toggling,
      moved: false,
      startX: e.clientX,
      startY: e.clientY,
      origX: parseFloat(pin.getAttribute("data-x") || "0"),
      origY: parseFloat(pin.getAttribute("data-y") || "0"),
      origW: parseFloat(pin.getAttribute("data-w") || "14"),
      rect: rect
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
      var id = pin.getAttribute("data-pin-id") || "";
      pin.remove();
      setOpenChrome(null);
      fitBoard();
      post("abh_profile_collage_unplace", { id: id }).then(function (data) {
        if (data && data.success && data.data && data.data.html && shelfList) {
          shelfList.insertAdjacentHTML("afterbegin", data.data.html);
          shelfList.scrollLeft = 0;
          syncShelfEmpty();
        }
      });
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
      var tmdb = btn.getAttribute("data-tmdb") || "";
      btn.disabled = true;
      var snap = editorSnapshot();
      post("abh_profile_collage_pin", {
        tmdb_id: tmdb,
        src: btn.getAttribute("data-src") || "",
        kind: btn.getAttribute("data-kind") || "poster"
      }).then(function (data) {
        btn.disabled = false;
        if (!data || !data.success) {
          var msg = data && data.data && data.data.message ? data.data.message : "Could not pin that.";
          list.textContent = msg;
          collageNotice(msg);
          return;
        }
        if (data.data && data.data.html && shelfList) {
          undoSnap = snap;
          if (undoBtn) undoBtn.hidden = false;
          shelfList.insertAdjacentHTML("afterbegin", data.data.html);
          shelfList.scrollLeft = 0;
          syncShelfEmpty();
        }
        picker.hidden = true;
      }).catch(function () {
        btn.disabled = false;
      });
    });
  }

  function placeShelfItem(item, x, y, w) {
    var id = item.getAttribute("data-pin-id") || "";
    var snap = editorSnapshot();
    post("abh_profile_collage_place", { id: id, x: String(x), y: String(y), w: String(w) }).then(function (data) {
      if (!data || !data.success || !data.data || !data.data.html) return;
      undoSnap = snap;
      if (undoBtn) undoBtn.hidden = false;
      item.remove();
      syncShelfEmpty();
      syncShelfSelect();
      board.insertAdjacentHTML("beforeend", data.data.html);
      fitBoard();
    });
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
    var pageAR = 8.5 / 11;
    var h = kind === "still" ? w * (9 / 16) / pageAR : w * 1.5 / pageAR;
    return { x: x, y: y, w: w, h: h };
  }

  function pinBoxFromEl(pin) {
    var kind = pin.getAttribute("data-kind") || "poster";
    var w = parseFloat(pin.getAttribute("data-w") || "14");
    var x = parseFloat(pin.getAttribute("data-x") || "0");
    var y = parseFloat(pin.getAttribute("data-y") || "0");
    return pinBoxForKind(kind, x, y, w);
  }

  function boxesOverlap(a, b) {
    return a.x < b.x + b.w - 0.6 && a.x + a.w > b.x + 0.6 &&
      a.y < b.y + b.h - 0.6 && a.y + a.h > b.y + 0.6;
  }

  function boxConflicts(rect, others) {
    for (var i = 0; i < others.length; i++) {
      if (boxesOverlap(rect, others[i])) return true;
    }
    return false;
  }

  function overlapsProfileFrame(rect) {
    var top = clampFrameY(frameY);
    var bot = top + FRAME_H;
    return rect.y < bot && rect.y + rect.h > top;
  }

  function scanPinSlots(kind, others, outsideOnly, preferX, preferY) {
    var w = kind === "still" ? 18 : 14;
    var probe = pinBoxForKind(kind, 0, 0, w);
    var stepX = 3;
    var stepY = 3;
    var best = null;
    var bestD = Infinity;
    var y;
    var x;
    for (y = 2; y <= 98 - probe.h; y += stepY) {
      for (x = 2; x <= 98 - probe.w; x += stepX) {
        var rect = pinBoxForKind(kind, x, y, w);
        if (outsideOnly && overlapsProfileFrame(rect)) continue;
        if (boxConflicts(rect, others)) continue;
        if (preferX == null) return { x: x, y: y, w: w };
        var dx = x - preferX;
        var dy = y - preferY;
        var d = dx * dx + dy * dy;
        if (d < bestD) {
          bestD = d;
          best = { x: x, y: y, w: w };
        }
      }
    }
    return best;
  }

  function findOpenPinSlot(kind, others, preferX, preferY) {
    var near = preferX != null;
    var slot = near
      ? (scanPinSlots(kind, others, false, preferX, preferY) || scanPinSlots(kind, others, true, preferX, preferY))
      : (scanPinSlots(kind, others, true) || scanPinSlots(kind, others, false));
    return slot;
  }

  function addSelectedShelf() {
    if (!shelfList) return;
    var items = shelfList.querySelectorAll(".abh-profile-shelf-item.is-selected");
    if (!items.length) return;
    var occupied = Array.prototype.map.call(board.querySelectorAll(".abh-profile-pin"), pinBoxFromEl);
    var placements = [];
    var ids = [];
    Array.prototype.forEach.call(items, function (item) {
      var kind = item.getAttribute("data-kind") || "poster";
      var slot = findOpenPinSlot(kind, occupied);
      if (!slot) return;
      occupied.push(pinBoxForKind(kind, slot.x, slot.y, slot.w));
      placements.push({
        id: item.getAttribute("data-pin-id") || "",
        x: slot.x,
        y: slot.y,
        w: slot.w
      });
      ids.push(item.getAttribute("data-pin-id") || "");
    });
    if (!placements.length) {
      collageNotice("No free space left on the pinboard.");
      return;
    }
    var snap = editorSnapshot();
    post("abh_profile_collage_place_many", { placements: JSON.stringify(placements) }).then(function (data) {
      if (!data || !data.success || !data.data) return;
      undoSnap = snap;
      if (undoBtn) undoBtn.hidden = false;
      ids.forEach(function (id) {
        var el = shelfList.querySelector('.abh-profile-shelf-item[data-pin-id="' + String(id).replace(/"/g, "") + '"]');
        if (el) el.remove();
      });
      syncShelfEmpty();
      syncShelfSelect();
      if (data.data.html) {
        board.insertAdjacentHTML("beforeend", data.data.html);
        fitBoard();
      }
    });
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
      var id = item.getAttribute("data-pin-id") || "";
      markUndo();
      item.remove();
      syncShelfEmpty();
      post("abh_profile_collage_unpin", { id: id });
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
      window.addEventListener("pointercancel", endShelfDrag);
    });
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
      }
    }
    if (shelfDrag.mode === "scroll") {
      shelfList.scrollLeft = shelfDrag.scrollLeft - dx;
      return;
    }
    e.preventDefault();
  }

  function endShelfDrag(e) {
    if (!shelfDrag) return;
    var item = shelfDrag.item;
    var place = shelfDrag.mode === "place";
    var tap = !shelfDrag.mode;
    shelfDrag = null;
    item.classList.remove("is-dragging");
    window.removeEventListener("pointermove", onShelfMove);
    window.removeEventListener("pointerup", endShelfDrag);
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
    var x = ((e.clientX - rect.left) / rect.width) * 100 - w / 2;
    var y = ((e.clientY - rect.top) / rect.height) * 100 - 8;
    var occupied = Array.prototype.map.call(board.querySelectorAll(".abh-profile-pin"), pinBoxFromEl);
    var slot = findOpenPinSlot(kind, occupied, x, y);
    if (!slot) {
      collageNotice("No free space left on the pinboard.");
      return;
    }
    placeShelfItem(item, slot.x, slot.y, slot.w);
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

function abh_profile_collage_can_pin() {
	return abh_profile_collage_enabled() && is_user_logged_in();
}

function abh_profile_collage_can_pin_movie( $movie_id = 0 ) {
	if ( ! abh_profile_collage_can_pin() ) {
		return false;
	}
	$movie_id = $movie_id ? (int) $movie_id : (int) get_the_ID();
	if ( $movie_id < 1 ) {
		return false;
	}
	return function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $movie_id );
}

function abh_profile_collage_on_library_shelf() {
	if ( ! abh_profile_collage_can_pin() || ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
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
	if ( function_exists( 'abh_library_is_catalog_view' ) && abh_library_is_catalog_view() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_missing_view' ) && abh_library_is_missing_view() ) {
		return false;
	}
	return true;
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

function abh_profile_collage_movie_pin_button( $src, $kind = 'poster', $tmdb = '', $in_library = false ) {
	if ( $in_library ) {
		if ( ! abh_profile_collage_can_pin() ) {
			return '';
		}
	} elseif ( ! abh_profile_collage_can_pin_movie() ) {
		return '';
	}
	$src  = abh_profile_collage_src_ok( $src );
	$kind = $kind === 'still' ? 'still' : 'poster';
	$tmdb = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( $tmdb )
		: preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $src === '' ) {
		return '';
	}
	$on     = abh_profile_collage_src_is_pinned( $src );
	$label  = $kind === 'still' ? 'Pin still to profile' : 'Pin poster to profile';
	if ( $on ) {
		$label = $kind === 'still' ? 'Unpin still from profile' : 'Unpin poster from profile';
	}
	$hidden = ( $in_library || abh_profile_collage_movie_in_library( $tmdb ) ) ? '' : ' hidden';
	$class  = 'abh-collage-pin' . ( $on ? ' is-pinned' : '' );
	$html   = '<button type="button" class="' . esc_attr( $class ) . '"' . $hidden . ' data-src="' . esc_attr( $src ) . '" data-kind="' . esc_attr( $kind ) . '" data-tmdb="' . esc_attr( $tmdb ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_profile_collage' ) ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">';
	$html .= '<span class="abh-collage-pin-icon" aria-hidden="true"></span>';
	$html .= '</button>';
	return $html;
}

add_action(
	'wp_footer',
	function () {
		$on_movie   = is_singular( 'movie' ) && abh_profile_collage_can_pin_movie();
		$on_library = function_exists( 'abh_profile_collage_on_library_shelf' ) && abh_profile_collage_on_library_shelf();
		if ( ! $on_movie && ! $on_library ) {
			return;
		}
		$pin_url = plugins_url( 'collage-pin.png', __FILE__ );
		?>
<style>
.poster-hero,.movie-editorial-pinwrap,.abh-library-grid .movie-tile{position:relative}
.abh-library-grid .abh-collage-pin{z-index:6}
.abh-collage-pin{position:absolute;top:6px;right:6px;z-index:5;display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(11,22,32,.78);color:#F4C15A;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.35)}
.abh-collage-pin[hidden]{display:none!important}
.abh-collage-pin-icon{display:block;width:12px;height:12px;background:currentColor;-webkit-mask:url(<?php echo esc_url( $pin_url ); ?>) center / contain no-repeat;mask:url(<?php echo esc_url( $pin_url ); ?>) center / contain no-repeat}
.abh-collage-pin:hover,.abh-collage-pin:focus{background:rgba(11,22,32,.95);color:#fff;outline:none}
.abh-collage-pin.is-pinned{color:#fff;background:#C98C28}
#abh-collage-notice{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:100010;max-width:min(28rem,92vw);margin:0;padding:.7rem 1rem;border-radius:10px;background:#162129;color:#fff;font:600 .9rem/1.35 inherit;box-shadow:0 8px 24px rgba(0,0,0,.35)}
#abh-collage-notice a{color:#F4C15A;text-decoration:underline;text-underline-offset:2px}
#abh-collage-notice[hidden]{display:none!important}
.movie-editorial-pinwrap{display:inline-block;max-width:100%}
.movie-editorial-pinwrap[hidden]{display:none!important}
.movie-editorial-pinwrap .movie-editorial-thumb{display:block}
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
    var pinned = btn.classList.contains("is-pinned");
    var kind = btn.getAttribute("data-kind") || "poster";
    var pinLabel = kind === "still" ? "Pin still to profile" : "Pin poster to profile";
    var unpinLabel = kind === "still" ? "Unpin still from profile" : "Unpin poster from profile";
    btn.disabled = true;
    var body = new URLSearchParams();
    body.set("action", pinned ? "abh_profile_collage_unpin" : "abh_profile_collage_pin");
    body.set("nonce", btn.getAttribute("data-nonce") || "");
    body.set("src", btn.getAttribute("data-src") || "");
    body.set("kind", kind);
    body.set("tmdb_id", btn.getAttribute("data-tmdb") || "");
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      btn.disabled = false;
      if (!data || !data.success) {
        var fail = data && data.data && data.data.message ? data.data.message : "Could not pin that.";
        var html = data && data.data && data.data.html ? data.data.html : "";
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
        return;
      }
      btn.classList.toggle("is-pinned", !pinned);
      var label = pinned ? pinLabel : unpinLabel;
      btn.setAttribute("aria-label", label);
      btn.title = label;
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
