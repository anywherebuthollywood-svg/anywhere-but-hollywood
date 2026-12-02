<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email confirmation for password signups.
 *
 * Existing accounts and Google sign-in are treated as confirmed.
 * Unverified users can sign in and use the library; comments wait on the link.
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

/**
 * Issue and store a fresh confirmation key, returning the raw value.
 *
 * Only the hash of the key is kept, so a link cannot be rebuilt from user meta
 * afterwards. The Playwright suite calls this to redeem a real confirmation
 * link without waiting on the local mail catcher, which delivers in batches.
 */
function abh_email_verify_issue( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return '';
	}
	$key = wp_generate_password( 32, false, false );
	update_user_meta( $user_id, 'abh_email_verified', '0' );
	update_user_meta( $user_id, 'abh_email_verify_key', wp_hash( $key ) );
	update_user_meta( $user_id, 'abh_email_verify_expires', time() + abh_email_verify_lifetime() );
	return $key;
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

	$key = abh_email_verify_issue( $user->ID );

	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$link = abh_email_verify_link( $user->ID, $key );
	$subject = "You're in. Let's find some films.";
	$picks   = function_exists( 'abh_taste_page_url' ) ? abh_taste_page_url() : home_url( '/picks/' );
	$cult    = home_url( '/movies/cult/' );
	$recs    = array();
	if ( function_exists( 'abh_guest_preview_movies' ) ) {
		$recs = abh_guest_preview_movies( 2 );
	}
	$rec_text = '';
	$rec_html = '';
	foreach ( $recs as $film ) {
		$title = get_the_title( $film );
		$href  = get_permalink( $film );
		$img   = function_exists( 'abh_guest_preview_poster_url' ) ? abh_guest_preview_poster_url( (int) $film->ID ) : '';
		$rec_text .= sprintf( "- %s\n  %s\n", $title, $href );
		$rec_html .= '<td style="padding:0 12px 12px 0;vertical-align:top;width:140px">';
		$rec_html .= '<a href="' . esc_url( $href ) . '" style="color:#C98C28;text-decoration:none;font-family:Georgia,serif">';
		if ( $img !== '' ) {
			$rec_html .= '<img src="' . esc_url( $img ) . '" alt="" width="120" height="180" style="display:block;width:120px;height:180px;object-fit:cover;border-radius:6px;margin:0 0 8px" />';
		}
		$rec_html .= esc_html( $title ) . '</a></td>';
	}
	$body = sprintf(
		"Thanks for joining %s.\n\nConfirm this address so you can comment:\n%s\n\nThen go find a film. Your picks start here:\n%s\n\nOr start with Cult:\n%s\n\n%sThis link expires in 48 hours. If you did not create an account, ignore this email.\n",
		$site,
		$link,
		$picks,
		$cult,
		$rec_text !== '' ? "A couple to start with:\n" . $rec_text . "\n" : ''
	);
	$html  = '<div style="font-family:Georgia,serif;font-size:16px;line-height:1.5;color:#1a2a35">';
	$html .= '<p>Thanks for joining ' . esc_html( $site ) . '.</p>';
	$html .= '<p><a href="' . esc_url( $link ) . '" style="color:#C98C28">Confirm this address</a> so you can comment.</p>';
	if ( $rec_html !== '' ) {
		$html .= '<p>A couple to start with:</p><table role="presentation" cellpadding="0" cellspacing="0"><tr>' . $rec_html . '</tr></table>';
	}
	$html .= '<p>Your picks start here: <a href="' . esc_url( $picks ) . '" style="color:#C98C28">open your library</a></p>';
	$html .= '<p>Or start with <a href="' . esc_url( $cult ) . '" style="color:#C98C28">Cult</a>.</p>';
	$html .= '<p style="color:#5c6f7c;font-size:13px">This link expires in 48 hours. If you did not create an account, ignore this email.</p>';
	$html .= '</div>';
	$html_set = static function () {
		return 'text/html';
	};
	add_filter( 'wp_mail_content_type', $html_set );
	$sent = wp_mail( $user->user_email, $subject, $html );
	remove_filter( 'wp_mail_content_type', $html_set );
	if ( ! $sent ) {
		$sent = wp_mail( $user->user_email, $subject, $body );
	}
	if ( $sent ) {
		set_transient( $lock, 1, 90 );
	}
	return $sent;
}

add_action(
	'deleted_user',
	function ( $user_id ) {
		delete_transient( 'abh_verify_send_' . (int) $user_id );
	}
);

function abh_email_verify_start( $user_id, $redirect = '' ) {
	$user_id = (int) $user_id;
	if ( $redirect !== '' ) {
		update_user_meta( $user_id, 'abh_email_verify_redirect', esc_url_raw( $redirect ) );
	}
	return abh_email_verify_send( $user_id );
}

/**
 * Where a confirmed reader lands, tagged as email traffic.
 *
 * The confirmation link itself has to point at wp-login.php to carry the key,
 * so the movie page is reached by a redirect. The tag is applied here, at the
 * end of that chain, because this is the page the landing counter can see.
 *
 * @param int $user_id User ID.
 * @return string
 */
function abh_email_verify_landing_url( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return home_url( '/' );
	}
	$stored = (string) get_user_meta( $user->ID, 'abh_email_verify_redirect', true );
	delete_user_meta( $user->ID, 'abh_email_verify_redirect' );
	$target = function_exists( 'abh_signup_landing_url' ) ? abh_signup_landing_url( $stored ) : home_url( '/' );
	if ( function_exists( 'abh_email_click_url' ) ) {
		$target = abh_email_click_url( $target, 'confirm' );
	}
	return $target;
}

function abh_email_verify_finish( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return home_url( '/' );
	}
	$target = abh_email_verify_landing_url( $user->ID );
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
		if ( is_user_logged_in() ) {
			$back = wp_get_referer();
			$back = $back ? wp_validate_redirect( $back, home_url( '/' ) ) : home_url( '/' );
			wp_safe_redirect( add_query_arg( 'abh_verify', 'resent', $back ) );
			exit;
		}
		wp_safe_redirect( $redirect );
		exit;
	},
	5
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
