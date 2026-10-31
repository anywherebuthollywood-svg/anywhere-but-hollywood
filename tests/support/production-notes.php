<?php
/**
 * Check the production-facts read without a site and without asking anyone.
 *
 * The heading reader, the section walk, the cap, the IMDb id, the hook line, the
 * read-once cache and the AJAX door are all run here against canned article
 * text, and the two prompts and the two panels are read as source and pinned by
 * string — the way tests/support/fact-check.php pins Compose.
 *
 * Standalone rather than an eval-file script, like claude-meter.php: it stubs the
 * handful of WordPress functions the plumbing touches and includes
 * wp-content/mu-plugins/abh/production-notes.php from this working copy, so an
 * edit is checked here rather than on whatever copy happens to be on the site.
 * Nothing in it reaches Wikipedia or Wikidata: wp_remote_get() reads a queue, so
 * the lookup order and the shape of what comes back are both assertable and a
 * source that is down is a queue entry rather than an outage.
 *
 * Run from the repo root (PHP 7.4 is the version the site runs on):
 *
 *   docker run --rm -v "$PWD":/app php:7.4-cli \
 *     php /app/tests/support/production-notes.php
 *
 * Or against a copy somewhere else:
 *
 *   ABH_NOTES_FILE=/path/to/production-notes.php php tests/support/production-notes.php
 *
 * Exits non-zero when an assertion fails, so it can gate a script.
 */

define( 'ABSPATH', '/tmp/fake-wp/' );

$GLOBALS['meta']         = array();
$GLOBALS['actions']      = array();
$GLOBALS['filters']      = array();
$GLOBALS['json']         = null;
$GLOBALS['can_compose']  = true;
$GLOBALS['http']         = array();
$GLOBALS['http_calls']   = array();
$GLOBALS['http_code']    = null;

function add_action( $tag, $cb = null, $priority = 10, $args = 1 ) { $GLOBALS['actions'][ $tag ][] = $cb; return true; }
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

function check_ajax_referer( ...$a ) {}
/**
 * On a site wp_send_json_* ends the request through wp_die(), so a handler that
 * answered keeps no going. The throw is that ending: without it a refused door
 * would carry on and overwrite its own refusal with a success.
 */
class ABH_Json_Done extends Exception {}
function wp_send_json_error( $data = null, $status = 200 ) { $GLOBALS['json'] = array( 'success' => false, 'data' => $data, 'status' => $status ); throw new ABH_Json_Done(); }
function wp_send_json_success( $data = null ) { $GLOBALS['json'] = array( 'success' => true, 'data' => $data, 'status' => 200 ); throw new ABH_Json_Done(); }
function abh_user_can_compose_writeup() { return (bool) $GLOBALS['can_compose']; }

/**
 * Canned source traffic.
 *
 * $GLOBALS['http'] holds queued answers, one per request, so a test can queue
 * the two lookups and the article and know that a fourth call means the read ran
 * again. A queued array with an _error key comes back as a WP_Error, and
 * $GLOBALS['http_code'] fails the next answer once, for the paths that read a
 * status rather than a body.
 */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['http_calls'][] = array( 'url' => $url, 'args' => $args );
	$next                    = array_shift( $GLOBALS['http'] );
	if ( null === $next ) {
		$next = array( '_error' => 'nothing queued' );
	}
	if ( isset( $next['_error'] ) ) {
		return new WP_Error( 'http_request_failed', (string) $next['_error'] );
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

if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }

$plugin = getenv( 'ABH_NOTES_FILE' );
if ( ! $plugin ) {
	$plugin = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh/production-notes.php';
}
if ( ! is_readable( $plugin ) ) {
	fwrite( STDERR, "Cannot read {$plugin}\n" );
	exit( 2 );
}
require $plugin;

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
function has_text( $label, $needle, $haystack ) {
	is_true( $label, false !== strpos( (string) $haystack, $needle ) );
}
function has_not( $label, $needle, $haystack ) {
	is_true( $label, false === strpos( (string) $haystack, $needle ) );
}


