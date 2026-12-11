<?php
/**
 * Local-only helpers for the taste Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * The suite needs a member with a real history — loves, a viewing, a
 * saved film, a public comment and a private note that must never surface —
 * and it needs the pool to contain a film the ranking should reach. Both are
 * built here from the catalog itself rather than from fixed ids, so the test
 * does not break when a film is unpublished.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'seed';
$login  = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhtaste';
$pass   = getenv( 'ABH_TEST_PASSWORD' ) ? getenv( 'ABH_TEST_PASSWORD' ) : 'Local-playwright-1';
$token  = 'abhtastenote';
// A second member, whose shelf of twenty films loved equally would otherwise
// land on the taste the rest of the suite drives.
$ties_login = 'abhtasteties';

function abh_taste_test_user( $login, $pass ) {
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		return $user;
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.com',
			'user_pass'    => $pass,
			'display_name' => 'Taste Member',
			'nickname'     => 'Taste Member',
			'role'         => 'subscriber',
		)
	);
	return is_wp_error( $user_id ) ? false : get_userdata( $user_id );
}

function abh_taste_test_reset( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	if ( function_exists( 'abh_library_table' ) && function_exists( 'abh_library_delete_row' ) ) {
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d', $user_id ) );
		foreach ( (array) $ids as $row_id ) {
			abh_library_delete_row( (int) $row_id, $user_id );
		}
	}
	$comments = get_comments(
		array(
			'user_id' => $user_id,
			'status'  => 'all',
			'number'  => 0,
		)
	);
	foreach ( (array) $comments as $comment ) {
		wp_delete_comment( (int) $comment->comment_ID, true );
	}
	if ( function_exists( 'abh_taste_forget' ) ) {
		abh_taste_forget( $user_id );
	}
	delete_user_meta( $user_id, 'abh_taste_hidden' );
	delete_user_meta( $user_id, 'abh_taste_seen' );
	delete_user_meta( $user_id, 'abh_taste_undo' );
	delete_user_meta( $user_id, 'abh_taste_seed_slot' );
	if ( function_exists( 'abh_taste_desk_meta_key' ) ) {
		delete_user_meta( $user_id, abh_taste_desk_meta_key() );
	}
}

/**
 * The pool the ranking can draw from, in catalog order, films with a readable
 * writeup and at least one genre. Seeds stay on writeup films so the harness is
 * independent of the ranking's own pool rule.
 */
function abh_taste_test_pool() {
	$ids = get_posts(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'fields'      => 'ids',
			'numberposts' => -1,
			'meta_query'  => array(
				array(
					'key'     => 'abh_editorial',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	if ( ! $ids ) {
		return array();
	}
	update_meta_cache( 'post', $ids );
	$pool = array();
	foreach ( $ids as $id ) {
		if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $id ) ) {
			continue;
		}
		if ( function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $id ) ) {
			continue;
		}
		if ( trim( (string) get_post_meta( $id, 'cf_genres', true ) ) === '' ) {
			continue;
		}
		$pool[] = (int) $id;
	}
	return $pool;
}

function abh_taste_test_genres( $id ) {
	$genres = array_map( 'trim', explode( ',', (string) get_post_meta( (int) $id, 'cf_genres', true ) ) );
	return array_values( array_filter( array_map( 'strtolower', $genres ) ) );
}

function abh_taste_test_label( $id ) {
	$label = function_exists( 'abh_claude_movie_label_parts' )
		? abh_claude_movie_label_parts( $id )
		: array( 'title' => get_the_title( $id ), 'year' => '' );
	$title = $label['title'] !== '' ? $label['title'] : get_the_title( $id );
	return $label['year'] !== '' ? $title . ' (' . $label['year'] . ')' : $title;
}

/**
 * A film built for one assertion, then deleted.
 *
 * The catalog case cannot be proved from the site's own films: whether a film
 * without a writeup lands in the row depends on the member's neighbours that
 * day. So the fixture gives one film a genre pair nothing else in the catalog
 * carries — which makes it the closest neighbour by construction — and no
 * writeup at all. A film may also be given a writeup that is still a draft, to
 * prove the row links its catalog page rather than the unpublished prose.
 */
function abh_taste_test_film( $slug, $title, $genres, $director, $year, $poster, $writeup, $draft = false ) {
	$id = wp_insert_post(
		array(
			'post_type'    => 'movie',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => '',
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	update_post_meta( $id, 'cf_movie_name', $title );
	update_post_meta( $id, 'cf_release_year', (string) $year );
	update_post_meta( $id, 'cf_genres', $genres );
	update_post_meta( $id, 'cf_director', $director );
	update_post_meta( $id, 'cf_poster_path', $poster );
	update_post_meta( $id, 'cf_origin_country', 'JP' );
	update_post_meta( $id, 'cf_production_countries', 'Japan' );
	update_post_meta( $id, 'cf_production_companies', 'Art Theatre Guild' );
	if ( $writeup !== '' ) {
		update_post_meta( $id, 'abh_editorial', $writeup );
	}
	if ( $draft ) {
		update_post_meta( $id, 'abh_writeup_draft', '1' );
	}
	return (int) $id;
}

function abh_taste_test_delete_fixtures() {
	foreach ( (array) get_option( 'abh_taste_test_fixture', array() ) as $id ) {
		if ( get_post( (int) $id ) ) {
			wp_delete_post( (int) $id, true );
		}
	}
	delete_option( 'abh_taste_test_fixture' );
	// TMDB payloads planted for the fixtures, so a mint is answered from the
	// object cache rather than the network. Left behind they would answer for a
	// TMDB id the catalog does not have.
	foreach ( (array) get_option( 'abh_taste_test_transient', array() ) as $key ) {
		delete_transient( (string) $key );
	}
	delete_option( 'abh_taste_test_transient' );
	delete_option( 'abh_taste_test_doomed' );
}

/**
 * A TMDB payload for an id this suite invented.
 *
 * The mint a gone pick goes through asks TMDB what the film is so it can guess
 * categories. Planting the payload as the transient that call would have filled
 * keeps the assertion about the page coming back, not about the network.
 */
function abh_taste_test_tmdb_payload( $tmdb, $title ) {
	$key = 'abh_tmdb_payload_' . (int) $tmdb;
	set_transient(
		$key,
		array(
			'id'           => (int) $tmdb,
			'title'        => (string) $title,
			'release_date' => '1969-06-01',
			'overview'     => 'A fixture film for the picks suite.',
			'genres'       => array(),
			'keywords'     => array( 'keywords' => array() ),
		),
		HOUR_IN_SECONDS
	);
	$keys   = (array) get_option( 'abh_taste_test_transient', array() );
	$keys[] = $key;
	update_option( 'abh_taste_test_transient', array_values( array_unique( $keys ) ), false );
}

function abh_taste_test_fixture_ids() {
	return array_map( 'intval', (array) get_option( 'abh_taste_test_fixture', array() ) );
}

if ( $action === 'seed' ) {
	// The profile row only exists on a public member page, and the profile
	// rewrite is registered only while social profiles are on. Keep the value
	// the site had so cleanup can put it back.
	$social = (string) get_option( 'abh_social_enabled', '0' );
	if ( false === get_option( 'abh_taste_test_social', false ) ) {
		update_option( 'abh_taste_test_social', $social, true );
	}
	update_option( 'abh_social_enabled', '1', true );
	if ( function_exists( 'abh_profile_register_rewrites' ) ) {
		abh_profile_register_rewrites();
	}

	$user = abh_taste_test_user( $login, $pass );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the taste member.' ) ) . "\n";
		return;
	}
	abh_taste_test_reset( $user->ID );
	// A previous run that died mid-test may have left its fixture films behind.
	abh_taste_test_delete_fixtures();
	update_user_meta( $user->ID, 'abh_profile_public', '1' );

	$pool = abh_taste_test_pool();
	if ( count( $pool ) < 8 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Not enough films with writeups to seed from.' ) ) . "\n";
		return;
	}

	$groups = array();
	foreach ( $pool as $id ) {
		foreach ( abh_taste_test_genres( $id ) as $genre ) {
			$groups[ $genre ][] = $id;
		}
	}
	uasort(
		$groups,
		function ( $a, $b ) {
			return count( $b ) <=> count( $a );
		}
	);

	// A hub is only useful when the ranking has something to reach for: a film
	// outside the seeds that shares at least two genres with them, which is what
	// clears the fingerprint score's own floor.
	$hub       = '';
	$seeds     = array();
	$expected  = 0;
	$shared    = 0;
	foreach ( $groups as $genre => $ids ) {
		if ( count( $ids ) < 5 ) {
			continue;
		}
		$trio   = array_slice( $ids, 0, 3 );
		$wanted = array();
		foreach ( $trio as $id ) {
			foreach ( abh_taste_test_genres( $id ) as $term ) {
				$wanted[ $term ] = true;
			}
		}
		$best_id = 0;
		$best    = 0;
		$seed_fp = array();
		foreach ( $trio as $seed_id ) {
			if ( function_exists( 'abh_movie_related_fingerprint' ) ) {
				$seed_fp[ (int) $seed_id ] = abh_movie_related_fingerprint( (int) $seed_id );
			}
		}
		foreach ( $pool as $id ) {
			if ( in_array( $id, $trio, true ) ) {
				continue;
			}
			if ( function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id ) ) {
				continue;
			}
			if ( function_exists( 'abh_taste_page_has_face' ) && ! abh_taste_page_has_face( $id ) ) {
				continue;
			}
			$hits = 0;
			foreach ( abh_taste_test_genres( $id ) as $term ) {
				if ( isset( $wanted[ $term ] ) ) {
					$hits++;
				}
			}
			if ( $hits < 2 ) {
				continue;
			}
			// Genre overlap on the TMDB line is not enough: the ranker only
			// scores a neighbour that pair_relates to a seed (crew, collection,
			// or a distinctive genre in a close era). Pick from that set or the
			// test asks for a film the mixer will never see.
			$relates = false;
			if ( function_exists( 'abh_taste_pair_relates' ) && function_exists( 'abh_movie_related_fingerprint' ) ) {
				$fp = abh_movie_related_fingerprint( (int) $id );
				foreach ( $seed_fp as $seed_id => $print ) {
					if ( abh_taste_pair_relates( (int) $seed_id, (int) $id, $print, $fp ) ) {
						$relates = true;
						break;
					}
				}
			} else {
				$relates = true;
			}
			if ( ! $relates ) {
				continue;
			}
			if ( $hits > $best ) {
				$best    = $hits;
				$best_id = $id;
			}
		}
		if ( $best >= 2 ) {
			$hub      = $genre;
			$seeds    = $trio;
			$expected = $best_id;
			$shared   = $best;
			break;
		}
	}
	if ( ! $seeds ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'No genre hub with a two-genre neighbour.' ) ) . "\n";
		return;
	}

	$avoid = 0;
	foreach ( $pool as $id ) {
		if ( ! in_array( $id, $seeds, true ) && $id !== $expected ) {
			$avoid = $id;
		}
	}

	$token = $token . substr( md5( (string) $user->ID . microtime() ), 0, 6 );
	$saved = array();
	foreach ( $seeds as $index => $post_id ) {
		$result = abh_library_save(
			$user->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $post_id ),
				'movie_post_id' => (int) $post_id,
				// Loved, not scored: the site dropped star ratings, so the
				// strongest thing a shelf can say is the heart.
				'loved'         => 1,
				// The private note: read by the ranking, never to be printed.
				'notes'         => 0 === $index
					? $token . ' — a ' . $hub . ' night. The print was rough, the room was cold, and it was still the best two hours of the month.'
					: '',
				'watched'       => 1,
				'viewings'      => array(
					array(
						'watched_at' => gmdate( 'Y-m-d' ),
						'format'     => 'Blu-ray',
					),
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $result->get_error_message() ) ) . "\n";
			return;
		}
		$saved[] = (int) $post_id;
	}

	// One saved film: intent rather than memory.
	foreach ( $groups[ $hub ] as $id ) {
		if ( in_array( $id, $saved, true ) || (int) $id === (int) $expected ) {
			continue;
		}
		abh_library_save(
			$user->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $id ),
				'movie_post_id' => (int) $id,
				'watched'       => 0,
			)
		);
		break;
	}

	// One film seen and not loved: no heart, but a viewing all the same. Seeing
	// a film is a statement of its own — it says which shelf this member
	// reaches for, and the ranker has to weigh it as one.
	$seen_only = 0;
	if ( $avoid ) {
		$seen = abh_library_save(
			$user->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $avoid ),
				'movie_post_id' => (int) $avoid,
				'watched'       => 1,
			)
		);
		if ( ! is_wp_error( $seen ) ) {
			$seen_only = (int) $avoid;
		}
	}

	$comment_id = wp_insert_comment(
		array(
			'comment_post_ID'      => $saved[0],
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'comment_content'      => 'Second time round and the ending still lands.',
			'comment_approved'     => 1,
			'user_id'              => $user->ID,
		)
	);
	update_user_meta( $user->ID, 'abh_taste_test_token', $token );

	$path = wp_parse_url( abh_profile_url( $user ), PHP_URL_PATH );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'                     => true,
			'user_id'                => (int) $user->ID,
			'login'                  => $login,
			'password'               => $pass,
			'profile'                => is_string( $path ) ? $path : '',
			'hub'                    => $hub,
			'seeds'                  => array_map( 'abh_taste_test_label', $saved ),
			'expected_id'            => (int) $expected,
			'expected'               => abh_taste_test_label( $expected ),
			'expected_shared_genres' => (int) $shared,
			'comment'                => (int) $comment_id,
			// A film on the shelf that was seen and not loved: the probe
			// checks its weight is a positive one, scaled by obscurity.
			'seen_only'              => (int) $seen_only,
			'token'                  => $token,
		)
	) . "\n";
	return;
}


