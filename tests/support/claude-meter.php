<?php
/**
 * Check the Claude usage meter and the plot-facts helpers without a WordPress
 * install and without spending a token.
 *
 * Unlike its neighbours in tests/support/, this one does not run under
 * `wp eval-file`. It stubs the handful of WordPress functions the plumbing
 * touches, then includes wp-content/mu-plugins/abh/claude-draft.php straight
 * from this working copy. That is deliberate: the meter is arithmetic over a
 * usage block, and the plot-facts helpers are string work, so both can be
 * pinned down before either reaches a site. It also means edits are checked
 * here rather than on whatever copy happens to be deployed.
 *
 * Run from the repo root (PHP 7.4 is the version the site runs on):
 *
 *   docker run --rm -v "$PWD":/app php:7.4-cli \
 *     php /app/tests/support/claude-meter.php
 *
 * Or against a copy somewhere else:
 *
 *   ABH_PLUGIN_FILE=/path/to/claude-draft.php php tests/support/claude-meter.php
 *
 * Exits non-zero when an assertion fails, so it can gate a script.
 */

define( 'ABSPATH', '/tmp/fake-wp/' );

$GLOBALS['opts']  = array();
$GLOBALS['meta']  = array();
$GLOBALS['posts'] = array();

function add_action( ...$a ) {}
$GLOBALS['filters'] = array();
function add_filter( $tag, $cb, $priority = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; return true; }
function do_action( ...$a ) {}
function apply_filters( $tag, $value, ...$rest ) {
	if ( empty( $GLOBALS['filters'][ $tag ] ) ) {
		return $value;
	}
	foreach ( $GLOBALS['filters'][ $tag ] as $cb ) {
		$value = $cb( $value, ...$rest );
	}
	return $value;
}
function get_option( $k, $d = '' ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function get_post_meta( $id, $k, $s = false ) { return isset( $GLOBALS['meta'][ $id ][ $k ] ) ? $GLOBALS['meta'][ $id ][ $k ] : ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = $v; return true; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }

class WP_Error {
	private $code;
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}

function wp_strip_all_tags( $t ) { return trim( strip_tags( (string) $t ) ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return esc_html( $t ); }
function esc_url( $t ) { return $t; }
function esc_url_raw( $t ) { return $t; }
function esc_textarea( $t ) { return esc_html( $t ); }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, (int) $d ); }
function wp_date( $f, $ts = null ) { return date( $f, null === $ts ? time() : $ts ); }
function date_i18n( $f, $ts = null ) { return wp_date( $f, $ts ); }
function sanitize_text_field( $t ) { return trim( (string) $t ); }
function sanitize_textarea_field( $t ) { return trim( (string) $t ); }
// Lowercased before the strip, the way WordPress does it: 'Blu-ray' is
// 'blu-ray', not 'lu-ray'.
function sanitize_key( $t ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $t ) ); }
// Only the shape the set key needs: an id WordPress can store in a meta value.
function sanitize_title( $t ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $t ) ), '-' ); }
function wp_unslash( $t ) { return $t; }
function wp_json_encode( $t ) { return json_encode( $t ); }
function admin_url( $p = '' ) { return 'http://example.test/wp-admin/' . $p; }
function __( $t, $d = null ) { return $t; }
function checked( $a, $b = true, $e = true ) { return $a == $b ? ' checked="checked"' : ''; }
function disabled( $a, $b = true, $e = true ) { return $a == $b ? ' disabled="disabled"' : ''; }
function selected( $a, $b = true, $e = true ) { return $a == $b ? ' selected="selected"' : ''; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_timezone_string() { return 'UTC'; }
function get_the_title( $id ) { return ''; }
function get_post( $id ) { return isset( $GLOBALS['posts'][ $id ] ) ? $GLOBALS['posts'][ $id ] : null; }
$GLOBALS['json'] = null;
function wp_send_json_error( $data = null, $status = 200 ) { $GLOBALS['json'] = array( 'success' => false, 'data' => $data, 'status' => $status ); }
function wp_send_json_success( $data = null ) { $GLOBALS['json'] = array( 'success' => true, 'data' => $data ); }
function check_ajax_referer( ...$a ) {}
function add_options_page( ...$a ) {}
function abh_user_can_compose_writeup() { return true; }

/**
 * Just enough $wpdb for the drafting path, which reads style examples and
 * nothing else. An empty get_col() means "no published writeups to model".
 */
$GLOBALS['wpdb'] = new class {
	public $posts    = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public function prepare( $q, ...$a ) { return $q; }
	public function esc_like( $t ) { return addcslashes( (string) $t, '_%\\' ); }
	public function get_col( $q ) { return array(); }
};

/**
 * Canned provider traffic. $GLOBALS['http'] holds queued responses; every
 * request body the plugin sends is kept in $GLOBALS['http_sent'] so a test can
 * assert on the model, tools, and messages that actually went out, and the URL
 * and the arguments are kept in $GLOBALS['http_calls'] so a test can tell
 * Anthropic's host from DeepSeek's. A queued $GLOBALS['http_code'], used once,
 * fails the next reply, for the paths that read the provider's own words back.
 */
$GLOBALS['http']       = array();
$GLOBALS['http_sent']  = array();
$GLOBALS['http_calls'] = array();
$GLOBALS['http_code']  = null;
function wp_remote_post( $url, $args ) {
	$GLOBALS['http_calls'][] = array( 'url' => $url, 'args' => $args );
	$GLOBALS['http_sent'][]  = json_decode( $args['body'], true );
	$next                    = array_shift( $GLOBALS['http'] );
	if ( null === $next ) {
		$next = array( 'error' => array( 'message' => 'nothing queued' ) );
	}
	$code                 = null === $GLOBALS['http_code'] ? 200 : (int) $GLOBALS['http_code'];
	$GLOBALS['http_code'] = null;
	return array(
		'code' => $code,
		'body' => json_encode( $next ),
	);
}
function wp_remote_retrieve_response_code( $r ) { return isset( $r['code'] ) ? $r['code'] : 0; }
function wp_remote_retrieve_body( $r ) { return isset( $r['body'] ) ? $r['body'] : ''; }

/**
 * The barcode lookup walks the same queued answers, so the path that asks a
 * database what a code is runs here too rather than only on a site:
 * wp_remote_get() mirrors wp_remote_post(), transients are a plain array, and
 * add_query_arg() builds the query the plugin puts in its URL.
 */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_calls'][] = array( 'url' => $url, 'args' => $args );
	$next                    = array_shift( $GLOBALS['http'] );
	if ( null === $next ) {
		$next = array( 'error' => array( 'message' => 'nothing queued' ) );
	}
	$code                 = null === $GLOBALS['http_code'] ? 200 : (int) $GLOBALS['http_code'];
	$GLOBALS['http_code'] = null;
	return array(
		'code' => $code,
		'body' => json_encode( $next ),
	);
}
function add_query_arg( $key, $value = null, $url = null ) {
	if ( is_array( $key ) ) {
		$url   = is_string( $value ) ? $value : '';
		$query = $key;
	} else {
		$query = array( $key => $value );
	}
	$sep   = false === strpos( (string) $url, '?' ) ? '?' : '&';
	$parts = array();
	foreach ( $query as $k => $v ) {
		$parts[] = rawurlencode( $k ) . '=' . rawurlencode( $v );
	}
	return (string) $url . $sep . implode( '&', $parts );
}
$GLOBALS['transients'] = array();
function get_transient( $k ) { return isset( $GLOBALS['transients'][ $k ] ) ? $GLOBALS['transients'][ $k ] : false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }

$plugin = getenv( 'ABH_PLUGIN_FILE' );
if ( ! $plugin ) {
	$plugin = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh/claude-draft.php';
}
if ( ! is_readable( $plugin ) ) {
	fwrite( STDERR, "Cannot read {$plugin}\n" );
	exit( 2 );
}
require $plugin;
// The disc rows these helpers write live in discs.php, which pulls in the
// geography vocabulary beside it. Both are array work plus the stubs above, so
// the conflict rules the import path runs through are checked on the same run.
$discs = getenv( 'ABH_DISCS_FILE' );
if ( ! $discs ) {
	$discs = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh/discs.php';
}
if ( ! is_readable( $discs ) ) {
	fwrite( STDERR, "Cannot read {$discs}\n" );
	exit( 2 );
}
require_once $discs;

// The barcode leg asks UPCitemdb, which reads the category through the UPCMDB
// vocabulary beside it, and the merge that decides whose reading a checked row
// keeps lives in physical-catalogs.php. All of it is array work over the stubs
// above, so the wrapper itself runs here rather than only in the live harness —
// which is where the direction of that merge was once wrong.
foreach ( array( 'upcmdb.php', 'upcitemdb.php', 'physical-catalogs.php' ) as $name ) {
	$path = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh/' . $name;
	if ( ! is_readable( $path ) ) {
		fwrite( STDERR, "Cannot read {$path}\n" );
		exit( 2 );
	}
	require_once $path;
}

$pass = 0;
$fail = 0;
function is_same( $label, $expected, $actual ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		$pass++;
		echo "  ok   {$label}\n";
		return;
	}
	$fail++;
	echo "  FAIL {$label}\n";
	echo '       expected: ' . var_export( $expected, true ) . "\n";
	echo '       actual:   ' . var_export( $actual, true ) . "\n";
}
function is_true( $label, $actual ) { is_same( $label, true, (bool) $actual ); }

echo "\n== meter: one draft call ==\n";
abh_claude_usage_record( array( 'input_tokens' => 3000, 'output_tokens' => 300 ), 'claude-sonnet-5', 'draft' );
$store = abh_claude_usage_store();
is_same( 'calls', 1, (int) $store['total']['calls'] );
is_same( 'input tokens', 3000, (int) $store['total']['input'] );
is_same( 'output tokens', 300, (int) $store['total']['output'] );
is_same( 'draft surface calls', 1, (int) $store['surfaces']['draft']['calls'] );
is_same( 'sonnet model calls', 1, (int) $store['models']['claude-sonnet-5']['calls'] );
is_same( 'recent rows', 1, count( $store['recent'] ) );
// 3000 * 3.00 + 300 * 15.00, per million tokens.
is_same( 'cost', 0.0135, round( (float) $store['total']['cost'], 6 ) );

echo "\n== meter: a web-search call bills per search ==\n";
abh_claude_usage_record(
	array( 'input_tokens' => 100, 'output_tokens' => 50, 'server_tool_use' => array( 'web_search_requests' => 2 ) ),
	'claude-haiku-4-5',
	'physical search',
	2
);
$store = abh_claude_usage_store();
is_same( 'calls', 2, (int) $store['total']['calls'] );
is_same( 'searches', 2, (int) $store['total']['searches'] );
// 100 * 1.00 + 50 * 5.00 per million, plus two searches at a cent.
is_same( 'haiku cost', 0.02035, round( (float) $store['models']['claude-haiku-4-5']['cost'], 6 ) );
is_same( 'total cost', round( 0.0135 + 0.02035, 6 ), round( (float) $store['total']['cost'], 6 ) );
is_same( 'newest first', 'physical search', $store['recent'][0]['surface'] );
is_same( 'cost kept apart per surface', round( 0.02035, 6 ), round( (float) $store['surfaces']['physical search']['cost'], 6 ) );

echo "\n== meter: a cache hit is counted apart ==\n";
abh_claude_usage_record(
	array( 'input_tokens' => 10, 'output_tokens' => 5, 'cache_read_input_tokens' => 2000, 'cache_creation_input_tokens' => 1900 ),
	'claude-sonnet-5',
	'draft'
);
$store = abh_claude_usage_store();
is_same( 'cache read', 2000, (int) $store['total']['cache_read'] );
is_same( 'cache write', 1900, (int) $store['total']['cache_write'] );
is_same( 'draft calls', 2, (int) $store['surfaces']['draft']['calls'] );
// 10 * 3.00 + 5 * 15.00 fresh, then 2000 * 0.30 read from cache and
// 1900 * 3.75 written to it, all per million tokens. The cached read is the
// cheap one, which is the whole reason to measure it apart.
is_same( 'the cache call is charged at its own rates', 0.00783, round( (float) $store['recent'][0]['cost'], 6 ) );
is_same(
	'the three calls add up',
	round( 0.0135 + 0.02035 + 0.00783, 6 ),
	round( (float) $store['total']['cost'], 6 )
);

echo "\n== meter: empty usage is ignored ==\n";
$before = abh_claude_usage_store();
abh_claude_usage_record( array(), 'claude-sonnet-5', 'draft' );
abh_claude_usage_record( array( 'input_tokens' => 0, 'output_tokens' => 0 ), 'claude-sonnet-5', 'draft' );
is_same( 'calls unchanged', (int) $before['total']['calls'], (int) abh_claude_usage_store()['total']['calls'] );

echo "\n== meter: unlabelled calls land under other ==\n";
abh_claude_usage_record( array( 'input_tokens' => 1, 'output_tokens' => 1 ), 'claude-sonnet-5', '' );
is_same( 'other surface', 1, (int) abh_claude_usage_store()['surfaces']['other']['calls'] );

echo "\n== meter: recent list is capped ==\n";
for ( $i = 0; $i < 80; $i++ ) {
	abh_claude_usage_record( array( 'input_tokens' => 1, 'output_tokens' => 1 ), 'claude-haiku-4-5', 'draft' );
}
is_same( 'capped at 50', 50, count( abh_claude_usage_store()['recent'] ) );

