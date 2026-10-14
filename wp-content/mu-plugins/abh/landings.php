<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * First-party landing counter for movie pages.
 *
 * Records how many times a movie page was opened, and from where, so the
 * Movies admin can stop leaning on Facebook's post_clicks — which only ever
 * knew about Facebook, and only about the first comment.
 *
 * Three decisions carry the design:
 *
 * 1. Transport is a beacon to admin-ajax.php, not a counter in
 *    template_redirect. The page HTML is page-cached, so a PHP-side counter
 *    would see whatever the cache saw; admin-ajax.php is never cached.
 * 2. Storage is a table keyed by day, not post meta, because the Facebook
 *    insights window is 90 days and a total with no time dimension cannot
 *    answer it. It also keeps the hot path to one idempotent increment.
 *    A second table remembers who landed, one row per movie, day and visitor,
 *    so "landings" can be reported as a total and as a count of people without
 *    one figure ever standing in for the other.
 * 3. There is no allowlist. channel is read from utm_source, and an unknown
 *    value passes through as its own channel, so adding an outlet (Bluesky,
 *    Threads, whatever is next) needs no code here. `other` is reserved for
 *    traffic whose source could not be read at all; `direct` is traffic that
 *    carried no source. The alias map below only collapses spellings of the
 *    outlets we already know, and no outlet name appears outside this file.
 *
 * The write is a single increment on a public, idempotent endpoint, so the
 * nonce convention used elsewhere for member actions is deliberately not
 * followed: a nonce printed into a page-cached page goes stale, and a stale
 * nonce would silently drop real hits for up to a day. The gate that matters
 * is abh_landing_should_count().
 */

define( 'ABH_LANDINGS_DB_VER', 2 );

/**
 * The window landings are read over unless a caller asks for another one.
 *
 * 90 days is the window Facebook Insights reports over, so Landings means the
 * same span everywhere it appears: on a writeup, in the Movies list, and in the
 * daily figures the digest ranks from.
 */
define( 'ABH_LANDINGS_WINDOW_DAYS', 90 );

function abh_landings_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_landings';
}

/**
 * Who landed, one row per movie, day and visitor.
 *
 * Kept apart from the running totals: a row here means "this browser opened
 * this movie page that day", which is what a unique is. Adding it to the
 * counter's key instead would have multiplied the counter's rows by its
 * readers for no gain, and merging the two figures into one column would have
 * made a total and a head count impossible to tell apart.
 *
 * @return string
 */
function abh_landings_visitors_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_landing_visitors';
}

/**
 * The day uniques started being recorded.
 *
 * A total can reach back further than that: rows counted before this table
 * existed have a total and no visitors. Reporting the date is how the column
 * can say "no unique figure for this stretch" instead of printing a zero that
 * would read as nobody.
 *
 * @return string Y-m-d, or '' when nothing has been recorded yet.
 */
function abh_landing_visitors_since() {
	$since = (string) get_option( 'abh_landing_visitors_since', '' );
	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ? $since : '';
}

function abh_landings_install_table() {
	$installed = (int) get_option( 'abh_landings_db_ver', 0 );
	if ( $installed >= ABH_LANDINGS_DB_VER ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_landings_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		movie_id bigint(20) unsigned NOT NULL,
		day date NOT NULL,
		channel varchar(32) NOT NULL DEFAULT '',
		campaign varchar(64) NOT NULL DEFAULT '',
		hits bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY movie_day_channel_campaign (movie_id, day, channel, campaign),
		KEY day_idx (day)
	) {$charset};";
	dbDelta( $sql );
	$visitors = abh_landings_visitors_table();
	$sql_v    = "CREATE TABLE {$visitors} (
		movie_id bigint(20) unsigned NOT NULL,
		day date NOT NULL,
		visitor char(32) NOT NULL DEFAULT '',
		PRIMARY KEY  (movie_id, day, visitor),
		KEY day_idx (day)
	) {$charset};";
	dbDelta( $sql_v );
	if ( abh_landing_visitors_since() === '' ) {
		update_option( 'abh_landing_visitors_since', current_time( 'Y-m-d' ), false );
	}
	update_option( 'abh_landings_db_ver', ABH_LANDINGS_DB_VER, true );
}

