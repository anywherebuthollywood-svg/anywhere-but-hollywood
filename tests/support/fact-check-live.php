<?php
/**
 * Check the fact check against the live site: the real options, the real AJAX
 * door, the real meter, and the real request the provider would receive.
 *
 * The provider is never called. `pre_http_request` answers for it, so the body
 * the plugin built is captured and read back, and the reply it would have got is
 * handed to it. Nothing is spent, and no key is ever printed.
 *
 * The switch, the provider, both key slots, the model, the meter, and the record
 * a check leaves on the film it judged are snapshotted before the run and put
 * back exactly as they were found, including the ones that did not exist yet, so
 * a local site comes out unchanged.
 *
 * Unlike tests/support/fact-check.php, which stubs WordPress out and needs no
 * site, this one needs a running one:
 *
 *   docker cp tests/support/fact-check-live.php devkinsta_fpm:/tmp/
 *   docker exec -u www-data -w /www/kinsta/public/anywherebuthollywood \
 *     devkinsta_fpm wp eval-file /tmp/fact-check-live.php
 *
 * The browser half (tests/fact-check.spec.js) drives the two buttons; this is
 * where the door, the key hygiene and the meter are pinned. Actions it calls:
 *
 *   ABH_TEST_ACTION=ensure    turn the check on with a local-only key
 *   ABH_TEST_ACTION=cleanup   put the settings back as they were found
 *
 * Run it after anything that touches the check, the providers, or the meter.
 */

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'abh_ajax_claude_fact_check' ) ) {
	echo "run this under `wp eval-file` on the site\n";
	exit( 2 );
}

/**
 * wp_send_json only sets a status header while the headers are unsent, and a
 * WP-CLI run has sent nothing at this point, so everything this script says is
 * buffered until the end. Buffering is what lets the statuses be read at all:
 * one echo above the first request and every answer would look like a 200.
 */
ob_start();

$GLOBALS['fc_live'] = array( 'pass' => 0, 'fail' => 0 );

function fc_yes( $label, $cond ) {
	if ( $cond ) {
		$GLOBALS['fc_live']['pass']++;
		echo "  ok   {$label}\n";
		return;
	}
	$GLOBALS['fc_live']['fail']++;
	echo "  FAIL {$label}\n";
}

function fc_json( $payload ) {
	echo "\nABH_JSON:" . wp_json_encode( $payload ) . "\n";
}

/** The options this run moves, and the meter it adds a row to. */
function fc_option_names() {
	return array( 'abh_claude_fact_check', 'abh_fact_check_provider', 'abh_deepseek_api_key', 'abh_deepseek_model', 'abh_anthropic_api_key' );
}

/** A shape-valid local key. It never leaves this machine, the provider is not called. */
function fc_test_key() {
	return 'sk-abhplayfactcheck';
}

/**
 * The same, for the drafting slot, which is a different shape: the re-draft
 * button is built behind the drafting gate, so the spec needs that gate open.
 * This string matches the shape the plugin accepts and nothing is ever sent to
 * Anthropic with it, because the spec answers the drafting call in the browser.
 */
function fc_redraft_key() {
	return 'sk-ant-abhplayredraft';
}

function fc_snapshot( $names ) {
	$snap = array();
	foreach ( $names as $name ) {
		$snap[ $name ] = get_option( $name, null );
	}
	return $snap;
}

function fc_restore( $snap ) {
	foreach ( $snap as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
			continue;
		}
		update_option( $name, $value, false );
	}
}

function fc_snapshot_option() {
	return 'abh_fact_check_test_snapshot';
}

/**
 * The film-side half of a run. A check through this harness is a real check
 * against a real film, and the door now records one on the film it judged, so
 * the film is part of what has to come out of the run as it went in: the five
 * keys that record is made of, the three the source receipt adds, and the
 * writeup itself, which the check promises never to touch.
 */
function fc_meta_names() {
	return array( 'abh_fact_check_at', 'abh_fact_check_provider', 'abh_fact_check_findings', 'abh_fact_check_fields', 'abh_fact_check_text_hash', 'abh_writeup_sources', 'abh_writeup_sources_at', 'abh_writeup_sources_provider', 'abh_editorial' );
}

function fc_meta_now( $movie, $name ) {
	return metadata_exists( 'post', $movie, $name ) ? get_post_meta( $movie, $name, true ) : null;
}

function fc_snapshot_meta( $movie ) {
	$snap = array();
	foreach ( fc_meta_names() as $name ) {
		$snap[ $name ] = fc_meta_now( $movie, $name );
	}
	return $snap;
}

