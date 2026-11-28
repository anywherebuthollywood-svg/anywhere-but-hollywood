<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_writeup_hold_until( $post_id ) {
	return (int) get_post_meta( (int) $post_id, 'abh_writeup_hold_until', true );
}

function abh_writeup_is_held( $post_id ) {
	return abh_writeup_hold_until( $post_id ) > time();
}

/**
 * Pointer + jQuery UI touch helpers so stills and schedule rows reorder on phones.
 */
function abh_admin_touch_sort_script() {
	static $printed = false;
	if ( $printed || ! is_admin() ) {
		return;
	}
	$printed = true;
	echo '<script id="abh-touch-sort">
window.abhBindThumbTouch=function(preview,dragAfter,onEnd,setDragged){
  if(!preview||preview.getAttribute("data-abh-touch")==="1")return;
  preview.setAttribute("data-abh-touch","1");
  var start=null;
  function clear(){ start=null; }
  preview.addEventListener("pointerdown",function(e){
    if(e.pointerType==="mouse"&&e.button!==0)return;
    if(e.target.closest&&e.target.closest(".abh-thumb-remove,.abh-thumb-delete"))return;
    var wrap=e.target.closest(".abh-thumb");
    if(!wrap||!preview.contains(wrap))return;
    start={wrap:wrap,x:e.clientX,y:e.clientY,moved:false,id:e.pointerId};
  });
  preview.addEventListener("pointermove",function(e){
    if(!start||e.pointerId!==start.id)return;
    var dx=e.clientX-start.x,dy=e.clientY-start.y;
    if(!start.moved&&(dx*dx+dy*dy)<64)return;
    if(!start.moved){
      start.moved=true;
      if(typeof setDragged==="function")setDragged(true);
      start.wrap.classList.add("is-dragging");
      try{start.wrap.setPointerCapture(e.pointerId);}catch(err){}
    }
    e.preventDefault();
    var after=typeof dragAfter==="function"?dragAfter(e.clientX,e.clientY):null;
    if(after)preview.insertBefore(start.wrap,after);
    else preview.appendChild(start.wrap);
  },{passive:false});
  function finish(e){
    if(!start||(e&&e.pointerId!==start.id))return;
    var moved=start.moved,wrap=start.wrap;
    wrap.classList.remove("is-dragging");
    clear();
    if(moved&&typeof onEnd==="function")onEnd();
    setTimeout(function(){if(typeof setDragged==="function")setDragged(false);},0);
  }
  preview.addEventListener("pointerup",finish);
  preview.addEventListener("pointercancel",finish);
};
window.abhBindRowTouch=function(list,onEnd){
  if(!list||list.getAttribute("data-abh-row-touch")==="1")return;
  list.setAttribute("data-abh-row-touch","1");
  var start=null;
  function scheduleRows(skip){
    return Array.prototype.filter.call(list.querySelectorAll("tr.abh-schedule-row"),function(row){
      return row!==skip;
    });
  }
  function place(row,y){
    var others=scheduleRows(row),target=null;
    for(var i=0;i<others.length;i++){
      var box=others[i].getBoundingClientRect();
      if(y<box.top+box.height/2){target=others[i];break;}
    }
    if(target)list.insertBefore(row,target);
    else if(others.length){
      var last=others[others.length-1];
      if(last.nextSibling)list.insertBefore(row,last.nextSibling);
      else list.appendChild(row);
    }
  }
  list.addEventListener("pointerdown",function(e){
    if(e.pointerType==="mouse")return;
    var handle=e.target.closest&&e.target.closest(".abh-schedule-handle");
    if(!handle||!list.contains(handle))return;
    var row=handle.closest("tr.abh-schedule-row");
    if(!row)return;
    e.preventDefault();
    e.stopPropagation();
    start={row:row,ids:scheduleRows().map(function(r){return String(r.id||"").replace("post-","");}),x:e.clientX,y:e.clientY,moved:false,id:e.pointerId};
  });
  list.addEventListener("pointermove",function(e){
    if(!start||e.pointerId!==start.id)return;
    var dx=e.clientX-start.x,dy=e.clientY-start.y;
    if(!start.moved&&(dx*dx+dy*dy)<64)return;
    if(!start.moved){
      start.moved=true;
      start.row.classList.add("is-dragging");
      try{start.row.setPointerCapture(e.pointerId);}catch(err){}
    }
    e.preventDefault();
    place(start.row,e.clientY);
  },{passive:false});
  function finish(e){
    if(!start||(e&&e.pointerId!==start.id))return;
    var moved=start.moved,row=start.row,before=start.ids.join(",");
    row.classList.remove("is-dragging");
    start=null;
    if(!moved||typeof onEnd!=="function")return;
    var ids=scheduleRows().map(function(r){return String(r.id||"").replace("post-","");});
    if(ids.join(",")===before)return;
    onEnd(ids);
  }
  list.addEventListener("pointerup",finish);
  list.addEventListener("pointercancel",finish);
};
</script>';
}

function abh_admin_jquery_ui_touch_punch() {
	return '(function($){if(!$||!$.ui||!$.ui.mouse||$.ui.mouse.prototype._abhTouch)return;var mouseProto=$.ui.mouse.prototype;var _mouseInit=mouseProto._mouseInit;var _mouseDestroy=mouseProto._mouseDestroy;function simulate(event,type){var t=event.originalEvent&&(event.originalEvent.changedTouches||event.originalEvent.touches);t=t&&t[0];if(!t||!event.target)return;var ev=document.createEvent("MouseEvents");ev.initMouseEvent(type,true,true,window,1,t.screenX,t.screenY,t.clientX,t.clientY,false,false,false,false,0,null);event.target.dispatchEvent(ev);}mouseProto._abhTouch=true;mouseProto._touchStart=function(event){var t=event.originalEvent&&event.originalEvent.touches;if(!t||t.length!==1||this._touchStarted)return;if(this.options&&this.options.handle&&!$(event.target).closest(this.options.handle).length)return;this._touchStarted=true;event.preventDefault();simulate(event,"mouseover");simulate(event,"mousemove");simulate(event,"mousedown");};mouseProto._touchMove=function(event){if(!this._touchStarted)return;event.preventDefault();simulate(event,"mousemove");};mouseProto._touchEnd=function(event){if(!this._touchStarted)return;this._touchStarted=false;simulate(event,"mouseup");simulate(event,"mouseout");};mouseProto._mouseInit=function(){var that=this;this.element.on("touchstart.abhTouch",function(e){that._touchStart(e);});this.element.on("touchmove.abhTouch",function(e){that._touchMove(e);});this.element.on("touchend.abhTouch touchcancel.abhTouch",function(e){that._touchEnd(e);});_mouseInit.call(this);};mouseProto._mouseDestroy=function(){this.element.off(".abhTouch");_mouseDestroy.call(this);};})(window.jQuery);';
}

add_action(
	'admin_head',
	function () {
		if ( ! is_admin() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$compose = function_exists( 'abh_compose_is_admin_screen' ) && abh_compose_is_admin_screen();
		$movie   = $screen && $screen->post_type === 'movie' && in_array( $screen->base, array( 'post', 'edit' ), true );
		if ( ! $compose && ! $movie ) {
			return;
		}
		abh_admin_touch_sort_script();
	}
);

/**
 * A writeup that should not appear on the public movie page yet.
 *
 * @param int $post_id Movie post ID.
 * @return bool
 */
function abh_writeup_is_unpublished( $post_id ) {
	return abh_writeup_is_draft( $post_id ) || abh_writeup_is_held( $post_id );
}

/**
 * Staff preview of a draft or scheduled writeup on the movie permalink.
 *
 * The query arg alone does nothing. Only the movie on this request is shown,
 * and only to someone who can compose.
 *
 * @param int $post_id Movie post ID. 0 uses the current movie.
 * @return bool
 */
function abh_movie_previewing( $post_id = 0 ) {
	if ( ! isset( $_GET['abh_preview'] ) || (string) wp_unslash( $_GET['abh_preview'] ) !== '1' ) {
		return false;
	}
	if ( ! is_singular( 'movie' ) ) {
		return false;
	}
	$post_id = $post_id ? (int) $post_id : (int) get_queried_object_id();
	if ( $post_id < 1 || $post_id !== (int) get_queried_object_id() ) {
		return false;
	}
	if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
		return false;
	}
	return current_user_can( 'edit_post', $post_id );
}

/**
 * Front-end URL that shows the saved writeup before it is public.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_movie_preview_url( $movie_id ) {
	$url = get_permalink( (int) $movie_id );
	if ( ! is_string( $url ) || $url === '' ) {
		return '';
	}
	return add_query_arg( 'abh_preview', '1', $url );
}

/**
 * Whether Compose and the movies list should offer a preview link.
 *
 * @param int $movie_id Movie post ID.
 * @return bool
 */
function abh_movie_needs_preview_link( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! abh_writeup_is_unpublished( $movie_id ) ) {
		return false;
	}
	return abh_movie_has_writeup( $movie_id );
}

add_action(
	'template_redirect',
	function () {
		if ( ! abh_movie_previewing() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
	},
	0
);

add_action(
	'wp_head',
	function () {
		if ( ! abh_movie_previewing() ) {
			return;
		}
		echo "<meta name=\"robots\" content=\"noindex, nofollow\" />\n";
	},
	0
);

function abh_writeup_is_draft( $post_id ) {
	return get_post_meta( (int) $post_id, 'abh_writeup_draft', true ) === '1';
}

/**
 * Take a writeup off the schedule and put it back in the draft pile.
 *
 * The movie post stays published either way — its page lists the pressings and
 * the search entry — so only the writeup goes back to draft. That is what the
 * movie editor's Writeup draft status does one film at a time.
 *
 * A scheduled film keeps the morning it was given, the way Quick Edit keeps it:
 * drafts are left out of the go-live queue, so the clock frees up for the films
 * behind it and a later publishing picks its own time again.
 *
 * @param int $post_id Movie post ID.
 * @return bool True when the movie was moved.
 */
function abh_writeup_move_to_draft( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return false;
	}
	$post = get_post( $post_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return false;
	}
	update_post_meta( $post_id, 'abh_writeup_draft', '1' );
	if ( ! get_post_meta( $post_id, 'abh_writeup_draft_when', true ) ) {
		update_post_meta( $post_id, 'abh_writeup_draft_when', current_time( 'mysql' ) );
	}
	// A draft has no go-live morning. Dropping the pending time closes the gap so
	// the drafts behind it keep the pattern clocks.
	delete_post_meta( $post_id, 'abh_writeup_pending_at' );
	abh_writeup_pack_timed_queue( 0, 0, 'pending' );
	return true;
}

/**
 * Future time reserved on a draft, which does not publish it.
 *
 * @param int $post_id Movie post ID.
 * @return int Unix timestamp, or 0 when none is pending.
 */
function abh_writeup_pending_ts( $post_id ) {
	$raw = (string) get_post_meta( (int) $post_id, 'abh_writeup_pending_at', true );
	if ( $raw === '' || ! function_exists( 'abh_timestamp_from_site_datetime' ) ) {
		return 0;
	}
	$ts = (int) abh_timestamp_from_site_datetime( $raw );
	return $ts > time() ? $ts : 0;
}

/**
 * Whether the movie has a writeup (homepage / Facebook candidate), vs a search-only catalog page.
 *
 * @param int $post_id Movie post ID.
 */
function abh_movie_has_writeup( $post_id ) {
	$text = get_post_meta( (int) $post_id, 'abh_editorial', true );
	return is_string( $text ) && trim( $text ) !== '';
}

/**
 * A published movie page with no writeup yet.
 *
 * @param int $post_id Movie post ID.
 * @return bool
 */
function abh_movie_is_catalog( $post_id ) {
	$post_id = (int) $post_id;
	$post    = get_post( $post_id );
	if ( ! $post || $post->post_status !== 'publish' ) {
		return false;
	}
	if ( abh_writeup_is_draft( $post_id ) ) {
		return false;
	}
	return ! abh_movie_has_writeup( $post_id );
}

/**
 * Catalog page a visitor actually sees: no writeup, or a draft/held writeup.
 * Staff preview of an unpublished writeup is not this view.
 *
 * @param int $post_id Movie post ID.
 * @return bool
 */
function abh_movie_visitor_sees_catalog( $post_id ) {
	$post_id = (int) $post_id;
	$post    = get_post( $post_id );
	if ( ! $post || $post->post_status !== 'publish' ) {
		return false;
	}
	if ( function_exists( 'abh_movie_previewing' ) && abh_movie_previewing( $post_id ) ) {
		return false;
	}
	if ( function_exists( 'abh_writeup_is_unpublished' ) && abh_writeup_is_unpublished( $post_id ) ) {
		return true;
	}
	return function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $post_id );
}

function abh_movie_editorial( $post_id = 0, $public = false ) {
	$post_id = $post_id ? (int) $post_id : get_the_ID();
	if ( ! $post_id ) {
		return '';
	}
	$text = get_post_meta( $post_id, 'abh_editorial', true );
	$text = is_string( $text ) ? trim( $text ) : '';
	if ( $text !== '' && function_exists( 'abh_fb_clean_writeup' ) ) {
		$text = abh_fb_clean_writeup( $text );
	}
	if ( $text !== '' && abh_writeup_is_unpublished( $post_id ) && ! abh_movie_previewing( $post_id ) && ( $public || ! current_user_can( 'edit_post', $post_id ) ) ) {
		return '';
	}
	return $text;
}

function abh_movie_editorial_html( $post_id = 0 ) {
	$text = abh_movie_editorial( $post_id, true );
	if ( $text === '' ) {
		return '';
	}
	return wpautop( esc_html( $text ) );
}

/**
 * Image URL for the movie-page gallery.
 *
 * Prefer a file that is on disk. If that check fails, still use the attachment
 * URL the movie editor shows, so photos added on Compose are not waiting on a
 * Facebook sync. Facebook CDN URLs stay out.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $size          Image size.
 * @return string
 */
function abh_movie_gallery_image_url( $attachment_id, $size = 'large' ) {
	$attachment_id = (int) $attachment_id;
	if ( $attachment_id < 1 ) {
		return '';
	}
	$url = '';
	if ( function_exists( 'abh_usable_attachment_url' ) ) {
		$url = abh_usable_attachment_url( $attachment_id, $size );
	}
	if ( $url === '' ) {
		$url = (string) wp_get_attachment_image_url( $attachment_id, $size );
	}
	if ( $url === '' ) {
		$url = (string) wp_get_attachment_url( $attachment_id );
	}
	if ( $url === '' ) {
		return '';
	}
	if ( function_exists( 'abh_is_fbcdn_url' ) && abh_is_fbcdn_url( $url ) ) {
		return '';
	}
	return $url;
}

function abh_movie_fb_images_html( $post_id = 0, $max_visible = 0 ) {
	$post_id = $post_id ? (int) $post_id : get_the_ID();
	if ( ! $post_id ) {
		return '';
	}
	$catalog_view = function_exists( 'abh_movie_visitor_sees_catalog' )
		? abh_movie_visitor_sees_catalog( $post_id )
		: ( function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $post_id ) );
	if ( $catalog_view && $max_visible <= 0 ) {
		$max_visible = 2;
	}
	if ( function_exists( 'abh_movie_ensure_catalog_stills' ) && ( $catalog_view || ( function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( $post_id ) ) ) ) {
		abh_movie_ensure_catalog_stills( $post_id );
	}
	$gallery = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $post_id ) : array();
	if ( ! $gallery ) {
		$ids = get_post_meta( $post_id, 'abh_fb_image_ids', true );
		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				$gallery[] = array( 'type' => 'id', 'id' => (int) $id );
			}
		}
	}
	if ( $catalog_view && $gallery && function_exists( 'abh_writeup_gallery_item' ) ) {
		$tmdb = array();
		foreach ( $gallery as $entry ) {
			$item = abh_writeup_gallery_item( $entry );
			if ( is_array( $item ) && isset( $item['type'] ) && $item['type'] === 'tmdb' ) {
				$tmdb[] = $item;
			}
		}
		$gallery = $max_visible > 0 ? array_slice( $tmdb, 0, $max_visible ) : $tmdb;
	}
	if ( ! $gallery ) {
		return '';
	}
	$items    = array();
	$visible  = 0;
	$max_visible = (int) $max_visible;
	foreach ( $gallery as $entry ) {
		$full      = '';
		$thumb_url = '';
		$alt       = '';
		if ( function_exists( 'abh_writeup_gallery_item_urls' ) ) {
			$urls      = abh_writeup_gallery_item_urls( $entry, 'w500', 'w1280' );
			$full      = $urls['full'];
			$thumb_url = $urls['thumb'];
		}
		if ( isset( $entry['type'] ) && $entry['type'] === 'id' ) {
			$id = (int) $entry['id'];
			if ( $full === '' ) {
				$full = abh_movie_gallery_image_url( $id, 'large' );
			}
			if ( $thumb_url === '' ) {
				$thumb_url = abh_movie_gallery_image_url( $id, 'medium_large' );
			}
			$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
			$alt = is_string( $alt ) ? $alt : '';
		}
		if ( $full === '' && $thumb_url === '' ) {
			continue;
		}
		if ( $full === '' ) {
			$full = $thumb_url;
		}
		if ( $thumb_url === '' ) {
			$thumb_url = $full;
		}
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
	$pin = function_exists( 'abh_profile_collage_stills_pin_button' )
		? abh_profile_collage_stills_pin_button( function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '', $post_id )
		: '';
	// Sit on the stills grid, not on a thumb, so the control is for the
	// set rather than one frame.
	return '<div class="movie-editorial-images">' . implode( '', $items ) . $pin . '</div>';
}

add_action(
	'wp_footer',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		?>
<style>
body.single-movie .poster-hero img:not(.poster-hero-blur){cursor:zoom-in}
#abh-image-lightbox .abh-lightbox-close,
#abh-image-lightbox .abh-lightbox-prev,
#abh-image-lightbox .abh-lightbox-next{appearance:none;-webkit-appearance:none;position:absolute;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;margin:0;padding:0;border:0;border-radius:50%;background:rgba(30,48,60,.88)!important;color:#e8eff4!important;font-size:0;line-height:0;overflow:hidden;box-shadow:none;cursor:pointer;}
#abh-image-lightbox .abh-lightbox-close svg,
#abh-image-lightbox .abh-lightbox-prev svg,
#abh-image-lightbox .abh-lightbox-next svg{display:block;width:18px;height:18px;}
#abh-image-lightbox .abh-lightbox-close{top:12px;right:16px;width:44px;height:44px;}
#abh-image-lightbox .abh-lightbox-prev,
#abh-image-lightbox .abh-lightbox-next{top:50%;width:44px;height:44px;transform:translateY(-50%);}
#abh-image-lightbox .abh-lightbox-prev{left:8px;}
#abh-image-lightbox .abh-lightbox-next{right:8px;}
#abh-image-lightbox .abh-lightbox-close:hover,
#abh-image-lightbox .abh-lightbox-close:focus-visible{background:#F4C15A!important;color:#1a2a35!important;outline:none;}
#abh-image-lightbox .abh-lightbox-prev:hover,
#abh-image-lightbox .abh-lightbox-next:hover,
#abh-image-lightbox .abh-lightbox-prev:focus-visible,
#abh-image-lightbox .abh-lightbox-next:focus-visible{background:#F4C15A!important;color:#1a2a35!important;transform:translateY(-50%);outline:none;}
</style>
<div id="abh-image-lightbox" class="abh-lightbox" hidden>
  <button type="button" class="abh-lightbox-close" aria-label="Close"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
  <button type="button" class="abh-lightbox-prev" aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline points="15 6 9 12 15 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
  <img class="abh-lightbox-img" alt="" />
  <button type="button" class="abh-lightbox-next" aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><polyline points="9 6 15 12 9 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var box = document.getElementById("abh-image-lightbox");
  if (!box) return;
  var items = [];
  var poster = document.querySelector(".single-movie .poster-hero img:not(.poster-hero-blur)");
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
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( $hook !== 'post.php' && $hook !== 'post-new.php' ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== 'movie' ) {
			return;
		}
		wp_enqueue_media();
	}
);

