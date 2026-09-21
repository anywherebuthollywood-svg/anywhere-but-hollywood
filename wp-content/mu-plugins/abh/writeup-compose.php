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
 * Attach writeup + gallery to a movie and bump homepage sort time.
 *
 * @param int   $movie_id Movie post ID.
 * @param array $args {
 *   @type string $writeup
 *   @type int[]  $image_ids
 *   @type string $published_at MySQL or ISO datetime; empty = now.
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
			'writeup'      => '',
			'image_ids'    => array(),
			'published_at' => '',
		)
	);

	$writeup = trim( (string) $args['writeup'] );
	if ( function_exists( 'abh_fb_clean_writeup' ) ) {
		$writeup = abh_fb_clean_writeup( $writeup );
	} else {
		$writeup = sanitize_textarea_field( $writeup );
	}
	if ( $writeup === '' ) {
		return new WP_Error( 'abh_writeup', 'Writeup text is required.' );
	}

	$when = trim( (string) $args['published_at'] );
	$ts   = $when !== '' ? strtotime( $when ) : time();
	if ( ! $ts ) {
		$ts = time();
	}
	// Match Facebook Graph created_time style for home-loop COALESCE sort.
	$fb_time = gmdate( 'Y-m-d\TH:i:sO', $ts );

	update_post_meta( $movie_id, 'abh_editorial', $writeup );
	update_post_meta( $movie_id, 'abh_editorial_manual', '1' );
	update_post_meta( $movie_id, 'abh_fb_post_time', $fb_time );

	$ids = array();
	foreach ( (array) $args['image_ids'] as $id ) {
		$id = (int) $id;
		if ( $id > 0 && wp_attachment_is_image( $id ) ) {
			$ids[] = $id;
		}
	}
	$ids = array_values( array_unique( $ids ) );
	if ( $ids ) {
		update_post_meta( $movie_id, 'abh_fb_image_ids', $ids );
	} else {
		delete_post_meta( $movie_id, 'abh_fb_image_ids' );
	}

	// Keep post_date in sync so fallback sort also works.
	wp_update_post(
		array(
			'ID'            => $movie_id,
			'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ), 'Y-m-d H:i:s' ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ),
		)
	);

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
				'Compose writeup',
				'Compose writeup',
				$cap,
				$page,
				$cb
			);
		} else {
			add_menu_page(
				'Compose writeup',
				'Compose writeup',
				$cap,
				$page,
				$cb,
				'dashicons-edit-large',
				58
			);
		}
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( strpos( (string) $hook, 'abh-compose-writeup' ) === false ) {
			return;
		}
		wp_enqueue_media();
	}
);

