<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Placeholder commenters wear a roster name (ABHguest001, ABHguest002, ...) and
// the roster is one entry per placeholder identity -- thousands of them on a
// site that has been syncing Facebook for years -- so it is cached whole and
// rebuilt only when the comment table changes.
define( 'ABH_FB_GUEST_CACHE_KEY', 'abh_fb_guest_names_v1' );
// A backstop for writes that skip the comment hooks, such as a direct import.
define( 'ABH_FB_GUEST_CACHE_TTL', 12 * HOUR_IN_SECONDS );
define( 'ABH_FB_GUEST_PREFIX', 'ABHguest' );

/**
 * Guests must register/sign in to comment. Website/URL field is unused.
 */
add_filter(
	'pre_option_comment_registration',
	function () {
		return '1';
	}
);

add_filter(
	'comment_form_default_fields',
	function ( $fields ) {
		unset( $fields['url'] );
		return $fields;
	}
);

add_filter(
	'comment_form_fields',
	function ( $fields ) {
		unset( $fields['url'] );
		return $fields;
	}
);

add_filter(
	'comment_form_defaults',
	function ( $defaults ) {
		$defaults['comment_field'] = preg_replace(
			'/\srows="\d+"/i',
			' rows="3"',
			(string) ( $defaults['comment_field'] ?? '' )
		);
		if ( is_singular( 'movie' ) ) {
			$defaults['title_reply']          = '';
			$defaults['title_reply_to']       = 'Replying to %s';
			$defaults['cancel_reply_link']    = 'Cancel';
			$defaults['label_submit']         = 'Post';
			$defaults['comment_notes_before'] = '';
			$defaults['comment_notes_after']  = '';
			$defaults['class_form']           = trim( ( $defaults['class_form'] ?? 'comment-form' ) . ' abh-comment-form' );
			$defaults['class_container']      = trim( ( $defaults['class_container'] ?? 'comment-respond' ) . ' abh-comment-respond' );
			$prompt = ( function_exists( 'abh_movie_is_catalog' ) && abh_movie_is_catalog( get_the_ID() ) && ! get_comments_number() )
				? 'What should people know about this movie?'
				: 'What did you think?';
			$defaults['comment_field']        = '<p class="comment-form-comment"><label class="abh-visually-hidden" for="comment">Comment</label><textarea id="comment" name="comment" cols="45" rows="3" maxlength="65525" required placeholder="' . esc_attr( $prompt ) . '"></textarea></p>';
			if ( is_user_logged_in() ) {
				$user = wp_get_current_user();
				$defaults['logged_in_as'] = '<p class="logged-in-as abh-composer-who">'
					. '<span class="abh-composer-avatar">' . abh_logged_in_avatar_html( 40 ) . '</span>'
					. '<span class="abh-visually-hidden">Posting as ' . esc_html( $user->display_name ) . '</span>'
					. '</p>';
			}
		}

		if ( ! is_user_logged_in() ) {
			$here = get_permalink();
			if ( ! $here && ! empty( $_SERVER['REQUEST_URI'] ) ) {
				$here = home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			}
			$login    = wp_login_url( $here );
			$register = get_permalink( 2112 );
			$register = $register
				? add_query_arg( 'redirect_to', rawurlencode( $here ), $register )
				: add_query_arg( 'redirect_to', rawurlencode( $here ), wp_registration_url() );
			$google = function_exists( 'abh_google_button' ) ? abh_google_button( $here ) : '';

			$html  = '<div class="abh-comment-login">';
			$html .= '<p class="abh-comment-login-copy">People are talking about this one. <a href="' . esc_url( $register ) . '">Join free</a> to add your voice.</p>';
			if ( $google !== '' ) {
				$html .= '<div class="abh-comment-login-social">' . $google . '</div>';
				$html .= '<p class="abh-comment-login-divider">or</p>';
			}
			$html .= '<p class="abh-comment-login-links">';
			$html .= '<a class="abh-submit button" href="' . esc_url( $login ) . '">Sign in with email</a> ';
			$html .= '<a class="abh-comment-login-register" href="' . esc_url( $register ) . '">Create account</a>';
			$html .= '</p></div>';
			$defaults['must_log_in'] = $html;
		}

		return $defaults;
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( is_user_logged_in() || ! is_singular() ) {
			return;
		}
		$css  = '.comment-form-url{display:none!important}';
		$css .= '.abh-comment-login{max-width:22rem;margin:0 0 1rem;padding:.85rem .95rem;border:1px solid #d5dee3;border-radius:10px;background:#f7f9fa}';
		$css .= '.abh-comment-login-copy{margin:0 0 .7rem;color:#304657;font-weight:600;font-size:.95rem}';
		$css .= '.abh-comment-login-social{margin:0 0 .45rem}';
		$css .= '.abh-comment-login-social .nsl-container{margin:0}';
		$css .= '.abh-comment-login-social .nsl-button{width:100%;box-sizing:border-box}';
		$css .= '.abh-comment-login-divider{margin:.2rem 0 .55rem;color:#5c6f7c;font-size:.85rem;text-align:center}';
		$css .= '.abh-comment-login-links{display:flex;flex-wrap:wrap;gap:.5rem .75rem;align-items:center;margin:0}';
		$css .= '.abh-comment-login-links a.button{margin:0}';
		$css .= '.abh-comment-login-register{color:#a5874c;font-weight:600;text-decoration:underline;text-underline-offset:2px}';
		wp_register_style( 'abh-comment-login', false, array(), '1.1' );
		wp_enqueue_style( 'abh-comment-login' );
		wp_add_inline_style( 'abh-comment-login', $css );
	}
);

function abh_comment_is_facebook( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || is_wp_error( $comment ) ) {
		return false;
	}
	if ( get_comment_meta( (int) $comment->comment_ID, 'abh_fb_comment_id', true ) ) {
		return true;
	}
	return (string) $comment->comment_agent === 'abh-facebook-sync';
}

/**
 * Hex suffix from a raw Facebook placeholder author name, or ''.
 *
 * An unresolved Facebook commenter is stored as `fb` plus eight hex characters;
 * the older `fbuser<hex>` and `Facebook user <hex>` spellings are still in the
 * table. The hex is the identity -- the avatar palette, the commenter's place in
 * the guest roster -- while ABHguest names are what readers see.
 *
 * @param string $author
 * @return string
 */
function abh_fb_placeholder_hex( $author ) {
	$author = trim( (string) $author );
	if ( preg_match( '/^fbuser([a-f0-9]{8})$/i', $author, $m ) ) {
		return strtolower( $m[1] );
	}
	if ( preg_match( '/^fb([a-f0-9]{8})$/i', $author, $m ) ) {
		return strtolower( $m[1] );
	}
	if ( preg_match( '/^Facebook user\s+([a-f0-9]{8})$/i', $author, $m ) ) {
		return strtolower( $m[1] );
	}
	return '';
}

