<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field key => source for Form 6 Movie Details backfill.
 * Sources are post meta keys, except __tmdb_id__ (movie post_name)
 * and __user_id__ (always 4, Adam; leftover from the retired Movie Index view).
 *
 * Mapping taken from form 6 Create Post action 6392 custom fields
 * plus field 144 (User ID) and collection fields stored on real entries.
 */
function abh_frm6_backfill_field_map() {
	return array(
		'movie_search'             => 'cf_movie_name',
		'tmdb_id'                  => '__tmdb_id__',
		'imdb_id'                  => 'cf_imdb_id',
		'overview'                 => 'cf_overview',
		'release_year'             => 'cf_release_year',
		'poster_url'               => 'cf_poster_url',
		'genres'                   => 'cf_genres',
		'runtime'                  => 'cf_runtime',
		'production_companies'     => 'cf_production_companies',
		'production_countries'     => 'cf_production_countries',
		'spoken_languages'         => 'cf_spoken_languages',
		'original_language'        => 'cf_original_language',
		'origin_country'           => 'cf_origin_country',
		'video'                    => 'cf_video',
		'adult'                    => 'cf_adult',
		'director_name'            => 'cf_director',
		'writer_names'             => 'cf_writers',
		'cast_names'               => 'cf_cast',
		'tagline'                  => 'cf_tagline',
		'status'                   => 'cf_status',
		'release_date'             => 'cf_release_date',
		'budget'                   => 'cf_budget',
		'revenue'                  => 'cf_revenue',
		'popularity'               => 'cf_popularity',
		'vote_average'             => 'cf_vote_average',
		'vote_count'               => 'cf_vote_count',
		'homepage'                 => 'cf_homepage',
		'original_title'           => 'cf_original_title',
		'poster_path'              => 'cf_poster_path',
		'backdrop_path'            => 'cf_backdrop_path',
		'backdrop_url'             => 'cf_backdrop_url',
		'collection_id'            => 'cf_collection_id',
		'collection_name'          => 'cf_collection_name',
		'collection_poster_url'    => 'cf_collection_poster_url',
		'collection_backdrop_url'  => 'cf_collection_backdrop_url',
		'crew_detail'              => 'cf_crew_detail',
		'cast_detail'              => 'cf_cast_detail',
		'tmdb_raw'                 => 'cf_tmdb_raw',
		'wqhv9'                    => '__user_id__',
	);
}

function abh_frm6_backfill_field_id( $key ) {
	$id = 0;
	if ( function_exists( 'abh_frm_field_id' ) ) {
		$id = (int) abh_frm_field_id( $key );
	}
	if ( ! $id && class_exists( 'FrmField' ) && method_exists( 'FrmField', 'get_id_by_key' ) ) {
		$id = (int) FrmField::get_id_by_key( $key );
	}
	return $id;
}

function abh_frm6_backfill_field_value( $post, $source ) {
	if ( $source === '__tmdb_id__' ) {
		return (string) $post->post_name;
	}
	if ( $source === '__user_id__' ) {
		return '4';
	}
	$value = get_post_meta( $post->ID, $source, true );
	if ( is_array( $value ) || is_object( $value ) ) {
		$value = wp_json_encode( $value );
	}
	if ( $value === false || $value === null ) {
		return '';
	}
	return is_string( $value ) ? $value : (string) $value;
}

function abh_frm6_insert_entry_for_movie( $post, $form_id, $field_ids ) {
	global $wpdb;

	$name = get_post_meta( $post->ID, 'cf_movie_name', true );
	if ( ! is_string( $name ) || $name === '' ) {
		$name = $post->post_title;
	}

	$now = current_time( 'mysql' );
	$key = '';
	if ( class_exists( 'FrmAppHelper' ) && method_exists( 'FrmAppHelper', 'get_unique_key' ) ) {
		$key = FrmAppHelper::get_unique_key( '', $wpdb->prefix . 'frm_items', 'item_key' );
	}
	if ( $key === '' ) {
		$key = 'abh' . $post->ID;
	}

	$inserted = $wpdb->insert(
		$wpdb->prefix . 'frm_items',
		array(
			'item_key'       => $key,
			'name'           => $name,
			'description'    => wp_json_encode(
				array(
					'browser'  => 'wp-cli',
					'referrer' => 'abh backfill-frm-entries',
				)
			),
			'ip'             => '127.0.0.1',
			'form_id'        => $form_id,
			'post_id'        => (int) $post->ID,
			'user_id'        => 4,
			'parent_item_id' => 0,
			'is_draft'       => 0,
			'updated_by'     => 4,
			'created_at'     => $now,
			'updated_at'     => $now,
		),
		array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s' )
	);

	if ( ! $inserted ) {
		return new WP_Error( 'frm_item_insert', $wpdb->last_error ? $wpdb->last_error : 'insert frm_items failed' );
	}

	$item_id = (int) $wpdb->insert_id;
	if ( $item_id < 1 ) {
		return new WP_Error( 'frm_item_id', 'missing insert_id after frm_items insert' );
	}

	foreach ( $field_ids as $field_id => $source ) {
		$field_id = (int) $field_id;
		if ( $field_id < 1 ) {
			continue;
		}
		$value = abh_frm6_backfill_field_value( $post, $source );
		if ( $value === '' ) {
			continue;
		}
		$meta_ok = $wpdb->insert(
			$wpdb->prefix . 'frm_item_metas',
			array(
				'meta_value' => $value,
				'field_id'   => $field_id,
				'item_id'    => $item_id,
				'created_at' => $now,
			),
			array( '%s', '%d', '%d', '%s' )
		);
		if ( ! $meta_ok ) {
			return new WP_Error(
				'frm_meta_insert',
				'entry ' . $item_id . ' field ' . $field_id . ': ' . ( $wpdb->last_error ? $wpdb->last_error : 'insert frm_item_metas failed' )
			);
		}
	}

	return $item_id;
}

