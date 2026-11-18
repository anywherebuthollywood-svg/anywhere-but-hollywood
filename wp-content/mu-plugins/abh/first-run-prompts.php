<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ABH_FIRST_RUN_PROMPT_SLOTS', 30 );
define( 'ABH_FIRST_RUN_PROMPT_PICK', 3 );

function abh_first_run_prompt_defaults() {
	return array(
		'What\'s your favorite film featuring a forgotten 80s heartthrob?',
		'What\'s your favorite movie featuring an amorphous blob?',
		'What\'s the best film with a talking animal that isn\'t a cartoon?',
		'Name a movie you\'d watch solely because of its title.',
		'What\'s your favorite film that takes place almost entirely at night?',
		'What\'s a great movie about a heist that goes sideways?',
		'What\'s your favorite film featuring a sentient computer, robot, or machine?',
		'Name a movie you\'d recommend to someone who claims they "don\'t like old movies."',
		'What\'s your favorite film with a killer soundtrack and almost no plot?',
		'What\'s a movie where the setting is the main character?',
		'What\'s your favorite film that never leaves one building?',
		'Name a movie with a practical creature you still believe in.',
		'What\'s the best film about a doomed road trip?',
		'What\'s your favorite movie set in a diner, motel, or rest stop?',
		'Name a film you\'d watch for one single scene.',
		'What\'s your favorite movie that was a flop on release?',
		'What\'s a great film about people stuck together who shouldn\'t be?',
		'Name a movie with a title sequence you still think about.',
		'What\'s your favorite film shot in a city that isn\'t New York or L.A.?',
		'What\'s a movie where the villain is clearly having more fun?',
		'Name a film you\'d defend to anyone.',
		'What\'s your favorite movie about a job nobody wants?',
		'What\'s a great film that feels like a fever dream?',
		'Name a movie you first saw on late-night TV or a worn-out tape.',
		'What\'s your favorite film with a fake documentary frame?',
		'What\'s a movie that taught you a place you\'d never been?',
		'Name a film where the weather is a character.',
		'What\'s your favorite movie about a small-town secret?',
		'What\'s a great film with almost no dialogue?',
		'Name a movie you\'d put on for someone who only watches superhero films.',
	);
}

function abh_first_run_prompt_pool() {
	$defaults = abh_first_run_prompt_defaults();
	$stored   = get_option( 'abh_first_run_prompts', null );
	$out      = array();
	$i        = 0;
	if ( is_array( $stored ) ) {
		foreach ( $stored as $row ) {
			if ( $i >= ABH_FIRST_RUN_PROMPT_SLOTS ) {
				break;
			}
			$text = trim( wp_strip_all_tags( (string) $row ) );
			if ( $text !== '' ) {
				$out[] = $text;
			}
			$i++;
		}
	}
	if ( count( $out ) < ABH_FIRST_RUN_PROMPT_SLOTS ) {
		foreach ( $defaults as $question ) {
			if ( count( $out ) >= ABH_FIRST_RUN_PROMPT_SLOTS ) {
				break;
			}
			if ( ! in_array( $question, $out, true ) ) {
				$out[] = $question;
			}
		}
	}
	if ( $out ) {
		return $out;
	}
	return $defaults;
}

function abh_first_run_prompt_pick( $count = ABH_FIRST_RUN_PROMPT_PICK ) {
	$pool = abh_first_run_prompt_pool();
	if ( ! $pool ) {
		return array();
	}
	$count = min( (int) $count, count( $pool ) );
	if ( $count < 1 ) {
		return array();
	}
	$keys = array_keys( $pool );
	shuffle( $keys );
	$keys = array_slice( $keys, 0, $count );
	$out  = array();
	foreach ( $keys as $key ) {
		$out[] = $pool[ $key ];
	}
	return $out;
}