echo "\n== meter: display ==\n";
$html = abh_claude_usage_markup();
is_true( 'markup names the surface column', false !== strpos( $html, 'Surface' ) );
is_true( 'markup breaks down by model', false !== strpos( $html, 'By model' ) );
is_true( 'markup lists recent calls', false !== strpos( $html, 'Recent calls' ) );
is_true( 'markup has a cost figure', 1 === preg_match( '/\$[0-9]/', $html ) );
is_true( 'markup tables balanced', substr_count( $html, '<table' ) === substr_count( $html, '</table>' ) );
is_true( 'markup rows balanced', substr_count( $html, '<tr>' ) === substr_count( $html, '</tr>' ) );
is_same( 'money below a dime keeps four places', '$0.0204', abh_claude_usage_money( 0.02035 ) );
is_same( 'money above a dime keeps two', '$1.23', abh_claude_usage_money( 1.234 ) );
is_same( 'money at zero', '$0.00', abh_claude_usage_money( 0 ) );

echo "\n== meter: reset ==\n";
abh_claude_usage_reset();
$store = abh_claude_usage_store();
is_same( 'calls back to zero', 0, (int) $store['total']['calls'] );
is_same( 'recent emptied', 0, count( $store['recent'] ) );
is_true( 'empty meter explains itself', false !== strpos( abh_claude_usage_markup(), 'Nothing counted yet' ) );

echo "\n== meter: a damaged store is repaired, not fatal ==\n";
$GLOBALS['opts']['abh_claude_usage'] = 'not an array';
is_same( 'garbage reads as zero calls', 0, (int) abh_claude_usage_store()['total']['calls'] );
$GLOBALS['opts']['abh_claude_usage'] = array( 'total' => array( 'calls' => 3 ) );
is_same( 'a partial row keeps what it has', 3, (int) abh_claude_usage_store()['total']['calls'] );
is_same( 'a partial row fills its gaps', 0, (int) abh_claude_usage_store()['total']['input'] );
abh_claude_usage_record( array( 'input_tokens' => 5, 'output_tokens' => 5 ), 'claude-sonnet-5', 'draft' );
is_same( 'recording onto a partial row adds up', 3 + 1, (int) abh_claude_usage_store()['total']['calls'] );

echo "\n== plot facts: clamping ==\n";
is_same( 'a heading of its own is dropped', 'a woman runs a hotel', abh_claude_clamp_plot_facts( 'Plot facts: a woman runs a hotel' ) );
is_same( 'an em dash becomes a comma', 'a, b', abh_claude_clamp_plot_facts( 'a—b' ) );
is_same( 'newlines collapse to one line', 'a b', abh_claude_clamp_plot_facts( "a\n\n  b" ) );
is_same( 'markup is dropped', 'a b', abh_claude_clamp_plot_facts( '<p>a <b>b</b></p>' ) );
is_same( 'a blank reply stays blank', '', abh_claude_clamp_plot_facts( '   ' ) );
$long = str_repeat( 'word ', 400 );
$cut  = abh_claude_clamp_plot_facts( $long );
is_true( 'a runaway reply is capped', strlen( $cut ) <= 800 );
is_same( 'the cap lands on a word', 'word', substr( $cut, -4 ) );

echo "\n== plot facts: the prompt ==\n";
$m = abh_claude_plot_messages( 'Le Samourai', '1967', 'A hitman lives alone.' );
is_true( 'the system says what the job is', false !== stripos( $m['system'], 'plot facts' ) );
is_true( 'the system names who the film concerns', false !== stripos( $m['system'], 'who the film concerns' ) );
is_true( 'and does not tell the facts to follow a character', false === stripos( $m['system'], 'who the film follows' ) );
is_true( 'the system forbids the ending', false !== stripos( $m['system'], 'ending' ) );
is_true( 'the system forbids reused phrasing', false !== stripos( $m['system'], 'never reuse' ) );
is_true( 'the user turn carries the title', false !== strpos( $m['user'], 'Le Samourai' ) );
is_true( 'the user turn carries the year', false !== strpos( $m['user'], '1967' ) );
is_true( 'the user turn carries the source', false !== strpos( $m['user'], 'A hitman lives alone.' ) );
$m2 = abh_claude_plot_messages( 'No Year', '', 'Text.' );
is_same( 'a missing year leaves no line', false, false !== strpos( $m2['user'], 'Year:' ) );
is_true( 'the facts are kept to the synopsis scope', false !== stripos( $m['system'], 'one or two clauses' ) );
is_true( 'the system forbids padding the box', false !== stripos( $m['system'], 'never pad' ) );
is_true( 'the system refuses an unearned comparative', false !== stripos( $m['system'], 'much younger' ) );

echo "\n== plot facts: the request refuses empty input first ==\n";
$GLOBALS['opts'] = array();
is_same( 'no source and no key names the source', 'abh_claude_plot_source', abh_claude_request_plot_facts( 'T', '2000', '  ' )->get_error_code() );
is_same( 'a source and no key names the key', 'abh_claude_key', abh_claude_request_plot_facts( 'T', '2000', 'A synopsis.' )->get_error_code() );

echo "\n== plot facts: the wiring into film facts ==\n";
$GLOBALS['meta'][77] = array(
	'cf_movie_name'   => 'Le Samourai',
	'cf_release_year' => '1967',
	'cf_overview'     => 'TMDB prose that must not reach the prompt.',
	'cf_plot'         => 'A hitman lives alone; a job goes wrong.',
);
$facts     = abh_claude_facts_from_movie( 77 );
is_same( 'the plot field is read', 'A hitman lives alone; a job goes wrong.', $facts['plot'] );
$formatted = abh_claude_format_facts( $facts );
is_true( 'the plot beats reach the prompt', false !== strpos( $formatted, 'Plot facts: A hitman lives alone' ) );
is_same( 'the synopsis still does not', false, false !== strpos( $formatted, 'TMDB prose' ) );
is_same( 'no plot, no line', false, false !== strpos( abh_claude_format_facts( array( 'title' => 'X' ) ), 'Plot facts' ) );
unset( $GLOBALS['meta'][77]['cf_plot'] );
is_same( 'a missing plot field reads empty', '', abh_claude_facts_from_movie( 77 )['plot'] );

echo "\n== production credits reach the prompt, the money does not ==\n";
$GLOBALS['meta'][77] = array(
	'cf_movie_name'           => 'Le Samourai',
	'cf_release_year'         => '1967',
	'cf_release_date'         => '1967-10-25',
	'cf_theatrical_release'   => '1967-10-25',
	'cf_digital_release'      => '2017-11-14',
	'cf_physical_release'     => '2017-11-14',
	'cf_production_companies' => 'Cine Del Duca',
	'cf_origin_country'       => 'France',
	'cf_spoken_languages'     => 'French',
	'cf_producers'            => 'Georges Casati',
	'cf_cinematography'       => 'Henri Decae',
	'cf_music'                => 'Francois de Roubaix',
	'cf_collection_name'      => 'Le Samourai Collection',
	'cf_budget'               => '4500000',
	'cf_revenue'              => '9000000',
);
$credit = abh_claude_format_facts( abh_claude_facts_from_movie( 77 ) );
is_true( 'the studios reach the prompt', false !== strpos( $credit, 'Studios: Cine Del Duca' ) );
is_true( 'and the producer', false !== strpos( $credit, 'Produced by: Georges Casati' ) );
is_true( 'and the cinematographer', false !== strpos( $credit, 'Cinematography: Henri Decae' ) );
is_true( 'and the composer', false !== strpos( $credit, 'Music: Francois de Roubaix' ) );
is_true( 'and the franchise it belongs to', false !== strpos( $credit, 'Belongs to: Le Samourai Collection' ) );
is_true( 'and the origin', false !== strpos( $credit, 'Origin: France' ) );
is_true( 'and the language', false !== strpos( $credit, 'Language: French' ) );
is_true( 'and the theatrical date', false !== strpos( $credit, 'US Theatrical: 1967-10-25' ) );
is_true( 'and the disc date', false !== strpos( $credit, 'US Disc: 2017-11-14' ) );
is_same( 'the budget stays out of the prompt', false, false !== strpos( $credit, '4500000' ) );
is_same( 'the box office stays out of the prompt', false, false !== strpos( $credit, '9000000' ) );

echo "\n== plot facts: the gate ==\n";
$GLOBALS['opts'] = array();
is_same( 'off by default', false, abh_claude_plot_facts_enabled() );
$GLOBALS['opts']['abh_claude_plot_facts'] = '1';
is_true( 'on when switched on', abh_claude_plot_facts_enabled() );
is_same( 'not ready without a key', false, abh_claude_plot_ready() );
$GLOBALS['opts']['abh_anthropic_api_key'] = 'sk-ant-test';
is_true( 'ready with the gate and a key', abh_claude_plot_ready() );
$GLOBALS['opts']['abh_claude_plot_facts'] = '0';
is_same( 'not ready with the gate off', false, abh_claude_plot_ready() );

echo "\n== plot facts: the model ==\n";
is_same( 'Haiku by default', 'claude-haiku-4-5', abh_claude_plot_model() );
is_true( 'the model is one this site offers', in_array( abh_claude_plot_model(), array_keys( abh_claude_model_choices() ), true ) );

echo "\n== a real round-trip records itself ==\n";
function abh_canned( $text, $usage, $stop = 'end_turn' ) {
	return array(
		'stop_reason' => $stop,
		'content'     => array( array( 'type' => 'text', 'text' => $text ) ),
		'usage'       => $usage,
	);
}

$GLOBALS['opts'] = array( 'abh_anthropic_api_key' => 'sk-ant-test' );
abh_claude_usage_reset();
$GLOBALS['http']      = array( abh_canned( 'A draft.', array( 'input_tokens' => 4000, 'output_tokens' => 280 ) ) );
$GLOBALS['http_sent'] = array();
$reply                = abh_claude_message( 'system', 'user', 2000, false, '', 'draft' );
is_same( 'the reply comes back', 'A draft.', $reply );
is_same( 'one request went out', 1, count( $GLOBALS['http_sent'] ) );
is_same( 'the saved model is used', 'claude-sonnet-5', $GLOBALS['http_sent'][0]['model'] );
is_same( 'no tools on a plain call', false, isset( $GLOBALS['http_sent'][0]['tools'] ) );
is_true( 'thinking is on for Sonnet', isset( $GLOBALS['http_sent'][0]['thinking'] ) );
$store = abh_claude_usage_store();
is_same( 'the call was counted', 1, (int) $store['total']['calls'] );
is_same( 'under the surface it was given', 'draft', $store['recent'][0]['surface'] );
is_same( 'with its input tokens', 4000, (int) $store['total']['input'] );
is_same( 'and its output tokens', 280, (int) $store['total']['output'] );

echo "\n== the plot call asks for Haiku, and Haiku gets no thinking block ==\n";
abh_claude_usage_reset();
$GLOBALS['http']      = array( abh_canned( 'facts', array( 'input_tokens' => 530, 'output_tokens' => 120 ) ) );
$GLOBALS['http_sent'] = array();
abh_claude_message( 'system', 'user', 500, false, abh_claude_plot_model(), 'plot facts' );
is_same( 'Haiku is asked for', 'claude-haiku-4-5', $GLOBALS['http_sent'][0]['model'] );
is_same( 'no thinking for Haiku', false, isset( $GLOBALS['http_sent'][0]['thinking'] ) );
is_same( 'max_tokens is honoured', 500, $GLOBALS['http_sent'][0]['max_tokens'] );
is_same( 'the plot surface is counted', 'plot facts', abh_claude_usage_store()['recent'][0]['surface'] );
is_same( 'the plot model is counted', 'claude-haiku-4-5', abh_claude_usage_store()['recent'][0]['model'] );

echo "\n== an unknown model falls back to the saved one ==\n";
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array( abh_canned( 'x', array( 'input_tokens' => 1, 'output_tokens' => 1 ) ) );
abh_claude_message( 'system', 'user', 500, false, 'claude-not-real', 'test' );
is_same( 'the saved model is used instead', 'claude-sonnet-5', $GLOBALS['http_sent'][0]['model'] );

echo "\n== a paused search bills every round-trip ==\n";
abh_claude_usage_reset();
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array(
	abh_canned( '', array( 'input_tokens' => 100, 'output_tokens' => 20, 'server_tool_use' => array( 'web_search_requests' => 2 ) ), 'pause_turn' ),
	abh_canned( 'done', array( 'input_tokens' => 150, 'output_tokens' => 40 ), 'end_turn' ),
);
$reply = abh_claude_message( 'system', 'user', 4096, true, '', 'physical search' );
is_same( 'two requests went out', 2, count( $GLOBALS['http_sent'] ) );
is_same( 'the paused turn is handed back', 'assistant', $GLOBALS['http_sent'][1]['messages'][1]['role'] );
is_same( 'the physical model is asked for', 'claude-haiku-4-5', $GLOBALS['http_sent'][0]['model'] );
is_same( 'web search is declared', 'web_search', $GLOBALS['http_sent'][0]['tools'][0]['name'] );
$store = abh_claude_usage_store();
is_same( 'both round-trips are counted', 2, (int) $store['total']['calls'] );
is_same( 'both sets of tokens are counted', 250, (int) $store['total']['input'] );
is_same( 'and the searches', 2, (int) $store['total']['searches'] );
is_same( 'the reply still comes back', 'done', $reply );

