<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The disc catalogs Search Physical Media asks, and the order they run in.
 *
 * Which databases run is a setting, not code. Settings → Writeup drafts shows
 * one row per provider in this registry: the rows are never added or removed,
 * they only change places with Move up and Move down, which is how the order of
 * the list — the priority a search runs them in — is set. The saved list is the
 * option abh_physical_catalogs, in search order.
 *
 * A row keeps the database it was saved for, because a credential belongs to the
 * database that issued it, and it carries a switch: a database whose box is
 * cleared keeps its saved key without being asked, and the first row left on
 * leads the search, so switching a database off hands the lead down rather than
 * leaving a search with nothing to run.
 *
 * Adding a provider that is not here yet is one entry in
 * abh_physical_catalog_providers(), plus one arm in abh_physical_catalog_leg()
 * when it needs a request shape of its own. Its row, its switch, its fields, the
 * search buttons, and the status copy all come from this list, so nothing else
 * changes.
 *
 * @return array Provider slug => spec: label, note, docs, ready, fields, default_off.
 */
function abh_physical_catalog_providers() {
	$providers = array(
		'upcmdb'    => array(
			'label'  => 'UPCMDB',
			'note'   => 'DVD, Blu-ray, and 4K by IMDb id. The free plan is 500 lookups a month.',
			'docs'   => 'https://upcmdb.com/dashboard',
			'ready'  => 'abh_upcmdb_ready',
			'fields' => array(
				'key' => array(
					'label'       => 'API Key',
					'type'        => 'password',
					'placeholder' => 'Paste API key',
					'squeeze'     => true,
					'min'         => 8,
					'required'    => true,
				),
			),
		),
		'upcitemdb' => array(
			'label'  => 'UPCitemdb',
			'note'   => 'Asked on demand, and when a writeup is drafted for a film that has no editions yet. Never while a catalog page is being created. Leave blank to use the free trial (100 requests a day, 20 searches). A paid key uses /prod/v1.',
			'docs'   => 'https://www.upcitemdb.com/api/',
			'ready'  => 'abh_upcitemdb_ready',
			'fields' => array(
				'key' => array(
					'label'       => 'API Key',
					'type'        => 'password',
					'placeholder' => 'Optional paid key',
					'squeeze'     => true,
					'min'         => 8,
				),
			),
		),
		'ebay'      => array(
			'label'  => 'eBay',
			'note'   => 'Browse API listings for DVD, Blu-ray, 4K, VHS, Betamax, and LaserDisc. Both keys are required.',
			'docs'   => 'https://developer.ebay.com/my/keys',
			'ready'  => 'abh_ebay_catalog_ready',
			'fields' => array(
				'app_id'  => array(
					'label'       => 'App ID',
					'type'        => 'text',
					'placeholder' => 'Client ID from developer.ebay.com',
					'squeeze'     => true,
					'pattern'     => '/^[A-Za-z0-9._-]{8,128}$/',
					'required'    => true,
				),
				'cert_id' => array(
					'label'       => 'Cert ID',
					'type'        => 'password',
					'placeholder' => 'Client Secret from developer.ebay.com',
					'squeeze'     => true,
					'pattern'     => '/^[A-Za-z0-9._-]{8,128}$/',
					'required'    => true,
				),
			),
		),
		'orbit'     => array(
			'label'       => 'Orbit DVD',
			'note'        => 'A boutique and out-of-print retailer, asked by title one film at a time. Its own SKU is often the real UPC, which is what finds pressings no catalog lists. It is public, so there is no key; the row ships switched off because the shop rate-limits bursts, and a database that reaches nobody should not cost the ones behind it.',
			'docs'        => 'https://orbitdvd.com/',
			'ready'       => 'abh_orbit_ready',
			// The only database here asked without a key, so its row arrives
			// off: see abh_physical_catalog_provider_defaults_off().
			'default_off' => true,
			'fields'      => array(),
		),
	);
	return apply_filters( 'abh_physical_catalog_providers', $providers );
}

/**
 * One provider's spec, or null when the slug is not registered.
 *
 * @param string $slug
 * @return array|null
 */
function abh_physical_catalog_provider( $slug ) {
	$slug      = is_string( $slug ) ? sanitize_key( $slug ) : '';
	$providers = abh_physical_catalog_providers();
	return isset( $providers[ $slug ] ) && is_array( $providers[ $slug ] ) ? $providers[ $slug ] : null;
}

/**
 * A provider's credential fields, keyed by field name.
 *
 * @param string $slug
 * @return array
 */
function abh_physical_catalog_field_specs( $slug ) {
	$provider = abh_physical_catalog_provider( $slug );
	return $provider && ! empty( $provider['fields'] ) && is_array( $provider['fields'] ) ? $provider['fields'] : array();
}

/**
 * @param string $slug  Provider.
 * @param string $field Field name.
 * @return array|null
 */
function abh_physical_catalog_field_spec( $slug, $field ) {
	$fields = abh_physical_catalog_field_specs( $slug );
	return isset( $fields[ $field ] ) && is_array( $fields[ $field ] ) ? $fields[ $field ] : null;
}

/**
 * The provider's printable name, or the slug when it is not registered.
 *
 * @param string $slug
 * @return string
 */
function abh_physical_catalog_provider_label( $slug ) {
	$provider = abh_physical_catalog_provider( $slug );
	return $provider && ! empty( $provider['label'] ) ? (string) $provider['label'] : (string) $slug;
}

/**
 * A row's printable name: the provider's label from the registry.
 *
 * @param array $entry
 * @return string
 */
function abh_physical_catalog_entry_name( $entry ) {
	return abh_physical_catalog_provider_label( is_array( $entry ) && isset( $entry['provider'] ) ? $entry['provider'] : '' );
}

/**
 * Clean a pasted credential against its field spec.
 *
 * An empty or unusable value answers '' so the caller keeps whatever is saved,
 * which is why every password field on the settings page can ship blank.
 *
 * @param string $provider
 * @param string $field
 * @param mixed  $raw
 * @return string
 */