/**
 * A film article as prop=extracts&explaintext returns it: headings still marked
 * with equals signs, prose underneath, no markup. Every section the module should
 * take and two it should leave are here, plus the noise a plain extract carries.
 */
$article = <<<'TXT'
Fitzcarraldo is a 1982 West German film directed by Werner Herzog.

== Plot ==
A man hauls a steamship over a mountain in the Amazon.

== Production ==
=== Development ===
Herzog first planned the film with Jason Robards and Mick Jagger in 1979.[citation needed]

=== Casting ===
Robards fell ill and Jagger withdrew, so Klaus Kinski took the lead.

=== Filming ===
The crew hauled a 320-ton steamship over a hill in the Peruvian Amazon.

=== Music (score) ===
Popol Vuh wrote the score.

== Release ==
It opened at the Cannes Film Festival.

== Reception ==
Critics argued about the film for years.
TXT;

echo "\n== headings: the line, its depth, and its parenthetical ==\n";
is_same( 'a level-three heading is read as its name', 'filming', abh_production_notes_heading( '=== Filming ===' ) );
is_same( 'a level-two heading is read as its name', 'production', abh_production_notes_heading( '== Production ==' ) );
is_same( 'a parenthetical is dropped from the match', 'music', abh_production_notes_heading( '=== Music (score) ===' ) );
is_same( 'a heading is matched in any case', 'development', abh_production_notes_heading( '=== DEVELOPMENT ===' ) );
is_same( 'a line of prose is not a heading', '', abh_production_notes_heading( 'A man hauls a steamship over a mountain.' ) );
is_same( 'an unbalanced marker is not a heading', '', abh_production_notes_heading( '=== Filming' ) );
is_same( 'one equals sign is not a heading', '', abh_production_notes_heading( '= Filming =' ) );
is_same( 'a level-two heading is two deep', 2, abh_production_notes_heading_level( '== Production ==' ) );
is_same( 'a level-three heading is three deep', 3, abh_production_notes_heading_level( '=== Home media ===' ) );
is_same( 'a level-four heading is four deep', 4, abh_production_notes_heading_level( '==== Casting ====' ) );
is_same( 'prose has no depth', 0, abh_production_notes_heading_level( 'A man hauls a steamship over a mountain.' ) );

echo "\n== extract: which sections reach the prompt ==\n";
$notes = abh_production_notes_extract( $article );
has_text( 'the development section is kept', 'Herzog first planned the film', $notes );
has_text( 'a subsection under Production is kept at any depth', 'Klaus Kinski took the lead', $notes );
has_text( 'the filming section is kept', '320-ton steamship', $notes );
has_text( 'a parenthetical heading still matches', 'Popol Vuh wrote the score', $notes );
has_text( 'the release section is kept', 'Cannes Film Festival', $notes );
has_not( 'the plot is left where it is', 'hauls a steamship over a mountain in the Amazon', $notes );
has_not( 'the reception is left where it is', 'Critics argued', $notes );
has_not( 'a citation marker is cleaned off', 'citation needed', $notes );
has_not( 'the headings do not travel with the text', '==', $notes );
has_not( 'the sections arrive as one paragraph', "\n", $notes );

echo "\n== extract: a subsection belongs to the section above it ==\n";
// An article that puts its release facts under a subsection and none under the
// section itself: Blood Freak does exactly this, and read as one heading per
// line it gave a draft nothing to open on.
$nested = "== Release ==\n=== Festival run ===\nIt opened at Cannes in 1982.\n\n== Reception ==\nCritics argued.";
has_text( 'a section with no prose of its own still yields its subsection', 'It opened at Cannes in 1982', abh_production_notes_extract( $nested ) );
has_not( 'the section after it still ends the kept one', 'Critics argued', abh_production_notes_extract( $nested ) );
$sibling = "== Production ==\nShot in Miami over five weeks.\n\n== Cast ==\nA man eats turkey.";
has_text( 'a wanted section is kept to its own boundary', 'Shot in Miami over five weeks', abh_production_notes_extract( $sibling ) );
has_not( 'the next section at the same depth is not', 'eats turkey', abh_production_notes_extract( $sibling ) );
$orphan = "== Cast ==\nA man eats turkey.\n\n=== Crew ===\nShot in Miami.";
has_not( 'an unwanted section is not kept', 'eats turkey', abh_production_notes_extract( $orphan ) );
has_not( 'and neither is its subsection', 'Shot in Miami', abh_production_notes_extract( $orphan ) );
$deep = "== Cast ==\nA man eats turkey.\n\n=== Music ===\nPopol Vuh wrote the score.";
has_text( 'a wanted subsection is kept wherever it sits', 'Popol Vuh wrote the score', abh_production_notes_extract( $deep ) );
$nested_deep = "== Production ==\n=== Design ===\nThe turkey head was a papier-mache mask.\n\n==== Paint ====\nIt was painted on set.";
has_text( 'a wanted section carries a deeper subsection', 'papier-mache mask', abh_production_notes_extract( $nested_deep ) );
has_text( 'all the way down', 'painted on set', abh_production_notes_extract( $nested_deep ) );

