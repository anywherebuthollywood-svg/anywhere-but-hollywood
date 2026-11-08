<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_fb_page_id() {
	$id = get_option( 'abh_fb_page_id', '' );
	return is_string( $id ) ? trim( $id ) : '';
}

function abh_fb_page_token() {
	$token = get_option( 'abh_fb_page_token', '' );
	return is_string( $token ) ? trim( $token ) : '';
}

/**
 * Graph debug_token payload for the saved Page token. Empty if unknown.
 * Cached for the current request.
 *
 * @return array<string,mixed>
 */
function abh_fb_debug_token() {
	static $cached = null;
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$cached = array();
	$token  = abh_fb_page_token();
	if ( $token === '' ) {
		return $cached;
	}
	$ver = function_exists( 'abh_fb_graph_api_version' ) ? abh_fb_graph_api_version() : 'v19.0';
	$url = add_query_arg(
		array(
			'input_token'  => $token,
			'access_token' => $token,
		),
		'https://graph.facebook.com/' . $ver . '/debug_token'
	);
	$res = wp_remote_get( $url, array( 'timeout' => 15 ) );
	if ( is_wp_error( $res ) ) {
		return $cached;
	}
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( isset( $body['data'] ) && is_array( $body['data'] ) ) {
		$cached = $body['data'];
	}
	return $cached;
}

/**
 * Scopes on the saved Page token (from Graph debug_token). Empty if unknown.
 *
 * @return string[]
 */
function abh_fb_token_scopes() {
	$data   = abh_fb_debug_token();
	$scopes = isset( $data['scopes'] ) ? $data['scopes'] : array();
	if ( ! is_array( $scopes ) ) {
		return array();
	}
	$out = array();
	foreach ( $scopes as $scope ) {
		$scope = sanitize_key( (string) $scope );
		if ( $scope !== '' ) {
			$out[] = $scope;
		}
	}
	return $out;
}

/**
 * Status lines for token / data-access expiry. Each is array{0:string,1:string}
 * of 'ok'|'bad' and a sentence. Empty if Facebook did not say.
 *
 * @return array<int,array{0:string,1:string}>
 */
function abh_fb_token_expiry_lines() {
	$data = abh_fb_debug_token();
	if ( ! $data ) {
		return array();
	}
	$lines = array();
	$exp   = isset( $data['expires_at'] ) ? (int) $data['expires_at'] : 0;
	if ( $exp < 1 ) {
		$lines[] = array( 'ok', 'Token does not expire.' );
	} else {
		$when = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', $exp ) : gmdate( 'Y-m-d H:i', $exp ) . ' UTC';
		if ( $exp <= time() ) {
			$lines[] = array( 'bad', 'Token expired ' . $when . '.' );
		} else {
			$lines[] = array( 'ok', 'Token expires ' . $when . '.' );
		}
	}
	$data_exp = isset( $data['data_access_expires_at'] ) ? (int) $data['data_access_expires_at'] : 0;
	if ( $data_exp > 0 ) {
		$when = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', $data_exp ) : gmdate( 'Y-m-d H:i', $data_exp ) . ' UTC';
		if ( $data_exp <= time() ) {
			$lines[] = array( 'bad', 'Data access expired ' . $when . '. Generate a new Page token in Graph API Explorer and paste it here.' );
		} else {
			$lines[] = array( 'ok', 'Data access until ' . $when . '.' );
		}
	}
	return $lines;
}

/**
 * Permissions still needed to publish a Page post and first comment.
 *
 * @return string[]
 */
function abh_fb_token_missing_publish_scopes() {
	$need = array( 'pages_manage_posts', 'pages_read_engagement', 'pages_manage_engagement' );
	$have = abh_fb_token_scopes();
	if ( ! $have ) {
		return $need;
	}
	$missing = array();
	foreach ( $need as $perm ) {
		if ( ! in_array( $perm, $have, true ) ) {
			$missing[] = $perm;
		}
	}
	return $missing;
}

function abh_normalize_movie_title( $title ) {
	$title = (string) $title;
	if ( function_exists( 'remove_accents' ) ) {
		$title = remove_accents( $title );
	}
	$title = strtolower( $title );
	$title = str_replace( array( '’', '‘', '“', '”' ), array( "'", "'", '"', '"' ), $title );
	$title = preg_replace( '/^(the|a|an)\s+/', '', $title );
	$title = preg_replace( '/[^a-z0-9]+/', '', $title );
	return $title;
}

function abh_fb_clean_writeup( $message ) {
	$message = is_string( $message ) ? $message : '';
	if ( $message === '' ) {
		return '';
	}
	$message = preg_replace( '/^[ \t]*viewing options in(?: the)? first comment[ \t]*[.\x{2026}…]*[ \t]*$/imu', '', $message );
	$message = preg_replace( '/(?:\r?\n)+viewing options in(?: the)? first comment[ \t]*[.\x{2026}…]*[ \t]*$/iu', '', $message );
	$message = preg_replace( '/[ \t]*viewing options in(?: the)? first comment[ \t]*[.\x{2026}…]*[ \t]*$/iu', '', $message );
	$message = preg_replace( '/^[ \t]*(?:trailer,\s+)?(?:streaming, discs, and a place to log it|where to watch and a place to log it|viewing options(?:,)? and (?:a )?personal (?:watchlist|shelf|library))[ \t]*[—\-]+[ \t]*first comment[ \t]*[.\x{2026}…]*[ \t]*$/imu', '', $message );
	$message = preg_replace( '/(?:\r?\n)+(?:trailer,\s+)?(?:streaming, discs, and a place to log it|where to watch and a place to log it|viewing options(?:,)? and (?:a )?personal (?:watchlist|shelf|library))[ \t]*[—\-]+[ \t]*first comment[ \t]*[.\x{2026}…]*[ \t]*$/iu', '', $message );
	$message = preg_replace( '/(?:\r?\n)+\s*[-–—*_]{1,8}\s*$/u', '', $message );
	return trim( $message );
}

function abh_parse_fb_movie_mention( $message ) {
	$message = is_string( $message ) ? $message : '';
	if ( $message === '' ) {
		return null;
	}
	$message = html_entity_decode( $message, ENT_QUOTES, 'UTF-8' );
	$year_re = '(?:18[8-9]\\d|19\\d{2}|20[0-2]\\d)';
	$pack    = function ( $title, $year ) {
		$title = trim( (string) $title, " \t-–," );
		$title = preg_replace( '/\s+/', ' ', $title );
		$title = preg_replace( '/^(?:THAT IS HOW IT CAME TO BE CALLED)\s+/i', '', $title );
		if ( $title === '' ) {
			return null;
		}
		if ( $year !== '' && strlen( $year ) !== 4 ) {
			return null;
		}
		return array(
			'title' => $title,
			'year'  => $year,
		);
	};
	if ( preg_match( '/(?<![\p{L}])([\p{Lu}][\'’]?[\p{Lu}0-9][\p{Lu}0-9 .,:\'’!&\/-]{0,80}?)(?:\s*\([^)]+\))?\s*\((' . $year_re . ')\)/u', $message, $m ) ) {
		$hit = $pack( $m[1], $m[2] );
		if ( $hit && mb_strlen( $hit['title'] ) < 80 ) {
			return $hit;
		}
	}
	if ( preg_match( '/(?<![\p{L}])([\p{Lu}][\p{Lu}0-9 .,:\'’!&\/-]{2,80}?),[^\n]{0,80}?\b(' . $year_re . ')\b/u', $message, $m ) ) {
		$hit = $pack( $m[1], $m[2] );
		if ( $hit ) {
			return $hit;
		}
	}
	if ( preg_match( '/\b([A-Z][^.\n]{1,50}?)\s*\((' . $year_re . ')\)/', $message, $m ) ) {
		$hit = $pack( $m[1], $m[2] );
		if ( $hit && strpos( $hit['title'], ' ' ) !== false ) {
			return $hit;
		}
	}
	if ( preg_match_all( '/\b([\p{Lu}]{2,}(?:[ \t\'’!:.&\/-]+[\p{Lu}0-9\'’!:.&\/-]+){0,8})/u', $message, $ms ) ) {
		$stop = array( 'THE', 'AND', 'A', 'AN', 'OF', 'FOR', 'OR', 'BUT', 'THIS', 'THAT', 'AIDS', 'UFO', 'SNL', 'MGM', 'CIA' );
		$cands = array();
		foreach ( $ms[1] as $cand ) {
			$cand  = trim( preg_replace( '/\s+/', ' ', str_replace( array( '!', '.' ), array( '! ', '. ' ), $cand ) ) );
			$cand  = preg_replace( '/\s+/', ' ', $cand );
			$words = preg_split( '/\s+/', $cand );
			$core  = array_values(
				array_filter(
					$words,
					function ( $w ) use ( $stop ) {
						return ! in_array( strtoupper( trim( $w, '!.,' ) ), $stop, true );
					}
				)
			);
			if ( ! $core ) {
				continue;
			}
			$cands[] = $cand;
		}
		usort(
			$cands,
			function ( $a, $b ) {
				return mb_strlen( $b ) <=> mb_strlen( $a );
			}
		);
		foreach ( $cands as $best ) {
			$pos   = mb_strpos( $message, $best );
			$after = $pos === false ? $message : mb_substr( $message, $pos );
			$year  = '';
			if ( preg_match( '/\((' . $year_re . ')\)/', $after, $y ) ) {
				$year = $y[1];
			} elseif ( preg_match( '/\b(' . $year_re . ')\b/', $after, $y ) ) {
				$year = $y[1];
			} elseif ( $pos !== false && preg_match( '/\b(' . $year_re . ')\b/', mb_substr( $message, 0, $pos ), $y ) ) {
				$year = $y[1];
			}
			$hit = $pack( $best, $year );
			if ( $hit ) {
				return $hit;
			}
		}
	}
	return null;
}

