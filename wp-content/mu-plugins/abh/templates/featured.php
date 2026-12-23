<?php
/**
 * Featured writeup archive: four-across movie cards, paginated.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area small-12 cell abh-front abh-featured-primary">
		<main id="main" class="site-main abh-front-main">
			<?php
			if ( function_exists( 'abh_discovery_tabs_markup' ) ) {
				echo abh_discovery_tabs_markup( 'featured' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo function_exists( 'abh_featured_index_markup' ) ? abh_featured_index_markup() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( function_exists( 'abh_home_editorial_close_markup' ) ) {
				echo abh_home_editorial_close_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</main>
	</div>
<?php
get_footer();
