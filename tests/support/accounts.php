<?php
/**
 * Local-only helpers for the account Playwright suite.
 * Invoked with `wp eval-file` inside the DevKinsta PHP container.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? getenv( 'ABH_TEST_ACTION' ) : 'ensure';
$logins = array( 'abhplayok', 'abhplayhold', 'abhplayreg' );

function abh_test_account_cleanup_library( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! function_exists( 'abh_library_table' ) || ! function_exists( 'abh_library_delete_row' ) ) {
		return;
	}
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT id FROM ' . abh_library_table() . ' WHERE user_id = %d',
			$user_id
		)
	);
	foreach ( (array) $ids as $row_id ) {
		abh_library_delete_row( (int) $row_id, $user_id );
	}
}

function abh_test_account_user( $login, $verified ) {
	$email = $login . '@example.com';
	$pass  = 'Local-playwright-1';
	$user  = get_user_by( 'login', $login );
	if ( ! $user ) {
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => $pass,
				'display_name' => $login,
				'role'         => 'subscriber',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			$error = $user_id->get_error_message();
			if ( strpos( $error, 'already exists' ) !== false || strpos( $error, 'exists' ) !== false ) {
				$user = get_user_by( 'login', $login );
				if ( $user ) {
					$user_id = (int) $user->ID;
				} else {
					return $user_id;
				}
			} else {
				return $user_id;
			}
		}
	} else {
		$user_id = (int) $user->ID;
	}
	wp_set_password( $pass, $user_id );
	$user_obj = new WP_User( $user_id );
	$user_obj->set_role( 'subscriber' );
	update_user_meta( $user_id, 'abh_email_verified', $verified ? '1' : '0' );
	return (int) $user_id;
}

if ( $action === 'forget-register' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	$user = get_user_by( 'login', 'abhplayreg' );
	if ( $user ) {
		$id = (int) $user->ID;
		abh_test_account_cleanup_library( $id );
		delete_transient( 'abh_verify_send_' . $id );
		wp_delete_user( $id );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

if ( $action === 'clear-library' ) {
	$login = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhplayok';
	$user  = get_user_by( 'login', $login );
	if ( $user ) {
		abh_test_account_cleanup_library( (int) $user->ID );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

if ( $action === 'cleanup' ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $logins as $login ) {
		$user = get_user_by( 'login', $login );
		if ( $user ) {
			abh_test_account_cleanup_library( (int) $user->ID );
			delete_transient( 'abh_verify_send_' . (int) $user->ID );
			wp_delete_user( (int) $user->ID );
		}
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true ) ) . "\n";
	return;
}

$made = array();
foreach ( array( 'abhplayok' => true, 'abhplayhold' => false ) as $login => $verified ) {
	$user_id = abh_test_account_user( $login, $verified );
	if ( is_wp_error( $user_id ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => $user_id->get_error_message() ) ) . "\n";
		return;
	}
	$made[ $login ] = $user_id;
}

echo "\nABH_JSON:" . wp_json_encode( array( 'users' => $made ) ) . "\n";
