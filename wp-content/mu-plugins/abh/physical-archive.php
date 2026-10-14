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
			$fields["source"]   = (string) get_post_meta( $post->ID, "abh_disc_source", true );
			$fields["provider"] = (string) get_post_meta( $post->ID, "abh_disc_provider", true );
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

/**
 * Search and save disc editions when the movie has none. Does not replace rows already on the film.
 *
 * @param int    $movie_id
 * @param string $prompt
 * @return array[] Edition rows for the editor, or empty.
 */
function abh_movie_ensure_physical_editions( $movie_id, $prompt = "" ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return array();
	}
	$have = function_exists( "abh_edition_rows_for_movie" ) ? abh_edition_rows_for_movie( $movie_id ) : array();
	if ( $have ) {
		return function_exists( "abh_edition_annotate_search" )
			? abh_edition_annotate_search( $movie_id, $have )
			: $have;
	}
	if ( (int) get_post_meta( $movie_id, "abh_physical_refreshed_at", true ) > 0 ) {
		return array();
	}
	if ( ! function_exists( "abh_claude_request_physical" ) || ! function_exists( "abh_claude_facts_from_movie" ) ) {
		return array();
	}
	$facts = abh_claude_facts_from_movie( $movie_id );
	if ( is_wp_error( $facts ) || ! is_array( $facts ) || empty( $facts["title"] ) ) {
		return array();
	}
	if ( function_exists( "abh_physical_facts_with_search" ) ) {
		$facts = abh_physical_facts_with_search( $facts, null, null, $movie_id );
	}
	$prompt = trim( (string) $prompt );
	if ( $prompt === "" ) {
		$prompt = (string) get_post_meta( $movie_id, "abh_claude_physical_prompt", true );
	}
	$examples = function_exists( "abh_claude_style_examples" ) ? abh_claude_style_examples( $movie_id ) : array();
	if ( function_exists( "set_time_limit" ) ) {
		set_time_limit( 180 );
	}
	$editions = abh_claude_request_physical( $facts, $examples, $prompt );
	if ( function_exists( "abh_physical_quota_alert_raise" ) && is_wp_error( $editions ) ) {
		abh_physical_quota_alert_raise( $editions );
	}
	if ( function_exists( "abh_physical_record_manual_search" ) ) {
		abh_physical_record_manual_search( $movie_id, $editions );
	}
	if ( is_wp_error( $editions ) || ! is_array( $editions ) || ! $editions ) {
		return array();
	}
	if ( function_exists( "abh_physical_save_catalog_editions" ) ) {
		abh_physical_save_catalog_editions( $movie_id, $editions );
	}
	return function_exists( "abh_edition_annotate_search" )
		? abh_edition_annotate_search( $movie_id, $editions )
		: $editions;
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
	if ( function_exists( "abh_physical_movie_in_theatres" ) && abh_physical_movie_in_theatres( $movie_id ) ) {
		// Too new for a disc to exist: nothing to seed yet. Mark it so the page
		// stops asking; the daily pass picks it up once it ages past the window.
		if ( function_exists( "abh_physical_mark_scanned" ) ) {
			abh_physical_mark_scanned( $movie_id );
		}
		return;
	}
	if ( ! function_exists( "abh_physical_refill_upcmdb" ) ) {
		return;
	}
	$editions = abh_physical_refill_upcmdb( $movie_id );
	// A thin list is the expected price of a fast page, since creation runs
	// UPCMDB alone and no longer asks UPCitemdb. Record it once and tell the
	// admin, who can add rows by hand or run Search Physical Media. A WP_Error
	// is skipped on purpose: the quota alert already covers a refused lookup,
	// and an error is not a thin catalog.
	if ( is_array( $editions ) && count( $editions ) <= 2 && function_exists( "abh_physical_thin_alert_raise" ) ) {
		abh_physical_thin_alert_raise( $movie_id, count( $editions ) );
	}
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
	if ( function_exists( "abh_physical_apply_search_query" ) ) {
		$facts = abh_physical_apply_search_query( $facts, null, null, $movie_id );
	}
	$prompt = (string) get_post_meta( $movie_id, "abh_claude_physical_prompt", true );
	// IMDb only: the title-search leg is a second UPCMDB request on the click
	// that creates the page, which doubles how long a cold function holds the
	// visitor and doubles the lookup spend. The daily refresh already asks by
	// IMDb id alone, and manual searches keep the title fallback.
	$editions = abh_upcmdb_search_editions( $facts, $prompt, true );
	if ( is_wp_error( $editions ) ) {
		return $editions;
	}
	// UPCitemdb is deliberately not asked here. Page creation is the one path a
	// visitor sits and waits on, and the trial endpoint's rate-limit refusals
	// cost about a second each for rows UPCMDB usually already has. Search
	// Physical Media still asks UPCitemdb on demand, and drafting a writeup
	// does too once the film has no editions, as may a later cron.
	if ( ! $editions ) {
		update_post_meta( $movie_id, "abh_physical_search_rev", "upcmdb-20260925" );
		return array();
	}
	abh_physical_save_catalog_editions( $movie_id, $editions );
	update_post_meta( $movie_id, "abh_physical_search_rev", "upcmdb-20260925" );
	return $editions;
}

