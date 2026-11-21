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

/**
 * Which library section the header menu should name, if any.
 *
 * @return string watchlist, watchlog, collection, missing, or empty.
 */
function abh_header_library_section() {
	if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
		return '';
	}
	if ( function_exists( 'abh_library_is_collection_view' ) && abh_library_is_collection_view() ) {
		return 'collection';
	}
	if ( function_exists( 'abh_library_is_missing_view' ) && abh_library_is_missing_view() ) {
		return 'missing';
	}
	if ( function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view() ) {
		return 'watchlog';
	}
	return 'watchlist';
}

function abh_header_account_icon() {
	return '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="8.15" fill="none" stroke="currentColor" stroke-width="1.7"/><circle cx="10" cy="7.5" r="2.45" fill="none" stroke="currentColor" stroke-width="1.7"/><path fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" d="M5.15 15.15c1.15-2.15 2.7-3.15 4.85-3.15s3.7 1 4.85 3.15"/></svg>';
}

function abh_render_header_account_menu() {
	$user = wp_get_current_user();
	if ( ! ( $user instanceof WP_User ) || $user->ID < 1 ) {
		return;
	}
	$name = trim( (string) $user->display_name );
	if ( $name === '' || ( function_exists( 'abh_profile_nicename_looks_like_email' ) && abh_profile_nicename_looks_like_email( $name ) ) ) {
		$name = trim( (string) $user->user_nicename );
	}
	if ( $name === '' ) {
		$name = (string) $user->user_login;
	}
	$short = $name;
	if ( preg_match( '/^(\S+)/u', $name, $m ) ) {
		$short = $m[1];
	}
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $short ) > 12 ) {
		$short = mb_substr( $short, 0, 10 );
	} elseif ( strlen( $short ) > 12 ) {
		$short = substr( $short, 0, 10 );
	}
	$items = array();
	if ( function_exists( 'abh_collection_enabled' ) && abh_collection_enabled() ) {
		if ( function_exists( 'abh_collection_url' ) ) {
			$items['collection'] = array( abh_collection_url(), 'Collection' );
		}
		if ( function_exists( 'abh_missing_editions_url' ) ) {
			$items['missing'] = array( abh_missing_editions_url(), 'Missing editions' );
		}
	}
	if ( function_exists( 'abh_library_services_url' ) ) {
		$items['services'] = array( abh_library_services_url(), 'Your services' );
	}
	if ( function_exists( 'abh_profile_url' ) ) {
		$items['profile'] = array( abh_profile_url( $user ), 'Profile' );
	}
	$admin = array();
	if ( function_exists( 'abh_user_can_use_wp_admin' ) && abh_user_can_use_wp_admin() && function_exists( 'abh_nav_admin_links' ) ) {
		$admin = abh_nav_admin_links();
	}
	echo '<div class="header-account-menu">';
	echo '<details class="abh-browse-menu header-library-menu" name="abh-header-menus">';
	echo '<summary aria-label="Account menu for ' . esc_attr( $name ) . '">';
	echo '<span class="header-account-trigger" aria-hidden="true">' . abh_header_account_icon() . '</span>';
	echo '<span class="header-account-name" title="' . esc_attr( $name ) . '">' . esc_html( $short ) . '</span>';
	echo '</summary><ul>';
	echo '<li class="header-account-who"><span>' . get_avatar( $user->ID, 32, '', $name, array( 'class' => 'header-account-avatar' ) ) . '<span class="header-account-who-name">' . esc_html( $name ) . '</span></span></li>';
	foreach ( $items as $item ) {
		echo '<li><a href="' . esc_url( $item[0] ) . '">' . esc_html( $item[1] ) . '</a></li>';
	}
	$admin_first = true;
	foreach ( $admin as $link ) {
		$class = 'header-account-admin';
		if ( $admin_first ) {
			$class .= ' header-account-admin-first';
			$admin_first = false;
		}
		if ( strpos( (string) $link['key'], 'edit-' ) === 0 ) {
			$class .= ' header-account-admin-edit';
		}
		echo '<li class="' . esc_attr( $class ) . '"><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a></li>';
	}
	echo '<li class="header-account-signout"><a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">Sign out</a></li>';
	echo '</ul></details></div>';
}

