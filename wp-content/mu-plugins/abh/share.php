<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Live permalink used on share buttons (not the local/staging host).
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_movie_share_url( $movie_id = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		$movie_id = (int) get_the_ID();
	}
	if ( $movie_id < 1 ) {
		return '';
	}
	if ( function_exists( 'abh_public_permalink' ) ) {
		$url = abh_public_permalink( $movie_id );
		if ( is_string( $url ) && $url !== '' ) {
			return $url;
		}
	}
	$link = get_permalink( $movie_id );
	return is_string( $link ) ? $link : '';
}

/**
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_movie_share_text( $movie_id = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		$movie_id = (int) get_the_ID();
	}
	$title = '';
	if ( function_exists( 'abh_movie_cf' ) && is_singular( 'movie' ) ) {
		$title = trim( (string) abh_movie_cf( 'movie_name' ) );
		$year  = trim( (string) abh_movie_cf( 'release_year' ) );
		if ( $title !== '' && $year !== '' ) {
			$title .= ' (' . $year . ')';
		}
	}
	if ( $title === '' && $movie_id > 0 ) {
		$title = get_the_title( $movie_id );
	}
	return is_string( $title ) ? $title : '';
}

/**
 * @return string
 */
function abh_movie_share_icon_facebook() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14 8h3V4h-3c-2.8 0-5 2.2-5 5v3H6v4h3v8h4v-8h3.2l.8-4H13V9c0-.6.4-1 1-1Z"/></svg>';
}

/**
 * @return string
 */
function abh_movie_share_icon_instagram() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 3h8a5 5 0 0 1 5 5v8a5 5 0 0 1-5 5H8a5 5 0 0 1-5-5V8a5 5 0 0 1 5-5Zm8 2H8a3 3 0 0 0-3 3v8a3 3 0 0 0 3 3h8a3 3 0 0 0 3-3V8a3 3 0 0 0-3-3Zm-4 2.8A4.2 4.2 0 1 1 7.8 12 4.2 4.2 0 0 1 12 7.8Zm0 2A2.2 2.2 0 1 0 14.2 12 2.2 2.2 0 0 0 12 9.8ZM17.1 6.6a1 1 0 1 1-1 1 1 1 0 0 1 1-1Z"/></svg>';
}

/**
 * @return string
 */
function abh_movie_share_icon_threads() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.6 11.3c-.2-3.1-1.9-4.9-4.8-4.9-3.4 0-5.6 2.5-5.6 6.3 0 3.7 2 6.2 5.5 6.2 1.9 0 3.4-.6 4.6-1.8l-1.2-1.3c-.8.8-1.9 1.2-3.3 1.2-2.3 0-3.6-1.5-3.6-4.3 0-.3 0-.6.1-.9 1.1 1.3 2.6 2 4.5 2 .3 0 .6 0 .9-.1.5 1.2.3 2.1-.7 2.6-.6.3-1.3.3-1.8 0-.4-.2-.6-.6-.6-1 0-.8.7-1.3 2.1-1.6 1.8-.4 3.8-1.1 4.3-3.4Zm-3.2 1.4c-1.4 0-2.6-.5-3.4-1.4.2-1.9 1.4-3.1 3.2-3.1 1.6 0 2.6.9 2.8 2.6-.8 1.2-1.6 1.9-2.6 1.9Z"/></svg>';
}

/**
 * @return string
 */
function abh_movie_share_icon_reddit() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M14.1 3.2 16.8 8c1 .1 1.9.5 2.6 1.1a2.3 2.3 0 1 1-1.1 4.3c0 2.8-2.7 5.1-6.3 5.1S5.7 16.2 5.7 13.4A2.3 2.3 0 1 1 4.6 9c.7-.6 1.6-1 2.6-1.1l2.7-4.8 3.2.1 1-.8Zm-2.1 8.3a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4Zm4 0a1.2 1.2 0 1 0 0 2.4 1.2 1.2 0 0 0 0-2.4ZM8.9 16.1c.8.7 1.9 1.1 3.1 1.1s2.3-.4 3.1-1.1l.9.9c-1 1-2.4 1.5-4 1.5s-3-.5-4-1.5l.9-.9Z"/></svg>';
}

