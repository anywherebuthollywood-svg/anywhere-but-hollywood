<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * First-run guidance for new accounts.
 *
 * Three layers, each independently switchable through abh_onboarding_enabled():
 *
 *   library  First-run panel in place of an empty My Library. Not dismissible:
 *            it is a genuine empty state and disappears once a title is saved.
 *   movie    One-time nudge under Add to Library on a movie page, which is
 *            where signup lands anyone who arrived with movie intent.
 *   journal  One-time walkthrough of the fields inside the Add to Library
 *            modal. Rendered inside that dialog rather than as a separate
 *            overlay so it can never stack with #abh-login-prompt.
 *
 * Nothing here gates access. Guidance is shown to signed-in users with no
 * saved titles and stops on its own as soon as they start using the library.
 */

if ( ! function_exists( 'abh_onboarding_enabled' ) ) {
function abh_onboarding_enabled() {
	/**
	 * Filter the enabled onboarding layers.
	 *
	 * @param array $layers Map of layer slug => bool.
	 */
	return (array) apply_filters(
		'abh_onboarding_enabled',
		array(
			'library' => true,
			'movie'   => true,
			'journal' => true,
		)
	);
}
}

if ( ! function_exists( 'abh_onboarding_layer_enabled' ) ) {
function abh_onboarding_layer_enabled( $layer ) {
	$layers = abh_onboarding_enabled();
	return ! empty( $layers[ $layer ] );
}
}

if ( ! function_exists( 'abh_onboarding_seen' ) ) {
function abh_onboarding_seen( $flag, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 ) {
		return false;
	}
	return (string) get_user_meta( $user_id, 'abh_onboarding_' . sanitize_key( $flag ), true ) === '1';
}
}

if ( ! function_exists( 'abh_onboarding_mark_seen' ) ) {
function abh_onboarding_mark_seen( $flag, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 ) {
		return false;
	}
	update_user_meta( $user_id, 'abh_onboarding_' . sanitize_key( $flag ), '1' );
	return true;
}
}

/**
 * Saved-title count for the current user, ignoring search and watch filters.
 *
 * On a movie page there are no library query args in play, so
 * abh_library_entry_count() already reports the unfiltered total. This helper
 * exists to make that assumption explicit rather than implied.
 */
if ( ! function_exists( 'abh_onboarding_library_total' ) ) {
function abh_onboarding_library_total() {
	if ( ! is_user_logged_in() ) {
		return 0;
	}
	return function_exists( 'abh_library_entry_count' ) ? (int) abh_library_entry_count() : 0;
}
}

/**
 * Whether a library request is an unfiltered first visit to an empty shelf.
 */
if ( ! function_exists( 'abh_onboarding_should_show_library_first_run' ) ) {
function abh_onboarding_should_show_library_first_run( $data ) {
	if ( ! abh_onboarding_layer_enabled( 'library' ) || ! is_user_logged_in() ) {
		return false;
	}
	if ( abh_library_is_entry() ) {
		return false;
	}
	if ( function_exists( 'abh_library_search_query' ) && abh_library_search_query() !== '' ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_watched_filter' ) && abh_library_is_watched_filter() ) {
		return false;
	}
	if ( function_exists( 'abh_library_is_unwatched_filter' ) && abh_library_is_unwatched_filter() ) {
		return false;
	}
	if ( isset( $data['items'] ) && ! empty( $data['items'] ) ) {
		return false;
	}
	return true;
}
}

/**
 * URL of the page carrying [abh_movie_index].
 *
 * abh_movie_index_url() is built on get_permalink() for the *current* page, so
 * it is only valid once you are already on the index. That page id is not a
 * constant anywhere, so resolve it once by shortcode and cache the result.
 * A cached '-' means "searched, not found" so we do not re-query every view.
 */
if ( ! function_exists( 'abh_onboarding_movie_index_url' ) ) {
function abh_onboarding_movie_index_url() {
	$cached = get_transient( 'abh_onboarding_index_url' );
	if ( is_string( $cached ) ) {
		return $cached === '-' ? '' : $cached;
	}
	global $wpdb;
	$id  = $wpdb->get_var(
		"SELECT ID FROM {$wpdb->posts}
		WHERE post_status = 'publish'
			AND post_type = 'page'
			AND post_content LIKE '%[abh_movie_index%'
		ORDER BY ID ASC
		LIMIT 1"
	);
	$url = $id ? (string) get_permalink( (int) $id ) : '';
	set_transient( 'abh_onboarding_index_url', $url === '' ? '-' : $url, DAY_IN_SECONDS );
	return $url;
}
}

