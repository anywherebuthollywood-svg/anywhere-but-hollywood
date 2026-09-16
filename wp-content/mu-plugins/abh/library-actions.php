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
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_tmdb_from_path' ) ) {
		return array();
	}
	$tmdb = abh_library_tmdb_from_path( $path );
	if ( $tmdb === '' ) {
		foreach ( abh_movie_path_candidates( $path ) as $cand ) {
			$tmdb = abh_library_tmdb_from_path( $cand );
			if ( $tmdb !== '' ) {
				break;
			}
		}
	}
	return function_exists( 'abh_library_ids_for_tmdb' ) ? abh_library_ids_for_tmdb( get_current_user_id(), $tmdb ) : array();
}
}

if ( ! function_exists( 'abh_library_journal_form_markup' ) ) {
function abh_library_journal_form_markup( $row = null, $context = 'add' ) {
	$watched = $row && ! empty( $row['watched'] );
	$rating  = $row && $row['rating'] ? (int) $row['rating'] : 0;
	$notes   = $row ? (string) $row['notes'] : '';
	$formats    = $row && is_array( $row['formats'] ) ? $row['formats'] : array();
	$choices    = function_exists( 'abh_library_format_choices' ) ? abh_library_format_choices() : array();
	$other_text = function_exists( 'abh_library_other_format_text' ) ? abh_library_other_format_text( $formats ) : '';
	$has_other  = $other_text !== '' || in_array( 'Other', $formats, true );
	$id         = $row ? (int) $row['id'] : 0;
	$html    = '<form class="abh-library-journal' . ( $watched ? ' is-watched' : '' ) . '" data-context="' . esc_attr( $context ) . '" data-entry-id="' . esc_attr( (string) $id ) . '">';
	$html   .= '<label class="abh-library-watched"><input type="checkbox" name="watched" value="1"' . ( $watched ? ' checked' : '' ) . ' /> Watched</label>';
	$html   .= '<div class="abh-library-watched-fields"' . ( $watched ? '' : ' hidden' ) . '>';
	$star_svg = function_exists( 'abh_star_svg' ) ? abh_star_svg() : '<svg viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="m10 .5 2.64 6.36 6.87.55-5.23 4.48 1.6 6.7L10 15l-5.88 3.59 1.6-6.7L.49 7.41l6.86-.55L10 .5Z"/></svg>';
	$html   .= '<fieldset class="abh-library-rating"><legend>Rating</legend>';
	$html   .= '<div class="abh-library-stars" role="radiogroup" aria-label="Rating">';
	$html   .= '<input type="hidden" name="rating" value="' . ( $rating >= 1 ? esc_attr( (string) $rating ) : '' ) . '" />';
	for ( $i = 1; $i <= 5; $i++ ) {
		$on      = $rating >= $i ? ' is-on' : '';
		$checked = $rating === $i ? 'true' : 'false';
		$label   = $i === 1 ? '1 star' : $i . ' stars';
		$html   .= '<button type="button" class="abh-library-star' . $on . '" role="radio" data-rating="' . $i . '" aria-label="' . esc_attr( $label ) . '" aria-checked="' . $checked . '">' . $star_svg . '</button>';
	}
	$html .= '</div>';
	$html .= '<button type="button" class="abh-library-rating-clear"' . ( $rating < 1 ? ' hidden' : '' ) . '>Clear</button>';
	$html .= '</fieldset>';
	$html .= '<label class="abh-library-notes">Notes<textarea name="notes" rows="3" maxlength="1000" placeholder="Optional">' . esc_textarea( $notes ) . '</textarea></label>';
	$html .= '<fieldset class="abh-library-formats"><legend>Format</legend>';
	foreach ( $choices as $choice ) {
		if ( $choice === 'Other' ) {
			$html .= '<div class="abh-library-format-other">';
			$html .= '<label><input type="checkbox" name="formats[]" value="Other"' . ( $has_other ? ' checked' : '' ) . ' /> Other</label>';
			$html .= '<input type="text" name="format_other" class="abh-library-other-input" maxlength="80" placeholder="Other format" value="' . esc_attr( $other_text ) . '" />';
			$html .= '</div>';
			continue;
		}
		$html .= '<label><input type="checkbox" name="formats[]" value="' . esc_attr( $choice ) . '"' . ( in_array( $choice, $formats, true ) ? ' checked' : '' ) . ' /> ' . esc_html( $choice ) . '</label>';
	}
	$html .= '</fieldset>';
	$html .= '</div>';
	$html .= '<p class="abh-journal-error" hidden role="alert"></p>';
	$html .= '<button type="submit" class="frm_submit button">' . ( $context === 'edit' ? 'Save' : 'Add to Library' ) . '</button>';
	$html .= '</form>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_actions_markup' ) ) {
function abh_library_actions_markup() {
	if ( ! is_user_logged_in() ) {
		$add = '<button type="button" class="frm_submit button abh-library-login">Add to Library</button>';
		return '<div class="abh-library-actions is-ready"><span class="abh-library-add-wrap">' . $add . "</span></div>";
	}
	$entry_url = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	$tmdb      = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	if ( $tmdb !== '' && function_exists( 'abh_library_get_by_tmdb' ) ) {
		$row = abh_library_get_by_tmdb( get_current_user_id(), $tmdb );
		if ( $row && ! empty( $row['id'] ) && function_exists( 'abh_library_entry_url' ) ) {
			$entry_url = abh_library_entry_url( $row['id'] );
		}
	}
	$add    = '<button type="button" class="frm_submit button abh-library-add">Add to Library</button>';
	$button = '<button type="button" class="frm_submit button abh-remove-library">Remove from Library</button>';
	$visit  = '<a class="frm_submit button abh-visit-library" href="' . esc_url( $entry_url ) . '">View Library Entry</a>';
	return '<div class="abh-library-actions"><span class="abh-library-add-wrap">' . $add . '</span><span class="abh-library-remove-wrap" hidden>' . $button . $visit . "</span></div>";
}
}

