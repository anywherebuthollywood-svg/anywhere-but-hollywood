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
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<link rel="profile" href="http://gmpg.org/xfn/11">

	<?php wp_head(); ?>
</head>

<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<?php if ( function_exists( 'abh_render_header_top_bar' ) ) { abh_render_header_top_bar(); } ?>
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
