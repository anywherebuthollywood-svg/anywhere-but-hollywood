<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Homepage surprise pick: a random live writeup, with a locked
 * "On my services" filter that saves streamers on the account.
 */

function abh_surprise_services() {
	return array(
		'netflix'    => array(
			'label' => 'Netflix',
			'names' => array( 'Netflix', 'Netflix basic with Ads', 'Netflix standard with Ads' ),
		),
		'prime'      => array(
			'label' => 'Prime Video',
			'names' => array( 'Amazon Prime Video', 'Amazon Prime Video with Ads', 'Amazon Prime Video Free with Ads' ),
		),
		'mubi'       => array(
			'label' => 'MUBI',
			'names' => array( 'MUBI' ),
		),
		'criterion'  => array(
			'label' => 'Criterion Channel',
			'names' => array( 'Criterion Channel', 'The Criterion Channel' ),
		),
		'max'        => array(
			'label' => 'Max',
			'names' => array( 'Max', 'HBO Max' ),
		),
		'hulu'       => array(
			'label' => 'Hulu',
			'names' => array( 'Hulu', 'Hulu with Ads' ),
		),
		'kanopy'     => array(
			'label' => 'Kanopy',
			'names' => array( 'Kanopy' ),
		),
		'shudder'    => array(
			'label' => 'Shudder',
			'names' => array( 'Shudder' ),
		),
		'tubi'       => array(
			'label' => 'Tubi',
			'names' => array( 'Tubi TV', 'Tubi' ),
		),
		'apple'      => array(
			'label' => 'Apple TV+',
			'names' => array( 'Apple TV Plus', 'Apple TV+' ),
		),
	);
}

function abh_surprise_slug_for_name( $name ) {
	$name = strtolower( trim( (string) $name ) );
	if ( $name === '' ) {
		return '';
	}
	foreach ( abh_surprise_services() as $slug => $svc ) {
		foreach ( $svc['names'] as $alias ) {
			if ( $name === strtolower( $alias ) ) {
				return $slug;
			}
		}
	}
	if ( strpos( $name, 'netflix' ) !== false ) {
		return 'netflix';
	}
	if ( strpos( $name, 'prime video' ) !== false || strpos( $name, 'amazon prime' ) !== false ) {
		return 'prime';
	}
	if ( strpos( $name, 'criterion' ) !== false ) {
		return 'criterion';
	}
	if ( $name === 'max' || strpos( $name, 'hbo max' ) !== false ) {
		return 'max';
	}
	if ( strpos( $name, 'apple tv+' ) !== false || strpos( $name, 'apple tv plus' ) !== false ) {
		return 'apple';
	}
	return '';
}

function abh_surprise_slugs_from_watch_data( $data ) {
	$slugs = array();
	if ( empty( $data['groups'] ) || ! is_array( $data['groups'] ) ) {
		return $slugs;
	}
	foreach ( $data['groups'] as $group ) {
		$label = isset( $group['label'] ) ? (string) $group['label'] : '';
		if ( ! in_array( $label, array( 'Stream', 'Free', 'With Ads' ), true ) ) {
			continue;
		}
		foreach ( (array) $group['providers'] as $provider ) {
			$slug = abh_surprise_slug_for_name( isset( $provider['name'] ) ? $provider['name'] : '' );
			if ( $slug !== '' ) {
				$slugs[] = $slug;
			}
		}
	}
	return array_values( array_unique( $slugs ) );
}

function abh_surprise_remember_slugs( $movie_id, $data ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return;
	}
	update_post_meta( $movie_id, 'abh_watch_stream_slugs', abh_surprise_slugs_from_watch_data( $data ) );
}

function abh_surprise_movie_slugs( $movie_id ) {
	$raw = get_post_meta( (int) $movie_id, 'abh_watch_stream_slugs', true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return array_values( array_filter( array_map( 'sanitize_key', $raw ) ) );
}

function abh_surprise_user_services( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $user_id < 1 ) {
		return array();
	}
	$raw     = get_user_meta( $user_id, 'abh_stream_services', true );
	$allowed = array_keys( abh_surprise_services() );
	$out     = array();
	foreach ( (array) $raw as $slug ) {
		$slug = sanitize_key( $slug );
		if ( in_array( $slug, $allowed, true ) ) {
			$out[] = $slug;
		}
	}
	return array_values( array_unique( $out ) );
}

