<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_MEMBER_STREAM_SVCS_META', 'abh_stream_svcs' );
define( 'ABH_MEMBER_STREAM_SVCS_CAP', 48 );

function abh_member_stream_svc_ids( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_MEMBER_STREAM_SVCS_META, true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$ids = array();
	foreach ( $raw as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	$ids = array_values( $ids );
	if ( count( $ids ) > ABH_MEMBER_STREAM_SVCS_CAP ) {
		$ids = array_slice( $ids, 0, ABH_MEMBER_STREAM_SVCS_CAP );
	}
	return $ids;
}

function abh_member_stream_svc_save( $user_id, $ids ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$known = function_exists( 'abh_providers_known_ids' ) ? abh_providers_known_ids() : array();
	$out   = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 || isset( $out[ $id ] ) ) {
			continue;
		}
		if ( $known && ! isset( $known[ $id ] ) ) {
			continue;
		}
		$out[ $id ] = $id;
		if ( count( $out ) >= ABH_MEMBER_STREAM_SVCS_CAP ) {
			break;
		}
	}
	$saved = array_values( $out );
	update_user_meta( $user_id, ABH_MEMBER_STREAM_SVCS_META, $saved );
	return $saved;
}

function abh_member_services_logo_url( $path ) {
	$path = isset( $path ) ? (string) $path : '';
	if ( $path === '' ) {
		return '';
	}
	if ( function_exists( 'abh_tmdb_image_url' ) ) {
		return abh_tmdb_image_url( $path, 'w92' );
	}
	if ( function_exists( 'abh_offers_logo_url' ) ) {
		return abh_offers_logo_url( $path );
	}
	return '';
}

/**
 * Offer types that count as a saved service showing a film.
 *
 * Subscription, free, and ads, plus rent/buy stores the member picked
 * (Amazon Video, Apple TV, and the like).
 *
 * @return string[]
 */
function abh_member_stream_watch_types() {
	return array( 'flatrate', 'free', 'ads', 'rent', 'buy' );
}

/**
 * Registered services currently showing these films at home.
 *
 * One logo per provider even when the same service lists both ads and
 * subscription. Order follows the member's saved services, capped at four.
 *
 * @param string[] $tmdb_ids
 * @param int      $user_id
 * @return array<string, array<int, array{id:int,name:string,short:string,logo:string}>>
 */