function abh_physical_refresh_enabled() {
	return (string) get_option( "abh_physical_refresh", "1" ) !== "0";
}

function abh_physical_refresh_due_ids( $limit = 12 ) {
	global $wpdb;
	$limit = max( 1, min( 30, (int) $limit ) );
	$sql   = $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p
		INNER JOIN {$wpdb->postmeta} imdb ON imdb.post_id = p.ID AND imdb.meta_key = %s AND imdb.meta_value <> ''
		LEFT JOIN {$wpdb->postmeta} seen ON seen.post_id = p.ID AND seen.meta_key = %s
		WHERE p.post_type = %s AND p.post_status = %s
		GROUP BY p.ID
		ORDER BY MIN(CAST(COALESCE(seen.meta_value,'0') AS UNSIGNED)) ASC, p.ID ASC
		LIMIT %d",
		"cf_imdb_id",
		"abh_physical_refreshed_at",
		"movie",
		"publish",
		$limit
	);
	return array_values( array_filter( array_map( "intval", (array) $wpdb->get_col( $sql ) ) ) );
}

function abh_physical_mark_scanned( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$post = get_post( $movie_id );
	if ( ! $post || $post->post_type !== "movie" ) {
		return false;
	}
	update_post_meta( $movie_id, "abh_physical_refreshed_at", (string) time() );
	if ( (string) get_post_meta( $movie_id, "abh_physical_search_rev", true ) === "" ) {
		update_post_meta( $movie_id, "abh_physical_search_rev", "upcmdb-20260925" );
	}
	return true;
}

function abh_physical_note_manual_search( $movie_id, $found_editions = false ) {
	if ( ! abh_physical_mark_scanned( $movie_id ) ) {
		return false;
	}
	if ( $found_editions ) {
		return true;
	}
	if ( function_exists( "abh_physical_movie_listing_empty" ) && abh_physical_movie_listing_empty( $movie_id ) ) {
		abh_physical_empty_queue_add( $movie_id );
	}
	return true;
}

function abh_physical_record_manual_search( $movie_id, $editions ) {
	if ( is_wp_error( $editions ) ) {
		if ( $editions->get_error_code() !== "abh_claude_empty" ) {
			return false;
		}
		return abh_physical_note_manual_search( $movie_id, false );
	}
	if ( ! is_array( $editions ) ) {
		return false;
	}
	// Too new to have a disc at all: nothing was asked, so there is no search to
	// record and the film is not queued as one without disc editions. Past the
	// disc window an empty answer is recorded, but a miss is still not reported
	// until the absence window has passed.
	if ( ! $editions && function_exists( "abh_physical_movie_in_theatres" ) && abh_physical_movie_in_theatres( $movie_id ) ) {
		return false;
	}
	return abh_physical_note_manual_search( $movie_id, (bool) $editions );
}

function abh_physical_refresh_movie( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( "abh_upcmdb_search_editions" ) ) {
		return new WP_Error( "abh_upcmdb_key", "UPCMDB is not available." );
	}
	$facts = function_exists( "abh_claude_facts_from_movie" ) ? abh_claude_facts_from_movie( $movie_id ) : array();
	if ( ! is_array( $facts ) || empty( $facts["title"] ) ) {
		return new WP_Error( "abh_claude_film", "Could not load the film." );
	}
	if ( function_exists( "abh_physical_film_in_theatres" ) && abh_physical_film_in_theatres( $facts ) ) {
		// No disc can exist yet, so there is nothing to look for and nothing to
		// report. Mark it scanned so the daily pass moves on to other films; it
		// is asked again once it ages past the disc window.
		abh_physical_mark_scanned( $movie_id );
		return array(
			"movie_id" => $movie_id,
			"found"    => 0,
			"added"    => 0,
			"empty"    => false,
		);
	}
	if ( function_exists( "abh_physical_apply_search_query" ) ) {
		$facts = abh_physical_apply_search_query( $facts, null, null, $movie_id );
	}
	$prompt   = (string) get_post_meta( $movie_id, "abh_claude_physical_prompt", true );
	$editions = abh_upcmdb_search_editions( $facts, $prompt, true );
	if ( is_wp_error( $editions ) ) {
		return $editions;
	}
	$added = 0;
	$saved = false;
	foreach ( $editions as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$prior = function_exists( "abh_edition_search_prior" ) ? abh_edition_search_prior( $movie_id, $row ) : "new";
		if ( in_array( $prior, array( "edited", "removed", "current" ), true ) ) {
			continue;
		}
		if ( abh_physical_refresh_skips_owned( $movie_id, $row ) ) {
			continue;
		}
		$id = function_exists( "abh_add_edition" )
			? abh_add_edition(
				$movie_id,
				$row,
				array(
					"source" => "catalog",
					"author" => 0,
				)
			)
			: 0;
		if ( ! $id ) {
			continue;
		}
		$saved = true;
		if ( $prior === "new" ) {
			$added++;
		}
	}
	if ( $saved && function_exists( "abh_collapse_edition_duplicates" ) ) {
		abh_collapse_edition_duplicates( $movie_id );
	}
	abh_physical_mark_scanned( $movie_id );
	return array(
		"movie_id" => $movie_id,
		"found"    => count( $editions ),
		"added"    => $added,
		"empty"    => function_exists( "abh_physical_movie_listing_empty" ) && abh_physical_movie_listing_empty( $movie_id ),
	);
}

