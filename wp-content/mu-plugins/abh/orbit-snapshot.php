<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A copy of the boutique facts Orbit DVD answers with, kept here so the leg that
 * covers out-of-print pressings cannot be switched off from the outside.
 *
 * Why it is here. The leg's whole value is the pressing no in-print catalog
 * carries — Twilight Time's The Fury, and the barcode its SKU holds — and that
 * value sits behind a shop that defends itself: a burst earns a challenge page,
 * and the block outlives the burst (robots.txt was still refused while it held).
 * A block that lasts is a catalog that can no longer be read, so the facts are
 * filed as they arrive: one row per pressing, holding the reading a row needs
 * rather than the shop's presentation of it.
 *
 * What is kept, and what is not. The row is the fact row: the title, the type,
 * the tags, the vendor, and the reading the leg takes from them — the format,
 * the label, the region, the year, and the barcode. Images, prices, stock levels
 * and the rest of the page are not copied, because they are the shop's own
 * listing rather than a fact about the disc; what is kept is the part that says
 * a disc exists, who pressed it, and what its barcode is.
 *
 * The shop is always asked first. This copy is read only when the leg cannot ask
 * — a refusal inside its cooldown, or a request that failed — so the row still
 * answers while the shop is closed, and the search does not quietly stop using
 * the shop the moment it has a copy of it. Rows from here are marked
 * (abh_orbit_snapshot_rows() tags them), which is what lets the admin be told a
 * copy was used and may have gone stale.
 *
 * The copy grows two ways. Every search files what it read, which costs nothing
 * extra, and a weekly walk asks for one page at a time until the catalog has
 * been covered — a slow walk on purpose, on the same budget and cooldown as
 * everything else, so building the copy is a few requests a week rather than a
 * crawl. A copy of the whole catalog is exported beside this file when a walk
 * finishes, into exports/orbit-products.json beside this file, and a table that
 * arrives empty is refilled from that export — so the catalog survives a deploy
 * that did not carry the table, or a plugin that drops it. That export is
 * committed, like every other file in that directory, because a copy that only
 * exists on the machine that wrote it is not a copy.
 */

/**
 * The version of the filing, so the table is built once and rebuilt when its
 * shape changes.
 */
function abh_orbit_snapshot_version() {
	return '20261004';
}

function abh_orbit_snapshot_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_orbit_products';
}

function abh_orbit_snapshot_ready() {
	global $wpdb;
	$table = abh_orbit_snapshot_table();
	return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
}

/**
 * Build the table when it is missing or the shape has moved on.
 *
 * The title key carries the index: a lookup for a film is a prefix match on the
 * shop's own title, normalised the same way the title test normalises it, so the
 * query narrows to a handful of rows and the title test in PHP stays the
 * authority on whether a row really names the film.
 */
function abh_orbit_snapshot_maybe_install() {
	if ( get_option( 'abh_orbit_snapshot_db' ) === abh_orbit_snapshot_version() && abh_orbit_snapshot_ready() ) {
		return true;
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	global $wpdb;
	$table   = abh_orbit_snapshot_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		handle varchar(191) NOT NULL,
		title_key varchar(191) NOT NULL,
		title varchar(191) NOT NULL,
		product_type varchar(64) NOT NULL DEFAULT '',
		tags text,
		vendor varchar(191) NOT NULL DEFAULT '',
		format varchar(32) NOT NULL DEFAULT '',
		label varchar(191) NOT NULL DEFAULT '',
		region varchar(32) NOT NULL DEFAULT '',
		year varchar(4) NOT NULL DEFAULT '',
		upc varchar(20) NOT NULL DEFAULT '',
		available tinyint(1) NOT NULL DEFAULT 0,
		seen_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY handle (handle),
		KEY title_key (title_key)
	) {$charset};";
	dbDelta( $sql );
	if ( abh_orbit_snapshot_ready() ) {
		update_option( 'abh_orbit_snapshot_db', abh_orbit_snapshot_version(), true );
		// A table that has just been built holds nothing, whether this is a
		// first install or a table a deploy left behind: either way the copy
		// beside this file is what puts the catalog back.
		$have = abh_orbit_snapshot_counts();
		if ( empty( $have['rows'] ) && function_exists( 'abh_orbit_snapshot_restore' ) ) {
			abh_orbit_snapshot_restore();
		}
		return true;
	}
	return false;
}

