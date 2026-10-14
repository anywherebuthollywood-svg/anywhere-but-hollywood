<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The weekly digest: this week's top five, mailed to the site admin.
 *
 * Five decisions carry the design:
 *
 * 1. The ranking is the landing counter (landings.php), not Facebook's
 *    post_clicks. That table is keyed by day for exactly this question, so a
 *    week is one SUM over seven days and no second store of reader interest
 *    gets invented. It also means the digest counts every outlet at once —
 *    Facebook, email, direct — instead of the one outlet that has an API.
 * 2. The week runs Wednesday to Tuesday and the weekly event fires on
 *    Wednesday, so the scheduled mail always reports a complete week. A manual
 *    Send now reports the week so far, which is what pressing it on a Tuesday
 *    is asking for.
 * 3. The offer sentence is abh_fb_watch_offer_line() and the label is
 *    abh_fb_movie_label() — the two helpers the Page post already uses. The
 *    digest therefore cannot drift into a second wording for the same offer,
 *    and a film with a trailer picks up "Trailer, " and nothing else. The
 *    browser suite pins that sentence for both surfaces (facebook.spec.js).
 * 4. Films nobody opened are not padding. A thin week sends a shorter digest,
 *    and a week with no counted landings sends nothing at all.
 * 5. The send is off until it is turned on under Settings → ABH → Weekly
 *    Digest, which also carries the category, the address, a preview and a
 *    Send now button. The event is pinned to Wednesday 14:00 site time; the
 *    options page is the only place the decision lives.
 */

function abh_digest_hook() {
	return 'abh_weekly_digest';
}

/**
 * How many films the digest names.
 *
 * The heading says "top five", so this is the single place to change when it
 * becomes "top ten".
 *
 * @return int
 */
function abh_digest_limit() {
	return 5;
}

/**
 * The hour, site time, the Wednesday send is pinned to.
 *
 * @return int
 */
function abh_digest_hour() {
	return 14;
}

/**
 * @return bool
 */
function abh_digest_enabled() {
	return get_option( 'abh_digest_enabled' ) === '1';
}

/**
 * Where the digest goes. The site admin's address unless it is overridden.
 *
 * @return string Valid address, or '' when there is nowhere to send.
 */
function abh_digest_recipient() {
	$to = trim( (string) get_option( 'abh_digest_recipient', '' ) );
	if ( $to === '' ) {
		$to = trim( (string) get_option( 'admin_email' ) );
	}
	return is_email( $to ) ? $to : '';
}

/**
 * The category the digest is drawn from, '' for every film.
 *
 * A slug that no longer exists reads as "every film" rather than as an empty
 * digest, because a renamed term should not silently stop the mail.
 *
 * @return string
 */
function abh_digest_category_slug() {
	$slug = sanitize_title( (string) get_option( 'abh_digest_category', '' ) );
	if ( $slug === '' || ! function_exists( 'abh_movie_category_taxonomy' ) ) {
		return '';
	}
	$term = get_term_by( 'slug', $slug, abh_movie_category_taxonomy() );
	return $term instanceof WP_Term ? $slug : '';
}

/**
 * The category's name, '' when the digest covers every film.
 *
 * @return string
 */
function abh_digest_category_name() {
	$slug = abh_digest_category_slug();
	if ( $slug === '' ) {
		return '';
	}
	$term = get_term_by( 'slug', $slug, abh_movie_category_taxonomy() );
	return $term instanceof WP_Term ? (string) $term->name : '';
}

/**
 * The week that just ended: the Wednesday before today through its Tuesday.
 *
 * Runs on a Wednesday, so the window is the week the previous digest covered
 * last: 7 Oct asks for 30 Sep – 6 Oct. On any other day it is the week in
 * progress, which is what a manual Send now should report.
 *
 * The arithmetic is done on DateTimeImmutable in the site's timezone. Building
 * the dates from date strings would put the container clock (UTC) and the site
 * clock on either side of midnight and move the whole week a day.
 *
 * @param int $when Unix time to read the calendar from; 0 for now.
 * @return array{start:string,end:string,start_ts:int,end_ts:int}
 */
