<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_PROVIDERS_DB_VERSION', 2 );

function abh_providers_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_providers';
}

function abh_provider_signups_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_provider_signups';
}

function abh_providers_table_ready() {
	global $wpdb;
	$table = abh_providers_table();
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
}

function abh_providers_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$p       = abh_providers_table();
	$s       = abh_provider_signups_table();
	dbDelta(
		"CREATE TABLE {$p} (
			provider_id int(10) unsigned NOT NULL,
			provider_name varchar(190) NOT NULL,
			logo_path varchar(190) NOT NULL DEFAULT '',
			countries longtext NOT NULL,
			display_priorities longtext NOT NULL,
			signup_url varchar(500) NOT NULL DEFAULT '',
			custom tinyint(1) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (provider_id),
			KEY provider_name (provider_name)
		) {$charset};"
	);
	dbDelta(
		"CREATE TABLE {$s} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			provider_id int(10) unsigned NOT NULL,
			country char(2) NOT NULL,
			url varchar(500) NOT NULL,
			custom tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY provider_country (provider_id, country),
			KEY country (country)
		) {$charset};"
	);
	update_option( 'abh_providers_db_version', ABH_PROVIDERS_DB_VERSION, true );
	abh_providers_ensure_priorities_column();
	return abh_providers_table_ready();
}

function abh_providers_ensure_priorities_column() {
	global $wpdb;
	if ( ! abh_providers_table_ready() ) {
		return false;
	}
	$table = abh_providers_table();
	$col   = $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'display_priorities'" );
	if ( $col ) {
		return true;
	}
	$wpdb->query( "ALTER TABLE {$table} ADD display_priorities longtext NOT NULL" );
	return (bool) $wpdb->get_results( "SHOW COLUMNS FROM {$table} LIKE 'display_priorities'" );
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_providers_db_version', 0 ) < ABH_PROVIDERS_DB_VERSION ) {
			abh_providers_install_tables();
		} elseif ( function_exists( 'abh_providers_ensure_priorities_column' ) ) {
			abh_providers_ensure_priorities_column();
		}
	},
	2
);

function abh_providers_schedule() {
	if ( ! wp_next_scheduled( 'abh_providers_sync' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', 'abh_providers_sync' );
	}
}

/**
 * Live clones have no wp_abh_providers rows. Fill from TMDB once so
 * Streaming services is not empty until the weekly cron or an admin visit.
 */
function abh_providers_maybe_sync() {
	if ( (int) get_option( 'abh_providers_synced_at', 0 ) ) {
		return;
	}
	if ( ! function_exists( 'abh_tmdb_api_key' ) || abh_tmdb_api_key() === '' ) {
		return;
	}
	if ( get_transient( 'abh_providers_sync_lock' ) ) {
		return;
	}
	set_transient( 'abh_providers_sync_lock', 1, 15 * MINUTE_IN_SECONDS );
	abh_providers_sync_from_tmdb( false );
}

add_action( 'init', 'abh_providers_schedule', 20 );
add_action( 'init', 'abh_providers_maybe_sync', 25 );
add_action( 'abh_providers_sync', 'abh_providers_sync_from_tmdb' );

function abh_providers_fetch_tmdb() {
	if ( ! function_exists( 'abh_tmdb_get_json' ) ) {
		return array();
	}
	$data = abh_tmdb_get_json( 'watch/providers/movie' );
	if ( ! is_array( $data ) || empty( $data['results'] ) || ! is_array( $data['results'] ) ) {
		return array();
	}
	return $data['results'];
}

function abh_providers_apply_seeds( $force = false ) {
	global $wpdb;
	if ( ! abh_providers_table_ready() || ! function_exists( 'abh_provider_signup_seeds' ) ) {
		return 0;
	}
	$seeds = abh_provider_signup_seeds();
	$p     = abh_providers_table();
	$s     = abh_provider_signups_table();
	$n     = 0;
	foreach ( $seeds as $id => $urls ) {
		$id = (int) $id;
		if ( $id < 1 || ! is_array( $urls ) ) {
			continue;
		}
		$default = isset( $urls['*'] ) ? esc_url_raw( (string) $urls['*'] ) : '';
		if ( $default !== '' ) {
			$custom = (int) $wpdb->get_var( $wpdb->prepare( "SELECT custom FROM {$p} WHERE provider_id = %d", $id ) );
			if ( $force || $custom !== 1 ) {
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$p} SET signup_url = %s WHERE provider_id = %d AND (signup_url = '' OR custom = 0)",
						$default,
						$id
					)
				);
			}
		}
		foreach ( $urls as $cc => $url ) {
			if ( $cc === '*' ) {
				continue;
			}
			$cc  = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $cc ) );
			$url = esc_url_raw( (string) $url );
			if ( strlen( $cc ) !== 2 || $url === '' ) {
				continue;
			}
			$existing = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT custom FROM {$s} WHERE provider_id = %d AND country = %s",
					$id,
					$cc
				),
				ARRAY_A
			);
			if ( $existing && (int) $existing['custom'] === 1 && ! $force ) {
				continue;
			}
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$s} (provider_id, country, url, custom) VALUES (%d, %s, %s, 0)
					ON DUPLICATE KEY UPDATE url = IF(custom = 1, url, VALUES(url))",
					$id,
					$cc,
					$url
				)
			);
			$n++;
		}
	}
	return $n;
}

