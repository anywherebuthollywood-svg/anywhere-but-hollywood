<?php
/**
 * Compact how-to-get-this marks. Disc, streams here, and streams abroad are
 * independent, so a film can carry any combination of those three. Buried
 * treasure is the leftover: nothing here, nothing abroad, no disc.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Days a film stays "still in theaters" for buried treasure. The same window
 * physical search uses before an empty disc answer counts as a gap: until then,
 * no streaming and no disc means the theatrical run, not a hunt.
 *
 * @return int
 */
function abh_avail_theatrical_window_days() {
	$days = 90;
	if ( function_exists( 'abh_physical_absence_window_days' ) ) {
		$days = abh_physical_absence_window_days();
	}
	$days = (int) apply_filters( 'abh_avail_theatrical_window_days', $days );
	return $days > 0 ? $days : 90;
}

/**
 * Earliest Y-m-d on the film, from its release date or US theatrical date.
 *
 * @param int $movie_id
 * @return string
 */
function abh_movie_earliest_release_date( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return '';
	}
	$dates = array();
	foreach ( array( 'cf_release_date', 'cf_theatrical_release' ) as $key ) {
		$raw = trim( (string) get_post_meta( $movie_id, $key, true ) );
		if ( $raw === '' || ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $raw ) ) {
			continue;
		}
		$ts = strtotime( substr( $raw, 0, 10 ) . ' UTC' );
		if ( $ts ) {
			$dates[] = $ts;
		}
	}
	if ( ! $dates ) {
		return '';
	}
	return gmdate( 'Y-m-d', min( $dates ) );
}

/**
 * True when the film is still inside (or ahead of) its theatrical window, so
 * the absence of home viewing is not buried treasure.
 *
 * @param int $movie_id
 * @return bool
 */
function abh_movie_is_recent_theatrical( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$window = abh_avail_theatrical_window_days();
	$date   = abh_movie_earliest_release_date( $movie_id );
	if ( $date !== '' ) {
		$age = (int) floor( ( time() - strtotime( $date . ' UTC' ) ) / DAY_IN_SECONDS );
		return $age < $window;
	}
	$year = (int) get_post_meta( $movie_id, 'cf_release_year', true );
	return $year >= (int) gmdate( 'Y' );
}

/**
 * Viewing flags for a film. local / intl / disc may all be true together.
 * hunt is true only when all three are false (and the film is past its
 * theatrical window).
 *
 * @param int    $movie_id
 * @param string $tmdb
 * @param bool   $remote Live TMDB lookup when the offers table is empty (movie page). Grids stay local.
 * @return array{disc:bool,local:bool,intl:bool,hunt:bool}
 */
function abh_avail_state( $movie_id, $tmdb = '', $remote = true ) {
	$state = array(
		'disc'  => false,
		'local' => false,
		'intl'  => false,
		'hunt'  => false,
	);
	$movie_id = (int) $movie_id;
	if ( $movie_id > 0 ) {
		global $wpdb;
		$disc = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d AND post_status = 'publish' LIMIT 1",
				'abh_disc',
				$movie_id
			)
		);
		$state['disc'] = (int) $disc > 0;
	}
	if ( $movie_id > 0 && function_exists( 'abh_tmdb_id_from_movie' ) ) {
		$from_film = (int) abh_tmdb_id_from_movie( $movie_id );
		if ( $from_film > 0 ) {
			$tmdb = (string) $from_film;
		}
	}
	if ( $tmdb === '' && $movie_id > 0 ) {
		$slug = (string) get_post_field( 'post_name', $movie_id );
		if ( preg_match( '/^[0-9]+$/', $slug ) ) {
			$tmdb = $slug;
		}
	}
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb !== '' && function_exists( 'abh_justwatch_view' ) ) {
		$view = abh_justwatch_view( $tmdb, '', '', '', $remote );
		$state['local'] = ! empty( $view['groups'] );
		$state['intl']  = ! empty( $view['intl'] );
		$abroad         = $state['intl'];
	} else {
		$abroad = false;
	}
	if ( ! $state['disc'] && ! $state['local'] && ! $abroad && ! abh_movie_is_recent_theatrical( $movie_id ) ) {
		$state['hunt'] = true;
	}
	return $state;
}

/**
 * @param string $key
 * @return string
 */
function abh_avail_icon_svg( $key ) {
	if ( 'disc' === $key ) {
		return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="2.2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M14.2 6.4a6.6 6.6 0 0 1 3.4 3.2" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>';
	}
	if ( 'mine' === $key ) {
		return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="11.5" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M8.2 11.2l2.4 2.4 5.2-4.6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M8 19.5h8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
	}
	if ( 'local' === $key ) {
		return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="11.5" rx="1.8" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M10.2 8.8l5.2 3.1-5.2 3.1V8.8z" fill="currentColor"/><path d="M8 19.5h8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';
	}
	if ( 'intl' === $key ) {
		return '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.8"/><ellipse cx="12" cy="12" rx="3.4" ry="8.2" fill="none" stroke="currentColor" stroke-width="1.6"/><path d="M4.4 12h15.2M6.2 8.2h11.6M6.2 15.8h11.6" fill="none" stroke="currentColor" stroke-width="1.4"/></svg>';
	}
	return '';
}