function abh_find_movie_post_by_title_year( $title, $year ) {
	global $wpdb;
	$year = (string) $year;
	$want = abh_normalize_movie_title( $title );
	if ( $want === '' ) {
		return 0;
	}
	if ( $year !== '' ) {
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} y ON y.post_id = p.ID AND y.meta_key = 'cf_release_year' AND y.meta_value = %s
				WHERE p.post_type = 'movie' AND p.post_status = 'publish'",
				$year
			)
		);
		foreach ( (array) $ids as $id ) {
			$name = get_post_meta( (int) $id, 'cf_movie_name', true );
			if ( abh_normalize_movie_title( $name ) === $want ) {
				return (int) $id;
			}
		}
	}
	$ids = $wpdb->get_col(
		"SELECT p.ID FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = 'cf_movie_name'
		WHERE p.post_type = 'movie' AND p.post_status = 'publish'"
	);
	foreach ( (array) $ids as $id ) {
		$name = get_post_meta( (int) $id, 'cf_movie_name', true );
		if ( abh_normalize_movie_title( $name ) === $want ) {
			return (int) $id;
		}
	}
	return 0;
}

function abh_fb_image_key( $url ) {
	$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
	return $path !== '' ? $path : md5( (string) $url );
}

function abh_fb_collect_image_urls( $fb_post ) {
	$urls = array();
	if ( ! empty( $fb_post['full_picture'] ) && is_string( $fb_post['full_picture'] ) ) {
		$urls[] = $fb_post['full_picture'];
	}
	$walk = function ( $nodes ) use ( &$walk, &$urls ) {
		if ( ! is_array( $nodes ) ) {
			return;
		}
		foreach ( $nodes as $node ) {
			if ( ! empty( $node['media']['image']['src'] ) && is_string( $node['media']['image']['src'] ) ) {
				$urls[] = $node['media']['image']['src'];
			}
			if ( ! empty( $node['subattachments']['data'] ) ) {
				$walk( $node['subattachments']['data'] );
			}
		}
	};
	if ( ! empty( $fb_post['attachments']['data'] ) ) {
		$walk( $fb_post['attachments']['data'] );
	}
	$out  = array();
	$seen = array();
	foreach ( $urls as $url ) {
		$key = abh_fb_image_key( $url );
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}
		$seen[ $key ] = true;
		$out[]        = $url;
	}
	return $out;
}

function abh_fb_attachment_by_key( $key ) {
	global $wpdb;
	$id = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_fb_image_key' AND meta_value = %s LIMIT 1",
			$key
		)
	);
	return (int) $id;
}

function abh_fb_attachment_file_ok( $att_id ) {
	$att_id = (int) $att_id;
	if ( $att_id < 1 ) {
		return false;
	}
	$post = get_post( $att_id );
	if ( ! $post || $post->post_type !== 'attachment' ) {
		return false;
	}
	$file = get_attached_file( $att_id );
	return is_string( $file ) && $file !== '' && file_exists( $file );
}

function abh_fb_restore_attachment_file( $att_id, $url ) {
	$att_id = (int) $att_id;
	$rel    = get_post_meta( $att_id, '_wp_attached_file', true );
	if ( ! is_string( $rel ) || $rel === '' ) {
		return new WP_Error( 'abh_fb_no_path', 'Attachment has no file path.' );
	}
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return new WP_Error( 'abh_fb_uploads', (string) $uploads['error'] );
	}
	$dest = trailingslashit( $uploads['basedir'] ) . ltrim( str_replace( '\\', '/', $rel ), '/' );
	$dir  = dirname( $dest );
	if ( ! wp_mkdir_p( $dir ) ) {
		return new WP_Error( 'abh_fb_mkdir', 'Could not create upload directory.' );
	}
	$tmp = download_url( $url, 25 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$copied = copy( $tmp, $dest );
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	if ( ! $copied || ! file_exists( $dest ) ) {
		return new WP_Error( 'abh_fb_copy', 'Could not save image file.' );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$meta = wp_generate_attachment_metadata( $att_id, $dest );
	if ( is_array( $meta ) && $meta ) {
		wp_update_attachment_metadata( $att_id, $meta );
	}
	return $att_id;
}

function abh_fb_delete_broken_attachment( $att_id ) {
	$att_id = (int) $att_id;
	if ( $att_id < 1 ) {
		return;
	}
	$file = get_attached_file( $att_id );
	if ( is_string( $file ) && $file !== '' && file_exists( $file ) ) {
		delete_post_meta( $att_id, '_wp_attached_file' );
		delete_post_meta( $att_id, '_wp_attachment_metadata' );
	}
	wp_delete_attachment( $att_id, true );
}

function abh_fb_sideload_images( $movie_id, $urls ) {
	if ( empty( $urls ) || ! $movie_id ) {
		return array();
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	if ( function_exists( 'abh_fb_gallery_importing' ) ) {
		abh_fb_gallery_importing( true );
	}
	$ids = array();
	foreach ( $urls as $url ) {
		$clean = esc_url_raw( $url );
		if ( $clean === '' ) {
			continue;
		}
		$key = abh_fb_image_key( $clean );
		$had = abh_fb_attachment_by_key( $key );
		if ( $had && abh_fb_attachment_file_ok( $had ) ) {
			if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
				$safe = abh_fb_prepare_imported_attachment( $had, (int) $movie_id );
				if ( $safe > 0 ) {
					$ids[] = $safe;
				}
			} else {
				$ids[] = $had;
			}
			continue;
		}
		if ( $had ) {
			$restored = abh_fb_restore_attachment_file( $had, $clean );
			if ( ! is_wp_error( $restored ) ) {
				update_post_meta( $had, 'abh_fb_source', $clean );
				if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
					$safe = abh_fb_prepare_imported_attachment( $had, (int) $movie_id );
					if ( $safe > 0 ) {
						$ids[] = $safe;
					}
				} else {
					$ids[] = $had;
				}
				continue;
			}
		}
		$att = media_sideload_image( $clean, $movie_id, '', 'id' );
		if ( is_wp_error( $att ) ) {
			if ( $had && function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
				$safe = abh_fb_prepare_imported_attachment( $had, (int) $movie_id );
				if ( $safe > 0 ) {
					$ids[] = $safe;
				}
			} elseif ( $had ) {
				$ids[] = $had;
			}
			continue;
		}
		$att = (int) $att;
		if ( $had && $had !== $att ) {
			delete_post_meta( $had, 'abh_fb_image_key' );
			abh_fb_delete_broken_attachment( $had );
		}
		if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
			$safe = abh_fb_prepare_imported_attachment( $att, (int) $movie_id );
			if ( $safe < 1 ) {
				continue;
			}
			$att = $safe;
		}
		update_post_meta( $att, 'abh_fb_image_key', $key );
		update_post_meta( $att, 'abh_fb_source', $clean );
		update_post_meta( $att, '_abh_writeup_import', '1' );
		$ids[] = $att;
	}
	if ( function_exists( 'abh_fb_gallery_importing' ) ) {
		abh_fb_gallery_importing( false );
	}
	return array_values( array_unique( array_filter( $ids ) ) );
}

function abh_fb_movie_image_urls( $movie_id, $ids ) {
	$urls  = array();
	$fb_id = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $fb_id !== '' ) {
		$fb_post = abh_fb_fetch_single_post( $fb_id );
		if ( is_array( $fb_post ) ) {
			$urls = abh_fb_collect_image_urls( $fb_post );
		}
	}
	if ( $urls ) {
		return $urls;
	}
	foreach ( (array) $ids as $id ) {
		$src = get_post_meta( (int) $id, 'abh_fb_source', true );
		if ( is_string( $src ) && $src !== '' ) {
			$urls[] = $src;
		}
	}
	return $urls;
}

function abh_fb_repair_movie_images( $movie_id ) {
	$movie_id = (int) $movie_id;
	$ids      = get_post_meta( $movie_id, 'abh_fb_image_ids', true );
	if ( ! is_array( $ids ) ) {
		$ids = array();
	}
	$missing = false;
	foreach ( $ids as $id ) {
		if ( ! abh_fb_attachment_file_ok( (int) $id ) ) {
			$missing = true;
			break;
		}
	}
	if ( ! $missing && $ids ) {
		return array(
			'status' => 'ok',
			'reason' => 'files present',
			'ids'    => $ids,
		);
	}
	$urls = abh_fb_movie_image_urls( $movie_id, $ids );
	if ( ! $urls ) {
		return array(
			'status' => 'skip',
			'reason' => $ids ? 'no source urls' : 'no images',
		);
	}
	$new_ids = abh_fb_sideload_images( $movie_id, $urls );
	if ( $new_ids ) {
		if ( function_exists( 'abh_writeup_gallery_save' ) ) {
			$items = array();
			foreach ( $new_ids as $id ) {
				$items[] = array( 'type' => 'id', 'id' => (int) $id );
			}
			abh_writeup_gallery_save( $movie_id, $items );
			$new_ids = function_exists( 'abh_writeup_gallery_attachment_ids' ) ? abh_writeup_gallery_attachment_ids( $items ) : $new_ids;
		} elseif ( function_exists( 'abh_fb_sync_gallery_ids' ) ) {
			$new_ids = abh_fb_sync_gallery_ids( $movie_id, $new_ids );
		} else {
			update_post_meta( $movie_id, 'abh_fb_image_ids', $new_ids );
		}
		return array(
			'status' => 'repaired',
			'ids'    => $new_ids,
		);
	}
	return array(
		'status' => 'fail',
		'reason' => 'sideload failed',
	);
}

function abh_fb_repair_missing_images( $movie_id = 0 ) {
	global $wpdb;
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		$ids = array( $movie_id );
	} else {
		$ids = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_fb_image_ids'"
		);
	}
	$out = array();
	foreach ( (array) $ids as $id ) {
		$out[ (int) $id ] = abh_fb_repair_movie_images( (int) $id );
	}
	return $out;
}

function abh_fb_graph_get( $url ) {
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 25,
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 || ! is_array( $body ) ) {
		$msg = 'Facebook did not return posts.';
		if ( isset( $body['error']['message'] ) ) {
			$msg = (string) $body['error']['message'];
		}
		return new WP_Error( 'abh_fb_api', $msg );
	}
	return $body;
}

function abh_fb_posts_fields() {
	return 'id,message,created_time,permalink_url,full_picture,attachments{media,type,subattachments{media,type}},comments.order(chronological).limit(8){message,from{id,name},created_time}';
}