function abh_physical_movie_listing_empty( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( "abh_edition_list" ) ) {
		return false;
	}
	return ! abh_edition_list( $movie_id );
}

function abh_physical_refresh_skips_owned( $movie_id, $row ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! is_array( $row ) || ! function_exists( "abh_edition_list" ) || ! function_exists( "abh_edition_likely_duplicate" ) ) {
		return false;
	}
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$have = function_exists( "abh_edition_fields_from_post" ) ? abh_edition_fields_from_post( $post->ID ) : array();
		if ( ! abh_edition_likely_duplicate( $have, $row ) ) {
			continue;
		}
		$src = (string) get_post_meta( $post->ID, "abh_disc_source", true );
		if ( $src === "member" || ( function_exists( "abh_edition_is_staff_edited" ) && abh_edition_is_staff_edited( $post->ID ) ) ) {
			return true;
		}
	}
	return false;
}

function abh_physical_empty_queue_get() {
	$ids = get_option( "abh_physical_empty_queue", array() );
	if ( ! is_array( $ids ) ) {
		return array();
	}
	return array_values( array_unique( array_filter( array_map( "intval", $ids ) ) ) );
}

function abh_physical_empty_queue_save( $ids ) {
	$ids = array_values( array_unique( array_filter( array_map( "intval", (array) $ids ) ) ) );
	$ids = array_slice( $ids, 0, 40 );
	if ( $ids ) {
		update_option( "abh_physical_empty_queue", $ids, false );
		return;
	}
	delete_option( "abh_physical_empty_queue" );
}

function abh_physical_empty_queue_prune() {
	$keep = array();
	foreach ( abh_physical_empty_queue_get() as $id ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== "movie" || $post->post_status !== "publish" ) {
			continue;
		}
		if ( abh_physical_movie_listing_empty( $id ) ) {
			$keep[] = $id;
		}
	}
	abh_physical_empty_queue_save( $keep );
	return $keep;
}

function abh_physical_empty_queue_add( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! abh_physical_movie_listing_empty( $movie_id ) ) {
		return false;
	}
	// Nothing found this soon after a release is the expected answer, not a gap,
	// so the film is not queued as one. A film is asked from 60 days out, but it
	// is not reported as missing discs until the absence window has passed.
	if ( function_exists( "abh_physical_movie_absence_expected" ) && abh_physical_movie_absence_expected( $movie_id ) ) {
		return false;
	}
	$ids = abh_physical_empty_queue_get();
	if ( in_array( $movie_id, $ids, true ) ) {
		return false;
	}
	array_unshift( $ids, $movie_id );
	abh_physical_empty_queue_save( $ids );
	return true;
}

function abh_physical_empty_queue_remove( $movie_id ) {
	$movie_id = (int) $movie_id;
	$ids      = array_values( array_diff( abh_physical_empty_queue_get(), array( $movie_id ) ) );
	abh_physical_empty_queue_save( $ids );
}

function abh_physical_empty_movie_ids() {
	global $wpdb;
	$sql = $wpdb->prepare(
		"SELECT p.ID FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->posts} d ON d.post_parent = p.ID AND d.post_type = %s AND d.post_status = %s
		LEFT JOIN {$wpdb->postmeta} seen ON seen.post_id = p.ID AND seen.meta_key = %s
		WHERE p.post_type = %s AND p.post_status = %s
		GROUP BY p.ID, p.post_date
		HAVING COUNT(d.ID) = 0
		ORDER BY MIN(CAST(COALESCE(NULLIF(seen.meta_value,''),'0') AS UNSIGNED)) ASC, p.post_date ASC, p.ID ASC",
		"abh_disc",
		"publish",
		"abh_physical_refreshed_at",
		"movie",
		"publish"
	);
	return array_values( array_filter( array_map( "intval", (array) $wpdb->get_col( $sql ) ) ) );
}

