<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_PICKS_REJECT_IDS', 'abh_picks_reject_ids' );
define( 'ABH_PICKS_REJECT_LOG', 'abh_picks_reject_log' );
define( 'ABH_PICKS_REJECT_LOG_CAP', 400 );

function abh_picks_reject_can( $user = null ) {
	if ( function_exists( 'abh_user_can_use_wp_admin' ) ) {
		return abh_user_can_use_wp_admin( $user );
	}
	if ( $user instanceof WP_User ) {
		return user_can( $user, 'manage_options' );
	}
	return current_user_can( 'manage_options' );
}

function abh_picks_reject_admin_url() {
	return admin_url( 'edit.php?post_type=movie&page=abh-picks-rejections' );
}

function abh_picks_reject_map() {
	$raw = get_option( ABH_PICKS_REJECT_IDS, array() );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $key => $val ) {
		if ( $val === false || $val === 0 || $val === '0' || $val === '' ) {
			continue;
		}
		if ( is_string( $key ) && strpos( $key, 'tmdb:' ) === 0 ) {
			$tmdb = preg_replace( '/[^0-9]/', '', substr( $key, 5 ) );
			if ( $tmdb !== '' ) {
				$out[ 'tmdb:' . $tmdb ] = true;
			}
			continue;
		}
		$id = (int) $key;
		if ( $id > 0 ) {
			$out[ $id ] = true;
		}
	}
	return $out;
}

function abh_picks_reject_tmdb_key( $tmdb ) {
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	return $tmdb !== '' ? 'tmdb:' . $tmdb : '';
}

function abh_picks_is_rejected_tmdb( $tmdb ) {
	$key = abh_picks_reject_tmdb_key( $tmdb );
	if ( $key === '' ) {
		return false;
	}
	$map = abh_picks_reject_map();
	return isset( $map[ $key ] );
}

function abh_picks_is_rejected( $id ) {
	$id  = (int) $id;
	$map = abh_picks_reject_map();
	if ( $id > 0 && isset( $map[ $id ] ) ) {
		return true;
	}
	if ( $id < 1 || ! function_exists( 'abh_taste_movie_tmdb' ) ) {
		return false;
	}
	return abh_picks_is_rejected_tmdb( abh_taste_movie_tmdb( $id ) );
}

function abh_picks_reject_log() {
	$raw = get_option( ABH_PICKS_REJECT_LOG, array() );
	return is_array( $raw ) ? array_values( $raw ) : array();
}

function abh_picks_reject_write_map( array $map ) {
	update_option( ABH_PICKS_REJECT_IDS, $map, false );
}

function abh_picks_reject_write_log( array $log ) {
	if ( count( $log ) > ABH_PICKS_REJECT_LOG_CAP ) {
		$log = array_slice( $log, 0, ABH_PICKS_REJECT_LOG_CAP );
	}
	update_option( ABH_PICKS_REJECT_LOG, array_values( $log ), false );
}

function abh_picks_reject_flag( $fn, $id ) {
	return function_exists( $fn ) ? ( $fn( $id ) ? 'yes' : 'no' ) : '';
}