function abh_first_run_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( isset( $_POST['abh_first_run_save'] ) && check_admin_referer( 'abh_first_run_settings' ) ) {
		$raw  = isset( $_POST['abh_first_run_prompts'] ) ? wp_unslash( $_POST['abh_first_run_prompts'] ) : array();
		$save = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $row ) {
				if ( count( $save ) >= ABH_FIRST_RUN_PROMPT_SLOTS ) {
					break;
				}
				$save[] = sanitize_text_field( (string) $row );
			}
		}
		while ( count( $save ) < ABH_FIRST_RUN_PROMPT_SLOTS ) {
			$save[] = '';
		}
		update_option( 'abh_first_run_prompts', $save, false );
		echo '<div class="updated"><p>Saved.</p></div>';
	}
	$stored = get_option( 'abh_first_run_prompts', null );
	$values = array();
	for ( $i = 0; $i < ABH_FIRST_RUN_PROMPT_SLOTS; $i++ ) {
		if ( is_array( $stored ) && isset( $stored[ $i ] ) ) {
			$values[] = (string) $stored[ $i ];
		} else {
			$defaults = abh_first_run_prompt_defaults();
			$values[] = isset( $defaults[ $i ] ) ? $defaults[ $i ] : '';
		}
	}
	$action = function_exists( 'abh_settings_url' ) ? abh_settings_url( 'first-run' ) : admin_url( 'options-general.php?page=abh' );
	echo '<div class="wrap">';
	echo '<h1>First run</h1>';
	echo '<p>After signup, a new member is asked three of these at random, one at a time. A title they pick is searched on TMDB and saved to their library. They can skip a question or swap it for another. Blank rows are skipped.</p>';
	echo '<form method="post" action="' . esc_url( $action ) . '">';
	wp_nonce_field( 'abh_first_run_settings' );
	echo '<table class="form-table" role="presentation">';
	for ( $i = 0; $i < ABH_FIRST_RUN_PROMPT_SLOTS; $i++ ) {
		$n     = $i + 1;
		$label = 'Prompt ' . $n;
		echo '<tr><th scope="row"><label for="abh_first_run_prompt_' . $n . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<input id="abh_first_run_prompt_' . $n . '" name="abh_first_run_prompts[]" type="text" class="large-text" maxlength="200" value="' . esc_attr( $values[ $i ] ) . '" />';
		echo '</td></tr>';
	}
	echo '</table>';
	echo '<p><button type="submit" class="button button-primary" name="abh_first_run_save" value="1">Save</button></p>';
	echo '</form></div>';
}

function abh_library_prompt_hash( $text ) {
	return substr( sha1( (string) $text ), 0, 12 );
}

function abh_library_prompt_done_list( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 ) {
		return array();
	}
	$done = get_user_meta( $user_id, 'abh_library_prompt_done', true );
	return is_array( $done ) ? array_values( array_filter( array_map( 'strval', $done ) ) ) : array();
}

function abh_library_prompt_mark_done( $hash, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	$hash    = sanitize_key( (string) $hash );
	if ( $user_id < 1 || $hash === '' ) {
		return;
	}
	$done = abh_library_prompt_done_list( $user_id );
	if ( ! in_array( $hash, $done, true ) ) {
		$done[] = $hash;
		update_user_meta( $user_id, 'abh_library_prompt_done', $done );
	}
	$current = (string) get_user_meta( $user_id, 'abh_library_prompt_current', true );
	if ( $current === $hash ) {
		delete_user_meta( $user_id, 'abh_library_prompt_current' );
	}
}

function abh_library_ongoing_question( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 ) {
		return '';
	}
	$pool = abh_first_run_prompt_pool();
	if ( ! $pool ) {
		return '';
	}
	$by_hash = array();
	foreach ( $pool as $question ) {
		$by_hash[ abh_library_prompt_hash( $question ) ] = $question;
	}
	$done      = abh_library_prompt_done_list( $user_id );
	$available = array();
	foreach ( $by_hash as $hash => $question ) {
		if ( ! in_array( $hash, $done, true ) ) {
			$available[ $hash ] = $question;
		}
	}
	if ( ! $available ) {
		delete_user_meta( $user_id, 'abh_library_prompt_done' );
		$available = $by_hash;
	}
	$current = (string) get_user_meta( $user_id, 'abh_library_prompt_current', true );
	if ( $current !== '' && isset( $available[ $current ] ) ) {
		return $available[ $current ];
	}
	$keys = array_keys( $available );
	$pick = $keys[ array_rand( $keys ) ];
	update_user_meta( $user_id, 'abh_library_prompt_current', $pick );
	return $available[ $pick ];
}

