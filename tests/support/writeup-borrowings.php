<?php
/**
 * Read-only audit: how much published writeup prose overlaps the TMDB synopsis
 * and tagline stored with the same movie.
 *
 * Two measurements, side by side:
 *   1. The production matcher (abh_claude_overlap_runs) at its real settings,
 *      which is what the draft screen reports.
 *   2. An independent longest common run of words, so the reported lengths can
 *      be checked rather than trusted.
 *
 * Nothing is written to the database. The human report lands in test-results/;
 * set ABH_AUDIT_REPORT to send it elsewhere. The last line of output is an
 * ABH_JSON: payload for a spec to assert on.
 *
 * Local, the way the rest of the suite runs its PHP:
 *   docker exec devkinsta_fpm wp --allow-root \
 *     --path=/www/kinsta/public/anywherebuthollywood \
 *     eval-file /www/kinsta/public/anywherebuthollywood/tests/support/writeup-borrowings.php
 *
 * Live, over the abh-live ssh host (also read-only):
 *   ssh abh-live "ABH_AUDIT_REPORT=/tmp/abh-borrowings-live.txt \
 *     wp --path=\$HOME/public eval-file -" < tests/support/writeup-borrowings.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$root        = rtrim( ABSPATH, '/' );
$report_path = getenv( 'ABH_AUDIT_REPORT' ) ?: $root . '/test-results/abh-borrowings-audit.txt';

$out         = array();
$say         = function ( $line = '' ) use ( &$out ) {
	$out[] = $line;
};
$ascii       = function ( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( (string) preg_replace( '/[^\x20-\x7E]+/', '?', $text ) );
};

$matcher = 'this install\'s own abh_claude_overlap_runs';
if ( ! function_exists( 'abh_claude_compare_words' ) || ! function_exists( 'abh_claude_overlap_runs' ) ) {
	/*
	 * A deployed claude-draft.php can predate the matcher: live runs the
	 * 2026-10-06 file, which carries neither helper. Transplant them verbatim
	 * from wp-content/mu-plugins/abh/claude-draft.php so the audit still measures
	 * the prose, and say so in the report rather than letting the gap hide.
	 */
	$matcher = 'a verbatim transplant: this install has no abh_claude_overlap_runs';

	if ( ! function_exists( 'abh_claude_compare_words' ) ) {
		function abh_claude_compare_words( $text ) {
			$text = wp_strip_all_tags( (string) $text );
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$text = preg_replace( '/[^\p{L}\p{N}\'’]+/u', ' ', $text );
			$text = trim( (string) $text );
			if ( $text === '' ) {
				return array();
			}
			$words = preg_split( '/\s+/u', $text );
			return is_array( $words ) ? $words : array();
		}
	}

	if ( ! function_exists( 'abh_claude_overlap_runs' ) ) {
		function abh_claude_overlap_runs( $draft, $source, $window = 8 ) {
			$window = max( 2, (int) $window );
			$draft  = abh_claude_compare_words( $draft );
			$source = abh_claude_compare_words( $source );
			if ( count( $draft ) < $window || count( $source ) < $window ) {
				return array();
			}

			$seen  = array();
			$limit = count( $source ) - $window;
			for ( $i = 0; $i <= $limit; $i++ ) {
				$seen[ mb_strtolower( implode( ' ', array_slice( $source, $i, $window ) ) ) ] = true;
			}

			$runs  = array();
			$start = -1;
			$limit = count( $draft ) - $window;
			for ( $i = 0; $i <= $limit; $i++ ) {
				$key = mb_strtolower( implode( ' ', array_slice( $draft, $i, $window ) ) );
				if ( isset( $seen[ $key ] ) ) {
					if ( $start < 0 ) {
						$start = $i;
					}
					continue;
				}
				if ( $start >= 0 ) {
					$runs[] = array(
						'start' => $start,
						'words' => $i + $window - 1 - $start,
					);
					$start  = -1;
				}
			}
			if ( $start >= 0 ) {
				$runs[] = array(
					'start' => $start,
					'words' => count( $draft ) - $start,
				);
			}

			$out = array();
			foreach ( $runs as $run ) {
				$out[] = array(
					'start' => $run['start'],
					'words' => $run['words'],
					'text'  => implode( ' ', array_slice( $draft, $run['start'], $run['words'] ) ),
				);
			}
			return $out;
		}
	}
}

