<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
echo '<style id="abh-picks-page-css">.abh-picks-page #page{display:block!important;}</style>';
?>
	<div id="primary" class="content-area small-12 cell">
		<main id="main" class="site-main">
			<article class="page type-page">
				<div class="entry-content">
					<?php echo function_exists( 'abh_taste_desk_html' ) ? abh_taste_desk_html( get_current_user_id() ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</article>
		</main>
	</div>
<?php
get_footer();
