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
function abh_fb_outbound_default() {
	return function_exists( 'abh_environment_name' ) && abh_environment_name() === 'live';
}

function abh_fb_outbound_allowed() {
	if ( function_exists( 'abh_environment_name' ) && abh_environment_name() !== 'live' ) {
		return false;
	}
	$host = function_exists( 'abh_site_host' ) ? abh_site_host() : '';
	$for  = (string) get_option( 'abh_fb_allow_outbound_for', '' );
	if ( $host === '' || $for !== $host ) {
		return abh_fb_outbound_default();
	}
	return (string) get_option( 'abh_fb_allow_outbound', '' ) === '1';
}

function abh_fb_outbound_disabled_message() {
	$env = function_exists( 'abh_environment_name' ) ? abh_environment_name() : 'this environment';
	return 'Facebook posting is turned off on ' . $env . '. Enable it under Settings → Facebook writeups if you intend to post from here.';
}

function abh_fb_has_credentials() {
	return function_exists( 'abh_fb_page_id' ) && abh_fb_page_id() !== '' && abh_fb_page_token() !== '';
}

function abh_fb_graph_post( $path, $fields ) {
	if ( ! abh_fb_outbound_allowed() ) {
		return new WP_Error( 'abh_fb_disabled', abh_fb_outbound_disabled_message() );
	}
	$path   = ltrim( (string) $path, '/' );
	$token  = abh_fb_page_token();
	if ( $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token is not set.' );
	}
	if ( empty( $fields['access_token'] ) ) {
		$fields['access_token'] = $token;
	}
	$url  = 'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/' . $path;
	$body = $fields;
	$args = array(
		'timeout' => 60,
	);
	// Facebook only keeps the first photo when attached_media[0] is percent-encoded.
	$has_media = false;
	foreach ( $fields as $key => $value ) {
		if ( is_string( $key ) && preg_match( '/^attached_media\\[\\d+\\]$/', $key ) ) {
			$has_media = true;
			break;
		}
	}
	if ( $has_media ) {
		$args['timeout'] = 120;
		$pairs = array();
		foreach ( $fields as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				$value = wp_json_encode( $value );
			}
			$key   = (string) $key;
			$value = (string) $value;
			if ( preg_match( '/^attached_media\\[\\d+\\]$/', $key ) ) {
				$pairs[] = $key . '=' . rawurlencode( $value );
			} else {
				$pairs[] = rawurlencode( $key ) . '=' . rawurlencode( $value );
			}
		}
		$body = implode( '&', $pairs );
		$args['headers'] = array( 'Content-Type' => 'application/x-www-form-urlencoded' );
	}
	$args['body'] = $body;
	$res          = wp_remote_post( $url, $args );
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
 * DELETE a Graph object (Page post or comment).
 *
 * @param string $path Path after version, e.g. "{post-id}".
 * @return array|WP_Error Decoded JSON body.
 */