$thresholds  = array( 8, 10, 12, 15, 20 );
$truth_bands = array( '0', '1-4', '5-7', '8-9', '10-11', '12-15', '16+' );

$ids = get_posts(
	array(
		'post_type'      => 'movie',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	)
);

$rows          = array();
$no_writeup    = 0;
$no_source     = 0;
$draft_flagged = 0;

foreach ( $ids as $id ) {
	$text = trim( (string) get_post_meta( $id, 'abh_editorial', true ) );
	if ( $text === '' ) {
		$no_writeup++;
		continue;
	}
	$is_draft = function_exists( 'abh_writeup_is_draft' ) ? abh_writeup_is_draft( $id ) : false;
	if ( $is_draft ) {
		$draft_flagged++;
	}
	$sources  = array();
	$overview = trim( (string) get_post_meta( $id, 'cf_overview', true ) );
	if ( $overview !== '' ) {
		$sources['synopsis'] = $overview;
	}
	$tagline = trim( (string) get_post_meta( $id, 'cf_tagline', true ) );
	if ( $tagline !== '' ) {
		$sources['tagline'] = $tagline;
	}
	if ( ! $sources ) {
		$no_source++;
	}
	$rows[] = array(
		'id'      => (int) $id,
		'title'   => trim( (string) get_post_meta( $id, 'cf_movie_name', true ) ),
		'text'    => $text,
		'sources' => $sources,
		'draft'   => $is_draft,
	);
}

/** Runs the production matcher reports for one text against label => source. */
$runs_for = function ( $text, $sources, $window = 8 ) {
	$found = array();
	foreach ( (array) $sources as $label => $src ) {
		foreach ( abh_claude_overlap_runs( $text, $src, $window ) as $run ) {
			$found[] = array(
				'label' => (string) $label,
				'words' => (int) $run['words'],
				'text'  => (string) $run['text'],
			);
		}
	}
	return $found;
};

/**
 * Ground truth: the longest run of identical consecutive words the two texts
 * share, found by longest-common-substring over word arrays. This owes nothing
 * to the plugin's own arithmetic.
 */
$truth_for = function ( $text, $sources ) {
	$best = array( 'label' => '', 'words' => 0, 'text' => '' );
	foreach ( (array) $sources as $label => $src ) {
		$draft  = abh_claude_compare_words( $text );
		$source = abh_claude_compare_words( $src );
		$m      = count( $draft );
		$n      = count( $source );
		if ( ! $m || ! $n ) {
			continue;
		}
		$prev = array_fill( 0, $n + 1, 0 );
		for ( $i = 1; $i <= $m; $i++ ) {
			$cur = array_fill( 0, $n + 1, 0 );
			for ( $j = 1; $j <= $n; $j++ ) {
				if ( mb_strtolower( $draft[ $i - 1 ] ) !== mb_strtolower( $source[ $j - 1 ] ) ) {
					continue;
				}
				$cur[ $j ] = $prev[ $j - 1 ] + 1;
				if ( $cur[ $j ] > $best['words'] ) {
					$best = array(
						'label' => (string) $label,
						'words' => (int) $cur[ $j ],
						'text'  => implode( ' ', array_slice( $draft, $i - $cur[ $j ], $cur[ $j ] ) ),
					);
				}
			}
			$prev = $cur;
		}
	}
	return $best;
};

$band = function ( $n ) {
	if ( $n <= 0 ) {
		return '0';
	}
	if ( $n <= 4 ) {
		return '1-4';
	}
	if ( $n <= 7 ) {
		return '5-7';
	}
	if ( $n <= 9 ) {
		return '8-9';
	}
	if ( $n <= 11 ) {
		return '10-11';
	}
	if ( $n <= 15 ) {
		return '12-15';
	}
	return '16+';
};

$tally = function ( $runs, &$stats ) use ( $thresholds ) {
	foreach ( $thresholds as $t ) {
		$hit = false;
		foreach ( $runs as $r ) {
			if ( $r['words'] >= $t ) {
				$hit = true;
				$stats[ $t ]['hits']++;
				if ( $r['words'] > $stats[ $t ]['max'] ) {
					$stats[ $t ]['max'] = $r['words'];
				}
			}
		}
		if ( $hit ) {
			$stats[ $t ]['movies']++;
		}
	}
};

