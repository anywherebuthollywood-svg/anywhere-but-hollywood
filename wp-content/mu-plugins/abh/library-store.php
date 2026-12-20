<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Personal library store. Saved films, journal entries and viewings live in
 * the abh_library tables created here and versioned by ABH_LIBRARY_DB_VERSION.
 */
define( 'ABH_LIBRARY_DB_VERSION', 11 );
define( 'ABH_LIBRARY_QUEUE_LIMIT', 4 );

function abh_library_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_library';
}

function abh_library_viewings_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_library_viewings';
}

function abh_library_format_choices() {
	return array(
		'Theatrical',
		'DVD',
		'Blu-ray',
		'4K UHD',
		'LaserDisc',
		'Videotape',
		'Digital File',
		'Streaming',
		'Broadcast/Cable',
		'Other',
	);
}

/**
 * Trademark casing for the disc format. Older journal rows stored "Blu-Ray".
 *
 * @param string $value
 * @return string
 */
function abh_library_canonical_format_label( $value ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );
	if ( $value === '' ) {
		return '';
	}
	$key = strtolower( str_replace( array( ' ', '-', '_' ), '', $value ) );
	if ( $key === 'bluray' ) {
		return 'Blu-ray';
	}
	return $value;
}

/**
 * Watch-slot markers pin notes to a date|format key. Canonicalize the format
 * piece so a note saved against "Blu-Ray" still sits on a "Blu-ray" watch.
 *
 * @param string $key
 * @return string
 */
function abh_library_canonical_watch_key( $key ) {
	$key = (string) $key;
	if ( $key === '' || $key === '^' ) {
		return $key;
	}
	$bits = explode( '|', $key );
	if ( isset( $bits[1] ) && $bits[1] !== '' && ! ctype_digit( $bits[1] ) ) {
		$format  = rawurldecode( $bits[1] );
		$bits[1] = rawurlencode( abh_library_canonical_format_label( $format ) );
	}
	return implode( '|', $bits );
}

function abh_library_table_ready() {
	global $wpdb;
	$table = abh_library_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return $found === $table;
}

function abh_library_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_library_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		tmdb_id varchar(20) NOT NULL,
		movie_post_id bigint(20) unsigned DEFAULT NULL,
		rating tinyint(3) unsigned DEFAULT NULL,
		notes text,
		watched tinyint(1) DEFAULT NULL,
		queued tinyint(1) NOT NULL DEFAULT 0,
		loved tinyint(1) NOT NULL DEFAULT 0,
		queue_pos int NOT NULL DEFAULT 0,
		watched_at varchar(10) DEFAULT NULL,
		formats longtext,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY user_tmdb (user_id, tmdb_id),
		KEY tmdb_id (tmdb_id),
		KEY user_id (user_id),
		KEY watched_at (watched_at)
	) {$charset};";
	dbDelta( $sql );
	abh_library_ensure_watched_at_column();
	abh_library_ensure_partial_watched_at();
	abh_library_ensure_nullable_watched();
	abh_library_ensure_queued_column();
	abh_library_ensure_loved_column();
	abh_library_migrate_stars_to_loved();
	abh_library_ensure_queue_pos_column();
	abh_library_install_viewings_table();
	abh_library_migrate_legacy_viewings();
	abh_library_fold_viewing_notes_into_journal();
	update_option( 'abh_library_db_version', ABH_LIBRARY_DB_VERSION, true );
	if ( ! get_option( 'abh_library_rewrites_flushed' ) ) {
		flush_rewrite_rules( false );
		update_option( 'abh_library_rewrites_flushed', 1, true );
	}
	return abh_library_table_ready();
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_library_db_version', 0 ) < ABH_LIBRARY_DB_VERSION ) {
			abh_library_install_table();
		}
		if ( ! abh_library_viewings_table_ready() ) {
			abh_library_install_viewings_table();
		}
		abh_library_migrate_legacy_viewings();
		abh_library_fold_viewing_notes_into_journal();
		abh_library_detach_legacy_journal_notes();
		abh_library_migrate_legacy_shelves();
		abh_library_migrate_stars_to_loved();
		abh_library_rewrite_bluray_spelling();
	},
	1
);

function abh_library_rewrite_bluray_spelling() {
	if ( get_option( 'abh_library_bluray_spelling' ) ) {
		return;
	}
	if ( ! abh_library_table_ready() ) {
		return;
	}
	global $wpdb;
	$library = abh_library_table();
	$wpdb->query( "UPDATE {$library} SET notes = REPLACE(notes, 'Blu-Ray', 'Blu-ray'), formats = REPLACE(formats, 'Blu-Ray', 'Blu-ray') WHERE notes LIKE '%Blu-Ray%' OR formats LIKE '%Blu-Ray%'" );
	if ( abh_library_viewings_table_ready() ) {
		$viewings = abh_library_viewings_table();
		$wpdb->query( "UPDATE {$viewings} SET format = 'Blu-ray' WHERE format IN ('Blu-Ray','BluRay','BLU-RAY')" );
	}
	update_option( 'abh_library_bluray_spelling', 1, true );
}

function abh_library_standard_formats() {
	return array_values( array_diff( abh_library_format_choices(), array( 'Other' ) ) );
}

function abh_library_other_format_text( $formats ) {
	$standard = array_flip( abh_library_standard_formats() );
	foreach ( (array) $formats as $item ) {
		$item = abh_library_canonical_format_label( $item );
		if ( $item === '' || $item === 'Other' || $item === 'other_6' || isset( $standard[ $item ] ) ) {
			continue;
		}
		return $item;
	}
	return '';
}

function abh_library_normalize_formats( $value ) {
	$items = array();
	if ( is_string( $value ) && $value !== '' ) {
		$try = json_decode( $value, true );
		if ( is_array( $try ) ) {
			$value = $try;
		} else {
			$try = maybe_unserialize( $value );
			$value = is_array( $try ) ? $try : array_map( 'trim', explode( ',', wp_strip_all_tags( $value ) ) );
		}
	}
	if ( ! is_array( $value ) ) {
		return array();
	}
	$standard  = array_flip( abh_library_standard_formats() );
	$chosen    = array();
	$other     = '';
	$has_other = false;
	foreach ( $value as $item ) {
		$item = abh_library_canonical_format_label( $item );
		if ( $item === '' || $item === 'other_6' ) {
			continue;
		}
		if ( $item === 'Other' ) {
			$has_other = true;
			continue;
		}
		if ( isset( $standard[ $item ] ) ) {
			$chosen[] = $item;
			continue;
		}
		$other     = $item;
		$has_other = true;
	}
	if ( $other !== '' ) {
		$chosen[] = $other;
	} elseif ( $has_other ) {
		$chosen[] = 'Other';
	}
	return array_values( array_unique( $chosen ) );
}

function abh_library_formats_json( $value ) {
	$items = abh_library_normalize_formats( $value );
	return wp_json_encode( $items );
}

function abh_library_is_watched_value( $value ) {
	if ( is_bool( $value ) || is_int( $value ) ) {
		return (bool) $value;
	}
	if ( is_string( $value ) && ( $value === '1' || strtolower( $value ) === 'true' ) ) {
		return true;
	}
	if ( function_exists( 'abh_rest_is_watched_value' ) ) {
		return abh_rest_is_watched_value( $value );
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $item ) {
			if ( stripos( (string) $item, 'Watched' ) !== false ) {
				return true;
			}
		}
		return false;
	}
	return stripos( (string) $value, 'Watched' ) !== false;
}

function abh_library_sanitize_rating( $value ) {
	if ( $value === null || $value === '' ) {
		return null;
	}
	$rating = (int) $value;
	return ( $rating >= 1 && $rating <= 5 ) ? $rating : null;
}

function abh_library_user_has_ratings( $user_id = 0 ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return false;
	}
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM ' . abh_library_table() . ' WHERE user_id = %d AND rating BETWEEN 1 AND 5',
			$user_id
		)
	);
	return $count > 0;
}

function abh_library_user_has_watched( $user_id = 0 ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return false;
	}
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM ' . abh_library_table() . ' WHERE user_id = %d AND watched = 1',
			$user_id
		)
	);
	return $count > 0;
}

function abh_library_sanitize_notes( $value ) {
	$notes = is_string( $value ) ? $value : (string) $value;
	$notes = str_replace( "\0", '', $notes );
	if ( function_exists( 'wp_check_invalid_utf8' ) ) {
		$notes = wp_check_invalid_utf8( $notes );
	}
	// Do not use sanitize_textarea_field(): it strips %xx sequences and would
	// break encoded query strings on both video and ordinary links.
	if ( function_exists( 'abh_unwrap_notes' ) ) {
		$notes = abh_unwrap_notes( $notes );
	} else {
		$notes = trim( wp_strip_all_tags( $notes ) );
	}
	// Notes are a repeater: rows arrive blank-line separated, so the cap has
	// to fit several of them. The column is `text`.
	if ( strlen( $notes ) > 4000 ) {
		$notes = substr( $notes, 0, 4000 );
	}
	return $notes;
}

function abh_library_ensure_watched_at_column() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	$table   = abh_library_table();
	$columns = $wpdb->get_col( "DESCRIBE {$table}", 0 );
	if ( is_array( $columns ) && in_array( 'watched_at', $columns, true ) ) {
		return;
	}
	$wpdb->query( "ALTER TABLE {$table} ADD COLUMN watched_at varchar(10) DEFAULT NULL AFTER watched" );
	$indexes = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A );
	$has_key = false;
	foreach ( (array) $indexes as $index ) {
		if ( ! empty( $index['Key_name'] ) && $index['Key_name'] === 'watched_at' ) {
			$has_key = true;
			break;
		}
	}
	if ( ! $has_key ) {
		$wpdb->query( "ALTER TABLE {$table} ADD KEY watched_at (watched_at)" );
	}
}

function abh_library_ensure_partial_watched_at() {
	global $wpdb;
	$tables = array();
	if ( abh_library_table_ready() ) {
		$tables[] = abh_library_table();
	}
	if ( abh_library_viewings_table_ready() ) {
		$tables[] = abh_library_viewings_table();
	}
	foreach ( $tables as $table ) {
		$col = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'watched_at' ), ARRAY_A );
		if ( ! $col || empty( $col['Type'] ) ) {
			continue;
		}
		$type = strtolower( (string) $col['Type'] );
		if ( strpos( $type, 'varchar' ) !== false ) {
			continue;
		}
		$wpdb->query( "ALTER TABLE {$table} MODIFY watched_at varchar(10) DEFAULT NULL" );
	}
}

function abh_library_ensure_nullable_watched() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	$table = abh_library_table();
	$col   = $wpdb->get_row( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", 'watched' ), ARRAY_A );
	if ( ! $col ) {
		return;
	}
	$null = isset( $col['Null'] ) ? strtoupper( (string) $col['Null'] ) : '';
	if ( $null === 'YES' ) {
		return;
	}
	$wpdb->query( "ALTER TABLE {$table} MODIFY watched tinyint(1) DEFAULT NULL" );
}

function abh_library_ensure_queued_column() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	$table   = abh_library_table();
	$columns = $wpdb->get_col( "DESCRIBE {$table}", 0 );
	if ( ! is_array( $columns ) || ! in_array( 'queued', $columns, true ) ) {
		$wpdb->query( "ALTER TABLE {$table} ADD COLUMN queued tinyint(1) NOT NULL DEFAULT 0 AFTER watched" );
	}
	// One-shot: old unqueued NULL watched meant Someday. Queued NULL now means
	// a never-marked Picks→Next Up row — leave those alone.
	if ( ! get_option( 'abh_library_null_watched_someday' ) ) {
		$wpdb->query( "UPDATE {$table} SET watched = 0 WHERE watched IS NULL AND queued = 0" );
		update_option( 'abh_library_null_watched_someday', 1, true );
	}
}

function abh_library_ensure_loved_column() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	$table   = abh_library_table();
	$columns = $wpdb->get_col( "DESCRIBE {$table}", 0 );
	if ( ! is_array( $columns ) || in_array( 'loved', $columns, true ) ) {
		return;
	}
	$wpdb->query( "ALTER TABLE {$table} ADD COLUMN loved tinyint(1) NOT NULL DEFAULT 0 AFTER queued" );
}

function abh_library_legacy_target_from_row( $row ) {
	if ( function_exists( 'abh_formidable_library_notes' ) ) {
		$notes = abh_formidable_library_notes( isset( $row['notes'] ) ? $row['notes'] : '' );
	} else {
		$notes = trim( wp_strip_all_tags( (string) ( isset( $row['notes'] ) ? $row['notes'] : '' ) ) );
	}
	$rating = function_exists( 'abh_library_sanitize_rating' )
		? abh_library_sanitize_rating( isset( $row['rating'] ) ? $row['rating'] : null )
		: null;
	$already = isset( $row['watched'] ) && (int) $row['watched'] === 1;
	$saw     = $already || $notes !== '' || $rating !== null;
	$loved   = $saw && $rating !== null && (int) $rating >= 4;
	return array(
		'watched' => $saw ? 1 : 0,
		'loved'   => $loved ? 1 : 0,
		'queued'  => 0,
		'shelf'   => $loved ? 'loved' : ( $saw ? 'saw' : 'someday' ),
		'notes'   => $notes,
	);
}

function abh_library_migrate_legacy_shelves() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	if ( get_option( 'abh_library_legacy_shelves', '' ) === '1' ) {
		return;
	}
	$table = abh_library_table();
	$rows  = $wpdb->get_results( "SELECT id, watched, loved, queued, notes, rating FROM {$table}", ARRAY_A );
	if ( ! is_array( $rows ) ) {
		return;
	}
	foreach ( $rows as $row ) {
		$target = abh_library_legacy_target_from_row( $row );
		$was_watched = isset( $row['watched'] ) ? (int) $row['watched'] : 0;
		$was_loved   = isset( $row['loved'] ) ? (int) $row['loved'] : 0;
		$was_queued  = isset( $row['queued'] ) ? (int) $row['queued'] : 0;
		if ( $was_watched === $target['watched'] && $was_loved === $target['loved'] && $was_queued === $target['queued'] ) {
			continue;
		}
		$wpdb->update(
			$table,
			array(
				'watched' => $target['watched'],
				'loved'   => $target['loved'],
				'queued'  => $target['queued'],
			),
			array( 'id' => (int) $row['id'] ),
			array( '%d', '%d', '%d' ),
			array( '%d' )
		);
	}
	update_option( 'abh_library_legacy_shelves', '1', true );
}

function abh_library_migrate_stars_to_loved() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	if ( get_option( 'abh_loved_from_stars', '' ) === '1' ) {
		return;
	}
	$table = abh_library_table();
	$wpdb->query( "UPDATE {$table} SET loved = 1 WHERE rating >= 4 AND loved = 0" );
	update_option( 'abh_loved_from_stars', '1', true );
}

function abh_library_ensure_queue_pos_column() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return;
	}
	$table   = abh_library_table();
	$columns = $wpdb->get_col( "DESCRIBE {$table}", 0 );
	if ( ! is_array( $columns ) || ! in_array( 'queue_pos', $columns, true ) ) {
		$wpdb->query( "ALTER TABLE {$table} ADD COLUMN queue_pos int NOT NULL DEFAULT 0 AFTER queued" );
	}
}

function abh_library_queue_count( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return 0;
	}
	$data = abh_library_query(
		array(
			'user_id'    => $user_id,
			'watched'    => 'saved',
			'count_only' => true,
			'page'       => 1,
			'per_page'   => 1,
		)
	);
	return isset( $data['total'] ) ? (int) $data['total'] : 0;
}

if ( ! defined( 'ABH_LIBRARY_PICKS_QUEUE_META' ) ) {
	define( 'ABH_LIBRARY_PICKS_QUEUE_META', 'abh_library_picks_queue' );
}

/**
 * TMDB ids currently queued from Picks (durable put-back marker).
 *
 * @param int $user_id
 * @return array<string,bool>
 */
function abh_library_picks_queue_map( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_LIBRARY_PICKS_QUEUE_META, true );
	$out = array();
	foreach ( (array) $raw as $tmdb ) {
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
		if ( $tmdb !== '' ) {
			$out[ $tmdb ] = true;
		}
	}
	return $out;
}

/**
 * @param int    $user_id
 * @param string $tmdb
 */
function abh_library_remember_picks_queue( $user_id, $tmdb ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 || $tmdb === '' ) {
		return;
	}
	$map         = abh_library_picks_queue_map( $user_id );
	$map[ $tmdb ] = true;
	update_user_meta( $user_id, ABH_LIBRARY_PICKS_QUEUE_META, array_keys( $map ) );
}

/**
 * @param int    $user_id
 * @param string $tmdb
 * @return bool True when this queue row was from Picks.
 */
function abh_library_consume_picks_queue( $user_id, $tmdb ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 || $tmdb === '' ) {
		return false;
	}
	$map = abh_library_picks_queue_map( $user_id );
	if ( empty( $map[ $tmdb ] ) ) {
		return false;
	}
	unset( $map[ $tmdb ] );
	if ( $map ) {
		update_user_meta( $user_id, ABH_LIBRARY_PICKS_QUEUE_META, array_keys( $map ) );
	} else {
		delete_user_meta( $user_id, ABH_LIBRARY_PICKS_QUEUE_META );
	}
	return true;
}

/**
 * @param int    $user_id
 * @param string $tmdb
 * @return bool
 */
function abh_library_picks_queue_has( $user_id, $tmdb ) {
	$map  = abh_library_picks_queue_map( $user_id );
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	return $tmdb !== '' && ! empty( $map[ $tmdb ] );
}

/**
 * Fresh Picks→queue still on the taste undo stack.
 *
 * @param int    $user_id
 * @param string $tmdb
 * @return bool
 */
function abh_library_picks_queue_from_undo( $user_id, $tmdb ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 || $tmdb === '' || ! function_exists( 'abh_taste_undo_stack' ) ) {
		return false;
	}
	foreach ( (array) abh_taste_undo_stack( $user_id ) as $entry ) {
		if ( ! is_array( $entry ) || ( isset( $entry['kind'] ) ? (string) $entry['kind'] : '' ) !== 'queue' ) {
			continue;
		}
		$lib = isset( $entry['library'] ) && is_array( $entry['library'] ) ? $entry['library'] : array();
		if ( ! empty( $lib['existed'] ) ) {
			continue;
		}
		$entry_tmdb = isset( $entry['tmdb'] ) ? (string) $entry['tmdb'] : '';
		$entry_tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $entry_tmdb ) : preg_replace( '/[^0-9]/', '', $entry_tmdb );
		if ( $entry_tmdb === $tmdb ) {
			return true;
		}
	}
	return false;
}

/**
 * One-shot: Featured/movie Next Up used to force watched=0, so Remove created
 * a Someday row. Rows born as queue-only (created≈updated, empty journal)
 * become never-marked (NULL) again — Remove leaves the library with no status.
 *
 * @param int $user_id
 */
function abh_library_heal_ephemeral_queue_once( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() || ! function_exists( 'abh_library_save' ) ) {
		return;
	}
	if ( get_user_meta( $user_id, 'abh_healed_ephemeral_queue', true ) ) {
		return;
	}
	// Prior NULL→0 heal may have bumped updated_at; widen for those users.
	$widen = (bool) get_user_meta( $user_id, 'abh_healed_movie_queue_null', true );
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT id, tmdb_id, notes, rating, loved, created_at, updated_at FROM ' . abh_library_table()
			. ' WHERE user_id = %d AND queued = 1 AND watched = 0',
			$user_id
		),
		ARRAY_A
	);
	foreach ( (array) $rows as $row ) {
		$tmdb = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( $tmdb === '' ) {
			continue;
		}
		// Keep true Someday→queue and Picks→queue (remember / undo).
		if ( abh_library_picks_queue_has( $user_id, $tmdb ) || abh_library_picks_queue_from_undo( $user_id, $tmdb ) ) {
			continue;
		}
		if ( ! empty( $row['loved'] ) || ( isset( $row['rating'] ) && $row['rating'] !== null && $row['rating'] !== '' ) ) {
			continue;
		}
		if ( trim( (string) ( isset( $row['notes'] ) ? $row['notes'] : '' ) ) !== '' ) {
			continue;
		}
		if ( function_exists( 'abh_library_viewings_for_row' ) && abh_library_viewings_for_row( (int) $row['id'] ) ) {
			continue;
		}
		$created = isset( $row['created_at'] ) ? strtotime( (string) $row['created_at'] ) : 0;
		$updated = isset( $row['updated_at'] ) ? strtotime( (string) $row['updated_at'] ) : 0;
		// Born as a queue row, not an older Someday row later queued.
		if ( ! $widen && ( $created < 1 || $updated < 1 || abs( $updated - $created ) > 2 ) ) {
			continue;
		}
		abh_library_save(
			$user_id,
			array(
				'tmdb_id' => $tmdb,
				'watched' => null,
				'queued'  => 1,
			)
		);
	}
	update_user_meta( $user_id, 'abh_healed_ephemeral_queue', 1 );
	delete_user_meta( $user_id, 'abh_healed_movie_queue_null' );
}

