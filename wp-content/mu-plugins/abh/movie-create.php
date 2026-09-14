<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ---------------------------------------------------------------------------
 * FORMIDABLE MOVIE DETAILS — DUPLICATE PREVENTION + VALIDATION + REDIRECT
 * ---------------------------------------------------------------------------
 */
add_filter('frm_validate_entry', function($errors, $values){
    // Only for Movie Details form
    if ( (int) $values["form_id"] !== abh_frm_form_id( "movie-details" ) ) return $errors;

    $is_edit = !empty($values['id']); // entry ID exists → editing

    // TMDB ID field
    $tmdb_id = isset($values["item_meta"][ abh_frm_field_id( "tmdb_id" ) ]) ? trim(sanitize_text_field($values["item_meta"][ abh_frm_field_id( "tmdb_id" ) ])) : '';

    // Require TMDB ID only on NEW submissions
    if (!$is_edit && empty($tmdb_id)) {
        $errors[ "field" . abh_frm_field_id( "tmdb_id" ) ] = 'Please select a movie before submitting.';
        return $errors;
    }

    // Duplicate check ONLY on NEW submissions
    if (!$is_edit) {
        $existing_post = get_page_by_path($tmdb_id, OBJECT, 'movie');

        if ($existing_post) {
            // Send user to existing post
            wp_redirect(get_permalink($existing_post->ID));
            exit;
        }
    }

    return $errors;
}, 9, 2);



/**
 * 3️⃣ ENFORCE TMDB ID AS SLUG (prevents "-2" suffixes)
 */
add_filter('frm_post_taxonomy', function($post, $entry, $form) {
    if ((int) $form->id !== abh_frm_form_id( "movie-details" )) return $post;

    if (!empty($entry->metas[ abh_frm_field_id( "tmdb_id" ) ])) {
        $post['post_name'] = sanitize_title($entry->metas[ abh_frm_field_id( "tmdb_id" ) ]);
    }

    return $post;
}, 10, 3);

add_filter(
	"frm_new_post",
	function ( $post ) {
		if ( ( $post["post_type"] ?? "" ) !== "movie" ) {
			return $post;
		}
		if ( empty( $post["post_author"] ) ) {
			$post["post_author"] = 4;
		}
		$post["comment_status"] = "open";
		return $post;
	},
	10,
	1
);

add_filter(
	"frm_skip_form_action",
	function ( $skip, $args ) {
		if ( ! empty( $skip ) ) {
			return $skip;
		}
		$action = isset( $args["action"] ) ? $args["action"] : null;
		$form   = isset( $args["form"] ) ? $args["form"] : null;
		if ( ! $action || ! $form ) {
			return $skip;
		}
		if ( (int) $form->id === abh_frm_form_id( "movie-details" ) && $action->post_excerpt === "email" ) {
			return true;
		}
		return $skip;
	},
	10,
	2
);