function abh_physical_catalog_clean_field( $provider, $field, $raw ) {
	$spec = abh_physical_catalog_field_spec( $provider, $field );
	if ( $spec === null ) {
		return '';
	}
	$value = is_string( $raw ) ? $raw : '';
	if ( ! empty( $spec['squeeze'] ) ) {
		$value = preg_replace( '/\s+/', '', $value );
	}
	$value = sanitize_text_field( $value );
	if ( isset( $spec['min'] ) && strlen( $value ) < (int) $spec['min'] ) {
		return '';
	}
	if ( ! empty( $spec['pattern'] ) && $value !== '' && ! preg_match( (string) $spec['pattern'], $value ) ) {
		return '';
	}
	return $value;
}

/**
 * A stable, form-safe id for a newly added row.
 *
 * @return string
 */
function abh_physical_catalog_new_id() {
	return 'c' . strtolower( wp_generate_password( 8, false, false ) );
}

/**
 * The form id a database's row carries before anything has been saved for it.
 *
 * One per provider, so an unsaved row posts under a name of its own and the
 * page can be saved without a random id being minted every time it is drawn.
 *
 * @param string $provider Provider slug.
 * @return string
 */
function abh_physical_catalog_default_id( $provider ) {
	return 'db-' . sanitize_key( (string) $provider );
}

/**
 * Trim one saved row into an entry. Values are read as they were stored; the
 * clean step runs on save, so a saved credential is never wiped by a read.
 *
 * A row saved before the switch existed, or one saved without the key, counts
 * as switched on: a database that was being asked keeps being asked.
 *
 * @param mixed $row
 * @return array|null Null when the row names no registered provider.
 */
function abh_physical_catalog_normalize_entry( $row ) {
	if ( ! is_array( $row ) ) {
		return null;
	}
	$provider = isset( $row['provider'] ) ? sanitize_key( (string) $row['provider'] ) : '';
	if ( abh_physical_catalog_provider( $provider ) === null ) {
		return null;
	}
	$fields = array();
	foreach ( abh_physical_catalog_field_specs( $provider ) as $name => $spec ) {
		$saved           = isset( $row['fields'][ $name ] ) ? $row['fields'][ $name ] : '';
		$fields[ $name ] = is_string( $saved ) ? trim( $saved ) : '';
	}
	$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
	return array(
		'id'       => $id !== '' ? $id : abh_physical_catalog_new_id(),
		'provider' => $provider,
		'fields'   => $fields,
		'enabled'  => ! array_key_exists( 'enabled', $row ) || ! empty( $row['enabled'] ),
	);
}

/**
 * The four options the settings page wrote before this list existed, so an
 * upgrade keeps every saved key. Once abh_physical_catalogs is saved the old
 * options are ignored, which is what lets a row be removed from the page.
 *
 * @return array
 */
function abh_physical_catalog_legacy_entries() {
	$rows    = array(
		array( 'legacy-upcmdb', 'upcmdb', array( 'key' => 'abh_upcmdb_api_key' ) ),
		array( 'legacy-upcitemdb', 'upcitemdb', array( 'key' => 'abh_upcitemdb_api_key' ) ),
		array( 'legacy-ebay', 'ebay', array( 'app_id' => 'abh_ebay_app_id', 'cert_id' => 'abh_ebay_cert_id' ) ),
	);
	$entries = array();
	foreach ( $rows as $row ) {
		list( $id, $provider, $map ) = $row;
		$fields = array();
		foreach ( $map as $field => $option ) {
			$value            = get_option( $option, '' );
			$fields[ $field ] = is_string( $value ) ? trim( $value ) : '';
		}
		$entries[] = array(
			'id'       => $id,
			'provider' => $provider,
			'fields'   => $fields,
			'enabled'  => true,
		);
	}
	return $entries;
}

/**
 * Whether a database that is not in the saved list arrives switched off.
 *
 * A database with a key is set up by pasting one, so a row that arrives switched
 * on has nothing it can spend until a key is filled in, which is why new rows
 * arrive on. A database with no key at all — one that reads a public catalog —
 * is the other case: switched on, it would start asking a third party the moment
 * the plugin is updated, on every search and every writeup draft, and a search
 * that reaches nobody would cost the databases behind it their turn. Orbit DVD
 * says so in its registry entry, so its row arrives off and an admin turns it on
 * after reading what it asks.
 *
 * @param string $slug Provider slug.
 * @return bool
 */
function abh_physical_catalog_provider_defaults_off( $slug ) {
	$provider = abh_physical_catalog_provider( $slug );
	return $provider !== null && ! empty( $provider['default_off'] );
}

/**
 * How many rows the list holds: one per database in the registry.
 *
 * The registry is the list of databases a search can ask, so this is also the
 * bound on a save: a crafted post cannot put a row on the page that no provider
 * stands behind, because the provider is what a row is drawn from.
 *
 * @return int
 */
function abh_physical_catalog_max_rows() {
	return count( abh_physical_catalog_providers() );
}

/**
 * Saved catalog entries in search order. The first row that is switched on leads.
 *
 * Every database in the registry keeps a row, so a provider that was just added
 * to abh_physical_catalog_providers() arrives on the page by itself, switched on
 * with blank fields, and the rows still come back in the order they were saved
 * in. A database whose rows were saved twice, or saved under a provider the
 * registry no longer knows, is read once and only once: a second row of the same
 * provider would spend a second request on the same answer.
 *
 * Nothing saved yet reads as the four options the settings page wrote before
 * this list existed, so an upgrade keeps every saved key.
 *
 * @return array
 */