/**
 * Roster position carried by an ABHguest name, or 0.
 *
 * @param string $author
 * @return int
 */
function abh_fb_guest_position( $author ) {
	if ( preg_match( '/^' . preg_quote( ABH_FB_GUEST_PREFIX, '/' ) . '0*([0-9]+)$/i', trim( (string) $author ), $m ) ) {
		return (int) $m[1];
	}
	return 0;
}

/**
 * Placeholder identity => roster position, oldest identity first.
 *
 * Positions follow the order each identity's first comment arrived, so the
 * roster only ever grows: a new commenter joins at the end and no guest already
 * named is renumbered. Trashed comments keep their place, because deleting one
 * would otherwise shift every later name by one.
 *
 * @param bool $reset Drop the cache and rebuild, for a comment write.
 * @return array<string,int>
 */
function abh_fb_guest_roster( $reset = false ) {
	static $roster = null;
	if ( $reset ) {
		$roster = null;
		delete_transient( ABH_FB_GUEST_CACHE_KEY );
	}
	if ( is_array( $roster ) ) {
		return $roster;
	}
	$cached = get_transient( ABH_FB_GUEST_CACHE_KEY );
	if ( is_array( $cached ) ) {
		$roster = $cached;
		return $roster;
	}
	global $wpdb;
	$roster = array();
	$rows   = $wpdb->get_results(
		"SELECT comment_author, MIN(comment_ID) AS first_comment
		FROM {$wpdb->comments}
		WHERE comment_author LIKE 'fb%' OR comment_author LIKE 'Facebook user%'
		GROUP BY comment_author
		ORDER BY first_comment ASC",
		ARRAY_A
	);
	foreach ( (array) $rows as $row ) {
		$hex = abh_fb_placeholder_hex( (string) $row['comment_author'] );
		if ( $hex === '' || isset( $roster[ $hex ] ) ) {
			continue;
		}
		$roster[ $hex ] = count( $roster ) + 1;
	}
	set_transient( ABH_FB_GUEST_CACHE_KEY, $roster, ABH_FB_GUEST_CACHE_TTL );
	return $roster;
}

/**
 * Drop the roster after a comment is written, so the next reader meets a
 * numbered guest rather than a nameless one.
 *
 * @return void
 */
function abh_fb_guest_roster_flush() {
	abh_fb_guest_roster( true );
}
add_action( 'wp_insert_comment', 'abh_fb_guest_roster_flush' );
add_action( 'edit_comment', 'abh_fb_guest_roster_flush' );
add_action( 'deleted_comment', 'abh_fb_guest_roster_flush' );

/**
 * Name a placeholder identity wears on the site: ABHguest001, ABHguest002, ...
 *
 * @param string $hex Placeholder identity.
 * @return string
 */
function abh_fb_guest_name( $hex ) {
	$hex    = strtolower( trim( (string) $hex ) );
	$roster = abh_fb_guest_roster();
	if ( $hex === '' || ! isset( $roster[ $hex ] ) ) {
		return ABH_FB_GUEST_PREFIX;
	}
	return ABH_FB_GUEST_PREFIX . sprintf( '%03d', (int) $roster[ $hex ] );
}

/**
 * Placeholder identity from a comment author string, or ''.
 *
 * Reads both the stored id (`fb` + hex) and the ABHguest name the site shows, so
 * a comment keeps its place in the roster whichever spelling it is read from.
 *
 * @param string $author
 * @return string
 */
function abh_fb_placeholder_author_id( $author ) {
	$hex = abh_fb_placeholder_hex( $author );
	if ( $hex !== '' ) {
		return $hex;
	}
	$position = abh_fb_guest_position( $author );
	if ( $position < 1 ) {
		return '';
	}
	return abh_fb_guest_hex_at( $position );
}

/**
 * Placeholder identity holding a roster position, or ''.
 *
 * PHP turns an all-digit array key into an int, and 151 of the identities in the
 * live table are all digits, so this lookup casts the key rather than asking
 * is_string() for it. Without the cast those guests resolve to '' and lose their
 * avatar seed and their Facebook link even though their name still renders.
 *
 * @param int $position Roster position.
 * @return string
 */
function abh_fb_guest_hex_at( $position ) {
	static $by_position = null;
	if ( $by_position === null ) {
		$by_position = array();
		foreach ( abh_fb_guest_roster() as $hex => $slot ) {
			$by_position[ (int) $slot ] = (string) $hex;
		}
	}
	$position = (int) $position;
	return isset( $by_position[ $position ] ) ? $by_position[ $position ] : '';
}

function abh_comment_avatar_seed( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || is_wp_error( $comment ) ) {
		return '';
	}
	$from = (string) get_comment_meta( (int) $comment->comment_ID, 'abh_fb_from_id', true );
	if ( $from !== '' ) {
		return 'u:' . $from;
	}
	$fb = (string) get_comment_meta( (int) $comment->comment_ID, 'abh_fb_comment_id', true );
	if ( $fb !== '' ) {
		return 'c:' . $fb;
	}
	$author = (string) $comment->comment_author;
	$hex    = abh_fb_placeholder_author_id( $author );
	if ( $hex !== '' ) {
		return 'a:' . $hex;
	}
	return 'id:' . (int) $comment->comment_ID;
}

function abh_movie_avatar_palette() {
	return array(
		array( '#1c3a4a', '#d4a017' ),
		array( '#3b1f2b', '#e8c27a' ),
		array( '#24352b', '#c4a35a' ),
		array( '#2a2540', '#9eb7c8' ),
		array( '#4a2c14', '#f0d7a0' ),
		array( '#16353f', '#7eb8a8' ),
		array( '#3a2218', '#d98b4a' ),
		array( '#1f2f44', '#b8c5d6' ),
		array( '#2e3a22', '#c9b27c' ),
		array( '#402028', '#e0a878' ),
		array( '#22343c', '#8fafbf' ),
		array( '#352818', '#dfc07a' ),
	);
}

