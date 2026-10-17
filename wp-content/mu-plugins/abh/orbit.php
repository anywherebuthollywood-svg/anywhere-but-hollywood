<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orbit DVD: a boutique and out-of-print retailer, asked one film at a time.
 *
 * Why it is here. UPCMDB keys on an IMDb id and TMDB carries no disc fields at
 * all, so a pressing no in-print distributor stocks is invisible to both:
 * Twilight Time closed in 2018, and The Fury came back empty everywhere while the
 * disc itself is real. Orbit's whole business is boutique discs, its catalog is
 * public, and — the part that matters — its own SKU is often the real UPC: The
 * Fury's Twilight Time Blu-ray is sku 851789003443, and 851789003443U on the
 * second-hand copy. A barcode is what UPCitemdb, the lookup path, and the eBay
 * GTIN search all key on, so this leg can hand a title the code that unlocks the
 * rest of the pipeline, and can say a pressing exists at all.
 *
 * Politeness is the design, because the shop defends itself: a burst of requests
 * earns HTTP 429 carrying a "Verifying your connection…" challenge, and the block
 * outlives the burst — robots.txt was still refused while it held. So:
 *
 *  - One search per film, plus at most one product read for the match that is
 *    picked and only when the search left the barcode to be found. Both cache.
 *  - A budget for the whole PHP request, so one search can never fan out.
 *  - A refusal — 429, 403, 503, or the challenge page itself — sets a cooldown,
 *    and while the cooldown holds nothing asks Orbit again: not this search, and
 *    not the next one.
 *  - A refusal answers with no rows rather than an error, so it can never end the
 *    cascade the way a dead key does: abh_physical_catalog_run() stops asking
 *    every database behind a lead that errors while nothing has been found yet,
 *    which is not a price a bonus source should be able to charge.
 *  - What the shop answers is filed beside the leg as it arrives, and read back
 *    when the shop cannot be asked, so a block cannot take the pressings with it.
 *    orbit-snapshot.php keeps that copy, and this file only ever reads it in
 *    place of a search that could not happen.
 *  - The row ships switched off, so Orbit is asked once an admin turns it on.
 *
 * The search term is the title alone. Orbit's titles carry no release year —
 * "The Fury (Twilight Time)" — so a year folded into the query would match
 * nothing; the year is only ever used to weigh a candidate.
 */

/**
 * The shop's root, in one place to read.
 */
function abh_orbit_base() {
	return 'https://orbitdvd.com/';
}

/**
 * There is no key: the catalog is public, so the row can answer as soon as it is
 * switched on. Callers keep their function_exists() guards.
 *
 * @return bool
 */
function abh_orbit_ready() {
	return true;
}

function abh_orbit_cache_key( $part ) {
	return 'abh_orbit_' . md5( strtolower( trim( (string) $part ) ) );
}

/**
 * How many requests this PHP request has made, per call to $add.
 *
 * The budget is four: the search, and up to three product reads for the rows it
 * answers with — enough for the copies a film tends to have, and never enough to
 * storm the shop.
 *
 * @param int $add Requests to count.
 * @return int
 */
function abh_orbit_requests( $add = 0 ) {
	static $count = 0;
	$count       += (int) $add;
	return $count;
}

function abh_orbit_budget_left() {
	return max( 0, 4 - abh_orbit_requests() );
}

/**
 * How long a refusal is respected. Long enough that a burst cannot be resumed
 * inside the same pass, short enough that a real search later still works.
 */
function abh_orbit_cooldown() {
	return 20 * MINUTE_IN_SECONDS;
}

function abh_orbit_cooling_down() {
	return (bool) get_transient( 'abh_orbit_cooldown' );
}

/**
 * Note a refusal, and answer with the error the caller turns into "no rows".
 *
 * @param int $code HTTP status, or 0 when the challenge page answered 200.
 * @return WP_Error
 */
function abh_orbit_refuse( $code ) {
	set_transient( 'abh_orbit_cooldown', time(), abh_orbit_cooldown() );
	return new WP_Error(
		'abh_orbit_blocked',
		$code > 0
			? sprintf( 'Orbit DVD asked for a pause (HTTP %d).', (int) $code )
			: 'Orbit DVD asked for a pause.'
	);
}

/**
 * Forget a refusal, which is what a later look after a pause starts from.
 */
function abh_orbit_forget_refusal() {
	delete_transient( 'abh_orbit_cooldown' );
}

function abh_orbit_paused() {
	return abh_orbit_cooling_down() || abh_orbit_budget_left() < 1;
}

/**
 * One GET against the shop, with the two ways it says "not now" treated as one:
 * the status, and the challenge page, which arrives as an HTML body rather than
 * as JSON.
 *
 * @param string $path
 * @param array  $query
 * @return array|WP_Error
 */