function abh_picks_reject_snapshot( $id, $item = array() ) {
	$id    = (int) $id;
	$item  = is_array( $item ) ? $item : array();
	$title = '';
	$year  = '';
	if ( function_exists( 'abh_claude_movie_label_parts' ) && $id > 0 ) {
		$parts = abh_claude_movie_label_parts( $id );
		$title = isset( $parts['title'] ) ? (string) $parts['title'] : '';
		$year  = isset( $parts['year'] ) ? (string) $parts['year'] : '';
	}
	if ( $title === '' && $id > 0 ) {
		$title = wp_strip_all_tags( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) );
	}
	if ( $title === '' && ! empty( $item['title'] ) ) {
		$title = wp_strip_all_tags( (string) $item['title'] );
	}
	if ( $year === '' ) {
		$year = $id > 0 ? (string) get_post_meta( $id, 'cf_release_year', true ) : '';
	}
	if ( $year === '' && ! empty( $item['year'] ) ) {
		$year = (string) $item['year'];
	}
	$tmdb = '';
	if ( ! empty( $item['tmdb'] ) ) {
		$tmdb = (string) $item['tmdb'];
	} elseif ( $id > 0 && function_exists( 'abh_taste_movie_tmdb' ) ) {
		$tmdb = (string) abh_taste_movie_tmdb( $id );
	}
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', $tmdb );
	}
	$url = '';
	if ( ! empty( $item['url'] ) ) {
		$url = (string) $item['url'];
	} elseif ( $id > 0 ) {
		$got = get_permalink( $id );
		$url = is_string( $got ) ? $got : '';
	}
	if ( $url === '' && $tmdb !== '' ) {
		$url = home_url( '/movie/' . rawurlencode( $tmdb ) . '/' );
	}
	$reason = '';
	if ( ! empty( $item['reason'] ) ) {
		$reason = trim( wp_strip_all_tags( (string) $item['reason'] ) );
	} elseif ( ! empty( $item['reasons'] ) && is_array( $item['reasons'] ) ) {
		$reason = trim( wp_strip_all_tags( (string) $item['reasons'][0] ) );
	}
	$user = wp_get_current_user();
	$row  = array(
		'at'         => gmdate( 'c' ),
		'user'       => $user instanceof WP_User ? (string) $user->user_login : '',
		'movie_id'   => $id,
		'tmdb'       => $tmdb,
		'title'      => $title,
		'year'       => $year,
		'url'        => $url,
		'companies'  => $id > 0 ? (string) get_post_meta( $id, 'cf_production_companies', true ) : '',
		'homepage'   => $id > 0 ? (string) get_post_meta( $id, 'cf_homepage', true ) : '',
		'genres'     => $id > 0 ? (string) get_post_meta( $id, 'cf_genres', true ) : '',
		'collection' => $id > 0 ? (string) get_post_meta( $id, 'cf_collection_name', true ) : '',
		'language'   => $id > 0 ? (string) get_post_meta( $id, 'cf_original_language', true ) : '',
		'countries'  => $id > 0 ? (string) get_post_meta( $id, 'cf_production_countries', true ) : '',
		'budget'     => $id > 0 ? (string) get_post_meta( $id, 'cf_budget', true ) : '',
		'revenue'    => $id > 0 ? (string) get_post_meta( $id, 'cf_revenue', true ) : '',
		'votes'      => $id > 0 ? (string) get_post_meta( $id, 'cf_vote_count', true ) : '',
		'reason'     => $reason,
		'indie'      => abh_picks_reject_flag( 'abh_taste_is_american_indie', $id ),
		'studio'     => abh_picks_reject_flag( 'abh_taste_has_major_studio', $id ),
		'hollywood'  => abh_picks_reject_flag( 'abh_taste_is_hollywood_studio', $id ),
		'hit'        => abh_picks_reject_flag( 'abh_taste_is_box_office_hit', $id ),
		'kids'       => abh_picks_reject_flag( 'abh_taste_is_kids_franchise', $id ),
		'franchise'  => abh_picks_reject_flag( 'abh_taste_is_major_franchise', $id ),
		'follow'     => abh_picks_reject_flag( 'abh_taste_is_series_followup', $id ),
		'tv'         => abh_picks_reject_flag( 'abh_taste_is_tv_centered', $id ),
		'event'      => abh_picks_reject_flag( 'abh_taste_is_event_recording', $id ),
		'fits'       => abh_picks_reject_flag( 'abh_taste_fits_site', $id ),
		'restored'   => '',
		'triaged'    => '',
	);
	return $row;
}