function fc_restore_meta( $movie, $snap ) {
	foreach ( $snap as $name => $value ) {
		if ( null === $value ) {
			delete_post_meta( $movie, $name );
			continue;
		}
		update_post_meta( $movie, $name, $value );
	}
}

function fc_meta_matches( $movie, $snap ) {
	foreach ( $snap as $name => $value ) {
		if ( (string) maybe_serialize( $value ) !== (string) maybe_serialize( fc_meta_now( $movie, $name ) ) ) {
			return false;
		}
	}
	return true;
}

/** A published film the check can be pointed at: a TMDB slug with a synopsis. */
function fc_movie() {
	foreach ( get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	) as $id ) {
		$id = (int) $id;
		if ( preg_match( '/^[0-9]+$/', (string) get_post_field( 'post_name', $id ) )
			&& (string) get_post_meta( $id, 'cf_overview', true ) !== '' ) {
			return $id;
		}
	}
	return 0;
}

function fc_movie_json() {
	$movie = fc_movie();
	if ( ! $movie ) {
		return null;
	}
	return array(
		'id'      => $movie,
		'tmdb_id' => (string) get_post_field( 'post_name', $movie ),
		'title'   => (string) get_the_title( $movie ),
	);
}

/**
 * A published film that is holding a writeup. The record's on-file half can only
 * be exercised against text that is really on a film, read through the same
 * abh_movie_editorial() both panels fill their box through, so this is the film
 * that half is checked on. `$public = true` reads the text past the capability
 * check the reader does for the site's own visitors.
 */
function fc_movie_holding_writeup() {
	foreach ( get_posts(
		array(
			'post_type'      => 'movie',
			'post_status'    => 'publish',
			'posts_per_page' => 30,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'DESC',
		)
	) as $id ) {
		$id = (int) $id;
		if ( '' !== (string) abh_movie_editorial( $id, true ) ) {
			return $id;
		}
	}
	return 0;
}

$action = getenv( 'ABH_TEST_ACTION' ) ? (string) getenv( 'ABH_TEST_ACTION' ) : 'check';

// A key that is already this fixture's own placeholder is the fingerprint of a
// run that never reached its cleanup: the slot no longer holds the site's own
// key, so there is nothing real to snapshot and the run should say so.
$fc_stale = (string) get_option( 'abh_anthropic_api_key', '' ) === fc_redraft_key()
	|| (string) get_option( 'abh_deepseek_api_key', '' ) === fc_test_key();

if ( 'ensure' === $action || 'cleanup' === $action ) {
	if ( 'ensure' === $action ) {
		// Snapshot only what was there before the first `ensure`. A run that
		// is interrupted leaves the snapshot behind, and a second `ensure` that
		// snapshotted again would record this run's placeholder as the site's
		// own key and put it back for good when the cleanup finally ran.
		if ( ! is_array( get_option( fc_snapshot_option(), null ) ) ) {
			update_option( fc_snapshot_option(), fc_snapshot( fc_option_names() ), false );
		}
		update_option( 'abh_claude_fact_check', '1', false );
		update_option( 'abh_fact_check_provider', 'deepseek', false );
		update_option( 'abh_deepseek_api_key', fc_test_key(), false );
		// The drafting slot too, so the panel that offers a re-draft is on the
		// page for the spec to drive. It is a local-only shape-valid string and
		// the spec answers the drafting call in the browser, so nothing is spent
		// and no provider is reached. fc_restore puts the slot back, which is
		// why it is in the list of options this run moves.
		update_option( 'abh_anthropic_api_key', fc_redraft_key(), false );
	} else {
		$snap = get_option( fc_snapshot_option(), null );
		if ( is_array( $snap ) ) {
			fc_restore( $snap );
		}
		delete_option( fc_snapshot_option() );
	}
	fc_json(
		array(
			'ok'       => true,
			'ready'    => abh_claude_fact_check_ready(),
			'provider' => abh_claude_provider_label( abh_fact_check_provider() ),
			// True when the site was already carrying this fixture's placeholder
			// before the run, which is the fingerprint of a cleanup that never ran.
			'stale_key' => $fc_stale,
			'movie'    => fc_movie_json(),
		)
	);
	ob_end_flush();
	return;
}

$movie = fc_movie();
if ( ! $movie ) {
	echo "no published film with a synopsis found on this site\n";
	exit( 2 );
}
$tmdb = (string) get_post_field( 'post_name', $movie );
echo "film {$movie} (tmdb {$tmdb}) " . get_the_title( $movie ) . "\n";

$admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
$admin  = $admins ? (int) $admins[0] : 0;
echo "composer user {$admin}\n";