function abh_fb_graph_delete( $path ) {
	if ( ! abh_fb_outbound_allowed() ) {
		return new WP_Error( 'abh_fb_disabled', abh_fb_outbound_disabled_message() );
	}
	$path  = ltrim( (string) $path, '/' );
	$token = abh_fb_page_token();
	if ( $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token is not set.' );
	}
	if ( $path === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook object id is missing.' );
	}
	$url = add_query_arg(
		array(
			'access_token' => $token,
		),
		'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/' . $path
	);
	$res = wp_remote_request(
		$url,
		array(
			'method'  => 'DELETE',
			'timeout' => 25,
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 || ! is_array( $body ) ) {
		$msg = 'Facebook delete failed.';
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
 * Whether a Graph error means the object is already gone.
 *
 * @param WP_Error $err Graph error.
 * @return bool
 */
function abh_fb_graph_error_is_missing( $err ) {
	if ( ! is_wp_error( $err ) ) {
		return false;
	}
	$data = $err->get_error_data();
	$code = ( is_array( $data ) && isset( $data['fb_code'] ) ) ? (int) $data['fb_code'] : 0;
	if ( in_array( $code, array( 100, 803 ), true ) ) {
		return true;
	}
	return (bool) preg_match( '/does not exist|unsupported (get|delete) request|has been deleted/i', $err->get_error_message() );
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
 * Whether the movie has viewing-options text worth posting as a Facebook comment.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_has_viewing_notes( $movie_id ) {
	if ( function_exists( 'abh_physical_comment_notes' ) ) {
		$notes = abh_physical_comment_notes( (int) $movie_id );
	} else {
		$notes = get_post_meta( (int) $movie_id, 'abh_fb_physical_notes', true );
	}
	return abh_fb_normalize_comment_notes( $notes ) !== '';
}

/**
 * Whether to post the standard first comment on the Facebook Page post.
 * Default on.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_want_first_comment( $movie_id ) {
	return get_post_meta( (int) $movie_id, 'abh_fb_footer_viewing_options', true ) !== '0';
}

/**
 * @param int $movie_id Movie post ID.
 */
function abh_fb_want_viewing_footer( $movie_id ) {
	return abh_fb_want_first_comment( $movie_id );
}

/**
 * Persist the first-comment checkbox.
 *
 * @param int  $movie_id Movie post ID.
 * @param bool $footer   Post the first comment.
 */
function abh_fb_save_footer_flag( $movie_id, $footer ) {
	$movie_id = (int) $movie_id;
	delete_post_meta( $movie_id, 'abh_fb_post_first_comment' );
	update_post_meta( $movie_id, 'abh_fb_footer_viewing_options', $footer ? '1' : '0' );
}

/**
 * Custom first-comment body, or empty to use the default.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_first_comment_override( $movie_id ) {
	return trim( (string) get_post_meta( (int) $movie_id, 'abh_fb_first_comment', true ) );
}

/**
 * @param int    $movie_id Movie post ID.
 * @param string $text     Override text. Empty clears it.
 */
function abh_fb_save_first_comment( $movie_id, $text ) {
	$movie_id = (int) $movie_id;
	$text     = sanitize_textarea_field( (string) $text );
	if ( $text === '' ) {
		delete_post_meta( $movie_id, 'abh_fb_first_comment' );
		return;
	}
	update_post_meta( $movie_id, 'abh_fb_first_comment', $text );
}

/**
 * Whether the first comment should include the movie page URL. Default on.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_want_first_comment_link( $movie_id ) {
	return get_post_meta( (int) $movie_id, 'abh_fb_first_comment_link', true ) !== '0';
}

/**
 * @param int  $movie_id Movie post ID.
 * @param bool $want     Include the site link.
 */
function abh_fb_save_first_comment_link( $movie_id, $want ) {
	update_post_meta( (int) $movie_id, 'abh_fb_first_comment_link', $want ? '1' : '0' );
}

/**
 * Build the Page post message from the local writeup.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_format_outbound_message( $movie_id ) {
	$movie_id = (int) $movie_id;
	$writeup  = trim( (string) get_post_meta( $movie_id, 'abh_editorial', true ) );
	if ( $writeup !== '' && function_exists( 'abh_fb_clean_writeup' ) ) {
		$writeup = abh_fb_clean_writeup( $writeup );
	}
	if ( $writeup === '' ) {
		return '';
	}

	return $writeup . "\n\n" . abh_fb_outbound_footer_text( $movie_id );
}

/**
 * Short label for Facebook copy: Title (Year).
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_movie_label( $movie_id ) {
	$movie_id = (int) $movie_id;
	$title    = trim( (string) get_post_meta( $movie_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = get_the_title( $movie_id );
	}
	$title = trim( (string) $title );
	$year  = trim( (string) get_post_meta( $movie_id, 'cf_release_year', true ) );
	if ( $year === '' ) {
		$rd = trim( (string) get_post_meta( $movie_id, 'cf_release_date', true ) );
		if ( preg_match( '/^(\d{4})/', $rd, $m ) ) {
			$year = $m[1];
		}
	}
	if ( $title !== '' && preg_match( '/^\d{4}$/', $year ) ) {
		return $title . ' (' . $year . ')';
	}
	return $title;
}

/**
 * Whether this movie has a usable TMDB trailer URL.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_movie_has_trailer( $movie_id ) {
	$url = (string) get_post_meta( (int) $movie_id, 'cf_trailer_url', true );
	if ( $url === '' ) {
		return false;
	}
	return ! function_exists( 'wp_http_validate_url' ) || (bool) wp_http_validate_url( $url );
}

/**
 * One-line watch offer for Facebook copy.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_watch_offer_line( $movie_id = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 && abh_fb_movie_has_trailer( $movie_id ) ) {
		return 'Trailer, viewing options, and personal watchlist';
	}
	return 'Viewing options and personal watchlist';
}

/**
 * Footer on Facebook Page posts. No site URL — that stays in the first comment.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_outbound_footer_text( $movie_id = 0 ) {
	return "--\n" . abh_fb_watch_offer_line( $movie_id ) . ' — first comment.';
}

/**
 * Public Facebook URL for a Page comment.
 *
 * @param string $fb_comment_id Graph comment id.
 * @param string $fb_post_id    Graph post id.
 * @param string $fb_post_url   Public post permalink, if known.
 */
function abh_fb_first_comment_permalink( $fb_comment_id, $fb_post_id = '', $fb_post_url = '' ) {
	$fb_comment_id = (string) $fb_comment_id;
	$fb_post_id    = (string) $fb_post_id;
	$fb_post_url   = (string) $fb_post_url;
	if ( $fb_comment_id === '' ) {
		return '';
	}
	$token = function_exists( 'abh_fb_page_token' ) ? abh_fb_page_token() : '';
	if ( $token !== '' && function_exists( 'abh_fb_graph_get' ) ) {
		$url  = add_query_arg(
			array(
				'fields'       => 'permalink_url',
				'access_token' => $token,
			),
			'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/' . rawurlencode( $fb_comment_id )
		);
		$body = abh_fb_graph_get( $url );
		if ( ! is_wp_error( $body ) && ! empty( $body['permalink_url'] ) ) {
			return esc_url_raw( (string) $body['permalink_url'] );
		}
	}
	$comment_part = $fb_comment_id;
	if ( strpos( $fb_comment_id, '_' ) !== false ) {
		$bits         = explode( '_', $fb_comment_id );
		$comment_part = (string) array_pop( $bits );
	}
	$base = $fb_post_url;
	if ( $base === '' && $fb_post_id !== '' ) {
		$base = 'https://www.facebook.com/' . rawurlencode( $fb_post_id );
	}
	if ( $base === '' || $comment_part === '' ) {
		return '';
	}
	return esc_url_raw( add_query_arg( 'comment_id', $comment_part, $base ) );
}

/**
 * Edit the Page post so the viewing-options line is followed by a comment URL.
 *
 * @param int    $movie_id      Movie post ID.
 * @param string $fb_comment_id Graph comment id.
 * @return array|WP_Error
 */
function abh_fb_add_first_comment_link_to_post( $movie_id, $fb_comment_id ) {
	$movie_id      = (int) $movie_id;
	$fb_comment_id = (string) $fb_comment_id;
	$fb_id         = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $movie_id < 1 || $fb_id === '' || $fb_comment_id === '' ) {
		return new WP_Error( 'abh_fb_comment_link', 'No Facebook post or comment to link.' );
	}
	$have = (string) get_post_meta( $movie_id, 'abh_fb_first_comment_url', true );
	if ( $have !== '' ) {
		return array(
			'url'     => $have,
			'skipped' => true,
		);
	}
	$link = abh_fb_first_comment_permalink(
		$fb_comment_id,
		$fb_id,
		(string) get_post_meta( $movie_id, 'abh_fb_post_url', true )
	);
	if ( $link === '' ) {
		return new WP_Error( 'abh_fb_comment_link', 'Could not build a Facebook comment link.' );
	}
	$message = abh_fb_format_outbound_message( $movie_id );
	if ( $message === '' ) {
		return new WP_Error( 'abh_fb_comment_link', 'Nothing to update on the Facebook post.' );
	}
	if ( stripos( $message, $link ) === false ) {
		$message .= "\n" . $link;
	}
	$body = abh_fb_graph_post( rawurlencode( $fb_id ), array( 'message' => $message ) );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	update_post_meta( $movie_id, 'abh_fb_first_comment_url', $link );
	return array(
		'url'     => $link,
		'skipped' => false,
	);
}

/**
 * Page post message with the first-comment link on the end.
 *
 * Pure: the caller hands over the copy that is on the post, so a repair edits
 * what is there instead of rewriting the post from the writeup. A link left by
 * an earlier comment is dropped first, so a repair cannot leave two behind.
 *
 * @param string $message Live Page post message.
 * @param string $link    Comment permalink to put on the post.
 * @param string $stale   Link stored for this movie that is being replaced.
 * @return string
 */
function abh_fb_first_comment_link_message( $message, $link, $stale = '' ) {
	$message = (string) $message;
	$link    = (string) $link;
	if ( $link === '' ) {
		return $message;
	}
	if ( stripos( $message, $link ) !== false ) {
		return $message;
	}
	$stale = (string) $stale;
	if ( $stale !== '' && $stale !== $link ) {
		$message = str_replace( $stale, '', $message );
	}
	// Any other link to a Facebook comment goes too: the post should carry one
	// link, to the comment underneath it.
	$message = preg_replace( '~^[ \t]*https?://(?:[a-z0-9-]+\.)*facebook\.com/[^\s]*[?&]comment_id=[^\s]*[ \t]*$~imu', '', $message );
	$message = rtrim( (string) $message );
	if ( $message === '' ) {
		return $link;
	}
	return $message . "\n" . $link;
}

/**
 * Whether a Facebook comment is still there.
 *
 * @param string $comment_id Graph comment id.
 */
function abh_fb_comment_still_exists( $comment_id ) {
	$comment_id = (string) $comment_id;
	$token      = function_exists( 'abh_fb_page_token' ) ? abh_fb_page_token() : '';
	if ( $comment_id === '' ) {
		return false;
	}
	if ( $token === '' || ! function_exists( 'abh_fb_graph_get' ) ) {
		return true;
	}
	$url  = add_query_arg(
		array(
			'fields'       => 'id',
			'access_token' => $token,
		),
		'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/' . rawurlencode( $comment_id )
	);
	$body = abh_fb_graph_get( $url );
	if ( is_wp_error( $body ) ) {
		// Only a "gone" answer counts; a refused read is not proof either way.
		return ! abh_fb_graph_error_is_missing( $body );
	}
	return is_array( $body ) && ! empty( $body['id'] );
}

/**
 * Graph comment id of the Page post's first comment.
 *
 * The stored id wins while Facebook still has that comment. Otherwise the
 * post's own comment list is read and the first one that reads as the
 * writeup's first comment is taken, so a post whose id was never saved can
 * still be repaired.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $fb_id    Graph Page post id.
 * @return string Empty when no comment can be identified.
 */
function abh_fb_find_post_first_comment( $movie_id, $fb_id ) {
	$movie_id = (int) $movie_id;
	$stored   = (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true );
	if ( $stored !== '' && abh_fb_comment_still_exists( $stored ) ) {
		return $stored;
	}
	$rows = function_exists( 'abh_fb_fetch_post_comments' )
		? abh_fb_fetch_post_comments( $fb_id, 25 )
		: new WP_Error( 'abh_fb_missing', 'The Facebook comment list is not available.' );
	if ( is_wp_error( $rows ) ) {
		return '';
	}
	foreach ( $rows as $row ) {
		$cid = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( $cid === '' ) {
			continue;
		}
		if ( function_exists( 'abh_fb_graph_comment_is_page_first' ) && abh_fb_graph_comment_is_page_first( $row, $movie_id ) ) {
			return $cid;
		}
	}
	return '';
}

/**
 * Record the comment and link a repair settled on.
 *
 * @param int    $movie_id   Movie post ID.
 * @param string $comment_id Graph comment id.
 * @param string $link       Comment permalink.
 */
function abh_fb_remember_first_comment_link( $movie_id, $comment_id, $link ) {
	$movie_id = (int) $movie_id;
	if ( $comment_id !== '' && $comment_id !== (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true ) ) {
		update_post_meta( $movie_id, 'abh_fb_physical_comment_id', $comment_id );
	}
	if ( $link !== '' && $link !== (string) get_post_meta( $movie_id, 'abh_fb_first_comment_url', true ) ) {
		update_post_meta( $movie_id, 'abh_fb_first_comment_url', $link );
	}
}

/**
 * Put the first comment's link back on an already-posted Page post.
 *
 * Facebook sometimes takes the comment but drops the edit that adds the
 * comment's URL to the post, and a post made before the link existed never had
 * one. This finds the comment again (stored id first, otherwise the post's own
 * comment list), builds the permalink, writes it onto the Page post, and reads
 * the post back to confirm it stayed.
 *
 * @param int   $movie_id Movie post ID.
 * @param array $args {
 *   @type bool $force Rewrite the post even when the link already reads back.
 * }
 * @return array|WP_Error {
 *   @type string $url        Comment permalink now on the post.
 *   @type string $comment_id Graph comment id the link points at.
 *   @type bool   $changed    Whether the Page post was edited.
 *   @type int    $attempts   How many edits it took.
 * }
 */
function abh_fb_repair_first_comment_link( $movie_id, $args = array() ) {
	$movie_id = (int) $movie_id;
	$args     = wp_parse_args( $args, array( 'force' => false ) );
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_fb_link_movie', 'Not a movie page.' );
	}
	$fb_id = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $fb_id === '' ) {
		return new WP_Error( 'abh_fb_link_nopost', 'This writeup is not linked to a Facebook Page post yet.' );
	}
	if ( ! abh_fb_outbound_allowed() ) {
		return new WP_Error( 'abh_fb_disabled', abh_fb_outbound_disabled_message() );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 120 );
	}
	$comment_id = abh_fb_find_post_first_comment( $movie_id, $fb_id );
	if ( $comment_id === '' ) {
		return new WP_Error( 'abh_fb_link_nocomment', 'No first comment found on the Facebook post. Post the first comment first.' );
	}
	$link = abh_fb_first_comment_permalink(
		$comment_id,
		$fb_id,
		(string) get_post_meta( $movie_id, 'abh_fb_post_url', true )
	);
	if ( $link === '' ) {
		return new WP_Error( 'abh_fb_link_nolink', 'Could not build a Facebook comment link.' );
	}

	$stored = (string) get_post_meta( $movie_id, 'abh_fb_first_comment_url', true );
	$single = function_exists( 'abh_fb_fetch_single_post' ) ? abh_fb_fetch_single_post( $fb_id ) : null;
	if ( ! is_array( $single ) || ! isset( $single['message'] ) ) {
		return new WP_Error( 'abh_fb_link_unreadable', 'Facebook did not return the Page post, so the first-comment link could not be checked. Try again in a minute.' );
	}
	$live = (string) $single['message'];
	if ( trim( $live ) === '' ) {
		return new WP_Error( 'abh_fb_link_empty', 'The Page post has no copy to add the first-comment link to.' );
	}

	$out = array(
		'url'        => $link,
		'comment_id' => $comment_id,
		'changed'    => false,
		'attempts'   => 0,
	);

	if ( empty( $args['force'] ) && stripos( $live, $link ) !== false ) {
		// Already on the post: only the bookkeeping needed writing.
		abh_fb_remember_first_comment_link( $movie_id, $comment_id, $link );
		return $out;
	}

	$want = abh_fb_first_comment_link_message( $live, $link, $stored );
	if ( $want === '' ) {
		return new WP_Error( 'abh_fb_link_empty', 'The Page post has no copy to add the first-comment link to.' );
	}
	$out['changed'] = true;

	$verified = false;
	do {
		$out['attempts']++;
		$body = abh_fb_graph_post( rawurlencode( $fb_id ), array( 'message' => $want ) );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$check = abh_fb_fetch_single_post( $fb_id );
		$now   = ( is_array( $check ) && isset( $check['message'] ) ) ? (string) $check['message'] : '';
		if ( $now !== '' && stripos( $now, $link ) !== false ) {
			$verified = true;
			break;
		}
	} while ( $out['attempts'] < 2 );

	if ( ! $verified ) {
		return new WP_Error( 'abh_fb_link_unverified', 'Facebook did not keep the first-comment link on the Page post. Try again in a minute.' );
	}
	abh_fb_remember_first_comment_link( $movie_id, $comment_id, $link );
	return $out;
}

