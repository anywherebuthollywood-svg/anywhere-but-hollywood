<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_is_facebook_in_app( $ua = '' ) {
	$ua = $ua !== '' ? $ua : ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '' );
	return (bool) preg_match( '/FBAN|FBAV|FB_IAB|FBIOS|FB4A|Instagram|Messenger/i', $ua );
}

add_filter(
	'body_class',
	function ( $classes ) {
		if ( abh_is_facebook_in_app() ) {
			$classes[] = 'abh-is-fbia';
		}
		return $classes;
	}
);

function abh_guest_log_markup() {
	if ( is_user_logged_in() || ! is_singular( 'movie' ) ) {
		return '';
	}
	$tmdb = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	if ( $tmdb === '' ) {
		return '';
	}
	$star_svg = function_exists( 'abh_star_svg' ) ? abh_star_svg() : '';
	$html     = '<div class="abh-guest-log" data-tmdb="' . esc_attr( $tmdb ) . '">';
	$html    .= '<button type="button" class="abh-submit button abh-guest-watched abh-gold-hover" aria-pressed="false">I watched this</button>';
	$html    .= '<div class="abh-guest-stars" role="radiogroup" aria-label="Rate this movie">';
	for ( $i = 1; $i <= 5; $i++ ) {
		$label = $i === 1 ? '1 star' : $i . ' stars';
		$html .= '<button type="button" class="abh-guest-star" data-rating="' . $i . '" role="radio" aria-checked="false" aria-label="' . esc_attr( $label ) . '">' . $star_svg . '</button>';
	}
	$html .= '</div>';
	$html .= '<button type="button" class="abh-library-login abh-login-gate abh-library-notes-link" data-login-title="Save with notes" data-login-copy="Create a free account to keep ratings, notes, and viewing dates.">Save with notes</button>';
	$html .= '<p class="abh-guest-keep" hidden>Saved on this device. <button type="button" class="abh-guest-keep-link abh-login-gate" data-login-title="Keep your log" data-login-copy="Create a free account so this rating stays with you.">Create a free account</button> to keep it.</p>';
	$html .= '<p class="abh-guest-progress">Rate 3 films and your recommendations are ready.</p>';
	$html .= '</div>';
	return $html;
}

function abh_movie_related_name_set( $raw, $from_cast = false, $limit = 0 ) {
	$raw = is_string( $raw ) ? trim( $raw ) : '';
	if ( $raw === '' ) {
		return array();
	}
	if ( $from_cast && function_exists( 'abh_movie_cast_names' ) ) {
		$names = abh_movie_cast_names( $raw );
	} else {
		$names = array_map( 'trim', explode( ',', $raw ) );
	}
	$set = array();
	foreach ( $names as $name ) {
		$name = strtolower( preg_replace( '/\s+/', ' ', (string) $name ) );
		$name = trim( $name );
		if ( $name !== '' ) {
			$set[ $name ] = true;
		}
		// Billing order is the stored order, so the first N names are the leads.
		if ( $limit > 0 && count( $set ) >= $limit ) {
			break;
		}
	}
	return $set;
}

function abh_movie_related_country_set( $movie_id ) {
	$raw = trim( (string) get_post_meta( $movie_id, 'cf_production_countries', true ) );
	if ( $raw === '' ) {
		$raw = trim( (string) get_post_meta( $movie_id, 'cf_origin_country', true ) );
	}
	$set = array();
	foreach ( preg_split( '/\s*,\s*/', $raw ) as $part ) {
		$part = trim( (string) $part );
		if ( $part === '' ) {
			continue;
		}
		$code = function_exists( 'abh_disc_match_country' ) ? abh_disc_match_country( $part ) : '';
		$key  = $code !== '' ? $code : strtolower( preg_replace( '/\s+/', ' ', $part ) );
		if ( $key !== '' ) {
			$set[ $key ] = true;
		}
	}
	return $set;
}

function abh_movie_related_country_match_set( $codes ) {
	if ( ! $codes ) {
		return array();
	}
	$match = $codes;
	unset( $match['US'], $match['united states'], $match['united states of america'] );
	return $match;
}

