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

/**
 * The My library / search pill sits in the menu bar so the logo row can hold
 * a banner. A header-promo widget no longer replaces this pill.
 */
function abh_header_shows_library_invite() {
	return ! is_admin();
}

function abh_render_header_library_invite() {
	if ( ! abh_header_shows_library_invite() ) {
		return;
	}
	$abh_library = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	$on_library  = function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() );
	// The library landing pages are the library itself, so the header icon that
	// links back to them is redundant there and is dropped. Journal entry pages
	// are children of the library, so they keep it as the way back.
	$abh_hide_invite_copy = $on_library
		&& is_user_logged_in()
		&& ( ! function_exists( 'abh_library_is_entry' ) || ! abh_library_is_entry() );
	if ( is_user_logged_in() ) {
		$abh_invite_url   = $abh_library;
		$abh_invite_title = 'Watchlist';
		$abh_invite_copy  = '';
	} else {
		$abh_register      = get_permalink( 2112 );
		$abh_invite_url    = $abh_register ? add_query_arg( 'redirect_to', rawurlencode( $abh_library ), $abh_register ) : wp_registration_url();
		$abh_invite_title  = 'Add to personal Watchlist';
		$abh_invite_copy   = 'With notes, ratings, and viewing dates';
		$abh_invite_action = 'Join free';
		$abh_mobile_url    = wp_login_url( $abh_library );
		$abh_mobile_action = 'Sign in';
	}
	?>
	<div class="header-library-invite-dock">
		<div class="header-library-invite<?php echo is_user_logged_in() ? ' is-logged-in' : ''; ?>">
			<button type="button" class="iot-menu-left-open" aria-label="Open menu"><span class="dashicons dashicons-menu"></span></button>
			<?php if ( function_exists( 'abh_render_browse_nav' ) ) : ?>
				<?php abh_render_browse_nav(); ?>
			<?php endif; ?>
			<?php if ( ! $abh_hide_invite_copy ) : ?>
			<a class="header-library-invite-copy<?php echo is_user_logged_in() ? ' is-icon' : ''; ?><?php echo ( is_user_logged_in() && $on_library ) ? ' is-current' : ''; ?>" href="<?php echo esc_url( $abh_invite_url ); ?>"<?php echo is_user_logged_in() ? ' aria-label="' . esc_attr( $abh_invite_title ) . '" data-tooltip="' . esc_attr( $abh_invite_title ) . '"' : ''; ?><?php echo ( is_user_logged_in() && $on_library ) ? ' aria-current="page"' : ''; ?>>
				<?php if ( is_user_logged_in() && function_exists( 'abh_library_view_icon' ) ) : ?>
				<?php echo abh_library_view_icon( 'library' ); ?>
				<?php else : ?>
				<strong><?php echo esc_html( $abh_invite_title ); ?></strong>
				<?php if ( $abh_invite_copy !== '' ) : ?>
				<span><?php echo esc_html( $abh_invite_copy ); ?></span>
				<?php endif; ?>
				<?php endif; ?>
			</a>
			<?php endif; ?>
			<?php if ( function_exists( 'abh_header_combo_search_markup' ) ) : ?>
			<div class="header-library-invite-search">
				<?php echo abh_header_combo_search_markup(); ?>
			</div>
			<?php endif; ?>
			<span class="header-library-invite-actions">
				<?php if ( function_exists( 'abh_render_header_account' ) ) : ?>
					<?php abh_render_header_account( $abh_library ); ?>
				<?php endif; ?>
				<?php if ( ! is_user_logged_in() ) : ?>
				<a class="header-library-invite-action header-library-invite-action-desktop" href="<?php echo esc_url( $abh_invite_url ); ?>"><?php echo esc_html( $abh_invite_action ); ?></a>
				<a class="header-library-invite-action header-library-invite-action-mobile" href="<?php echo esc_url( $abh_mobile_url ); ?>"><?php echo esc_html( $abh_mobile_action ); ?></a>
				<?php endif; ?>
			</span>
		</div>
	</div>
	<?php
}

function abh_nav_shots_url() {
	return admin_url( "edit.php?post_type=movie&abh_list=scheduled" );
}