/**
 * Image MIME types Facebook's photo upload accepts.
 *
 * @return string[]
 */
function abh_fb_accepted_image_mimes() {
	return array( 'image/jpeg', 'image/png', 'image/gif' );
}

/**
 * MIME from the file on disk, falling back to the attachment post.
 *
 * @param int $attachment_id Attachment ID.
 * @return string
 */
function abh_fb_attachment_mime( $attachment_id ) {
	$path = get_attached_file( $attachment_id );
	if ( is_string( $path ) && $path !== '' ) {
		$check = wp_check_filetype( $path );
		if ( ! empty( $check['type'] ) ) {
			return (string) $check['type'];
		}
	}
	return (string) get_post_mime_type( $attachment_id );
}

/**
 * Write a JPEG next to $path and return the editor save array, or a WP_Error.
 *
 * @param string $path Source file.
 * @return array|WP_Error
 */
function abh_fb_save_jpeg_copy( $path ) {
	if ( ! function_exists( 'wp_get_image_editor' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$editor = wp_get_image_editor( $path );
	if ( is_wp_error( $editor ) ) {
		return $editor;
	}
	$editor->set_quality( 85 );
	abh_fb_fit_image_editor( $editor );
	$dir  = pathinfo( $path, PATHINFO_DIRNAME );
	$base = pathinfo( $path, PATHINFO_FILENAME );
	$dest = trailingslashit( $dir ) . wp_unique_filename( $dir, $base . '.jpg' );
	return $editor->save( $dest, 'image/jpeg' );
}

/**
 * Point an attachment at a newly saved JPEG and drop the old file.
 *
 * @param int   $attachment_id Attachment ID.
 * @param array $saved         wp_image_editor::save() return.
 * @return int
 */
function abh_fb_replace_attachment_with_jpeg( $attachment_id, $saved ) {
	$old_path = get_attached_file( $attachment_id );
	$old_meta = wp_get_attachment_metadata( $attachment_id );
	$mime = ! empty( $saved['mime-type'] ) ? (string) $saved['mime-type'] : 'image/jpeg';
	update_attached_file( $attachment_id, $saved['path'] );
	wp_update_post(
		array(
			'ID'             => $attachment_id,
			'post_mime_type' => $mime,
		)
	);
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$meta = wp_generate_attachment_metadata( $attachment_id, $saved['path'] );
	if ( is_array( $meta ) ) {
		wp_update_attachment_metadata( $attachment_id, $meta );
	}
	if ( is_string( $old_path ) && $old_path !== '' && $old_path !== $saved['path'] && file_exists( $old_path ) ) {
		wp_delete_file( $old_path );
	}
	if ( is_array( $old_meta ) && ! empty( $old_meta['sizes'] ) && is_string( $old_path ) && $old_path !== '' ) {
		$dir = trailingslashit( dirname( $old_path ) );
		foreach ( $old_meta['sizes'] as $size ) {
			if ( empty( $size['file'] ) ) {
				continue;
			}
			$p = $dir . $size['file'];
			if ( is_file( $p ) ) {
				wp_delete_file( $p );
			}
		}
	}
	return $attachment_id;
}

/**
 * Store a Facebook-safe file. Converts WebP/AVIF/HEIC/etc to JPEG.
 *
 * Movie-owned attachments are converted in place. Library images attached
 * to something else are copied so a blog WebP is not rewritten.
 *
 * @param int $attachment_id Attachment ID.
 * @param int $movie_id      Movie the gallery belongs to, if known.
 * @return int Safe attachment ID, or 0 if it cannot be stored.
 */
function abh_fb_ensure_accepted_attachment( $attachment_id, $movie_id = 0 ) {
	$attachment_id = (int) $attachment_id;
	$movie_id      = (int) $movie_id;
	if ( $attachment_id < 1 || ! wp_attachment_is_image( $attachment_id ) ) {
		return 0;
	}
	$mime = abh_fb_attachment_mime( $attachment_id );
	if ( in_array( $mime, abh_fb_accepted_image_mimes(), true ) ) {
		return $attachment_id;
	}
	$path = get_attached_file( $attachment_id );
	if ( ! is_string( $path ) || $path === '' || ! is_readable( $path ) ) {
		return 0;
	}
	$saved = abh_fb_save_jpeg_copy( $path );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_readable( $saved['path'] ) ) {
		return 0;
	}
	$parent      = (int) wp_get_post_parent_id( $attachment_id );
	$parent_type = $parent > 0 ? get_post_type( $parent ) : '';
	$owned       = $parent_type === 'movie' && ( $movie_id < 1 || $parent === $movie_id );
	if ( $owned ) {
		$id = abh_fb_replace_attachment_with_jpeg( $attachment_id, $saved );
		update_post_meta( $id, '_abh_writeup_import', '1' );
		return $id;
	}
	$dest_parent = $movie_id > 0 ? $movie_id : $parent;
	$title       = get_the_title( $attachment_id );
	$new         = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_parent'    => $dest_parent,
			'post_title'     => $title !== '' ? $title : wp_basename( $saved['path'] ),
			'post_status'    => 'inherit',
			'post_content'   => '',
		),
		$saved['path'],
		$dest_parent
	);
	if ( is_wp_error( $new ) || (int) $new < 1 ) {
		wp_delete_file( $saved['path'] );
		return 0;
	}
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$meta = wp_generate_attachment_metadata( (int) $new, $saved['path'] );
	if ( is_array( $meta ) ) {
		wp_update_attachment_metadata( (int) $new, $meta );
	}
	update_post_meta( (int) $new, '_abh_writeup_import', '1' );
	return (int) $new;
}

/**
 * Keep gallery IDs that Facebook can upload, converting the rest to JPEG.
 *
 * @param int[] $ids
 * @param int   $movie_id
 * @return int[]
 */
