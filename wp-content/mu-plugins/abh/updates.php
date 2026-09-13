<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

/**
 * Formidable, WPCode, Superb, and login add-ons should be updated on
 * staging, not overnight. Akismet and ShortPixel may still auto-update.
 */
function abh_plugin_auto_update_blocked( $plugin_file ) {
	$plugin_file = (string) $plugin_file;
	$blocked     = array(
		"formidable/",
		"formidable-pro/",
		"formidable-views/",
		"formidable-modal/",
		"formidable-dates/",
		"formidable-registration/",
		"formidable-acf/",
		"formidable-api/",
		"formidable-bootstrap/",
		"insert-headers-and-footers/",
		"superb-blocks/",
		"superb-helper/",
		"superb-helper-pro/",
		"justwatch-partner-integrations/",
		"login-customizer/",
		"oa-social-login/",
		"secure-custom-fields/",
	);
	foreach ( $blocked as $prefix ) {
		if ( strpos( $plugin_file, $prefix ) === 0 ) {
			return true;
		}
	}
	return false;
}

add_filter(
	"auto_update_plugin",
	function ( $update, $item ) {
		$file = "";
		if ( is_object( $item ) && ! empty( $item->plugin ) ) {
			$file = $item->plugin;
		} elseif ( is_string( $item ) ) {
			$file = $item;
		}
		if ( $file && abh_plugin_auto_update_blocked( $file ) ) {
			return false;
		}
		return $update;
	},
	10,
	2
);

add_filter(
	"auto_update_theme",
	function ( $update, $item ) {
		$stylesheet = "";
		if ( is_object( $item ) && ! empty( $item->theme ) ) {
			$stylesheet = $item->theme;
		} elseif ( is_string( $item ) ) {
			$stylesheet = $item;
		}
		if ( in_array( $stylesheet, array( "magazinely", "bloggers-magazinely", "minimalist-blogger-x" ), true ) ) {
			return false;
		}
		return $update;
	},
	10,
	2
);

add_action(
	"admin_init",
	function () {
		$auto = (array) get_site_option( "auto_update_plugins", array() );
		$keep = array();
		$cut  = false;
		foreach ( $auto as $file ) {
			if ( abh_plugin_auto_update_blocked( $file ) ) {
				$cut = true;
				continue;
			}
			$keep[] = $file;
		}
		if ( $cut ) {
			update_site_option( "auto_update_plugins", $keep );
		}
	}
);