function abh_nav_current_movie_id() {
	if ( ! is_singular( "movie" ) ) {
		return 0;
	}
	$id = (int) get_queried_object_id();
	if ( $id < 1 ) {
		$id = (int) get_the_ID();
	}
	return $id;
}

function abh_nav_current_movie_edit() {
	$id = abh_nav_current_movie_id();
	if ( $id < 1 ) {
		return null;
	}
	if ( function_exists( "abh_user_can_compose_writeup" ) && ! abh_user_can_compose_writeup() ) {
		return null;
	}
	$url = function_exists( "abh_compose_writeup_url" ) ? abh_compose_writeup_url( $id ) : get_edit_post_link( $id, "raw" );
	if ( ! $url ) {
		return null;
	}
	$has_writeup = function_exists( "abh_movie_has_writeup" ) && abh_movie_has_writeup( $id );
	$is_draft    = function_exists( "abh_writeup_is_draft" ) && abh_writeup_is_draft( $id );
	$is_held     = function_exists( "abh_writeup_is_held" ) && abh_writeup_is_held( $id );
	$is_catalog  = function_exists( "abh_movie_is_catalog" ) ? abh_movie_is_catalog( $id ) : ( ! $has_writeup && ! $is_draft );
	if ( $has_writeup || $is_draft || $is_held ) {
		return array(
			"key"   => "edit-writeup",
			"url"   => $url,
			"label" => "Edit writeup",
		);
	}
	if ( $is_catalog ) {
		return array(
			"key"   => "edit-movie",
			"url"   => $url,
			"label" => "Edit movie",
		);
	}
	return null;
}

function abh_nav_current_wp_edit() {
	if ( ! is_singular( array( "post", "page" ) ) ) {
		return null;
	}
	$id = (int) get_queried_object_id();
	if ( $id < 1 ) {
		$id = (int) get_the_ID();
	}
	if ( $id < 1 || ! current_user_can( "edit_post", $id ) ) {
		return null;
	}
	$url = get_edit_post_link( $id, "raw" );
	if ( ! $url ) {
		return null;
	}
	$type = get_post_type( $id );
	if ( $type === "page" ) {
		return array(
			"key"   => "edit-page",
			"url"   => $url,
			"label" => "Edit page",
		);
	}
	if ( $type === "post" ) {
		return array(
			"key"   => "edit-post",
			"url"   => $url,
			"label" => "Edit post",
		);
	}
	return null;
}

function abh_nav_current_content_edit() {
	$movie = abh_nav_current_movie_edit();
	return $movie ? $movie : abh_nav_current_wp_edit();
}

function abh_nav_admin_links() {
	$items = array(
		array(
			"key"   => "shots",
			"url"   => abh_nav_shots_url(),
			"label" => "ABH Movies",
		),
		array(
			"key"   => "users",
			"url"   => admin_url( "users.php" ),
			"label" => "Users",
		),
		array(
			"key"   => "settings",
			"url"   => function_exists( "abh_settings_url" ) ? abh_settings_url() : admin_url( "options-general.php?page=abh" ),
			"label" => "Settings",
		),
	);
	$edit = abh_nav_current_content_edit();
	if ( $edit ) {
		array_unshift( $items, $edit );
	}
	return $items;
}

function abh_nav_script_url( $url ) {
	return html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, "UTF-8" );
}

function abh_nav_signout_link() {
	return array(
		"key"   => "signout",
		"url"   => wp_logout_url( home_url( "/" ) ),
		"label" => "Sign out",
	);
}