add_action(
	'admin_head',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || strpos( (string) $screen->id, 'abh-compose-writeup' ) === false ) {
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
.abh-compose-wrap .abh-field { margin: 0 0 1rem; }
.abh-compose-wrap .abh-field label { display: block; font-weight: 600; margin: 0 0 .35rem; }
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
.abh-compose-wrap .abh-thumbs .abh-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.abh-compose-wrap .abh-thumbs .abh-thumb button {
  position: absolute; top: 2px; right: 2px; width: 22px; height: 22px; border: 0;
  border-radius: 50%; background: rgba(0,0,0,.65); color: #fff; cursor: pointer; line-height: 1;
}
.abh-compose-wrap .abh-actions { display: flex; gap: .75rem; align-items: center; flex-wrap: wrap; margin-top: 1.25rem; }
.abh-compose-wrap .button-primary.abh-publish { background: #d48b1f; border-color: #b67818; text-shadow: none; box-shadow: none; }
.abh-compose-wrap .button-primary.abh-publish:hover { background: #c27d18; border-color: #a56c14; }
.abh-compose-panel[hidden] { display: none !important; }
</style>';
	}
);

function abh_compose_writeup_handle_post() {
	if ( ! abh_user_can_compose_writeup() ) {
		return new WP_Error( 'abh_cap', 'Forbidden.' );
	}
	if ( ! isset( $_POST['abh_compose_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_compose_nonce'] ), 'abh_compose_writeup' ) ) {
		return new WP_Error( 'abh_nonce', 'Invalid form submission.' );
	}

	$mode = isset( $_POST['abh_mode'] ) ? sanitize_key( wp_unslash( $_POST['abh_mode'] ) ) : 'tmdb';
	if ( ! in_array( $mode, array( 'tmdb', 'manual' ), true ) ) {
		$mode = 'tmdb';
	}

	$writeup = isset( $_POST['abh_writeup'] ) ? wp_unslash( $_POST['abh_writeup'] ) : '';
	$when    = isset( $_POST['abh_published_at'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_published_at'] ) ) : '';
	$raw_ids = isset( $_POST['abh_image_ids'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_image_ids'] ) ) : '';
	$image_ids = array_filter( array_map( 'intval', preg_split( '/\s*,\s*/', $raw_ids ) ) );

	$movie_id = 0;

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

	$published = abh_publish_movie_writeup(
		$movie_id,
		array(
			'writeup'      => $writeup,
			'image_ids'    => $image_ids,
			'published_at' => $when,
		)
	);
	if ( is_wp_error( $published ) ) {
		return $published;
	}

	$out = array(
		'movie_id' => $movie_id,
		'url'      => get_permalink( $movie_id ),
		'title'    => get_the_title( $movie_id ),
		'fb'       => null,
	);

	$push_fb = ! empty( $_POST['abh_post_to_facebook'] );
	if ( $push_fb && function_exists( 'abh_fb_push_movie_writeup' ) ) {
		$fb = abh_fb_push_movie_writeup( $movie_id );
		$out['fb'] = is_wp_error( $fb )
			? array( 'ok' => false, 'error' => $fb->get_error_message() )
			: array_merge( array( 'ok' => true ), $fb );
	}

	return $out;
}

function abh_compose_writeup_page() {
	if ( ! abh_user_can_compose_writeup() ) {
		wp_die( esc_html__( 'You do not have permission to compose writeups.', 'abh' ) );
	}

	$result = null;
	if ( isset( $_POST['abh_compose_submit'] ) ) {
		$result = abh_compose_writeup_handle_post();
	}

	$mode_default = 'tmdb';
	$now_local    = current_time( 'Y-m-d\TH:i' );
	$rest_search  = esc_url_raw( rest_url( 'abh/v1/search' ) );
	$rest_nonce   = wp_create_nonce( 'wp_rest' );
	$can_fb       = function_exists( 'abh_fb_can_push' ) && abh_fb_can_push();
	$fb_public    = function_exists( 'abh_fb_site_urls_are_public' ) ? abh_fb_site_urls_are_public() : true;
	?>
	<div class="wrap abh-compose-wrap">
		<h1>Compose writeup</h1>
		<p>Publish a homepage entry locally first. Optionally send the same writeup to the Facebook Page afterward. Local stays source of truth — Facebook sync won’t overwrite staff writeups.</p>

		<?php if ( is_wp_error( $result ) ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $result->get_error_message() ); ?></p></div>
		<?php elseif ( is_array( $result ) ) : ?>
			<div class="notice notice-success"><p>
				Published
				<strong><?php echo esc_html( $result['title'] ); ?></strong>.
				<a href="<?php echo esc_url( $result['url'] ); ?>">View movie page</a>
				·
				<a href="<?php echo esc_url( home_url( '/' ) ); ?>">View homepage</a>
			</p></div>
			<?php if ( ! empty( $result['fb'] ) && is_array( $result['fb'] ) ) : ?>
				<?php if ( empty( $result['fb']['ok'] ) ) : ?>
					<div class="notice notice-error"><p>Facebook: <?php echo esc_html( (string) $result['fb']['error'] ); ?></p></div>
				<?php elseif ( ! empty( $result['fb']['skipped'] ) ) : ?>
					<div class="notice notice-warning"><p>Facebook: already linked to an existing Page post — skipped a duplicate publish.</p></div>
				<?php else : ?>
					<div class="notice notice-success"><p>
						Posted to Facebook
						<?php if ( ! empty( $result['fb']['permalink_url'] ) ) : ?>
							— <a href="<?php echo esc_url( $result['fb']['permalink_url'] ); ?>" target="_blank" rel="noopener">view post</a>
						<?php endif; ?>
						<?php if ( ! empty( $result['fb']['photo_count'] ) ) : ?>
							(<?php echo esc_html( (string) (int) $result['fb']['photo_count'] ); ?> photo<?php echo ( (int) $result['fb']['photo_count'] === 1 ) ? '' : 's'; ?>)
						<?php endif; ?>
						.
					</p></div>
					<?php if ( ! empty( $result['fb']['warning'] ) ) : ?>
						<div class="notice notice-warning"><p><?php echo esc_html( (string) $result['fb']['warning'] ); ?></p></div>
					<?php endif; ?>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<form method="post" id="abh-compose-form" autocomplete="off">
			<?php wp_nonce_field( 'abh_compose_writeup', 'abh_compose_nonce' ); ?>

			<div class="abh-compose-card">
				<div class="abh-compose-modes" role="radiogroup" aria-label="Movie source">
					<label class="is-active" data-mode="tmdb">
						<input type="radio" name="abh_mode" value="tmdb" checked />
						From TMDB
					</label>
					<label data-mode="manual">
						<input type="radio" name="abh_mode" value="manual" />
						Not on TMDB
					</label>
				</div>

				<div class="abh-compose-panel" data-panel="tmdb" id="abh-panel-tmdb">
					<div class="abh-field">
						<label for="abh_tmdb_query">Search TMDB</label>
						<input type="search" class="regular-text" id="abh_tmdb_query" placeholder="Title…" />
						<ul class="abh-tmdb-results" id="abh_tmdb_results" hidden></ul>
						<div class="abh-selected-movie" id="abh_tmdb_selected" hidden></div>
					</div>
					<div class="abh-field">
						<label for="abh_tmdb_id">TMDB id</label>
						<input type="text" class="regular-text" name="abh_tmdb_id" id="abh_tmdb_id" inputmode="numeric" pattern="[0-9]*" placeholder="Filled when you pick a result" />
						<p class="description">You can paste an id directly if you already know it.</p>
					</div>
				</div>

				<div class="abh-compose-panel" data-panel="manual" id="abh-panel-manual" hidden>
					<div class="abh-row">
						<div class="abh-field">
							<label for="abh_title">Title</label>
							<input type="text" class="regular-text" style="width:100%" name="abh_title" id="abh_title" />
						</div>
						<div class="abh-field">
							<label for="abh_year">Year</label>
							<input type="text" class="regular-text" style="width:100%" name="abh_year" id="abh_year" inputmode="numeric" maxlength="4" placeholder="1973" />
						</div>
					</div>
					<div class="abh-field">
						<label for="abh_director">Director <span style="font-weight:400;color:#646970">(optional)</span></label>
						<input type="text" class="regular-text" style="width:100%" name="abh_director" id="abh_director" />
					</div>
					<div class="abh-field">
						<label for="abh_overview">Short synopsis <span style="font-weight:400;color:#646970">(optional)</span></label>
						<textarea class="large-text" rows="3" name="abh_overview" id="abh_overview"></textarea>
					</div>
					<div class="abh-field">
						<label>Poster <span style="font-weight:400;color:#646970">(optional)</span></label>
						<input type="hidden" name="abh_poster_id" id="abh_poster_id" value="" />
						<div class="abh-thumbs" id="abh_poster_preview"></div>
						<button type="button" class="button" id="abh_pick_poster">Choose poster</button>
						<button type="button" class="button" id="abh_clear_poster" hidden>Remove</button>
					</div>
				</div>
			</div>

			<div class="abh-compose-card">
				<div class="abh-field">
					<label for="abh_writeup">Writeup</label>
					<textarea class="abh-writeup" name="abh_writeup" id="abh_writeup" required></textarea>
				</div>
				<div class="abh-field">
					<label>Photos <span style="font-weight:400;color:#646970">(optional)</span></label>
					<input type="hidden" name="abh_image_ids" id="abh_image_ids" value="" />
					<div class="abh-thumbs" id="abh_gallery_preview"></div>
					<button type="button" class="button" id="abh_pick_images">Add photos</button>
					<p class="description">Shown in the writeup gallery on the movie page.</p>
				</div>
				<div class="abh-field">
					<label for="abh_published_at">Publish time</label>
					<input type="datetime-local" name="abh_published_at" id="abh_published_at" value="<?php echo esc_attr( $now_local ); ?>" />
					<p class="description">Controls homepage sort order (newest first).</p>
				</div>
				<div class="abh-field">
					<label>
						<input type="checkbox" name="abh_post_to_facebook" id="abh_post_to_facebook" value="1" <?php disabled( ! $can_fb ); ?> />
						Also post to Facebook Page
					</label>
					<?php if ( ! $can_fb ) : ?>
						<p class="description">Set Page ID and token under <a href="<?php echo esc_url( admin_url( 'options-general.php?page=abh-facebook' ) ); ?>">Settings → Facebook writeups</a>. Token needs <code>pages_manage_posts</code>.</p>
					<?php elseif ( ! $fb_public ) : ?>
						<p class="description">This site URL looks local — Facebook can post text, but photos need a public Live URL for Facebook to fetch.</p>
					<?php else : ?>
						<p class="description">Sends title, writeup, and photos to the Page after saving locally. Requires token permission <code>pages_manage_posts</code>.</p>
					<?php endif; ?>
				</div>
				<div class="abh-actions">
					<button type="submit" name="abh_compose_submit" value="1" class="button button-primary button-large abh-publish">Publish writeup</button>
				</div>
			</div>
		</form>
	</div>
	<script>
	(function () {
		var form = document.getElementById("abh-compose-form");
		if (!form) return;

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
		setMode("tmdb");

		var searchUrl = <?php echo wp_json_encode( $rest_search ); ?>;
		var restNonce = <?php echo wp_json_encode( $rest_nonce ); ?>;
		var queryInput = document.getElementById("abh_tmdb_query");
		var resultsEl = document.getElementById("abh_tmdb_results");
		var selectedEl = document.getElementById("abh_tmdb_selected");
		var tmdbIdInput = document.getElementById("abh_tmdb_id");
		var searchTimer = null;

		function renderSelected(item) {
			selectedEl.hidden = false;
			selectedEl.innerHTML = "<strong>" + (item.title || "") + "</strong>" +
				(item.year ? " (" + item.year + ")" : "") +
				" · TMDB " + item.id;
		}

		function pickResult(item) {
			tmdbIdInput.value = String(item.id || "");
			renderSelected(item);
			resultsEl.hidden = true;
			resultsEl.style.display = "none";
			resultsEl.innerHTML = "";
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

		function bindGallery(pickBtnId, clearBtnId, hiddenId, previewId, multiple) {
			var pickBtn = document.getElementById(pickBtnId);
			var clearBtn = clearBtnId ? document.getElementById(clearBtnId) : null;
			var hidden = document.getElementById(hiddenId);
			var preview = document.getElementById(previewId);
			if (!pickBtn || !hidden || !preview || typeof wp === "undefined" || !wp.media) return;

			function ids() {
				return hidden.value ? hidden.value.split(",").map(function (x) { return parseInt(x, 10); }).filter(Boolean) : [];
			}
			function setIds(list) {
				hidden.value = list.join(",");
				render();
			}
			function render() {
				preview.innerHTML = "";
				var list = ids();
				if (clearBtn) clearBtn.hidden = list.length === 0;
				list.forEach(function (id) {
					var wrap = document.createElement("div");
					wrap.className = "abh-thumb";
					wrap.dataset.id = String(id);
					var img = document.createElement("img");
					img.alt = "";
					wrap.appendChild(img);
					var rm = document.createElement("button");
					rm.type = "button";
					rm.setAttribute("aria-label", "Remove");
					rm.textContent = "×";
					rm.addEventListener("click", function () {
						setIds(ids().filter(function (x) { return x !== id; }));
					});
					wrap.appendChild(rm);
					preview.appendChild(wrap);
					if (wp.media && wp.media.attachment) {
						var att = wp.media.attachment(id);
						att.fetch().then(function () {
							var url = att.get("sizes") && att.get("sizes").thumbnail
								? att.get("sizes").thumbnail.url
								: att.get("url");
							img.src = url || "";
						});
					}
				});
			}

			var frame;
			pickBtn.addEventListener("click", function (e) {
				e.preventDefault();
				if (frame) { frame.open(); return; }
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
							var id = att.get("id");
							if (next.indexOf(id) === -1) next.push(id);
						});
						setIds(next);
					} else {
						var first = selection.first();
						setIds(first ? [first.get("id")] : []);
					}
				});
				frame.open();
			});
			if (clearBtn) {
				clearBtn.addEventListener("click", function () { setIds([]); });
			}
			render();
		}

		bindGallery("abh_pick_poster", "abh_clear_poster", "abh_poster_id", "abh_poster_preview", false);
		bindGallery("abh_pick_images", null, "abh_image_ids", "abh_gallery_preview", true);
	})();
	</script>
	<?php
}