function abh_movie_related_fingerprint( $movie_id ) {
	$movie_id  = (int) $movie_id;
	$directors = abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_director', true ) );
	$writers   = abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_writers', true ) );
	$camera    = abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_cinematography', true ) );
	$music     = abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_music', true ) );
	$cast      = abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_cast', true ), true, 6 );
	$collection = array();
	$coll_id    = preg_replace( '/\D/', '', (string) get_post_meta( $movie_id, 'cf_collection_id', true ) );
	if ( $coll_id !== '' ) {
		$collection[ 'id:' . $coll_id ] = true;
	} else {
		$collection = abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_collection_name', true ) );
	}
	return array(
		'genres'         => abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_genres', true ) ),
		'directors'      => $directors,
		'writers'        => $writers,
		'cinematography' => $camera,
		'music'          => $music,
		'cast'           => $cast,
		'people'         => $directors + $writers + $camera + $music + $cast,
		'studios'        => abh_movie_related_name_set( (string) get_post_meta( $movie_id, 'cf_production_companies', true ) ),
		'collection'     => $collection,
		'countries'      => abh_movie_related_country_set( $movie_id ),
		'year'           => (int) get_post_meta( $movie_id, 'cf_release_year', true ),
	);
}

function abh_movie_related_set_count( $left, $right ) {
	if ( ! $left || ! $right ) {
		return 0;
	}
	return count( array_intersect_key( $left, $right ) );
}

function abh_movie_related_fp_set( $fingerprint, $key ) {
	return ( is_array( $fingerprint ) && isset( $fingerprint[ $key ] ) && is_array( $fingerprint[ $key ] ) ) ? $fingerprint[ $key ] : array();
}

/**
 * Document frequency of every term, per category, across the candidate corpus.
 *
 * @param array $fingerprints id => fingerprint.
 * @return array category => term => number of films carrying it.
 */
function abh_movie_related_df( $fingerprints ) {
	$df = array();
	foreach ( $fingerprints as $fingerprint ) {
		foreach ( array( 'genres', 'directors', 'writers', 'cinematography', 'music', 'cast', 'studios', 'countries' ) as $kind ) {
			$set = abh_movie_related_fp_set( $fingerprint, $kind );
			foreach ( $set as $term => $unused ) {
				if ( ! isset( $df[ $kind ][ $term ] ) ) {
					$df[ $kind ][ $term ] = 0;
				}
				$df[ $kind ][ $term ]++;
			}
		}
	}
	return $df;
}

/**
 * Inverse document frequency, normalised to roughly 0..1.
 *
 * A term in every film scores ~0, a term carried by one film scores ~1. This is
 * what separates a shared director from a shared "Comedy", and what deflates
 * boilerplate studios without a hardcoded blocklist.
 */
function abh_movie_related_term_weight( $kind, $term, $df, $corpus ) {
	$corpus = (int) $corpus;
	$seen   = isset( $df[ $kind ][ $term ] ) ? (int) $df[ $kind ][ $term ] : 0;
	if ( $corpus < 2 || $seen < 1 ) {
		return 1.0;
	}
	$weight = log( ( $corpus + 1 ) / ( $seen + 1 ) ) / log( $corpus + 1 );
	if ( $weight < 0.05 ) {
		$weight = 0.05;
	}
	return $weight > 1.0 ? 1.0 : $weight;
}

/**
 * Weighted overlap of two term sets: every shared term contributes its category
 * base weight damped by how common that term is in the corpus.
 *
 * $decay lowers the value of later entries in an ordered set. Cast is stored in
 * billing order, so a shared lead is worth more than a shared bit player.
 */
function abh_movie_related_set_weight( $left, $right, $base, $kind, $df, $corpus, $decay = 0.0 ) {
	if ( ! $left || ! $right ) {
		return 0.0;
	}
	$sum = 0.0;
	$i   = 0;
	foreach ( $left as $term => $unused ) {
		if ( isset( $right[ $term ] ) ) {
			$factor = $decay > 0.0 ? max( 0.3, 1.0 - ( $decay * $i ) ) : 1.0;
			$sum   += $base * $factor * abh_movie_related_term_weight( $kind, $term, $df, $corpus );
		}
		$i++;
	}
	return $sum;
}

