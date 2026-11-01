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

function abh_offers_test_menu_summary( $html ) {
	return preg_match( '/<summary[^>]*>([^<]*)<\/summary>/', $html, $m ) ? $m[1] : '';
}

function abh_offers_test_current_choice( $html ) {
	return preg_match( '/class="abh-watch-country-option is-current"><button[^>]*data-country="([A-Z]{2})"/', $html, $m ) ? $m[1] : '';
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
			'has_us'         => strpos( $html, 'Tubi' ) !== false || strpos( $html, 'Netflix' ) !== false,
			'has_home_us'    => strpos( $html, 'United States' ) !== false,
			'has_intl'       => strpos( $html, 'Also available internationally' ) !== false,
			'has_menu'       => strpos( $html, 'abh-watch-country-menu' ) !== false,
			'choice_count'   => substr_count( $html, 'class="abh-watch-country-choice"' ),
			'menu_summary'   => abh_offers_test_menu_summary( $html ),
			'current_choice' => abh_offers_test_current_choice( $html ),
			'has_note'       => strpos( $html, 'not a streaming app' ) !== false,
			'has_fr'         => strpos( $html, 'France' ) !== false,
			'has_gb'         => strpos( $html, 'United Kingdom' ) !== false,
			'has_italy'      => strpos( $html, 'Italy' ) !== false,
			'tmdb_link'      => strpos( $html, 'themoviedb.org/movie/670/watch?locale=US' ) !== false,
			'justwatch'      => strpos( $html, 'JustWatch' ) !== false,
			'jw_dot_com'     => strpos( $html, 'justwatch.com' ) !== false,
		)
	);
	return;
}

if ( $action === 'markup_html' ) {
	// The rendered section itself, for the browser spec that checks the country
	// rows turn gold on hover against the site's real stylesheets.
	if ( ! function_exists( 'abh_justwatch_markup' ) || ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'justwatch markup missing' ) );
		return;
	}
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	abh_offers_test_emit( array( 'html' => abh_justwatch_markup( $tmdb, 'Oldboy', '2003' ) ) );
	return;
}

