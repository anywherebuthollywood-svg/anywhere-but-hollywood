<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Header / page movie search. Thin UI that searches TMDB, then creates or
 * finds the movie CPT via abh_ensure_movie_page_from_tmdb(). Replaces
 * Formidable form 6 in the header widget.
 */
function abh_movie_search_markup( $args = array() ) {
	$placeholder = isset( $args['placeholder'] ) ? (string) $args['placeholder'] : 'Search movies';
	$id          = isset( $args['id'] ) ? (string) $args['id'] : 'abh-movie-search';
	$ajax        = admin_url( 'admin-ajax.php' );
	$nonce       = wp_create_nonce( 'abh_ensure_movie' );
	$rest        = rest_url( 'abh/v1/search' );
	ob_start();
	?>
<form class="abh-movie-search" id="<?php echo esc_attr( $id ); ?>" role="search" data-ajax="<?php echo esc_url( $ajax ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-rest="<?php echo esc_url( $rest ); ?>">
	<div class="abh-movie-search-box">
		<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-q">Search movies</label>
		<input type="search" id="<?php echo esc_attr( $id ); ?>-q" name="q" placeholder="<?php echo esc_attr( $placeholder ); ?>" autocomplete="off" />
		<input type="hidden" name="tmdb_id" value="" />
		<button type="submit" class="abh-movie-search-submit">Search</button>
	</div>
	<ul class="abh-movie-search-results" hidden></ul>
</form>
	<?php
	return trim( ob_get_clean() );
}

function abh_movie_search_shortcode() {
	return abh_movie_search_markup();
}
add_shortcode( 'abh_movie_search', 'abh_movie_search_shortcode' );

class ABH_Movie_Search_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct(
			'abh_movie_search',
			'ABH Movie Search',
			array( 'description' => 'TMDB movie search that opens or creates a movie page.' )
		);
	}

	public function widget( $args, $instance ) {
		echo $args['before_widget'];
		echo abh_movie_search_markup();
		echo $args['after_widget'];
	}
}

add_action(
	'widgets_init',
	function () {
		register_widget( 'ABH_Movie_Search_Widget' );
	}
);

add_filter(
	'widget_display_callback',
	function ( $instance, $widget, $args ) {
		if ( ! is_object( $widget ) || $widget->id_base !== 'frm_show_form' ) {
			return $instance;
		}
		$form = isset( $instance['form'] ) ? (int) $instance['form'] : 0;
		if ( $form !== 6 && $form !== ( function_exists( 'abh_frm_form_id' ) ? (int) abh_frm_form_id( 'movie-details' ) : 6 ) ) {
			return $instance;
		}
		echo $args['before_widget'];
		echo abh_movie_search_markup();
		echo $args['after_widget'];
		return false;
	},
	5,
	3
);

