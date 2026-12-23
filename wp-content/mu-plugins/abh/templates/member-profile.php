<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area small-12 cell abh-front">
		<main id="main" class="site-main abh-front-main">
			<?php
			if ( function_exists( "abh_discovery_tabs_markup" ) ) {
				echo abh_discovery_tabs_markup( "none" ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
			<article class="page type-page abh-profile-article">
				<div class="entry-content">
					<?php echo abh_profile_render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</article>
		</main>
	</div>
<?php
get_footer();