// wp_send_json ends the request by design; catch that instead of exiting, and
// note the status it set on the way out. wp_doing_ajax true because
// wp_send_json only routes through wp_die() on an ajax request, it otherwise
// calls die() outright, which nothing can intercept.
$GLOBALS['fc_status'] = 0;
add_filter( 'wp_doing_ajax', '__return_true' );
add_filter(
	'status_header',
	function ( $status_header, $code ) {
		$GLOBALS['fc_status'] = (int) $code;
		return $status_header;
	},
	10,
	2
);
$fc_stop = function () {
	return function () {
		throw new RuntimeException( 'wp_die' );
	};
};
add_filter( 'wp_die_handler', $fc_stop, PHP_INT_MAX );
add_filter( 'wp_die_ajax_handler', $fc_stop, PHP_INT_MAX );

// The provider, answered rather than called. A queued answer is used when there
// is one, so a paused turn can be resumed in the next round.
$GLOBALS['fc_sent']    = array();
$GLOBALS['fc_answers'] = array();

function fc_reply( $code, $body ) {
	return array(
		'headers'  => array(),
		'body'     => wp_json_encode( $body ),
		'response' => array(
			'code'    => (int) $code,
			'message' => 200 === (int) $code ? 'OK' : 'Error',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

function fc_search_reply( $text, $searches = 3, $pages = null ) {
	$pages = is_array( $pages ) ? $pages : array(
		array( 'url' => 'https://en.wikipedia.org/wiki/Gymkata', 'title' => 'Gymkata - Wikipedia' ),
		array( 'url' => 'https://www.imdb.com/title/tt0089243/', 'title' => 'Gymkata (1985) - IMDb' ),
	);
	$content = array();
	if ( $pages ) {
		$results = array();
		foreach ( $pages as $page ) {
			$results[] = array(
				'type'  => 'web_search_result',
				'url'   => $page['url'],
				'title' => $page['title'],
			);
		}
		$content[] = array(
			'type'        => 'web_search_tool_result',
			'tool_use_id' => 'srvtoolu_fc_live',
			'content'     => $results,
		);
	}
	$content[] = array(
		'type' => 'text',
		'text' => $text,
	);
	return fc_reply(
		200,
		array(
			'id'          => 'msg_fc_live',
			'type'        => 'message',
			'role'        => 'assistant',
			'stop_reason' => 'end_turn',
			'content'     => $content,
			'usage'       => array(
				'input_tokens'    => 640,
				'output_tokens'   => 74,
				'server_tool_use' => array( 'web_search_requests' => (int) $searches ),
			),
		)
	);
}

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$GLOBALS['fc_sent'][] = array(
			'url'  => $url,
			'args' => $args,
			'body' => json_decode( (string) $args['body'], true ),
		);
		if ( $GLOBALS['fc_answers'] ) {
			return array_shift( $GLOBALS['fc_answers'] );
		}
		return fc_search_reply( 'No factual problems found.' );
	},
	10,
	3
);

$draft = 'The film was shot in Yugoslavia at Jadran Film, and its star was a gold medal gymnast.';
$facts = abh_claude_collect_facts(
	array(
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
	)
);
$facts = is_array( $facts ) ? $facts : array();

/**
 * One request through the real door: a real nonce, the real handler, the real
 * capability check, the real meter. The answer is caught rather than dying.
 */
function fc_nonce( $user ) {
	wp_set_current_user( (int) $user );
	return wp_create_nonce( 'abh_claude_draft' );
}

$call = function ( $post, $user ) {
	wp_set_current_user( (int) $user );
	$_POST                = $post;
	$_REQUEST             = $post;
	$GLOBALS['fc_sent']   = array();
	$GLOBALS['fc_status'] = 0;
	ob_start();
	try {
		abh_ajax_claude_fact_check();
	} catch ( \Throwable $e ) {
		// expected: the response was echoed before the die
	}
	$raw    = (string) ob_get_clean();
	$status = $GLOBALS['fc_status'] ? $GLOBALS['fc_status'] : 200;
	return array(
		'status' => (int) $status,
		'json'   => json_decode( $raw, true ),
		'sent'   => $GLOBALS['fc_sent'],
	);
};

$meter_option = 'abh_claude_usage';
$snapshot     = fc_snapshot( fc_option_names() );
$meter_before = get_option( $meter_option, null );
$meta_before  = fc_snapshot_meta( $movie );

update_option( 'abh_claude_fact_check', '1', false );
update_option( 'abh_fact_check_provider', 'deepseek', false );
update_option( 'abh_deepseek_api_key', fc_test_key(), false );

echo "\n== the door on this site ==\n";
fc_yes( 'the check is registered for signed-in callers', false !== has_action( 'wp_ajax_abh_claude_fact_check' ) );
fc_yes( 'and has no door of its own for visitors', false === has_action( 'wp_ajax_nopriv_abh_claude_fact_check' ) );
fc_yes( 'the check is ready once the switch is on and a key is saved', abh_claude_fact_check_ready() );

// Key hygiene, against the live options: an Anthropic key pasted into the
// DeepSeek slot would travel to the wrong host, so it is refused at the door.
update_option( 'abh_deepseek_api_key', 'sk-ant-api03-wrong-slot', false );
fc_yes( 'an Anthropic key pasted into the DeepSeek slot is refused', '' === abh_deepseek_api_key() );
fc_yes( 'and the check reads as not ready for it', ! abh_claude_fact_check_ready() );
update_option( 'abh_deepseek_api_key', fc_test_key(), false );
fc_yes( 'the DeepSeek slot keeps a DeepSeek key', fc_test_key() === abh_deepseek_api_key() );

echo "\n== a caller who may not check ==\n";
$out = $call(
	array(
		'nonce'    => fc_nonce( 0 ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	0
);
fc_yes( 'a signed-out caller is refused with a 403', 403 === $out['status'] );
fc_yes( 'and told why', 'You do not have permission to check writeups.' === $out['json']['data']['message'] );
fc_yes( 'with nothing sent to any provider', array() === $out['sent'] );

echo "\n== a composer who has not pasted anything ==\n";
$out = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => '   ',
	),
	$admin
);
fc_yes( 'an empty box is a 400', 400 === $out['status'] );
fc_yes( 'with the paste hint', 'Draft or paste a writeup first, then check it.' === $out['json']['data']['message'] );
fc_yes( 'and nothing was spent on it', array() === $out['sent'] );



echo "\n== a check that runs ==\n";
$GLOBALS['fc_answers'] = array();
$out                   = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
fc_yes( 'the composer gets an answer', true === $out['json']['success'] );
fc_yes( 'as a 200', 200 === $out['status'] );
fc_yes( 'carrying the report', 'No factual problems found.' === $out['json']['data']['report'] );
fc_yes( 'and the provider that answered', 'DeepSeek' === $out['json']['data']['provider'] );
// A clean report says nothing was found, so the panel is told how long the door
// was out: without it an answer that came back clean reads as no answer at all.
fc_yes(
	'and the wall clock the door took',
	isset( $out['json']['data']['seconds'] ) && (int) $out['json']['data']['seconds'] >= 1
);

// The check leaves a record on the film it judged, and nothing else. The record
// is what both panels read back under the writeup box, and the writeup itself
// comes out of the run untouched, which is the promise that makes this safe to
// run on a draft someone is still typing. The film goes back as it was found at
// the end, with the options.
fc_yes( 'the check left a record on the film', (int) get_post_meta( $movie, 'abh_fact_check_at', true ) > 0 );
fc_yes( 'naming the provider that ran it', 'deepseek' === (string) get_post_meta( $movie, 'abh_fact_check_provider', true ) );
fc_yes( 'tied by hash to the draft it read', md5( trim( $draft ) ) === (string) get_post_meta( $movie, 'abh_fact_check_text_hash', true ) );
fc_yes( 'a clean report recorded as no claims flagged', '0' === (string) get_post_meta( $movie, 'abh_fact_check_findings', true ) );
fc_yes(
	'and the facts the check was shown are the ones the film has',
	implode( ',', abh_claude_fact_check_shown( $facts ) ) === (string) get_post_meta( $movie, 'abh_fact_check_fields', true )
);
fc_yes(
	'and the line the panels show is that record read back',
	abh_claude_fact_check_note( $movie ) === (string) $out['json']['data']['checked']
);
// Whether that line says the check covers the writeup on file is a question
// about the text the film is holding, read the way the panels read it, against
// the text the check was shown. It has to agree with the live writeup, or the
// line is telling an editor something the box below it contradicts.
fc_yes(
	'and it says whether the text it read is the writeup on file',
	( false !== strpos( (string) $out['json']['data']['checked'], 'covers the writeup on the film' ) )
		=== ( trim( abh_movie_editorial( $movie ) ) === trim( $draft ) )
);
fc_yes(
	'with the writeup itself exactly what it was',
	(string) fc_meta_now( $movie, 'abh_editorial' ) === (string) $meta_before['abh_editorial']
);

// The pages the check read are kept on the film it judged, with the check that
// read them: the receipt both panels show under the record line. The pages come
// from the search's own result block and nowhere from the model's prose — see
// docs/writeup-sources.md. This answer carries no Source support list, so the
// record keeps the search's order; a check that ranks its pages is ordered
// first-hand first, then by what each page carried.
$stored = abh_writeup_sources_record( $movie );
$rows   = isset( $stored['sources'] ) ? $stored['sources'] : array();
fc_yes( 'the pages the search read are kept on the film', 2 === count( $rows ) );
fc_yes( 'in the order the search returned them when the check ranked none', isset( $rows[0]['url'] ) && 'https://en.wikipedia.org/wiki/Gymkata' === $rows[0]['url'] );
fc_yes( 'with the title and host they came with', isset( $rows[0]['title'] ) && 'Gymkata - Wikipedia' === $rows[0]['title'] && 'en.wikipedia.org' === $rows[0]['host'] );
fc_yes( 'naming the provider that ran the check and when', 'deepseek' === $stored['provider'] && $stored['at'] > 0 );
fc_yes(
	'and the line names the count and the check that read them',
	0 === strpos( abh_writeup_sources_note( $stored ), 'The 2 pages the check on ' )
);
// The panels do not build the receipt, so the door hands it back laid out.
fc_yes(
	'and the door sends the receipt back for the panels',
	false !== strpos( (string) $out['json']['data']['sources_html'], 'https://en.wikipedia.org/wiki/Gymkata' )
		&& false !== strpos( (string) $out['json']['data']['sources_html'], 'Gymkata - Wikipedia' )
		&& false !== strpos( (string) $out['json']['data']['sources_html'], 'not citations for the writeup' )
);
// The same rows are what a reader gets: the film page prints them through the
// same builder, collapsed under a heading that names them, and stops there — no
// dated line, no provider. This is read back through the real reader on the real
// film, so the published block and the panel receipt cannot drift apart.
$published = abh_writeup_sources_published_html( $movie );
fc_yes(
	'and the film page carries the same pages, closed, under the sources heading',
	0 === strpos( $published, '<details class="movie-writeup-sources"><summary>Sources</summary><ul><li>' )
		&& false !== strpos( $published, 'https://en.wikipedia.org/wiki/Gymkata' )
		&& false === strpos( $published, 'with DeepSeek' )
		&& false === strpos( $published, 'pages the check on' )
);

$sent = $out['sent'] ? $out['sent'][0] : array();
$body = isset( $sent['body'] ) && is_array( $sent['body'] ) ? $sent['body'] : array();
$head = isset( $sent['args']['headers'] ) ? $sent['args']['headers'] : array();
$turn = isset( $body['messages'][0]['content'] ) ? (string) $body['messages'][0]['content'] : '';
fc_yes(
	'one request went out, to DeepSeek',
	1 === count( $out['sent'] ) && 'https://api.deepseek.com/anthropic/v1/messages' === $sent['url']
);
fc_yes( 'with the DeepSeek key, not the Anthropic one', fc_test_key() === (string) $head['x-api-key'] );
fc_yes( 'and no Anthropic workspace header, this is not Anthropic', ! isset( $head['anthropic-workspace-id'] ) );
fc_yes( 'the Anthropic version header it expects either way', '2023-06-01' === (string) $head['anthropic-version'] );
fc_yes( 'two minutes for a turn that searches', 120 === (int) $sent['args']['timeout'] );
fc_yes( 'the DeepSeek model the settings name', abh_deepseek_model() === (string) $body['model'] );
fc_yes( 'ten searches at most, the measured ceiling', 10 === (int) $body['tools'][0]['max_uses'] );
fc_yes( 'the documented thinking switch', array( 'type' => 'enabled' ) === $body['thinking'] );
fc_yes( 'and no output_config, that is Anthropic only', ! isset( $body['output_config'] ) );
fc_yes( 'the system turn is the check prompt', $body['system'] === abh_claude_fact_check_messages( $facts, $draft )['system'] );
fc_yes( 'the draft is in the user turn', false !== strpos( $turn, $draft ) );
fc_yes( 'with the film facts from the live post', false !== strpos( $turn, (string) get_the_title( $movie ) ) );

echo "\n== the meter on the site ==\n";
$meter_after  = get_option( $meter_option, null );
$row_after    = isset( $meter_after['surfaces']['fact check'] ) ? $meter_after['surfaces']['fact check'] : array();
$row_before   = isset( $meter_before['surfaces']['fact check'] ) ? $meter_before['surfaces']['fact check'] : array();
$calls_before = isset( $row_before['calls'] ) ? (int) $row_before['calls'] : 0;
$recent       = isset( $meter_after['recent'][0] ) ? $meter_after['recent'][0] : array();
fc_yes( 'the check is metered under its own surface', isset( $row_after['calls'] ) );
fc_yes( 'one call more than the site had before', $calls_before + 1 === (int) $row_after['calls'] );
fc_yes(
	'the newest row is this check, under the model that answered',
	'fact check' === $recent['surface'] && abh_deepseek_model() === $recent['model']
);
fc_yes( 'with every search counted', 3 === (int) $recent['searches'] );
fc_yes( 'and the tokens', 640 === (int) $recent['input'] && 74 === (int) $recent['output'] );
fc_yes( 'the model row was written as well', isset( $meter_after['models'][ abh_deepseek_model() ] ) );

echo "\n== a provider that refuses ==\n";
$GLOBALS['fc_answers'] = array( fc_reply( 500, array( 'error' => array( 'message' => 'rate limited' ) ) ) );
$out                   = $call(
	array(
		'nonce'   => fc_nonce( $admin ),
		'mode'    => 'manual',
		'title'   => 'A Typed Title',
		'writeup' => $draft,
	),
	$admin
);
fc_yes( 'a refusal is a 502, not a report', 502 === $out['status'] );
fc_yes( 'and the provider message reaches the editor', 'rate limited' === $out['json']['data']['message'] );
fc_yes( 'a call that failed adds nothing to the meter', get_option( $meter_option, null ) === $meter_after );

echo "\n== a provider with no key on this site ==\n";
update_option( 'abh_deepseek_api_key', 'sk-ant-api03-wrong-slot', false );
$out = $call(
	array(
		'nonce'   => fc_nonce( $admin ),
		'mode'    => 'manual',
		'title'   => 'A Typed Title',
		'writeup' => $draft,
	),
	$admin
);
fc_yes( 'with no usable key the code is the key one', 400 === $out['status'] );
fc_yes( 'and the hint names DeepSeek', 'Add a DeepSeek API key under Settings → Writeup drafts.' === $out['json']['data']['message'] );
fc_yes( 'nothing was sent for it', array() === $out['sent'] );
update_option( 'abh_deepseek_api_key', fc_test_key(), false );

echo "\n== the switch, off ==\n";
update_option( 'abh_claude_fact_check', '0', false );
$out = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
fc_yes( 'switched off, the door says so', 400 === $out['status'] );
fc_yes(
	'and points at the settings screen',
	'Fact checking is off. Turn it on under Settings → Writeup drafts.' === $out['json']['data']['message']
);
fc_yes( 'with nothing spent on it', array() === $out['sent'] );
update_option( 'abh_claude_fact_check', '1', false );



echo "\n== a paused search turn is finished rather than reported ==\n";
$GLOBALS['fc_answers'] = array(
	fc_reply(
		200,
		array(
			'id'          => 'msg_fc_pause',
			'type'        => 'message',
			'role'        => 'assistant',
			'stop_reason' => 'pause_turn',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => 'Checking the credits.',
				),
			),
			'usage'       => array(
				'input_tokens'    => 500,
				'output_tokens'   => 20,
				'server_tool_use' => array( 'web_search_requests' => 2 ),
			),
		)
	),
	fc_search_reply( 'Shot in Yugoslavia is unconfirmed - no source found.', 4 ),
);
$out    = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
$second = isset( $out['sent'][1]['body']['messages'] ) ? $out['sent'][1]['body']['messages'] : array();
$last   = $second ? end( $second ) : array();
fc_yes( 'the pause is resumed, not handed back as a report', true === $out['json']['success'] );
fc_yes( 'so two calls went out', 2 === count( $out['sent'] ) );
fc_yes(
	'and the second carries the assistant turn back, verbatim',
	isset( $last['role'], $last['content'][0]['text'] )
		&& 'assistant' === $last['role']
		&& 'Checking the credits.' === $last['content'][0]['text']
);
$row_paused = get_option( $meter_option, null );
$row_paused = isset( $row_paused['surfaces']['fact check']['calls'] ) ? (int) $row_paused['surfaces']['fact check']['calls'] : 0;
$row_one    = isset( $meter_after['surfaces']['fact check']['calls'] ) ? (int) $meter_after['surfaces']['fact check']['calls'] : 0;
fc_yes( 'with both rounds metered, a paused search bills each time', $row_one + 2 === $row_paused );

