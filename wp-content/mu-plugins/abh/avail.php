<?php
/**
 * Compact how-to-get-this marks: disc, streams here, streams abroad, or buried treasure.
 *
 * Built from editions already on the film and JustWatch rows already stored.
 * Does not refresh offers or search Wikipedia.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param int    $movie_id
 * @param string $tmdb
 * @return array{disc:bool,local:bool,intl:bool,hunt:bool}
 */
function abh_avail_state( $movie_id, $tmdb = '' ) {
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
	$home = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	if ( $tmdb !== '' && function_exists( 'abh_offers_rows' ) && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready() ) {
		foreach ( (array) abh_offers_rows( $tmdb ) as $row ) {
			$code = strtoupper( (string) ( isset( $row['country'] ) ? $row['country'] : '' ) );
			if ( strlen( $code ) !== 2 ) {
				continue;
			}
			if ( $code === $home ) {
				$state['local'] = true;
			} else {
				$state['intl'] = true;
			}
		}
	}
	// The movie page can still list providers from TMDB when the offers table
	// has never been filled for this id. Read that same map so the icons agree.
	$tmdb_known = false;
	if ( $tmdb !== '' && function_exists( 'abh_tmdb_watch_providers' ) ) {
		$home_data = abh_tmdb_watch_providers( $tmdb, $home );
		if ( is_array( $home_data ) ) {
			$tmdb_known = true;
			if ( ! empty( $home_data['groups'] ) ) {
				$state['local'] = true;
			}
		}
	}
	if ( $tmdb !== '' && ! $state['intl'] && function_exists( 'abh_tmdb_watch_providers_body' ) ) {
		$body = abh_tmdb_watch_providers_body( $tmdb );
		if ( is_array( $body ) ) {
			$tmdb_known = true;
			$keys       = function_exists( 'abh_tmdb_watch_offer_labels' ) ? array_keys( abh_tmdb_watch_offer_labels() ) : array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
			foreach ( $body as $code => $row ) {
				$code = strtoupper( (string) $code );
				if ( $code === $home || strlen( $code ) !== 2 || ! is_array( $row ) ) {
					continue;
				}
				foreach ( $keys as $key ) {
					if ( ! empty( $row[ $key ] ) && is_array( $row[ $key ] ) ) {
						$state['intl'] = true;
						break 2;
					}
				}
			}
		}
	}
	$complete = $tmdb_known || ( $tmdb !== '' && function_exists( 'abh_offers_is_stale' ) && ! abh_offers_is_stale( $tmdb ) );
	if ( $complete && ! $state['disc'] && ! $state['local'] && ! $state['intl'] ) {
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
 * @return string
 */
function abh_avail_icons_markup( $movie_id, $tmdb = '' ) {
	$state = abh_avail_state( $movie_id, $tmdb );
	$bits  = array();
	if ( $state['disc'] ) {
		$bits[] = array( 'disc', 'On disc' );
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
	$html = '<span class="abh-avail-icons">';
	foreach ( $bits as $bit ) {
		$html .= '<span class="abh-avail-icon abh-avail-icon--' . esc_attr( $bit[0] ) . '" title="' . esc_attr( $bit[1] ) . '">';
		$html .= abh_avail_icon_svg( $bit[0] );
		$html .= '<span class="abh-icon-tip">' . esc_html( $bit[1] ) . '</span>';
		$html .= '</span>';
	}
	$html .= '</span>';
	return $html;
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		$shovel = content_url( 'mu-plugins/abh/icons/shovel.png' );
		$css    = '.abh-avail-icons{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem;margin:.28rem 0 0;line-height:0;}';
		$css   .= '.abh-avail-icon{position:relative;display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;color:#8aa0ae;}';
		$css   .= '.abh-avail-icon svg{display:block;width:16px;height:16px;}';
		$css   .= '.abh-avail-icon--hunt{color:#F4C15A;}';
		$css   .= '.abh-avail-icon--hunt::before{content:"";display:block;width:16px;height:16px;background-color:currentColor;-webkit-mask-image:url(' . esc_url( $shovel ) . ');mask-image:url(' . esc_url( $shovel ) . ');-webkit-mask-size:contain;mask-size:contain;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;}';
		$css   .= '.movie-page-hero .abh-avail-icon--hunt::before{width:18px;height:18px;}';
		$css .= '.abh-taste-meta .abh-avail-icons,.abh-library-tile-meta .abh-avail-icons{margin:.22rem 0 .05rem;}';
		$css .= '.movie-page-hero .abh-avail-icons{margin:.4rem 0 0;}';
		$css .= '.movie-page-hero .abh-avail-icon{width:18px;height:18px;color:#9fb2bd;}';
		$css .= '.movie-page-hero .abh-avail-icon svg{width:18px;height:18px;}';
		$css .= '.movie-page-hero .abh-avail-icon--hunt{color:#F4C15A;}';
		$css .= '.abh-avail-icon .abh-icon-tip{position:absolute;left:50%;top:calc(100% + 8px);transform:translate(-50%,-4px);padding:.3rem .58rem;border-radius:6px;background:#22333e;border:1px solid rgba(244,193,90,.35);color:#eef4f8;font-size:.68rem;font-weight:700;line-height:1.2;white-space:nowrap;box-shadow:0 8px 20px rgba(0,0,0,.5);pointer-events:none;opacity:0;visibility:hidden;z-index:60;}';
		$css .= '.abh-avail-icon:hover .abh-icon-tip,.abh-avail-icon:focus-visible .abh-icon-tip{opacity:1;visibility:visible;transform:translate(-50%,0);}';
		$css .= '.abh-justwatch-title--treasure{display:flex;flex-direction:column;align-items:flex-start;gap:.45rem;margin:0 0 12px;}';
		$css .= '.abh-justwatch-title--treasure .abh-avail-icon{flex:none;width:22px;height:22px;margin:0;color:#F4C15A;}';
		$css .= '.abh-justwatch-title--treasure .abh-avail-icon::before{width:22px;height:22px;}';
		wp_register_style( 'abh-avail-icons', false, array(), '2' );
		wp_enqueue_style( 'abh-avail-icons' );
		wp_add_inline_style( 'abh-avail-icons', $css );
	},
	32
);