add_action(
	'add_meta_boxes',
	function () {
		add_meta_box(
			'abh_editorial',
			'Page writeup',
			function ( $post ) {
				wp_nonce_field( 'abh_editorial', 'abh_editorial_nonce' );
				$text    = abh_movie_editorial( $post->ID );
				$source  = get_post_meta( $post->ID, 'abh_fb_post_url', true );
				$fb_id   = (string) get_post_meta( $post->ID, 'abh_fb_post_id', true );
				$can_fb  = function_exists( 'abh_fb_can_push' ) && abh_fb_can_push();
				$error   = (string) get_post_meta( $post->ID, 'abh_fb_push_error', true );
				echo '<p>Shown at the top of the movie page. The site is the source of truth — Facebook no longer overwrites this automatically.</p>';
				if ( function_exists( 'abh_compose_writeup_url' ) && function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup() ) {
					echo '<p><a class="button" href="' . esc_url( abh_compose_writeup_url( $post->ID ) ) . '">Edit Writeup</a></p>';
				}
				$claude_is_draft   = function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $post->ID );
				$claude_is_catalog = ! $claude_is_draft && function_exists( 'abh_movie_has_writeup' ) && ! abh_movie_has_writeup( $post->ID );
				$can_claude        = function_exists( 'abh_user_can_compose_writeup' )
					&& abh_user_can_compose_writeup()
					&& function_exists( 'abh_claude_api_key' )
					&& abh_claude_api_key() !== '';
				// Capability only. A search source that is not set up yet still
				// gets a button, disabled, with the settings hint in its title.
				$can_physical      = function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup();
				$physical_buttons  = $can_physical && function_exists( 'abh_physical_search_buttons' ) ? abh_physical_search_buttons() : array();
				$physical_catalogs = function_exists( 'abh_physical_catalog_any_ready' ) && abh_physical_catalog_any_ready();
				// The disc search is its own provider on its own key, so the
				// prompt box is named for whoever is set to answer it.
				$physical_provider = function_exists( 'abh_physical_provider_label' ) ? abh_physical_provider_label() : 'Claude';
				// Capability plus the chosen provider's key. Independent of
				// $claude_ready, because the check may well run on DeepSeek.
				$fact_check_ready  = function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup()
					&& function_exists( 'abh_claude_fact_check_ready' ) && abh_claude_fact_check_ready();
				$claude_ready      = $can_claude && ( $claude_is_draft || $claude_is_catalog );
				if ( $claude_ready ) {
					$saved_angle   = (string) get_post_meta( $post->ID, 'abh_claude_angle', true );
					$saved_related = function_exists( 'abh_claude_related_cards' ) ? abh_claude_related_cards( get_post_meta( $post->ID, 'abh_claude_related_ids', true ) ) : array();
					echo '<div class="abh-claude-brief">';
					echo '<div><p><label for="abh_claude_angle"><strong>Angle for Claude</strong> <span style="font-weight:400;color:#646970">(optional)</span></label></p>';
					echo '<textarea name="abh_claude_angle" id="abh_claude_angle" rows="1" placeholder="' . esc_attr( 'Example: "Requiem" is alternate take on "Emily Rose" story' ) . '">' . esc_textarea( $saved_angle ) . '</textarea>';
					echo '<p class="description">Sent with Draft with Claude. It guides the piece. Update the movie to keep it with the draft.</p></div>';
					echo '<div><p><label for="abh_claude_related_query"><strong>Related posts on the site</strong> <span style="font-weight:400;color:#646970">(optional)</span></label></p>';
					echo '<input type="search" id="abh_claude_related_query" placeholder="Search writeups…" />';
					echo '<ul id="abh_claude_related_results" hidden style="list-style:none;margin:.5rem 0 0;padding:0;border:1px solid #dcdcde;border-radius:6px;max-height:16rem;overflow:auto"></ul>';
					echo '<ul id="abh_claude_related_picks" style="list-style:none;margin:.5rem 0 0;padding:0;display:flex;flex-wrap:wrap;gap:.4rem"></ul>';
					echo '<input type="hidden" name="abh_claude_related_ids" id="abh_claude_related_ids" value="' . esc_attr( implode( ',', array_map( 'intval', wp_list_pluck( $saved_related, 'id' ) ) ) ) . '" />';
					echo '<p class="description">Attach a writeup already on the site when the angle depends on it. Up to three.</p></div>';
					echo '</div>';
					echo '<style>.abh-claude-brief{display:grid;grid-template-columns:1fr 1fr;gap:1.25rem;align-items:start;margin:0 0 .75rem}.abh-claude-brief label{display:block}.abh-claude-brief input[type=search],.abh-claude-brief textarea{width:100%;max-width:100%;height:30px;min-height:30px;box-sizing:border-box;line-height:28px;padding:0 8px}.abh-claude-brief textarea{resize:vertical;overflow:auto}@media (max-width:782px){.abh-claude-brief{grid-template-columns:1fr}}</style>';
					echo '<script>window.abhClaudeRelated = ' . wp_json_encode( $saved_related ) . ';</script>';
				}
				echo '<p style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;margin:0 0 .35rem">';
				echo '<span style="display:inline-flex;align-items:baseline;gap:.5rem"><label for="abh_editorial_text"><strong>Writeup</strong></label> <span id="abh_editorial_words" class="description"></span></span>';
				if ( $claude_ready || $fact_check_ready ) {
					echo '<span style="display:inline-flex;gap:.5rem">';
					if ( $claude_ready ) {
						echo '<button type="button" class="button" id="abh_editorial_claude">Draft With Claude</button>';
					}
					if ( $fact_check_ready ) {
						echo '<button type="button" class="button" id="abh_editorial_fact_check" title="Check the claims in this writeup against the web">Fact Check</button>';
					}
					if ( $claude_ready && $fact_check_ready ) {
						// Draft, check and re-draft in one action: the round
						// the buttons above make by hand. It rests on both
						// keys, so it shows only where every step of it can
						// run. Its script reads the button, so a site without
						// one drafts and checks the way it always did.
						echo '<button type="button" class="button" id="abh_editorial_draft_check" title="Draft with Claude, check that draft against the web, then re-draft from what the check flags">Draft With Fact Check</button>';
					}
					echo '</span>';
				}
				echo '</p>';
				echo '<textarea id="abh_editorial_text" name="abh_editorial" rows="12" style="width:100%">' . esc_textarea( $text ) . '</textarea>';
				// What the last check left on the film, shown the way Compose
				// shows it: who ran it, when, how many claims were flagged, and
				// whether the writeup has moved since. Read-only, admin-only
				// for now — see abh_claude_fact_check_note() — and hidden until
				// this film has been checked at all.
				$fact_check_note = ( $fact_check_ready && function_exists( 'abh_claude_fact_check_note' ) ) ? abh_claude_fact_check_note( $post->ID ) : '';
				echo '<p class="description" id="abh_editorial_fact_check_record"' . ( '' === $fact_check_note ? ' hidden' : '' ) . '>' . esc_html( $fact_check_note ) . '</p>';
				// The pages the check read, under the line that says who ran
				// it. Staff only, and a receipt for the check rather than
				// citations for the prose — see abh_writeup_sources_markup().
				// Rendered here so the record reads on load, and replaced from
				// the check response when one finishes without a reload.
				if ( $fact_check_ready ) {
					$fact_check_sources = function_exists( 'abh_writeup_sources_html' ) ? abh_writeup_sources_html( $post->ID ) : '';
					echo '<div class="abh-writeup-sources" id="abh_editorial_sources"' . ( '' === $fact_check_sources ? ' hidden' : '' ) . '>' . $fact_check_sources . '</div>';
				}
				if ( $fact_check_ready ) {
					// Read-only. The report lands here and nothing else on the
					// page moves. Same three states as the Compose panel.
					echo '<style>.abh-fact-check{margin:.6rem 0 0;padding:.75rem 1rem;background:#fff8e5;border:1px solid #dcdcde;border-left:4px solid #dba617;border-radius:4px}.abh-fact-check[hidden]{display:none}.abh-fact-check.is-clean{background:#edfaef;border-left-color:#00a32a}.abh-fact-check.is-error{background:#fcf0f1;border-left-color:#d63638}.abh-fact-check-head{margin:0 0 .4rem}.abh-fact-check-wait{display:flex;align-items:center;gap:.6rem;margin:0 0 .5rem}.abh-fact-check-wait[hidden]{display:none}.abh-fact-check-bar{flex:1 1 auto;height:6px;background:#ecd9a4;border-radius:3px;overflow:hidden}.abh-fact-check-bar span{display:block;width:32%;height:100%;background:#dba617;border-radius:3px;animation:abh-fact-check-sweep 1.5s ease-in-out infinite}.abh-fact-check.is-clean .abh-fact-check-bar span{background:#00a32a}.abh-fact-check.is-error .abh-fact-check-bar span{background:#d63638}.abh-fact-check-clock{color:#646970;font-variant-numeric:tabular-nums;white-space:nowrap}@keyframes abh-fact-check-sweep{0%{margin-left:-32%}100%{margin-left:100%}}@media (prefers-reduced-motion:reduce){.abh-fact-check-bar span{animation:none;width:100%}}.abh-fact-check-body{white-space:pre-wrap}.abh-report-borrowed{margin:.6rem 0 0;padding:.75rem 1rem;background:#fff;border:1px solid #dcdcde;border-left:4px solid #d63638;border-radius:6px}.abh-report-borrowed[hidden]{display:none}.abh-report-borrowed p{margin:0 0 .5rem}.abh-report-borrowed ul{margin:0;padding-left:1.25rem;list-style:disc}.abh-report-borrowed li{margin:0 0 .5rem}.abh-report-borrowed-src{font-weight:600}.abh-report-borrowed q{font-style:italic}.abh-fact-check-actions{margin:.6rem 0 0}.abh-fact-check-redo[hidden]{display:none}.abh-writeup-sources{margin:.5rem 0 0;padding:.6rem .9rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:4px}.abh-writeup-sources[hidden]{display:none}.abh-writeup-sources-head{margin:0 0 .35rem}.abh-writeup-sources ul{margin:0;padding-left:1.2rem;list-style:disc}.abh-writeup-sources li{margin:0 0 .2rem}.abh-writeup-sources-host{color:#646970}</style>';
					echo '<div class="abh-fact-check" id="abh_editorial_fact_check_box" hidden>';
					echo '<p class="abh-fact-check-head"><strong>Fact check</strong> <span class="description" id="abh_editorial_fact_check_meta">Claims that are wrong or that the search could not confirm are listed, with a hook under them when the facts turned one up. Nothing here edits the writeup.</span></p>';
					// The reply is one blocking request, so there is no percentage
					// to show. The bar sweeps and the clock counts the seconds
					// against the two minutes the door waits before it gives up.
					echo '<div class="abh-fact-check-wait" id="abh_editorial_fact_check_wait" hidden><div class="abh-fact-check-bar" role="progressbar" aria-label="Checking the draft against the web"><span></span></div><span class="abh-fact-check-clock" id="abh_editorial_fact_check_clock">0:00</span></div>';
					echo '<div class="abh-fact-check-body" id="abh_editorial_fact_check_report"></div>';
					// The report is prose an editor may paste into the post, so a
					// passage it took from the film's own synopsis or tagline is
					// called out here, before anyone copies a line.
					echo '<div class="abh-report-borrowed" id="abh_editorial_fact_check_borrowed" hidden></div>';
					if ( $claude_ready ) {
						// The panel's one control that rewrites the writeup:
						// the findings go back to the draft behind the same
						// confirm the Draft With Claude button uses, so the
						// check itself still writes nothing. Hidden until a
						// report has a finding to hand back.
						echo '<p class="abh-fact-check-actions"><button type="button" class="button abh-fact-check-redo" id="abh_editorial_fact_check_redo" hidden>Re-draft From Findings</button></p>';
					}
					echo '</div>';
				}
				if ( $claude_ready ) {
					$claude_nonce = wp_create_nonce( 'abh_claude_draft' );
					$claude_manual = get_post_meta( $post->ID, 'abh_manual_movie', true ) === '1';
					$claude_tmdb   = '';
					if ( preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
						$claude_tmdb = (string) (int) $post->post_name;
					} elseif ( function_exists( 'abh_normalize_tmdb_id' ) ) {
						$claude_tmdb = abh_normalize_tmdb_id( get_post_meta( $post->ID, 'cf_tmdb_id', true ) );
					}
					$related_nonce = wp_create_nonce( 'abh_claude_related' );
					$claude_keep = $claude_is_catalog
						? 'Update the movie to save it as a draft. It stays off the site until you publish.'
						: 'Update the movie to keep the draft.';
					echo '<p class="description" id="abh_editorial_claude_status">Uses the five Facebook writeups that brought the most hits to the site — the landings the site counts on the Facebook channel over the last 90 days — then the most engagement. It opens on a fact about the film rather than a summary of the plot. The angle and related posts go with that request. It fills the writeup only. ' . esc_html( $claude_keep ) . '</p>';
					// What the draft is told to open on, on the screen the draft is
					// asked for. Read from the film and not from the network: a
					// screen must not wait on an article, so the read happens when a
					// draft runs or when staff press the button in Compose.
					$notes      = trim( (string) get_post_meta( $post->ID, 'cf_production_notes', true ) );
					$notes_from = function_exists( 'abh_production_notes_source' ) ? abh_production_notes_source( $post->ID ) : '';
					$notes_hook = function_exists( 'abh_production_notes_hook' ) ? abh_production_notes_hook( $post->ID ) : '';
					$notes_edit = add_query_arg(
						array(
							'post_type' => 'movie',
							'page'      => 'abh-compose-writeup',
							'movie'     => (int) $post->ID,
						),
						admin_url( 'edit.php' )
					);
					echo '<style>.abh-claude-notes{margin:.75rem 0 0;padding:.75rem 1rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px}.abh-claude-notes>summary{cursor:pointer;font-weight:600}.abh-claude-notes-text{margin:.75rem 0 .4rem;max-width:60em;line-height:1.5}.abh-claude-notes p{margin:.4rem 0}</style>';
					echo '<details class="abh-claude-notes">';
					echo '<summary>What this draft opens on</summary>';
					echo '<p class="description">The draft is told to open on what the filmmakers did to get the film made, before it opens on the plot.</p>';
					if ( $notes !== '' ) {
						echo '<p class="abh-claude-notes-text">' . esc_html( $notes ) . '</p>';
						if ( $notes_from !== '' ) {
							echo '<p class="description">Read from <a href="' . esc_url( $notes_from ) . '" target="_blank" rel="noopener noreferrer">the film\'s encyclopedia article</a>.</p>';
						}
						echo '<p><button type="button" class="button" id="abh_editorial_hook" data-hook="' . esc_attr( $notes_hook ) . '" title="Put the first of these facts in the Angle box">Use This Hook</button> <span class="description">Puts the first fact in the Angle box, and the draft follows the angle.</span></p>';
					} else {
						echo '<p class="description">This film carries none yet, so the draft opens on the record. The first draft reads them from the film\'s article where there is one.</p>';
					}
					echo '<p class="description"><a href="' . esc_url( $notes_edit ) . '">' . ( $notes !== '' ? 'Edit the facts in Compose' : 'Read or add them in Compose' ) . '</a>.</p>';
					echo '</details>';
					echo '<script>
(function () {
  var btn = document.getElementById("abh_editorial_hook");
  var angle = document.getElementById("abh_claude_angle");
  if (!btn || !angle) return;
  btn.addEventListener("click", function () {
    var hook = String(btn.getAttribute("data-hook") || "").trim();
    if (!hook) return;
    var line = "Open on this fact: " + hook;
    if (angle.value.trim() !== "" && angle.value.trim() !== line && !window.confirm("Replace the angle with this fact?")) return;
    angle.value = line;
    angle.focus();
  });
})();
</script>';
					if ( function_exists( 'abh_claude_render_style_examples' ) ) {
						echo '<style>.abh-claude-samples{margin:.75rem 0 0;padding:.75rem 1rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px}.abh-claude-samples>summary{cursor:pointer;font-weight:600}.abh-claude-sample{margin:1rem 0 0;padding-top:1rem;border-top:1px solid #dcdcde}.abh-claude-sample:first-of-type{margin-top:.75rem}.abh-claude-sample-title{margin:0 0 .4rem;font-weight:600}.abh-claude-sample-hits{margin:0 0 .5rem;color:#646970;font-size:12px}.abh-claude-sample-text{line-height:1.5}</style>';
						abh_claude_render_style_examples( $post->ID );
					}
					echo '<script>
(function(){
  var btn = document.getElementById("abh_editorial_claude");
  var box = document.getElementById("abh_editorial_text");
  var status = document.getElementById("abh_editorial_claude_status");
  var movieId = ' . wp_json_encode( (string) (int) $post->ID ) . ';
  var relatedNonce = ' . wp_json_encode( $related_nonce ) . ';
  var relatedQuery = document.getElementById("abh_claude_related_query");
  var relatedResults = document.getElementById("abh_claude_related_results");
  var relatedPicksEl = document.getElementById("abh_claude_related_picks");
  var relatedIdsInput = document.getElementById("abh_claude_related_ids");
  var relatedPicks = Array.isArray(window.abhClaudeRelated) ? window.abhClaudeRelated.slice(0, 3) : [];
  var relatedTimer = null;
  function syncRelatedIds() {
    if (relatedIdsInput) relatedIdsInput.value = relatedPicks.map(function (row) { return String(row.id); }).join(",");
  }
  function renderRelatedPicks() {
    if (!relatedPicksEl) return;
    relatedPicksEl.innerHTML = "";
    relatedPicks.forEach(function (row) {
      var li = document.createElement("li");
      li.style.cssText = "display:inline-flex;align-items:center;gap:.35rem;background:#f0f0f1;border-radius:999px;padding:.15rem .35rem .15rem .7rem";
      var label = document.createElement("span");
      label.textContent = (row.title || "") + (row.year ? " (" + row.year + ")" : "");
      var rm = document.createElement("button");
      rm.type = "button";
      rm.textContent = "×";
      rm.setAttribute("aria-label", "Remove " + (row.title || "related post"));
      rm.addEventListener("click", function () {
        relatedPicks = relatedPicks.filter(function (item) { return String(item.id) !== String(row.id); });
        syncRelatedIds();
        renderRelatedPicks();
      });
      li.appendChild(label);
      li.appendChild(rm);
      relatedPicksEl.appendChild(li);
    });
    syncRelatedIds();
  }
  renderRelatedPicks();
  if (relatedQuery && relatedResults) {
    relatedQuery.addEventListener("input", function () {
      clearTimeout(relatedTimer);
      var q = relatedQuery.value.trim();
      if (q.length < 2) {
        relatedResults.hidden = true;
        relatedResults.style.display = "none";
        relatedResults.innerHTML = "";
        return;
      }
      relatedTimer = setTimeout(function () {
        var fd = new FormData();
        fd.append("action", "abh_claude_related");
        fd.append("nonce", relatedNonce);
        fd.append("query", q);
        fd.append("movie_id", movieId);
        fetch(ajaxurl, { method: "POST", body: fd, credentials: "same-origin" })
          .then(function (r) { return r.json(); })
          .then(function (json) {
            var movies = json && json.success && json.data && Array.isArray(json.data.movies) ? json.data.movies : [];
            relatedResults.innerHTML = "";
            if (!movies.length) {
              relatedResults.hidden = true;
              relatedResults.style.display = "none";
              return;
            }
            movies.forEach(function (row) {
              var li = document.createElement("li");
              var pick = document.createElement("button");
              pick.type = "button";
              pick.style.cssText = "display:block;width:100%;text-align:left;background:#fff;border:0;padding:.45rem .7rem;cursor:pointer";
              pick.textContent = (row.title || "") + (row.year ? " (" + row.year + ")" : "");
              pick.addEventListener("click", function () {
                if (relatedPicks.some(function (item) { return String(item.id) === String(row.id); })) return;
                if (relatedPicks.length >= 3) {
                  if (status) status.textContent = "Three related posts is the limit.";
                  return;
                }
                relatedPicks.push({ id: row.id, title: row.title || "", year: row.year || "" });
                renderRelatedPicks();
                relatedQuery.value = "";
                relatedResults.hidden = true;
                relatedResults.style.display = "none";
                relatedResults.innerHTML = "";
              });
              li.appendChild(pick);
              relatedResults.appendChild(li);
            });
            relatedResults.hidden = false;
            relatedResults.style.display = "block";
          });
      }, 280);
    });
  }
  if (!btn || !box) return;
  btn.addEventListener("click", function(e){
    e.preventDefault();
    if (box.value.trim() && !window.confirm("Replace the writeup with a new Claude draft?")) return;
    btn.disabled = true;
    if (status) status.textContent = "Drafting…";
    var angleEl = document.getElementById("abh_claude_angle");
    var fd = new FormData();
    fd.append("action", "abh_claude_draft");
    fd.append("nonce", ' . wp_json_encode( $claude_nonce ) . ');
    fd.append("mode", ' . wp_json_encode( $claude_manual ? 'manual' : 'tmdb' ) . ');
    fd.append("movie_id", movieId);
    fd.append("tmdb_id", ' . wp_json_encode( $claude_tmdb ) . ');
    fd.append("angle", angleEl ? angleEl.value : "");
    fd.append("related_ids", relatedIdsInput ? relatedIdsInput.value : "");
    var promptEl = document.getElementById("abh_claude_physical_prompt");
    fd.append("prompt", promptEl ? promptEl.value : "");
    fetch(ajaxurl, { method: "POST", body: fd, credentials: "same-origin" })
      .then(function(r){ return r.json().then(function(json){ return { json: json }; }); })
      .then(function(res){
        var json = res.json || {};
        if (!json.success) {
          if (status) status.textContent = (json.data && json.data.message) ? json.data.message : "Draft failed.";
          return;
        }
        box.value = (json.data && json.data.writeup) ? json.data.writeup : "";
        box.dispatchEvent(new Event("input", { bubbles: true }));
        var photoIds = json.data && json.data.tokens ? json.data.tokens : (json.data && json.data.ids ? json.data.ids : []);
        photoIds = (photoIds || []).map(function (id) { return String(id || "").trim(); }).filter(Boolean);
        var hidden = document.getElementById("abh_image_ids");
        if (photoIds.length && hidden && !hidden.value) {
          hidden.value = photoIds.join(",");
          hidden.dispatchEvent(new Event("abh-stills"));
        }
        var editions = json.data && json.data.editions ? json.data.editions : [];
        var editor = window.abhEditionEditor;
        if (editions.length && editor && editor.merge && !editor.hasValues()) {
          editor.merge(editions);
        }
        var discs = editions.length ? " " + editions.length + " disc edition" + (editions.length === 1 ? "" : "s") + " are in Physical media." : "";
        if (status) status.textContent = "Draft is in the writeup." + (photoIds.length ? " " + photoIds.length + " TMDB stills are in the gallery." : "") + discs + " Viewing options were left as they are. " + ' . wp_json_encode( $claude_keep ) . ';
      })
      .catch(function(){
        if (status) status.textContent = "Draft failed. Try again.";
      })
      .then(function(){ btn.disabled = false; });
  });
})();
</script>';
				}
				if ( $fact_check_ready ) {
					// The facts come from the movie's own meta, which is richer
					// than the fields on this screen, so the request asks for
					// mode=tmdb with the post id. A film with no meta falls back
					// to a check with no facts; the draft is what gets read.
					$fact_nonce = wp_create_nonce( 'abh_claude_draft' );
					$fact_tmdb  = '';
					if ( preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
						$fact_tmdb = (string) (int) $post->post_name;
					} elseif ( function_exists( 'abh_normalize_tmdb_id' ) ) {
						$fact_tmdb = abh_normalize_tmdb_id( get_post_meta( $post->ID, 'cf_tmdb_id', true ) );
					}
					// The mode the Draft With Claude button above sends. The
					// round asks for its first draft the same way, so a film
					// typed by hand drafts the way the button drafts it.
					$fact_manual = get_post_meta( $post->ID, 'abh_manual_movie', true ) === '1' ? 'manual' : 'tmdb';
					echo '<script>
(function(){
  var btn = document.getElementById("abh_editorial_fact_check");
  var box = document.getElementById("abh_editorial_text");
  var panel = document.getElementById("abh_editorial_fact_check_box");
  var report = document.getElementById("abh_editorial_fact_check_report");
  var wait = document.getElementById("abh_editorial_fact_check_wait");
  var clock = document.getElementById("abh_editorial_fact_check_clock");
  var meta = document.getElementById("abh_editorial_fact_check_meta");
  // The line a finished check leaves behind, under the writeup box.
  var record = document.getElementById("abh_editorial_fact_check_record");
  // The pages that check read, under the line.
  var sources = document.getElementById("abh_editorial_sources");
  var ticks = 0, timer = 0, running = false;
  // The findings a report carries, which is what the Re-draft button hands back
  // to the draft. Empty means no report, a clean report, or a report that only
  // turned up a hook, and the button stays away.
  var redo = document.getElementById("abh_editorial_fact_check_redo");
  var findings = [];
  // A round is out, and the same guard the wait row uses covers it: a reload
  // mid-draft or mid-re-draft throws paid work away just as a check does.
  var chaining = false;
  // The findings in a report, read out of the shape the check is held to: a
  // line that starts with a hyphen and carries the separator. The hook is left
  // behind on purpose: it names a fact worth building a writeup around, which
  // belongs in the Angle box, and a draft handed one as a correction would be
  // shaped by a suggestion nobody chose. The server reads the report back the
  // same way, in abh_claude_report_findings(), and only its reading is sent.
  function reportFindings(text){
    return String(text || "").split(/\r\n|\r|\n/).map(function(line){ return line.trim(); })
      .filter(function(line){
        return /^[-*\u2022]\s*\S/.test(line)
          && line.indexOf(" - ") > -1
          && !/^[-*\u2022]\s*hook\b/i.test(line);
      });
  }
  function elapsed(n){
    var m = Math.floor(n / 60), s = n % 60;
    return m + ":" + (s < 10 ? "0" : "") + s;
  }
  function startClock(){
    running = true;
    if (!wait || !clock) return;
    ticks = 0;
    clock.textContent = "0:00";
    wait.hidden = false;
    timer = window.setInterval(function(){
      ticks++;
      if (ticks === 90) { clock.textContent = "1:30, still searching"; return; }
      clock.textContent = elapsed(ticks);
    }, 1000);
  }
  function stopClock(){
    running = false;
    if (timer) { window.clearInterval(timer); timer = 0; }
    if (wait) wait.hidden = true;
  }
  var movieId = ' . (int) $post->ID . ';
  // The mode the Draft With Claude button above sends, so the round asks for
  // its first draft the way that button asks for one.
  var draftMode = ' . wp_json_encode( $fact_manual ) . ';
  if (!btn || !box || !panel || !report) return;
  // The report lives in this page and nowhere else, so a reload or a navigation
  // mid-check throws a paid-for answer away. Say so.
  window.addEventListener("beforeunload", function(e){
    if (!running && !chaining) return;
    e.preventDefault();
    e.returnValue = "";
  });
  function took(n){
    return n < 60 ? n + (n === 1 ? " second" : " seconds") : elapsed(n);
  }
  // The wait and the answer land under the writeup box, a screen below the
  // button that asked for them on a laptop: bring the panel up when it is not
  // already readable, and leave a page someone is reading alone.
  function bring(){
    if (panel.hidden) return;
    var rect = panel.getBoundingClientRect();
    var bar = document.getElementById("wpadminbar");
    var lead = bar ? bar.offsetHeight : 0;
    if (rect.top >= lead && rect.bottom <= window.innerHeight) return;
    var still = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    window.scrollTo({
      top: Math.max(0, rect.top + (window.pageYOffset || 0) - lead - 12),
      behavior: still ? "auto" : "smooth"
    });
  }
  function show(state, text){
    panel.hidden = false;
    panel.classList.remove("is-clean", "is-error");
    if (state) panel.classList.add(state);
    report.textContent = text || "";
    bring();
  }
  var borrowed = document.getElementById("abh_editorial_fact_check_borrowed");
  // The check judges the writeup against the film\'s own synopsis and tagline,
  // so an answer that comes back in TMDB\'s words is the one line an editor must
  // not copy into the post. The server counts the matching passages, and they
  // are shown here the way a draft\'s are shown under the Compose box.
  function renderBorrowed(rows){
    if (!borrowed) return;
    borrowed.textContent = "";
    rows = Array.isArray(rows) ? rows : [];
    if (!rows.length) { borrowed.hidden = true; return; }
    var head = document.createElement("p");
    var strong = document.createElement("strong");
    strong.textContent = rows.length === 1
      ? "This report repeats a passage from the film\'s own synopsis or tagline."
      : "This report repeats " + rows.length + " passages from the film\'s own synopsis or tagline.";
    head.appendChild(strong);
    head.appendChild(document.createTextNode(" Do not paste that wording into the post."));
    borrowed.appendChild(head);
    var list = document.createElement("ul");
    rows.forEach(function(row){
      var li = document.createElement("li");
      if (row && row.source) {
        var source = document.createElement("span");
        source.className = "abh-report-borrowed-src";
        source.textContent = row.source;
        li.appendChild(source);
        li.appendChild(document.createTextNode(" "));
      }
      var quote = document.createElement("q");
      quote.textContent = row && row.text ? row.text : "";
      li.appendChild(quote);
      li.appendChild(document.createTextNode(" "));
      var count = document.createElement("span");
      count.className = "description";
      count.textContent = (row && row.words ? row.words : 0) + " words";
      li.appendChild(count);
      list.appendChild(li);
    });
    borrowed.appendChild(list);
    borrowed.hidden = false;
  }
  // One checking body for both controls that ask for a check: the button above
  // and the Draft With Fact Check round. The round checks the draft it just put
  // in the box, so its check has to be the check the button runs, down to the
  // facts the handler reads for itself.
  function checkFields(text){
    var fd = new FormData();
    fd.append("action", "abh_claude_fact_check");
    fd.append("nonce", ' . wp_json_encode( $fact_nonce ) . ');
    fd.append("mode", "tmdb");
    fd.append("movie_id", String(movieId));
    fd.append("tmdb_id", ' . wp_json_encode( $fact_tmdb ) . ');
    fd.append("writeup", text);
    return fd;
  }
  // The call itself, so the round fails the way the button fails and reports
  // the sentence the handler sent rather than a guess of its own.
  function checkSend(fd){
    return fetch(ajaxurl, { method: "POST", body: fd, credentials: "same-origin" })
      .then(function(r){ return r.json().then(function(json){ return { json: json }; }); })
      .then(function(res){
        var json = res.json || {};
        if (!json.success) {
          var said = new Error((json.data && json.data.message) ? json.data.message : "The fact check failed.");
          said.said = true;
          throw said;
        }
        return json;
      });
  }
  // The answer as the panel shows it, and the findings it leaves for the
  // Re-draft button. The findings are returned so a caller that runs the check
  // as one step of a round can see whether there is anything to re-draft by.
  function applyReport(json){
    var out = (json.data && json.data.report) ? json.data.report : "";
    if (/^no factual problems found\.?(\s*\n+\s*hook:[\s\S]*)?$/i.test(out.trim())) {
      show("is-clean", out.trim());
    } else {
      show("", out);
    }
    renderBorrowed(json.data && json.data.borrowings ? json.data.borrowings : []);
    // Only a report with a finding in it has anything to hand back to the
    // draft, so that is when the button appears. A clean answer, or one that
    // only turned up a hook, leaves it away.
    findings = reportFindings(out);
    if (redo) redo.hidden = !findings.length;
    var seconds = (json.data && json.data.seconds) ? Number(json.data.seconds) : 0;
    if (meta && seconds > 0) {
      meta.textContent = "Checked against the web with " + ((json.data && json.data.provider) ? json.data.provider : "the provider")
        + " in " + took(seconds) + ". Claims that are wrong or that the search could not confirm are listed, with a hook under them when the facts turned one up. Nothing here edits the writeup.";
    }
    // The check left a record on the film, and the door sends it back ready
    // to show, so neither panel has to build the line. Empty means there was
    // no film to hang one on, and the line stays away rather than saying
    // nothing was checked.
    if (record) {
      var checked = (json.data && json.data.checked) ? json.data.checked : "";
      record.textContent = checked;
      record.hidden = !checked;
    }
    // The pages the check read travel back laid out by the door, so the
    // receipt under the line is right the moment the answer lands. An empty
    // string means the film has no receipt, and the box stays away rather
    // than heading an empty list.
    if (sources) {
      var receipt = (json.data && json.data.sources_html) ? json.data.sources_html : "";
      sources.innerHTML = receipt;
      sources.hidden = !receipt;
    }
    return findings;
  }
  btn.addEventListener("click", function(e){
    e.preventDefault();
    var text = box.value.trim();
    if (!text) {
      show("is-error", "Draft or paste a writeup first, then check it.");
      box.focus();
      return;
    }
    btn.disabled = true;
    // One paid call at a time out of this panel: the round asks for the same
    // box and the same key, so it waits its turn with the button.
    if (chainBtn) chainBtn.disabled = true;
    show("", "Checking the draft against the web. Usually under a minute.");
    renderBorrowed([]);
    // A report is about to be replaced, so the findings the last one offered,
    // and the button that hands them back, go with it rather than sitting over
    // a check that is still out.
    findings = [];
    if (redo) redo.hidden = true;
    startClock();
    checkSend(checkFields(text))
      .then(function(json){ applyReport(json); })
      .catch(function(err){
        show("is-error", (err && err.said && err.message) ? err.message : "The fact check failed. Try again.");
      })
      .then(function(){ stopClock(); btn.disabled = false; if (chainBtn) chainBtn.disabled = false; });
  });
  // One drafting body for every control in this panel that asks for a draft:
  // the Re-draft button under a report and the Draft With Fact Check round.
  // They read the same fields off the same page, so a field added for one of
  // them cannot go missing from another.
  function draftFields(mode){
    var angleEl = document.getElementById("abh_claude_angle");
    var relatedEl = document.getElementById("abh_claude_related_ids");
    var promptEl = document.getElementById("abh_claude_physical_prompt");
    var fd = new FormData();
    fd.append("action", "abh_claude_draft");
    fd.append("nonce", ' . wp_json_encode( $fact_nonce ) . ');
    fd.append("mode", mode);
    fd.append("movie_id", String(movieId));
    fd.append("tmdb_id", ' . wp_json_encode( $fact_tmdb ) . ');
    fd.append("angle", angleEl ? angleEl.value : "");
    fd.append("related_ids", relatedEl ? relatedEl.value : "");
    fd.append("prompt", promptEl ? promptEl.value : "");
    return fd;
  }
  // A re-draft is that same body with the findings folded in: the lines the
  // check flagged, in the shape the draft is told to read them in, and the
  // writeup they were raised against, sent the way the check sends the draft
  // it judges, so the re-draft takes the flagged claims out of this text
  // rather than drafting the film over again. The hook stayed behind on the
  // way in, and the facts come from the meta saved on the film, so a re-draft
  // asks for mode=tmdb the way the check asks for it.
  function redraftFields(notes, correct){
    var fd = draftFields("tmdb");
    fd.append("notes", notes.join("\n"));
    fd.append("writeup", correct);
    return fd;
  }
  // What the drafting handler put in the page: the writeup, the stills it
  // picked and any disc editions it found. The same apply serves a first draft
  // and a re-draft, so the two cannot leave the page in different states.
  function draftApply(json){
    box.value = (json.data && json.data.writeup) ? json.data.writeup : "";
    box.dispatchEvent(new Event("input", { bubbles: true }));
    var ids = json.data && json.data.tokens ? json.data.tokens : [];
    ids = (ids || []).map(function(id){ return String(id || "").trim(); }).filter(Boolean);
    var hidden = document.getElementById("abh_image_ids");
    if (ids.length && hidden && !hidden.value) {
      hidden.value = ids.join(",");
      hidden.dispatchEvent(new Event("abh-stills"));
    }
    var editions = json.data && json.data.editions ? json.data.editions : [];
    var editor = window.abhEditionEditor;
    if (editions.length && editor && editor.merge && !editor.hasValues()) {
      editor.merge(editions);
    }
    return { ids: ids, editions: editions };
  }
  // The call itself, so every caller fails the same way and reports the
  // sentence the handler sent rather than a guess of its own.
  function draftSend(fd){
    return fetch(ajaxurl, { method: "POST", body: fd, credentials: "same-origin" })
      .then(function(r){ return r.json().then(function(json){ return { json: json }; }); })
      .then(function(res){
        var json = res.json || {};
        if (!json.success) {
          var said = new Error((json.data && json.data.message) ? json.data.message : "Draft failed.");
          said.said = true;
          throw said;
        }
        return json;
      });
  }
  // The one control in this panel that rewrites the writeup: the findings go
  // back to the draft, the same call the Draft With Claude button makes, with
  // the same confirm, because it replaces the same box. The check itself still
  // writes nothing, and the line under the report that says so stays true.
  if (redo) {
    redo.addEventListener("click", function(e){
      e.preventDefault();
      if (!findings.length) return;
      if (box.value.trim() && !window.confirm("Replace the writeup with a re-draft written against these findings?")) return;
      redo.disabled = true;
      show("", "Re-drafting with " + findings.length + (findings.length === 1 ? " finding" : " findings") + "…");
      draftSend(redraftFields(findings, box.value.trim()))
        .then(function(json){
          draftApply(json);
          // The report judged the writeup that just went away, so it cannot
          // stand over this one. Say that rather than leave an editor reading
          // it as current, and take the findings with it.
          show("", "A new draft is in the box. That report was about the last one. Run the check again to judge this one.");
          findings = [];
          redo.hidden = true;
        })
        .catch(function(err){
          show("is-error", (err && err.said && err.message) ? err.message : "The re-draft failed. Try again.");
        })
        .then(function(){ redo.disabled = false; });
    });
  }
  // Draft With Fact Check: the round an editor otherwise makes by hand with
  // the three buttons at the top of the writeup — a first draft, the check on
  // that draft, then the re-draft from what the check flags — sent as the
  // three requests those buttons send, in order. Its own script reads this
  // button, so the gate is the page itself: it is only there where both the
  // drafting key and the check key are set. A check that flags nothing ends
  // the round with the draft in the box, because a re-draft with no finding in
  // hand is a second roll at a first draft.
  var chainBtn = document.getElementById("abh_editorial_draft_check");
  if (chainBtn) {
    chainBtn.addEventListener("click", function(e){
      e.preventDefault();
      if (box.value.trim() && !window.confirm("Replace the writeup with a new Claude draft?")) return;
      // Which step the round is on, so a failure names the step that failed
      // rather than the step that came after it.
      var step = "draft";
      chaining = true;
      chainBtn.disabled = true;
      btn.disabled = true;
      if (redo) redo.disabled = true;
      show("", "Drafting…");
      draftSend(draftFields(draftMode))
        .then(function(json){
          draftApply(json);
          var draft = box.value.trim();
          // The check refuses an empty box and spends nothing on it, but the
          // round would then read as a check with no report. Stop here instead
          // and say which step came back empty.
          if (!draft) {
            var empty = new Error("The draft came back empty, so there was nothing to check.");
            empty.own = true;
            throw empty;
          }
          step = "check";
          show("", "The draft is in the box. Checking it against the web…");
          renderBorrowed([]);
          findings = [];
          if (redo) redo.hidden = true;
          startClock();
          return checkSend(checkFields(draft));
        })
        .then(function(json){
          var found = applyReport(json);
          if (!found.length) {
            // The report stays where it is: a clean answer is the one an editor
            // may be reading for the hook the check is allowed to add. The
            // round only says what it did with it, at the end of the report.
            report.textContent = report.textContent + " The draft is in the box and the check flagged nothing to correct, so nothing was re-drafted.";
            return null;
          }
          step = "redraft";
          show("", "The check flagged " + found.length + (found.length === 1 ? " claim" : " claims") + ". Re-drafting…");
          return draftSend(redraftFields(found, box.value.trim()));
        })
        .then(function(json){
          if (!json) return;
          draftApply(json);
          // The report judged the draft that just went away, so it goes the
          // way the Re-draft button sends it.
          show("", "A new draft is in the box. That report was about the last one. Run the check again to judge this one.");
          findings = [];
          if (redo) redo.hidden = true;
        })
        .catch(function(err){
          // A step that stopped itself, and a handler that refused, both say
          // why; a call that never landed says nothing an editor can use, so
          // the step names itself instead.
          var said = (err && (err.said || err.own) && err.message) ? err.message : "";
          if (step === "draft") {
            show("is-error", said || "Draft failed. Try again.");
            return;
          }
          // The draft in the box is the one the step before the failure left,
          // and the panel says which draft that is rather than let an editor
          // guess.
          var failed = said || (step === "redraft" ? "The re-draft failed. Try again." : "The fact check failed. Try again.");
          show("is-error", failed + (step === "redraft"
            ? " The draft that was checked is in the box."
            : " The draft in the box has not been checked."));
        })
        .then(function(){
          stopClock();
          chaining = false;
          chainBtn.disabled = false;
          btn.disabled = false;
          if (redo) redo.disabled = false;
        });
    });
  }
})();
</script>';
				}
				$gallery_items = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $post->ID ) : array();
				$image_tokens  = function_exists( 'abh_writeup_gallery_tokens' ) ? abh_writeup_gallery_tokens( $gallery_items ) : '';
				echo '<p><label><strong>Photos</strong></label></p>';
				echo '<input type="hidden" name="abh_image_ids" id="abh_image_ids" value="' . esc_attr( $image_tokens ) . '" />';
				echo '<input type="hidden" name="abh_tmdb_deleted_paths" id="abh_tmdb_deleted_paths" value="" />';
				echo '<div class="abh-thumbs" id="abh_gallery_preview">';
				foreach ( $gallery_items as $entry ) {
					$urls = function_exists( 'abh_writeup_gallery_item_urls' ) ? abh_writeup_gallery_item_urls( $entry ) : array();
					if ( empty( $urls['thumb'] ) ) {
						continue;
					}
					echo '<div class="abh-thumb" data-id="' . esc_attr( $urls['token'] ) . '" data-full="' . esc_url( $urls['full'] ? $urls['full'] : $urls['thumb'] ) . '">';
					echo '<img src="' . esc_url( $urls['thumb'] ) . '" alt="" />';
					echo '<label class="abh-thumb-delete"><input type="checkbox" value="' . esc_attr( $urls['token'] ) . '" /><span class="screen-reader-text">Mark for deletion</span></label>';
					echo '</div>';
				}
				echo '</div>';
				$tmdb_photos = function_exists( 'abh_tmdb_api_key' ) && abh_tmdb_api_key() !== '' && function_exists( 'abh_tmdb_id_from_movie' ) && abh_tmdb_id_from_movie( $post->ID ) > 0;
				echo '<p>';
				echo '<button type="button" class="button" id="abh_pick_images">Add Photos</button> ';
				echo '<button type="button" class="button" id="abh_tmdb_photos"' . disabled( ! $tmdb_photos, true, false ) . '>' . ( $gallery_items ? 'Pull More TMDB Stills' : 'Pull TMDB Stills' ) . '</button>';
				echo '</p>';
				echo '<p class="description" id="abh_tmdb_photos_status">Drafting a writeup pulls four TMDB stills if the gallery is empty. Pull more adds four at a time, up to twenty. Those stills stay on TMDB’s CDN until you post to Facebook. Click a still to enlarge it. Drag to set the order — on a phone, press and drag. Check stills you do not want; Update drops them and they can show up again in a later pull. Draft TMDB stills drop off the gallery after 14 days unused. Staff photos stay local. Shown in this order on the movie page and when posting to Facebook.</p>';
				echo '<style>
.abh-thumbs{display:flex;flex-wrap:wrap;gap:.5rem;margin:.35rem 0}
.abh-thumbs .abh-thumb{position:relative;width:72px;height:72px;border-radius:4px;overflow:hidden;border:1px solid #c3c4c7;background:#f0f0f1;cursor:zoom-in;touch-action:none;-webkit-user-select:none;user-select:none}
.abh-thumbs .abh-thumb.is-sortable,.abh-thumbs .abh-thumb[draggable="true"]{cursor:grab}
.abh-thumbs .abh-thumb.is-dragging{opacity:.45;cursor:grabbing}
.abh-thumbs .abh-thumb img{width:100%;height:100%;object-fit:cover;display:block;pointer-events:none}
.abh-thumbs .abh-thumb.is-delete{outline:2px solid #b32d2e;outline-offset:1px;opacity:.55}
.abh-thumbs .abh-thumb-delete{position:absolute;left:2px;bottom:2px;z-index:1;margin:0;padding:2px;background:rgba(0,0,0,.55);border-radius:3px;line-height:0;cursor:pointer}
.abh-thumbs .abh-thumb-delete input{margin:0;width:16px;height:16px}
.abh-still-lightbox{position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.82);display:flex;align-items:center;justify-content:center;padding:2rem}
.abh-still-lightbox[hidden]{display:none}
.abh-still-lightbox img{max-width:min(1280px,96vw);max-height:92vh;width:auto;height:auto;object-fit:contain;box-shadow:0 8px 40px rgba(0,0,0,.45);background:#111}
.abh-still-lightbox-close{position:absolute;top:12px;right:16px;width:36px;height:36px;border:0;border-radius:50%;background:rgba(255,255,255,.15);color:#fff;font-size:22px;line-height:1;cursor:pointer}
</style>';
				echo '<script>
(function(){
  var hidden = document.getElementById("abh_image_ids");
  var preview = document.getElementById("abh_gallery_preview");
  var pickBtn = document.getElementById("abh_pick_images");
  var photosBtn = document.getElementById("abh_tmdb_photos");
  var photosStatus = document.getElementById("abh_tmdb_photos_status");
  if (!hidden || !preview || !pickBtn) return;
  var photosNonce = ' . wp_json_encode( wp_create_nonce( 'abh_tmdb_photos' ) ) . ';
  var galleryNonce = ' . wp_json_encode( wp_create_nonce( 'abh_sync_writeup_gallery' ) ) . ';
  var ajaxUrl = ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';
  var movieId = ' . (int) $post->ID . ';
  var galleryTimer = null;
  var dragged = false;
  function closeStill(){
    var box = document.getElementById("abh_still_lightbox");
    if (box) box.hidden = true;
  }
  function openStill(url){
    if (!url) return;
    var box = document.getElementById("abh_still_lightbox");
    if (!box) {
      box = document.createElement("div");
      box.id = "abh_still_lightbox";
      box.className = "abh-still-lightbox";
      box.hidden = true;
      box.innerHTML = "<button type=\\"button\\" class=\\"abh-still-lightbox-close\\" aria-label=\\"Close\\">&times;</button><img alt=\\"\\" />";
      box.addEventListener("click", function(e){
        if (e.target === box || (e.target.classList && e.target.classList.contains("abh-still-lightbox-close"))) closeStill();
      });
      document.addEventListener("keydown", function(e){ if (e.key === "Escape") closeStill(); });
      document.body.appendChild(box);
    }
    box.querySelector("img").src = url;
    box.hidden = false;
  }
  function stillUrl(wrap, done){
    var url = wrap && wrap.dataset ? wrap.dataset.full : "";
    if (url) { done(url); return; }
    var id = wrap ? parseInt(wrap.dataset.id, 10) : 0;
    if (!id || !mediaReady() || !wp.media.attachment) { done(""); return; }
    var att = wp.media.attachment(id);
    att.fetch().then(function(){
      var sizes = att.get("sizes") || {};
      var full = (sizes.large && sizes.large.url) || (sizes.medium_large && sizes.medium_large.url) || att.get("url") || "";
      wrap.dataset.full = full;
      done(full);
    });
  }
  function syncPhotosButton(){
    if (!photosBtn) return;
    photosBtn.textContent = ids().length ? "Pull More TMDB Stills" : "Pull TMDB Stills";
  }
  function persistWriteupGallery(){
    if (!movieId || !galleryNonce) return;
    clearTimeout(galleryTimer);
    galleryTimer = setTimeout(function(){
      var fd = new FormData();
      fd.append("action", "abh_sync_writeup_gallery");
      fd.append("nonce", galleryNonce);
      fd.append("movie_id", String(movieId));
      fd.append("image_ids", ids().join(","));
      fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" }).catch(function(){});
    }, 250);
  }
  function ids(){ return hidden.value ? hidden.value.split(",").map(function(x){return String(x||"").trim();}).filter(Boolean) : []; }
  function deletedIds(){
    var el = document.getElementById("abh_tmdb_deleted_paths");
    return el && el.value ? el.value.split(",").map(function(x){return String(x||"").trim();}).filter(Boolean) : [];
  }
  function setDeletedIds(list){
    var el = document.getElementById("abh_tmdb_deleted_paths");
    if (el) el.value = list.join(",");
  }
  function toggleDeleted(id, on){
    id = String(id || "").trim();
    if (!id) return;
    var have = deletedIds();
    var i = have.indexOf(id);
    if (on && i === -1) have.push(id);
    if (!on && i !== -1) have.splice(i, 1);
    setDeletedIds(have);
  }
  function mediaReady(){ return typeof wp !== "undefined" && wp.media; }
  function syncFromDom(){
    var list = [];
    Array.prototype.forEach.call(preview.querySelectorAll(".abh-thumb"), function(el){
      var id = el.dataset.id ? String(el.dataset.id).trim() : "";
      if (id) list.push(id);
    });
    hidden.value = list.join(",");
  }
  function dragAfter(x, y){
    var best = { offset: -Infinity, element: null };
    Array.prototype.forEach.call(preview.querySelectorAll(".abh-thumb:not(.is-dragging)"), function(child){
      var box = child.getBoundingClientRect();
      var offsetX = x - box.left - box.width / 2;
      var offsetY = y - box.top - box.height / 2;
      var offset = Math.abs(offsetY) > box.height / 2 ? offsetY : offsetX;
      if (offset < 0 && offset > best.offset) best = { offset: offset, element: child };
    });
    return best.element;
  }
  function prepareThumb(wrap){
    wrap.draggable = false;
    wrap.classList.add("is-sortable");
    var img = wrap.querySelector("img");
    if (img) img.draggable = false;
    wrap.addEventListener("dragstart", function(e){
      if (e.target.closest && e.target.closest(".abh-thumb-remove,.abh-thumb-delete")) {
        e.preventDefault();
        return;
      }
      dragged = true;
      wrap.classList.add("is-dragging");
      if (e.dataTransfer) {
        e.dataTransfer.effectAllowed = "move";
        try { e.dataTransfer.setData("text/plain", wrap.dataset.id || ""); } catch (err) {}
      }
    });
    wrap.addEventListener("dragend", function(){
      wrap.classList.remove("is-dragging");
      syncFromDom();
      setTimeout(function(){ dragged = false; }, 0);
    });
  }
  function setIds(list){
    hidden.value = list.join(",");
    render();
    syncPhotosButton();
    persistWriteupGallery();
  }
  hidden.addEventListener("abh-stills", function(){ render(); syncPhotosButton(); persistWriteupGallery(); });
  function render(){
    preview.innerHTML = "";
    var list = ids();
    list.forEach(function(id){
      var wrap = document.createElement("div");
      wrap.className = "abh-thumb";
      wrap.dataset.id = String(id);
      var img = document.createElement("img");
      img.alt = "";
      wrap.appendChild(img);
      var mark = document.createElement("label");
      mark.className = "abh-thumb-delete";
      var cb = document.createElement("input");
      cb.type = "checkbox";
      cb.value = String(id);
      cb.checked = deletedIds().indexOf(String(id)) !== -1;
      if (cb.checked) wrap.classList.add("is-delete");
      var sr = document.createElement("span");
      sr.className = "screen-reader-text";
      sr.textContent = "Mark for deletion";
      cb.addEventListener("change", function(){
        wrap.classList.toggle("is-delete", cb.checked);
        toggleDeleted(id, cb.checked);
      });
      mark.appendChild(cb);
      mark.appendChild(sr);
      wrap.appendChild(mark);
      prepareThumb(wrap);
      preview.appendChild(wrap);
      if (String(id).indexOf("tmdb:") === 0) {
        var path = String(id).slice(5);
        img.src = "https://image.tmdb.org/t/p/w185" + path;
        wrap.dataset.full = "https://image.tmdb.org/t/p/w1280" + path;
        return;
      }
      if (mediaReady() && wp.media.attachment) {
        var att = wp.media.attachment(id);
        att.fetch().then(function(){
          var sizes = att.get("sizes") || {};
          img.src = (sizes.thumbnail && sizes.thumbnail.url) || att.get("url") || "";
          wrap.dataset.full = (sizes.large && sizes.large.url) || (sizes.medium_large && sizes.medium_large.url) || att.get("url") || "";
        });
      }
    });
  }
  function bindDeleteBox(wrap){
    var cb = wrap.querySelector(".abh-thumb-delete input");
    if (!cb || cb.getAttribute("data-abh-bound")) return;
    cb.setAttribute("data-abh-bound", "1");
    cb.addEventListener("change", function(){
      wrap.classList.toggle("is-delete", cb.checked);
      toggleDeleted(wrap.dataset.id || cb.value, cb.checked);
    });
    if (cb.checked) wrap.classList.add("is-delete");
  }
  Array.prototype.forEach.call(preview.querySelectorAll(".abh-thumb"), function(wrap){
    prepareThumb(wrap);
    bindDeleteBox(wrap);
  });
  preview.addEventListener("dragover", function(e){
    var dragging = preview.querySelector(".abh-thumb.is-dragging");
    if (!dragging) return;
    e.preventDefault();
    if (e.dataTransfer) e.dataTransfer.dropEffect = "move";
    var after = dragAfter(e.clientX, e.clientY);
    if (after) preview.insertBefore(dragging, after);
    else preview.appendChild(dragging);
  });
  if (typeof window.abhBindThumbTouch === "function") {
    window.abhBindThumbTouch(preview, dragAfter, function(){ syncFromDom(); persistWriteupGallery(); }, function(on){ dragged = !!on; });
  }
  preview.addEventListener("click", function(e){
    if (e.target.closest(".abh-thumb-delete")) {
      return;
    }
    var wrap = e.target.closest(".abh-thumb");
    if (!wrap || dragged) return;
    e.preventDefault();
    stillUrl(wrap, openStill);
  });
  var frame;
  pickBtn.addEventListener("click", function(e){
    e.preventDefault();
    if (!mediaReady()) {
      window.alert("The media library is still loading. Wait a second and click Add photos again.");
      return;
    }
    if (!frame) {
      frame = wp.media({ title: "Select photos", button: { text: "Add photos" }, multiple: true, library: { type: "image" } });
      frame.on("select", function(){
        var next = ids();
        frame.state().get("selection").each(function(att){
          var id = String(att.get("id") || "");
          if (id && next.indexOf(id) === -1) next.push(id);
        });
        setIds(next);
      });
    }
    frame.open();
  });
  if (photosBtn) {
    photosBtn.addEventListener("click", function(e){
      e.preventDefault();
      var have = ids();
      photosBtn.disabled = true;
      if (photosStatus) photosStatus.textContent = have.length ? "Pulling more TMDB stills…" : "Pulling TMDB stills…";
      var fd = new FormData();
      fd.append("action", "abh_tmdb_photos");
      fd.append("nonce", photosNonce);
      fd.append("movie_id", String(movieId));
      fd.append("image_ids", have.join(","));
      if (have.length) fd.append("more", "1");
      fetch(ajaxUrl, { method: "POST", body: fd, credentials: "same-origin" })
        .then(function(r){ return r.json().then(function(json){ return { ok: r.ok, json: json }; }); })
        .then(function(res){
          var json = res.json || {};
          if (!json.success) {
            if (photosStatus) photosStatus.textContent = json.data && json.data.message ? json.data.message : "Could not pull TMDB stills.";
            return;
          }
          var next = json.data && json.data.tokens ? json.data.tokens : (json.data && json.data.ids ? json.data.ids : []);
          next = (next || []).map(function(id){ return String(id || "").trim(); }).filter(Boolean);
          setIds(next);
          if (photosStatus) photosStatus.textContent = json.data && json.data.message ? json.data.message : (next.length + " TMDB stills.");
        })
        .catch(function(){
          if (photosStatus) photosStatus.textContent = "Could not pull TMDB stills. Try again.";
        })
        .then(function(){ photosBtn.disabled = false; });
    });
  }
})();
</script>';
				if ( $can_physical && ! isset( $claude_nonce ) ) {
					$claude_nonce  = wp_create_nonce( 'abh_claude_draft' );
					$claude_manual = get_post_meta( $post->ID, 'abh_manual_movie', true ) === '1';
					$claude_tmdb   = '';
					if ( preg_match( '/^[0-9]+$/', (string) $post->post_name ) ) {
						$claude_tmdb = (string) (int) $post->post_name;
					} elseif ( function_exists( 'abh_normalize_tmdb_id' ) ) {
						$claude_tmdb = abh_normalize_tmdb_id( get_post_meta( $post->ID, 'cf_tmdb_id', true ) );
					}
				}
				if ( $can_physical ) {
					$saved_prompt = (string) get_post_meta( $post->ID, 'abh_claude_physical_prompt', true );
					echo '<p style="margin:1rem 0 .35rem"><label for="abh_claude_physical_prompt"><strong>' . ( $physical_catalogs ? 'Search hint' : 'Prompt for ' . esc_html( $physical_provider ) ) . '</strong> <span style="font-weight:400;color:#646970">(optional)</span></label></p>';
					echo '<textarea name="abh_claude_physical_prompt" id="abh_claude_physical_prompt" rows="1" placeholder="' . esc_attr( 'Example: Criterion DVD in 2003 and Region A Blu-ray in 2011 only' ) . '" style="width:100%;max-width:100%;height:30px;min-height:30px;box-sizing:border-box;line-height:28px;padding:0 8px;resize:vertical;overflow:auto">' . esc_textarea( $saved_prompt ) . '</textarea>';
					echo '<p class="description">' . ( $physical_catalogs ? 'Prefers matching labels or formats in the catalog results. Search adds to the list; existing editions stay unless you remove them.' : 'Sent with the ' . esc_html( $physical_provider ) . ' search. It can limit which editions to include. Search adds to the list; existing editions stay unless you remove them.' ) . '</p>';
				}
				$edition_rows = function_exists( 'abh_edition_rows_for_movie' ) ? abh_edition_rows_for_movie( $post->ID ) : array();
				echo '<p style="margin:1rem 0 .35rem"><strong>Disc editions</strong></p>';
				if ( $physical_buttons ) {
					echo '<p class="abh-physical-buttons" style="display:flex;flex-wrap:wrap;gap:.4rem;margin:0 0 .5rem">';
					foreach ( $physical_buttons as $source => $spec ) {
						echo '<button type="button" class="button abh-physical-search" id="abh_editorial_physical_' . esc_attr( $source ) . '" data-source="' . esc_attr( $source ) . '" title="' . esc_attr( $spec['help'] ) . '"' . disabled( $spec['ready'], false, false ) . '>' . esc_html( $spec['label'] ) . '</button>';
					}
					echo '</p>';
				}
				if ( function_exists( 'abh_edition_admin_editor_html' ) ) {
					echo '<style>.abh-edition-row{display:grid;grid-template-columns:8.5rem minmax(10rem,1fr) 9rem minmax(16rem,1.4fr);gap:.5rem;align-items:end;margin:0 0 .65rem;padding:.75rem;background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px}.abh-edition-field{margin:0}.abh-edition-field label{display:block;margin:0 0 .25rem;font-weight:600;font-size:12px}.abh-edition-field select,.abh-edition-field input{width:100%;max-width:100%;box-sizing:border-box;min-width:0}.abh-edition-remove-wrap{margin:0 0 6px}@media (max-width:782px){.abh-edition-row{grid-template-columns:1fr 1fr}}</style>';
					echo abh_edition_admin_editor_html( $edition_rows, $post->ID );
					echo function_exists( 'abh_edition_admin_script' ) ? abh_edition_admin_script() : '';
				}
				if ( $can_physical ) {
					$physical_status = function_exists( 'abh_physical_search_status_text' )
						? abh_physical_search_status_text( 'Update the movie to save them.' )
						: 'Drafting a writeup searches automatically if the list is empty. Update the movie to save them.';
					echo '<p class="description" id="abh_editorial_physical_status">' . esc_html( $physical_status ) . '</p>';
				}
				if ( $can_physical ) {
					echo '<script>
(function(){
  var status = document.getElementById("abh_editorial_physical_status");
  var buttons = Array.prototype.slice.call(document.querySelectorAll(".abh-physical-search"));
  if (!buttons.length) return;
  var wasDisabled = buttons.map(function (b) { return b.disabled; });
  buttons.forEach(function (btn) {
  btn.addEventListener("click", function(e){
    e.preventDefault();
    var editor = window.abhEditionEditor;
    buttons.forEach(function (other) { other.disabled = true; });
    if (status) status.textContent = "Searching…";
    var fd = new FormData();
    fd.append("action", "abh_claude_physical");
    fd.append("source", btn.getAttribute("data-source") || "all");
    fd.append("nonce", ' . wp_json_encode( $claude_nonce ) . ');
    fd.append("mode", ' . wp_json_encode( $claude_manual ? 'manual' : 'tmdb' ) . ');
    fd.append("movie_id", ' . wp_json_encode( (string) (int) $post->ID ) . ');
    fd.append("tmdb_id", ' . wp_json_encode( $claude_tmdb ) . ');
    var promptEl = document.getElementById("abh_claude_physical_prompt");
    fd.append("prompt", promptEl ? promptEl.value : "");
    fetch(ajaxurl, { method: "POST", body: fd, credentials: "same-origin" })
      .then(function(r){ return r.json().then(function(json){ return { json: json }; }); })
      .then(function(res){
        var json = res.json || {};
        if (!json.success) {
          if (status) status.textContent = (json.data && json.data.message) ? json.data.message : "The disc search failed.";
          return;
        }
        var editions = json.data && json.data.editions ? json.data.editions : [];
        if (!editions.length) {
          if (status) status.textContent = "No disc editions found. Existing fields were left as they are.";
          return;
        }
        var stats = editor ? editor.merge(editions) : null;
        if (editor && editor.showSources) editor.showSources(json.data.sources, json.data.sources_label);
        if (status) status.textContent = editor && editor.describe ? editor.describe(stats) + " Update the movie to store any new or restored ones." : ("Found " + editions.length + " disc edition" + (editions.length === 1 ? "" : "s") + ". Existing editions were kept. Update the movie to store any new ones.");
      })
      .catch(function(){
        if (status) status.textContent = "The disc search failed. Try again.";
      })
      .then(function(){ buttons.forEach(function (other, i) { other.disabled = wasDisabled[i]; }); });
  });
  });
})();
</script>';
				}
				echo '<script>(function(){function words(v){var t=String(v||"").trim();if(!t)return 0;return t.split(/\\s+/).length;}function bind(id,outId){var el=document.getElementById(id),out=document.getElementById(outId);if(!el||!out)return;function paint(){var n=words(el.value);out.textContent=n===1?"1 word":n+" words";}el.addEventListener("input",paint);paint();}bind("abh_editorial_text","abh_editorial_words");})();</script>';
				$want_footer = function_exists( 'abh_fb_want_first_comment' ) ? abh_fb_want_first_comment( $post->ID ) : true;
				$fb_first    = function_exists( 'abh_fb_first_comment_override' ) ? abh_fb_first_comment_override( $post->ID ) : (string) get_post_meta( $post->ID, 'abh_fb_first_comment', true );
				$want_link   = ! function_exists( 'abh_fb_want_first_comment_link' ) || abh_fb_want_first_comment_link( $post->ID );
				echo '<p><label><input type="checkbox" name="abh_fb_footer_viewing_options" id="abh_fb_footer_viewing_options" value="1" ' . checked( $want_footer, true, false ) . ' /> Facebook first comment</label></p>';
				echo '<div id="abh_fb_first_comment_wrap"' . ( $want_footer ? '' : ' hidden' ) . '>';
				$fb_heading = function_exists( 'abh_fb_default_first_comment_heading' ) ? abh_fb_default_first_comment_heading( $post->ID ) : 'Where to watch and a place to log it:';
				echo '<textarea name="abh_fb_first_comment" id="abh_fb_first_comment" rows="3" style="width:100%" placeholder="' . esc_attr( $fb_heading ) . '">' . esc_textarea( $fb_first ) . '</textarea>';
				echo '<p><label><input type="checkbox" name="abh_fb_first_comment_link" id="abh_fb_first_comment_link" value="1" ' . checked( $want_link, true, false ) . ' /> Include site link</label></p>';
				$fb_help = function_exists( 'abh_fb_first_comment_help' ) ? abh_fb_first_comment_help( $post->ID ) : '';
				echo '<p class="description">' . esc_html( $fb_help !== '' ? $fb_help : 'Optional custom text. The site link is the anywherebuthollywood.com movie page.' ) . ' Uncheck Facebook first comment to skip the comment. Update the movie to save this before posting to Facebook.</p>';
				if ( function_exists( 'abh_fb_page_reply_text' ) ) {
					$reply = abh_fb_page_reply_text( $post->ID );
					if ( $reply !== '' ) {
						echo '<p><label for="abh_fb_page_reply">Reply in the Facebook Thread</label></p>';
						echo '<textarea id="abh_fb_page_reply" class="large-text" rows="3" readonly>' . esc_textarea( $reply ) . '</textarea>';
						echo '<p><button type="button" class="button" id="abh_fb_copy_reply">Copy Reply</button></p>';
						echo '<p class="description">Paste this under a comment asking where to watch or which cut. It does not post by itself.</p>';
						echo '<script>(function(){var btn=document.getElementById("abh_fb_copy_reply"),box=document.getElementById("abh_fb_page_reply");if(!btn||!box)return;btn.addEventListener("click",function(){if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(box.value).then(function(){btn.textContent="Copied";},function(){box.select();document.execCommand("copy");btn.textContent="Copied";});}else{box.select();document.execCommand("copy");btn.textContent="Copied";}});})();</script>';
					}
				}
				echo '</div>';
				echo '<script>(function(){var box=document.getElementById("abh_fb_footer_viewing_options"),wrap=document.getElementById("abh_fb_first_comment_wrap");function sync(){if(wrap)wrap.hidden=!box||!box.checked;}if(box)box.addEventListener("change",sync);sync();})();</script>';
				if ( function_exists( 'abh_movie_share_links_html' ) ) {
					echo abh_movie_share_links_html( (int) $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				$hold = function_exists( 'abh_writeup_hold_until' ) ? abh_writeup_hold_until( $post->ID ) : 0;
				if ( $hold > time() ) {
					$tz_name = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : (string) get_option( 'timezone_string', '' );
					if ( $tz_name === '' ) {
						$off     = (float) get_option( 'gmt_offset', 0 );
						$tz_name = 'UTC' . ( $off >= 0 ? '+' : '' ) . $off;
					}
					echo '<p><strong>Not on site:</strong> writeup goes live ' . esc_html( wp_date( 'Y-m-d H:i', $hold ) ) . ' ' . esc_html( $tz_name ) . '.</p>';
					if ( get_post_meta( $post->ID, 'abh_fb_push_when_live', true ) === '1' ) {
						echo '<p class="description">Facebook will post at the same time.</p>';
					}
				}
				if ( $fb_id !== '' && is_string( $source ) && $source !== '' ) {
					echo '<p>Facebook: <a href="' . esc_url( $source ) . '" target="_blank" rel="noopener">View Page Post</a></p>';
					echo '<p class="description">Public comments on that post still copy onto this page hourly.</p>';
				} elseif ( $fb_id !== '' ) {
					echo '<p>Linked Facebook post id: <code>' . esc_html( $fb_id ) . '</code></p>';
					echo '<p class="description">Public comments on that post still copy onto this page hourly.</p>';
				} else {
					echo '<p>Not posted to Facebook yet.</p>';
				}
				if ( $fb_id !== '' && current_user_can( 'edit_post', $post->ID ) ) {
					$retract = wp_nonce_url(
						admin_url( 'admin-post.php?action=abh_fb_retract_movie&movie_id=' . (int) $post->ID ),
						'abh_fb_retract_movie_' . (int) $post->ID
					);
					echo '<p><a class="button" href="' . esc_url( $retract ) . '" onclick="return confirm(\'Delete the Facebook Page post and unlink it from this writeup?\');">Take Down Facebook Post</a></p>';
					echo '<p class="description">Use this after a test post. It deletes the Page post and clears the link so a scheduled writeup can still post when it goes live.</p>';
				}
				if ( $error !== '' ) {
					echo '<p style="color:#b32d2e">Last Facebook error: ' . esc_html( $error ) . '</p>';
				}
				$is_draft   = abh_writeup_is_draft( $post->ID );
				$is_catalog = abh_movie_is_catalog( $post->ID );
				if ( $can_fb && ( trim( $text ) !== '' || $is_draft || $is_catalog ) ) {
					$url = wp_nonce_url(
						admin_url( 'admin-post.php?action=abh_fb_push_movie&movie_id=' . (int) $post->ID ),
						'abh_fb_push_movie_' . (int) $post->ID
					);
					$held = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $post->ID );
					if ( $is_draft || $is_catalog ) {
						echo '<p class="description">To post to the site and Facebook at the same time, set the time in the Publish box and check Also post to Facebook.</p>';
					} elseif ( $held ) {
						if ( get_post_meta( $post->ID, 'abh_fb_push_when_live', true ) === '1' ) {
							echo '<p class="description">Facebook will post when this writeup goes live. It cannot go out before the site.</p>';
						} else {
							echo '<p class="description">Post to Facebook after this writeup is live on the homepage.</p>';
						}
					} elseif ( $fb_id === '' ) {
						echo '<p><a class="button" href="' . esc_url( $url ) . '">Post to Facebook Page</a></p>';
						echo '<p class="description">Update the movie first if you just changed the writeup. This posts the saved version.</p>';
					} elseif ( ! get_post_meta( $post->ID, 'abh_fb_physical_comment_id', true ) && function_exists( 'abh_fb_want_first_comment' ) && abh_fb_want_first_comment( $post->ID ) ) {
						echo '<p><a class="button" href="' . esc_url( $url ) . '">Post First Comment to Facebook</a></p>';
					}
				} elseif ( function_exists( 'abh_fb_has_credentials' ) && abh_fb_has_credentials() ) {
					echo '<p class="description">' . esc_html( function_exists( 'abh_fb_outbound_disabled_message' ) ? abh_fb_outbound_disabled_message() : 'Facebook posting is turned off on this environment.' ) . '</p>';
				} else {
					echo '<p class="description">Set Page ID and token under <a href="' . esc_url( function_exists( 'abh_facebook_settings_url' ) ? abh_facebook_settings_url() : admin_url( 'options-general.php?page=abh-facebook' ) ) . '">Settings → ABH → Facebook Writeups</a>.</p>';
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
		$was_live = function_exists( 'abh_writeup_is_draft' ) && function_exists( 'abh_movie_has_writeup' )
			&& ! abh_writeup_is_draft( $post_id )
			&& abh_movie_has_writeup( $post_id );
		$can_compose = function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup();
		$pending    = isset( $_POST['abh_schedule_pending'] )
			&& (string) wp_unslash( $_POST['abh_schedule_pending'] ) === '1'
			&& $can_compose;
		$publishing = ! $pending
			&& isset( $_POST['abh_publish_writeup'] )
			&& (string) wp_unslash( $_POST['abh_publish_writeup'] ) === '1'
			&& $can_compose;
		$writeup_choice = isset( $_POST['abh_writeup_status'] ) ? sanitize_key( wp_unslash( $_POST['abh_writeup_status'] ) ) : '';
		$posted_status  = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : '';
		if ( $posted_status === 'abh_writeup_draft' ) {
			$writeup_choice = 'draft';
		}
		$text = isset( $_POST['abh_editorial'] ) ? sanitize_textarea_field( wp_unslash( $_POST['abh_editorial'] ) ) : '';
		update_post_meta( $post_id, 'abh_editorial', $text );
		$editor_publish = null;
		if ( $pending ) {
			update_post_meta( $post_id, 'abh_writeup_draft', '1' );
			if ( ! get_post_meta( $post_id, 'abh_writeup_draft_when', true ) ) {
				update_post_meta( $post_id, 'abh_writeup_draft_when', current_time( 'mysql' ) );
			}
			$go_live = abh_editor_go_live_request();
			delete_post_meta( $post_id, 'abh_writeup_hold_until' );
			delete_post_meta( $post_id, 'abh_fb_push_when_live' );
			wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $post_id ) );
			if ( $text === '' ) {
				update_post_meta( $post_id, 'abh_editor_publish_note', 'pending_empty' );
			} elseif ( ! $go_live['future'] ) {
				update_post_meta( $post_id, 'abh_editor_publish_note', 'pending_past' );
			} else {
				$when = isset( $_POST['abh_editor_go_live'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_editor_go_live'] ) ) : '';
				update_post_meta( $post_id, 'abh_writeup_draft_fb', empty( $_POST['abh_editor_push_fb'] ) ? '0' : '1' );
				abh_writeup_place_pending( $post_id, $when );
				update_post_meta( $post_id, 'abh_editor_publish_note', 'pending' );
			}
		} elseif ( $publishing && $text !== '' ) {
			$already_held = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $post_id );
			delete_post_meta( $post_id, 'abh_writeup_draft' );
			delete_post_meta( $post_id, 'abh_writeup_draft_when' );
			delete_post_meta( $post_id, 'abh_writeup_draft_fb' );
			delete_post_meta( $post_id, 'abh_writeup_pending_at' );
			delete_post_meta( $post_id, 'abh_writeup_draft_touched_at' );
			delete_post_meta( $post_id, 'abh_tmdb_stills_pulled_at' );
			delete_post_meta( $post_id, 'abh_editor_go_live_draft' );
			$go_live = abh_editor_go_live_request();
			if ( ! $already_held && $go_live['future'] && function_exists( 'abh_writeup_approve_go_live_when' ) ) {
				$when = isset( $_POST['abh_editor_go_live'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_editor_go_live'] ) ) : '';
				$when = abh_writeup_approve_go_live_when( $post_id, $when );
				$ts   = function_exists( 'abh_timestamp_from_site_datetime' ) ? (int) abh_timestamp_from_site_datetime( $when ) : 0;
				if ( $ts > time() ) {
					$go_live['ts']     = $ts;
					$go_live['future'] = true;
				}
			}
			update_post_meta( $post_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO', $go_live['ts'] ) );
			if ( $go_live['future'] && function_exists( 'abh_writeup_schedule_go_live' ) ) {
				abh_writeup_schedule_go_live( $post_id, $go_live['ts'], $go_live['push'] );
				if ( function_exists( 'abh_writeup_place_held' ) ) {
					abh_writeup_place_held( $post_id, $go_live['ts'] );
				}
				update_post_meta( $post_id, 'abh_editor_publish_note', $go_live['push'] ? 'scheduled_fb' : 'scheduled' );
			} else {
				delete_post_meta( $post_id, 'abh_writeup_hold_until' );
				delete_post_meta( $post_id, 'abh_fb_push_when_live' );
				wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $post_id ) );
				if ( $go_live['push'] ) {
					$editor_publish = $go_live;
				} else {
					update_post_meta( $post_id, 'abh_editor_publish_note', 'published' );
				}
			}
		} elseif ( $writeup_choice === 'draft' && $can_compose ) {
			update_post_meta( $post_id, 'abh_writeup_draft', '1' );
			if ( ! get_post_meta( $post_id, 'abh_writeup_draft_when', true ) ) {
				update_post_meta( $post_id, 'abh_writeup_draft_when', current_time( 'mysql' ) );
			}
		} elseif ( $writeup_choice === 'live' && $can_compose && $text !== '' ) {
			delete_post_meta( $post_id, 'abh_writeup_draft' );
			delete_post_meta( $post_id, 'abh_writeup_draft_when' );
			delete_post_meta( $post_id, 'abh_writeup_draft_fb' );
			delete_post_meta( $post_id, 'abh_writeup_draft_touched_at' );
			delete_post_meta( $post_id, 'abh_tmdb_stills_pulled_at' );
			delete_post_meta( $post_id, 'abh_writeup_hold_until' );
			wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $post_id ) );
		} elseif ( ! $was_live && $text !== '' && function_exists( 'abh_writeup_is_draft' ) && ! abh_writeup_is_draft( $post_id ) ) {
			update_post_meta( $post_id, 'abh_writeup_draft', '1' );
			if ( ! get_post_meta( $post_id, 'abh_writeup_draft_when', true ) ) {
				update_post_meta( $post_id, 'abh_writeup_draft_when', current_time( 'mysql' ) );
			}
		}
		if ( ! $publishing && $can_compose && isset( $_POST['abh_editor_go_live'] ) ) {
			$kept = sanitize_text_field( wp_unslash( $_POST['abh_editor_go_live'] ) );
			if ( $kept !== '' ) {
				update_post_meta( $post_id, 'abh_editor_go_live_draft', $kept );
			}
			update_post_meta( $post_id, 'abh_writeup_draft_fb', empty( $_POST['abh_editor_push_fb'] ) ? '0' : '1' );
		}
		if ( isset( $_POST['abh_claude_angle'] ) && function_exists( 'abh_claude_save_brief' ) ) {
			abh_claude_save_brief(
				(int) $post_id,
				wp_unslash( $_POST['abh_claude_angle'] ),
				isset( $_POST['abh_claude_related_ids'] ) ? wp_unslash( $_POST['abh_claude_related_ids'] ) : ''
			);
		}
		if ( isset( $_POST['abh_claude_physical_prompt'] ) && function_exists( 'abh_claude_save_physical_prompt' ) ) {
			abh_claude_save_physical_prompt( (int) $post_id, wp_unslash( $_POST['abh_claude_physical_prompt'] ) );
		}
		update_post_meta( $post_id, 'abh_editorial_manual', '1' );
		if ( $text !== '' && ! get_post_meta( $post_id, 'abh_fb_post_time', true ) ) {
			update_post_meta( $post_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO' ) );
		}
		if ( isset( $_POST['abh_image_ids'] ) ) {
			$raw = sanitize_text_field( wp_unslash( $_POST['abh_image_ids'] ) );
			$items = function_exists( 'abh_movie_apply_gallery_deletes' )
				? abh_movie_apply_gallery_deletes( (int) $post_id, $raw )
				: ( function_exists( 'abh_writeup_gallery_parse' ) ? abh_writeup_gallery_parse( $raw ) : array() );
			if ( function_exists( 'abh_writeup_gallery_save' ) ) {
				abh_writeup_gallery_save( (int) $post_id, $items );
			}
		}
		if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $post_id ) ) {
			if ( function_exists( 'abh_movie_touch_writeup_draft' ) ) {
				abh_movie_touch_writeup_draft( $post_id );
			}
			$have = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $post_id ) : array();
			$cleared = function_exists( 'abh_writeup_gallery_had_deletes' ) && abh_writeup_gallery_had_deletes();
			if ( ! $have && ! $cleared && function_exists( 'abh_movie_ensure_tmdb_writeup_photos' ) ) {
				abh_movie_ensure_tmdb_writeup_photos( $post_id );
			}
		}
		if ( isset( $_POST['abh_editions'] ) && function_exists( 'abh_save_movie_editions' ) && function_exists( 'abh_edition_rows_from_request' ) ) {
			abh_save_movie_editions( (int) $post_id, abh_edition_rows_from_request() );
		}
		if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $post_id ) ) {
			$have_editions = function_exists( 'abh_edition_list' ) ? abh_edition_list( $post_id ) : array();
			if ( ! $have_editions && function_exists( 'abh_movie_ensure_physical_editions' ) ) {
				abh_movie_ensure_physical_editions( $post_id );
			}
		}
		if ( function_exists( 'abh_fb_save_footer_flag' ) ) {
			abh_fb_save_footer_flag( (int) $post_id, ! empty( $_POST['abh_fb_footer_viewing_options'] ) );
		}
		if ( isset( $_POST['abh_fb_first_comment'] ) && function_exists( 'abh_fb_save_first_comment' ) ) {
			abh_fb_save_first_comment( (int) $post_id, wp_unslash( $_POST['abh_fb_first_comment'] ) );
		}
		if ( isset( $_POST['abh_fb_first_comment'] ) && function_exists( 'abh_fb_save_first_comment_link' ) ) {
			abh_fb_save_first_comment_link( (int) $post_id, ! empty( $_POST['abh_fb_first_comment_link'] ) );
		}
		if ( is_array( $editor_publish ) && ! empty( $editor_publish['push'] ) && function_exists( 'abh_fb_push_movie_writeup' ) ) {
			if ( (string) get_post_meta( $post_id, 'abh_fb_post_id', true ) === '' ) {
				$fb = abh_fb_push_movie_writeup( (int) $post_id );
				if ( is_wp_error( $fb ) ) {
					update_post_meta( $post_id, 'abh_fb_push_error', $fb->get_error_message() );
					update_post_meta( $post_id, 'abh_editor_publish_note', 'published_fb_error' );
				} else {
					update_post_meta( $post_id, 'abh_editor_publish_note', 'published_fb' );
				}
			} else {
				update_post_meta( $post_id, 'abh_editor_publish_note', 'published' );
			}
		}
		// Belt-and-suspenders: ensure homepage guest cache drops after writeup edits.
		if ( function_exists( 'abh_schedule_listing_cache_purge' ) ) {
			abh_schedule_listing_cache_purge( (int) $post_id );
		}
	}
);

