<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_tmdb_get_json( $path, $args = array() ) {
	$key = abh_tmdb_api_key();
	if ( $key === '' ) {
		return null;
	}
	$args['api_key'] = $key;
	$url             = add_query_arg( $args, 'https://api.themoviedb.org/3/' . ltrim( $path, '/' ) );
	$res             = wp_remote_get( $url, array( 'timeout' => 20 ) );
	if ( is_wp_error( $res ) ) {
		return null;
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	return is_array( $data ) ? $data : null;
}

function abh_tmdb_normalize_title( $title ) {
	if ( function_exists( 'abh_normalize_movie_title' ) ) {
		return abh_normalize_movie_title( $title );
	}
	return strtolower( (string) $title );
}

function abh_tmdb_row_matches_title( $row, $title ) {
	$want = abh_tmdb_normalize_title( $title );
	if ( $want === '' || ! is_array( $row ) ) {
		return false;
	}
	$cands = array(
		isset( $row['title'] ) ? $row['title'] : '',
		isset( $row['original_title'] ) ? $row['original_title'] : '',
	);
	foreach ( $cands as $cand ) {
		if ( $cand !== '' && abh_tmdb_normalize_title( $cand ) === $want ) {
			return true;
		}
	}
	return false;
}

function abh_tmdb_pick_result( $results, $title, $year ) {
	$named = array();
	foreach ( (array) $results as $row ) {
		if ( abh_tmdb_row_matches_title( $row, $title ) ) {
			$named[] = $row;
		}
	}
	if ( ! $named ) {
		return null;
	}
	$year = (string) $year;
	if ( $year !== '' ) {
		foreach ( $named as $row ) {
			$rd = isset( $row['release_date'] ) ? substr( (string) $row['release_date'], 0, 4 ) : '';
			if ( $rd === $year ) {
				return $row;
			}
		}
	}
	return $named[0];
}

function abh_tmdb_search_movie( $title, $year ) {
	$title = trim( (string) $title );
	$year  = (string) $year;
	if ( $title === '' ) {
		return null;
	}
	if ( $year !== '' ) {
		$data = abh_tmdb_get_json(
			'search/movie',
			array(
				'query'         => $title,
				'year'          => $year,
				'include_adult' => 'false',
			)
		);
		$results = isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array();
		$hit     = abh_tmdb_pick_result( $results, $title, $year );
		if ( $hit ) {
			return $hit;
		}
	}
	$data = abh_tmdb_get_json(
		'search/movie',
		array(
			'query'         => $title,
			'include_adult' => 'false',
		)
	);
	$all = isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array();
	return abh_tmdb_pick_result( $all, $title, $year );
}

function abh_tmdb_movie_payload( $tmdb_id ) {
	$data = abh_tmdb_get_json(
		'movie/' . (int) $tmdb_id,
		array(
			'language'           => 'en-US',
			'append_to_response' => 'credits,release_dates,keywords',
		)
	);
	return is_array( $data ) && ! empty( $data['id'] ) ? $data : null;
}

/**
 * Prefer US theatrical certification; fall back to any US cert, then first non-empty.
 */
function abh_tmdb_certification( $details, $prefer_country = 'US' ) {
	$results = isset( $details['release_dates']['results'] ) && is_array( $details['release_dates']['results'] )
		? $details['release_dates']['results']
		: array();
	if ( ! $results ) {
		return '';
	}
	$pick_from = function ( $rows ) {
		$theatrical = '';
		$any        = '';
		foreach ( (array) $rows as $row ) {
			$cert = isset( $row['certification'] ) ? trim( (string) $row['certification'] ) : '';
			if ( $cert === '' ) {
				continue;
			}
			$type = isset( $row['type'] ) ? (int) $row['type'] : 0;
			if ( $any === '' ) {
				$any = $cert;
			}
			// 2 = limited theatrical, 3 = theatrical.
			if ( in_array( $type, array( 2, 3 ), true ) && $theatrical === '' ) {
				$theatrical = $cert;
			}
		}
		return $theatrical !== '' ? $theatrical : $any;
	};

	$fallback = '';
	foreach ( $results as $country ) {
		$code = isset( $country['iso_3166_1'] ) ? strtoupper( (string) $country['iso_3166_1'] ) : '';
		$hit  = $pick_from( isset( $country['release_dates'] ) ? $country['release_dates'] : array() );
		if ( $hit === '' ) {
			continue;
		}
		if ( $code === strtoupper( $prefer_country ) ) {
			return $hit;
		}
		if ( $fallback === '' ) {
			$fallback = $hit;
		}
	}
	return $fallback;
}

/**
 * US theatrical release date (Y-m-d) when present and different enough to keep.
 */
function abh_tmdb_theatrical_release( $details, $prefer_country = 'US' ) {
	$results = isset( $details['release_dates']['results'] ) && is_array( $details['release_dates']['results'] )
		? $details['release_dates']['results']
		: array();
	foreach ( $results as $country ) {
		$code = isset( $country['iso_3166_1'] ) ? strtoupper( (string) $country['iso_3166_1'] ) : '';
		if ( $code !== strtoupper( $prefer_country ) ) {
			continue;
		}
		foreach ( (array) ( isset( $country['release_dates'] ) ? $country['release_dates'] : array() ) as $row ) {
			$type = isset( $row['type'] ) ? (int) $row['type'] : 0;
			if ( ! in_array( $type, array( 2, 3 ), true ) ) {
				continue;
			}
			$raw = isset( $row['release_date'] ) ? (string) $row['release_date'] : '';
			if ( $raw === '' ) {
				continue;
			}
			$ts = strtotime( $raw );
			return $ts ? gmdate( 'Y-m-d', $ts ) : substr( $raw, 0, 10 );
		}
	}
	return '';
}

function abh_tmdb_crew_names( $crew, $jobs ) {
	$names = array();
	$jobs  = array_fill_keys( (array) $jobs, true );
	foreach ( (array) $crew as $c ) {
		$job = isset( $c['job'] ) ? (string) $c['job'] : '';
		if ( ! isset( $jobs[ $job ] ) ) {
			continue;
		}
		$name = isset( $c['name'] ) ? trim( (string) $c['name'] ) : '';
		if ( $name !== '' ) {
			$names[] = $name;
		}
	}
	return array_values( array_unique( $names ) );
}

function abh_movie_meta_from_tmdb( $details ) {
	$crew = isset( $details['credits']['crew'] ) ? $details['credits']['crew'] : array();
	$cast = isset( $details['credits']['cast'] ) ? $details['credits']['cast'] : array();
	$directors = abh_tmdb_crew_names( $crew, array( 'Director' ) );
	$writers   = abh_tmdb_crew_names(
		$crew,
		array( 'Writer', 'Screenplay', 'Author', 'Story', 'Novel' )
	);
	$producers = abh_tmdb_crew_names(
		$crew,
		array( 'Producer', 'Executive Producer' )
	);
	$camera = abh_tmdb_crew_names(
		$crew,
		array( 'Director of Photography', 'Cinematography' )
	);
	$music = abh_tmdb_crew_names(
		$crew,
		array( 'Original Music Composer', 'Music', 'Music Score' )
	);
	$top_cast = array();
	foreach ( array_slice( $cast, 0, 10 ) as $c ) {
		$top_cast[] = $c['name'] . ( ! empty( $c['character'] ) ? ' (' . $c['character'] . ')' : '' );
	}
	$poster = ! empty( $details['poster_path'] ) ? 'https://image.tmdb.org/t/p/w500' . $details['poster_path'] : '';
	$back   = ! empty( $details['backdrop_path'] ) ? 'https://image.tmdb.org/t/p/w1280' . $details['backdrop_path'] : '';
	$year   = ! empty( $details['release_date'] ) ? substr( $details['release_date'], 0, 4 ) : '';
	$coll   = ( ! empty( $details['belongs_to_collection'] ) && is_array( $details['belongs_to_collection'] ) )
		? $details['belongs_to_collection']
		: array();
	$coll_poster = ! empty( $coll['poster_path'] ) ? 'https://image.tmdb.org/t/p/w500' . $coll['poster_path'] : '';
	$coll_back   = ! empty( $coll['backdrop_path'] ) ? 'https://image.tmdb.org/t/p/w1280' . $coll['backdrop_path'] : '';
	$origin      = isset( $details['origin_country'] ) && is_array( $details['origin_country'] )
		? implode( ', ', $details['origin_country'] )
		: '';
	$theatrical  = abh_tmdb_theatrical_release( $details );
	$primary_rd  = isset( $details['release_date'] ) ? (string) $details['release_date'] : '';
	if ( $theatrical !== '' && $theatrical === $primary_rd ) {
		$theatrical = '';
	}

	return array(
		'cf_movie_name'               => isset( $details['title'] ) ? $details['title'] : '',
		'cf_original_title'           => isset( $details['original_title'] ) ? $details['original_title'] : '',
		'cf_imdb_id'                  => isset( $details['imdb_id'] ) ? $details['imdb_id'] : '',
		'cf_overview'                 => isset( $details['overview'] ) ? $details['overview'] : '',
		'cf_tagline'                  => isset( $details['tagline'] ) ? $details['tagline'] : '',
		'cf_status'                   => isset( $details['status'] ) ? $details['status'] : '',
		'cf_release_date'             => $primary_rd,
		'cf_release_year'             => $year,
		'cf_theatrical_release'       => $theatrical,
		'cf_certification'            => abh_tmdb_certification( $details ),
		'cf_runtime'                  => isset( $details['runtime'] ) ? (string) $details['runtime'] : '',
		'cf_poster_path'              => isset( $details['poster_path'] ) ? $details['poster_path'] : '',
		'cf_poster_url'               => $poster,
		'cf_backdrop_path'            => isset( $details['backdrop_path'] ) ? $details['backdrop_path'] : '',
		'cf_backdrop_url'             => $back,
		'cf_genres'                   => implode( ', ', wp_list_pluck( isset( $details['genres'] ) ? $details['genres'] : array(), 'name' ) ),
		'cf_production_companies'     => implode( ', ', wp_list_pluck( isset( $details['production_companies'] ) ? $details['production_companies'] : array(), 'name' ) ),
		'cf_production_countries'     => implode( ', ', wp_list_pluck( isset( $details['production_countries'] ) ? $details['production_countries'] : array(), 'name' ) ),
		'cf_spoken_languages'         => implode( ', ', wp_list_pluck( isset( $details['spoken_languages'] ) ? $details['spoken_languages'] : array(), 'english_name' ) ),
		'cf_original_language'        => isset( $details['original_language'] ) ? $details['original_language'] : '',
		'cf_origin_country'           => $origin,
		'cf_adult'                    => ! empty( $details['adult'] ) ? '1' : '0',
		'cf_video'                    => ! empty( $details['video'] ) ? '1' : '0',
		'cf_director'                 => implode( ', ', $directors ),
		'cf_writers'                  => implode( ', ', $writers ),
		'cf_producers'                => implode( ', ', $producers ),
		'cf_cinematography'           => implode( ', ', $camera ),
		'cf_music'                    => implode( ', ', $music ),
		'cf_cast'                     => implode( ', ', $top_cast ),
		'cf_vote_average'             => isset( $details['vote_average'] ) ? (string) $details['vote_average'] : '',
		'cf_vote_count'               => isset( $details['vote_count'] ) ? (string) $details['vote_count'] : '',
		'cf_popularity'               => isset( $details['popularity'] ) ? (string) $details['popularity'] : '',
		'cf_budget'                   => isset( $details['budget'] ) ? (string) $details['budget'] : '',
		'cf_revenue'                  => isset( $details['revenue'] ) ? (string) $details['revenue'] : '',
		'cf_homepage'                 => isset( $details['homepage'] ) ? $details['homepage'] : '',
		'cf_collection_id'            => ! empty( $coll['id'] ) ? (string) (int) $coll['id'] : '',
		'cf_collection_name'          => isset( $coll['name'] ) ? (string) $coll['name'] : '',
		'cf_collection_poster_url'    => $coll_poster,
		'cf_collection_backdrop_url'  => $coll_back,
	);
}

function abh_movie_poster_source_url( $post_id ) {
	$post_id = (int) $post_id;
	$url     = get_post_meta( $post_id, 'cf_poster_url', true );
	if ( is_string( $url ) && $url !== '' ) {
		$host = function_exists( 'abh_url_host' ) ? abh_url_host( $url ) : wp_parse_url( $url, PHP_URL_HOST );
		// Prefer TMDB (or any remote) over a local uploads URL that may be missing after a DB-only push.
		if ( is_string( $host ) && $host === 'image.tmdb.org' ) {
			return esc_url_raw( $url );
		}
		if ( is_string( $host ) && $host !== '' && function_exists( 'abh_frontend_image_url' ) ) {
			$ok = abh_frontend_image_url( $url );
			if ( $ok !== '' ) {
				$path = function_exists( 'abh_upload_url_to_path' ) ? abh_upload_url_to_path( $ok ) : '';
				if ( $path === '' || file_exists( $path ) ) {
					return esc_url_raw( $ok );
				}
			}
		} elseif ( is_string( $url ) && ( strpos( $url, 'http://' ) === 0 || strpos( $url, 'https://' ) === 0 ) ) {
			return esc_url_raw( $url );
		}
	}
	$path = get_post_meta( $post_id, 'cf_poster_path', true );
	if ( is_string( $path ) && $path !== '' ) {
		if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
			return esc_url_raw( $path );
		}
		return esc_url_raw( 'https://image.tmdb.org/t/p/w500' . $path );
	}
	$content = get_post_field( 'post_content', $post_id );
	if ( is_string( $content ) && preg_match( '/class=["\']poster-hero["\'][^>]*>\s*<img[^>]+src=["\']([^"\']+)/', $content, $m ) ) {
		$src = $m[1];
		if ( strpos( $src, 'image.tmdb.org' ) !== false ) {
			return esc_url_raw( $src );
		}
		if ( function_exists( 'abh_frontend_image_url' ) ) {
			$ok = abh_frontend_image_url( $src );
			if ( $ok !== '' ) {
				return esc_url_raw( $ok );
			}
		}
	}
	return '';
}