if ( $action === 'markup_home_empty' ) {
	// The visitor's own country has nothing, so the menu opens already naming a
	// country rather than a placeholder: the summary carries that country's name
	// and its row is the current one.
	if ( ! function_exists( 'abh_justwatch_markup' ) || ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'justwatch markup missing' ) );
		return;
	}
	$body = abh_offers_test_body();
	unset( $body['US'] );
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, $body );
	$payload = abh_offers_payload( $tmdb, false );
	$html    = abh_justwatch_markup( $tmdb, 'Oldboy', '2003' );
	$first   = isset( $payload['international'][0]['country'] ) ? (string) $payload['international'][0]['country'] : '';
	abh_offers_test_emit(
		array(
			'home'            => $payload['home'] ? $payload['home']['country'] : '',
			'intl_codes'      => wp_list_pluck( $payload['international'], 'country' ),
			'first_intl_name' => $first !== '' ? abh_offers_country_name( $first ) : '',
			'menu_label'      => preg_match( '/<p class="abh-watch-intl-label"[^>]*>([^<]*)</', $html, $m ) ? $m[1] : '',
			'menu_summary'    => abh_offers_test_menu_summary( $html ),
			'current_choice'  => abh_offers_test_current_choice( $html ),
			'has_placeholder' => strpos( $html, 'Choose a country' ) !== false,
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
			'has_menu'       => strpos( $html, 'abh-watch-country-menu' ) !== false,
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

if ( $action === 'page_fixture' ) {
	// A real movie page for the browser spec: a post whose slug is the fixture
	// TMDB id, with offers everywhere but the visitor's home country, so the menu
	// renders already naming a country.
	if ( ! function_exists( 'abh_offers_apply_tmdb_body' ) || ! function_exists( 'abh_justwatch_markup' ) ) {
		abh_offers_test_emit( array( 'error' => 'offers.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	$found   = get_posts(
		array(
			'post_type'   => 'movie',
			'post_status' => 'any',
			'name'        => $tmdb,
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	$post_id = $found ? (int) $found[0] : 0;
	if ( $post_id < 1 ) {
		$created = wp_insert_post(
			array(
				'post_type'   => 'movie',
				'post_status' => 'publish',
				'post_title'  => 'Playwright Watch Country',
				'post_name'   => $tmdb,
			),
			true
		);
		if ( is_wp_error( $created ) ) {
			abh_offers_test_emit( array( 'error' => $created->get_error_message() ) );
			return;
		}
		$post_id = (int) $created;
		// Only a post this helper made is one it may delete again.
		update_post_meta( $post_id, 'abh_offers_test_fixture', '1' );
	}
	update_post_meta( $post_id, 'cf_tmdb_id', $tmdb );
	$body = abh_offers_test_body();
	unset( $body['US'] );
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, $body );
	$payload = abh_offers_payload( $tmdb, false );
	abh_offers_test_emit(
		array(
			'id'        => $post_id,
			'url'       => get_permalink( $post_id ),
			'home'      => $payload['home'] ? $payload['home']['country'] : '',
			'codes'     => wp_list_pluck( $payload['international'], 'country' ),
			'names'     => wp_list_pluck( $payload['international'], 'name' ),
		)
	);
	return;
}

if ( $action === 'page_cleanup' ) {
	$found = get_posts(
		array(
			'post_type'   => 'movie',
			'post_status' => 'any',
			'name'        => $tmdb,
			'numberposts' => 1,
			'fields'      => 'ids',
			'meta_key'    => 'abh_offers_test_fixture',
			'meta_value'  => '1',
		)
	);
	foreach ( $found as $id ) {
		wp_delete_post( (int) $id, true );
	}
	abh_offers_test_wipe( $tmdb );
	abh_offers_test_emit( array( 'ok' => true, 'deleted' => count( $found ) ) );
	return;
}

if ( $action === 'beyond_seed' ) {
	if ( ! function_exists( 'abh_beyond_upsert' ) || ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	if ( function_exists( 'abh_beyond_install_table' ) && ! abh_beyond_table_ready() ) {
		abh_beyond_install_table();
	}
	abh_offers_test_wipe( $tmdb );
	if ( function_exists( 'abh_beyond_wipe' ) ) {
		abh_beyond_wipe( $tmdb );
	}
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	abh_beyond_upsert( $tmdb, 'ZA', 'showmax', 'flatrate', '', 'Oldboy', '2003' );
	// Link health is probed from the live network and is exercised by its own
	// tests; clear it here so a sandbox that cannot reach showmax.com does not
	// hide a listing this test deliberately seeded.
	delete_option( 'abh_beyond_health' );
	delete_option( 'abh_beyond_health_time' );
	$payload = abh_offers_payload( $tmdb, false );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'Oldboy', '2003' ) : '';
	$beyond  = isset( $payload['beyond'] ) ? $payload['beyond'] : array();
	abh_offers_test_emit(
		array(
			'attribution'   => $payload['attribution'],
			'intl_codes'    => wp_list_pluck( $payload['international'], 'country' ),
			'beyond_home'   => ! empty( $beyond['home'] ) ? $beyond['home']['country'] : '',
			'beyond_intl'   => isset( $beyond['international'] ) ? wp_list_pluck( $beyond['international'], 'country' ) : array(),
			'has_beyond'    => strpos( $html, 'Beyond JustWatch' ) !== false,
			'has_showmax'   => strpos( $html, 'Showmax' ) !== false,
			'has_blurb'     => strpos( $html, 'does not cover' ) !== false,
			'jw_dot_com'    => strpos( $html, 'justwatch.com' ) !== false,
			'showmax_mixed' => $payload['home'] && strpos( wp_json_encode( $payload['home'] ), 'Showmax' ) !== false,
			'more_like'     => isset( $beyond['more_like'] ) ? $beyond['more_like'] : null,
			'has_mlt'       => strpos( $html, 'abh-beyond-mlt' ) !== false,
		)
	);
	return;
}

if ( $action === 'beyond_miss' ) {
	if ( ! function_exists( 'abh_beyond_for_payload' ) || ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	if ( function_exists( 'abh_beyond_install_table' ) && ! abh_beyond_table_ready() ) {
		abh_beyond_install_table();
	}
	abh_offers_test_wipe( $tmdb );
	if ( function_exists( 'abh_beyond_wipe' ) ) {
		abh_beyond_wipe( $tmdb );
	}
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	delete_option( 'abh_beyond_health' );
	delete_option( 'abh_beyond_health_time' );
	$payload = abh_offers_payload( $tmdb, false );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'Oldboy', '2003' ) : '';
	$beyond  = isset( $payload['beyond'] ) ? $payload['beyond'] : array();
	$mlt     = isset( $beyond['more_like'] ) && is_array( $beyond['more_like'] ) ? $beyond['more_like'] : array();
	$bare    = false;
	$has_url = true;
	foreach ( $mlt as $card ) {
		if ( empty( $card['services'] ) ) {
			$bare = true;
		}
		foreach ( (array) ( isset( $card['offers'] ) ? $card['offers'] : array() ) as $offer ) {
			if ( empty( $offer['url'] ) ) {
				$has_url = false;
			}
		}
	}
	abh_offers_test_emit(
		array(
			'more_like_is_array' => isset( $beyond['more_like'] ) && is_array( $beyond['more_like'] ),
			'more_like_bare'     => $bare,
			'offers_have_urls'   => $has_url,
			'has_beyond'         => strpos( $html, 'Beyond JustWatch' ) !== false,
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	abh_offers_test_wipe( $tmdb );
	if ( function_exists( 'abh_beyond_wipe' ) ) {
		abh_beyond_wipe( $tmdb );
	}
	abh_offers_test_emit( array( 'ok' => true ) );
	return;
}

abh_offers_test_emit( array( 'error' => 'unknown action' ) );
