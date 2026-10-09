<?php
/**
 * Movie category archives — no "Movie Category: …" heading.
 *
 * @package bloggers_magazinely
 */

get_header();
?>

<div id="primary" class="content-area large-8 medium-8 small-12 cell fp-blog-grid">
	<main id="main" class="site-main">

		<?php if ( have_posts() ) : ?>

			<?php
			while ( have_posts() ) :
				the_post();
				get_template_part( 'template-parts/content', 'excerpt' );
			endwhile;

			the_posts_pagination();

		else :
			get_template_part( 'template-parts/content', 'none' );
		endif;
		?>

	</main>
</div>

<?php
get_sidebar();
get_footer();