/**
 * @return string
 */
function abh_movie_share_icon_email() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 6.5A2.5 2.5 0 0 1 5.5 4h13A2.5 2.5 0 0 1 21 6.5v11A2.5 2.5 0 0 1 18.5 20h-13A2.5 2.5 0 0 1 3 17.5v-11Zm2.3-.5 6.7 5 6.7-5H5.3Zm13.2 1.6-6.3 4.7a1.4 1.4 0 0 1-1.6 0L4.3 7.6V17.5c0 .3.2.5.5.5h14.4c.3 0 .5-.2.5-.5V7.6Z"/></svg>';
}

/**
 * @return string
 */
function abh_movie_share_icon_copy() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 4.8A2.8 2.8 0 0 1 10.8 2h7.4A2.8 2.8 0 0 1 21 4.8v7.4A2.8 2.8 0 0 1 18.2 15H16v2.2A2.8 2.8 0 0 1 13.2 20H5.8A2.8 2.8 0 0 1 3 17.2V9.8A2.8 2.8 0 0 1 5.8 7H8V4.8Zm2 2.2H5.8c-.4 0-.8.4-.8.8v7.4c0 .4.4.8.8.8h7.4c.4 0 .8-.4.8-.8V15H10.8A2.8 2.8 0 0 1 8 12.2V7Zm8.2-3h-7.4c-.4 0-.8.4-.8.8v7.4c0 .4.4.8.8.8h7.4c.4 0 .8-.4.8-.8V4.8c0-.4-.4-.8-.8-.8Z"/></svg>';
}

/**
 * @return string
 */
function abh_movie_share_icon_more() {
	return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M15.5 6.5a3 3 0 1 1-2.2 5l-3.1 1.8a3 3 0 1 1 0 2.4l3.1 1.8a3 3 0 1 1 .9-1.6l-3.1-1.8a3 3 0 0 1 0-.8l3.1-1.8a3 3 0 0 1 1.3-4.8Zm0 2a1 1 0 1 0 0 2 1 1 0 0 0 0-2ZM6.5 11a1 1 0 1 0 0 2 1 1 0 0 0 0-2Zm9 5.5a1 1 0 1 0 0 2 1 1 0 0 0 0-2Z"/></svg>';
}

/**
 * Share targets for a public URL. Instagram has no web share URL, so it copies the link.
 *
 * @param string $url  Absolute public URL.
 * @param string $text Share title.
 * @return array<int,array<string,string>>
 */
function abh_share_buttons( $url, $text = '' ) {
	$url  = is_string( $url ) ? trim( $url ) : '';
	$text = is_string( $text ) ? trim( $text ) : '';
	if ( $url === '' ) {
		return array();
	}
	$enc_url  = rawurlencode( $url );
	$enc_text = rawurlencode( $text !== '' ? $text : $url );
	return array(
		array(
			'id'    => 'facebook',
			'label' => 'Facebook',
			'tip'   => 'Share on Facebook',
			'href'  => 'https://www.facebook.com/sharer/sharer.php?u=' . $enc_url,
			'icon'  => abh_movie_share_icon_facebook(),
		),
		array(
			'id'    => 'instagram',
			'label' => 'Instagram',
			'tip'   => 'Copy link for Instagram',
			'copy'  => $url,
			'note'  => 'Link copied. Paste it in Instagram.',
			'icon'  => abh_movie_share_icon_instagram(),
		),
		array(
			'id'    => 'threads',
			'label' => 'Threads',
			'tip'   => 'Share on Threads',
			'href'  => 'https://www.threads.net/intent/post?text=' . rawurlencode( trim( $text . ' ' . $url ) ),
			'icon'  => abh_movie_share_icon_threads(),
		),
		array(
			'id'    => 'reddit',
			'label' => 'Reddit',
			'tip'   => 'Share on Reddit',
			'href'  => 'https://www.reddit.com/submit?url=' . $enc_url . '&title=' . $enc_text,
			'icon'  => abh_movie_share_icon_reddit(),
		),
		array(
			'id'    => 'email',
			'label' => 'Email',
			'tip'   => 'Share by email',
			'href'  => 'mailto:?subject=' . $enc_text . '&body=' . $enc_url,
			'icon'  => abh_movie_share_icon_email(),
		),
		array(
			'id'    => 'copy',
			'label' => 'Copy link',
			'tip'   => 'Copy link',
			'copy'  => $url,
			'note'  => 'Link copied.',
			'icon'  => abh_movie_share_icon_copy(),
		),
		array(
			'id'    => 'more',
			'label' => 'More',
			'tip'   => 'More sharing options',
			'share' => '1',
			'url'   => $url,
			'text'  => $text,
			'icon'  => abh_movie_share_icon_more(),
		),
	);
}

