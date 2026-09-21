<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Outbound Facebook Page publish (local writeup → Graph).
 * Requires a Page token with pages_manage_posts (in addition to read scopes).
 */

function abh_fb_graph_api_version() {
	return 'v19.0';
}

/**
 * POST to Graph API (form body).
 *
 * @param string               $path Path after version, e.g. "{page-id}/feed".
 * @param array<string,mixed>  $fields Form fields (access_token added if missing).
 * @return array|WP_Error Decoded JSON body.
 */
function abh_fb_graph_post( $path, $fields ) {
	$path   = ltrim( (string) $path, '/' );
	$token  = abh_fb_page_token();
	if ( $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token is not set.' );
	}
	if ( empty( $fields['access_token'] ) ) {
		$fields['access_token'] = $token;
	}
	$url = 'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/' . $path;
	$res = wp_remote_post(
		$url,
		array(
			'timeout' => 60,
			'body'    => $fields,
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 || ! is_array( $body ) ) {
		$msg = 'Facebook publish failed.';
		if ( isset( $body['error']['message'] ) ) {
			$msg = (string) $body['error']['message'];
		}
		$err = new WP_Error( 'abh_fb_api', $msg );
		if ( isset( $body['error']['code'] ) ) {
			$err->add_data( array( 'fb_code' => (int) $body['error']['code'] ) );
		}
		return $err;
	}
	return $body;
}

/**
 * Whether this site URL is reachable by Facebook's crawlers.
 */
function abh_fb_site_urls_are_public() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	$host = is_string( $host ) ? strtolower( $host ) : '';
	if ( $host === '' ) {
		return false;
	}
	if ( $host === 'localhost' || substr( $host, -6 ) === '.local' || substr( $host, -12 ) === '.localhost' ) {
		return false;
	}
	if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
		return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}
	return true;
}

/**
 * Absolute image URL Facebook can fetch, or empty if not usable.
 *
 * @param int $attachment_id Attachment ID.
 */
function abh_fb_public_attachment_url( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 || ! wp_attachment_is_image( $attachment_id ) ) {
		return '';
	}
	$url = wp_get_attachment_image_url( $attachment_id, 'full' );
	if ( ! is_string( $url ) || $url === '' ) {
		return '';
	}
	if ( strpos( $url, 'http://' ) !== 0 && strpos( $url, 'https://' ) !== 0 ) {
		return '';
	}
	$host = wp_parse_url( $url, PHP_URL_HOST );
	$host = is_string( $host ) ? strtolower( $host ) : '';
	if ( $host === '' || $host === 'localhost' || substr( $host, -6 ) === '.local' ) {
		return '';
	}
	return esc_url_raw( $url );
}

/**
 * Build the Page post message: TITLE (YEAR) + writeup + optional site link.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_format_outbound_message( $movie_id ) {
	$movie_id = (int) $movie_id;
	$title    = trim( (string) get_post_meta( $movie_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = get_the_title( $movie_id );
	}
	$year = trim( (string) get_post_meta( $movie_id, 'cf_release_year', true ) );
	if ( $year === '' ) {
		$rd = trim( (string) get_post_meta( $movie_id, 'cf_release_date', true ) );
		if ( preg_match( '/^(\d{4})/', $rd, $m ) ) {
			$year = $m[1];
		}
	}
	$writeup = trim( (string) get_post_meta( $movie_id, 'abh_editorial', true ) );
	if ( $writeup !== '' && function_exists( 'abh_fb_clean_writeup' ) ) {
		$writeup = abh_fb_clean_writeup( $writeup );
	}

	$parts = array();
	if ( $title !== '' && $year !== '' ) {
		$parts[] = $title . ' (' . $year . ')';
	} elseif ( $title !== '' ) {
		$parts[] = $title;
	}
	if ( $writeup !== '' ) {
		$parts[] = $writeup;
	}
	$permalink = get_permalink( $movie_id );
	if ( is_string( $permalink ) && $permalink !== '' && abh_fb_site_urls_are_public() ) {
		$parts[] = $permalink;
	}
	return trim( implode( "\n\n", $parts ) );
}

/**
 * Upload an unpublished photo to the Page (for multi-image posts).
 *
 * @param string $image_url Public https URL.
 * @return string|WP_Error Photo fbid.
 */
function abh_fb_upload_unpublished_photo( $image_url ) {
	$page = abh_fb_page_id();
	if ( $page === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page ID is not set.' );
	}
	$body = abh_fb_graph_post(
		rawurlencode( $page ) . '/photos',
		array(
			'url'       => $image_url,
			'published' => 'false',
		)
	);
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$id = isset( $body['id'] ) ? (string) $body['id'] : '';
	if ( $id === '' ) {
		return new WP_Error( 'abh_fb_photo', 'Facebook did not return a photo id.' );
	}
	return $id;
}

/**
 * Push a movie writeup to the Facebook Page. Local content stays source of truth.
 *
 * @param int   $movie_id Movie post ID.
 * @param array $args {
 *   @type bool $force Re-post even if abh_fb_post_id is already set.
 * }
 * @return array|WP_Error { id, permalink_url, photo_count, skipped? }
 */
