<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Catalogs JustWatch / TMDB watch/providers do not cover.
 *
 * TMDB rows stay in wp_abh_offers and keep their JustWatch attribution.
 * These listings live in a separate table so a TMDB refresh cannot mark
 * them gone or mix them into the home/international JW blocks.
 */
define( 'ABH_BEYOND_DB_VERSION', 1 );
define( 'ABH_BEYOND_SEED_VERSION', 3 );

function abh_beyond_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_beyond_offers';
}

function abh_beyond_table_ready() {
	global $wpdb;
	$table = abh_beyond_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return $found === $table;
}

function abh_beyond_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_beyond_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		tmdb_id varchar(20) NOT NULL,
		country char(2) NOT NULL,
		offer_type varchar(20) NOT NULL,
		provider_slug varchar(80) NOT NULL,
		provider_name varchar(190) NOT NULL,
		logo_path varchar(190) NOT NULL DEFAULT '',
		watch_url text,
		gone tinyint(1) NOT NULL DEFAULT 0,
		first_seen datetime NOT NULL,
		last_seen datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY film_beyond (tmdb_id, country, offer_type, provider_slug),
		KEY tmdb_id (tmdb_id),
		KEY country (country)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'abh_beyond_db_version', ABH_BEYOND_DB_VERSION, true );
	return abh_beyond_table_ready();
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_beyond_db_version', 0 ) < ABH_BEYOND_DB_VERSION ) {
			abh_beyond_install_table();
		}
		if ( (int) get_option( 'abh_beyond_seed_version', 0 ) < ABH_BEYOND_SEED_VERSION ) {
			abh_beyond_prune_unknown_providers();
			abh_beyond_apply_seed();
			delete_option( 'abh_beyond_infer_done' );
			delete_option( 'abh_beyond_infer_offset' );
			abh_beyond_flush_more_like_cache();
			update_option( 'abh_beyond_seed_version', ABH_BEYOND_SEED_VERSION, true );
		}
		abh_beyond_infer_catalog_step( 40 );
	},
	3
);

add_action( 'abh_offers_cron', 'abh_beyond_infer_catalog_step' );

/**
 * Services we track because JustWatch does not. Search URLs are title
 * lookups, not scraped catalog dumps.
 *
 * @return array<string, array>
 */
