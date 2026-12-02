<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

define( "ABH_FOLLOWS_CAP", 200 );
define( "ABH_PROFILE_MOVIES_PER_PAGE", 24 );
// The Activity feed is paged rather than poured onto one screen: this many
// comments and likes per page, then the pager.
define( "ABH_PROFILE_ACTIVITY_PER_PAGE", 20 );
define( "ABH_PROFILE_BIO_MAX", 300 );
define( "ABH_PROFILE_REWRITE_VER", 2 );
define( "ABH_FOLLOWS_DB_VER", 1 );

function abh_social_enabled() {
	return (string) get_option( "abh_social_enabled", "0" ) === "1";
}

function abh_follows_table() {
	global $wpdb;
	return $wpdb->prefix . "abh_follows";
}

function abh_profile_is_public( $user_id ) {
	return abh_profile_can_view( get_userdata( (int) $user_id ) );
}

function abh_profile_show_block( $user_id, $block ) {
	$block = sanitize_key( (string) $block );
	if ( ! in_array( $block, array( "pinboard", "activity", "bio" ), true ) ) {
		return false;
	}
	$raw = get_user_meta( (int) $user_id, "abh_show_" . $block, true );
	if ( $raw === "" || $raw === false ) {
		return true;
	}
	return (string) $raw === "1";
}

function abh_profile_bio( $user_id ) {
	$bio = get_user_meta( (int) $user_id, "abh_profile_bio", true );
	return is_string( $bio ) ? $bio : "";
}

function abh_profile_url( $user ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		return home_url( "/" );
	}
	$slug = trim( (string) $user->user_nicename );
	if ( $slug === "" ) {
		return home_url( "/" );
	}
	return home_url( user_trailingslashit( "members/" . $slug ) );
}

function abh_profile_request_slug() {
	$slug = get_query_var( "abh_member" );
	return is_string( $slug ) ? trim( $slug, "/" ) : "";
}

function abh_profile_is_request() {
	return abh_profile_request_slug() !== "";
}

function abh_profile_queried_user() {
	static $user = null;
	static $done = false;
	if ( $done ) {
		return $user;
	}
	$done = true;
	$slug = abh_profile_request_slug();
	if ( $slug === "" ) {
		return null;
	}
	$found = get_user_by( "slug", $slug );
	$user  = ( $found instanceof WP_User ) ? $found : null;
	return $user;
}

function abh_profile_nicename_looks_like_email( $nicename ) {
	$nicename = (string) $nicename;
	if ( $nicename === "" ) {
		return false;
	}
	if ( strpos( $nicename, "@" ) !== false ) {
		return true;
	}
	return (bool) is_email( $nicename );
}

function abh_profile_can_view( $user, $viewer_id = 0 ) {
	unset( $viewer_id );
	return $user instanceof WP_User && $user->exists();
}

function abh_profile_is_owner( $user ) {
	return $user instanceof WP_User && get_current_user_id() && (int) $user->ID === get_current_user_id();
}

function abh_profile_is_unsaved_preview( $user = null ) {
	if ( ! isset( $_GET["abh_preview"] ) || (string) wp_unslash( $_GET["abh_preview"] ) !== "1" ) {
		return false;
	}
	if ( $user === null ) {
		$user = abh_profile_queried_user();
	}
	return abh_profile_is_owner( $user );
}

function abh_follow_cache_key( $user_id, $which ) {
	return "abh_follows_" . $which . "_" . (int) $user_id;
}

function abh_follow_bust( $user_id ) {
	$user_id = (int) $user_id;
	delete_transient( abh_follow_cache_key( $user_id, "out" ) );
	delete_transient( abh_follow_cache_key( $user_id, "in" ) );
}

function abh_follow_ids( $user_id, $which ) {
	$user_id = (int) $user_id;
	$which   = $which === "in" ? "in" : "out";
	$key     = abh_follow_cache_key( $user_id, $which );
	$cached  = get_transient( $key );
	if ( $cached !== false && is_array( $cached ) ) {
		return array_map( "intval", $cached );
	}
	global $wpdb;
	$table = abh_follows_table();
	if ( $which === "out" ) {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT followed_id FROM {$table} WHERE follower_id = %d ORDER BY created_at DESC", $user_id ) );
	} else {
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT follower_id FROM {$table} WHERE followed_id = %d ORDER BY created_at DESC", $user_id ) );
	}
	$ids = array_values( array_filter( array_map( "intval", (array) $ids ) ) );
	set_transient( $key, $ids, DAY_IN_SECONDS );
	return $ids;
}

function abh_is_following( $follower_id, $followed_id ) {
	$follower_id = (int) $follower_id;
	$followed_id = (int) $followed_id;
	if ( ! $follower_id || ! $followed_id ) {
		return false;
	}
	return in_array( $followed_id, abh_follow_ids( $follower_id, "out" ), true );
}

/**
 * Drops every follow row an account appears in, and clears the cached lists of
 * the people it leaves behind.
 *
 * A follower row would keep a deleted member in someone's follower count, and
 * the lists are cached per user for a day, so the other side of each row has to
 * be busted or the page goes on naming a member who is gone.
 */
function abh_follows_delete_for_user( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return 0;
	}
	$table    = abh_follows_table();
	$affected = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT followed_id FROM {$table} WHERE follower_id = %d
			UNION SELECT follower_id FROM {$table} WHERE followed_id = %d",
			$user_id,
			$user_id
		)
	);
	$deleted  = (int) $wpdb->delete( $table, array( 'follower_id' => $user_id ), array( '%d' ) );
	$deleted += (int) $wpdb->delete( $table, array( 'followed_id' => $user_id ), array( '%d' ) );
	foreach ( (array) $affected as $other ) {
		abh_follow_bust( (int) $other );
	}
	abh_follow_bust( $user_id );
	return $deleted;
}

add_action( 'deleted_user', 'abh_follows_delete_for_user' );
// Multisite reaches its own hook, and only some of its paths fire the other.
add_action( 'wpmu_delete_user', 'abh_follows_delete_for_user' );

/**
 * Sweeps follow rows whose account no longer exists, both directions at once,
 * and busts the lists of whoever is left. Run it on demand:
 *   wp eval 'echo abh_follows_delete_orphan_rows();'
 */
function abh_follows_delete_orphan_rows() {
	global $wpdb;
	$table = abh_follows_table();
	$rows  = $wpdb->get_results(
		"SELECT f.id, f.follower_id, f.followed_id FROM {$table} f
		LEFT JOIN {$wpdb->users} a ON a.ID = f.follower_id
		LEFT JOIN {$wpdb->users} b ON b.ID = f.followed_id
		WHERE f.follower_id < 1 OR f.followed_id < 1 OR a.ID IS NULL OR b.ID IS NULL",
		ARRAY_A
	);
	$deleted = 0;
	foreach ( (array) $rows as $row ) {
		$deleted += (int) $wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
		abh_follow_bust( (int) $row['follower_id'] );
		abh_follow_bust( (int) $row['followed_id'] );
	}
	return $deleted;
}

function abh_profile_install_table() {
	$installed = (int) get_option( "abh_follows_db_ver", 0 );
	if ( $installed >= ABH_FOLLOWS_DB_VER ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . "wp-admin/includes/upgrade.php";
	$table   = abh_follows_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		follower_id bigint(20) unsigned NOT NULL,
		followed_id bigint(20) unsigned NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY follower_followed (follower_id, followed_id),
		KEY followed_idx (followed_id),
		KEY follower_idx (follower_id)
	) {$charset};";
	dbDelta( $sql );
	update_option( "abh_follows_db_ver", ABH_FOLLOWS_DB_VER, true );
}

function abh_profile_register_rewrites() {
	// The route stays registered when public social is off so a member can
	// still open their own profile from the account menu. Visitors 404 in
	// template_redirect until the flag is on.
	add_rewrite_tag( "%abh_member%", "([^/]+)" );
	add_rewrite_rule( "^members/([^/]+)/page/([0-9]+)/?$", "index.php?abh_member=\$matches[1]&paged=\$matches[2]", "top" );
	add_rewrite_rule( "^members/([^/]+)/?$", "index.php?abh_member=\$matches[1]", "top" );
	$have = (int) get_option( "abh_profile_rewrite_ver", 0 );
	if ( $have !== ABH_PROFILE_REWRITE_VER ) {
		flush_rewrite_rules( false );
		update_option( "abh_profile_rewrite_ver", ABH_PROFILE_REWRITE_VER, true );
	}
}

add_action( "init", "abh_profile_install_table", 1 );
add_action( "init", "abh_profile_register_rewrites", 5 );

/**
 * Read /members/{slug}/ off the request path.
 *
 * Kinsta object cache can keep a rewrite_rules option that never picked up
 * extra_rules_top, so Picks already matches on the URI. Profiles do the same.
 *
 * @return array{0:string,1:int} Slug and page number.
 */
function abh_profile_request_path_parts() {
	$path = isset( $_SERVER["REQUEST_URI"] ) ? (string) wp_parse_url( $_SERVER["REQUEST_URI"], PHP_URL_PATH ) : "";
	$path = trim( $path, "/" );
	$home = (string) wp_parse_url( home_url( "/" ), PHP_URL_PATH );
	$home = trim( $home, "/" );
	if ( $home !== "" && ( $path === $home || strpos( $path, $home . "/" ) === 0 ) ) {
		$path = trim( substr( $path, strlen( $home ) ), "/" );
	}
	if ( ! preg_match( "#^members/([^/]+)(?:/page/([0-9]+))?$#", $path, $m ) ) {
		return array( "", 0 );
	}
	return array( rawurldecode( $m[1] ), isset( $m[2] ) ? (int) $m[2] : 0 );
}