function abh_physical_empty_listing( $open_limit = 12 ) {
	$open_limit = max( 1, min( 30, (int) $open_limit ) );
	$ids        = abh_physical_empty_movie_ids();
	$open       = array();
	$more       = array();
	foreach ( $ids as $id ) {
		$seen = (int) get_post_meta( $id, "abh_physical_refreshed_at", true );
		if ( $seen < 1 && count( $open ) < $open_limit ) {
			$open[] = $id;
			continue;
		}
		$more[] = $id;
	}
	return array(
		"open"  => $open,
		"more"  => $more,
		"total" => count( $ids ),
	);
}

function abh_physical_empty_listing_item( $movie_id ) {
	$movie_id = (int) $movie_id;
	$edit     = get_edit_post_link( $movie_id, "raw" );
	$label    = abh_physical_empty_movie_label( $movie_id );
	$html     = "<li>";
	if ( is_string( $edit ) && $edit !== "" ) {
		$html .= '<a href="' . esc_url( $edit ) . '">' . esc_html( $label ) . "</a>";
	} else {
		$html .= esc_html( $label );
	}
	return $html . "</li>";
}

function abh_physical_empty_listing_markup() {
	$list = abh_physical_empty_listing();
	$html = '<div class="abh-physical-empty-list">';
	if ( (int) $list["total"] < 1 ) {
		return $html . "<p>Every published movie has at least one disc edition.</p></div>";
	}
	$n     = (int) $list["total"];
	$html .= "<p>" . esc_html( $n === 1 ? "1 film without discs." : $n . " films without discs." ) . "</p>";
	if ( $list["open"] ) {
		$html .= '<p class="description">Oldest not yet scanned — the daily lookup starts here.</p>';
		$html .= '<ul class="abh-physical-empty-open">';
		foreach ( $list["open"] as $id ) {
			$html .= abh_physical_empty_listing_item( $id );
		}
		$html .= "</ul>";
	}
	if ( $list["more"] ) {
		$rest  = count( $list["more"] );
		$html .= '<details class="abh-physical-empty-more"><summary>';
		$html .= esc_html( $rest === 1 ? "1 more without discs" : $rest . " more without discs" );
		$html .= "</summary><ul>";
		foreach ( $list["more"] as $id ) {
			$html .= abh_physical_empty_listing_item( $id );
		}
		$html .= "</ul></details>";
	}
	return $html . "</div>";
}

function abh_physical_refresh_last_get() {
	$last = get_option( "abh_physical_refresh_last", array() );
	return is_array( $last ) ? $last : array();
}

function abh_physical_refresh_last_groups( $last = null ) {
	if ( ! is_array( $last ) ) {
		$last = abh_physical_refresh_last_get();
	}
	$hits   = array();
	$misses = array();
	$kept   = array();
	$rows   = isset( $last["results"] ) && is_array( $last["results"] ) ? $last["results"] : array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = isset( $row["id"] ) ? (int) $row["id"] : 0;
		if ( $id < 1 ) {
			continue;
		}
		if ( ! empty( $row["empty"] ) ) {
			$misses[] = $id;
			continue;
		}
		if ( (int) ( isset( $row["added"] ) ? $row["added"] : 0 ) > 0 ) {
			$hits[] = $id;
			continue;
		}
		$kept[] = $id;
	}
	return array(
		"hits"   => $hits,
		"misses" => $misses,
		"kept"   => $kept,
	);
}

function abh_physical_refresh_last_list( $ids ) {
	$html = "<ul>";
	foreach ( $ids as $id ) {
		$html .= abh_physical_empty_listing_item( $id );
	}
	return $html . "</ul>";
}

function abh_physical_refresh_last_markup() {
	$last = abh_physical_refresh_last_get();
	if ( empty( $last["at"] ) ) {
		return "";
	}
	$when = function_exists( "abh_disc_short_date" ) ? abh_disc_short_date( $last["at"] ) : date_i18n( "n/j/Y", (int) $last["at"] );
	$line = "Last run " . $when . ": " . (int) $last["movies"] . " movies, " . (int) $last["added"] . " editions added.";
	if ( ! empty( $last["empty"] ) ) {
		$line .= " " . ( (int) $last["empty"] === 1 ? "1 still empty." : (int) $last["empty"] . " still empty." );
	}
	if ( ! empty( $last["error"] ) ) {
		$line .= " " . (string) $last["error"];
	}
	$html   = '<div class="abh-physical-last-run">';
	$html  .= "<p>" . esc_html( $line ) . "</p>";
	$groups = abh_physical_refresh_last_groups( $last );
	if ( $groups["hits"] ) {
		$n     = count( $groups["hits"] );
		$html .= "<p>" . esc_html( $n === 1 ? "1 film got new disc editions:" : $n . " films got new disc editions:" ) . "</p>";
		$html .= '<div class="abh-physical-last-hits">' . abh_physical_refresh_last_list( $groups["hits"] ) . "</div>";
	}
	if ( $groups["misses"] ) {
		$n     = count( $groups["misses"] );
		$html .= "<p>" . esc_html( $n === 1 ? "1 film still has no discs:" : $n . " films still have no discs:" ) . "</p>";
		$html .= '<div class="abh-physical-last-misses">' . abh_physical_refresh_last_list( $groups["misses"] ) . "</div>";
	}
	if ( $groups["kept"] ) {
		$n     = count( $groups["kept"] );
		$html .= '<details class="abh-physical-last-kept"><summary>';
		$html .= esc_html( $n === 1 ? "1 already listed, no new editions" : $n . " already listed, no new editions" );
		$html .= "</summary>" . abh_physical_refresh_last_list( $groups["kept"] ) . "</details>";
	}
	return $html . "</div>";
}

