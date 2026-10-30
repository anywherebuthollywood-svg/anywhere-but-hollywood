<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Comment likes for movie pages, with email notifications.
 */

function abh_comment_likes_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_comment_likes';
}

function abh_comment_likes_install() {
	global $wpdb;
	$table   = abh_comment_likes_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		comment_id bigint(20) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL,
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY  (id),
		UNIQUE KEY comment_user (comment_id, user_id),
		KEY user_id (user_id),
		KEY comment_id (comment_id)
	) {$charset};";
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	update_option( 'abh_comment_likes_db_ver', 1, true );
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_comment_likes_db_ver', 0 ) < 1 ) {
			abh_comment_likes_install();
		}
	},
	2
);

/**
 * An account that goes takes its likes with it: a like row would keep a comment
 * counting a reader who no longer exists, and nobody could ever unlike it.
 */
function abh_comment_likes_delete_for_user( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return 0;
	}
	return (int) $wpdb->delete( abh_comment_likes_table(), array( 'user_id' => $user_id ), array( '%d' ) );
}

add_action( 'deleted_user', 'abh_comment_likes_delete_for_user' );
// Multisite reaches its own hook, and only some of its paths fire the other.
add_action( 'wpmu_delete_user', 'abh_comment_likes_delete_for_user' );

/**
 * Sweeps likes left by accounts that no longer exist. Run it on demand:
 *   wp eval 'echo abh_comment_likes_delete_orphan_rows();'
 */
function abh_comment_likes_delete_orphan_rows() {
	global $wpdb;
	$ids = $wpdb->get_col(
		'SELECT c.id FROM ' . abh_comment_likes_table() . ' c
		LEFT JOIN ' . $wpdb->users . ' u ON u.ID = c.user_id
		WHERE c.user_id < 1 OR u.ID IS NULL'
	);
	$deleted = 0;
	foreach ( (array) $ids as $id ) {
		$deleted += (int) $wpdb->delete( abh_comment_likes_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}
	return $deleted;
}

/**
 * @param int $comment_id Comment ID.
 * @return int
 */
function abh_comment_like_count( $comment_id ) {
	global $wpdb;
	$comment_id = (int) $comment_id;
	if ( $comment_id < 1 ) {
		return 0;
	}
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM ' . abh_comment_likes_table() . ' WHERE comment_id = %d',
			$comment_id
		)
	);
}

/**
 * Imported Facebook like count (not individual ABH users).
 *
 * @param int $comment_id Comment ID.
 * @return int
 */
function abh_comment_fb_like_count( $comment_id ) {
	$comment_id = (int) $comment_id;
	if ( $comment_id < 1 ) {
		return 0;
	}
	return max( 0, (int) get_comment_meta( $comment_id, 'abh_fb_like_count', true ) );
}

/**
 * Site likes plus imported Facebook like count for display.
 *
 * @param int $comment_id Comment ID.
 * @return int
 */
function abh_comment_like_display_count( $comment_id ) {
	return abh_comment_like_count( $comment_id ) + abh_comment_fb_like_count( $comment_id );
}

/**
 * @param int $comment_id Comment ID.
 * @param int $user_id    User ID.
 * @return bool
 */
function abh_comment_user_liked( $comment_id, $user_id ) {
	global $wpdb;
	$comment_id = (int) $comment_id;
	$user_id    = (int) $user_id;
	if ( $comment_id < 1 || $user_id < 1 ) {
		return false;
	}
	$found = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT id FROM ' . abh_comment_likes_table() . ' WHERE comment_id = %d AND user_id = %d LIMIT 1',
			$comment_id,
			$user_id
		)
	);
	return (int) $found > 0;
}

/**
 * Toggle a like. Returns state after the toggle.
 *
 * @param int $comment_id Comment ID.
 * @param int $user_id    User ID.
 * @return array{liked:bool,count:int,changed:bool}|WP_Error
 */