function abh_member_stream_offers_for_tmdbs( $tmdb_ids, $user_id = 0, $args = array() ) {
	global $wpdb;
	$args = is_array( $args ) ? $args : array();
	$keys = array();
	foreach ( (array) $tmdb_ids as $id ) {
		$id = preg_replace( '/[^0-9]/', '', (string) $id );
		if ( $id !== '' && $id !== '0' ) {
			$keys[ $id ] = $id;
		}
	}
	$keys = array_values( $keys );
	$out  = array();
	foreach ( $keys as $id ) {
		$out[ $id ] = array();
	}
	if ( ! $keys ) {
		return $out;
	}
	$order = array();
	$mine  = array();
	foreach ( abh_member_stream_svc_ids( $user_id ) as $pid ) {
		$pid = (int) $pid;
		if ( $pid > 0 && ! isset( $mine[ $pid ] ) ) {
			$mine[ $pid ] = true;
			$order[]      = $pid;
		}
	}
	if ( ! $order || ! function_exists( 'abh_offers_table' ) || ! function_exists( 'abh_offers_table_ready' ) || ! abh_offers_table_ready() ) {
		return $out;
	}
	$country = function_exists( 'abh_visitor_country' ) ? strtoupper( (string) abh_visitor_country() ) : 'US';
	if ( strlen( $country ) !== 2 ) {
		$country = 'US';
	}
	$table    = abh_offers_table();
	$svc_in   = implode( ',', array_map( 'intval', $order ) );
	$tmdb_in  = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
	$types    = array_key_exists( 'types', $args ) ? (array) $args['types'] : abh_member_stream_watch_types();
	$types    = array_values( array_filter( array_map( 'sanitize_key', $types ) ) );
	$types_sql = '';
	if ( $types ) {
		$types_sql = " AND o.offer_type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "')";
	}
	$source_sql = empty( $args['any_source'] ) ? " AND o.source = 'tmdb'" : '';
	$sql      = "SELECT o.tmdb_id, o.provider_id, MAX(o.provider_name) AS name, MAX(o.logo_path) AS logo
		FROM {$table} o
		WHERE o.gone = 0 AND o.country = %s
			{$source_sql}
			{$types_sql}
			AND o.provider_id IN ({$svc_in})
			AND o.tmdb_id IN ({$tmdb_in})
		GROUP BY o.tmdb_id, o.provider_id";
	$query_args = array_merge( array( $country ), $keys );
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $query_args ), ARRAY_A );
	$by   = array();
	$need = array();
	$need_name = array();
	foreach ( (array) $rows as $row ) {
		$tmdb = preg_replace( '/[^0-9]/', '', (string) $row['tmdb_id'] );
		$pid  = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
		$name = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
		if ( $tmdb === '' || $pid < 1 || ! isset( $mine[ $pid ] ) ) {
			continue;
		}
		if ( $name === '' ) {
			$need_name[ $pid ] = $pid;
		}
		$logo = function_exists( 'abh_offers_logo_url' ) ? abh_offers_logo_url( isset( $row['logo'] ) ? $row['logo'] : '' ) : '';
		if ( $logo === '' ) {
			$need[ $pid ] = $pid;
		}
		$short = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
		$by[ $tmdb ][ $pid ] = array(
			'id'    => $pid,
			'name'  => $name,
			'short' => $short !== '' ? $short : $name,
			'logo'  => $logo,
		);
	}
	$lookup = array_values( array_unique( array_merge( array_values( $need ), array_values( $need_name ) ) ) );
	if ( $lookup && function_exists( 'abh_providers_by_ids' ) ) {
		$extra = abh_providers_by_ids( $lookup );
		foreach ( $by as $tmdb => $found ) {
			foreach ( $found as $pid => $row ) {
				$info = isset( $extra[ $pid ] ) ? $extra[ $pid ] : array();
				if ( $row['name'] === '' && ! empty( $info['provider_name'] ) ) {
					$name = trim( (string) $info['provider_name'] );
					$short = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
					$by[ $tmdb ][ $pid ]['name']  = $name;
					$by[ $tmdb ][ $pid ]['short'] = $short !== '' ? $short : $name;
				}
				if ( $row['logo'] !== '' || empty( $info ) ) {
					continue;
				}
				$logo = abh_member_services_logo_url( isset( $info['logo_path'] ) ? $info['logo_path'] : '' );
				if ( $logo !== '' ) {
					$by[ $tmdb ][ $pid ]['logo'] = $logo;
				}
			}
		}
	}
	foreach ( $by as $tmdb => $found ) {
		foreach ( $found as $pid => $row ) {
			if ( $row['name'] === '' ) {
				unset( $by[ $tmdb ][ $pid ] );
			}
		}
	}
	foreach ( $keys as $tmdb ) {
		$found  = isset( $by[ $tmdb ] ) ? $by[ $tmdb ] : array();
		$sorted = array();
		foreach ( $order as $pid ) {
			if ( isset( $found[ $pid ] ) ) {
				$sorted[] = $found[ $pid ];
			}
		}
		$out[ $tmdb ] = array_slice( $sorted, 0, 4 );
	}
	return $out;
}

/**
 * "Netflix", "Netflix and Criterion Channel", "Netflix, Max, and Kanopy".
 *
 * @param string[] $names
 * @return string
 */
function abh_member_stream_list_phrase( $names ) {
	$out = array();
	foreach ( (array) $names as $name ) {
		$name = trim( (string) $name );
		if ( $name !== '' ) {
			$out[] = $name;
		}
	}
	$n = count( $out );
	if ( $n < 1 ) {
		return '';
	}
	if ( $n === 1 ) {
		return $out[0];
	}
	if ( $n === 2 ) {
		return $out[0] . ' and ' . $out[1];
	}
	$last = array_pop( $out );
	return implode( ', ', $out ) . ', and ' . $last;
}

/**
 * TMDB logos for the member's services that currently show a film.
 *
 * @param array<int, array{id?:int,name?:string,short?:string,logo?:string}> $offers
 * @param array{linked?:bool} $args Pass linked=false inside an existing <a>
 *                                  (Next Up tapes): nested anchors are invalid
 *                                  HTML and the browser drops the chips.
 * @return string
 */
