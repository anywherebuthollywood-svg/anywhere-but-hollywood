<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The disc catalogs Search Physical Media asks, and the order they run in.
 *
 * Which databases run is a setting, not code. Settings → Writeup drafts lists
 * one primary entry and up to two backups; each row holds one provider from this
 * registry plus that provider's credentials, and a backup also carries a switch,
 * so its key can be kept on file without being asked. The saved list is the
 * option abh_physical_catalogs, in search order: the first row is the primary.
 *
 * A row keeps the database it was added for, because a credential belongs to the
 * database that issued it. Changing which database is primary is what Move up
 * and Move down are for: the rows change places, and each one takes its own
 * saved key along with it.
 *
 * Adding a provider that is not here yet is one entry in
 * abh_physical_catalog_providers(), plus one arm in abh_physical_catalog_leg()
 * when it needs a request shape of its own. The settings page, the search
 * buttons, and the status copy all read this list, so nothing else changes.
 *
 * @return array Provider slug => spec: label, note, docs, ready, fields.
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
					'label'       => 'API key',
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
					'label'       => 'API key',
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
 * How many rows the list holds: a primary and two backups.
 *
 * One number, read by the page and by save alike, so a stale page or a crafted
 * post cannot grow the list past what the page is willing to render. It is
 * deliberately not filterable: a filter returning zero would leave the site
 * with no primary database to search from.
 *
 * @return int
 */
function abh_physical_catalog_max_rows() {
	return 3;
}

/**
 * Saved catalog entries in search order. The first row is the primary.
 *
 * A list saved back when the page allowed more rows reads as its first
 * abh_physical_catalog_max_rows() rows: the rest are never rendered, so the
 * next save would drop them anyway.
 *
 * @return array
 */
