<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_register_redirect() {
	$fallback = function_exists( 'abh_member_home_url' ) ? abh_member_home_url() : home_url( '/' );
	$target   = '';
	if ( ! empty( $_REQUEST['redirect_to'] ) ) {
		$target = wp_validate_redirect( wp_unslash( $_REQUEST['redirect_to'] ), '' );
	}
	if ( $target === '' ) {
		return $fallback;
	}
	return $target;
}

function abh_register_errors() {
	$errors = isset( $GLOBALS['abh_register_errors'] ) ? $GLOBALS['abh_register_errors'] : null;
	return $errors instanceof WP_Error ? $errors : new WP_Error();
}

add_action(
	'init',
	function () {
		if ( empty( $_POST['abh_register'] ) ) {
			return;
		}
		if ( is_user_logged_in() ) {
			wp_safe_redirect( abh_register_redirect() );
			exit;
		}
		if ( ! get_option( 'users_can_register' ) ) {
			$GLOBALS['abh_register_errors'] = new WP_Error( 'disabled', 'Registration is currently closed.' );
			return;
		}
		if ( ! isset( $_POST['abh_register_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_register_nonce'] ), 'abh_register' ) ) {
			$GLOBALS['abh_register_errors'] = new WP_Error( 'nonce', 'Please try again.' );
			return;
		}
		if ( ! empty( $_POST['abh_website'] ) ) {
			wp_safe_redirect( abh_register_redirect() );
			exit;
		}

		$login = isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ), true ) : '';
		$email = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$pass  = isset( $_POST['user_pass'] ) ? (string) wp_unslash( $_POST['user_pass'] ) : '';
		$pass2 = isset( $_POST['user_pass2'] ) ? (string) wp_unslash( $_POST['user_pass2'] ) : '';

		$errors = new WP_Error();
		if ( $login === '' || ! validate_username( $login ) ) {
			$errors->add( 'user_login', 'Choose a username using letters and numbers.' );
		} elseif ( username_exists( $login ) ) {
			$errors->add( 'user_login', 'That username is already taken.' );
		}
		if ( $email === '' || ! is_email( $email ) ) {
			$errors->add( 'user_email', 'Enter a valid email address.' );
		} elseif ( email_exists( $email ) ) {
			$errors->add( 'user_email', 'That email is already registered. Try signing in.' );
		}
		if ( strlen( $pass ) < 8 ) {
			$errors->add( 'user_pass', 'Use a password with at least 8 characters.' );
		} elseif ( $pass !== $pass2 ) {
			$errors->add( 'user_pass2', 'Passwords do not match.' );
		}

		if ( $errors->has_errors() ) {
			$GLOBALS['abh_register_errors'] = $errors;
			return;
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => $login,
				'user_email' => $email,
				'user_pass'  => $pass,
				'role'       => get_option( 'default_role', 'subscriber' ),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			$GLOBALS['abh_register_errors'] = $user_id;
			return;
		}

		if ( function_exists( 'abh_email_verify_start' ) ) {
			abh_email_verify_start( $user_id, abh_register_redirect() );
		}
		$sent = function_exists( 'abh_email_verify_register_url' )
			? abh_email_verify_register_url( array( 'abh_verify' => 'sent' ) )
			: add_query_arg( 'abh_verify', 'sent', get_permalink( 2112 ) );
		wp_safe_redirect( $sent );
		exit;
	},
	20
);