function abh_beyond_providers() {
	return array(
		'showmax'          => array(
			'name'    => 'Showmax',
			'regions' => array( 'ZA', 'NG', 'KE' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.showmax.com/search?q={query}',
			'why'     => 'African SVOD; not in TMDB watch/providers',
		),
		'youku'            => array(
			'name'    => 'Youku',
			'regions' => array( 'CN' ),
			'type'    => 'flatrate',
			'search'  => 'https://so.youku.com/search_video/q_{query}',
			'why'     => 'Chinese major; JW has iQIYI/WeTV only',
		),
		'mango-tv'         => array(
			'name'    => 'Mango TV',
			'regions' => array( 'CN' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.mgtv.com/s/{query}',
			'why'     => 'Chinese major',
		),
		'bilibili'         => array(
			'name'    => 'Bilibili',
			'regions' => array( 'CN' ),
			'type'    => 'flatrate',
			'search'  => 'https://search.bilibili.com/all?keyword={query}',
			'why'     => 'Chinese catalog',
		),
		'abema'            => array(
			'name'    => 'Abema',
			'regions' => array( 'JP' ),
			'type'    => 'ads',
			'search'  => 'https://abema.tv/search?q={query}',
			'why'     => 'Japanese local',
		),
		'tver'             => array(
			'name'    => 'TVer',
			'regions' => array( 'JP' ),
			'type'    => 'ads',
			'search'  => 'https://tver.jp/search/{query}',
			'why'     => 'Japanese catch-up',
		),
		'telasa'           => array(
			'name'    => 'Telasa',
			'regions' => array( 'JP' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.telasa.jp/search?q={query}',
			'why'     => 'Japanese SVOD',
		),
		'dmm-tv'           => array(
			'name'    => 'DMM TV',
			'regions' => array( 'JP' ),
			'type'    => 'flatrate',
			'search'  => 'https://tv.dmm.com/vod/list/?keyword={query}',
			'why'     => 'Japanese SVOD',
		),
		'gagaoolala'       => array(
			'name'    => 'GagaOOLala',
			'regions' => array( 'TW', 'HK', 'SG' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.gagaoolala.com/en/search?q={query}',
			'why'     => 'Taiwan LGBTQ / indie',
		),
		'vmx'              => array(
			'name'    => 'VMX',
			'regions' => array( 'PH' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.vmx.ph/search?q={query}',
			'why'     => 'Philippine Viva films',
		),
		'watch-it'         => array(
			'name'    => 'WATCH IT',
			'regions' => array( 'EG', 'SA', 'AE' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.watchit.com/search?q={query}',
			'why'     => 'MENA catalog',
		),
		'dropout'          => array(
			'name'    => 'Dropout',
			'regions' => array( 'US', 'CA', 'GB', 'AU' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.dropout.tv/search?q={query}',
			'why'     => 'Creator SVOD',
		),
		'nebula'           => array(
			'name'    => 'Nebula',
			'regions' => array( 'US', 'CA', 'GB', 'DE' ),
			'type'    => 'flatrate',
			'search'  => 'https://nebula.tv/search?q={query}',
			'why'     => 'Creator SVOD',
		),
		'filmrise'         => array(
			'name'    => 'FilmRise',
			'regions' => array( 'US', 'CA', 'GB' ),
			'type'    => 'ads',
			'search'  => 'https://filmrise.com/?s={query}',
			'why'     => 'FAST / AVOD indie',
		),
		'samsung-tv-plus'  => array(
			'name'    => 'Samsung TV Plus',
			'regions' => array( 'US', 'GB', 'DE' ),
			'type'    => 'ads',
			'search'  => 'https://www.samsung.com/us/tvs/tv-plus/',
			'why'     => 'FAST; not on TMDB',
		),
		'lg-channels'      => array(
			'name'    => 'LG Channels',
			'regions' => array( 'US', 'GB' ),
			'type'    => 'ads',
			'search'  => 'https://www.lg.com/us/lg-channels',
			'why'     => 'FAST; not on TMDB',
		),
		'clarovideo'       => array(
			'name'    => 'Clarovideo',
			'regions' => array( 'MX', 'BR', 'AR', 'CL' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.clarovideo.com/search?q={query}',
			'why'     => 'Latin America SVOD',
		),
		'bet-plus'         => array(
			'name'    => 'BET+',
			'regions' => array( 'US' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.bet.plus/search?q={query}',
			'why'     => 'US cable-app catalog',
		),
		'hallmark-movies'  => array(
			'name'    => 'Hallmark Movies Now',
			'regions' => array( 'US', 'CA' ),
			'type'    => 'flatrate',
			'search'  => 'https://www.hallmarkmoviesnow.com/search?q={query}',
			'why'     => 'US cable-app catalog',
		),
		'darkmatter'       => array(
			'name'    => 'Darkmatter TV',
			'regions' => array( 'US' ),
			'type'    => 'ads',
			'search'  => 'https://www.darkmattertv.com/',
			'why'     => 'US genre FAST',
		),
	);
}

function abh_beyond_provider( $slug ) {
	$all = abh_beyond_providers();
	return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
}

function abh_beyond_provider_id( $slug ) {
	$id = (int) sprintf( '%u', crc32( (string) $slug ) ) % 1000000;
	return 900000 + $id;
}

/**
 * Link health, slug => array{ ok:bool, code:int, time:int }. A service is only
 * hidden once a check has explicitly marked it down; an unchecked service is
 * treated as reachable so nothing disappears before the first probe.
 */
function abh_beyond_health() {
	$health = get_option( 'abh_beyond_health', array() );
	return is_array( $health ) ? $health : array();
}

function abh_beyond_provider_down( $slug ) {
	$slug   = sanitize_key( (string) $slug );
	$health = abh_beyond_health();
	return isset( $health[ $slug ]['ok'] ) && $health[ $slug ]['ok'] === false;
}

function abh_beyond_name_slug_map() {
	static $map = null;
	if ( $map === null ) {
		$map = array();
		foreach ( abh_beyond_providers() as $slug => $row ) {
			$map[ (string) $row['name'] ] = $slug;
		}
	}
	return $map;
}

/**
 * Drop offers whose service a health check has marked down. $offers is a
 * name => url map (what the card builders carry).
 */
function abh_beyond_filter_offers( $offers ) {
	if ( ! is_array( $offers ) || ! $offers ) {
		return array();
	}
	$map = abh_beyond_name_slug_map();
	$out = array();
	foreach ( $offers as $name => $url ) {
		$slug = isset( $map[ $name ] ) ? $map[ $name ] : '';
		if ( $slug !== '' && abh_beyond_provider_down( $slug ) ) {
			continue;
		}
		$out[ $name ] = $url;
	}
	return $out;
}

/**
 * Probe one URL. Down is any transport error or an HTTP status at or above
 * 400 (403/451 Access Denied, 404, 5xx). A browser-like UA cuts false blocks.
 *
 * @return array{ok:bool, code:int}
 */
function abh_beyond_check_url( $url ) {
	$url = esc_url_raw( (string) $url );
	if ( $url === '' ) {
		return array(
			'ok'   => false,
			'code' => 0,
		);
	}
	$args = array(
		'timeout'     => 7,
		'redirection' => 3,
		'sslverify'   => true,
		'user-agent'  => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
		'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml' ),
	);
	$res = wp_remote_get( $url, $args );
	if ( is_wp_error( $res ) ) {
		return array(
			'ok'   => false,
			'code' => 0,
		);
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	return array(
		'ok'   => $code > 0 && $code < 400,
		'code' => $code,
	);
}

/**
 * Check each service's home page and store the result. ~20 light requests,
 * so it belongs on cron, not a page load.
 */
function abh_beyond_check_all() {
	$health = abh_beyond_health();
	foreach ( abh_beyond_providers() as $slug => $row ) {
		$search = isset( $row['search'] ) ? (string) $row['search'] : '';
		$scheme = wp_parse_url( $search, PHP_URL_SCHEME );
		$host   = wp_parse_url( $search, PHP_URL_HOST );
		$base   = ( $scheme && $host ) ? $scheme . '://' . $host . '/' : $search;
		$probe  = abh_beyond_check_url( $base );
		$health[ $slug ] = array(
			'ok'   => (bool) $probe['ok'],
			'code' => (int) $probe['code'],
			'time' => time(),
		);
	}
	update_option( 'abh_beyond_health', $health, false );
	update_option( 'abh_beyond_health_time', time(), false );
	// A check can flip which services show, so the recommendation caches must go.
	abh_beyond_flush_more_like_cache();
	return $health;
}

/**
 * Clear every cached recommendation row. Transients only, so a direct DELETE
 * on the options table by key prefix is the whole job.
 */
function abh_beyond_flush_more_like_cache() {
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_abh\\_beyond\\_mlt\\_%' OR option_name LIKE '\\_transient\\_timeout\\_abh\\_beyond\\_mlt\\_%'"
	);
}

add_action( 'abh_beyond_health_cron', 'abh_beyond_check_all' );
add_action( 'abh_offers_cron', 'abh_beyond_check_all' );

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'abh_beyond_health_cron' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'abh_beyond_health_cron' );
		}
	},
	4
);

function abh_beyond_blurb() {
	$names = array();
	foreach ( abh_beyond_providers() as $row ) {
		$names[] = $row['name'];
	}
	$lead = array_slice( $names, 0, 8 );
	return 'JustWatch does not list every catalog. ABH tracks ' . implode( ', ', $lead ) . ', and others.';
}

function abh_beyond_search_url( $slug, $title = '', $year = '' ) {
	$provider = abh_beyond_provider( $slug );
	if ( ! $provider || empty( $provider['search'] ) ) {
		return '';
	}
	$title = trim( wp_strip_all_tags( (string) $title ) );
	$year  = preg_replace( '/[^0-9]/', '', (string) $year );
	if ( strlen( $year ) !== 4 ) {
		$year = '';
	}
	$query = $title;
	if ( $title !== '' && $year !== '' ) {
		$query = $title . ' ' . $year;
	}
	return str_replace(
		array( '{query}', '{title}', '{year}' ),
		array( rawurlencode( $query ), rawurlencode( $title ), rawurlencode( $year ) ),
		(string) $provider['search']
	);
}

function abh_beyond_wipe( $tmdb ) {
	global $wpdb;
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! abh_beyond_table_ready() ) {
		return;
	}
	$wpdb->delete( abh_beyond_table(), array( 'tmdb_id' => $tmdb ), array( '%s' ) );
	abh_beyond_forget_more_like( $tmdb );
}

function abh_beyond_upsert( $tmdb, $country, $slug, $type = '', $watch_url = '', $title = '', $year = '' ) {
	global $wpdb;
	$tmdb     = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$country  = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $country ) : strtoupper( (string) $country );
	$slug     = sanitize_key( (string) $slug );
	$provider = abh_beyond_provider( $slug );
	if ( $tmdb === '' || (int) $tmdb < 1 || $country === '' || ! $provider ) {
		return false;
	}
	if ( ! abh_beyond_table_ready() ) {
		abh_beyond_install_table();
	}
	$type = sanitize_key( (string) $type );
	if ( $type === '' ) {
		$type = isset( $provider['type'] ) ? (string) $provider['type'] : 'flatrate';
	}
	$url = esc_url_raw( (string) $watch_url );
	if ( $url === '' ) {
		$url = esc_url_raw( abh_beyond_search_url( $slug, $title, $year ) );
	}
	$now = current_time( 'mysql' );
	abh_beyond_forget_more_like( $tmdb );
	$ok  = $wpdb->query(
		$wpdb->prepare(
			'INSERT INTO ' . abh_beyond_table() . ' (tmdb_id, country, offer_type, provider_slug, provider_name, logo_path, watch_url, gone, first_seen, last_seen)
			VALUES (%s, %s, %s, %s, %s, %s, %s, 0, %s, %s)
			ON DUPLICATE KEY UPDATE
				provider_name = VALUES(provider_name),
				watch_url = VALUES(watch_url),
				last_seen = VALUES(last_seen),
				gone = 0',
			$tmdb,
			$country,
			$type,
			$slug,
			$provider['name'],
			'',
			$url,
			$now,
			$now
		)
	);
	return false !== $ok;
}

function abh_beyond_rows( $tmdb ) {
	global $wpdb;
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! abh_beyond_table_ready() ) {
		return array();
	}
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT country, offer_type, provider_slug, provider_name, logo_path, watch_url
			FROM ' . abh_beyond_table() . '
			WHERE tmdb_id = %s AND gone = 0
			ORDER BY country ASC, offer_type ASC, provider_name ASC',
			$tmdb
		),
		ARRAY_A
	);
}