if ( ! function_exists( 'abh_onboarding_steps_markup' ) ) {
function abh_onboarding_steps_markup() {
	$verified = function_exists( 'abh_user_email_is_verified' ) && abh_user_email_is_verified( wp_get_current_user() );
	$html     = '<ol class="abh-onboarding-steps">';
	$html    .= '<li class="abh-onboarding-step' . ( $verified ? ' is-done' : '' ) . '">';
	$html    .= '<span class="abh-onboarding-step-text">Confirm your email</span>';
	if ( ! $verified ) {
		$html .= '<span class="abh-onboarding-step-hint">Check your inbox for the link we sent. You can still save films without it.</span>';
	}
	$html .= '</li>';
	$html .= '<li class="abh-onboarding-step"><span class="abh-onboarding-step-text">Find a film</span>';
	$html .= '<span class="abh-onboarding-step-hint">Search by title above, or browse the full list.</span></li>';
	$html .= '<li class="abh-onboarding-step"><span class="abh-onboarding-step-text">Save it with your own log</span>';
	$html .= '<span class="abh-onboarding-step-hint">Rate it, note what you thought, mark it watched, and record the date.</span></li>';
	$html .= '</ol>';
	return $html;
}
}

/**
 * Tier 1: the empty-library first-run panel.
 *
 * Carries a live copy of the movie search box so the next action is one
 * keystroke away rather than a navigation hunt. movie-search.php binds every
 * form.abh-movie-search in wp_footer, so this instance works unmodified.
 */
if ( ! function_exists( 'abh_library_first_run_markup' ) ) {
function abh_library_first_run_markup() {
	$search = function_exists( 'abh_movie_search_markup' )
		? abh_movie_search_markup(
			array(
				'id'          => 'abh-library-first-run-search',
				'placeholder' => 'Search for a film to save',
			)
		)
		: '';
	$index  = abh_onboarding_movie_index_url();

	$html  = '<div class="abh-onboarding abh-onboarding-library">';
	$html .= '<h2 class="abh-onboarding-title">Your library is empty</h2>';
	$html .= '<p class="abh-onboarding-lead">Save the films you watch and build a record of what you thought. Start by looking one up.</p>';
	if ( $search !== '' ) {
		$html .= '<div class="abh-onboarding-search">' . $search . '</div>';
	}
	if ( $index !== '' ) {
		$html .= '<p class="abh-onboarding-browse"><a href="' . esc_url( $index ) . '">Or browse every film on the site &rarr;</a></p>';
	}
	$html .= abh_onboarding_steps_markup();
	$html .= '</div>';
	return $html;
}
}

/**
 * Tier 1, signed-out variant. The library search form is already a login gate
 * (see isLibraryGate() in library-actions.php), so the same panel works for a
 * visitor: searching here is the first step of the signup funnel.
 */
