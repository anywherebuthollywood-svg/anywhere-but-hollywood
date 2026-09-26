<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email confirmation for password signups.
 *
 * Existing accounts and Google sign-in are treated as confirmed.
 * Only users with abh_email_verified=0 are blocked until they click the link.
 */

function abh_email_verify_lifetime() {
	return 2 * DAY_IN_SECONDS;
}

function abh_user_email_is_verified( $user ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! ( $user instanceof WP_User ) ) {
		return false;
	}
	if ( user_can( $user, 'edit_posts' ) ) {
		return true;
	}
	$flag = get_user_meta( $user->ID, 'abh_email_verified', true );
	return (string) $flag !== '0';
}

function abh_email_verify_mark( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return;
	}
	update_user_meta( $user_id, 'abh_email_verified', '1' );
	delete_user_meta( $user_id, 'abh_email_verify_key' );
	delete_user_meta( $user_id, 'abh_email_verify_expires' );
}

function abh_email_verify_register_url( $args = array() ) {
	$page = get_permalink( 2112 );
	if ( ! $page ) {
		$page = wp_registration_url();
	}
	if ( ! empty( $_REQUEST['redirect_to'] ) ) {
		$args['redirect_to'] = wp_unslash( $_REQUEST['redirect_to'] );
	}
	return $args ? add_query_arg( $args, $page ) : $page;
}

function abh_email_verify_link( $user_id, $key ) {
	return add_query_arg(
		array(
			'abh_confirm' => '1',
			'u'           => (int) $user_id,
			'k'           => $key,
		),
		wp_login_url()
	);
}

function abh_email_verify_send( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user || ! is_email( $user->user_email ) ) {
		return false;
	}
	$lock = 'abh_verify_send_' . $user->ID;
	if ( get_transient( $lock ) ) {
		return true;
	}

	$key = wp_generate_password( 32, false, false );
	update_user_meta( $user->ID, 'abh_email_verified', '0' );
	update_user_meta( $user->ID, 'abh_email_verify_key', wp_hash( $key ) );
	update_user_meta( $user->ID, 'abh_email_verify_expires', time() + abh_email_verify_lifetime() );

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$link = abh_email_verify_link( $user->ID, $key );
	$subject = sprintf( '[%s] Confirm your email', $site );
	$body    = sprintf(
		"Thanks for joining %s.\n\nConfirm this address so we can email you about your library, comment replies, and any lists you join later.\n\n%s\n\nThis link expires in 48 hours. If you did not create an account, ignore this email.\n",
		$site,
		$link
	);
	$sent = wp_mail( $user->user_email, $subject, $body );
	if ( $sent ) {
		set_transient( $lock, 1, 90 );
	}
	return $sent;
}

function abh_email_verify_start( $user_id, $redirect = '' ) {
	$user_id = (int) $user_id;
	if ( $redirect !== '' ) {
		update_user_meta( $user_id, 'abh_email_verify_redirect', esc_url_raw( $redirect ) );
	}
	return abh_email_verify_send( $user_id );
}

function abh_email_verify_finish( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return home_url( '/' );
	}
	$target = (string) get_user_meta( $user->ID, 'abh_email_verify_redirect', true );
	delete_user_meta( $user->ID, 'abh_email_verify_redirect' );
	$target = wp_validate_redirect( $target, '' );
	if ( $target === '' ) {
		$target = function_exists( 'abh_member_home_url' ) ? abh_member_home_url() : home_url( '/' );
	}
	abh_email_verify_mark( $user->ID );
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true );
	do_action( 'wp_login', $user->user_login, $user );
	return $target;
}

add_action(
	'init',
	function () {
		if ( empty( $_GET['abh_confirm'] ) || empty( $_GET['u'] ) || empty( $_GET['k'] ) ) {
			return;
		}
		$user_id = (int) wp_unslash( $_GET['u'] );
		$key     = sanitize_text_field( wp_unslash( $_GET['k'] ) );
		$user    = get_userdata( $user_id );
		if ( ! $user || $key === '' ) {
			wp_safe_redirect( add_query_arg( 'abh_verify', 'bad', wp_login_url() ) );
			exit;
		}
		if ( abh_user_email_is_verified( $user ) ) {
			wp_safe_redirect( abh_email_verify_finish( $user->ID ) );
			exit;
		}
		$stored  = (string) get_user_meta( $user->ID, 'abh_email_verify_key', true );
		$expires = (int) get_user_meta( $user->ID, 'abh_email_verify_expires', true );
		if ( $stored === '' || $expires < time() || ! hash_equals( $stored, wp_hash( $key ) ) ) {
			wp_safe_redirect( add_query_arg( 'abh_verify', 'bad', wp_login_url() ) );
			exit;
		}
		wp_safe_redirect( abh_email_verify_finish( $user->ID ) );
		exit;
	},
	1
);

add_action(
	'init',
	function () {
		if ( empty( $_POST['abh_verify_resend'] ) ) {
			return;
		}
		$redirect = abh_email_verify_register_url( array( 'abh_verify' => 'resent' ) );
		if ( ! isset( $_POST['abh_verify_resend_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_verify_resend_nonce'] ), 'abh_verify_resend' ) ) {
			wp_safe_redirect( $redirect );
			exit;
		}
		$email = isset( $_POST['abh_verify_email'] ) ? sanitize_email( wp_unslash( $_POST['abh_verify_email'] ) ) : '';
		$user  = $email !== '' ? get_user_by( 'email', $email ) : false;
		if ( $user && ! abh_user_email_is_verified( $user ) ) {
			abh_email_verify_send( $user->ID );
		}
		wp_safe_redirect( $redirect );
		exit;
	},
	5
);

add_filter(
	'wp_authenticate_user',
	function ( $user ) {
		if ( is_wp_error( $user ) || abh_user_email_is_verified( $user ) ) {
			return $user;
		}
		return new WP_Error(
			'abh_unverified',
			'Confirm your email before signing in. Check your inbox, or request a new link from the create-account page.'
		);
	},
	30
);

add_action(
	'after_password_reset',
	function ( $user ) {
		if ( $user instanceof WP_User ) {
			abh_email_verify_mark( $user->ID );
		}
	}
);

add_filter(
	'login_message',
	function ( $message ) {
		$status = isset( $_GET['abh_verify'] ) ? sanitize_key( wp_unslash( $_GET['abh_verify'] ) ) : '';
		if ( $status === 'bad' ) {
			return $message . '<p class="message">That confirmation link is invalid or expired. Request a new one from the create-account page.</p>';
		}
		if ( $status === 'resent' ) {
			return $message . '<p class="message">If that address has an unconfirmed account, we sent a new link.</p>';
		}
		return $message;
	}
);