function abh_beyond_group_rows( $rows ) {
	$labels = function_exists( 'abh_tmdb_watch_offer_labels' )
		? abh_tmdb_watch_offer_labels()
		: array();
	$by     = array();
	foreach ( (array) $rows as $row ) {
		$country = strtoupper( (string) $row['country'] );
		$type    = (string) $row['offer_type'];
		$slug    = (string) $row['provider_slug'];
		if ( ! isset( $by[ $country ] ) ) {
			$by[ $country ] = array(
				'country' => $country,
				'name'    => function_exists( 'abh_offers_country_name' ) ? abh_offers_country_name( $country ) : $country,
				'link'    => '',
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
		$logo = function_exists( 'abh_offers_logo_url' ) ? abh_offers_logo_url( $row['logo_path'] ) : '';
		$by[ $country ]['groups'][ $type ]['providers'][] = array(
			'id'    => abh_beyond_provider_id( $slug ),
			'slug'  => $slug,
			'name'  => (string) $row['provider_name'],
			'short' => (string) $row['provider_name'],
			'logo'  => $logo,
			'url'   => isset( $row['watch_url'] ) ? (string) $row['watch_url'] : '',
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

function abh_beyond_catalog_payload() {
	$out = array();
	foreach ( abh_beyond_providers() as $slug => $row ) {
		$out[] = array(
			'slug'    => $slug,
			'name'    => $row['name'],
			'regions' => $row['regions'],
			'why'     => $row['why'],
		);
	}
	return $out;
}

/**
 * Every Beyond listing, as tmdb_id => array of { name, url } offers. The URL
 * is the service's title-search (stored at upsert); these catalogs have no
 * per-title deep link, so a search is the closest we can send a reader.
 */
function abh_beyond_hit_services() {
	global $wpdb;
	if ( ! abh_beyond_table_ready() ) {
		return array();
	}
	$rows = $wpdb->get_results(
		'SELECT tmdb_id, provider_name, watch_url FROM ' . abh_beyond_table() . ' WHERE gone = 0 ORDER BY provider_name ASC',
		ARRAY_A
	);
	$map = array();
	foreach ( (array) $rows as $row ) {
		$tid  = (string) $row['tmdb_id'];
		$name = (string) $row['provider_name'];
		if ( $tid === '' || $name === '' ) {
			continue;
		}
		if ( ! isset( $map[ $tid ] ) ) {
			$map[ $tid ] = array();
		}
		// Keyed by name so the same service in two countries collapses to one
		// offer; the first non-empty URL wins.
		if ( ! isset( $map[ $tid ][ $name ] ) || $map[ $tid ][ $name ] === '' ) {
			$map[ $tid ][ $name ] = isset( $row['watch_url'] ) ? (string) $row['watch_url'] : '';
		}
	}
	return $map;
}

/**
 * @param array $offers name => url for this film's Beyond listings.
 */
function abh_beyond_similar_card( $movie_id, $offers ) {
	$movie_id = (int) $movie_id;
	$tmdb     = function_exists( 'abh_tmdb_id_from_movie' ) ? (int) abh_tmdb_id_from_movie( $movie_id ) : 0;
	if ( $movie_id < 1 || $tmdb < 1 ) {
		return null;
	}
	$label = function_exists( 'abh_claude_movie_label_parts' )
		? abh_claude_movie_label_parts( $movie_id )
		: array(
			'title' => get_the_title( $movie_id ),
			'year'  => '',
		);
	$path    = (string) get_post_meta( $movie_id, 'cf_poster_path', true );
	$offers  = abh_beyond_filter_offers( (array) $offers );
	$list    = array();
	$names   = array();
	foreach ( (array) $offers as $name => $url ) {
		$name = (string) $name;
		if ( $name === '' ) {
			continue;
		}
		$list[]  = array(
			'name' => $name,
			'url'  => (string) $url,
		);
		$names[] = $name;
	}
	return array(
		'tmdb'        => $tmdb,
		'title'       => $label['title'] !== '' ? (string) $label['title'] : get_the_title( $movie_id ),
		'year'        => (string) $label['year'],
		'poster_path' => $path,
		'poster'      => function_exists( 'abh_movie_catalog_poster_url' ) ? (string) abh_movie_catalog_poster_url( $movie_id ) : '',
		'permalink'   => (string) get_permalink( $movie_id ),
		'services'    => $names,
		'offers'      => $list,
		'current'     => false,
	);
}

function abh_beyond_more_like_cache_key( $tmdb ) {
	return 'abh_beyond_mlt_v7_' . $tmdb;
}

/**
 * TMDB's own similar/recommended films for a title, so the rail is not bound
 * to the ABH catalog. Dedup by id; cached. Empty without a TMDB key.
 *
 * @return array[] Raw TMDB result rows.
 */
function abh_beyond_tmdb_candidates( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' || ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return array();
	}
	$cache_key = 'abh_beyond_tmdbsim_' . $tmdb;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$items = array();
	$seen  = array();
	foreach ( array( 'recommendations', 'similar' ) as $path ) {
		$url = add_query_arg(
			array( 'api_key' => abh_tmdb_api_key() ),
			"https://api.themoviedb.org/3/movie/{$tmdb}/{$path}"
		);
		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $res ) || (int) wp_remote_retrieve_response_code( $res ) !== 200 ) {
			continue;
		}
		$body    = json_decode( wp_remote_retrieve_body( $res ), true );
		$results = ( isset( $body['results'] ) && is_array( $body['results'] ) ) ? $body['results'] : array();
		foreach ( $results as $row ) {
			$id = isset( $row['id'] ) ? (int) $row['id'] : 0;
			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}
			// Never recommend adult titles: TMDB flags them, and similar/
			// recommendations can carry them through even with include_adult off.
			if ( ! empty( $row['adult'] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$items[]     = $row;
		}
	}
	set_transient( $cache_key, $items, 12 * HOUR_IN_SECONDS );
	return $items;
}

/**
 * Which obscure services a title is likely on, from TMDB metadata alone:
 * original language, genre ids, release year. A heuristic, not a feed.
 *
 * @return array<string,string> slug => country.
 */
function abh_beyond_infer_slugs_from_meta( $lang, $genre_ids, $year ) {
	$lang  = strtolower( (string) $lang );
	$genres = array_map( 'intval', (array) $genre_ids );
	$has    = static function ( $id ) use ( $genres ) {
		return in_array( (int) $id, $genres, true );
	};
	$out = array();
	if ( $lang === 'ja' ) {
		$out['abema'] = 'JP';
	}
	if ( $lang === 'zh' || $lang === 'cn' ) {
		$out['youku'] = 'CN';
	}
	if ( $lang === 'es' ) {
		$out['clarovideo'] = 'MX';
	}
	if ( $lang === 'pt' ) {
		$out['clarovideo'] = 'BR';
	}
	if ( $has( 99 ) ) { // Documentary: FilmRise carries a large AVOD doc catalog.
		$out['filmrise'] = 'US';
	}
	if ( $has( 27 ) ) { // Horror.
		$out['darkmatter'] = 'US';
	}
	if ( (int) $year > 0 && (int) $year <= 1979 ) {
		$out['filmrise'] = 'US';
	}
	return $out;
}

/**
 * name => search-url for a bare title (no post needed), from slug => country.
 */
function abh_beyond_offers_for_title( $slugs, $title, $year ) {
	$offers = array();
	foreach ( (array) $slugs as $slug => $country ) {
		if ( abh_beyond_provider_down( $slug ) ) {
			continue;
		}
		$provider = abh_beyond_provider( $slug );
		if ( ! $provider ) {
			continue;
		}
		$offers[ $provider['name'] ] = abh_beyond_search_url( $slug, $title, $year );
	}
	return $offers;
}

/**
 * A recommendation card from a raw TMDB row. Carries an ABH permalink only
 * when the title happens to have a page; the service links work regardless.
 *
 * @param array $offers name => url.
 */
function abh_beyond_tmdb_card( $cand, $offers ) {
	$cid = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
	if ( $cid < 1 ) {
		return null;
	}
	if ( ! empty( $cand['adult'] ) ) {
		return null;
	}
	$title = isset( $cand['title'] ) && $cand['title'] !== '' ? (string) $cand['title'] : ( isset( $cand['name'] ) ? (string) $cand['name'] : '' );
	if ( $title === '' ) {
		return null;
	}
	$year      = isset( $cand['release_date'] ) ? substr( (string) $cand['release_date'], 0, 4 ) : '';
	$path      = isset( $cand['poster_path'] ) ? (string) $cand['poster_path'] : '';
	$poster    = ( $path !== '' && function_exists( 'abh_tmdb_image_url' ) ) ? abh_tmdb_image_url( $path, 'w500' ) : '';
	$movie_id  = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $cid ) : 0;
	$list      = array();
	$names     = array();
	foreach ( (array) $offers as $name => $url ) {
		$name = (string) $name;
		if ( $name === '' || (string) $url === '' ) {
			continue;
		}
		$list[]  = array(
			'name' => $name,
			'url'  => (string) $url,
		);
		$names[] = $name;
	}
	if ( ! $list ) {
		return null;
	}
	return array(
		'tmdb'        => $cid,
		'title'       => $title,
		'year'        => (string) $year,
		'poster_path' => $path,
		'poster'      => (string) $poster,
		'permalink'   => $movie_id > 0 ? (string) get_permalink( $movie_id ) : '',
		'services'    => $names,
		'offers'      => $list,
		'current'     => false,
	);
}

/**
 * ABH-catalog neighbours on obscure services, as a fallback when TMDB's
 * similar list yields too few. Fingerprint ranking, Beyond-listed pool only.
 *
 * @param array $exclude tmdb id (int) => true to skip.
 */
function abh_beyond_catalog_cards( $tmdb, $movie_id, $limit, $exclude = array() ) {
	$out = array();
	if ( $movie_id < 1 || ! function_exists( 'abh_movie_related_fingerprint' ) || ! function_exists( 'abh_movie_related_rank_fingerprints' ) ) {
		return $out;
	}
	$hits = abh_beyond_hit_services();
	unset( $hits[ (string) $tmdb ] );
	$source     = abh_movie_related_fingerprint( $movie_id );
	$prints     = array();
	$offers_for = array();
	foreach ( $hits as $other_tmdb => $offers ) {
		if ( empty( $offers ) ) {
			continue;
		}
		$id = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $other_tmdb ) : 0;
		if ( $id < 1 || $id === $movie_id ) {
			continue;
		}
		$prints[ $id ]     = abh_movie_related_fingerprint( $id );
		$offers_for[ $id ] = $offers;
	}
	if ( ! $prints ) {
		return $out;
	}
	update_meta_cache( 'post', array_keys( $prints ) );
	$rank = abh_movie_related_rank_fingerprints( $source, $prints );
	foreach ( array( 'related', 'near' ) as $tier ) {
		foreach ( $rank[ $tier ] as $id ) {
			$card = abh_beyond_similar_card( $id, $offers_for[ $id ] );
			if ( ! $card || empty( $card['services'] ) || isset( $exclude[ (int) $card['tmdb'] ] ) ) {
				continue;
			}
			$exclude[ (int) $card['tmdb'] ] = true;
			$out[] = $card;
			if ( count( $out ) >= $limit ) {
				return $out;
			}
		}
	}
	return $out;
}

function abh_beyond_forget_more_like( $tmdb ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return;
	}
	delete_transient( 'abh_beyond_mlt_' . $tmdb );
	delete_transient( abh_beyond_more_like_cache_key( $tmdb ) );
}