function abh_nav_admin_menu_items() {
	$items = abh_nav_admin_links();
	if ( is_user_logged_in() ) {
		$items[] = abh_nav_signout_link();
	}
	return $items;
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

function abh_nav_item_title( $item ) {
	return trim( wp_strip_all_tags( isset( $item->title ) ? (string) $item->title : '' ) );
}

function abh_nav_url_is_current( $url ) {
	$path = wp_parse_url( (string) $url, PHP_URL_PATH );
	$req  = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	if ( ! is_string( $path ) || $path === '' ) {
		return false;
	}
	return untrailingslashit( $path ) === untrailingslashit( (string) $req );
}

function abh_primary_menu_items() {
	$locs = get_nav_menu_locations();
	if ( empty( $locs['menu-1'] ) ) {
		return array();
	}
	$items = wp_get_nav_menu_items( $locs['menu-1'] );
	return is_array( $items ) ? $items : array();
}

function abh_render_browse_nav() {
	$items     = abh_primary_menu_items();
	$about_ids = array();
	foreach ( $items as $item ) {
		if ( strcasecmp( abh_nav_item_title( $item ), 'About' ) === 0 ) {
			$about_ids[ (int) $item->ID ] = true;
		}
	}
	$browse  = array();
	$label   = 'All';
	$home    = home_url( '/' );
	// A member sitting in their watchlist gets that named in the menu instead of
	// the bare "All" that any non-category page (About, a journal entry, …)
	// leaves behind, so the row below reads as the current one.
	$lib_url     = abh_nav_library_url();
	$lib_current = is_user_logged_in()
		&& function_exists( 'abh_library_pages' )
		&& is_page( abh_library_pages() );
	if ( $lib_current ) {
		$label = 'Watchlist';
	}
	foreach ( $items as $item ) {
		$id     = (int) $item->ID;
		$parent = (int) $item->menu_item_parent;
		$title  = abh_nav_item_title( $item );
		if ( abh_nav_is_library_item( $item ) || abh_nav_is_auth_item( $item ) ) {
			continue;
		}
		if ( isset( $about_ids[ $id ] ) || isset( $about_ids[ $parent ] ) ) {
			continue;
		}
		if ( strcasecmp( $title, 'Contact' ) === 0 ) {
			continue;
		}
		if ( $parent !== 0 ) {
			continue;
		}
		if ( isset( $item->object ) && $item->object !== 'movie_category' ) {
			continue;
		}
		$browse[] = $item;
		if ( abh_nav_url_is_current( $item->url ) ) {
			$label = $title;
		}
	}
	echo '<div class="abh-browse-nav">';
	echo '<details class="abh-browse-menu">';
	// The trigger names the shelf you are on. Any real shelf — a category or the
	// watchlist — carries that gold; only the bare "All" home label stays white,
	// because All is the unfiltered listing rather than a chosen shelf.
	$current_shelf = ( $label !== 'All' );
	echo '<summary' . ( $current_shelf ? ' class="is-current"' : '' ) . '>' . esc_html( $label ) . '</summary>';
	echo '<ul>';
	// "All" is the home listing, not a selection, so it never carries the gold
	// "you are here" ink that the current category (or the watchlist) does.
	echo '<li><a href="' . esc_url( $home ) . '">All</a></li>';
	foreach ( $browse as $item ) {
		$cur = ( $label !== 'All' && strcasecmp( abh_nav_item_title( $item ), $label ) === 0 );
		echo '<li' . ( $cur ? ' class="is-current"' : '' ) . '><a href="' . esc_url( $item->url ) . '">' . esc_html( abh_nav_item_title( $item ) ) . '</a></li>';
	}
	// The watchlist rides in the browse menu as one more row. Members get a
	// direct trip back to the shelf; guests get the sign-in that leads there,
	// the same shape the drawer's pinned row uses.
	$lib_href = is_user_logged_in() ? $lib_url : wp_login_url( $lib_url );
	echo '<li' . ( $lib_current ? ' class="is-current"' : '' ) . '><a href="' . esc_url( $lib_href ) . '" data-abh-library="1">Watchlist</a></li>';
	echo '</ul></details>';
	echo '</div>';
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
	$item->type_label         = "Custom link";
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
		$about_ids = array();
		foreach ( $items as $item ) {
			if ( strcasecmp( abh_nav_item_title( $item ), 'About' ) === 0 ) {
				$about_ids[ (int) $item->ID ] = true;
			}
		}
		foreach ( $items as $item ) {
			if ( abh_nav_is_library_item( $item ) || abh_nav_is_auth_item( $item ) ) {
				continue;
			}
			$id     = (int) $item->ID;
			$parent = (int) $item->menu_item_parent;
			$title  = abh_nav_item_title( $item );
			if ( isset( $about_ids[ $id ] ) || isset( $about_ids[ $parent ] ) ) {
				continue;
			}
			if ( strcasecmp( $title, 'Contact' ) === 0 ) {
				continue;
			}
			$kept[] = $item;
		}
		$hide_lib = function_exists( "abh_header_shows_library_invite" ) && abh_header_shows_library_invite();
		if ( ! $hide_lib ) {
			$lib_top_id = 910006;
			$library    = abh_nav_library_url();
			$on_lib     = function_exists( "abh_library_pages" ) && is_page( abh_library_pages() );
			$lib_top    = abh_nav_make_item(
				$lib_top_id,
				"Watchlist",
				is_user_logged_in() ? $library : wp_login_url( $library ),
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-library-top" )
			);
			if ( $on_lib && is_user_logged_in() ) {
				$lib_top->current   = true;
				$lib_top->classes[] = "current-menu-item";
			}
			$kept[] = $lib_top;
		}
		if ( function_exists( "abh_user_can_use_wp_admin" ) && abh_user_can_use_wp_admin() ) {
			$kept[] = abh_nav_make_item(
				910008,
				"Admin",
				"#",
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-admin", "menu-item-has-children" )
			);
			$child = 910009;
			foreach ( abh_nav_admin_menu_items() as $link ) {
				$cls = array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-admin-child" );
				if ( $link["key"] === "edit-writeup" ) {
					$cls[] = "menu-item-abh-edit-writeup";
				}
				if ( $link["key"] === "edit-movie" ) {
					$cls[] = "menu-item-abh-edit-movie";
				}
				if ( $link["key"] === "edit-page" ) {
					$cls[] = "menu-item-abh-edit-page";
				}
				if ( $link["key"] === "edit-post" ) {
					$cls[] = "menu-item-abh-edit-post";
				}
				if ( $link["key"] === "shots" ) {
					$cls[] = "menu-item-abh-shots";
				}
				if ( $link["key"] === "signout" ) {
					$cls[] = "menu-item-abh-signout";
				}
				$kept[] = abh_nav_make_item(
					$child,
					$link["label"],
					$link["url"],
					910008,
					$cls
				);
				$child++;
			}
		} elseif ( is_user_logged_in() ) {
			$kept[] = abh_nav_make_item(
				910007,
				"Sign out",
				wp_logout_url( home_url( "/" ) ),
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-signout" )
			);
		}
		return $kept;
	},
	20,
	2
);