function abh_surprise_pool_ids() {
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT p.ID FROM {$wpdb->posts} p
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			AND EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} e
				WHERE e.post_id = p.ID AND e.meta_key = %s AND e.meta_value <> ''
			)
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} d
				WHERE d.post_id = p.ID AND d.meta_key = %s AND d.meta_value = '1'
			)
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} h
				WHERE h.post_id = p.ID AND h.meta_key = %s AND h.meta_value+0 > %d
			)",
			'abh_editorial',
			'abh_writeup_draft',
			'abh_writeup_hold_until',
			time()
		)
	);
	return array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
}

function abh_surprise_refresh_slugs( $movie_id ) {
	$movie_id = (int) $movie_id;
	$tmdb     = function_exists( 'abh_tmdb_id_from_movie' ) ? abh_tmdb_id_from_movie( $movie_id ) : 0;
	if ( $tmdb < 1 || ! function_exists( 'abh_tmdb_watch_providers' ) ) {
		return array();
	}
	$data = abh_tmdb_watch_providers( (string) $tmdb, 'US' );
	abh_surprise_remember_slugs( $movie_id, $data );
	return array( $data, abh_surprise_movie_slugs( $movie_id ) );
}

function abh_surprise_pick_id( $exclude = array(), $want = array() ) {
	$pool = array_values( array_diff( abh_surprise_pool_ids(), array_map( 'intval', (array) $exclude ) ) );
	if ( ! $pool ) {
		return 0;
	}
	shuffle( $pool );
	if ( ! $want ) {
		return (int) $pool[0];
	}
	$unknown = array();
	foreach ( $pool as $id ) {
		$have = abh_surprise_movie_slugs( $id );
		if ( ! $have ) {
			$unknown[] = $id;
			continue;
		}
		if ( array_intersect( $want, $have ) ) {
			return $id;
		}
	}
	$tries = 0;
	foreach ( $unknown as $id ) {
		if ( $tries >= 8 ) {
			break;
		}
		$tries++;
		$refreshed = abh_surprise_refresh_slugs( $id );
		$have      = isset( $refreshed[1] ) ? $refreshed[1] : array();
		if ( array_intersect( $want, $have ) ) {
			return $id;
		}
	}
	return 0;
}

function abh_surprise_card_html( $movie_id, $note = '' ) {
	$movie_id = (int) $movie_id;
	$post     = get_post( $movie_id );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return '';
	}
	$title = function_exists( 'abh_movie_listing_title' ) ? abh_movie_listing_title( $movie_id ) : get_the_title( $movie_id );
	$year  = trim( (string) get_post_meta( $movie_id, 'cf_release_year', true ) );
	$url   = get_permalink( $movie_id );
	$img   = get_the_post_thumbnail_url( $movie_id, 'medium_large' );
	if ( ! $img ) {
		$img = (string) get_post_meta( $movie_id, 'cf_poster_url', true );
	}
	$tmdb = function_exists( 'abh_tmdb_id_from_movie' ) ? abh_tmdb_id_from_movie( $movie_id ) : 0;
	$data = array();
	if ( $tmdb && function_exists( 'abh_tmdb_watch_providers' ) ) {
		$data = abh_tmdb_watch_providers( (string) $tmdb, 'US' );
		abh_surprise_remember_slugs( $movie_id, $data );
	}
	$chips = array();
	foreach ( (array) ( isset( $data['groups'] ) ? $data['groups'] : array() ) as $group ) {
		$label = isset( $group['label'] ) ? (string) $group['label'] : '';
		if ( ! in_array( $label, array( 'Stream', 'Free', 'With Ads' ), true ) ) {
			continue;
		}
		foreach ( (array) $group['providers'] as $provider ) {
			$name = isset( $provider['name'] ) ? (string) $provider['name'] : '';
			if ( $name === '' ) {
				continue;
			}
			$short   = function_exists( 'abh_watch_provider_short_name' ) ? abh_watch_provider_short_name( $name ) : $name;
			$chips[] = $short;
		}
	}
	$chips = array_values( array_unique( $chips ) );
	$link  = ( ! empty( $data['link'] ) && is_string( $data['link'] ) ) ? $data['link'] : '';
	if ( $link === '' && function_exists( 'abh_justwatch_search_url' ) ) {
		$link = abh_justwatch_search_url( $title, $year );
	}

	$html  = '<article class="abh-surprise-card" data-id="' . esc_attr( (string) $movie_id ) . '">';
	if ( $img ) {
		$html .= '<a class="abh-surprise-poster" href="' . esc_url( $url ) . '"><img src="' . esc_url( $img ) . '" alt="" width="160" height="240" /></a>';
	}
	$html .= '<div class="abh-surprise-body">';
	if ( $note !== '' ) {
		$html .= '<p class="abh-surprise-note">' . esc_html( $note ) . '</p>';
	}
	$html .= '<p class="abh-surprise-kicker">A film you can start with</p>';
	$html .= '<h2 class="abh-surprise-title"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . ( $year !== '' ? ' <span>(' . esc_html( $year ) . ')</span>' : '' ) . '</a></h2>';
	if ( $chips ) {
		$html .= '<p class="abh-surprise-watch-label">Where to watch</p><ul class="abh-surprise-chips">';
		foreach ( array_slice( $chips, 0, 8 ) as $chip ) {
			$html .= '<li>' . esc_html( $chip ) . '</li>';
		}
		$html .= '</ul>';
	} else {
		$html .= '<p class="abh-surprise-empty">No US stream or free option listed right now.</p>';
	}
	$html .= '<p class="abh-surprise-links"><a href="' . esc_url( $url ) . '">Read the writeup</a>';
	if ( $link !== '' ) {
		$html .= ' <a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">JustWatch</a>';
	}
	$html .= '</p></div></article>';
	return $html;
}