function abh_movie_admin_list_filter() {
	if ( ! isset( $_GET['abh_list'] ) ) {
		return '';
	}
	$v = sanitize_key( wp_unslash( $_GET['abh_list'] ) );
	return in_array( $v, array( 'catalog', 'on_site', 'scheduled', 'facebook', 'pending', 'has_media', 'no_media' ), true ) ? $v : '';
}

/**
 * Published disc counts for movie IDs on the current list screen.
 *
 * @param int $movie_id
 * @return int
 */
function abh_movie_admin_disc_count( $movie_id ) {
	static $map = null;
	$movie_id = (int) $movie_id;
	if ( $map === null ) {
		$map = array();
		global $wp_query, $wpdb;
		$ids = array();
		if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
			foreach ( $wp_query->posts as $post ) {
				$ids[] = is_object( $post ) ? (int) $post->ID : (int) $post;
			}
		}
		$ids = array_values( array_filter( $ids ) );
		if ( $ids ) {
			$in   = implode( ',', $ids );
			$rows = $wpdb->get_results(
				"SELECT post_parent, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = 'abh_disc' AND post_status = 'publish' AND post_parent IN ({$in}) GROUP BY post_parent"
			);
			foreach ( (array) $rows as $row ) {
				$map[ (int) $row->post_parent ] = (int) $row->n;
			}
		}
	}
	return isset( $map[ $movie_id ] ) ? $map[ $movie_id ] : 0;
}

