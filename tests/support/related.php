<?php
/**
 * Local-only helpers for the more-like-this Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 *
 * Both checks are about one failure: the row used to top itself up from a
 * `post_date DESC` query, so a film published that morning appeared under a
 * 1966 film it had nothing in common with.
 *
 * 1. Synthetic fingerprints — a source, a neighbour from its own era, the same
 *    country in a later era, and an unrelated film. The unrelated film must
 *    appear in neither tier, and nothing here can see a post date.
 * 2. The catalog itself — every id the row returns for a sample of films must
 *    either be an editorial pick or share at least one axis with the film whose
 *    page it is on.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'probe';

function abh_related_test_set( $names ) {
	$set = array();
	foreach ( (array) $names as $name ) {
		$name = strtolower( trim( (string) $name ) );
		if ( $name !== '' ) {
			$set[ $name ] = true;
		}
	}
	return $set;
}

/**
 * A fingerprint in the shape abh_movie_related_fingerprint() returns.
 */
function abh_related_test_fingerprint( $year, $genres, $countries, $studios, $roles ) {
	$directors = abh_related_test_set( isset( $roles['directors'] ) ? $roles['directors'] : array() );
	$writers   = abh_related_test_set( isset( $roles['writers'] ) ? $roles['writers'] : array() );
	$camera    = abh_related_test_set( isset( $roles['cinematography'] ) ? $roles['cinematography'] : array() );
	$music     = abh_related_test_set( isset( $roles['music'] ) ? $roles['music'] : array() );
	$cast      = abh_related_test_set( isset( $roles['cast'] ) ? $roles['cast'] : array() );
	return array(
		'genres'         => abh_related_test_set( $genres ),
		'directors'      => $directors,
		'writers'        => $writers,
		'cinematography' => $camera,
		'music'          => $music,
		'cast'           => $cast,
		'people'         => $directors + $writers + $camera + $music + $cast,
		'studios'        => abh_related_test_set( $studios ),
		'collection'     => array(),
		'countries'      => abh_related_test_set( $countries ),
		'year'           => (int) $year,
	);
}

/**
 * The regression in miniature: one 1966 Swedish drama, two genuine neighbours,
 * and a 1992 American comedy it shares nothing with.
 *
 * @return array id => array( label, print ).
 */
function abh_related_test_films() {
	return array(
		900001 => array(
			'label' => 'source (1966, Swedish drama)',
			'print' => abh_related_test_fingerprint(
				1966,
				array( 'drama' ),
				array( 'SE' ),
				array( 'SF Studios' ),
				array(
					'directors'      => array( 'Ingmar Bergman' ),
					'writers'        => array( 'Ingmar Bergman' ),
					'cinematography' => array( 'Sven Nykvist' ),
					'cast'           => array( 'Bibi Andersson', 'Liv Ullmann' ),
				)
			),
		),
		900002 => array(
			'label' => 'neighbour (1968, same studio, shared lead)',
			'print' => abh_related_test_fingerprint(
				1968,
				array( 'drama' ),
				array( 'SE' ),
				array( 'SF Studios' ),
				array(
					'directors' => array( 'Vilgot Sjoman' ),
					'cast'      => array( 'Bibi Andersson' ),
				)
			),
		),
		900003 => array(
			'label' => 'neighbour (2018, same country and genre)',
			'print' => abh_related_test_fingerprint(
				2018,
				array( 'drama' ),
				array( 'SE' ),
				array( 'Meta Film' ),
				array( 'cast' => array( 'Eva Melander' ) )
			),
		),
		900004 => array(
			'label' => 'stranger (1992, American comedy)',
			'print' => abh_related_test_fingerprint(
				1992,
				array( 'comedy' ),
				array( 'US' ),
				array( 'TriStar Pictures' ),
				array(
					'directors' => array( 'Bob Logan' ),
					'cast'      => array( 'Corey Feldman' ),
				)
			),
		),
	);
}

