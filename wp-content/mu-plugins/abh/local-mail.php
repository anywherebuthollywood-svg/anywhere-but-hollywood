<?php
/**
 * Plugin Name: ABH local mail catcher
 * Description: On the local site, hand wp_mail() back to WordPress core so the FPM container's
 *              mailer (mhsendmail -> devkinsta_mailhog:1025) carries dev mail into Mailhog.
 *              Staging and Live keep FluentSMTP's live connection untouched.
 *
 * Why this exists: FluentSMTP replaces the pluggable wp_mail() with its own sender, and that
 * sender always uses the configured SMTP/Gmail connection. On the local site that meant nothing
 * ever reached Mailhog, so the Playwright suite (tests/support/mail.js) could not observe the
 * contact-form and empty-listing digest mail. Core's wp_mail() is nothing but
 * "if ( ! function_exists( ... ) )" definitions, and must-use plugins load before regular
 * plugins, so loading it here on local makes FluentSMTP step aside and PHP's configured
 * sendmail_path — mhsendmail --smtp-addr=devkinsta_mailhog:1025 — delivers to the catcher.
 */

if ( ! defined( "ABSPATH" ) ) {
	exit;
}

/**
 * Is this the local site?
 *
 * Mirrors abh_is_local_environment() (abh/domain.php) but does not assume it is loaded yet,
 * because this file is required from the plugin bootstrap before every module is in place.
 */
function abh_local_mail_is_local_site() {
	if ( function_exists( "abh_is_local_environment" ) ) {
		return abh_is_local_environment();
	}
	$host = function_exists( "home_url" ) ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : "";
	$host = strtolower( $host );
	return $host === "localhost" || substr( $host, -6 ) === ".local" || substr( $host, -12 ) === ".localhost";
}

if ( abh_local_mail_is_local_site() ) {
	// Define core's wp_mail() before FluentSMTP can replace it, so the local PHP mailer catches
	// dev mail instead of the live SMTP connection. Re-included later by wp-settings.php; every
	// definition there is function_exists-guarded, so the second include is a no-op.
	require_once ABSPATH . WPINC . "/pluggable.php";

	// FluentSMTP sees wp_mail() already defined and warns about a conflict. That warning is
	// wrong here (we did it on purpose, on local), so keep it off the local admin. The call is
	// a harmless no-op if FluentSMTP ever stops registering that callback.
	add_action(
		"plugins_loaded",
		function () {
			remove_action( "init", "fluentMailFuncCouldNotBeLoadedRecheckPluginsLoad" );
		},
		0
	);
}