$stats       = array();
$control     = array();
$short5      = array( 'films' => 0, 'runs' => 0, 'max' => 0 );
$short5c     = array( 'films' => 0, 'runs' => 0, 'max' => 0 );
$truth_hist  = array_fill_keys( $truth_bands, 0 );
$live_rows   = array();
$validated   = array();
$over_report = array();
$under_report = 0;

foreach ( $thresholds as $t ) {
	$stats[ $t ]   = array( 'movies' => 0, 'hits' => 0, 'max' => 0 );
	$control[ $t ] = array( 'movies' => 0, 'hits' => 0, 'max' => 0 );
}

// Pass 1, the real comparison. Live writeups only: a draft-flagged piece has not
// gone out yet and is not what this audit is about. Each row is measured by the
// production matcher and, independently, by a plain longest common run.
foreach ( $rows as $row ) {
	if ( ! $row['sources'] || $row['draft'] ) {
		continue;
	}
	$live_rows[] = $row;

	$runs = $runs_for( $row['text'], $row['sources'], 8 );
	$tally( $runs, $stats );

	$truth = $truth_for( $row['text'], $row['sources'] );
	$truth_hist[ $band( $truth['words'] ) ]++;

	$pmax = 0;
	$plabel = '';
	$ptext = '';
	foreach ( $runs as $r ) {
		if ( $r['words'] > $pmax ) {
			$pmax   = $r['words'];
			$plabel = $r['label'];
			$ptext  = $r['text'];
		}
	}
	if ( $pmax > 0 ) {
		$validated[] = array(
			'id'     => $row['id'],
			'title'  => $row['title'],
			'label'  => $plabel,
			'plugin' => $pmax,
			'truth'  => $truth['words'],
			'ptext'  => $ptext,
			'ttext'  => $truth['text'],
		);
		if ( $pmax > $truth['words'] ) {
			$over_report[] = $pmax - $truth['words'];
		} elseif ( $pmax < $truth['words'] ) {
			$under_report++;
		}
	}

	// The short-phrase band, which the 8-word window cannot see. Runs of five to
	// seven shared words are the "reads like the blurb" register.
	foreach ( $runs_for( $row['text'], $row['sources'], 5 ) as $r ) {
		if ( $r['words'] >= 5 && $r['words'] <= 7 ) {
			$short5['runs']++;
			if ( $r['words'] > $short5['max'] ) {
				$short5['max'] = $r['words'];
			}
		}
	}
}

// Pass 2, control: each live writeup against the next live film's prose, which
// it was never written from. Whatever this finds is the noise floor.
$count = count( $live_rows );
for ( $i = 0; $i < $count; $i++ ) {
	$next = $live_rows[ ( $i + 1 ) % $count ];
	if ( ! $next['sources'] ) {
		continue;
	}
	$tally( $runs_for( $live_rows[ $i ]['text'], $next['sources'], 8 ), $control );
	$short5c['films']++;
	foreach ( $runs_for( $live_rows[ $i ]['text'], $next['sources'], 5 ) as $r ) {
		if ( $r['words'] >= 5 && $r['words'] <= 7 ) {
			$short5c['runs']++;
			if ( $r['words'] > $short5c['max'] ) {
				$short5c['max'] = $r['words'];
			}
		}
	}
}

$short5['films'] = 0;
foreach ( $live_rows as $row ) {
	if ( ! $row['sources'] ) {
		continue;
	}
	foreach ( $runs_for( $row['text'], $row['sources'], 5 ) as $r ) {
		if ( $r['words'] >= 5 && $r['words'] <= 7 ) {
			$short5['films']++;
			break;
		}
	}
}

usort(
	$validated,
	function ( $a, $b ) {
		return $b['plugin'] <=> $a['plugin'];
	}
);