function abh_render_header_library_invite() {
	if ( ! abh_header_shows_library_invite() ) {
		return;
	}
	$abh_library = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : ( function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' ) );
	if ( ! is_user_logged_in() ) {
		$abh_register   = get_permalink( 2112 );
		$abh_invite_url = $abh_register ? add_query_arg( 'redirect_to', rawurlencode( $abh_library ), $abh_register ) : wp_registration_url();
		$abh_signin_url = wp_login_url( $abh_library );
	}
	?>
	<div class="header-library-invite-dock">
		<div class="header-library-invite<?php echo is_user_logged_in() ? ' is-logged-in' : ''; ?>">
			<button type="button" class="iot-menu-left-open" aria-label="Open menu"><span class="dashicons dashicons-menu"></span></button>
			<?php if ( function_exists( 'abh_header_combo_search_markup' ) ) : ?>
			<div class="header-library-invite-search">
				<?php echo abh_header_combo_search_markup(); ?>
			</div>
			<?php endif; ?>
			<?php if ( is_user_logged_in() ) : ?>
			<span class="header-library-invite-sep header-library-invite-sep-account" aria-hidden="true"></span>
			<?php abh_render_header_account_menu(); ?>
			<?php endif; ?>
			<?php if ( ! is_user_logged_in() ) : ?>
			<span class="header-library-invite-sep" aria-hidden="true"></span>
			<a class="header-library-invite-signin" href="<?php echo esc_url( $abh_signin_url ); ?>">Sign in</a>
			<a class="header-library-invite-action" href="<?php echo esc_url( $abh_invite_url ); ?>">Join free</a>
			<?php endif; ?>
		</div>
		<?php if ( is_user_logged_in() && function_exists( 'abh_loop_nav_markup' ) ) : ?>
			<?php
			echo abh_loop_nav_markup(
				array(
					'class' => 'abh-header-loop-nav',
				)
			);
			?>
		<?php endif; ?>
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
	// The Library is not a menu row any more: the header invite box's bookmark
	// (a member) or sign-in action (a guest) is the single way to it, so the
	// library page leaves the trigger on the bare "All" that any non-category
	// page (About, a journal entry, …) produces instead of naming a category
	// the menu no longer lists.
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
	echo '<details class="abh-browse-menu" name="abh-header-menus">';
	// The trigger names the category you are on. A selected category carries
	// that gold; only the bare "All" home label stays white, because All is the
	// unfiltered listing rather than a chosen category.
	$current_shelf = ( $label !== 'All' );
	echo '<summary' . ( $current_shelf ? ' class="is-current"' : '' ) . '>' . esc_html( $label ) . '</summary>';
	echo '<ul>';
	// "All" is the home listing, not a selection, so it never carries the gold
	// "you are here" ink that the current category does.
	echo '<li><a href="' . esc_url( $home ) . '">All</a></li>';
	foreach ( $browse as $item ) {
		$cur = ( $label !== 'All' && strcasecmp( abh_nav_item_title( $item ), $label ) === 0 );
		echo '<li' . ( $cur ? ' class="is-current"' : '' ) . '><a href="' . esc_url( $item->url ) . '">' . esc_html( abh_nav_item_title( $item ) ) . '</a></li>';
	}
	// No Library row: the header invite box's bookmark (a member) or sign-in
	// action (a guest) is the single way there.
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
		$collection_off = function_exists( 'abh_collection_enabled' ) && ! abh_collection_enabled();
		foreach ( $items as $item ) {
			if ( abh_nav_is_library_item( $item ) || abh_nav_is_auth_item( $item ) ) {
				continue;
			}
			$title = abh_nav_item_title( $item );
			if ( $collection_off && in_array( strtolower( $title ), array( 'collection', 'my collection', 'missing editions' ), true ) ) {
				continue;
			}
			$id     = (int) $item->ID;
			$parent = (int) $item->menu_item_parent;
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
				"My Movies",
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
 * Sign In for the top promo bar, or the member's account menu once signed in.
 */
function abh_render_header_account( $login_redirect = "" ) {
	if ( is_page( "register" ) || is_page( 2112 ) ) {
		return;
	}
	// Signed-in and signed-out account actions both live on the gold search bar.
}

/**
 * Magazinely's mobile drawer clones #primary-menu and strips id/class from
 * every li/a. Tag the Library row / parent items with data attributes that
 * survive the clone, pin the Library row to the top, and accordion nested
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
		echo '<template id="abh-mobile-library-item"><li class="abh-mobile-library"><a href="' . esc_url( $url ) . '" data-abh-library="1">My Movies</a></li></template>';
	},
	5
);

/**
 * Magazinely pins #iot-menu-left at top:0. With the WP admin bar the first
 * drawer item (the Library row) sits underneath it and looks "missing".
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
.iot-menu-left-ul a[data-abh-signout="1"],
.iot-menu-left-ul a[data-abh-profile="1"],
.iot-menu-left-ul a[data-abh-services="1"],
.iot-menu-left-ul a[data-abh-account="1"] {
  display: block !important;
}
@media screen and (max-width: 63.9375em) {
  .header-library-invite .header-account-menu {
    display: flex !important;
  }
  .header-library-invite .header-account-menu summary {
    padding-right: 12px;
  }
}
.header-library-invite-dock{
  display:flex;
  flex-direction:column;
  align-items:stretch;
  gap:8px;
}
.abh-front-page .header-library-invite-dock{
  gap:4px;
}
.abh-header-loop-nav{
  display:flex!important;
  flex-wrap:wrap;
  justify-content:center;
  align-items:center;
  gap:.4rem 1.1rem;
  width:100%;
  margin:0;
  padding:2px 8px 10px;
  list-style:none;
  box-sizing:border-box;
}
.abh-front-page .abh-header-loop-nav{
  padding:0 8px 8px;
}
.abh-header-loop-nav .abh-loop-nav-path,
.abh-header-loop-nav .abh-loop-nav-notes{display:inline-flex;flex-wrap:wrap;align-items:center;}
.abh-header-loop-nav .abh-loop-nav-path{gap:.45rem 1.05rem;}
.abh-header-loop-nav .abh-loop-nav-notes{gap:.45rem 1.05rem;padding-left:1.05rem;border-left:1px solid rgba(238,244,248,.22);}
.abh-header-loop-nav a{display:inline-flex!important;align-items:center;gap:.42rem;font-size:.78rem;font-weight:600;color:#eef4f8;text-decoration:none;white-space:nowrap;}
.abh-header-loop-nav a .abh-library-action-svg,
.abh-header-loop-nav a .library-view-icon{width:20px;height:20px;flex:0 0 20px;color:#eef4f8;}
.abh-header-loop-nav a .library-view-icon-mask{background:#eef4f8;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain;}
.abh-header-loop-nav a:hover,
.abh-header-loop-nav a:focus,
.abh-header-loop-nav a.is-current{color:#eef4f8;outline:none;}
.abh-header-loop-nav a:hover .abh-library-action-svg,
.abh-header-loop-nav a:focus .abh-library-action-svg,
.abh-header-loop-nav a.is-current .abh-library-action-svg{color:#F4C15A;}
.abh-header-loop-nav a:hover .library-view-icon-mask,
.abh-header-loop-nav a:focus .library-view-icon-mask,
.abh-header-loop-nav a.is-current .library-view-icon-mask{background:#F4C15A;}
.abh-header-loop-nav .abh-loop-nav-count{font-weight:600;opacity:.72;}
.navigation-outer-wrapper .nav-bar-inner{align-items:stretch;}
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
				"label" => "My Movies",
				// Loop nav is the trip to the library, so the off-canvas
				// drawer's cloned row is stripped rather than pinned.
				"hide"  => true,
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
		$account_nav = array();
		if ( is_user_logged_in() && function_exists( "abh_library_services_url" ) ) {
			$account_nav[] = array(
				"key"   => "services",
				"url"   => abh_nav_script_url( abh_library_services_url() ),
				"label" => "Your services",
			);
		}
		if ( is_user_logged_in() && function_exists( "abh_profile_url" ) ) {
			$account_nav[] = array(
				"key"   => "profile",
				"url"   => abh_nav_script_url( abh_profile_url( wp_get_current_user() ) ),
				"label" => "Profile",
			);
		}
		$account = $account_nav ? wp_json_encode( $account_nav ) : "null";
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
        (a.textContent || "").replace(/\s+/g, " ").trim() === "Library" ||
        (a.textContent || "").replace(/\s+/g, " ").trim() === "My Movies";
      if (isLib) found.push(li);
    });
    if (window.abhLibraryNav && window.abhLibraryNav.hide) {
      for (var h = 0; h < found.length; h++) {
        found[h].parentNode.removeChild(found[h]);
      }
      return;
    }

    var href = (window.abhLibraryNav && window.abhLibraryNav.url) || "";
    var label = (window.abhLibraryNav && window.abhLibraryNav.label) || "My Movies";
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

  function abhEnsureMobileAccount() {
    var items = window.abhAccountNav;
    if (!items || !items.length) return;
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;
    Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (a && (a.getAttribute("data-abh-profile") === "1" || a.getAttribute("data-abh-services") === "1" || a.getAttribute("data-abh-account") === "1")) li.parentNode.removeChild(li);
    });
    var signout = null;
    Array.prototype.forEach.call(drawer.children, function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (a && a.getAttribute("data-abh-signout") === "1") signout = li;
    });
    items.forEach(function (row) {
      var item = document.createElement("li");
      var a = document.createElement("a");
      a.href = row.url;
      a.setAttribute("data-abh-account", "1");
      if (row.key === "profile") a.setAttribute("data-abh-profile", "1");
      if (row.key === "services") a.setAttribute("data-abh-services", "1");
      a.textContent = row.label || "Profile";
      item.appendChild(a);
      if (signout) drawer.insertBefore(item, signout);
      else drawer.appendChild(item);
    });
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
    abhEnsureMobileAccount();
    abhMobileSubmenus();
  }

  // The header menus, the library's sort control and the watch card's country
  // list are all <details> dropdowns. A click anywhere outside an open one folds
  // it away; clicks on its own trigger or rows are left to the browser and their
  // own handlers.
  var abhDropdownSelector = "details.abh-browse-menu, details.abh-search-mode-menu, details.library-sort-menu, details.abh-watch-country-menu";
  $(document).on("click", function (e) {
    if ($(e.target).closest(abhDropdownSelector).length) return;
    $(abhDropdownSelector).filter("[open]").prop("open", false);
  });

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
		$boot   = "window.abhLibraryNav=" . $config . ";window.abhSignOutNav=" . $signout . ";window.abhAdminNav=" . $admin . ";window.abhAccountNav=" . $account . ";";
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

/**
 * Retire the customizer's "My Collection" button.
 *
 * It pointed at /collection/?sort=recent, which the site no longer answers, and
 * the mods belong to the theme this site left behind -- so it was a dead link
 * waiting for the day that theme is previewed again. The library pill in the
 * menu bar is the way in now. Cleared once under a guard option rather than on
 * every request, because the mods are a database row, not a file.
 */
add_action(
	'init',
	function () {
		if ( '1' === (string) get_option( 'abh_header_button_retired' ) ) {
			return;
		}
		$mods = get_option( 'theme_mods_minimalist-blogger-x' );
		if ( is_array( $mods ) ) {
			foreach ( array( 'navigation_large_rightalignedbutton_text', 'navigation_large_rightalignedbutton_link', 'navigation_large_rightalignedbutton_link_targetblank' ) as $key ) {
				unset( $mods[ $key ] );
			}
			update_option( 'theme_mods_minimalist-blogger-x', $mods );
		}
		update_option( 'abh_header_button_retired', '1', false );
	},
	30
);