function abh_fb_fetch_page_posts( $limit = 25 ) {
	$page  = abh_fb_page_id();
	$token = abh_fb_page_token();
	if ( $page === '' || $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page ID and Page access token are not set.' );
	}
	$url  = add_query_arg(
		array(
			'fields'       => abh_fb_posts_fields(),
			'limit'        => (int) $limit,
			'access_token' => $token,
		),
		'https://graph.facebook.com/v19.0/' . rawurlencode( $page ) . '/posts'
	);
	$body = abh_fb_graph_get( $url );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	return isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
}

function abh_fb_fetch_page_posts_since( $since_ts, $max = 400 ) {
	$page  = abh_fb_page_id();
	$token = abh_fb_page_token();
	if ( $page === '' || $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page ID and Page access token are not set.' );
	}
	$since_ts = (int) $since_ts;
	$url      = add_query_arg(
		array(
			'fields'       => abh_fb_posts_fields(),
			'limit'        => 50,
			'since'        => $since_ts,
			'access_token' => $token,
		),
		'https://graph.facebook.com/v19.0/' . rawurlencode( $page ) . '/posts'
	);
	$all = array();
	while ( $url && count( $all ) < $max ) {
		$body = abh_fb_graph_get( $url );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$chunk = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		foreach ( $chunk as $post ) {
			$all[] = $post;
			if ( count( $all ) >= $max ) {
				break 2;
			}
		}
		$url = ( ! empty( $body['paging']['next'] ) && is_string( $body['paging']['next'] ) ) ? $body['paging']['next'] : '';
		if ( $chunk === array() ) {
			break;
		}
	}
	return $all;
}

function abh_fb_fetch_single_post( $post_id ) {
	$page  = abh_fb_page_id();
	$token = abh_fb_page_token();
	$post_id = preg_replace( '/[^0-9_]/', '', (string) $post_id );
	if ( $token === '' || $post_id === '' ) {
		return null;
	}
	$candidates = array( $post_id );
	if ( $page !== '' && strpos( $post_id, '_' ) === false ) {
		$candidates[] = $page . '_' . $post_id;
		$candidates[] = '100091286100147_' . $post_id;
	}
	foreach ( $candidates as $id ) {
		$url  = add_query_arg(
			array(
				'fields'       => abh_fb_posts_fields(),
				'access_token' => $token,
			),
			'https://graph.facebook.com/v19.0/' . rawurlencode( $id )
		);
		$body = abh_fb_graph_get( $url );
		if ( ! is_wp_error( $body ) && ! empty( $body['id'] ) ) {
			return $body;
		}
	}
	return null;
}

function abh_fb_posts_from_insights_csv( $path ) {
	$fh = fopen( $path, 'r' );
	if ( ! $fh ) {
		return new WP_Error( 'abh_csv', 'Could not read CSV.' );
	}
	$bom = fread( $fh, 3 );
	if ( $bom !== "\xEF\xBB\xBF" ) {
		rewind( $fh );
	}
	$header = fgetcsv( $fh );
	if ( ! is_array( $header ) ) {
		fclose( $fh );
		return new WP_Error( 'abh_csv', 'CSV has no header row.' );
	}
	$map = array();
	foreach ( $header as $i => $col ) {
		$col = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $col );
		$map[ strtolower( trim( $col ) ) ] = $i;
	}
	$need = array( 'post id', 'title' );
	foreach ( $need as $col ) {
		if ( ! isset( $map[ $col ] ) ) {
			fclose( $fh );
			return new WP_Error( 'abh_csv', 'CSV is missing column: ' . $col );
		}
	}
	$posts = array();
	while ( ( $row = fgetcsv( $fh ) ) !== false ) {
		$message = isset( $row[ $map['title'] ] ) ? trim( (string) $row[ $map['title'] ] ) : '';
		if ( $message === '' ) {
			continue;
		}
		$raw_id = isset( $row[ $map['post id'] ] ) ? preg_replace( '/[^0-9]/', '', (string) $row[ $map['post id'] ] ) : '';
		$link   = isset( $map['permalink'] ) ? trim( (string) $row[ $map['permalink'] ] ) : '';
		$when   = isset( $map['publish time'] ) ? trim( (string) $row[ $map['publish time'] ] ) : '';
		$iso    = '';
		if ( $when !== '' ) {
			$ts = strtotime( $when );
			if ( $ts ) {
				$iso = gmdate( 'c', $ts );
			}
		}
		$posts[] = array(
			'id'            => $raw_id !== '' ? $raw_id : md5( $message ),
			'raw_id'        => $raw_id,
			'message'       => $message,
			'permalink_url' => $link,
			'created_time'  => $iso,
			'from_csv'      => true,
		);
	}
	fclose( $fh );
	return $posts;
}

function abh_fb_fetch_post_comments( $fb_post_id, $max = 100 ) {
	$token      = abh_fb_page_token();
	$fb_post_id = preg_replace( '/[^0-9_]/', '', (string) $fb_post_id );
	$max        = max( 1, min( 500, (int) $max ) );
	if ( $token === '' || $fb_post_id === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token or post ID is missing.' );
	}
	$url = add_query_arg(
		array(
			'fields'       => 'id,from{name,id},message,created_time,parent,is_hidden,like_count',
			'filter'       => 'stream',
			'order'        => 'chronological',
			'limit'        => 50,
			'access_token' => $token,
		),
		'https://graph.facebook.com/v19.0/' . rawurlencode( $fb_post_id ) . '/comments'
	);
	$all = array();
	while ( $url && count( $all ) < $max ) {
		$body = abh_fb_graph_get( $url );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$chunk = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		foreach ( $chunk as $comment ) {
			$all[] = $comment;
			if ( count( $all ) >= $max ) {
				break 2;
			}
		}
		$url = ( ! empty( $body['paging']['next'] ) && is_string( $body['paging']['next'] ) ) ? $body['paging']['next'] : '';
		if ( $chunk === array() ) {
			break;
		}
	}
	return $all;
}

/**
 * Public Facebook URL for a synced comment, including replies.
 *
 * Graph ids look like {post}_{comment}. The movie stores the post permalink.
 */
function abh_fb_comment_permalink( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || is_wp_error( $comment ) ) {
		return '';
	}
	$fb = (string) get_comment_meta( (int) $comment->comment_ID, 'abh_fb_comment_id', true );
	if ( $fb === '' || strpos( $fb, '_' ) === false ) {
		return '';
	}
	$parts        = explode( '_', $fb );
	$comment_part = (string) array_pop( $parts );
	$post_part    = implode( '_', $parts );
	if ( $comment_part === '' || $post_part === '' ) {
		return '';
	}
	$base = (string) get_post_meta( (int) $comment->comment_post_ID, 'abh_fb_post_url', true );
	if ( $base === '' ) {
		$base = 'https://www.facebook.com/' . rawurlencode( $post_part );
	}
	$args      = array( 'comment_id' => $comment_part );
	$parent_id = (int) $comment->comment_parent;
	if ( $parent_id > 0 ) {
		$parent_fb   = (string) get_comment_meta( $parent_id, 'abh_fb_comment_id', true );
		$parent_bits = $parent_fb !== '' ? explode( '_', $parent_fb ) : array();
		$parent_part = count( $parent_bits ) > 1 ? (string) array_pop( $parent_bits ) : '';
		if ( $parent_part !== '' && $parent_part !== $comment_part ) {
			$args['comment_id']       = $parent_part;
			$args['reply_comment_id'] = $comment_part;
		}
	}
	return add_query_arg( $args, $base );
}

function abh_fb_comment_id_by_graph_id( $fb_comment_id ) {
	global $wpdb;
	$fb_comment_id = (string) $fb_comment_id;
	if ( $fb_comment_id === '' ) {
		return 0;
	}
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT comment_id FROM {$wpdb->commentmeta} WHERE meta_key = 'abh_fb_comment_id' AND meta_value = %s LIMIT 1",
			$fb_comment_id
		)
	);
}

function abh_fb_comment_is_header_only( $message ) {
	$clean = trim( (string) $message );
	if ( $clean === '' ) {
		return true;
	}
	$clean = preg_replace( '/^\s*(VIEWING OPTIONS|PHYSICAL MEDIA)\s*:?\s*$/imu', '', $clean );
	$clean = preg_replace( '/^\s*Viewing options and production details\s*:?\s*/iu', '', $clean );
	$clean = preg_replace( '/^\s*(?:\x{1F37F}\s*)?Save this movie to your personal watchlist\s*:?\s*/iu', '', $clean );
	$clean = preg_replace( '/^\s*(?:\x{1F37F}\s*)?See viewing options and save to your personal watchlist\s*:?\s*/iu', '', $clean );
	$clean = preg_replace( '/^\s*(?:Trailer,\s+)?(Streaming, discs, and a place to log it|Where to watch and a place to log it|Viewing options(?:,)? and (?:a )?personal (?:watchlist|shelf|library))(?:\s+for\s+.+?)?\s*:?\s*/iu', '', $clean );
	$clean = preg_replace( '#https?://(?:www\.)?justwatch\.com\S*#i', '', $clean );
	$clean = preg_replace( '#https?://(?:www\.)?anywherebuthollywood\.com\S*#i', '', $clean );
	$clean = trim( preg_replace( '/\s+/', ' ', $clean ) );
	return $clean === '';
}

function abh_fb_comment_is_disc_notes( $message, $movie_id = 0 ) {
	$message = trim( (string) $message );
	if ( $message === '' ) {
		return false;
	}
	if ( ! function_exists( 'abh_fb_physical_text_from_comment' ) ) {
		return (bool) preg_match( '/VIEWING OPTIONS|Physical media\s*:/i', $message );
	}
	$phys = abh_fb_physical_text_from_comment( $message );
	if ( $phys === '' ) {
		return false;
	}
	$looks_staff = (bool) preg_match( '/VIEWING OPTIONS|Physical media\s*:/i', $message );
	if ( $looks_staff ) {
		return true;
	}
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		$notes = (string) get_post_meta( $movie_id, 'abh_fb_physical_notes', true );
		if ( $notes !== '' && $phys === $notes ) {
			return true;
		}
	}
	return false;
}