/**
 * Score one candidate fingerprint against the source.
 *
 * $df and $corpus are the corpus statistics from abh_movie_related_df(). When
 * they are absent the original flat weights are used, so callers that only have
 * two fingerprints still get a sane ordering.
 */
function abh_movie_related_fingerprint_score( $source, $other, $df = array(), $corpus = 0 ) {
	$genres     = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'genres' ), abh_movie_related_fp_set( $other, 'genres' ) );
	$directors  = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'directors' ), abh_movie_related_fp_set( $other, 'directors' ) );
	$people     = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'people' ), abh_movie_related_fp_set( $other, 'people' ) );
	$studios    = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'studios' ), abh_movie_related_fp_set( $other, 'studios' ) );
	$collection = abh_movie_related_set_count( abh_movie_related_fp_set( $source, 'collection' ), abh_movie_related_fp_set( $other, 'collection' ) );
	$source_countries = abh_movie_related_country_match_set( abh_movie_related_fp_set( $source, 'countries' ) );
	$other_countries  = abh_movie_related_fp_set( $other, 'countries' );
	$countries        = $source_countries ? abh_movie_related_set_count( $source_countries, $other_countries ) : 0;
	if ( $collection < 1 && $people < 1 && ( $genres + $countries ) < 2 ) {
		return 0;
	}
	$source_year = (int) $source['year'];
	$other_year  = (int) $other['year'];
	$same_decade = $source_year >= 1900 && $other_year >= 1900 && (int) floor( $source_year / 10 ) === (int) floor( $other_year / 10 );

	if ( ! $df || $corpus < 2 ) {
		$score  = $collection ? 16 : 0;
		$score += 10 * $directors;
		$score += 6 * max( 0, $people - $directors );
		$score += 3 * $genres;
		$score += 4 * $countries;
		$score += 2 * $studios;
		return $score + ( $same_decade ? 1 : 0 );
	}

	$score  = $collection ? 24.0 : 0.0;
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'directors' ), abh_movie_related_fp_set( $other, 'directors' ), 14, 'directors', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'writers' ), abh_movie_related_fp_set( $other, 'writers' ), 8, 'writers', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'cinematography' ), abh_movie_related_fp_set( $other, 'cinematography' ), 5, 'cinematography', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'music' ), abh_movie_related_fp_set( $other, 'music' ), 5, 'music', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'cast' ), abh_movie_related_fp_set( $other, 'cast' ), 5, 'cast', $df, $corpus, 0.14 );
	$score += abh_movie_related_set_weight( $source_countries, $other_countries, 5, 'countries', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'genres' ), abh_movie_related_fp_set( $other, 'genres' ), 4, 'genres', $df, $corpus );
	$score += abh_movie_related_set_weight( abh_movie_related_fp_set( $source, 'studios' ), abh_movie_related_fp_set( $other, 'studios' ), 3, 'studios', $df, $corpus );
	return $score + ( $same_decade ? 1.0 : 0.0 );
}

function abh_movie_related_tmdb_ids( $movie_id, $seen, $need ) {
	$need = (int) $need;
	if ( $need < 1 ) {
		return array();
	}
	$source = abh_movie_related_fingerprint( $movie_id );
	if ( ! $source['genres'] && ! $source['people'] && ! $source['collection'] ) {
		return array();
	}
	$q = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => 400,
			'post__not_in'           => array_map( 'intval', array_keys( $seen ) ),
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				array(
					'key'     => 'abh_editorial',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	$candidates = array();
	foreach ( $q->posts as $id ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $seen[ $id ] ) ) {
			continue;
		}
		$candidates[] = $id;
	}
	if ( ! $candidates ) {
		return array();
	}

	// One bulk meta prime, then one fingerprint per film that is reused for the
	// corpus statistics and for scoring. Without the statistics every shared
	// term is worth its flat weight, which is how "Comedy" ends up ranking
	// alongside a shared cinematographer.
	update_meta_cache( 'post', $candidates );
	$fingerprints = array();
	foreach ( $candidates as $id ) {
		$fingerprints[ $id ] = abh_movie_related_fingerprint( $id );
	}
	$df     = abh_movie_related_df( $fingerprints );
	$corpus = count( $fingerprints );

	$scored = array();
	foreach ( $candidates as $id ) {
		$score = abh_movie_related_fingerprint_score( $source, $fingerprints[ $id ], $df, $corpus );
		if ( $score < 1 ) {
			continue;
		}
		$scored[] = array(
			'id'    => $id,
			'score' => $score,
			'date'  => (string) get_post_field( 'post_date', $id ),
		);
	}
	usort(
		$scored,
		function ( $a, $b ) {
			if ( $a['score'] !== $b['score'] ) {
				return $b['score'] <=> $a['score'];
			}
			return strcmp( $b['date'], $a['date'] );
		}
	);
	return array_slice( wp_list_pluck( $scored, 'id' ), 0, $need );
}