function abh_movie_avatar_svg( $seed, $size = 96 ) {
	$size = max( 32, min( 256, (int) $size ) );
	$hash = md5( (string) $seed );
	$n    = hexdec( substr( $hash, 0, 8 ) );
	$pal  = abh_movie_avatar_palette();
	$pair = $pal[ $n % count( $pal ) ];
	$bg   = $pair[0];
	$fg   = $pair[1];
	$kind = $n % 8;
	$icon = '';
	switch ( $kind ) {
		case 0: // film reel
			$icon = '<circle cx="48" cy="48" r="22" fill="none" stroke="' . $fg . '" stroke-width="5"/>'
				. '<circle cx="48" cy="48" r="7" fill="' . $fg . '"/>'
				. '<circle cx="48" cy="30" r="4" fill="' . $bg . '" stroke="' . $fg . '" stroke-width="2"/>'
				. '<circle cx="48" cy="66" r="4" fill="' . $bg . '" stroke="' . $fg . '" stroke-width="2"/>'
				. '<circle cx="30" cy="48" r="4" fill="' . $bg . '" stroke="' . $fg . '" stroke-width="2"/>'
				. '<circle cx="66" cy="48" r="4" fill="' . $bg . '" stroke="' . $fg . '" stroke-width="2"/>';
			break;
		case 1: // clapperboard
			$icon = '<rect x="22" y="38" width="52" height="34" rx="3" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<path d="M22 38 L34 22 H74 L62 38 Z" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<path d="M30 30 L38 22 M42 30 L50 22 M54 30 L62 22" stroke="' . $fg . '" stroke-width="3"/>'
				. '<line x1="30" y1="50" x2="66" y2="50" stroke="' . $fg . '" stroke-width="3"/>'
				. '<line x1="30" y1="60" x2="58" y2="60" stroke="' . $fg . '" stroke-width="3"/>';
			break;
		case 2: // ticket
			$icon = '<path d="M20 36 h40 a8 8 0 0 1 0 24 H20 a8 8 0 0 1 0-24 z" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<line x1="46" y1="36" x2="46" y2="60" stroke="' . $fg . '" stroke-width="3" stroke-dasharray="4 4"/>'
				. '<circle cx="32" cy="48" r="3" fill="' . $fg . '"/>';
			break;
		case 3: // camera
			$icon = '<rect x="18" y="36" width="48" height="30" rx="4" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<circle cx="40" cy="51" r="9" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<rect x="54" y="28" width="14" height="10" rx="2" fill="' . $fg . '"/>'
				. '<path d="M66 42 h10 v18 h-10" fill="none" stroke="' . $fg . '" stroke-width="4"/>';
			break;
		case 4: // popcorn
			$icon = '<path d="M30 44 h36 l-6 30 H36 z" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<path d="M34 44 c0-10 8-16 14-16 s14 6 14 16" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<circle cx="40" cy="34" r="5" fill="' . $fg . '"/>'
				. '<circle cx="52" cy="30" r="5" fill="' . $fg . '"/>'
				. '<circle cx="58" cy="40" r="4" fill="' . $fg . '"/>'
				. '<line x1="42" y1="52" x2="42" y2="68" stroke="' . $fg . '" stroke-width="3"/>'
				. '<line x1="54" y1="52" x2="54" y2="68" stroke="' . $fg . '" stroke-width="3"/>';
			break;
		case 5: // star
			$icon = '<path d="M48 18 l8.5 17.2 19 2.8-13.7 13.4 3.2 18.8L48 60.8 31 70.2l3.2-18.8L20.5 38l19-2.8z" fill="none" stroke="' . $fg . '" stroke-width="4" stroke-linejoin="round"/>';
			break;
		case 6: // film strip
			$icon = '<rect x="24" y="22" width="48" height="52" rx="4" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<rect x="34" y="30" width="28" height="12" fill="' . $fg . '"/>'
				. '<rect x="34" y="48" width="28" height="12" fill="' . $fg . '"/>'
				. '<rect x="28" y="28" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="28" y="38" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="28" y="48" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="28" y="58" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="65" y="28" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="65" y="38" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="65" y="48" width="3" height="5" fill="' . $fg . '"/>'
				. '<rect x="65" y="58" width="3" height="5" fill="' . $fg . '"/>';
			break;
		default: // spotlight / projector beam
			$icon = '<circle cx="30" cy="48" r="10" fill="none" stroke="' . $fg . '" stroke-width="4"/>'
				. '<path d="M40 42 L78 28 V68 L40 54 Z" fill="none" stroke="' . $fg . '" stroke-width="4" stroke-linejoin="round"/>'
				. '<circle cx="30" cy="48" r="3" fill="' . $fg . '"/>';
			break;
	}

	$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 96 96" role="img" aria-hidden="true">'
		. '<rect width="96" height="96" rx="48" fill="' . $bg . '"/>'
		. $icon
		. '</svg>';
	return $svg;
}

function abh_movie_avatar_data_uri( $seed, $size = 96 ) {
	$svg = abh_movie_avatar_svg( $seed, $size );
	return 'data:image/svg+xml;charset=utf-8,' . rawurlencode( $svg );
}

function abh_avatar_url_is_generic( $url ) {
	$url = (string) $url;
	if ( $url === '' ) {
		return true;
	}
	if ( strpos( $url, 'data:image/' ) === 0 ) {
		return false;
	}
	return (bool) preg_match( '/gravatar\.com\/avatar\/.*[?&]d=(mm|mp|mystery|blank)(?:&|$)/i', $url );
}

function abh_avatar_user_id_from( $id_or_email ) {
	if ( is_numeric( $id_or_email ) ) {
		return (int) $id_or_email;
	}
	if ( $id_or_email instanceof WP_User ) {
		return (int) $id_or_email->ID;
	}
	if ( $id_or_email instanceof WP_Comment ) {
		return (int) $id_or_email->user_id;
	}
	if ( is_object( $id_or_email ) && isset( $id_or_email->user_id ) ) {
		return (int) $id_or_email->user_id;
	}
	if ( is_string( $id_or_email ) && strpos( $id_or_email, '@' ) !== false ) {
		$user = get_user_by( 'email', $id_or_email );
		return $user ? (int) $user->ID : 0;
	}
	return 0;
}

function abh_avatar_request_matches_comment( $id_or_email, $comment ) {
	if ( ! ( $comment instanceof WP_Comment ) ) {
		return false;
	}
	if ( $id_or_email instanceof WP_Comment ) {
		return (int) $id_or_email->comment_ID === (int) $comment->comment_ID;
	}
	if ( is_object( $id_or_email ) && isset( $id_or_email->comment_ID ) ) {
		return (int) $id_or_email->comment_ID === (int) $comment->comment_ID;
	}
	if ( is_string( $id_or_email ) && strpos( $id_or_email, '@' ) !== false ) {
		return (string) $comment->comment_author_email === (string) $id_or_email;
	}
	return false;
}

