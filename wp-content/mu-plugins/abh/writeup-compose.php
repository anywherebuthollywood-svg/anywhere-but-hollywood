<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Staff compose UI: publish a homepage writeup for a TMDB movie or a
 * film that isn't on TMDB. Sets abh_editorial_manual so FB sync won't overwrite.
 */

function abh_user_can_compose_writeup() {
	return current_user_can( 'manage_options' );
}

/**
 * Create (or reuse) a movie CPT with no TMDB id. Slug is never purely numeric
 * so it won't collide with TMDB-based /movie/{id} URLs.
 *
 * @param array $args {
 *   @type string $title
 *   @type string $year
 *   @type string $overview
 *   @type string $director
 *   @type string $poster_url
 *   @type int    $poster_id  Attachment ID for featured image / poster.
 * }
 * @return int|WP_Error Post ID.
 */
function abh_create_manual_movie_page( $args ) {
	$args = wp_parse_args(
		$args,
		array(
			'title'      => '',
			'year'       => '',
			'overview'   => '',
			'director'   => '',
			'poster_url' => '',
			'poster_id'  => 0,
		)
	);

	$title = trim( sanitize_text_field( (string) $args['title'] ) );
	$year  = preg_replace( '/[^0-9]/', '', (string) $args['year'] );
	if ( strlen( $year ) !== 4 ) {
		$year = '';
	}
	if ( $title === '' ) {
		return new WP_Error( 'abh_title', 'Title is required.' );
	}

	if ( function_exists( 'abh_find_movie_post_by_title_year' ) ) {
		$existing = abh_find_movie_post_by_title_year( $title, $year );
		if ( $existing ) {
			return (int) $existing;
		}
	}

	$slug_base = sanitize_title( $title );
	if ( $slug_base === '' ) {
		$slug_base = 'movie';
	}
	if ( $year !== '' ) {
		$slug_base .= '-' . $year;
	}
	// Prefix so slug is never a bare TMDB-style numeric id.
	$slug_base = 'm-' . $slug_base;
	if ( preg_match( '/^[0-9]+$/', $slug_base ) ) {
		$slug_base = 'm-' . $slug_base;
	}

	$author = function_exists( 'abh_fb_staff_user_id' ) ? (int) abh_fb_staff_user_id() : 0;
	if ( $author < 1 ) {
		$author = get_current_user_id() ?: 4;
	}

	$poster_url = esc_url_raw( (string) $args['poster_url'] );
	$poster_id  = (int) $args['poster_id'];
	if ( $poster_id > 0 && $poster_url === '' ) {
		$src = wp_get_attachment_image_url( $poster_id, 'full' );
		if ( is_string( $src ) && $src !== '' ) {
			$poster_url = $src;
		}
	}

	$content = '';
	if ( $poster_url !== '' && function_exists( 'abh_movie_poster_hero_html' ) ) {
		$content = abh_movie_poster_hero_html( $title, $poster_url );
	}

	$post_id = wp_insert_post(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'post_author'    => $author,
			'post_title'     => $title,
			'post_name'      => $slug_base,
			'post_content'   => $content,
			'comment_status' => 'open',
		),
		true
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return is_wp_error( $post_id ) ? $post_id : new WP_Error( 'abh_insert', 'Could not create movie page.' );
	}

	// Ensure unique non-numeric slug if WP altered it.
	$post = get_post( $post_id );
	if ( $post && preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
		wp_update_post(
			array(
				'ID'        => $post_id,
				'post_name' => 'm-' . $post->post_name,
			)
		);
	}

	update_post_meta( $post_id, 'cf_movie_name', $title );
	update_post_meta( $post_id, 'abh_manual_movie', '1' );
	if ( $year !== '' ) {
		update_post_meta( $post_id, 'cf_release_year', $year );
		update_post_meta( $post_id, 'cf_release_date', $year . '-01-01' );
	}
	$overview = sanitize_textarea_field( (string) $args['overview'] );
	if ( $overview !== '' ) {
		update_post_meta( $post_id, 'cf_overview', $overview );
	}
	$director = sanitize_text_field( (string) $args['director'] );
	if ( $director !== '' ) {
		update_post_meta( $post_id, 'cf_director', $director );
	}
	if ( $poster_url !== '' ) {
		update_post_meta( $post_id, 'cf_poster_url', $poster_url );
	}
	if ( $poster_id > 0 ) {
		set_post_thumbnail( $post_id, $poster_id );
	}

	clean_post_cache( $post_id );
	return (int) $post_id;
}

/**
 * Unix timestamp for a datetime-local value in the WordPress timezone.
 *
 * WordPress forces PHP’s default timezone to UTC, so strtotime() would treat
 * "2026-09-22T09:00" as 09:00 UTC. The picker is filled with current_time(),
 * which is site-local, so parse it that way.
 *
 * @param string $when Value from <input type="datetime-local">.
 * @return int
 */
function abh_timestamp_from_site_datetime( $when ) {
	$when = trim( str_replace( 'T', ' ', (string) $when ) );
	if ( $when === '' ) {
		return time();
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $when ) ) {
		$when .= ':00';
	}
	if ( function_exists( 'wp_timezone' ) ) {
		$dt = date_create( $when, wp_timezone() );
		if ( $dt instanceof DateTimeInterface ) {
			return $dt->getTimestamp();
		}
	}
	$ts = strtotime( $when );
	return $ts ? $ts : time();
}

/**
 * Next open pattern time in the site timezone.
 *
 * Skips mornings already pending or held. The clocks are Settings → Writeup drafts.
 *
 * @return string datetime-local value, Y-m-d\TH:i.
 */
function abh_next_default_schedule_local() {
	if ( function_exists( 'abh_writeup_next_free_pattern_slot' ) ) {
		$free = abh_writeup_next_free_pattern_slot();
		if ( $free !== '' ) {
			return $free;
		}
	}
	$clock = function_exists( 'abh_writeup_default_clock' ) ? abh_writeup_default_clock() : '09:00';
	$parts = explode( ':', $clock );
	$hour  = isset( $parts[0] ) ? (int) $parts[0] : 9;
	$min   = isset( $parts[1] ) ? (int) $parts[1] : 0;
	$tz    = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$now   = new DateTimeImmutable( 'now', $tz );
	$slot  = $now->setTime( $hour, $min, 0 );
	if ( $slot->getTimestamp() <= time() + 30 ) {
		$slot = $slot->modify( '+1 day' );
	}
	return $slot->format( 'Y-m-d\TH:i' );
}

/**
 * Publish a writeup onto a movie page (site first). Optional Facebook push is separate.
 *
 * @param int   $movie_id Movie post ID.
 * @param array $args {
 *   @type string   $writeup
 *   @type int[]    $image_ids
 *   @type string   $published_at
 *   @type string   $physical_notes
 *   @type array    $editions
 *   @type bool     $push_fb_when_live
 *   @type bool     $fb_footer_viewing_options
 *   @type string   $fb_first_comment
 *   @type bool     $fb_first_comment_link
 * }
 * @return true|WP_Error
 */
function abh_publish_movie_writeup( $movie_id, $args ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}

	$args = wp_parse_args(
		$args,
		array(
			'writeup'           => '',
			'image_ids'         => array(),
			'published_at'      => '',
			'physical_notes'            => null,
			'editions'                  => null,
			'push_fb_when_live'         => false,
			'fb_footer_viewing_options' => true,
			'fb_first_comment'          => null,
			'fb_first_comment_link'     => null,
			'categories'                => null,
			'as_draft'                  => false,
			'angle'                     => null,
			'related_ids'               => null,
			'physical_prompt'           => null,
			'keep_live'                 => false,
			'skip_tmdb_fill'            => false,
		)
	);

	$writeup = trim( (string) $args['writeup'] );
	if ( function_exists( 'abh_fb_clean_writeup' ) ) {
		$writeup = abh_fb_clean_writeup( $writeup );
	} else {
		$writeup = sanitize_textarea_field( $writeup );
	}
	$as_draft = ! empty( $args['as_draft'] );
	if ( $writeup === '' && ! $as_draft ) {
		return new WP_Error( 'abh_writeup', 'Writeup text is required.' );
	}

	$when = trim( (string) $args['published_at'] );
	$ts   = $when !== '' ? abh_timestamp_from_site_datetime( $when ) : time();
	// Match Facebook Graph created_time style for home-loop COALESCE sort.
	$fb_time   = gmdate( 'Y-m-d\TH:i:sO', $ts );
	$is_future = $ts > time();

	update_post_meta( $movie_id, 'abh_editorial', $writeup );
	update_post_meta( $movie_id, 'abh_editorial_manual', '1' );
	if ( empty( $args['keep_live'] ) ) {
		update_post_meta( $movie_id, 'abh_fb_post_time', $fb_time );
	}

	$items = function_exists( 'abh_writeup_gallery_sanitize' )
		? abh_writeup_gallery_sanitize( $args['image_ids'] )
		: array();
	$skip_fill = ! empty( $args['skip_tmdb_fill'] )
		|| ( function_exists( 'abh_writeup_gallery_had_deletes' ) && abh_writeup_gallery_had_deletes() );
	if ( $as_draft && ! $items && ! $skip_fill && function_exists( 'abh_movie_ensure_tmdb_writeup_photos' ) ) {
		$items = abh_movie_ensure_tmdb_writeup_photos( $movie_id );
	}
	if ( function_exists( 'abh_writeup_gallery_save' ) ) {
		abh_writeup_gallery_save( $movie_id, $items );
	} elseif ( function_exists( 'abh_fb_sync_gallery_ids' ) ) {
		abh_fb_sync_gallery_ids( $movie_id, function_exists( 'abh_writeup_gallery_attachment_ids' ) ? abh_writeup_gallery_attachment_ids( $items ) : array() );
	}

	if ( $args['editions'] !== null && function_exists( 'abh_save_movie_editions' ) ) {
		abh_save_movie_editions( $movie_id, (array) $args['editions'] );
	}
	if ( $as_draft && function_exists( 'abh_movie_ensure_physical_editions' ) ) {
		$have_editions = function_exists( 'abh_edition_list' ) ? abh_edition_list( $movie_id ) : array();
		if ( ! $have_editions ) {
			$prompt = $args['physical_prompt'] !== null
				? (string) $args['physical_prompt']
				: (string) get_post_meta( $movie_id, 'abh_claude_physical_prompt', true );
			abh_movie_ensure_physical_editions( $movie_id, $prompt );
		}
	}
	if ( $args['physical_notes'] !== null && function_exists( 'abh_apply_physical_notes' ) ) {
		$notes = function_exists( 'abh_physical_notes_keep_links' )
			? abh_physical_notes_keep_links( (string) $args['physical_notes'], '' )
			: trim( (string) $args['physical_notes'] );
		abh_apply_physical_notes( $movie_id, $notes, 'staff', false );
	}

	if ( function_exists( 'abh_fb_save_footer_flag' ) ) {
		abh_fb_save_footer_flag( $movie_id, ! empty( $args['fb_footer_viewing_options'] ) );
	}
	if ( $args['fb_first_comment'] !== null && function_exists( 'abh_fb_save_first_comment' ) ) {
		abh_fb_save_first_comment( $movie_id, $args['fb_first_comment'] );
	}
	if ( $args['fb_first_comment_link'] !== null && function_exists( 'abh_fb_save_first_comment_link' ) ) {
		abh_fb_save_first_comment_link( $movie_id, ! empty( $args['fb_first_comment_link'] ) );
	}

	if ( $args['categories'] !== null && function_exists( 'abh_set_movie_core_categories' ) ) {
		abh_set_movie_core_categories( $movie_id, (array) $args['categories'] );
	}

	if ( $args['angle'] !== null && function_exists( 'abh_claude_save_brief' ) ) {
		abh_claude_save_brief( $movie_id, (string) $args['angle'], $args['related_ids'] );
	}

	if ( $args['physical_prompt'] !== null && function_exists( 'abh_claude_save_physical_prompt' ) ) {
		abh_claude_save_physical_prompt( $movie_id, (string) $args['physical_prompt'] );
	}

	// An already-live writeup stays on the homepage. Save draft and a future time are the ways off it.
	if ( ! empty( $args['keep_live'] ) ) {
		clean_post_cache( $movie_id );
		if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
			abh_schedule_listing_cache_purge( $movie_id );
		}
		return true;
	}

	if ( $as_draft ) {
		update_post_meta( $movie_id, 'abh_writeup_draft', '1' );
		if ( function_exists( 'abh_movie_touch_writeup_draft' ) ) {
			abh_movie_touch_writeup_draft( $movie_id );
		}
		$when_raw = trim( (string) $args['published_at'] );
		if ( $when_raw !== '' ) {
			update_post_meta( $movie_id, 'abh_writeup_draft_when', $when_raw );
		}
		update_post_meta( $movie_id, 'abh_writeup_draft_fb', ! empty( $args['push_fb_when_live'] ) ? '1' : '0' );
		delete_post_meta( $movie_id, 'abh_writeup_hold_until' );
		delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
		wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $movie_id ) );
		clean_post_cache( $movie_id );
		if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
			abh_schedule_listing_cache_purge( $movie_id );
		}
		return true;
	}

	delete_post_meta( $movie_id, 'abh_writeup_draft' );
	delete_post_meta( $movie_id, 'abh_writeup_draft_when' );
	delete_post_meta( $movie_id, 'abh_writeup_draft_fb' );
	delete_post_meta( $movie_id, 'abh_writeup_pending_at' );
	delete_post_meta( $movie_id, 'abh_writeup_draft_touched_at' );
	delete_post_meta( $movie_id, 'abh_tmdb_stills_pulled_at' );

	$post_update = array(
		'ID'          => $movie_id,
		'post_status' => 'publish',
	);
	if ( $is_future ) {
		// Do not set a future post_date — WordPress would take the movie page offline.
		$post_update['post_date']     = current_time( 'mysql' );
		$post_update['post_date_gmt'] = current_time( 'mysql', true );
		$post_update['edit_date']     = true;
	} else {
		$post_update['post_date']     = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ), 'Y-m-d H:i:s' );
		$post_update['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $ts );
		$post_update['edit_date']     = true;
	}
	wp_update_post( $post_update );

	if ( function_exists( 'abh_writeup_schedule_go_live' ) ) {
		abh_writeup_schedule_go_live( $movie_id, $ts, ! empty( $args['push_fb_when_live'] ) && $is_future );
		if ( $is_future && function_exists( 'abh_writeup_place_held' ) ) {
			abh_writeup_place_held( $movie_id, $ts );
		}
	} elseif ( $is_future ) {
		update_post_meta( $movie_id, 'abh_writeup_hold_until', $ts );
	} else {
		delete_post_meta( $movie_id, 'abh_writeup_hold_until' );
	}

	clean_post_cache( $movie_id );
	if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
		abh_schedule_listing_cache_purge( $movie_id );
	}

	return true;
}

add_action(
	'admin_menu',
	function () {
		$cap  = 'manage_options';
		$page = 'abh-compose-writeup';
		$cb   = 'abh_compose_writeup_page';
		// Prefer under Movies CPT if it exists.
		if ( post_type_exists( 'movie' ) ) {
			add_submenu_page(
				'edit.php?post_type=movie',
				'Compose',
				'Compose',
				$cap,
				$page,
				$cb
			);
		} else {
			add_menu_page(
				'Compose',
				'Compose',
				$cap,
				$page,
				$cb,
				'dashicons-edit-large',
				58
			);
		}
	}
);

// Compose writeup replaces the blank movie editor. Keep create capability so Compose can insert posts.
add_action(
	'admin_menu',
	function () {
		if ( ! post_type_exists( 'movie' ) ) {
			return;
		}
		remove_submenu_page( 'edit.php?post_type=movie', 'post-new.php?post_type=movie' );
		abh_reorder_movie_admin_menu();
	},
	999
);

/**
 * ABH Movies: Compose, Movie entries, Physical media, Categories, Facebook.
 */
function abh_reorder_movie_admin_menu() {
	global $submenu;
	$parent = 'edit.php?post_type=movie';
	if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
		return;
	}
	$want = array(
		'abh-compose-writeup',
		'edit.php?post_type=movie',
		'edit.php?post_type=abh_disc',
		'taxonomy=movie_category',
		'abh-facebook-performance',
	);
	$by_slug = array();
	foreach ( $submenu[ $parent ] as $item ) {
		$slug = isset( $item[2] ) ? (string) $item[2] : '';
		if ( $slug === 'edit.php?post_type=abh_disc' ) {
			$item[0] = 'Physical media';
		}
		$by_slug[ $slug ] = $item;
	}
	$ordered = array();
	$used    = array();
	foreach ( $want as $needle ) {
		foreach ( $by_slug as $slug => $item ) {
			if ( isset( $used[ $slug ] ) ) {
				continue;
			}
			$match = ( $needle === 'taxonomy=movie_category' )
				? ( strpos( $slug, $needle ) !== false )
				: ( $slug === $needle );
			if ( ! $match ) {
				continue;
			}
			$ordered[]     = $item;
			$used[ $slug ] = true;
			break;
		}
	}
	foreach ( $by_slug as $slug => $item ) {
		if ( ! isset( $used[ $slug ] ) ) {
			$ordered[] = $item;
		}
	}
	$submenu[ $parent ] = $ordered;
}

