<?php
/**
 * ABH Shelf — VHS-style Next Up.
 *
 * Shortcode: [abh_shelf]
 * Next Up as standing cardboard sleeves on a wooden board. 3D lives on a
 * stage that does not scroll, because overflow on the perspective parent
 * flattens the spines into nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_shelf_collect_items() {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_query' ) ) {
		return array();
	}
	$result = abh_library_query(
		array(
			'user_id'  => get_current_user_id(),
			'watched'  => 'saved',
			'sort'     => 'queue',
			'per_page' => 6,
			'page'     => 1,
		)
	);
	$items = array();
	if ( ! empty( $result['items'] ) ) {
		foreach ( $result['items'] as $row ) {
			$payload = function_exists( 'abh_library_item_payload' ) ? abh_library_item_payload( $row ) : null;
			if ( $payload ) {
				$items[] = $payload;
			}
		}
	}
	return $items;
}

function abh_shelf_next_href() {
	return function_exists( 'abh_library_listing_url' )
		? abh_library_listing_url( 'saved' )
		: add_query_arg( 'list', 'saved', home_url( '/library/' ) );
}

function abh_shelf_assets() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;

	$css = <<<'CSS'
<style id="abh-shelf-css">
.abh-shelf{
	--abh-shelf-gold:#F4C15A;
	--abh-shelf-wood:#4a2c16;
	--abh-shelf-wood-hi:#6b4224;
	--abh-shelf-wood-mid:#3a2112;
	--abh-shelf-wood-lo:#160c06;
	--abh-kraft:#c4a57a;
	--abh-kraft-hi:#d8c09a;
	--abh-kraft-lo:#8a6a42;
	--abh-vhs-w:128px;
	--abh-vhs-h:192px;
	--abh-vhs-d:26px;
	--abh-vhs-r:3px;
	--abh-spine:#141414;
	--abh-spine-ink:#f4efe2;
	width:100%;
	max-width:960px;
	margin:8px auto 36px;
	padding:0 16px;
	box-sizing:border-box;
}
.abh-shelf-label{
	margin:0 0 4px;
	color:var(--abh-shelf-gold);
	font-size:.78rem;
	font-weight:800;
	letter-spacing:.16em;
	text-transform:uppercase;
	text-align:center;
}
.abh-shelf-stage{
	perspective:1400px;
	perspective-origin:62% 72%;
	overflow:visible;
}
.abh-shelf-row{
	display:flex;
	align-items:flex-end;
	justify-content:center;
	gap:-20px;
	margin:0;
	padding:36px 40px 0 56px;
	transform-style:preserve-3d;
}
.abh-shelf-box{
	position:relative;
	flex:0 0 var(--abh-vhs-w);
	width:var(--abh-vhs-w);
	height:var(--abh-vhs-h);
	transform-style:preserve-3d;
	transform:rotateX(2deg) rotateY(28deg) translateY(1px);
	transform-origin:50% 100%;
	transition:transform .35s cubic-bezier(.2,.8,.2,1);
	cursor:pointer;
	text-decoration:none;
	color:inherit;
	z-index:1;
	-webkit-user-drag:none;
	user-select:none;
}
.abh-shelf.is-sortable .abh-shelf-box{cursor:grab;}
.abh-shelf.is-sortable .abh-shelf-box.is-dragging{opacity:.55;cursor:grabbing;z-index:30;}
.abh-shelf.is-sortable.is-sorting{cursor:grabbing;}
.abh-shelf.is-sortable .abh-shelf-box img{-webkit-user-drag:none;user-select:none;}
.abh-shelf-box:nth-child(1){--abh-vhs-r:2px;}
.abh-shelf-box:nth-child(2){z-index:2;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(27deg) translateY(1px);}
.abh-shelf-box:nth-child(3){z-index:3;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(26deg) translateY(1px);}
.abh-shelf-box:nth-child(4){z-index:4;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(26deg) translateY(1px);}
.abh-shelf-box:nth-child(5){z-index:5;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(25deg) translateY(1px);}
.abh-shelf-box:nth-child(6){z-index:6;--abh-vhs-r:2px;transform:rotateX(2deg) rotateY(24deg) translateY(1px);}
.abh-shelf-box:hover,
.abh-shelf-box:focus,
.abh-shelf-box.is-shelf-peek{
	transform:rotateX(3deg) rotateY(12deg) translateY(-6px) translateZ(28px);
	z-index:20;
	outline:none;
}
.abh-shelf-case{
	position:absolute;
	inset:0;
	transform-style:preserve-3d;
}
.abh-shelf-face{
	position:absolute;
	overflow:hidden;
	background:#1a120c;
	border-radius:0;
	backface-visibility:hidden;
	-webkit-backface-visibility:hidden;
}
.abh-shelf-wrap{
	position:absolute;
	inset:0;
	pointer-events:none;
}
.abh-shelf-wrap img{
	display:block;
	width:100%;
	height:100%;
	object-fit:cover;
}
.abh-shelf-cover{
	inset:0;
	isolation:isolate;
	background:#0a0a0a;
	transform:translateZ(calc(var(--abh-vhs-d) / 2));
	border-radius:0 var(--abh-vhs-r) var(--abh-vhs-r) 0;
	box-shadow:
		6px 10px 14px rgba(0,0,0,.32),
		1px 1px 0 rgba(0,0,0,.18);
}
.abh-shelf-cover img,
.abh-shelf-noposter{
	position:absolute;
	inset:0;
	width:100%;
	height:100%;
	display:block;
	object-fit:cover;
	object-position:center;
}
.abh-shelf-cover::before{
	content:"";
	position:absolute;
	inset:0;
	z-index:2;
	pointer-events:none;
	background:
		linear-gradient(105deg,rgba(255,255,255,.11) 0%,rgba(255,255,255,.03) 18%,transparent 36%),
		linear-gradient(90deg,rgba(0,0,0,.28) 0%,rgba(0,0,0,.08) 10%,transparent 22%),
		linear-gradient(180deg,rgba(255,255,255,.05) 0%,transparent 12%,transparent 88%,rgba(0,0,0,.16) 100%);
}
.abh-shelf-cover::after{
	content:"";
	position:absolute;
	inset:0;
	z-index:3;
	pointer-events:none;
	opacity:.1;
	background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.9' numOctaves='3' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 .65  0 0 0 0 .62  0 0 0 0 .58  0 0 0 .4 0'/%3E%3C/filter%3E%3Crect width='120' height='120' filter='url(%23n)'/%3E%3C/svg%3E");
}
.abh-shelf-wear{
	position:absolute;
	inset:0;
	z-index:4;
	pointer-events:none;
	border-radius:inherit;
	background:
		radial-gradient(ellipse 28% 18% at 6% 4%,rgba(255,255,255,.08),transparent 70%),
		radial-gradient(ellipse 36% 16% at 50% 100%,rgba(0,0,0,.12),transparent 75%);
	opacity:.55;
}
.abh-shelf-box:nth-child(2) .abh-shelf-wear,
.abh-shelf-box:nth-child(3) .abh-shelf-wear,
.abh-shelf-box:nth-child(4) .abh-shelf-wear,
.abh-shelf-box:nth-child(5) .abh-shelf-wear,
.abh-shelf-box:nth-child(6) .abh-shelf-wear{opacity:.4;}
.abh-shelf.is-header .abh-shelf-wear{opacity:.35;}
.abh-shelf-spine{
	top:0;
	left:50%;
	width:var(--abh-vhs-d);
	height:100%;
	margin-left:calc(var(--abh-vhs-d) / -2);
	transform:rotateY(-90deg) translateZ(calc(var(--abh-vhs-w) / 2));
	transform-style:flat;
	overflow:hidden;
	border-radius:var(--abh-vhs-r) 0 0 var(--abh-vhs-r);
	background:
		linear-gradient(90deg,rgba(0,0,0,.42) 0%,rgba(0,0,0,.1) 35%,rgba(255,255,255,.06) 100%),
		var(--abh-spine);
}
.abh-shelf-spine-label{
	position:absolute;
	inset:16px 5px;
	z-index:1;
	overflow:hidden;
	transform-style:flat;
	pointer-events:none;
}
.abh-shelf-spine-label-text{
	position:absolute;
	top:50%;
	left:50%;
	white-space:nowrap;
	transform:translate(-50%,-50%) rotate(90deg);
	font-size:8px;
	font-weight:800;
	letter-spacing:.07em;
	text-transform:uppercase;
	color:var(--abh-spine-ink);
	line-height:1;
	text-shadow:0 1px 1px rgba(0,0,0,.35);
}
.abh-shelf-right{
	top:0;
	left:50%;
	width:var(--abh-vhs-d);
	height:100%;
	margin-left:calc(var(--abh-vhs-d) / -2);
	transform:rotateY(90deg) translateZ(calc(var(--abh-vhs-w) / 2));
	border-radius:0 var(--abh-vhs-r) var(--abh-vhs-r) 0;
}
.abh-shelf-right .abh-shelf-wrap img{
	object-position:right center;
	filter:brightness(.5) saturate(.95);
}
.abh-shelf-lid{
	left:0;
	top:50%;
	width:100%;
	height:var(--abh-vhs-d);
	margin-top:calc(var(--abh-vhs-d) / -2);
	transform:rotateX(90deg) translateZ(calc(var(--abh-vhs-h) / 2));
	border-radius:var(--abh-vhs-r) var(--abh-vhs-r) 0 0;
	background:linear-gradient(180deg,#2a2a2a 0%,#111 45%,#0a0a0a 100%);
	box-shadow:inset 0 1px 0 rgba(255,255,255,.12);
}
.abh-shelf-lid .abh-shelf-wrap{
	display:none;
}
.abh-shelf-base{
	left:0;
	top:50%;
	width:100%;
	height:var(--abh-vhs-d);
	margin-top:calc(var(--abh-vhs-d) / -2);
	transform:rotateX(-90deg) translateZ(calc(var(--abh-vhs-h) / 2));
	border-radius:0 0 var(--abh-vhs-r) var(--abh-vhs-r);
	box-shadow:0 6px 8px rgba(0,0,0,.28);
}
.abh-shelf-base .abh-shelf-wrap img{
	object-position:bottom center;
	filter:brightness(.35) saturate(.8);
}
.abh-shelf-back{
	inset:0;
	transform:rotateY(180deg) translateZ(calc(var(--abh-vhs-d) / 2));
}
.abh-shelf-back .abh-shelf-wrap img{
	object-position:center;
	filter:brightness(.28) saturate(.7);
	transform:scaleX(-1);
}
.abh-shelf-foot{
	position:absolute;
	left:12%;
	right:-6%;
	bottom:-10px;
	height:18px;
	background:radial-gradient(ellipse at center,rgba(0,0,0,.5) 0%,transparent 72%);
	transform:translateZ(-12px);
	pointer-events:none;
	z-index:0;
}
.abh-shelf-caption{
	position:absolute;
	left:0;
	right:0;
	bottom:-58px;
	z-index:2;
	display:flex;
	flex-direction:column;
	align-items:center;
	gap:4px;
	box-sizing:border-box;
	width:100%;
	max-width:100%;
	margin:0;
	padding:0 2px;
	transform:rotateY(-28deg);
	color:#d8c9a8;
	font-size:.68rem;
	font-weight:700;
	letter-spacing:.02em;
	line-height:1.25;
	text-align:center;
	text-shadow:0 1px 2px rgba(0,0,0,.7);
	overflow-wrap:anywhere;
	white-space:normal;
	opacity:0;
	transition:opacity .2s ease;
	pointer-events:none;
}
.abh-shelf-box:hover .abh-shelf-caption,
.abh-shelf-box:focus .abh-shelf-caption,
.abh-shelf-box.is-shelf-peek .abh-shelf-caption{
	opacity:1;
	transform:rotateY(-12deg) translateZ(24px);
}
.abh-shelf-year{display:inline;font-weight:500;opacity:.72;margin-left:.25em;}
.abh-shelf-avail{
	display:flex;
	align-items:center;
	justify-content:center;
	margin:0;
	padding:0;
	background:none;
	opacity:1;
	visibility:visible;
	pointer-events:none;
	transform:none;
}
.abh-shelf-avail .abh-avail-icons{margin:0;gap:.35rem;justify-content:center;}
.abh-shelf-avail .abh-avail-icon{width:15px;height:15px;color:#d8c9a8;filter:none;}
.abh-shelf-avail .abh-avail-icon svg{width:15px;height:15px;}
.abh-shelf-avail .abh-avail-icon--hunt{color:#F4C15A;}
.abh-shelf-avail .abh-avail-icon--hunt::before{width:15px;height:15px;}
.abh-shelf.is-header .abh-shelf-avail{display:none;}
.abh-shelf-noposter{
	display:flex;
	align-items:center;
	justify-content:center;
	padding:10px;
	box-sizing:border-box;
	background:linear-gradient(160deg,#3a2a1c,#1a120c);
	color:#d8c4a0;
	font-size:.78rem;
	font-weight:700;
	text-align:center;
}
.abh-shelf-surface{
	position:relative;
	z-index:0;
	margin-top:-2px;
	box-shadow:0 18px 24px rgba(0,0,0,.4);
}
.abh-shelf-board{
	height:8px;
	border-radius:2px 2px 0 0;
	background:
		linear-gradient(180deg,rgba(255,255,255,.7) 0%,transparent 42%,rgba(0,0,0,.14) 100%),
		repeating-linear-gradient(90deg,rgba(255,255,255,.08) 0 17px,rgba(0,0,0,.035) 17px 18px),
		linear-gradient(90deg,#e6e2da 0%,#f7f4ee 16%,#ebe7df 40%,#faf8f3 62%,#ddd8d0 84%,#efebe4 100%);
	box-shadow:inset 0 1px 0 rgba(255,255,255,.85),0 -10px 18px rgba(0,0,0,.28);
}
.abh-shelf-front{
	height:9px;
	border-radius:0 0 3px 3px;
	background:linear-gradient(180deg,#d4cfc6 0%,#c2bdb4 38%,#9e998f 100%);
	box-shadow:inset 0 1px 0 rgba(255,255,255,.4),inset 0 -1px 0 rgba(0,0,0,.18);
}
.abh-shelf-empty{margin:0;padding:28px 16px 8px;color:#6a8494;font-size:.9rem;text-align:center;}
.abh-shelf-picks-cta,.abh-shelf-conjure-cta{display:block;margin:.15rem auto 0;padding:0;font-size:.78rem;font-weight:600;color:var(--abh-shelf-gold,#F4C15A);text-align:center;text-decoration:none;white-space:nowrap;}
.abh-shelf-picks-cta:hover,.abh-shelf-picks-cta:focus,.abh-shelf-conjure-cta:hover,.abh-shelf-conjure-cta:focus{color:#F4EFE2;outline:none;}
.abh-shelf.is-home .abh-shelf-home-rail{display:flex;align-items:center;justify-content:center;gap:12px 20px;width:100%;box-sizing:border-box;}
.abh-shelf.is-home .abh-shelf-home-rail .abh-shelf-stage{flex:1 1 auto;min-width:0;}
.abh-shelf.is-home .abh-shelf-picks-cta,.abh-shelf.is-home .abh-shelf-conjure-cta{flex:0 0 auto;margin:0;padding:0 4px;align-self:center;}
.abh-shelf-empty a{color:var(--abh-shelf-gold);}
.abh-shelf.is-header{
	--abh-vhs-w:42px;
	--abh-vhs-h:63px;
	--abh-vhs-d:9px;
	--abh-vhs-r:2px;
	width:100%;
	max-width:none;
	margin:0;
	padding:0;
}
.abh-shelf.is-header .abh-shelf-label,
.abh-shelf.is-header .abh-shelf-caption{display:none;}
.abh-shelf.is-header .abh-shelf-stage{perspective:720px;perspective-origin:50% 100%;}
.abh-shelf.is-header .abh-shelf-row{gap:-4px;padding:6px 10px 0 14px;}
.abh-shelf.is-header .abh-shelf-box:hover,
.abh-shelf.is-header .abh-shelf-box:focus,
.abh-shelf.is-header .abh-shelf-box.is-shelf-peek{
	transform:rotateX(3deg) rotateY(14deg) translateY(-2px) translateZ(10px);
}
.abh-shelf.is-header .abh-shelf-spine-label{inset:6px 1px;}
.abh-shelf.is-header .abh-shelf-board{height:4px;box-shadow:inset 0 1px 0 rgba(255,255,255,.7),0 -4px 8px rgba(0,0,0,.25);}
.abh-shelf.is-header .abh-shelf-front{height:5px;}
.abh-shelf.is-header .abh-shelf-foot{bottom:-3px;height:8px;}
.abh-shelf.is-header .abh-shelf-empty{padding:8px 6px 4px;font-size:.68rem;}
.home main .abh-shelf.is-home,
.abh-conjure-shelf .abh-shelf.is-home{
	width:100%!important;
	max-width:100%!important;
	margin:0 0 1rem;
	padding:0 0 12px;
	position:relative;
	z-index:2;
}
.home main .abh-shelf.is-home .abh-shelf-row,
.abh-conjure-shelf .abh-shelf.is-home .abh-shelf-row{
	justify-content:center;
	padding:12px 8px 20px 16px;
}
.abh-shelf img{
	width:100%!important;
	height:100%!important;
	max-width:none!important;
	object-fit:cover;
}
@media (max-width:640px){
	.abh-shelf:not(.is-header){--abh-vhs-w:90px;--abh-vhs-h:135px;--abh-vhs-d:18px;--abh-vhs-r:2.5px;}
	.abh-shelf:not(.is-header) .abh-shelf-row{gap:-12px;padding:28px 24px 0 40px;}
	.abh-shelf:not(.is-header) .abh-shelf-box{transform:rotateX(4deg) rotateY(22deg) translateY(2px);}
	.abh-shelf:not(.is-header) .abh-shelf-box:hover,
	.abh-shelf:not(.is-header) .abh-shelf-box:focus,
	.abh-shelf:not(.is-header) .abh-shelf-box.is-shelf-peek{
		transform:rotateX(3deg) rotateY(12deg) translateY(-8px) translateZ(28px);
		z-index:20;
	}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label{inset:14px 0;}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label-text{font-size:.44rem;letter-spacing:.05em;}
	.abh-shelf:not(.is-header) .abh-shelf-caption{display:none;}
	.abh-shelf:not(.is-header) .abh-shelf-box.is-shelf-peek .abh-shelf-caption,
	.abh-shelf:not(.is-header) .abh-shelf-box:hover .abh-shelf-caption{
		display:block;
		opacity:1;
		bottom:-56px;
		width:100%;
		max-width:100%;
	}
	.abh-shelf.is-header{--abh-vhs-w:31px;--abh-vhs-h:46px;--abh-vhs-d:7px;}
	.abh-shelf.is-header .abh-shelf-row{gap:-8px;padding:4px 2px 0 10px;}
}
@media (prefers-reduced-motion:reduce){
	.abh-shelf-box,.abh-shelf-caption{transition:none;}
}
</style>
CSS;

	$script = '<script>(function(){if(window.__abhShelfInit)return;window.__abhShelfInit=1;function paint(box,img){try{var w=img.naturalWidth,h=img.naturalHeight;if(!w||!h)return;var c=document.createElement("canvas"),x=c.getContext("2d");c.width=6;c.height=12;x.drawImage(img,0,0,Math.max(1,w*0.1),h,0,0,6,12);var d=x.getImageData(0,0,6,12).data,r=0,g=0,b=0,n=0,i;for(i=0;i<d.length;i+=4){r+=d[i];g+=d[i+1];b+=d[i+2];n++;}r=Math.round(r/n);g=Math.round(g/n);b=Math.round(b/n);var m=(r+g+b)/3;r=Math.max(0,Math.min(255,Math.round(m+(r-m)*1.2)));g=Math.max(0,Math.min(255,Math.round(m+(g-m)*1.2)));b=Math.max(0,Math.min(255,Math.round(m+(b-m)*1.2)));box.style.setProperty("--abh-spine","rgb("+r+","+g+","+b+")");box.style.setProperty("--abh-spine-ink",(0.299*r+0.587*g+0.114*b)>150?"#1a120c":"#f4efe2");}catch(e){}}function sample(box,src){var probe=new Image();probe.crossOrigin="anonymous";probe.onload=function(){paint(box,probe);};probe.src=src;}function boot(){document.querySelectorAll(".abh-shelf-box").forEach(function(box){if(box.getAttribute("data-abh-spined"))return;box.setAttribute("data-abh-spined","1");var img=box.querySelector(".abh-shelf-cover img");if(!img)return;if(img.complete&&img.naturalWidth)sample(box,img.src);else img.addEventListener("load",function(){sample(box,img.src);});});document.querySelectorAll(".abh-shelf-spine-label-text").forEach(function(label){if(label.getAttribute("data-abh-fit"))return;label.setAttribute("data-abh-fit","1");var max=label.parentNode.offsetHeight;var compact=label.closest(".abh-shelf.is-header");var size=compact?5.5:10.5;var min=compact?3.6:7;label.style.letterSpacing=compact?".04em":".06em";label.style.fontSize=size+"px";while(label.scrollWidth>max&&size>min){size-=0.3;label.style.fontSize=size+"px";}});}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot);else boot();})();</script>';

	$script .= <<<'JS'
<script>
(function () {
  if (window.__abhShelfSort) return;
  window.__abhShelfSort = 1;
  function bind(list) {
    var shelf = list.closest(".abh-shelf");
    if (!shelf || !shelf.classList.contains("is-sortable")) return;
    var ajax = shelf.getAttribute("data-ajax") || "";
    var nonce = shelf.getAttribute("data-nonce") || "";
    if (!ajax || !nonce) return;
    var drag = null;
    var hold = null;
    var suppressClick = false;
    function tiles() {
      return Array.prototype.slice.call(list.querySelectorAll(".abh-shelf-box"));
    }
    function ids() {
      return tiles().map(function (el) { return el.getAttribute("data-entry-id") || ""; }).filter(Boolean);
    }
    function posterRect(tile) {
      var img = tile.querySelector(".abh-shelf-cover img") || tile.querySelector("img");
      return (img || tile).getBoundingClientRect();
    }
    function renumber() {
      tiles().forEach(function (el, i) {
        var pos = el.querySelector(".abh-shelf-pos");
        if (pos) pos.textContent = String(i + 1);
      });
    }
    function applyOrder(order) {
      document.querySelectorAll(".abh-shelf-row").forEach(function (row) {
        order.forEach(function (id) {
          var el = row.querySelector('.abh-shelf-box[data-entry-id="' + id + '"]');
          if (el) row.appendChild(el);
        });
        Array.prototype.forEach.call(row.querySelectorAll(".abh-shelf-box"), function (el, i) {
          var pos = el.querySelector(".abh-shelf-pos");
          if (pos) pos.textContent = String(i + 1);
        });
      });
    }
    function place(tile, x, y) {
      var others = tiles().filter(function (el) { return el !== tile; });
      var before = null;
      for (var i = 0; i < others.length; i++) {
        var box = posterRect(others[i]);
        if (y < box.top) { before = others[i]; break; }
        if (y <= box.bottom && x < box.left + box.width / 2) { before = others[i]; break; }
      }
      if (before) list.insertBefore(tile, before);
      else list.appendChild(tile);
    }
    function saveOrder(before) {
      var next = ids();
      if (next.join(",") === before) return;
      applyOrder(next);
      var body = new URLSearchParams();
      body.set("action", "abh_library_queue_order");
      body.set("nonce", nonce);
      body.set("ids", JSON.stringify(next));
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      });
    }
    function clearGhost() {
      var ghost = document.querySelector(".abh-shelf-drag-ghost");
      if (ghost) ghost.remove();
      if (drag) drag.ghost = null;
    }
    function moveGhost(x, y) {
      if (!drag || !drag.ghost) return;
      var box = posterRect(drag.tile);
      drag.ghost.style.width = box.width + "px";
      drag.ghost.style.height = box.height + "px";
      drag.ghost.style.left = (x - drag.grabX) + "px";
      drag.ghost.style.top = (y - drag.grabY) + "px";
    }
    function startGhost(tile, x, y) {
      clearGhost();
      var img = tile.querySelector(".abh-shelf-cover img") || tile.querySelector("img");
      var box = posterRect(tile);
      var ghost = document.createElement("div");
      ghost.className = "abh-shelf-drag-ghost";
      ghost.style.cssText = "position:fixed;z-index:100120;pointer-events:none;border-radius:3px;overflow:hidden;box-shadow:0 10px 24px rgba(0,0,0,.45);";
      if (img) {
        var copy = document.createElement("img");
        copy.src = img.currentSrc || img.src || "";
        copy.alt = "";
        copy.style.cssText = "display:block;width:100%;height:100%;object-fit:cover;";
        ghost.appendChild(copy);
      }
      document.body.appendChild(ghost);
      drag.ghost = ghost;
      drag.grabX = x - box.left;
      drag.grabY = y - box.top;
      moveGhost(x, y);
    }
    function startDrag(tile, pointerId, x, y, before) {
      drag = { tile: tile, id: pointerId, x: x, y: y, before: before };
      tile.classList.add("is-dragging");
      shelf.classList.add("is-sorting");
      startGhost(tile, x, y);
      try { tile.setPointerCapture(pointerId); } catch (err) {}
    }
    function clearHold() {
      if (hold && hold.timer) clearTimeout(hold.timer);
      hold = null;
    }
    list.addEventListener("dragstart", function (e) { e.preventDefault(); });
    list.addEventListener("pointerdown", function (e) {
      if (e.pointerType === "mouse" && e.button !== 0) return;
      var tile = e.target.closest(".abh-shelf-box");
      if (!tile || !list.contains(tile) || !tile.getAttribute("data-entry-id")) return;
      var before = ids().join(",");
      if (e.pointerType === "mouse") {
        drag = { tile: tile, id: e.pointerId, x: e.clientX, y: e.clientY, before: before, armed: true };
        return;
      }
      hold = {
        tile: tile,
        id: e.pointerId,
        x: e.clientX,
        y: e.clientY,
        before: before,
        timer: setTimeout(function () {
          if (!hold || hold.id !== e.pointerId) return;
          startDrag(hold.tile, hold.id, hold.x, hold.y, hold.before);
          hold = null;
        }, 320)
      };
    });
    list.addEventListener("pointermove", function (e) {
      if (hold && e.pointerId === hold.id) {
        var hdx = e.clientX - hold.x, hdy = e.clientY - hold.y;
        if (hdx * hdx + hdy * hdy > 64) clearHold();
        return;
      }
      if (!drag || e.pointerId !== drag.id) return;
      var dx = e.clientX - drag.x, dy = e.clientY - drag.y;
      if (drag.armed) {
        if (dx * dx + dy * dy < 64) return;
        drag.armed = false;
        startDrag(drag.tile, drag.id, drag.x, drag.y, drag.before);
      }
      e.preventDefault();
      moveGhost(e.clientX, e.clientY);
      place(drag.tile, e.clientX, e.clientY);
      renumber();
    }, { passive: false });
    function finish(e) {
      if (hold && (!e || e.pointerId === hold.id)) clearHold();
      if (!drag || (e && e.pointerId !== undefined && e.pointerId !== drag.id)) return;
      var d = drag;
      clearGhost();
      drag = null;
      d.tile.classList.remove("is-dragging");
      shelf.classList.remove("is-sorting");
      if (d.armed) return;
      suppressClick = true;
      setTimeout(function () { suppressClick = false; }, 0);
      saveOrder(d.before);
    }
    list.addEventListener("pointerup", finish);
    list.addEventListener("pointercancel", finish);
    list.addEventListener("click", function (e) {
      if (!suppressClick) return;
      e.preventDefault();
      e.stopPropagation();
    }, true);
  }
  function boot() {
    document.querySelectorAll(".abh-shelf-row").forEach(bind);
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", boot);
  else boot();
})();
</script>
JS;

	return $css . $script;
}

function abh_shelf_country_phrase() {
	$code = function_exists( 'abh_visitor_country' ) ? abh_visitor_country() : 'US';
	$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );
	if ( strlen( $code ) !== 2 ) {
		$code = 'US';
	}
	if ( $code === 'US' ) {
		return array( $code, 'US' );
	}
	$name = function_exists( 'abh_offers_country_name' ) ? abh_offers_country_name( $code ) : '';
	return array( $code, $name !== '' ? $name : $code );
}

function abh_shelf_provider_names( $groups, $want ) {
	$names = array();
	$seen  = array();
	foreach ( (array) $groups as $group ) {
		$key = isset( $group['key'] ) ? sanitize_key( (string) $group['key'] ) : '';
		if ( ! in_array( $key, $want, true ) || empty( $group['providers'] ) || ! is_array( $group['providers'] ) ) {
			continue;
		}
		foreach ( $group['providers'] as $provider ) {
			$full  = isset( $provider['name'] ) ? (string) $provider['name'] : '';
			$short = isset( $provider['short'] ) && $provider['short'] !== ''
				? (string) $provider['short']
				: ( function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $full ) : $full );
			$short = trim( $short );
			if ( $short === '' ) {
				continue;
			}
			$slug = strtolower( $short );
			if ( isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$names[]       = $short;
		}
	}
	return $names;
}

function abh_shelf_stream_line( $tmdb, $country, $place ) {
	$tmdb = preg_match( '/^[0-9]+$/', (string) $tmdb ) ? (string) $tmdb : '';
	if ( $tmdb === '' ) {
		return 'Not streaming in ' . $place;
	}
	$groups = array();
	if ( function_exists( 'abh_offers_payload' ) && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready() ) {
		$got = abh_offers_payload( $tmdb, false );
		if ( function_exists( 'abh_offers_is_stale' ) && abh_offers_is_stale( $tmdb ) && ! wp_next_scheduled( 'abh_offers_refresh_one', array( $tmdb ) ) ) {
			wp_schedule_single_event( time(), 'abh_offers_refresh_one', array( $tmdb ) );
		}
		if ( ! is_wp_error( $got ) && is_array( $got ) && ! empty( $got['home']['groups'] ) ) {
			$groups = $got['home']['groups'];
		}
	}
	if ( ! $groups && function_exists( 'abh_tmdb_watch_providers' ) ) {
		$data   = abh_tmdb_watch_providers( $tmdb, $country );
		$groups = isset( $data['groups'] ) ? $data['groups'] : array();
	}
	$stream = abh_shelf_provider_names( $groups, array( 'flatrate', 'free', 'ads' ) );
	if ( $stream ) {
		if ( count( $stream ) > 5 ) {
			$extra  = count( $stream ) - 5;
			$stream = array_slice( $stream, 0, 5 );
			$stream[] = '+' . $extra;
		}
		return 'Streaming in ' . $place . "\n" . implode( ' · ', $stream );
	}
	$rent = abh_shelf_provider_names( $groups, array( 'rent', 'buy' ) );
	if ( $rent ) {
		if ( count( $rent ) > 5 ) {
			$extra = count( $rent ) - 5;
			$rent  = array_slice( $rent, 0, 5 );
			$rent[] = '+' . $extra;
		}
		return 'Rent/buy in ' . $place . "\n" . implode( ' · ', $rent );
	}
	return 'Not streaming in ' . $place;
}

function abh_shelf_disc_line( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( 'abh_edition_list' ) || ! function_exists( 'abh_disc_formats' ) ) {
		return '';
	}
	$have = array();
	foreach ( abh_edition_list( $movie_id ) as $post ) {
		$key = function_exists( 'abh_disc_meta' ) ? (string) abh_disc_meta( $post->ID, 'abh_disc_format' ) : '';
		if ( $key !== '' ) {
			$have[ $key ] = true;
		}
	}
	if ( ! $have ) {
		return '';
	}
	$labels = array();
	foreach ( abh_disc_formats() as $key => $label ) {
		if ( isset( $have[ $key ] ) && $key !== 'other' ) {
			$labels[] = $label;
		}
	}
	if ( ! $labels && isset( $have['other'] ) ) {
		$labels[] = 'Other';
	}
	return $labels ? 'Disc: ' . implode( ', ', $labels ) : '';
}

function abh_shelf_avail_markup( $item ) {
	if ( ! function_exists( 'abh_avail_icons_markup' ) ) {
		return '';
	}
	$tmdb  = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
	$post  = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
	$icons = abh_avail_icons_markup( $post, $tmdb );
	if ( $icons === '' ) {
		return '';
	}
	return '<span class="abh-shelf-avail">' . $icons . '</span>';
}

function abh_shelf_boxes_html( $items ) {
	$html = '';
	foreach ( $items as $item ) {
		$title  = (string) $item['title'];
		$year   = (string) $item['year'];
		$poster = (string) $item['poster'];
		$link   = ! empty( $item['entry_url'] ) ? (string) $item['entry_url'] : (string) $item['permalink'];
		$img    = $poster !== ''
			? '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />'
			: '';

		$entry = isset( $item['entry_id'] ) ? (int) $item['entry_id'] : 0;
		$html .= '<a href="' . esc_url( $link ) . '" class="abh-shelf-box" aria-label="' . esc_attr( $title ) . '"' . ( $entry > 0 ? ' data-entry-id="' . esc_attr( (string) $entry ) . '"' : '' ) . '>';
		$html .= '<span class="abh-shelf-foot"></span>';
		$html .= '<span class="abh-shelf-case">';
		$html .= '<span class="abh-shelf-face abh-shelf-lid"></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-base"><span class="abh-shelf-wrap">' . $img . '</span></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-back"></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-right"><span class="abh-shelf-wrap">' . $img . '</span></span>';
		$html .= '<span class="abh-shelf-face abh-shelf-spine">';
		$html .= '<span class="abh-shelf-spine-label"><span class="abh-shelf-spine-label-text">' . esc_html( $title ) . '</span></span>';
		$html .= '</span>';
		$html .= '<span class="abh-shelf-face abh-shelf-cover">';
		if ( $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="' . esc_attr( $title ) . '" loading="lazy" />';
		} else {
			$html .= '<span class="abh-shelf-noposter">' . esc_html( $title ) . '</span>';
		}
		$html .= '<span class="abh-shelf-wear" aria-hidden="true"></span>';
		$html .= '</span>';
		$html .= '</span>';
		$html .= '<span class="abh-shelf-caption"><span class="abh-shelf-name">' . esc_html( $title );
		if ( $year !== '' ) {
			$html .= '<span class="abh-shelf-year">' . esc_html( $year ) . '</span>';
		}
		$html .= '</span>';
		$html .= abh_shelf_avail_markup( $item );
		$html .= '</span></a>';
	}
	return $html;
}

function abh_shelf_markup( $context = 'page' ) {
	$is_header = ( $context === 'header' );
	$is_home   = ( $context === 'home' );
	$items     = abh_shelf_collect_items();
	$next_href = abh_shelf_next_href();
	$html      = abh_shelf_assets();

	if ( ! $is_header && ! $is_home && ! is_user_logged_in() ) {
		return '<p class="abh-shelf-empty">Sign in to see your shelf.</p>';
	}

	$wrap = 'abh-shelf';
	if ( $is_header ) {
		$wrap .= ' is-header';
	} elseif ( $is_home ) {
		$wrap .= ' is-home';
	} else {
		$wrap = 'abh-library-wrap abh-shelf';
	}
	$sort_attr = '';
	if ( is_user_logged_in() && $items ) {
		$wrap     .= ' is-sortable';
		$sort_attr = ' data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'abh_library' ) ) . '"';
	}
	$html .= '<div class="' . $wrap . '"' . $sort_attr . '>';

	$picks_cta   = '';
	$conjure_cta = '';
	if ( $is_home ) {
		$picks_url = function_exists( 'abh_taste_page_url' ) ? abh_taste_page_url() : home_url( '/picks/' );
		$conjure_url = function_exists( 'abh_library_conjure_url' ) ? abh_library_conjure_url() : home_url( '/library/?unwatched=1#abh-conjure' );
		if ( ! is_user_logged_in() ) {
			$picks_url   = wp_login_url( $picks_url );
			$conjure_url = wp_login_url( $conjure_url );
		}
		$picks_cta   = '<a class="abh-shelf-picks-cta" href="' . esc_url( $picks_url ) . '" data-abh-open-picks="1">' . esc_html__( 'Picks for me', 'abh' ) . '</a>';
		$conjure_cta = '<a class="abh-shelf-conjure-cta" href="' . esc_url( $conjure_url ) . '" data-abh-open-conjure="1">' . esc_html__( 'Conjure', 'abh' ) . '</a>';
		$html       .= '<div class="abh-shelf-home-rail">';
		$html       .= $picks_cta;
	}

	if ( empty( $items ) ) {
		if ( ! is_user_logged_in() ) {
			$html .= '<p class="abh-shelf-empty"><a href="' . esc_url( wp_login_url( $next_href ) ) . '">Sign in</a> to see Next Up.</p>';
		} else {
			$html .= '<p class="abh-shelf-empty">Nothing queued. <a href="' . esc_url( $next_href ) . '">Add a film to Next Up</a>.</p>';
		}
	} else {
		$html .= '<div class="abh-shelf-stage"><div class="abh-shelf-row">';
		$html .= abh_shelf_boxes_html( $items );
		$html .= '</div></div>';
	}
	if ( $is_home ) {
		$html .= $conjure_cta;
		$html .= '</div>';
	}
	$html .= '</div>';

	return $html;
}

function abh_shelf_shortcode() {
	return abh_shelf_markup( 'page' );
}
add_shortcode( 'abh_shelf', 'abh_shelf_shortcode' );