if ( $action === 'fixtures' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}
	abh_taste_test_delete_fixtures();

	// A real poster from the catalog, so the fixture tiles look like the rest.
	$pool   = abh_taste_test_pool();
	$poster = $pool ? trim( (string) get_post_meta( $pool[0], 'cf_poster_path', true ) ) : '';
	if ( $poster === '' ) {
		$poster = '/taste-probe.jpg';
	}

	// One genre pair, carried by five films: a source to rate, a catalog
	// neighbour that must be recommended without a writeup, two more with
	// identical fingerprints — one with a writeup, one without — so the
	// tie-break is observable, and one whose writeup is a draft, so the row
	// recommends the page without ever holding out the unpublished prose.
	$genres = 'Taste Probe Alpha, Taste Probe Beta';
	$token  = 'abhdraftprobe' . substr( md5( (string) $user->ID . microtime() ), 0, 6 );
	$source = abh_taste_test_film( '9900001', 'Taste Probe Source', $genres, 'Probe Ensemble', 1955, $poster, '' );
	$catalog = abh_taste_test_film( '9900002', 'Taste Probe Catalog Neighbour', $genres, 'Probe Ensemble', 1956, $poster, '' );
	$written = abh_taste_test_film( '9900003', 'Taste Probe Tie Written', $genres, 'Probe Ensemble', 1957, $poster, 'A writeup written for the taste fixture, and long enough to count as one.' );
	$bare    = abh_taste_test_film( '9900004', 'Taste Probe Tie Bare', $genres, 'Probe Ensemble', 1957, $poster, '' );
	$draft   = abh_taste_test_film( '9900005', 'Taste Probe Draft Hidden', $genres, 'Probe Ensemble', 1956, $poster, $token . ' is still a draft, and no visitor should read it.', true );
	if ( ! $source || ! $catalog || ! $written || ! $bare || ! $draft ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the catalog fixture films.' ) ) . "\n";
		return;
	}
	update_option( 'abh_taste_test_fixture', array( $source, $catalog, $written, $bare, $draft ), false );

	$saved = abh_library_save(
		$user->ID,
		array(
			'tmdb_id'       => '9900001',
			'movie_post_id' => (int) $source,
			// Loved, not scored: the fixture film is the member's taste
			// source, and loving a film is how the site records that now.
			'loved'         => 1,
			'watched'       => 1,
			'viewings'      => array(
				array(
					'watched_at' => gmdate( 'Y-m-d' ),
					'format'     => 'Blu-ray',
				),
			),
		)
	);
	if ( is_wp_error( $saved ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $saved->get_error_message() ) ) . "\n";
		return;
	}

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'            => true,
			'source'        => (int) $source,
			'catalog'       => (int) $catalog,
			'written'       => (int) $written,
			'bare'          => (int) $bare,
			'draft'         => (int) $draft,
			'catalog_title' => 'Taste Probe Catalog Neighbour',
			'catalog_url'   => (string) get_permalink( $catalog ),
			'draft_title'   => 'Taste Probe Draft Hidden',
			'draft_url'     => (string) get_permalink( $draft ),
			// Planted in the draft writeup: no page a visitor can reach may show it.
			'draft_token'   => $token,
		)
	) . "\n";
	return;
}

if ( $action === 'gone' ) {
	// A pick whose film has no page any more. The row is cached for twelve
	// hours, so a film trashed after the row was built leaves a tile pointing at
	// a 404 — which is what a member clicking it used to get. The tile now mints
	// the entry on the way through, the way the header search does, and this
	// action hands the suite both halves of the markup: the tile while the film
	// is still published, and the tile once it is not.
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}
	$tmdb = '9900006';
	$pool = abh_taste_test_pool();
	$poster = $pool ? trim( (string) get_post_meta( $pool[0], 'cf_poster_path', true ) ) : '';
	if ( $poster === '' ) {
		$poster = '/taste-probe.jpg';
	}
	$doomed = abh_taste_test_film(
		$tmdb,
		'Taste Probe Doomed Pick',
		'Taste Probe Alpha, Taste Probe Beta',
		'Probe Ensemble',
		1969,
		$poster,
		''
	);
	if ( ! $doomed ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the doomed pick fixture.' ) ) . "\n";
		return;
	}
	update_post_meta( $doomed, 'cf_tmdb_id', $tmdb );
	update_option( 'abh_taste_test_fixture', array_merge( abh_taste_test_fixture_ids(), array( (int) $doomed ) ), false );
	update_option( 'abh_taste_test_doomed', (int) $doomed, false );
	abh_taste_test_tmdb_payload( $tmdb, 'Taste Probe Doomed Pick' );

	$item = abh_taste_item_payload( (int) $doomed, 90, array( 'Because you loved a probe film' ) );
	if ( ! $item || empty( $item['url'] ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'The doomed pick has no payload.' ) ) . "\n";
		return;
	}
	$live_html = abh_taste_tile_markup( $item, $user->ID );
	wp_trash_post( (int) $doomed );
	$dead_html = abh_taste_tile_markup( $item, $user->ID );

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'        => true,
			'post_id'   => (int) $doomed,
			'tmdb'      => $tmdb,
			'url'       => (string) $item['url'],
			'status'    => (string) get_post_status( (int) $doomed ),
			'live_html' => $live_html,
			'dead_html' => $dead_html,
		)
	) . "\n";
	return;
}

