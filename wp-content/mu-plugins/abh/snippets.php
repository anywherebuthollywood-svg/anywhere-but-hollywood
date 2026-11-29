<?php
/**
 * Former WPCode Lite snippets moved here so that plugin can stay off.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'use_widgets_block_editor', '__return_false' );

add_filter(
	'wp_nav_menu_items',
	function ( $items, $args ) {
		if ( isset( $args->theme_location ) && $args->theme_location === 'primary' ) {
			$items .= '<li class="menu-context-wrap"><span class="menu-context"></span></li>';
		}
		return $items;
	},
	10,
	2
);

add_filter(
	'wp_nav_menu_objects',
	function ( $items ) {
		foreach ( $items as $item ) {
			if ( (int) $item->ID !== 7990 ) {
				continue;
			}
			if ( is_user_logged_in() ) {
				$item->title = 'Sign out';
				$item->url   = wp_logout_url( home_url( '/' ) );
			} else {
				$item->title = 'Sign in';
				$item->url   = wp_login_url( home_url( '/' ) );
			}
		}
		return $items;
	}
);

add_shortcode(
	'if_get',
	function ( $atts, $content = null ) {
		$atts  = shortcode_atts(
			array(
				'key'    => '',
				'equals' => null,
			),
			$atts,
			'if_get'
		);
		$key   = (string) $atts['key'];
		$value = ( $key !== '' && isset( $_GET[ $key ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		if ( $atts['equals'] !== null ) {
			return ( $value === (string) $atts['equals'] ) ? do_shortcode( $content ) : '';
		}
		return $value !== '' ? do_shortcode( $content ) : '';
	}
);

add_filter(
	'next_post_link',
	function ( $output ) {
		return str_replace( 'Next post', 'Next', $output );
	}
);

add_filter(
	'previous_post_link',
	function ( $output ) {
		return str_replace( 'Previous post', 'Previous', $output );
	}
);

add_action(
	'admin_init',
	function () {
		if ( get_option( 'image_default_link_type' ) !== 'file' ) {
			update_option( 'image_default_link_type', 'file' );
		}
	},
	10
);

add_action(
	'wp_head',
	function () {
		?>
<script id="abh-dominant-colors">
function applyDominantColors() {
	var tiles = document.querySelectorAll(".movie-tile a img");
	tiles.forEach(function (img) {
		img.addEventListener("load", function () {
			try {
				var canvas = document.createElement("canvas");
				var ctx = canvas.getContext("2d");
				canvas.width = 9;
				canvas.height = 9;
				ctx.drawImage(img, 0, 0, 9, 9);
				var data = ctx.getImageData(0, 0, 9, 9).data;
				var r = 0, g = 0, b = 0, count = 0, i;
				for (i = 0; i < data.length; i += 4) {
					r += data[i];
					g += data[i + 1];
					b += data[i + 2];
					count++;
				}
				r = Math.round(r / count);
				g = Math.round(g / count);
				b = Math.round(b / count);
				var parent = img.closest("a");
				if (parent) {
					parent.style.setProperty("--dominant", "rgb(" + r + "," + g + "," + b + ")");
				}
			} catch (e) {}
		});
	});
}
window.addEventListener("load", applyDominantColors);
</script>
		<?php
	},
	50
);

/**
 * Lead of the movie-page writeup, trimmed for a tile hover.
 *
 * Some catalog posts keep a TMDB overview from a different film than the
 * writeup (same English title and year). The overlay is a synopsis, so the
 * page copy wins when it is there. Featured writeup listings do not call this.
 *
 * @param int $post_id
 * @return string
 */
function abh_movie_writeup_preview_text( $post_id ) {
	$post = get_post( (int) $post_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return '';
	}
	$text = trim( wp_strip_all_tags( (string) $post->post_content ) );
	if ( $text === '' ) {
		return '';
	}
	if ( preg_match( '/^.{0,80}\bSummary:\s+/su', $text ) ) {
		$text = trim( (string) preg_replace( '/^.{0,80}\bSummary:\s+/su', '', $text, 1 ) );
	}
	if ( $text === '' ) {
		return '';
	}
	return wp_trim_words( $text, 40, '...' );
}

/**
 * Tile hover preview: writeup lead when the film has one, otherwise stored
 * critic quotes, otherwise TMDB overview. Featured writeup listings (front
 * page, more like this) do not call this.
 */
