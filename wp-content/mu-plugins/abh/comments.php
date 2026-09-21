<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
			if ( $defaults['comment_field'] === '' || ! preg_match( '/\srows=/i', $defaults['comment_field'] ) ) {
				$defaults['comment_field'] = '<p class="comment-form-comment"><label for="comment">' . _x( 'Comment', 'noun' ) . ' <span class="required">*</span></label> <textarea id="comment" name="comment" cols="45" rows="3" maxlength="65525" required></textarea></p>';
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
			$facebook = shortcode_exists( 'nextend_social_login' )
				? do_shortcode( '[nextend_social_login]' )
				: '';

			$html  = '<div class="abh-comment-login">';
			$html .= '<p class="abh-comment-login-copy">Sign in to join the discussion.</p>';
			if ( $facebook !== '' ) {
				$html .= '<div class="abh-comment-login-social">' . $facebook . '</div>';
				$html .= '<p class="abh-comment-login-divider">or</p>';
			}
			$html .= '<p class="abh-comment-login-links">';
			$html .= '<a class="frm_submit button" href="' . esc_url( $login ) . '">Sign in with email</a> ';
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
	if ( preg_match( '/^Facebook user\s+([a-f0-9]{8})$/i', $author, $m ) ) {
		return 'a:' . strtolower( $m[1] );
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
		if ( preg_match( '/^(Facebook user)\s+([a-f0-9]{8})$/i', (string) $author, $m ) ) {
			$label = '<span class="abh-fb-author">' . esc_html( $m[1] ) . ' <span class="abh-fb-author-id">' . esc_html( strtolower( $m[2] ) ) . '</span></span>';
			$url   = get_comment_author_url( $comment );
			if ( empty( $url ) || 'http://' === $url ) {
				return $label;
			}
			return '<a href="' . esc_url( $url ) . '" rel="external nofollow ugc" class="url">' . $label . '</a>';
		}
		return $return;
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

		$who = $comment->comment_author !== '' ? $comment->comment_author : __( 'Someone', 'abh' );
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
		if ( ! is_singular( 'movie' ) || ! comments_open() ) {
			return;
		}
		$css  = '.abh-comment-jump-wrap{float:none!important;clear:both;display:block;width:100%;box-sizing:border-box;position:sticky;top:0;z-index:6;margin:0 0 .85rem;padding:8px 0 10px;background:#fff}';
		$css .= 'body.admin-bar .abh-comment-jump-wrap{top:32px}';
		$css .= '@media (max-width:782px){body.admin-bar .abh-comment-jump-wrap{top:46px}}';
		$css .= '.abh-comment-jump{display:flex;align-items:center;gap:10px;position:relative;width:100%;box-sizing:border-box;padding:8px 14px;border:1px solid #d5dee3;border-radius:999px;background:#f7f9fa;color:#5c6f7c!important;text-decoration:none!important;font-weight:600;font-size:.95rem;line-height:1.3;box-shadow:0 4px 14px rgba(42,70,87,.06)}';
		$css .= '.abh-comment-jump:hover,.abh-comment-jump:focus{border-color:#a5874c;color:#2A4657!important;background:#fff}';
		$css .= '.abh-comment-jump:focus-visible{outline:2px solid #a5874c;outline-offset:2px}';
		$css .= '.abh-comment-jump-avatar{position:relative;flex:0 0 32px;width:32px;height:32px;overflow:hidden;border-radius:50%}';
		$css .= 'body.single-movie .comments-area .abh-comment-jump img.avatar,.abh-comment-jump img.avatar{position:static!important;left:auto!important;top:auto!important;float:none!important;display:block!important;width:32px!important;height:32px!important;margin:0!important;border-radius:50%}';
		$css .= '.abh-comment-jump-icon{display:flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;background:#2A4657;color:#e8c27a;font-size:1.25rem;line-height:1;flex:0 0 32px}';
		$css .= '.abh-comment-jump-text{position:relative;z-index:1;min-width:0;color:inherit}';
		$css .= 'body.single-movie #respond{scroll-margin-top:88px}';
		wp_register_style( 'abh-comment-jump', false, array(), '1.1' );
		wp_enqueue_style( 'abh-comment-jump' );
		wp_add_inline_style( 'abh-comment-jump', $css );

		$js = <<<'JS'
(function () {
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
    var reduce = false;
    try {
      reduce = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    } catch (e) {}
    if (typeof form.scrollIntoView === "function") {
      form.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "center" });
    }
    window.setTimeout(focusComposer, reduce ? 0 : 280);
  }

  function watchForm(wrap) {
    var form = formEl();
    if (!form || !("IntersectionObserver" in window)) return;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        wrap.hidden = entry.isIntersecting;
      });
    }, { threshold: 0.35, rootMargin: "0px 0px -12% 0px" });
    io.observe(form);
  }

  function init() {
    var wrap = document.querySelector("#comments .abh-comment-jump-wrap");
    if (!wrap) return;
    watchForm(wrap);
    wrap.addEventListener("click", function (e) {
      var a = e.target.closest("a.abh-comment-jump");
      if (!a) return;
      e.preventDefault();
      jumpToForm();
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
JS;
		wp_register_script( 'abh-comment-jump', false, array(), '1.0', true );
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