function abh_movie_related_ids( $movie_id, $limit = 6 ) {
	$movie_id = (int) $movie_id;
	$limit    = max( 1, min( 8, (int) $limit ) );
	$ids      = array();
	$seen     = array( $movie_id => true );

	$push = function ( $id ) use ( &$ids, &$seen, $limit ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $seen[ $id ] ) || count( $ids ) >= $limit ) {
			return;
		}
		if ( function_exists( 'abh_claude_related_is_on_site' ) && ! abh_claude_related_is_on_site( $id ) ) {
			return;
		}
		$seen[ $id ] = true;
		$ids[]       = $id;
	};

	if ( function_exists( 'abh_claude_related_cards' ) ) {
		$picked = get_post_meta( $movie_id, 'abh_claude_related_ids', true );
		foreach ( abh_claude_related_cards( $picked ) as $card ) {
			$push( isset( $card['id'] ) ? $card['id'] : 0 );
		}
	}

	if ( count( $ids ) < $limit ) {
		// $push, not the scorer, is what enforces on-site, so the ranked list has
		// to be walked until enough on-site films fill the row. Slicing to exactly
		// the remaining need let an off-site high scorer burn a slot: the row then
		// fell through to the recency fallback while a ranked on-site film sat one
		// place below the cut. Over-fetch instead — every candidate is already
		// fingerprinted and scored, so the extra ids cost an array copy, not a query.
		$want = max( ( $limit - count( $ids ) ) * 4, 24 );
		foreach ( abh_movie_related_tmdb_ids( $movie_id, $seen, $want ) as $id ) {
			$push( $id );
		}
	}

	if ( count( $ids ) < $limit ) {
		$q = new WP_Query(
			array(
				'post_type'              => 'movie',
				'post_status'            => 'publish',
				'posts_per_page'         => 24,
				'post__not_in'           => array_keys( $seen ),
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'     => 'abh_editorial',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);
		foreach ( $q->posts as $post ) {
			$push( $post->ID );
			if ( count( $ids ) >= $limit ) {
				break;
			}
		}
		wp_reset_postdata();
	}

	return $ids;
}

function abh_movie_more_like_this_markup( $movie_id = 0 ) {
	$movie_id = $movie_id ? (int) $movie_id : (int) get_the_ID();
	if ( $movie_id < 1 ) {
		return '';
	}
	$ids = abh_movie_related_ids( $movie_id, 6 );
	if ( ! $ids ) {
		return '';
	}
	$html  = '<section class="abh-more-like" aria-label="More like this">';
	$html .= '<h2 class="abh-more-like-title">More like this</h2>';
	$html .= '<ul class="abh-more-like-list">';
	foreach ( $ids as $id ) {
		$label  = function_exists( 'abh_claude_movie_label_parts' ) ? abh_claude_movie_label_parts( $id ) : array( 'title' => get_the_title( $id ), 'year' => '' );
		$title  = $label['title'] !== '' ? $label['title'] : get_the_title( $id );
		$year   = $label['year'];
		$link   = get_permalink( $id );
		$poster = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $id ) : '';
		if ( $poster === '' && function_exists( 'abh_movie_poster_source_url' ) ) {
			$poster = abh_movie_poster_source_url( $id );
		}
		$caption = $year !== '' ? $title . ' (' . $year . ')' : $title;
		$html   .= '<li class="abh-more-like-card">';
		$html   .= '<a href="' . esc_url( $link ) . '">';
		if ( is_string( $poster ) && $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="" width="160" height="240" loading="lazy" />';
		} else {
			$html .= '<span class="abh-more-like-placeholder" aria-hidden="true"></span>';
		}
		$html .= '<span class="abh-more-like-name">' . esc_html( $caption ) . '</span>';
		$html .= '</a></li>';
	}
	$html .= '</ul>';
	if ( ! is_user_logged_in() ) {
		$html .= '<p class="abh-more-like-account">These share the film\'s fingerprint. <button type="button" class="abh-guest-keep-link abh-login-gate" data-login-title="Films picked for you" data-login-copy="Create a free account and the same scoring uses the films you rate.">Create an account</button> and the same scoring uses your ratings.</p>';
	}
	$html .= '</section>';
	return $html;
}