function abh_library_prompt_card_markup( $question, $args = array() ) {
	$question = trim( (string) $question );
	if ( $question === '' ) {
		return '';
	}
	$id     = isset( $args['id'] ) ? (string) $args['id'] : 'abh-library-prompt-search';
	$search = function_exists( 'abh_movie_search_markup' )
		? abh_movie_search_markup(
			array(
				'id'           => $id,
				'placeholder'  => 'Type a title…',
				'combo'        => false,
				'mode'         => 'catalog',
				'save_library' => true,
				'save_watched' => true,
			)
		)
		: '';
	$html  = '<li class="abh-first-run-prompt">';
	$html .= '<p class="abh-first-run-q">' . esc_html( $question ) . '</p>';
	if ( $search !== '' ) {
		$html .= '<div class="abh-first-run-search">' . $search . '</div>';
	}
	$html .= '<p class="abh-first-run-saved" hidden></p>';
	$html .= '</li>';
	return $html;
}

function abh_signup_onboarding_markup( $mode = 'signup' ) {
	$pool = abh_first_run_prompt_pool();
	if ( ! $pool ) {
		return '';
	}
	$modal = ( $mode === 'modal' );
	$items = array();
	foreach ( $pool as $question ) {
		$items[] = array(
			'q' => $question,
			'h' => abh_library_prompt_hash( $question ),
		);
	}
	$first = $items[ array_rand( $items ) ];
	$max   = $modal ? 0 : min( (int) ABH_FIRST_RUN_PROMPT_PICK, count( $items ) );
	$lib   = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	$attr  = $modal ? 'data-abh-onboard="1"' : 'data-abh-signup="1"';
	$next  = $modal ? '' : $lib;
	$sid   = $modal ? 'abh-onboard-prompt-search' : 'abh-signup-prompt-search';
	$html  = '<div class="abh-signup-prompts' . ( $modal ? ' abh-onboard-prompts' : '' ) . '" ' . $attr . ' data-next="' . esc_url( $next ) . '" data-max="' . esc_attr( (string) $max ) . '" data-step="1" data-hash="' . esc_attr( $first['h'] ) . '">';
	$html .= '<script type="application/json" class="abh-signup-pool">' . wp_json_encode( $items, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';
	$html .= '<p class="abh-signup-step">' . ( $modal ? 'Question 1' : ( 'Question 1 of ' . (int) $max ) ) . '</p>';
	$html .= '<ol class="abh-first-run-prompts">';
	$html .= abh_library_prompt_card_markup( $first['q'], array( 'id' => $sid ) );
	$html .= '</ol>';
	$html .= '<p class="abh-first-run-actions">';
	$html .= '<button type="button" class="abh-library-prompt-skip">Skip</button>';
	if ( count( $items ) > 1 ) {
		$html .= '<button type="button" class="abh-library-prompt-swap">Another question</button>';
	}
	$html .= '</p>';
	$html .= '</div>';
	return $html;
}

function abh_library_ongoing_prompt_markup() {
	if ( ! is_user_logged_in() ) {
		return '';
	}
	if ( function_exists( 'abh_library_is_entry' ) && abh_library_is_entry() ) {
		return '';
	}
	if ( function_exists( 'abh_library_saved_title_count' ) && abh_library_saved_title_count() < 1 ) {
		return '';
	}
	$question = abh_library_ongoing_question();
	if ( $question === '' ) {
		return '';
	}
	$hash = abh_library_prompt_hash( $question );
	$html = '<div class="abh-library-prompt abh-library-prompt--ongoing" data-abh-first-run="1" data-abh-prompt="ongoing" data-prompt-hash="' . esc_attr( $hash ) . '" data-prompt-nonce="' . esc_attr( wp_create_nonce( 'abh_library_prompt' ) ) . '">';
	$html .= '<ol class="abh-first-run-prompts">';
	$html .= abh_library_prompt_card_markup( $question, array( 'id' => 'abh-library-prompt-search' ) );
	$html .= '</ol>';
	$html .= '<p class="abh-library-prompt-actions"><button type="button" class="abh-library-prompt-skip">Skip</button></p>';
	$html .= '</div>';
	return $html;
}

function abh_first_run_prompts_markup() {
	$prompts = abh_first_run_prompt_pick();
	if ( ! $prompts ) {
		return '';
	}
	$html  = '<div class="abh-library-first-run library-empty-guide" data-abh-first-run="1">';
	$html .= '<p class="abh-library-first-run-lead">Answer a few odd questions. Each title you pick is saved as watched.</p>';
	$html .= '<ol class="abh-first-run-prompts">';
	foreach ( $prompts as $i => $question ) {
		$html .= abh_library_prompt_card_markup(
			$question,
			array( 'id' => 'abh-first-run-search-' . ( $i + 1 ) )
		);
	}
	$html .= '</ol>';
	$html .= '<p class="abh-library-first-run-browse"><a href="' . esc_url( home_url( '/' ) ) . '">Or browse what\'s on now</a></p>';
	$html .= '</div>';
	return $html;
}

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || ! is_user_logged_in() ) {
			return;
		}
		?>