function abh_providers_sync_from_tmdb( $force_seeds = false ) {
	if ( ! abh_providers_table_ready() ) {
		abh_providers_install_tables();
	}
	abh_providers_ensure_priorities_column();
	$rows = abh_providers_fetch_tmdb();
	if ( ! $rows ) {
		return 0;
	}
	global $wpdb;
	$p   = abh_providers_table();
	$now = current_time( 'mysql' );
	$n   = 0;
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
		$name = isset( $row['provider_name'] ) ? sanitize_text_field( (string) $row['provider_name'] ) : '';
		if ( $id < 1 || $name === '' ) {
			continue;
		}
		$logo = isset( $row['logo_path'] ) ? ltrim( (string) $row['logo_path'], '/' ) : '';
		$countries  = array();
		$priorities = array();
		if ( ! empty( $row['display_priorities'] ) && is_array( $row['display_priorities'] ) ) {
			foreach ( $row['display_priorities'] as $cc => $pri ) {
				$cc = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $cc ) );
				if ( strlen( $cc ) !== 2 ) {
					continue;
				}
				$countries[]        = $cc;
				$priorities[ $cc ] = (int) $pri;
			}
		}
		sort( $countries );
		$countries = array_values( array_unique( $countries ) );
		$json      = wp_json_encode( $countries );
		$pri_json  = wp_json_encode( $priorities );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$p} (provider_id, provider_name, logo_path, countries, display_priorities, signup_url, custom, updated_at)
				VALUES (%d, %s, %s, %s, %s, '', 0, %s)
				ON DUPLICATE KEY UPDATE
					provider_name = VALUES(provider_name),
					logo_path = VALUES(logo_path),
					countries = VALUES(countries),
					display_priorities = VALUES(display_priorities),
					updated_at = VALUES(updated_at)",
				$id,
				$name,
				$logo,
				$json,
				$pri_json,
				$now
			)
		);
		$n++;
	}
	abh_providers_apply_seeds( $force_seeds );
	abh_providers_fill_channel_fallbacks();
	update_option( 'abh_providers_synced_at', time(), false );
	return $n;
}

function abh_providers_fill_channel_fallbacks() {
	global $wpdb;
	if ( ! abh_providers_table_ready() || ! function_exists( 'abh_provider_signup_parent_names' ) ) {
		return;
	}
	$p       = abh_providers_table();
	$parents = abh_provider_signup_parent_names();
	$empty   = $wpdb->get_results( "SELECT provider_id, provider_name FROM {$p} WHERE signup_url = ''", ARRAY_A );
	if ( ! $empty ) {
		return;
	}
	$urls = array();
	foreach ( $parents as $label => $pid ) {
		$urls[ $pid ] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT signup_url FROM {$p} WHERE provider_id = %d", (int) $pid ) );
	}
	foreach ( $empty as $row ) {
		$name = (string) $row['provider_name'];
		foreach ( $parents as $label => $pid ) {
			if ( stripos( $name, $label ) === false ) {
				continue;
			}
			$url = isset( $urls[ $pid ] ) ? $urls[ $pid ] : '';
			if ( $url === '' ) {
				continue;
			}
			$wpdb->update(
				$p,
				array( 'signup_url' => $url ),
				array(
					'provider_id' => (int) $row['provider_id'],
					'signup_url'  => '',
					'custom'      => 0,
				),
				array( '%s' ),
				array( '%d', '%s', '%d' )
			);
			break;
		}
	}
}

