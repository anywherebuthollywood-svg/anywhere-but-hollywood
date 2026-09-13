<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

/**
 * Resolve Formidable form/field IDs from keys so recreating a field
 * does not require hunting through SQL. Numeric fallbacks match the
 * current local IDs if Formidable is not loaded yet.
 */
function abh_frm_form_id( $key ) {
	static $cache = array();
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$fallbacks = array(
		"movie-details"      => 6,
		"saved-movies-form"  => 12,
	);
	$id = 0;
	if ( class_exists( "FrmForm" ) && method_exists( "FrmForm", "get_id_by_key" ) ) {
		$id = (int) FrmForm::get_id_by_key( $key );
	}
	if ( ! $id && isset( $fallbacks[ $key ] ) ) {
		$id = $fallbacks[ $key ];
	}
	$cache[ $key ] = $id;
	return $id;
}

function abh_frm_field_id( $key ) {
	static $cache = array();
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$fallbacks = array(
		"tmdb_id" => 53,
		"xyeb92"  => 249,
		"kcpb52"  => 265,
		"n64z"    => 284,
		"zl6lj2"  => 286,
		"3fwyg2"  => 288,
		"v0y1r"   => 291,
		"tzsf2"   => 292,
		"lfov1"   => 313,
		"t0fci"   => 314,
		"je8io"   => 316,
		"vc4fh"   => 350,
	);
	$id = 0;
	if ( class_exists( "FrmField" ) && method_exists( "FrmField", "get_id_by_key" ) ) {
		$id = (int) FrmField::get_id_by_key( $key );
	}
	if ( ! $id && isset( $fallbacks[ $key ] ) ) {
		$id = $fallbacks[ $key ];
	}
	$cache[ $key ] = $id;
	return $id;
}