/**
 * True when an attachment row points at a real file on disk.
 *
 * @param int $attachment_id Attachment ID.
 * @return bool
 */
function abh_movie_attachment_file_ok( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 ) {
		return false;
	}
	$post = get_post( $attachment_id );
	if ( ! $post || $post->post_type !== 'attachment' ) {
		return false;
	}
	$file = get_attached_file( $attachment_id );
	return is_string( $file ) && $file !== '' && file_exists( $file );
}

/**
 * Re-download a missing attachment file from $url into its existing path.
 *
 * @param int    $att_id Attachment ID.
 * @param string $url    Source URL.
 * @return int|WP_Error Attachment ID on success.
 */
function abh_movie_restore_attachment_file( $att_id, $url ) {
	$att_id = (int) $att_id;
	$url    = is_string( $url ) ? trim( $url ) : '';
	if ( $att_id < 1 || $url === '' ) {
		return new WP_Error( 'abh_poster_bad_args', 'Missing attachment or URL.' );
	}
	$rel = get_post_meta( $att_id, '_wp_attached_file', true );
	if ( ! is_string( $rel ) || $rel === '' ) {
		return new WP_Error( 'abh_poster_no_path', 'Attachment has no file path.' );
	}
	$uploads = wp_get_upload_dir();
	if ( ! empty( $uploads['error'] ) ) {
		return new WP_Error( 'abh_poster_uploads', (string) $uploads['error'] );
	}
	$dest = trailingslashit( $uploads['basedir'] ) . ltrim( str_replace( '\\', '/', $rel ), '/' );
	$dir  = dirname( $dest );
	if ( ! wp_mkdir_p( $dir ) ) {
		return new WP_Error( 'abh_poster_mkdir', 'Could not create upload directory.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$tmp = download_url( $url, 25 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$copied = copy( $tmp, $dest );
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	if ( ! $copied || ! file_exists( $dest ) ) {
		return new WP_Error( 'abh_poster_copy', 'Could not save poster file.' );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$meta = wp_generate_attachment_metadata( $att_id, $dest );
	if ( is_array( $meta ) && $meta ) {
		wp_update_attachment_metadata( $att_id, $meta );
	}
	return $att_id;
}

function abh_attach_movie_poster( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return 0;
	}
	$url = abh_movie_poster_source_url( $post_id );
	$existing = (int) get_post_thumbnail_id( $post_id );
	if ( $existing && abh_movie_attachment_file_ok( $existing ) ) {
		return $existing;
	}
	// Thumbnail row exists but file is gone (common after DB-only staging push).
	if ( $existing && $url !== '' ) {
		$restored = abh_movie_restore_attachment_file( $existing, $url );
		if ( ! is_wp_error( $restored ) && abh_movie_attachment_file_ok( $existing ) ) {
			return $existing;
		}
		delete_post_thumbnail( $post_id );
		$existing = 0;
	}
	if ( $url === '' ) {
		return 0;
	}
	$local = (int) attachment_url_to_postid( $url );
	if ( $local && abh_movie_attachment_file_ok( $local ) ) {
		set_post_thumbnail( $post_id, $local );
		return $local;
	}
	if ( $local && ! abh_movie_attachment_file_ok( $local ) ) {
		$restored = abh_movie_restore_attachment_file( $local, $url );
		if ( ! is_wp_error( $restored ) && abh_movie_attachment_file_ok( $local ) ) {
			set_post_thumbnail( $post_id, $local );
			return $local;
		}
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$title = get_the_title( $post_id );
	if ( $title === '' ) {
		$title = (string) get_post_meta( $post_id, 'cf_movie_name', true );
	}
	$att = media_sideload_image( $url, $post_id, $title, 'id' );
	if ( is_wp_error( $att ) ) {
		return 0;
	}
	$att = (int) $att;
	if ( $att < 1 ) {
		return 0;
	}
	set_post_thumbnail( $post_id, $att );
	return $att;
}

add_action(
	'save_post_movie',
	function ( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( get_post_status( $post_id ) !== 'publish' ) {
			return;
		}
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb && abh_movie_attachment_file_ok( $thumb ) ) {
			return;
		}
		abh_attach_movie_poster( (int) $post_id );
	},
	20
);

/**
 * DB-only pushes leave thumbnail IDs whose upload files never arrived.
 * Repair on first front-end view so staging recovers without WP-CLI.
 */
add_action(
	'template_redirect',
	function () {
		if ( is_admin() || ! is_singular( 'movie' ) ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			return;
		}
		$thumb = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb && abh_movie_attachment_file_ok( $thumb ) ) {
			return;
		}
		if ( abh_movie_poster_source_url( $post_id ) === '' ) {
			return;
		}
		abh_attach_movie_poster( $post_id );
	},
	5
);

function abh_normalize_tmdb_id( $tmdb_id ) {
	$tmdb_id = (string) $tmdb_id;
	if ( ! preg_match( '/^[0-9]+$/', $tmdb_id ) ) {
		return '';
	}
	$tmdb_id = (string) (int) $tmdb_id;
	return $tmdb_id === '0' ? '' : $tmdb_id;
}

function abh_ensure_movie_page_from_tmdb( $tmdb_id ) {
	$tmdb_id = abh_normalize_tmdb_id( $tmdb_id );
	if ( $tmdb_id === '' ) {
		return 0;
	}
	$existing = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $tmdb_id ) : 0;
	if ( $existing ) {
		// Categories are recorded only when a writeup is published/scheduled, not on search/ensure.
		return $existing;
	}
	$by_path = get_page_by_path( $tmdb_id, OBJECT, 'movie' );
	if ( $by_path ) {
		return (int) $by_path->ID;
	}
	$details = abh_tmdb_movie_payload( $tmdb_id );
	if ( ! $details ) {
		return 0;
	}
	$meta    = abh_movie_meta_from_tmdb( $details );
	$name    = $meta['cf_movie_name'] !== '' ? $meta['cf_movie_name'] : ( isset( $details['title'] ) ? $details['title'] : '' );
	$poster  = $meta['cf_poster_url'];
	$content = function_exists( 'abh_movie_poster_hero_html' ) ? abh_movie_poster_hero_html( $name, $poster ) : '';
	if ( $content === '' && $poster !== '' ) {
		$content = '<div class="poster-hero" style="--poster-bg: url(\'' . esc_url( $poster ) . '\');"><img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $name ) . '" /></div>';
	}
	$post_id = wp_insert_post(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'post_author'    => 4,
			'post_title'     => $name,
			'post_name'      => $tmdb_id,
			'post_content'   => $content,
			'comment_status' => 'open',
		),
		true
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		$again = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $tmdb_id ) : 0;
		return $again ? $again : 0;
	}
	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, $key, $value );
	}
	abh_attach_movie_poster( (int) $post_id );
	if ( function_exists( 'abh_physical_seed_new_movie' ) ) {
		abh_physical_seed_new_movie( (int) $post_id );
	}
	// Categories are recorded only when a writeup is published/scheduled, not on creation from search.
	clean_post_cache( $post_id );
	wp_cache_delete( 'abh_movie_id_' . $tmdb_id, 'abh' );
	return (int) $post_id;
}

