<?php
/**
 * Front page owned by ABH: theme chrome, then recent stack, shelf, writeups.
 * Magazinely's blog index loop is not used.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
	<div id="primary" class="content-area small-12 cell abh-front">
		<main id="main" class="site-main abh-front-main">
			<?php
			if ( ! is_paged() && function_exists( 'abh_shelf_markup' ) ) {
				echo abh_shelf_markup( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( ! is_paged() && function_exists( 'abh_home_recent_stack_markup' ) ) {
				echo abh_home_recent_stack_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( ! is_paged() && function_exists( 'abh_home_recent_saw_markup' ) ) {
				echo abh_home_recent_saw_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			if ( have_posts() ) {
				echo '<section class="abh-front-featured" aria-labelledby="abh-front-featured-label">';
				echo function_exists( 'abh_front_section_label_html' )
					? abh_front_section_label_html( 'abh-front-featured-label', __( 'Featured', 'abh' ) )
					: '<h2 id="abh-front-featured-label" class="abh-front-section-label">' . esc_html__( 'Featured', 'abh' ) . '</h2>';
				echo '<div class="abh-front-writeups">';
				while ( have_posts() ) {
					the_post();
					echo abh_front_writeup_card( get_post() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</div></section>';
				the_posts_pagination(
					array(
						'mid_size'  => 2,
						'prev_text' => 'Previous',
						'next_text' => 'Next',
					)
				);
			}
			?>
		</main>
	</div>
<?php
get_footer();