/**
 * Films similar to this one that are on catalogs JustWatch skips.
 *
 * The pool is TMDB's own similar/recommended list — not the ABH catalog — so
 * the rail is real discovery, not a reshuffle of our writeups. Each candidate
 * is kept only when its TMDB metadata marks it for an obscure service, and the
 * card links that service's title search. The ABH catalog is a fallback that
 * fills remaining slots. The current title leads when it qualifies too.
 */
function abh_beyond_more_like( $tmdb, $limit = 8 ) {
	$tmdb  = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	$limit = max( 1, min( 12, (int) $limit ) );
	if ( $tmdb === '' ) {
		return array();
	}
	$cache_key = abh_beyond_more_like_cache_key( $tmdb );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$out      = array();
	$seen     = array( (int) $tmdb => true );
	$movie_id = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $tmdb ) : 0;

	// The current film leads when it is on an obscure service: either a stored
	// Beyond row, or an inference from its own metadata. This holds whether or
	// not the film has an ABH writeup -- a seeded listing must still surface, so
	// the no-post path builds the lead card straight from TMDB metadata.
	$hits = abh_beyond_hit_services();
	$mine = ( ! empty( $hits[ $tmdb ] ) ) ? $hits[ $tmdb ] : array();
	if ( $movie_id > 0 ) {
		$pairs = abh_beyond_infer_pairs( $movie_id );
		if ( $pairs ) {
			$title = get_the_title( $movie_id );
			$year  = (string) get_post_meta( $movie_id, 'cf_release_year', true );
			foreach ( abh_beyond_offers_for_title( $pairs, $title, $year ) as $name => $url ) {
				if ( ! isset( $mine[ $name ] ) || $mine[ $name ] === '' ) {
					$mine[ $name ] = $url;
				}
			}
		}
		if ( $mine ) {
			$here = abh_beyond_similar_card( $movie_id, $mine );
			if ( $here && ! empty( $here['services'] ) ) {
				$here['current'] = true;
				$out[]           = $here;
			}
		}
	} elseif ( $mine && function_exists( 'abh_tmdb_movie_payload' ) ) {
		$cand = abh_tmdb_movie_payload( (int) $tmdb );
		if ( is_array( $cand ) ) {
			$here = abh_beyond_tmdb_card( $cand, abh_beyond_filter_offers( $mine ) );
			if ( $here && ! empty( $here['services'] ) ) {
				$here['current'] = true;
				$out[]           = $here;
			}
		}
	}

	// TMDB's similar films, filtered to those our heuristic puts on an obscure
	// service. This is what takes the rail past "only our catalog".
	foreach ( abh_beyond_tmdb_candidates( $tmdb ) as $cand ) {
		if ( count( $out ) >= $limit ) {
			break;
		}
		$cid = isset( $cand['id'] ) ? (int) $cand['id'] : 0;
		if ( $cid < 1 || isset( $seen[ $cid ] ) ) {
			continue;
		}
		$slugs = abh_beyond_infer_slugs_from_meta(
			isset( $cand['original_language'] ) ? $cand['original_language'] : '',
			isset( $cand['genre_ids'] ) ? $cand['genre_ids'] : array(),
			isset( $cand['release_date'] ) ? (int) substr( (string) $cand['release_date'], 0, 4 ) : 0
		);
		if ( ! $slugs ) {
			continue;
		}
		$offers = abh_beyond_offers_for_title( $slugs, isset( $cand['title'] ) ? $cand['title'] : '', isset( $cand['release_date'] ) ? substr( (string) $cand['release_date'], 0, 4 ) : '' );
		$card   = abh_beyond_tmdb_card( $cand, $offers );
		if ( ! $card ) {
			continue;
		}
		$seen[ $cid ] = true;
		$out[]        = $card;
	}

	// Fallback: ABH-catalog neighbours, only if TMDB gave us too few.
	if ( count( $out ) < $limit && $movie_id > 0 ) {
		foreach ( abh_beyond_catalog_cards( $tmdb, $movie_id, $limit - count( $out ), $seen ) as $card ) {
			$cid = (int) $card['tmdb'];
			if ( isset( $seen[ $cid ] ) ) {
				continue;
			}
			$seen[ $cid ] = true;
			$out[]        = $card;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
	}

	set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );
	return $out;
}