function abh_fb_sanitize_gallery_ids( $ids, $movie_id = 0 ) {
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = abh_fb_prepare_imported_attachment( (int) $id, (int) $movie_id );
		if ( $id > 0 ) {
			$out[] = $id;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Long-edge cap for writeup gallery files. Matches TMDB w1280.
 *
 * @return int
 */
function abh_fb_imported_max_edge() {
	return 1280;
}

/**
 * Sizes the movie page and compose UI actually request.
 *
 * @return string[]
 */
function abh_fb_gallery_kept_sizes() {
	return array( 'thumbnail', 'medium_large', 'large' );
}

/**
 * @param bool|null $set True/false to change, null to read.
 * @return bool
 */
function abh_fb_gallery_importing( $set = null ) {
	static $on = false;
	if ( $set !== null ) {
		$on = (bool) $set;
	}
	return $on;
}

/**
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function abh_fb_attachment_is_writeup_import( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 ) {
		return false;
	}
	if ( get_post_meta( $attachment_id, '_abh_writeup_import', true ) ) {
		return true;
	}
	if ( (string) get_post_meta( $attachment_id, '_abh_tmdb_file', true ) !== '' ) {
		return true;
	}
	if ( (string) get_post_meta( $attachment_id, 'abh_fb_image_key', true ) !== '' ) {
		return true;
	}
	return false;
}

/**
 * @param \WP_Image_Editor $editor Editor.
 * @return \WP_Image_Editor
 */
function abh_fb_fit_image_editor( $editor ) {
	if ( is_wp_error( $editor ) ) {
		return $editor;
	}
	$wh  = $editor->get_size();
	$max = abh_fb_imported_max_edge();
	$w   = isset( $wh['width'] ) ? (int) $wh['width'] : 0;
	$h   = isset( $wh['height'] ) ? (int) $wh['height'] : 0;
	if ( $w > $max || $h > $max ) {
		$editor->resize( $max, $max, false );
	}
	return $editor;
}

/**
 * Drop Magazinely and other unused intermediates from a writeup photo.
 *
 * @param int $attachment_id Attachment ID.
 */
function abh_fb_slim_attachment_sizes( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	$path          = get_attached_file( $attachment_id );
	$meta          = wp_get_attachment_metadata( $attachment_id );
	if ( ! is_string( $path ) || $path === '' || ! is_array( $meta ) || empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
		return;
	}
	$keep = abh_fb_gallery_kept_sizes();
	$dir  = trailingslashit( dirname( $path ) );
	$changed = false;
	foreach ( $meta['sizes'] as $name => $size ) {
		if ( in_array( $name, $keep, true ) ) {
			continue;
		}
		if ( ! empty( $size['file'] ) ) {
			$p = $dir . $size['file'];
			if ( is_file( $p ) ) {
				wp_delete_file( $p );
			}
		}
		unset( $meta['sizes'][ $name ] );
		$changed = true;
	}
	if ( $changed ) {
		wp_update_attachment_metadata( $attachment_id, $meta );
	}
}

/**
 * Resize a stored original that is larger than the import cap.
 *
 * @param int $attachment_id Attachment ID.
 */
function abh_fb_constrain_attachment_image( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	$path          = get_attached_file( $attachment_id );
	if ( ! is_string( $path ) || $path === '' || ! is_readable( $path ) ) {
		return;
	}
	$dim = @getimagesize( $path );
	if ( ! is_array( $dim ) ) {
		return;
	}
	$max = abh_fb_imported_max_edge();
	if ( (int) $dim[0] <= $max && (int) $dim[1] <= $max ) {
		return;
	}
	if ( ! function_exists( 'wp_get_image_editor' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$editor = wp_get_image_editor( $path );
	if ( is_wp_error( $editor ) ) {
		return;
	}
	$mime = abh_fb_attachment_mime( $attachment_id );
	if ( $mime === 'image/jpeg' ) {
		$editor->set_quality( 85 );
	}
	abh_fb_fit_image_editor( $editor );
	$dir  = pathinfo( $path, PATHINFO_DIRNAME );
	$base = pathinfo( $path, PATHINFO_FILENAME );
	$ext  = $mime === 'image/png' ? 'png' : ( $mime === 'image/gif' ? 'gif' : 'jpg' );
	$dest = trailingslashit( $dir ) . wp_unique_filename( $dir, $base . '-fit.' . $ext );
	$saved = $editor->save( $dest, $mime !== '' ? $mime : 'image/jpeg' );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_readable( $saved['path'] ) ) {
		return;
	}
	if ( empty( $saved['mime-type'] ) ) {
		$saved['mime-type'] = $mime !== '' ? $mime : 'image/jpeg';
	}
	$was = abh_fb_gallery_importing();
	abh_fb_gallery_importing( true );
	abh_fb_replace_attachment_with_jpeg( $attachment_id, $saved );
	abh_fb_gallery_importing( $was );
}

/**
 * Convert, cap, and slim a file we imported for a writeup gallery.
 *
 * Library images that are already Facebook-safe are left alone.
 *
 * @param int $attachment_id Attachment ID.
 * @param int $movie_id      Movie ID.
 * @return int
 */
function abh_fb_prepare_imported_attachment( $attachment_id, $movie_id = 0 ) {
	$attachment_id = abh_fb_ensure_accepted_attachment( (int) $attachment_id, (int) $movie_id );
	if ( $attachment_id < 1 ) {
		return 0;
	}
	if ( ! abh_fb_gallery_importing() && ! abh_fb_attachment_is_writeup_import( $attachment_id ) ) {
		return $attachment_id;
	}
	update_post_meta( $attachment_id, '_abh_writeup_import', '1' );
	abh_fb_constrain_attachment_image( $attachment_id );
	abh_fb_slim_attachment_sizes( $attachment_id );
	return $attachment_id;
}

/**
 * @param int $attachment_id Attachment ID.
 * @param int $movie_id      Movie that just dropped this ID.
 * @return bool
 */
function abh_fb_gallery_attachment_used_elsewhere( $attachment_id, $movie_id ) {
	global $wpdb;
	$attachment_id = (int) $attachment_id;
	$movie_id      = (int) $movie_id;
	$rows          = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'abh_fb_image_ids' AND post_id <> %d",
			$movie_id
		)
	);
	foreach ( (array) $rows as $row ) {
		$ids = maybe_unserialize( $row->meta_value );
		if ( ! is_array( $ids ) ) {
			continue;
		}
		if ( in_array( $attachment_id, array_map( 'intval', $ids ), true ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Delete a movie-owned import that left the gallery.
 *
 * @param int $attachment_id Attachment ID.
 * @param int $movie_id      Movie ID.
 */
function abh_fb_maybe_delete_gallery_attachment( $attachment_id, $movie_id ) {
	$attachment_id = (int) $attachment_id;
	$movie_id      = (int) $movie_id;
	if ( $attachment_id < 1 || $movie_id < 1 ) {
		return;
	}
	if ( (int) wp_get_post_parent_id( $attachment_id ) !== $movie_id ) {
		return;
	}
	if ( (int) get_post_thumbnail_id( $movie_id ) === $attachment_id ) {
		if ( ! abh_fb_attachment_is_writeup_import( $attachment_id ) ) {
			return;
		}
		delete_post_thumbnail( $movie_id );
	}
	if ( ! abh_fb_attachment_is_writeup_import( $attachment_id ) ) {
		return;
	}
	if ( abh_fb_gallery_attachment_used_elsewhere( $attachment_id, $movie_id ) ) {
		return;
	}
	wp_delete_attachment( $attachment_id, true );
}

/**
 * Delete movie-owned writeup imports that are not in the current gallery.
 *
 * @param int   $movie_id Movie ID.
 * @param int[] $keep_ids Gallery attachment IDs to keep.
 * @return int Number deleted.
 */
function abh_fb_purge_unused_writeup_stills( $movie_id, $keep_ids = array() ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return 0;
	}
	$keep = array_values( array_unique( array_filter( array_map( 'intval', (array) $keep_ids ) ) ) );
	$kids = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_parent'    => $movie_id,
			'post_status'    => 'inherit',
			'posts_per_page' => 80,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$n = 0;
	foreach ( $kids as $kid ) {
		$kid = (int) $kid;
		if ( in_array( $kid, $keep, true ) ) {
			continue;
		}
		if ( ! abh_fb_attachment_is_writeup_import( $kid ) ) {
			continue;
		}
		if ( get_post( $kid ) ) {
			abh_fb_maybe_delete_gallery_attachment( $kid, $movie_id );
		}
		if ( ! get_post( $kid ) ) {
			$n++;
		}
	}
	return $n;
}

/**
 * Save gallery IDs and delete imported stills that were removed.
 *
 * @param int   $movie_id Movie ID.
 * @param int[] $ids      Attachment IDs.
 * @return int[]
 */
function abh_fb_sync_gallery_ids( $movie_id, $ids ) {
	$movie_id = (int) $movie_id;
	$ids      = abh_fb_sanitize_gallery_ids( $ids, $movie_id );
	if ( $ids ) {
		update_post_meta( $movie_id, 'abh_fb_image_ids', $ids );
	} else {
		delete_post_meta( $movie_id, 'abh_fb_image_ids' );
	}
	abh_fb_purge_unused_writeup_stills( $movie_id, $ids );
	return $ids;
}

/**
 * Keep only the gallery sizes when generating metadata for an import.
 *
 * @param array $sizes          Registered sizes.
 * @param array $metadata       Unused.
 * @param int   $attachment_id  Attachment ID.
 * @return array
 */
function abh_fb_limit_gallery_image_sizes( $sizes, $metadata = array(), $attachment_id = 0 ) {
	if ( ! is_array( $sizes ) ) {
		return $sizes;
	}
	if ( ! abh_fb_gallery_importing() && ! abh_fb_attachment_is_writeup_import( (int) $attachment_id ) ) {
		return $sizes;
	}
	return array_intersect_key( $sizes, array_flip( abh_fb_gallery_kept_sizes() ) );
}
add_filter( 'intermediate_image_sizes_advanced', 'abh_fb_limit_gallery_image_sizes', 10, 3 );

/**
 * ShortPixel backup copies double the size of every import.
 *
 * @param bool   $skip    Whether to skip.
 * @param string $path    File path.
 * @param bool   $is_main Unused.
 * @return bool
 */
function abh_fb_skip_shortpixel_backup( $skip, $path = '', $is_main = false ) {
	if ( $skip || abh_fb_gallery_importing() ) {
		return true;
	}
	$path = (string) $path;
	if ( $path === '' ) {
		return $skip;
	}
	$uploads = wp_get_upload_dir();
	$base    = isset( $uploads['basedir'] ) ? trailingslashit( (string) $uploads['basedir'] ) : '';
	if ( $base === '' || strpos( $path, $base ) !== 0 ) {
		return $skip;
	}
	$rel = ltrim( str_replace( '\\', '/', substr( $path, strlen( $base ) ) ), '/' );
	global $wpdb;
	$id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
			$rel
		)
	);
	if ( $id > 0 && abh_fb_attachment_is_writeup_import( $id ) ) {
		return true;
	}
	return $skip;
}
add_filter( 'shortpixel/image/skip_backup', 'abh_fb_skip_shortpixel_backup', 10, 3 );

/**
 * Local file Facebook can upload, or empty.
 *
 * @param int $attachment_id Attachment ID.
 * @return array{path:string,mime:string,name:string,tmp:bool}|array
 */
function abh_fb_attachment_source( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 || ! wp_attachment_is_image( $attachment_id ) ) {
		return array();
	}
	$path = get_attached_file( $attachment_id );
	if ( ! is_string( $path ) || $path === '' || ! is_readable( $path ) ) {
		return array();
	}
	$check = wp_check_filetype( $path );
	$mime  = isset( $check['type'] ) ? (string) $check['type'] : '';
	$ok    = abh_fb_accepted_image_mimes();
	$size  = filesize( $path );
	$convert = ! in_array( $mime, $ok, true ) || ( $size && $size > 8 * 1024 * 1024 );
	if ( ! $convert && function_exists( 'wp_getimagesize' ) ) {
		$dim = @getimagesize( $path );
		if ( is_array( $dim ) && ! empty( $dim[0] ) && (int) $dim[0] > 4096 ) {
			$convert = true;
		}
	}
	if ( $convert ) {
		if ( ! function_exists( 'wp_get_image_editor' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return in_array( $mime, $ok, true )
				? array(
					'path' => $path,
					'mime' => $mime,
					'name' => wp_basename( $path ),
					'tmp'  => false,
				)
				: array();
		}
		$editor->set_quality( 85 );
		$wh = $editor->get_size();
		if ( ! empty( $wh['width'] ) && (int) $wh['width'] > 2048 ) {
			$editor->resize( 2048, 2048, false );
		}
		$tmp  = trailingslashit( get_temp_dir() ) . 'abh-fb-' . wp_generate_password( 12, false, false ) . '.jpg';
		$saved = $editor->save( $tmp, 'image/jpeg' );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_readable( $saved['path'] ) ) {
			return array();
		}
		return array(
			'path' => $saved['path'],
			'mime' => 'image/jpeg',
			'name' => wp_basename( $saved['path'] ),
			'tmp'  => true,
		);
	}
	return array(
		'path' => $path,
		'mime' => $mime !== '' ? $mime : 'image/jpeg',
		'name' => wp_basename( $path ),
		'tmp'  => false,
	);
}

/**
 * Multipart POST a photo file to the Page.
 *
 * @param array<string,mixed> $fields Form fields including CURLFile `source`.
 * @return array|WP_Error
 */
function abh_fb_graph_upload_photo( $fields ) {
	if ( ! abh_fb_outbound_allowed() ) {
		return new WP_Error( 'abh_fb_disabled', abh_fb_outbound_disabled_message() );
	}
	$page  = abh_fb_page_id();
	$token = abh_fb_page_token();
	if ( $page === '' || $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page ID and Page access token are not set.' );
	}
	if ( ! function_exists( 'curl_init' ) || ! class_exists( 'CURLFile' ) ) {
		return new WP_Error( 'abh_fb_curl', 'Photo upload requires PHP cURL.' );
	}
	$fields['access_token'] = $token;
	$url                    = 'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/' . rawurlencode( $page ) . '/photos';
	$ch                     = curl_init( $url );
	curl_setopt( $ch, CURLOPT_POST, true );
	curl_setopt( $ch, CURLOPT_POSTFIELDS, $fields );
	curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
	curl_setopt( $ch, CURLOPT_TIMEOUT, 120 );
	$raw  = curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	$cerr = curl_error( $ch );
	curl_close( $ch );
	if ( $raw === false ) {
		return new WP_Error( 'abh_fb_curl', $cerr !== '' ? $cerr : 'Photo upload failed.' );
	}
	$body = json_decode( (string) $raw, true );
	if ( $code >= 400 || ! is_array( $body ) ) {
		$msg = 'Facebook photo upload failed.';
		if ( isset( $body['error']['message'] ) ) {
			$msg = (string) $body['error']['message'];
		}
		return new WP_Error( 'abh_fb_api', $msg );
	}
	return $body;
}

/**
 * Upload a WordPress attachment as a Page photo.
 *
 * @param int   $attachment_id Attachment ID.
 * @param array $extra         Extra Graph fields (caption, published).
 * @return array|WP_Error Decoded JSON.
 */
function abh_fb_upload_attachment_photo( $attachment_id, $extra = array() ) {
	$src = abh_fb_attachment_source( $attachment_id );
	if ( ! $src ) {
		$url = abh_fb_public_attachment_url( $attachment_id );
		if ( $url === '' ) {
			return new WP_Error( 'abh_fb_photo_file', 'Could not read that photo file.' );
		}
		$fields         = wp_parse_args( $extra, array() );
		$fields['url'] = $url;
		return abh_fb_graph_post( rawurlencode( abh_fb_page_id() ) . '/photos', $fields );
	}
	$fields           = wp_parse_args( $extra, array() );
	$fields['source'] = new CURLFile( $src['path'], $src['mime'], $src['name'] );
	$body             = abh_fb_graph_upload_photo( $fields );
	if ( ! empty( $src['tmp'] ) && is_string( $src['path'] ) && file_exists( $src['path'] ) ) {
		wp_delete_file( $src['path'] );
	}
	return $body;
}

/**
 * Upload an unpublished photo to the Page (for multi-image posts).
 *
 * @param int $attachment_id Attachment ID.
 * @return string|WP_Error Photo fbid.
 */
function abh_fb_upload_unpublished_photo( $attachment_id ) {
	$body = abh_fb_upload_attachment_photo(
		$attachment_id,
		array(
			'published' => 'false',
			'temporary' => 'true',
			'no_story'  => 'true',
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
 * Upload a TMDB CDN still via a temp file, then delete it.
 *
 * @param string $path  TMDB file path.
 * @param array  $extra Extra Graph fields.
 * @return array|WP_Error
 */
function abh_fb_upload_tmdb_still_path( $path, $extra = array() ) {
	if ( ! function_exists( 'abh_tmdb_still_temp_file' ) ) {
		return new WP_Error( 'abh_tmdb_temp', 'TMDB still download is not available.' );
	}
	$src = abh_tmdb_still_temp_file( $path );
	if ( is_wp_error( $src ) ) {
		return $src;
	}
	if ( ! class_exists( 'CURLFile' ) ) {
		if ( is_string( $src['path'] ) && file_exists( $src['path'] ) ) {
			wp_delete_file( $src['path'] );
		}
		return new WP_Error( 'abh_fb_curl', 'Photo upload requires PHP cURL.' );
	}
	$fields           = wp_parse_args( $extra, array() );
	$fields['source'] = new CURLFile( $src['path'], $src['mime'], $src['name'] );
	$body             = abh_fb_graph_upload_photo( $fields );
	if ( is_string( $src['path'] ) && file_exists( $src['path'] ) ) {
		wp_delete_file( $src['path'] );
	}
	return $body;
}

/**
 * Upload one writeup gallery item (local attachment or TMDB path).
 *
 * @param array $item  Gallery item.
 * @param array $extra Extra Graph fields.
 * @return array|WP_Error
 */
function abh_fb_upload_gallery_item( $item, $extra = array() ) {
	$item = function_exists( 'abh_writeup_gallery_item' ) ? abh_writeup_gallery_item( $item ) : null;
	if ( ! $item ) {
		return new WP_Error( 'abh_fb_photo', 'That gallery photo is missing.' );
	}
	if ( $item['type'] === 'tmdb' ) {
		return abh_fb_upload_tmdb_still_path( $item['path'], $extra );
	}
	return abh_fb_upload_attachment_photo( (int) $item['id'], $extra );
}

function abh_fb_upload_unpublished_gallery_item( $item ) {
	$body = abh_fb_upload_gallery_item(
		$item,
		array(
			'published' => 'false',
			'temporary' => 'true',
			'no_story'  => 'true',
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
 * Skip a second Graph publish when this movie is already linked.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $existing Stored Graph post id.
 * @return array
 */
function abh_fb_already_linked_result( $movie_id, $existing ) {
	$comment = abh_fb_push_physical_comment( $movie_id );
	$out     = array(
		'id'            => (string) $existing,
		'permalink_url' => (string) get_post_meta( $movie_id, 'abh_fb_post_url', true ),
		'photo_count'   => 0,
		'skipped'       => true,
		'reason'        => 'already_linked',
	);
	if ( is_wp_error( $comment ) ) {
		$out['comment_warning'] = $comment->get_error_message();
	} elseif ( is_array( $comment ) && empty( $comment['skipped'] ) ) {
		$out['comment_id'] = $comment['id'];
		if ( ! empty( $comment['comment_url'] ) ) {
			$out['comment_url'] = $comment['comment_url'];
		}
		if ( ! empty( $comment['link_warning'] ) ) {
			$out['comment_warning'] = $comment['link_warning'];
		}
	}
	return $out;
}

/**
 * Meta that marks a movie as already posted to Facebook.
 *
 * @return string[]
 */
function abh_fb_outbound_link_meta_keys() {
	return array(
		'abh_fb_post_id',
		'abh_fb_post_url',
		'abh_fb_physical_comment_id',
		'abh_fb_first_comment_url',
		'abh_fb_push_at',
		'abh_fb_push_error',
		'abh_fb_insights',
		'abh_fb_insights_at',
		'abh_fb_push_lock',
	);
}

/**
 * Unlink a movie from its Facebook Page post without changing the schedule.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_clear_outbound_link( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return;
	}
	foreach ( abh_fb_outbound_link_meta_keys() as $key ) {
		delete_post_meta( $movie_id, $key );
	}
}

/**
 * Delete the Page post (if Facebook still has it) and clear the local link.
 *
 * Leaves hold time, "post when live", photos, and first-comment copy alone
 * so a scheduled writeup can post for real later.
 *
 * @param int $movie_id Movie post ID.
 * @return array{cleared:bool,deleted:bool,warning:string}
 */
function abh_fb_retract_movie_post( $movie_id ) {
	$movie_id = (int) $movie_id;
	$fb_id    = $movie_id > 0 ? (string) get_post_meta( $movie_id, 'abh_fb_post_id', true ) : '';
	$deleted  = false;
	$warning  = '';
	if ( $fb_id !== '' ) {
		if ( ! abh_fb_outbound_allowed() ) {
			$warning = abh_fb_outbound_disabled_message();
		} else {
			$body = abh_fb_graph_delete( rawurlencode( $fb_id ) );
			if ( is_wp_error( $body ) ) {
				if ( abh_fb_graph_error_is_missing( $body ) ) {
					$deleted = true;
				} else {
					$warning = $body->get_error_message();
				}
			} else {
				$deleted = true;
			}
		}
	}
	abh_fb_clear_outbound_link( $movie_id );
	return array(
		'cleared' => true,
		'deleted' => $deleted,
		'warning' => $warning,
	);
}

/**
 * Exclusive lock so two requests cannot both POST /feed for the same movie.
 *
 * @param int $movie_id Movie post ID.
 * @return bool
 */
function abh_fb_claim_push_lock( $movie_id ) {
	$movie_id = (int) $movie_id;
	$stamp    = (string) time();
	if ( add_post_meta( $movie_id, 'abh_fb_push_lock', $stamp, true ) ) {
		return true;
	}
	$have = (string) get_post_meta( $movie_id, 'abh_fb_push_lock', true );
	$age  = ( $have !== '' && ctype_digit( $have ) ) ? ( time() - (int) $have ) : 0;
	if ( $age > 15 * MINUTE_IN_SECONDS ) {
		delete_post_meta( $movie_id, 'abh_fb_push_lock' );
		return (bool) add_post_meta( $movie_id, 'abh_fb_push_lock', $stamp, true );
	}
	return false;
}

/**
 * @param int $movie_id Movie post ID.
 */
function abh_fb_release_push_lock( $movie_id ) {
	delete_post_meta( (int) $movie_id, 'abh_fb_push_lock' );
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
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 );
	}
	ignore_user_abort( true );
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}

	if ( ! abh_fb_outbound_allowed() ) {
		return new WP_Error( 'abh_fb_disabled', abh_fb_outbound_disabled_message() );
	}

	$page  = abh_fb_page_id();
	$token = abh_fb_page_token();
	if ( $page === '' || $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page ID and Page access token are not set (Settings → Facebook writeups).' );
	}

	if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id ) ) {
		return new WP_Error( 'abh_fb_draft', 'This writeup is still a draft. Publish it on the site before posting to Facebook.' );
	}

	$held   = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $movie_id );
	$future = $post->post_status === 'future';
	if ( $held || $future ) {
		abh_writeup_publish_now( $movie_id );
		$post = get_post( $movie_id );
	}

	$existing = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $existing !== '' && empty( $args['force'] ) ) {
		return abh_fb_already_linked_result( $movie_id, $existing );
	}

	if ( ! abh_fb_claim_push_lock( $movie_id ) ) {
		$existing = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
		if ( $existing !== '' && empty( $args['force'] ) ) {
			return abh_fb_already_linked_result( $movie_id, $existing );
		}
		return new WP_Error( 'abh_fb_busy', 'Facebook publish is already in progress for this writeup. Wait for it to finish before retrying.' );
	}

	try {
		return abh_fb_send_movie_writeup( $movie_id, $page );
	} finally {
		abh_fb_release_push_lock( $movie_id );
	}
}

