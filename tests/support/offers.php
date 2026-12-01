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
			'link'     => 'https://www.themoviedb.org/movie/670/watch?locale=GB',
			'flatrate' => array(
				array(
					'provider_id'   => 8,
					'provider_name' => 'Netflix',
					'logo_path'     => '/netflix.png',
				),
			),
			'rent'     => array(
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
	// How to see only: the beyond rail names real countries from TMDB and
	// would make a substring check for "Italy" pass on a film that is not in
	// the seeded watch list.
	$html = abh_justwatch_markup( $tmdb, 'Oldboy', '2003', false );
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
			'has_fr'         => strpos( $html, 'data-country="FR"' ) !== false,
			'has_gb'         => strpos( $html, 'data-country="GB"' ) !== false,
			'has_italy'      => strpos( $html, 'data-country="IT"' ) !== false,
			'tmdb_link'      => strpos( $html, 'themoviedb.org/movie/670/watch?locale=US' ) !== false,
			'justwatch'      => strpos( $html, 'JustWatch' ) !== false,
			'jw_dot_com'     => strpos( $html, 'justwatch.com' ) !== false,
		)
	);
	return;
}

if ( $action === 'markup_rent_abroad' ) {
	if ( ! function_exists( 'abh_justwatch_markup' ) ) {
		abh_offers_test_emit( array( 'error' => 'justwatch markup missing' ) );
		return;
	}
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body(
		$tmdb,
		array(
			'US' => array(
				'link' => 'https://www.themoviedb.org/movie/670/watch?locale=US',
			),
			'FR' => array(
				'link' => 'https://www.themoviedb.org/movie/670/watch?locale=FR',
				'rent' => array(
					array(
						'provider_id'   => 310,
						'provider_name' => 'LaCinetek',
						'logo_path'     => '/lacinetek.png',
					),
				),
				'buy'  => array(
					array(
						'provider_id'   => 310,
						'provider_name' => 'LaCinetek',
						'logo_path'     => '/lacinetek.png',
					),
				),
			),
		)
	);
	$html = abh_justwatch_markup( $tmdb, 'Three Times', '2005' );
	$view = abh_justwatch_view( $tmdb, 'Three Times', '2005', '', false );
	$state = function_exists( 'abh_avail_state' ) ? abh_avail_state( 0, $tmdb, false ) : array();
	global $wpdb;
	$sql_abroad = 0;
	if ( function_exists( 'abh_offers_table' ) && function_exists( 'abh_library_sql_watch_types' ) && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready() ) {
		$offers = abh_offers_table();
		$types  = abh_library_sql_watch_types();
		$in     = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$vals   = $types;
		$vals[] = (string) $tmdb;
		$vals[] = 'US';
		$sql_abroad = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$offers} o WHERE o.gone = 0 AND o.source = 'tmdb' AND CHAR_LENGTH(o.country) = 2 AND o.offer_type IN ({$in}) AND o.tmdb_id = %s AND o.country <> %s",
				$vals
			)
		);
	}
	$out  = array(
		'nowhere'        => ! empty( $view['nowhere'] ),
		'hunt'           => ! empty( $state['hunt'] ),
		'abroad'         => ! empty( $state['intl'] ),
		'sql_abroad'     => $sql_abroad,
		'intl_count'     => is_array( $view['intl'] ) ? count( $view['intl'] ) : 0,
		'stream_count'   => is_array( $view['intl_stream'] ) ? count( $view['intl_stream'] ) : 0,
		'has_france'     => strpos( $html, 'France' ) !== false,
		'has_lacinetek'  => strpos( $html, 'LaCinetek' ) !== false,
		'has_intl'       => strpos( $html, 'Available internationally' ) !== false,
		'anywhere_empty' => strpos( $html, 'in any country right now' ) !== false,
	);
	abh_offers_test_wipe( $tmdb );
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	abh_offers_test_emit( $out );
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