add_action(
	"parse_request",
	function ( $wp ) {
		if ( ! $wp instanceof WP ) {
			return;
		}
		list( $slug, $paged ) = abh_profile_request_path_parts();
		if ( $slug === "" ) {
			return;
		}
		$wp->query_vars["abh_member"] = $slug;
		if ( $paged > 1 ) {
			$wp->query_vars["paged"] = $paged;
		}
	},
	0
);

add_filter(
	"query_vars",
	function ( $vars ) {
		$vars[] = "abh_member";
		// The Activity column's pager. Registered rather than only read from
		// $_GET: a public query var is what stops redirect_canonical() from
		// treating /members/slug/?apage=2 as a stray argument to strip.
		$vars[] = "apage";
		return $vars;
	}
);

add_filter(
	"pre_handle_404",
	function ( $handled, $query ) {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return $handled;
		}
		if ( abh_profile_request_slug() === "" ) {
			return $handled;
		}
		if ( ! abh_social_enabled() ) {
			$user = abh_profile_queried_user();
			if ( ! abh_profile_is_owner( $user ) ) {
				return $handled;
			}
		}
		$query->is_404      = false;
		$query->is_home     = false;
		$query->is_page     = false;
		$query->is_singular = false;
		$query->is_archive  = false;
		return true;
	},
	10,
	2
);

add_filter(
	"redirect_canonical",
	function ( $redirect ) {
		if ( abh_profile_is_request() ) {
			return false;
		}
		return $redirect;
	}
);

