<?php
/**
 * Sortable comments on single movie pages.
 *
 * Comments are not paginated (page_comments is off), so every top-level thread
 * is present in the DOM. This adds a small toolbar that reorders the top-level
 * threads client-side by Top (most liked), Newest (the default), or Oldest.
 * Replies stay in chronological order inside their parent thread because only
 * the top-level <li> elements are reordered; each keeps its nested
 * <ol class="children">.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}

		$css  = '.abh-comment-tools{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;width:100%;box-sizing:border-box;margin:0 0 1.1rem}';
		$css .= '.abh-comment-tools .abh-comment-jump-anchor{flex:0 1 auto;min-width:0}';
		$css .= '.abh-comment-sort{display:flex;align-items:center;margin:0 0 0 auto;flex:0 0 auto}';
		$css .= '.abh-comment-sort[hidden]{display:none}';
		$css .= '.abh-comment-sort-control{position:relative;display:inline-flex;align-items:center;max-width:100%}';
		$css .= '.abh-comment-sort-control::after{content:"";position:absolute;right:14px;top:50%;width:12px;height:12px;margin-top:-2px;transform:translateY(-50%);pointer-events:none;z-index:1;background:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'20\' height=\'20\' viewBox=\'0 0 20 20\' fill=\'white\'%3E%3Cpath d=\'M5 7l5 5 5-5\'/%3E%3C/svg%3E") center/12px 12px no-repeat}';
		$css .= '#abh-comment-sort-dropdown{display:block;box-sizing:border-box!important;width:auto!important;min-width:9.5rem;max-width:100%;height:40px;margin:0;padding:0 2.75rem 0 1rem!important;border:1px solid #1f3442!important;border-radius:999px;background:#2A4657!important;background-image:none!important;color:#fff!important;font-size:14px;font-weight:600;line-height:38px;cursor:pointer;appearance:none!important;-webkit-appearance:none!important;-moz-appearance:none!important}';
		$css .= '#abh-comment-sort-dropdown::-ms-expand{display:none}';
		$css .= '#abh-comment-sort-dropdown:hover,#abh-comment-sort-dropdown:focus{border-color:#2A4657;outline:none}';
		$css .= '#abh-comment-sort-dropdown option{background-color:#2A4657;color:#fff}';
		$css .= '@media (max-width:40em){';
		$css .= '.abh-comment-tools{flex-wrap:nowrap;gap:8px}';
		$css .= '.abh-comment-tools .abh-comment-jump-anchor{flex:1 1 auto;min-width:0}';
		$css .= '.abh-comment-jump-box,.abh-comment-jump{max-width:100%}';
		$css .= '.abh-comment-sort{margin-left:0}';
		$css .= '#abh-comment-sort-dropdown{min-width:0;width:7.5rem!important;height:44px;padding:0 1.85rem 0 .7rem!important;font-size:16px;line-height:42px}';
		$css .= '.abh-comment-sort-control::after{right:8px}';
		$css .= '}';
		wp_register_style( 'abh-comment-sort', false, array(), '1.4' );
		wp_enqueue_style( 'abh-comment-sort' );
		wp_add_inline_style( 'abh-comment-sort', $css );

		$js = <<<'JS'
(function () {
  var STORE_KEY = "abhCommentSort";
  var MODES = { top: 1, newest: 1, oldest: 1 };
  var DEFAULT_MODE = "newest";
  // Top-level threads render oldest-first (comment_order = asc), so "oldest" is
  // the one mode that needs no DOM work on load; every other mode does.
  var SERVER_ORDER = "oldest";

  function readPref() {
    try {
      var v = window.localStorage.getItem(STORE_KEY);
      return v && MODES[v] ? v : DEFAULT_MODE;
    } catch (e) {
      return DEFAULT_MODE;
    }
  }

  function writePref(v) {
    try { window.localStorage.setItem(STORE_KEY, v); } catch (e) {}
  }

  function topLevelItems(list) {
    return Array.prototype.filter.call(list.children, function (n) {
      return n.nodeType === 1 && n.matches("li.comment");
    });
  }

  function tsOf(li) {
    var t = li.querySelector(":scope > .comment-body time[datetime]");
    if (!t) {
      // Fallback: first time element that is not inside a nested reply list.
      t = li.querySelector("time[datetime]");
    }
    if (!t) return 0;
    var ms = Date.parse(t.getAttribute("datetime"));
    return isNaN(ms) ? 0 : ms;
  }

  function likesOf(li) {
    var el = li.querySelector(":scope > .comment-body .abh-comment-like-count");
    if (!el) return 0;
    var n = parseInt((el.textContent || "").replace(/[^0-9]/g, ""), 10);
    return isNaN(n) ? 0 : n;
  }

  function comparator(mode) {
    if (mode === "newest") {
      return function (a, b) { return b._ts - a._ts; };
    }
    if (mode === "top") {
      return function (a, b) { return (b._likes - a._likes) || (b._ts - a._ts); };
    }
    return function (a, b) { return a._ts - b._ts; };
  }

  function applySort(list, mode) {
    var items = topLevelItems(list);
    if (items.length < 2) return;
    items.forEach(function (li) {
      li._ts = tsOf(li);
      li._likes = likesOf(li);
    });
    items.sort(comparator(mode));
    var frag = document.createDocumentFragment();
    items.forEach(function (li) { frag.appendChild(li); });
    list.appendChild(frag);
  }

  function buildToolbar(current) {
    var wrap = document.createElement("div");
    wrap.className = "abh-comment-sort";
    var control = document.createElement("div");
    control.className = "abh-comment-sort-control";
    var label = document.createElement("label");
    label.className = "screen-reader-text";
    label.setAttribute("for", "abh-comment-sort-dropdown");
    label.textContent = "Sort comments";
    var sel = document.createElement("select");
    sel.id = "abh-comment-sort-dropdown";
    [["top", "Top"], ["newest", "Newest"], ["oldest", "Oldest"]].forEach(function (pair) {
      var opt = document.createElement("option");
      opt.value = pair[0];
      opt.textContent = pair[1];
      if (pair[0] === current) opt.selected = true;
      sel.appendChild(opt);
    });
    control.appendChild(label);
    control.appendChild(sel);
    wrap.appendChild(control);
    return wrap;
  }

  function init() {
    var list = document.querySelector("#comments ol.comment-list");
    if (!list) return;
    if (topLevelItems(list).length < 2) return;

    var mode = readPref();
    var toolbar = buildToolbar(mode);
    var slot = document.querySelector(".abh-comment-tools .abh-comment-sort");
    if (slot) {
      slot.replaceWith(toolbar);
    } else {
      list.parentNode.insertBefore(toolbar, list);
    }

    // Only reorder on load if the chosen mode differs from what the server sent.
    if (mode !== SERVER_ORDER) {
      applySort(list, mode);
    }

    var sel = toolbar.querySelector("#abh-comment-sort-dropdown");
    if (sel) {
      sel.addEventListener("change", function () {
        var next = sel.value;
        if (!MODES[next]) return;
        writePref(next);
        applySort(list, next);
      });
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
JS;
		wp_register_script( 'abh-comment-sort', false, array(), '1.3', true );
		wp_enqueue_script( 'abh-comment-sort' );
		wp_add_inline_script( 'abh-comment-sort', $js );
	},
	40
);