function abh_digest_window( $when = 0 ) {
	$when  = $when > 0 ? (int) $when : time();
	$today = new DateTimeImmutable( '@' . $when );
	$today = $today->setTimezone( wp_timezone() )->setTime( 0, 0, 0 );

	// 3 is Wednesday: 0 days back on a Wednesday means the week in progress, so
	// a Wednesday reads the week that closed yesterday.
	$back = ( (int) $today->format( 'N' ) - 3 + 7 ) % 7;
	if ( $back === 0 ) {
		$back = 7;
	}
	$start = $today->modify( '-' . $back . ' days' );
	$end   = $start->modify( '+6 days' );

	return array(
		'start'    => $start->format( 'Y-m-d' ),
		'end'      => $end->format( 'Y-m-d' ),
		'start_ts' => $start->getTimestamp(),
		'end_ts'   => $end->getTimestamp(),
	);
}

/**
 * "30 Sep to 6 Oct 2026" — the year is said once when both ends share it.
 *
 * @param array $window Window from abh_digest_window().
 * @return string
 */
function abh_digest_window_label( $window ) {
	$start = isset( $window['start_ts'] ) ? (int) $window['start_ts'] : 0;
	$end   = isset( $window['end_ts'] ) ? (int) $window['end_ts'] : 0;
	if ( $start < 1 || $end < 1 ) {
		return '';
	}
	if ( wp_date( 'Y', $start ) === wp_date( 'Y', $end ) ) {
		return wp_date( 'j M', $start ) . ' to ' . wp_date( 'j M Y', $end );
	}
	return wp_date( 'j M Y', $start ) . ' to ' . wp_date( 'j M Y', $end );
}

/**
 * "This week's top five" plus the category name, when there is one.
 *
 * @return string
 */
function abh_digest_heading() {
	$head = "This week's top five";
	$name = abh_digest_category_name();
	if ( $name !== '' ) {
		$head .= ' ' . $name;
	}
	return $head;
}

/**
 * "[Anywhere But Hollywood] This week's top five Unusual Movies".
 *
 * @return string
 */
function abh_digest_subject() {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	return sprintf( '[%s] %s', $site, abh_digest_heading() );
}

/**
 * The five films the counter saw most, over the window.
 *
 * Only published movies count: a film that was pulled mid-week does not belong
 * in a mail whose links would 404. Ties fall to the newer post id, so the order
 * is stable between the preview and the send instead of following whatever
 * order MySQL happened to return.
 *
 * @param array  $window    Window from abh_digest_window().
 * @param string $term_slug Category slug, '' for every film.
 * @param int    $limit     Rows wanted; 0 for abh_digest_limit().
 * @return array<int,array{id:int,hits:int}>
 */
function abh_digest_top_ids( $window, $term_slug = '', $limit = 0 ) {
	global $wpdb;
	$limit = $limit > 0 ? (int) $limit : abh_digest_limit();
	$limit = max( 1, min( 20, $limit ) );
	$start = isset( $window['start'] ) ? (string) $window['start'] : '';
	$end   = isset( $window['end'] ) ? (string) $window['end'] : '';
	if ( $start === '' || $end === '' ) {
		return array();
	}

	$table = abh_landings_table();
	$join  = '';
	$args  = array( $start, $end );

	if ( $term_slug !== '' && function_exists( 'abh_movie_category_taxonomy' ) ) {
		$tax  = abh_movie_category_taxonomy();
		$join = " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = l.movie_id"
			. " INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s"
			. " INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = %s";
		// The join's two placeholders come first in the statement, so they lead.
		$args = array( $tax, $term_slug, $start, $end );
	}
	$args[] = $limit;

	$sql = "SELECT l.movie_id, SUM(l.hits) AS hits
		FROM {$table} l
		INNER JOIN {$wpdb->posts} p ON p.ID = l.movie_id AND p.post_type = 'movie' AND p.post_status = 'publish'"
		. $join
		. ' WHERE l.day >= %s AND l.day <= %s
		GROUP BY l.movie_id
		ORDER BY hits DESC, l.movie_id DESC
		LIMIT %d';

	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
	$out  = array();
	foreach ( (array) $rows as $row ) {
		$out[] = array(
			'id'   => (int) $row['movie_id'],
			'hits' => (int) $row['hits'],
		);
	}
	return $out;
}