function abh_ensure_movie_page( $title, $year ) {
	$existing = abh_find_movie_post_by_title_year( $title, $year );
	if ( $existing ) {
		return $existing;
	}
	$hit = abh_tmdb_search_movie( $title, $year );
	if ( ! $hit || empty( $hit['id'] ) ) {
		return 0;
	}
	return abh_ensure_movie_page_from_tmdb( $hit['id'] );
}

function abh_movie_poster_hero_html( $name, $poster ) {
	if ( $poster === '' ) {
		return '';
	}
	return '<div class="poster-hero" style="--poster-bg: url(\'' . esc_url( $poster ) . '\');"><img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $name ) . '" /></div>';
}

function abh_replace_movie_path_refs( $old_slug, $new_slug ) {
	global $wpdb;
	$old_slug = preg_match( '/^[0-9]+$/', (string) $old_slug ) ? (string) $old_slug : '';
	$new_slug = preg_match( '/^[0-9]+$/', (string) $new_slug ) ? (string) $new_slug : '';
	if ( $old_slug === '' || $new_slug === '' || $old_slug === $new_slug ) {
		return 0;
	}
	$olds = array(
		'/movie/' . $old_slug,
		'/movie/' . $old_slug . '/',
	);
	$n = 0;
	foreach ( $olds as $old ) {
		$new = preg_replace( '#/movie/' . preg_quote( $old_slug, '#' ) . '/?$#', '/movie/' . $new_slug . '/', $old );
		$n  += (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}frm_item_metas SET meta_value = %s WHERE meta_value = %s",
				$new,
				$old
			)
		);
	}
	return $n;
}

