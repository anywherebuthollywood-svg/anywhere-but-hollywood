<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The measurement ID this site prints itself, if there is one.
 *
 * Empty on Live, and that is the decision, not an oversight: Site Kit is
 * connected there and prints the tag (`abh_analytics_sitekit_tag_id()`), and a
 * second tag on the same page would count every visit twice. The field exists
 * for the day Site Kit is disconnected, or for a site that runs without it --
 * fill it then, not alongside it. On Live the homepage's head carries Site
 * Kit's tag and no other: that is what the empty option is worth checking
 * against, not the field itself.
 */
function abh_analytics_id() {
	$id = strtoupper( trim( (string) get_option( 'abh_ga_measurement_id', '' ) ) );
	if ( preg_match( '/^(G|GTM)-[A-Z0-9]+$/', $id ) ) {
		return $id;
	}
	return '';
}

/**
 * The tag Site Kit prints, when it is connected and has one.
 *
 * Read only so the settings page can say what the field below would add: the
 * tag this site runs is Site Kit's, not this one.
 *
 * @return string
 */
function abh_analytics_sitekit_tag_id() {
	$settings = get_option( 'googlesitekit_analytics-4_settings' );
	if ( ! is_array( $settings ) ) {
		return '';
	}
	foreach ( array( 'googleTagID', 'measurementID' ) as $key ) {
		$id = isset( $settings[ $key ] ) ? strtoupper( trim( (string) $settings[ $key ] ) ) : '';
		if ( preg_match( '/^(G|GT|GTM)-[A-Z0-9]+$/', $id ) ) {
			return $id;
		}
	}
	return '';
}

/**
 * Staff with the dashboard. Library members still count as visitors.
 *
 * @return bool
 */
function abh_analytics_is_staff() {
	if ( function_exists( 'abh_user_can_use_wp_admin' ) ) {
		return abh_user_can_use_wp_admin();
	}
	return is_user_logged_in() && current_user_can( 'manage_options' );
}

/**
 * Whether this request is the public site, the only place the tag belongs.
 *
 * A local copy, a staging copy, and a clone whose database still carries the
 * measurement ID are not that site. The host answers the question rather than
 * the environment type, because a local wp-config usually leaves
 * WP_ENVIRONMENT_TYPE unset and wp_get_environment_type() then reports
 * "production" while home_url() still names the copy being served. The host
 * rule is the one the whole site already uses, so this and the landing counter
 * agree on what the public site is.
 *
 * @return bool
 */
function abh_analytics_is_live_site() {
	if ( ! function_exists( 'abh_environment_name' ) ) {
		return false;
	}
	return abh_environment_name() === 'live';
}

function abh_analytics_should_print() {
	if ( is_admin() || is_customize_preview() ) {
		return false;
	}
	if ( abh_analytics_id() === '' ) {
		return false;
	}
	if ( ! abh_analytics_is_live_site() ) {
		return false;
	}
	if ( abh_analytics_is_staff() ) {
		return false;
	}
	return true;
}

add_filter(
	'googlesitekit_analytics_tracking_disabled',
	function ( $disabled = false ) {
		if ( ! abh_analytics_is_live_site() ) {
			return true;
		}
		return (bool) $disabled || abh_analytics_is_staff();
	}
);

/**
 * Site Kit prints its own GA4 and Tag Manager tags, so the rule above has to
 * reach it too: a tag on this site is a tag on every copy of it.
 *
 * Its last guard before printing is the environment type, and that says
 * "production" on a local copy whose wp-config never set WP_ENVIRONMENT_TYPE.
 * Handing it a list no environment can match stops the tag from being
 * registered at all, so nothing is requested from googletagmanager.com here.
 * On the public site the list is passed through untouched.
 */
add_filter(
	'googlesitekit_allowed_tag_environment_types',
	function ( $types ) {
		if ( abh_analytics_is_live_site() ) {
			return $types;
		}
		return array( '' );
	}
);

/**
 * Site Kit also hangs a dns-prefetch hint for googletagmanager.com in the head
 * the moment it loads, whether or not its tags are allowed to run. A copy that
 * is not the public site should point at Google nowhere at all, whatever the
 * relation.
 */
add_filter(
	'wp_resource_hints',
	function ( $hints ) {
		if ( abh_analytics_is_live_site() ) {
			return $hints;
		}
		$kept = array();
		foreach ( (array) $hints as $hint ) {
			$url = is_array( $hint ) && isset( $hint['href'] ) ? (string) $hint['href'] : (string) $hint;
			if ( strpos( $url, 'googletagmanager.com' ) === false && strpos( $url, 'google-analytics.com' ) === false ) {
				$kept[] = $hint;
			}
		}
		return $kept;
	},
	20
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! abh_analytics_should_print() ) {
			return;
		}
		$id = abh_analytics_id();
		if ( strpos( $id, 'GTM-' ) === 0 ) {
			$inline = '(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({\'gtm.start\':new Date().getTime(),event:\'gtm.js\'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!=\'dataLayer\'?\'&l=\'+l:\'\';j.async=true;j.src=\'https://www.googletagmanager.com/gtm.js?id=\'+i+dl;f.parentNode.insertBefore(j,f);})(window,document,\'script\',\'dataLayer\',\'' . esc_js( $id ) . '\');';
			wp_register_script( 'abh-gtm', false, array(), null, false );
			wp_enqueue_script( 'abh-gtm' );
			wp_add_inline_script( 'abh-gtm', $inline );
			return;
		}
		wp_enqueue_script(
			'abh-gtag',
			'https://www.googletagmanager.com/gtag/js?id=' . rawurlencode( $id ),
			array(),
			null,
			false
		);
		wp_script_add_data( 'abh-gtag', 'async', true );
		wp_add_inline_script(
			'abh-gtag',
			'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","' . esc_js( $id ) . '");'
		);
	},
	1
);