add_action( 'init', 'abh_landings_install_table', 1 );

/**
 * Spellings of the outlets we already know, and nothing else.
 *
 * Cosmetic only: the left side is what utm_source (or a referrer host) says,
 * the right side is the label we store. Adding an outlet does not need an
 * entry here — an unlisted source is stored under its own name.
 *
 * @return array<string,string>
 */
function abh_landing_channel_aliases() {
	return array(
		'fb'            => 'facebook',
		'facebook'      => 'facebook',
		'facebook.com'  => 'facebook',
		'fb.com'        => 'facebook',
		'meta'          => 'facebook',
		'meta.com'      => 'facebook',
		'ig'            => 'instagram',
		'insta'         => 'instagram',
		'instagram'     => 'instagram',
		'instagram.com' => 'instagram',
		'twitter'       => 'twitter',
		'twitter.com'   => 'twitter',
		't.co'          => 'twitter',
		'x'             => 'twitter',
		'x.com'         => 'twitter',
	);
}

/**
 * Drop the subdomain labels outbound links actually arrive under.
 *
 * Facebook ships its own links through l.facebook.com and lm.facebook.com,
 * and its in-app browser reports m.facebook.com; all three mean Facebook.
 * Only the well-known pointer labels are dropped, so an unrecognised host
 * keeps its full name.
 *
 * @param string $host Host name.
 * @return string
 */
function abh_landing_channel_host( $host ) {
	$host  = strtolower( trim( (string) $host, ". \t\n\r\0\x0B" ) );
	$drop  = array( 'www', 'm', 'l', 'lm', 'mobile', 'touch', 'web' );
	$parts = explode( '.', $host );
	while ( count( $parts ) > 1 && in_array( $parts[0], $drop, true ) ) {
		array_shift( $parts );
	}
	return implode( '.', $parts );
}

/**
 * Collapse a utm_source, or a referrer, to a channel label.
 *
 * Accepts either a bare token (`fb`, `bluesky`) or a URL / host
 * (`https://l.facebook.com/?u=...`, `m.facebook.com`). An unreadable value
 * becomes `other`; an empty value stays empty, so the caller can tell "no
 * source at all" from "source I could not read".
 *
 * @param string $value utm_source value or referrer.
 * @return string
 */
function abh_landing_channel( $value ) {
	$value = trim( (string) $value );
	if ( $value === '' ) {
		return '';
	}
	if ( strpos( $value, '://' ) !== false || strpos( $value, '/' ) === 0 ) {
		$host = wp_parse_url( $value, PHP_URL_HOST );
		if ( is_string( $host ) && $host !== '' ) {
			$value = $host;
		}
	}
	$value = abh_landing_channel_host( $value );
	$value = preg_replace( '/[^a-z0-9._-]/', '', $value );
	$value = trim( (string) $value, '.' );
	if ( $value === '' ) {
		return 'other';
	}
	$aliases = abh_landing_channel_aliases();
	if ( isset( $aliases[ $value ] ) ) {
		return $aliases[ $value ];
	}
	return substr( $value, 0, 32 );
}

/**
 * Decide the channel for one beacon.
 *
 * utm_source wins. Failing that the referrer is the only signal left, but only
 * when it is somebody else's page: our own pages are internal navigation, and
 * recording our own hostname as an outlet would invent an outlet that does not
 * exist. Nothing at all is `direct`, which is a different fact from `other`
 * (a source that was there but could not be read).
 *
 * @param string $source   utm_source value.
 * @param string $referrer Full referrer, or the referrer's host.
 * @return string
 */
function abh_landing_resolve_channel( $source, $referrer = '' ) {
	$channel = abh_landing_channel( $source );
	if ( $channel === '' && trim( (string) $referrer ) !== '' && ! abh_landing_is_own_referrer( $referrer ) ) {
		$channel = abh_landing_channel( $referrer );
	}
	if ( $channel === '' ) {
		return 'direct';
	}
	return $channel;
}

/**
 * utm_content is a placement (`first_comment`, `thread_reply`), not an outlet.
 *
 * @param string $value utm_content value.
 * @return string
 */
function abh_landing_campaign( $value ) {
	return substr( sanitize_key( (string) $value ), 0, 64 );
}