function abh_picks_reject_line( array $row ) {
	$title = isset( $row['title'] ) ? trim( (string) $row['title'] ) : '';
	$year  = isset( $row['year'] ) ? trim( (string) $row['year'] ) : '';
	$label = $title;
	if ( $year !== '' ) {
		$label .= ' (' . $year . ')';
	}
	$at = isset( $row['at'] ) ? (string) $row['at'] : '';
	if ( $at !== '' ) {
		$stamp = strtotime( $at );
		$at    = $stamp ? gmdate( 'Y-m-d H:i', $stamp ) . 'Z' : $at;
	}
	$bits = array(
		$at,
		'tmdb=' . ( isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '' ),
		$label,
		'companies=' . ( isset( $row['companies'] ) ? (string) $row['companies'] : '' ),
		'collection=' . ( isset( $row['collection'] ) ? (string) $row['collection'] : '' ),
		'homepage=' . ( isset( $row['homepage'] ) ? (string) $row['homepage'] : '' ),
		'genres=' . ( isset( $row['genres'] ) ? (string) $row['genres'] : '' ),
		'lang=' . ( isset( $row['language'] ) ? (string) $row['language'] : '' ),
		'countries=' . ( isset( $row['countries'] ) ? (string) $row['countries'] : '' ),
		'budget=' . ( isset( $row['budget'] ) ? (string) $row['budget'] : '' ),
		'revenue=' . ( isset( $row['revenue'] ) ? (string) $row['revenue'] : '' ),
		'votes=' . ( isset( $row['votes'] ) ? (string) $row['votes'] : '' ),
		'indie=' . ( isset( $row['indie'] ) ? (string) $row['indie'] : '' ),
		'studio=' . ( isset( $row['studio'] ) ? (string) $row['studio'] : '' ),
		'hollywood=' . ( isset( $row['hollywood'] ) ? (string) $row['hollywood'] : '' ),
		'hit=' . ( isset( $row['hit'] ) ? (string) $row['hit'] : '' ),
		'kids=' . ( isset( $row['kids'] ) ? (string) $row['kids'] : '' ),
		'franchise=' . ( isset( $row['franchise'] ) ? (string) $row['franchise'] : '' ),
		'follow=' . ( isset( $row['follow'] ) ? (string) $row['follow'] : '' ),
		'tv=' . ( isset( $row['tv'] ) ? (string) $row['tv'] : '' ),
		'event=' . ( isset( $row['event'] ) ? (string) $row['event'] : '' ),
		'fits=' . ( isset( $row['fits'] ) ? (string) $row['fits'] : '' ),
		'reason=' . ( isset( $row['reason'] ) ? (string) $row['reason'] : '' ),
		'url=' . ( isset( $row['url'] ) ? (string) $row['url'] : '' ),
	);
	if ( ! empty( $row['restored'] ) ) {
		$bits[] = 'restored=' . (string) $row['restored'];
	}
	$line = implode( '  ', array_filter( $bits, static function ( $bit ) {
		return trim( (string) $bit ) !== '' && ! preg_match( '/^[a-z]+=$/', (string) $bit );
	} ) );
	return trim( preg_replace( '/[ \t]+/', ' ', $line ) );
}

function abh_picks_reject_row_match( array $row, $id = 0, $tmdb = '' ) {
	$id   = (int) $id;
	$tmdb = (string) $tmdb;
	$row_id   = isset( $row['movie_id'] ) ? (int) $row['movie_id'] : 0;
	$row_tmdb = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
	return ( $id > 0 && $row_id === $id ) || ( $tmdb !== '' && $row_tmdb === $tmdb );
}

function abh_picks_reject_copy_text() {
	$lines = array();
	foreach ( abh_picks_reject_log() as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( ! empty( $row['restored'] ) || ! empty( $row['triaged'] ) ) {
			continue;
		}
		$line = abh_picks_reject_line( $row );
		if ( $line !== '' ) {
			$lines[] = $line;
		}
	}
	return implode( "\n", $lines );
}

function abh_picks_reject_movie( $id, $tmdb = '', $item = array() ) {
	$id = (int) $id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	if ( $id < 1 && $tmdb === '' ) {
		return null;
	}
	if ( $id > 0 && $tmdb === '' && function_exists( 'abh_taste_movie_tmdb' ) ) {
		$tmdb = (string) abh_taste_movie_tmdb( $id );
	}
	$row = abh_picks_reject_snapshot( $id, array_merge( is_array( $item ) ? $item : array(), array( 'tmdb' => $tmdb ) ) );
	$map = abh_picks_reject_map();
	if ( $id > 0 ) {
		$map[ $id ] = true;
	}
	$key = abh_picks_reject_tmdb_key( $tmdb );
	if ( $key !== '' ) {
		$map[ $key ] = true;
	}
	abh_picks_reject_write_map( $map );
	$log   = abh_picks_reject_log();
	array_unshift( $log, $row );
	abh_picks_reject_write_log( $log );
	$user_id = get_current_user_id();
	if ( $user_id > 0 && function_exists( 'abh_home_picks_drop_movie' ) ) {
		abh_home_picks_drop_movie( $user_id, $id, $tmdb );
	}
	return $row;
}