function abh_physical_catalog_entries() {
	$entries = array();
	$seen    = array();
	$saved   = get_option( 'abh_physical_catalogs', null );
	foreach ( is_array( $saved ) ? $saved : array() as $row ) {
		$entry = abh_physical_catalog_normalize_entry( $row );
		if ( $entry === null || isset( $seen[ $entry['provider'] ] ) ) {
			continue;
		}
		$seen[ $entry['provider'] ] = true;
		$entries[]                  = $entry;
	}
	if ( ! $entries ) {
		foreach ( abh_physical_catalog_legacy_entries() as $entry ) {
			if ( isset( $seen[ $entry['provider'] ] ) ) {
				continue;
			}
			$seen[ $entry['provider'] ] = true;
			$entries[]                  = $entry;
		}
	}
	foreach ( array_keys( abh_physical_catalog_providers() ) as $slug ) {
		if ( isset( $seen[ $slug ] ) ) {
			continue;
		}
		$seen[ $slug ] = true;
		$entries[]     = array(
			'id'       => abh_physical_catalog_default_id( $slug ),
			'provider' => $slug,
			'fields'   => array(),
			'enabled'  => ! abh_physical_catalog_provider_defaults_off( $slug ),
		);
	}
	return $entries;
}

/**
 * A credential from the nth entry using a provider, so two rows of the same
 * provider each keep their own key.
 *
 * @param string $provider Provider slug.
 * @param string $field    Field name.
 * @param int    $index    Which entry of that provider, 0-based.
 * @return string
 */
function abh_physical_catalog_field( $provider, $field, $index = 0 ) {
	$seen = 0;
	foreach ( abh_physical_catalog_entries() as $entry ) {
		if ( $entry['provider'] !== $provider ) {
			continue;
		}
		if ( $seen !== (int) $index ) {
			$seen++;
			continue;
		}
		return isset( $entry['fields'][ $field ] ) ? (string) $entry['fields'][ $field ] : '';
	}
	return '';
}

/**
 * Whether a row's switch is on. A row saved before the switch existed counts as
 * on, so an upgrade never silently stops asking a database.
 *
 * @param array $entry
 * @return bool
 */
function abh_physical_catalog_enabled( $entry ) {
	if ( ! is_array( $entry ) ) {
		return false;
	}
	return ! array_key_exists( 'enabled', $entry ) || ! empty( $entry['enabled'] );
}

/**
 * Whether an entry has everything its provider needs. UPCMDB and eBay answer
 * false until their keys are saved; UPCitemdb answers true either way, because
 * a blank key still reaches the free trial endpoint. This says nothing about
 * the row's switch, which only decides whether a backup is asked at all.
 *
 * @param array $entry
 * @return bool
 */
function abh_physical_catalog_ready( $entry ) {
	if ( ! is_array( $entry ) ) {
		return false;
	}
	$provider = abh_physical_catalog_provider( isset( $entry['provider'] ) ? $entry['provider'] : '' );
	if ( $provider === null || empty( $provider['ready'] ) ) {
		return false;
	}
	$ready = (string) $provider['ready'];
	return function_exists( $ready ) && (bool) call_user_func( $ready );
}

/**
 * Whether this row will be asked: set up and switched on.
 *
 * @param array $entry
 * @return bool
 */
function abh_physical_catalog_usable( $entry ) {
	return abh_physical_catalog_enabled( $entry ) && abh_physical_catalog_ready( $entry );
}

/**
 * The row a search starts from: the first one switched on and set up. Every row
 * behind it is a backup. Null when no row can answer.
 *
 * Switching a row off is not the same as removing it, so the lead is found by
 * walking the list rather than by taking the top row: clearing the top box hands
 * the lead to the next database that can answer, which is what makes the box
 * usable for trying one database against another.
 *
 * @return int|null
 */
function abh_physical_catalog_lead_index() {
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		if ( abh_physical_catalog_usable( $entry ) ) {
			return $index;
		}
	}
	return null;
}

/**
 * Whether any catalog can answer right now. Pass true for the row that would
 * lead, false for the backups behind it, or null for the whole list. A
 * switched-off row does not count as one that can answer.
 *
 * @param bool|null $primary
 * @return bool
 */
function abh_physical_catalog_any_ready( $primary = null ) {
	$usable = 0;
	foreach ( abh_physical_catalog_entries() as $entry ) {
		if ( abh_physical_catalog_usable( $entry ) ) {
			$usable++;
		}
	}
	if ( $primary === null ) {
		return $usable > 0;
	}
	// The leading button runs the first database that can answer, so it has
	// something to run as soon as one row is on; a backup needs a second.
	return (bool) $primary ? $usable > 0 : $usable > 1;
}

/**
 * The label for a row, such as "Primary" or "Backup 2".
 *
 * The name follows the place in the list, not the lead: the top row is the
 * primary slot even while its box is cleared, which is why the copy says so
 * rather than leaving it out.
 *
 * @param int $index Zero-based row.
 * @return string
 */
function abh_physical_catalog_slot_label( $index ) {
	return (int) $index === 0 ? 'Primary' : 'Backup ' . (int) $index;
}

/**
 * Every saved row with its slot, its provider name, and whether it can answer.
 * The settings page and the search copy both read this.
 *
 * @return array
 */
function abh_physical_catalog_entry_labels() {
	$rows = array();
	$lead = abh_physical_catalog_lead_index();
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		$rows[] = array(
			'index'    => $index,
			'slot'     => abh_physical_catalog_slot_label( $index ),
			'provider' => $entry['provider'],
			'label'    => abh_physical_catalog_entry_name( $entry ),
			'lead'     => $index === $lead,
			'enabled'  => abh_physical_catalog_enabled( $entry ),
			'ready'    => abh_physical_catalog_ready( $entry ),
			'usable'   => abh_physical_catalog_usable( $entry ),
		);
	}
	return $rows;
}


/**
 * A posted search source, whitelisted. Anything else means the full cascade.
 *
 * 'both' is the combined search an editor asks for by hand or the daily pass
 * runs: the databases first, then the provider about what they left, whether or
 * not the databases answered well. 'all' is the same cascade with the automatic
 * side's rule, which stands the provider down once the catalogs have answered.
 *
 * @param mixed $source
 * @return string primary|backup|claude|both|all
 */