/**
 * Sign In / Sign Out for the top promo bar, not the category menu.
 */
function abh_render_header_account( $login_redirect = "" ) {
	if ( is_page( "register" ) || is_page( 2112 ) ) {
		return;
	}
	$login = $login_redirect !== "" ? wp_login_url( $login_redirect ) : wp_login_url();
	echo '<div class="abh-header-account">';
	if ( function_exists( "abh_user_can_use_wp_admin" ) && abh_user_can_use_wp_admin() ) {
		echo '<div class="abh-header-admin">';
		echo '<button type="button" class="abh-header-admin-toggle" aria-expanded="false" aria-haspopup="true">Admin</button>';
		echo '<ul class="abh-header-admin-menu">';
		foreach ( abh_nav_admin_menu_items() as $link ) {
			$class = "";
			if ( $link["key"] === "signout" ) {
				$class = ' class="abh-header-admin-signout"';
			} elseif ( strpos( $link["key"], "edit-" ) === 0 ) {
				$class = ' class="abh-header-admin-edit"';
			}
			echo '<li' . $class . '><a href="' . esc_url( $link["url"] ) . '">' . esc_html( $link["label"] ) . '</a></li>';
		}
		echo '</ul></div>';
	} elseif ( is_user_logged_in() ) {
		echo '<a class="abh-header-signin" href="' . esc_url( wp_logout_url( home_url( "/" ) ) ) . '">Sign out</a>';
	} else {
		echo '<a class="abh-header-signin" href="' . esc_url( $login ) . '">Sign in</a>';
	}
	echo "</div>";
}

/**
 * Magazinely's mobile drawer clones #primary-menu and strips id/class from
 * every li/a. Tag the watchlist row / parent items with data attributes that
 * survive the clone, pin the watchlist row to the top, and accordion nested
 * menus.
 */
