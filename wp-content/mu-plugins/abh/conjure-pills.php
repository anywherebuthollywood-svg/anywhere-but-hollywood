<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-movie Conjure pill index. Cloud and pick read this instead of scanning
 * overviews on every request. Filled when terms_for_post runs and by a
 * backfill cron over films that already sit on someone's shelf.
 */
define( 'ABH_CONJURE_PILLS_DB_VERSION', 1 );
define( 'ABH_CONJURE_PILLS_BACKFILL_BATCH', 80 );

function abh_conjure_pills_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_movie_pills';
}

function abh_conjure_pills_table_ready() {
	global $wpdb;
	static $ready = null;
	if ( $ready === true ) {
		return true;
	}
	$table = abh_conjure_pills_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	$ready = $found === $table;
	return $ready;
}

function abh_conjure_pills_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_conjure_pills_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		post_id bigint(20) unsigned NOT NULL,
		pill_id varchar(190) NOT NULL DEFAULT '',
		pill_label varchar(190) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY post_pill (post_id, pill_id),
		KEY pill_id (pill_id),
		KEY post_id (post_id)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'abh_conjure_pills_db_version', ABH_CONJURE_PILLS_DB_VERSION, true );
	return abh_conjure_pills_table_ready();
}

add_action(
	'init',
	function () {
		if ( (int) get_option( 'abh_conjure_pills_db_version', 0 ) < ABH_CONJURE_PILLS_DB_VERSION ) {
			abh_conjure_pills_install_table();
		}
		if ( get_option( 'abh_conjure_pills_backfill_done' ) ) {
			$hook = wp_next_scheduled( 'abh_conjure_pills_backfill' );
			if ( $hook ) {
				wp_unschedule_event( $hook, 'abh_conjure_pills_backfill' );
			}
			return;
		}
		if ( wp_doing_ajax() ) {
			return;
		}
		if ( ! wp_next_scheduled( 'abh_conjure_pills_backfill' ) ) {
			wp_schedule_event( time() + 8, 'hourly', 'abh_conjure_pills_backfill' );
		}
	},
	6
);

add_action( 'abh_conjure_pills_backfill', 'abh_conjure_pills_backfill_tick' );

/**
 * @var array<int,array<string,string>|true>
 */
function abh_conjure_pills_store( $replace = null ) {
	static $map = array();
	if ( is_array( $replace ) ) {
		foreach ( $replace as $pid => $terms ) {
			$map[ (int) $pid ] = $terms;
		}
	}
	return $map;
}

function abh_conjure_pills_prime( $post_ids ) {
	global $wpdb;
	$post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $post_ids ) ) ) );
	if ( ! $post_ids || ! abh_conjure_pills_table_ready() ) {
		return;
	}
	$map  = abh_conjure_pills_store();
	$need = array();
	foreach ( $post_ids as $pid ) {
		if ( ! isset( $map[ $pid ] ) ) {
			$need[] = $pid;
		}
	}
	if ( ! $need ) {
		return;
	}
	$table = abh_conjure_pills_table();
	$found = array();
	foreach ( array_chunk( $need, 400 ) as $chunk ) {
		$in   = implode( ',', $chunk );
		$rows = $wpdb->get_results( "SELECT post_id, pill_id, pill_label FROM {$table} WHERE post_id IN ({$in})" );
		foreach ( (array) $rows as $row ) {
			$pid = (int) $row->post_id;
			if ( ! isset( $found[ $pid ] ) ) {
				$found[ $pid ] = array();
			}
			$id = (string) $row->pill_id;
			if ( $id === '' ) {
				continue;
			}
			$label = (string) $row->pill_label;
			$found[ $pid ][ $id ] = $label !== '' ? $label : $id;
		}
	}
	$add = array();
	foreach ( $need as $pid ) {
		if ( isset( $found[ $pid ] ) ) {
			$add[ $pid ] = $found[ $pid ];
		}
	}
	if ( $add ) {
		abh_conjure_pills_store( $add );
	}
}

function abh_conjure_pills_cached_terms( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return null;
	}
	$map = abh_conjure_pills_store();
	if ( isset( $map[ $post_id ] ) ) {
		return is_array( $map[ $post_id ] ) ? $map[ $post_id ] : array();
	}
	abh_conjure_pills_prime( array( $post_id ) );
	$map = abh_conjure_pills_store();
	return isset( $map[ $post_id ] ) && is_array( $map[ $post_id ] ) ? $map[ $post_id ] : null;
}

function abh_conjure_pills_persist( $post_id, $terms ) {
	global $wpdb;
	$post_id = (int) $post_id;
	if ( $post_id < 1 || ! abh_conjure_pills_table_ready() ) {
		return;
	}
	$terms = is_array( $terms ) ? $terms : array();
	$rows  = array();
	foreach ( $terms as $slug => $term ) {
		$label = function_exists( 'abh_conjure_flavor_label' ) ? abh_conjure_flavor_label( $term ) : (string) $term;
		$id    = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $label !== '' ? $label : (string) $term ) : sanitize_title( (string) $slug );
		if ( $id === '' ) {
			continue;
		}
		$rows[ $id ] = $label !== '' ? $label : (string) $term;
	}
	$table = abh_conjure_pills_table();
	$wpdb->delete( $table, array( 'post_id' => $post_id ), array( '%d' ) );
	$values = array();
	if ( ! $rows ) {
		$values[] = $wpdb->prepare( '(%d,%s,%s)', $post_id, '', '' );
	} else {
		foreach ( $rows as $id => $label ) {
			$values[] = $wpdb->prepare( '(%d,%s,%s)', $post_id, $id, $label );
		}
	}
	$wpdb->query( "INSERT INTO {$table} (post_id, pill_id, pill_label) VALUES " . implode( ',', $values ) );
	abh_conjure_pills_store( array( $post_id => $rows ) );
}