<script>
(function () {
  var root = document.querySelector("[data-abh-signup]");
  if (!root) return;
  var poolEl = root.querySelector(".abh-signup-pool");
  var pool = [];
  try {
    pool = poolEl ? JSON.parse(poolEl.textContent || "[]") : [];
  } catch (err) {
    pool = [];
  }
  if (!pool.length) return;
  var max = parseInt(root.getAttribute("data-max") || "3", 10) || 3;
  var step = parseInt(root.getAttribute("data-step") || "1", 10) || 1;
  var used = {};
  var nextUrl = root.getAttribute("data-next") || "/library/";
  var qEl = root.querySelector(".abh-first-run-q");
  var stepEl = root.querySelector(".abh-signup-step");
  var form = root.querySelector("form.abh-movie-search");
  var saved = root.querySelector(".abh-first-run-saved");
  var skip = root.querySelector(".abh-library-prompt-skip");
  var swap = root.querySelector(".abh-library-prompt-swap");

  function currentHash() {
    return root.getAttribute("data-hash") || "";
  }

  function itemByHash(hash) {
    var i;
    for (i = 0; i < pool.length; i++) {
      if (pool[i].h === hash) return pool[i];
    }
    return pool[0];
  }

  function unusedItems(except) {
    var out = [];
    var i;
    for (i = 0; i < pool.length; i++) {
      if (used[pool[i].h]) continue;
      if (except && pool[i].h === except) continue;
      out.push(pool[i]);
    }
    return out;
  }

  function pickItem(except) {
    var choices = unusedItems(except);
    if (!choices.length) {
      choices = pool.filter(function (row) { return row.h !== except; });
    }
    if (!choices.length) return itemByHash(except);
    return choices[Math.floor(Math.random() * choices.length)];
  }

  function resetSearch() {
    if (!form) return;
    var input = form.querySelector('input[type="search"]');
    var submit = form.querySelector(".abh-movie-search-submit");
    var tmdb = form.querySelector('input[name="tmdb_id"]');
    var list = form.querySelector(".abh-movie-search-results");
    if (input) {
      input.value = "";
      input.removeAttribute("readonly");
      input.disabled = false;
    }
    if (tmdb) tmdb.value = "";
    if (submit) submit.disabled = false;
    if (list) {
      list.hidden = true;
      list.innerHTML = "";
    }
    if (saved) {
      saved.hidden = true;
      saved.textContent = "";
    }
    var card = root.querySelector(".abh-first-run-prompt");
    if (card) card.classList.remove("is-saved");
  }

  function showItem(item, nextStep) {
    step = nextStep;
    root.setAttribute("data-step", String(step));
    root.setAttribute("data-hash", item.h);
    if (qEl) qEl.textContent = item.q;
    if (stepEl) stepEl.textContent = "Question " + step + " of " + max;
    resetSearch();
    if (swap) swap.hidden = unusedItems(item.h).length < 1 && pool.length < 2;
  }

  function finishOrNext() {
    used[currentHash()] = true;
    if (step >= max) {
      window.location.href = nextUrl;
      return;
    }
    showItem(pickItem(currentHash()), step + 1);
  }

  root.addEventListener("abh-library-pick", function (e) {
    var card = root.querySelector(".abh-first-run-prompt");
    if (card) card.classList.add("is-saved");
    if (saved) {
      saved.hidden = false;
      saved.textContent = "Saved as watched.";
    }
    window.setTimeout(finishOrNext, 450);
  });

  if (skip) {
    skip.addEventListener("click", function () {
      finishOrNext();
    });
  }
  if (swap) {
    swap.addEventListener("click", function () {
      var next = pickItem(currentHash());
      if (!next || next.h === currentHash()) return;
      showItem(next, step);
    });
  }
})();
</script>
		<?php
	},
	90
);