/**
 * Share targets for a movie page.
 *
 * @param int $movie_id Movie post ID.
 * @return array<int,array<string,string>>
 */
function abh_movie_share_buttons( $movie_id = 0 ) {
	return abh_share_buttons( abh_movie_share_url( $movie_id ), abh_movie_share_text( $movie_id ) );
}

/**
 * @param WP_User|int|null $user Profile owner.
 * @return string
 */
function abh_pinboard_share_url( $user = null ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		$user = wp_get_current_user();
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() || ! function_exists( 'abh_profile_url' ) ) {
		return '';
	}
	$url = abh_profile_url( $user );
	if ( function_exists( 'abh_public_url' ) ) {
		$live = abh_public_url( $url );
		if ( $live !== '' ) {
			return $live;
		}
	}
	return is_string( $url ) ? $url : '';
}

/**
 * @param WP_User|int|null $user Profile owner.
 * @return string
 */
function abh_pinboard_share_text( $user = null ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		$user = wp_get_current_user();
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
		return __( 'Pinboard on Anywhere But Hollywood', 'abh' );
	}
	$name = trim( (string) $user->display_name );
	if ( $name === '' ) {
		$name = (string) $user->user_nicename;
	}
	return sprintf(
		/* translators: %s: member display name */
		__( "%s's pinboard on Anywhere But Hollywood", 'abh' ),
		$name
	);
}

/**
 * First placed pin image for Open Graph (stills first, they unfurl landscape).
 *
 * @param WP_User|int|null $user Profile owner.
 * @return string
 */
function abh_pinboard_share_image( $user = null ) {
	if ( is_numeric( $user ) ) {
		$user = get_userdata( (int) $user );
	}
	if ( ! ( $user instanceof WP_User ) || ! $user->exists() || ! function_exists( 'abh_profile_collage_for_user' ) ) {
		return '';
	}
	$poster = '';
	$pins   = abh_profile_collage_for_user( $user->ID, false );
	if ( function_exists( 'abh_profile_collage_resolve' ) ) {
		$pins = abh_profile_collage_resolve( $user->ID, $pins );
	}
	foreach ( (array) $pins as $pin ) {
		if ( ! is_array( $pin ) || empty( $pin['placed'] ) ) {
			continue;
		}
		$src = isset( $pin['src'] ) ? (string) $pin['src'] : '';
		if ( $src === '' ) {
			continue;
		}
		if ( function_exists( 'abh_public_url' ) ) {
			$live = abh_public_url( $src );
			if ( $live !== '' ) {
				$src = $live;
			}
		}
		if ( isset( $pin['kind'] ) && $pin['kind'] === 'still' ) {
			return $src;
		}
		if ( $poster === '' ) {
			$poster = $src;
		}
	}
	return $poster;
}

/**
 * @param string $url     Absolute public URL.
 * @param string $text    Share title.
 * @param string $heading Screen-reader label.
 * @return string
 */