function abh_comment_like_toggle( $comment_id, $user_id ) {
	global $wpdb;
	$comment_id = (int) $comment_id;
	$user_id    = (int) $user_id;
	$comment    = get_comment( $comment_id );
	if ( ! $comment || (string) $comment->comment_approved !== '1' ) {
		return new WP_Error( 'invalid_comment', 'Comment not found.' );
	}
	$post = get_post( (int) $comment->comment_post_ID );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'invalid_post', 'Likes are only available on movie comments.' );
	}
	if ( $user_id < 1 ) {
		return new WP_Error( 'login_required', 'Please sign in to like comments.' );
	}

	$table = abh_comment_likes_table();
	$liked = abh_comment_user_liked( $comment_id, $user_id );
	if ( $liked ) {
		$wpdb->delete(
			$table,
			array(
				'comment_id' => $comment_id,
				'user_id'    => $user_id,
			),
			array( '%d', '%d' )
		);
		return array(
			'liked'   => false,
			'count'   => abh_comment_like_display_count( $comment_id ),
			'changed' => true,
		);
	}

	$inserted = $wpdb->insert(
		$table,
		array(
			'comment_id' => $comment_id,
			'user_id'    => $user_id,
			'created_at' => current_time( 'mysql', true ),
		),
		array( '%d', '%d', '%s' )
	);
	if ( ! $inserted ) {
		// Race: treat as already liked.
		return array(
			'liked'   => true,
			'count'   => abh_comment_like_display_count( $comment_id ),
			'changed' => false,
		);
	}

	abh_comment_like_notify( $comment, $user_id );

	return array(
		'liked'   => true,
		'count'   => abh_comment_like_display_count( $comment_id ),
		'changed' => true,
	);
}

/**
 * Email the comment author when someone likes their comment.
 *
 * @param WP_Comment $comment Comment.
 * @param int        $liker_id Liker user ID.
 */
function abh_comment_like_notify( $comment, $liker_id ) {
	$comment  = get_comment( $comment );
	$liker_id = (int) $liker_id;
	if ( ! $comment || $liker_id < 1 ) {
		return;
	}

	$author_id = (int) $comment->user_id;
	if ( $author_id > 0 && $author_id === $liker_id ) {
		return;
	}

	$email = '';
	if ( $author_id > 0 ) {
		$author = get_userdata( $author_id );
		if ( $author && is_email( $author->user_email ) ) {
			$email = $author->user_email;
		}
	}
	if ( $email === '' ) {
		$maybe = (string) $comment->comment_author_email;
		if ( is_email( $maybe ) && strpos( strtolower( $maybe ), '@facebook.local' ) === false ) {
			$email = $maybe;
		}
	}
	if ( $email === '' ) {
		return;
	}

	$liker = get_userdata( $liker_id );
	$who   = $liker ? ( (string) $liker->display_name !== '' ? $liker->display_name : $liker->user_login ) : 'Someone';
	$post  = get_post( (int) $comment->comment_post_ID );
	$title = $post ? get_the_title( $post ) : 'a movie';
	$link  = get_comment_link( $comment );
	if ( function_exists( 'abh_email_click_url' ) ) {
		$link = abh_email_click_url( $link, 'comment_like' );
	}
	$snippet = wp_strip_all_tags( $comment->comment_content );
	if ( strlen( $snippet ) > 180 ) {
		$snippet = substr( $snippet, 0, 177 ) . '...';
	}

	$subject = sprintf( '[%s] %s liked your comment', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $who );
	$body    = sprintf(
		"%s liked your comment on %s:\n\n\"%s\"\n\n%s\n",
		$who,
		$title,
		$snippet,
		$link
	);
	wp_mail( $email, $subject, $body );
}

/**
 * Markup for the like control on a comment.
 *
 * @param WP_Comment|int $comment Comment.
 * @return string
 */
