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