/**
 * Writeup gallery still counts for movie IDs on the current list screen.
 *
 * @param int $movie_id
 * @return int
 */
function abh_movie_admin_photo_count( $movie_id ) {
	static $map = null;
	$movie_id = (int) $movie_id;
	if ( $map === null ) {
		$map = array();
		global $wp_query;
		$ids = array();
		if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
			foreach ( $wp_query->posts as $post ) {
				$ids[] = is_object( $post ) ? (int) $post->ID : (int) $post;
			}
		}
		$ids = array_values( array_filter( $ids ) );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
			foreach ( $ids as $id ) {
				$saved = get_post_meta( $id, 'abh_writeup_gallery', true );
				if ( is_array( $saved ) ) {
					$map[ $id ] = function_exists( 'abh_writeup_gallery_sanitize' ) ? count( abh_writeup_gallery_sanitize( $saved ) ) : count( $saved );
					continue;
				}
				$raw = get_post_meta( $id, 'abh_fb_image_ids', true );
				$n   = 0;
				if ( is_array( $raw ) ) {
					foreach ( $raw as $att ) {
						if ( (int) $att > 0 ) {
							$n++;
						}
					}
				}
				$map[ $id ] = $n;
			}
		}
	}
	return isset( $map[ $movie_id ] ) ? $map[ $movie_id ] : 0;
}