function abh_orbit_get( $path, $query = array() ) {
	$url = abh_orbit_base() . ltrim( (string) $path, '/' );
	if ( $query ) {
		$url = add_query_arg( $query, $url );
	}
	$response = wp_remote_get(
		$url,
		array(
			// A bonus source, so it must not hold a search open the way a
			// database the search depends on can.
			'timeout' => 8,
			'headers' => array(
				'Accept'     => 'application/json',
				// Named, so the shop can tell an automated read from a shopper
				// and throttle one without the other.
				'User-Agent' => 'anywherebuthollywood/1.0 (+https://anywherebuthollywood.com)',
			),
		)
	);
	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'abh_orbit_http', 'Orbit DVD could not be reached. ' . $response->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = (string) wp_remote_retrieve_body( $response );
	if ( $code === 429 || $code === 403 || $code === 503 || false !== stripos( $body, 'Verifying your connection' ) ) {
		return abh_orbit_refuse( $code );
	}
	if ( $code === 404 ) {
		return array();
	}
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'abh_orbit_http', sprintf( 'Orbit DVD answered HTTP %d.', $code ) );
	}
	$data = json_decode( $body, true );
	return is_array( $data ) ? $data : array();
}

/**
 * The shop's own search: the one request a film costs when the row it answers
 * with already carries the barcode.
 *
 * Unavailable products are asked for rather than hidden. An out-of-print
 * pressing is the whole point of this leg, and The Fury is sold out at Orbit in
 * both of its copies, so suppressing what cannot be bought would suppress the
 * answer.
 *
 * @param string $query
 * @return array|WP_Error
 */
