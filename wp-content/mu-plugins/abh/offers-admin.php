<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_offers_admin_url( $tmdb = '' ) {
	$url = admin_url( 'edit.php?post_type=movie&page=abh-offers' );
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb !== '' ) {
		$url = add_query_arg( 'tmdb', $tmdb, $url );
	}
	return $url;
}

add_action(
	'admin_menu',
	function () {
		if ( ! post_type_exists( 'movie' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=movie',
			'Offers',
			'Offers',
			'manage_options',
			'abh-offers',
			'abh_offers_admin_page'
		);
	}
);

function abh_offers_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You cannot view offers.' ) );
	}
	$tmdb    = isset( $_REQUEST['tmdb'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_REQUEST['tmdb'] ) ) : '';
	$notice  = '';
	$payload = null;
	$refreshed = false;
	if ( isset( $_POST['abh_offers_lookup'] ) ) {
		check_admin_referer( 'abh_offers_lookup' );
		if ( $tmdb === '' ) {
			$notice = '<div class="notice notice-error"><p>Enter a TMDB id.</p></div>';
		} else {
			$ok = function_exists( 'abh_offers_refresh' ) ? abh_offers_refresh( $tmdb, true ) : false;
			$refreshed = (bool) $ok;
			if ( ! $ok ) {
				$notice = '<div class="notice notice-warning"><p>TMDB did not return watch providers. Showing whatever is already stored, if anything.</p></div>';
			} else {
				$notice = '<div class="notice notice-success"><p>Offers refreshed from TMDB watch/providers (JustWatch). Provider names are not deep links — the JustWatch credit below goes to TMDB.</p></div>';
			}
			$payload = abh_offers_payload( $tmdb, false );
		}
	} elseif ( $tmdb !== '' && function_exists( 'abh_offers_payload' ) ) {
		$payload = abh_offers_payload( $tmdb, false );
	}
	$rest = $tmdb !== '' && function_exists( 'rest_url' )
		? rest_url( 'abh/v1/movies/' . $tmdb . '/offers' )
		: '';
	echo '<div class="wrap">';
	echo '<h1>Offers</h1>';
	echo '<p>Home-country vs other territories with listings, from TMDB <code>watch/providers</code>. Same feed as the movie page. Credit JustWatch by linking the TMDB watch URL they return — there are no streamer deep links in this data.</p>';
	echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<form method="post" action="' . esc_url( admin_url( 'edit.php?post_type=movie&page=abh-offers' ) ) . '">';
	wp_nonce_field( 'abh_offers_lookup' );
	echo '<table class="form-table" role="presentation"><tr>';
	echo '<th scope="row"><label for="abh-offers-tmdb">TMDB id</label></th>';
	echo '<td><input name="tmdb" id="abh-offers-tmdb" class="regular-text" type="text" inputmode="numeric" pattern="[0-9]*" value="' . esc_attr( $tmdb ) . '" /></td>';
	echo '</tr></table>';
	submit_button( 'Look up', 'primary', 'abh_offers_lookup' );
	echo '</form>';
	if ( is_array( $payload ) ) {
		abh_offers_admin_render_payload( $payload, $rest, $refreshed );
	}
	echo '</div>';
}