function abh_physical_empty_movie_label( $movie_id ) {
	if ( function_exists( "abh_claude_movie_label_parts" ) ) {
		$parts = abh_claude_movie_label_parts( $movie_id );
		$title = isset( $parts["title"] ) ? (string) $parts["title"] : "";
		$year  = isset( $parts["year"] ) ? (string) $parts["year"] : "";
		if ( $title !== "" ) {
			return $year !== "" ? $title . " (" . $year . ")" : $title;
		}
	}
	$title = get_the_title( $movie_id );
	return is_string( $title ) && $title !== "" ? $title : "Movie #" . (int) $movie_id;
}

function abh_physical_empty_alert_mail( $movie_ids ) {
	$movie_ids = array_values( array_filter( array_map( "intval", (array) $movie_ids ) ) );
	if ( ! $movie_ids ) {
		return false;
	}
	$to = get_option( "admin_email" );
	if ( ! is_string( $to ) || $to === "" || ! is_email( $to ) ) {
		return false;
	}
	$site = wp_specialchars_decode( get_bloginfo( "name" ), ENT_QUOTES );
	$n    = count( $movie_ids );
	$subj = sprintf( "[%s] No disc editions for %s", $site, $n === 1 ? "1 film" : $n . " films" );
	$body = "UPCMDB did not find DVD, Blu-ray, or other disc editions for:\n\n";
	foreach ( $movie_ids as $id ) {
		$edit = get_edit_post_link( $id, "raw" );
		$body .= "- " . abh_physical_empty_movie_label( $id ) . "\n";
		if ( is_string( $edit ) && $edit !== "" ) {
			$body .= "  " . $edit . "\n";
		}
	}
	$body .= "\nClaude is not used on the daily lookup. Add editions by hand or use Search Physical Media.\n";
	return wp_mail(
		$to,
		$subj,
		$body,
		array( "Content-Type: text/plain; charset=UTF-8" )
	);
}

function abh_physical_quota_alert_get() {
	$alert = get_option( "abh_physical_quota_alert", array() );
	if ( ! is_array( $alert ) || empty( $alert["at"] ) ) {
		return array();
	}
	return $alert;
}

function abh_physical_quota_alert_clear() {
	delete_option( "abh_physical_quota_alert" );
}

function abh_physical_quota_source_label( $code ) {
	if ( $code === "abh_upcitemdb_quota" ) {
		return "UPCitemdb";
	}
	return "UPCMDB";
}

function abh_physical_quota_alert_mail( $alert ) {
	$to = get_option( "admin_email" );
	if ( ! is_string( $to ) || $to === "" || ! is_email( $to ) ) {
		return false;
	}
	$site   = wp_specialchars_decode( get_bloginfo( "name" ), ENT_QUOTES );
	$source = isset( $alert["source"] ) ? (string) $alert["source"] : "UPCMDB";
	$msg    = isset( $alert["message"] ) ? (string) $alert["message"] : ( $source . " search quota was reached." );
	$subj   = sprintf( "[%s] %s search quota reached", $site, $source );
	$body   = $msg . "\n\nThe daily physical media lookup stopped so it would not keep spending failed requests. It will try again on the next run after the quota resets.\n";
	$settings = admin_url( "options-general.php?page=abh-claude" );
	if ( $settings ) {
		$body .= "\n" . $settings . "\n";
	}
	return wp_mail(
		$to,
		$subj,
		$body,
		array( "Content-Type: text/plain; charset=UTF-8" )
	);
}

function abh_physical_quota_alert_raise( $error ) {
	$code = "";
	$msg  = "";
	if ( is_wp_error( $error ) ) {
		$code = $error->get_error_code();
		$msg  = $error->get_error_message();
	} elseif ( is_array( $error ) ) {
		$code = isset( $error["code"] ) ? (string) $error["code"] : "";
		$msg  = isset( $error["message"] ) ? (string) $error["message"] : "";
	}
	if ( ! in_array( $code, array( "abh_upcmdb_quota", "abh_upcitemdb_quota" ), true ) ) {
		return array();
	}
	$have = abh_physical_quota_alert_get();
	if ( $have && isset( $have["code"] ) && $have["code"] === $code ) {
		return $have;
	}
	$alert = array(
		"at"      => time(),
		"code"    => $code,
		"source"  => abh_physical_quota_source_label( $code ),
		"message" => $msg !== "" ? $msg : "Search quota was reached.",
		"mailed"  => false,
	);
	$alert["mailed"] = (bool) abh_physical_quota_alert_mail( $alert );
	update_option( "abh_physical_quota_alert", $alert, false );
	return $alert;
}