/**
 * Editorial starter listings for catalogs JustWatch skips.
 * TMDB ids only — title search URLs are filled at upsert. Not a scrape.
 *
 * @return array<int, array{tmdb:string,slug:string,country:string}>
 */
function abh_beyond_seed_rows() {
	$out = array();
	$add = static function ( $slug, $country, $ids ) use ( &$out ) {
		foreach ( (array) $ids as $id ) {
			$id = preg_replace( '/[^0-9]/', '', (string) $id );
			if ( $id === '' ) {
				continue;
			}
			$out[] = array(
				'tmdb'    => $id,
				'slug'    => $slug,
				'country' => $country,
			);
		}
	};
	$add( 'filmrise', 'US', array( 457, 1538, 1537, 10331, 16280, 16281, 3082, 961, 901, 10350, 28622, 16306, 1398, 185, 146, 490, 798, 346, 11878, 429, 311, 78, 62, 679, 680, 769, 240, 238, 389, 510, 11216, 637, 843, 25547, 25538, 129, 12477, 372058, 496243, 980, 43148 ) );
	$add( 'darkmatter', 'US', array( 19204, 15365, 10331, 16280, 28622, 457 ) );
	$add( 'bet-plus', 'US', array( 925, 19255, 10331, 14281 ) );
	$add( 'showmax', 'ZA', array( 13920, 17654, 14537, 9033, 58441, 43148, 15765 ) );
	$add( 'youku', 'CN', array( 157827, 44664, 504001, 843, 25547, 25538, 28 ) );
	$add( 'gagaoolala', 'TW', array( 10696, 149, 28, 843, 25547 ) );
	$add( 'clarovideo', 'MX', array( 1538, 1537, 980, 11216, 637 ) );
	$add( 'abema', 'JP', array( 129, 12477, 372058, 346, 11878 ) );
	return $out;
}