add_action(
	"template_redirect",
	function () {
		if ( ! abh_profile_is_request() ) {
			return;
		}
		$user  = abh_profile_queried_user();
		$owner = abh_profile_is_owner( $user );
		if ( ( ! abh_social_enabled() && ! $owner ) || ! abh_profile_can_view( $user ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		status_header( 200 );
	},
	0
);

add_filter(
	"template_include",
	function ( $template ) {
		if ( ! abh_profile_is_request() || is_404() ) {
			return $template;
		}
		$path = __DIR__ . "/templates/member-profile.php";
		return file_exists( $path ) ? $path : $template;
	}
);

add_filter(
	"body_class",
	function ( $classes ) {
		if ( ! abh_profile_is_request() || is_404() ) {
			return $classes;
		}
		$user = abh_profile_queried_user();
		if ( ! $user ) {
			return $classes;
		}
		$classes[] = "abh-profile";
		if ( abh_profile_is_owner( $user ) ) {
			$classes[] = "abh-profile-owner";
		}
		if ( abh_profile_is_unsaved_preview( $user ) ) {
			$classes[] = "abh-profile-unsaved-preview";
		}
		return $classes;
	}
);

add_action(
	"wp_enqueue_scripts",
	function () {
		$library_desk = is_user_logged_in()
			&& function_exists( "abh_library_pages" )
			&& is_page( abh_library_pages() )
			&& ! ( function_exists( "abh_library_is_entry" ) && abh_library_is_entry() );
		if ( ( ! abh_profile_is_request() || is_404() ) && ! $library_desk ) {
			return;
		}
		$css  = "body.abh-profile #secondary,body.abh-profile aside.widget-area{display:none!important}";
		$css .= "body.abh-profile #content.grid-x{display:block}";
		$css .= "body.abh-profile #primary,body.abh-profile #primary.large-8,body.abh-profile #primary.medium-8,body.abh-profile #primary.content-area,body.abh-profile #primary.small-12{width:100%!important;max-width:100%!important;flex:0 0 100%!important;flex-basis:100%!important;float:none!important}";
		$css .= ".abh-profile-wrap{display:flex;flex-direction:column;align-items:stretch;width:100%;min-width:0}";
		$css .= ".abh-profile-head,.abh-profile-collage-wrap,.abh-profile-movies,.abh-profile-shelf,.abh-profile-activity,.abh-taste,.abh-profile-settings{width:100%;max-width:100%;min-width:0;flex:0 0 auto}";
		$css .= ".abh-profile-movies .movie-grid,.abh-profile-grid{display:grid!important;grid-template-columns:repeat(auto-fill,minmax(160px,1fr))!important;gap:22px;width:100%!important;max-width:100%!important;float:none!important;clear:both}";
		$css .= ".abh-profile-movies .movie-tile,.abh-profile-tile{float:none!important;width:auto!important;max-width:none!important}";
		$css .= ".abh-library-pins{display:flex;flex-direction:column;align-items:stretch;width:100%;max-width:100%;min-width:0}";
		$css .= ".abh-pinboard-toolbar{--abh-pinboard-control:28px;display:flex;flex-wrap:wrap;align-items:center;gap:.45rem .55rem;margin:0 0 .85rem;min-height:var(--abh-pinboard-control)}";
		$css .= ".abh-library-pins.is-editing .abh-profile-collage-wrap{margin:0 auto 1rem;width:100%;max-width:none;overflow:hidden;border-radius:16px}";
		$css .= ".abh-library-pins.is-editing .abh-profile-collage{width:100%;max-width:none;margin-inline:0}";
		$css .= ".abh-library-pins.is-page .abh-profile-collage-wrap{position:relative;width:100%;max-width:none;aspect-ratio:100/var(--abh-view-h,var(--abh-board-h,38.049));margin:0 auto;border:1px solid rgba(201,140,40,.22);border-radius:16px;overflow:hidden;background:rgba(22,33,41,.12);box-shadow:0 14px 42px rgba(0,0,0,.28)}";
		$css .= ".abh-library-pins.is-page .abh-profile-collage{position:absolute;left:0;top:0;width:100%;max-width:none;aspect-ratio:100/var(--abh-board-h,38.049);border:0;border-radius:0;background:transparent;box-shadow:none;overflow:visible}";
		$css .= ".abh-profile-shelf{--abh-shelf-thumb:112px;--abh-shelf-strip:calc(var(--abh-shelf-thumb) * 1.5 + 2.325rem + 6px);display:grid;grid-template-columns:minmax(0,1fr);grid-template-rows:auto var(--abh-shelf-strip);align-content:start;position:relative;margin:0 0 .4rem;width:100%;max-width:100%;min-width:0}";
		$css .= ".abh-profile-shelf h2.abh-profile-shelf-head{grid-row:1;grid-column:1;display:flex!important;flex-direction:row;flex-wrap:wrap;align-items:center;gap:.5rem .75rem;width:100%!important;max-width:100%;margin:0 0 6px;float:none!important;font-size:1.05rem}";
		$css .= ".abh-profile-shelf-lead{display:inline;margin:0;font-size:.85rem;font-weight:500;color:#5c6f7c;line-height:1.3}";
		$css .= ".abh-profile-shelf-head .abh-profile-shelf-add-selected{margin-left:auto}";
		$css .= "#abh-collage-notice{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:100010;max-width:min(28rem,92vw);margin:0;padding:.7rem 1rem;border-radius:10px;background:#162129;color:#fff;font:600 .9rem/1.35 inherit;box-shadow:0 8px 24px rgba(0,0,0,.35)}";
		$css .= "#abh-collage-notice a{color:#F4C15A;text-decoration:underline;text-underline-offset:2px}";
		$css .= "#abh-collage-notice[hidden]{display:none!important}";
		$css .= ".abh-profile-shelf-list{grid-row:2;grid-column:1;display:flex!important;flex-direction:row!important;flex-wrap:nowrap!important;align-items:flex-start;gap:14px;overflow-x:auto;overflow-y:hidden;padding:0 0 6px;width:100%;box-sizing:border-box;height:var(--abh-shelf-strip);min-height:var(--abh-shelf-strip);scrollbar-gutter:stable;-webkit-overflow-scrolling:touch;scroll-snap-type:x proximity;overscroll-behavior-x:contain}";
		$css .= ".abh-profile-shelf:has(> .abh-profile-shelf-list > .abh-profile-shelf-item.is-still):not(:has(> .abh-profile-shelf-list > .abh-profile-shelf-item:not(.is-still))){--abh-shelf-strip:calc(var(--abh-shelf-thumb) * 9 / 16 + 2.325rem + 6px)}";
		// Out of flow in the same grid cell so unhiding the copy cannot change
		// the strip's row — that jump used to drag the board twenty pixels.
		$css .= ".abh-profile-shelf .abh-profile-empty{grid-row:2;grid-column:1;position:absolute;align-self:center;justify-self:start;margin:0;font-size:.85rem;font-weight:500;line-height:1.3;color:#5c6f7c;pointer-events:none;z-index:1}";
		$css .= ".abh-profile-shelf .abh-profile-empty[hidden]{display:none!important}";
		$css .= ".abh-profile-shelf-item{position:relative;display:flex;flex-direction:column;flex:0 0 var(--abh-shelf-thumb)!important;width:var(--abh-shelf-thumb)!important;min-width:var(--abh-shelf-thumb)!important;max-width:var(--abh-shelf-thumb)!important;float:none!important;margin:0!important;scroll-snap-align:start}";
		$css .= ".abh-profile-shelf-item.is-owner{cursor:grab;touch-action:none;user-select:none}";
		$css .= ".abh-profile-shelf-item.is-owner .abh-profile-shelf-face{cursor:grab}";
		$css .= ".abh-profile-shelf-item.is-dragging,.abh-profile-shelf-item.is-dragging .abh-profile-shelf-face{cursor:grabbing}";
		$css .= ".abh-profile-drag-ghost{position:fixed;z-index:100040;margin:0;padding:0;border:0;border-radius:4px;overflow:hidden;pointer-events:none;box-shadow:0 14px 32px rgba(0,0,0,.45);opacity:.94}";
		$css .= ".abh-profile-drag-ghost img{display:block;width:100%;height:100%;object-fit:cover}";
		$css .= ".abh-profile-shelf-face{cursor:zoom-in}";
		$css .= ".abh-profile-shelf-face,.abh-profile-shelf-face img{display:block;width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:8px;background:#162129}";
		$css .= ".abh-profile-shelf-item.is-still .abh-profile-shelf-face,.abh-profile-shelf-item.is-still .abh-profile-shelf-face img{aspect-ratio:16/9}";
		$css .= ".abh-profile-shelf-title{display:-webkit-box;margin-top:6px;font-size:.78rem;font-weight:600;line-height:1.25;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}";
		$css .= ".abh-profile-shelf-add-selected{appearance:none;-webkit-appearance:none;margin:0;padding:.3rem .8rem;border:1px solid #C98C28;border-radius:999px;background:#2A4657;color:#fff;font:inherit;font-size:.8rem;font-weight:700;cursor:pointer}";
		$css .= ".abh-profile-shelf-add-selected:hover,.abh-profile-shelf-add-selected:focus{background:#1f3442;color:#F4C15A;outline:none}";
		$css .= ".abh-profile-shelf-add-selected[hidden]{display:none!important}";
		$css .= ".abh-profile-shelf-unpin,.abh-profile-shelf-pick{position:absolute;top:6px;margin:0;padding:0;border:0;border-radius:4px;background:#162129;color:#fff;font:inherit;font-size:.65rem;font-weight:700;cursor:pointer}";
		$css .= ".abh-profile-shelf-pick{left:6px;width:18px;height:18px;border-radius:4px;border:2px solid #F4C15A;background:transparent}";
		$css .= ".abh-profile-shelf-item.is-selected .abh-profile-shelf-pick{background:#F4C15A}";
		$css .= ".abh-profile-shelf-item.is-selected .abh-profile-shelf-face{outline:2px solid #F4C15A;outline-offset:2px}";
		$css .= ".abh-profile-shelf-unpin{display:inline-flex;align-items:center;justify-content:center;right:6px;width:18px;height:18px;padding:0;line-height:1;font-size:.85rem}";
		$css .= ".abh-profile-shelf-item.is-dragging{opacity:.45}";
		$css .= ".abh-profile-settings{display:flex;flex-direction:column;align-items:stretch;box-sizing:border-box}";
		$css .= ".abh-profile-form{display:flex;flex-direction:column;align-items:stretch;width:100%;max-width:36rem;min-width:0}";
		$css .= ".abh-profile-bio-label,.abh-profile-settings textarea,.abh-profile-library-bit textarea,.abh-profile-hint,.abh-profile-url{display:block;width:100%!important;max-width:100%;box-sizing:border-box}";
		$css .= ".abh-profile-settings textarea{min-height:6.5rem}";
		$css .= ".abh-profile-url,.abh-profile-url code{overflow-wrap:anywhere;word-break:break-word}";
		$css .= ".abh-profile-url code{display:inline-block;padding:.15rem .45rem;border-radius:4px}";
		$css .= ".abh-profile-collage-wrap{display:flex;flex-direction:column;align-items:stretch;margin:0;width:100%;max-width:100%;min-width:0}";
		$css .= ".abh-profile-collage-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem .7rem;margin:0 0 .65rem}";
		$css .= ".abh-profile-collage-random,.abh-profile-collage-add-all,.abh-profile-collage-shuffle,.abh-profile-collage-clear,.abh-profile-collage-save{appearance:none;-webkit-appearance:none;margin:0;padding:0;border:0;border-radius:0;background:none;color:#8aa0ae;font:inherit;font-size:.85rem;font-weight:600;line-height:1.2;text-decoration:underline;text-underline-offset:3px;cursor:pointer;box-shadow:none}";
		$css .= ".abh-profile-collage-save{margin-left:auto;color:#F4C15A;font-weight:700}";
		$css .= ".abh-profile-collage-random:hover,.abh-profile-collage-add-all:hover,.abh-profile-collage-shuffle:hover,.abh-profile-collage-clear:hover,.abh-profile-collage-save:hover,.abh-profile-collage-random:focus,.abh-profile-collage-add-all:focus,.abh-profile-collage-shuffle:focus,.abh-profile-collage-clear:focus,.abh-profile-collage-save:focus{background:none;color:#D48B1F;outline:none}";
		$css .= ".abh-profile-collage-save:hover,.abh-profile-collage-save:focus{color:#FFD67A}";
		$css .= ".abh-profile-collage-random:disabled,.abh-profile-collage-add-all:disabled,.abh-profile-collage-shuffle:disabled,.abh-profile-collage-clear:disabled,.abh-profile-collage-save:disabled{opacity:.5;cursor:wait}";
		$css .= ".abh-profile-collage-add-all[hidden],.abh-profile-collage-shuffle[hidden]{display:none!important}";
		$css .= ".abh-profile-collage-undo{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;margin:0 .1rem 0 0;padding:0;width:1.15em;height:1.15em;border:0;border-radius:0;background:none;color:#8aa0ae;font-size:.85rem;cursor:pointer;vertical-align:middle}";
		$css .= ".abh-profile-collage-undo svg{display:block;width:100%;height:100%;overflow:visible}";
		$css .= ".abh-profile-collage-undo:hover,.abh-profile-collage-undo:focus{color:#D48B1F;outline:none}";
		$css .= ".abh-profile-collage-undo[hidden]{display:none!important}";
		$css .= ".abh-profile-collage-bar{display:flex!important;flex-direction:row;flex-wrap:wrap;align-items:center;gap:.6rem 1rem;margin:0 0 .75rem;width:100%;min-width:0}";
		$css .= ".abh-profile-preview-tools{display:flex;flex-wrap:wrap;align-items:center;gap:.55rem 1rem;margin:0 0 1.1rem}";
		$css .= ".abh-profile-preview-btn{appearance:none;-webkit-appearance:none;margin:0;padding:.4rem .85rem;border:1px solid #C98C28;border-radius:999px;background:#2A4657;color:#fff;font:inherit;font-size:.85rem;font-weight:700;cursor:pointer}";
		$css .= ".abh-profile-preview-btn:hover,.abh-profile-preview-btn:focus{background:#1f3442;outline:none}";
		$css .= ".abh-profile-preview-note{font-size:.85rem;color:#5c6f7c}";
		$css .= ".abh-profile-unsaved-banner{position:relative;z-index:3;display:flex;flex-wrap:wrap;align-items:center;gap:.55rem .75rem;margin:0 0 1rem;padding:.7rem .95rem;border:1px solid #C98C28;border-radius:10px;background:#F4C15A;color:#162129!important;font-size:.9rem;line-height:1.4}";
		$css .= ".abh-profile-unsaved-banner,.abh-profile-unsaved-banner span,.abh-profile-unsaved-banner strong{color:#162129!important}";
		$css .= ".abh-profile-unsaved-banner strong{font-weight:800;letter-spacing:.02em;text-transform:uppercase}";
		$css .= ".abh-profile-unsaved-copy{flex:1 1 12rem}";
		$css .= ".abh-profile-unsaved-actions{display:flex;flex-wrap:nowrap;align-items:center;gap:.4rem;margin-left:auto}";
		$css .= ".abh-profile-unsaved-save,.abh-profile-unsaved-return{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;min-width:5.5rem;min-height:2.15rem;margin:0;padding:.35rem .95rem;border-radius:999px;font:inherit;font-size:.82rem;font-weight:800;line-height:1;cursor:pointer;text-decoration:none!important}";
		$css .= ".abh-profile-unsaved-save{border:1px solid #162129;background:#162129;color:#F4C15A!important}";
		$css .= ".abh-profile-unsaved-save:hover,.abh-profile-unsaved-save:focus{background:#0b161f;color:#F4C15A!important;outline:none}";
		$css .= ".abh-profile-unsaved-save:disabled{opacity:.6;cursor:wait}";
		$css .= ".abh-profile-unsaved-return,.abh-profile-unsaved-return:visited{border:1px solid #162129;background:#F4C15A;color:#162129!important}";
		$css .= ".abh-profile-unsaved-return:hover,.abh-profile-unsaved-return:focus{background:#162129;color:#F4C15A!important;outline:none}";
		$css .= "body.abh-profile-unsaved-preview .abh-profile-edit-link{display:none}";
		$css .= "body.abh-profile-as-visitor .abh-profile-banner,body.abh-profile-as-visitor .abh-profile-collage-bar,body.abh-profile-as-visitor .abh-profile-collage-picker,body.abh-profile-as-visitor .abh-profile-shelf-lead,body.abh-profile-as-visitor .abh-profile-shelf-unpin,body.abh-profile-as-visitor .abh-profile-shelf-add,body.abh-profile-as-visitor .abh-profile-pin-tools,body.abh-profile-as-visitor .abh-profile-pin-resize,body.abh-profile-as-visitor .abh-taste,body.abh-profile-as-visitor .abh-profile-settings{display:none!important}";
		$css .= "body.abh-profile-as-visitor .abh-profile-preview-note{display:none}";
		$css .= "body.abh-profile-as-visitor .abh-profile-shelf-item.is-owner{cursor:default}";
		$css .= "body.abh-profile-as-visitor .abh-profile-shelf:has(.abh-profile-empty:not([hidden])){display:none}";
		$css .= "body.abh-profile-as-visitor .abh-profile-collage-wrap:not(:has(.abh-profile-pin)){display:none}";
		$css .= ".abh-profile-collage-pin-btn,.abh-profile-collage-picker-close{appearance:none;-webkit-appearance:none;margin:0;padding:.4rem .85rem;border:1px solid #C98C28;border-radius:999px;background:#2A4657;color:#fff;font:inherit;font-size:.85rem;font-weight:700;cursor:pointer}";
		$css .= ".abh-profile-collage-pin-btn:hover,.abh-profile-collage-picker-close:hover{background:#1f3442}";
		$css .= ".abh-profile-collage-hint{flex:1 1 16rem;min-width:12rem;max-width:none;font-size:.85rem;color:#5c6f7c;line-height:1.4;writing-mode:horizontal-tb;white-space:normal}";
		$css .= ".abh-profile-collage-picker{margin:0 0 .85rem;padding:12px;border:1px solid rgba(201,140,40,.45);border-radius:12px;background:rgba(22,33,41,.06)}";
		$css .= ".abh-profile-collage-picker-lead{margin:0 0 8px;font-size:.9rem}";
		$css .= ".abh-profile-collage-picker-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:10px;margin:0 0 10px}";
		$css .= ".abh-profile-collage-choice{display:flex;flex-direction:column;gap:6px;margin:0;padding:0;border:0;background:none;cursor:pointer;text-align:left;color:inherit;font:inherit}";
		$css .= ".abh-profile-collage-choice img{width:100%;aspect-ratio:2/3;object-fit:cover;border-radius:6px;background:#162129}";
		$css .= ".abh-profile-collage-choice span{font-size:.78rem;font-weight:600;line-height:1.25}";
		$css .= ".abh-profile-collage{position:relative;width:100%;max-width:min(100%,42rem);aspect-ratio:100/var(--abh-board-h,38.049);height:auto;min-height:0;margin-inline:auto;box-sizing:border-box;border:1px dashed rgba(201,140,40,.4);border-radius:16px;background:rgba(22,33,41,.12);overflow:hidden}";
		$css .= ".abh-profile-collage:not(.is-editing){border-style:solid;border-color:rgba(201,140,40,.22)}";
		$css .= ".abh-profile-frame{position:absolute;left:0;right:0;z-index:500;box-sizing:border-box;border:2px solid #F4C15A;border-radius:4px;box-shadow:0 0 0 9999px rgba(11,22,32,.28);pointer-events:none}";
		$css .= ".abh-profile-frame-drag{appearance:none;-webkit-appearance:none;position:absolute;left:8px;top:8px;margin:0;padding:.25rem .7rem;border:0;border-radius:6px;background:#F4C15A;color:#162129;font:inherit;font-size:.7rem;font-weight:800;letter-spacing:.02em;cursor:grab;pointer-events:auto;touch-action:none}";
		$css .= ".abh-profile-board-resize{appearance:none;-webkit-appearance:none;position:absolute;right:0;bottom:0;z-index:100001;width:22px;height:22px;margin:0;padding:0;border:0;border-radius:4px 0 12px 0;background:linear-gradient(135deg,transparent 0 46%,#F4C15A 46% 54%,transparent 54% 62%,#F4C15A 62% 70%,transparent 70%);cursor:nwse-resize;pointer-events:auto;touch-action:none}";
		$css .= ".abh-profile-collage:not(.is-editing) .abh-profile-frame,.abh-profile-collage:not(.is-editing) .abh-profile-board-resize{display:none}";
		$css .= ".abh-profile-pin{position:absolute;aspect-ratio:2/3;touch-action:none;user-select:none}";
		$css .= ".abh-profile-pin.is-still{aspect-ratio:16/9}";
		$css .= ".abh-profile-pin-face,.abh-profile-pin-face img{display:block;width:100%;height:100%;object-fit:cover;border-radius:4px;box-shadow:0 8px 22px rgba(0,0,0,.28);color:inherit;text-decoration:none}";
		$css .= ".abh-profile-collage.is-editing .abh-profile-pin{cursor:grab}";
		$css .= ".abh-profile-collage.is-editing .abh-profile-pin-face{pointer-events:none}";
		$css .= "body.abh-profile h1,body.abh-profile h2,body.abh-profile h3,body.abh-profile h4{float:none!important;display:block!important;width:auto!important;max-width:100%;clear:none}";
		$css .= ".abh-profile-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.6rem 1rem;margin:.55rem 0 0;position:relative;z-index:4}";
		$css .= ".abh-profile-hero.has-board .abh-movie-share-toggle,.abh-profile-actions .abh-movie-share-toggle{background:rgba(11,22,32,.35);border-color:rgba(244,193,90,.4);color:#F4C15A;box-shadow:none}";
		$css .= ".abh-profile-hero.has-board .abh-movie-share-toggle:hover,.abh-profile-hero.has-board .abh-movie-share[open] .abh-movie-share-toggle,.abh-profile-actions .abh-movie-share-toggle:hover,.abh-profile-actions .abh-movie-share[open] .abh-movie-share-toggle{background:rgba(244,193,90,.16);border-color:#F4C15A;color:#F4C15A}";
		$css .= ".abh-profile-edit-link{display:inline-block;margin:0;padding:0;border:0;background:none;color:#5c6f7c;text-decoration:underline;text-underline-offset:2px;font-weight:600;font-size:.85rem;white-space:nowrap;writing-mode:horizontal-tb}";
		$css .= ".abh-profile-edit-link:hover,.abh-profile-edit-link:focus{background:none;color:#C98C28}";
		$css .= ".abh-profile-hero.has-board{display:flex;flex-direction:column;align-items:stretch;position:relative;width:100%;margin:0 0 1.75rem;overflow:hidden;border-radius:16px;background:#162129}";
		$css .= ".abh-profile-hero.has-board .abh-profile-collage-wrap{position:relative;z-index:1;width:100%;max-width:none;margin:0;aspect-ratio:100/var(--abh-view-h,38.049);max-height:none;border-radius:0;overflow:hidden;background:#162129}";
		$css .= ".abh-profile-hero.has-board .abh-profile-collage{position:absolute;left:0;top:0;width:100%;max-width:none;height:auto;aspect-ratio:100/var(--abh-board-h,38.049);border:0;border-radius:0;background:transparent;overflow:visible;transform:translateY(calc(var(--abh-frame-y, 0) * -1%))}";
		$css .= ".abh-profile-hero.has-board .abh-profile-head{display:flex!important;flex-direction:row;flex-wrap:nowrap;align-items:center;gap:16px;position:relative;z-index:2;width:100%;max-width:100%;margin:0;padding:14px 18px 16px;float:none!important;background:transparent}";
		$css .= ".abh-profile-hero.has-board .abh-profile-avatar{flex:0 0 auto;float:none!important}";
		$css .= ".abh-profile-hero.has-board .abh-profile-avatar img{width:72px;height:72px;border:0;box-shadow:none}";
		$css .= ".abh-profile-hero.has-board .abh-profile-identity{display:flex;flex:1 1 auto;flex-direction:row;flex-wrap:wrap;align-items:center;gap:.35rem 1rem;min-width:0;float:none!important}";
		$css .= ".abh-profile-hero.has-board .abh-profile-name{margin:0;float:none!important;width:auto!important}";
		$css .= ".abh-profile-hero.has-board .abh-profile-actions{margin:0 0 0 auto;float:none!important;flex:0 0 auto}";
		$css .= ".abh-profile-hero.has-board .abh-profile-pin-face{box-shadow:none}";
		$css .= "@media (max-width:640px){.abh-profile-hero.has-board .abh-profile-avatar img{width:56px;height:56px}.abh-profile-hero.has-board .abh-profile-head{flex-wrap:wrap}}";
		$css .= ".abh-profile-col-side:empty{display:none}";
		$css .= ".abh-profile-columns:has(.abh-profile-col-side:empty){grid-template-columns:minmax(0,1fr)}";
		$css .= ".abh-profile-activity{margin:0 0 1.75rem}";
		$css .= ".abh-profile-activity h2{margin:0 0 8px;font-size:1.2rem}";
		$css .= ".abh-profile-activity-list{list-style:none;margin:0;padding:0}";
		$css .= ".abh-profile-activity-item{margin:0;padding:.7rem 0;border-bottom:1px solid #e7eef2;line-height:1.4}";
		$css .= ".abh-profile-activity-date{display:block;font-size:.75rem;color:#5c6f7c;margin:0 0 .2rem}";
		$css .= ".abh-profile-activity-item a{color:#2A4657;font-weight:600;text-decoration:none}";
		$css .= ".abh-profile-activity-item a:hover,.abh-profile-activity-item a:focus{color:#d48b1f}";
		$css .= ".abh-profile-activity-excerpt{color:#5c6f7c;font-weight:400}";
		$css .= ".abh-profile-columns{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:1.75rem;align-items:start;width:100%;max-width:100%;min-width:0}";
		$css .= ".abh-profile-col{min-width:0}";
		$css .= "@media (max-width:640px){.abh-profile-columns{grid-template-columns:minmax(0,1fr);gap:0}}";
		$css .= ".abh-profile-activity-pages{margin:1rem 0 0}";
		$css .= ".abh-profile-activity-pages .page-numbers{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;list-style:none;margin:0;padding:0}";
		$css .= ".abh-profile-activity-pages .page-numbers li{margin:0;padding:0;list-style:none}";
		$css .= ".abh-profile-activity-pages a.page-numbers,.abh-profile-activity-pages span.page-numbers{display:inline-block;padding:.35rem .7rem;border:1px solid rgba(201,140,40,.45);border-radius:8px;text-decoration:none;line-height:1.2}";
		$css .= ".abh-profile-activity-pages a.page-numbers:hover,.abh-profile-activity-pages a.page-numbers:focus{border-color:#C98C28;background:rgba(201,140,40,.14)}";
		$css .= ".abh-profile-activity-pages span.page-numbers.current{border-color:#C98C28;background:#C98C28;color:#162129;font-weight:700}";
		$css .= ".abh-profile-checks{display:flex;flex-direction:column;gap:.4rem;margin:0 0 .85rem}";
		$css .= ".abh-profile-checks label{display:flex;align-items:center;gap:.45em;margin:0;font-size:.95rem}";
		$css .= ".abh-profile-library-bit .abh-profile-checks label{font-weight:600;color:#eef4f8}";
		$css .= ".abh-profile-library-bit .abh-profile-view-link{color:#F4C15A}";
		$css .= ".abh-profile-library-bit .abh-profile-view-link:hover,.abh-profile-library-bit .abh-profile-view-link:focus{color:#FFD67A}";
		$css .= ".abh-profile-collage-chrome{position:absolute;inset:0;z-index:100000;overflow:hidden;pointer-events:none}";
		$css .= ".abh-profile-collage:not(.is-editing) .abh-profile-collage-chrome{display:none}";
		$css .= ".abh-profile-pin-resize{display:none;position:absolute;right:-5px;bottom:-5px;z-index:3;width:16px;height:16px;padding:0;border:2px solid #fff;border-radius:3px;background:#C98C28;cursor:nwse-resize;pointer-events:auto}";
		$css .= ".abh-profile-pin-resize.is-open{display:block}";
		$css .= ".abh-profile-pin-tools{display:none;position:absolute;left:4px;top:4px;z-index:3;gap:3px;flex-wrap:nowrap;padding:3px;border-radius:8px;background:rgba(11,22,32,.9);box-shadow:0 6px 16px rgba(0,0,0,.4);pointer-events:auto}";
		$css .= ".abh-profile-pin-tools.is-open{display:flex}";
		$css .= ".abh-profile-pin-tools button{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;margin:0;width:26px;height:26px;padding:0;border:0;border-radius:5px;background:#162129;color:#fff;font:inherit;font-size:.85rem;font-weight:700;line-height:1;cursor:pointer}";
		$css .= ".abh-profile-pin-tools svg{display:block;width:14px;height:14px}";
		wp_register_style( "abh-profile", false, array(), "5.9" );
		wp_enqueue_style( "abh-profile" );
		wp_add_inline_style( "abh-profile", $css );
	},
	40
);

add_filter(
	"document_title_parts",
	function ( $parts ) {
		if ( ! abh_profile_is_request() || is_404() ) {
			return $parts;
		}
		$user = abh_profile_queried_user();
		if ( ! $user ) {
			return $parts;
		}
		$parts["title"] = $user->display_name !== "" ? $user->display_name : $user->user_nicename;
		return $parts;
	}
);

add_action(
	"wp_head",
	function () {
		if ( ! abh_profile_is_request() || is_404() ) {
			return;
		}
		$user = abh_profile_queried_user();
		if ( ! $user ) {
			return;
		}
		echo '<link rel="canonical" href="' . esc_url( abh_profile_url( $user ) ) . '" />' . "\n";
		if ( abh_profile_is_unsaved_preview( $user ) ) {
			echo '<meta name="robots" content="noindex,nofollow" />' . "\n";
		}
		$url   = function_exists( 'abh_pinboard_share_url' ) ? abh_pinboard_share_url( $user ) : abh_profile_url( $user );
		$title = function_exists( 'abh_pinboard_share_text' ) ? abh_pinboard_share_text( $user ) : '';
		$img   = function_exists( 'abh_pinboard_share_image' ) ? abh_pinboard_share_image( $user ) : '';
		$site  = get_bloginfo( 'name', 'display' );
		$desc  = sprintf(
			/* translators: %s: site name */
			__( 'A pinboard of films on %s.', 'abh' ),
			$site
		);
		echo '<meta property="og:type" content="profile" />' . "\n";
		if ( $site !== '' ) {
			echo '<meta property="og:site_name" content="' . esc_attr( $site ) . '" />' . "\n";
		}
		if ( $url !== '' ) {
			echo '<meta property="og:url" content="' . esc_url( $url ) . '" />' . "\n";
		}
		if ( $title !== '' ) {
			echo '<meta property="og:title" content="' . esc_attr( $title ) . '" />' . "\n";
			echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
		}
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '" />' . "\n";
		if ( $img !== '' ) {
			echo '<meta property="og:image" content="' . esc_url( $img ) . '" />' . "\n";
			echo '<meta property="og:image:secure_url" content="' . esc_url( $img ) . '" />' . "\n";
			echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
			echo '<meta name="twitter:image" content="' . esc_url( $img ) . '" />' . "\n";
		}
	},
	4
);

function abh_profile_sanitize_bio( $bio ) {
	$bio = sanitize_textarea_field( (string) $bio );
	if ( $bio === "" ) {
		return "";
	}
	$len = function_exists( "mb_strlen" ) ? mb_strlen( $bio ) : strlen( $bio );
	if ( $len <= ABH_PROFILE_BIO_MAX ) {
		return $bio;
	}
	return function_exists( "mb_substr" ) ? mb_substr( $bio, 0, ABH_PROFILE_BIO_MAX ) : substr( $bio, 0, ABH_PROFILE_BIO_MAX );
}

function abh_profile_handle_save() {
	if ( empty( $_POST["abh_profile_save"] ) ) {
		return;
	}
	if ( ! abh_social_enabled() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! isset( $_POST["abh_profile_nonce"] ) || ! wp_verify_nonce( wp_unslash( $_POST["abh_profile_nonce"] ), "abh_profile_save" ) ) {
		return;
	}
	$uid    = get_current_user_id();
	$blocks = array( "pinboard", "activity", "bio" );
	if ( isset( $_POST["abh_profile_blocks"] ) ) {
		$asked  = array_map( "sanitize_key", explode( ",", (string) wp_unslash( $_POST["abh_profile_blocks"] ) ) );
		$blocks = array_values( array_intersect( $blocks, $asked ) );
	}
	foreach ( $blocks as $block ) {
		$on = ! empty( $_POST[ "abh_show_" . $block ] ) ? "1" : "0";
		update_user_meta( $uid, "abh_show_" . $block, $on );
	}
	if ( isset( $_POST["abh_profile_bio"] ) ) {
		update_user_meta( $uid, "abh_profile_bio", abh_profile_sanitize_bio( wp_unslash( $_POST["abh_profile_bio"] ) ) );
	}
	if ( $blocks === array( "pinboard" ) && function_exists( "abh_library_pinboard_url" ) ) {
		$redirect = abh_library_pinboard_url();
	} else {
		$redirect = wp_get_referer();
		if ( ! $redirect ) {
			$redirect = function_exists( "abh_library_listing_url" ) ? abh_library_listing_url() : abh_profile_url( wp_get_current_user() );
		}
	}
	$redirect = add_query_arg( "profile_saved", "1", $redirect );
	wp_safe_redirect( $redirect );
	exit;
}

add_action( "template_redirect", "abh_profile_handle_save", 1 );

function abh_profile_tmdb_from_row( $row ) {
	$tmdb = isset( $row["tmdb"] ) ? preg_replace( "/[^0-9]/", "", (string) $row["tmdb"] ) : "";
	if ( $tmdb !== "" ) {
		return $tmdb;
	}
	$url = isset( $row["url"] ) ? (string) $row["url"] : "";
	if ( function_exists( "abh_tmdb_from_movie_path" ) ) {
		$from = abh_tmdb_from_movie_path( $url );
		if ( $from !== "" ) {
			return $from;
		}
	}
	if ( preg_match( "#/movie/([0-9]+)#", $url, $m ) ) {
		return $m[1];
	}
	return "";
}

function abh_profile_movie_link( $tmdb ) {
	$tmdb = preg_replace( "/[^0-9]/", "", (string) $tmdb );
	if ( $tmdb === "" ) {
		return "";
	}
	$ids = array();
	if ( function_exists( "abh_movie_post_id_from_tmdb" ) ) {
		$id = (int) abh_movie_post_id_from_tmdb( $tmdb );
		if ( $id > 0 ) {
			$ids[] = $id;
		}
	}
	global $wpdb;
	$meta_id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT pm.post_id FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE pm.meta_key = 'cf_tmdb_id' AND pm.meta_value = %s
			AND p.post_type = 'movie' AND p.post_status = 'publish'
			LIMIT 1",
			$tmdb
		)
	);
	if ( $meta_id > 0 ) {
		$ids[] = $meta_id;
	}
	$ids     = array_values( array_unique( array_filter( array_map( "intval", $ids ) ) ) );
	$writeup = 0;
	$any     = 0;
	foreach ( $ids as $id ) {
		if ( ! $any ) {
			$any = $id;
		}
		if ( function_exists( "abh_movie_has_writeup" ) && abh_movie_has_writeup( $id ) ) {
			$writeup = $id;
			break;
		}
	}
	$pick = $writeup ? $writeup : $any;
	if ( $pick ) {
		$link = get_permalink( $pick );
		if ( is_string( $link ) && $link !== "" ) {
			return $link;
		}
	}
	return home_url( user_trailingslashit( "movie/" . $tmdb ) );
}