add_action( 'init', 'abh_orbit_snapshot_maybe_install' );

/**
 * Cut a string to a column without splitting a character in half.
 */
function abh_orbit_snapshot_cut( $text, $length ) {
	$text   = (string) $text;
	$length = max( 0, (int) $length );
	if ( function_exists( 'mb_substr' ) ) {
		return mb_substr( $text, 0, $length );
	}
	return substr( $text, 0, $length );
}

/**
 * The key a title is filed and found under: the same normalisation the title
 * test uses, so the query and the test agree about what a title says.
 */
function abh_orbit_snapshot_title_key( $title ) {
	return function_exists( 'abh_ebay_norm_text' ) ? abh_ebay_norm_text( $title ) : strtolower( trim( (string) $title ) );
}

/**
 * One product reduced to the row this filing keeps, or null when it is not a
 * pressing at all.
 *
 * The readers are asked with no film, and that is the point: what is filed is
 * what the press says about itself — the year the shop wrote into its own title,
 * the region written into its description — rather than a reading that depended
 * on which film happened to be searched for when the row arrived. A poster, a
 * soundtrack, or a row the shop typed no format into is dropped here the way the
 * live leg drops it.
 *
 * @param array $product
 * @return array|null
 */
function abh_orbit_snapshot_facts( $product ) {
	if ( ! is_array( $product ) || empty( $product['title'] ) ) {
		return null;
	}
	$handle = isset( $product['handle'] ) ? (string) $product['handle'] : '';
	$handle = trim( (string) preg_replace( '/[^A-Za-z0-9._-]/', '', $handle ) );
	$title  = trim( (string) $product['title'] );
	if ( $handle === '' || $title === '' ) {
		return null;
	}
	$fields = function_exists( 'abh_orbit_product_to_fields' ) ? abh_orbit_product_to_fields( $product, array() ) : array();
	if ( ! is_array( $fields ) || empty( $fields['format'] ) ) {
		return null;
	}
	$tags = array();
	foreach ( (array) ( isset( $product['tags'] ) ? $product['tags'] : array() ) as $tag ) {
		$tag = trim( (string) $tag );
		if ( $tag !== '' ) {
			$tags[] = $tag;
		}
	}
	return array(
		'handle'       => abh_orbit_snapshot_cut( $handle, 191 ),
		'title_key'    => abh_orbit_snapshot_cut( abh_orbit_snapshot_title_key( $title ), 191 ),
		'title'        => abh_orbit_snapshot_cut( $title, 191 ),
		'product_type' => abh_orbit_snapshot_cut( trim( (string) abh_orbit_product_type( $product ) ), 64 ),
		'tags'         => abh_orbit_snapshot_cut( implode( chr( 10 ), $tags ), 1000 ),
		'vendor'       => abh_orbit_snapshot_cut( trim( (string) ( isset( $product['vendor'] ) ? $product['vendor'] : '' ) ), 191 ),
		'format'       => abh_orbit_snapshot_cut( (string) $fields['format'], 32 ),
		'label'        => abh_orbit_snapshot_cut( (string) $fields['label'], 191 ),
		'region'       => abh_orbit_snapshot_cut( (string) $fields['region'], 32 ),
		'year'         => abh_orbit_snapshot_cut( (string) $fields['year'], 4 ),
		'upc'          => abh_orbit_snapshot_cut( (string) $fields['upc'], 20 ),
		'available'    => ( function_exists( 'abh_orbit_available' ) && abh_orbit_available( $product ) ) ? 1 : 0,
		'seen_at'      => current_time( 'mysql' ),
	);
}

/**
 * File what a search answered with, or a page of the walk.
 *
 * A handle is the shop's own id for a product, so a second sighting replaces the
 * row rather than adding one: the newest reading of a pressing is what is kept,
 * and what the caller is told is the number of rows written rather than the
 * number of sightings.
 *
 * @param array $products
 * @return int Rows written.
 */
