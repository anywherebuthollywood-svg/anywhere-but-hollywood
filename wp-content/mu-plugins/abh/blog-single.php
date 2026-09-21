<?php
/**
 * Single blog post layout.
 *
 * Customizer CSS caps these posts at 42rem and centers them. Floated images
 * are then almost as wide as the column, so the paragraph beside them wraps
 * to a few words per line. Use the full content width, and keep left/right
 * images small enough that the text stays readable.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_head',
	function () {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		echo '<style id="abh-blog-single">
body.single-post #primary.content-area{
	width:100%!important;
	max-width:100%!important;
	flex:0 0 100%!important;
	margin-left:0!important;
	margin-right:0!important;
}
body.single-post .entry-header,
body.single-post .entry-content,
body.single-post .entry-footer,
body.single-post .comments-area,
body.single-post .about-the-author,
body.single-post .related-posts{
	max-width:none!important;
	margin-left:0!important;
	margin-right:0!important;
}
body.single-post .entry-content img{
	width:auto!important;
	height:auto!important;
	max-width:100%;
	max-height:560px;
}
body.single-post .entry-content img.alignleft,
body.single-post .entry-content img.alignright{
	max-width:min(420px,42%)!important;
	max-height:560px;
}
body.single-post .entry-content a:has(> img),
body.single-post .post-thumbnail img{
	cursor:zoom-in;
}
.abh-lightbox{
	position:fixed;inset:0;z-index:100001;display:flex;align-items:center;justify-content:center;
	padding:48px 56px;background:rgba(15,24,31,.88);
}
.abh-lightbox[hidden]{display:none!important}
.abh-lightbox-img{max-width:min(1100px,100%);max-height:calc(100vh - 80px);width:auto;height:auto;object-fit:contain;border-radius:8px}
.abh-lightbox-close,.abh-lightbox-prev,.abh-lightbox-next{
	position:absolute;border:0!important;background:transparent!important;box-shadow:none!important;
	color:#fff!important;cursor:pointer;line-height:1;
}
.abh-lightbox-close{top:12px;right:16px;width:44px;height:44px;font-size:32px}
.abh-lightbox-prev,.abh-lightbox-next{top:50%;transform:translateY(-50%);width:48px;height:48px;font-size:42px}
.abh-lightbox-prev{left:8px}
.abh-lightbox-next{right:8px}
body.single-post .related-posts.blog main{
	display:flex;
	flex-wrap:wrap;
	justify-content:flex-start;
	column-gap:2%;
}
body.single-post .related-posts.blog main article{
	flex:0 0 calc((100% - 4%) / 3)!important;
	max-width:calc((100% - 4%) / 3)!important;
	width:auto!important;
	float:none;
}
body.single-post .related-posts.blog main article > a{
	display:block;
	overflow:hidden;
}
body.single-post .related-posts.blog main article > a img{
	width:100%!important;
	max-width:100%!important;
	height:210px!important;
	object-fit:cover;
	object-position:center center;
	display:block;
	margin:0;
}
@media screen and (max-width:900px){
	body.single-post .related-posts.blog main article{
		flex:0 0 calc((100% - 2%) / 2)!important;
		max-width:calc((100% - 2%) / 2)!important;
	}
}
@media screen and (max-width:700px){
	body.single-post .related-posts.blog main{column-gap:0}
	body.single-post .related-posts.blog main article{
		flex:0 0 100%!important;
		max-width:100%!important;
	}
}
</style>';
	},
	120
);

add_action(
	'wp_footer',
	function () {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		?>
<div id="abh-image-lightbox" class="abh-lightbox" hidden>
	<button type="button" class="abh-lightbox-close" aria-label="Close">&times;</button>
	<button type="button" class="abh-lightbox-prev" aria-label="Previous">&#8249;</button>
	<img class="abh-lightbox-img" alt="" />
	<button type="button" class="abh-lightbox-next" aria-label="Next">&#8250;</button>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
	var content = document.querySelector(".single-post .entry-content");
	var feature = document.querySelector(".single-post .post-thumbnail img");
	var box = document.getElementById("abh-image-lightbox");
	if (!box) return;
	var imgs = [];
	if (feature) imgs.push(feature);
	if (content) {
		Array.prototype.forEach.call(content.querySelectorAll("img"), function (img) {
			if (!img.closest(".abh-lightbox")) imgs.push(img);
		});
	}
	if (!imgs.length) return;
	var prev = box.querySelector(".abh-lightbox-prev");
	var next = box.querySelector(".abh-lightbox-next");
	var view = box.querySelector(".abh-lightbox-img");
	var index = 0;
	if (imgs.length < 2) {
		prev.hidden = true;
		next.hidden = true;
	}
	function fullUrl(img) {
		var link = img.closest("a");
		if (link && link.href && /\.(jpe?g|png|gif|webp|avif)(\?|$)/i.test(link.href)) {
			return link.href;
		}
		var best = img.currentSrc || img.src;
		var srcset = img.getAttribute("srcset") || "";
		var widest = 0;
		srcset.split(",").forEach(function (part) {
			var bits = part.trim().split(/\s+/);
			if (!bits[0]) return;
			var w = parseInt(bits[1], 10) || 0;
			if (w >= widest) {
				widest = w;
				best = bits[0];
			}
		});
		return best;
	}
	function openAt(i) {
		index = (i + imgs.length) % imgs.length;
		view.src = fullUrl(imgs[index]);
		view.alt = imgs[index].alt || "";
		box.hidden = false;
		document.body.style.overflow = "hidden";
	}
	function close() {
		box.hidden = true;
		view.src = "";
		document.body.style.overflow = "";
	}
	document.addEventListener("click", function (e) {
		var img = e.target.closest("img");
		if (!img || imgs.indexOf(img) === -1) return;
		var link = img.closest("a");
		if (link && link.href && !/\.(jpe?g|png|gif|webp|avif)(\?|$)/i.test(link.href)) return;
		e.preventDefault();
		openAt(imgs.indexOf(img));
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