add_action( "wp_ajax_abh_library_status", function () {
	check_ajax_referer( "abh_library", "nonce" );
	if ( ! is_user_logged_in() ) {
		wp_send_json_success( array( "in_library" => false ) );
	}
	$path = isset( $_POST["path"] ) ? wp_unslash( $_POST["path"] ) : "";
	$ids  = abh_library_entry_ids_for_path( $path );
	$entry_id = ! empty( $ids ) ? (int) $ids[0] : 0;
	wp_send_json_success(
		array(
			"in_library" => $entry_id > 0,
			"entry_id"   => $entry_id,
			"entry_url"  => $entry_id && function_exists( "abh_library_entry_url" ) ? abh_library_entry_url( $entry_id ) : "",
		)
	);
} );

add_action( "wp_ajax_abh_remove_from_library", function () {
	check_ajax_referer( "abh_library", "nonce" );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( "message" => "Please sign in." ), 401 );
	}

	$ids = array();
	$entry_id = isset( $_POST["entry_id"] ) ? absint( $_POST["entry_id"] ) : 0;
	if ( $entry_id ) {
		$row = function_exists( 'abh_library_get' ) ? abh_library_get( $entry_id, get_current_user_id() ) : null;
		if ( ! $row ) {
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
		abh_library_delete_row( $id, get_current_user_id() );
	}
	wp_send_json_success( array( "removed" => count( $ids ) ) );
} );