/**
 * The placement for one beacon.
 *
 * utm_content names the placement — `first_comment`, `confirm`,
 * `comment_like`. A link tagged the conventional way instead, with the
 * placement in utm_campaign, is read too rather than stored blank.
 *
 * @param string $content  utm_content value.
 * @param string $campaign utm_campaign value.
 * @return string
 */
function abh_landing_placement( $content, $campaign = '' ) {
	$placement = abh_landing_campaign( $content );
	if ( $placement === '' ) {
		$placement = abh_landing_campaign( $campaign );
	}
	return $placement;
}

/**
 * The site's calendar day, which is the axis the insights window reads.
 *
 * @return string
 */
function abh_landing_day() {
	return current_time( 'Y-m-d' );
}

/**
 * A user agent that cannot be a reader.
 *
 * @param string $ua User agent; defaults to the request's.
 * @return bool
 */
function abh_landing_is_bot( $ua = '' ) {
	$ua = $ua !== '' ? $ua : ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '' );
	if ( trim( $ua ) === '' ) {
		return true;
	}
	$ua      = strtolower( $ua );
	$needles = array(
		'bot',
		'crawler',
		'crawl',
		'spider',
		'slurp',
		'preview',
		'prefetch',
		'facebookexternalhit',
		'curl/',
		'wget/',
		'python-requests',
		'python-urllib',
		'go-http-client',
		'okhttp',
		'java/',
		'headlesschrome',
		'lighthouse',
		'pingdom',
		'uptime',
		'ahrefs',
		'semrush',
		'monitoring',
	);
	foreach ( $needles as $needle ) {
		if ( strpos( $ua, $needle ) !== false ) {
			return true;
		}
	}
	return false;
}

/**
 * Link prefetching asks for the page without ever showing it.
 *
 * @return bool
 */
function abh_landing_is_prefetch() {
	foreach ( array( 'HTTP_PURPOSE', 'HTTP_SEC_PURPOSE' ) as $key ) {
		$value = isset( $_SERVER[ $key ] ) ? strtolower( (string) $_SERVER[ $key ] ) : '';
		if ( $value !== '' && strpos( $value, 'prefetch' ) !== false ) {
			return true;
		}
	}
	return false;
}

/**
 * The visitor's address. Used transiently by the ignore list; never stored.
 *
 * @return string
 */
function abh_landing_client_ip() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
}

/**
 * Addresses excluded from counting, one per line under Settings → Analytics.
 *
 * @return string[]
 */
function abh_landing_ignore_ips() {
	$raw = (string) get_option( 'abh_landing_ignore_ips', '' );
	$out = array();
	foreach ( preg_split( '/[\s,]+/', $raw ) as $ip ) {
		$ip = trim( (string) $ip );
		if ( $ip !== '' && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$out[] = $ip;
		}
	}
	return $out;
}

/**
 * @param string $ip Address; defaults to the request's.
 * @return bool
 */
function abh_landing_is_ignored_ip( $ip = '' ) {
	$ip = $ip !== '' ? $ip : abh_landing_client_ip();
	if ( $ip === '' ) {
		return false;
	}
	return in_array( $ip, abh_landing_ignore_ips(), true );
}

/**
 * Hostnames that mean this site.
 *
 * @return string[]
 */
function abh_landing_own_hosts() {
	$hosts = array(
		preg_replace( '/^www\./', '', strtolower( abh_site_host() ) ),
		preg_replace( '/^www\./', '', strtolower( abh_public_host() ) ),
	);
	return array_values( array_unique( array_filter( $hosts ) ) );
}

/**
 * @param string $url A referrer.
 * @return bool
 */
function abh_landing_is_own_referrer( $url ) {
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	if ( $host === '' ) {
		return false;
	}
	return in_array( $host, abh_landing_own_hosts(), true );
}

/**
 * Reject a beacon that visibly came from another site.
 *
 * A browser always sends Origin on a POST, so a foreign POST is visible. The
 * absence of both Origin and Referer is treated as internal rather than
 * foreign: a real hit dropped in silence is the failure this whole module
 * exists to prevent, and an inflated count is the cheaper mistake.
 *
 * @return bool
 */