function abh_frm6_sync_entry_for_movie( $post_id ) {
	global $wpdb;
	$post_id = (int) $post_id;
	$post    = get_post( $post_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return 0;
	}
	$form_id = function_exists( 'abh_frm_form_id' ) ? (int) abh_frm_form_id( 'movie-details' ) : 6;
	$item_id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT id FROM {$wpdb->prefix}frm_items WHERE form_id = %d AND post_id = %d LIMIT 1",
			$form_id,
			$post_id
		)
	);
	if ( $item_id < 1 ) {
		return 0;
	}
	$name = get_post_meta( $post_id, 'cf_movie_name', true );
	if ( ! is_string( $name ) || $name === '' ) {
		$name = $post->post_title;
	}
	$wpdb->update(
		$wpdb->prefix . 'frm_items',
		array(
			'name'       => $name,
			'updated_at' => current_time( 'mysql' ),
		),
		array( 'id' => $item_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	foreach ( abh_frm6_backfill_field_map() as $key => $source ) {
		$fid = abh_frm6_backfill_field_id( $key );
		if ( $fid < 1 ) {
			continue;
		}
		$value = abh_frm6_backfill_field_value( $post, $source );
		$have  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$wpdb->prefix}frm_item_metas WHERE item_id = %d AND field_id = %d LIMIT 1",
				$item_id,
				$fid
			)
		);
		if ( $value === '' ) {
			if ( $have ) {
				$wpdb->delete(
					$wpdb->prefix . 'frm_item_metas',
					array( 'id' => (int) $have ),
					array( '%d' )
				);
			}
			continue;
		}
		if ( $have ) {
			$wpdb->update(
				$wpdb->prefix . 'frm_item_metas',
				array( 'meta_value' => $value ),
				array( 'id' => (int) $have ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$wpdb->prefix . 'frm_item_metas',
				array(
					'meta_value' => $value,
					'field_id'   => $fid,
					'item_id'    => $item_id,
					'created_at' => current_time( 'mysql' ),
				),
				array( '%s', '%d', '%d', '%s' )
			);
		}
	}
	return $item_id;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh backfill-frm-entries',
		function ( $args, $assoc_args ) {
			global $wpdb;

			if ( ! class_exists( 'FrmField' ) ) {
				WP_CLI::error( 'Formidable is not loaded.' );
			}

			$form_id = function_exists( 'abh_frm_form_id' ) ? (int) abh_frm_form_id( 'movie-details' ) : 6;
			if ( $form_id < 1 ) {
				$form_id = 6;
			}

			$field_ids = array();
			foreach ( abh_frm6_backfill_field_map() as $key => $source ) {
				$fid = abh_frm6_backfill_field_id( $key );
				if ( $fid > 0 ) {
					$field_ids[ $fid ] = $source;
				}
			}

			$user_field = abh_frm6_backfill_field_id( 'wqhv9' );
			if ( $user_field < 1 ) {
				$user_field = 144;
			}
			$field_ids[ $user_field ] = '__user_id__';

			$movie_ids = get_posts(
				array(
					'post_type'      => 'movie',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);

			$created = 0;
			$skipped = 0;
			$errors  = 0;

			foreach ( $movie_ids as $movie_id ) {
				$movie_id = (int) $movie_id;
				$exists   = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$wpdb->prefix}frm_items WHERE form_id = %d AND post_id = %d LIMIT 1",
						$form_id,
						$movie_id
					)
				);
				if ( $exists ) {
					$skipped++;
					continue;
				}

				$post = get_post( $movie_id );
				if ( ! $post || $post->post_type !== 'movie' || $post->post_status !== 'publish' ) {
					$skipped++;
					continue;
				}

				$result = abh_frm6_insert_entry_for_movie( $post, $form_id, $field_ids );
				if ( is_wp_error( $result ) ) {
					$errors++;
					WP_CLI::warning( 'movie ' . $movie_id . ': ' . $result->get_error_message() );
					continue;
				}
				$created++;
				WP_CLI::log( 'created entry ' . $result . ' for movie ' . $movie_id . ' (' . $post->post_name . ')' );
			}

			WP_CLI::success(
				'created=' . $created . ' skipped=' . $skipped . ' errors=' . $errors
			);
		}
	);
}