add_action(
	'wp_ajax_abh_save_library',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$tmdb     = isset( $_POST['tmdb_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb_id'] ) ) : '';
		if ( $entry_id ) {
			$owned = function_exists( 'abh_library_get' ) ? abh_library_get( $entry_id, get_current_user_id() ) : null;
			if ( ! $owned ) {
				wp_send_json_error( array( 'message' => 'Journal entry not found.' ), 404 );
			}
			$tmdb = $owned['tmdb_id'];
		}
		if ( $tmdb === '' && ! empty( $_POST['path'] ) ) {
			$tmdb = function_exists( 'abh_library_tmdb_from_path' ) ? abh_library_tmdb_from_path( wp_unslash( $_POST['path'] ) ) : '';
		}
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( $tmdb === '' ) {
			error_log( 'abh_save_library: missing movie for path=' . ( isset( $_POST['path'] ) ? wp_unslash( $_POST['path'] ) : '' ) . ' entry_id=' . $entry_id );
			wp_send_json_error( array( 'message' => 'Missing movie. Reload the page and try again.' ), 400 );
		}
		$watched = ! empty( $_POST['watched'] );
		$formats = array();
		if ( $watched && isset( $_POST['formats'] ) ) {
			$raw = wp_unslash( $_POST['formats'] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$formats = is_array( $try ) ? $try : array_map( 'trim', explode( ',', $raw ) );
			} elseif ( is_array( $raw ) ) {
				$formats = $raw;
			}
		}
		$other_text = $watched && isset( $_POST['format_other'] ) ? sanitize_text_field( wp_unslash( $_POST['format_other'] ) ) : '';
		if ( $other_text !== '' && in_array( 'Other', $formats, true ) ) {
			$formats[] = $other_text;
		}
		$row = abh_library_save(
			get_current_user_id(),
			array(
				'tmdb_id' => $tmdb,
				'rating'  => $watched && isset( $_POST['rating'] ) ? wp_unslash( $_POST['rating'] ) : '',
				'notes'   => $watched && isset( $_POST['notes'] ) ? wp_unslash( $_POST['notes'] ) : '',
				'watched' => $watched,
				'formats' => $formats,
			)
		);
		if ( is_wp_error( $row ) ) {
			error_log( 'abh_save_library: ' . $row->get_error_message() );
			wp_send_json_error( array( 'message' => $row->get_error_message() ), 500 );
		}
		wp_send_json_success(
			array(
				'item' => function_exists( 'abh_library_item_payload' ) ? abh_library_item_payload( $row ) : $row,
			)
		);
	}
);

add_action(
	'wp_ajax_abh_library_entry',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$id  = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$row = $id ? abh_library_enrich( abh_library_get( $id, get_current_user_id() ) ) : null;
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => 'Not found.' ), 404 );
		}
		wp_send_json_success( array( 'item' => abh_library_item_payload( $row ) ) );
	}
);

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
}, 20 );

