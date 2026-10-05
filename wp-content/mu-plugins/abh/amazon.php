<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_amazon_tracking_id() {
	$id = get_option( "abh_amazon_tracking_id", "" );
	$id = is_string( $id ) ? trim( $id ) : "";
	return preg_match( "/^[A-Za-z0-9][A-Za-z0-9-]{1,48}[0-9]$/", $id ) ? $id : "";
}

function abh_amazon_search_query( $movie_id, $fields ) {
	$fields = function_exists( "abh_disc_sanitize_fields" ) ? abh_disc_sanitize_fields( $fields ) : $fields;
	$upc    = isset( $fields["upc"] ) ? preg_replace( "/[^0-9]/", "", (string) $fields["upc"] ) : "";
	if ( $upc !== "" ) {
		return $upc;
	}
	$title = function_exists( "abh_ebay_quoted_title" ) ? abh_ebay_quoted_title( $movie_id ) : "";
	if ( $title === "" ) {
		return "";
	}
	$parts  = array( $title );
	$format = function_exists( "abh_disc_format_label" ) ? abh_disc_format_label( $fields["format"] ) : "";
	if ( $format !== "" ) {
		$parts[] = $format;
	}
	$label = isset( $fields["label"] ) ? trim( (string) $fields["label"] ) : "";
	if ( $label !== "" ) {
		$parts[] = $label;
	}
	return trim( preg_replace( "/\s+/", " ", implode( " ", $parts ) ) );
}

function abh_amazon_search_url( $query ) {
	$query = trim( (string) $query );
	if ( $query === "" ) {
		return "";
	}
	$args = array(
		"k" => $query,
	);
	$tag = abh_amazon_tracking_id();
	if ( $tag !== "" ) {
		$args["tag"]      = $tag;
		$args["linkCode"] = "ll2";
	}
	return add_query_arg( $args, "https://www.amazon.com/s" );
}

function abh_amazon_edition_url( $movie_id, $fields ) {
	return abh_amazon_search_url( abh_amazon_search_query( $movie_id, $fields ) );
}

function abh_amazon_should_link_edition( $fields ) {
	$format = isset( $fields["format"] ) ? $fields["format"] : "";
	if ( $format === "" ) {
		return false;
	}
	if ( function_exists( "abh_ebay_should_link_edition" ) && abh_ebay_should_link_edition( $fields ) ) {
		return false;
	}
	return true;
}

function abh_amazon_link_html( $movie_id, $fields ) {
	if ( function_exists( "abh_disc_shop_links_enabled" ) && ! abh_disc_shop_links_enabled() ) {
		return "";
	}
	if ( ! abh_amazon_should_link_edition( $fields ) ) {
		return "";
	}
	$url = abh_amazon_edition_url( $movie_id, $fields );
	if ( $url === "" ) {
		return "";
	}
	$rel = abh_amazon_tracking_id() !== "" ? "noopener noreferrer sponsored nofollow" : "noopener noreferrer";
	return '<a class="abh-disc-shop" href="' . esc_url( $url ) . '" target="_blank" rel="' . esc_attr( $rel ) . '">Amazon</a>';
}

function abh_amazon_disclosure_html() {
	if ( function_exists( "abh_disc_shop_links_enabled" ) && ! abh_disc_shop_links_enabled() ) {
		return "";
	}
	if ( abh_amazon_tracking_id() === "" ) {
		return "";
	}
	return '<p class="abh-disc-ebay-note">As an Amazon Associate we earn from qualifying purchases.</p>';
}