function abh_offers_admin_render_payload( $payload, $rest, $refreshed ) {
	$tmdb = isset( $payload['tmdb'] ) ? (int) $payload['tmdb'] : 0;
	$attr = isset( $payload['attribution'] ) ? (string) $payload['attribution'] : 'JustWatch';
	$url  = isset( $payload['attribution_url'] ) ? (string) $payload['attribution_url'] : '';
	echo '<hr />';
	echo '<p><strong>TMDB ' . esc_html( (string) $tmdb ) . '</strong>';
	if ( $refreshed ) {
		echo ' · refreshed just now';
	}
	if ( $rest !== '' ) {
		echo ' · <a href="' . esc_url( $rest ) . '">REST JSON</a>';
	}
	echo '</p>';
	echo '<p>Source: ';
	if ( $url !== '' ) {
		echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $attr ) . '</a>';
		echo ' <span class="description">(TMDB watch page, required attribution)</span>';
	} else {
		echo esc_html( $attr );
		echo ' <span class="description">(no TMDB watch URL stored yet)</span>';
	}
	echo '</p>';
	$home_code = isset( $payload['country'] ) ? (string) $payload['country'] : 'US';
	$home_name = function_exists( 'abh_offers_country_name' )
		? abh_offers_country_name( $home_code )
		: $home_code;
	$home      = isset( $payload['home'] ) ? $payload['home'] : ( isset( $payload['domestic'] ) ? $payload['domestic'] : null );
	if ( is_array( $home ) && ! empty( $home['name'] ) ) {
		$home_name = (string) $home['name'];
	}
	abh_offers_admin_render_country( 'Home (' . $home_name . ')', $home );
	$intl = isset( $payload['international'] ) && is_array( $payload['international'] ) ? $payload['international'] : array();
	abh_offers_admin_beyond( $payload );
	echo '<h2>Other countries with listings</h2>';
	if ( ! $intl ) {
		echo '<p>No other countries have stored offers for this title.</p>';
		return;
	}
	foreach ( $intl as $block ) {
		$name = isset( $block['name'] ) ? $block['name'] : ( isset( $block['country'] ) ? $block['country'] : '' );
		abh_offers_admin_render_country( $name, $block );
	}
}