add_action( "wp_footer", function () {
	if ( ! is_user_logged_in() ) {
		return;
	}
	if ( ! is_singular( "movie" ) && ! is_page( abh_library_pages() ) ) {
		return;
	}
	$ajax  = admin_url( "admin-ajax.php" );
	$nonce = wp_create_nonce( "abh_library" );
	$tmdb  = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	?>
<style>
.logged-in .abh-library-actions:not(.is-ready) .abh-library-add-wrap,
.logged-in .abh-library-actions:not(.is-ready) .abh-library-remove-wrap { visibility: hidden; }
.abh-library-watched-fields[hidden]{display:none!important;}
.abh-journal-error{margin:0;color:#b42318;font-size:0.9rem;}
.abh-journal-error[hidden]{display:none!important;}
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
<div id="abh-library-journal-modal" class="abh-confirm abh-journal-modal" hidden>
  <div class="abh-confirm-card abh-journal-card" role="dialog" aria-modal="true" aria-labelledby="abh-journal-title">
    <button type="button" class="abh-confirm-close" aria-label="Close">&times;</button>
    <h2 id="abh-journal-title">Add to Library</h2>
    <?php echo abh_library_journal_form_markup( null, 'add' ); ?>
  </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var title = document.querySelector(".saved-movie-details .movie-title");
  if (title && document.body.classList.contains("library-entry")) {
    var name = title.innerText.replace(/\s+/g, " ").trim();
    if (name) document.title = name + " | Anywhere But Hollywood";
  }
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  var pageTmdb = <?php echo wp_json_encode( $tmdb ); ?>;
  var dialog = document.getElementById("abh-remove-confirm");
  var journalModal = document.getElementById("abh-library-journal-modal");
  var pendingBtn = null;

  function setLibraryState(inLibrary, entryUrl) {
    var addWrap = document.querySelector(".abh-library-add-wrap");
    var removeWrap = document.querySelector(".abh-library-remove-wrap");
    var box = document.querySelector(".abh-library-actions");
    var visit = document.querySelector(".abh-visit-library");
    if (addWrap) addWrap.hidden = !!inLibrary;
    if (removeWrap) removeWrap.hidden = !inLibrary;
    if (visit && entryUrl) visit.setAttribute("href", entryUrl);
    if (box) box.classList.add("is-ready");
  }

  function closeJournal() {
    if (journalModal) journalModal.hidden = true;
    document.body.style.overflow = "";
  }

  function syncWatchedFields(form) {
    if (!form) return;
    var watched = form.querySelector('input[name="watched"]');
    var extra = form.querySelector(".abh-library-watched-fields");
    var on = !!(watched && watched.checked);
    if (extra) extra.hidden = !on;
    form.classList.toggle("is-watched", on);
  }

  function journalRatingValue(form) {
    var input = form ? form.querySelector('input[name="rating"]') : null;
    var n = input && input.value ? parseInt(input.value, 10) : 0;
    return n >= 1 && n <= 5 ? n : 0;
  }

  function paintJournalStars(form, hover) {
    if (!form) return;
    var value = journalRatingValue(form);
    var preview = hover == null ? value : (parseInt(hover, 10) || 0);
    form.querySelectorAll(".abh-library-star").forEach(function (btn) {
      var n = parseInt(btn.getAttribute("data-rating"), 10);
      var filled = hover == null ? n <= value : n <= preview;
      btn.classList.toggle("is-on", filled);
      btn.classList.toggle("is-hover", hover != null && n <= preview);
      btn.setAttribute("aria-checked", n === value ? "true" : "false");
    });
    var clear = form.querySelector(".abh-library-rating-clear");
    if (clear) clear.hidden = value < 1;
  }

  function setJournalRating(form, rating) {
    if (!form) return;
    var n = parseInt(rating, 10) || 0;
    if (n < 1 || n > 5) n = 0;
    var input = form.querySelector('input[name="rating"]');
    if (input) input.value = n ? String(n) : "";
    paintJournalStars(form, null);
  }

  function fillJournal(item, context) {
    if (!journalModal) return;
    var form = journalModal.querySelector("form.abh-library-journal");
    var heading = document.getElementById("abh-journal-title");
    if (heading) heading.textContent = context === "edit" ? "Edit Journal" : "Add to Library";
    if (!form) return;
    form.setAttribute("data-context", context || "add");
    form.setAttribute("data-entry-id", item && item.entry_id ? String(item.entry_id) : "");
    form.setAttribute("data-tmdb-id", item && item.tmdb ? String(item.tmdb) : "");
    var err = form.querySelector(".abh-journal-error");
    if (err) {
      err.hidden = true;
      err.textContent = "";
    }
    var watched = form.querySelector('input[name="watched"]');
    if (watched) watched.checked = !!(item && item.watched);
    setJournalRating(form, item && item.rating ? item.rating : 0);
    var notes = form.querySelector('textarea[name="notes"]');
    if (notes) notes.value = item && item.notes ? item.notes : "";
    var standard = { Theatrical: 1, DVD: 1, "Blu-Ray": 1, "4K UHD": 1, "Digital File": 1, Streaming: 1, "Broadcast/Cable": 1 };
    var selected = {};
    var otherText = "";
    (item && item.formats ? item.formats : []).forEach(function (fmt) {
      if (fmt === "Other") {
        selected.Other = true;
      } else if (standard[fmt]) {
        selected[fmt] = true;
      } else if (fmt) {
        selected.Other = true;
        otherText = fmt;
      }
    });
    form.querySelectorAll('input[name="formats[]"]').forEach(function (box) {
      box.checked = !!selected[box.value];
    });
    var otherInput = form.querySelector('input[name="format_other"]');
    if (otherInput) otherInput.value = otherText;
    var submit = form.querySelector("button[type=submit]");
    if (submit) submit.textContent = context === "edit" ? "Save" : "Add to Library";
    syncWatchedFields(form);
  }

  function openJournal(context, item) {
    fillJournal(item || null, context || "add");
    if (!journalModal) return;
    journalModal.hidden = false;
    document.body.style.overflow = "hidden";
  }

  if (journalModal) {
    journalModal.addEventListener("click", function (e) {
      if (e.target === journalModal || e.target.closest(".abh-confirm-close")) {
        e.preventDefault();
        closeJournal();
      }
    });
    var journalForm = journalModal.querySelector("form.abh-library-journal");
    if (journalForm) {
      journalForm.addEventListener("change", function (e) {
        if (e.target && e.target.name === "watched") {
          syncWatchedFields(journalForm);
        }
      });
      journalForm.addEventListener("click", function (e) {
        var star = e.target.closest(".abh-library-star");
        if (star) {
          e.preventDefault();
          var next = parseInt(star.getAttribute("data-rating"), 10) || 0;
          setJournalRating(journalForm, next === journalRatingValue(journalForm) ? 0 : next);
          return;
        }
        if (e.target.closest(".abh-library-rating-clear")) {
          e.preventDefault();
          setJournalRating(journalForm, 0);
        }
      });
      var starGroup = journalForm.querySelector(".abh-library-stars");
      if (starGroup) {
        starGroup.addEventListener("mouseover", function (e) {
          var star = e.target.closest(".abh-library-star");
          if (star) paintJournalStars(journalForm, star.getAttribute("data-rating"));
        });
        starGroup.addEventListener("mouseleave", function () {
          paintJournalStars(journalForm, null);
        });
      }
      journalForm.addEventListener("submit", function (e) {
        e.preventDefault();
        var err = journalForm.querySelector(".abh-journal-error");
        function showJournalError(msg) {
          if (!err) return;
          err.textContent = msg || "Could not save journal.";
          err.hidden = false;
        }
        if (err) {
          err.hidden = true;
          err.textContent = "";
        }
        var body = new URLSearchParams();
        body.set("action", "abh_save_library");
        body.set("nonce", nonce);
        body.set("path", window.location.pathname);
        var entryId = journalForm.getAttribute("data-entry-id") || "";
        if (!entryId) {
          var pathMatch = window.location.pathname.match(/\/entry\/(\d+)/);
          if (pathMatch) entryId = pathMatch[1];
        }
        if (entryId) body.set("entry_id", entryId);
        var tmdb = journalForm.getAttribute("data-tmdb-id") || pageTmdb || "";
        if (tmdb) body.set("tmdb_id", tmdb);
        var watched = journalForm.querySelector('input[name="watched"]');
        var isWatched = !!(watched && watched.checked);
        if (isWatched) body.set("watched", "1");
        var rating = journalForm.querySelector('input[name="rating"]');
        var notes = journalForm.querySelector('textarea[name="notes"]');
        var formats = [];
        if (isWatched) {
          body.set("rating", rating ? rating.value : "");
          body.set("notes", notes ? notes.value : "");
          journalForm.querySelectorAll('input[name="formats[]"]:checked').forEach(function (box) {
            formats.push(box.value);
          });
          var otherInput = journalForm.querySelector('input[name="format_other"]');
          if (otherInput) body.set("format_other", otherInput.value);
        } else {
          body.set("rating", "");
          body.set("notes", "");
        }
        body.set("formats", JSON.stringify(formats));
        var submit = journalForm.querySelector("button[type=submit]");
        if (submit) submit.disabled = true;
        fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) {
          return res.json().then(function (data) {
            return { ok: res.ok, data: data };
          }).catch(function () {
            return { ok: false, data: { success: false, data: { message: "Could not save journal." } } };
          });
        }).then(function (result) {
          if (submit) submit.disabled = false;
          var data = result.data;
          if (!data || !data.success) {
            var msg = data && data.data && data.data.message ? data.data.message : "Could not save journal.";
            showJournalError(msg);
            return;
          }
          closeJournal();
          if (document.body.classList.contains("library-entry")) {
            window.location.reload();
            return;
          }
          var item = data.data && data.data.item ? data.data.item : null;
          setLibraryState(true, item && item.entry_url ? item.entry_url : "");
        }).catch(function () {
          if (submit) submit.disabled = false;
          showJournalError("Could not save journal.");
        });
      });
    }
  }

  document.addEventListener("click", function (e) {
    var addBtn = e.target.closest(".abh-library-add");
    if (addBtn) {
      e.preventDefault();
      openJournal("add", null);
      return;
    }
    var editBtn = e.target.closest(".abh-library-edit");
    if (!editBtn) return;
    e.preventDefault();
    var entryId = editBtn.getAttribute("data-entry-id") || "";
    if (!entryId) {
      var editMatch = window.location.pathname.match(/\/entry\/(\d+)/);
      if (editMatch) entryId = editMatch[1];
    }
    if (!entryId) {
      openJournal("edit", null);
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "abh_library_entry");
    body.set("nonce", nonce);
    body.set("entry_id", entryId);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      var item = data && data.success && data.data ? data.data.item : null;
      openJournal("edit", item || { entry_id: parseInt(entryId, 10) || 0 });
    }).catch(function () {
      openJournal("edit", { entry_id: parseInt(entryId, 10) || 0 });
    });
  });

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
      var payload = data && data.success && data.data ? data.data : null;
      setLibraryState(
        !!(payload && payload.in_library),
        payload && payload.entry_url ? payload.entry_url : ""
      );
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
    if (e.key !== "Escape") return;
    if (dialog && !dialog.hidden) closeConfirm();
    if (journalModal && !journalModal.hidden) closeJournal();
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