echo "\n== a turn cut off at the cap comes back finished ==\n";
$GLOBALS['fc_answers'] = array(
	fc_reply(
		200,
		array(
			'id'          => 'msg_fc_capped',
			'type'        => 'message',
			'role'        => 'assistant',
			'stop_reason' => 'max_tokens',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => "I'll check the claims in the draft.",
				),
			),
			'usage'       => array(
				'input_tokens'    => 10543,
				'output_tokens'   => 1588,
				'server_tool_use' => array( 'web_search_requests' => 5 ),
			),
		)
	),
	fc_search_reply( '- Shot in Yugoslavia - confirmed - Moviefone.', 0 ),
);
$out    = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
$report = isset( $out['json']['data']['report'] ) ? (string) $out['json']['data']['report'] : '';
fc_yes( 'the editor gets findings, not the half turn', true === $out['json']['success'] && '- Shot in Yugoslavia - confirmed - Moviefone.' === $report );
fc_yes( 'the lead-in never reaches the panel', false === strpos( $report, 'check the claims' ) );
fc_yes( 'a capped turn is finished, so two calls went out', 2 === count( $out['sent'] ) );
fc_yes(
	'and the second asks for the report with twice the room',
	isset( $out['sent'][1]['body']['max_tokens'] ) && 8192 === (int) $out['sent'][1]['body']['max_tokens']
		&& isset( $out['sent'][1]['body']['messages'][2]['role'] ) && 'user' === $out['sent'][1]['body']['messages'][2]['role']
);
fc_yes( 'the panel is told the time either way', isset( $out['json']['data']['seconds'] ) && (int) $out['json']['data']['seconds'] >= 1 );