add_action(
	'wp_footer',
	function () {
		if ( is_admin() || ! is_user_logged_in() ) {
			return;
		}
		$inner = abh_signup_onboarding_markup( 'modal' );
		if ( $inner === '' ) {
			return;
		}
		$close = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'clear' ) : '&times;';
		echo '<style id="abh-onboard-modal-css">';
		echo '#abh-onboard-modal{position:fixed;inset:0;z-index:100091;display:flex;align-items:center;justify-content:center;padding:24px 16px;background:rgba(6,12,16,.84);overflow:auto;}';
		echo '#abh-onboard-modal[hidden]{display:none!important;}';
		echo '#abh-onboard-modal .abh-onboard-modal-card{position:relative;box-sizing:border-box;width:min(560px,100%);margin:0 auto;padding:28px 28px 22px;border:1px solid rgba(201,140,40,.5);border-radius:16px;background:#13202a;box-shadow:0 24px 64px rgba(0,0,0,.55);}';
		echo '#abh-onboard-modal .abh-onboard-modal-close{appearance:none;-webkit-appearance:none;position:absolute;top:12px;right:12px;z-index:30;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#eef4f8;font-size:0;line-height:0;cursor:pointer;}';
		echo '#abh-onboard-modal .abh-onboard-modal-close svg{display:block;width:16px;height:16px;}';
		echo '#abh-onboard-modal .abh-onboard-modal-close:hover,#abh-onboard-modal .abh-onboard-modal-close:focus-visible{background:#F4C15A;color:#1a2a35;outline:none;}';
		echo '#abh-onboard-modal .abh-onboard-title{margin:0 36px 8px 0;color:#eef4f8;font-size:1.15rem;font-weight:700;}';
		echo '#abh-onboard-modal .abh-signup-step{margin:0 0 14px;color:#9fb2bd;font-size:.88rem;}';
		echo '#abh-onboard-modal .abh-first-run-prompts{margin:0;padding:0;list-style:none;}';
		echo '#abh-onboard-modal .abh-first-run-prompt{margin:0;padding:14px 16px 16px;border:1px solid rgba(201,140,40,.35);border-radius:14px;background:rgba(15,23,30,.55);}';
		echo '#abh-onboard-modal .abh-first-run-q{margin:0 0 12px;color:#eef4f8;font-size:1.02rem;line-height:1.4;}';
		echo '#abh-onboard-modal .abh-first-run-actions{display:flex;flex-wrap:wrap;gap:10px;margin:16px 0 0;}';
		echo '#abh-onboard-modal .abh-library-prompt-skip,#abh-onboard-modal .abh-library-prompt-swap{appearance:none;background:none;border:0;padding:0;color:#C98C28;font:inherit;font-weight:700;cursor:pointer;}';
		echo '#abh-onboard-modal .abh-library-prompt-skip:hover,#abh-onboard-modal .abh-library-prompt-swap:hover{color:#F4C15A;}';
		echo 'body.abh-onboard-modal-open{overflow:hidden;}';
		echo '</style>';
		echo '<div id="abh-onboard-modal" hidden>';
		echo '<div class="abh-onboard-modal-card" role="dialog" aria-modal="true" tabindex="-1" aria-labelledby="abh-onboard-title">';
		echo '<button type="button" class="abh-onboard-modal-close" aria-label="' . esc_attr__( 'Close', 'abh' ) . '">' . $close . '</button>';
		echo '<h2 id="abh-onboard-title" class="abh-onboard-title">' . esc_html__( 'Questions', 'abh' ) . '</h2>';
		echo $inner;
		echo '</div></div>';
		?>
<script>
(function () {
  var modal = document.getElementById("abh-onboard-modal");
  if (!modal) return;
  var root = modal.querySelector("[data-abh-onboard]");
  function open() {
    modal.hidden = false;
    document.body.classList.add("abh-onboard-modal-open");
    var card = modal.querySelector(".abh-onboard-modal-card");
    if (card) card.focus();
  }
  function close() {
    modal.hidden = true;
    document.body.classList.remove("abh-onboard-modal-open");
  }
  document.addEventListener("click", function (e) {
    var btn = e.target.closest("[data-abh-open-onboard]");
    if (btn) {
      e.preventDefault();
      open();
      return;
    }
    if (e.target === modal || e.target.closest(".abh-onboard-modal-close")) {
      e.preventDefault();
      close();
    }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && !modal.hidden) close();
  });
  if (!root) return;
  var poolEl = root.querySelector(".abh-signup-pool");
  var pool = [];
  try {
    pool = poolEl ? JSON.parse(poolEl.textContent || "[]") : [];
  } catch (err) {
    pool = [];
  }
  if (!pool.length) return;
  var maxRaw = parseInt(root.getAttribute("data-max") || "0", 10);
  var unlimited = !(maxRaw > 0);
  var max = unlimited ? 0 : maxRaw;
  var step = parseInt(root.getAttribute("data-step") || "1", 10) || 1;
  var used = {};
  var qEl = root.querySelector(".abh-first-run-q");
  var stepEl = root.querySelector(".abh-signup-step");
  var form = root.querySelector("form.abh-movie-search");
  var saved = root.querySelector(".abh-first-run-saved");
  var skip = root.querySelector(".abh-library-prompt-skip");
  var swap = root.querySelector(".abh-library-prompt-swap");
  function currentHash() { return root.getAttribute("data-hash") || ""; }
  function itemByHash(hash) {
    var i;
    for (i = 0; i < pool.length; i++) {
      if (pool[i].h === hash) return pool[i];
    }
    return pool[0];
  }
  function unusedItems(except) {
    var out = [];
    var i;
    for (i = 0; i < pool.length; i++) {
      if (used[pool[i].h]) continue;
      if (except && pool[i].h === except) continue;
      out.push(pool[i]);
    }
    return out;
  }
  function pickItem(except) {
    var choices = unusedItems(except);
    if (!choices.length) {
      used = {};
      if (except) used[except] = true;
      choices = unusedItems(except);
    }
    if (!choices.length) return itemByHash(except);
    return choices[Math.floor(Math.random() * choices.length)];
  }
  function resetSearch() {
    if (!form) return;
    var input = form.querySelector('input[type="search"]');
    var submit = form.querySelector(".abh-movie-search-submit");
    var tmdb = form.querySelector('input[name="tmdb_id"]');
    var list = form.querySelector(".abh-movie-search-results");
    if (input) { input.value = ""; input.removeAttribute("readonly"); input.disabled = false; }
    if (tmdb) tmdb.value = "";
    if (submit) submit.disabled = false;
    if (list) { list.hidden = true; list.innerHTML = ""; }
    if (saved) { saved.hidden = true; saved.textContent = ""; }
    var card = root.querySelector(".abh-first-run-prompt");
    if (card) card.classList.remove("is-saved");
  }
  function showItem(item, nextStep) {
    step = nextStep;
    root.setAttribute("data-step", String(step));
    root.setAttribute("data-hash", item.h);
    if (qEl) qEl.textContent = item.q;
    if (stepEl) stepEl.textContent = unlimited ? ("Question " + step) : ("Question " + step + " of " + max);
    resetSearch();
    if (swap) swap.hidden = unusedItems(item.h).length < 1 && pool.length < 2;
  }
  function finishOrNext() {
    used[currentHash()] = true;
    if (!unlimited && step >= max) {
      close();
      return;
    }
    showItem(pickItem(currentHash()), step + 1);
  }
  root.addEventListener("abh-library-pick", function () {
    var card = root.querySelector(".abh-first-run-prompt");
    if (card) card.classList.add("is-saved");
    if (saved) { saved.hidden = false; saved.textContent = "Saved as watched."; }
    window.setTimeout(finishOrNext, 450);
  });
  if (skip) skip.addEventListener("click", finishOrNext);
  if (swap) {
    swap.addEventListener("click", function () {
      var next = pickItem(currentHash());
      if (!next || next.h === currentHash()) return;
      showItem(next, step);
    });
  }
})();
</script>
		<?php
	},
	91
);

add_action(
	'wp_ajax_abh_library_prompt_done',
	function () {
		check_ajax_referer( 'abh_library_prompt', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		abh_library_prompt_mark_done( isset( $_POST['hash'] ) ? wp_unslash( $_POST['hash'] ) : '' );
		wp_send_json_success();
	}
);
