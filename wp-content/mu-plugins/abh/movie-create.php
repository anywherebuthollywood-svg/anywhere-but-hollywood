<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form 6 (Movie Details) header search is UI only. New movie pages are
 * created/found by TMDB id via abh_ensure_movie_page_from_tmdb(), not the
 * Formidable Create Post action. Guests may create the CPT (author 4);
 * library add still requires login.
 */
function abh_movie_details_tmdb_from_values( $values ) {
	$fid = function_exists( 'abh_frm_field_id' ) ? abh_frm_field_id( 'tmdb_id' ) : 53;
	if ( isset( $values['item_meta'][ $fid ] ) ) {
		$raw = $values['item_meta'][ $fid ];
	} elseif ( isset( $values['item_meta'][53] ) ) {
		$raw = $values['item_meta'][53];
	} else {
		return '';
	}
	$raw = trim( sanitize_text_field( (string) $raw ) );
	return function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $raw ) : $raw;
}

add_filter(
	'frm_validate_entry',
	function ( $errors, $values ) {
		if ( (int) $values['form_id'] !== abh_frm_form_id( 'movie-details' ) ) {
			return $errors;
		}

		$is_edit = ! empty( $values['id'] );
		$tmdb_id = abh_movie_details_tmdb_from_values( $values );

		if ( ! $is_edit && $tmdb_id === '' ) {
			$errors[ 'field' . abh_frm_field_id( 'tmdb_id' ) ] = 'Please select a movie before submitting.';
			return $errors;
		}

		if ( ! $is_edit && $tmdb_id !== '' ) {
			$post_id = function_exists( 'abh_ensure_movie_page_from_tmdb' ) ? abh_ensure_movie_page_from_tmdb( $tmdb_id ) : 0;
			if ( $post_id ) {
				$url = get_permalink( $post_id );
				if ( $url ) {
					wp_safe_redirect( $url );
					exit;
				}
			}
			$errors[ 'field' . abh_frm_field_id( 'tmdb_id' ) ] = 'Could not load that movie. Please try again.';
		}

		return $errors;
	},
	9,
	2
);

add_filter(
	'frm_post_taxonomy',
	function ( $post, $entry, $form ) {
		if ( (int) $form->id !== abh_frm_form_id( 'movie-details' ) ) {
			return $post;
		}
		if ( ! empty( $entry->metas[ abh_frm_field_id( 'tmdb_id' ) ] ) ) {
			$post['post_name'] = sanitize_title( $entry->metas[ abh_frm_field_id( 'tmdb_id' ) ] );
		}
		return $post;
	},
	10,
	3
);

add_filter(
	'frm_new_post',
	function ( $post ) {
		if ( ( isset( $post['post_type'] ) ? $post['post_type'] : '' ) !== 'movie' ) {
			return $post;
		}
		if ( empty( $post['post_author'] ) ) {
			$post['post_author'] = 4;
		}
		$post['comment_status'] = 'open';
		return $post;
	},
	10,
	1
);

add_filter(
	'frm_skip_form_action',
	function ( $skip, $args ) {
		if ( ! empty( $skip ) ) {
			return $skip;
		}
		$action = isset( $args['action'] ) ? $args['action'] : null;
		$form   = isset( $args['form'] ) ? $args['form'] : null;
		if ( ! $action || ! $form ) {
			return $skip;
		}
		if ( (int) $form->id !== abh_frm_form_id( 'movie-details' ) ) {
			return $skip;
		}
		$excerpt = isset( $action->post_excerpt ) ? $action->post_excerpt : '';
		if ( $excerpt === 'email' || $excerpt === 'wppost' ) {
			return true;
		}
		return $skip;
	},
	10,
	2
);

function abh_ajax_ensure_movie() {
	check_ajax_referer( 'abh_ensure_movie', 'nonce' );
	$tmdb_id = isset( $_POST['tmdb_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb_id'] ) ) : '';
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : $tmdb_id;
	if ( $tmdb_id === '' || ! function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		wp_send_json_error( array( 'message' => 'Please select a movie.' ), 400 );
	}
	$post_id = abh_ensure_movie_page_from_tmdb( $tmdb_id );
	if ( ! $post_id ) {
		wp_send_json_error( array( 'message' => 'Could not load that movie.' ), 500 );
	}
	$url = get_permalink( $post_id );
	if ( ! $url ) {
		wp_send_json_error( array( 'message' => 'Could not load that movie.' ), 500 );
	}
	wp_send_json_success(
		array(
			'post_id' => (int) $post_id,
			'url'     => $url,
		)
	);
}

add_action( 'wp_ajax_abh_ensure_movie', 'abh_ajax_ensure_movie' );
add_action( 'wp_ajax_nopriv_abh_ensure_movie', 'abh_ajax_ensure_movie' );

add_action(
	'wp_footer',
	function () {
		if ( is_admin() ) {
			return;
		}
		$ajax  = admin_url( 'admin-ajax.php' );
		$nonce = wp_create_nonce( 'abh_ensure_movie' );
		?>
<script>
(function () {
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  var pending = '';

  function tmdbField() {
    return document.querySelector('#frm_form_6_container #field_tmdb_id');
  }

  function isMovieSearchForm(el) {
    if (!el || !el.closest) return false;
    return !!el.closest('#frm_form_6_container');
  }

  function ensureAndGo(tmdbId) {
    tmdbId = String(tmdbId || '').replace(/\D/g, '');
    if (!tmdbId || tmdbId === pending) return;
    pending = tmdbId;
    var body = new URLSearchParams();
    body.set('action', 'abh_ensure_movie');
    body.set('nonce', nonce);
    body.set('tmdb_id', tmdbId);
    fetch(ajax, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (data && data.success && data.data && data.data.url) {
        window.location.href = data.data.url;
        return;
      }
      pending = '';
    }).catch(function () {
      pending = '';
    });
  }

  function watchTmdbField() {
    var field = tmdbField();
    if (!field || field.getAttribute('data-abh-ensure-watch')) return;
    field.setAttribute('data-abh-ensure-watch', '1');
    var last = field.value;
    setInterval(function () {
      var next = field.value;
      if (next && next !== last && /^\d+$/.test(next)) {
        last = next;
        ensureAndGo(next);
      }
    }, 250);
  }

  document.addEventListener('submit', function (e) {
    if (!isMovieSearchForm(e.target)) return;
    var field = tmdbField();
    var tmdbId = field ? field.value : '';
    if (!tmdbId || !/^\d+$/.test(tmdbId)) return;
    e.preventDefault();
    e.stopPropagation();
    ensureAndGo(tmdbId);
  }, true);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', watchTmdbField);
  } else {
    watchTmdbField();
  }
  setTimeout(watchTmdbField, 500);
})();
</script>
		<?php
	},
	80
);