/**
 * Graph POST for a writeup. Caller holds the push lock.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $page     Page id.
 * @return array|WP_Error
 */
function abh_fb_send_movie_writeup( $movie_id, $page ) {
	$message = abh_fb_format_outbound_message( $movie_id );
	if ( $message === '' ) {
		return new WP_Error( 'abh_fb_empty', 'Nothing to post — add a writeup first.' );
	}

	$photos = array();
	if ( function_exists( 'abh_writeup_gallery_items' ) ) {
		foreach ( abh_writeup_gallery_items( $movie_id ) as $item ) {
			if ( $item['type'] === 'tmdb' ) {
				$photos[] = $item;
				continue;
			}
			$aid = (int) $item['id'];
			if ( $aid < 1 || ! wp_attachment_is_image( $aid ) ) {
				continue;
			}
			$path = get_attached_file( $aid );
			if ( ( is_string( $path ) && is_readable( $path ) ) || abh_fb_public_attachment_url( $aid ) !== '' ) {
				$photos[] = $item;
			}
		}
	} else {
		$image_ids = get_post_meta( $movie_id, 'abh_fb_image_ids', true );
		if ( is_array( $image_ids ) ) {
			foreach ( $image_ids as $aid ) {
				$aid = (int) $aid;
				if ( $aid < 1 || ! wp_attachment_is_image( $aid ) ) {
					continue;
				}
				$path = get_attached_file( $aid );
				if ( ( is_string( $path ) && is_readable( $path ) ) || abh_fb_public_attachment_url( $aid ) !== '' ) {
					$photos[] = array( 'type' => 'id', 'id' => $aid );
				}
			}
		}
	}

	$photo_warning = '';
	if ( function_exists( 'abh_writeup_gallery_items' ) && abh_writeup_gallery_items( $movie_id ) && ! $photos ) {
		$photo_warning = 'Photos were skipped — the image files could not be read for upload.';
	}

	$fb_id   = '';
	$fb_url  = '';
	$n_photo = 0;

	if ( count( $photos ) === 0 ) {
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
	} elseif ( count( $photos ) === 1 ) {
		$body = abh_fb_upload_gallery_item(
			$photos[0],
			array( 'caption' => $message )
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
		foreach ( $photos as $item ) {
			$pid = abh_fb_upload_unpublished_gallery_item( $item );
			if ( is_wp_error( $pid ) ) {
				$pid = abh_fb_upload_unpublished_gallery_item( $item );
			}
			if ( is_wp_error( $pid ) ) {
				$photo_warning = $pid->get_error_message();
				continue;
			}
			$media[] = wp_json_encode( array( 'media_fbid' => $pid ) );
			$n_photo++;
		}
		if ( ! $media ) {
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
			if ( $photo_warning === '' ) {
				$photo_warning = 'Photos were skipped — Facebook did not accept the image uploads.';
			}
		} else {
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
	}

	if ( $fb_id === '' ) {
		$err = new WP_Error( 'abh_fb_id', 'Facebook did not return a post id.' );
		update_post_meta( $movie_id, 'abh_fb_push_error', $err->get_error_message() );
		return $err;
	}

	// Save the Graph id before any extra requests so a retry cannot POST /feed again.
	update_post_meta( $movie_id, 'abh_fb_post_id', $fb_id );

	// Resolve permalink when possible.
	$single = function_exists( 'abh_fb_fetch_single_post' ) ? abh_fb_fetch_single_post( $fb_id ) : null;
	if ( is_array( $single ) && ! empty( $single['permalink_url'] ) ) {
		$fb_url = esc_url_raw( (string) $single['permalink_url'] );
	}
	if ( $fb_url !== '' ) {
		update_post_meta( $movie_id, 'abh_fb_post_url', $fb_url );
	}
	if ( ! get_post_meta( $movie_id, 'abh_fb_post_time', true ) ) {
		update_post_meta( $movie_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO' ) );
	}
	delete_post_meta( $movie_id, 'abh_fb_push_error' );
	delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
	update_post_meta( $movie_id, 'abh_fb_push_at', time() );
	update_post_meta( $movie_id, 'abh_editorial_manual', '1' );

	$comment = abh_fb_push_physical_comment( $movie_id );

	$out = array(
		'id'            => $fb_id,
		'permalink_url' => $fb_url,
		'photo_count'   => $n_photo,
		'skipped'       => false,
	);
	if ( $photo_warning !== '' ) {
		$out['warning'] = $photo_warning;
	}
	if ( is_wp_error( $comment ) ) {
		$out['comment_warning'] = $comment->get_error_message();
	} elseif ( is_array( $comment ) && empty( $comment['skipped'] ) ) {
		$out['comment_id'] = $comment['id'];
		if ( ! empty( $comment['comment_url'] ) ) {
			$out['comment_url'] = $comment['comment_url'];
		}
		if ( ! empty( $comment['link_warning'] ) ) {
			$out['comment_warning'] = $comment['link_warning'];
		}
	}
	return $out;
}

/**
 * TMDB id for a movie post, if it has one.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_movie_tmdb_id( $movie_id ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( $post && preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
		return (string) $post->post_name;
	}
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		return abh_normalize_tmdb_id( get_post_meta( $movie_id, 'cf_tmdb_id', true ) );
	}
	$raw = preg_replace( '/[^0-9]/', '', (string) get_post_meta( $movie_id, 'cf_tmdb_id', true ) );
	return is_string( $raw ) ? $raw : '';
}

/**
 * JustWatch search URL (title + year) for the outbound first comment.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_movie_watch_url( $movie_id ) {
	$title = trim( (string) get_post_meta( $movie_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = get_the_title( $movie_id );
	}
	if ( $title === '' ) {
		return '';
	}
	$year = trim( (string) get_post_meta( $movie_id, 'cf_release_year', true ) );
	if ( $year === '' ) {
		$rd = trim( (string) get_post_meta( $movie_id, 'cf_release_date', true ) );
		if ( preg_match( '/^(\d{4})/', $rd, $m ) ) {
			$year = $m[1];
		}
	}
	if ( function_exists( 'abh_justwatch_search_url' ) ) {
		return abh_justwatch_search_url( $title, $year );
	}
	$query = preg_match( '/^\d{4}$/', $year ) ? $title . ' ' . $year : $title;
	return 'https://www.justwatch.com/us/search?q=' . rawurlencode( $query );
}

/**
 * Staff viewing-options body for Facebook: drop a heading we add ourselves.
 * Links typed in the notes (JustWatch, TMDB, etc.) are kept.
 *
 * @param string $notes Saved notes.
 */
function abh_fb_normalize_comment_notes( $notes ) {
	$notes = html_entity_decode( (string) $notes, ENT_QUOTES, 'UTF-8' );
	$notes = preg_replace( '/^\s*VIEWING OPTIONS\s*:?\s*/iu', '', $notes );
	$notes = preg_replace( '/^\s*Streaming\s*:?\s*/im', '', $notes );
	if ( preg_match( '/Physical media\s*:\s*([\s\S]+)/i', $notes, $m ) ) {
		$notes = $m[1];
	}
	$notes = preg_replace( "/[ \t]+/", ' ', $notes );
	return trim( $notes );
}

/**
 * Default first-comment heading when staff leave the box blank.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_default_first_comment_heading( $movie_id = 0 ) {
	$offer = abh_fb_watch_offer_line( $movie_id );
	$label = abh_fb_movie_label( $movie_id );
	if ( $label !== '' ) {
		return $offer . ' for ' . $label . ':';
	}
	return $offer . ':';
}

/**
 * Public movie URL used in the Facebook first comment.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_movie_public_url( $movie_id ) {
	if ( function_exists( 'abh_public_permalink' ) ) {
		return abh_public_permalink( $movie_id );
	}
	$url = get_permalink( $movie_id );
	return is_string( $url ) ? $url : '';
}

/**
 * Movie page URL with Facebook campaign tags.
 *
 * Facebook's own spelling of the same thing `abh_movie_click_url()` builds:
 * channel `facebook`, placement in utm_content.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $content  utm_content value.
 */
function abh_fb_movie_click_url( $movie_id, $content = 'first_comment' ) {
	if ( ! function_exists( 'abh_movie_click_url' ) ) {
		return '';
	}
	$content = sanitize_key( (string) $content );
	if ( $content === '' ) {
		$content = 'first_comment';
	}
	return abh_movie_click_url( (int) $movie_id, 'facebook', $content, 'social', 'page_post' );
}

/**
 * Whether copy already points at this movie page.
 *
 * @param string $text     Comment or reply text.
 * @param int    $movie_id Movie post ID.
 */
function abh_fb_text_has_movie_link( $text, $movie_id ) {
	$text = (string) $text;
	if ( $text === '' ) {
		return false;
	}
	$url = abh_fb_movie_public_url( $movie_id );
	if ( $url !== '' && stripos( $text, $url ) !== false ) {
		return true;
	}
	$path = wp_make_link_relative( get_permalink( $movie_id ) );
	if ( is_string( $path ) && $path !== '' && $path !== '/' && stripos( $text, $path ) !== false ) {
		return true;
	}
	return (bool) preg_match( '#https?://(?:www\.)?anywherebuthollywood\.com\S*#i', $text );
}

/**
 * Paste-ready Page reply for an existing Facebook thread.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_page_reply_text( $movie_id ) {
	$movie_id = (int) $movie_id;
	$offer    = abh_fb_watch_offer_line( $movie_id );
	$url      = abh_fb_movie_click_url( $movie_id, 'thread_reply' );
	if ( $url === '' ) {
		return $offer . '.';
	}
	return $offer . ":\n" . $url;
}

/**
 * Admin help under the first-comment box.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_first_comment_help( $movie_id = 0 ) {
	$heading = abh_fb_default_first_comment_heading( $movie_id );
	return 'Optional custom text. Leave blank for “' . $heading . '”. The site link is tagged utm_source=facebook so we can see which films send people over.';
}

/**
 * Ask Facebook to recache the movie unfurl.
 *
 * @param string $url Public movie URL, with or without UTM.
 * @return array|WP_Error
 */
function abh_fb_scrape_url( $url ) {
	$url = esc_url_raw( (string) $url );
	if ( $url === '' ) {
		return new WP_Error( 'abh_fb_scrape', 'No URL to scrape.' );
	}
	if ( ! abh_fb_outbound_allowed() ) {
		return new WP_Error( 'abh_fb_disabled', abh_fb_outbound_disabled_message() );
	}
	$token = function_exists( 'abh_fb_page_token' ) ? abh_fb_page_token() : '';
	if ( $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token is not set.' );
	}
	$res = wp_remote_post(
		'https://graph.facebook.com/' . abh_fb_graph_api_version() . '/',
		array(
			'timeout' => 20,
			'body'    => array(
				'id'           => $url,
				'scrape'       => 'true',
				'access_token' => $token,
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 400 || ! is_array( $body ) ) {
		$msg = 'Facebook scrape failed.';
		if ( isset( $body['error']['message'] ) ) {
			$msg = (string) $body['error']['message'];
		}
		return new WP_Error( 'abh_fb_scrape', $msg );
	}
	return $body;
}

/**
 * Recache the canonical movie page and the tagged Facebook click URL.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_scrape_movie_urls( $movie_id ) {
	$movie_id = (int) $movie_id;
	$urls     = array_unique(
		array_filter(
			array(
				abh_fb_movie_public_url( $movie_id ),
				abh_fb_movie_click_url( $movie_id, 'first_comment' ),
			)
		)
	);
	foreach ( $urls as $url ) {
		abh_fb_scrape_url( $url );
	}
}

/**
 * Page first-comment body: pointer to the movie page.
 *
 * @param int $movie_id Movie post ID.
 */
function abh_fb_format_first_comment( $movie_id ) {
	$movie_id = (int) $movie_id;
	$custom   = function_exists( 'abh_fb_first_comment_override' )
		? abh_fb_first_comment_override( $movie_id )
		: '';
	$want_link = ! function_exists( 'abh_fb_want_first_comment_link' ) || abh_fb_want_first_comment_link( $movie_id );
	$url       = $want_link ? abh_fb_movie_click_url( $movie_id, 'first_comment' ) : '';
	if ( $custom !== '' ) {
		if ( $url !== '' && ! abh_fb_text_has_movie_link( $custom, $movie_id ) ) {
			return $custom . "\n\n" . $url;
		}
		return $custom;
	}
	$heading = abh_fb_default_first_comment_heading( $movie_id );
	if ( $url !== '' ) {
		return $heading . "\n\n" . $url;
	}
	if ( ! $want_link ) {
		return $heading;
	}
	return '';
}

/**
 * @param int $movie_id Movie post ID.
 */
function abh_fb_format_physical_comment( $movie_id ) {
	return abh_fb_format_first_comment( $movie_id );
}

/**
 * Post (or skip) the Page's first comment for physical media notes.
 *
 * @param int $movie_id Movie post ID.
 * @return array|WP_Error
 */
function abh_fb_push_physical_comment( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( ! abh_fb_want_first_comment( $movie_id ) ) {
		return array(
			'id'      => '',
			'skipped' => true,
			'reason'  => 'sync_off',
		);
	}
	$have     = (string) get_post_meta( $movie_id, 'abh_fb_physical_comment_id', true );
	if ( $have !== '' ) {
		return array(
			'id'      => $have,
			'skipped' => true,
			'reason'  => 'already_commented',
		);
	}
	$fb_id = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $fb_id === '' ) {
		return new WP_Error( 'abh_fb_comment', 'No Facebook post to comment on.' );
	}
	$message = abh_fb_format_first_comment( $movie_id );
	if ( $message === '' ) {
		return array(
			'id'      => '',
			'skipped' => true,
			'reason'  => 'no_url',
		);
	}
	$body = abh_fb_graph_post(
		rawurlencode( $fb_id ) . '/comments',
		array( 'message' => $message )
	);
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$cid = isset( $body['id'] ) ? (string) $body['id'] : '';
	if ( $cid === '' ) {
		return new WP_Error( 'abh_fb_comment', 'Facebook did not return a comment id.' );
	}
	update_post_meta( $movie_id, 'abh_fb_physical_comment_id', $cid );
	if ( function_exists( 'abh_fb_scrape_movie_urls' ) ) {
		abh_fb_scrape_movie_urls( $movie_id );
	}
	$out = array(
		'id'      => $cid,
		'skipped' => false,
	);
	$linked = abh_fb_add_first_comment_link_to_post( $movie_id, $cid );
	if ( is_wp_error( $linked ) ) {
		$out['link_warning'] = $linked->get_error_message();
	} elseif ( is_array( $linked ) && ! empty( $linked['url'] ) ) {
		$out['comment_url'] = $linked['url'];
	}
	return $out;
}

/**
 * Whether outbound FB publish is allowed and configured.
 */
function abh_fb_can_push() {
	return abh_fb_outbound_allowed() && abh_fb_has_credentials();
}

/**
 * Hold a writeup until $ts, then show it on the homepage and optionally push to Facebook.
 *
 * @param int  $movie_id Movie post ID.
 * @param int  $ts       Unix timestamp (site-local instant from strtotime).
 * @param bool $push_fb  Whether to post to Facebook when it goes live.
 */
function abh_writeup_schedule_go_live( $movie_id, $ts, $push_fb ) {
	$movie_id = (int) $movie_id;
	$ts       = (int) $ts;
	wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $movie_id ) );
	if ( $movie_id < 1 || $ts <= time() ) {
		delete_post_meta( $movie_id, 'abh_writeup_hold_until' );
		delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
		return;
	}
	update_post_meta( $movie_id, 'abh_writeup_hold_until', $ts );
	if ( $push_fb && abh_fb_can_push() ) {
		update_post_meta( $movie_id, 'abh_fb_push_when_live', '1' );
	} else {
		delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
	}
	wp_schedule_single_event( $ts, 'abh_writeup_go_live', array( $movie_id ) );
}

/**
 * Keep the movie permalink public. A future post_date makes WordPress
 * set status=future and take the page off the homepage.
 *
 * @param int  $movie_id Movie post ID.
 * @param bool $stamp_now Also set homepage sort time to now.
 */
function abh_movie_keep_page_public( $movie_id, $stamp_now = false ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return;
	}
	$gmt = strtotime( $post->post_date_gmt . ' GMT' );
	$need_date = $stamp_now || $post->post_status === 'future' || ( $gmt && $gmt > time() );
	$update    = array(
		'ID'          => $movie_id,
		'post_status' => 'publish',
	);
	if ( $need_date ) {
		$update['post_date']     = current_time( 'mysql' );
		$update['post_date_gmt'] = current_time( 'mysql', true );
		$update['edit_date']     = true;
	}
	wp_update_post( $update );
	if ( $stamp_now ) {
		update_post_meta( $movie_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO' ) );
	}
}

/**
 * Put a held or WP-scheduled writeup on the site now (then Facebook can follow).
 *
 * @param int $movie_id Movie post ID.
 */
function abh_writeup_publish_now( $movie_id ) {
	$movie_id = (int) $movie_id;
	delete_post_meta( $movie_id, 'abh_writeup_hold_until' );
	delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
	wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $movie_id ) );
	if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id ) ) {
		delete_post_meta( $movie_id, 'abh_writeup_draft' );
		delete_post_meta( $movie_id, 'abh_writeup_draft_when' );
		delete_post_meta( $movie_id, 'abh_writeup_draft_fb' );
		delete_post_meta( $movie_id, 'abh_writeup_pending_at' );
		delete_post_meta( $movie_id, 'abh_writeup_draft_touched_at' );
		delete_post_meta( $movie_id, 'abh_tmdb_stills_pulled_at' );
	}
	abh_movie_keep_page_public( $movie_id, true );
	if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
		abh_schedule_listing_cache_purge( $movie_id );
	}
	if ( function_exists( 'abh_writeup_ensure_held_starts_next' ) ) {
		abh_writeup_ensure_held_starts_next();
	}
}