function abh_landing_is_same_site() {
	$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? (string) $_SERVER['HTTP_ORIGIN'] : '';
	if ( $origin === '' ) {
		$origin = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : '';
	}
	if ( trim( $origin ) === '' ) {
		return true;
	}
	$host = strtolower( (string) wp_parse_url( $origin, PHP_URL_HOST ) );
	$host = preg_replace( '/^www\./', '', $host );
	if ( $host === '' ) {
		return true;
	}
	return in_array( $host, abh_landing_own_hosts(), true );
}

/**
 * Whether this request is a reader opening a movie page.
 *
 * Two questions, asked in that order: is this the live site at all, and is the
 * person behind the request a reader? The environment comes first, so a test
 * run or a staging host can never write anything no matter who is looking.
 *
 * @param bool $preview Whether the page reported itself as a preview.
 * @return bool
 */
function abh_landing_should_count( $preview = false ) {
	if ( abh_is_playwright_run() || ! abh_is_live_public_host() ) {
		return false;
	}
	return abh_landing_is_reader( $preview );
}

/**
 * Whether the dashboard is looking at the site rather than a reader using it.
 *
 * Administrators browsing the site, opening a movie from wp-admin, or watching
 * one in a preview are not landings. The same test the analytics snippet uses
 * answers it, so both counters agree on who a visitor is; signed-in library
 * members cannot reach wp-admin and are the audience, so they still count.
 *
 * @return bool
 */
function abh_landing_is_admin_view() {
	if ( function_exists( 'abh_analytics_is_staff' ) ) {
		return abh_analytics_is_staff();
	}
	return is_user_logged_in() && current_user_can( 'manage_options' );
}

/**
 * Whether the person behind the request is a reader.
 *
 * Out: the dashboard (see above), bots, prefetches, and addresses listed under
 * Settings → Analytics. The preview flag is the one thing the browser has to
 * report, because the beacon's own request carries no trace of the URL that
 * rendered the page it came from; it is only ever asked for on a preview or a
 * Customizer copy of the movie page, and lying about it can only subtract from
 * your own count.
 *
 * @param bool $preview Whether the page reported itself as a preview.
 * @return bool
 */
function abh_landing_is_reader( $preview = false ) {
	if ( $preview ) {
		return false;
	}
	if ( abh_landing_is_admin_view() ) {
		return false;
	}
	if ( abh_landing_is_bot() || abh_landing_is_prefetch() ) {
		return false;
	}
	if ( abh_landing_is_ignored_ip() ) {
		return false;
	}
	return abh_landing_is_same_site();
}

/**
 * One idempotent increment, so two hits in the same second cannot race.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $day      Y-m-d.
 * @param string $channel  Channel label.
 * @param string $campaign Placement label.
 * @return bool
 */
function abh_landing_record( $movie_id, $day, $channel, $campaign ) {
	global $wpdb;
	$movie_id = (int) $movie_id;
	if ( $movie_id < 1 ) {
		return false;
	}
	$day = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $day ) ? (string) $day : abh_landing_day();
	$sql = $wpdb->prepare(
		'INSERT INTO ' . abh_landings_table() . ' (movie_id, day, channel, campaign, hits)
		 VALUES (%d, %s, %s, %s, 1)
		 ON DUPLICATE KEY UPDATE hits = hits + 1',
		$movie_id,
		$day,
		substr( (string) $channel, 0, 32 ),
		substr( (string) $campaign, 0, 64 )
	);
	return false !== $wpdb->query( $sql );
}

/**
 * A visitor id from the browser, reduced to something worth storing.
 *
 * The id is made by the page: sixteen random bytes as hex, kept in
 * localStorage and sent with the beacon. It holds nothing about the person —
 * no address, no user agent, no account — and anything that is not that shape
 * is dropped rather than kept as a near-unique of one. A hit with no id still
 * counts; it just cannot be counted as one of the people.
 *
 * @param string $raw Value the beacon sent.
 * @return string 32 hex characters, or ''.
 */
function abh_landing_visitor_id( $raw ) {
	$id = strtolower( (string) preg_replace( '/[^a-f0-9]/i', '', (string) $raw ) );
	return strlen( $id ) === 32 ? $id : '';
}

