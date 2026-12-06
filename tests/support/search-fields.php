<?php
/**
 * Local-only fixtures for the search-field Playwright suite.
 *
 * One published film carries a writeup (so Featured will list it), a director
 * whose name is a token found nowhere else, and one disc edition with its own
 * label, box set and UPC. The member's library row points at the same film,
 * so a search that only read the title finds it and nothing else here does.
 *
 * Invoke with `wp eval-file` inside the DevKinsta PHP container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'seed';
$login  = getenv( 'ABH_TEST_MEMBER' ) ? getenv( 'ABH_TEST_MEMBER' ) : 'abhplay1';

function abh_test_search_json( $data ) {
	echo "\nABH_JSON:" . wp_json_encode( $data ) . "\n";
}

/**
 * Every fixture film ever seeded, so a crashed run is cleaned up by the next.
 *
 * @return int[]
 */
function abh_test_search_fixtures() {
	$query = new WP_Query(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => 'abh_search_fixture',
					'value' => '1',
				),
			),
		)
	);
	return array_map( 'intval', (array) $query->posts );
}

if ( $action === 'ids' ) {
	global $wpdb;
	$q = (string) getenv( 'ABH_TEST_Q' );
	$ids = array_map( 'intval', (array) $wpdb->get_col( abh_search_movie_ids_sql( $q ) ) );
	abh_test_search_json( array( 'ids' => $ids ) );
	return;
}

