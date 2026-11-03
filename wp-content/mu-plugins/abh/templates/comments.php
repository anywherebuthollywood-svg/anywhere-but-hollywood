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

	<?php
	$abh_catalog = function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( get_the_ID() );
	?>

	<?php if ( have_comments() ) : ?>
		<h2 class="comments-title"><?php echo $abh_catalog ? esc_html__( 'Discussion', 'abh' ) : esc_html__( 'Comments', 'magazinely' ); ?></h2>

		<div class="abh-comment-tools">
		<div class="abh-comment-jump-anchor">
			<div class="abh-comment-jump-wrap">
				<div class="abh-comment-jump-box">
				<?php if ( comments_open() ) : ?>
					<a class="abh-comment-jump" href="#respond">
						<?php if ( is_user_logged_in() ) : ?>
							<span class="abh-comment-jump-avatar"><?php echo abh_logged_in_avatar_html( 36 ); ?></span>
						<?php else : ?>
							<span class="abh-comment-jump-icon" aria-hidden="true">+</span>
						<?php endif; ?>
						<span class="abh-comment-jump-text"><?php
						if ( $abh_catalog ) {
							echo is_user_logged_in() ? 'Join the thread…' : 'Sign in to join the thread…';
						} else {
							echo is_user_logged_in() ? 'Add to the conversation…' : 'Sign in to add to the conversation…';
						}
						?></span>
					</a>
				<?php endif; ?>
				</div>
			</div>
		</div>
		<div class="abh-comment-sort" hidden></div>
		</div>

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

	<?php elseif ( $abh_catalog && comments_open() ) : ?>
		<div class="abh-catalog-discuss">
			<h2 class="abh-catalog-discuss-title">Discussion</h2>
			<p class="abh-catalog-discuss-copy">No writeup yet — what should people know?</p>
		</div>
	<?php endif; ?>

	<div class="abh-comment-composer-row">
	<?php comment_form(); ?>
	<a class="abh-back-top" href="#comments" title="Back to comments">
		<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false">
			<path fill="currentColor" d="M6.7 14.7 12 9.4l5.3 5.3 1.4-1.4L12 6.6 5.3 13.3z"/>
		</svg>
		<span class="abh-visually-hidden">Back to comments</span>
	</a>
	</div>

</div>
