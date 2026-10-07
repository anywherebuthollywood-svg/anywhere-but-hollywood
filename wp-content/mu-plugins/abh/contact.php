<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contact form: [abh_contact]
 * Posts via admin-post, emails site admin with Reply-To set to the sender.
 */

function abh_contact_page_url() {
	$page = get_page_by_path( 'contact' );
	if ( $page instanceof WP_Post ) {
		$link = get_permalink( $page );
		if ( $link ) {
			return $link;
		}
	}
	return home_url( '/contact/' );
}

function abh_render_footer_contact() {
	if ( is_page( 'contact' ) ) {
		return;
	}
	$page = get_page_by_path( 'contact' );
	if ( $page instanceof WP_Post && is_page( $page->ID ) ) {
		return;
	}
	echo '<a class="abh-footer-contact" href="' . esc_url( abh_contact_page_url() ) . '">Contact</a>';
}

function abh_contact_recipient() {
	$email = apply_filters( 'abh_contact_recipient', get_option( 'admin_email' ) );
	return is_email( $email ) ? $email : get_option( 'admin_email' );
}

function abh_contact_akismet_spam( $name, $email, $message, $subject ) {
	if ( ! class_exists( 'Akismet' ) || ! method_exists( 'Akismet', 'http_post' ) ) {
		return false;
	}
	$key = Akismet::get_api_key();
	if ( ! $key ) {
		return false;
	}
	$data = array(
		'blog'                 => get_option( 'home' ),
		'blog_lang'            => get_locale(),
		'blog_charset'         => get_option( 'blog_charset' ),
		'user_ip'              => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
		'user_agent'           => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
		'referrer'             => isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '',
		'comment_type'         => 'contact-form',
		'comment_author'       => $name,
		'comment_author_email' => $email,
		'comment_content'      => trim( $subject . "\n\n" . $message ),
		'comment_author_url'   => '',
	);
	$response = Akismet::http_post( Akismet::build_query( $data ), 'comment-check' );
	return is_array( $response ) && isset( $response[1] ) && 'true' === trim( $response[1] );
}

function abh_contact_rate_limited() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	if ( $ip === '' ) {
		return false;
	}
	$key = 'abh_contact_' . md5( $ip );
	if ( get_transient( $key ) ) {
		return true;
	}
	set_transient( $key, 1, 2 * MINUTE_IN_SECONDS );
	return false;
}

add_action(
	'admin_post_nopriv_abh_contact',
	'abh_contact_handle_submit'
);
add_action(
	'admin_post_abh_contact',
	'abh_contact_handle_submit'
);