if ( $action === 'ranks' ) {
	$rows = array(
		array( 'title' => "Winter's Tale", 'year' => '2014' ),
		array( 'title' => "Jennifer's Body", 'year' => '2009' ),
		array( 'title' => 'Jennifer', 'year' => '2026' ),
		array( 'title' => 'What Jennifer Did', 'year' => '2024' ),
		array( 'title' => 'Jennifer', 'year' => '1978' ),
	);
	$plain = array_map(
		static function ( $row ) {
			return $row['title'] . '|' . $row['year'];
		},
		abh_search_sort_movie_rows( $rows, 'jennifer' )
	);
	$year = array_map(
		static function ( $row ) {
			return $row['title'] . '|' . $row['year'];
		},
		abh_search_sort_movie_rows( $rows, 'jennifer 1978' )
	);
	abh_test_search_json(
		array(
			'exact'  => abh_search_title_rank( 'Jennifer', 'jennifer' ),
			'prefix' => abh_search_title_rank( "Jennifer's Body", 'jennifer' ),
			'word'   => abh_search_title_rank( 'What Jennifer Did', 'jennifer' ),
			'other'  => abh_search_title_rank( "Winter's Tale", 'jennifer' ),
			'plain'  => $plain,
			'year'   => $year,
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	global $wpdb;
	$removed = array();
	foreach ( abh_test_search_fixtures() as $movie ) {
		$discs = get_posts(
			array(
				'post_type'      => 'abh_disc',
				'post_status'    => 'any',
				'post_parent'    => $movie,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( (array) $discs as $disc ) {
			wp_delete_post( (int) $disc, true );
		}
		if ( function_exists( 'abh_library_table' ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, user_id FROM ' . abh_library_table() . ' WHERE movie_post_id = %d',
					$movie
				),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				abh_library_delete_row( (int) $row['id'], (int) $row['user_id'] );
			}
		}
		wp_delete_post( $movie, true );
		$removed[] = $movie;
	}
	abh_test_search_json( array( 'removed' => $removed ) );
	return;
}

if ( $action !== 'seed' ) {
	abh_test_search_json( array( 'error' => 'Unknown action: ' . $action ) );
	return;
}

$user = get_user_by( 'login', $login );
if ( ! $user ) {
	abh_test_search_json( array( 'error' => 'Member not found: ' . $login ) );
	return;
}

$token  = strtolower( wp_generate_password( 10, false, false ) );
$cast   = strtolower( wp_generate_password( 10, false, false ) );
$hidden = strtolower( wp_generate_password( 10, false, false ) );
$place  = strtolower( wp_generate_password( 10, false, false ) );
$tag   = strtolower( wp_generate_password( 10, false, false ) );
$blurb = strtolower( wp_generate_password( 10, false, false ) );
$tmdb_prose = strtolower( wp_generate_password( 10, false, false ) );
$title = 'Playwright Search Fixture';
$tmdb  = '99' . (string) wp_rand( 1000000000, 9999999999 );
$upc   = '99' . (string) wp_rand( 1000000000, 9999999999 );

$movie = wp_insert_post(
	array(
		'post_type'   => 'movie',
		'post_status' => 'publish',
		'post_title'  => $title,
		'post_name'   => $tmdb,
	),
	true
);
if ( is_wp_error( $movie ) ) {
	abh_test_search_json( array( 'error' => $movie->get_error_message() ) );
	return;
}
$movie = (int) $movie;
update_post_meta( $movie, 'abh_search_fixture', '1' );
update_post_meta( $movie, 'cf_tmdb_id', $tmdb );
update_post_meta( $movie, 'cf_movie_name', $title );
update_post_meta( $movie, 'cf_release_year', '1974' );
update_post_meta( $movie, 'cf_director', 'Quarry ' . $token );
update_post_meta( $movie, 'cf_cast', 'Fixture Player ' . $cast . ' (' . $hidden . ')' );
update_post_meta( $movie, 'cf_production_countries', 'Fixtureland ' . $place );
update_post_meta( $movie, 'cf_keywords', 'fixturetag ' . $tag . ', Road Movie' );
update_post_meta( $movie, 'cf_overview', 'Fixture synopsis mentions ' . $tmdb_prose . '.' );
update_post_meta( $movie, 'cf_plot', 'Plot beats mention ' . $tmdb_prose . '.' );
update_post_meta( $movie, 'abh_editorial', '<p>Fixture writeup for the search suite mentions ' . $blurb . '. A boyfriend appears once.</p>' );
delete_post_meta( $movie, 'abh_writeup_draft' );
delete_post_meta( $movie, 'abh_writeup_hold_until' );

$disc = (int) abh_add_edition(
	$movie,
	array(
		'format'  => 'blu-ray',
		'country' => 'US',
		'region'  => 'A',
		'label'   => 'Fixture Label ' . $token,
		'set'     => 'Fixture Box ' . $token,
		'year'    => '1974',
		'upc'     => $upc,
		'discs'   => '3',
	),
	array(
		'source' => 'staff',
		'author' => 1,
	)
);
if ( $disc < 1 ) {
	wp_delete_post( $movie, true );
	abh_test_search_json( array( 'error' => 'Could not file a disc edition.' ) );
	return;
}
// A second pressing from somewhere else, in a format that predates the first:
// "VHS Japan" is two facts held by one edition, and neither word is in the
// film's title.
$vhs = (int) abh_add_edition(
	$movie,
	array(
		'format'  => 'vhs',
		'country' => 'JP',
		'region'  => '2',
		'label'   => 'Fixture Tape',
		'year'    => '1974',
		'discs'   => '1',
	),
	array(
		'source' => 'staff',
		'author' => 1,
	)
);
if ( $vhs < 1 ) {
	wp_delete_post( $disc, true );
	wp_delete_post( $movie, true );
	abh_test_search_json( array( 'error' => 'Could not file the second edition.' ) );
	return;
}



$row = abh_library_save(
	(int) $user->ID,
	array(
		'tmdb_id'       => $tmdb,
		'movie_post_id' => $movie,
		'notes'         => 'Fixture watchlist row',
		'watched'       => 0,
		'queued'        => 0,
	)
);
if ( is_wp_error( $row ) ) {
	wp_delete_post( $vhs, true );
	wp_delete_post( $disc, true );
	wp_delete_post( $movie, true );
	abh_test_search_json( array( 'error' => $row->get_error_message() ) );
	return;
}

if ( function_exists( 'abh_collection_set' ) ) {
	abh_collection_set( (int) $user->ID, (int) $vhs, true );
}

abh_test_search_json(
	array(
		'member'   => $login,
		'movie'    => $movie,
		'title'    => $title,
		'tmdb'     => $tmdb,
		'token'    => $token,
		'director' => 'Quarry ' . $token,
		'cast'     => $cast,
		'hidden'   => $hidden,
		'place'    => $place,
		'tag'      => $tag,
		'blurb'      => $blurb,
		'tmdb_prose' => $tmdb_prose,
		'upc'      => $upc,
		'label'    => 'Fixture Label ' . $token,
		'set'      => 'Fixture Box ' . $token,
		'disc'     => $disc,
		'vhs'      => $vhs,
		'format'   => 'VHS',
		'country'  => 'Japan',
		'entry'    => (int) $row['id'],
	)
);
