<?php
if ( ! defined( "ABSPATH" ) ) {
	exit;
}

function abh_nav_library_url() {
	if ( function_exists( "abh_member_home_url" ) ) {
		return abh_member_home_url();
	}
	$link = get_permalink( 7311 );
	return $link ? $link : home_url( "/library/" );
}

/**
 * The My library / search pill sits in the menu bar so the logo row can hold
 * a banner. A header-promo widget no longer replaces this pill.
 */
function abh_header_shows_library_invite() {
	return ! is_admin();
}

function abh_header_shows_browse_nav() {
	return false;
}

function abh_header_discovery_current() {
	if ( ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() ) || is_front_page() ) {
		return 'picks';
	}
	if ( function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() ) {
		return 'featured';
	}
	if ( function_exists( 'abh_article_post_type' ) && ( is_singular( abh_article_post_type() ) || is_post_type_archive( abh_article_post_type() ) ) ) {
		return 'articles';
	}
	return '';
}

function abh_header_loop_in_page() {
	$on_articles = function_exists( 'abh_article_post_type' )
		&& ( is_singular( abh_article_post_type() ) || is_post_type_archive( abh_article_post_type() ) );
	$on_profile  = function_exists( 'abh_profile_is_request' ) && abh_profile_is_request();
	return ( function_exists( 'abh_library_shows_loop_title' ) && abh_library_shows_loop_title() )
		|| ( function_exists( 'abh_movie_shows_loop_nav' ) && abh_movie_shows_loop_nav() )
		|| ( function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing() )
		|| $on_articles
		|| $on_profile;
}

/**
 * Picks / Featured / Articles under the search row, same chrome as the homepage.
 * Pages that already print that row in the page body skip it here.
 */
function abh_header_prints_discovery_tabs() {
	if ( is_admin() || is_page( 'register' ) || is_page( 2112 ) ) {
		return false;
	}
	$on_front = ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() ) || is_front_page();
	if ( $on_front || abh_header_loop_in_page() ) {
		return false;
	}
	return true;
}

function abh_page_prints_discovery_tabs() {
	if ( is_admin() || is_paged() ) {
		return false;
	}
	$on_front = ( function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing() ) || is_front_page();
	if ( $on_front ) {
		return true;
	}
	return function_exists( 'abh_article_post_type' )
		&& ( is_singular( abh_article_post_type() ) || is_post_type_archive( abh_article_post_type() ) );
}

/**
 * Header chip sizes before Magazinely / footer CSS. Without this, the Conjure
 * ring SVG (viewBox only) can paint at the browser default ~300×150 and stretch
 * the gold search pill for a frame.
 */
add_action(
	'wp_head',
	function () {
		if ( is_admin() ) {
			return;
		}
		echo '<style id="abh-header-invite-critical">'
			. '.header-library-invite{display:flex;align-items:center;min-height:0;background:transparent;}'
			. '.header-library-invite{--abh-invite-chip:52px;}'
			. '.header-library-invite-stack,.header-library-invite-sawit-wrap,.header-library-invite-cal-wrap,.header-library-invite-pin-wrap,.header-library-invite-tools{flex:0 0 auto;}'
			. '.header-library-invite-search{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);clip-path:inset(50%);visibility:hidden;pointer-events:none;}'
			. '.abh-header-search-toggle{display:inline-flex;align-items:center;justify-content:center;width:48px;height:48px;border:1.5px solid #e8eff4;border-radius:50%;background:transparent;color:#e8eff4;flex:0 0 48px;}'
			. '.iot-menu-left-open,#iot-menu-left,.iot-menu-left-filter{display:none!important;}'
			. '.abh-top-bar-conjure{flex:0 0 auto;--abh-invite-chip:48px;}'
			. '.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex:0 0 auto;z-index:2;}'
			. '.abh-header-loop-row .abh-conjure-stack-progress{display:flex;flex-direction:column;align-items:center;width:auto;max-width:none;margin:0;padding:0;flex:0 0 auto;}'
			. '.header-library-invite-sawit{display:inline-flex;flex-direction:column-reverse;align-items:center;}'
			. '.abh-header-loop-row .abh-stack-ring{display:none;}'
			. '.abh-movie-search:not(.is-sheet-open) .abh-movie-search-box,.abh-movie-search:not(.is-sheet-open) .abh-movie-search-field{height:40px;min-height:40px;box-sizing:border-box;}'
			. '@media screen and (max-width:768px){.header-library-invite.is-logged-in{--abh-invite-chip:44px;}.abh-movie-search:not(.is-sheet-open) .abh-movie-search-box,.abh-movie-search:not(.is-sheet-open) .abh-movie-search-field{height:44px;min-height:44px;}.abh-top-bar-conjure{--abh-invite-chip:46px;}.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{width:46px;height:46px;flex:0 0 46px;aspect-ratio:1/1;border-radius:50%;}.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex:0 0 auto;}}'
			. '@media screen and (max-width:640px){.abh-header-search-toggle{width:36px;height:36px;min-width:36px;min-height:36px;flex:0 0 36px;}.abh-top-bar-conjure{--abh-invite-chip:36px;}.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open,.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{width:36px;height:36px;min-width:36px;min-height:36px;max-width:36px;max-height:36px;flex:0 0 36px;aspect-ratio:1/1;overflow:visible;}}'
			. '#abh-conjure-dock{position:relative;display:flex;align-items:center;margin:0;padding:0;background:transparent;overflow:visible;}'
			. '#abh-conjure-dock .abh-conjure-dock-open{appearance:none;-webkit-appearance:none;position:relative;display:flex;align-items:center;justify-content:center;margin:0;padding:0;border:0;border-radius:50%;background:transparent;cursor:pointer;}'
			. '#abh-conjure-dock .abh-conjure-dock-wrap{width:var(--abh-invite-chip,52px);height:var(--abh-invite-chip,52px);flex:0 0 var(--abh-invite-chip,52px);box-sizing:border-box;}'
			. '#abh-conjure-dock .abh-conjure-dock-mark{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;overflow:hidden;border:0!important;border-radius:50%;background:transparent;color:#141c22;box-shadow:none;}'
			. '#abh-conjure-dock .abh-conjure-ring-mini{display:none!important;}'
			. '#abh-conjure-dock .abh-conjure-wand{position:relative;display:block;width:100%;height:100%;z-index:2;}'
			. '#abh-conjure-dock .abh-conjure-wand.abh-conjure-aperture{overflow:hidden;max-height:100%;}'
			. ( function_exists( 'abh_conjure_aperture_css' ) ? abh_conjure_aperture_css() : ( function_exists( 'abh_conjure_reel_css' ) ? abh_conjure_reel_css() : '' ) )
			. '#abh-conjure-dock .abh-conjure-wand img:not(.abh-iris-strip){position:absolute;inset:0;width:100%;height:100%;max-width:none;object-fit:contain;}'
			. '#abh-conjure-dock .abh-conjure-wand-cast{opacity:0;}'
			. '#abh-conjure-dock .abh-conjure-dock-tooltip{position:absolute;left:-9999px;opacity:0;visibility:hidden;pointer-events:none;white-space:nowrap;}'
			. '</style>' . "\n";
	},
	1
);

/**
 * Which library section the header menu should name, if any.
 *
 * @return string watchlist, watchlog, collection, missing, or empty.
 */
function abh_header_library_section() {
	if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
		return '';
	}
	if ( function_exists( 'abh_library_is_collection_view' ) && abh_library_is_collection_view() ) {
		return 'collection';
	}
	if ( function_exists( 'abh_library_is_missing_view' ) && abh_library_is_missing_view() ) {
		return 'missing';
	}
	if ( function_exists( 'abh_library_is_viewings_view' ) && abh_library_is_viewings_view() ) {
		return 'watchlog';
	}
	return 'watchlist';
}

function abh_header_account_icon() {
	return '<svg class="abh-library-action-svg" viewBox="0 0 24 24" width="24" height="24" overflow="visible" aria-hidden="true" focusable="false"><g transform="translate(12 12) scale(1.3) translate(-12 -12)"><circle cx="12" cy="12" r="8.2" fill="none" stroke="currentColor" stroke-width="1.307"/><circle cx="12" cy="9.2" r="2.45" fill="none" stroke="currentColor" stroke-width="1.307"/><path fill="none" stroke="currentColor" stroke-width="1.307" stroke-linecap="round" d="M6.35 17.7c1.3-2.25 3.05-3.35 5.65-3.35s4.35 1.1 5.65 3.35"/></g></svg>';
}

function abh_render_header_account_menu() {
	$user = wp_get_current_user();
	if ( ! ( $user instanceof WP_User ) || $user->ID < 1 ) {
		return;
	}
	$name = trim( (string) $user->display_name );
	if ( $name === '' || ( function_exists( 'abh_profile_nicename_looks_like_email' ) && abh_profile_nicename_looks_like_email( $name ) ) ) {
		$name = trim( (string) $user->user_nicename );
	}
	if ( $name === '' ) {
		$name = (string) $user->user_login;
	}
	$short = $name;
	if ( preg_match( '/^(\S+)/u', $name, $m ) ) {
		$short = $m[1];
	}
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $short ) > 12 ) {
		$short = mb_substr( $short, 0, 10 );
	} elseif ( strlen( $short ) > 12 ) {
		$short = substr( $short, 0, 10 );
	}
	$due_count = function_exists( 'abh_library_due_watch_count' ) ? abh_library_due_watch_count( (int) $user->ID ) : 0;
	$today     = function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' );
	$due_label = '';
	$due_url   = '';
	if ( $due_count > 0 ) {
		$due_label = $due_count === 1
			? __( 'Scheduled today', 'abh' )
			: sprintf(
				/* translators: %s: number of watches scheduled for today */
				__( 'Scheduled today · %s', 'abh' ),
				number_format_i18n( $due_count )
			);
		if ( function_exists( 'abh_library_calendar_month_url' ) ) {
			$due_url = abh_library_calendar_month_url( substr( $today, 0, 7 ) ) . '#day-' . rawurlencode( $today );
		}
	}
	$journal_url = function_exists( 'abh_library_journal_url' ) ? abh_library_journal_url() : '';
	$items       = array();
	if ( function_exists( 'abh_collection_enabled' ) && abh_collection_enabled() ) {
		if ( function_exists( 'abh_collection_url' ) ) {
			$items['collection'] = array( abh_collection_url(), 'Collection' );
		}
		if ( function_exists( 'abh_missing_editions_url' ) ) {
			$items['missing'] = array( abh_missing_editions_url(), 'Missing editions' );
		}
	}
	if ( $due_count > 0 && $due_url !== '' ) {
		$items['due'] = array( $due_url, $due_label );
	}
	$calendar_url = function_exists( 'abh_library_calendar_month_url' )
		? abh_library_calendar_month_url( wp_date( 'Y-m' ) )
		: ( function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'viewings' ) : '' );
	if ( $calendar_url !== '' ) {
		$items['calendar'] = array( $calendar_url, 'Calendar' );
	}
	if ( $journal_url !== '' ) {
		$items['journal'] = array( $journal_url, 'Journal' );
	}
	if ( function_exists( 'abh_profile_url' ) ) {
		$items['profile'] = array( abh_profile_url( $user ), 'Profile' );
	}
	$admin = array();
	if ( function_exists( 'abh_user_can_use_wp_admin' ) && abh_user_can_use_wp_admin() && function_exists( 'abh_nav_admin_links' ) ) {
		$admin = abh_nav_admin_links();
	}
	$aria = 'Account menu for ' . $name;
	if ( $due_label !== '' ) {
		$aria .= '. ' . $due_label;
	}
	echo '<div class="header-account-menu' . ( $due_count > 0 ? ' has-due-watch' : '' ) . '">';
	echo '<details class="abh-browse-menu header-library-menu" name="abh-header-menus">';
	echo '<summary aria-label="' . esc_attr( $aria ) . '">';
	echo '<span class="header-account-trigger" aria-hidden="true">' . abh_header_account_icon();
	if ( $due_count > 0 ) {
		echo '<span class="header-account-alert" title="' . esc_attr( $due_label ) . '">' . esc_html( $due_count > 9 ? '9+' : (string) $due_count ) . '</span>';
	}
	echo '</span>';
	echo '<span class="header-account-name" title="' . esc_attr( $name ) . '">' . esc_html( $short ) . '</span>';
	echo '</summary><ul>';
	echo '<li class="header-account-who"><span>' . get_avatar( $user->ID, 32, '', $name, array( 'class' => 'header-account-avatar' ) ) . '<span class="header-account-who-name">' . esc_html( $name ) . '</span></span></li>';
	foreach ( $items as $key => $item ) {
		$li_class = ( $key === 'due' ) ? ' class="header-account-due"' : '';
		echo '<li' . $li_class . '><a href="' . esc_url( $item[0] ) . '">' . esc_html( $item[1] ) . '</a></li>';
	}
	$admin_first = true;
	foreach ( $admin as $link ) {
		$class = 'header-account-admin';
		if ( $admin_first ) {
			$class .= ' header-account-admin-first';
			$admin_first = false;
		}
		if ( strpos( (string) $link['key'], 'edit-' ) === 0 ) {
			$class .= ' header-account-admin-edit';
		}
		echo '<li class="' . esc_attr( $class ) . '"><a href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a></li>';
	}
	echo '<li class="header-account-signout"><a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">Sign out</a></li>';
	echo '</ul></details></div>';
}

/**
 * Personal sections for the sticky bar. Full shelves stay off the homepage scroll.
 */
function abh_header_my_stuff_markup() {
	if ( is_admin() ) {
		return '';
	}
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$guest = false;
	$join  = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
	$gate  = '';
	$gate_data = '';
	if ( $guest ) {
		$gate_data = ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
		$gate      = ' class="abh-login-gate"' . $gate_data;
	}
	$href = static function ( $url ) use ( $guest, $join ) {
		return $guest ? $join : $url;
	};
	$stream  = function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : home_url( '/library/?services=1' );
	$someday = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : home_url( '/library/?unwatched=1' );
	$saw     = function_exists( 'abh_library_full_list_url' ) ? abh_library_full_list_url( 'watched' ) : home_url( '/library/?watched=1' );
	$cal     = function_exists( 'abh_library_calendar_month_url' )
		? abh_library_calendar_month_url( wp_date( 'Y-m' ) )
		: home_url( '/library/?view=viewings' );
	$pin     = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	$account  = $join;
	if ( ! $guest ) {
		$user = wp_get_current_user();
		if ( $user instanceof WP_User && function_exists( 'abh_profile_url' ) ) {
			$profile = abh_profile_url( $user );
			if ( $profile ) {
				$account = $profile;
			}
		}
	}
	$counts = ( ! $guest && function_exists( 'abh_library_list_counts' ) ) ? abh_library_list_counts() : array();
	$svc_n  = ( ! $guest && function_exists( 'abh_member_stream_svc_ids' ) ) ? count( abh_member_stream_svc_ids() ) : 0;
	$tally  = static function ( $n ) {
		return ' <span class="abh-my-stuff-tally">(' . esc_html( number_format_i18n( (int) $n ) ) . ')</span>';
	};
	$shelf = function_exists( 'abh_library_current_shelf' ) ? abh_library_current_shelf() : '';
	$on_account = ! $guest
		&& function_exists( 'abh_profile_is_request' )
		&& abh_profile_is_request()
		&& function_exists( 'abh_profile_is_owner' )
		&& function_exists( 'abh_profile_queried_user' )
		&& abh_profile_is_owner( abh_profile_queried_user() );
	$phone_items = array(
		array( 'someday', $someday, __( 'Someday', 'abh' ), $guest ? null : ( isset( $counts['unwatched'] ) ? (int) $counts['unwatched'] : 0 ) ),
		array( 'saw', $saw, __( 'Saw it', 'abh' ), $guest ? null : ( isset( $counts['watched'] ) ? (int) $counts['watched'] : 0 ) ),
		array( 'calendar', $cal, __( 'Calendar', 'abh' ), $guest ? null : ( isset( $counts['calendar'] ) ? (int) $counts['calendar'] : 0 ) ),
		array( 'pinboard', $pin, __( 'Pinboard', 'abh' ), $guest ? null : ( isset( $counts['pinboard'] ) ? (int) $counts['pinboard'] : 0 ) ),
	);
	$items = array(
		array( 'services', $stream, __( 'Streaming', 'abh' ), $guest ? null : $svc_n ),
	);
	$icon  = function_exists( 'abh_header_account_icon' ) ? abh_header_account_icon() : '';
	$html  = '<span class="abh-my-stuff-slot">';
	$html .= '<details class="abh-my-stuff">';
	$html .= '<summary class="abh-my-stuff-toggle" aria-label="' . esc_attr__( 'My stuff', 'abh' ) . '">' . $icon . '<span class="abh-my-stuff-caret" aria-hidden="true"><svg viewBox="0 0 12 12" width="10" height="10" focusable="false"><path d="M2.4 4.4 6 8l3.6-3.6" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span></summary>';
	$html .= '<span class="abh-my-stuff-menu">';
	foreach ( $phone_items as $item ) {
		$on   = ( $shelf === $item[0] );
		$pcls = 'abh-my-stuff-phone' . ( $guest ? ' abh-login-gate' : '' ) . ( $on ? ' is-current' : '' );
		$html .= '<a class="' . esc_attr( $pcls ) . '" href="' . esc_url( $href( $item[1] ) ) . '" data-abh-stuff="' . esc_attr( $item[0] ) . '"' . $gate_data . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $item[2] ) . ( $item[3] === null ? '' : $tally( $item[3] ) ) . '</a>';
	}
	$html .= '<span class="abh-my-stuff-rule abh-my-stuff-phone" aria-hidden="true"></span>';
	foreach ( $items as $item ) {
		$on    = ( $shelf === $item[0] );
		$html .= '<a' . ( $on ? ' class="is-current"' : '' ) . ' href="' . esc_url( $href( $item[1] ) ) . '" data-abh-stuff="' . esc_attr( $item[0] ) . '"' . $gate . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $item[2] ) . ( $item[3] === null ? '' : $tally( $item[3] ) ) . '</a>';
	}
	$html .= '<span class="abh-my-stuff-rule" aria-hidden="true"></span>';
	$html .= '<a' . ( $on_account ? ' class="is-current"' : '' ) . ' href="' . esc_url( $href( $account ) ) . '"' . ( $guest ? $gate : '' ) . ( $on_account ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Profile', 'abh' ) . '</a>';
	if ( ! $guest && function_exists( 'abh_user_can_use_wp_admin' ) && abh_user_can_use_wp_admin() && function_exists( 'abh_nav_admin_links' ) ) {
		$html .= '<span class="abh-my-stuff-rule" aria-hidden="true"></span>';
		foreach ( abh_nav_admin_links() as $link ) {
			$html .= '<a class="abh-my-stuff-admin" href="' . esc_url( $link['url'] ) . '">' . esc_html( $link['label'] ) . '</a>';
		}
	}
	if ( ! $guest ) {
		$html .= '<span class="abh-my-stuff-rule" aria-hidden="true"></span>';
		$html .= '<a class="abh-my-stuff-signout" data-abh-signout="1" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . esc_html__( 'Sign out', 'abh' ) . '</a>';
	}
	$html .= '</span></details></span>';
	return $html;
}

