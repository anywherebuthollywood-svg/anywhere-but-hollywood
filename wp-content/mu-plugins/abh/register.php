<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_entry_cookie_name() {
	return 'abh_entry';
}

function abh_movie_page_url( $url ) {
	$url = wp_validate_redirect( (string) $url, '' );
	if ( $url === '' ) {
		return '';
	}
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( preg_match( '#^/movie/[^/]+/?$#', $path ) ) {
		return $url;
	}
	$id = url_to_postid( $url );
	if ( $id && get_post_type( $id ) === 'movie' ) {
		$link = get_permalink( $id );
		return $link ? $link : $url;
	}
	return '';
}

function abh_entry_movie_url() {
	static $memo = null;
	if ( $memo !== null ) {
		return $memo;
	}
	$memo = '';
	if ( empty( $_COOKIE[ abh_entry_cookie_name() ] ) ) {
		return $memo;
	}
	$raw = wp_unslash( $_COOKIE[ abh_entry_cookie_name() ] );
	if ( $raw === '-' || $raw === '' ) {
		return $memo;
	}
	$memo = abh_movie_page_url( rawurldecode( (string) $raw ) );
	return $memo;
}

function abh_set_entry_cookie( $val ) {
	$name   = abh_entry_cookie_name();
	$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
	if ( ! headers_sent() ) {
		setcookie(
			$name,
			(string) $val,
			array(
				'expires'  => time() + WEEK_IN_SECONDS,
				'path'     => $path,
				'domain'   => $domain,
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}
	$_COOKIE[ $name ] = (string) $val;
}

function abh_clear_entry_cookie() {
	$name   = abh_entry_cookie_name();
	$path   = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
	$domain = defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '';
	if ( ! headers_sent() ) {
		setcookie(
			$name,
			'',
			array(
				'expires'  => time() - YEAR_IN_SECONDS,
				'path'     => $path,
				'domain'   => $domain,
				'secure'   => is_ssl(),
				'httponly' => false,
				'samesite' => 'Lax',
			)
		);
	}
	unset( $_COOKIE[ $name ] );
}

function abh_signup_landing_url( $stored = '' ) {
	$candidates = array( $stored );
	if ( ! empty( $_REQUEST['redirect_to'] ) ) {
		$candidates[] = wp_unslash( $_REQUEST['redirect_to'] );
	}
	foreach ( $candidates as $candidate ) {
		$movie = abh_movie_page_url( $candidate );
		if ( $movie !== '' ) {
			return $movie;
		}
	}
	$movie = abh_entry_movie_url();
	return $movie !== '' ? $movie : home_url( '/' );
}

function abh_register_redirect() {
	return abh_signup_landing_url();
}

function abh_register_page_url() {
	$page = get_permalink( 2112 );
	return $page ? $page : home_url( '/' );
}

add_filter(
	'register_url',
	function () {
		$page = abh_register_page_url();
		if ( ! empty( $_REQUEST['redirect_to'] ) ) {
			$page = add_query_arg( 'redirect_to', wp_unslash( $_REQUEST['redirect_to'] ), $page );
		}
		return $page;
	}
);

/**
 * After a password signup, stay on the register page so the next step is visible.
 * A movie page is often a cached logged-out copy, which looks like nothing happened.
 */
function abh_register_done_url() {
	$args = array( 'abh_joined' => '1' );
	$next = abh_register_redirect();
	if ( $next !== '' && $next !== home_url( '/' ) ) {
		$args['redirect_to'] = $next;
	}
	return add_query_arg( $args, abh_register_page_url() );
}

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || is_user_logged_in() || wp_doing_ajax() || is_feed() ) {
			return;
		}
		$name = abh_entry_cookie_name();
		if ( is_singular( 'movie' ) ) {
			$link = get_permalink();
			if ( is_string( $link ) && $link !== '' ) {
				abh_set_entry_cookie( $link );
			}
			return;
		}
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			abh_set_entry_cookie( '-' );
		}
	},
	0
);