function abh_physical_search_source( $source ) {
	$source = is_string( $source ) ? sanitize_key( $source ) : '';
	return in_array( $source, array( 'primary', 'backup', 'claude', 'both' ), true ) ? $source : 'all';
}

/**
 * Ask one provider for editions and fold the answer into what we have.
 *
 * The two shapes that are not a plain call live here: UPCitemdb is only asked
 * when the rows so far look thin, and eBay only contributes formats the others
 * cannot fill, which keeps a LaserDisc listing out of a Blu-ray row.
 *
 * @param string $provider Provider slug.
 * @param array  $editions Rows so far.
 * @param array  $facts    Film facts.
 * @param string $prompt   Search hint.
 * @return array|WP_Error
 */
function abh_physical_catalog_leg( $provider, $editions, $facts, $prompt ) {
	$editions = is_array( $editions ) ? $editions : array();
	$prompt   = (string) $prompt;
	if ( $provider === 'upcmdb' && function_exists( 'abh_upcmdb_search_editions' ) ) {
		return abh_upcmdb_search_editions( $facts, $prompt );
	}
	if ( $provider === 'upcitemdb' && function_exists( 'abh_upcitemdb_append_editions' ) ) {
		if ( function_exists( 'abh_upcitemdb_should_append' ) && ! abh_upcitemdb_should_append( $editions, $facts ) ) {
			return $editions;
		}
		return abh_upcitemdb_append_editions( $editions, $facts, $prompt );
	}
	if ( $provider === 'ebay' && function_exists( 'abh_ebay_search_editions' ) ) {
		$from_ebay = abh_ebay_search_editions( $facts, $prompt );
		if ( is_wp_error( $from_ebay ) ) {
			return $from_ebay;
		}
		$have = array();
		foreach ( $editions as $row ) {
			$have[ $row['format'] ] = true;
		}
		foreach ( $from_ebay as $row ) {
			$format = isset( $row['format'] ) ? $row['format'] : '';
			$need   = $editions === array() || ( function_exists( 'abh_edition_format_is_obsolete' ) && abh_edition_format_is_obsolete( $format ) && empty( $have[ $format ] ) );
			if ( $need ) {
				$editions[]      = $row;
				$have[ $format ] = true;
			}
		}
		return $editions;
	}
	if ( $provider === 'orbit' && function_exists( 'abh_orbit_search_editions' ) ) {
		// Orbit answers with no rows rather than with an error when the shop has
		// paused us, so a refusal here can never end the cascade the way a dead
		// key can: the databases behind it still get their turn. Its rows fold
		// in the way UPCitemdb's do, because both are asking a catalog whether
		// this is a press of a disc we already have.
		//
		// A row can also arrive from the copy of the shop kept beside the leg
		// when the shop could not be asked at all; the admin is told either way,
		// because a shop's data being used is worth a receipt, and a copy
		// answering is worth a warning. See abh_orbit_alert_used().
		$before     = count( $editions );
		$from_orbit = abh_orbit_search_editions( $facts, $prompt );
		if ( is_wp_error( $from_orbit ) ) {
			return $editions;
		}
		$merged = function_exists( 'abh_orbit_merge_rows' ) ? abh_orbit_merge_rows( $editions, $from_orbit ) : array_merge( $editions, $from_orbit );
		if ( count( $merged ) > $before && function_exists( 'abh_orbit_alert_used' ) ) {
			abh_orbit_alert_used( 1 );
		}
		return $merged;
	}
	return $editions;
}

/**
 * One catalog's answer for a barcode.
 *
 * Only a barcode database can be handed a code. The shop and the market are
 * searched by title, so they have no way to answer about a number, and a
 * provider that cannot answer says nothing rather than guessing.
 *
 * @param string $provider
 * @param string $upc
 * @param array  $facts
 * @return array Fields, or empty when this provider has no answer.
 */
function abh_physical_catalog_upc_leg( $provider, $upc, $facts = array() ) {
	if ( $provider === 'upcitemdb' && function_exists( 'abh_upcitemdb_upc_lookup_fields' ) ) {
		$fields = abh_upcitemdb_upc_lookup_fields( $upc, $facts );
		return is_array( $fields ) ? $fields : array();
	}
	return array();
}

/**
 * What the saved databases say this barcode is.
 *
 * The same order the title search runs in, so the database that leads an
 * answer is the one that leads the reading of a code.
 *
 * @param string $upc
 * @param array  $facts
 * @return array
 */
function abh_physical_catalog_upc_fields( $upc, $facts = array() ) {
	foreach ( abh_physical_catalog_entries() as $entry ) {
		if ( ! abh_physical_catalog_usable( $entry ) ) {
			continue;
		}
		$fields = abh_physical_catalog_upc_leg(
			isset( $entry['provider'] ) ? $entry['provider'] : '',
			$upc,
			$facts
		);
		if ( $fields ) {
			return $fields;
		}
	}
	return array();
}

/**
 * Let the databases answer for the barcodes a provider named.
 *
 * A provider row that carries a UPC is the one row where the code is worth more
 * than the title: the barcode names a single pressing, so the database is asked
 * what that code is, and where it answers, the database's reading of the edition
 * is the one the row keeps. The provider's own fields survive only in the blanks
 * the database left, because the code is the provider's claim and the catalog is
 * what checks it. Where no catalog answers the row is left exactly as the
 * provider wrote it: an unchecked barcode is evidence, it is just not authority.
 *
 * This is what makes a looked-up barcode authoritative for its own edition
 * rather than for the film: only the row that named the code is rewritten, so a
 * second pressing of the same film keeps what its own provider said.
 *
 * @param array $rows  Provider rows.
 * @param array $facts Film facts, for the year and the format read.
 * @return array
 */
