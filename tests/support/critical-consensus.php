<?php
/**
 * Check the critics-line reader without a site and without asking Wikipedia.
 *
 * Run from the repo root:
 *
 *   docker run --rm -v "$PWD":/app php:7.4-cli php /app/tests/support/critical-consensus.php
 */
define( 'ABSPATH', '/tmp/fake-wp/' );

function add_action( $tag, $cb = null, $priority = 10, $args = 1 ) { return true; }
function add_filter( $tag, $cb, $priority = 10, $args = 1 ) { return true; }
function apply_filters( $tag, $value, ...$rest ) { return $value; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $t ) { return (string) $t; }
function get_post_meta( $id, $k, $s = false ) { return isset( $GLOBALS['meta'][ $id ][ $k ] ) ? $GLOBALS['meta'][ $id ][ $k ] : ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['meta'][ $id ][ $k ] = $v; return true; }
function is_wp_error( $t ) { return false; }
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$notes = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh/production-notes.php';
$plugin = dirname( __DIR__, 2 ) . '/wp-content/mu-plugins/abh/critical-consensus.php';
require $notes;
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
function is_true( $label, $actual ) {
	is_same( $label, true, (bool) $actual );
}

$quoted = <<<'TXT'
== Plot ==
A man hauls a boat.

== Reception ==
On Rotten Tomatoes the film holds an approval rating of 96% based on 80 reviews. The website's critics consensus reads, "A chillingly effective horror film that never lets up." Metacritic assigned a weighted average of 87.

== Accolades ==
It won a Saturn Award.
TXT;

is_same(
	'the Rotten Tomatoes quote is the line',
	'A chillingly effective horror film that never lets up.',
	abh_critical_consensus_from_article( $quoted )
);

$prose = <<<'TXT'
== Critical reception ==
Roger Ebert called it a masterpiece of mood. Pauline Kael found the last act rushed. Other critics were mixed.

== Box office ==
It made forty million.
TXT;

is_same(
	'unquoted reception prose is not used',
	'',
	abh_critical_consensus_from_article( $prose )
);

$scores = <<<'TXT'
== Reception ==
On Rotten Tomatoes the film holds an approval rating of 12% based on 40 reviews. On Metacritic it has a weighted average of 28.
TXT;

is_same( 'score-only reception is not a consensus', '', abh_critical_consensus_from_article( $scores ) );

$box = <<<'TXT'
== Reception ==
Upon its initial release, Halloween performed well with little advertising, relying mostly on word-of-mouth. Roger Ebert gave the film four stars. He called it a visceral experience.
TXT;

is_same(
	'unquoted box-office framing is not used',
	'',
	abh_critical_consensus_from_article( $box )
);

$rt = <<<'TXT'
== Reception ==
On Rotten Tomatoes the film is certified fresh. Critics called the last hour a slow unravelling of the town's secret.
TXT;

is_same(
	'an unquoted Rotten Tomatoes mention is not used',
	'',
	abh_critical_consensus_from_article( $rt )
);

$long_q = <<<'TXT'
== Reception ==
One paper wrote, "Critics praised the mood of the film in every scene they named and then kept going for another hundred words of scene-by-scene rapture that would overflow the line by itself if a second quote were glued on." Another added, "A second verdict followed at even greater length from every desk in town."
TXT;
$got = abh_critical_consensus_from_article( $long_q );
is_true( 'a second quote is kept when both still fit', false !== strpos( $got, 'second verdict' ) );

$quoted_run = <<<'TXT'
== Reception ==
The Times called it "empty", while another paper felt it was "surprisingly good", noting: "It works if you are in the right mood and the house is dark." Susan Stark branded it a cult film at the time of its second-run bookings downtown.
TXT;
is_same(
	'short quoted fragments are skipped for a real quote',
	'It works if you are in the right mood and the house is dark.',
	abh_critical_consensus_from_article( $quoted_run )
);

$none = "== Plot ==\nHe walks.\n";
is_same( 'no reception section gives nothing', '', abh_critical_consensus_from_article( $none ) );

$bib = <<<'TXT'
== Reception ==
From contemporary reviews, the film was reviewed by a critic credited as "Lor." in Variety who reviewed the film on January 30, 1988. "Lor." stated the film begins like a wornout genre of nerds/peeping toms looming over attractive young women but that the "story takes a more interesting turn with the involvement of the imp." JoBlo.com and Cinema Crazed both wrote favorable reviews of the movie, the latter writing, "It's trash, there's no arguing that, but in the end it's entertaining trash". AllMovie panned the film and gave it one star.
TXT;

is_same(
	'a bibliographic lead is skipped for quoted verdicts',
	"story takes a more interesting turn with the involvement of the imp.\nIt's trash, there's no arguing that, but in the end it's entertaining trash.",
	abh_critical_consensus_from_article( $bib )
);

is_same(
	'each sampled quote is wrapped on its own',
	"\u{201C}story takes a more interesting turn with the involvement of the imp.\u{201D} \u{201C}It's trash, there's no arguing that, but in the end it's entertaining trash.\u{201D}",
	abh_critical_consensus_display( abh_critical_consensus_from_article( $bib ) )
);

is_same(
	'inner doubles become singles inside the Wikipedia wrap',
	"\u{201C}Vincent Canby called the film a 'clear-eyed melodrama' and 'the best teen movie since Over the Edge.'\u{201D}",
	abh_critical_consensus_display( 'Vincent Canby called the film a "clear-eyed melodrama" and "the best teen movie since Over the Edge."' )
);

echo $fail ? "\n{$fail} failed, {$pass} passed\n" : "\n{$pass} passed\n";
exit( $fail ? 1 : 0 );
