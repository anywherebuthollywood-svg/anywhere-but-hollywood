<?php
/**
 * Fixtures for tests/production-notes.spec.js, run by `wp eval-file`.
 *
 * The spec drives the two panels the read appears on, and both of them need a
 * film whose production facts are known: one with an IMDb id so the read has
 * something to find, no notes in the box so the buttons start in their empty
 * state, and a drafting key on the site so the Angle box the hook writes into
 * is on the page. `ensure` builds that film and opens the drafting slot with a
 * shape-valid local-only string that never leaves this machine — the spec
 * answers the read in the browser, so no source and no provider is reached.
 *
 * `cleanup` deletes the film and puts the options back the way they were found,
 * so a run leaves the site as it was even when it fails part way.
 *
 *   docker exec -e ABH_TEST_ACTION=ensure devkinsta_fpm wp --allow-root \
 *     --path=/www/kinsta/public/anywherebuthollywood \
 *     eval-file /www/kinsta/public/anywherebuthollywood/tests/support/production-notes-live.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function pn_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/**
 * The film the spec drives, and the options `ensure` moves.
 */
function pn_title() {
	return 'ABH Production Notes Test';
}

function pn_option_names() {
	return array( 'abh_anthropic_api_key' );
}

function pn_snapshot_option() {
	return 'abh_production_notes_test_options';
}

/**
 * The drafting slot this fixture opens.
 *
 * Named here rather than inline so a slot that still holds it can be told
 * apart from the site's own key: a cleanup that never ran leaves this value
 * in place, and reporting that is the point.
 *
 * @return string
 */
function pn_key() {
	return 'sk-ant-abhplaynotes';
}

/** The IMDb id the fixture carries: Fitzcarraldo, which has a production section. */
function pn_imdb() {
	return 'tt0083946';
}

/**
 * The fixture's post id, or 0 when it is not on the site.
 *
 * @return int
 */
function pn_find() {
	$found = get_posts(
		array(
			'post_type'        => 'movie',
			'post_status'      => array( 'draft', 'pending', 'publish', 'private' ),
			'title'            => pn_title(),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	return $found ? (int) $found[0] : 0;
}

/**
 * The fixture's post id, creating the film when it is not there.
 *
 * @return int
 */
function pn_movie() {
	$id = pn_find();
	if ( $id > 0 ) {
		return $id;
	}
	return (int) wp_insert_post(
		array(
			'post_type'   => 'movie',
			'post_status' => 'draft',
			'post_title'  => pn_title(),
		)
	);
}

// A drafting slot that already holds this fixture's own placeholder is the
// fingerprint of a run that never reached its cleanup: the site's key is gone
// from it, so there is nothing real to snapshot and the run should say so.
$pn_stale = (string) get_option( 'abh_anthropic_api_key', '' ) === pn_key();

$action = getenv( 'ABH_TEST_ACTION' ) ? (string) getenv( 'ABH_TEST_ACTION' ) : 'ensure';

if ( 'ensure' === $action ) {
	$id = pn_movie();
	if ( $id < 1 ) {
		pn_json( array( 'error' => 'could not create the film' ) );
		return;
	}
	// The film starts as a draft with no writeup, so both screens treat it as a
	// catalog film and the panels that draft from it are rendered.
	update_post_meta( $id, 'cf_imdb_id', pn_imdb() );
	foreach ( array( 'cf_production_notes', 'cf_production_notes_source', 'cf_production_notes_at', 'cf_production_notes_imdb', 'cf_plot', 'abh_claude_angle' ) as $key ) {
		delete_post_meta( $id, $key );
	}
	// Snapshot only what was there before the first `ensure`. A run that is
	// interrupted leaves the snapshot behind, and a second `ensure` that
	// snapshotted again would record the placeholder key as the site's own and
	// put it back for good when the cleanup finally ran.
	if ( ! is_array( get_option( pn_snapshot_option(), null ) ) ) {
		update_option( pn_snapshot_option(), array( 'options' => pn_snapshot() ), false );
	}
	update_option( 'abh_anthropic_api_key', pn_key(), false );
	pn_json(
		array(
			'ok'         => true,
			'movie_id'   => $id,
			'imdb'       => pn_imdb(),
			'claude'     => function_exists( 'abh_claude_api_key' ) && '' !== abh_claude_api_key(),
			'manual'     => '1' === (string) get_post_meta( $id, 'abh_manual_movie', true ),
			'status'     => (string) get_post_status( $id ),
			'stale_key'  => $pn_stale,
		)
	);
	return;
}

/**
 * What the options looked like before `ensure` moved them.
 *
 * @return array<string,mixed>
 */
function pn_snapshot() {
	$snap = array();
	foreach ( pn_option_names() as $name ) {
		$value = get_option( $name, null );
		if ( null !== $value ) {
			$snap[ $name ] = $value;
		}
	}
	return $snap;
}

if ( 'seed' === $action ) {
	// Notes written by hand on a film with no article read: the state the
	// Editorial screen shows against a record rather than against the web.
	$id = pn_find();
	if ( $id < 1 ) {
		pn_json( array( 'error' => 'missing test film' ) );
		return;
	}
	update_post_meta( $id, 'cf_production_notes', (string) getenv( 'ABH_TEST_NOTES' ) );
	delete_post_meta( $id, 'cf_production_notes_source' );
	delete_post_meta( $id, 'abh_claude_angle' );
	pn_json( array( 'ok' => true, 'movie_id' => $id ) );
	return;
}

if ( 'cleanup' === $action ) {
	$id     = pn_find();
	$saved  = get_option( pn_snapshot_option(), null );
	$deleted = 0;
	if ( $id > 0 && wp_delete_post( $id, true ) ) {
		$deleted = $id;
	}
	if ( is_array( $saved ) && isset( $saved['options'] ) && is_array( $saved['options'] ) ) {
		foreach ( pn_option_names() as $name ) {
			if ( array_key_exists( $name, $saved['options'] ) ) {
				update_option( $name, $saved['options'][ $name ], false );
			} else {
				delete_option( $name );
			}
		}
	}
	delete_option( pn_snapshot_option() );
	pn_json( array( 'ok' => true, 'deleted' => $deleted ) );
	return;
}

pn_json( array( 'error' => 'Unknown action: ' . $action ) );
