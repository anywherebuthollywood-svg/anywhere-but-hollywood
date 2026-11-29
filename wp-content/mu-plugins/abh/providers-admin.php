<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		if ( ! post_type_exists( 'movie' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=movie',
			'Streaming services',
			'Streaming services',
			'manage_options',
			'abh-providers',
			'abh_providers_admin_page'
		);
	}
);

function abh_providers_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You cannot edit streaming services.' ) );
	}
	if ( ! function_exists( 'abh_providers_table_ready' ) ) {
		echo '<div class="wrap"><p>Providers module is missing.</p></div>';
		return;
	}
	$notice = '';
	if ( abh_providers_table_ready() && ! (int) get_option( 'abh_providers_synced_at', 0 ) && function_exists( 'abh_tmdb_api_key' ) && abh_tmdb_api_key() !== '' ) {
		abh_providers_sync_from_tmdb( false );
	}
	if ( isset( $_POST['abh_providers_sync'] ) && check_admin_referer( 'abh_providers_admin' ) ) {
		$count  = abh_providers_sync_from_tmdb( false );
		$notice = '<div class="updated"><p>Synced ' . (int) $count . ' services from TMDB. Signup URLs are ABH-curated, not JustWatch links.</p></div>';
	}
	if ( isset( $_POST['abh_providers_save'] ) && check_admin_referer( 'abh_providers_admin' ) ) {
		abh_providers_admin_save();
		$notice = '<div class="updated"><p>Saved signup URLs.</p></div>';
	}
	$country = isset( $_GET['country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_GET['country'] ) ) ) : '';
	$q       = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$rows    = abh_providers_all( strlen( $country ) === 2 ? $country : '' );
	if ( $q !== '' ) {
		$needle = strtolower( $q );
		$rows   = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $needle ) {
					return strpos( strtolower( (string) $row['provider_name'] ), $needle ) !== false;
				}
			)
		);
	}
	$synced = (int) get_option( 'abh_providers_synced_at', 0 );
	echo '<div class="wrap">';
	echo '<h1>Streaming services</h1>';
	echo $notice;
	echo '<p>Master list from TMDB <code>watch/providers/movie</code> (JustWatch). Signup links are ours — TMDB does not provide them. Keep JustWatch credit on movie availability, not on these URLs.</p>';
	if ( $synced ) {
		echo '<p class="description">Last TMDB sync: ' . esc_html( wp_date( 'Y-m-d H:i', $synced ) ) . '. ' . count( $rows ) . ' shown.</p>';
	} else {
		echo '<p class="description">No sync yet. Run one to fill the catalog.</p>';
	}
	echo '<form method="post" style="margin:0 0 1rem">';
	wp_nonce_field( 'abh_providers_admin' );
	submit_button( 'Sync from TMDB', 'secondary', 'abh_providers_sync', false );
	echo '</form>';
	echo '<form method="get" style="margin:0 0 1rem">';
	echo '<input type="hidden" name="post_type" value="movie" />';
	echo '<input type="hidden" name="page" value="abh-providers" />';
	echo '<label>Country <input type="text" name="country" value="' . esc_attr( $country ) . '" size="4" maxlength="2" placeholder="US" /></label> ';
	echo '<label>Search <input type="search" name="q" value="' . esc_attr( $q ) . '" /></label> ';
	submit_button( 'Filter', 'secondary', '', false );
	echo '</form>';
	echo '<form method="post">';
	wp_nonce_field( 'abh_providers_admin' );
	if ( strlen( $country ) === 2 ) {
		echo '<input type="hidden" name="abh_signup_country" value="' . esc_attr( $country ) . '" />';
	}
	echo '<table class="widefat striped">';
	echo '<thead><tr><th>ID</th><th>Service</th><th>Countries</th><th>Signup URL</th></tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$id        = (int) $row['provider_id'];
		$countries = isset( $row['countries'] ) && is_array( $row['countries'] ) ? $row['countries'] : array();
		$logo      = isset( $row['logo_path'] ) ? (string) $row['logo_path'] : '';
		$img       = '';
		if ( $logo !== '' && function_exists( 'abh_tmdb_image_url' ) ) {
			$img = abh_tmdb_image_url( $logo, 'w92' );
		}
		$url = isset( $row['signup_url'] ) ? (string) $row['signup_url'] : '';
		if ( strlen( $country ) === 2 && function_exists( 'abh_provider_signup_url' ) ) {
			$resolved = abh_provider_signup_url( $id, $country );
			if ( $resolved !== '' ) {
				$url = $resolved;
			}
		}
		echo '<tr>';
		echo '<td>' . $id . '</td>';
		echo '<td>';
		if ( $img !== '' ) {
			echo '<img src="' . esc_url( $img ) . '" alt="" width="28" height="28" style="vertical-align:middle;margin-right:8px;border-radius:4px" />';
		}
		echo esc_html( $row['provider_name'] );
		if ( ! empty( $row['custom'] ) ) {
			echo ' <em>(edited)</em>';
		}
		echo '</td>';
		echo '<td>' . esc_html( implode( ', ', $countries ) ) . '</td>';
		echo '<td><input class="large-text" type="url" name="abh_signup[' . $id . ']" value="' . esc_attr( $url ) . '" placeholder="https://" /></td>';
		echo '</tr>';
	}
	if ( ! $rows ) {
		echo '<tr><td colspan="4">Nothing in the list yet. Sync from TMDB.</td></tr>';
	}
	echo '</tbody></table>';
	if ( $rows ) {
		echo '<p class="description">Saving while a country filter is set writes regional URLs for that country. With no country, it writes the default URL.</p>';
		submit_button( 'Save signup URLs', 'primary', 'abh_providers_save' );
	}
	echo '</form></div>';
}

function abh_providers_admin_save() {
	global $wpdb;
	if ( ! abh_providers_table_ready() ) {
		return;
	}
	$raw     = isset( $_POST['abh_signup'] ) && is_array( $_POST['abh_signup'] ) ? wp_unslash( $_POST['abh_signup'] ) : array();
	$country = isset( $_POST['abh_signup_country'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', wp_unslash( $_POST['abh_signup_country'] ) ) ) : '';
	$p = abh_providers_table();
	$s = abh_provider_signups_table();
	foreach ( $raw as $id => $url ) {
		$id  = (int) $id;
		$url = esc_url_raw( (string) $url );
		if ( $id < 1 ) {
			continue;
		}
		if ( strlen( $country ) === 2 ) {
			if ( $url === '' ) {
				$wpdb->delete( $s, array( 'provider_id' => $id, 'country' => $country ), array( '%d', '%s' ) );
				continue;
			}
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$s} (provider_id, country, url, custom) VALUES (%d, %s, %s, 1)
					ON DUPLICATE KEY UPDATE url = VALUES(url), custom = 1",
					$id,
					$country,
					$url
				)
			);
			continue;
		}
		$wpdb->update(
			$p,
			array(
				'signup_url' => $url,
				'custom'     => 1,
			),
			array( 'provider_id' => $id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
	}
}