function abh_beyond_movie_country_codes( $movie_id ) {
	$codes = array();
	if ( function_exists( 'abh_movie_related_country_set' ) ) {
		foreach ( array_keys( abh_movie_related_country_set( $movie_id ) ) as $key ) {
			$key = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $key ) );
			if ( strlen( $key ) === 2 ) {
				$codes[] = $key;
			}
		}
	}
	return array_values( array_unique( $codes ) );
}

function abh_beyond_infer_pairs( $movie_id ) {
	$codes  = abh_beyond_movie_country_codes( $movie_id );
	$genres = strtolower( (string) get_post_meta( $movie_id, 'cf_genres', true ) );
	$year   = (int) get_post_meta( $movie_id, 'cf_release_year', true );
	$has    = static function ( $want ) use ( $codes ) {
		foreach ( (array) $want as $code ) {
			if ( in_array( $code, $codes, true ) ) {
				return $code;
			}
		}
		return '';
	};
	$pairs = array();
	if ( $has( array( 'CN', 'HK' ) ) ) {
		$pairs['youku'] = $has( array( 'CN' ) ) ? 'CN' : 'HK';
	}
	if ( $has( array( 'JP' ) ) ) {
		$pairs['abema'] = 'JP';
	}
	if ( $has( array( 'ZA', 'NG', 'KE', 'GH', 'TZ' ) ) ) {
		$pairs['showmax'] = $has( array( 'ZA' ) ) ? 'ZA' : $has( array( 'NG', 'KE', 'GH', 'TZ' ) );
	}
	if ( $has( array( 'TW' ) ) ) {
		$pairs['gagaoolala'] = 'TW';
	}
	if ( $has( array( 'MX', 'AR', 'CL', 'CO', 'PE', 'BR' ) ) ) {
		$pairs['clarovideo'] = $has( array( 'MX', 'BR', 'AR', 'CL', 'CO', 'PE' ) );
	}
	if ( strpos( $genres, 'documentary' ) !== false ) {
		$pairs['filmrise'] = 'US';
	}
	if ( strpos( $genres, 'horror' ) !== false ) {
		$pairs['darkmatter'] = 'US';
	}
	if ( ( $year > 0 && $year <= 1979 ) || $has( array( 'CZ', 'SK', 'PL', 'HU', 'RO', 'YU', 'SU', 'DD' ) ) ) {
		$pairs['filmrise'] = 'US';
	}
	return $pairs;
}

