<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_physical_archive_meta_key() {
	return "abh_physical_claude_archive";
}

function abh_physical_archive_get( $movie_id ) {
	$snap = get_post_meta( (int) $movie_id, abh_physical_archive_meta_key(), true );
	return is_array( $snap ) && ! empty( $snap["editions"] ) ? $snap : null;
}

function abh_physical_archive_movie( $movie_id, $label = "claude" ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return null;
	}
	$have = abh_physical_archive_get( $movie_id );
	if ( $have ) {
		return $have;
	}
	$rows = array();
	if ( function_exists( "abh_edition_list" ) ) {
		foreach ( abh_edition_list( $movie_id ) as $post ) {
			$fields           = function_exists( "abh_edition_fields_from_post" )
				? abh_edition_fields_from_post( $post->ID )
				: array();
			$fields["source"] = (string) get_post_meta( $post->ID, "abh_disc_source", true );
			$fields["id"]     = (int) $post->ID;
			$rows[]           = $fields;
		}
	}
	if ( ! $rows ) {
		return null;
	}
	$snap = array(
		"saved_at"   => time(),
		"label"      => sanitize_key( (string) $label ),
		"search_rev" => (string) get_post_meta( $movie_id, "abh_physical_search_rev", true ),
		"notes"      => (string) get_post_meta( $movie_id, "abh_fb_physical_notes", true ),
		"editions"   => $rows,
	);
	update_post_meta( $movie_id, abh_physical_archive_meta_key(), $snap );
	return $snap;
}

function abh_physical_restore_archive( $movie_id ) {
	$snap = abh_physical_archive_get( $movie_id );
	if ( ! $snap || ! function_exists( "abh_save_movie_editions" ) ) {
		return 0;
	}
	$rows = array();
	foreach ( (array) $snap["editions"] as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$row["id"] = 0;
		$rows[]    = $row;
	}
	$saved = abh_save_movie_editions( $movie_id, $rows );
	if ( isset( $snap["notes"] ) && function_exists( "abh_apply_physical_notes" ) ) {
		abh_apply_physical_notes( $movie_id, (string) $snap["notes"], "staff", false );
	}
	if ( ! empty( $snap["search_rev"] ) ) {
		update_post_meta( $movie_id, "abh_physical_search_rev", (string) $snap["search_rev"] );
	}
	return $saved;
}

function abh_physical_member_rows( $movie_id ) {
	$rows = array();
	if ( ! function_exists( "abh_edition_list" ) ) {
		return $rows;
	}
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		if ( (string) get_post_meta( $post->ID, "abh_disc_source", true ) !== "member" ) {
			continue;
		}
		$fields       = abh_edition_fields_from_post( $post->ID );
		$fields["id"] = (int) $post->ID;
		$rows[]       = $fields;
	}
	return $rows;
}

function abh_physical_save_catalog_editions( $movie_id, $editions ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( "abh_add_edition" ) ) {
		return 0;
	}
	$saved = 0;
	foreach ( (array) $editions as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$row["id"] = 0;
		$id        = abh_add_edition(
			$movie_id,
			$row,
			array(
				"source" => "staff",
			)
		);
		if ( $id ) {
			$saved++;
		}
	}
	if ( function_exists( "abh_collapse_edition_duplicates" ) ) {
		abh_collapse_edition_duplicates( $movie_id );
	}
	$stored = (string) get_post_meta( $movie_id, "abh_fb_physical_notes", true );
	if ( function_exists( "abh_physical_notes_keep_links" ) && function_exists( "abh_apply_physical_notes" ) ) {
		abh_apply_physical_notes( $movie_id, abh_physical_notes_keep_links( $stored, "" ), "staff", false );
	}
	return $saved;
}

/**
 * Drop auto-generated viewing summaries from stored notes. Keep links.
 *
 * @param int[] $movie_ids Movie IDs, or empty for every movie with stored notes.
 * @return int Movies whose notes changed.
 */
function abh_physical_strip_summary_notes( $movie_ids = array() ) {
	if ( ! function_exists( "abh_physical_notes_keep_links" ) || ! function_exists( "abh_apply_physical_notes" ) ) {
		return 0;
	}
	$movie_ids = array_filter( array_map( "intval", (array) $movie_ids ) );
	if ( ! $movie_ids ) {
		global $wpdb;
		$movie_ids = array_map(
			"intval",
			(array) $wpdb->get_col(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_fb_physical_notes' AND meta_value <> ''"
			)
		);
	}
	$changed = 0;
	foreach ( $movie_ids as $movie_id ) {
		if ( $movie_id < 1 ) {
			continue;
		}
		$stored = (string) get_post_meta( $movie_id, "abh_fb_physical_notes", true );
		$links  = abh_physical_notes_keep_links( $stored, "" );
		if ( trim( $stored ) === $links ) {
			continue;
		}
		abh_apply_physical_notes( $movie_id, $links, "staff", false );
		$changed++;
	}
	return $changed;
}