if ( $action === 'probe' ) {
	$films  = abh_related_test_films();
	$prints = array();
	foreach ( $films as $id => $film ) {
		$prints[ $id ] = $film['print'];
	}
	$source = $prints[900001];
	unset( $prints[900001] );

	$df     = abh_movie_related_df( $prints );
	$corpus = count( $prints );
	$rank   = abh_movie_related_rank_fingerprints( $source, $prints );

	$label = function ( $id ) use ( $films ) {
		return isset( $films[ $id ] ) ? $films[ $id ]['label'] : (string) $id;
	};

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'        => true,
			'synthetic' => array(
				'related'            => array_map( $label, $rank['related'] ),
				'near'               => array_map( $label, $rank['near'] ),
				'stranger_in_row'    => in_array( 900004, $rank['related'], true ) || in_array( 900004, $rank['near'], true ),
				'stranger_score'     => (float) abh_movie_related_fingerprint_score( $source, $prints[900004], $df, $corpus ),
				'neighbour_first'    => isset( $rank['related'][0] ) && 900002 === $rank['related'][0],
				'same_era_score'     => (float) abh_movie_related_fingerprint_score( $source, $prints[900002], $df, $corpus ),
				'later_era_score'    => (float) abh_movie_related_fingerprint_score( $source, $prints[900003], $df, $corpus ),
			),
		)
	) . "\n";
	return;
}


if ( $action === 'catalog' ) {
	$films = get_posts(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_query'  => array(
				array(
					'key'     => 'abh_editorial',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
	$films = array_map( 'intval', $films );
	$total = count( $films );

	// A spread across the catalog, plus two films whose row genuinely has fewer
	// than six matches — the case the old post-date fallback used to fill.
	$sample = array();
	$step   = max( 1, (int) floor( $total / 8 ) );
	for ( $i = 0; $i < 12 && ( $i * $step ) < $total; $i++ ) {
		$sample[] = $films[ $i * $step ];
	}
	$short = array();
	foreach ( $films as $id ) {
		if ( count( $short ) >= 2 ) {
			break;
		}
		$rank = abh_movie_related_rank( $id, array( $id => true ) );
		if ( count( $rank['related'] ) < 6 ) {
			$short[] = $id;
		}
	}
	$sample = array_values( array_unique( array_merge( $short, $sample ) ) );

	$rows       = array();
	$violations = array();
	$from_near  = 0;
	foreach ( $sample as $id ) {
		$rank  = abh_movie_related_rank( $id, array( $id => true ) );
		$tiers = array();
		foreach ( array( 'related', 'near' ) as $tier ) {
			foreach ( $rank[ $tier ] as $other ) {
				$tiers[ $other ] = $tier;
			}
		}
		$allowed = array();
		if ( function_exists( 'abh_claude_related_cards' ) ) {
			$picked = get_post_meta( $id, 'abh_claude_related_ids', true );
			foreach ( abh_claude_related_cards( $picked ) as $card ) {
				$allowed[ (int) ( isset( $card['id'] ) ? $card['id'] : 0 ) ] = true;
			}
		}
		$row   = abh_movie_related_ids( $id, 9 );
		$cards = array();
		foreach ( $row as $other ) {
			$source = 'missing';
			if ( isset( $allowed[ (int) $other ] ) ) {
				$source = 'curated';
			} elseif ( isset( $tiers[ (int) $other ] ) ) {
				$source = $tiers[ (int) $other ];
				if ( 'near' === $source ) {
					$from_near++;
				}
			} else {
				$violations[] = array(
					'source' => get_the_title( $id ),
					'card'   => get_the_title( $other ),
				);
			}
			$cards[] = $source . ':' . get_the_title( $other );
		}
		$rows[] = array(
			'title' => get_the_title( $id ),
			'count' => count( $row ),
			'cards' => $cards,
		);
	}

	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'         => true,
			'films'      => $total,
			'checked'    => count( $sample ),
			'from_near'  => $from_near,
			'violations' => $violations,
			'rows'       => $rows,
		)
	) . "\n";
	return;
}

echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Unknown action ' . $action ) ) . "\n";
