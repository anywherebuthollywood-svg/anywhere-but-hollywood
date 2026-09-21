<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_movie_editorial( $post_id = 0 ) {
	$post_id = $post_id ? (int) $post_id : get_the_ID();
	if ( ! $post_id ) {
		return '';
	}
	$text = get_post_meta( $post_id, 'abh_editorial', true );
	$text = is_string( $text ) ? trim( $text ) : '';
	if ( $text !== '' && function_exists( 'abh_fb_clean_writeup' ) ) {
		$text = abh_fb_clean_writeup( $text );
	}
	return $text;
}

function abh_movie_editorial_html( $post_id = 0 ) {
	$text = abh_movie_editorial( $post_id );
	if ( $text === '' ) {
		return '';
	}
	return wpautop( esc_html( $text ) );
}

function abh_movie_fb_images_html( $post_id = 0, $max_visible = 0 ) {
	$post_id = $post_id ? (int) $post_id : get_the_ID();
	if ( ! $post_id ) {
		return '';
	}
	$ids = get_post_meta( $post_id, 'abh_fb_image_ids', true );
	if ( ! is_array( $ids ) || empty( $ids ) ) {
		return '';
	}
	$items    = array();
	$visible  = 0;
	$max_visible = (int) $max_visible;
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$full = function_exists( 'abh_usable_attachment_url' ) ? abh_usable_attachment_url( $id, 'large' ) : '';
		$thumb_url = function_exists( 'abh_usable_attachment_url' ) ? abh_usable_attachment_url( $id, 'medium_large' ) : '';
		if ( $full === '' || $thumb_url === '' ) {
			continue;
		}
		$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
		$alt = is_string( $alt ) ? $alt : '';
		$thumb = '<img class="movie-editorial-image" src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" />';
		$extra = '';
		$visible++;
		if ( $max_visible > 0 && $visible > $max_visible ) {
			$extra = ' hidden';
		}
		$items[] = '<a class="movie-editorial-thumb" href="' . esc_url( $full ) . '" data-full="' . esc_url( $full ) . '"' . ( $alt !== '' ? ' aria-label="' . esc_attr( $alt ) . '"' : '' ) . $extra . '>' . $thumb . '</a>';
	}
	if ( ! $items ) {
		return '';
	}
	return '<div class="movie-editorial-images">' . implode( '', $items ) . '</div>';
}

add_action(
	'wp_footer',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		?>
<style>
body.single-movie .poster-hero img{cursor:zoom-in}
</style>
<div id="abh-image-lightbox" class="abh-lightbox" hidden>
  <button type="button" class="abh-lightbox-close" aria-label="Close">&times;</button>
  <button type="button" class="abh-lightbox-prev" aria-label="Previous">&#8249;</button>
  <img class="abh-lightbox-img" alt="" />
  <button type="button" class="abh-lightbox-next" aria-label="Next">&#8250;</button>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var box = document.getElementById("abh-image-lightbox");
  if (!box) return;
  var items = [];
  var poster = document.querySelector(".single-movie .poster-hero img");
  if (poster) {
    items.push({ el: poster, url: poster.currentSrc || poster.src, alt: poster.alt || "" });
  }
  var gallery = document.querySelector(".movie-editorial-images");
  var thumbs = gallery ? Array.prototype.slice.call(gallery.querySelectorAll("a.movie-editorial-thumb")) : [];
  thumbs.forEach(function (a) {
    items.push({
      el: a,
      url: a.getAttribute("data-full") || a.href,
      alt: a.getAttribute("aria-label") || ""
    });
  });
  if (!items.length) return;
  var prev = box.querySelector(".abh-lightbox-prev");
  var next = box.querySelector(".abh-lightbox-next");
  if (items.length < 2) {
    prev.hidden = true;
    next.hidden = true;
  }
  var img = box.querySelector(".abh-lightbox-img");
  var index = 0;
  function openAt(i) {
    index = (i + items.length) % items.length;
    img.src = items[index].url;
    img.alt = items[index].alt;
    box.hidden = false;
    document.body.style.overflow = "hidden";
  }
  function close() {
    box.hidden = true;
    img.src = "";
    document.body.style.overflow = "";
  }
  document.addEventListener("click", function (e) {
    var posterImg = e.target.closest(".poster-hero img");
    if (posterImg && poster && posterImg === poster) {
      e.preventDefault();
      openAt(0);
      return;
    }
    var a = e.target.closest("a.movie-editorial-thumb");
    if (!a) return;
    var thumbIndex = thumbs.indexOf(a);
    if (thumbIndex < 0) return;
    e.preventDefault();
    openAt((poster ? 1 : 0) + thumbIndex);
  });
  box.querySelector(".abh-lightbox-close").addEventListener("click", close);
  prev.addEventListener("click", function (e) {
    e.stopPropagation();
    openAt(index - 1);
  });
  next.addEventListener("click", function (e) {
    e.stopPropagation();
    openAt(index + 1);
  });
  box.addEventListener("click", function (e) {
    if (e.target === box) close();
  });
  document.addEventListener("keydown", function (e) {
    if (box.hidden) return;
    if (e.key === "Escape") close();
    if (e.key === "ArrowLeft") openAt(index - 1);
    if (e.key === "ArrowRight") openAt(index + 1);
  });
});
</script>
		<?php
	},
	40
);

add_action(
	'add_meta_boxes',
	function () {
		add_meta_box(
			'abh_editorial',
			'Page writeup',
			function ( $post ) {
				wp_nonce_field( 'abh_editorial', 'abh_editorial_nonce' );
				$text   = abh_movie_editorial( $post->ID );
				$source = get_post_meta( $post->ID, 'abh_fb_post_url', true );
				echo '<p>Shown at the top of the movie page. Facebook sync fills this when it can match a post; saving here keeps your version.</p>';
				echo '<textarea name="abh_editorial" rows="12" style="width:100%">' . esc_textarea( $text ) . '</textarea>';
				if ( is_string( $source ) && $source !== '' ) {
					echo '<p><a href="' . esc_url( $source ) . '" target="_blank" rel="noopener">Facebook post</a></p>';
				}
			},
			'movie',
			'normal',
			'high'
		);
	}
);

add_action(
	'save_post_movie',
	function ( $post_id ) {
		if ( ! isset( $_POST['abh_editorial_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_editorial_nonce'] ), 'abh_editorial' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$text = isset( $_POST['abh_editorial'] ) ? sanitize_textarea_field( wp_unslash( $_POST['abh_editorial'] ) ) : '';
		update_post_meta( $post_id, 'abh_editorial', $text );
		update_post_meta( $post_id, 'abh_editorial_manual', '1' );
		if ( $text !== '' && ! get_post_meta( $post_id, 'abh_fb_post_time', true ) ) {
			update_post_meta( $post_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO' ) );
		}
		// Belt-and-suspenders: ensure homepage guest cache drops after writeup edits.
		if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
			abh_schedule_listing_cache_purge( (int) $post_id );
		}
	}
);