function abh_comment_verify_markup() {
	$user = wp_get_current_user();
	if ( ! ( $user instanceof WP_User ) || $user->ID < 1 ) {
		return '';
	}
	$html  = '<div class="abh-comment-verify">';
	$html .= '<p class="abh-comment-verify-copy">Confirm your email to join the discussion. Check your inbox for the link we sent.</p>';
	$html .= '<form class="abh-comment-verify-form" method="post" action="">';
	$html .= wp_nonce_field( 'abh_verify_resend', 'abh_verify_resend_nonce', true, false );
	$html .= '<input type="hidden" name="abh_verify_email" value="' . esc_attr( $user->user_email ) . '" />';
	$html .= '<input type="hidden" name="abh_verify_resend" value="1" />';
	$html .= '<button type="submit" class="abh-submit button">Send a new link</button>';
	$html .= '</form></div>';
	return $html;
}

add_filter(
	'comment_form_fields',
	function ( $fields ) {
		if ( ! is_user_logged_in() || ! function_exists( 'abh_user_email_is_verified' ) ) {
			return $fields;
		}
		if ( abh_user_email_is_verified( wp_get_current_user() ) ) {
			return $fields;
		}
		return array();
	},
	30
);

add_filter(
	'comment_form_defaults',
	function ( $defaults ) {
		if ( ! is_user_logged_in() || ! function_exists( 'abh_user_email_is_verified' ) ) {
			return $defaults;
		}
		if ( abh_user_email_is_verified( wp_get_current_user() ) ) {
			return $defaults;
		}
		$defaults['comment_field']        = '';
		$defaults['submit_field']         = '';
		$defaults['logged_in_as']         = abh_comment_verify_markup();
		$defaults['must_log_in']          = '';
		$defaults['comment_notes_before'] = '';
		$defaults['comment_notes_after']  = '';
		return $defaults;
	},
	30
);

