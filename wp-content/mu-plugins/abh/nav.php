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
			if ( $on_profile ) {
				$parent->current_item_ancestor = true;
				$parent->current_item_parent   = true;
				$parent->classes[]             = "current-menu-ancestor";
				$parent->classes[]             = "current-menu-parent";
			}
			$kept[] = $parent;
			$kept[] = $lib_top;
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
			$kept[] = abh_nav_make_item(
				$parent_id,
				"Sign In",
				wp_login_url(),
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-account" )
			);
			$kept[] = $lib_top;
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

/**
 * Magazinely's mobile drawer clones #primary-menu and strips id/class from
 * every li/a. Tag My Library / parent items with data attributes that survive
 * the clone, pin My Library to the top, and accordion nested menus.
 */
add_filter(
	"nav_menu_link_attributes",
	function ( $atts, $item ) {
		$classes = isset( $item->classes ) ? (array) $item->classes : array();
		if ( in_array( "menu-item-abh-library-top", $classes, true ) ) {
			$atts["data-abh-library"] = "1";
		}
		if ( in_array( "menu-item-has-children", $classes, true ) ) {
			$atts["data-abh-parent"] = "1";
			$atts["aria-expanded"]   = "false";
		}
		return $atts;
	},
	10,
	2
);

add_action(
	"wp_footer",
	function () {
		if ( is_admin() ) {
			return;
		}
		$library = abh_nav_library_url();
		$url     = is_user_logged_in() ? $library : wp_login_url( $library );
		echo '<template id="abh-mobile-library-item"><li class="abh-mobile-library"><a href="' . esc_url( $url ) . '" data-abh-library="1">My Library</a></li></template>';
	},
	5
);

/**
 * Magazinely pins #iot-menu-left at top:0. With the WP admin bar the first
 * drawer item (My Library) sits underneath it and looks "missing".
 */
add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() ) {
			return;
		}
		$css = <<<'CSS'
body.admin-bar #iot-menu-left {
  top: 32px !important;
  height: calc(100% - 32px) !important;
}
@media screen and (max-width: 782px) {
  body.admin-bar #iot-menu-left {
    top: 46px !important;
    height: calc(100% - 46px) !important;
  }
}
.iot-menu-left-ul > li.abh-mobile-library,
.iot-menu-left-ul > li:has(> a[data-abh-library="1"]) {
  display: list-item !important;
  visibility: visible !important;
  clear: both !important;
}
.iot-menu-left-ul a[data-abh-library="1"] {
  background: linear-gradient(180deg, #F4C15A 0%, #D48B1F 100%) !important;
  color: #2A4657 !important;
  border: 2px solid #B67818 !important;
  border-radius: 999px !important;
  font-weight: 700 !important;
  display: inline-block !important;
  float: left !important;
  margin: 0.35rem 0.75rem !important;
  padding: 6px 14px !important;
  transition: background 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease, transform 0.25s ease;
}
.iot-menu-left-ul a[data-abh-library="1"]:hover,
.iot-menu-left-ul a[data-abh-library="1"]:focus {
  background: linear-gradient(180deg, #FFD67A 0%, #E1A33B 100%) !important;
  border-color: #C98C28 !important;
  color: #2A4657 !important;
  transform: translateY(-2px) !important;
  box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15) !important;
}
CSS;
		$handle = "magazinely-style";
		if ( ! wp_style_is( $handle, "enqueued" ) && ! wp_style_is( $handle, "registered" ) ) {
			$handle = "bloggers-magazinely-parent-style";
		}
		if ( wp_style_is( $handle, "registered" ) || wp_style_is( $handle, "enqueued" ) ) {
			wp_enqueue_style( $handle );
			wp_add_inline_style( $handle, $css );
		} else {
			wp_register_style( "abh-mobile-nav", false, array(), null );
			wp_enqueue_style( "abh-mobile-nav" );
			wp_add_inline_style( "abh-mobile-nav", $css );
		}
	},
	30
);

add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() ) {
			return;
		}
		$library = abh_nav_library_url();
		$config  = wp_json_encode(
			array(
				"url"   => is_user_logged_in() ? $library : wp_login_url( $library ),
				"label" => "My Library",
			)
		);
		$js      = <<<'JS'