if ( $action === 'minted' ) {
	$id = (int) get_option( 'abh_taste_test_doomed', 0 );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'     => $id > 0,
			'id'     => $id,
			'status' => $id > 0 ? (string) get_post_status( $id ) : '',
			'url'    => $id > 0 ? (string) get_permalink( $id ) : '',
		)
	) . "\n";
	return;
}

if ( $action === 'probe' ) {
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}
	$token = (string) get_user_meta( $user->ID, 'abh_taste_test_token', true );
	wp_set_current_user( $user->ID );

	$started = microtime( true );
	$data    = abh_taste_recommend( $user->ID, 12, true );
	$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );

	$profile = abh_taste_profile( $user->ID );
	$items   = array();
	foreach ( $data['items'] as $item ) {
		$items[] = array(
			'id'      => (int) $item['id'],
			'title'   => (string) $item['title'],
			'reason'  => (string) $item['reason'],
			'reasons' => array_values( (array) $item['reasons'] ),
		);
	}
	$encoded = wp_json_encode( $data );

	// The endpoint clamps to 24, which is right for a row and too short to see a
	// tie at rank 25, so read the ranker directly for the order and keep the
	// endpoint's answer for what is in the row. It is also what says whether the
	// ranking reaches a neighbour at all: the row is twelve tiles and its edge
	// collects ties as the catalog grows, so being in the row is a display
	// decision where being reached is not.
	$deep = abh_taste_rank( $profile, 120 );
	$scored     = array();
	$scored_ids = array();
	if ( function_exists( 'abh_taste_candidates' ) && function_exists( 'abh_taste_score_ids' ) ) {
		$scored     = abh_taste_score_ids( $profile, abh_taste_candidates( $profile['films'] ) );
		$scored_ids = array_map( 'intval', array_keys( $scored ) );
	}

	// The catalog case, when the fixture films exist: a deep list so position is
	// observable, the row the member actually sees, the tie pair's order, and
	// whether a draft writeup stays shut.
	$catalog = null;
	$fixture = abh_taste_test_fixture_ids();
	if ( count( $fixture ) === 5 ) {
		list( $source_id, $neighbour_id, $written_id, $bare_id, $draft_id ) = $fixture;
		$by_id  = array();
		$order  = array();
		$scores = array();
		foreach ( $deep as $index => $item ) {
			$by_id[ (int) $item['id'] ] = $item;
			$order[ (int) $item['id'] ] = (int) $index;
			$scores[ (int) $item['id'] ] = (float) $item['score'];
		}
		$in_row = array();
		foreach ( $data['items'] as $item ) {
			$in_row[ (int) $item['id'] ] = true;
		}
		foreach ( $scored as $id => $row ) {
			$id = (int) $id;
			if ( ! isset( $by_id[ $id ] ) ) {
				$by_id[ $id ] = $row;
			}
			if ( ! isset( $scores[ $id ] ) ) {
				$scores[ $id ] = (float) $row['score'];
			}
		}
		$scored_order = $scored;
		uasort(
			$scored_order,
			function ( $a, $b ) {
				if ( abs( $a['score'] - $b['score'] ) < 0.0001 ) {
					if ( ! empty( $a['writeup'] ) !== ! empty( $b['writeup'] ) ) {
						return ! empty( $b['writeup'] ) <=> ! empty( $a['writeup'] );
					}
					return $b['id'] <=> $a['id'];
				}
				return $b['score'] <=> $a['score'];
			}
		);
		$scored_rank = array();
		$i           = 0;
		foreach ( $scored_order as $id => $row ) {
			$scored_rank[ (int) $id ] = $i;
			$i++;
		}
		$tie = 'missing';
		if ( isset( $scored_rank[ $written_id ], $scored_rank[ $bare_id ] ) ) {
			$tie = $scored_rank[ $written_id ] < $scored_rank[ $bare_id ] ? 'written' : 'bare';
		} elseif ( isset( $order[ $written_id ], $order[ $bare_id ] ) ) {
			$tie = $order[ $written_id ] < $order[ $bare_id ] ? 'written' : 'bare';
		}
		$draft_text  = trim( (string) get_post_meta( $draft_id, 'abh_editorial', true ) );
		$draft_parts = explode( ' ', $draft_text );
		$draft_token = (string) $draft_parts[0];
		$catalog = array(
			'catalog_id'      => $neighbour_id,
			'catalog_rank'    => isset( $order[ $neighbour_id ] ) ? $order[ $neighbour_id ] : -1,
			'catalog_in_row'  => isset( $in_row[ $neighbour_id ] ),
			'catalog_writeup' => isset( $by_id[ $neighbour_id ] ) ? (bool) $by_id[ $neighbour_id ]['writeup'] : null,
			'catalog_url'     => (string) get_permalink( $neighbour_id ),
			'catalog_title'   => (string) get_the_title( $neighbour_id ),
			'written_rank'    => isset( $scored_rank[ $written_id ] ) ? $scored_rank[ $written_id ] : ( isset( $order[ $written_id ] ) ? $order[ $written_id ] : -1 ),
			'bare_rank'       => isset( $scored_rank[ $bare_id ] ) ? $scored_rank[ $bare_id ] : ( isset( $order[ $bare_id ] ) ? $order[ $bare_id ] : -1 ),
			'written_score'   => isset( $scores[ $written_id ] ) ? $scores[ $written_id ] : null,
			'bare_score'      => isset( $scores[ $bare_id ] ) ? $scores[ $bare_id ] : null,
			'written_writeup' => isset( $by_id[ $written_id ] ) ? (bool) $by_id[ $written_id ]['writeup'] : null,
			'bare_writeup'    => isset( $by_id[ $bare_id ] ) ? (bool) $by_id[ $bare_id ]['writeup'] : null,
			'tie'             => $tie,
			'deep_count'      => count( $deep ),
			// A draft is recommended as the film page, never as the prose: the
			// payload says "no writeup", the url is the bare permalink, and the
			// draft text is nowhere in what the owner is served.
			'draft_id'        => $draft_id,
			'draft_rank'      => isset( $order[ $draft_id ] ) ? $order[ $draft_id ] : ( isset( $scored_rank[ $draft_id ] ) ? $scored_rank[ $draft_id ] : -1 ),
			'draft_in_row'    => isset( $in_row[ $draft_id ] ),
			'draft_writeup'   => isset( $by_id[ $draft_id ] ) ? (bool) $by_id[ $draft_id ]['writeup'] : ( function_exists( 'abh_taste_has_writeup' ) ? abh_taste_has_writeup( $draft_id ) : null ),
			'draft_url'       => isset( $by_id[ $draft_id ] ) ? (string) $by_id[ $draft_id ]['url'] : (string) get_permalink( $draft_id ),
			'draft_title'     => (string) get_the_title( $draft_id ),
			'draft_token'     => $draft_token,
			'draft_leak'      => $draft_token !== '' && strpos( $encoded . "\n" . wp_json_encode( $deep ), $draft_token ) !== false,
		);
	}

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'            => true,
			'items'         => $items,
			'count'         => count( $items ),
			// The ranker's own answer, so a neighbour that lost a tie at the
			// row's edge still shows up as reached.
			'deep_ids'      => array_map( 'intval', wp_list_pluck( $deep, 'id' ) ),
			'scored_ids'    => $scored_ids,
			'signals'       => array_map( 'intval', $data['signals'] ),
			// The knob under "Watched", read as a ladder rather than one sample:
			// what a viewing is worth at seven points on the vote scale, from a
			// film nobody has voted on to one the whole world has. The test
			// asserts the shape — obscurity falls as votes rise, and the weight
			// never reaches a love — rather than the numbers, so retuning the
			// knob does not break it.
			'weights'       => ( function () {
				$ladder = array();
				foreach ( array( 0, 3, 33, 144, 591, 1929, 40000 ) as $votes ) {
					$obscurity = abh_taste_obscurity_for_votes( $votes );
					$ladder[]  = array(
						'votes'     => (int) $votes,
						'obscurity' => round( (float) $obscurity, 3 ),
						'weight'    => round( abh_taste_watched_weight( $obscurity ), 3 ),
					);
				}
				$knobs = abh_taste_weights();
				return array(
					'loved'           => (float) $knobs['loved'],
					'watchlist'       => (float) $knobs['watchlist'],
					'watched_base'    => round( abh_taste_watched_weight( 0.0 ), 3 ),
					'watched_top'     => round( abh_taste_watched_weight( 1.0 ), 3 ),
					'click'           => (float) $knobs['click'],
					'trailer'         => (float) $knobs['trailer'],
					'trailer_sec'     => (float) $knobs['trailer_sec'],
					'trailer_sec_cap' => (float) $knobs['trailer_sec_cap'],
					'ladder'          => $ladder,
				);
			} )(),
			// The seats the real ranker is drawing this member's row from: six
			// films, two of them Someday.
			'seeds'         => array_map( 'intval', abh_taste_seed_ids( $profile ) ),
			// The same rule read on a shelf with plenty of hearts: twelve
			// films, eight loved and four only saved. The two reserved seats
			// must go to the strongest Someday films and the loves take the
			// rest, or a member with six hearts would never have a wish seed
			// the row however the weights are tuned.
			'seats'         => ( function () {
				$positives = array();
				$films     = array();
				for ( $i = 1; $i <= 8; $i++ ) {
					$id               = 100 + $i;
					$positives[ $id ] = 1.5;
					$films[ $id ]     = array( 'loved' => true, 'watched' => true, 'source' => 'loved' );
				}
				$weights = array( 1.2, 1.1, 1.0, 0.9 );
				foreach ( $weights as $index => $weight ) {
					$id               = 201 + $index;
					$positives[ $id ] = $weight;
					$films[ $id ]     = array( 'loved' => false, 'watched' => false, 'source' => 'watchlist' );
				}
				return array(
					'ids'   => array_map(
						'intval',
						abh_taste_seed_ids( array( 'positives' => $positives, 'films' => $films ) )
					),
					'seats' => (int) ABH_TASTE_MAX_SEEDS,
					'for'   => (int) ABH_TASTE_SOMEDAY_SEEDS,
				);
			} )(),
			'basis'         => (string) $data['basis'],
			'ms'            => $elapsed,
			'leak'          => $token !== '' && strpos( $encoded, $token ) !== false,
			'topics'        => array_slice( array_keys( $profile['topics'] ), 0, 8 ),
			'library_ids'   => array_map( 'intval', array_keys( $profile['films'] ) ),
			// The shelf itself, weight by weight, so a test can see what a film
			// seen and not loved is worth and that the ordering holds.
			'shelf'         => array_values(
				array_map(
					static function ( $id, $facts ) {
						return array(
							'id'        => (int) $id,
							'weight'    => round( (float) $facts['weight'], 3 ),
							'loved'     => ! empty( $facts['loved'] ),
							'watched'   => ! empty( $facts['watched'] ),
							'notes'     => (int) $facts['notes'],
							'obscurity' => round( abh_taste_obscurity( (int) $id ), 3 ),
						);
					},
					array_keys( $profile['films'] ),
					array_values( $profile['films'] )
				)
			),
			'off_site'      => array_values(
				array_filter(
					array_map( 'intval', wp_list_pluck( $items, 'id' ) ),
					static function ( $id ) {
						return function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id );
					}
				)
			),
			// A different user id must never rank, even while this one is signed in.
			'foreign_basis' => (string) abh_taste_recommend( 999999, 12 )['basis'],
			'catalog'       => $catalog,
		)
	) . "\n";
	return;
}