add_action(
	'wp_body_open',
	function () {
		if ( ! abh_analytics_should_print() ) {
			return;
		}
		$id = abh_analytics_id();
		if ( strpos( $id, 'GTM-' ) !== 0 ) {
			return;
		}
		echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . esc_attr( $id ) . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n";
	},
	1
);

add_action(
	'admin_menu',
	function () {
		add_options_page(
			'Analytics',
			'Analytics',
			'manage_options',
			'abh-analytics',
			'abh_analytics_settings_page'
		);
	}
);

function abh_analytics_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['abh_analytics_save'] ) && check_admin_referer( 'abh_analytics_settings' ) ) {
		$raw = isset( $_POST['abh_ga_measurement_id'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_ga_measurement_id'] ) ) : '';
		$raw = strtoupper( trim( $raw ) );
		if ( $raw !== '' && ! preg_match( '/^(G|GTM)-[A-Z0-9]+$/', $raw ) ) {
			echo '<div class="error"><p>Use a GA4 ID like <code>G-XXXXXXXX</code> or a GTM ID like <code>GTM-XXXXXXX</code>.</p></div>';
		} else {
			update_option( 'abh_ga_measurement_id', $raw, false );
			echo '<div class="updated"><p>Saved.</p></div>';
		}
		$ips     = isset( $_POST['abh_landing_ignore_ips'] ) ? (string) wp_unslash( $_POST['abh_landing_ignore_ips'] ) : '';
		$kept    = array();
		$dropped = array();
		foreach ( preg_split( '/[\s,]+/', $ips ) as $one ) {
			$one = trim( (string) $one );
			if ( $one === '' ) {
				continue;
			}
			if ( filter_var( $one, FILTER_VALIDATE_IP ) ) {
				$kept[] = $one;
			} else {
				$dropped[] = $one;
			}
		}
		update_option( 'abh_landing_ignore_ips', implode( "\n", array_unique( $kept ) ), false );
		if ( $dropped ) {
			echo '<div class="error"><p>Not an address, so not saved: <code>' . esc_html( implode( ', ', array_unique( $dropped ) ) ) . '</code>.</p></div>';
		}
	}
	$id  = (string) get_option( 'abh_ga_measurement_id', '' );
	$ips = (string) get_option( 'abh_landing_ignore_ips', '' );
	echo '<div class="wrap">';
	echo '<h1>Analytics</h1>';
	echo '<p>Create a GA4 property at <a href="https://analytics.google.com/" target="_blank" rel="noopener noreferrer">analytics.google.com</a>. Admin → Create property → Web stream for <code>https://anywherebuthollywood.com</code>. Paste the Measurement ID here.</p>';
	echo '<p>The tag loads for visitors and signed-in members. It does not load in wp-admin, while staff are signed in, or on any copy of the site that is not the public one: a local or staging install never reports a visit, so its page views stay out of the property.</p>';
	$sitekit = abh_analytics_sitekit_tag_id();
	if ( $sitekit !== '' ) {
		echo '<p>Site Kit is connected and prints its own tag (<code>' . esc_html( $sitekit ) . '</code>) for visitors on the public site. Leave the field below empty while that is true: a second tag would count each visit twice.</p>';
	}
	if ( ! abh_analytics_is_live_site() ) {
		echo '<div class="notice notice-info inline"><p>This is the <strong>' . esc_html( abh_environment_name() ) . '</strong> copy at <code>' . esc_html( abh_site_host() ) . '</code>, so the tag does not load here. The measurement ID below only takes effect when this database is served from <code>' . esc_html( abh_public_host() ) . '</code>.</p></div>';
	}
	echo '<form method="post">';
	wp_nonce_field( 'abh_analytics_settings' );
	echo '<table class="form-table"><tr><th scope="row"><label for="abh_ga_measurement_id">Measurement ID</label></th><td>';
	echo '<input id="abh_ga_measurement_id" name="abh_ga_measurement_id" type="text" class="regular-text code" value="' . esc_attr( $id ) . '" placeholder="G-XXXXXXXX" autocomplete="off" /></td></tr>';
	echo '<tr><th scope="row"><label for="abh_landing_ignore_ips">Ignore these addresses</label></th><td>';
	echo '<textarea id="abh_landing_ignore_ips" name="abh_landing_ignore_ips" rows="4" class="regular-text code" placeholder="203.0.113.7" autocomplete="off">' . esc_textarea( $ips ) . '</textarea>';
	echo '<p class="description">One address per line. Page views from these addresses are not counted by the landing counter on movie pages — useful for your own browser and the office. Nothing else is stored about a visitor, and staff accounts are already excluded.</p></td></tr></table>';
	echo '<p><button type="submit" class="button button-primary" name="abh_analytics_save" value="1">Save</button></p>';
	echo '</form></div>';
}
