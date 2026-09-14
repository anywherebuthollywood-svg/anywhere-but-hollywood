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

function abh_tmdb_search_movie( $title, $year ) {
	$title = trim( (string) $title );
	$year  = (string) $year;
	if ( $title === '' ) {
		return null;
	}
	$data = abh_tmdb_get_json(
		'search/movie',
		array(
			'query'         => $title,
			'year'          => $year,
			'include_adult' => 'false',
		)
	);
	$results = isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array();
	if ( $results ) {
		return $results[0];
	}
	$data = abh_tmdb_get_json(
		'search/movie',
		array(
			'query'         => $title,
			'include_adult' => 'false',
		)
	);
	$all = isset( $data['results'] ) && is_array( $data['results'] ) ? $data['results'] : array();
	if ( ! $all ) {
		return null;
	}
	$want = function_exists( 'abh_normalize_movie_title' ) ? abh_normalize_movie_title( $title ) : strtolower( $title );
	$named = array();
	foreach ( $all as $row ) {
		$got = isset( $row['title'] ) ? $row['title'] : '';
		$norm = function_exists( 'abh_normalize_movie_title' ) ? abh_normalize_movie_title( $got ) : strtolower( $got );
		if ( $norm === $want ) {
			$named[] = $row;
		}
	}
	$pool = $named ? $named : $all;
	foreach ( $pool as $row ) {
		$rd = isset( $row['release_date'] ) ? substr( (string) $row['release_date'], 0, 4 ) : '';
		if ( $rd === $year ) {
			return $row;
		}
	}
	return $named ? $named[0] : null;
}

function abh_tmdb_movie_payload( $tmdb_id ) {
	$data = abh_tmdb_get_json(
		'movie/' . (int) $tmdb_id,
		array(
			'language'           => 'en-US',
			'append_to_response' => 'credits',
		)
	);
	return is_array( $data ) && ! empty( $data['id'] ) ? $data : null;
}

function abh_movie_meta_from_tmdb( $details ) {
	$crew = isset( $details['credits']['crew'] ) ? $details['credits']['crew'] : array();
	$cast = isset( $details['credits']['cast'] ) ? $details['credits']['cast'] : array();
	$directors = array();
	$writers   = array();
	foreach ( $crew as $c ) {
		$job = isset( $c['job'] ) ? $c['job'] : '';
		if ( $job === 'Director' ) {
			$directors[] = $c['name'];
		}
		if ( in_array( $job, array( 'Writer', 'Screenplay', 'Author', 'Story', 'Novel' ), true ) ) {
			$writers[] = $c['name'];
		}
	}
	$top_cast = array();
	foreach ( array_slice( $cast, 0, 10 ) as $c ) {
		$top_cast[] = $c['name'] . ( ! empty( $c['character'] ) ? ' (' . $c['character'] . ')' : '' );
	}
	$poster = ! empty( $details['poster_path'] ) ? 'https://image.tmdb.org/t/p/w500' . $details['poster_path'] : '';
	$back   = ! empty( $details['backdrop_path'] ) ? 'https://image.tmdb.org/t/p/w1280' . $details['backdrop_path'] : '';
	$year   = ! empty( $details['release_date'] ) ? substr( $details['release_date'], 0, 4 ) : '';
	return array(
		'cf_movie_name'            => isset( $details['title'] ) ? $details['title'] : '',
		'cf_original_title'        => isset( $details['original_title'] ) ? $details['original_title'] : '',
		'cf_imdb_id'               => isset( $details['imdb_id'] ) ? $details['imdb_id'] : '',
		'cf_overview'              => isset( $details['overview'] ) ? $details['overview'] : '',
		'cf_tagline'               => isset( $details['tagline'] ) ? $details['tagline'] : '',
		'cf_status'                => isset( $details['status'] ) ? $details['status'] : '',
		'cf_release_date'          => isset( $details['release_date'] ) ? $details['release_date'] : '',
		'cf_release_year'          => $year,
		'cf_runtime'               => isset( $details['runtime'] ) ? (string) $details['runtime'] : '',
		'cf_poster_path'           => isset( $details['poster_path'] ) ? $details['poster_path'] : '',
		'cf_poster_url'            => $poster,
		'cf_backdrop_path'         => isset( $details['backdrop_path'] ) ? $details['backdrop_path'] : '',
		'cf_backdrop_url'          => $back,
		'cf_genres'                => implode( ', ', wp_list_pluck( isset( $details['genres'] ) ? $details['genres'] : array(), 'name' ) ),
		'cf_production_companies'  => implode( ', ', wp_list_pluck( isset( $details['production_companies'] ) ? $details['production_companies'] : array(), 'name' ) ),
		'cf_production_countries'  => implode( ', ', wp_list_pluck( isset( $details['production_countries'] ) ? $details['production_countries'] : array(), 'name' ) ),
		'cf_spoken_languages'      => implode( ', ', wp_list_pluck( isset( $details['spoken_languages'] ) ? $details['spoken_languages'] : array(), 'english_name' ) ),
		'cf_original_language'     => isset( $details['original_language'] ) ? $details['original_language'] : '',
		'cf_director'              => implode( ', ', array_unique( $directors ) ),
		'cf_writers'               => implode( ', ', array_unique( $writers ) ),
		'cf_cast'                  => implode( ', ', $top_cast ),
		'cf_vote_average'          => isset( $details['vote_average'] ) ? (string) $details['vote_average'] : '',
		'cf_vote_count'            => isset( $details['vote_count'] ) ? (string) $details['vote_count'] : '',
		'cf_popularity'            => isset( $details['popularity'] ) ? (string) $details['popularity'] : '',
		'cf_budget'                => isset( $details['budget'] ) ? (string) $details['budget'] : '',
		'cf_revenue'               => isset( $details['revenue'] ) ? (string) $details['revenue'] : '',
		'cf_homepage'              => isset( $details['homepage'] ) ? $details['homepage'] : '',
	);
}

