<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area small-12 cell abh-front abh-articles-primary">
		<main id="main" class="site-main abh-front-main">
			<?php
			if ( function_exists( 'abh_discovery_tabs_markup' ) ) {
				echo abh_discovery_tabs_markup( 'articles' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo function_exists( 'abh_articles_archive_markup' ) ? abh_articles_archive_markup() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</main>
	</div>
<?php
get_footer();
