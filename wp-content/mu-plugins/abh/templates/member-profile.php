<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area large-8 medium-8 small-12 cell">
		<main id="main" class="site-main">
			<article class="page type-page abh-profile-article">
				<div class="entry-content">
					<?php echo abh_profile_render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</article>
		</main>
	</div>
<?php
get_sidebar();
get_footer();