function abh_tmdb_overview_preview_text( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return '';
	}
	$writeup = abh_movie_writeup_preview_text( $post_id );
	if ( $writeup !== '' ) {
		return $writeup;
	}
	if ( function_exists( 'abh_critical_consensus_preview_text' ) ) {
		$quotes = abh_critical_consensus_preview_text( $post_id );
		if ( $quotes !== '' ) {
			return $quotes;
		}
	}
	$text = trim( wp_strip_all_tags( (string) get_post_meta( $post_id, 'cf_overview', true ) ) );
	if ( $text === '' ) {
		return '';
	}
	return wp_trim_words( $text, 40, '...' );
}

function abh_tmdb_overview_preview_html( $post_id = 0, $tmdb = '' ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 && $tmdb !== '' && function_exists( 'abh_movie_id_if_exists' ) ) {
		$post_id = (int) abh_movie_id_if_exists( $tmdb );
	}
	if ( $post_id < 1 && $tmdb !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
	}
	$text = abh_tmdb_overview_preview_text( $post_id );
	if ( $text === '' ) {
		return '';
	}
	return '<span class="abh-syn-preview"><span class="abh-syn-preview-copy">' . esc_html( $text ) . '</span></span>';
}

add_action(
	'wp_enqueue_scripts',
	function () {
		$css  = '.abh-syn-preview{position:absolute;inset:0;z-index:2;box-sizing:border-box;display:flex;align-items:center;justify-content:center;margin:0;padding:2.4rem .7rem 2.1rem;width:100%;overflow:hidden;background:linear-gradient(180deg,rgba(11,22,32,0) 0%,rgba(11,22,32,.55) 18%,rgba(11,22,32,.9) 38%,rgba(11,22,32,.9) 62%,rgba(11,22,32,.55) 82%,rgba(11,22,32,0) 100%);color:#eef4f8;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .16s ease,visibility .16s ease;}';
		$css .= '.abh-syn-preview-copy{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:5;margin:0;padding:0;max-height:7em;font-size:.88rem!important;font-weight:500;line-height:1.4em!important;overflow:hidden;text-overflow:ellipsis;word-break:normal;overflow-wrap:break-word;hyphens:none;}';
		$css .= '.poster-link:has(.abh-syn-preview),.abh-beyond-mlt-link:has(.abh-syn-preview),.abh-collection-poster:has(.abh-syn-preview){position:relative;overflow:hidden;}';
		$css .= '.poster-link:hover .abh-syn-preview,.poster-link:focus-within .abh-syn-preview,.abh-beyond-mlt-card:hover .abh-syn-preview,.abh-beyond-mlt-card:focus-within .abh-syn-preview,.abh-collection-poster:hover .abh-syn-preview,.abh-collection-poster:focus-within .abh-syn-preview{opacity:1;visibility:visible;}';
		$css .= '.home .abh-syn-preview,.abh-more-like .abh-syn-preview,.abh-recent-discuss .abh-syn-preview,.abh-beyond .abh-syn-preview,.abh-beyond-mlt .abh-syn-preview{display:none!important;}';
		$css .= '.home .abh-taste .abh-syn-preview,.home .abh-shelf.is-picks .abh-syn-preview,.home #abh-picks-modal .abh-syn-preview,.home .abh-front-featured .abh-syn-preview,.home .abh-front-writeup .abh-syn-preview,.abh-featured-page .abh-syn-preview,.abh-taste .abh-syn-preview,#abh-picks-modal .abh-syn-preview,.abh-conjure .abh-syn-preview,#abh-conjure-modal .abh-syn-preview{display:flex!important;}';
		$css .= '.abh-conjure-results .movie-tile:has(.abh-taste-trailer) .abh-syn-preview{opacity:0!important;visibility:hidden!important;}';
		$css .= '.abh-conjure-results .movie-tile:has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview,.abh-conjure-results .movie-tile:has(.abh-taste-trailer):has(.abh-taste-listing-cue:focus-visible) .abh-syn-preview{opacity:1!important;visibility:visible!important;}';
		wp_register_style( 'abh-syn-preview', false, array(), '11' );
		wp_enqueue_style( 'abh-syn-preview' );
		wp_add_inline_style( 'abh-syn-preview', $css );
	},
	30
);