jQuery(function ($) {
  function abhMakeLibraryItem(href, label) {
    var li = document.createElement("li");
    li.className = "abh-mobile-library";
    var a = document.createElement("a");
    a.href = href;
    a.setAttribute("data-abh-library", "1");
    a.textContent = label;
    a.style.color = "#2A4657";
    a.style.fontWeight = "700";
    li.appendChild(a);
    return li;
  }

  function abhEnsureMobileLibrary() {
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;

    var found = [];
    Array.prototype.forEach.call(drawer.children, function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var isLib = a.getAttribute("data-abh-library") === "1" ||
        (a.textContent || "").replace(/\s+/g, " ").trim() === "My Library";
      if (isLib) found.push(li);
    });

    var href = (window.abhLibraryNav && window.abhLibraryNav.url) || "";
    var label = (window.abhLibraryNav && window.abhLibraryNav.label) || "My Library";
    if (!href) {
      var src = document.querySelector("#primary-menu a[data-abh-library='1']");
      if (src) {
        href = src.getAttribute("href") || "";
        label = (src.textContent || "").replace(/\s+/g, " ").trim() || label;
      }
    }

    var item = found[0] || null;
    for (var i = 1; i < found.length; i++) {
      found[i].parentNode.removeChild(found[i]);
    }

    if (!item) {
      if (!href) return;
      var tpl = document.getElementById("abh-mobile-library-item");
      if (tpl && tpl.content) {
        var cloned = tpl.content.cloneNode(true).querySelector("li");
        if (cloned) item = cloned;
      }
      if (!item) item = abhMakeLibraryItem(href, label);
    }

    var a = item.querySelector(":scope > a") || item.querySelector("a");
    if (a) {
      a.setAttribute("data-abh-library", "1");
      a.style.color = "#2A4657";
      a.style.fontWeight = "700";
      if (href) a.setAttribute("href", href);
      if (!(a.textContent || "").trim()) a.textContent = label;
    }
    item.classList.add("abh-mobile-library");

    if (drawer.firstElementChild !== item) {
      drawer.insertBefore(item, drawer.firstElementChild);
    }
  }

  function abhMobileSubmenus() {
    var $menu = $("ul.iot-menu-left-ul");
    if (!$menu.length || $menu.data("abh-accordion")) return;
    $menu.data("abh-accordion", 1);
    $menu.children("li").children("ul").hide();
    $menu.on("click", "a[data-abh-parent='1']", function (e) {
      e.preventDefault();
      var $a = $(this);
      var $li = $a.closest("li");
      var $sub = $li.children("ul");
      if (!$sub.length) return;
      var open = $sub.is(":visible");
      $li.siblings("li").children("ul").slideUp(160);
      $li.siblings("li").children("a[data-abh-parent='1']").attr("aria-expanded", "false").removeClass("is-open");
      if (open) {
        $sub.slideUp(160);
        $a.attr("aria-expanded", "false").removeClass("is-open");
      } else {
        $sub.slideDown(160);
        $a.attr("aria-expanded", "true").addClass("is-open");
      }
    });
  }

  function abhInitMobileNav() {
    abhEnsureMobileLibrary();
    abhMobileSubmenus();
  }

  // Print config before Magazinely clone when possible.
  abhInitMobileNav();
  $(document).on("click", ".iot-menu-left-open", function () {
    setTimeout(abhInitMobileNav, 0);
  });
  setTimeout(abhInitMobileNav, 50);
  setTimeout(abhInitMobileNav, 300);
});
JS;
		$handle = "magazinely-custom-js-jquery";
		$boot   = "window.abhLibraryNav=" . $config . ";";
		if ( wp_script_is( $handle, "registered" ) || wp_script_is( $handle, "enqueued" ) ) {
			wp_enqueue_script( $handle );
			// before: available when child custom.js clones the drawer
			wp_add_inline_script( $handle, $boot, "before" );
			wp_add_inline_script( $handle, $js, "after" );
		} else {
			wp_add_inline_script( "jquery", $boot . $js, "after" );
		}
	},
	100
);