function abh_movie_poster_source_url( $post_id ) {
	$post_id = (int) $post_id;
	$url     = get_post_meta( $post_id, 'cf_poster_url', true );
	if ( is_string( $url ) && $url !== '' ) {
		return esc_url_raw( $url );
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
		return esc_url_raw( $m[1] );
	}
	return '';
}

function abh_attach_movie_poster( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return 0;
	}
	$existing = (int) get_post_thumbnail_id( $post_id );
	if ( $existing ) {
		return $existing;
	}
	$url = abh_movie_poster_source_url( $post_id );
	if ( $url === '' ) {
		return 0;
	}
	$local = attachment_url_to_postid( $url );
	if ( $local ) {
		set_post_thumbnail( $post_id, $local );
		return (int) $local;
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
		if ( get_post_thumbnail_id( $post_id ) ) {
			return;
		}
		abh_attach_movie_poster( (int) $post_id );
	},
	20
);

function abh_ensure_movie_page( $title, $year ) {
	$existing = abh_find_movie_post_by_title_year( $title, $year );
	if ( $existing ) {
		return $existing;
	}
	$hit = abh_tmdb_search_movie( $title, $year );
	if ( ! $hit || empty( $hit['id'] ) ) {
		return 0;
	}
	$tmdb = (string) (int) $hit['id'];
	$by_slug = function_exists( 'abh_movie_post_id_from_tmdb' ) ? abh_movie_post_id_from_tmdb( $tmdb ) : 0;
	if ( $by_slug ) {
		return $by_slug;
	}
	$details = abh_tmdb_movie_payload( $tmdb );
	if ( ! $details ) {
		return 0;
	}
	$meta   = abh_movie_meta_from_tmdb( $details );
	$name   = $meta['cf_movie_name'] !== '' ? $meta['cf_movie_name'] : $title;
	$poster = $meta['cf_poster_url'];
	$content = '';
	if ( $poster !== '' ) {
		$content = '<div class="poster-hero" style="--poster-bg: url(\'' . esc_url( $poster ) . '\');"><img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $name ) . '" /></div>';
	}
	$post_id = wp_insert_post(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'post_author'    => 4,
			'post_title'     => $name,
			'post_name'      => $tmdb,
			'post_content'   => $content,
			'comment_status' => 'open',
		),
		true
	);
	if ( is_wp_error( $post_id ) || ! $post_id ) {
		return 0;
	}
	foreach ( $meta as $key => $value ) {
		update_post_meta( $post_id, $key, $value );
	}
	abh_attach_movie_poster( (int) $post_id );
	clean_post_cache( $post_id );
	return (int) $post_id;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh attach-posters',
		function () {
			$ids = get_posts(
				array(
					'post_type'      => 'movie',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$attached = 0;
			$skipped  = 0;
			$failed   = 0;
			foreach ( $ids as $id ) {
				$id = (int) $id;
				if ( get_post_thumbnail_id( $id ) ) {
					$skipped++;
					continue;
				}
				if ( abh_movie_poster_source_url( $id ) === '' ) {
					$skipped++;
					WP_CLI::log( 'skip (no poster): ' . $id );
					continue;
				}
				$att = abh_attach_movie_poster( $id );
				if ( $att ) {
					$attached++;
					WP_CLI::log( 'attached ' . $att . ' to ' . $id );
				} else {
					$failed++;
					WP_CLI::warning( 'failed: ' . $id );
				}
			}
			WP_CLI::success( 'Attached ' . $attached . ', skipped ' . $skipped . ', failed ' . $failed . '.' );
		}
	);
}