function abh_member_stream_logos_markup( $offers, $args = array() ) {
	$args   = is_array( $args ) ? $args : array();
	$linked = ! array_key_exists( 'linked', $args ) || ! empty( $args['linked'] );
	$html   = '';
	foreach ( (array) $offers as $row ) {
		$id    = isset( $row['id'] ) ? (int) $row['id'] : 0;
		$name  = isset( $row['name'] ) ? trim( (string) $row['name'] ) : '';
		$short = isset( $row['short'] ) ? trim( (string) $row['short'] ) : '';
		$logo  = isset( $row['logo'] ) ? (string) $row['logo'] : '';
		if ( $id < 1 || $name === '' ) {
			continue;
		}
		if ( $short === '' ) {
			$short = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
		}
		$label = $short !== '' ? $short : $name;
		$href  = '';
		if ( $linked ) {
			$href = function_exists( 'abh_library_someday_svc_url' ) ? abh_library_someday_svc_url( $id ) : '';
			if ( $href === '' && function_exists( 'abh_provider_signup_url' ) ) {
				$href = abh_provider_signup_url( $id, function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : '' );
			}
		}
		$tip_tpl = isset( $args['tip'] ) ? (string) $args['tip'] : '';
		if ( $tip_tpl === '' ) {
			$tip_tpl = __( 'Someday on %s', 'abh' );
		}
		$tip = sprintf( $tip_tpl, $name );
		$attr  = ' class="abh-shelf-mine-chip" title="' . esc_attr( $tip ) . '" aria-label="' . esc_attr( $tip ) . '" data-svc="' . esc_attr( (string) $id ) . '"';
		if ( $href !== '' ) {
			$html .= '<a' . $attr . ' href="' . esc_url( $href ) . '">';
		} else {
			$html .= '<span' . $attr . '>';
		}
		if ( $logo !== '' ) {
			$html .= '<img class="abh-shelf-mine-logo" src="' . esc_url( $logo ) . '" alt="" width="12" height="12" loading="lazy" />';
		}
		$html .= '<span class="abh-shelf-mine-name">' . esc_html( $label ) . '</span>';
		$html .= $href !== '' ? '</a>' : '</span>';
	}
	if ( $html === '' ) {
		return '';
	}
	return '<span class="abh-shelf-mine">' . $html . '</span>';
}

function abh_member_services_catalog( $country = '', $selected = array() ) {
	$cc = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $country ) );
	if ( strlen( $cc ) !== 2 && function_exists( 'abh_visitor_country' ) ) {
		$cc = abh_visitor_country();
	}
	if ( strlen( $cc ) !== 2 ) {
		$cc = 'US';
	}
	$want = array();
	foreach ( (array) $selected as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$want[ $id ] = $id;
		}
	}
	$rows = function_exists( 'abh_providers_all' ) ? abh_providers_all( $cc ) : array();
	$have = array();
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$id = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
		if ( $id < 1 ) {
			continue;
		}
		$have[ $id ] = true;
		$out[]       = abh_member_services_catalog_row( $row, $cc, isset( $want[ $id ] ) );
	}
	$missing = array();
	foreach ( $want as $id ) {
		if ( ! isset( $have[ $id ] ) ) {
			$missing[] = $id;
		}
	}
	if ( $missing && function_exists( 'abh_providers_by_ids' ) ) {
		$extra = abh_providers_by_ids( $missing );
		foreach ( $extra as $row ) {
			$out[] = abh_member_services_catalog_row( $row, $cc, true );
		}
	}
	usort(
		$out,
		static function ( $a, $b ) {
			if ( ! empty( $a['selected'] ) !== ! empty( $b['selected'] ) ) {
				return ! empty( $a['selected'] ) ? -1 : 1;
			}
			if ( (int) $a['priority'] !== (int) $b['priority'] ) {
				return (int) $a['priority'] - (int) $b['priority'];
			}
			return strcasecmp( (string) $a['name'], (string) $b['name'] );
		}
	);
	return $out;
}

function abh_member_services_catalog_row( $row, $country, $selected ) {
	$name = isset( $row['provider_name'] ) ? (string) $row['provider_name'] : '';
	$id   = isset( $row['provider_id'] ) ? (int) $row['provider_id'] : 0;
	$logo = abh_member_services_logo_url( isset( $row['logo_path'] ) ? $row['logo_path'] : '' );
	$pri  = function_exists( 'abh_providers_priority_for_country' )
		? abh_providers_priority_for_country( $row, $country )
		: 9999;
	return array(
		'id'       => $id,
		'name'     => $name,
		'logo'     => $logo,
		'addon'    => function_exists( 'abh_providers_is_channel_addon' ) && abh_providers_is_channel_addon( $name ),
		'selected' => ! empty( $selected ),
		'priority' => (int) $pri,
	);
}