function abh_apply_tmdb_to_movie_post( $post_id, $tmdb_id, $replace_poster = true ) {
	$post_id = (int) $post_id;
	$tmdb_id = (string) (int) $tmdb_id;
	$post    = get_post( $post_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'not_movie', 'Not a movie post.' );
	}
	$details = abh_tmdb_movie_payload( $tmdb_id );
	if ( ! $details ) {
		return new WP_Error( 'tmdb', 'Could not load TMDB movie ' . $tmdb_id );
	}
	$meta   = abh_movie_meta_from_tmdb( $details );
	$locks  = get_post_meta( $post_id, 'abh_film_fact_locks', true );
	$locks  = is_array( $locks ) ? $locks : array();
	$name   = $meta['cf_movie_name'] !== '' ? $meta['cf_movie_name'] : $post->post_title;
	if ( in_array( 'cf_movie_name', $locks, true ) ) {
		$kept = (string) get_post_meta( $post_id, 'cf_movie_name', true );
		if ( $kept !== '' ) {
			$name = $kept;
		}
	}
	$poster = $meta['cf_poster_url'];
	$update = array(
		'ID'        => $post_id,
		'post_name' => $tmdb_id,
	);
	if ( ! in_array( 'cf_movie_name', $locks, true ) ) {
		$update['post_title'] = $name;
	}
	$content = (string) $post->post_content;
	if ( $poster !== '' && ( $content === '' || strpos( $content, 'poster-hero' ) !== false ) ) {
		$update['post_content'] = abh_movie_poster_hero_html( $name, $poster );
	}
	$saved = wp_update_post( $update, true );
	if ( is_wp_error( $saved ) ) {
		return $saved;
	}
	foreach ( $meta as $key => $value ) {
		if ( in_array( $key, $locks, true ) ) {
			continue;
		}
		update_post_meta( $post_id, $key, $value );
	}
	if ( $replace_poster ) {
		delete_post_thumbnail( $post_id );
		abh_attach_movie_poster( $post_id );
	}
	if ( function_exists( 'abh_frm6_sync_entry_for_movie' ) ) {
		abh_frm6_sync_entry_for_movie( $post_id );
	}
	// Categories are recorded only when a writeup is published/scheduled, not on TMDB refresh.
	clean_post_cache( $post_id );
	wp_cache_delete( 'abh_movie_id_' . $tmdb_id, 'abh' );
	return $post_id;
}