/**
 * Films created from search whose seed left two or fewer disc editions.
 *
 * Kept apart from abh_physical_empty_queue on purpose. That one means "no
 * editions at all" and is filled by the daily cron; this one means "created
 * thin" and is filled by the creation seed. A film can land here without the
 * cron ever reporting it empty (it has one or two rows), and a film with no
 * rows can land in both, so each carries its own dismiss action rather than
 * one queue trying to say both things.
 *
 * @return array<int,int> movie_id => edition count
 */
function abh_physical_thin_queue_get() {
	$queue = get_option( "abh_physical_thin_queue", array() );
	return is_array( $queue ) ? $queue : array();
}

function abh_physical_thin_queue_save( $queue ) {
	update_option( "abh_physical_thin_queue", is_array( $queue ) ? $queue : array(), false );
}

function abh_physical_thin_queue_add( $movie_id, $count ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$queue = abh_physical_thin_queue_get();
	if ( isset( $queue[ $movie_id ] ) ) {
		return false;
	}
	$queue[ $movie_id ] = max( 0, (int) $count );
	abh_physical_thin_queue_save( $queue );
	return true;
}

function abh_physical_thin_queue_remove( $movie_id ) {
	$movie_id = (int) $movie_id;
	$queue    = abh_physical_thin_queue_get();
	if ( ! isset( $queue[ $movie_id ] ) ) {
		return;
	}
	unset( $queue[ $movie_id ] );
	abh_physical_thin_queue_save( $queue );
}

/**
 * Drop entries whose film was deleted or is no longer a movie.
 *
 * @return array<int,int>
 */
function abh_physical_thin_queue_prune() {
	$queue = abh_physical_thin_queue_get();
	$keep  = array();
	foreach ( $queue as $id => $count ) {
		$id = (int) $id;
		if ( $id < 1 || "movie" !== get_post_type( $id ) ) {
			continue;
		}
		$keep[ $id ] = max( 0, (int) $count );
	}
	if ( $keep !== $queue ) {
		abh_physical_thin_queue_save( $keep );
	}
	return $keep;
}

function abh_physical_thin_count_label( $count ) {
	$count = max( 0, (int) $count );
	if ( $count < 1 ) {
		return "no disc editions";
	}
	return $count === 1 ? "1 disc edition" : $count . " disc editions";
}

/**
 * @param array<int,int> $films movie_id => edition count
 * @return bool wp_mail() reported success
 */
function abh_physical_thin_alert_mail( $films ) {
	$films = is_array( $films ) ? $films : array();
	if ( ! $films ) {
		return false;
	}
	$to = get_option( "admin_email" );
	if ( ! is_string( $to ) || $to === "" || ! is_email( $to ) ) {
		return false;
	}
	$site = wp_specialchars_decode( get_bloginfo( "name" ), ENT_QUOTES );
	$n    = count( $films );
	$subj = sprintf(
		"[%s] %s",
		$site,
		$n === 1 ? "New film with few disc editions" : $n . " new films with few disc editions"
	);
	$body = "These films were created with two or fewer disc editions:\n\n";
	foreach ( $films as $id => $count ) {
		$id   = (int) $id;
		$edit = get_edit_post_link( $id, "raw" );
		$body .= "- " . abh_physical_empty_movie_label( $id ) . " — " . abh_physical_thin_count_label( $count ) . "\n";
		if ( is_string( $edit ) && $edit !== "" ) {
			$body .= "  " . $edit . "\n";
		}
	}
	$body .= "\nPage creation searches UPCMDB alone. Add editions by hand or use Search Physical Media, which also asks UPCitemdb.\n";
	return wp_mail(
		$to,
		$subj,
		$body,
		array( "Content-Type: text/plain; charset=UTF-8" )
	);
}

/**
 * Queue one thin film and mail the admin, once per film.
 *
 * @return array{movie_id:int,count:int,queued:bool,mailed:bool}
 */
function abh_physical_thin_alert_raise( $movie_id, $count ) {
	$movie_id = (int) $movie_id;
	$count    = max( 0, (int) $count );
	// A film this new has a thin list because it is new, not because the catalog
	// is thin, so there is nothing for the admin to act on yet.
	if ( function_exists( "abh_physical_movie_absence_expected" ) && abh_physical_movie_absence_expected( $movie_id ) ) {
		return array(
			"movie_id" => $movie_id,
			"count"    => $count,
			"queued"   => false,
			"mailed"   => false,
		);
	}
	$queued = abh_physical_thin_queue_add( $movie_id, $count );
	$mailed = $queued
		? (bool) abh_physical_thin_alert_mail( array( $movie_id => $count ) )
		: false;
	return array(
		"movie_id" => $movie_id,
		"count"    => $count,
		"queued"   => $queued,
		"mailed"   => $mailed,
	);
}