// A thinking model spends the budget on its own reasoning before it writes, so
// a search turn that stops at the cap is unfinished work: one check came back
// with a single bare lead-in, no findings, and read like a report. It is
// handed back with room to double instead. Only a searching turn gets this,
// because half a report reads like a finding where half a draft does not.
echo "\n== a search turn that stops at the cap is finished with more room ==\n";
$GLOBALS['opts']['abh_anthropic_api_key'] = 'sk-ant-test';
abh_claude_usage_reset();
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array(
	abh_canned( "I'll check the draft's claims.", array( 'input_tokens' => 300, 'output_tokens' => 1024, 'server_tool_use' => array( 'web_search_requests' => 3 ) ), 'max_tokens' ),
	abh_canned( '- Shot in Yugoslavia - confirmed - Moviefone.', array( 'input_tokens' => 400, 'output_tokens' => 60 ), 'end_turn' ),
);
$reply                = abh_claude_message( 'system', 'user', 4096, true, '', 'fact check' );
is_same( 'the capped turn is finished rather than reported', '- Shot in Yugoslavia - confirmed - Moviefone.', $reply );
is_same( 'two requests went out', 2, count( $GLOBALS['http_sent'] ) );
is_same( 'the capped turn is handed back', 'assistant', $GLOBALS['http_sent'][1]['messages'][1]['role'] );
is_same( 'with a nudge to write the report after it', 'user', $GLOBALS['http_sent'][1]['messages'][2]['role'] );
is_same( 'and the second call has twice the room', 8192, (int) $GLOBALS['http_sent'][1]['max_tokens'] );

echo "\n== a physical search that stops at the cap is nudged in its own words ==\n";
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array(
	abh_canned( 'The disc was pressed in 2004.', array( 'input_tokens' => 300, 'output_tokens' => 900 ), 'max_tokens' ),
	abh_canned( 'The disc was pressed in 2004, finished.', array( 'input_tokens' => 400, 'output_tokens' => 40 ), 'end_turn' ),
);
$reply                = abh_claude_message( 'system', 'user', 4096, true, '', 'physical search' );
is_same( 'a searching turn that is not the check is finished too', 'The disc was pressed in 2004, finished.', $reply );
is_true( 'in its own words, not the report talk', false !== strpos( (string) $GLOBALS['http_sent'][1]['messages'][2]['content'], 'Finish the answer' ) );

// The findings a cut-off turn wrote are kept for the check; every other surface
// keeps the last turn it got, exactly as it did before any of this.
echo "\n== a physical search still keeps the turn it was last given ==\n";
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array(
	abh_canned( '- The disc was pressed in 2004.', array( 'input_tokens' => 300, 'output_tokens' => 900 ), 'max_tokens' ),
	abh_canned( 'Nothing further to add.', array( 'input_tokens' => 400, 'output_tokens' => 20 ) ),
);
$reply                = abh_claude_message( 'system', 'user', 4096, true, '', 'physical search' );
is_same( 'the last turn is the answer, as it always was', 'Nothing further to add.', $reply );

echo "\n== a call that stays over the cap is refused, not half reported ==\n";
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array(
	abh_canned( "I'll check the draft's claims.", array( 'input_tokens' => 300, 'output_tokens' => 1024 ), 'max_tokens' ),
	abh_canned( 'Still checking.', array( 'input_tokens' => 400, 'output_tokens' => 1100 ), 'max_tokens' ),
	abh_canned( 'Still going.', array( 'input_tokens' => 400, 'output_tokens' => 1100 ), 'max_tokens' ),
	abh_canned( 'Nearly there.', array( 'input_tokens' => 400, 'output_tokens' => 1100 ), 'max_tokens' ),
);
$reply                = abh_claude_message( 'system', 'user', 4096, true, '', 'fact check' );
is_true( 'the door is told the report never fitted', is_object( $reply ) && 'abh_claude_truncated' === $reply->get_error_code() );
is_true( 'and what to do about it', false !== strpos( (string) $reply->get_error_message(), 'Run the check again.' ) );
is_same( 'after four rounds, which is the ceiling', 4, count( $GLOBALS['http_sent'] ) );

echo "\n== a draft that stops at the cap still hands back what it wrote ==\n";
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array( abh_canned( 'A draft that ran out of room', array( 'input_tokens' => 4000, 'output_tokens' => 900 ), 'max_tokens' ) );
$reply                = abh_claude_message( 'system', 'user', 900, false, '', 'draft' );
is_same( 'a plain call keeps its text, only a searching turn is held to the cap', 'A draft that ran out of room', $reply );
is_same( 'and asks once', 1, count( $GLOBALS['http_sent'] ) );

// The disc search has a provider of its own on a key of its own, and it is not
// the fact check's: a site that moved the check to DeepSeek keeps Claude on the
// disc search until it says so, which is what every disc search did before this
// setting existed.
echo "\n== the disc search has its own provider switch ==\n";
$GLOBALS['opts']['abh_anthropic_api_key']      = 'sk-ant-test';
$GLOBALS['opts']['abh_deepseek_api_key']       = 'sk-deepseek-test';
$GLOBALS['opts']['abh_claude_physical_search'] = '1';
unset( $GLOBALS['opts']['abh_physical_provider'] );
is_same( 'claude until an editor says otherwise', 'claude', abh_physical_provider() );
is_same( 'and the copy names it', 'Claude', abh_physical_provider_label() );
is_true( 'on, it is ready on the Anthropic key', abh_claude_physical_ready() );
$GLOBALS['opts']['abh_physical_provider'] = 'gemini';
is_same( 'a provider it does not offer falls back to Claude', 'claude', abh_physical_provider() );
$GLOBALS['opts']['abh_physical_provider'] = 'deepseek';
is_same( 'the switch reads back', 'deepseek', abh_physical_provider() );
is_same( 'the copy follows it', 'DeepSeek', abh_physical_provider_label() );
is_true( 'ready on the DeepSeek key alone', abh_claude_physical_ready() );
is_same( 'and it is the key that will be spent', 'sk-deepseek-test', abh_claude_provider_key( abh_physical_provider() ) );

echo "\n== a disc search on DeepSeek goes to DeepSeek ==\n";
abh_claude_usage_reset();
$GLOBALS['http_calls'] = array();
$GLOBALS['http_sent']  = array();
$editions_json         = '{"editions":[{"format":"blu-ray","label":"Criterion","year":"1998","country":"US","region":"A","upc":""}]}';
$GLOBALS['http']       = array(
	abh_canned(
		$editions_json,
		array( 'input_tokens' => 1200, 'output_tokens' => 140, 'server_tool_use' => array( 'web_search_requests' => 3 ) )
	),
);
$reply = abh_claude_message( 'system', 'user', 4096, true, abh_deepseek_model(), 'physical search', abh_physical_provider() );
is_same( 'one request went out', 1, count( $GLOBALS['http_calls'] ) );
is_same( "to DeepSeek's host, not Anthropic's", 'https://api.deepseek.com/anthropic/v1/messages', $GLOBALS['http_calls'][0]['url'] );
is_same( 'carrying the DeepSeek key', 'sk-deepseek-test', $GLOBALS['http_calls'][0]['args']['headers']['x-api-key'] );
is_same( 'and no Anthropic workspace header', false, isset( $GLOBALS['http_calls'][0]['args']['headers']['anthropic-workspace-id'] ) );
is_same( 'the DeepSeek model the settings saved', abh_deepseek_model(), $GLOBALS['http_sent'][0]['model'] );
is_same( "thinking, in DeepSeek's documented shape", array( 'type' => 'enabled' ), $GLOBALS['http_sent'][0]['thinking'] );
is_same( 'and nothing Anthropic calls effort', false, isset( $GLOBALS['http_sent'][0]['output_config'] ) );
is_same( 'web search is declared', 'web_search', $GLOBALS['http_sent'][0]['tools'][0]['name'] );
is_same( "ten searches, because DeepSeek's bill nothing", 10, (int) $GLOBALS['http_sent'][0]['tools'][0]['max_uses'] );
is_same( 'and two minutes for a turn that searches', 120, (int) $GLOBALS['http_calls'][0]['args']['timeout'] );
is_same( 'the JSON comes back untouched', $editions_json, $reply );
$store = abh_claude_usage_store();
is_same( 'the search is metered on the disc surface', 'physical search', $store['recent'][0]['surface'] );
is_same( 'under the DeepSeek model', abh_deepseek_model(), $store['recent'][0]['model'] );
is_same( 'with its searches counted', 3, (int) $store['total']['searches'] );

echo "\n== the disc search is asked for the box as well as the film ==\n";
$prompt = abh_claude_physical_messages(
	array(
		'title'          => 'King Kong vs. Godzilla',
		'year'           => '1963',
		'original_title' => 'King Kong vs. Godzilla',
	),
	array()
);
is_true( 'the JSON shape carries a set key', false !== strpos( $prompt['system'], '"set":""' ) );
is_true( 'the model is told what a set is', false !== strpos( $prompt['system'], 'multi-film box' ) );
is_true( 'a box holding the film comes back as a row', false !== strpos( $prompt['system'], 'return the box as a row' ) );
is_true( 'the box keeps its own barcode', false !== strpos( $prompt['system'], 'the box\'s own format, label, year, country, and upc' ) );
is_true( 'and a collection name is never invented', false !== strpos( $prompt['system'], 'UPC, or collection name' ) );

echo "\n== the disc search is told what the databases already answered ==\n";
$known_rows = array(
	array(
		'format'     => 'blu-ray',
		'label'      => 'Criterion',
		'year'       => '2019',
		'country'    => 'US',
		'upc'        => '715515236416',
		'discs'      => '8',
		'set'        => 'Godzilla: The Showa Era Films',
		'provider'   => 'upcitemdb',
		'source_url' => 'https://www.upcitemdb.com/upc/715515236416',
	),
	// The same disc, as a second catalog filed it: one line, not two.
	array(
		'format'   => 'blu-ray',
		'label'    => 'Criterion',
		'year'     => '2019',
		'country'  => 'US',
		'upc'      => '715515236416',
		'provider' => 'upcmdb',
	),
	// A barcode that is not digits, and junk in the list: neither is a row.
	array(
		'format' => 'dvd',
		'label'  => 'Classic Media',
		'year'   => '1954',
		'upc'    => 'not a barcode',
	),
	'not a row',
);
$known = abh_claude_physical_messages(
	array( 'title' => 'Godzilla', 'year' => '1954' ),
	array(),
	'',
	$known_rows
);
is_true( 'the rows on file are named', false !== strpos( $known['user'], 'Already on file' ) );
is_same( 'one line per disc, a second catalog agreeing folded into it', 2, substr_count( $known['user'], "\n- " ) );
is_true(
	'with the label, year, barcode, disc count, box, country and catalog',
	false !== strpos( $known['user'], '- Blu-ray · Criterion · 2019 · UPC 715515236416 · discs: 8 · set: Godzilla: The Showa Era Films · US · UPCitemdb' )
);
is_true( 'a barcode that is not digits never reaches the prompt', false === strpos( $known['user'], 'not a barcode' ) );
is_true( 'and its row says the barcode is missing', false !== strpos( $known['user'], 'no barcode' ) );
is_true( 'the formats with no row are named', false !== strpos( $known['user'], 'Formats with nothing on file: 4K UHD.' ) );
is_true(
	'and the prompt still ends on the JSON instruction',
	'Search first. Return JSON only.' === substr( $known['user'], -strlen( 'Search first. Return JSON only.' ) )
);
$alone = abh_claude_physical_messages( array( 'title' => 'Godzilla', 'year' => '1954' ), array() );
is_same( 'a provider asked alone is not briefed on rows it will not be merged with', false, strpos( $alone['user'], 'Already on file' ) );
$ordered = abh_claude_physical_messages(
	array( 'title' => 'Godzilla', 'year' => '1954' ),
	array(),
	'Prefer Criterion.',
	$known_rows
);
is_true(
	'the rows sit after the facts and before the staff prompt',
	strpos( $ordered['user'], 'Title: Godzilla' ) < strpos( $ordered['user'], 'Already on file' )
		&& strpos( $ordered['user'], 'Already on file' ) < strpos( $ordered['user'], 'Staff prompt' )
);

// A caller holding more than a catalog answer: the prompt is capped, the rows
// past the cap still count as on file, and the remainder is counted rather
// than silently dropped.
$many = array();
for ( $i = 1; $i <= 22; $i++ ) {
	$many[] = array( 'format' => 'blu-ray', 'label' => 'Label ' . $i, 'year' => (string) ( 1999 + $i ) );
}
$capped = abh_claude_physical_messages( array( 'title' => 'Godzilla' ), array(), '', $many );
is_same( 'twenty rows at most', 20, substr_count( $capped['user'], '- Blu-ray · ' ) );
is_true( 'the rest are counted', false !== strpos( $capped['user'], '- and 2 more on file' ) );
is_true( 'a format past the cap is still on file', false !== strpos( $capped['user'], 'Formats with nothing on file: 4K UHD, DVD.' ) );


$GLOBALS['opts']['abh_physical_provider'] = 'claude';
$GLOBALS['http_calls'] = array();
$GLOBALS['http_sent']  = array();
$GLOBALS['http']       = array( abh_canned( '{"editions":[]}', array( 'input_tokens' => 900, 'output_tokens' => 60 ) ) );
abh_claude_message( 'system', 'user', 4096, true, abh_claude_physical_model(), 'physical search', abh_physical_provider() );
is_same( 'back to Anthropic', 'https://api.anthropic.com/v1/messages', $GLOBALS['http_calls'][0]['url'] );
is_same( 'on the Anthropic key', 'sk-ant-test', $GLOBALS['http_calls'][0]['args']['headers']['x-api-key'] );
is_same( 'asking Haiku, as Search With Claude always did', 'claude-haiku-4-5', $GLOBALS['http_sent'][0]['model'] );
is_same( 'with no thinking block for Haiku', false, isset( $GLOBALS['http_sent'][0]['thinking'] ) );
is_same( 'six searches, the Anthropic allowance', 6, (int) $GLOBALS['http_sent'][0]['tools'][0]['max_uses'] );
is_same( 'and ninety seconds', 90, (int) $GLOBALS['http_calls'][0]['args']['timeout'] );