function abh_writeup_go_live( $movie_id ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return;
	}
	if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id ) ) {
		return;
	}
	$hold = (int) get_post_meta( $movie_id, 'abh_writeup_hold_until', true );
	if ( $hold > time() + 30 ) {
		wp_schedule_single_event( $hold, 'abh_writeup_go_live', array( $movie_id ) );
		return;
	}
	delete_post_meta( $movie_id, 'abh_writeup_hold_until' );
	if ( function_exists( 'abh_writeup_ensure_held_starts_next' ) ) {
		abh_writeup_ensure_held_starts_next();
	}

	if ( function_exists( 'abh_apply_physical_notes' ) ) {
		$notes = get_post_meta( $movie_id, 'abh_fb_physical_notes', true );
		if ( is_string( $notes ) && trim( $notes ) !== '' ) {
			abh_apply_physical_notes( $movie_id, $notes, 'staff' );
		}
	}

	$fb_time = get_post_meta( $movie_id, 'abh_fb_post_time', true );
	$ts      = ( is_string( $fb_time ) && $fb_time !== '' ) ? strtotime( $fb_time ) : 0;
	if ( ! $ts || $ts > time() ) {
		$ts = time();
		// Quick Edit can move hold_until without this meta. Leave a future
		// stamp and the homepage keeps showing the original schedule day.
		update_post_meta( $movie_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO', $ts ) );
	}
	abh_movie_keep_page_public( $movie_id );
	wp_update_post(
		array(
			'ID'            => $movie_id,
			'post_status'   => 'publish',
			'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ), 'Y-m-d H:i:s' ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ),
			'edit_date'     => true,
		)
	);
	if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
		abh_schedule_listing_cache_purge( $movie_id );
	}

	$want = get_post_meta( $movie_id, 'abh_fb_push_when_live', true );
	delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
	if ( $want !== '1' ) {
		return;
	}
	if ( (string) get_post_meta( $movie_id, 'abh_fb_post_id', true ) !== '' ) {
		return;
	}
	if ( ! function_exists( 'abh_fb_push_movie_writeup' ) ) {
		return;
	}
	if ( ! abh_fb_can_push() ) {
		$why = abh_fb_outbound_allowed()
			? 'Scheduled Facebook push did not run — Page ID and token are not set.'
			: abh_fb_outbound_disabled_message();
		update_post_meta( $movie_id, 'abh_fb_push_error', $why );
		return;
	}
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 );
	}
	ignore_user_abort( true );
	$fb = abh_fb_push_movie_writeup( $movie_id );
	if ( is_wp_error( $fb ) ) {
		update_post_meta( $movie_id, 'abh_fb_push_error', $fb->get_error_message() );
	} elseif ( is_array( $fb ) && ! empty( $fb['warning'] ) ) {
		update_post_meta( $movie_id, 'abh_fb_push_error', (string) $fb['warning'] );
	}
}

