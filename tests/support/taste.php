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
		foreach ( $pool as $id ) {
			if ( in_array( $id, $trio, true ) ) {
				continue;
			}
			if ( function_exists( 'abh_taste_fits_site' ) && ! abh_taste_fits_site( $id ) ) {
				continue;
			}
			$hits = 0;
			foreach ( abh_taste_test_genres( $id ) as $term ) {
				if ( isset( $wanted[ $term ] ) ) {
					$hits++;
				}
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
						'format'     => 'Blu-Ray',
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
		if ( in_array( $id, $saved, true ) ) {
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
	$written = abh_taste_test_film( '9900003', 'Taste Probe Tie Written', $genres, 'Probe Twin', 1970, $poster, 'A writeup written for the taste fixture, and long enough to count as one.' );
	$bare    = abh_taste_test_film( '9900004', 'Taste Probe Tie Bare', $genres, 'Probe Twin', 1970, $poster, '' );
	$draft   = abh_taste_test_film( '9900005', 'Taste Probe Draft Hidden', $genres, 'Probe Ensemble', 1958, $poster, $token . ' is still a draft, and no visitor should read it.', true );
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
					'format'     => 'Blu-Ray',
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
		$tie = 'missing';
		if ( isset( $order[ $written_id ], $order[ $bare_id ] ) ) {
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
			'written_rank'    => isset( $order[ $written_id ] ) ? $order[ $written_id ] : -1,
			'bare_rank'       => isset( $order[ $bare_id ] ) ? $order[ $bare_id ] : -1,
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
			'draft_rank'      => isset( $order[ $draft_id ] ) ? $order[ $draft_id ] : -1,
			'draft_in_row'    => isset( $in_row[ $draft_id ] ),
			'draft_writeup'   => isset( $by_id[ $draft_id ] ) ? (bool) $by_id[ $draft_id ]['writeup'] : null,
			'draft_url'       => isset( $by_id[ $draft_id ] ) ? (string) $by_id[ $draft_id ]['url'] : '',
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
			'signals'       => array_map( 'intval', $data['signals'] ),
			// The knob under "Saw it", read as a ladder rather than one sample:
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
	if ( ! $seed_film || ! $near_film || ! $far_film ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Could not create the backfill fixture films.' ) ) . "\n";
		return;
	}
	// Registered with the suite's other fixtures, so a run that dies halfway is
	// swept by cleanup rather than left in the catalog.
	update_option(
		'abh_taste_test_fixture',
		array_merge( abh_taste_test_fixture_ids(), array( $seed_film, $near_film, $far_film ) ),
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

	$facts = array(
		'ok'          => true,
		'relates'     => array(
			'near'      => abh_taste_backfill_relates( $seed_film, $near_film ),
			// The alias for the reported shape, so the spec reads as the bug.
			'one_genre' => abh_taste_backfill_relates( $seed_film, $far_film ),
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

	// Leave nothing behind: the three probe films and the tie member's shelf.
	foreach ( array( $seed_film, $near_film, $far_film ) as $fixture_id ) {
		if ( get_post( (int) $fixture_id ) ) {
			wp_delete_post( (int) $fixture_id, true );
		}
	}
	update_option(
		'abh_taste_test_fixture',
		array_values(
			array_diff( abh_taste_test_fixture_ids(), array( $seed_film, $near_film, $far_film ) )
		),
		false
	);
	abh_taste_test_reset( $ties->ID );

	echo "\nABH_JSON:" . wp_json_encode( $facts ) . "\n";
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