echo "\n== a DeepSeek refusal is read in DeepSeek's own words ==\n";
$GLOBALS['opts']['abh_physical_provider'] = 'deepseek';
$GLOBALS['http_sent'] = array();
$GLOBALS['http']      = array( array( 'error' => array( 'message' => 'Insufficient Balance' ) ) );
$GLOBALS['http_code'] = 402;
$reply                = abh_claude_message( 'system', 'user', 4096, true, abh_deepseek_model(), 'physical search', abh_physical_provider() );
is_true( 'the door is told the request failed', is_object( $reply ) && 'abh_claude_http' === $reply->get_error_code() );
is_same( 'and gets the provider sentence itself', 'Insufficient Balance', $reply->get_error_message() );
$GLOBALS['http'] = array( abh_canned( 'ok', array( 'input_tokens' => 1, 'output_tokens' => 1 ) ) );
is_same( 'a failing code is used once, not kept', 'ok', abh_claude_message( 'system', 'user', 100, false, '', 'test' ) );

echo "\n== the disc search names the key it is missing ==\n";
$GLOBALS['opts']['abh_deepseek_api_key'] = '';
$err = abh_claude_physical_from_provider( array(), array() );
is_true( 'the leg refuses on the DeepSeek key', is_object( $err ) && 'abh_claude_key' === $err->get_error_code() );
is_same( 'naming DeepSeek, not Anthropic', 'Add a DeepSeek API key under Settings → Writeup drafts.', $err->get_error_message() );
is_same( 'and with no key the button is not ready', false, abh_claude_physical_ready() );

// The switch is the automatic side only. Off, the key still makes the button
// ready: a search an editor asks for by hand is not the site spending on a
// schedule, so it is not what the switch is there to stop.
$GLOBALS['opts']['abh_deepseek_api_key']       = 'sk-deepseek-test';
$GLOBALS['opts']['abh_claude_physical_search'] = '0';
is_same( 'the switch reads off', false, abh_claude_physical_search_enabled() );
is_same( 'and the button is ready on the key anyway', true, abh_claude_physical_ready() );
$GLOBALS['opts']['abh_claude_physical_search'] = '1';
is_same( 'on, it is ready on the key as well', true, abh_claude_physical_ready() );

echo "\n== drafting still leaves the synopsis out ==\n";
$GLOBALS['opts']['abh_anthropic_api_key'] = 'sk-ant-test';
$GLOBALS['posts'][88] = (object) array( 'post_type' => 'movie', 'ID' => 88 );
$GLOBALS['meta'][88]  = array(
	'cf_movie_name' => 'Le Samourai',
	'cf_overview'   => 'TMDB prose that must not reach the prompt.',
	'cf_tagline'    => 'A tagline that must not reach the prompt.',
);
$collected = abh_claude_collect_facts( array( 'mode' => 'tmdb', 'movie_id' => 88 ) );
$prompt    = abh_claude_format_facts( $collected );
is_true( 'the prompt has the title', false !== strpos( $prompt, 'Le Samourai' ) );
is_same( 'the prompt withholds the synopsis', false, false !== strpos( $prompt, 'TMDB prose' ) );
is_same( 'the prompt withholds the tagline', false, false !== strpos( $prompt, 'tagline that must not' ) );

echo "\n== borrowings: a draft echoing the plot beats is named ==\n";
$overview = 'Jef Costello is a lone hitman who is paid to kill a nightclub owner in Paris.';
$plot     = 'A hitman carries out a contract and lets a witness live during the job.';
$GLOBALS['meta'][77] = array(
	'cf_movie_name'   => 'Le Samourai',
	'cf_release_year' => '1967',
	'cf_overview'     => $overview,
	'cf_tagline'      => 'There is no solitude greater than that of the samurai.',
	'cf_plot'         => $plot,
);

$hits = abh_claude_draft_borrowings( 77, $plot );
is_same( 'a copied pitch calls itself out', 1, count( $hits ) );
is_same( 'and is pinned on the plot facts', 'the plot facts for this film', $hits[0]['source'] );
is_same( 'with the words it shares', 14, $hits[0]['words'] );
is_same( 'and the passage, as the draft wrote it', 'A hitman carries out a contract and lets a witness live during the job', $hits[0]['text'] );

$hits = abh_claude_draft_borrowings( 77, $overview );
is_same( 'the synopsis is a source too', 'the TMDB synopsis', $hits[0]['source'] );
is_same( 'all sixteen of its words', 16, $hits[0]['words'] );

echo "\n== borrowings: eleven words is noise, twelve is a match ==\n";
is_same( 'eleven shared words are left alone', 0, count( abh_claude_draft_borrowings( 77, 'A hitman carries out a contract and lets a witness live' ) ) );
$hits = abh_claude_draft_borrowings( 77, 'A hitman carries out a contract and lets a witness live during' );
is_same( 'twelve shared words are flagged', 1, count( $hits ) );
is_same( 'and counted honestly', 12, $hits[0]['words'] );
is_same( 'the threshold is a filter, not a wall', 1, count( abh_claude_draft_borrowings( 77, 'A hitman carries out a contract and lets a witness live', 10 ) ) );

echo "\n== borrowings: nothing to compare means nothing to report ==\n";
$GLOBALS['meta'][95] = array( 'cf_movie_name' => 'Silent Running' );
is_same( 'a film with no prose has no borrowings', array(), abh_claude_draft_borrowings( 95, $overview ) );
is_same( 'an unknown film is not a fatal', array(), abh_claude_draft_borrowings( 0, $overview ) );
is_same( 'an empty draft borrows nothing', array(), abh_claude_draft_borrowings( 77, '   ' ) );

echo "\n== borrowings: the worst passage comes first ==\n";
$both = $overview . ' He goes home. ' . $plot . ' Then the film turns.';
$hits = abh_claude_draft_borrowings( 77, $both );
is_same( 'both sources are reported', 2, count( $hits ) );
is_same( 'longest first', 'the TMDB synopsis', $hits[0]['source'] );
is_same( 'the shorter one second', 'the plot facts for this film', $hits[1]['source'] );
is_true( 'and the order really is by length', $hits[0]['words'] > $hits[1]['words'] );

echo "\n== borrowings: they ride back with the draft ==\n";
// The point of the whole check is that it reaches the screen. Drive the real
// handler with the site's own plumbing stubbed and look at what it answers.
$GLOBALS['opts']      = array( 'abh_anthropic_api_key' => 'sk-ant-test' );
$GLOBALS['posts'][77] = (object) array( 'post_type' => 'movie', 'ID' => 77 );
$echoed               = $plot . ' Then the film turns and he goes home.';
$GLOBALS['http']      = array( abh_canned( $echoed, array( 'input_tokens' => 100, 'output_tokens' => 50 ) ) );
$GLOBALS['http_sent'] = array();
$GLOBALS['json']      = null;
$_POST                = array(
	'action'      => 'abh_claude_draft',
	'mode'        => 'tmdb',
	'movie_id'    => 77,
	'tmdb_id'     => '',
	'title'       => 'Le Samourai',
	'year'        => '1967',
	'director'    => '',
	'overview'    => '',
	'angle'       => '',
	'related_ids' => '',
	'prompt'      => '',
);
abh_ajax_claude_draft();
is_true( 'the draft handler answers', ! empty( $GLOBALS['json']['success'] ) );
is_same( 'with the draft in the payload', $echoed, $GLOBALS['json']['data']['writeup'] );
is_same( 'one request went out', 1, count( $GLOBALS['http_sent'] ) );
is_true( 'the borrowings ride back in the payload', isset( $GLOBALS['json']['data']['borrowings'] ) );
is_same( 'naming the plot facts', 'the plot facts for this film', $GLOBALS['json']['data']['borrowings'][0]['source'] );
is_same( 'with the passage', 'A hitman carries out a contract and lets a witness live during the job', $GLOBALS['json']['data']['borrowings'][0]['text'] );

echo "\n== borrowings: a clean draft reports none ==\n";
$GLOBALS['http']      = array( abh_canned( 'A killer takes a job in a cold city and lets one loose end walk away.', array( 'input_tokens' => 100, 'output_tokens' => 50 ) ) );
$GLOBALS['http_sent'] = array();
$GLOBALS['json']      = null;
abh_ajax_claude_draft();
is_true( 'the draft handler still answers', ! empty( $GLOBALS['json']['success'] ) );
is_same( 'and carries an empty list, not a missing one', array(), $GLOBALS['json']['data']['borrowings'] );

echo "\n== plot facts: the ceiling is the TMDB cache window ==\n";
$GLOBALS['opts'] = array();
is_same( 'ninety days by default', 90 * 24 * 60 * 60, abh_claude_plot_max_age() );

echo "\n== plot facts: staleness is what the editor gets told ==\n";
$GLOBALS['meta'][96] = array();
is_true( 'a film with no beats is behind', abh_claude_plot_facts_stale( 96 ) );
$GLOBALS['meta'][96]['cf_plot'] = 'One last job, one loose end.';
is_same( 'beats with no synopsis to check against are not called stale', false, abh_claude_plot_facts_stale( 96 ) );
$GLOBALS['meta'][96]['cf_overview']         = 'A synopsis.';
is_true( 'a synopsis they were not reduced from makes them stale', abh_claude_plot_facts_stale( 96 ) );
$GLOBALS['meta'][96]['cf_plot_source_hash'] = md5( 'A synopsis.' );
$GLOBALS['meta'][96]['cf_plot_reduced_at']  = (string) time();
is_same( 'the same synopsis inside the ceiling is fresh', false, abh_claude_plot_facts_stale( 96 ) );
$GLOBALS['meta'][96]['cf_plot_reduced_at'] = (string) ( time() - ( 91 * 24 * 60 * 60 ) );
is_true( 'and past the ceiling it is stale again', abh_claude_plot_facts_stale( 96 ) );

echo "\n== plot facts: the refresh re-derives beats that fell behind ==\n";
$GLOBALS['opts'] = array( 'abh_anthropic_api_key' => 'sk-ant-test' );
$GLOBALS['meta'][96] = array(
	'cf_overview'         => 'A synopsis.',
	'cf_plot'             => 'One last job, one loose end.',
	'cf_plot_source_hash' => md5( 'A synopsis.' ),
	'cf_plot_reduced_at'  => (string) time(),
);
$GLOBALS['http']      = array();
$GLOBALS['http_sent'] = array();
is_same( 'with the gate off there is nothing to do', '', abh_claude_ensure_plot_facts( 96 ) );
is_same( 'and no token is spent', 0, count( $GLOBALS['http_sent'] ) );
$GLOBALS['opts']['abh_claude_plot_facts'] = '1';
is_same( 'beats already level with the synopsis are left alone', '', abh_claude_ensure_plot_facts( 96 ) );
is_same( 'so the beats on file do not move', 'One last job, one loose end.', $GLOBALS['meta'][96]['cf_plot'] );
is_same( 'and still no token is spent', 0, count( $GLOBALS['http_sent'] ) );
$GLOBALS['meta'][96]['cf_overview'] = 'A revised synopsis.';
$GLOBALS['http']      = array( abh_canned( 'One last job, one loose end.', array( 'input_tokens' => 320, 'output_tokens' => 40 ) ) );
$GLOBALS['http_sent'] = array();
is_same( 'a moved synopsis re-derives them', '', abh_claude_ensure_plot_facts( 96 ) );
is_same( 'on one call', 1, count( $GLOBALS['http_sent'] ) );
is_same( 'the beats are replaced with the fresh reduction', 'One last job, one loose end.', $GLOBALS['meta'][96]['cf_plot'] );
is_same( 'the provenance names the synopsis they came from', md5( 'A revised synopsis.' ), $GLOBALS['meta'][96]['cf_plot_source_hash'] );
is_same( 'and they read as fresh', false, abh_claude_plot_facts_stale( 96 ) );
is_same( 'a second pass is a no-op', '', abh_claude_ensure_plot_facts( 96 ) );
is_same( 'with no second call', 1, count( $GLOBALS['http_sent'] ) );

echo "\n== plot facts: what the refresh refuses to touch ==\n";
$GLOBALS['meta'][97] = array(
	'cf_overview'         => 'A synopsis.',
	'cf_plot'             => 'Beats the editor wrote and locked.',
	'cf_plot_source_hash' => md5( 'Some other synopsis.' ),
	'cf_plot_reduced_at'  => (string) time(),
	'abh_film_fact_locks' => array( 'cf_plot' ),
);
$GLOBALS['http']      = array();
$GLOBALS['http_sent'] = array();
is_same( 'a locked cf_plot is left alone', '', abh_claude_ensure_plot_facts( 97 ) );
is_same( 'so the editor keeps their beats', 'Beats the editor wrote and locked.', $GLOBALS['meta'][97]['cf_plot'] );
is_same( 'and nothing is spent on it', 0, count( $GLOBALS['http_sent'] ) );
$GLOBALS['meta'][98] = array( 'cf_overview' => 'A synopsis nobody has reduced yet.' );
is_same( 'a film with no beats is never given any', '', abh_claude_ensure_plot_facts( 98 ) );
is_same( 'so nothing is invented for it', false, isset( $GLOBALS['meta'][98]['cf_plot'] ) );
is_same( 'and no call goes looking for one', 0, count( $GLOBALS['http_sent'] ) );