// The same cut-off turn, but one that had written its finding before the budget
// ran out. The turn sent to finish the work adds nothing of its own, and the
// editor gets the finding rather than the nothing.
$GLOBALS['fc_answers'] = array(
	fc_reply(
		200,
		array(
			'id'          => 'msg_fc_capped_found',
			'type'        => 'message',
			'role'        => 'assistant',
			'stop_reason' => 'max_tokens',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => '- Came out in 1975 - released May 3, 1985 - Wikipedia, IMDb.',
				),
			),
			'usage'       => array(
				'input_tokens'    => 10543,
				'output_tokens'   => 1588,
				'server_tool_use' => array( 'web_search_requests' => 5 ),
			),
		)
	),
	fc_search_reply( 'Nothing further to add.', 0 ),
);
$out    = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
$report = isset( $out['json']['data']['report'] ) ? (string) $out['json']['data']['report'] : '';
fc_yes(
	'a finding written before the cap is not cleared by the turn after it',
	true === $out['json']['success'] && '- Came out in 1975 - released May 3, 1985 - Wikipedia, IMDb.' === $report
);

// The check is told what the film is about now, so the report gets the echo
// check a draft gets: an answer that copies the live film's own synopsis comes
// back with the passage and the panel can call it out. The drafting prompt is
// unmoved, because a draft is still never told the synopsis at all.
echo "\n== a report that copies the film's own synopsis ==\n";
$synopsis = trim( (string) get_post_meta( $movie, 'cf_overview', true ) );
$echo     = implode( ' ', array_slice( abh_claude_compare_words( $synopsis ), 0, 16 ) );
fc_yes( 'the live film has a synopsis long enough to be copied', count( abh_claude_compare_words( $synopsis ) ) >= 16 );
$GLOBALS['fc_answers'] = array(
	fc_reply(
		200,
		array(
			'id'          => 'msg_fc_echo',
			'type'        => 'message',
			'role'        => 'assistant',
			'stop_reason' => 'end_turn',
			'content'     => array(
				array(
					'type' => 'text',
					'text' => $echo,
				),
			),
			'usage'       => array(
				'input_tokens'    => 1200,
				'output_tokens'   => 40,
				'server_tool_use' => array( 'web_search_requests' => 2 ),
			),
		)
	),
);
$out    = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
$borrow = isset( $out['json']['data']['borrowings'][0] ) ? $out['json']['data']['borrowings'][0] : array();
fc_yes( 'a report that copies the synopsis answers success', true === $out['json']['success'] );
fc_yes( 'with the passage named for the source it came from', isset( $borrow['source'] ) && 'the TMDB synopsis' === $borrow['source'] );
fc_yes( 'and its length, which is what makes a copy out of a phrase', isset( $borrow['words'] ) && (int) $borrow['words'] >= 12 );
$sent = $out['sent'] ? $out['sent'][0] : array();
$turn = isset( $sent['body']['messages'][0]['content'] ) ? (string) $sent['body']['messages'][0]['content'] : '';
fc_yes( 'the check that produced it was told the synopsis', false !== strpos( $turn, 'Synopsis:' ) );
fc_yes(
	'and a drafting prompt is not told one word of it',
	false === strpos( abh_claude_format_facts( abh_claude_facts_from_movie( $movie ) ), 'Synopsis' )
);

