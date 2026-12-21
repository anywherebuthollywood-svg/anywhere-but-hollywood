<?php
/**
 * Child footer: Contact lives here instead of the header nav.
 *
 * @package sp_magazinely
 */
?>

</div><!-- #content -->
</div>

<div class="footer-container">
	<div id="page" class="site grid-container">
		<footer id="colophon" class="site-footer">
			<?php if ( is_active_sidebar( 'footer-widget-one') ||  is_active_sidebar( 'footer-widget-two') ||  is_active_sidebar( 'footer-widget-three')  ) : ?>
			<div class="footer-widgets-container">
				<div class="footer-widget-three">

					<?php if ( is_active_sidebar( 'footer-widget-one' ) ) : ?>
					<div class="footer-column">
						<?php dynamic_sidebar( 'footer-widget-one' ); ?>
					</div>
				<?php endif; ?>

				<?php if ( is_active_sidebar( 'footer-widget-two' ) ) : ?>
				<div class="footer-column">
					<?php dynamic_sidebar( 'footer-widget-two' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( is_active_sidebar( 'footer-widget-three' ) ) : ?>
			<div class="footer-column">
				<?php dynamic_sidebar( 'footer-widget-three' ); ?>
			</div>
		<?php endif; ?>

	</div>
</div>
<?php endif; ?>

<div class="site-info">

		<?php if ( ! is_user_logged_in() && function_exists( 'abh_register_page_url' ) ) : ?>
	<p class="abh-footer-join">Unusual movies and where to find them. We write about the films most sites skip. <a href="<?php echo esc_url( abh_register_page_url() ); ?>">Join free</a> and we'll help you find yours.</p>
	<?php endif; ?>
	<div class="footer-copy">
	<?php
	if ( get_theme_mod( 'footer_copyright_text_content' ) ) {
		$abh_copy = wp_kses_post( get_theme_mod( 'footer_copyright_text_content' ) );
		$abh_copy = preg_replace(
			'/\s*(All rights reserved\.?)/i',
			' <span class="footer-rights">$1</span>',
			$abh_copy,
			1
		);
		echo $abh_copy;
	} else {
		?>
	<?php esc_html_e( 'Copyright', 'magazinely' ); ?> <a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php bloginfo( 'name' ); ?></a>. <span class="footer-rights"><?php esc_html_e( 'All rights reserved.', 'magazinely' ); ?></span>
	<span class="footer-info-right">
		<?php echo __(' | Theme by', 'magazinely') ?> <a href="<?php echo esc_url('https://superbthemes.com/', 'magazinely'); ?>" rel="nofollow noopener"><?php echo __(' SuperbThemes', 'magazinely') ?></a>
	</span>
		<?php
	}
	?>
	</div>

<?php if ( function_exists( 'abh_render_footer_contact' ) ) : ?>
	<?php abh_render_footer_contact(); ?>
<?php endif; ?>

<span class="footer-menu">
	<?php
	if ( has_nav_menu( 'footer-menu' ) ) {
		wp_nav_menu( array(
			'theme_location' => 'footer-menu',
			'menu_id'        => 'footer-menu',
			) );
	}
	?>
</span>
</div><!-- .site-info -->
</footer><!-- #colophon -->
</div>
</div>
<?php wp_footer(); ?>

</body>
</html>