function abh_merge_movie_into( $from_id, $into_id ) {
	$from_id = (int) $from_id;
	$into_id = (int) $into_id;
	$from    = get_post( $from_id );
	$into    = get_post( $into_id );
	if ( ! $from || ! $into || $from->post_type !== 'movie' || $into->post_type !== 'movie' ) {
		return new WP_Error( 'not_movie', 'Both posts must be movies.' );
	}
	$old_slug  = $from->post_name;
	$new_slug  = $into->post_name;
	$copy_keys = array(
		'abh_editorial',
		'abh_fb_post_id',
		'abh_fb_post_url',
		'abh_fb_post_time',
		'abh_fb_image_ids',
		'abh_fb_physical_notes',
		'abh_fb_first_comment',
		'abh_fb_first_comment_link',
		'abh_fb_footer_viewing_options',
		'abh_editorial_manual',
		'abh_writeup_draft',
		'abh_writeup_draft_when',
		'abh_writeup_draft_fb',
		'abh_claude_angle',
		'abh_claude_related_ids',
		'abh_claude_physical_prompt',
	);
	foreach ( $copy_keys as $key ) {
		if ( get_post_meta( $into_id, $key, true ) ) {
			continue;
		}
		$val = get_post_meta( $from_id, $key, true );
		if ( $val !== '' && $val !== false && $val !== null ) {
			update_post_meta( $into_id, $key, $val );
		}
	}
	if ( function_exists( 'abh_edition_merge_rejected' ) ) {
		abh_edition_merge_rejected( $from_id, $into_id );
	}
	$kids = get_children(
		array(
			'post_parent' => $from_id,
			'post_type'   => 'abh_disc',
			'numberposts' => -1,
		)
	);
	foreach ( $kids as $kid ) {
		wp_update_post(
			array(
				'ID'          => $kid->ID,
				'post_parent' => $into_id,
			)
		);
	}
	add_post_meta( $into_id, '_wp_old_slug', $old_slug );
	abh_replace_movie_path_refs( $old_slug, $new_slug );
	wp_trash_post( $from_id );
	clean_post_cache( $into_id );
	return $into_id;
}