function abh_contact_handle_submit() {
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = home_url( '/contact/' );
	}
	$redirect = remove_query_arg( array( 'abh_contact', 'abh_contact_err' ), $redirect );

	if ( ! isset( $_POST['abh_contact_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_contact_nonce'] ), 'abh_contact' ) ) {
		wp_safe_redirect( add_query_arg( 'abh_contact_err', 'nonce', $redirect ) );
		exit;
	}
	// Honeypot — bots fill this; humans leave it empty.
	if ( ! empty( $_POST['abh_website'] ) ) {
		wp_safe_redirect( add_query_arg( 'abh_contact', 'sent', $redirect ) );
		exit;
	}
	if ( abh_contact_rate_limited() ) {
		wp_safe_redirect( add_query_arg( 'abh_contact_err', 'rate', $redirect ) );
		exit;
	}

	$name    = isset( $_POST['abh_name'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_name'] ) ) : '';
	$email   = isset( $_POST['abh_email'] ) ? sanitize_email( wp_unslash( $_POST['abh_email'] ) ) : '';
	$subject = isset( $_POST['abh_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_subject'] ) ) : '';
	$message = isset( $_POST['abh_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['abh_message'] ) ) : '';

	if ( $name === '' || $email === '' || ! is_email( $email ) || $message === '' ) {
		wp_safe_redirect( add_query_arg( 'abh_contact_err', 'fields', $redirect ) );
		exit;
	}
	if ( strlen( $message ) > 5000 ) {
		wp_safe_redirect( add_query_arg( 'abh_contact_err', 'fields', $redirect ) );
		exit;
	}
	if ( abh_contact_akismet_spam( $name, $email, $message, $subject ) ) {
		wp_safe_redirect( add_query_arg( 'abh_contact', 'sent', $redirect ) );
		exit;
	}

	$to      = abh_contact_recipient();
	$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$mail_subject = $subject !== ''
		? sprintf( '[%s] %s', $site, $subject )
		: sprintf( '[%s] Contact from %s', $site, $name );
	$body = "Name: {$name}\nEmail: {$email}\n";
	if ( $subject !== '' ) {
		$body .= "Subject: {$subject}\n";
	}
	$body .= "\n{$message}\n";
	$headers = array(
		'Content-Type: text/plain; charset=UTF-8',
		'Reply-To: ' . sprintf( '%s <%s>', $name, $email ),
	);

	$sent = wp_mail( $to, $mail_subject, $body, $headers );
	if ( ! $sent ) {
		wp_safe_redirect( add_query_arg( 'abh_contact_err', 'mail', $redirect ) );
		exit;
	}
	wp_safe_redirect( add_query_arg( 'abh_contact', 'sent', $redirect ) );
	exit;
}

function abh_contact_shortcode() {
	$sent = isset( $_GET['abh_contact'] ) && $_GET['abh_contact'] === 'sent';
	$err  = isset( $_GET['abh_contact_err'] ) ? sanitize_key( wp_unslash( $_GET['abh_contact_err'] ) ) : '';

	$errors = array(
		'nonce'  => 'Something went wrong. Please try again.',
		'fields' => 'Please fill in your name, a valid email, and a message.',
		'rate'   => 'Please wait a moment before sending another message.',
		'mail'   => 'Sorry — the message could not be sent. Please try again in a little while.',
	);

	ob_start();
	echo '<div class="abh-contact">';
	if ( $sent ) {
		echo '<p class="abh-contact-success" role="status">Thanks — your message is on its way. I’ll get back to you soon.</p>';
	} else {
		if ( $err && isset( $errors[ $err ] ) ) {
			echo '<p class="abh-contact-error" role="alert">' . esc_html( $errors[ $err ] ) . '</p>';
		}
		echo '<form class="abh-contact-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" novalidate>';
		echo '<input type="hidden" name="action" value="abh_contact" />';
		wp_nonce_field( 'abh_contact', 'abh_contact_nonce' );
		// Honeypot
		echo '<p class="abh-contact-hp" aria-hidden="true"><label>Website<input type="text" name="abh_website" value="" tabindex="-1" autocomplete="off" /></label></p>';
		echo '<p class="abh-contact-field"><label for="abh_name">Name</label><input type="text" id="abh_name" name="abh_name" required maxlength="120" autocomplete="name" /></p>';
		echo '<p class="abh-contact-field"><label for="abh_email">Email</label><input type="email" id="abh_email" name="abh_email" required maxlength="200" autocomplete="email" /></p>';
		echo '<p class="abh-contact-field"><label for="abh_subject">Subject <span class="abh-contact-optional">(optional)</span></label><input type="text" id="abh_subject" name="abh_subject" maxlength="200" /></p>';
		echo '<p class="abh-contact-field"><label for="abh_message">Message</label><textarea id="abh_message" name="abh_message" rows="7" required maxlength="5000"></textarea></p>';
		echo '<p class="abh-contact-submit"><button type="submit" class="abh-submit button">Send Message</button></p>';
		echo '</form>';
	}
	echo '</div>';
	echo '<style>
.abh-contact{max-width:36rem;margin:0 auto 2rem}
.abh-contact-success{padding:.9rem 1rem;background:#e8f2ea;border:1px solid #b7d4bc;border-radius:8px;color:#1e3d28}
.abh-contact-error{padding:.9rem 1rem;background:#f8eaea;border:1px solid #e0b4b4;border-radius:8px;color:#5c1f1f}
.abh-contact-field{margin:0 0 1rem}
.abh-contact-field label{display:block;margin:0 0 .35rem;font-weight:700;color:#2a4657}
.abh-contact-optional{font-weight:500;color:#5c6f7c;font-size:.9em}
.abh-contact-field input,.abh-contact-field textarea{width:100%;max-width:100%;box-sizing:border-box;padding:.65rem .75rem;border:1px solid #c5d0d6;border-radius:8px;font:inherit;color:#304657;background:#fff}
.abh-contact-field input:focus,.abh-contact-field textarea:focus{outline:2px solid #2a4657;outline-offset:1px;border-color:#2a4657}
html[data-abh-theme="dark"] .abh-contact-field label{color:#eef4f8}
html[data-abh-theme="dark"] .abh-contact-optional{color:#c3d2dc}
html[data-abh-theme="dark"] .abh-contact-field input:focus,html[data-abh-theme="dark"] .abh-contact-field textarea:focus{outline-color:#f4c15a;border-color:#f4c15a}
.abh-contact-hp{position:absolute;left:-9999px;height:0;overflow:hidden}
.abh-contact-submit{margin:1.25rem 0 .75rem}
</style>';
	return ob_get_clean();
}

add_shortcode( 'abh_contact', 'abh_contact_shortcode' );