// A film blocked at home: it streams abroad (FR, GB) and has no US listing
// of any kind, so "Movies they don't want you to see" should lead with it.
function abh_offers_test_blocked_body() {
	return array(
		'FR' => array(
			'link'     => 'https://www.themoviedb.org/movie/900670/watch?locale=FR',
			'flatrate' => array(
				array( 'provider_id' => 381, 'provider_name' => 'Canal+', 'logo_path' => '/canal.png' ),
			),
		),
		'GB' => array(
			'link'     => 'https://www.themoviedb.org/movie/900670/watch?locale=GB',
			'flatrate' => array(
				array( 'provider_id' => 337, 'provider_name' => 'Disney Plus', 'logo_path' => '/disney.png' ),
			),
		),
	);
}

if ( $action === 'beyond_seed' ) {
	if ( ! function_exists( 'abh_beyond_for_payload' ) || ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	$similar = '900671';
	abh_offers_test_wipe( $tmdb );
	abh_offers_test_wipe( $similar );
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_blocked_body() );
	abh_offers_apply_tmdb_body( $similar, abh_offers_test_blocked_body() );
	set_transient( 'abh_tmdb_watch_body_' . $similar, array( 'id' => (int) $similar ), HOUR_IN_SECONDS );
	set_transient(
		abh_beyond_candidate_cache_key( $tmdb ),
		array(
			array(
				'id'            => (int) $similar,
				'title'         => 'A Neighbouring Ban',
				'release_date'  => '2018-03-01',
				'poster_path'   => '/ban.jpg',
			),
		),
		HOUR_IN_SECONDS
	);
	abh_beyond_forget( $tmdb );

	$payload = abh_offers_payload( $tmdb, false, 'US' );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'The Forbidden Reel', '2019' ) : '';
	$beyond  = isset( $payload['beyond'] ) ? $payload['beyond'] : array();
	$blocked = isset( $beyond['blocked'] ) && is_array( $beyond['blocked'] ) ? $beyond['blocked'] : array();
	$current = null;
	foreach ( $blocked as $card ) {
		if ( ! empty( $card['current'] ) ) {
			$current = $card;
		}
	}
	abh_offers_test_emit(
		array(
			'attribution'       => $payload['attribution'],
			'beyond_home'       => isset( $beyond['home'] ) ? $beyond['home'] : '',
			'blocked_count'     => count( $blocked ),
			'has_current'       => $current !== null,
			'current_countries' => $current ? $current['country_names'] : array(),
			'home_streaming'    => $payload['home'] && ! empty( $payload['home']['groups'] ),
			'has_wtd'           => strpos( $html, 'Movies they don' ) !== false,
			'has_wtd_sub'       => strpos( $html, 'Related movies only streaming in other territories' ) !== false,
			'wtd_title_class'   => (bool) preg_match( '/abh-beyond[\s\S]*abh-justwatch-title[\s\S]*Movies they don/', $html ),
			'wtd_empty_class'   => (bool) preg_match( '/abh-beyond[\s\S]*abh-justwatch-empty[\s\S]*Related movies only streaming/', $html ),
			'has_france'        => strpos( $html, 'France' ) !== false,
			'has_this_film'     => strpos( $html, 'This film' ) !== false,
			'has_mlt'           => strpos( $html, 'abh-beyond-mlt' ) !== false,
			'jw_dot_com_cards'  => (bool) preg_match( '/abh-beyond-mlt-link[^>]*justwatch\.com/', $html ),
			'tmdb_dot_org_cards' => (bool) preg_match( '/abh-beyond-mlt-link[^>]*themoviedb\.org/', $html ),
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
	abh_offers_test_wipe( $tmdb );
	// This film streams at home (US has Netflix), so it is not kept from anyone.
	abh_offers_apply_tmdb_body( $tmdb, abh_offers_test_body() );
	set_transient( 'abh_tmdb_payload_' . $tmdb, array( 'id' => (int) $tmdb, 'title' => 'The Forbidden Reel', 'release_date' => '2019-06-01', 'poster_path' => '/forbidden.jpg' ), HOUR_IN_SECONDS );
	set_transient( abh_beyond_candidate_cache_key( $tmdb ), array(), HOUR_IN_SECONDS );
	abh_beyond_forget( $tmdb );

	$payload = abh_offers_payload( $tmdb, false, 'US' );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'The Forbidden Reel', '2019' ) : '';
	$beyond  = isset( $payload['beyond'] ) ? $payload['beyond'] : array();
	$blocked = isset( $beyond['blocked'] ) && is_array( $beyond['blocked'] ) ? $beyond['blocked'] : array();
	$has_cur = false;
	foreach ( $blocked as $card ) {
		if ( ! empty( $card['current'] ) ) {
			$has_cur = true;
		}
	}
	abh_offers_test_emit(
		array(
			'blocked_is_array' => is_array( $blocked ),
			'has_current'      => $has_cur,
			'has_wtd'          => strpos( $html, 'Movies they don' ) !== false,
		)
	);
	return;
}