function abh_fb_comment_is_page_first_text( $message ) {
	$message = trim( (string) $message );
	if ( $message === '' ) {
		return false;
	}
	if ( abh_fb_comment_is_header_only( $message ) ) {
		return true;
	}
	if ( preg_match( '/^\s*Viewing options and production details\s*:/i', $message ) ) {
		return true;
	}
	if ( preg_match( '/^\s*(?:\x{1F37F}\s*)?Save this movie to your personal watchlist\s*:/iu', $message ) ) {
		return true;
	}
	if ( preg_match( '/^\s*(?:\x{1F37F}\s*)?See viewing options and save to your personal watchlist\s*:/iu', $message ) ) {
		return true;
	}
	if ( preg_match( '/^\s*(?:Trailer,\s+)?(Streaming, discs, and a place to log it|Where to watch and a place to log it|Viewing options(?:,)? and (?:a )?personal (?:watchlist|shelf|library))(?:\s+for\s+.+?)?\s*:/iu', $message ) ) {
		return true;
	}
	if ( preg_match( '/^\s*(VIEWING OPTIONS|PHYSICAL MEDIA)\s*:?\s*$/imu', $message ) ) {
		return true;
	}
	if ( preg_match( '/^\s*(VIEWING OPTIONS|PHYSICAL MEDIA)\s*:?\s*\n/i', $message ) ) {
		return true;
	}
	return false;
}

function abh_fb_comment_matches_first_comment( $message, $movie_id = 0 ) {
	$message = trim( (string) $message );
	if ( $message === '' ) {
		return false;
	}
	if ( abh_fb_comment_is_page_first_text( $message ) ) {
		return true;
	}
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$norm = static function ( $text ) {
		return preg_replace( '/\s+/', ' ', trim( (string) $text ) );
	};
	$want = function_exists( 'abh_fb_format_first_comment' ) ? abh_fb_format_first_comment( $movie_id ) : '';
	if ( $want !== '' && strcasecmp( $norm( $message ), $norm( $want ) ) === 0 ) {
		return true;
	}
	$custom = function_exists( 'abh_fb_first_comment_override' ) ? abh_fb_first_comment_override( $movie_id ) : '';
	if ( $custom !== '' && strcasecmp( $norm( $message ), $norm( $custom ) ) === 0 ) {
		return true;
	}
	return false;
}

function abh_fb_graph_comment_is_page_first( $fb_comment, $movie_id = 0 ) {
	if ( ! is_array( $fb_comment ) || ! empty( $fb_comment['parent']['id'] ) ) {
		return false;
	}
	$message = isset( $fb_comment['message'] ) ? trim( (string) $fb_comment['message'] ) : '';
	if ( $message === '' ) {
		return false;
	}
	$fb_cid = isset( $fb_comment['id'] ) ? (string) $fb_comment['id'] : '';
	$movie_id = (int) $movie_id;
	if ( $fb_cid !== '' && $movie_id > 0 ) {
		$stored = (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true );
		if ( $stored !== '' && $stored === $fb_cid ) {
			return true;
		}
	}
	if ( function_exists( 'abh_fb_comment_matches_first_comment' ) ) {
		if ( abh_fb_comment_matches_first_comment( $message, $movie_id ) ) {
			return true;
		}
	} elseif ( abh_fb_comment_is_page_first_text( $message ) ) {
		return true;
	}
	$fields   = abh_fb_comment_author_fields( $fb_comment );
	$staff_id = abh_fb_staff_user_id();
	$is_staff = ( $staff_id > 0 && (int) $fields['user_id'] === $staff_id );
	if ( ! $is_staff && ! empty( $fb_comment['from']['name'] ) ) {
		$is_staff = strcasecmp( (string) $fb_comment['from']['name'], 'Anywhere But Hollywood' ) === 0;
	}
	if ( ! $is_staff ) {
		return false;
	}
	if ( abh_fb_comment_is_disc_notes( $message, $movie_id ) ) {
		return true;
	}
	if ( function_exists( 'abh_fb_physical_text_from_comment' ) && abh_fb_physical_text_from_comment( $message ) !== '' ) {
		return (bool) preg_match( '/^\s*\d{4}\b/', $message );
	}
	return false;
}

function abh_fb_wp_comment_is_page_first( $comment, $movie_id = 0 ) {
	static $stored_by_movie = array();
	$comment = get_comment( $comment );
	if ( ! $comment || is_wp_error( $comment ) ) {
		return false;
	}
	if ( (int) $comment->comment_parent > 0 ) {
		return false;
	}
	$movie_id = $movie_id > 0 ? (int) $movie_id : (int) $comment->comment_post_ID;
	$fb_cid   = (string) get_comment_meta( (int) $comment->comment_ID, 'abh_fb_comment_id', true );
	if ( $movie_id > 0 && $fb_cid !== '' ) {
		if ( ! isset( $stored_by_movie[ $movie_id ] ) ) {
			$stored_by_movie[ $movie_id ] = (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true );
		}
		if ( $stored_by_movie[ $movie_id ] !== '' && $stored_by_movie[ $movie_id ] === $fb_cid ) {
			return true;
		}
	}
	if ( function_exists( 'abh_fb_comment_is_page_first_text' ) && abh_fb_comment_is_page_first_text( $comment->comment_content ) ) {
		return true;
	}
	$staff_id = abh_fb_staff_user_id();
	$is_staff = ( $staff_id > 0 && (int) $comment->user_id === $staff_id )
		|| strcasecmp( (string) $comment->comment_author, 'Anywhere But Hollywood' ) === 0;
	if ( ! $is_staff ) {
		return false;
	}
	if ( function_exists( 'abh_fb_comment_matches_first_comment' ) && abh_fb_comment_matches_first_comment( $comment->comment_content, $movie_id ) ) {
		return true;
	}
	if ( abh_fb_comment_is_disc_notes( $comment->comment_content, $movie_id ) ) {
		return true;
	}
	if ( function_exists( 'abh_fb_physical_text_from_comment' ) && abh_fb_physical_text_from_comment( $comment->comment_content ) !== '' ) {
		return (bool) preg_match( '/^\s*\d{4}\b/', $comment->comment_content );
	}
	return false;
}

function abh_fb_remove_page_first_comment( $comment_id ) {
	$comment_id = (int) $comment_id;
	if ( $comment_id < 1 ) {
		return false;
	}
	$kids = get_comments(
		array(
			'parent' => $comment_id,
			'status' => 'any',
			'number' => 0,
		)
	);
	foreach ( $kids as $kid ) {
		wp_update_comment(
			array(
				'comment_ID'     => (int) $kid->comment_ID,
				'comment_parent' => 0,
			)
		);
	}
	return (bool) wp_delete_comment( $comment_id, true );
}

/**
 * get_comments_number() takes one comment off every film that stores an
 * abh_fb_physical_comment_id, so that meta has to disappear with the comment it
 * points at; otherwise the film reports one comment fewer than its thread.
 *
 * @param int $comment_id Comment being deleted.
 * @return void
 */
function abh_fb_forget_page_first_meta( $comment_id ) {
	$comment = get_comment( $comment_id );
	if ( ! $comment || is_wp_error( $comment ) ) {
		return;
	}
	$movie_id = (int) $comment->comment_post_ID;
	$stored   = $movie_id > 0 ? (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true ) : '';
	if ( $stored === '' ) {
		return;
	}
	$fb_cid = (string) get_comment_meta( (int) $comment->comment_ID, 'abh_fb_comment_id', true );
	if ( $fb_cid !== '' && $fb_cid === $stored ) {
		delete_post_meta( $movie_id, 'abh_fb_physical_comment_id' );
	}
}

add_action( 'delete_comment', 'abh_fb_forget_page_first_meta' );

/**
 * Whether the page's own first comment is still in the thread. The stored
 * Facebook ID is the reliable match; a page-authored top-level comment covers
 * comments synced before that ID was kept.
 *
 * @param int $movie_id Movie ID.
 * @return bool
 */
function abh_fb_page_first_still_present( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$stored = (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true );
	if ( $stored !== '' ) {
		$by_id = get_comments(
			array(
				'post_id'    => $movie_id,
				'status'     => 'any',
				'type'       => 'comment',
				'number'     => 1,
				'fields'     => 'ids',
				'meta_key'   => 'abh_fb_comment_id',
				'meta_value' => $stored,
			)
		);
		if ( $by_id ) {
			return true;
		}
	}
	$staff_id = abh_fb_staff_user_id();
	if ( $staff_id > 0 ) {
		$own = get_comments(
			array(
				'post_id' => $movie_id,
				'status'  => 'approve',
				'type'    => 'comment',
				'parent'  => 0,
				'number'  => 1,
				'fields'  => 'ids',
				'user_id' => $staff_id,
			)
		);
		if ( $own ) {
			return true;
		}
	}
	// WP_Comment_Query has no author-name filter (author__in is user IDs), so the
	// page's masked-name comments need a direct lookup.
	global $wpdb;
	$by_name = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT comment_ID FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_parent = 0 AND comment_approved = '1' AND comment_author = %s LIMIT 1",
			$movie_id,
			'Anywhere But Hollywood'
		)
	);
	return $by_name > 0;
}

/**
 * Sweeps films still pointing at a page-first comment that is gone (deleted
 * before the delete hook existed), so their counts read true again.
 *
 * @param int $limit Films to check.
 * @return int Metas removed.
 */
function abh_fb_prune_page_first_meta( $limit = 200 ) {
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_fb_physical_comment_id' AND meta_value <> '' LIMIT %d",
			max( 1, (int) $limit )
		)
	);
	$gone = 0;
	foreach ( $ids as $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || abh_fb_page_first_still_present( $post_id ) ) {
			continue;
		}
		delete_post_meta( $post_id, 'abh_fb_physical_comment_id' );
		$gone++;
	}
	return $gone;
}

function abh_fb_comment_dates( $created_time ) {
	$ts = is_string( $created_time ) && $created_time !== '' ? strtotime( $created_time ) : false;
	if ( ! $ts ) {
		$ts = time();
	}
	$gmt = gmdate( 'Y-m-d H:i:s', $ts );
	return array(
		get_date_from_gmt( $gmt ),
		$gmt,
	);
}

function abh_fb_comment_is_hidden( $fb_comment ) {
	if ( ! is_array( $fb_comment ) ) {
		return false;
	}
	if ( array_key_exists( 'is_hidden', $fb_comment ) ) {
		return (bool) $fb_comment['is_hidden'];
	}
	return false;
}

function abh_fb_trash_comment_by_graph_id( $fb_comment_id ) {
	$have = abh_fb_comment_id_by_graph_id( $fb_comment_id );
	if ( $have < 1 ) {
		return false;
	}
	$deleted = wp_delete_comment( $have, true );
	return (bool) $deleted;
}