echo "\n== extract: the disc material a writeup may not use ==\n";
// The writeup rules forbid physical media, disc labels and editions, so a disc
// date is not a fact to hand the draft: it is one the draft has to be told to
// leave out, and one a hook can be built out of by mistake.
$released = "== Release ==\nReleased in Miami in 1972.\n\n=== Home media ===\nThe film was released on DVD by Image Entertainment on September 24, 2002.";
has_text( 'the release prose is kept', 'Released in Miami in 1972', abh_production_notes_extract( $released ) );
has_not( 'the disc subsection is not', 'Image Entertainment', abh_production_notes_extract( $released ) );
$dvd_only = "== Release ==\n=== Home media ===\nThe film was released on DVD by Image Entertainment on September 24, 2002.";
is_same( 'an article with only disc facts gives nothing', '', abh_production_notes_extract( $dvd_only ) );
$top_level_disc = "== Release ==\nThe film was released on DVD by Image Entertainment on September 24, 2002. It opened at the Cannes Film Festival.";
has_text( 'a disc sentence under the release heading itself goes too', 'It opened at the Cannes Film Festival', abh_production_notes_extract( $top_level_disc ) );
has_not( 'and only that sentence goes', 'Image Entertainment', abh_production_notes_extract( $top_level_disc ) );
is_same( 'the first sentence left is the first thing read', 'It opened at the Cannes Film Festival.', abh_production_notes_extract( $top_level_disc ) );
$GLOBALS['meta'][26] = array( 'cf_production_notes' => 'Herzog shot in the Amazon. The film was on VHS from 1983.' );
is_same( 'the disc sentence is dropped from a box too', 'Herzog shot in the Amazon.', abh_production_notes_drop_disc( $GLOBALS['meta'][26]['cf_production_notes'] ) );
// The cap is measured on what survives, so a long disc sentence cannot eat the
// allowance and leave the fact behind it cut in half.
$capped = abh_production_notes_drop_disc( 'The film was released on DVD by Image Entertainment on September 24, 2002. Herzog hauled a boat.' );
is_same( 'the allowance is spent on the facts that survive', 'Herzog hauled a boat.', abh_production_notes_cap( $capped, 30 ) );

echo "\n== extract: what it does with nothing to take ==\n";
is_same( 'no article, no notes', '', abh_production_notes_extract( '' ) );
is_same( 'an article with no production section gives nothing', '', abh_production_notes_extract( "== Plot ==\nA man hauls a boat.\n\n== Reception ==\nCritics argued." ) );
is_same( 'prose before any heading is not taken', '', abh_production_notes_extract( "A man hauls a boat over a mountain.\n\n== Plot ==\nHe does." ) );
$crlf = str_replace( "\n", "\r\n", $article );
is_same( 'a CRLF extract reads the same as an LF one', $notes, abh_production_notes_extract( $crlf ) );

