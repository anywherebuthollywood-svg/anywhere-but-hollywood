<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'abh_movie_path_candidates' ) ) {
function abh_movie_path_candidates( $path ) {
	$path = wp_parse_url( $path, PHP_URL_PATH );
	$path = is_string( $path ) ? $path : "";
	if ( ! preg_match( "#^/movie/[0-9]+/?$#", $path ) ) {
		return array();
	}
	return array_values(
		array_unique(
			array(
				$path,
				trailingslashit( $path ),
				untrailingslashit( $path ),
			)
		)
	);
}
}

if ( ! function_exists( 'abh_library_entry_ids_for_path' ) ) {
function abh_library_entry_ids_for_path( $path ) {
	$candidates = abh_movie_path_candidates( $path );
	if ( ! $candidates || ! is_user_logged_in() ) {
		return array();
	}
	global $wpdb;
	$in   = implode( ",", array_fill( 0, count( $candidates ), "%s" ) );
	$sql  = "SELECT e.id FROM {$wpdb->prefix}frm_items e INNER JOIN {$wpdb->prefix}frm_item_metas m ON m.item_id = e.id AND m.field_id = %d WHERE e.form_id = %d AND e.user_id = %d AND e.is_draft = 0 AND m.meta_value IN ($in)";
	$args = array_merge( array( abh_frm_field_id( "zl6lj2" ), abh_frm_form_id( "saved-movies-form" ), get_current_user_id() ), $candidates );
	return array_map( "intval", (array) $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) );
}
}

if ( ! function_exists( 'abh_library_actions_markup' ) ) {
function abh_library_actions_markup() {
	$add    = do_shortcode( '[frmmodal-content class="frm_submit button" label="Add to Library"][formidable id=' . abh_frm_form_id( "saved-movies-form" ) . '][/frmmodal-content]' );
	$button = '<button type="button" class="frm_submit button abh-remove-library">Remove from Library</button>';
	return '<div class="abh-library-actions" style="text-align: center;"><span class="abh-library-add-wrap">' . $add . '</span><span class="abh-library-remove-wrap" hidden>' . $button . "</span></div>";
}
}

add_action( "wp_ajax_abh_library_status", function () {
	check_ajax_referer( "abh_library", "nonce" );
	if ( ! is_user_logged_in() ) {
		wp_send_json_success( array( "in_library" => false ) );
	}
	$path = isset( $_POST["path"] ) ? wp_unslash( $_POST["path"] ) : "";
	$ids  = abh_library_entry_ids_for_path( $path );
	wp_send_json_success( array( "in_library" => ! empty( $ids ) ) );
} );

add_action( "wp_ajax_abh_remove_from_library", function () {
	check_ajax_referer( "abh_library", "nonce" );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( "message" => "Please sign in." ), 401 );
	}

	$ids = array();
	$entry_id = isset( $_POST["entry_id"] ) ? absint( $_POST["entry_id"] ) : 0;
	if ( $entry_id ) {
		$entry = FrmEntry::getOne( $entry_id );
		if ( ! $entry || (int) $entry->form_id !== abh_frm_form_id( "saved-movies-form" ) || (int) $entry->user_id !== get_current_user_id() ) {
			wp_send_json_error( array( "message" => "Not found." ), 403 );
		}
		$ids[] = $entry_id;
	} else {
		$path = isset( $_POST["path"] ) ? wp_unslash( $_POST["path"] ) : "";
		$ids  = abh_library_entry_ids_for_path( $path );
	}

	if ( ! $ids ) {
		wp_send_json_success( array( "removed" => 0 ) );
	}
	foreach ( $ids as $id ) {
		FrmEntry::destroy( $id );
	}
	wp_send_json_success( array( "removed" => count( $ids ) ) );
} );

add_filter( "the_content", function ( $content ) {
	if ( ! is_singular( "movie" ) ) {
		return $content;
	}
	if ( strpos( $content, "abh-library-actions" ) !== false ) {
		return $content;
	}
	$actions = abh_library_actions_markup();
	if ( preg_match( '#<div class="movie-form-spacer"></div>#', $content ) ) {
		return preg_replace( '#<div class="movie-form-spacer"></div>#', '$0' . $actions, $content, 1 );
	}
	if ( preg_match( '#<div class="poster-hero"[\s\S]*?</div>#', $content, $m ) ) {
		return str_replace( $m[0], $m[0] . '<div class="movie-form-spacer"></div>' . $actions, $content );
	}
	return $content;
}, 16 );