/**
 * @param int    $movie_id
 * @param string $tmdb
 * @param bool   $remote
 * @return string
 */
function abh_avail_icons_markup( $movie_id, $tmdb = '', $remote = true, $speak = true ) {
	$state = abh_avail_state( $movie_id, $tmdb, $remote );
	$bits  = array();
	if ( $state['disc'] ) {
		$bits[] = array( 'disc', 'Physical media' );
	}
	if ( $state['local'] ) {
		$bits[] = array( 'local', 'Streams here' );
	}
	if ( $state['intl'] ) {
		$bits[] = array( 'intl', 'Streams abroad' );
	}
	if ( $state['hunt'] ) {
		$bits[] = array( 'hunt', 'Buried treasure' );
	}
	if ( ! $bits ) {
		return '';
	}
	$names = array();
	foreach ( $bits as $bit ) {
		$names[] = $bit[1];
	}
	$html = $speak
		? '<span class="abh-avail-icons" role="img" aria-label="' . esc_attr( implode( ', ', $names ) ) . '">'
		: '<span class="abh-avail-icons" aria-hidden="true">';
	foreach ( $bits as $bit ) {
		$html .= '<span class="abh-avail-icon abh-avail-icon--' . esc_attr( $bit[0] ) . '" aria-hidden="true">';
		$html .= abh_avail_icon_svg( $bit[0] );
		$html .= function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( $bit[1] ) : '<span class="abh-icon-tip" aria-hidden="true">' . esc_html( $bit[1] ) . '</span>';
		$html .= '</span>';
	}
	$html .= '</span>';
	return $html;
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		$shovel = content_url( 'mu-plugins/abh/icons/shovel.png' ) . '?v=7';
		$css    = '.abh-avail-icons{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;margin:.28rem 0 0;line-height:0;}';
		$css   .= '.abh-avail-icon{position:relative;display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;color:#8aa0ae;}';
		$css   .= '.abh-avail-icon svg{display:block;width:16px;height:16px;}';
		$css   .= '.abh-avail-icon:hover,.abh-avail-icon:focus-visible{color:#F4C15A;}';
		$css   .= '.abh-avail-icon--hunt::before{content:"";display:block;width:16px;height:16px;background-color:currentColor;-webkit-mask-image:url(' . esc_url( $shovel ) . ');mask-image:url(' . esc_url( $shovel ) . ');-webkit-mask-size:contain;mask-size:contain;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;}';
		$css   .= '.movie-page-hero .abh-avail-icon--hunt::before{width:18px;height:18px;}';
		$css .= '.abh-taste-avail .abh-avail-icons,.abh-library-tile-meta .abh-avail-icons{margin:0;}';
		$css .= '.movie-page-hero .abh-avail-icons{margin:.4rem 0 0;}';
		$css .= '.movie-page-hero .abh-avail-icon{width:18px;height:18px;color:#e8eff4;}';
		$css .= '.movie-page-hero .abh-avail-icon svg{width:18px;height:18px;}';
		$css .= '.movie-page-hero .abh-avail-icon:hover,.movie-page-hero .abh-avail-icon:focus-visible{color:#F4C15A;}';
		$css .= '.abh-avail-icon .abh-icon-tip{position:absolute;left:50%;top:calc(100% + 8px);transform:translate(-50%,-4px);padding:.3rem .58rem;border-radius:6px;background:#22333e;border:1px solid rgba(244,193,90,.35);color:#eef4f8;font-size:.68rem;font-weight:700;line-height:1.2;white-space:nowrap;box-shadow:0 8px 20px rgba(0,0,0,.5);pointer-events:none;opacity:0;visibility:hidden;z-index:60;}';
		$css .= '.abh-avail-icon:hover .abh-icon-tip,.abh-avail-icon:focus-visible .abh-icon-tip,.abh-avail-icon .abh-icon-tip:hover{opacity:1;visibility:visible;transform:translate(-50%,0);pointer-events:auto;}';
		$css .= '.abh-avail-icon.is-tip-dismissed .abh-icon-tip{opacity:0!important;visibility:hidden!important;}';
		$css .= '@media (prefers-reduced-motion:reduce){.abh-avail-icon .abh-icon-tip{transition:none!important;}}';
		$css .= '.abh-justwatch-title--treasure{display:flex;flex-direction:column;align-items:flex-start;gap:.45rem;margin:0 0 12px;}';
		$css .= '.abh-justwatch-title--treasure .abh-avail-icon{flex:none;width:22px;height:22px;margin:0;color:#F4C15A;}';
		$css .= '.abh-justwatch-title--treasure .abh-avail-icon::before{width:22px;height:22px;}';
		wp_register_style( 'abh-avail-icons', false, array(), '8' );
		wp_enqueue_style( 'abh-avail-icons' );
		wp_add_inline_style( 'abh-avail-icons', $css );
	},
	32
);
