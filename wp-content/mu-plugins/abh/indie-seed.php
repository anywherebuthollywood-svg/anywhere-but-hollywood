<?php
/**
 * Seed 20th-century American independent films into the local catalog.
 *
 * The CSV is Jason Wood's BFI 100 (year ≤ 1999) ∪ the AV Club 52's 20th-century
 * titles, then Wikipedia's long list with a handful of studio titles already
 * dropped. Wikipedia-only rows still pass a studio-scale check at TMDB so
 * Phantom Menace does not sneak back in. Canon rows always land.
 *
 * Usage: wp abh seed-indie-canon [--dry-run] [--limit=<n>] [--sleep=<sec>] [--source=canon|wikipedia|all]
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_indie_seed_csv_path() {
	return __DIR__ . '/data/indie-20c.csv';
}

/**
 * @return array<int, array{title:string,year:string,sources:string[]}>
 */
function abh_indie_seed_rows() {
	$path = abh_indie_seed_csv_path();
	if ( ! is_readable( $path ) ) {
		return array();
	}
	$handle = fopen( $path, 'r' );
	if ( ! $handle ) {
		return array();
	}
	$header = fgetcsv( $handle );
	$out    = array();
	if ( ! is_array( $header ) ) {
		fclose( $handle );
		return $out;
	}
	while ( ( $row = fgetcsv( $handle ) ) !== false ) {
		$title = isset( $row[0] ) ? trim( (string) $row[0] ) : '';
		$year  = isset( $row[1] ) ? preg_replace( '/[^0-9]/', '', (string) $row[1] ) : '';
		$src   = isset( $row[2] ) ? (string) $row[2] : '';
		if ( $title === '' || strlen( $year ) !== 4 ) {
			continue;
		}
		$sources = array();
		foreach ( explode( '|', $src ) as $one ) {
			$one = sanitize_key( $one );
			if ( $one !== '' ) {
				$sources[] = $one;
			}
		}
		$out[] = array(
			'title'   => $title,
			'year'    => $year,
			'sources' => $sources,
		);
	}
	fclose( $handle );
	return $out;
}

function abh_indie_seed_row_is_canon( $row ) {
	$sources = isset( $row['sources'] ) ? (array) $row['sources'] : array();
	return in_array( 'bfi', $sources, true ) || in_array( 'avclub', $sources, true );
}

/**
 * Wikipedia-only films that look studio-scale on TMDB details, using the same
 * budget / major-company floors as Picks. Canon rows skip this gate.
 *
 * @param array $details TMDB movie payload.
 * @return bool
 */
function abh_indie_seed_is_studio_scale( $details ) {
	if ( ! is_array( $details ) ) {
		return false;
	}
	$budget  = isset( $details['budget'] ) ? (int) $details['budget'] : 0;
	$lang    = isset( $details['original_language'] ) ? strtolower( (string) $details['original_language'] ) : '';
	$english = ( $lang === '' || $lang === 'en' );
	$year    = isset( $details['release_date'] ) ? (int) substr( (string) $details['release_date'], 0, 4 ) : 0;
	$major   = false;
	if ( function_exists( 'abh_tmdb_company_is_major' ) ) {
		foreach ( isset( $details['production_companies'] ) ? (array) $details['production_companies'] : array() as $co ) {
			$name = isset( $co['name'] ) ? (string) $co['name'] : '';
			if ( $name !== '' && abh_tmdb_company_is_major( $name ) ) {
				$major = true;
				break;
			}
		}
	}
	if ( $english && $budget >= 15000000 ) {
		return true;
	}
	if ( $english && $major && $budget >= 10000000 ) {
		return true;
	}
	$origin = isset( $details['origin_country'] ) && is_array( $details['origin_country'] )
		? $details['origin_country']
		: array();
	if ( in_array( 'US', $origin, true ) && $year > 0 && $year <= 1966 && $budget >= 3000000 ) {
		return true;
	}
	return false;
}

/**
 * @param array{title:string,year:string,sources:string[]} $row
 * @return array{status:string,post_id:int,tmdb:string,note:string}
 */
