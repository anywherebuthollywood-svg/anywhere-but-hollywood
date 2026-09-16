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
				$item->title = 'Sign Out';
				$item->url   = wp_logout_url( home_url( '/' ) );
			} else {
				$item->title = 'Sign In';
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