function abh_profile_movies( $user_id, $paged = 1 ) {
	$user_id = (int) $user_id;
	$paged   = max( 1, (int) $paged );
	$per     = ABH_PROFILE_MOVIES_PER_PAGE;
	if ( ! $user_id || ! function_exists( "abh_library_query" ) ) {
		return array(
			"items" => array(),
			"total" => 0,
			"pages" => 0,
			"paged" => 1,
		);
	}
	$data  = abh_library_query(
		array(
			"user_id"  => $user_id,
			"sort"     => "recent",
			"page"     => $paged,
			"per_page" => $per,
		)
	);
	$items = array();
	foreach ( $data["items"] as $row ) {
		$items[] = array(
			"poster" => isset( $row["poster"] ) ? (string) $row["poster"] : "",
			"title"  => isset( $row["title"] ) ? (string) $row["title"] : "",
			"year"   => isset( $row["year"] ) ? (string) $row["year"] : "",
			"rating" => $row["rating"] ? (string) $row["rating"] : "",
			"tmdb"   => isset( $row["tmdb_id"] ) ? (string) $row["tmdb_id"] : "",
			"url"    => isset( $row["permalink"] ) ? (string) $row["permalink"] : "",
		);
	}
	return array(
		"items" => $items,
		"total" => (int) $data["total"],
		"pages" => (int) $data["pages"],
		"paged" => (int) $data["page"],
	);
}