function abh_beyond_infer_for_movie( $movie_id ) {
	$movie_id = (int) $movie_id;
	$tmdb     = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) abh_tmdb_id_from_movie( $movie_id ) : '';
	if ( $movie_id < 1 || $tmdb === '' ) {
		return 0;
	}
	$title = get_the_title( $movie_id );
	$year  = (string) get_post_meta( $movie_id, 'cf_release_year', true );
	$n     = 0;
	foreach ( abh_beyond_infer_pairs( $movie_id ) as $slug => $country ) {
		if ( abh_beyond_upsert( $tmdb, $country, $slug, '', '', $title, $year ) ) {
			$n++;
		}
	}
	return $n;
}

function abh_beyond_infer_catalog_step( $limit = 40 ) {
	if ( ! function_exists( 'abh_beyond_upsert' ) || get_option( 'abh_beyond_infer_done' ) ) {
		return 0;
	}
	$limit  = max( 1, min( 80, (int) $limit ) );
	$offset = (int) get_option( 'abh_beyond_infer_offset', 0 );
	$query  = new WP_Query(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'offset'                 => $offset,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		)
	);
	if ( ! $query->posts ) {
		update_option( 'abh_beyond_infer_done', 1, true );
		delete_option( 'abh_beyond_infer_offset' );
		return 0;
	}
	foreach ( $query->posts as $id ) {
		abh_beyond_infer_for_movie( (int) $id );
	}
	update_option( 'abh_beyond_infer_offset', $offset + count( $query->posts ), true );
	return count( $query->posts );
}

/**
 * Drop stored listings for any provider that is no longer in the curated
 * service list. Services get retired (a streamer shuts down, or a domain
 * stops being a streamer) and their rows must not linger: without this, a
 * seeded or inferred row for a dead service keeps rendering a link that goes
 * nowhere useful.
 */