add_action( 'abh_writeup_go_live', 'abh_writeup_go_live' );

function abh_writeup_run_due_go_lives() {
	global $wpdb;
	$now  = time();
	$held = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value > 0 AND CAST(meta_value AS UNSIGNED) <= %d",
			'abh_writeup_hold_until',
			$now
		)
	);
	$flagged = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
			'abh_fb_push_when_live',
			'1'
		)
	);
	$ids = array_unique(
		array_merge(
			array_map( 'intval', (array) $held ),
			array_map( 'intval', (array) $flagged )
		)
	);
	foreach ( $ids as $id ) {
		if ( $id < 1 ) {
			continue;
		}
		$hold = (int) get_post_meta( $id, 'abh_writeup_hold_until', true );
		if ( $hold > $now ) {
			continue;
		}
		abh_writeup_go_live( $id );
	}
}

add_action( 'abh_fb_comments_cron', 'abh_writeup_run_due_go_lives', 20 );

add_action(
	'admin_post_abh_fb_push_movie',
	function () {
		$movie_id = isset( $_GET['movie_id'] ) ? (int) $_GET['movie_id'] : 0;
		if ( $movie_id < 1 || ! current_user_can( 'edit_post', $movie_id ) ) {
			wp_die( esc_html__( 'You cannot publish this movie to Facebook.', 'abh' ) );
		}
		check_admin_referer( 'abh_fb_push_movie_' . $movie_id );
		$notice_key = 'abh_fb_push_notice_' . get_current_user_id();
		if ( ! function_exists( 'abh_fb_push_movie_writeup' ) ) {
			set_transient( $notice_key, array( 'ok' => false, 'error' => 'Facebook publish is not available.' ), 120 );
		} else {
			$fb = abh_fb_push_movie_writeup( $movie_id );
			if ( is_wp_error( $fb ) ) {
				set_transient(
					$notice_key,
					array(
						'ok'    => false,
						'error' => $fb->get_error_message(),
					),
					120
				);
			} else {
				set_transient( $notice_key, array_merge( array( 'ok' => true ), $fb ), 120 );
			}
		}
		$redirect = get_edit_post_link( $movie_id, 'raw' );
		if ( ! is_string( $redirect ) || $redirect === '' ) {
			$redirect = admin_url( 'edit.php?post_type=movie' );
		}
		wp_safe_redirect( $redirect );
		exit;
	}
);