function abh_profile_movies_markup( $user ) {
	$paged = (int) get_query_var( "paged" );
	if ( $paged < 1 && isset( $_GET["paged"] ) ) {
		$paged = (int) $_GET["paged"];
	}
	$data  = abh_profile_movies( $user->ID, $paged );
	$html  = '<section class="abh-profile-movies" aria-label="Movies">';
	$html .= "<h2>Movies</h2>";
	if ( ! $data["items"] ) {
		$html .= '<p class="abh-profile-empty">No movies in this library yet.</p></section>';
		return $html;
	}
	$html .= '<div class="movie-grid abh-profile-grid">';
	foreach ( $data["items"] as $row ) {
		$title = trim( wp_strip_all_tags( $row["title"] ) );
		$year  = trim( wp_strip_all_tags( $row["year"] ) );
		$label = $title;
		if ( $title !== "" && $year !== "" ) {
			$label = $title . " (" . $year . ")";
		} elseif ( $title === "" ) {
			$label = "Movie";
		}
		$href   = abh_profile_movie_link( $row["tmdb"] );
		$poster = esc_url( $row["poster"] );
		$html  .= '<div class="movie-tile abh-profile-tile">';
		if ( $href !== "" ) {
			$html .= '<a class="poster-link" href="' . esc_url( $href ) . '">';
		} else {
			$html .= '<span class="poster-link">';
		}
		if ( $poster !== "" ) {
			$html .= '<img src="' . $poster . '" alt="' . esc_attr( $label ) . '" loading="lazy" />';
		}
		if ( function_exists( "abh_tmdb_overview_preview_html" ) ) {
			$html .= abh_tmdb_overview_preview_html( 0, isset( $row["tmdb"] ) ? (string) $row["tmdb"] : "" );
		}
		$html .= $href !== "" ? "</a>" : "</span>";
		$html .= '<div class="abh-profile-tile-meta">';
		if ( $href !== "" ) {
			$html .= '<a class="abh-profile-tile-title" href="' . esc_url( $href ) . '">' . esc_html( $label ) . "</a>";
		} else {
			$html .= '<span class="abh-profile-tile-title">' . esc_html( $label ) . "</span>";
		}
		if ( ! empty( $row["loved"] ) || ( isset( $row["rating"] ) && (float) $row["rating"] >= 4 ) ) {
			$html .= '<span class="abh-loved-mark">Loved</span>';
		}
		$html .= "</div></div>";
	}
	$html .= "</div>";
	if ( $data["pages"] > 1 ) {
		$links = paginate_links(
			array(
				"base"      => trailingslashit( abh_profile_url( $user ) ) . "%_%",
				"format"    => "page/%#%/",
				"current"   => max( 1, $data["paged"] ),
				"total"     => $data["pages"],
				"type"      => "list",
				"prev_text" => "Previous",
				"next_text" => "Next",
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-profile-pages" aria-label="Movies pages">' . $links . "</nav>";
		}
	}
	$html .= "</section>";
	return $html;
}

function abh_profile_settings_markup( $compact = false ) {
	if ( ! abh_social_enabled() || ! is_user_logged_in() ) {
		return "";
	}
	$me    = wp_get_current_user();
	$bio   = abh_profile_bio( $me->ID );
	$warn  = abh_profile_nicename_looks_like_email( $me->user_nicename );
	$saved = isset( $_GET["profile_saved"] );
	$html  = $compact ? '<div class="abh-profile-library-bit">' : '<section class="abh-profile-settings" id="abh-profile-settings">';
	if ( ! $compact ) {
		$html .= "<h2>Profile Settings</h2>";
	}
	if ( $saved ) {
		$html .= '<p class="abh-profile-saved">Saved.</p>';
	}
	$html .= '<form method="post" class="abh-profile-form">';
	$html .= '<input type="hidden" name="abh_profile_save" value="1" />';
	$html .= '<input type="hidden" name="abh_profile_blocks" value="' . ( $compact ? "pinboard" : "pinboard,activity,bio" ) . '" />';
	$html .= wp_nonce_field( "abh_profile_save", "abh_profile_nonce", true, false );
	$html .= '<div class="abh-profile-checks">';
	$html .= '<label><input type="checkbox" name="abh_show_pinboard" value="1"' . checked( abh_profile_show_block( $me->ID, "pinboard" ), true, false ) . " /> " . ( $compact ? "Show on profile" : "Show pinboard on my public profile" ) . "</label>";
	if ( ! $compact ) {
		$html .= '<label><input type="checkbox" name="abh_show_activity" value="1"' . checked( abh_profile_show_block( $me->ID, "activity" ), true, false ) . " /> Show activity on my public profile</label>";
		$html .= '<label><input type="checkbox" name="abh_show_bio" value="1"' . checked( abh_profile_show_block( $me->ID, "bio" ), true, false ) . " /> Show bio on my public profile</label>";
	}
	$html .= "</div>";
	if ( ! $compact ) {
		if ( $warn ) {
			$html .= '<p class="abh-profile-warn">Your profile URL looks like an email address. Facebook login sometimes does that. Consider asking an admin to set a public username before you publish.</p>';
		}
		$html .= '<p class="abh-profile-url">Public URL: <code>' . esc_html( abh_profile_url( $me ) ) . "</code></p>";
		$html .= '<label class="abh-profile-bio-label">Short bio <span>(300 characters)</span>';
		$html .= '<textarea name="abh_profile_bio" maxlength="' . (int) ABH_PROFILE_BIO_MAX . '" rows="4">' . esc_textarea( $bio ) . "</textarea></label>";
	}
	$view_url = abh_profile_url( $me );
	if ( $compact ) {
		$view_url = add_query_arg( "abh_preview", "1", $view_url );
	}
	$html .= '<a class="abh-profile-view-link" href="' . esc_url( $view_url ) . '">' . ( $compact ? "Profile Preview" : "View Profile" ) . "</a>";
	if ( ! $compact ) {
		$html .= '<button type="submit" class="abh-profile-save">Save</button>';
	}
	$html .= "</form>";
	$html .= $compact ? "</div>" : "</section>";
	return $html;
}

function abh_profile_follow_button( $user ) {
	if ( ! abh_social_enabled() || ! is_user_logged_in() || abh_profile_is_owner( $user ) ) {
		return "";
	}
	$on    = abh_is_following( get_current_user_id(), $user->ID );
	$label = $on ? "Following" : "Follow";
	$html  = '<button type="button" class="abh-follow-btn' . ( $on ? " is-following" : "" ) . '"';
	$html .= ' data-user="' . (int) $user->ID . '" data-following="' . ( $on ? "1" : "0" ) . '"';
	$html .= ' data-nonce="' . esc_attr( wp_create_nonce( "abh_follow" ) ) . '">';
	$html .= esc_html( $label );
	$html .= "</button>";
	return $html;
}

function abh_profile_head_markup( $user ) {
	$name = $user->display_name !== "" ? $user->display_name : $user->user_nicename;
	$bio  = abh_profile_bio( $user->ID );
	$html = '<header class="abh-profile-head">';
	$html .= '<div class="abh-profile-avatar">' . get_avatar( $user->ID, 128, "", $name ) . "</div>";
	$html .= '<div class="abh-profile-identity">';
	$html .= '<h1 class="abh-profile-name">' . esc_html( $name ) . "</h1>";
	if ( $bio !== "" && abh_profile_show_block( $user->ID, "bio" ) ) {
		$html .= '<div class="abh-profile-bio">' . nl2br( esc_html( $bio ) ) . "</div>";
	}
	$actions = abh_profile_follow_button( $user );
	if ( function_exists( 'abh_profile_show_block' ) && abh_profile_show_block( $user->ID, 'pinboard' ) && function_exists( 'abh_pinboard_share_markup' ) ) {
		$actions .= abh_pinboard_share_markup( $user );
	}
	if ( abh_profile_is_owner( $user ) && function_exists( "abh_library_listing_url" ) ) {
		$edit_href = function_exists( "abh_library_pinboard_edit_url" )
			? abh_library_pinboard_edit_url()
			: ( function_exists( "abh_library_pinboard_url" ) ? abh_library_pinboard_url() : abh_library_listing_url() );
		$actions  .= '<a class="abh-profile-edit-link" href="' . esc_url( $edit_href ) . '">Edit pinboard</a>';
	}
	$html .= '<div class="abh-profile-actions">' . $actions . "</div>";
	$html .= "</div></header>";
	return $html;
}

function abh_profile_activity_items( $user_id, $limit = 30 ) {
	$user_id = (int) $user_id;
	$limit   = max( 1, (int) $limit );
	$items   = array();
	$comments = get_comments(
		array(
			"user_id"  => $user_id,
			"status"   => "approve",
			"type"     => "comment",
			"post_type"=> "movie",
			"number"   => $limit,
			"orderby"  => "comment_date_gmt",
			"order"    => "DESC",
		)
	);
	foreach ( (array) $comments as $comment ) {
		$items[] = array(
			"ts"      => strtotime( $comment->comment_date_gmt . " GMT" ),
			"kind"    => "comment",
			"comment" => $comment,
		);
	}
	if ( function_exists( "abh_comment_likes_table" ) ) {
		global $wpdb;
		$table = abh_comment_likes_table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.comment_id, l.created_at FROM {$table} l
				INNER JOIN {$wpdb->comments} c ON c.comment_ID = l.comment_id AND c.comment_approved = '1'
				INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_type = 'movie' AND p.post_status = 'publish'
				WHERE l.user_id = %d
				ORDER BY l.created_at DESC
				LIMIT %d",
				$user_id,
				$limit
			)
		);
		foreach ( (array) $rows as $row ) {
			$comment = get_comment( (int) $row->comment_id );
			if ( ! $comment ) {
				continue;
			}
			$items[] = array(
				"ts"      => strtotime( $row->created_at . " GMT" ),
				"kind"    => "like",
				"comment" => $comment,
				"date"    => $row->created_at,
			);
		}
	}
	usort(
		$items,
		function ( $a, $b ) {
			return (int) $b["ts"] - (int) $a["ts"];
		}
	);
	return array_slice( $items, 0, $limit );
}