function abh_beyond_prune_unknown_providers() {
	global $wpdb;
	$table = abh_beyond_table();
	$known = array_keys( abh_beyond_providers() );
	if ( ! $known ) {
		return 0;
	}
	$place = implode( ', ', array_fill( 0, count( $known ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL -- placeholders built above.
	$sql = $wpdb->prepare( "DELETE FROM {$table} WHERE provider_slug NOT IN ( {$place} )", $known );
	return (int) $wpdb->query( $sql );
}

function abh_beyond_apply_seed( $only_tmdb = '' ) {
	$only_tmdb = preg_match( '/^[0-9]+$/', (string) $only_tmdb ) ? (string) $only_tmdb : '';
	$n         = 0;
	foreach ( abh_beyond_seed_rows() as $row ) {
		if ( $only_tmdb !== '' && $row['tmdb'] !== $only_tmdb ) {
			continue;
		}
		if ( abh_beyond_upsert( $row['tmdb'], $row['country'], $row['slug'] ) ) {
			$n++;
		}
	}
	return $n;
}

function abh_beyond_for_payload( $tmdb, $home = '' ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb !== '' ) {
		abh_beyond_apply_seed( $tmdb );
		$movie_id = function_exists( 'abh_movie_id_if_exists' ) ? (int) abh_movie_id_if_exists( $tmdb ) : 0;
		if ( $movie_id > 0 ) {
			abh_beyond_infer_for_movie( $movie_id );
		}
	}
	$home    = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $home ) : strtoupper( (string) $home );
	$grouped = abh_beyond_group_rows( abh_beyond_rows( $tmdb ) );
	$home_block = ( $home !== '' && isset( $grouped[ $home ] ) ) ? $grouped[ $home ] : null;
	$intl       = array();
	unset( $grouped[ $home ] );
	ksort( $grouped );
	foreach ( $grouped as $block ) {
		$intl[] = $block;
	}
	return array(
		'blurb'         => abh_beyond_blurb(),
		'catalog'       => abh_beyond_catalog_payload(),
		'home'          => $home_block,
		'international' => $intl,
		'more_like'     => $tmdb !== '' ? abh_beyond_more_like( $tmdb ) : array(),
	);
}

function abh_beyond_render_groups( $groups ) {
	$html = '';
	foreach ( (array) $groups as $group ) {
		if ( empty( $group['providers'] ) || ! is_array( $group['providers'] ) ) {
			continue;
		}
		$label = isset( $group['label'] ) ? (string) $group['label'] : '';
		$html .= '<div class="abh-watch-group abh-beyond-group">';
		$html .= '<p class="abh-watch-label">' . esc_html( $label ) . '</p>';
		$html .= '<div class="abh-watch-providers">';
		foreach ( $group['providers'] as $provider ) {
			$full = isset( $provider['name'] ) ? (string) $provider['name'] : '';
			$url  = isset( $provider['url'] ) ? (string) $provider['url'] : '';
			$html .= $url !== ''
				? '<a class="abh-watch-provider" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( $full ) . '">'
				: '<span class="abh-watch-provider" title="' . esc_attr( $full ) . '">';
			$html .= '<span>' . esc_html( $full ) . '</span>';
			$html .= $url !== '' ? '</a>' : '</span>';
		}
		$html .= '</div></div>';
	}
	return $html;
}

function abh_beyond_markup( $beyond ) {
	if ( ! is_array( $beyond ) ) {
		return '';
	}
	$cards = isset( $beyond['more_like'] ) ? $beyond['more_like'] : array();
	$html  = '<div class="abh-beyond">';
	$html .= '<p class="abh-beyond-title">Beyond JustWatch</p>';
	$markup = abh_beyond_more_like_markup( $cards );
	if ( strpos( $markup, 'abh-beyond-mlt-menu' ) !== false ) {
		$GLOBALS['abh_beyond_menu_js'] = true;
	}
	$html .= $markup;
	$html .= '</div>';
	return $html;
}

add_action(
	'wp_footer',
	static function () {
		if ( empty( $GLOBALS['abh_beyond_menu_js'] ) ) {
			return;
		}
		?>
<script>
(function () {
	var menus = document.querySelectorAll(".abh-beyond-mlt-menu");
	Array.prototype.forEach.call(menus, function (menu) {
		menu.addEventListener("toggle", function () {
			if (!menu.open) {
				return;
			}
			// One popup at a time: opening a card's options folds every other.
			Array.prototype.forEach.call(menus, function (other) {
				if (other !== menu) {
					other.open = false;
				}
			});
		});
	});
	document.addEventListener("click", function (event) {
		Array.prototype.forEach.call(menus, function (menu) {
			if (menu.open && !menu.contains(event.target)) {
				menu.open = false;
			}
		});
	});
})();
</script>
		<?php
	},
	31
);

function abh_beyond_more_like_markup( $cards ) {
	$listed = array();
	foreach ( (array) $cards as $card ) {
		if ( ! empty( $card['services'] ) && is_array( $card['services'] ) ) {
			$listed[] = $card;
		}
	}
	if ( ! $listed ) {
		return '';
	}
	$html  = '<div class="abh-beyond-mlt">';
	$html .= '<ul class="abh-beyond-mlt-list">';
	foreach ( $listed as $card ) {
		$title   = isset( $card['title'] ) ? (string) $card['title'] : '';
		$year    = isset( $card['year'] ) ? (string) $card['year'] : '';
		$poster  = isset( $card['poster'] ) ? (string) $card['poster'] : '';
		$caption = $year !== '' ? $title . ' (' . $year . ')' : $title;
		$current = ! empty( $card['current'] );
		$offers  = array();
		foreach ( (array) ( isset( $card['offers'] ) ? $card['offers'] : array() ) as $offer ) {
			$name = isset( $offer['name'] ) ? (string) $offer['name'] : '';
			$url  = isset( $offer['url'] ) ? (string) $offer['url'] : '';
			if ( $name !== '' && $url !== '' ) {
				$offers[] = array(
					'name' => $name,
					'url'  => $url,
				);
			}
		}
		$services = isset( $card['services'] ) ? (array) $card['services'] : array();

		$inner  = '';
		if ( $poster !== '' ) {
			$inner .= '<img src="' . esc_url( $poster ) . '" alt="" width="120" height="180" loading="lazy" />';
		} else {
			$inner .= '<span class="abh-beyond-mlt-placeholder" aria-hidden="true"></span>';
		}
		if ( $current ) {
			$inner .= '<span class="abh-beyond-mlt-this">This film</span>';
		}
		$inner .= '<span class="abh-beyond-mlt-name">' . esc_html( $caption ) . '</span>';
		if ( $services ) {
			$inner .= '<span class="abh-beyond-mlt-services">' . esc_html( implode( ' · ', $services ) ) . '</span>';
		}

		$html .= '<li class="abh-beyond-mlt-card' . ( $current ? ' is-current' : '' ) . '">';
		if ( count( $offers ) === 1 ) {
			// One service: the whole card is a link straight to its title search.
			$html .= '<a class="abh-beyond-mlt-link" href="' . esc_url( $offers[0]['url'] ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr( 'Find on ' . $offers[0]['name'] ) . '">';
			$html .= $inner;
			$html .= '</a>';
		} elseif ( count( $offers ) > 1 ) {
			// On more than one obscure service: a popup offers the choice. A
			// <details> disclosure, like the country menu, so no stylesheet is
			// fighting a native <select> and no click handler is required.
			$html .= '<details class="abh-beyond-mlt-menu">';
			$html .= '<summary class="abh-beyond-mlt-link" title="' . esc_attr( 'Choose a service' ) . '">' . $inner . '</summary>';
			$html .= '<ul class="abh-beyond-mlt-options">';
			foreach ( $offers as $offer ) {
				$html .= '<li><a href="' . esc_url( $offer['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $offer['name'] ) . '</a></li>';
			}
			$html .= '</ul></details>';
		} else {
			$html .= '<span class="abh-beyond-mlt-link">' . $inner . '</span>';
		}
		$html .= '</li>';
	}
	$html .= '</ul></div>';
	return $html;
}