function abh_offers_admin_render_country( $heading, $block ) {
	echo '<h2>' . esc_html( $heading ) . '</h2>';
	if ( ! is_array( $block ) || empty( $block['groups'] ) ) {
		echo '<p>None listed.</p>';
		return;
	}
	if ( ! empty( $block['link'] ) ) {
		echo '<p class="description"><a href="' . esc_url( $block['link'] ) . '" target="_blank" rel="noopener noreferrer">TMDB watch page (' . esc_html( $block['country'] ) . ')</a></p>';
	}
	echo '<table class="widefat striped" style="max-width:52rem"><thead><tr><th>Type</th><th>Service</th></tr></thead><tbody>';
	foreach ( $block['groups'] as $group ) {
		$label = isset( $group['label'] ) ? $group['label'] : '';
		$names = array();
		foreach ( isset( $group['providers'] ) ? $group['providers'] : array() as $p ) {
			$names[] = isset( $p['short'] ) ? $p['short'] : ( isset( $p['name'] ) ? $p['name'] : '' );
		}
		echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( implode( ' · ', array_filter( $names ) ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

function abh_offers_admin_beyond( $payload ) {
	$tmdb   = isset( $payload['tmdb'] ) ? (int) $payload['tmdb'] : 0;
	$beyond = isset( $payload['beyond'] ) && is_array( $payload['beyond'] ) ? $payload['beyond'] : array();
	echo '<h2>Beyond JustWatch</h2>';
	echo '<p class="description">Separate from TMDB. A refresh of watch/providers will not change these rows. Add a listing when you know a title is on a catalog JustWatch skips.</p>';
	if ( ! function_exists( 'abh_beyond_providers' ) ) {
		return;
	}
	abh_offers_admin_beyond_health();
	if ( $tmdb < 1 ) {
		return;
	}
	if ( isset( $_POST['abh_beyond_add'] ) ) {
		check_admin_referer( 'abh_beyond_add' );
		$slug    = isset( $_POST['beyond_slug'] ) ? sanitize_key( wp_unslash( $_POST['beyond_slug'] ) ) : '';
		$country = isset( $_POST['beyond_country'] ) ? sanitize_text_field( wp_unslash( $_POST['beyond_country'] ) ) : '';
		$title   = isset( $_POST['beyond_title'] ) ? sanitize_text_field( wp_unslash( $_POST['beyond_title'] ) ) : '';
		$year    = isset( $_POST['beyond_year'] ) ? sanitize_text_field( wp_unslash( $_POST['beyond_year'] ) ) : '';
		$ok      = function_exists( 'abh_beyond_upsert' ) && abh_beyond_upsert( (string) $tmdb, $country, $slug, '', '', $title, $year );
		echo $ok
			? '<div class="notice notice-success inline"><p>Saved a Beyond JustWatch listing.</p></div>'
			: '<div class="notice notice-error inline"><p>Could not save that listing.</p></div>';
		if ( $ok && function_exists( 'abh_beyond_for_payload' ) ) {
			$beyond = abh_beyond_for_payload( (string) $tmdb, isset( $payload['country'] ) ? $payload['country'] : '' );
		}
	}
	$home = ! empty( $beyond['home'] ) ? $beyond['home'] : null;
	$intl = ! empty( $beyond['international'] ) && is_array( $beyond['international'] ) ? $beyond['international'] : array();
	if ( $home ) {
		abh_offers_admin_render_country( 'Beyond · home', $home );
	}
	foreach ( $intl as $block ) {
		$name = isset( $block['name'] ) ? $block['name'] : '';
		abh_offers_admin_render_country( 'Beyond · ' . $name, $block );
	}
	echo '<form method="post">';
	wp_nonce_field( 'abh_beyond_add' );
	echo '<input type="hidden" name="tmdb" value="' . esc_attr( (string) $tmdb ) . '" />';
	echo '<p><label>Service <select name="beyond_slug">';
	foreach ( abh_beyond_providers() as $slug => $row ) {
		echo '<option value="' . esc_attr( $slug ) . '">' . esc_html( $row['name'] ) . '</option>';
	}
	echo '</select></label> ';
	echo '<label>Country <input name="beyond_country" type="text" size="3" maxlength="2" value="US" /></label> ';
	echo '<label>Title <input name="beyond_title" type="text" class="regular-text" /></label> ';
	echo '<label>Year <input name="beyond_year" type="text" size="5" /></label> ';
	submit_button( 'Add Beyond listing', 'secondary', 'abh_beyond_add', false );
	echo '</p></form>';
}

function abh_offers_admin_beyond_health() {
	if ( ! function_exists( 'abh_beyond_providers' ) || ! function_exists( 'abh_beyond_health' ) ) {
		return;
	}
	if ( isset( $_POST['abh_beyond_recheck'] ) ) {
		check_admin_referer( 'abh_beyond_recheck' );
		if ( function_exists( 'abh_beyond_check_all' ) ) {
			abh_beyond_check_all();
			echo '<div class="notice notice-success inline"><p>Re-checked every service link.</p></div>';
		}
	}
	$health = abh_beyond_health();
	$when   = (int) get_option( 'abh_beyond_health_time', 0 );
	echo '<h3>Service link health</h3>';
	echo '<p class="description">A down service is hidden from the recommendation rail until it recovers. Unchecked services are shown. ';
	echo $when > 0
		? 'Last checked ' . esc_html( human_time_diff( $when, time() ) ) . ' ago.'
		: 'Not checked yet.';
	echo '</p>';
	echo '<form method="post" style="margin:0 0 10px">';
	wp_nonce_field( 'abh_beyond_recheck' );
	submit_button( 'Re-check links now', 'secondary', 'abh_beyond_recheck', false );
	echo '</form>';
	echo '<table class="widefat striped" style="max-width:40rem"><thead><tr><th>Service</th><th>Status</th><th>HTTP</th></tr></thead><tbody>';
	foreach ( abh_beyond_providers() as $slug => $row ) {
		$state = isset( $health[ $slug ] ) ? $health[ $slug ] : null;
		if ( ! $state ) {
			$label = '— not checked';
			$code  = '';
		} elseif ( ! empty( $state['ok'] ) ) {
			$label = '<span style="color:#00732e">● reachable</span>';
			$code  = (string) ( isset( $state['code'] ) ? $state['code'] : '' );
		} else {
			$label = '<span style="color:#b32d2e">● down (hidden)</span>';
			$code  = (string) ( isset( $state['code'] ) ? ( $state['code'] ? $state['code'] : 'no response' ) : '' );
		}
		echo '<tr><td>' . esc_html( $row['name'] ) . '</td><td>' . wp_kses_post( $label ) . '</td><td>' . esc_html( $code ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