echo "\n== plot facts: a failed reduction says so and changes nothing ==\n";
$GLOBALS['meta'][96]['cf_plot_source_hash'] = md5( 'stale on purpose' );
$GLOBALS['http']      = array();
$GLOBALS['http_sent'] = array();
is_same( 'the failure comes back as its reason', 'Claude returned an empty response. Try again.', abh_claude_ensure_plot_facts( 96 ) );
is_same( 'and the beats on file are untouched', 'One last job, one loose end.', $GLOBALS['meta'][96]['cf_plot'] );

echo "\n== plot beats: one place decides what they are reduced from ==\n";
$GLOBALS['meta'][101] = array( 'cf_overview' => 'A synopsis.' );
is_same( 'the source is the film synopsis', 'A synopsis.', abh_claude_plot_source( 101 ) );
is_same( 'a film with no synopsis has no source', '', abh_claude_plot_source( 102 ) );
is_same( 'and an unknown film has none either', '', abh_claude_plot_source( 0 ) );

echo "\n== plot beats: provenance is recorded, and only two words count ==\n";
$GLOBALS['meta'][101]['cf_plot_origin'] = 'seed';
is_same( 'the seeder marks its own work', 'seed', abh_claude_plot_origin( 101 ) );
$GLOBALS['meta'][101]['cf_plot_origin'] = 'editor';
is_same( 'an editor marks theirs', 'editor', abh_claude_plot_origin( 101 ) );
$GLOBALS['meta'][101]['cf_plot_origin'] = 'guessed';
is_same( 'anything else reads as unrecorded', '', abh_claude_plot_origin( 101 ) );
unset( $GLOBALS['meta'][101]['cf_plot_origin'] );
is_same( 'and so does nothing at all', '', abh_claude_plot_origin( 101 ) );

echo "\n== plot beats: the write path settles all four markers at once ==\n";
$GLOBALS['meta'][101] = array( 'cf_overview' => 'A synopsis.' );
is_same( 'a stored set says so', true, abh_claude_store_plot_facts( 101, 'Beats.', 'A synopsis.', 'editor' ) );
is_same( 'the beats land', 'Beats.', $GLOBALS['meta'][101]['cf_plot'] );
is_same( 'the hash names the text they came from', md5( 'A synopsis.' ), $GLOBALS['meta'][101]['cf_plot_source_hash'] );
is_same( 'the provenance lands', 'editor', $GLOBALS['meta'][101]['cf_plot_origin'] );
is_same( 'and they read as fresh', false, abh_claude_plot_facts_stale( 101 ) );
is_same( 'nothing to store is refused', false, abh_claude_store_plot_facts( 101, '   ', 'A synopsis.', 'editor' ) );
is_same( 'an unknown film is refused', false, abh_claude_store_plot_facts( 0, 'Beats.', 'A synopsis.', 'editor' ) );
is_same( 'and the refused write left the beats alone', 'Beats.', $GLOBALS['meta'][101]['cf_plot'] );

echo "\n== plot beats: the source is one function, so a licence change is one line ==\n";
add_filter(
	'abh_claude_plot_source',
	function ( $source, $movie_id ) {
		return 'Licensed press-kit prose for film ' . $movie_id . '.';
	}
);
is_same( 'the filter moves the source', 'Licensed press-kit prose for film 101.', abh_claude_plot_source( 101 ) );
abh_claude_store_plot_facts( 101, 'Beats from a press kit.', abh_claude_plot_source( 101 ), 'seed' );
is_same( 'beats hashed against the filtered source read as fresh', false, abh_claude_plot_facts_stale( 101 ) );
$GLOBALS['filters'] = array();
is_same( 'with no filter they are behind the synopsis again', true, abh_claude_plot_facts_stale( 101 ) );
is_same( 'and the synopsis is the source once more', 'A synopsis.', abh_claude_plot_source( 101 ) );

echo "\n== plot beats: seeding is what maintenance deliberately will not do ==\n";
$GLOBALS['opts'] = array(
	'abh_anthropic_api_key' => 'sk-ant-test',
	'abh_claude_plot_facts' => '1',
);
$GLOBALS['meta'][103] = array( 'cf_overview' => 'A synopsis nobody has reduced yet.' );
$GLOBALS['http']      = array();
$GLOBALS['http_sent'] = array();
is_same( 'maintenance still refuses to invent beats', '', abh_claude_ensure_plot_facts( 103 ) );
is_same( 'and spends nothing saying so', 0, count( $GLOBALS['http_sent'] ) );
is_same( 'so nothing is written for it', false, isset( $GLOBALS['meta'][103]['cf_plot'] ) );
is_true( 'but the seeder is asked for them', abh_claude_plot_needs_seed( 103 ) );
$GLOBALS['http'] = array( abh_canned( 'A woman steals a car and keeps driving.', array( 'input_tokens' => 300, 'output_tokens' => 30 ) ) );
is_same( 'the seed succeeds', '', abh_claude_seed_plot_facts( 103 ) );
is_same( 'on one call', 1, count( $GLOBALS['http_sent'] ) );
is_same( 'the beats are on the film', 'A woman steals a car and keeps driving.', $GLOBALS['meta'][103]['cf_plot'] );
is_same( 'provenance says a machine wrote them', 'seed', $GLOBALS['meta'][103]['cf_plot_origin'] );
is_same( 'hashed against the synopsis they came from', md5( 'A synopsis nobody has reduced yet.' ), $GLOBALS['meta'][103]['cf_plot_source_hash'] );
is_same( 'and they are level with it', false, abh_claude_plot_facts_stale( 103 ) );
is_same( 'a second seed has nothing to do', '', abh_claude_seed_plot_facts( 103 ) );
is_same( 'so it costs nothing again', 1, count( $GLOBALS['http_sent'] ) );
is_same( 'and the film is settled now', false, abh_claude_plot_needs_seed( 103 ) );

echo "\n== plot beats: a seed respects the gate, the lock, and the source ==\n";
$GLOBALS['opts']      = array( 'abh_anthropic_api_key' => 'sk-ant-test' );
$GLOBALS['meta'][104] = array( 'cf_overview' => 'A synopsis.' );
$GLOBALS['http']      = array();
$GLOBALS['http_sent'] = array();
is_same( 'with Plot Facts off there is no seed', '', abh_claude_seed_plot_facts( 104 ) );
is_same( 'and no spend', 0, count( $GLOBALS['http_sent'] ) );
is_same( 'and nothing is offered to the backfill', false, abh_claude_plot_needs_seed( 104 ) );
$GLOBALS['opts']['abh_claude_plot_facts']    = '1';
$GLOBALS['meta'][104]['abh_film_fact_locks'] = array( 'cf_plot' );
is_same( 'a hand-locked empty cf_plot is left empty', '', abh_claude_seed_plot_facts( 104 ) );
is_same( 'with nothing spent', 0, count( $GLOBALS['http_sent'] ) );
is_same( 'and it is not offered either', false, abh_claude_plot_needs_seed( 104 ) );
$GLOBALS['meta'][105] = array();
is_same( 'a film with no synopsis cannot be seeded', '', abh_claude_seed_plot_facts( 105 ) );
is_same( 'so nothing is spent on it', 0, count( $GLOBALS['http_sent'] ) );
is_same( 'and it is not in the list', false, abh_claude_plot_needs_seed( 105 ) );

echo "\n== plot beats: an empty panel says which of the reasons it is ==\n";
is_true( 'a locked empty field says it is locked', false !== strpos( abh_claude_plot_absent_reason( 104 ), 'locked on this film' ) );
is_true( 'a film with no synopsis says that', false !== strpos( abh_claude_plot_absent_reason( 105 ), 'no synopsis on file' ) );
$GLOBALS['opts']      = array(
	'abh_anthropic_api_key' => 'sk-ant-test',
	'abh_claude_plot_facts' => '1',
);
$GLOBALS['meta'][107] = array( 'cf_overview' => 'A synopsis.' );
is_true( 'a film that can be distilled says drafting will do it', false !== strpos( abh_claude_plot_absent_reason( 107 ), 'Drafting distils these' ) );
$GLOBALS['opts']['abh_claude_plot_facts'] = '0';
is_true( 'with the gate off it names the gate', false !== strpos( abh_claude_plot_absent_reason( 107 ), 'Plot Facts is off' ) );
$GLOBALS['opts'] = array( 'abh_claude_plot_facts' => '1' );
is_true( 'with no key it names the key', false !== strpos( abh_claude_plot_absent_reason( 107 ), 'no Anthropic API key' ) );
$GLOBALS['opts'] = array(
	'abh_anthropic_api_key' => 'sk-ant-test',
	'abh_claude_plot_facts' => '1',
);

echo "\n== plot beats: a re-derive hands the set back to the machine ==\n";
$GLOBALS['meta'][106] = array(
	'cf_overview'         => 'A revised synopsis.',
	'cf_plot'             => 'Beats the editor shaped and saved.',
	'cf_plot_origin'      => 'editor',
	'cf_plot_source_hash' => md5( 'The synopsis they came from.' ),
	'cf_plot_reduced_at'  => (string) time(),
);
$GLOBALS['http']      = array( abh_canned( 'Fresh beats nobody has read.', array( 'input_tokens' => 320, 'output_tokens' => 30 ) ) );
$GLOBALS['http_sent'] = array();
is_same( 'the refresh replaces a set whose synopsis moved', '', abh_claude_ensure_plot_facts( 106 ) );
is_same( 'the new beats are on the film', 'Fresh beats nobody has read.', $GLOBALS['meta'][106]['cf_plot'] );
is_same( 'and nobody has read them, so they are the machine\'s', 'seed', $GLOBALS['meta'][106]['cf_plot_origin'] );

echo "\n== plot beats: seeded beats are not prose a draft could have copied ==\n";
is_same( 'a set from before provenance was recorded counts as an editor\'s', 'the plot facts for this film', abh_claude_draft_borrowings( 77, $plot )[0]['source'] );
$GLOBALS['meta'][77]['cf_plot_origin'] = 'seed';
is_same( 'a seeded set is not compared', 0, count( abh_claude_draft_borrowings( 77, $plot ) ) );
is_same( 'while the synopsis stays the real signal', 'the TMDB synopsis', abh_claude_draft_borrowings( 77, $overview )[0]['source'] );
$GLOBALS['meta'][77]['cf_plot_origin'] = 'editor';
is_same( 'and an editor set is compared again', 'the plot facts for this film', abh_claude_draft_borrowings( 77, $plot )[0]['source'] );

echo "\n== plot beats: the backfill asks the database for a work list ==\n";
is_same( 'the work list is a list', true, is_array( abh_claude_plot_seed_ids( 40 ) ) );
is_same( 'and empty on a site with no films to seed', array(), abh_claude_plot_seed_ids( 40 ) );

echo "\n== a draft distils a film's beats before it reads the facts ==\n";
$GLOBALS['opts'] = array(
	'abh_anthropic_api_key' => 'sk-ant-test',
	'abh_claude_plot_facts' => '1',
);
$GLOBALS['posts'][110] = (object) array( 'post_type' => 'movie', 'ID' => 110 );
$GLOBALS['meta'][110]  = array(
	'cf_movie_name'   => 'Le Samourai',
	'cf_release_year' => '1967',
	'cf_overview'     => 'Jef Costello is a lone hitman who is paid to kill a nightclub owner in Paris.',
);
$GLOBALS['http'] = array(
	abh_canned( 'A hitman takes a contract and lets a witness live.', array( 'input_tokens' => 300, 'output_tokens' => 30 ) ),
	abh_canned( 'A draft about a hitman.', array( 'input_tokens' => 4000, 'output_tokens' => 280 ) ),
);
$GLOBALS['http_sent'] = array();
$GLOBALS['json']      = null;
$_POST                = array(
	'action'      => 'abh_claude_draft',
	'mode'        => 'tmdb',
	'movie_id'    => 110,
	'tmdb_id'     => '',
	'title'       => 'Le Samourai',
	'year'        => '1967',
	'director'    => '',
	'overview'    => '',
	'angle'       => '',
	'related_ids' => '',
	'prompt'      => '',
);
abh_ajax_claude_draft();
is_true( 'the draft handler answers', ! empty( $GLOBALS['json']['success'] ) );
is_same( 'two calls went out: one to distil, one to draft', 2, count( $GLOBALS['http_sent'] ) );
is_same( 'the first asked the plot model', 'claude-haiku-4-5', $GLOBALS['http_sent'][0]['model'] );
is_true( 'and was the plot job', false !== stripos( (string) $GLOBALS['http_sent'][0]['system'], 'plot facts' ) );
is_true( 'the distilled beats reached the draft prompt', false !== strpos( (string) $GLOBALS['http_sent'][1]['messages'][0]['content'], 'Plot facts: A hitman takes a contract' ) );
is_same( 'the beats were kept on the film', 'A hitman takes a contract and lets a witness live.', $GLOBALS['meta'][110]['cf_plot'] );
is_same( 'marked as the machine\'s', 'seed', $GLOBALS['meta'][110]['cf_plot_origin'] );
is_same( 'and Compose has nothing to apologise for', '', $GLOBALS['json']['data']['plot_note'] );

