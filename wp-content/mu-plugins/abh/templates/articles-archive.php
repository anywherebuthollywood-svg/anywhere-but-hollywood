<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area small-12 cell abh-front abh-articles-primary">
		<main id="main" class="site-main abh-front-main">
			<?php
			if ( function_exists( 'abh_front_section_label_html' ) ) {
				echo abh_front_section_label_html( 'abh-articles-label', __( 'Articles', 'abh' ), function_exists( 'abh_articles_url' ) ? abh_articles_url() : home_url( '/articles/' ), false, 'articles', 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo function_exists( 'abh_articles_archive_markup' ) ? abh_articles_archive_markup() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( function_exists( 'abh_home_editorial_close_markup' ) ) {
				echo abh_home_editorial_close_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</main>
	</div>
<?php
get_footer();