$say( 'ABH published writeups vs the TMDB prose stored with the same film' );
$say( 'Generated ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC against ' . home_url() );
$say( 'Matcher: ' . $matcher . ', window 8 words; case and punctuation ignored.' );
$say( 'Independent check: longest common run of identical consecutive words.' );
$say( str_repeat( '=', 78 ) );
$say();
$say( 'CORPUS' );
$say( sprintf( '  published movies in this database ......... %d', count( $ids ) ) );
$say( sprintf( '  with a saved writeup ...................... %d', count( $rows ) ) );
$say( sprintf( '  of those, flagged as an unpublished draft . %d', $draft_flagged ) );
$say( sprintf( '  live writeups audited ..................... %d', count( $live_rows ) ) );
$say( sprintf( '  no writeup saved .......................... %d', $no_writeup ) );
$say( sprintf( '  writeup but no synopsis or tagline ........ %d', $no_source ) );
$say();
$say( 'GROUND TRUTH: longest run of identical consecutive words,' );
$say( 'live writeup vs its own film (independent of the plugin)' );
foreach ( $truth_bands as $b ) {
	$say( sprintf( '  %-8s %d', $b . ' words', $truth_hist[ $b ] ) );
}
$say();
$say( 'PRODUCTION MATCHER, same corpus' );
$say( '  threshold    films    runs   longest' );
foreach ( $thresholds as $t ) {
	$say(
		sprintf(
			'  %2d+ words    %5d    %4d    %5d',
			$t,
			$stats[ $t ]['movies'],
			$stats[ $t ]['hits'],
			$stats[ $t ]['max']
		)
	);
}
$say();
$say( 'CONTROL: live writeup vs a different film (noise floor)' );
$say( '  threshold    films    runs   longest' );
foreach ( $thresholds as $t ) {
	$say(
		sprintf(
			'  %2d+ words    %5d    %4d    %5d',
			$t,
			$control[ $t ]['movies'],
			$control[ $t ]['hits'],
			$control[ $t ]['max']
		)
	);
}
$say();
$say( 'MATCHER vs TRUTH on every film the matcher flagged' );
$say( sprintf( '  films flagged at 8+ words ................. %d', count( $validated ) ) );
$say( sprintf( '  matcher longer than truth ................. %d', count( $over_report ) ) );
$say( sprintf( '  matcher shorter than truth ................ %d', $under_report ) );
$say( sprintf( '  over-reports, in words .................... %s', $over_report ? implode( ', ', $over_report ) : 'none' ) );
$say();
$say( 'SHORT-PHRASE BAND, 5 to 7 shared words (the 8-word window cannot see these)' );
$say( sprintf( '  real:    %d runs across %d films, longest %d words', $short5['runs'], $short5['films'], $short5['max'] ) );
$say( sprintf( '  control: %d runs across %d films, longest %d words', $short5c['runs'], $short5c['films'], $short5c['max'] ) );
$say();
$say( 'LONGEST RUNS' );
$shown = 0;
foreach ( $validated as $d ) {
	if ( $shown >= 25 ) {
		break;
	}
	$shown++;
	$say( sprintf( '  #%d  %s  matcher %d words, truth %d words', $d['id'], $d['label'], $d['plugin'], $d['truth'] ) );
	$say( sprintf( '    film:     %s', $ascii( $d['title'] ) ) );
	$say( sprintf( '    passage:  %s', $ascii( $d['ptext'] ) ) );
	if ( $d['ttext'] !== $d['ptext'] ) {
		$say( sprintf( '    truth:    %s', $ascii( $d['ttext'] ) ) );
	}
}
if ( ! $validated ) {
	$say( '  none: no live writeup shared a run of 8 or more words with its film prose.' );
}
$say();

$payload = 'ABH_JSON:' . wp_json_encode(
	array(
		'site'            => home_url(),
		'php'             => PHP_VERSION,
		'matcher'         => $matcher,
		'movies'          => count( $ids ),
		'live_writeups'   => count( $live_rows ),
		'flagged_8'       => $stats[8]['movies'],
		'flagged_12'      => $stats[12]['movies'],
		'longest'         => $stats[8]['max'],
		'control_8'       => $control[8]['movies'],
		'short_5_7_films' => $short5['films'],
		'short_5_7_ctrl'  => $short5c['runs'],
	)
);
$say( $payload );

$text = implode( "\n", $out ) . "\n";
if ( ! is_dir( dirname( $report_path ) ) ) {
	wp_mkdir_p( dirname( $report_path ) );
}
file_put_contents( $report_path, $text );
echo $payload . "\n";