/**
 * Shelf films that carry any of the selected pill ids, plus films not indexed yet.
 *
 * @param int[]    $post_ids
 * @param string[] $moods
 * @return int[]|null
 */
function abh_conjure_shelf_ids_with_pills( $post_ids, $moods ) {
	global $wpdb;
	$post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $post_ids ) ) ) );
	$moods    = array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) $moods ) ) ) );
	if ( ! $post_ids || ! $moods || ! abh_conjure_pills_table_ready() ) {
		return null;
	}
	abh_conjure_pills_prime( $post_ids );
	$map        = abh_conjure_pills_store();
	$unindexed  = array();
	$indexed    = array();
	foreach ( $post_ids as $pid ) {
		if ( isset( $map[ $pid ] ) ) {
			$indexed[] = $pid;
		} else {
			$unindexed[] = $pid;
		}
	}
	if ( ! $indexed ) {
		return null;
	}
	$table   = abh_conjure_pills_table();
	$hits    = array();
	$mood_in = implode( ',', array_map( static function ( $id ) use ( $wpdb ) {
		return $wpdb->prepare( '%s', $id );
	}, $moods ) );
	foreach ( array_chunk( $indexed, 400 ) as $chunk ) {
		$in  = implode( ',', $chunk );
		$col = $wpdb->get_col( "SELECT DISTINCT post_id FROM {$table} WHERE post_id IN ({$in}) AND pill_id IN ({$mood_in})" );
		foreach ( (array) $col as $pid ) {
			$hits[ (int) $pid ] = true;
		}
	}
	foreach ( $unindexed as $pid ) {
		$hits[ $pid ] = true;
	}
	return array_keys( $hits );
}

function abh_conjure_pills_backfill_pending_ids( $limit = 80 ) {
	global $wpdb;
	$limit = max( 1, min( 400, (int) $limit ) );
	if ( ! abh_conjure_pills_table_ready() || ! function_exists( 'abh_library_table' ) || ! function_exists( 'abh_library_table_ready' ) || ! abh_library_table_ready() ) {
		return array();
	}
	$library = abh_library_table();
	$pills   = abh_conjure_pills_table();
	$cursor  = (int) get_option( 'abh_conjure_pills_backfill_cursor', 0 );
	$sql     = $wpdb->prepare(
		"SELECT DISTINCT l.movie_post_id
		FROM {$library} l
		LEFT JOIN {$pills} p ON p.post_id = l.movie_post_id
		WHERE l.movie_post_id > %d AND p.post_id IS NULL
		ORDER BY l.movie_post_id ASC
		LIMIT %d",
		$cursor,
		$limit
	);
	return array_map( 'intval', (array) $wpdb->get_col( $sql ) );
}

function abh_conjure_pills_backfill_batch( $limit = ABH_CONJURE_PILLS_BACKFILL_BATCH ) {
	$GLOBALS['abh_conjure_skip_tmdb_kw'] = true;
	$ids = abh_conjure_pills_backfill_pending_ids( $limit );
	$n   = 0;
	foreach ( $ids as $pid ) {
		if ( $pid < 1 ) {
			continue;
		}
		if ( function_exists( 'abh_conjure_terms_for_post' ) ) {
			abh_conjure_terms_for_post( $pid );
		}
		update_option( 'abh_conjure_pills_backfill_cursor', $pid, true );
		$n++;
	}
	unset( $GLOBALS['abh_conjure_skip_tmdb_kw'] );
	$more = abh_conjure_pills_backfill_pending_ids( 1 );
	$done = ! $more;
	if ( $done ) {
		update_option( 'abh_conjure_pills_backfill_done', 1, true );
		delete_option( 'abh_conjure_pills_backfill_cursor' );
	}
	return array(
		'done'    => $done,
		'indexed' => $n,
		'last'    => $ids ? (int) end( $ids ) : 0,
	);
}

function abh_conjure_pills_backfill_tick() {
	if ( get_option( 'abh_conjure_pills_backfill_done' ) ) {
		return;
	}
	if ( wp_doing_ajax() ) {
		return;
	}
	$lock = get_transient( 'abh_conjure_pills_backfill_lock' );
	if ( $lock ) {
		return;
	}
	set_transient( 'abh_conjure_pills_backfill_lock', 1, 120 );
	$result = abh_conjure_pills_backfill_batch( ABH_CONJURE_PILLS_BACKFILL_BATCH );
	delete_transient( 'abh_conjure_pills_backfill_lock' );
	if ( empty( $result['done'] ) && ! wp_next_scheduled( 'abh_conjure_pills_backfill' ) ) {
		wp_schedule_single_event( time() + 15, 'abh_conjure_pills_backfill' );
	}
}
