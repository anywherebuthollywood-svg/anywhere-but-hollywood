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
		if ( is_user_logged_in() && ! abh_user_can_use_wp_admin() ) {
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
		$target = $requested !== '' ? $requested : (string) $redirect_to;
		if ( $target !== '' && strpos( $target, 'wp-admin' ) === false && strpos( $target, 'wp-login.php' ) === false && ! preg_match( '#/login(/|$|\?)#', $target ) ) {
			return $redirect_to;
		}
		return abh_member_home_url();
	},
	99,
	3
);