echo "\n== extract: the cap ==\n";
$short = abh_production_notes_extract( $article, 200 );
is_true( 'a capped read is no longer than the cap', strlen( $short ) <= 200 );
is_same( 'a capped read ends on a full stop', '.', substr( $short, -1 ) );
$long = 'The crew hauled a steamship over a hill in the Peruvian Amazon and the shoot ran for four years while the money ran out twice and the insurer withdrew leaving Herzog to finish the film himself with a second boat and a smaller crew than the first attempt had used';
is_true( 'one long sentence is cut to the allowance', strlen( abh_production_notes_extract( "== Filming ==\n" . $long, 80 ) ) <= 80 );
is_same( 'a short read is left alone', 'The crew hauled a 320-ton steamship.', abh_production_notes_cap( 'The crew hauled a 320-ton steamship.', 400 ) );
is_true( 'a cut with no sentence to cut at ends on a whole word', 'elephantine' === abh_production_notes_cap( 'elephantine elephantine elephantine', 18 ) );

/**
 * Queue the three answers a successful lookup takes, in order: the Wikidata
 * search for the IMDb id, the item's sitelinks, and the article's plain text.
 */
function queue_lookup( $title, $text ) {
	$GLOBALS['http'][] = array( 'query' => array( 'search' => array( array( 'title' => 'Q1234' ) ) ) );
	$GLOBALS['http'][] = array( 'entities' => array( 'Q1234' => array( 'sitelinks' => array( 'enwiki' => array( 'title' => $title ) ) ) ) );
	$GLOBALS['http'][] = array( 'query' => array( 'pages' => array( '1234' => array( 'title' => $title, 'extract' => $text ) ) ) );
}

echo "\n== imdb: the id the article is found by ==\n";
$GLOBALS['meta'][7] = array( 'cf_imdb_id' => 'tt0083946' );
is_same( 'a canonical id is kept as it is', 'tt0083946', abh_production_notes_imdb( 7 ) );
$GLOBALS['meta'][8] = array( 'cf_imdb_id' => '0083946' );
is_same( 'a bare number is given its prefix', 'tt0083946', abh_production_notes_imdb( 8 ) );
$GLOBALS['meta'][9] = array( 'cf_imdb_id' => ' TT0083946 ' );
is_same( 'case and padding are normalised', 'tt0083946', abh_production_notes_imdb( 9 ) );
$GLOBALS['meta'][10] = array( 'cf_imdb_id' => 'nm0000123' );
is_same( 'a person id is not a film id', '', abh_production_notes_imdb( 10 ) );
$GLOBALS['meta'][11] = array( 'cf_imdb_id' => 'Fitzcarraldo' );
is_same( 'a title is not an id', '', abh_production_notes_imdb( 11 ) );
is_same( 'a film with no id has none', '', abh_production_notes_imdb( 12 ) );

echo "\n== hook: one fact, the first one ==\n";
$GLOBALS['meta'][20] = array( 'cf_production_notes' => 'The crew hauled a 320-ton steamship over a hill. The shoot took four years.  A third fact sits here.' );
is_same( 'the first sentence is the hook', 'The crew hauled a 320-ton steamship over a hill.', abh_production_notes_hook( 20 ) );
$GLOBALS['meta'][21] = array( 'cf_production_notes' => "The shoot took four years\nand the money ran out twice" );
is_same( 'notes with no full stop are the hook whole, on one line', 'The shoot took four years and the money ran out twice', abh_production_notes_hook( 21 ) );
is_same( 'a film with no notes has no hook', '', abh_production_notes_hook( 22 ) );
$GLOBALS['meta'][23] = array( 'cf_production_notes' => str_repeat( 'elephantine ', 40 ) . '.' );
$hook                  = abh_production_notes_hook( 23 );
is_true( 'a long first sentence is cut to a box worth', strlen( $hook ) <= 400 );
is_same( 'a cut hook ends on a whole word', 'elephantine', substr( $hook, -11 ) );
$GLOBALS['meta'][24] = array( 'cf_production_notes' => 'The film was released on DVD by Image Entertainment on September 24, 2002. Herzog first planned the film with Jason Robards.' );
is_same( 'a disc fact is passed over for the fact behind it', 'Herzog first planned the film with Jason Robards.', abh_production_notes_hook( 24 ) );
$GLOBALS['meta'][25] = array( 'cf_production_notes' => 'The film was released on DVD by Image Entertainment on September 24, 2002. Image re-released it as a part of its "Freak Show Box Set" on February 3, 2004.' );
is_same( 'a box of nothing but disc facts has no hook', '', abh_production_notes_hook( 25 ) );