/**
 * How many acts the member's public feed holds: approved comments on published
 * movie writeups, plus their likes on those same comments.
 *
 * The feed is paged, and a page cannot be sliced without a total, so the count
 * is its own query. Likes are counted with the same joins the feed uses, so a
 * like on a comment that was later unapproved or trashed does not inflate the
 * page count past the rows the feed will actually show.
 */
function abh_profile_activity_total( $user_id ) {
	$user_id = (int) $user_id;
	if ( ! $user_id ) {
		return 0;
	}
	$total = (int) get_comments(
		array(
			"user_id"   => $user_id,
			"status"    => "approve",
			"type"      => "comment",
			"post_type" => "movie",
			"count"     => true,
		)
	);
	if ( ! function_exists( "abh_comment_likes_table" ) ) {
		return $total;
	}
	global $wpdb;
	$table = abh_comment_likes_table();
	return $total + (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} l
			INNER JOIN {$wpdb->comments} c ON c.comment_ID = l.comment_id AND c.comment_approved = '1'
			INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_type = 'movie' AND p.post_status = 'publish'
			WHERE l.user_id = %d",
			$user_id
		)
	);
}

/**
 * One page of the feed, shaped like abh_profile_movies() so both lists answer
 * the pager the same way.
 *
 * The feed merges two streams that are ordered separately, but the newest
 * $window acts of the merge can only come from the newest $window comments and
 * the newest $window likes. So the window is what gets fetched, and the page is
 * cut from that -- the whole history never has to be read to show page 50.
 */