function abh_picks_restore_movie( $id = 0, $tmdb = '' ) {
	$id = (int) $id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	if ( $id < 1 && $tmdb === '' ) {
		return false;
	}
	if ( $id > 0 && $tmdb === '' && function_exists( 'abh_taste_movie_tmdb' ) ) {
		$tmdb = (string) abh_taste_movie_tmdb( $id );
	}
	$key = abh_picks_reject_tmdb_key( $tmdb );
	$map = abh_picks_reject_map();
	$had = false;
	if ( $id > 0 && isset( $map[ $id ] ) ) {
		unset( $map[ $id ] );
		$had = true;
	}
	if ( $key !== '' && isset( $map[ $key ] ) ) {
		unset( $map[ $key ] );
		$had = true;
	}
	if ( $had ) {
		abh_picks_reject_write_map( $map );
	}
	$stamp = gmdate( 'c' );
	$log   = abh_picks_reject_log();
	$mark  = false;
	foreach ( $log as $i => $row ) {
		if ( ! is_array( $row ) || ! empty( $row['restored'] ) ) {
			continue;
		}
		if ( abh_picks_reject_row_match( $row, $id, $tmdb ) ) {
			$log[ $i ]['restored'] = $stamp;
			$mark                  = true;
		}
	}
	if ( $mark ) {
		abh_picks_reject_write_log( $log );
	}
	return $had || $mark;
}

function abh_picks_triage_movie( $id = 0, $tmdb = '', $on = true ) {
	$id = (int) $id;
	if ( function_exists( 'abh_normalize_tmdb_id' ) ) {
		$tmdb = (string) abh_normalize_tmdb_id( $tmdb );
	} else {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $tmdb );
	}
	if ( $id < 1 && $tmdb === '' ) {
		return 0;
	}
	if ( $id > 0 && $tmdb === '' && function_exists( 'abh_taste_movie_tmdb' ) ) {
		$tmdb = (string) abh_taste_movie_tmdb( $id );
	}
	$stamp = $on ? gmdate( 'c' ) : '';
	$log   = abh_picks_reject_log();
	$n     = 0;
	foreach ( $log as $i => $row ) {
		if ( ! is_array( $row ) || ! empty( $row['restored'] ) ) {
			continue;
		}
		if ( ! abh_picks_reject_row_match( $row, $id, $tmdb ) ) {
			continue;
		}
		$had = ! empty( $row['triaged'] );
		if ( $on && $had ) {
			continue;
		}
		if ( ! $on && ! $had ) {
			continue;
		}
		$log[ $i ]['triaged'] = $stamp;
		$n++;
	}
	if ( $n ) {
		abh_picks_reject_write_log( $log );
	}
	return $n;
}

function abh_picks_triage_open() {
	$stamp = gmdate( 'c' );
	$log   = abh_picks_reject_log();
	$n     = 0;
	foreach ( $log as $i => $row ) {
		if ( ! is_array( $row ) || ! empty( $row['restored'] ) || ! empty( $row['triaged'] ) ) {
			continue;
		}
		$log[ $i ]['triaged'] = $stamp;
		$n++;
	}
	if ( $n ) {
		abh_picks_reject_write_log( $log );
	}
	return $n;
}

add_action(
	'admin_menu',
	static function () {
		if ( ! post_type_exists( 'movie' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=movie',
			'Picks rejections',
			'Picks rejections',
			'manage_options',
			'abh-picks-rejections',
			'abh_picks_reject_admin_page'
		);
	}
);

add_action(
	'admin_bar_menu',
	static function ( $bar ) {
		if ( ! ( $bar instanceof WP_Admin_Bar ) || ! abh_picks_reject_can() || ! is_admin_bar_showing() ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'abh-picks-rejections',
				'title' => 'Picks rejections',
				'href'  => abh_picks_reject_admin_url(),
			)
		);
	},
	81
);