echo "\n== a draft still goes out when the distilling call fails ==\n";
unset( $GLOBALS['meta'][110]['cf_plot'] );
$GLOBALS['http'] = array(
	abh_canned( '   ', array( 'input_tokens' => 300, 'output_tokens' => 2 ) ),
	abh_canned( 'A draft about a hitman.', array( 'input_tokens' => 4000, 'output_tokens' => 280 ) ),
);
$GLOBALS['http_sent'] = array();
$GLOBALS['json']      = null;
abh_ajax_claude_draft();
is_true( 'the draft still answers', ! empty( $GLOBALS['json']['success'] ) );
is_same( 'with the draft in it', 'A draft about a hitman.', $GLOBALS['json']['data']['writeup'] );
is_same( 'no beats were invented', false, isset( $GLOBALS['meta'][110]['cf_plot'] ) );
is_same( 'and Compose is told why', 'Claude returned an empty response. Try again.', $GLOBALS['json']['data']['plot_note'] );

echo "\n== reducing saves the beats instead of leaving them in the box ==\n";
$GLOBALS['opts']      = array(
	'abh_anthropic_api_key' => 'sk-ant-test',
	'abh_claude_plot_facts' => '1',
);
$GLOBALS['meta'][111] = array( 'cf_overview' => 'A synopsis.' );
$GLOBALS['http']      = array( abh_canned( 'A woman steals a car and keeps driving.', array( 'input_tokens' => 300, 'output_tokens' => 30 ) ) );
$GLOBALS['http_sent'] = array();
$GLOBALS['json']      = null;
$_POST                = array(
	'action'   => 'abh_claude_plot',
	'movie_id' => 111,
	'source'   => 'A synopsis.',
	'title'    => 'Le Samourai',
	'year'     => '1967',
);
abh_ajax_claude_plot();
is_true( 'the reduce answers', ! empty( $GLOBALS['json']['success'] ) );
is_same( 'the beats come back for the box', 'A woman steals a car and keeps driving.', $GLOBALS['json']['data']['facts'] );
is_same( 'and are saved to the film, not left for a save press', 'A woman steals a car and keeps driving.', $GLOBALS['meta'][111]['cf_plot'] );
is_same( 'as an editor\'s set, because an editor asked for them', 'editor', $GLOBALS['meta'][111]['cf_plot_origin'] );
is_same( 'the panel is told they are already saved', true, $GLOBALS['json']['data']['stored'] );
is_same( 'and they read as fresh against the synopsis', false, abh_claude_plot_facts_stale( 111 ) );

echo "\n== a reduce for a film with no post yet stays in the box ==\n";
$GLOBALS['http']   = array( abh_canned( 'Beats.', array( 'input_tokens' => 300, 'output_tokens' => 5 ) ) );
$GLOBALS['json']   = null;
$_POST['movie_id'] = 0;
abh_ajax_claude_plot();
is_true( 'the reduce answers', ! empty( $GLOBALS['json']['success'] ) );
is_same( 'nothing is saved because there is nothing to save to', false, $GLOBALS['json']['data']['stored'] );
is_same( 'and the editor is told to save the form', 'Facts written. Save Film Facts to keep them.', $GLOBALS['json']['data']['message'] );
is_same( 'with no phantom film record written', false, isset( $GLOBALS['meta'][0] ) );

echo "\n== plot facts: the read-only copy beside the draft box ==\n";
$GLOBALS['opts'] = array(
	'abh_anthropic_api_key' => 'sk-ant-test',
	'abh_claude_plot_facts' => '1',
);
$draw = function ( $id, $text = '' ) {
	ob_start();
	abh_claude_render_plot_facts( $id, $text );
	return (string) ob_get_clean();
};

// An editor set, level with the synopsis it was reduced from.
$GLOBALS['meta'][120] = array(
	'cf_overview'         => 'A synopsis.',
	'cf_plot'             => 'A woman steals a car and keeps driving.',
	'cf_plot_source_hash' => md5( 'A synopsis.' ),
	'cf_plot_reduced_at'  => (string) time(),
	'cf_plot_origin'      => 'editor',
);
$html = $draw( 120 );
is_true( 'the copy is the collapsible box the samples use', false !== strpos( $html, '<details class="abh-plot-facts"' ) );
is_true( 'opened, so the beats are read without a click', false !== strpos( $html, '<details class="abh-plot-facts" open>' ) );
is_true( 'the summary names what it is', false !== strpos( $html, 'Plot facts in this request' ) );
is_true( 'the beats are printed read-only', false !== strpos( $html, '<p class="abh-plot-facts-text">A woman steals a car and keeps driving.</p>' ) );
is_true( 'an editor set reads as read', false !== strpos( $html, 'written or approved by an editor' ) );
is_true( 'and not as unread', false === strpos( $html, 'not yet read by anyone' ) );
is_true( 'no staleness nudge while it is level', false === strpos( $html, 'These are behind the synopsis' ) );
is_true( 'the way to change them is offered', false !== strpos( $html, 'data-target="abh_fact_cf_plot"' ) );
is_true( 'as a jump control, not a control that writes', false !== strpos( $html, '<button type="button" class="button-link abh-plot-jump"' ) );

// A seeded set says nobody has read it.
$GLOBALS['meta'][120]['cf_plot_origin'] = 'seed';
$html = $draw( 120 );
is_true( 'a seeded set reads as unread', false !== strpos( $html, 'distilled automatically, not yet read by anyone' ) );
is_true( 'and says editing it makes it the editor\'s', false !== strpos( $html, 'the set becomes yours' ) );

// Beats that have fallen behind the synopsis.
$GLOBALS['meta'][120]['cf_overview'] = 'A synopsis, rewritten.';
$html = $draw( 120 );
is_true( 'beats behind the synopsis are called out', false !== strpos( $html, 'These are behind the synopsis' ) );
is_true( 'with the promise the draft refreshes them on the way', false !== strpos( $html, 'a fresh set is distilled on the way' ) );
is_true( 'and the body drops the sentence that reads as current', false === strpos( $html, 'the set becomes yours' ) );
is_true( 'while the summary still names who wrote them', false !== strpos( $html, 'distilled automatically, not yet read by anyone' ) );

// Unsaved edits in the Film Facts box win, so the copy matches the box.
$html = $draw( 120, 'Beats typed and not yet saved.' );
is_true( 'unsaved box text is what the copy shows', false !== strpos( $html, 'Beats typed and not yet saved.' ) );
is_true( 'and not the stored set', false === strpos( $html, 'A woman steals a car and keeps driving.' ) );

// Nothing yet, with a synopsis waiting to be distilled.
$GLOBALS['meta'][121] = array( 'cf_overview' => 'A synopsis.' );
$html = $draw( 121 );
is_true( 'an empty set still gets a box', false !== strpos( $html, '<details class="abh-plot-facts" open>' ) );
is_true( 'that promises drafting will distil them', false !== strpos( $html, 'Drafting distils these from the synopsis first' ) );
is_true( 'with the jump control offered too', false !== strpos( $html, 'data-target="abh_fact_cf_plot"' ) );

// Nothing to distil from.
unset( $GLOBALS['meta'][121]['cf_overview'] );
$html = $draw( 121 );
is_true( 'a film with no synopsis is told why it is empty', false !== strpos( $html, 'no synopsis on file' ) );

// A locked field is never quietly filled, and the copy says so.
$GLOBALS['meta'][121]['cf_overview'] = 'A synopsis.';
$GLOBALS['meta'][121]['abh_film_fact_locks'] = array( 'cf_plot' );
$html = $draw( 121 );
is_true( 'a locked field says the draft will be thinner', false !== strpos( $html, 'Plot facts is locked on this film' ) );

// No film on the form, no box.
is_same( 'a form with no film renders nothing', '', $draw( 0 ) );

// The copy the pick response carries: the same text, for a page with no panel.
$GLOBALS['meta'][120]['cf_overview']    = 'A synopsis.';
$GLOBALS['meta'][120]['cf_plot_origin'] = 'editor';
$html = abh_claude_plot_facts_html( 120, '', false );
is_true( 'the pick copy is the same box', false !== strpos( $html, '<details class="abh-plot-facts" open>' ) );
is_true( 'with the beats in it', false !== strpos( $html, 'A woman steals a car and keeps driving.' ) );
is_true( 'and no jump control to a panel that is not on the page', false === strpos( $html, 'abh-plot-jump' ) );
is_true( 'saying instead when the beats become editable', false !== strpos( $html, 'once the page has this film on it' ) );

// The same sentence whether a model or an editor wrote them, so the pick copy
// reads the same way whichever set it is showing.
$GLOBALS['meta'][120]['cf_plot_origin'] = 'seed';
is_true( 'and the same when a model wrote them', false !== strpos( abh_claude_plot_facts_html( 120, '', false ), 'once the page has this film on it' ) );

// One renderer, two surfaces: the page copy must not drift from it.
is_same( 'the echoing call is exactly what the html call returns', $draw( 120 ), abh_claude_plot_facts_html( 120 ) );

// The same copy when the beats have fallen behind, where there is no panel to
// send anyone to yet either.
$GLOBALS['meta'][120]['cf_overview'] = 'A synopsis, rewritten.';
$html = abh_claude_plot_facts_html( 120, '', false );
is_true( 'a stale pick copy says the draft re-reduces them', false !== strpos( $html, 'the draft distils a fresh set from it before it runs' ) );
is_true( 'and points at no box that is not on the page', false === strpos( $html, 'Film Facts' ) );

echo "\n== plot facts: only a pick for a draft distils them ==\n";

$plugin_dir = dirname( (string) $plugin );
if ( ! is_readable( $plugin_dir . '/movie-create.php' ) ) {
	$plugin_dir = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh';
}
$read = function ( $name ) use ( $plugin_dir ) {
	$file = $plugin_dir . '/' . $name;
	return is_readable( $file ) ? (string) file_get_contents( $file ) : '';
};
// The source from $needle to the next top-level function, so a call can be
// pinned to the one function allowed to make it.
$slice = function ( $src, $needle ) {
	$at = strpos( $src, $needle );
	if ( false === $at ) {
		return '';
	}
	$src  = substr( $src, $at );
	$stop = strpos( $src, "\nfunction ", 1 );
	return false === $stop ? $src : substr( $src, 0, $stop );
};

$create_src  = $read( 'movie-create.php' );
$ensure_src  = $read( 'movie-ensure.php' );
$compose_src = $read( 'writeup-compose.php' );
is_true( 'the handler that owns the pick is readable', '' !== $create_src );
is_true( 'the creation path is readable', '' !== $ensure_src );
is_true( 'the compose page is readable', '' !== $compose_src );

// The spend on a pick is decided between the gate and the payload.
$gate = $slice( $create_src, "\$plot_html = '';" );
$gate = substr( $gate, 0, (int) strpos( $gate, 'Suggest categories' ) );
is_true( 'the seed sits behind the draft source', false !== strpos( $gate, "\$source === 'draft'" ) );
is_true( 'and behind a composer check', false !== strpos( $gate, 'abh_user_can_compose_writeup()' ) );
is_true( 'calling the seeder once', 1 === substr_count( $gate, 'abh_claude_seed_plot_facts( (int) $post_id )' ) );
is_true( 'behind a filter, so the spend can be held back', false !== strpos( $gate, 'abh_claude_plot_seed_on_pick' ) );
is_true( 'and the response carries the copy back', false !== strpos( $create_src, "'plot_html'   => \$plot_html" ) );

// The whole handler, not just that block: one place may seed, and a refresh is
// never one of them.
$handler = $slice( $create_src, 'function abh_ajax_ensure_movie(' );
is_true( 'the pick handler is found', '' !== $handler );
is_true( 'it seeds in exactly one place', 1 === substr_count( $handler, 'abh_claude_seed_plot_facts( (int) $post_id )' ) );
is_true( 'and never runs a TMDB refresh of its own', false === strpos( $handler, 'abh_apply_tmdb_to_movie_post' ) );

// Creating a catalog page is not composing: both doors that make one stop at
// the facts, before any beats are in play.
$ensure_create = $slice( $ensure_src, 'function abh_ensure_movie_page_from_tmdb(' );
is_true( 'the creation function is found', '' !== $ensure_create );
is_true( 'creating a film from TMDB distils nothing', false === strpos( $ensure_create, 'abh_claude_' ) );
is_true( 'and never runs the apply that holds the hooks', false === strpos( $ensure_create, 'abh_apply_tmdb_to_movie_post' ) );
is_true( 'the hooks do live in that apply', false !== strpos( $slice( $ensure_src, 'function abh_apply_tmdb_to_movie_post(' ), 'abh_claude_seed_plot_facts' ) );
is_true( 'a hand-typed film distils nothing either', false === strpos( $slice( $compose_src, 'function abh_create_manual_movie_page(' ), 'abh_claude_' ) );

// The surface that shows what the pick distilled.
is_true( 'the compose page has the slot', false !== strpos( $compose_src, 'id="abh_plot_facts_slot"' ) );
is_true( 'the pick says it is a pick', false !== strpos( $compose_src, 'fd.append("source", "draft")' ) );
is_true( 'and drops the returned copy into the slot', false !== strpos( $compose_src, 'factsSlot.innerHTML = json.data.plot_html' ) );
is_true( 'the jump control is delegated, so a filled slot is wired', false !== strpos( $compose_src, 'closest(".abh-plot-jump")' ) );
is_true( 'and no longer bound once at load', false === strpos( $compose_src, 'querySelectorAll(".abh-plot-jump")' ) );