/**
 * Picks→Next Up used to force watched=0 (Someday put-back). Heal queued rows
 * that the taste undo stack still records as a fresh queue from Picks.
 *
 * @param int $user_id
 */
function abh_library_heal_picks_queue_origin( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_taste_undo_stack' ) || ! function_exists( 'abh_library_save' ) ) {
		return;
	}
	$stack = abh_taste_undo_stack( $user_id );
	if ( ! $stack ) {
		return;
	}
	$from_picks = array();
	foreach ( $stack as $entry ) {
		if ( ! is_array( $entry ) || ( isset( $entry['kind'] ) ? (string) $entry['kind'] : '' ) !== 'queue' ) {
			continue;
		}
		$lib = isset( $entry['library'] ) && is_array( $entry['library'] ) ? $entry['library'] : array();
		if ( ! empty( $lib['existed'] ) ) {
			continue;
		}
		$tmdb = isset( $entry['tmdb'] ) ? (string) $entry['tmdb'] : '';
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( $tmdb !== '' ) {
			$from_picks[ $tmdb ] = true;
		}
	}
	if ( ! $from_picks ) {
		return;
	}
	foreach ( array_keys( $from_picks ) as $tmdb ) {
		$row = abh_library_get_by_tmdb( $user_id, $tmdb );
		if ( ! $row || ! abh_library_row_queued( $row ) ) {
			continue;
		}
		if ( abh_library_row_watched( $row ) !== 0 ) {
			continue;
		}
		abh_library_save(
			$user_id,
			array(
				'tmdb_id' => $tmdb,
				'watched' => null,
				'queued'  => 1,
			)
		);
		abh_library_remember_picks_queue( $user_id, $tmdb );
	}
}

if ( ! defined( 'ABH_LIBRARY_QUEUE_ORIGIN_META' ) ) {
	define( 'ABH_LIBRARY_QUEUE_ORIGIN_META', 'abh_library_queue_origin' );
}

/**
 * @param int $user_id
 * @return array<string,string> tmdb => origin
 */
function abh_library_queue_origin_map( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_LIBRARY_QUEUE_ORIGIN_META, true );
	$out = array();
	if ( ! is_array( $raw ) ) {
		return $out;
	}
	foreach ( $raw as $tmdb => $origin ) {
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
		$origin = sanitize_key( (string) $origin );
		if ( $tmdb !== '' && $origin !== '' ) {
			$out[ $tmdb ] = $origin;
		}
	}
	return $out;
}

/**
 * @param int    $user_id
 * @param string $tmdb
 * @param string $origin picks|featured|catalog|someday|watched
 */
function abh_library_remember_queue_origin( $user_id, $tmdb, $origin ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	$origin  = sanitize_key( (string) $origin );
	if ( $user_id < 1 || $tmdb === '' || $origin === '' ) {
		return;
	}
	$map           = abh_library_queue_origin_map( $user_id );
	$map[ $tmdb ]  = $origin;
	update_user_meta( $user_id, ABH_LIBRARY_QUEUE_ORIGIN_META, $map );
	if ( $origin === 'picks' && function_exists( 'abh_library_remember_picks_queue' ) ) {
		abh_library_remember_picks_queue( $user_id, $tmdb );
	}
}

/**
 * @param int    $user_id
 * @param string $tmdb
 * @return string
 */
function abh_library_queue_origin_get( $user_id, $tmdb ) {
	$map  = abh_library_queue_origin_map( $user_id );
	$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	return ( $tmdb !== '' && ! empty( $map[ $tmdb ] ) ) ? (string) $map[ $tmdb ] : '';
}

/**
 * @param int    $user_id
 * @param string $tmdb
 */
function abh_library_forget_queue_origin( $user_id, $tmdb ) {
	$user_id = (int) $user_id;
	$tmdb    = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', (string) $tmdb );
	if ( $user_id < 1 || $tmdb === '' ) {
		return;
	}
	$map = abh_library_queue_origin_map( $user_id );
	if ( ! isset( $map[ $tmdb ] ) ) {
		abh_library_consume_picks_queue( $user_id, $tmdb );
		return;
	}
	unset( $map[ $tmdb ] );
	if ( $map ) {
		update_user_meta( $user_id, ABH_LIBRARY_QUEUE_ORIGIN_META, $map );
	} else {
		delete_user_meta( $user_id, ABH_LIBRARY_QUEUE_ORIGIN_META );
	}
	abh_library_consume_picks_queue( $user_id, $tmdb );
}

/**
 * Where a Next Up film came from / goes when removed.
 *
 * @param array<string,mixed> $row Library row.
 * @return array{put_back:string,put_back_label:string,origin_label:string,confirm:string}
 */
function abh_library_put_back_meta( $row ) {
	$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
	$tmdb    = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$watched = function_exists( 'abh_library_row_watched' ) ? abh_library_row_watched( $row ) : ( ! empty( $row['watched'] ) ? 1 : 0 );
	$origin  = ( $user_id > 0 && $tmdb !== '' ) ? abh_library_queue_origin_get( $user_id, $tmdb ) : '';
	if ( $origin === '' && $user_id > 0 && $tmdb !== '' && ( abh_library_picks_queue_has( $user_id, $tmdb ) || abh_library_picks_queue_from_undo( $user_id, $tmdb ) ) ) {
		$origin = 'picks';
	}
	// Saw it ∩ Next Up never left Saw it; unqueue only drops the queue flag.
	if ( $watched === 1 ) {
		return array(
			'put_back'       => 'watched',
			'put_back_label' => 'Saw it',
			'origin_label'   => 'From <em>Saw it</em>',
			'confirm'        => 'Remove from <em>Next Up</em>? This movie will stay on <em>Saw it</em>.',
		);
	}
	if ( $origin === 'picks' ) {
		return array(
			'put_back'       => 'picks',
			'put_back_label' => 'Picks',
			'origin_label'   => 'From <em>Picks for you</em>',
			'confirm'        => 'Remove from <em>Next Up</em>? This movie will return to <em>Picks</em>.',
		);
	}
	if ( $origin === 'featured' ) {
		return array(
			'put_back'       => 'featured',
			'put_back_label' => 'Featured',
			'origin_label'   => 'From <em>Featured</em>',
			'confirm'        => 'Remove from <em>Next Up</em>? This movie will leave your library.',
		);
	}
	if ( $origin === 'catalog' ) {
		return array(
			'put_back'       => 'catalog',
			'put_back_label' => 'Someday Stack',
			'origin_label'   => 'From the <em>catalog</em>',
			'confirm'        => 'Remove from <em>Next Up</em>? This movie will go to <em>Someday Stack</em>.',
		);
	}
	return array(
		'put_back'       => 'someday',
		'put_back_label' => 'Someday Stack',
		'origin_label'   => 'From <em>Someday Stack</em>',
		'confirm'        => 'Remove from <em>Next Up</em>? This movie will return to <em>Someday Stack</em>.',
	);
}

/**
 * data-put-back on a queue control so the leave-Next-Up confirm can name the destination.
 *
 * @param array<string,mixed>|null $row Library row.
 * @return string
 */
function abh_library_put_back_data_attr( $row ) {
	if ( ! $row || ! function_exists( 'abh_library_put_back_meta' ) ) {
		return '';
	}
	$meta = abh_library_put_back_meta( $row );
	$put  = isset( $meta['put_back'] ) ? (string) $meta['put_back'] : '';
	if ( $put === '' ) {
		return '';
	}
	return ' data-put-back="' . esc_attr( $put ) . '"';
}

/**
 * Library row ids currently in Next Up that should stay as placeholders
 * on Someday Stack or Saw it.
 *
 * @param int    $user_id
 * @param string $shelf someday|watched
 * @return int[]
 */
function abh_library_nextup_hold_ids( $user_id, $shelf = 'someday' ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$shelf   = $shelf === 'watched' ? 'watched' : 'someday';
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return array();
	}
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT id, tmdb_id, watched FROM ' . abh_library_table() . ' WHERE user_id = %d AND queued = 1',
			$user_id
		),
		ARRAY_A
	);
	$ids = array();
	foreach ( (array) $rows as $row ) {
		$id      = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$watched = ! empty( $row['watched'] ) && (int) $row['watched'] === 1;
		if ( $id < 1 ) {
			continue;
		}
		if ( $shelf === 'watched' ) {
			if ( $watched ) {
				$ids[] = $id;
			}
			continue;
		}
		if ( $watched ) {
			continue;
		}
		$origin = function_exists( 'abh_library_queue_origin_get' )
			? abh_library_queue_origin_get( $user_id, isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '' )
			: '';
		if ( $origin === '' || $origin === 'someday' ) {
			$ids[] = $id;
		}
	}
	return $ids;
}

function abh_library_queue_items( $user_id, $limit = 0 ) {
	$user_id = (int) $user_id;
	$limit   = $limit > 0 ? $limit : ( defined( 'ABH_LIBRARY_QUEUE_LIMIT' ) ? ABH_LIBRARY_QUEUE_LIMIT : 4 );
	if ( $user_id < 1 || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	abh_library_heal_ephemeral_queue_once( $user_id );
	abh_library_heal_picks_queue_origin( $user_id );
	$data  = abh_library_query(
		array(
			'user_id'  => $user_id,
			'watched'  => 'saved',
			'sort'     => 'queue',
			'page'     => 1,
			'per_page' => $limit,
		)
	);
	$out = array();
	foreach ( isset( $data['items'] ) ? (array) $data['items'] : array() as $row ) {
		$title = isset( $row['title'] ) ? (string) $row['title'] : 'Movie';
		$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
		$meta  = abh_library_put_back_meta( $row );
		$out[] = array(
			'id'             => (int) $row['id'],
			'title'          => $title,
			'year'           => $year,
			'poster'         => isset( $row['poster'] ) ? (string) $row['poster'] : '',
			'label'          => $year !== '' ? $title . ' (' . $year . ')' : $title,
			'put_back'       => $meta['put_back'],
			'put_back_label' => $meta['put_back_label'],
			'origin_label'   => $meta['origin_label'],
			'confirm'        => $meta['confirm'],
		);
	}
	return $out;
}

function abh_library_queue_front_pos( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return 0;
	}
	$min = $wpdb->get_var(
		$wpdb->prepare(
			'SELECT MIN(queue_pos) FROM ' . abh_library_table() . ' WHERE user_id = %d AND queued = 1',
			$user_id
		)
	);
	if ( $min === null ) {
		return 0;
	}
	return (int) $min - 1;
}

function abh_library_reorder_queue( $user_id, $ids ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return new WP_Error( 'abh_bad_request', 'Missing user.' );
	}
	$pos  = 0;
	$seen = array();
	foreach ( (array) $ids as $id ) {
		$id  = (int) $id;
		$row = $id ? abh_library_get( $id, $user_id ) : null;
		if ( ! $row || ! abh_library_row_queued( $row ) ) {
			continue;
		}
		$wpdb->update(
			abh_library_table(),
			array( 'queue_pos' => $pos ),
			array(
				'id'      => $id,
				'user_id' => $user_id,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);
		$seen[ $id ] = true;
		$pos++;
	}
	$rest_sql = 'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d AND queued = 1';
	$rest_ids = $seen
		? $wpdb->get_col( $wpdb->prepare( $rest_sql . ' AND id NOT IN (' . implode( ',', array_map( 'intval', array_keys( $seen ) ) ) . ') ORDER BY queue_pos ASC, created_at DESC, id DESC', $user_id ) )
		: $wpdb->get_col( $wpdb->prepare( $rest_sql . ' ORDER BY queue_pos ASC, created_at DESC, id DESC', $user_id ) );
	foreach ( (array) $rest_ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$wpdb->update(
			abh_library_table(),
			array( 'queue_pos' => $pos ),
			array(
				'id'      => $id,
				'user_id' => $user_id,
			),
			array( '%d' ),
			array( '%d', '%d' )
		);
		$pos++;
	}
	return $pos;
}

function abh_library_row_queued( $row ) {
	return is_array( $row ) && ! empty( $row['queued'] );
}

function abh_library_row_loved( $row ) {
	if ( ! is_array( $row ) ) {
		return false;
	}
	// Love is a watched heart. Someday Stack is unwatched, so the two cannot
	// light at once even if an older row still carries a rating or loved flag.
	if ( abh_library_row_watched( $row ) !== 1 ) {
		return false;
	}
	return ! empty( $row['loved'] );
}

function abh_library_row_has_journal( $row ) {
	if ( ! is_array( $row ) ) {
		return false;
	}
	if ( abh_library_row_watched( $row ) === 1 ) {
		return true;
	}
	if ( isset( $row['rating'] ) && (float) $row['rating'] >= 1 ) {
		return true;
	}
	$notes = isset( $row['notes'] ) ? trim( (string) $row['notes'] ) : '';
	if ( $notes !== '' ) {
		return true;
	}
	$at = isset( $row['watched_at'] ) ? trim( (string) $row['watched_at'] ) : '';
	if ( $at !== '' && $at !== '0000-00-00' && $at !== '0000-00-00 00:00:00' ) {
		return true;
	}
	if ( ! empty( $row['viewings'] ) && is_array( $row['viewings'] ) ) {
		foreach ( $row['viewings'] as $viewing ) {
			$date   = isset( $viewing['watched_at'] ) ? trim( (string) $viewing['watched_at'] ) : '';
			$format = isset( $viewing['format'] ) ? trim( (string) $viewing['format'] ) : '';
			$note   = isset( $viewing['note'] ) ? trim( (string) $viewing['note'] ) : '';
			if ( $date !== '' || $format !== '' || $note !== '' ) {
				return true;
			}
		}
	}
	return false;
}

function abh_library_row_watched( $row ) {
	if ( ! is_array( $row ) || ! array_key_exists( 'watched', $row ) || $row['watched'] === null || $row['watched'] === '' ) {
		return null;
	}
	return ( (int) $row['watched'] === 1 ) ? 1 : 0;
}

function abh_library_parse_watched( $value ) {
	if ( $value === null || $value === '' || $value === 'unset' ) {
		return null;
	}
	return abh_library_is_watched_value( $value ) ? 1 : 0;
}

function abh_library_watched_at_max_year() {
	// Journals can schedule viewings ahead; keep a few years of runway so a
	// December plan can land in the next calendar year (and a bit beyond).
	return (int) wp_date( 'Y' ) + 5;
}

function abh_library_sanitize_watched_at( $value ) {
	if ( $value === null || $value === false ) {
		return null;
	}
	$value = trim( (string) $value );
	if ( $value === '' || $value === '0000-00-00' ) {
		return null;
	}
	$max_year = abh_library_watched_at_max_year();
	$min_year = 1888;
	if ( preg_match( '/^(\d{4})$/', $value, $m ) ) {
		$y = (int) $m[1];
		if ( $y < $min_year || $y > $max_year ) {
			return null;
		}
		return sprintf( '%04d', $y );
	}
	if ( preg_match( '/^(\d{4})-(\d{2})$/', $value, $m ) ) {
		$y  = (int) $m[1];
		$mo = (int) $m[2];
		if ( $y < $min_year || $y > $max_year || $mo < 1 || $mo > 12 ) {
			return null;
		}
		return sprintf( '%04d-%02d', $y, $mo );
	}
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		$y  = (int) $m[1];
		$mo = (int) $m[2];
		$d  = (int) $m[3];
		if ( $y < $min_year || $y > $max_year || ! checkdate( $mo, $d, $y ) ) {
			return null;
		}
		return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
	}
	return null;
}

function abh_library_parse_watched_at_parts( $value ) {
	$date = abh_library_sanitize_watched_at( $value );
	if ( ! $date ) {
		return array(
			'year'  => '',
			'month' => '',
			'day'   => '',
		);
	}
	$bits = explode( '-', $date );
	return array(
		'year'  => isset( $bits[0] ) ? $bits[0] : '',
		'month' => isset( $bits[1] ) ? $bits[1] : '',
		'day'   => isset( $bits[2] ) ? $bits[2] : '',
	);
}

/**
 * IANA timezone for calendar "today": the browser cookie when valid, else the site.
 *
 * @return DateTimeZone
 */
function abh_library_viewer_timezone() {
	$raw = '';
	if ( isset( $_COOKIE['abh_tz'] ) && is_string( $_COOKIE['abh_tz'] ) ) {
		$raw = wp_unslash( $_COOKIE['abh_tz'] );
	}
	$raw = is_string( $raw ) ? trim( $raw ) : '';
	if ( $raw !== '' && in_array( $raw, timezone_identifiers_list(), true ) ) {
		try {
			return new DateTimeZone( $raw );
		} catch ( Exception $e ) {
			// Fall through to the site zone.
		}
	}
	return function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
}

/**
 * Today's date for schedule vs past (viewer timezone, else site).
 *
 * @param string $format DateTime format. Default Y-m-d.
 * @return string
 */
function abh_library_viewer_today( $format = 'Y-m-d' ) {
	$format = is_string( $format ) && $format !== '' ? $format : 'Y-m-d';
	try {
		return ( new DateTimeImmutable( 'now', abh_library_viewer_timezone() ) )->format( $format );
	} catch ( Exception $e ) {
		return function_exists( 'wp_date' ) ? (string) wp_date( $format ) : gmdate( $format );
	}
}

/**
 * True when a journal date is after today (viewer timezone).
 * Year-only / year-month use the coarsest bound that is still clearly upcoming.
 */
function abh_library_watched_at_is_future( $value ) {
	$date = abh_library_sanitize_watched_at( $value );
	if ( ! $date ) {
		return false;
	}
	if ( preg_match( '/^\d{4}$/', $date ) ) {
		return (int) $date > (int) abh_library_viewer_today( 'Y' );
	}
	if ( preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
		return $date > abh_library_viewer_today( 'Y-m' );
	}
	return $date > abh_library_viewer_today();
}

/**
 * True when a viewing date is still on or after today (active on the calendar).
 *
 * @param string $value
 * @return bool
 */
function abh_library_watched_at_is_active_or_future( $value ) {
	$date = abh_library_sanitize_watched_at( $value );
	if ( ! $date ) {
		return false;
	}
	if ( preg_match( '/^\d{4}$/', $date ) ) {
		return (int) $date >= (int) abh_library_viewer_today( 'Y' );
	}
	if ( preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
		return $date >= abh_library_viewer_today( 'Y-m' );
	}
	return $date >= abh_library_viewer_today();
}

/**
 * A schedule is a dated viewing saved before that date arrives.
 * Same-day logs are not schedules.
 *
 * @param string      $watched_at
 * @param string|null $created_at MySQL datetime or Y-m-d.
 * @return bool
 */
function abh_library_viewing_is_schedule( $watched_at, $created_at = null ) {
	$date = abh_library_sanitize_watched_at( $watched_at );
	if ( ! $date ) {
		return false;
	}
	if ( abh_library_watched_at_is_future( $date ) ) {
		return true;
	}
	$created_day = '';
	if ( is_string( $created_at ) && $created_at !== '' ) {
		$created_day = substr( $created_at, 0, 10 );
	}
	if ( $created_day === '' || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $created_day ) ) {
		return false;
	}
	return $created_day < $date;
}

/**
 * A planned date whose day has already passed. Not a watch — it stays in the
 * journal, but the calendar hides it unless Show past schedules is on.
 *
 * @param string      $watched_at
 * @param string|null $created_at
 * @return bool
 */
function abh_library_viewing_is_expired_schedule( $watched_at, $created_at = null ) {
	$date = abh_library_sanitize_watched_at( $watched_at );
	if ( ! $date || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return false;
	}
	if ( $date >= abh_library_viewer_today() ) {
		return false;
	}
	$created_day = '';
	if ( is_string( $created_at ) && $created_at !== '' ) {
		$created_day = substr( $created_at, 0, 10 );
	}
	if ( $created_day === '' || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $created_day ) ) {
		return false;
	}
	return $created_day < $date;
}

/**
 * Past unconfirmed schedules stay in the journal. The calendar hides them
 * unless the "Show past schedules" filter is on — nothing is deleted.
 *
 * @param int $user_id Unused; kept so existing callers stay valid.
 * @return int Always 0.
 */
