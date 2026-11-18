<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streaming offers ABH owns. Filled from TMDB watch/providers (JustWatch),
 * one HTTP call per film for every country. Partner rows can overlay later
 * without changing the TV payload shape.
 */
define( 'ABH_OFFERS_DB_VERSION', 1 );
define( 'ABH_OFFERS_DOMESTIC', 'US' );

function abh_offers_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_offers';
}

function abh_offers_table_ready() {
	global $wpdb;
	$table = abh_offers_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return $found === $table;
}

function abh_offers_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_offers_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		tmdb_id varchar(20) NOT NULL,
		country char(2) NOT NULL,
		offer_type varchar(20) NOT NULL,
		provider_id int(10) unsigned NOT NULL,
		provider_name varchar(190) NOT NULL,
		logo_path varchar(190) NOT NULL DEFAULT '',
		justwatch_link text,
		source varchar(20) NOT NULL DEFAULT 'tmdb',
		first_seen datetime NOT NULL,
		last_seen datetime NOT NULL,
		gone tinyint(1) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY film_offer (tmdb_id, country, offer_type, provider_id),
		KEY tmdb_id (tmdb_id),
		KEY country (country),
		KEY last_seen (last_seen)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'abh_offers_db_version', ABH_OFFERS_DB_VERSION, true );
	return abh_offers_table_ready();
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_offers_db_version', 0 ) < ABH_OFFERS_DB_VERSION ) {
			abh_offers_install_table();
		}
	},
	2
);

function abh_offers_country_name( $code ) {
	$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
	if ( strlen( $code ) !== 2 ) {
		return $code;
	}
	$preferred = array(
		'US' => 'United States',
		'GB' => 'United Kingdom',
		'KR' => 'South Korea',
		'TW' => 'Taiwan',
		'HK' => 'Hong Kong',
		'RU' => 'Russia',
		'CZ' => 'Czechia',
		'AE' => 'United Arab Emirates',
		'BO' => 'Bolivia',
		'VE' => 'Venezuela',
		'TZ' => 'Tanzania',
		'MD' => 'Moldova',
		'MK' => 'North Macedonia',
	);
	if ( isset( $preferred[ $code ] ) ) {
		return $preferred[ $code ];
	}
	if ( class_exists( 'Locale' ) ) {
		$name = \Locale::getDisplayRegion( '-' . $code, 'en' );
		if ( is_string( $name ) && $name !== '' && strtoupper( $name ) !== $code ) {
			return $name;
		}
	}
	return $code;
}

function abh_offers_logo_url( $path ) {
	$path = ltrim( (string) $path, '/' );
	if ( $path === '' ) {
		return '';
	}
	if ( strpos( $path, 'http://' ) === 0 || strpos( $path, 'https://' ) === 0 ) {
		return esc_url_raw( $path );
	}
	return 'https://image.tmdb.org/t/p/w92/' . $path;
}

/**
 * Write one TMDB watch/providers map into the offers table.
 *
 * @param array $results Country code => TMDB row.
 * @return int Rows upserted.
 */
function abh_offers_apply_tmdb_body( $tmdb, $results ) {
	global $wpdb;
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! abh_offers_table_ready() || ! is_array( $results ) ) {
		return 0;
	}
	$table = abh_offers_table();
	$now   = current_time( 'mysql' );
	$types = function_exists( 'abh_tmdb_watch_offer_labels' )
		? array_keys( abh_tmdb_watch_offer_labels() )
		: array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
	$wpdb->update(
		$table,
		array( 'gone' => 1 ),
		array(
			'tmdb_id' => $tmdb,
			'source'  => 'tmdb',
		),
		array( '%d' ),
		array( '%s', '%s' )
	);
	$upserted = 0;
	foreach ( $results as $country => $row ) {
		$country = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
		if ( strlen( $country ) !== 2 || ! is_array( $row ) ) {
			continue;
		}
		$link = isset( $row['link'] ) ? esc_url_raw( (string) $row['link'] ) : '';
		foreach ( $types as $type ) {
			if ( empty( $row[ $type ] ) || ! is_array( $row[ $type ] ) ) {
				continue;
			}
			foreach ( $row[ $type ] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$provider_id = isset( $item['provider_id'] ) ? (int) $item['provider_id'] : 0;
				$name        = isset( $item['provider_name'] ) ? sanitize_text_field( $item['provider_name'] ) : '';
				if ( $provider_id < 1 || $name === '' ) {
					continue;
				}
				$logo = isset( $item['logo_path'] ) ? ltrim( (string) $item['logo_path'], '/' ) : '';
				$ok   = $wpdb->query(
					$wpdb->prepare(
						"INSERT INTO {$table} (tmdb_id, country, offer_type, provider_id, provider_name, logo_path, justwatch_link, source, first_seen, last_seen, gone)
						VALUES (%s, %s, %s, %d, %s, %s, %s, %s, %s, %s, 0)
						ON DUPLICATE KEY UPDATE
							provider_name = VALUES(provider_name),
							logo_path = VALUES(logo_path),
							justwatch_link = VALUES(justwatch_link),
							last_seen = VALUES(last_seen),
							gone = 0",
						$tmdb,
						$country,
						$type,
						$provider_id,
						$name,
						$logo,
						$link,
						'tmdb',
						$now,
						$now
					)
				);
				if ( false !== $ok ) {
					$upserted++;
				}
			}
		}
	}
	return $upserted;
}