if ( $action === 'shelf' ) {
	// The member's own journal rows, straight from the store, so a test can see
	// that a pick click wrote a row and that taking the click back removed it
	// without trusting the row on the page to describe itself.
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}
	global $wpdb;
	$found = $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM ' . abh_library_table() . ' WHERE user_id = %d ORDER BY id ASC', (int) $user->ID ),
		ARRAY_A
	);
	$rows = array();
	foreach ( (array) $found as $row ) {
		$rows[] = array(
			'entry_id' => (int) $row['id'],
			'tmdb'     => (string) $row['tmdb_id'],
			'watched'  => function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : null,
			'queued'   => function_exists( 'abh_library_row_queued' ) ? (bool) abh_library_row_queued( $row ) : (bool) $row['queued'],
			'loved'    => function_exists( 'abh_library_row_loved' ) ? (bool) abh_library_row_loved( $row ) : (bool) $row['loved'],
		);
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'rows' => $rows ) ) . "\n";
	return;
}

if ( $action === 'hidden' ) {
	// The ✕ hides a film from the row for good, and the meta is the only place
	// that decision lives: a test reads it there rather than trusting the row on
	// the page to say what the row will be built from next time.
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}
	$ids   = function_exists( 'abh_taste_hidden_ids' ) ? abh_taste_hidden_ids( $user->ID ) : array();
	$items = array();
	foreach ( (array) $ids as $id ) {
		$items[] = array(
			'movie_id' => (int) $id,
			'tmdb'     => (string) get_post_meta( (int) $id, 'cf_tmdb_id', true ),
		);
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'items' => $items ) ) . "\n";
	return;
}