function abh_retarget_movie_tmdb( $old_slug, $new_tmdb ) {
	$old_slug = (string) $old_slug;
	$new_tmdb = (string) (int) $new_tmdb;
	$from_id  = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $old_slug ) : 0;
	if ( ! $from_id ) {
		return new WP_Error( 'missing', 'No movie at /movie/' . $old_slug . '/' );
	}
	$into_id = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $new_tmdb ) : 0;
	if ( $into_id && $into_id !== $from_id ) {
		$filled = abh_apply_tmdb_to_movie_post( $into_id, $new_tmdb, true );
		if ( is_wp_error( $filled ) ) {
			return $filled;
		}
		$merged = abh_merge_movie_into( $from_id, $into_id );
		if ( is_wp_error( $merged ) ) {
			return $merged;
		}
		return array(
			'action'  => 'merged',
			'post_id' => $into_id,
			'from'    => $old_slug,
			'to'      => $new_tmdb,
		);
	}
	$applied = abh_apply_tmdb_to_movie_post( $from_id, $new_tmdb, true );
	if ( is_wp_error( $applied ) ) {
		return $applied;
	}
	abh_replace_movie_path_refs( $old_slug, $new_tmdb );
	wp_cache_delete( 'abh_movie_id_' . $old_slug, 'abh' );
	return array(
		'action'  => 'retargeted',
		'post_id' => $from_id,
		'from'    => $old_slug,
		'to'      => $new_tmdb,
	);
}

function abh_tmdb_id_from_movie( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return 0;
	}
	$raw = get_post_meta( $movie_id, 'cf_tmdb_id', true );
	$id  = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $raw ) : preg_replace( '/[^0-9]/', '', (string) $raw );
	if ( (int) $id > 0 ) {
		return (int) $id;
	}
	$slug = get_post_field( 'post_name', $movie_id );
	$id   = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $slug ) : preg_replace( '/[^0-9]/', '', (string) $slug );
	return (int) $id;
}

function abh_tmdb_still_url( $file_path, $size = 'w1280' ) {
	$path = trim( (string) $file_path );
	if ( $path === '' ) {
		return '';
	}
	if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
		return esc_url_raw( $path );
	}
	if ( $path[0] !== '/' ) {
		$path = '/' . $path;
	}
	$size = preg_replace( '/[^a-z0-9]/', '', (string) $size );
	if ( $size === '' ) {
		$size = 'w1280';
	}
	return esc_url_raw( 'https://image.tmdb.org/t/p/' . $size . $path );
}

/**
 * TMDB backdrop paths, stills first, then posters if the set is short.
 *
 * @param int      $tmdb_id
 * @param int      $limit
 * @param string   $skip_path      Poster path already used as the featured image.
 * @param string[] $exclude_paths  Paths already pulled or discarded.
 * @return string[]
 */
function abh_tmdb_pick_still_paths( $tmdb_id, $limit = 4, $skip_path = '', $exclude_paths = array() ) {
	$tmdb_id = (int) $tmdb_id;
	$limit   = max( 1, (int) $limit );
	if ( $tmdb_id < 1 || ! function_exists( 'abh_tmdb_get_json' ) ) {
		return array();
	}
	$data = abh_tmdb_get_json( 'movie/' . $tmdb_id . '/images' );
	if ( ! is_array( $data ) ) {
		return array();
	}
	$skip = array_filter( array_map( 'strval', array_merge( array( trim( (string) $skip_path ) ), (array) $exclude_paths ) ) );
	$rank = function ( $rows ) use ( $skip ) {
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$path = isset( $row['file_path'] ) ? (string) $row['file_path'] : '';
			if ( $path === '' || in_array( $path, $skip, true ) ) {
				continue;
			}
			$width = isset( $row['width'] ) ? (int) $row['width'] : 0;
			if ( $width > 0 && $width < 780 ) {
				continue;
			}
			$lang  = isset( $row['iso_639_1'] ) ? trim( (string) $row['iso_639_1'] ) : '';
			$votes = isset( $row['vote_count'] ) ? (int) $row['vote_count'] : 0;
			$avg   = isset( $row['vote_average'] ) ? (float) $row['vote_average'] : 0.0;
			$out[] = array(
				'path'  => $path,
				'score' => ( $lang === '' ? 10000 : 0 ) + ( $votes * 20 ) + (int) round( $avg * 10 ) + min( $width, 4000 ) / 100,
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		return wp_list_pluck( $out, 'path' );
	};
	$paths = $rank( isset( $data['backdrops'] ) ? $data['backdrops'] : array() );
	if ( count( $paths ) < $limit ) {
		foreach ( $rank( isset( $data['posters'] ) ? $data['posters'] : array() ) as $path ) {
			if ( ! in_array( $path, $paths, true ) ) {
				$paths[] = $path;
			}
			if ( count( $paths ) >= $limit ) {
				break;
			}
		}
	}
	return array_slice( $paths, 0, $limit );
}

function abh_movie_existing_tmdb_still( $movie_id, $file_path ) {
	$movie_id  = (int) $movie_id;
	$file_path = (string) $file_path;
	if ( $movie_id < 1 || $file_path === '' ) {
		return 0;
	}
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_parent'    => $movie_id,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_abh_tmdb_file',
			'meta_value'     => $file_path,
		)
	);
	return $found ? (int) $found[0] : 0;
}