function abh_orbit_search_products( $query ) {
	$query = trim( preg_replace( '/\s+/', ' ', (string) $query ) );
	if ( $query === '' ) {
		return array();
	}
	$cache_key = abh_orbit_cache_key( 'suggest:' . $query );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( abh_orbit_paused() ) {
		return new WP_Error( 'abh_orbit_paused', 'Orbit DVD was left alone for a moment.' );
	}
	abh_orbit_requests( 1 );
	$data = abh_orbit_get(
		'search/suggest.json',
		array(
			// The title is encoded here, and it has to be: add_query_arg builds a
			// value as it finds it, so a title with a space in it reached the shop
			// as a raw space — not a URL at all, which a live probe answered
			// nothing for and HTTP 200 once it was encoded.
			'q'         => rawurlencode( $query ),
			'resources' => array(
				'type'    => 'product',
				'limit'   => 10,
				// Sold-out rows are asked for rather than hidden.
				//
				// No `fields` argument on purpose: this shop answers one with HTTP
				// 422 "Invalid option for `fields` parameter", which the probe
				// confirmed for every list tried. The default answer already
				// carries the title, the type, the vendor, the tags, the
				// description and the handle — everything this leg reads except
				// the sku, which the product read below is for.
				'options' => array( 'unavailable_products' => 'show' ),
			),
		)
	);
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$products = abh_orbit_suggest_products( $data );
	set_transient( $cache_key, $products, $products ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $products;
}

/**
 * The products in a search answer, whichever shape the shop sends.
 *
 * The suggestion endpoint nests its rows under resources.results; a product read
 * sends one product of its own. Reading both here keeps every caller from having
 * to know which it holds — and a shop that changes its mind about the wrapper
 * costs nothing.
 *
 * @param array $data
 * @return array
 */
function abh_orbit_suggest_products( $data ) {
	if ( ! is_array( $data ) ) {
		return array();
	}
	$lists = array();
	if ( isset( $data['resources']['results']['products'] ) ) {
		$lists[] = $data['resources']['results']['products'];
	}
	if ( isset( $data['products'] ) ) {
		$lists[] = $data['products'];
	}
	$out = array();
	foreach ( $lists as $list ) {
		foreach ( (array) $list as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}
	}
	return $out;
}

/**
 * One product, by handle. Asked only when the search row did not already carry
 * the barcode: this is the read that turns "the disc exists" into "here is its
 * UPC", and the reason a film can cost two requests instead of one.
 *
 * @param string $handle
 * @return array|WP_Error
 */
function abh_orbit_product( $handle ) {
	$handle = preg_replace( '/[^A-Za-z0-9._-]/', '', trim( (string) $handle ) );
	if ( $handle === '' ) {
		return array();
	}
	$cache_key = abh_orbit_cache_key( 'product:' . $handle );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	if ( abh_orbit_paused() ) {
		return new WP_Error( 'abh_orbit_paused', 'Orbit DVD was left alone for a moment.' );
	}
	abh_orbit_requests( 1 );
	$data = abh_orbit_get( 'products/' . $handle . '.json' );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$product = isset( $data['product'] ) && is_array( $data['product'] ) ? $data['product'] : array();
	set_transient( $cache_key, $product, $product ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	return $product;
}

/**
 * The type the shop files a product under, under either name it uses: the
 * products feed calls it product_type, and a search answer calls it type.
 *
 * @param array $product
 * @return string
 */
function abh_orbit_product_type( $product ) {
	if ( ! is_array( $product ) ) {
		return '';
	}
	foreach ( array( 'product_type', 'type' ) as $key ) {
		if ( ! empty( $product[ $key ] ) && is_string( $product[ $key ] ) ) {
			return (string) $product[ $key ];
		}
	}
	return '';
}

/**
 * The format Orbit files a product under, read from its product_type: "New
 * Blu-Ray", "Used 4K UHD", "Used DVD", "VHS".
 *
 * The shop's own words are a better reading than the title, which is all the
 * other legs have to work from, so this is asked first and the title is only
 * consulted when the type says nothing.
 *
 * @param string $type
 * @return string
 */
function abh_orbit_format_from_type( $type ) {
	$type = strtolower( (string) $type );
	if ( strpos( $type, 'uhd' ) !== false || strpos( $type, '4k' ) !== false ) {
		return 'uhd';
	}
	if ( strpos( $type, 'blu' ) !== false ) {
		return 'blu-ray';
	}
	if ( strpos( $type, 'dvd' ) !== false ) {
		return 'dvd';
	}
	if ( strpos( $type, 'vhs' ) !== false ) {
		return 'vhs';
	}
	if ( strpos( $type, 'laser' ) !== false ) {
		return 'laserdisc';
	}
	return '';
}

/**
 * The strings a format can be read out of, after the type: the tags, which are
 * the shop's own filing, and then the title.
 *
 * The description is left out on purpose — a release note can mention a format a
 * disc is not ("also on 4K") — which is the opposite of the region, where the
 * description is the only place the shop says "Region Free".
 *
 * @param array $product
 * @return array
 */
function abh_orbit_format_reads( $product ) {
	$tags = array();
	foreach ( (array) ( isset( $product['tags'] ) ? $product['tags'] : array() ) as $tag ) {
		$tags[] = (string) $tag;
	}
	return array(
		implode( ' ', $tags ),
		isset( $product['title'] ) ? (string) $product['title'] : '',
	);
}

/**
 * Everything a product says about itself as one string: title, type, vendor,
 * tags, and the description with its markup stripped.
 *
 * The tags are the shop's own filing — "Twilight Time", "Criterion", "Kino
 * Lorber", "Region Free" all live there — so this is where a label is usually
 * found, and a description is allowed a mention because a boutique shop writes
 * the label into it.
 *
 * @param array $product
 * @return string
 */
function abh_orbit_product_text( $product ) {
	if ( ! is_array( $product ) ) {
		return '';
	}
	$parts = array(
		isset( $product['title'] ) ? (string) $product['title'] : '',
		abh_orbit_product_type( $product ),
		isset( $product['vendor'] ) ? (string) $product['vendor'] : '',
	);
	foreach ( (array) ( isset( $product['tags'] ) ? $product['tags'] : array() ) as $tag ) {
		$parts[] = (string) $tag;
	}
	$parts[] = isset( $product['body_html'] ) ? wp_strip_all_tags( (string) $product['body_html'] ) : '';
	return trim( implode( ' ', array_filter( $parts ) ) );
}

/**
 * The label behind a pressing, named from the catalog's own label list rather
 * than from whatever the shop typed into a field.
 *
 * Read in that order — tags, then the title's parenthetical ("The Fury (Twilight
 * Time)"), then the vendor, then the description — because each is a little
 * further from a filing than the one before it. The vendor is read through the
 * label list as well, so a distributor's name ("Alliance MEDIA", "Ingram Books")
 * is never mistaken for a label: an unrecognised vendor contributes nothing
 * rather than a guess.
 *
 * @param array $product
 * @return string
 */
function abh_orbit_label( $product ) {
	if ( ! function_exists( 'abh_ebay_label_from_text' ) || ! is_array( $product ) ) {
		return '';
	}
	$tags = array();
	foreach ( (array) ( isset( $product['tags'] ) ? $product['tags'] : array() ) as $tag ) {
		$tags[] = (string) $tag;
	}
	$reads = array(
		implode( ' ', $tags ),
		isset( $product['title'] ) ? (string) $product['title'] : '',
		isset( $product['vendor'] ) ? (string) $product['vendor'] : '',
		isset( $product['body_html'] ) ? wp_strip_all_tags( (string) $product['body_html'] ) : '',
	);
	foreach ( $reads as $text ) {
		if ( trim( $text ) === '' ) {
			continue;
		}
		$label = abh_ebay_label_from_text( $text );
		if ( $label !== '' ) {
			return $label;
		}
	}
	return '';
}

/**
 * The UPC behind a product, read out of its own SKU.
 *
 * Orbit files a real barcode in the SKU and adds a suffix of its own when a copy
 * is second-hand, so one pressing reads 851789003443 and 851789003443U — The
 * Fury, new and used. The barcode field is read too, in case a feed ever fills
 * it, which the public catalog leaves empty on every row sampled.
 *
 * A copy that can be bought is preferred over one that cannot, and a longer code
 * over a shorter one, because the reading is about the pressing rather than
 * about the copy the shop happened to list first. A SKU the shop minted itself
 * ("VS-392MC") carries no barcode and contributes nothing.
 *
 * @param array $product
 * @return string
 */
function abh_orbit_upc( $product ) {
	if ( ! function_exists( 'abh_upcitemdb_upc_codes' ) || ! is_array( $product ) ) {
		return '';
	}
	$variants = isset( $product['variants'] ) && is_array( $product['variants'] ) ? $product['variants'] : array();
	$best     = '';
	$best_fit = -1;
	foreach ( $variants as $variant ) {
		if ( ! is_array( $variant ) ) {
			continue;
		}
		$source = trim(
			( isset( $variant['sku'] ) ? (string) $variant['sku'] : '' ) . ' ' .
			( isset( $variant['barcode'] ) ? (string) $variant['barcode'] : '' )
		);
		if ( $source === '' ) {
			continue;
		}
		$codes = abh_upcitemdb_upc_codes( $source );
		if ( ! $codes ) {
			// The shop suffixes its own SKUs — "851789003443U" is the
			// second-hand copy of 851789003443 — and the shared reader wants a
			// word boundary after the digits, which a trailing letter is not. So
			// the suffix comes off and the same reader is asked again, rather
			// than a second barcode regex being written beside it.
			$codes = abh_upcitemdb_upc_codes( (string) preg_replace( '/(?<=\d)[A-Za-z]+$/', '', $source ) );
		}
		if ( ! $codes ) {
			continue;
		}
		$code = (string) $codes[0];
		$fit  = ( ! empty( $variant['available'] ) ? 2 : 0 ) + ( strlen( $code ) >= 12 ? 1 : 0 );
		if ( $fit > $best_fit ) {
			$best     = $code;
			$best_fit = $fit;
		}
	}
	return $best;
}

/**
 * Whether any copy of a product can be bought, which is how a film's rows are
 * ordered: the copy a reader could actually order comes first.
 *
 * @param array $product
 * @return bool
 */
function abh_orbit_available( $product ) {
	if ( ! is_array( $product ) ) {
		return false;
	}
	if ( ! empty( $product['available'] ) ) {
		return true;
	}
	foreach ( (array) ( isset( $product['variants'] ) ? $product['variants'] : array() ) as $variant ) {
		if ( is_array( $variant ) && ! empty( $variant['available'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * One product as an edition row, or null when it is not one.
 *
 * A row with no format is not an edition and is dropped, the way the other legs
 * drop it. The year is only ever read out of the shop's own title and never
 * assumed from the film: Orbit's titles carry the film's year ("Jane Eyre (1944,
 * Twilight Time)"), which is not the disc's year, and the shared year reader
 * already refuses the film's own year when it meets it. The region is read from
 * the description, where the shop writes "Region Free" or "Region A".
 *
 * @param array $product
 * @param array $facts
 * @return array|null
 */
function abh_orbit_product_to_fields( $product, $facts ) {
	if ( ! is_array( $product ) ) {
		return null;
	}
	$title = isset( $product['title'] ) ? trim( (string) $product['title'] ) : '';
	if ( $title === '' ) {
		return null;
	}
	$format = abh_orbit_format_from_type( abh_orbit_product_type( $product ) );
	if ( $format === '' && function_exists( 'abh_ebay_detect_format' ) ) {
		// A search answer names the format in its tags — "New Blu-Ray", "4K UHD",
		// "Used DVD" — while a product read names it in product_type, so both are
		// read, and the title is only consulted after them.
		foreach ( abh_orbit_format_reads( $product ) as $read ) {
			if ( trim( $read ) === '' ) {
				continue;
			}
			$format = abh_ebay_detect_format( $read );
			if ( $format !== '' ) {
				break;
			}
		}
	}
	if ( $format === '' ) {
		return null;
	}
	$facts     = is_array( $facts ) ? $facts : array();
	$film_year = isset( $facts['year'] ) ? (string) $facts['year'] : '';
	$text      = abh_orbit_product_text( $product );
	$fields    = array(
		'format' => $format,
		'label'  => abh_orbit_label( $product ),
		'year'   => function_exists( 'abh_ebay_year_from_text' ) ? abh_ebay_year_from_text( $title, $film_year ) : '',
		'region' => function_exists( 'abh_ebay_region_from_text' ) ? abh_ebay_region_from_text( $text ) : '',
		'upc'    => abh_orbit_upc( $product ),
	);
	return function_exists( 'abh_disc_sanitize_fields' ) ? abh_disc_sanitize_fields( $fields ) : $fields;
}

/**
 * Whether a product's title names the film, rather than merely sharing a word
 * with it.
 *
 * The shared title test is deliberately loose — it lets "Fury" answer "The Fury"
 * the way a marketplace listing needs it to — and that looseness costs a
 * boutique shop's catalog a real mistake: "The Sound and the Fury (Twilight
 * Time)" carries the phrase "the fury" and would be read as another pressing of
 * The Fury, which would put that disc's barcode on the wrong film. A shop names
 * a disc after the film, so the film's title is how the product's title begins,
 * with the leading article allowed on either side, and that is the rule here.
 *
 * A title that leads with something of the shop's own ("Arrow UK: The Fury")
 * would be missed, which is the price of never attaching the wrong barcode, and
 * a search's own relevance ranking usually puts the plain name first anyway.
 *
 * @param string $product_title
 * @param array  $facts
 * @return bool
 */
function abh_orbit_title_names_film( $product_title, $facts ) {
	if ( ! function_exists( 'abh_ebay_norm_text' ) || ! is_array( $facts ) ) {
		return true;
	}
	$hay = abh_ebay_norm_text( (string) $product_title );
	if ( $hay === '' ) {
		return false;
	}
	foreach ( array( 'title', 'original_title' ) as $key ) {
		$want = isset( $facts[ $key ] ) ? abh_ebay_norm_text( (string) $facts[ $key ] ) : '';
		if ( $want === '' || strlen( $want ) < 2 ) {
			continue;
		}
		$bare = preg_replace( '/^(the|a|an)\s+/', '', $want );
		foreach ( array( $want, (string) $bare ) as $needle ) {
			if ( $needle === '' ) {
				continue;
			}
			if ( $hay === $needle || 0 === strpos( $hay, $needle . ' ' ) ) {
				return true;
			}
		}
	}
	return false;
}

/**
 * The products worth reading for a film: the ones whose title names it, ordered
 * so the copy someone could actually buy comes first.
 *
 * The shop's search is a text match, so "The Fury" answers with whatever else
 * carries the word, and the test above is what separates the film from the word.
 * The junk test is reused from the eBay leg for the same kind of reason: a
 * poster, a soundtrack or a lot of three is not a pressing.
 *
 * @param array $products
 * @param array $facts
 * @return array
 */
function abh_orbit_candidates( $products, $facts ) {
	$out = array();
	foreach ( (array) $products as $product ) {
		if ( ! is_array( $product ) || empty( $product['title'] ) ) {
			continue;
		}
		if ( function_exists( 'abh_ebay_listing_is_junk' ) && abh_ebay_listing_is_junk( $product['title'] ) ) {
			continue;
		}
		if ( ! abh_orbit_title_names_film( $product['title'], $facts ) ) {
			continue;
		}
		$out[] = $product;
	}
	usort(
		$out,
		function ( $a, $b ) {
			$fit_a = ( abh_orbit_available( $a ) ? 0 : 2 ) + ( false !== stripos( (string) $a['title'], 'used' ) ? 1 : 0 );
			$fit_b = ( abh_orbit_available( $b ) ? 0 : 2 ) + ( false !== stripos( (string) $b['title'], 'used' ) ? 1 : 0 );
			return $fit_a - $fit_b;
		}
	);
	return $out;
}

/**
 * The rows this leg contributes, or none.
 *
 * It answers with an array and never with a WP_Error: a refusal is a pause, not
 * a failure, and the note at the top of this file says why that matters to the
 * cascade.
 *
 * The second ask, with the prompt folded into the query, happens only when the
 * first came back with nothing at all. A prompt is a person's hint — a label, a
 * year, a barcode — so it can find a title the shop filed under another word, and
 * it can just as easily empty a search that was working, which is why it never
 * goes into the first query.
 *
 * One pressing is one row: the new copy and the second-hand copy of the same
 * disc read as the same barcode, and a row per copy would say a disc had been
 * pressed twice.
 *
 * When the shop cannot be asked — a refusal inside its cooldown, or a request
 * that failed — the rows come from the copy kept beside this leg instead, tagged
 * so a caller can tell them apart, and the admin is told a copy answered. A shop
 * that answers with nothing is not that case: nothing is read back then, because
 * a search that found nothing is still an answer.
 *
 * @param array  $facts
 * @param string $prompt
 * @return array
 */
function abh_orbit_search_editions( $facts, $prompt = '' ) {
	$facts  = is_array( $facts ) ? $facts : array();
	$title  = isset( $facts['title'] ) ? trim( (string) $facts['title'] ) : '';
	$prompt = trim( preg_replace( '/\s+/', ' ', (string) $prompt ) );
	if ( $title === '' ) {
		return array();
	}
	if ( abh_orbit_cooling_down() ) {
		return abh_orbit_snapshot_fallback( $facts, 'Orbit DVD asked for a pause, so the copy kept locally answered.' );
	}
	$products = abh_orbit_search_products( $title );
	if ( is_wp_error( $products ) ) {
		return abh_orbit_snapshot_fallback( $facts, abh_orbit_snapshot_why( $products ) );
	}
	if ( ! $products && $prompt !== '' && strlen( $prompt ) <= 40 ) {
		$second = abh_orbit_search_products( $title . ' ' . $prompt );
		if ( is_wp_error( $second ) ) {
			return abh_orbit_snapshot_fallback( $facts, abh_orbit_snapshot_why( $second ) );
		}
		$products = $second;
	}
	$candidates = abh_orbit_candidates( $products, $facts );
	return abh_orbit_rows_from_products( $candidates, $facts );
}

/**
 * Read a set of candidate products into the rows the search answers with.
 *
 * The per-pressing rules live here rather than in the search above, because a
 * product the shop answered with and a product read one at a time from the copy
 * kept locally both have to pass through the same reading: the second-hand copy
 * of a disc and the new one are one row, no format answers more than twice, and
 * a film's rows are ordered with the copy someone could order first.
 *
 * What the shop answered is filed beside the leg on the way through, which is
 * what lets the copy be built without a single extra request. It is filed here,
 * before the cap and the duplicate rule have their say, because a pressing those
 * rules drop is still a pressing the copy should hold.
 *
 * @param array $candidates
 * @param array $facts
 * @return array
 */
function abh_orbit_rows_from_products( $candidates, $facts ) {
	$out       = array();
	$seen      = array();
	$seen_upc  = array();
	$count     = array();
	$answered  = array();
	foreach ( (array) $candidates as $product ) {
		$fields = abh_orbit_product_to_fields( $product, $facts );
		// The read that turns a match into a barcode, and the one that names a
		// format the search answer left out: a search answer carries no variants
		// at all, and a second-hand row is filed under "Used Movies" alone, so
		// both the barcode and the type of a used copy are only in the product.
		$wants_read = ( ! $fields || empty( $fields['format'] ) || $fields['upc'] === '' );
		$read       = $product;
		if ( $wants_read && ! empty( $product['handle'] ) && ! abh_orbit_paused() ) {
			$detail = abh_orbit_product( (string) $product['handle'] );
			if ( ! is_wp_error( $detail ) && $detail ) {
				$read   = array_merge( $product, $detail );
				$deeper = abh_orbit_product_to_fields( $read, $facts );
				if ( $deeper && ! empty( $deeper['format'] ) ) {
					$fields = $deeper;
				}
			}
		}
		$answered[] = $read;
		if ( ! $fields || empty( $fields['format'] ) ) {
			continue;
		}
		$format = $fields['format'];
		if ( ! isset( $count[ $format ] ) ) {
			$count[ $format ] = 0;
		}
		if ( $count[ $format ] >= 2 ) {
			continue;
		}
		$key = $format . '|' . strtolower( (string) $fields['label'] ) . '|' . $fields['upc'];
		if ( isset( $seen[ $key ] ) || ( $fields['upc'] !== '' && isset( $seen_upc[ $fields['upc'] ] ) ) ) {
			continue;
		}
		$seen[ $key ] = true;
		if ( $fields['upc'] !== '' ) {
			$seen_upc[ $fields['upc'] ] = true;
		}
		$count[ $format ]++;
		// Which shop answered is recorded on the row, so an edition added from
		// this leg can still be told apart from one a database answered later,
		// and the product page it was read on is kept with it.
		$fields['provider'] = 'orbit';
		if ( ! empty( $read['handle'] ) ) {
			$fields['source_url'] = 'https://orbitdvd.com/products/' . rawurlencode( (string) $read['handle'] );
		}
		$out[]              = $fields;
		if ( count( $out ) >= 4 ) {
			break;
		}
	}
	if ( $answered && function_exists( 'abh_orbit_snapshot_remember' ) ) {
		abh_orbit_snapshot_remember( $answered );
	}
	return $out;
}

/**
 * The copy kept locally, in place of a search that could not happen.
 *
 * A rollback rather than a substitution: the copy only ever answers when the
 * shop could not be asked at all, so a live catalog is never quietly replaced by
 * a copy of it. When it does answer, the admin is told — the rows are a reading
 * of the catalog as of the last walk, and that is the one thing a person holding
 * a barcode needs to know about it.
 *
 * @param array  $facts
 * @param string $why What to tell the admin.
 * @return array
 */
function abh_orbit_snapshot_fallback( $facts, $why ) {
	if ( ! function_exists( 'abh_orbit_snapshot_rows' ) ) {
		return array();
	}
	$rows = abh_orbit_snapshot_rows( $facts );
	if ( $rows && function_exists( 'abh_orbit_alert_blocked' ) ) {
		abh_orbit_alert_blocked( $why, count( $rows ) );
	}
	return $rows;
}

/**
 * Why the shop could not be asked, in words an admin can read.
 *
 * @param WP_Error $error
 * @return string
 */
function abh_orbit_snapshot_why( $error ) {
	$code = is_object( $error ) && method_exists( $error, 'get_error_code' ) ? (string) $error->get_error_code() : '';
	return $code === 'abh_orbit_blocked'
		? 'Orbit DVD asked for a pause, so the copy kept locally answered.'
		: 'Orbit DVD could not be reached, so the copy kept locally answered.';
}

/**
 * Fold this leg's rows into what the search has already found.
 *
 * The question — is this a second press of a disc we already have — is the one
 * the UPCitemdb leg already answers as its rows come in, so that merge is reused
 * rather than copied: a row that matches an existing one by barcode or by
 * likeness keeps the existing row and records this one beside it as the catalog's
 * other reading, and a row that matches nothing is added.
 *
 * @param array $have
 * @param array $more
 * @return array
 */
function abh_orbit_merge_rows( $have, $more ) {
	$have = is_array( $have ) ? $have : array();
	$more = is_array( $more ) ? $more : array();
	if ( function_exists( 'abh_upcitemdb_merge_rows' ) ) {
		return abh_upcitemdb_merge_rows( $have, $more );
	}
	return array_merge( $have, $more );
}

/**
 * What an admin is told about this leg, and why they are told it.
 *
 * Two things are worth saying. The first is that the site is using a shop's
 * data: Orbit is a retailer rather than a database, and an edition taken from it
 * is the only reading some out-of-print pressing has — a person looking at a
 * barcode later deserves to know where it came from, and the shop deserves the
 * visit, since the covering reason for this whole leg is that its catalog is
 * public.
 *
 * The second is that it stopped answering. What answers when it cannot is the
 * copy kept beside this leg, and a copy can only be as fresh as its last walk, so
 * a barcode read after a pause has to be read with that in mind.
 *
 * Both are mailed at most once a day: four films searched in a row are one piece
 * of news, and a shop that refuses twice inside its own cooldown is one pause.
 * Both notices are dismissible, and a dismissal is only a dismissal — the next
 * use raises the notice again — so a click meant for another notice cannot
 * quietly turn the receipt off for good.
 */

/**
 * The running summary behind the settings line: how much of this leg has been
 * used, and how often it had to fall back on the copy.
 *
 * @return array
 */
function abh_orbit_used_log() {
	$log = get_option( 'abh_orbit_used_log', array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	return array(
		'films'   => isset( $log['films'] ) ? (int) $log['films'] : 0,
		'at'      => isset( $log['at'] ) ? (int) $log['at'] : 0,
		'blocked' => isset( $log['blocked'] ) ? (int) $log['blocked'] : 0,
	);
}

function abh_orbit_alert_mail( $subject, $body ) {
	$to = get_option( 'admin_email' );
	if ( ! is_string( $to ) || $to === '' || ! is_email( $to ) ) {
		return false;
	}
	$link = admin_url( 'options-general.php?page=abh-claude' );
	if ( $link ) {
		$body .= "\n" . $link . "\n";
	}
	return wp_mail( $to, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
}

/**
 * Note that the shop's rows were used, and mail once a day about it.
 *
 * @param int $films Films this use added editions to.
 * @return array
 */
function abh_orbit_alert_used( $films = 1 ) {
	$films = max( 1, (int) $films );
	$today = date_i18n( 'Y-m-d' );
	$log   = abh_orbit_used_log();
	$log['films'] = (int) $log['films'] + $films;
	$log['at']    = time();
	update_option( 'abh_orbit_used_log', $log, false );

	$have = get_option( 'abh_orbit_alert_used', array() );
	$have = is_array( $have ) ? $have : array();
	$have['at']    = time();
	$have['films'] = $films;
	$have['total'] = (int) $log['films'];
	if ( empty( $have['mailed_day'] ) || $have['mailed_day'] !== $today ) {
		$shop = function_exists( 'abh_orbit_base' ) ? abh_orbit_base() : '';
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = sprintf( "Orbit DVD answered a disc search, and %d film(s) were given editions read from its catalog.\n\n", $films );
		$body .= "That shop is a boutique and out-of-print retailer rather than a database, so its rows are the only reading some pressings have: Twilight Time closed in 2018, and The Fury's own barcode is filed in Orbit's SKU.\n\n";
		$body .= "An edition saved from this source records the provider it came from, so it can still be told apart from one a database answered later, and the row itself can be switched off under Settings → Writeup drafts.\n\n";
		$body .= "This note is a receipt and nothing else, and it is sent once a day at most.\n";
		if ( $shop !== '' ) {
			$body .= "\nThe shop: " . $shop . "\n";
		}
		$have['mailed']     = abh_orbit_alert_mail( sprintf( '[%s] Orbit DVD data used for %d film(s)', $site, $films ), $body );
		$have['mailed_day'] = $today;
	}
	update_option( 'abh_orbit_alert_used', $have, false );
	return $have;
}

/**
 * The receipt, when there is one that has not been dismissed since it was raised.
 *
 * @return array
 */
function abh_orbit_alert_used_get() {
	$have = get_option( 'abh_orbit_alert_used', array() );
	if ( ! is_array( $have ) || empty( $have['at'] ) ) {
		return array();
	}
	if ( ! empty( $have['dismissed'] ) && (int) $have['dismissed'] >= (int) $have['at'] ) {
		return array();
	}
	return $have;
}

function abh_orbit_alert_used_clear() {
	$have = get_option( 'abh_orbit_alert_used', array() );
	if ( ! is_array( $have ) ) {
		return false;
	}
	$have['dismissed'] = time();
	return update_option( 'abh_orbit_alert_used', $have, false );
}


/**
 * Note that the shop could not be asked, and what answered instead, mailing once
 * a day about it.
 *
 * @param string $message What to tell the admin.
 * @param int    $rows    Rows the copy answered with, if any.
 * @return array
 */
function abh_orbit_alert_blocked( $message, $rows = 0 ) {
	$message = trim( (string) $message );
	$today   = date_i18n( 'Y-m-d' );
	$log     = abh_orbit_used_log();
	$log['blocked'] = (int) $log['blocked'] + 1;
	update_option( 'abh_orbit_used_log', $log, false );

	$have = get_option( 'abh_orbit_alert_blocked', array() );
	$have = is_array( $have ) ? $have : array();
	$have['at']      = time();
	$have['message'] = $message !== '' ? $message : 'Orbit DVD asked for a pause.';
	$have['rows']    = max( 0, (int) $rows );
	$have['copy_at'] = function_exists( 'abh_orbit_snapshot_at' ) ? (int) abh_orbit_snapshot_at() : 0;
	if ( empty( $have['mailed_day'] ) || $have['mailed_day'] !== $today ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$body = $have['message'] . "\n\n";
		if ( $have['rows'] > 0 ) {
			$body .= sprintf( "%d row(s) came from the copy of the shop's catalog kept on this site", (int) $have['rows'] );
			$body .= $have['copy_at'] > 0
				? ', as of its last full walk on ' . date_i18n( 'Y-m-d', (int) $have['copy_at'] ) . ".\n"
				: ", which has not been walked end to end yet.\n";
			$body .= "\nA barcode read from the copy may be older than the last time the shop answered, so a row that came from it is a reading rather than news.\n";
		} else {
			$body .= "Nothing was read from the copy either, so this source simply answered nothing this time.\n";
		}
		$body .= sprintf( "\nThe leg waits %d minutes before asking the shop again, and asks nothing in the meantime.\n", (int) round( abh_orbit_cooldown() / 60 ) );
		$have['mailed']     = abh_orbit_alert_mail( sprintf( '[%s] Orbit DVD asked for a pause', $site ), $body );
		$have['mailed_day'] = $today;
	}
	update_option( 'abh_orbit_alert_blocked', $have, false );
	return $have;
}

/**
 * The pause notice, when there is one that has not been dismissed since.
 *
 * @return array
 */
function abh_orbit_alert_blocked_get() {
	$have = get_option( 'abh_orbit_alert_blocked', array() );
	if ( ! is_array( $have ) || empty( $have['at'] ) ) {
		return array();
	}
	if ( ! empty( $have['dismissed'] ) && (int) $have['dismissed'] >= (int) $have['at'] ) {
		return array();
	}
	return $have;
}

function abh_orbit_alert_blocked_clear() {
	$have = get_option( 'abh_orbit_alert_blocked', array() );
	if ( ! is_array( $have ) ) {
		return false;
	}
	$have['dismissed'] = time();
	return update_option( 'abh_orbit_alert_blocked', $have, false );
}


/**
 * The two notices, wherever an admin happens to be working.
 */
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$used = abh_orbit_alert_used_get();
		if ( $used ) {
			$drop = wp_nonce_url( admin_url( 'admin-post.php?action=abh_orbit_alert_used_dismiss' ), 'abh_orbit_alert_used_dismiss' );
			$shop = function_exists( 'abh_orbit_base' ) ? abh_orbit_base() : '';
			echo '<div class="notice notice-info"><p>';
			printf(
				esc_html( _n( 'Orbit DVD answered for %d film; its editions were kept.', 'Orbit DVD answered for %d films; its editions were kept.', (int) $used['films'], 'abh' ) ),
				(int) $used['films']
			);
			if ( $shop !== '' ) {
				echo ' <a href="' . esc_url( $shop ) . '" target="_blank" rel="noopener">' . esc_html( (string) wp_parse_url( $shop, PHP_URL_HOST ) ) . '</a>';
			}
			echo ' <a href="' . esc_url( $drop ) . '">Dismiss</a></p></div>';
		}
		$blocked = abh_orbit_alert_blocked_get();
		if ( ! $blocked ) {
			return;
		}
		$drop = wp_nonce_url( admin_url( 'admin-post.php?action=abh_orbit_alert_blocked_dismiss' ), 'abh_orbit_alert_blocked_dismiss' );
		echo '<div class="notice notice-warning"><p>';
		echo esc_html( (string) $blocked['message'] );
		if ( (int) $blocked['rows'] > 0 ) {
			printf(
				esc_html( _n( ' %d row came from the copy of its catalog kept on this site.', ' %d rows came from the copy of its catalog kept on this site.', (int) $blocked['rows'], 'abh' ) ),
				(int) $blocked['rows']
			);
			if ( (int) $blocked['copy_at'] > 0 ) {
				echo ' ' . esc_html( sprintf( 'Last full walk: %s.', date_i18n( 'Y-m-d', (int) $blocked['copy_at'] ) ) );
			}
		} else {
			echo ' ' . esc_html( 'Nothing was read from the copy.' );
		}
		echo ' <a href="' . esc_url( $drop ) . '">Dismiss</a></p></div>';
	}
);

add_action(
	'admin_post_abh_orbit_alert_used_dismiss',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have permission to dismiss this notice.' );
		}
		check_admin_referer( 'abh_orbit_alert_used_dismiss' );
		abh_orbit_alert_used_clear();
		$back = wp_get_referer();
		if ( ! is_string( $back ) || $back === '' ) {
			$back = admin_url( 'options-general.php?page=abh-claude' );
		}
		wp_safe_redirect( $back );
		exit;
	}
);

add_action(
	'admin_post_abh_orbit_alert_blocked_dismiss',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have permission to dismiss this notice.' );
		}
		check_admin_referer( 'abh_orbit_alert_blocked_dismiss' );
		abh_orbit_alert_blocked_clear();
		$back = wp_get_referer();
		if ( ! is_string( $back ) || $back === '' ) {
			$back = admin_url( 'options-general.php?page=abh-claude' );
		}
		wp_safe_redirect( $back );
		exit;
	}
);