function abh_fb_push_movie_writeup( $movie_id, $args = array() ) {
	$movie_id = (int) $movie_id;
	$args     = wp_parse_args( $args, array( 'force' => false ) );
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}

	$page  = abh_fb_page_id();
	$token = abh_fb_page_token();
	if ( $page === '' || $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page ID and Page access token are not set (Settings → Facebook writeups).' );
	}

	$existing = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $existing !== '' && empty( $args['force'] ) ) {
		return array(
			'id'            => $existing,
			'permalink_url' => (string) get_post_meta( $movie_id, 'abh_fb_post_url', true ),
			'photo_count'   => 0,
			'skipped'       => true,
			'reason'        => 'already_linked',
		);
	}

	$message = abh_fb_format_outbound_message( $movie_id );
	if ( $message === '' ) {
		return new WP_Error( 'abh_fb_empty', 'Nothing to post — add a title and writeup first.' );
	}

	$image_ids = get_post_meta( $movie_id, 'abh_fb_image_ids', true );
	$urls      = array();
	if ( is_array( $image_ids ) ) {
		foreach ( $image_ids as $aid ) {
			$url = abh_fb_public_attachment_url( (int) $aid );
			if ( $url !== '' ) {
				$urls[] = $url;
			}
		}
	}

	$photo_warning = '';
	if ( $image_ids && ! $urls && ! abh_fb_site_urls_are_public() ) {
		$photo_warning = 'Photos were skipped because this site URL is not public (Facebook cannot fetch local/DevKinsta images). Text-only post sent.';
	} elseif ( $image_ids && ! $urls ) {
		$photo_warning = 'Photos were skipped — no public image URLs available.';
	}

	$fb_id   = '';
	$fb_url  = '';
	$n_photo = 0;

	if ( count( $urls ) === 0 ) {
		$body = abh_fb_graph_post(
			rawurlencode( $page ) . '/feed',
			array( 'message' => $message )
		);
		if ( is_wp_error( $body ) ) {
			update_post_meta( $movie_id, 'abh_fb_push_error', $body->get_error_message() );
			update_post_meta( $movie_id, 'abh_fb_push_at', time() );
			return $body;
		}
		$fb_id = isset( $body['id'] ) ? (string) $body['id'] : '';
	} elseif ( count( $urls ) === 1 ) {
		$body = abh_fb_graph_post(
			rawurlencode( $page ) . '/photos',
			array(
				'url'     => $urls[0],
				'caption' => $message,
			)
		);
		if ( is_wp_error( $body ) ) {
			update_post_meta( $movie_id, 'abh_fb_push_error', $body->get_error_message() );
			update_post_meta( $movie_id, 'abh_fb_push_at', time() );
			return $body;
		}
		$fb_id   = isset( $body['post_id'] ) ? (string) $body['post_id'] : ( isset( $body['id'] ) ? (string) $body['id'] : '' );
		$n_photo = 1;
	} else {
		$media = array();
		foreach ( $urls as $url ) {
			$pid = abh_fb_upload_unpublished_photo( $url );
			if ( is_wp_error( $pid ) ) {
				update_post_meta( $movie_id, 'abh_fb_push_error', $pid->get_error_message() );
				update_post_meta( $movie_id, 'abh_fb_push_at', time() );
				return $pid;
			}
			$media[] = wp_json_encode( array( 'media_fbid' => $pid ) );
			$n_photo++;
		}
		$fields = array( 'message' => $message );
		foreach ( $media as $i => $json ) {
			$fields[ 'attached_media[' . $i . ']' ] = $json;
		}
		$body = abh_fb_graph_post( rawurlencode( $page ) . '/feed', $fields );
		if ( is_wp_error( $body ) ) {
			update_post_meta( $movie_id, 'abh_fb_push_error', $body->get_error_message() );
			update_post_meta( $movie_id, 'abh_fb_push_at', time() );
			return $body;
		}
		$fb_id = isset( $body['id'] ) ? (string) $body['id'] : '';
	}

	if ( $fb_id === '' ) {
		$err = new WP_Error( 'abh_fb_id', 'Facebook did not return a post id.' );
		update_post_meta( $movie_id, 'abh_fb_push_error', $err->get_error_message() );
		return $err;
	}

	// Resolve permalink when possible.
	$single = function_exists( 'abh_fb_fetch_single_post' ) ? abh_fb_fetch_single_post( $fb_id ) : null;
	if ( is_array( $single ) && ! empty( $single['permalink_url'] ) ) {
		$fb_url = esc_url_raw( (string) $single['permalink_url'] );
	}

	update_post_meta( $movie_id, 'abh_fb_post_id', $fb_id );
	if ( $fb_url !== '' ) {
		update_post_meta( $movie_id, 'abh_fb_post_url', $fb_url );
	}
	if ( ! get_post_meta( $movie_id, 'abh_fb_post_time', true ) ) {
		update_post_meta( $movie_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO' ) );
	}
	delete_post_meta( $movie_id, 'abh_fb_push_error' );
	update_post_meta( $movie_id, 'abh_fb_push_at', time() );
	update_post_meta( $movie_id, 'abh_editorial_manual', '1' );

	$out = array(
		'id'            => $fb_id,
		'permalink_url' => $fb_url,
		'photo_count'   => $n_photo,
		'skipped'       => false,
	);
	if ( $photo_warning !== '' ) {
		$out['warning'] = $photo_warning;
	}
	return $out;
}

/**
 * Whether outbound FB publish is configured (credentials present).
 */
function abh_fb_can_push() {
	return abh_fb_page_id() !== '' && abh_fb_page_token() !== '';
}
