<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_settings_tabs() {
	return array(
		"writeups"  => array(
			"label"    => "Writeup Drafts",
			"legacy"   => "abh-claude",
			"callback" => "abh_claude_settings_page",
		),
		"facebook"  => array(
			"label"    => "Facebook Writeups",
			"legacy"   => "abh-facebook",
			"callback" => "abh_fb_settings_page",
		),
		"google"    => array(
			"label"    => "Google Sign-In",
			"legacy"   => "abh-google",
			"callback" => "abh_google_settings_page",
		),
		"analytics" => array(
			"label"    => "Analytics",
			"legacy"   => "abh-analytics",
			"callback" => "abh_analytics_settings_page",
		),
		"social"     => array(
			"label"    => "Social",
			"legacy"   => "abh-social",
			"callback" => "abh_social_settings_page",
		),
		"collection" => array(
			"label"    => "Collection",
			"legacy"   => "abh-collection",
			"callback" => "abh_collection_settings_page",
		),
		"first-run"  => array(
			"label"    => "First run",
			"legacy"   => "abh-first-run",
			"callback" => "abh_first_run_settings_page",
		),
		"providers"  => array(
			"label"    => "Streaming services",
			"legacy"   => "abh-providers",
			"callback" => "abh_providers_admin_page",
		),
	);
}

function abh_settings_url( $tab = "" ) {
	$url = admin_url( "options-general.php?page=abh" );
	$tab = sanitize_key( (string) $tab );
	if ( $tab !== "" && isset( abh_settings_tabs()[ $tab ] ) ) {
		$url = add_query_arg( "tab", $tab, $url );
	}
	return $url;
}

function abh_facebook_settings_url() {
	return abh_settings_url( "facebook" );
}

function abh_settings_current_tab() {
	$tabs = abh_settings_tabs();
	$tab  = isset( $_GET["tab"] ) ? sanitize_key( wp_unslash( $_GET["tab"] ) ) : "";
	if ( $tab !== "" && isset( $tabs[ $tab ] ) ) {
		return $tab;
	}
	return "writeups";
}

function abh_settings_legacy_tab_map() {
	$map = array();
	foreach ( abh_settings_tabs() as $tab => $row ) {
		$map[ $row["legacy"] ] = $tab;
	}
	return $map;
}

add_action(
	"admin_menu",
	function () {
		add_options_page(
			"ABH",
			"ABH",
			"manage_options",
			"abh",
			"abh_settings_hub_page"
		);
	},
	5
);

add_action(
	"admin_menu",
	function () {
		foreach ( abh_settings_legacy_tab_map() as $legacy => $_tab ) {
			remove_submenu_page( "options-general.php", $legacy );
		}
	},
	99
);

add_action(
	"admin_init",
	function () {
		if ( ! is_admin() || ( isset( $_SERVER["REQUEST_METHOD"] ) && $_SERVER["REQUEST_METHOD"] !== "GET" ) ) {
			return;
		}
		$page = isset( $_GET["page"] ) ? sanitize_key( wp_unslash( $_GET["page"] ) ) : "";
		$map  = abh_settings_legacy_tab_map();
		if ( $page === "" || ! isset( $map[ $page ] ) ) {
			return;
		}
		wp_safe_redirect( abh_settings_url( $map[ $page ] ) );
		exit;
	}
);

function abh_settings_extract_parts( $html ) {
	$html    = (string) $html;
	$notices = "";
	if ( preg_match( '/\A(\s*(?:<div class="(?:updated|error|notice)[^"]*">.*?<\/div>\s*)+)/s', $html, $m ) ) {
		$notices = $m[1];
		$html    = substr( $html, strlen( $m[1] ) );
	}
	if ( preg_match( '/<div class="wrap">(.*)<\/div>\s*\z/s', $html, $m ) ) {
		$html = $m[1];
		$html = preg_replace( "/<h1>.*?<\/h1>/s", "", $html, 1 );
	}
	return array( $notices, $html );
}

function abh_settings_hub_page() {
	if ( ! current_user_can( "manage_options" ) ) {
		return;
	}
	$tabs = abh_settings_tabs();
	$tab  = abh_settings_current_tab();
	$cb   = $tabs[ $tab ]["callback"];
	ob_start();
	if ( is_callable( $cb ) ) {
		call_user_func( $cb );
	}
	list( $notices, $body ) = abh_settings_extract_parts( ob_get_clean() );

	echo '<div class="wrap">';
	echo "<h1>ABH</h1>";
	echo $notices;
	echo '<nav class="nav-tab-wrapper abh-settings-tabs">';
	foreach ( $tabs as $key => $row ) {
		$class = "nav-tab" . ( $key === $tab ? " nav-tab-active" : "" );
		echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( abh_settings_url( $key ) ) . '">' . esc_html( $row["label"] ) . "</a>";
	}
	echo "</nav>";
	echo $body;
	echo "</div>";
}