add_filter(
	'preprocess_comment',
	function ( $commentdata ) {
		$user_id = get_current_user_id();
		if ( $user_id && function_exists( 'abh_user_email_is_verified' ) && ! abh_user_email_is_verified( $user_id ) ) {
			wp_die(
				'Confirm your email before commenting. Check your inbox for the confirmation link.',
				'Confirm your email',
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}
		return $commentdata;
	},
	1
);

add_action(
	'wp_ajax_abh_import_guest_library',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		if ( ! function_exists( 'abh_library_save' ) ) {
			wp_send_json_success( array( 'imported' => 0 ) );
		}
		$raw   = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '';
		$items = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		if ( ! is_array( $items ) ) {
			wp_send_json_success( array( 'imported' => 0 ) );
		}
		$user_id = get_current_user_id();
		$n       = 0;
		$failed  = 0;
		foreach ( array_slice( $items, 0, 20 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$tmdb = isset( $item['tmdb_id'] ) ? (string) $item['tmdb_id'] : '';
			$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
			if ( $tmdb === '' ) {
				continue;
			}
			if ( function_exists( 'abh_library_get_by_tmdb' ) && abh_library_get_by_tmdb( $user_id, $tmdb ) ) {
				continue;
			}
			$rating  = isset( $item['rating'] ) ? (int) $item['rating'] : 0;
			$watched = ! empty( $item['watched'] ) || $rating >= 1;
			$row     = abh_library_save(
				$user_id,
				array(
					'tmdb_id'  => $tmdb,
					'rating'   => $rating >= 1 && $rating <= 5 ? $rating : '',
					'watched'  => $watched,
					'viewings' => $watched ? array( array( 'watched_at' => wp_date( 'Y-m-d' ), 'format' => '' ) ) : array(),
				)
			);
			if ( is_wp_error( $row ) ) {
				$failed++;
				continue;
			}
			$n++;
		}
		wp_send_json_success( array( 'imported' => $n, 'failed' => $failed ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() ) {
			return;
		}
		$css  = '.abh-fbia-banner{margin:0;padding:.7rem .9rem;background:#1c3a4a;color:#f7f3ea;font-size:.92rem;line-height:1.4}';
		$css .= '.abh-fbia-banner p{margin:0 0 .45rem}';
		$css .= '.abh-fbia-banner-actions{display:flex;flex-wrap:wrap;gap:.5rem}';
		$css .= '.abh-fbia-banner button,.abh-fbia-banner a{appearance:none;margin:0;padding:.35rem .7rem;border:1px solid #e8c27a;border-radius:999px;background:transparent;color:#e8c27a;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}';
		$css .= '.movie-page-watch{display:grid;grid-template-columns:minmax(0,1fr);gap:20px 28px;margin:0 0 1.25rem;width:100%;align-items:start}';
		$css .= '.movie-page-watch .abh-discs,.movie-page-columns .abh-discs{margin:0 0 1.25rem;padding:22px 24px 18px;background:#fff;border-radius:20px;border:1px solid rgba(0,0,0,.08);overflow:visible}';
		$css .= '.movie-page-tmdb .abh-disc-list,.movie-page-columns .abh-disc-list{grid-template-columns:1fr}';
		$css .= '.movie-page-columns .abh-justwatch{margin:0 0 1.25rem}';
		$css .= 'body.single-movie .movie-page-layout .abh-library-actions{justify-content:flex-start!important;text-align:left!important;margin:2px 0 12px}';
		$css .= 'body.single-movie .movie-page-layout .movie-page-heading .abh-movie-share{text-align:right}';
		$css .= 'body.single-movie .movie-page-layout .movie-page-heading .abh-movie-share .abh-movie-share-list{justify-content:flex-end}';
		$css .= '@media (max-width:768px){';
		$css .= '.movie-page-watch{grid-template-columns:1fr;gap:16px}';
		$css .= '.movie-page-watch .abh-discs,.movie-page-columns .abh-discs{margin:0}';
		$css .= 'body.single-movie .movie-page-layout .movie-page-heading{flex-direction:column;align-items:stretch;justify-content:flex-start;gap:10px}';
		$css .= 'body.single-movie .movie-page-layout .movie-page-heading .movie-page-title{flex:none;width:100%}';
		$css .= 'body.single-movie .movie-page-layout .movie-page-heading .abh-movie-share{width:100%;text-align:left;margin:0 0 .5rem}';
		$css .= 'body.single-movie .movie-page-layout .movie-page-heading .abh-movie-share .abh-movie-share-list{justify-content:flex-start}';
		$css .= '}';
		$css .= '.abh-guest-log{display:flex;flex-wrap:wrap;align-items:center;gap:.55rem .9rem;width:100%;margin:0}';
		$css .= '.abh-guest-watched[aria-pressed="true"]{filter:none!important;box-shadow:inset 0 0 0 2px #2A4657!important}';
		$css .= '.abh-guest-stars{display:flex;gap:2px}';
		$css .= '.abh-guest-star{appearance:none;margin:0;padding:2px;border:0;background:transparent;color:#c5ced4;cursor:pointer;width:32px;height:32px}';
		$css .= '.abh-guest-star svg{width:26px;height:26px;display:block;fill:currentColor}';
		$css .= '.abh-guest-star.is-on{color:#d4a017}';
		$css .= '.abh-library-notes-link,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:hover,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:focus{appearance:none;margin:0;padding:0;border:0;background:none!important;box-shadow:none!important;color:#5c6f7c;font:inherit;font-size:.92rem;font-weight:700;text-decoration:underline;text-underline-offset:3px;cursor:pointer;transform:none}';
		$css .= 'body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:hover,body.single-movie .abh-library-actions button.abh-library-login.abh-library-notes-link:focus{color:#a5874c}';
		$css .= '.abh-guest-keep,.abh-guest-progress{width:100%;margin:0;color:#5c6f7c;font-size:.88rem}';
		$css .= '.abh-guest-keep[hidden]{display:none!important}';
		$css .= '.abh-guest-keep-link{appearance:none;margin:0;padding:0;border:0;background:none;color:#a5874c;font:inherit;font-weight:700;text-decoration:underline;text-underline-offset:2px;cursor:pointer}';
		$css .= '.abh-more-like{margin:1.75rem 0 0;padding-top:1.25rem;border-top:1px solid #e2e8ec}';
		$css .= '.abh-more-like-title{margin:0 0 .85rem;font-size:1.15rem}';
		$css .= '.abh-more-like-list{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(118px,1fr));gap:12px}';
		$css .= '.abh-more-like-card a{display:flex;flex-direction:column;gap:.4rem;color:inherit;text-decoration:none}';
		$css .= '.abh-more-like-card img,.abh-more-like-placeholder{width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:8px;background:#d7e0e6}';
		$css .= '.abh-more-like-name{font-size:.82rem;line-height:1.25;font-weight:600;color:#2A4657}';
		$css .= '.abh-more-like-account{margin:.9rem 0 0;color:#5c6f7c;font-size:.88rem;line-height:1.45}';
		$css .= '.abh-comment-verify{max-width:26rem;margin:0 0 1rem;padding:.85rem .95rem;border:1px solid #d5dee3;border-radius:10px;background:#f7f9fa}';
		$css .= '.abh-comment-verify-copy{margin:0 0 .7rem;color:#304657;font-weight:600;font-size:.95rem}';
		$css .= '.abh-comment-verify-form{margin:0}';
		$css .= 'body.abh-is-fbia .abh-google-login,body.abh-is-fbia .abh-login-social,body.abh-is-fbia .abh-comment-login-social,body.abh-is-fbia .abh-login-divider{display:none!important}';
		wp_register_style( 'abh-fb-visit', false, array(), '1.8' );
		wp_enqueue_style( 'abh-fb-visit' );
		wp_add_inline_style( 'abh-fb-visit', $css );
	}
);

add_action(
	'wp_body_open',
	function () {
		if ( is_admin() || is_user_logged_in() || ! abh_is_facebook_in_app() ) {
			return;
		}
		echo '<div class="abh-fbia-banner" role="status">';
		echo '<p>Google sign-in often fails inside Facebook. Open this page in Safari or Chrome, or use email.</p>';
		echo '<div class="abh-fbia-banner-actions">';
		echo '<button type="button" class="abh-fbia-open">Open in browser</button>';
		echo '<button type="button" class="abh-fbia-copy">Copy link</button>';
		echo '</div></div>';
	}
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() ) {
			return;
		}
		$ajax  = admin_url( 'admin-ajax.php' );
		$nonce = is_user_logged_in() ? wp_create_nonce( 'abh_library' ) : '';
		?>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var KEY = "abh_guest_library";
  function loadGuest() {
    try {
      var raw = localStorage.getItem(KEY);
      return raw ? JSON.parse(raw) : {};
    } catch (err) {
      return {};
    }
  }
  function saveGuest(data) {
    try {
      localStorage.setItem(KEY, JSON.stringify(data));
    } catch (err) {}
  }
  var box = document.querySelector(".abh-guest-log");
  if (box) {
    var tmdb = box.getAttribute("data-tmdb") || "";
    var data = loadGuest();
    var row = tmdb && data[tmdb] ? data[tmdb] : { watched: false, rating: 0 };
    var watchedBtn = box.querySelector(".abh-guest-watched");
    var keep = box.querySelector(".abh-guest-keep");
    var progress = box.querySelector(".abh-guest-progress");
    var GOAL = 3;
    function guestCount() {
      var all = loadGuest();
      var n = 0;
      Object.keys(all).forEach(function (id) {
        var item = all[id];
        if (item && (item.watched || (item.rating | 0) >= 1)) n++;
      });
      return n;
    }
    function paintProgress() {
      if (!progress) return;
      var n = guestCount();
      var left = GOAL - n;
      if (left <= 0) {
        progress.innerHTML = '<button type="button" class="abh-guest-keep-link abh-login-gate" data-login-title="Your recommendations" data-login-copy="Create a free account to see recommendations based on the films you rated.">Create an account</button> to see your personal recommendations.';
        return;
      }
      var noun = left === 1 ? "film" : "films";
      var more = n > 0 ? " more" : "";
      progress.textContent = "Rate " + left + more + " " + noun + " and your recommendations are ready.";
    }
    function paint() {
      if (watchedBtn) watchedBtn.setAttribute("aria-pressed", row.watched ? "true" : "false");
      box.querySelectorAll(".abh-guest-star").forEach(function (btn) {
        var n = parseInt(btn.getAttribute("data-rating"), 10);
        btn.classList.toggle("is-on", n <= (row.rating || 0));
        btn.setAttribute("aria-checked", n === (row.rating || 0) ? "true" : "false");
      });
      if (keep) keep.hidden = !(row.watched || row.rating);
      paintProgress();
    }
    function persist() {
      if (!tmdb) return;
      var all = loadGuest();
      if (row.watched || row.rating) all[tmdb] = { watched: !!row.watched, rating: row.rating || 0 };
      else delete all[tmdb];
      saveGuest(all);
      paint();
    }
    paint();
    if (watchedBtn) {
      watchedBtn.addEventListener("click", function () {
        row.watched = !row.watched;
        persist();
      });
    }
    box.addEventListener("click", function (e) {
      var star = e.target.closest(".abh-guest-star");
      if (!star) return;
      var next = parseInt(star.getAttribute("data-rating"), 10) || 0;
      row.rating = next === row.rating ? 0 : next;
      if (row.rating) row.watched = true;
      persist();
    });
  }
  <?php if ( is_user_logged_in() ) : ?>
  (function importGuest() {
    var ajax = <?php echo wp_json_encode( $ajax ); ?>;
    var nonce = <?php echo wp_json_encode( $nonce ); ?>;
    var data = loadGuest();
    var items = Object.keys(data).map(function (tmdb) {
      return { tmdb_id: tmdb, watched: !!data[tmdb].watched, rating: data[tmdb].rating || 0 };
    }).filter(function (item) { return item.tmdb_id && (item.watched || item.rating); });
    if (!items.length) return;
    var body = new URLSearchParams();
    body.set("action", "abh_import_guest_library");
    body.set("nonce", nonce);
    body.set("items", JSON.stringify(items));
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (payload) {
      if (!payload || !payload.success || !payload.data) return;
      var failed = parseInt(payload.data.failed, 10) || 0;
      if (failed) return;
      try { localStorage.removeItem(KEY); } catch (err) {}
      var imported = parseInt(payload.data.imported, 10) || 0;
      if (imported > 0 && !sessionStorage.getItem("abh_guest_imported")) {
        sessionStorage.setItem("abh_guest_imported", "1");
        window.location.reload();
      }
    }).catch(function () {});
  })();
  <?php endif; ?>
  var banner = document.querySelector(".abh-fbia-banner");
  if (banner) {
    var openBtn = banner.querySelector(".abh-fbia-open");
    var copyBtn = banner.querySelector(".abh-fbia-copy");
    if (openBtn) {
      openBtn.addEventListener("click", function () {
        var url = window.location.href;
        var ua = navigator.userAgent || "";
        if (/Android/i.test(ua)) {
          var path = window.location.host + window.location.pathname + window.location.search + window.location.hash;
          window.location.href = "intent://" + path + "#Intent;scheme=" + window.location.protocol.replace(":", "") + ";package=com.android.chrome;S.browser_fallback_url=" + encodeURIComponent(url) + ";end";
          return;
        }
        window.location.href = "x-safari-" + url;
      });
    }
    if (copyBtn) {
      copyBtn.addEventListener("click", function () {
        var url = window.location.href;
        var done = function () { copyBtn.textContent = "Copied"; };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(url).then(done).catch(function () {
            window.prompt("Copy this link", url);
          });
        } else {
          window.prompt("Copy this link", url);
        }
      });
    }
  }
});
</script>
		<?php
	},
	20
);