function abh_profile_activity( $user_id, $paged = 1 ) {
	$per   = max( 1, (int) ABH_PROFILE_ACTIVITY_PER_PAGE );
	$paged = max( 1, (int) $paged );
	$total = abh_profile_activity_total( $user_id );
	$pages = $total > 0 ? (int) ceil( $total / $per ) : 0;
	if ( $pages > 0 && $paged > $pages ) {
		$paged = $pages;
	}
	$items = abh_profile_activity_items( $user_id, $paged * $per );
	return array(
		"items" => array_slice( $items, ( $paged - 1 ) * $per, $per ),
		"total" => $total,
		"pages" => $pages,
		"paged" => $paged,
	);
}

function abh_profile_activity_markup( $user ) {
	if ( ! ( $user instanceof WP_User ) || ! abh_profile_show_block( $user->ID, "activity" ) ) {
		return "";
	}
	$paged = (int) get_query_var( "apage" );
	if ( $paged < 1 && isset( $_GET["apage"] ) ) {
		$paged = (int) $_GET["apage"];
	}
	$data = abh_profile_activity( $user->ID, $paged );
	if ( ! $data["items"] ) {
		return "";
	}
	$html = '<section class="abh-profile-activity" aria-label="Activity">';
	$html .= "<h2>Activity</h2>";
	$html .= '<ul class="abh-profile-activity-list">';
	foreach ( $data["items"] as $item ) {
		$comment = $item["comment"];
		$title   = get_the_title( (int) $comment->comment_post_ID );
		$href    = get_comment_link( $comment );
		$raw     = ! empty( $item["date"] ) ? $item["date"] : $comment->comment_date;
		$date    = mysql2date( "M j, Y", $raw );
		if ( $item["kind"] === "like" ) {
			$label = "Liked a comment on " . $title;
			$html .= '<li class="abh-profile-activity-item">';
			$html .= '<time class="abh-profile-activity-date" datetime="' . esc_attr( mysql2date( "c", $raw ) ) . '">' . esc_html( $date ) . "</time>";
			$html .= '<a href="' . esc_url( $href ) . '">' . esc_html( $label ) . "</a>";
			$html .= "</li>";
			continue;
		}
		$excerpt = wp_trim_words( wp_strip_all_tags( $comment->comment_content ), 22 );
		$html .= '<li class="abh-profile-activity-item">';
		$html .= '<time class="abh-profile-activity-date" datetime="' . esc_attr( mysql2date( "c", $comment->comment_date ) ) . '">' . esc_html( $date ) . "</time>";
		$html .= '<a href="' . esc_url( $href ) . '">' . esc_html( "Commented on " . $title ) . "</a>";
		if ( $excerpt !== "" ) {
			$html .= ' <span class="abh-profile-activity-excerpt">' . esc_html( $excerpt ) . "</span>";
		}
		$html .= "</li>";
	}
	$html .= "</ul>";
	if ( $data["pages"] > 1 ) {
		$links = paginate_links(
			array(
				// ?apage= rather than /page/: the /page/ rewrite feeds the
				// movies list, and two lists on one screen must not share a page.
				"base"      => esc_url_raw( add_query_arg( array( "apage" => "%#%" ), abh_profile_url( $user ) ) ),
				"format"    => "",
				"current"   => max( 1, $data["paged"] ),
				"total"     => $data["pages"],
				"type"      => "list",
				"prev_text" => "Previous",
				"next_text" => "Next",
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-profile-pages abh-profile-activity-pages" aria-label="Activity pages">' . $links . "</nav>";
		}
	}
	$html .= "</section>";
	return $html;
}

function abh_profile_render() {
	$user = abh_profile_queried_user();
	if ( ! $user ) {
		return "";
	}
	$html = '<div class="abh-profile-wrap" data-ajax="' . esc_url( admin_url( "admin-ajax.php" ) ) . '" data-user="' . (int) $user->ID . '">';
	if ( abh_profile_is_unsaved_preview( $user ) ) {
		$back = function_exists( "abh_library_pinboard_edit_url" ) ? abh_library_pinboard_edit_url() : "";
		$html .= '<div class="abh-profile-unsaved-banner" role="status" data-nonce="' . esc_attr( wp_create_nonce( "abh_profile_collage" ) ) . '">';
		$html .= '<span class="abh-profile-unsaved-copy"><strong>Profile Preview</strong> — This is not saved. Visitors still see your last saved profile.</span>';
		$html .= '<span class="abh-profile-unsaved-actions">';
		$html .= '<button type="button" class="abh-profile-unsaved-save">Save</button>';
		if ( $back ) {
			$html .= '<a class="abh-profile-unsaved-return" href="' . esc_url( $back ) . '">Return</a>';
		}
		$html .= "</span></div>";
	}
	$board = "";
	if ( abh_profile_show_block( $user->ID, "pinboard" ) && function_exists( "abh_profile_collage_markup" ) ) {
		$board = abh_profile_collage_markup( $user, false );
	}
	if ( $board !== "" ) {
		$html .= '<div class="abh-profile-hero has-board">';
		$html .= $board;
		$html .= abh_profile_head_markup( $user );
		$html .= "</div>";
	} else {
		$html .= abh_profile_head_markup( $user );
	}
	// Everything under the banner sits in two columns. The feed takes the left
	// one; the right is held open for what belongs beside it and stays empty
	// until there is something to put there.
	$html .= '<div class="abh-profile-columns">';
	$html .= '<div class="abh-profile-col abh-profile-col-main">';
	$html .= abh_profile_activity_markup( $user );
	$html .= "</div>";
	$html .= '<div class="abh-profile-col abh-profile-col-side"></div>';
	$html .= "</div>";
	$html .= "</div>";
	return $html;
}

function abh_profile_follow_error( $message, $status = 400 ) {
	wp_send_json_error( array( "message" => $message ), $status );
}

function abh_profile_follow_request() {
	if ( ! abh_social_enabled() ) {
		abh_profile_follow_error( "Not found.", 404 );
	}
	if ( ! is_user_logged_in() ) {
		abh_profile_follow_error( "Please sign in.", 401 );
	}
	check_ajax_referer( "abh_follow", "nonce" );
	$follower = get_current_user_id();
	$target   = isset( $_POST["user"] ) ? absint( $_POST["user"] ) : 0;
	$op       = isset( $_POST["op"] ) ? sanitize_key( wp_unslash( $_POST["op"] ) ) : "follow";
	if ( ! $target || ! get_userdata( $target ) ) {
		abh_profile_follow_error( "Not found.", 404 );
	}
	if ( $target === $follower ) {
		abh_profile_follow_error( "You cannot follow yourself." );
	}
	global $wpdb;
	$table = abh_follows_table();
	if ( $op === "unfollow" ) {
		$wpdb->delete(
			$table,
			array(
				"follower_id" => $follower,
				"followed_id" => $target,
			),
			array( "%d", "%d" )
		);
		abh_follow_bust( $follower );
		abh_follow_bust( $target );
		wp_send_json_success(
			array(
				"following" => false,
				"following_count" => count( abh_follow_ids( $target, "out" ) ),
				"follower_count"  => count( abh_follow_ids( $target, "in" ) ),
			)
		);
	}
	if ( abh_is_following( $follower, $target ) ) {
		wp_send_json_success(
			array(
				"following" => true,
				"following_count" => count( abh_follow_ids( $target, "out" ) ),
				"follower_count"  => count( abh_follow_ids( $target, "in" ) ),
			)
		);
	}
	$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE follower_id = %d", $follower ) );
	if ( $n >= ABH_FOLLOWS_CAP ) {
		abh_profile_follow_error( "You can follow at most 200 people." );
	}
	$ok = $wpdb->insert(
		$table,
		array(
			"follower_id" => $follower,
			"followed_id" => $target,
			"created_at"  => current_time( "mysql" ),
		),
		array( "%d", "%d", "%s" )
	);
	if ( $ok === false ) {
		abh_follow_bust( $follower );
		abh_follow_bust( $target );
		if ( abh_is_following( $follower, $target ) ) {
			wp_send_json_success(
				array(
					"following" => true,
					"following_count" => count( abh_follow_ids( $target, "out" ) ),
					"follower_count"  => count( abh_follow_ids( $target, "in" ) ),
				)
			);
		}
		abh_profile_follow_error( "Could not follow." );
	}
	abh_follow_bust( $follower );
	abh_follow_bust( $target );
	wp_send_json_success(
		array(
			"following" => true,
			"following_count" => count( abh_follow_ids( $target, "out" ) ),
			"follower_count"  => count( abh_follow_ids( $target, "in" ) ),
		)
	);
}

add_action( "wp_ajax_abh_follow", "abh_profile_follow_request" );
add_action(
	"wp_ajax_nopriv_abh_follow",
	function () {
		if ( ! abh_social_enabled() ) {
			abh_profile_follow_error( "Not found.", 404 );
		}
		abh_profile_follow_error( "Please sign in.", 401 );
	}
);

add_action(
	"wp_footer",
	function () {
		if ( ! abh_social_enabled() || ! abh_profile_is_request() || is_404() || ! is_user_logged_in() ) {
			return;
		}
		?>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var wrap = document.querySelector(".abh-profile-wrap");
  var ajax = wrap ? wrap.getAttribute("data-ajax") : "";
  if (!ajax) return;
  if (document.body.classList.contains("abh-profile-unsaved-preview")) {
    try {
      var draft = JSON.parse(sessionStorage.getItem("abh_collage_preview") || "null");
      var uid = parseInt(wrap.getAttribute("data-user") || "0", 10) || 0;
      if (draft && (!draft.uid || draft.uid === uid)) {
        var collageWrap = wrap.querySelector(".abh-profile-collage-wrap");
        var collage = collageWrap && collageWrap.querySelector(".abh-profile-collage");
        var boardH = parseFloat(draft.board_h) || 38.049;
        var frameY = parseFloat(draft.frame_y) || 0;
        var coverH = 624 / 1640 * 100;
        if (collageWrap) {
          collageWrap.style.setProperty("--abh-board-h", String(boardH));
          collageWrap.style.setProperty("--abh-frame-y", String(frameY));
          collageWrap.style.setProperty("--abh-view-h", String(Math.min(coverH, boardH)));
        }
        if (collage) {
          Array.prototype.forEach.call(collage.querySelectorAll(".abh-profile-pin"), function (pin) {
            pin.parentNode.removeChild(pin);
          });
          (draft.pins || []).forEach(function (pin) {
            if (!pin || !pin.placed) return;
            var el = document.createElement("div");
            var kind = pin.kind === "still" ? "still" : "poster";
            el.className = "abh-profile-pin" + (kind === "still" ? " is-still" : "");
            el.style.left = (pin.x || 0) + "%";
            el.style.top = (pin.y || 0) + "%";
            el.style.width = (pin.w || 14) + "%";
            el.style.zIndex = String(pin.z || 1);
            var src = pin.poster || pin.src || "";
            var img = document.createElement("img");
            img.src = src;
            img.alt = pin.title || "";
            img.draggable = false;
            var face;
            if (pin.url) {
              face = document.createElement("a");
              face.href = pin.url;
            } else {
              face = document.createElement("div");
            }
            face.className = "abh-profile-pin-face";
            face.appendChild(img);
            el.appendChild(face);
            collage.appendChild(el);
          });
        }
      }
    } catch (err) {}
    var saveBtn = wrap.querySelector(".abh-profile-unsaved-save");
    if (saveBtn) {
      saveBtn.addEventListener("click", function () {
        var raw;
        try { raw = JSON.parse(sessionStorage.getItem("abh_collage_preview") || "null"); } catch (err) { raw = null; }
        if (!raw) return;
        var banner = wrap.querySelector(".abh-profile-unsaved-banner");
        saveBtn.disabled = true;
        var body = new URLSearchParams();
        body.set("action", "abh_profile_collage_save");
        body.set("nonce", (banner && banner.getAttribute("data-nonce")) || "");
        body.set("pins", JSON.stringify(raw.pins || []));
        body.set("frame_y", String(raw.frame_y || 0));
        body.set("board_h", String(raw.board_h || ""));
        fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            saveBtn.disabled = false;
            return;
          }
          try { sessionStorage.removeItem("abh_collage_preview"); } catch (err) {}
          var live = window.location.href.replace(/([?&])abh_preview=1(&|$)/, function (_, pre, end) {
            return end === "&" ? pre : "";
          });
          window.location.href = live.replace(/[?&]$/, "");
        }).catch(function () {
          saveBtn.disabled = false;
        });
      });
    }
  }
  var previewBtn = document.querySelector(".abh-profile-preview-btn");
  if (previewBtn) {
    previewBtn.addEventListener("click", function () {
      var on = document.body.classList.toggle("abh-profile-as-visitor");
      previewBtn.setAttribute("aria-pressed", on ? "true" : "false");
      previewBtn.textContent = on ? "Exit preview" : "Preview";
      var board = document.querySelector(".abh-profile-collage");
      if (board) board.classList.toggle("is-editing", !on);
    });
  }
  document.addEventListener("click", function (e) {
    var btn = e.target.closest(".abh-follow-btn");
    if (!btn) return;
    e.preventDefault();
    if (btn.disabled) return;
    btn.disabled = true;
    var following = btn.getAttribute("data-following") === "1";
    var body = new URLSearchParams();
    body.set("action", "abh_follow");
    body.set("nonce", btn.getAttribute("data-nonce") || "");
    body.set("user", btn.getAttribute("data-user") || "");
    body.set("op", following ? "unfollow" : "follow");
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      btn.disabled = false;
      if (!data || !data.success) return;
      var on = !!(data.data && data.data.following);
      btn.setAttribute("data-following", on ? "1" : "0");
      btn.classList.toggle("is-following", on);
      btn.textContent = on ? "Following" : "Follow";
      var counts = document.querySelector(".abh-profile-follows");
      if (counts && data.data) {
        counts.textContent = (data.data.following_count || 0) + " following / " + (data.data.follower_count || 0) + " followers";
      }
    }).catch(function () {
      btn.disabled = false;
    });
  });
});
</script>
		<?php
	},
	99
);