/**
 * Short label for a film: the same one the Page post names it by.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_digest_movie_label( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( function_exists( 'abh_fb_movie_label' ) ) {
		return abh_fb_movie_label( $movie_id );
	}
	return (string) get_the_title( $movie_id );
}

/**
 * The film's name without the year — the item heading, while the link keeps
 * the year.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_digest_movie_title( $movie_id ) {
	$movie_id = (int) $movie_id;
	$title    = trim( (string) get_post_meta( $movie_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = trim( (string) get_the_title( $movie_id ) );
	}
	return $title;
}

/**
 * The two lines under the title: the same description chain the movie page
 * hands to Facebook, trimmed the way that one trims it.
 *
 * The order is the movie page's own — the public writeup, then the tagline,
 * then the catalog overview — so a film whose writeup is still held shows the
 * text a reader would actually find on its page rather than nothing at all.
 *
 * @param int $movie_id Movie post ID.
 * @param int $words    Words to keep; 0 for the movie page's 40.
 * @return string
 */
function abh_digest_movie_excerpt( $movie_id, $words = 0 ) {
	$movie_id = (int) $movie_id;
	$words    = $words > 0 ? (int) $words : 40;
	if ( $movie_id < 1 ) {
		return '';
	}
	$text = function_exists( 'abh_movie_editorial' ) ? abh_movie_editorial( $movie_id, true ) : '';
	if ( trim( (string) $text ) === '' ) {
		$text = trim( (string) get_post_meta( $movie_id, 'cf_tagline', true ) );
	}
	if ( trim( (string) $text ) === '' ) {
		$text = trim( (string) get_post_meta( $movie_id, 'cf_overview', true ) );
	}
	if ( trim( (string) $text ) === '' ) {
		return '';
	}
	return wp_trim_words( wp_strip_all_tags( (string) $text ), $words, '…' );
}

/**
 * The poster, by the same route the movie page takes to it.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_digest_movie_poster( $movie_id ) {
	$movie_id = (int) $movie_id;
	$url      = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $movie_id ) : '';
	if ( $url === '' ) {
		$url = get_the_post_thumbnail_url( $movie_id, 'medium' );
	}
	return is_string( $url ) ? $url : '';
}

/**
 * The film's page, tagged so the digest reads back in the Landings column as
 * email traffic with the placement named.
 *
 * @param int $movie_id Movie post ID.
 * @return string
 */
function abh_digest_movie_link( $movie_id ) {
	if ( ! function_exists( 'abh_movie_click_url' ) ) {
		return '';
	}
	return abh_movie_click_url( (int) $movie_id, 'email', 'digest', 'email', 'weekly_digest' );
}

/**
 * One digest item, built from the site rather than from stored HTML.
 *
 * @param int $movie_id Movie post ID.
 * @param int $hits     Landings in the window.
 * @return array{id:int,hits:int,title:string,label:string,offer:string,excerpt:string,poster:string,link:string}
 */
function abh_digest_item( $movie_id, $hits = 0 ) {
	$movie_id = (int) $movie_id;
	return array(
		'id'      => $movie_id,
		'hits'    => (int) $hits,
		'title'   => abh_digest_movie_title( $movie_id ),
		'label'   => abh_digest_movie_label( $movie_id ),
		'offer'   => function_exists( 'abh_fb_watch_offer_line' ) ? abh_fb_watch_offer_line( $movie_id ) : '',
		'excerpt' => abh_digest_movie_excerpt( $movie_id ),
		'poster'  => abh_digest_movie_poster( $movie_id ),
		'link'    => abh_digest_movie_link( $movie_id ),
	);
}