echo "\n== physical: a blank fills unless the geography contradicts it ==\n";
// A country and a region describe the same pressing, so a code the country
// rules out is not a second fact but a contradiction: it must not fill a blank.
is_same( 'Region 1 fits a US row', true, abh_disc_region_fits_country( 'dvd-1', 'US' ) );
is_same( 'Region 1 does not fit a Japanese row', false, abh_disc_region_fits_country( 'dvd-1', 'JP' ) );
is_same( 'Southern Africa is reachable as zone B', true, abh_disc_region_fits_country( 'bd-b', 'ZA' ) );
is_same( 'and as zone C', true, abh_disc_region_fits_country( 'bd-c', 'ZA' ) );
is_same( 'a DVD zone does not fit a Blu-ray', false, abh_disc_region_fits_format( 'dvd-2', 'blu-ray' ) );
is_same( 'a Blu-ray zone fits 4K, which shares it', true, abh_disc_region_fits_format( 'bd-b', 'uhd' ) );
is_same( 'an unanswered country contradicts nothing', true, abh_disc_region_fits_country( 'dvd-1', '' ) );
is_same( 'nor does an unreadable code', true, abh_disc_region_fits_country( '', 'US' ) );
is_same( 'a worldwide code fits anywhere', true, abh_disc_region_fits_country( 'free', 'XX' ) );

$us_dvd = array( 'format' => 'dvd', 'country' => 'US', 'label' => 'Kino', 'year' => '1998' );
is_same( 'a region that fits fills the blank', 'dvd-1', abh_edition_merge_fields( $us_dvd, array( 'format' => 'dvd', 'region' => 'dvd-1' ) )['region'] );
is_same( 'a region the country rules out is refused', '', abh_edition_merge_fields( $us_dvd, array( 'format' => 'dvd', 'region' => 'dvd-2' ) )['region'] );
$b_region = array( 'format' => 'blu-ray', 'region' => 'B', 'label' => 'Indicator', 'year' => '2015' );
is_same( 'a country the region rules out is refused', '', abh_edition_merge_fields( $b_region, array( 'format' => 'blu-ray', 'country' => 'JP' ) )['country'] );
is_same( 'and one it allows is kept', 'GB', abh_edition_merge_fields( $b_region, array( 'format' => 'blu-ray', 'country' => 'GB' ) )['country'] );
// Geography is the only field held back: everything else fills as it did.
$plain = abh_edition_merge_fields( array( 'format' => 'dvd', 'label' => 'X' ), array( 'format' => 'dvd', 'region' => 'dvd-2', 'discs' => '2', 'year' => '2004' ) );
is_same( 'a region on a row with no country fills anyway', 'dvd-2', $plain['region'] );
is_same( 'and a disc count fills as before', '2', $plain['discs'] );
is_same( 'and a year fills as before', '2004', $plain['year'] );
// The editor is offered the same fill the save will accept: the guard runs on
// the way out as well as on the way in.
$offer = abh_edition_geography_guard(
	array( 'format' => 'dvd', 'region' => 'dvd-2', 'label' => 'Kino', 'year' => '2004' ),
	array( 'format' => 'dvd', 'country' => 'US', 'label' => '', 'year' => '' )
);
is_same( 'the offer drops the region', '', $offer['region'] );
is_same( 'and keeps the rest of the row', 'Kino', $offer['label'] );
$offer_ok = abh_edition_geography_guard(
	array( 'format' => 'dvd', 'region' => 'dvd-2', 'country' => 'US' ),
	array( 'format' => 'dvd', 'country' => 'JP' )
);
is_same( 'an offer that fits is left whole', 'dvd-2', $offer_ok['region'] );
is_same( 'and a country on a row that already holds one is left to the editor', 'US', $offer_ok['country'] );

echo "\n== physical: a looked-up barcode answers for its own edition ==\n";
// abh_physical_upc_confirmed_rows() merges the database in ahead of the provider
// row, so the direction of the merge is what makes the code authoritative. That
// direction is checked here; the lookup itself is run against the databases in
// tests/physical.php, where a barcode can be answered for real.
$db_row = array( 'format' => 'blu-ray', 'label' => 'Kino Lorber', 'year' => '2019', 'country' => 'US', 'region' => 'A', 'upc' => '012345678905', 'discs' => '1' );
$ai_row = array( 'format' => 'blu-ray', 'label' => 'Kino', 'year' => '1994', 'upc' => '012345678905' );
$confirmed = abh_edition_merge_fields( $db_row, $ai_row );
is_same( 'the database year is the year kept', '2019', $confirmed['year'] );
is_same( 'the database country is kept', 'US', $confirmed['country'] );
is_same( 'the database region is kept in the row spelling', 'bd-a', $confirmed['region'] );
is_same( 'the database disc count is kept', '1', $confirmed['discs'] );
is_same( 'and the barcode the database answered for', '012345678905', $confirmed['upc'] );
is_same( 'a richer label still wins on its own rule', 'Kino Lorber', $confirmed['label'] );
is_same( 'the other order lets the provider win, which is why the catalog leads', '1994', abh_edition_merge_fields( $ai_row, $db_row )['year'] );
is_same( 'a blank the database left is still filled by the provider', '1994', abh_edition_merge_fields( array( 'format' => 'vhs', 'upc' => '012345678905', 'year' => '' ), array( 'format' => 'vhs', 'year' => '1994' ) )['year'] );
is_same( 'but a year the format could not be pressed at is not a fill', '', abh_edition_merge_fields( array( 'format' => 'blu-ray', 'upc' => '012345678905', 'year' => '' ), $ai_row )['year'] );

echo "\n== physical: a barcode names one product however it is written ==\n";
// A twelve-digit UPC-A and its thirteen-digit EAN-13 form are the same code with
// a leading zero, so the same disc read off two pages is one release. Messiah of
// Evil carried exactly that pair twice on one film — 760137152804 and
// 0760137152804 — which is what the raw string comparison let through.
is_same( 'a UPC-A and its EAN-13 form key alike', abh_disc_upc_key( '760137152804' ), abh_disc_upc_key( '0760137152804' ) );
is_same( 'as do the same digits behind two zeros', abh_disc_upc_key( '012236112662' ), abh_disc_upc_key( '0012236112662' ) );
is_same( 'the key is the code padded, so a barcode still reads as itself', '00760137152804', abh_disc_upc_key( '760137152804' ) );
is_same( 'and an empty barcode keys as empty', '', abh_disc_upc_key( ' ' ) );
is_true(
	'so the same Radiance Blu-ray is a duplicate of itself',
	abh_edition_likely_duplicate(
		array( 'format' => 'blu-ray', 'label' => 'Radiance', 'upc' => '0760137152804' ),
		array( 'format' => 'blu-ray', 'label' => 'Radiance Films', 'year' => '1974', 'country' => 'US', 'upc' => '760137152804' )
	)
);
is_same(
	'while codes one digit apart still name two releases',
	false,
	abh_edition_likely_duplicate(
		array( 'format' => 'blu-ray', 'upc' => '5060974680542' ),
		array( 'format' => 'blu-ray', 'upc' => '5060974680559' )
	)
);
is_true(
	'and the identity an offer is matched by agrees across the two forms',
	abh_edition_matches(
		array( 'format' => 'blu-ray', 'upc' => '0760137152804' ),
		array( 'format' => 'blu-ray', 'upc' => '760137152804' )
	)
);

echo "\n== physical: a box set is one edition told once per film ==\n";
// A box is one object and the rows are the films it holds, so the set's name is
// what says a row belongs to one. The key is the box's own barcode, padded the
// way every other barcode here is: the same set recorded as UPC-A on one film
// and EAN-13 on the next still names one set.
is_same(
	'a set with a barcode keys on the padded box code',
	'00715515233928',
	substr( abh_disc_set_key( array( 'set' => 'Godzilla: The Showa-Era Films', 'upc' => '715515233928' ) ), 4 )
);
is_same(
	'and the EAN-13 form of that code keys the same set',
	abh_disc_set_key( array( 'set' => 'Godzilla: The Showa-Era Films', 'upc' => '715515233928' ) ),
	abh_disc_set_key( array( 'set' => 'Godzilla: The Showa-Era Films', 'upc' => '0715515233928' ) )
);
is_same(
	'a set nobody barcoded falls back to its name',
	'name:the-fury-box',
	abh_disc_set_key( array( 'set' => 'The Fury box', 'upc' => '' ) )
);
is_same( 'and a row outside a set keys as empty', '', abh_disc_set_key( array( 'set' => '', 'upc' => '715515233928' ) ) );
is_same( 'the name is trimmed and its spacing closed up', 'The Fury box', abh_disc_set_name( "  The   Fury\nbox  " ) );
is_same( 'a placeholder is not a set name', '', abh_disc_set_name( 'Unknown' ) );
is_same(
	'and a name longer than the field is cut to fit',
	abh_disc_set_max(),
	strlen( abh_disc_set_name( str_repeat( 'a', abh_disc_set_max() + 20 ) ) )
);
$set_row = abh_disc_sanitize_fields(
	array(
		'format' => 'blu-ray',
		'label'  => 'The Criterion Collection',
		'upc'    => '715515233928',
		'set'    => ' Godzilla: The Showa-Era Films ',
	)
);
is_same( 'the set is carried on the sanitized row', 'Godzilla: The Showa-Era Films', $set_row['set'] );
// A set's name is packaging, not the pressing's identity: the same barcode is
// one release whether or not either page was told about the box.
is_true(
	'a named set does not stop two rows for one box being duplicates',
	abh_edition_likely_duplicate(
		array( 'format' => 'blu-ray', 'upc' => '715515233928', 'set' => 'Godzilla: The Showa-Era Films' ),
		array( 'format' => 'blu-ray', 'upc' => '0715515233928' )
	)
);
is_same(
	'and a blank set on a sibling is filled from the row that has it',
	'Godzilla: The Showa-Era Films',
	abh_edition_merge_fields(
		array( 'format' => 'blu-ray', 'upc' => '715515233928', 'set' => '' ),
		array( 'format' => 'blu-ray', 'upc' => '715515233928', 'set' => 'Godzilla: The Showa-Era Films' )
	)['set']
);
is_same(
	'while a set already named is not overwritten by another',
	'Godzilla: The Showa-Era Films',
	abh_edition_merge_fields(
		array( 'format' => 'blu-ray', 'upc' => '715515233928', 'set' => 'Godzilla: The Showa-Era Films' ),
		array( 'format' => 'blu-ray', 'upc' => '715515233928', 'set' => 'Something Else' )
	)['set']
);
is_same(
	'a row in a set is not equal to the same row outside it',
	false,
	abh_edition_fields_equal(
		array( 'format' => 'blu-ray', 'upc' => '715515233928', 'set' => 'Godzilla: The Showa-Era Films' ),
		array( 'format' => 'blu-ray', 'upc' => '715515233928' )
	)
);

// The direction above is the merge's; the wrapper is what puts the catalog first,
// so it is run end to end with the lookup answered from the queue. A wrapper that
// merged the other way — or that read the item's barcode and kept the provider's
// fields anyway — leaves the provider's own year on the row, which is the bug this
// covers.
$barcode_rows = array(
	array( 'format' => 'blu-ray', 'label' => 'Kino', 'year' => '1994', 'upc' => '012345678905' ),
	array( 'format' => 'vhs', 'label' => '', 'year' => '1998', 'upc' => '' ),
);
$barcode      = '012345678905';
$answer       = array(
	'code'  => 'OK',
	'total' => 1,
	'items' => array(
		array(
			'title'       => 'ABH Meter Barcode Blu-ray',
			'brand'       => 'Kino Lorber',
			'upc'         => $barcode,
			'category'    => 'Movies & TV > Blu-ray',
			'description' => 'United States, Region A, 2019',
		),
	),
);
$queued       = $GLOBALS['http'];
$GLOBALS['http']       = array( $answer );
$GLOBALS['http_calls'] = array();
delete_transient( abh_upcitemdb_cache_key( 'lookup:' . $barcode ) );
$checked = abh_physical_upc_confirmed_rows( $barcode_rows, array( 'title' => 'ABH Meter Barcode', 'year' => 1994 ) );
is_same( 'a barcode the provider named is looked up once', 1, count( $GLOBALS['http_calls'] ) );
is_true( 'at the lookup endpoint, carrying the code', false !== strpos( $GLOBALS['http_calls'][0]['url'], 'lookup?upc=' . $barcode ) );
is_same( 'and the year the database reads is the year the row keeps', '2019', $checked[0]['year'] );
is_same( 'with the country it read', 'US', $checked[0]['country'] );
is_same( 'and the region', 'bd-a', $checked[0]['region'] );
is_same( 'and the label its richer reading chose', 'Kino Lorber', $checked[0]['label'] );
is_same( 'and the barcode it answered for', $barcode, $checked[0]['upc'] );
is_same( 'the row beside it, which named no code, keeps its own year', '1998', $checked[1]['year'] );

$GLOBALS['http']       = array( $answer );
$GLOBALS['http_calls'] = array();
$blind                 = abh_physical_upc_confirmed_rows( array( $barcode_rows[1] ), array( 'title' => 'ABH Meter Barcode', 'year' => 1994 ) );
is_same( 'a row that named no barcode is not looked up at all', 0, count( $GLOBALS['http_calls'] ) );
is_same( 'so it is left exactly as the provider wrote it', '1998', $blind[0]['year'] );
is_same( 'and the answer is still waiting to be asked for', 1, count( $GLOBALS['http'] ) );

$GLOBALS['http'] = $queued;
delete_transient( abh_upcitemdb_cache_key( 'lookup:' . $barcode ) );