function abh_fb_staff_user_id() {
	$id = (int) get_option( 'abh_fb_staff_user_id', 0 );
	if ( $id > 0 && get_userdata( $id ) ) {
		return $id;
	}
	return 0;
}

/**
 * Stored author id for a Facebook commenter whose identity could not be read.
 *
 * The value is an opaque `fb` + eight hex characters -- comments.php turns it
 * into the ABHguest name readers see (ABHguest001, ABHguest002, ...) and seeds
 * the generated avatar from the same id, so the id itself stays stable in the
 * table even as the roster around it grows.
 *
 * @param string $fb_comment_id Facebook comment id.
 * @param string $from_id       Facebook user id, when the graph returned one.
 * @return string
 */
function abh_fb_anonymous_author_name( $fb_comment_id, $from_id = '' ) {
	$seed = $from_id !== '' ? ( 'u:' . $from_id ) : ( 'c:' . $fb_comment_id );
	$seed = preg_replace( '/[^0-9a-zA-Z:_]/', '', (string) $seed );
	if ( $seed === '' || $seed === 'u:' || $seed === 'c:' ) {
		return 'fb';
	}
	return 'fb' . substr( md5( $seed ), 0, 8 );
}

function abh_fb_comment_author_fields( $fb_comment ) {
	$email   = 'noreply@facebook.local';
	$url     = '';
	$user_id = 0;
	$fb_cid  = isset( $fb_comment['id'] ) ? (string) $fb_comment['id'] : '';
	$from_name = '';
	$from_id   = '';
	if ( ! empty( $fb_comment['from']['name'] ) && is_string( $fb_comment['from']['name'] ) ) {
		$from_name = sanitize_text_field( $fb_comment['from']['name'] );
	}
	if ( ! empty( $fb_comment['from']['id'] ) ) {
		$from_id = preg_replace( '/[^0-9]/', '', (string) $fb_comment['from']['id'] );
	}
	$page_id  = preg_replace( '/[^0-9]/', '', (string) abh_fb_page_id() );
	$staff_id = abh_fb_staff_user_id();
	$is_page  = ( $page_id !== '' && $from_id !== '' && $from_id === $page_id )
		|| ( $from_name !== '' && strcasecmp( $from_name, 'Anywhere But Hollywood' ) === 0 );

	$author = abh_fb_anonymous_author_name( $fb_cid, $from_id );
	if ( $from_name !== '' && ! $is_page ) {
		$author = $from_name;
	}
	if ( $is_page && $staff_id > 0 ) {
		$user = get_userdata( $staff_id );
		if ( $user && ! is_wp_error( $user ) ) {
			$user_id = (int) $user->ID;
			$author  = $user->display_name !== '' ? $user->display_name : ( $from_name !== '' ? $from_name : $author );
			$email   = $user->user_email !== '' ? $user->user_email : $email;
			if ( function_exists( 'abh_social_enabled' ) && abh_social_enabled() && function_exists( 'abh_profile_url' ) ) {
				$url = abh_profile_url( $user );
			} else {
				$url = get_author_posts_url( $user_id );
			}
		} elseif ( $from_name !== '' ) {
			$author = $from_name;
		}
	} elseif ( $is_page && $from_name !== '' ) {
		$author = $from_name;
	}
	return array(
		'author'  => $author,
		'email'   => $email,
		'url'     => $url,
		'user_id' => $user_id,
	);
}

function abh_fb_resolve_comment_parent( $fb_comment ) {
	if ( empty( $fb_comment['parent']['id'] ) ) {
		return 0;
	}
	$parent_fb = (string) $fb_comment['parent']['id'];
	if ( $parent_fb === '' ) {
		return 0;
	}
	$parent_wp = abh_fb_comment_id_by_graph_id( $parent_fb );
	return $parent_wp > 0 ? $parent_wp : -1;
}

function abh_fb_comment_like_count_from_payload( $fb_comment ) {
	if ( ! is_array( $fb_comment ) || ! array_key_exists( 'like_count', $fb_comment ) ) {
		return null;
	}
	return max( 0, (int) $fb_comment['like_count'] );
}

function abh_fb_store_comment_like_count( $comment_id, $fb_comment ) {
	$comment_id = (int) $comment_id;
	$count      = abh_fb_comment_like_count_from_payload( $fb_comment );
	if ( $comment_id < 1 || $count === null ) {
		return;
	}
	update_comment_meta( $comment_id, 'abh_fb_like_count', $count );
}

function abh_fb_upsert_movie_comment( $movie_id, $fb_comment ) {
	$movie_id = (int) $movie_id;
	$fb_cid   = isset( $fb_comment['id'] ) ? (string) $fb_comment['id'] : '';
	$message  = isset( $fb_comment['message'] ) ? trim( (string) $fb_comment['message'] ) : '';
	if ( $movie_id < 1 || $fb_cid === '' || $message === '' ) {
		return 'skip';
	}
	if ( abh_fb_comment_is_hidden( $fb_comment ) ) {
		return abh_fb_trash_comment_by_graph_id( $fb_cid ) ? 'deleted' : 'skip';
	}
	$content = sanitize_textarea_field( $message );
	if ( $content === '' ) {
		return 'skip';
	}
	$parent = abh_fb_resolve_comment_parent( $fb_comment );
	if ( $parent < 0 ) {
		return 'defer';
	}
	$fields = abh_fb_comment_author_fields( $fb_comment );
	$author = $fields['author'];
	$email  = $fields['email'];
	$url    = $fields['url'];
	$user_id = (int) $fields['user_id'];
	$have = abh_fb_comment_id_by_graph_id( $fb_cid );
	if ( $have > 0 ) {
		$existing = get_comment( $have );
		if ( $existing && ! is_wp_error( $existing ) ) {
			abh_fb_store_comment_like_count( $have, $fb_comment );
			$changed = (string) $existing->comment_content !== $content
				|| (string) $existing->comment_author !== $author
				|| (string) $existing->comment_author_email !== $email
				|| (string) $existing->comment_author_url !== $url
				|| (int) $existing->user_id !== $user_id
				|| (int) $existing->comment_post_ID !== $movie_id
				|| (int) $existing->comment_parent !== $parent;
			if ( ! $changed ) {
				return 'skip';
			}
			$updated = wp_update_comment(
				array(
					'comment_ID'           => $have,
					'comment_post_ID'      => $movie_id,
					'comment_content'      => $content,
					'comment_author'       => $author,
					'comment_author_email' => $email,
					'comment_author_url'   => $url,
					'comment_parent'       => $parent,
					'user_id'              => $user_id,
					'comment_approved'     => 1,
				)
			);
			return is_wp_error( $updated ) ? 'skip' : 'updated';
		}
	}
	list( $local, $gmt ) = abh_fb_comment_dates( isset( $fb_comment['created_time'] ) ? $fb_comment['created_time'] : '' );
	$comment_id          = wp_insert_comment(
		array(
			'comment_post_ID'      => $movie_id,
			'comment_content'      => $content,
			'comment_author'       => $author,
			'comment_author_email' => $email,
			'comment_author_url'   => $url,
			'comment_author_IP'    => '',
			'comment_date'         => $local,
			'comment_date_gmt'     => $gmt,
			'comment_approved'     => 1,
			'comment_type'         => 'comment',
			'comment_parent'       => $parent,
			'user_id'              => $user_id,
			'comment_agent'        => 'abh-facebook-sync',
		)
	);
	if ( ! $comment_id ) {
		return 'skip';
	}
	update_comment_meta( (int) $comment_id, 'abh_fb_comment_id', $fb_cid );
	abh_fb_store_comment_like_count( (int) $comment_id, $fb_comment );
	return 'inserted';
}

function abh_fb_sync_comments_for_movie( $movie_id, $fb_post ) {
	$movie_id = (int) $movie_id;
	$fb_id    = '';
	if ( is_array( $fb_post ) && ! empty( $fb_post['id'] ) ) {
		$fb_id = (string) $fb_post['id'];
	}
	if ( $fb_id === '' && $movie_id > 0 ) {
		$fb_id = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	}
	$empty = array(
		'status'   => 'skip',
		'inserted' => 0,
		'updated'  => 0,
		'skipped'  => 0,
		'deleted'  => 0,
	);
	if ( $movie_id < 1 || $fb_id === '' ) {
		$empty['reason'] = 'no movie or Facebook post';
		return $empty;
	}
	$post = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		$empty['reason'] = 'not a movie';
		return $empty;
	}
	$comments = abh_fb_fetch_post_comments( $fb_id, 500 );
	if ( is_wp_error( $comments ) ) {
		return array(
			'status'   => 'error',
			'error'    => $comments->get_error_message(),
			'inserted' => 0,
			'updated'  => 0,
			'skipped'  => 0,
			'deleted'  => 0,
		);
	}
	$inserted = 0;
	$updated  = 0;
	$skipped  = 0;
	$deleted  = 0;
	$queue    = array();
	foreach ( $comments as $comment ) {
		$fb_cid = isset( $comment['id'] ) ? (string) $comment['id'] : '';
		if ( abh_fb_comment_is_hidden( $comment ) ) {
			if ( $fb_cid !== '' && abh_fb_trash_comment_by_graph_id( $fb_cid ) ) {
				$deleted++;
			} else {
				$skipped++;
			}
			continue;
		}
		$message = isset( $comment['message'] ) ? trim( (string) $comment['message'] ) : '';
		if ( $message === '' || abh_fb_graph_comment_is_page_first( $comment, $movie_id ) ) {
			$have = $fb_cid !== '' ? abh_fb_comment_id_by_graph_id( $fb_cid ) : 0;
			if ( $have > 0 && abh_fb_remove_page_first_comment( $have ) ) {
				$deleted++;
			} else {
				$skipped++;
			}
			continue;
		}
		$queue[] = $comment;
	}
	$passes = 0;
	while ( $queue !== array() && $passes < 8 ) {
		$passes++;
		$next     = array();
		$progress = false;
		foreach ( $queue as $comment ) {
			$action = abh_fb_upsert_movie_comment( $movie_id, $comment );
			if ( $action === 'defer' ) {
				$next[] = $comment;
				continue;
			}
			$progress = true;
			if ( $action === 'inserted' ) {
				$inserted++;
			} elseif ( $action === 'updated' ) {
				$updated++;
			} elseif ( $action === 'deleted' ) {
				$deleted++;
			} else {
				$skipped++;
			}
		}
		if ( ! $progress ) {
			$skipped += count( $next );
			break;
		}
		$queue = $next;
	}
	if ( $queue !== array() && $passes >= 8 ) {
		$skipped += count( $queue );
	}
	return array(
		'status'   => 'ok',
		'inserted' => $inserted,
		'updated'  => $updated,
		'skipped'  => $skipped,
		'deleted'  => $deleted,
	);
}