function abh_sideload_tmdb_still( $movie_id, $file_path ) {
	$movie_id = (int) $movie_id;
	$have     = abh_movie_existing_tmdb_still( $movie_id, $file_path );
	if ( $have > 0 && function_exists( 'abh_movie_attachment_file_ok' ) && abh_movie_attachment_file_ok( $have ) ) {
		if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
			$safe = abh_fb_prepare_imported_attachment( $have, $movie_id );
			if ( $safe > 0 ) {
				return $safe;
			}
		} else {
			return $have;
		}
	}
	$url = abh_tmdb_still_url( $file_path );
	if ( $url === '' || $movie_id < 1 ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$title = get_the_title( $movie_id );
	if ( $title === '' ) {
		$title = (string) get_post_meta( $movie_id, 'cf_movie_name', true );
	}
	if ( function_exists( 'abh_fb_gallery_importing' ) ) {
		abh_fb_gallery_importing( true );
	}
	$att = media_sideload_image( $url, $movie_id, $title, 'id' );
	if ( is_wp_error( $att ) || (int) $att < 1 ) {
		if ( function_exists( 'abh_fb_gallery_importing' ) ) {
			abh_fb_gallery_importing( false );
		}
		return 0;
	}
	$att = (int) $att;
	if ( function_exists( 'abh_fb_prepare_imported_attachment' ) ) {
		$safe = abh_fb_prepare_imported_attachment( $att, $movie_id );
		if ( $safe < 1 ) {
			if ( function_exists( 'abh_fb_gallery_importing' ) ) {
				abh_fb_gallery_importing( false );
			}
			return 0;
		}
		$att = $safe;
	}
	if ( function_exists( 'abh_fb_gallery_importing' ) ) {
		abh_fb_gallery_importing( false );
	}
	update_post_meta( $att, '_abh_tmdb_file', $file_path );
	update_post_meta( $att, '_abh_writeup_import', '1' );
	return $att;
}

/**
 * TMDB file paths already pulled for this movie (including removed stills).
 *
 * @param int $movie_id
 * @return string[]
 */
function abh_movie_tmdb_seen_paths( $movie_id ) {
	$raw = get_post_meta( (int) $movie_id, 'abh_tmdb_seen_paths', true );
	return is_array( $raw ) ? array_values( array_unique( array_filter( array_map( 'strval', $raw ) ) ) ) : array();
}

/**
 * @param int      $movie_id
 * @param string[] $paths
 */
function abh_movie_tmdb_remember_paths( $movie_id, $paths ) {
	$seen = abh_movie_tmdb_seen_paths( $movie_id );
	foreach ( (array) $paths as $path ) {
		$path = (string) $path;
		if ( $path !== '' && ! in_array( $path, $seen, true ) ) {
			$seen[] = $path;
		}
	}
	update_post_meta( (int) $movie_id, 'abh_tmdb_seen_paths', $seen );
}

/**
 * Sideload TMDB stills onto a movie writeup gallery.
 *
 * @param int   $movie_id
 * @param int   $limit
 * @param array $args {
 *   @type bool  $append    Keep current gallery IDs and add more.
 *   @type int[] $keep_ids  Gallery IDs to keep when appending. Null uses saved IDs.
 *   @type int   $max       Cap on gallery size after a pull.
 * }
 * @return int[]|WP_Error
 */