/**
 * The window the Landings column, and the sort behind it, read.
 *
 * One number so a cell cannot say 235 while the sort that ranks the column
 * disagrees with it.
 *
 * @return int
 */
function abh_movie_admin_landing_days() {
	return defined( 'ABH_LANDINGS_WINDOW_DAYS' ) ? (int) ABH_LANDINGS_WINDOW_DAYS : 90;
}

/**
 * Landings for movie IDs on the current list screen, split by channel.
 *
 * The shape abh_landings_get() returns, read for the whole page at once:
 * the column asks once per row, and two queries per row would be forty round
 * trips for a screen of twenty. Landings are counted by the site itself — a
 * reader's browser reports that the movie page opened, and the outlet is read
 * from the link's utm_source.
 *
 * @param int $movie_id
 * @return array{total:int,unique:int,channels:array<string,int>,days:int}
 */
function abh_movie_admin_landings( $movie_id ) {
	static $map  = null;
	static $days = 0;
	$movie_id = (int) $movie_id;
	if ( $map === null ) {
		$map  = array();
		$days = abh_movie_admin_landing_days();
		if ( function_exists( 'abh_landings_get_many' ) ) {
			global $wp_query;
			$ids = array();
			if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
				foreach ( $wp_query->posts as $post ) {
					$ids[] = is_object( $post ) ? (int) $post->ID : (int) $post;
				}
			}
			$map = abh_landings_get_many( $ids, $days );
		}
	}
	if ( isset( $map[ $movie_id ] ) ) {
		return $map[ $movie_id ];
	}
	return array(
		'total'    => 0,
		'unique'   => 0,
		'channels' => array(),
		'days'     => $days > 0 ? $days : abh_movie_admin_landing_days(),
	);
}

/**
 * Pending and Not on site are draggable only in morning order.
 *
 * That is the default list and Writeup ascending. Other columns, or
 * Writeup descending, are display-only.
 *
 * @return bool
 */
function abh_movie_list_is_queue_sort() {
	$by = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
	if ( $by === '' ) {
		return true;
	}
	if ( $by !== 'abh_writeup' ) {
		return false;
	}
	$order = isset( $_GET['order'] ) ? strtolower( (string) wp_unslash( $_GET['order'] ) ) : '';
	return $order !== 'desc';
}

/**
 * Which Movies list is in morning order and can be dragged.
 *
 * Quick Edit posts this back so the redrawn row keeps its handle.
 *
 * @return string pending|held|''
 */
function abh_movie_list_schedule_kind() {
	if ( isset( $_POST['abh_schedule_kind'] ) ) {
		$kind = sanitize_key( wp_unslash( $_POST['abh_schedule_kind'] ) );
		return in_array( $kind, array( 'pending', 'held' ), true ) ? $kind : '';
	}
	if ( ! is_admin() ) {
		return '';
	}
	if ( ! abh_movie_list_is_queue_sort() ) {
		return '';
	}
	if ( isset( $_GET['s'] ) && trim( (string) wp_unslash( $_GET['s'] ) ) !== '' ) {
		return '';
	}
	$filter = abh_movie_admin_list_filter();
	if ( $filter === 'scheduled' ) {
		return 'held';
	}
	if ( $filter === 'pending' ) {
		return 'pending';
	}
	return '';
}

/**
 * Pending and Not on site lists, in morning order, where rows can be dragged.
 *
 * @return bool
 */
function abh_movie_list_schedule_reorder() {
	return abh_movie_list_schedule_kind() !== '';
}

/**
 * Not on site list: dragging changes the real go-live time.
 *
 * @return bool
 */
function abh_movie_list_held_reorder() {
	return abh_movie_list_schedule_kind() === 'held';
}

/**
 * Datetime-local values for a dragged list.
 *
 * A blank second time is one film a day at the first time. A second time
 * alternates the two clocks, two films to a day.
 *
 * @param int $count      How many slots.
 * @param int $anchor_ts  A time on the first day. The first slot is that day's first-post time.
 * @return string[]
 */
function abh_writeup_alternating_slots( $count, $anchor_ts ) {
	$count = (int) $count;
	$slots = array();
	if ( $count < 1 ) {
		return $slots;
	}
	$tz      = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$primary = function_exists( 'abh_writeup_default_clock' ) ? abh_writeup_default_clock() : '09:00';
	$second  = function_exists( 'abh_writeup_default_clock_second' ) ? abh_writeup_default_clock_second() : '';
	$primary = array_map( 'intval', explode( ':', $primary ) );
	$day     = ( new DateTimeImmutable( '@' . (int) $anchor_ts ) )->setTimezone( $tz )->setTime( 0, 0, 0 );
	while ( $day->setTime( $primary[0], $primary[1], 0 )->getTimestamp() <= time() + 30 ) {
		$day = $day->modify( '+1 day' );
	}
	if ( $second === '' ) {
		for ( $i = 0; $i < $count; $i++ ) {
			$slots[] = $day->modify( '+' . $i . ' days' )->setTime( $primary[0], $primary[1], 0 )->format( 'Y-m-d\TH:i' );
		}
		return $slots;
	}
	$second   = array_map( 'intval', explode( ':', $second ) );
	$first_m  = ( $primary[0] * 60 ) + $primary[1];
	$second_m = ( $second[0] * 60 ) + $second[1];
	$later    = $second_m > $first_m;
	for ( $i = 0; $i < $count; $i++ ) {
		$use_second = ( $i % 2 ) === 1;
		$date       = $day->modify( '+' . intdiv( $i, 2 ) . ' days' );
		if ( $use_second && ! $later ) {
			$date = $date->modify( '+1 day' );
		}
		$hour    = $use_second ? $second[0] : $primary[0];
		$minute  = $use_second ? $second[1] : $primary[1];
		$slots[] = $date->setTime( $hour, $minute, 0 )->format( 'Y-m-d\TH:i' );
	}
	return $slots;
}


/**
 * Pending drafts and held writeups that already have a future time.
 *
 * @param string $kind pending|held|'' empty is both.
 * @return array<int,array{id:int,ts:int,kind:string}>
 */
function abh_writeup_timed_queue( $kind = '' ) {
	global $wpdb;
	$kind   = $kind === 'held' || $kind === 'pending' ? $kind : '';
	$cutoff = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d\TH:i' ) : gmdate( 'Y-m-d\TH:i' );
	$ids    = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			 WHERE p.post_type = 'movie' AND p.post_status IN ('publish','draft')
			 AND (
			   EXISTS (
			     SELECT 1 FROM {$wpdb->postmeta} pend
			     WHERE pend.post_id = p.ID AND pend.meta_key = 'abh_writeup_pending_at' AND pend.meta_value > %s
			   )
			   OR EXISTS (
			     SELECT 1 FROM {$wpdb->postmeta} hold
			     WHERE hold.post_id = p.ID AND hold.meta_key = 'abh_writeup_hold_until' AND hold.meta_value+0 > %d
			   )
			 )",
			$cutoff,
			time()
		)
	);
	$out = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( abh_writeup_is_draft( $id ) ) {
			if ( $kind === 'held' ) {
				continue;
			}
			$ts = abh_writeup_pending_ts( $id );
			if ( $ts > time() ) {
				$out[] = array(
					'id'   => $id,
					'ts'   => $ts,
					'kind' => 'pending',
				);
			}
			continue;
		}
		if ( $kind === 'pending' ) {
			continue;
		}
		if ( abh_writeup_is_held( $id ) ) {
			$out[] = array(
				'id'   => $id,
				'ts'   => abh_writeup_hold_until( $id ),
				'kind' => 'held',
			);
		}
	}
	return $out;
}

/**
 * Date labels for the Movies list after a pending or held time changes.
 *
 * @param int[]|null $ids If set, only these IDs. Missing ones come back empty.
 * @return array<int,array{state:string,when:string,pending:string,ts:int,kind:string}>
 */
function abh_writeup_queue_row_labels( $ids = null ) {
	$want = null;
	if ( is_array( $ids ) ) {
		$want = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id > 0 ) {
				$want[ $id ] = true;
			}
		}
	}
	$out = array();
	foreach ( abh_writeup_timed_queue() as $row ) {
		$id = (int) $row['id'];
		if ( $want !== null && ! isset( $want[ $id ] ) ) {
			continue;
		}
		$ts    = (int) $row['ts'];
		$label = $ts ? wp_date( 'D, M j, g:i a', $ts ) : '';
		$kind  = (string) $row['kind'];
		$out[ $id ] = array(
			'state'   => $kind === 'held' ? 'Scheduled' : 'Needs Approval',
			'when'    => $label,
			'pending' => $kind === 'pending' ? (string) get_post_meta( $id, 'abh_writeup_pending_at', true ) : '',
			'held'    => $kind === 'held' && $ts ? wp_date( 'Y-m-d\TH:i', $ts ) : '',
			'ts'      => $ts,
			'kind'    => $kind,
		);
	}
	if ( $want !== null ) {
		foreach ( array_keys( $want ) as $id ) {
			if ( ! isset( $out[ $id ] ) ) {
				$out[ $id ] = array(
					'state'   => '',
					'when'    => '',
					'pending' => '',
					'held'    => '',
					'ts'      => 0,
					'kind'    => '',
				);
			}
		}
	}
	return $out;
}

/**
 * @param int    $movie_id
 * @param string $when
 * @param string $kind pending|held
 */
function abh_writeup_assign_time( $movie_id, $when, $kind = 'pending' ) {
	$movie_id = (int) $movie_id;
	$when     = str_replace( ' ', 'T', trim( (string) $when ) );
	if ( $movie_id < 1 || $when === '' ) {
		return;
	}
	if ( $kind === 'held' ) {
		$ts = function_exists( 'abh_timestamp_from_site_datetime' ) ? (int) abh_timestamp_from_site_datetime( $when ) : 0;
		if ( $ts <= time() ) {
			return;
		}
		update_post_meta( $movie_id, 'abh_writeup_hold_until', $ts );
		update_post_meta( $movie_id, 'abh_fb_post_time', gmdate( 'Y-m-d\TH:i:sO', $ts ) );
		wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $movie_id ) );
		wp_schedule_single_event( $ts, 'abh_writeup_go_live', array( $movie_id ) );
		return;
	}
	update_post_meta( $movie_id, 'abh_writeup_pending_at', $when );
	update_post_meta( $movie_id, 'abh_editor_go_live_draft', $when );
	delete_post_meta( $movie_id, 'abh_writeup_hold_until' );
	delete_post_meta( $movie_id, 'abh_fb_push_when_live' );
	wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $movie_id ) );
}

/**
 * @param array $rows
 */
function abh_writeup_sort_timed_rows( &$rows ) {
	usort(
		$rows,
		function ( $a, $b ) {
			if ( $a['ts'] === $b['ts'] ) {
				return $a['id'] - $b['id'];
			}
			return ( $a['ts'] < $b['ts'] ) ? -1 : 1;
		}
	);
}

/**
 * @return int[][] Hour/minute pairs in daily order.
 */
function abh_writeup_pattern_clocks() {
	$primary = function_exists( 'abh_writeup_default_clock' ) ? abh_writeup_default_clock() : '09:00';
	$second  = function_exists( 'abh_writeup_default_clock_second' ) ? abh_writeup_default_clock_second() : '';
	$primary = array_map( 'intval', explode( ':', $primary ) );
	if ( $second === '' ) {
		return array( $primary );
	}
	$other    = array_map( 'intval', explode( ':', $second ) );
	$first_m  = ( $primary[0] * 60 ) + $primary[1];
	$second_m = ( $other[0] * 60 ) + $other[1];
	return $second_m > $first_m ? array( $primary, $other ) : array( $other, $primary );
}

/**
 * Next pattern times strictly after $after_ts.
 *
 * @param int $count
 * @param int $after_ts
 * @return string[]
 */
function abh_writeup_pattern_slots_after( $count, $after_ts ) {
	$count    = (int) $count;
	$after_ts = (int) $after_ts;
	$slots    = array();
	if ( $count < 1 ) {
		return $slots;
	}
	$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$clocks = abh_writeup_pattern_clocks();
	$day    = ( new DateTimeImmutable( '@' . $after_ts ) )->setTimezone( $tz )->setTime( 0, 0, 0 );
	$floor  = time() + 30;
	$guard  = 0;
	while ( count( $slots ) < $count && $guard < 800 ) {
		$guard++;
		foreach ( $clocks as $hm ) {
			$slot = $day->setTime( (int) $hm[0], (int) $hm[1], 0 );
			$ts   = $slot->getTimestamp();
			if ( $ts > $after_ts && $ts > $floor ) {
				$slots[] = $slot->format( 'Y-m-d\TH:i' );
				if ( count( $slots ) >= $count ) {
					return $slots;
				}
			}
		}
		$day = $day->modify( '+1 day' );
	}
	return $slots;
}

/**
 * Pattern times immediately before $before_ts, closest first, then chronological.
 *
 * @param int $count
 * @param int $before_ts
 * @return string[]
 */
function abh_writeup_pattern_slots_before( $count, $before_ts ) {
	$count     = (int) $count;
	$before_ts = (int) $before_ts;
	$rev       = array();
	if ( $count < 1 ) {
		return $rev;
	}
	$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	$clocks = array_reverse( abh_writeup_pattern_clocks() );
	$day    = ( new DateTimeImmutable( '@' . $before_ts ) )->setTimezone( $tz )->setTime( 0, 0, 0 );
	$floor  = time() + 30;
	$guard  = 0;
	while ( count( $rev ) < $count && $guard < 400 ) {
		$guard++;
		foreach ( $clocks as $hm ) {
			$slot = $day->setTime( (int) $hm[0], (int) $hm[1], 0 );
			$ts   = $slot->getTimestamp();
			if ( $ts < $before_ts && $ts > $floor ) {
				$rev[] = $slot->format( 'Y-m-d\TH:i' );
				if ( count( $rev ) >= $count ) {
					break 2;
				}
			}
		}
		$day = $day->modify( '-1 day' );
	}
	return array_reverse( $rev );
}

/**
 * First pattern time at or after $ts.
 *
 * @param int $ts
 * @return string
 */
function abh_writeup_snap_pattern_slot( $ts ) {
	$ts    = (int) $ts;
	$slots = abh_writeup_pattern_slots_after( 1, $ts - 1 );
	return $slots ? (string) $slots[0] : '';
}

/**
 * Next pattern time that is not already taken.
 *
 * @param int    $exclude_id Movie to ignore, such as the film being edited.
 * @param string $kind       pending|held|'' empty is both (pending plus held).
 * @return string datetime-local, or '' when none.
 */
function abh_writeup_next_free_pattern_slot( $exclude_id = 0, $kind = '' ) {
	$used = array();
	foreach ( abh_writeup_timed_queue( $kind ) as $row ) {
		if ( $exclude_id && (int) $row['id'] === (int) $exclude_id ) {
			continue;
		}
		$when = wp_date( 'Y-m-d\TH:i', (int) $row['ts'] );
		if ( $when !== '' ) {
			$used[ $when ] = true;
		}
	}
	foreach ( abh_writeup_pattern_slots_after( 730, time() ) as $when ) {
		if ( ! isset( $used[ $when ] ) ) {
			return $when;
		}
	}
	return '';
}

/**
 * Time to use when a pending or draft writeup is approved for the live schedule.
 * Now (or any time that is not in the future) is left alone.
 *
 * @param int    $movie_id
 * @param string $when     datetime-local from the form.
 * @return string datetime-local
 */
function abh_writeup_approve_go_live_when( $movie_id, $when = '' ) {
	$when = str_replace( ' ', 'T', trim( (string) $when ) );
	$ts   = ( $when !== '' && function_exists( 'abh_timestamp_from_site_datetime' ) )
		? (int) abh_timestamp_from_site_datetime( $when )
		: 0;
	if ( $ts > 0 && $ts <= time() + 30 ) {
		return $when;
	}
	$free = abh_writeup_next_free_pattern_slot( (int) $movie_id, 'held' );
	return $free !== '' ? $free : $when;
}

/**
 * Unix timestamp for a pattern datetime-local string.
 *
 * @param string $when Y-m-d\TH:i
 * @return int
 */
function abh_writeup_slot_to_ts( $when ) {
	if ( function_exists( 'abh_timestamp_from_site_datetime' ) ) {
		return (int) abh_timestamp_from_site_datetime( $when );
	}
	$when = trim( str_replace( 'T', ' ', (string) $when ) );
	if ( $when === '' ) {
		return 0;
	}
	if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $when ) ) {
		$when .= ':00';
	}
	$dt = function_exists( 'wp_timezone' ) ? date_create( $when, wp_timezone() ) : date_create( $when );
	return $dt instanceof DateTimeInterface ? $dt->getTimestamp() : 0;
}

/**
 * First pattern time still in the future.
 *
 * @return int
 */
function abh_writeup_next_pattern_ts() {
	$when = abh_writeup_snap_pattern_slot( time() );
	if ( $when === '' ) {
		return 0;
	}
	return abh_writeup_slot_to_ts( $when );
}

/**
 * True when the first scheduled writeup is later than the next clock.
 *
 * @return bool
 */
function abh_writeup_held_starts_after_next() {
	$rows = abh_writeup_timed_queue( 'held' );
	if ( ! $rows ) {
		return false;
	}
	abh_writeup_sort_timed_rows( $rows );
	$next = abh_writeup_next_pattern_ts();
	if ( $next < 1 ) {
		return false;
	}
	return (int) floor( (int) $rows[0]['ts'] / 60 ) > (int) floor( $next / 60 );
}

/**
 * Slide scheduled writeups so the first row is the next open clock.
 */
function abh_writeup_ensure_held_starts_next() {
	if ( ! abh_writeup_held_starts_after_next() ) {
		return;
	}
	abh_writeup_pack_timed_queue( 0, 0, 'held' );
}

/**
 * Pattern times already taken by Not on site films.
 *
 * @param int $exclude_id
 * @return array<string,true>
 */
function abh_writeup_held_slots( $exclude_id = 0 ) {
	$used = array();
	foreach ( abh_writeup_timed_queue( 'held' ) as $row ) {
		if ( $exclude_id && (int) $row['id'] === (int) $exclude_id ) {
			continue;
		}
		$when = wp_date( 'Y-m-d\TH:i', (int) $row['ts'] );
		if ( $when !== '' ) {
			$used[ $when ] = true;
		}
	}
	return $used;
}

/**
 * Next unused pattern times after $after_ts, skipping $blocked keys.
 *
 * @param int   $count
 * @param int   $after_ts
 * @param array $blocked
 * @return string[]
 */
function abh_writeup_unblocked_slots_after( $count, $after_ts, $blocked = array() ) {
	$count   = (int) $count;
	$blocked = (array) $blocked;
	$out     = array();
	if ( $count < 1 ) {
		return $out;
	}
	foreach ( abh_writeup_pattern_slots_after( max( $count * 8, 80 ), $after_ts ) as $when ) {
		if ( isset( $blocked[ $when ] ) ) {
			continue;
		}
		$out[] = $when;
		if ( count( $out ) >= $count ) {
			break;
		}
	}
	return $out;
}

/**
 * Unused pattern times immediately before $before_ts, chronological.
 *
 * @param int   $count
 * @param int   $before_ts
 * @param array $blocked
 * @return string[]
 */
function abh_writeup_unblocked_slots_before( $count, $before_ts, $blocked = array() ) {
	$count   = (int) $count;
	$blocked = (array) $blocked;
	$free    = array();
	if ( $count < 1 ) {
		return $free;
	}
	foreach ( abh_writeup_pattern_slots_before( max( $count * 8, 80 ), $before_ts ) as $when ) {
		if ( ! isset( $blocked[ $when ] ) ) {
			$free[] = $when;
		}
	}
	if ( count( $free ) > $count ) {
		$free = array_slice( $free, -$count );
	}
	return $free;
}

/**
 * Pack one list onto consecutive clocks.
 * Scheduled always starts at the next open clock. Pending skips held slots.
 *
 * A pin keeps that film on the chosen slot. The rest of that list fills every
 * other free clock from the next open slot, so moving the earliest film later
 * does not leave a hole at the front.
 *
 * @param string $kind    pending|held
 * @param int    $pin_id
 * @param int    $pin_ts
 */