// The other half of the record: a check of the text the film is actually
// holding. This is the branch the offline harness can only reach with raw meta,
// because the reader it has to agree with — abh_movie_editorial(), the one both
// panels fill their box through — lives in the editorial file the offline
// harness does not include. If the two ever drift, this is where it shows: the
// hash is taken from the same reader, so the line an editor sees cannot
// contradict the box under it.
echo "\n== a check of the writeup the film is holding ==\n";
$holding = fc_movie_holding_writeup();
$held    = $holding ? (string) abh_movie_editorial( $holding, true ) : '';
if ( '' === $held ) {
	echo "  --   no film on this site holds a writeup, so this half is left to the offline harness\n";
} else {
	// The record this check leaves goes on this film rather than the one above,
	// so it is snapshotted here and put back before the run goes on.
	$holding_meta          = fc_snapshot_meta( $holding );
	$GLOBALS['fc_answers'] = array();
	$out                   = $call(
		array(
			'nonce'    => fc_nonce( $admin ),
			'mode'     => 'tmdb',
			'movie_id' => $holding,
			'tmdb_id'  => '',
			'writeup'  => $held,
		),
		$admin
	);
	fc_yes( 'a check of the text the film holds answers success', true === $out['json']['success'] );
	fc_yes(
		'and the line says the check covers the writeup on file',
		false !== strpos( (string) $out['json']['data']['checked'], 'covers the writeup on the film' )
	);
	fc_yes(
		'because the hash was taken from the reader both panels use',
		md5( trim( $held ) ) === (string) get_post_meta( $holding, 'abh_fact_check_text_hash', true )
	);
	fc_yes( 'and the check wrote that record onto the film it read', false === fc_meta_matches( $holding, $holding_meta ) );
	fc_restore_meta( $holding, $holding_meta );
	fc_yes( 'and the snapshot puts the film back as it was found', fc_meta_matches( $holding, $holding_meta ) );
	fc_yes( 'with nothing of the check left on it', '' === (string) get_post_meta( $holding, 'abh_fact_check_at', true ) );
}