if ( $action === 'backfill' ) {
	// Two promises the row makes that the catalog cannot prove on its own.
	//
	// The first is the sentence. A film TMDB offers as "similar" to a seed is
	// minted, given a tile and dressed in that seed's own words — "Because you
	// loved Waitress (2007)" — so the catalog's test of whether two films are
	// neighbours has to agree before the tile is allowed. The films below are
	// built to share one genre with a seed (refused: one genre is not a
	// relationship, and that is the shape of a 1991 Yugoslav comedy arriving
	// under a 2007 American one) and one genre plus a country (accepted).
	//
	// The second is the seed order. A real shelf holds sixty films at exactly
	// one weight, and PHP 7 does not sort stably: arsort() handed the four love
	// seats to an arbitrary four of them, so a save that had nothing to do with
	// them reshuffled the seeds, every reason sentence and the row. Twenty films
	// loved equally are saved highest id first, so the order the profile hands
	// back can only be right if ties are broken by id.
	$user = get_user_by( 'login', $login );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Seed the taste member first.' ) ) . "\n";
		return;
	}

	$pool   = abh_taste_test_pool();
	$poster = $pool ? trim( (string) get_post_meta( $pool[0], 'cf_poster_path', true ) ) : '';
	if ( $poster === '' ) {
		$poster = '/taste-probe.jpg';
	}
	$seed_film = abh_taste_test_film( '9900101', 'Backfill Probe Seed', 'Backfill Probe Alpha, Backfill Probe Beta', 'Backfill Probe Seed Hand', 1971, $poster, '' );
	$near_film = abh_taste_test_film( '9900102', 'Backfill Probe Neighbour', 'Backfill Probe Alpha', 'Backfill Probe Near Hand', 1972, $poster, '' );
	$far_film  = abh_taste_test_film( '9900103', 'Backfill Probe Stranger', 'Backfill Probe Alpha, Backfill Probe Gamma', 'Backfill Probe Other Hand', 1991, $poster, '' );
	$era_love  = abh_taste_test_film( '9900104', 'Era Probe Love', 'Horror, Science Fiction', 'Era Probe Love Hand', 2019, $poster, '' );
	$era_old   = abh_taste_test_film( '9900105', 'Era Probe Relic', 'Horror, Science Fiction', 'Era Probe Relic Hand', 1958, $poster, '' );
	$era_kin   = abh_taste_test_film( '9900106', 'Era Probe Kin', 'Horror, Science Fiction', 'Era Probe Kin Hand', 2012, $poster, '' );
	$era_ids   = array( $era_love, $era_old, $era_kin );
	if ( ! $seed_film || ! $near_film || ! $far_film || in_array( 0, $era_ids, true ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the backfill fixture films.' ) ) . "\n";
		return;
	}
	// Registered with the suite's other fixtures, so a run that dies halfway is
	// swept by cleanup rather than left in the catalog.
	update_option(
		'abh_taste_test_fixture',
		array_merge( abh_taste_test_fixture_ids(), array( $seed_film, $near_film, $far_film ), $era_ids ),
		false
	);
	// The stranger is from somewhere else: one shared genre and no shared
	// country is the pairing the gate exists to refuse.
	update_post_meta( $far_film, 'cf_origin_country', 'FR' );
	update_post_meta( $far_film, 'cf_production_countries', 'France' );

	$measured = static function ( $seed_id, $other_id ) {
		$seed  = abh_movie_related_fingerprint( (int) $seed_id );
		$other = abh_movie_related_fingerprint( (int) $other_id );
		$out   = array( 'genres' => 0, 'countries' => 0, 'people' => 0 );
		foreach ( array_keys( $out ) as $kind ) {
			$out[ $kind ] = abh_movie_related_set_count(
				abh_movie_related_fp_set( $seed, $kind ),
				abh_movie_related_fp_set( $other, $kind )
			);
		}
		return $out;
	};

	// A second member, so twenty loves at one weight never touch the row the
	// rest of the suite drives.
	$ties = abh_taste_test_user( $ties_login, $pass );
	if ( ! $ties ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the tie member.' ) ) . "\n";
		return;
	}
	abh_taste_test_reset( $ties->ID );
	$loves = array_slice( array_map( 'intval', $pool ), 0, 20 );
	rsort( $loves );
	foreach ( $loves as $loved_id ) {
		abh_library_save(
			$ties->ID,
			array(
				'tmdb_id'       => (string) get_post_field( 'post_name', $loved_id ),
				'movie_post_id' => (int) $loved_id,
				'watched'       => 1,
				'loved'         => 1,
			)
		);
	}
	$profile = abh_taste_profile( $ties->ID );
	$again   = abh_taste_profile( $ties->ID );
	$weights = array();
	foreach ( $profile['positives'] as $weight ) {
		$weights[] = round( (float) $weight, 3 );
	}

	$era_gate = static function ( $seed_id, $other_id ) {
		$seed  = abh_movie_related_fingerprint( (int) $seed_id );
		$other = abh_movie_related_fingerprint( (int) $other_id );
		return array(
			'strict' => abh_taste_pair_relates( (int) $seed_id, (int) $other_id, $seed, $other ),
			'loose'  => abh_taste_pair_loosely_relates( (int) $seed_id, (int) $other_id, $seed, $other ),
			'gap'    => abh_taste_pair_year_gap( $seed, $other ),
		);
	};

	$facts = array(
		'ok'          => true,
		'relates'     => array(
			'near'      => abh_taste_backfill_relates( $seed_film, $near_film ),
			// The alias for the reported shape, so the spec reads as the bug.
			'one_genre' => abh_taste_backfill_relates( $seed_film, $far_film ),
		),
		'era'         => array(
			'old' => $era_gate( $era_love, $era_old ),
			'kin' => $era_gate( $era_love, $era_kin ),
		),
		'shared'      => array(
			'near'     => $measured( $seed_film, $near_film ),
			'stranger' => $measured( $seed_film, $far_film ),
		),
		'tied_ids'    => array_map( 'intval', array_keys( $profile['positives'] ) ),
		'tied_weights' => $weights,
		'loves'       => $loves,
		'seeds'       => array_map( 'intval', abh_taste_seed_ids( $profile ) ),
		'seeds_again' => array_map( 'intval', abh_taste_seed_ids( $again ) ),
	);

	// Leave nothing behind: the probe films and the tie member's shelf.
	$probes = array( $seed_film, $near_film, $far_film, $era_love, $era_old, $era_kin );
	foreach ( $probes as $fixture_id ) {
		if ( get_post( (int) $fixture_id ) ) {
			wp_delete_post( (int) $fixture_id, true );
		}
	}
	update_option(
		'abh_taste_test_fixture',
		array_values( array_diff( abh_taste_test_fixture_ids(), $probes ) ),
		false
	);
	abh_taste_test_reset( $ties->ID );

	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'false-reason' ) {
	// Space Mutiny under Tender Mercies: a sci-fi B-picture dressed in a
	// country drama the member saved, because a missing reason used to fall
	// through to the first seed on the shelf.
	if ( ! function_exists( 'abh_taste_with_seed_reason' ) || ! function_exists( 'abh_library_save' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Taste helpers are unavailable.' ) ) . "\n";
		return;
	}
	$user = abh_taste_test_user( 'abhtastefalse', $pass );
	if ( ! $user ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the false-reason member.' ) ) . "\n";
		return;
	}
	abh_taste_test_reset( $user->ID );
	$pool   = abh_taste_test_pool();
	$poster = $pool ? trim( (string) get_post_meta( $pool[0], 'cf_poster_path', true ) ) : '/taste-probe.jpg';
	if ( $poster === '' ) {
		$poster = '/taste-probe.jpg';
	}
	$seed_id = abh_taste_test_film( '9900311', 'False Reason Seed', 'Drama, Music, Romance', 'False Reason Seed Hand', 1983, $poster, '' );
	$pick_id = abh_taste_test_film( '9900312', 'False Reason Stranger', 'Romance, Adventure, Science Fiction', 'False Reason Stranger Hand', 1988, $poster, '' );
	if ( ! $seed_id || ! $pick_id ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the false-reason films.' ) ) . "\n";
		return;
	}
	update_post_meta( $seed_id, 'cf_origin_country', 'US' );
	update_post_meta( $seed_id, 'cf_production_countries', 'United States of America' );
	update_post_meta( $pick_id, 'cf_origin_country', 'US' );
	update_post_meta( $pick_id, 'cf_production_countries', 'United States of America, South Africa' );
	update_option(
		'abh_taste_test_fixture',
		array_merge( abh_taste_test_fixture_ids(), array( $seed_id, $pick_id ) ),
		false
	);
	abh_library_save(
		$user->ID,
		array(
			'tmdb_id'       => '9900311',
			'movie_post_id' => $seed_id,
			'watched'       => 0,
			'queued'        => 0,
		)
	);
	$profile = abh_taste_profile( $user->ID );
	$bare    = abh_taste_item_payload( $pick_id, 0, array() );
	$dressed = abh_taste_with_seed_reason( $bare, $profile );
	$sfp     = abh_movie_related_fingerprint( $seed_id );
	$pfp     = abh_movie_related_fingerprint( $pick_id );
	$facts   = array(
		'ok'              => true,
		'genre_clash'     => abh_taste_genre_clash( $sfp['genres'], $pfp['genres'] ),
		'pair_relates'    => abh_taste_pair_relates( $seed_id, $pick_id, $sfp, $pfp ),
		'loosely_relates' => abh_taste_pair_loosely_relates( $seed_id, $pick_id, $sfp, $pfp ),
		'seed'            => isset( $dressed['seed'] ) ? (int) $dressed['seed'] : 0,
		'reason'          => isset( $dressed['reason'] ) ? (string) $dressed['reason'] : '',
	);
	foreach ( array( $seed_id, $pick_id ) as $fixture_id ) {
		if ( get_post( (int) $fixture_id ) ) {
			wp_delete_post( (int) $fixture_id, true );
		}
	}
	update_option(
		'abh_taste_test_fixture',
		array_values( array_diff( abh_taste_test_fixture_ids(), array( $seed_id, $pick_id ) ) ),
		false
	);
	abh_taste_test_reset( $user->ID );
	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'hub-score' ) {
	if ( ! function_exists( 'abh_taste_fold_contributions' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Fold is unavailable.' ) ) . "\n";
		return;
	}
	$hub  = abh_taste_fold_contributions( array( 10, 10, 10, 10, 10, 10 ) );
	$spec = abh_taste_fold_contributions( array( 20 ) );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'   => true,
			'hub'  => $hub,
			'spec' => $spec,
		)
	) . "\n";
	return;
}

