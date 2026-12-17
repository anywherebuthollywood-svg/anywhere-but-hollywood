<?php
/**
 * Front page owned by ABH: theme chrome, then recent stack, shelf, writeups.
 * Magazinely's blog index loop is not used.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area small-12 cell abh-front">
		<main id="main" class="site-main abh-front-main">
			<?php
			if ( ! is_paged() && function_exists( 'abh_discovery_tabs_markup' ) ) {
				echo abh_discovery_tabs_markup( 'picks' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( ! is_paged() && function_exists( 'abh_shelf_markup' ) ) {
				echo abh_shelf_markup( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( ! is_paged() && function_exists( 'abh_home_editors_row_markup' ) ) {
				echo abh_home_editors_row_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( ! is_paged() && function_exists( 'abh_home_featured_strip_markup' ) ) {
				echo abh_home_featured_strip_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( ! is_paged() && function_exists( 'abh_home_editorial_close_markup' ) ) {
				echo abh_home_editorial_close_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</main>
	</div>
<?php
get_footer();