function abh_physical_on_site_ids() {
	$q = new WP_Query(
		array(
			"post_type"      => "movie",
			"post_status"    => "publish",
			"posts_per_page" => -1,
			"fields"         => "ids",
			"no_found_rows"  => true,
			"orderby"        => "date",
			"order"          => "DESC",
			"meta_query"     => array(
				"relation" => "AND",
				array(
					"key"     => "abh_editorial",
					"value"   => "",
					"compare" => "!=",
				),
				array(
					"relation" => "OR",
					array(
						"key"     => "abh_writeup_draft",
						"compare" => "NOT EXISTS",
					),
					array(
						"key"     => "abh_writeup_draft",
						"value"   => "1",
						"compare" => "!=",
					),
				),
			),
		)
	);
	$ids = array();
	$now = time();
	foreach ( (array) $q->posts as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$hold = (int) get_post_meta( $id, "abh_writeup_hold_until", true );
		if ( $hold > $now ) {
			continue;
		}
		$ids[] = $id;
	}
	return $ids;
}

/**
 * Fill disc fields for a newly created movie. Failures leave the page intact.
 *
 * @param int $movie_id
 */
/**
 * Untrash disc editions that were removed as false duplicates.
 *
 * @param int $movie_id
 * @return int Restored count.
 */
function abh_physical_restore_trashed_editions( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return 0;
	}
	$hidden = get_posts(
		array(
			"post_type"      => "abh_disc",
			"post_parent"    => $movie_id,
			"post_status"    => array( "trash", "draft" ),
			"posts_per_page" => -1,
			"no_found_rows"  => true,
		)
	);
	$n = 0;
	foreach ( $hidden as $post ) {
		if ( $post->post_status === "trash" && ! wp_untrash_post( $post->ID ) ) {
			continue;
		}
		wp_update_post(
			array(
				"ID"                     => (int) $post->ID,
				"post_status"            => "publish",
				"abh_allow_disc_publish" => true,
			)
		);
		$n++;
	}
	return $n;
}

function abh_physical_seed_new_movie( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return;
	}
	if ( ! function_exists( "abh_upcmdb_ready" ) || ! abh_upcmdb_ready() ) {
		return;
	}
	if ( (string) get_post_meta( $movie_id, "abh_physical_search_rev", true ) !== "" ) {
		return;
	}
	if ( ! function_exists( "abh_physical_refill_upcmdb" ) ) {
		return;
	}
	abh_physical_refill_upcmdb( $movie_id );
}

function abh_physical_refill_upcmdb( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( "abh_upcmdb_search_editions" ) ) {
		return new WP_Error( "abh_upcmdb_key", "UPCMDB is not available." );
	}
	$facts = function_exists( "abh_claude_facts_from_movie" ) ? abh_claude_facts_from_movie( $movie_id ) : array();
	if ( ! is_array( $facts ) || empty( $facts["title"] ) ) {
		return new WP_Error( "abh_claude_film", "Could not load the film." );
	}
	$prompt   = (string) get_post_meta( $movie_id, "abh_claude_physical_prompt", true );
	$editions = abh_upcmdb_search_editions( $facts, $prompt );
	if ( is_wp_error( $editions ) ) {
		return $editions;
	}
	if ( function_exists( "abh_upcitemdb_append_editions" ) && ( ! function_exists( "abh_upcitemdb_should_append" ) || abh_upcitemdb_should_append( $editions, $facts ) ) ) {
		$more = abh_upcitemdb_append_editions( $editions, $facts, $prompt );
		if ( ! is_wp_error( $more ) ) {
			$editions = $more;
		}
	}
	if ( ! $editions ) {
		update_post_meta( $movie_id, "abh_physical_search_rev", "upcmdb-20260925" );
		return array();
	}
	abh_physical_save_catalog_editions( $movie_id, $editions );
	update_post_meta( $movie_id, "abh_physical_search_rev", "upcmdb-20260925" );
	return $editions;
}