add_filter(
	"nav_menu_link_attributes",
	function ( $atts, $item ) {
		$classes = isset( $item->classes ) ? (array) $item->classes : array();
		if ( in_array( "menu-item-abh-library-top", $classes, true ) ) {
			$atts["data-abh-library"] = "1";
		}
		if ( in_array( "menu-item-abh-admin", $classes, true ) ) {
			$atts["data-abh-admin"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-writeup", $classes, true ) ) {
			$atts["data-abh-edit-writeup"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-movie", $classes, true ) ) {
			$atts["data-abh-edit-movie"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-page", $classes, true ) ) {
			$atts["data-abh-edit-page"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-post", $classes, true ) ) {
			$atts["data-abh-edit-post"] = "1";
		}
		if ( in_array( "menu-item-abh-shots", $classes, true ) ) {
			$atts["data-abh-shots"] = "1";
		}
		if ( in_array( "menu-item-abh-signout", $classes, true ) ) {
			$atts["data-abh-signout"] = "1";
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
		echo '<template id="abh-mobile-library-item"><li class="abh-mobile-library"><a href="' . esc_url( $url ) . '" data-abh-library="1">Watchlist</a></li></template>';
	},
	5
);

/**
 * Magazinely pins #iot-menu-left at top:0. With the WP admin bar the first
 * drawer item (the watchlist row) sits underneath it and looks "missing".
 */
add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() ) {
			return;
		}
		$css = <<<'CSS'
#primary-menu > .menu-item-abh-library-top {
  margin-left: auto !important;
}
#primary-menu > .menu-item-abh-signout,
#primary-menu > .menu-item-abh-shots,
#primary-menu > .menu-item-abh-admin {
  display: none !important;
}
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
  display: none !important;
}
.iot-menu-left-ul a[data-abh-library="1"] {
  background: transparent !important;
  color: #F4C15A !important;
  border: 0 !important;
  border-radius: 0 !important;
  border-bottom: 1px solid rgba(0, 0, 0, 0.04) !important;
  font-weight: 700 !important;
  font-size: 14px !important;
  display: inline-block !important;
  float: left !important;
  width: 100% !important;
  box-sizing: border-box !important;
  margin: 0 !important;
  padding: 10px 20px !important;
  line-height: 140% !important;
  box-shadow: none !important;
  transform: none !important;
  justify-content: flex-start !important;
  align-items: center !important;
}
.iot-menu-left-ul a[data-abh-library="1"]:hover,
.iot-menu-left-ul a[data-abh-library="1"]:focus {
  color: #FFD67A !important;
  background: transparent !important;
  transform: none !important;
  box-shadow: none !important;
}
.iot-menu-left-ul > li:has(> a[data-abh-admin="1"]),
.iot-menu-left-ul > li:has(> a[data-abh-shots="1"]) {
  display: list-item !important;
  margin-top: 0.85rem;
  padding-top: 0.65rem;
  border-top: 1px solid rgba(255, 255, 255, 0.18);
}
.iot-menu-left-ul a[data-abh-admin="1"],
.iot-menu-left-ul a[data-abh-shots="1"] {
  display: block !important;
  font-style: italic !important;
}
.iot-menu-left-ul > li:has(> a[data-abh-admin="1"]) > ul a {
  font-style: normal !important;
}
.iot-menu-left-ul > li:has(> a[data-abh-signout="1"]) {
  display: list-item !important;
  margin-top: 0.85rem;
  padding-top: 0.65rem;
  border-top: 1px solid rgba(255, 255, 255, 0.18);
}
.iot-menu-left-ul > li:has(> a[data-abh-admin="1"]) + li:has(> a[data-abh-signout="1"]),
.iot-menu-left-ul > li:has(> a[data-abh-shots="1"]) + li:has(> a[data-abh-signout="1"]) {
  margin-top: 0;
  padding-top: 0;
  border-top: 0;
}
.iot-menu-left-ul a[data-abh-signout="1"] {
  display: block !important;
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

/**
 * The member's watchlist affordance in the header is a bare glyph, so it leans
 * on a tooltip to name itself. A native title= bubble only appears after the
 * browser's own delay, so the icon carries data-tooltip instead and this paints
 * the same dark bubble the library view-toggle icons use, instantly.
 */
add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() ) {
			return;
		}
		$css = <<<'CSS'
.header-library-invite-copy.is-icon {
  position: relative;
}
.header-library-invite-copy[data-tooltip]::after {
  content: attr(data-tooltip);
  position: absolute;
  top: calc(100% + 9px);
  left: 50%;
  transform: translate(-50%, -4px);
  padding: 0.3rem 0.58rem;
  border-radius: 6px;
  background: var(--abh-card-2, #22333e);
  border: 1px solid rgba(244, 193, 90, 0.35);
  color: var(--abh-text, #eef4f8);
  font-size: 0.68rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  line-height: 1.2;
  white-space: nowrap;
  box-shadow: 0 8px 20px rgba(0, 0, 0, 0.5);
  opacity: 0;
  visibility: hidden;
  pointer-events: none;
  transition: opacity 0.14s ease, transform 0.14s ease;
  z-index: 620;
}
.header-library-invite-copy[data-tooltip]::before {
  content: "";
  position: absolute;
  top: calc(100% + 4px);
  left: 50%;
  width: 9px;
  height: 9px;
  transform: translate(-50%, -4px) rotate(45deg);
  background: var(--abh-card-2, #22333e);
  border-left: 1px solid rgba(244, 193, 90, 0.35);
  border-top: 1px solid rgba(244, 193, 90, 0.35);
  opacity: 0;
  visibility: hidden;
  pointer-events: none;
  transition: opacity 0.14s ease, transform 0.14s ease;
  z-index: 619;
}
.header-library-invite-copy[data-tooltip]:hover::after,
.header-library-invite-copy[data-tooltip]:focus-visible::after {
  opacity: 1;
  visibility: visible;
  transform: translate(-50%, 0);
}
.header-library-invite-copy[data-tooltip]:hover::before,
.header-library-invite-copy[data-tooltip]:focus-visible::before {
  opacity: 1;
  visibility: visible;
  transform: translate(-50%, 0) rotate(45deg);
}
CSS;
		wp_register_style( "abh-header-tooltip", false, array(), null );
		wp_enqueue_style( "abh-header-tooltip" );
		wp_add_inline_style( "abh-header-tooltip", $css );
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
				"label" => "Watchlist",
				// The watchlist link lives in the drawer, so the row is kept and
				// pinned to the top rather than stripped.
				"hide"  => false,
			)
		);
		$signout = is_user_logged_in()
			? wp_json_encode(
				array(
					"url"   => abh_nav_script_url( wp_logout_url( home_url( "/" ) ) ),
					"label" => "Sign out",
				)
			)
			: "null";
		$admin_items = array();
		foreach ( abh_nav_admin_menu_items() as $link ) {
			$link["url"]   = abh_nav_script_url( $link["url"] );
			$admin_items[] = $link;
		}
		$admin   = ( function_exists( "abh_user_can_use_wp_admin" ) && abh_user_can_use_wp_admin() )
			? wp_json_encode(
				array(
					"label" => "Admin",
					"items" => $admin_items,
				)
			)
			: "null";
		$js      = <<<'JS'
jQuery(function ($) {
  function abhMakeLibraryItem(href, label) {
    var li = document.createElement("li");
    li.className = "abh-mobile-library";
    var a = document.createElement("a");
    a.href = href;
    a.setAttribute("data-abh-library", "1");
    a.textContent = label;
    a.style.color = "#F4C15A";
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
        (a.textContent || "").replace(/\s+/g, " ").trim() === "Watchlist";
      if (isLib) found.push(li);
    });
    if (window.abhLibraryNav && window.abhLibraryNav.hide) {
      for (var h = 0; h < found.length; h++) {
        found[h].parentNode.removeChild(found[h]);
      }
      return;
    }

    var href = (window.abhLibraryNav && window.abhLibraryNav.url) || "";
    var label = (window.abhLibraryNav && window.abhLibraryNav.label) || "Watchlist";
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
      a.style.color = "#F4C15A";
      a.style.fontWeight = "700";
      if (href) a.setAttribute("href", href);
      if (!(a.textContent || "").trim()) a.textContent = label;
    }
    item.classList.add("abh-mobile-library");

    if (drawer.firstElementChild !== item) {
      drawer.insertBefore(item, drawer.firstElementChild);
    }
  }

  function abhEnsureMobileAdmin() {
    var nav = window.abhAdminNav;
    if (!nav || !nav.items || !nav.items.length) return;
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;

    Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var label = (a.textContent || "").replace(/\s+/g, " ").trim();
      // "Shots" is the legacy label for the movie list drawer entry.
      if (a.getAttribute("data-abh-admin") === "1" || a.getAttribute("data-abh-shots") === "1" || label === "ABH Movies" || label === "Shots" || label === "Admin") {
        li.parentNode.removeChild(li);
      }
    });

    var item = document.createElement("li");
    var a = document.createElement("a");
    a.href = "#";
    a.setAttribute("data-abh-admin", "1");
    a.setAttribute("data-abh-parent", "1");
    a.setAttribute("aria-expanded", "false");
    a.textContent = nav.label || "Admin";
    item.appendChild(a);
    var sub = document.createElement("ul");
    nav.items.forEach(function (row) {
      var li = document.createElement("li");
      var link = document.createElement("a");
      link.href = row.url;
      link.textContent = row.label || "";
      if (row.key === "edit-writeup") link.setAttribute("data-abh-edit-writeup", "1");
      if (row.key === "edit-movie") link.setAttribute("data-abh-edit-movie", "1");
      if (row.key === "edit-page") link.setAttribute("data-abh-edit-page", "1");
      if (row.key === "edit-post") link.setAttribute("data-abh-edit-post", "1");
      if (row.key === "shots") link.setAttribute("data-abh-shots", "1");
      if (row.key === "signout") link.setAttribute("data-abh-signout", "1");
      li.appendChild(link);
      sub.appendChild(li);
    });
    item.appendChild(sub);
    sub.style.display = "none";
    drawer.appendChild(item);
  }

  function abhEnsureMobileSignOut() {
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;
    if (window.abhAdminNav && window.abhAdminNav.items && window.abhAdminNav.items.length) {
      Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
        if (li.nodeType !== 1) return;
        var a = li.querySelector(":scope > a");
        if (!a) return;
        var label = (a.textContent || "").replace(/\s+/g, " ").trim();
        if (a.getAttribute("data-abh-signout") === "1" || label === "Sign out") {
          li.parentNode.removeChild(li);
        }
      });
      return;
    }
    var nav = window.abhSignOutNav;
    if (!nav || !nav.url) return;

    var found = [];
    Array.prototype.forEach.call(drawer.children, function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var label = (a.textContent || "").replace(/\s+/g, " ").trim();
      if (a.getAttribute("data-abh-signout") === "1" || label === "Sign out") {
        found.push(li);
      }
    });

    var item = found[0] || null;
    for (var i = 1; i < found.length; i++) {
      found[i].parentNode.removeChild(found[i]);
    }
    if (!item) {
      item = document.createElement("li");
      var a = document.createElement("a");
      a.href = nav.url;
      a.setAttribute("data-abh-signout", "1");
      a.textContent = nav.label || "Sign out";
      item.appendChild(a);
    } else {
      var link = item.querySelector(":scope > a") || item.querySelector("a");
      if (link) {
        link.setAttribute("data-abh-signout", "1");
        link.setAttribute("href", nav.url);
        if (!(link.textContent || "").trim()) {
          link.textContent = nav.label || "Sign out";
        }
      }
    }
    if (drawer.lastElementChild !== item) {
      drawer.appendChild(item);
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
    abhEnsureMobileAdmin();
    abhEnsureMobileSignOut();
    abhMobileSubmenus();
  }

  $(document).on("click", ".abh-header-admin-toggle", function (e) {
    e.preventDefault();
    e.stopPropagation();
    var $wrap = $(this).closest(".abh-header-admin");
    var open = !$wrap.hasClass("is-open");
    $(".abh-header-admin").removeClass("is-open").find(".abh-header-admin-toggle").attr("aria-expanded", "false");
    if (open) {
      $wrap.addClass("is-open");
      $(this).attr("aria-expanded", "true");
    }
  });
  $(document).on("click", function (e) {
    if (!$(e.target).closest(".abh-header-admin").length) {
      $(".abh-header-admin").removeClass("is-open").find(".abh-header-admin-toggle").attr("aria-expanded", "false");
    }
  });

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
		$boot   = "window.abhLibraryNav=" . $config . ";window.abhSignOutNav=" . $signout . ";window.abhAdminNav=" . $admin . ";";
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