function abh_comment_like_markup( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment ) {
		return '';
	}
	$cid   = (int) $comment->comment_ID;
	$count = abh_comment_like_display_count( $cid );
	$uid   = get_current_user_id();
	$liked = $uid > 0 && abh_comment_user_liked( $cid, $uid );
	$label      = $liked ? 'Unlike' : 'Like';
	$title      = $count > 0
		? sprintf(
			'%1$d on Facebook, %2$d on site',
			abh_comment_fb_like_count( $cid ),
			abh_comment_like_count( $cid )
		)
		: '';
	$count_span = '<span class="abh-comment-like-count"' . ( $count > 0 ? '' : ' hidden' ) . ( $title !== '' ? ' title="' . esc_attr( $title ) . '"' : '' ) . '>' . esc_html( (string) $count ) . '</span>';
	$inner      = '<span class="abh-comment-like-label">' . esc_html( $label ) . '</span>' . $count_span;

	if ( ! is_user_logged_in() ) {
		return '<button type="button" class="abh-comment-like abh-login-gate" data-login-title="Like This Comment" data-login-copy="Sign in to like comments and notify the author." aria-label="Like comment">' . $inner . '</button>';
	}

	$pressed = $liked ? 'true' : 'false';
	$class   = 'abh-comment-like' . ( $liked ? ' is-liked' : '' );
	return '<button type="button" class="' . esc_attr( $class ) . '" data-comment-id="' . esc_attr( (string) $cid ) . '" aria-pressed="' . esc_attr( $pressed ) . '" aria-label="' . esc_attr( $label . ' comment' ) . '">' . $inner . '</button>';
}

add_filter(
	'comment_reply_link',
	function ( $html, $args, $comment ) {
		if ( ! is_singular( 'movie' ) || is_admin() ) {
			return $html;
		}
		$like = abh_comment_like_markup( $comment );
		if ( $like === '' ) {
			return $html;
		}
		return $html . $like;
	},
	20,
	3
);

function abh_ajax_comment_like() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => 'Please sign in to like comments.' ), 401 );
	}
	if ( empty( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'abh_comment_like' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid request.' ), 403 );
	}
	$comment_id = isset( $_POST['comment_id'] ) ? (int) $_POST['comment_id'] : 0;
	$result     = abh_comment_like_toggle( $comment_id, get_current_user_id() );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}
	wp_send_json_success( $result );
}

add_action( 'wp_ajax_abh_comment_like', 'abh_ajax_comment_like' );
add_action(
	'wp_ajax_nopriv_abh_comment_like',
	function () {
		wp_send_json_error( array( 'message' => 'Please sign in to like comments.' ), 401 );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		$ajax       = admin_url( 'admin-ajax.php' );
		$nonce      = wp_create_nonce( 'abh_comment_like' );
		$ajax_json  = wp_json_encode( $ajax );
		$nonce_json = wp_json_encode( $nonce );
		$js         = <<<JS
(function () {
  var ajax = {$ajax_json};
  var nonce = {$nonce_json};
  function paint(btn, liked, count) {
    var label = liked ? "Unlike" : "Like";
    btn.classList.toggle("is-liked", !!liked);
    btn.setAttribute("aria-pressed", liked ? "true" : "false");
    btn.setAttribute("aria-label", label + " comment");
    var labelEl = btn.querySelector(".abh-comment-like-label");
    if (labelEl) labelEl.textContent = label;
    var countEl = btn.querySelector(".abh-comment-like-count");
    if (countEl) {
      countEl.textContent = String(count || 0);
      countEl.hidden = !(count > 0);
    }
  }
  document.addEventListener("click", function (e) {
    var btn = e.target.closest("button.abh-comment-like");
    if (!btn || btn.classList.contains("abh-login-gate")) return;
    e.preventDefault();
    if (btn.disabled) return;
    var id = btn.getAttribute("data-comment-id");
    if (!id) return;
    btn.disabled = true;
    var body = new FormData();
    body.append("action", "abh_comment_like");
    body.append("nonce", nonce);
    body.append("comment_id", id);
    fetch(ajax, { method: "POST", credentials: "same-origin", body: body })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        btn.disabled = false;
        if (!data || !data.success) return;
        paint(btn, !!data.data.liked, data.data.count | 0);
      })
      .catch(function () { btn.disabled = false; });
  });
})();
JS;
		wp_register_script( 'abh-comment-like', false, array(), null, true );
		wp_enqueue_script( 'abh-comment-like' );
		wp_add_inline_script( 'abh-comment-like', $js );
	},
	30
);
