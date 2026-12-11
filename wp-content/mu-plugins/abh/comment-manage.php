<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend edit/delete for a user's own movie comments (replies kept on delete).
 */

/**
 * @param WP_Comment|int $comment Comment.
 * @return bool
 */
function abh_comment_user_can_manage( $comment ) {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	$comment = get_comment( $comment );
	if ( ! $comment ) {
		return false;
	}
	// Authors can fix a typo while the comment is still held for moderation.
	$status = (string) $comment->comment_approved;
	if ( $status !== '1' && $status !== '0' ) {
		return false;
	}
	$post = get_post( (int) $comment->comment_post_ID );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return false;
	}
	if ( current_user_can( 'moderate_comments' ) ) {
		return true;
	}
	$uid = get_current_user_id();
	return $uid > 0 && (int) $comment->user_id === $uid;
}

/**
 * @param WP_Comment|int $comment Comment.
 * @return string
 */
function abh_comment_manage_markup( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || ! abh_comment_user_can_manage( $comment ) ) {
		return '';
	}
	$cid = (int) $comment->comment_ID;
	$html  = '<button type="button" class="abh-comment-edit" data-comment-id="' . esc_attr( (string) $cid ) . '">Edit</button>';
	$html .= '<button type="button" class="abh-comment-delete" data-comment-id="' . esc_attr( (string) $cid ) . '">Delete</button>';
	return $html;
}

add_filter(
	'edit_comment_link',
	function ( $link ) {
		if ( is_singular( 'movie' ) && ! is_admin() ) {
			return '';
		}
		return $link;
	}
);

add_filter(
	'comment_reply_link',
	function ( $html, $args, $comment ) {
		if ( ! is_singular( 'movie' ) || is_admin() ) {
			return $html;
		}
		$manage = abh_comment_manage_markup( $comment );
		if ( $manage === '' ) {
			return $html;
		}
		return $html . $manage;
	},
	25,
	3
);

/**
 * Delete a comment but reparent replies so they stay visible.
 *
 * @param int $comment_id Comment ID.
 * @return true|WP_Error
 */
function abh_comment_delete_keep_replies( $comment_id ) {
	$comment_id = (int) $comment_id;
	$comment    = get_comment( $comment_id );
	if ( ! $comment ) {
		return new WP_Error( 'invalid_comment', 'Comment not found.' );
	}
	if ( ! abh_comment_user_can_manage( $comment ) ) {
		return new WP_Error( 'forbidden', 'You cannot delete this comment.' );
	}

	$parent   = (int) $comment->comment_parent;
	$children = get_comments(
		array(
			'parent' => $comment_id,
			'status' => 'all',
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( (array) $children as $child_id ) {
		wp_update_comment(
			array(
				'comment_ID'     => (int) $child_id,
				'comment_parent' => $parent,
			)
		);
	}

	if ( ! wp_trash_comment( $comment_id ) ) {
		return new WP_Error( 'delete_failed', 'Could not delete comment.' );
	}
	return true;
}

/**
 * Update comment content for an authorized user.
 *
 * @param int    $comment_id Comment ID.
 * @param string $content    New content.
 * @return array{html:string,raw:string}|WP_Error
 */
function abh_comment_update_content( $comment_id, $content ) {
	$comment_id = (int) $comment_id;
	$comment    = get_comment( $comment_id );
	if ( ! $comment ) {
		return new WP_Error( 'invalid_comment', 'Comment not found.' );
	}
	if ( ! abh_comment_user_can_manage( $comment ) ) {
		return new WP_Error( 'forbidden', 'You cannot edit this comment.' );
	}

	$content = trim( (string) $content );
	if ( $content === '' ) {
		return new WP_Error( 'empty', 'Comment cannot be empty.' );
	}
	if ( strlen( $content ) > 65525 ) {
		return new WP_Error( 'too_long', 'Comment is too long.' );
	}

	$updated = wp_update_comment(
		array(
			'comment_ID'      => $comment_id,
			'comment_content' => $content,
		),
		true
	);
	if ( is_wp_error( $updated ) ) {
		return $updated;
	}
	if ( ! $updated ) {
		return new WP_Error( 'update_failed', 'Could not update comment.' );
	}

	$fresh = get_comment( $comment_id );
	$html  = apply_filters( 'comment_text', $fresh->comment_content, $fresh );
	return array(
		'html' => $html,
		'raw'  => (string) $fresh->comment_content,
	);
}

function abh_ajax_comment_manage() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
	}
	if ( empty( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'abh_comment_manage' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid request.' ), 403 );
	}

	$action     = isset( $_POST['manage'] ) ? sanitize_key( wp_unslash( $_POST['manage'] ) ) : '';
	$comment_id = isset( $_POST['comment_id'] ) ? (int) $_POST['comment_id'] : 0;

	if ( $action === 'delete' ) {
		$result = abh_comment_delete_keep_replies( $comment_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'deleted' => true, 'comment_id' => $comment_id ) );
	}

	if ( $action === 'get' ) {
		$comment = get_comment( $comment_id );
		if ( ! $comment || ! abh_comment_user_can_manage( $comment ) ) {
			wp_send_json_error( array( 'message' => 'You cannot edit this comment.' ), 403 );
		}
		wp_send_json_success(
			array(
				'comment_id' => $comment_id,
				'raw'        => (string) $comment->comment_content,
			)
		);
	}

	if ( $action === 'save' ) {
		$content = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : '';
		$result  = abh_comment_update_content( $comment_id, $content );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'comment_id' => $comment_id,
				'html'       => $result['html'],
				'raw'        => $result['raw'],
			)
		);
	}

	wp_send_json_error( array( 'message' => 'Unknown action.' ), 400 );
}