add_filter(
	'comments_array',
	function ( $comments, $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'movie' || ! is_array( $comments ) ) {
			return $comments;
		}
		$keep = array();
		foreach ( $comments as $comment ) {
			if ( ! abh_fb_wp_comment_is_page_first( $comment, (int) $post_id ) ) {
				$keep[] = $comment;
			}
		}
		return $keep;
	},
	20,
	2
);

add_filter(
	'get_comments_number',
	function ( $count, $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'movie' ) {
			return $count;
		}
		$n = (int) $post->comment_count;
		if ( (string) get_post_meta( (int) $post_id, 'abh_fb_physical_comment_id', true ) !== '' ) {
			$n = max( 0, $n - 1 );
		}
		return $n;
	},
	20,
	2
);

function abh_fb_attach_comment_sync( $result, $movie_id, $fb_post ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		$result['comments'] = abh_fb_sync_comments_for_movie( $movie_id, $fb_post );
	}
	return $result;
}

function abh_fb_summarize_comment_sync( $results ) {
	$inserted = 0;
	$updated  = 0;
	$skipped  = 0;
	$deleted  = 0;
	$errors   = array();
	foreach ( (array) $results as $row ) {
		if ( empty( $row['comments'] ) || ! is_array( $row['comments'] ) ) {
			continue;
		}
		$comments  = $row['comments'];
		$inserted += isset( $comments['inserted'] ) ? (int) $comments['inserted'] : 0;
		$updated  += isset( $comments['updated'] ) ? (int) $comments['updated'] : 0;
		$skipped  += isset( $comments['skipped'] ) ? (int) $comments['skipped'] : 0;
		$deleted  += isset( $comments['deleted'] ) ? (int) $comments['deleted'] : 0;
		if ( ! empty( $comments['error'] ) ) {
			$errors[] = (string) $comments['error'];
		}
	}
	return array(
		'inserted' => $inserted,
		'updated'  => $updated,
		'skipped'  => $skipped,
		'deleted'  => $deleted,
		'errors'   => array_values( array_unique( $errors ) ),
	);
}

function abh_fb_sync_existing_movie_comments( $movie_id = 0 ) {
	global $wpdb;
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		$ids = array( $movie_id );
	} else {
		$ids = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'abh_fb_post_id' AND m.meta_value != ''
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			ORDER BY p.ID ASC"
		);
	}
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id   = (int) $id;
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'movie' ) {
			$out[ $id ] = array(
				'status' => 'skip',
				'reason' => 'not a movie',
			);
			continue;
		}
		$fb_id = (string) get_post_meta( $id, 'abh_fb_post_id', true );
		if ( $fb_id === '' ) {
			$out[ $id ] = array(
				'status' => 'skip',
				'reason' => 'no Facebook post',
			);
			continue;
		}
		$out[ $id ] = abh_fb_sync_comments_for_movie( $id, array( 'id' => $fb_id ) );
	}
	update_option( 'abh_fb_last_comment_sync', time(), false );
	return $out;
}

function abh_fb_apply_post_to_movie( $fb_post ) {
	$message = isset( $fb_post['message'] ) ? trim( (string) $fb_post['message'] ) : '';
	if ( $message === '' ) {
		return array( 'status' => 'skip', 'reason' => 'empty' );
	}
	$mention = abh_parse_fb_movie_mention( $message );
	$message = abh_fb_clean_writeup( $message );
	if ( $message === '' ) {
		return array( 'status' => 'skip', 'reason' => 'empty' );
	}
	if ( ! $mention ) {
		return array( 'status' => 'unmatched', 'reason' => 'no title/year', 'excerpt' => wp_trim_words( $message, 12, '…' ) );
	}
	$movie_id = abh_find_movie_post_by_title_year( $mention['title'], $mention['year'] );
	$created  = false;
	if ( ! $movie_id && function_exists( 'abh_ensure_movie_page' ) ) {
		$movie_id = abh_ensure_movie_page( $mention['title'], $mention['year'] );
		$created  = (bool) $movie_id;
	}
	if ( ! $movie_id ) {
		return array(
			'status'  => 'unmatched',
			'reason'  => 'no TMDB match',
			'title'   => $mention['title'],
			'year'    => $mention['year'],
			'excerpt' => wp_trim_words( $message, 12, '…' ),
		);
	}
	$fb_id  = isset( $fb_post['id'] ) ? (string) $fb_post['id'] : '';
	$manual = get_post_meta( $movie_id, 'abh_editorial_manual', true );
	if ( $manual === '1' ) {
		if ( function_exists( 'abh_fb_apply_physical_comment' ) ) {
			abh_fb_apply_physical_comment( $movie_id, $fb_post );
		}
		return abh_fb_attach_comment_sync(
			array(
				'status'   => 'skip',
				'reason'   => 'manual writeup',
				'movie_id' => $movie_id,
			),
			$movie_id,
			$fb_post
		);
	}
	$have_time = get_post_meta( $movie_id, 'abh_fb_post_time', true );
	$new_time  = ! empty( $fb_post['created_time'] ) ? strtotime( (string) $fb_post['created_time'] ) : 0;
	$old_time  = $have_time ? strtotime( (string) $have_time ) : 0;
	if ( $old_time && $new_time && $old_time > $new_time && get_post_meta( $movie_id, 'abh_editorial', true ) ) {
		if ( function_exists( 'abh_fb_apply_physical_comment' ) ) {
			abh_fb_apply_physical_comment( $movie_id, $fb_post );
		}
		return abh_fb_attach_comment_sync(
			array(
				'status'   => 'skip',
				'reason'   => 'newer writeup already saved',
				'movie_id' => $movie_id,
			),
			$movie_id,
			$fb_post
		);
	}
	update_post_meta( $movie_id, 'abh_editorial', $message );
	if ( $fb_id !== '' ) {
		update_post_meta( $movie_id, 'abh_fb_post_id', $fb_id );
	}
	if ( ! empty( $fb_post['permalink_url'] ) ) {
		update_post_meta( $movie_id, 'abh_fb_post_url', esc_url_raw( $fb_post['permalink_url'] ) );
	}
	if ( ! empty( $fb_post['created_time'] ) ) {
		update_post_meta( $movie_id, 'abh_fb_post_time', sanitize_text_field( $fb_post['created_time'] ) );
	}
	$image_ids = abh_fb_sideload_images( $movie_id, abh_fb_collect_image_urls( $fb_post ) );
	if ( $image_ids ) {
		if ( function_exists( 'abh_writeup_gallery_save' ) ) {
			$items = array();
			foreach ( $image_ids as $id ) {
				$items[] = array( 'type' => 'id', 'id' => (int) $id );
			}
			abh_writeup_gallery_save( $movie_id, $items );
		} elseif ( function_exists( 'abh_fb_sync_gallery_ids' ) ) {
			abh_fb_sync_gallery_ids( $movie_id, $image_ids );
		} else {
			update_post_meta( $movie_id, 'abh_fb_image_ids', $image_ids );
		}
	}
	delete_post_meta( $movie_id, 'abh_editorial_manual' );
	if ( function_exists( 'abh_fb_apply_physical_comment' ) ) {
		abh_fb_apply_physical_comment( $movie_id, $fb_post );
	}
	// Meta-only writeups skip save_post, so guest page cache would stay stale.
	if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
		abh_schedule_listing_cache_purge( $movie_id );
	}
	return abh_fb_attach_comment_sync(
		array(
			'status'   => 'ok',
			'movie_id' => $movie_id,
			'title'    => $mention['title'],
			'year'     => $mention['year'],
			'created'  => $created,
		),
		$movie_id,
		$fb_post
	);
}

function abh_fb_merge_import_posts( $graph_posts, $csv_posts ) {
	$merged = array();
	$index  = array();
	$add    = function ( $post ) use ( &$merged, &$index ) {
		$id = isset( $post['id'] ) ? (string) $post['id'] : '';
		$keys = array( $id );
		if ( strpos( $id, '_' ) !== false ) {
			$parts   = explode( '_', $id );
			$keys[]  = end( $parts );
		}
		foreach ( $keys as $key ) {
			if ( $key !== '' && isset( $index[ $key ] ) ) {
				$i    = $index[ $key ];
				$have = $merged[ $i ];
				if ( empty( $have['full_picture'] ) && ! empty( $post['full_picture'] ) ) {
					$merged[ $i ] = $post;
				}
				return;
			}
		}
		$i          = count( $merged );
		$merged[]   = $post;
		foreach ( $keys as $key ) {
			if ( $key !== '' ) {
				$index[ $key ] = $i;
			}
		}
	};
	foreach ( (array) $graph_posts as $post ) {
		$add( $post );
	}
	foreach ( (array) $csv_posts as $post ) {
		$raw = isset( $post['raw_id'] ) ? $post['raw_id'] : '';
		if ( $raw !== '' && ( isset( $index[ $raw ] ) || isset( $index[ abh_fb_page_id() . '_' . $raw ] ) ) ) {
			continue;
		}
		$full = $raw !== '' ? abh_fb_fetch_single_post( $raw ) : null;
		$add( $full ? $full : $post );
	}
	usort(
		$merged,
		function ( $a, $b ) {
			$ta = ! empty( $a['created_time'] ) ? strtotime( (string) $a['created_time'] ) : 0;
			$tb = ! empty( $b['created_time'] ) ? strtotime( (string) $b['created_time'] ) : 0;
			return $tb <=> $ta;
		}
	);
	return $merged;
}

