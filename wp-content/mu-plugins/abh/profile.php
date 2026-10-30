<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

define( "ABH_FOLLOWS_CAP", 200 );
define( "ABH_PROFILE_MOVIES_PER_PAGE", 24 );
define( "ABH_PROFILE_BIO_MAX", 300 );
define( "ABH_PROFILE_REWRITE_VER", 1 );
define( "ABH_FOLLOWS_DB_VER", 1 );

function abh_social_enabled() {
	return (string) get_option( "abh_social_enabled", "0" ) === "1";
}

function abh_follows_table() {
	global $wpdb;
	return $wpdb->prefix . "abh_follows";
}

function abh_profile_is_public( $user_id ) {
	return (string) get_user_meta( (int) $user_id, "abh_profile_public", true ) === "1";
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
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		return false;
	}
	if ( abh_profile_is_public( $user->ID ) ) {
		return true;
	}
	$viewer_id = (int) $viewer_id;
	if ( ! $viewer_id ) {
		$viewer_id = get_current_user_id();
	}
	return $viewer_id && (int) $user->ID === $viewer_id;
}

function abh_profile_is_owner( $user ) {
	return $user instanceof WP_User && get_current_user_id() && (int) $user->ID === get_current_user_id();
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
	$on = abh_social_enabled();
	if ( $on ) {
		add_rewrite_tag( "%abh_member%", "([^/]+)" );
		add_rewrite_rule( "^members/([^/]+)/page/([0-9]+)/?$", "index.php?abh_member=\$matches[1]&paged=\$matches[2]", "top" );
		add_rewrite_rule( "^members/([^/]+)/?$", "index.php?abh_member=\$matches[1]", "top" );
	}
	$want = $on ? ABH_PROFILE_REWRITE_VER : 0;
	$have = (int) get_option( "abh_profile_rewrite_ver", 0 );
	if ( $have !== $want ) {
		flush_rewrite_rules( false );
		update_option( "abh_profile_rewrite_ver", $want, true );
	}
}

add_action( "init", "abh_profile_install_table", 1 );
add_action( "init", "abh_profile_register_rewrites", 5 );

add_filter(
	"query_vars",
	function ( $vars ) {
		$vars[] = "abh_member";
		return $vars;
	}
);