function abh_orbit_snapshot_remember( $products ) {
	global $wpdb;
	$products = is_array( $products ) ? $products : array();
	if ( ! $products || ! abh_orbit_snapshot_maybe_install() ) {
		return 0;
	}
	$columns = array( 'handle', 'title_key', 'title', 'product_type', 'tags', 'vendor', 'format', 'label', 'region', 'year', 'upc', 'available', 'seen_at' );
	$table   = abh_orbit_snapshot_table();
	$written = 0;
	$batch   = array();
	$flush   = function () use ( &$batch, &$written, $columns, $table, $wpdb ) {
		if ( ! $batch ) {
			return;
		}
		$values = array();
		foreach ( $batch as $row ) {
			$place = array();
			foreach ( $columns as $column ) {
				$place[] = $column === 'available' ? (int) $row[ $column ] : $wpdb->prepare( '%s', (string) $row[ $column ] );
			}
			$values[] = '(' . implode( ', ', $place ) . ')';
		}
		$wpdb->query( 'REPLACE INTO ' . $table . ' (' . implode( ', ', $columns ) . ') VALUES ' . implode( ', ', $values ) );
		$written += count( $batch );
		$batch    = array();
	};
	foreach ( $products as $product ) {
		$facts = abh_orbit_snapshot_facts( $product );
		if ( ! $facts ) {
			continue;
		}
		$batch[] = $facts;
		if ( count( $batch ) >= 100 ) {
			$flush();
		}
	}
	$flush();
	return $written;
}

/**
 * The titles a film is looked up under: its name, and the same name without a
 * leading article, which is the pair the shared title test accepts.
 *
 * @param array $facts
 * @return array
 */
function abh_orbit_snapshot_needles( $facts ) {
	if ( ! is_array( $facts ) ) {
		return array();
	}
	$out = array();
	foreach ( array( 'title', 'original_title' ) as $key ) {
		$want = isset( $facts[ $key ] ) ? abh_orbit_snapshot_title_key( $facts[ $key ] ) : '';
		if ( $want === '' || strlen( $want ) < 2 ) {
			continue;
		}
		$bare = (string) preg_replace( '/^(the|a|an)\s+/', '', $want );
		foreach ( array( $want, $bare ) as $needle ) {
			if ( $needle !== '' && ! in_array( $needle, $out, true ) ) {
				$out[] = $needle;
			}
		}
	}
	return $out;
}

/**
 * The rows this copy can answer a film with, in the shape the live leg answers
 * in, or none.
 *
 * The query narrows on the title key, and the shared title test in PHP stays the
 * authority on whether a row names the film — the shop's own search is loose, and
 * this copy must not be looser than the leg it stands in for. The live leg's
 * per-pressing rules are applied as well: two copies of one disc read as one row,
 * no format answers more than twice, and the film's own year is never kept as the
 * disc's year, which is the one reading the live path takes with a film in hand.
 *
 * Every row is tagged, so one that came from here is never mistaken for a row the
 * shop just answered with.
 *
 * @param array $facts
 * @param int   $limit
 * @return array
 */
function abh_orbit_snapshot_rows( $facts, $limit = 4 ) {
	global $wpdb;
	if ( ! abh_orbit_snapshot_ready() ) {
		return array();
	}
	$needles = abh_orbit_snapshot_needles( $facts );
	if ( ! $needles ) {
		return array();
	}
	$or   = array();
	$args = array();
	foreach ( $needles as $needle ) {
		$or[]   = '(title_key = %s OR title_key LIKE %s)';
		$args[] = $needle;
		$args[] = $wpdb->esc_like( $needle ) . ' %';
	}
	$table = abh_orbit_snapshot_table();
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT title, format, label, region, year, upc FROM ' . $table . ' WHERE ' . implode( ' OR ', $or ) . ' ORDER BY available DESC, id ASC LIMIT 40',
			$args
		),
		ARRAY_A
	);
	if ( ! is_array( $rows ) ) {
		return array();
	}
	$film_year = isset( $facts['year'] ) ? (string) $facts['year'] : '';
	$out       = array();
	$seen      = array();
	$seen_upc  = array();
	$count     = array();
	foreach ( $rows as $row ) {
		if ( ! function_exists( 'abh_orbit_title_names_film' ) || ! abh_orbit_title_names_film( (string) $row['title'], $facts ) ) {
			continue;
		}
		$fields = function_exists( 'abh_disc_sanitize_fields' )
			? abh_disc_sanitize_fields(
				array(
					'format' => $row['format'],
					'label'  => $row['label'],
					'region' => $row['region'],
					'year'   => $row['year'],
					'upc'    => $row['upc'],
				)
			)
			: $row;
		if ( empty( $fields['format'] ) ) {
			continue;
		}
		if ( $fields['year'] !== '' && $film_year !== '' && $fields['year'] === $film_year ) {
			$fields['year'] = '';
		}
		$format = $fields['format'];
		if ( ! isset( $count[ $format ] ) ) {
			$count[ $format ] = 0;
		}
		if ( $count[ $format ] >= 2 ) {
			continue;
		}
		$key = $format . '|' . strtolower( (string) $fields['label'] ) . '|' . $fields['upc'];
		if ( isset( $seen[ $key ] ) || ( $fields['upc'] !== '' && isset( $seen_upc[ $fields['upc'] ] ) ) ) {
			continue;
		}
		$seen[ $key ] = true;
		if ( $fields['upc'] !== '' ) {
			$seen_upc[ $fields['upc'] ] = true;
		}
		$count[ $format ]++;
		$fields['provider'] = 'orbit_snapshot';
		$out[]              = $fields;
		if ( count( $out ) >= max( 1, (int) $limit ) ) {
			break;
		}
	}
	return $out;
}

