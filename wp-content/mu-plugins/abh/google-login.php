<?php
/**
 * Sign in with Google. Creates or matches a WordPress account from a verified Gmail address.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter(
	'nsl_finalize_settings_nextend_social_login',
	function ( $settings ) {
		if ( is_array( $settings ) ) {
			$settings['enabled'] = array();
		}
		return $settings;
	}
);

function abh_google_client_id() {
	return trim( (string) get_option( 'abh_google_client_id', '' ) );
}

function abh_google_client_secret() {
	return trim( (string) get_option( 'abh_google_client_secret', '' ) );
}

function abh_google_ready() {
	return abh_google_client_id() !== '' && abh_google_client_secret() !== '';
}

function abh_google_callback_uri() {
	return home_url( '/' . abh_login_slug() . '/?abh_google=callback' );
}

function abh_google_default_redirect() {
	return function_exists( 'abh_signup_landing_url' ) ? abh_signup_landing_url() : home_url( '/' );
}

function abh_google_start_url( $redirect ) {
	$redirect = wp_validate_redirect( $redirect, abh_google_default_redirect() );
	return add_query_arg(
		array(
			'abh_google'  => 'start',
			'redirect_to' => $redirect,
		),
		home_url( '/' . abh_login_slug() . '/' )
	);
}

function abh_google_button( $redirect ) {
	if ( ! abh_google_ready() || is_user_logged_in() ) {
		return '';
	}
	if ( function_exists( 'abh_is_facebook_in_app' ) && abh_is_facebook_in_app() ) {
		return '';
	}
	$url = abh_google_start_url( $redirect );
	$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" aria-hidden="true" focusable="false"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 8 3.1l5.7-5.7C34.2 6.1 29.4 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.7-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 16 19 12 24 12c3.1 0 5.8 1.2 8 3.1l5.7-5.7C34.2 6.1 29.4 4 24 4 16.3 4 9.6 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 10-2 13.6-5.2l-6.3-5.3C29.2 35.1 26.7 36 24 36c-5.3 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-1.1 3.2-3.5 5.7-6.7 7.1l6.3 5.3C37.4 38.4 44 34 44 24c0-1.3-.1-2.7-.4-3.5z"/></svg>';
	return '<a class="abh-google-login" href="' . esc_url( $url ) . '">' . $svg . '<span>Continue with Google</span></a>';
}

function abh_google_styles() {
	return '.abh-google-login{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;box-sizing:border-box;margin:0 0 14px;padding:10px 16px;background:#fff;border:1px solid #747775;border-radius:4px;color:#1f1f1f;font-size:16px;font-weight:500;line-height:20px;text-decoration:none}'
		. '.abh-google-login,.abh-google-login:hover,.abh-google-login:focus,.abh-google-login:visited,.abh-google-login span{color:#1f1f1f!important;text-decoration:none}'
		. 'html[data-abh-theme="dark"] .abh-google-login,html[data-abh-theme="dark"] .abh-google-login span,html[data-abh-theme="dark"] .abh-google-login:hover,html[data-abh-theme="dark"] .abh-google-login:focus,html[data-abh-theme="dark"] .abh-google-login:visited,html[data-abh-theme="dark"] .entry-content a.abh-google-login,html[data-abh-theme="dark"] .entry-content a.abh-google-login span{background:#fff!important;color:#1f1f1f!important;border-color:#747775}'
		. '.abh-google-login svg{width:18px;height:18px;flex:0 0 auto}';
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() ) {
			return;
		}
		wp_register_style( 'abh-google-login', false, array(), '1.2' );
		wp_enqueue_style( 'abh-google-login' );
		wp_add_inline_style( 'abh-google-login', abh_google_styles() );
	}
);

add_action(
	'login_enqueue_scripts',
	function () {
		wp_register_style( 'abh-google-login', false, array(), '1.2' );
		wp_enqueue_style( 'abh-google-login' );
		wp_add_inline_style( 'abh-google-login', abh_google_styles() . 'body.login .abh-google-login{margin:0}');
	}
);

add_action(
	'login_form',
	function () {
		$redirect = abh_google_default_redirect();
		if ( ! empty( $_REQUEST['redirect_to'] ) ) {
			$redirect = wp_unslash( $_REQUEST['redirect_to'] );
		}
		$button = abh_google_button( $redirect );
		if ( $button === '' ) {
			return;
		}
		echo '<div class="abh-google-login-wrap">' . $button . '</div>';
	}
);

add_filter(
	'login_message',
	function ( $message ) {
		if ( empty( $_GET['abh_google_error'] ) ) {
			return $message;
		}
		$code = sanitize_key( wp_unslash( $_GET['abh_google_error'] ) );
		$text = 'Google sign-in did not finish. Try again.';
		if ( $code === 'closed' ) {
			$text = 'Registration is currently closed.';
		} elseif ( $code === 'unverified' ) {
			$text = 'Google did not confirm that email address.';
		} elseif ( $code === 'denied' ) {
			$text = 'Google sign-in was canceled.';
		}
		return $message . '<p class="message">' . esc_html( $text ) . '</p>';
	}
);

add_action(
	'login_init',
	function () {
		$step = isset( $_GET['abh_google'] ) ? sanitize_key( wp_unslash( $_GET['abh_google'] ) ) : '';
		if ( $step === 'start' ) {
			abh_google_start();
		} elseif ( $step === 'callback' ) {
			abh_google_callback();
		}
	}
);

function abh_google_fail( $code ) {
	wp_safe_redirect( add_query_arg( 'abh_google_error', $code, home_url( '/' . abh_login_slug() . '/' ) ) );
	exit;
}

function abh_google_start() {
	if ( ! abh_google_ready() ) {
		abh_google_fail( 'failed' );
	}
	$redirect = abh_google_default_redirect();
	if ( ! empty( $_GET['redirect_to'] ) ) {
		$redirect = wp_unslash( $_GET['redirect_to'] );
	}
	$redirect = wp_validate_redirect( $redirect, abh_google_default_redirect() );
	$state    = wp_generate_password( 32, false, false );
	set_transient( 'abh_gs_' . $state, $redirect, 10 * MINUTE_IN_SECONDS );
	setcookie(
		'abh_google_state',
		$state,
		array(
			'expires'  => time() + 600,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
	$url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(
		array(
			'client_id'     => abh_google_client_id(),
			'redirect_uri'  => abh_google_callback_uri(),
			'response_type' => 'code',
			'scope'         => 'openid email profile',
			'state'         => $state,
			'prompt'        => 'select_account',
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
	wp_redirect( $url );
	exit;
}

function abh_google_callback() {
	if ( isset( $_GET['error'] ) ) {
		$code = sanitize_key( wp_unslash( $_GET['error'] ) );
		abh_google_fail( $code === 'access_denied' ? 'denied' : 'failed' );
	}
	$state  = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
	$cookie = isset( $_COOKIE['abh_google_state'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['abh_google_state'] ) ) : '';
	$code   = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
	if ( $state === '' || $code === '' || ! hash_equals( $state, $cookie ) ) {
		abh_google_fail( 'failed' );
	}
	$redirect = get_transient( 'abh_gs_' . $state );
	delete_transient( 'abh_gs_' . $state );
	setcookie(
		'abh_google_state',
		'',
		array(
			'expires'  => time() - 3600,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'domain'   => COOKIE_DOMAIN,
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
	if ( ! is_string( $redirect ) || $redirect === '' ) {
		abh_google_fail( 'failed' );
	}
	$redirect = wp_validate_redirect( $redirect, abh_google_default_redirect() );

	$token = wp_remote_post(
		'https://oauth2.googleapis.com/token',
		array(
			'timeout' => 20,
			'body'    => array(
				'code'          => $code,
				'client_id'     => abh_google_client_id(),
				'client_secret' => abh_google_client_secret(),
				'redirect_uri'  => abh_google_callback_uri(),
				'grant_type'    => 'authorization_code',
			),
		)
	);
	if ( is_wp_error( $token ) || (int) wp_remote_retrieve_response_code( $token ) !== 200 ) {
		abh_google_fail( 'failed' );
	}
	$token_body = json_decode( wp_remote_retrieve_body( $token ), true );
	$access     = is_array( $token_body ) && ! empty( $token_body['access_token'] ) ? (string) $token_body['access_token'] : '';
	if ( $access === '' ) {
		abh_google_fail( 'failed' );
	}

	$info = wp_remote_get(
		'https://openidconnect.googleapis.com/v1/userinfo',
		array(
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $access,
			),
		)
	);
	if ( is_wp_error( $info ) || (int) wp_remote_retrieve_response_code( $info ) !== 200 ) {
		abh_google_fail( 'failed' );
	}
	$profile = json_decode( wp_remote_retrieve_body( $info ), true );
	if ( ! is_array( $profile ) ) {
		abh_google_fail( 'failed' );
	}
	$verified = isset( $profile['email_verified'] ) ? $profile['email_verified'] : false;
	$email    = isset( $profile['email'] ) ? sanitize_email( $profile['email'] ) : '';
	$sub      = isset( $profile['sub'] ) ? sanitize_text_field( $profile['sub'] ) : '';
	if ( $email === '' || $sub === '' || ( $verified !== true && $verified !== 'true' ) ) {
		abh_google_fail( 'unverified' );
	}
	$name = isset( $profile['name'] ) ? sanitize_text_field( $profile['name'] ) : '';

	$created = false;
	$user_id = abh_google_user( $sub, $email, $name, $created );
	if ( is_wp_error( $user_id ) ) {
		abh_google_fail( $user_id->get_error_code() === 'closed' ? 'closed' : 'failed' );
	}
	$user = get_user_by( 'id', (int) $user_id );
	if ( ! $user ) {
		abh_google_fail( 'failed' );
	}
	if ( $created ) {
		$landing  = function_exists( 'abh_signup_landing_url' ) ? abh_signup_landing_url( $redirect ) : $redirect;
		$redirect = function_exists( 'abh_onboarding_url' ) ? abh_onboarding_url( $landing ) : $landing;
	} elseif ( ! function_exists( 'abh_user_can_use_wp_admin' ) || ! abh_user_can_use_wp_admin( $user ) ) {
		$redirect = function_exists( 'abh_signup_landing_url' ) ? abh_signup_landing_url( $redirect ) : $redirect;
	}
	if ( function_exists( 'abh_email_verify_mark' ) ) {
		abh_email_verify_mark( $user->ID );
	}
	wp_clear_auth_cookie();
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true );
	do_action( 'wp_login', $user->user_login, $user );
	wp_safe_redirect( $redirect );
	exit;
}

function abh_google_user( $sub, $email, $name, &$created = null ) {
	$created = false;
	$linked = get_users(
		array(
			'meta_key'   => 'abh_google_sub',
			'meta_value' => $sub,
			'number'     => 1,
			'fields'     => 'ID',
		)
	);
	if ( ! empty( $linked ) ) {
		return (int) $linked[0];
	}
	$existing = email_exists( $email );
	if ( $existing ) {
		update_user_meta( (int) $existing, 'abh_google_sub', $sub );
		return (int) $existing;
	}
	if ( ! get_option( 'users_can_register' ) ) {
		return new WP_Error( 'closed' );
	}
	$base  = sanitize_user( strstr( $email, '@', true ), true );
	$login = $base !== '' ? $base : 'reader';
	$try   = $login;
	$n     = 2;
	while ( username_exists( $try ) ) {
		$try = $login . $n;
		$n++;
		if ( $n > 50 ) {
			$try = $login . wp_generate_password( 4, false, false );
			break;
		}
	}
	$user_id = wp_insert_user(
		array(
			'user_login'   => $try,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 24, true, true ),
			'display_name' => $name !== '' ? $name : $try,
			'role'         => get_option( 'default_role', 'subscriber' ),
		)
	);
	if ( is_wp_error( $user_id ) ) {
		return $user_id;
	}
	update_user_meta( (int) $user_id, 'abh_google_sub', $sub );
	$created = true;
	return (int) $user_id;
}

add_action(
	'admin_menu',
	function () {
		add_options_page(
			'Google Sign-In',
			'Google Sign-In',
			'manage_options',
			'abh-google',
			'abh_google_settings_page'
		);
	}
);

function abh_google_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['abh_google_save'] ) && check_admin_referer( 'abh_google_settings' ) ) {
		$client_id = isset( $_POST['abh_google_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_google_client_id'] ) ) : '';
		update_option( 'abh_google_client_id', $client_id, false );
		if ( isset( $_POST['abh_google_client_secret'] ) && $_POST['abh_google_client_secret'] !== '' ) {
			update_option( 'abh_google_client_secret', sanitize_text_field( wp_unslash( $_POST['abh_google_client_secret'] ) ), false );
		}
		echo '<div class="updated"><p>Saved.</p></div>';
	}
	$secret = abh_google_client_secret();
	echo '<div class="wrap">';
	echo '<h1>Google Sign-In</h1>';
	echo '<p>In Google Cloud, create an OAuth client of type Web application. Add this authorized redirect URI:</p>';
	echo '<p><input type="text" class="large-text code" readonly value="' . esc_attr( abh_google_callback_uri() ) . '" /></p>';
	echo '<p>Google does not accept a <code>.local</code> address. Use the public site address when you create the client. Scopes are email, profile, and openid.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'abh_google_settings' );
	echo '<table class="form-table"><tr><th scope="row"><label for="abh_google_client_id">Client ID</label></th><td>';
	echo '<input id="abh_google_client_id" name="abh_google_client_id" type="text" class="large-text code" value="' . esc_attr( abh_google_client_id() ) . '" /></td></tr>';
	echo '<tr><th scope="row"><label for="abh_google_client_secret">Client Secret</label></th><td>';
	echo '<input id="abh_google_client_secret" name="abh_google_client_secret" type="password" class="large-text code" value="" autocomplete="new-password" placeholder="' . esc_attr( $secret !== '' ? 'Saved. Leave blank to keep it.' : '' ) . '" /></td></tr>';
	echo '</table>';
	echo '<p><button type="submit" class="button button-primary" name="abh_google_save" value="1">Save</button></p>';
	echo '</form></div>';
}
