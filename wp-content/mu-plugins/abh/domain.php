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

function abh_public_url( $url ) {
	$url = is_string( $url ) ? trim( $url ) : '';
	if ( $url === '' ) {
		return '';
	}
	if ( strpos( $url, '//' ) === 0 ) {
		$url = 'https:' . $url;
	}
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', (string) $host );
	if ( $host === '' ) {
		$path = '/' . ltrim( $url, '/' );
		return untrailingslashit( abh_public_home() ) . $path;
	}
	if ( $host === abh_public_host() || $host === 'image.tmdb.org' ) {
		return $url;
	}
	$site = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$site = preg_replace( '/^www\./', '', (string) $site );
	$ours = ( $site !== '' && $host === $site )
		|| substr( $host, -13 ) === '.kinsta.cloud'
		|| substr( $host, -6 ) === '.local';
	if ( ! $ours ) {
		return $url;
	}
	$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
	$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
	$out   = untrailingslashit( abh_public_home() ) . $path;
	if ( $query !== '' ) {
		$out .= '?' . $query;
	}
	return $out;
}

function abh_public_permalink( $post_id ) {
	$url = get_permalink( $post_id );
	if ( ! is_string( $url ) || $url === "" ) {
		return "";
	}
	$public = abh_public_url( $url );
	return $public !== '' ? $public : $url;
}

/**
 * Tag a URL with the campaign quadruple the landing counter reads.
 *
 * utm_source names the outlet or medium the reader arrived from (`facebook`,
 * `bluesky`, `email`, `sms`) and utm_content names the placement within it
 * (`first_comment`, `confirm`, `comment_like`). Empty values are left off
 * entirely, so a tagged link stays readable instead of carrying blank keys.
 *
 * @param string $url      Absolute URL.
 * @param string $source   utm_source.
 * @param string $content  utm_content.
 * @param string $medium   utm_medium.
 * @param string $campaign utm_campaign.
 * @return string
 */
function abh_tag_url( $url, $source, $content = "", $medium = "", $campaign = "" ) {
	$url = (string) $url;
	if ( $url === "" ) {
		return "";
	}
	$args = array();
	foreach (
		array(
			"utm_source"   => $source,
			"utm_medium"   => $medium,
			"utm_campaign" => $campaign,
			"utm_content"  => $content,
		) as $key => $value
	) {
		$value = sanitize_key( (string) $value );
		if ( $value !== "" ) {
			$args[ $key ] = $value;
		}
	}
	if ( ! $args ) {
		return $url;
	}
	return add_query_arg( $args, $url );
}

/**
 * The movie's public URL, tagged for the landing counter.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $source   utm_source.
 * @param string $content  utm_content.
 * @param string $medium   utm_medium.
 * @param string $campaign utm_campaign.
 * @return string
 */
function abh_movie_click_url( $movie_id, $source, $content = "", $medium = "", $campaign = "" ) {
	$url = abh_public_permalink( (int) $movie_id );
	if ( ! is_string( $url ) || $url === "" ) {
		return "";
	}
	return abh_tag_url( $url, $source, $content, $medium, $campaign );
}

/**
 * The same URL tagged as email traffic: channel email, placement named.
 *
 * Shared by the confirmation mail and the comment notification mails, so all
 * three read the same way in the Landings column.
 *
 * @param string $url       Absolute URL.
 * @param string $placement utm_content.
 * @return string
 */
function abh_email_click_url( $url, $placement ) {
	return abh_tag_url( $url, "email", $placement, "email" );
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

/**
 * Playwright / wp eval-file helpers. Local browser tests send X-ABH-Playwright.
 * Live and staging ignore that header so a client cannot turn APIs off.
 *
 * @return bool
 */
function abh_is_playwright_run() {
	static $cached = null;
	if ( $cached !== null ) {
		return $cached;
	}
	if ( getenv( "ABH_TEST_ACTION" ) || getenv( "ABH_PLAYWRIGHT" ) === "1" ) {
		return $cached = true;
	}
	if ( php_sapi_name() === "cli" || ( defined( "WP_CLI" ) && WP_CLI ) ) {
		$argv = isset( $_SERVER["argv"] ) && is_array( $_SERVER["argv"] ) ? $_SERVER["argv"] : array();
		foreach ( $argv as $arg ) {
			if ( is_string( $arg ) && strpos( $arg, "/tests/support/" ) !== false ) {
				return $cached = true;
			}
		}
	}
	if ( function_exists( "abh_is_local_environment" ) && abh_is_local_environment() ) {
		$header = isset( $_SERVER["HTTP_X_ABH_PLAYWRIGHT"] ) ? (string) $_SERVER["HTTP_X_ABH_PLAYWRIGHT"] : "";
		if ( $header === "1" ) {
			return $cached = true;
		}
	}
	return $cached = false;
}

/**
 * Hosts that spend AI or paid catalog quota. Graph is included so tests cannot post.
 * TMDB is not listed: the free API is effectively unlimited for these tests.
 *
 * @return string[]
 */
function abh_playwright_paid_api_hosts() {
	return array(
		"api.anthropic.com",
		"api.upcitemdb.com",
		"api.ebay.com",
		"graph.facebook.com",
		"us-central1-upcmdb-cbae5.cloudfunctions.net",
	);
}

/**
 * @param string $url
 * @return bool
 */
function abh_playwright_blocks_paid_api_url( $url ) {
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	$host = preg_replace( "/^www\./", "", $host );
	if ( $host === "" ) {
		return false;
	}
	foreach ( abh_playwright_paid_api_hosts() as $blocked ) {
		$blocked = strtolower( (string) $blocked );
		if ( $host === $blocked || substr( $host, -strlen( $blocked ) - 1 ) === "." . $blocked ) {
			return true;
		}
	}
	return false;
}

add_filter(
	"pre_http_request",
	function ( $preempt, $args, $url ) {
		unset( $args );
		if ( $preempt || ! function_exists( "abh_is_playwright_run" ) || ! abh_is_playwright_run() ) {
			return $preempt;
		}
		if ( ! abh_playwright_blocks_paid_api_url( $url ) ) {
			return $preempt;
		}
		return new WP_Error( "abh_playwright_paid_api", "Playwright tests must not call paid APIs." );
	},
	0,
	3
);

add_filter(
	"comment_flood_filter",
	function ( $block ) {
		if ( function_exists( "abh_is_playwright_run" ) && abh_is_playwright_run() ) {
			return false;
		}
		return $block;
	},
	// Run after the site's other flood guards: a later filter can re-block a comment, so the
	// exemption has to return false last for Playwright runs to post freely.
	20
);

add_filter(
	"duplicate_comment_id",
	function ( $dupe_id ) {
		if ( function_exists( "abh_is_playwright_run" ) && abh_is_playwright_run() ) {
			return 0;
		}
		return $dupe_id;
	},
	0
);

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
