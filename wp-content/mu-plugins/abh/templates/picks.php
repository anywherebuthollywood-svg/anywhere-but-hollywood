<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
echo '<style id="abh-picks-page-css">.abh-picks-page #page{display:block!important;}.abh-picks-page #primary{position:relative;z-index:3;min-height:72vh;padding:12px 0 96px;}.abh-picks-page .entry-content{max-width:none;margin:0;padding:0;overflow:visible;}.abh-picks-page .site-footer,.abh-picks-page .footer-widget-area{position:relative;z-index:0;}</style>';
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
