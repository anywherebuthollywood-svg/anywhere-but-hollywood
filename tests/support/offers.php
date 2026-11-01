<?php
/**
 * Local-only helpers for the offers table.
 * wp eval-file inside the DevKinsta PHP container.
 *
 * Applies a fake TMDB watch/providers map so grouping and gone-flags can be
 * asserted without a live JustWatch call.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'probe';
$tmdb   = '900670';

function abh_offers_test_emit( $payload ) {
	echo 'ABH_JSON:' . wp_json_encode( $payload ) . "\n";
}

function abh_offers_test_wipe( $tmdb ) {
	global $wpdb;
	if ( ! function_exists( 'abh_offers_table' ) ) {
		return;
	}
	$wpdb->delete( abh_offers_table(), array( 'tmdb_id' => $tmdb ), array( '%s' ) );
}

function abh_offers_test_body() {
	return array(
		'US' => array(
			'link'     => 'https://www.themoviedb.org/movie/670/watch?locale=US',
			'flatrate' => array(
				array(
					'provider_id'   => 8,
					'provider_name' => 'Netflix',
					'logo_path'     => '/netflix.png',
				),
			),
			'ads'      => array(
				array(
					'provider_id'   => 73,
					'provider_name' => 'Tubi TV',
					'logo_path'     => '/tubi.png',
				),
			),
		),
		'FR' => array(
			'link'     => 'https://www.themoviedb.org/movie/670/watch?locale=FR',
			'flatrate' => array(
				array(
					'provider_id'   => 381,
					'provider_name' => 'Canal+',
					'logo_path'     => '/canal.png',
				),
			),
		),
		'GB' => array(
			'link' => 'https://www.themoviedb.org/movie/670/watch?locale=GB',
			'rent' => array(
				array(
					'provider_id'   => 2,
					'provider_name' => 'Apple TV',
					'logo_path'     => '/apple.png',
				),
			),
		),
		'IT' => array(
			'link'     => 'https://www.themoviedb.org/movie/670/watch?locale=IT',
			'flatrate' => array(),
		),
	);
}

if ( $action === 'seed' ) {
	if ( ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'offers.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	abh_offers_test_wipe( $tmdb );
	$count   = abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	$payload = abh_offers_payload( $tmdb, false );
	abh_offers_test_emit(
		array(
			'upserted'      => $count,
			'tmdb'          => $payload['tmdb'],
			'attribution'   => $payload['attribution'],
			'home_country'  => $payload['country'],
			'domestic_keys' => $payload['home'] ? wp_list_pluck( $payload['home']['groups'], 'key' ) : array(),
			'domestic_us'   => $payload['home'] ? $payload['home']['country'] : '',
			'intl_codes'    => wp_list_pluck( $payload['international'], 'country' ),
			'intl_first'    => isset( $payload['international'][0]['country'] ) ? $payload['international'][0]['country'] : '',
		)
	);
	return;
}

if ( $action === 'drop_tubi' ) {
	$body = abh_offers_test_body();
	unset( $body['US']['ads'] );
	abh_offers_apply_tmdb_body( $tmdb, $body );
	$payload = abh_offers_payload( $tmdb, false );
	$names   = array();
	if ( $payload['home'] ) {
		foreach ( $payload['home']['groups'] as $group ) {
			foreach ( $group['providers'] as $p ) {
				$names[] = $p['name'];
			}
		}
	}
	abh_offers_test_emit( array( 'domestic_names' => $names ) );
	return;
}

if ( $action === 'markup' ) {
	if ( ! function_exists( 'abh_justwatch_markup' ) ) {
		abh_offers_test_emit( array( 'error' => 'justwatch markup missing' ) );
		return;
	}
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	$html = abh_justwatch_markup( $tmdb, 'Oldboy', '2003' );
	abh_offers_test_emit(
		array(
			'has_us'       => strpos( $html, 'Tubi' ) !== false || strpos( $html, 'Netflix' ) !== false,
			'has_home_us'  => strpos( $html, 'United States' ) !== false,
			'has_intl'     => strpos( $html, 'Also available internationally' ) !== false,
			'has_select'   => strpos( $html, 'abh-watch-country-select' ) !== false,
			'has_note'     => strpos( $html, 'not a streaming app' ) !== false,
			'has_fr'       => strpos( $html, 'France' ) !== false,
			'has_gb'       => strpos( $html, 'United Kingdom' ) !== false,
			'has_italy'    => strpos( $html, 'Italy' ) !== false,
			'tmdb_link'    => strpos( $html, 'themoviedb.org/movie/670/watch?locale=US' ) !== false,
			'justwatch'    => strpos( $html, 'JustWatch' ) !== false,
			'jw_dot_com'   => strpos( $html, 'justwatch.com' ) !== false,
		)
	);
	return;
}

if ( $action === 'seed_fr' ) {
	if ( ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'offers.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	add_filter(
		'abh_visitor_country',
		static function () {
			return 'FR';
		}
	);
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	$payload = abh_offers_payload( $tmdb, false );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'Oldboy', '2003' ) : '';
	abh_offers_test_emit(
		array(
			'home_country' => $payload['country'],
			'home_code'    => $payload['home'] ? $payload['home']['country'] : '',
			'intl_codes'   => wp_list_pluck( $payload['international'], 'country' ),
			'has_canal'    => strpos( $html, 'Canal+' ) !== false || strpos( $html, 'Canal' ) !== false,
			'has_france'   => strpos( $html, 'France' ) !== false,
			'tmdb_fr'      => strpos( $html, 'themoviedb.org/movie/670/watch?locale=FR' ) !== false,
			'empty_us'     => strpos( $html, 'No US streaming' ) !== false,
		)
	);
	return;
}

if ( $action === 'gone_all' ) {
	// A film whose every listing was dropped: the rows exist but are flagged
	// gone, so the stored snapshot is fresh and complete while nothing shows.
	// The page should then say "not in any country", not "not in the US".
	if ( ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'offers.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	abh_offers_apply_tmdb_body( $tmdb, array() );
	$payload = abh_offers_payload( $tmdb, false );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'Oldboy', '2003' ) : '';
	abh_offers_test_emit(
		array(
			'complete'       => ! empty( $payload['complete'] ),
			'home'           => $payload['home'] ? $payload['home']['country'] : '',
			'intl_codes'     => wp_list_pluck( $payload['international'], 'country' ),
			'anywhere_text'  => strpos( $html, 'in any country right now' ) !== false,
			'anywhere_class' => strpos( $html, 'abh-justwatch-empty--anywhere' ) !== false,
			'has_country'    => strpos( $html, 'abh-watch-country-name' ) !== false,
			'has_select'     => strpos( $html, 'abh-watch-country-select' ) !== false,
			'justwatch'      => strpos( $html, 'JustWatch' ) !== false,
		)
	);
	return;
}

if ( $action === 'country_names' ) {
	if ( ! function_exists( 'abh_offers_country_name' ) ) {
		abh_offers_test_emit( array( 'error' => 'offers.php is not loaded' ) );
		return;
	}
	abh_offers_test_emit(
		array(
			'HN' => abh_offers_country_name( 'HN' ),
			'GB' => abh_offers_country_name( 'GB' ),
			'US' => abh_offers_country_name( 'US' ),
			'KR' => abh_offers_country_name( 'KR' ),
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	abh_offers_test_wipe( $tmdb );
	abh_offers_test_emit( array( 'ok' => true ) );
	return;
}

abh_offers_test_emit( array( 'error' => 'unknown action' ) );