function abh_offers_forget_cache( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return;
	}
	delete_transient( 'abh_tmdb_watch_body_' . $tmdb );
	delete_transient( 'abh_tmdb_watch_' . $tmdb . '_US' );
}

function abh_offers_refresh( $tmdb, $force = false ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! function_exists( 'abh_tmdb_watch_providers_body' ) ) {
		return false;
	}
	if ( $force ) {
		abh_offers_forget_cache( $tmdb );
	}
	$body = abh_tmdb_watch_providers_body( $tmdb );
	if ( $body === false ) {
		return false;
	}
	abh_offers_apply_tmdb_body( $tmdb, $body );
	return true;
}

function abh_offers_is_stale( $tmdb ) {
	global $wpdb;
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! abh_offers_table_ready() ) {
		return true;
	}
	$seen = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT MAX(last_seen) FROM ' . abh_offers_table() . ' WHERE tmdb_id = %s',
			$tmdb
		)
	);
	if ( ! is_string( $seen ) || $seen === '' ) {
		return true;
	}
	return ( strtotime( $seen . ' UTC' ) ?: strtotime( $seen ) ) < ( time() - 12 * HOUR_IN_SECONDS );
}

function abh_offers_rows( $tmdb ) {
	global $wpdb;
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! abh_offers_table_ready() ) {
		return array();
	}
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT country, offer_type, provider_id, provider_name, logo_path, justwatch_link, gone
			FROM ' . abh_offers_table() . '
			WHERE tmdb_id = %s AND gone = 0 AND source = %s
			ORDER BY country ASC, offer_type ASC, provider_name ASC',
			$tmdb,
			'tmdb'
		),
		ARRAY_A
	);
}

function abh_offers_group_rows( $rows ) {
	$labels = function_exists( 'abh_tmdb_watch_offer_labels' )
		? abh_tmdb_watch_offer_labels()
		: array();
	$by     = array();
	foreach ( (array) $rows as $row ) {
		$country = strtoupper( (string) $row['country'] );
		$type    = (string) $row['offer_type'];
		if ( ! isset( $by[ $country ] ) ) {
			$by[ $country ] = array(
				'country' => $country,
				'name'    => abh_offers_country_name( $country ),
				'link'    => isset( $row['justwatch_link'] ) ? (string) $row['justwatch_link'] : '',
				'groups'  => array(),
			);
		}
		if ( ! isset( $by[ $country ]['groups'][ $type ] ) ) {
			$by[ $country ]['groups'][ $type ] = array(
				'key'       => $type,
				'label'     => isset( $labels[ $type ] ) ? $labels[ $type ] : $type,
				'providers' => array(),
			);
		}
		$by[ $country ]['groups'][ $type ]['providers'][] = array(
			'id'   => (int) $row['provider_id'],
			'name' => (string) $row['provider_name'],
			'short' => function_exists( 'abh_watch_provider_short_name' )
				? abh_watch_provider_short_name( $row['provider_name'] )
				: (string) $row['provider_name'],
			'logo' => abh_offers_logo_url( $row['logo_path'] ),
		);
	}
	foreach ( $by as $code => $block ) {
		$ordered = array();
		foreach ( $labels as $type => $label ) {
			if ( isset( $block['groups'][ $type ] ) ) {
				$ordered[] = $block['groups'][ $type ];
			}
		}
		foreach ( $block['groups'] as $type => $group ) {
			if ( ! isset( $labels[ $type ] ) ) {
				$ordered[] = $group;
			}
		}
		$by[ $code ]['groups'] = $ordered;
	}
	return $by;
}

function abh_offers_normalize_country( $code ) {
	$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
	if ( strlen( $code ) !== 2 || in_array( $code, array( 'XX', 'T1', 'ZZ' ), true ) ) {
		return '';
	}
	return $code;
}

function abh_visitor_country() {
	$filtered = apply_filters( 'abh_visitor_country', null );
	$from_filter = is_string( $filtered ) ? abh_offers_normalize_country( $filtered ) : '';
	if ( $from_filter !== '' ) {
		return $from_filter;
	}
	$headers = array(
		'HTTP_CF_IPCOUNTRY',
		'HTTP_CLOUDFRONT_VIEWER_COUNTRY',
		'HTTP_X_COUNTRY_CODE',
		'GEOIP_COUNTRY_CODE',
	);
	foreach ( $headers as $key ) {
		if ( empty( $_SERVER[ $key ] ) ) {
			continue;
		}
		$code = abh_offers_normalize_country( wp_unslash( $_SERVER[ $key ] ) );
		if ( $code !== '' ) {
			return $code;
		}
	}
	return ABH_OFFERS_DOMESTIC;
}

