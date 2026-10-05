<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Header search is a custom form (abh-movie-search). New movie pages are
 * created/found by TMDB id via abh_ensure_movie_page_from_tmdb(), not the
 * Formidable Create Post action. Guests may create the CPT (author 4);
 * library add still requires login. Form 6 intercepts remain as a safety
 * net if that form is ever re-published.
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

function abh_movie_id_if_exists( $tmdb_id ) {
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $tmdb_id === '' ) {
		return 0;
	}
	if ( function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$have = (int) abh_movie_post_id_from_tmdb( $tmdb_id );
		if ( $have > 0 ) {
			return $have;
		}
	}
	$by_path = get_page_by_path( $tmdb_id, OBJECT, 'movie' );
	return $by_path ? (int) $by_path->ID : 0;
}

function abh_credit_search_created_movie( $post_id, $user_id ) {
	$post_id = (int) $post_id;
	$user_id = (int) $user_id;
	if ( $post_id < 1 || $user_id < 1 ) {
		return;
	}
	if ( (string) get_post_meta( $post_id, 'abh_search_created_by', true ) !== '' ) {
		return;
	}
	update_post_meta( $post_id, 'abh_search_created_by', $user_id );
}

function abh_ajax_ensure_movie() {
	check_ajax_referer( 'abh_ensure_movie', 'nonce' );
	$tmdb_id = isset( $_POST['tmdb_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb_id'] ) ) : '';
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : $tmdb_id;
	if ( $tmdb_id === '' || ! function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		wp_send_json_error( array( 'message' => 'Please select a movie.' ), 400 );
	}
	$source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
	$signed_in = is_user_logged_in();
	$before    = abh_movie_id_if_exists( $tmdb_id );
	// A page first opened from a signed-out search belongs to nobody, so it is
	// left without an author: the movie list then reads "Anonymous" rather than
	// naming the shared site account. A signed-in searcher keeps 4 as before.
	$post_id = abh_ensure_movie_page_from_tmdb( $tmdb_id, $signed_in ? 4 : 0 );
	if ( ! $post_id ) {
		wp_send_json_error( array( 'message' => 'Could not load that movie.' ), 500 );
	}
	$url = get_permalink( $post_id );
	if ( ! $url ) {
		wp_send_json_error( array( 'message' => 'Could not load that movie.' ), 500 );
	}
	if ( $source === 'search' && $before < 1 && (int) $post_id > 0 && $signed_in ) {
		abh_credit_search_created_movie( (int) $post_id, get_current_user_id() );
	}
	// Suggest categories for the Compose checkboxes without recording them.
	// Prefer categories already saved on the movie (from a prior publish); otherwise
	// compute a TMDB guess that stays in memory until the writeup is published/scheduled.
	$cats = function_exists( 'abh_movie_core_category_slugs_for' )
		? abh_movie_core_category_slugs_for( (int) $post_id )
		: array();
	if ( empty( $cats ) && function_exists( 'abh_tmdb_guess_category_slugs' ) && function_exists( 'abh_tmdb_movie_payload' ) ) {
		$details = abh_tmdb_movie_payload( $tmdb_id );
		if ( is_array( $details ) ) {
			$cats = abh_tmdb_guess_category_slugs( $details );
		}
	}
	$preview = '';
	if ( function_exists( 'abh_movie_needs_preview_link' ) && abh_movie_needs_preview_link( (int) $post_id ) ) {
		$preview = abh_movie_preview_url( (int) $post_id );
	}
	wp_send_json_success(
		array(
			'post_id'     => (int) $post_id,
			'url'         => $url,
			'preview_url' => $preview,
			'categories'  => array_values( $cats ),
		)
	);
}

add_action( 'wp_ajax_abh_ensure_movie', 'abh_ajax_ensure_movie' );
add_action( 'wp_ajax_nopriv_abh_ensure_movie', 'abh_ajax_ensure_movie' );