function abh_surprise_css() {
	return '<style id="abh-surprise-css">
.abh-surprise{flex:0 0 100%;max-width:100%;width:100%;box-sizing:border-box;margin:0 0 1.5rem;padding:1.1rem 1.15rem 1.2rem;border:1px solid #d7dee2;border-radius:14px;background:#fbfcfd}
.abh-surprise-top{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.75rem 1rem;margin:0 0 .85rem}
.abh-surprise-intro{margin:0;flex:1 1 16rem;color:#2a4657}
.abh-surprise-intro strong{display:block;font-size:1.15rem;line-height:1.25;margin:0 0 .2rem}
.abh-surprise-intro span{display:block;color:#5b6f7a;font-size:.92rem;line-height:1.4}
.abh-surprise-actions{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.abh-surprise-actions .button,.abh-surprise-actions button{margin:0}
.abh-surprise-filter{position:relative}
.abh-surprise-filter-btn[aria-pressed="true"]{background:#2a4657;border-color:#2a4657;color:#fff}
.abh-surprise-lock{opacity:.85}
.abh-surprise-panel{position:absolute;right:0;top:calc(100% + 6px);z-index:20;width:min(22rem,calc(100vw - 2rem));padding:.85rem .9rem;border:1px solid #d7dee2;border-radius:12px;background:#fff;box-shadow:0 10px 24px rgba(0,0,0,.12)}
.abh-surprise-panel p{margin:0 0 .6rem;color:#5b6f7a;font-size:.88rem}
.abh-surprise-list{display:grid;grid-template-columns:1fr 1fr;gap:.35rem .75rem;margin:0 0 .75rem;padding:0;list-style:none}
.abh-surprise-list label{display:flex;align-items:center;gap:.4rem;margin:0;font-weight:600;color:#2a4657;font-size:.9rem}
.abh-surprise-card{display:grid;grid-template-columns:120px minmax(0,1fr);gap:1rem;align-items:start}
.abh-surprise-poster img{display:block;width:120px;height:180px;object-fit:cover;border-radius:10px;background:#e8eef1}
.abh-surprise-kicker,.abh-surprise-note{margin:0 0 .25rem;color:#b99266;font-size:.78rem;font-weight:700;letter-spacing:.03em;text-transform:uppercase}
.abh-surprise-title{margin:0 0 .55rem;font-size:1.35rem;line-height:1.2}
.abh-surprise-title a{color:#2a4657;text-decoration:none}
.abh-surprise-title span{color:#7b8c96;font-weight:600}
.abh-surprise-watch-label{margin:0 0 .3rem;color:#5b6f7a;font-size:.85rem}
.abh-surprise-chips{display:flex;flex-wrap:wrap;gap:.35rem;margin:0 0 .7rem;padding:0;list-style:none}
.abh-surprise-chips li{margin:0;padding:.2rem .55rem;border-radius:999px;background:#eef3f5;color:#2a4657;font-size:.8rem;font-weight:700}
.abh-surprise-empty,.abh-surprise-status{margin:0 0 .55rem;color:#5b6f7a}
.abh-surprise-links{margin:0;display:flex;flex-wrap:wrap;gap:.8rem}
.abh-surprise-links a{font-weight:700;color:#d48b1f}
@media(max-width:640px){.abh-surprise-card{grid-template-columns:1fr}.abh-surprise-poster img{width:100%;height:220px}.abh-surprise-panel{left:0;right:auto}}
</style>';
}

function abh_surprise_markup() {
	$logged   = is_user_logged_in();
	$mine     = $logged ? abh_surprise_user_services() : array();
	$nonce    = wp_create_nonce( 'abh_surprise' );
	$html     = '<section class="abh-surprise" id="abh-surprise" data-nonce="' . esc_attr( $nonce ) . '" data-logged="' . ( $logged ? '1' : '0' ) . '" data-has-services="' . ( $mine ? '1' : '0' ) . '">';
	$html    .= '<div class="abh-surprise-top">';
	$html    .= '<p class="abh-surprise-intro"><strong>Suggest a film</strong><span>A random live writeup, with US watch options when TMDB lists them.</span></p>';
	$html    .= '<div class="abh-surprise-actions">';
	$html    .= '<button type="button" class="button frm_submit abh-gold-hover" id="abh_surprise_pick">Suggest a film</button>';
	if ( $logged ) {
		$html .= '<div class="abh-surprise-filter">';
		$html .= '<button type="button" class="button abh-surprise-filter-btn" id="abh_surprise_filter" aria-pressed="' . ( $mine ? 'true' : 'false' ) . '">On my services</button>';
		$html .= '<button type="button" class="button" id="abh_surprise_edit" aria-expanded="false">Edit services</button>';
		$html .= '<div class="abh-surprise-panel" id="abh_surprise_panel" hidden>';
		$html .= '<p>We only suggest writeups that list one of these as a stream or free option.</p><ul class="abh-surprise-list">';
		foreach ( abh_surprise_services() as $slug => $svc ) {
			$html .= '<li><label><input type="checkbox" name="abh_surprise_svc[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $mine, true ), true, false ) . ' /> ' . esc_html( $svc['label'] ) . '</label></li>';
		}
		$html .= '</ul><button type="button" class="button button-primary" id="abh_surprise_save">Save services</button></div></div>';
	} else {
		$html .= '<button type="button" class="button abh-login-gate abh-surprise-lock" data-login-title="Filter by your services" data-login-copy="Tired of suggestions you cannot stream? Create a free account to filter this by Netflix, MUBI, Criterion Channel, Prime, and the other apps you already pay for.">On my services</button>';
	}
	$html .= '</div></div>';
	$html .= '<div id="abh_surprise_result"></div>';
	$html .= '<p class="abh-surprise-status" id="abh_surprise_status" hidden></p>';
	$html .= '</section>';
	return $html;
}

function abh_surprise_js() {
	return '<script>
(function(){
  var root=document.getElementById("abh-surprise");
  if(!root)return;
  var pick=document.getElementById("abh_surprise_pick");
  var filter=document.getElementById("abh_surprise_filter");
  var edit=document.getElementById("abh_surprise_edit");
  var panel=document.getElementById("abh_surprise_panel");
  var save=document.getElementById("abh_surprise_save");
  var result=document.getElementById("abh_surprise_result");
  var status=document.getElementById("abh_surprise_status");
  var seen=[];
  function setStatus(text){
    if(!status)return;
    status.hidden=!text;
    status.textContent=text||"";
  }
  function mineOn(){
    return !!(filter && filter.getAttribute("aria-pressed")==="true" && root.getAttribute("data-has-services")==="1");
  }
  function request(action, extra){
    var fd=new FormData();
    fd.append("action", action);
    fd.append("nonce", root.getAttribute("data-nonce")||"");
    if(extra){ Object.keys(extra).forEach(function(k){ fd.append(k, extra[k]); }); }
    return fetch((window.abhSurpriseAjax||window.ajaxurl||"/wp-admin/admin-ajax.php"), {method:"POST", body:fd, credentials:"same-origin"})
      .then(function(r){ return r.json(); });
  }
  function drawPick(){
    if(!pick)return;
    pick.disabled=true;
    setStatus("Picking a film…");
    request("abh_surprise_pick", {exclude:seen.join(","), mine: mineOn()?"1":"0"})
      .then(function(json){
        if(!json||!json.success){
          setStatus((json&&json.data&&json.data.message)||"Could not pick a film. Try again.");
          return;
        }
        if(result) result.innerHTML=json.data.html||"";
        if(json.data.id) seen.push(String(json.data.id));
        if(seen.length>8) seen=seen.slice(-8);
        setStatus(json.data.note||"");
      })
      .catch(function(){ setStatus("Could not pick a film. Try again."); })
      .then(function(){ pick.disabled=false; });
  }
  if(pick) pick.addEventListener("click", function(e){ e.preventDefault(); drawPick(); });
  if(filter) filter.addEventListener("click", function(){
    if(root.getAttribute("data-has-services")!=="1"){
      if(panel){ panel.hidden=false; if(edit) edit.setAttribute("aria-expanded","true"); }
      return;
    }
    var on=filter.getAttribute("aria-pressed")!=="true";
    filter.setAttribute("aria-pressed", on?"true":"false");
  });
  if(edit&&panel){
    edit.addEventListener("click", function(){
      var open=panel.hidden;
      panel.hidden=!open;
      edit.setAttribute("aria-expanded", open?"true":"false");
    });
  }
  if(save){
    save.addEventListener("click", function(){
      var boxes=root.querySelectorAll("input[name=\'abh_surprise_svc[]\']:checked");
      var vals=[];
      Array.prototype.forEach.call(boxes, function(box){ vals.push(box.value); });
      save.disabled=true;
      request("abh_surprise_save", {services:vals.join(",")})
        .then(function(json){
          if(!json||!json.success){
            setStatus((json&&json.data&&json.data.message)||"Could not save services.");
            return;
          }
          root.setAttribute("data-has-services", vals.length?"1":"0");
          if(filter) filter.setAttribute("aria-pressed", vals.length?"true":"false");
          if(panel) panel.hidden=true;
          if(edit) edit.setAttribute("aria-expanded","false");
          setStatus(vals.length?"Saved. The next suggestion will use those services.":"Saved. Suggestions are from the full writeup list.");
        })
        .catch(function(){ setStatus("Could not save services."); })
        .then(function(){ save.disabled=false; });
    });
  }
})();
</script>';
}

add_action(
	'wp_footer',
	function () {
		if ( ! function_exists( 'abh_home_is_writeup_listing' ) || ! abh_home_is_writeup_listing() ) {
			return;
		}
		echo '<script>window.abhSurpriseAjax=' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';</script>';
		echo abh_surprise_js();
	},
	40
);

add_action(
	'loop_start',
	function ( $query ) {
		if ( is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() ) {
			return;
		}
		if ( ! function_exists( 'abh_home_is_writeup_listing' ) || ! abh_home_is_writeup_listing() ) {
			return;
		}
		if ( ! empty( $GLOBALS['abh_surprise_printed'] ) ) {
			return;
		}
		$GLOBALS['abh_surprise_printed'] = true;
		echo abh_surprise_css();
		echo abh_surprise_markup();
	},
	5
);

add_action(
	'wp_ajax_abh_surprise_pick',
	'abh_surprise_ajax_pick'
);
add_action(
	'wp_ajax_nopriv_abh_surprise_pick',
	'abh_surprise_ajax_pick'
);

function abh_surprise_ajax_pick() {
	check_ajax_referer( 'abh_surprise', 'nonce' );
	$exclude = array();
	if ( isset( $_POST['exclude'] ) ) {
		$exclude = array_filter( array_map( 'intval', explode( ',', (string) wp_unslash( $_POST['exclude'] ) ) ) );
	}
	$want = array();
	$note = '';
	if ( is_user_logged_in() && isset( $_POST['mine'] ) && (string) wp_unslash( $_POST['mine'] ) === '1' ) {
		$want = abh_surprise_user_services();
	}
	$id = abh_surprise_pick_id( $exclude, $want );
	if ( $id < 1 && $want ) {
		$id   = abh_surprise_pick_id( $exclude, array() );
		$note = 'None of the live writeups list those services yet. Here is one from the full list.';
	}
	if ( $id < 1 ) {
		wp_send_json_error( array( 'message' => 'No live writeups to suggest right now.' ), 404 );
	}
	wp_send_json_success(
		array(
			'id'   => $id,
			'html' => abh_surprise_card_html( $id, $note ),
			'note' => $note,
		)
	);
}

add_action(
	'wp_ajax_abh_surprise_save',
	function () {
		check_ajax_referer( 'abh_surprise', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Sign in to save services.' ), 403 );
		}
		$allowed = array_keys( abh_surprise_services() );
		$raw     = isset( $_POST['services'] ) ? explode( ',', (string) wp_unslash( $_POST['services'] ) ) : array();
		$keep    = array();
		foreach ( $raw as $slug ) {
			$slug = sanitize_key( $slug );
			if ( in_array( $slug, $allowed, true ) ) {
				$keep[] = $slug;
			}
		}
		$keep = array_values( array_unique( $keep ) );
		if ( $keep ) {
			update_user_meta( get_current_user_id(), 'abh_stream_services', $keep );
		} else {
			delete_user_meta( get_current_user_id(), 'abh_stream_services' );
		}
		wp_send_json_success( array( 'services' => $keep ) );
	}
);
