<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Header search is a custom form (abh-movie-search). New movie pages are
 * created/found by TMDB id via abh_ensure_movie_page_from_tmdb(). Guests may
 * create the CPT (author 4); adding to the library still requires login.
 */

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
	if ( $source === 'search' && $signed_in && function_exists( 'abh_social_log_search' ) ) {
		abh_social_log_search( get_current_user_id(), (int) $post_id, $tmdb_id );
	}
	// Selecting a film for a writeup is the moment its beats earn their keep:
	// the response carries the copy of them below, so the editor reads what the
	// draft will work from while composing, and the draft that follows finds a
	// set that is already level rather than paying for the reduction itself.
	// Catalog creation is deliberately outside this. The search door is public,
	// so a film a visitor only browsed would spend a token for nothing, and a
	// signed-out caller must not be able to ask for one at all.
	$plot_html = '';
	if ( $source === 'draft'
		&& function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup()
		&& function_exists( 'abh_claude_plot_facts_html' ) ) {
		if ( function_exists( 'abh_claude_seed_plot_facts' )
			&& apply_filters( 'abh_claude_plot_seed_on_pick', true, (int) $post_id ) ) {
			abh_claude_seed_plot_facts( (int) $post_id );
		}
		$plot_html = abh_claude_plot_facts_html( (int) $post_id, '', false );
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
			'plot_html'   => $plot_html,
		)
	);
}

add_action( 'wp_ajax_abh_ensure_movie', 'abh_ajax_ensure_movie' );
add_action( 'wp_ajax_nopriv_abh_ensure_movie', 'abh_ajax_ensure_movie' );