function abh_logged_in_avatar_html( $size = 36 ) {
	$user_id = get_current_user_id();
	if ( $user_id < 1 ) {
		return '';
	}
	$user = get_userdata( $user_id );
	$alt  = $user ? (string) $user->display_name : '';
	$html = get_avatar( $user_id, max( 24, min( 128, (int) $size ) ), '', $alt );
	return is_string( $html ) ? $html : '';
}

function abh_comment_from_avatar_id( $id_or_email ) {
	if ( $id_or_email instanceof WP_Comment ) {
		return $id_or_email;
	}
	if ( is_object( $id_or_email ) && isset( $id_or_email->comment_ID ) ) {
		return get_comment( $id_or_email );
	}
	if ( is_string( $id_or_email ) && strpos( $id_or_email, '@' ) !== false ) {
		// Comment avatars often pass author email; resolve via current comment when possible.
		$comment = $GLOBALS['comment'] ?? null;
		if ( $comment instanceof WP_Comment && (string) $comment->comment_author_email === (string) $id_or_email ) {
			return $comment;
		}
	}
	return null;
}

add_filter(
	'kses_allowed_protocols',
	function ( $protocols ) {
		if ( ! in_array( 'data', $protocols, true ) ) {
			$protocols[] = 'data';
		}
		return $protocols;
	}
);

add_filter(
	'pre_get_avatar',
	function ( $avatar, $id_or_email, $args ) {
		$comment = abh_comment_from_avatar_id( $id_or_email );
		if ( ! $comment && isset( $GLOBALS['comment'] ) && $GLOBALS['comment'] instanceof WP_Comment ) {
			$maybe = $GLOBALS['comment'];
			if ( abh_comment_is_facebook( $maybe ) && (int) $maybe->user_id === 0 ) {
				if ( is_string( $id_or_email ) && (string) $maybe->comment_author_email === (string) $id_or_email ) {
					$comment = $maybe;
				} elseif ( $id_or_email instanceof WP_Comment && (int) $id_or_email->comment_ID === (int) $maybe->comment_ID ) {
					$comment = $maybe;
				}
			}
		}
		if ( ! $comment && $id_or_email instanceof WP_Comment ) {
			$comment = $id_or_email;
		}
		if ( ! $comment || ! abh_comment_is_facebook( $comment ) || (int) $comment->user_id > 0 ) {
			return $avatar;
		}
		$size  = isset( $args['size'] ) ? (int) $args['size'] : 96;
		$url   = abh_movie_avatar_data_uri( abh_comment_avatar_seed( $comment ), $size );
		$class = isset( $args['class'] ) ? (array) $args['class'] : array();
		$class[] = 'avatar';
		$class[] = 'avatar-' . $size;
		$class[] = 'photo';
		$class[] = 'abh-movie-avatar';
		$alt = isset( $args['alt'] ) ? (string) $args['alt'] : '';
		return sprintf(
			"<img alt='%s' src='%s' class='%s' height='%d' width='%d' loading='lazy' decoding='async'/>",
			esc_attr( $alt ),
			esc_url( $url, array( 'data' ) ),
			esc_attr( implode( ' ', array_unique( $class ) ) ),
			$size,
			$size
		);
	},
	10,
	3
);

add_filter(
	'get_avatar_data',
	function ( $args, $id_or_email ) {
		$comment = abh_comment_from_avatar_id( $id_or_email );
		if ( ! $comment && isset( $GLOBALS['comment'] ) && $GLOBALS['comment'] instanceof WP_Comment ) {
			$maybe = $GLOBALS['comment'];
			if ( abh_comment_is_facebook( $maybe ) && (int) $maybe->user_id === 0 && abh_avatar_request_matches_comment( $id_or_email, $maybe ) ) {
				$comment = $maybe;
			}
		}
		$size = isset( $args['size'] ) ? (int) $args['size'] : 96;
		if ( $comment && abh_comment_is_facebook( $comment ) && (int) $comment->user_id === 0 ) {
			$args['url']          = abh_movie_avatar_data_uri( abh_comment_avatar_seed( $comment ), $size );
			$args['found_avatar'] = true;
			return $args;
		}
		$user_id = abh_avatar_user_id_from( $id_or_email );
		$url     = isset( $args['url'] ) ? (string) $args['url'] : '';
		if ( $user_id > 0 && abh_avatar_url_is_generic( $url ) ) {
			$args['url']          = abh_movie_avatar_data_uri( 'user:' . $user_id, $size );
			$args['found_avatar'] = true;
		}
		return $args;
	},
	20,
	2
);

add_filter(
	'comment_class',
	function ( $classes, $class, $comment_id ) {
		if ( abh_comment_is_facebook( $comment_id ) ) {
			$classes[] = 'abh-fb-comment';
			if ( (int) get_comment( $comment_id )->user_id > 0 ) {
				$classes[] = 'abh-fb-comment--staff';
			} else {
				$classes[] = 'abh-fb-comment--guest';
			}
		}
		return $classes;
	},
	10,
	3
);

add_filter(
	'get_comment_author',
	function ( $author, $comment_id ) {
		$hex = abh_fb_placeholder_hex( (string) $author );
		if ( $hex === '' ) {
			return $author;
		}
		return abh_fb_guest_name( $hex );
	},
	10,
	2
);

add_filter(
	'get_comment_author_url',
	function ( $url, $comment_id, $comment ) {
		if ( ! function_exists( 'abh_social_enabled' ) || ! abh_social_enabled() || ! function_exists( 'abh_profile_url' ) ) {
			return $url;
		}
		$comment = $comment instanceof WP_Comment ? $comment : get_comment( $comment_id );
		if ( ! $comment || (int) $comment->user_id < 1 ) {
			return $url;
		}
		$user = get_userdata( (int) $comment->user_id );
		if ( ! $user ) {
			return $url;
		}
		$profile = abh_profile_url( $user );
		return $profile !== '' ? $profile : $url;
	},
	10,
	3
);