function abh_providers_all( $country = '' ) {
	global $wpdb;
	if ( ! abh_providers_table_ready() ) {
		return array();
	}
	$p    = abh_providers_table();
	$rows = $wpdb->get_results( "SELECT * FROM {$p} ORDER BY provider_name ASC", ARRAY_A );
	$out  = array();
	$cc   = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
	foreach ( (array) $rows as $row ) {
		$countries = json_decode( isset( $row['countries'] ) ? (string) $row['countries'] : '[]', true );
		if ( ! is_array( $countries ) ) {
			$countries = array();
		}
		if ( strlen( $cc ) === 2 && ! in_array( $cc, $countries, true ) ) {
			continue;
		}
		$priorities = json_decode( isset( $row['display_priorities'] ) ? (string) $row['display_priorities'] : '{}', true );
		if ( ! is_array( $priorities ) ) {
			$priorities = array();
		}
		$row['countries']           = $countries;
		$row['display_priorities'] = $priorities;
		$out[]                      = $row;
	}
	if ( strlen( $cc ) === 2 ) {
		usort(
			$out,
			static function ( $a, $b ) use ( $cc ) {
				$pa = function_exists( 'abh_providers_priority_for_country' ) ? abh_providers_priority_for_country( $a, $cc ) : 9999;
				$pb = function_exists( 'abh_providers_priority_for_country' ) ? abh_providers_priority_for_country( $b, $cc ) : 9999;
				if ( $pa !== $pb ) {
					return $pa - $pb;
				}
				return strcasecmp( (string) $a['provider_name'], (string) $b['provider_name'] );
			}
		);
	}
	return $out;
}

function abh_providers_priority_for_country( $row, $country = '' ) {
	$cc = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
	$pri = isset( $row['display_priorities'] ) && is_array( $row['display_priorities'] ) ? $row['display_priorities'] : array();
	if ( strlen( $cc ) === 2 && isset( $pri[ $cc ] ) ) {
		return (int) $pri[ $cc ];
	}
	return 9999;
}

function abh_providers_is_channel_addon( $name ) {
	return (bool) preg_match( '/Amazon Channel|Apple TV [Cc]hannel|Roku Premium Channel/i', (string) $name );
}

function abh_providers_known_ids() {
	global $wpdb;
	static $ids = null;
	if ( is_array( $ids ) ) {
		return $ids;
	}
	$ids = array();
	if ( ! abh_providers_table_ready() ) {
		return $ids;
	}
	$p    = abh_providers_table();
	$rows = $wpdb->get_col( "SELECT provider_id FROM {$p}" );
	foreach ( (array) $rows as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	return $ids;
}

function abh_providers_by_ids( $ids ) {
	global $wpdb;
	$want = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$want[ $id ] = $id;
		}
	}
	if ( ! $want || ! abh_providers_table_ready() ) {
		return array();
	}
	$p    = abh_providers_table();
	$in   = implode( ',', array_map( 'intval', array_values( $want ) ) );
	$rows = $wpdb->get_results( "SELECT * FROM {$p} WHERE provider_id IN ({$in})", ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$countries = json_decode( isset( $row['countries'] ) ? (string) $row['countries'] : '[]', true );
		if ( ! is_array( $countries ) ) {
			$countries = array();
		}
		$priorities = json_decode( isset( $row['display_priorities'] ) ? (string) $row['display_priorities'] : '{}', true );
		if ( ! is_array( $priorities ) ) {
			$priorities = array();
		}
		$row['countries']           = $countries;
		$row['display_priorities'] = $priorities;
		$out[ (int) $row['provider_id'] ] = $row;
	}
	return $out;
}

function abh_provider_signup_url( $provider_id, $country = '' ) {
	global $wpdb;
	$provider_id = (int) $provider_id;
	if ( $provider_id < 1 || ! abh_providers_table_ready() ) {
		return '';
	}
	$cc = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
	$s  = abh_provider_signups_table();
	$p  = abh_providers_table();
	if ( strlen( $cc ) === 2 ) {
		$regional = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT url FROM {$s} WHERE provider_id = %d AND country = %s",
				$provider_id,
				$cc
			)
		);
		if ( is_string( $regional ) && $regional !== '' ) {
			return $regional;
		}
	}
	$default = $wpdb->get_var( $wpdb->prepare( "SELECT signup_url FROM {$p} WHERE provider_id = %d", $provider_id ) );
	return is_string( $default ) ? $default : '';
}