function abh_indie_seed_ensure_row( $row, $dry = false ) {
	$title = isset( $row['title'] ) ? (string) $row['title'] : '';
	$year  = isset( $row['year'] ) ? (string) $row['year'] : '';
	$empty = array(
		'status'  => 'miss',
		'post_id' => 0,
		'tmdb'    => '',
		'note'    => '',
	);
	if ( $title === '' ) {
		return $empty;
	}
	$have = function_exists( 'abh_find_movie_post_by_title_year' )
		? (int) abh_find_movie_post_by_title_year( $title, $year )
		: 0;
	if ( $have > 0 ) {
		$tmdb = function_exists( 'abh_tmdb_id_from_movie' ) ? (string) abh_tmdb_id_from_movie( $have ) : '';
		return array(
			'status'  => 'have',
			'post_id' => $have,
			'tmdb'    => $tmdb,
			'note'    => 'already in catalog',
		);
	}
	if ( $dry ) {
		return array(
			'status'  => 'would',
			'post_id' => 0,
			'tmdb'    => '',
			'note'    => 'would search TMDB',
		);
	}
	if ( ! function_exists( 'abh_tmdb_search_movie' ) || ! function_exists( 'abh_ensure_movie_page_from_tmdb' ) ) {
		$empty['note'] = 'ensure is unavailable';
		return $empty;
	}
	$hit = abh_tmdb_search_movie( $title, $year );
	if ( ! $hit || empty( $hit['id'] ) ) {
		$empty['note'] = 'no TMDB match';
		return $empty;
	}
	$tmdb = (string) (int) $hit['id'];
	$existing = function_exists( 'abh_movie_post_id_from_tmdb' ) ? (int) abh_movie_post_id_from_tmdb( $tmdb ) : 0;
	if ( $existing > 0 ) {
		return array(
			'status'  => 'have',
			'post_id' => $existing,
			'tmdb'    => $tmdb,
			'note'    => 'already at tmdb ' . $tmdb,
		);
	}
	$canon = abh_indie_seed_row_is_canon( $row );
	if ( ! $canon && function_exists( 'abh_tmdb_movie_payload' ) ) {
		$details = abh_tmdb_movie_payload( $tmdb );
		if ( abh_indie_seed_is_studio_scale( is_array( $details ) ? $details : array() ) ) {
			return array(
				'status'  => 'skip',
				'post_id' => 0,
				'tmdb'    => $tmdb,
				'note'    => 'studio-scale wikipedia row',
			);
		}
	}
	$post_id = (int) abh_ensure_movie_page_from_tmdb( $tmdb );
	if ( $post_id < 1 ) {
		$empty['tmdb'] = $tmdb;
		$empty['note'] = 'ensure failed';
		return $empty;
	}
	return array(
		'status'  => 'mint',
		'post_id' => $post_id,
		'tmdb'    => $tmdb,
		'note'    => 'created',
	);
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'abh seed-indie-canon',
		function ( $args, $assoc ) {
			$dry    = ! empty( $assoc['dry-run'] );
			$limit  = isset( $assoc['limit'] ) ? max( 0, (int) $assoc['limit'] ) : 0;
			$sleep  = isset( $assoc['sleep'] ) ? max( 0, (float) $assoc['sleep'] ) : 0.35;
			$source = isset( $assoc['source'] ) ? sanitize_key( (string) $assoc['source'] ) : 'all';
			if ( ! in_array( $source, array( 'all', 'canon', 'wikipedia' ), true ) ) {
				WP_CLI::error( 'source must be all, canon, or wikipedia.' );
			}
			if ( ! $dry && function_exists( 'abh_tmdb_api_key' ) && abh_tmdb_api_key() === '' ) {
				WP_CLI::error( 'TMDB API key is not set.' );
			}
			$rows = abh_indie_seed_rows();
			if ( ! $rows ) {
				WP_CLI::error( 'No rows in ' . abh_indie_seed_csv_path() );
			}
			$have = 0;
			$mint = 0;
			$skip = 0;
			$miss = 0;
			$would = 0;
			$done = 0;
			foreach ( $rows as $row ) {
				if ( $limit > 0 && $done >= $limit ) {
					break;
				}
				$canon = abh_indie_seed_row_is_canon( $row );
				if ( $source === 'canon' && ! $canon ) {
					continue;
				}
				if ( $source === 'wikipedia' && $canon ) {
					continue;
				}
				$done++;
				$result = abh_indie_seed_ensure_row( $row, $dry );
				$status = $result['status'];
				$label  = $row['title'] . ' (' . $row['year'] . ')';
				if ( $status === 'have' ) {
					$have++;
				} elseif ( $status === 'mint' ) {
					$mint++;
				} elseif ( $status === 'skip' ) {
					$skip++;
				} elseif ( $status === 'would' ) {
					$would++;
				} else {
					$miss++;
				}
				WP_CLI::log( $status . ' ' . $label . ( $result['tmdb'] !== '' ? ' tmdb ' . $result['tmdb'] : '' ) . ( $result['note'] !== '' ? ' — ' . $result['note'] : '' ) );
				if ( 0 === $done % 200 ) {
					wp_cache_flush();
				}
				if ( $sleep > 0 && ! $dry && in_array( $status, array( 'mint', 'miss', 'skip' ), true ) ) {
					usleep( (int) round( $sleep * 1000000 ) );
				}
			}
			WP_CLI::success(
				( $dry ? 'Would seed ' : 'Seeded ' ) . $done . ' rows: '
				. $have . ' already in catalog, '
				. $mint . ' created, '
				. ( $would > 0 ? $would . ' would create, ' : '' )
				. $skip . ' skipped as studio-scale, '
				. $miss . ' unmatched.'
			);
		}
	);
}