function abh_physical_upc_confirmed_rows( $rows, $facts = array() ) {
	$rows = is_array( $rows ) ? $rows : array();
	if ( ! $rows || ! function_exists( 'abh_edition_merge_fields' ) ) {
		return $rows;
	}
	foreach ( $rows as $i => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$upc = isset( $row['upc'] ) ? trim( (string) $row['upc'] ) : '';
		if ( $upc === '' ) {
			continue;
		}
		$fields = abh_physical_catalog_upc_fields( $upc, $facts );
		if ( ! $fields ) {
			continue;
		}
		// The database leads, so it is the base of the merge: a field both rows
		// carry is kept from the catalog, and the provider only closes the blanks
		// the catalog left. A key the merge does not carry at all — a provider's
		// own note, its own key — stays with the row beside it, which is why the
		// merged row leads and the row only adds what it has and the merge lacks.
		$merged     = abh_edition_merge_fields( $fields, $row );
		$rows[ $i ] = array_merge( $merged, array_diff_key( $row, $merged ) );
	}
	return $rows;
}

/**
 * Run the configured catalogs: the row that leads first, then each row behind it
 * in the saved order. A provider that is not set up yet is skipped, not failed,
 * and so is a row whose switch is off: the switch keeps the key without spending
 * a request on it.
 *
 * A split search asks the lead alone or the rows behind it alone, and the lead is
 * the first row that can answer, so clearing the top box moves what 'primary'
 * means down the list rather than making it ask nothing.
 *
 * An error ends the cascade only while nothing has been found yet, so one dead
 * key no longer hides a catalog behind it.
 *
 * @param array  $facts
 * @param string $prompt
 * @param string $source primary|backup|all
 * @return array editions, blocked, error
 */
function abh_physical_catalog_run( $facts, $prompt, $source = 'all' ) {
	$editions = array();
	$blocked  = false;
	$error    = null;
	$lead     = abh_physical_catalog_lead_index();
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		if ( ( $source === 'primary' || $source === 'backup' ) && ( $index === $lead ) !== ( $source === 'primary' ) ) {
			continue;
		}
		if ( ! abh_physical_catalog_usable( $entry ) ) {
			continue;
		}
		$provider = $entry['provider'];
		$result   = abh_physical_catalog_leg( $provider, $editions, $facts, $prompt );
		if ( is_wp_error( $result ) ) {
			if ( $provider === 'upcitemdb' ) {
				$blocked = in_array( $result->get_error_code(), array( 'abh_upcitemdb_quota', 'abh_upcitemdb_fast' ), true );
			}
			if ( ! $editions ) {
				if ( $error === null ) {
					$error = $result;
				}
				break;
			}
			continue;
		}
		$editions = $result;
	}
	return array(
		'editions' => $editions,
		'blocked'  => $blocked,
		'error'    => $error,
	);
}

/**
 * The configured catalogs, named for a sentence: "Primary: UPCMDB". A row that
 * is switched off, or that has no key yet, says so, so the line matches what a
 * search will do. The slot is the place in the list; the first row that is
 * switched on and set up is the one the search starts from.
 *
 * @return array Of strings.
 */
function abh_physical_catalog_named_list() {
	$out = array();
	foreach ( abh_physical_catalog_entry_labels() as $row ) {
		$state = '';
		if ( ! $row['enabled'] ) {
			$state = ' (off)';
		} elseif ( ! $row['ready'] ) {
			$state = ' (not set up yet)';
		}
		$out[] = $row['slot'] . ': ' . $row['label'] . $state;
	}
	return $out;
}

/**
 * The name of the provider the disc search is set to, or Claude when the
 * drafting plugin that owns the setting is not loaded.
 *
 * @return string
 */
function abh_physical_provider_name() {
	return function_exists( 'abh_physical_provider_label' ) ? abh_physical_provider_label() : 'Claude';
}

/**
 * The three Search Physical Media buttons: the label, whether it can run, and
 * what it will ask. The movie editor and Compose both render from this, so the
 * buttons and the copy never drift from the saved databases.
 *
 * A row whose switch is off is named as switched off rather than set up, so a
 * disabled key never reads as one a search is about to spend, and the button that
 * leads names the row that is actually first in line.
 *
 * @return array source => label, ready, help
 */
function abh_physical_search_buttons() {
	$primary       = '';
	$primary_ready = false;
	$ready_backups = array();
	$off_backups   = array();
	$idle_backups  = array();
	$backup_rows   = 0;
	foreach ( abh_physical_catalog_entry_labels() as $row ) {
		if ( $row['lead'] ) {
			$primary       = $row['label'];
			$primary_ready = true;
			continue;
		}
		$backup_rows++;
		if ( ! $row['enabled'] ) {
			$off_backups[] = $row['label'];
		} elseif ( $row['usable'] ) {
			$ready_backups[] = $row['label'];
		} else {
			$idle_backups[] = $row['label'];
		}
	}
	$claude_ready = function_exists( 'abh_claude_physical_ready' ) && abh_claude_physical_ready();
	$provider  = abh_physical_provider_name();
	$primary_help = 'Add a database under Settings → Writeup drafts.';
	if ( $primary !== '' ) {
		$primary_help = 'Asks ' . $primary . '.';
	} elseif ( $off_backups || $idle_backups ) {
		$primary_help = 'Every database is switched off. Turn one on under Settings → Writeup drafts.';
	}
	$backup_help = '';
	if ( $ready_backups ) {
		$backup_help = 'Asks ' . implode( ' then ', $ready_backups ) . '.';
	}
	if ( $off_backups ) {
		$backup_help .= ( $backup_help === '' ? '' : ' ' ) . 'Switched off: ' . implode( ', ', $off_backups ) . '.';
	}
	if ( $idle_backups ) {
		$backup_help .= ( $backup_help === '' ? '' : ' ' ) . 'Skipped until set up: ' . implode( ', ', $idle_backups ) . '.';
	}
	// The combined search: every database, then the provider about what they
	// left. It needs both halves to be a combined search at all, so it is ready
	// only when a database can answer and the provider has its key; the help
	// line says which half is missing rather than letting a press do nothing.
	$both_names = array();
	if ( $primary_ready ) {
		$both_names[] = $primary;
	}
	$both_names = array_merge( $both_names, $ready_backups );
	$both_help  = 'Asks ' . ( $both_names ? implode( ', ', $both_names ) : 'the databases' ) . ', then ' . $provider . ' about what they miss.';
	if ( ! $claude_ready ) {
		$both_help = 'Add a ' . $provider . ' API key under Settings → Writeup drafts. With it, this asks the databases and ' . $provider . ' in one search.';
	} elseif ( ! $both_names ) {
		$both_help = 'Turn on a database under Settings → Writeup drafts. With one on, this asks it and ' . $provider . ' in one search.';
	}
	return array(
		'primary' => array(
			'label' => 'Search Primary Database',
			'ready' => $primary_ready,
			'help'  => $primary_help,
		),
		'backup'  => array(
			'label' => $backup_rows === 1 ? 'Search backup database' : 'Search backup databases',
			'ready' => $ready_backups !== array(),
			'help'  => $backup_help === '' ? 'Turn on another database under Settings → Writeup drafts.' : $backup_help,
		),
		'claude'  => array(
			'label' => 'Search With ' . $provider,
			'ready' => $claude_ready,
			'help'  => $claude_ready
				? 'Asks ' . $provider . ', without the databases.'
				: 'Add a ' . $provider . ' API key under Settings → Writeup drafts.',
		),
		'both'    => array(
			'label' => 'Search Everything',
			'ready' => $both_names !== array() && $claude_ready,
			'help'  => $both_help,
		),
	);
}

