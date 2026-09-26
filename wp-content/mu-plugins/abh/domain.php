<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_public_host() {
	return "anywherebuthollywood.com";
}

function abh_public_home() {
	return "https://" . abh_public_host();
}

function abh_public_permalink( $post_id ) {
	$url = get_permalink( $post_id );
	if ( ! is_string( $url ) || $url === "" ) {
		return "";
	}
	$path = wp_make_link_relative( $url );
	if ( $path === "" ) {
		return $url;
	}
	return untrailingslashit( abh_public_home() ) . $path;
}

function abh_request_host() {
	$host = isset( $_SERVER["HTTP_HOST"] ) ? (string) $_SERVER["HTTP_HOST"] : "";
	$host = strtolower( preg_replace( "/:\d+$/", "", $host ) );
	return $host;
}

function abh_is_live_kinsta_host( $host = "" ) {
	$host = $host !== "" ? $host : abh_request_host();
	return $host === "anywherebuthollywood.kinsta.cloud";
}

function abh_is_live_public_host( $host = "" ) {
	$host = $host !== "" ? $host : abh_request_host();
	return $host === abh_public_host() || $host === "www." . abh_public_host() || abh_is_live_kinsta_host( $host );
}

function abh_site_host() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! is_string( $host ) || $host === "" ) {
		$host = abh_request_host();
	}
	return strtolower( (string) $host );
}

function abh_is_local_environment( $host = "" ) {
	$host = $host !== "" ? $host : abh_site_host();
	return $host === "localhost" || substr( $host, -6 ) === ".local" || substr( $host, -12 ) === ".localhost";
}

function abh_is_staging_environment( $host = "" ) {
	$host = $host !== "" ? $host : abh_site_host();
	if ( $host === "" || abh_is_live_kinsta_host( $host ) ) {
		return false;
	}
	if ( strpos( $host, "stg-" ) === 0 ) {
		return true;
	}
	if ( strpos( $host, "staging" ) !== false || strpos( $host, "abhstaging" ) !== false ) {
		return true;
	}
	return substr( $host, -12 ) === ".kinsta.cloud";
}

function abh_environment_name() {
	if ( abh_is_local_environment() ) {
		return "local";
	}
	if ( abh_is_staging_environment() ) {
		return "staging";
	}
	if ( abh_is_live_public_host( abh_site_host() ) ) {
		return "live";
	}
	return "other";
}

function abh_force_public_home_option( $value ) {
	if ( defined( "WP_CLI" ) && WP_CLI ) {
		return $value;
	}
	if ( php_sapi_name() === "cli" ) {
		return $value;
	}
	if ( ! abh_is_live_public_host() ) {
		return $value;
	}
	return abh_public_home();
}

function abh_rewrite_live_kinsta_url( $url ) {
	if ( ! is_string( $url ) || $url === "" ) {
		return $url;
	}
	if ( defined( "WP_CLI" ) && WP_CLI ) {
		return $url;
	}
	if ( php_sapi_name() === "cli" ) {
		return $url;
	}
	if ( ! abh_is_live_public_host() ) {
		return $url;
	}
	return str_replace(
		array(
			"https://anywherebuthollywood.kinsta.cloud",
			"http://anywherebuthollywood.kinsta.cloud",
		),
		abh_public_home(),
		$url
	);
}

add_filter( "the_content", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "the_excerpt", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "widget_text", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "style_loader_src", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "script_loader_src", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "wp_get_attachment_url", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "content_url", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "plugins_url", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "rest_url", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "login_url", "abh_rewrite_live_kinsta_url", 99 );
add_filter( "logout_url", "abh_rewrite_live_kinsta_url", 99 );


add_action(
	"muplugins_loaded",
	function () {
		if ( defined( "WP_CLI" ) && WP_CLI ) {
			return;
		}
		if ( php_sapi_name() === "cli" ) {
			return;
		}
		if ( ! abh_is_live_kinsta_host() ) {
			return;
		}
		$uri = isset( $_SERVER["REQUEST_URI"] ) ? (string) $_SERVER["REQUEST_URI"] : "/";
		if ( $uri === "" ) {
			$uri = "/";
		}
		header( "Location: " . abh_public_home() . $uri, true, 301 );
		exit;
	},
	0
);