add_shortcode(
	'abh_register',
	function () {
		if ( is_user_logged_in() ) {
			return '<p class="abh-register-note">You are already signed in. <a href="' . esc_url( abh_register_redirect() ) . '">Continue</a></p>';
		}
		if ( ! get_option( 'users_can_register' ) ) {
			return '<p class="abh-register-note">Registration is currently closed.</p>';
		}

		$errors    = abh_register_errors();
		$login     = isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ), true ) : '';
		$email     = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';
		$signin    = wp_login_url( abh_register_redirect() );
		$google   = function_exists( 'abh_google_button' ) ? abh_google_button( abh_register_redirect() ) : '';
		$redirect = abh_register_redirect();
		$status   = isset( $_GET['abh_verify'] ) ? sanitize_key( wp_unslash( $_GET['abh_verify'] ) ) : '';

		ob_start();
		echo '<div class="abh-register">';
		if ( $status === 'sent' || $status === 'resent' ) {
			echo '<p class="abh-login-title">Check your email</p>';
			echo '<p class="abh-login-copy">Confirm the address to finish creating your account. That also opts you in to mail from this site — library notices, comment replies, and any lists you join later.</p>';
			if ( $status === 'resent' ) {
				echo '<p class="abh-login-copy">If that address has an unconfirmed account, we sent a new link.</p>';
			}
			echo '<form class="abh-register-form" method="post" action="' . esc_url( get_permalink() ) . '">';
			echo '<p><label for="abh-verify-email">Email</label><input id="abh-verify-email" name="abh_verify_email" type="email" autocomplete="email" required /></p>';
			wp_nonce_field( 'abh_verify_resend', 'abh_verify_resend_nonce' );
			echo '<input type="hidden" name="abh_verify_resend" value="1" />';
			if ( $redirect !== home_url( '/' ) ) {
				echo '<input type="hidden" name="redirect_to" value="' . esc_attr( $redirect ) . '" />';
			}
			echo '<p class="abh-register-submit"><button type="submit" class="frm_submit button">Send a new link</button></p>';
			echo '</form>';
			echo '<p class="abh-login-links"><a href="' . esc_url( $signin ) . '">Already confirmed? Sign in</a></p>';
			echo '</div>';
			return ob_get_clean();
		}
		echo '<p class="abh-login-title">Join free</p>';
		echo '<p class="abh-login-copy">Create a personal library with notes, ratings, and viewing dates. We’ll email a confirmation link.</p>';
		if ( $google !== '' ) {
			echo '<div class="abh-login-social">' . $google . '</div>';
			echo '<p class="abh-login-divider">or</p>';
		}
		if ( $errors->has_errors() ) {
			echo '<ul class="abh-register-errors">';
			foreach ( $errors->get_error_messages() as $message ) {
				echo '<li>' . esc_html( $message ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<form class="abh-register-form" method="post" action="' . esc_url( get_permalink() ) . '">';
		echo '<label class="abh-hp" aria-hidden="true">Leave blank<input type="text" name="abh_website" value="" tabindex="-1" autocomplete="off" /></label>';
		echo '<p><label for="abh-user-login">Username</label><input id="abh-user-login" name="user_login" type="text" autocomplete="username" required value="' . esc_attr( $login ) . '" /></p>';
		echo '<p><label for="abh-user-email">Email</label><input id="abh-user-email" name="user_email" type="email" autocomplete="email" required value="' . esc_attr( $email ) . '" /></p>';
		echo '<p><label for="abh-user-pass">Password</label><input id="abh-user-pass" name="user_pass" type="password" autocomplete="new-password" required minlength="8" /></p>';
		echo '<p><label for="abh-user-pass2">Confirm password</label><input id="abh-user-pass2" name="user_pass2" type="password" autocomplete="new-password" required minlength="8" /></p>';
		echo '<input type="hidden" name="redirect_to" value="' . esc_attr( $redirect ) . '" />';
		wp_nonce_field( 'abh_register', 'abh_register_nonce' );
		echo '<input type="hidden" name="abh_register" value="1" />';
		echo '<p class="abh-register-submit"><button type="submit" class="frm_submit button">Create account</button></p>';
		echo '</form>';
		echo '<p class="abh-login-links"><a href="' . esc_url( $signin ) . '">Already have an account? Sign in</a></p>';
		echo '</div>';
		return ob_get_clean();
	}
);