function abh_render_header_library_invite() {
	if ( ! abh_header_shows_library_invite() ) {
		return;
	}
	$search_icon = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'search' ) : '';
	?>
	<div class="header-library-invite-dock">
		<div class="header-library-invite<?php echo is_user_logged_in() ? ' is-logged-in' : ''; ?>">
			<?php if ( function_exists( 'abh_header_shows_browse_nav' ) && abh_header_shows_browse_nav() && function_exists( 'abh_render_browse_nav' ) ) : ?>
				<?php abh_render_browse_nav(); ?>
				<span class="header-library-invite-sep header-library-invite-sep-browse" aria-hidden="true"></span>
			<?php endif; ?>
			<button type="button" class="abh-header-icon abh-header-search-toggle" aria-label="<?php echo esc_attr__( 'Search', 'abh' ); ?>" aria-expanded="false">
				<?php echo $search_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
			<?php if ( function_exists( 'abh_header_combo_search_markup' ) ) : ?>
			<div class="header-library-invite-search">
				<?php echo abh_header_combo_search_markup(); ?>
			</div>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

function abh_render_header_invite_tools() {
	if ( ! abh_header_shows_library_invite() ) {
		return;
	}
	$conjure = function_exists( 'abh_conjure_dock_markup' ) ? abh_conjure_dock_markup() : '';
	if ( $conjure === '' ) {
		return;
	}
	?>
	<div class="header-library-invite-tools">
	<div class="abh-top-bar-conjure">
		<?php echo $conjure; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	</div>
	<?php
}

function abh_header_pinboard_count( $user_id = 0 ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	if ( $user_id < 1 || ! function_exists( 'abh_profile_collage_for_user' ) ) {
		return 0;
	}
	$n = 0;
	foreach ( (array) abh_profile_collage_for_user( $user_id, false ) as $pin ) {
		if ( is_array( $pin ) && ! empty( $pin['placed'] ) ) {
			$n++;
		}
	}
	return $n;
}

function abh_header_invite_icon_link( $class, $url, $label, $count, $icon, $current = false ) {
	$count  = max( 0, (int) $count );
	$digits = function_exists( 'abh_stack_count_digits' ) ? abh_stack_count_digits( $count ) : strlen( (string) $count );
	$cls    = 'header-library-invite-icon ' . $class . ( $current ? ' is-current' : '' );
	$gate   = '';
	if ( ! is_user_logged_in() ) {
		$cls  .= ' abh-login-gate';
		$url   = function_exists( 'abh_register_page_url' ) ? abh_register_page_url() : wp_registration_url();
		$gate  = ' data-login-title="' . esc_attr__( 'Join free', 'abh' ) . '" data-login-copy="' . esc_attr__( "Save films you love or want to see. We'll take it from there.", 'abh' ) . '"';
	}
	$html  = '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '" data-count="' . esc_attr( (string) $count ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"' . ( $current ? ' aria-current="page"' : '' ) . $gate . '>';
	$html .= '<span class="header-library-invite-icon-count" data-digits="' . esc_attr( (string) $digits ) . '">' . esc_html( (string) $count ) . '</span>';
	$html .= $icon;
	$html .= '</a>';
	return $html;
}

function abh_header_calendar_markup() {
	$counts = function_exists( 'abh_library_list_counts' ) && is_user_logged_in() ? abh_library_list_counts() : array();
	$count  = isset( $counts['calendar'] ) ? (int) $counts['calendar'] : 0;
	$url    = function_exists( 'abh_library_calendar_month_url' )
		? abh_library_calendar_month_url( wp_date( 'Y-m' ) )
		: home_url( '/library/?view=viewings' );
	$on     = function_exists( 'abh_library_current_shelf' ) && abh_library_current_shelf() === 'calendar';
	$label  = sprintf(
		/* translators: %s: number of dated watches */
		_n( 'Calendar, %s date', 'Calendar, %s dates', $count, 'abh' ),
		number_format_i18n( $count )
	);
	$icon = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'calendar' ) : '';
	return abh_header_invite_icon_link( 'header-library-invite-cal', $url, $label, $count, $icon, $on );
}

function abh_header_pinboard_markup() {
	$count = is_user_logged_in() ? abh_header_pinboard_count() : 0;
	$url   = function_exists( 'abh_library_pinboard_url' ) ? abh_library_pinboard_url() : home_url( '/library/?tab=pinboard' );
	$on    = function_exists( 'abh_library_current_shelf' ) && abh_library_current_shelf() === 'pinboard';
	$label = sprintf(
		/* translators: %s: number of pins on the board */
		_n( 'Pinboard, %s pin', 'Pinboard, %s pins', $count, 'abh' ),
		number_format_i18n( $count )
	);
	$icon = function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'pinboard' ) : '';
	return abh_header_invite_icon_link( 'header-library-invite-pin', $url, $label, $count, $icon, $on );
}