if ( $action === 'beyond_rent_home' ) {
	if ( ! function_exists( 'abh_beyond_for_payload' ) || ! function_exists( 'abh_offers_apply_tmdb_body' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	abh_offers_test_wipe( $tmdb );
	// Rent/buy at home is still a way to watch it (Nine Days on Apple TV), so
	// streaming abroad must not put this film on the rail.
	$body = abh_offers_test_blocked_body();
	$body['US'] = array(
		'link' => 'https://www.themoviedb.org/movie/900670/watch?locale=US',
		'rent' => array(
			array( 'provider_id' => 2, 'provider_name' => 'Apple TV', 'logo_path' => '/apple.png' ),
		),
	);
	abh_offers_apply_tmdb_body( $tmdb, $body );
	set_transient( 'abh_tmdb_payload_' . $tmdb, array( 'id' => (int) $tmdb, 'title' => 'Nine Days', 'release_date' => '2021-07-30', 'poster_path' => '/nine.jpg' ), HOUR_IN_SECONDS );
	set_transient( abh_beyond_candidate_cache_key( $tmdb ), array(), HOUR_IN_SECONDS );
	abh_beyond_forget( $tmdb );

	$payload = abh_offers_payload( $tmdb, false, 'US' );
	$html    = function_exists( 'abh_justwatch_markup' ) ? abh_justwatch_markup( $tmdb, 'Nine Days', '2021' ) : '';
	$beyond  = isset( $payload['beyond'] ) ? $payload['beyond'] : array();
	$blocked = isset( $beyond['blocked'] ) && is_array( $beyond['blocked'] ) ? $beyond['blocked'] : array();
	$has_cur = false;
	foreach ( $blocked as $card ) {
		if ( ! empty( $card['current'] ) ) {
			$has_cur = true;
		}
	}
	abh_offers_test_emit(
		array(
			'blocked_is_array' => is_array( $blocked ),
			'has_current'      => $has_cur,
			'has_wtd'          => strpos( $html, 'Movies they don' ) !== false,
		)
	);
	return;
}

/**
 * One blocked-in-US candidate for the rail: it streams in FR and GB and has no
 * listing of any kind at home. $fetched says whether the 12-hour body transient
 * is still there, i.e. whether a watch/providers fetch ran recently.
 */
function abh_offers_test_blocked_candidate( $id, $title, $fetched = true ) {
	$id = (string) $id;
	if ( ! abh_offers_table_ready() ) {
		abh_offers_install_table();
	}
	abh_offers_test_wipe( $id );
	abh_offers_apply_tmdb_body( $id, abh_offers_test_blocked_body() );
	if ( $fetched ) {
		set_transient( 'abh_tmdb_watch_body_' . $id, array( 'id' => (int) $id ), HOUR_IN_SECONDS );
	} else {
		delete_transient( 'abh_tmdb_watch_body_' . $id );
	}
	return array(
		'id'           => (int) $id,
		'title'        => $title,
		'release_date' => '2018-03-01',
		'poster_path'  => '/ban.jpg',
	);
}

/** Remove a fixture movie page and forget its cached TMDB -> post lookup. */
function abh_offers_test_drop_movie( $tmdb ) {
	$tmdb = (string) $tmdb;
	$found = get_posts(
		array(
			'post_type'   => 'movie',
			'post_status' => 'any',
			'name'        => $tmdb,
			'numberposts' => 5,
			'fields'      => 'ids',
		)
	);
	foreach ( (array) $found as $post_id ) {
		// Only a post this helper made is one it may delete again.
		if ( (string) get_post_meta( (int) $post_id, 'abh_offers_test_fixture', true ) === '1' ) {
			wp_delete_post( (int) $post_id, true );
		}
	}
	wp_cache_delete( 'abh_movie_id_' . $tmdb, 'abh' );
}

/**
 * A published movie page for a fixture TMDB id, so the rail reads that film as
 * a catalog title. No writeup on it: a catalog title is not a featured one.
 */
function abh_offers_test_catalog_movie( $tmdb, $title ) {
	$tmdb = (string) $tmdb;
	abh_offers_test_drop_movie( $tmdb );
	$post_id = wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'publish',
			'post_title'  => $title,
			'post_name'   => $tmdb,
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		return 0;
	}
	update_post_meta( (int) $post_id, 'abh_offers_test_fixture', '1' );
	update_post_meta( (int) $post_id, 'cf_tmdb_id', $tmdb );
	wp_cache_delete( 'abh_movie_id_' . $tmdb, 'abh' );
	return (int) $post_id;
}

/** Render the rail for the pool as it currently stands and report on it. */
function abh_offers_test_beyond_report( $tmdb ) {
	abh_beyond_forget( $tmdb );
	$beyond = abh_beyond_for_payload( $tmdb, 'US' );
	$html   = abh_beyond_markup( $beyond );
	$titles = array();
	foreach ( (array) $beyond['blocked'] as $card ) {
		$titles[] = $card['title'];
	}
	$key      = abh_beyond_wtd_key( 'US', 4, $tmdb );
	$timeout  = (int) get_option( '_transient_timeout_' . $key );
	$rail_now = get_transient( $key );
	$pool     = get_transient( abh_beyond_candidate_cache_key( $tmdb ) );
	// Read the opening tag only: the inline script mentions data-pending too.
	$open = array();
	preg_match( '/<div class="abh-beyond"[^>]*>/', $html, $open );
	return array(
		'blocked_count' => count( (array) $beyond['blocked'] ),
		'titles'        => $titles,
		'pending'       => isset( $open[0] ) && strpos( $open[0], 'data-pending' ) !== false,
		'has_ajax'      => isset( $open[0] ) && strpos( $open[0], 'data-ajax=' ) !== false,
		'rail_cached'   => is_array( $rail_now ) ? count( $rail_now ) : -1,
		'rail_ttl'      => $timeout > 0 ? $timeout - time() : -1,
		'has_more'      => abh_beyond_has_more( $tmdb ),
		'pool_size'     => is_array( $pool ) ? count( $pool ) : -1,
		'pool_depth'    => abh_beyond_pool_depth( $tmdb ),
	);
}

/**
 * Seed the candidate pool (and how many TMDB pages it was built from), then
 * report on the rail. Depth defaults to the ceiling so a fixture that means
 * "nothing else to ask for" is not silently widened.
 */
function abh_offers_test_beyond( $tmdb, $candidates, $depth = ABH_BEYOND_POOL_PAGES_MAX ) {
	set_transient( abh_beyond_candidate_cache_key( $tmdb ), $candidates, HOUR_IN_SECONDS );
	set_transient( abh_beyond_pool_depth_key( $tmdb ), (int) $depth, HOUR_IN_SECONDS );
	delete_transient( 'abh_beyond_widen_' . $tmdb );
	return abh_offers_test_beyond_report( $tmdb );
}

if ( $action === 'beyond_rows_only' ) {
	// The body transient expires after 12 hours; the offers rows it wrote do
	// not. A film we can still judge must stay on the rail instead of dropping
	// out -- that is what left live showing three cards where six qualified.
	if ( ! function_exists( 'abh_beyond_for_payload' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cand = abh_offers_test_blocked_candidate( '900672', 'Rows Outlive The Cache', false );
	$out  = abh_offers_test_beyond( $tmdb, array( $cand ) );
	$out['fetch_attempted'] = abh_beyond_fetch_attempted( '900672' );
	$out['has_snapshot']    = abh_beyond_has_snapshot( '900672' );
	abh_offers_test_emit( $out );
	return;
}

if ( $action === 'beyond_short_pending' ) {
	// Three known cards and one name never looked up: the rail is short, and
	// there is still work an after-paint request can do, so it must ask.
	if ( ! function_exists( 'abh_beyond_for_payload' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	abh_offers_test_wipe( '900676' );
	delete_transient( 'abh_tmdb_watch_body_900676' );
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
		array(
			'id'           => 900676,
			'title'        => 'Someone We Never Looked Up',
			'release_date' => '2019-01-01',
			'poster_path'  => '/unknown.jpg',
		),
	);
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands ) );
	return;
}

if ( $action === 'beyond_full_no_pending' ) {
	// Four cards is the whole rail: nothing left to ask for, so no after-paint
	// request and the long cache the rail is meant to have.
	if ( ! function_exists( 'abh_beyond_for_payload' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
		abh_offers_test_blocked_candidate( '900677', 'Known Four', true ),
	);
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands ) );
	return;
}

if ( $action === 'beyond_pool_exhausted' ) {
	// One qualifying film and nothing else left to look up: the rail stays at
	// one card, does not ask again on every view, and is not frozen for two days.
	if ( ! function_exists( 'abh_beyond_for_payload' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array( abh_offers_test_blocked_candidate( '900673', 'Known One', true ) );
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands ) );
	return;
}

if ( $action === 'beyond_depth_room_asks' ) {
	// Three cards, nothing left to look up, but the pool was only built from
	// TMDB page one: a deeper page may still hold a fourth film, so ask.
	if ( ! function_exists( 'abh_beyond_for_payload' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
	);
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands, 2 ) );
	return;
}