echo "\n== the read: what it asks for and what it keeps ==\n";
$GLOBALS['http_calls'] = array();
$read                  = abh_production_notes_read( 0 );
is_same( 'no film, no read', 0, count( $GLOBALS['http_calls'] ) );
is_same( 'and no notes', '', $read['notes'] );
$GLOBALS['http_calls'] = array();
$read                  = abh_production_notes_read( 29 );
is_same( 'a film with no IMDb id is not looked up', 0, count( $GLOBALS['http_calls'] ) );
is_true( 'and is still stamped, so it is not asked again', (int) get_post_meta( 29, 'cf_production_notes_at', true ) > 0 );
$GLOBALS['meta'][30] = array( 'cf_imdb_id' => 'tt0083946' );
$GLOBALS['http_calls'] = array();
queue_lookup( 'Fitzcarraldo', $article );
$read = abh_production_notes_read( 30 );
is_true( 'a read that finds the section keeps it', '' !== $read['notes'] );
has_text( 'the article title comes back', 'Fitzcarraldo', $read['title'] );
is_same( 'the source is the article it read', 'https://en.wikipedia.org/wiki/Fitzcarraldo', $read['source'] );
is_same( 'the notes are written to the film', $read['notes'], get_post_meta( 30, 'cf_production_notes', true ) );
is_same( 'the source is written beside them', $read['source'], get_post_meta( 30, 'cf_production_notes_source', true ) );
is_true( 'the read is stamped', (int) get_post_meta( 30, 'cf_production_notes_at', true ) > 0 );
is_same( 'the id it asked about is stamped', 'tt0083946', get_post_meta( 30, 'cf_production_notes_imdb', true ) );
is_same( 'two lookups and an article, and nothing else', 3, count( $GLOBALS['http_calls'] ) );
has_text( 'the item is found by its IMDb statement', 'haswbstatement%3AP345%3Dtt0083946', $GLOBALS['http_calls'][0]['url'] );
has_text( 'the sitelink asked for is the English one', 'sitefilter=enwiki', $GLOBALS['http_calls'][1]['url'] );
has_text( 'the article is asked for as plain text', 'explaintext=1', $GLOBALS['http_calls'][2]['url'] );
has_text( 'the reader names itself, as the policy asks', 'AnywhereButHollywoodBot/1.0', $GLOBALS['http_calls'][0]['args']['headers']['User-Agent'] );
is_same( 'and gives an address to complain to', true, false !== strpos( $GLOBALS['http_calls'][0]['args']['headers']['User-Agent'], '@' ) );


echo "\n== the read: once, and only once ==\n";
$GLOBALS['http_calls'] = array();
is_same( 'a film that has answered is answered from the record', $read['notes'], abh_production_notes( 30 ) );
is_same( 'and nothing is asked again', 0, count( $GLOBALS['http_calls'] ) );
// A film with no IMDb id can never answer, so the retry window is not the thing
// that stops it being asked: the stamp is.
$GLOBALS['http_calls'] = array();
is_same( 'a film with no IMDb id is not looked up', '', abh_production_notes( 29 ) );
is_same( 'so no request goes out', 0, count( $GLOBALS['http_calls'] ) );

// An article that has nothing about the production in it yet is the case the
// retry window is for: the film is stamped, and asked again once it expires.
$GLOBALS['meta'][36]   = array( 'cf_imdb_id' => 'tt0083946' );
$GLOBALS['http_calls'] = array();
queue_lookup( 'Fitzcarraldo', "== Plot ==\nA man hauls a boat.\n\n== Reception ==\nCritics argued." );
is_same( 'an article with no production section gives no notes', '', abh_production_notes( 36 ) );
is_same( 'and that is the two lookups and the article', 3, count( $GLOBALS['http_calls'] ) );
$GLOBALS['http_calls'] = array();
is_same( 'inside the window it is not asked again', '', abh_production_notes( 36 ) );
is_same( 'so no request goes out', 0, count( $GLOBALS['http_calls'] ) );
$GLOBALS['meta'][36]['cf_production_notes_at'] = (string) ( time() - 31 * DAY_IN_SECONDS );
$GLOBALS['http_calls'] = array();
queue_lookup( 'Fitzcarraldo', $article );
has_text( 'past the window it is read again, in case the article grew one', '320-ton steamship', abh_production_notes( 36 ) );
is_same( 'and that is a fresh three requests', 3, count( $GLOBALS['http_calls'] ) );

