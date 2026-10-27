<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_login_slug() {
	return 'login';
}

function abh_request_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$home = untrailingslashit( $home );
	if ( $home !== '' && $home !== '/' && strpos( $path, $home ) === 0 ) {
		$path = substr( $path, strlen( $home ) );
		if ( $path === '' ) {
			$path = '/';
		}
	}
	return untrailingslashit( $path );
}

function abh_request_is_pretty_login() {
	return abh_request_path() === '/' . abh_login_slug();
}

function abh_request_is_wp_login_php() {
	$path = abh_request_path();
	return substr( $path, -strlen( 'wp-login.php' ) ) === 'wp-login.php';
}

function abh_rewrite_login_php_url( $url, $path ) {
	$path = (string) $path;
	if ( $path === 'wp-login.php' || strpos( $path, 'wp-login.php?' ) === 0 ) {
		return str_replace( 'wp-login.php', abh_login_slug(), $url );
	}
	return $url;
}

add_filter(
	'site_url',
	function ( $url, $path ) {
		return abh_rewrite_login_php_url( $url, $path );
	},
	10,
	2
);

add_filter(
	'network_site_url',
	function ( $url, $path ) {
		return abh_rewrite_login_php_url( $url, $path );
	},
	10,
	2
);

add_filter(
	'logout_url',
	function ( $url ) {
		return str_replace( 'wp-login.php', abh_login_slug(), $url );
	},
	10
);

add_filter(
	'login_title',
	function () {
		return 'Login';
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! abh_request_is_pretty_login() ) {
			return;
		}
		global $pagenow;
		$pagenow = 'wp-login.php';
	},
	0
);

add_action(
	'wp_loaded',
	function () {
		$action = isset( $_REQUEST['action'] ) ? (string) wp_unslash( $_REQUEST['action'] ) : '';
		if ( $action === 'register' && ( abh_request_is_pretty_login() || abh_request_is_wp_login_php() ) && function_exists( 'abh_register_page_url' ) ) {
			$target = abh_register_page_url();
			if ( ! empty( $_REQUEST['redirect_to'] ) ) {
				$target = add_query_arg( 'redirect_to', wp_unslash( $_REQUEST['redirect_to'] ), $target );
			}
			wp_safe_redirect( $target, 302 );
			exit;
		}

		if ( abh_request_is_pretty_login() ) {
			require ABSPATH . 'wp-login.php';
			exit;
		}

		if ( ! abh_request_is_wp_login_php() ) {
			return;
		}

		if ( ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' )
			|| ! empty( $_REQUEST['loginSocial'] )
			|| ( isset( $_REQUEST['action'] ) && $_REQUEST['action'] === 'postpass' ) ) {
			return;
		}

		$target = home_url( '/' . abh_login_slug() . '/' );
		$query  = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
		if ( $query !== '' ) {
			$target .= '?' . $query;
		}
		wp_safe_redirect( $target, 302 );
		exit;
	},
	0
);