function abh_member_services_selected_rows( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$ids = abh_member_stream_svc_ids( $user_id );
	if ( ! $ids ) {
		return array();
	}
	$country = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$by      = function_exists( 'abh_providers_by_ids' ) ? abh_providers_by_ids( $ids ) : array();
	$out     = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 || empty( $by[ $id ] ) ) {
			continue;
		}
		$out[] = abh_member_services_catalog_row( $by[ $id ], $country, true );
	}
	return $out;
}

function abh_member_services_chip_html( $row, $hide_addon = false ) {
	$id   = isset( $row['id'] ) ? (int) $row['id'] : 0;
	$name = isset( $row['name'] ) ? (string) $row['name'] : '';
	if ( $id < 1 || $name === '' ) {
		return '';
	}
	$on    = ! empty( $row['selected'] );
	$addon = ! empty( $row['addon'] );
	$hide  = $hide_addon && ( $on || $addon );
	$html  = '<button type="button" class="abh-my-services-chip' . ( $on ? ' is-on' : '' ) . '" data-id="' . esc_attr( (string) $id ) . '" data-name="' . esc_attr( strtolower( $name ) ) . '" data-addon="' . ( $addon ? '1' : '0' ) . '" aria-pressed="' . ( $on ? 'true' : 'false' ) . '"' . ( $hide ? ' hidden' : '' ) . '>';
	if ( ! empty( $row['logo'] ) ) {
		$html .= '<img class="abh-my-services-logo" src="' . esc_url( $row['logo'] ) . '" alt="" width="28" height="28" loading="lazy" />';
	}
	$html .= '<span class="abh-my-services-name">' . esc_html( $name ) . '</span>';
	$html .= '</button>';
	return $html;
}

function abh_member_services_markup( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 ) {
		return '<p class="library-search-empty">Sign in to register the services you have.</p>';
	}
	$country  = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$place    = ( $country !== '' && function_exists( 'abh_offers_country_name' ) ) ? abh_offers_country_name( $country ) : '';
	$selected = abh_member_stream_svc_ids( $user_id );
	$catalog  = abh_member_services_catalog( $country, $selected );
	$mine     = array();
	$grid     = array();
	foreach ( $catalog as $row ) {
		if ( ! empty( $row['selected'] ) ) {
			$mine[] = $row;
		}
		$grid[] = $row;
	}
	$lede = __( 'Tell us which services you have. We will remember these.', 'abh' );
	if ( $place !== '' ) {
		$lede = sprintf(
			/* translators: %s: country name */
			__( 'Tell us which services you have in %s. We will remember these.', 'abh' ),
			$place
		);
	}
	$html  = '<div class="abh-library-wrap abh-my-services-wrap">';
	$html .= '<section class="abh-my-services" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_member_stream_svcs' ) ) . '" data-cap="' . (int) ABH_MEMBER_STREAM_SVCS_CAP . '">';
	$html .= '<header class="abh-my-services-head">';
	$html .= '<h1 class="abh-my-services-title">' . esc_html__( 'Your services', 'abh' ) . '</h1>';
	$html .= '<p class="abh-my-services-lede">' . esc_html( $lede ) . '</p>';
	$html .= '</header>';
	$html .= '<p class="abh-my-services-status" aria-live="polite"></p>';
	$html .= '<label class="abh-my-services-search"><span class="screen-reader-text">' . esc_html__( 'Search services', 'abh' ) . '</span>';
	$html .= '<input type="search" class="abh-my-services-q" placeholder="' . esc_attr__( 'Search services', 'abh' ) . '" autocomplete="off" />';
	$html .= '</label>';
	$html .= '<div class="abh-my-services-mine">';
	$html .= '<p class="abh-my-services-kicker">' . esc_html__( 'Selected', 'abh' ) . '</p>';
	$html .= '<p class="abh-my-services-mine-empty"' . ( $mine ? ' hidden' : '' ) . '>' . esc_html__( 'None yet.', 'abh' ) . '</p>';
	$html .= '<div class="abh-my-services-mine-list">';
	foreach ( $mine as $row ) {
		$html .= abh_member_services_chip_html( $row );
	}
	$html .= '</div></div>';
	$html .= '<div class="abh-my-services-catalog">';
	$html .= '<p class="abh-my-services-kicker">' . esc_html__( 'Available here', 'abh' ) . '</p>';
	if ( ! $grid ) {
		$html .= '<p class="abh-my-services-empty">' . esc_html__( 'No streaming services are listed for your country yet.', 'abh' ) . '</p>';
	} else {
		$html .= '<div class="abh-my-services-grid" role="group" aria-label="' . esc_attr__( 'Streaming services', 'abh' ) . '">';
		foreach ( $grid as $row ) {
			$html .= abh_member_services_chip_html( $row, true );
		}
		$html .= '</div>';
	}
	$html .= '</div></section></div>';
	return $html;
}