add_filter(
	'get_comment_author_link',
	function ( $return, $author, $comment_id ) {
		$comment = get_comment( $comment_id );
		if ( ! $comment || ! abh_comment_is_facebook( $comment ) ) {
			return $return;
		}
		$staff_id = function_exists( 'abh_fb_staff_user_id' ) ? abh_fb_staff_user_id() : 0;
		if ( $staff_id > 0 && (int) $comment->user_id === $staff_id ) {
			$user = get_userdata( $staff_id );
			$label = get_comment_author( $comment );
			if ( $label === '' ) {
				$label = (string) $author;
			}
			$handle = $user ? abh_mention_handle( $user ) : sanitize_title( $label );
			if ( $handle === '' ) {
				return esc_html( $label );
			}
			$title = sprintf( 'Mention @%s in your comment', $handle );
			return '<a href="#respond" class="abh-mention-author" data-abh-mention="' . esc_attr( $handle ) . '" title="' . esc_attr( $title ) . '">' . esc_html( $label ) . '</a>';
		}
		if ( (int) $comment->user_id > 0 ) {
			return $return;
		}
		$url = function_exists( 'abh_fb_comment_permalink' ) ? abh_fb_comment_permalink( $comment ) : '';
		$hex = abh_fb_placeholder_author_id( (string) $author );
		if ( $hex !== '' ) {
			$label = '<span class="abh-fb-author">' . esc_html( abh_fb_guest_name( $hex ) ) . '</span>';
		} else {
			$label = esc_html( get_comment_author( $comment ) );
			if ( $label === '' ) {
				$label = esc_html( (string) $author );
			}
		}
		if ( $url === '' ) {
			return $hex !== '' ? $label : $return;
		}
		return '<a href="' . esc_url( $url ) . '" class="url abh-fb-author-link" rel="noopener noreferrer nofollow ugc" target="_blank" title="' . esc_attr__( 'View this comment on Facebook', 'abh' ) . '">' . $label . '</a>';
	},
	10,
	3
);

/**
 * Canonical @handle for a WordPress user (no spaces).
 *
 * Staff uses a compact display-name handle (e.g. AnywhereButHollywood)
 * instead of the WP nicename (adam-2).
 *
 * @param WP_User $user User.
 * @return string
 */
function abh_mention_handle( $user ) {
	if ( ! ( $user instanceof WP_User ) ) {
		return '';
	}
	$staff_id = function_exists( 'abh_fb_staff_user_id' ) ? (int) abh_fb_staff_user_id() : 0;
	if ( $staff_id > 0 && (int) $user->ID === $staff_id ) {
		$compact = preg_replace( '/\s+/', '', (string) $user->display_name );
		$compact = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $compact );
		if ( is_string( $compact ) && $compact !== '' ) {
			return $compact;
		}
	}
	$handle = sanitize_user( (string) $user->user_nicename, true );
	if ( $handle === '' ) {
		$handle = sanitize_user( (string) $user->user_login, true );
	}
	return strtolower( $handle );
}

/**
 * Compact alias of a display name (spaces removed), for @handle matching.
 *
 * @param string $name Display name.
 * @return string
 */
function abh_mention_compact_name( $name ) {
	$compact = preg_replace( '/\s+/', '', (string) $name );
	$compact = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $compact );
	return is_string( $compact ) ? $compact : '';
}

/**
 * Public URL for a mentioned user.
 *
 * @param WP_User $user User.
 * @return string
 */
function abh_mention_user_url( $user ) {
	if ( ! ( $user instanceof WP_User ) ) {
		return '';
	}
	if ( function_exists( 'abh_social_enabled' ) && abh_social_enabled() && function_exists( 'abh_profile_url' ) ) {
		$url = abh_profile_url( $user );
		if ( is_string( $url ) && $url !== '' ) {
			return $url;
		}
	}
	return get_author_posts_url( (int) $user->ID );
}

/**
 * Resolve a mention token to a WP user (handle, nicename, login, or display name).
 *
 * @param string $token Raw token without leading @.
 * @return WP_User|null
 */
function abh_mention_find_user( $token ) {
	$token = trim( html_entity_decode( (string) $token, ENT_QUOTES, 'UTF-8' ) );
	$token = trim( $token, " \t\"'" );
	if ( $token === '' ) {
		return null;
	}

	$staff_id = function_exists( 'abh_fb_staff_user_id' ) ? (int) abh_fb_staff_user_id() : 0;
	if ( $staff_id > 0 ) {
		$staff = get_userdata( $staff_id );
		if ( $staff instanceof WP_User ) {
			$aliases = array(
				abh_mention_handle( $staff ),
				abh_mention_compact_name( $staff->display_name ),
				(string) $staff->display_name,
				(string) $staff->user_nicename,
				(string) $staff->user_login,
			);
			foreach ( $aliases as $alias ) {
				if ( $alias !== '' && strcasecmp( $alias, $token ) === 0 ) {
					return $staff;
				}
			}
		}
	}

	$by_slug = get_user_by( 'slug', sanitize_title( $token ) );
	if ( $by_slug instanceof WP_User ) {
		return $by_slug;
	}

	$by_login = get_user_by( 'login', $token );
	if ( $by_login instanceof WP_User ) {
		return $by_login;
	}

	$niceness = sanitize_user( $token, true );
	if ( $niceness !== '' ) {
		$by_nice = get_user_by( 'slug', $niceness );
		if ( $by_nice instanceof WP_User ) {
			return $by_nice;
		}
		$by_login2 = get_user_by( 'login', $niceness );
		if ( $by_login2 instanceof WP_User ) {
			return $by_login2;
		}
	}

	$users = get_users(
		array(
			'search'         => $token,
			'search_columns' => array( 'display_name' ),
			'number'         => 5,
			'fields'         => 'all',
		)
	);
	foreach ( $users as $user ) {
		if ( ! ( $user instanceof WP_User ) ) {
			continue;
		}
		if ( strcasecmp( (string) $user->display_name, $token ) === 0 ) {
			return $user;
		}
		if ( strcasecmp( abh_mention_compact_name( $user->display_name ), $token ) === 0 ) {
			return $user;
		}
	}

	return null;
}

/**
 * Extract @handles from comment text.
 *
 * Supports @handle and @"Display Name".
 *
 * @param string $text Comment content.
 * @return string[] Unique tokens (without @).
 */
function abh_mention_extract_tokens( $text ) {
	$text   = wp_strip_all_tags( (string) $text );
	$tokens = array();
	if ( preg_match_all( '/@\"([^\"]+)\"|@([A-Za-z0-9](?:[A-Za-z0-9._-]{0,58}[A-Za-z0-9])?)/u', $text, $matches, PREG_SET_ORDER ) ) {
		foreach ( $matches as $m ) {
			$token = isset( $m[1] ) && $m[1] !== '' ? $m[1] : ( $m[2] ?? '' );
			$token = trim( (string) $token );
			if ( $token !== '' ) {
				$tokens[ strtolower( $token ) ] = $token;
			}
		}
	}
	return array_values( $tokens );
}

/**
 * Turn @handles into links in comment HTML.
 *
 * @param string $content Comment HTML.
 * @return string
 */