echo "\n== the read: empty never overwrites what an editor wrote ==\n";
$GLOBALS['meta'][31] = array(
	'cf_imdb_id'               => 'tt0083946',
	'cf_production_notes'      => 'Kinski directed himself in the jungle.',
	'cf_production_notes_at'   => (string) ( time() - 31 * DAY_IN_SECONDS ),
	'cf_production_notes_imdb' => 'tt0083946',
);
queue_lookup( 'Fitzcarraldo', "== Plot ==\nA man hauls a boat.\n\n== Reception ==\nCritics argued." );
$read = abh_production_notes_read( 31 );
is_same( 'a read that finds nothing returns nothing', '', $read['notes'] );
is_same( 'and the box keeps the editor\'s sentence', 'Kinski directed himself in the jungle.', get_post_meta( 31, 'cf_production_notes', true ) );
is_same( 'the drafting path hands back the editor\'s sentence too', 'Kinski directed himself in the jungle.', abh_production_notes( 31 ) );

echo "\n== the read: a corrected id is a new question, a locked box is not ==";
$GLOBALS['meta'][32] = array(
	'cf_imdb_id'               => 'tt2222222',
	'cf_production_notes'      => 'A fact read for the wrong film.',
	'cf_production_notes_at'   => (string) time(),
	'cf_production_notes_imdb' => 'tt1111111',
);
queue_lookup( 'Fitzcarraldo', $article );
$notes = abh_production_notes( 32 );
has_text( 'the new id is read straight away', '320-ton steamship', $notes );
is_same( 'and the id it answered for moves with it', 'tt2222222', get_post_meta( 32, 'cf_production_notes_imdb', true ) );

// A field an editor corrected by hand is locked by the Compose save, and a
// locked box is theirs: the automatic read leaves it alone even when the film
// has an article it could read, and even past the retry window.
$GLOBALS['meta'][37] = array(
	'cf_imdb_id'               => 'tt0083946',
	'cf_production_notes'      => 'Herzog read the boat story to Kinski over dinner.',
	'cf_production_notes_at'   => (string) ( time() - 400 * DAY_IN_SECONDS ),
	'cf_production_notes_imdb' => 'tt0083946',
	'abh_film_fact_locks'      => array( 'cf_movie_name', 'cf_production_notes' ),
);
$GLOBALS['http_calls'] = array();
is_same( 'a locked box is handed back as it stands', 'Herzog read the boat story to Kinski over dinner.', abh_production_notes( 37 ) );
is_same( 'and nothing is asked of the source', 0, count( $GLOBALS['http_calls'] ) );
queue_lookup( 'Fitzcarraldo', $article );
has_text( 'the button in Compose still reads, because it asks by name', '320-ton steamship', abh_production_notes( 37, true ) );

echo "\n== the read: a source that is down is not asked again ==\n";
$GLOBALS['meta'][33] = array( 'cf_imdb_id' => 'tt0083946' );
$GLOBALS['http'][]   = array( '_error' => 'timed out' );
is_same( 'a failed lookup gives no notes', '', abh_production_notes( 33 ) );
is_true( 'but is stamped', (int) get_post_meta( 33, 'cf_production_notes_at', true ) > 0 );
is_same( 'so the next draft does not wait on it', '', abh_production_notes( 33 ) );

echo "\n== the door: who may ask, and what comes back ==\n";
/**
 * Post the door and read the answer it ended on, the way the admin-ajax request
 * does: the throw is the handler's ending, not a failure of the call.
 */