// A check whose answer carries no result block — a paused turn that finished
// without one, or a provider that answered from its own index — writes no
// receipt. The film's own stays, because the line over it carries the date of
// the check that read those pages, and an empty list is not a record. Last, so
// the meter arithmetic above is not disturbed by one more billed call.
echo "\n== a check that reads no pages ==\n";
$sources_before        = fc_meta_now( $movie, 'abh_writeup_sources' );
$GLOBALS['fc_answers'] = array( fc_search_reply( 'No factual problems found.', 2, array() ) );
$out                   = $call(
	array(
		'nonce'    => fc_nonce( $admin ),
		'mode'     => 'tmdb',
		'movie_id' => $movie,
		'tmdb_id'  => $tmdb,
		'writeup'  => $draft,
	),
	$admin
);
fc_yes( 'the check still runs', true === $out['json']['success'] );
fc_yes( 'a check that read no pages leaves the receipt on file', fc_meta_now( $movie, 'abh_writeup_sources' ) === $sources_before );
fc_yes(
	'and the panels are sent it rather than an empty list',
	false !== strpos( (string) $out['json']['data']['sources_html'], 'Gymkata - Wikipedia' )
);

// Put the site back exactly as it was found: the key, the meter, and the film
// the check left its record on.
fc_restore( $snapshot );
fc_restore( array( $meter_option => $meter_before ) );
fc_restore_meta( $movie, $meta_before );
wp_set_current_user( 0 );

$back = true;
foreach ( fc_option_names() as $name ) {
	if ( $snapshot[ $name ] !== get_option( $name, null ) ) {
		$back = false;
	}
}
echo "\n== restored ==\n";
fc_yes( 'the options are back as they were found', $back );
fc_yes(
	'and the meter was not left holding this run',
	(string) maybe_serialize( get_option( $meter_option, null ) ) === (string) maybe_serialize( $meter_before )
);
fc_yes( 'and the film carries no record of the check either', fc_meta_matches( $movie, $meta_before ) );

echo "\n------------------------------\n";
echo "passed: {$GLOBALS['fc_live']['pass']}   failed: {$GLOBALS['fc_live']['fail']}\n";
ob_end_flush();
exit( $GLOBALS['fc_live']['fail'] > 0 ? 1 : 0 );