function abh_writeup_pack_kind( $kind, $pin_id = 0, $pin_ts = 0 ) {
	$kind   = $kind === 'held' ? 'held' : 'pending';
	$pin_id = (int) $pin_id;
	$pin_ts = (int) $pin_ts;
	$rows   = abh_writeup_timed_queue( $kind );
	if ( $pin_id ) {
		$found = false;
		foreach ( $rows as $row ) {
			if ( (int) $row['id'] === $pin_id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			$rows[] = array(
				'id'   => $pin_id,
				'ts'   => $pin_ts > 0 ? $pin_ts : time() + 60,
				'kind' => $kind,
			);
		}
	}
	if ( ! $rows ) {
		return;
	}
	abh_writeup_sort_timed_rows( $rows );
	// Not on site keeps its mornings. Pending yields to held. Drafts yield to both.
	$blocked = $kind === 'pending' ? abh_writeup_held_slots( $pin_id ) : array();
	$next    = abh_writeup_next_pattern_ts();
	$start   = (int) $rows[0]['ts'];
	if ( $next && ( $kind === 'held' || $start < $next ) ) {
		$start = $next;
	}

	$pin_when = '';
	if ( $pin_id && $pin_ts > 0 ) {
		$pin_when = wp_date( 'Y-m-d\TH:i', $pin_ts );
		if ( $kind === 'pending' && $pin_when !== '' && isset( $blocked[ $pin_when ] ) ) {
			$nudge    = abh_writeup_unblocked_slots_after( 1, $pin_ts, $blocked );
			$pin_when = $nudge ? $nudge[0] : '';
		}
		$pin_ts   = $pin_when !== '' && function_exists( 'abh_timestamp_from_site_datetime' )
			? (int) abh_timestamp_from_site_datetime( $pin_when )
			: 0;
		if ( $pin_ts <= time() ) {
			return;
		}
		if ( $pin_ts < $start ) {
			$start = $pin_ts;
		}
	}

	$others = array();
	foreach ( $rows as $row ) {
		if ( $pin_id && (int) $row['id'] === $pin_id ) {
			continue;
		}
		$others[] = $row;
	}
	abh_writeup_sort_timed_rows( $others );

	if ( ! $pin_id || ! $pin_ts || $pin_when === '' ) {
		$times = abh_writeup_unblocked_slots_after( count( $rows ), $start - 1, $blocked );
		foreach ( $rows as $i => $row ) {
			if ( isset( $times[ $i ] ) ) {
				abh_writeup_assign_time( (int) $row['id'], $times[ $i ], $kind );
			}
		}
		return;
	}

	if ( $kind === 'held' ) {
		$blocked[ $pin_when ] = true;
		$times                = abh_writeup_unblocked_slots_after( count( $others ), $start - 1, $blocked );
		foreach ( $others as $i => $row ) {
			if ( isset( $times[ $i ] ) ) {
				abh_writeup_assign_time( (int) $row['id'], $times[ $i ], $kind );
			}
		}
		abh_writeup_assign_time( $pin_id, $pin_when, $kind );
		return;
	}

	$n     = count( $others ) + 1;
	$probe = abh_writeup_unblocked_slots_after( max( $n, 120 ), $start - 1, $blocked );
	$pin_i = null;
	foreach ( $probe as $i => $when ) {
		$ts = function_exists( 'abh_timestamp_from_site_datetime' )
			? (int) abh_timestamp_from_site_datetime( $when )
			: 0;
		if ( $ts && (int) floor( $ts / 60 ) === (int) floor( $pin_ts / 60 ) ) {
			$pin_i = $i;
			break;
		}
	}

	if ( $pin_i !== null && $pin_i < $n ) {
		$window = array_slice( $probe, 0, $n );
		$oi     = 0;
		foreach ( $window as $i => $when ) {
			if ( $i === $pin_i ) {
				abh_writeup_assign_time( $pin_id, $pin_when, $kind );
				continue;
			}
			if ( isset( $others[ $oi ] ) ) {
				abh_writeup_assign_time( (int) $others[ $oi ]['id'], $when, $kind );
				$oi++;
			}
		}
		return;
	}

	if ( $pin_i !== null && count( $others ) >= $pin_i ) {
		for ( $i = 0; $i < $pin_i; $i++ ) {
			abh_writeup_assign_time( (int) $others[ $i ]['id'], $probe[ $i ], $kind );
		}
		abh_writeup_assign_time( $pin_id, $pin_when, $kind );
		$after = array_slice( $others, $pin_i );
		$slots = abh_writeup_unblocked_slots_after( count( $after ), $pin_ts, $blocked );
		foreach ( $after as $i => $row ) {
			if ( isset( $slots[ $i ] ) ) {
				abh_writeup_assign_time( (int) $row['id'], $slots[ $i ], $kind );
			}
		}
		return;
	}

	$fit      = abh_writeup_unblocked_slots_before( count( $others ), $pin_ts, $blocked );
	$overflow = array();
	$take     = count( $fit );
	$skip     = count( $others ) - $take;
	foreach ( $others as $i => $row ) {
		if ( $i < $skip ) {
			$overflow[] = $row;
		} elseif ( isset( $fit[ $i - $skip ] ) ) {
			abh_writeup_assign_time( (int) $row['id'], $fit[ $i - $skip ], $kind );
		}
	}
	abh_writeup_assign_time( $pin_id, $pin_when, $kind );
	if ( $overflow ) {
		$slots = abh_writeup_unblocked_slots_after( count( $overflow ), $pin_ts, $blocked );
		foreach ( $overflow as $i => $row ) {
			if ( isset( $slots[ $i ] ) ) {
				abh_writeup_assign_time( (int) $row['id'], $slots[ $i ], $kind );
			}
		}
	}
}

/**
 * Pack the queue. Held (Not on site) first; pending is packed after held so it yields.
 *
 * @param int    $pin_id
 * @param int    $pin_ts
 * @param string $pin_kind pending|held
 */
function abh_writeup_pack_timed_queue( $pin_id = 0, $pin_ts = 0, $pin_kind = 'pending' ) {
	$pin_id   = (int) $pin_id;
	$pin_kind = $pin_kind === 'held' ? 'held' : 'pending';
	if ( $pin_id ) {
		abh_writeup_pack_kind( $pin_kind, $pin_id, (int) $pin_ts );
	} else {
		abh_writeup_pack_kind( $pin_kind );
	}
	if ( $pin_kind === 'held' ) {
		abh_writeup_pack_kind( 'pending' );
	}
}

/**
 * Park a draft at $when. That slot is theirs. Anyone already there is pushed
 * to the next pattern time, and the rest of the queue stays consecutive.
 *
 * @param int    $movie_id
 * @param string $when datetime-local
 * @return bool
 */
function abh_writeup_place_pending( $movie_id, $when ) {
	$movie_id = (int) $movie_id;
	$when     = str_replace( ' ', 'T', trim( (string) $when ) );
	$ts       = function_exists( 'abh_timestamp_from_site_datetime' ) ? (int) abh_timestamp_from_site_datetime( $when ) : 0;
	if ( $movie_id < 1 || $when === '' || $ts <= time() ) {
		return false;
	}
	if ( (string) get_post_meta( $movie_id, 'abh_writeup_draft_fb', true ) !== '0' ) {
		update_post_meta( $movie_id, 'abh_writeup_draft_fb', '1' );
	}
	abh_writeup_pack_timed_queue( $movie_id, $ts, 'pending' );
	return true;
}

/**
 * Park a scheduled writeup at $ts. That morning is theirs. Anyone already
 * there is pushed to the next pattern time, and the rest of the held list
 * stays consecutive.
 *
 * @param int $movie_id
 * @param int $ts Unix timestamp.
 * @return bool
 */
function abh_writeup_place_held( $movie_id, $ts ) {
	$movie_id = (int) $movie_id;
	$ts       = (int) $ts;
	if ( $movie_id < 1 || $ts <= time() ) {
		return false;
	}
	abh_writeup_pack_timed_queue( $movie_id, $ts, 'held' );
	return true;
}

/**
 * Give pending drafts the daily times from Settings → Writeup drafts.
 *
 * The earliest morning already in the list is the first day. A blank second
 * time keeps every row at the first time, one film a day. A second time
 * alternates the two clocks.
 *
 * @param int[] $ids Movie IDs in the new top-to-bottom order.
 * @return array<int,array{state:string,when:string}>|WP_Error
 */
function abh_reorder_pending_schedule( $ids ) {
	if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
		return new WP_Error( 'abh_cap', 'Forbidden.' );
	}
	$clean = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 && ! in_array( $id, $clean, true ) ) {
			$clean[] = $id;
		}
	}
	if ( count( $clean ) < 2 ) {
		return array();
	}
	$rows = array();
	foreach ( $clean as $id ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'movie' || ! abh_writeup_is_draft( $id ) ) {
			return new WP_Error( 'abh_reorder', 'Only pending writeup drafts can be reordered.' );
		}
		$ts = abh_writeup_pending_ts( $id );
		if ( $ts <= time() ) {
			return new WP_Error( 'abh_reorder', 'Only pending writeup drafts can be reordered.' );
		}
		$rows[] = array(
			'id'   => $id,
			'when' => (string) get_post_meta( $id, 'abh_writeup_pending_at', true ),
			'ts'   => $ts,
		);
	}
	$anchor = $rows[0]['ts'];
	foreach ( $rows as $row ) {
		if ( $row['ts'] < $anchor ) {
			$anchor = $row['ts'];
		}
	}
	$times = abh_writeup_alternating_slots( count( $rows ), $anchor );
	foreach ( $rows as $i => $row ) {
		$id   = (int) $row['id'];
		$when = (string) $times[ $i ];
		update_post_meta( $id, 'abh_writeup_pending_at', $when );
		update_post_meta( $id, 'abh_editor_go_live_draft', $when );
		delete_post_meta( $id, 'abh_writeup_hold_until' );
		delete_post_meta( $id, 'abh_fb_push_when_live' );
		wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $id ) );
	}
	abh_writeup_pack_timed_queue( 0, 0, 'pending' );
	return abh_writeup_queue_row_labels( $clean );
}

/**
 * Give scheduled writeups the daily times from Settings → Writeup drafts.
 *
 * The next open clock is the first slot. Facebook-at-go-live stays as it was
 * on each film. This is the real schedule, not pending approval.
 *
 * @param int[] $ids Movie IDs in the new top-to-bottom order.
 * @return array<int,array{state:string,when:string}>|WP_Error
 */
function abh_reorder_held_schedule( $ids ) {
	if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
		return new WP_Error( 'abh_cap', 'Forbidden.' );
	}
	$clean = array();
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 && ! in_array( $id, $clean, true ) ) {
			$clean[] = $id;
		}
	}
	if ( count( $clean ) < 2 ) {
		return array();
	}
	foreach ( $clean as $id ) {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'movie' || abh_writeup_is_draft( $id ) || ! abh_writeup_is_held( $id ) ) {
			return new WP_Error( 'abh_reorder', 'Only scheduled writeups can be reordered here.' );
		}
	}
	$base = time() + 60;
	foreach ( $clean as $i => $id ) {
		update_post_meta( $id, 'abh_writeup_hold_until', $base + $i );
	}
	abh_writeup_pack_timed_queue( 0, 0, 'held' );
	return abh_writeup_queue_row_labels( $clean );
}

/**
 * WordPress drafts plus compose writeup drafts, for the single Draft view.
 *
 * @return int
 */
function abh_movie_admin_draft_count() {
	$counts = wp_count_posts( 'movie' );
	$wp     = ( $counts && isset( $counts->draft ) ) ? (int) $counts->draft : 0;
	$status = abh_movie_admin_status_counts();
	return $wp + (int) $status['drafts'];
}

function abh_movie_admin_status_counts() {
	static $counts = null;
	if ( is_array( $counts ) ) {
		return $counts;
	}
	global $wpdb;
	$now  = time();
	$base = $wpdb->prepare(
		"FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'publish'",
		'movie'
	);
	$has_writeup = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = 'abh_editorial' AND TRIM(m.meta_value) <> '')";
	$is_draft    = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} d WHERE d.post_id = p.ID AND d.meta_key = 'abh_writeup_draft' AND d.meta_value = '1')";
	$is_pending  = $wpdb->prepare(
		"EXISTS (SELECT 1 FROM {$wpdb->postmeta} pend WHERE pend.post_id = p.ID AND pend.meta_key = 'abh_writeup_pending_at' AND pend.meta_value > %s)",
		wp_date( 'Y-m-d\TH:i' )
	);
	$held        = $wpdb->prepare(
		"EXISTS (SELECT 1 FROM {$wpdb->postmeta} h WHERE h.post_id = p.ID AND h.meta_key = 'abh_writeup_hold_until' AND h.meta_value+0 > %d)",
		$now
	);
	$counts = array(
		'catalog'   => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND NOT {$has_writeup}" ),
		'scheduled' => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND {$has_writeup} AND {$held} AND NOT {$is_draft}" ),
		'on_site'   => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND {$has_writeup} AND NOT {$held} AND NOT {$is_draft}" ),
		'drafts'    => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND {$is_draft} AND NOT {$is_pending}" ),
		'pending'   => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND {$is_draft} AND {$is_pending}" ),
		'facebook'  => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} f WHERE f.post_id = p.ID AND f.meta_key = 'abh_fb_post_id' AND f.meta_value <> '')" ),
		'has_media' => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND EXISTS (SELECT 1 FROM {$wpdb->posts} d WHERE d.post_type = 'abh_disc' AND d.post_status = 'publish' AND d.post_parent = p.ID)" ),
		'no_media'  => (int) $wpdb->get_var( "SELECT COUNT(p.ID) {$base} AND NOT EXISTS (SELECT 1 FROM {$wpdb->posts} d WHERE d.post_type = 'abh_disc' AND d.post_status = 'publish' AND d.post_parent = p.ID)" ),
	);
	return $counts;
}

add_filter(
	'display_post_states',
	function ( $states, $post ) {
		if ( ! $post || $post->post_type !== 'movie' ) {
			return $states;
		}
		if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $post->ID ) ) {
			$pending_ts = function_exists( 'abh_writeup_pending_ts' ) ? abh_writeup_pending_ts( $post->ID ) : 0;
			if ( $pending_ts > time() ) {
				$states['abh_pending'] = 'Needs Approval';
			} else {
				$states['abh_draft'] = 'Writeup draft';
			}
			return $states;
		}
		if ( ! abh_movie_has_writeup( $post->ID ) ) {
			$states['abh_catalog'] = 'Catalog';
			return $states;
		}
		if ( abh_writeup_is_held( $post->ID ) ) {
			$states['abh_held'] = '<span style="color:#b32d2e">Scheduled</span>';
		}
		return $states;
	},
	10,
	2
);

/**
 * Go-live time and Facebook choice from the movie editor Publish box.
 *
 * @return array{ts:int,future:bool,push:bool}
 */
function abh_editor_go_live_request() {
	$when = isset( $_POST['abh_editor_go_live'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_editor_go_live'] ) ) : '';
	$ts   = ( $when !== '' && function_exists( 'abh_timestamp_from_site_datetime' ) ) ? abh_timestamp_from_site_datetime( $when ) : time();
	$ts   = (int) $ts;
	if ( $ts < 1 ) {
		$ts = time();
	}
	$push = ! empty( $_POST['abh_editor_push_fb'] ) && function_exists( 'abh_fb_can_push' ) && abh_fb_can_push();
	return array(
		'ts'     => $ts,
		'future' => $ts > time(),
		'push'   => $push,
	);
}

add_filter(
	'wp_insert_post_data',
	function ( $data, $postarr ) {
		if ( ! isset( $data['post_type'] ) || $data['post_type'] !== 'movie' ) {
			return $data;
		}
		$choice = isset( $_POST['abh_writeup_status'] ) ? sanitize_key( wp_unslash( $_POST['abh_writeup_status'] ) ) : '';
		$posted = isset( $_POST['post_status'] ) ? sanitize_key( wp_unslash( $_POST['post_status'] ) ) : '';
		$inline = isset( $_POST['_status'] ) ? sanitize_key( wp_unslash( $_POST['_status'] ) ) : '';
		if ( $choice === 'draft' || $posted === 'abh_writeup_draft' || $inline === 'abh_writeup_draft' ) {
			$data['post_status'] = 'publish';
		}
		$publishing = isset( $_POST['abh_publish_writeup'] )
			&& (string) wp_unslash( $_POST['abh_publish_writeup'] ) === '1'
			&& function_exists( 'abh_user_can_compose_writeup' )
			&& abh_user_can_compose_writeup();
		if ( $publishing ) {
			$go_live = abh_editor_go_live_request();
			$stamp   = $go_live['future'] ? time() : $go_live['ts'];
			$data['post_status']   = 'publish';
			$data['post_date']     = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $stamp ), 'Y-m-d H:i:s' );
			$data['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $stamp );
		} elseif ( isset( $_POST['abh_editorial_nonce'] ) && wp_verify_nonce( wp_unslash( $_POST['abh_editorial_nonce'] ), 'abh_editorial' ) ) {
			$gmt = isset( $data['post_date_gmt'] ) ? strtotime( $data['post_date_gmt'] . ' GMT' ) : 0;
			if ( $gmt && $gmt > time() + 60 ) {
				$data['post_status']   = 'publish';
				$data['post_date']     = current_time( 'mysql' );
				$data['post_date_gmt'] = current_time( 'mysql', true );
			}
		}
		if ( isset( $data['post_status'] ) && $data['post_status'] === 'future' ) {
			$data['post_status']   = 'publish';
			$data['post_date']     = current_time( 'mysql' );
			$data['post_date_gmt'] = current_time( 'mysql', true );
		}
		return $data;
	},
	20,
	2
);

add_filter(
	'quick_edit_statuses',
	function ( $statuses, $post_type ) {
		if ( $post_type !== 'movie' || ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return $statuses;
		}
		$next = array();
		foreach ( $statuses as $key => $label ) {
			$next[ $key ] = $label;
			if ( $key === 'publish' ) {
				$next['abh_writeup_draft'] = 'Writeup draft';
			}
		}
		if ( ! isset( $next['abh_writeup_draft'] ) ) {
			$next['abh_writeup_draft'] = 'Writeup draft';
		}
		return $next;
	},
	10,
	2
);

add_action(
	'add_inline_data',
	function ( $post ) {
		if ( ! $post || $post->post_type !== 'movie' ) {
			return;
		}
		$pending = (string) get_post_meta( $post->ID, 'abh_writeup_pending_at', true );
		$hold    = function_exists( 'abh_writeup_hold_until' ) ? abh_writeup_hold_until( $post->ID ) : 0;
		$held    = $hold > time() ? wp_date( 'Y-m-d\TH:i', $hold ) : '';
		echo '<div class="abh_writeup_draft">' . ( abh_writeup_is_draft( $post->ID ) ? '1' : '0' ) . '</div>';
		echo '<div class="abh_writeup_pending">' . esc_html( $pending ) . '</div>';
		echo '<div class="abh_writeup_held">' . esc_html( $held ) . '</div>';
	}
);

add_action(
	'quick_edit_custom_box',
	function ( $column, $post_type ) {
		if ( $post_type !== 'movie' ) {
			return;
		}
		// The list this box was opened from. The saved row comes back in a
		// request of its own, where the URL no longer names the list, and core
		// fires this only for the columns the list is showing, so whichever of
		// these two the list has speaks for it: Landings where the column
		// rides, the Writeup column beside it everywhere else.
		$marker = abh_movie_list_shows_landings() ? 'abh_landings' : 'abh_writeup';
		if ( $column === $marker ) {
			echo '<input type="hidden" name="abh_list_view" value="' . esc_attr( abh_movie_admin_list_filter() ) . '" />';
		}
		if ( $column !== 'abh_writeup' ) {
			return;
		}
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return;
		}
		$kind = function_exists( 'abh_movie_list_schedule_kind' ) ? abh_movie_list_schedule_kind() : '';
		echo '<fieldset class="inline-edit-col-left"><div class="inline-edit-col abh-quick-pending">';
		echo '<input type="hidden" name="abh_schedule_kind" value="' . esc_attr( $kind ) . '" />';
		echo '<label class="abh-quick-hold"><span class="title">Go Live</span><span class="input-text-wrap">';
		echo '<input type="datetime-local" name="abh_writeup_hold_at" value="" step="60" />';
		echo '</span></label>';
		echo '<span class="abh-quick-pending-help abh-quick-hold">This film keeps that time. Other scheduled films stay on the next open clocks.</span>';
		echo '<label class="abh-quick-pending-time"><span class="title">Pending</span><span class="input-text-wrap">';
		echo '<input type="datetime-local" name="abh_writeup_pending_at" value="" step="60" />';
		echo '</span></label>';
		echo '<span class="abh-quick-pending-help abh-quick-pending-time">This film keeps that time. A film already there moves to the next morning. The list stays consecutive. Empty clears it.</span>';
		echo '</div></fieldset>';
	},
	10,
	2
);