function abh_share_markup( $url, $text = '', $heading = '' ) {
	$url  = is_string( $url ) ? trim( $url ) : '';
	$text = is_string( $text ) ? trim( $text ) : '';
	$buttons = abh_share_buttons( $url, $text );
	if ( ! $buttons ) {
		return '';
	}
	if ( $heading === '' ) {
		$heading = __( 'Share this film', 'abh' );
	}
	$html  = '<details class="abh-movie-share" data-abh-share data-abh-share-url="' . esc_attr( $url ) . '" data-abh-share-text="' . esc_attr( $text ) . '">';
	$html .= '<summary class="abh-movie-share-toggle">';
	$html .= abh_movie_share_icon_more();
	$html .= '<span>Share</span></summary>';
	$html .= '<p class="abh-movie-share-label">' . esc_html( $heading ) . '</p>';
	$html .= '<ul class="abh-movie-share-list">';
	foreach ( $buttons as $btn ) {
		$id       = (string) $btn['id'];
		$label    = (string) $btn['label'];
		$icon     = (string) $btn['icon'];
		$tip      = isset( $btn['tip'] ) ? trim( (string) $btn['tip'] ) : '';
		$tip_attr = ( $tip !== '' ) ? ' data-tip="' . esc_attr( $tip ) . '"' : '';
		$html .= '<li>';
		if ( ! empty( $btn['copy'] ) ) {
			$html .= '<button type="button" class="abh-movie-share-btn abh-movie-share-' . esc_attr( $id ) . '"' . $tip_attr . ' data-abh-copy="' . esc_attr( $btn['copy'] ) . '" data-abh-copy-note="' . esc_attr( $btn['note'] ) . '">';
			$html .= $icon . '<span class="screen-reader-text">' . esc_html( $label ) . '</span></button>';
		} elseif ( ! empty( $btn['share'] ) ) {
			$html .= '<button type="button" class="abh-movie-share-btn abh-movie-share-more"' . $tip_attr . ' hidden data-abh-native-share data-abh-share-url="' . esc_attr( $btn['url'] ) . '" data-abh-share-text="' . esc_attr( $btn['text'] ) . '">';
			$html .= $icon . '<span class="screen-reader-text">' . esc_html( $label ) . '</span></button>';
		} else {
			$html .= '<a class="abh-movie-share-btn abh-movie-share-' . esc_attr( $id ) . '"' . $tip_attr . ' href="' . esc_url( $btn['href'] ) . '" target="_blank" rel="noopener noreferrer">';
			$html .= $icon . '<span class="screen-reader-text">' . esc_html( $label ) . '</span></a>';
		}
		$html .= '</li>';
	}
	$html .= '</ul>';
	$html .= '<p class="abh-movie-share-note" hidden></p>';
	$html .= '</details>';
	return $html;
}

/**
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_movie_share_markup( $movie_id = 0 ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		$movie_id = (int) get_the_ID();
	}
	return abh_share_markup( abh_movie_share_url( $movie_id ), abh_movie_share_text( $movie_id ), __( 'Share this film', 'abh' ) );
}

/**
 * @param WP_User|int|null $user Profile owner.
 * @return string
 */
function abh_pinboard_share_markup( $user = null ) {
	return abh_share_markup(
		abh_pinboard_share_url( $user ),
		abh_pinboard_share_text( $user ),
		__( 'Share this pinboard', 'abh' )
	);
}

function abh_share_assets_needed() {
	if ( is_singular( 'movie' ) ) {
		return true;
	}
	if ( function_exists( 'abh_library_is_pinboard_tab' ) && abh_library_is_pinboard_tab() ) {
		return true;
	}
	if ( function_exists( 'abh_profile_is_request' ) && abh_profile_is_request() ) {
		return true;
	}
	return false;
}

/**
 * Insert share buttons after the title or rating on a rendered movie page.
 *
 * @param string $content Movie page HTML.
 * @param string $share   Share markup.
 * @return string
 */