/**
 * The line under the Disc editions buttons, naming every database Search
 * Physical Media will ask, whether the automatic fallback is on, and where the
 * disc search's provider stands either way.
 *
 * @param string $tail Sentence to close on, worded for the screen.
 * @return string
 */
function abh_physical_search_status_text( $tail = '' ) {
	$named    = abh_physical_catalog_named_list();
	$on       = function_exists( 'abh_claude_physical_search_enabled' ) && abh_claude_physical_search_enabled();
	$provider = abh_physical_provider_name();
	$text     = 'Drafting a writeup searches automatically if the list is empty.';
	$text    .= $named ? ' ' . implode( '. ', $named ) . '.' : ' No catalog is set up yet.';
	$text    .= $on
		? ' ' . $provider . ' answers automatically when the catalogs come up short.'
		: ' ' . $provider . ' answers only the button above, since the automatic fallback is off.';
	$tail = trim( (string) $tail );
	return $tail === '' ? $text : $text . ' ' . $tail;
}

/**
 * What to say when one of the split searches comes back empty.
 *
 * @param string $source
 * @return string
 */
function abh_physical_catalog_empty_message( $source = 'all' ) {
	$provider = abh_physical_provider_name();
	if ( $source === 'primary' ) {
		return 'The primary database did not find disc editions. Try a backup database, ask ' . $provider . ', or add them by hand.';
	}
	if ( $source === 'backup' ) {
		return 'The backup databases did not find disc editions. Try the primary database, ask ' . $provider . ', or add them by hand.';
	}
	return 'No disc editions were found. Try again or add them by hand.';
}

/**
 * Build the entry list from a posted settings form.
 *
 * A blank or unusable credential keeps the saved one, which is what lets every
 * password field ship empty with "paste to replace" as its placeholder. Rows
 * arrive keyed by their own id and in the order they were moved into, so the
 * order of the post is the new priority.
 *
 * The rows are fixed, so the post decides order and values rather than which
 * databases exist. Every database in the registry keeps a row: one that was not
 * posted at all — a stale page, or a provider added to the registry since the
 * last save — comes back holding its saved values. A database posted twice is
 * read once, first row wins, so a second row of one provider can never be
 * carried into the option and asked twice.
 *
 * The switch on a row is the row's own, whatever slot it is in: the top row is
 * not forced on, because clearing its box is how a database is taken out of a
 * search without losing its saved key.
 *
 * @param mixed $posted  Raw wp_unslash( $_POST['abh_catalog'] ).
 * @param array $current Entries already saved.
 * @return array
 */
function abh_physical_catalog_entries_from_post( $posted, $current = null ) {
	if ( ! is_array( $posted ) ) {
		return array();
	}
	$current = is_array( $current ) ? $current : abh_physical_catalog_entries();
	$old     = array();
	foreach ( $current as $entry ) {
		$old[ $entry['id'] ] = $entry;
	}
	$entries  = array();
	$asked    = array();
	$position = 0;
	$max      = abh_physical_catalog_max_rows();
	foreach ( $posted as $id => $row ) {
		if ( $position >= $max ) {
			break;
		}
		$id = sanitize_key( (string) $id );
		if ( $id === '' || ! is_array( $row ) ) {
			continue;
		}
		$provider = isset( $row['provider'] ) ? sanitize_key( (string) $row['provider'] ) : '';
		if ( abh_physical_catalog_provider( $provider ) === null ) {
			continue;
		}
		// One row per database: the first row of a provider wins, so a crafted
		// post cannot put the same database on the list twice.
		if ( isset( $asked[ $provider ] ) ) {
			continue;
		}
		$asked[ $provider ] = true;
		$fields = array();
		foreach ( abh_physical_catalog_field_specs( $provider ) as $name => $spec ) {
			$clean = abh_physical_catalog_clean_field( $provider, $name, isset( $row[ $name ] ) ? $row[ $name ] : '' );
			// A saved value is kept only for the database that saved it: a row
			// posted as another provider must not inherit a field of the same
			// name, which two providers can share.
			if ( $clean === '' && isset( $old[ $id ]['fields'][ $name ] ) && isset( $old[ $id ]['provider'] ) && (string) $old[ $id ]['provider'] === $provider ) {
				$clean = (string) $old[ $id ]['fields'][ $name ];
			}
			$fields[ $name ] = $clean;
		}
		$entries[] = array(
			'id'       => $id,
			'provider' => $provider,
			'fields'   => $fields,
			'enabled'  => ! empty( $row['enabled'] ),
		);
		$position++;
	}
	foreach ( array_keys( abh_physical_catalog_providers() ) as $slug ) {
		if ( isset( $asked[ $slug ] ) ) {
			continue;
		}
		$carried = null;
		foreach ( $current as $entry ) {
			if ( $entry['provider'] === $slug ) {
				$carried = $entry;
				break;
			}
		}
		// A carried row keeps the id it was saved under, unless the post reused
		// that id for another database: two rows sharing an id would post as one
		// field set on the page, so the database gets its own id back.
		$id = $carried !== null ? $carried['id'] : abh_physical_catalog_default_id( $slug );
		foreach ( $entries as $entry ) {
			if ( $entry['id'] === $id ) {
				$id = abh_physical_catalog_default_id( $slug );
				break;
			}
		}
		$entries[] = array(
			'id'       => $id,
			'provider' => $slug,
			'fields'   => $carried !== null ? $carried['fields'] : array(),
			'enabled'  => $carried !== null ? abh_physical_catalog_enabled( $carried ) : ! abh_physical_catalog_provider_defaults_off( $slug ),
		);
	}
	return $entries;
}