add_action(
	'admin_post_abh_fb_retract_movie',
	function () {
		$movie_id = isset( $_GET['movie_id'] ) ? (int) $_GET['movie_id'] : 0;
		if ( $movie_id < 1 || ! current_user_can( 'edit_post', $movie_id ) ) {
			wp_die( esc_html__( 'You cannot take down this Facebook post.', 'abh' ) );
		}
		check_admin_referer( 'abh_fb_retract_movie_' . $movie_id );
		$notice_key = 'abh_fb_push_notice_' . get_current_user_id();
		if ( ! function_exists( 'abh_fb_retract_movie_post' ) ) {
			set_transient( $notice_key, array( 'ok' => false, 'error' => 'Facebook take-down is not available.' ), 120 );
		} else {
			$out = abh_fb_retract_movie_post( $movie_id );
			set_transient( $notice_key, array_merge( array( 'ok' => true, 'retracted' => true ), $out ), 120 );
		}
		$redirect = get_edit_post_link( $movie_id, 'raw' );
		if ( ! is_string( $redirect ) || $redirect === '' ) {
			$redirect = admin_url( 'edit.php?post_type=movie' );
		}
		wp_safe_redirect( $redirect );
		exit;
	}
);

add_action(
	'admin_post_abh_fb_repair_link',
	function () {
		$movie_id = isset( $_GET['movie_id'] ) ? (int) $_GET['movie_id'] : 0;
		if ( $movie_id < 1 || ! current_user_can( 'edit_post', $movie_id ) ) {
			wp_die( esc_html__( 'You cannot repair this Facebook post.', 'abh' ) );
		}
		check_admin_referer( 'abh_fb_repair_link_' . $movie_id );
		$notice_key = 'abh_fb_repair_notice_' . get_current_user_id();
		if ( ! function_exists( 'abh_fb_repair_first_comment_link' ) ) {
			set_transient( $notice_key, array( 'ok' => false, 'error' => 'Facebook link repair is not available.' ), 120 );
		} else {
			$out = abh_fb_repair_first_comment_link( $movie_id );
			if ( is_wp_error( $out ) ) {
				set_transient( $notice_key, array( 'ok' => false, 'error' => $out->get_error_message() ), 120 );
			} else {
				set_transient( $notice_key, array_merge( array( 'ok' => true ), $out ), 120 );
			}
		}
		// Come back to the screen that asked, so the movie editor and the
		// Facebook table both land where the button was clicked.
		$redirect = wp_get_referer();
		if ( ! is_string( $redirect ) || $redirect === '' ) {
			$redirect = get_edit_post_link( $movie_id, 'raw' );
		}
		if ( ! is_string( $redirect ) || $redirect === '' ) {
			$redirect = admin_url( 'edit.php?post_type=movie' );
		}
		wp_safe_redirect( $redirect );
		exit;
	}
);

add_action(
	'admin_notices',
	function () {
		$key  = 'abh_fb_repair_notice_' . get_current_user_id();
		$note = get_transient( $key );
		if ( ! is_array( $note ) ) {
			return;
		}
		delete_transient( $key );
		if ( empty( $note['ok'] ) ) {
			echo '<div class="notice notice-error"><p>Facebook first-comment link: ' . esc_html( (string) ( isset( $note['error'] ) ? $note['error'] : 'Repair failed.' ) ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-success"><p>';
		echo empty( $note['changed'] )
			? 'The first-comment link is already on the Facebook Page post.'
			: 'Put the first-comment link back on the Facebook Page post.';
		if ( ! empty( $note['url'] ) ) {
			echo ' — <a href="' . esc_url( (string) $note['url'] ) . '" target="_blank" rel="noopener">View Comment</a>';
		}
		echo '</p></div>';
	}
);

add_action(
	'admin_notices',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->id !== 'movie' ) {
			return;
		}
		$key  = 'abh_fb_push_notice_' . get_current_user_id();
		$note = get_transient( $key );
		if ( ! is_array( $note ) ) {
			return;
		}
		delete_transient( $key );
		if ( empty( $note['ok'] ) ) {
			echo '<div class="notice notice-error"><p>Facebook: ' . esc_html( (string) ( isset( $note['error'] ) ? $note['error'] : 'Publish failed.' ) ) . '</p></div>';
			return;
		}
		if ( ! empty( $note['retracted'] ) ) {
			echo '<div class="notice notice-success"><p>Took down the Facebook post. This writeup is not marked as posted.</p></div>';
			if ( ! empty( $note['warning'] ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html( (string) $note['warning'] ) . '</p></div>';
			}
			return;
		}
		if ( ! empty( $note['skipped'] ) ) {
			echo '<div class="notice notice-warning"><p>Facebook: already linked to an existing Page post';
			$view = '';
			if ( ! empty( $note['permalink_url'] ) ) {
				$view = (string) $note['permalink_url'];
			}
			if ( $view === '' && ! empty( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof WP_Post ) {
				$view = (string) get_post_meta( (int) $GLOBALS['post']->ID, 'abh_fb_post_url', true );
			}
			if ( $view !== '' ) {
				echo ' — <a href="' . esc_url( $view ) . '" target="_blank" rel="noopener">View Post</a>';
			}
			echo '.</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Posted to Facebook';
			if ( ! empty( $note['permalink_url'] ) ) {
				echo ' — <a href="' . esc_url( $note['permalink_url'] ) . '" target="_blank" rel="noopener">View Post</a>';
			}
			echo '.</p></div>';
		}
		if ( ! empty( $note['warning'] ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( (string) $note['warning'] ) . '</p></div>';
		}
		if ( ! empty( $note['comment_id'] ) ) {
			echo '<div class="notice notice-success"><p>Posted the first comment on the Facebook post.</p></div>';
		}
		if ( ! empty( $note['comment_warning'] ) ) {
			echo '<div class="notice notice-warning"><p>Facebook comment: ' . esc_html( (string) $note['comment_warning'] ) . '</p></div>';
		}
	}
);
