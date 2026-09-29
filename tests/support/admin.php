<?php
/**
 * Local-only helpers for the administrator Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'ensure';
$login  = 'abhplayadmin';

function abh_test_admin_user() {
	return get_user_by( 'login', 'abhplayadmin' );
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user = abh_test_admin_user();
	if ( $user ) {
		wp_delete_user( (int) $user->ID );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

$pass = 'Local-playwright-1';
$user = abh_test_admin_user();
if ( ! $user ) {
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.com',
			'user_pass'    => $pass,
			'display_name' => 'Play Admin',
			'nickname'     => 'Play Admin',
			'role'         => 'administrator',
		)
	);
	if ( is_wp_error( $user_id ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $user_id->get_error_message() ) ) . "\n";
		return;
	}
} else {
	$user_id = (int) $user->ID;
	wp_set_password( $pass, $user_id );
	wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => 'Play Admin',
			'nickname'     => 'Play Admin',
		)
	);
	$user_obj = new WP_User( $user_id );
	$user_obj->set_role( 'administrator' );
}

update_user_meta( $user_id, 'abh_email_verified', '1' );

echo "\nABH_JSON:" . wp_json_encode( array( 'id' => (int) $user_id ) ) . "\n";
