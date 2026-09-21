<?php
/**
 * Sortable comments on single movie pages.
 *
 * Comments are not paginated (page_comments is off), so every top-level thread
 * is present in the DOM. This adds a small toolbar that reorders the top-level
 * threads client-side by Top (most liked), Newest, or Oldest. Replies stay in
 * chronological order inside their parent thread because only the top-level
 * <li> elements are reordered; each keeps its nested <ol class="children">.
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

		$css  = '.abh-comment-sort{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin:.25rem 0 1.1rem}';
		$css .= '.abh-comment-sort-label{font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#5c6f7c;font-weight:700}';
		$css .= '.abh-comment-sort button{appearance:none;-webkit-appearance:none;border:1px solid #d5dee3;background:#fff;color:#304657;font:inherit;font-size:.82rem;font-weight:600;padding:.28rem .72rem;border-radius:999px;cursor:pointer;line-height:1.4;margin:0}';
		$css .= '.abh-comment-sort button:hover{border-color:#a5874c;color:#a5874c}';
		$css .= '.abh-comment-sort button:focus-visible{outline:2px solid #a5874c;outline-offset:2px}';
		$css .= '.abh-comment-sort button[aria-pressed="true"]{background:#2a4657;border-color:#2a4657;color:#fff}';
		wp_register_style( 'abh-comment-sort', false, array(), '1.0' );
		wp_enqueue_style( 'abh-comment-sort' );
		wp_add_inline_style( 'abh-comment-sort', $css );

		$js = <<<'JS'
(function () {
  var STORE_KEY = "abhCommentSort";
  var MODES = { top: 1, newest: 1, oldest: 1 };
  var DEFAULT_MODE = "oldest";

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
    wrap.setAttribute("role", "group");
    wrap.setAttribute("aria-label", "Sort comments");

    var label = document.createElement("span");
    label.className = "abh-comment-sort-label";
    label.textContent = "Sort by";
    wrap.appendChild(label);

    [["top", "Top"], ["newest", "Newest"], ["oldest", "Oldest"]].forEach(function (pair) {
      var btn = document.createElement("button");
      btn.type = "button";
      btn.setAttribute("data-sort", pair[0]);
      btn.setAttribute("aria-pressed", pair[0] === current ? "true" : "false");
      btn.textContent = pair[1];
      wrap.appendChild(btn);
    });
    return wrap;
  }

  function init() {
    var list = document.querySelector("#comments ol.comment-list");
    if (!list) return;
    if (topLevelItems(list).length < 2) return;

    var mode = readPref();
    var toolbar = buildToolbar(mode);
    list.parentNode.insertBefore(toolbar, list);

    // Only reorder on load if the stored preference differs from server order.
    if (mode !== DEFAULT_MODE) {
      applySort(list, mode);
    }

    toolbar.addEventListener("click", function (e) {
      var btn = e.target.closest("button[data-sort]");
      if (!btn) return;
      var next = btn.getAttribute("data-sort");
      if (!MODES[next]) return;
      Array.prototype.forEach.call(toolbar.querySelectorAll("button[data-sort]"), function (b) {
        b.setAttribute("aria-pressed", b === btn ? "true" : "false");
      });
      writePref(next);
      applySort(list, next);
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
JS;
		wp_register_script( 'abh-comment-sort', false, array(), '1.0', true );
		wp_enqueue_script( 'abh-comment-sort' );
		wp_add_inline_script( 'abh-comment-sort', $js );
	},
	40
);