/**
 * Remember that one visitor opened one movie page on one day.
 *
 * Idempotent by primary key, so the same browser on the same movie on the same
 * day is one unique however many times the beacon fires.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $day      Y-m-d.
 * @param string $visitor  Visitor id, already reduced.
 * @return bool
 */
function abh_landing_record_visitor( $movie_id, $day, $visitor ) {
	global $wpdb;
	$movie_id = (int) $movie_id;
	$visitor  = abh_landing_visitor_id( $visitor );
	if ( $movie_id < 1 || $visitor === '' ) {
		return false;
	}
	$day = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $day ) ? (string) $day : abh_landing_day();
	$sql = $wpdb->prepare(
		'INSERT IGNORE INTO ' . abh_landings_visitors_table() . ' (movie_id, day, visitor) VALUES (%d, %s, %s)',
		$movie_id,
		$day,
		$visitor
	);
	return false !== $wpdb->query( $sql );
}

/**
 * Store one accepted landing: the running total, and who landed.
 *
 * Both writes are idempotent, so a repeated beacon inflates neither figure.
 * Kept out of the handler so the decision and the write can be exercised
 * without a web request.
 *
 * @param int    $movie_id Movie post ID.
 * @param string $channel  Channel label.
 * @param string $campaign Placement label.
 * @param string $visitor  Visitor id, '' when the page did not send one.
 * @return bool Whether the count was written.
 */
function abh_landing_accept( $movie_id, $channel, $campaign, $visitor = '' ) {
	$day = abh_landing_day();
	$ok  = abh_landing_record( $movie_id, $day, $channel, $campaign );
	abh_landing_record_visitor( $movie_id, $day, $visitor );
	return $ok;
}

/**
 * Totals for one movie over a window, split by channel.
 *
 * @param int $movie_id Movie post ID.
 * @param int $days     Window length in days, ending today.
 * @return array{total:int,unique:int,channels:array<string,int>,days:int}
 */
function abh_landings_get( $movie_id, $days = ABH_LANDINGS_WINDOW_DAYS ) {
	global $wpdb;
	$movie_id = (int) $movie_id;
	$days     = max( 1, min( 3650, (int) $days ) );
	$empty    = array(
		'total'    => 0,
		'unique'   => 0,
		'channels' => array(),
		'days'     => $days,
	);
	if ( $movie_id < 1 ) {
		return $empty;
	}
	$table = abh_landings_table();
	$since = wp_date( 'Y-m-d', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
	$total = (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT COALESCE(SUM(hits), 0) FROM {$table} WHERE movie_id = %d AND day >= %s", $movie_id, $since )
	);
	$rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT channel, SUM(hits) AS hits FROM {$table} WHERE movie_id = %d AND day >= %s GROUP BY channel ORDER BY SUM(hits) DESC", $movie_id, $since )
	);
	$channels = array();
	foreach ( (array) $rows as $row ) {
		$channels[ (string) $row->channel ] = (int) $row->hits;
	}
	return array(
		'total'    => $total,
		'unique'   => abh_landing_uniques( $movie_id, $days ),
		'channels' => $channels,
		'days'     => $days,
	);
}

/**
 * @param int $movie_id Movie post ID.
 * @param int $days     Window length in days.
 * @return int
 */
function abh_landings_total( $movie_id, $days = ABH_LANDINGS_WINDOW_DAYS ) {
	$get = abh_landings_get( $movie_id, $days );
	return (int) $get['total'];
}

/**
 * How many different visitors landed, over the same window as the totals.
 *
 * A reader who comes back every day for a fortnight is one unique and fourteen
 * landings, which is the whole reason the two figures are reported side by
 * side.
 *
 * @param int $movie_id Movie post ID.
 * @param int $days     Window length in days, ending today.
 * @return int
 */
function abh_landing_uniques( $movie_id, $days = ABH_LANDINGS_WINDOW_DAYS ) {
	$many = abh_landing_uniques_many( array( (int) $movie_id ), $days );
	$id   = (int) $movie_id;
	return isset( $many[ $id ] ) ? (int) $many[ $id ] : 0;
}

/**
 * The same unique counts for many movies at once.
 *
 * COUNT(DISTINCT visitor) rather than COUNT(*) because the visitor table is
 * keyed by day: one reader over three days is three rows and one person.
 *
 * @param int[] $movie_ids Movie post IDs.
 * @param int   $days      Window length in days, ending today.
 * @return array<int,int> movie_id => uniques
 */