add_filter( "registration_redirect", function ( $redirect ) {
	if ( empty( $_REQUEST["redirect_to"] ) ) {
		return $redirect;
	}
	return wp_validate_redirect( wp_unslash( $_REQUEST["redirect_to"] ), $redirect );
} );

add_action( "register_form", function () {
	if ( empty( $_REQUEST["redirect_to"] ) ) {
		return;
	}
	echo '<input type="hidden" name="redirect_to" value="' . esc_attr( wp_unslash( $_REQUEST["redirect_to"] ) ) . '" />';
} );

add_action( "wp_footer", function () {
	if ( is_user_logged_in() || is_admin() ) {
		return;
	}
	$here = home_url( "/" );
	if ( ! empty( $_SERVER["REQUEST_URI"] ) ) {
		$here = home_url( wp_unslash( $_SERVER["REQUEST_URI"] ) );
	}
	$login    = wp_login_url( $here );
	$register = get_permalink( 2112 );
	$register = $register ? add_query_arg( "redirect_to", rawurlencode( $here ), $register ) : add_query_arg( "redirect_to", rawurlencode( $here ), wp_registration_url() );
	$facebook = shortcode_exists( "nextend_social_login" ) ? do_shortcode( "[nextend_social_login]" ) : "";
	$title    = "Add to your library";
	$copy     = "Create a free account to save movies with notes, ratings, and where you watched them.";
	if ( is_singular( "movie" ) && function_exists( "abh_movie_cf" ) ) {
		$name = abh_movie_cf( "movie_name" );
		if ( $name !== "" ) {
			$copy = sprintf( "Save %s to your library with notes, ratings, and where you watched it.", $name );
		}
	}
	?>
<div id="abh-login-prompt" class="abh-confirm" hidden>
  <div class="abh-confirm-card abh-login-card" role="dialog" aria-modal="true" aria-labelledby="abh-login-title">
    <button type="button" class="abh-confirm-close" aria-label="Close">&times;</button>
    <p class="abh-login-title" id="abh-login-title"><?php echo esc_html( $title ); ?></p>
    <p class="abh-login-copy"><?php echo esc_html( $copy ); ?></p>
    <?php if ( $facebook !== "" ) : ?>
    <div class="abh-login-social"><?php echo $facebook; ?></div>
    <p class="abh-login-divider">or</p>
    <?php endif; ?>
    <p class="abh-login-links">
      <a href="<?php echo esc_url( $login ); ?>">Sign in with email</a>
      <a href="<?php echo esc_url( $register ); ?>">Create account</a>
    </p>
  </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var prompt = document.getElementById("abh-login-prompt");
  if (!prompt) return;
  function closePrompt() {
    prompt.hidden = true;
    document.body.style.overflow = "";
  }
  var titleEl = document.getElementById("abh-login-title");
  var copyEl = prompt.querySelector(".abh-login-copy");
  var origTitle = titleEl ? titleEl.textContent : "";
  var origCopy = copyEl ? copyEl.textContent : "";
  function openPrompt(e) {
    if (e) e.preventDefault();
    var gate = e && e.target && e.target.closest ? e.target.closest(".abh-login-gate") : null;
    if (titleEl) titleEl.textContent = (gate && gate.getAttribute("data-login-title")) || origTitle;
    if (copyEl) copyEl.textContent = (gate && gate.getAttribute("data-login-copy")) || origCopy;
    prompt.hidden = false;
    document.body.style.overflow = "hidden";
  }
  function isLibraryGate(el) {
    if (!el || !el.closest) return false;
    if (el.closest(".abh-library-login")) return true;
    if (el.closest(".abh-login-gate")) return true;
    if (el.closest("form.library-search")) return true;
    if (el.id === "library-search") return true;
    return false;
  }
  document.addEventListener("click", function (e) {
    if (isLibraryGate(e.target)) {
      openPrompt(e);
      return;
    }
    if (e.target === prompt || e.target.closest("#abh-login-prompt .abh-confirm-close")) {
      e.preventDefault();
      closePrompt();
    }
  });
  document.addEventListener("submit", function (e) {
    if (isLibraryGate(e.target)) openPrompt(e);
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && !prompt.hidden) closePrompt();
  });
});
</script>
	<?php
}, 99 );