echo "\n== physical: the media year beats the theatrical year ==\n";
// A row's year dates the pressing. A provider that repeats the film's own year
// on a format that did not exist yet is echoing the theatrical year back, and
// the film already carries that year, so the row takes an empty year instead.
is_same( 'no Blu-ray shipped before 2006', 2006, abh_edition_format_year_floor( 'blu-ray' ) );
is_same( 'so a 1994 film on Blu-ray cannot be dated 1994', false, abh_edition_year_plausible( '1994', 'blu-ray' ) );
is_same( 'nor on DVD, which arrived in 1997', false, abh_edition_year_plausible( '1994', 'dvd' ) );
is_same( 'a 1994 VHS can carry the film year', true, abh_edition_year_plausible( '1994', 'vhs' ) );
is_same( 'and a 1998 film whose DVD says 1998 can too', true, abh_edition_year_plausible( '1998', 'dvd' ) );
is_same( 'a format with no floor named is trusted', true, abh_edition_year_plausible( '1994', 'other' ) );
$years = abh_claude_edition_media_years(
	array(
		array( 'format' => 'blu-ray', 'year' => '1994', 'label' => 'Kino' ),
		array( 'format' => 'blu-ray', 'year' => '2019', 'label' => 'Kino' ),
		array( 'format' => 'vhs', 'year' => '1994', 'label' => '' ),
		array( 'format' => 'blu-ray', 'year' => '2006', 'label' => '' ),
	),
	array( 'year' => '1994' )
);
is_same( 'the echoed theatrical year is emptied', '', $years[0]['year'] );
is_same( 'an edition that names its own release year keeps it', '2019', $years[1]['year'] );
is_same( 'a tape released in the film year keeps it', '1994', $years[2]['year'] );
is_same( 'a year the format allows is kept', '2006', $years[3]['year'] );
is_same( 'a film whose own year the disc names is untouched', '1998', abh_claude_edition_media_years( array( array( 'format' => 'dvd', 'year' => '1998' ) ), array( 'year' => '1998' ) )[0]['year'] );
// The film's year is one way a wrong year arrives, not the only one: a product
// filed under the film's Japanese year says 1962 for a film the record dates
// 1963, and the format forbids it just the same.
is_same( 'a year the film does not carry but the format forbids is dropped too', '', abh_claude_edition_media_years( array( array( 'format' => 'blu-ray', 'year' => '1962' ) ), array( 'year' => '1963' ) )[0]['year'] );
is_same( 'and the DVD beside it', '', abh_claude_edition_media_years( array( array( 'format' => 'dvd', 'year' => '1962' ) ), array( 'year' => '1963' ) )[0]['year'] );

echo "\n== physical: a database that files a box names the box ==\n";
// A database knows a barcode by the name the studio gave the product, and a box
// is filed under the box's name. King Kong vs. Godzilla's only United States
// Blu-ray is its share of the Criterion Showa set, so the row that carries that
// set's barcode has to say which set it belongs to — and the 1962 in the
// product's own title must not become the disc's year.
$kkvg_facts = array( 'title' => 'King Kong vs. Godzilla', 'year' => '1963' );
is_same( 'a product title loses the shop brackets', 'King Kong Vs Godzilla', abh_disc_product_bare_title( 'King Kong Vs Godzilla [Blu-ray]' ) );
is_same( 'and the trailing format word', 'King Kong Vs Godzilla', abh_disc_product_bare_title( 'King Kong Vs Godzilla Blu-ray' ) );
is_same( 'a box title keeps its own words', 'Godzilla: The Showa-Era Films 1954-1975', abh_disc_product_bare_title( 'Godzilla: The Showa-Era Films  1954-1975 (Criterion Collection)' ) );
is_same( 'the same film in two spellings has one key', abh_disc_title_key( 'King Kong vs. Godzilla' ), abh_disc_title_key( 'King Kong Vs Godzilla' ) );
is_same( 'a set counted in words is counted', 8, abh_disc_disc_count_text( 'Eight-disc set includes' ) );
is_same( 'a single film sold as two discs is not a box', '', abh_disc_set_from_product( 'Godzilla, King of the Monsters! [Blu-ray]', '2-disc special edition', array( 'title' => 'Godzilla' ) ) );

$box_item = array(
	'title'       => 'Godzilla: The Showa-Era Films  1954-1975 (Criterion Collection)',
	'brand'       => 'Image Entertainment',
	'upc'         => '715515236416',
	'category'    => 'Movies & TV > Blu-ray',
	'description' => 'Eight-disc set includes Godzilla, Godzilla Raids Again, King Kong vs. Godzilla, Mothra vs. Godzilla and eleven more. In Japanese with English subtitles.',
);
$box_row = abh_upcitemdb_item_to_fields( $box_item, $kkvg_facts, true );
is_same( 'the box is named by its own title', 'Godzilla: The Showa-Era Films 1954-1975', $box_row['set'] );
is_same( 'the eight discs it counts are read', '8-disc set', $box_row['discs'] );
is_same( 'a box the database does not date keeps no year', '', $box_row['year'] );

$single_item = array(
	'title'       => 'King Kong Vs Godzilla [Blu-ray]',
	'brand'       => 'SDS',
	'upc'         => '025192231612',
	'category'    => 'Movies & TV > Blu-ray',
	'description' => 'King Kong vs. Godzilla (1962), the Japanese cut, restored.',
);
$single_row = abh_upcitemdb_item_to_fields( $single_item, $kkvg_facts, true );
is_same( 'a Blu-ray cannot be dated to the film year its title carries', '', $single_row['year'] );
is_same( 'and the film\'s own pressing names no box', '', $single_row['set'] );

$box_record = abh_upcmdb_record_to_fields(
	array(
		'title'        => 'Godzilla: The Showa-Era Films 1954-1975 (Criterion Collection)',
		'format'       => 'Blu-ray',
		'publisher'    => 'Image Entertainment',
		'release_year' => '1962',
		'upc'          => '715515236416',
		'edition'      => 'Eight-disc set',
	),
	$kkvg_facts
);
is_same( 'the record\'s own year is dropped when the format forbids it', '', $box_record['year'] );
is_same( 'and the record names the same box', 'Godzilla: The Showa-Era Films 1954-1975', $box_record['set'] );

$real_record = abh_upcmdb_record_to_fields(
	array(
		'title'        => 'King Kong Vs Godzilla [Blu-ray]',
		'format'       => 'Blu-ray',
		'publisher'    => 'SDS',
		'release_year' => '2019',
		'upc'          => '025192231612',
	),
	$kkvg_facts
);
is_same( 'an edition that names its own release year keeps it', '2019', $real_record['year'] );
is_same( 'beside no set', '', $real_record['set'] );


$draft_src = $read( 'claude-draft.php' );
is_true( 'the disc search is readable', '' !== $draft_src );
is_true( 'the search prompt asks for the edition year, not the film year', false !== strpos( $draft_src, 'the year this edition was released' ) );
is_true( 'and says an unconfirmed edition year stays empty', false !== strpos( $draft_src, 'takes an empty year rather than the film' ) );
// Both passes hang off the one function every provider row goes through, and the
// year goes first so a confirmed barcode still has the last word.
$provider_leg = $slice( $draft_src, 'function abh_claude_physical_from_provider(' );
is_true( 'the provider leg is found', '' !== $provider_leg );
is_true( 'the provider leg drops a year the format forbids', false !== strpos( $provider_leg, 'abh_claude_edition_media_years(' ) );
is_true( 'and lets the databases answer for the barcodes it named', false !== strpos( $provider_leg, 'abh_physical_upc_confirmed_rows(' ) );
is_true( 'in that order', strpos( $provider_leg, 'abh_claude_edition_media_years(' ) < strpos( $provider_leg, 'abh_physical_upc_confirmed_rows(' ) );

echo "\n== physical: the shelf reads newest first, then the modern format ==\n";
// A year cannot separate two presses of the same film, and a source that dates
// nothing leaves a whole list undecided, so the format decides within a year and
// a row with no year is filed at the earliest year its format could exist. That
// is what keeps a Blu-ray from being listed behind a 1997 LaserDisc: a Blu-ray
// cannot predate 2006, so it is filed above it. A real year still outranks the
// guess: a 1998 tape comes before an undated 4K.
is_same( '4K leads', 0, abh_disc_format_rank( 'uhd' ) );
is_same( 'Blu-ray next', 1, abh_disc_format_rank( 'blu-ray' ) );
is_same( 'then DVD', 2, abh_disc_format_rank( 'dvd' ) );
is_same( 'then VHS', 3, abh_disc_format_rank( 'vhs' ) );
is_same( 'then LaserDisc', 5, abh_disc_format_rank( 'laserdisc' ) );
is_same( 'a label a legacy row stores as its key sorts the same', 1, abh_disc_format_rank( 'Blu-ray' ) );
is_same( 'an unknown format sorts behind them all', 7, abh_disc_format_rank( 'minidisc' ) );
// The filing year a row with no year is given, and the promise it makes: never
// earlier than the year the format first existed, and still in format order.
is_same( 'an undated Blu-ray is filed at the year Blu-rays began', 2006, abh_disc_format_shelf_year( 'blu-ray' ) );
is_same( 'an undated 4K at 2016', 2016, abh_disc_format_shelf_year( 'uhd' ) );
is_same( 'an undated DVD at 1997', 1997, abh_disc_format_shelf_year( 'dvd' ) );
is_same( 'an unknown format has no year to be filed at', 0, abh_disc_format_shelf_year( 'minidisc' ) );
$never_predates = true;
$still_in_order = true;
$previous_year  = PHP_INT_MAX;
foreach ( array_keys( abh_disc_formats() ) as $key ) {
	$floor  = abh_edition_format_year_floor( $key );
	$filed  = abh_disc_format_shelf_year( $key );
	$never_predates = $never_predates && ( $filed < 1 || $filed >= $floor );
	$still_in_order = $still_in_order && $filed < $previous_year;
	$previous_year  = $filed;
}
is_true( 'no undated format is filed before the year it could exist', $never_predates );
is_true( 'and the filing years keep the format order usable', $still_in_order );
$shelf = array(
	array( 'label' => 'vhs 1998', 'year' => '1998', 'format' => 'vhs' ),
	array( 'label' => 'dvd undated', 'year' => '', 'format' => 'dvd' ),
	array( 'label' => 'uhd undated', 'year' => '', 'format' => 'uhd' ),
	array( 'label' => 'bd 2010', 'year' => '2010', 'format' => 'blu-ray' ),
	array( 'label' => 'dvd 2010', 'year' => '2010', 'format' => 'dvd' ),
	array( 'label' => 'ld 1997', 'year' => '1997', 'format' => 'laserdisc' ),
	array( 'label' => 'bd undated', 'year' => '', 'format' => 'blu-ray' ),
	array( 'label' => 'uhd 2023', 'year' => '2023', 'format' => 'uhd' ),
	array( 'label' => 'beta undated', 'year' => '', 'format' => 'betamax' ),
	array( 'label' => 'other 2010', 'year' => '2010', 'format' => 'other' ),
);
$shelf_keys = array();
foreach ( $shelf as $i => $row ) {
	$shelf_keys[] = array( abh_edition_shelf_key( $row, $i + 1 ), $row['label'] );
}
usort(
	$shelf_keys,
	function ( $a, $b ) {
		return abh_edition_shelf_order( $a[0], $b[0] );
	}
);
$shelf_order = array();
foreach ( $shelf_keys as $pair ) {
	$shelf_order[] = $pair[1];
}
is_same(
	'the list reads 2023, then the undated 4K at 2016, then 2010 by format, then an undated Blu-ray above the 1997 LaserDisc, then the tapes',
	array( 'uhd 2023', 'uhd undated', 'bd 2010', 'dvd 2010', 'other 2010', 'bd undated', 'vhs 1998', 'ld 1997', 'dvd undated', 'beta undated' ),
	$shelf_order
);
is_true(
	'an undated Blu-ray reads above a dated 1997 LaserDisc, not behind it',
	abh_edition_shelf_order(
		abh_edition_shelf_key( array( 'year' => '', 'format' => 'blu-ray' ) ),
		abh_edition_shelf_key( array( 'year' => '1997', 'format' => 'laserdisc' ) )
	) < 0
);
is_true(
	'an undated 4K is filed at 2016, so it reads above a 1998 tape',
	abh_edition_shelf_order(
		abh_edition_shelf_key( array( 'year' => '', 'format' => 'uhd' ) ),
		abh_edition_shelf_key( array( 'year' => '1998', 'format' => 'vhs' ) )
	) < 0
);
is_true(
	'a dated row wins the year it shares with an undated one',
	abh_edition_shelf_order(
		abh_edition_shelf_key( array( 'year' => '1997', 'format' => 'dvd' ) ),
		abh_edition_shelf_key( array( 'year' => '', 'format' => 'dvd' ) )
	) < 0
);
is_same( 'what is left of a tie falls to the newest row', 3, abh_edition_shelf_order( array( 2010, 'dvd', 10 ), array( 2010, 'dvd', 13 ) ) );
$grouped = abh_physical_group_editions(
	array(
		array( 'format' => 'dvd', 'year' => '2010', 'label' => 'DVD 2010' ),
		array( 'format' => 'blu-ray', 'year' => '2010', 'label' => 'BD 2010' ),
		array( 'format' => 'uhd', 'year' => '', 'label' => 'UHD undated' ),
		array( 'format' => 'vhs', 'year' => '1998', 'label' => 'Tape 1998' ),
	)
);
is_same( 'the grouped summary keeps the page order', 'UHD undated', $grouped['current'][0]['label'] );
is_same( 'and the same-year pair by format', 'BD 2010', $grouped['current'][1]['label'] );
is_same( 'down to the DVD', 'DVD 2010', $grouped['current'][2]['label'] );
is_same( 'while the tape is summarized rather than listed', array( 'vhs' => 'VHS' ), $grouped['obsolete'] );

echo "\n------------------------------\n";
echo "passed: {$pass}   failed: {$fail}\n";
exit( $fail > 0 ? 1 : 0 );