add_action(
	'wp_login',
	function () {
		abh_entry_movie_url();
		abh_clear_entry_cookie();
	},
	1
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		$name = abh_entry_cookie_name();
		echo '<script id="abh-entry-page">(function(){var n=' . wp_json_encode( $name ) . ';var movie=/^\\/movie\\/[^/]+\\/?$/.test(location.pathname);var has=document.cookie.split("; ").some(function(c){return c.indexOf(n+"=")===0;});if(!movie&&has)return;var val=movie?encodeURIComponent(location.origin+location.pathname.replace(/\\/?$/,"/")):"-";document.cookie=n+"="+val+";path=/;max-age=604800;SameSite=Lax"+(location.protocol==="https:"?";Secure":"");})();</script>';
	},
	1
);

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

		$redirect = abh_register_redirect();
		if ( function_exists( 'abh_email_verify_start' ) ) {
			abh_email_verify_start( $user_id, $redirect );
		}
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );
		$user = get_user_by( 'id', $user_id );
		if ( $user ) {
			do_action( 'wp_login', $user->user_login, $user );
		}
		wp_safe_redirect( abh_register_done_url() );
		exit;
	},
	20
);

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || ! is_page( 2112 ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	},
	0
);

add_shortcode(
	'abh_register',
	function () {
		if ( is_user_logged_in() && isset( $_GET['abh_joined'] ) ) {
			$user  = wp_get_current_user();
			$email = ( $user && is_email( $user->user_email ) ) ? $user->user_email : '';
			$next  = abh_register_redirect();
			$home  = home_url( '/' );
			$back  = ( $next !== '' && $next !== $home );
			ob_start();
			echo '<div class="abh-register">';
			echo '<p class="abh-login-title">You\'re in</p>';
			if ( $email !== '' ) {
				echo '<p class="abh-login-copy">We sent a confirmation link to ' . esc_html( $email ) . '. Open it to join the discussion.</p>';
			} else {
				echo '<p class="abh-login-copy">Open the confirmation link we emailed you to join the discussion.</p>';
			}
			$ask = function_exists( 'abh_signup_onboarding_markup' ) ? abh_signup_onboarding_markup() : '';
			if ( $ask !== '' ) {
				echo '<p class="abh-login-copy">Look up a film for this question and it lands in your Library.</p>';
				echo $ask;
			} else {
				echo '<p class="abh-login-copy">Look up a film, save it, and your Library starts filling in.</p>';
				echo '<p class="abh-register-submit">';
				if ( $back ) {
					echo '<a class="abh-submit button" href="' . esc_url( $next ) . '">Back to the film</a>';
				} else {
					echo '<a class="abh-submit button" href="' . esc_url( $home ) . '">Find a film</a>';
				}
				echo '</p>';
			}
			echo '</div>';
			return ob_get_clean();
		}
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
			echo '<p class="abh-login-copy">Confirm the address so you can join the discussion. That also opts you in to mail from this site — Library notices, comment replies, and any lists you join later.</p>';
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
			echo '<p class="abh-register-submit"><button type="submit" class="abh-submit button">Send a new link</button></p>';
			echo '</form>';
			echo '<p class="abh-login-links"><a href="' . esc_url( $signin ) . '">Already confirmed? Sign in</a></p>';
			echo '</div>';
			return ob_get_clean();
		}
		echo '<p class="abh-login-title">Join free</p>';
		echo '<p class="abh-login-copy">Build your personal library with notes, ratings, and viewing dates. We’ll email a confirmation link so you can join the discussion.</p>';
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
		echo '<p class="abh-register-submit"><button type="submit" class="abh-submit button">Create account</button></p>';
		echo '</form>';
		echo '<script>(function(){var form=document.querySelector(".abh-register-form");if(!form)return;form.addEventListener("submit",function(e){var a=form.querySelector("#abh-user-pass");var b=form.querySelector("#abh-user-pass2");if(!a||!b||a.value===b.value)return;e.preventDefault();var list=form.parentNode.querySelector(".abh-register-errors");if(!list){list=document.createElement("ul");list.className="abh-register-errors";form.parentNode.insertBefore(list,form);}list.innerHTML="<li>Passwords do not match.</li>";list.scrollIntoView({block:"nearest"});});})();</script>';
		echo '<p class="abh-login-links"><a href="' . esc_url( $signin ) . '">Already have an account? Sign in</a></p>';
		echo '</div>';
		return ob_get_clean();
	}
);
