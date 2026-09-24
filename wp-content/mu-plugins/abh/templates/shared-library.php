<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area large-12 medium-12 small-12 cell">
		<main id="main" class="site-main">
			<article class="page type-page abh-share-article">
				<div class="entry-content">
					<?php echo abh_library_share_render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</article>
		</main>
	</div>
<?php
get_footer();