add_action(
	'wp_ajax_abh_member_stream_svcs',
	function () {
		check_ajax_referer( 'abh_member_stream_svcs', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$raw = isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : '';
		$parts = is_array( $raw ) ? $raw : preg_split( '/[,\s]+/', (string) $raw );
		$ids   = abh_member_stream_svc_save( get_current_user_id(), $parts );
		wp_send_json_success( array( 'ids' => $ids ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_admin() || ! is_user_logged_in() ) {
			return;
		}
		if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
			return;
		}
		$css  = '.abh-my-services-wrap,.abh-my-services,.abh-my-services-head,.abh-my-services-mine,.abh-my-services-catalog{display:block;float:none;width:100%;max-width:100%;box-sizing:border-box;min-width:0;}';
		$css .= '.abh-my-services{overflow:hidden;margin:0 0 1.4rem;padding:1rem 1.05rem 1.15rem;border:1px solid rgba(244,193,90,.28);border-radius:14px;background:rgba(15,23,30,.45);}';
		$css .= '.abh-my-services-head{margin:0 0 .85rem;}';
		$css .= '.abh-my-services-title{display:block!important;float:none!important;clear:none;width:auto!important;margin:0 0 .3rem;font-size:1.15rem;font-weight:700;color:#eef4f8;line-height:1.3;}';
		$css .= '.abh-my-services-lede{margin:0;font-size:.82rem;line-height:1.45;color:#9fb2bd;}';
		$css .= '.abh-my-services-status{min-height:1.1em;margin:0 0 .55rem;font-size:.72rem;color:#F4C15A;}';
		$css .= '.abh-my-services-search{display:block;margin:0 0 .9rem;}';
		$css .= '.abh-my-services input.abh-my-services-q{width:100%;max-width:100%;box-sizing:border-box;height:44px;margin:0;padding:0 1rem;border:1px solid #3d5563!important;border-radius:999px!important;background:#162129!important;color:#eef4f8!important;font:inherit;font-size:16px;font-weight:500;line-height:42px;box-shadow:none!important;appearance:none;-webkit-appearance:none;}';
		$css .= '.abh-my-services input.abh-my-services-q::placeholder{color:#8aa0ac!important;opacity:1;}';
		$css .= '.abh-my-services input.abh-my-services-q:hover,.abh-my-services input.abh-my-services-q:focus,.abh-my-services input.abh-my-services-q:focus-visible{outline:none!important;border-color:#F4C15A!important;background:#162129!important;color:#eef4f8!important;box-shadow:none!important;}';
		$css .= '.abh-my-services input.abh-my-services-q::-webkit-search-decoration,.abh-my-services input.abh-my-services-q::-webkit-search-cancel-button{-webkit-appearance:none;}';
		$css .= '.abh-my-services input.abh-my-services-q:-webkit-autofill,.abh-my-services input.abh-my-services-q:-webkit-autofill:hover,.abh-my-services input.abh-my-services-q:-webkit-autofill:focus{-webkit-text-fill-color:#eef4f8;caret-color:#eef4f8;box-shadow:0 0 0 1000px #162129 inset!important;-webkit-box-shadow:0 0 0 1000px #162129 inset!important;}';
		$css .= '.abh-my-services-kicker{display:block!important;float:none!important;clear:none;width:auto!important;margin:0 0 .45rem;font-size:.72rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#F4C15A;}';
		$css .= '.abh-my-services-mine{margin:0 0 1rem;padding:0 0 .85rem;border-bottom:1px solid rgba(238,244,248,.1);}';
		$css .= '.abh-my-services-mine-empty{margin:0;font-size:.8rem;color:#9fb2bd;}';
		$css .= '.abh-my-services-mine-list,.abh-my-services-grid{display:flex!important;flex-wrap:wrap!important;align-items:flex-start;gap:.45rem .5rem;float:none!important;width:100%;min-width:0;clear:both;}';
		$css .= '.abh-my-services-empty{margin:0;font-size:.82rem;color:#9fb2bd;}';
		$css .= '.abh-my-services-chip{appearance:none;-webkit-appearance:none;float:none!important;display:inline-flex!important;flex:0 1 auto;align-items:center;gap:.38rem;margin:0;padding:.28rem .55rem .28rem .4rem;border-radius:999px!important;background:rgba(30,48,60,.88)!important;border:1px solid rgba(238,244,248,.12)!important;color:#eef4f8!important;font:inherit;font-size:.78rem;font-weight:600;line-height:1.2;letter-spacing:0;text-transform:none;white-space:nowrap;max-width:100%;box-sizing:border-box;cursor:pointer;}';
		$css .= '.abh-my-services-chip:hover,.abh-my-services-chip:focus{border-color:rgba(244,193,90,.55)!important;outline:none;color:#eef4f8!important;}';
		$css .= '.abh-my-services-chip[aria-pressed="true"],.abh-my-services-chip.is-on{border-color:#F4C15A!important;background:#F4C15A!important;color:#182533!important;}';
		$css .= '.abh-my-services-chip[aria-pressed="true"]:hover,.abh-my-services-chip.is-on:hover,.abh-my-services-chip[aria-pressed="true"]:focus,.abh-my-services-chip.is-on:focus{color:#182533!important;}';
		$css .= '.abh-my-services-chip[hidden]{display:none!important;}';
		$css .= '.abh-my-services .screen-reader-text{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);border:0;}';
		$css .= '.abh-my-services-logo{display:block;width:22px;height:22px;flex:0 0 22px;border-radius:5px;object-fit:cover;background:#0c151c;}';
		$css .= '.abh-stack-streams-lede a.abh-stack-streams-yours{color:#F4C15A;text-decoration:underline;text-underline-offset:2px;margin-left:.35rem;white-space:nowrap;}';
		$css .= '.abh-stack-streams-lede a.abh-stack-streams-yours:hover,.abh-stack-streams-lede a.abh-stack-streams-yours:focus{color:#fff;}';
		wp_register_style( 'abh-member-services', false, array(), '6' );
		wp_enqueue_style( 'abh-member-services' );
		wp_add_inline_style( 'abh-member-services', $css );

		$js = <<<'JS'
(function () {
  function bind() {
    var wrap = document.querySelector(".abh-my-services");
    if (!wrap || wrap.getAttribute("data-bound") === "1") return;
    wrap.setAttribute("data-bound", "1");
    var ajax = wrap.getAttribute("data-ajax") || "";
    var nonce = wrap.getAttribute("data-nonce") || "";
    var cap = parseInt(wrap.getAttribute("data-cap") || "48", 10) || 48;
    var q = wrap.querySelector(".abh-my-services-q");
    var status = wrap.querySelector(".abh-my-services-status");
    var mineEmpty = wrap.querySelector(".abh-my-services-mine-empty");
    var mineList = wrap.querySelector(".abh-my-services-mine-list");
    var grid = wrap.querySelector(".abh-my-services-grid");
    var seq = 0;
    var saveTimer = 0;
    var saveCtrl = null;
    function chips() {
      return grid ? Array.prototype.slice.call(grid.querySelectorAll(".abh-my-services-chip")) : [];
    }
    var picked = {};
    chips().forEach(function (btn) {
      if (btn.getAttribute("aria-pressed") === "true") {
        var id = btn.getAttribute("data-id") || "";
        if (id) picked[id] = true;
      }
    });
    function selectedIds() {
      return Object.keys(picked).map(function (id) {
        return parseInt(id, 10);
      }).filter(function (id) { return id > 0; });
    }
    function paintNavTally() {
      var n = selectedIds().length;
      var text = " (" + n + ")";
      document.querySelectorAll(".abh-loop-nav-services").forEach(function (a) {
        var tally = a.querySelector(".abh-loop-nav-tally");
        if (!tally) {
          tally = document.createElement("span");
          tally.className = "abh-loop-nav-tally";
          a.appendChild(tally);
        }
        tally.textContent = text;
        var long = a.querySelector(".abh-loop-nav-long");
        var label = (long && long.textContent) ? long.textContent.trim() : "Streaming services";
        a.setAttribute("aria-label", label + text);
      });
      document.querySelectorAll('.abh-my-stuff-menu a[data-abh-stuff="services"]').forEach(function (a) {
        var tally = a.querySelector(".abh-my-stuff-tally");
        if (!tally) {
          tally = document.createElement("span");
          tally.className = "abh-my-stuff-tally";
          a.appendChild(document.createTextNode(" "));
          a.appendChild(tally);
        }
        tally.textContent = "(" + n + ")";
      });
    }
    function paintSearch() {
      var needle = q ? q.value.trim().toLowerCase() : "";
      chips().forEach(function (btn) {
        var name = btn.getAttribute("data-name") || "";
        var addon = btn.getAttribute("data-addon") === "1";
        var id = btn.getAttribute("data-id") || "";
        var on = !!picked[id];
        var hit = !needle || name.indexOf(needle) !== -1;
        var show = !on && hit && (needle !== "" || !addon);
        btn.hidden = !show;
      });
    }
    function syncMine() {
      if (!mineList) return;
      mineList.innerHTML = "";
      selectedIds().forEach(function (id) {
        var src = grid ? grid.querySelector('.abh-my-services-chip[data-id="' + id + '"]') : null;
        if (!src) return;
        var clone = src.cloneNode(true);
        clone.hidden = false;
        clone.removeAttribute("hidden");
        clone.setAttribute("aria-pressed", "true");
        clone.classList.add("is-on");
        mineList.appendChild(clone);
      });
      if (mineEmpty) mineEmpty.hidden = selectedIds().length > 0;
    }
    function setPressed(id, on) {
      if (on) picked[id] = true;
      else delete picked[id];
      wrap.querySelectorAll('.abh-my-services-chip[data-id="' + id + '"]').forEach(function (btn) {
        btn.setAttribute("aria-pressed", on ? "true" : "false");
        btn.classList.toggle("is-on", on);
        if (!grid || !grid.contains(btn)) {
          btn.hidden = false;
          btn.removeAttribute("hidden");
        }
      });
    }
    function save() {
      if (!ajax || !nonce) return;
      if (status) status.textContent = "Saving…";
      if (saveTimer) window.clearTimeout(saveTimer);
      saveTimer = window.setTimeout(function () {
        var ids = selectedIds();
        var n = ++seq;
        if (saveCtrl) saveCtrl.abort();
        saveCtrl = typeof AbortController === "function" ? new AbortController() : null;
        var body = new URLSearchParams();
        body.set("action", "abh_member_stream_svcs");
        body.set("nonce", nonce);
        body.set("ids", ids.join(","));
        var opts = {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        };
        if (saveCtrl) opts.signal = saveCtrl.signal;
        fetch(ajax, opts).then(function (res) { return res.json(); }).then(function (data) {
          if (n !== seq) return;
          if (!data || !data.success) {
            if (status) status.textContent = (data && data.data && data.data.message) || "Could not save.";
            return;
          }
          if (status) status.textContent = "Saved.";
        }).catch(function (err) {
          if (n !== seq) return;
          if (err && err.name === "AbortError") return;
          if (status) status.textContent = "Could not save.";
        });
      }, 80);
    }
    wrap.addEventListener("click", function (e) {
      var btn = e.target.closest ? e.target.closest(".abh-my-services-chip") : null;
      if (!btn || !wrap.contains(btn)) return;
      var id = btn.getAttribute("data-id") || "";
      if (!id) return;
      var on = btn.getAttribute("aria-pressed") !== "true";
      if (on && selectedIds().length >= cap) {
        if (status) status.textContent = "You can save up to " + cap + " services.";
        return;
      }
      setPressed(id, on);
      syncMine();
      paintSearch();
      paintNavTally();
      save();
    });
    if (q) {
      q.addEventListener("input", paintSearch);
    }
    paintSearch();
    syncMine();
    paintNavTally();
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bind);
  } else {
    bind();
  }
})();
JS;
		wp_register_script( 'abh-member-services', false, array(), '4', true );
		wp_enqueue_script( 'abh-member-services' );
		wp_add_inline_script( 'abh-member-services', $js );
	},
	24
);