function abh_library_expire_unconfirmed_schedules( $user_id = 0 ) {
	unset( $user_id );
	return 0;
}

/**
 * Full-date journal watches due today that were scheduled at least a day ahead.
 * Same-day "I watched it today" logs do not alert.
 *
 * @param int $user_id
 * @return array<int, array{library_id:int}>
 */
function abh_library_due_watches( $user_id = 0 ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return array();
	}
	abh_library_expire_unconfirmed_schedules( $user_id );
	$today     = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$cache_key = 'abh_due_watch_v3_' . $user_id . '_' . $today;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	// Advance-scheduled for today and still unconfirmed (Saw it not clicked).
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT l.id AS library_id
			FROM ' . abh_library_viewings_table() . ' v
			INNER JOIN ' . abh_library_table() . ' l ON l.id = v.library_id
			WHERE l.user_id = %d
				AND v.watched_at = %s
				AND DATE(v.created_at) < v.watched_at
				AND (l.watched IS NULL OR l.watched != 1)
			ORDER BY v.id ASC',
			$user_id,
			$today
		),
		ARRAY_A
	);
	$out  = array();
	$seen = array();
	foreach ( (array) $rows as $row ) {
		$library_id = (int) $row['library_id'];
		if ( $library_id < 1 || isset( $seen[ $library_id ] ) ) {
			continue;
		}
		$seen[ $library_id ] = true;
		$out[]               = array( 'library_id' => $library_id );
	}
	set_transient( $cache_key, $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

/**
 * @param int $user_id
 * @return int
 */
function abh_library_due_watch_count( $user_id = 0 ) {
	return count( abh_library_due_watches( $user_id ) );
}

/**
 * Drop the due-watch header cache after journal dates change.
 *
 * @param int $user_id
 */
function abh_library_bust_due_watch_count( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 ) {
		return;
	}
	$today = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	delete_transient( 'abh_due_watch_' . $user_id . '_' . $today );
	delete_transient( 'abh_due_watch_v2_' . $user_id . '_' . $today );
	delete_transient( 'abh_due_watch_v3_' . $user_id . '_' . $today );
}

function abh_library_format_watched_at( $value, $compact = false ) {
	$date = abh_library_sanitize_watched_at( $value );
	if ( ! $date ) {
		return '';
	}
	if ( preg_match( '/^\d{4}$/', $date ) ) {
		$label = $date;
	} elseif ( preg_match( '/^(\d{4})-(\d{2})$/', $date, $m ) ) {
		$ts = strtotime( $date . '-01 12:00:00' );
		if ( ! $ts ) {
			return $date;
		}
		$label = date_i18n( $compact ? 'M Y' : 'F Y', $ts );
	} else {
		$ts = strtotime( $date . ' 12:00:00' );
		if ( ! $ts ) {
			return '';
		}
		$label = date_i18n( $compact ? 'M j, Y' : 'F j, Y', $ts );
	}
	if ( $label !== '' && abh_library_watched_at_is_future( $date ) ) {
		return 'Scheduled: ' . $label;
	}
	return $label;
}

function abh_library_format_added_at( $value, $compact = false ) {
	$value = trim( (string) $value );
	if ( $value === '' || $value === '0000-00-00 00:00:00' || $value === '0000-00-00' ) {
		return '';
	}
	$ts = strtotime( $value );
	if ( ! $ts ) {
		return '';
	}
	return date_i18n( $compact ? 'M j, Y' : 'F j, Y', $ts );
}

function abh_library_viewings_table_ready() {
	global $wpdb;
	$table = abh_library_viewings_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	return $found === $table;
}

function abh_library_install_viewings_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_library_viewings_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		library_id bigint(20) unsigned NOT NULL,
		watched_at varchar(10) DEFAULT NULL,
		format varchar(80) NOT NULL DEFAULT '',
		note varchar(160) NOT NULL DEFAULT '',
		sort_order smallint(5) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY library_id (library_id),
		KEY watched_at (watched_at)
	) {$charset};";
	dbDelta( $sql );
	abh_library_ensure_partial_watched_at();
	return abh_library_viewings_table_ready();
}

function abh_library_note_parts_raw( $notes ) {
	$text = trim( (string) $notes );
	if ( $text !== '' && function_exists( 'abh_unwrap_notes' ) ) {
		$text = trim( abh_unwrap_notes( $text ) );
	}
	if ( $text === '' ) {
		return array();
	}
	$parts = preg_split( "/\n\n+/", $text );
	return is_array( $parts ) ? array_values( array_filter( array_map( 'trim', $parts ) ) ) : array();
}

/**
 * Pull a watch-slot marker off one stored note part.
 *
 * `@abh-watch DATE|FORMAT[|N] text` pins the note after that viewing.
 * `@abh-watch ^ text` pins it before the first viewing. Unmarked parts sit
 * after every watch date, which is the default layout.
 *
 * @param string $part One blank-line-separated note blob.
 * @return array{key:string,text:string}|null
 */
function abh_library_parse_journal_note_part( $part ) {
	$part = trim( (string) $part );
	if ( $part === '' ) {
		return null;
	}
	if ( preg_match( '/^@abh-watch (\S+)(?: ([\s\S]*))?$/u', $part, $m ) ) {
		$text = isset( $m[2] ) ? trim( (string) $m[2] ) : '';
		if ( $text === '' ) {
			return null;
		}
		return array(
			'key'  => abh_library_canonical_watch_key( (string) $m[1] ),
			'text' => $text,
		);
	}
	return array(
		'key'  => '',
		'text' => $part,
	);
}

function abh_library_parse_journal_notes( $notes ) {
	$out = array();
	foreach ( abh_library_note_parts_raw( $notes ) as $part ) {
		$parsed = abh_library_parse_journal_note_part( $part );
		if ( $parsed ) {
			$out[] = $parsed;
		}
	}
	return $out;
}

function abh_library_watch_base( $viewing ) {
	$date   = isset( $viewing['watched_at'] ) ? (string) $viewing['watched_at'] : '';
	$format = abh_library_canonical_format_label( isset( $viewing['format'] ) ? $viewing['format'] : '' );
	return $date . '|' . rawurlencode( $format );
}

function abh_library_watch_key( $viewing, $occurrence ) {
	$base       = abh_library_watch_base( $viewing );
	$occurrence = (int) $occurrence;
	return $occurrence > 0 ? $base . '|' . $occurrence : $base;
}

function abh_library_split_note_parts( $notes ) {
	$parts = array();
	foreach ( abh_library_parse_journal_notes( $notes ) as $part ) {
		if ( $part['text'] !== '' ) {
			$parts[] = $part['text'];
		}
	}
	return $parts;
}

function abh_library_join_note_parts( $parts ) {
	$parts = array_values( array_filter( array_map( 'trim', (array) $parts ) ) );
	return implode( "\n\n", $parts );
}

function abh_library_absorb_note_parts( $notes, $incoming ) {
	$have = abh_library_split_note_parts( $notes );
	foreach ( (array) $incoming as $part ) {
		$part = trim( (string) $part );
		if ( $part === '' || in_array( $part, $have, true ) ) {
			continue;
		}
		$have[] = $part;
	}
	$joined = abh_library_join_note_parts( $have );
	return function_exists( 'abh_library_sanitize_notes' ) ? abh_library_sanitize_notes( $joined ) : $joined;
}

function abh_library_serialize_journal_notes( $parts ) {
	$chunks = array();
	foreach ( (array) $parts as $part ) {
		$text = isset( $part['text'] ) ? trim( (string) $part['text'] ) : '';
		if ( $text === '' ) {
			continue;
		}
		$key = isset( $part['key'] ) ? (string) $part['key'] : '';
		$chunks[] = ( $key === '' ) ? $text : ( '@abh-watch ' . $key . ' ' . $text );
	}
	$joined = implode( "\n\n", $chunks );
	return function_exists( 'abh_library_sanitize_notes' ) ? abh_library_sanitize_notes( $joined ) : $joined;
}

/**
 * Drop @abh-watch pins for deleted watches so those notes stay as standalone rows.
 *
 * @param string   $notes
 * @param string[] $keys
 * @return string
 */
function abh_library_unpin_notes_for_watch_keys( $notes, $keys ) {
	$keys = array_values( array_filter( array_map( 'strval', (array) $keys ) ) );
	if ( ! $keys ) {
		return (string) $notes;
	}
	$drop = array_fill_keys( $keys, true );
	$next = array();
	foreach ( abh_library_parse_journal_notes( $notes ) as $part ) {
		$key = isset( $part['key'] ) ? (string) $part['key'] : '';
		if ( $key !== '' && $key !== '^' && isset( $drop[ $key ] ) ) {
			$part['key'] = '';
		}
		$next[] = $part;
	}
	return abh_library_serialize_journal_notes( $next );
}

function abh_library_append_standalone_notes( $notes, $incoming ) {
	$parts = abh_library_parse_journal_notes( $notes );
	$have  = array();
	foreach ( $parts as $part ) {
		if ( ! empty( $part['text'] ) ) {
			$have[] = $part['text'];
		}
	}
	foreach ( (array) $incoming as $text ) {
		$text = trim( (string) $text );
		if ( $text === '' || in_array( $text, $have, true ) ) {
			continue;
		}
		$parts[] = array(
			'key'  => '',
			'text' => $text,
		);
		$have[]  = $text;
	}
	return abh_library_serialize_journal_notes( $parts );
}

/**
 * On Saw it → Someday, keep scheduled viewings and drop past watch dates.
 *
 * @param array $viewings
 * @return array{keep:array,drop_keys:array,drop_notes:array}
 */
function abh_library_partition_viewings_on_unwatch( $viewings ) {
	$keep       = array();
	$drop_keys  = array();
	$drop_notes = array();
	$seen       = array();
	foreach ( (array) $viewings as $viewing ) {
		$base = abh_library_watch_base( $viewing );
		$occ  = isset( $seen[ $base ] ) ? (int) $seen[ $base ] : 0;
		$seen[ $base ] = $occ + 1;
		$key     = $occ > 0 ? $base . '|' . $occ : $base;
		$at      = isset( $viewing['watched_at'] ) ? $viewing['watched_at'] : '';
		$created = isset( $viewing['created_at'] ) ? $viewing['created_at'] : null;
		$keep_row = function_exists( 'abh_library_viewing_is_schedule' )
			&& abh_library_viewing_is_schedule( $at, $created );
		if ( $keep_row ) {
			$keep[] = $viewing;
			continue;
		}
		if ( $key !== '' && $key !== '|' ) {
			$drop_keys[] = $key;
		}
		$note = isset( $viewing['note'] ) ? trim( (string) $viewing['note'] ) : '';
		if ( $note !== '' ) {
			$drop_notes[] = $note;
		}
	}
	return array(
		'keep'       => $keep,
		'drop_keys'  => $drop_keys,
		'drop_notes' => $drop_notes,
	);
}

/**
 * Move leftover per-viewing text into the journal repeater, then blank the
 * viewing note column. Date and format stay on the viewing row.
 */
function abh_library_fold_viewing_notes_into_journal() {
	global $wpdb;
	if ( get_option( 'abh_library_viewing_notes_folded' ) ) {
		return;
	}
	if ( ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return;
	}
	$vtable = abh_library_viewings_table();
	$ids    = $wpdb->get_col( "SELECT DISTINCT library_id FROM {$vtable} WHERE note IS NOT NULL AND TRIM(note) <> ''" );
	foreach ( (array) $ids as $library_id ) {
		abh_library_fold_viewing_notes_for_id( (int) $library_id );
	}
	update_option( 'abh_library_viewing_notes_folded', 1, true );
}

/**
 * Flatten a stored journal into unpinned note rows, keeping URLs intact.
 *
 * Video URLs stay embeddable; ordinary http(s)/www URLs stay linkifiable.
 *
 * @param string $raw Stored notes.
 * @return string
 */
function abh_library_plain_unpinned_notes( $raw ) {
	$raw = (string) $raw;
	if ( function_exists( 'abh_unwrap_notes' ) ) {
		$raw = abh_unwrap_notes( $raw );
	}
	$texts = array();
	foreach ( abh_library_parse_journal_notes( $raw ) as $part ) {
		if ( ! empty( $part['text'] ) ) {
			$texts[] = $part['text'];
		}
	}
	return abh_library_join_note_parts( $texts );
}

/**
 * Live journals never pinned a note to a watch. Strip `@abh-watch` markers
 * so dates stay grouped in order, then notes in stored (creation) order.
 * Members can drag a note later if they want it beside a date.
 */
function abh_library_detach_legacy_journal_notes() {
	global $wpdb;
	if ( get_option( 'abh_library_notes_detached', '' ) === '1' ) {
		return;
	}
	if ( ! abh_library_table_ready() ) {
		return;
	}
	$table = abh_library_table();
	$rows  = $wpdb->get_results(
		"SELECT id, notes FROM {$table} WHERE notes IS NOT NULL AND TRIM(notes) <> '' AND (notes LIKE '%@abh-watch%' OR notes LIKE '%<%')",
		ARRAY_A
	);
	foreach ( (array) $rows as $row ) {
		$id  = (int) $row['id'];
		$raw = isset( $row['notes'] ) ? (string) $row['notes'] : '';
		if ( $id < 1 || $raw === '' ) {
			continue;
		}
		$next = abh_library_plain_unpinned_notes( $raw );
		if ( $next === $raw ) {
			continue;
		}
		$wpdb->update(
			$table,
			array(
				'notes'      => $next,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}
	update_option( 'abh_library_notes_detached', '1', true );
}

function abh_library_fold_viewing_notes_for_id( $library_id, $viewings = null ) {
	global $wpdb;
	$library_id = (int) $library_id;
	if ( $library_id < 1 ) {
		return is_array( $viewings ) ? $viewings : array();
	}
	if ( ! is_array( $viewings ) ) {
		$viewings = abh_library_viewings_for_row( $library_id );
	}
	$picked = array();
	foreach ( $viewings as $i => $viewing ) {
		$note = isset( $viewing['note'] ) ? trim( (string) $viewing['note'] ) : '';
		if ( $note !== '' ) {
			$picked[] = $note;
		}
		$viewings[ $i ]['note'] = '';
	}
	if ( ! $picked ) {
		return $viewings;
	}
	$current = (string) $wpdb->get_var(
		$wpdb->prepare( 'SELECT notes FROM ' . abh_library_table() . ' WHERE id = %d', $library_id )
	);
	$wpdb->update(
		abh_library_table(),
		array(
			'notes'      => abh_library_absorb_note_parts( $current, $picked ),
			'updated_at' => current_time( 'mysql' ),
		),
		array( 'id' => $library_id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . abh_library_viewings_table() . ' SET note = %s WHERE library_id = %d AND TRIM(note) <> %s', '', $library_id, '' ) );
	return $viewings;
}

function abh_library_sanitize_viewing_note( $value ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );
	$value = preg_replace( '/\s+/u', ' ', $value );
	$value = is_string( $value ) ? $value : '';
	$max   = 140;
	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		if ( mb_strlen( $value ) > $max ) {
			$value = mb_substr( $value, 0, $max );
		}
	} elseif ( strlen( $value ) > $max ) {
		$value = substr( $value, 0, $max );
	}
	return $value;
}

function abh_library_sanitize_viewing_format( $value, $other = '' ) {
	$value = abh_library_canonical_format_label( $value );
	$other = abh_library_canonical_format_label( $other );
	$standard = array_flip( abh_library_standard_formats() );
	if ( $value === '' || $value === 'other_6' ) {
		return $other !== '' ? $other : '';
	}
	if ( $value === 'Other' ) {
		return 'Other';
	}
	if ( isset( $standard[ $value ] ) ) {
		return $value;
	}
	if ( strlen( $value ) > 80 ) {
		$value = substr( $value, 0, 80 );
	}
	return $value;
}

function abh_library_normalize_viewings( $value ) {
	if ( is_string( $value ) && $value !== '' ) {
		$try = json_decode( $value, true );
		$value = is_array( $try ) ? $try : array();
	}
	if ( ! is_array( $value ) ) {
		return array();
	}
	$out = array();
	foreach ( $value as $item ) {
		if ( ! is_array( $item ) ) {
			continue;
		}
		$date = null;
		if ( isset( $item['watched_at'] ) || isset( $item['date'] ) ) {
			$date = abh_library_sanitize_watched_at( isset( $item['watched_at'] ) ? $item['watched_at'] : $item['date'] );
		} elseif ( isset( $item['year'] ) && (string) $item['year'] !== '' ) {
			$composed = (string) $item['year'];
			if ( ! empty( $item['month'] ) ) {
				$composed .= '-' . sprintf( '%02d', (int) $item['month'] );
				if ( ! empty( $item['day'] ) ) {
					$composed .= '-' . sprintf( '%02d', (int) $item['day'] );
				}
			}
			$date = abh_library_sanitize_watched_at( $composed );
		}
		$format = abh_library_sanitize_viewing_format(
			isset( $item['format'] ) ? $item['format'] : '',
			isset( $item['format_other'] ) ? $item['format_other'] : ''
		);
		$note = abh_library_sanitize_viewing_note( isset( $item['note'] ) ? $item['note'] : ( isset( $item['notes'] ) ? $item['notes'] : '' ) );
		if ( $date === null && $format === '' && $note === '' ) {
			continue;
		}
		$out[] = array(
			'watched_at' => $date,
			'format'     => $format,
			'note'       => $note,
		);
	}
	usort(
		$out,
		function ( $a, $b ) {
			$ad = $a['watched_at'] ? $a['watched_at'] : '0000-00-00';
			$bd = $b['watched_at'] ? $b['watched_at'] : '0000-00-00';
			if ( $ad === $bd ) {
				return strcmp( (string) $a['format'], (string) $b['format'] );
			}
			// Newest date first so the journal timeline reads top-down.
			return strcmp( $bd, $ad );
		}
	);
	return array_values( $out );
}

function abh_library_viewings_for_row( $library_id ) {
	global $wpdb;
	$library_id = (int) $library_id;
	if ( $library_id < 1 || ! abh_library_viewings_table_ready() ) {
		return array();
	}
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT id, watched_at, format, note, sort_order, created_at FROM ' . abh_library_viewings_table() . ' WHERE library_id = %d ORDER BY watched_at DESC, sort_order ASC, id DESC',
			$library_id
		),
		ARRAY_A
	);
	$out = array();
	foreach ( (array) $rows as $row ) {
		$out[] = array(
			'id'         => (int) $row['id'],
			'watched_at' => abh_library_sanitize_watched_at( $row['watched_at'] ),
			'format'     => abh_library_sanitize_viewing_format( $row['format'] ),
			'note'       => abh_library_sanitize_viewing_note( isset( $row['note'] ) ? $row['note'] : '' ),
			'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
		);
	}
	return $out;
}

function abh_library_formats_from_viewings( $viewings ) {
	$formats = array();
	foreach ( (array) $viewings as $viewing ) {
		$format = isset( $viewing['format'] ) ? trim( (string) $viewing['format'] ) : '';
		if ( $format !== '' ) {
			$formats[] = $format;
		}
	}
	return abh_library_normalize_formats( $formats );
}

function abh_library_latest_watched_at( $viewings ) {
	$latest = null;
	foreach ( (array) $viewings as $viewing ) {
		$date = isset( $viewing['watched_at'] ) ? abh_library_sanitize_watched_at( $viewing['watched_at'] ) : null;
		if ( ! $date ) {
			continue;
		}
		if ( $latest === null || strcmp( $date, $latest ) > 0 ) {
			$latest = $date;
		}
	}
	return $latest;
}