if ( $action === 'studio-homepage' ) {
	// A US English film at $10M with no major on the company line used to
	// walk into Picks as an American independent. The Book of Henry is that
	// shape: Sidney Kimmel / Double Nickel, Focus Features on the homepage.
	// Fixtures, not catalog ids, so the assertion is the gate and not a slug
	// that a later unpublish would break.
	$poster = '/taste-probe.jpg';
	$studio = abh_taste_test_film( '9900301', 'Studio Homepage Probe', 'Drama, Thriller', 'Probe Director', 2017, $poster, '' );
	$pickup = abh_taste_test_film( '9900302', 'Focus Pickup Probe', 'Comedy', 'Probe Director', 2001, $poster, '' );
	$indie  = abh_taste_test_film( '9900303', 'Shingle Budget Probe', 'Crime, Drama', 'Probe Director', 1990, $poster, '' );
	$label  = abh_taste_test_film( '9900304', 'Focus Company Probe', 'Drama', 'Probe Director', 2010, $poster, '' );
	$clouds = abh_taste_test_film( '9900305', 'Wayfarer Streamer Probe', 'Music, Drama', 'Probe Director', 2020, $poster, '' );
	$queen  = abh_taste_test_film( '9900306', 'Family Telefilm Probe', 'Adventure, Family, Fantasy, Science Fiction, TV Movie', 'Probe Director', 2002, $poster, '' );
	$pbs    = abh_taste_test_film( '9900307', 'PBS Telefilm Probe', 'Science Fiction, Fantasy, Drama, Thriller, TV Movie', 'Probe Director', 1980, $poster, '' );
	$witch  = abh_taste_test_film( '9900308', 'Hallmark Mystery Probe', 'TV Movie, Mystery, Crime, Drama', 'Probe Director', 2022, $poster, '' );
	$bregman = abh_taste_test_film( '9900309', 'Bregman Shingle Probe', 'Comedy, Science Fiction, Action', 'Probe Director', 1987, $poster, '' );
	$marvista = abh_taste_test_film( '9900310', 'MarVista Romcom Probe', 'Comedy, Romance', 'Probe Director', 2023, $poster, '' );
	$front   = abh_taste_test_film( '9900311', 'Front Street Telefilm Probe', 'Romance, TV Movie, Comedy', 'Probe Director', 2015, $poster, '' );
	$jackass = abh_taste_test_film( '9900312', 'Jackass Lost Tapes Probe', 'Comedy, Documentary', 'Probe Director', 2009, $poster, '' );
	$qanda  = abh_taste_test_film( '9900313', 'Sold Out: A Threevening with Probe', 'Comedy, Documentary', 'Probe Director', 2008, $poster, '' );
	$luck   = abh_taste_test_film( '9900314', 'Comedy Doc Probe', 'Comedy, Documentary', 'Probe Director', 2015, $poster, '' );
	$nitro  = abh_taste_test_film( '9900315', 'Nitro Circus Movie Probe', 'Action, Comedy, Documentary', 'Probe Director', 2012, $poster, '' );
	$hit    = abh_taste_test_film( '9900316', 'Vestron Hit Probe', 'Drama, Music, Romance', 'Probe Director', 1987, $poster, '' );
	$yokai  = abh_taste_test_film( '9900317', 'Yo-kai Watch Probe Movie', 'Action, Animation, Adventure, Comedy, Family, Fantasy', 'Probe Director', 2014, $poster, '' );
	$stage6 = abh_taste_test_film( '9900318', 'Center Stage: Turn It Up Probe', 'Drama, Music, Romance', 'Probe Director', 2008, $poster, '' );
	if ( ! $studio || ! $pickup || ! $indie || ! $label || ! $clouds || ! $queen || ! $pbs || ! $witch || ! $bregman || ! $marvista || ! $front || ! $jackass || ! $qanda || ! $luck || ! $nitro || ! $hit || ! $yokai || ! $stage6 ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the studio-homepage fixtures.' ) ) . "\n";
		return;
	}
	update_option(
		'abh_taste_test_fixture',
		array_merge( abh_taste_test_fixture_ids(), array( $studio, $pickup, $indie, $label, $clouds, $queen, $pbs, $witch, $bregman, $marvista, $front, $jackass, $qanda, $luck, $nitro, $hit, $yokai, $stage6 ) ),
		false
	);
	$dress = static function ( $id, $budget, $home, $companies, $genres = null, $keywords = null ) {
		update_post_meta( $id, 'cf_origin_country', 'US' );
		update_post_meta( $id, 'cf_production_countries', 'United States of America' );
		update_post_meta( $id, 'cf_original_language', 'en' );
		update_post_meta( $id, 'cf_budget', (string) $budget );
		update_post_meta( $id, 'cf_homepage', $home );
		update_post_meta( $id, 'cf_production_companies', $companies );
		update_post_meta( $id, 'cf_vote_count', '1400' );
		update_post_meta( $id, 'cf_keywords', $keywords !== null ? $keywords : 'Parent Child Relationship' );
		if ( $genres !== null ) {
			update_post_meta( $id, 'cf_genres', $genres );
		}
	};
	$dress( $studio, 10000000, 'http://www.focusfeatures.com/thebookofhenry', 'Sidney Kimmel Entertainment, Double Nickel Entertainment' );
	$dress( $pickup, 5000000, 'https://www.focusfeatures.com/wet-hot-american-summer', 'Eureka Pictures, North Coast Group' );
	$dress( $indie, 14000000, '', 'Circle Films' );
	$dress( $label, 8000000, 'http://www.scsomewhere.com/', 'Focus Features, American Zoetrope' );
	$dress( $clouds, 0, '', 'Mad Chance, La Scala Films, Wayfarer Studios' );
	$dress( $queen, 0, '', '', 'Adventure, Family, Fantasy, Science Fiction, TV Movie', 'Fairy Tale' );
	$dress( $pbs, 0, '', 'THIRTEEN, Taurus Film, PBS', 'Science Fiction, Fantasy, Drama, Thriller, TV Movie', '' );
	$dress( $witch, 0, 'https://www.hallmarkmoviesandmysteries.com/the-good-witchs-wonder', '', 'TV Movie, Mystery, Crime, Drama', '' );
	$dress( $bregman, 0, '', 'Martin Bregman Productions', 'Comedy, Science Fiction, Action', '' );
	$dress( $marvista, 0, 'https://vix.com/detail/video-4442371', 'MarVista Entertainment', 'Comedy, Romance', '' );
	$dress( $front, 0, '', 'Front Street Pictures', 'Romance, TV Movie, Comedy', '' );
	$dress( $jackass, 0, '', 'MTV Films', 'Comedy, Documentary', 'Stunt' );
	$dress( $qanda, 0, '', 'View Askew Productions', 'Comedy, Documentary', '' );
	update_post_meta( $qanda, 'cf_overview', 'Kevin Smith brings his famous and infamous Q&A back to his hometown.' );
	update_post_meta( $qanda, 'cf_collection_name', 'An Evening with Kevin Smith Collection' );
	$dress( $luck, 0, '', 'Type 55 Films', 'Comedy, Documentary', '' );
	update_post_meta( $luck, 'cf_overview', 'A portrait of a comedian who became an activist.' );
	$dress( $nitro, 0, 'http://nitrocircus.com/go/the-nitro-circus-3d-movie/', 'Arc Entertainment', 'Action, Comedy, Documentary', 'Stunt, Motocross, Mayhem' );
	$dress( $hit, 6000000, '', 'Great American Films Limited Partnership, Vestron Pictures', 'Drama, Music, Romance', 'Hotel, Dancing, Coming Of Age' );
	update_post_meta( $hit, 'cf_vote_count', '6771' );
	update_post_meta( $hit, 'cf_revenue', '214577242' );
	update_post_meta( $yokai, 'cf_origin_country', 'JP' );
	update_post_meta( $yokai, 'cf_production_countries', 'Japan' );
	update_post_meta( $yokai, 'cf_original_language', 'ja' );
	update_post_meta( $yokai, 'cf_production_companies', 'OLM, LEVEL5' );
	update_post_meta( $yokai, 'cf_genres', 'Action, Animation, Adventure, Comedy, Family, Fantasy' );
	update_post_meta( $yokai, 'cf_keywords', 'Supernatural, Time Travel, Based On Video Game, Youkai, Anime' );
	update_post_meta( $yokai, 'cf_vote_count', '75' );
	update_post_meta( $yokai, 'cf_revenue', '99481307' );
	$dress( $stage6, 0, '', 'Stage 6 Films, Laurence Mark Productions', 'Drama, Music, Romance', 'Ballet, Dancing' );
	update_post_meta( $stage6, 'cf_collection_name', 'Center Stage Collection' );
	update_post_meta( $stage6, 'cf_vote_count', '204' );
	update_post_meta( $stage6, 'cf_revenue', '0' );

	$facts = array(
		'ok'            => true,
		'studio_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $studio ),
		'studio_major'  => function_exists( 'abh_taste_has_major_studio' ) && abh_taste_has_major_studio( $studio ),
		'pickup_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $pickup ),
		'indie_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $indie ),
		'label_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $label ),
		'label_major'   => function_exists( 'abh_taste_has_major_studio' ) && abh_taste_has_major_studio( $label ),
		'clouds_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $clouds ),
		'clouds_major'  => function_exists( 'abh_taste_has_major_studio' ) && abh_taste_has_major_studio( $clouds ),
		'queen_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $queen ),
		'queen_tv'      => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $queen ),
		'pbs_fits'      => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $pbs ),
		'witch_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $witch ),
		'witch_tv'      => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $witch ),
		'bregman_fits'  => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $bregman ),
		'bregman_major' => function_exists( 'abh_taste_has_major_studio' ) && abh_taste_has_major_studio( $bregman ),
		'marvista_fits' => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $marvista ),
		'marvista_tv'   => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $marvista ),
		'front_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $front ),
		'front_tv'      => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $front ),
		'jackass_fits'  => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $jackass ),
		'jackass_tv'    => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $jackass ),
		'jackass_fr'    => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $jackass ),
		'qanda_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $qanda ),
		'qanda_event'   => function_exists( 'abh_taste_is_event_recording' ) && abh_taste_is_event_recording( $qanda ),
		'luck_fits'     => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $luck ),
		'luck_event'    => function_exists( 'abh_taste_is_event_recording' ) && abh_taste_is_event_recording( $luck ),
		'nitro_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $nitro ),
		'nitro_event'   => function_exists( 'abh_taste_is_event_recording' ) && abh_taste_is_event_recording( $nitro ),
		'nitro_fr'      => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $nitro ),
		'hit_fits'      => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $hit ),
		'hit_indie'     => function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $hit ),
		'hit_box'       => function_exists( 'abh_taste_is_box_office_hit' ) && abh_taste_is_box_office_hit( $hit ),
		'yokai_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $yokai ),
		'yokai_kids'    => function_exists( 'abh_taste_is_kids_franchise' ) && abh_taste_is_kids_franchise( $yokai ),
		'yokai_fr'      => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $yokai ),
		'stage6_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $stage6 ),
		'stage6_major'  => function_exists( 'abh_taste_has_major_studio' ) && abh_taste_has_major_studio( $stage6 ),
		'stage6_indie'  => function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $stage6 ),
		'stage6_follow' => function_exists( 'abh_taste_is_series_followup' ) && abh_taste_is_series_followup( $stage6 ),
	);

	foreach ( array( $studio, $pickup, $indie, $label, $clouds, $queen, $pbs, $witch, $bregman, $marvista, $front, $jackass, $qanda, $luck, $nitro, $hit, $yokai, $stage6 ) as $fixture_id ) {
		if ( get_post( (int) $fixture_id ) ) {
			wp_delete_post( (int) $fixture_id, true );
		}
	}
	update_option(
		'abh_taste_test_fixture',
		array_values(
			array_diff( abh_taste_test_fixture_ids(), array( $studio, $pickup, $indie, $label, $clouds, $queen, $pbs, $witch, $bregman, $marvista, $front, $jackass, $qanda, $luck, $nitro, $hit, $yokai, $stage6 ) )
		),
		false
	);

	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'picks-anime-tv' ) {
	$poster = '/taste-probe.jpg';
	$recut  = abh_taste_test_film( '9900320', 'Shonen Recut Arc Probe', 'Animation, Action, Fantasy', 'Probe Director', 2021, $poster, '' );
	$tent   = abh_taste_test_film( '9900321', 'Shonen Tentpole Probe', 'Animation, Action, Fantasy', 'Probe Director', 2025, $poster, '' );
	$side   = abh_taste_test_film( '9900322', 'Naruto the Movie: Crescent Probe', 'Adventure, Animation, Action', 'Probe Director', 2006, $poster, '' );
	$holic  = abh_taste_test_film( '9900323', 'xxxHOLiC The Movie: Midsummer Probe', 'Animation, Comedy, Drama, Mystery, Fantasy', 'Probe Director', 2005, $poster, '' );
	$orig   = abh_taste_test_film( '9900324', 'Original Anime Probe', 'Animation, Drama, Thriller', 'Probe Director', 1997, $poster, '' );
	$seed   = abh_taste_test_film( '9900325', 'Appleseed Alpha Probe', 'Animation, Science Fiction, Action', 'Probe Director', 2014, $poster, '' );
	$bungo  = abh_taste_test_film( '9900326', 'Bungo Stray Dogs: Dead Apple Probe', 'Animation, Action, Comedy, Mystery', 'Probe Director', 2018, $poster, '' );
	if ( ! $recut || ! $tent || ! $side || ! $holic || ! $orig || ! $seed || ! $bungo ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the picks-anime-tv fixtures.' ) ) . "\n";
		return;
	}
	$japan = static function ( $id ) {
		update_post_meta( $id, 'cf_origin_country', 'JP' );
		update_post_meta( $id, 'cf_production_countries', 'Japan' );
		update_post_meta( $id, 'cf_original_language', 'ja' );
		update_post_meta( $id, 'cf_vote_count', '400' );
		update_post_meta( $id, 'cf_budget', '0' );
		update_post_meta( $id, 'cf_revenue', '0' );
	};
	foreach ( array( $recut, $tent, $side, $holic, $orig, $seed, $bungo ) as $fid ) {
		$japan( $fid );
	}
	update_post_meta( $recut, 'cf_production_companies', 'ufotable' );
	update_post_meta( $recut, 'cf_keywords', 'Compilation, Based On Manga, Edited From Tv Series, Shounen, Anime' );
	update_post_meta( $recut, 'cf_collection_name', 'Demon Slayer: Kimetsu no Yaiba (Compilation) Collection' );
	update_post_meta( $recut, 'cf_overview', 'The special consists of the 15-21 episodes of season one.' );
	update_post_meta( $tent, 'cf_production_companies', 'ufotable, Aniplex, Shueisha' );
	update_post_meta( $tent, 'cf_keywords', 'Sequel, Based On Manga, Shounen, Anime' );
	update_post_meta( $tent, 'cf_collection_name', 'Demon Slayer: Kimetsu no Yaiba Collection' );
	update_post_meta( $tent, 'cf_vote_count', '2385' );
	update_post_meta( $tent, 'cf_budget', '20000000' );
	update_post_meta( $tent, 'cf_revenue', '793594078' );
	update_post_meta( $side, 'cf_production_companies', 'Pierrot, TV Tokyo, Shueisha, Aniplex' );
	update_post_meta( $side, 'cf_keywords', 'Ninja, Shounen, Anime' );
	update_post_meta( $side, 'cf_collection_name', 'Naruto Collection' );
	update_post_meta( $holic, 'cf_production_companies', 'Production I.G, Kodansha' );
	update_post_meta( $holic, 'cf_keywords', 'Supernatural, Based On Manga, Adult Animation, Anime' );
	update_post_meta( $orig, 'cf_production_companies', 'Madhouse' );
	update_post_meta( $orig, 'cf_keywords', 'Psychological, Anime' );
	update_post_meta( $seed, 'cf_production_companies', 'Stage 6 Films, Sola Digital Arts' );
	update_post_meta( $seed, 'cf_keywords', 'Cyberpunk, Adult Animation, Anime' );
	update_post_meta( $seed, 'cf_collection_name', 'Appleseed Collection' );
	update_post_meta( $bungo, 'cf_production_companies', 'BONES, KADOKAWA, WOWOW' );
	update_post_meta( $bungo, 'cf_keywords', 'Based On Manga, Seinen, Anime' );
	update_post_meta( $bungo, 'cf_collection_name', 'Bungo Stray Dogs Collection' );

	$facts = array(
		'ok'         => true,
		'recut_tv'   => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $recut ),
		'recut_fr'   => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $recut ),
		'recut_fits' => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $recut ),
		'tent_hit'   => function_exists( 'abh_taste_is_box_office_hit' ) && abh_taste_is_box_office_hit( $tent ),
		'tent_fr'    => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $tent ),
		'tent_fits'  => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $tent ),
		'side_tv'    => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $side ),
		'side_fr'    => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $side ),
		'side_fits'  => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $side ),
		'holic_tv'   => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $holic ),
		'holic_fits' => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $holic ),
		'orig_tv'    => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $orig ),
		'orig_fr'    => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $orig ),
		'orig_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $orig ),
		'seed_follow'  => function_exists( 'abh_taste_is_series_followup' ) && abh_taste_is_series_followup( $seed ),
		'seed_studio'  => function_exists( 'abh_taste_has_major_studio' ) && abh_taste_has_major_studio( $seed ),
		'seed_fits'    => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $seed ),
		'bungo_follow' => function_exists( 'abh_taste_is_series_followup' ) && abh_taste_is_series_followup( $bungo ),
		'bungo_tv'     => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $bungo ),
		'bungo_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $bungo ),
	);

	foreach ( array( $recut, $tent, $side, $holic, $orig, $seed, $bungo ) as $fid ) {
		if ( get_post( (int) $fid ) ) {
			wp_delete_post( (int) $fid, true );
		}
	}

	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'picks-opera' ) {
	$poster = '/taste-probe.jpg';
	$met    = abh_taste_test_film( '9900327', 'Lucia Probe di Lammermoor', 'Drama, Music', 'Probe Director', 2009, $poster, '' );
	$film   = abh_taste_test_film( '9900328', 'Magic Flute Narrative Probe', 'Drama, Music, Fantasy', 'Probe Director', 1975, $poster, '' );
	if ( ! $met || ! $film ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the picks-opera fixtures.' ) ) . "\n";
		return;
	}
	update_post_meta( $met, 'cf_origin_country', 'US' );
	update_post_meta( $met, 'cf_production_countries', 'United States of America' );
	update_post_meta( $met, 'cf_original_language', 'it' );
	update_post_meta( $met, 'cf_production_companies', 'The Metropolitan Opera' );
	update_post_meta( $met, 'cf_homepage', 'https://www.metopera.org/season/on-demand/opera/?upc=811357012314' );
	update_post_meta( $met, 'cf_keywords', 'Opera, Opera Live Performance, The Metropolitan Opera' );
	update_post_meta( $met, 'cf_vote_count', '2' );
	update_post_meta( $film, 'cf_origin_country', 'SE' );
	update_post_meta( $film, 'cf_production_countries', 'Sweden' );
	update_post_meta( $film, 'cf_original_language', 'sv' );
	update_post_meta( $film, 'cf_production_companies', 'Svensk Filmindustri' );
	update_post_meta( $film, 'cf_keywords', 'Opera, Fairy Tale' );
	update_post_meta( $film, 'cf_vote_count', '400' );
	$facts = array(
		'ok'         => true,
		'met_event'  => function_exists( 'abh_taste_is_event_recording' ) && abh_taste_is_event_recording( $met ),
		'met_indie'  => function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $met ),
		'met_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $met ),
		'film_event' => function_exists( 'abh_taste_is_event_recording' ) && abh_taste_is_event_recording( $film ),
		'film_fits'  => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $film ),
	);
	foreach ( array( $met, $film ) as $fid ) {
		if ( get_post( (int) $fid ) ) {
			wp_delete_post( (int) $fid, true );
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'picks-streamer' ) {
	$poster = '/taste-probe.jpg';
	$ace    = abh_taste_test_film( '9900329', 'ACE Netflix Romance Probe', 'Romance, Drama', 'Probe Director', 2022, $poster, '' );
	$yellow = abh_taste_test_film( '9900330', 'Yellow Mirror Probe', 'Animation, Comedy, Science Fiction', 'Probe Director', 2026, $poster, '' );
	$short  = abh_taste_test_film( '9900331', 'US Short With Disc Probe', 'Drama', 'Probe Director', 2019, $poster, '' );
	$indie  = abh_taste_test_film( '9900332', 'US Indie Romance Probe', 'Romance, Drama', 'Probe Director', 1994, $poster, '' );
	if ( ! $ace || ! $yellow || ! $short || ! $indie ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the picks-streamer fixtures.' ) ) . "\n";
		return;
	}
	$us = static function ( $id, $companies, $home, $runtime, $votes ) {
		update_post_meta( $id, 'cf_origin_country', 'US' );
		update_post_meta( $id, 'cf_production_countries', 'United States of America' );
		update_post_meta( $id, 'cf_original_language', 'en' );
		update_post_meta( $id, 'cf_production_companies', $companies );
		update_post_meta( $id, 'cf_homepage', $home );
		update_post_meta( $id, 'cf_runtime', (string) $runtime );
		update_post_meta( $id, 'cf_vote_count', (string) $votes );
		update_post_meta( $id, 'cf_budget', '0' );
		update_post_meta( $id, 'cf_revenue', '0' );
	};
	$us( $ace, 'ACE Entertainment', 'https://www.netflix.com/title/81504320', 83, 277 );
	update_post_meta( $ace, 'cf_keywords', 'Based On Novel Or Book' );
	$us( $yellow, 'Gracie Films, 20th Television Animation', 'https://www.disneyplus.com/browse/entity-b85428e1-f670-4270-96d3-4d0e186336e6', 27, 73 );
	update_post_meta( $yellow, 'cf_overview', 'The Simpsons struggle to find the light in two dark tales.' );
	$us( $short, 'Circle Films', '', 27, 40 );
	$us( $indie, 'Circle Films', '', 95, 1400 );
	update_post_meta( $indie, 'cf_keywords', 'Parent Child Relationship' );
	$disc = wp_insert_post(
		array(
			'post_type'   => 'abh_disc',
			'post_status' => 'publish',
			'post_title'  => 'US Short Probe Disc',
			'post_parent' => $short,
		),
		true
	);
	$disc_id = ( ! is_wp_error( $disc ) && $disc ) ? (int) $disc : 0;
	$yellow_disc = wp_insert_post(
		array(
			'post_type'   => 'abh_disc',
			'post_status' => 'publish',
			'post_title'  => 'Yellow Mirror Probe Disc',
			'post_parent' => $yellow,
		),
		true
	);
	$yellow_disc_id = ( ! is_wp_error( $yellow_disc ) && $yellow_disc ) ? (int) $yellow_disc : 0;

	$facts = array(
		'ok'           => true,
		'ace_tv'       => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $ace ),
		'ace_indie'    => function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $ace ),
		'ace_fits'     => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $ace ),
		'yellow_tv'    => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $yellow ),
		'yellow_fr'    => function_exists( 'abh_taste_is_major_franchise' ) && abh_taste_is_major_franchise( $yellow ),
		'yellow_short' => function_exists( 'abh_taste_is_short' ) && abh_taste_is_short( $yellow ),
		'yellow_watch' => function_exists( 'abh_taste_has_watch_path' ) && abh_taste_has_watch_path( $yellow ),
		'yellow_indie' => function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $yellow ),
		'yellow_fits'  => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $yellow ),
		'short_watch'  => function_exists( 'abh_taste_has_watch_path' ) && abh_taste_has_watch_path( $short ),
		'short_tv'     => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $short ),
		'short_indie'  => function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $short ),
		'short_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $short ),
		'indie_tv'     => function_exists( 'abh_taste_is_tv_centered' ) && abh_taste_is_tv_centered( $indie ),
		'indie_short'  => function_exists( 'abh_taste_is_short' ) && abh_taste_is_short( $indie ),
		'indie_fits'   => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $indie ),
	);

	foreach ( array( $disc_id, $yellow_disc_id, $ace, $yellow, $short, $indie ) as $fid ) {
		if ( $fid > 0 && get_post( (int) $fid ) ) {
			wp_delete_post( (int) $fid, true );
		}
	}

	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'picks-reject' ) {
	$poster = '/taste-probe.jpg';
	$id     = abh_taste_test_film( '9900319', 'Picks Reject Probe', 'Drama', 'Probe Director', 1994, $poster, '' );
	if ( ! $id ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the picks-reject fixture.' ) ) . "\n";
		return;
	}
	update_post_meta( $id, 'cf_tmdb_id', '9900319' );
	update_post_meta( $id, 'cf_origin_country', 'US' );
	update_post_meta( $id, 'cf_production_countries', 'United States of America' );
	update_post_meta( $id, 'cf_original_language', 'en' );
	update_post_meta( $id, 'cf_budget', '14000000' );
	update_post_meta( $id, 'cf_homepage', '' );
	update_post_meta( $id, 'cf_production_companies', 'Circle Films' );
	update_post_meta( $id, 'cf_vote_count', '1400' );
	update_post_meta( $id, 'cf_keywords', 'Parent Child Relationship' );

	$forget = static function ( $movie_id, $tmdb ) {
		if ( function_exists( 'abh_picks_restore_movie' ) ) {
			abh_picks_restore_movie( $movie_id, $tmdb );
		}
		$log = array();
		foreach ( (array) get_option( 'abh_picks_reject_log', array() ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$row_id   = isset( $row['movie_id'] ) ? (int) $row['movie_id'] : 0;
			$row_tmdb = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
			if ( $row_id === (int) $movie_id || $row_tmdb === (string) $tmdb ) {
				continue;
			}
			$log[] = $row;
		}
		update_option( 'abh_picks_reject_log', $log, false );
		if ( get_post( (int) $movie_id ) ) {
			wp_delete_post( (int) $movie_id, true );
		}
	};

	if ( ! function_exists( 'abh_picks_reject_movie' ) || ! function_exists( 'abh_picks_is_rejected' ) ) {
		$forget( $id, '9900319' );
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Picks reject helpers are missing.' ) ) . "\n";
		return;
	}

	$before = function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $id );
	$row    = abh_picks_reject_movie( $id, '9900319', array( 'reason' => 'Because you loved a fixture.' ) );
	$copy   = function_exists( 'abh_picks_reject_copy_text' ) ? abh_picks_reject_copy_text() : '';
	abh_picks_triage_movie( $id, '9900319', true );
	$facts  = array(
		'ok'             => true,
		'before_fits'    => $before,
		'rejected'       => abh_picks_is_rejected( $id ),
		'after_fits'     => function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $id ),
		'line'           => is_array( $row ) && function_exists( 'abh_picks_reject_line' ) ? abh_picks_reject_line( $row ) : '',
		'copy_has'       => strpos( $copy, 'tmdb=9900319' ) !== false,
		'copy_after'     => strpos( (string) abh_picks_reject_copy_text(), 'tmdb=9900319' ) !== false,
		'triaged_out'    => abh_picks_is_rejected( $id ),
		'restored_fits'  => false,
		'still_rejected' => true,
	);
	abh_picks_restore_movie( $id, '9900319' );
	$facts['restored_fits']  = function_exists( 'abh_taste_fits_site' ) && abh_taste_fits_site( $id );
	$facts['still_rejected'] = abh_picks_is_rejected( $id );
	$forget( $id, '9900319' );

	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
	return;
}