function abh_fb_import_history( $csv_path = '', $since = '2026-04-01' ) {
	$since_ts = strtotime( $since . ' 00:00:00 UTC' );
	if ( ! $since_ts ) {
		$since_ts = strtotime( '2026-04-01 UTC' );
	}
	$graph = abh_fb_fetch_page_posts_since( $since_ts, 500 );
	if ( is_wp_error( $graph ) ) {
		if ( $csv_path === '' ) {
			return $graph;
		}
		$graph = array();
	}
	$csv = array();
	if ( $csv_path !== '' ) {
		$csv = abh_fb_posts_from_insights_csv( $csv_path );
		if ( is_wp_error( $csv ) ) {
			return $csv;
		}
	}
	$posts     = abh_fb_merge_import_posts( $graph, $csv );
	$results   = array();
	$unmatched = array();
	foreach ( $posts as $post ) {
		$applied   = abh_fb_apply_post_to_movie( $post );
		$results[] = $applied;
		if ( isset( $applied['status'] ) && $applied['status'] === 'unmatched' ) {
			$unmatched[] = $applied;
		}
	}
	update_option( 'abh_fb_unmatched', array_slice( $unmatched, 0, 40 ), false );
	update_option( 'abh_fb_last_sync', time(), false );
	return $results;
}

function abh_fb_sync_posts() {
	$posts = abh_fb_fetch_page_posts( 30 );
	if ( is_wp_error( $posts ) ) {
		return $posts;
	}
	$results   = array();
	$unmatched = array();
	foreach ( $posts as $post ) {
		$applied     = abh_fb_apply_post_to_movie( $post );
		$results[]   = $applied;
		if ( isset( $applied['status'] ) && $applied['status'] === 'unmatched' ) {
			$unmatched[] = $applied;
		}
	}
	update_option( 'abh_fb_unmatched', array_slice( $unmatched, 0, 20 ), false );
	update_option( 'abh_fb_last_sync', time(), false );
	return $results;
}

add_action(
	'abh_fb_comments_cron',
	function () {
		abh_fb_sync_existing_movie_comments();
		abh_fb_prune_page_first_meta();
	}
);