/**
 * One row's credential inputs.
 *
 * A password field never echoes the saved value, so the secret stays out of
 * the page source; the placeholder carries the saved state instead. An App ID
 * is not secret and shows its value, the same as it always has.
 *
 * @param string $id       Row id.
 * @param string $provider Provider slug.
 * @param array  $fields   Saved values.
 * @return string
 */
function abh_physical_catalog_fields_html( $id, $provider, $fields ) {
	$fields = is_array( $fields ) ? $fields : array();
	$html   = '';
	foreach ( abh_physical_catalog_field_specs( $provider ) as $name => $spec ) {
		$saved       = isset( $fields[ $name ] ) ? trim( (string) $fields[ $name ] ) : '';
		$type        = isset( $spec['type'] ) ? (string) $spec['type'] : 'text';
		$secret      = $type === 'password';
		$placeholder = isset( $spec['placeholder'] ) ? (string) $spec['placeholder'] : '';
		if ( $secret && $saved !== '' ) {
			$placeholder = 'Saved — paste to replace';
		}
		$html .= '<p class="abh-catalog-field"><label>' . esc_html( $spec['label'] ) . ' ';
		$html .= '<input class="regular-text" type="' . esc_attr( $type ) . '" name="abh_catalog[' . esc_attr( $id ) . '][' . esc_attr( $name ) . ']" value="' . ( $secret ? '' : esc_attr( $saved ) ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="' . ( $secret ? 'new-password' : 'off' ) . '" />';
		$html .= '</label>';
		if ( $secret && $saved !== '' ) {
			$html .= ' <span style="color:#1e7e34">' . esc_html( $spec['label'] ) . ' saved</span>';
		}
		$html .= '</p>';
	}
	return $html;
}

/**
 * The provider's one-line note, with the link to where its key comes from.
 *
 * @param string $provider Provider slug.
 * @return string
 */
function abh_physical_catalog_note_html( $provider ) {
	$spec = abh_physical_catalog_provider( $provider );
	if ( $spec === null ) {
		return '';
	}
	$note = isset( $spec['note'] ) ? (string) $spec['note'] : '';
	$docs = isset( $spec['docs'] ) ? (string) $spec['docs'] : '';
	$host = $docs === '' ? '' : (string) wp_parse_url( $docs, PHP_URL_HOST );
	$host = preg_replace( '/^www\./', '', $host );
	$link = $host === '' ? '' : 'From <a href="' . esc_url( $docs ) . '" target="_blank" rel="noopener">' . esc_html( $host ) . '</a>. ';
	return $link . esc_html( $note );
}

/**
 * One settings row: its slot, the database it holds, the switch that says
 * whether a search asks it, that database's credentials, and its note.
 *
 * The database is not a choice on the row: every row holds one provider from the
 * registry, each provider holds one row, so a key on file always stays with the
 * database that issued it. Which database a search starts from is the order of
 * the rows — Move up and Move down change places, and each row takes its own
 * saved fields with it.
 *
 * Every row carries the same switch, the top row included: clearing it keeps the
 * saved key and stops that database being asked, and a search then starts from
 * the next row left switched on. A stopped row is drawn dimmed from the first
 * paint, so the page reads without the script having run.
 *
 * @param string $id    Row id.
 * @param array  $entry Entry.
 * @param int    $index Row position.
 * @return string
 */
function abh_physical_catalog_row_html( $id, $entry, $index ) {
	$provider = isset( $entry['provider'] ) ? (string) $entry['provider'] : '';
	$fields   = isset( $entry['fields'] ) && is_array( $entry['fields'] ) ? $entry['fields'] : array();
	$slot     = abh_physical_catalog_slot_label( $index );
	$enabled  = abh_physical_catalog_enabled( $entry );
	$html     = '<div class="abh-catalog-row' . ( $enabled ? '' : ' is-off' ) . '" data-id="' . esc_attr( $id ) . '" data-provider="' . esc_attr( $provider ) . '" data-index="' . (int) $index . '">';
	$html    .= '<p class="abh-catalog-head"><strong class="abh-catalog-slot">' . esc_html( $slot ) . '</strong>';
	$html    .= '<span class="abh-catalog-name">' . esc_html( abh_physical_catalog_entry_name( $entry ) ) . '</span>';
	$html    .= '<span class="abh-catalog-run"><label title="Uncheck to keep the saved key but stop asking this database on a manual search or in a writeup draft."><input type="checkbox" class="abh-catalog-check" name="abh_catalog[' . esc_attr( $id ) . '][enabled]" value="1"' . checked( $enabled, true, false ) . ' /> Available for manual search and writeup drafts</label></span>';
	$html    .= '<span class="abh-catalog-actions">';
	$html    .= '<button type="button" class="button-link abh-catalog-up">Move Up</button> <button type="button" class="button-link abh-catalog-down">Move Down</button>';
	$html    .= '</span></p>';
	// The provider travels as a hidden value rather than as a picker: the row
	// holds the database it was saved for, so the saved key cannot be read
	// against a database that did not issue it.
	$html .= '<input type="hidden" name="abh_catalog[' . esc_attr( $id ) . '][provider]" value="' . esc_attr( $provider ) . '" />';
	$html .= '<div class="abh-catalog-fields">' . abh_physical_catalog_fields_html( $id, $provider, $fields ) . '</div>';
	$html .= '<p class="description abh-catalog-note">' . abh_physical_catalog_note_html( $provider ) . '</p>';
	$html .= '</div>';
	return $html;
}

/**
 * Style and script for the database rows: the switch and the reorder.
 *
 * The rows exist in the page already — one per database in the registry — so the
 * script only keeps their names and their moves in step with the order they are
 * in. It is a nicety, not the mechanism: the page posts every row whatever the
 * script does, and a save reads the rows in the order they were posted in.
 *
 * @return string
 */
function abh_physical_catalog_settings_assets() {
	$html  = '<style>.abh-catalogs{margin:0 0 1rem}.abh-catalog-row{margin:0 0 .6rem;padding:.7rem .85rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px}.abh-catalog-row.is-off{background:#fbfbfc;border-style:dashed}.abh-catalog-head{display:flex;align-items:baseline;gap:.5rem;flex-wrap:wrap;margin:0 0 .4rem}.abh-catalog-slot{min-width:4.5rem}.abh-catalog-name{color:#2271b1;font-weight:600}.abh-catalog-run{font-weight:400;color:#50575e}.abh-catalog-run input{margin:0 0 0 .15rem}.abh-catalog-row.is-off .abh-catalog-name{color:#646970;font-weight:400}.abh-catalog-actions{margin-left:auto;font-size:12px}.abh-catalog-field{margin:.35rem 0}.abh-catalog-field label{font-weight:600}.abh-catalog-note{margin:.45rem 0 0}</style>';
	$html .= '<script>
(function(){
  var rows = document.getElementById("abh_catalog_rows");
  if (!rows) { return; }

  function rowList(){
    return Array.prototype.slice.call(rows.querySelectorAll(".abh-catalog-row"));
  }

  function refresh(){
    var list = rowList();
    list.forEach(function(row, i){
      row.setAttribute("data-index", String(i));
      var slot = row.querySelector(".abh-catalog-slot");
      var up = row.querySelector(".abh-catalog-up");
      var down = row.querySelector(".abh-catalog-down");
      var box = row.querySelector(".abh-catalog-check");
      if (slot) { slot.textContent = i === 0 ? "Primary" : "Backup " + i; }
      // The order of the rows is the priority, so the two moves say what they do
      // to it rather than only where the row goes.
      if (up) {
        up.style.display = i === 0 ? "none" : "";
        up.title = i === 1 ? "Move up to make this the database a search starts from." : "Move this database up one slot.";
      }
      if (down) {
        down.style.display = i === list.length - 1 ? "none" : "";
        down.title = i === 0 ? "Move down so this database stops being the one a search starts from." : "Move this database down one slot.";
      }
      // Every row is asked on the switch it carries, the top row included, so
      // the box being cleared is what dims a row -- never its place in the list.
      row.classList.toggle("is-off", !!box && !box.checked);
    });
  }

  rows.addEventListener("change", function(e){
    // Ticking the switch only repaints the row it sits on.
    if (e.target && e.target.classList && e.target.classList.contains("abh-catalog-check")) {
      var row = e.target.closest(".abh-catalog-row");
      if (row) { row.classList.toggle("is-off", !e.target.checked); }
    }
  });

  rows.addEventListener("click", function(e){
    var btn = e.target && e.target.closest ? e.target.closest("button") : null;
    if (!btn) { return; }
    var row = btn.closest(".abh-catalog-row");
    if (!row) { return; }
    var list = rowList();
    var at = list.indexOf(row);
    if (btn.classList.contains("abh-catalog-up") && at > 0) {
      rows.insertBefore(row, list[at - 1]);
    } else if (btn.classList.contains("abh-catalog-down") && at > -1 && at < list.length - 1) {
      rows.insertBefore(list[at + 1], row);
    } else {
      return;
    }
    refresh();
  });

  refresh();
})();
</script>';
	return $html;
}

/**
 * The settings fieldset for the databases: one row per database in the registry.
 *
 * The rows are the registry, so there is no picker, no add, and no remove: a row
 * exists for every database a search can ask, and the only thing the page lets
 * an admin change is the order, the switch, and the keys. The rows come from
 * abh_physical_catalog_entries(), so a database that was just added to
 * abh_physical_catalog_providers() is on the page with a row of its own.
 *
 * @return string
 */
function abh_physical_catalog_settings_html() {
	$listed = abh_physical_catalog_entries();
	$named  = abh_physical_catalog_named_list();
	$count  = count( $listed );
	$html   = '<div class="abh-catalogs" id="abh_catalogs">';
	$html  .= '<p class="description">Search Physical Media asks these databases in the order they are listed. The first row that is switched on and set up is the one a search starts from, and the rows under it are its backups. Move up and Move down change that order: a row takes its own saved key with it. Every row keeps a box, the top row included, so unchecking one stops that database being asked on a manual search or in a writeup draft while its key stays on file. Only a manual search and a writeup draft ask these databases; the site\'s own search never does. Leave a key blank to keep the one already saved; paste to replace it.</p>';
	$html  .= '<p class="description abh-catalog-summary"><strong>Saved Databases:</strong> ' . esc_html( $named ? implode( '. ', $named ) . '.' : 'none yet.' ) . '</p>';
	if ( function_exists( 'abh_orbit_snapshot_report' ) ) {
		$html .= abh_orbit_snapshot_report();
	}
	$html  .= '<div class="abh-catalog-rows" id="abh_catalog_rows" data-count="' . (int) $count . '">';
	foreach ( $listed as $index => $entry ) {
		$html .= abh_physical_catalog_row_html( $entry['id'], $entry, $index );
	}
	$html  .= '</div>';
	$html  .= abh_physical_catalog_settings_assets();
	$html  .= '</div>';
	return $html;
}