function abh_landing_uniques_many( $movie_ids, $days = ABH_LANDINGS_WINDOW_DAYS ) {
	global $wpdb;
	$days = max( 1, min( 3650, (int) $days ) );
	$ids  = array();
	foreach ( (array) $movie_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	if ( ! $ids ) {
		return array();
	}
	$table = abh_landings_visitors_table();
	$since = wp_date( 'Y-m-d', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
	$in    = implode( ',', $ids );
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT movie_id, COUNT(DISTINCT visitor) AS n FROM {$table} WHERE day >= %s AND movie_id IN ({$in}) GROUP BY movie_id",
			$since
		)
	);
	$out = array();
	foreach ( (array) $rows as $row ) {
		$out[ (int) $row->movie_id ] = (int) $row->n;
	}
	return $out;
}

/**
 * The same totals for many movies at once, split by channel.
 *
 * The Movies list prints a Landings cell per row, and asking abh_landings_get()
 * once per row would be three queries per movie on the page. Two grouped reads
 * answer the whole screen. Channels keep descending order inside each movie.
 *
 * @param int[] $movie_ids Movie post IDs.
 * @param int   $days      Window length in days, ending today.
 * @return array<int,array{total:int,unique:int,channels:array<string,int>,days:int}>
 */
function abh_landings_get_many( $movie_ids, $days = ABH_LANDINGS_WINDOW_DAYS ) {
	global $wpdb;
	$days = max( 1, min( 3650, (int) $days ) );
	$ids  = array();
	foreach ( (array) $movie_ids as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$ids[ $id ] = $id;
		}
	}
	if ( ! $ids ) {
		return array();
	}
	$table  = abh_landings_table();
	$since  = wp_date( 'Y-m-d', time() - ( ( $days - 1 ) * DAY_IN_SECONDS ) );
	$in     = implode( ',', $ids );
	$rows   = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT movie_id, channel, SUM(hits) AS hits FROM {$table} WHERE day >= %s AND movie_id IN ({$in}) GROUP BY movie_id, channel ORDER BY SUM(hits) DESC",
			$since
		)
	);
	$unique = abh_landing_uniques_many( $ids, $days );
	$out    = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = array(
			'total'    => 0,
			'unique'   => isset( $unique[ $id ] ) ? (int) $unique[ $id ] : 0,
			'channels' => array(),
			'days'     => $days,
		);
	}
	foreach ( (array) $rows as $row ) {
		$id   = (int) $row->movie_id;
		$hits = (int) $row->hits;
		if ( ! isset( $out[ $id ] ) ) {
			$out[ $id ] = array(
				'total'    => 0,
				'unique'   => isset( $unique[ $id ] ) ? (int) $unique[ $id ] : 0,
				'channels' => array(),
				'days'     => $days,
			);
		}
		$out[ $id ]['total'] += $hits;
		$out[ $id ]['channels'][ (string) $row->channel ] = $hits;
	}
	return $out;
}

/**
 * Record one landing.
 *
 * Public and idempotent, so it needs no nonce — see the file header. The
 * dashboard never reaches the write: abh_landing_should_count() decides, and
 * the preview flag the page reports is part of that decision.
 */
function abh_ajax_landing() {
	$movie_id = isset( $_POST['movie'] ) ? (int) $_POST['movie'] : 0;
	if ( $movie_id < 1 || get_post_type( $movie_id ) !== 'movie' || get_post_status( $movie_id ) !== 'publish' ) {
		wp_send_json_error( array( 'message' => 'Unknown movie.' ), 400 );
	}
	$source   = isset( $_POST['src'] ) ? sanitize_text_field( wp_unslash( $_POST['src'] ) ) : '';
	$ref      = isset( $_POST['ref'] ) ? esc_url_raw( wp_unslash( $_POST['ref'] ) ) : '';
	$content  = isset( $_POST['cmp'] ) ? sanitize_text_field( wp_unslash( $_POST['cmp'] ) ) : '';
	$campaign = isset( $_POST['cpn'] ) ? sanitize_text_field( wp_unslash( $_POST['cpn'] ) ) : '';
	$visitor  = isset( $_POST['vid'] ) ? abh_landing_visitor_id( sanitize_text_field( wp_unslash( $_POST['vid'] ) ) ) : '';
	$preview  = isset( $_POST['prev'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['prev'] ) );

	if ( ! abh_landing_should_count( $preview ) ) {
		// Answered as success so the beacon does not retry. Nothing is written.
		wp_send_json_success( array( 'counted' => false ) );
	}
	$channel = abh_landing_resolve_channel( $source, $ref );
	$ok      = abh_landing_accept( $movie_id, $channel, abh_landing_placement( $content, $campaign ), $visitor );
	wp_send_json_success(
		array(
			'counted' => (bool) $ok,
			'channel' => $channel,
		)
	);
}