function abh_mention_linkify_content( $content ) {
	if ( $content === '' || strpos( $content, '@' ) === false ) {
		return $content;
	}

	return preg_replace_callback(
		'/@\"([^\"]+)\"|@([A-Za-z0-9](?:[A-Za-z0-9._-]{0,58}[A-Za-z0-9])?)/u',
		function ( $m ) {
			$token = isset( $m[1] ) && $m[1] !== '' ? $m[1] : ( $m[2] ?? '' );
			$user  = abh_mention_find_user( $token );
			if ( ! $user ) {
				return $m[0];
			}
			$url   = abh_mention_user_url( $user );
			$label = (string) $user->display_name;
			if ( $label === '' ) {
				$label = abh_mention_handle( $user );
			}
			if ( $url === '' ) {
				return '<span class="abh-comment-mention">@' . esc_html( $label ) . '</span>';
			}
			return '<a class="abh-comment-mention" href="' . esc_url( $url ) . '">@' . esc_html( $label ) . '</a>';
		},
		$content
	);
}

add_filter( 'comment_text', 'abh_mention_linkify_content', 20 );

/**
 * Email WordPress users who were @mentioned in a new comment.
 *
 * @param int        $comment_id Comment ID.
 * @param int|string $approved   Comment approval status.
 */
function abh_mention_notify_users( $comment_id, $approved = 1 ) {
	if ( (string) $approved !== '1' && $approved !== 1 ) {
		return;
	}
	$comment = get_comment( $comment_id );
	if ( ! $comment || ! $comment->comment_content ) {
		return;
	}
	$post = get_post( (int) $comment->comment_post_ID );
	if ( ! $post || $post->post_type !== 'movie' ) {
		return;
	}

	$tokens = abh_mention_extract_tokens( $comment->comment_content );
	if ( ! $tokens ) {
		return;
	}

	$author_email = strtolower( (string) $comment->comment_author_email );
	$author_id    = (int) $comment->user_id;
	$seen         = array();
	$link         = get_comment_link( $comment );
	if ( function_exists( 'abh_email_click_url' ) ) {
		$link = abh_email_click_url( $link, 'mention' );
	}
	$title        = get_the_title( $post );

	foreach ( $tokens as $token ) {
		$user = abh_mention_find_user( $token );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			continue;
		}
		if ( isset( $seen[ $user->ID ] ) ) {
			continue;
		}
		if ( $author_id > 0 && (int) $user->ID === $author_id ) {
			continue;
		}
		if ( $author_email !== '' && strtolower( $user->user_email ) === $author_email ) {
			continue;
		}
		$seen[ $user->ID ] = true;

		$who = trim( (string) get_comment_author( $comment ) );
		if ( $who === '' ) {
			$who = __( 'Someone', 'abh' );
		}
		$subject = sprintf( '[%s] %s mentioned you', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $who );
		$body    = sprintf(
			"%s mentioned you on %s:\n\n%s\n\n%s\n",
			$who,
			$title !== '' ? $title : 'a movie',
			wp_strip_all_tags( $comment->comment_content ),
			$link
		);
		wp_mail( $user->user_email, $subject, $body );
	}
}

add_action( 'comment_post', 'abh_mention_notify_users', 20, 2 );

add_filter(
	'pre_option_page_comments',
	function ( $pre ) {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( $uri !== '' && strpos( $uri, '/movie/' ) !== false ) {
			return '1';
		}
		return $pre;
	}
);