add_action(
	'load-post-new.php',
	function () {
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
		if ( $post_type !== 'movie' ) {
			return;
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=movie&page=abh-compose-writeup' ) );
		exit;
	}
);

/**
 * Classic movie editor, for the poster, credits, and web address.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_movie_page_editor_url( $movie_id ) {
	return admin_url( 'post.php?post=' . (int) $movie_id . '&action=edit&abh_page=1' );
}

add_filter(
	'get_edit_post_link',
	function ( $link, $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'movie' ) {
			return $link;
		}
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return $link;
		}
		return abh_compose_writeup_url( $post->ID );
	},
	10,
	2
);

add_action(
	'load-post.php',
	function () {
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] !== 'GET' ) {
			return;
		}
		if ( ! empty( $_GET['abh_page'] ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'edit';
		if ( $action !== 'edit' ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || $post->post_type !== 'movie' ) {
			return;
		}
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return;
		}
		wp_safe_redirect( abh_compose_writeup_url( $post_id ) );
		exit;
	}
);

add_action(
	'edit_form_top',
	function ( $post ) {
		if ( ! $post || $post->post_type !== 'movie' || empty( $_GET['abh_page'] ) ) {
			return;
		}
		echo '<input type="hidden" name="abh_page" value="1" />';
	}
);

add_filter(
	'redirect_post_location',
	function ( $location, $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || $post->post_type !== 'movie' || empty( $_POST['abh_page'] ) ) {
			return $location;
		}
		$message = 1;
		if ( preg_match( '/(?:\?|&)message=(\d+)/', (string) $location, $match ) ) {
			$message = (int) $match[1];
		}
		return add_query_arg(
			array(
				'post'     => (int) $post_id,
				'action'   => 'edit',
				'abh_page' => '1',
				'message'  => $message,
			),
			admin_url( 'post.php' )
		);
	},
	20,
	2
);

add_filter(
	'post_row_actions',
	function ( $actions, $post ) {
		if ( ! $post instanceof WP_Post || $post->post_type !== 'movie' ) {
			return $actions;
		}
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return $actions;
		}
		$actions['abh_movie_page'] = '<a href="' . esc_url( abh_movie_page_editor_url( $post->ID ) ) . '">Edit Movie Page</a>';
		if ( function_exists( 'abh_movie_needs_preview_link' ) && abh_movie_needs_preview_link( $post->ID ) ) {
			$preview = abh_movie_preview_url( $post->ID );
			if ( $preview !== '' ) {
				$actions['abh_preview'] = '<a href="' . esc_url( $preview ) . '" target="_blank" rel="noopener">Preview</a>';
			}
		}
		return $actions;
	},
	10,
	2
);

function abh_compose_is_admin_screen( $hook = '' ) {
	if ( isset( $_GET['page'] ) && (string) wp_unslash( $_GET['page'] ) === 'abh-compose-writeup' ) {
		return true;
	}
	if ( strpos( (string) $hook, 'abh-compose-writeup' ) !== false ) {
		return true;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && strpos( (string) $screen->id, 'abh-compose-writeup' ) !== false;
}

// Other plugins print admin notices on every screen. Compose keeps its own messages inside the page.
add_action(
	'in_admin_header',
	function () {
		if ( ! abh_compose_is_admin_screen() ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	},
	1000
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( ! abh_compose_is_admin_screen( $hook ) ) {
			return;
		}
		wp_enqueue_media();
	}
);

add_action(
	'admin_head',
	function () {
		if ( ! abh_compose_is_admin_screen() ) {
			return;
		}
		echo '<style id="abh-compose-writeup-css">
.abh-compose-wrap { max-width: 52rem; }
.abh-compose-wrap .abh-compose-card {
  background: #fff; border: 1px solid #c3c4c7; border-radius: 8px;
  padding: 1.25rem 1.5rem; margin: 1rem 0 1.5rem; box-shadow: 0 1px 1px rgba(0,0,0,.04);
}
.abh-compose-wrap .abh-compose-modes { display: flex; gap: .75rem; margin: 0 0 1rem; flex-wrap: wrap; }
.abh-compose-wrap .abh-compose-modes label {
  display: inline-flex; align-items: center; gap: .4rem;
  padding: .45rem .85rem; border: 1px solid #c3c4c7; border-radius: 999px;
  background: #f6f7f7; cursor: pointer; font-weight: 600;
}
.abh-compose-wrap .abh-compose-modes label.is-active {
  background: #1a2d38; border-color: #1a2d38; color: #fff;
}
.abh-compose-wrap.is-manual-entry .abh-claude-for-tmdb,
.abh-compose-wrap.is-manual-entry .abh-write-one-tmdb-copy { display: none !important; }
.abh-compose-wrap .abh-write-one-manual-copy { display: none; }
.abh-compose-wrap.is-manual-entry .abh-write-one-manual-copy { display: block; }
.abh-compose-wrap .abh-field { margin: 0 0 1rem; }
.abh-compose-wrap #abh-write-one-card .abh-compose-panel + .abh-claude-brief,
.abh-compose-wrap #abh-write-one-card .abh-compose-panel + .abh-field {
  margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid #dcdcde;
}
.abh-compose-wrap .abh-claude-brief { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; align-items: start; }
.abh-compose-wrap .abh-claude-brief .abh-field { margin-bottom: 1rem; }
.abh-compose-wrap .abh-claude-brief input[type="search"],
.abh-compose-wrap .abh-claude-brief textarea,
.abh-compose-wrap #abh_claude_physical_prompt { width: 100%; max-width: 100%; height: 30px; min-height: 30px; box-sizing: border-box; line-height: 28px; padding: 0 8px; }
.abh-compose-wrap .abh-claude-brief textarea,
.abh-compose-wrap #abh_claude_physical_prompt { resize: vertical; overflow: auto; }
@media (max-width: 782px) { .abh-compose-wrap .abh-claude-brief { grid-template-columns: 1fr; } }
.abh-compose-wrap .abh-field label { display: block; font-weight: 600; margin: 0 0 .35rem; }
.abh-compose-wrap .abh-writeup-head { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin: 0 0 .35rem; flex-wrap: wrap; }
.abh-compose-wrap .abh-writeup-head label { margin: 0; }
.abh-compose-wrap .abh-writeup-actions { display: inline-flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
.abh-compose-wrap .abh-fact-check { margin: .6rem 0 0; padding: .75rem 1rem; background: #fff8e5; border: 1px solid #dcdcde; border-left: 4px solid #dba617; border-radius: 4px; }
.abh-compose-wrap .abh-fact-check[hidden] { display: none; }
.abh-compose-wrap .abh-fact-check.is-clean { background: #edfaef; border-left-color: #00a32a; }
.abh-compose-wrap .abh-fact-check.is-error { background: #fcf0f1; border-left-color: #d63638; }
.abh-compose-wrap .abh-fact-check-head { margin: 0 0 .4rem; }
.abh-compose-wrap .abh-fact-check-body { white-space: pre-wrap; }
.abh-compose-wrap .abh-fact-check-wait { display: flex; align-items: center; gap: .6rem; margin: 0 0 .5rem; }
.abh-compose-wrap .abh-fact-check-wait[hidden] { display: none; }
/* wp-admin gives every .button a display of its own, which beats the rule a
   browser applies to [hidden], so a hidden button has to say so. The Re-draft
   button is the one button in this panel that comes and goes. */
.abh-compose-wrap .abh-fact-check-redo[hidden] { display: none; }
.abh-compose-wrap .abh-writeup-sources { margin: .5rem 0 0; padding: .6rem .9rem; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 4px; }
.abh-compose-wrap .abh-writeup-sources[hidden] { display: none; }
.abh-compose-wrap .abh-writeup-sources-head { margin: 0 0 .35rem; }
.abh-compose-wrap .abh-writeup-sources ul { margin: 0; padding-left: 1.2rem; list-style: disc; }
.abh-compose-wrap .abh-writeup-sources li { margin: 0 0 .2rem; }
.abh-compose-wrap .abh-writeup-sources-host { color: #646970; }
.abh-compose-wrap .abh-fact-check-bar { flex: 1 1 auto; height: 6px; background: #ecd9a4; border-radius: 3px; overflow: hidden; }
.abh-compose-wrap .abh-fact-check-bar span { display: block; width: 32%; height: 100%; background: #dba617; border-radius: 3px; animation: abh-fact-check-sweep 1.5s ease-in-out infinite; }
.abh-compose-wrap .abh-fact-check.is-clean .abh-fact-check-bar span { background: #00a32a; }
.abh-compose-wrap .abh-fact-check.is-error .abh-fact-check-bar span { background: #d63638; }
.abh-compose-wrap .abh-fact-check-clock { color: #646970; font-variant-numeric: tabular-nums; white-space: nowrap; }
@keyframes abh-fact-check-sweep { from { margin-left: -32%; } to { margin-left: 100%; } }
@media (prefers-reduced-motion: reduce) { .abh-compose-wrap .abh-fact-check-bar span { animation: none; width: 100%; } }
.abh-compose-wrap .abh-physical-buttons { display: flex; flex-wrap: wrap; gap: .4rem; margin-left: auto; }
.abh-compose-wrap .abh-writeup-label { display: inline-flex; align-items: baseline; gap: .5rem; }
.abh-compose-wrap .abh-writeup-label .description { margin: 0; font-weight: 400; }
.abh-compose-wrap .abh-claude-samples { margin: .75rem 0 0; padding: .75rem 1rem; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 6px; }
.abh-compose-wrap .abh-claude-samples > summary { cursor: pointer; font-weight: 600; }
.abh-compose-wrap .abh-claude-sample { margin: 1rem 0 0; padding-top: 1rem; border-top: 1px solid #dcdcde; }
.abh-compose-wrap .abh-claude-sample:first-of-type { margin-top: .75rem; }
.abh-compose-wrap .abh-claude-sample-title { margin: 0 0 .4rem; font-weight: 600; }
.abh-compose-wrap .abh-claude-sample-hits { margin: 0 0 .5rem; color: #646970; font-size: 12px; }
.abh-compose-wrap .abh-claude-sample-text { white-space: normal; line-height: 1.5; }
.abh-compose-wrap .abh-plot-facts { margin: .75rem 0 0; padding: .75rem 1rem; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 6px; }
.abh-compose-wrap .abh-plot-facts > summary { cursor: pointer; font-weight: 600; }
.abh-compose-wrap .abh-plot-facts > summary .abh-plot-facts-origin { font-weight: 400; color: #646970; }
.abh-compose-wrap .abh-plot-facts-text { margin: .75rem 0 0; white-space: normal; line-height: 1.5; }
.abh-compose-wrap .abh-plot-facts .description { margin: .4rem 0 0; }
.abh-compose-wrap .abh-plot-borrowed {
  margin: 0 0 1rem; padding: .75rem 1rem; background: #fcf9e8;
  border: 1px solid #dba617; border-left-width: 4px; border-radius: 6px;
}
.abh-compose-wrap .abh-plot-borrowed p { margin: 0 0 .5rem; }
.abh-compose-wrap .abh-plot-borrowed ul { margin: 0; padding-left: 1.25rem; list-style: disc; }
.abh-compose-wrap .abh-plot-borrowed li { margin: 0 0 .5rem; }
.abh-compose-wrap .abh-plot-borrowed-src { font-weight: 600; }
.abh-compose-wrap .abh-plot-borrowed q { font-style: italic; }
.abh-compose-wrap .abh-report-borrowed {
  margin: .6rem 0 0; padding: .75rem 1rem; background: #fff;
  border: 1px solid #dcdcde; border-left: 4px solid #d63638; border-radius: 6px;
}
.abh-compose-wrap .abh-report-borrowed p { margin: 0 0 .5rem; }
.abh-compose-wrap .abh-report-borrowed ul { margin: 0; padding-left: 1.25rem; list-style: disc; }
.abh-compose-wrap .abh-report-borrowed li { margin: 0 0 .5rem; }
.abh-compose-wrap .abh-report-borrowed-src { font-weight: 600; }
.abh-compose-wrap .abh-report-borrowed q { font-style: italic; }
.abh-compose-wrap.is-manual-entry .abh-plot-borrowed { display: none !important; }
.abh-compose-wrap .abh-suggest-steer { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin: .5rem 0 0; }
.abh-compose-wrap .abh-steer-heading { display: block; font-weight: 600; margin: 0 0 .35rem; }
.abh-compose-wrap .abh-steer-leans { display: flex; gap: .5rem; flex-wrap: wrap; margin: 0 0 .35rem; }
.abh-compose-wrap .abh-steer-leans label {
  display: inline-flex; align-items: center; gap: .35rem;
  padding: .35rem .75rem; border: 1px solid #c3c4c7; border-radius: 999px;
  background: #f6f7f7; cursor: pointer; font-weight: 600;
}
.abh-compose-wrap .abh-steer-leans label.is-active {
  background: #1a2d38; border-color: #1a2d38; color: #fff;
}
.abh-compose-wrap .abh-steer-leans input { margin: 0; }
.abh-compose-wrap .abh-suggest-steer input[type="text"],
.abh-compose-wrap .abh-suggest-steer select { width: 100%; max-width: 100%; }
@media (max-width: 782px) { .abh-compose-wrap .abh-suggest-steer { grid-template-columns: 1fr; } }
.abh-compose-wrap .abh-agent-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin: .75rem 0; }
.abh-compose-wrap .abh-agent-log { margin: .75rem 0 0; padding-left: 1.25rem; }
.abh-compose-wrap .abh-agent-log:empty { display: none; }
.abh-compose-wrap .abh-field .description { margin: .35rem 0 0; color: #646970; }
.abh-compose-wrap textarea.abh-writeup { width: 100%; min-height: 14rem; font-size: 14px; line-height: 1.5; }
.abh-compose-wrap .abh-row { display: grid; grid-template-columns: 1fr 8rem; gap: 1rem; }
@media (max-width: 600px) { .abh-compose-wrap .abh-row { grid-template-columns: 1fr; } }
.abh-compose-wrap .abh-tmdb-results { list-style: none; margin: .5rem 0 0; padding: 0; border: 1px solid #dcdcde; border-radius: 6px; max-height: 16rem; overflow: auto; display: none; }
.abh-compose-wrap .abh-tmdb-results li { margin: 0; border-bottom: 1px solid #f0f0f1; }
.abh-compose-wrap .abh-tmdb-results li:last-child { border-bottom: 0; }
.abh-compose-wrap .abh-tmdb-results button {
  display: flex; gap: .75rem; align-items: center; width: 100%; text-align: left;
  padding: .55rem .75rem; border: 0; background: transparent; cursor: pointer;
}
.abh-compose-wrap .abh-tmdb-results button:hover { background: #f0f6fc; }
.abh-compose-wrap .abh-tmdb-results img { width: 36px; height: 54px; object-fit: cover; border-radius: 3px; background: #dcdcde; }
.abh-compose-wrap .abh-suggest-results { max-height: 24rem; }
.abh-compose-wrap .abh-suggest-results button { align-items: flex-start; }
.abh-compose-wrap .abh-suggest-results .abh-suggest-why { display: block; color: #646970; font-weight: 400; margin-top: .2rem; }
.abh-compose-wrap .abh-claude-picks { list-style: none; margin: .5rem 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: .4rem; }
.abh-compose-wrap .abh-claude-picks li { display: inline-flex; align-items: center; gap: .35rem; background: #f0f0f1; border-radius: 999px; padding: .15rem .35rem .15rem .7rem; }
.abh-compose-wrap .abh-claude-picks button { border: 0; background: transparent; cursor: pointer; font-size: 16px; line-height: 1; color: #50575e; }
.abh-compose-wrap .abh-selected-movie {
  display: none; margin: .75rem 0 0; padding: .75rem 1rem; background: #f0f6fc;
  border-left: 4px solid #2271b1; border-radius: 2px;
}
.abh-compose-wrap .abh-selected-movie:not([hidden]) { display: block; }
.abh-compose-wrap .abh-thumbs { display: flex; flex-wrap: wrap; gap: .5rem; margin: .5rem 0; }
.abh-compose-wrap .abh-thumbs .abh-thumb {
  position: relative; width: 72px; height: 72px; border-radius: 4px; overflow: hidden;
  border: 1px solid #c3c4c7; background: #f0f0f1;
}
.abh-compose-wrap .abh-thumbs .abh-thumb { cursor: zoom-in; touch-action: none; -webkit-user-select: none; user-select: none; }
.abh-compose-wrap .abh-thumbs .abh-thumb.is-sortable { cursor: grab; }
.abh-compose-wrap .abh-thumbs .abh-thumb.is-dragging { opacity: .45; cursor: grabbing; }
.abh-compose-wrap .abh-thumbs .abh-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; pointer-events: none; }
.abh-compose-wrap .abh-thumbs .abh-thumb button {
  position: absolute; top: 2px; right: 2px; width: 22px; height: 22px; border: 0;
  border-radius: 50%; background: rgba(0,0,0,.65); color: #fff; cursor: pointer; line-height: 1; z-index: 1;
}
.abh-compose-wrap .abh-thumbs .abh-thumb.is-delete { outline: 2px solid #b32d2e; outline-offset: 1px; opacity: .55; }
.abh-compose-wrap .abh-thumbs .abh-thumb-delete { position: absolute; left: 2px; bottom: 2px; z-index: 1; margin: 0; padding: 2px; background: rgba(0,0,0,.55); border-radius: 3px; line-height: 0; cursor: pointer; }
.abh-compose-wrap .abh-thumbs .abh-thumb-delete input { margin: 0; width: 16px; height: 16px; }
.abh-still-lightbox { position: fixed; inset: 0; z-index: 100000; background: rgba(0,0,0,.82); display: flex; align-items: center; justify-content: center; padding: 2rem; }
.abh-still-lightbox[hidden] { display: none; }
.abh-still-lightbox img { max-width: min(1280px, 96vw); max-height: 92vh; width: auto; height: auto; object-fit: contain; box-shadow: 0 8px 40px rgba(0,0,0,.45); background: #111; }
.abh-still-lightbox-close { position: absolute; top: 12px; right: 16px; width: 36px; height: 36px; border: 0; border-radius: 50%; background: rgba(255,255,255,.15); color: #fff; font-size: 22px; line-height: 1; cursor: pointer; }
.abh-compose-wrap .abh-datetime-row { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.abh-compose-wrap .abh-checks label { display: flex; align-items: flex-start; gap: .45rem; font-weight: 500; margin: 0 0 .45rem; }
.abh-compose-wrap .abh-checks label input { margin-top: .15rem; }
.abh-compose-wrap #abh_fb_first_comment_wrap { margin: .15rem 0 0; }
.abh-compose-wrap #abh_fb_first_comment_wrap textarea { margin: 0 0 .35rem; }
.abh-compose-wrap #abh_fb_first_comment_wrap label { margin-top: .15rem; }
.abh-compose-wrap .abh-actions { display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; margin-top: 1.25rem; }
.abh-compose-wrap .button-primary.abh-publish { background: #d48b1f; border-color: #b67818; text-shadow: none; box-shadow: none; }
.abh-compose-wrap .button-primary.abh-publish:hover { background: #c27d18; border-color: #a56c14; }
.abh-compose-panel[hidden] { display: none !important; }
.abh-compose-wrap .abh-film-facts-wrap { margin: 1.25rem 0 0; }
.abh-compose-wrap .abh-film-facts-wrap > summary { cursor: pointer; font-weight: 600; font-size: 14px; }
.abh-compose-wrap .abh-film-facts { display: grid; grid-template-columns: 1fr 1fr; gap: 0 1rem; margin-top: .75rem; }
.abh-compose-wrap .abh-film-facts .abh-span { grid-column: 1 / -1; }
.abh-compose-wrap .abh-film-facts input[type="text"],
.abh-compose-wrap .abh-film-facts textarea { width: 100%; max-width: 100%; box-sizing: border-box; }
@media (max-width: 782px) { .abh-compose-wrap .abh-film-facts { grid-template-columns: 1fr; } }
.abh-compose-wrap .abh-edition-row {
  display: grid; grid-template-columns: 8.5rem minmax(10rem, 1fr) 9rem minmax(16rem, 1.4fr);
  gap: .5rem; align-items: end; margin: 0 0 .65rem; padding: .75rem;
  background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 6px;
}
.abh-compose-wrap .abh-edition-field { margin: 0; }
.abh-compose-wrap .abh-edition-field label { margin: 0 0 .25rem; font-weight: 600; font-size: 12px; }
.abh-compose-wrap .abh-edition-field select,
.abh-compose-wrap .abh-edition-field input { width: 100%; max-width: 100%; box-sizing: border-box; min-width: 0; }
.abh-compose-wrap .abh-edition-remove-wrap { margin: 0 0 6px; }
.abh-compose-wrap .abh-edition-remove { padding: 0; }
.abh-compose-wrap .abh-edition-prior { grid-column: 1 / -1; }
@media (max-width: 782px) { .abh-compose-wrap .abh-edition-row { grid-template-columns: 1fr 1fr; } }
</style>';
	}
);

/**
 * Core Movie Category slugs checked on the Compose form for this submission.
 *
 * @return string[] Subset of Cult / Independent / International.
 */
function abh_compose_posted_category_slugs() {
	$core = function_exists( 'abh_movie_core_category_slugs' )
		? abh_movie_core_category_slugs()
		: array( 'cult', 'independent', 'international' );
	$out = array();
	foreach ( $core as $slug ) {
		if ( ! empty( $_POST[ 'abh_cat_' . $slug ] ) ) {
			$out[] = $slug;
		}
	}
	return $out;
}

function abh_compose_writeup_handle_post() {
	if ( ! abh_user_can_compose_writeup() ) {
		return new WP_Error( 'abh_cap', 'Forbidden.' );
	}
	if ( ! isset( $_POST['abh_compose_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_compose_nonce'] ), 'abh_compose_writeup' ) ) {
		return new WP_Error( 'abh_nonce', 'Invalid form submission.' );
	}

	if ( ! empty( $_POST['abh_compose_retract_fb'] ) ) {
		$movie_id = isset( $_POST['abh_movie_id'] ) ? (int) $_POST['abh_movie_id'] : 0;
		$post     = $movie_id ? get_post( $movie_id ) : null;
		if ( ! $post || $post->post_type !== 'movie' ) {
			return new WP_Error( 'abh_movie', 'Open a movie before taking down its Facebook post.' );
		}
		if ( ! function_exists( 'abh_fb_retract_movie_post' ) ) {
			return new WP_Error( 'abh_fb_retract', 'Facebook take-down is not available.' );
		}
		$out = abh_fb_retract_movie_post( $movie_id );
		return array(
			'movie_id'     => $movie_id,
			'title'        => get_the_title( $movie_id ),
			'url'          => get_permalink( $movie_id ),
			'local'        => false,
			'fb'           => null,
			'fb_retracted' => true,
			'fb_deleted'   => ! empty( $out['deleted'] ),
			'fb_warning'   => isset( $out['warning'] ) ? (string) $out['warning'] : '',
		);
	}

	$push_only = ! empty( $_POST['abh_compose_push_fb'] );
	if ( $push_only ) {
		$movie_id = isset( $_POST['abh_movie_id'] ) ? (int) $_POST['abh_movie_id'] : 0;
		$post     = $movie_id ? get_post( $movie_id ) : null;
		if ( ! $post || $post->post_type !== 'movie' ) {
			return new WP_Error( 'abh_movie', 'Publish the writeup on the site first.' );
		}
		$writeup = function_exists( 'abh_movie_editorial' ) ? abh_movie_editorial( $movie_id ) : (string) get_post_meta( $movie_id, 'abh_editorial', true );
		if ( trim( (string) $writeup ) === '' ) {
			return new WP_Error( 'abh_writeup', 'Publish the writeup on the site first.' );
		}
		$out = array(
			'movie_id' => $movie_id,
			'url'      => get_permalink( $movie_id ),
			'title'    => get_the_title( $movie_id ),
			'local'    => false,
			'fb'       => null,
		);
		if ( ! function_exists( 'abh_fb_push_movie_writeup' ) ) {
			$out['fb'] = array( 'ok' => false, 'error' => 'Facebook publish is not available.' );
			return $out;
		}
		$fb = abh_fb_push_movie_writeup( $movie_id );
		$out['fb'] = is_wp_error( $fb )
			? array(
				'ok'    => false,
				'error' => $fb->get_error_message(),
				'code'  => $fb->get_error_code(),
			)
			: array_merge( array( 'ok' => true ), $fb );
		return $out;
	}

	if ( ! empty( $_POST['abh_compose_facts'] ) ) {
		$movie_id = isset( $_POST['abh_movie_id'] ) ? (int) $_POST['abh_movie_id'] : 0;
		$post     = $movie_id ? get_post( $movie_id ) : null;
		if ( ! $post || $post->post_type !== 'movie' ) {
			return new WP_Error( 'abh_movie', 'Open a movie before saving film facts.' );
		}
		$facts_result = abh_compose_save_film_facts( $movie_id );
		return array(
			'movie_id'        => $movie_id,
			'title'           => get_the_title( $movie_id ),
			'facts_saved'     => true,
			'trailer_warning' => isset( $facts_result['trailer_warning'] ) ? (string) $facts_result['trailer_warning'] : '',
			'local'           => false,
			'fb'              => null,
		);
	}

	$mode = isset( $_POST['abh_mode'] ) ? sanitize_key( wp_unslash( $_POST['abh_mode'] ) ) : 'tmdb';
	if ( ! in_array( $mode, array( 'tmdb', 'manual' ), true ) ) {
		$mode = 'tmdb';
	}

	$writeup = isset( $_POST['abh_writeup'] ) ? wp_unslash( $_POST['abh_writeup'] ) : '';
	$when    = isset( $_POST['abh_published_at'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_published_at'] ) ) : '';
	$pending = ! empty( $_POST['abh_compose_pending'] );
	if ( $pending ) {
		if ( trim( (string) $writeup ) === '' ) {
			return new WP_Error( 'abh_pending_empty', 'Add a writeup before scheduling it pending approval.' );
		}
		$pending_ts = $when !== '' ? abh_timestamp_from_site_datetime( $when ) : 0;
		if ( $pending_ts <= time() ) {
			return new WP_Error( 'abh_pending_past', 'Choose a future time to schedule pending approval.' );
		}
		$_POST['abh_compose_draft'] = '1';
	}
	$raw_ids = isset( $_POST['abh_image_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_image_ids'] ) ) : '';
	$image_ids = function_exists( 'abh_writeup_gallery_parse' )
		? abh_writeup_gallery_parse( $raw_ids )
		: array_filter( array_map( 'intval', preg_split( '/\s*,\s*/', $raw_ids ) ) );
	$editions  = isset( $_POST['abh_editions'] ) && function_exists( 'abh_edition_rows_from_request' )
		? abh_edition_rows_from_request()
		: null;

	$movie_id = isset( $_POST['abh_movie_id'] ) ? (int) $_POST['abh_movie_id'] : 0;
	if ( $movie_id > 0 ) {
		$have = get_post( $movie_id );
		if ( ! $have || $have->post_type !== 'movie' ) {
			$movie_id = 0;
		}
	}

	if ( $movie_id < 1 ) {
		if ( $mode === 'tmdb' ) {
			$tmdb = isset( $_POST['abh_tmdb_id'] ) ? (string) wp_unslash( $_POST['abh_tmdb_id'] ) : '';
			$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
			if ( $tmdb === '' ) {
				return new WP_Error( 'abh_tmdb', 'Select a movie from TMDB search (or enter a TMDB id).' );
			}
			if ( ! function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
				return new WP_Error( 'abh_ensure', 'Movie create helper unavailable.' );
			}
			$movie_id = (int) abh_ensure_movie_page_from_tmdb( $tmdb );
			if ( ! $movie_id ) {
				return new WP_Error( 'abh_tmdb_load', 'Could not create or find that TMDB movie.' );
			}
		} else {
			$poster_id = isset( $_POST['abh_poster_id'] ) ? (int) $_POST['abh_poster_id'] : 0;
			$result    = abh_create_manual_movie_page(
				array(
					'title'     => isset( $_POST['abh_title'] ) ? wp_unslash( $_POST['abh_title'] ) : '',
					'year'      => isset( $_POST['abh_year'] ) ? wp_unslash( $_POST['abh_year'] ) : '',
					'overview'  => isset( $_POST['abh_overview'] ) ? wp_unslash( $_POST['abh_overview'] ) : '',
					'director'  => isset( $_POST['abh_director'] ) ? wp_unslash( $_POST['abh_director'] ) : '',
					'poster_id' => $poster_id,
				)
			);
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$movie_id = (int) $result;
		}
	}

	$was_live   = false;
	$keep_live  = false;
	$publish_ts = $when !== '' ? abh_timestamp_from_site_datetime( $when ) : time();
	if ( empty( $_POST['abh_compose_pending'] ) && empty( $_POST['abh_compose_draft'] ) && $movie_id > 0 ) {
		$already_held = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $movie_id );
		if ( ! $already_held && $publish_ts > time() + 30 && function_exists( 'abh_writeup_approve_go_live_when' ) ) {
			$when       = abh_writeup_approve_go_live_when( $movie_id, $when );
			$publish_ts = $when !== '' ? abh_timestamp_from_site_datetime( $when ) : time();
		}
	}
	if ( $movie_id > 0 && function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $movie_id ) ) {
		$was_draft = function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id );
		$was_held  = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $movie_id );
		$was_live  = ! $was_draft && ! $was_held;
	}
	if ( $was_live && empty( $_POST['abh_compose_draft'] ) && $publish_ts <= time() ) {
		$fb_time     = (string) get_post_meta( $movie_id, 'abh_fb_post_time', true );
		$existing_ts = $fb_time !== '' ? strtotime( $fb_time ) : 0;
		if ( ! $existing_ts ) {
			$existing_ts = (int) get_post_time( 'U', true, $movie_id );
		}
		// Minute picker round-trip. Leave the homepage time alone unless they changed it.
		$keep_live = $existing_ts > 0 && abs( $publish_ts - $existing_ts ) < 90;
	}

	$mismatch_title = abh_compose_mismatch_title( $movie_id );
	if ( $mismatch_title !== '' && trim( (string) $writeup ) !== '' && ! abh_compose_title_in_writeup( $mismatch_title, $writeup ) && empty( $_POST['abh_title_mismatch_ok'] ) ) {
		return new WP_Error(
			'abh_title_mismatch',
			'The writeup does not mention “' . $mismatch_title . '”. Save anyway?'
		);
	}

	if ( $movie_id > 0 && function_exists( 'abh_movie_apply_gallery_deletes' ) ) {
		$image_ids = abh_movie_apply_gallery_deletes( $movie_id, $raw_ids );
	}
	$trailer_warning = '';
	if ( $movie_id > 0 && isset( $_POST['abh_film_facts'] ) ) {
		$facts_result    = abh_compose_save_film_facts( $movie_id );
		$trailer_warning = isset( $facts_result['trailer_warning'] ) ? (string) $facts_result['trailer_warning'] : '';
	}

	$published = abh_publish_movie_writeup(
		$movie_id,
		array(
			'writeup'           => $writeup,
			'image_ids'         => $image_ids,
			'published_at'      => $when,
			'physical_notes'            => null,
			'editions'                  => $editions,
			'push_fb_when_live'         => ! empty( $_POST['abh_push_fb_when_live'] ) && function_exists( 'abh_fb_can_push' ) && abh_fb_can_push(),
			'fb_footer_viewing_options' => ! empty( $_POST['abh_fb_footer_viewing_options'] ),
			'fb_first_comment'          => isset( $_POST['abh_fb_first_comment'] ) ? wp_unslash( $_POST['abh_fb_first_comment'] ) : '',
			'fb_first_comment_link'     => ! empty( $_POST['abh_fb_first_comment_link'] ),
			'categories'                => abh_compose_posted_category_slugs(),
			'as_draft'                  => ! empty( $_POST['abh_compose_draft'] ),
			'angle'                     => isset( $_POST['abh_claude_angle'] ) ? wp_unslash( $_POST['abh_claude_angle'] ) : null,
			'related_ids'               => isset( $_POST['abh_claude_related_ids'] ) ? wp_unslash( $_POST['abh_claude_related_ids'] ) : null,
			'physical_prompt'           => isset( $_POST['abh_claude_physical_prompt'] ) ? wp_unslash( $_POST['abh_claude_physical_prompt'] ) : null,
			'keep_live'                 => $keep_live,
		)
	);
	if ( is_wp_error( $published ) ) {
		return $published;
	}

	if ( ! empty( $_POST['abh_compose_pending'] ) ) {
		if ( function_exists( 'abh_writeup_place_pending' ) ) {
			abh_writeup_place_pending( $movie_id, $when );
		} else {
			update_post_meta( $movie_id, 'abh_writeup_pending_at', $when );
			update_post_meta( $movie_id, 'abh_editor_go_live_draft', $when );
		}
		return array(
			'movie_id'        => $movie_id,
			'title'           => get_the_title( $movie_id ),
			'pending'         => true,
			'pending_at'      => abh_timestamp_from_site_datetime( $when ),
			'trailer_warning' => $trailer_warning,
			'local'           => false,
			'fb'              => null,
		);
	}

	if ( ! empty( $_POST['abh_compose_draft'] ) ) {
		return array(
			'movie_id'        => $movie_id,
			'title'           => get_the_title( $movie_id ),
			'draft'           => true,
			'was_live'        => $was_live,
			'trailer_warning' => $trailer_warning,
			'local'           => false,
			'fb'              => null,
		);
	}

	$held = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $movie_id );
	$want_fb = ! empty( $_POST['abh_push_fb_when_live'] ) && function_exists( 'abh_fb_can_push' ) && abh_fb_can_push();

	$out = array(
		'movie_id'        => $movie_id,
		'url'             => get_permalink( $movie_id ),
		'title'           => get_the_title( $movie_id ),
		'local'           => true,
		'fb'              => null,
		'scheduled'       => $held,
		'fb_when_live'    => $held && $want_fb,
		'scheduled_at'    => $held ? (int) get_post_meta( $movie_id, 'abh_writeup_hold_until', true ) : 0,
		'updated'         => $keep_live,
		'trailer_warning' => $trailer_warning,
	);

	if ( $want_fb && ! $held && function_exists( 'abh_fb_push_movie_writeup' ) ) {
		$fb = abh_fb_push_movie_writeup( $movie_id );
		$out['fb'] = is_wp_error( $fb )
			? array(
				'ok'    => false,
				'error' => $fb->get_error_message(),
				'code'  => $fb->get_error_code(),
			)
			: array_merge( array( 'ok' => true ), $fb );
	}

	return $out;
}

/**
 * Compose URL for a new writeup, or for an existing movie.
 *
 * @param int $movie_id Movie post ID. 0 opens a blank form.
 * @return string
 */
function abh_compose_writeup_url( $movie_id = 0 ) {
	$args = array(
		'post_type' => 'movie',
		'page'      => 'abh-compose-writeup',
	);
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		$args['movie'] = $movie_id;
	}
	return add_query_arg( $args, admin_url( 'edit.php' ) );
}

/**
 * How Compose should treat an existing movie.
 *
 * @param int $movie_id Movie post ID.
 * @return string new|draft|held|live|catalog
 */
function abh_compose_movie_kind( $movie_id ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return 'new';
	}
	if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id ) ) {
		return 'draft';
	}
	if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $movie_id ) ) {
		return 'held';
	}
	if ( function_exists( 'abh_movie_has_writeup' ) && abh_movie_has_writeup( $movie_id ) ) {
		return 'live';
	}
	return 'catalog';
}

/**
 * Plain title and writeup text for the mismatch check.
 *
 * An ampersand or plus sign counts as the word "and".
 *
 * @param string $text Raw title or writeup.
 * @return string
 */
function abh_compose_norm_match_text( $text ) {
	$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = strtolower( $text );
	$text = str_replace( array( '&', '+' ), ' and ', $text );
	$text = preg_replace( '/[^a-z0-9]+/', ' ', $text );
	$text = preg_replace( '/\s+/', ' ', (string) $text );
	return trim( (string) $text );
}

/**
 * Whether the writeup names this movie.
 *
 * An empty writeup does not warn. A leading The, A, or An can be absent.
 * An ampersand and the word "and" count as the same.
 *
 * @param string $title   Movie title.
 * @param string $writeup Writeup text.
 * @return bool
 */
function abh_compose_title_in_writeup( $title, $writeup ) {
	$title   = trim( (string) $title );
	$writeup = trim( (string) $writeup );
	if ( $title === '' || $writeup === '' ) {
		return true;
	}
	$film = abh_compose_norm_match_text( preg_replace( '/\s*\(\d{4}\)\s*$/', '', $title ) );
	if ( $film === '' ) {
		return true;
	}
	$body = ' ' . abh_compose_norm_match_text( $writeup ) . ' ';
	if ( strpos( $body, ' ' . $film . ' ' ) !== false ) {
		return true;
	}
	$bare = preg_replace( '/^(the|a|an) /', '', $film );
	if ( $bare !== '' && $bare !== $film && strpos( $body, ' ' . $bare . ' ' ) !== false ) {
		return true;
	}
	return false;
}

/**
 * Title to compare with the writeup on save.
 *
 * @param int $movie_id Movie post ID, or 0.
 * @return string
 */
function abh_compose_mismatch_title( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		$title = trim( (string) get_the_title( $movie_id ) );
		if ( $title !== '' ) {
			return $title;
		}
		$title = trim( (string) get_post_meta( $movie_id, 'cf_movie_name', true ) );
		if ( $title !== '' ) {
			return $title;
		}
	}
	if ( isset( $_POST['abh_title'] ) ) {
		$title = sanitize_text_field( wp_unslash( $_POST['abh_title'] ) );
		if ( $title !== '' ) {
			return $title;
		}
	}
	if ( isset( $_POST['abh_fact']['cf_movie_name'] ) ) {
		return sanitize_text_field( wp_unslash( $_POST['abh_fact']['cf_movie_name'] ) );
	}
	return '';
}

/**
 * Catalog fields staff can correct after a TMDB import.
 *
 * @return array<string,array{label:string,wide:bool,digits:bool,hint?:string}>
 */
function abh_compose_film_fact_fields() {
	return array(
		'cf_movie_name'           => array( 'label' => 'Title', 'wide' => false, 'digits' => false ),
		'cf_original_title'       => array( 'label' => 'Original Title', 'wide' => false, 'digits' => false ),
		'cf_release_year'         => array( 'label' => 'Year', 'wide' => false, 'digits' => true ),
		'cf_release_date'         => array( 'label' => 'Release Date', 'wide' => false, 'digits' => false ),
		'cf_theatrical_release'   => array( 'label' => 'US Theatrical', 'wide' => false, 'digits' => false ),
		'cf_digital_release'      => array( 'label' => 'US Digital', 'wide' => false, 'digits' => false ),
		'cf_physical_release'     => array( 'label' => 'US Disc', 'wide' => false, 'digits' => false ),
		'cf_runtime'              => array( 'label' => 'Runtime (Minutes)', 'wide' => false, 'digits' => true ),
		'cf_certification'        => array( 'label' => 'Certification', 'wide' => false, 'digits' => false ),
		'cf_tagline'              => array( 'label' => 'Tagline', 'wide' => true, 'digits' => false ),
		'cf_overview'             => array( 'label' => 'Overview', 'wide' => true, 'digits' => false ),
		'cf_plot'                 => array(
			'label'  => 'Plot facts',
			'wide'   => true,
			'digits' => false,
			'hint'   => 'What the draft may use for plot. Paste a synopsis and click Reduce to plot facts, or write the beats yourself. The box holds facts, never the synopsis it came from. A read-only copy of what the draft is told sits under the Draft box.',
		),
		'cf_production_notes'     => array(
			'label'  => 'Production facts',
			'wide'   => true,
			'digits' => false,
			'hint'   => 'What the filmmakers did to get it made: who was cast or replaced, where and how it was shot, what was cut or banned. Read from the film\'s own encyclopedia article, found by its IMDb id, when a draft runs, and the draft opens on one of these before it opens on the plot. Edit the box and the draft uses your words.',
		),
		'cf_trailer_url'          => array(
			'label'  => 'Trailer URL',
			'wide'   => true,
			'digits' => false,
			'hint'   => 'YouTube link or video id. Add this when TMDB has no trailer. A later TMDB refresh keeps it.',
		),
		'cf_trailer_name'         => array(
			'label'  => 'Trailer Label',
			'wide'   => false,
			'digits' => false,
			'hint'   => 'Optional. Names the trailer. Defaults to “Official trailer”.',
		),
		'cf_director'             => array( 'label' => 'Directed by', 'wide' => false, 'digits' => false ),
		'cf_writers'              => array( 'label' => 'Written by', 'wide' => false, 'digits' => false ),
		'cf_cast'                 => array( 'label' => 'Cast', 'wide' => true, 'digits' => false ),
		'cf_match_tags'           => array(
			'label'  => 'Match tags',
			'wide'   => true,
			'digits' => false,
			'hint'   => 'Comma-separated. Used by Picks and Movie Magic to tie films together. Use an existing vibe (New life somewhere else, giallo) or a private label both films share. TMDB will not overwrite this.',
		),
		'cf_genres'               => array( 'label' => 'Genres', 'wide' => false, 'digits' => false ),
		'cf_production_countries' => array( 'label' => 'Country', 'wide' => false, 'digits' => false ),
		'cf_origin_country'       => array( 'label' => 'Origin', 'wide' => false, 'digits' => false ),
		'cf_spoken_languages'     => array( 'label' => 'Language', 'wide' => false, 'digits' => false ),
		'cf_production_companies' => array( 'label' => 'Studios', 'wide' => false, 'digits' => false ),
		'cf_producers'            => array( 'label' => 'Produced by', 'wide' => false, 'digits' => false ),
		'cf_cinematography'       => array( 'label' => 'Cinematography', 'wide' => false, 'digits' => false ),
		'cf_music'                => array( 'label' => 'Music', 'wide' => false, 'digits' => false ),
		'cf_collection_name'      => array( 'label' => 'Belongs to', 'wide' => false, 'digits' => false ),
		'cf_budget'               => array( 'label' => 'Budget', 'wide' => false, 'digits' => true ),
		'cf_revenue'              => array( 'label' => 'Box Office', 'wide' => false, 'digits' => true ),
	);
}

/**
 * Sanitized film-fact values from the Compose form.
 *
 * @return array<string,string>
 */
function abh_compose_posted_film_facts() {
	$raw    = isset( $_POST['abh_fact'] ) && is_array( $_POST['abh_fact'] ) ? wp_unslash( $_POST['abh_fact'] ) : array();
	$posted = array();
	foreach ( abh_compose_film_fact_fields() as $key => $field ) {
		$value = isset( $raw[ $key ] ) ? (string) $raw[ $key ] : '';
		if ( ! empty( $field['digits'] ) ) {
			$value = preg_replace( '/[^0-9]/', '', $value );
		} elseif ( $key === 'cf_overview' || $key === 'cf_cast' || $key === 'cf_plot' || $key === 'cf_production_notes' || $key === 'cf_match_tags' ) {
			$value = sanitize_textarea_field( $value );
		} else {
			// cf_trailer_url lands here as well: esc_url_raw() would turn a bare
			// video id into http://<id>. abh_compose_save_film_facts() rewrites
			// that field to a canonical watch URL, or refuses it outright.
			$value = sanitize_text_field( $value );
		}
		$posted[ $key ] = $value;
	}
	return $posted;
}

/**
 * Trailer meta for a pasted link.
 *
 * The player needs a YouTube video id, so a canonical watch URL is stored
 * beside the id. An empty value clears the trailer. A value that is not a
 * YouTube link returns null, so an existing trailer is left alone.
 *
 * @param string $url Pasted trailer URL or video id.
 * @return array<string,string>|null Keys cf_trailer_url, cf_trailer_key, cf_trailer_site.
 */
function abh_compose_trailer_meta_from_url( $url ) {
	$url = trim( (string) $url );
	if ( $url === '' ) {
		return array(
			'cf_trailer_url'  => '',
			'cf_trailer_key'  => '',
			'cf_trailer_site' => '',
		);
	}
	$key = function_exists( 'abh_trailer_key_from_url' ) ? abh_trailer_key_from_url( $url ) : '';
	if ( $key === '' ) {
		return null;
	}
	return array(
		'cf_trailer_url'  => 'https://www.youtube.com/watch?v=' . rawurlencode( $key ),
		'cf_trailer_key'  => $key,
		'cf_trailer_site' => 'YouTube',
	);
}

/**
 * Save catalog corrections and remember which fields staff changed.
 *
 * A trailer added by hand also locks the key, site, and label the player
 * reads, so a later TMDB refresh cannot replace it with an empty trailer.
 *
 * @param int $movie_id Movie post ID.
 * @return array{trailer_warning:string} Warning to show, or '' when the save was clean.
 */
function abh_compose_save_film_facts( $movie_id ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return array( 'trailer_warning' => '' );
	}
	$locks = get_post_meta( $movie_id, 'abh_film_fact_locks', true );
	if ( ! is_array( $locks ) ) {
		$locks = array();
	}
	$posted   = abh_compose_posted_film_facts();
	$trailer  = null;
	$warning  = '';
	$prev_url = (string) get_post_meta( $movie_id, 'cf_trailer_url', true );
	$prev_key = (string) get_post_meta( $movie_id, 'cf_trailer_key', true );
	if ( array_key_exists( 'cf_trailer_url', $posted ) ) {
		$trailer = abh_compose_trailer_meta_from_url( $posted['cf_trailer_url'] );
		if ( is_array( $trailer ) ) {
			$posted['cf_trailer_url'] = $trailer['cf_trailer_url'];
		} else {
			unset( $posted['cf_trailer_url'] );
			$warning = 'The trailer link has to be a YouTube URL, so the saved trailer was left as it is.';
		}
	}
	$trailer_changed = is_array( $trailer )
		&& ( $trailer['cf_trailer_url'] !== $prev_url || $trailer['cf_trailer_key'] !== $prev_key );
	$plot_changed = false;
	foreach ( $posted as $key => $value ) {
		$current = (string) get_post_meta( $movie_id, $key, true );
		// cf_plot is the one fact here that is derived rather than observed: it is
		// a reduction of cf_overview. Editing it must not pin it, or the beats
		// could never be re-derived when the synopsis moves, which is the whole
		// reason they are stored as a reduction instead of left as prose. An
		// editor who wants one particular set kept locks the field by hand, and
		// the refresh honours that.
		if ( $value !== $current && $key !== 'cf_plot' ) {
			$locks[] = $key;
		}
		if ( $key === 'cf_plot' && $value !== $current ) {
			$plot_changed = true;
		}
		update_post_meta( $movie_id, $key, $value );
		if ( $key === 'cf_movie_name' && $value !== '' && $value !== $post->post_title ) {
			wp_update_post(
				array(
					'ID'         => $movie_id,
					'post_title' => $value,
				)
			);
		}
	}
	if ( $plot_changed ) {
		if ( trim( (string) $posted['cf_plot'] ) === '' ) {
			// Cleared on purpose, so drop the provenance and let the refresh stop
			// treating this as a film whose beats it maintains.
			delete_post_meta( $movie_id, 'cf_plot_source_hash' );
			delete_post_meta( $movie_id, 'cf_plot_reduced_at' );
			delete_post_meta( $movie_id, 'cf_plot_origin' );
		} else {
			// Which synopsis these were reduced from, and when. Compose reads both
			// to say whether the beats have fallen behind; the TMDB refresh reads
			// them through abh_claude_ensure_plot_facts(). The source comes through
			// the resolver so the hash agrees with the staleness check if the
			// reducing input ever moves off cf_overview.
			$plot_source = function_exists( 'abh_claude_plot_source' )
				? abh_claude_plot_source( $movie_id )
				: (string) get_post_meta( $movie_id, 'cf_overview', true );
			update_post_meta( $movie_id, 'cf_plot_source_hash', md5( $plot_source ) );
			update_post_meta( $movie_id, 'cf_plot_reduced_at', (string) time() );
			// Saved by hand, so these are an editor's beats: the draft's
			// borrowings check compares against them, and Compose labels them as
			// read. See abh_claude_plot_origin().
			update_post_meta( $movie_id, 'cf_plot_origin', 'editor' );
		}
	}
	if ( is_array( $trailer ) ) {
		foreach ( array( 'cf_trailer_key', 'cf_trailer_site' ) as $key ) {
			if ( $trailer[ $key ] !== (string) get_post_meta( $movie_id, $key, true ) ) {
				$locks[] = $key;
			}
			update_post_meta( $movie_id, $key, $trailer[ $key ] );
		}
		if ( $trailer_changed && ! in_array( 'cf_trailer_name', $locks, true ) ) {
			// TMDB's label named a different video, so the manual trailer keeps its own.
			$locks[] = 'cf_trailer_name';
		}
	}
	update_post_meta( $movie_id, 'abh_film_fact_locks', array_values( array_unique( $locks ) ) );
	clean_post_cache( $movie_id );
	return array( 'trailer_warning' => $warning );
}

/**
 * Form values for an existing movie, so Compose can edit it.
 *
 * @param int $movie_id Movie post ID.
 * @return array|null
 */
function abh_compose_movie_form_state( $movie_id ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return null;
	}
	$manual = get_post_meta( $movie_id, 'abh_manual_movie', true ) === '1';
	$tmdb   = '';
	if ( preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
		$tmdb = (string) (int) $post->post_name;
	} elseif ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = abh_normalize_tmdb_id( get_post_meta( $movie_id, 'cf_tmdb_id', true ) );
	}
	$kind = abh_compose_movie_kind( $movie_id );
	$when = '';
	if ( $kind === 'draft' ) {
		$pending_ts = function_exists( 'abh_writeup_pending_ts' ) ? abh_writeup_pending_ts( $movie_id ) : 0;
		if ( $pending_ts > time() ) {
			$when = function_exists( 'abh_writeup_next_free_pattern_slot' )
				? abh_writeup_next_free_pattern_slot( $movie_id, 'held' )
				: '';
			if ( $when === '' ) {
				$when = wp_date( 'Y-m-d\TH:i', $pending_ts );
			}
		} else {
			$when = (string) get_post_meta( $movie_id, 'abh_writeup_draft_when', true );
			if ( $when === '' ) {
				$when = (string) get_post_meta( $movie_id, 'abh_editor_go_live_draft', true );
			}
		}
	} elseif ( $kind === 'held' ) {
		$hold = function_exists( 'abh_writeup_hold_until' ) ? abh_writeup_hold_until( $movie_id ) : 0;
		if ( $hold > 0 ) {
			$when = wp_date( 'Y-m-d\TH:i', $hold );
		}
	} elseif ( $kind === 'live' ) {
		$fb_time = (string) get_post_meta( $movie_id, 'abh_fb_post_time', true );
		$ts      = $fb_time !== '' ? strtotime( $fb_time ) : 0;
		if ( ! $ts ) {
			$ts = (int) get_post_time( 'U', true, $movie_id );
		}
		if ( $ts > 0 ) {
			$when = wp_date( 'Y-m-d\TH:i', $ts );
		}
	}
	if ( $when !== '' && preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/', $when, $when_match ) ) {
		$when = $when_match[1] . 'T' . $when_match[2];
	} elseif ( $when !== '' ) {
		$when = '';
	}
	if ( $when === '' ) {
		if ( $kind === 'draft' ) {
			$when = abh_next_default_schedule_local();
		} elseif ( function_exists( 'abh_writeup_next_free_pattern_slot' ) ) {
			$held = abh_writeup_next_free_pattern_slot( $movie_id, 'held' );
			$when = $held !== '' ? $held : abh_next_default_schedule_local();
		} else {
			$when = abh_next_default_schedule_local();
		}
	} elseif ( $kind !== 'live' && $kind !== 'held' && abh_timestamp_from_site_datetime( $when ) <= time() + 30 ) {
		$when = abh_next_default_schedule_local();
	}
	$fb_live = $kind !== 'live';
	if ( $kind === 'draft' ) {
		$fb_live = get_post_meta( $movie_id, 'abh_writeup_draft_fb', true ) !== '0';
	} elseif ( $kind === 'held' ) {
		$fb_live = get_post_meta( $movie_id, 'abh_fb_push_when_live', true ) !== '0';
	}
	$imgs = function_exists( 'abh_writeup_gallery_tokens' )
		? abh_writeup_gallery_tokens( abh_writeup_gallery_items( $movie_id ) )
		: '';
	if ( $imgs === '' ) {
		$ids  = get_post_meta( $movie_id, 'abh_fb_image_ids', true );
		$imgs = is_array( $ids ) ? implode( ',', array_filter( array_map( 'intval', $ids ) ) ) : '';
	}
	$cats = function_exists( 'abh_movie_core_category_slugs_for' ) ? abh_movie_core_category_slugs_for( $movie_id ) : array();
	if ( ! $cats && function_exists( 'abh_movie_editor_category_guess_ids' ) ) {
		foreach ( abh_movie_editor_category_guess_ids( $movie_id ) as $term_id ) {
			$term = get_term( (int) $term_id );
			if ( $term instanceof WP_Term ) {
				$cats[] = $term->slug;
			}
		}
	}
	$footer = (string) get_post_meta( $movie_id, 'abh_fb_footer_viewing_options', true );
	$title  = (string) get_post_meta( $movie_id, 'cf_movie_name', true );
	if ( $title === '' ) {
		$title = get_the_title( $movie_id );
	}
	$facts = array();
	foreach ( array_keys( abh_compose_film_fact_fields() ) as $fact_key ) {
		$facts[ $fact_key ] = (string) get_post_meta( $movie_id, $fact_key, true );
	}
	if ( $facts['cf_movie_name'] === '' ) {
		$facts['cf_movie_name'] = $title;
	}
	return array(
		'mode'      => $manual ? 'manual' : 'tmdb',
		'tmdb'      => $tmdb,
		'movie'     => $movie_id,
		'writeup'   => (string) get_post_meta( $movie_id, 'abh_editorial', true ),
		'editions'  => function_exists( 'abh_edition_rows_for_movie' ) ? abh_edition_rows_for_movie( $movie_id ) : array(),
		'title'     => $title,
		'year'      => (string) get_post_meta( $movie_id, 'cf_release_year', true ),
		'director'  => (string) get_post_meta( $movie_id, 'cf_director', true ),
		'overview'  => (string) get_post_meta( $movie_id, 'cf_overview', true ),
		'imgs'      => $imgs,
		'poster'    => (string) get_post_thumbnail_id( $movie_id ),
		'fb_live'   => $fb_live,
		'kind'      => $kind,
		'fb_footer' => $footer !== '0',
		'fb_first_comment' => function_exists( 'abh_fb_first_comment_override' )
			? abh_fb_first_comment_override( $movie_id )
			: (string) get_post_meta( $movie_id, 'abh_fb_first_comment', true ),
		'fb_first_link' => ! function_exists( 'abh_fb_want_first_comment_link' ) || abh_fb_want_first_comment_link( $movie_id ),
		'cats'      => $cats,
		'when'      => $when,
		'angle'     => (string) get_post_meta( $movie_id, 'abh_claude_angle', true ),
		'prompt'    => (string) get_post_meta( $movie_id, 'abh_claude_physical_prompt', true ),
		'related'   => function_exists( 'abh_claude_related_cards' ) ? abh_claude_related_cards( get_post_meta( $movie_id, 'abh_claude_related_ids', true ) ) : array(),
		'facts'     => $facts,
	);
}

function abh_compose_writeup_page() {
	if ( ! abh_user_can_compose_writeup() ) {
		wp_die( esc_html__( 'You do not have permission to compose writeups.', 'abh' ) );
	}

	$result = null;
	if ( isset( $_POST['abh_compose_submit'] ) || isset( $_POST['abh_compose_push_fb'] ) || isset( $_POST['abh_compose_draft'] ) || isset( $_POST['abh_compose_facts'] ) || isset( $_POST['abh_compose_pending'] ) || isset( $_POST['abh_compose_retract_fb'] ) ) {
		$result = abh_compose_writeup_handle_post();
	}
	$draft_saved   = is_array( $result ) && ! empty( $result['draft'] ) && ! empty( $result['movie_id'] );
	$pending_saved = is_array( $result ) && ! empty( $result['pending'] ) && ! empty( $result['movie_id'] );
	$updated       = is_array( $result ) && ! empty( $result['updated'] ) && ! empty( $result['movie_id'] );
	$facts_saved   = is_array( $result ) && ! empty( $result['facts_saved'] ) && ! empty( $result['movie_id'] );
	$fb_retracted  = is_array( $result ) && ! empty( $result['fb_retracted'] ) && ! empty( $result['movie_id'] );

	$sticky        = is_wp_error( $result );
	$sticky_mode   = 'tmdb';
	$sticky_tmdb   = '';
	$sticky_movie  = 0;
	$sticky_write  = '';
	$sticky_editions = array();
	$sticky_title  = '';
	$sticky_year   = '';
	$sticky_dir    = '';
	$sticky_over   = '';
	$sticky_imgs   = '';
	$sticky_poster = '';
	$sticky_fb_live   = true;
	$sticky_fb_footer = true;
	$sticky_fb_first  = '';
	$sticky_fb_link   = true;
	$sticky_cats      = array();
	$sticky_when       = function_exists( 'abh_writeup_next_free_pattern_slot' )
		? (string) abh_writeup_next_free_pattern_slot( 0, 'held' )
		: abh_next_default_schedule_local();
	if ( $sticky_when === '' ) {
		$sticky_when = abh_next_default_schedule_local();
	}
	$sticky_angle      = '';
	$sticky_prompt     = '';
	$sticky_related    = array();
	$sticky_facts      = array();
	if ( $sticky ) {
		$sticky_mode  = isset( $_POST['abh_mode'] ) ? sanitize_key( wp_unslash( $_POST['abh_mode'] ) ) : 'tmdb';
		if ( ! in_array( $sticky_mode, array( 'tmdb', 'manual' ), true ) ) {
			$sticky_mode = 'tmdb';
		}
		$sticky_tmdb  = isset( $_POST['abh_tmdb_id'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_POST['abh_tmdb_id'] ) ) : '';
		$sticky_movie = isset( $_POST['abh_movie_id'] ) ? (int) $_POST['abh_movie_id'] : 0;
		$sticky_write = isset( $_POST['abh_writeup'] ) ? (string) wp_unslash( $_POST['abh_writeup'] ) : '';
		$sticky_editions = function_exists( 'abh_edition_rows_from_request' ) ? abh_edition_rows_from_request() : array();
		$sticky_title = isset( $_POST['abh_title'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_title'] ) ) : '';
		$sticky_year  = isset( $_POST['abh_year'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_POST['abh_year'] ) ) : '';
		$sticky_dir   = isset( $_POST['abh_director'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_director'] ) ) : '';
		$sticky_over  = isset( $_POST['abh_overview'] ) ? (string) wp_unslash( $_POST['abh_overview'] ) : '';
		$sticky_imgs   = isset( $_POST['abh_image_ids'] ) ? preg_replace( '/[^0-9,]/', '', (string) wp_unslash( $_POST['abh_image_ids'] ) ) : '';
		$sticky_poster = isset( $_POST['abh_poster_id'] ) ? preg_replace( '/[^0-9]/', '', (string) wp_unslash( $_POST['abh_poster_id'] ) ) : '';
		$sticky_fb_live   = ! empty( $_POST['abh_push_fb_when_live'] );
		$sticky_fb_footer = ! empty( $_POST['abh_fb_footer_viewing_options'] );
		$sticky_fb_first  = isset( $_POST['abh_fb_first_comment'] ) ? (string) wp_unslash( $_POST['abh_fb_first_comment'] ) : '';
		$sticky_fb_link   = ! empty( $_POST['abh_fb_first_comment_link'] );
		$sticky_cats      = abh_compose_posted_category_slugs();
		$sticky_angle     = isset( $_POST['abh_claude_angle'] ) ? sanitize_textarea_field( wp_unslash( $_POST['abh_claude_angle'] ) ) : '';
		$sticky_prompt    = isset( $_POST['abh_claude_physical_prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['abh_claude_physical_prompt'] ) ) : '';
		$sticky_related   = function_exists( 'abh_claude_related_cards' ) ? abh_claude_related_cards( isset( $_POST['abh_claude_related_ids'] ) ? wp_unslash( $_POST['abh_claude_related_ids'] ) : '' ) : array();
		if ( isset( $_POST['abh_published_at'] ) ) {
			$sticky_when = sanitize_text_field( wp_unslash( $_POST['abh_published_at'] ) );
		}
		$sticky_facts = abh_compose_posted_film_facts();
	} else {
		$load_id = ( $draft_saved || $pending_saved || $updated || $facts_saved || $fb_retracted ) ? (int) $result['movie_id'] : ( isset( $_GET['movie'] ) ? absint( $_GET['movie'] ) : 0 );
		if ( $load_id ) {
			$state = abh_compose_movie_form_state( $load_id );
			if ( is_array( $state ) ) {
				$sticky_mode      = $state['mode'];
				$sticky_tmdb      = $state['tmdb'];
				$sticky_movie     = $state['movie'];
				$sticky_write     = $state['writeup'];
				$sticky_editions  = isset( $state['editions'] ) && is_array( $state['editions'] ) ? $state['editions'] : array();
				$sticky_title     = $state['title'];
				$sticky_year      = preg_replace( '/[^0-9]/', '', $state['year'] );
				$sticky_dir       = $state['director'];
				$sticky_over      = $state['overview'];
				$sticky_imgs      = $state['imgs'];
				$sticky_poster    = $state['poster'];
				$sticky_fb_live   = $state['fb_live'];
				$sticky_fb_footer = $state['fb_footer'];
				$sticky_fb_first  = isset( $state['fb_first_comment'] ) ? $state['fb_first_comment'] : '';
				$sticky_fb_link   = ! isset( $state['fb_first_link'] ) || ! empty( $state['fb_first_link'] );
				$sticky_cats      = $state['cats'];
				$sticky_when      = $state['when'];
				$sticky_angle     = isset( $state['angle'] ) ? $state['angle'] : '';
				$sticky_prompt    = isset( $state['prompt'] ) ? $state['prompt'] : '';
				$sticky_related   = isset( $state['related'] ) && is_array( $state['related'] ) ? $state['related'] : array();
				$sticky_facts     = isset( $state['facts'] ) && is_array( $state['facts'] ) ? $state['facts'] : array();
			}
		}
	}
	$show_form    = ! is_array( $result ) || $draft_saved || $pending_saved || $updated || $facts_saved || $fb_retracted;
	$movie_kind   = $sticky_movie > 0 ? abh_compose_movie_kind( $sticky_movie ) : 'new';
	$publish_ts   = abh_timestamp_from_site_datetime( $sticky_when );
	if ( $publish_ts > time() + 30 ) {
		$publish_label = 'Schedule on Site';
	} elseif ( $movie_kind === 'live' ) {
		$publish_label = 'Update';
	} else {
		$publish_label = 'Publish on Site';
	}
	$compose_again = admin_url( 'edit.php?post_type=movie&page=abh-compose-writeup' );
	$now_local    = $sticky_when;
	$rest_search  = esc_url_raw( rest_url( 'abh/v1/search' ) );
	$rest_nonce   = wp_create_nonce( 'wp_rest' );
	$ensure_nonce = wp_create_nonce( 'abh_ensure_movie' );
	$claude_nonce = wp_create_nonce( 'abh_claude_draft' );
	$related_nonce = wp_create_nonce( 'abh_claude_related' );
	$suggest_nonce = wp_create_nonce( 'abh_claude_suggest' );
	$agent_nonce   = wp_create_nonce( 'abh_claude_agent' );
	$photos_nonce  = wp_create_nonce( 'abh_tmdb_photos' );
	$gallery_nonce = wp_create_nonce( 'abh_sync_writeup_gallery' );
	$tmdb_ready    = function_exists( 'abh_tmdb_api_key' ) && abh_tmdb_api_key() !== '';
	$saved_suggestions = function_exists( 'abh_claude_stored_suggestions' ) ? abh_claude_stored_suggestions() : array();
	$claude_ready = function_exists( 'abh_claude_api_key' ) && abh_claude_api_key() !== '';
	// The fact check is a separate option on a separate provider's key, and it
	// drafts nothing, so it is ready without the Anthropic key.
	$fact_check_ready    = function_exists( 'abh_claude_fact_check_ready' ) && abh_claude_fact_check_ready();
	$fact_check_provider = $fact_check_ready && function_exists( 'abh_claude_provider_label' ) ? abh_claude_provider_label( abh_fact_check_provider() ) : '';
	$plot_ready   = function_exists( 'abh_claude_plot_ready' ) && abh_claude_plot_ready();
	$match_tag_ready = function_exists( 'abh_taste_match_tag_ready' ) && abh_taste_match_tag_ready();
	$match_tag_provider = $match_tag_ready && function_exists( 'abh_claude_provider_label' ) && function_exists( 'abh_taste_match_tag_provider' )
		? abh_claude_provider_label( abh_taste_match_tag_provider() )
		: '';
	$claude_physical = function_exists( 'abh_claude_physical_ready' ) && abh_claude_physical_ready();
	// The disc search runs on its own provider, so the prompt box is named for
	// whoever is set to answer it rather than for Claude.
	$physical_provider = function_exists( 'abh_physical_provider_label' ) ? abh_physical_provider_label() : 'Claude';
	$physical_catalogs = function_exists( 'abh_physical_catalog_any_ready' ) && abh_physical_catalog_any_ready();
	$physical_buttons = function_exists( 'abh_physical_search_buttons' ) ? abh_physical_search_buttons() : array();
	$physical_ready = $claude_physical || $physical_catalogs;
	$physical_status = function_exists( 'abh_physical_search_status_text' )
		? abh_physical_search_status_text( 'The writeup stays as it is.' )
		: 'Drafting a writeup searches automatically if the list is empty. The writeup stays as it is.';
	$claude_settings = function_exists( 'abh_claude_settings_url' ) ? abh_claude_settings_url() : admin_url( 'options-general.php?page=abh-claude' );
	$ajax_url     = admin_url( 'admin-ajax.php' );
	$can_fb       = function_exists( 'abh_fb_can_push' ) && abh_fb_can_push();
	$fb_public    = function_exists( 'abh_fb_site_urls_are_public' ) ? abh_fb_site_urls_are_public() : true;
	$posted_id    = ( is_array( $result ) && ! empty( $result['movie_id'] ) ) ? (int) $result['movie_id'] : 0;
	$fb_linked    = $posted_id ? (string) get_post_meta( $posted_id, 'abh_fb_post_id', true ) : '';
	$fb_url       = $posted_id ? (string) get_post_meta( $posted_id, 'abh_fb_post_url', true ) : '';
	$tz_label     = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : (string) get_option( 'timezone_string', '' );
	if ( $tz_label === '' ) {
		$off      = (float) get_option( 'gmt_offset', 0 );
		$tz_label = 'UTC' . ( $off >= 0 ? '+' : '' ) . $off;
	}
	?>
	<div class="wrap abh-compose-wrap">
		<h1><?php echo $movie_kind === 'new' ? 'Compose' : 'Edit Writeup'; ?></h1>
		<?php if ( $movie_kind === 'live' ) : ?>
			<p>This writeup is on the site. Update keeps it there. Save draft takes it off the homepage. The movie page stays up.</p>
		<?php elseif ( $movie_kind === 'held' ) : ?>
			<p>This writeup is not on site. It stays off the homepage until the publish time. Save draft keeps it a draft instead.</p>
		<?php elseif ( $movie_kind === 'draft' ) : ?>
			<?php
			$intro_pending = ( $sticky_movie && function_exists( 'abh_writeup_pending_ts' ) ) ? abh_writeup_pending_ts( $sticky_movie ) : 0;
			?>
			<?php if ( $intro_pending > time() ) : ?>
				<p>Pending approval for <?php echo esc_html( wp_date( 'M j, Y g:i a', $intro_pending ) ); ?>. Schedule on site puts it in the next open 9:00 / 3:00 slot. It stays off the site until then.</p>
			<?php else : ?>
				<p>This is a writeup draft. Visitors still see the catalog page. Schedule on site puts the writeup on the homepage at the publish time.</p>
			<?php endif; ?>
		<?php elseif ( $movie_kind === 'catalog' ) : ?>
			<p>This is a catalog page. Publish turns it into a writeup. Save draft keeps the writeup off the site.</p>
		<?php else : ?>
			<p>Search TMDB to create the movie page, add the writeup, photos, and viewing options on the site, then post to Facebook when you are ready. Save a draft to keep working without putting it on the site.</p>
		<?php endif; ?>
		<?php
		$draft_posts = get_posts(
			array(
				'post_type'      => 'movie',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'meta_key'       => 'abh_writeup_draft',
				'meta_value'     => '1',
			)
		);
		if ( $draft_posts ) :
			$draft_links = array();
			foreach ( $draft_posts as $draft_post ) {
				if ( function_exists( 'abh_writeup_pending_ts' ) && abh_writeup_pending_ts( $draft_post->ID ) > time() ) {
					continue;
				}
				$url           = add_query_arg(
					array(
						'post_type' => 'movie',
						'page'      => 'abh-compose-writeup',
						'movie'     => (int) $draft_post->ID,
					),
					admin_url( 'edit.php' )
				);
				$draft_links[] = '<a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $draft_post ) ) . '</a>';
			}
			if ( $draft_links ) {
				echo '<p class="description">Drafts: ' . implode( ' · ', $draft_links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		endif;
		?>

		<?php if ( $claude_ready ) : ?>
		<div class="abh-compose-card" id="abh-look-for-card">
			<h2 style="margin-top:0">Look for</h2>
			<p>These choices apply to <strong>Suggest Films</strong> and <strong>Auto-Draft</strong>.</p>
			<?php
			if ( function_exists( 'abh_claude_render_suggest_steer' ) ) {
				abh_claude_render_suggest_steer();
			}
			?>
		</div>
		<div class="abh-compose-card" id="abh-agent-card">
			<h2 style="margin-top:0">Auto-Draft</h2>
			<p>Uses Look for above. Suggests films, writes the writeup, and parks each one pending approval. Photos come from TMDB stills when they exist. Facebook stays off. Schedule on site is still the approval. Times come from <a href="<?php echo esc_url( $claude_settings ); ?>">Settings → ABH → Writeup Drafts</a>.</p>
			<div class="abh-agent-actions">
				<button type="button" class="button button-primary" id="abh_agent_week">Draft 7 Writeups</button>
				<button type="button" class="button" id="abh_agent_one">Draft One</button>
			</div>
			<p class="description" id="abh_agent_status">This can take a few minutes. Leave this page open until it finishes.</p>
			<ol class="abh-agent-log" id="abh_agent_log"></ol>
		</div>
		<?php endif; ?>

		<?php if ( $pending_saved && $sticky_movie ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<strong><?php echo esc_html( get_the_title( $sticky_movie ) ); ?></strong>
				is pending approval<?php if ( ! empty( $result['pending_at'] ) ) : ?> for <?php echo esc_html( wp_date( 'M j, Y g:i a', (int) $result['pending_at'] ) ); ?><?php endif; ?>.
				It stays off the site until you use Schedule on site.
			</p></div>
		<?php endif; ?>

		<?php if ( $draft_saved && $sticky_movie ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				<?php if ( ! empty( $result['was_live'] ) ) : ?>
					Draft saved for <strong><?php echo esc_html( get_the_title( $sticky_movie ) ); ?></strong>. The writeup is off the homepage until you publish it. The movie page stays up.
				<?php else : ?>
					Draft saved for <strong><?php echo esc_html( get_the_title( $sticky_movie ) ); ?></strong>. It is not on the site, and it has not been posted to Facebook.
				<?php endif; ?>
				<?php
				$preview = function_exists( 'abh_movie_needs_preview_link' ) && abh_movie_needs_preview_link( $sticky_movie ) ? abh_movie_preview_url( $sticky_movie ) : '';
				if ( $preview !== '' ) :
					?>
					<a href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener">Preview Entry</a>
				<?php endif; ?>
			</p></div>
		<?php endif; ?>

		<?php if ( $updated && $sticky_movie ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				Updated <strong><?php echo esc_html( get_the_title( $sticky_movie ) ); ?></strong>. It stays on the site.
				<?php if ( ! empty( $result['url'] ) ) : ?>
					<a href="<?php echo esc_url( $result['url'] ); ?>">View Movie Page</a>
				<?php endif; ?>
			</p></div>
			<?php if ( ! empty( $result['fb'] ) && is_array( $result['fb'] ) ) : ?>
				<?php if ( empty( $result['fb']['ok'] ) ) : ?>
					<div class="notice notice-error"><p>Facebook: <?php echo esc_html( (string) $result['fb']['error'] ); ?></p></div>
				<?php else : ?>
					<div class="notice notice-success"><p>Posted to Facebook.</p></div>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( $facts_saved && $sticky_movie ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				Film facts saved for <strong><?php echo esc_html( get_the_title( $sticky_movie ) ); ?></strong>. The catalog page uses these corrections.
			</p></div>
		<?php endif; ?>

		<?php if ( $fb_retracted && $sticky_movie ) : ?>
			<div class="notice notice-success is-dismissible"><p>
				Took down the Facebook post for <strong><?php echo esc_html( get_the_title( $sticky_movie ) ); ?></strong>. It is not marked as posted.
				<?php if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $sticky_movie ) && get_post_meta( $sticky_movie, 'abh_fb_push_when_live', true ) === '1' ) : ?>
					Facebook will post when this writeup goes live.
				<?php endif; ?>
			</p></div>
			<?php if ( ! empty( $result['fb_warning'] ) ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html( (string) $result['fb_warning'] ); ?></p></div>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( is_array( $result ) && ! empty( $result['trailer_warning'] ) ) : ?>
			<div class="notice notice-warning"><p><?php echo esc_html( (string) $result['trailer_warning'] ); ?></p></div>
		<?php endif; ?>

		<?php if ( is_wp_error( $result ) ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
		<?php elseif ( is_array( $result ) && ! $draft_saved && ! $updated && ! $facts_saved ) : ?>
			<?php if ( ! empty( $result['local'] ) ) : ?>
				<div class="notice notice-success"><p>
					<?php if ( ! empty( $result['scheduled'] ) ) : ?>
						Scheduled
						<strong><?php echo esc_html( $result['title'] ); ?></strong>
						on the site
						<?php if ( ! empty( $result['scheduled_at'] ) ) : ?>
							for <?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $result['scheduled_at'] ) . ' ' . $tz_label ); ?>
						<?php endif; ?>
						.
					<?php else : ?>
						Published on the site:
						<strong><?php echo esc_html( $result['title'] ); ?></strong>.
					<?php endif; ?>
					<a href="<?php echo esc_url( $result['url'] ); ?>">View Movie Page</a>
					<?php
					$preview = ( ! empty( $result['scheduled'] ) && $posted_id && function_exists( 'abh_movie_needs_preview_link' ) && abh_movie_needs_preview_link( $posted_id ) ) ? abh_movie_preview_url( $posted_id ) : '';
					if ( $preview !== '' ) :
						?>
						·
						<a href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener">Preview Entry</a>
					<?php endif; ?>
					<?php
					$edit_url = $posted_id ? abh_movie_page_editor_url( $posted_id ) : '';
					if ( $edit_url !== '' ) :
						?>
						·
						<a href="<?php echo esc_url( $edit_url ); ?>">Edit Movie Page</a>
					<?php endif; ?>
					<?php if ( empty( $result['scheduled'] ) ) : ?>
						·
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>">View Homepage</a>
					<?php endif; ?>
				</p></div>
			<?php endif; ?>
			<?php if ( ! empty( $result['fb'] ) && is_array( $result['fb'] ) ) : ?>
				<?php if ( empty( $result['fb']['ok'] ) ) : ?>
					<div class="notice notice-error"><p>Facebook: <?php echo esc_html( (string) $result['fb']['error'] ); ?></p></div>
					<?php
					$fb_busy = is_array( $result['fb'] ) && (string) ( $result['fb']['code'] ?? '' ) === 'abh_fb_busy';
					if ( $posted_id && $can_fb && ! $fb_busy && ( ! function_exists( 'abh_writeup_is_held' ) || ! abh_writeup_is_held( $posted_id ) ) ) :
						?>
						<div class="notice notice-info">
							<form method="post" style="margin:8px 0 4px" onsubmit="if(this.getAttribute('data-abh-busy')==='1'){return false;}this.setAttribute('data-abh-busy','1');">
								<?php wp_nonce_field( 'abh_compose_writeup', 'abh_compose_nonce' ); ?>
								<input type="hidden" name="abh_movie_id" value="<?php echo esc_attr( (string) $posted_id ); ?>" />
								<button type="submit" name="abh_compose_push_fb" value="1" class="button">Try Facebook Again</button>
							</form>
						</div>
					<?php endif; ?>
				<?php elseif ( ! empty( $result['fb']['skipped'] ) ) : ?>
					<div class="notice notice-warning"><p>Facebook: already linked to an existing Page post — skipped a duplicate publish.
						<?php if ( $fb_url !== '' ) : ?>
							<a href="<?php echo esc_url( $fb_url ); ?>" target="_blank" rel="noopener">View Post</a>
						<?php endif; ?>
					</p></div>
					<?php if ( ! empty( $result['fb']['comment_id'] ) ) : ?>
						<div class="notice notice-success"><p>Posted the first comment on the Facebook post.</p></div>
					<?php endif; ?>
					<?php if ( ! empty( $result['fb']['comment_warning'] ) ) : ?>
						<div class="notice notice-warning"><p>Facebook comment: <?php echo esc_html( (string) $result['fb']['comment_warning'] ); ?></p></div>
					<?php endif; ?>
				<?php else : ?>
					<div class="notice notice-success"><p>
						Posted to Facebook
						<?php if ( ! empty( $result['fb']['permalink_url'] ) ) : ?>
							— <a href="<?php echo esc_url( $result['fb']['permalink_url'] ); ?>" target="_blank" rel="noopener">View Post</a>
						<?php endif; ?>
						<?php if ( ! empty( $result['fb']['photo_count'] ) ) : ?>
							(<?php echo esc_html( (string) (int) $result['fb']['photo_count'] ); ?> photo<?php echo ( (int) $result['fb']['photo_count'] === 1 ) ? '' : 's'; ?>)
						<?php endif; ?>
						.
					</p></div>
					<?php if ( ! empty( $result['fb']['warning'] ) ) : ?>
						<div class="notice notice-warning"><p><?php echo esc_html( (string) $result['fb']['warning'] ); ?></p></div>
					<?php endif; ?>
					<?php if ( ! empty( $result['fb']['comment_id'] ) ) : ?>
						<div class="notice notice-success"><p>Posted the first comment on the Facebook post.</p></div>
					<?php endif; ?>
					<?php if ( ! empty( $result['fb']['comment_warning'] ) ) : ?>
						<div class="notice notice-warning"><p>Facebook comment: <?php echo esc_html( (string) $result['fb']['comment_warning'] ); ?></p></div>
					<?php endif; ?>
				<?php endif; ?>
			<?php elseif ( ! empty( $result['fb_when_live'] ) ) : ?>
				<div class="notice notice-info"><p>
					Facebook will post when this writeup goes live
					<?php if ( ! empty( $result['scheduled_at'] ) ) : ?>
						(<?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $result['scheduled_at'] ) . ' ' . $tz_label ); ?>)
					<?php endif; ?>
					.
				</p></div>
			<?php elseif ( ! empty( $result['scheduled'] ) ) : ?>
				<div class="notice notice-info"><p>Scheduled on the site only. After it goes live you can post to Facebook from the movie editor if you want.</p></div>
			<?php elseif ( $posted_id && $can_fb && $fb_linked === '' ) : ?>
				<div class="notice notice-info">
					<p>Ready to post to Facebook when you are.</p>
					<form method="post" style="margin:8px 0 4px" onsubmit="if(this.getAttribute('data-abh-busy')==='1'){return false;}this.setAttribute('data-abh-busy','1');">
						<?php wp_nonce_field( 'abh_compose_writeup', 'abh_compose_nonce' ); ?>
						<input type="hidden" name="abh_movie_id" value="<?php echo esc_attr( (string) $posted_id ); ?>" />
						<button type="submit" name="abh_compose_push_fb" value="1" class="button button-primary">Post to Facebook Page</button>
						<?php if ( ! $fb_public ) : ?>
							<span class="description"> This site URL looks local — photos may be skipped.</span>
						<?php endif; ?>
					</form>
				</div>
			<?php elseif ( $posted_id && $fb_linked !== '' && empty( $result['fb'] ) && empty( $result['fb_retracted'] ) ) : ?>
				<div class="notice notice-info"><p>
					Already on Facebook
					<?php if ( $fb_url !== '' ) : ?>
						— <a href="<?php echo esc_url( $fb_url ); ?>" target="_blank" rel="noopener">View Post</a>
					<?php endif; ?>
					.
				</p></div>
			<?php elseif ( $posted_id && ! $can_fb ) : ?>
				<div class="notice notice-warning"><p>
					<?php if ( function_exists( 'abh_fb_has_credentials' ) && abh_fb_has_credentials() && function_exists( 'abh_fb_outbound_disabled_message' ) ) : ?>
						<?php echo esc_html( abh_fb_outbound_disabled_message() ); ?>
					<?php else : ?>
						Set Page ID and token under <a href="<?php echo esc_url( function_exists( 'abh_facebook_settings_url' ) ? abh_facebook_settings_url() : admin_url( 'options-general.php?page=abh-facebook' ) ); ?>">Settings → ABH → Facebook Writeups</a> to post to the Page. Token needs <code>pages_manage_posts</code> and <code>pages_manage_engagement</code>.
					<?php endif; ?>
				</p></div>
			<?php endif; ?>
			<p><a class="button" href="<?php echo esc_url( $compose_again ); ?>">Compose Another</a></p>
		<?php endif; ?>

		<?php if ( $show_form ) : ?>

		<form method="post" id="abh-compose-form" autocomplete="off">
			<?php wp_nonce_field( 'abh_compose_writeup', 'abh_compose_nonce' ); ?>
			<input type="hidden" name="abh_movie_id" id="abh_movie_id" value="<?php echo esc_attr( (string) $sticky_movie ); ?>" />

			<div class="abh-compose-card" id="abh-write-one-card">
				<h2 style="margin-top:0">Write One</h2>
				<?php if ( $movie_kind === 'new' || $movie_kind === 'catalog' ) : ?>
					<p class="abh-write-one-tmdb-copy">Pick a film, then draft and save this writeup. Suggest films uses Look for above.</p>
					<p class="abh-write-one-manual-copy">Enter the title and write this piece yourself. Nothing here is sent to Claude.</p>
				<?php else : ?>
					<p>Draft and save this writeup.</p>
				<?php endif; ?>
				<div class="abh-compose-modes" role="radiogroup" aria-label="Movie source">
					<label class="<?php echo $sticky_mode === 'tmdb' ? 'is-active' : ''; ?>" data-mode="tmdb">
						<input type="radio" name="abh_mode" value="tmdb" <?php checked( $sticky_mode, 'tmdb' ); ?> />
						From TMDB
					</label>
					<label class="<?php echo $sticky_mode === 'manual' ? 'is-active' : ''; ?>" data-mode="manual">
						<input type="radio" name="abh_mode" value="manual" <?php checked( $sticky_mode, 'manual' ); ?> />
						Manual Entry
					</label>
				</div>

				<div class="abh-compose-panel" data-panel="tmdb" id="abh-panel-tmdb">
					<div class="abh-field">
						<label for="abh_tmdb_query">Search TMDB</label>
						<input type="search" class="regular-text" id="abh_tmdb_query" placeholder="Title…" />
						<ul class="abh-tmdb-results" id="abh_tmdb_results" hidden></ul>
						<?php
						$show_selected = ( $sticky_tmdb !== '' || $sticky_movie > 0 );
						$sel_title     = $sticky_movie ? get_the_title( $sticky_movie ) : '';
						$sel_url       = $sticky_movie ? get_permalink( $sticky_movie ) : '';
						?>
						<div class="abh-selected-movie" id="abh_tmdb_selected" <?php echo $show_selected ? '' : 'hidden'; ?>>
							<?php if ( $show_selected ) : ?>
								<?php if ( $sel_title !== '' ) : ?>
									<strong><?php echo esc_html( $sel_title ); ?></strong>
								<?php endif; ?>
								<?php if ( $sticky_tmdb !== '' ) : ?>
									 · TMDB <?php echo esc_html( $sticky_tmdb ); ?>
								<?php endif; ?>
								<?php if ( is_string( $sel_url ) && $sel_url !== '' ) : ?>
									 · <a href="<?php echo esc_url( $sel_url ); ?>" target="_blank" rel="noopener">View Movie Page</a>
								<?php endif; ?>
								<?php
								$preview_url = ( $sticky_movie && function_exists( 'abh_movie_needs_preview_link' ) && abh_movie_needs_preview_link( $sticky_movie ) ) ? abh_movie_preview_url( $sticky_movie ) : '';
								if ( $preview_url !== '' ) :
									?>
									 · <a href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener">Preview Entry</a>
								<?php endif; ?>
							<?php endif; ?>
						</div>
					</div>
					<div class="abh-field">
						<label for="abh_tmdb_id">TMDB ID</label>
						<input type="text" class="regular-text" name="abh_tmdb_id" id="abh_tmdb_id" inputmode="numeric" pattern="[0-9]*" placeholder="Filled when you pick a result" value="<?php echo esc_attr( $sticky_tmdb ); ?>" />
						<p class="description">You can paste an id directly if you already know it.</p>
					</div>
					<?php if ( $movie_kind === 'new' || $movie_kind === 'catalog' ) : ?>
					<div class="abh-field">
						<button type="button" class="button" id="abh_claude_suggest" <?php disabled( ! $claude_ready ); ?>>Suggest Films</button>
						<?php if ( $claude_ready ) : ?>
							<p class="description" id="abh_suggest_status"><?php echo $saved_suggestions ? esc_html( count( $saved_suggestions ) . ' film' . ( count( $saved_suggestions ) === 1 ? '' : 's' ) . ' on this list. Click one to start a writeup. They stay until you ask for a new set, and a deleted movie comes back.' ) : 'Uses Look for above. Independent and international films that are not posted yet, chosen because they resemble writeups people engaged with.'; ?></p>
						<?php else : ?>
							<p class="description" id="abh_suggest_status">Add an <a href="<?php echo esc_url( $claude_settings ); ?>">Anthropic API Key</a> to suggest films.</p>
						<?php endif; ?>
						<ul class="abh-tmdb-results abh-suggest-results" id="abh_suggest_results" hidden></ul>
					</div>
					<?php endif; ?>
				</div>

				<div class="abh-compose-panel" data-panel="manual" id="abh-panel-manual" hidden>
					<?php if ( $sticky_movie < 1 ) : ?>
					<div class="abh-row">
						<div class="abh-field">
							<label for="abh_title">Title</label>
							<input type="text" class="regular-text" style="width:100%" name="abh_title" id="abh_title" value="<?php echo esc_attr( $sticky_title ); ?>" />
						</div>
						<div class="abh-field">
							<label for="abh_year">Year</label>
							<input type="text" class="regular-text" style="width:100%" name="abh_year" id="abh_year" inputmode="numeric" maxlength="4" placeholder="1973" value="<?php echo esc_attr( $sticky_year ); ?>" />
						</div>
					</div>
					<div class="abh-field">
						<label for="abh_director">Director <span style="font-weight:400;color:#646970">(optional)</span></label>
						<input type="text" class="regular-text" style="width:100%" name="abh_director" id="abh_director" value="<?php echo esc_attr( $sticky_dir ); ?>" />
					</div>
					<div class="abh-field">
						<label for="abh_overview">Short synopsis <span style="font-weight:400;color:#646970">(optional)</span></label>
						<textarea class="large-text" rows="3" name="abh_overview" id="abh_overview"><?php echo esc_textarea( $sticky_over ); ?></textarea>
					</div>
					<?php endif; ?>
					<div class="abh-field">
						<label>Poster <span style="font-weight:400;color:#646970">(optional)</span></label>
						<input type="hidden" name="abh_poster_id" id="abh_poster_id" value="<?php echo esc_attr( $sticky_poster ); ?>" />
						<div class="abh-thumbs" id="abh_poster_preview"></div>
						<button type="button" class="button" id="abh_pick_poster">Choose Poster</button>
						<button type="button" class="button" id="abh_clear_poster" hidden>Remove</button>
					</div>
				</div>

				<?php if ( $claude_ready ) : ?>
				<div class="abh-claude-brief abh-claude-for-tmdb">
				<div class="abh-field">
					<label for="abh_claude_angle">Angle for Claude <span style="font-weight:400;color:#646970">(optional)</span></label>
					<textarea name="abh_claude_angle" id="abh_claude_angle" rows="1" placeholder="<?php echo esc_attr( 'Example: "Requiem" is alternate take on "Emily Rose" story' ); ?>"><?php echo esc_textarea( $sticky_angle ); ?></textarea>
					<p class="description">Sent with Draft with Claude. It guides the piece and does not publish it.</p>
				</div>
				<div class="abh-field">
					<label for="abh_claude_related_query">Related posts on the site <span style="font-weight:400;color:#646970">(optional)</span></label>
					<input type="search" class="regular-text" id="abh_claude_related_query" placeholder="Search writeups…" />
					<ul class="abh-tmdb-results" id="abh_claude_related_results" hidden></ul>
					<ul class="abh-claude-picks" id="abh_claude_related_picks"></ul>
					<input type="hidden" name="abh_claude_related_ids" id="abh_claude_related_ids" value="<?php echo esc_attr( implode( ',', array_map( 'intval', wp_list_pluck( $sticky_related, 'id' ) ) ) ); ?>" />
					<p class="description">Attach a writeup already on the site when the angle depends on it. Up to three. Claude can use those posts and will not invent the rest.</p>
				</div>
				</div>
				<?php endif; ?>
				<div class="abh-field">
					<div class="abh-writeup-head">
						<span class="abh-writeup-label">
							<label for="abh_writeup">Writeup</label>
							<span id="abh_writeup_words" class="description"></span>
						</span>
						<span class="abh-writeup-actions">
							<button type="button" class="button abh-claude-for-tmdb" id="abh_claude_draft" <?php disabled( ! $claude_ready ); ?>>Draft With Claude</button>
							<?php if ( $fact_check_ready ) : ?>
								<button type="button" class="button" id="abh_fact_check" title="Check the claims in this writeup against the web">Fact Check</button>
							<?php endif; ?>
							<?php if ( $claude_ready && $fact_check_ready ) : ?>
								<?php
								// The three buttons above in one action: draft,
								// check that draft, re-draft from what the
								// check flags. It rests on both keys, so it
								// only shows where every step of it can run.
								?>
								<button type="button" class="button abh-claude-for-tmdb" id="abh_draft_check" title="Draft with Claude, check that draft against the web, then re-draft from what the check flags">Draft With Fact Check</button>
							<?php endif; ?>
						</span>
					</div>
					<textarea class="abh-writeup" name="abh_writeup" id="abh_writeup"><?php echo esc_textarea( $sticky_write ); ?></textarea>
					<?php if ( is_wp_error( $result ) && $result->get_error_code() === 'abh_title_mismatch' ) : ?>
						<p><label><input type="checkbox" name="abh_title_mismatch_ok" id="abh_title_mismatch_ok" value="1" /> Save anyway</label></p>
					<?php else : ?>
						<input type="hidden" name="abh_title_mismatch_ok" id="abh_title_mismatch_ok" value="" />
					<?php endif; ?>
					<?php if ( $claude_ready ) : ?>
						<p class="description abh-claude-for-tmdb" id="abh_claude_status">Uses the five Facebook writeups that brought the most hits to the site — the landings the site counts on the Facebook channel over the last 90 days — then the most engagement. Under 200 words, in short paragraphs, opening on a fact about the film rather than a summary of the plot, with the title held until the second paragraph or later. It fills this box only. Edit before you publish.</p>
					<?php elseif ( $fact_check_ready ) : ?>
						<p class="description abh-claude-for-tmdb" id="abh_claude_status">Add an <a href="<?php echo esc_url( $claude_settings ); ?>">Anthropic API Key</a> to draft the writeup. The Fact Check button works without it.</p>
					<?php else : ?>
						<p class="description abh-claude-for-tmdb" id="abh_claude_status">Add an <a href="<?php echo esc_url( $claude_settings ); ?>">Anthropic API Key</a> to draft the writeup with Claude.</p>
					<?php endif; ?>
					<?php
					// What the last check left on the film: which provider ran
					// it, when, how many claims it flagged, and whether the
					// writeup has moved since. Read-only, and admin-only for
					// now — see abh_claude_fact_check_note(). Filled from the
					// check response when one finishes here, so the line is
					// right without a reload.
					$fact_check_note = ( $sticky_movie > 0 && function_exists( 'abh_claude_fact_check_note' ) ) ? abh_claude_fact_check_note( $sticky_movie ) : '';
					?>
					<p class="description abh-fact-check-record" id="abh_fact_check_record"<?php echo '' === $fact_check_note ? ' hidden' : ''; ?>><?php echo esc_html( $fact_check_note ); ?></p>
					<?php if ( $fact_check_ready ) : ?>
					<?php
					// The pages the check read, under the line that says who
					// ran it. Staff only, and a receipt for the check rather
					// than citations for the prose — see
					// abh_writeup_sources_markup(). Filled from the check
					// response when one finishes here, so the receipt is right
					// without a reload.
					$fact_check_sources = function_exists( 'abh_writeup_sources_html' ) ? abh_writeup_sources_html( $sticky_movie ) : '';
					?>
					<div class="abh-writeup-sources" id="abh_fact_check_sources"<?php echo '' === $fact_check_sources ? ' hidden' : ''; ?>><?php echo $fact_check_sources; ?></div>
					<div class="abh-fact-check" id="abh_fact_check_box" hidden>
						<p class="abh-fact-check-head"><strong>Fact check</strong> <span class="description" id="abh_fact_check_meta">Checked against the web with <?php echo esc_html( $fact_check_provider ); ?>. Claims that are wrong or that the search could not confirm are listed, with a hook under them when the facts turned one up. Nothing here edits the writeup.</span></p>
						<div class="abh-fact-check-wait" id="abh_fact_check_wait" hidden>
							<div class="abh-fact-check-bar" role="progressbar" aria-label="Checking the draft against the web"><span></span></div>
							<span class="abh-fact-check-clock" id="abh_fact_check_clock">0:00</span>
						</div>
						<div class="abh-fact-check-body" id="abh_fact_check_report"></div>
						<div class="abh-report-borrowed" id="abh_fact_check_borrowed" hidden></div>
						<?php
						// The one control in this panel that touches the writeup.
						// It takes the findings back to the draft behind the same
						// confirm Draft With Claude uses, so the check itself
						// still writes nothing, which is what the panel says.
						//
						// Only when a draft can be asked for: without the key the
						// button would be a door with nothing behind it. It stays
						// hidden until a report has a finding to hand back.
						if ( $claude_ready ) :
							?>
							<p class="abh-fact-check-actions"><button type="button" class="button abh-fact-check-redo" id="abh_fact_check_redo" hidden>Re-draft From Findings</button></p>
						<?php endif; ?>
					</div>
					<?php endif; ?>
					<?php
					// Read-only. What the draft is told about plot, shown with the
					// box it fills rather than at the foot of the writeup field
					// where it sat above Film Facts, the way the voice samples
					// show what the draft is told about voice. The textarea in
					// Film Facts stays the only place the beats are changed.
					// Picking a film fills this slot from the ensure response, so
					// the beats read here the moment a film is chosen for a
					// writeup — the same moment they are distilled for it.
					echo '<div id="abh_plot_facts_slot">';
					if ( $sticky_movie > 0 && function_exists( 'abh_claude_render_plot_facts' ) ) {
						abh_claude_render_plot_facts( $sticky_movie, isset( $sticky_facts['cf_plot'] ) ? (string) $sticky_facts['cf_plot'] : '' );
					}
					echo '</div>';
					?>
					<?php if ( $claude_ready && function_exists( 'abh_claude_render_style_examples' ) ) : ?>
						<div class="abh-claude-for-tmdb"><?php abh_claude_render_style_examples( $sticky_movie ); ?></div>
					<?php endif; ?>
				</div>
				<?php if ( $claude_ready ) : ?>
					<div class="abh-plot-borrowed" id="abh_claude_borrowings" hidden></div>
				<?php endif; ?>
				<?php
				$cat_options = array(
					'cult'          => 'Cult',
					'independent'   => 'Independent',
					'international' => 'International',
				);
				?>
				<div class="abh-field abh-checks" id="abh_categories_field">
					<label style="font-weight:600;">Categories</label>
					<?php foreach ( $cat_options as $cat_slug => $cat_label ) : ?>
						<label>
							<input type="checkbox" class="abh-cat-check" name="abh_cat_<?php echo esc_attr( $cat_slug ); ?>" id="abh_cat_<?php echo esc_attr( $cat_slug ); ?>" value="1" <?php checked( in_array( $cat_slug, $sticky_cats, true ) ); ?> />
							<span><?php echo esc_html( $cat_label ); ?></span>
						</label>
					<?php endforeach; ?>
					<p class="description">Suggested from TMDB when you pick a movie. Edit as needed — your selection is saved on the movie page.</p>
				</div>
				<div class="abh-field">
					<label>Photos <span style="font-weight:400;color:#646970">(optional)</span></label>
					<input type="hidden" name="abh_image_ids" id="abh_image_ids" value="<?php echo esc_attr( $sticky_imgs ); ?>" />
					<input type="hidden" name="abh_tmdb_deleted_paths" id="abh_tmdb_deleted_paths" value="" />
					<div class="abh-thumbs" id="abh_gallery_preview">
						<?php
						$sticky_gallery = function_exists( 'abh_writeup_gallery_parse' ) ? abh_writeup_gallery_parse( $sticky_imgs ) : array();
						foreach ( $sticky_gallery as $entry ) {
							$urls = function_exists( 'abh_writeup_gallery_item_urls' ) ? abh_writeup_gallery_item_urls( $entry ) : array();
							if ( empty( $urls['thumb'] ) ) {
								continue;
							}
							echo '<div class="abh-thumb" data-id="' . esc_attr( $urls['token'] ) . '" data-full="' . esc_url( $urls['full'] ? $urls['full'] : $urls['thumb'] ) . '">';
							echo '<img src="' . esc_url( $urls['thumb'] ) . '" alt="" />';
							echo '<label class="abh-thumb-delete"><input type="checkbox" value="' . esc_attr( $urls['token'] ) . '" /><span class="screen-reader-text">Mark for deletion</span></label>';
							echo '</div>';
						}
						?>
					</div>
					<button type="button" class="button" id="abh_pick_images">Add Photos</button>
					<button type="button" class="button" id="abh_tmdb_photos" <?php disabled( ! $tmdb_ready ); ?>><?php echo $sticky_imgs ? 'Pull More TMDB Stills' : 'Pull TMDB Stills'; ?></button>
					<p class="description" id="abh_tmdb_photos_status">Drafting a writeup pulls four TMDB stills if the gallery is empty. Pull more adds four at a time, up to twenty. Those stills stay on TMDB’s CDN until you post to Facebook. Click a still to enlarge it. Drag to reorder — on a phone, press and drag. Check stills you do not want; save drops them and they can show up again in a later pull. Draft TMDB stills drop off the gallery after 14 days unused. Staff photos stay local. Shown in this order on the movie page and when posting to Facebook.</p>
				</div>
				<?php if ( $physical_ready ) : ?>
				<div class="abh-field abh-claude-for-tmdb">
					<label for="abh_claude_physical_prompt"><?php echo $physical_catalogs ? 'Search hint' : 'Prompt for ' . esc_html( $physical_provider ); ?> <span style="font-weight:400;color:#646970">(optional)</span></label>
					<textarea name="abh_claude_physical_prompt" id="abh_claude_physical_prompt" rows="1" placeholder="<?php echo esc_attr( 'Example: Criterion DVD in 2003 and Region A Blu-ray in 2011 only' ); ?>"><?php echo esc_textarea( $sticky_prompt ); ?></textarea>
					<p class="description"><?php echo $physical_catalogs ? 'Prefers matching labels or formats in the catalog results. Search adds to the list; existing editions stay unless you remove them.' : 'Sent with the ' . esc_html( $physical_provider ) . ' search. It can limit which editions to include. Search adds to the list; existing editions stay unless you remove them.'; ?></p>
				</div>
				<?php endif; ?>
				<div class="abh-field">
					<div class="abh-writeup-head">
						<span class="abh-writeup-label">
							<label>Disc Editions</label>
						</span>
						<?php if ( $physical_buttons ) : ?>
							<span class="abh-physical-buttons">
							<?php foreach ( $physical_buttons as $physical_source => $physical_spec ) : ?>
								<button type="button" class="button abh-claude-for-tmdb abh-physical-search" id="abh_claude_physical_<?php echo esc_attr( $physical_source ); ?>" data-source="<?php echo esc_attr( $physical_source ); ?>" title="<?php echo esc_attr( $physical_spec['help'] ); ?>" <?php disabled( $physical_spec['ready'], false ); ?>><?php echo esc_html( $physical_spec['label'] ); ?></button>
							<?php endforeach; ?>
							</span>
						<?php endif; ?>
					</div>
					<?php echo function_exists( 'abh_edition_admin_editor_html' ) ? abh_edition_admin_editor_html( $sticky_editions, (int) $sticky_movie ) : ''; ?>
					<?php if ( $physical_ready ) : ?>
						<p class="description abh-claude-for-tmdb" id="abh_physical_status"><?php echo esc_html( $physical_status ); ?></p>
					<?php endif; ?>
					<p class="description">Shown on the movie page. Edit or remove a row before you save.</p>
				</div>
				<div class="abh-field abh-checks">
					<label>
						<input type="checkbox" name="abh_fb_footer_viewing_options" id="abh_fb_footer_viewing_options" value="1" <?php checked( $sticky_fb_footer ); ?> />
						<span>Facebook first comment</span>
					</label>
					<div id="abh_fb_first_comment_wrap">
						<label for="abh_fb_first_comment" class="screen-reader-text">Custom Facebook First Comment</label>
						<textarea class="large-text" rows="3" name="abh_fb_first_comment" id="abh_fb_first_comment" placeholder="<?php echo esc_attr( function_exists( 'abh_fb_default_first_comment_heading' ) ? abh_fb_default_first_comment_heading( (int) $sticky_movie ) : 'Where to watch and a place to log it:' ); ?>"><?php echo esc_textarea( $sticky_fb_first ); ?></textarea>
						<label>
							<input type="checkbox" name="abh_fb_first_comment_link" id="abh_fb_first_comment_link" value="1" <?php checked( $sticky_fb_link ); ?> />
							<span>Include site link</span>
						</label>
						<p class="description"><?php echo esc_html( function_exists( 'abh_fb_first_comment_help' ) ? abh_fb_first_comment_help( (int) $sticky_movie ) : 'Optional custom text. The site link is tagged utm_source=facebook.' ); ?> Uncheck Facebook first comment to skip the comment.</p>
						<?php if ( $sticky_movie > 0 && function_exists( 'abh_fb_page_reply_text' ) ) : ?>
							<?php $reply = abh_fb_page_reply_text( (int) $sticky_movie ); ?>
							<?php if ( $reply !== '' ) : ?>
								<label for="abh_fb_page_reply">Reply in the Facebook Thread</label>
								<textarea id="abh_fb_page_reply" class="large-text" rows="3" readonly><?php echo esc_textarea( $reply ); ?></textarea>
								<p><button type="button" class="button" id="abh_fb_copy_reply">Copy Reply</button></p>
								<p class="description">Paste this under a comment asking where to watch or which cut. It does not post by itself.</p>
								<script>
								(function(){
									var btn = document.getElementById("abh_fb_copy_reply");
									var box = document.getElementById("abh_fb_page_reply");
									if (!btn || !box) return;
									btn.addEventListener("click", function(){
										if (navigator.clipboard && navigator.clipboard.writeText) {
											navigator.clipboard.writeText(box.value).then(function(){ btn.textContent = "Copied"; }, function(){ box.select(); document.execCommand("copy"); btn.textContent = "Copied"; });
										} else {
											box.select();
											document.execCommand("copy");
											btn.textContent = "Copied";
										}
									});
								})();
								</script>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( function_exists( 'abh_movie_share_links_html' ) ) : ?>
					<?php echo abh_movie_share_links_html( (int) $sticky_movie ); ?>
				<?php endif; ?>
				<div class="abh-field">
					<label for="abh_published_at">Publish Time</label>
					<div class="abh-datetime-row">
						<input type="datetime-local" name="abh_published_at" id="abh_published_at" value="<?php echo esc_attr( $now_local ); ?>" />
						<button type="button" class="button" id="abh_published_at_now">Now</button>
					</div>
					<p class="description">Times are <?php echo esc_html( $tz_label ); ?> (Settings → General). Starts at the next open slot from <a href="<?php echo esc_url( function_exists( 'abh_claude_settings_url' ) ? abh_claude_settings_url() : admin_url( 'options-general.php?page=abh-claude' ) ); ?>">Settings → ABH → Writeup Drafts</a>. Now publishes immediately. A future time holds the writeup off the homepage until then (the movie page stays published).</p>
				</div>
				<?php if ( $can_fb ) : ?>
				<div class="abh-field" id="abh_fb_when_live_wrap">
					<label>
						<input type="checkbox" name="abh_push_fb_when_live" id="abh_push_fb_when_live" value="1" <?php checked( $sticky_fb_live ); ?> />
						<span id="abh_push_fb_when_live_label">Also post to Facebook</span>
					</label>
					<p class="description" id="abh_push_fb_when_live_help">On by default. Uncheck to publish on the site only; you can post to Facebook afterward.</p>
				</div>
				<?php elseif ( function_exists( 'abh_fb_has_credentials' ) && abh_fb_has_credentials() ) : ?>
				<p class="description"><?php echo esc_html( function_exists( 'abh_fb_outbound_disabled_message' ) ? abh_fb_outbound_disabled_message() : 'Facebook posting is turned off on this environment.' ); ?></p>
				<?php endif; ?>
				<?php
				$form_fb_id  = $sticky_movie ? (string) get_post_meta( $sticky_movie, 'abh_fb_post_id', true ) : '';
				$form_fb_url = $sticky_movie ? (string) get_post_meta( $sticky_movie, 'abh_fb_post_url', true ) : '';
				?>
				<?php if ( $form_fb_id !== '' ) : ?>
				<div class="abh-field" id="abh_fb_take_down_wrap">
					<p>
						Already on Facebook
						<?php if ( $form_fb_url !== '' ) : ?>
							— <a href="<?php echo esc_url( $form_fb_url ); ?>" target="_blank" rel="noopener">View Post</a>
						<?php endif; ?>
						.
					</p>
					<button type="submit" name="abh_compose_retract_fb" value="1" class="button" onclick="return confirm('Delete the Facebook Page post and unlink it from this writeup?');">Take Down Facebook Post</button>
					<p class="description">Use this after a test post. It deletes the Page post and clears the link so a scheduled writeup can still post when it goes live.</p>
				</div>
				<?php endif; ?>
				<?php $show_pending = in_array( $movie_kind, array( 'new', 'draft', 'catalog' ), true ); ?>
				<div class="abh-actions">
					<button type="submit" name="abh_compose_draft" value="1" class="button button-large">Save Draft</button>
					<?php if ( $show_pending ) : ?>
						<button type="submit" name="abh_compose_pending" value="1" class="button button-large">Schedule Pending Approval</button>
					<?php endif; ?>
					<button type="submit" name="abh_compose_submit" value="1" class="button button-primary button-large abh-publish"><?php echo esc_html( $publish_label ); ?></button>
				</div>
				<?php if ( $show_pending ) : ?>
					<p class="description">Schedule pending approval parks the draft. Schedule on site is the approval and uses the next open 9:00 / 3:00 slot.</p>
				<?php endif; ?>
				<?php if ( $sticky_movie > 0 ) : ?>
				<details class="abh-film-facts-wrap">
					<summary>Film Facts</summary>
					<p class="description">Imported from TMDB. Corrections show on the catalog page. A later TMDB refresh keeps the fields you change.</p>
					<input type="hidden" name="abh_film_facts" value="1" />
					<div class="abh-film-facts">
						<?php foreach ( abh_compose_film_fact_fields() as $fact_key => $fact_field ) : ?>
							<?php
							$fact_value = isset( $sticky_facts[ $fact_key ] ) ? (string) $sticky_facts[ $fact_key ] : '';
							$fact_wide  = ! empty( $fact_field['wide'] );
							$fact_id    = 'abh_fact_' . $fact_key;
							?>
							<div class="abh-field<?php echo $fact_wide ? ' abh-span' : ''; ?>">
								<label for="<?php echo esc_attr( $fact_id ); ?>"><?php echo esc_html( $fact_field['label'] ); ?></label>
								<?php if ( $fact_key === 'cf_overview' || $fact_key === 'cf_cast' || $fact_key === 'cf_plot' || $fact_key === 'cf_production_notes' || $fact_key === 'cf_match_tags' ) : ?>
									<textarea name="abh_fact[<?php echo esc_attr( $fact_key ); ?>]" id="<?php echo esc_attr( $fact_id ); ?>"<?php echo $fact_key === 'cf_plot' ? ' data-saved="' . esc_attr( $fact_value ) . '"' : ''; ?> rows="<?php echo in_array( $fact_key, array( 'cf_overview', 'cf_plot', 'cf_production_notes' ), true ) ? '4' : '3'; ?>"><?php echo esc_textarea( $fact_value ); ?></textarea>
								<?php else : ?>
									<input type="text" name="abh_fact[<?php echo esc_attr( $fact_key ); ?>]" id="<?php echo esc_attr( $fact_id ); ?>" value="<?php echo esc_attr( $fact_value ); ?>" />
								<?php endif; ?>
								<?php if ( ! empty( $fact_field['hint'] ) ) : ?>
									<p class="description"><?php echo esc_html( $fact_field['hint'] ); ?></p>
								<?php endif; ?>
								<?php if ( $fact_key === 'cf_match_tags' ) : ?>
									<?php if ( $match_tag_ready ) : ?>
										<p>
											<button type="button" class="button" id="abh_match_suggest">Suggest with <?php echo esc_html( $match_tag_provider ); ?></button>
											<button type="button" class="button" id="abh_match_tie">Tie to another film…</button>
											<span class="description" id="abh_match_status"></span>
										</p>
										<div id="abh_match_tie_wrap" hidden>
											<input type="search" class="regular-text" id="abh_match_tie_query" placeholder="Search the catalog…" autocomplete="off" />
											<ul class="abh-tmdb-results" id="abh_match_tie_results" hidden></ul>
										</div>
									<?php else : ?>
										<p class="description">Add a DeepSeek key under Settings → Writeup drafts to suggest tags.</p>
									<?php endif; ?>
								<?php endif; ?>
								<?php if ( $fact_key === 'cf_plot' ) : ?>
									<p>
										<button type="button" class="button" id="abh_plot_fill">Fill from overview</button>
										<button type="button" class="button" id="abh_plot_reduce"<?php disabled( ! $plot_ready ); ?>>Reduce to plot facts</button>
										<span class="description" id="abh_plot_status"></span>
									</p>
								<?php endif; ?>
								<?php if ( $fact_key === 'cf_production_notes' ) : ?>
									<?php
									// The read runs by itself the first time a draft is
									// asked for, so this is the way to ask again: a film
									// whose article was thin, a source that was down, or
									// an IMDb id corrected after the first read. It writes
									// this box, which is what the draft is told.
									$notes_source = function_exists( 'abh_production_notes_source' ) ? abh_production_notes_source( $sticky_movie ) : '';
									$notes_hook   = function_exists( 'abh_production_notes_hook' ) ? abh_production_notes_hook( $sticky_movie ) : '';
									?>
									<p>
										<button type="button" class="button" id="abh_notes_read">Read production notes</button>
										<button type="button" class="button" id="abh_notes_hook" data-hook="<?php echo esc_attr( $notes_hook ); ?>"<?php disabled( '' === $notes_hook ); ?> title="Put the first of these facts in the Angle box">Use This Hook</button>
										<span class="description" id="abh_notes_status"></span>
									</p>
									<p class="description" id="abh_notes_source"<?php echo '' === $notes_source ? ' hidden' : ''; ?>>Read from <a href="<?php echo esc_url( $notes_source ); ?>" target="_blank" rel="noopener noreferrer">the film's encyclopedia article</a>.</p>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
					<p><button type="submit" name="abh_compose_facts" value="1" class="button">Save Film Facts</button></p>
				</details>
				<script>
				(function () {
					var plot = document.getElementById("abh_fact_cf_plot");
					if (!plot) return;
					var status = document.getElementById("abh_plot_status");
					var fill = document.getElementById("abh_plot_fill");
					var reduce = document.getElementById("abh_plot_reduce");
					function say(text) { if (status) status.textContent = text; }
					if (fill) {
						fill.addEventListener("click", function () {
							var source = document.getElementById("abh_fact_cf_overview") || document.getElementById("abh_overview");
							var text = source && source.value ? source.value.trim() : "";
							if (!text) { say("There is no overview to copy."); return; }
							if (plot.value.trim() && !window.confirm("Replace the plot facts already in this box?")) return;
							plot.value = text;
							say("Copied the overview. Reduce it to facts before you save.");
						});
					}
					if (!reduce) return;
					reduce.addEventListener("click", function () {
						var text = plot.value.trim();
						if (!text) { say("Paste a synopsis in this box first."); plot.focus(); return; }
						if (!window.confirm("Send this text to Claude and replace it with plot facts?")) return;
						reduce.disabled = true;
						say("Reducing…");
						var titleEl = document.getElementById("abh_title");
						var yearEl = document.getElementById("abh_year");
						var fd = new FormData();
						fd.append("action", "abh_claude_plot");
						fd.append("nonce", <?php echo wp_json_encode( $claude_nonce ); ?>);
						fd.append("movie_id", <?php echo (int) $sticky_movie; ?>);
						fd.append("source", text);
						fd.append("title", titleEl ? titleEl.value : "");
						fd.append("year", yearEl ? yearEl.value : "");
						fetch(<?php echo wp_json_encode( $ajax_url ); ?>, { method: "POST", body: fd, credentials: "same-origin" })
							.then(function (r) { return r.json(); })
							.then(function (json) {
								reduce.disabled = false;
								if (json && json.success && json.data && json.data.facts) {
									plot.value = json.data.facts;
									// The handler saves the beats to the film as it
									// answers, so the box and the saved copy agree and
									// the draft's unsaved-changes guard stays quiet.
									plot.setAttribute("data-saved", json.data.facts);
									say(json.data.message || "Facts written.");
								} else {
									say(json && json.data && json.data.message ? json.data.message : "That did not work.");
								}
							})
							.catch(function () {
								reduce.disabled = false;
								say("That did not work.");
							});
					});
				})();
				</script>
				<script>
				(function () {
					var box = document.getElementById("abh_fact_cf_match_tags");
					var suggest = document.getElementById("abh_match_suggest");
					if (!box || !suggest) return;
					var tie = document.getElementById("abh_match_tie");
					var wrap = document.getElementById("abh_match_tie_wrap");
					var query = document.getElementById("abh_match_tie_query");
					var results = document.getElementById("abh_match_tie_results");
					var status = document.getElementById("abh_match_status");
					var nonce = <?php echo wp_json_encode( $claude_nonce ); ?>;
					var movieId = <?php echo (int) $sticky_movie; ?>;
					var ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
					var otherId = 0;
					var otherTitle = "";
					var timer = null;
					function say(text) {
						if (status) status.textContent = text || "";
					}
					function mergeTags(incoming) {
						var have = {};
						var out = [];
						function add(tag) {
							tag = String(tag || "").trim();
							if (!tag) return;
							var key = tag.toLowerCase();
							if (have[key]) return;
							have[key] = true;
							out.push(tag);
						}
						String(box.value || "").split(/[\n,;]+/).forEach(add);
						(incoming || []).forEach(add);
						return out.join(", ");
					}
					function suggestTags(other) {
						if (!movieId) {
							say("Open a movie first.");
							return;
						}
						suggest.disabled = true;
						if (tie) tie.disabled = true;
						say(other ? "Asking about both films…" : "Asking for tags…");
						var fd = new FormData();
						fd.append("action", "abh_taste_suggest_tags");
						fd.append("nonce", nonce);
						fd.append("movie_id", String(movieId));
						if (other) fd.append("other_id", String(other));
						fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
							.then(function (r) { return r.json(); })
							.then(function (json) {
								suggest.disabled = false;
								if (tie) tie.disabled = false;
								if (!json || !json.success || !json.data) {
									say(json && json.data && json.data.message ? json.data.message : "That did not work.");
									return;
								}
								var tags = Array.isArray(json.data.tags) ? json.data.tags : [];
								if (!tags.length) {
									say(json.data.why || "No neighbour tag. Leave the box as it is.");
									return;
								}
								box.value = mergeTags(tags);
								var note = json.data.why ? json.data.why : "Tags added to the box. Save Film Facts to keep them.";
								if (other) {
									var apply = new FormData();
									apply.append("action", "abh_taste_apply_other_tags");
									apply.append("nonce", nonce);
									apply.append("other_id", String(other));
									apply.append("tags", tags.join(", "));
									fetch(ajaxUrl, { method: "POST", body: apply, credentials: "same-origin" })
										.then(function (r) { return r.json(); })
										.then(function (saved) {
											say(note + (saved && saved.success && otherTitle ? " Also saved on " + otherTitle + "." : " Save this film to keep them here."));
										})
										.catch(function () {
											say(note + " Save this film. Add the same tags on the other film if they did not save.");
										});
									return;
								}
								say(note + " Save Film Facts to keep them.");
							})
							.catch(function () {
								suggest.disabled = false;
								if (tie) tie.disabled = false;
								say("That did not work.");
							});
					}
					suggest.addEventListener("click", function () {
						otherId = 0;
						otherTitle = "";
						suggestTags(0);
					});
					if (tie && wrap) {
						tie.addEventListener("click", function () {
							wrap.hidden = !wrap.hidden;
							if (!wrap.hidden && query) query.focus();
						});
					}
					if (query && results) {
						query.addEventListener("input", function () {
							clearTimeout(timer);
							var q = query.value.trim();
							if (q.length < 2) {
								results.hidden = true;
								results.innerHTML = "";
								return;
							}
							timer = setTimeout(function () {
								var fd = new FormData();
								fd.append("action", "abh_taste_match_search");
								fd.append("nonce", nonce);
								fd.append("query", q);
								fd.append("movie_id", String(movieId));
								fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
									.then(function (r) { return r.json(); })
									.then(function (json) {
										var movies = json && json.success && json.data && json.data.movies ? json.data.movies : [];
										results.innerHTML = "";
										if (!movies.length) {
											results.hidden = true;
											return;
										}
										movies.forEach(function (row) {
											var li = document.createElement("li");
											var btn = document.createElement("button");
											btn.type = "button";
											btn.textContent = (row.title || "") + (row.year ? " (" + row.year + ")" : "");
											btn.addEventListener("click", function () {
												otherId = row.id;
												otherTitle = btn.textContent;
												results.hidden = true;
												results.innerHTML = "";
												query.value = "";
												if (wrap) wrap.hidden = true;
												suggestTags(row.id);
											});
											li.appendChild(btn);
											results.appendChild(li);
										});
										results.hidden = false;
									});
							}, 220);
						});
					}
				})();
				</script>
				<script>
				(function () {
					var btn = document.getElementById("abh_notes_read");
					var box = document.getElementById("abh_fact_cf_production_notes");
					if (!btn || !box) return;
					var status = document.getElementById("abh_notes_status");
					var sourceLine = document.getElementById("abh_notes_source");
					var hookBtn = document.getElementById("abh_notes_hook");
					var angleBox = document.getElementById("abh_claude_angle");
					var nonce = <?php echo wp_json_encode( $claude_nonce ); ?>;
					var movieId = <?php echo (int) $sticky_movie; ?>;
					function say(text) {
						if (status) status.textContent = text ? " " + text : "";
					}
					// The line under the box is a receipt for where the text came
					// from. The server writes it with the notes, so the page is
					// only catching up with what the film already holds.
					function showSource(url) {
						if (!sourceLine || !url) return;
						var link = sourceLine.querySelector("a");
						if (link) link.href = url;
						sourceLine.hidden = false;
					}
					btn.addEventListener("click", function () {
						btn.disabled = true;
						say("Reading the film's article…");
						var fd = new FormData();
						fd.append("action", "abh_production_notes_read");
						fd.append("nonce", nonce);
						fd.append("movie_id", movieId);
						fetch(ajaxurl, { method: "POST", credentials: "same-origin", body: fd })
							.then(function (res) { return res.json(); })
							.then(function (json) {
								var data = json && json.data ? json.data : {};
								if (!json || !json.success) {
									say(data.message || "That did not work.");
									return;
								}
								// A read that found nothing leaves what is in the
								// box alone, so only a real answer replaces it.
								if (data.notes) box.value = data.notes;
								showSource(data.source);
								if (hookBtn) {
									hookBtn.setAttribute("data-hook", data.hook || "");
									hookBtn.disabled = !data.hook;
								}
								say(data.message);
							})
							.catch(function () { say("That did not work."); })
							.then(function () { btn.disabled = false; });
					});
					// The Angle box is the one part of the request that is staff
					// words, so that is where a chosen hook goes. The line comes
					// from the film rather than from this box, so an unsaved edit
					// here cannot put a fact in the angle that no page carries.
					if (hookBtn) {
						hookBtn.addEventListener("click", function () {
							var hook = String(hookBtn.getAttribute("data-hook") || "").trim();
							if (!hook || !angleBox) return;
							var line = "Open on this fact: " + hook;
							if (angleBox.value.trim() !== "" && angleBox.value.trim() !== line && !window.confirm("Replace the angle with this fact?")) return;
							angleBox.value = line;
							angleBox.focus();
							say("The fact is in the Angle box. The draft is told to follow it.");
						});
					}
				})();
				</script>
				<?php endif; ?>
			</div>
		</form>
		<?php endif; ?>
	</div>
	<?php echo function_exists( 'abh_edition_admin_script' ) ? abh_edition_admin_script() : ''; ?>
	<script>
	(function () {
		var form = document.getElementById("abh-compose-form");
		if (!form) return;

		function wordCount(value) {
			var text = String(value || "").trim();
			if (!text) return 0;
			return text.split(/\s+/).length;
		}
		function bindWordCount(inputId, outputId) {
			var input = document.getElementById(inputId);
			var output = document.getElementById(outputId);
			if (!input || !output) return;
			function paint() {
				var n = wordCount(input.value);
				output.textContent = n === 1 ? "1 word" : n + " words";
			}
			input.addEventListener("input", paint);
			paint();
		}
		bindWordCount("abh_writeup", "abh_writeup_words");
		var fbFirstBox = document.getElementById("abh_fb_footer_viewing_options");
		var fbFirstWrap = document.getElementById("abh_fb_first_comment_wrap");
		function syncFbFirstComment() {
			if (fbFirstWrap) fbFirstWrap.hidden = !fbFirstBox || !fbFirstBox.checked;
		}
		if (fbFirstBox) fbFirstBox.addEventListener("change", syncFbFirstComment);
		syncFbFirstComment();

		var modes = form.querySelectorAll(".abh-compose-modes label");
		var panelTmdb = document.getElementById("abh-panel-tmdb");
		var panelManual = document.getElementById("abh-panel-manual");
		function setMode(mode) {
			modes.forEach(function (lab) {
				var on = lab.getAttribute("data-mode") === mode;
				lab.classList.toggle("is-active", on);
				var input = lab.querySelector("input");
				if (input) input.checked = on;
			});
			panelTmdb.hidden = mode !== "tmdb";
			panelManual.hidden = mode !== "manual";
			var title = document.getElementById("abh_title");
			var tmdb = document.getElementById("abh_tmdb_id");
			var wrap = form.closest(".abh-compose-wrap");
			if (wrap) wrap.classList.toggle("is-manual-entry", mode === "manual");
			if (mode === "manual") {
				if (title) title.required = true;
				if (tmdb) tmdb.required = false;
			} else {
				if (title) title.required = false;
				if (tmdb) tmdb.required = true;
			}
		}
		modes.forEach(function (lab) {
			lab.addEventListener("click", function () {
				setMode(lab.getAttribute("data-mode"));
			});
		});
		setMode(<?php echo wp_json_encode( $sticky_mode ); ?>);

		var whenInput = document.getElementById("abh_published_at");
		var whenNowBtn = document.getElementById("abh_published_at_now");
		var fbWhenWrap = document.getElementById("abh_fb_when_live_wrap");
		var fbWhenLabel = document.getElementById("abh_push_fb_when_live_label");
		var fbWhenHelp = document.getElementById("abh_push_fb_when_live_help");
		var publishBtn = form.querySelector(".abh-publish");
		var movieKind = <?php echo wp_json_encode( $movie_kind ); ?>;
		var siteOffsetMin = <?php echo (int) round( (float) get_option( 'gmt_offset', 0 ) * 60 ); ?>;
		function pad2(n) {
			return (n < 10 ? "0" : "") + n;
		}
		function nowValue() {
			var d = new Date(Date.now() + siteOffsetMin * 60000);
			return d.getUTCFullYear() + "-" + pad2(d.getUTCMonth() + 1) + "-" + pad2(d.getUTCDate()) + "T" + pad2(d.getUTCHours()) + ":" + pad2(d.getUTCMinutes());
		}
		function syncScheduleUi() {
			var when = whenInput && whenInput.value ? new Date(whenInput.value) : null;
			var future = when && !isNaN(when.getTime()) && when.getTime() > Date.now() + 30000;
			if (fbWhenWrap) fbWhenWrap.hidden = false;
			if (fbWhenLabel) fbWhenLabel.textContent = future ? "Post to Facebook when this goes live" : "Also post to Facebook";
			if (fbWhenHelp) {
				fbWhenHelp.textContent = future
					? "On by default. Facebook goes out at the same time the writeup appears on the homepage."
					: "On by default. Uncheck to publish on the site only; you can post to Facebook afterward.";
			}
			if (publishBtn) {
				publishBtn.textContent = future ? "Schedule on Site" : (movieKind === "live" ? "Update" : "Publish on Site");
			}
		}
		if (whenInput) {
			whenInput.addEventListener("change", syncScheduleUi);
			whenInput.addEventListener("input", syncScheduleUi);
		}
		if (whenNowBtn && whenInput) {
			whenNowBtn.addEventListener("click", function () {
				whenInput.value = nowValue();
				syncScheduleUi();
			});
		}
		syncScheduleUi();

		function titleInWriteup(title, text) {
			title = String(title || "").trim();
			text = String(text || "");
			if (!title || !text.trim()) return true;
			function norm(s) {
				s = String(s || "").replace(/&(?:amp|#38);|&|\+/gi, " and ");
				return s.toLowerCase().replace(/[^a-z0-9]+/g, " ").replace(/^\s+|\s+$/g, "").replace(/\s+/g, " ");
			}
			var film = norm(title.replace(/\s*\(\d{4}\)\s*$/, ""));
			var body = " " + norm(text) + " ";
			if (!film) return true;
			if (body.indexOf(" " + film + " ") !== -1) return true;
			var bare = film.replace(/^(the|a|an) /, "");
			if (bare && bare !== film && body.indexOf(" " + bare + " ") !== -1) return true;
			return false;
		}
		function selectedMovieTitle() {
			var mode = document.querySelector("input[name=abh_mode]:checked");
			if (mode && mode.value === "manual") {
				var manualTitle = document.getElementById("abh_title");
				return manualTitle ? manualTitle.value.trim() : "";
			}
			var chosen = document.querySelector("#abh_tmdb_selected strong");
			return chosen ? chosen.textContent.trim() : "";
		}
		var lastSubmit = null;
		form.addEventListener("click", function (e) {
			var btn = e.target && e.target.closest ? e.target.closest("button, input") : null;
			if (btn && btn.type === "submit") lastSubmit = btn;
		}, true);
		form.addEventListener("submit", function (e) {
			var submitter = e.submitter || lastSubmit;
			var submitName = submitter ? submitter.name : "";
			if (submitName === "abh_compose_facts") return;
			if (form.getAttribute("data-abh-busy") === "1") {
				e.preventDefault();
				return;
			}
			var publishing = submitName === "abh_compose_submit";
			if (publishing) {
				var fbBox = document.getElementById("abh_push_fb_when_live");
				var when = whenInput && whenInput.value ? new Date(whenInput.value) : null;
				var future = when && !isNaN(when.getTime()) && when.getTime() > Date.now() + 30000;
				if (fbBox && !fbBox.checked && (future || movieKind !== "live")) {
					if (!window.confirm("Facebook posting is off. Schedule this writeup on the site only?")) {
						e.preventDefault();
						return;
					}
				}
			}
			if (submitName === "abh_compose_pending") {
				var pendingWriteup = document.getElementById("abh_writeup");
				if (!pendingWriteup || !pendingWriteup.value.trim()) {
					e.preventDefault();
					window.alert("Writeup text is required.");
					return;
				}
				var pendingWhen = whenInput && whenInput.value ? new Date(whenInput.value) : null;
				var pendingFuture = pendingWhen && !isNaN(pendingWhen.getTime()) && pendingWhen.getTime() > Date.now() + 30000;
				if (!pendingFuture) {
					e.preventDefault();
					window.alert("Choose a future time to schedule pending approval.");
					return;
				}
			}
			var writeupEl = document.getElementById("abh_writeup");
			var film = selectedMovieTitle();
			if (writeupEl && film && !titleInWriteup(film, writeupEl.value)) {
				if (!window.confirm("The writeup does not mention “" + film + "”. Save anyway?")) {
					e.preventDefault();
					return;
				}
				var mismatchOk = document.getElementById("abh_title_mismatch_ok");
				if (mismatchOk) {
					if (mismatchOk.type === "checkbox") mismatchOk.checked = true;
					else mismatchOk.value = "1";
				}
			}
			if (!e.defaultPrevented) {
				form.setAttribute("data-abh-busy", "1");
			}
		});
		var searchUrl = <?php echo wp_json_encode( $rest_search ); ?>;
		var restNonce = <?php echo wp_json_encode( $rest_nonce ); ?>;
		var ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
		var ensureNonce = <?php echo wp_json_encode( $ensure_nonce ); ?>;
		var claudeNonce = <?php echo wp_json_encode( $claude_nonce ); ?>;
		var relatedNonce = <?php echo wp_json_encode( $related_nonce ); ?>;
		var savedRelated = <?php echo wp_json_encode( $sticky_related ); ?>;
		var suggestNonce = <?php echo wp_json_encode( $suggest_nonce ); ?>;
		var agentNonce = <?php echo wp_json_encode( $agent_nonce ); ?>;
		var photosNonce = <?php echo wp_json_encode( $photos_nonce ); ?>;
		var galleryNonce = <?php echo wp_json_encode( $gallery_nonce ); ?>;
		var tmdbReady = <?php echo ! empty( $tmdb_ready ) ? 'true' : 'false'; ?>;
		var savedSuggestions = <?php echo wp_json_encode( $saved_suggestions ); ?>;
		var claudeReady = <?php echo $claude_ready ? 'true' : 'false'; ?>;
		var factCheckReady = <?php echo $fact_check_ready ? 'true' : 'false'; ?>;
		var factCheckProvider = <?php echo wp_json_encode( $fact_check_provider ); ?>;
		var physicalReady = <?php echo $physical_ready ? 'true' : 'false'; ?>;
		var pendingListUrl = <?php echo wp_json_encode( admin_url( 'edit.php?post_type=movie&abh_list=pending' ) ); ?>;
		var queryInput = document.getElementById("abh_tmdb_query");
		var resultsEl = document.getElementById("abh_tmdb_results");
		var selectedEl = document.getElementById("abh_tmdb_selected");
		// The read-only copy of the beats points at the Film Facts box, so an
		// editor who wants to change them does not have to find a collapsed
		// panel below the fold. Delegated, because picking a film fills that
		// slot with a fresh copy of the box after this script has run.
		document.addEventListener("click", function (e) {
			var jump = e.target && e.target.closest ? e.target.closest(".abh-plot-jump") : null;
			if (!jump) return;
			e.preventDefault();
			var wrap = document.querySelector(".abh-film-facts-wrap");
			if (wrap) wrap.open = true;
			var target = document.getElementById(jump.getAttribute("data-target") || "");
			if (!target) return;
			target.focus();
			if (target.scrollIntoView) target.scrollIntoView({ block: "center" });
		});
		var tmdbIdInput = document.getElementById("abh_tmdb_id");
		var movieIdInput = document.getElementById("abh_movie_id");
		var searchTimer = null;

		function escapeHtml(s) {
			return String(s || "").replace(/[&<>"']/g, function (c) {
				return ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c];
			});
		}

		function renderSelected(item, pageUrl) {
			selectedEl.hidden = false;
			var html = "<strong>" + escapeHtml(item.title || "") + "</strong>" +
				(item.year ? " (" + escapeHtml(String(item.year)) + ")" : "") +
				" · TMDB " + escapeHtml(String(item.id || ""));
			if (pageUrl) {
				html += ' · <a href="' + escapeHtml(pageUrl) + '" target="_blank" rel="noopener">View Movie Page</a>';
			}
			if (item.previewUrl) {
				html += ' · <a href="' + escapeHtml(item.previewUrl) + '" target="_blank" rel="noopener">Preview Entry</a>';
			}
			selectedEl.innerHTML = html;
		}

		function applyCategories(cats) {
			var list = Array.isArray(cats) ? cats.map(String) : [];
			["cult", "independent", "international"].forEach(function (slug) {
				var box = document.getElementById("abh_cat_" + slug);
				if (box) box.checked = list.indexOf(slug) !== -1;
			});
		}

		function pickResult(item) {
			tmdbIdInput.value = String(item.id || "");
			if (movieIdInput) movieIdInput.value = "";
			renderSelected(item, "");
			resultsEl.hidden = true;
			resultsEl.style.display = "none";
			resultsEl.innerHTML = "";
			if (!item.id || !ajaxUrl) return;
			var fd = new FormData();
			fd.append("action", "abh_ensure_movie");
			fd.append("nonce", ensureNonce);
			fd.append("tmdb_id", String(item.id));
			// Picking a film for a writeup, not browsing the catalog. The handler
			// distils the plot beats for this source and no other, and hands back
			// the read-only copy of them to drop in below.
			fd.append("source", "draft");
			fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
				.then(function (r) { return r.json(); })
				.then(function (json) {
					if (!json || !json.success || !json.data) return;
					if (movieIdInput) movieIdInput.value = String(json.data.post_id || "");
					item.previewUrl = json.data.preview_url || "";
					renderSelected(item, json.data.url || "");
					applyCategories(json.data.categories);
					// The beats this draft will work from, on the page as soon as
					// the film is. Empty for anyone who cannot compose.
					var factsSlot = document.getElementById("abh_plot_facts_slot");
					if (factsSlot && typeof json.data.plot_html === "string") {
						factsSlot.innerHTML = json.data.plot_html;
					}
				})
				.catch(function () {});
		}

		if (queryInput) {
			queryInput.addEventListener("input", function () {
				clearTimeout(searchTimer);
				var q = queryInput.value.trim();
				if (q.length < 2) {
					resultsEl.hidden = true;
					resultsEl.style.display = "none";
					resultsEl.innerHTML = "";
					return;
				}
				searchTimer = setTimeout(function () {
					fetch(searchUrl + "?query=" + encodeURIComponent(q), {
						credentials: "same-origin",
						headers: { "X-WP-Nonce": restNonce, "Accept": "application/json" }
					}).then(function (r) { return r.json(); }).then(function (data) {
						var items = Array.isArray(data) ? data : ((data && data.results) ? data.results : []);
						resultsEl.innerHTML = "";
						if (!items.length) {
							resultsEl.hidden = true;
							resultsEl.style.display = "none";
							return;
						}
						items.slice(0, 12).forEach(function (row) {
							var id = row.id || row.tmdb_id || row.tmdb;
							var title = row.title || row.name || "";
							var year = row.year || "";
							if (!year && row.release_date) year = String(row.release_date).slice(0, 4);
							var poster = row.poster_url || row.poster || "";
							if (!poster && row.poster_path) poster = "https://image.tmdb.org/t/p/w92" + row.poster_path;
							var li = document.createElement("li");
							var btn = document.createElement("button");
							btn.type = "button";
							btn.innerHTML = (poster ? '<img src="' + poster + '" alt="" />' : '<span style="width:36px;height:54px;background:#ddd;display:inline-block;border-radius:3px"></span>') +
								"<span><strong>" + title + "</strong>" + (year ? " (" + year + ")" : "") + "</span>";
							btn.addEventListener("click", function () {
								pickResult({ id: id, title: title, year: year });
							});
							li.appendChild(btn);
							resultsEl.appendChild(li);
						});
						resultsEl.hidden = false;
						resultsEl.style.display = "block";
					}).catch(function () {
						resultsEl.hidden = true;
					});
				}, 280);
			});
		}

		function closeStill() {
			var box = document.getElementById("abh_still_lightbox");
			if (box) box.hidden = true;
		}
		function openStill(url) {
			if (!url) return;
			var box = document.getElementById("abh_still_lightbox");
			if (!box) {
				box = document.createElement("div");
				box.id = "abh_still_lightbox";
				box.className = "abh-still-lightbox";
				box.hidden = true;
				box.innerHTML = "<button type=\"button\" class=\"abh-still-lightbox-close\" aria-label=\"Close\">&times;</button><img alt=\"\" />";
				box.addEventListener("click", function (e) {
					if (e.target === box || (e.target.classList && e.target.classList.contains("abh-still-lightbox-close"))) closeStill();
				});
				document.addEventListener("keydown", function (e) { if (e.key === "Escape") closeStill(); });
				document.body.appendChild(box);
			}
			box.querySelector("img").src = url;
			box.hidden = false;
		}
		function stillUrl(wrap, done) {
			var url = wrap && wrap.dataset ? wrap.dataset.full : "";
			if (url) { done(url); return; }
			var id = wrap ? parseInt(wrap.dataset.id, 10) : 0;
			if (!id || typeof wp === "undefined" || !wp.media || !wp.media.attachment) { done(""); return; }
			var att = wp.media.attachment(id);
			att.fetch().then(function () {
				var sizes = att.get("sizes") || {};
				var full = (sizes.large && sizes.large.url) || (sizes.medium_large && sizes.medium_large.url) || att.get("url") || "";
				wrap.dataset.full = full;
				done(full);
			});
		}

		function bindGallery(pickBtnId, clearBtnId, hiddenId, previewId, multiple) {
			var pickBtn = document.getElementById(pickBtnId);
			var clearBtn = clearBtnId ? document.getElementById(clearBtnId) : null;
			var hidden = document.getElementById(hiddenId);
			var preview = document.getElementById(previewId);
			if (!pickBtn || !hidden || !preview) return;

			function ids() {
				return hidden.value ? hidden.value.split(",").map(function (x) { return String(x || "").trim(); }).filter(Boolean) : [];
			}
			function deletedIds() {
				var el = document.getElementById("abh_tmdb_deleted_paths");
				return el && el.value ? el.value.split(",").map(function (x) { return String(x || "").trim(); }).filter(Boolean) : [];
			}
			function setDeletedIds(list) {
				var el = document.getElementById("abh_tmdb_deleted_paths");
				if (el) el.value = list.join(",");
			}
			function toggleDeleted(id, on) {
				id = String(id || "").trim();
				if (!id) return;
				var have = deletedIds();
				var i = have.indexOf(id);
				if (on && i === -1) have.push(id);
				if (!on && i !== -1) have.splice(i, 1);
				setDeletedIds(have);
			}
			function setIds(list) {
				hidden.value = list.join(",");
				if (typeof hidden.dispatchEvent === "function") {
					hidden.dispatchEvent(new Event("change"));
				}
				render();
			}
			function syncFromDom() {
				if (!multiple) return;
				var list = [];
				Array.prototype.forEach.call(preview.querySelectorAll(".abh-thumb"), function (el) {
					var id = el.dataset.id ? String(el.dataset.id).trim() : "";
					if (id) list.push(id);
				});
				hidden.value = list.join(",");
			}
			function dragAfter(x, y) {
				var best = { offset: -Infinity, element: null };
				Array.prototype.forEach.call(preview.querySelectorAll(".abh-thumb:not(.is-dragging)"), function (child) {
					var box = child.getBoundingClientRect();
					var offsetX = x - box.left - box.width / 2;
					var offsetY = y - box.top - box.height / 2;
					var offset = Math.abs(offsetY) > box.height / 2 ? offsetY : offsetX;
					if (offset < 0 && offset > best.offset) best = { offset: offset, element: child };
				});
				return best.element;
			}
			var dragged = false;
			function prepareThumb(wrap) {
				if (!multiple) return;
				wrap.draggable = false;
				wrap.classList.add("is-sortable");
				var img = wrap.querySelector("img");
				if (img) img.draggable = false;
				wrap.addEventListener("dragstart", function (e) {
					if (e.target.closest && e.target.closest("button,.abh-thumb-delete")) {
						e.preventDefault();
						return;
					}
					dragged = true;
					wrap.classList.add("is-dragging");
					if (e.dataTransfer) {
						e.dataTransfer.effectAllowed = "move";
						try { e.dataTransfer.setData("text/plain", wrap.dataset.id || ""); } catch (err) {}
					}
				});
				wrap.addEventListener("dragend", function () {
					wrap.classList.remove("is-dragging");
					syncFromDom();
					setTimeout(function () { dragged = false; }, 0);
				});
			}
			function mediaReady() {
				return typeof wp !== "undefined" && wp.media;
			}
			function render() {
				var list = ids();
				if (clearBtn) clearBtn.hidden = list.length === 0;
				if (!multiple && !mediaReady()) return;
				preview.innerHTML = "";
				list.forEach(function (id) {
					var wrap = document.createElement("div");
					wrap.className = "abh-thumb";
					wrap.dataset.id = String(id);
					var img = document.createElement("img");
					img.alt = "";
					img.draggable = false;
					wrap.appendChild(img);
					if (multiple) {
						var mark = document.createElement("label");
						mark.className = "abh-thumb-delete";
						var cb = document.createElement("input");
						cb.type = "checkbox";
						cb.value = String(id);
						cb.checked = deletedIds().indexOf(String(id)) !== -1;
						if (cb.checked) wrap.classList.add("is-delete");
						var sr = document.createElement("span");
						sr.className = "screen-reader-text";
						sr.textContent = "Mark for deletion";
						cb.addEventListener("change", function () {
							wrap.classList.toggle("is-delete", cb.checked);
							toggleDeleted(id, cb.checked);
						});
						mark.appendChild(cb);
						mark.appendChild(sr);
						wrap.appendChild(mark);
					} else {
						var rm = document.createElement("button");
						rm.type = "button";
						rm.className = "abh-thumb-remove";
						rm.setAttribute("aria-label", "Remove");
						rm.textContent = "×";
						rm.addEventListener("click", function () {
							setIds(ids().filter(function (x) { return x !== id; }));
						});
						wrap.appendChild(rm);
					}
					prepareThumb(wrap);
					preview.appendChild(wrap);
					if (String(id).indexOf("tmdb:") === 0) {
						var path = String(id).slice(5);
						img.src = "https://image.tmdb.org/t/p/w185" + path;
						wrap.dataset.full = "https://image.tmdb.org/t/p/w1280" + path;
						return;
					}
					if (wp.media && wp.media.attachment) {
						var att = wp.media.attachment(id);
						att.fetch().then(function () {
							var sizes = att.get("sizes") || {};
							img.src = (sizes.thumbnail && sizes.thumbnail.url) || att.get("url") || "";
							wrap.dataset.full = (sizes.large && sizes.large.url) || (sizes.medium_large && sizes.medium_large.url) || att.get("url") || "";
						});
					}
				});
			}

			var frame;
			function openFrame() {
				if (!mediaReady()) {
					window.alert("The media library is still loading. Wait a second and click Add photos again.");
					return;
				}
				if (frame) {
					frame.open();
					return;
				}
				frame = wp.media({
					title: multiple ? "Select photos" : "Select poster",
					button: { text: multiple ? "Add photos" : "Use poster" },
					multiple: !!multiple,
					library: { type: "image" }
				});
				frame.on("select", function () {
					var selection = frame.state().get("selection");
					if (multiple) {
						var next = ids();
						selection.each(function (att) {
							var id = String(att.get("id") || "");
							if (id && next.indexOf(id) === -1) next.push(id);
						});
						setIds(next);
					} else {
						var first = selection.first();
						setIds(first ? [String(first.get("id") || "")] : []);
					}
				});
				frame.open();
			}
			pickBtn.addEventListener("click", function (e) {
				e.preventDefault();
				e.stopPropagation();
				openFrame();
			});
			if (clearBtn) {
				clearBtn.addEventListener("click", function () { setIds([]); });
			}
			preview.addEventListener("click", function (e) {
				if (e.target.closest(".abh-thumb-delete")) {
					return;
				}
				if (e.target.closest(".abh-thumb-remove")) {
					e.preventDefault();
					var gone = e.target.closest(".abh-thumb");
					var id = gone && gone.dataset.id ? String(gone.dataset.id) : "";
					if (id) setIds(ids().filter(function (x) { return x !== id; }));
					return;
				}
				var wrap = e.target.closest(".abh-thumb");
				if (!wrap || dragged) return;
				e.preventDefault();
				stillUrl(wrap, openStill);
			});
			if (multiple) {
				Array.prototype.forEach.call(preview.querySelectorAll(".abh-thumb"), function (wrap) {
					prepareThumb(wrap);
					var cb = wrap.querySelector(".abh-thumb-delete input");
					if (!cb || cb.getAttribute("data-abh-bound")) return;
					cb.setAttribute("data-abh-bound", "1");
					cb.addEventListener("change", function () {
						wrap.classList.toggle("is-delete", cb.checked);
						toggleDeleted(wrap.dataset.id || cb.value, cb.checked);
					});
				});
				if (typeof window.abhBindThumbTouch === "function") {
					window.abhBindThumbTouch(preview, dragAfter, function () {
						syncFromDom();
						if (typeof hidden.dispatchEvent === "function") {
							hidden.dispatchEvent(new Event("change"));
						}
					}, function (on) { dragged = !!on; });
				}
				preview.addEventListener("dragover", function (e) {
					var dragging = preview.querySelector(".abh-thumb.is-dragging");
					if (!dragging) return;
					e.preventDefault();
					if (e.dataTransfer) e.dataTransfer.dropEffect = "move";
					var after = dragAfter(e.clientX, e.clientY);
					if (after) preview.insertBefore(dragging, after);
					else preview.appendChild(dragging);
				});
			}
			function waitAndRender(tries) {
				if (mediaReady()) {
					render();
					return;
				}
				if (tries >= 40) return;
				setTimeout(function () { waitAndRender(tries + 1); }, 50);
			}
			waitAndRender(0);
			return { setIds: setIds };
		}

		bindGallery("abh_pick_poster", "abh_clear_poster", "abh_poster_id", "abh_poster_preview", false);
		var writeupGallery = bindGallery("abh_pick_images", null, "abh_image_ids", "abh_gallery_preview", true);

		var photosBtn = document.getElementById("abh_tmdb_photos");
		var photosStatus = document.getElementById("abh_tmdb_photos_status");
		function setPhotosStatus(text) {
			if (photosStatus) photosStatus.textContent = text;
		}
		function currentPhotoIds() {
			var hidden = document.getElementById("abh_image_ids");
			if (!hidden || !hidden.value) return [];
			return hidden.value.split(",").map(function (x) { return String(x || "").trim(); }).filter(Boolean);
		}
		function syncPhotosButton() {
			if (!photosBtn) return;
			photosBtn.textContent = currentPhotoIds().length ? "Pull More TMDB Stills" : "Pull TMDB Stills";
		}
		syncPhotosButton();
		var photoIdsInput = document.getElementById("abh_image_ids");
		var galleryTimer = null;
		function persistWriteupGallery() {
			var movieId = movieIdInput ? movieIdInput.value : "";
			if (!movieId || !galleryNonce) return;
			clearTimeout(galleryTimer);
			galleryTimer = setTimeout(function () {
				var fd = new FormData();
				fd.append("action", "abh_sync_writeup_gallery");
				fd.append("nonce", galleryNonce);
				fd.append("movie_id", movieId);
				fd.append("image_ids", currentPhotoIds().join(","));
				fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" }).catch(function () {});
			}, 250);
		}
		if (photoIdsInput) {
			photoIdsInput.addEventListener("change", function () {
				syncPhotosButton();
				persistWriteupGallery();
			});
		}
		if (photosBtn && tmdbReady) {
			photosBtn.addEventListener("click", function () {
				var movieId = movieIdInput ? movieIdInput.value : "";
				var tmdbId = tmdbIdInput ? tmdbIdInput.value.trim() : "";
				if (!movieId && !tmdbId) {
					setPhotosStatus("Pick a movie before pulling stills.");
					if (queryInput) queryInput.focus();
					return;
				}
				var have = currentPhotoIds();
				photosBtn.disabled = true;
				setPhotosStatus(have.length ? "Pulling more TMDB stills…" : "Pulling TMDB stills…");
				var fd = new FormData();
				fd.append("action", "abh_tmdb_photos");
				fd.append("nonce", photosNonce);
				fd.append("movie_id", movieId);
				fd.append("tmdb_id", tmdbId);
				fd.append("image_ids", have.join(","));
				if (have.length) fd.append("more", "1");
				fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
					.then(function (r) { return r.json().then(function (json) { return { ok: r.ok, json: json }; }); })
					.then(function (res) {
						var json = res.json || {};
						if (!json.success) {
							setPhotosStatus(json.data && json.data.message ? json.data.message : "Could not pull TMDB stills.");
							return;
						}
						var ids = json.data && json.data.tokens ? json.data.tokens : (json.data && json.data.ids ? json.data.ids : []);
						ids = (ids || []).map(function (id) { return String(id || "").trim(); }).filter(Boolean);
						if (writeupGallery && writeupGallery.setIds) {
							writeupGallery.setIds(ids);
						} else {
							var hidden = document.getElementById("abh_image_ids");
							if (hidden) hidden.value = ids.join(",");
						}
						if (movieIdInput && json.data && json.data.movie_id) {
							movieIdInput.value = String(json.data.movie_id);
						}
						setPhotosStatus(json.data && json.data.message ? json.data.message : (ids.length + " TMDB stills. Edit or reorder before you schedule."));
						syncPhotosButton();
					})
					.catch(function () {
						setPhotosStatus("Could not pull TMDB stills. Try again.");
					})
					.then(function () {
						photosBtn.disabled = false;
					});
			});
		}

		var relatedQuery = document.getElementById("abh_claude_related_query");
		var relatedResults = document.getElementById("abh_claude_related_results");
		var relatedPicksEl = document.getElementById("abh_claude_related_picks");
		var relatedIdsInput = document.getElementById("abh_claude_related_ids");
		var relatedPicks = Array.isArray(savedRelated) ? savedRelated.slice(0, 3) : [];
		var relatedTimer = null;
		function syncRelatedIds() {
			if (!relatedIdsInput) return;
			relatedIdsInput.value = relatedPicks.map(function (row) { return String(row.id); }).join(",");
		}
		function renderRelatedPicks() {
			if (!relatedPicksEl) return;
			relatedPicksEl.innerHTML = "";
			relatedPicks.forEach(function (row) {
				var li = document.createElement("li");
				var label = document.createElement("span");
				label.textContent = row.title + (row.year ? " (" + row.year + ")" : "");
				var rm = document.createElement("button");
				rm.type = "button";
				rm.setAttribute("aria-label", "Remove " + (row.title || "related post"));
				rm.textContent = "×";
				rm.addEventListener("click", function () {
					relatedPicks = relatedPicks.filter(function (item) { return String(item.id) !== String(row.id); });
					syncRelatedIds();
					renderRelatedPicks();
				});
				li.appendChild(label);
				li.appendChild(rm);
				relatedPicksEl.appendChild(li);
			});
			syncRelatedIds();
		}
		function addRelatedPick(row) {
			if (!row || !row.id) return;
			if (relatedPicks.some(function (item) { return String(item.id) === String(row.id); })) return;
			if (relatedPicks.length >= 3) {
				setDraftStatus("Three related posts is the limit.");
				return;
			}
			relatedPicks.push({ id: row.id, title: row.title || "", year: row.year || "" });
			renderRelatedPicks();
			if (relatedQuery) relatedQuery.value = "";
			if (relatedResults) {
				relatedResults.hidden = true;
				relatedResults.style.display = "none";
				relatedResults.innerHTML = "";
			}
		}
		renderRelatedPicks();
		if (relatedQuery && relatedResults && claudeReady) {
			relatedQuery.addEventListener("input", function () {
				clearTimeout(relatedTimer);
				var q = relatedQuery.value.trim();
				if (q.length < 2) {
					relatedResults.hidden = true;
					relatedResults.style.display = "none";
					relatedResults.innerHTML = "";
					return;
				}
				relatedTimer = setTimeout(function () {
					var fd = new FormData();
					fd.append("action", "abh_claude_related");
					fd.append("nonce", relatedNonce);
					fd.append("query", q);
					fd.append("movie_id", movieIdInput ? movieIdInput.value : "");
					fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
						.then(function (r) { return r.json(); })
						.then(function (json) {
							var movies = json && json.success && json.data && Array.isArray(json.data.movies) ? json.data.movies : [];
							relatedResults.innerHTML = "";
							if (!movies.length) {
								relatedResults.hidden = true;
								relatedResults.style.display = "none";
								return;
							}
							movies.forEach(function (row) {
								var li = document.createElement("li");
								var btn = document.createElement("button");
								btn.type = "button";
								btn.textContent = (row.title || "") + (row.year ? " (" + row.year + ")" : "");
								btn.addEventListener("click", function () { addRelatedPick(row); });
								li.appendChild(btn);
								relatedResults.appendChild(li);
							});
							relatedResults.hidden = false;
							relatedResults.style.display = "block";
						})
						.catch(function () {
							relatedResults.hidden = true;
						});
				}, 280);
			});
		}

		var draftBtn = document.getElementById("abh_claude_draft");
		var writeupEl = document.getElementById("abh_writeup");
		var draftStatus = document.getElementById("abh_claude_status");
		function setDraftStatus(text) {
			if (!draftStatus) return;
			draftStatus.textContent = text;
		}
		var borrowBox = document.getElementById("abh_claude_borrowings");
		function renderBorrowings(rows) {
			if (!borrowBox) return;
			borrowBox.textContent = "";
			rows = Array.isArray(rows) ? rows : [];
			if (!rows.length) {
				borrowBox.hidden = true;
				return;
			}
			var head = document.createElement("p");
			var strong = document.createElement("strong");
			strong.textContent = rows.length === 1
				? "This draft repeats a passage from prose it was meant to leave alone."
				: "This draft repeats " + rows.length + " passages from prose it was meant to leave alone.";
			head.appendChild(strong);
			head.appendChild(document.createTextNode(" Rewrite them in your own words before you publish."));
			borrowBox.appendChild(head);
			var list = document.createElement("ul");
			rows.forEach(function (row) {
				var li = document.createElement("li");
				if (row && row.source) {
					var source = document.createElement("span");
					source.className = "abh-plot-borrowed-src";
					source.textContent = row.source;
					li.appendChild(source);
					li.appendChild(document.createTextNode(" "));
				}
				var quote = document.createElement("q");
				quote.textContent = row && row.text ? row.text : "";
				li.appendChild(quote);
				li.appendChild(document.createTextNode(" "));
				var count = document.createElement("span");
				count.className = "description";
				count.textContent = (row && row.words ? row.words : 0) + " words";
				li.appendChild(count);
				list.appendChild(li);
			});
			borrowBox.appendChild(list);
			borrowBox.hidden = false;
		}
		// One drafting body for every control that asks for a draft: the button
		// above the box, the Re-draft button under a report, and the Draft With
		// Fact Check round. They read the same fields off the same page, so a
		// field added for one of them cannot go missing from another.
		function draftFields() {
			var mode = "tmdb";
			var checked = form.querySelector(".abh-compose-modes input:checked");
			if (checked) mode = checked.value;
			var titleEl = document.getElementById("abh_title");
			var yearEl = document.getElementById("abh_year");
			var directorEl = document.getElementById("abh_director");
			var overviewEl = document.getElementById("abh_overview");
			var angleEl = document.getElementById("abh_claude_angle");
			var promptEl = document.getElementById("abh_claude_physical_prompt");
			var fd = new FormData();
			fd.append("action", "abh_claude_draft");
			fd.append("nonce", claudeNonce);
			fd.append("mode", mode);
			fd.append("movie_id", movieIdInput ? movieIdInput.value : "");
			fd.append("tmdb_id", tmdbIdInput ? tmdbIdInput.value.trim() : "");
			fd.append("title", titleEl ? titleEl.value : "");
			fd.append("year", yearEl ? yearEl.value : "");
			fd.append("director", directorEl ? directorEl.value : "");
			fd.append("overview", overviewEl ? overviewEl.value : "");
			fd.append("angle", angleEl ? angleEl.value : "");
			fd.append("related_ids", relatedIdsInput ? relatedIdsInput.value : "");
			fd.append("prompt", promptEl ? promptEl.value : "");
			return fd;
		}
		// A re-draft is that same body with the findings folded in: the lines the
		// check flagged, in the shape the draft is told to read them in, and the
		// writeup they were raised against, sent the way the check sends the
		// draft it judges, so the re-draft takes the flagged claims out of this
		// text rather than drafting the film over again. The hook stayed behind
		// on the way in, so nothing here can shape a draft by a suggestion
		// nobody chose.
		function redraftFields(notes, correct) {
			var fd = draftFields();
			fd.append("notes", notes.join("\n"));
			fd.append("writeup", correct);
			return fd;
		}
		// The checks both drafting paths make before a cent is spent: something
		// to draft from, unsaved plot beats called out because the draft reads
		// the beats saved on the film rather than that box, and — when the box
		// already holds a writeup — the confirm that names what is about to be
		// replaced. Returns true when the round may go.
		function draftReady(replacing) {
			var mode = "tmdb";
			var checked = form.querySelector(".abh-compose-modes input:checked");
			if (checked) mode = checked.value;
			var movieId = movieIdInput ? movieIdInput.value : "";
			var tmdbId = tmdbIdInput ? tmdbIdInput.value.trim() : "";
			var titleEl = document.getElementById("abh_title");
			var title = titleEl ? titleEl.value.trim() : "";
			if (mode === "manual") {
				if (!title && !movieId) {
					setDraftStatus("Enter a title before drafting.");
					if (titleEl) titleEl.focus();
					return false;
				}
			} else if (!movieId && !tmdbId) {
				setDraftStatus("Pick a movie before drafting.");
				if (queryInput) queryInput.focus();
				return false;
			}
			// The draft reads the beats saved on the film, not what is in the
			// Plot facts box, so unsaved edits in there would be silently
			// ignored. Say so rather than let it happen quietly.
			var plotBox = document.getElementById("abh_fact_cf_plot");
			if (plotBox && plotBox.value.trim() && plotBox.value.trim() !== String(plotBox.getAttribute("data-saved") || "").trim()) {
				if (!window.confirm("The Plot facts box has changes that were not saved. The draft uses the beats saved on the film, not what is in that box. Continue anyway?")) {
					return false;
				}
			}
			if (replacing && writeupEl.value.trim() && !window.confirm(replacing)) {
				return false;
			}
			return true;
		}
		// The drafting handler answers with a writeup, the stills it picked and
		// any disc editions it found, and the apply is the same whether the call
		// was a first draft or a re-draft. What it put in the page is returned,
		// so a caller that reports on it does not have to read the reply again.
		function draftApply(json) {
			writeupEl.value = (json.data && json.data.writeup) ? json.data.writeup : "";
			writeupEl.dispatchEvent(new Event("input", { bubbles: true }));
			var ids = json.data && json.data.tokens ? json.data.tokens : (json.data && json.data.ids ? json.data.ids : []);
			ids = (ids || []).map(function (id) { return String(id || "").trim(); }).filter(Boolean);
			if (ids.length && writeupGallery && writeupGallery.setIds && !currentPhotoIds().length) {
				writeupGallery.setIds(ids);
				syncPhotosButton();
			}
			var editions = json.data && json.data.editions ? json.data.editions : [];
			var editor = window.abhEditionEditor;
			if (editions.length && editor && editor.merge && !editor.hasValues()) {
				editor.merge(editions);
			}
			if (movieIdInput && json.data && json.data.movie_id) {
				movieIdInput.value = String(json.data.movie_id);
			}
			return { ids: ids, editions: editions };
		}
		// One place for the call itself, so every caller fails the same way and
		// reports the handler's own sentence rather than a guess of its own.
		function draftSend(fd) {
			return fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
				.then(function (r) { return r.json().then(function (json) { return { ok: r.ok, json: json }; }); })
				.then(function (res) {
					var json = res.json || {};
					if (!json.success) {
						var said = new Error((json.data && json.data.message) ? json.data.message : "Draft failed.");
						said.said = true;
						throw said;
					}
					return json;
				});
		}
		if (draftBtn && writeupEl && claudeReady) {
			draftBtn.addEventListener("click", function () {
				if (!draftReady("Replace the writeup with a new Claude draft?")) {
					return;
				}
				draftBtn.disabled = true;
				// One paid call at a time out of this panel: the round asks for
				// the same box and the same key, so it waits its turn.
				if (chainBtn) chainBtn.disabled = true;
				setDraftStatus("Drafting…");
				renderBorrowings([]);
				draftSend(draftFields())
					.then(function (json) {
						var applied = draftApply(json);
						var n = json.data && json.data.examples ? json.data.examples : 0;
						var photos = applied.ids.length ? " " + applied.ids.length + " TMDB still" + (applied.ids.length === 1 ? "" : "s") + " are in the gallery." : "";
						var discs = applied.editions.length ? " " + applied.editions.length + " disc edition" + (applied.editions.length === 1 ? "" : "s") + " are in Physical media." : "";
						var plotNote = json.data && json.data.plot_note ? " Plot facts were not distilled: " + json.data.plot_note : "";
						setDraftStatus((n
							? "The writeup is in the box, modeled on " + n + " published writeup" + (n === 1 ? "" : "s") + "." + photos + discs + " Viewing options were left as they are. Edit before you publish."
							: "The writeup is in the box." + photos + discs + " Viewing options were left as they are. Edit before you publish.") + plotNote);
						renderBorrowings(json.data && json.data.borrowings ? json.data.borrowings : []);
					})
					.catch(function (err) {
						setDraftStatus(err && err.said ? err.message : "Draft failed. Try again.");
					})
					.then(function () {
						draftBtn.disabled = false;
						if (chainBtn) chainBtn.disabled = false;
					});
			});
		}

		// The fact check reads the box and writes to its own panel. It never
		// touches the writeup, so there is no confirm and no save.
		var factCheckBtn = document.getElementById("abh_fact_check");
		var factCheckBox = document.getElementById("abh_fact_check_box");
		var factCheckReport = document.getElementById("abh_fact_check_report");
		var factCheckMeta = document.getElementById("abh_fact_check_meta");
		// The line a finished check leaves behind, under the writeup box.
		var factCheckRecord = document.getElementById("abh_fact_check_record");
		// The pages that check read, under the line.
		var factCheckSources = document.getElementById("abh_fact_check_sources");
		var factCheckWait = document.getElementById("abh_fact_check_wait");
		var factCheckClock = document.getElementById("abh_fact_check_clock");
		var factCheckTicks = 0;
		var factCheckTimer = 0;
		var factCheckRunning = false;
		// The findings a report carries, which is what the Re-draft button
		// hands back to the draft. Empty means no report, a clean report, or a
		// report that only turned up a hook, and the button stays away.
		var factCheckFindings = [];
		var factCheckRedo = document.getElementById("abh_fact_check_redo");
		// The reply is one blocking request, so there is no percentage to show:
		// the server learns nothing until the provider answers. The bar sweeps
		// to say the check is alive, and the clock says how long it has been
		// against the two minutes the door waits before it gives up.
		function factCheckElapsed(seconds) {
			var minutes = Math.floor(seconds / 60);
			var rest = seconds % 60;
			return minutes + ":" + (rest < 10 ? "0" : "") + rest;
		}
		function factCheckStart() {
			factCheckRunning = true;
			if (!factCheckWait || !factCheckClock) return;
			factCheckTicks = 0;
			factCheckClock.textContent = "0:00";
			factCheckWait.hidden = false;
			factCheckTimer = window.setInterval(function () {
				factCheckTicks++;
				if (factCheckTicks === 90) {
					factCheckClock.textContent = "1:30, still searching";
					return;
				}
				factCheckClock.textContent = factCheckElapsed(factCheckTicks);
			}, 1000);
		}
		function factCheckStop() {
			factCheckRunning = false;
			if (factCheckTimer) {
				window.clearInterval(factCheckTimer);
				factCheckTimer = 0;
			}
			if (factCheckWait) factCheckWait.hidden = true;
		}
		// The wait and the answer land under the box the editor is typing in,
		// which on a laptop is a screen below the button that asked for them.
		// Bring the panel up when it is not already readable, and leave a page
		// someone is reading alone.
		function factCheckInView() {
			if (!factCheckBox || factCheckBox.hidden) return;
			var rect = factCheckBox.getBoundingClientRect();
			var adminBar = document.getElementById("wpadminbar");
			var lead = adminBar ? adminBar.offsetHeight : 0;
			if (rect.top >= lead && rect.bottom <= window.innerHeight) return;
			var still = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
			window.scrollTo({
				top: Math.max(0, rect.top + (window.pageYOffset || 0) - lead - 12),
				behavior: still ? "auto" : "smooth"
			});
		}
		function factCheckTook(seconds) {
			return seconds < 60 ? seconds + (seconds === 1 ? " second" : " seconds") : factCheckElapsed(seconds);
		}
		function setFactCheck(state, text) {
			if (!factCheckBox) return;
			factCheckBox.hidden = false;
			factCheckBox.classList.remove("is-clean", "is-error");
			if (state) factCheckBox.classList.add(state);
			if (factCheckReport) factCheckReport.textContent = text || "";
			factCheckInView();
		}
		// The findings in a report, read out of the shape the check is held to:
		// a line that starts with a hyphen and carries the separator, which is
		// what makes it a finding rather than a note about the writing. The
		// hook is left behind on purpose. It names a fact worth building a
		// writeup around, which is the Angle box's job, and a draft handed one
		// as a correction would be shaped by a suggestion nobody chose. The
		// server reads the report back the same way, in
		// abh_claude_report_findings(), and only its reading is sent.
		function reportFindings(text) {
			return String(text || "").split(/\r\n|\r|\n/).map(function (line) { return line.trim(); })
				.filter(function (line) {
					return /^[-*\u2022]\s*\S/.test(line)
						&& line.indexOf(" - ") > -1
						&& !/^[-*\u2022]\s*hook\b/i.test(line);
				});
		}
		// The check is judged against the film's own synopsis and tagline, so an
		// answer that comes back in TMDB's words is the one line an editor must
		// not copy into the post. The server counts the matching passages and
		// they are shown here, under the report, the way a draft's are shown
		// under its box.
		var factCheckBorrowed = document.getElementById("abh_fact_check_borrowed");
		function renderReportBorrowings(rows) {
			if (!factCheckBorrowed) return;
			factCheckBorrowed.textContent = "";
			rows = Array.isArray(rows) ? rows : [];
			if (!rows.length) {
				factCheckBorrowed.hidden = true;
				return;
			}
			var head = document.createElement("p");
			var strong = document.createElement("strong");
			strong.textContent = rows.length === 1
				? "This report repeats a passage from the film's own synopsis or tagline."
				: "This report repeats " + rows.length + " passages from the film's own synopsis or tagline.";
			head.appendChild(strong);
			head.appendChild(document.createTextNode(" Do not paste that wording into the post."));
			factCheckBorrowed.appendChild(head);
			var list = document.createElement("ul");
			rows.forEach(function (row) {
				var li = document.createElement("li");
				if (row && row.source) {
					var source = document.createElement("span");
					source.className = "abh-report-borrowed-src";
					source.textContent = row.source;
					li.appendChild(source);
					li.appendChild(document.createTextNode(" "));
				}
				var quote = document.createElement("q");
				quote.textContent = row && row.text ? row.text : "";
				li.appendChild(quote);
				li.appendChild(document.createTextNode(" "));
				var count = document.createElement("span");
				count.className = "description";
				count.textContent = (row && row.words ? row.words : 0) + " words";
				li.appendChild(count);
				list.appendChild(li);
			});
			factCheckBorrowed.appendChild(list);
			factCheckBorrowed.hidden = false;
		}
		// One checking body for both controls that ask for a check: the button
		// beside the box and the Draft With Fact Check round. The round checks
		// the draft it just put in the box, so its check has to be the check the
		// button runs, down to the facts it carries with the text.
		function checkFields(text) {
			var mode = "tmdb";
			var checked = form.querySelector(".abh-compose-modes input:checked");
			if (checked) mode = checked.value;
			var titleEl = document.getElementById("abh_title");
			var yearEl = document.getElementById("abh_year");
			var directorEl = document.getElementById("abh_director");
			var overviewEl = document.getElementById("abh_overview");
			var fd = new FormData();
			fd.append("action", "abh_claude_fact_check");
			fd.append("nonce", claudeNonce);
			fd.append("mode", mode);
			fd.append("movie_id", movieIdInput ? movieIdInput.value : "");
			fd.append("tmdb_id", tmdbIdInput ? tmdbIdInput.value.trim() : "");
			fd.append("title", titleEl ? titleEl.value : "");
			fd.append("year", yearEl ? yearEl.value : "");
			fd.append("director", directorEl ? directorEl.value : "");
			fd.append("overview", overviewEl ? overviewEl.value : "");
			fd.append("writeup", text);
			return fd;
		}
		// The call itself, so the round fails the way the button fails and
		// reports the handler's own sentence rather than a guess of its own.
		function checkSend(fd) {
			return fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
				.then(function (r) { return r.json().then(function (json) { return { json: json }; }); })
				.then(function (res) {
					var json = res.json || {};
					if (!json.success) {
						var said = new Error((json.data && json.data.message) ? json.data.message : "The fact check failed.");
						said.said = true;
						throw said;
					}
					return json;
				});
		}
		// The answer as the panel shows it, and the findings it leaves for the
		// Re-draft button. The findings are returned so a caller that runs the
		// check as one step of a round can see whether there is anything to
		// re-draft by.
		function checkReport(json) {
			var report = (json.data && json.data.report) ? json.data.report : "";
			var provider = (json.data && json.data.provider) ? json.data.provider : factCheckProvider;
			if (/^no factual problems found\.?(\s*\n+\s*hook:[\s\S]*)?$/i.test(report.trim())) {
				setFactCheck("is-clean", report.trim());
			} else {
				setFactCheck("", report);
			}
			renderReportBorrowings(json.data && json.data.borrowings ? json.data.borrowings : []);
			// Only a report with a finding in it has anything to hand back to
			// the draft, so that is when the button appears. A clean answer
			// leaves it away.
			factCheckFindings = reportFindings(report);
			if (factCheckRedo) factCheckRedo.hidden = !factCheckFindings.length;
			var seconds = (json.data && json.data.seconds) ? Number(json.data.seconds) : 0;
			if (factCheckMeta) {
				factCheckMeta.textContent = "Checked against the web with " + provider
					+ (seconds > 0 ? " in " + factCheckTook(seconds) : "")
					+ ". Claims that are wrong or that the search could not confirm are listed, with a hook under them when the facts turned one up. Nothing here edits the writeup.";
			}
			// The check left a record on the film, and the door sends it back
			// ready to show, so neither panel has to build the line. Empty means
			// there was no film to hang one on — a title typed by hand — and the
			// line stays away rather than saying nothing was checked.
			if (factCheckRecord) {
				var checked = (json.data && json.data.checked) ? json.data.checked : "";
				factCheckRecord.textContent = checked;
				factCheckRecord.hidden = !checked;
			}
			// The pages the check read travel back laid out by the door, so the
			// receipt under the line is right the moment the answer lands. An
			// empty string means no receipt on file, and the box stays away
			// rather than heading an empty list.
			if (factCheckSources) {
				var checkedSources = (json.data && json.data.sources_html) ? json.data.sources_html : "";
				factCheckSources.innerHTML = checkedSources;
				factCheckSources.hidden = !checkedSources;
			}
			return factCheckFindings;
		}
		if (factCheckBtn && writeupEl && factCheckReady) {
			// The report lives in this page and nowhere else, so a reload or a
			// navigation mid-check throws a paid-for answer away. Say so.
			window.addEventListener("beforeunload", function (e) {
				if (!factCheckRunning) return;
				e.preventDefault();
				e.returnValue = "";
			});
			factCheckBtn.addEventListener("click", function () {
				var text = writeupEl.value.trim();
				if (!text) {
					setFactCheck("is-error", "Draft or paste a writeup first, then check it.");
					writeupEl.focus();
					return;
				}
				factCheckBtn.disabled = true;
				// One paid check at a time out of this panel, the way the button
				// has always held itself, and the round waits its turn with it.
				if (chainBtn) chainBtn.disabled = true;
				setFactCheck("", "Checking the draft against the web with " + factCheckProvider + ". Usually under a minute.");
				renderReportBorrowings([]);
				// A report is about to be replaced, so the findings the last
				// one offered, and the button that hands them back, go with it
				// rather than sitting over a check that is still out.
				factCheckFindings = [];
				if (factCheckRedo) factCheckRedo.hidden = true;
				factCheckStart();
				checkSend(checkFields(text))
					.then(function (json) {
						checkReport(json);
					})
					.catch(function (err) {
						setFactCheck("is-error", (err && err.said && err.message) ? err.message : "The fact check failed. Try again.");
					})
					.then(function () {
						factCheckStop();
						factCheckBtn.disabled = false;
						if (chainBtn) chainBtn.disabled = false;
					});
			});
			// The one control in this panel that rewrites the writeup: the
			// findings go back to the draft, the same call Draft With Claude
			// makes, with the same confirm, because it replaces the same box.
			// The check itself still writes nothing, and the line under the
			// report that says so stays true.
			if (factCheckRedo && claudeReady) {
				factCheckRedo.addEventListener("click", function () {
					if (!factCheckFindings.length) return;
					if (!draftReady("Replace the writeup with a re-draft written against these findings?")) {
						return;
					}
					factCheckRedo.disabled = true;
					setFactCheck("", "Re-drafting with " + factCheckFindings.length + (factCheckFindings.length === 1 ? " finding" : " findings") + "…");
					renderBorrowings([]);
					draftSend(redraftFields(factCheckFindings, writeupEl.value.trim()))
						.then(function (json) {
							draftApply(json);
							renderBorrowings(json.data && json.data.borrowings ? json.data.borrowings : []);
							setDraftStatus("The re-draft is in the box, written against the findings. Edit before you publish.");
							// The report judged the writeup that just went away,
							// so it cannot stand over this one. Say that rather
							// than leave an editor reading it as current, and
							// take the findings with it.
							setFactCheck("", "A new draft is in the box. That report was about the last one. Run the check again to judge this one.");
							factCheckFindings = [];
							factCheckRedo.hidden = true;
						})
						.catch(function (err) {
							setFactCheck("is-error", (err && err.said && err.message) ? err.message : "The re-draft failed. Try again.");
						})
						.then(function () {
							factCheckRedo.disabled = false;
						});
				});
			}
			// Draft With Fact Check: the round an editor otherwise makes by
			// hand with the three buttons around this box — a first draft, the
			// check on that draft, then the re-draft from what the check flags
			// — sent as the three requests those buttons send, in order. Each
			// step is the call its own button makes, so the round cannot cost
			// more than the buttons do, and the panel that reports them is the
			// panel they report to. A check that flags nothing ends the round
			// with the draft in the box: a re-draft with no finding in hand is
			// a second roll at a first draft.
			var chainBtn = document.getElementById("abh_draft_check");
			if (chainBtn && draftBtn && claudeReady) {
				chainBtn.addEventListener("click", function () {
					if (!draftReady("Replace the writeup with a new Claude draft?")) {
						return;
					}
					// Which step the round is on, so a failure names the step
					// that failed rather than the step that came after it.
					var step = "draft";
					chainBtn.disabled = true;
					draftBtn.disabled = true;
					factCheckBtn.disabled = true;
					if (factCheckRedo) factCheckRedo.disabled = true;
					renderBorrowings([]);
					setDraftStatus("Drafting…");
					draftSend(draftFields())
						.then(function (json) {
							draftApply(json);
							var draft = writeupEl.value.trim();
							// The check refuses an empty box and spends
							// nothing on it, but the round would then read as
							// a check with no report. Stop here instead and
							// say which step came back empty.
							if (!draft) {
								var empty = new Error("The draft came back empty, so there was nothing to check.");
								empty.own = true;
								throw empty;
							}
							step = "check";
							setDraftStatus("The draft is in the box. Checking it against the web…");
							setFactCheck("", "Checking the draft against the web with " + factCheckProvider + ". Usually under a minute.");
							renderReportBorrowings([]);
							factCheckFindings = [];
							if (factCheckRedo) factCheckRedo.hidden = true;
							factCheckStart();
							return checkSend(checkFields(draft));
						})
						.then(function (json) {
							var findings = checkReport(json);
							if (!findings.length) {
								setDraftStatus("The draft is in the box and the check flagged nothing to correct. Nothing was re-drafted.");
								return null;
							}
							step = "redraft";
							setDraftStatus("The check flagged " + findings.length + (findings.length === 1 ? " claim" : " claims") + ". Re-drafting…");
							renderBorrowings([]);
							return draftSend(redraftFields(findings, writeupEl.value.trim()));
						})
						.then(function (json) {
							if (!json) return;
							draftApply(json);
							renderBorrowings(json.data && json.data.borrowings ? json.data.borrowings : []);
							setDraftStatus("The re-draft is in the box, written against the findings. Edit before you publish.");
							// The report judged the draft that just went away,
							// so it goes the way the Re-draft button sends it.
							setFactCheck("", "A new draft is in the box. That report was about the last one. Run the check again to judge this one.");
							factCheckFindings = [];
							if (factCheckRedo) factCheckRedo.hidden = true;
						})
						.catch(function (err) {
							// A step that stopped itself, and a handler that
							// refused, both say why; a call that never landed
							// says nothing an editor can use, so the step names
							// itself instead.
							var said = (err && (err.said || err.own) && err.message) ? err.message : "";
							if (step === "draft") {
								setDraftStatus(said || "Draft failed. Try again.");
								return;
							}
							// The draft in the box is the one the step before
							// the failure left, and the panel says which draft
							// that is rather than let an editor guess.
							var failed = said || (step === "redraft" ? "The re-draft failed. Try again." : "The fact check failed. Try again.");
							setFactCheck("is-error", failed + (step === "redraft"
								? " The draft that was checked is in the box."
								: " The draft in the box has not been checked."));
						})
						.then(function () {
							factCheckStop();
							chainBtn.disabled = false;
							draftBtn.disabled = false;
							factCheckBtn.disabled = false;
							if (factCheckRedo) factCheckRedo.disabled = false;
						});
				});
			}
		}

		var physicalBtns = Array.prototype.slice.call(document.querySelectorAll(".abh-physical-search"));
		var physicalWasDisabled = physicalBtns.map(function (b) { return b.disabled; });
		physicalBtns.forEach(function (physicalBtn) {
			physicalBtn.addEventListener("click", function () {
				var mode = "tmdb";
				var checked = form.querySelector(".abh-compose-modes input:checked");
				if (checked) mode = checked.value;
				var movieId = movieIdInput ? movieIdInput.value : "";
				var tmdbId = tmdbIdInput ? tmdbIdInput.value.trim() : "";
				var titleEl = document.getElementById("abh_title");
				var yearEl = document.getElementById("abh_year");
				var directorEl = document.getElementById("abh_director");
				var overviewEl = document.getElementById("abh_overview");
				var title = titleEl ? titleEl.value.trim() : "";
				if (mode === "manual") {
					if (!title && !movieId) {
						setDraftStatus("Enter a title before searching.");
						if (titleEl) titleEl.focus();
						return;
					}
				} else if (!movieId && !tmdbId) {
					setDraftStatus("Pick a movie before searching.");
					if (queryInput) queryInput.focus();
					return;
				}
				var editor = window.abhEditionEditor;
				physicalBtns.forEach(function (b) { b.disabled = true; });
				var physicalStatus = document.getElementById("abh_physical_status");
				function setPhysicalStatus(text) {
					if (physicalStatus) physicalStatus.textContent = text;
				}
				setPhysicalStatus("Searching…");
				var fd = new FormData();
				fd.append("action", "abh_claude_physical");
				fd.append("source", physicalBtn.getAttribute("data-source") || "all");
				fd.append("nonce", claudeNonce);
				fd.append("mode", mode);
				fd.append("movie_id", movieId);
				fd.append("tmdb_id", tmdbId);
				fd.append("title", title);
				fd.append("year", yearEl ? yearEl.value : "");
				fd.append("director", directorEl ? directorEl.value : "");
				fd.append("overview", overviewEl ? overviewEl.value : "");
				var promptEl = document.getElementById("abh_claude_physical_prompt");
				fd.append("prompt", promptEl ? promptEl.value : "");
				fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
					.then(function (r) { return r.json().then(function (json) { return { ok: r.ok, json: json }; }); })
					.then(function (res) {
						var json = res.json || {};
						if (!json.success) {
							setPhysicalStatus(json.data && json.data.message ? json.data.message : "The disc search failed.");
							return;
						}
						var editions = json.data && json.data.editions ? json.data.editions : [];
						if (!editions.length) {
							setPhysicalStatus("No disc editions found. Existing fields were left as they are.");
							return;
						}
						var stats = editor ? editor.merge(editions) : null;
						if (editor && editor.showSources) editor.showSources(json.data.sources, json.data.sources_label);
						setPhysicalStatus(editor && editor.describe ? editor.describe(stats) + " Save to store any new or restored ones." : ("Found " + editions.length + " disc edition" + (editions.length === 1 ? "" : "s") + ". Existing editions were kept. Save to store any new ones."));
					})
					.catch(function () {
						setPhysicalStatus("The disc search failed. Try again.");
					})
					.then(function () {
						physicalBtns.forEach(function (b, i) { b.disabled = physicalWasDisabled[i]; });
					});
			});
		});

		var suggestBtn = document.getElementById("abh_claude_suggest");
		var suggestStatus = document.getElementById("abh_suggest_status");
		var suggestList = document.getElementById("abh_suggest_results");
		var steerLeans = document.querySelectorAll(".abh-steer-leans label");
		steerLeans.forEach(function (lab) {
			lab.addEventListener("click", function () {
				steerLeans.forEach(function (other) { other.classList.remove("is-active"); });
				lab.classList.add("is-active");
			});
		});
		function suggestSteer() {
			var checked = document.querySelector("input[name=abh_suggest_lean]:checked");
			var genre = document.getElementById("abh_suggest_genre");
			return {
				lean: checked ? checked.value : "open",
				genre: genre ? genre.value : ""
			};
		}
		function setSuggestStatus(text) {
			if (suggestStatus) suggestStatus.textContent = text;
		}
		function renderSuggestions(films) {
			if (!suggestList) return;
			suggestList.innerHTML = "";
			films.forEach(function (film) {
				var li = document.createElement("li");
				var btn = document.createElement("button");
				btn.type = "button";
				var img = film.poster
					? '<img src="' + escapeHtml(film.poster) + '" alt="" />'
					: '<span style="width:36px;height:54px;background:#ddd;display:inline-block;border-radius:3px;flex:0 0 auto"></span>';
				btn.innerHTML = img + '<span><strong>' + escapeHtml(film.title || "") + '</strong>'
					+ (film.year ? ' (' + escapeHtml(String(film.year)) + ')' : '')
					+ (film.why ? '<span class="abh-suggest-why">' + escapeHtml(film.why) + '</span>' : '')
					+ '</span>';
				btn.addEventListener("click", function () {
					setMode("tmdb");
					pickResult({ id: film.id, title: film.title, year: film.year });
					setSuggestStatus("Selected " + (film.title || "that film") + ". These suggestions stay until you ask for a new set.");
				});
				li.appendChild(btn);
				suggestList.appendChild(li);
			});
			if (films.length) {
				suggestList.hidden = false;
				suggestList.style.display = "block";
			}
		}
		if (Array.isArray(savedSuggestions) && savedSuggestions.length) {
			renderSuggestions(savedSuggestions);
		}
		if (suggestBtn && suggestList && claudeReady) {
			suggestBtn.addEventListener("click", function () {
				suggestBtn.disabled = true;
				setSuggestStatus("Looking through past posts…");
				var fd = new FormData();
				var steer = suggestSteer();
				fd.append("action", "abh_claude_suggest");
				fd.append("nonce", suggestNonce);
				fd.append("lean", steer.lean);
				fd.append("genre", steer.genre);
				fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
					.then(function (r) { return r.json(); })
					.then(function (json) {
						if (!json || !json.success || !json.data || !json.data.films) {
							var msg = json && json.data && json.data.message ? json.data.message : "No suggestions.";
							setSuggestStatus(msg);
							return;
						}
						var films = json.data.films;
						savedSuggestions = films;
						renderSuggestions(films);
						setSuggestStatus(films.length + " film" + (films.length === 1 ? "" : "s") + " on this list. Click one to start a writeup. They stay until you ask for a new set, and a deleted movie comes back.");
					})
					.catch(function () {
						setSuggestStatus(Array.isArray(savedSuggestions) && savedSuggestions.length
							? "Suggestions failed. The previous list is still here."
							: "Suggestions failed. Try again.");
					})
					.then(function () {
						suggestBtn.disabled = false;
					});
			});
		}

		var weekBtn = document.getElementById("abh_agent_week");
		var oneBtn = document.getElementById("abh_agent_one");
		var agentStatus = document.getElementById("abh_agent_status");
		var agentLog = document.getElementById("abh_agent_log");
		function setAgentStatus(text) {
			if (agentStatus) agentStatus.textContent = text;
		}
		function agentPost(action, extra) {
			var fd = new FormData();
			var steer = suggestSteer();
			fd.append("action", action);
			fd.append("_ajax_nonce", agentNonce);
			fd.append("lean", steer.lean);
			fd.append("genre", steer.genre);
			if (extra) {
				Object.keys(extra).forEach(function (key) {
					var value = extra[key];
					if (Array.isArray(value)) {
						value.forEach(function (item) { fd.append(key + "[]", item); });
					} else {
						fd.append(key, value);
					}
				});
			}
			return fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
				.then(function (r) { return r.json().then(function (json) { return { ok: r.ok, json: json }; }); });
		}
		function logFilm(film, when, parent) {
			var root = parent || agentLog;
			if (!root || !film) return;
			var li = document.createElement("li");
			var label = (film.title || "Draft") + (film.year ? " (" + film.year + ")" : "");
			if (film.url) {
				var a = document.createElement("a");
				a.href = film.url;
				a.textContent = label;
				li.appendChild(a);
			} else {
				li.textContent = label;
			}
			if (film.words) li.appendChild(document.createTextNode(" · " + film.words + " words"));
			if (when || film.when) li.appendChild(document.createTextNode(" · " + (when || film.when)));
			root.appendChild(li);
		}
		function setAgentBusy(on) {
			if (weekBtn) weekBtn.disabled = on;
			if (oneBtn) oneBtn.disabled = on;
		}
		function runAgent(count, mode) {
			var ids = [];
			var i = 0;
			var lastFilm = null;
			function openDraft(film) {
				if (mode !== "one" || !film || !film.url) return false;
				setAgentStatus("Opening the writeup…");
				var url = String(film.url);
				if (url.indexOf("#") === -1) url += "#abh-write-one-card";
				window.location.href = url;
				return true;
			}
			function next() {
				if (i >= count) return finish();
				i += 1;
				setAgentStatus("Drafting " + i + " of " + count + "…");
				return agentPost("abh_claude_agent_step").then(function (res) {
					var json = res.json || {};
					if (!json.success || !json.data || !json.data.film) {
						var msg = json.data && json.data.message ? json.data.message : "Draft failed.";
						if (ids.length) {
							setAgentStatus(msg + " Parking the drafts that finished.");
							return finish();
						}
						setAgentStatus(msg);
						return;
					}
					lastFilm = json.data.film;
					ids.push(String(json.data.film.id));
					logFilm(json.data.film);
					return next();
				});
			}
			function finish() {
				if (!ids.length) {
					setAgentBusy(false);
					return;
				}
				setAgentStatus("Saving pending times…");
				return agentPost("abh_claude_agent_finish", { mode: mode, ids: ids.join(",") }).then(function (res) {
					var json = res.json || {};
					var films = json.success && json.data && json.data.films ? json.data.films : [];
					if (!json.success || !films.length) {
						setAgentStatus(json.data && json.data.message ? json.data.message : "Drafts saved, but the pending times did not.");
						if (openDraft(lastFilm)) return;
						setAgentBusy(false);
						return;
					}
					if (openDraft(films[0])) return;
					if (agentLog) {
						var frag = document.createDocumentFragment();
						films.forEach(function (film) { logFilm(film, null, frag); });
						agentLog.replaceChildren(frag);
					}
					var n = films.length;
					setAgentStatus(n + " writeup draft" + (n === 1 ? "" : "s") + " pending approval. Add photos, then Schedule on site.");
					if (pendingListUrl && agentStatus) {
						agentStatus.appendChild(document.createTextNode(" "));
						var link = document.createElement("a");
						link.href = pendingListUrl;
						link.textContent = "Open Needs Approval";
						agentStatus.appendChild(link);
					}
					setAgentBusy(false);
				});
			}
			setAgentBusy(true);
			if (agentLog) agentLog.innerHTML = "";
			return next().catch(function () {
				setAgentStatus("Draft failed. Try again.");
				setAgentBusy(false);
			});
		}
		if (weekBtn && claudeReady) {
			weekBtn.addEventListener("click", function () {
				if (!window.confirm("Draft 7 writeups and park them pending approval? Photos come from TMDB stills when they exist. Nothing goes live until you schedule it.")) return;
				runAgent(7, "week");
			});
		}
		if (oneBtn && claudeReady) {
			oneBtn.addEventListener("click", function () {
				runAgent(1, "one");
			});
		}
	})();
	</script>
	<?php
}

function abh_ajax_tmdb_photos() {
	check_ajax_referer( 'abh_tmdb_photos', 'nonce' );
	if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to pull stills.' ), 403 );
	}
	$movie_id = isset( $_POST['movie_id'] ) ? (int) $_POST['movie_id'] : 0;
	$tmdb_id  = isset( $_POST['tmdb_id'] ) ? preg_replace( '/[^0-9]/', '', (string) wp_unslash( $_POST['tmdb_id'] ) ) : '';
	if ( $movie_id < 1 && $tmdb_id !== '' && function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		$movie_id = (int) abh_ensure_movie_page_from_tmdb( $tmdb_id );
	}
	if ( $movie_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Pick a movie before pulling stills.' ), 400 );
	}
	if ( ! function_exists( 'abh_movie_pull_tmdb_writeup_photos' ) ) {
		wp_send_json_error( array( 'message' => 'Photo pull is not available.' ), 500 );
	}
	$keep = array();
	if ( isset( $_POST['image_ids'] ) ) {
		$keep = function_exists( 'abh_writeup_gallery_parse' )
			? abh_writeup_gallery_parse( sanitize_text_field( wp_unslash( $_POST['image_ids'] ) ) )
			: array();
	}
	$more  = ! empty( $_POST['more'] ) || $keep;
	$batch = function_exists( 'abh_writeup_gallery_batch' ) ? abh_writeup_gallery_batch() : 4;
	$max   = function_exists( 'abh_writeup_gallery_max' ) ? abh_writeup_gallery_max() : 20;
	$items = abh_movie_pull_tmdb_writeup_photos(
		$movie_id,
		$batch,
		array(
			'append'     => $more,
			'keep_items' => $keep,
			'max'        => $max,
		)
	);
	if ( is_wp_error( $items ) ) {
		wp_send_json_error( array( 'message' => $items->get_error_message() ), 502 );
	}
	$thumbs = function_exists( 'abh_tmdb_writeup_thumbs' ) ? abh_tmdb_writeup_thumbs( $items ) : array();
	$tokens = array();
	foreach ( $thumbs as $row ) {
		if ( ! empty( $row['token'] ) ) {
			$tokens[] = $row['token'];
		}
	}
	$n     = count( $tokens );
	$added = $more ? max( 0, $n - count( $keep ) ) : $n;
	if ( $more ) {
		$message = $added
			? ( 'Added ' . $added . ' more still' . ( $added === 1 ? '' : 's' ) . ' (' . $n . ' in the gallery). Check any you do not want, then save.' )
			: ( $n . ' stills in the gallery.' );
	} else {
		$message = $n . ' TMDB still' . ( $n === 1 ? '' : 's' ) . '. Pull four more if these are weak, or check stills to drop when you save.';
	}
	wp_send_json_success(
		array(
			'movie_id' => $movie_id,
			'ids'      => $tokens,
			'tokens'   => $tokens,
			'thumbs'   => $thumbs,
			'message'  => $message,
		)
	);
}
add_action( 'wp_ajax_abh_tmdb_photos', 'abh_ajax_tmdb_photos' );

function abh_ajax_sync_writeup_gallery() {
	check_ajax_referer( 'abh_sync_writeup_gallery', 'nonce' );
	$movie_id = isset( $_POST['movie_id'] ) ? (int) $_POST['movie_id'] : 0;
	$post     = $movie_id ? get_post( $movie_id ) : null;
	if ( ! $post || $post->post_type !== 'movie' ) {
		wp_send_json_error( array( 'message' => 'Pick a movie first.' ), 400 );
	}
	$can = current_user_can( 'edit_post', $movie_id ) || ( function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup() );
	if ( ! $can ) {
		wp_send_json_error( array( 'message' => 'You do not have permission to update stills.' ), 403 );
	}
	$keep = array();
	if ( isset( $_POST['image_ids'] ) ) {
		$keep = function_exists( 'abh_writeup_gallery_parse' )
			? abh_writeup_gallery_parse( sanitize_text_field( wp_unslash( $_POST['image_ids'] ) ) )
			: array();
	}
	if ( ! function_exists( 'abh_writeup_gallery_save' ) ) {
		wp_send_json_error( array( 'message' => 'Gallery sync is not available.' ), 500 );
	}
	$items  = abh_writeup_gallery_save( $movie_id, $keep );
	$tokens = function_exists( 'abh_writeup_gallery_tokens' ) ? explode( ',', abh_writeup_gallery_tokens( $items ) ) : array();
	$tokens = array_values( array_filter( $tokens ) );
	if ( function_exists( 'abh_movie_touch_writeup_draft' ) && function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $movie_id ) ) {
		abh_movie_touch_writeup_draft( $movie_id );
	}
	wp_send_json_success(
		array(
			'movie_id' => $movie_id,
			'ids'      => $tokens,
			'tokens'   => $tokens,
		)
	);
}
add_action( 'wp_ajax_abh_sync_writeup_gallery', 'abh_ajax_sync_writeup_gallery' );