/**
 * How many pressings are filed, and when the last one was seen.
 *
 * @return array
 */
function abh_orbit_snapshot_counts() {
	global $wpdb;
	if ( ! abh_orbit_snapshot_ready() ) {
		return array( 'rows' => 0, 'at' => 0 );
	}
	$table = abh_orbit_snapshot_table();
	$rows  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $table );
	$at    = (string) $wpdb->get_var( 'SELECT MAX(seen_at) FROM ' . $table );
	$stamp = $at !== '' ? strtotime( $at . ' UTC' ) : 0;
	return array( 'rows' => $rows, 'at' => $stamp ? (int) $stamp : 0 );
}

/**
 * Walk a little further into the catalog, a page at a time.
 *
 * A walk is slow on purpose. One page is one request, the loop stops the moment
 * the shop asks for a pause, and what is remembered is where it stopped, so the
 * next run carries on rather than starting again. A page that answers with
 * nothing ends the walk: the whole catalog has been covered, the date is noted,
 * and the copy is exported beside this file.
 *
 * It answers with a log and never with an error, for the same reason the leg
 * itself does: a shop defending itself is not a failure the caller has to handle,
 * and the copy that is already filed keeps answering.
 *
 * @param int $pages
 * @return array
 */
function abh_orbit_snapshot_refill( $pages = 4 ) {
	$pages = max( 1, (int) $pages );
	if ( ! function_exists( 'abh_orbit_get' ) || ! abh_orbit_snapshot_maybe_install() ) {
		return array( 'rows' => 0, 'pages' => 0, 'page' => 1, 'error' => 'Orbit DVD is not loaded, or the table could not be built.', 'done' => false, 'at' => time() );
	}
	$limit  = 250;
	$page   = max( 1, (int) get_option( 'abh_orbit_snapshot_page', 1 ) );
	$rows   = 0;
	$walked = 0;
	$done   = false;
	$error  = '';
	for ( $i = 0; $i < $pages; $i++ ) {
		if ( abh_orbit_paused() ) {
			break;
		}
		// Counted against the same budget the leg's own searches spend, so a
		// walk can never ask the shop for more in one pass than a search may.
		if ( function_exists( 'abh_orbit_requests' ) ) {
			abh_orbit_requests( 1 );
		}
		$data = abh_orbit_get( 'products.json', array( 'limit' => $limit, 'page' => $page ) );
		if ( is_wp_error( $data ) ) {
			$error = $data->get_error_message();
			break;
		}
		$products = function_exists( 'abh_orbit_suggest_products' ) ? abh_orbit_suggest_products( $data ) : array();
		$walked++;
		$page++;
		if ( ! $products ) {
			$done = true;
			break;
		}
		$rows += abh_orbit_snapshot_remember( $products );
		if ( count( $products ) < $limit ) {
			$done = true;
			break;
		}
	}
	update_option( 'abh_orbit_snapshot_page', $done ? 1 : $page, false );
	$log = array(
		'rows'  => $rows,
		'pages' => $walked,
		'page'  => $page,
		'error' => $error,
		'done'  => $done,
		'at'    => time(),
	);
	if ( $done && $error === '' ) {
		update_option( 'abh_orbit_snapshot_at', time(), false );
		$log['export'] = abh_orbit_snapshot_export();
	}
	update_option( 'abh_orbit_snapshot_last', $log, false );
	return $log;
}