function abh_physical_thin_alert_clear() {
	delete_option( "abh_physical_thin_queue" );
}

function abh_physical_refresh_batch( $limit = 12 ) {
	if ( ! function_exists( "abh_upcmdb_ready" ) || ! abh_upcmdb_ready() ) {
		return array(
			"movies" => 0,
			"added"  => 0,
			"empty"  => 0,
			"error"  => "UPCMDB is not configured.",
		);
	}
	abh_physical_empty_queue_prune();
	$ids    = abh_physical_refresh_due_ids( $limit );
	$movies  = 0;
	$added   = 0;
	$error   = "";
	$fresh   = array();
	$results = array();
	foreach ( $ids as $id ) {
		$result = abh_physical_refresh_movie( $id );
		if ( is_wp_error( $result ) ) {
			$error = $result->get_error_message();
			if ( in_array( $result->get_error_code(), array( "abh_upcmdb_quota", "abh_upcitemdb_quota" ), true ) ) {
				abh_physical_quota_alert_raise( $result );
				break;
			}
			if ( $result->get_error_code() === "abh_upcmdb_auth" ) {
				break;
			}
			continue;
		}
		$movies++;
		$row_added = isset( $result["added"] ) ? (int) $result["added"] : 0;
		$added    += $row_added;
		$is_empty  = ! empty( $result["empty"] );
		$results[] = array(
			"id"    => $id,
			"added" => $row_added,
			"empty" => $is_empty,
			"found" => isset( $result["found"] ) ? (int) $result["found"] : 0,
		);
		if ( $is_empty && abh_physical_empty_queue_add( $id ) ) {
			$fresh[] = $id;
		} elseif ( ! $is_empty ) {
			abh_physical_empty_queue_remove( $id );
		}
	}
	if ( $fresh ) {
		abh_physical_empty_alert_mail( $fresh );
	}
	$log = array(
		"at"      => time(),
		"movies"  => $movies,
		"added"   => $added,
		"empty"   => count( $fresh ),
		"error"   => $error,
		"pending" => count( $ids ),
		"results" => $results,
	);
	update_option( "abh_physical_refresh_last", $log, false );
	return $log;
}

function abh_physical_refresh_cron() {
	if ( ! abh_physical_refresh_enabled() ) {
		return;
	}
	if ( function_exists( "abh_environment_name" ) && abh_environment_name() !== "live" ) {
		return;
	}
	abh_physical_refresh_batch( 12 );
}

add_action( "abh_physical_refresh_cron", "abh_physical_refresh_cron" );

add_action(
	"init",
	function () {
		if ( ! abh_physical_refresh_enabled() ) {
			wp_clear_scheduled_hook( "abh_physical_refresh_cron" );
			return;
		}
		if ( ! wp_next_scheduled( "abh_physical_refresh_cron" ) ) {
			wp_schedule_event( time() + 6 * HOUR_IN_SECONDS, "daily", "abh_physical_refresh_cron" );
		}
	}
);

add_action(
	"admin_notices",
	function () {
		if ( ! current_user_can( "manage_options" ) ) {
			return;
		}
		$ids = abh_physical_empty_queue_prune();
		if ( ! $ids ) {
			return;
		}
		$show = array_slice( $ids, 0, 8 );
		$more = count( $ids ) - count( $show );
		echo '<div class="notice notice-warning"><p>UPCMDB found no disc editions for ';
		echo esc_html( count( $ids ) === 1 ? "this film" : count( $ids ) . " films" );
		echo ". Daily lookup does not ask Claude — add them by hand or use Search Physical Media.</p><ul>";
		foreach ( $show as $id ) {
			$edit = get_edit_post_link( $id, "raw" );
			$drop = wp_nonce_url(
				admin_url( "admin-post.php?action=abh_physical_empty_dismiss&movie_id=" . (int) $id ),
				"abh_physical_empty_dismiss"
			);
			echo "<li>";
			if ( is_string( $edit ) && $edit !== "" ) {
				echo '<a href="' . esc_url( $edit ) . '">' . esc_html( abh_physical_empty_movie_label( $id ) ) . "</a>";
			} else {
				echo esc_html( abh_physical_empty_movie_label( $id ) );
			}
			echo ' — <a href="' . esc_url( $drop ) . '">Dismiss</a></li>';
		}
		echo "</ul>";
		if ( $more > 0 ) {
			echo "<p>" . esc_html( $more === 1 ? "1 more on Writeup drafts." : $more . " more on Writeup drafts." ) . "</p>";
		}
		$clear = wp_nonce_url(
			admin_url( "admin-post.php?action=abh_physical_empty_dismiss&movie_id=0" ),
			"abh_physical_empty_dismiss"
		);
		echo '<p><a href="' . esc_url( $clear ) . '">Dismiss All</a></p></div>';
	}
);