add_filter(
	'comments_template',
	function ( $template ) {
		if ( ! is_singular( 'movie' ) ) {
			return $template;
		}
		$custom = __DIR__ . '/templates/comments.php';
		return file_exists( $custom ) ? $custom : $template;
	},
	99
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		$css  = '.abh-visually-hidden{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}';
		$css .= 'body.single-movie #primary,body.single-movie #main,body.single-movie article,body.single-movie .comments-area,body.single-movie #comments{overflow:visible!important}';
		$css .= '.abh-comment-jump-anchor{display:block;width:auto;max-width:100%}';
		$css .= '.abh-comment-jump-wrap{float:none!important;clear:both;display:flex;align-items:center;gap:8px;width:auto;max-width:100%;box-sizing:border-box;position:relative;z-index:6;margin:0;padding:0;background:transparent}';
		$css .= '.abh-comment-jump-box{display:flex;align-items:center;gap:2px;width:max-content;max-width:100%;box-sizing:border-box;padding:4px 14px 4px 10px;border:1px solid #d5dee3;border-radius:999px;background:#f7f9fa;box-shadow:0 4px 14px rgba(42,70,87,.06)}';
		$css .= '.abh-comment-jump-box:empty{display:none}';
		$css .= '.abh-comment-jump{display:flex;align-items:center;gap:8px;position:relative;flex:0 1 auto;width:auto;min-width:0;box-sizing:border-box;padding:4px 2px;border:0;border-radius:999px;background:transparent;color:#5c6f7c!important;text-decoration:none!important;font-weight:600;font-size:.95rem;line-height:1.3;box-shadow:none}';
		$css .= '.abh-comment-jump:hover,.abh-comment-jump:focus{color:#2A4657!important;background:transparent}';
		$css .= '.abh-comment-jump:focus-visible{outline:2px solid #a5874c;outline-offset:2px}';
		$css .= '.abh-comment-jump-avatar{position:relative;flex:0 0 32px;width:32px;height:32px;overflow:hidden;border-radius:50%}';
		$css .= 'body.single-movie .comments-area .abh-comment-jump img.avatar,.abh-comment-jump img.avatar{position:static!important;left:auto!important;top:auto!important;float:none!important;display:block!important;width:32px!important;height:32px!important;margin:0!important;border-radius:50%}';
		$css .= '.abh-comment-jump-icon{display:flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;background:#2A4657;color:#e8c27a;font-size:1.25rem;line-height:1;flex:0 0 32px}';
		$css .= '.abh-comment-jump-text{position:relative;z-index:1;min-width:0;color:inherit;white-space:nowrap}';
		$css .= '.abh-comment-composer-row{display:block;width:100%;box-sizing:border-box}';
		$css .= '.abh-comment-composer-row #respond{width:100%}';
		$css .= '.abh-back-top{display:flex;align-items:center;justify-content:center;flex:0 0 40px;width:40px;height:40px;margin:0;border:1px solid #d5dee3;border-radius:50%;background:#2A4657;color:#e8c27a!important;text-decoration:none!important;box-shadow:0 4px 14px rgba(42,70,87,.12)}';
		$css .= '.abh-back-top:hover,.abh-back-top:focus{background:#1f3542;border-color:#a5874c;color:#f3d79a!important}';
		$css .= '.abh-back-top:focus-visible{outline:2px solid #a5874c;outline-offset:2px}';
		$css .= 'body.single-movie #respond,body.single-movie #comments,body.single-movie #masthead{scroll-margin-top:88px}';
		$css .= 'body.single-movie #comments #respond.comment-respond{margin:12px 0 0!important;padding:12px 14px 12px!important;border:1px solid #d5dee3;border-radius:16px;background:#f7f9fa;box-shadow:0 4px 14px rgba(42,70,87,.06);box-sizing:border-box}';
		$css .= 'html[data-abh-theme="dark"] body.single-movie #comments #respond.comment-respond,html[data-abh-theme="dark"] body.single-movie #comments #respond{background:#1b2a34!important;border-color:rgba(244,193,90,.16)!important;box-shadow:none!important}';
		$css .= 'body.single-movie #comments #respond .comment-reply-title{float:none!important;display:none!important;width:auto!important;margin:0 0 10px!important;padding:0!important;border:0!important;font-size:.9rem!important;font-weight:600;line-height:1.3;color:#2A4657}';
		$css .= 'body.single-movie #comments #respond .comment-reply-title:has(#cancel-comment-reply-link:not([style*="display:none"])){display:flex!important;align-items:center;justify-content:space-between;gap:8px}';
		$css .= 'body.single-movie #comments #respond .comment-reply-title small,body.single-movie #comments #respond #cancel-comment-reply-link{float:none!important;margin:0;font-size:.8rem;font-weight:600;color:#a5874c!important;text-decoration:none}';
		$css .= 'body.single-movie #comments #respond .comment-notes,body.single-movie #comments #respond .comment-form-cookies-consent,body.single-movie #comments #respond .comment-form-comment label{display:none!important}';
		$css .= 'body.single-movie #comments #respond .abh-comment-form{display:grid;grid-template-columns:40px minmax(0,1fr);column-gap:12px;row-gap:8px;align-items:start;margin:0}';
		$css .= 'body.single-movie #comments #respond .abh-comment-form:not(:has(.abh-composer-who)){grid-template-columns:minmax(0,1fr)}';
		$css .= 'body.single-movie #comments #respond .abh-comment-form:not(:has(.abh-composer-who)) .comment-form-comment,body.single-movie #comments #respond .abh-comment-form:not(:has(.abh-composer-who)) .form-submit{grid-column:1}';
		$css .= 'body.single-movie #comments #respond .abh-composer-who{grid-column:1;grid-row:1 / span 2;display:block!important;width:auto!important;margin:2px 0 0!important;padding:0!important;float:none!important}';
		$css .= 'body.single-movie #comments #respond .abh-composer-avatar{display:block;width:36px;height:36px;overflow:hidden;border-radius:50%}';
		$css .= 'body.single-movie .comments-area #respond img.avatar,body.single-movie #comments #respond .abh-composer-avatar img.avatar{position:static!important;left:auto!important;top:auto!important;float:none!important;display:block!important;width:36px!important;height:36px!important;margin:0!important;border-radius:50%}';
		$css .= 'body.single-movie #comments #respond .comment-form-comment{grid-column:2;grid-row:1;margin:0!important;padding:0!important;width:auto!important;float:none!important}';
		$css .= 'body.single-movie #comments #respond textarea,body.single-movie #comments #respond #comment{display:block;width:100%!important;max-width:100%;min-height:76px!important;height:auto!important;margin:0;padding:10px 12px!important;border:1px solid #d5dee3!important;border-radius:12px!important;background:#fff!important;color:#2A4657;font:inherit;font-size:16px;line-height:1.45;box-shadow:none!important;outline:none!important;resize:vertical}';
		$css .= 'body.single-movie #comments #respond textarea:focus,body.single-movie #comments #respond #comment:focus{outline:none!important;border-color:#a5874c!important;box-shadow:0 0 0 3px rgba(165,135,76,.22)!important}';
		$css .= 'body.single-movie #comments #respond .form-submit{grid-column:2;grid-row:2;display:flex;align-items:center;justify-content:flex-end;gap:8px;margin:0!important;padding:0!important;width:auto!important;text-align:right}';
		$css .= 'body.single-movie #comments #respond input[type="submit"]{appearance:none;-webkit-appearance:none;display:inline-block;margin:0;padding:8px 18px!important;border:1px solid #b67818!important;border-radius:999px!important;background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;color:#2A4657!important;font-size:.9rem!important;font-weight:700;line-height:1.2;cursor:pointer;box-shadow:0 1px 3px rgba(0,0,0,.25);transform:none;transition:background .25s ease,border-color .25s ease,box-shadow .25s ease,transform .25s ease}';
		$css .= 'body.single-movie #comments #respond input[type="submit"]:hover,body.single-movie #comments #respond input[type="submit"]:focus{border-color:#C98C28!important;background:linear-gradient(180deg,#FFD67A 0%,#E1A33B 100%)!important;transform:translateY(-2px);box-shadow:0 4px 10px rgba(0,0,0,.15)}';
		$css .= 'body.single-movie #comments #respond input[type="submit"]:active{transform:translateY(0);box-shadow:none}';
		$css .= 'body.single-movie #comments #respond:has(.abh-comment-login),body.single-movie #comments #respond:has(.abh-comment-verify){padding:14px!important}';
		$css .= 'body.single-movie #comments #respond .abh-comment-login,body.single-movie #comments #respond .abh-comment-verify{max-width:none;margin:0;padding:0;border:0;background:transparent!important;border-radius:0}';
		$css .= 'body.single-movie #comments #respond .abh-comment-verify-copy{margin:0 0 .7rem;color:#2A4657;font-weight:600;font-size:.95rem}';
		$css .= 'html[data-abh-theme="dark"] body.single-movie #comments #respond .abh-comment-verify,html[data-abh-theme="dark"] body.single-movie #comments #respond .abh-comment-verify-copy,html[data-abh-theme="dark"] body.single-movie #comments #respond .abh-comment-verify p,html[data-abh-theme="dark"] body.single-movie #comments #respond .logged-in-as{background:transparent!important;color:#eef4f8!important}';
		$css .= '@media (max-width:40em){';
		$css .= '.abh-comment-jump-box{padding:4px 10px 4px 8px}';
		$css .= '.abh-comment-jump-text{overflow:hidden;text-overflow:ellipsis}';
		$css .= '.abh-back-top{width:36px;height:36px;flex-basis:36px}';
		$css .= 'body.single-movie #comments #respond.comment-respond{padding:10px 10px 10px!important}';
		$css .= 'body.single-movie #comments #respond .abh-comment-form{grid-template-columns:32px minmax(0,1fr);column-gap:8px}';
		$css .= 'body.single-movie #comments #respond .abh-composer-avatar,body.single-movie #comments #respond .abh-composer-avatar img.avatar{width:32px!important;height:32px!important}';
		$css .= 'body.single-movie #comments #respond textarea,body.single-movie #comments #respond #comment{min-height:64px!important;padding:8px 10px!important}';
		$css .= 'body.single-movie .comment-list .comment-author.vcard,body.single-movie .comments-area .comment-author.vcard{display:block!important}';
		$css .= 'body.single-movie .comment-list .comment-metadata,body.single-movie .comments-area .comment-metadata{display:block!important;margin:.15rem 0 0!important}';
		$css .= 'body.single-movie .comment-list .comment-metadata time,body.single-movie .comments-area .comment-metadata time{font-size:.72rem!important}';
		$css .= '}';
		wp_register_style( 'abh-comment-jump', false, array(), '2.3' );
		wp_enqueue_style( 'abh-comment-jump' );
		wp_add_inline_style( 'abh-comment-jump', $css );

		$js = <<<'JS'
(function () {
  function prefersReduce() {
    try {
      return window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    } catch (e) {
      return false;
    }
  }

  function formEl() {
    return document.getElementById("respond") || document.getElementById("commentform");
  }

  function focusComposer() {
    var ta = document.getElementById("comment");
    if (ta && typeof ta.focus === "function") {
      try { ta.focus({ preventScroll: true }); } catch (e) { ta.focus(); }
      return;
    }
    var login = document.querySelector(".abh-comment-login a, .abh-comment-login button, .abh-comment-login .nsl-button");
    if (login && typeof login.focus === "function") {
      try { login.focus({ preventScroll: true }); } catch (e) { login.focus(); }
    }
  }

  function jumpToForm() {
    var form = formEl();
    if (!form) return;
    var reduce = prefersReduce();
    if (typeof form.scrollIntoView === "function") {
      form.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "center" });
    }
    window.setTimeout(focusComposer, reduce ? 0 : 280);
  }

  function jumpToTop() {
    var reduce = prefersReduce();
    var topEl = document.getElementById("comments");
    if (topEl && typeof topEl.scrollIntoView === "function") {
      topEl.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "start" });
      return;
    }
    try {
      window.scrollTo({ top: 0, behavior: reduce ? "auto" : "smooth" });
    } catch (e) {
      window.scrollTo(0, 0);
    }
  }

  function init() {
    var comments = document.getElementById("comments");
    if (!comments) return;
    var submit = comments.querySelector("#respond .form-submit");
    var back = comments.querySelector(".abh-back-top");
    if (submit && back) submit.appendChild(back);
    comments.addEventListener("click", function (e) {
      var toForm = e.target.closest("a.abh-comment-jump");
      if (toForm) {
        e.preventDefault();
        jumpToForm();
        return;
      }
      var toTop = e.target.closest("a.abh-back-top");
      if (toTop) {
        e.preventDefault();
        jumpToTop();
      }
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
JS;
		wp_register_script( 'abh-comment-jump', false, array(), '2.0', true );
		wp_enqueue_script( 'abh-comment-jump' );
		wp_add_inline_script( 'abh-comment-jump', $js );
	},
	41
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		$js = <<<'JS'
(function () {
  function insertMention(name) {
    var form = document.getElementById("respond") || document.getElementById("commentform");
    var ta = document.getElementById("comment");
    if (!ta || !name) return;
    var mention = "@" + name;
    var start = typeof ta.selectionStart === "number" ? ta.selectionStart : ta.value.length;
    var end = typeof ta.selectionEnd === "number" ? ta.selectionEnd : ta.value.length;
    var before = ta.value.slice(0, start);
    var after = ta.value.slice(end);
    var needsSpaceBefore = before.length > 0 && !/\s$/.test(before);
    var chunk = (needsSpaceBefore ? " " : "") + mention + " ";
    ta.value = before + chunk + after;
    var pos = (before + chunk).length;
    ta.focus();
    if (typeof ta.setSelectionRange === "function") {
      ta.setSelectionRange(pos, pos);
    }
    if (form && typeof form.scrollIntoView === "function") {
      form.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  }
  document.addEventListener("click", function (e) {
    var el = e.target.closest("[data-abh-mention], a.abh-disc-mention");
    if (!el) return;
    e.preventDefault();
    var name = el.getAttribute("data-abh-mention") || el.getAttribute("data-mention") || "";
    name = name.replace(/^\s+|\s+$/g, "");
    if (!name) return;
    // Prefer space-free handles; quote display names that contain spaces.
    if (/\s/.test(name)) {
      name = '"' + name.replace(/"/g, "") + '"';
    }
    insertMention(name);
  });
})();
JS;
		wp_register_script( 'abh-comment-mention', false, array(), null, true );
		wp_enqueue_script( 'abh-comment-mention' );
		wp_add_inline_script( 'abh-comment-mention', $js );
	}
);

/**
 * Users list: comments posted by each account (approved + pending).
 */
function abh_user_comment_counts( $user_ids ) {
	static $cache = array();
	$need        = array();
	foreach ( (array) $user_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 && ! isset( $cache[ $id ] ) ) {
			$need[] = $id;
		}
	}
	if ( $need ) {
		global $wpdb;
		$in   = implode( ',', $need );
		$rows = $wpdb->get_results(
			"SELECT user_id, COUNT(*) AS c FROM {$wpdb->comments} WHERE user_id IN ({$in}) AND comment_approved IN ('1','0') GROUP BY user_id"
		);
		foreach ( $need as $id ) {
			$cache[ $id ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$cache[ (int) $row->user_id ] = (int) $row->c;
		}
	}
	return $cache;
}

add_filter(
	'manage_users_columns',
	function ( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( $key === 'posts' ) {
				$out['abh_comments'] = 'Comments';
			}
		}
		if ( ! isset( $out['abh_comments'] ) ) {
			$out['abh_comments'] = 'Comments';
		}
		return $out;
	}
);

add_filter(
	'manage_users_custom_column',
	function ( $output, $column_name, $user_id ) {
		if ( $column_name !== 'abh_comments' ) {
			return $output;
		}
		static $counts = null;
		if ( $counts === null ) {
			$ids = array( (int) $user_id );
			global $wp_list_table;
			if ( isset( $wp_list_table ) && is_object( $wp_list_table ) && ! empty( $wp_list_table->items ) ) {
				$ids = array_map( 'intval', wp_list_pluck( $wp_list_table->items, 'ID' ) );
			}
			$counts = abh_user_comment_counts( $ids );
		}
		$user_id = (int) $user_id;
		$n       = isset( $counts[ $user_id ] ) ? (int) $counts[ $user_id ] : 0;
		$url     = admin_url( 'edit-comments.php?user_id=' . $user_id );
		return '<a href="' . esc_url( $url ) . '">' . esc_html( (string) $n ) . '</a>';
	},
	10,
	3
);