function abh_movie_share_inject( $content, $share ) {
	if ( $share === '' || strpos( $content, 'abh-movie-share' ) !== false ) {
		return $content;
	}
	if ( preg_match( '/<h1 class="movie-page-title">[\s\S]*?<\/h1>/', $content ) ) {
		return preg_replace(
			'/(<h1 class="movie-page-title">[\s\S]*?<\/h1>)/',
			'<div class="movie-page-heading">$1' . $share . '</div>',
			$content,
			1
		);
	}
	if ( preg_match( '/<div class="abh-library-actions[\s\S]*?<\/div>/', $content ) ) {
		return preg_replace( '/(<div class="abh-library-actions[\s\S]*?<\/div>)/', '$1' . $share, $content, 1 );
	}
	return $share . $content;
}

add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_singular( 'movie' ) || strpos( $content, 'abh-movie-share' ) !== false ) {
			return $content;
		}
		return abh_movie_share_inject( $content, abh_movie_share_markup( (int) get_the_ID() ) );
	},
	20
);

add_action(
	'wp_head',
	function () {
		if ( ! abh_share_assets_needed() ) {
			return;
		}
		echo '<style id="abh-movie-share">
.movie-page-heading{display:flex;align-items:center;justify-content:space-between;gap:16px 20px;flex-wrap:wrap;margin:0 0 .35rem;width:100%}
.movie-page-heading .movie-page-title{flex:1 1 14rem;min-width:0;width:auto;margin:0}
.movie-page-heading .abh-movie-share{flex:0 1 auto;margin:0;text-align:right}
.abh-movie-share{margin:0 0 1.1rem;text-align:left;position:relative}
.abh-movie-share-toggle{display:inline-flex;align-items:center;gap:8px;margin:0;padding:6px 14px 6px 10px;border:1px solid rgba(42,70,87,.38);border-radius:999px;background:#fff;color:#2A4657;font:inherit;font-size:.85rem;font-weight:700;line-height:1.2;cursor:pointer;list-style:none;box-shadow:0 2px 6px rgba(42,70,87,.12)}
.abh-movie-share-toggle::-webkit-details-marker{display:none}
.abh-movie-share-toggle::marker{content:"";display:none}
.abh-movie-share-toggle svg{width:16px;height:16px;display:block;flex:0 0 auto}
.abh-movie-share-toggle:hover,.abh-movie-share-toggle:focus-visible,.abh-movie-share[open] .abh-movie-share-toggle{background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%);border-color:#B67818;color:#2A4657;outline:none}
.abh-movie-share-label{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.abh-movie-share-list{display:flex;flex-wrap:wrap;justify-content:flex-start;align-items:center;gap:10px;margin:.65rem 0 0;padding:0;list-style:none}
.abh-movie-share-list li{margin:0;padding:0}
.abh-movie-share-btn{position:relative;display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;padding:0;border:1px solid rgba(42,70,87,.38);border-radius:999px;background:#fff;color:#2A4657;text-decoration:none;cursor:pointer;box-shadow:0 2px 6px rgba(42,70,87,.12)}
.abh-movie-share-btn svg{width:19px;height:19px;display:block}
.abh-movie-share-btn:hover,.abh-movie-share-btn:focus-visible{background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%);border-color:#B67818;color:#2A4657;outline:none}
.abh-movie-share-note{margin:.45rem 0 0;color:#2A4657;font-size:.85rem}
.abh-movie-share-note[hidden]{display:none!important}
html[data-abh-theme="dark"] .abh-movie-share-toggle,html[data-abh-theme="dark"] .abh-movie-share-btn{background:#243744;border-color:rgba(244,193,90,.45);color:#f4c15a;box-shadow:0 2px 8px rgba(0,0,0,.28)}
html[data-abh-theme="dark"] .abh-movie-share-toggle:hover,html[data-abh-theme="dark"] .abh-movie-share-toggle:focus-visible,html[data-abh-theme="dark"] .abh-movie-share[open] .abh-movie-share-toggle{background:#F4C15A;border-color:#B67818;color:#1b2a33}
.abh-movie-share-btn[data-tip]::after{content:attr(data-tip);position:absolute;top:calc(100% + 8px);left:50%;transform:translateX(-50%);padding:5px 9px;border-radius:6px;background:#2A4657;color:#fff;font-size:.75rem;font-weight:500;line-height:1.25;white-space:nowrap;pointer-events:none;box-shadow:0 4px 12px rgba(42,70,87,.22);opacity:0;visibility:hidden;transition:opacity .12s ease;z-index:6}
.abh-movie-share-btn[data-tip]:hover::after,.abh-movie-share-btn[data-tip]:focus-visible::after{opacity:1;visibility:visible}
html[data-abh-theme="dark"] .abh-movie-share-btn[data-tip]::after{background:#F4C15A;color:#1b2a33;box-shadow:0 4px 12px rgba(0,0,0,.35)}
@media (max-width:768px){.movie-page-heading{flex-direction:column;align-items:stretch;gap:10px}.movie-page-heading .movie-page-title{flex:none;width:100%}.movie-page-heading .abh-movie-share{width:100%;text-align:left;margin:0 0 .5rem}.movie-page-heading .abh-movie-share-list{justify-content:flex-start}.abh-movie-share{margin:0 0 .55rem}.abh-movie-share-list{flex-wrap:nowrap;gap:8px}.abh-movie-share-list li{flex:1 1 42px;min-width:0;max-width:42px}.abh-movie-share-list li:has(>[hidden]){display:none}.abh-movie-share-btn{width:100%;height:auto;aspect-ratio:1/1}.abh-movie-share-btn svg{width:45%;height:auto}}
.abh-pinboard-head-actions{display:flex;align-items:center;gap:10px;margin-left:auto;flex:0 0 auto;position:relative;z-index:8}
.abh-library-loop-head .abh-pinboard-head-actions .abh-mystuff-edit{margin-left:0}
.abh-library-loop-head .abh-movie-share,.abh-profile-actions .abh-movie-share{margin:0;text-align:left}
.abh-library-loop-head .abh-movie-share-list,.abh-profile-actions .abh-movie-share-list{position:absolute;right:0;z-index:9;margin:.45rem 0 0;padding:8px;border-radius:12px;background:#162129;border:1px solid rgba(244,193,90,.35);box-shadow:0 12px 28px rgba(0,0,0,.35);flex-wrap:nowrap}
.abh-library-loop-head .abh-movie-share-note,.abh-profile-actions .abh-movie-share-note{position:absolute;right:0;top:calc(100% + 4px);white-space:nowrap}
</style>' . "\n";
	},
	40
);

add_action(
	'wp_footer',
	function () {
		if ( ! abh_share_assets_needed() ) {
			return;
		}
		echo '<script id="abh-movie-share-js">
(function () {
  var boxes = document.querySelectorAll("[data-abh-share]");
  if (!boxes.length) return;
  function fallbackCopy(url) {
    var input = document.createElement("input");
    input.value = url;
    input.setAttribute("readonly", "");
    document.body.appendChild(input);
    input.select();
    try { document.execCommand("copy"); } catch (e) {}
    document.body.removeChild(input);
  }
  function bindShare(box) {
    var note = box.querySelector(".abh-movie-share-note");
    var more = box.querySelector("[data-abh-native-share]");
    var toggle = box.querySelector(".abh-movie-share-toggle");
    if (more && navigator.share) more.hidden = false;
    function sharePayload(el) {
      return {
        title: (el && el.getAttribute("data-abh-share-text")) || box.getAttribute("data-abh-share-text") || document.title,
        url: (el && el.getAttribute("data-abh-share-url")) || box.getAttribute("data-abh-share-url") || window.location.href
      };
    }
    function showNote(text) {
      if (!note) return;
      note.textContent = text;
      note.hidden = !text;
    }
    function copyLink(url, text) {
      showNote(text);
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).catch(function () {
          fallbackCopy(url);
        });
        return;
      }
      fallbackCopy(url);
    }
    if (toggle && navigator.share) {
      toggle.addEventListener("click", function (e) {
        e.preventDefault();
        box.open = false;
        navigator.share(sharePayload()).catch(function () {});
      });
    }
    function onCopyClick(e) {
      var copyBtn = e.target && e.target.closest ? e.target.closest("[data-abh-copy]") : null;
      if (!copyBtn || !box.contains(copyBtn)) return;
      e.preventDefault();
      e.stopPropagation();
      copyLink(copyBtn.getAttribute("data-abh-copy") || "", copyBtn.getAttribute("data-abh-copy-note") || "Link copied.");
    }
    Array.prototype.forEach.call(box.querySelectorAll("[data-abh-copy]"), function (btn) {
      btn.addEventListener("click", onCopyClick);
    });
    box.addEventListener("click", function (e) {
      if (e.target.closest("[data-abh-copy]")) {
        onCopyClick(e);
        return;
      }
      var shareBtn = e.target.closest("[data-abh-native-share]");
      if (shareBtn && navigator.share) {
        e.preventDefault();
        navigator.share(sharePayload(shareBtn)).catch(function () {});
      }
    });
  }
  Array.prototype.forEach.call(boxes, bindShare);
  document.addEventListener("click", function (e) {
    Array.prototype.forEach.call(boxes, function (box) {
      if (box.open && !box.contains(e.target)) box.open = false;
    });
  });
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape") return;
    Array.prototype.forEach.call(boxes, function (box) {
      if (box.open) box.open = false;
    });
  });
})();
</script>' . "\n";
	},
	40
);

/**
 * Copy-ready links for the outlets a person sends by hand.
 *
 * Facebook posts its own link into the first comment. Email and SMS are sent
 * by a human, so the tagged URL is handed over instead: the same movie page,
 * told apart by the landing counter as `email` and `sms`. Nothing sends here.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_movie_share_links_html( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 || ! function_exists( 'abh_movie_click_url' ) ) {
		return '';
	}
	$rows = array(
		'abh_share_email' => array( 'Email', abh_movie_click_url( $movie_id, 'email', 'share', 'email' ) ),
		'abh_share_sms'   => array( 'SMS', abh_movie_click_url( $movie_id, 'sms', 'share', 'sms' ) ),
	);
	$inner = '';
	foreach ( $rows as $id => $row ) {
		list( $label, $url ) = $row;
		if ( $url === '' ) {
			continue;
		}
		$inner .= '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></p>';
		$inner .= '<textarea id="' . esc_attr( $id ) . '" class="large-text code" rows="2" readonly>' . esc_textarea( $url ) . '</textarea>';
		$inner .= '<p><button type="button" class="button" data-abh-copy-from="' . esc_attr( $id ) . '">Copy ' . esc_html( $label ) . ' Link</button></p>';
	}
	if ( $inner === '' ) {
		return '';
	}
	$js = '(function(){var bs=document.querySelectorAll("[data-abh-copy-from]");'
		. 'for(var i=0;i<bs.length;i++){(function(b){var box=document.getElementById(b.getAttribute("data-abh-copy-from"));'
		. 'if(!box)return;var was=b.textContent;function done(){b.textContent="Copied";'
		. 'window.setTimeout(function(){b.textContent=was;},1500);}'
		. 'b.addEventListener("click",function(){if(navigator.clipboard&&navigator.clipboard.writeText){'
		. 'navigator.clipboard.writeText(box.value).then(done,function(){box.select();document.execCommand("copy");done();});'
		. '}else{box.select();document.execCommand("copy");done();}});})(bs[i]);}})();';
	return '<div class="abh-field abh-share-links">'
		. '<label>Links to send</label>'
		. $inner
		. '<p class="description">Tagged so the Landings column knows which outlet sent the reader — email reads as email, SMS as sms. Paste it into the email or the text. Nothing sends by itself.</p>'
		. '<script>' . $js . '</script>'
		. '</div>';
}