add_action(
	'init',
	function () {
		wp_clear_scheduled_hook( 'abh_fb_sync_cron' );
		if ( ! wp_next_scheduled( 'abh_fb_comments_cron' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', 'abh_fb_comments_cron' );
		}
	}
);

add_action(
	'admin_menu',
	function () {
		add_options_page(
			'Facebook Writeups',
			'Facebook Writeups',
			'manage_options',
			'abh-facebook',
			'abh_fb_settings_page'
		);
	}
);

function abh_fb_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['abh_fb_save'] ) && check_admin_referer( 'abh_fb_settings' ) ) {
		$page_id = isset( $_POST['abh_fb_page_id'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_fb_page_id'] ) ) : '';
		update_option( 'abh_fb_page_id', $page_id, false );
		if ( isset( $_POST['abh_fb_page_token'] ) && $_POST['abh_fb_page_token'] !== '' ) {
			update_option( 'abh_fb_page_token', sanitize_text_field( wp_unslash( $_POST['abh_fb_page_token'] ) ), false );
		}
		$staff = isset( $_POST['abh_fb_staff_user_id'] ) ? (int) $_POST['abh_fb_staff_user_id'] : 0;
		update_option( 'abh_fb_staff_user_id', $staff > 0 ? $staff : 0, false );
		$allow = ! empty( $_POST['abh_fb_allow_outbound'] );
		if ( function_exists( 'abh_environment_name' ) && abh_environment_name() !== 'live' ) {
			$allow = false;
		}
		update_option( 'abh_fb_allow_outbound', $allow ? '1' : '0', false );
		update_option( 'abh_fb_allow_outbound_for', function_exists( 'abh_site_host' ) ? abh_site_host() : '', false );
		echo '<div class="updated"><p>Saved.</p></div>';
	}
	if ( isset( $_POST['abh_fb_import'] ) && check_admin_referer( 'abh_fb_settings' ) ) {
		$out = abh_fb_import_history( '', '2026-04-01' );
		if ( is_wp_error( $out ) ) {
			echo '<div class="error"><p>' . esc_html( $out->get_error_message() ) . '</p></div>';
		} else {
			$ok = 0;
			$un = 0;
			$cr = 0;
			foreach ( $out as $row ) {
				if ( $row['status'] === 'ok' ) {
					$ok++;
				}
				if ( ! empty( $row['created'] ) ) {
					$cr++;
				}
				if ( $row['status'] === 'unmatched' ) {
					$un++;
				}
			}
			$comments = abh_fb_summarize_comment_sync( $out );
			echo '<div class="updated"><p>Imported ' . esc_html( (string) count( $out ) ) . ' posts since April 2026. Applied ' . esc_html( (string) $ok ) . ' (created ' . esc_html( (string) $cr ) . ' pages), unmatched ' . esc_html( (string) $un ) . '. Comments: inserted ' . esc_html( (string) $comments['inserted'] ) . ', updated ' . esc_html( (string) $comments['updated'] ) . '.</p></div>';
			if ( $comments['errors'] ) {
				echo '<div class="notice notice-warning"><p>Comment sync: ' . esc_html( implode( ' ', $comments['errors'] ) ) . '</p></div>';
			}
		}
	}
	if ( isset( $_POST['abh_fb_discs'] ) && check_admin_referer( 'abh_fb_settings' ) ) {
		$out = abh_fb_import_physical_comments();
		if ( is_wp_error( $out ) ) {
			echo '<div class="error"><p>' . esc_html( $out->get_error_message() ) . '</p></div>';
		} else {
			echo '<div class="updated"><p>Read first comments on ' . esc_html( (string) $out['posts'] ) . ' matched movies. Saved viewing notes on ' . esc_html( (string) $out['notes'] ) . ' and added ' . esc_html( (string) $out['added'] ) . ' disc editions.</p></div>';
		}
	}
	if ( isset( $_POST['abh_fb_sync'] ) && check_admin_referer( 'abh_fb_settings' ) ) {
		$out = abh_fb_sync_posts();
		if ( is_wp_error( $out ) ) {
			echo '<div class="error"><p>' . esc_html( $out->get_error_message() ) . '</p></div>';
		} else {
			$ok = 0;
			$un = 0;
			foreach ( $out as $row ) {
				if ( $row['status'] === 'ok' ) {
					$ok++;
				}
				if ( $row['status'] === 'unmatched' ) {
					$un++;
				}
			}
			$comments = abh_fb_summarize_comment_sync( $out );
			echo '<div class="updated"><p>Synced. Matched ' . esc_html( (string) $ok ) . ', unmatched ' . esc_html( (string) $un ) . '. Comments: inserted ' . esc_html( (string) $comments['inserted'] ) . ', updated ' . esc_html( (string) $comments['updated'] ) . '.</p></div>';
			if ( $comments['errors'] ) {
				echo '<div class="notice notice-warning"><p>Comment sync: ' . esc_html( implode( ' ', $comments['errors'] ) ) . '</p></div>';
			}
		}
	}
	if ( isset( $_POST['abh_fb_sync_comments'] ) && check_admin_referer( 'abh_fb_settings' ) ) {
		$out = abh_fb_sync_existing_movie_comments();
		$ins = 0;
		$upd = 0;
		$del = 0;
		$err = 0;
		foreach ( (array) $out as $row ) {
			$ins += isset( $row['inserted'] ) ? (int) $row['inserted'] : 0;
			$upd += isset( $row['updated'] ) ? (int) $row['updated'] : 0;
			$del += isset( $row['deleted'] ) ? (int) $row['deleted'] : 0;
			if ( isset( $row['status'] ) && $row['status'] === 'error' ) {
				$err++;
			}
		}
		echo '<div class="updated"><p>Comment sync: ' . esc_html( (string) count( (array) $out ) ) . ' linked movies, inserted ' . esc_html( (string) $ins ) . ', updated ' . esc_html( (string) $upd ) . ', deleted ' . esc_html( (string) $del );
		if ( $err ) {
			echo ', errors ' . esc_html( (string) $err );
		}
		echo '.</p></div>';
	}
	$has_token = abh_fb_page_token() !== '';
	$unmatched = get_option( 'abh_fb_unmatched', array() );
	$last      = (int) get_option( 'abh_fb_last_sync', 0 );
	$last_comments = (int) get_option( 'abh_fb_last_comment_sync', 0 );
	echo '<div class="wrap"><h1>Facebook Writeups</h1>';
	echo '<p>The site is the source of truth. Compose a writeup on the movie page, then post to the Facebook Page when ready. Writeup import from Facebook is <strong>manual only</strong> (backup below) — it no longer runs on a schedule. Public comments on posts we already published still sync hourly onto the matching movie page.</p>';
	echo '<p><a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=movie&page=abh-compose-writeup' ) ) . '">Compose</a></p>';
	echo '<form method="post">';
	wp_nonce_field( 'abh_fb_settings' );
	echo '<table class="form-table"><tr><th><label for="abh_fb_page_id">Facebook Page ID</label></th><td>';
	echo '<input class="regular-text" id="abh_fb_page_id" name="abh_fb_page_id" value="' . esc_attr( abh_fb_page_id() ) . '" /></td></tr>';
	echo '<tr><th><label for="abh_fb_page_token">Page Access Token</label></th><td>';
	echo '<input class="regular-text" type="password" id="abh_fb_page_token" name="abh_fb_page_token" value="" autocomplete="off" placeholder="' . ( $has_token ? 'Token saved — paste to replace' : 'Paste Page token' ) . '" />';
	echo '<p class="description">Graph API Explorer: Page token with <code>pages_read_engagement</code> and <code>pages_read_user_content</code> (comments), plus <code>pages_manage_posts</code> and <code>pages_manage_engagement</code> to publish the Page post and first comment. Add <code>read_insights</code> for Views and Viewers on Movies → Facebook. Not the Facebook Login app token used for Sign In.</p>';
	if ( $has_token && function_exists( 'abh_fb_token_missing_publish_scopes' ) ) {
		$missing = abh_fb_token_missing_publish_scopes();
		if ( $missing ) {
			$bits = array();
			foreach ( $missing as $perm ) {
				$bits[] = '<code>' . esc_html( $perm ) . '</code>';
			}
			echo '<p style="color:#b32d2e">This token cannot publish yet. Missing: ' . implode( ', ', $bits ) . '. In Graph API Explorer, add those permissions, switch the token type to the Page (not User), then paste the new token here.</p>';
		} else {
			echo '<p style="color:#1e7e34">Token can publish to the Page.</p>';
		}
		if ( function_exists( 'abh_fb_token_expiry_lines' ) ) {
			foreach ( abh_fb_token_expiry_lines() as $row ) {
				$bad = ( isset( $row[0] ) && $row[0] === 'bad' );
				$txt = isset( $row[1] ) ? (string) $row[1] : '';
				if ( $txt === '' ) {
					continue;
				}
				echo '<p style="color:' . ( $bad ? '#b32d2e' : '#1e7e34' ) . '">' . esc_html( $txt ) . '</p>';
			}
		}
	}
	echo '</td></tr>';
	echo '<tr><th><label for="abh_fb_staff_user_id">Staff WordPress User</label></th><td>';
	wp_dropdown_users(
		array(
			'name'              => 'abh_fb_staff_user_id',
			'id'                => 'abh_fb_staff_user_id',
			'selected'          => abh_fb_staff_user_id(),
			'show_option_none'  => '— none —',
			'option_none_value' => '0',
			'who'               => '',
			'role__in'          => array( 'administrator', 'editor', 'author' ),
		)
	);
	echo '<p class="description">Comments from the Facebook Page (or author name “Anywhere But Hollywood”) are attributed to this user so the name links to their account.</p></td></tr>';
	$env_name = function_exists( 'abh_environment_name' ) ? abh_environment_name() : 'this environment';
	$allow_out = function_exists( 'abh_fb_outbound_allowed' ) ? abh_fb_outbound_allowed() : ( $env_name === 'live' );
	echo '<tr><th>Post to Facebook</th><td>';
	if ( $env_name !== 'live' ) {
		echo '<p>This environment is <strong>' . esc_html( $env_name ) . '</strong>. Posting to the Facebook Page is only allowed on live. Comment sync is not affected.</p>';
	} else {
		echo '<label><input type="checkbox" name="abh_fb_allow_outbound" value="1" ' . checked( $allow_out, true, false ) . ' /> Allow posting from this site</label>';
		echo '<p class="description">Posting stays off if this database is copied to local or staging. Comment sync is not affected.</p>';
	}
	if ( $allow_out ) {
		echo '<p style="color:#b32d2e">Outbound posts from this environment will go to the live Facebook Page.</p>';
	} else {
		echo '<p style="color:#1e7e34">Outbound Facebook posts are blocked here.</p>';
	}
	echo '</td></tr></table>';
	submit_button( 'Save', 'primary', 'abh_fb_save', false );
	echo '</form>';
	echo '<h2>Comments</h2>';
	echo '<p class="description">Hourly job copies public comments from linked Page posts onto the matching movie page. Run it now if you do not want to wait.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'abh_fb_settings' );
	submit_button( 'Sync comments now', 'secondary', 'abh_fb_sync_comments', false );
	echo '</form>';
	if ( $last_comments ) {
		echo '<p>Last comment sync: ' . esc_html( wp_date( 'Y-m-d H:i', $last_comments ) ) . '</p>';
	}
	echo '<h2>Manual Import (Backup)</h2>';
	echo '<p class="description">Use these only if something was posted on Facebook first and needs to be copied onto the site. Saving settings will not run these.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'abh_fb_settings' );
	submit_button( 'Sync recent Page posts', 'secondary', 'abh_fb_sync', false );
	echo ' ';
	submit_button( 'Import since April 2026', 'secondary', 'abh_fb_import', false );
	echo ' ';
	submit_button( 'Import disc notes from comments', 'secondary', 'abh_fb_discs', false );
	echo '</form>';
	if ( $last ) {
		echo '<p>Last manual writeup import: ' . esc_html( wp_date( 'Y-m-d H:i', $last ) ) . '</p>';
	}
	if ( is_array( $unmatched ) && $unmatched ) {
		echo '<h2>Unmatched Posts</h2><p>TMDB did not find the film, or the post did not include a title and year.</p><ul>';
		foreach ( $unmatched as $row ) {
			$label = isset( $row['title'] ) ? $row['title'] . ' (' . $row['year'] . ')' : $row['reason'];
			echo '<li>' . esc_html( $label );
			if ( ! empty( $row['excerpt'] ) ) {
				echo ' — ' . esc_html( $row['excerpt'] );
			}
			echo '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh fb-sync',
		function () {
			$out = abh_fb_sync_posts();
			if ( is_wp_error( $out ) ) {
				WP_CLI::error( $out->get_error_message() );
			}
			$comments = abh_fb_summarize_comment_sync( $out );
			if ( $comments['errors'] ) {
				WP_CLI::warning( 'Comment sync: ' . implode( ' ', $comments['errors'] ) );
			}
			WP_CLI::success( 'Processed ' . count( $out ) . ' posts. Comments inserted ' . $comments['inserted'] . ', updated ' . $comments['updated'] . '.' );
		}
	);
	WP_CLI::add_command(
		'abh sync-fb-comments',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$out   = abh_fb_sync_existing_movie_comments( $movie );
			$ins   = 0;
			$upd   = 0;
			$del   = 0;
			$err   = 0;
			foreach ( $out as $id => $row ) {
				$status = isset( $row['status'] ) ? $row['status'] : '';
				$name   = get_post_meta( (int) $id, 'cf_movie_name', true );
				$label  = $name !== '' ? $name : ( 'movie ' . $id );
				$ins   += isset( $row['inserted'] ) ? (int) $row['inserted'] : 0;
				$upd   += isset( $row['updated'] ) ? (int) $row['updated'] : 0;
				$del   += isset( $row['deleted'] ) ? (int) $row['deleted'] : 0;
				if ( $status === 'error' ) {
					$err++;
					WP_CLI::warning( $label . ' (' . $id . '): ' . ( isset( $row['error'] ) ? $row['error'] : 'Facebook comment error' ) );
				} elseif ( $status === 'ok' && ( ! empty( $row['inserted'] ) || ! empty( $row['updated'] ) || ! empty( $row['deleted'] ) ) ) {
					WP_CLI::log( $label . ' (' . $id . '): inserted ' . (int) $row['inserted'] . ', updated ' . (int) $row['updated'] . ', deleted ' . (int) $row['deleted'] );
				}
			}
			WP_CLI::success( 'Movies ' . count( $out ) . ', inserted ' . $ins . ', updated ' . $upd . ', deleted ' . $del . ', errors ' . $err . '.' );
		}
	);
	WP_CLI::add_command(
		'abh repair-fb-images',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$out   = abh_fb_repair_missing_images( $movie );
			$ok    = 0;
			$fix   = 0;
			$fail  = 0;
			foreach ( $out as $id => $row ) {
				$status = isset( $row['status'] ) ? $row['status'] : '';
				$reason = isset( $row['reason'] ) ? $row['reason'] : $status;
				$name   = get_post_meta( (int) $id, 'cf_movie_name', true );
				$label  = $name !== '' ? $name : ( 'movie ' . $id );
				if ( $status === 'repaired' ) {
					$fix++;
					WP_CLI::log( 'repaired: ' . $label . ' (' . $id . ')' );
				} elseif ( $status === 'fail' ) {
					$fail++;
					WP_CLI::warning( $label . ' (' . $id . '): ' . $reason );
				} elseif ( $status === 'skip' && $reason === 'no source urls' ) {
					$fail++;
					WP_CLI::warning( $label . ' (' . $id . '): ' . $reason );
				} else {
					$ok++;
				}
			}
			WP_CLI::success( 'Checked ' . count( $out ) . ', repaired ' . $fix . ', already ok ' . $ok . ', failed ' . $fail . '.' );
		}
	);
	WP_CLI::add_command(
		'abh import-discs',
		function () {
			$out = abh_fb_import_physical_comments();
			if ( is_wp_error( $out ) ) {
				WP_CLI::error( $out->get_error_message() );
			}
			WP_CLI::success( 'Movies ' . $out['posts'] . ', notes ' . $out['notes'] . ', editions ' . $out['added'] . '.' );
		}
	);
	WP_CLI::add_command(
		'abh collapse-editions',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			if ( $movie > 0 ) {
				$trashed = abh_collapse_edition_duplicates( $movie );
				WP_CLI::success( 'Trashed ' . count( $trashed ) . ' duplicate edition(s) on movie ' . $movie . '.' );
				return;
			}
			$out = abh_collapse_all_edition_duplicates();
			$n   = 0;
			foreach ( $out as $id => $ids ) {
				$n += count( $ids );
				$name  = get_post_meta( (int) $id, 'cf_movie_name', true );
				$label = $name !== '' ? $name : ( 'movie ' . $id );
				WP_CLI::log( $label . ' (' . $id . '): trashed ' . count( $ids ) );
			}
			WP_CLI::success( 'Trashed ' . $n . ' duplicate edition(s) across ' . count( $out ) . ' movie(s).' );
		}
	);
	WP_CLI::add_command(
		'abh import-writeups',
		function ( $args, $assoc ) {
			$csv   = isset( $assoc['csv'] ) ? (string) $assoc['csv'] : '';
			$since = isset( $assoc['since'] ) ? (string) $assoc['since'] : '2026-04-01';
			$out   = abh_fb_import_history( $csv, $since );
			if ( is_wp_error( $out ) ) {
				WP_CLI::error( $out->get_error_message() );
			}
			$ok = 0;
			$cr = 0;
			$un = 0;
			foreach ( $out as $row ) {
				if ( ! empty( $row['status'] ) && $row['status'] === 'ok' ) {
					$ok++;
				}
				if ( ! empty( $row['created'] ) ) {
					$cr++;
				}
				if ( ! empty( $row['status'] ) && $row['status'] === 'unmatched' ) {
					$un++;
					$label = isset( $row['title'] ) ? $row['title'] . ' (' . $row['year'] . ')' : $row['reason'];
					WP_CLI::log( 'unmatched: ' . $label );
				}
			}
			$comments = abh_fb_summarize_comment_sync( $out );
			if ( $comments['errors'] ) {
				WP_CLI::warning( 'Comment sync: ' . implode( ' ', $comments['errors'] ) );
			}
			WP_CLI::success( 'Posts ' . count( $out ) . ', applied ' . $ok . ', created ' . $cr . ', unmatched ' . $un . '. Comments inserted ' . $comments['inserted'] . ', updated ' . $comments['updated'] . '.' );
		}
	);
}