function abh_library_replace_viewings( $library_id, $viewings ) {
	global $wpdb;
	$library_id = (int) $library_id;
	if ( $library_id < 1 ) {
		return new WP_Error( 'abh_bad_request', 'Missing library entry.' );
	}
	if ( ! abh_library_viewings_table_ready() && ! abh_library_install_viewings_table() ) {
		return new WP_Error( 'abh_library_viewings', 'Viewings table is unavailable.' );
	}
	$viewings = abh_library_normalize_viewings( $viewings );
	// Keep the earliest created_at per watched_at so a later journal edit does
	// not erase "scheduled in advance" for the header alert.
	$prev_created = array();
	$old_rows     = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT watched_at, created_at FROM ' . abh_library_viewings_table() . ' WHERE library_id = %d',
			$library_id
		),
		ARRAY_A
	);
	foreach ( (array) $old_rows as $old ) {
		$key = isset( $old['watched_at'] ) ? (string) $old['watched_at'] : '';
		if ( $key === '' || empty( $old['created_at'] ) ) {
			continue;
		}
		if ( ! isset( $prev_created[ $key ] ) || (string) $old['created_at'] < $prev_created[ $key ] ) {
			$prev_created[ $key ] = (string) $old['created_at'];
		}
	}
	$wpdb->delete( abh_library_viewings_table(), array( 'library_id' => $library_id ), array( '%d' ) );
	$now = current_time( 'mysql' );
	foreach ( $viewings as $i => $viewing ) {
		$watched_at  = ! empty( $viewing['watched_at'] ) ? $viewing['watched_at'] : null;
		$created_at  = ( $watched_at && isset( $prev_created[ $watched_at ] ) ) ? $prev_created[ $watched_at ] : $now;
		$ok = $wpdb->insert(
			abh_library_viewings_table(),
			array(
				'library_id' => $library_id,
				'watched_at' => $watched_at,
				'format'     => $viewing['format'],
				'note'       => isset( $viewing['note'] ) ? $viewing['note'] : '',
				'sort_order' => (int) $i,
				'created_at' => $created_at,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'abh_viewings_failed', $wpdb->last_error ? $wpdb->last_error : 'Could not save viewings.' );
		}
	}
	$user_id = (int) $wpdb->get_var(
		$wpdb->prepare( 'SELECT user_id FROM ' . abh_library_table() . ' WHERE id = %d', $library_id )
	);
	if ( $user_id > 0 && function_exists( 'abh_library_bust_due_watch_count' ) ) {
		abh_library_bust_due_watch_count( $user_id );
	}
	return $viewings;
}

/**
 * Stamp a year-only watch date onto an undated Saw it row, keeping other logs.
 *
 * @param int    $user_id  Member.
 * @param int    $entry_id Library row id.
 * @param string $year     Four-digit year, year-month, or empty to clear.
 * @param string $from     Optional current watched_at of the chip being moved.
 * @return array|WP_Error Saved library row.
 */
function abh_library_assign_watch_year( $user_id, $entry_id, $year, $from = '' ) {
	$user_id  = (int) $user_id;
	$entry_id = (int) $entry_id;
	$raw      = is_string( $year ) ? trim( $year ) : '';
	$clear    = ( $raw === '' );
	$year     = $clear
		? ''
		: ( function_exists( 'abh_library_sanitize_watched_at' ) ? abh_library_sanitize_watched_at( $raw ) : preg_replace( '/[^0-9]/', '', $raw ) );
	$from     = is_string( $from ) ? trim( $from ) : '';
	if ( $from !== '' && function_exists( 'abh_library_sanitize_watched_at' ) ) {
		$from_clean = abh_library_sanitize_watched_at( $from );
		$from       = is_string( $from_clean ) ? $from_clean : '';
	}
	if ( $user_id < 1 || $entry_id < 1 ) {
		return new WP_Error( 'abh_bad_request', 'Pick a year.' );
	}
	$ok_target = is_string( $year ) && ( preg_match( '/^\d{4}$/', $year ) || preg_match( '/^\d{4}-\d{2}$/', $year ) || preg_match( '/^\d{4}-\d{2}-\d{2}$/', $year ) );
	if ( ! $clear && ! $ok_target ) {
		return new WP_Error( 'abh_bad_request', 'Pick a year.' );
	}
	$row = abh_library_get( $entry_id, $user_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Journal entry not found.' );
	}
	$viewings = function_exists( 'abh_library_viewings_for_row' ) ? abh_library_viewings_for_row( $entry_id ) : array();
	$loose    = static function ( $at ) {
		return $at === '' || (bool) preg_match( '/^\d{4}$/', $at ) || (bool) preg_match( '/^\d{4}-\d{2}$/', $at );
	};
	$hit      = false;
	foreach ( $viewings as $i => $viewing ) {
		$at = isset( $viewing['watched_at'] ) ? (string) $viewing['watched_at'] : '';
		if ( $clear ) {
			if ( $from !== '' ) {
				if ( $at === $from ) {
					$viewings[ $i ]['watched_at'] = '';
					$hit                          = true;
					break;
				}
				continue;
			}
			if ( preg_match( '/^\d{4}$/', $at ) ) {
				$viewings[ $i ]['watched_at'] = '';
				$hit                          = true;
				break;
			}
			continue;
		}
		if ( $from !== '' ) {
			if ( $at === $from ) {
				$viewings[ $i ]['watched_at'] = $year;
				$hit                          = true;
				break;
			}
			continue;
		}
		if ( $at === '' ) {
			$viewings[ $i ]['watched_at'] = $year;
			$hit                          = true;
			break;
		}
	}
	if ( ! $hit && ! $clear ) {
		foreach ( $viewings as $i => $viewing ) {
			$at = isset( $viewing['watched_at'] ) ? (string) $viewing['watched_at'] : '';
			if ( ! $loose( $at ) ) {
				continue;
			}
			$viewings[ $i ]['watched_at'] = $year;
			$hit                          = true;
			break;
		}
	}
	if ( ! $hit && $clear ) {
		return $row;
	}
	if ( ! $hit ) {
		$viewings[] = array(
			'watched_at' => $year,
			'format'     => '',
			'note'       => '',
		);
	}
	return abh_library_save(
		$user_id,
		array(
			'tmdb_id'  => isset( $row['tmdb_id'] ) ? $row['tmdb_id'] : '',
			'watched'  => 1,
			'viewings' => $viewings,
		)
	);
}

function abh_library_delete_viewings_for_row( $library_id ) {
	global $wpdb;
	$library_id = (int) $library_id;
	if ( $library_id < 1 || ! abh_library_viewings_table_ready() ) {
		return;
	}
	$user_id = (int) $wpdb->get_var(
		$wpdb->prepare( 'SELECT user_id FROM ' . abh_library_table() . ' WHERE id = %d', $library_id )
	);
	$wpdb->delete( abh_library_viewings_table(), array( 'library_id' => $library_id ), array( '%d' ) );
	if ( $user_id > 0 && function_exists( 'abh_library_bust_due_watch_count' ) ) {
		abh_library_bust_due_watch_count( $user_id );
	}
}

function abh_library_migrate_legacy_viewings() {
	global $wpdb;
	if ( ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return;
	}
	if ( get_option( 'abh_library_viewings_migrated', 0 ) ) {
		return;
	}
	$table = abh_library_table();
	$rows  = $wpdb->get_results( "SELECT id, watched, watched_at, formats FROM {$table}", ARRAY_A );
	foreach ( (array) $rows as $row ) {
		$id = (int) $row['id'];
		if ( $id < 1 ) {
			continue;
		}
		$existing = abh_library_viewings_for_row( $id );
		if ( $existing ) {
			continue;
		}
		$date    = abh_library_sanitize_watched_at( isset( $row['watched_at'] ) ? $row['watched_at'] : null );
		$formats = abh_library_normalize_formats( isset( $row['formats'] ) ? $row['formats'] : array() );
		$viewings = array();
		if ( $formats ) {
			foreach ( $formats as $format ) {
				$viewings[] = array(
					'watched_at' => $date,
					'format'     => $format,
				);
			}
		} elseif ( $date || ! empty( $row['watched'] ) ) {
			$viewings[] = array(
				'watched_at' => $date,
				'format'     => '',
			);
		}
		if ( $viewings ) {
			abh_library_replace_viewings( $id, $viewings );
		}
	}
	update_option( 'abh_library_viewings_migrated', 1, true );
}

function abh_library_decode_row( $row ) {
	if ( ! $row ) {
		return null;
	}
	$row             = (array) $row;
	$row['id']       = (int) $row['id'];
	$row['user_id']  = (int) $row['user_id'];
	$row['tmdb_id']  = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $row['tmdb_id'] ) : preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] );
	$row['movie_post_id'] = ! empty( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$row['rating']   = abh_library_sanitize_rating( isset( $row['rating'] ) ? $row['rating'] : null );
	$row['notes']    = isset( $row['notes'] ) ? (string) $row['notes'] : '';
	$row['watched'] = abh_library_row_watched( $row );
	if ( ! empty( $row['user_id'] ) ) {
		abh_library_expire_unconfirmed_schedules( (int) $row['user_id'] );
	}
	$row['viewings'] = abh_library_viewings_for_row( $row['id'] );
	if ( ! $row['viewings'] ) {
		// Legacy fallback before migration finishes.
		$date    = abh_library_sanitize_watched_at( isset( $row['watched_at'] ) ? $row['watched_at'] : null );
		$formats = abh_library_normalize_formats( isset( $row['formats'] ) ? $row['formats'] : array() );
		if ( $formats ) {
			foreach ( $formats as $format ) {
				$row['viewings'][] = array(
					'watched_at' => $date,
					'format'     => $format,
				);
			}
		} elseif ( $date && $row['watched'] ) {
			$row['viewings'][] = array(
				'watched_at' => $date,
				'format'     => '',
			);
		}
	}
	$row['formats']    = abh_library_formats_from_viewings( $row['viewings'] );
	$row['watched_at'] = abh_library_latest_watched_at( $row['viewings'] );
	if ( ! $row['watched'] ) {
		$row['watched_at'] = null;
	}
	return $row;
}

function abh_library_get( $id, $user_id = 0 ) {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return null;
	}
	$id = (int) $id;
	if ( $id < 1 ) {
		return null;
	}
	if ( $user_id > 0 ) {
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . abh_library_table() . ' WHERE id = %d AND user_id = %d LIMIT 1',
				$id,
				$user_id
			),
			ARRAY_A
		);
	} else {
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . abh_library_table() . ' WHERE id = %d LIMIT 1',
				$id
			),
			ARRAY_A
		);
	}
	return abh_library_decode_row( $row );
}

function abh_library_get_by_tmdb( $user_id, $tmdb_id ) {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return null;
	}
	$user_id = (int) $user_id;
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	if ( $user_id < 1 || $tmdb_id === '' ) {
		return null;
	}
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT * FROM ' . abh_library_table() . ' WHERE user_id = %d AND tmdb_id = %s LIMIT 1',
			$user_id,
			$tmdb_id
		),
		ARRAY_A
	);
	return abh_library_decode_row( $row );
}

function abh_library_ids_for_tmdb( $user_id, $tmdb_id ) {
	$row = abh_library_get_by_tmdb( $user_id, $tmdb_id );
	return $row ? array( (int) $row['id'] ) : array();
}

function abh_library_tmdb_from_path( $path ) {
	$path = (string) $path;
	if ( function_exists( 'abh_tmdb_from_movie_path' ) ) {
		$tmdb = abh_tmdb_from_movie_path( $path );
		if ( $tmdb !== '' ) {
			return $tmdb;
		}
	} elseif ( preg_match( '#/movie/([0-9]+)#', $path, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '#/entry/([0-9]+)#', $path, $m ) && is_user_logged_in() ) {
		$row = abh_library_get( (int) $m[1], get_current_user_id() );
		return $row && ! empty( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	}
	return '';
}

function abh_library_resolve_movie_post_id( $tmdb_id ) {
	if ( function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		return (int) abh_movie_post_id_from_tmdb( $tmdb_id );
	}
	$by_path = get_page_by_path( $tmdb_id, OBJECT, 'movie' );
	return $by_path ? (int) $by_path->ID : 0;
}

function abh_library_save( $user_id, $data ) {
	global $wpdb;
	if ( ! abh_library_table_ready() && ! abh_library_install_table() ) {
		return new WP_Error( 'abh_library_table', 'Library table is unavailable.' );
	}
	$user_id = (int) $user_id;
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( isset( $data['tmdb_id'] ) ? $data['tmdb_id'] : '' ) : preg_replace( '/[^0-9]/', '', (string) ( isset( $data['tmdb_id'] ) ? $data['tmdb_id'] : '' ) );
	if ( $user_id < 1 || $tmdb_id === '' ) {
		return new WP_Error( 'abh_bad_request', 'Missing user or TMDB id.' );
	}
	$now     = current_time( 'mysql' );
	$existing = abh_library_get_by_tmdb( $user_id, $tmdb_id );
	$post_id  = isset( $data['movie_post_id'] ) ? (int) $data['movie_post_id'] : 0;
	if ( $post_id < 1 ) {
		$post_id = abh_library_resolve_movie_post_id( $tmdb_id );
	}
	$watched = array_key_exists( 'watched', $data )
		? abh_library_parse_watched( $data['watched'] )
		: ( $existing ? abh_library_row_watched( $existing ) : null );
	// Next Up (queued) and Watched (watched) can overlap: a film already seen
	// can still sit in the rewatch queue. Someday is unwatched and unqueued.
	// Callers that mean "leave the queue" pass queued=0; Someday passes both 0.
	$queued = array_key_exists( 'queued', $data )
		? ( ! empty( $data['queued'] ) ? 1 : 0 )
		: ( $existing ? ( abh_library_row_queued( $existing ) ? 1 : 0 ) : ( $watched === null ? 1 : 0 ) );
	$loved = array_key_exists( 'loved', $data )
		? ( ! empty( $data['loved'] ) ? 1 : 0 )
		: ( $existing && function_exists( 'abh_library_row_loved' ) && abh_library_row_loved( $existing ) ? 1 : 0 );
	if ( $watched !== 1 ) {
		$loved = 0;
	}
	$was_queued = $existing && function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $existing );
	if ( array_key_exists( 'queue_pos', $data ) ) {
		$queue_pos = (int) $data['queue_pos'];
	} elseif ( $queued && $was_queued && isset( $existing['queue_pos'] ) ) {
		$queue_pos = (int) $existing['queue_pos'];
	} elseif ( $queued ) {
		$queue_pos = abh_library_queue_front_pos( $user_id );
	} else {
		$queue_pos = $existing && isset( $existing['queue_pos'] ) ? (int) $existing['queue_pos'] : 0;
	}

	$was_watched = $existing && (int) abh_library_row_watched( $existing ) === 1;
	$now_someday = ( $watched === 0 ) && ! $queued;
	// Unclick Saw it (stay in Next Up or move to Someday): drop past watch dates.
	$leave_saw_to_someday = $was_watched && $watched === 0;

	$viewings = null;
	$leave_saw_drop_keys  = array();
	$leave_saw_drop_notes = array();
	if ( array_key_exists( 'viewings', $data ) ) {
		// Explicit list wins, including [] to clear. Someday rows may still
		// hold schedules; Saw it → Someday drops past watch dates only.
		$viewings = abh_library_normalize_viewings( $data['viewings'] );
	} elseif ( array_key_exists( 'watched_at', $data ) || array_key_exists( 'formats', $data ) ) {
		// Legacy single-date / formats payload → one viewing per format.
		$date    = array_key_exists( 'watched_at', $data )
			? abh_library_sanitize_watched_at( $data['watched_at'] )
			: ( $existing && ! empty( $existing['watched_at'] ) ? abh_library_sanitize_watched_at( $existing['watched_at'] ) : null );
		$formats = array_key_exists( 'formats', $data )
			? abh_library_normalize_formats( $data['formats'] )
			: ( $existing ? abh_library_normalize_formats( $existing['formats'] ) : array() );
		$viewings = array();
		if ( $formats ) {
			foreach ( $formats as $format ) {
				$viewings[] = array(
					'watched_at' => $date,
					'format'     => $format,
				);
			}
		} elseif ( $date ) {
			$viewings[] = array(
				'watched_at' => $date,
				'format'     => '',
			);
		}
	}
	if ( $leave_saw_to_someday ) {
		if ( ! empty( $data['clear_journal'] ) ) {
			$viewings = array();
		} else {
			$from = is_array( $viewings ) ? $viewings : array();
			if ( ! $from ) {
				if ( $existing && ! empty( $existing['viewings'] ) && is_array( $existing['viewings'] ) ) {
					$from = $existing['viewings'];
				} elseif ( $existing ) {
					$from = abh_library_viewings_for_row( (int) $existing['id'] );
				}
			}
			$split                = abh_library_partition_viewings_on_unwatch( $from );
			$viewings             = $split['keep'];
			$leave_saw_drop_keys  = $split['drop_keys'];
			$leave_saw_drop_notes = $split['drop_notes'];
		}
	}

	$picked_viewing_notes = array();
	if ( is_array( $viewings ) ) {
		foreach ( $viewings as $i => $viewing ) {
			$note = isset( $viewing['note'] ) ? trim( (string) $viewing['note'] ) : '';
			if ( $note !== '' ) {
				$picked_viewing_notes[] = $note;
			}
			if ( ! $leave_saw_to_someday ) {
				$viewings[ $i ]['note'] = '';
			}
		}
		if ( ! $viewings && $existing && ! $leave_saw_to_someday ) {
			foreach ( abh_library_viewings_for_row( (int) $existing['id'] ) as $viewing ) {
				$note = isset( $viewing['note'] ) ? trim( (string) $viewing['note'] ) : '';
				if ( $note !== '' ) {
					$picked_viewing_notes[] = $note;
				}
			}
		}
		$formats_json = abh_library_formats_json( abh_library_formats_from_viewings( $viewings ) );
		$watched_at   = abh_library_latest_watched_at( $viewings );
	} else {
		$formats_json = array_key_exists( 'formats', $data )
			? abh_library_formats_json( $data['formats'] )
			: ( $existing ? abh_library_formats_json( $existing['formats'] ) : '[]' );
		if ( ! $watched ) {
			$watched_at = null;
		} elseif ( array_key_exists( 'watched_at', $data ) ) {
			$watched_at = abh_library_sanitize_watched_at( $data['watched_at'] );
		} else {
			$watched_at = $existing && ! empty( $existing['watched_at'] ) ? abh_library_sanitize_watched_at( $existing['watched_at'] ) : null;
		}
	}

	$rating = array_key_exists( 'rating', $data ) ? abh_library_sanitize_rating( $data['rating'] ) : ( $existing ? $existing['rating'] : null );
	$row = array(
		'user_id'        => $user_id,
		'tmdb_id'        => $tmdb_id,
		'movie_post_id'  => $post_id ? $post_id : null,
		'rating'         => $rating,
		'notes'          => array_key_exists( 'notes', $data ) ? abh_library_sanitize_notes( $data['notes'] ) : ( $existing ? $existing['notes'] : '' ),
		'watched'        => $watched,
		'queued'         => $queued,
		'loved'          => $loved,
		'queue_pos'      => $queue_pos,
		'watched_at'     => $watched_at,
		'formats'        => $formats_json,
		'updated_at'     => $now,
	);
	// Saw it "No watch date" orders by updated_at. Queue-only toggles on an
	// already-watched row must keep that stamp so the film stays put.
	$queue_only = $existing
		&& (int) abh_library_row_watched( $existing ) === 1
		&& (int) $watched === 1
		&& array_key_exists( 'queued', $data )
		&& ! array_key_exists( 'notes', $data )
		&& ! array_key_exists( 'rating', $data )
		&& ! array_key_exists( 'loved', $data )
		&& ! array_key_exists( 'viewings', $data )
		&& ! array_key_exists( 'watched_at', $data )
		&& ! array_key_exists( 'formats', $data );
	if ( $queue_only && ! empty( $existing['updated_at'] ) ) {
		$row['updated_at'] = $existing['updated_at'];
	}
	$was_someday = $existing
		&& (int) abh_library_row_watched( $existing ) === 0
		&& ( ! function_exists( 'abh_library_row_queued' ) || ! abh_library_row_queued( $existing ) );
	if ( $existing && $now_someday && ! $was_someday ) {
		$row['created_at'] = $now;
	}
	if ( $existing && $watched === 1 && ! $was_watched ) {
		$row['created_at'] = $now;
	}
	if ( $picked_viewing_notes && ! $leave_saw_to_someday ) {
		$row['notes'] = abh_library_absorb_note_parts( $row['notes'], $picked_viewing_notes );
	}
	if ( $leave_saw_to_someday ) {
		if ( $leave_saw_drop_notes ) {
			$row['notes'] = abh_library_append_standalone_notes( $row['notes'], $leave_saw_drop_notes );
		}
		if ( $leave_saw_drop_keys ) {
			$row['notes'] = abh_library_unpin_notes_for_watch_keys( $row['notes'], $leave_saw_drop_keys );
		}
	}
	if ( $existing ) {
		$ok = $wpdb->update(
			abh_library_table(),
			$row,
			array(
				'id' => (int) $existing['id'],
			)
		);
		if ( false === $ok ) {
			$err = $wpdb->last_error ? $wpdb->last_error : 'Could not save journal.';
			error_log( 'abh_library_save update failed: ' . $err );
			return new WP_Error( 'abh_update_failed', $err );
		}
		$id = (int) $existing['id'];
	} else {
		$row['created_at'] = ! empty( $data['created_at'] ) ? $data['created_at'] : $now;
		$ok = $wpdb->insert( abh_library_table(), $row );
		if ( ! $ok ) {
			$again = abh_library_get_by_tmdb( $user_id, $tmdb_id );
			if ( $again ) {
				if ( function_exists( 'abh_taste_leave_picks' ) ) {
					abh_taste_leave_picks( $user_id, $post_id, $tmdb_id );
				}
				return $again;
			}
			return new WP_Error( 'abh_create_failed', $wpdb->last_error ? $wpdb->last_error : 'Could not add to library.' );
		}
		$id = (int) $wpdb->insert_id;
	}
	if ( function_exists( 'abh_taste_leave_picks' ) ) {
		abh_taste_leave_picks( $user_id, $post_id, $tmdb_id );
	}
	if ( is_array( $viewings ) ) {
		$replaced = abh_library_replace_viewings( $id, $viewings );
		if ( is_wp_error( $replaced ) ) {
			return $replaced;
		}
	}
	// Resolve video titles now, so the entry page can render them from cache.
	if ( function_exists( 'abh_notes_warm_video_titles' ) ) {
		abh_notes_warm_video_titles( isset( $row['notes'] ) ? $row['notes'] : '' );
	}
	if ( function_exists( 'abh_library_forget_stream_ranks' ) ) {
		abh_library_forget_stream_ranks( $user_id );
	}
	$saved = abh_library_get( $id );
	if ( ! $existing && $saved && empty( $data['skip_pinboard_auto'] ) && function_exists( 'abh_profile_collage_auto_from_movie' ) ) {
		abh_profile_collage_auto_from_movie( $user_id, $saved );
		$saved = abh_library_get( $id );
	}
	return $saved;
}

