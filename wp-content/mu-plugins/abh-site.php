<?php
/**
 * Plugin Name: ABH site extras
 * Description: Movie CPT, classic editor, recent posts widget, library app, update guards.
 */

if ( ! defined( "ABSPATH" ) ) {
	exit;
}

require_once __DIR__ . "/abh/updates.php";
require_once __DIR__ . "/abh/snippets.php";
require_once __DIR__ . "/abh/domain.php";
require_once __DIR__ . "/abh/admin-access.php";
require_once __DIR__ . "/abh/login-url.php";
require_once __DIR__ . "/abh/login-brand.php";
require_once __DIR__ . "/abh/register.php";
require_once __DIR__ . "/abh/email-verify.php";
require_once __DIR__ . "/abh/google-login.php";
require_once __DIR__ . "/abh/analytics.php";
require_once __DIR__ . "/abh/contact.php";
require_once __DIR__ . "/abh/movie-create.php";
require_once __DIR__ . "/abh/movie-search.php";
require_once __DIR__ . "/abh/search-fields.php";
require_once __DIR__ . "/abh/movie-index.php";
require_once __DIR__ . "/abh/library-store.php";
require_once __DIR__ . "/abh/library.php";
require_once __DIR__ . "/abh/first-run-prompts.php";
require_once __DIR__ . "/abh/library-actions.php";
require_once __DIR__ . "/abh/taste.php";
require_once __DIR__ . "/abh/nav.php";
require_once __DIR__ . "/abh/dark-mode.php";
require_once __DIR__ . "/abh/profile.php";
require_once __DIR__ . "/abh/profile-collage.php";
require_once __DIR__ . "/abh/movie-page.php";
require_once __DIR__ . "/abh/share.php";
require_once __DIR__ . "/abh/justwatch.php";
require_once __DIR__ . "/abh/offers.php";
require_once __DIR__ . "/abh/provider-signups.php";
require_once __DIR__ . "/abh/providers.php";
require_once __DIR__ . "/abh/member-services.php";
require_once __DIR__ . "/abh/beyond.php";
require_once __DIR__ . "/abh/offers-admin.php";
require_once __DIR__ . "/abh/providers-admin.php";
require_once __DIR__ . "/abh/physical-catalogs.php";
require_once __DIR__ . "/abh/ebay.php";
require_once __DIR__ . "/abh/upcmdb.php";
require_once __DIR__ . "/abh/upcitemdb.php";
require_once __DIR__ . "/abh/orbit.php";
require_once __DIR__ . "/abh/orbit-snapshot.php";
require_once __DIR__ . "/abh/amazon.php";
require_once __DIR__ . "/abh/discs.php";
require_once __DIR__ . "/abh/avail.php";
require_once __DIR__ . "/abh/collection.php";
require_once __DIR__ . "/abh/physical-archive.php";
require_once __DIR__ . "/abh/disc-import.php";
require_once __DIR__ . "/abh/movie-ensure.php";
require_once __DIR__ . "/abh/editorial.php";
require_once __DIR__ . "/abh/seo.php";
require_once __DIR__ . "/abh/cache-purge.php";
require_once __DIR__ . "/abh/production-notes.php";
require_once __DIR__ . "/abh/critical-consensus.php";
require_once __DIR__ . "/abh/claude-draft.php";
require_once __DIR__ . "/abh/shelf.php";
require_once __DIR__ . "/abh/picks-reject.php";
require_once __DIR__ . "/abh/writeup-compose.php";
require_once __DIR__ . "/abh/facebook-sync.php";
require_once __DIR__ . "/abh/settings.php";
require_once __DIR__ . "/abh/facebook-publish.php";
require_once __DIR__ . "/abh/facebook-insights.php";
require_once __DIR__ . "/abh/landings.php";
require_once __DIR__ . "/abh/comments.php";
require_once __DIR__ . "/abh/discuss.php";
require_once __DIR__ . "/abh/fb-visit.php";
require_once __DIR__ . "/abh/comment-likes.php";
require_once __DIR__ . "/abh/comment-manage.php";
require_once __DIR__ . "/abh/comment-sort.php";
require_once __DIR__ . "/abh/home-loop.php";
require_once __DIR__ . "/abh/perf.php";
require_once __DIR__ . "/abh/movie-categories.php";
require_once __DIR__ . "/abh/indie-seed.php";
require_once __DIR__ . "/abh/blog-single.php";
require_once __DIR__ . "/abh/rest-api.php";

// Dev-only: the local mail catcher hands wp_mail() back to core so the FPM
// container's mhsendmail reaches Mailhog, and Live has never carried a copy.
// Required only where a deploy put it — a one-file upload of this bootstrap
// must not fatal the target on a module its manifest does not carry.
if ( is_readable( __DIR__ . "/abh/local-mail.php" ) ) {
	require_once __DIR__ . "/abh/local-mail.php";
}

