<?php
/**
 * Movie comments: list first, form last, with a jump prompt at the top.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( post_password_required() ) {
	return;
}
?>

<div id="comments" class="comments-area">

	<?php if ( have_comments() ) : ?>
		<h2 class="comments-title"><?php esc_html_e( 'Comments', 'magazinely' ); ?></h2>

		<?php if ( comments_open() ) : ?>
			<div class="abh-comment-jump-wrap">
				<a class="abh-comment-jump" href="#respond">
					<?php if ( is_user_logged_in() ) : ?>
						<span class="abh-comment-jump-avatar"><?php echo abh_logged_in_avatar_html( 36 ); ?></span>
					<?php else : ?>
						<span class="abh-comment-jump-icon" aria-hidden="true">+</span>
					<?php endif; ?>
					<span class="abh-comment-jump-text"><?php echo is_user_logged_in() ? 'Add to the conversation…' : 'Sign in to add to the conversation…'; ?></span>
				</a>
			</div>
		<?php endif; ?>

		<?php the_comments_navigation(); ?>

		<ol class="comment-list">
			<?php
			wp_list_comments(
				array(
					'style'       => 'ol',
					'short_ping'  => true,
					'avatar_size' => 55,
				)
			);
			?>
		</ol>

		<?php the_comments_navigation(); ?>

		<?php if ( ! comments_open() ) : ?>
			<p class="no-comments"><?php esc_html_e( 'Comments are closed.', 'magazinely' ); ?></p>
		<?php endif; ?>

	<?php endif; ?>

	<?php comment_form(); ?>

</div>