/**
 * Where the copy of the catalog is written: a file beside this plugin rather
 * than in the database, so it travels with a deploy and can be read by a person.
 * It is committed like every other export in that directory, because a copy that
 * only exists on the machine that wrote it is not a copy.
 *
 * @return string
 */
function abh_orbit_snapshot_export_path() {
	return __DIR__ . '/exports/orbit-products.json';
}

/**
 * Write the copy beside this file, so a deploy that did not carry the table can
 * still be given the catalog back.
 *
 * One row per line rather than one long line: the file is meant to be read and
 * diffed by a person, and a single line of four thousand pressings is neither.
 *
 * @return array
 */
function abh_orbit_snapshot_export() {
	global $wpdb;
	if ( ! abh_orbit_snapshot_ready() ) {
		return array( 'path' => '', 'bytes' => 0, 'rows' => 0, 'error' => 'There is no filing table to export.' );
	}
	$table = abh_orbit_snapshot_table();
	$rows  = $wpdb->get_results(
		'SELECT handle, title, product_type, tags, vendor, format, label, region, year, upc, available FROM ' . $table . ' ORDER BY title ASC',
		ARRAY_A
	);
	$lines = array( '{', '"source":' . wp_json_encode( function_exists( 'abh_orbit_base' ) ? abh_orbit_base() : '' ) . ',', '"at":' . (int) time() . ',' );
	$done  = array();
	foreach ( (array) $rows as $row ) {
		$done[] = wp_json_encode(
			array(
				'handle'    => (string) $row['handle'],
				'title'     => (string) $row['title'],
				'type'      => (string) $row['product_type'],
				'tags'      => array_values( array_filter( array_map( 'trim', explode( chr( 10 ), (string) $row['tags'] ) ) ) ),
				'vendor'    => (string) $row['vendor'],
				'format'    => (string) $row['format'],
				'label'     => (string) $row['label'],
				'region'    => (string) $row['region'],
				'year'      => (string) $row['year'],
				'upc'       => (string) $row['upc'],
				'available' => (int) $row['available'],
			)
		);
	}
	$lines[] = '"count":' . count( $done ) . ',';
	$lines[] = '"products":[';
	$lines[] = implode( ',' . chr( 10 ), $done );
	$lines[] = ']}';
	$path    = abh_orbit_snapshot_export_path();
	$bytes   = @file_put_contents( $path, implode( chr( 10 ), $lines ) . chr( 10 ) );
	return array(
		'path'  => $path,
		'bytes' => false === $bytes ? 0 : (int) $bytes,
		'rows'  => count( $done ),
		'error' => false === $bytes ? 'The copy could not be written beside the plugin.' : '',
	);
}

/**
 * Put the catalog back from the copy written beside this file.
 *
 * The table is the working copy, and a copy of a catalog is worth nothing if it
 * lives in one place: a deploy that did not carry the table, or a plugin that
 * drops it, would leave this leg with nothing the day the shop stops answering.
 * The export is written whenever a walk covers the catalog, so a table that has
 * been emptied is refilled from it — once, on the way to being installed, and
 * never while the table already holds rows, because a copy of a copy is how a
 * catalog quietly goes stale.
 *
 * @return int Rows written.
 */
function abh_orbit_snapshot_restore() {
	static $running = false;
	if ( $running ) {
		return 0;
	}
	$file = abh_orbit_snapshot_export_path();
	if ( ! is_readable( $file ) ) {
		return 0;
	}
	$data = json_decode( (string) file_get_contents( $file ), true );
	if ( ! is_array( $data ) || empty( $data['products'] ) || ! is_array( $data['products'] ) ) {
		return 0;
	}
	// The flag is what stops this from being a loop: remembering a row asks for
	// the table, and this is the table being asked for.
	$running = true;
	$written = abh_orbit_snapshot_remember( $data['products'] );
	$running = false;
	return $written;
}