function abh_picks_reject_admin_page() {
	if ( ! abh_picks_reject_can() ) {
		wp_die( esc_html__( 'You cannot manage Picks rejections.' ) );
	}
	$notice = '';
	if ( isset( $_POST['abh_picks_restore'] ) || isset( $_POST['abh_picks_triage'] ) || isset( $_POST['abh_picks_untriage'] ) || isset( $_POST['abh_picks_triage_open'] ) ) {
		check_admin_referer( 'abh_picks_reject_admin' );
		$movie_id = isset( $_POST['movie_id'] ) ? absint( wp_unslash( $_POST['movie_id'] ) ) : 0;
		$tmdb     = isset( $_POST['tmdb'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_POST['tmdb'] ) ) : '';
		$label    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		if ( $label === '' ) {
			$label = $tmdb !== '' ? 'TMDB ' . $tmdb : 'that film';
		}
		if ( isset( $_POST['abh_picks_triage_open'] ) ) {
			$n      = abh_picks_triage_open();
			$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d film stays out of Picks and is off Copy for Cursor.', '%d films stay out of Picks and are off Copy for Cursor.', $n ), $n ) ) . '</p></div>';
		} elseif ( isset( $_POST['abh_picks_triage'] ) ) {
			$n      = abh_picks_triage_movie( $movie_id, $tmdb, true );
			$notice = $n
				? '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( '%s stays out of Picks and is off Copy for Cursor.', $label ) ) . '</p></div>'
				: '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( '%s was already triaged.', $label ) ) . '</p></div>';
		} elseif ( isset( $_POST['abh_picks_untriage'] ) ) {
			$n      = abh_picks_triage_movie( $movie_id, $tmdb, false );
			$notice = $n
				? '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( '%s is back on Copy for Cursor.', $label ) ) . '</p></div>'
				: '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( '%s was not triaged.', $label ) ) . '</p></div>';
		} else {
			$ok     = abh_picks_restore_movie( $movie_id, $tmdb );
			$notice = $ok
				? '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( '%s can appear in Picks again.', $label ) ) . '</p></div>'
				: '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( '%s was not on the rejection list.', $label ) ) . '</p></div>';
		}
	}
	$log     = abh_picks_reject_log();
	$open    = array();
	$triaged = array();
	$past    = array();
	foreach ( $log as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		if ( ! empty( $row['restored'] ) ) {
			$past[] = $row;
		} elseif ( ! empty( $row['triaged'] ) ) {
			$triaged[] = $row;
		} else {
			$open[] = $row;
		}
	}
	$copy = abh_picks_reject_copy_text();
	echo '<div class="wrap">';
	echo '<h1>Picks rejections</h1>';
	echo '<p>Films yanked from the home carousel with <strong>Not a Pick</strong>. They stay out of Picks for everyone until restored. Copy the untriaged list when you want a batch investigated; <strong>Triaged</strong> drops a film off that paste without putting it back in Picks.</p>';
	echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<h2>Copy for Cursor</h2>';
	if ( $copy === '' ) {
		echo '<p>Nothing waiting to copy. Yank a tape from Picks, or move a triaged film back onto the list.</p>';
	} else {
		$n = count( $open );
		echo '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:1em 0">';
		echo '<button type="button" class="button button-primary" id="abh-picks-reject-copy">Copy ' . esc_html( (string) $n ) . ' film' . ( $n === 1 ? '' : 's' ) . '</button>';
		echo '<form method="post" action="' . esc_url( abh_picks_reject_admin_url() ) . '" style="margin:0">';
		wp_nonce_field( 'abh_picks_reject_admin' );
		echo '<input type="hidden" name="abh_picks_triage_open" value="1" />';
		submit_button( 'Mark copied as triaged', 'secondary', 'triage_open', false );
		echo '</form>';
		echo '</div>';
		echo '<textarea id="abh-picks-reject-text" class="large-text code" rows="10" readonly>' . esc_textarea( $copy ) . '</textarea>';
		echo '<script>document.getElementById("abh-picks-reject-copy").addEventListener("click",function(){var t=document.getElementById("abh-picks-reject-text");t.select();t.setSelectionRange(0,t.value.length);navigator.clipboard.writeText(t.value).then(function(){document.getElementById("abh-picks-reject-copy").textContent="Copied";},function(){document.execCommand("copy");});});</script>';
	}
	abh_picks_reject_admin_table( 'Waiting on Copy for Cursor', $open, 'open' );
	abh_picks_reject_admin_table( 'Triaged', $triaged, 'triaged' );
	abh_picks_reject_admin_table( 'Restored', $past, 'restored' );
	echo '</div>';
}

function abh_picks_reject_admin_action_form( $action, array $row, $label, $button, $type = 'secondary' ) {
	$tmdb  = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
	$mid   = isset( $row['movie_id'] ) ? (int) $row['movie_id'] : 0;
	$title = isset( $row['title'] ) ? (string) $row['title'] : '';
	$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
	$film  = $title;
	if ( $year !== '' ) {
		$film .= ' (' . $year . ')';
	}
	echo '<form method="post" action="' . esc_url( abh_picks_reject_admin_url() ) . '" style="display:inline;margin:0 6px 0 0">';
	wp_nonce_field( 'abh_picks_reject_admin' );
	echo '<input type="hidden" name="' . esc_attr( $action ) . '" value="1" />';
	echo '<input type="hidden" name="movie_id" value="' . esc_attr( (string) $mid ) . '" />';
	echo '<input type="hidden" name="tmdb" value="' . esc_attr( $tmdb ) . '" />';
	echo '<input type="hidden" name="title" value="' . esc_attr( $film ) . '" />';
	submit_button( $button, $type . ' small', $label, false );
	echo '</form>';
}