if ( ! function_exists( 'abh_library_guest_first_run_markup' ) ) {
function abh_library_guest_first_run_markup() {
	if ( ! abh_onboarding_layer_enabled( 'library' ) ) {
		return '<p class="library-search-empty">Sign in to see your movie library.</p>';
	}
	$search = function_exists( 'abh_movie_search_markup' )
		? abh_movie_search_markup(
			array(
				'id'          => 'abh-library-first-run-search',
				'placeholder' => 'Search for a film',
			)
		)
		: '';
	$login   = wp_login_url( function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' ) );
	$index   = abh_onboarding_movie_index_url();

	$html  = '<div class="abh-onboarding abh-onboarding-library abh-onboarding-guest">';
	$html .= '<h2 class="abh-onboarding-title">Keep a library of what you watch</h2>';
	$html .= '<p class="abh-onboarding-lead">Ratings, notes, and viewing dates, all in one place. Create a free account and start saving films.</p>';
	if ( $search !== '' ) {
		$html .= '<div class="abh-onboarding-search">' . $search . '</div>';
	}
	$html .= '<p class="abh-onboarding-actions">';
	$html .= '<a class="abh-onboarding-cta" href="' . esc_url( $login ) . '">Sign in or join free</a>';
	if ( $index !== '' ) {
		$html .= '<a class="abh-onboarding-secondary" href="' . esc_url( $index ) . '">Browse every film</a>';
	}
	$html .= '</p>';
	$html .= '</div>';
	return $html;
}
}

/**
 * Tier 2: one-time nudge under Add to Library on a movie page.
 *
 * Movie pages are where signup lands anyone who arrived with movie intent
 * (abh_signup_landing_url() in register.php), so this is the one surface a new
 * account is guaranteed to see. Hidden once dismissed, or as soon as the
 * account has any saved title.
 */
if ( ! function_exists( 'abh_movie_onboarding_markup' ) ) {
function abh_movie_onboarding_markup() {
	if ( ! abh_onboarding_layer_enabled( 'movie' ) ) {
		return '';
	}
	if ( ! is_user_logged_in() || ! is_singular( 'movie' ) ) {
		return '';
	}
	if ( abh_onboarding_seen( 'movie' ) ) {
		return '';
	}
	if ( abh_onboarding_library_total() > 0 ) {
		return '';
	}
	$html  = '<div class="abh-onboarding abh-onboarding-movie" data-abh-onboarding="movie">';
	$html .= '<p class="abh-onboarding-movie-copy"><strong>New here?</strong> Add to Library keeps this film with your rating, notes, and the date you watched it.</p>';
	$html .= '<button type="button" class="abh-onboarding-dismiss" data-abh-onboarding-dismiss="movie" aria-label="Dismiss this tip">&times;</button>';
	$html .= '</div>';
	return $html;
}
}

/**
 * Tier 3: one-time walkthrough rendered inside the journal modal.
 *
 * Living inside #abh-library-journal-modal means it can never stack with
 * #abh-login-prompt, which is the dialog guests get instead. Members are the
 * only people who can open the journal modal, so a user-meta dismissal is
 * enough and follows them across browsers.
 */
if ( ! function_exists( 'abh_journal_intro_markup' ) ) {
function abh_journal_intro_markup() {
	if ( ! abh_onboarding_layer_enabled( 'journal' ) ) {
		return '';
	}
	if ( ! is_user_logged_in() || abh_onboarding_seen( 'journal' ) ) {
		return '';
	}
	if ( abh_onboarding_library_total() > 0 ) {
		// Existing accounts already know the form; the intro is for first saves.
		return '';
	}
	$html  = '<div class="abh-onboarding abh-journal-intro">';
	$html .= '<p class="abh-journal-intro-lead">This log is yours alone. Fill in as much or as little as you like.</p>';
	$html .= '<ul class="abh-journal-intro-list">';
	$html .= '<li><strong>Rating</strong> &mdash; your score out of five.</li>';
	$html .= '<li><strong>Watched</strong> &mdash; tick this to add a viewing date and format.</li>';
	$html .= '<li><strong>Notes</strong> &mdash; what you made of it. Optional.</li>';
	$html .= '</ul>';
	$html .= '</div>';
	return $html;
}
}

/**
 * Persist a dismissal. Returns false for unknown flags so the endpoint cannot
 * be used to write arbitrary user meta.
 */
if ( ! function_exists( 'abh_onboarding_valid_flag' ) ) {
function abh_onboarding_valid_flag( $flag ) {
	return in_array( $flag, array( 'movie', 'journal' ), true );
}
}

add_action(
	'wp_ajax_abh_onboarding_seen',
	function () {
		check_ajax_referer( 'abh_onboarding', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$flag = isset( $_POST['flag'] ) ? sanitize_key( wp_unslash( $_POST['flag'] ) ) : '';
		if ( ! abh_onboarding_valid_flag( $flag ) ) {
			wp_send_json_error( array( 'message' => 'Unknown flag.' ), 400 );
		}
		abh_onboarding_mark_seen( $flag );
		wp_send_json_success( array( 'flag' => $flag ) );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! abh_onboarding_enabled() ) {
			return;
		}
		$css  = '.abh-onboarding{box-sizing:border-box;width:100%;}';
		$css .= '.abh-onboarding-title{margin:0 0 .4rem;font-size:1.35rem;line-height:1.25;color:#2A4657;}';
		$css .= '.abh-onboarding-lead{margin:0 0 1rem;color:#5c6f7c;font-size:1rem;line-height:1.55;max-width:46ch;}';
		$css .= '.abh-library-first-run-wrap{display:block;}';
		$css .= '.abh-onboarding-library{max-width:640px;margin:0 auto;padding:1.75rem 1.25rem 1.5rem;border:1px solid #d7e0e6;border-radius:16px;background:#fff;}';
		$css .= '.abh-onboarding-search{margin:0 0 .85rem;}';
		$css .= '.abh-onboarding-browse{margin:0 0 1.25rem;font-size:.92rem;}';
		$css .= '.abh-onboarding-browse a{color:#a5874c;font-weight:700;text-decoration:underline;text-underline-offset:2px;}';
		$css .= '.abh-onboarding-steps{margin:0;padding:0;list-style:none;display:grid;gap:.7rem;}';
		$css .= '.abh-onboarding-step{position:relative;margin:0;padding:0 0 0 1.9rem;color:#304657;font-size:.94rem;line-height:1.45;}';
		$css .= '.abh-onboarding-step::before{content:"";position:absolute;left:0;top:.25rem;width:1.1rem;height:1.1rem;border:2px solid #c5d0d6;border-radius:50%;box-sizing:border-box;}';
		$css .= '.abh-onboarding-step.is-done::before{border-color:#2A4657;background:#2A4657;}';
		$css .= '.abh-onboarding-step.is-done::after{content:"";position:absolute;left:.34rem;top:.44rem;width:.42rem;height:.22rem;border-left:2px solid #fff;border-bottom:2px solid #fff;transform:rotate(-45deg);}';
		$css .= '.abh-onboarding-step-text{display:block;font-weight:650;}';
		$css .= '.abh-onboarding-step-hint{display:block;color:#6b7c86;font-size:.85rem;font-weight:400;margin-top:.1rem;}';
		$css .= '.abh-onboarding-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.85rem;margin:1.1rem 0 0;}';
		$css .= '.abh-onboarding-cta{display:inline-block;padding:.65rem 1.15rem;border:2px solid #B67818;border-radius:999px;background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%);color:#2A4657;font-weight:700;text-decoration:none;}';
		$css .= '.abh-onboarding-cta:hover,.abh-onboarding-cta:focus{background:linear-gradient(180deg,#FFE08A 0%,#F0B24A 100%);color:#2A4657;}';
		$css .= '.abh-onboarding-secondary{color:#a5874c;font-weight:700;text-decoration:underline;text-underline-offset:2px;}';

		/* Tier 2: movie-page nudge. */
		$css .= '.abh-onboarding-movie{position:relative;margin:12px 0 0;padding:.7rem 2.4rem .7rem .95rem;border:1px solid #e2d3ae;border-left:3px solid #C98C28;border-radius:10px;background:#fdf9ef;color:#304657;font-size:.92rem;line-height:1.5;}';
		$css .= '.abh-onboarding-movie-copy{margin:0;}';
		$css .= '.abh-onboarding-movie strong{font-weight:700;color:#2A4657;}';
		$css .= '.abh-onboarding-dismiss{position:absolute;top:.35rem;right:.4rem;width:2rem;height:2rem;padding:0;border:0;border-radius:50%;background:transparent;color:#8b9aa4;font-size:1.25rem;line-height:1;cursor:pointer;}';
		$css .= '.abh-onboarding-dismiss:hover,.abh-onboarding-dismiss:focus{background:rgba(42,70,87,.08);color:#2A4657;outline:none;}';

		/* Tier 3: journal-modal intro. */
		$css .= '.abh-journal-intro{margin:0 0 .25rem;padding:.8rem .95rem;border:1px solid #dbe4e9;border-radius:12px;background:#f6f9fb;color:#304657;font-size:.9rem;line-height:1.5;flex:0 0 auto;overflow-y:auto;}';
		$css .= '.abh-journal-intro-lead{margin:0 0 .5rem;font-weight:650;}';
		$css .= '.abh-journal-intro-list{margin:0;padding:0 0 0 1.05rem;display:grid;gap:.25rem;}';
		$css .= '.abh-journal-intro-list li{margin:0;}';
		$css .= '.abh-journal-intro-list strong{color:#2A4657;}';

		/* Dark mode, matching the html[data-abh-theme] hook used across the site. */
		$css .= 'html[data-abh-theme="dark"] .abh-onboarding-library{border-color:rgba(244,193,90,.16);background:#16202a;}';
		$css .= 'html[data-abh-theme="dark"] .abh-onboarding-title,html[data-abh-theme="dark"] .abh-onboarding-step-text{color:#e7eef3;}';
		$css .= 'html[data-abh-theme="dark"] .abh-onboarding-lead,html[data-abh-theme="dark"] .abh-onboarding-step,html[data-abh-theme="dark"] .abh-onboarding-step-hint{color:#c3d2dc;}';
		$css .= 'html[data-abh-theme="dark"] .abh-onboarding-step::before{border-color:rgba(195,210,220,.35);}';
		$css .= 'html[data-abh-theme="dark"] .abh-onboarding-movie{border-color:rgba(244,193,90,.22);border-left-color:#C98C28;background:#1b2632;color:#c3d2dc;}';
		$css .= 'html[data-abh-theme="dark"] .abh-onboarding-movie strong{color:#f0d9a6;}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-intro{border-color:rgba(244,193,90,.16);background:#16202a;color:#c3d2dc;}';
		$css .= 'html[data-abh-theme="dark"] .abh-journal-intro-lead,html[data-abh-theme="dark"] .abh-journal-intro-list strong{color:#e7eef3;}';

		wp_register_style( 'abh-onboarding', false, array(), '1.0' );
		wp_enqueue_style( 'abh-onboarding' );
		wp_add_inline_style( 'abh-onboarding', $css );
	}
);

add_action(
	'wp_footer',
	function () {
		$layers = abh_onboarding_enabled();
		$active = array();
		foreach ( array( 'movie', 'journal' ) as $flag ) {
			if ( ! empty( $layers[ $flag ] ) ) {
				$active[] = $flag;
			}
		}
		if ( ! $active ) {
			return;
		}
		$config = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'abh_onboarding' ),
			'flags' => $active,
		);
		?>
<script>
(function () {
  var config = <?php echo wp_json_encode( $config ); ?>;
  if (!config || !config.ajax) return;
  var sent = {};

  function markSeen(flag) {
    if (!flag || sent[flag] || config.flags.indexOf(flag) < 0) return;
    sent[flag] = true;
    var body = new URLSearchParams();
    body.set("action", "abh_onboarding_seen");
    body.set("nonce", config.nonce);
    body.set("flag", flag);
    try {
      fetch(config.ajax, { method: "POST", credentials: "same-origin", body: body });
    } catch (err) {
      // Guidance is cosmetic; a failed dismissal must never break the page.
      sent[flag] = false;
    }
  }

  function bind() {
    // Tier 2: the close button hides straight away and records the dismissal.
    document.addEventListener("click", function (e) {
      var btn = e.target && e.target.closest ? e.target.closest("[data-abh-onboarding-dismiss]") : null;
      if (!btn) return;
      e.preventDefault();
      var box = btn.closest("[data-abh-onboarding]");
      if (box) box.hidden = true;
      markSeen(btn.getAttribute("data-abh-onboarding-dismiss"));
    });

    // Tier 3: the journal modal is opened by library-actions.php, which owns its
    // own click handlers, so watch for the dialog becoming visible rather than
    // reaching into that closure. Opening it at all means the intro was read.
    var modal = document.getElementById("abh-library-journal-modal");
    var intro = modal ? modal.querySelector(".abh-journal-intro") : null;
    if (modal && intro && window.MutationObserver) {
      var observer = new MutationObserver(function () {
        if (modal.hidden) return;
        observer.disconnect();
        markSeen("journal");
      });
      observer.observe(modal, { attributes: true, attributeFilter: ["hidden"] });
    }
  }

  // The journal markup is printed at wp_footer priority 99, after this script,
  // so the lookup has to wait for the document to finish parsing.
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", bind);
  } else {
    bind();
  }
})();
</script>
		<?php
	},
	81
);

