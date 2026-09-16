<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_nav_library_url() {
	if ( function_exists( "abh_member_home_url" ) ) {
		return abh_member_home_url();
	}
	$link = get_permalink( 7311 );
	return $link ? $link : home_url( "/library/" );
}

function abh_nav_is_library_item( $item ) {
	$pages = function_exists( "abh_library_pages" ) ? abh_library_pages() : array( 7311 );
	if ( ! empty( $item->object_id ) && in_array( (int) $item->object_id, $pages, true ) ) {
		return true;
	}
	$title = isset( $item->title ) ? strtolower( (string) $item->title ) : "";
	if ( strpos( $title, "movie library" ) !== false || $title === "library" ) {
		return true;
	}
	$url = isset( $item->url ) ? (string) $item->url : "";
	return (bool) preg_match( "#/library(/|$|\\?)#", $url );
}

function abh_nav_is_auth_item( $item ) {
	$url   = isset( $item->url ) ? (string) $item->url : "";
	$title = isset( $item->title ) ? strtolower( trim( (string) $item->title ) ) : "";
	if ( strpos( $url, "wp-login.php" ) !== false || preg_match( "#/login(/|$|\\?)#", $url ) ) {
		return true;
	}
	return in_array( $title, array( "sign in", "sign out", "log in", "log out", "login", "logout" ), true );
}

function abh_nav_make_item( $id, $title, $url, $parent, $classes ) {
	$item                     = new stdClass();
	$item->ID                 = $id;
	$item->db_id              = $id;
	$item->title              = $title;
	$item->url                = $url;
	$item->menu_item_parent   = $parent;
	$item->object_id          = (string) $id;
	$item->object             = "custom";
	$item->type               = "custom";
	$item->type_label         = "Custom Link";
	$item->classes            = $classes;
	$item->xfn                = "";
	$item->target             = "";
	$item->attr_title         = "";
	$item->description        = "";
	$item->current            = false;
	$item->current_item_parent = false;
	$item->current_item_ancestor = false;
	return $item;
}

add_filter(
	"wp_nav_menu_objects",
	function ( $items, $args ) {
		$loc = isset( $args->theme_location ) ? $args->theme_location : "";
		if ( $loc !== "menu-1" ) {
			return $items;
		}
		$kept = array();
		foreach ( $items as $item ) {
			if ( abh_nav_is_library_item( $item ) || abh_nav_is_auth_item( $item ) ) {
				continue;
			}
			$kept[] = $item;
		}
		$parent_id  = 910001;
		$user_id    = 910004;
		$lib_id     = 910002;
		$lib_top_id = 910006;
		$profile_id = 910005;
		$out_id     = 910003;
		$library    = abh_nav_library_url();
		$on_lib     = function_exists( "abh_library_pages" ) && is_page( abh_library_pages() );
		$lib_top    = abh_nav_make_item(
			$lib_top_id,
			"My Library",
			is_user_logged_in() ? $library : wp_login_url( $library ),
			0,
			array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-library-top" )
		);
		if ( $on_lib && is_user_logged_in() ) {
			$lib_top->current   = true;
			$lib_top->classes[] = "current-menu-item";
		}
		if ( is_user_logged_in() ) {
			$me       = wp_get_current_user();
			$username = trim( (string) $me->user_login );
			if ( $username === "" ) {
				$username = "Signed in";
			}
			$profile    = function_exists( "abh_profile_url" ) ? abh_profile_url( $me ) : home_url( "/" );
			$on_profile = function_exists( "abh_profile_is_request" ) && abh_profile_is_request() && function_exists( "abh_profile_queried_user" );
			if ( $on_profile ) {
				$seen = abh_profile_queried_user();
				$on_profile = $seen instanceof WP_User && (int) $seen->ID === (int) $me->ID;
			}
			$parent  = abh_nav_make_item(
				$parent_id,
				"My Account",
				"#",
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-has-children", "menu-item-abh-account" )
			);
			$user    = abh_nav_make_item(
				$user_id,
				$username,
				"#",
				$parent_id,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-user" )
			);
			$out     = abh_nav_make_item(
				$out_id,
				"Sign Out",
				wp_logout_url( home_url( "/" ) ),
				$parent_id,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-signout" )
			);
			$social_on = function_exists( "abh_social_enabled" ) && abh_social_enabled();
			if ( ! $social_on ) {
				$on_profile = false;
			}
			if ( $on_lib || $on_profile ) {
				$parent->current_item_ancestor = true;
				$parent->current_item_parent   = true;
				$parent->classes[]             = "current-menu-ancestor";
				$parent->classes[]             = "current-menu-parent";
			}
			$kept[] = $lib_top;
			$kept[] = $parent;
			$kept[] = $user;
			if ( $social_on ) {
				$prof = abh_nav_make_item(
					$profile_id,
					"Profile",
					$profile,
					$parent_id,
					array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-profile" )
				);
				if ( $on_profile ) {
					$prof->current   = true;
					$prof->classes[] = "current-menu-item";
				}
				$kept[] = $prof;
			}
			$kept[] = $out;
		} else {
			$kept[] = $lib_top;
			$kept[] = abh_nav_make_item(
				$parent_id,
				"Sign In",
				wp_login_url(),
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-account" )
			);
		}
		return $kept;
	},
	20,
	2
);

add_filter(
	"walker_nav_menu_start_el",
	function ( $item_output, $item ) {
		if ( empty( $item->classes ) || ! in_array( "menu-item-abh-user", (array) $item->classes, true ) ) {
			return $item_output;
		}
		return '<span class="abh-account-user">' . esc_html( $item->title ) . "</span>";
	},
	10,
	2
);
