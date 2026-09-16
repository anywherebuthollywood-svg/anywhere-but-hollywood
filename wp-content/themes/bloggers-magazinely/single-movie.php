<?php
/**
 * Single movie template.
 *
 * Skips Magazinely's featured-image page break (closes #page mid-header and
 * injects a body-level .post-thumbnail). That pattern is gated on .single-post
 * in theme CSS, so on single-movie it left a tall empty spacer before comments.
 *
 * @package sp_magazinely
 */

get_header();
?>

<div id="primary" class="content-area large-8 medium-8 small-12 cell">
	<main id="main" class="site-main">

		<?php
		while ( have_posts() ) :
			the_post();

			get_template_part( 'template-parts/content', get_post_type() );

			if ( comments_open() || get_comments_number() ) :
				comments_template();
			endif;

		endwhile;
		?>

	</main>
</div>

<?php
get_sidebar();
get_footer();