add_action( 'wp_ajax_abh_comment_manage', 'abh_ajax_comment_manage' );

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_singular( 'movie' ) || ! is_user_logged_in() ) {
			return;
		}
		$ajax_json  = wp_json_encode( admin_url( 'admin-ajax.php' ) );
		$nonce_json = wp_json_encode( wp_create_nonce( 'abh_comment_manage' ) );
		$js         = <<<JS
(function () {
  var ajax = {$ajax_json};
  var nonce = {$nonce_json};

  function post(manage, commentId, extra) {
    var body = new FormData();
    body.append("action", "abh_comment_manage");
    body.append("nonce", nonce);
    body.append("manage", manage);
    body.append("comment_id", String(commentId));
    if (extra) {
      Object.keys(extra).forEach(function (k) { body.append(k, extra[k]); });
    }
    return fetch(ajax, { method: "POST", credentials: "same-origin", body: body }).then(function (r) { return r.json(); });
  }

  function contentEl(commentId) {
    var body = document.getElementById("div-comment-" + commentId);
    return body ? body.querySelector(".comment-content") : null;
  }

  function cancelEdit(commentId, restoreHtml) {
    var box = contentEl(commentId);
    if (!box) return;
    box.classList.remove("is-editing");
    box.innerHTML = restoreHtml;
  }

  function startEdit(btn) {
    var id = btn.getAttribute("data-comment-id");
    var box = contentEl(id);
    if (!box || box.classList.contains("is-editing")) return;
    var restore = box.innerHTML;
    btn.disabled = true;
    post("get", id).then(function (data) {
      btn.disabled = false;
      if (!data || !data.success) return;
      box.classList.add("is-editing");
      box.innerHTML = "";
      var ta = document.createElement("textarea");
      ta.className = "abh-comment-edit-input";
      ta.rows = 4;
      ta.value = data.data.raw || "";
      var actions = document.createElement("div");
      actions.className = "abh-comment-edit-actions";
      var save = document.createElement("button");
      save.type = "button";
      save.className = "abh-comment-edit-save";
      save.textContent = "Save";
      var cancel = document.createElement("button");
      cancel.type = "button";
      cancel.className = "abh-comment-edit-cancel";
      cancel.textContent = "Cancel";
      actions.appendChild(save);
      actions.appendChild(cancel);
      box.appendChild(ta);
      box.appendChild(actions);
      ta.focus();
      cancel.addEventListener("click", function () { cancelEdit(id, restore); });
      save.addEventListener("click", function () {
        save.disabled = true;
        cancel.disabled = true;
        post("save", id, { content: ta.value }).then(function (res) {
          save.disabled = false;
          cancel.disabled = false;
          if (!res || !res.success) {
            window.alert((res && res.data && res.data.message) || "Could not save.");
            return;
          }
          box.classList.remove("is-editing");
          box.innerHTML = res.data.html;
        }).catch(function () {
          save.disabled = false;
          cancel.disabled = false;
        });
      });
    }).catch(function () { btn.disabled = false; });
  }

  function deleteComment(btn) {
    var id = btn.getAttribute("data-comment-id");
    if (!id) return;
    if (!window.confirm("Delete this comment? Replies will be kept.")) return;
    btn.disabled = true;
    post("delete", id).then(function (data) {
      if (!data || !data.success) {
        btn.disabled = false;
        window.alert((data && data.data && data.data.message) || "Could not delete.");
        return;
      }
      var li = document.getElementById("comment-" + id);
      if (!li) return;
      var children = null;
      for (var i = 0; i < li.children.length; i++) {
        if (li.children[i].matches && li.children[i].matches("ol.children")) {
          children = li.children[i];
          break;
        }
      }
      var parentOl = li.parentElement;
      if (children && parentOl) {
        while (children.firstChild) {
          parentOl.insertBefore(children.firstChild, li.nextSibling);
        }
        children.remove();
      }
      li.remove();
    }).catch(function () { btn.disabled = false; });
  }

  document.addEventListener("click", function (e) {
    var edit = e.target.closest("button.abh-comment-edit");
    if (edit) {
      e.preventDefault();
      startEdit(edit);
      return;
    }
    var del = e.target.closest("button.abh-comment-delete");
    if (del) {
      e.preventDefault();
      deleteComment(del);
    }
  });
})();
JS;
		wp_register_script( 'abh-comment-manage', false, array(), null, true );
		wp_enqueue_script( 'abh-comment-manage' );
		wp_add_inline_script( 'abh-comment-manage', $js );
	},
	35
);