add_action(
	'wp_enqueue_scripts',
	function () {
		$css = '
.abh-movie-search{position:relative;margin:0;padding:0;width:100%;}
.abh-movie-search-box{position:relative;display:flex;align-items:center;background:#fff;border:1px solid #c5d0d6;border-radius:999px!important;box-shadow:none;min-height:40px;height:40px;box-sizing:border-box;}
.abh-movie-search-box:focus-within{border-color:#2A4657;box-shadow:0 0 0 3px rgba(42,70,87,.12);}
.abh-movie-search input[type="search"]{flex:1 1 auto;min-width:0;background:transparent;border:0;border-radius:0;padding:0 88px 0 14px;font-size:14px;line-height:38px;height:38px;width:100%;color:#2A4657;font-weight:500;box-shadow:none;outline:none;margin:0;box-sizing:border-box;}
.abh-movie-search input[type="search"]::placeholder{color:#7a8b95;font-weight:500;opacity:1;}
.abh-movie-search-submit{position:absolute;right:5px;top:50%;transform:translateY(-50%);z-index:4;padding:0 12px!important;font-size:12px!important;line-height:26px!important;height:26px!important;border-radius:999px!important;margin:0!important;border:0!important;background:#2A4657!important;color:#fff!important;font-weight:700!important;cursor:pointer;box-shadow:none!important;}
.abh-movie-search-submit:hover,.abh-movie-search-submit:focus{background:#1f3442!important;filter:none;outline:none;}
.abh-movie-search-submit:disabled{opacity:.4;cursor:not-allowed;filter:none;}
.abh-movie-search-results{position:absolute;left:0;right:0;top:calc(100% + 4px);z-index:9999;margin:0;padding:6px 0;list-style:none;background:#fff;border:1px solid rgba(0,0,0,.12);border-radius:12px;box-shadow:0 12px 28px rgba(0,0,0,.18);max-height:340px;overflow:auto;}
.abh-movie-search-results li button{display:flex;align-items:center;gap:10px;width:100%;padding:8px 12px;border:0;background:transparent;text-align:left;cursor:pointer;color:#2A4657;}
.abh-movie-search-results li button:hover,.abh-movie-search-results li.is-active button{background:#f6f1e6;}
.abh-movie-search-results img{width:32px;height:48px;object-fit:cover;border-radius:3px;background:#1f3442;flex:0 0 32px;}
.abh-movie-search-results .abh-movie-search-meta{display:flex;flex-direction:column;gap:2px;min-width:0;}
.abh-movie-search-results .abh-movie-search-title{font-weight:700;font-size:13px;line-height:1.25;}
.abh-movie-search-results .abh-movie-search-year{font-size:12px;color:#6b7c86;}
.abh-movie-search-empty,.abh-movie-search-status{padding:10px 12px;font-size:13px;color:#6b7c86;}
';
		wp_register_style( 'abh-movie-search', false, array(), '1.4' );
		wp_enqueue_style( 'abh-movie-search' );
		wp_add_inline_style( 'abh-movie-search', $css );
	}
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() ) {
			return;
		}
		?>
<script>
(function () {
  function bindSearch(form) {
    if (!form || form.getAttribute("data-abh-bound")) return;
    form.setAttribute("data-abh-bound", "1");
    var input = form.querySelector('input[type="search"]');
    var hidden = form.querySelector('input[name="tmdb_id"]');
    var list = form.querySelector(".abh-movie-search-results");
    var submit = form.querySelector(".abh-movie-search-submit");
    var ajax = form.getAttribute("data-ajax") || "";
    var nonce = form.getAttribute("data-nonce") || "";
    var rest = form.getAttribute("data-rest") || "";
    var timer = null;
    var pending = "";
    var items = [];
    var active = -1;

    function hideList() {
      if (list) list.hidden = true;
      items = [];
      active = -1;
    }

    function showStatus(text) {
      if (!list) return;
      list.innerHTML = '<li class="abh-movie-search-status">' + text + "</li>";
      list.hidden = false;
    }

    function render(rows) {
      items = rows || [];
      active = -1;
      if (!list) return;
      if (!items.length) {
        list.innerHTML = '<li class="abh-movie-search-empty">No movies found.</li>';
        list.hidden = false;
        return;
      }
      list.innerHTML = items.map(function (row, i) {
        var title = (row.title || "Untitled").replace(/</g, "&lt;");
        var year = row.year ? String(row.year).replace(/</g, "&lt;") : "";
        var poster = row.poster_url ? '<img src="' + String(row.poster_url).replace(/"/g, "&quot;") + '" alt="">' : "";
        return '<li data-index="' + i + '"><button type="button">' + poster + '<span class="abh-movie-search-meta"><span class="abh-movie-search-title">' + title + '</span><span class="abh-movie-search-year">' + year + "</span></span></button></li>";
      }).join("");
      list.hidden = false;
    }

    function addToSharedLibrary(tmdbId) {
      var body = new URLSearchParams();
      body.set("action", "abh_shared_library_add");
      body.set("nonce", form.getAttribute("data-share-nonce") || "");
      body.set("tmdb_id", tmdbId);
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (data && data.success) {
          window.location.reload();
          return;
        }
        pending = "";
        if (submit) submit.disabled = false;
        showStatus(data && data.data && data.data.message ? data.data.message : "Could not add that movie.");
      }).catch(function () {
        pending = "";
        if (submit) submit.disabled = false;
        showStatus("Could not add that movie.");
      });
    }

    function ensureAndGo(tmdbId) {
      tmdbId = String(tmdbId || "").replace(/\D/g, "");
      if (!tmdbId || tmdbId === pending) return;
      pending = tmdbId;
      if (submit) submit.disabled = true;
      var body = new URLSearchParams();
      body.set("action", "abh_ensure_movie");
      body.set("nonce", nonce);
      body.set("tmdb_id", tmdbId);
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (data && data.success && data.data && form.getAttribute("data-share-add") === "1") {
          addToSharedLibrary(tmdbId);
          return;
        }
        if (data && data.success && data.data && data.data.url) {
          window.location.href = data.data.url;
          return;
        }
        pending = "";
        if (submit) submit.disabled = false;
        showStatus("Could not load that movie.");
      }).catch(function () {
        pending = "";
        if (submit) submit.disabled = false;
        showStatus("Could not load that movie.");
      });
    }

    function search(query) {
      query = (query || "").trim();
      if (query.length < 2) {
        hideList();
        return;
      }
      showStatus("Searching…");
      fetch(rest + (rest.indexOf("?") === -1 ? "?" : "&") + "query=" + encodeURIComponent(query), {
        credentials: "same-origin"
      }).then(function (res) { return res.json(); }).then(function (data) {
        if ((input.value || "").trim() !== query) return;
        render(Array.isArray(data) ? data : []);
      }).catch(function () {
        showStatus("Could not search movies.");
      });
    }

    function choose(index) {
      var row = items[index];
      if (!row) return;
      if (hidden) hidden.value = row.id;
      if (input) input.value = row.title + (row.year ? " (" + row.year + ")" : "");
      hideList();
      ensureAndGo(row.id);
    }

    if (input) {
      input.addEventListener("input", function () {
        if (hidden) hidden.value = "";
        if (submit) submit.disabled = !(input.value || "").trim();
        clearTimeout(timer);
        timer = setTimeout(function () { search(input.value); }, 250);
      });
      input.addEventListener("keydown", function (e) {
        if (!list || list.hidden) return;
        if (e.key === "ArrowDown") {
          e.preventDefault();
          active = Math.min(items.length - 1, active + 1);
        } else if (e.key === "ArrowUp") {
          e.preventDefault();
          active = Math.max(0, active - 1);
        } else if (e.key === "Enter" && active >= 0) {
          e.preventDefault();
          choose(active);
          return;
        } else if (e.key === "Escape") {
          hideList();
          return;
        } else {
          return;
        }
        Array.prototype.forEach.call(list.querySelectorAll("li[data-index]"), function (li, i) {
          li.classList.toggle("is-active", i === active);
        });
      });
    }
    if (list) {
      list.addEventListener("mousedown", function (e) {
        var li = e.target.closest("li[data-index]");
        if (!li) return;
        e.preventDefault();
        choose(parseInt(li.getAttribute("data-index"), 10));
      });
    }
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var tmdbId = hidden && hidden.value;
      if (tmdbId && /^\d+$/.test(tmdbId)) {
        ensureAndGo(tmdbId);
        return;
      }
      if (items.length) {
        choose(active >= 0 ? active : 0);
        return;
      }
      search(input ? input.value : "");
    });
    if (submit) submit.disabled = !(input && (input.value || "").trim());
    document.addEventListener("click", function (e) {
      if (!form.contains(e.target)) hideList();
    });
  }

  function bindAll() {
    document.querySelectorAll("form.abh-movie-search").forEach(bindSearch);
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bindAll);
  } else {
    bindAll();
  }
})();
</script>
		<?php
	},
	80
);