add_action(
	"admin_menu",
	function () {
		add_options_page(
			"ABH Social",
			"ABH Social",
			"manage_options",
			"abh-social",
			"abh_social_settings_page"
		);
	}
);

function abh_social_settings_page() {
	if ( ! current_user_can( "manage_options" ) ) {
		return;
	}
	if ( isset( $_POST["abh_social_save"] ) && check_admin_referer( "abh_social_settings" ) ) {
		$on  = ! empty( $_POST["abh_social_enabled"] ) ? "1" : "0";
		$was = (string) get_option( "abh_social_enabled", "0" );
		update_option( "abh_social_enabled", $on, true );
		update_option( "abh_social_also_enabled", ! empty( $_POST["abh_social_also_enabled"] ) ? "1" : "0", true );
		if ( $on !== $was ) {
			update_option( "abh_profile_rewrite_ver", -1, true );
		}
		echo '<div class="updated"><p>Saved.</p></div>';
	}
	$on   = abh_social_enabled();
	$also = (string) get_option( "abh_social_also_enabled", "0" ) === "1";
	echo '<div class="wrap">';
	echo "<h1>ABH Social</h1>";
	echo '<form method="post">';
	wp_nonce_field( "abh_social_settings" );
	echo '<table class="form-table" role="presentation"><tr>';
	echo "<th scope=\"row\">Public Profiles</th><td>";
	echo '<label for="abh_social_enabled"><input type="checkbox" id="abh_social_enabled" name="abh_social_enabled" value="1"' . checked( $on, true, false ) . " /> Enable public profiles and follow</label>";
	echo '<p class="description">When off, other members\' profiles 404 and follow is disabled. Your own profile still opens from the account menu. Existing follow data is kept.</p>';
	echo "</td></tr><tr>";
	echo "<th scope=\"row\">Movie page activity</th><td>";
	echo '<label for="abh_social_also_enabled"><input type="checkbox" id="abh_social_also_enabled" name="abh_social_also_enabled" value="1"' . checked( $also, true, false ) . " /> Show who else searched, saved, loved, or discussed a film</label>";
	echo '<p class="description">On a movie page, one latest member for each of those actions, with a link to their profile. Needs public profiles on. Each line shows only the most recent other member.</p>';
	echo "</td></tr></table>";
	submit_button( "Save changes", "primary", "abh_social_save" );
	echo "</form></div>";
}