add_action( 'wp_ajax_abh_landing', 'abh_ajax_landing' );
add_action( 'wp_ajax_nopriv_abh_landing', 'abh_ajax_landing' );

/**
 * The beacon.
 *
 * Sent once per movie per session. Bots and prefetches are not filtered here:
 * the server decides, because the client cannot be trusted to, and because a
 * client-side rule would hide the fact that a rule was even applied.
 *
 * Two things only the page can know go with it. The visitor id is made here and
 * kept in localStorage, so tomorrow's visit is recognised as the same person
 * for the unique count without the site ever storing an address or an agent.
 * The preview flag is the URL saying that this copy of the movie page is a
 * preview or the Customizer, which the beacon's own request cannot show — the
 * server still decides what to do with it.
 *
 * @return string
 */
function abh_landing_beacon_script() {
	return <<<JS
(function () {
  var cfg = window.abhLanding;
  if (!cfg || !cfg.ajax || !cfg.movie) return;
  var key = "abh_landing_" + cfg.movie;
  try {
    if (window.sessionStorage && sessionStorage.getItem(key)) return;
    sessionStorage.setItem(key, "1");
  } catch (e) {}
  function visitorId() {
    try {
      var have = localStorage.getItem("abh_visitor");
      if (have && /^[a-f0-9]{32}$/.test(have)) return have;
      var bytes = new Uint8Array(16);
      if (window.crypto && window.crypto.getRandomValues) {
        window.crypto.getRandomValues(bytes);
      } else {
        for (var i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
      }
      var id = "";
      for (var j = 0; j < 16; j++) id += ("0" + bytes[j].toString(16)).slice(-2);
      localStorage.setItem("abh_visitor", id);
      return id;
    } catch (e) {
      return "";
    }
  }
  function previewView() {
    var q = window.location.search;
    var keys = ["preview=true", "preview_id=", "preview_nonce=", "customize_changeset_uuid=", "customize_messenger_channel=", "wp_customize="];
    for (var i = 0; i < keys.length; i++) {
      if (q.indexOf(keys[i]) !== -1) return "1";
    }
    return "";
  }
  var qs = new URLSearchParams(window.location.search);
  var body = new URLSearchParams();
  body.set("action", "abh_landing");
  body.set("movie", String(cfg.movie));
  body.set("src", qs.get("utm_source") || "");
  body.set("cmp", qs.get("utm_content") || "");
  body.set("cpn", qs.get("utm_campaign") || "");
  body.set("ref", document.referrer || "");
  body.set("vid", visitorId());
  body.set("prev", previewView());
  var payload = body.toString();
  if (navigator.sendBeacon) {
    // URLSearchParams rather than a Blob wrapping the same string: identical
    // Content-Type, one less object, and the body stays readable in devtools
    // and in a test, where a Blob body reads as null.
    navigator.sendBeacon(cfg.ajax, body);
    return;
  }
  if (window.fetch) {
    fetch(cfg.ajax, {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: payload
    });
  }
})();
JS;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! is_singular( 'movie' ) ) {
			return;
		}
		$movie_id = (int) get_queried_object_id();
		if ( $movie_id < 1 ) {
			return;
		}
		wp_register_script( 'abh-landing', false, array(), null, true );
		wp_enqueue_script( 'abh-landing' );
		wp_localize_script(
			'abh-landing',
			'abhLanding',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'movie' => $movie_id,
			)
		);
		wp_add_inline_script( 'abh-landing', abh_landing_beacon_script() );
	},
	30
);