/**
 * The mail itself: one 600px card on grey, a row per film.
 *
 * Table markup and inline styles only, because a mail client is not a browser:
 * no classes, no external sheet, and the poster carries its width in an
 * attribute as well as in a style. The two families are the ones the movie page
 * already pairs — the headings in the serif, everything else in the sans — with
 * Georgia and Arial as the fallbacks every client has.
 *
 * @param array<int,array> $items  Items from abh_digest_item().
 * @param array            $window Window from abh_digest_window().
 * @return string
 */
function abh_digest_html( $items, $window ) {
	$items = is_array( $items ) ? $items : array();
	$gold  = '#8a6b16'; // The deep gold the site links with on white.
	$serif = "Georgia,'Times New Roman',serif";
	$sans  = 'Arial,Helvetica,sans-serif';
	$rule  = 'border-top:1px solid #e8ebee;';

	$html  = "<!DOCTYPE html>\n<html><head><meta charset=\"utf-8\">";
	$html .= "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">";
	$html .= '<title>' . esc_html( abh_digest_subject() ) . "</title></head>\n";
	$html .= "<body style=\"margin:0;padding:0;background:#eceff1;\">\n";
	$html .= "<table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\" style=\"background:#eceff1;\">\n";
	$html .= "<tr><td align=\"center\" style=\"padding:24px 12px;\">\n";
	$html .= "<table role=\"presentation\" width=\"600\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\" style=\"width:600px;max-width:600px;background:#ffffff;border:1px solid #e3e6e9;\">\n";

	$html .= '<tr><td colspan="2" style="padding:30px 28px 18px;' . $rule . '">';
	$html .= '<div style="font-family:' . $sans . ';font-size:11px;line-height:1.4;font-weight:bold;letter-spacing:.16em;color:#8a9096;">' . esc_html( strtoupper( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . '</div>';
	$html .= '<div style="font-family:' . $serif . ';font-size:27px;line-height:1.25;font-weight:bold;color:#1d2327;margin:10px 0 6px;">' . esc_html( abh_digest_heading() ) . '</div>';
	$html .= '<div style="font-family:' . $sans . ';font-size:13px;line-height:1.5;color:#6b7378;">' . esc_html( abh_digest_window_label( $window ) ) . '</div>';
	$html .= "</td></tr>\n";

	if ( ! $items ) {
		$html .= '<tr><td colspan="2" style="padding:20px 28px 26px;' . $rule . 'font-family:' . $sans . ';font-size:15px;line-height:1.55;color:#3c434a;">' . esc_html( 'No film was opened that week.' ) . "</td></tr>\n";
	}

	foreach ( $items as $index => $item ) {
		$item   = is_array( $item ) ? $item : array();
		$rank   = (int) $index + 1;
		$top    = $rank > 1 ? $rule : '';
		$poster = isset( $item['poster'] ) ? (string) $item['poster'] : '';
		$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
		$text   = isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '';
		$link   = isset( $item['link'] ) ? (string) $item['link'] : '';
		$line   = trim( ( isset( $item['offer'] ) ? (string) $item['offer'] : '' ) . ' for ' . ( isset( $item['label'] ) ? (string) $item['label'] : '' ) );

		$html .= "<tr>\n";
		$html .= '<td valign="top" width="150" style="' . $top . 'padding:18px 0 18px 28px;width:150px;">';
		if ( $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" width="122" alt="" style="display:block;width:122px;height:auto;border:0;outline:none;text-decoration:none;">';
		}
		$html .= "</td>\n";
		$html .= '<td valign="top" style="' . $top . 'padding:18px 28px 18px 16px;font-family:' . $sans . ';font-size:15px;line-height:1.55;color:#3c434a;">';
		$html .= '<div style="font-family:' . $sans . ';font-size:13px;line-height:1.4;font-weight:bold;color:#8a9096;">' . (int) $rank . '</div>';
		$html .= '<div style="font-family:' . $serif . ';font-size:21px;line-height:1.3;font-weight:bold;color:#1d2327;margin:2px 0 8px;">' . esc_html( $title ) . '</div>';
		if ( $text !== '' ) {
			$html .= '<div style="margin:0 0 10px;">' . esc_html( $text ) . '</div>';
		}
		if ( $link !== '' && $line !== 'for' ) {
			$html .= '<div><a href="' . esc_url( $link ) . '" style="color:' . $gold . ';text-decoration:underline;">' . esc_html( $line ) . '</a></div>';
		}
		$html .= "</td>\n</tr>\n";
	}

	$html .= '<tr><td colspan="2" style="padding:18px 28px 24px;' . $rule . 'font-family:' . $sans . ';font-size:12px;line-height:1.6;color:#8a9096;">';
	$html .= esc_html( 'You get this because you run ' . abh_public_host() . '. Turn it off under Settings → ABH → Weekly Digest.' );
	$html .= "</td></tr>\n";

	$html .= "</table>\n</td></tr></table>\n</body></html>\n";
	return $html;
}

/**
 * Every part a send needs, assembled but not sent — so the options page can
 * preview exactly what the list would carry.
 *
 * @param array|null $window Window, or null for the week that just ended.
 * @return array{window:array,label:string,heading:string,subject:string,category:string,items:array,html:string}
 */
function abh_digest_build( $window = null ) {
	$window = is_array( $window ) ? $window : abh_digest_window();
	$slug   = abh_digest_category_slug();
	$top    = abh_digest_top_ids( $window, $slug, abh_digest_limit() );
	$items  = array();
	foreach ( $top as $row ) {
		$items[] = abh_digest_item( $row['id'], $row['hits'] );
	}
	return array(
		'window'   => $window,
		'label'    => abh_digest_window_label( $window ),
		'heading'  => abh_digest_heading(),
		'subject'  => abh_digest_subject(),
		'category' => $slug,
		'items'    => $items,
		'html'     => abh_digest_html( $items, $window ),
	);
}

/**
 * Send the digest, and remember what went out.
 *
 * No recipient and a week with nothing counted are both reported rather than
 * sent: an empty card in the inbox is worse than no card, and the options page
 * shows the reason.
 *
 * @param array|null $window Window, or null for the week that just ended.
 * @return array{sent:bool,to:string,subject:string,label:string,ids:int[],error:string}
 */
function abh_digest_send( $window = null ) {
	$to    = abh_digest_recipient();
	$mail  = abh_digest_build( $window );
	$reply = array(
		'sent'    => false,
		'to'      => $to,
		'subject' => $mail['subject'],
		'label'   => $mail['label'],
		'ids'     => array(),
		'error'   => '',
	);
	if ( $to === '' ) {
		$reply['error'] = 'No recipient address is set.';
		return $reply;
	}
	if ( ! $mail['items'] ) {
		$reply['error'] = 'No film was opened in the week, so nothing was sent.';
		return $reply;
	}
	$reply['ids'] = array_map(
		function ( $item ) {
			return (int) $item['id'];
		},
		$mail['items']
	);

	$sent = wp_mail(
		$to,
		$mail['subject'],
		$mail['html'],
		array( 'Content-Type: text/html; charset=UTF-8' )
	);
	$reply['sent'] = (bool) $sent;
	if ( ! $sent ) {
		$reply['error'] = 'wp_mail() reported a failure.';
	}
	update_option(
		'abh_digest_last',
		array(
			'time'    => time(),
			'to'      => $to,
			'subject' => $mail['subject'],
			'window'  => $mail['label'],
			'ids'     => $reply['ids'],
			'sent'    => (bool) $sent,
		),
		false
	);
	return $reply;
}

/**
 * When the next Wednesday send is due, site time.
 *
 * @param int $from Unix time to count from; 0 for now.
 * @return int
 */
function abh_digest_next_run( $from = 0 ) {
	$from = $from > 0 ? (int) $from : time();
	$when = new DateTimeImmutable( '@' . $from );
	$when = $when->setTimezone( wp_timezone() );
	$hour = abh_digest_hour();
	$next = $when->setTime( $hour, 0, 0 );
	// 3 is Wednesday: keep today's 14:00 only if it is still ahead.
	if ( (int) $when->format( 'N' ) !== 3 || $next <= $when ) {
		$next = $next->modify( 'next wednesday' )->setTime( $hour, 0, 0 );
	}
	return $next->getTimestamp();
}

/**
 * Keep the event in step with the switch.
 *
 * A weekly event keeps its own time, so scheduling it for Wednesday 14:00 means
 * every run after that is a Wednesday 14:00 too. Turning the switch off clears
 * the event instead of leaving a sleeping one behind.
 */
function abh_digest_sync_schedule() {
	$hook = abh_digest_hook();
	if ( ! abh_digest_enabled() ) {
		if ( wp_next_scheduled( $hook ) ) {
			wp_clear_scheduled_hook( $hook );
		}
		return;
	}
	if ( ! wp_next_scheduled( $hook ) ) {
		wp_schedule_event( abh_digest_next_run(), 'weekly', $hook );
	}
}

add_action( 'init', 'abh_digest_sync_schedule', 20 );

/**
 * The weekly run.
 *
 * The Playwright gate is here rather than in abh_digest_send(), so a local test
 * run cannot start mailing on a schedule while the browser suite can still ask
 * for exactly one send and watch it arrive.
 */
function abh_digest_cron() {
	if ( ! abh_digest_enabled() || abh_is_playwright_run() ) {
		return;
	}
	abh_digest_send();
}

add_action( abh_digest_hook(), 'abh_digest_cron' );

/**
 * Save, send, or both, from the options page.
 *
 * The action buttons share one nonce, the way the Analytics tab does.
 */
function abh_digest_handle_post() {
	if ( ! isset( $_POST['abh_digest_settings_nonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( wp_unslash( $_POST['abh_digest_settings_nonce'] ), 'abh_digest_settings' ) ) {
		echo '<div class="error"><p>That form expired. Reload and try again.</p></div>';
		return;
	}

	if ( isset( $_POST['abh_digest_save'] ) ) {
		update_option( 'abh_digest_enabled', empty( $_POST['abh_digest_enabled'] ) ? '0' : '1', false );

		$slug = isset( $_POST['abh_digest_category'] ) ? sanitize_title( wp_unslash( $_POST['abh_digest_category'] ) ) : '';
		if ( $slug !== '' && ! taxonomy_exists( abh_movie_category_taxonomy() ) ) {
			$slug = '';
		} elseif ( $slug !== '' && ! ( get_term_by( 'slug', $slug, abh_movie_category_taxonomy() ) instanceof WP_Term ) ) {
			$slug = '';
		}
		update_option( 'abh_digest_category', $slug, false );

		$raw = isset( $_POST['abh_digest_recipient'] ) ? trim( (string) wp_unslash( $_POST['abh_digest_recipient'] ) ) : '';
		if ( $raw !== '' && ! is_email( $raw ) ) {
			echo '<div class="error"><p>That is not an email address, so the digest keeps using the site admin address.</p></div>';
			$raw = '';
		}
		update_option( 'abh_digest_recipient', $raw, false );

		// The schedule follows the switch in the same request, so the next-run
		// line reads true before the page finishes painting.
		abh_digest_sync_schedule();
		echo '<div class="updated"><p>Saved.</p></div>';
	}

	if ( isset( $_POST['abh_digest_send_now'] ) ) {
		$sent = abh_digest_send();
		if ( $sent['sent'] ) {
			echo '<div class="updated"><p>' . esc_html( sprintf( 'Sent "%s" to %s.', $sent['subject'], $sent['to'] ) ) . '</p></div>';
		} else {
			echo '<div class="error"><p>' . esc_html( '' !== $sent['error'] ? $sent['error'] : 'The digest was not sent.' ) . '</p></div>';
		}
	}
}

/**
 * Settings → ABH → Weekly Digest.
 *
 * The hub buffers this page and lifts the notices and the first <h1>, so the
 * shape is the one every other tab uses: notices, then a wrap.
 */
function abh_digest_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	abh_digest_handle_post();

	$enabled = abh_digest_enabled();
	$slug    = (string) get_option( 'abh_digest_category', '' );
	$custom  = (string) get_option( 'abh_digest_recipient', '' );
	$terms   = array();
	if ( function_exists( 'abh_movie_category_taxonomy' ) && taxonomy_exists( abh_movie_category_taxonomy() ) ) {
		$terms = get_terms(
			array(
				'taxonomy'   => abh_movie_category_taxonomy(),
				'hide_empty' => false,
			)
		);
	}
	$last  = get_option( 'abh_digest_last', array() );
	$next  = wp_next_scheduled( abh_digest_hook() );
	$build = abh_digest_build();

	echo '<div class="wrap">';
	echo '<h1>Weekly digest</h1>';
	echo '<p>The top ' . (int) abh_digest_limit() . ' films by landings in the week that just ended — Wednesday to Tuesday — each carrying the sentence the Facebook Page uses on every post. It leaves on Wednesday at ' . esc_html( (string) abh_digest_hour() ) . ':00 site time, and only while the switch below is on.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'abh_digest_settings', 'abh_digest_settings_nonce' );
	echo '<table class="form-table"><tbody>';

	echo '<tr><th scope="row">Weekly send</th><td>';
	echo '<label><input type="checkbox" name="abh_digest_enabled" value="1"' . checked( $enabled, true, false ) . ' /> Send the digest every Wednesday</label>';
	echo '<p class="description">Off by default. Nothing is mailed while this is unchecked.</p></td></tr>';

	echo '<tr><th scope="row"><label for="abh_digest_category">Category</label></th><td>';
	echo '<select id="abh_digest_category" name="abh_digest_category">';
	echo '<option value="">Every film</option>';
	foreach ( (array) $terms as $term ) {
		if ( ! ( $term instanceof WP_Term ) ) {
			continue;
		}
		echo '<option value="' . esc_attr( (string) $term->slug ) . '"' . selected( $slug, (string) $term->slug, false ) . '>' . esc_html( (string) $term->name ) . '</option>';
	}
	echo '</select>';
	echo '<p class="description">A category narrows both the ranking and the heading — the way a themed list such as Unusual Movies gets its title.</p></td></tr>';

	echo '<tr><th scope="row"><label for="abh_digest_recipient">Send to</label></th><td>';
	echo '<input id="abh_digest_recipient" name="abh_digest_recipient" type="email" class="regular-text" value="' . esc_attr( $custom ) . '" placeholder="' . esc_attr( (string) get_option( 'admin_email' ) ) . '" autocomplete="off" />';
	echo '<p class="description">Leave empty to use the site admin address.</p></td></tr>';

	echo '</tbody></table>';
	echo '<p><button type="submit" class="button button-primary" name="abh_digest_save" value="1">Save</button> ';
	echo '<button type="submit" class="button" name="abh_digest_send_now" value="1">Send now</button> ';
	echo '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'abh_digest_preview', '1', abh_settings_url( 'digest' ) ), 'abh_digest_preview' ) ) . '" target="_blank" rel="noopener">Preview</a></p>';
	echo '</form>';

	echo '<p class="description">Right now the list holds ' . (int) count( $build['items'] ) . ' film(s) for ' . esc_html( $build['label'] ) . '. Next run: ';
	echo $next ? esc_html( wp_date( 'D j M Y H:i', (int) $next ) ) : 'not scheduled';
	echo '. Last run: ';
	if ( is_array( $last ) && ! empty( $last['time'] ) ) {
		echo esc_html( wp_date( 'D j M Y H:i', (int) $last['time'] ) ) . ' — ' . esc_html( (string) $last['window'] ) . ' to ' . esc_html( (string) $last['to'] );
		if ( empty( $last['sent'] ) ) {
			echo ' (not sent)';
		}
	} else {
		echo 'never';
	}
	echo '.</p>';
	echo '</div>';
}

/**
 * The preview: the same HTML the mail carries, in its own tab.
 *
 * Rendered by the function the send uses, so what is looked at is what would be
 * mailed rather than a second layout to keep in step.
 */
add_action(
	'admin_init',
	function () {
		if ( empty( $_GET['abh_digest_preview'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'abh_digest_preview' );
		$build = abh_digest_build();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $build['html']; // phpcs:ignore WordPress.Security.EscapeOutput -- the builder escapes every value it interpolates.
		exit;
	}
);