function abh_render_header_invite_icons() {
	if ( ! abh_header_shows_library_invite() ) {
		return;
	}
	?>
	<div class="header-library-invite-icons" role="group" aria-label="<?php echo esc_attr__( 'My library', 'abh' ); ?>">
	<?php if ( function_exists( 'abh_conjure_stack_progress_markup' ) ) : ?>
	<div class="header-library-invite-stack">
		<?php echo abh_conjure_stack_progress_markup( null, array( 'compact' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<?php endif; ?>
	<?php if ( function_exists( 'abh_header_saw_it_markup' ) ) : ?>
	<div class="header-library-invite-sawit-wrap">
		<?php echo abh_header_saw_it_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<?php endif; ?>
	<div class="header-library-invite-cal-wrap">
		<?php echo abh_header_calendar_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<div class="header-library-invite-pin-wrap">
		<?php echo abh_header_pinboard_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<?php echo function_exists( 'abh_header_my_stuff_markup' ) ? abh_header_my_stuff_markup() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<?php
}

function abh_render_header_discovery_tabs() {
	if ( ! function_exists( 'abh_header_prints_discovery_tabs' ) || ! abh_header_prints_discovery_tabs() ) {
		return;
	}
	if ( ! function_exists( 'abh_discovery_tabs_markup' ) ) {
		return;
	}
	$current = function_exists( 'abh_header_discovery_current' ) ? abh_header_discovery_current() : '';
	echo abh_discovery_tabs_markup( $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

function abh_render_header_my_stuff_row() {
	// My stuff lives on the Picks / Featured / Articles row.
}

function abh_nav_shots_url() {
	return admin_url( "edit.php?post_type=movie&abh_list=scheduled" );
}

function abh_nav_current_movie_id() {
	if ( ! is_singular( "movie" ) ) {
		return 0;
	}
	$id = (int) get_queried_object_id();
	if ( $id < 1 ) {
		$id = (int) get_the_ID();
	}
	return $id;
}

function abh_nav_current_movie_edit() {
	$id = abh_nav_current_movie_id();
	if ( $id < 1 ) {
		return null;
	}
	if ( function_exists( "abh_user_can_compose_writeup" ) && ! abh_user_can_compose_writeup() ) {
		return null;
	}
	$url = function_exists( "abh_compose_writeup_url" ) ? abh_compose_writeup_url( $id ) : get_edit_post_link( $id, "raw" );
	if ( ! $url ) {
		return null;
	}
	$has_writeup = function_exists( "abh_movie_has_writeup" ) && abh_movie_has_writeup( $id );
	$is_draft    = function_exists( "abh_writeup_is_draft" ) && abh_writeup_is_draft( $id );
	$is_held     = function_exists( "abh_writeup_is_held" ) && abh_writeup_is_held( $id );
	$is_catalog  = function_exists( "abh_movie_is_catalog" ) ? abh_movie_is_catalog( $id ) : ( ! $has_writeup && ! $is_draft );
	if ( $has_writeup || $is_draft || $is_held ) {
		return array(
			"key"   => "edit-writeup",
			"url"   => $url,
			"label" => "Edit writeup",
		);
	}
	if ( $is_catalog ) {
		return array(
			"key"   => "edit-movie",
			"url"   => $url,
			"label" => "Edit movie",
		);
	}
	return null;
}

function abh_nav_current_wp_edit() {
	if ( ! is_singular( array( "post", "page" ) ) ) {
		return null;
	}
	$id = (int) get_queried_object_id();
	if ( $id < 1 ) {
		$id = (int) get_the_ID();
	}
	if ( $id < 1 || ! current_user_can( "edit_post", $id ) ) {
		return null;
	}
	$url = get_edit_post_link( $id, "raw" );
	if ( ! $url ) {
		return null;
	}
	$type = get_post_type( $id );
	if ( $type === "page" ) {
		return array(
			"key"   => "edit-page",
			"url"   => $url,
			"label" => "Edit page",
		);
	}
	if ( $type === "post" ) {
		return array(
			"key"   => "edit-post",
			"url"   => $url,
			"label" => "Edit post",
		);
	}
	return null;
}

function abh_nav_current_content_edit() {
	$movie = abh_nav_current_movie_edit();
	return $movie ? $movie : abh_nav_current_wp_edit();
}

function abh_nav_admin_links() {
	$items = array(
		array(
			"key"   => "shots",
			"url"   => abh_nav_shots_url(),
			"label" => "ABH Movies",
		),
		array(
			"key"   => "users",
			"url"   => admin_url( "users.php" ),
			"label" => "Users",
		),
		array(
			"key"   => "settings",
			"url"   => function_exists( "abh_settings_url" ) ? abh_settings_url() : admin_url( "options-general.php?page=abh" ),
			"label" => "Settings",
		),
	);
	$edit = abh_nav_current_content_edit();
	if ( $edit ) {
		array_unshift( $items, $edit );
	}
	return $items;
}

function abh_nav_script_url( $url ) {
	return html_entity_decode( (string) $url, ENT_QUOTES | ENT_HTML5, "UTF-8" );
}

function abh_nav_signout_link() {
	return array(
		"key"   => "signout",
		"url"   => wp_logout_url( home_url( "/" ) ),
		"label" => "Sign out",
	);
}

function abh_nav_admin_menu_items() {
	$items = abh_nav_admin_links();
	if ( is_user_logged_in() ) {
		$items[] = abh_nav_signout_link();
	}
	return $items;
}

function abh_nav_is_library_item( $item ) {
	$pages = function_exists( "abh_library_pages" ) ? abh_library_pages() : array( 7311 );
	if ( ! empty( $item->object_id ) && in_array( (int) $item->object_id, $pages, true ) ) {
		return true;
	}
	$title = isset( $item->title ) ? strtolower( (string) $item->title ) : "";
	if ( strpos( $title, "movie library" ) !== false || $title === "library" ) {
		return true;
	}
	$url = isset( $item->url ) ? (string) $item->url : "";
	return (bool) preg_match( "#/library(/|$|\\?)#", $url );
}

function abh_nav_is_auth_item( $item ) {
	$url   = isset( $item->url ) ? (string) $item->url : "";
	$title = isset( $item->title ) ? strtolower( trim( (string) $item->title ) ) : "";
	if ( strpos( $url, "wp-login.php" ) !== false || preg_match( "#/login(/|$|\\?)#", $url ) ) {
		return true;
	}
	return in_array( $title, array( "sign in", "sign out", "log in", "log out", "login", "logout" ), true );
}

function abh_nav_item_title( $item ) {
	return trim( wp_strip_all_tags( isset( $item->title ) ? (string) $item->title : '' ) );
}

function abh_nav_url_is_current( $url ) {
	$path = wp_parse_url( (string) $url, PHP_URL_PATH );
	$req  = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) : '';
	if ( ! is_string( $path ) || $path === '' ) {
		return false;
	}
	return untrailingslashit( $path ) === untrailingslashit( (string) $req );
}

function abh_primary_menu_items() {
	$locs = get_nav_menu_locations();
	if ( empty( $locs['menu-1'] ) ) {
		return array();
	}
	$items = wp_get_nav_menu_items( $locs['menu-1'] );
	return is_array( $items ) ? $items : array();
}

function abh_render_browse_nav() {
	$items     = abh_primary_menu_items();
	$about_ids = array();
	foreach ( $items as $item ) {
		if ( strcasecmp( abh_nav_item_title( $item ), 'About' ) === 0 ) {
			$about_ids[ (int) $item->ID ] = true;
		}
	}
	$browse  = array();
	$label   = 'All';
	$home    = home_url( '/' );
	// The Library is not a menu row any more: the header invite box's bookmark
	// (a member) or sign-in action (a guest) is the single way to it, so the
	// library page leaves the trigger on the bare "All" that any non-category
	// page (About, a journal entry, …) produces instead of naming a category
	// the menu no longer lists.
	foreach ( $items as $item ) {
		$id     = (int) $item->ID;
		$parent = (int) $item->menu_item_parent;
		$title  = abh_nav_item_title( $item );
		if ( abh_nav_is_library_item( $item ) || abh_nav_is_auth_item( $item ) ) {
			continue;
		}
		if ( isset( $about_ids[ $id ] ) || isset( $about_ids[ $parent ] ) ) {
			continue;
		}
		if ( strcasecmp( $title, 'Contact' ) === 0 ) {
			continue;
		}
		if ( $parent !== 0 ) {
			continue;
		}
		if ( isset( $item->object ) && $item->object !== 'movie_category' ) {
			continue;
		}
		$browse[] = $item;
		if ( abh_nav_url_is_current( $item->url ) ) {
			$label = $title;
		}
	}
	echo '<div class="abh-browse-nav">';
	echo '<details class="abh-browse-menu" name="abh-header-menus">';
	// The trigger names the category you are on. A selected category carries
	// that gold; only the bare "All" home label stays white, because All is the
	// unfiltered listing rather than a chosen category.
	$current_shelf = ( $label !== 'All' );
	echo '<summary' . ( $current_shelf ? ' class="is-current"' : '' ) . '>' . esc_html( $label ) . '</summary>';
	echo '<ul>';
	// "All" is the home listing, not a selection, so it never carries the gold
	// "you are here" ink that the current category does.
	echo '<li><a href="' . esc_url( $home ) . '">All</a></li>';
	foreach ( $browse as $item ) {
		$cur = ( $label !== 'All' && strcasecmp( abh_nav_item_title( $item ), $label ) === 0 );
		echo '<li' . ( $cur ? ' class="is-current"' : '' ) . '><a href="' . esc_url( $item->url ) . '">' . esc_html( abh_nav_item_title( $item ) ) . '</a></li>';
	}
	$about = function_exists( 'abh_about_page_url' ) ? abh_about_page_url() : home_url( '/about/' );
	$on_about = function_exists( 'abh_nav_url_is_current' ) && abh_nav_url_is_current( $about );
	echo '<li' . ( $on_about ? ' class="is-current"' : '' ) . '><a href="' . esc_url( $about ) . '">About</a></li>';
	echo '</ul></details>';
	echo '</div>';
}

function abh_nav_make_item( $id, $title, $url, $parent, $classes ) {
	$item                     = new stdClass();
	$item->ID                 = $id;
	$item->db_id              = $id;
	$item->title              = $title;
	$item->url                = $url;
	$item->menu_item_parent   = $parent;
	$item->object_id          = (string) $id;
	$item->object             = "custom";
	$item->type               = "custom";
	$item->type_label         = "Custom link";
	$item->classes            = $classes;
	$item->xfn                = "";
	$item->target             = "";
	$item->attr_title         = "";
	$item->description        = "";
	$item->current            = false;
	$item->current_item_parent = false;
	$item->current_item_ancestor = false;
	return $item;
}

add_filter(
	"wp_nav_menu_objects",
	function ( $items, $args ) {
		$loc = isset( $args->theme_location ) ? $args->theme_location : "";
		if ( $loc !== "menu-1" ) {
			return $items;
		}
		$kept = array();
		$about_ids = array();
		foreach ( $items as $item ) {
			if ( strcasecmp( abh_nav_item_title( $item ), 'About' ) === 0 ) {
				$about_ids[ (int) $item->ID ] = true;
			}
		}
		$collection_off = function_exists( 'abh_collection_enabled' ) && ! abh_collection_enabled();
		foreach ( $items as $item ) {
			if ( abh_nav_is_library_item( $item ) || abh_nav_is_auth_item( $item ) ) {
				continue;
			}
			$title = abh_nav_item_title( $item );
			if ( $collection_off && in_array( strtolower( $title ), array( 'collection', 'my collection', 'missing editions' ), true ) ) {
				continue;
			}
			$id     = (int) $item->ID;
			$parent = (int) $item->menu_item_parent;
			if ( isset( $about_ids[ $id ] ) || isset( $about_ids[ $parent ] ) ) {
				continue;
			}
			if ( strcasecmp( $title, 'Contact' ) === 0 ) {
				continue;
			}
			if ( isset( $item->object ) && $item->object === 'movie_category' ) {
				continue;
			}
			if ( in_array( strtolower( $title ), array( 'cult', 'independent', 'international' ), true ) ) {
				continue;
			}
			$kept[] = $item;
		}
		$hide_lib = function_exists( "abh_header_shows_library_invite" ) && abh_header_shows_library_invite();
		if ( ! $hide_lib ) {
			$lib_top_id = 910006;
			$library    = abh_nav_library_url();
			$on_lib     = function_exists( "abh_library_pages" ) && is_page( abh_library_pages() );
			$lib_top    = abh_nav_make_item(
				$lib_top_id,
				"Library",
				is_user_logged_in() ? $library : wp_login_url( home_url( '/' ) ),
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-library-top" )
			);
			if ( $on_lib && is_user_logged_in() ) {
				$lib_top->current   = true;
				$lib_top->classes[] = "current-menu-item";
			}
			$kept[] = $lib_top;
		}
		if ( function_exists( "abh_user_can_use_wp_admin" ) && abh_user_can_use_wp_admin() ) {
			$kept[] = abh_nav_make_item(
				910008,
				"Admin",
				"#",
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-admin", "menu-item-has-children" )
			);
			$child = 910009;
			foreach ( abh_nav_admin_menu_items() as $link ) {
				$cls = array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-admin-child" );
				if ( $link["key"] === "edit-writeup" ) {
					$cls[] = "menu-item-abh-edit-writeup";
				}
				if ( $link["key"] === "edit-movie" ) {
					$cls[] = "menu-item-abh-edit-movie";
				}
				if ( $link["key"] === "edit-page" ) {
					$cls[] = "menu-item-abh-edit-page";
				}
				if ( $link["key"] === "edit-post" ) {
					$cls[] = "menu-item-abh-edit-post";
				}
				if ( $link["key"] === "shots" ) {
					$cls[] = "menu-item-abh-shots";
				}
				if ( $link["key"] === "signout" ) {
					$cls[] = "menu-item-abh-signout";
				}
				$kept[] = abh_nav_make_item(
					$child,
					$link["label"],
					$link["url"],
					910008,
					$cls
				);
				$child++;
			}
		} elseif ( is_user_logged_in() ) {
			$kept[] = abh_nav_make_item(
				910007,
				"Sign out",
				wp_logout_url( home_url( "/" ) ),
				0,
				array( "menu-item", "menu-item-type-custom", "menu-item-object-custom", "menu-item-abh-signout" )
			);
		}
		return $kept;
	},
	20,
	2
);

/**
 * Member account menu for the right edge of the top shelf bar.
 */
function abh_render_header_account( $login_redirect = "" ) {
	if ( is_page( "register" ) || is_page( 2112 ) ) {
		return;
	}
	if ( is_user_logged_in() ) {
		abh_render_header_account_menu();
	}
}

function abh_header_account_area_markup() {
	if ( is_page( 'register' ) || is_page( 2112 ) || ! is_user_logged_in() ) {
		return '';
	}
	ob_start();
	echo '<div class="header-account-area">';
	abh_render_header_account_menu();
	echo '</div>';
	return ob_get_clean();
}

/**
 * Slim sticky nav: ABH wordmark, shelves, Conjure, account.
 */
function abh_render_header_top_bar() {
	if ( is_admin() || ! abh_header_shows_library_invite() ) {
		return;
	}
	echo '<div class="abh-top-bar">';
	echo '<div class="abh-top-bar-inner grid-container">';
	echo '<div class="abh-header-loop-row">';
	$logo = plugins_url( 'icons/abh-logo.png', __DIR__ . '/nav.php' );
	echo '<div class="abh-header-start">';
	echo '<a class="abh-wordmark" href="' . esc_url( home_url( '/' ) ) . '" aria-label="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="--abh-wordmark-logo:url(\'' . esc_url( $logo ) . '\')">';
	echo '<span class="abh-wordmark-logo" aria-hidden="true"></span></a>';
	echo '</div>';
	echo '<div class="abh-header-mid">';
	abh_render_header_library_invite();
	$nextup = function_exists( 'abh_header_nextup_dock_markup' ) ? abh_header_nextup_dock_markup() : '';
	if ( $nextup !== '' ) {
		echo '<div class="abh-top-bar-nextup">';
		echo $nextup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}
	abh_render_header_invite_tools();
	echo '</div>';
	echo '<div class="abh-top-bar-end">';
	abh_render_header_invite_icons();
	if ( ! is_user_logged_in() ) {
		$abh_library    = function_exists( 'abh_library_someday_url' ) ? abh_library_someday_url() : ( function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' ) );
		$abh_register   = get_permalink( 2112 );
		$abh_invite_url = $abh_register ? $abh_register : wp_registration_url();
		$abh_signin_url = wp_login_url( home_url( '/' ) );
		echo '<div class="abh-header-auth">';
		echo '<a class="header-library-invite-signin" href="' . esc_url( $abh_signin_url ) . '">Sign in</a>';
		echo '<a class="header-library-invite-action" href="' . esc_url( $abh_invite_url ) . '">Join free</a>';
		echo '</div>';
	}
	echo '</div>';
	echo '</div>';
	abh_render_header_discovery_tabs();
	abh_render_header_my_stuff_row();
	echo '<div class="abh-header-search-overlay" hidden>';
	echo '<div class="abh-header-search-slot"></div>';
	echo '<button type="button" class="abh-header-search-close" aria-label="' . esc_attr__( 'Close search', 'abh' ) . '">';
	echo '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
	echo '</button>';
	echo '</div>';
	echo '</div></div>';
}

/**
 * Magazinely's mobile drawer clones #primary-menu and strips id/class from
 * every li/a. Tag the Library row / parent items with data attributes that
 * survive the clone, pin the Library row to the top, and accordion nested
 * menus.
 */
add_filter(
	"nav_menu_link_attributes",
	function ( $atts, $item ) {
		$classes = isset( $item->classes ) ? (array) $item->classes : array();
		if ( in_array( "menu-item-abh-library-top", $classes, true ) ) {
			$atts["data-abh-library"] = "1";
		}
		if ( in_array( "menu-item-abh-admin", $classes, true ) ) {
			$atts["data-abh-admin"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-writeup", $classes, true ) ) {
			$atts["data-abh-edit-writeup"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-movie", $classes, true ) ) {
			$atts["data-abh-edit-movie"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-page", $classes, true ) ) {
			$atts["data-abh-edit-page"] = "1";
		}
		if ( in_array( "menu-item-abh-edit-post", $classes, true ) ) {
			$atts["data-abh-edit-post"] = "1";
		}
		if ( in_array( "menu-item-abh-shots", $classes, true ) ) {
			$atts["data-abh-shots"] = "1";
		}
		if ( in_array( "menu-item-abh-signout", $classes, true ) ) {
			$atts["data-abh-signout"] = "1";
		}
		if ( in_array( "menu-item-has-children", $classes, true ) ) {
			$atts["data-abh-parent"] = "1";
			$atts["aria-expanded"]   = "false";
		}
		return $atts;
	},
	10,
	2
);

add_action(
	"wp_footer",
	function () {
		if ( is_admin() ) {
			return;
		}
		$library = abh_nav_library_url();
		$url     = is_user_logged_in() ? $library : wp_login_url( home_url( '/' ) );
		echo '<template id="abh-mobile-library-item"><li class="abh-mobile-library"><a href="' . esc_url( $url ) . '" data-abh-library="1">Library</a></li></template>';
	},
	5
);

/**
 * Magazinely pins #iot-menu-left at top:0. With the WP admin bar the first
 * drawer item (the Library row) sits underneath it and looks "missing".
 */
add_filter(
	"body_class",
	function ( $classes ) {
		$marks = array( "abh-front-page", "abh-featured-page", "abh-articles-page", "abh-article-page", "abh-profile", "library-entry" );
		$want  = (bool) array_intersect( $marks, $classes );
		if ( ! $want && function_exists( "abh_library_pages" ) && is_page( abh_library_pages() ) ) {
			$want = true;
		}
		if ( $want && ! in_array( "abh-card-page", $classes, true ) ) {
			$classes[] = "abh-card-page";
		}
		return $classes;
	},
	99
);

add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_style(
			'abh-tight-layout-fonts',
			'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600&family=DM+Sans:wght@400;500;600;700&display=swap',
			array(),
			null
		);
		$css = <<<'CSS'
#primary-menu > .menu-item-abh-library-top {
  margin-left: auto !important;
}
#primary-menu > .menu-item-abh-signout,
#primary-menu > .menu-item-abh-shots,
#primary-menu > .menu-item-abh-admin {
  display: none !important;
}
body.admin-bar #iot-menu-left {
  top: 32px !important;
  height: calc(100% - 32px) !important;
}
@media screen and (max-width: 782px) {
  body.admin-bar #iot-menu-left {
    top: 46px !important;
    height: calc(100% - 46px) !important;
  }
}
.iot-menu-left-ul a[data-abh-library="1"] {
  background: transparent !important;
  color: #F4C15A !important;
  border: 0 !important;
  border-radius: 0 !important;
  border-bottom: 1px solid rgba(0, 0, 0, 0.04) !important;
  font-weight: 700 !important;
  font-size: 14px !important;
  display: inline-block !important;
  float: left !important;
  width: 100% !important;
  box-sizing: border-box !important;
  margin: 0 !important;
  padding: 12px 20px !important;
  min-height: 44px;
  line-height: 140% !important;
  box-shadow: none !important;
  transform: none !important;
  justify-content: flex-start !important;
  align-items: center !important;
}
.iot-menu-left-ul a[data-abh-library="1"]:hover,
.iot-menu-left-ul a[data-abh-library="1"]:focus {
  color: #FFD67A !important;
  background: transparent !important;
  transform: none !important;
  box-shadow: none !important;
}
.iot-menu-left-ul > li:has(> a[data-abh-admin="1"]),
.iot-menu-left-ul > li:has(> a[data-abh-shots="1"]) {
  display: list-item !important;
  margin-top: 0.85rem;
  padding-top: 0.65rem;
  border-top: 1px solid rgba(255, 255, 255, 0.18);
}
.iot-menu-left-ul a[data-abh-admin="1"],
.iot-menu-left-ul a[data-abh-shots="1"] {
  display: block !important;
  font-style: italic !important;
}
.iot-menu-left-ul > li:has(> a[data-abh-admin="1"]) > ul a {
  font-style: normal !important;
}
.iot-menu-left-ul > li:has(> a[data-abh-signout="1"]) {
  display: list-item !important;
  margin-top: 0.85rem;
  padding-top: 0.65rem;
  border-top: 1px solid rgba(255, 255, 255, 0.18);
}
.iot-menu-left-ul > li:has(> a[data-abh-admin="1"]) + li:has(> a[data-abh-signout="1"]),
.iot-menu-left-ul > li:has(> a[data-abh-shots="1"]) + li:has(> a[data-abh-signout="1"]) {
  margin-top: 0;
  padding-top: 0;
  border-top: 0;
}
.iot-menu-left-ul a[data-abh-signout="1"],
.iot-menu-left-ul a[data-abh-profile="1"],
.iot-menu-left-ul a[data-abh-services="1"],
.iot-menu-left-ul a[data-abh-journal="1"],
.iot-menu-left-ul a[data-abh-account="1"] {
  display: block !important;
}
.header-library-invite-dock{
  display:grid;
  grid-template-columns:minmax(0,1fr);
  align-items:center;
  overflow:visible;
  min-height:0;
  width:100%;
}
.header-library-invite-hint{
  display:none;
  margin:0 0 0 .15rem;
  color:#9fb2bd;
  font-size:.72rem;
  font-weight:600;
  white-space:nowrap;
}
@media screen and (min-width:900px){
  .header-library-invite-hint{display:inline;}
}
.header-library-invite-dock > .header-library-invite{
  grid-column:1;
  min-width:0;
}
/* Editorial card: Magazinely #page.grid-container is 75rem with cell padding.
   Do not zero #content.grid-padding-x margins — those pull #primary out to the
   75rem edge. Tabs use this padding plus #primary's 16px. Do not re-pad per page. */
body.abh-card-page #secondary,
body.abh-card-page aside.widget-area{display:none!important}
body.abh-card-page #page,
body.abh-card-page #page.site{
  display:block!important;
  margin-top:0!important;
  margin-left:auto;
  margin-right:auto;
  overflow-x:clip;
  width:100%;
  max-width:75rem;
  box-sizing:border-box;
}
body.abh-card-page #primary,
body.abh-card-page #primary.large-8,
body.abh-card-page #primary.medium-8,
body.abh-card-page #primary.content-area,
body.abh-card-page #primary.small-12{
  width:100%!important;
  max-width:100%!important;
  flex:0 0 100%!important;
  flex-basis:100%!important;
  float:none!important;
  margin-top:20px!important;
  padding:18px 16px 18px!important;
  box-sizing:border-box;
}
body.abh-card-page #primary > .site-main,
body.abh-card-page #primary article,
body.abh-card-page #primary .entry-content{
  margin-left:0!important;
  margin-right:0!important;
  padding-left:0!important;
  padding-right:0!important;
}
body.abh-card-page .abh-discovery-tabs,
body.abh-card-page .entry-content .abh-discovery-tabs{
  margin:0!important;
  padding:4px 16px 8px!important;
  box-sizing:border-box;
}
.abh-discovery-tabs,
.entry-content .abh-discovery-tabs{
  display:flex!important;
  flex-wrap:nowrap;
  align-items:center;
  justify-content:flex-start;
  gap:8px;
  width:100%;
  margin:0;
  padding:4px 16px 8px;
  box-sizing:border-box;
  border-bottom:1px solid #1a2332;
  overflow-x:auto;
  float:none!important;
}
.abh-discovery-tabs a.abh-discovery-tabs__tab,
.abh-discovery-tabs a.abh-discovery-tabs__tab:link,
.abh-discovery-tabs a.abh-discovery-tabs__tab:visited,
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab,
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab:link,
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab:visited{
  display:inline-flex!important;
  align-items:center;
  float:none!important;
  width:auto!important;
  margin:0!important;
  padding:8px 12px!important;
  border:0!important;
  border-radius:0!important;
  background:transparent!important;
  color:#667788!important;
  font-size:13px!important;
  font-weight:600!important;
  line-height:1.2;
  text-decoration:none!important;
  white-space:nowrap;
}
.abh-discovery-tabs a.abh-discovery-tabs__tab:hover,
.abh-discovery-tabs a.abh-discovery-tabs__tab:focus-visible,
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab:hover,
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab:focus-visible{
  color:#F4C15A!important;
  background:transparent!important;
  outline:none;
}
.abh-discovery-tabs a.abh-discovery-tabs__tab.is-active,
.abh-discovery-tabs a.abh-discovery-tabs__tab[aria-current="page"],
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab.is-active,
.entry-content .abh-discovery-tabs a.abh-discovery-tabs__tab[aria-current="page"]{
  color:#F4C15A!important;
  background:transparent!important;
}
.abh-discovery-tabs__count{color:inherit;opacity:.72;font-size:11px;font-weight:500;}
.header-library-invite-dock > .abh-discovery-tabs,
.abh-top-bar-inner > .abh-discovery-tabs,
.abh-top-bar-inner > .abh-header-nav-row{
  grid-column:1;
  display:flex;
  align-items:center;
  gap:8px;
  margin:2px 0 0;
  padding:4px 8px 8px;
  border-bottom:1px solid #1a2332;
  overflow-x:auto;
}
.abh-top-bar-inner > .abh-header-nav-row{
  justify-content:flex-end;
}
.abh-top-bar-inner > .abh-discovery-tabs .abh-my-stuff-slot,
.abh-header-loop-nav .abh-my-stuff-slot,
.abh-library-loop-nav .abh-my-stuff-slot{
  margin-left:auto;
}
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab,
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab:link,
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab:visited,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab:link,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab:visited{
  color:#667788!important;
  font-size:13px;
  font-weight:600;
  line-height:1.2;
  text-decoration:none;
  padding:8px 12px;
  border:0;
  border-radius:0;
  background:transparent;
}
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab:hover,
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab:focus-visible,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab:hover,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab:focus-visible{
  color:#F4C15A!important;
  background:transparent;
  outline:none;
}
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab.is-active,
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__tab[aria-current="page"],
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab.is-active,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__tab[aria-current="page"]{
  color:#F4C15A!important;
  background:transparent;
  border:0;
}
.header-library-invite-dock > .abh-discovery-tabs .abh-discovery-tabs__count,
.abh-top-bar-inner > .abh-discovery-tabs .abh-discovery-tabs__count{
  color:inherit;
  opacity:.72;
  font-size:11px;
  font-weight:500;
}
.header-library-invite-tools{
  flex:0 0 auto;
  display:flex;
  align-items:center;
  align-self:center;
  gap:10px;
}
.header-library-invite-stack{
  flex:0 0 auto;
  display:flex;
  align-items:center;
  align-self:center;
  gap:8px;
}
.header-library-invite-search{
  position:absolute;
  width:1px;
  height:1px;
  overflow:hidden;
  clip:rect(0,0,0,0);
  clip-path:inset(50%);
  visibility:hidden;
  pointer-events:none;
}
.header-library-invite-sawit-wrap{
  flex:0 0 auto;
  display:flex;
  align-items:center;
  align-self:center;
  position:relative;
  z-index:8;
  margin-left:0;
}
.abh-top-bar:has(.abh-movie-search.is-sheet-open) .header-library-invite-tools{
  visibility:hidden;
  pointer-events:none;
}
.abh-top-bar:has(.abh-movie-search.is-sheet-open) .abh-my-stuff-slot{
  visibility:hidden;
  pointer-events:none;
}
.abh-my-stuff-slot{
  display:flex;
  align-items:center;
  gap:10px;
  flex:0 0 auto;
  order:3;
  position:relative;
  z-index:12;
}
body:has(.abh-header-loop-row .abh-my-stuff-slot) .abh-library-loop-nav .abh-my-stuff-slot,
body:has(.abh-header-loop-row .abh-my-stuff-slot) .abh-header-loop-nav .abh-my-stuff-slot,
body:has(.abh-header-loop-row .abh-my-stuff-slot) nav[aria-label="Picks and shelves"] .abh-my-stuff-slot,
body:has(.abh-header-loop-row .abh-my-stuff-slot) .abh-discovery-tabs .abh-my-stuff-slot{display:none!important;}
.header-library-invite-rule{
  width:1px;
  height:18px;
  background:#2a3a4a;
  flex:0 0 auto;
}
.abh-my-stuff{position:relative;}
.abh-my-stuff>summary{
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:2px;
  margin:0;
  padding:0;
  width:auto;
  height:36px;
  min-width:36px;
  min-height:36px;
  border:0;
  border-radius:0;
  background:transparent;
  color:#e8eff4;
  overflow:visible;
  list-style:none;
  cursor:pointer;
  box-sizing:border-box;
}
.abh-my-stuff-caret{
  display:flex;
  align-items:center;
  justify-content:center;
  width:8px;
  height:8px;
  flex:0 0 8px;
  color:inherit;
  transform-origin:50% 45%;
  transition:transform .12s ease;
}
.abh-my-stuff-caret svg{display:block;width:8px;height:8px;}
.abh-my-stuff[open]>.abh-my-stuff-toggle .abh-my-stuff-caret{transform:rotate(180deg);}
.abh-my-stuff>summary::-webkit-details-marker{display:none;}
.abh-my-stuff>summary::after,
.abh-my-stuff>summary::before{display:none!important;content:none!important;}
.abh-my-stuff-toggle > .abh-library-action-svg{
  width:36px;
  height:36px;
  color:inherit;
  overflow:visible;
  display:block;
}
.abh-my-stuff>summary:hover,
.abh-my-stuff>summary:focus-visible,
.abh-my-stuff[open]>summary{color:#F4C15A;outline:none;}
.abh-my-stuff-menu{display:none;}
.abh-my-stuff[open]>.abh-my-stuff-menu{
  display:flex;
  flex-direction:column;
  position:absolute;
  top:calc(100% + 4px);
  right:0;
  min-width:168px;
  margin:0;
  padding:4px 0;
  background:#1a2332;
  border:1px solid #2a3a4a;
  border-radius:8px;
  box-shadow:0 8px 24px rgba(0,0,0,.4);
  z-index:40;
}
.abh-my-stuff-menu a,
.abh-my-stuff-menu a:link,
.abh-my-stuff-menu a:visited{
  display:block;
  padding:8px 14px;
  color:#e8eff4!important;
  font-size:12px;
  font-weight:500;
  line-height:1.2;
  text-decoration:none;
  white-space:nowrap;
}
.abh-my-stuff-menu a:hover,
.abh-my-stuff-menu a:focus-visible{
  background:transparent;
  color:#F4C15A!important;
  -webkit-text-fill-color:#F4C15A;
  outline:none;
}
.abh-my-stuff-menu a.is-current,
.abh-my-stuff-menu a.is-current:link,
.abh-my-stuff-menu a.is-current:visited,
.abh-my-stuff-menu a.is-current:hover,
.abh-my-stuff-menu a[aria-current="page"],
.abh-my-stuff-menu a[aria-current="page"]:link,
.abh-my-stuff-menu a[aria-current="page"]:visited,
.abh-my-stuff-menu a[aria-current="page"]:hover{
  background:transparent!important;
  color:#F4C15A!important;
  -webkit-text-fill-color:#F4C15A;
  outline:none;
}
.abh-my-stuff-rule{height:1px;margin:4px 0;background:#2a3a4a;}
.abh-my-stuff-tally{font-weight:500;opacity:.72;}
.abh-my-stuff-menu a.is-current .abh-my-stuff-tally,
.abh-my-stuff-menu a[aria-current="page"] .abh-my-stuff-tally{color:inherit;opacity:1;}
.abh-my-stuff-phone{display:none;}
.abh-my-stuff-menu a.abh-my-stuff-phone{display:none;}
@keyframes abh-dock-pulse{
  0%,64%,100%{box-shadow:0 0 0 0 rgba(244,193,90,0);}
  78%{box-shadow:0 0 16px 2px rgba(244,193,90,.45);}
}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open{animation:abh-dock-pulse 5.5s ease-in-out infinite;}
@media (prefers-reduced-motion:reduce){
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open{animation:none;}
  .abh-header-search-toggle,
  .abh-header-search-toggle:hover,
  .abh-header-search-toggle:focus-visible,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open:hover .abh-conjure-dock-wrap,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open:focus-visible .abh-conjure-dock-wrap,
  .header-library-invite-stack .abh-conjure-stack-progress,
  .header-library-invite-sawit,
  .header-library-invite-icon,
  .header-library-invite-icons .abh-my-stuff>summary,
  .header-library-invite-icons a:hover,
  .header-library-invite-icons a:focus-visible,
  .header-library-invite-icons .abh-my-stuff>summary:hover,
  .header-library-invite-icons .abh-my-stuff>summary:focus-visible,
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open,
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:hover,
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:focus-visible,
  .abh-nextup-dock-compact,
  .abh-nextup-dock-compact:hover,
  .abh-nextup-dock-compact:focus-visible{
    transition:none!important;
    transform:none!important;
  }
}
@media screen and (max-width:480px){
  .abh-my-stuff>summary{
    width:auto;
    height:28px;
    min-width:28px;
    min-height:28px;
  }
  .abh-my-stuff-toggle > .abh-library-action-svg{width:28px;height:28px;}
}
.abh-top-bar-conjure{
  flex:0 0 auto;
  display:flex;
  align-items:center;
  align-self:center;
  position:relative;
  z-index:12;
  overflow:visible;
  --abh-invite-chip:48px;
}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-wand{
  width:100%;
  height:100%;
  flex:0 0 auto;
  z-index:2;
}
.abh-top-bar-conjure #abh-conjure-dock,
.abh-top-bar-conjure .abh-conjure-dock-open{
  pointer-events:auto;
}
.abh-header-loop-row .abh-conjure-stack-progress .abh-stack-info{
  display:none !important;
}
.abh-top-bar-sawit,
.header-library-invite-sawit-wrap{
  flex:0 0 auto;
  display:flex;
  align-items:center;
  align-self:center;
  overflow:visible;
}
.header-library-invite-sawit{
  display:inline-flex;
  flex-direction:column-reverse;
  align-items:center;
  justify-content:center;
  gap:var(--abh-count-gap, 2px);
  margin:0;
  padding:0 2px;
  text-decoration:none;
  color:#e8eff4;
  line-height:1;
  overflow:visible;
}
.header-library-invite-sawit-mark{
  position:relative;
  display:flex;
  align-items:center;
  justify-content:center;
  overflow:visible;
}
.abh-saw-tick-flash{
  position:absolute;
  inset:-6px;
  border-radius:50%;
  border:2px solid #F4C15A;
  opacity:0;
  pointer-events:none;
}
.abh-saw-tick-flash.is-fire{animation:abh-stack-tick-ring .7s ease-out forwards;}
.header-library-invite-sawit.is-pop .abh-saw-tv-icon,
.header-library-invite-icon.is-pop .abh-library-action-svg{
  animation:abh-stack-ring-pop .6s cubic-bezier(.22,1.35,.32,1);
}
.header-library-invite-sawit-count.is-bump,
.header-library-invite-icon-count.is-bump{
  color:#F4C15A;
  animation:abh-stack-count-bump .55s cubic-bezier(.22,1.35,.32,1);
}
@keyframes abh-stack-count-bump{
  0%{transform:scale(1);}
  28%{transform:scale(1.38);}
  100%{transform:scale(1);}
}
@keyframes abh-stack-ring-pop{
  0%{transform:scale(1);filter:drop-shadow(0 0 0 transparent);}
  32%{transform:scale(1.2);filter:drop-shadow(0 0 12px rgba(244,193,90,.9));}
  100%{transform:scale(1);filter:drop-shadow(0 0 0 transparent);}
}
@keyframes abh-stack-tick-ring{
  0%{transform:scale(1);opacity:1;box-shadow:0 0 0 0 rgba(244,193,90,.7);}
  100%{transform:scale(1.7);opacity:0;box-shadow:0 0 18px 6px rgba(244,193,90,0);}
}
.header-library-invite-sawit:hover,
.header-library-invite-sawit:focus-visible,
.header-library-invite-sawit.is-current{
  color:#F4C15A;
  outline:none;
  text-decoration:none;
}
.header-library-invite-sawit:hover .abh-saw-tv-icon,
.header-library-invite-sawit:focus-visible .abh-saw-tv-icon,
.header-library-invite-sawit.is-current .abh-saw-tv-icon,
.header-library-invite-sawit:hover .abh-saw-tv-eye,
.header-library-invite-sawit:focus-visible .abh-saw-tv-eye,
.header-library-invite-sawit.is-current .abh-saw-tv-eye,
.header-library-invite-sawit:hover .abh-saw-tv-icon .abh-library-action-svg,
.header-library-invite-sawit:focus-visible .abh-saw-tv-icon .abh-library-action-svg,
.header-library-invite-sawit.is-current .abh-saw-tv-icon .abh-library-action-svg{
  color:#F4C15A;
}
.header-library-invite-sawit:hover .abh-saw-tv-eye-open path,
.header-library-invite-sawit:focus-visible .abh-saw-tv-eye-open path,
.header-library-invite-sawit.is-current .abh-saw-tv-eye-open path,
.header-library-invite-sawit:hover .abh-saw-tv-eye-open circle,
.header-library-invite-sawit:focus-visible .abh-saw-tv-eye-open circle,
.header-library-invite-sawit.is-current .abh-saw-tv-eye-open circle{
  stroke:#F4C15A;
}
.header-library-invite-sawit:hover .abh-saw-tv-eye-shut path,
.header-library-invite-sawit:focus-visible .abh-saw-tv-eye-shut path,
.header-library-invite-sawit.is-current .abh-saw-tv-eye-shut path{
  fill:#F4C15A;
}
.header-library-invite-sawit-count{
  font-size:11px;
  font-weight:700;
  font-variant-numeric:tabular-nums;
  letter-spacing:-.02em;
  line-height:1;
  text-align:center;
  color:#e8eff4;
}
.header-library-invite-sawit-count[data-digits="4"]{letter-spacing:-.04em;}
.header-library-invite-sawit-count[data-digits="5"],
.header-library-invite-sawit-count[data-digits="6"]{
  font-size:12px;
  letter-spacing:-.06em;
}
.header-library-invite-sawit .abh-saw-tv-icon{
  position:relative;
  display:flex;
  align-items:center;
  justify-content:center;
  width:36px;
  height:36px;
  flex:0 0 36px;
  overflow:visible;
  color:#e8eff4;
}
.header-library-invite-sawit .abh-saw-tv-icon .abh-library-action-svg{
  display:block;
  width:36px;
  height:36px;
  overflow:visible;
  color:inherit;
}
.abh-saw-tv-eye{
  display:flex;
  align-items:center;
  justify-content:center;
  overflow:visible;
}
.abh-saw-tv-eye-shut{
  position:absolute;
  inset:0;
  opacity:0;
  pointer-events:none;
}
.abh-saw-tv-icon.is-blink .abh-saw-tv-eye-open{animation:abh-saw-eye-open .42s steps(1,end);}
.abh-saw-tv-icon.is-blink .abh-saw-tv-eye-shut{animation:abh-saw-eye-shut .42s steps(1,end);}
@keyframes abh-saw-eye-open{0%,18%,100%{opacity:1}8%,28%{opacity:0}}
@keyframes abh-saw-eye-shut{0%,18%,100%{opacity:0}8%,28%{opacity:1}}
@media (prefers-reduced-motion:reduce){
  .abh-saw-tv-icon.is-blink .abh-saw-tv-eye-open,
  .abh-saw-tv-icon.is-blink .abh-saw-tv-eye-shut,
  .header-library-invite-sawit.is-pop .abh-saw-tv-icon,
  .header-library-invite-sawit-count.is-bump,
  .abh-saw-tick-flash.is-fire,
  .abh-header-loop-row .abh-conjure-stack-progress.is-pop .header-library-invite-stack-mark .abh-library-action-svg{animation:none;}
}
.header-library-invite,
.nav-bar-inner .header-library-invite{
  --abh-invite-chip:52px;
  --abh-count-gap:2px;
  min-height:0;
  padding:0!important;
  gap:10px;
  border:0;
  background:transparent;
}
.abh-header-loop-row .abh-conjure-stack-progress{
  display:inline-flex;
  flex-direction:column;
  align-items:center;
  justify-content:center;
  width:auto;
  max-width:none;
  margin:0;
  padding:0 2px;
  gap:var(--abh-count-gap, 2px);
  flex:0 0 auto;
  text-decoration:none;
  color:#e8eff4;
  line-height:1;
  overflow:visible;
}
.header-library-invite-stack-mark{
  position:relative;
  display:flex;
  align-items:center;
  justify-content:center;
  overflow:visible;
}
.abh-header-loop-row .abh-conjure-stack-progress .abh-library-action-svg{
  display:block;
  width:36px;
  height:36px;
  overflow:visible;
  color:inherit;
}
.abh-header-loop-row .abh-conjure-stack-progress:hover,
.abh-header-loop-row .abh-conjure-stack-progress:focus-visible,
.abh-header-loop-row .abh-conjure-stack-progress.is-current{
  color:#F4C15A;
  outline:none;
  text-decoration:none;
}
.abh-header-loop-row .abh-conjure-stack-progress:hover .abh-library-action-svg,
.abh-header-loop-row .abh-conjure-stack-progress:focus-visible .abh-library-action-svg,
.abh-header-loop-row .abh-conjure-stack-progress.is-current .abh-library-action-svg{
  color:#F4C15A;
}
.abh-header-loop-row .abh-conjure-stack-progress:hover .abh-library-action-svg path,
.abh-header-loop-row .abh-conjure-stack-progress:focus-visible .abh-library-action-svg path,
.abh-header-loop-row .abh-conjure-stack-progress.is-current .abh-library-action-svg path{
  stroke:#F4C15A;
}
.abh-header-loop-row .abh-conjure-stack-progress.is-pop .header-library-invite-stack-mark .abh-library-action-svg{
  animation:abh-stack-ring-pop .6s cubic-bezier(.22,1.35,.32,1);
}
.abh-header-loop-row .abh-conjure-stack-progress .abh-stack-info{
  display:none !important;
}
.abh-header-loop-row .abh-stack-title{display:none;}
.abh-header-loop-row .abh-stack-tier{
  display:block;
  font-size:10px;
  font-weight:700;
  letter-spacing:.14em;
  line-height:1.2;
  color:#F4C15A;
  white-space:nowrap;
}
.abh-header-loop-row .abh-stack-next{
  display:block;
  font-size:12px;
  font-weight:500;
  line-height:1.25;
  color:rgba(238,244,248,.72);
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.abh-header-loop-row .abh-stack-next strong{
  display:inline;
  font-size:inherit;
  line-height:inherit;
  color:#F4C15A;
  font-weight:700;
}
html[data-abh-theme="dark"] .abh-header-loop-row .abh-stack-tier{color:#F4C15A!important;}
html[data-abh-theme="dark"] .abh-header-loop-row .abh-stack-next{color:#9fb2bd!important;}
html[data-abh-theme="dark"] .abh-header-loop-row .abh-stack-next strong{color:#F4C15A!important;}
.abh-header-loop-row .abh-stack-ring{
  display:none;
}
.abh-header-loop-row a.abh-conjure-stack-progress .abh-stack-ring-count,
.abh-header-loop-row a.abh-conjure-stack-progress .abh-conjure-stack-progress-count{
  font-size:11px;
  font-weight:700;
  font-variant-numeric:tabular-nums;
  letter-spacing:-.02em;
  line-height:1;
  text-align:center;
  color:#e8eff4;
}
.abh-header-loop-row a.abh-conjure-stack-progress:hover .abh-stack-ring-count,
.abh-header-loop-row a.abh-conjure-stack-progress:focus-visible .abh-stack-ring-count,
.abh-header-loop-row a.abh-conjure-stack-progress.is-current .abh-stack-ring-count,
.abh-header-loop-row a.abh-conjure-stack-progress:hover .abh-conjure-stack-progress-count,
.abh-header-loop-row a.abh-conjure-stack-progress:focus-visible .abh-conjure-stack-progress-count,
.abh-header-loop-row a.abh-conjure-stack-progress.is-current .abh-conjure-stack-progress-count,
.abh-header-loop-row a.abh-conjure-stack-progress .abh-stack-ring-count.is-bump{
  color:#F4C15A;
}
.abh-header-loop-row .abh-stack-ring-count[data-digits="5"],
.abh-header-loop-row .abh-stack-ring-count[data-digits="6"]{
  font-size:12px;
  letter-spacing:-.06em;
}
@media screen and (max-width:768px){
  .header-library-invite,
  .nav-bar-inner .header-library-invite{--abh-invite-chip:44px;--abh-count-gap:2px;padding:0;flex-wrap:nowrap;}
  .abh-header-loop-row .abh-conjure-stack-progress .abh-stack-info{display:none;}
  .abh-header-loop-row .abh-stack-ring-count,
  .abh-header-loop-row .abh-conjure-stack-progress-count{font-size:13px;}
  .abh-header-loop-row .abh-stack-ring-count[data-digits="5"],
  .abh-header-loop-row .abh-stack-ring-count[data-digits="6"]{font-size:11px;letter-spacing:-.05em;}
}
@media screen and (max-width:720px){
  /* Bookmark/eye keep the count under the glyph so the search field can breathe.
     Keep the whole invite on one row so the eye does not drop under the menu. */
  .header-library-invite,
  .nav-bar-inner .header-library-invite{
    --abh-count-gap:2px;
    flex-wrap:nowrap!important;
    align-items:center;
    padding:0;
    gap:6px;
  }
  .header-library-invite-search{flex:0 0 0;min-width:0;padding:0;}
  .header-library-invite-sawit-wrap{margin-left:0;}
  .abh-header-loop-row .abh-conjure-stack-progress{
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:var(--abh-count-gap, 2px);
    padding:0 2px;
  }
  .header-library-invite-sawit{
    flex-direction:column-reverse;
    align-items:center;
    justify-content:center;
    gap:var(--abh-count-gap, 2px);
    padding:0 2px;
  }
  .abh-header-loop-row .abh-conjure-stack-progress .abh-library-action-svg,
  .header-library-invite-sawit .abh-saw-tv-icon,
  .header-library-invite-sawit .abh-saw-tv-icon .abh-library-action-svg{
    width:28px;
    height:28px;
    flex-basis:28px;
  }
  .header-library-invite-sawit .abh-saw-tv-icon{flex:0 0 28px;}
  .abh-header-loop-row .abh-stack-ring-count,
  .abh-header-loop-row .abh-conjure-stack-progress-count,
  .header-library-invite-sawit-count{
    font-size:11px;
    line-height:1;
    text-align:center;
  }
  .abh-header-loop-row .abh-stack-ring-count[data-digits="3"],
  .header-library-invite-sawit-count[data-digits="3"]{font-size:11px;letter-spacing:-.03em;}
  .abh-header-loop-row .abh-stack-ring-count[data-digits="4"],
  .header-library-invite-sawit-count[data-digits="4"]{font-size:10px;letter-spacing:-.04em;}
  .abh-header-loop-row .abh-stack-ring-count[data-digits="5"],
  .abh-header-loop-row .abh-stack-ring-count[data-digits="6"],
  .header-library-invite-sawit-count[data-digits="5"],
  .header-library-invite-sawit-count[data-digits="6"]{font-size:9px;letter-spacing:-.06em;}
}
.abh-top-bar a.abh-wordmark,
.abh-top-bar a.abh-wordmark:visited{
  flex:0 0 auto;
  display:inline-flex;
  align-items:center;
  margin:0 4px 0 0;
  padding:2px 0;
  color:#eef4f8;
  line-height:0;
  text-decoration:none;
  transition:color .12s ease;
}
.abh-wordmark-logo{
  display:block;
  width:110px;
  height:66px;
  flex:0 0 auto;
  color:inherit;
  background-color:currentColor;
  -webkit-mask:var(--abh-wordmark-logo) center / contain no-repeat;
  mask:var(--abh-wordmark-logo) center / contain no-repeat;
  transition:color .12s ease,background-color .12s ease;
}
.abh-top-bar a.abh-wordmark:hover,
.abh-top-bar a.abh-wordmark:focus-visible{
  color:#F4C15A;
  outline:none;
}
.abh-top-bar a.abh-wordmark:hover .abh-wordmark-logo,
.abh-top-bar a.abh-wordmark:focus-visible .abh-wordmark-logo{
  color:#F4C15A;
  background-color:#F4C15A;
}
@media screen and (max-width:720px){
  .abh-wordmark-logo{width:88px;height:53px;}
}
.abh-top-bar-end{
  display:flex;
  align-items:center;
  gap:8px 10px;
  flex:0 0 auto;
  grid-area:end;
  justify-self:end;
  margin-left:0;
}
.abh-header-auth{
  display:flex;
  align-items:center;
  gap:8px 10px;
  flex:0 0 auto;
  min-width:0;
}
.abh-header-auth .header-library-invite-signin,
.abh-header-auth .header-library-invite-signin:visited{
  flex:0 0 auto;
  color:#fff;
  font-size:.88rem;
  font-weight:700;
  line-height:1;
  text-decoration:none;
  white-space:nowrap;
}
.abh-header-auth .header-library-invite-signin:hover,
.abh-header-auth .header-library-invite-signin:focus-visible{
  color:#F4C15A;
  outline:none;
}
.abh-header-auth .header-library-invite-action,
.abh-header-auth .header-library-invite-action:visited{
  flex:0 0 auto;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  padding:8px 14px;
  border-radius:999px;
  border:2px solid #B67818;
  background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%);
  color:#2A4657;
  font-size:.82rem;
  font-weight:700;
  line-height:1.2;
  text-decoration:none;
  white-space:nowrap;
  box-shadow:0 1px 3px rgba(0,0,0,.25);
}
.abh-header-auth .header-library-invite-action:hover,
.abh-header-auth .header-library-invite-action:focus-visible{
  background:linear-gradient(180deg,#FFD67A 0%,#E1A33B 100%);
  border-color:#C98C28;
  color:#2A4657;
  outline:none;
}
@media screen and (max-width:768px){
  .abh-header-auth{gap:6px;}
  .abh-header-auth .header-library-invite-signin{font-size:.8rem;}
  .abh-header-auth .header-library-invite-action,
  .abh-header-auth .header-library-invite-action:visited{padding:7px 11px;font-size:.78rem;}
}
.iot-menu-left-open,
button.iot-menu-left-open,
.abh-header-loop-row > .iot-menu-left-open,
.header-library-invite .iot-menu-left-open,
#site-navigation .iot-menu-left-open,
#iot-menu-left,
.iot-menu-left-filter{
  display:none!important;
}
.abh-header-icon{
  display:none;
  appearance:none;
  -webkit-appearance:none;
  position:relative;
  box-sizing:border-box;
  width:36px;
  height:36px;
  margin:0;
  padding:0;
  border:none;
  border-radius:50%;
  background:none;
  color:#8899aa;
  cursor:pointer;
  align-items:center;
  justify-content:center;
  flex:0 0 auto;
}
.abh-header-icon .abh-library-action-svg,
.abh-header-icon .abh-header-icon-svg{
  display:block;
  width:18px;
  height:18px;
}
.abh-header-icon-badge{
  position:absolute;
  top:0;
  right:0;
  display:flex;
  align-items:center;
  justify-content:center;
  min-width:16px;
  height:16px;
  padding:0 4px;
  border-radius:8px;
  background:#c8a44e;
  color:#0e1a28;
  font-size:9px;
  font-weight:500;
  line-height:1;
  box-sizing:border-box;
}
.abh-header-icon-badge[hidden]{display:none!important;}
.abh-nextup-dock-compact{
  color:#c8a44e;
  border:none;
}
.abh-nextup-dock-compact .abh-library-action-svg{
  width:22px;
  height:22px;
}
.abh-nextup-dock-pop{
  position:absolute;
  top:calc(100% + 8px);
  right:0;
  z-index:40;
  display:flex;
  flex-direction:column;
  align-items:stretch;
  gap:8px;
  padding:10px 12px;
  border:1px solid rgba(200,164,78,.35);
  border-radius:12px;
  background:#0e1a28;
  box-shadow:0 12px 28px rgba(0,0,0,.45);
}
.abh-nextup-dock-pop[hidden]{display:none!important;}
.abh-nextup-dock-pop-posters{display:flex;align-items:center;gap:4px;}
.abh-nextup-dock-pop-posters img,
.abh-nextup-dock-pop-posters .abh-nextup-dock-slot{
  display:block;
  width:36px;
  height:54px;
  object-fit:cover;
  border:1px solid rgba(244,193,90,.55);
  border-radius:3px;
  background:#0c161c;
  box-sizing:border-box;
}
.abh-nextup-dock-pop-open{
  appearance:none;
  -webkit-appearance:none;
  margin:0;
  padding:4px 0 0;
  border:0;
  background:transparent;
  color:#c8a44e;
  font-size:12px;
  font-weight:600;
  text-align:right;
  cursor:pointer;
}
.abh-header-search-overlay{
  display:none;
}
.abh-nextup-dock-compact{display:none;}
@media screen and (max-width:640px){
  .navigation-outer-wrapper .nav-bar-inner{
    padding-top:6px!important;
    padding-bottom:6px!important;
  }
  .abh-top-bar-inner{position:relative;}
  .abh-header-loop-row{
    grid-template-columns:minmax(0,1fr) auto minmax(0,1fr);
    grid-template-areas:"mark mid end";
  }
  .abh-top-bar .abh-top-bar-conjure{
    display:flex!important;
    --abh-invite-chip:36px;
  }
  .abh-nextup-dock-compact,
  .abh-nextup-dock-pop{display:none!important;}
  .abh-nextup-dock-strip{display:flex!important;}
  .abh-top-bar-nextup{
    --abh-nextup-preview-w:24px;
    --abh-nextup-preview-h:36px;
    width:auto;
    height:36px;
    flex:0 0 auto;
  }
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open{
    display:flex!important;
    min-width:0;
    min-height:36px;
    height:36px;
  }
  #abh-nextup-dock{position:relative;}
  .abh-top-bar-end{gap:8px;}
  body.is-abh-header-search .abh-header-search-overlay{
    display:flex;
    align-items:center;
    gap:8px;
    position:absolute;
    left:0;
    right:0;
    top:0;
    bottom:0;
    z-index:2;
    padding:8px 14px;
    background:#0e1a28;
    box-sizing:border-box;
  }
  body.is-abh-header-search .abh-header-search-slot{flex:1 1 auto;min-width:0;}
  body.is-abh-header-search .abh-header-search-slot .abh-movie-search{
    width:100%;
  }
  body.is-abh-header-search .abh-header-search-slot .abh-movie-search-box,
  body.is-abh-header-search .abh-header-search-slot .abh-movie-search-query{
    width:100%;
  }
  body.is-abh-header-search .abh-header-search-slot .abh-movie-search-field{
    width:100%;
    background:#0a1420;
    border:1px solid rgba(200,164,78,.27);
    border-radius:20px;
    padding:4px 4px 4px 14px;
  }
  body.is-abh-header-search .abh-header-search-slot input[type="search"]{
    padding-right:48px;
  }
  body.is-abh-header-search .abh-header-search-slot .abh-movie-search-submit{
    right:4px!important;
    left:auto!important;
  }
  body.is-abh-header-search .abh-header-search-slot .abh-movie-search-sheet-head{display:none!important;}
  body.is-abh-header-search .abh-header-search-overlay{z-index:6;}
  .abh-header-search-close{
    appearance:none;
    -webkit-appearance:none;
    display:flex;
    align-items:center;
    justify-content:center;
    width:36px;
    height:36px;
    margin:0;
    padding:0;
    border:0;
    border-radius:50%;
    background:none;
    color:#889;
    cursor:pointer;
    flex:0 0 auto;
  }
}
.abh-top-bar-nextup{
  display:flex;
  align-items:center;
  overflow:visible;
  position:relative;
  z-index:3;
  /* The preview tapes stand as tall as the wordmark beside them: 66px is
     .abh-wordmark-logo's height on desktop, and the width keeps the 2:3 tape
     shape. Both shrink with the logo at 720px, below. */
  --abh-nextup-preview-w:44px;
  --abh-nextup-preview-h:66px;
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters img,
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-slot{
  width:var(--abh-nextup-preview-w);
  height:var(--abh-nextup-preview-h);
  flex-basis:var(--abh-nextup-preview-w);
  min-width:var(--abh-nextup-preview-w);
  max-width:var(--abh-nextup-preview-w);
}
@media screen and (max-width:720px){
  /* .abh-wordmark-logo drops to 88x53 here; the tapes follow it down so four
     of them still fit beside Conjure on a 320px screen. */
  .abh-top-bar-nextup{
    --abh-nextup-preview-w:32px;
    --abh-nextup-preview-h:53px;
  }
}
@media screen and (max-width:768px){
  .abh-top-bar-conjure{--abh-invite-chip:46px;}
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open{
    width:46px;
    height:46px;
    min-width:46px;
    min-height:46px;
    padding:0;
    flex-direction:row;
    aspect-ratio:1 / 1;
  }
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{
    width:46px;
    height:46px;
    min-width:46px;
    min-height:46px;
    max-width:46px;
    max-height:46px;
    flex:0 0 46px;
    aspect-ratio:1 / 1;
    border-radius:50%;
  }
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-mark{
    inset:0;
    width:auto;
    height:auto;
    min-width:0;
    min-height:0;
    max-width:none;
    max-height:none;
    flex:none;
  }
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-wand{
    width:100%;
    height:100%;
    flex:0 0 auto;
  }
  .abh-header-loop-row .abh-stack-ring{display:none;}
  .abh-top-bar-end{gap:6px;min-width:0;}
}
@media screen and (max-width:480px){
  .abh-top-bar-nextup{
    --abh-nextup-preview-w:28px;
    --abh-nextup-preview-h:42px;
  }
  .abh-top-bar-conjure{--abh-invite-chip:46px;}
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{
    width:46px;
    height:46px;
    min-width:46px;
    min-height:46px;
    max-width:46px;
    max-height:46px;
    flex:0 0 46px;
  }
}
.abh-top-bar{
  position:sticky;
  top:0;
  z-index:510;
  width:100%;
  background:var(--abh-bg,#0c161c);
  border-bottom:1px solid rgba(244,193,90,.28);
  padding-top:env(safe-area-inset-top,0px);
  color:var(--abh-text,#eef4f8);
  overflow:visible;
}
body.admin-bar .abh-top-bar{
  top:32px;
}
@media screen and (max-width:782px){
  body.admin-bar .abh-top-bar{
    top:46px;
  }
}
.navigation-wrapper,
header#masthead,
.top-header-wrapper{
  display:none!important;
}
.navigation-outer-wrapper{
  position:sticky!important;
  top:0!important;
  z-index:500;
  background:transparent!important;
  padding-top:env(safe-area-inset-top,0px);
}
body.admin-bar .navigation-outer-wrapper{
  top:32px!important;
  padding-top:env(safe-area-inset-top,0px);
}
@media screen and (max-width:782px){
  body.admin-bar .navigation-outer-wrapper{
    top:46px!important;
  }
}
body.admin-bar header#masthead{
  margin-top:0!important;
}
.navigation-outer-wrapper:has(.abh-movie-search.is-sheet-open),
.abh-top-bar:has(.abh-movie-search.is-sheet-open){
  z-index:100001;
}
.navigation-outer-wrapper{
  display:none!important;
}
.abh-top-bar-inner{
  width:100%;
  max-width:75rem;
  margin-left:auto;
  margin-right:auto;
  box-sizing:border-box;
}
.abh-header-loop-row{
  display:grid;
  grid-template-columns:auto minmax(0,1fr) auto;
  grid-template-areas:"mark search end";
  align-items:center;
  column-gap:8px;
  row-gap:6px;
  width:100%;
  min-width:0;
  min-height:0;
  padding:4px 0;
  box-sizing:border-box;
  overflow:visible;
}
.abh-header-loop-row:has(.abh-header-loop-nav){
  grid-template-areas:
    "mark search end"
    "nav nav nav";
}
.abh-header-loop-row .abh-wordmark{
  grid-area:mark;
  justify-self:start;
}
.abh-header-loop-row .header-library-invite-dock{
  grid-area:search;
  min-width:0;
  width:auto;
  display:flex;
  align-items:center;
  overflow:hidden;
}
.abh-header-loop-row .header-library-invite{
  flex:0 0 auto;
  min-width:0;
  width:auto;
}
.abh-header-loop-row .abh-top-bar-end{
  grid-area:end;
  justify-self:end;
}
.abh-loop-nav-short{display:none;}
.abh-loop-nav-long,.abh-loop-nav-short{font:inherit!important;font-size:inherit!important;font-weight:inherit!important;color:inherit!important;letter-spacing:inherit;line-height:inherit;}
@media screen and (max-width:720px){
.abh-loop-nav-long{display:none;}
.abh-loop-nav-short{display:inline;}
}
.abh-header-loop-nav{
  grid-area:nav;
}
.abh-header-loop-row .header-account-area,
.abh-top-bar-end .header-account-area{
  display:none!important;
}
@media screen and (max-width:63.9375em){
  .iot-menu-left-open,
  button.iot-menu-left-open,
  .abh-header-loop-row > .iot-menu-left-open,
  .header-library-invite .iot-menu-left-open,
  #site-navigation .iot-menu-left-open{display:none!important;}
}
.abh-header-loop-nav .abh-conjure-stack-progress{
  display:inline-flex!important;
  align-items:center;
  justify-content:flex-start;
  width:auto;
  max-width:none;
  margin:0;
  padding:0;
  gap:.42rem;
  text-decoration:none;
  color:inherit;
}
.abh-header-loop-nav .abh-stack-ring{
  position:relative;
  width:28px;
  height:28px;
  flex:0 0 28px;
}
.abh-header-loop-nav .abh-stack-ring-svg{
  width:100%;
  height:100%;
  transform:rotate(-90deg);
  display:block;
}
.abh-header-loop-nav .abh-stack-ring-track,
.abh-header-loop-nav .abh-stack-ring-fill{fill:none;stroke-width:2.5;}
.abh-header-loop-nav .abh-stack-ring-track{stroke:rgba(255,255,255,.08);}
.abh-header-loop-nav .abh-stack-ring-fill{stroke:#F4C15A;stroke-linecap:round;}
.abh-header-loop-nav .abh-stack-ring-center{
  position:absolute;
  inset:0;
  display:flex;
  align-items:center;
  justify-content:center;
}
.abh-header-loop-nav .abh-stack-ring-count,
.abh-header-loop-nav .abh-conjure-stack-progress-count{
  font-family:"JetBrains Mono",ui-monospace,SFMono-Regular,Menlo,monospace;
  font-size:9px;
  font-weight:600;
  line-height:1;
  font-variant-numeric:tabular-nums;
}
.abh-header-loop-nav .abh-stack-ring-count[data-digits="4"]{font-size:7px;letter-spacing:-.05em;}
.abh-header-loop-nav .abh-stack-ring-count[data-digits="5"],
.abh-header-loop-nav .abh-stack-ring-count[data-digits="6"]{font-size:6px;letter-spacing:-.08em;}
.abh-header-loop-nav .abh-stack-tier,
.abh-header-loop-nav .abh-stack-next{display:none;}
.abh-header-loop-nav .abh-stack-title{
  font-size:.78rem;
  font-weight:600;
  color:inherit;
  line-height:1;
}
.abh-header-loop-nav{
  grid-area:nav;
  display:inline-flex!important;
  flex-wrap:nowrap;
  justify-content:center;
  align-items:center;
  gap:2px;
  flex:0 1 auto;
  min-width:0;
  max-width:100%;
  width:auto;
  margin:0;
  padding:3px;
  list-style:none;
  box-sizing:border-box;
  overflow-x:auto;
  overflow-y:hidden;
  scrollbar-width:none;
  -webkit-overflow-scrolling:touch;
  border:1px solid #3d5563;
  border-radius:999px;
  background:#162129;
}
.abh-header-loop-nav::-webkit-scrollbar{
  display:none;
}
.abh-front-page .abh-header-loop-nav{
  padding:3px;
}
.header-account-area .header-account-menu .abh-browse-menu ul{
  left:auto;
  right:0;
  min-width:196px;
  z-index:640;
}
.header-account-area .header-account-name{display:none;}
.header-account-area .header-account-trigger{position:relative;}
.header-account-area .header-account-alert{
  position:absolute;
  top:-3px;
  right:-5px;
  z-index:2;
  min-width:14px;
  height:14px;
  padding:0 3px;
  border-radius:999px;
  background:#F4C15A;
  color:#141c22;
  font-size:9px;
  font-weight:800;
  line-height:14px;
  letter-spacing:-.02em;
  text-align:center;
  box-shadow:0 0 0 2px #162129;
  pointer-events:none;
}
.header-account-area .header-account-menu .header-account-due a{
  color:#F4C15A!important;
}
.header-account-area .header-account-menu .header-account-due a::after{
  content:"";
  display:inline-block;
  width:7px;
  height:7px;
  margin-left:.45em;
  border-radius:50%;
  background:#F4C15A;
  vertical-align:middle;
}
.abh-header-loop-nav .abh-loop-nav-path{display:none;}
.abh-header-loop-nav .abh-loop-nav-notes{display:inline-flex;flex-wrap:nowrap;align-items:center;}
.abh-top-bar .abh-header-loop-nav .abh-loop-nav-notes{flex-shrink:0;}
.abh-header-loop-nav .abh-loop-nav-notes{gap:.45rem 1.05rem;padding-left:0;border-left:0;}
.abh-header-loop-nav a,
.abh-header-loop-nav a:link,
.abh-header-loop-nav a:visited{
  display:inline-flex!important;
  align-items:center;
  justify-content:center;
  gap:.42rem;
  height:32px;
  margin:0;
  padding:0 12px;
  border-radius:999px;
  background:transparent;
  font-size:.78rem;
  font-weight:700;
  line-height:1;
  color:#fff!important;
  text-decoration:none;
  white-space:nowrap;
}
.abh-header-loop-nav a.abh-loop-nav-search,
.abh-header-loop-nav a.abh-loop-nav-search:link,
.abh-header-loop-nav a.abh-loop-nav-search:visited{display:none!important;}
.abh-header-loop-nav a .abh-library-action-svg,
.abh-header-loop-nav a .library-view-icon{width:20px;height:20px;flex:0 0 20px;color:currentColor;}
.abh-header-loop-nav a .library-view-icon-mask{background:currentColor;-webkit-mask-repeat:no-repeat;mask-repeat:no-repeat;-webkit-mask-position:center;mask-position:center;-webkit-mask-size:contain;mask-size:contain;}
.abh-header-loop-nav a:hover,
.abh-header-loop-nav a:focus,
.abh-header-loop-nav a:focus-visible{color:#F4C15A!important;outline:none;}
.abh-header-loop-nav a.is-current,
.abh-header-loop-nav a.is-current:visited,
.abh-header-loop-nav a.is-current:hover,
.abh-header-loop-nav a.is-current:focus,
.abh-header-loop-nav a.is-current:focus-visible,
.abh-header-loop-nav a[aria-current="page"],
.abh-header-loop-nav a[aria-current="page"]:visited,
.abh-header-loop-nav a[aria-current="page"]:hover,
.abh-header-loop-nav a[aria-current="page"]:focus,
.abh-header-loop-nav a[aria-current="page"]:focus-visible{color:#182533!important;background:#F4C15A;outline:none;}
.abh-header-loop-nav .abh-loop-nav-count{font-weight:600;opacity:.72;}
.navigation-outer-wrapper .nav-bar-inner{
  align-items:stretch;
  padding-top:20px!important;
  padding-bottom:20px!important;
}
.navigation-outer-wrapper.is-stuck{
  background:transparent!important;
}
.navigation-outer-wrapper.is-stuck .nav-bar-inner{
  padding-top:8px!important;
  padding-bottom:12px!important;
}
#page,
#page.site{
  margin-top:0!important;
}
@media screen and (max-width: 63.9375em) {
  .abh-header-loop-row {
    min-height: 0;
    align-items: center;
    padding: 4px 0;
    grid-template-columns: auto minmax(0, 1fr) auto;
    grid-template-areas: "mark search end";
  }
  .abh-header-loop-row:has(.abh-header-loop-nav) {
    grid-template-columns: auto minmax(0, 1fr) auto;
    grid-template-areas:
      "mark search end"
      "nav nav nav";
    padding: 6px 0 8px;
  }
  .abh-header-loop-row .abh-wordmark {
    grid-area: mark;
    min-width: 0;
    overflow: hidden;
  }
  .abh-header-loop-row .abh-top-bar-end {
    grid-area: end;
    margin-left: 0;
  }
  .abh-header-loop-nav {
    grid-area: nav;
    justify-content: flex-start;
    justify-self: stretch;
    flex-wrap: nowrap;
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
  }
  .abh-front-page .abh-header-loop-nav {
    padding: 3px;
  }
  .abh-header-loop-nav .abh-loop-nav-path,
  .abh-header-loop-nav .abh-loop-nav-notes {
    gap: .35rem .7rem;
  }
  .abh-header-loop-nav .abh-loop-nav-notes {
    padding-left: 0;
    border-left: 0;
  }
  .abh-header-loop-nav a {
    font-size: .72rem;
    height: 32px;
    padding: 0 12px;
  }
}
@media screen and (max-width: 640px) {
  .abh-header-loop-nav .abh-loop-nav-count {
    display: none;
  }
}
.abh-top-bar .abh-header-loop-nav{overflow:visible;}
.abh-top-bar .abh-header-loop-nav .abh-loop-nav-scroll{display:flex;flex:1 1 auto;flex-direction:row;align-items:center;gap:2px;min-width:0;width:auto;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;-webkit-overflow-scrolling:touch;}
.abh-top-bar .abh-header-loop-nav .abh-loop-nav-scroll::-webkit-scrollbar{display:none;}
.abh-top-bar .abh-header-loop-nav .nav-divider{display:none;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff{position:relative;flex:0 0 auto;margin-left:auto;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff>summary{display:inline-flex;align-items:center;gap:8px;height:32px;margin:0;padding:0 12px 0 14px;border-radius:999px;background:#F4C15A;color:#182533;font-size:.78rem;font-weight:700;line-height:1;white-space:nowrap;list-style:none;cursor:pointer;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff>summary::-webkit-details-marker{display:none;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff>summary::after{content:"";width:6px;height:6px;margin:0 1px 2px 0;border-right:1.5px solid currentColor;border-bottom:1.5px solid currentColor;transform:rotate(45deg);}
.abh-top-bar .abh-header-loop-nav .nav-mystuff>summary:hover,
.abh-top-bar .abh-header-loop-nav .nav-mystuff>summary:focus-visible{background:#FFE08A;color:#182533;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff[open]>summary{background:#182533;color:#F4C15A;box-shadow:inset 0 0 0 1.5px #F4C15A;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff[open]>summary::after{margin:2px 1px 0 0;transform:rotate(225deg);}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel{display:none;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff[open]>.nav-mystuff-panel{display:flex;flex-direction:column;position:absolute;z-index:80;top:calc(100% + 8px);right:0;min-width:220px;max-height:min(70vh,520px);overflow-y:auto;margin:0;padding:6px 0;background:#162129;border:1px solid #C98C28;border-radius:12px;box-shadow:0 12px 28px rgba(0,0,0,.35);}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-account,
.abh-top-bar .abh-header-loop-nav .nav-mystuff-admin{display:flex;flex-direction:column;margin-top:4px;padding-top:4px;border-top:1px solid rgba(255,255,255,.08);}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a.nav-mystuff-signout{margin-top:4px;border-top:1px solid rgba(255,255,255,.08);color:#8aa0ae!important;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a.nav-mystuff-due{color:#F4C15A!important;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-alert{display:inline-flex;align-items:center;justify-content:center;min-width:16px;height:16px;padding:0 4px;border-radius:999px;background:#182533;color:#F4C15A;font-size:10px;font-weight:800;line-height:1;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff .nav-personal{display:flex;flex-direction:column;align-items:stretch;width:100%;margin:0;padding:0;border:0;background:transparent;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a,
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a:link,
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a:visited{display:flex!important;justify-content:flex-start;width:100%;height:auto;margin:0;padding:10px 14px;border-radius:0;background:transparent!important;color:#e8eff4!important;font-size:.85rem;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a.is-current,
.abh-top-bar .abh-header-loop-nav .nav-mystuff-panel a[aria-current="page"]{color:#F4C15A!important;background:transparent!important;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff .abh-loop-nav-long{display:inline!important;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff .abh-loop-nav-short{display:none!important;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-who{gap:10px;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-avatar{width:32px;height:32px;border-radius:50%;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-who-copy{display:flex;flex-direction:column;align-items:flex-start;gap:2px;}
.abh-top-bar .abh-header-loop-nav .nav-mystuff-who-meta{font-size:11px;color:#8aa0ae;}
.abh-header-loop-row{
  display:flex!important;
  align-items:center;
  gap:16px;
  padding:8px 0;
  position:relative;
  grid-template-columns:none!important;
  grid-template-areas:none!important;
}
.abh-header-start{
  flex:1 1 0!important;
  display:flex;
  align-items:center;
  justify-content:flex-start;
  gap:12px;
  min-width:0;
}
.abh-header-loop-row .abh-wordmark{flex:0 0 auto;}
.abh-header-loop-row .header-library-invite-dock{
  flex:0 0 auto!important;
  width:auto!important;
  max-width:none;
  min-width:0;
  overflow:visible!important;
  position:relative;
  z-index:6;
}
.abh-header-mid{
  flex:0 0 auto;
  display:flex;
  align-items:center;
  justify-content:center;
  gap:14px;
  z-index:4;
  overflow:visible;
}
.header-library-invite{
  display:flex!important;
  align-items:center;
  gap:12px;
  width:auto;
  min-width:0;
  padding:0!important;
  background:transparent!important;
}
.abh-header-search-toggle{
  display:inline-flex!important;
  align-items:center;
  justify-content:center;
  width:48px;
  height:48px;
  min-width:48px;
  min-height:48px;
  margin:0;
  padding:0;
  border:1.5px solid #e8eff4;
  border-radius:50%;
  background:transparent;
  color:#e8eff4!important;
  cursor:pointer;
  flex:0 0 48px;
  overflow:visible;
  box-sizing:border-box;
  transition:color .2s,transform .15s,border-color .2s;
}
.abh-header-search-toggle .abh-library-action-svg{
  width:22px!important;
  height:22px!important;
  max-width:22px;
  max-height:22px;
  overflow:visible;
  color:inherit;
  flex:0 0 22px;
}
.abh-header-search-toggle:hover,
.abh-header-search-toggle:focus-visible{
  border-color:#F4C15A!important;
  color:#F4C15A!important;
  outline:none;
  transform:scale(1.08);
}
.abh-header-search-toggle:hover .abh-library-action-svg,
.abh-header-search-toggle:focus-visible .abh-library-action-svg{
  color:#F4C15A!important;
}
.header-library-invite-search{
  position:absolute!important;
  width:1px!important;
  height:1px!important;
  max-width:1px!important;
  flex:0 0 0!important;
  min-width:0!important;
  padding:0!important;
  overflow:hidden!important;
  clip:rect(0,0,0,0)!important;
  clip-path:inset(50%)!important;
  visibility:hidden!important;
  pointer-events:none!important;
}
.header-library-invite-search .abh-movie-search{
  width:100%;
  max-width:100%;
  min-width:0;
}
.header-library-invite-search .abh-movie-search-sheet,
.header-library-invite-search .abh-movie-search-box,
.header-library-invite-search .abh-movie-search-field{
  width:100%;
  max-width:100%;
  min-width:0;
}
.header-library-invite-search .abh-movie-search-sheet-head{display:none!important;}
.header-library-invite-search .abh-movie-search-field{
  height:40px;
  min-height:40px;
  background:#121a22;
  border:1px solid #3a4a5a;
}
.header-library-invite-search .abh-movie-search-submit{
  width:64px!important;
  min-width:64px;
  height:38px!important;
  right:1px;
  border-radius:0 999px 999px 0!important;
  background:#1b2732!important;
  border-left:1px solid #2a3a4a!important;
}
.header-library-invite-tools{
  position:static;
  left:auto;
  top:auto;
  transform:none;
  z-index:4;
  display:flex;
  align-items:center;
  gap:14px;
  flex:0 0 auto;
}
.header-library-invite-icons{
  position:relative;
  z-index:4;
  display:flex;
  align-items:center;
  gap:10px;
  flex:0 0 auto;
  margin:0;
  padding:14px 12px 8px;
  box-sizing:border-box;
  background:#162129;
  border:1px solid #2a3a4a;
  border-radius:14px;
  overflow:visible;
}
.header-library-invite-stack,
.header-library-invite-sawit-wrap,
.header-library-invite-cal-wrap,
.header-library-invite-pin-wrap{
  flex:0 0 auto;
}
.header-library-invite-icons a,
.header-library-invite-icons a:visited,
.header-library-invite-icons .abh-my-stuff>summary,
.header-library-invite-stack .abh-conjure-stack-progress,
.header-library-invite-sawit,
.header-library-invite-sawit .abh-saw-tv-icon,
.header-library-invite-icon{
  color:#e8eff4!important;
}
html[data-abh-theme="dark"] .header-library-invite-icons a,
html[data-abh-theme="dark"] .header-library-invite-icons a:visited{
  color:#e8eff4!important;
}
.header-library-invite-icons a:hover,
.header-library-invite-icons a:focus-visible,
.header-library-invite-icons a.is-current,
.header-library-invite-icons .abh-my-stuff>summary:hover,
.header-library-invite-icons .abh-my-stuff>summary:focus-visible,
.header-library-invite-icons .abh-my-stuff[open]>summary,
.header-library-invite-stack .abh-conjure-stack-progress:hover,
.header-library-invite-stack .abh-conjure-stack-progress:focus-visible,
.header-library-invite-stack .abh-conjure-stack-progress.is-current,
.header-library-invite-sawit:hover,
.header-library-invite-sawit:focus-visible,
.header-library-invite-sawit.is-current,
.header-library-invite-icon:hover,
.header-library-invite-icon:focus-visible,
.header-library-invite-icon.is-current{
  color:#F4C15A!important;
  outline:none;
}
html[data-abh-theme="dark"] .header-library-invite-icons a:hover,
html[data-abh-theme="dark"] .header-library-invite-icons a:focus,
html[data-abh-theme="dark"] .header-library-invite-icons a:focus-visible,
html[data-abh-theme="dark"] .header-library-invite-icons a.is-current{
  color:#F4C15A!important;
}
.header-library-invite-stack .abh-conjure-stack-progress,
.header-library-invite-sawit,
.header-library-invite-icon{
  position:relative;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  flex-direction:row!important;
  width:36px;
  height:36px;
  min-width:36px;
  padding:0!important;
  gap:0!important;
  text-decoration:none;
  overflow:visible;
  transition:color .2s,transform .15s;
}
.header-library-invite-icons .abh-my-stuff>summary{
  transition:color .2s,transform .15s;
}
.header-library-invite-icons a:hover,
.header-library-invite-icons a:focus-visible,
.header-library-invite-icons .abh-my-stuff>summary:hover,
.header-library-invite-icons .abh-my-stuff>summary:focus-visible{
  transform:scale(1.08);
  z-index:3;
}
.header-library-invite-icon .abh-library-action-svg{
  width:26px!important;
  height:26px!important;
  flex-basis:26px!important;
}
.header-library-invite-stack .abh-conjure-stack-progress .abh-library-action-svg,
.header-library-invite-sawit .abh-saw-tv-icon,
.header-library-invite-sawit .abh-saw-tv-icon .abh-library-action-svg{
  width:26px!important;
  height:26px!important;
  flex-basis:26px!important;
}
.header-library-invite-sawit .abh-saw-tv-icon{flex:0 0 26px;color:inherit!important;}
.header-library-invite-pin .abh-pinboard-glyph{
  display:block;
  width:22px!important;
  height:22px!important;
  flex:0 0 22px;
  background-color:currentColor;
}
.header-library-invite-icons .abh-my-stuff-slot{
  position:relative;
  margin-left:4px;
  padding-left:12px;
}
.header-library-invite-icons .abh-my-stuff-slot::before{
  content:"";
  position:absolute;
  left:0;
  top:50%;
  width:1px;
  height:18px;
  background:#2a3a4a;
  transform:translateY(-50%);
}
.header-library-invite-icons .header-library-invite-stack a.abh-conjure-stack-progress .abh-stack-ring-count,
.header-library-invite-icons .header-library-invite-stack a.abh-conjure-stack-progress .abh-conjure-stack-progress-count,
.header-library-invite-icons .header-library-invite-sawit-count,
.header-library-invite-icons .header-library-invite-icon-count{
  position:absolute;
  top:-6px;
  right:-10px;
  z-index:2;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  min-width:18px;
  height:auto;
  padding:2px 5px;
  border-radius:8px;
  background:#2a3a4a;
  color:#e8eff4!important;
  -webkit-text-fill-color:#e8eff4!important;
  font-size:12px!important;
  font-weight:700;
  line-height:1.2;
  letter-spacing:0;
  text-align:center;
}
.header-library-invite-stack a.abh-conjure-stack-progress:hover .abh-stack-ring-count,
.header-library-invite-stack a.abh-conjure-stack-progress:hover .abh-conjure-stack-progress-count,
.header-library-invite-stack a.abh-conjure-stack-progress:focus-visible .abh-stack-ring-count,
.header-library-invite-stack a.abh-conjure-stack-progress.is-current .abh-stack-ring-count,
.header-library-invite-sawit:hover .header-library-invite-sawit-count,
.header-library-invite-sawit:focus-visible .header-library-invite-sawit-count,
.header-library-invite-sawit.is-current .header-library-invite-sawit-count,
.header-library-invite-icon:hover .header-library-invite-icon-count,
.header-library-invite-icon:focus-visible .header-library-invite-icon-count,
.header-library-invite-icon.is-current .header-library-invite-icon-count{
  background:#2a3a4a;
  color:#e8eff4!important;
  -webkit-text-fill-color:#e8eff4!important;
}
.header-library-invite-icons .abh-library-action-svg,
.header-library-invite-icons .abh-saw-tv-icon,
.header-library-invite-icons .abh-saw-tv-icon .abh-library-action-svg,
.header-library-invite-icons .abh-my-stuff-toggle svg{
  color:#e8eff4!important;
  background-color:transparent!important;
}
.header-library-invite-icons .abh-library-action-svg :is(path,circle,rect,line,polyline),
.header-library-invite-icons .abh-my-stuff-toggle svg :is(path,circle,rect,line,polyline){
  stroke:#e8eff4!important;
}
.header-library-invite-icons .abh-pinboard-glyph{
  color:#e8eff4!important;
  background-color:currentColor!important;
}
.header-library-invite-cal:not(:hover):not(.is-current) svg,
.header-library-invite-cal:not(:hover):not(.is-current) svg *{
  color:#e8eff4!important;
  stroke:#e8eff4!important;
}
.header-library-invite-icons a:hover .abh-library-action-svg,
.header-library-invite-icons a:focus-visible .abh-library-action-svg,
.header-library-invite-icons a.is-current .abh-library-action-svg,
.header-library-invite-icons a:hover .abh-saw-tv-icon,
.header-library-invite-icons a:focus-visible .abh-saw-tv-icon,
.header-library-invite-icons a.is-current .abh-saw-tv-icon,
.header-library-invite-icons .abh-my-stuff>summary:hover .abh-library-action-svg,
.header-library-invite-icons .abh-my-stuff>summary:focus-visible .abh-library-action-svg,
.header-library-invite-icons .abh-my-stuff[open]>summary .abh-library-action-svg{
  color:#F4C15A!important;
  background-color:transparent!important;
}
.header-library-invite-icons a:hover .abh-library-action-svg :is(path,circle,rect,line,polyline),
.header-library-invite-icons a:focus-visible .abh-library-action-svg :is(path,circle,rect,line,polyline),
.header-library-invite-icons a.is-current .abh-library-action-svg :is(path,circle,rect,line,polyline),
.header-library-invite-icons .abh-my-stuff>summary:hover .abh-library-action-svg :is(path,circle,rect,line,polyline),
.header-library-invite-icons .abh-my-stuff>summary:focus-visible .abh-library-action-svg :is(path,circle,rect,line,polyline),
.header-library-invite-icons .abh-my-stuff[open]>summary .abh-library-action-svg :is(path,circle,rect,line,polyline){
  stroke:#F4C15A!important;
}
.header-library-invite-icons a:hover .abh-pinboard-glyph,
.header-library-invite-icons a:focus-visible .abh-pinboard-glyph,
.header-library-invite-icons a.is-current .abh-pinboard-glyph{
  color:#F4C15A!important;
  background-color:currentColor!important;
}
.abh-header-divider{
  width:1px;
  height:40px;
  background:#2a3a4a;
  flex:0 0 auto;
}
.abh-top-bar-end{
  flex:1 1 0!important;
  margin-left:0;
  gap:14px;
  align-items:center;
  justify-content:flex-end;
  min-width:min-content;
  position:relative;
  z-index:5;
}
.abh-top-bar-conjure{--abh-invite-chip:48px;}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open{
  width:48px;
  height:48px;
  min-width:48px;
  min-height:48px;
  border:0;
  border-radius:50%;
  background:transparent;
  position:relative;
  animation:none;
  box-shadow:none;
}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{
  width:48px;
  height:48px;
  flex:0 0 48px;
  min-width:48px;
  min-height:48px;
  box-sizing:border-box;
  border:1.5px solid #e8eff4;
  border-radius:50%;
  overflow:visible;
  transition:transform .15s,border-color .2s;
}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open:hover .abh-conjure-dock-wrap,
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open:focus-visible .abh-conjure-dock-wrap{
  border-color:#F4C15A;
  transform:scale(1.08);
}
.abh-top-bar-nextup{
  --abh-nextup-preview-w:44px;
  --abh-nextup-preview-h:66px;
  width:auto;
  height:var(--abh-nextup-preview-h);
  flex:0 0 auto;
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open{
  position:relative;
  width:auto;
  height:var(--abh-nextup-preview-h);
  min-width:0;
  min-height:var(--abh-nextup-preview-h);
  padding:0;
  background:transparent;
  border:0;
  overflow:visible;
  z-index:3;
  transition:transform .15s;
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:hover,
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:focus-visible{
  transform:scale(1.08);
  z-index:5;
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters{
  position:relative;
  display:flex;
  align-items:center;
  gap:4px;
  width:auto;
  height:var(--abh-nextup-preview-h);
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters img,
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters .abh-nextup-dock-slot{
  position:static;
  top:auto;
  left:auto;
  z-index:auto;
  width:var(--abh-nextup-preview-w);
  height:var(--abh-nextup-preview-h);
  min-width:var(--abh-nextup-preview-w);
  max-width:var(--abh-nextup-preview-w);
  flex:0 0 var(--abh-nextup-preview-w);
  border:1px solid #667788;
  border-radius:3px;
  object-fit:cover;
  background:#0c161c;
  box-sizing:border-box;
  box-shadow:0 1px 3px rgba(0,0,0,.35);
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters .is-empty{
  background:transparent;
  box-shadow:none;
}
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:hover .abh-nextup-dock-posters img,
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:hover .is-empty,
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:focus-visible .abh-nextup-dock-posters img,
.abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open:focus-visible .is-empty{
  border-color:#F4C15A;
}
body:not(.logged-in) .abh-my-stuff,
body:not(.logged-in) .abh-my-stuff-slot{display:none!important;}
.abh-top-bar-end .abh-my-stuff-slot{margin-left:0;}
.abh-top-bar-end .abh-my-stuff>summary{
  width:auto;
  height:36px;
  min-width:36px;
  padding:0 2px 0 0;
  border:0;
  border-radius:0;
  background:transparent;
  color:#e8eff4;
}
.abh-top-bar-end .abh-my-stuff-toggle > .abh-library-action-svg{
  width:26px!important;
  height:26px!important;
  overflow:visible;
  color:inherit;
}
.abh-top-bar-end .abh-my-stuff-menu{
  min-width:200px;
  background:#1a2332;
  border:.5px solid #2a3a4a;
  border-radius:8px;
  box-shadow:0 8px 24px rgba(0,0,0,.3);
}
.abh-header-search-overlay{display:none;}
body.is-abh-header-search .abh-top-bar-inner{position:relative;}
body.is-abh-header-search .abh-header-search-overlay{
  display:flex!important;
  align-items:center;
  gap:8px;
  position:absolute;
  left:0;
  right:0;
  top:0;
  bottom:0;
  z-index:20;
  padding:8px 14px;
  background:rgba(14,26,40,.97);
  box-sizing:border-box;
}
body.is-abh-header-search .abh-header-search-slot{flex:1 1 auto;min-width:0;}
body.is-abh-header-search .abh-header-search-slot .abh-movie-search{width:100%;}
body.is-abh-header-search .abh-header-search-slot .abh-movie-search-box,
body.is-abh-header-search .abh-header-search-slot .abh-movie-search-query{width:100%;}
body.is-abh-header-search .abh-header-search-slot .abh-movie-search-field{
  width:100%;
  background:#0a1420;
  border:1px solid rgba(244,193,90,.27);
  border-radius:20px;
  padding:4px 4px 4px 14px;
}
body.is-abh-header-search .abh-header-search-close{
  appearance:none;
  -webkit-appearance:none;
  display:flex;
  align-items:center;
  justify-content:center;
  width:36px;
  height:36px;
  margin:0;
  padding:0;
  border:0;
  border-radius:50%;
  background:none;
  color:#8899aa;
  cursor:pointer;
  flex:0 0 auto;
}
@media screen and (max-width:900px){
  .abh-top-bar-end .abh-my-stuff-label,
  .abh-top-bar-end .abh-my-stuff>summary::after{display:none;}
  .abh-top-bar-end .abh-my-stuff>summary{
    justify-content:center;
    width:auto;
    height:36px;
    min-width:36px;
    padding:0 2px 0 0;
  }
}
@media screen and (max-width:720px){
  .header-library-invite-icons{
    gap:6px;
    padding:10px 8px 6px;
    border-radius:12px;
  }
  .abh-header-search-toggle{
    width:46px;
    height:46px;
    min-width:46px;
    min-height:46px;
    flex-basis:46px;
  }
  .abh-header-search-toggle .abh-library-action-svg{width:20px!important;height:20px!important;max-width:20px;max-height:20px;flex-basis:20px;}
  .header-library-invite-stack .abh-conjure-stack-progress,
  .header-library-invite-sawit,
  .header-library-invite-icon{width:28px;height:28px;min-width:28px;}
  .header-library-invite-stack .abh-conjure-stack-progress .abh-library-action-svg,
  .header-library-invite-sawit .abh-saw-tv-icon,
  .header-library-invite-sawit .abh-saw-tv-icon .abh-library-action-svg,
  .header-library-invite-icon .abh-library-action-svg{
    width:28px!important;
    height:28px!important;
    flex-basis:28px!important;
  }
  .header-library-invite-sawit .abh-saw-tv-icon{flex:0 0 28px;}
  .header-library-invite-pin .abh-pinboard-glyph{width:18px!important;height:18px!important;flex-basis:18px;}
  .header-library-invite-icons .abh-my-stuff-slot{margin-left:4px;padding-left:10px;}
  .abh-top-bar-end .abh-my-stuff>summary,
  .header-library-invite-icons .abh-my-stuff>summary{
    width:auto;
    height:28px;
    min-width:28px;
    min-height:28px;
  }
  .abh-my-stuff-toggle > .abh-library-action-svg{width:28px;height:28px;}
  .abh-top-bar-conjure{--abh-invite-chip:46px;}
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{
    width:46px;
    height:46px;
    min-width:46px;
    min-height:46px;
  }
  .abh-top-bar-nextup{
    --abh-nextup-preview-w:32px;
    --abh-nextup-preview-h:53px;
    width:auto;
    height:53px;
    flex:0 0 auto;
  }
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open,
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters{
    width:auto;
    height:53px;
    min-width:0;
    min-height:53px;
  }
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters img,
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters .abh-nextup-dock-slot{
    width:32px;
    height:53px;
    min-width:32px;
    max-width:32px;
  }
}
@media screen and (max-width:640px){
  .abh-header-loop-row{
    display:grid!important;
    flex-wrap:nowrap;
    align-items:center;
    justify-content:stretch;
    gap:4px;
    grid-template-columns:minmax(0,1fr) auto minmax(0,1fr)!important;
    grid-template-areas:"mark mid end"!important;
  }
  .abh-my-stuff-phone{display:block;}
  .abh-my-stuff-menu a.abh-my-stuff-phone{display:block;}
  .header-library-invite-stack,
  .header-library-invite-sawit-wrap,
  .header-library-invite-cal-wrap,
  .header-library-invite-pin-wrap{display:none!important;}
  body:not(.logged-in) .header-library-invite-icons{display:none!important;}
  .header-library-invite-icons{
    background:transparent;
    border:0;
    padding:0;
    gap:0;
  }
  .header-library-invite-icons .abh-my-stuff-slot{margin-left:0;padding-left:0;}
  .header-library-invite-icons .abh-my-stuff-slot::before{display:none;}
  .abh-top-bar a.abh-wordmark{padding:0;margin:0;}
  .abh-wordmark-logo{width:60px;height:36px;}
  .abh-header-start{
    grid-area:mark;
    justify-self:start;
    flex:0 0 auto!important;
    gap:4px;
    z-index:2;
    overflow:visible;
  }
  .abh-header-mid{
    grid-area:mid;
    justify-self:center;
    flex:0 0 auto;
    min-width:0;
    gap:12px;
    justify-content:center;
    overflow:visible;
    z-index:1;
  }
  .abh-header-mid > *{flex:0 0 auto;}
  .abh-header-loop-row .header-library-invite-dock{
    flex:0 0 auto;
    max-width:none;
    width:auto;
    min-width:0;
    overflow:visible!important;
  }
  .abh-header-loop-row .abh-top-bar-end{
    grid-area:end;
    justify-self:end;
    flex:0 0 auto;
    margin-left:0;
    z-index:2;
  }
  .header-library-invite-search{display:none!important;}
  .header-library-invite-tools{
    position:static;
    left:auto;
    top:auto;
    transform:none;
    flex:0 0 auto;
    justify-content:flex-end;
    min-width:0;
    gap:4px;
  }
  .abh-header-search-toggle{
    display:inline-flex!important;
    width:36px!important;
    height:36px!important;
    min-width:36px!important;
    min-height:36px!important;
    flex:0 0 36px!important;
  }
  .abh-header-search-toggle .abh-library-action-svg{width:18px!important;height:18px!important;max-width:18px!important;max-height:18px!important;flex-basis:18px!important;}
  .abh-top-bar-conjure{--abh-invite-chip:36px;}
  .abh-top-bar-conjure #abh-conjure-dock,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open,
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-wrap{
    width:36px!important;
    height:36px!important;
    min-width:36px!important;
    min-height:36px!important;
    max-width:36px!important;
    max-height:36px!important;
    flex:0 0 36px!important;
    overflow:visible;
    aspect-ratio:1/1;
  }
  .abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-open{
    flex-direction:row;
    padding:0;
  }
  .header-library-invite-icons{
    gap:4px;
    padding:6px 6px 4px;
  }
  .header-library-invite-stack .abh-conjure-stack-progress,
  .header-library-invite-sawit,
  .header-library-invite-icon{width:24px;height:24px;min-width:24px;}
  .header-library-invite-stack .abh-conjure-stack-progress .abh-library-action-svg,
  .header-library-invite-sawit .abh-saw-tv-icon,
  .header-library-invite-sawit .abh-saw-tv-icon .abh-library-action-svg,
  .header-library-invite-icon .abh-library-action-svg{
    width:24px!important;
    height:24px!important;
    flex-basis:24px!important;
  }
  .header-library-invite-sawit .abh-saw-tv-icon{flex:0 0 24px;}
  .header-library-invite-pin .abh-pinboard-glyph{width:16px!important;height:16px!important;flex-basis:16px;}
  .header-library-invite-stack a.abh-conjure-stack-progress .abh-stack-ring-count,
  .header-library-invite-stack a.abh-conjure-stack-progress .abh-conjure-stack-progress-count,
  .header-library-invite-sawit-count,
  .header-library-invite-icon-count{
    top:-8px;
    right:-8px;
    min-width:16px;
    padding:1px 4px;
    font-size:10px!important;
  }
  .abh-nextup-dock-compact,
  .abh-nextup-dock-pop{display:none!important;}
  .abh-nextup-dock-strip{display:flex!important;}
  .abh-top-bar-nextup{
    --abh-nextup-preview-w:24px;
    --abh-nextup-preview-h:36px;
    width:auto;
    height:36px;
    flex:0 0 auto;
  }
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-open{
    display:flex!important;
    min-width:0;
    min-height:36px;
    height:36px;
  }
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters{
    height:36px;
    min-height:36px;
    gap:2px;
  }
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters img,
  .abh-top-bar-nextup #abh-nextup-dock .abh-nextup-dock-posters .abh-nextup-dock-slot{
    width:24px;
    height:36px;
    min-width:24px;
    max-width:24px;
    flex-basis:24px;
  }
}
CSS;
		$handle = "magazinely-style";
		if ( ! wp_style_is( $handle, "enqueued" ) && ! wp_style_is( $handle, "registered" ) ) {
			$handle = "bloggers-magazinely-parent-style";
		}
		if ( wp_style_is( $handle, "registered" ) || wp_style_is( $handle, "enqueued" ) ) {
			wp_enqueue_style( $handle );
			wp_add_inline_style( $handle, $css );
		} else {
			wp_register_style( "abh-mobile-nav", false, array(), "7.95" );
			wp_enqueue_style( "abh-mobile-nav" );
			wp_add_inline_style( "abh-mobile-nav", $css );
		}
	},
	30
);

add_action(
	"wp_enqueue_scripts",
	function () {
		if ( is_admin() ) {
			return;
		}
		$library = abh_nav_library_url();
		$config  = wp_json_encode(
			array(
				"url"   => is_user_logged_in() ? $library : wp_login_url( home_url( '/' ) ),
				"label" => "Library",
				// Loop nav is the trip to the library, so the off-canvas
				// drawer's cloned row is stripped rather than pinned.
				"hide"  => true,
			)
		);
		$signout = is_user_logged_in()
			? wp_json_encode(
				array(
					"url"   => abh_nav_script_url( wp_logout_url( home_url( "/" ) ) ),
					"label" => "Sign out",
				)
			)
			: "null";
		$admin_items = array();
		foreach ( abh_nav_admin_menu_items() as $link ) {
			$link["url"]   = abh_nav_script_url( $link["url"] );
			$admin_items[] = $link;
		}
		$admin   = ( function_exists( "abh_user_can_use_wp_admin" ) && abh_user_can_use_wp_admin() )
			? wp_json_encode(
				array(
					"label" => "Admin",
					"items" => $admin_items,
				)
			)
			: "null";
		$account_nav = array();
		if ( is_user_logged_in() && function_exists( "abh_library_calendar_month_url" ) ) {
			$account_nav[] = array(
				"key"   => "calendar",
				"url"   => abh_nav_script_url( abh_library_calendar_month_url( wp_date( "Y-m" ) ) ),
				"label" => "Calendar",
			);
		}
		if ( is_user_logged_in() && function_exists( "abh_library_journal_url" ) ) {
			$account_nav[] = array(
				"key"   => "journal",
				"url"   => abh_nav_script_url( abh_library_journal_url() ),
				"label" => "Journal",
			);
		}
		if ( is_user_logged_in() && function_exists( "abh_profile_url" ) ) {
			$account_nav[] = array(
				"key"   => "profile",
				"url"   => abh_nav_script_url( abh_profile_url( wp_get_current_user() ) ),
				"label" => "Profile",
			);
		}
		$account = $account_nav ? wp_json_encode( $account_nav ) : "null";
		$js      = <<<'JS'
jQuery(function ($) {
  function abhMakeLibraryItem(href, label) {
    var li = document.createElement("li");
    li.className = "abh-mobile-library";
    var a = document.createElement("a");
    a.href = href;
    a.setAttribute("data-abh-library", "1");
    a.textContent = label;
    a.style.color = "#F4C15A";
    a.style.fontWeight = "700";
    li.appendChild(a);
    return li;
  }

  function abhEnsureMobileLibrary() {
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;

    var found = [];
    Array.prototype.forEach.call(drawer.children, function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var isLib = a.getAttribute("data-abh-library") === "1" ||
        (a.textContent || "").replace(/\s+/g, " ").trim() === "Library" ||
        (a.textContent || "").replace(/\s+/g, " ").trim() === "My Movies";
      if (isLib) found.push(li);
    });
    if (window.abhLibraryNav && window.abhLibraryNav.hide) {
      for (var h = 0; h < found.length; h++) {
        found[h].parentNode.removeChild(found[h]);
      }
      return;
    }

    var href = (window.abhLibraryNav && window.abhLibraryNav.url) || "";
    var label = (window.abhLibraryNav && window.abhLibraryNav.label) || "Library";
    if (!href) {
      var src = document.querySelector("#primary-menu a[data-abh-library='1']");
      if (src) {
        href = src.getAttribute("href") || "";
        label = (src.textContent || "").replace(/\s+/g, " ").trim() || label;
      }
    }

    var item = found[0] || null;
    for (var i = 1; i < found.length; i++) {
      found[i].parentNode.removeChild(found[i]);
    }

    if (!item) {
      if (!href) return;
      var tpl = document.getElementById("abh-mobile-library-item");
      if (tpl && tpl.content) {
        var cloned = tpl.content.cloneNode(true).querySelector("li");
        if (cloned) item = cloned;
      }
      if (!item) item = abhMakeLibraryItem(href, label);
    }

    var a = item.querySelector(":scope > a") || item.querySelector("a");
    if (a) {
      a.setAttribute("data-abh-library", "1");
      a.style.color = "#F4C15A";
      a.style.fontWeight = "700";
      if (href) a.setAttribute("href", href);
      if (!(a.textContent || "").trim()) a.textContent = label;
    }
    item.classList.add("abh-mobile-library");

    if (drawer.firstElementChild !== item) {
      drawer.insertBefore(item, drawer.firstElementChild);
    }
  }

  function abhEnsureMobileAdmin() {
    var nav = window.abhAdminNav;
    if (!nav || !nav.items || !nav.items.length) return;
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;

    Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var label = (a.textContent || "").replace(/\s+/g, " ").trim();
      // "Shots" is the legacy label for the movie list drawer entry.
      if (a.getAttribute("data-abh-admin") === "1" || a.getAttribute("data-abh-shots") === "1" || label === "ABH Movies" || label === "Shots" || label === "Admin") {
        li.parentNode.removeChild(li);
      }
    });

    var item = document.createElement("li");
    var a = document.createElement("a");
    a.href = "#";
    a.setAttribute("data-abh-admin", "1");
    a.setAttribute("data-abh-parent", "1");
    a.setAttribute("aria-expanded", "false");
    a.textContent = nav.label || "Admin";
    item.appendChild(a);
    var sub = document.createElement("ul");
    nav.items.forEach(function (row) {
      var li = document.createElement("li");
      var link = document.createElement("a");
      link.href = row.url;
      link.textContent = row.label || "";
      if (row.key === "edit-writeup") link.setAttribute("data-abh-edit-writeup", "1");
      if (row.key === "edit-movie") link.setAttribute("data-abh-edit-movie", "1");
      if (row.key === "edit-page") link.setAttribute("data-abh-edit-page", "1");
      if (row.key === "edit-post") link.setAttribute("data-abh-edit-post", "1");
      if (row.key === "shots") link.setAttribute("data-abh-shots", "1");
      if (row.key === "signout") link.setAttribute("data-abh-signout", "1");
      li.appendChild(link);
      sub.appendChild(li);
    });
    item.appendChild(sub);
    sub.style.display = "none";
    drawer.appendChild(item);
  }

  function abhEnsureMobileAccount() {
    var items = window.abhAccountNav;
    if (!items || !items.length) return;
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;
    Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (a && (a.getAttribute("data-abh-profile") === "1" || a.getAttribute("data-abh-services") === "1" || a.getAttribute("data-abh-journal") === "1" || a.getAttribute("data-abh-calendar") === "1" || a.getAttribute("data-abh-account") === "1")) li.parentNode.removeChild(li);
    });
    var signout = null;
    Array.prototype.forEach.call(drawer.children, function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (a && a.getAttribute("data-abh-signout") === "1") signout = li;
    });
    items.forEach(function (row) {
      var item = document.createElement("li");
      var a = document.createElement("a");
      a.href = row.url;
      a.setAttribute("data-abh-account", "1");
      if (row.key === "profile") a.setAttribute("data-abh-profile", "1");
      if (row.key === "services") a.setAttribute("data-abh-services", "1");
      if (row.key === "journal") a.setAttribute("data-abh-journal", "1");
      if (row.key === "calendar") a.setAttribute("data-abh-calendar", "1");
      a.textContent = row.label || "Profile";
      item.appendChild(a);
      if (signout) drawer.insertBefore(item, signout);
      else drawer.appendChild(item);
    });
  }

  function abhEnsureMobileSignOut() {
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;
    if (window.abhAdminNav && window.abhAdminNav.items && window.abhAdminNav.items.length) {
      Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
        if (li.nodeType !== 1) return;
        var a = li.querySelector(":scope > a");
        if (!a) return;
        var label = (a.textContent || "").replace(/\s+/g, " ").trim();
        if (a.getAttribute("data-abh-signout") === "1" || label === "Sign out") {
          li.parentNode.removeChild(li);
        }
      });
      return;
    }
    var nav = window.abhSignOutNav;
    if (!nav || !nav.url) return;

    var found = [];
    Array.prototype.forEach.call(drawer.children, function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var label = (a.textContent || "").replace(/\s+/g, " ").trim();
      if (a.getAttribute("data-abh-signout") === "1" || label === "Sign out") {
        found.push(li);
      }
    });

    var item = found[0] || null;
    for (var i = 1; i < found.length; i++) {
      found[i].parentNode.removeChild(found[i]);
    }
    if (!item) {
      item = document.createElement("li");
      var a = document.createElement("a");
      a.href = nav.url;
      a.setAttribute("data-abh-signout", "1");
      a.textContent = nav.label || "Sign out";
      item.appendChild(a);
    } else {
      var link = item.querySelector(":scope > a") || item.querySelector("a");
      if (link) {
        link.setAttribute("data-abh-signout", "1");
        link.setAttribute("href", nav.url);
        if (!(link.textContent || "").trim()) {
          link.textContent = nav.label || "Sign out";
        }
      }
    }
    if (drawer.lastElementChild !== item) {
      drawer.appendChild(item);
    }
  }

  function abhMobileSubmenus() {
    var $menu = $("ul.iot-menu-left-ul");
    if (!$menu.length || $menu.data("abh-accordion")) return;
    $menu.data("abh-accordion", 1);
    $menu.children("li").children("ul").hide();
    $menu.on("click", "a[data-abh-parent='1']", function (e) {
      e.preventDefault();
      var $a = $(this);
      var $li = $a.closest("li");
      var $sub = $li.children("ul");
      if (!$sub.length) return;
      var open = $sub.is(":visible");
      $li.siblings("li").children("ul").slideUp(160);
      $li.siblings("li").children("a[data-abh-parent='1']").attr("aria-expanded", "false").removeClass("is-open");
      if (open) {
        $sub.slideUp(160);
        $a.attr("aria-expanded", "false").removeClass("is-open");
      } else {
        $sub.slideDown(160);
        $a.attr("aria-expanded", "true").addClass("is-open");
      }
    });
  }

  function abhStripMobileCategoryNav() {
    var drawer = document.querySelector("#iot-menu-left > ul.iot-menu-left-ul") ||
      document.querySelector("ul.iot-menu-left-ul");
    if (!drawer) return;
    Array.prototype.forEach.call(Array.prototype.slice.call(drawer.children), function (li) {
      if (li.nodeType !== 1) return;
      var a = li.querySelector(":scope > a");
      if (!a) return;
      var label = (a.textContent || "").replace(/\s+/g, " ").trim().toLowerCase();
      var href = (a.getAttribute("href") || "").toLowerCase();
      if (label === "cult" || label === "independent" || label === "international" ||
        /\/movies\/(cult|independent|international)\/?(\?|$)/.test(href)) {
        li.parentNode.removeChild(li);
      }
    });
  }

  function abhInitMobileNav() {
    abhStripMobileCategoryNav();
    abhEnsureMobileLibrary();
    abhEnsureMobileAdmin();
    abhEnsureMobileSignOut();
    abhEnsureMobileAccount();
    abhMobileSubmenus();
  }

  // The header menus, the library's sort control and the watch card's country
  // list are all <details> dropdowns. A click anywhere outside an open one folds
  // it away; clicks on its own trigger or rows are left to the browser and their
  // own handlers.
  var abhDropdownSelector = "details.abh-browse-menu, details.abh-search-mode-menu, details.library-sort-menu, details.library-avail-menu, details.abh-watch-country-menu, details.nav-mystuff, details.abh-my-stuff";
  $(document).on("click", function (e) {
    if ($(e.target).closest(abhDropdownSelector).length) return;
    $(abhDropdownSelector).filter("[open]").each(function () {
      if (this.matches("details.library-avail-menu") && window.matchMedia("(min-width: 769px)").matches) return;
      this.open = false;
    });
  });

  $(document).on("click", ".abh-header-admin-toggle", function (e) {
    e.preventDefault();
    e.stopPropagation();
    var $wrap = $(this).closest(".abh-header-admin");
    var open = !$wrap.hasClass("is-open");
    $(".abh-header-admin").removeClass("is-open").find(".abh-header-admin-toggle").attr("aria-expanded", "false");
    if (open) {
      $wrap.addClass("is-open");
      $(this).attr("aria-expanded", "true");
    }
  });
  $(document).on("click", function (e) {
    if (!$(e.target).closest(".abh-header-admin").length) {
      $(".abh-header-admin").removeClass("is-open").find(".abh-header-admin-toggle").attr("aria-expanded", "false");
    }
  });

  // Print config before Magazinely clone when possible.
  function abhStripHeaderHamburger() {
    $(".iot-menu-left-open, #iot-menu-left, .iot-menu-left-filter").remove();
  }
  abhInitMobileNav();
  abhStripHeaderHamburger();
  $(document).on("click", ".iot-menu-left-open", function () {
    setTimeout(abhInitMobileNav, 0);
  });
  setTimeout(function () { abhInitMobileNav(); abhStripHeaderHamburger(); }, 50);
  setTimeout(function () { abhInitMobileNav(); abhStripHeaderHamburger(); }, 300);

  function abhSyncSearchStuck() {
    var nav = document.querySelector(".abh-top-bar");
    if (!nav) {
      return;
    }
    var admin = 0;
    if (document.body.classList.contains("admin-bar")) {
      admin = window.matchMedia("(max-width:782px)").matches ? 46 : 32;
    }
    nav.classList.toggle("is-stuck", Math.abs(nav.getBoundingClientRect().top - admin) < 2);
  }
  $(abhSyncSearchStuck);
  $(window).on("scroll resize", abhSyncSearchStuck);

  function abhCompactHeader() {
    return !!(window.matchMedia && window.matchMedia("(max-width:640px)").matches);
  }
  var abhSearchHome = null;
  function abhCloseHeaderSearch() {
    var form = document.getElementById("abh-header-search");
    if (form && abhSearchHome && form.parentNode !== abhSearchHome) {
      abhSearchHome.appendChild(form);
    }
    document.body.classList.remove("is-abh-header-search");
    var toggle = document.querySelector(".abh-header-search-toggle");
    if (toggle) toggle.setAttribute("aria-expanded", "false");
    var overlay = document.querySelector(".abh-header-search-overlay");
    if (overlay) overlay.hidden = true;
  }
  function abhOpenHeaderSearch() {
    var form = document.getElementById("abh-header-search");
    var slot = document.querySelector(".abh-header-search-slot");
    var overlay = document.querySelector(".abh-header-search-overlay");
    if (!form || !slot) return;
    if (!abhSearchHome) {
      abhSearchHome = form.parentNode;
    }
    slot.appendChild(form);
    document.body.classList.add("is-abh-header-search");
    var toggle = document.querySelector(".abh-header-search-toggle");
    if (toggle) toggle.setAttribute("aria-expanded", "true");
    if (overlay) overlay.hidden = false;
    var q = form.querySelector("input[type=search]");
    if (q) {
      q.focus();
    }
  }
  $(document).on("click", ".abh-loop-nav-search", function (e) {
    e.preventDefault();
    if (document.body.classList.contains("is-abh-header-search")) {
      abhCloseHeaderSearch();
    } else {
      abhOpenHeaderSearch();
    }
  });
  $(document).on("click", ".abh-header-search-toggle", function (e) {
    e.preventDefault();
    e.stopPropagation();
    if (document.body.classList.contains("is-abh-header-search")) {
      abhCloseHeaderSearch();
    } else {
      abhOpenHeaderSearch();
    }
  });
  $(document).on("click", function (e) {
    if (!document.body.classList.contains("is-abh-header-search")) return;
    if (e.target.closest(".abh-header-search-overlay")) return;
    abhCloseHeaderSearch();
  });
  $(document).on("click", ".abh-header-search-close", function (e) {
    e.preventDefault();
    abhCloseHeaderSearch();
  });
  $(document).on("keydown", function (e) {
    if (e.key === "Escape" && document.body.classList.contains("is-abh-header-search")) {
      abhCloseHeaderSearch();
    }
  });
  $(window).on("resize", function () {
    var dock = document.getElementById("abh-nextup-dock");
    if (dock) {
      var pop = dock.querySelector(".abh-nextup-dock-pop");
      var compact = dock.querySelector(".abh-nextup-dock-compact");
      if (pop) pop.hidden = true;
      if (compact) compact.setAttribute("aria-expanded", "false");
    }
  });
  $(document).on("click", ".abh-nextup-dock-compact", function (e) {
    if (this.getAttribute("data-abh-open-nextup")) {
      return;
    }
    e.preventDefault();
    e.stopPropagation();
    if (!abhCompactHeader()) return;
    var dock = document.getElementById("abh-nextup-dock");
    if (!dock) return;
    var pop = dock.querySelector(".abh-nextup-dock-pop");
    var compact = dock.querySelector(".abh-nextup-dock-compact");
    if (!pop) return;
    var open = pop.hidden;
    pop.hidden = !open;
    if (compact) compact.setAttribute("aria-expanded", open ? "true" : "false");
  });
  $(document).on("click", function (e) {
    var dock = document.getElementById("abh-nextup-dock");
    if (!dock || dock.contains(e.target)) return;
    var pop = dock.querySelector(".abh-nextup-dock-pop");
    var compact = dock.querySelector(".abh-nextup-dock-compact");
    if (pop) pop.hidden = true;
    if (compact) compact.setAttribute("aria-expanded", "false");
  });
  $(document).on("click", ".abh-nextup-dock-pop-open", function () {
    var dock = document.getElementById("abh-nextup-dock");
    if (!dock) return;
    var pop = dock.querySelector(".abh-nextup-dock-pop");
    var compact = dock.querySelector(".abh-nextup-dock-compact");
    if (pop) pop.hidden = true;
    if (compact) compact.setAttribute("aria-expanded", "false");
  });

  function abhPlaceConjureDock() {
    var dock = document.getElementById("abh-conjure-dock");
    var home = document.querySelector(".abh-top-bar-conjure");
    if (!dock || !home) return;
    if (dock.parentNode !== home) home.appendChild(dock);
  }
  abhPlaceConjureDock();
  $(window).on("resize", abhPlaceConjureDock);
});
JS;
		$handle = "magazinely-custom-js-jquery";
		$boot   = "window.abhLibraryNav=" . $config . ";window.abhSignOutNav=" . $signout . ";window.abhAdminNav=" . $admin . ";window.abhAccountNav=" . $account . ";";
		if ( wp_script_is( $handle, "registered" ) || wp_script_is( $handle, "enqueued" ) ) {
			wp_enqueue_script( $handle );
			// before: available when child custom.js clones the drawer
			wp_add_inline_script( $handle, $boot, "before" );
			wp_add_inline_script( $handle, $js, "after" );
		} else {
			wp_add_inline_script( "jquery", $boot . $js, "after" );
		}
	},
	100
);

/**
 * Retire the customizer's "My Collection" button.
 *
 * It pointed at /collection/?sort=recent, which the site no longer answers, and
 * the mods belong to the theme this site left behind -- so it was a dead link
 * waiting for the day that theme is previewed again. The library pill in the
 * menu bar is the way in now. Cleared once under a guard option rather than on
 * every request, because the mods are a database row, not a file.
 */
add_action(
	'init',
	function () {
		if ( '1' === (string) get_option( 'abh_header_button_retired' ) ) {
			return;
		}
		$mods = get_option( 'theme_mods_minimalist-blogger-x' );
		if ( is_array( $mods ) ) {
			foreach ( array( 'navigation_large_rightalignedbutton_text', 'navigation_large_rightalignedbutton_link', 'navigation_large_rightalignedbutton_link_targetblank' ) as $key ) {
				unset( $mods[ $key ] );
			}
			update_option( 'theme_mods_minimalist-blogger-x', $mods );
		}
		update_option( 'abh_header_button_retired', '1', false );
	},
	30
);