function door( $movie_id, $can_compose = true ) {
	$GLOBALS['json']        = null;
	$GLOBALS['can_compose'] = $can_compose;
	$_POST                  = array( 'nonce' => 'x', 'movie_id' => $movie_id );
	try {
		abh_ajax_production_notes_read();
	} catch ( ABH_Json_Done $e ) {
		// The handler answered, exactly as wp_send_json does on a site.
	}
	return $GLOBALS['json'];
}

$json = door( 30, false );
is_same( 'a reader without the capability is refused', false, $json['success'] );
is_same( 'with a 403', 403, $json['status'] );
$json = door( 0 );
is_same( 'a request with no film is refused', false, $json['success'] );
is_same( 'with a 400', 400, $json['status'] );

queue_lookup( 'Fitzcarraldo', $article );
$json = door( 30 );
is_same( 'a read answers with the notes', true, $json['success'] );
has_text( 'the notes are in the answer', '320-ton steamship', $json['data']['notes'] );
is_same( 'the source is in the answer', 'https://en.wikipedia.org/wiki/Fitzcarraldo', $json['data']['source'] );
is_same( 'the hook is the first fact in them', 'Herzog first planned the film with Jason Robards and Mick Jagger in 1979.', $json['data']['hook'] );
has_text( 'and the message says where the next draft opens', 'The next draft opens on them.', $json['data']['message'] );

$json = door( 34 );
has_text( 'a film with no IMDb id is told so', 'no IMDb id', $json['data']['message'] );
is_same( 'and its hook is empty, so the button has nothing to write', '', $json['data']['hook'] );

// The box an editor filled by hand on a film with no article: the read finds
// nothing, and the hook still comes from what the box holds.
$GLOBALS['meta'][35] = array( 'cf_production_notes' => 'Kinski directed himself in the jungle. The shoot took four years.' );
$json                = door( 35 );
is_same( 'a read of a film with no article finds nothing', '', $json['data']['notes'] );
is_same( 'and the hook is the first fact in the box', 'Kinski directed himself in the jungle.', $json['data']['hook'] );


echo "\n== the wiring: the record, the prompt, and the two screens ==\n";
$root   = dirname( __DIR__, 2 );
$draft  = (string) file_get_contents( $root . '/wp-content/mu-plugins/abh/claude-draft.php' );
$compose = (string) file_get_contents( $root . '/wp-content/mu-plugins/abh/writeup-compose.php' );
$edit   = (string) file_get_contents( $root . '/wp-content/mu-plugins/abh/editorial.php' );
$site   = (string) file_get_contents( $root . '/wp-content/mu-plugins/abh-site.php' );

is_true(
	'the module is loaded before the drafting path that calls it',
	strpos( $site, 'abh/production-notes.php' ) < strpos( $site, 'abh/claude-draft.php' )
);
has_text( 'the facts collection carries the notes', "'cf_production_notes'     => get_post_meta( \$movie_id, 'cf_production_notes', true ),", $draft );
is_true(
	'the production facts are labelled above the plot beats',
	strpos( $draft, "'notes'          => 'Production facts'," ) < strpos( $draft, "'plot'           => 'Plot facts'," )
);
is_true(
	'the read happens before the facts are collected',
	strpos( $draft, 'abh_production_notes( $movie_id );' ) < strpos( $draft, 'abh_claude_facts_from_movie( $movie_id );' )
);
has_text(
	'the hook rule tells the draft to open on a production fact first',
	'When the record carries them, one of those is the hook, and the first paragraph opens on it rather than on the story.',
	$draft
);

has_text( 'Compose has a field for the notes', "'cf_production_notes'     => array(", $compose );
has_text( 'the field saves through the film-fact whitelist', "\$key === 'cf_production_notes' ) {", $compose );
has_text( 'Compose can read them on request', 'id="abh_notes_read"', $compose );
has_text( 'Compose can put one in the Angle box', 'id="abh_notes_hook"', $compose );
has_text( 'and the button calls the door', '"abh_production_notes_read"', $compose );
has_text( 'Editorial shows what the draft opens on', 'What this draft opens on', $edit );
has_text( 'Editorial can put one in the Angle box too', 'id="abh_editorial_hook"', $edit );

echo "\npassed: {$pass}   failed: {$fail}\n";
exit( $fail > 0 ? 1 : 0 );

