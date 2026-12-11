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
	delete_user_meta( $user_id, 'abh_library_prompt_done' );
	delete_user_meta( $user_id, 'abh_library_prompt_current' );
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

if ( $action === 'verify-sent' ) {
	$login = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhplayreg';
	$user  = get_user_by( 'login', $login );
	$sent  = false;
	if ( $user ) {
		// Set by abh_email_verify_send() only when wp_mail() reported success, and
		// cleared by forget-register, so it is a race-free "mail was dispatched".
		$sent = (bool) get_transient( 'abh_verify_send_' . (int) $user->ID );
	}
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => (bool) $user, 'sent' => $sent ) ) . "\n";
	return;
}

if ( $action === 'verify-redirect' ) {
	$login = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhplayreg';
	$user  = get_user_by( 'login', $login );
	$stored = $user ? (string) get_user_meta( (int) $user->ID, 'abh_email_verify_redirect', true ) : '';
	$path   = $stored !== '' ? (string) wp_parse_url( $stored, PHP_URL_PATH ) : '';
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'ok'     => (bool) $user,
			'stored' => $stored,
			'path'   => $path === '' ? '/' : $path,
		)
	) . "\n";
	return;
}

if ( $action === 'google-signup-home' ) {
	if ( ! function_exists( 'abh_google_callback' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'Google callback is unavailable.' ) ) . "\n";
		return;
	}
	$fn  = new ReflectionFunction( 'abh_google_callback' );
	$src = implode( '', array_slice( file( $fn->getFileName() ), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1 ) );
	$lands_home = (bool) preg_match( '/if\s*\(\s*\$created\s*\)\s*\{\s*\$redirect\s*=\s*home_url\(\s*[\'"]\/[\'"]\s*\)\s*;/s', $src );
	echo "\nABH_JSON:" . wp_json_encode( array( 'ok' => true, 'lands_home' => $lands_home ) ) . "\n";
	return;
}

if ( $action === 'verify-link' ) {
	$login = getenv( 'ABH_TEST_LOGIN' ) ? getenv( 'ABH_TEST_LOGIN' ) : 'abhplayreg';
	$user  = get_user_by( 'login', $login );
	if ( ! $user || ! function_exists( 'abh_email_verify_issue' ) || ! function_exists( 'abh_email_verify_link' ) ) {
		echo "\nABH_JSON:" . wp_json_encode( array( 'error' => 'missing test user or verify helpers' ) ) . "\n";
		return;
	}
	// Issue the key through the plugin's own code so the URL exercises the real
	// confirm handler end to end; Mailhog delivery must not gate the suite.
	$key = abh_email_verify_issue( (int) $user->ID );
	echo "\nABH_JSON:" . wp_json_encode(
		array(
			'url'  => abh_email_verify_link( (int) $user->ID, $key ),
			'sent' => (bool) get_transient( 'abh_verify_send_' . (int) $user->ID ),
		)
	) . "\n";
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
