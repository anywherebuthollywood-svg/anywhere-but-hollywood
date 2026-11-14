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
	perspective:1200px;
	perspective-origin:50% 80%;
	overflow:visible;
}
.abh-shelf-row{
	display:flex;
	align-items:flex-end;
	justify-content:center;
	gap:-22px;
	margin:0;
	padding:40px 36px 0 52px;
	transform-style:preserve-3d;
}
.abh-shelf-box{
	position:relative;
	flex:0 0 var(--abh-vhs-w);
	width:var(--abh-vhs-w);
	height:var(--abh-vhs-h);
	transform-style:preserve-3d;
	transform:rotateX(5deg) rotateY(28deg) translateY(3px);
	transform-origin:50% 100%;
	transition:transform .35s cubic-bezier(.2,.8,.2,1);
	cursor:pointer;
	text-decoration:none;
	color:inherit;
	z-index:1;
}
.abh-shelf-box:nth-child(1){--abh-vhs-r:2px;}
.abh-shelf-box:nth-child(2){z-index:2;--abh-vhs-r:4px;}
.abh-shelf-box:nth-child(3){z-index:3;--abh-vhs-r:2.5px;}
.abh-shelf-box:nth-child(4){z-index:4;--abh-vhs-r:5px;}
.abh-shelf-box:nth-child(5){z-index:5;--abh-vhs-r:3px;}
.abh-shelf-box:nth-child(6){z-index:6;--abh-vhs-r:3.5px;}
.abh-shelf-box:nth-child(2){transform:rotateX(4deg) rotateY(25deg) rotateZ(-.4deg) translateY(3px);}
.abh-shelf-box:nth-child(3){transform:rotateX(5deg) rotateY(30deg) rotateZ(.25deg) translateY(2px);}
.abh-shelf-box:nth-child(4){transform:rotateX(4deg) rotateY(27deg) translateY(3px);}
.abh-shelf-box:nth-child(5){transform:rotateX(6deg) rotateY(31deg) rotateZ(-.2deg) translateY(4px);}
.abh-shelf-box:hover,
.abh-shelf-box:focus{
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
	border-radius:var(--abh-vhs-r);
	backface-visibility:hidden;
	-webkit-backface-visibility:hidden;
}
.abh-shelf-lid,
.abh-shelf-base{
	overflow:visible;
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
	box-shadow:
		8px 14px 18px rgba(0,0,0,.38),
		2px 2px 0 rgba(0,0,0,.2);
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
		linear-gradient(118deg,rgba(255,255,255,.16) 0%,rgba(255,255,255,.03) 14%,transparent 32%,transparent 58%,rgba(255,255,255,.05) 64%,transparent 78%),
		linear-gradient(90deg,rgba(0,0,0,.22) 0%,rgba(0,0,0,.06) 7%,transparent 16%),
		linear-gradient(180deg,rgba(0,0,0,.18) 0%,transparent 10%,transparent 88%,rgba(0,0,0,.28) 100%);
}
.abh-shelf-cover::after{
	content:"";
	position:absolute;
	inset:0;
	z-index:3;
	pointer-events:none;
	opacity:.18;
	background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='120' height='120'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='.85' numOctaves='4' stitchTiles='stitch'/%3E%3CfeColorMatrix values='0 0 0 0 .7  0 0 0 0 .62  0 0 0 0 .5  0 0 0 .45 0'/%3E%3C/filter%3E%3Crect width='120' height='120' filter='url(%23n)'/%3E%3C/svg%3E");
}
.abh-shelf-spine{
	top:0;
	left:50%;
	width:var(--abh-vhs-d);
	height:100%;
	margin-left:calc(var(--abh-vhs-d) / -2);
	transform:rotateY(-90deg) translateZ(calc(var(--abh-vhs-w) / 2));
	transform-style:flat;
	overflow:hidden;
	background:
		linear-gradient(90deg,rgba(0,0,0,.55) 0%,rgba(0,0,0,.18) 28%,transparent 55%,rgba(255,255,255,.05) 100%),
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
	background:
		linear-gradient(180deg,rgba(0,0,0,.2),transparent 40%),
		repeating-linear-gradient(90deg,#e2d0b0 0 2px,#c4a57a 2px 4px,#efe4d0 4px 5px);
	box-shadow:inset 0 1px 0 rgba(255,245,220,.25);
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
.abh-shelf-pos{
	position:absolute;
	top:9px;
	right:9px;
	z-index:4;
	width:22px;
	height:22px;
	border-radius:50%;
	background:
		radial-gradient(circle at 32% 28%,#f5d98a,#c9922a 62%,#7a5a12);
	color:#2a1a08;
	font-size:.68rem;
	font-weight:800;
	line-height:22px;
	text-align:center;
	box-shadow:0 1px 2px rgba(0,0,0,.5), inset 0 1px 0 rgba(255,255,255,.28);
	transform:rotate(-11deg);
	border:1px solid rgba(70,40,0,.4);
	opacity:.92;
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
	left:50%;
	bottom:-34px;
	z-index:2;
	width:140%;
	margin:0;
	transform:translateX(-50%) rotateY(-28deg);
	color:#d8c9a8;
	font-size:.68rem;
	font-weight:700;
	letter-spacing:.02em;
	text-align:center;
	text-shadow:0 1px 2px rgba(0,0,0,.7);
	opacity:0;
	transition:opacity .2s ease;
	pointer-events:none;
}
.abh-shelf-box:hover .abh-shelf-caption,
.abh-shelf-box:focus .abh-shelf-caption{opacity:1;}
.abh-shelf-year{font-weight:500;opacity:.72;margin-left:.3em;}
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
	height:15px;
	border-radius:2px 2px 0 0;
	background:
		linear-gradient(180deg,rgba(255,230,190,.22) 0%,transparent 38%,rgba(0,0,0,.5) 100%),
		linear-gradient(90deg,#6a3e20 0%,#b07a42 14%,#4a2814 36%,#c08950 58%,#3a1e10 82%,#8a5a32 100%);
	box-shadow:inset 0 1px 0 rgba(255,220,170,.22), 0 -12px 20px rgba(0,0,0,.35);
}
.abh-shelf-front{
	height:22px;
	border-radius:0 0 3px 3px;
	background:linear-gradient(180deg,#2a170c 0%,#0e0704 100%);
	box-shadow:inset 0 1px 0 rgba(0,0,0,.55);
}
.abh-shelf-empty{margin:0;padding:28px 16px 8px;color:#6a8494;font-size:.9rem;text-align:center;}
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
.abh-shelf.is-header .abh-shelf-pos,
.abh-shelf.is-header .abh-shelf-caption{display:none;}
.abh-shelf.is-header .abh-shelf-stage{perspective:720px;perspective-origin:50% 100%;}
.abh-shelf.is-header .abh-shelf-row{gap:-10px;padding:6px 4px 0 14px;}
.abh-shelf.is-header .abh-shelf-box:hover,
.abh-shelf.is-header .abh-shelf-box:focus{
	transform:rotateX(3deg) rotateY(14deg) translateY(-2px) translateZ(10px);
}
.abh-shelf.is-header .abh-shelf-spine-label{inset:6px 1px;}
.abh-shelf.is-header .abh-shelf-board{height:7px;box-shadow:inset 0 1px 0 rgba(255,220,170,.22),0 -6px 10px rgba(0,0,0,.3);}
.abh-shelf.is-header .abh-shelf-front{height:9px;}
.abh-shelf.is-header .abh-shelf-foot{bottom:-3px;height:8px;}
.abh-shelf.is-header .abh-shelf-empty{padding:8px 6px 4px;font-size:.68rem;}
.header-promo-area .abh-shelf img{
	width:100%!important;
	height:100%!important;
	max-width:none;
	object-fit:cover;
}
@media (max-width:640px){
	.abh-shelf:not(.is-header){--abh-vhs-w:90px;--abh-vhs-h:135px;--abh-vhs-d:18px;--abh-vhs-r:2.5px;}
	.abh-shelf:not(.is-header) .abh-shelf-row{gap:-14px;padding:28px 20px 0 40px;}
	.abh-shelf:not(.is-header) .abh-shelf-box{transform:rotateX(4deg) rotateY(22deg) translateY(2px);}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label{inset:14px 0;}
	.abh-shelf:not(.is-header) .abh-shelf-spine-label-text{font-size:.44rem;letter-spacing:.05em;}
	.abh-shelf:not(.is-header) .abh-shelf-caption{display:none;}
	.abh-shelf.is-header{--abh-vhs-w:31px;--abh-vhs-h:46px;--abh-vhs-d:7px;}
	.abh-shelf.is-header .abh-shelf-row{gap:-8px;padding:4px 2px 0 10px;}
}
@media (prefers-reduced-motion:reduce){
	.abh-shelf-box,.abh-shelf-caption{transition:none;}
}
</style>
CSS;

	$script = '<script>(function(){if(window.__abhShelfInit)return;window.__abhShelfInit=1;function paint(box,img){try{var w=img.naturalWidth,h=img.naturalHeight;if(!w||!h)return;var c=document.createElement("canvas"),x=c.getContext("2d");c.width=6;c.height=12;x.drawImage(img,0,0,Math.max(1,w*0.1),h,0,0,6,12);var d=x.getImageData(0,0,6,12).data,r=0,g=0,b=0,n=0,i;for(i=0;i<d.length;i+=4){r+=d[i];g+=d[i+1];b+=d[i+2];n++;}r=Math.round(r/n);g=Math.round(g/n);b=Math.round(b/n);var m=(r+g+b)/3;r=Math.max(0,Math.min(255,Math.round(m+(r-m)*1.2)));g=Math.max(0,Math.min(255,Math.round(m+(g-m)*1.2)));b=Math.max(0,Math.min(255,Math.round(m+(b-m)*1.2)));box.style.setProperty("--abh-spine","rgb("+r+","+g+","+b+")");box.style.setProperty("--abh-spine-ink",(0.299*r+0.587*g+0.114*b)>150?"#1a120c":"#f4efe2");}catch(e){}}function sample(box,src){var probe=new Image();probe.crossOrigin="anonymous";probe.onload=function(){paint(box,probe);};probe.src=src;}function boot(){document.querySelectorAll(".abh-shelf-box").forEach(function(box){if(box.getAttribute("data-abh-spined"))return;box.setAttribute("data-abh-spined","1");var img=box.querySelector(".abh-shelf-cover img");if(!img)return;if(img.complete&&img.naturalWidth)sample(box,img.src);else img.addEventListener("load",function(){sample(box,img.src);});});document.querySelectorAll(".abh-shelf-spine-label-text").forEach(function(label){if(label.getAttribute("data-abh-fit"))return;label.setAttribute("data-abh-fit","1");var max=label.parentNode.offsetHeight;var compact=label.closest(".abh-shelf.is-header");var size=compact?5.5:10.5;var min=compact?3.6:7;label.style.letterSpacing=compact?".04em":".06em";label.style.fontSize=size+"px";while(label.scrollWidth>max&&size>min){size-=0.3;label.style.fontSize=size+"px";}});}if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",boot);else boot();})();</script>';

	return $css . $script;
}

function abh_shelf_boxes_html( $items ) {
	$html = '';
	$pos  = 0;
	foreach ( $items as $item ) {
		$pos++;
		$title  = (string) $item['title'];
		$year   = (string) $item['year'];
		$poster = (string) $item['poster'];
		$link   = ! empty( $item['entry_url'] ) ? (string) $item['entry_url'] : (string) $item['permalink'];
		$img    = $poster !== ''
			? '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />'
			: '';

		$html .= '<a href="' . esc_url( $link ) . '" class="abh-shelf-box" aria-label="' . esc_attr( $title ) . '">';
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
		$html .= '<span class="abh-shelf-pos">' . (int) $pos . '</span>';
		$html .= '</span>';
		$html .= '</span>';
		$html .= '<span class="abh-shelf-caption">' . esc_html( $title );
		if ( $year !== '' ) {
			$html .= '<span class="abh-shelf-year">' . esc_html( $year ) . '</span>';
		}
		$html .= '</span></a>';
	}
	return $html;
}

function abh_shelf_markup( $context = 'page' ) {
	$is_header = ( $context === 'header' );
	$items     = abh_shelf_collect_items();
	$next_href = abh_shelf_next_href();
	$board     = '<div class="abh-shelf-surface"><div class="abh-shelf-board"></div><div class="abh-shelf-front"></div></div>';
	$html      = abh_shelf_assets();

	if ( ! $is_header && ! is_user_logged_in() ) {
		return '<p class="abh-shelf-empty">Sign in to see your shelf.</p>';
	}

	$wrap = $is_header ? 'abh-shelf is-header' : 'abh-library-wrap abh-shelf';
	$html .= '<div class="' . $wrap . '">';
	if ( ! $is_header ) {
		$html .= '<p class="abh-shelf-label">Next Up</p>';
	}

	if ( empty( $items ) ) {
		if ( ! is_user_logged_in() ) {
			$html .= '<p class="abh-shelf-empty"><a href="' . esc_url( wp_login_url( $next_href ) ) . '">Sign in</a> to see Next Up.</p>';
		} else {
			$html .= '<p class="abh-shelf-empty">Nothing queued. <a href="' . esc_url( $next_href ) . '">Add a film to Next Up</a>.</p>';
		}
		$html .= $board;
		$html .= '</div>';
		return $html;
	}

	$html .= '<div class="abh-shelf-stage"><div class="abh-shelf-row">';
	$html .= abh_shelf_boxes_html( $items );
	$html .= '</div></div>';
	$html .= $board;
	$html .= '</div>';

	return $html;
}

function abh_shelf_shortcode() {
	return abh_shelf_markup( 'page' );
}
add_shortcode( 'abh_shelf', 'abh_shelf_shortcode' );