add_action( "wp_footer", function () {
	if ( ! is_user_logged_in() ) {
		return;
	}
	if ( ! is_singular( "movie" ) && ! is_page( abh_library_pages() ) ) {
		return;
	}
	$ajax  = admin_url( "admin-ajax.php" );
	$nonce = wp_create_nonce( "abh_library" );
	?>
<style>
.logged-in .abh-library-actions:not(.is-ready) .abh-library-add-wrap,
.logged-in .abh-library-actions:not(.is-ready) .abh-library-remove-wrap { visibility: hidden; }
</style>
<div id="abh-remove-confirm" class="abh-confirm" hidden>
  <div class="abh-confirm-card" role="dialog" aria-modal="true" aria-labelledby="abh-remove-title">
    <h2 id="abh-remove-title">Remove from library?</h2>
    <p>This permanently deletes your notes, rating, and watched status for this movie. You can add it again later, but that journal will start empty.</p>
    <div class="abh-confirm-actions">
      <button type="button" class="abh-confirm-cancel">Cancel</button>
      <button type="button" class="frm_submit button abh-confirm-ok">Remove from Library</button>
    </div>
  </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var modal = document.getElementById("frm-modal-0");
  if (modal) {
    var notes = modal.querySelector("#field_t0fci");
    if (notes) {
      notes.rows = 3;
      notes.setAttribute("maxlength", "1000");
      if (!notes.getAttribute("placeholder")) notes.setAttribute("placeholder", "Optional");
    }
    var ratingLabel = modal.querySelector("#field_je8io_label");
    if (ratingLabel) {
      ratingLabel.childNodes.forEach(function (node) {
        if (node.nodeType === 3 && node.textContent.indexOf("Star") !== -1) node.textContent = "Rating ";
      });
    }
    var submit = modal.querySelector(".frm_button_submit");
    if (submit) {
      var heading = modal.querySelector(".modal-title");
      heading = heading ? heading.textContent.replace(/\s+/g, " ").trim() : "";
      submit.textContent = heading === "Edit Journal" ? "Save" : "Add to Library";
    }
  }
  var title = document.querySelector(".saved-movie-details .movie-title");
  if (title && document.body.classList.contains("library-entry")) {
    var name = title.innerText.replace(/\s+/g, " ").trim();
    if (name) document.title = name + " | Anywhere But Hollywood";
  }
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  var dialog = document.getElementById("abh-remove-confirm");
  var pendingBtn = null;

  function setLibraryState(inLibrary) {
    var addWrap = document.querySelector(".abh-library-add-wrap");
    var removeWrap = document.querySelector(".abh-library-remove-wrap");
    var box = document.querySelector(".abh-library-actions");
    if (addWrap) addWrap.hidden = !!inLibrary;
    if (removeWrap) removeWrap.hidden = !inLibrary;
    if (box) box.classList.add("is-ready");
  }

  if (document.body.classList.contains("single-movie")) {
    var body = new URLSearchParams();
    body.set("action", "abh_library_status");
    body.set("nonce", nonce);
    body.set("path", window.location.pathname);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      setLibraryState(data && data.success && data.data && data.data.in_library);
    }).catch(function () {
      setLibraryState(false);
    });
  }

  function closeConfirm() {
    if (dialog) dialog.hidden = true;
    if (pendingBtn) pendingBtn.disabled = false;
    pendingBtn = null;
  }

  function runRemove(btn) {
    btn.disabled = true;
    var body = new URLSearchParams();
    body.set("action", "abh_remove_from_library");
    body.set("nonce", nonce);
    body.set("path", window.location.pathname);
    if (btn.getAttribute("data-entry-id")) {
      body.set("entry_id", btn.getAttribute("data-entry-id"));
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (!data || !data.success) {
        btn.disabled = false;
        closeConfirm();
        return;
      }
      if (window.location.pathname.indexOf("/library/entry/") === 0) {
        var back = new URL("/library/", window.location.origin);
        back.search = window.location.search;
        window.location.href = back.toString();
        return;
      }
      closeConfirm();
      setLibraryState(false);
      btn.disabled = false;
    }).catch(function () {
      btn.disabled = false;
      closeConfirm();
    });
  }

  if (dialog) {
    dialog.addEventListener("click", function (e) {
      if (e.target === dialog || e.target.closest(".abh-confirm-cancel")) {
        e.preventDefault();
        closeConfirm();
      }
    });
    var ok = dialog.querySelector(".abh-confirm-ok");
    if (ok) {
      ok.addEventListener("click", function (e) {
        e.preventDefault();
        if (pendingBtn) runRemove(pendingBtn);
      });
    }
  }
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && dialog && !dialog.hidden) closeConfirm();
  });
  document.addEventListener("click", function (e) {
    var btn = e.target.closest(".abh-remove-library");
    if (!btn) return;
    e.preventDefault();
    if (btn.disabled) return;
    pendingBtn = btn;
    if (dialog) {
      dialog.hidden = false;
      var cancel = dialog.querySelector(".abh-confirm-cancel");
      if (cancel) cancel.focus();
    } else if (window.confirm("This permanently deletes your notes, rating, and watched status for this movie. Remove it anyway?")) {
      runRemove(btn);
    }
  });
});
</script>
	<?php
}, 99 );