add_action(
	'save_post_movie',
	function ( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		// Quick Edit posts one row over Ajax. Bulk edit is a GET on edit.php, where
		// the bulk-posts nonce is the proof the screen meant it.
		$inline = isset( $_POST['_inline_edit'] ) && wp_verify_nonce( wp_unslash( $_POST['_inline_edit'] ), 'inlineeditnonce' );
		$bulk   = isset( $_REQUEST['bulk_edit'] ) && isset( $_REQUEST['_wpnonce'] ) && wp_verify_nonce( wp_unslash( $_REQUEST['_wpnonce'] ), 'bulk-posts' );
		if ( ! $inline && ! $bulk ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return;
		}
		$kind   = isset( $_POST['abh_schedule_kind'] ) ? sanitize_key( wp_unslash( $_POST['abh_schedule_kind'] ) ) : '';
		$status = isset( $_REQUEST['_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['_status'] ) ) : '';
		$held   = function_exists( 'abh_writeup_is_held' ) && abh_writeup_is_held( $post_id );
		// Status is an outright ask for the draft, in Quick Edit and in bulk edit
		// alike, so it is read before the Go Live time: a published film already
		// on the schedule goes back to draft instead of being pinned to its
		// morning. Quick Edit draws the Go Live field for those rows, so the guard
		// below used to answer first and the choice was lost.
		if ( $status === 'abh_writeup_draft' ) {
			$when = isset( $_POST['abh_writeup_pending_at'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_writeup_pending_at'] ) ) : '';
			$when = str_replace( ' ', 'T', trim( $when ) );
			if ( $when === '' ) {
				abh_writeup_move_to_draft( $post_id );
				return;
			}
			update_post_meta( $post_id, 'abh_writeup_draft', '1' );
			if ( ! get_post_meta( $post_id, 'abh_writeup_draft_when', true ) ) {
				update_post_meta( $post_id, 'abh_writeup_draft_when', current_time( 'mysql' ) );
			}
			abh_writeup_place_pending( $post_id, $when );
			return;
		}
		if ( $kind === 'held' || $held ) {
			$when = isset( $_POST['abh_writeup_hold_at'] ) ? sanitize_text_field( wp_unslash( $_POST['abh_writeup_hold_at'] ) ) : '';
			$when = str_replace( ' ', 'T', trim( $when ) );
			if ( $when !== '' && function_exists( 'abh_timestamp_from_site_datetime' ) ) {
				$ts = (int) abh_timestamp_from_site_datetime( $when );
				if ( $ts > time() ) {
					abh_writeup_place_held( $post_id, $ts );
				}
			}
			return;
		}
		if ( $status === 'publish' && abh_writeup_is_draft( $post_id ) ) {
			delete_post_meta( $post_id, 'abh_writeup_draft' );
			delete_post_meta( $post_id, 'abh_writeup_draft_when' );
			delete_post_meta( $post_id, 'abh_writeup_draft_fb' );
			delete_post_meta( $post_id, 'abh_writeup_pending_at' );
			delete_post_meta( $post_id, 'abh_writeup_hold_until' );
			wp_clear_scheduled_hook( 'abh_writeup_go_live', array( $post_id ) );
			abh_writeup_pack_timed_queue( 0, 0, 'pending' );
		}
	},
	20
);

add_action(
	'admin_footer-edit.php',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'edit' || $screen->post_type !== 'movie' ) {
			return;
		}
		$can_compose = function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup();
		$nonce       = $can_compose ? wp_create_nonce( 'abh_writeup_queue_labels' ) : '';
		$sort        = function_exists( 'abh_movie_list_schedule_reorder' ) && abh_movie_list_schedule_reorder() ? '1' : '0';
		echo '<style>.inline-edit-row .abh-quick-pending{margin-top:6px}.inline-edit-row .abh-quick-pending .title{min-width:5rem}.inline-edit-row .abh-quick-pending input[type=datetime-local]{width:100%;max-width:16rem}.inline-edit-row .abh-quick-pending-help{display:block;margin:.25rem 0 0 5rem;color:#646970;font-size:12px}.column-abh_photos{width:6em}</style>';
		echo '<script>jQuery(function($){function ensureHandles(){var list=$("#the-list");var html=\'<span class="abh-schedule-handle dashicons dashicons-menu" title="Drag to reorder" role="button" aria-label="Drag to reorder"></span> \';list.children("tr.abh-schedule-row").each(function(){var tr=$(this);var cell=tr.children("td.column-abh_writeup");if(cell.length&&!cell.find(".abh-schedule-handle").length)cell.prepend(html);var title=tr.children(".column-title, .column-primary").first();if(title.length&&!title.find(".abh-schedule-handle").length)title.prepend(html);});if(list.hasClass("ui-sortable")){list.sortable("refresh");}}function paintQueue(rows,sort){$.each(rows||{},function(id,row){var tr=$("#post-"+id);if(!tr.length)return;if(row.ts){tr.attr("data-abh-ts",row.ts);tr.addClass("abh-schedule-row");if(row.kind==="held"){tr.addClass("abh-held-schedule");}else if(row.kind==="pending"){tr.addClass("abh-pending-schedule");}}else{tr.removeAttr("data-abh-ts");}if(row.when){tr.find(".abh-schedule-when").text(row.when);}var hidden=$("#inline_"+id+" .abh_writeup_pending");if(hidden.length){hidden.text(row.pending||"");}var heldHidden=$("#inline_"+id+" .abh_writeup_held");if(heldHidden.length){heldHidden.text(row.held||"");}});ensureHandles();if(!sort)return;var list=$("#the-list");var sched=list.children("tr.abh-schedule-row");if(sched.length<2)return;var sorted=sched.get().sort(function(a,b){var ta=parseInt($(a).attr("data-abh-ts"),10)||0;var tb=parseInt($(b).attr("data-abh-ts"),10)||0;if(ta===tb)return 0;if(!ta)return 1;if(!tb)return -1;return ta-tb;});var after=sched.last().next();sched.detach();if(after.length){$(sorted).insertBefore(after);}else{list.append(sorted);}if(list.hasClass("ui-sortable")){list.sortable("refresh");}}window.abhPaintWriteupQueue=paintQueue;ensureHandles();';
		if ( $can_compose ) {
			echo 'function refreshQueue(){var ids=$("#the-list tr[id^=\'post-\']").map(function(){return String(this.id||"").replace("post-","");}).get();if(!ids.length)return;$.post(ajaxurl,{action:"abh_writeup_queue_labels",_ajax_nonce:"' . esc_js( $nonce ) . '",ids:ids}).done(function(res){if(!res||!res.success||!res.data||!res.data.rows){window.location.reload();return;}paintQueue(res.data.rows,' . esc_js( $sort ) . ');}).fail(function(){window.location.reload();});}$(document).ajaxSuccess(function(e,xhr,settings){var data=settings&&settings.data;if(typeof data!=="string")return;if(!/(?:^|&)action=inline-save(?:&|$)/.test(data))return;setTimeout(refreshQueue,150);});';
		}
		echo 'if(typeof inlineEditPost==="undefined")return;var edit=inlineEditPost.edit;function paintPending(row){var status=row.find("select[name=_status]").val();var held=$.trim(row.find("input[name=abh_writeup_hold_at]").val());var isDraft=status==="abh_writeup_draft";var isHeld=held!==""&&!isDraft;row.find(".abh-quick-pending").toggle(isHeld||isDraft);row.find(".abh-quick-hold").toggle(isHeld);row.find(".abh-quick-pending-time").toggle(isDraft);row.find("input[name=abh_schedule_kind]").val(isHeld?"held":(isDraft?"pending":""));}inlineEditPost.edit=function(id){var result=edit.apply(this,arguments);var realId=typeof id==="object"?this.getId(id):id;var row=$("tr.inline-edit-row");var mark=$("#inline_"+realId+" .abh_writeup_draft").text();if(mark==="1"){row.find("select[name=_status]").val("abh_writeup_draft");}var pending=$.trim($("#inline_"+realId+" .abh_writeup_pending").text());row.find("input[name=abh_writeup_pending_at]").val(pending);var held=$.trim($("#inline_"+realId+" .abh_writeup_held").text());row.find("input[name=abh_writeup_hold_at]").val(held);paintPending(row);row.find("select[name=_status]").off("change.abhPending").on("change.abhPending",function(){paintPending(row);});return result;};/* A list page can come back with its row handler gone -- a tab that sat open across a deploy answers a Quick Edit click with nothing at all -- so a click that leaves no editor on screen is opened from here. */document.addEventListener("click",function(event){var button=event.target&&event.target.closest?event.target.closest("button.editinline, a.editinline"):null;if(!button||!button.closest("#the-list"))return;var row=button.closest("tr");var id=row&&row.id?String(row.id).replace("post-",""):"";if(!id)return;setTimeout(function(){if(document.getElementById("edit-"+id))return;button.setAttribute("aria-expanded","true");inlineEditPost.edit(button);},0);},true);});</script>';
	}
);

add_action(
	'post_submitbox_misc_actions',
	function ( $post ) {
		if ( ! $post || $post->post_type !== 'movie' ) {
			return;
		}
		echo '<input type="hidden" name="abh_writeup_status" id="abh_writeup_status" value="" />';
		$is_draft   = abh_writeup_is_draft( $post->ID );
		$is_catalog = abh_movie_is_catalog( $post->ID );
		if ( ! $is_draft && ! $is_catalog ) {
			return;
		}
		$can_publish = function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup();
		if ( $is_catalog ) {
			echo '<div class="misc-pub-section">Catalog. The movie page stays public. Publishing here turns it into a writeup. Until then, visitors still see the catalog page.</div>';
		} else {
			$pending_ts = function_exists( 'abh_writeup_pending_ts' ) ? abh_writeup_pending_ts( $post->ID ) : 0;
			if ( $pending_ts > time() ) {
				echo '<div class="misc-pub-section">Writeup: <strong>Pending</strong> approval for ' . esc_html( wp_date( 'M j, Y g:i a', $pending_ts ) ) . '. It stays off the site until you schedule it.</div>';
			} else {
				echo '<div class="misc-pub-section">Writeup: <strong>Draft</strong>. Visitors still see the catalog page. Update keeps the draft.</div>';
			}
		}
		if ( ! $can_publish ) {
			return;
		}
		$can_fb    = function_exists( 'abh_fb_can_push' ) && abh_fb_can_push();
		$hold      = function_exists( 'abh_writeup_hold_until' ) ? abh_writeup_hold_until( $post->ID ) : 0;
		$page_ts   = (int) get_post_time( 'U', true, $post );
		$pending_ts = function_exists( 'abh_writeup_pending_ts' ) ? abh_writeup_pending_ts( $post->ID ) : 0;
		$saved     = (string) get_post_meta( $post->ID, 'abh_editor_go_live_draft', true );
		$saved_ts  = ( $saved !== '' && function_exists( 'abh_timestamp_from_site_datetime' ) ) ? abh_timestamp_from_site_datetime( $saved ) : 0;
		$from_page = false;
		if ( $hold > time() ) {
			$prefill = $hold;
		} elseif ( $pending_ts > time() ) {
			$slot = function_exists( 'abh_writeup_next_free_pattern_slot' ) ? abh_writeup_next_free_pattern_slot( $post->ID, 'held' ) : '';
			$prefill = ( $slot !== '' && function_exists( 'abh_timestamp_from_site_datetime' ) )
				? (int) abh_timestamp_from_site_datetime( $slot )
				: $pending_ts;
		} elseif ( $saved_ts > time() + 30 ) {
			$prefill = $saved_ts;
		} elseif ( $page_ts > time() + 60 ) {
			$prefill   = $page_ts;
			$from_page = true;
		} else {
			$prefill = ( function_exists( 'abh_timestamp_from_site_datetime' ) && function_exists( 'abh_writeup_next_free_pattern_slot' ) )
				? (int) abh_timestamp_from_site_datetime( (string) abh_writeup_next_free_pattern_slot( $post->ID, 'held' ) )
				: time();
		}
		$future    = $prefill > time() + 30;
		$draft_fb = (string) get_post_meta( $post->ID, 'abh_writeup_draft_fb', true );
		$when_fb  = (string) get_post_meta( $post->ID, 'abh_fb_push_when_live', true );
		$fb_on    = $draft_fb === '1' || $when_fb === '1';
		if ( $draft_fb !== '0' && $when_fb !== '0' && ( $is_draft || $is_catalog || $future ) ) {
			$fb_on = true;
		}
		$tz_label  = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : (string) get_option( 'timezone_string', '' );
		if ( $tz_label === '' ) {
			$off      = (float) get_option( 'gmt_offset', 0 );
			$tz_label = 'UTC' . ( $off >= 0 ? '+' : '' ) . $off;
		}
		if ( $future && $can_fb && $fb_on ) {
			$button = 'Schedule on Site and Facebook';
		} elseif ( $future ) {
			$button = 'Schedule on Site';
		} elseif ( $can_fb && $fb_on ) {
			$button = 'Publish on Site and Facebook';
		} else {
			$button = 'Publish on Site';
		}
		echo '<div class="misc-pub-section" style="padding-top:0">';
		echo '<label for="abh_editor_go_live"><strong>Writeup goes live</strong></label>';
		echo '<input type="datetime-local" name="abh_editor_go_live" id="abh_editor_go_live" value="' . esc_attr( wp_date( 'Y-m-d\TH:i', $prefill ) ) . '" style="display:block;width:100%;margin:6px 0" />';
		echo '<button type="button" class="button" id="abh_editor_go_live_now">Now</button>';
		echo '<p class="description" id="abh_editor_go_live_help">';
		if ( $from_page ) {
			echo 'Filled from Published on. That date is only the movie page. This time is when the writeup appears on the homepage.';
		} else {
			$default_clock = function_exists( 'abh_writeup_default_clock_label' ) ? abh_writeup_default_clock_label() : '9:00 am';
			echo 'Published on above is only the movie page. Schedule on site uses the next open 9:00 / 3:00 slot. Drag scheduled films to move them. The picker starts at the next ' . esc_html( $default_clock ) . '.';
		}
		echo ' Times are ' . esc_html( $tz_label ) . '.</p>';
		if ( $can_fb ) {
			echo '<p style="margin:8px 0 0"><label><input type="checkbox" name="abh_editor_push_fb" id="abh_editor_push_fb" value="1" ' . checked( $fb_on, true, false ) . ' /> <span id="abh_editor_push_fb_label">' . ( $future ? 'Also post to Facebook at that time' : 'Also post to Facebook' ) . '</span></label></p>';
			echo '<p class="description" id="abh_editor_push_fb_help">On by default. Uncheck to put the writeup on the site only.</p>';
		} elseif ( function_exists( 'abh_fb_has_credentials' ) && abh_fb_has_credentials() ) {
			echo '<p class="description">' . esc_html( function_exists( 'abh_fb_outbound_disabled_message' ) ? abh_fb_outbound_disabled_message() : 'Facebook posting is turned off on this environment.' ) . '</p>';
		}
		echo '<p style="margin:10px 0 0"><button type="submit" name="abh_publish_writeup" id="abh_publish_writeup" class="button button-primary button-large" value="1">' . esc_html( $button ) . '</button></p>';
		if ( $is_draft || $is_catalog ) {
			echo '<p style="margin:8px 0 0"><button type="submit" name="abh_schedule_pending" id="abh_schedule_pending" class="button" value="1">Schedule Pending Approval</button></p>';
			echo '<p class="description">Saves that time on the draft. The writeup stays off the site until you use the button above.</p>';
		}
		echo '</div>';
		$offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * 60 );
		echo '<script>(function(){var when=document.getElementById("abh_editor_go_live");var fb=document.getElementById("abh_editor_push_fb");var btn=document.getElementById("abh_publish_writeup");var fbLabel=document.getElementById("abh_editor_push_fb_label");var nowBtn=document.getElementById("abh_editor_go_live_now");var offset=' . $offset . ';function pad(n){return (n<10?"0":"")+n;}function nowValue(){var d=new Date(Date.now()+offset*60000);return d.getUTCFullYear()+"-"+pad(d.getUTCMonth()+1)+"-"+pad(d.getUTCDate())+"T"+pad(d.getUTCHours())+":"+pad(d.getUTCMinutes());}function later(){if(!when||!when.value)return false;var t=new Date(when.value);return !isNaN(t.getTime())&&t.getTime()>Date.now()+30000;}function sync(){var ahead=later();var withFb=!!(fb&&fb.checked);if(fbLabel)fbLabel.textContent=ahead?"Also post to Facebook at that time":"Also post to Facebook";if(!btn)return;if(ahead&&withFb)btn.textContent="Schedule on Site and Facebook";else if(ahead)btn.textContent="Schedule on Site";else if(withFb)btn.textContent="Publish on Site and Facebook";else btn.textContent="Publish on Site";}if(when){when.addEventListener("change",sync);when.addEventListener("input",sync);}if(fb)fb.addEventListener("change",sync);if(nowBtn&&when){nowBtn.addEventListener("click",function(){when.value=nowValue();sync();});}sync();var lastPub=null;if(btn){btn.addEventListener("click",function(){lastPub=btn;},true);}var postForm=document.getElementById("post");if(postForm&&fb){postForm.addEventListener("submit",function(e){var sub=e.submitter||lastPub;if(!sub||sub.id!=="abh_publish_writeup"||fb.checked)return;if(!window.confirm("Facebook posting is off. Schedule this writeup on the site only?"))e.preventDefault();});}})();</script>';
	}
);

add_action(
	'admin_notices',
	function () {
		if ( ! is_admin() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' || $screen->post_type !== 'movie' ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
		$note    = $post_id ? (string) get_post_meta( $post_id, 'abh_editor_publish_note', true ) : '';
		if ( $note === '' ) {
			return;
		}
		delete_post_meta( $post_id, 'abh_editor_publish_note' );
		$when = '';
		if ( $note === 'scheduled' || $note === 'scheduled_fb' || $note === 'pending' ) {
			if ( $note === 'pending' && function_exists( 'abh_writeup_pending_ts' ) ) {
				$hold = abh_writeup_pending_ts( $post_id );
			} else {
				$hold = function_exists( 'abh_writeup_hold_until' ) ? abh_writeup_hold_until( $post_id ) : 0;
			}
			$when = $hold ? wp_date( 'M j, Y g:i a', $hold ) : '';
		}
		$class = 'notice notice-success is-dismissible';
		if ( $note === 'scheduled_fb' ) {
			$msg = 'Writeup scheduled' . ( $when !== '' ? ' for ' . $when : '' ) . '. Facebook will post at the same time. The movie page stays up.';
		} elseif ( $note === 'scheduled' ) {
			$msg = 'Writeup scheduled' . ( $when !== '' ? ' for ' . $when : '' ) . '. Facebook will not post until you send it. The movie page stays up.';
		} elseif ( $note === 'pending' ) {
			$msg = 'Scheduled pending approval' . ( $when !== '' ? ' for ' . $when : '' ) . '. It stays off the site until you schedule it.';
		} elseif ( $note === 'pending_empty' ) {
			$class = 'notice notice-warning is-dismissible';
			$msg   = 'Add a writeup before scheduling it pending approval.';
		} elseif ( $note === 'pending_past' ) {
			$class = 'notice notice-warning is-dismissible';
			$msg   = 'Choose a future time to schedule pending approval.';
		} elseif ( $note === 'published_fb' ) {
			$msg = 'Writeup published on the site and posted to Facebook.';
		} elseif ( $note === 'published_fb_error' ) {
			$class = 'notice notice-warning is-dismissible';
			$msg   = 'Writeup published on the site. Facebook did not post. See the error under the writeup.';
		} else {
			$msg = 'Writeup published on the site.';
		}
		echo '<div class="' . esc_attr( $class ) . '"><p>' . esc_html( $msg ) . '</p></div>';
		// A scheduled writeup carries its gallery onto the movie page and to Facebook.
		// Nudge when the stills are not the usual four, the number drafting pulls.
		if ( in_array( $note, array( 'scheduled', 'scheduled_fb' ), true ) ) {
			$photos = function_exists( 'abh_writeup_gallery_items' ) ? abh_writeup_gallery_items( $post_id ) : array();
			$count  = count( $photos );
			if ( 4 !== $count ) {
				$photos_msg = 0 === $count
					? 'This scheduled writeup has no photos. Four is the usual number.'
					: 'This scheduled writeup has ' . $count . ' photo' . ( 1 === $count ? '' : 's' ) . '. Four is the usual number.';
				echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $photos_msg ) . '</p></div>';
			}
		}
	}
);

add_filter(
	'get_user_option_closedpostboxes_movie',
	function ( $closed ) {
		$start_closed = array( 'postexcerpt', 'trackbacksdiv', 'postcustom' );
		if ( ! is_array( $closed ) ) {
			$closed = array();
		}
		return array_values( array_unique( array_merge( $closed, $start_closed ) ) );
	}
);

add_action(
	'admin_footer-post.php',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'post' || $screen->post_type !== 'movie' ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		$is_writeup_draft = abh_writeup_is_draft( $post->ID ) ? 'true' : 'false';
		echo '<script>jQuery(function(){var select=document.getElementById("post_status");var display=document.getElementById("post-status-display");var hidden=document.getElementById("hidden_post_status");var form=document.getElementById("post");var flag=document.getElementById("abh_writeup_status");if(!select)return;var opt=select.querySelector("option[value=\'abh_writeup_draft\']");if(!opt){opt=document.createElement("option");opt.value="abh_writeup_draft";opt.textContent="Writeup draft";select.appendChild(opt);}var isDraft=' . $is_writeup_draft . ';var started=isDraft?"abh_writeup_draft":select.value;if(isDraft){select.value="abh_writeup_draft";if(hidden)hidden.value="abh_writeup_draft";if(display)display.textContent="Writeup draft";}if(!form)return;function titleInWriteup(title,text){title=String(title||"").trim();text=String(text||"");if(!title||!text.trim())return true;function norm(s){s=String(s||"").replace(/&(?:amp|#38);|&|\\+/gi," and ");return s.toLowerCase().replace(/[^a-z0-9]+/g," ").replace(/^\\s+|\\s+$/g,"").replace(/\\s+/g," ");}var film=norm(title.replace(/\\s*\\(\\d{4}\\)\\s*$/,""));var body=" "+norm(text)+" ";if(!film)return true;if(body.indexOf(" "+film+" ")!==-1)return true;var bare=film.replace(/^(the|a|an) /,"");if(bare&&bare!==film&&body.indexOf(" "+bare+" ")!==-1)return true;return false;}form.addEventListener("submit",function(e){var submitter=e.submitter;var publishing=submitter&&submitter.name==="abh_publish_writeup";var chosen=select.value;if(flag){if(chosen==="abh_writeup_draft")flag.value="draft";else if(started==="abh_writeup_draft"&&chosen==="publish")flag.value="live";}if(chosen==="abh_writeup_draft")select.value="publish";var goingLive=publishing||(flag&&flag.value==="live");var writeup=document.getElementById("abh_editorial_text");var titleEl=document.getElementById("title");if(writeup&&titleEl&&!titleInWriteup(titleEl.value,writeup.value)){var film=titleEl.value.trim();if(!window.confirm("The writeup does not mention “"+film+"”. Save anyway?")){e.preventDefault();select.value=chosen;if(flag)flag.value="";return;}}if(!goingLive)return;if(writeup&&!writeup.value.trim()){e.preventDefault();select.value=chosen;if(flag)flag.value="";window.alert("Writeup text is required.");return;}});});</script>';
	}
);

/**
 * Author cell for the ABH Movies list. A movie created from a signed-out search
 * is stored with no author (0), and reads as "Anonymous" rather than naming the
 * shared site account. Everyone else keeps the usual linked display name.
 *
 * @param int $post_id
 */
function abh_movie_list_author_cell( $post_id ) {
	$author_id = (int) get_post_field( 'post_author', (int) $post_id );
	$user      = $author_id > 0 ? get_userdata( $author_id ) : false;
	if ( ! $user ) {
		echo 'Anonymous';
		return;
	}
	$url = add_query_arg(
		array(
			'post_type' => 'movie',
			'author'    => $author_id,
		),
		admin_url( 'edit.php' )
	);
	echo '<a href="' . esc_url( $url ) . '">' . esc_html( $user->display_name ) . '</a>';
}

/**
 * A Movies list column heading, with its explanation on hover.
 *
 * Wrapped in a span rather than set on the `th` because the heading's markup
 * does not exist yet when this filter runs: a sortable heading is a link around
 * a span of its own. Screen Options reads the tags off the label for its
 * checkbox list, so the words are all that is left there.
 *
 * @param string $label Visible heading.
 * @param string $help  Explanation, shown on hover.
 * @return string
 */
function abh_movie_list_heading( $label, $help ) {
	return '<span title="' . esc_attr( $help ) . '">' . esc_html( $label ) . '</span>';
}

/**
 * Whether the Landings column belongs on the list being drawn.
 *
 * Landings are a reading of a live page, so the column rides the Published
 * list alone: the queue, the drafts, the Facebook work and the catalog views
 * are read for their own state, not for traffic.
 *
 * @return bool
 */
function abh_movie_list_shows_landings() {
	// Quick Edit redraws one row in a request of its own, with no list in the
	// URL: the box posts the list back, so the redrawn row keeps its columns.
	$view = isset( $_POST['abh_list_view'] )
		? sanitize_key( wp_unslash( $_POST['abh_list_view'] ) )
		: abh_movie_admin_list_filter();
	return $view === 'on_site';
}

/**
 * The columns this plugin adds to the Movies list, in the order they appear.
 *
 * One list so the heading and its explanation cannot drift apart: the label is
 * what the column shows, the help is the one short sentence hovering it says.
 *
 * @return array<string,array{0:string,1:string}> column => label, help.
 */
function abh_movie_list_headings() {
	$headings = array(
		'abh_writeup'  => array( 'Writeup', 'Where the writeup stands: Catalog, Draft, Needs Approval, Scheduled or Published.' ),
		'abh_photos'   => array( 'Photos', 'How many photos are in the writeup gallery.' ),
		'abh_media'    => array( 'Media', 'How many disc editions are on file for the film.' ),
		'abh_facebook' => array( 'Facebook', 'Where the writeup’s Facebook post stands: Posted, When live or Not posted.' ),
	);
	if ( abh_movie_list_shows_landings() ) {
		$headings['abh_landings'] = array( 'Landings', sprintf( 'Movie page opens in the last %d days and how many different people were behind them: total/unique.', abh_movie_admin_landing_days() ) );
	}
	return $headings;
}

add_filter(
	'manage_movie_posts_columns',
	function ( $cols ) {
		$new    = array();
		$author = null;
		foreach ( $cols as $key => $label ) {
			if ( $key === 'author' ) {
				$author = $label;
				continue;
			}
			$new[ $key ] = $label;
			if ( $key === 'title' ) {
				foreach ( abh_movie_list_headings() as $column => $spec ) {
					$new[ $column ] = abh_movie_list_heading( $spec[0], $spec[1] );
				}
			}
			if ( $key === 'taxonomy-movie_category' ) {
				$new[ $key ] = abh_movie_list_heading( 'Category', 'The categories the film is filed under.' );
			}
		}
		if ( $author !== null ) {
			$new['abh_author'] = $author;
		}
		return $new;
	}
);