function abh_library_delete_row( $id, $user_id = 0 ) {
	global $wpdb;
	$row = abh_library_get( $id, $user_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.' );
	}
	abh_library_delete_viewings_for_row( (int) $row['id'] );
	$wpdb->delete( abh_library_table(), array( 'id' => (int) $row['id'] ), array( '%d' ) );
	$owner = isset( $row['user_id'] ) ? (int) $row['user_id'] : (int) $user_id;
	if ( function_exists( 'abh_library_forget_stream_ranks' ) ) {
		abh_library_forget_stream_ranks( $owner );
	}
	if ( ! empty( $row['tmdb_id'] ) && function_exists( 'abh_profile_collage_drop_movie' ) ) {
		abh_profile_collage_drop_movie( $owner, $row['tmdb_id'] );
	}
	return $row;
}

function abh_library_leave_watched( $id, $user_id = 0 ) {
	$row = abh_library_get( $id, $user_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.' );
	}
	// Drop the Saw it flag (and Loved it with it). Past watch dates go;
	// scheduled dates, journal notes, and rating stay.
	return abh_library_save(
		(int) $row['user_id'],
		array(
			'tmdb_id' => $row['tmdb_id'],
			'watched' => 0,
			'queued'  => 0,
			'loved'   => 0,
		)
	);
}

function abh_library_unqueue( $id, $user_id = 0 ) {
	$row = abh_library_get( $id, $user_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.' );
	}
	$owner = $user_id ? (int) $user_id : (int) $row['user_id'];
	$tmdb  = isset( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : '';
	$meta  = abh_library_put_back_meta( $row );
	$dest  = isset( $meta['put_back'] ) ? (string) $meta['put_back'] : '';
	abh_library_forget_queue_origin( $owner, $tmdb );
	if ( $dest === 'catalog' ) {
		return abh_library_save(
			$owner,
			array(
				'tmdb_id' => $tmdb,
				'watched' => 0,
				'queued'  => 0,
			)
		);
	}
	if ( $dest === 'picks' || $dest === 'featured' ) {
		$deleted = abh_library_delete_row( (int) $row['id'], $owner );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		$restore = null;
		if ( $dest === 'picks' && function_exists( 'abh_shelf_picks_return_from_row' ) ) {
			$restore = abh_shelf_picks_return_from_row( $owner, $row );
		}
		return array(
			'deleted'       => true,
			'put_back'      => $dest,
			'picks_restore' => $restore,
		);
	}
	if ( $dest === 'watched' ) {
		return abh_library_save(
			$owner,
			array(
				'tmdb_id' => $tmdb,
				'queued'  => 0,
			)
		);
	}
	return abh_library_save(
		$owner,
		array(
			'tmdb_id' => $tmdb,
			'queued'  => 0,
			'watched' => 0,
			'loved'   => 0,
		)
	);
}

function abh_library_leave_someday( $id, $user_id = 0 ) {
	$row = abh_library_get( $id, $user_id );
	if ( ! $row ) {
		return new WP_Error( 'abh_not_found', 'Not found.' );
	}
	if ( abh_library_row_queued( $row ) ) {
		return abh_library_save(
			(int) $row['user_id'],
			array(
				'tmdb_id' => $row['tmdb_id'],
				'watched' => null,
				'queued'  => 1,
			)
		);
	}
	return abh_library_delete_row( (int) $row['id'], $user_id );
}

function abh_library_delete_for_tmdb( $user_id, $tmdb_id ) {
	$row = abh_library_get_by_tmdb( $user_id, $tmdb_id );
	if ( ! $row ) {
		return 0;
	}
	abh_library_delete_row( $row['id'], $user_id );
	return 1;
}

/**
 * Deletes every journal row a member owns, then recomputes the films they rated.
 *
 * A row that outlives its account is a ghost: it still counts toward the film's
 * average, but no page can ever say whose rating it was, and it can never fill
 * a "Your rating". WordPress removes accounts without touching our tables, so
 * the `deleted_user` / `wpmu_delete_user` hooks below call this as one goes.
 */
function abh_library_delete_for_user( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return 0;
	}
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT id, tmdb_id, rating FROM ' . abh_library_table() . ' WHERE user_id = %d',
			$user_id
		),
		ARRAY_A
	);
	if ( ! $rows ) {
		return 0;
	}
	foreach ( (array) $rows as $row ) {
		abh_library_delete_viewings_for_row( (int) $row['id'] );
	}
	$wpdb->delete( abh_library_table(), array( 'user_id' => $user_id ), array( '%d' ) );
	return count( $rows );
}

// Multisite deletes accounts through its own hook, and only reaches
// `deleted_user` on some paths. Running twice is harmless: the second pass
// finds no rows.
add_action( 'deleted_user', 'abh_library_delete_for_user' );
add_action( 'wpmu_delete_user', 'abh_library_delete_for_user' );

/**
 * Sweeps journal rows whose account no longer exists, recomputing their films.
 *
 * Accounts deleted before the hooks above existed, or removed straight from the
 * database, leave rows behind. Run it on demand:
 *   wp eval 'echo abh_library_delete_orphan_rows();'
 */
function abh_library_delete_orphan_rows() {
	global $wpdb;
	if ( ! abh_library_table_ready() ) {
		return 0;
	}
	$ids = $wpdb->get_col(
		'SELECT l.id FROM ' . abh_library_table() . ' l
		LEFT JOIN ' . $wpdb->users . ' u ON u.ID = l.user_id
		WHERE l.user_id < 1 OR u.ID IS NULL'
	);
	$deleted = 0;
	foreach ( (array) $ids as $id ) {
		if ( ! is_wp_error( abh_library_delete_row( (int) $id ) ) ) {
			$deleted++;
		}
	}
	return $deleted;
}

function abh_library_movie_display( $tmdb_id, $post_id = 0 ) {
	$tmdb_id = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb_id ) : preg_replace( '/[^0-9]/', '', (string) $tmdb_id );
	$post_id = (int) $post_id;
	if ( $post_id < 1 && $tmdb_id !== '' ) {
		$post_id = abh_library_resolve_movie_post_id( $tmdb_id );
	}
	$title = '';
	$year  = '';
	$date  = '';
	$poster = '';
	$permalink = $tmdb_id !== '' ? home_url( user_trailingslashit( 'movie/' . $tmdb_id ) ) : '';
	if ( $post_id ) {
		$title = trim( (string) get_post_meta( $post_id, 'cf_movie_name', true ) );
		if ( $title === '' ) {
			$title = trim( wp_strip_all_tags( get_the_title( $post_id ) ) );
		}
		$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$year = trim( (string) get_post_meta( $post_id, 'cf_release_year', true ) );
		$date = trim( (string) get_post_meta( $post_id, 'cf_release_date', true ) );
		if ( $year === '' && $date !== '' ) {
			$year = substr( $date, 0, 4 );
		}
		if ( function_exists( 'abh_movie_catalog_poster_url' ) ) {
			$poster = abh_movie_catalog_poster_url( $post_id );
		} elseif ( function_exists( 'abh_movie_poster_source_url' ) ) {
			$poster = abh_movie_poster_source_url( $post_id );
		}
		if ( $poster === '' ) {
			$thumb = get_the_post_thumbnail_url( $post_id, 'medium' );
			$poster = is_string( $thumb ) ? $thumb : (string) get_post_meta( $post_id, 'cf_poster_url', true );
		}
		$link = get_permalink( $post_id );
		if ( $link ) {
			$permalink = $link;
		}
	}
	return array(
		'title'     => $title,
		'year'      => $year,
		'date'      => $date,
		'poster'    => $poster,
		'permalink' => $permalink,
		'post_id'   => $post_id,
	);
}

function abh_library_enrich( $row ) {
	$row = abh_library_decode_row( $row );
	if ( ! $row ) {
		return null;
	}
	$display = abh_library_movie_display( $row['tmdb_id'], $row['movie_post_id'] );
	$row['title']     = $display['title'];
	$row['year']      = $display['year'];
	$row['date']      = $display['date'];
	$row['poster']    = $display['poster'];
	$row['permalink'] = $display['permalink'];
	if ( $display['post_id'] && ! $row['movie_post_id'] ) {
		$row['movie_post_id'] = $display['post_id'];
	}
	return $row;
}

function abh_library_item_payload( $row ) {
	$row = is_array( $row ) && isset( $row['title'] ) ? $row : abh_library_enrich( $row );
	if ( ! $row ) {
		return null;
	}
	$post_id = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
	$trailer = $post_id > 0 ? preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post_id, 'cf_trailer_key', true ) ) : '';
	$synopsis = ( $post_id > 0 && function_exists( 'abh_tmdb_overview_preview_text' ) )
		? abh_tmdb_overview_preview_text( $post_id )
		: '';
	$put_back = abh_library_put_back_meta( $row );
	return array(
		'entry_id'       => (int) $row['id'],
		'movie_post_id'  => $post_id,
		'tmdb'           => $row['tmdb_id'] !== '' ? (int) $row['tmdb_id'] : 0,
		'title'      => isset( $row['title'] ) ? (string) $row['title'] : '',
		'year'       => isset( $row['year'] ) ? (string) $row['year'] : '',
		'poster'     => isset( $row['poster'] ) ? (string) $row['poster'] : '',
		'trailer'    => $trailer,
		'synopsis'   => $synopsis,
		'permalink'  => isset( $row['permalink'] ) ? (string) $row['permalink'] : '',
		'entry_url'  => ! empty( $row['permalink'] )
			? (string) $row['permalink']
			: ( function_exists( 'abh_library_entry_url' ) ? abh_library_entry_url( $row['id'] ) : '' ),
		'rating'     => $row['rating'],
		'notes'      => function_exists( 'abh_unwrap_notes' ) ? abh_unwrap_notes( $row['notes'] ) : $row['notes'],
		'watched'    => abh_library_row_watched( $row ) === 1,
		'queued'     => function_exists( 'abh_library_row_queued' ) ? abh_library_row_queued( $row ) : ! empty( $row['queued'] ),
		'on_someday' => ( abh_library_row_watched( $row ) !== 1 ) && ! ( function_exists( 'abh_library_row_queued' ) ? abh_library_row_queued( $row ) : ! empty( $row['queued'] ) ),
		'loved'      => function_exists( 'abh_library_row_loved' ) ? abh_library_row_loved( $row ) : ! empty( $row['loved'] ),
		'watched_at' => ! empty( $row['watched_at'] ) ? (string) $row['watched_at'] : '',
		'viewings'   => isset( $row['viewings'] ) && is_array( $row['viewings'] ) ? array_values( $row['viewings'] ) : array(),
		'formats'    => $row['formats'],
		'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
		'put_back'       => $put_back['put_back'],
		'put_back_label' => $put_back['put_back_label'],
		'origin_label'   => $put_back['origin_label'],
		'confirm'        => $put_back['confirm'],
	);
}

function abh_library_query_args( $args = array() ) {
	$defaults = array(
		'user_id'   => 0,
		'q'         => '',
		'watched'   => '',
		'sort'      => 'recent',
		'page'      => 1,
		'per_page'  => 36,
		'offset'     => null,
		'count_only' => false,
		'has_journal'=> false,
		'dated'      => '',
		'avail'      => array(),
	);
	$args = array_merge( $defaults, is_array( $args ) ? $args : array() );
	$args['user_id']  = (int) $args['user_id'];
	$args['page']     = max( 1, (int) $args['page'] );
	$args['per_page'] = max( 1, min( 1000, (int) $args['per_page'] ) );
	if ( $args['offset'] !== null && $args['offset'] !== '' ) {
		$args['offset'] = max( 0, (int) $args['offset'] );
	} else {
		$args['offset'] = null;
	}
	$args['sort']     = sanitize_title( (string) $args['sort'] );
	if ( $args['sort'] === '' ) {
		$args['sort'] = 'recent';
	}
	$raw = isset( $args['avail'] ) ? $args['avail'] : array();
	if ( function_exists( 'abh_library_someday_avail_parse' ) ) {
		$args['avail'] = abh_library_someday_avail_parse( $raw );
	} else {
		$allowed = array( 'local', 'intl', 'disc', 'hunt' );
		$parts   = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$avail   = array();
		foreach ( $parts as $bit ) {
			$bit = sanitize_key( (string) $bit );
			if ( in_array( $bit, $allowed, true ) && ! in_array( $bit, $avail, true ) ) {
				$avail[] = $bit;
			}
		}
		$args['avail'] = $avail;
	}
	return $args;
}

/**
 * Offer types that count as a way to watch at home (Streams here).
 *
 * @return string[]
 */
function abh_library_sql_watch_types() {
	if ( function_exists( 'abh_tmdb_watch_offer_labels' ) ) {
		$types = array_keys( abh_tmdb_watch_offer_labels() );
		if ( $types ) {
			return array_values( array_map( 'sanitize_key', $types ) );
		}
	}
	return array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
}

/**
 * Streams abroad matches any foreign listing (subscription, free, ads,
 * rent, or buy). Hunt uses the same set so a film listed only for rent
 * abroad is abroad, not buried treasure.
 *
 * @return string[]
 */
function abh_library_sql_stream_abroad_types() {
	return abh_library_sql_watch_types();
}

/**
 * EXISTS fragment against the offers table.
 *
 * @param string $mode  local|intl|away
 * @param array  $vals
 * @return string Empty when offers cannot be queried.
 */
function abh_library_sql_offers_exist( $mode, &$vals ) {
	if ( ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return '';
	}
	$offers = abh_offers_table();
	$home   = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	if ( strlen( (string) $home ) !== 2 ) {
		$home = 'US';
	}
	$types = abh_library_sql_watch_types();
	$types = array_values( array_filter( $types ) );
	if ( ! $types ) {
		return '';
	}
	$in  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$sql = "EXISTS (SELECT 1 FROM {$offers} o WHERE o.gone = 0 AND o.source = 'tmdb' AND CHAR_LENGTH(o.country) = 2 AND o.offer_type IN ({$in}) AND o.tmdb_id = l.tmdb_id";
	if ( $mode === 'local' ) {
		$sql .= ' AND o.country = %s)';
	} elseif ( $mode === 'intl' || $mode === 'away' ) {
		$sql .= ' AND o.country <> %s)';
	} else {
		$sql .= ')';
	}
	foreach ( $types as $type ) {
		$vals[] = $type;
	}
	if ( $mode === 'local' || $mode === 'intl' || $mode === 'away' ) {
		$vals[] = $home;
	}
	return $sql;
}

/**
 * Append a typed offers EXISTS (or its NOT) and the matching bind values.
 *
 * @param string   $mode  local|intl|away
 * @param string[] $where
 * @param array    $vals
 * @param bool     $not
 * @return bool True when a clause was added.
 */
function abh_library_sql_append_offers( $mode, &$where, &$vals, $not = false ) {
	$piece = array();
	$sql   = abh_library_sql_offers_exist( $mode, $piece );
	if ( $sql === '' ) {
		return false;
	}
	$where[] = ( $not ? 'NOT ' : '' ) . $sql;
	foreach ( $piece as $item ) {
		$vals[] = $item;
	}
	return true;
}

/**
 * Buried treasure: no listing here, no listing abroad (stream, rent, or buy),
 * no disc, past theatrical window.
 *
 * @param string[] $where
 * @param array    $vals
 */
function abh_library_sql_hunt_clauses( &$where, &$vals ) {
	global $wpdb;
	abh_library_sql_append_offers( 'local', $where, $vals, true );
	abh_library_sql_append_offers( 'away', $where, $vals, true );
	$where[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->posts} d WHERE d.post_type = 'abh_disc' AND d.post_status = 'publish' AND d.post_parent > 0 AND d.post_parent = l.movie_post_id)";
	$window  = function_exists( 'abh_avail_theatrical_window_days' ) ? abh_avail_theatrical_window_days() : 90;
	$cutoff  = gmdate( 'Y-m-d', time() - ( $window * DAY_IN_SECONDS ) );
	$year    = (int) gmdate( 'Y' );
	$where[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} rd WHERE rd.post_id = l.movie_post_id AND rd.meta_key IN ('cf_release_date','cf_theatrical_release') AND rd.meta_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}' AND LEFT(rd.meta_value, 10) >= %s)";
	$vals[]  = $cutoff;
	$where[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} yr WHERE yr.post_id = l.movie_post_id AND yr.meta_key = 'cf_release_year' AND yr.meta_value REGEXP '^[0-9]{4}$' AND CAST(yr.meta_value AS UNSIGNED) >= %d AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} rd2 WHERE rd2.post_id = l.movie_post_id AND rd2.meta_key IN ('cf_release_date','cf_theatrical_release') AND rd2.meta_value REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}'))";
	$vals[]  = $year;
}

/**
 * One viewing-option group: streams here / abroad / disc / hunt.
 *
 * @param string   $avail local|intl|disc|hunt
 * @param string[] $where
 * @param array    $vals
 * @param bool     $only  Exclusive: here not abroad, abroad not here, or disc
 *                        with no listing anywhere. Discs stay on stream pills.
 * @param bool     $mine  Streams here limited to the member's saved services.
 */
function abh_library_sql_avail_one( $avail, &$where, &$vals, $only = false, $mine = false ) {
	global $wpdb;
	if ( $avail === 'hunt' ) {
		abh_library_sql_hunt_clauses( $where, $vals );
		return;
	}
	$disc_sql = "EXISTS (SELECT 1 FROM {$wpdb->posts} d WHERE d.post_type = 'abh_disc' AND d.post_status = 'publish' AND d.post_parent > 0 AND d.post_parent = l.movie_post_id)";
	if ( $avail === 'disc' ) {
		$where[] = $disc_sql;
		if ( $only ) {
			abh_library_sql_append_offers( 'local', $where, $vals, true );
			abh_library_sql_append_offers( 'intl', $where, $vals, true );
		}
		return;
	}
	if ( $avail === 'local' ) {
		if ( $mine ) {
			$ids = function_exists( 'abh_member_stream_svc_ids' ) ? abh_member_stream_svc_ids() : array();
			if ( ! $ids ) {
				$where[] = '0 = 1';
			} else {
				abh_library_sql_svc_exists( $ids, $where, $vals );
			}
		} elseif ( ! abh_library_sql_append_offers( 'local', $where, $vals ) ) {
			$where[] = '0 = 1';
			return;
		}
		if ( $only ) {
			abh_library_sql_append_offers( 'intl', $where, $vals, true );
		}
		return;
	}
	if ( $avail === 'intl' ) {
		if ( ! abh_library_sql_append_offers( 'intl', $where, $vals ) ) {
			$where[] = '0 = 1';
			return;
		}
		if ( $only ) {
			abh_library_sql_append_offers( 'local', $where, $vals, true );
		}
	}
}

/**
 * Someday Stack viewing-option filters. Several keys match as OR.
 *
 * @param string|array $avail
 * @param string[]     $where
 * @param array        $vals
 */