add_filter(
	"pre_handle_404",
	function ( $handled, $query ) {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return $handled;
		}
		if ( ! abh_social_enabled() || abh_profile_request_slug() === "" ) {
			return $handled;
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
		if ( abh_social_enabled() && abh_profile_is_request() ) {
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
		$user = abh_profile_queried_user();
		if ( ! abh_social_enabled() || ! abh_profile_can_view( $user ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		status_header( 200 );
		if ( ! abh_profile_is_public( $user->ID ) ) {
			nocache_headers();
		}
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
			if ( ! abh_profile_is_public( $user->ID ) ) {
				$classes[] = "abh-profile-preview";
			}
		}
		return $classes;
	}
);

add_action(
	"wp_enqueue_scripts",
	function () {
		if ( ! abh_profile_is_request() || is_404() ) {
			return;
		}
		$css  = "body.abh-profile #secondary,body.abh-profile aside.widget-area{display:none!important}";
		$css .= "body.abh-profile #primary,body.abh-profile #primary.large-8,body.abh-profile #primary.medium-8,body.abh-profile #primary.content-area{width:100%!important;max-width:100%!important;flex:0 0 100%!important;flex-basis:100%!important;float:none!important}";
		$css .= ".abh-profile-movies .movie-grid,.abh-profile-grid{display:grid!important;grid-template-columns:repeat(auto-fill,minmax(160px,1fr))!important;gap:22px;width:100%!important;max-width:100%!important;float:none!important;clear:both}";
		$css .= ".abh-profile-movies .movie-tile,.abh-profile-tile{float:none!important;width:auto!important;max-width:none!important}";
		$css .= ".abh-profile-form{align-items:stretch;max-width:36rem}";
		$css .= ".abh-profile-bio-label,.abh-profile-settings textarea{display:block;width:100%!important;max-width:100%;box-sizing:border-box}";
		$css .= ".abh-profile-settings textarea{min-height:6.5rem}";
		$css .= ".abh-profile-url code{display:inline-block;padding:.15rem .45rem;border-radius:4px;word-break:break-all}";
		wp_register_style( "abh-profile", false, array(), "1.2" );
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
		if ( ! abh_profile_is_public( $user->ID ) ) {
			echo '<meta name="robots" content="noindex,nofollow" />' . "\n";
		}
		echo '<link rel="canonical" href="' . esc_url( abh_profile_url( $user ) ) . '" />' . "\n";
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
	$uid = get_current_user_id();
	if ( ! empty( $_POST["abh_profile_public"] ) ) {
		update_user_meta( $uid, "abh_profile_public", "1" );
	} else {
		update_user_meta( $uid, "abh_profile_public", "0" );
	}
	if ( isset( $_POST["abh_profile_bio"] ) ) {
		update_user_meta( $uid, "abh_profile_bio", abh_profile_sanitize_bio( wp_unslash( $_POST["abh_profile_bio"] ) ) );
	}
	$redirect = wp_get_referer();
	if ( ! $redirect ) {
		$redirect = abh_profile_url( wp_get_current_user() );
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
	if ( $tmdb === "" ) {
		return "";
	}
	if ( function_exists( "abh_movie_post_id_from_tmdb" ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
		if ( $post_id > 0 ) {
			$link = get_permalink( $post_id );
			if ( is_string( $link ) && $link !== "" ) {
				return $link;
			}
		}
	}
	return home_url( user_trailingslashit( "movie/" . $tmdb ) );
}

function abh_profile_stars_markup( $rating, $show_empty = false ) {
	$rating = (float) $rating;
	if ( $rating <= 0 && ! $show_empty ) {
		return "";
	}
	$pct   = $rating <= 0 ? 0 : max( 0, min( 100, ( $rating / 5 ) * 100 ) );
	$stars = function_exists( "abh_star_svg" ) ? str_repeat( abh_star_svg(), 5 ) : "";
	if ( $stars === "" ) {
		return "";
	}
	$aria = $rating <= 0
		? "Not rated"
		: sprintf( "Rated %s out of 5", number_format_i18n( $rating, 1 ) );
	$html  = '<div class="abh-avg-rating abh-profile-stars" role="img" aria-label="' . esc_attr( $aria ) . '">';
	$html .= '<span class="abh-avg-stars"><span class="abh-avg-stars-empty">' . $stars . "</span>";
	$html .= '<span class="abh-avg-stars-fill" style="width:' . esc_attr( (string) $pct ) . '%">' . $stars . "</span></span></div>";
	return $html;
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
		$html .= $href !== "" ? "</a>" : "</span>";
		$html .= '<div class="abh-profile-tile-meta">';
		if ( $href !== "" ) {
			$html .= '<a class="abh-profile-tile-title" href="' . esc_url( $href ) . '">' . esc_html( $label ) . "</a>";
		} else {
			$html .= '<span class="abh-profile-tile-title">' . esc_html( $label ) . "</span>";
		}
		$html .= abh_profile_stars_markup( $row["rating"] );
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
	$me      = wp_get_current_user();
	$public  = abh_profile_is_public( $me->ID );
	$bio     = abh_profile_bio( $me->ID );
	$warn    = abh_profile_nicename_looks_like_email( $me->user_nicename );
	$saved   = isset( $_GET["profile_saved"] );
	$html    = $compact ? '<div class="abh-profile-library-bit">' : '<section class="abh-profile-settings" id="abh-profile-settings">';
	if ( ! $compact ) {
		$html .= "<h2>Profile Settings</h2>";
	}
	if ( $saved ) {
		$html .= '<p class="abh-profile-saved">Saved.</p>';
	}
	$html .= '<form method="post" class="abh-profile-form">';
	$html .= '<input type="hidden" name="abh_profile_save" value="1" />';
	$html .= wp_nonce_field( "abh_profile_save", "abh_profile_nonce", true, false );
	$html .= '<label class="abh-profile-public-label"><input type="checkbox" name="abh_profile_public" value="1"' . checked( $public, true, false ) . " /> Make my profile public</label>";
	if ( $compact ) {
		$html .= '<a class="abh-profile-view-link" href="' . esc_url( abh_profile_url( $me ) ) . '">View Profile</a>';
		$html .= '<button type="submit" class="abh-profile-save">Save</button>';
	} else {
		$html .= '<p class="abh-profile-hint">Profiles are private until you opt in. Others will 404 if this is off.</p>';
		if ( $warn ) {
			$html .= '<p class="abh-profile-warn">Your profile URL looks like an email address. Facebook login sometimes does that. Consider asking an admin to set a public username before you publish.</p>';
		}
		$html .= '<p class="abh-profile-url">Public URL: <code>' . esc_html( abh_profile_url( $me ) ) . "</code></p>";
		$html .= '<label class="abh-profile-bio-label">Short bio <span>(300 characters)</span>';
		$html .= '<textarea name="abh_profile_bio" maxlength="' . (int) ABH_PROFILE_BIO_MAX . '" rows="4">' . esc_textarea( $bio ) . "</textarea></label>";
		$html .= '<button type="submit" class="abh-profile-save">Save Profile</button>';
	}
	$html .= "</form>";
	$html .= $compact ? "</div>" : "</section>";
	return $html;
}

function abh_profile_follow_button( $user ) {
	if ( ! abh_social_enabled() || ! is_user_logged_in() || abh_profile_is_owner( $user ) || ! abh_profile_is_public( $user->ID ) ) {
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
	$following = count( abh_follow_ids( $user->ID, "out" ) );
	$followers = count( abh_follow_ids( $user->ID, "in" ) );
	$name      = $user->display_name !== "" ? $user->display_name : $user->user_nicename;
	$bio       = abh_profile_bio( $user->ID );
	$html      = '<header class="abh-profile-head">';
	$html     .= '<div class="abh-profile-avatar">' . get_avatar( $user->ID, 128, "", $name ) . "</div>";
	$html     .= '<div class="abh-profile-identity">';
	$html     .= '<h1 class="abh-profile-name">' . esc_html( $name ) . "</h1>";
	if ( $bio !== "" ) {
		$html .= '<div class="abh-profile-bio">' . nl2br( esc_html( $bio ) ) . "</div>";
	}
	$html .= '<p class="abh-profile-follows">' . esc_html( (string) $following ) . " following / " . esc_html( (string) $followers ) . " followers</p>";
	if ( function_exists( 'abh_member_contribution_counts' ) ) {
		$contributions = abh_member_contribution_counts( $user->ID );
		$contribution_label = function_exists( 'abh_member_contribution_label' ) ? abh_member_contribution_label( $contributions ) : '';
		if ( $contribution_label !== '' ) {
			$html .= '<p class="abh-profile-follows abh-profile-contributions">' . esc_html( $contribution_label ) . " contributed to the catalog</p>";
		}
	}
	$html .= '<div class="abh-profile-actions">' . abh_profile_follow_button( $user ) . "</div>";
	$html .= "</div></header>";
	return $html;
}

function abh_profile_render() {
	$user = abh_profile_queried_user();
	if ( ! $user ) {
		return "";
	}
	$html = '<div class="abh-profile-wrap" data-ajax="' . esc_url( admin_url( "admin-ajax.php" ) ) . '">';
	if ( abh_profile_is_owner( $user ) && ! abh_profile_is_public( $user->ID ) ) {
		$html .= '<p class="abh-profile-banner">This profile is private. Only you can see this preview. Turn it on below to publish.</p>';
	}
	$html .= abh_profile_head_markup( $user );
	$html .= abh_profile_movies_markup( $user );
	if ( abh_profile_is_owner( $user ) && function_exists( "abh_taste_markup" ) ) {
		// Owner only: the row is derived from private notes, so it is not part of
		// what a visitor to this profile sees. abh_taste_markup() checks again.
		$html .= abh_taste_markup( $user->ID );
	}
	if ( abh_profile_is_owner( $user ) ) {
		$html .= abh_profile_settings_markup( false );
	}
	$html .= "</div>";
	return $html;
}

add_filter(
	"the_content",
	function ( $content ) {
		if ( ! is_user_logged_in() || ! function_exists( "abh_library_pages" ) || ! is_page( abh_library_pages() ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( function_exists( "abh_library_is_entry" ) && abh_library_is_entry() ) {
			return $content;
		}
		if ( function_exists( "abh_library_is_catalog_view" ) && abh_library_is_catalog_view() ) {
			return $content;
		}
		return abh_profile_settings_markup( true ) . $content;
	},
	11
);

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
	if ( ! abh_profile_is_public( $target ) ) {
		abh_profile_follow_error( "That profile is not public.", 403 );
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
		if ( $on !== $was ) {
			update_option( "abh_profile_rewrite_ver", -1, true );
		}
		echo '<div class="updated"><p>Saved.</p></div>';
	}
	$on = abh_social_enabled();
	echo '<div class="wrap">';
	echo "<h1>ABH Social</h1>";
	echo '<form method="post">';
	wp_nonce_field( "abh_social_settings" );
	echo '<table class="form-table" role="presentation"><tr>';
	echo "<th scope=\"row\">Public Profiles</th><td>";
	echo '<label for="abh_social_enabled"><input type="checkbox" id="abh_social_enabled" name="abh_social_enabled" value="1"' . checked( $on, true, false ) . " /> Enable public profiles and follow</label>";
	echo '<p class="description">When off, member profile URLs 404, the Profile nav item is hidden, and follow is disabled. Existing follow data is kept.</p>';
	echo "</td></tr></table>";
	submit_button( "Save changes", "primary", "abh_social_save" );
	echo "</form></div>";
}
