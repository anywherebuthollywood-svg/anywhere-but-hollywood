<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end members (and authors) should not use wp-admin.
 * Administrators keep the dashboard. admin-ajax.php stays available.
 */
function abh_user_can_use_wp_admin( $user = null ) {
	if ( $user instanceof WP_User ) {
		return user_can( $user, 'manage_options' );
	}
	return current_user_can( 'manage_options' );
}

function abh_member_home_url() {
	$library = get_permalink( 7311 );
	return $library ? $library : home_url( '/' );
}

add_action(
	'admin_init',
	function () {
		if ( wp_doing_ajax() ) {
			return;
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return;
		}
		// Front-end forms post here. The contact handler checks its own nonce.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( $action === 'abh_contact' ) {
			return;
		}
		if ( abh_user_can_use_wp_admin() ) {
			return;
		}
		wp_safe_redirect( abh_member_home_url() );
		exit;
	},
	0
);

add_filter(
	'show_admin_bar',
	function ( $show ) {
		if ( ! is_admin() ) {
			return false;
		}
		return $show;
	},
	99
);

add_filter(
	'login_redirect',
	function ( $redirect_to, $requested, $user ) {
		if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
			return $redirect_to;
		}
		if ( abh_user_can_use_wp_admin( $user ) ) {
			return $redirect_to;
		}
		return function_exists( 'abh_signup_landing_url' ) ? abh_signup_landing_url( $requested ) : home_url( '/' );
	},
	99,
	3
);