add_action(
	"admin_notices",
	function () {
		if ( ! current_user_can( "manage_options" ) ) {
			return;
		}
		$alert = abh_physical_quota_alert_get();
		if ( ! $alert ) {
			return;
		}
		$source = isset( $alert["source"] ) ? (string) $alert["source"] : "UPCMDB";
		$msg    = isset( $alert["message"] ) && (string) $alert["message"] !== ""
			? (string) $alert["message"]
			: ( $source . " search quota was reached." );
		$drop   = wp_nonce_url(
			admin_url( "admin-post.php?action=abh_physical_quota_dismiss" ),
			"abh_physical_quota_dismiss"
		);
		echo '<div class="notice notice-error"><p>';
		echo esc_html( $msg );
		echo " The daily physical media lookup stopped until the quota resets.";
		echo ' <a href="' . esc_url( $drop ) . '">Dismiss</a></p></div>';
	}
);

add_action(
	"admin_post_abh_physical_empty_dismiss",
	function () {
		if ( ! current_user_can( "manage_options" ) ) {
			wp_die( "You do not have permission to dismiss this notice." );
		}
		check_admin_referer( "abh_physical_empty_dismiss" );
		$movie_id = isset( $_GET["movie_id"] ) ? (int) $_GET["movie_id"] : 0;
		if ( $movie_id > 0 ) {
			abh_physical_empty_queue_remove( $movie_id );
		} else {
			abh_physical_empty_queue_save( array() );
		}
		$back = wp_get_referer();
		if ( ! is_string( $back ) || $back === "" ) {
			$back = admin_url( "options-general.php?page=abh-claude" );
		}
		wp_safe_redirect( $back );
		exit;
	}
);

add_action(
	"admin_post_abh_physical_quota_dismiss",
	function () {
		if ( ! current_user_can( "manage_options" ) ) {
			wp_die( "You do not have permission to dismiss this notice." );
		}
		check_admin_referer( "abh_physical_quota_dismiss" );
		abh_physical_quota_alert_clear();
		$back = wp_get_referer();
		if ( ! is_string( $back ) || $back === "" ) {
			$back = admin_url( "options-general.php?page=abh-claude" );
		}
		wp_safe_redirect( $back );
		exit;
	}
);

add_action(
	"admin_notices",
	function () {
		if ( ! current_user_can( "manage_options" ) ) {
			return;
		}
		$films = abh_physical_thin_queue_prune();
		if ( ! $films ) {
			return;
		}
		$show = array_slice( $films, 0, 8, true );
		$more = count( $films ) - count( $show );
		echo '<div class="notice notice-warning"><p>New films came in with two or fewer disc editions. Page creation searches UPCMDB alone — add editions by hand or use Search Physical Media.</p><ul>';
		foreach ( $show as $id => $count ) {
			$id   = (int) $id;
			$edit = get_edit_post_link( $id, "raw" );
			$drop = wp_nonce_url(
				admin_url( "admin-post.php?action=abh_physical_thin_dismiss&movie_id=" . $id ),
				"abh_physical_thin_dismiss"
			);
			echo "<li>";
			if ( is_string( $edit ) && $edit !== "" ) {
				echo '<a href="' . esc_url( $edit ) . '">' . esc_html( abh_physical_empty_movie_label( $id ) ) . "</a>";
			} else {
				echo esc_html( abh_physical_empty_movie_label( $id ) );
			}
			echo " — " . esc_html( abh_physical_thin_count_label( $count ) );
			echo ' — <a href="' . esc_url( $drop ) . '">Dismiss</a></li>';
		}
		echo "</ul>";
		if ( $more > 0 ) {
			echo "<p>" . esc_html( $more === 1 ? "1 more." : $more . " more." ) . "</p>";
		}
		$clear = wp_nonce_url(
			admin_url( "admin-post.php?action=abh_physical_thin_dismiss&movie_id=0" ),
			"abh_physical_thin_dismiss"
		);
		echo '<p><a href="' . esc_url( $clear ) . '">Dismiss All</a></p></div>';
	}
);

add_action(
	"admin_post_abh_physical_thin_dismiss",
	function () {
		if ( ! current_user_can( "manage_options" ) ) {
			wp_die( "You do not have permission to dismiss this notice." );
		}
		check_admin_referer( "abh_physical_thin_dismiss" );
		$movie_id = isset( $_GET["movie_id"] ) ? (int) $_GET["movie_id"] : 0;
		if ( $movie_id > 0 ) {
			abh_physical_thin_queue_remove( $movie_id );
		} else {
			abh_physical_thin_alert_clear();
		}
		$back = wp_get_referer();
		if ( ! is_string( $back ) || $back === "" ) {
			$back = admin_url( "options-general.php?page=abh-claude" );
		}
		wp_safe_redirect( $back );
		exit;
	}
);