add_action(
	'manage_movie_posts_custom_column',
	function ( $column, $post_id ) {
		$post_id = (int) $post_id;
		if ( $column === 'abh_author' ) {
			abh_movie_list_author_cell( $post_id );
			return;
		}
		if ( $column === 'abh_writeup' ) {
			if ( function_exists( 'abh_writeup_is_draft' ) && abh_writeup_is_draft( $post_id ) ) {
				$pending = function_exists( 'abh_writeup_pending_ts' ) ? abh_writeup_pending_ts( $post_id ) : 0;
				if ( $pending > time() ) {
					if ( abh_movie_list_schedule_reorder() && function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup() ) {
						echo '<span class="abh-schedule-handle dashicons dashicons-menu" title="Drag to reorder" role="button" aria-label="Drag to reorder"></span> ';
					}
					echo '<strong>Needs Approval</strong><br>';
					echo '<span class="description abh-schedule-when">' . esc_html( wp_date( 'D, M j, g:i a', $pending ) ) . '</span>';
					return;
				}
				echo '<strong>Draft</strong>';
				return;
			}
			if ( ! abh_movie_has_writeup( $post_id ) ) {
				echo '<span style="color:#646970">Catalog</span>';
				return;
			}
			$hold = abh_writeup_hold_until( $post_id );
			if ( $hold > time() ) {
				if ( abh_movie_list_held_reorder() && function_exists( 'abh_user_can_compose_writeup' ) && abh_user_can_compose_writeup() ) {
					echo '<span class="abh-schedule-handle dashicons dashicons-menu" title="Drag to reorder" role="button" aria-label="Drag to reorder"></span> ';
				}
				echo '<strong style="color:#b32d2e">Scheduled</strong><br>';
				echo '<span class="description abh-schedule-when">' . esc_html( wp_date( 'D, M j, g:i a', $hold ) ) . '</span>';
				return;
			}
			echo 'Published';
			return;
		}
		if ( $column === 'abh_photos' ) {
			$n = abh_movie_admin_photo_count( $post_id );
			if ( $n < 1 ) {
				echo '<span style="color:#646970">None</span>';
				return;
			}
			echo esc_html( (string) $n );
			return;
		}
		if ( $column === 'abh_media' ) {
			$n = abh_movie_admin_disc_count( $post_id );
			if ( $n < 1 ) {
				echo '<span style="color:#646970">None</span>';
				return;
			}
			echo esc_html( (string) $n );
			return;
		}
		if ( $column === 'abh_landings' ) {
			$land   = abh_movie_admin_landings( $post_id );
			$n      = (int) $land['total'];
			$unique = isset( $land['unique'] ) ? (int) $land['unique'] : 0;
			if ( $n < 1 ) {
				echo '<span style="color:#646970">—</span>';
				return;
			}
			// Landings / people. The total leads, the second figure is how many
			// people it took, and the outlet split rides in the tooltip so a
			// list row stays one line.
			$parts = array();
			$by    = (array) $land['channels'];
			if ( count( $by ) > 1 ) {
				foreach ( $by as $channel => $hits ) {
					$parts[] = ( (string) $channel === '' ? 'unknown' : (string) $channel ) . ' ' . number_format_i18n( (int) $hits );
				}
			}
			$parts[] = (int) $land['days'] . ' days';
			if ( $unique > 0 ) {
				$parts[] = number_format_i18n( $unique ) . ' unique of ' . number_format_i18n( $n );
			} elseif ( function_exists( 'abh_landing_visitors_since' ) && abh_landing_visitors_since() !== '' ) {
				// Counted before the visitor table existed: a total with no
				// people. Say so, so the dash reads as "not recorded" rather
				// than as nobody.
				$parts[] = 'uniques counted from ' . abh_landing_visitors_since();
			}
			echo '<strong title="' . esc_attr( implode( ' · ', $parts ) ) . '">';
			echo esc_html( number_format_i18n( $n ) ) . '/';
			if ( $unique > 0 ) {
				echo esc_html( number_format_i18n( $unique ) );
			} else {
				echo '<span style="color:#646970">—</span>';
			}
			echo '</strong>';
			return;
		}
		if ( $column !== 'abh_facebook' ) {
			return;
		}
		if ( ! abh_movie_has_writeup( $post_id ) ) {
			echo '<span style="color:#646970">—</span>';
			return;
		}
		$fb_id  = (string) get_post_meta( $post_id, 'abh_fb_post_id', true );
		$fb_url = (string) get_post_meta( $post_id, 'abh_fb_post_url', true );
		if ( $fb_id !== '' ) {
			if ( $fb_url !== '' ) {
				echo '<a href="' . esc_url( $fb_url ) . '" target="_blank" rel="noopener">Posted</a>';
			} else {
				echo 'Posted';
			}
			return;
		}
		if ( abh_writeup_is_held( $post_id ) && get_post_meta( $post_id, 'abh_fb_push_when_live', true ) === '1' ) {
			echo 'When live';
			return;
		}
		if ( function_exists( 'abh_writeup_pending_ts' ) && abh_writeup_pending_ts( $post_id ) > time() ) {
			if ( (string) get_post_meta( $post_id, 'abh_writeup_draft_fb', true ) !== '0' ) {
				echo 'When live';
				return;
			}
		}
		echo '<span style="color:#646970">Not posted</span>';
	},
	10,
	2
);

add_filter(
	'manage_edit-movie_sortable_columns',
	function ( $cols ) {
		$cols['abh_writeup']              = 'abh_writeup';
		$cols['abh_photos']               = 'abh_photos';
		$cols['abh_facebook']             = 'abh_facebook';
		if ( abh_movie_list_shows_landings() ) {
			$cols['abh_landings']       = 'abh_landings';
		}
		$cols['abh_media']                = 'abh_media';
		$cols['taxonomy-movie_category']  = 'movie_category';
		$cols['abh_author']               = 'author';
		return $cols;
	}
);

add_filter(
	'posts_clauses',
	function ( $clauses, $query ) {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return $clauses;
		}
		if ( $query->get( 'post_type' ) !== 'movie' ) {
			return $clauses;
		}
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = strtoupper( (string) $query->get( 'order' ) ) === 'DESC' ? 'DESC' : 'ASC';
		if ( ! in_array( $orderby, array( 'abh_writeup', 'abh_photos', 'abh_facebook', 'abh_media', 'abh_landings', 'movie_category' ), true ) ) {
			return $clauses;
		}
		global $wpdb;
		$p = $wpdb->posts;
		$m = $wpdb->postmeta;
		if ( $orderby === 'abh_photos' ) {
			$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_fb_image_ids' GROUP BY post_id ) abh_photos_n ON abh_photos_n.post_id = {$p}.ID";
			$n = "IF(IFNULL(abh_photos_n.v,'') REGEXP '^a:[0-9]+:', CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(abh_photos_n.v, ':', 2), ':', -1) AS UNSIGNED), 0)";
			$clauses['orderby'] = "{$n} {$order}, {$p}.post_title ASC";
			return $clauses;
		}
		if ( $orderby === 'abh_media' ) {
			$clauses['join'] .= " LEFT JOIN ( SELECT post_parent AS movie_id, COUNT(*) AS n FROM {$p} WHERE post_type = 'abh_disc' AND post_status = 'publish' GROUP BY post_parent ) abh_media_n ON abh_media_n.movie_id = {$p}.ID";
			$clauses['orderby'] = "IFNULL(abh_media_n.n, 0) {$order}, {$p}.post_title ASC";
			return $clauses;
		}
		if ( $orderby === 'movie_category' ) {
			$tax = function_exists( 'abh_movie_category_taxonomy' ) ? abh_movie_category_taxonomy() : 'movie_category';
			$clauses['join'] .= $wpdb->prepare(
				" LEFT JOIN ( SELECT tr.object_id, MIN(t.name) AS cat_name FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id GROUP BY tr.object_id ) abh_cat ON abh_cat.object_id = {$p}.ID",
				$tax
			);
			$nulls = $order === 'ASC' ? 'IS NULL, abh_cat.cat_name ASC' : 'IS NOT NULL, abh_cat.cat_name DESC';
			$clauses['orderby'] = "abh_cat.cat_name {$nulls}, {$p}.post_title ASC";
			return $clauses;
		}
		if ( $orderby === 'abh_landings' ) {
			if ( ! function_exists( 'abh_landings_table' ) ) {
				return $clauses;
			}
			$table = abh_landings_table();
			$since = esc_sql( wp_date( 'Y-m-d', time() - ( ( abh_movie_admin_landing_days() - 1 ) * DAY_IN_SECONDS ) ) );
			$clauses['join'] .= " LEFT JOIN ( SELECT movie_id, SUM(hits) AS n FROM {$table} WHERE day >= '{$since}' GROUP BY movie_id ) abh_land ON abh_land.movie_id = {$p}.ID";
			$clauses['orderby'] = "IFNULL(abh_land.n, 0) {$order}, {$p}.post_title ASC";
			return $clauses;
		}
		$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_editorial' GROUP BY post_id ) abh_ed ON abh_ed.post_id = {$p}.ID";
		$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_writeup_draft' GROUP BY post_id ) abh_draft ON abh_draft.post_id = {$p}.ID";
		$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_writeup_hold_until' GROUP BY post_id ) abh_hold ON abh_hold.post_id = {$p}.ID";
		if ( $orderby === 'abh_writeup' ) {
			$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_writeup_pending_at' GROUP BY post_id ) abh_pend ON abh_pend.post_id = {$p}.ID";
			$cutoff = esc_sql( wp_date( 'Y-m-d\TH:i' ) );
			$now    = time();
			$status = "CASE WHEN TRIM(IFNULL(abh_ed.v,'')) = '' THEN 0 WHEN abh_draft.v = '1' AND abh_pend.v > '{$cutoff}' THEN 2 WHEN abh_draft.v = '1' THEN 1 WHEN abh_hold.v+0 > {$now} THEN 3 ELSE 4 END";
			$when   = "CASE WHEN abh_draft.v = '1' AND IFNULL(abh_pend.v,'') > '{$cutoff}' THEN abh_pend.v WHEN abh_hold.v+0 > {$now} THEN FROM_UNIXTIME(abh_hold.v) ELSE {$p}.post_date END";
			$clauses['orderby'] = "{$status} {$order}, {$when} {$order}, {$p}.post_title ASC";
			return $clauses;
		}
		$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_fb_post_id' GROUP BY post_id ) abh_fb ON abh_fb.post_id = {$p}.ID";
		$clauses['join'] .= " LEFT JOIN ( SELECT post_id, MAX(meta_value) AS v FROM {$m} WHERE meta_key = 'abh_fb_push_when_live' GROUP BY post_id ) abh_fb_live ON abh_fb_live.post_id = {$p}.ID";
		$now = time();
		$clauses['orderby'] = "CASE WHEN TRIM(IFNULL(abh_ed.v,'')) = '' THEN 0 WHEN TRIM(IFNULL(abh_fb.v,'')) <> '' THEN 3 WHEN abh_hold.v+0 > {$now} AND abh_fb_live.v = '1' THEN 2 ELSE 1 END {$order}, {$p}.post_title ASC";
		return $clauses;
	},
	20,
	2
);

/**
 * Movies list: move writeups back to Draft without taking the pages down.
 *
 * A movie page lists the pressings and the search entry, so the bulk action
 * only moves the writeup. It is the same move the Status column makes in Bulk
 * edit when Writeup draft is the choice — one click instead of two.
 */
add_filter(
	'bulk_actions-edit-movie',
	function ( $actions ) {
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return $actions;
		}
		// The Trash list restores and deletes; a draft is not one of its moves.
		if ( isset( $actions['untrash'] ) ) {
			return $actions;
		}
		$actions['abh_writeup_draft'] = 'Move writeup to Draft';
		return $actions;
	}
);

add_filter(
	'handle_bulk_actions-edit-movie',
	function ( $sendback, $doaction, $post_ids ) {
		if ( $doaction !== 'abh_writeup_draft' ) {
			return $sendback;
		}
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return $sendback;
		}
		$moved = 0;
		$kept  = 0;
		foreach ( (array) $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) || abh_writeup_is_draft( $post_id ) ) {
				$kept++;
				continue;
			}
			if ( abh_writeup_move_to_draft( $post_id ) ) {
				$moved++;
			} else {
				$kept++;
			}
		}
		return add_query_arg(
			array(
				'abh_drafted'    => $moved,
				'abh_draft_kept' => $kept,
			),
			$sendback
		);
	},
	10,
	3
);

add_filter(
	'views_edit-movie',
	function ( $views ) {
		$counts  = abh_movie_admin_status_counts();
		$cur     = abh_movie_admin_list_filter();
		$base    = admin_url( 'edit.php?post_type=movie' );
		$draft_n = function_exists( 'abh_movie_admin_draft_count' ) ? abh_movie_admin_draft_count() : 0;
		$label   = 'Draft <span class="count">(%s)</span>';
		$draft_on   = isset( $_GET['post_status'] ) && sanitize_key( wp_unslash( $_GET['post_status'] ) ) === 'draft';
		$draft_html = sprintf(
			'<a href="%s"%s>%s</a>',
			esc_url( add_query_arg( 'post_status', 'draft', $base ) ),
			$draft_on ? ' class="current" aria-current="page"' : '',
			sprintf( $label, number_format_i18n( $draft_n ) )
		);
		$items = array(
			'catalog'   => 'Catalog',
			'pending'   => 'Needs Approval',
			'scheduled' => 'Scheduled',
			'on_site'   => 'Published',
			'facebook'  => 'Facebook',
			'has_media' => 'Has Media',
			'no_media'  => 'No Media',
		);
		$extra = array();
		foreach ( $items as $key => $name ) {
			$url  = add_query_arg( 'abh_list', $key, $base );
			$n    = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
			$extra[ 'abh_' . $key ] = '<a href="' . esc_url( $url ) . '"' . ( $cur === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $name ) . ' <span class="count">(' . number_format_i18n( $n ) . ')</span></a>';
		}
		$order = array( 'all', 'abh_catalog', 'draft', 'abh_pending', 'abh_scheduled', 'abh_on_site', 'abh_facebook', 'abh_has_media', 'abh_no_media', 'trash' );
		$next  = array();
		foreach ( $order as $key ) {
			if ( $key === 'draft' ) {
				$next['draft'] = $draft_html;
				continue;
			}
			if ( isset( $extra[ $key ] ) ) {
				$next[ $key ] = $extra[ $key ];
				continue;
			}
			if ( isset( $views[ $key ] ) ) {
				$next[ $key ] = $views[ $key ];
			}
		}
		return $next;
	}
);

add_filter(
	'posts_where',
	function ( $where, $query ) {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return $where;
		}
		if ( $query->get( 'post_type' ) !== 'movie' ) {
			return $where;
		}
		$status = $query->get( 'post_status' );
		if ( is_array( $status ) ) {
			$status = count( $status ) === 1 ? reset( $status ) : '';
		}
		if ( $status !== 'draft' ) {
			return $where;
		}
		global $wpdb;
		$clause = "({$wpdb->posts}.post_status = 'draft')";
		if ( strpos( $where, $clause ) === false ) {
			return $where;
		}
		$cutoff     = esc_sql( wp_date( 'Y-m-d\TH:i' ) );
		$not_pending = "NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} abh_list_pend WHERE abh_list_pend.post_id = {$wpdb->posts}.ID AND abh_list_pend.meta_key = 'abh_writeup_pending_at' AND abh_list_pend.meta_value > '{$cutoff}' )";
		$combined   = "( ( {$wpdb->posts}.post_status = 'draft' OR ( {$wpdb->posts}.post_status = 'publish' AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} abh_list_draft WHERE abh_list_draft.post_id = {$wpdb->posts}.ID AND abh_list_draft.meta_key = 'abh_writeup_draft' AND abh_list_draft.meta_value = '1' ) ) ) AND {$not_pending} )";
		return preg_replace( '/' . preg_quote( $clause, '/' ) . '/', $combined, $where, 1 );
	},
	10,
	2
);

add_filter(
	'posts_where',
	function ( $where, $query ) {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return $where;
		}
		if ( $query->get( 'post_type' ) !== 'movie' ) {
			return $where;
		}
		$filter = abh_movie_admin_list_filter();
		if ( ! in_array( $filter, array( 'has_media', 'no_media' ), true ) ) {
			return $where;
		}
		global $wpdb;
		$exists = "EXISTS (SELECT 1 FROM {$wpdb->posts} abh_d WHERE abh_d.post_type = 'abh_disc' AND abh_d.post_status = 'publish' AND abh_d.post_parent = {$wpdb->posts}.ID)";
		$where .= $filter === 'has_media' ? " AND {$exists}" : " AND NOT {$exists}";
		return $where;
	},
	11,
	2
);

add_action(
	'pre_get_posts',
	function ( $query ) {
		if ( ! is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->get( 'post_type' ) !== 'movie' ) {
			return;
		}
		$sort = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		if ( in_array( $sort, array( 'abh_writeup', 'abh_photos', 'abh_facebook', 'abh_media', 'movie_category' ), true ) ) {
			$query->set( 'orderby', 'none' );
		}
		$filter = abh_movie_admin_list_filter();
		if ( $filter === '' ) {
			return;
		}
		$now = time();
		if ( $filter === 'catalog' ) {
			$query->set(
				'meta_query',
				array(
					'relation' => 'OR',
					array(
						'key'     => 'abh_editorial',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'abh_editorial',
						'value'   => '',
						'compare' => '=',
					),
				)
			);
			return;
		}
		if ( $filter === 'facebook' ) {
			$query->set(
				'meta_query',
				array(
					array(
						'key'     => 'abh_fb_post_id',
						'value'   => '',
						'compare' => '!=',
					),
				)
			);
			return;
		}
		if ( $filter === 'pending' ) {
			$cutoff = wp_date( 'Y-m-d\TH:i' );
			$query->set(
				'meta_query',
				array(
					'relation' => 'AND',
					'abh_pending_clause' => array(
						'key'     => 'abh_writeup_pending_at',
						'value'   => $cutoff,
						'compare' => '>',
						'type'    => 'CHAR',
					),
					array(
						'key'   => 'abh_writeup_draft',
						'value' => '1',
					),
				)
			);
			if ( $sort === '' ) {
				$query->set( 'orderby', array( 'abh_pending_clause' => 'ASC' ) );
			}
			return;
		}
		if ( $filter === 'scheduled' ) {
			$query->set(
				'meta_query',
				array(
					'relation' => 'AND',
					array(
						'key'     => 'abh_editorial',
						'value'   => '',
						'compare' => '!=',
					),
					'abh_hold_clause' => array(
						'key'     => 'abh_writeup_hold_until',
						'value'   => $now,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'abh_writeup_draft',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'abh_writeup_draft',
							'value'   => '1',
							'compare' => '!=',
						),
					),
				)
			);
			if ( ! isset( $_GET['orderby'] ) || sanitize_key( wp_unslash( $_GET['orderby'] ) ) === '' ) {
				$query->set( 'orderby', array( 'abh_hold_clause' => 'ASC' ) );
			}
			return;
		}
		if ( $filter === 'on_site' ) {
			$query->set(
				'meta_query',
				array(
					'relation' => 'AND',
					array(
						'key'     => 'abh_editorial',
						'value'   => '',
						'compare' => '!=',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'abh_writeup_hold_until',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'abh_writeup_hold_until',
							'value'   => $now,
							'compare' => '<=',
							'type'    => 'NUMERIC',
						),
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => 'abh_writeup_draft',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => 'abh_writeup_draft',
							'value'   => '1',
							'compare' => '!=',
						),
					),
				)
			);
		}
	}
);

add_filter(
	'post_class',
	function ( $classes, $class, $post_id ) {
		if ( ! is_admin() || get_post_type( $post_id ) !== 'movie' ) {
			return $classes;
		}
		if ( function_exists( 'abh_movie_list_schedule_kind' ) && abh_movie_list_schedule_kind() === 'pending' && function_exists( 'abh_writeup_pending_ts' ) && abh_writeup_pending_ts( $post_id ) > time() ) {
			$classes[] = 'abh-schedule-row';
			$classes[] = 'abh-pending-schedule';
		}
		if ( function_exists( 'abh_movie_list_held_reorder' ) && abh_movie_list_held_reorder() && abh_writeup_is_held( $post_id ) ) {
			$classes[] = 'abh-schedule-row';
			$classes[] = 'abh-held-schedule';
		}
		return $classes;
	},
	10,
	3
);

add_action(
	'wp_ajax_abh_reorder_pending_schedule',
	function () {
		check_ajax_referer( 'abh_reorder_pending_schedule' );
		$ids    = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$kind   = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'pending';
		$result = $kind === 'held' ? abh_reorder_held_schedule( $ids ) : abh_reorder_pending_schedule( $ids );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'rows' => $result ) );
	}
);

add_action(
	'wp_ajax_abh_writeup_queue_labels',
	function () {
		check_ajax_referer( 'abh_writeup_queue_labels' );
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			wp_send_json_error( array( 'message' => 'Forbidden.' ) );
		}
		$ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['ids'] ) ) : array();
		wp_send_json_success( array( 'rows' => abh_writeup_queue_row_labels( $ids ) ) );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( $hook !== 'edit.php' || ! abh_movie_list_schedule_reorder() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->post_type !== 'movie' ) {
			return;
		}
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_add_inline_script( 'jquery-ui-sortable', abh_admin_jquery_ui_touch_punch(), 'after' );
	}
);

add_action(
	'admin_notices',
	function () {
		if ( ! abh_movie_list_schedule_reorder() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'edit' || $screen->post_type !== 'movie' ) {
			return;
		}
		$first  = function_exists( 'abh_writeup_default_clock_label' ) ? abh_writeup_default_clock_label() : '9:00 am';
		$second = function_exists( 'abh_writeup_default_clock_second' ) ? abh_writeup_default_clock_second() : '';
		$held   = function_exists( 'abh_movie_list_held_reorder' ) && abh_movie_list_held_reorder();
		$noun   = $held ? 'scheduled writeup' : 'pending draft';
		if ( $second === '' ) {
			$drag_help = 'Drag a ' . $noun . ' by the handle to move it — on a phone, press and drag the ☰ next to the title. Each film stays at ' . $first . ', one a day.';
		} else {
			$second_label = function_exists( 'abh_writeup_default_clock_second_label' ) ? abh_writeup_default_clock_second_label() : '3:00 pm';
			$drag_help    = 'Drag a ' . $noun . ' by the handle to move it — on a phone, press and drag the ☰ next to the title. Rows alternate ' . $first . ' and ' . $second_label . ', two films to a day.';
		}
		$extra = $held
			? ' This changes the go-live time. Move writeup to Draft in the bulk menu or the Status column in Bulk edit takes a writeup off the schedule and keeps the film page up.'
			: ' Schedule on site is still the approval.';
		echo '<div class="notice notice-info"><p>' . esc_html( $drag_help . $extra ) . '</p></div>';
	}
);

/**
 * What the Movies list bulk move to Draft did, counted.
 */
add_action(
	'admin_notices',
	function () {
		if ( ! isset( $_GET['abh_drafted'] ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'edit' || $screen->post_type !== 'movie' ) {
			return;
		}
		$moved = (int) $_GET['abh_drafted'];
		$kept  = isset( $_GET['abh_draft_kept'] ) ? (int) $_GET['abh_draft_kept'] : 0;
		$msg   = $moved > 0
			? 'Moved ' . ( 1 === $moved ? '1 writeup' : number_format_i18n( $moved ) . ' writeups' ) . ' to Draft. The movie pages stay up.'
			: 'No writeups moved.';
		if ( $kept > 0 ) {
			$msg .= ' ' . ( 1 === $kept ? '1 was' : number_format_i18n( $kept ) . ' were' ) . ' already a draft.';
		}
		$class = $moved > 0 ? 'notice notice-success is-dismissible' : 'notice notice-warning is-dismissible';
		echo '<div class="' . esc_attr( $class ) . '"><p>' . esc_html( $msg ) . '</p></div>';
	}
);

add_action(
	'admin_footer-edit.php',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->base !== 'edit' || $screen->post_type !== 'movie' || ! abh_movie_list_schedule_reorder() ) {
			return;
		}
		if ( ! function_exists( 'abh_user_can_compose_writeup' ) || ! abh_user_can_compose_writeup() ) {
			return;
		}
		$nonce = wp_create_nonce( 'abh_reorder_pending_schedule' );
		$kind  = function_exists( 'abh_movie_list_held_reorder' ) && abh_movie_list_held_reorder() ? 'held' : 'pending';
		echo '<style>
.abh-schedule-handle{cursor:grab;color:#787c82;vertical-align:middle;margin-right:4px;touch-action:none;-webkit-user-select:none;user-select:none;-webkit-touch-callout:none}
.abh-schedule-handle:active{cursor:grabbing}
.column-title .abh-schedule-handle,.column-primary .abh-schedule-handle{display:none}
#the-list tr.abh-schedule-row.is-dragging{opacity:.55}
#the-list tr.abh-schedule-row.ui-sortable-helper{display:table;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.12)}
#the-list tr.abh-schedule-placeholder{height:46px;background:#f6f7f7}
@media screen and (max-width:782px){
.column-title .abh-schedule-handle,.column-primary .abh-schedule-handle{display:inline-flex;align-items:center;justify-content:center;width:44px;height:44px;margin:0 8px 0 0;font-size:24px}
.column-abh_writeup .abh-schedule-handle{display:none!important}
#the-list tr.abh-schedule-row td.column-abh_writeup{display:block!important}
#the-list tr.abh-schedule-row.ui-sortable-helper{display:block;width:100%}
}
</style>';
		echo '<script>jQuery(function($){var list=$("#the-list");if(!list.length||!list.find("tr.abh-schedule-row").length)return;function saveOrder(ids){$.post(ajaxurl,{action:"abh_reorder_pending_schedule",_ajax_nonce:"' . esc_js( $nonce ) . '",kind:"' . esc_js( $kind ) . '",ids:ids}).done(function(res){if(!res||!res.success||!res.data||!res.data.rows){window.location.reload();return;}if(window.abhPaintWriteupQueue){window.abhPaintWriteupQueue(res.data.rows,false);return;}$.each(res.data.rows,function(id,row){var tr=$("#post-"+id);tr.find(".abh-schedule-when").text(row.when);});}).fail(function(){window.location.reload();});}list.sortable({items:"tr.abh-schedule-row",handle:".abh-schedule-handle",axis:"y",distance:8,cancel:"input,textarea,button,select,option,.row-actions",placeholder:"abh-schedule-placeholder",forcePlaceholderSize:true,scroll:true,scrollSensitivity:60,helper:function(e,tr){var originals=tr.children();var helper=tr.clone();helper.css({width:tr.outerWidth(),display:tr.css("display")});helper.children().each(function(i){$(this).width(originals.eq(i).outerWidth());});return helper;},update:function(){saveOrder(list.find("tr.abh-schedule-row").map(function(){return String(this.id||"").replace("post-","");}).get());}});if(typeof window.abhBindRowTouch==="function"){window.abhBindRowTouch(list[0],saveOrder);}});</script>';
	}
);