function abh_library_sql_avail_clauses( $avail, &$where, &$vals ) {
	$items = function_exists( 'abh_library_someday_avail_parse' )
		? abh_library_someday_avail_parse( $avail )
		: array();
	if ( ! $items ) {
		$keys = is_array( $avail ) ? $avail : explode( ',', (string) $avail );
		foreach ( $keys as $bit ) {
			$bit = sanitize_key( (string) $bit );
			if ( in_array( $bit, array( 'local', 'intl', 'disc', 'hunt' ), true ) ) {
				$items[] = array(
					'key'  => $bit,
					'only' => false,
				);
			}
		}
	}
	if ( ! $items ) {
		return;
	}
	if ( count( $items ) === 1 ) {
		$one  = $items[0];
		$key  = is_array( $one ) ? $one['key'] : $one;
		$only = is_array( $one ) && ! empty( $one['only'] );
		$mine = is_array( $one ) && ! empty( $one['mine'] ) && $key === 'local';
		abh_library_sql_avail_one( $key, $where, $vals, $only, $mine );
		return;
	}
	$groups = array();
	$gvals  = array();
	foreach ( $items as $one ) {
		$key   = is_array( $one ) ? $one['key'] : $one;
		$only  = is_array( $one ) && ! empty( $one['only'] );
		$mine  = is_array( $one ) && ! empty( $one['mine'] ) && $key === 'local';
		$piece = array();
		$pvals = array();
		abh_library_sql_avail_one( $key, $piece, $pvals, $only, $mine );
		if ( ! $piece ) {
			continue;
		}
		$groups[] = '(' . implode( ' AND ', $piece ) . ')';
		foreach ( $pvals as $item ) {
			$gvals[] = $item;
		}
	}
	if ( ! $groups ) {
		return;
	}
	$where[] = '(' . implode( ' OR ', $groups ) . ')';
	foreach ( $gvals as $item ) {
		$vals[] = $item;
	}
}

/**
 * Limit a library query to films currently listed on these providers at home.
 *
 * @param int[] $svcs
 * @param string[] $where
 * @param array $vals
 * @param string[] $types
 */
function abh_library_sql_svc_exists( $svcs, &$where, &$vals, $types = array() ) {
	if ( ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return;
	}
	$ids = array();
	foreach ( (array) $svcs as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	$ids = array_values( $ids );
	if ( ! $ids ) {
		return;
	}
	$allowed = array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
	$types   = array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) $types ) ) );
	if ( ! $types ) {
		$types = function_exists( 'abh_member_stream_watch_types' ) ? abh_member_stream_watch_types() : $allowed;
		$types = array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) $types ) ) );
	}
	if ( ! $types ) {
		$types = $allowed;
	}
	$home = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	if ( strlen( (string) $home ) !== 2 ) {
		$home = 'US';
	}
	$offers  = abh_offers_table();
	$svc_in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$type_in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$where[] = "EXISTS (
		SELECT 1 FROM {$offers} o
		WHERE o.tmdb_id = l.tmdb_id AND o.gone = 0 AND o.source = 'tmdb'
			AND o.country = %s AND o.provider_id IN ({$svc_in}) AND o.offer_type IN ({$type_in})
	)";
	$vals[] = $home;
	foreach ( $ids as $id ) {
		$vals[] = $id;
	}
	foreach ( $types as $type ) {
		$vals[] = $type;
	}
}

function abh_library_query( $args = array() ) {
	global $wpdb;
	$empty = array(
		'items' => array(),
		'total' => 0,
		'pages' => 0,
		'page'  => 1,
	);
	if ( ! abh_library_table_ready() ) {
		return $empty;
	}
	$args = abh_library_query_args( $args );
	if ( $args['user_id'] < 1 ) {
		return $empty;
	}
	$table = abh_library_table();
	$where = array( 'l.user_id = %d' );
	$vals  = array( $args['user_id'] );
	$join  = " FROM {$table} l";
	if ( $args['watched'] === '1' ) {
		$where[] = 'l.watched = 1';
	} elseif ( $args['watched'] === 'unwatched' || $args['watched'] === '0' ) {
		// Someday Stack is unwatched and unqueued. A search from that page
		// also looks in Next Up: those films are still unwatched, they just
		// already have a queue slot, and hiding them made the search look empty.
		// Listing (not counts) also keeps Next Up films that left Someday as
		// grey placeholders.
		if ( trim( (string) $args['q'] ) !== '' ) {
			$where[] = '(l.watched IS NULL OR l.watched = 0)';
		} elseif ( ! empty( $args['count_only'] ) ) {
			$where[] = 'l.watched = 0 AND l.queued = 0';
		} else {
			$hold_ids = function_exists( 'abh_library_nextup_hold_ids' )
				? abh_library_nextup_hold_ids( $args['user_id'], 'someday' )
				: array();
			$hold_ids = array_values( array_filter( array_map( 'intval', (array) $hold_ids ) ) );
			if ( $hold_ids ) {
				$in      = implode( ',', $hold_ids );
				$where[] = "((l.watched = 0 AND l.queued = 0) OR l.id IN ({$in}))";
			} else {
				$where[] = 'l.watched = 0 AND l.queued = 0';
			}
		}
	} elseif ( $args['watched'] === 'saved' ) {
		$where[] = 'l.queued = 1';
	} elseif ( $args['watched'] === 'favorites' ) {
		$where[] = 'l.loved = 1';
	} elseif ( $args['watched'] === 'streaming' ) {
		$where[] = "l.tmdb_id <> ''";
		if ( function_exists( 'abh_offers_table' ) && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready() ) {
			$offers = abh_offers_table();
			$home   = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
			if ( strlen( (string) $home ) !== 2 ) {
				$home = 'US';
			}
			$types = function_exists( 'abh_library_stack_stream_filter_types' )
				? abh_library_stack_stream_filter_types()
				: array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
			$types = array_values( array_filter( array_map( 'sanitize_key', (array) $types ) ) );
			if ( ! $types ) {
				$types = array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
			}
			$in      = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$svcs    = array();
			if ( isset( $args['svc'] ) ) {
				$raw = $args['svc'];
				if ( ! is_array( $raw ) ) {
					$raw = preg_split( '/[,\s]+/', (string) $raw );
				}
				foreach ( (array) $raw as $id ) {
					$id = (int) $id;
					if ( $id > 0 ) {
						$svcs[ $id ] = $id;
					}
				}
				$svcs = array_values( $svcs );
			}
			$excl = ! empty( $args['exclusive'] );
			if ( $excl && $svcs ) {
				$svc_in  = implode( ',', array_fill( 0, count( $svcs ), '%d' ) );
				$where[] = "EXISTS (
					SELECT 1 FROM {$offers} o
					WHERE o.gone = 0 AND o.source = 'tmdb' AND o.country = %s
						AND o.provider_id IN ({$svc_in}) AND o.offer_type IN ({$in}) AND o.tmdb_id = l.tmdb_id
				) AND 1 = (
					SELECT COUNT(DISTINCT o2.provider_id) FROM {$offers} o2
					WHERE o2.gone = 0 AND o2.source = 'tmdb' AND o2.country = %s
						AND o2.offer_type IN ({$in}) AND o2.tmdb_id = l.tmdb_id
				)";
				$vals[] = $home;
				foreach ( $svcs as $id ) {
					$vals[] = $id;
				}
				foreach ( $types as $type ) {
					$vals[] = $type;
				}
				$vals[] = $home;
				foreach ( $types as $type ) {
					$vals[] = $type;
				}
			} elseif ( $excl ) {
				$where[] = "1 = (
					SELECT COUNT(DISTINCT o.provider_id) FROM {$offers} o
					WHERE o.gone = 0 AND o.source = 'tmdb' AND o.country = %s
						AND o.provider_id > 0 AND o.offer_type IN ({$in}) AND o.tmdb_id = l.tmdb_id
				)";
				$vals[] = $home;
				foreach ( $types as $type ) {
					$vals[] = $type;
				}
			} else {
				$svc_sql = 'o.provider_id > 0';
				if ( $svcs ) {
					$svc_in  = implode( ',', array_fill( 0, count( $svcs ), '%d' ) );
					$svc_sql = "o.provider_id IN ({$svc_in})";
				}
				$where[] = "EXISTS (
					SELECT 1 FROM {$offers} o
					WHERE o.tmdb_id = l.tmdb_id AND o.gone = 0 AND o.source = 'tmdb'
						AND o.country = %s AND {$svc_sql} AND o.offer_type IN ({$in})
				)";
				$vals[] = $home;
				if ( $svcs ) {
					foreach ( $svcs as $id ) {
						$vals[] = $id;
					}
				}
				foreach ( $types as $type ) {
					$vals[] = $type;
				}
			}
		}
	} elseif ( $args['watched'] === 'treasure' ) {
		abh_library_sql_hunt_clauses( $where, $vals );
	}
	if ( ( $args['watched'] === 'unwatched' || $args['watched'] === '0' ) && ! empty( $args['svc'] ) && function_exists( 'abh_library_sql_svc_exists' ) ) {
		$someday_svcs = array();
		$raw          = $args['svc'];
		if ( ! is_array( $raw ) ) {
			$raw = preg_split( '/[,\s]+/', (string) $raw );
		}
		foreach ( (array) $raw as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$someday_svcs[ $id ] = $id;
			}
		}
		if ( $someday_svcs ) {
			abh_library_sql_svc_exists( array_values( $someday_svcs ), $where, $vals );
		}
	}
	if ( ! empty( $args['avail'] ) && ( $args['watched'] === 'unwatched' || $args['watched'] === '0' ) ) {
		abh_library_sql_avail_clauses( $args['avail'], $where, $vals );
	}
	if ( ! empty( $args['has_journal'] ) ) {
		$where[] = 'l.watched = 1';
		$where[] = '(l.notes IS NOT NULL AND TRIM(l.notes) <> \'\')';
	}
	$dated = isset( $args['dated'] ) ? (string) $args['dated'] : '';
	if ( $dated === '1' ) {
		$where[] = "(l.watched_at IS NOT NULL AND l.watched_at <> '' AND l.watched_at <> '0000-00-00')";
	} elseif ( $dated === '0' ) {
		$where[] = "(l.watched_at IS NULL OR l.watched_at = '' OR l.watched_at = '0000-00-00')";
	}
	$sort = $args['sort'];
	if ( empty( $args['has_journal'] ) && ( $sort === 'rating-down' || $sort === 'rating-up' ) ) {
		$where[] = 'l.rating BETWEEN 1 AND 5';
	}
	$q = trim( (string) $args['q'] );
	$q = str_replace( array( '%', '_' ), '', $q );
	if ( $q !== '' ) {
		// The film's own fields and the disc editions filed under it are one
		// question, asked once in abh_search_movie_ids_sql(): this list used to
		// read the name, the year and the crew while Featured read the title
		// alone, so a director found here went missing there.
		$where[] = '(l.notes LIKE %s OR l.movie_post_id IN (' . abh_search_movie_ids_sql( $q ) . '))';
		$vals[]  = '%' . $wpdb->esc_like( $q ) . '%';
	}
	$sql_where = ' WHERE ' . implode( ' AND ', $where );
	$skip_count = ( $sort === 'random' && empty( $args['count_only'] ) );
	$total      = 0;
	if ( ! $skip_count ) {
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT l.id)' . $join . $sql_where, $vals ) );
	}
	if ( ! empty( $args['count_only'] ) ) {
		return array(
			'items' => array(),
			'total' => $total,
			'pages' => $total ? (int) ceil( $total / $args['per_page'] ) : 0,
			'page'  => $args['page'],
		);
	}
	$order = 'l.created_at DESC, l.id DESC';
	$sort  = $args['sort'];
	if ( $sort === 'recent-up' ) {
		$order = 'l.created_at ASC, l.id ASC';
	} elseif ( $sort === 'alpha-a-z' || $sort === 'alpha-z-a' ) {
		$dir   = $sort === 'alpha-z-a' ? 'DESC' : 'ASC';
		$title = "(SELECT st.meta_value FROM {$wpdb->postmeta} st WHERE st.post_id = l.movie_post_id AND st.meta_key = 'cf_movie_name' LIMIT 1)";
		$sort_key = function_exists( 'abh_title_sort_sql' ) ? abh_title_sort_sql( $title ) : $title;
		$order    = "{$sort_key} {$dir}, l.id {$dir}";
	} elseif ( $sort === 'release-date-down' || $sort === 'release-date-up' ) {
		$dir   = $sort === 'release-date-up' ? 'ASC' : 'DESC';
		$order = "COALESCE((SELECT sd.meta_value FROM {$wpdb->postmeta} sd WHERE sd.post_id = l.movie_post_id AND sd.meta_key = 'cf_release_date' LIMIT 1),(SELECT sy.meta_value FROM {$wpdb->postmeta} sy WHERE sy.post_id = l.movie_post_id AND sy.meta_key = 'cf_release_year' LIMIT 1)) {$dir}, l.id {$dir}";
	} elseif ( $sort === 'watched-down' || $sort === 'watched-up' ) {
		$undated = "CASE WHEN l.watched = 0 OR l.watched_at IS NULL OR l.watched_at = '' OR l.watched_at = '0000-00-00' THEN 1 ELSE 0 END ASC";
		$order   = $sort === 'watched-up'
			? $undated . ', l.watched_at ASC, l.created_at ASC'
			: $undated . ', l.watched_at DESC, l.created_at DESC';
	} elseif ( $sort === 'rating-down' || $sort === 'rating-up' ) {
		$order = $sort === 'rating-up'
			? 'l.rating ASC, l.created_at DESC'
			: 'l.rating DESC, l.created_at DESC';
	} elseif ( $sort === 'updated-down' || $sort === 'updated-up' || $sort === 'updated' ) {
		$order = ( $sort === 'updated-up' )
			? 'l.updated_at ASC, l.id ASC'
			: 'l.updated_at DESC, l.id DESC';
	} elseif ( $sort === 'queue' ) {
		$order = 'l.queue_pos ASC, l.created_at DESC, l.id DESC';
	}
	$offset = $args['offset'] !== null ? (int) $args['offset'] : ( $args['page'] - 1 ) * $args['per_page'];
	$group  = ! empty( $args['_stream_join'] ) ? ' GROUP BY l.id' : '';
	if ( $sort === 'random' ) {
		$pool = $wpdb->get_col( $wpdb->prepare( 'SELECT l.id' . $join . $sql_where . $group, $vals ) );
		$pool = array_values( array_unique( array_map( 'intval', (array) $pool ) ) );
		shuffle( $pool );
		$total = count( $pool );
		$ids   = array_slice( $pool, $offset, $args['per_page'] );
	} else {
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT l.id' . $join . $sql_where . $group . ' ORDER BY ' . $order . ' LIMIT %d OFFSET %d',
				array_merge( $vals, array( $args['per_page'], $offset ) )
			)
		);
	}
	$ids   = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	$items = array();
	if ( $ids ) {
		$raw = $wpdb->get_results(
			'SELECT * FROM ' . abh_library_table() . ' WHERE id IN (' . implode( ',', $ids ) . ')',
			ARRAY_A
		);
		$by = array();
		foreach ( (array) $raw as $row ) {
			$by[ (int) $row['id'] ] = $row;
		}
		$post_ids = array();
		foreach ( $ids as $id ) {
			if ( ! empty( $by[ $id ]['movie_post_id'] ) ) {
				$post_ids[] = (int) $by[ $id ]['movie_post_id'];
			}
		}
		$post_ids = array_values( array_unique( array_filter( $post_ids ) ) );
		if ( $post_ids && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $post_ids, false, true );
		}
		foreach ( $ids as $id ) {
			if ( empty( $by[ $id ] ) ) {
				continue;
			}
			$item = abh_library_enrich( $by[ $id ] );
			if ( $item ) {
				$items[] = $item;
			}
		}
	}
	return array(
		'items' => $items,
		'total' => $total,
		'pages' => $total ? (int) ceil( $total / $args['per_page'] ) : 0,
		'page'  => $args['page'],
	);
}

/**
 * Streaming services that currently carry the member's Someday Stack or
 * Next Up films, ranked by how many titles each one has at home.
 *
 * One film on the same service twice (ads and subscription) still counts once.
 *
 * @param int    $user_id
 * @param string $country
 * @param string[] $types Offer types: flatrate, free, ads, rent, buy.
 * @param bool     $whole_library Count every library film with a TMDB id, not only Someday / Next Up.
 * @return array<int, array{id:int,name:string,short:string,logo:string,count:int}>
 */
function abh_library_stack_stream_ranks( $user_id = 0, $country = '', $types = array(), $whole_library = false ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return array();
	}
	if ( ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return array();
	}
	$country = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $country ) : strtoupper( (string) $country );
	if ( $country === '' && function_exists( 'abh_visitor_country' ) ) {
		$country = abh_visitor_country();
	}
	if ( strlen( (string) $country ) !== 2 ) {
		$country = 'US';
	}
	$allowed = array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
	$types   = array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) $types ) ) );
	if ( ! $types ) {
		$types = array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
	}
	$in      = "'" . implode( "','", $types ) . "'";
	$library = abh_library_table();
	$offers  = abh_offers_table();
	$scope   = $whole_library
		? "l.tmdb_id <> ''"
		: '( l.queued = 1 OR l.watched = 0 OR l.watched IS NULL )';
	$rows    = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT o.provider_id AS id, MAX(o.provider_name) AS name, MAX(o.logo_path) AS logo, COUNT(DISTINCT l.tmdb_id) AS n
			FROM {$library} l
			INNER JOIN {$offers} o ON o.tmdb_id = l.tmdb_id
			WHERE l.user_id = %d
				AND {$scope}
				AND o.gone = 0 AND o.source = 'tmdb' AND o.country = %s
				AND o.offer_type IN ({$in})
				AND o.provider_id > 0
			GROUP BY o.provider_id
			ORDER BY n DESC, name ASC
			LIMIT 24",
			$user_id,
			$country
		),
		ARRAY_A
	);
	$out = array();
	foreach ( (array) $rows as $row ) {
		$id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$name = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
		$n    = isset( $row['n'] ) ? (int) $row['n'] : 0;
		if ( $id < 1 || $name === '' || $n < 1 ) {
			continue;
		}
		$short = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
		$logo  = function_exists( 'abh_offers_logo_url' ) ? abh_offers_logo_url( isset( $row['logo'] ) ? $row['logo'] : '' ) : '';
		$out[] = array(
			'id'    => $id,
			'name'  => $name,
			'short' => $short !== '' ? $short : $name,
			'logo'  => $logo,
			'count' => $n,
		);
	}
	usort(
		$out,
		static function ( $a, $b ) {
			if ( $a['count'] !== $b['count'] ) {
				return $b['count'] - $a['count'];
			}
			return strcasecmp( (string) $a['short'], (string) $b['short'] );
		}
	);
	return $out;
}

/**
 * Attach library films for a few providers without loading every offer row.
 *
 * @param array<int, array<string, mixed>> $rows
 * @param int $user_id
 * @param int[] $provider_ids
 * @param string[] $types
 * @param string $country
 * @return array<int, array<string, mixed>>
 */
function abh_library_stack_stream_attach_provider_films( $rows, $user_id = 0, $provider_ids = array(), $types = array(), $country = '' ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$rows    = is_array( $rows ) ? $rows : array();
	$want    = array();
	foreach ( (array) $provider_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$want[ $id ] = true;
		}
	}
	if ( $user_id < 1 || ! $rows || ! $want || ! abh_library_table_ready() ) {
		return $rows;
	}
	if ( ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return $rows;
	}
	$country = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $country ) : strtoupper( (string) $country );
	if ( $country === '' && function_exists( 'abh_visitor_country' ) ) {
		$country = abh_visitor_country();
	}
	if ( strlen( (string) $country ) !== 2 ) {
		$country = 'US';
	}
	$allowed = array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
	$types   = array_values( array_intersect( $allowed, array_map( 'sanitize_key', (array) $types ) ) );
	if ( ! $types ) {
		$types = $allowed;
	}
	$in      = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$svc_ids = array_keys( $want );
	$svc_in  = implode( ',', array_fill( 0, count( $svc_ids ), '%d' ) );
	$library = abh_library_table();
	$offers  = abh_offers_table();
	$vals    = array( $user_id, $country );
	foreach ( $svc_ids as $id ) {
		$vals[] = $id;
	}
	foreach ( $types as $type ) {
		$vals[] = $type;
	}
	$offer_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT o.tmdb_id, o.provider_id, l.movie_post_id
			FROM {$library} l
			INNER JOIN {$offers} o ON o.tmdb_id = l.tmdb_id
			WHERE l.user_id = %d AND l.tmdb_id <> ''
				AND o.gone = 0 AND o.source = 'tmdb' AND o.country = %s
				AND o.provider_id IN ({$svc_in}) AND o.offer_type IN ({$in})",
			$vals
		),
		ARRAY_A
	);
	$by_pid = array();
	foreach ( (array) $offer_rows as $row ) {
		$pid  = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
		$tmdb = (int) preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] );
		if ( $pid < 1 || $tmdb < 1 ) {
			continue;
		}
		if ( ! isset( $by_pid[ $pid ][ $tmdb ] ) ) {
			$by_pid[ $pid ][ $tmdb ] = array(
				'tmdb'    => $tmdb,
				'post_id' => isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0,
			);
		}
	}
	foreach ( $rows as $i => $row ) {
		$pid = isset( $row['id'] ) ? (int) $row['id'] : 0;
		if ( $pid < 1 || ! isset( $by_pid[ $pid ] ) ) {
			continue;
		}
		$rows[ $i ]['films'] = array_values( $by_pid[ $pid ] );
	}
	if ( function_exists( 'abh_library_stack_stream_hydrate_films' ) ) {
		$rows = abh_library_stack_stream_hydrate_films( $rows );
	}
	return $rows;
}