function abh_movie_pull_tmdb_writeup_photos( $movie_id, $limit = 4, $args = array() ) {
	$movie_id = (int) $movie_id;
	$limit    = max( 1, (int) $limit );
	$args     = wp_parse_args(
		$args,
		array(
			'append'   => false,
			'keep_ids' => null,
			'max'      => 12,
		)
	);
	$post = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return new WP_Error( 'abh_movie', 'Not a movie page.' );
	}
	$tmdb = abh_tmdb_id_from_movie( $movie_id );
	if ( $tmdb < 1 ) {
		return new WP_Error( 'abh_tmdb', 'This movie has no TMDB id.' );
	}
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return new WP_Error( 'abh_tmdb_key', 'Add a TMDB API key first.' );
	}
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 120 );
	}
	$keep = $args['keep_ids'];
	if ( $keep === null ) {
		$keep = get_post_meta( $movie_id, 'abh_fb_image_ids', true );
	}
	$keep = is_array( $keep ) ? array_values( array_unique( array_filter( array_map( 'intval', $keep ) ) ) ) : array();
	$append = ! empty( $args['append'] ) || $keep;
	$max    = max( $limit, (int) $args['max'] );
	if ( $append ) {
		$room = $max - count( $keep );
		if ( $room < 1 ) {
			return new WP_Error( 'abh_tmdb_full', 'The gallery already has ' . $max . ' photos. Remove some first, then pull more.' );
		}
		$limit = min( $limit, $room );
	} else {
		$keep = array();
	}
	$exclude = abh_movie_tmdb_seen_paths( $movie_id );
	if ( ! $exclude ) {
		$kids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => $movie_id,
				'posts_per_page' => 40,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => '_abh_tmdb_file',
			)
		);
		foreach ( $kids as $kid ) {
			$path = (string) get_post_meta( (int) $kid, '_abh_tmdb_file', true );
			if ( $path !== '' ) {
				$exclude[] = $path;
			}
		}
		if ( $exclude ) {
			abh_movie_tmdb_remember_paths( $movie_id, $exclude );
		}
	}
	foreach ( $keep as $aid ) {
		$path = (string) get_post_meta( $aid, '_abh_tmdb_file', true );
		if ( $path !== '' && ! in_array( $path, $exclude, true ) ) {
			$exclude[] = $path;
		}
	}
	$skip  = (string) get_post_meta( $movie_id, 'cf_poster_path', true );
	$paths = abh_tmdb_pick_still_paths( $tmdb, $limit, $skip, $exclude );
	if ( ! $paths ) {
		return new WP_Error( 'abh_tmdb_stills', $append ? 'TMDB has no more unused stills for this film.' : 'TMDB had no stills for this film.' );
	}
	$new = array();
	foreach ( $paths as $path ) {
		$att = abh_sideload_tmdb_still( $movie_id, $path );
		if ( $att > 0 ) {
			$new[] = $att;
		}
	}
	abh_movie_tmdb_remember_paths( $movie_id, $paths );
	$ids = $append ? array_merge( $keep, $new ) : $new;
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	if ( function_exists( 'abh_fb_sync_gallery_ids' ) ) {
		$ids = abh_fb_sync_gallery_ids( $movie_id, $ids );
	} elseif ( $ids ) {
		update_post_meta( $movie_id, 'abh_fb_image_ids', $ids );
	}
	if ( ! $ids ) {
		return new WP_Error( 'abh_tmdb_sideload', 'Could not download the TMDB stills.' );
	}
	return $ids;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh attach-posters',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$ids   = array();
			if ( $movie > 0 ) {
				$ids = array( $movie );
			} else {
				$ids = get_posts(
					array(
						'post_type'      => 'movie',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
			}
			$attached = 0;
			$repaired = 0;
			$skipped  = 0;
			$failed   = 0;
			foreach ( $ids as $id ) {
				$id    = (int) $id;
				$thumb = (int) get_post_thumbnail_id( $id );
				if ( $thumb && abh_movie_attachment_file_ok( $thumb ) ) {
					$skipped++;
					continue;
				}
				if ( abh_movie_poster_source_url( $id ) === '' ) {
					$skipped++;
					WP_CLI::log( 'skip (no poster source): ' . $id . ' ' . get_the_title( $id ) );
					continue;
				}
				$had_broken = ( $thumb > 0 && ! abh_movie_attachment_file_ok( $thumb ) );
				$att        = abh_attach_movie_poster( $id );
				if ( $att && abh_movie_attachment_file_ok( $att ) ) {
					if ( $had_broken ) {
						$repaired++;
						WP_CLI::log( 'repaired ' . $att . ' on ' . $id . ' ' . get_the_title( $id ) );
					} else {
						$attached++;
						WP_CLI::log( 'attached ' . $att . ' to ' . $id . ' ' . get_the_title( $id ) );
					}
				} else {
					$failed++;
					WP_CLI::warning( 'failed: ' . $id . ' ' . get_the_title( $id ) );
				}
			}
			WP_CLI::success( 'Attached ' . $attached . ', repaired ' . $repaired . ', skipped ' . $skipped . ', failed ' . $failed . '.' );
		}
	);
	WP_CLI::add_command(
		'abh refresh-tmdb',
		function ( $args, $assoc ) {
			$movie = isset( $assoc['movie'] ) ? (int) $assoc['movie'] : 0;
			$ids   = array();
			if ( $movie > 0 ) {
				$ids = array( $movie );
			} elseif ( ! empty( $args[0] ) && preg_match( '/^[0-9]+$/', (string) $args[0] ) ) {
				$by = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $args[0] ) : 0;
				if ( ! $by ) {
					WP_CLI::error( 'No movie post for TMDB ' . $args[0] );
				}
				$ids = array( $by );
			} else {
				$ids = get_posts(
					array(
						'post_type'      => 'movie',
						'post_status'    => 'publish',
						'posts_per_page' => -1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
			}
			$ok   = 0;
			$fail = 0;
			foreach ( $ids as $id ) {
				$id   = (int) $id;
				$tmdb = get_post_field( 'post_name', $id );
				if ( ! preg_match( '/^[0-9]+$/', (string) $tmdb ) ) {
					$fail++;
					WP_CLI::warning( 'skip (bad tmdb slug): ' . $id );
					continue;
				}
				$result = abh_apply_tmdb_to_movie_post( $id, $tmdb, false );
				if ( is_wp_error( $result ) ) {
					$fail++;
					WP_CLI::warning( $id . ' ' . get_the_title( $id ) . ': ' . $result->get_error_message() );
					continue;
				}
				$ok++;
				WP_CLI::log( 'refreshed ' . $id . ' ' . get_the_title( $id ) . ' cert=' . get_post_meta( $id, 'cf_certification', true ) );
			}
			WP_CLI::success( 'Refreshed ' . $ok . ', failed ' . $fail . '.' );
		}
	);
	WP_CLI::add_command(
		'abh retarget-tmdb',
		function ( $args ) {
			if ( count( $args ) < 2 || count( $args ) % 2 !== 0 ) {
				WP_CLI::error( 'Usage: wp abh retarget-tmdb <old-slug> <tmdb-id> [<old-slug> <tmdb-id> ...]' );
			}
			for ( $i = 0, $n = count( $args ); $i < $n; $i += 2 ) {
				$result = abh_retarget_movie_tmdb( $args[ $i ], $args[ $i + 1 ] );
				if ( is_wp_error( $result ) ) {
					WP_CLI::warning( $args[ $i ] . ' -> ' . $args[ $i + 1 ] . ': ' . $result->get_error_message() );
					continue;
				}
				WP_CLI::log( $result['action'] . ' ' . $result['from'] . ' -> ' . $result['to'] . ' (post ' . $result['post_id'] . ')' );
			}
			wp_cache_flush();
			WP_CLI::success( 'Done.' );
		}
	);
}