add_action(
	"init",
	function () {
		register_post_type(
			"movie",
			array(
				"labels"              => array(
					"name"          => "ABH Movies",
					"singular_name" => "Movie",
					"menu_name"     => "ABH Movies",
					"all_items"     => "Movie entries",
					"add_new"       => "Add Entry",
					"add_new_item"  => "Add Entry",
				),
				"public"              => true,
				"publicly_queryable"  => true,
				"show_ui"             => true,
				"show_in_nav_menus"   => true,
				"show_in_rest"        => true,
				"exclude_from_search" => true,
				"has_archive"         => false,
				"hierarchical"        => false,
				"capability_type"     => "post",
				"rewrite"             => array(
					"slug"       => "movie",
					"with_front" => true,
				),
				"query_var"           => true,
				"supports"            => array(
					"title",
					"editor",
					"thumbnail",
					"excerpt",
					"trackbacks",
					"custom-fields",
					"comments",
					"revisions",
					"author",
					"page-attributes",
					"post-formats",
				),
				"menu_icon"           => "dashicons-video-alt2",
			)
		);
	},
	0
);

add_filter(
	"get_default_comment_status",
	function ( $status, $post_type, $comment_type ) {
		if ( $post_type === "movie" && $comment_type === "comment" ) {
			return "open";
		}
		return $status;
	},
	10,
	3
);

add_filter( "use_block_editor_for_post", "__return_false", 100 );
add_filter( "use_block_editor_for_post_type", "__return_false", 100 );

class ABH_Recent_Posts_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct(
			"abh_recent_posts",
			"ABH Recent Posts",
			array( "description" => "Recent posts with thumbnails." )
		);
	}

	public function widget( $args, $instance ) {
		$title  = isset( $instance["title"] ) ? $instance["title"] : "Recent Posts";
		$number = isset( $instance["number"] ) ? (int) $instance["number"] : 5;
		$query  = new WP_Query(
			array(
				"post_type"           => "post",
				"post_status"         => "publish",
				"posts_per_page"      => max( 1, min( 10, $number ) ),
				"ignore_sticky_posts" => true,
				"no_found_rows"       => true,
				"post__not_in"        => is_singular() ? array( get_queried_object_id() ) : array(),
			)
		);
		echo $args["before_widget"];
		if ( $title !== "" ) {
			echo $args["before_title"] . esc_html( $title ) . $args["after_title"];
		}
		if ( $query->have_posts() ) {
			echo '<ul class="abh-recent-posts">';
			while ( $query->have_posts() ) {
				$query->the_post();
				echo "<li>";
				echo '<a href="' . esc_url( get_permalink() ) . '">';
				if ( has_post_thumbnail() ) {
					the_post_thumbnail( "thumbnail", array( "alt" => get_the_title() ) );
				}
				echo '<span class="abh-recent-posts-text">' . esc_html( get_the_title() );
				echo '<span class="abh-recent-posts-date">' . esc_html( get_the_date() ) . "</span>";
				echo "</span></a></li>";
			}
			echo "</ul>";
			wp_reset_postdata();
		}
		echo $args["after_widget"];
	}

	public function form( $instance ) {
		$title  = isset( $instance["title"] ) ? $instance["title"] : "Recent Posts";
		$number = isset( $instance["number"] ) ? (int) $instance["number"] : 5;
		echo '<p><label>Title <input class="widefat" name="' . esc_attr( $this->get_field_name( "title" ) ) . '" value="' . esc_attr( $title ) . '" /></label></p>';
		echo '<p><label>Number <input class="tiny-text" type="number" min="1" max="10" name="' . esc_attr( $this->get_field_name( "number" ) ) . '" value="' . esc_attr( (string) $number ) . '" /></label></p>';
	}

	public function update( $new, $old ) {
		return array(
			"title"  => sanitize_text_field( $new["title"] ?? "Recent Posts" ),
			"number" => max( 1, min( 10, (int) ( $new["number"] ?? 5 ) ) ),
		);
	}
}

add_action(
	"widgets_init",
	function () {
		register_widget( "ABH_Recent_Posts_Widget" );
	}
);

add_action(
	"wp_head",
	function () {
		if ( ! is_active_widget( false, false, "abh_recent_posts", true ) ) {
			return;
		}
		echo '<style id="abh-recent-posts">.abh-recent-posts{list-style:none;margin:0;padding:0}.abh-recent-posts li{margin:0 0 12px}.abh-recent-posts a{display:flex;gap:10px;align-items:flex-start;text-decoration:none}.abh-recent-posts img{width:64px;height:64px;object-fit:cover;flex:0 0 64px}.abh-recent-posts-text{display:flex;flex-direction:column;gap:4px;line-height:1.3}.abh-recent-posts-date{font-size:12px;opacity:.7}</style>' . "\n";
	},
	40
);