function abh_library_forget_stream_ranks( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	$codes = array( 'US' );
	if ( function_exists( 'abh_visitor_country' ) ) {
		$home = (string) abh_visitor_country();
		if ( $home !== '' ) {
			$codes[] = $home;
		}
	}
	foreach ( array_unique( $codes ) as $cc ) {
		delete_transient( 'abh_stream_ranks_' . $user_id . '_' . strtoupper( $cc ) );
	}
}

function abh_library_stack_stream_hydrate_films( $rows ) {
	$rows = is_array( $rows ) ? $rows : array();
	$need = array();
	foreach ( $rows as $row ) {
		foreach ( isset( $row['films'] ) ? (array) $row['films'] : array() as $film ) {
			$tmdb = isset( $film['tmdb'] ) ? (int) $film['tmdb'] : 0;
			if ( $tmdb < 1 || ( isset( $film['title'] ) && (string) $film['title'] !== '' ) ) {
				continue;
			}
			$need[ $tmdb ] = isset( $film['post_id'] ) ? (int) $film['post_id'] : 0;
		}
	}
	if ( ! $need || ! function_exists( 'abh_library_movie_display' ) ) {
		return $rows;
	}
	$post_ids = array_values( array_unique( array_filter( array_values( $need ) ) ) );
	if ( $post_ids && function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $post_ids, false, true );
	}
	$display = array();
	foreach ( $need as $tmdb => $post_id ) {
		$display[ $tmdb ] = abh_library_movie_display( (string) $tmdb, $post_id );
	}
	foreach ( $rows as $i => $row ) {
		foreach ( isset( $row['films'] ) ? (array) $row['films'] : array() as $k => $film ) {
			$tmdb = isset( $film['tmdb'] ) ? (int) $film['tmdb'] : 0;
			if ( $tmdb < 1 || ! isset( $display[ $tmdb ] ) ) {
				continue;
			}
			$got = $display[ $tmdb ];
			$title = isset( $got['title'] ) ? (string) $got['title'] : '';
			$rows[ $i ]['films'][ $k ]['title']  = $title !== '' ? $title : 'Untitled';
			$rows[ $i ]['films'][ $k ]['year']   = isset( $got['year'] ) ? (string) $got['year'] : '';
			$rows[ $i ]['films'][ $k ]['poster'] = isset( $got['poster'] ) ? (string) $got['poster'] : '';
			$rows[ $i ]['films'][ $k ]['href']   = isset( $got['permalink'] ) ? (string) $got['permalink'] : '';
		}
	}
	return $rows;
}

function abh_library_stack_stream_ranks_by_filter( $user_id = 0, $country = '' ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$empty   = array(
		'all'      => array(),
		'flatrate' => array(),
		'free'     => array(),
		'ads'      => array(),
		'rent'     => array(),
		'buy'      => array(),
	);
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return $empty;
	}
	if ( ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return $empty;
	}
	$country = function_exists( 'abh_offers_normalize_country' ) ? abh_offers_normalize_country( $country ) : strtoupper( (string) $country );
	if ( $country === '' && function_exists( 'abh_visitor_country' ) ) {
		$country = abh_visitor_country();
	}
	if ( strlen( (string) $country ) !== 2 ) {
		$country = 'US';
	}
	$cache_key = 'abh_stream_ranks_' . $user_id . '_' . $country;
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && isset( $cached['all'] ) ) {
		return $cached;
	}
	$library = abh_library_table();
	$offers  = abh_offers_table();
	$stack   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT l.tmdb_id, l.movie_post_id FROM {$library} l
			WHERE l.user_id = %d AND l.tmdb_id <> ''",
			$user_id
		),
		ARRAY_A
	);
	if ( ! $stack ) {
		return $empty;
	}
	$films = array();
	$ids   = array();
	foreach ( $stack as $row ) {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] );
		if ( $tmdb === '' ) {
			continue;
		}
		$ids[] = $tmdb;
		$films[ $tmdb ] = array(
			'tmdb'    => (int) $tmdb,
			'post_id' => isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0,
		);
	}
	$ids = array_values( array_unique( $ids ) );
	if ( ! $ids ) {
		return $empty;
	}
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
	$sql          = "SELECT o.tmdb_id, o.provider_id, o.provider_name, o.logo_path, o.offer_type
		FROM {$offers} o
		WHERE o.gone = 0 AND o.source = 'tmdb' AND o.country = %s
			AND o.offer_type IN ('flatrate','free','ads','rent','buy')
			AND o.provider_id > 0
			AND o.tmdb_id IN ({$placeholders})";
	$args = array_merge( array( $country ), $ids );
	$offer_rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	$buckets    = array(
		'flatrate' => array(),
		'free'     => array(),
		'ads'      => array(),
		'rent'     => array(),
		'buy'      => array(),
	);
	foreach ( (array) $offer_rows as $row ) {
		$type = isset( $row['offer_type'] ) ? sanitize_key( (string) $row['offer_type'] ) : '';
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] );
		$pid  = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
		if ( $type === '' || $tmdb === '' || $pid < 1 || ! isset( $films[ $tmdb ] ) || ! isset( $buckets[ $type ] ) ) {
			continue;
		}
		if ( ! isset( $buckets[ $type ][ $pid ] ) ) {
			$name  = trim( (string) $row['provider_name'] );
			$short = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
			$logo  = function_exists( 'abh_offers_logo_url' ) ? abh_offers_logo_url( isset( $row['logo_path'] ) ? $row['logo_path'] : '' ) : '';
			$buckets[ $type ][ $pid ] = array(
				'id'    => $pid,
				'name'  => $name,
				'short' => $short !== '' ? $short : $name,
				'logo'  => $logo,
				'href'  => '',
				'films' => array(),
			);
		}
		$buckets[ $type ][ $pid ]['films'][ $tmdb ] = $films[ $tmdb ];
	}
	$mark_exclusive = static function ( &$groups ) {
		$n = array();
		foreach ( $groups as $row ) {
			foreach ( $row['films'] as $tmdb => $film ) {
				$n[ $tmdb ] = isset( $n[ $tmdb ] ) ? $n[ $tmdb ] + 1 : 1;
			}
		}
		foreach ( $groups as $pid => $row ) {
			foreach ( $row['films'] as $tmdb => $film ) {
				$groups[ $pid ]['films'][ $tmdb ]['exclusive'] = isset( $n[ $tmdb ] ) && (int) $n[ $tmdb ] === 1;
			}
		}
	};
	$finish = static function ( $groups ) {
		$out = array();
		foreach ( $groups as $row ) {
			$movie_list = array_values( $row['films'] );
			usort(
				$movie_list,
				static function ( $a, $b ) {
					return strcasecmp( (string) $a['title'], (string) $b['title'] );
				}
			);
			$row['films'] = $movie_list;
			$row['count'] = count( $movie_list );
			if ( $row['count'] < 1 ) {
				continue;
			}
			$out[] = $row;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				if ( $a['count'] !== $b['count'] ) {
					return $b['count'] - $a['count'];
				}
				return strcasecmp( (string) $a['short'], (string) $b['short'] );
			}
		);
		return array_slice( $out, 0, 24 );
	};
	$all = array();
	foreach ( array( 'flatrate', 'free', 'ads', 'rent', 'buy' ) as $type ) {
		foreach ( $buckets[ $type ] as $pid => $row ) {
			if ( ! isset( $all[ $pid ] ) ) {
				$all[ $pid ]           = $row;
				$all[ $pid ]['films']  = array();
			}
			foreach ( $row['films'] as $tmdb => $film ) {
				$all[ $pid ]['films'][ $tmdb ] = $film;
			}
		}
	}
	foreach ( array( 'flatrate', 'free', 'ads', 'rent', 'buy' ) as $type ) {
		$mark_exclusive( $buckets[ $type ] );
	}
	$mark_exclusive( $all );
	$out = array(
		'all'      => $finish( $all ),
		'flatrate' => $finish( $buckets['flatrate'] ),
		'free'     => $finish( $buckets['free'] ),
		'ads'      => $finish( $buckets['ads'] ),
		'rent'     => $finish( $buckets['rent'] ),
		'buy'      => $finish( $buckets['buy'] ),
	);
	set_transient( $cache_key, $out, 5 * MINUTE_IN_SECONDS );
	return $out;
}

function abh_library_watch_date_sql() {
	return "(watched_at IS NOT NULL AND watched_at != '' AND watched_at != '0000-00-00' AND watched_at != '0000-00-00 00:00:00')";
}

function abh_library_entry_list_offset( $row, $list ) {
	global $wpdb;
	if ( ! is_array( $row ) || empty( $row['id'] ) || ! abh_library_table_ready() ) {
		return 0;
	}
	$table   = abh_library_table();
	$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : get_current_user_id();
	$id      = (int) $row['id'];
	$created = isset( $row['created_at'] ) ? (string) $row['created_at'] : '';
	$dated   = abh_library_watch_date_sql();
	if ( $list === 'watched' || $list === 'loved' ) {
		$scope = $list === 'loved' ? 'watched = 1 AND loved = 1' : 'watched = 1';
		$at = isset( $row['watched_at'] ) ? (string) $row['watched_at'] : '';
		$has_date = $at !== '' && $at !== '0000-00-00' && $at !== '0000-00-00 00:00:00';
		if ( $has_date ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND {$scope} AND id != %d AND {$dated} AND (watched_at > %s OR (watched_at = %s AND created_at > %s) OR (watched_at = %s AND created_at = %s AND id > %d))",
					$user_id,
					$id,
					$at,
					$at,
					$created,
					$at,
					$created,
					$id
				)
			);
		}
		$dated_n = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND {$scope} AND {$dated}",
				$user_id
			)
		);
		$updated = isset( $row['updated_at'] ) ? (string) $row['updated_at'] : $created;
		$undated = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND {$scope} AND id != %d AND NOT {$dated} AND (updated_at > %s OR (updated_at = %s AND id > %d))",
				$user_id,
				$id,
				$updated,
				$updated,
				$id
			)
		);
		return $dated_n + $undated;
	}
	if ( $list === 'unwatched' ) {
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND watched = 0 AND queued = 0 AND id != %d AND (created_at > %s OR (created_at = %s AND id > %d))",
				$user_id,
				$id,
				$created,
				$created,
				$id
			)
		);
	}
	if ( $list === 'saved' ) {
		$pos = isset( $row['queue_pos'] ) ? (int) $row['queue_pos'] : 0;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE user_id = %d AND queued = 1 AND id != %d AND (queue_pos < %d OR (queue_pos = %d AND created_at > %s) OR (queue_pos = %d AND created_at = %s AND id > %d))",
				$user_id,
				$id,
				$pos,
				$pos,
				$created,
				$pos,
				$created,
				$id
			)
		);
	}
	return 0;
}

function abh_library_entry_list_url( $row, $list ) {
	$base = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( $list ) : '';
	if ( $base === '' || ! is_array( $row ) || empty( $row['id'] ) ) {
		return $base;
	}
	$per    = 48;
	$page   = (int) floor( abh_library_entry_list_offset( $row, $list ) / $per ) + 1;
	if ( $page > 1 ) {
		$base = add_query_arg( 'pg', $page, $base );
	}
	return $base . '#abh-library-' . (int) $row['id'];
}

function abh_library_viewings_query( $args = array() ) {
	global $wpdb;
	$args = wp_parse_args(
		$args,
		array(
			'user_id'        => 0,
			'q'              => '',
			'sort'           => 'date-down',
			'month'          => '',
			'page'           => 1,
			'per_page'       => 50,
			'count_only'     => false,
			'past_schedules' => false,
		)
	);
	$user_id = (int) $args['user_id'];
	if ( $user_id < 1 || ! abh_library_table_ready() ) {
		return array(
			'items'       => array(),
			'total'       => 0,
			'dated_total' => 0,
			'pages'       => 0,
			'page'        => 1,
		);
	}
	if ( ! abh_library_viewings_table_ready() ) {
		abh_library_install_viewings_table();
	}
	if ( ! abh_library_viewings_table_ready() ) {
		return array(
			'items'       => array(),
			'total'       => 0,
			'dated_total' => 0,
			'pages'       => 0,
			'page'        => 1,
		);
	}
	$args['page']     = max( 1, (int) $args['page'] );
	$args['per_page'] = max( 1, min( 500, (int) $args['per_page'] ) );
	abh_library_expire_unconfirmed_schedules( $user_id );
	$vtable           = abh_library_viewings_table();
	$ltable           = abh_library_table();
	$today            = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$past_schedules   = ! empty( $args['past_schedules'] );
	// Watched log entries, plus unconfirmed schedules. By default only those
	// whose day has not passed; past=1 keeps missed schedules on the calendar.
	$schedule_sql     = '(v.id IS NOT NULL AND v.watched_at IS NOT NULL AND v.watched_at <> \'\' AND v.watched_at <> \'0000-00-00\' AND DATE(v.created_at) < v.watched_at AND (l.watched IS NULL OR l.watched != 1)';
	if ( ! $past_schedules ) {
		$schedule_sql .= ' AND v.watched_at >= %s';
	}
	$schedule_sql    .= ')';
	$join             = " FROM {$ltable} l LEFT JOIN {$vtable} v ON v.library_id = l.id";
	$where            = array(
		'l.user_id = %d',
		'(l.watched = 1 OR ' . $schedule_sql . ')',
	);
	$vals             = array( $user_id );
	if ( ! $past_schedules ) {
		$vals[] = $today;
		// Missed planned dates stay in the journal; they leave the calendar
		// unless Show past schedules is on. Do not treat them as watches.
		$where[] = '(v.id IS NULL OR v.watched_at IS NULL OR v.watched_at NOT REGEXP %s OR v.watched_at >= %s OR DATE(v.created_at) >= v.watched_at)';
		$vals[]  = '^[0-9]{4}-[0-9]{2}-[0-9]{2}$';
		$vals[]  = $today;
	}
	$q                = trim( (string) $args['q'] );
	$q                = str_replace( array( '%', '_' ), '', $q );
	if ( $q !== '' ) {
		// Same field set as the list view: the viewings tab used to find a film
		// by its name and title only, so a UPC that matched next door found
		// nothing here.
		$where[] = '(v.format LIKE %s OR v.note LIKE %s OR l.notes LIKE %s OR l.movie_post_id IN (' . abh_search_movie_ids_sql( $q ) . '))';
		$like    = '%' . $wpdb->esc_like( $q ) . '%';
		$vals[]  = $like;
		$vals[]  = $like;
		$vals[]  = $like;
	}
	$month = is_string( $args['month'] ) ? $args['month'] : '';
	if ( $month !== '' && preg_match( '/^(\d{4})-(\d{2})$/', $month, $mm ) ) {
		$year    = $mm[1];
		$where[] = "(v.watched_at LIKE %s OR v.watched_at = %s OR v.id IS NULL OR v.watched_at IS NULL OR v.watched_at = '' OR v.watched_at = '0000-00-00')";
		$vals[]  = $month . '%';
		$vals[]  = $year;
	}
	$sql_where   = ' WHERE ' . implode( ' AND ', $where );
	$undated_sql = '(v.watched_at IS NULL OR v.watched_at = \'\' OR v.watched_at = \'0000-00-00\')';
	$total       = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . $join . $sql_where, $vals ) );
	$dated_total = (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*)' . $join . $sql_where . ' AND v.id IS NOT NULL AND NOT ' . $undated_sql,
			$vals
		)
	);
	if ( ! empty( $args['count_only'] ) ) {
		return array(
			'items'       => array(),
			'total'       => $total,
			'dated_total' => $dated_total,
			'pages'       => $total ? (int) ceil( $total / $args['per_page'] ) : 0,
			'page'        => $args['page'],
		);
	}
	$sort     = (string) $args['sort'];
	$undated  = "CASE WHEN v.id IS NULL OR {$undated_sql} THEN 1 ELSE 0 END ASC";
	$order    = $undated . ', v.watched_at DESC, l.created_at DESC, COALESCE(v.id, 0) DESC';
	if ( $sort === 'date-up' ) {
		$order = $undated . ', v.watched_at ASC, l.created_at ASC, COALESCE(v.id, 0) ASC';
	} elseif ( $sort === 'added-down' ) {
		$order = $undated . ', l.created_at DESC, v.watched_at DESC, COALESCE(v.id, 0) DESC';
	} elseif ( $sort === 'added-up' ) {
		$order = $undated . ', l.created_at ASC, v.watched_at ASC, COALESCE(v.id, 0) ASC';
	} elseif ( $sort === 'alpha-a-z' || $sort === 'alpha-z-a' ) {
		$join .= " LEFT JOIN {$wpdb->postmeta} st ON st.post_id = l.movie_post_id AND st.meta_key = 'cf_movie_name'";
		$sort_key = function_exists( 'abh_title_sort_sql' ) ? abh_title_sort_sql( 'st.meta_value' ) : 'st.meta_value';
		$order    = $sort === 'alpha-z-a'
			? $undated . ', ' . $sort_key . ' DESC, v.watched_at DESC, COALESCE(v.id, 0) DESC'
			: $undated . ', ' . $sort_key . ' ASC, v.watched_at DESC, COALESCE(v.id, 0) DESC';
	} elseif ( $sort === 'note-a-z' || $sort === 'note-z-a' ) {
		$order = $sort === 'note-z-a'
			? $undated . ', v.note DESC, l.created_at DESC, COALESCE(v.id, 0) DESC'
			: $undated . ', v.note ASC, l.created_at DESC, COALESCE(v.id, 0) DESC';
	}
	$offset = ( $args['page'] - 1 ) * $args['per_page'];
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT v.id AS viewing_id, v.watched_at, v.format, v.note, v.created_at AS viewing_created_at, l.id AS library_id, l.tmdb_id, l.movie_post_id, l.created_at, l.updated_at, l.rating, l.loved, l.watched' . $join . $sql_where . ' ORDER BY ' . $order . ' LIMIT %d OFFSET %d',
			array_merge( $vals, array( $args['per_page'], $offset ) )
		),
		ARRAY_A
	);
	$items = array();
	foreach ( (array) $rows as $row ) {
		$watched_at = function_exists( 'abh_library_sanitize_watched_at' )
			? abh_library_sanitize_watched_at( isset( $row['watched_at'] ) ? $row['watched_at'] : null )
			: null;
		$has_date   = ( $watched_at !== null && $watched_at !== '' );
		// Divider once, immediately before the first undated row in the full result set.
		$divider    = ( ! $has_date && $dated_total > 0 && ( $offset + count( $items ) ) === $dated_total );
		$display = abh_library_movie_display( $row['tmdb_id'], (int) $row['movie_post_id'] );
		$watched = isset( $row['watched'] ) ? (int) $row['watched'] : 0;
		$items[] = array(
			'viewing_id'         => ! empty( $row['viewing_id'] ) ? (int) $row['viewing_id'] : 0,
			'library_id'         => (int) $row['library_id'],
			'watched_at'         => $has_date ? (string) $watched_at : '',
			'viewing_created_at' => isset( $row['viewing_created_at'] ) ? (string) $row['viewing_created_at'] : '',
			'created_at'         => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
			'updated_at'         => isset( $row['updated_at'] ) ? (string) $row['updated_at'] : '',
			'format'             => isset( $row['format'] ) ? (string) $row['format'] : '',
			'note'               => function_exists( 'abh_library_sanitize_viewing_note' )
				? abh_library_sanitize_viewing_note( isset( $row['note'] ) ? $row['note'] : '' )
				: trim( (string) ( isset( $row['note'] ) ? $row['note'] : '' ) ),
			'tmdb_id'            => (string) $row['tmdb_id'],
			'title'              => isset( $display['title'] ) ? (string) $display['title'] : '',
			'year'               => isset( $display['year'] ) ? (string) $display['year'] : '',
			'permalink'          => isset( $display['permalink'] ) ? (string) $display['permalink'] : '',
			'poster'             => isset( $display['poster'] ) ? (string) $display['poster'] : '',
			'rating'             => isset( $row['rating'] ) ? (int) $row['rating'] : 0,
			'loved'              => ! empty( $row['loved'] ) ? 1 : 0,
			'watched'            => $watched === 1 ? 1 : 0,
			'divider_before'     => $divider,
		);
	}
	return array(
		'items'       => $items,
		'total'       => $total,
		'dated_total' => $dated_total,
		'pages'       => $total ? (int) ceil( $total / $args['per_page'] ) : 0,
		'page'        => $args['page'],
	);
}

