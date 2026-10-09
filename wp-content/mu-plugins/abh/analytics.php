<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_analytics_id() {
	$id = strtoupper( trim( (string) get_option( 'abh_ga_measurement_id', '' ) ) );
	if ( preg_match( '/^(G|GTM)-[A-Z0-9]+$/', $id ) ) {
		return $id;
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

function abh_analytics_should_print() {
	if ( is_admin() || is_customize_preview() ) {
		return false;
	}
	if ( abh_analytics_id() === '' ) {
		return false;
	}
	$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	if ( $host !== '' && preg_match( '/\.local$/', $host ) ) {
		return false;
	}
	if ( abh_analytics_is_staff() ) {
		return false;
	}
	return true;
}

add_filter(
	'googlesitekit_analytics_tracking_disabled',
	function () {
		return abh_analytics_is_staff();
	}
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
	echo '<p>The tag loads for visitors and signed-in members. It does not load in wp-admin, on <code>.local</code>, or while staff are signed in.</p>';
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
