<?php
/**
 * Local-only helpers for the voice-sample ranking tests.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * The five writeups sent with a draft are the ones that brought the most hits
 * to the site, so the fixtures are landings rows rather than engagement: five
 * films with descending Facebook landings, one with more landings than any of
 * them from a channel that is not Facebook, and one with no landings at all to
 * rank on engagement behind them. The counts are large enough to outrank
 * whatever the site copy already holds, and everything written is removed again
 * by `cleanup`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'rank';

function abh_test_samples_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/**
 * The fixtures, by name.
 *
 * Facebook landings lead: 90006 down to 90002 across the five, with Alpha and
 * Bravo tied at the top so the engagement key has to break it. Foxtrot drew
 * more readers than all of them and none of them from the post, which is the
 * channel rule; Golf carries the largest engagement on the site and no
 * landings at all, which is what "hits first" is supposed to leave behind.
 *
 * @return array<string,array{facebook:int,direct:int,reactions:int}>
 */
function abh_test_samples_specs() {
	return array(
		'Alpha'   => array( 'facebook' => 90006, 'direct' => 0,      'reactions' => 1 ),
		'Bravo'   => array( 'facebook' => 90006, 'direct' => 0,      'reactions' => 40 ),
		'Charlie' => array( 'facebook' => 90004, 'direct' => 0,      'reactions' => 1 ),
		'Delta'   => array( 'facebook' => 90003, 'direct' => 0,      'reactions' => 1 ),
		'Echo'    => array( 'facebook' => 90002, 'direct' => 0,      'reactions' => 1 ),
		'Foxtrot' => array( 'facebook' => 0,     'direct' => 120000, 'reactions' => 1 ),
		'Golf'    => array( 'facebook' => 0,     'direct' => 0,      'reactions' => 500000 ),
	);
}

/**
 * Fixture id per name, as left by the last seed.
 *
 * @return array<string,int>
 */
function abh_test_samples_ids() {
	$ids = array();
	foreach ( (array) get_option( 'abh_playwright_sample_films', array() ) as $name => $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ (string) $name ] = $id;
		}
	}
	return $ids;
}

function abh_test_samples_title( $name ) {
	return 'ABH Voice Sample ' . $name;
}

function abh_test_samples_cleanup() {
	global $wpdb;
	$ids = abh_test_samples_ids();
	delete_option( 'abh_playwright_sample_films' );
	if ( ! $ids ) {
		return array( 'posts' => 0, 'rows' => 0 );
	}
	$in   = implode( ',', array_values( $ids ) );
	$rows = (int) $wpdb->query( 'DELETE FROM ' . abh_landings_table() . " WHERE movie_id IN ({$in})" );
	$wpdb->query( 'DELETE FROM ' . abh_landings_visitors_table() . " WHERE movie_id IN ({$in})" );
	$posts = 0;
	foreach ( $ids as $id ) {
		if ( wp_delete_post( (int) $id, true ) ) {
			$posts++;
		}
	}
	return array( 'posts' => $posts, 'rows' => $rows );
}

function abh_test_samples_seed() {
	global $wpdb;
	abh_test_samples_cleanup();
	$day  = current_time( 'Y-m-d' );
	$ids  = array();
	$out  = array();
	foreach ( abh_test_samples_specs() as $name => $spec ) {
		$title = abh_test_samples_title( $name );
		$id    = wp_insert_post(
			array(
				'post_type'   => 'movie',
				'post_status' => 'publish',
				'post_title'  => $title,
				'post_name'   => 'abh-voice-sample-' . strtolower( $name ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return array( 'error' => $id->get_error_message() );
		}
		$id = (int) $id;
		update_post_meta( $id, 'cf_movie_name', $title );
		update_post_meta( $id, 'cf_release_year', '1999' );
		update_post_meta(
			$id,
			'abh_editorial',
			'A voice sample fixture for ' . $name . '. It runs long enough to clear the length the selector asks of a writeup, and no longer than that.'
		);
		update_post_meta(
			$id,
			'abh_fb_insights',
			array(
				'views'     => null,
				'viewers'   => null,
				'likes'     => (int) $spec['reactions'],
				'comments'  => 0,
				'shares'    => 0,
				'reactions' => (int) $spec['reactions'],
				'clicks'    => 0,
				'error'     => '',
			)
		);
		update_post_meta( $id, 'abh_fb_insights_at', time() );
		foreach ( array( 'facebook', 'direct' ) as $channel ) {
			$hits = (int) $spec[ $channel ];
			if ( $hits > 0 ) {
				$wpdb->insert(
					abh_landings_table(),
					array(
						'movie_id' => $id,
						'day'      => $day,
						'channel'  => $channel,
						'campaign' => 'sample_test',
						'hits'     => $hits,
					)
				);
			}
		}
		$ids[ $name ] = $id;
		$out[ $name ] = array( 'id' => $id, 'title' => $title );
	}
	update_option( 'abh_playwright_sample_films', $ids, false );
	return array( 'films' => $out );
}

/**
 * What the selector sends, in order, for the fixtures and for the site.
 *
 * @param int $exclude_id
 * @return array[]
 */
function abh_test_samples_rank( $exclude_id = 0 ) {
	$ids   = abh_test_samples_ids();
	$by_id = array();
	foreach ( $ids as $name => $id ) {
		$by_id[ $id ] = $name;
	}
	$out = array();
	foreach ( abh_claude_style_examples( (int) $exclude_id ) as $row ) {
		$out[] = array(
			'name'   => isset( $by_id[ (int) $row['id'] ] ) ? $by_id[ (int) $row['id'] ] : '',
			'id'     => (int) $row['id'],
			'title'  => (string) $row['title'],
			'hits'   => (int) $row['hits'],
			'score'  => (int) $row['score'],
			'chars'  => strlen( (string) $row['text'] ),
		);
	}
	return $out;
}

if ( $action === 'channels' ) {
	$ids  = abh_test_samples_ids();
	$hits = function_exists( 'abh_claude_style_landing_hits' )
		? abh_claude_style_landing_hits( array_values( $ids ) )
		: array();
	$facebook = array();
	foreach ( $ids as $name => $id ) {
		$facebook[ $name ] = isset( $hits[ $id ] ) ? (int) $hits[ $id ] : 0;
	}
	abh_test_samples_json(
		array(
			'facebook_hits' => $facebook,
			// What the page counted for Foxtrot from every outlet at once, so
			// the test can say the readers were real and the channel was not.
			'foxtrot_total' => isset( $ids['Foxtrot'] ) ? (int) abh_landings_total( (int) $ids['Foxtrot'] ) : 0,
		)
	);
	return;
}

if ( $action === 'seed' ) {
	abh_test_samples_json( abh_test_samples_seed() );
	return;
}

if ( $action === 'rank' ) {
	abh_test_samples_json( array( 'order' => abh_test_samples_rank() ) );
	return;
}

if ( $action === 'exclude' ) {
	$ids = abh_test_samples_ids();
	abh_test_samples_json(
		array(
			'excluded' => isset( $ids['Alpha'] ) ? (int) $ids['Alpha'] : 0,
			'order'    => abh_test_samples_rank( isset( $ids['Alpha'] ) ? (int) $ids['Alpha'] : 0 ),
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	abh_test_samples_json( abh_test_samples_cleanup() );
	return;
}

abh_test_samples_json( array( 'error' => 'Unknown action: ' . $action ) );
