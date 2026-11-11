<?php
/**
 * Child header: library invite and search sit in the menu bar.
 *
 * @package sp_magazinely
 */

?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="profile" href="http://gmpg.org/xfn/11">

	<?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<div class="navigation-wrapper">

		<div class="site grid-container">
			<header id="masthead" class="site-header grid-x grid-padding-x">
				<div class="large-12 medium-12 small-12 cell">
					<div class="top-header-wrapper">
						<div class="site-branding header-left-logo">
							<?php
							the_custom_logo();
							if ( is_front_page() && is_home() ) :
								?>
							<div class="logo-container">
								<h1 class="site-title"><a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php bloginfo( 'name' ); ?></a></h1>
								<?php
								else :
									?>
								<div class="logo-container">
									<h2 class="site-title"><a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home"><?php bloginfo( 'name' ); ?></a></h2>
									<?php
									endif;
									$sp_magazinely_description = get_bloginfo( 'description', 'display' );
									if ( $sp_magazinely_description || is_customize_preview() ) :
										?>
									<p class="site-description"><?php echo $sp_magazinely_description; /* WPCS: xss ok. */ ?></p>
								<?php endif; ?>
							</div>
						</div>
						<div class="header-promo-area">
							<?php
							if ( function_exists( 'abh_render_header_next_up' ) ) {
								abh_render_header_next_up();
							} elseif ( is_active_sidebar( 'header-promo' ) ) {
								dynamic_sidebar( 'header-promo' );
							} else {
								?>
							<svg class="header-promo-sample" width="728" height="90" viewBox="0 0 728 90" role="img" aria-label="Unusual Movies and Where to Find Them" xmlns="http://www.w3.org/2000/svg">
								<rect width="728" height="90" fill="#182533"/>
								<rect x="1.5" y="1.5" width="725" height="87" fill="none" stroke="#F4C15A" stroke-width="2"/>
								<text x="364" y="52" text-anchor="middle" fill="#F4EFE2" font-family="Georgia, 'Times New Roman', serif" font-size="26">Unusual Movies and Where to Find Them</text>
							</svg>
								<?php
							}
							?>
						</div>
						<?php if ( function_exists( 'abh_render_header_account' ) ) : ?>
						<div class="header-account-area">
							<?php abh_render_header_account( function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : '' ); ?>
						</div>
						<?php endif; ?>
					</div>
				</div>


		</header><!-- #masthead -->
	</div>
</div>

<div class="navigation-outer-wrapper">
	<div class="grid-container nav-bar-inner">
		<nav id="site-navigation" class="main-navigation large-12 medium-12 small-12 cell">
			<?php
			wp_nav_menu( array(
				'theme_location' => 'menu-1',
				'menu_id'        => 'primary-menu',
				) );
				?>
			</nav>
			<?php if ( function_exists( 'abh_render_header_library_invite' ) ) : ?>
				<?php abh_render_header_library_invite(); ?>
			<?php endif; ?>
		</div>
	</div>



	<?php if ( is_page_template('page-templates/slideshow-header.php') ) : ?>
	<?php get_template_part( 'inc/slideshow', 'header' ); ?>
<?php endif; ?>

<?php if ( get_theme_mod( 'slideshow_visibility' ) == 'frontpageonly' ) : ?>
	<?php if ( is_front_page()) : ?>
	<?php get_template_part( 'inc/slideshow', 'header' ); ?>
<?php endif; ?>
<?php endif; ?>
<?php if ( get_theme_mod( 'slideshow_visibility' ) == 'blogonly' ) : ?>
	<?php if (is_page_template('page-templates/landing-page-design.php') ) : ?>
	<?php get_template_part( 'inc/slideshow', 'header' ); ?>
<?php endif; ?>
<?php endif; ?>
<?php if ( get_theme_mod( 'slideshow_visibility' ) == 'everywhere' ) : ?>
	<?php get_template_part( 'inc/slideshow', 'header' ); ?>
<?php endif; ?>

<?php if ( has_post_thumbnail() ) : ?>
	<div id="page" class="site grid-container thumbnail-below start-container-head">
		<div id="content" class="site-content grid-x grid-padding-x">
		<?php else : ?>
		<div id="page" class="site grid-container start-container-head">
			<div id="content" class="site-content grid-x grid-padding-x">
			<?php endif; ?>
