<?php
/**
 * Child header: movie search lives in the menu bar.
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
							<?php if ( is_active_sidebar( 'header-promo' ) ) : ?>
								<?php dynamic_sidebar( 'header-promo' ); ?>
							<?php elseif ( function_exists( 'abh_header_shows_library_invite' ) && abh_header_shows_library_invite() ) : ?>
								<?php
								$abh_library = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
								if ( is_user_logged_in() ) {
									$abh_invite_url     = $abh_library;
									$abh_invite_title   = 'My library';
									$abh_invite_copy    = 'Notes, ratings, and viewing dates';
								} else {
									$abh_register       = get_permalink( 2112 );
									$abh_invite_url     = $abh_register ? add_query_arg( 'redirect_to', rawurlencode( $abh_library ), $abh_register ) : wp_registration_url();
									$abh_invite_title   = 'Create a personal library';
									$abh_invite_copy    = 'With notes, ratings, and viewing dates';
									$abh_invite_action  = 'Join free';
									$abh_mobile_url     = wp_login_url( $abh_library );
									$abh_mobile_action  = 'Sign In';
								}
								?>
								<div class="header-library-invite-dock">
								<div class="header-library-invite<?php echo is_user_logged_in() ? ' is-logged-in' : ''; ?>">
									<a class="header-library-invite-copy" href="<?php echo esc_url( $abh_invite_url ); ?>">
										<strong><?php echo esc_html( $abh_invite_title ); ?></strong>
										<span><?php echo esc_html( $abh_invite_copy ); ?></span>
									</a>
									<span class="header-library-invite-actions">
										<?php if ( function_exists( 'abh_render_header_account' ) ) : ?>
											<?php abh_render_header_account( $abh_library ); ?>
										<?php endif; ?>
										<?php if ( ! is_user_logged_in() ) : ?>
										<a class="header-library-invite-action header-library-invite-action-desktop" href="<?php echo esc_url( $abh_invite_url ); ?>"><?php echo esc_html( $abh_invite_action ); ?></a>
										<a class="header-library-invite-action header-library-invite-action-mobile" href="<?php echo esc_url( $abh_mobile_url ); ?>"><?php echo esc_html( $abh_mobile_action ); ?></a>
										<?php endif; ?>
									</span>
								</div>
								</div>
								<script>
								(function () {
								  var dock = document.querySelector(".header-library-invite-dock");
								  var box = dock && dock.querySelector(".header-library-invite");
								  if (!dock || !box) return;
								  function stickTop() {
								    var pad = 8;
								    if (!document.body.classList.contains("admin-bar")) return pad;
								    return (window.innerWidth > 782 ? 32 : 46) + pad;
								  }
								  function clearDocked() {
								    box.classList.remove("is-docked");
								    box.style.left = "";
								    box.style.width = "";
								    box.style.top = "";
								    dock.style.height = "";
								  }
								  function place() {
								    var r = dock.getBoundingClientRect();
								    var top = stickTop();
								    if (r.top <= top) {
								      if (!box.classList.contains("is-docked")) {
								        dock.style.height = Math.round(box.getBoundingClientRect().height) + "px";
								      }
								      box.classList.add("is-docked");
								      box.style.left = Math.round(r.left) + "px";
								      box.style.width = Math.round(r.width) + "px";
								      box.style.top = top + "px";
								    } else {
								      clearDocked();
								    }
								  }
								  window.addEventListener("scroll", place, { passive: true });
								  window.addEventListener("resize", place);
								  window.addEventListener("load", place);
								  place();
								})();
								</script>
							<?php elseif ( function_exists( 'abh_render_header_account' ) ) : ?>
								<?php abh_render_header_account(); ?>
							<?php endif; ?>
						</div>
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
			<?php if ( function_exists( 'abh_render_theme_toggle' ) ) : ?>
			<div class="abh-theme-toggle-slot">
				<?php abh_render_theme_toggle(); ?>
			</div>
			<?php endif; ?>
			<?php if ( is_active_sidebar( 'header-widget' ) ) : ?>
			<div class="header-right-widget-area nav-movie-search">
				<?php dynamic_sidebar( 'header-widget' ); ?>
			</div>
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