if ( $action === 'beyond_depth_cap' ) {
	// Same three cards with the pool as deep as TMDB goes: the film has no more
	// geo-blocked neighbours, so the rail stops asking and stays short-cached.
	if ( ! function_exists( 'abh_beyond_for_payload' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
	);
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands, ABH_BEYOND_POOL_PAGES_MAX ) );
	return;
}

if ( $action === 'beyond_widen_fills' ) {
	// The fourth film lives on the next TMDB page: widening appends it, the rail
	// fills to four, stops asking, and is cached for two days.
	if ( ! function_exists( 'abh_beyond_widen' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
	);
	set_transient( abh_beyond_candidate_cache_key( $tmdb ), $cands, HOUR_IN_SECONDS );
	set_transient( abh_beyond_pool_depth_key( $tmdb ), 1, HOUR_IN_SECONDS );
	delete_transient( 'abh_beyond_widen_' . $tmdb );
	$fourth = abh_offers_test_blocked_candidate( '900677', 'Known Four', true );
	$added  = abh_beyond_widen( $tmdb, array( $fourth ) );
	$out    = abh_offers_test_beyond_report( $tmdb );
	$out['added'] = $added;
	abh_offers_test_emit( $out );
	return;
}

if ( $action === 'beyond_widen_at_cap' ) {
	// Past the page ceiling there is nothing left to pull, and the pool must not
	// grow just because a short rail asked again.
	if ( ! function_exists( 'abh_beyond_widen' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
	);
	set_transient( abh_beyond_candidate_cache_key( $tmdb ), $cands, HOUR_IN_SECONDS );
	set_transient( abh_beyond_pool_depth_key( $tmdb ), ABH_BEYOND_POOL_PAGES_MAX, HOUR_IN_SECONDS );
	delete_transient( 'abh_beyond_widen_' . $tmdb );
	$fourth = abh_offers_test_blocked_candidate( '900677', 'Known Four', true );
	$added  = abh_beyond_widen( $tmdb, array( $fourth ) );
	$out    = abh_offers_test_beyond_report( $tmdb );
	$out['added'] = $added;
	abh_offers_test_emit( $out );
	return;
}

if ( $action === 'beyond_widen_twice' ) {
	// A widen must not hold its lock once the page is in: the after-paint
	// retries that follow a still-short rail have to reach the next page. Live
	// left the lock set for five minutes, so every retry walked the same short
	// pool and the rail stayed at three.
	if ( ! function_exists( 'abh_beyond_widen' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$cands = array(
		abh_offers_test_blocked_candidate( '900673', 'Known One', true ),
		abh_offers_test_blocked_candidate( '900674', 'Known Two', true ),
		abh_offers_test_blocked_candidate( '900675', 'Known Three', true ),
	);
	set_transient( abh_beyond_candidate_cache_key( $tmdb ), $cands, HOUR_IN_SECONDS );
	set_transient( abh_beyond_pool_depth_key( $tmdb ), 1, HOUR_IN_SECONDS );
	delete_transient( 'abh_beyond_widen_' . $tmdb );
	$first  = abh_beyond_widen( $tmdb, array( abh_offers_test_blocked_candidate( '900677', 'Known Four', true ) ) );
	$second = abh_beyond_widen( $tmdb, array( abh_offers_test_blocked_candidate( '900678', 'Known Five', true ) ) );
	$out    = abh_offers_test_beyond_report( $tmdb );
	$out['added_first']  = $first;
	$out['added_second'] = $second;
	$out['lock_held']    = get_transient( 'abh_beyond_widen_' . $tmdb ) !== false;
	abh_offers_test_emit( $out );
	return;
}

if ( $action === 'beyond_rebuild_keeps_reserve' ) {
	// A rebuild re-ranks page one and knows nothing about the pages a widen
	// appended. Dropping them is how a four-card rail fell back to three at the
	// next cron pass, so the reserve is carried behind the fresh ranking.
	if ( ! function_exists( 'abh_beyond_keep_reserve' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	$ranked = array(
		array( 'id' => 900673, 'title' => 'Known One' ),
		array( 'id' => 900674, 'title' => 'Known Two' ),
	);
	$reserve = array(
		array( 'id' => 900674, 'title' => 'Known Two' ),
		array( 'id' => 900677, 'title' => 'Known Four' ),
		array( 'id' => 900678, 'title' => 'Known Five' ),
	);
	$merged = abh_beyond_keep_reserve( $ranked, $reserve );
	abh_offers_test_emit(
		array(
			'ids'    => array_map( static function ( $row ) { return (int) $row['id']; }, $merged ),
			'titles' => array_map( static function ( $row ) { return $row['title']; }, $merged ),
		)
	);
	return;
}

if ( $action === 'beyond_catalog_bias' ) {
	// The live symptom this fixes: the pool leads with films the site already
	// covers, and the discovery titles behind them had never been looked up. A
	// mixed walk filled all four slots with catalog cast and no new film ever
	// surfaced. Discovery titles now take the slots first, whatever the rank
	// order of the pool put in front of them.
	if ( ! function_exists( 'abh_beyond_split_candidates' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	abh_offers_test_catalog_movie( '900681', 'Catalog One' );
	abh_offers_test_catalog_movie( '900682', 'Catalog Two' );
	$cands = array(
		abh_offers_test_blocked_candidate( '900681', 'Catalog One', true ),
		abh_offers_test_blocked_candidate( '900682', 'Catalog Two', true ),
		abh_offers_test_blocked_candidate( '900683', 'Discovery One', true ),
		abh_offers_test_blocked_candidate( '900684', 'Discovery Two', true ),
	);
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands ) );
	return;
}

if ( $action === 'beyond_catalog_backfill' ) {
	// Discovery titles do not always reach four. A catalog film then takes the
	// slot the discovery pool leaves: the geo gate, not the split, decides.
	if ( ! function_exists( 'abh_beyond_split_candidates' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	abh_offers_test_catalog_movie( '900681', 'Catalog One' );
	$cands = array(
		abh_offers_test_blocked_candidate( '900681', 'Catalog One', true ),
		abh_offers_test_blocked_candidate( '900683', 'Discovery One', true ),
	);
	abh_offers_test_emit( abh_offers_test_beyond( $tmdb, $cands ) );
	return;
}

if ( $action === 'beyond_split_order' ) {
	// The split itself: discovery titles first, catalog behind them, rank order
	// kept inside each half. The unlooked-up name is in the discovery half, so
	// the refresh budget reaches it before any catalog film is considered.
	if ( ! function_exists( 'abh_beyond_split_candidates' ) ) {
		abh_offers_test_emit( array( 'error' => 'beyond.php is not loaded' ) );
		return;
	}
	abh_offers_test_catalog_movie( '900681', 'Catalog One' );
	abh_offers_test_wipe( '900686' );
	delete_transient( 'abh_tmdb_watch_body_900686' );
	$cands = array(
		abh_offers_test_blocked_candidate( '900681', 'Catalog One', true ),
		array(
			'id'           => 900686,
			'title'        => 'Never Looked Up',
			'release_date' => '2019-01-01',
			'poster_path'  => '/unknown.jpg',
		),
		abh_offers_test_blocked_candidate( '900683', 'Discovery One', true ),
	);
	$pools = abh_beyond_split_candidates( $cands );
	$ids   = static function ( $pool ) {
		return array_map(
			static function ( $cand ) {
				return (int) $cand['id'];
			},
			$pool
		);
	};
	abh_offers_test_emit(
		array(
			'off'            => $ids( $pools['off'] ),
			'on'             => $ids( $pools['on'] ),
			'catalog_flag'   => abh_beyond_is_catalog_title( '900681' ),
			'discovery_flag' => abh_beyond_is_catalog_title( '900683' ),
		)
	);
	return;
}

if ( $action === 'cleanup' ) {
	abh_offers_test_wipe( $tmdb );
	abh_offers_test_wipe( '900671' );
	foreach ( array( '900672', '900673', '900674', '900675', '900676', '900677', '900681', '900682', '900683', '900684', '900686' ) as $fixture ) {
		abh_offers_test_wipe( $fixture );
		delete_transient( 'abh_tmdb_watch_body_' . $fixture );
	}
	// The catalog fixtures are movie pages; leaving them behind would make the
	// next run read those TMDB ids as catalog titles.
	foreach ( array( '900681', '900682' ) as $fixture ) {
		abh_offers_test_drop_movie( $fixture );
	}
	if ( function_exists( 'abh_beyond_forget' ) ) {
		abh_beyond_forget( $tmdb );
	}
	if ( function_exists( 'wp_unschedule_hook' ) ) {
		wp_unschedule_hook( 'abh_beyond_prefetch' );
	}
	delete_transient( 'abh_beyond_kick_' . $tmdb );
	if ( function_exists( 'abh_beyond_pool_depth_key' ) ) {
		delete_transient( abh_beyond_candidate_cache_key( $tmdb ) );
		delete_transient( abh_beyond_pool_depth_key( $tmdb ) );
	}
	delete_transient( 'abh_beyond_widen_' . $tmdb );
	abh_offers_test_emit( array( 'ok' => true ) );
	return;
}

abh_offers_test_emit( array( 'error' => 'unknown action' ) );