function abh_offers_payload( $tmdb, $refresh_if_stale = true, $home = '', $include_beyond = true ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing tmdb.', array( 'status' => 400 ) );
	}
	$refreshed = null;
	if ( $refresh_if_stale && abh_offers_is_stale( $tmdb ) ) {
		$refreshed = abh_offers_refresh( $tmdb );
	}
	$home = abh_offers_normalize_country( $home );
	if ( $home === '' ) {
		$home = abh_visitor_country();
	}
	$grouped = abh_offers_group_rows( abh_offers_rows( $tmdb ) );
	foreach ( $grouped as $code => $block ) {
		if ( empty( $block['groups'] ) ) {
			unset( $grouped[ $code ] );
		}
	}
	$home_block = isset( $grouped[ $home ] ) ? $grouped[ $home ] : null;
	$preferred  = array( 'GB', 'FR', 'AU', 'DE', 'CA', 'JP', 'KR', 'IT', 'ES', 'US' );
	$intl       = array();
	foreach ( $preferred as $code ) {
		if ( $code === $home || ! isset( $grouped[ $code ] ) ) {
			continue;
		}
		$intl[] = $grouped[ $code ];
		unset( $grouped[ $code ] );
	}
	unset( $grouped[ $home ] );
	ksort( $grouped );
	foreach ( $grouped as $block ) {
		$intl[] = $block;
	}
	$link = $home_block && ! empty( $home_block['link'] ) ? $home_block['link'] : '';
	if ( $link === '' ) {
		foreach ( $intl as $block ) {
			if ( ! empty( $block['link'] ) ) {
				$link = (string) $block['link'];
				break;
			}
		}
	}
	// "complete" says whether this answer covers every country we track: either
	// the snapshot was fetched just now, or the stored rows are still fresh.
	// A fetch that failed leaves rows missing, so an empty answer only means
	// "listed nowhere" when this is true; otherwise we simply did not look.
	$complete = $refreshed === true || ! abh_offers_is_stale( $tmdb );
	$out      = array(
		'tmdb'            => (int) $tmdb,
		'country'         => $home,
		'attribution'     => 'JustWatch',
		'attribution_url' => $link,
		'complete'        => $complete,
		'home'            => $home_block,
		'domestic'        => $home_block,
		'international'   => $intl,
	);
	if ( $include_beyond ) {
		$out['beyond'] = function_exists( 'abh_beyond_for_payload' )
			? abh_beyond_for_payload( $tmdb, $home )
			: array();
	}
	return $out;
}

function abh_rest_get_offers( $request ) {
	$home    = $request->get_param( 'country' );
	$payload = abh_offers_payload( (string) $request['tmdb'], true, is_string( $home ) ? $home : '' );
	if ( is_wp_error( $payload ) ) {
		return $payload;
	}
	return rest_ensure_response( $payload );
}

add_action(
	'rest_api_init',
	function () {
		if ( ! function_exists( 'abh_rest_namespace' ) ) {
			return;
		}
		register_rest_route(
			abh_rest_namespace(),
			'/movies/(?P<tmdb>[0-9]+)/offers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'abh_rest_get_offers',
				'permission_callback' => 'abh_rest_public_permission',
				'args'                => array(
					'tmdb'    => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'country' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'abh_offers_normalize_country',
					),
				),
			)
		);
	}
);

function abh_offers_refresh_due_ids( $limit = 40 ) {
	$limit = max( 1, min( 80, (int) $limit ) );
	$query = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => $limit * 3,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$out = array();
	foreach ( $query->posts as $post_id ) {
		$tmdb = '';
		if ( function_exists( 'abh_tmdb_id_from_movie' ) ) {
			$tmdb = (string) abh_tmdb_id_from_movie( $post_id );
		} elseif ( preg_match( '/^[0-9]+$/', (string) get_post_field( 'post_name', $post_id ) ) ) {
			$tmdb = (string) get_post_field( 'post_name', $post_id );
		}
		if ( $tmdb === '' || ! abh_offers_is_stale( $tmdb ) ) {
			continue;
		}
		$out[] = $tmdb;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

function abh_offers_cron() {
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return;
	}
	foreach ( abh_offers_refresh_due_ids( 40 ) as $tmdb ) {
		abh_offers_refresh( $tmdb );
	}
}

add_action( 'abh_offers_cron', 'abh_offers_cron' );
add_action(
	'abh_offers_refresh_one',
	function ( $tmdb ) {
		abh_offers_refresh( (string) $tmdb );
	}
);

add_action(
	'init',
	function () {
		if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
			wp_clear_scheduled_hook( 'abh_offers_cron' );
			return;
		}
		if ( ! wp_next_scheduled( 'abh_offers_cron' ) ) {
			wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', 'abh_offers_cron' );
		}
	}
);