function abh_physical_catalog_entries() {
	$max   = abh_physical_catalog_max_rows();
	$saved = get_option( 'abh_physical_catalogs', null );
	if ( is_array( $saved ) && $saved ) {
		$entries = array();
		foreach ( $saved as $row ) {
			$entry = abh_physical_catalog_normalize_entry( $row );
			if ( $entry !== null ) {
				$entries[] = $entry;
			}
		}
		if ( $entries ) {
			return array_slice( $entries, 0, $max );
		}
	}
	return array_slice( abh_physical_catalog_legacy_entries(), 0, $max );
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
 * Whether any catalog can answer right now. Pass true for the primary row only,
 * false for the backups only, or null for the whole list. A switched-off backup
 * does not count as one that can answer.
 *
 * @param bool|null $primary
 * @return bool
 */
function abh_physical_catalog_any_ready( $primary = null ) {
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		if ( $primary !== null && ( $index === 0 ) !== (bool) $primary ) {
			continue;
		}
		if ( abh_physical_catalog_usable( $entry ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The label for a row, such as "Primary" or "Backup 2".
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
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		$rows[] = array(
			'index'      => $index,
			'slot'       => abh_physical_catalog_slot_label( $index ),
			'provider'   => $entry['provider'],
			'label'      => abh_physical_catalog_entry_name( $entry ),
			'primary'    => $index === 0,
			'enabled'    => abh_physical_catalog_enabled( $entry ),
			'ready'      => abh_physical_catalog_ready( $entry ),
			'usable'     => abh_physical_catalog_usable( $entry ),
		);
	}
	return $rows;
}


/**
 * A posted search source, whitelisted. Anything else means the full cascade.
 *
 * @param mixed $source
 * @return string primary|backup|claude|all
 */
function abh_physical_search_source( $source ) {
	$source = is_string( $source ) ? sanitize_key( $source ) : '';
	return in_array( $source, array( 'primary', 'backup', 'claude' ), true ) ? $source : 'all';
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
	return $editions;
}

/**
 * Run the configured catalogs: the primary first, then each backup in the
 * saved order. A provider that is not set up yet is skipped, not failed, and so
 * is a backup whose switch is off: the switch keeps the key without spending a
 * request on it.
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
	foreach ( abh_physical_catalog_entries() as $index => $entry ) {
		if ( $source === 'primary' && $index !== 0 ) {
			continue;
		}
		if ( $source === 'backup' && $index === 0 ) {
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
 * The configured catalogs, named for a sentence: "Primary: UPCMDB". A backup
 * that is switched off, or that has no key yet, says so, so the line matches
 * what a search will do.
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
 * The three Search Physical Media buttons: the label, whether it can run, and
 * what it will ask. The movie editor and Compose both render from this, so the
 * buttons and the copy never drift from the saved databases.
 *
 * A backup whose switch is off is named as switched off rather than set up, so
 * a disabled key never reads as one a search is about to spend.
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
		if ( $row['primary'] ) {
			$primary       = $row['label'];
			$primary_ready = $row['usable'];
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
	$claude_on = function_exists( 'abh_claude_physical_search_enabled' ) && abh_claude_physical_search_enabled();
	$primary_help = 'Add a database under Settings → Writeup drafts.';
	if ( $primary !== '' ) {
		$primary_help = $primary_ready
			? 'Asks ' . $primary . '.'
			: 'Add the ' . $primary . ' key under Settings → Writeup drafts.';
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
	return array(
		'primary' => array(
			'label' => 'Search primary database',
			'ready' => $primary_ready,
			'help'  => $primary_help,
		),
		'backup'  => array(
			'label' => $backup_rows === 1 ? 'Search backup database' : 'Search backup databases',
			'ready' => $ready_backups !== array(),
			'help'  => $backup_help === '' ? 'Add a backup database under Settings → Writeup drafts.' : $backup_help,
		),
		'claude'  => array(
			'label' => 'Search with Claude',
			'ready' => function_exists( 'abh_claude_physical_ready' ) && abh_claude_physical_ready(),
			'help'  => $claude_on ? 'Asks Claude, without the databases.' : 'Claude physical search is off. Turn it on under Settings → Writeup drafts.',
		),
	);
}

/**
 * The line under the Disc editions buttons, naming every database Search
 * Physical Media will ask and where Claude stands.
 *
 * @param string $tail Sentence to close on, worded for the screen.
 * @return string
 */
function abh_physical_search_status_text( $tail = '' ) {
	$named = abh_physical_catalog_named_list();
	$on    = function_exists( 'abh_claude_physical_search_enabled' ) && abh_claude_physical_search_enabled();
	$text  = 'Drafting a writeup searches automatically if the list is empty.';
	$text .= $named ? ' ' . implode( '. ', $named ) . '.' : ' No catalog is set up yet.';
	$text .= $on
		? ' Claude answers when the catalogs come up short.'
		: ' Claude is off, so the catalogs answer alone.';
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
	if ( $source === 'primary' ) {
		return 'The primary database did not find disc editions. Try a backup database, ask Claude, or add them by hand.';
	}
	if ( $source === 'backup' ) {
		return 'The backup databases did not find disc editions. Try the primary database, ask Claude, or add them by hand.';
	}
	return 'No disc editions were found. Try again or add them by hand.';
}

/**
 * Build the entry list from a posted settings form.
 *
 * A blank or unusable credential keeps the saved one, which is what lets every
 * password field ship empty with "paste to replace" as its placeholder. Rows
 * arrive keyed by their own id, so removing a row in the browser simply means
 * the id is absent here, and order is the order they were posted in.
 *
 * Only the first abh_physical_catalog_max_rows() rows of the post are read, so
 * the list cannot grow past a primary and its two backups however it is posted.
 *
 * The first row posted is the primary, and the primary has no switch, so its
 * absence from the post is not a request to switch it off: only a backup can
 * come back switched off, and only by leaving its box unchecked.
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
			'enabled'  => $position === 0 ? true : ! empty( $row['enabled'] ),
		);
		$position++;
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
 * @param string $id       Row id, or the __ID__ sentinel in a template.
 * @param string $provider Provider slug.
 * @param array  $fields   Saved values, empty in a template.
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
 * whether a backup is asked, that database's credentials, and its note.
 *
 * The database is not a choice on the row: every row carries one provider, and
 * a provider is offered once across the list, so a row keeps the database it was
 * added for and the key on file stays with it. Which database is primary is the
 * order of the rows instead — Move up and Move down change places, and each row
 * takes its own saved fields with it.
 *
 * The row always carries the switch, so reordering never leaves a row without
 * one. On the primary it is hidden and forced on: the primary is the database
 * every search starts from, and turning that off is what reordering is for.
 *
 * @param string $id    Row id, or the __ID__ sentinel in a template.
 * @param array  $entry Entry, or a bare provider/fields pair in a template.
 * @param int    $index Row position, or -1 in a template.
 * @return string
 */
function abh_physical_catalog_row_html( $id, $entry, $index ) {
	$provider = isset( $entry['provider'] ) ? (string) $entry['provider'] : '';
	$fields   = isset( $entry['fields'] ) && is_array( $entry['fields'] ) ? $entry['fields'] : array();
	$slot     = (int) $index < 0 ? 'Backup' : abh_physical_catalog_slot_label( $index );
	$primary  = (int) $index === 0;
	$enabled  = abh_physical_catalog_enabled( $entry );
	$html     = '<div class="abh-catalog-row" data-id="' . esc_attr( $id ) . '" data-provider="' . esc_attr( $provider ) . '" data-index="' . ( (int) $index < 0 ? '' : (int) $index ) . '">';
	$html    .= '<p class="abh-catalog-head"><strong class="abh-catalog-slot">' . esc_html( $slot ) . '</strong>';
	$html    .= '<span class="abh-catalog-name">' . esc_html( abh_physical_catalog_entry_name( $entry ) ) . '</span>';
	$html    .= '<span class="abh-catalog-run"' . ( $primary ? ' style="display:none"' : '' ) . '><label title="Uncheck to keep the saved key but stop asking this database when you run a manual search."><input type="checkbox" class="abh-catalog-check" name="abh_catalog[' . esc_attr( $id ) . '][enabled]" value="1"' . checked( $enabled, true, false ) . ( $primary ? ' disabled="disabled"' : '' ) . ' /> Run on Manual Search</label></span>';
	$html    .= '<span class="abh-catalog-actions">';
	$html    .= '<button type="button" class="button-link abh-catalog-up">Move up</button> <button type="button" class="button-link abh-catalog-down">Move down</button> <button type="button" class="button-link abh-catalog-remove">Remove</button>';
	$html    .= '</span></p>';
	// The provider travels as a hidden value rather than as a picker: the row
	// holds the database it was added for, so the saved key cannot be read
	// against a database that did not issue it.
	$html .= '<input type="hidden" name="abh_catalog[' . esc_attr( $id ) . '][provider]" value="' . esc_attr( $provider ) . '" />';
	$html .= '<div class="abh-catalog-fields">' . abh_physical_catalog_fields_html( $id, $provider, $fields ) . '</div>';
	$html .= '<p class="description abh-catalog-note">' . abh_physical_catalog_note_html( $provider ) . '</p>';
	$html .= '</div>';
	return $html;
}

/**
 * Style and script for the database rows: add, remove, and reorder.
 *
 * @return string
 */
function abh_physical_catalog_settings_assets() {
	$html  = '<style>.abh-catalogs{margin:0 0 1rem}.abh-catalog-row{margin:0 0 .6rem;padding:.7rem .85rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px}.abh-catalog-row.is-off{background:#fbfbfc;border-style:dashed}.abh-catalog-head{display:flex;align-items:baseline;gap:.5rem;flex-wrap:wrap;margin:0 0 .4rem}.abh-catalog-slot{min-width:4.5rem}.abh-catalog-name{color:#2271b1;font-weight:600}.abh-catalog-run{font-weight:400;color:#50575e}.abh-catalog-run input{margin:0 0 0 .15rem}.abh-catalog-row.is-off .abh-catalog-name{color:#646970;font-weight:400}.abh-catalog-actions{margin-left:auto;font-size:12px}.abh-catalog-field{margin:.35rem 0}.abh-catalog-field label{font-weight:600}.abh-catalog-note{margin:.45rem 0 0}.abh-catalog-add{margin:.25rem 0 0}</style>';
	$html .= '<script>
(function(){
  var rows = document.getElementById("abh_catalog_rows");
  var addBtn = document.getElementById("abh_catalog_add");
  var picker = document.getElementById("abh_catalog_new");
  var addLine = document.querySelector(".abh-catalog-add");
  var limit = document.querySelector(".abh-catalog-limit");
  if (!rows || !addBtn || !picker) { return; }
  // The list holds a fixed number of rows. The number is rendered by the page,
  // so the two cannot disagree about how many that is.
  var max = parseInt(rows.getAttribute("data-max") || "", 10);
  if (!(max > 0)) { max = 0; }
  var seq = 0;

  function templates(){
    return Array.prototype.slice.call(document.querySelectorAll("template.abh-catalog-template"));
  }

  function templateFor(provider){
    var found = null;
    templates().forEach(function(tpl){
      if (tpl.getAttribute("data-provider") === provider) { found = tpl; }
    });
    return found;
  }

  function rowList(){
    return Array.prototype.slice.call(rows.querySelectorAll(".abh-catalog-row"));
  }

  function registry(){
    return templates().map(function(tpl){
      return { slug: tpl.getAttribute("data-provider") || "", label: tpl.getAttribute("data-label") || "" };
    });
  }

  function usedProviders(){
    var used = {};
    rowList().forEach(function(row){
      var slug = row.getAttribute("data-provider") || "";
      if (slug) { used[slug] = true; }
    });
    return used;
  }

  // A database already on a row is never offered again: a second row of the same
  // provider would read the first row\'s key and spend a second request on the
  // same answer. Every provider is offered once, so the list is a set of
  // databases in an order.
  function fillPicker(){
    var used = usedProviders();
    var was = picker.value;
    picker.innerHTML = "";
    registry().forEach(function(spec){
      if (used[spec.slug]) { return; }
      var option = document.createElement("option");
      option.value = spec.slug;
      option.textContent = spec.label;
      picker.appendChild(option);
    });
    if (was && !used[was]) { picker.value = was; }
    if (!picker.value && picker.options.length) { picker.selectedIndex = 0; }
  }

  function rename(root, id){
    Array.prototype.slice.call(root.querySelectorAll("[name]")).forEach(function(el){
      var name = el.getAttribute("name") || "";
      if (name.indexOf("__ID__") !== -1) { el.setAttribute("name", name.replace(/__ID__/g, id)); }
    });
    var row = root.classList && root.classList.contains("abh-catalog-row") ? root : root.querySelector(".abh-catalog-row");
    if (row) { row.setAttribute("data-id", id); }
  }

  function newId(){
    seq += 1;
    return "c" + Date.now().toString(36) + seq;
  }

  function refresh(){
    var list = rowList();
    list.forEach(function(row, i){
      row.setAttribute("data-index", String(i));
      var slot = row.querySelector(".abh-catalog-slot");
      var up = row.querySelector(".abh-catalog-up");
      var down = row.querySelector(".abh-catalog-down");
      var remove = row.querySelector(".abh-catalog-remove");
      var run = row.querySelector(".abh-catalog-run");
      var box = row.querySelector(".abh-catalog-check");
      if (slot) { slot.textContent = i === 0 ? "Primary" : "Backup " + i; }
      // The order of the rows is the priority, so the two moves say what they do
      // to it rather than only where the row goes.
      if (up) {
        up.style.display = i === 0 ? "none" : "";
        up.title = i === 1 ? "Move up to make this the primary database." : "Move this database up one slot.";
      }
      if (down) {
        down.style.display = i === list.length - 1 ? "none" : "";
        down.title = i === 0 ? "Move down so this database stops being the primary." : "Move this database down one slot.";
      }
      if (remove) { remove.style.display = i === 0 ? "none" : ""; }
      // The primary is always asked, so its switch follows the top slot: hidden
      // and ticked there, and left to the admin everywhere below it.
      if (run) { run.style.display = i === 0 ? "none" : ""; }
      if (box) {
        if (i === 0) { box.checked = true; }
        box.disabled = i === 0;
      }
      row.classList.toggle("is-off", i > 0 && !!box && !box.checked);
    });
    // With every slot taken there is nothing left to add, so the picker and the
    // button go and a line takes their place saying what frees a slot.
    var full = max > 0 && list.length >= max;
    if (addLine) { addLine.style.display = full ? "none" : ""; }
    if (limit) { limit.style.display = full ? "" : "none"; }
    fillPicker();
  }

  addBtn.addEventListener("click", function(){
    // The button is hidden at the cap, but a keyboard or a stray script could
    // still reach it.
    if (max > 0 && rowList().length >= max) { return; }
    var tpl = templateFor(picker.value);
    if (!tpl) { return; }
    var frag = tpl.content.cloneNode(true);
    rename(frag, newId());
    rows.appendChild(frag);
    refresh();
    var added = rowList().pop();
    var input = added ? added.querySelector(".abh-catalog-fields input") : null;
    if (input) { input.focus(); }
  });

  rows.addEventListener("change", function(e){
    // Ticking the switch only repaints the row it sits on.
    if (e.target && e.target.classList && e.target.classList.contains("abh-catalog-check")) {
      var row = e.target.closest(".abh-catalog-row");
      if (row && row.getAttribute("data-index") !== "0") {
        row.classList.toggle("is-off", !e.target.checked);
      }
    }
  });

  rows.addEventListener("click", function(e){
    var btn = e.target && e.target.closest ? e.target.closest("button") : null;
    if (!btn) { return; }
    var row = btn.closest(".abh-catalog-row");
    if (!row) { return; }
    if (btn.classList.contains("abh-catalog-remove")) {
      rows.removeChild(row);
      refresh();
      return;
    }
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
 * The settings fieldset for the databases: the saved rows, the picker, and one
 * hidden template per provider for the add button.
 *
 * The picker offers the databases that are not on a row yet, and it and the
 * button are hidden once the list is full, with a line in their place saying
 * what frees a slot. The rows come from abh_physical_catalog_entries(), so the
 * page can only ever show as many rows as abh_physical_catalog_max_rows()
 * allows.
 *
 * @return string
 */
function abh_physical_catalog_settings_html() {
	$listed  = abh_physical_catalog_entries();
	$max     = abh_physical_catalog_max_rows();
	$full    = count( $listed ) >= $max;
	$named   = abh_physical_catalog_named_list();
	$html    = '<div class="abh-catalogs" id="abh_catalogs">';
	$html   .= '<p class="description">Search Physical Media asks the primary database first, then each backup in the order listed. The list holds a primary and up to ' . (int) ( $max - 1 ) . ' backups. Move up and Move down change which database is primary: a row takes its own saved key with it. Uncheck Run on Manual Search on a backup to keep its key and stop asking it. Only a manual search asks these databases. The site\'s own search never does. Leave a key blank to keep the one already saved; paste to replace it.</p>';
	$html   .= '<p class="description abh-catalog-summary"><strong>Saved databases:</strong> ' . esc_html( $named ? implode( '. ', $named ) . '.' : 'none yet.' ) . '</p>';
	$html   .= '<div class="abh-catalog-rows" id="abh_catalog_rows" data-max="' . (int) $max . '">';
	foreach ( $listed as $index => $entry ) {
		$html .= abh_physical_catalog_row_html( $entry['id'], $entry, $index );
	}
	$html .= '</div>';
	$html .= '<p class="abh-catalog-add"' . ( $full ? ' style="display:none"' : '' ) . '><select id="abh_catalog_new" autocomplete="off">';
	foreach ( abh_physical_catalog_providers() as $slug => $spec ) {
		$label = isset( $spec['label'] ) ? (string) $spec['label'] : $slug;
		$html .= '<option value="' . esc_attr( $slug ) . '">' . esc_html( $label ) . '</option>';
	}
	$html .= '</select> <button type="button" class="button" id="abh_catalog_add">Add backup database</button></p>';
	$html .= '<p class="description abh-catalog-limit"' . ( $full ? '' : ' style="display:none"' ) . '>A primary and ' . (int) ( $max - 1 ) . ' backups is the whole list. Remove a backup to add another.</p>';
	$html .= '</div>';
	foreach ( abh_physical_catalog_providers() as $slug => $spec ) {
		$label = isset( $spec['label'] ) ? (string) $spec['label'] : $slug;
		$html .= '<template class="abh-catalog-template" data-provider="' . esc_attr( $slug ) . '" data-label="' . esc_attr( $label ) . '">';
		$html .= abh_physical_catalog_row_html( '__ID__', array( 'provider' => $slug, 'fields' => array() ), -1 );
		$html .= '</template>';
	}
	$html .= abh_physical_catalog_settings_assets();
	return $html;
}