function abh_library_viewings_latest_month( $user_id = 0 ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return '';
	}
	$date = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT v.watched_at FROM " . abh_library_table() . " l INNER JOIN " . abh_library_viewings_table() . " v ON v.library_id = l.id WHERE l.user_id = %d AND l.watched = 1 AND v.watched_at REGEXP '^[0-9]{4}-[0-9]{2}' ORDER BY v.watched_at DESC LIMIT 1",
			$user_id
		)
	);
	$date = function_exists( 'abh_library_sanitize_watched_at' ) ? abh_library_sanitize_watched_at( $date ) : $date;
	if ( ! is_string( $date ) || $date === '' ) {
		return '';
	}
	return strlen( $date ) >= 7 ? substr( $date, 0, 7 ) : '';
}

function abh_library_viewings_year_bounds( $user_id = 0, $past_schedules = false ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$now     = (int) wp_date( 'Y' );
	$bounds  = array(
		'min' => $now,
		'max' => $now,
	);
	if ( $user_id < 1 || ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return $bounds;
	}
	$today = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$sql   = "SELECT MIN(LEFT(v.watched_at, 4)) AS min_year, MAX(LEFT(v.watched_at, 4)) AS max_year FROM " . abh_library_table() . " l INNER JOIN " . abh_library_viewings_table() . " v ON v.library_id = l.id WHERE l.user_id = %d AND v.watched_at REGEXP '^[0-9]{4}' AND (l.watched = 1 OR (DATE(v.created_at) < v.watched_at AND (l.watched IS NULL OR l.watched != 1)";
	$vals  = array( $user_id );
	if ( $past_schedules ) {
		$sql .= '))';
	} else {
		$sql   .= ' AND v.watched_at >= %s))';
		$vals[] = $today;
	}
	$row = $wpdb->get_row(
		$wpdb->prepare( $sql, $vals ),
		ARRAY_A
	);
	$min = isset( $row['min_year'] ) ? (int) $row['min_year'] : 0;
	$max = isset( $row['max_year'] ) ? (int) $row['max_year'] : 0;
	$max_allowed = function_exists( 'abh_library_watched_at_max_year' ) ? abh_library_watched_at_max_year() : ( $now + 5 );
	if ( $min >= 1888 && $min <= $now ) {
		$bounds['min'] = $min;
	}
	if ( $max >= 1888 && $max <= $max_allowed ) {
		$bounds['max'] = max( $max, $now );
	}
	if ( $bounds['min'] > $bounds['max'] ) {
		$bounds['min'] = $bounds['max'];
	}
	return $bounds;
}

/**
 * Latest Y-m the calendar may open, including upcoming schedules.
 * Never earlier than this month, never later than the journal's max year.
 *
 * @param int  $user_id
 * @param bool $past_schedules
 * @return string Y-m
 */
function abh_library_calendar_max_month( $user_id = 0, $past_schedules = false ) {
	global $wpdb;
	$now = wp_date( 'Y-m' );
	$cap = sprintf(
		'%04d-12',
		function_exists( 'abh_library_watched_at_max_year' ) ? abh_library_watched_at_max_year() : ( (int) wp_date( 'Y' ) + 5 )
	);
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return $now;
	}
	$today = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$sql   = "SELECT MAX(CASE WHEN v.watched_at REGEXP '^[0-9]{4}-[0-9]{2}' THEN LEFT(v.watched_at, 7) WHEN v.watched_at REGEXP '^[0-9]{4}$' THEN CONCAT(LEFT(v.watched_at, 4), '-01') ELSE NULL END) FROM " . abh_library_table() . " l INNER JOIN " . abh_library_viewings_table() . " v ON v.library_id = l.id WHERE l.user_id = %d AND v.watched_at REGEXP '^[0-9]{4}' AND (l.watched = 1 OR (DATE(v.created_at) < v.watched_at AND (l.watched IS NULL OR l.watched != 1)";
	$vals  = array( $user_id );
	if ( $past_schedules ) {
		$sql .= '))';
	} else {
		$sql   .= ' AND v.watched_at >= %s))';
		$vals[] = $today;
	}
	$raw = $wpdb->get_var( $wpdb->prepare( $sql, $vals ) );
	$max = function_exists( 'abh_library_normalize_calendar_month' ) ? abh_library_normalize_calendar_month( (string) $raw ) : '';
	if ( $max === '' || $max < $now ) {
		return $now;
	}
	return $max > $cap ? $cap : $max;
}

/**
 * Distinct calendar days with a confirmed watch on or before today.
 *
 * Future schedules and undated Saw it rows do not count.
 *
 * @param int $user_id
 * @return int
 */
function abh_library_past_watched_date_count( $user_id = 0 ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return 0;
	}
	$today = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(DISTINCT v.watched_at)
			FROM ' . abh_library_table() . ' l
			INNER JOIN ' . abh_library_viewings_table() . ' v ON v.library_id = l.id
			WHERE l.user_id = %d
				AND l.watched = 1
				AND v.watched_at REGEXP %s
				AND v.watched_at <= %s
				AND DATE(v.created_at) >= v.watched_at',
			$user_id,
			'^[0-9]{4}-[0-9]{2}-[0-9]{2}$',
			$today
		)
	);
}

/**
 * Calendar page totals: distinct past watch days, scheduled dated rows,
 * and Saw it rows with no watch date.
 *
 * @param int  $user_id
 * @param bool $past_schedules Include unconfirmed schedules whose day has passed.
 * @return array{dated:int,scheduled:int,undated:int}
 */
function abh_library_calendar_stat_counts( $user_id = 0, $past_schedules = false ) {
	global $wpdb;
	$empty   = array(
		'dated'     => 0,
		'scheduled' => 0,
		'undated'   => 0,
	);
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! abh_library_table_ready() || ! abh_library_viewings_table_ready() ) {
		return $empty;
	}
	if ( function_exists( 'abh_library_expire_unconfirmed_schedules' ) ) {
		abh_library_expire_unconfirmed_schedules( $user_id );
	}
	$ltable = abh_library_table();
	$vtable = abh_library_viewings_table();
	$today  = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$full   = '^[0-9]{4}-[0-9]{2}-[0-9]{2}$';
	$dated  = function_exists( 'abh_library_past_watched_date_count' )
		? abh_library_past_watched_date_count( $user_id )
		: 0;
	$sched_sql  = "SELECT COUNT(*) FROM {$ltable} l INNER JOIN {$vtable} v ON v.library_id = l.id
		WHERE l.user_id = %d AND v.watched_at REGEXP %s AND (
			(l.watched = 1 AND v.watched_at > %s)
			OR (
				(l.watched IS NULL OR l.watched != 1)
				AND DATE(v.created_at) < v.watched_at";
	$sched_vals = array( $user_id, $full, $today );
	if ( $past_schedules ) {
		$sched_sql .= '))';
	} else {
		$sched_sql   .= ' AND v.watched_at >= %s))';
		$sched_vals[] = $today;
	}
	$scheduled = (int) $wpdb->get_var( $wpdb->prepare( $sched_sql, $sched_vals ) );
	$undated   = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(DISTINCT l.id) FROM {$ltable} l
			LEFT JOIN {$vtable} v ON v.library_id = l.id
			WHERE l.user_id = %d
				AND l.watched = 1
				AND NOT EXISTS (
					SELECT 1 FROM {$vtable} d
					WHERE d.library_id = l.id
						AND d.watched_at IS NOT NULL
						AND d.watched_at <> ''
						AND d.watched_at <> '0000-00-00'
				)",
			$user_id
		)
	);
	return array(
		'dated'     => $dated,
		'scheduled' => $scheduled,
		'undated'   => $undated,
	);
}

/**
 * Library entry counts for the Users list.
 *
 * @param int[] $user_ids
 * @return array<int,int>
 */
function abh_user_library_counts( $user_ids ) {
	static $cache = array();
	$need        = array();
	foreach ( (array) $user_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 && ! isset( $cache[ $id ] ) ) {
			$need[] = $id;
		}
	}
	if ( $need && abh_library_table_ready() ) {
		global $wpdb;
		$in   = implode( ',', $need );
		$table = abh_library_table();
		$rows  = $wpdb->get_results( "SELECT user_id, COUNT(*) AS n FROM {$table} WHERE user_id IN ({$in}) GROUP BY user_id" );
		foreach ( $need as $id ) {
			$cache[ $id ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$cache[ (int) $row->user_id ] = (int) $row->n;
		}
	} elseif ( $need ) {
		foreach ( $need as $id ) {
			$cache[ $id ] = 0;
		}
	}
	return $cache;
}

/**
 * Movie pages first created from a member's header search.
 *
 * @param int[] $user_ids
 * @return array<int,int>
 */
function abh_user_search_page_counts( $user_ids ) {
	static $cache = array();
	$need        = array();
	foreach ( (array) $user_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 && ! isset( $cache[ $id ] ) ) {
			$need[] = $id;
		}
	}
	if ( $need ) {
		global $wpdb;
		$in   = implode( ',', array_map( 'strval', $need ) );
		$rows = $wpdb->get_results(
			"SELECT meta_value AS user_id, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = 'abh_search_created_by' AND meta_value IN ({$in}) GROUP BY meta_value"
		);
		foreach ( $need as $id ) {
			$cache[ $id ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$cache[ (int) $row->user_id ] = (int) $row->n;
		}
	}
	return $cache;
}

function abh_users_list_ids_for_stats( $fallback_id ) {
	$ids = array( (int) $fallback_id );
	global $wp_list_table;
	if ( isset( $wp_list_table ) && is_object( $wp_list_table ) && ! empty( $wp_list_table->items ) ) {
		$ids = array_map( 'intval', wp_list_pluck( $wp_list_table->items, 'ID' ) );
	}
	return $ids;
}

add_filter(
	'manage_users_columns',
	function ( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( $key === 'role' ) {
				$out['abh_joined']    = 'Date Joined';
				$out['abh_confirmed'] = 'Confirmed';
			}
			if ( $key === 'abh_comments' || ( $key === 'posts' && ! isset( $columns['abh_comments'] ) ) ) {
				$out['abh_library']       = 'Library';
				$out['abh_pages_created'] = 'Pages Created';
			}
		}
		if ( ! isset( $out['abh_joined'] ) ) {
			$out['abh_joined']    = 'Date Joined';
			$out['abh_confirmed'] = 'Confirmed';
		}
		if ( ! isset( $out['abh_library'] ) ) {
			$out['abh_library']       = 'Library';
			$out['abh_pages_created'] = 'Pages Created';
		}
		return $out;
	},
	20
);

add_filter(
	'manage_users_custom_column',
	function ( $output, $column_name, $user_id ) {
		if ( $column_name === 'abh_joined' ) {
			$user = get_userdata( (int) $user_id );
			$raw  = ( $user && ! empty( $user->user_registered ) ) ? (string) $user->user_registered : '';
			if ( $raw === '' || $raw === '0000-00-00 00:00:00' ) {
				return '—';
			}
			return esc_html( mysql2date( 'M j, Y', $raw ) );
		}
		if ( $column_name === 'abh_confirmed' ) {
			$ok = function_exists( 'abh_user_email_is_verified' ) && abh_user_email_is_verified( (int) $user_id );
			if ( $ok ) {
				return 'Yes';
			}
			return '<span style="color:#b32d2e">No</span>';
		}
		if ( $column_name !== 'abh_library' && $column_name !== 'abh_pages_created' ) {
			return $output;
		}
		static $lib   = null;
		static $pages = null;
		if ( $lib === null || $pages === null ) {
			$ids   = abh_users_list_ids_for_stats( $user_id );
			$lib   = abh_user_library_counts( $ids );
			$pages = abh_user_search_page_counts( $ids );
		}
		$user_id = (int) $user_id;
		if ( $column_name === 'abh_library' ) {
			$n = isset( $lib[ $user_id ] ) ? (int) $lib[ $user_id ] : 0;
			return esc_html( (string) $n );
		}
		$n = isset( $pages[ $user_id ] ) ? (int) $pages[ $user_id ] : 0;
		if ( $n < 1 ) {
			return '0';
		}
		$url = abh_user_created_pages_url( $user_id );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $n ) . '</a>';
	},
	10,
	3
);

add_action(
	'load-users.php',
	function () {
		if ( isset( $_GET['orderby'] ) || isset( $_REQUEST['orderby'] ) ) {
			return;
		}
		if ( ! empty( $_GET['page'] ) ) {
			return;
		}
		$_GET['orderby']     = 'registered';
		$_REQUEST['orderby'] = 'registered';
		$_GET['order']       = 'desc';
		$_REQUEST['order']   = 'desc';
	},
	0
);

add_filter(
	'users_list_table_query_args',
	function ( $args ) {
		if ( isset( $_GET['orderby'] ) || isset( $_REQUEST['orderby'] ) ) {
			return $args;
		}
		$args['orderby'] = 'registered';
		$args['order']   = 'DESC';
		return $args;
	}
);

add_filter(
	'manage_users_sortable_columns',
	function ( $cols ) {
		$cols['abh_joined']        = 'registered';
		$cols['abh_confirmed']     = 'abh_confirmed';
		$cols['abh_library']       = 'abh_library';
		$cols['abh_pages_created'] = 'abh_pages_created';
		return $cols;
	}
);

add_action(
	'pre_user_query',
	function ( $query ) {
		if ( ! is_admin() || ! $query instanceof WP_User_Query ) {
			return;
		}
		$orderby = $query->get( 'orderby' );
		if ( ! in_array( $orderby, array( 'abh_library', 'abh_pages_created', 'abh_confirmed' ), true ) ) {
			return;
		}
		global $wpdb;
		$order = strtoupper( (string) $query->get( 'order' ) ) === 'ASC' ? 'ASC' : 'DESC';
		if ( $orderby === 'abh_confirmed' ) {
			$query->query_from .= " LEFT JOIN {$wpdb->usermeta} abh_ver ON abh_ver.user_id = {$wpdb->users}.ID AND abh_ver.meta_key = 'abh_email_verified'";
			$query->query_orderby = "ORDER BY (CASE WHEN IFNULL(abh_ver.meta_value,'') = '0' THEN 0 ELSE 1 END) {$order}, {$wpdb->users}.user_login ASC";
			return;
		}
		if ( $orderby === 'abh_library' ) {
			if ( ! abh_library_table_ready() ) {
				return;
			}
			$table = abh_library_table();
			$query->query_from .= " LEFT JOIN ( SELECT user_id, COUNT(*) AS n FROM {$table} GROUP BY user_id ) abh_lib_n ON abh_lib_n.user_id = {$wpdb->users}.ID";
			$query->query_orderby = "ORDER BY IFNULL(abh_lib_n.n, 0) {$order}, {$wpdb->users}.user_login ASC";
			return;
		}
		$query->query_from .= " LEFT JOIN ( SELECT CAST(meta_value AS UNSIGNED) AS uid, COUNT(*) AS n FROM {$wpdb->postmeta} WHERE meta_key = 'abh_search_created_by' GROUP BY uid ) abh_pages_n ON abh_pages_n.uid = {$wpdb->users}.ID";
		$query->query_orderby = "ORDER BY IFNULL(abh_pages_n.n, 0) {$order}, {$wpdb->users}.user_login ASC";
	}
);

function abh_render_user_library_stats( $user ) {
	if ( ! $user || ! current_user_can( 'list_users' ) ) {
		return;
	}
	$user_id = (int) $user->ID;
	$lib     = abh_user_library_counts( array( $user_id ) );
	$pages   = abh_user_search_page_counts( array( $user_id ) );
	$lib_n   = isset( $lib[ $user_id ] ) ? (int) $lib[ $user_id ] : 0;
	$page_n  = isset( $pages[ $user_id ] ) ? (int) $pages[ $user_id ] : 0;
	$joined = '';
	if ( ! empty( $user->user_registered ) && $user->user_registered !== '0000-00-00 00:00:00' ) {
		$joined = mysql2date( 'M j, Y', (string) $user->user_registered );
	}
	$confirmed = function_exists( 'abh_user_email_is_verified' ) && abh_user_email_is_verified( $user );
	echo '<h2>Library Usage</h2>';
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th>Date Joined</th><td>' . ( $joined !== '' ? esc_html( $joined ) : '—' ) . '</td></tr>';
	echo '<tr><th>Confirmed Email</th><td>' . ( $confirmed ? 'Yes' : 'No' );
	echo '<p class="description">Yes if they clicked the signup email, signed in with Google, or were already an account before confirmation. No if the confirmation email is still outstanding.</p></td></tr>';
	echo '<tr><th>Movies in Library</th><td>' . esc_html( (string) $lib_n ) . '</td></tr>';
	echo '<tr><th>Movie Pages Created From Search</th><td>';
	if ( $page_n > 0 ) {
		echo '<a href="' . esc_url( abh_user_created_pages_url( $user_id ) ) . '">' . esc_html( (string) $page_n ) . '</a>';
	} else {
		echo '0';
	}
	echo '<p class="description">Counted when this member’s search creates a movie page that did not exist yet. Earlier searches were not recorded.</p></td></tr>';
	echo '</tbody></table>';
}

add_action( 'edit_user_profile', 'abh_render_user_library_stats' );
add_action( 'show_user_profile', 'abh_render_user_library_stats' );

function abh_user_created_pages_url( $user_id ) {
	return admin_url( 'users.php?page=abh-user-created-pages&user_id=' . (int) $user_id );
}

function abh_user_search_created_movie_posts( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$q = new WP_Query(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'any',
			'posts_per_page' => 500,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_key'       => 'abh_search_created_by',
			'meta_value'     => (string) $user_id,
			'no_found_rows'  => true,
		)
	);
	return is_array( $q->posts ) ? $q->posts : array();
}

function abh_render_user_created_pages_screen() {
	if ( ! current_user_can( 'list_users' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to list users.' ) );
	}
	$user_id = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0;
	$user    = $user_id ? get_userdata( $user_id ) : null;
	echo '<div class="wrap">';
	echo '<h1>Pages Created</h1>';
	echo '<p><a href="' . esc_url( admin_url( 'users.php' ) ) . '">&larr; All Users</a>';
	if ( $user ) {
		echo ' &nbsp;|&nbsp; <a href="' . esc_url( get_edit_user_link( $user_id ) ) . '">Edit ' . esc_html( $user->user_login ) . '</a>';
	}
	echo '</p>';
	if ( ! $user ) {
		echo '<p>No user selected.</p></div>';
		return;
	}
	$who   = $user->display_name !== '' ? $user->display_name : $user->user_login;
	$posts = abh_user_search_created_movie_posts( $user_id );
	echo '<p>Movie pages first created from <strong>' . esc_html( $who ) . '</strong>’s search.</p>';
	if ( ! $posts ) {
		echo '<p>None yet. This only includes searches after tracking started.</p></div>';
		return;
	}
	echo '<table class="widefat striped" style="max-width:960px">';
	echo '<thead><tr><th>Movie</th><th>URL</th></tr></thead><tbody>';
	foreach ( $posts as $post ) {
		$title = get_the_title( $post );
		if ( $title === '' ) {
			$title = '(no title)';
		}
		$edit = get_edit_post_link( $post->ID, 'raw' );
		$url  = get_permalink( $post );
		echo '<tr><td>';
		if ( $edit ) {
			echo '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>';
		} else {
			echo esc_html( $title );
		}
		echo '</td><td>';
		if ( $url ) {
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
		} else {
			echo '—';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table></div>';
}

add_action(
	'admin_menu',
	function () {
		add_users_page(
			'Pages Created',
			'Pages Created',
			'list_users',
			'abh-user-created-pages',
			'abh_render_user_created_pages_screen'
		);
		remove_submenu_page( 'users.php', 'abh-user-created-pages' );
	},
	99
);

if ( is_readable( __DIR__ . '/library-import.php' ) ) {
	require_once __DIR__ . '/library-import.php';
}
