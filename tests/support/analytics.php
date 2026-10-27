<?php
/**
 * Local-only checks for the analytics gate, invoked with `wp eval-file` inside
 * the DevKinsta PHP container.
 *
 * The rule is answered twice: once for the copy actually being served, and once
 * with home_url() faked to the public site, so the answer can be read as the
 * host's verdict rather than a blanket off switch. The measurement ID is written
 * for the second half only, because with no ID saved nothing legitimately
 * prints, and it is put back afterwards.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_test_analytics_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/**
 * Everything the gate decides for the request as it stands.
 *
 * @return array
 */
function abh_test_analytics_state() {
	$types = (array) apply_filters( 'googlesitekit_allowed_tag_environment_types', array( 'production' ) );
	return array(
		'environment'       => abh_environment_name(),
		'host'              => abh_site_host(),
		'live_site'         => abh_analytics_is_live_site(),
		'should_print'      => abh_analytics_should_print(),
		'allowed_env_types' => array_values( $types ),
		'tag_blocked'       => ! in_array( wp_get_environment_type(), $types, true ),
		'opted_out'         => (bool) apply_filters( 'googlesitekit_analytics_tracking_disabled', false ),
	);
}

/**
 * The public site, from the one thing the rule reads.
 *
 * @return array
 */
function abh_test_analytics_gate() {
	wp_set_current_user( 0 );

	$reply = array( 'local' => abh_test_analytics_state() );

	$keep = get_option( 'abh_ga_measurement_id' );
	update_option( 'abh_ga_measurement_id', '', false );
	add_filter(
		'pre_option_home',
		function () {
			return 'https://' . abh_public_host();
		}
	);
	$reply['public_no_id'] = abh_test_analytics_state();

	// A reader on the public site with an ID saved is the case the tag exists for.
	update_option( 'abh_ga_measurement_id', 'G-TESTONLY0', false );
	$reply['public_with_id'] = abh_test_analytics_state();

	if ( false === $keep ) {
		delete_option( 'abh_ga_measurement_id' );
	} else {
		update_option( 'abh_ga_measurement_id', $keep, false );
	}

	return $reply;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'gate';

if ( $action === 'gate' ) {
	abh_test_analytics_json( abh_test_analytics_gate() );
}
