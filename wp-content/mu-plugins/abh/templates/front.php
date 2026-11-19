<?php
/**
 * Front page owned by ABH: theme chrome, then shelf, writeups.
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
			if ( have_posts() ) {
				echo '<div class="abh-front-writeups">';
				while ( have_posts() ) {
					the_post();
					echo abh_front_writeup_card( get_post() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				echo '</div>';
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