function abh_picks_reject_admin_table( $heading, array $rows, $kind ) {
	echo '<h2>' . esc_html( $heading ) . '</h2>';
	if ( ! $rows ) {
		$empty = array(
			'open'     => 'None waiting.',
			'triaged'  => 'None triaged yet.',
			'restored' => 'None restored yet.',
		);
		echo '<p>' . esc_html( isset( $empty[ $kind ] ) ? $empty[ $kind ] : 'None.' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped">';
	echo '<thead><tr><th>When</th><th>Film</th><th>TMDB</th><th>Companies</th><th>Flags</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$at    = isset( $row['at'] ) ? (string) $row['at'] : '';
		$stamp = $at !== '' ? strtotime( $at ) : false;
		$when  = $stamp ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $stamp ), 'Y-m-d H:i' ) : $at;
		$title = isset( $row['title'] ) ? (string) $row['title'] : '';
		$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
		$label = $title;
		if ( $year !== '' ) {
			$label .= ' (' . $year . ')';
		}
		if ( $label === '' ) {
			$label = 'Untitled';
		}
		$url  = isset( $row['url'] ) ? (string) $row['url'] : '';
		$tmdb = isset( $row['tmdb'] ) ? (string) $row['tmdb'] : '';
		$film = esc_html( $label );
		if ( $url !== '' ) {
			$film = '<a href="' . esc_url( $url ) . '">' . $film . '</a>';
		}
		$flags = array();
		foreach ( array( 'indie', 'studio', 'hollywood', 'hit', 'kids', 'franchise', 'follow', 'tv', 'event', 'fits' ) as $flag ) {
			if ( ! empty( $row[ $flag ] ) ) {
				$flags[] = $flag . '=' . (string) $row[ $flag ];
			}
		}
		echo '<tr>';
		echo '<td>' . esc_html( $when ) . '</td>';
		echo '<td>' . $film . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td>' . ( $tmdb !== '' ? esc_html( $tmdb ) : '—' ) . '</td>';
		echo '<td>' . esc_html( isset( $row['companies'] ) ? (string) $row['companies'] : '' ) . '</td>';
		echo '<td><code>' . esc_html( implode( ' ', $flags ) ) . '</code></td>';
		echo '<td>';
		if ( $kind === 'open' ) {
			abh_picks_reject_admin_action_form( 'abh_picks_triage', $row, 'triage', 'Triaged' );
			abh_picks_reject_admin_action_form( 'abh_picks_restore', $row, 'restore', 'Restore' );
		} elseif ( $kind === 'triaged' ) {
			abh_picks_reject_admin_action_form( 'abh_picks_untriage', $row, 'untriage', 'Back to copy' );
			abh_picks_reject_admin_action_form( 'abh_picks_restore', $row, 'restore', 'Restore' );
		} else {
			$restored = isset( $row['restored'] ) ? (string) $row['restored'] : '';
			$rstamp   = $restored !== '' ? strtotime( $restored ) : false;
			echo esc_html( $rstamp ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $rstamp ), 'Y-m-d H:i' ) : 'Restored' );
		}
		echo '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';
}

add_action(
	'wp_ajax_abh_picks_reject',
	static function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! abh_picks_reject_can() ) {
			wp_send_json_error( array( 'message' => 'Admins only.' ), 403 );
		}
		$movie_id = isset( $_POST['movie_id'] ) ? absint( wp_unslash( $_POST['movie_id'] ) ) : 0;
		$tmdb     = isset( $_POST['tmdb'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_POST['tmdb'] ) ) : '';
		$reason   = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		$row      = abh_picks_reject_movie(
			$movie_id,
			$tmdb,
			array(
				'tmdb'   => $tmdb,
				'reason' => $reason,
			)
		);
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => 'Missing film.' ), 400 );
		}
		wp_send_json_success(
			array(
				'ok'   => true,
				'line' => abh_picks_reject_line( $row ),
				'url'  => abh_picks_reject_admin_url(),
			)
		);
	}
);