/**
 * When a walk last finished covering the catalog, which is the date a copy that
 * is being read has to be judged by.
 */
function abh_orbit_snapshot_at() {
	return (int) get_option( 'abh_orbit_snapshot_at', 0 );
}
/**
 * What the settings row says about this source: how much of it has been used,
 * how many pressings are filed, and whether the shop has been asking for pauses.
 *
 * The line is written from what is already on file rather than by asking the
 * shop, so opening the settings page costs nothing. What an admin cannot get
 * anywhere else is the middle part: a copy of a catalog is only as fresh as its
 * last walk, so the date a walk last finished is as much a part of the line as
 * the count.
 *
 * @return string Markup, or an empty string when the row is not switched on.
 */
function abh_orbit_snapshot_report() {
	if ( ! abh_orbit_snapshot_enabled() ) {
		return '';
	}
	$used = function_exists( 'abh_orbit_used_log' ) ? abh_orbit_used_log() : array( 'films' => 0, 'at' => 0, 'blocked' => 0 );
	$have = abh_orbit_snapshot_counts();
	$walk = abh_orbit_snapshot_at();
	$out  = '<p class="description abh-orbit-copy">';
	$out .= '<strong>Orbit DVD:</strong> ' . esc_html(
		$used['films'] > 0
			? sprintf( '%d film(s) given its editions, last used %s.', (int) $used['films'], date_i18n( 'Y-m-d', (int) $used['at'] ) )
			: 'not used yet.'
	);
	if ( (int) $have['rows'] > 0 ) {
		$out .= ' ' . esc_html(
			sprintf(
				'A copy of its catalog is filed here: %d pressing(s), seen as recently as %s.',
				(int) $have['rows'],
				date_i18n( 'Y-m-d', (int) $have['at'] )
			)
		);
	} else {
		$out .= ' ' . esc_html( 'No copy of its catalog is filed here yet; it grows as this source answers, and a weekly walk fills in the rest.' );
	}
	if ( $walk > 0 ) {
		$out .= ' ' . esc_html( sprintf( 'Last full walk: %s.', date_i18n( 'Y-m-d', $walk ) ) );
	}
	if ( (int) $used['blocked'] > 0 ) {
		$out .= ' ' . esc_html( sprintf( 'The shop has asked for a pause %d time(s), and the copy answered instead.', (int) $used['blocked'] ) );
	}
	$out .= '</p>';
	return $out;
}

/**
 * Whether the row is switched on.
 *
 * A walk is a few requests a week against somebody else's shop, so it only
 * happens for a source an admin has actually switched on: nothing is walked for
 * a row that is off, exactly as nothing is searched for one.
 */
function abh_orbit_snapshot_enabled() {
	if ( ! function_exists( 'abh_physical_catalog_entries' ) || ! function_exists( 'abh_physical_catalog_enabled' ) ) {
		return false;
	}
	foreach ( abh_physical_catalog_entries() as $entry ) {
		if ( isset( $entry['provider'] ) && $entry['provider'] === 'orbit' ) {
			return (bool) abh_physical_catalog_enabled( $entry );
		}
	}
	return false;
}

/**
 * The weekly walk, four pages at a time.
 *
 * Four is the same number as the per-request budget the leg already keeps, so a
 * run can never ask the shop for more than a search is allowed to — and a walk
 * of the whole catalog takes about a month rather than an afternoon.
 */
function abh_orbit_snapshot_walk() {
	if ( ! abh_orbit_snapshot_enabled() ) {
		return;
	}
	if ( function_exists( 'abh_environment_name' ) && abh_environment_name() !== 'live' ) {
		return;
	}
	abh_orbit_snapshot_refill( 4 );
}

add_action( 'abh_orbit_snapshot_walk', 'abh_orbit_snapshot_walk' );

add_action(
	'init',
	function () {
		if ( ! abh_orbit_snapshot_enabled() ) {
			wp_clear_scheduled_hook( 'abh_orbit_snapshot_walk' );
			return;
		}
		if ( ! wp_next_scheduled( 'abh_orbit_snapshot_walk' ) ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'weekly', 'abh_orbit_snapshot_walk' );
		}
	}
);