if ( $action === 'us-indie-mix' ) {
	$pool = get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'fields'         => 'ids',
			'posts_per_page' => 800,
			'no_found_rows'  => true,
		)
	);
	$intl  = array();
	$indie = function_exists( 'abh_taste_american_indie_catalog_ids' )
		? array_map( 'intval', (array) abh_taste_american_indie_catalog_ids() )
		: array();
	$later = 0;
	foreach ( $indie as $id ) {
		$year = function_exists( 'abh_taste_release_year' ) ? abh_taste_release_year( $id ) : (int) get_post_meta( $id, 'cf_release_year', true );
		if ( $year >= 2006 ) {
			$later = $id;
			break;
		}
	}
	foreach ( (array) $pool as $id ) {
		$id = (int) $id;
		if ( $id < 1 || ! function_exists( 'abh_taste_fits_site' ) || ! abh_taste_fits_site( $id ) || ! abh_taste_page_has_face( $id ) ) {
			continue;
		}
		if ( function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $id ) ) {
			continue;
		}
		if ( count( $intl ) < 12 && function_exists( 'abh_taste_item_flavor' ) && 'international' === abh_taste_item_flavor( $id ) ) {
			$intl[] = $id;
		}
		if ( count( $intl ) >= 12 ) {
			break;
		}
	}
	$row = array();
	foreach ( $intl as $id ) {
		$item = abh_taste_item_payload( $id, 0, array() );
		if ( $item ) {
			$row[] = $item;
		}
	}
	$mixed = function_exists( 'abh_taste_ensure_american_indie' )
		? abh_taste_ensure_american_indie( $row, 6, 2, array(), isset( $row[1]['id'] ) ? (int) $row[1]['id'] : 0 )
		: $row;
	$count_us = static function ( $items, $from, $to ) {
		$n = 0;
		for ( $i = $from; $i < $to && $i < count( $items ); $i++ ) {
			$id = function_exists( 'abh_taste_payload_id' ) ? abh_taste_payload_id( $items[ $i ] ) : 0;
			if ( $id && function_exists( 'abh_taste_is_american_indie' ) && abh_taste_is_american_indie( $id ) ) {
				$n++;
			}
		}
		return $n;
	};
	$pin = isset( $row[1]['id'] ) ? (int) $row[1]['id'] : 0;
	$held = $pin && isset( $mixed[1] ) && (int) ( isset( $mixed[1]['id'] ) ? $mixed[1]['id'] : 0 ) === $pin;
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'            => true,
			'intl'          => count( $row ),
			'catalog_indie' => count( $indie ),
			'first6'        => $count_us( $mixed, 0, 6 ),
			'second6'       => $count_us( $mixed, 6, 12 ),
			'later_indie'   => $later > 0,
			'later_year'    => $later > 0 ? (int) get_post_meta( $later, 'cf_release_year', true ) : 0,
			'pin_held'      => $held,
		)
	) . "\n";
	return;
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	abh_taste_test_delete_fixtures();
	$user = get_user_by( 'login', $login );
	if ( $user ) {
		abh_taste_test_reset( $user->ID );
		delete_user_meta( $user->ID, 'abh_taste_test_token' );
		wp_delete_user( $user->ID );
	}
	$ties = get_user_by( 'login', $ties_login );
	if ( $ties ) {
		abh_taste_test_reset( $ties->ID );
		wp_delete_user( $ties->ID );
	}
	$social = get_option( 'abh_taste_test_social', null );
	if ( $social !== null ) {
		update_option( 'abh_social_enabled', (string) $social, true );
		delete_option( 'abh_taste_test_social' );
		if ( function_exists( 'abh_profile_register_rewrites' ) ) {
			abh_profile_register_rewrites();
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Unknown action ' . $action ) ) . "\n";

