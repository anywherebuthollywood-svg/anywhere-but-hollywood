<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'abh_movie_path_candidates' ) ) {
function abh_movie_path_candidates( $path ) {
	$path = wp_parse_url( $path, PHP_URL_PATH );
	$path = is_string( $path ) ? $path : "";
	if ( ! preg_match( "#^/movie/[0-9]+/?$#", $path ) ) {
		return array();
	}
	return array_values(
		array_unique(
			array(
				$path,
				trailingslashit( $path ),
				untrailingslashit( $path ),
			)
		)
	);
}
}

if ( ! function_exists( 'abh_library_entry_ids_for_path' ) ) {
function abh_library_entry_ids_for_path( $path ) {
	if ( ! is_user_logged_in() || ! function_exists( 'abh_library_tmdb_from_path' ) ) {
		return array();
	}
	$tmdb = abh_library_tmdb_from_path( $path );
	if ( $tmdb === '' ) {
		foreach ( abh_movie_path_candidates( $path ) as $cand ) {
			$tmdb = abh_library_tmdb_from_path( $cand );
			if ( $tmdb !== '' ) {
				break;
			}
		}
	}
	return function_exists( 'abh_library_ids_for_tmdb' ) ? abh_library_ids_for_tmdb( get_current_user_id(), $tmdb ) : array();
}
}

if ( ! function_exists( 'abh_library_note_handle_markup' ) ) {
/**
 * Grip button used by the notes repeater and by movie-page journal cards.
 *
 * @return string
 */
function abh_library_note_handle_markup() {
	$grip = '<svg viewBox="0 0 12 20" aria-hidden="true" focusable="false"><circle cx="3" cy="4" r="1.5"/><circle cx="9" cy="4" r="1.5"/><circle cx="3" cy="10" r="1.5"/><circle cx="9" cy="10" r="1.5"/><circle cx="3" cy="16" r="1.5"/><circle cx="9" cy="16" r="1.5"/></svg>';
	return '<button type="button" class="abh-library-note-handle" aria-label="Reorder note">' . $grip . '</button>';
}
}

if ( ! function_exists( 'abh_library_note_placeholder' ) ) {
/**
 * Empty-field copy for a journal note: date is optional; a note, URL, or YouTube video is the rest.
 *
 * @return string
 */
function abh_library_note_placeholder() {
	return __( 'Add a date and/or a note, URL, or YouTube video', 'abh' );
}
}

if ( ! function_exists( 'abh_library_note_row_markup' ) ) {
/**
 * One row of the Notes repeater.
 *
 * Rows are indexed only by position, so no per-row id: the client renumbers
 * nothing, which keeps added and removed rows indistinguishable to the server.
 * The grip reorders rows in the DOM, including dropping a note between watch
 * dates. notes[] is read in DOM order (with a watch-slot marker when a note
 * sits between dates), so a drag is all the sorting that has to be persisted.
 * A lone row with no dates has nothing to sort against, so the stylesheet
 * hides its grip until a sibling note or a date field appears.
 *
 * The row also carries a "post as public comment" opt-in. Ticking it publishes
 * this row's text as a comment on the movie when the journal is saved; the note
 * itself stays private either way. There is nothing to publish from an empty
 * row, so the box sits inert until that row holds text (syncNotePostBox). The
 * flag is read from the DOM at submit time (collectNoteRows), so the input's
 * name only keeps the markup honest without JavaScript.
 *
 * @param string $value Row text.
 * @return string
 */
function abh_library_note_row_markup( $value = '', $comment_id = 0, $pinned = false ) {
	$value      = (string) $value;
	$comment_id = (int) $comment_id;
	$attrs      = '';
	if ( $comment_id > 0 ) {
		$attrs .= ' data-comment-id="' . esc_attr( (string) $comment_id ) . '"';
	}
	if ( $pinned ) {
		$attrs .= ' data-pinned-to-watch="1"';
	}
	$html = '<div class="abh-library-note-row"' . $attrs . '>';
	$html .= abh_library_note_handle_markup();
	$html .= '<textarea class="abh-library-note-input" name="notes[]" rows="2" maxlength="1000" aria-label="Note" placeholder="' . esc_attr( abh_library_note_placeholder() ) . '">' . esc_textarea( $value ) . '</textarea>';
	$html .= '<p class="abh-library-note-hint" hidden>Make sure your link starts with "https://" or "www."</p>';
	$html .= '<label class="abh-library-note-post" title="Publishes this note as a public comment on the movie page."><input type="checkbox" class="abh-library-note-post-box" name="note_comment[]" value="1" /> Share as comment</label>';
	$html .= '<button type="button" class="abh-library-note-remove" aria-label="Remove note">&times;</button>';
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_note_rows_from_text' ) ) {
/**
 * Split stored notes back into repeater rows.
 *
 * Rows are joined with a blank line on save, which is also how notes render
 * into paragraphs, so the round trip is lossless. Always yields >= 1 row.
 *
 * @param string $notes Stored notes text.
 * @return string[]
 */
function abh_library_note_rows_from_text( $notes ) {
	$parts = function_exists( 'abh_library_split_note_parts' )
		? abh_library_split_note_parts( $notes )
		: array();
	if ( ! $parts ) {
		$parts = array( '' );
	}
	return $parts;
}
}

if ( ! function_exists( 'abh_library_journal_form_markup' ) ) {
function abh_library_journal_form_markup( $row = null, $context = 'add' ) {
	$watched  = $row && function_exists( 'abh_library_row_watched' )
		? abh_library_row_watched( $row ) === 1
		: ( $row && ! empty( $row['watched'] ) );
	$notes    = $row ? (string) $row['notes'] : '';
	$viewings = $row && ! empty( $row['viewings'] ) && is_array( $row['viewings'] ) ? $row['viewings'] : array();
	$choices  = function_exists( 'abh_library_format_choices' ) ? abh_library_format_choices() : array();
	$id       = $row ? (int) $row['id'] : 0;
	$today    = wp_date( 'Y-m-d' );
	$tmdb  = $row && ! empty( $row['tmdb_id'] ) ? (string) $row['tmdb_id'] : ( function_exists( 'abh_movie_tmdb_id' ) ? (string) abh_movie_tmdb_id() : '' );
	$post_id = 0;
	if ( $tmdb !== '' && function_exists( 'abh_movie_post_id_from_tmdb' ) ) {
		$post_id = (int) abh_movie_post_id_from_tmdb( $tmdb );
	}
	$html  = '<form class="abh-library-journal' . ( $watched ? ' is-watched' : '' ) . '" data-context="' . esc_attr( $context ) . '" data-entry-id="' . esc_attr( (string) $id ) . '" data-tmdb-id="' . esc_attr( $tmdb ) . '">';
	$html .= '<div class="abh-library-journal-scroll">';
	$html .= '<div class="abh-library-watch-toggle" hidden>';
	$html .= '<input type="radio" name="watched" value="0"' . ( $watched ? '' : ' checked' ) . ' />';
	$html .= '<input type="radio" name="watched" value="1"' . ( $watched ? ' checked' : '' ) . ' />';
	$html .= '</div>';
	$parsed_notes = function_exists( 'abh_library_parse_journal_notes' )
		? abh_library_parse_journal_notes( $notes )
		: array();
	$html .= '<div class="abh-library-log-list abh-library-viewings-list abh-library-notes-list">';
	$note_count = 0;
	$note_cid   = function ( $text ) use ( $post_id ) {
		return function_exists( 'abh_library_note_linked_comment_id' )
			? abh_library_note_linked_comment_id( $text, $post_id )
			: 0;
	};
	// Schedules can live on unwatched rows; always render dated watches.
	foreach ( $parsed_notes as $part ) {
		if ( isset( $part['key'] ) && $part['key'] === '^' && $part['text'] !== '' ) {
			$html .= abh_library_note_row_markup( $part['text'], $note_cid( $part['text'] ) );
			$note_count++;
		}
	}
	$seen_watch = array();
	foreach ( $viewings as $i => $viewing ) {
		$html .= abh_library_viewing_row_markup( $i, $viewing, $choices, $today );
		$base  = function_exists( 'abh_library_watch_base' ) ? abh_library_watch_base( $viewing ) : '';
		$occ   = isset( $seen_watch[ $base ] ) ? (int) $seen_watch[ $base ] : 0;
		$seen_watch[ $base ] = $occ + 1;
		$key = $occ > 0 ? $base . '|' . $occ : $base;
		foreach ( $parsed_notes as $part ) {
			if ( isset( $part['key'] ) && $part['key'] === $key && $part['text'] !== '' ) {
				$html .= abh_library_note_row_markup( $part['text'], $note_cid( $part['text'] ), true );
				$note_count++;
			}
		}
	}
	foreach ( $parsed_notes as $part ) {
		if ( ( ! isset( $part['key'] ) || $part['key'] === '' ) && ! empty( $part['text'] ) ) {
			$html .= abh_library_note_row_markup( $part['text'], $note_cid( $part['text'] ) );
			$note_count++;
		}
	}
	$html .= '</div>';
	$html .= '<div class="abh-library-watched-fields">';
	$html .= '<div class="abh-library-viewings">';
	$html .= '<button type="button" class="abh-library-viewing-add">Add watch</button>';
	$html .= '</div>';
	$html .= '</div>';
	// The placeholder names the field, so a "Notes, Links, or Videos" heading above it only repeats it.
	$html .= '<div class="abh-library-notes">';
	// A note only turns a URL into a link when it is a full address, so this
	// hint names the required shape. It stays hidden until a note looks like a
	// bare domain (see syncNoteHint), so a plain note never shows it.
	$html .= '<p class="abh-library-note-hint" hidden>Make sure your link starts with "https://" or "www."</p>';
	$html .= '<button type="button" class="abh-library-note-add">Add note</button>';
	$html .= '</div>';
	$html .= '<p class="abh-journal-error" hidden role="alert"></p>';
	$html .= '</div>';
	// Sits beside Save (outside the scroll area) so the report on any note
	// published as a comment is on screen the moment the journal is saved.
	$html .= '<p class="abh-journal-notice" hidden role="status"></p>';
	$html .= '<button type="submit" class="abh-submit button abh-gold-hover">Save</button>';
	$html .= '<button type="button" class="abh-remove-library abh-library-remove-link abh-library-journal-clear" data-entry-id="' . esc_attr( (string) $id ) . '"' . ( $id ? '' : ' hidden' ) . '>Clear</button>';
	$html .= '</form>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_viewing_row_markup' ) ) {
function abh_library_viewing_row_markup( $index, $viewing = array(), $choices = null, $today = '' ) {
	$index   = (int) $index;
	$choices = is_array( $choices ) ? $choices : ( function_exists( 'abh_library_format_choices' ) ? abh_library_format_choices() : array() );
	$today   = $today !== '' ? $today : wp_date( 'Y-m-d' );
	$date    = ! empty( $viewing['watched_at'] ) ? (string) $viewing['watched_at'] : '';
	$parts   = function_exists( 'abh_library_parse_watched_at_parts' )
		? abh_library_parse_watched_at_parts( $date )
		: array(
			'year'  => '',
			'month' => '',
			'day'   => '',
		);
	$year    = isset( $parts['year'] ) ? (string) $parts['year'] : '';
	$month   = isset( $parts['month'] ) ? (string) $parts['month'] : '';
	$day     = isset( $parts['day'] ) ? (string) $parts['day'] : '';
	$format  = isset( $viewing['format'] ) ? (string) $viewing['format'] : '';
	$known  = array_flip( $choices );
	$select = ( $format !== '' && ! isset( $known[ $format ] ) ) ? 'Other' : $format;
	$max_year = function_exists( 'abh_library_watched_at_max_year' ) ? abh_library_watched_at_max_year() : ( (int) wp_date( 'Y' ) + 5 );
	$now_year = (int) wp_date( 'Y' );
	// New watches default to this year. No blank "Year" row — Clear resets to
	// this year and drops month/day.
	$pick_year = $year !== '' ? $year : (string) $now_year;
	$days_in   = ( $pick_year !== '' && $month !== '' ) ? (int) date( 't', mktime( 0, 0, 0, (int) $month, 1, (int) $pick_year ) ) : 31;
	$html      = '<div class="abh-library-viewing" data-watched-at="' . esc_attr( $date ) . '">';
	$html     .= '<span class="abh-library-viewing-date-label">';
	$html     .= '<button type="button" class="abh-library-viewing-today">Today</button>';
	// Today fills the date in one tap, so it needs its mirror: a way back to a
	// blank date without walking three selects by hand and without dropping the
	// row (and its format) the way the row's X does. Like the rating's Clear it
	// stays hidden until there is a date to clear.
	$has_date = ( $month !== '' || $day !== '' || ( $year !== '' && (int) $year !== $now_year ) );
	$html    .= '<button type="button" class="abh-library-viewing-clear" aria-label="Clear date"' . ( $has_date ? '' : ' hidden' ) . '>Clear</button>';
	$html    .= '</span>';
	$html    .= '<div class="abh-library-viewing-date-input" role="group" aria-label="Date">';
	$year_class = ( (int) $pick_year > $now_year ) ? 'abh-library-viewing-year is-future-year' : 'abh-library-viewing-year';
	$html      .= '<select id="abh-viewing-year-' . $index . '" class="' . esc_attr( $year_class ) . '" name="viewings[' . $index . '][year]" aria-label="Year" data-abh-horizon="' . esc_attr( (string) $max_year ) . '" data-abh-now="' . esc_attr( (string) $now_year ) . '">';
	// Native option colors are ignored on macOS; group upcoming years so they
	// read apart from the past in every browser.
	if ( $max_year > $now_year ) {
		$html .= '<optgroup label="Upcoming">';
		for ( $y = $max_year; $y > $now_year; $y-- ) {
			$html .= '<option value="' . esc_attr( (string) $y ) . '"' . selected( $pick_year, (string) $y, false ) . ' class="is-future-year" data-future="1">' . esc_html( (string) $y ) . '</option>';
		}
		$html .= '</optgroup>';
	}
	$html .= '<optgroup label="Past &amp; present">';
	for ( $y = $now_year; $y >= 1888; $y-- ) {
		$html .= '<option value="' . esc_attr( (string) $y ) . '"' . selected( $pick_year, (string) $y, false ) . '>' . esc_html( (string) $y ) . '</option>';
	}
	$html .= '</optgroup>';
	$html .= '</select>';
	$html .= '<select id="abh-viewing-month-' . $index . '" class="abh-library-viewing-month" name="viewings[' . $index . '][month]" aria-label="Month">';
	$html .= '<option value="">Month</option>';
	for ( $mo = 1; $mo <= 12; $mo++ ) {
		$val   = sprintf( '%02d', $mo );
		$label = date_i18n( 'M', mktime( 0, 0, 0, $mo, 1, 2000 ) );
		$html .= '<option value="' . esc_attr( $val ) . '"' . selected( $month, $val, false ) . '>' . esc_html( $label ) . '</option>';
	}
	$html .= '</select>';
	$html .= '<select id="abh-viewing-day-' . $index . '" class="abh-library-viewing-day" name="viewings[' . $index . '][day]" aria-label="Day"' . ( $month === '' ? ' disabled' : '' ) . '>';
	$html .= '<option value="">Day</option>';
	for ( $d = 1; $d <= $days_in; $d++ ) {
		$val = sprintf( '%02d', $d );
		$wd  = ( $month !== '' )
			? date_i18n( 'D', mktime( 12, 0, 0, (int) $month, $d, (int) $pick_year ) )
			: '';
		$day_label = $wd !== '' ? $wd . ' ' . $d : (string) $d;
		$html     .= '<option value="' . esc_attr( $val ) . '"' . selected( $day, $val, false ) . '>' . esc_html( $day_label ) . '</option>';
	}
	$html .= '</select>';
	$html .= '</div>';
	$html    .= '<select id="abh-viewing-format-' . $index . '" class="abh-library-viewing-format-input" name="viewings[' . $index . '][format]" aria-label="Format">';
	$html    .= '<option value="">Select format</option>';
	foreach ( $choices as $choice ) {
		$html .= '<option value="' . esc_attr( $choice ) . '"' . selected( $select, $choice, false ) . '>' . esc_html( $choice ) . '</option>';
	}
	$html .= '</select>';
	$html .= '<button type="button" class="abh-library-viewing-remove" aria-label="Remove viewing">&times;</button>';
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_library_actions_markup' ) ) {
function abh_library_actions_markup() {
	if ( ! is_user_logged_in() ) {
		$guest = function_exists( 'abh_guest_log_markup' ) ? abh_guest_log_markup() : '';
		if ( $guest !== '' ) {
			return '<div class="abh-library-actions is-ready">' . $guest . "</div>";
		}
		return '';
	}
	$entry_url  = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	$tmdb       = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	$in_library = false;
	$row        = null;
	if ( $tmdb !== '' && function_exists( 'abh_library_get_by_tmdb' ) ) {
		$row = abh_library_get_by_tmdb( get_current_user_id(), $tmdb );
		if ( $row && ! empty( $row['id'] ) ) {
			$in_library = true;
			if ( function_exists( 'abh_library_movie_url' ) ) {
				$movie_url = abh_library_movie_url( $row );
				if ( $movie_url !== '' ) {
					$entry_url = $movie_url;
				}
			} elseif ( function_exists( 'abh_library_entry_url' ) ) {
				$entry_url = abh_library_entry_url( $row['id'] );
			}
		}
	}
	$queued = $row && function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row );
	$icon_fn = function_exists( 'abh_library_action_icon' ) ? 'abh_library_action_icon' : null;
	$add    = is_singular( 'movie' )
		? ''
		: '<button type="button" class="abh-icon-btn abh-library-add" aria-label="Next Up">'
			. ( $icon_fn ? $icon_fn( 'queue' ) : '' )
			. ( function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( 'Next Up' ) : '<span class="abh-icon-tip" aria-hidden="true">Next Up</span>' ) . '</button>';
	$button = is_singular( 'movie' ) ? '' : '<button type="button" class="abh-icon-btn abh-icon-btn-danger abh-remove-library abh-library-remove-link" aria-label="Clear">'
		. ( $icon_fn ? $icon_fn( 'clear' ) : '' )
		. ( function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( 'Clear' ) : '<span class="abh-icon-tip" aria-hidden="true">Clear</span>' ) . '</button>';
	$visit  = is_singular( 'movie' ) ? '' : '<a class="abh-icon-btn abh-icon-btn-active abh-visit-library" href="' . esc_url( $entry_url ) . '" aria-label="View entry">'
		. ( $icon_fn ? $icon_fn( 'pencil' ) : '' )
		. ( function_exists( 'abh_icon_tip_html' ) ? abh_icon_tip_html( 'View entry' ) : '<span class="abh-icon-tip" aria-hidden="true">View entry</span>' ) . '</a>';
	$add_h  = $queued ? ' hidden' : '';
	$rem_h  = ( $in_library && $button !== '' ) ? '' : ' hidden';
	$html = '<div class="abh-library-actions is-ready">';
	if ( $add !== '' ) {
		$html .= '<span class="abh-library-add-wrap"' . $add_h . '>' . $add . '</span>';
	}
	if ( $visit !== '' || $button !== '' ) {
		$html .= '<span class="abh-library-remove-wrap"' . $rem_h . '>' . $visit . $button . '</span>';
	}
	$html .= '</div>';
	return $html;
}
}

add_action( "wp_ajax_abh_library_status", function () {
	check_ajax_referer( "abh_library", "nonce" );
	if ( ! is_user_logged_in() ) {
		wp_send_json_success( array( "in_library" => false ) );
	}
	$path = isset( $_POST["path"] ) ? wp_unslash( $_POST["path"] ) : "";
	$ids  = abh_library_entry_ids_for_path( $path );
	$entry_id = ! empty( $ids ) ? (int) $ids[0] : 0;
	$row      = $entry_id && function_exists( 'abh_library_get' ) ? abh_library_get( $entry_id, get_current_user_id() ) : null;
	wp_send_json_success(
		array(
			"in_library" => $entry_id > 0,
			"queued"     => $row && function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $row ),
			"entry_id"   => $entry_id,
			"entry_url"  => $entry_id && function_exists( "abh_library_entry_url" ) ? abh_library_entry_url( $entry_id ) : "",
		)
	);
} );

add_action( "wp_ajax_abh_remove_from_library", function () {
	check_ajax_referer( "abh_library", "nonce" );
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( "message" => "Please sign in." ), 401 );
	}

	$ids = array();
	$entry_id = isset( $_POST["entry_id"] ) ? absint( $_POST["entry_id"] ) : 0;
	if ( $entry_id ) {
		$row = function_exists( 'abh_library_get' ) ? abh_library_get( $entry_id, get_current_user_id() ) : null;
		if ( ! $row ) {
			wp_send_json_error( array( "message" => "Not found." ), 403 );
		}
		$ids[] = $entry_id;
	} else {
		$path = isset( $_POST["path"] ) ? wp_unslash( $_POST["path"] ) : "";
		$ids  = abh_library_entry_ids_for_path( $path );
	}

	$unqueue = isset( $_POST['unqueue'] ) && (string) wp_unslash( $_POST['unqueue'] ) === '1';
	$someday = isset( $_POST['someday'] ) && (string) wp_unslash( $_POST['someday'] ) === '1';
	$unwatch = isset( $_POST['unwatch'] ) && (string) wp_unslash( $_POST['unwatch'] ) === '1';
	$picks_restore = null;
	foreach ( $ids as $id ) {
		if ( $unqueue && function_exists( 'abh_library_unqueue' ) ) {
			$unqueued = abh_library_unqueue( $id, get_current_user_id() );
			if ( ! $picks_restore && is_array( $unqueued ) && ! empty( $unqueued['picks_restore'] ) ) {
				$picks_restore = $unqueued['picks_restore'];
			}
		} elseif ( $someday && function_exists( 'abh_library_leave_someday' ) ) {
			abh_library_leave_someday( $id, get_current_user_id() );
		} elseif ( $unwatch && function_exists( 'abh_library_leave_watched' ) ) {
			abh_library_leave_watched( $id, get_current_user_id() );
		} else {
			abh_library_delete_row( $id, get_current_user_id() );
		}
	}
	$payload = array(
		'removed' => count( $ids ),
		'counts'  => function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts( get_current_user_id() ) : array(),
	);
	if ( $picks_restore ) {
		$payload['picks_restore'] = $picks_restore;
	}
	if ( function_exists( 'abh_shelf_collect_items' ) && function_exists( 'abh_shelf_boxes_html' ) ) {
		$shelf_items             = abh_shelf_collect_items();
		$payload['nextup_html']  = abh_shelf_boxes_html( $shelf_items, 'modal' );
	}
	if ( function_exists( 'abh_home_recent_ajax_payload' ) ) {
		$payload = array_merge( $payload, abh_home_recent_ajax_payload() );
	}
	wp_send_json_success( $payload );
} );

add_action(
	'wp_ajax_abh_library_queue_order',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$raw = isset( $_POST['ids'] ) ? wp_unslash( $_POST['ids'] ) : array();
		if ( is_string( $raw ) ) {
			$try = json_decode( $raw, true );
			$raw = is_array( $try ) ? $try : explode( ',', $raw );
		}
		$ids = array();
		foreach ( (array) $raw as $id ) {
			$id = absint( $id );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		if ( ! $ids || ! function_exists( 'abh_library_reorder_queue' ) ) {
			wp_send_json_error( array( 'message' => 'Nothing to reorder.' ), 400 );
		}
		abh_library_reorder_queue( get_current_user_id(), $ids );
		wp_send_json_success( array( 'count' => count( $ids ) ) );
	}
);

if ( ! function_exists( 'abh_library_note_comment_text' ) ) {
/**
 * Fold text down to something a note and a stored comment can be compared on.
 *
 * Comment content is kses-filtered on the way in, so quotes and ampersands come
 * back HTML-encoded; decoding both sides lets a plain-text note be matched with
 * the comment it produced.
 *
 * @param string $value Text.
 * @return string
 */
function abh_library_note_comment_text( $value ) {
	$value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $value ) );
}
}

if ( ! function_exists( 'abh_library_note_comment_exists' ) ) {
/**
 * This member's comment on the movie that already carries the note text.
 *
 * Keeps a note that is saved twice, or saved again after a re-render, from
 * posting the same comment twice.
 *
 * @param int    $post_id Movie post ID.
 * @param string $text    Note text.
 * @return WP_Comment|null
 */
function abh_library_note_comment_exists( $post_id, $text ) {
	$want = abh_library_note_comment_text( $text );
	if ( ! $post_id || $want === '' ) {
		return null;
	}
	$found = get_comments(
		array(
			'post_id' => (int) $post_id,
			'user_id' => get_current_user_id(),
			'status'  => array( 'approve', 'hold' ),
			'type'    => 'comment',
			'number'  => 100,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		)
	);
	foreach ( $found as $comment ) {
		if ( abh_library_note_comment_text( $comment->comment_content ) === $want ) {
			return $comment;
		}
	}
	return null;
}
}

if ( ! function_exists( 'abh_library_note_linked_comment_id' ) ) {
/**
 * Public comment this member already posted from a journal note with this text.
 *
 * @param string $text    Note text.
 * @param int    $post_id Movie post ID.
 * @return int Comment ID, or 0.
 */
function abh_library_note_linked_comment_id( $text, $post_id = 0 ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || trim( (string) $text ) === '' ) {
		return 0;
	}
	$found = function_exists( 'abh_library_note_comment_exists' )
		? abh_library_note_comment_exists( $post_id, $text )
		: null;
	return $found ? (int) $found->comment_ID : 0;
}
}

if ( ! function_exists( 'abh_library_note_comment_li_html' ) ) {
/**
 * One approved comment as a movie-page list item, for live insert after save.
 *
 * @param int|WP_Comment $comment Comment ID or object.
 * @return string
 */
function abh_library_note_comment_li_html( $comment ) {
	$comment = get_comment( $comment );
	if ( ! $comment || '1' !== (string) $comment->comment_approved ) {
		return '';
	}
	ob_start();
	wp_list_comments(
		array(
			'style'       => 'ol',
			'short_ping'  => true,
			'avatar_size' => 55,
			'echo'        => true,
		),
		array( $comment )
	);
	return trim( (string) ob_get_clean() );
}
}

if ( ! function_exists( 'abh_library_note_comment_post' ) ) {
/**
 * Post one note as a comment on its movie.
 *
 * The note stays private: this is an ordinary comment by the signed-in member,
 * so moderation, flood control, kses and mention emails run exactly as they do
 * for the movie page's comment form.
 *
 * @param string $tmdb       Movie TMDB id.
 * @param string $text       Note text.
 * @param int    $index      Row index in the submitted notes, for the client.
 * @param int    $comment_id Existing comment to update, if this note already posted one.
 * @param bool   $share      True when the Share as comment box is ticked.
 * @return array{index:int,status:string,comment_id:int,url:string,message:string,html:string}
 */
function abh_library_note_comment_post( $tmdb, $text, $index, $comment_id = 0, $share = true ) {
	$row = array(
		'index'      => (int) $index,
		'status'     => 'error',
		'comment_id' => 0,
		'url'        => '',
		'message'    => '',
		'html'       => '',
	);
	$fill = function ( $comment, $status ) use ( &$row ) {
		$approved          = $comment && '1' === (string) $comment->comment_approved;
		$row['status']     = $status;
		$row['comment_id'] = $comment ? (int) $comment->comment_ID : 0;
		$row['url']        = $approved ? (string) get_comment_link( $comment ) : '';
		$row['message']    = $approved ? '' : 'It is awaiting moderation.';
		$row['html']       = $approved && function_exists( 'abh_library_note_comment_li_html' )
			? abh_library_note_comment_li_html( $comment )
			: '';
		return $row;
	};
	$post_id = function_exists( 'abh_movie_post_id_from_tmdb' ) ? (int) abh_movie_post_id_from_tmdb( $tmdb ) : 0;
	if ( ! $post_id ) {
		$row['message'] = 'No movie page to comment on.';
		return $row;
	}
	if ( ! comments_open( $post_id ) ) {
		$row['status']  = 'closed';
		$row['message'] = 'Comments are closed on this movie.';
		return $row;
	}
	$owned = null;
	$comment_id = (int) $comment_id;
	if ( $comment_id > 0 ) {
		$owned = get_comment( $comment_id );
		$can   = $owned
			&& (int) $owned->comment_post_ID === $post_id
			&& function_exists( 'abh_comment_user_can_manage' )
			&& abh_comment_user_can_manage( $owned );
		if ( ! $can ) {
			$owned      = null;
			$comment_id = 0;
		}
	}
	if ( $owned ) {
		if ( abh_library_note_comment_text( $owned->comment_content ) === abh_library_note_comment_text( $text ) ) {
			return $share ? $fill( $owned, 'already' ) : $fill( $owned, 'skip' );
		}
		if ( function_exists( 'abh_comment_update_content' ) ) {
			$updated = abh_comment_update_content( $comment_id, $text );
			if ( is_wp_error( $updated ) ) {
				$row['message'] = $updated->get_error_message();
				return $row;
			}
			return $fill( get_comment( $comment_id ), 'updated' );
		}
	}
	$existing = abh_library_note_comment_exists( $post_id, $text );
	if ( $existing ) {
		return $share ? $fill( $existing, 'already' ) : $fill( $existing, 'skip' );
	}
	if ( ! $share ) {
		$row['status'] = 'skip';
		return $row;
	}
	$user       = wp_get_current_user();
	$comment_id = wp_new_comment(
		array(
			'comment_post_ID'      => $post_id,
			'comment_content'      => $text,
			'comment_parent'       => 0,
			'comment_type'         => 'comment',
			'user_id'              => (int) $user->ID,
			'comment_author'       => (string) $user->display_name,
			'comment_author_email' => (string) $user->user_email,
			'comment_author_url'   => '',
		),
		true
	);
	if ( is_wp_error( $comment_id ) ) {
		$row['message'] = $comment_id->get_error_message();
		return $row;
	}
	$comment  = get_comment( (int) $comment_id );
	$approved = $comment && '1' === (string) $comment->comment_approved;
	return $fill( $comment, $approved ? 'posted' : 'pending' );
}
}

if ( ! function_exists( 'abh_library_publish_note_comments' ) ) {
/**
 * Post every checked journal note as a comment and describe what happened.
 *
 * Rows are matched to the saved notes by position: both come from the journal
 * form in DOM order, and abh_library_note_rows_from_text splits the submitted
 * notes the same way the client joined them.
 *
 * @param string $tmdb  Movie TMDB id.
 * @param string $notes Submitted notes (rows joined with a blank line).
 * @param mixed  $flags "1"/"0" per row, JSON string or array.
 * @param mixed  $ids   Comment IDs per row, JSON string or array.
 * @return array{rows:array,notice:string,anchor:string}
 */
function abh_library_publish_note_comments( $tmdb, $notes, $flags, $ids = array() ) {
	$out = array(
		'rows'   => array(),
		'notice' => '',
		'anchor' => '',
	);
	if ( is_string( $flags ) ) {
		$flags = json_decode( $flags, true );
	}
	if ( ! is_array( $flags ) ) {
		$flags = array();
	}
	if ( is_string( $ids ) ) {
		$ids = json_decode( $ids, true );
	}
	if ( ! is_array( $ids ) ) {
		$ids = array();
	}
	if ( ! is_string( $notes ) ) {
		$notes = '';
	}
	foreach ( abh_library_note_rows_from_text( $notes ) as $index => $text ) {
		$text = trim( (string) $text );
		if ( $text === '' ) {
			continue;
		}
		$comment_id = isset( $ids[ $index ] ) ? (int) $ids[ $index ] : 0;
		$share      = ! empty( $flags[ $index ] );
		if ( $comment_id < 1 && ! $share ) {
			continue;
		}
		$posted = abh_library_note_comment_post( $tmdb, $text, (int) $index, $comment_id, $share );
		if ( 'skip' === $posted['status'] ) {
			continue;
		}
		$out['rows'][] = $posted;
	}
	if ( ! $out['rows'] ) {
		return $out;
	}
	$published = 0;
	$pending   = 0;
	$already   = 0;
	$updated   = 0;
	$problems  = array();
	foreach ( $out['rows'] as $row ) {
		if ( 'posted' === $row['status'] ) {
			$published++;
		} elseif ( 'pending' === $row['status'] ) {
			$published++;
			$pending++;
		} elseif ( 'updated' === $row['status'] ) {
			$updated++;
			if ( strpos( (string) $row['message'], 'awaiting moderation' ) !== false ) {
				$pending++;
			}
		} elseif ( 'already' === $row['status'] ) {
			$already++;
		} elseif ( $row['message'] !== '' && ! in_array( $row['message'], $problems, true ) ) {
			$problems[] = $row['message'];
		}
	}
	$bits = array();
	if ( 1 === $published ) {
		$bits[] = 'Posted as a comment.';
	} elseif ( $published > 1 ) {
		$bits[] = sprintf( 'Posted %d notes as comments.', $published );
	}
	if ( 1 === $updated ) {
		$bits[] = 'Comment updated.';
	} elseif ( $updated > 1 ) {
		$bits[] = sprintf( '%d comments updated.', $updated );
	}
	if ( 1 === $pending ) {
		$bits[] = ( 1 === $published || 1 === $updated ) ? 'It is awaiting moderation.' : 'One is awaiting moderation.';
	} elseif ( $pending > 1 ) {
		$bits[] = sprintf( '%d are awaiting moderation.', $pending );
	}
	if ( 1 === $already ) {
		$bits[] = 'Already posted as a comment.';
	} elseif ( $already > 1 ) {
		$bits[] = sprintf( '%d were already posted as comments.', $already );
	}
	if ( $problems ) {
		$bits[] = 'Not posted: ' . implode( ' ', $problems );
	}
	$post_id       = function_exists( 'abh_movie_post_id_from_tmdb' ) ? (int) abh_movie_post_id_from_tmdb( $tmdb ) : 0;
	$out['notice'] = implode( ' ', $bits );
	$out['anchor'] = $post_id ? get_permalink( $post_id ) . '#comments' : '';
	return $out;
}
}

add_action(
	'wp_ajax_abh_save_library',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$tmdb     = isset( $_POST['tmdb_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb_id'] ) ) : '';
		if ( $entry_id ) {
			$owned = function_exists( 'abh_library_get' ) ? abh_library_get( $entry_id, get_current_user_id() ) : null;
			if ( ! $owned ) {
				wp_send_json_error( array( 'message' => 'Journal entry not found.' ), 404 );
			}
			$tmdb = $owned['tmdb_id'];
		}
		if ( $tmdb === '' && ! empty( $_POST['path'] ) ) {
			$tmdb = function_exists( 'abh_library_tmdb_from_path' ) ? abh_library_tmdb_from_path( wp_unslash( $_POST['path'] ) ) : '';
		}
		if ( $tmdb === '' && ! empty( $_POST['movie_post_id'] ) ) {
			$from_post = absint( $_POST['movie_post_id'] );
			if ( $from_post > 0 ) {
				$tmdb = function_exists( 'abh_normalize_tmdb_id' )
					? abh_normalize_tmdb_id( get_post_meta( $from_post, 'cf_tmdb_id', true ) )
					: preg_replace( '/[^0-9]/', '', (string) get_post_meta( $from_post, 'cf_tmdb_id', true ) );
			}
		}
		$tmdb = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( $tmdb === '' ) {
			error_log( 'abh_save_library: missing movie for path=' . ( isset( $_POST['path'] ) ? wp_unslash( $_POST['path'] ) : '' ) . ' entry_id=' . $entry_id . ' movie_post_id=' . ( isset( $_POST['movie_post_id'] ) ? absint( $_POST['movie_post_id'] ) : 0 ) );
			wp_send_json_error( array( 'message' => 'Missing movie. Reload the page and try again.' ), 400 );
		}
		$has_watched = array_key_exists( 'watched', $_POST );
		$watched     = $has_watched && ! empty( $_POST['watched'] );
		$viewings    = array();
		if ( isset( $_POST['viewings'] ) ) {
			$raw = wp_unslash( $_POST['viewings'] );
			if ( is_string( $raw ) ) {
				$try = json_decode( $raw, true );
				$viewings = is_array( $try ) ? $try : array();
			} elseif ( is_array( $raw ) ) {
				$viewings = $raw;
			}
		}
		$has_viewing_log = false;
		$has_saw_date    = false;
		foreach ( $viewings as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$date   = isset( $item['watched_at'] ) ? trim( (string) $item['watched_at'] ) : '';
			if ( $date === '' && isset( $item['date'] ) ) {
				$date = trim( (string) $item['date'] );
			}
			$format = isset( $item['format'] ) ? trim( (string) $item['format'] ) : '';
			if ( $date !== '' || $format !== '' ) {
				$has_viewing_log = true;
			}
			if ( $date !== '' && function_exists( 'abh_library_watched_at_is_future' ) && ! abh_library_watched_at_is_future( $date ) ) {
				$has_saw_date = true;
			} elseif ( $date !== '' && ! function_exists( 'abh_library_watched_at_is_future' ) ) {
				$has_saw_date = true;
			}
		}
		// A completed (not-future) watch date marks Saw it. Future dates stay
		// schedules until they tap the eye. Next Up is left as-is unless posted.
		$save = array(
			'tmdb_id' => $tmdb,
		);
		if ( isset( $_POST['notes'] ) ) {
			$save['notes'] = wp_unslash( $_POST['notes'] );
		}
		if ( array_key_exists( 'loved', $_POST ) ) {
			$save['loved'] = ! empty( $_POST['loved'] ) ? 1 : 0;
		}
		if ( $has_saw_date ) {
			$save['watched'] = 1;
		} elseif ( $has_watched ) {
			$save['watched'] = $watched ? 1 : 0;
		} elseif ( ! $has_viewing_log ) {
			$save['queued'] = 1;
		}
		if ( isset( $_POST['viewings'] ) ) {
			$save['viewings'] = $viewings;
		}
		if ( array_key_exists( 'queued', $_POST ) ) {
			$save['queued'] = ! empty( $_POST['queued'] ) ? 1 : 0;
		}
		// Queue origin: picks / featured / catalog / someday / watched.
		$from_picks    = isset( $_POST['from_picks'] ) && (string) wp_unslash( $_POST['from_picks'] ) === '1';
		$queue_origin  = isset( $_POST['queue_origin'] ) ? sanitize_key( (string) wp_unslash( $_POST['queue_origin'] ) ) : '';
		if ( $from_picks ) {
			$queue_origin = 'picks';
		}
		if ( $from_picks && ! empty( $save['queued'] ) && ! $has_viewing_log ) {
			$save['watched'] = null;
		}
		$clear_journal = ! $watched && isset( $_POST['clear_journal'] ) && (string) wp_unslash( $_POST['clear_journal'] ) === '1';
		if ( $clear_journal ) {
			$save['notes']         = '';
			$save['rating']        = null;
			$save['loved']         = 0;
			$save['viewings']      = array();
			$save['clear_journal'] = 1;
		}
		$picks_restore = null;
		$user_id       = get_current_user_id();
		if ( ! empty( $save['queued'] ) ) {
			$existing_queue = function_exists( 'abh_library_get_by_tmdb' ) ? abh_library_get_by_tmdb( $user_id, $tmdb ) : null;
			$already_queued = $existing_queue && function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $existing_queue );
			$limit          = defined( 'ABH_LIBRARY_QUEUE_LIMIT' ) ? ABH_LIBRARY_QUEUE_LIMIT : 4;
			if ( ! $already_queued && function_exists( 'abh_library_queue_count' ) && abh_library_queue_count( $user_id ) >= $limit ) {
				$replace = isset( $_POST['replace_id'] ) ? absint( $_POST['replace_id'] ) : 0;
				$old     = $replace ? abh_library_get( $replace, $user_id ) : null;
				if ( $old ) {
					// Same put-back as removing from Next Up elsewhere: watched
					// rewatch stays Watched, Someday returns to the stack, and a
					// never-marked queue row leaves the library and becomes the
					// front selection in Picks.
					if ( function_exists( 'abh_library_unqueue' ) ) {
						$unqueued = abh_library_unqueue( $replace, $user_id );
						if ( is_array( $unqueued ) && ! empty( $unqueued['picks_restore'] ) ) {
							$picks_restore = $unqueued['picks_restore'];
						}
					}
				} else {
					wp_send_json_success(
						array(
							'queue_full' => true,
							'items'      => function_exists( 'abh_library_queue_items' ) ? abh_library_queue_items( $user_id, $limit ) : array(),
						)
					);
				}
			}
		}
		// Leave Next Up without forcing Someday (queued=0, watched omitted):
		// same put-back as queue-full / remove unqueue, including never-marked
		// rows that delete and restore as the front Pick.
		$leave_queue_only = array_key_exists( 'queued', $save ) && empty( $save['queued'] ) && ! array_key_exists( 'watched', $save );
		$row              = null;
		if ( $leave_queue_only && function_exists( 'abh_library_unqueue' ) ) {
			$existing_leave = $entry_id
				? abh_library_get( $entry_id, $user_id )
				: ( function_exists( 'abh_library_get_by_tmdb' ) ? abh_library_get_by_tmdb( $user_id, $tmdb ) : null );
			if ( $existing_leave && function_exists( 'abh_library_row_queued' ) && abh_library_row_queued( $existing_leave ) ) {
				$unqueued = abh_library_unqueue( (int) $existing_leave['id'], $user_id );
				if ( is_wp_error( $unqueued ) ) {
					error_log( 'abh_save_library: ' . $unqueued->get_error_message() );
					wp_send_json_error( array( 'message' => $unqueued->get_error_message() ), 500 );
				}
				if ( is_array( $unqueued ) && ! empty( $unqueued['picks_restore'] ) ) {
					$picks_restore = $unqueued['picks_restore'];
				}
				if ( is_array( $unqueued ) && empty( $unqueued['deleted'] ) ) {
					$row = $unqueued;
				}
			} else {
				$row = abh_library_save( $user_id, $save );
			}
		} else {
			$row = abh_library_save( $user_id, $save );
		}
		if ( is_wp_error( $row ) ) {
			error_log( 'abh_save_library: ' . $row->get_error_message() );
			wp_send_json_error( array( 'message' => $row->get_error_message() ), 500 );
		}
		if ( ! empty( $save['queued'] ) && function_exists( 'abh_library_remember_queue_origin' ) ) {
			$origin = $queue_origin;
			if ( $origin === '' ) {
				if ( array_key_exists( 'watched', $save ) && $save['watched'] === null ) {
					$origin = 'catalog';
				} elseif ( ! empty( $save['watched'] ) ) {
					$origin = 'watched';
				} elseif ( array_key_exists( 'watched', $save ) && (int) $save['watched'] === 0 ) {
					$origin = 'someday';
				} else {
					$existing_origin = function_exists( 'abh_library_get_by_tmdb' ) ? abh_library_get_by_tmdb( $user_id, $tmdb ) : null;
					if ( $existing_origin && function_exists( 'abh_library_row_watched' ) ) {
						$was = abh_library_row_watched( $existing_origin );
						$origin = $was === 1 ? 'watched' : ( $was === 0 ? 'someday' : 'catalog' );
					} else {
						$origin = 'catalog';
					}
				}
			}
			if ( in_array( $origin, array( 'picks', 'featured', 'catalog', 'someday', 'watched' ), true ) ) {
				abh_library_remember_queue_origin( $user_id, $tmdb, $origin );
			}
		}
		$want_shelf = isset( $_POST['return_shelf'] ) && (string) wp_unslash( $_POST['return_shelf'] ) === '1';
		$want_entry = isset( $_POST['return_entry'] ) && (string) wp_unslash( $_POST['return_entry'] ) === '1';
		$want_tile  = isset( $_POST['return_tile'] ) && (string) wp_unslash( $_POST['return_tile'] ) === '1';
		$need_card  = $want_tile || $want_entry;
		$enriched   = ( $row && $need_card && function_exists( 'abh_library_enrich' ) ) ? abh_library_enrich( $row ) : $row;
		// Checked note rows are published as comments only after the journal
		// itself is saved, so a failed save never posts anything. Picks Next Up
		// does not send notes, so skip the parse on that hot path.
		$comments = array( 'rows' => array(), 'notice' => '', 'anchor' => '' );
		if ( ( isset( $_POST['notes'] ) || isset( $_POST['note_comment'] ) || isset( $_POST['note_comment_ids'] ) ) && function_exists( 'abh_library_publish_note_comments' ) ) {
			$comments = abh_library_publish_note_comments(
				$tmdb,
				isset( $_POST['notes'] ) ? wp_unslash( $_POST['notes'] ) : '',
				isset( $_POST['note_comment'] ) ? wp_unslash( $_POST['note_comment'] ) : array(),
				isset( $_POST['note_comment_ids'] ) ? wp_unslash( $_POST['note_comment_ids'] ) : array()
			);
		}
		$shelf_html  = '';
		$nextup_html = '';
		$tile_html   = '';
		// Always refresh Next Up chrome after a library save so listing /
		// hover queue toggles can paint the dock without return_shelf=1.
		if ( function_exists( 'abh_shelf_collect_items' ) && function_exists( 'abh_shelf_boxes_html' ) ) {
			$shelf_items = abh_shelf_collect_items();
			$nextup_html = abh_shelf_boxes_html( $shelf_items, 'modal' );
			if ( $want_shelf ) {
				$shelf_html = abh_shelf_boxes_html( $shelf_items );
			}
		}
		$on_stack = $row
			&& function_exists( 'abh_library_row_watched' ) && abh_library_row_watched( $row ) === 0
			&& ( ! function_exists( 'abh_library_row_queued' ) || ! abh_library_row_queued( $row ) );
		if ( $want_tile && $on_stack && function_exists( 'abh_library_tile_markup' ) ) {
			$tile_html = abh_library_tile_markup(
				$enriched,
				array(
					'hover_icons'  => true,
					'someday'      => true,
				)
			);
		}
		$home_html = array();
		if ( isset( $_POST['return_recent'] ) && (string) wp_unslash( $_POST['return_recent'] ) === '1' ) {
			$home_html = function_exists( 'abh_home_recent_ajax_payload' ) ? abh_home_recent_ajax_payload() : array();
		}
		$item = ( $row && function_exists( 'abh_library_item_payload' ) ) ? abh_library_item_payload( $row ) : $row;
		if ( $on_stack && is_array( $item ) && ! empty( $item['movie_post_id'] ) && function_exists( 'abh_conjure_pills_for_post' ) ) {
			$item['conjure_pills'] = abh_conjure_pills_for_post( (int) $item['movie_post_id'] );
		}
		$journal_src = null;
		if ( ! empty( $comments['rows'] ) && $row && function_exists( 'abh_movie_page_journal_view_markup' ) ) {
			$journal_src = $need_card && $enriched ? $enriched : ( function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $row ) : $row );
		}
		$payload = array(
			'item' => $item,
			'counts' => function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts( get_current_user_id() ) : array(),
			'tile_html'  => $tile_html,
			// The entry page swaps in this re-rendered card after a save so a
			// note video already playing keeps running. Notes are linkified and
			// video URLs become embeds server-side, so the client cannot rebuild it.
			'entry_html' => ( $row && $want_entry && function_exists( 'abh_library_entry_markup' ) ) ? abh_library_entry_markup( $enriched ) : '',
			// Movie pages skip a reload when a note became a comment so the
			// notice can stay. Swap the journal view in from this markup so
			// the saved note is a real card (pencil included) rather than the
			// parked editor row.
			'journal_html' => $journal_src ? abh_movie_page_journal_view_markup( $journal_src ) : '',
			// Report on the notes that went out as comments on the movie.
			'comments'        => $comments['rows'],
			'comment_notice'  => $comments['notice'],
			'comments_anchor' => $comments['anchor'],
		);
		$payload['nextup_html'] = $nextup_html;
		if ( $want_shelf ) {
			$payload['shelf_html'] = $shelf_html;
		}
		if ( $picks_restore ) {
			$payload['picks_restore'] = $picks_restore;
		}
		foreach ( $home_html as $home_key => $home_val ) {
			$payload[ $home_key ] = $home_val;
		}
		wp_send_json_success( $payload );
	}
);

add_action(
	'wp_ajax_abh_library_mark_watch',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$user_id  = get_current_user_id();
		$watched  = isset( $_POST['watched'] ) && (string) wp_unslash( $_POST['watched'] ) === '1';
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$row      = $entry_id ? abh_library_get( $entry_id, $user_id ) : null;
		$tmdb     = isset( $_POST['tmdb_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb_id'] ) ) : '';
		$tmdb     = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( ! $row && $tmdb !== '' ) {
			$row = abh_library_get_by_tmdb( $user_id, $tmdb );
		}
		if ( ! $row && $tmdb === '' ) {
			wp_send_json_error( array( 'message' => 'Journal entry not found.' ), 404 );
		}
		$viewings = null;
		if ( $watched ) {
			$viewings = array();
			if ( $row && function_exists( 'abh_library_viewings_for_row' ) ) {
				$viewings = abh_library_viewings_for_row( (int) $row['id'] );
			}
			if ( ! $viewings ) {
				$viewings = array();
			}
		}
		$payload = array(
			'tmdb_id' => $row ? $row['tmdb_id'] : $tmdb,
			'watched' => $watched ? 1 : 0,
		);
		if ( is_array( $viewings ) ) {
			$payload['viewings'] = $viewings;
		}
		// Watched and Next Up can overlap; Put back clears the queue manually.
		if ( isset( $_POST['queued'] ) ) {
			$payload['queued'] = (string) wp_unslash( $_POST['queued'] ) === '1' ? 1 : 0;
		} elseif ( ! $watched ) {
			$payload['queued'] = 0;
		}
		if ( ! $watched && ! empty( $payload['queued'] ) && function_exists( 'abh_library_remember_queue_origin' ) ) {
			abh_library_remember_queue_origin( $user_id, (string) $payload['tmdb_id'], 'someday' );
		}
		if ( ! $watched ) {
			$payload['loved'] = 0;
		}
		// Explicit Clear still wipes the journal. A plain Saw it → Someday
		// unwatch keeps notes, rating, and scheduled dates; past watch dates go.
		if ( ! $watched && isset( $_POST['clear_journal'] ) && (string) wp_unslash( $_POST['clear_journal'] ) === '1' ) {
			$payload['notes']         = '';
			$payload['rating']        = null;
			$payload['loved']         = 0;
			$payload['viewings']      = array();
			$payload['clear_journal'] = 1;
		}
		$saved = abh_library_save( $user_id, $payload );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 500 );
		}
		$out = array(
			'item'   => function_exists( 'abh_library_item_payload' ) ? abh_library_item_payload( $saved ) : $saved,
			'counts' => function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts( $user_id ) : array(),
		);
		// Movie-page Saw it / leave-queue needs an immediate Next Up dock
		// refresh without a full reload.
		if ( function_exists( 'abh_shelf_collect_items' ) && function_exists( 'abh_shelf_boxes_html' ) ) {
			$shelf_items         = abh_shelf_collect_items();
			$out['nextup_html']  = abh_shelf_boxes_html( $shelf_items, 'modal' );
			$out['shelf_html']   = abh_shelf_boxes_html( $shelf_items );
		}
		wp_send_json_success( $out );
	}
);

add_action(
	'wp_ajax_abh_library_calendar_year',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$year     = isset( $_POST['year'] ) ? sanitize_text_field( wp_unslash( $_POST['year'] ) ) : '';
		$from     = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		if ( ! function_exists( 'abh_library_assign_watch_year' ) ) {
			wp_send_json_error( array( 'message' => 'Calendar save is unavailable.' ), 500 );
		}
		$saved = abh_library_assign_watch_year( get_current_user_id(), $entry_id, $year, $from );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 400 );
		}
		wp_send_json_success(
			array(
				'entry_id'   => $entry_id,
				'watched_at' => function_exists( 'abh_library_sanitize_watched_at' )
					? abh_library_sanitize_watched_at( $year )
					: $year,
				'counts'     => function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts( get_current_user_id() ) : array(),
			)
		);
	}
);

add_action(
	'wp_ajax_abh_library_toggle_love',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$user_id  = get_current_user_id();
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$row      = $entry_id ? abh_library_get( $entry_id, $user_id ) : null;
		$tmdb     = isset( $_POST['tmdb_id'] ) ? sanitize_text_field( wp_unslash( $_POST['tmdb_id'] ) ) : '';
		$tmdb     = function_exists( 'abh_normalize_tmdb_id' ) ? abh_normalize_tmdb_id( $tmdb ) : preg_replace( '/[^0-9]/', '', $tmdb );
		if ( ! $row && $tmdb !== '' ) {
			$row = abh_library_get_by_tmdb( $user_id, $tmdb );
		}
		if ( ! $row && $tmdb === '' ) {
			wp_send_json_error( array( 'message' => 'Journal entry not found.' ), 404 );
		}
		$loved = $row && function_exists( 'abh_library_row_loved' ) ? ! abh_library_row_loved( $row ) : true;
		$already_saw = $row && function_exists( 'abh_library_row_watched' ) && abh_library_row_watched( $row ) === 1;
		// Saw it lists order by updated_at. A heart toggle must not touch that
		// stamp, or the film jumps to the front on the next refresh.
		if ( $row && $already_saw ) {
			global $wpdb;
			$ok = $wpdb->update(
				abh_library_table(),
				array( 'loved' => $loved ? 1 : 0 ),
				array(
					'id'      => (int) $row['id'],
					'user_id' => $user_id,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
			if ( false === $ok ) {
				wp_send_json_error( array( 'message' => 'Could not update love.' ), 500 );
			}
			$saved = abh_library_get( (int) $row['id'], $user_id );
		} else {
			$save = array(
				'tmdb_id' => $row ? $row['tmdb_id'] : $tmdb,
				'loved'   => $loved ? 1 : 0,
			);
			if ( $loved ) {
				$save['watched'] = 1;
				// Keep Next Up when loving; Put back clears the queue manually.
			} elseif ( ! $row ) {
				$save['watched'] = 0;
				$save['queued']  = 0;
			}
			$saved = abh_library_save( $user_id, $save );
		}
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'message' => $saved->get_error_message() ), 500 );
		}
		$enriched = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( $saved ) : $saved;
		$love_out = array(
			'loved'  => $loved,
			'item'   => function_exists( 'abh_library_item_payload' ) ? abh_library_item_payload( $enriched ) : $enriched,
			'counts' => function_exists( 'abh_library_list_counts' ) ? abh_library_list_counts( $user_id ) : array(),
		);
		if ( $loved && function_exists( 'abh_shelf_collect_items' ) && function_exists( 'abh_shelf_boxes_html' ) ) {
			$shelf_items              = abh_shelf_collect_items();
			$love_out['nextup_html']  = abh_shelf_boxes_html( $shelf_items, 'modal' );
			$love_out['shelf_html']   = abh_shelf_boxes_html( $shelf_items );
		}
		if ( isset( $_POST['return_recent'] ) && (string) wp_unslash( $_POST['return_recent'] ) === '1' ) {
			$love_out = array_merge( $love_out, function_exists( 'abh_home_recent_ajax_payload' ) ? abh_home_recent_ajax_payload() : array() );
		}
		wp_send_json_success( $love_out );
	}
);

add_action(
	'wp_ajax_abh_library_entry',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$id  = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$row = $id ? abh_library_enrich( abh_library_get( $id, get_current_user_id() ) ) : null;
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => 'Not found.' ), 404 );
		}
		wp_send_json_success( array( 'item' => abh_library_item_payload( $row ) ) );
	}
);

/* ── Someday Stack Conjure ── */
if ( ! function_exists( 'abh_conjure_shelf_sql' ) ) {
/**
 * Which of a member's rows Conjure may draw from.
 *
 * The shelf a pick can come from is Someday. Watched is out unless the member
 * asks to include films already seen. Next Up is out too: a queued film is
 * already the answer to "what next", so handing it back would be the tool
 * repeating the member instead of casting for them.
 *
 * The pool is the member's own shelf, never the catalog. A conjure is a pick
 * from the films someone meant to see — and the catalog is full of pages a disc
 * scan minted (Meet Joe Black, The Green Mile) that exist because a barcode was
 * read, not because the site means them. Drawing from the shelf means those can
 * only turn up when the member put them there.
 *
 * A film pinned with `from` is not this rule's business except when it has
 * already been marked Saw it: that pin is the member's ask from a film page,
 * and the handler may lead with a Next Up title. Watched stays out unless
 * Already seen is on. Conjure is "what should I watch", not a rerun of the
 * journal — until they ask for a rerun.
 *
 * This says which rows are on the shelf. Whether a film on it can be handed back
 * is a second question, asked by abh_conjure_pool_ids().
 *
 * One definition, read by both queries that need it — the picker (`$wpdb`
 * `FROM {library} l`) and the vibe pills the tab offers.
 */
function abh_conjure_shelf_sql( $include_seen = false ) {
	$someday = ! function_exists( 'abh_conjure_include_someday' ) || abh_conjure_include_someday();
	if ( ! $someday && $include_seen ) {
		return '( l.watched = 1 AND l.queued = 0 )';
	}
	if ( ! $someday ) {
		return '( 0 = 1 )';
	}
	if ( $include_seen ) {
		return '( l.queued = 0 )';
	}
	return '( l.watched != 1 AND l.queued = 0 )';
}
}

if ( ! function_exists( 'abh_conjure_from_allowed' ) ) {
/**
 * Whether a film-page `from` pin may lead the results.
 *
 * Next Up is the documented exception: the member asked from that queued
 * film, so it answers first without smuggling the rest of the queue. Watched
 * is not, unless they turned on Already seen.
 *
 * A film with no library row may still pin — they have not marked it Watched.
 *
 * @param int  $user_id       Member.
 * @param int  $post_id       Movie post id from `from`.
 * @param bool $include_seen  When true, a watched pin may lead the row.
 * @return bool
 */
function abh_conjure_from_allowed( $user_id, $post_id, $include_seen = false ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$post_id = (int) $post_id;
	if ( $user_id < 1 || $post_id < 1 ) {
		return false;
	}
	if ( ! function_exists( 'abh_library_table' ) ) {
		return false;
	}
	if ( function_exists( 'abh_library_table_ready' ) && ! abh_library_table_ready() ) {
		return false;
	}
	$row = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT watched FROM ' . abh_library_table() . ' WHERE user_id = %d AND movie_post_id = %d LIMIT 1',
			$user_id,
			$post_id
		),
		ARRAY_A
	);
	if ( ! $row ) {
		return true;
	}
	if ( $include_seen ) {
		return true;
	}
	if ( function_exists( 'abh_library_row_watched' ) ) {
		return abh_library_row_watched( $row ) !== 1;
	}
	return (int) $row['watched'] !== 1;
}
}

if ( ! defined( 'ABH_CONJURE_SHOWN_META' ) ) {
	define( 'ABH_CONJURE_SHOWN_META', 'abh_conjure_shown' );
}
if ( ! defined( 'ABH_CONJURE_SHOWN_CAP' ) ) {
	define( 'ABH_CONJURE_SHOWN_CAP', 800 );
}
if ( ! defined( 'ABH_CONJURE_SHOWN_LIMIT' ) ) {
	define( 'ABH_CONJURE_SHOWN_LIMIT', 3 );
}
if ( ! defined( 'ABH_CONJURE_RETIRE_TTL' ) ) {
	define( 'ABH_CONJURE_RETIRE_TTL', 6 * MONTH_IN_SECONDS );
}

if ( ! function_exists( 'abh_conjure_shown_log' ) ) {
/**
 * Per-film Conjure appearances for a member: count and last-shown time.
 *
 * @param int $user_id Member.
 * @return array<int,array{n:int,at:int}>
 */
function abh_conjure_shown_log( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$raw = get_user_meta( $user_id, ABH_CONJURE_SHOWN_META, true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $id => $row ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$n  = is_array( $row ) && isset( $row['n'] ) ? (int) $row['n'] : (int) $row;
		$at = is_array( $row ) && isset( $row['at'] ) ? (int) $row['at'] : 0;
		if ( $n < 1 ) {
			continue;
		}
		$out[ $id ] = array(
			'n'  => $n,
			'at' => max( 0, $at ),
		);
	}
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_retired_ids' ) ) {
/**
 * Films this member has been shown three times, still inside the rest window.
 *
 * @param int $user_id Member.
 * @return int[]
 */
function abh_conjure_retired_ids( $user_id ) {
	$limit = max( 1, (int) ABH_CONJURE_SHOWN_LIMIT );
	$ttl   = max( 1, (int) ABH_CONJURE_RETIRE_TTL );
	$now   = time();
	$ids   = array();
	foreach ( abh_conjure_shown_log( $user_id ) as $id => $row ) {
		if ( (int) $row['n'] < $limit ) {
			continue;
		}
		if ( ( $now - (int) $row['at'] ) >= $ttl ) {
			continue;
		}
		$ids[] = (int) $id;
	}
	return $ids;
}
}

if ( ! function_exists( 'abh_conjure_drop_retired_rows' ) ) {
/**
 * Take retired films out of a scored Conjure row, unless that would empty it.
 *
 * @param object[] $rows    Scored library rows with movie_post_id.
 * @param int      $user_id Member.
 * @return object[]
 */
function abh_conjure_drop_retired_rows( $rows, $user_id ) {
	$rows = array_values( (array) $rows );
	if ( ! $rows ) {
		return $rows;
	}
	$retired = array_fill_keys( abh_conjure_retired_ids( $user_id ), true );
	if ( ! $retired ) {
		return $rows;
	}
	$fresh = array();
	foreach ( $rows as $row ) {
		$pid = isset( $row->movie_post_id ) ? (int) $row->movie_post_id : 0;
		if ( $pid > 0 && isset( $retired[ $pid ] ) ) {
			continue;
		}
		$fresh[] = $row;
	}
	return $fresh ? $fresh : $rows;
}
}

if ( ! function_exists( 'abh_conjure_remember_shown' ) ) {
/**
 * Count a result set as another showing. The third showing starts a six-month rest.
 *
 * @param int   $user_id Member.
 * @param int[] $ids     Movie post ids just handed back.
 * @return array<int,array{n:int,at:int}>
 */
function abh_conjure_remember_shown( $user_id, $ids ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return array();
	}
	$log   = abh_conjure_shown_log( $user_id );
	$now   = time();
	$limit = max( 1, (int) ABH_CONJURE_SHOWN_LIMIT );
	$ttl   = max( 1, (int) ABH_CONJURE_RETIRE_TTL );
	$cap   = max( 1, (int) ABH_CONJURE_SHOWN_CAP );
	foreach ( (array) $ids as $id ) {
		$id = (int) $id;
		if ( $id < 1 ) {
			continue;
		}
		$row = isset( $log[ $id ] ) ? $log[ $id ] : array( 'n' => 0, 'at' => 0 );
		if ( (int) $row['n'] >= $limit && ( $now - (int) $row['at'] ) >= $ttl ) {
			$row = array( 'n' => 0, 'at' => 0 );
		}
		$log[ $id ] = array(
			'n'  => (int) $row['n'] + 1,
			'at' => $now,
		);
	}
	if ( count( $log ) > $cap ) {
		uasort(
			$log,
			static function ( $a, $b ) {
				return ( (int) $a['at'] ) <=> ( (int) $b['at'] );
			}
		);
		$log = array_slice( $log, -1 * $cap, null, true );
	}
	update_user_meta( $user_id, ABH_CONJURE_SHOWN_META, $log );
	return $log;
}
}

if ( ! function_exists( 'abh_conjure_forget_shown' ) ) {
function abh_conjure_forget_shown( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id > 0 ) {
		delete_user_meta( $user_id, ABH_CONJURE_SHOWN_META );
	}
}
}

if ( ! function_exists( 'abh_conjure_streaming_movie_ids' ) ) {
function abh_conjure_streaming_movie_ids( $user_id = 0 ) {
	if ( ! isset( $_POST['from_streaming'] ) || (string) wp_unslash( $_POST['from_streaming'] ) !== '1' ) {
		return null;
	}
	if ( ! function_exists( 'abh_library_query' ) || ! function_exists( 'abh_library_query_filters' ) ) {
		return array();
	}
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		$user_id = get_current_user_id();
	}
	$hold = array();
	foreach ( array( 'stream', 'svc', 'exclusive' ) as $key ) {
		$hold[ $key ] = isset( $_GET[ $key ] ) ? $_GET[ $key ] : null;
		if ( isset( $_POST[ $key ] ) && (string) wp_unslash( $_POST[ $key ] ) !== '' ) {
			$_GET[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		} else {
			unset( $_GET[ $key ] );
		}
	}
	$filters              = abh_library_query_filters();
	$filters['user_id']   = $user_id;
	$filters['watched']   = 'streaming';
	$filters['page']      = 1;
	$filters['per_page']  = 2000;
	$filters['exclusive'] = isset( $_POST['exclusive'] ) && (string) wp_unslash( $_POST['exclusive'] ) === '1';
	$data                 = abh_library_query( $filters );
	foreach ( $hold as $key => $val ) {
		if ( null === $val ) {
			unset( $_GET[ $key ] );
		} else {
			$_GET[ $key ] = $val;
		}
	}
	$ids = array();
	foreach ( isset( $data['items'] ) ? (array) $data['items'] : array() as $row ) {
		$pid = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
		if ( $pid > 0 ) {
			$ids[ $pid ] = $pid;
		}
	}
	return array_values( $ids );
}
}

if ( ! function_exists( 'abh_conjure_watchable_ids' ) ) {
/**
 * The shelf films a conjure may hand back: the ones there is some way to watch.
 *
 * Every result carries a + that files the film on Next Up, so a pick the member
 * cannot then watch is a dead end — the tool would be queueing a film nothing
 * streams and nothing was pressed of. A film stays in the pool when either
 * record answers for it:
 *
 * - streaming: a live row in the offers table, in any country at all. Rent and
 *   buy count; the question is whether the film can be seen, not whether it is
 *   free.
 * - physical: a published disc in the archive hanging off the film page.
 *
 * An option has to be known, which is the difference between this gate and the
 * shelf rule above it. The shelf is the member's own list, but Next Up is a
 * promise to watch, and a promise made on a guess is the one that goes wrong.
 * Both records are filled by jobs that sweep the catalog — the offers cron and
 * the daily disc pass — so a film nobody has looked up yet comes back as soon as
 * something has, rather than being promised unseen.
 *
 * A film pinned with `from` is not this rule's business either: the member asked
 * from that film's own page.
 *
 * Two queries answer the whole shelf — offers by TMDB id, discs by parent —
 * rather than a pair per film.
 *
 * @param int[] $ids Movie post ids.
 * @return int[] The ids with a viewing option, in the order given.
 */
function abh_conjure_watchable_ids( $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	if ( ! $ids ) {
		return array();
	}
	$tmdb = array();
	foreach ( $ids as $id ) {
		// The TMDB id is the offers table's key, and it can live in the meta or,
		// on the older films, in the numeric slug. abh_taste_movie_tmdb() reads
		// both; the meta alone is the fallback.
		$key = function_exists( 'abh_taste_movie_tmdb' )
			? (string) abh_taste_movie_tmdb( $id )
			: (string) get_post_meta( $id, 'cf_tmdb_id', true );
		$key = preg_replace( '/[^0-9]/', '', $key );
		if ( $key !== '' ) {
			$tmdb[ $id ] = $key;
		}
	}
	$live  = array();
	$table = function_exists( 'abh_offers_table' ) ? (string) abh_offers_table() : '';
	// One SHOW TABLES per request rather than one per call: the picker and the
	// pills both come through here.
	static $ready = null;
	if ( null === $ready ) {
		$ready = $table !== '' && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready();
	}
	if ( $ready && $tmdb ) {
		foreach ( array_chunk( array_values( array_unique( $tmdb ) ), 500 ) as $chunk ) {
			$in = "'" . implode( "','", array_map( 'esc_sql', $chunk ) ) . "'";
			foreach ( (array) $wpdb->get_col( "SELECT DISTINCT tmdb_id FROM {$table} WHERE gone = 0 AND tmdb_id IN ({$in})" ) as $found ) {
				$live[ (string) $found ] = true;
			}
		}
	}
	$discs = array();
	foreach ( array_chunk( $ids, 500 ) as $chunk ) {
		$in = implode( ',', $chunk );
		foreach ( (array) $wpdb->get_col( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'abh_disc' AND post_status = 'publish' AND post_parent IN ({$in})" ) as $parent ) {
			$discs[ (int) $parent ] = true;
		}
	}
	$out = array();
	foreach ( $ids as $id ) {
		if ( ( isset( $tmdb[ $id ] ) && isset( $live[ $tmdb[ $id ] ] ) ) || isset( $discs[ $id ] ) ) {
			$out[] = $id;
		}
	}
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_request_include_seen' ) ) {
function abh_conjure_request_include_seen() {
	if ( ! ( isset( $_POST['seen'] ) && (string) wp_unslash( $_POST['seen'] ) === '1' ) ) {
		return false;
	}
	$need = function_exists( 'abh_conjure_saw_need' ) ? abh_conjure_saw_need() : 5;
	$saw  = 0;
	if ( function_exists( 'abh_library_list_counts' ) ) {
		$counts = abh_library_list_counts();
		$saw    = isset( $counts['watched'] ) ? (int) $counts['watched'] : 0;
	}
	return $saw >= $need;
}
}

if ( ! function_exists( 'abh_conjure_request_seen_only' ) ) {
function abh_conjure_request_seen_only() {
	return isset( $_POST['seen_only'] ) && (string) wp_unslash( $_POST['seen_only'] ) === '1';
}
}

if ( ! function_exists( 'abh_conjure_include_someday' ) ) {
function abh_conjure_include_someday() {
	if ( isset( $_POST['someday'] ) ) {
		return (string) wp_unslash( $_POST['someday'] ) === '1';
	}
	return function_exists( 'abh_conjure_stack_ready' ) && abh_conjure_stack_ready();
}
}

if ( ! function_exists( 'abh_conjure_someday_only' ) ) {
function abh_conjure_someday_only() {
	return isset( $_POST['someday_only'] ) && (string) wp_unslash( $_POST['someday_only'] ) === '1';
}
}

if ( ! function_exists( 'abh_conjure_include_featured' ) ) {
/**
 * Featured films join the pool when the member presses Featured.
 * Default on through twenty Someday films, then off unless they press it.
 *
 * @return bool
 */
function abh_conjure_include_featured() {
	if ( isset( $_POST['featured'] ) ) {
		return (string) wp_unslash( $_POST['featured'] ) === '1';
	}
	if ( function_exists( 'abh_conjure_source_defaults' ) ) {
		$src = abh_conjure_source_defaults();
		return ! empty( $src['featured'] );
	}
	return ! ( function_exists( 'abh_conjure_stack_ready' ) && abh_conjure_stack_ready() );
}
}

if ( ! function_exists( 'abh_conjure_featured_only' ) ) {
/**
 * Under ten Someday films, and with Featured included, the wheel is the featured shelf alone.
 *
 * @return bool
 */
function abh_conjure_featured_only() {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( ! function_exists( 'abh_conjure_include_featured' ) || ! abh_conjure_include_featured() ) {
		return false;
	}
	if ( function_exists( 'abh_conjure_include_someday' ) && abh_conjure_include_someday() ) {
		return false;
	}
	if ( function_exists( 'abh_conjure_request_include_seen' ) && abh_conjure_request_include_seen() ) {
		return false;
	}
	return true;
}
}

if ( ! function_exists( 'abh_conjure_member_featured_ids' ) ) {
/**
 * Featured films for a member. Next Up stays out. Saw it stays out unless they asked for it.
 *
 * @param int  $user_id
 * @param bool $include_seen
 * @return int[]
 */
function abh_conjure_member_featured_ids( $user_id, $include_seen = false ) {
	$ids     = function_exists( 'abh_conjure_featured_post_ids' ) ? abh_conjure_featured_post_ids( 48 ) : array();
	$user_id = (int) $user_id;
	if ( ! $ids || $user_id < 1 || ! function_exists( 'abh_library_table' ) ) {
		return $ids;
	}
	global $wpdb;
	$table = abh_library_table();
	$in    = implode( ',', array_map( 'intval', $ids ) );
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT movie_post_id, watched, queued FROM {$table} WHERE user_id = %d AND movie_post_id IN ({$in})",
			$user_id
		)
	);
	$drop = array();
	foreach ( (array) $rows as $row ) {
		$pid = (int) $row->movie_post_id;
		if ( (int) $row->queued === 1 || ( ! $include_seen && (int) $row->watched === 1 ) ) {
			$drop[ $pid ] = true;
		}
	}
	if ( ! $drop ) {
		return $ids;
	}
	return array_values(
		array_filter(
			$ids,
			function ( $id ) use ( $drop ) {
				return ! isset( $drop[ (int) $id ] );
			}
		)
	);
}
}

if ( ! function_exists( 'abh_conjure_append_featured_rows' ) ) {
/**
 * Add featured films that are not already on the Someday shelf.
 *
 * @param array<int,object> $rows
 * @param int               $user_id
 * @param bool              $include_seen
 * @return array<int,object>
 */
function abh_conjure_append_featured_rows( $rows, $user_id, $include_seen = false ) {
	if ( ! is_array( $rows ) ) {
		$rows = array();
	}
	$have = array();
	foreach ( $rows as $row ) {
		$have[ (int) $row->movie_post_id ] = true;
	}
	foreach ( abh_conjure_member_featured_ids( $user_id, $include_seen ) as $pid ) {
		$pid = (int) $pid;
		if ( $pid < 1 || isset( $have[ $pid ] ) ) {
			continue;
		}
		$extra                = new stdClass();
		$extra->id            = 0;
		$extra->movie_post_id = $pid;
		$rows[]               = $extra;
		$have[ $pid ]         = true;
	}
	return $rows;
}
}

if ( ! function_exists( 'abh_conjure_send_featured_cast' ) ) {
/**
 * Answer a cast from featured films. Used while the Someday Stack is still under ten.
 */
function abh_conjure_send_featured_cast() {
	$raw   = isset( $_POST['moods'] ) ? sanitize_text_field( wp_unslash( $_POST['moods'] ) ) : '';
	$moods = array();
	foreach ( explode( ',', $raw ) as $mood ) {
		$mood = trim( $mood );
		if ( $mood !== '' ) {
			$moods[] = $mood;
		}
	}
	$limit        = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 4;
	$include_seen = function_exists( 'abh_conjure_request_include_seen' ) && abh_conjure_request_include_seen();
	$ids          = abh_conjure_member_featured_ids( get_current_user_id(), $include_seen );
	$items        = function_exists( 'abh_conjure_guest_cast_items' )
		? abh_conjure_guest_cast_items( $moods, $limit > 0 ? $limit : 4, $ids )
		: array();
	if ( function_exists( 'abh_conjure_attach_library_status' ) ) {
		$items = abh_conjure_attach_library_status( $items );
	}
	if ( function_exists( 'abh_conjure_attach_mine_html' ) ) {
		$items = abh_conjure_attach_mine_html( $items );
	}
	wp_send_json_success(
		array(
			'items'    => $items,
			'total'    => count( $items ),
			'featured' => true,
		)
	);
}
}

if ( ! function_exists( 'abh_conjure_default_avail' ) ) {
/**
 * Opening availability: the member's own services when they have registered
 * some, otherwise streams here.
 *
 * @return string
 */
function abh_conjure_default_avail() {
	if ( function_exists( 'abh_member_stream_svc_ids' ) && abh_member_stream_svc_ids() ) {
		return 'mine';
	}
	return 'local';
}
}

if ( ! function_exists( 'abh_conjure_need_services' ) ) {
/**
 * True when Conjure is scoped to My streaming services and the member has none.
 *
 * @param array<string,true>|null $avail Selected availability keys.
 * @return bool
 */
function abh_conjure_need_services( $avail = null ) {
	if ( $avail === null ) {
		$avail = function_exists( 'abh_conjure_request_avail' ) ? abh_conjure_request_avail() : array();
	}
	if ( empty( $avail['mine'] ) ) {
		return false;
	}
	return ! ( function_exists( 'abh_member_stream_svc_ids' ) && abh_member_stream_svc_ids() );
}
}

if ( ! function_exists( 'abh_conjure_services_payload' ) ) {
/**
 * @param array<string,true>|null $avail Selected availability keys.
 * @return array{need_services:bool,services_url:string}
 */
function abh_conjure_services_payload( $avail = null ) {
	return array(
		'need_services' => function_exists( 'abh_conjure_need_services' ) && abh_conjure_need_services( $avail ),
		'services_url'  => function_exists( 'abh_library_services_url' ) ? abh_library_services_url() : '',
	);
}
}

if ( ! function_exists( 'abh_conjure_request_avail' ) ) {
/**
 * Availability toggles the member turned on. Empty means no extra filter —
 * any watchable film, as before.
 *
 * @return array<string,true>
 */
function abh_conjure_request_avail() {
	$raw  = isset( $_POST['avail'] ) ? sanitize_text_field( wp_unslash( $_POST['avail'] ) ) : '';
	$want = array();
	foreach ( explode( ',', $raw ) as $bit ) {
		$bit = sanitize_key( $bit );
		if ( in_array( $bit, array( 'mine', 'local', 'intl', 'disc', 'hunt' ), true ) ) {
			$want[ $bit ] = true;
		}
	}
	$count = function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0;
	foreach ( array( 'intl', 'disc', 'hunt' ) as $key ) {
		if ( isset( $want[ $key ] ) && function_exists( 'abh_conjure_unlock_allows' ) && ! abh_conjure_unlock_allows( $key, $count ) ) {
			unset( $want[ $key ] );
		}
	}
	if ( isset( $want['mine'] ) && ! ( function_exists( 'abh_member_stream_svc_ids' ) && abh_member_stream_svc_ids() ) ) {
		unset( $want['mine'] );
	}
	if ( isset( $want['mine'] ) && isset( $want['local'] ) ) {
		unset( $want['mine'] );
	}
	return $want;
}
}

if ( ! function_exists( 'abh_conjure_request_tone' ) ) {
/**
 * Serious → funny slider, 0..100. 50 is the middle and means no lean.
 *
 * @return int
 */
function abh_conjure_request_tone() {
	if ( function_exists( 'abh_conjure_unlock_allows' ) && ! abh_conjure_unlock_allows( 'tone' ) ) {
		return 50;
	}
	if ( ! isset( $_POST['tone'] ) ) {
		return 50;
	}
	$n = absint( wp_unslash( $_POST['tone'] ) );
	return $n > 100 ? 100 : $n;
}
}

if ( ! function_exists( 'abh_conjure_tone_active' ) ) {
function abh_conjure_tone_active( $tone ) {
	return abs( (int) $tone - 50 ) >= 12;
}
}

if ( ! function_exists( 'abh_conjure_film_funny' ) ) {
/**
 * How funny a film reads, 0 (serious) to 1 (funny).
 *
 * Comedy on the genre line is the loudest tell. War, documentary and history
 * pull the other way. A black comedy sits in the middle. Unknown is 0.5.
 *
 * @param int $id Movie post ID.
 * @return float
 */
function abh_conjure_film_funny( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return 0.5;
	}
	$genres = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	$kw     = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	$blob   = $genres . ' ' . $kw;
	$funny  = 0;
	$grave  = 0;
	if ( preg_match( '/\bcomedy\b/', $genres ) ) {
		$funny += 4;
	}
	if ( preg_match( '/\b(?:stand-up|standup|sketch comedy|parody|satire|slapstick|screwball|farce|rom-com|romantic comedy)\b/', $blob ) ) {
		$funny += 2;
	}
	if ( preg_match( '/\bmockumentary\b/', $blob ) ) {
		$funny += 2;
	}
	if ( preg_match( '/\b(?:black comedy|dark comedy|black-comedy)\b/', $blob ) ) {
		$funny += 1;
		$grave += 1;
	}
	if ( preg_match( '/\bdrama\b/', $genres ) ) {
		$grave += 2;
	}
	if ( preg_match( '/\b(?:war|documentary|history|biography)\b/', $genres ) ) {
		$grave += 3;
	}
	if ( preg_match( '/\b(?:tragedy|holocaust|genocide|grief)\b/', $blob ) ) {
		$grave += 2;
	}
	if ( $funny < 1 && preg_match( '/\b(?:thriller|crime|horror)\b/', $genres ) ) {
		$grave += 1;
	}
	if ( $funny < 1 && $grave < 1 ) {
		return 0.5;
	}
	return $funny / ( $funny + $grave );
}
}

if ( ! function_exists( 'abh_conjure_tone_distance' ) ) {
function abh_conjure_tone_distance( $tone, $funny ) {
	$want = max( 0, min( 100, (int) $tone ) ) / 100.0;
	return abs( (float) $funny - $want );
}
}

if ( ! function_exists( 'abh_conjure_tone_keeps' ) ) {
function abh_conjure_tone_keeps( $tone, $funny ) {
	$tone  = (int) $tone;
	$funny = (float) $funny;
	if ( ! abh_conjure_tone_active( $tone ) ) {
		return true;
	}
	if ( abs( $tone - 50 ) < 35 ) {
		return true;
	}
	if ( $tone <= 15 ) {
		return $funny <= 0.42;
	}
	if ( $tone >= 85 ) {
		return $funny >= 0.58;
	}
	return true;
}
}

if ( ! function_exists( 'abh_conjure_request_scare' ) ) {
/**
 * Not scary → very scary slider, 0..100. 50 is the middle and means no lean.
 *
 * @return int
 */
function abh_conjure_request_scare() {
	if ( function_exists( 'abh_conjure_unlock_allows' ) && ! abh_conjure_unlock_allows( 'scare' ) ) {
		return 50;
	}
	if ( ! isset( $_POST['scare'] ) ) {
		return 50;
	}
	$n = absint( wp_unslash( $_POST['scare'] ) );
	return $n > 100 ? 100 : $n;
}
}

if ( ! function_exists( 'abh_conjure_film_scary' ) ) {
/**
 * How scary a film reads, 0 (not at all) to 1 (very).
 *
 * Horror on the genre line is the loudest tell. A thriller without horror is
 * tense, not a scare picture. Comedy, family and documentary without horror
 * sit at the calm end. Unknown is 0.5.
 *
 * @param int $id Movie post ID.
 * @return float
 */
function abh_conjure_film_scary( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return 0.5;
	}
	$genres = strtolower( (string) get_post_meta( $id, 'cf_genres', true ) );
	$kw     = strtolower( (string) get_post_meta( $id, 'cf_keywords', true ) );
	$blob   = $genres . ' ' . $kw;
	$scare  = 0;
	$calm   = 0;
	$horror = (bool) preg_match( '/\bhorror\b/', $genres );
	if ( $horror ) {
		$scare += 5;
	}
	if ( preg_match( '/\b(?:slasher|gore|possession|exorcism|ghost|haunted|vampire|zombie|werewolf|cannibal|occult|folk horror|body horror|giallo|found footage|serial killer|demon)\b/', $blob ) ) {
		$scare += 2;
	}
	if ( ! $horror && preg_match( '/\bthriller\b/', $genres ) ) {
		$scare += 2;
		$calm  += 2;
	}
	if ( ! $horror && preg_match( '/\bcomedy\b/', $genres ) ) {
		$calm += 3;
	}
	if ( ! $horror && preg_match( '/\b(?:family|documentary|romance|music)\b/', $genres ) ) {
		$calm += 2;
	}
	if ( ! $horror && preg_match( '/\banimation\b/', $genres ) ) {
		$calm += 1;
	}
	if ( $scare < 1 && $calm < 1 ) {
		return 0.5;
	}
	return $scare / ( $scare + $calm );
}
}

if ( ! function_exists( 'abh_conjure_year_span' ) ) {
/**
 * Floor and ceiling of the Conjure date range.
 *
 * 1895 is cinema; the ceiling is this calendar year so the right thumb keeps
 * moving without a yearly edit.
 *
 * @return array{0:int,1:int}
 */
function abh_conjure_year_span() {
	$min = 1895;
	$max = (int) gmdate( 'Y' );
	if ( $max < $min ) {
		$max = $min;
	}
	return array( $min, $max );
}
}

if ( ! function_exists( 'abh_conjure_request_years' ) ) {
/**
 * Inclusive from/to years. The full span is a no-op.
 *
 * @return array{0:int,1:int}
 */
function abh_conjure_request_years() {
	$span = function_exists( 'abh_conjure_year_span' ) ? abh_conjure_year_span() : array( 1895, (int) gmdate( 'Y' ) );
	if ( function_exists( 'abh_conjure_unlock_allows' ) && ! abh_conjure_unlock_allows( 'years' ) ) {
		return array( (int) $span[0], (int) $span[1] );
	}
	$min  = (int) $span[0];
	$max  = (int) $span[1];
	$from = isset( $_POST['year_from'] ) ? absint( wp_unslash( $_POST['year_from'] ) ) : $min;
	$to   = isset( $_POST['year_to'] ) ? absint( wp_unslash( $_POST['year_to'] ) ) : $max;
	$from = max( $min, min( $max, $from ) );
	$to   = max( $min, min( $max, $to ) );
	if ( $from > $to ) {
		$tmp  = $from;
		$from = $to;
		$to   = $tmp;
	}
	return array( $from, $to );
}
}

if ( ! function_exists( 'abh_conjure_years_active' ) ) {
function abh_conjure_years_active( $from, $to ) {
	$span = function_exists( 'abh_conjure_year_span' ) ? abh_conjure_year_span() : array( 1895, (int) gmdate( 'Y' ) );
	return (int) $from > (int) $span[0] || (int) $to < (int) $span[1];
}
}

if ( ! function_exists( 'abh_conjure_film_year' ) ) {
/**
 * Release year for the date range, or 0 when the record has none.
 *
 * @param int $id Movie post ID.
 * @return int
 */
function abh_conjure_film_year( $id ) {
	$id = (int) $id;
	if ( $id < 1 ) {
		return 0;
	}
	$year = function_exists( 'abh_taste_release_year' )
		? abh_taste_release_year( $id )
		: (int) get_post_meta( $id, 'cf_release_year', true );
	if ( $year >= 1000 ) {
		return $year;
	}
	$date = (string) get_post_meta( $id, 'cf_release_date', true );
	if ( preg_match( '/^(\d{4})/', $date, $m ) ) {
		return (int) $m[1];
	}
	return 0;
}
}

if ( ! function_exists( 'abh_conjure_year_keeps' ) ) {
function abh_conjure_year_keeps( $from, $to, $year ) {
	if ( ! abh_conjure_years_active( $from, $to ) ) {
		return true;
	}
	$year = (int) $year;
	if ( $year < 1 ) {
		return false;
	}
	$from = (int) $from;
	$to   = (int) $to;
	if ( $from > $to ) {
		$tmp  = $from;
		$from = $to;
		$to   = $tmp;
	}
	return $year >= $from && $year <= $to;
}
}

if ( ! function_exists( 'abh_conjure_axis_keep_ids' ) ) {
/**
 * Drop films the Serious/Funny, scare, or year range would refuse.
 *
 * The middle of any lean slider is a no-op. The full date span is a no-op.
 * The ends use the same keep rule the picker uses, so the vibe pills are
 * built from the same shelf a cast would draw from — a pill nothing left
 * can answer is a dead end.
 *
 * @param int[] $ids       Movie post ids.
 * @param int   $tone      0..100, 50 = no lean.
 * @param int   $scare     0..100, 50 = no lean.
 * @param int   $year_from Inclusive start year; 0 = span floor.
 * @param int   $year_to   Inclusive end year; 0 = span ceiling.
 * @return int[]
 */
function abh_conjure_axis_keep_ids( $ids, $tone = 50, $scare = 50, $year_from = 0, $year_to = 0 ) {
	$ids   = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	$tone  = (int) $tone;
	$scare = (int) $scare;
	$span  = function_exists( 'abh_conjure_year_span' ) ? abh_conjure_year_span() : array( 1895, (int) gmdate( 'Y' ) );
	if ( $year_from < 1 ) {
		$year_from = (int) $span[0];
	}
	if ( $year_to < 1 ) {
		$year_to = (int) $span[1];
	}
	$tone_on  = function_exists( 'abh_conjure_tone_active' ) && abh_conjure_tone_active( $tone );
	$scare_on = function_exists( 'abh_conjure_tone_active' ) && abh_conjure_tone_active( $scare );
	$years_on = function_exists( 'abh_conjure_years_active' ) && abh_conjure_years_active( $year_from, $year_to );
	if ( ! $ids || ( ! $tone_on && ! $scare_on && ! $years_on ) ) {
		return $ids;
	}
	$out = array();
	foreach ( $ids as $id ) {
		if ( $id < 1 ) {
			continue;
		}
		if ( $tone_on && function_exists( 'abh_conjure_film_funny' ) && function_exists( 'abh_conjure_tone_keeps' )
			&& ! abh_conjure_tone_keeps( $tone, abh_conjure_film_funny( $id ) ) ) {
			continue;
		}
		if ( $scare_on && function_exists( 'abh_conjure_film_scary' ) && function_exists( 'abh_conjure_tone_keeps' )
			&& ! abh_conjure_tone_keeps( $scare, abh_conjure_film_scary( $id ) ) ) {
			continue;
		}
		if ( $years_on && function_exists( 'abh_conjure_film_year' ) && function_exists( 'abh_conjure_year_keeps' )
			&& ! abh_conjure_year_keeps( $year_from, $year_to, abh_conjure_film_year( $id ) ) ) {
			continue;
		}
		$out[] = $id;
	}
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_avail_map' ) ) {
/**
 * Disc / my services / streams here / streams abroad / buried treasure for a set of films.
 *
 * `mine` is a home-country offer whose provider the member registered.
 * `intl` is a foreign-country offer with no home-country offer — abroad only.
 *
 * @param int[] $ids Movie post ids.
 * @return array<int,array{disc:bool,mine:bool,local:bool,intl:bool,hunt:bool}>
 */
function abh_conjure_avail_map( $ids ) {
	global $wpdb;
	$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	$out = array();
	foreach ( $ids as $id ) {
		$out[ $id ] = array(
			'disc'  => false,
			'mine'  => false,
			'local' => false,
			'intl'  => false,
			'hunt'  => false,
		);
	}
	if ( ! $ids ) {
		return $out;
	}
	$tmdb = array();
	foreach ( $ids as $id ) {
		$key = function_exists( 'abh_taste_movie_tmdb' )
			? (string) abh_taste_movie_tmdb( $id )
			: (string) get_post_meta( $id, 'cf_tmdb_id', true );
		$key = preg_replace( '/[^0-9]/', '', $key );
		if ( $key !== '' ) {
			$tmdb[ $id ] = $key;
		}
	}
	$home = function_exists( 'abh_visitor_country' ) ? strtoupper( (string) abh_visitor_country() ) : 'US';
	if ( strlen( $home ) !== 2 ) {
		$home = 'US';
	}
	$mine_ids = array();
	if ( function_exists( 'abh_member_stream_svc_ids' ) ) {
		foreach ( abh_member_stream_svc_ids() as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 ) {
				$mine_ids[ $pid ] = true;
			}
		}
	}
	$local = array();
	$intl  = array();
	$mine  = array();
	$table = function_exists( 'abh_offers_table' ) ? (string) abh_offers_table() : '';
	$ready = $table !== '' && function_exists( 'abh_offers_table_ready' ) && abh_offers_table_ready();
	if ( $ready && $tmdb ) {
		foreach ( array_chunk( array_values( array_unique( $tmdb ) ), 500 ) as $chunk ) {
			$in = "'" . implode( "','", array_map( 'esc_sql', $chunk ) ) . "'";
			$rows = $wpdb->get_results( "SELECT DISTINCT tmdb_id, country, provider_id FROM {$table} WHERE gone = 0 AND tmdb_id IN ({$in})" );
			foreach ( (array) $rows as $row ) {
				$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $row->country ) );
				$key  = (string) $row->tmdb_id;
				$pid  = (int) $row->provider_id;
				if ( $code === $home ) {
					$local[ $key ] = true;
					if ( $pid > 0 && isset( $mine_ids[ $pid ] ) ) {
						$mine[ $key ] = true;
					}
				} elseif ( strlen( $code ) === 2 ) {
					$intl[ $key ] = true;
				}
			}
		}
	}
	$discs = array();
	foreach ( array_chunk( $ids, 500 ) as $chunk ) {
		$in = implode( ',', $chunk );
		foreach ( (array) $wpdb->get_col( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'abh_disc' AND post_status = 'publish' AND post_parent IN ({$in})" ) as $parent ) {
			$discs[ (int) $parent ] = true;
		}
	}
	if ( function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $ids, false, true );
	}
	foreach ( $ids as $id ) {
		$key = isset( $tmdb[ $id ] ) ? $tmdb[ $id ] : '';
		$out[ $id ]['disc']  = isset( $discs[ $id ] );
		$out[ $id ]['mine']  = $key !== '' && isset( $mine[ $key ] );
		$out[ $id ]['local'] = $key !== '' && isset( $local[ $key ] );
		$out[ $id ]['intl']  = $key !== '' && isset( $intl[ $key ] ) && empty( $local[ $key ] );
		if ( ! $out[ $id ]['disc'] && ! $out[ $id ]['local'] && ! $out[ $id ]['intl'] ) {
			$recent = function_exists( 'abh_movie_is_recent_theatrical' ) && abh_movie_is_recent_theatrical( $id );
			$out[ $id ]['hunt'] = ! $recent;
		}
	}
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_pool_ids' ) ) {
/**
 * Narrow a shelf of film ids to the ones this cast may hand back.
 *
 * No availability toggles: any film with a way to watch, as before. One or
 * more toggles: the film must match at least one of them.
 *
 * @param int[]             $ids  Movie post ids.
 * @param array<string,true> $avail Selected availability keys.
 * @return int[]
 */
function abh_conjure_pool_ids( $ids, $avail = array() ) {
	$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	if ( ! $ids ) {
		return array();
	}
	if ( ! $avail ) {
		return function_exists( 'abh_conjure_watchable_ids' ) ? abh_conjure_watchable_ids( $ids ) : $ids;
	}
	$map = abh_conjure_avail_map( $ids );
	$out = array();
	foreach ( $ids as $id ) {
		$flags = isset( $map[ $id ] ) ? $map[ $id ] : array();
		foreach ( $avail as $key => $on ) {
			if ( $on && ! empty( $flags[ $key ] ) ) {
				$out[] = $id;
				break;
			}
		}
	}
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_catalog_item' ) ) {
function abh_conjure_catalog_item( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return null;
	}
	$tmdb   = function_exists( 'abh_normalize_tmdb_id' )
		? abh_normalize_tmdb_id( get_post_meta( $post_id, 'cf_tmdb_id', true ) )
		: preg_replace( '/[^0-9]/', '', (string) get_post_meta( $post_id, 'cf_tmdb_id', true ) );
	$poster = function_exists( 'abh_movie_poster_source_url' )
		? (string) abh_movie_poster_source_url( $post_id )
		: (string) get_post_meta( $post_id, 'cf_poster_url', true );
	$link  = get_permalink( $post_id );
	$title = trim( (string) get_post_meta( $post_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = trim( wp_strip_all_tags( get_the_title( $post_id ) ) );
	}
	$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$trailer  = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) get_post_meta( $post_id, 'cf_trailer_key', true ) );
	$synopsis = function_exists( 'abh_tmdb_overview_preview_text' ) ? abh_tmdb_overview_preview_text( $post_id ) : '';
	return array(
		'entry_id'       => 0,
		'movie_post_id'  => $post_id,
		'tmdb'           => $tmdb !== '' ? (int) $tmdb : 0,
		'title'          => $title,
		'year'       => (string) get_post_meta( $post_id, 'cf_release_year', true ),
		'poster'     => $poster,
		'permalink'  => $link ? (string) $link : '',
		'entry_url'  => $link ? (string) $link : '',
		'trailer'    => $trailer,
		'synopsis'   => $synopsis,
		'on_someday' => false,
		'queued'     => false,
		'watched'    => false,
		'loved'      => false,
	);
}
}

if ( ! function_exists( 'abh_conjure_attach_library_status' ) ) {
/**
 * Paint Someday / Saw it / Loved it from the member's library without making
 * those Conjure buttons editable.
 *
 * @param array<int,array<string,mixed>> $items
 * @return array<int,array<string,mixed>>
 */
function abh_conjure_attach_library_status( $items ) {
	$items = array_values( (array) $items );
	if ( ! $items || ! is_user_logged_in() || ! function_exists( 'abh_library_table' ) ) {
		return $items;
	}
	$ids = array();
	foreach ( $items as $item ) {
		$pid = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
		if ( $pid > 0 ) {
			$ids[] = $pid;
		}
	}
	$ids = array_values( array_unique( $ids ) );
	if ( ! $ids ) {
		return $items;
	}
	global $wpdb;
	$table = abh_library_table();
	$in    = implode( ',', array_map( 'intval', $ids ) );
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT movie_post_id, watched, queued, loved FROM {$table} WHERE user_id = %d AND movie_post_id IN ({$in})",
			get_current_user_id()
		)
	);
	$by = array();
	foreach ( (array) $rows as $row ) {
		$by[ (int) $row->movie_post_id ] = $row;
	}
	foreach ( $items as $i => $item ) {
		$pid     = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
		$row     = isset( $by[ $pid ] ) ? $by[ $pid ] : null;
		$watched = $row && (int) $row->watched === 1;
		$queued  = $row && (int) $row->queued === 1;
		$loved   = $row && (int) $row->loved === 1;
		$items[ $i ]['watched']    = $watched;
		$items[ $i ]['queued']     = $queued;
		$items[ $i ]['loved']      = $loved;
		$items[ $i ]['on_someday'] = (bool) $row && ! $watched && ! $queued;
	}
	return $items;
}
}

if ( ! function_exists( 'abh_conjure_attach_mine_html' ) ) {
function abh_conjure_attach_mine_html( $items ) {
	$items = array_values( (array) $items );
	$keys  = array();
	foreach ( $items as $i => $item ) {
		$key = isset( $item['tmdb'] ) ? preg_replace( '/[^0-9]/', '', (string) $item['tmdb'] ) : '';
		if ( ( $key === '' || $key === '0' ) && ! empty( $item['movie_post_id'] ) ) {
			$pid = (int) $item['movie_post_id'];
			$key = function_exists( 'abh_taste_movie_tmdb' )
				? preg_replace( '/[^0-9]/', '', (string) abh_taste_movie_tmdb( $pid ) )
				: preg_replace( '/[^0-9]/', '', (string) get_post_meta( $pid, 'cf_tmdb_id', true ) );
			if ( $key === '' || $key === '0' ) {
				$key = preg_replace( '/[^0-9]/', '', (string) get_post_field( 'post_name', $pid ) );
			}
			$items[ $i ]['_mine_tmdb'] = $key;
		} else {
			$items[ $i ]['_mine_tmdb'] = $key;
		}
		if ( $key !== '' && $key !== '0' ) {
			$keys[] = $key;
		}
	}
	$map = array();
	if ( $keys && function_exists( 'abh_member_stream_offers_for_tmdbs' ) ) {
		$map = abh_member_stream_offers_for_tmdbs(
			$keys,
			0,
			array(
				'types'      => array( 'flatrate', 'free', 'ads', 'rent', 'buy' ),
				'any_source' => true,
			)
		);
	}
	foreach ( $items as $i => $item ) {
		$key  = isset( $item['_mine_tmdb'] ) ? (string) $item['_mine_tmdb'] : '';
		$html = '';
		if ( $key !== '' && ! empty( $map[ $key ] ) && function_exists( 'abh_member_stream_logos_markup' ) ) {
			$html = abh_member_stream_logos_markup( $map[ $key ] );
		}
		unset( $items[ $i ]['_mine_tmdb'] );
		$items[ $i ]['mine_html'] = $html;
	}
	return $items;
}
}

if ( ! function_exists( 'abh_conjure_catalog_ids_for_moods' ) ) {
/**
 * Published catalog films whose keywords match the asked vibe.
 *
 * Used when the Someday shelf has no answer for a film-page pill: the member
 * asked for that tag, not for another unwatched row.
 *
 * @param string[] $moods Pill ids / labels.
 * @return int[]
 */
function abh_conjure_catalog_ids_for_moods( $moods ) {
	global $wpdb;
	$moods = function_exists( 'abh_conjure_mood_match_ids' ) ? abh_conjure_mood_match_ids( $moods ) : array();
	$moods = array_values( array_unique( array_filter( array_map( 'sanitize_title', (array) $moods ) ) ) );
	if ( ! $moods ) {
		return array();
	}
	$likes = array();
	$vals  = array();
	foreach ( $moods as $mood ) {
		$label   = str_replace( '-', ' ', $mood );
		$likes[] = 'pm.meta_value LIKE %s';
		$vals[]  = '%' . $wpdb->esc_like( $label ) . '%';
		if ( $label !== $mood ) {
			$likes[] = 'pm.meta_value LIKE %s';
			$vals[]  = '%' . $wpdb->esc_like( $mood ) . '%';
		}
	}
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.post_id
			FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'movie' AND p.post_status = 'publish'
			WHERE pm.meta_key = 'cf_keywords' AND (" . implode( ' OR ', $likes ) . ')
			LIMIT 80',
			$vals
		)
	);
	return array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
}
}

if ( ! function_exists( 'abh_conjure_catalog_mood_rows' ) ) {
/**
 * Score catalog films for a vibe when the Someday pool came back empty.
 *
 * @param array<string,mixed> $args
 * @return object[]
 */
function abh_conjure_catalog_mood_rows( $args ) {
	global $wpdb;
	$moods        = isset( $args['moods'] ) ? (array) $args['moods'] : array();
	$user_id      = isset( $args['user_id'] ) ? (int) $args['user_id'] : 0;
	$include_seen = ! empty( $args['include_seen'] );
	$avail_want   = isset( $args['avail'] ) && is_array( $args['avail'] ) ? $args['avail'] : array();
	$skip         = array();
	foreach ( isset( $args['skip'] ) ? (array) $args['skip'] : array() as $id ) {
		$id = (int) $id;
		if ( $id > 0 ) {
			$skip[ $id ] = true;
		}
	}
	$limit      = isset( $args['limit'] ) ? max( 1, min( 20, (int) $args['limit'] ) ) : 4;
	$genre_list = isset( $args['genre_list'] ) ? (array) $args['genre_list'] : array();
	$decade     = isset( $args['decade'] ) ? (string) $args['decade'] : '';
	$origin     = isset( $args['origin'] ) ? (string) $args['origin'] : '';
	$tone       = isset( $args['tone'] ) ? (int) $args['tone'] : 50;
	$scare      = isset( $args['scare'] ) ? (int) $args['scare'] : 50;
	$year_from  = isset( $args['year_from'] ) ? (int) $args['year_from'] : 1895;
	$year_to    = isset( $args['year_to'] ) ? (int) $args['year_to'] : (int) gmdate( 'Y' );
	$ids        = function_exists( 'abh_conjure_catalog_ids_for_moods' ) ? abh_conjure_catalog_ids_for_moods( $moods ) : array();
	$ids        = array_values( array_filter( $ids, static function ( $id ) use ( $skip ) {
		return $id > 0 && ! isset( $skip[ $id ] );
	} ) );
	if ( ! $ids ) {
		return array();
	}
	if ( $user_id > 0 && function_exists( 'abh_library_table' ) && ( ! function_exists( 'abh_library_table_ready' ) || abh_library_table_ready() ) ) {
		$table = abh_library_table();
		$in    = implode( ',', array_map( 'intval', $ids ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT movie_post_id, watched, queued FROM {$table} WHERE user_id = %d AND movie_post_id IN ({$in})",
				$user_id
			),
			ARRAY_A
		);
		$drop = array();
		foreach ( (array) $rows as $row ) {
			$pid = isset( $row['movie_post_id'] ) ? (int) $row['movie_post_id'] : 0;
			if ( $pid < 1 ) {
				continue;
			}
			if ( (int) $row['queued'] === 1 ) {
				$drop[ $pid ] = true;
			}
			if ( ! $include_seen && function_exists( 'abh_library_row_watched' ) && abh_library_row_watched( $row ) === 1 ) {
				$drop[ $pid ] = true;
			} elseif ( ! $include_seen && (int) $row['watched'] === 1 ) {
				$drop[ $pid ] = true;
			}
		}
		if ( $drop ) {
			$ids = array_values( array_filter( $ids, static function ( $id ) use ( $drop ) {
				return ! isset( $drop[ $id ] );
			} ) );
		}
	}
	if ( ! $ids ) {
		return array();
	}
	$keep = $ids;
	if ( function_exists( 'abh_conjure_pool_ids' ) ) {
		$kept = abh_conjure_pool_ids( $keep, $avail_want );
		if ( ! $kept ) {
			$kept = abh_conjure_pool_ids( $keep, array() );
		}
		$keep = $kept ? $kept : $keep;
	}
	if ( $keep && function_exists( 'abh_conjure_axis_keep_ids' ) ) {
		$keep = abh_conjure_axis_keep_ids( $keep, $tone, $scare, $year_from, $year_to );
	}
	$keep = array_values( array_filter( array_map( 'intval', (array) $keep ) ) );
	if ( ! $keep ) {
		return array();
	}
	if ( function_exists( '_prime_post_caches' ) ) {
		_prime_post_caches( $keep, true, true );
	}
	$out = array();
	foreach ( $keep as $pid ) {
		$rel = function_exists( 'abh_conjure_film_relevance' )
			? abh_conjure_film_relevance( $pid, $moods, $genre_list, $decade, $origin )
			: array( 'hits' => 1, 'checks' => 1, 'pct' => 100, 'parts' => array() );
		if ( isset( $rel['checks'] ) && (int) $rel['checks'] > 0 && (int) $rel['hits'] < 1 ) {
			continue;
		}
		$row                = new stdClass();
		$row->id            = 0;
		$row->movie_post_id = $pid;
		$row->relevance     = $rel;
		$row->taste         = 0.0;
		$out[]              = $row;
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_skip_terms' ) ) {
function abh_conjure_skip_terms() {
	static $terms;
	if ( is_array( $terms ) ) {
		return $terms;
	}
	$terms = array(
		'action', 'adventure', 'animation', 'comedy', 'crime', 'documentary', 'drama',
		'family', 'fantasy', 'history', 'horror', 'music', 'mystery', 'romance',
		'science fiction', 'sci-fi', 'thriller', 'tv movie', 'war', 'western',
		'woman director', 'aftercreditsstinger', 'duringcreditsstinger',
		'based on novel', 'based on novel or book', 'based on true story',
		'based on a true story', 'independent film', 'indie film',
		'murder', 'love', 'death', 'friendship', 'family', 'violence', 'blood',
		'police', 'investigation', 'secret', 'flashback', 'suicide', 'betrayal',
		'parent child relationship', 'husband wife relationship', 'sibling relationship',
		'father son relationship', 'mother daughter relationship',
		'loss of loved one', 'sequel', 'prequel', 'remake', '3d',
	);
	return $terms;
}
}

if ( ! function_exists( 'abh_conjure_vibe_needles' ) ) {
function abh_conjure_vibe_needles() {
	static $needles;
	if ( is_array( $needles ) ) {
		return $needles;
	}
	$needles = array(
		'found footage', 'giallo', 'neo-noir', 'film noir', 'cyberpunk',
		'folk horror', 'coming of age', 'road movie', 'martial arts',
		'kung fu', 'wuxia', 'samurai', 'vampire', 'heist', 'cannibal',
		'silent film', 'black comedy', 'dark comedy', 'possession', 'exorcism',
		'spaghetti western', 'kaiju', 'grindhouse', 'slow cinema', 'mockumentary',
		'anime', 'sword and sandal', 'peplum', 'single location',
		'occult', 'witchcraft', 'werewolf', 'zombie', 'surreal', 'surrealism',
		'body horror', 'cosmic horror', 'psychological horror', 'slasher',
		'ghost', 'haunted house', 'time travel', 'dystopia', 'post-apocalyptic',
		'space opera', 'mecha', 'android', 'clone', 'parallel universe',
		'dream', 'amnesia', 'unreliable narrator', 'identity',
		'prison', 'escape', 'submarine', 'desert', 'island', 'jungle',
		'snow', 'blizzard', 'cabin', 'circus', 'carnival', 'cabaret',
		'convent', 'nuns', 'boarding school', 'orphanage', 'asylum',
		'jazz', 'rock and roll', 'opera', 'ballet', 'puppet',
		'train', 'railway', 'road trip', 'motorcycle',
		'boxing', 'bullfighting', 'chess',
		'journalist', 'photographer', 'photography', 'photographing', 'painter', 'writer', 'poet',
		'detective', 'private eye', 'spy', 'assassin', 'hitman',
		'revolution', 'dictatorship', 'protest', 'war correspondent',
		'wedding', 'funeral', 'christmas', 'new year', 'halloween', 'easter',
		'vacation', 'resort', 'hotel', 'motel',
		'lesbian', 'gay', 'queer',
		'anthology', 'experimental film', 'avant-garde',
		'black and white', 'stop motion', 'claymation',
		'fairy tale', 'mythology', 'folklore',
		'cooking', 'restaurant', 'food',
		'fish out of water', 'culture shock', 'expatriate', 'american abroad',
		'gaijin', 'self-discovery',
		'religion', 'cult', 'sect',
		'alien', 'ufo', 'monster', 'giant monster',
		'witch', 'devil', 'satan', 'hell',
		'revenge', 'vigilante',
		'small town', 'rural', 'farm',
		'city symphony', 'tokyo', 'paris', 'rome', 'berlin', 'hong kong',
		'rain', 'neon', 'nightclub', 'disco',
		'childhood', 'teenage', 'old age',
		'memory', 'nostalgia', 'homecoming',
		'boat', 'ship', 'ocean', 'lighthouse',
		'forest', 'woods', 'mountain',
		'apartment', 'elevator', 'bunker',
		'tape', 'vhs', 'radio', 'television',
		'documentary style', 'cinema verite',
		'melodrama', 'screwball', 'farce',
		'mumblecore', 'kitchen sink', 'social realism',
		'robot', 'cyborg', 'doll', 'mannequin', 'ventriloquist', 'dummy',
		'twins', 'doppelganger', 'lookalike', 'imposter',
		'cat', 'dog', 'horse', 'crow', 'raven', 'owl', 'snake', 'rat', 'insect',
		'diner', 'laundromat', 'arcade', 'bowling', 'mall', 'video store',
		'library', 'museum', 'gallery', 'aquarium', 'zoo', 'planetarium',
		'attic', 'basement', 'sewer', 'crypt', 'catacombs', 'graveyard', 'cemetery',
		'morgue', 'hospital', 'dentist', 'pharmacy', 'ambulance',
		'courtroom', 'jury', 'lawyer', 'prisoner',
		'rooftop', 'stairwell', 'parking garage', 'highway', 'rest stop',
		'hitchhike', 'hitchhiking', 'bus', 'airport', 'layover',
		'karaoke', 'talent show', 'pageant', 'prom', 'reunion',
		'office', 'fluorescent', 'fax', 'typewriter', 'telegram',
		'ouija', 'seance', 'séance', 'sleepover', 'summer camp', 'ski lodge', 'spa',
		'wax museum', 'hall of mirrors', 'funhouse', 'drive-in',
		'projection booth', 'darkroom', 'photo booth',
		'pawn shop', 'thrift', 'flea market', 'garage sale',
		'record store', 'comic book', 'zine', 'pirate radio', 'public access',
		'infomercial', 'game show', 'talk show', 'telethon', 'sitcom', 'telenovela',
		'bollywood', 'nollywood', 'j-horror', 'k-horror',
		'wrestling', 'soccer', 'football', 'baseball', 'olympics',
		'yacht', 'helicopter', 'hot air balloon', 'blimp',
		'clown', 'mime', 'magician', 'fortune teller', 'psychic',
		'taxidermy', 'taxidermist', 'embalmer',
		'librarian', 'night watchman', 'janitor', 'concierge', 'bellhop',
		'elevator operator', 'projectionist', 'usher',
		'subway', 'tram', 'cable car', 'ferry', 'gondola',
		'volcano', 'earthquake', 'tsunami', 'hurricane', 'eclipse',
		'comet', 'meteor', 'black hole', 'time machine',
		'clone', 'twins', 'amnesia',
		'letter', 'diary', 'cassette', 'answering machine', 'beeper', 'pager',
		'payphone', 'phone booth', 'wrong number',
		'christmas party', 'office party', 'bachelor party',
		'divorce', 'alimony', 'inheritance', 'will',
		'lottery', 'casino', 'poker', 'slot machine',
		'cooking contest', 'bake-off', 'food fight',
		'beauty parlor', 'barbershop', 'tattoo',
		'sauna', 'onsen', 'bathhouse', 'public pool', 'waterpark',
		'ice rink', 'roller rink', 'skateboard',
		'mini golf', 'go-kart', 'bumper car',
		'world\'s fair', 'expo', 'world cup',
		'embassy', 'border', 'customs', 'passport', 'visa',
		'interpreter', 'subtitle', 'dubbing',
		'radio host', 'dj', 'late night',
		'weather', 'weatherman', 'forecast',
		'local news', 'anchor', 'green screen',
		'studio audience', 'laugh track',
		'kindergarten', 'recess', 'substitute teacher', 'detention',
		'spelling bee', 'science fair', 'debate',
		'church basement', 'bingo', 'potluck',
		'masonic', 'secret society', 'initiation',
		'fraternity', 'sorority', 'dorm',
		'roommate', 'sublet', 'couch',
		'do not disturb', 'minibar', 'room service',
		'fire escape', 'water tower', 'billboard',
		'waffle', 'drive-thru', 'ice cream truck', 'night market',
		'butcher', 'bakery', 'coffee',
		'internet cafe', 'lan party', 'bulletin board',
		'pirate', 'smuggler', 'bootleg',
		'voodoo', 'hoodoo', 'exorcist',
		'mermaid', 'selkie', 'yeti', 'sasquatch', 'bigfoot', 'chupacabra',
		'mummy', 'golem', 'djinn', 'genie',
		'fairy', 'goblin', 'troll', 'elf',
		'knight', 'plague', 'inquisition', 'heretic',
		'gladiator', 'colosseum', 'pyramid',
		'spaceship', 'space station', 'moon', 'mars',
		'time loop', 'groundhog',
		'memory loss', 'witness protection',
		'wrong man', 'mistaken identity',
		'locked room', 'escape room',
		'house sitter', 'babysitter', 'nanny',
		'au pair', 'governess',
		'widower', 'widow', 'orphan',
		'inheritance', 'long lost',
		'pen pal', 'chain letter',
		'cursed', 'hex', 'jinx',
		'lottery ticket', 'last cigarette',
		'last train', 'last bus', 'last call',
		'midnight mass', 'confession booth',
		'sacristy', 'bell tower', 'organ loft',
		'choir', 'gospel', 'hymn',
		'accordion', 'theremin', 'bagpipe',
		'kazoo', 'vuvuzela',
		'fog', 'mist', 'smog',
		'power outage', 'blackout',
		'strike', 'picket', 'union',
		'factory', 'assembly line', 'sweatshop',
		'coal mine', 'oil rig', 'lumber mill',
		'lighthouse keeper', 'ferryman',
		'grave digger', 'undertaker',
		'florist', 'beekeeper', 'shepherd',
		'fisherman', 'whaler',
		'astronaut', 'cosmonaut',
		'deep sea', 'scuba', 'pearl diver',
		'cave', 'cavern', 'stalactite',
		'quicksand', 'swamp', 'bog', 'moor',
		'heath', 'tundra', 'glacier',
		'oasis', 'sandstorm',
		'monsoon', 'typhoon',
		'cherry blossom', 'autumn leaves',
		'snow globe', 'music box', 'orrey',
		'carousel', 'ferris wheel', 'tilt-a-whirl',
		'dunk tank', 'cotton candy', 'funnel cake',
		'fortune cookie', 'slot',
		'pinball', 'pac-man', 'space invaders',
		'laser tag', 'paintball',
		'escape hatch', 'trapdoor', 'secret passage',
		'two-way mirror', 'one-way glass',
		'intercom', 'walkie-talkie', 'cb radio',
		'shortwave', 'ham radio', 'numbers station',
		'weather balloon', 'crop circle',
		'suburban', 'cul-de-sac', 'lawn',
		'pool at night', 'diving board',
		'hot tub', 'jacuzzi',
		'christmas lights', 'nativity', 'elf on a shelf',
		'santa', 'krampus', 'nutcracker',
		'easter bunny', 'halloween costume',
		'new year\'s eve', 'countdown',
		'valentine', 'heart-shaped',
		'april fool',
		'leap year', 'friday the 13th',
		'full moon', 'blood moon', 'harvest moon',
		'solstice', 'equinox',
		'idés of march',
		'year 2000', 'y2k', 'millennium',
		'world war', 'cold war', 'berlin wall',
		'iron curtain', 'red scare',
		'disco', 'new wave', 'punk', 'goth', 'grunge', 'shoegaze',
		'yacht rock', 'elevator music', 'muzak',
		'hold music', 'on hold',
		'fax machine', 'dot matrix', 'floppy disk',
		'cd-rom', 'laserdisc', 'betamax', '8-track',
		'super 8', '16mm', '70mm', 'imax',
		'3d glasses', 'smell-o-vision', 'william castle',
		'gimmick', 'emergo', 'percepto',
		'midnight movie', 'cult classic',
		'matinee', 'double feature',
		'intermission', 'newsreel',
		'cartoon before the feature',
	);
	return $needles;
}
}

if ( ! function_exists( 'abh_conjure_flavor_map' ) ) {
function abh_conjure_flavor_map() {
	static $map;
	if ( is_array( $map ) ) {
		return $map;
	}
	$map = array(
		'found footage'       => 'Found-footage fever',
		'mockumentary'        => 'Mockumentary smirk',
		'giallo'              => 'Giallo gloves',
		'neo-noir'            => 'Rain-soaked neon',
		'film noir'           => 'Venetian-blind noir',
		'cyberpunk'           => 'Chrome-and-rain future',
		'folk horror'         => 'Folk-horror woods',
		'coming of age'       => 'Summer that never ends',
		'road movie'          => 'Endless highway',
		'road trip'           => 'Endless highway',
		'martial arts'        => 'Courtyard kung fu',
		'kung fu'             => 'Courtyard kung fu',
		'wuxia'               => 'Flying-sword wuxia',
		'samurai'             => 'Ronin weather',
		'vampire'             => 'Vampire nightclub',
		'heist'               => 'Heist gone sideways',
		'cannibal'            => 'Cannibal carnival',
		'silent film'         => 'Silent-era ghosts',
		'black comedy'        => 'Black-comedy bruise',
		'dark comedy'         => 'Black-comedy bruise',
		'possession'          => 'Occult paperwork',
		'exorcism'            => 'Occult paperwork',
		'occult'              => 'Occult paperwork',
		'spaghetti western'   => 'Spaghetti western',
		'kaiju'               => 'City-stomping kaiju',
		'grindhouse'          => 'Grindhouse residue',
		'slow cinema'         => 'Slow as a glacier',
		'anime'               => 'Anime after midnight',
		'sword and sandal'    => 'Sword and sandal',
		'peplum'              => 'Sword and sandal',
		'single location'     => 'One-room pressure cooker',
		'body horror'         => 'Body-horror itch',
		'cosmic horror'       => 'Cosmic unease',
		'slasher'             => 'Slasher night',
		'haunted house'       => 'Haunted house keys',
		'time travel'         => 'Time-loop hangover',
		'dystopia'            => 'Dystopia fluorescent',
		'post-apocalyptic'    => 'After the end',
		'werewolf'            => 'Werewolf weekend',
		'zombie'              => 'Dead that walk',
		'surreal'             => 'Dream-logic surreal',
		'surrealism'          => 'Dream-logic surreal',
		'prison'              => 'Prison-break sweat',
		'submarine'           => 'Tin-can submarine',
		'desert'              => 'Desert mirage',
		'island'              => 'Island with no ferry',
		'jungle'              => 'Green hell',
		'circus'              => 'Circus after hours',
		'carnival'            => 'Carnival lights',
		'convent'             => 'Convent intrigue',
		'nuns'                => 'Convent intrigue',
		'boarding school'     => 'Boarding-school frost',
		'asylum'              => 'Asylum corridors',
		'train'               => 'Trains at midnight',
		'railway'             => 'Trains at midnight',
		'boxing'              => 'Boxing after dark',
		'spy'                 => 'Spy-coat weather',
		'assassin'            => 'Quiet assassin',
		'hitman'              => 'Quiet assassin',
		'vacation'            => 'Holiday gone sour',
		'resort'              => 'Holiday gone sour',
		'anthology'           => 'Portmanteau night',
		'black and white'     => 'Silver-halide leftover',
		'stop motion'         => 'Stop-motion dust',
		'witchcraft'          => 'Witching hour',
		'witch'               => 'Witching hour',
		'cult'                => 'Village cult',
		'alien'               => 'Something not from here',
		'small town'          => 'Small-town static',
		'neon'                => 'Rain-soaked neon',
		'nightclub'           => 'Nightclub after last call',
		'lighthouse'          => 'Lighthouse isolation',
		'woods'               => 'Folk-horror woods',
		'forest'              => 'Folk-horror woods',
		'apartment'           => 'One-room pressure cooker',
		'bunker'              => 'One-room pressure cooker',
		'melodrama'           => 'Operatic melodrama',
		'screwball'           => 'Screwball velocity',
		'mumblecore'          => 'Mumblecore hangover',
		'kitchen sink'        => 'Kitchen-sink hangover',
		'fish out of water'   => 'New life somewhere else',
		'culture shock'       => 'New life somewhere else',
		'expatriate'          => 'New life somewhere else',
		'american abroad'     => 'New life somewhere else',
		'gaijin'              => 'New life somewhere else',
		'self-discovery'      => 'New life somewhere else',
		'robot'               => 'Robot with feelings',
		'cyborg'              => 'Mostly metal, some regret',
		'doll'                => 'Doll\'s eyes',
		'mannequin'           => 'Mannequin uprising',
		'ventriloquist'       => 'Dummy that talks back',
		'dummy'               => 'Dummy that talks back',
		'twins'               => 'Twins you shouldn\'t trust',
		'doppelganger'        => 'Someone wearing your face',
		'cat'                 => 'Cat that knows too much',
		'dog'                 => 'Dog with a job',
		'crow'                => 'Unkindness of crows',
		'diner'               => 'All-night diner',
		'laundromat'          => 'Laundromat 3 a.m.',
		'arcade'              => 'Arcade after closing',
		'bowling'             => 'Bowling-alley mysticism',
		'mall'                => 'Mall that shouldn\'t exist',
		'video store'         => 'Video-store oracle',
		'library'             => 'Library after closing',
		'museum'              => 'Museum after hours',
		'attic'               => 'Attic that remembers',
		'basement'            => 'Basement stairs',
		'sewer'               => 'Something in the sewers',
		'crypt'               => 'Crypt tourism',
		'catacombs'           => 'Catacombs with a gift shop',
		'graveyard'           => 'Graveyard shift',
		'cemetery'            => 'Graveyard shift',
		'morgue'              => 'Morgue small talk',
		'dentist'             => 'Dentist-chair dread',
		'hospital'            => 'Hospital night shift',
		'courtroom'           => 'Courtroom opera',
		'rooftop'             => 'Rooftop argument',
		'parking garage'      => 'Parking-garage dread',
		'hitchhike'           => 'Hitchhiker with a secret',
		'hitchhiking'         => 'Hitchhiker with a secret',
		'airport'             => 'Layover limbo',
		'layover'             => 'Layover limbo',
		'karaoke'             => 'Karaoke duel',
		'prom'                => 'Prom that goes sideways',
		'reunion'             => 'Reunion nobody wanted',
		'office'              => 'Office fluorescent',
		'typewriter'          => 'Typewriter nights',
		'photographer'        => 'Photography',
		'photography'         => 'Photography',
		'photographing'       => 'Photography',
		'ouija'               => 'Ouija in the rec room',
		'seance'              => 'Sleepover séance',
		'séance'              => 'Sleepover séance',
		'summer camp'         => 'Summer-camp curse',
		'ski lodge'           => 'Ski-lodge isolation',
		'spa'                 => 'Spa weekend gone wrong',
		'wax museum'          => 'Wax-museum stare',
		'hall of mirrors'     => 'Hall of mirrors',
		'funhouse'            => 'Funhouse that isn\'t',
		'drive-in'            => 'Drive-in at the end of the world',
		'clown'               => 'Clown you did not hire',
		'mime'                => 'Mime in peril',
		'magician'            => 'Magician\'s last trick',
		'taxidermy'           => 'Taxidermy parlor',
		'taxidermist'         => 'Taxidermy parlor',
		'librarian'           => 'Librarian with a past',
		'janitor'             => 'Janitor who saw it',
		'subway'              => 'Last subway',
		'ferry'               => 'Ferry that shouldn\'t run',
		'volcano'             => 'Volcano as metaphor and also lava',
		'eclipse'             => 'Eclipse people',
		'payphone'            => 'Payphone confession',
		'phone booth'         => 'Phone-booth thriller',
		'christmas'           => 'Christmas, but make it weird',
		'halloween'           => 'Halloween leftover',
		'santa'               => 'Santa has clocked out',
		'krampus'             => 'Krampus energy',
		'disco'               => 'Disco that will not die',
		'punk'                => 'Punk as weather',
		'punk rock'           => 'Punk as weather',
		'goth'                => 'Goth lunch period',
		'betamax'             => 'Betamax curse',
		'vhs'                 => 'VHS tracking error',
		'super 8'             => 'Super 8 ghosts',
		'midnight movie'      => 'Midnight movie covenant',
		'bollywood'           => 'Bollywood detour',
		'j-horror'            => 'Wet-hair J-horror',
		'k-horror'            => 'Apartment K-horror',
		'wrestling'           => 'Wrestling as religion',
		'yacht'               => 'Yacht that is a trap',
		'hot air balloon'     => 'Hot-air-balloon regret',
		'mermaid'             => 'Mermaid labor dispute',
		'yeti'                => 'Yeti sighting, unofficial',
		'bigfoot'             => 'Bigfoot adjacent',
		'mummy'               => 'Mummy with errands',
		'golem'               => 'Golem HR issue',
		'astronaut'           => 'Astronaut of feelings',
		'swamp'               => 'Swamp logic',
		'quicksand'           => 'Quicksand, still',
		'carousel'            => 'Carousel that won\'t stop',
		'ferris wheel'        => 'Ferris wheel at 1 a.m.',
		'pinball'             => 'Pinball theology',
		'numbers station'     => 'Numbers-station lullaby',
		'crop circle'         => 'Crop-circle tourism',
		'cul-de-sac'          => 'Cul-de-sac omen',
		'diving board'        => 'Pool at night',
		'pool at night'       => 'Pool at night',
		'bingo'               => 'Church-basement bingo',
		'potluck'             => 'Potluck of the damned',
		'laugh track'         => 'Laugh track from nowhere',
		'infomercial'         => 'Infomercial afterlife',
		'telethon'            => 'Telethon that never ends',
		'fax'                 => 'Fax-machine thriller',
		'floppy disk'         => 'Floppy-disk MacGuffin',
		'y2k'                 => 'Y2K hangover',
		'millennium'          => 'Millennium hangover',
		'cold war'            => 'Cold-war fluorescent',
		'berlin wall'         => 'Wrong side of the wall',
		'plague'              => 'Plague-year manners',
		'inquisition'         => 'Inquisition paperwork',
		'gladiator'           => 'Sand and sandals, extra sand',
		'moon'                => 'The Moon is involved',
		'mars'                => 'Mars, unfortunately',
		'time loop'           => 'Time-loop hangover',
		'babysitter'          => 'Babysitter theorem',
		'nanny'               => 'Nanny theorem',
		'widow'               => 'Widow\'s black comedy',
		'widower'             => 'Widower\'s black comedy',
		'orphan'              => 'Orphan with a scheme',
		'cursed'              => 'Cursed on purpose',
		'last call'           => 'Last call forever',
		'last train'          => 'Last train out',
		'confession booth'    => 'Confession-booth leak',
		'bell tower'          => 'Bell-tower thoughts',
		'accordion'           => 'Accordion score',
		'theremin'            => 'Theremin weather',
		'fog'                 => 'Fog-machine budget',
		'blackout'            => 'Citywide blackout',
		'factory'             => 'Factory hymn',
		'coal mine'           => 'Mine-shaft metaphysics',
		'oil rig'             => 'Oil-rig cabin fever',
		'beekeeper'           => 'Beekeeper noir',
		'fisherman'           => 'Fisherman\'s omen',
		'deep sea'            => 'Something under the boat',
		'cave'                => 'Cave that answers back',
		'lighthouse keeper'   => 'Lighthouse keeper\'s log',
		'undertaker'          => 'Undertaker small talk',
		'christmas party'     => 'Office Christmas omen',
		'bachelor party'      => 'Bachelor-party archaeology',
		'casino'              => 'Casino lighting as villain',
		'poker'               => 'Poker-face disaster',
		'barbershop'          => 'Barbershop conspiracy',
		'onsen'               => 'Onsen etiquette crisis',
		'bathhouse'           => 'Bathhouse plot',
		'ice rink'            => 'Ice-rink loneliness',
		'skateboard'          => 'Skateboard as destiny',
		'border'              => 'Border-town static',
		'passport'            => 'Passport in the wrong name',
		'dubbing'             => 'Dubbing as a plot',
		'late night'          => 'Late-night bandwidth',
		'weather'             => 'The weather is a character',
		'green screen'        => 'Green-screen afterlife',
		'detention'           => 'Detention metaphysics',
		'science fair'        => 'Science-fair incident',
		'secret society'      => 'Secret society mixer',
		'dorm'                => 'Dorm-room cosmogony',
		'room service'        => 'Room service at 4 a.m.',
		'fire escape'         => 'Fire-escape cigarette',
		'ice cream truck'     => 'Ice-cream-truck liturgy',
		'night market'        => 'Night-market hunger',
		'bootleg'             => 'Bootleg tape of the century',
		'voodoo'              => 'Voodoo adjacent',
		'spaceship'           => 'Spaceship with bad plumbing',
		'locked room'         => 'Locked-room nonsense',
		'mistaken identity'   => 'Wrong-man weather',
		'wrong man'           => 'Wrong-man weather',
		'tight little picture' => 'Tight little picture',
		'an epic sit'         => 'An epic sit',
		'nobody speaks english' => 'Nobody speaks English',
		'after last call'       => 'After last call',
		'calendar mischief'     => 'Calendar mischief',
		'analog curse'          => 'Analog curse',
		'sacred and profane'    => 'Sacred and profane',
		'vehicles of doom'      => 'Vehicles of doom',
		'rooms that remember'   => 'Rooms that remember',
		'creatures after midnight' => 'Creatures after midnight',
		'party that goes wrong' => 'Party that goes wrong',
		'weather as a character'=> 'Weather as a character',
		'small-town static'     => 'Small-town static',
		'christmas party'       => 'Office Christmas omen',
		'full moon'             => 'Full-moon business',
		'last call'             => 'Last call forever',
		'camcorder'             => 'Camcorder fever',
		'lake'                  => 'Something in the lake',
		'isolation'             => 'Nobody else for miles',
		'claustrophobia'        => 'Not enough air',
		'neighbor'              => 'The neighbor knows',
		'wet hair'              => 'Wet-hair J-horror',
		'dance'                 => 'Dance floor as plot',
		'underdog'              => 'Underdog weather',
		'mask'                  => 'Mask that stays on',
		'expedition'            => 'Expedition gone damp',
		'mirage'                => 'Desert mirage',
		'countdown'             => 'Countdown mischief',
		'costume'               => 'Costume that won\'t come off',
		'government'            => 'Men in beige',
		'lonely'                => 'Robot with feelings',
		'quiet'                 => 'Library after closing',
		'after hours'           => 'Museum after hours',
		'uncanny'               => 'Clown you did not hire',
		'diy'                   => 'Punk as weather',
		'noir'                  => 'Venetian-blind noir',
		'future'                => 'Chrome-and-rain future',
		'disaster'              => 'Party that goes wrong',
		'storm'                 => 'Weather as a character',
		'church'                => 'Sacred and profane',
		'religion'              => 'Wrestling as religion',
		'house'                 => 'Rooms that remember',
		'sun'                   => 'Desert mirage',
		'carnival lights'       => 'Carnival lights',
		'night'                 => 'After last call',
		'black gloves'          => 'Giallo gloves',
		'travestite'            => 'Transvestite',
	);
	return $map;
}
}

if ( ! function_exists( 'abh_conjure_flavor_label' ) ) {
function abh_conjure_flavor_label( $term ) {
	$term = strtolower( trim( (string) $term ) );
	$map  = function_exists( 'abh_conjure_flavor_map' ) ? abh_conjure_flavor_map() : array();
	if ( isset( $map[ $term ] ) ) {
		return $map[ $term ];
	}
	return ucwords( str_replace( array( '-', '_' ), ' ', $term ) );
}
}

if ( ! function_exists( 'abh_conjure_runtime_minutes' ) ) {
function abh_conjure_runtime_minutes( $post_id ) {
	$raw = trim( (string) get_post_meta( (int) $post_id, 'cf_runtime', true ) );
	if ( $raw === '' ) {
		return 0;
	}
	if ( preg_match( '/^(\d+)$/', $raw, $m ) ) {
		return (int) $m[1];
	}
	$hours = 0;
	$mins  = 0;
	if ( preg_match( '/(\d+)\s*h/i', $raw, $m ) ) {
		$hours = (int) $m[1];
	}
	if ( preg_match( '/(\d+)\s*m/i', $raw, $m ) ) {
		$mins = (int) $m[1];
	}
	if ( $hours || $mins ) {
		return $hours * 60 + $mins;
	}
	return (int) $raw;
}
}

if ( ! function_exists( 'abh_conjure_pill_id' ) ) {
function abh_conjure_pill_id( $term_or_label ) {
	$raw = trim( (string) $term_or_label );
	if ( $raw === '' ) {
		return '';
	}
	// sanitize_title() is the expensive half — it runs the whole sanitize filter
	// chain — and a catalog asks for the same few hundred labels over and over,
	// once per film per pill. The slug is a pure function of the label, so it is
	// kept for the request.
	static $slugs = array();
	if ( ! isset( $slugs[ $raw ] ) ) {
		$label         = abh_conjure_flavor_label( $raw );
		$slugs[ $raw ] = sanitize_title( $label !== '' ? $label : $raw );
	}
	return $slugs[ $raw ];
}
}

if ( ! function_exists( 'abh_conjure_mood_match_ids' ) ) {
function abh_conjure_mood_match_ids( $tokens ) {
	$ids = array();
	foreach ( (array) $tokens as $token ) {
		$token = trim( (string) $token );
		if ( $token === '' ) {
			continue;
		}
		foreach ( array( $token, str_replace( '-', ' ', $token ) ) as $form ) {
			$id = sanitize_title( $form );
			if ( $id !== '' ) {
				$ids[ $id ] = true;
			}
			$via = abh_conjure_pill_id( $form );
			if ( $via !== '' ) {
				$ids[ $via ] = true;
			}
		}
	}
	return array_keys( $ids );
}
}

if ( ! function_exists( 'abh_conjure_keyword_list' ) ) {
function abh_conjure_parse_keyword_csv( $raw ) {
	$out = array();
	foreach ( preg_split( '/\s*,\s*/', (string) $raw ) as $kw ) {
		$kw = strtolower( trim( $kw ) );
		if ( $kw === 'travestite' ) {
			$kw = 'transvestite';
		}
		if ( $kw !== '' ) {
			$out[] = $kw;
		}
	}
	return array_values( array_unique( $out ) );
}

function abh_conjure_persist_keywords( $post_id, $names ) {
	$post_id = (int) $post_id;
	$names   = array_values( array_unique( array_filter( array_map( 'strtolower', (array) $names ) ) ) );
	$names   = array_values(
		array_unique(
			array_map(
				static function ( $kw ) {
					return $kw === 'travestite' ? 'transvestite' : $kw;
				},
				$names
			)
		)
	);
	update_post_meta( $post_id, 'cf_keywords', implode( ', ', array_map( 'ucwords', $names ) ) );
	return $names;
}

function abh_conjure_skip_remote_keywords() {
	if ( ! empty( $GLOBALS['abh_conjure_skip_tmdb_kw'] ) ) {
		return true;
	}
	if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
		return false;
	}
	$action = isset( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '';
	return strpos( $action, 'abh_library_conjure' ) === 0;
}

function abh_conjure_keyword_list( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return array();
	}
	if ( metadata_exists( 'post', $post_id, 'cf_keywords' ) ) {
		$stored = abh_conjure_parse_keyword_csv( get_post_meta( $post_id, 'cf_keywords', true ) );
		if ( $stored ) {
			return $stored;
		}
	}
	$tmdb = '';
	if ( function_exists( 'abh_tmdb_id_from_movie' ) ) {
		$tmdb = (string) (int) abh_tmdb_id_from_movie( $post_id );
		if ( $tmdb === '0' ) {
			$tmdb = '';
		}
	}
	if ( $tmdb === '' ) {
		$tmdb = function_exists( 'abh_normalize_tmdb_id' )
			? abh_normalize_tmdb_id( get_post_meta( $post_id, 'cf_tmdb_id', true ) )
			: preg_replace( '/[^0-9]/', '', (string) get_post_meta( $post_id, 'cf_tmdb_id', true ) );
	}
	if ( $tmdb === '' ) {
		$slug = (string) get_post_field( 'post_name', $post_id );
		if ( preg_match( '/^[0-9]+$/', $slug ) ) {
			$tmdb = $slug;
		}
	}
	if ( $tmdb === '' ) {
		return array();
	}
	$names    = array();
	$resolved = false;
	$cached   = get_transient( 'abh_tmdb_payload_' . (int) $tmdb );
	if ( is_array( $cached ) && isset( $cached['keywords'] ) && function_exists( 'abh_tmdb_keyword_names' ) ) {
		$names    = abh_tmdb_keyword_names( $cached );
		$resolved = true;
	}
	static $tmdb_keyword_fetches = 0;
	if ( ! $resolved && ! abh_conjure_skip_remote_keywords() && $tmdb_keyword_fetches < 25 && function_exists( 'abh_tmdb_get_json' ) ) {
		$tmdb_keyword_fetches++;
		$data = abh_tmdb_get_json( 'movie/' . (int) $tmdb . '/keywords' );
		if ( is_array( $data ) && function_exists( 'abh_tmdb_keyword_names' ) ) {
			$names    = abh_tmdb_keyword_names( array( 'keywords' => $data ) );
			$resolved = true;
		}
	}
	if ( $resolved ) {
		return abh_conjure_persist_keywords( $post_id, $names );
	}
	return array();
}
}

if ( ! function_exists( 'abh_conjure_overlap_neighbors' ) ) {
/**
 * Related vibes so a film can wear several pills at once.
 *
 * @return array<string,string[]>
 */
function abh_conjure_overlap_neighbors() {
	static $neighbors;
	if ( is_array( $neighbors ) ) {
		return $neighbors;
	}
	$neighbors = array(
		'disco'           => array( 'nightclub', 'neon', 'christmas', 'last call', 'karaoke' ),
		'christmas'       => array( 'disco', 'snow', 'hotel', 'new year', 'christmas party' ),
		'halloween'       => array( 'costume', 'nightclub', 'horror', 'full moon' ),
		'nightclub'       => array( 'disco', 'neon', 'last call', 'karaoke' ),
		'karaoke'         => array( 'disco', 'nightclub', 'talent show' ),
		'vampire'         => array( 'nightclub', 'occult', 'full moon', 'goth' ),
		'werewolf'        => array( 'full moon', 'woods', 'folk horror' ),
		'ghost'           => array( 'haunted house', 'hotel', 'attic' ),
		'occult'          => array( 'witchcraft', 'seance', 'convent' ),
		'nuns'            => array( 'convent', 'occult', 'christmas' ),
		'convent'         => array( 'nuns', 'bell tower', 'occult' ),
		'giallo'          => array( 'slasher', 'black gloves', 'nightclub' ),
		'found footage'   => array( 'vhs', 'camcorder', 'mockumentary' ),
		'vhs'             => array( 'found footage', 'analog curse', 'tape' ),
		'train'           => array( 'last train', 'snow', 'spy' ),
		'hotel'           => array( 'motel', 'christmas', 'elevator', 'room service' ),
		'motel'           => array( 'hotel', 'highway', 'neon' ),
		'snow'            => array( 'christmas', 'cabin', 'ski lodge' ),
		'cabin'           => array( 'woods', 'snow', 'folk horror' ),
		'woods'           => array( 'folk horror', 'cabin', 'summer camp' ),
		'folk horror'     => array( 'woods', 'cult', 'small town' ),
		'small town'      => array( 'diner', 'folk horror', 'christmas' ),
		'diner'           => array( 'neon', 'highway', 'last call' ),
		'heist'           => array( 'casino', 'museum', 'nightclub' ),
		'casino'          => array( 'heist', 'neon', 'nightclub' ),
		'submarine'       => array( 'ocean', 'bunker', 'claustrophobia' ),
		'lighthouse'      => array( 'ocean', 'isolation', 'fog' ),
		'office'          => array( 'christmas party', 'fluorescent', 'fax' ),
		'christmas party' => array( 'christmas', 'office', 'disco' ),
		'wedding'         => array( 'hotel', 'disaster', 'dance' ),
		'funeral'         => array( 'rain', 'inheritance', 'small town' ),
		'robot'           => array( 'android', 'future', 'lonely' ),
		'alien'           => array( 'ufo', 'small town', 'government' ),
		'prison'          => array( 'escape', 'courtroom' ),
		'elevator'        => array( 'apartment', 'hotel', 'locked room' ),
		'apartment'       => array( 'elevator', 'neighbor', 'k-horror' ),
		'j-horror'        => array( 'wet hair', 'vhs', 'ghost' ),
		'punk'            => array( 'nightclub', 'goth', 'diy' ),
		'goth'            => array( 'vampire', 'nightclub', 'punk' ),
		'summer camp'     => array( 'woods', 'slasher', 'lake' ),
		'ski lodge'       => array( 'snow', 'hotel', 'isolation' ),
		'spy'             => array( 'train', 'hotel', 'cold war' ),
		'cold war'        => array( 'spy', 'berlin', 'fluorescent' ),
		'circus'          => array( 'clown', 'carnival', 'carnival lights' ),
		'carnival'        => array( 'circus', 'funhouse', 'night' ),
		'clown'           => array( 'circus', 'carnival', 'uncanny' ),
		'library'         => array( 'librarian', 'occult', 'quiet' ),
		'museum'          => array( 'heist', 'wax museum', 'after hours' ),
		'boat'            => array( 'ocean', 'fog', 'last call' ),
		'ocean'           => array( 'boat', 'lighthouse', 'submarine' ),
		'rain'            => array( 'neon', 'noir', 'funeral' ),
		'neon'            => array( 'disco', 'rain', 'nightclub' ),
		'last call'       => array( 'disco', 'diner', 'nightclub' ),
		'full moon'       => array( 'werewolf', 'vampire', 'halloween' ),
		'slashers'        => array( 'summer camp', 'babysitter', 'halloween' ),
		'slasher'         => array( 'summer camp', 'babysitter', 'halloween' ),
		'babysitter'      => array( 'slasher', 'halloween', 'house' ),
		'time travel'     => array( 'time loop', 'memory', 'amnesia' ),
		'amnesia'         => array( 'identity', 'wrong man', 'detective' ),
		'detective'       => array( 'noir', 'rain', 'amnesia' ),
		'boxing'          => array( 'rain', 'neon', 'underdog' ),
		'wrestling'       => array( 'carnival', 'religion', 'mask' ),
		'food'            => array( 'restaurant', 'cooking', 'cannibal' ),
		'cannibal'        => array( 'jungle', 'food', 'folk horror' ),
		'jungle'          => array( 'cannibal', 'expedition', 'green hell' ),
		'desert'          => array( 'road movie', 'sun', 'mirage' ),
		'road movie'      => array( 'highway', 'motel', 'desert' ),
		'highway'         => array( 'motel', 'diner', 'hitchhike' ),
		'karaoke'         => array( 'disco', 'nightclub' ),
		'new year'        => array( 'christmas', 'countdown', 'hotel' ),
		'snow'            => array( 'christmas', 'train', 'cabin' ),
	);
	return $neighbors;
}
}

if ( ! function_exists( 'abh_conjure_overlap_clusters' ) ) {
function abh_conjure_overlap_clusters() {
	static $clusters;
	if ( is_array( $clusters ) ) {
		return $clusters;
	}
	$clusters = array(
		'after last call'       => array( 'disco', 'nightclub', 'neon', 'last call', 'karaoke', 'diner' ),
		'calendar mischief'     => array( 'christmas', 'halloween', 'new year', 'easter', 'santa', 'krampus', 'christmas party' ),
		'analog curse'          => array( 'vhs', 'betamax', 'super 8', 'tape', 'found footage', 'camcorder' ),
		'sacred and profane'    => array( 'nuns', 'convent', 'occult', 'confession booth', 'bingo', 'midnight mass', 'church' ),
		'vehicles of doom'      => array( 'train', 'subway', 'ferry', 'hitchhike', 'last train', 'bus', 'airport' ),
		'rooms that remember'   => array( 'hotel', 'motel', 'apartment', 'elevator', 'attic', 'basement', 'cabin' ),
		'creatures after midnight' => array( 'vampire', 'werewolf', 'zombie', 'ghost', 'alien', 'mummy' ),
		'party that goes wrong' => array( 'disco', 'christmas', 'wedding', 'karaoke', 'office party', 'christmas party', 'bachelor party', 'prom' ),
		'weather as a character'=> array( 'rain', 'fog', 'snow', 'blizzard', 'storm', 'eclipse' ),
		'small-town static'     => array( 'small town', 'diner', 'folk horror', 'library', 'church' ),
	);
	return $clusters;
}
}

if ( ! function_exists( 'abh_conjure_phrase_in_blob' ) ) {
function abh_conjure_phrase_in_blob( $blob, $phrase ) {
	$phrase = strtolower( trim( (string) $phrase ) );
	if ( $phrase === '' ) {
		return false;
	}
	$blob = (string) $blob;
	$blocked = array(
		'circus' => array( 'media circus', 'political circus' ),
		'mall'   => array( 'small' ),
		// "space opera" and "soap opera" are not opera. TMDB tags Star Odyssey
		// with the space opera keyword, and the bare needle matched the word
		// inside it, so the film wore both Space opera and Opera and the card
		// read as a bug. The longer phrase keeps its own pill; only the opera
		// pill loses the match. A film tagged "Opera House" (Fitzcarraldo) is
		// about opera and keeps it.
		'opera'  => array( 'space opera', 'soap opera' ),
	);
	if ( isset( $blocked[ $phrase ] ) ) {
		foreach ( $blocked[ $phrase ] as $nope ) {
			if ( $nope !== $phrase && strpos( $blob, $nope ) !== false ) {
				$blob = str_replace( $nope, ' ', $blob );
			}
		}
	}
	$pattern = '/(?<![a-z0-9])' . str_replace( '\\ ', '[\\s-]+', preg_quote( $phrase, '/' ) ) . '(?![a-z0-9])/i';
	return (bool) preg_match( $pattern, $blob );
}
}

if ( ! function_exists( 'abh_conjure_needles_in_blob' ) ) {
/**
 * Which of these vibes are in the blob, without compiling a regex for each.
 *
 * abh_conjure_phrase_in_blob() builds and runs one pattern per phrase, and a
 * film is tested against every vibe needle there is — six hundred of them, of
 * which about a dozen land. The row scored every candidate in the catalog that
 * way and spent most of a second doing it.
 *
 * The regex stays the judge: a needle only reaches it when the blob already
 * carries the needle's first word, which is a condition any match must meet —
 * the pattern starts the phrase on a word boundary, so its first run of letters
 * and digits is a whole word of the blob. Every other needle is answered by a
 * hash lookup in the blob's word set instead of a failed pattern.
 *
 * @param string   $blob    Lowercased text to read.
 * @param string[] $needles Phrases to look for.
 * @return string[] The needles that are in the blob, in the order given.
 */
function abh_conjure_needles_in_blob( $blob, $needles ) {
	$blob = strtolower( (string) $blob );
	$hits = array();
	if ( $blob === '' || ! $needles ) {
		return $hits;
	}
	$words = array();
	foreach ( preg_split( '/[^a-z0-9]+/', $blob, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
		$words[ $word ] = true;
	}
	// First word of each needle, worked out once for the whole request.
	static $probes = array();
	foreach ( (array) $needles as $needle ) {
		$needle = (string) $needle;
		if ( $needle === '' ) {
			continue;
		}
		if ( ! isset( $probes[ $needle ] ) ) {
			$probes[ $needle ] = preg_match( '/[a-z0-9]+/', strtolower( $needle ), $m ) ? $m[0] : '';
		}
		$probe = $probes[ $needle ];
		if ( $probe === '' || ! isset( $words[ $probe ] ) ) {
			continue;
		}
		if ( abh_conjure_phrase_in_blob( $blob, $needle ) ) {
			$hits[] = $needle;
		}
	}
	return $hits;
}
}

if ( ! function_exists( 'abh_conjure_term_slug' ) ) {
/**
 * sanitize_title() for a vibe phrase, remembered for the request.
 *
 * The same needles and neighbours come back for every film in the catalog, and
 * sanitize_title() is the most expensive thing in the loop that reads them.
 */
function abh_conjure_term_slug( $text ) {
	$text = (string) $text;
	static $slugs = array();
	if ( ! isset( $slugs[ $text ] ) ) {
		$slugs[ $text ] = sanitize_title( $text );
	}
	return $slugs[ $text ];
}
}

if ( ! function_exists( 'abh_conjure_editorial_terms' ) ) {
function abh_conjure_editorial_terms( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return array();
	}
	$raw   = (string) get_post_meta( $post_id, 'cf_match_tags', true );
	$terms = array();
	foreach ( preg_split( '/[\n,;]+/', $raw ) as $part ) {
		$part = trim( wp_strip_all_tags( (string) $part ) );
		if ( $part === '' || strlen( $part ) < 2 ) {
			continue;
		}
		$slug = sanitize_title( $part );
		if ( $slug !== '' ) {
			$terms[ $slug ] = $part;
		}
	}
	return $terms;
}
}

if ( ! function_exists( 'abh_conjure_terms_for_post' ) ) {
function abh_conjure_terms_for_post( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 ) {
		return array();
	}
	static $term_cache = array();
	if ( isset( $term_cache[ $post_id ] ) ) {
		return $term_cache[ $post_id ];
	}
	$cached = null;
	if ( function_exists( 'abh_conjure_pills_cached_terms' ) ) {
		$cached = abh_conjure_pills_cached_terms( $post_id );
		// An empty index row is not a finished read. Conjure AJAX skips TMDB,
		// and a backfill under that flag used to persist "no pills" forever.
		if ( is_array( $cached ) && $cached ) {
			$term_cache[ $post_id ] = $cached;
			return $cached;
		}
	}
	$skip = array_fill_keys( abh_conjure_skip_terms(), true );
	$terms = array();
	foreach ( abh_conjure_editorial_terms( $post_id ) as $slug => $term ) {
		$terms[ $slug ] = $term;
	}
	foreach ( abh_conjure_keyword_list( $post_id ) as $kw ) {
		if ( isset( $skip[ $kw ] ) || strlen( $kw ) < 4 ) {
			continue;
		}
		$slug = sanitize_title( $kw );
		if ( $slug !== '' ) {
			$terms[ $slug ] = $kw;
		}
	}
	$title = trim( (string) get_post_meta( $post_id, 'cf_movie_name', true ) );
	if ( $title === '' ) {
		$title = trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) );
	}
	$blob = strtolower(
		$title . ' ' .
		(string) get_post_meta( $post_id, 'cf_original_title', true ) . ' ' .
		(string) get_post_meta( $post_id, 'cf_overview', true ) . ' ' .
		(string) get_post_meta( $post_id, 'cf_tagline', true ) . ' ' .
		(string) get_post_meta( $post_id, 'cf_genres', true ) . ' ' .
		(string) get_post_meta( $post_id, 'cf_keywords', true )
	);
	foreach ( abh_conjure_needles_in_blob( $blob, abh_conjure_vibe_needles() ) as $needle ) {
		if ( isset( $skip[ $needle ] ) ) {
			continue;
		}
		$slug = abh_conjure_term_slug( $needle );
		if ( $slug !== '' && ! isset( $terms[ $slug ] ) ) {
			$terms[ $slug ] = $needle;
		}
	}
	$neighbors = abh_conjure_overlap_neighbors();
	$extra     = array();
	$wanted    = array();
	foreach ( $terms as $term ) {
		$key = strtolower( (string) $term );
		if ( empty( $neighbors[ $key ] ) ) {
			continue;
		}
		foreach ( $neighbors[ $key ] as $near ) {
			$near = strtolower( (string) $near );
			if ( $near !== '' && ! isset( $skip[ $near ] ) ) {
				$wanted[ $near ] = true;
			}
		}
	}
	$present = array_fill_keys( abh_conjure_needles_in_blob( $blob, array_keys( $wanted ) ), true );
	foreach ( $terms as $term ) {
		$key = strtolower( (string) $term );
		if ( empty( $neighbors[ $key ] ) ) {
			continue;
		}
		foreach ( $neighbors[ $key ] as $near ) {
			$near = strtolower( (string) $near );
			if ( $near === '' || ! isset( $present[ $near ] ) ) {
				continue;
			}
			$slug = abh_conjure_term_slug( $near );
			if ( $slug !== '' ) {
				$extra[ $slug ] = $near;
			}
		}
	}
	$have = array_map( 'strtolower', array_values( $terms ) );
	foreach ( abh_conjure_overlap_clusters() as $cluster => $members ) {
		foreach ( $members as $member ) {
			if ( in_array( strtolower( (string) $member ), $have, true ) ) {
				$slug = abh_conjure_term_slug( $cluster );
				$extra[ $slug ] = $cluster;
				break;
			}
		}
	}
	foreach ( $extra as $slug => $term ) {
		if ( ! isset( $terms[ $slug ] ) ) {
			$terms[ $slug ] = $term;
		}
	}
	$runtime = function_exists( 'abh_conjure_runtime_minutes' ) ? abh_conjure_runtime_minutes( $post_id ) : (int) get_post_meta( $post_id, 'cf_runtime', true );
	$lang    = strtolower( trim( (string) get_post_meta( $post_id, 'cf_original_language', true ) ) );
	if ( $runtime > 0 && $runtime <= 85 ) {
		$terms['tight-little-picture'] = 'tight little picture';
	}
	if ( $runtime >= 140 ) {
		$terms['an-epic-sit'] = 'an epic sit';
	}
	$spoken = strtolower( (string) get_post_meta( $post_id, 'cf_spoken_languages', true ) );
	$speaks_english = (bool) preg_match( '/\benglish\b/', $spoken );
	if ( $lang !== '' && $lang !== 'en' && ! $speaks_english ) {
		$terms['nobody-speaks-english'] = 'nobody speaks english';
	}
	if ( $terms && function_exists( 'abh_conjure_pills_persist' ) ) {
		abh_conjure_pills_persist( $post_id, $terms );
	}
	$term_cache[ $post_id ] = $terms;
	return $terms;
}
}

if ( ! function_exists( 'abh_conjure_moods_for_post' ) ) {
function abh_conjure_moods_for_post( $post_id ) {
	return array_keys( abh_conjure_terms_for_post( $post_id ) );
}
}

if ( ! function_exists( 'abh_conjure_pills_for_post' ) ) {
function abh_conjure_pills_for_post( $post_id ) {
	$post_id = (int) $post_id;
	if ( $post_id < 1 || ! function_exists( 'abh_conjure_terms_for_post' ) ) {
		return array();
	}
	$map = array();
	foreach ( abh_conjure_terms_for_post( $post_id ) as $term ) {
		$label = function_exists( 'abh_conjure_flavor_label' ) ? abh_conjure_flavor_label( $term ) : (string) $term;
		$id    = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $label ) : sanitize_title( $label );
		if ( $label === '' || $id === '' ) {
			continue;
		}
		$map[ $id ] = $label;
	}
	$runtime = function_exists( 'abh_conjure_runtime_minutes' ) ? abh_conjure_runtime_minutes( $post_id ) : 0;
	if ( $runtime >= 140 ) {
		$map['an-epic-sit'] = 'An epic sit';
	}
	if ( $runtime > 0 && $runtime <= 85 ) {
		$map['tight-little-picture'] = 'Tight little picture';
	}
	natcasesort( $map );
	$pills = array();
	foreach ( $map as $id => $label ) {
		$pills[] = array(
			'id'    => (string) $id,
			'label' => $label,
		);
	}
	return $pills;
}
}

if ( ! function_exists( 'abh_conjure_fill_result_pills' ) ) {
function abh_conjure_fill_result_pills( $item, $post_id, $want_pill = array() ) {
	if ( ! is_array( $item ) ) {
		return $item;
	}
	$parts = isset( $item['relevance_parts'] ) && is_array( $item['relevance_parts'] ) ? $item['relevance_parts'] : array();
	if ( $parts ) {
		return $item;
	}
	$post_id = (int) $post_id;
	if ( $post_id < 1 || ! function_exists( 'abh_conjure_pills_for_post' ) ) {
		return $item;
	}
	$own    = abh_conjure_pills_for_post( $post_id );
	$picked = array();
	if ( is_array( $want_pill ) && $want_pill ) {
		foreach ( $own as $pill ) {
			$id = isset( $pill['id'] ) ? (string) $pill['id'] : '';
			if ( $id !== '' && isset( $want_pill[ $id ] ) ) {
				$picked[] = array(
					'label' => (string) $pill['label'],
					'id'    => $id,
					'pct'   => 0,
				);
			}
		}
	}
	if ( ! $picked ) {
		foreach ( array_slice( $own, 0, 4 ) as $pill ) {
			$id = isset( $pill['id'] ) ? (string) $pill['id'] : '';
			if ( $id === '' ) {
				continue;
			}
			$picked[] = array(
				'label' => (string) $pill['label'],
				'id'    => $id,
				'pct'   => 0,
			);
		}
	}
	$item['relevance_parts'] = $picked;
	return $item;
}
}

if ( ! function_exists( 'abh_conjure_movie_pills_markup' ) ) {
function abh_conjure_movie_pills_markup( $post_id = 0 ) {
	$post_id = (int) $post_id;
	$list    = function_exists( 'abh_conjure_pills_for_post' ) ? abh_conjure_pills_for_post( $post_id ) : array();
	if ( ! $list ) {
		return '';
	}
	$pills = array();
	foreach ( $list as $row ) {
		$pills[ $row['id'] ] = $row['label'];
	}
	$base = function_exists( 'abh_library_conjure_url' ) ? abh_library_conjure_url() : home_url( '/library/?unwatched=1#abh-conjure' );
	$html = '<div class="abh-movie-vibes" aria-label="Vibe pills">';
	foreach ( $pills as $id => $label ) {
		// `from` is the film the pill was read off. A mood alone says what the
		// member wants but not who is asking, and the handler pins that film
		// into the cast for exactly that ask — so a member who stands on a
		// film's page and picks its vibe gets that film back leading the row,
		// even when it is not on their shelf. Without it the pill drops the
		// film it came from and the cast answers from the shelf alone.
		$href = add_query_arg(
			array(
				'from'  => $post_id,
				'mood'  => $id,
				'label' => $label,
			),
			$base
		);
		$html .= '<a class="abh-conjure-pill is-active" data-value="' . esc_attr( $id ) . '" data-abh-open-conjure="1" data-mood="' . esc_attr( $id ) . '" data-label="' . esc_attr( $label ) . '" data-from="' . esc_attr( (string) $post_id ) . '" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a>';
	}
	$html .= '</div>';
	return $html;
}
}

if ( ! function_exists( 'abh_conjure_stack_moods' ) ) {
function abh_conjure_stack_moods( $post_ids ) {
	$post_ids = array_values( array_filter( array_map( 'intval', (array) $post_ids ) ) );
	$by_label = array();
	$GLOBALS['abh_conjure_skip_tmdb_kw'] = true;
	if ( function_exists( 'abh_conjure_pills_prime' ) ) {
		abh_conjure_pills_prime( $post_ids );
	}
	foreach ( $post_ids as $pid ) {
		foreach ( abh_conjure_terms_for_post( $pid ) as $slug => $term ) {
			$label = abh_conjure_flavor_label( $term );
			if ( ! isset( $by_label[ $label ] ) ) {
				$by_label[ $label ] = array(
					'id'    => abh_conjure_pill_id( $label ),
					'films' => array(),
				);
			}
			$by_label[ $label ]['films'][ $pid ] = true;
		}
	}
	$shared = array();
	$unique = array();
	$owner  = array();
	foreach ( $by_label as $label => $row ) {
		$n = count( $row['films'] );
		$pill = array(
			'id'    => $row['id'] !== '' ? $row['id'] : sanitize_title( $label ),
			'label' => $label,
			'n'     => $n,
		);
		if ( $n >= 2 ) {
			$shared[] = $pill;
		} elseif ( $n === 1 ) {
			$unique[] = $pill;
			$pids     = array_keys( $row['films'] );
			$owner[ $label ] = (int) $pids[0];
		}
	}
	shuffle( $shared );
	shuffle( $unique );
	$pool = count( $post_ids );
	// A film with eighty TMDB keywords would otherwise dump eighty unique
	// pills into the orbit and drown films tagged with five. Shared vibes
	// already speak for more than one film, so they stay. Unique tags are
	// capped per film so each title gets the same voice.
	$per_film_unique = $pool <= 24 ? 2 : 1;
	$kept_unique     = array();
	$taken           = array();
	foreach ( $unique as $pill ) {
		$pid = isset( $owner[ $pill['label'] ] ) ? $owner[ $pill['label'] ] : 0;
		$n   = isset( $taken[ $pid ] ) ? $taken[ $pid ] : 0;
		if ( $n >= $per_film_unique ) {
			continue;
		}
		$taken[ $pid ]   = $n + 1;
		$kept_unique[] = $pill;
	}
	$unique = $kept_unique;
	// A short list (a service with three exclusives, a Buy filter) often
	// shares no vibe. Keep every tag that sits on even one film. Larger
	// shelves keep every shared vibe plus one unique tag per film, then
	// cap the orbit so a keyword-heavy title cannot fill the wheel.
	$moods = array();
	foreach ( array_merge( $shared, $unique ) as $pill ) {
		$moods[] = array(
			'id'    => $pill['id'],
			'label' => $pill['label'],
		);
	}
	shuffle( $moods );
	if ( $pool > 8 && count( $moods ) > 36 ) {
		$moods = array_slice( $moods, 0, 36 );
	}
	unset( $GLOBALS['abh_conjure_skip_tmdb_kw'] );
	return $moods;
}
}

if ( ! function_exists( 'abh_conjure_film_relevance' ) ) {
function abh_conjure_film_relevance( $post_id, $want_ids, $genre_list = array(), $decade = '', $origin = '' ) {
	$post_id  = (int) $post_id;
	$matched  = array();
	$want_set = array();
	if ( $want_ids && array_values( (array) $want_ids ) !== (array) $want_ids ) {
		$want_ids = abh_conjure_mood_match_ids( array_merge( array_keys( (array) $want_ids ), array_values( (array) $want_ids ) ) );
	} else {
		$want_ids = abh_conjure_mood_match_ids( $want_ids );
	}
	foreach ( $want_ids as $wid ) {
		$want_set[ $wid ] = true;
	}
	foreach ( abh_conjure_terms_for_post( $post_id ) as $slug => $term ) {
		$fl = abh_conjure_flavor_label( $term );
		$cid = abh_conjure_pill_id( $fl !== '' ? $fl : (string) $term );
		if ( $cid !== '' && ( isset( $want_set[ $cid ] ) || isset( $want_set[ (string) $slug ] ) || isset( $want_set[ sanitize_title( (string) $term ) ] ) ) ) {
			$matched[ $cid ] = $fl !== '' ? $fl : (string) $term;
		}
	}
	$runtime = function_exists( 'abh_conjure_runtime_minutes' ) ? abh_conjure_runtime_minutes( $post_id ) : 0;
	if ( $runtime >= 140 && isset( $want_set['an-epic-sit'] ) ) {
		$matched['an-epic-sit'] = 'An epic sit';
	}
	if ( $runtime > 0 && $runtime <= 85 && isset( $want_set['tight-little-picture'] ) ) {
		$matched['tight-little-picture'] = 'Tight little picture';
	}
	$genre_list = array_values( array_filter( (array) $genre_list ) );
	if ( $genre_list ) {
		$gblob = strtolower( (string) get_post_meta( $post_id, 'cf_genres', true ) );
		foreach ( $genre_list as $g ) {
			if ( $g !== '' && strpos( $gblob, strtolower( (string) $g ) ) !== false ) {
				$gid = abh_conjure_pill_id( $g );
				$matched[ $gid !== '' ? $gid : sanitize_title( $g ) ] = $g;
			}
		}
	}
	if ( preg_match( '/^(\d{4})$/', (string) $decade, $dm ) ) {
		$year  = (int) substr( (string) get_post_meta( $post_id, 'cf_release_date', true ), 0, 4 );
		$start = (int) $dm[1];
		if ( $year >= $start && $year <= $start + 9 ) {
			$lab = $dm[1] . 's';
			$matched[ sanitize_title( $lab ) ] = $lab;
		}
	}
	if ( $origin !== '' ) {
		$oblob = strtoupper( (string) get_post_meta( $post_id, 'cf_origin_country', true ) );
		if ( strpos( $oblob, strtoupper( (string) $origin ) ) !== false ) {
			$matched[ sanitize_title( $origin ) ] = $origin;
		}
	}
	$n     = count( $matched );
	$tags  = count( abh_conjure_terms_for_post( $post_id ) );
	$parts = array();
	if ( $n > 0 ) {
		$base = (int) floor( 100 / $n );
		$rem  = 100 - ( $base * $n );
		$i    = 0;
		foreach ( $matched as $cid => $label ) {
			$parts[] = array(
				'label' => $label,
				'id'    => (string) $cid,
				'pct'   => $base + ( $i < $rem ? 1 : 0 ),
			);
			$i++;
		}
	}
	$checks = count( $want_set ) + count( $genre_list ) + ( $decade !== '' ? 1 : 0 ) + ( $origin !== '' ? 1 : 0 );
	return array(
		'pct'    => $n > 0 && $checks > 0 ? (int) round( 100 * $n / $checks ) : ( $n > 0 ? 100 : 0 ),
		'hits'   => $n,
		'tags'   => $tags,
		'checks' => $checks,
		'parts'  => $parts,
	);
}
}

add_action(
	'wp_ajax_abh_library_conjure',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		if ( function_exists( 'abh_conjure_featured_only' ) && abh_conjure_featured_only() ) {
			abh_conjure_send_featured_cast();
		}
		$GLOBALS['abh_conjure_skip_tmdb_kw'] = true;
		global $wpdb;
		$user_id = get_current_user_id();
		$table   = function_exists( 'abh_library_table' ) ? abh_library_table() : $wpdb->prefix . 'abh_library';
		$limit   = isset( $_POST['limit'] ) ? max( 1, min( 20, absint( $_POST['limit'] ) ) ) : 4;
		// Dice casts may pad to $limit from the same Someday (/ Saw it) shelf.
		// Manual vibe picks stay strict: fewer matches is a fair answer.
		$from_random = isset( $_POST['random'] ) && (string) wp_unslash( $_POST['random'] ) === '1';

		$include_seen = function_exists( 'abh_conjure_request_include_seen' ) && abh_conjure_request_include_seen();
		$avail_want   = function_exists( 'abh_conjure_request_avail' ) ? abh_conjure_request_avail() : array();
		$tone         = function_exists( 'abh_conjure_request_tone' ) ? abh_conjure_request_tone() : 50;
		$tone_on      = function_exists( 'abh_conjure_tone_active' ) && abh_conjure_tone_active( $tone );
		$scare        = function_exists( 'abh_conjure_request_scare' ) ? abh_conjure_request_scare() : 50;
		$scare_on     = function_exists( 'abh_conjure_tone_active' ) && abh_conjure_tone_active( $scare );
		$years        = function_exists( 'abh_conjure_request_years' ) ? abh_conjure_request_years() : array( 1895, (int) gmdate( 'Y' ) );
		$year_from    = (int) $years[0];
		$year_to      = (int) $years[1];
		$years_on     = function_exists( 'abh_conjure_years_active' ) && abh_conjure_years_active( $year_from, $year_to );
		$scope_ids = function_exists( 'abh_conjure_streaming_movie_ids' ) ? abh_conjure_streaming_movie_ids( $user_id ) : null;
		$where     = array( 'l.user_id = %d', 'l.movie_post_id > 0' );
		$vals      = array( $user_id );
		$join      = " FROM {$table} l";
		$need_post_join = false;
		$services = function_exists( 'abh_conjure_services_payload' ) ? abh_conjure_services_payload( $avail_want ) : array();
		if ( is_array( $scope_ids ) ) {
			if ( ! $scope_ids ) {
				wp_send_json_success( array_merge( array( 'items' => array(), 'total' => 0 ), $services ) );
			}
			$where[] = 'l.movie_post_id IN (' . implode( ',', array_map( 'intval', $scope_ids ) ) . ')';
		}
		// Streaming scope still has to be Someday unless the member asked to
		// include films already seen. Next Up stays out either way.
		$where[] = abh_conjure_shelf_sql( $include_seen );

		/* Genre filter: comma-separated genre names */
		$genres_raw = isset( $_POST['genres'] ) ? sanitize_text_field( wp_unslash( $_POST['genres'] ) ) : '';
		$genre_list = $genres_raw !== '' ? array_values( array_filter( array_map( 'trim', explode( ',', $genres_raw ) ) ) ) : array();
		if ( $genres_raw !== '' ) {
			if ( ! empty( $genre_list ) ) {
				$need_post_join = true;
				$genre_clauses = array();
				foreach ( $genre_list as $g ) {
					$genre_clauses[] = 'gm.meta_value LIKE %s';
					$vals[] = '%' . $wpdb->esc_like( $g ) . '%';
				}
				$where[] = '(' . implode( ' OR ', $genre_clauses ) . ')';
			}
		}

		/* Decade filter: e.g. "1980" means 1980–1989 */
		$decade = isset( $_POST['decade'] ) ? sanitize_text_field( wp_unslash( $_POST['decade'] ) ) : '';
		if ( preg_match( '/^(\d{4})$/', $decade, $dm ) ) {
			$need_post_join = true;
			$dec_start = $dm[1];
			$dec_end   = (string) ( (int) $dm[1] + 9 );
			$where[] = 'dm.meta_value BETWEEN %s AND %s';
			$vals[] = $dec_start . '-01-01';
			$vals[] = $dec_end . '-12-31';
		}

		/* Origin filter: country code like "JP", "KR", "FR" */
		$origin = isset( $_POST['origin'] ) ? sanitize_text_field( wp_unslash( $_POST['origin'] ) ) : '';
		if ( $origin !== '' ) {
			$need_post_join = true;
			$where[] = 'om.meta_value LIKE %s';
			$vals[] = '%' . $wpdb->esc_like( $origin ) . '%';
		}

		$moods_raw = isset( $_POST['moods'] ) ? sanitize_text_field( wp_unslash( $_POST['moods'] ) ) : '';
		if ( function_exists( 'abh_stack_progression_allows' ) && ! abh_stack_progression_allows( 'cloud' ) ) {
			$moods_raw = '';
		}
		$moods     = array();
		$picked_ids = array();
		foreach ( explode( ',', $moods_raw ) as $m ) {
			$m = trim( $m );
			if ( $m === '' ) {
				continue;
			}
			$moods[] = $m;
			$pid     = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $m ) : sanitize_title( $m );
			if ( $pid !== '' ) {
				$picked_ids[ $pid ] = true;
			}
			$plain = sanitize_title( $m );
			if ( $plain !== '' ) {
				$picked_ids[ $plain ] = true;
			}
		}
		$moods = abh_conjure_mood_match_ids( $moods );
		$exclude = array();
		if ( isset( $_POST['exclude'] ) ) {
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['exclude'] ) ) ) as $ex ) {
				$ex = absint( $ex );
				if ( $ex ) {
					$exclude[ $ex ] = true;
				}
			}
		}

		/* Build joins for post meta */
		if ( $need_post_join ) {
			$join .= " LEFT JOIN {$wpdb->postmeta} gm ON gm.post_id = l.movie_post_id AND gm.meta_key = 'cf_genres'";
			if ( $decade !== '' ) {
				$join .= " LEFT JOIN {$wpdb->postmeta} dm ON dm.post_id = l.movie_post_id AND dm.meta_key = 'cf_release_date'";
			}
			if ( $origin !== '' ) {
				$join .= " LEFT JOIN {$wpdb->postmeta} om ON om.post_id = l.movie_post_id AND om.meta_key = 'cf_origin_country'";
			}
		}

		$sql_where = ' WHERE ' . implode( ' AND ', $where );

		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT DISTINCT l.id, l.movie_post_id' . $join . $sql_where, $vals
		) );
		if (
			function_exists( 'abh_conjure_include_featured' ) && abh_conjure_include_featured()
			&& function_exists( 'abh_conjure_append_featured_rows' )
		) {
			$rows = abh_conjure_append_featured_rows( $rows, $user_id, $include_seen );
		}
		if ( $rows ) {
			// Every candidate is read for meta and terms below, so prime both
			// in two queries rather than two per film. The shelf is Someday —
			// unwatched, unqueued — not the journal.
			_prime_post_caches( array_map( 'intval', wp_list_pluck( $rows, 'movie_post_id' ) ), true, true );
			// Then take out the films this cast will not hand back: by default
			// anything with no way to watch, or the availability toggles the
			// member turned on (streams here, abroad, a disc, buried treasure).
			$keep_ids = abh_conjure_pool_ids( wp_list_pluck( $rows, 'movie_post_id' ), $avail_want );
			if ( function_exists( 'abh_conjure_axis_keep_ids' ) ) {
				$keep_ids = abh_conjure_axis_keep_ids( $keep_ids, $tone, $scare, $year_from, $year_to );
			}
			$keep = array_fill_keys( $keep_ids, true );
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $keep ) {
						return isset( $keep[ (int) $row->movie_post_id ] );
					}
				)
			);
		}
		if ( $moods && $rows && function_exists( 'abh_conjure_shelf_ids_with_pills' ) ) {
			$hit_ids = abh_conjure_shelf_ids_with_pills( wp_list_pluck( $rows, 'movie_post_id' ), $moods );
			if ( is_array( $hit_ids ) ) {
				$hit = array_fill_keys( $hit_ids, true );
				$rows = array_values(
					array_filter(
						$rows,
						function ( $row ) use ( $hit ) {
							return isset( $hit[ (int) $row->movie_post_id ] );
						}
					)
				);
			}
		} elseif ( $rows && function_exists( 'abh_conjure_pills_prime' ) ) {
			abh_conjure_pills_prime( wp_list_pluck( $rows, 'movie_post_id' ) );
		}
		$scored = array();
		// Eligible shelf films that miss the selected vibes. Dice-only pad pool:
		// stays on Someday (or Someday + Saw it when that toggle is on).
		$fill   = array();
		foreach ( (array) $rows as $row ) {
			$eid = (int) $row->id;
			$pid = (int) $row->movie_post_id;
			if ( isset( $exclude[ $eid ] ) || isset( $exclude[ $pid ] ) ) {
				continue;
			}
			$rel = abh_conjure_film_relevance( $pid, $moods, $genre_list, $decade, $origin );
			if ( ! $from_random && $rel['checks'] > 0 && $rel['hits'] < 1 ) {
				continue;
			}
			$funny = $tone_on && function_exists( 'abh_conjure_film_funny' ) ? abh_conjure_film_funny( $pid ) : 0.5;
			if ( $tone_on && function_exists( 'abh_conjure_tone_keeps' ) && ! abh_conjure_tone_keeps( $tone, $funny ) ) {
				continue;
			}
			$scary = $scare_on && function_exists( 'abh_conjure_film_scary' ) ? abh_conjure_film_scary( $pid ) : 0.5;
			if ( $scare_on && function_exists( 'abh_conjure_tone_keeps' ) && ! abh_conjure_tone_keeps( $scare, $scary ) ) {
				continue;
			}
			$film_year = $years_on && function_exists( 'abh_conjure_film_year' ) ? abh_conjure_film_year( $pid ) : 0;
			if ( $years_on && function_exists( 'abh_conjure_year_keeps' ) && ! abh_conjure_year_keeps( $year_from, $year_to, $film_year ) ) {
				continue;
			}
			$row->relevance  = $rel;
			$row->taste      = 0.0;
			$row->tone_dist  = $tone_on && function_exists( 'abh_conjure_tone_distance' )
				? abh_conjure_tone_distance( $tone, $funny )
				: 0.0;
			$row->scare_dist = $scare_on && function_exists( 'abh_conjure_tone_distance' )
				? abh_conjure_tone_distance( $scare, $scary )
				: 0.0;
			if ( $from_random && $rel['checks'] > 0 && $rel['hits'] < 1 ) {
				$fill[] = $row;
				continue;
			}
			$scored[] = $row;
		}
		$taste_pool = $from_random ? array_merge( $scored, $fill ) : $scored;
		if ( count( $taste_pool ) > 1 && function_exists( 'abh_taste_profile' ) && function_exists( 'abh_taste_score_ids' ) ) {
			// Relevance decides the row; when two films are equally relevant the
			// member's taste breaks the tie, read by the same scorer the Picks
			// row is built from. A film the taste cannot reach keeps 0 and
			// sorts last. Dice fill candidates get the same scores so padding is not random.
			$profile      = abh_taste_profile( $user_id );
			$cids         = array();
			foreach ( $taste_pool as $row ) {
				$cids[] = (int) $row->movie_post_id;
			}
			$taste_scores = abh_taste_score_ids( $profile, $cids );
			foreach ( $taste_pool as $row ) {
				$pid        = (int) $row->movie_post_id;
				$row->taste = isset( $taste_scores[ $pid ]['score'] ) ? (float) $taste_scores[ $pid ]['score'] : 0.0;
			}
		}
		$uniq_scored = array();
		$seen_pid    = array();
		foreach ( $scored as $row ) {
			$pid = (int) $row->movie_post_id;
			if ( $pid > 0 && isset( $seen_pid[ $pid ] ) ) {
				continue;
			}
			if ( $pid > 0 ) {
				$seen_pid[ $pid ] = true;
			}
			$uniq_scored[] = $row;
		}
		$scored = $uniq_scored;
		$uniq_fill = array();
		if ( $from_random ) {
			foreach ( $fill as $row ) {
				$pid = (int) $row->movie_post_id;
				if ( $pid < 1 || isset( $seen_pid[ $pid ] ) ) {
					continue;
				}
				$seen_pid[ $pid ] = true;
				$uniq_fill[]      = $row;
			}
		}
		$fill = $uniq_fill;
		if ( function_exists( 'abh_conjure_drop_retired_rows' ) ) {
			$scored = abh_conjure_drop_retired_rows( $scored, $user_id );
			if ( $from_random ) {
				$fill = abh_conjure_drop_retired_rows( $fill, $user_id );
			}
		}
		$conjure_sort = function ( $a, $b ) use ( $tone_on, $scare_on ) {
			$ha = isset( $a->relevance['hits'] ) ? (int) $a->relevance['hits'] : 0;
			$hb = isset( $b->relevance['hits'] ) ? (int) $b->relevance['hits'] : 0;
			if ( $ha !== $hb ) {
				return $hb <=> $ha;
			}
			if ( $ha > 0 ) {
				$na = isset( $a->relevance['tags'] ) ? (int) $a->relevance['tags'] : 0;
				$nb = isset( $b->relevance['tags'] ) ? (int) $b->relevance['tags'] : 0;
				if ( $na !== $nb ) {
					return $na <=> $nb;
				}
			}
			if ( $tone_on ) {
				$da = isset( $a->tone_dist ) ? (float) $a->tone_dist : 0.0;
				$db = isset( $b->tone_dist ) ? (float) $b->tone_dist : 0.0;
				if ( abs( $da - $db ) > 0.001 ) {
					return $da <=> $db;
				}
			}
			if ( $scare_on ) {
				$sa = isset( $a->scare_dist ) ? (float) $a->scare_dist : 0.0;
				$sb = isset( $b->scare_dist ) ? (float) $b->scare_dist : 0.0;
				if ( abs( $sa - $sb ) > 0.001 ) {
					return $sa <=> $sb;
				}
			}
			$ta = isset( $a->taste ) ? (float) $a->taste : 0.0;
			$tb = isset( $b->taste ) ? (float) $b->taste : 0.0;
			if ( abs( $ta - $tb ) > 0.0001 ) {
				return $tb <=> $ta;
			}
			return ( (int) $a->id ) <=> ( (int) $b->id );
		};
		usort( $scored, $conjure_sort );
		if ( $from_random ) {
			usort( $fill, $conjure_sort );
		}
		$total = count( $scored );
		$scored = array_slice( $scored, 0, $limit );
		// Dice only: mood hits first, then pad from the same Someday (/ Saw it)
		// shelf. Never reach outside the member's stack to fill the desk.
		if ( $from_random && count( $scored ) < $limit && $fill ) {
			$have = array();
			foreach ( $scored as $row ) {
				$pid = (int) $row->movie_post_id;
				if ( $pid > 0 ) {
					$have[ $pid ] = true;
				}
			}
			$want_ids = array();
			foreach ( $moods as $mid ) {
				$mid = is_string( $mid ) ? $mid : (string) $mid;
				if ( $mid !== '' ) {
					$want_ids[ $mid ] = true;
				}
			}
			$soft = array();
			$rest = array();
			foreach ( $fill as $row ) {
				$pid = (int) $row->movie_post_id;
				if ( $pid < 1 || isset( $have[ $pid ] ) || ! function_exists( 'abh_conjure_pills_for_post' ) ) {
					if ( $pid > 0 && ! isset( $have[ $pid ] ) ) {
						$rest[] = $row;
					}
					continue;
				}
				$own     = abh_conjure_pills_for_post( $pid );
				$overlap = array();
				foreach ( $own as $pill ) {
					$id = isset( $pill['id'] ) ? (string) $pill['id'] : '';
					if ( $id !== '' && isset( $want_ids[ $id ] ) ) {
						$overlap[] = array(
							'label' => (string) $pill['label'],
							'id'    => $id,
							'pct'   => 0,
						);
					}
				}
				if ( $overlap ) {
					$row->relevance = array(
						'pct'    => 0,
						'hits'   => count( $overlap ),
						'checks' => count( $want_ids ),
						'tags'   => count( $own ),
						'parts'  => $overlap,
					);
					$soft[] = $row;
				} elseif ( $own ) {
					$rest[] = $row;
				}
			}
			foreach ( array_merge( $soft, $rest ) as $row ) {
				if ( count( $scored ) >= $limit ) {
					break;
				}
				$pid = (int) $row->movie_post_id;
				if ( $pid < 1 || isset( $have[ $pid ] ) ) {
					continue;
				}
				$have[ $pid ] = true;
				$scored[]     = $row;
			}
		}

		$from_pid = isset( $_POST['from'] ) ? absint( $_POST['from'] ) : 0;
		if ( $from_pid > 0 && function_exists( 'abh_conjure_from_allowed' ) && ! abh_conjure_from_allowed( $user_id, $from_pid, $include_seen ) ) {
			$from_pid = 0;
		}
		if ( $from_pid > 0 ) {
			$pinned = false;
			foreach ( $scored as $i => $row ) {
				if ( (int) $row->movie_post_id === $from_pid ) {
					$pinned = $row;
					if ( $i > 0 ) {
						array_splice( $scored, $i, 1 );
						array_unshift( $scored, $pinned );
					}
					break;
				}
			}
			if ( ! $pinned ) {
				$pin                = new stdClass();
				$lib_id             = $wpdb->get_var( $wpdb->prepare(
					"SELECT id FROM {$table} WHERE user_id = %d AND movie_post_id = %d LIMIT 1",
					$user_id,
					$from_pid
				) );
				// No journal row means no entry id: 0 keeps the item builder from
				// reading whatever row happens to wear this film's post id, and
				// sends it to the catalog instead.
				$pin->id            = $lib_id ? (int) $lib_id : 0;
				$pin->movie_post_id = $from_pid;
				$pin->relevance     = abh_conjure_film_relevance( $from_pid, $moods, $genre_list, $decade, $origin );
				$pin->taste         = 0.0;
				array_unshift( $scored, $pin );
				if ( count( $scored ) > $limit ) {
					array_pop( $scored );
				}
			}
		}
		// Manual / film-page casts may still answer from the catalog when the
		// stack has nothing for those vibes. Dice never leaves the shelf.
		if ( ! $from_random && count( $scored ) < 1 && $moods && function_exists( 'abh_conjure_catalog_mood_rows' ) ) {
			$skip = array();
			if ( $from_pid > 0 ) {
				$skip[] = $from_pid;
			}
			$scored = abh_conjure_catalog_mood_rows(
				array(
					'moods'        => $moods,
					'user_id'      => $user_id,
					'include_seen' => $include_seen,
					'avail'        => $avail_want,
					'skip'         => $skip,
					'limit'        => $limit,
					'genre_list'   => $genre_list,
					'decade'       => $decade,
					'origin'       => $origin,
					'tone'         => $tone,
					'scare'        => $scare,
					'year_from'    => $year_from,
					'year_to'      => $year_to,
				)
			);
			$total = count( $scored );
		}

		$want_pill = array();
		foreach ( $moods as $mid ) {
			$mid = is_string( $mid ) ? $mid : (string) $mid;
			if ( $mid !== '' ) {
				$want_pill[ $mid ] = true;
			}
		}
		$items = array();
		foreach ( $scored as $srow ) {
			$pid = (int) $srow->movie_post_id;
			$row = function_exists( 'abh_library_enrich' ) ? abh_library_enrich( abh_library_get( (int) $srow->id, $user_id ) ) : null;
			if ( ! $row ) {
				// A film-page vibe with nothing on Someday, or a pin with no
				// journal row, still has to answer from the catalog.
				$item = function_exists( 'abh_conjure_catalog_item' ) ? abh_conjure_catalog_item( $pid ) : null;
			} else {
				$item = abh_library_item_payload( $row );
			}
			if ( $item ) {
				$rel = isset( $srow->relevance ) ? $srow->relevance : array( 'pct' => 0, 'hits' => 0, 'checks' => 0, 'parts' => array() );
				$item['relevance']        = (int) $rel['pct'];
				$item['relevance_hits']   = (int) $rel['hits'];
				$item['relevance_checks'] = (int) $rel['checks'];
				$item['relevance_parts']  = isset( $rel['parts'] ) ? $rel['parts'] : array();
				if ( function_exists( 'abh_conjure_fill_result_pills' ) ) {
					$item = abh_conjure_fill_result_pills( $item, $pid, $want_pill );
				}
				$tmdb = isset( $item['tmdb'] ) ? (string) $item['tmdb'] : '';
				$item['avail_html'] = function_exists( 'abh_avail_icons_markup' )
					? abh_avail_icons_markup( $pid, $tmdb, false, false )
					: '';
				$items[] = $item;
			}
		}
		if ( function_exists( 'abh_conjure_attach_mine_html' ) ) {
			$items = abh_conjure_attach_mine_html( $items );
		}
		if ( function_exists( 'abh_conjure_attach_library_status' ) ) {
			$items = abh_conjure_attach_library_status( $items );
		}
		// Do not count showings here: the cast animation can outlast the
		// response, and a cancel mid-spin would retire films the member never
		// saw. The client notes them when results actually paint.

		wp_send_json_success( array_merge( array( 'items' => $items, 'total' => $total ), $services ) );
	}
);

add_action(
	'wp_ajax_abh_library_conjure_shown',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		$ids = array();
		if ( isset( $_POST['ids'] ) ) {
			foreach ( explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) as $id ) {
				$id = absint( $id );
				if ( $id ) {
					$ids[] = $id;
				}
			}
		}
		if ( function_exists( 'abh_conjure_remember_shown' ) ) {
			abh_conjure_remember_shown( get_current_user_id(), $ids );
		}
		wp_send_json_success( array( 'ok' => 1 ) );
	}
);

if ( ! function_exists( 'abh_conjure_featured_post_ids' ) ) {
/**
 * Recent featured writeups. The guest vibe wheel and its sample cast both draw from this shelf.
 *
 * @param int $limit
 * @return int[]
 */
function abh_conjure_featured_post_ids( $limit = 48 ) {
	$limit = max( 8, min( 80, (int) $limit ) );
	$key   = 'abh_conjure_featured_ids_v1';
	$cached = get_transient( $key );
	if ( ! is_array( $cached ) ) {
		$cached = array();
		if ( function_exists( 'abh_featured_writeups_query' ) ) {
			$q = abh_featured_writeups_query(
				array(
					'posts_per_page' => 48,
					'no_found_rows'  => true,
				)
			);
			foreach ( (array) $q->posts as $post ) {
				$pid = (int) ( is_object( $post ) ? $post->ID : $post );
				if ( $pid > 0 ) {
					$cached[] = $pid;
				}
			}
			wp_reset_postdata();
		}
		if ( $cached ) {
			set_transient( $key, $cached, 10 * MINUTE_IN_SECONDS );
		}
	}
	return array_slice( array_values( array_unique( array_map( 'intval', $cached ) ) ), 0, $limit );
}
}

if ( ! function_exists( 'abh_conjure_guest_moods' ) ) {
/**
 * Vibe pills that actually sit on featured films, so a guest cast can answer them.
 *
 * @return array<int,array<string,string>>
 */
function abh_conjure_guest_moods() {
	$key    = 'abh_conjure_featured_moods_v1';
	$cached = get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$ids   = abh_conjure_featured_post_ids( 48 );
	$moods = ( $ids && function_exists( 'abh_conjure_stack_moods' ) ) ? abh_conjure_stack_moods( $ids ) : array();
	$out   = array();
	foreach ( (array) $moods as $mood ) {
		$label = is_array( $mood ) && isset( $mood['label'] ) ? trim( (string) $mood['label'] ) : '';
		$id    = is_array( $mood ) && isset( $mood['id'] ) ? trim( (string) $mood['id'] ) : '';
		if ( $label === '' ) {
			continue;
		}
		if ( $id === '' ) {
			$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $label ) : sanitize_title( $label );
		}
		$out[] = array(
			'id'    => $id,
			'label' => $label,
		);
		if ( count( $out ) >= 36 ) {
			break;
		}
	}
	set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
	return $out;
}
}

if ( ! function_exists( 'abh_conjure_guest_cast_items' ) ) {
/**
 * Featured films that match the guest's picked vibes. No moods returns a short sample of the same shelf.
 *
 * @param string[] $moods
 * @param int      $limit
 * @return array<int,array<string,mixed>>
 */
function abh_conjure_guest_cast_items( $moods, $limit = 4, $ids = null ) {
	$limit = max( 1, min( 12, (int) $limit ) );
	if ( ! is_array( $ids ) ) {
		$ids = abh_conjure_featured_post_ids( 48 );
	}
	$avail = function_exists( 'abh_conjure_request_avail' ) ? abh_conjure_request_avail() : array();
	if ( $ids && function_exists( 'abh_conjure_pool_ids' ) ) {
		$ids = abh_conjure_pool_ids( $ids, $avail );
	}
	$want  = array();
	foreach ( (array) $moods as $mood ) {
		$mood = trim( (string) $mood );
		if ( $mood === '' ) {
			continue;
		}
		$id = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $mood ) : sanitize_title( $mood );
		if ( $id !== '' ) {
			$want[ $id ] = true;
		}
		$plain = sanitize_title( $mood );
		if ( $plain !== '' ) {
			$want[ $plain ] = true;
		}
	}
	$GLOBALS['abh_conjure_skip_tmdb_kw'] = true;
	if ( $ids && function_exists( 'abh_conjure_pills_prime' ) ) {
		abh_conjure_pills_prime( $ids );
	}
	$hits = array();
	$rest = array();
	foreach ( $ids as $pid ) {
		$item = function_exists( 'abh_conjure_catalog_item' ) ? abh_conjure_catalog_item( $pid ) : null;
		if ( ! is_array( $item ) ) {
			continue;
		}
		$parts = array();
		if ( function_exists( 'abh_conjure_terms_for_post' ) && function_exists( 'abh_conjure_flavor_label' ) ) {
			foreach ( abh_conjure_terms_for_post( $pid ) as $term ) {
				$label = abh_conjure_flavor_label( $term );
				$tid   = function_exists( 'abh_conjure_pill_id' ) ? abh_conjure_pill_id( $label ) : sanitize_title( $label );
				if ( $tid === '' ) {
					$tid = sanitize_title( $label );
				}
				if ( $want && ( isset( $want[ $tid ] ) || isset( $want[ sanitize_title( $label ) ] ) ) ) {
					$parts[] = array(
						'id'    => $tid,
						'label' => $label,
						'pct'   => 0,
					);
				}
			}
		}
		if ( $parts ) {
			$item['relevance_parts'] = $parts;
			$hits[]                  = $item;
		} else {
			$rest[] = $item;
		}
	}
	unset( $GLOBALS['abh_conjure_skip_tmdb_kw'] );
	$pool = $want ? $hits : $rest;
	shuffle( $pool );
	$pool = array_slice( $pool, 0, $limit );
	if ( function_exists( 'abh_conjure_fill_result_pills' ) ) {
		foreach ( $pool as $i => $item ) {
			$pid        = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
			$pool[ $i ] = abh_conjure_fill_result_pills( $item, $pid, $want );
		}
	}
	if ( function_exists( 'abh_avail_icons_markup' ) ) {
		foreach ( $pool as $i => $item ) {
			$pid  = isset( $item['movie_post_id'] ) ? (int) $item['movie_post_id'] : 0;
			$tmdb = isset( $item['tmdb'] ) ? (int) $item['tmdb'] : 0;
			if ( $pid > 0 ) {
				$pool[ $i ]['avail_html'] = abh_avail_icons_markup( $pid, $tmdb, false, false );
			}
		}
	}
	return $pool;
}
}

if ( ! function_exists( 'abh_conjure_guest_filters_response' ) ) {
function abh_conjure_guest_filters_response() {
	check_ajax_referer( 'abh_library', 'nonce' );
	wp_send_json_success(
		array(
			'genres'  => array(),
			'decades' => array(),
			'origins' => array(),
			'moods'   => abh_conjure_guest_moods(),
			'sample'  => true,
		)
	);
}
}

if ( ! function_exists( 'abh_conjure_guest_cast_response' ) ) {
function abh_conjure_guest_cast_response() {
	check_ajax_referer( 'abh_library', 'nonce' );
	$raw   = isset( $_POST['moods'] ) ? sanitize_text_field( wp_unslash( $_POST['moods'] ) ) : '';
	$moods = array();
	foreach ( explode( ',', $raw ) as $mood ) {
		$mood = trim( $mood );
		if ( $mood !== '' ) {
			$moods[] = $mood;
		}
	}
	$limit = isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 4;
	$items = abh_conjure_guest_cast_items( $moods, $limit > 0 ? $limit : 4 );
	wp_send_json_success(
		array(
			'items'  => $items,
			'total'  => count( $items ),
			'sample' => true,
		)
	);
}
}

add_action( 'wp_ajax_nopriv_abh_library_conjure_filters', 'abh_conjure_guest_filters_response' );
add_action( 'wp_ajax_nopriv_abh_library_conjure', 'abh_conjure_guest_cast_response' );

/* ── Someday Stack filter options (genres, decades, origins in user's stack) ── */
add_action(
	'wp_ajax_abh_library_conjure_filters',
	function () {
		check_ajax_referer( 'abh_library', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Please sign in.' ), 401 );
		}
		if ( function_exists( 'abh_conjure_featured_only' ) && abh_conjure_featured_only() ) {
			$include_seen = function_exists( 'abh_conjure_request_include_seen' ) && abh_conjure_request_include_seen();
			$ids          = function_exists( 'abh_conjure_member_featured_ids' ) ? abh_conjure_member_featured_ids( get_current_user_id(), $include_seen ) : array();
          $moods        = ( $ids && function_exists( 'abh_conjure_stack_moods' ) ) ? abh_conjure_stack_moods( $ids ) : array();
			wp_send_json_success(
				array(
					'genres'   => array(),
					'decades'  => array(),
					'origins'  => array(),
					'moods'    => $moods,
					'featured' => true,
					'pool'     => is_array( $ids ) ? count( $ids ) : 0,
				)
			);
		}
		$GLOBALS['abh_conjure_skip_tmdb_kw'] = true;
		global $wpdb;
		$user_id = get_current_user_id();
		$table   = function_exists( 'abh_library_table' ) ? abh_library_table() : $wpdb->prefix . 'abh_library';

		// The pills have to describe the same shelf the picker draws from, or a
		// pill can be offered that nothing on it can answer. That shelf is the
		// films there is some way to watch — or the availability / already-seen
		// toggles the member turned on (see abh_conjure_pool_ids()), then the
		// Serious/Funny, scare, and year-range sliders
		// (abh_conjure_axis_keep_ids()).
		$include_seen = function_exists( 'abh_conjure_request_include_seen' ) && abh_conjure_request_include_seen();
		$avail_want   = function_exists( 'abh_conjure_request_avail' ) ? abh_conjure_request_avail() : array();
		$tone         = function_exists( 'abh_conjure_request_tone' ) ? abh_conjure_request_tone() : 50;
		$scare        = function_exists( 'abh_conjure_request_scare' ) ? abh_conjure_request_scare() : 50;
		$years        = function_exists( 'abh_conjure_request_years' ) ? abh_conjure_request_years() : array( 1895, (int) gmdate( 'Y' ) );
		$year_from    = (int) $years[0];
		$year_to      = (int) $years[1];
		$scope_ids    = function_exists( 'abh_conjure_streaming_movie_ids' ) ? abh_conjure_streaming_movie_ids( $user_id ) : null;
		if ( is_array( $scope_ids ) ) {
			$post_ids = $scope_ids;
		} else {
			$post_ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT l.movie_post_id FROM {$table} l WHERE l.user_id = %d AND l.movie_post_id > 0 AND " . abh_conjure_shelf_sql( $include_seen ),
				$user_id
			) );
		}
		if (
			function_exists( 'abh_conjure_include_featured' ) && abh_conjure_include_featured()
			&& function_exists( 'abh_conjure_member_featured_ids' )
		) {
			$have = array();
			foreach ( (array) $post_ids as $pid ) {
				$have[ (int) $pid ] = true;
			}
			foreach ( abh_conjure_member_featured_ids( $user_id, $include_seen ) as $pid ) {
				$pid = (int) $pid;
				if ( $pid > 0 && ! isset( $have[ $pid ] ) ) {
					$post_ids[]    = $pid;
					$have[ $pid ] = true;
				}
			}
		}

		$moods = array();
		if ( ! empty( $post_ids ) ) {
			_prime_post_caches( array_map( 'intval', (array) $post_ids ), true, true );
			$post_ids = function_exists( 'abh_conjure_pool_ids' )
				? abh_conjure_pool_ids( $post_ids, $avail_want )
				: $post_ids;
			if ( function_exists( 'abh_conjure_axis_keep_ids' ) ) {
				$post_ids = abh_conjure_axis_keep_ids( $post_ids, $tone, $scare, $year_from, $year_to );
			}
		}
		if ( ! empty( $post_ids ) ) {
			$sorted = $post_ids;
			sort( $sorted, SORT_NUMERIC );
			$mood_key = 'abh_cmo2_' . $user_id . '_' . md5( implode( ',', $sorted ) );
			$cached   = get_transient( $mood_key );
			if ( is_array( $cached ) ) {
				$moods = $cached;
			} else {
				$moods = abh_conjure_stack_moods( $post_ids );
				set_transient( $mood_key, $moods, 10 * MINUTE_IN_SECONDS );
			}
		}

		wp_send_json_success(
			array_merge(
				array(
					'genres'  => array(),
					'decades' => array(),
					'origins' => array(),
					'moods'   => $moods,
					'pool'    => is_array( $post_ids ) ? count( $post_ids ) : 0,
				),
				function_exists( 'abh_conjure_services_payload' ) ? abh_conjure_services_payload( $avail_want ) : array()
			)
		);
	}
);

add_filter( "the_content", function ( $content ) {
	if ( ! is_singular( "movie" ) ) {
		return $content;
	}
	if ( strpos( $content, "abh-library-actions" ) !== false ) {
		return $content;
	}
	$actions = abh_library_actions_markup();
	if ( preg_match( '#<div class="movie-form-spacer"></div>#', $content ) ) {
		return preg_replace( '#<div class="movie-form-spacer"></div>#', '$0' . $actions, $content, 1 );
	}
	if ( preg_match( '#<div class="poster-hero"[\s\S]*?</div>#', $content, $m ) ) {
		return str_replace( $m[0], $m[0] . '<div class="movie-form-spacer"></div>' . $actions, $content );
	}
	return $content;
}, 20 );

add_action(
	'wp_head',
	function () {
		$on_library = function_exists( 'abh_library_pages' ) && is_page( abh_library_pages() );
		$on_front   = function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing();
		if ( ! is_singular( 'movie' ) && ! $on_library && ! $on_front ) {
			return;
		}
		echo '<style id="abh-library-add-focus">
.abh-gold-hover{
  display:inline-block!important;
  cursor:pointer!important;
  position:relative;
  z-index:2;
  transition:background .25s ease,border-color .25s ease,box-shadow .25s ease,transform .25s ease,filter .25s ease!important;
}
.abh-gold-hover:hover{
  background:linear-gradient(180deg,#FFE08A 0%,#F0B24A 100%)!important;
  border-color:#C98C28!important;
  color:#2A4657!important;
  filter:brightness(1.08)!important;
  transform:translateY(-2px)!important;
  box-shadow:0 4px 10px rgba(0,0,0,.18)!important;
}
.abh-gold-hover:focus,
.abh-gold-hover:focus-visible{
  outline:none!important;
  outline-offset:0;
}
.abh-gold-hover:focus:not(:hover),
.abh-gold-hover:focus-visible:not(:hover){
  background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;
  border-color:#B67818!important;
  color:#2A4657!important;
  filter:none!important;
  transform:none!important;
  box-shadow:none!important;
}
/* The theme foundation.css hangs a 1rem bottom margin under .button, and in a
   flex row that margin is real space: each pill box ran 16px taller than the
   pill itself and left 16px of dead space below it. The row spaces itself with
   its own gap, so its buttons carry no vertical margin of their own. */
body.single-movie .abh-library-actions a.abh-submit.button,
body.single-movie .abh-library-actions button.abh-submit.button{
  margin-top:0!important;
  margin-bottom:0!important;
}
@media (max-width:63.9375em){
.movie-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px 12px;margin-top:10px;padding-top:10px;}
body.single-movie .abh-library-actions a.abh-submit.button,
body.single-movie .abh-library-actions button.abh-submit.button{
  display:flex!important;
  align-items:center;
  justify-content:center;
  width:100%;
  margin:0!important;
  box-sizing:border-box;
  padding:12px 14px!important;
  font-size:16px!important;
  line-height:1.2!important;
  min-height:44px!important;
  background:transparent!important;
  color:#2A4657!important;
  border:1px solid rgba(42,70,87,.28)!important;
  box-shadow:none!important;
  transform:none!important;
  filter:none!important;
  text-decoration:none!important;
}
.movie-actions .abh-submit.button.abh-gold-hover,
.movie-actions .abh-gold-hover{
  width:auto;
}
/* The transparent outline above is for the secondary controls. The gold CTA
   (Save / View Entry) keeps its own treatment: the rule
   above ties with, then beats on source order, every .abh-gold-hover rule at
   this width, so a stuck :hover (touch devices) stripped the gradient and
   left dark text on nothing. */
body.single-movie .abh-library-actions a.abh-submit.button.abh-gold-hover,
body.single-movie .abh-library-actions button.abh-submit.button.abh-gold-hover{
  background:linear-gradient(180deg,#F0C15A 0%,#D49B35 100%)!important;
  color:#1A1A1A!important;
  border:1px solid rgba(0,0,0,.12)!important;
  box-shadow:0 1px 2px rgba(0,0,0,.12)!important;
}
body.single-movie .abh-library-actions a.abh-submit.button.abh-gold-hover:hover,
body.single-movie .abh-library-actions button.abh-submit.button.abh-gold-hover:hover{
  background:linear-gradient(180deg,#FFD67A 0%,#E1A33B 100%)!important;
  border-color:#C98C28!important;
  color:#2A4657!important;
  filter:none!important;
  transform:translateY(-2px)!important;
  box-shadow:0 4px 10px rgba(0,0,0,.15)!important;
}
body.single-movie .abh-library-actions a.abh-submit.button.abh-gold-hover:focus:not(:hover),
body.single-movie .abh-library-actions button.abh-submit.button.abh-gold-hover:focus:not(:hover){
  background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;
  border-color:#B67818!important;
  color:#2A4657!important;
  filter:none!important;
  transform:none!important;
  box-shadow:none!important;
}
/* Secondary actions keep the gold hover edge desktop already gives them;
   border only, so the theme stays in charge of text and background. */
body.single-movie .abh-library-actions .abh-submit.button:not(.abh-gold-hover):hover,
body.single-movie .abh-library-actions .abh-submit.button:not(.abh-gold-hover):focus{
  border-color:#C98C28!important;
}
}
</style>';
	},
	120
);

/**
 * The circular icon buttons and the tooltips that hang under them.
 *
 * The footer block below prints this on the pages that draw writeup and
 * library cards, and abh_taste_style() prints it again for the picks row: the
 * row travels into the picks modal, which opens from the header on every page,
 * so a page that draws no card at all still has to be able to show the row's
 * circles and name them. An icon without this CSS still draws (the row pins
 * its own size and colour) but its tip stays at the button's font-size:0 and
 * never appears on hover.
 *
 * @return string
 */
function abh_library_icon_css() {
	return <<<'CSS'
/* ── Icon buttons (outlined glyphs; gold on hover and selection) ── */
.abh-icon-btn{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;justify-content:center;box-sizing:border-box;width:34px;height:34px;margin:0;padding:0;border:0;border-radius:50%;background:transparent;color:#e8eff4;cursor:pointer;position:relative;overflow:visible!important;box-shadow:none;transition:color .2s,transform .15s}
.abh-library-action-svg{overflow:visible}
.abh-icon-btn .abh-library-action-svg{width:20px;height:20px;display:block;overflow:visible;filter:drop-shadow(0 1px 2px rgba(0,0,0,.85))}
.abh-icon-btn:hover{background:transparent;color:#F4C15A;transform:scale(1.08)}
.abh-icon-btn.is-hover-quiet,.abh-icon-btn.is-hover-quiet:hover,.abh-icon-btn.is-hover-quiet:focus,.abh-icon-btn.is-hover-quiet:focus-visible,.abh-icon-btn.is-hover-quiet:active,.abh-icon-btn.is-hover-quiet:disabled,.abh-icon-btn.abh-icon-btn-active.is-hover-quiet,.abh-icon-btn.abh-icon-btn-active.is-hover-quiet:hover,.abh-icon-btn.abh-icon-btn-active.is-hover-quiet:focus,.abh-icon-btn.abh-icon-btn-active.is-hover-quiet:focus-visible{color:#e8eff4!important;-webkit-text-fill-color:#e8eff4;transform:none;opacity:1;cursor:pointer;pointer-events:auto}
.abh-icon-btn.is-hover-quiet .abh-icon-fill{fill:none!important;fill-opacity:1}
.abh-icon-btn:focus{outline:none;background:transparent}
.abh-icon-btn:focus-visible{outline:none;background:transparent;color:#F4C15A}
.abh-icon-btn.abh-icon-btn-active:not(.abh-visit-library),.abh-icon-btn.abh-icon-btn-active:not(.abh-visit-library):disabled,.abh-icon-btn.abh-icon-btn-active:not(.abh-visit-library)[disabled]{background:transparent;color:#F4C15A!important;-webkit-text-fill-color:#F4C15A;opacity:1!important;cursor:pointer;pointer-events:auto}
.abh-icon-btn.abh-icon-btn-active:not(.abh-visit-library):hover,.abh-icon-btn.abh-icon-btn-active:not(.abh-visit-library):focus-visible,.abh-icon-btn.abh-icon-btn-active:not(.abh-visit-library):disabled:hover{background:transparent;color:#FFE08A!important;-webkit-text-fill-color:#FFE08A;transform:none}
.abh-icon-btn:disabled:not(.abh-icon-btn-active){cursor:wait;opacity:.55;pointer-events:none}
.abh-icon-btn.abh-icon-btn-locked,.abh-icon-btn.abh-icon-btn-locked:hover,.abh-icon-btn.abh-icon-btn-locked:focus-visible{color:#9aa8b3!important;opacity:.35;transform:none;cursor:default;pointer-events:none}
.abh-icon-btn.abh-visit-library.abh-icon-btn-active{background:transparent;color:#F4C15A;opacity:1;pointer-events:auto}
.abh-icon-btn.abh-visit-library.abh-icon-btn-active:hover{background:transparent;color:#FFE08A}
.abh-icon-btn.abh-icon-btn-danger:hover{background:transparent;color:#e05555}
.abh-icon-btn-active .abh-icon-fill{fill:#F4C15A!important}
.abh-icon-btn-active .abh-library-action-svg circle{fill:#14222b;stroke:none}
.abh-icon-btn-active .abh-library-action-svg{color:#F4C15A!important}
/* The tip hangs below the icon, free of the button's circle, so a tile's own
   overflow cannot swallow it. */
.abh-icon-tip{position:absolute;left:50%;top:calc(100% + 9px);bottom:auto;transform:translate(-50%,-4px);padding:.3rem .58rem;border-radius:6px;background:var(--abh-card-2,#22333e);border:1px solid rgba(244,193,90,.35);color:var(--abh-text,#eef4f8);font-family:inherit;font-size:.68rem;font-weight:700;letter-spacing:.04em;text-transform:none;line-height:1.2;white-space:nowrap;box-shadow:0 8px 20px rgba(0,0,0,.5);pointer-events:none;opacity:0;visibility:hidden;transition:opacity .14s ease,transform .14s ease;z-index:60}
.abh-icon-tip::before{content:"";position:absolute;left:50%;bottom:100%;width:9px;height:9px;margin-bottom:-5px;transform:translateX(-50%) rotate(45deg);background:var(--abh-card-2,#22333e);border-left:1px solid rgba(244,193,90,.35);border-top:1px solid rgba(244,193,90,.35)}
.abh-icon-tip::after{content:"";position:absolute;left:0;right:0;bottom:100%;height:12px}
.abh-icon-btn:hover .abh-icon-tip,.abh-icon-btn:focus-visible .abh-icon-tip,.abh-icon-btn .abh-icon-tip:hover,.movie-page-hero-journal-lock:hover .abh-icon-tip,.movie-page-hero-journal-lock:focus-visible .abh-icon-tip,.movie-page-hero-journal-lock .abh-icon-tip:hover{opacity:1;visibility:visible;transform:translate(-50%,0);pointer-events:auto}
.abh-icon-btn.is-tip-dismissed .abh-icon-tip,.abh-taste-trailer.is-tip-dismissed .abh-icon-tip,.abh-avail-icon.is-tip-dismissed .abh-icon-tip,.movie-page-hero-journal-lock.is-tip-dismissed .abh-icon-tip,.library-avail-only.is-tip-dismissed .abh-icon-tip,.library-avail-mine.is-tip-dismissed .abh-icon-tip,.library-avail-main.is-tip-dismissed .abh-icon-tip,.abh-collage-pin.is-tip-dismissed .abh-icon-tip{opacity:0!important;visibility:hidden!important}
.abh-taste-trailer{overflow:visible}
.abh-taste-trailer .abh-icon-tip{top:auto;bottom:calc(100% + 10px);transform:translate(-50%,4px)}
.abh-taste-trailer .abh-icon-tip::before{top:100%;bottom:auto;margin:-5px 0 0;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35)}
.abh-taste-trailer .abh-icon-tip::after,.movie-page-hero-journal-place .abh-icon-tip::after,.abh-taste-actions .abh-icon-tip::after,.abh-taste-avail .abh-avail-icon .abh-icon-tip::after{bottom:auto;top:100%}
.abh-taste-trailer:hover .abh-icon-tip,.abh-taste-trailer:focus-visible .abh-icon-tip,.abh-taste-trailer .abh-icon-tip:hover{opacity:1;visibility:visible;transform:translate(-50%,0);pointer-events:auto}
@media (prefers-reduced-motion:reduce){
.abh-icon-btn,.abh-icon-btn:hover,.abh-icon-btn:focus-visible,.abh-icon-btn:active,.movie-page-hero-journal-place .abh-icon-btn:hover,.movie-page-hero-journal-place .abh-icon-btn:focus-visible,.movie-page-hero-journal-place .abh-icon-btn:active{transition:none!important;transform:none!important}
.abh-icon-tip{transition:none!important}
}
@media (hover:none),(pointer:coarse){
.abh-icon-btn.abh-login-gate .abh-icon-tip{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}
.abh-icon-btn.abh-login-gate.is-tip-armed .abh-icon-tip,
.abh-icon-btn.abh-login-gate:focus-visible .abh-icon-tip{opacity:1!important;visibility:visible!important;transform:translate(-50%,0);pointer-events:none;white-space:nowrap;max-width:min(16rem,70vw);text-align:center;}
}
CSS;
}

if ( ! function_exists( 'abh_library_icon_a11y_js' ) ) {
	function abh_library_icon_a11y_js() {
		return <<<'JS'
(function(){
  if (window.__abhIconA11y) return;
  window.__abhIconA11y = true;
  function syncPressed(el){
    if (!el || !el.hasAttribute || !el.hasAttribute("aria-pressed")) return;
    el.setAttribute("aria-pressed", el.classList.contains("abh-icon-btn-active") ? "true" : "false");
  }
  function syncStateDisabled(el){
    if (!el || el.tagName !== "BUTTON") return;
    if (el.classList.contains("abh-visit-library")) return;
    if (el.classList.contains("abh-icon-btn-locked")) {
      el.disabled = false;
      el.setAttribute("aria-disabled", "true");
      return;
    }
    // Active icons stay clickable; disabled is only a short busy lock.
    el.disabled = false;
    el.removeAttribute("aria-disabled");
  }
  function lockSomedayCluster(cluster){
    if (!cluster || !cluster.querySelectorAll) return;
    var sawOn = !!(cluster.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active, .abh-mystuff-saw-it.abh-icon-btn-active, .abh-heart-watched.abh-icon-btn-active"));
    var btns = cluster.querySelectorAll(".abh-taste-someday, .movie-page-hero-journal-someday, .abh-mystuff-to-someday");
    Array.prototype.forEach.call(btns, function(btn){
      var lock = sawOn && !btn.classList.contains("abh-icon-btn-active");
      btn.classList.toggle("abh-icon-btn-locked", lock);
      if (lock) {
        btn.setAttribute("aria-disabled", "true");
        btn.setAttribute("tabindex", "-1");
      } else {
        btn.removeAttribute("aria-disabled");
        btn.removeAttribute("tabindex");
      }
    });
  }
  window.abhLockSomedayWhenWatched = function(root){
    root = root || document;
    if (root.querySelectorAll) {
      var clusters = [];
      if (root.classList && (root.classList.contains("movie-page-hero-journal-place") || root.classList.contains("abh-taste-actions"))) {
        clusters = [root];
      } else {
        clusters = Array.prototype.slice.call(root.querySelectorAll(".movie-page-hero-journal-place, .abh-taste-actions"));
      }
      clusters.forEach(lockSomedayCluster);
    }
  };
  window.abhSetIconActive = function(el, on){
    if (!el) return;
    var wasOn = el.classList.contains("abh-icon-btn-active");
    el.classList.toggle("abh-icon-btn-active", !!on);
    syncPressed(el);
    syncStateDisabled(el);
    var cluster = el.closest && el.closest(".movie-page-hero-journal-place, .abh-taste-actions");
    if (cluster) lockSomedayCluster(cluster);
    // After turning an icon off, :hover would keep it gold until the pointer
    // leaves. Quiet the hover paint until then so un-love (and similar) goes
    // white immediately.
    if (wasOn && !on) {
      el.classList.add("is-hover-quiet");
      var clearQuiet = function () {
        el.classList.remove("is-hover-quiet");
        el.removeEventListener("pointerleave", clearQuiet);
      };
      el.addEventListener("pointerleave", clearQuiet);
    } else if (on) {
      el.classList.remove("is-hover-quiet");
    }
  };
  window.abhClearIconBusy = function(el){
    if (!el || el.tagName !== "BUTTON") return;
    syncStateDisabled(el);
  };
  if (typeof MutationObserver !== "undefined") {
    new MutationObserver(function(muts){
      muts.forEach(function(m){
        if (m.type === "attributes" && m.target && m.target.classList && m.target.classList.contains("abh-icon-btn")) {
          syncPressed(m.target);
          syncStateDisabled(m.target);
        }
      });
    }).observe(document.documentElement, {subtree:true, attributes:true, attributeFilter:["class"]});
  }
  function tipHost(el){
    if (!el || !el.closest) return null;
    return el.closest(".abh-icon-btn, .abh-taste-trailer, .abh-avail-icon, .movie-page-hero-journal-lock, .library-avail-only, .library-avail-mine, .library-avail-main, .abh-collage-pin");
  }
  document.addEventListener("keydown", function(e){
    if (e.key !== "Escape") return;
    var host = tipHost(document.activeElement) || tipHost(e.target);
    if (!host || !host.querySelector || !host.querySelector(".abh-icon-tip")) return;
    host.classList.add("is-tip-dismissed");
  }, true);
  document.addEventListener("blur", function(e){
    var host = tipHost(e.target);
    if (host) host.classList.remove("is-tip-dismissed");
  }, true);
  document.addEventListener("pointerout", function(e){
    var host = tipHost(e.target);
    if (!host) return;
    var next = e.relatedTarget;
    if (next && host.contains(next)) return;
    host.classList.remove("is-tip-dismissed");
  }, true);
  document.addEventListener("click", function(e){
    var locked = e.target && e.target.closest && e.target.closest(".abh-icon-btn-locked");
    if (!locked) return;
    e.preventDefault();
    e.stopPropagation();
  }, true);
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", function(){ window.abhLockSomedayWhenWatched(document); });
  } else {
    window.abhLockSomedayWhenWatched(document);
  }
})();
JS;
	}
}

add_action(
	'wp_footer',
	static function () {
		if ( is_admin() ) {
			return;
		}
		echo '<script id="abh-icon-a11y">' . abh_library_icon_a11y_js() . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	},
	5
);

add_action(
	'wp_footer',
	function () {
		if ( ! is_user_logged_in() || is_admin() ) {
			return;
		}
		$ajax  = admin_url( 'admin-ajax.php' );
		$nonce = wp_create_nonce( 'abh_library' );
		?>
<style id="abh-queue-full-css">
#abh-queue-full.abh-confirm{z-index:100100;}
#abh-queue-full .abh-confirm-card{max-width:24rem;}
#abh-queue-full .abh-confirm-actions{position:relative;z-index:3;display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-end;margin-top:14px;}
#abh-nextup-modal.is-queue-full .abh-nextup-modal-heading{margin-bottom:14px;padding:12px 18px 14px;border:1px solid rgba(244,193,90,.55);border-radius:12px;background:linear-gradient(180deg,rgba(244,193,90,.16),rgba(244,193,90,.05));box-shadow:0 10px 28px rgba(0,0,0,.28);}
#abh-nextup-modal.is-queue-full .abh-nextup-modal-title{color:#F4C15A;font-size:1.35rem;font-weight:800;letter-spacing:.01em;text-shadow:0 1px 0 rgba(0,0,0,.35);}
#abh-nextup-modal .abh-nextup-modal-full-msg{display:none;margin:8px 0 0;max-width:34rem;color:#e8eff4;font-size:.95rem;font-weight:600;line-height:1.45;text-align:center;}
#abh-nextup-modal.is-queue-full .abh-nextup-modal-full-msg{display:block;white-space:pre-line;}
#abh-nextup-modal.is-queue-full .abh-nextup-modal-count{display:none;}
#abh-nextup-modal.is-queue-full .abh-nextup-putback .abh-nextup-return{position:relative;z-index:2;padding:4px 8px;border-radius:8px;color:#F4C15A;box-shadow:inset 0 0 0 1px rgba(244,193,90,.92),inset 0 0 10px rgba(244,193,90,.28),0 0 10px rgba(244,193,90,.22);animation:abh-nextup-queue-glow 1.7s ease-in-out infinite alternate;}
@keyframes abh-nextup-queue-glow{from{box-shadow:inset 0 0 0 1px rgba(244,193,90,.7),inset 0 0 8px rgba(244,193,90,.18),0 0 6px rgba(244,193,90,.14)}to{box-shadow:inset 0 0 0 1px #F4C15A,inset 0 0 14px rgba(244,193,90,.4),0 0 12px rgba(244,193,90,.28)}}
@media (prefers-reduced-motion:reduce){#abh-nextup-modal.is-queue-full .abh-nextup-putback .abh-nextup-return{animation:none}}
#abh-queue-full .abh-queue-full-copy{white-space:pre-line;}
</style>
<div id="abh-queue-full" class="abh-confirm" hidden>
  <div class="abh-confirm-card" role="dialog" aria-modal="true" aria-labelledby="abh-queue-full-title">
    <button type="button" class="abh-confirm-close" aria-label="<?php echo esc_attr__( 'Close', 'abh' ); ?>">&times;</button>
    <h2 id="abh-queue-full-title"><?php echo esc_html__( 'Next Up is full', 'abh' ); ?></h2>
    <p class="abh-queue-full-copy"><?php echo esc_html__( 'You already have four films in Next Up.', 'abh' ); ?><br><?php echo esc_html__( 'Remove one to add this film.', 'abh' ); ?></p>
    <div class="abh-confirm-actions">
      <button type="button" class="abh-confirm-cancel"><?php echo esc_html__( 'Cancel', 'abh' ); ?></button>
      <button type="button" class="abh-submit button abh-queue-full-open"><?php echo esc_html__( 'Open Next Up', 'abh' ); ?></button>
    </div>
  </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  if (window.__abhQueueFullBound) return;
  window.__abhQueueFullBound = true;
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  var queueFull = document.getElementById("abh-queue-full");
  var queuePending = null;
  var queueSaving = false;
  var defaultTitle = <?php echo wp_json_encode( __( 'Next up', 'abh' ) ); ?>;
  var fullTitle = <?php echo wp_json_encode( __( 'Next Up is full', 'abh' ) ); ?>;
  var fullCopyFallback = <?php echo wp_json_encode( "You already have four films in Next Up.\nRemove one to add this film." ); ?>;

  function nextUpModal() {
    return document.getElementById("abh-nextup-modal");
  }

  function cleanFilmTitle(raw) {
    var t = String(raw || "").replace(/\s+/g, " ").trim();
    if (!t) return "";
    return t.replace(/\s*\(\d{4}\)\s*$/, "").trim() || t;
  }

  function filmTitleNear(el) {
    if (!el) return "";
    if (typeof el === "string") return cleanFilmTitle(el);
    if (!el.closest) return cleanFilmTitle(el.textContent || el.getAttribute && el.getAttribute("aria-label") || "");
    // Featured writeups keep the title beside the hover wrap, not inside it.
    var root = el.closest(".movie-tile, .abh-taste-tile, .abh-shelf-pick, .abh-shelf-box, .abh-front-writeup, .abh-home-recent-cell, .movie-page-hero, article.type-movie, .type-movie");
    if (!root) {
      var mediaWrap = el.closest(".abh-front-writeup-media-wrap");
      if (mediaWrap) root = mediaWrap.closest(".abh-front-writeup") || mediaWrap.parentElement;
    }
    var node = root && root.querySelector(".abh-taste-name, .abh-shelf-name, .abh-library-tile-title a, .abh-library-tile-title, .entry-title a, .entry-title, h1.entry-title, .movie-page-title");
    if (node) return cleanFilmTitle(node.textContent || "");
    if (root && (root.getAttribute("aria-label") || root.getAttribute("title"))) {
      return cleanFilmTitle(root.getAttribute("aria-label") || root.getAttribute("title") || "");
    }
    var labeled = el.getAttribute && (el.getAttribute("aria-label") || el.getAttribute("title") || "");
    if (labeled) return cleanFilmTitle(labeled.replace(/^(Add to Next Up|Next Up|Saw it|Someday)\s*/i, ""));
    var pageTitle = document.querySelector(".movie-page-hero .entry-title, article.type-movie .entry-title, h1.entry-title");
    if (pageTitle) return cleanFilmTitle(pageTitle.textContent || "");
    return "";
  }

  function fullCopyFor(title) {
    if (!title) return fullCopyFallback;
    return "You already have four films in Next Up.\nRemove one to add \u201c" + title + "\u201d.";
  }

  function paintQueueFullCopy(title) {
    var copy = fullCopyFor(title);
    if (queueFull) {
      var p = queueFull.querySelector(".abh-queue-full-copy");
      if (p) p.textContent = copy;
    }
    return copy;
  }

  function closeQueueFullPrompt() {
    if (!queueFull) return;
    queueFull.hidden = true;
    document.body.classList.remove("abh-queue-full-open");
    document.body.style.overflow = "";
  }

  function openQueueFullPrompt() {
    if (!queueFull) return;
    queueFull.hidden = false;
    document.body.classList.add("abh-queue-full-open");
    document.body.style.overflow = "hidden";
  }

  function paintQueueFullBanner(on) {
    var modal = nextUpModal();
    if (!modal) return;
    modal.classList.toggle("is-queue-full", !!on);
    var title = modal.querySelector("#abh-nextup-modal-title, .abh-nextup-modal-title");
    if (title) title.textContent = on ? fullTitle : defaultTitle;
    var msg = modal.querySelector(".abh-nextup-modal-full-msg");
    if (!msg) {
      var heading = modal.querySelector(".abh-nextup-modal-heading");
      if (heading) {
        msg = document.createElement("p");
        msg.className = "abh-nextup-modal-full-msg";
        heading.appendChild(msg);
      }
    }
    if (msg) {
      msg.textContent = on ? fullCopyFor(queuePending && queuePending.title) : "";
      msg.hidden = !on;
    }
  }

  function clearQueuePending() {
    queuePending = null;
    queueSaving = false;
    closeQueueFullPrompt();
    paintQueueFullBanner(false);
  }

  function openNextUpForPending() {
    if (!queuePending) return;
    closeQueueFullPrompt();
    paintQueueFullBanner(true);
    if (typeof window.abhOpenNextUpModal === "function") {
      window.abhOpenNextUpModal();
    }
  }

  function queueSave(extra) {
    if (!queuePending || !queuePending.tmdb || queueSaving) return;
    queueSaving = true;
    var pending = queuePending;
    var body = new URLSearchParams();
    body.set("action", "abh_save_library");
    body.set("nonce", nonce);
    body.set("tmdb_id", pending.tmdb);
    body.set("return_shelf", "1");
    var merged = Object.assign({}, pending.extras || {}, extra || {});
    Object.keys(merged).forEach(function (key) {
      if (merged[key] === null || merged[key] === false || merged[key] === "") return;
      body.set(key, String(merged[key]));
    });
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      queueSaving = false;
      if (!data || !data.success || (data.data && data.data.queue_full)) {
        // Slot did not stick — keep waiting and leave the full message up.
        paintQueueFullBanner(true);
        return;
      }
      if (typeof window.abhHomePicksForgetMovie === "function") {
        window.abhHomePicksForgetMovie(0, pending.tmdb || "");
      } else if (typeof window.abhPicksForgetMovie === "function") {
        window.abhPicksForgetMovie(0, pending.tmdb || "");
      }
      if (typeof window.abhDropConjureFilm === "function") {
        window.abhDropConjureFilm(0, pending.tmdb || "");
      }
      clearQueuePending();
      function applyPicksRestore() {
        var restore = data.data && data.data.picks_restore;
        if (!restore) return;
        if (typeof window.abhHomePicksBringFront === "function") {
          window.abhHomePicksBringFront(restore);
          return;
        }
        try {
          sessionStorage.setItem("abh_home_picks_snap_v5", JSON.stringify({
            at: parseInt(restore.cursor, 10) || 0,
            movieId: parseInt(restore.movie_id, 10) || 0,
            tmdb: String(restore.tmdb || "").replace(/\D/g, ""),
            t: Date.now()
          }));
        } catch (err) {}
      }
      // Stay in Next Up with the new lineup — do not run onSaved reloads/navigations.
      if (typeof window.abhApplyLibrarySave === "function") {
        window.abhApplyLibrarySave(data.data);
      } else {
        applyPicksRestore();
        if (typeof window.abhPaintNextUpModal === "function" && data.data && data.data.nextup_html != null) {
          window.abhPaintNextUpModal(data.data.nextup_html);
        } else if (typeof window.abhPaintNextUpDock === "function") {
          window.abhPaintNextUpDock();
        }
      }
      if (typeof window.abhOpenNextUpModal === "function") {
        window.abhOpenNextUpModal();
      }
    }).catch(function () {
      queueSaving = false;
      paintQueueFullBanner(true);
    });
  }

  // After a Next Up slot frees, add the film that was waiting on a full queue.
  window.abhFlushQueueFullPending = function () {
    if (!queuePending || !queuePending.tmdb || queueSaving) return false;
    queueSave({ queued: "1" });
    return true;
  };

  window.abhClearQueueFullPending = clearQueuePending;

  window.abhFilmTitleNear = filmTitleNear;
  window.abhOpenQueueFull = function (items, tmdb, onSaved, extras) {
    extras = extras && typeof extras === "object" ? Object.assign({}, extras) : {};
    var title = cleanFilmTitle(extras.title || "");
    if (!title && extras.from) title = filmTitleNear(extras.from);
    if (!title) title = filmTitleNear(document.querySelector(".movie-page-hero, article.type-movie"));
    delete extras.from;
    delete extras.title;
    queuePending = {
      tmdb: String(tmdb || "").replace(/\D/g, ""),
      onSaved: onSaved,
      extras: extras,
      title: title
    };
    paintQueueFullCopy(title);
    // Show the full message on Next Up itself — not a card over Conjure.
    var conjure = document.getElementById("abh-conjure-modal");
    if (conjure && !conjure.hidden && typeof window.abhCloseConjureModal === "function") {
      window.abhCloseConjureModal();
    }
    openNextUpForPending();
  };

  if (queueFull) {
    queueFull.addEventListener("click", function (e) {
      if (e.target === queueFull || e.target.closest("#abh-queue-full .abh-confirm-close") || e.target.closest("#abh-queue-full .abh-confirm-cancel")) {
        e.preventDefault();
        clearQueuePending();
        return;
      }
      var openBtn = e.target.closest(".abh-queue-full-open");
      if (openBtn) {
        e.preventDefault();
        openNextUpForPending();
      }
    });
  }

  document.addEventListener("click", function (e) {
    if (!queuePending) return;
    var modal = nextUpModal();
    if (!modal || modal.hidden) return;
    if (e.target === modal || e.target.closest(".abh-nextup-modal-close")) {
      clearQueuePending();
    }
  }, true);
});
</script>
		<?php
	},
	20
);

add_action( "wp_footer", function () {
	if ( ! is_user_logged_in() ) {
		return;
	}
	$on_front = function_exists( 'abh_is_front_movies_listing' ) && abh_is_front_movies_listing();
	$on_featured = function_exists( 'abh_is_featured_listing' ) && abh_is_featured_listing();
	if ( ! is_singular( "movie" ) && ! is_page( abh_library_pages() ) && ! $on_front && ! $on_featured ) {
		return;
	}
	$ajax  = admin_url( "admin-ajax.php" );
	$nonce = wp_create_nonce( "abh_library" );
	$tmdb  = function_exists( 'abh_movie_tmdb_id' ) ? abh_movie_tmdb_id() : '';
	$library_url = function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url() : ( function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' ) );
	?>
<style>
.abh-gold-hover{display:inline-block!important;cursor:pointer!important;position:relative;z-index:2;transition:background .25s ease,border-color .25s ease,box-shadow .25s ease,transform .25s ease,filter .25s ease!important}
.abh-gold-hover:hover{background:linear-gradient(180deg,#FFE08A 0%,#F0B24A 100%)!important;border-color:#C98C28!important;color:#2A4657!important;filter:brightness(1.08)!important;transform:translateY(-2px)!important;box-shadow:0 4px 10px rgba(0,0,0,.18)!important}
.abh-gold-hover:focus,.abh-gold-hover:focus-visible{outline:none!important;outline-offset:0}
.abh-gold-hover:focus:not(:hover),.abh-gold-hover:focus-visible:not(:hover){background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;border-color:#B67818!important;color:#2A4657!important;filter:none!important;transform:none!important;box-shadow:none!important}
<?php echo abh_library_icon_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
/* ── Pill buttons (icon + label, on movie-page hero) ── */
.abh-pill-btn{appearance:none;-webkit-appearance:none;display:inline-flex;align-items:center;gap:5px;margin:0;padding:5px 12px 5px 8px;border:1px solid rgba(255,255,255,.12);border-radius:20px;background:transparent;color:#9aa8b3;font:inherit;font-size:.78rem;font-weight:600;line-height:1.2;cursor:pointer;text-decoration:none;transition:border-color .2s,color .2s,background .2s}
.abh-pill-btn .abh-library-action-svg{width:16px;height:16px;flex-shrink:0}
.abh-pill-btn:hover,.abh-pill-btn:focus{border-color:#F4C15A;color:#F4C15A;outline:none}
.abh-pill-btn:disabled{opacity:.6;cursor:wait}
.abh-pill-btn.abh-pill-btn-active{background:rgba(244,193,90,.12);border-color:#F4C15A;color:#F4C15A}
.abh-pill-btn.abh-pill-btn-muted{color:#6b7c86;border-color:rgba(255,255,255,.06)}
.abh-pill-btn.abh-pill-btn-muted:hover{border-color:#e05555;color:#e05555}
/* Quick-save and journal-place wrappers use pill layout */
.movie-page-hero-quick{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.movie-page-hero-journal-place{display:flex;flex-wrap:nowrap;align-items:center;justify-content:center}
.logged-in .abh-library-actions:not(.is-ready) .abh-library-add-wrap,
.logged-in .abh-library-actions:not(.is-ready) .abh-library-remove-wrap { visibility: hidden; }
.abh-library-watched-fields[hidden]{display:none!important;}
.abh-library-watched-fields{gap:10px;}
.abh-library-watch-toggle[hidden]{display:none!important;}
.abh-journal-error{margin:0;color:#b42318;font-size:0.9rem;}
.abh-journal-error[hidden]{display:none!important;}
/* A note published as a comment reports back here, beside Save. The modal id is
   needed to win the colour and casing the theme stamps on paragraphs, and the
   z-index lifts the text above the glow the Save button paints above itself. */
#abh-library-journal-modal .abh-journal-notice{position:relative;z-index:7;flex:0 0 auto;margin:0;color:#1e7e34;font-size:.9rem;line-height:1.35;text-transform:none;}
#abh-library-journal-modal .abh-journal-notice[hidden]{display:none!important;}
#abh-library-journal-modal .abh-journal-notice a{color:inherit;font-weight:700;text-decoration:underline;text-underline-offset:2px;}
#abh-library-journal-modal.abh-confirm{align-items:center;overflow:hidden;padding:12px 12px max(12px,env(safe-area-inset-bottom,0px));background:rgba(20,34,44,.58);}
#abh-library-journal-modal .abh-journal-card{max-width:460px;width:100%;max-height:calc(100vh - 24px);max-height:calc(100dvh - 24px);max-height:calc(100svh - 24px);margin:auto;padding:16px 16px 12px;border-radius:18px;display:flex;flex-direction:column;min-height:0;overflow:hidden;background:#fff;}
#abh-library-journal-modal .abh-journal-film-title{margin:0 36px 12px 0;padding:0;color:#2A4657;font-size:1.05rem;font-weight:700;line-height:1.3;}
#abh-library-journal-modal .abh-journal-film-title[hidden]{display:none!important;}
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-journal-film-title{color:#e8eff4;}
#abh-library-journal-modal .abh-library-journal{display:flex;flex-direction:column;flex:1 1 0%;min-height:0;overflow:hidden;gap:10px;padding-bottom:0;}
#abh-library-journal-modal .abh-library-journal-scroll{flex:1 1 0%;min-height:0!important;overflow-y:auto!important;overscroll-behavior:contain;display:flex;flex-direction:column;gap:10px;padding-bottom:36px;scroll-padding-bottom:36px;}
/* The close X overlaps the form, so it needs an explicit stacking order: the old
   -webkit-overflow-scrolling:touch made the modal's scroll layer composited, and
   on iOS that layer won the hit-test, so the X stayed visible but never got the
   tap. Keep it above the scroller (and the Save button's z-index:6). */
#abh-library-journal-modal .abh-confirm-close{position:absolute;z-index:8;}
#abh-library-journal-modal .abh-library-journal > button.abh-submit,
#abh-library-journal-modal .abh-library-journal > button[type="submit"]{position:relative;flex:0 0 auto;z-index:6;width:100%;margin:0;padding:12px 18px!important;border:2px solid #B67818!important;border-radius:999px!important;background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;color:#2A4657!important;font-weight:700!important;box-shadow:0 -12px 16px rgba(255,255,255,.96);}
#abh-library-journal-modal .abh-library-journal > button.abh-submit:hover,
#abh-library-journal-modal .abh-library-journal > button[type="submit"]:hover{background:linear-gradient(180deg,#FFD67A 0%,#E1A33B 100%)!important;border-color:#C98C28!important;color:#2A4657!important;outline:none!important;transform:translateY(-2px)!important;box-shadow:0 4px 10px rgba(0,0,0,.15),0 -14px 18px rgba(255,255,255,.96)!important;}
#abh-library-journal-modal .abh-library-journal > button.abh-submit:focus,
#abh-library-journal-modal .abh-library-journal > button.abh-submit:focus-visible,
#abh-library-journal-modal .abh-library-journal > button[type="submit"]:focus,
#abh-library-journal-modal .abh-library-journal > button[type="submit"]:focus-visible{outline:none!important;}
#abh-library-journal-modal .abh-library-journal > button.abh-submit:focus:not(:hover),
#abh-library-journal-modal .abh-library-journal > button[type="submit"]:focus:not(:hover){background:linear-gradient(180deg,#F4C15A 0%,#D48B1F 100%)!important;border-color:#B67818!important;transform:none!important;box-shadow:0 -14px 18px rgba(255,255,255,.96)!important;}
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-library-journal > button.abh-submit,
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-library-journal > button[type="submit"],
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-library-journal > button.abh-submit:hover,
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-library-journal > button[type="submit"]:hover,
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-library-journal > button.abh-submit:focus:not(:hover),
html[data-abh-theme="dark"] #abh-library-journal-modal .abh-library-journal > button[type="submit"]:focus:not(:hover){box-shadow:0 -22px 20px 10px #1b2a34!important;}
.abh-library-log-list,.abh-library-viewings-list,.abh-library-notes-list{position:relative;display:flex;flex-direction:column;gap:8px;}
.abh-library-log-list:empty{display:none;}
.abh-library-viewing{display:grid!important;grid-template-columns:auto minmax(0,1fr) 28px;grid-template-areas:"date-label date-input remove" "format-input format-input format-input";column-gap:8px;row-gap:8px;align-items:center;padding:10px 10px 10px 12px;border:1px solid #e2e8ec;border-radius:12px;background:#fbfcfd;float:none!important;width:100%!important;position:relative;z-index:0;flex-shrink:0;isolation:isolate;box-sizing:border-box;}
.abh-library-log-list:not(:has(.abh-library-viewing ~ .abh-library-viewing)) .abh-library-viewing{grid-template-columns:auto minmax(0,1fr);grid-template-areas:"date-label date-input" "format-input format-input";}
.abh-library-log-list:not(:has(.abh-library-viewing ~ .abh-library-viewing)) .abh-library-viewing-remove{display:none;}
@media (max-width:560px){
.abh-library-viewing{grid-template-columns:minmax(0,1fr) 44px!important;grid-template-areas:"date-label remove" "date-input date-input" "format-input format-input"!important;}
.abh-library-log-list:not(:has(.abh-library-viewing ~ .abh-library-viewing)) .abh-library-viewing{grid-template-columns:minmax(0,1fr)!important;grid-template-areas:"date-label" "date-input" "format-input"!important;}
}
.abh-library-viewing>*{float:none!important;clear:none!important;max-width:none!important;}
.abh-library-viewing-date-label{grid-area:date-label;display:flex!important;align-items:center;justify-content:flex-start;gap:8px;position:relative;z-index:1;}
.abh-library-viewing-today{margin:0;padding:6px 8px;min-height:38px;min-width:0;border:0;background:transparent;color:#2A4657;font-size:.68rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;line-height:1;cursor:pointer;position:relative;z-index:2;flex:0 0 auto;touch-action:manipulation;white-space:nowrap;}
.abh-library-viewing-today:hover,.abh-library-viewing-today:focus,.abh-library-viewing-today:focus-visible{color:#B67818;outline:none;}
/* Clear wears the rating's Clear clothes -- 12px, 600, muted, underlined -- so
   the sheet has one Clear and not two. Its padding is only there to keep a
   38px tap target beside Today, which a bare 12px line would not. */
.abh-library-viewing-clear{margin:0;padding:13px 8px 13px 0;border:0;background:transparent;color:#6b7c86;font-size:12px;font-weight:600;line-height:1;letter-spacing:normal;text-transform:none;text-decoration:underline;text-underline-offset:2px;cursor:pointer;position:relative;z-index:2;flex:0 0 auto;touch-action:manipulation;white-space:nowrap;appearance:none;-webkit-appearance:none;box-shadow:none;}
.abh-library-viewing-clear:hover,.abh-library-viewing-clear:focus,.abh-library-viewing-clear:focus-visible{color:#D48B1F;outline:none;}
.abh-library-viewing-clear[hidden],.abh-library-journal-clear[hidden]{display:none!important;}
.abh-library-journal-clear{appearance:none;-webkit-appearance:none;align-self:center;margin:0;padding:4px 0;border:0;background:transparent;color:#6b7c86;font-size:12px;font-weight:600;line-height:1;text-decoration:underline;text-underline-offset:2px;cursor:pointer;}
.abh-library-journal-clear:hover,.abh-library-journal-clear:focus{color:#D48B1F;outline:none;}
.abh-library-viewing-date-label{width:auto!important;margin:0;padding:0;font-size:.68rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#7a8b95;}
.abh-library-viewing-date-input{grid-area:date-input;display:flex!important;gap:6px;align-items:stretch;min-width:0;}
.abh-library-viewing-date-input select{flex:1 1 0;min-width:0;width:auto!important;min-height:38px;margin:0!important;padding:6px 8px;border:1px solid #d7e0e6;border-radius:8px;font-size:16px;font-weight:500;color:#2A4657;background:#fff;}
.abh-library-viewing-date-input select:disabled{opacity:.55;cursor:not-allowed;background:#f3f6f8;}
.abh-library-viewing-year.is-future-year{color:#B67818;}
.abh-library-viewing-year option.is-future-year{color:#B67818;}
.abh-library-viewing-day{flex:1.2 1 5.2em;min-width:5.2em;}
.abh-library-viewing-format-input{grid-area:format-input;}
.abh-library-viewing-format-input{display:block!important;width:100%!important;min-width:0;min-height:38px;margin:0!important;padding:7px 10px;border:1px solid #d7e0e6;border-radius:8px;font-size:16px;font-weight:500;color:#2A4657;background:#fff;box-sizing:border-box;}
.abh-library-viewing-remove{grid-area:remove;align-self:center;justify-self:end;width:28px;height:28px;margin:0;padding:0;border:0;border-radius:999px;background:transparent;color:#8a9aa4;font-size:1.35rem;line-height:1;cursor:pointer;text-decoration:none;}
.abh-loved-mark{display:inline-flex;align-items:center;justify-content:center;margin:0;color:#F4C15A;line-height:1;vertical-align:middle;}
.abh-loved-mark svg{width:13px;height:13px;display:block;}
.abh-loved-mark .abh-icon-fill{fill:currentColor;}
.abh-library-viewing-add{align-self:flex-start;margin:0;padding:4px 0;border:0;background:transparent;color:#2A4657;font-size:.88rem;font-weight:700;cursor:pointer;}
.abh-library-viewing-add:disabled,.abh-library-viewing-add[aria-disabled="true"]{opacity:.6;cursor:not-allowed;}
.abh-library-viewing-add::before{content:"+";margin-right:6px;}
.abh-library-journal:not(.is-watched) .abh-library-log-list:not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-row,
.abh-library-journal.is-watched .abh-library-log-list:not(:has(.abh-library-viewing)):not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-row{grid-template-columns:minmax(0,1fr);gap:0;}
.abh-library-journal:not(.is-watched) .abh-library-log-list:not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-handle,
.abh-library-journal:not(.is-watched) .abh-library-log-list:not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-remove,
.abh-library-journal.is-watched .abh-library-log-list:not(:has(.abh-library-viewing)):not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-handle,
.abh-library-journal.is-watched .abh-library-log-list:not(:has(.abh-library-viewing)):not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-remove{display:none;}
.abh-library-journal:not(.is-watched) .abh-library-log-list:not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-input,
.abh-library-journal:not(.is-watched) .abh-library-log-list:not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-post,
.abh-library-journal.is-watched .abh-library-log-list:not(:has(.abh-library-viewing)):not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-input,
.abh-library-journal.is-watched .abh-library-log-list:not(:has(.abh-library-viewing)):not(:has(.abh-library-note-row ~ .abh-library-note-row)) .abh-library-note-post{grid-column:1;}
/* Rows are placed explicitly: the textarea owns the row's first line, and the
   "post as public comment" opt-in sits under it, clear of the grip and the X. */
.abh-library-note-row{display:grid!important;grid-template-columns:22px minmax(0,1fr) 28px;gap:6px;align-items:start;}
@media (max-width:768px){.abh-library-note-row{grid-template-columns:44px minmax(0,1fr) 44px;}.abh-library-note-handle{width:44px;min-width:44px;margin:0;}.abh-library-note-remove,.abh-library-viewing-remove{width:44px;height:44px;}}
.abh-library-note-input{grid-column:2;grid-row:1;min-width:0;width:100%;box-sizing:border-box;font-size:16px;}
.abh-library-notes textarea{min-height:56px;margin-top:0;text-transform:none;}
.abh-library-note-post{grid-column:2;grid-row:2;display:flex;align-items:center;gap:6px;margin:2px 0 0;color:#5c6f7c;font-size:.82rem;font-weight:600;line-height:1.35;text-transform:none;cursor:pointer;}
.abh-library-note-post input[type="checkbox"]{-webkit-appearance:checkbox;appearance:auto;width:15px!important;height:15px!important;min-width:0;flex:0 0 auto;margin:0 0 0 1px!important;padding:0;accent-color:#B67818;}
/* The opt-in is inert until its own row holds a note (syncNotePostBox), so it
   reads as unavailable instead of as a box that answers to nothing. */
.abh-library-note-post:has(input:disabled){opacity:.6;cursor:not-allowed;}
.abh-library-note-handle{grid-column:1;grid-row:1;align-self:stretch;display:flex;align-items:flex-start;justify-content:center;width:22px;min-height:44px;margin:9px 0 0;padding:0;border:0;background:transparent;color:#8a9aa4;cursor:grab;-webkit-tap-highlight-color:transparent;touch-action:none;}
.abh-library-note-handle svg{display:block;width:12px;height:20px;fill:currentColor;}
.abh-library-note-handle:hover,.abh-library-note-handle:focus,.abh-library-note-handle:focus-visible{color:#B67818;outline:none;}
.abh-library-note-row.is-dragging{position:relative;z-index:3;}
.abh-library-note-row.is-dragging .abh-library-note-handle{cursor:grabbing;color:#B67818;}
.abh-library-note-row.is-dragging .abh-library-note-input{border-color:#C98C28;box-shadow:0 10px 22px rgba(20,34,44,.22);}
.abh-library-note-remove{grid-column:3;grid-row:1;align-self:center;justify-self:end;width:28px;height:28px;margin:0;padding:0;border:0;border-radius:999px;background:transparent;color:#8a9aa4;font-size:1.35rem;line-height:1;cursor:pointer;text-decoration:none;}
.abh-library-note-add{align-self:flex-start;margin:4px 0 0;padding:5px 0;border:0;background:transparent;color:#2A4657;font-size:.88rem;font-weight:700;text-transform:none;cursor:pointer;}
#abh-library-journal-modal .abh-library-notes{margin-bottom:0;}
.abh-library-note-add:disabled,.abh-library-note-add[aria-disabled="true"]{opacity:.4;cursor:not-allowed;}
.abh-library-note-add::before{content:"+";margin-right:6px;}
.abh-library-note-hint[hidden]{display:none!important;}
/* The theme paints every paragraph inside .abh-confirm-card, so the hint needs
   the modal id (plus the shared error red) to win that fight. It also inherits
   the uppercase the theme stamps on .abh-library-notes, so the hint resets its
   own casing (text-transform:none) the same way the note textarea does. The
   writeup hosts the same form under .movie-page-hero-journal, where the hero's
   own uppercase headings would shout the hint, so both hosts carry the reset. */
#abh-library-journal-modal .abh-library-note-hint,
.movie-page-hero-journal .abh-library-note-hint{margin:2px 0 0;color:#b42318;font-size:.82rem;line-height:1.35;text-transform:none;}
#abh-library-journal-modal .abh-library-note-row.is-invalid .abh-library-note-input{border-color:#d92d20 !important;box-shadow:0 0 0 1px rgba(217,45,32,.3);}
@media (max-width:768px){
body.single-movie .abh-library-actions{margin:0 0 8px!important;gap:8px;justify-content:flex-start}
body.single-movie .abh-library-add-wrap,body.single-movie .abh-library-remove-wrap{width:100%;flex-direction:column;gap:8px}
.movie-page-hero .abh-library-add-wrap,.movie-page-hero .abh-library-remove-wrap{width:auto;flex-direction:row;align-items:center;gap:12px}
body.single-movie .abh-library-actions a.abh-submit.button,body.single-movie .abh-library-actions button.abh-submit.button{margin:0!important}
body.single-movie .abh-justwatch{margin:8px 0 0!important;padding:10px 12px 8px!important}
body.single-movie .movie-page-tmdb .abh-justwatch{margin:8px 0 0!important;padding:8px 0 0!important}
body.single-movie .abh-watch-group+.abh-watch-group{margin-top:4px}
body.single-movie .abh-watch-label,body.single-movie .abh-watch-group h3{margin-top:4px}
body.single-movie .abh-watch-providers{gap:4px 6px}
body.single-movie .abh-justwatch-more{margin-top:6px}
body.single-movie .abh-watch-intl{margin-top:8px}
body.single-movie .abh-watch-intl-label{margin:0 0 4px;font-size:.85rem;font-weight:700}
body.single-movie .abh-watch-country-menu{max-width:14rem;margin:0 0 6px}
body.single-movie .abh-watch-country-menu summary{padding:6px 24px 6px 10px;font-size:.82rem}
body.single-movie .abh-watch-country-options{max-height:12rem;margin-top:4px;padding:4px 0}
body.single-movie .abh-watch-country-choice{padding:7px 12px;font-size:.84rem}
body.single-movie .abh-watch-country-name{margin:6px 0 2px;font-size:.75rem;font-weight:700;color:#6b7c86}
body.single-movie .abh-watch-country+.abh-watch-country{margin-top:6px}
body.single-movie .abh-discs{margin-top:8px;padding-top:8px}
body.single-movie .abh-discs-title{margin:0 0 6px}
body.single-movie .movie-page-columns,body.single-movie .movie-page-columns--fb-only,body.single-movie .movie-page-columns--tmdb-only{gap:12px!important}
}
#abh-remove-confirm .abh-confirm-cancel{text-decoration:none!important;}
#abh-remove-confirm .abh-confirm-cancel:hover,#abh-remove-confirm .abh-confirm-cancel:focus{text-decoration:none!important;}
#abh-remove-confirm .abh-confirm-ok{background:none;border:none;padding:0;color:#6b7c86;font-size:.95rem;font-weight:600;cursor:pointer;}
#abh-remove-confirm .abh-confirm-ok:hover,#abh-remove-confirm .abh-confirm-ok:focus{color:#2A4657;text-decoration:underline;}
</style>
<div id="abh-remove-confirm" class="abh-confirm" hidden>
  <div class="abh-confirm-card" role="dialog" aria-modal="true" aria-labelledby="abh-remove-title">
    <h2 id="abh-remove-title">Clear this journal?</h2>
    <p>This clears notes, Next Up, and Saw it for this movie.</p>
    <div class="abh-confirm-actions">
      <button type="button" class="abh-submit button abh-confirm-cancel">Cancel</button>
      <button type="button" class="abh-confirm-ok">Clear</button>
    </div>
  </div>
</div>
<div id="abh-leave-queue" class="abh-confirm" hidden>
  <div class="abh-confirm-card" role="dialog" aria-modal="true" aria-labelledby="abh-leave-queue-title">
    <button type="button" class="abh-confirm-close" aria-label="Close">&times;</button>
    <h2 id="abh-leave-queue-title">Remove from Next Up?</h2>
    <p id="abh-leave-queue-dest">This movie will return to Someday Stack.</p>
    <div class="abh-confirm-actions">
      <button type="button" class="abh-confirm-cancel">Cancel</button>
      <button type="button" class="abh-confirm-ok abh-leave-queue-remove">Remove</button>
    </div>
  </div>
</div>
<div id="abh-library-journal-modal" class="abh-confirm abh-journal-modal" hidden>
  <div class="abh-confirm-card abh-journal-card" role="dialog" aria-modal="true" aria-labelledby="abh-journal-film-title" aria-label="Library journal">
    <button type="button" class="abh-confirm-close" aria-label="Close">&times;</button>
    <h2 id="abh-journal-film-title" class="abh-journal-film-title" hidden></h2>
    <?php echo abh_library_journal_form_markup( null, 'add' ); ?>
  </div>
</div>
<template id="abh-library-viewing-template">
<?php echo abh_library_viewing_row_markup( 0, array(), null, wp_date( 'Y-m-d' ) ); ?>
</template>
<template id="abh-library-note-template">
<?php echo abh_library_note_row_markup( '' ); ?>
</template>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var title = document.querySelector(".saved-movie-details .movie-title");
  if (title && document.body.classList.contains("library-entry")) {
    var name = title.innerText.replace(/\s+/g, " ").trim();
    if (name) document.title = name + " | Anywhere But Hollywood";
  }
  if (document.body.classList.contains("library-entry")) {
    var editLog = document.querySelector(".movie-actions .abh-library-edit");
    if (editLog) {
      window.setTimeout(function () {
        try {
          editLog.focus({ preventScroll: true, focusVisible: false });
        } catch (err) {
          editLog.focus();
        }
      }, 0);
    }
  }
  var ajax = <?php echo wp_json_encode( $ajax ); ?>;
  var nonce = <?php echo wp_json_encode( $nonce ); ?>;
  // Journal icons fire one request per click. A Loved save still in flight
  // would overwrite a later Someday save if the two ran in parallel.
  var moviePlaceWrite = Promise.resolve();
  function enqueueMoviePlaceWrite(task) {
    var run = moviePlaceWrite.then(task, task);
    moviePlaceWrite = run.then(function () {}, function () {});
    return run;
  }
  window.abhReadTileState = function (el) {
    var tile = el && el.closest ? el.closest(".movie-tile, .abh-taste-tile, .abh-shelf-box, .abh-home-recent-cell.has-hover-actions, .abh-front-writeup-media-wrap.has-hover-actions") : null;
    var inLibrary = !!(tile && (tile.hasAttribute("data-watched") || tile.hasAttribute("data-queued")));
    return {
      inLibrary: inLibrary,
      queued: !!(tile && tile.getAttribute("data-queued") === "1"),
      watched: !!(tile && tile.getAttribute("data-watched") === "1"),
      loved: !!(tile && tile.getAttribute("data-loved") === "1")
    };
  };
  if (!window.abhConfirmWatchedToSomeday) {
    window.abhConfirmWatchedToSomeday = function () {
      return window.confirm("Move this movie to Someday Stack? This will delete all past watch dates.");
    };
  }
  window.abhLeaveNextUpMessage = function (from, el) {
    var put = "";
    var node = el && el.closest ? (el.closest("[data-put-back]") || el) : el;
    if (node && node.getAttribute) put = node.getAttribute("data-put-back") || "";
    var sawOn = !!(from && from.watched);
    if (!sawOn && el && el.closest) {
      var place = el.closest(".movie-page-hero-journal-place");
      if (place && place.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active, .abh-heart-watched.abh-icon-btn-active, .abh-mystuff-saw-it.abh-icon-btn-active")) {
        sawOn = true;
      }
    }
    if (sawOn || put === "watched") return "Remove from Next Up? This movie will stay on Saw it.";
    if (put === "picks") return "Remove from Next Up? This movie will return to Picks.";
    if (put === "featured") return "Remove from Next Up? This movie will leave your library.";
    if (put === "catalog") return "Remove from Next Up? This movie will go to Someday Stack.";
    return "Remove from Next Up? This movie will return to Someday Stack.";
  };
  window.abhConfirmLeaveNextUp = function (from, el) {
    return window.confirm(window.abhLeaveNextUpMessage(from, el));
  };
  window.abhConfirmShelfMove = function (from, to, el) {
    if (!from || !from.inLibrary) return true;
    // Stay on Next Up when unsawing; joining the queue is not leaving Saw it.
    if (from.queued && to.queued) return true;
    if (from.watched && to.queued && to.watched) return true;
    // Leave Next Up: Saw it stays on Saw it; otherwise put back to source.
    if (from.queued && !to.queued) {
      return window.abhConfirmLeaveNextUp(from, el);
    }
    if (from.watched && !to.watched && !to.queued) {
      return window.abhConfirmWatchedToSomeday();
    }
    function label(state) {
      if (state.watched) return "Saw it";
      if (state.queued) return "Next Up";
      return "Someday Stack";
    }
    var a = label(from);
    var b = label(to);
    if (a === b) return true;
    return window.confirm("Move this film from " + a + " to " + b + "?");
  };
  var pageTmdb = <?php echo wp_json_encode( $tmdb ); ?>;
  var pageMovieId = <?php echo wp_json_encode( is_singular( 'movie' ) ? (string) get_the_ID() : '0' ); ?>;
  window.abhHomePicksForgetMovie = function (movieId, tmdb) {
    tmdb = String(tmdb || "").replace(/\D/g, "");
    movieId = String(movieId || "0").replace(/\D/g, "");
    if ((!movieId || movieId === "0") && !tmdb) return;
    if (typeof window.abhPicksForgetMovie === "function") {
      window.abhPicksForgetMovie(movieId, tmdb);
    }
    try {
      var key = "abh_home_picks_snap_v5";
      var snap = JSON.parse(sessionStorage.getItem(key) || "");
      if (!snap) return;
      var pinId = String(snap.movieId || snap.movie_id || "").replace(/\D/g, "");
      var pinTmdb = String(snap.tmdb || "").replace(/\D/g, "");
      var hit = (movieId && movieId !== "0" && pinId === movieId) || (tmdb && pinTmdb === tmdb);
      if (hit) {
        delete snap.movieId;
        delete snap.movie_id;
        delete snap.tmdb;
      }
      if (snap.html) {
        var wrap = document.createElement("div");
        wrap.innerHTML = snap.html;
        var tiles = Array.prototype.slice.call(wrap.querySelectorAll(".abh-shelf-pick:not(.abh-shelf-picks-ghost)"));
        var at = parseInt(snap.at, 10);
        if (isNaN(at) || at < 0) at = 0;
        var before = 0;
        var removed = false;
        tiles.forEach(function (el, i) {
          var id = String(el.getAttribute("data-movie-id") || "").replace(/\D/g, "");
          var tm = String(el.getAttribute("data-tmdb") || "").replace(/\D/g, "");
          var gone = (movieId && movieId !== "0" && id === movieId) || (tmdb && tm === tmdb);
          if (!gone) return;
          if (i < at) before++;
          if (el.parentNode) el.parentNode.removeChild(el);
          removed = true;
        });
        if (removed) {
          var left = wrap.querySelectorAll(".abh-shelf-pick:not(.abh-shelf-picks-ghost)");
          at = Math.max(0, at - before);
          if (left.length && at > left.length - 1) at = left.length - 1;
          snap.at = at;
          snap.html = Array.prototype.map.call(left, function (el) { return el.outerHTML; }).join("");
          var now = left[at];
          if (now) {
            snap.movieId = parseInt(now.getAttribute("data-movie-id") || "0", 10) || 0;
            snap.tmdb = String(now.getAttribute("data-tmdb") || "").replace(/\D/g, "");
          }
        }
      }
      snap.t = Date.now();
      sessionStorage.setItem(key, JSON.stringify(snap));
    } catch (err) {}
  };
  function dropFromPicks(tmdb, movieId) {
    window.abhHomePicksForgetMovie(movieId || pageMovieId, tmdb || pageTmdb);
  }
  var libraryUrl = <?php echo wp_json_encode( $library_url ); ?>;
  var dialog = document.getElementById("abh-remove-confirm");
  var journalModal = document.getElementById("abh-library-journal-modal");
  var inlineJournal = document.querySelector(".movie-page-hero-journal form.abh-library-journal");
  var pendingBtn = null;

  var leaveQueue = document.getElementById("abh-leave-queue");
  var leavePending = null;

  function closeLeaveQueue() {
    if (!leaveQueue) return;
    leaveQueue.hidden = true;
    document.body.style.overflow = "";
    leavePending = null;
  }

  function leaveQueueSave() {
    if (!leavePending) return;
    var body = new URLSearchParams();
    // Queue-only leave: omit watched so put-back restores Picks / Someday.
    body.set("action", "abh_save_library");
    body.set("nonce", nonce);
    body.set("tmdb_id", leavePending.tmdb || "");
    body.set("entry_id", leavePending.entryId || "");
    body.set("queued", "0");
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (!data || !data.success) {
        closeLeaveQueue();
        return;
      }
      closeLeaveQueue();
      if (typeof window.abhApplyLibrarySave === "function") {
        window.abhApplyLibrarySave(data.data, function () { window.location.reload(); });
      } else {
        window.location.reload();
      }
    }).catch(function () {
      closeLeaveQueue();
    });
  }

  window.abhConfirmLeaveQueue = function (tmdb, entryId) {
    if (!leaveQueue) return false;
    leavePending = { tmdb: tmdb || "", entryId: entryId || "" };
    leaveQueue.hidden = false;
    document.body.style.overflow = "hidden";
    return true;
  };

  if (leaveQueue) {
    leaveQueue.addEventListener("click", function (e) {
      if (e.target === leaveQueue || e.target.closest("#abh-leave-queue .abh-confirm-close") || e.target.closest("#abh-leave-queue .abh-confirm-cancel")) {
        e.preventDefault();
        closeLeaveQueue();
        return;
      }
      if (e.target.closest(".abh-leave-queue-remove") || e.target.closest("#abh-leave-queue .abh-confirm-ok")) {
        e.preventDefault();
        leaveQueueSave();
      }
    });
  }

  function setLibraryState(inLibrary, entryUrl, queued) {
    var addWrap = document.querySelector(".abh-library-add-wrap");
    var removeWrap = document.querySelector(".abh-library-remove-wrap");
    var box = document.querySelector(".abh-library-actions");
    var visit = document.querySelector(".abh-visit-library");
    if (addWrap) addWrap.hidden = !!queued;
    if (removeWrap) removeWrap.hidden = !inLibrary;
    if (visit && entryUrl) visit.setAttribute("href", entryUrl);
    if (box) box.classList.add("is-ready");
    Array.prototype.forEach.call(document.querySelectorAll(".abh-collage-pin"), function (pin) {
      pin.hidden = !inLibrary;
    });
  }

  function focusQuiet(el) {
    if (!el || typeof el.focus !== "function") return;
    window.setTimeout(function () {
      try {
        el.focus({ preventScroll: true, focusVisible: false });
      } catch (err) {
        el.focus();
      }
    }, 0);
  }

  function focusAddToLibrary() {
    var add = document.querySelector(".abh-library-add-wrap:not([hidden]) .abh-library-add, .abh-library-add-wrap:not([hidden]) .abh-library-login");
    if (add) focusQuiet(add);
  }

  function focusVisitLibrary() {
    var visit = document.querySelector(".abh-library-remove-wrap:not([hidden]) .abh-visit-library");
    if (visit) focusQuiet(visit);
  }

  // The on-screen keyboard shrinks the journal sheet, and iOS re-homes the
  // form's scroll area to the top when it does. Because the note fields are the
  // tallest thing in that scroll area, the field a member just tapped is pushed
  // below the fold: the sheet reads as if the text fields vanished, leaving only
  // the toggle, the date, the stars, and Save. Bring the focused field back into
  // view after it takes focus, and again whenever the visual viewport resizes
  // (the keyboard opening or closing).
  function revealJournalFocus() {
    if (!journalModal || journalModal.hidden) return;
    var scroller = journalModal.querySelector(".abh-library-journal-scroll");
    var el = document.activeElement;
    var inScroller = !!(scroller && el && scroller.contains(el));
    if (inScroller && typeof el.scrollIntoView === "function") {
      el.scrollIntoView({ block: "nearest", inline: "nearest" });
    }
    // The note-format hint sits below the note fields, so pinning the tapped
    // field to the scroll area's bottom edge leaves the hint just past it, under
    // the keyboard. Pull the hint in too whenever it is showing: it is adjacent
    // to the field, so the field stays put and the guidance reads in full.
    var hint = journalModal.querySelector(".abh-library-note-hint");
    if (hint && !hint.hidden && typeof hint.scrollIntoView === "function") {
      hint.scrollIntoView({ block: "nearest", inline: "nearest" });
    }
  }

  function revealJournalFocusSoon() {
    // The scroll area's new height lands a beat after the resize starts, so one
    // pass now and a couple of delayed passes catch the settled layout.
    window.requestAnimationFrame(function () {
      revealJournalFocus();
      window.requestAnimationFrame(revealJournalFocus);
    });
    window.setTimeout(revealJournalFocus, 160);
    window.setTimeout(revealJournalFocus, 360);
  }

  function visibleActionButtons(root) {
    if (!root) return [];
    var nodes = root.querySelectorAll("a.abh-submit.button, button.abh-submit.button, button.abh-confirm-cancel, button.abh-confirm-ok, button.abh-confirm-close");
    return Array.prototype.filter.call(nodes, function (el) {
      if (el.disabled || el.hidden) return false;
      var wrap = el.closest("[hidden]");
      if (wrap && wrap !== root) return false;
      return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    });
  }

  function bindArrowNav(root) {
    if (!root || root.getAttribute("data-abh-arrows")) return;
    root.setAttribute("data-abh-arrows", "1");
    root.addEventListener("keydown", function (e) {
      if (e.key !== "ArrowRight" && e.key !== "ArrowLeft" && e.key !== "ArrowDown" && e.key !== "ArrowUp") return;
      if (e.target && (e.target.tagName === "TEXTAREA" || e.target.tagName === "INPUT" || e.target.tagName === "SELECT")) return;
      var items = visibleActionButtons(root);
      if (items.length < 2) return;
      var i = items.indexOf(document.activeElement);
      if (i < 0) return;
      e.preventDefault();
      var dir = (e.key === "ArrowRight" || e.key === "ArrowDown") ? 1 : -1;
      items[(i + dir + items.length) % items.length].focus();
    });
  }

  function journalFocusables() {
    if (!journalModal || journalModal.hidden) return [];
    var sel = [
      ".abh-confirm-close",
      ".abh-library-watch-opt",
      ".abh-library-viewing-year",
      ".abh-library-viewing-month",
      ".abh-library-viewing-day",
      ".abh-library-viewing-today",
      ".abh-library-viewing-clear",
      "select[name*='[format]']",
      ".abh-library-viewing-remove",
      ".abh-library-viewing-add",
      ".abh-library-note-handle",
      ".abh-library-note-input",
      ".abh-library-note-remove",
      ".abh-library-note-add",
      "button[type='submit']"
    ].join(",");
    return Array.prototype.filter.call(journalModal.querySelectorAll(sel), function (el) {
      if (el.disabled || el.hidden) return false;
      var wrap = el.closest("[hidden]");
      if (wrap && wrap !== journalModal) return false;
      return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    });
  }

  function bindJournalArrowNav() {
    if (!journalModal || journalModal.getAttribute("data-abh-journal-arrows")) return;
    journalModal.setAttribute("data-abh-journal-arrows", "1");
    journalModal.addEventListener("keydown", function (e) {
      var watchedLab = e.target && e.target.closest ? e.target.closest(".abh-library-watch-opt") : null;
      if (watchedLab && journalModal.contains(watchedLab) && (e.key === " " || e.key === "Enter")) {
        e.preventDefault();
        var box = watchedLab.querySelector("input[name='watched']");
        if (box) {
          box.checked = true;
          box.dispatchEvent(new Event("change", { bubbles: true }));
        }
        return;
      }
      if (e.key !== "ArrowRight" && e.key !== "ArrowLeft" && e.key !== "ArrowDown" && e.key !== "ArrowUp") return;
      var t = e.target;
      if (t && t.tagName === "SELECT" && (e.key === "ArrowUp" || e.key === "ArrowDown")) return;
      var items = journalFocusables();
      if (items.length < 2) return;
      var i = items.indexOf(t);
      if (i < 0) return;
      e.preventDefault();
      var dir = (e.key === "ArrowRight" || e.key === "ArrowDown") ? 1 : -1;
      items[(i + dir + items.length) % items.length].focus();
    });
  }

  bindArrowNav(document.querySelector(".abh-library-actions"));
  bindArrowNav(document.querySelector(".movie-actions"));
  bindJournalArrowNav();
  bindArrowNav(dialog);

  function closeJournal() {
    if (journalModal) journalModal.hidden = true;
    paintJournalFilmTitle(null);
    document.body.style.overflow = "";
  }

  // Saving the journal used to reload the page, which restarted any note video
  // the member had playing in the notebook behind the popup. Instead the freshly
  // rendered card is applied in place: the notebook is reconciled row by row so a
  // playing note video keeps its iframe, and the other regions are swapped whole.

  // A note row's identity, used to line the old and new notebooks up. A note that
  // is only a video URL is keyed by that URL, so its player survives a re-render.
  // Anything else is keyed by its text, ignoring the bits the player adds to the
  // DOM while it is expanded (the stage and its Hide Video button).
  function noteRowKey(el) {
    var embed = el.querySelector(".abh-note-embed");
    if (embed && el.children.length === 1) {
      var bareEmbed = true;
      for (var node = el.firstChild; node; node = node.nextSibling) {
        if (node !== embed && node.nodeType === 3 && node.textContent.trim() !== "") {
          bareEmbed = false;
          break;
        }
      }
      if (bareEmbed) return "v|" + (embed.getAttribute("data-embed-src") || "");
    }
    var clone = el.cloneNode(true);
    var transient = clone.querySelectorAll(".abh-note-embed-stage, .abh-note-embed-close");
    for (var i = 0; i < transient.length; i++) {
      if (transient[i].parentNode) transient[i].parentNode.removeChild(transient[i]);
    }
    return "t|" + (clone.textContent || "").replace(/\s+/g, " ").trim();
  }

  // Rebuild the notebook from the freshly rendered paragraphs, reusing every row
  // whose note did not change. A row is never moved: moving the iframe inside it
  // would reload it and restart the video.
  function syncNoteRows(oldText, newText) {
    var oldRows = Array.prototype.slice.call(oldText.children);
    var newRows = Array.prototype.slice.call(newText.children);
    var pool = {};
    oldRows.forEach(function (row) {
      var key = noteRowKey(row);
      (pool[key] = pool[key] || []).push(row);
    });
    var ordered = [];
    var kept = [];
    newRows.forEach(function (row) {
      var queue = pool[noteRowKey(row)];
      if (queue && queue.length) {
        var reuse = queue.shift();
        ordered.push(reuse);
        kept.push(reuse);
      } else {
        ordered.push(row);
      }
    });
    oldRows.forEach(function (row) {
      if (kept.indexOf(row) === -1) oldText.removeChild(row);
    });
    for (var i = 0; i < ordered.length; i++) {
      var want = ordered[i];
      var have = oldText.children[i] || null;
      if (have !== want) oldText.insertBefore(want, have);
    }
  }

  // Replace one region of the card with its freshly rendered copy, creating it in
  // the right place when it is new and dropping it when it is gone.
  function replaceEntryRegion(card, next, selector, order) {
    var details = card.querySelector(".saved-movie-details");
    if (!details) return;
    var oldEl = details.querySelector(selector);
    var newEl = next.querySelector(selector);
    if (oldEl && newEl) {
      oldEl.parentNode.replaceChild(newEl, oldEl);
      return;
    }
    if (oldEl) {
      oldEl.parentNode.removeChild(oldEl);
      return;
    }
    if (newEl) {
      var anchor = null;
      for (var i = order.indexOf(selector) + 1; i < order.length && !anchor; i++) {
        anchor = details.querySelector(order[i]);
      }
      details.insertBefore(newEl, anchor);
    }
  }

  function entryRegionOrder() {
    return [".journal-meta", ".journal-viewings", ".journal-formats", ".movie-notes", ".movie-actions"];
  }

  // The notebook is the one region that can hold a live iframe, so it is
  // reconciled in place: unchanged rows are matched and left standing, so the
  // note video inside keeps playing.
  function syncNotebookRegions(card, next, order) {
    var oldNotes = card.querySelector(".movie-notes");
    var newNotes = next.querySelector(".movie-notes");
    if (oldNotes && newNotes) {
      var oldText = oldNotes.querySelector(".movie-notes-text");
      var newText = newNotes.querySelector(".movie-notes-text");
      if (oldText && newText) syncNoteRows(oldText, newText);
    } else if (oldNotes) {
      oldNotes.parentNode.removeChild(oldNotes);
    } else if (newNotes) {
      replaceEntryRegion(card, next, ".movie-notes", order);
    }
  }

  function parseEntryCard(html) {
    if (!html) return null;
    var tmp = document.createElement("div");
    tmp.innerHTML = html;
    return tmp.querySelector(".saved-movie-card");
  }

  // Bring the entry card up to date with its freshly rendered twin, without a
  // page reload, so a note video already playing keeps running. Returns false
  // when there is nothing usable to swap, so the caller can fall back to reload.
  function applyEntryUpdate(html) {
    var card = document.querySelector(".saved-movie-card");
    if (!card || !card.querySelector(".saved-movie-details")) return false;
    var next = parseEntryCard(html);
    if (!next || !next.querySelector(".saved-movie-details")) return false;
    var order = entryRegionOrder();
    syncNotebookRegions(card, next, order);
    replaceEntryRegion(card, next, ".journal-meta", order);
    replaceEntryRegion(card, next, ".journal-viewings", order);
    replaceEntryRegion(card, next, ".journal-formats", order);
    bindArrowNav(card.querySelector(".movie-actions"));
    return true;
  }

  var viewingTemplate = document.getElementById("abh-library-viewing-template");
  var noteTemplate = document.getElementById("abh-library-note-template");
  var dateToday = <?php echo wp_json_encode( function_exists( 'abh_library_viewer_today' ) ? abh_library_viewer_today() : wp_date( 'Y-m-d' ) ); ?>;
  var dateMax = <?php
	$max_year = function_exists( 'abh_library_watched_at_max_year' ) ? abh_library_watched_at_max_year() : ( (int) wp_date( 'Y' ) + 5 );
	echo wp_json_encode( sprintf( '%04d-12-31', (int) $max_year ) );
  ?>;

  function journalLogList(form) {
    return form ? (form.querySelector(".abh-library-log-list") || form.querySelector(".abh-library-notes-list") || form.querySelector(".abh-library-viewings-list")) : null;
  }

  function resolveLogChild(el) {
    if (!el || !el.classList) return el;
    if (!el.classList.contains("abh-library-inplace-slot")) return el;
    var id = el.getAttribute("data-inplace") || "";
    if (!id) return null;
    return document.querySelector('.abh-library-journal [data-inplace-row="' + id + '"]');
  }

  function walkJournalLog(form, fn) {
    var list = journalLogList(form);
    if (!list) return;
    Array.prototype.forEach.call(list.children, function (el, index) {
      var row = resolveLogChild(el);
      if (row) fn(row, index, list);
    });
  }

  function lastViewingInLog(list) {
    if (!list) return null;
    var last = null;
    Array.prototype.forEach.call(list.children, function (el) {
      var row = resolveLogChild(el);
      if (row && row.classList && row.classList.contains("abh-library-viewing")) last = row;
    });
    return last;
  }

  function canonicalFormatLabel(value) {
    var raw = String(value || "").trim();
    if (raw.replace(/[\s\-_]/g, "").toLowerCase() === "bluray") return "Blu-ray";
    return raw;
  }

  function canonicalWatchKey(key) {
    key = String(key || "");
    if (!key || key === "^") return key;
    var parts = key.split("|");
    if (parts[1] && !/^\d+$/.test(parts[1])) {
      var format = parts[1];
      try { format = decodeURIComponent(format); } catch (err) {}
      parts[1] = encodeURIComponent(canonicalFormatLabel(format));
    }
    return parts.join("|");
  }

  function watchBase(viewing) {
    return String((viewing && viewing.watched_at) || "") + "|" + encodeURIComponent(canonicalFormatLabel((viewing && viewing.format) || ""));
  }

  function parseJournalNotes(notes) {
    var text = String(notes || "").trim();
    if (!text) return [];
    return text.split(/\n\s*\n+/).map(function (part) {
      part = part.trim();
      if (!part) return null;
      var m = part.match(/^@abh-watch (\S+)(?: ([\s\S]*))?$/);
      if (m) {
        var body = (m[2] || "").trim();
        if (!body) return null;
        return { key: canonicalWatchKey(m[1]), text: body };
      }
      return { key: "", text: part };
    }).filter(Boolean);
  }

  function collectOneViewing(row) {
    var select = row ? row.querySelector(".abh-library-viewing-format-input") : null;
    return {
      watched_at: composeWatchedAt(row),
      format: select ? select.value : ""
    };
  }

  function daysInMonth(year, month) {
    var y = parseInt(year, 10);
    var m = parseInt(month, 10);
    if (!y || !m) return 31;
    return new Date(y, m, 0).getDate();
  }

  function parseWatchedParts(value) {
    var raw = (value || "").trim();
    var out = { year: "", month: "", day: "" };
    var m = raw.match(/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/);
    if (!m) return out;
    out.year = m[1];
    out.month = m[2] || "";
    out.day = m[3] || "";
    return out;
  }

  function composeWatchedAt(row) {
    if (!row) return "";
    var yearEl = row.querySelector(".abh-library-viewing-year");
    var monthEl = row.querySelector(".abh-library-viewing-month");
    var dayEl = row.querySelector(".abh-library-viewing-day");
    var year = yearEl ? yearEl.value : "";
    var month = monthEl ? monthEl.value : "";
    var day = dayEl ? dayEl.value : "";
    if (!year) return "";
    if (!month) return year;
    if (!day) return year + "-" + month;
    return year + "-" + month + "-" + day;
  }

  function schedulingMaxYear() {
    // Prefer the server horizon, but never trust a stale page that still baked
    // dateMax as "today" — fall back to clock + 5 so future years appear.
    var fromPhp = parseInt((parseWatchedParts(dateMax).year || ""), 10) || 0;
    var fromClock = (new Date()).getFullYear() + 5;
    return Math.max(fromPhp, fromClock);
  }

  function schedulingNowYear() {
    return (new Date()).getFullYear();
  }

  function weekdayShort(year, month, day) {
    var dt = new Date(parseInt(year, 10), parseInt(month, 10) - 1, parseInt(day, 10), 12);
    if (isNaN(dt.getTime())) return "";
    try {
      return dt.toLocaleDateString(undefined, { weekday: "short" });
    } catch (err) {
      return ["Sun","Mon","Tue","Wed","Thu","Fri","Sat"][dt.getDay()] || "";
    }
  }

  function syncYearFutureTone(yearEl) {
    if (!yearEl) return;
    var y = parseInt(yearEl.value, 10) || 0;
    yearEl.classList.toggle("is-future-year", y > schedulingNowYear());
  }

  function viewingAllowsBlankDate(row) {
    return !!(row && row.getAttribute && row.getAttribute("data-opt-in-date") === "1");
  }

  function yearSelectAllowBlank(yearEl) {
    var row = yearEl && yearEl.closest ? yearEl.closest(".abh-library-viewing") : null;
    return viewingAllowsBlankDate(row);
  }

  function fillYearSelect(yearEl, keep) {
    var maxYear = schedulingMaxYear();
    var nowYear = schedulingNowYear();
    yearEl.setAttribute("data-abh-horizon", String(maxYear));
    yearEl.setAttribute("data-abh-now", String(nowYear));
    yearEl.innerHTML = "";
    var y;
    var opt;
    if (yearSelectAllowBlank(yearEl)) {
      opt = document.createElement("option");
      opt.value = "";
      opt.textContent = "Year";
      yearEl.appendChild(opt);
    }
    // macOS ignores option colors; Upcoming / Past groups are the reliable cue.
    if (maxYear > nowYear) {
      var upcoming = document.createElement("optgroup");
      upcoming.label = "Upcoming";
      for (y = maxYear; y > nowYear; y--) {
        opt = document.createElement("option");
        opt.value = String(y);
        opt.textContent = String(y);
        opt.className = "is-future-year";
        opt.setAttribute("data-future", "1");
        upcoming.appendChild(opt);
      }
      yearEl.appendChild(upcoming);
    }
    var past = document.createElement("optgroup");
    past.label = "Past & present";
    for (y = nowYear; y >= 1888; y--) {
      opt = document.createElement("option");
      opt.value = String(y);
      opt.textContent = String(y);
      past.appendChild(opt);
    }
    yearEl.appendChild(past);
    if (keep && yearEl.querySelector('option[value="' + keep + '"]')) {
      yearEl.value = keep;
    } else if (yearSelectAllowBlank(yearEl)) {
      yearEl.value = "";
    } else {
      yearEl.value = String(nowYear);
    }
    syncYearFutureTone(yearEl);
  }

  function ensureViewingYearOptions(yearEl) {
    if (!yearEl) return;
    var maxYear = schedulingMaxYear();
    var nowYear = schedulingNowYear();
    if (!maxYear) return;
    var keep = yearEl.value;
    var have = {};
    var hasBlank = false;
    var hasGroups = !!yearEl.querySelector("optgroup");
    Array.prototype.forEach.call(yearEl.options, function (opt) {
      if (opt.value) have[opt.value] = true;
      else hasBlank = true;
    });
    var missing = !hasGroups || (yearSelectAllowBlank(yearEl) !== hasBlank);
    for (var y = maxYear; !missing && y >= 1888; y--) {
      if (!have[String(y)]) missing = true;
    }
    if (!missing) {
      yearEl.setAttribute("data-abh-horizon", String(maxYear));
      yearEl.setAttribute("data-abh-now", String(nowYear));
      if (!keep && !yearSelectAllowBlank(yearEl)) yearEl.value = String(nowYear);
      syncYearFutureTone(yearEl);
      return;
    }
    fillYearSelect(yearEl, keep);
  }

  function viewingDateIsDefault(row) {
    if (!row) return true;
    var yearEl = row.querySelector(".abh-library-viewing-year");
    var monthEl = row.querySelector(".abh-library-viewing-month");
    var dayEl = row.querySelector(".abh-library-viewing-day");
    var y = yearEl ? yearEl.value : "";
    var m = monthEl ? monthEl.value : "";
    var d = dayEl ? dayEl.value : "";
    if (viewingAllowsBlankDate(row)) return !y && !m && !d;
    return y === String(schedulingNowYear()) && !m && !d;
  }

  function fillDaySelect(dayEl, year, month, keep) {
    if (!dayEl) return;
    dayEl.innerHTML = '<option value="">Day</option>';
    if (!year || !month) return;
    var maxDay = daysInMonth(year, month);
    for (var d = 1; d <= maxDay; d++) {
      var val = d < 10 ? "0" + d : String(d);
      var opt = document.createElement("option");
      opt.value = val;
      var wd = weekdayShort(year, month, d);
      opt.textContent = wd ? wd + " " + d : String(d);
      dayEl.appendChild(opt);
    }
    if (keep && parseInt(keep, 10) <= maxDay) dayEl.value = keep;
  }

  function syncViewingDateControls(row) {
    if (!row) return;
    // Clear stays hidden while the row is still on the default "this year" only.
    var clearBtn = row.querySelector(".abh-library-viewing-clear");
    var yearEl = row.querySelector(".abh-library-viewing-year");
    var monthEl = row.querySelector(".abh-library-viewing-month");
    var dayEl = row.querySelector(".abh-library-viewing-day");
    if (!yearEl || !monthEl || !dayEl) return;
    ensureViewingYearOptions(yearEl);
    if (!yearEl.value && !viewingAllowsBlankDate(row)) yearEl.value = String(schedulingNowYear());
    syncYearFutureTone(yearEl);
    if (clearBtn) clearBtn.hidden = viewingDateIsDefault(row);
    var todayBtn = row.querySelector(".abh-library-viewing-today");
    if (todayBtn) todayBtn.classList.toggle("is-current", composeWatchedAt(row) === dateToday);
    var year = yearEl.value;
    var month = monthEl.value;
    var day = dayEl.value;
    monthEl.disabled = !year;
    dayEl.disabled = !year || !month;
    if (!year) {
      monthEl.value = "";
      dayEl.value = "";
      return;
    }
    // Future dates are allowed: every month and every day in that month can be
    // picked. The year list (through dateMax) is the scheduling horizon.
    Array.prototype.forEach.call(monthEl.options, function (opt) {
      if (!opt.value) return;
      opt.hidden = false;
      opt.disabled = false;
    });
    dayEl.disabled = !month;
    if (!month) {
      dayEl.value = "";
      return;
    }
    fillDaySelect(dayEl, year, month, day);
  }

  function setViewingDate(row, value) {
    if (!row) return;
    var parts = parseWatchedParts(value);
    var yearEl = row.querySelector(".abh-library-viewing-year");
    var monthEl = row.querySelector(".abh-library-viewing-month");
    var dayEl = row.querySelector(".abh-library-viewing-day");
    if (!parts.year && viewingAllowsBlankDate(row)) {
      if (yearEl) {
        fillYearSelect(yearEl, "");
        yearEl.value = "";
      }
      if (monthEl) monthEl.value = "";
      if (dayEl) dayEl.value = "";
      syncViewingDateControls(row);
      return;
    }
    // No blank year row: an empty date resets to this year with month/day open.
    if (yearEl) yearEl.value = parts.year || String(schedulingNowYear());
    if (monthEl) monthEl.value = parts.month;
    syncViewingDateControls(row);
    if (dayEl) dayEl.value = parts.day || "";
    syncViewingDateControls(row);
  }

  function reindexViewings(form) {
    if (!form) return;
    form.querySelectorAll(".abh-library-viewing").forEach(function (row, i) {
      row.querySelectorAll("input, select").forEach(function (el) {
        var name = el.getAttribute("name") || "";
        el.setAttribute("name", name.replace(/viewings\[\d+\]/, "viewings[" + i + "]"));
        if (el.classList.contains("abh-library-viewing-year")) el.id = "abh-viewing-year-" + i;
        if (el.classList.contains("abh-library-viewing-month")) el.id = "abh-viewing-month-" + i;
        if (el.classList.contains("abh-library-viewing-day")) el.id = "abh-viewing-day-" + i;
        if (el.classList.contains("abh-library-viewing-format-input")) el.id = "abh-viewing-format-" + i;
      });
    });
  }

  function viewingRowIsFilled(row) {
    if (!row) return false;
    if (composeWatchedAt(row)) return true;
    var select = row.querySelector('select[name*="[format]"]');
    return !!(select && select.value);
  }

  function canAddViewing(form) {
    if (!form) return false;
    var last = lastViewingInLog(journalLogList(form));
    if (!last) {
      var rows = form.querySelectorAll(".abh-library-viewing");
      if (!rows.length) return true;
      last = rows[rows.length - 1];
    }
    return viewingRowIsFilled(last);
  }

  function syncAddViewingButton(form) {
    if (!form) return;
    var btn = form.querySelector(".abh-library-viewing-add");
    if (!btn) return;
    var allow = canAddViewing(form);
    btn.disabled = !allow;
    btn.setAttribute("aria-disabled", allow ? "false" : "true");
  }

  function addViewingRow(form, viewing, where) {
    if (!form || !viewingTemplate) return null;
    var list = journalLogList(form);
    if (!list) return null;
    var wrap = document.createElement("div");
    wrap.appendChild(viewingTemplate.content.cloneNode(true));
    var row = wrap.querySelector(".abh-library-viewing");
    if (!row) return null;
    if (where === "append") {
      list.appendChild(row);
    } else if (where && where.nodeType) {
      list.insertBefore(row, where.nextSibling);
    } else {
      var last = lastViewingInLog(list);
      if (last) list.insertBefore(row, last.nextSibling);
      else list.insertBefore(row, list.firstChild);
    }
    reindexViewings(form);
    if (viewing) {
      var storedAt = viewing.watched_at || "";
      if (!storedAt && (viewing.format || viewing.id)) {
        row.setAttribute("data-opt-in-date", "1");
      }
      setViewingDate(row, storedAt);
      row.setAttribute("data-watched-at", storedAt);
      var select = row.querySelector(".abh-library-viewing-format-input");
      if (select) {
        var fmt = viewing.format || "";
        var hasOpt = false;
        Array.prototype.forEach.call(select.options, function (opt) {
          if (opt.value && opt.value === fmt) hasOpt = true;
        });
        select.value = (fmt && !hasOpt) ? "Other" : fmt;
      }
    } else {
      syncViewingDateControls(row);
    }
    syncAddViewingButton(form);
    if (where !== "append") {
      var scroller = form.querySelector(".abh-library-journal-scroll");
      if (row && scroller) {
        var todayBtn = row.querySelector(".abh-library-viewing-today");
        var target = todayBtn || row;
        if (typeof target.scrollIntoView === "function") {
          target.scrollIntoView({ block: "center", inline: "nearest" });
        }
      }
    }
    return row;
  }

  function setViewings(form, viewings) {
    if (!form) return;
    setJournalLog(form, viewings, collectNotes(form));
  }

  function collectViewings(form) {
    var out = [];
    if (!form) return out;
    function take(row) {
      if (!row || !row.classList || !row.classList.contains("abh-library-viewing")) return;
      var data = collectOneViewing(row);
      if (!data.watched_at && !data.format) return;
      out.push(data);
    }
    walkJournalLog(form, take);
    if (out.length) return out;
    form.querySelectorAll(".abh-library-viewing").forEach(take);
    return out;
  }

  // The server only turns a URL into a link when it is a full address — an
  // http(s):// scheme or a leading "www." (see abh_notes_normalize_url). A bare
  // domain like "anywherebuthollywood.com" silently stays plain text, so flag it as it is
  // typed and show the required format rather than leaving the member guessing.
  var BARE_LINK = /^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,24}(?:[/?#:]\S*)?$/i;

  function noteHasBareLink(value) {
    var tokens = String(value || "").split(/\s+/);
    for (var i = 0; i < tokens.length; i++) {
      var token = tokens[i]
        .replace(/^[("'\[<]+/, "")
        .replace(/[.,;:!?)\]}"'>]+$/, "");
      if (token === "" || token.indexOf("@") !== -1) continue;
      if (/^[a-z][a-z0-9+.-]*:\/\//i.test(token) || /^www\./i.test(token)) continue;
      if (BARE_LINK.test(token)) return true;
    }
    return false;
  }

  function syncNoteHint(form) {
    if (!form) return;
    var invalid = false;
    var revealed = false;
    form.querySelectorAll(".abh-library-note-row").forEach(function (row) {
      var area = row.querySelector(".abh-library-note-input");
      var hint = row.querySelector(".abh-library-note-hint");
      var bad = !!(area && noteHasBareLink(area.value));
      row.classList.toggle("is-invalid", bad);
      if (area) {
        if (bad) area.setAttribute("aria-invalid", "true");
        else area.removeAttribute("aria-invalid");
      }
      if (hint) {
        var wasHidden = hint.hidden;
        hint.hidden = !bad;
        if (wasHidden && !hint.hidden) revealed = true;
      }
      if (bad) invalid = true;
    });
    var globalHint = form.querySelector(".abh-library-notes > .abh-library-note-hint");
    if (globalHint) {
      var wasHidden = globalHint.hidden;
      globalHint.hidden = !invalid;
      if (wasHidden && !globalHint.hidden) revealed = true;
    }
    // When the hint first appears it can land below the note field, past the
    // sheet's keyboard-shrunk viewport; bring it back into view so it is not
    // hidden under the keyboard.
    if (revealed) revealJournalFocusSoon();
  }

  function noteRowIsFilled(row) {
    if (!row) return false;
    var area = row.querySelector(".abh-library-note-input");
    return !!(area && (area.value || "").trim() !== "");
  }

  // A note is only worth adding once the row above it holds something, so the
  // Add Note button stays inert until the last note is filled in. This mirrors
  // the watchlog's Add Watch button, which waits on its own last row.
  function canAddNote(form) {
    if (!form) return false;
    var last = null;
    walkJournalLog(form, function (row) {
      if (row.classList && row.classList.contains("abh-library-note-row")) last = row;
    });
    if (!last) {
      var rows = form.querySelectorAll(".abh-library-note-row");
      if (!rows.length) return true;
      last = rows[rows.length - 1];
    }
    return noteRowIsFilled(last);
  }

  function syncAddNoteButton(form) {
    if (!form) return;
    // Runs wherever note rows change (input, add, remove, populate), which is
    // every place the note text can change, so the format hint and each row's
    // own opt-in stay current.
    syncNoteHint(form);
    syncNotePostBoxes(form);
    var btn = form.querySelector(".abh-library-note-add");
    if (!btn) return;
    var allow = canAddNote(form);
    btn.disabled = !allow;
    btn.setAttribute("aria-disabled", allow ? "false" : "true");
  }

  // Nothing to publish from a row with no note, so its opt-in stays inert. A
  // tick clears along with the text, which keeps a disabled box from reading
  // like a comment that is already on its way out.
  function notePostBox(row) {
    if (!row || !row.querySelector) return null;
    var box = row.querySelector(".abh-library-note-post-box");
    if (box) return box;
    var card = row.closest ? row.closest(".journal-viewing.is-inplace") : null;
    return card ? card.querySelector(".abh-library-note-post-box") : null;
  }
  function syncNotePostBox(row) {
    if (!row) return;
    var box = notePostBox(row);
    if (!box) return;
    var filled = noteRowIsFilled(row);
    box.disabled = !filled;
    if (!filled) box.checked = false;
  }

  function syncNotePostBoxes(form) {
    if (!form) return;
    form.querySelectorAll(".abh-library-note-row").forEach(syncNotePostBox);
  }

  function addNoteRow(form, value, after) {
    if (!form || !noteTemplate) return null;
    var list = journalLogList(form);
    if (!list) return null;
    var wrap = document.createElement("div");
    wrap.appendChild(noteTemplate.content.cloneNode(true));
    var row = wrap.querySelector(".abh-library-note-row");
    if (!row) return null;
    if (after === "prepend") list.insertBefore(row, list.firstChild);
    else if (after && after.parentNode === list) list.insertBefore(row, after.nextSibling);
    else list.appendChild(row);
    var area = row.querySelector(".abh-library-note-input");
    if (area) area.value = value || "";
    syncAddNoteButton(form);
    return row;
  }

  function pinNoteToWatch(row) {
    if (row) row.setAttribute("data-pinned-to-watch", "1");
    return row;
  }

  function unpinNoteFromWatch(row) {
    if (row) row.removeAttribute("data-pinned-to-watch");
    return row;
  }

  function pinnedNoteAfterViewing(viewing) {
    if (!viewing) return null;
    var el = viewing.nextElementSibling;
    while (el && el.classList.contains("abh-library-inplace-slot")) el = el.nextElementSibling;
    if (el && el.classList.contains("abh-library-note-row") && el.getAttribute("data-pinned-to-watch") === "1") return el;
    return null;
  }

  function setJournalLog(form, viewings, notes) {
    if (!form) return;
    var list = journalLogList(form);
    if (!list) return;
    list.innerHTML = "";
    var parsed = parseJournalNotes(notes);
    var items = Array.isArray(viewings) ? viewings.slice() : [];
    // Schedules keep their rows even when Saw it is off.
    parsed.forEach(function (part) {
      if (part.key === "^") addNoteRow(form, part.text);
    });
    var seen = {};
    items.forEach(function (v) {
      addViewingRow(form, v, "append");
      var base = watchBase(v);
      var occ = seen[base] || 0;
      seen[base] = occ + 1;
      var key = occ ? base + "|" + occ : base;
      parsed.forEach(function (part) {
        if (part.key === key) pinNoteToWatch(addNoteRow(form, part.text));
      });
    });
    parsed.forEach(function (part) {
      if (part.key === "") addNoteRow(form, part.text);
    });
    syncAddNoteButton(form);
    syncAddViewingButton(form);
  }

  // Rows are blank-line separated on save, which is also how notes become
  // paragraphs on the entry page, so the round trip keeps each row intact.
  function setNotes(form, notes) {
    if (!form) return;
    setJournalLog(form, collectViewings(form), notes);
  }

  // One note row's live state: the DOM row, the text that gets saved, and the
  // "post as public comment" opt-in. Blank rows are dropped, so the rows sent to
  // the server line up with the rows it splits back out of the notes text.
  function collectNoteRows(form) {
    var out = [];
    var seen = [];
    if (!form) return out;
    function take(row) {
      if (!row || !row.classList || !row.classList.contains("abh-library-note-row")) return;
      if (seen.indexOf(row) !== -1) return;
      seen.push(row);
      var area = row.querySelector(".abh-library-note-input");
      var value = area ? (area.value || "").trim().replace(/\n{2,}/g, "\n") : "";
      if (!value) return;
      var box = notePostBox(row);
      var flagged = row.getAttribute("data-comment-checked") === "1";
      out.push({ row: row, text: value, comment: !!(box && box.checked) || flagged });
    }
    walkJournalLog(form, take);
    form.querySelectorAll(".abh-library-note-row").forEach(take);
    document.querySelectorAll(".movie-page-hero-journal .journal-viewing.is-inplace .abh-library-note-row").forEach(take);
    return out;
  }

  function logChildHasViewingAfter(list, fromIndex) {
    var children = list ? list.children : [];
    for (var i = fromIndex + 1; i < children.length; i++) {
      var row = resolveLogChild(children[i]);
      if (row && row.classList && row.classList.contains("abh-library-viewing")) return true;
    }
    return false;
  }

  function collectNotes(form) {
    var parts = [];
    var list = journalLogList(form);
    if (!list) return "";
    var seen = {};
    var lastKey = "";
    var sawViewing = false;
    Array.prototype.forEach.call(list.children, function (el, index) {
      el = resolveLogChild(el);
      if (!el || !el.classList) return;
      if (el.classList.contains("abh-library-viewing")) {
        var data = collectOneViewing(el);
        var base = watchBase(data);
        var occ = seen[base] || 0;
        seen[base] = occ + 1;
        lastKey = occ ? base + "|" + occ : base;
        sawViewing = true;
        return;
      }
      if (!el.classList.contains("abh-library-note-row")) return;
      var area = el.querySelector(".abh-library-note-input");
      var value = area ? (area.value || "").trim().replace(/\n{2,}/g, "\n") : "";
      if (!value) return;
      var key = "";
      var pinned = el.getAttribute("data-pinned-to-watch") === "1";
      if (pinned && sawViewing) key = lastKey;
      else if (sawViewing && logChildHasViewingAfter(list, index)) key = lastKey;
      else if (!sawViewing && logChildHasViewingAfter(list, index)) key = "^";
      parts.push(key ? ("@abh-watch " + key + " " + value) : value);
    });
    return parts.join("\n\n");
  }

  // "1"/"0" per row, in the same order as collectNotes(), so the server reads
  // these against the rows it splits out of the notes text.
  function collectNoteComments(form) {
    return JSON.stringify(
      collectNoteRows(form).map(function (entry) {
        return entry.comment ? "1" : "0";
      })
    );
  }

  function collectNoteCommentIds(form) {
    return JSON.stringify(
      collectNoteRows(form).map(function (entry) {
        var row = entry && entry.row;
        if (!row || row.getAttribute("data-comment-dirty") !== "1") return 0;
        return parseInt(row.getAttribute("data-comment-id"), 10) || 0;
      })
    );
  }

  // Report on the notes that went out as comments, keeping the journal open
  // until the member has seen the link. A single published comment links straight
  // to itself; several link to the movie's thread, where they all landed.
  function applyMovieJournalView(html) {
    var wrap = movieJournalRoot();
    if (!wrap || !html) return false;
    var current = wrap.querySelector(".movie-page-hero-journal-view");
    if (!current) return false;
    var box = document.createElement("div");
    box.innerHTML = html;
    var next = box.querySelector(".movie-page-hero-journal-view");
    if (!next) return false;
    current.parentNode.replaceChild(next, current);
    syncJournalNoteClamp(wrap);
    return true;
  }
  function journalNoteMoreLabel(btn, open) {
    if (!btn) return;
    btn.textContent = open ? (btn.getAttribute("data-less") || "less") : (btn.getAttribute("data-more") || "more");
    btn.setAttribute("aria-expanded", open ? "true" : "false");
  }
  function journalNoteHasPlainText(note) {
    if (!note) return false;
    var clone = note.cloneNode(true);
    Array.prototype.forEach.call(clone.querySelectorAll(".abh-note-embed"), function (el) {
      if (el.parentNode) el.parentNode.removeChild(el);
    });
    return (clone.textContent || "").replace(/\s+/g, " ").trim().length > 72;
  }
  function syncJournalNoteClamp(root) {
    var wrap = root && root.querySelectorAll ? root : movieJournalRoot();
    if (!wrap) return;
    wrap.querySelectorAll(".journal-viewing--note").forEach(function (card) {
      var note = card.querySelector(".journal-viewing-note");
      var btn = card.querySelector(".journal-viewing-note-more");
      if (!note || !btn) return;
      if (card.classList.contains("is-inplace")) {
        card.classList.remove("is-clamped");
        return;
      }
      if (card.classList.contains("is-note-open")) {
        card.classList.add("is-clamped");
        journalNoteMoreLabel(btn, true);
        return;
      }
      if (note.querySelector(".abh-note-embed") && !journalNoteHasPlainText(note)) {
        card.classList.remove("is-clamped");
        journalNoteMoreLabel(btn, false);
        return;
      }
      card.classList.add("is-clamped");
      if (note.scrollHeight <= note.clientHeight + 2) card.classList.remove("is-clamped");
      journalNoteMoreLabel(btn, false);
    });
  }
  function scheduleJournalNoteClamp() {
    if (typeof window.requestAnimationFrame === "function") {
      window.requestAnimationFrame(function () { syncJournalNoteClamp(); });
    } else {
      window.setTimeout(function () { syncJournalNoteClamp(); }, 0);
    }
  }
  function showNoteComments(form, payload, rows) {
    var box = form ? form.querySelector(".abh-journal-notice") : null;
    if (!box) return;
    if (!rows.length) {
      box.hidden = true;
      box.textContent = "";
      return;
    }
    box.textContent = "";
    box.appendChild(document.createTextNode(payload.comment_notice || "Saved."));
    var linked = rows.filter(function (row) {
      return row && row.url;
    });
    var href = "";
    var label = "";
    if (linked.length === 1) {
      href = linked[0].url;
      label = "View comment";
    } else if (linked.length > 1 && payload.comments_anchor) {
      href = payload.comments_anchor;
      label = "View comments";
    }
    if (href && label) {
      var link = document.createElement("a");
      link.href = href;
      link.textContent = label;
      box.appendChild(document.createTextNode(" "));
      box.appendChild(link);
    }
    box.hidden = false;
  }

  // Movie page keeps the journal open after a public-comment save, so paint the
  // new comment(s) into #comments without waiting for a full refresh.
  function paintPostedComments(rows) {
    if (!document.body.classList.contains("single-movie") || !rows || !rows.length) return;
    var bits = [];
    rows.forEach(function (row) {
      if (!row || !row.html) return;
      if (row.status === "updated" && row.comment_id) {
        var existing = document.getElementById("comment-" + row.comment_id);
        if (existing) {
          existing.outerHTML = row.html;
          return;
        }
      }
      if (row.status !== "posted" && row.status !== "already" && row.status !== "updated") return;
      if (row.comment_id && document.getElementById("comment-" + row.comment_id)) return;
      bits.push(row.html);
    });
    if (!bits.length) return;
    var area = document.querySelector("#comments.comments-area");
    if (!area) return;
    var list = area.querySelector("ol.comment-list");
    if (!list) {
      var discuss = area.querySelector(".abh-catalog-discuss");
      if (discuss && discuss.parentNode) discuss.parentNode.removeChild(discuss);
      if (!area.querySelector(".comments-title")) {
        var title = document.createElement("h2");
        title.className = "comments-title";
        title.textContent = "Discussion";
        var composerSeed = area.querySelector(".abh-comment-composer-row");
        if (composerSeed) area.insertBefore(title, composerSeed);
        else area.insertBefore(title, area.firstChild);
      }
      list = document.createElement("ol");
      list.className = "comment-list";
      var composer = area.querySelector(".abh-comment-composer-row");
      if (composer) area.insertBefore(list, composer);
      else area.appendChild(list);
    }
    list.insertAdjacentHTML("beforeend", bits.join(""));
  }

  // A note that is now a comment has done its job, so its opt-in clears. A note
  // that failed keeps its tick, so saving again is all it takes to retry.
  function clearPostedNoteRows(form, rows) {
    if (!form || !rows.length) return;
    var done = {};
    rows.forEach(function (row) {
      if (row && (row.status === "posted" || row.status === "pending" || row.status === "already" || row.status === "updated")) {
        done[row.index] = true;
      }
    });
    collectNoteRows(form).forEach(function (entry, index) {
      if (!done[index]) return;
      var box = notePostBox(entry.row);
      if (box) box.checked = false;
    });
  }

  function stampNoteCommentIds(form, rows) {
    if (!form || !rows.length) return;
    collectNoteRows(form).forEach(function (entry, index) {
      if (!entry || !entry.row) return;
      var id = 0;
      rows.forEach(function (row) {
        if (!row || !row.comment_id) return;
        if (Number(row.index) === index) id = row.comment_id;
      });
      if (id) entry.row.setAttribute("data-comment-id", String(id));
    });
  }

  var noteDrag = null;

  function noteRows(list) {
    return Array.prototype.slice.call(list.querySelectorAll(".abh-library-note-row"));
  }

  function logDropItems(list, dragged) {
    var form = list && list.closest ? list.closest("form.abh-library-journal") : null;
    var watched = !!(form && form.classList.contains("is-watched"));
    return Array.prototype.filter.call(list ? list.children : [], function (el) {
      if (el === dragged) return false;
      if (el.classList.contains("abh-library-note-row")) return true;
      return watched && el.classList.contains("abh-library-viewing");
    });
  }

  function moveNoteRow(row, up) {
    if (!row || !row.parentNode) return;
    var sibling = up ? row.previousElementSibling : row.nextElementSibling;
    var form = row.closest ? row.closest("form.abh-library-journal") : null;
    var watched = !!(form && form.classList.contains("is-watched"));
    while (sibling && !(sibling.classList.contains("abh-library-note-row") || (watched && sibling.classList.contains("abh-library-viewing")))) {
      sibling = up ? sibling.previousElementSibling : sibling.nextElementSibling;
    }
    if (!sibling) return;
    if (up) row.parentNode.insertBefore(row, sibling);
    else row.parentNode.insertBefore(row, sibling.nextSibling);
    applyNoteRowPin(row);
  }

  function noteHandleKeydown(e) {
    var handle = e.target && e.target.closest ? e.target.closest(".abh-library-note-handle") : null;
    if (!handle) return;
    if (e.key !== "ArrowUp" && e.key !== "ArrowDown") return;
    e.preventDefault();
    // The journal modal turns the arrow keys into focus moves; reordering wins.
    e.stopPropagation();
    moveNoteRow(handle.closest(".abh-library-note-row"), e.key === "ArrowUp");
    handle.focus();
  }

  function beginNoteDrag(e) {
    if (e.pointerType === "mouse" && e.button !== 0) return;
    var handle = e.target && e.target.closest ? e.target.closest(".abh-library-note-handle") : null;
    if (!handle) return;
    var row = handle.closest(".abh-library-note-row");
    if (!row || !row.parentNode) return;
    e.preventDefault();
    try { handle.focus({ preventScroll: true }); } catch (err) { handle.focus(); }
    noteDrag = { row: row, list: row.parentNode, handle: handle, id: e.pointerId };
    row.classList.add("is-dragging");
    if (typeof handle.setPointerCapture === "function") {
      try { handle.setPointerCapture(e.pointerId); } catch (err) {}
    }
  }

  function moveNoteDrag(e) {
    if (!noteDrag || e.pointerId !== noteDrag.id) return;
    e.preventDefault();
    var items = logDropItems(noteDrag.list, noteDrag.row);
    var before = null;
    for (var i = 0; i < items.length; i++) {
      var box = items[i].getBoundingClientRect();
      if (e.clientY < box.top + box.height / 2) { before = items[i]; break; }
    }
    if (before) noteDrag.list.insertBefore(noteDrag.row, before);
    else noteDrag.list.appendChild(noteDrag.row);
  }

  function logPrevViewing(row) {
    var prev = row ? row.previousElementSibling : null;
    while (prev && prev.classList && prev.classList.contains("abh-library-inplace-slot")) {
      prev = prev.previousElementSibling;
    }
    return (prev && prev.classList && prev.classList.contains("abh-library-viewing")) ? prev : null;
  }

  function applyNoteRowPin(row) {
    if (!row) return;
    if (logPrevViewing(row)) pinNoteToWatch(row);
    else unpinNoteFromWatch(row);
  }

  function endNoteDrag(e) {
    if (!noteDrag) return;
    if (e && e.pointerId !== undefined && e.pointerId !== noteDrag.id) return;
    var drag = noteDrag;
    noteDrag = null;
    if (drag.row) {
      drag.row.classList.remove("is-dragging");
      applyNoteRowPin(drag.row);
    }
    if (drag.handle && typeof drag.handle.releasePointerCapture === "function") {
      try { drag.handle.releasePointerCapture(drag.id); } catch (err) {}
    }
  }

  var viewNoteDrag = null;
  var viewNoteSaving = false;

  function viewLogIsWatch(el) {
    return !!(el && el.classList && el.classList.contains("journal-viewing") && !el.classList.contains("journal-viewing--note"));
  }

  function viewLogHasWatchAfter(list, fromIndex) {
    var children = list ? list.children : [];
    for (var i = fromIndex + 1; i < children.length; i++) {
      if (viewLogIsWatch(children[i])) return true;
    }
    return false;
  }

  function viewLogSignature(list) {
    return Array.prototype.map.call(list ? list.children : [], function (el) {
      if (!el.classList || !el.classList.contains("journal-viewing") || el.hidden) return "";
      if (el.classList.contains("journal-viewing--note")) {
        var pin = el.getAttribute("data-pinned-to-watch") === "1" ? "P:" : "n:";
        return pin + (el.getAttribute("data-note-text") || "");
      }
      return "v:" + (el.getAttribute("data-watch-key") || "");
    }).join("\n");
  }

  function viewNotePrevWatch(el) {
    var prev = el ? el.previousElementSibling : null;
    while (prev && (!prev.classList || !prev.classList.contains("journal-viewing") || prev.hidden)) {
      prev = prev.previousElementSibling;
    }
    return viewLogIsWatch(prev) ? prev : null;
  }

  function applyViewNotePin(row) {
    if (!row) return;
    if (viewNotePrevWatch(row)) row.setAttribute("data-pinned-to-watch", "1");
    else row.removeAttribute("data-pinned-to-watch");
  }

  function collectViewNotes(list) {
    var parts = [];
    var lastKey = "";
    var sawWatch = false;
    Array.prototype.forEach.call(list ? list.children : [], function (el, index) {
      if (!el.classList || !el.classList.contains("journal-viewing") || el.hidden) return;
      if (viewLogIsWatch(el)) {
        lastKey = canonicalWatchKey(el.getAttribute("data-watch-key") || "");
        sawWatch = true;
        return;
      }
      if (!el.classList.contains("journal-viewing--note")) return;
      var value = (el.getAttribute("data-note-text") || "").trim().replace(/\n{2,}/g, "\n");
      if (!value) return;
      var key = "";
      var pinned = el.getAttribute("data-pinned-to-watch") === "1";
      if (pinned && sawWatch) key = lastKey;
      else if (sawWatch && viewLogHasWatchAfter(list, index)) key = lastKey;
      else if (!sawWatch && viewLogHasWatchAfter(list, index)) key = "^";
      parts.push(key ? ("@abh-watch " + key + " " + value) : value);
    });
    return parts.join("\n\n");
  }

  function viewingFromWatchKey(key) {
    var parts = String(key || "").split("|");
    var date = parts[0] || "";
    var format = "";
    try { format = decodeURIComponent(parts[1] || ""); } catch (err) { format = parts[1] || ""; }
    return { watched_at: date, format: canonicalFormatLabel(format) };
  }

  function collectViewViewings(list) {
    var out = [];
    Array.prototype.forEach.call(list ? list.children : [], function (el) {
      if (!viewLogIsWatch(el)) return;
      var viewing = viewingFromWatchKey(el.getAttribute("data-watch-key") || "");
      if (!viewing.watched_at && !viewing.format) return;
      out.push(viewing);
    });
    return out;
  }

  function persistViewNoteOrder(list) {
    var form = journalSheetForm();
    if (!form || !list || viewNoteSaving) return;
    var notes = collectViewNotes(list);
    var viewings = collectViewViewings(list);
    viewNoteSaving = true;
    list.classList.add("is-saving");
    var body = new URLSearchParams();
    body.set("action", "abh_save_library");
    body.set("nonce", nonce);
    body.set("path", window.location.pathname);
    var entryId = form.getAttribute("data-entry-id") || "";
    if (entryId) body.set("entry_id", entryId);
    var tmdb = form.getAttribute("data-tmdb-id") || pageTmdb || "";
    if (tmdb) body.set("tmdb_id", tmdb);
    syncSawItFromWatchDates(form);
    body.set("watched", journalIsWatched(form) || journalHasSawItDate(form) ? "1" : "0");
    body.set("notes", notes);
    body.set("viewings", JSON.stringify(viewings));
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) {
      return res.json().then(function (data) {
        return { ok: res.ok, data: data };
      }).catch(function () {
        return { ok: false, data: null };
      });
    }).then(function (result) {
      viewNoteSaving = false;
      list.classList.remove("is-saving");
      var data = result.data;
      if (!result.ok || !data || !data.success) {
        window.location.reload();
        return;
      }
      var saved = data.data || {};
      if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(saved);
      var item = saved.item ? saved.item : null;
      if (item && item.entry_id) form.setAttribute("data-entry-id", String(item.entry_id));
      if (item) {
        setJournalWatched(form, !!item.watched);
        setJournalLog(form, item.viewings || viewings, item.notes || notes);
        syncWatchedFields(form);
      }
    }).catch(function () {
      viewNoteSaving = false;
      list.classList.remove("is-saving");
      window.location.reload();
    });
  }

  function viewNoteDropItems(list, dragged) {
    return Array.prototype.filter.call(list ? list.children : [], function (el) {
      return el !== dragged && el.classList && el.classList.contains("journal-viewing");
    });
  }

  function moveViewNoteRow(row, up) {
    if (!row || !row.parentNode) return false;
    var sibling = up ? row.previousElementSibling : row.nextElementSibling;
    while (sibling && !(sibling.classList && sibling.classList.contains("journal-viewing"))) {
      sibling = up ? sibling.previousElementSibling : sibling.nextElementSibling;
    }
    if (!sibling) return false;
    if (up) row.parentNode.insertBefore(row, sibling);
    else row.parentNode.insertBefore(row, sibling.nextSibling);
    return true;
  }

  function beginViewNoteDrag(e) {
    if (viewNoteSaving || viewNoteDrag || inplaceState) return;
    if (e.pointerType === "mouse" && e.button !== 0) return;
    var handle = e.target && e.target.closest ? e.target.closest(".movie-page-hero-journal-view .journal-viewing--note.is-sortable .abh-library-note-handle") : null;
    if (!handle) return;
    var row = handle.closest(".journal-viewing--note");
    if (!row || !row.parentNode) return;
    if (row.classList.contains("is-inplace")) return;
    try { row.focus({ preventScroll: true }); } catch (err) { try { row.focus(); } catch (err2) {} }
    viewNoteDrag = {
      row: row,
      list: row.parentNode,
      id: e.pointerId,
      startY: e.clientY,
      started: false,
      sig: viewLogSignature(row.parentNode)
    };
  }

  function moveViewNoteDrag(e) {
    if (!viewNoteDrag || e.pointerId !== viewNoteDrag.id) return;
    if (!viewNoteDrag.started) {
      if (Math.abs(e.clientY - viewNoteDrag.startY) < 6) return;
      viewNoteDrag.started = true;
      viewNoteDrag.row.classList.add("is-dragging");
      e.preventDefault();
      if (typeof viewNoteDrag.row.setPointerCapture === "function") {
        try { viewNoteDrag.row.setPointerCapture(viewNoteDrag.id); } catch (err) {}
      }
    }
    e.preventDefault();
    var items = viewNoteDropItems(viewNoteDrag.list, viewNoteDrag.row);
    var before = null;
    for (var i = 0; i < items.length; i++) {
      var box = items[i].getBoundingClientRect();
      if (e.clientY < box.top + box.height / 2) { before = items[i]; break; }
    }
    if (before) viewNoteDrag.list.insertBefore(viewNoteDrag.row, before);
    else viewNoteDrag.list.appendChild(viewNoteDrag.row);
  }

  function endViewNoteDrag(e) {
    if (!viewNoteDrag) return;
    if (e && e.pointerId !== undefined && e.pointerId !== viewNoteDrag.id) return;
    var drag = viewNoteDrag;
    viewNoteDrag = null;
    if (drag.row) {
      drag.row.classList.remove("is-dragging");
      if (typeof drag.row.releasePointerCapture === "function") {
        try { drag.row.releasePointerCapture(drag.id); } catch (err) {}
      }
    }
    if (!drag.started) return;
    var swallow = function (ev) {
      ev.preventDefault();
      ev.stopPropagation();
      document.removeEventListener("click", swallow, true);
    };
    document.addEventListener("click", swallow, true);
    applyViewNotePin(drag.row);
    if (viewLogSignature(drag.list) === drag.sig) return;
    persistViewNoteOrder(drag.list);
  }

  function viewNoteKeydown(e) {
    if (viewNoteSaving) return;
    var handle = e.target && e.target.closest ? e.target.closest(".movie-page-hero-journal-view .journal-viewing--note.is-sortable .abh-library-note-handle") : null;
    var row = handle
      ? handle.closest(".journal-viewing--note")
      : (e.target && e.target.closest ? e.target.closest(".movie-page-hero-journal-view .journal-viewing--note.is-sortable") : null);
    if (!row || (e.target !== row && !handle)) return;
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      openJournalInplace("note", { card: row, noteText: row.getAttribute("data-note-text") || "" });
      return;
    }
    if (e.key !== "ArrowUp" && e.key !== "ArrowDown") return;
    e.preventDefault();
    var list = row.parentNode;
    var sig = viewLogSignature(list);
    if (!moveViewNoteRow(row, e.key === "ArrowUp")) return;
    applyViewNotePin(row);
    row.focus();
    if (viewLogSignature(list) !== sig) persistViewNoteOrder(list);
  }

  function journalWatchedBox(form) {
    return form ? form.querySelector('input[name="watched"][value="1"]') : null;
  }

  function journalIsWatched(form) {
    var box = journalWatchedBox(form);
    return !!(box && box.checked);
  }

  function setJournalWatched(form, on) {
    if (!form) return;
    var yes = journalWatchedBox(form);
    var no = form.querySelector('input[name="watched"][value="0"]');
    if (yes) yes.checked = !!on;
    if (no) no.checked = !on;
  }

  function syncWatchedFields(form) {
    if (!form) return;
    var extra = form.querySelector(".abh-library-watched-fields");
    var on = journalIsWatched(form);
    if (extra) extra.hidden = false;
    form.classList.toggle("is-watched", on);
    syncAddViewingButton(form);
  }

  function journalSheetForm() {
    return inlineJournal || (journalModal && journalModal.querySelector("form.abh-library-journal"));
  }
  function paintJournalFilmTitle(item) {
    var el = journalModal && journalModal.querySelector(".abh-journal-film-title");
    if (!el) return;
    var title = item && item.title ? String(item.title).replace(/\s+/g, " ").trim() : "";
    var year = item && item.year ? String(item.year).replace(/[()\s]/g, "") : "";
    var label = title;
    if (title && year) label = title + " (" + year + ")";
    else if (!title && year) label = year;
    el.textContent = label;
    el.hidden = !label;
  }
  function fillJournal(item, context) {
    var form = journalSheetForm();
    if (!form) return;
    paintJournalFilmTitle(item);
    form.setAttribute("data-context", context || "add");
    form.setAttribute("data-entry-id", item && item.entry_id ? String(item.entry_id) : "");
    form.setAttribute("data-tmdb-id", item && item.tmdb ? String(item.tmdb) : (form.getAttribute("data-tmdb-id") || ""));
    var wipe = form.querySelector(".abh-library-journal-clear");
    if (wipe) {
      var wipeId = item && item.entry_id ? String(item.entry_id) : "";
      wipe.setAttribute("data-entry-id", wipeId);
      wipe.hidden = wipeId === "" || wipeId === "0";
    }
    var err = form.querySelector(".abh-journal-error");
    if (err) {
      err.hidden = true;
      err.textContent = "";
    }
    var notice = form.querySelector(".abh-journal-notice");
    if (notice) {
      notice.hidden = true;
      notice.textContent = "";
    }
    setJournalWatched(form, !!(item && item.watched));
    var viewings = item && item.viewings ? item.viewings : [];
    setJournalLog(form, viewings, item && item.notes ? item.notes : "");
    setJournalSawItManual(form, !!(item && (item.loved || (item.watched && !journalHasSawItDate(form)))));
    syncWatchedFields(form);
  }

  function setMovieJournalShelf(journal, label, kind) {
    var place = moviePlaceRoot();
    var host = place || journal;
    if (!host) return;
    var box = (place && place.querySelector(".movie-page-hero-journal-shelf"))
      || (journal && journal.querySelector(".movie-page-hero-journal-shelf"));
    if (!box) return;
    var a = box.querySelector(".movie-page-hero-journal-shelf-link");
    if (!label) {
      box.hidden = true;
      if (a) {
        a.textContent = "";
        a.removeAttribute("href");
      }
      return;
    }
    var href = kind === "watched"
      ? (host.getAttribute("data-watched-url") || (journal && journal.getAttribute("data-watched-url")) || "")
      : (host.getAttribute("data-someday-url") || (journal && journal.getAttribute("data-someday-url")) || "");
    box.hidden = false;
    if (a) {
      a.textContent = label;
      if (href) a.setAttribute("href", href);
    }
  }
  function movieJournalRoot() {
    return document.querySelector(".movie-page-hero-journal");
  }
  function moviePlaceRoot() {
    return document.querySelector(".movie-page-hero-journal-place");
  }
  function movieIconRoot() {
    return moviePlaceRoot() || movieJournalRoot();
  }
  function moviePlaceQueued(root) {
    var place = root || moviePlaceRoot();
    return !!(place && place.querySelector(".abh-mystuff-queue.abh-icon-btn-active"));
  }
  function syncMovieJournalShelf(journal) {
    journal = journal || movieJournalRoot();
    if (!journal) return;
    var place = movieIconRoot() || journal;
    var queued = !!place.querySelector(".abh-mystuff-queue.abh-icon-btn-active");
    var somedayBtn = place.querySelector(".movie-page-hero-journal-someday, .abh-taste-someday");
    var someday = !!(somedayBtn && somedayBtn.classList.contains("abh-icon-btn-active"));
    var loved = !!place.querySelector(".abh-heart-watched.abh-icon-btn-active");
    var watched = loved || !!place.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active");
    if (watched && queued && loved) setMovieJournalShelf(journal, "Saw it, loved it, wanna see it again", "watched");
    else if (watched && queued) setMovieJournalShelf(journal, "Saw it, wanna see it again", "watched");
    else if (queued) setMovieJournalShelf(journal, "In Next Up", "someday");
    else if (someday) setMovieJournalShelf(journal, "In my Someday Stack", "someday");
    else if (loved) setMovieJournalShelf(journal, "Saw it, loved it", "watched");
    else if (watched) setMovieJournalShelf(journal, "Saw it", "watched");
    else setMovieJournalShelf(journal, "", "");
  }
  function syncPlaceSomedayButton(place, onSomeday) {
    place = moviePlaceRoot() || place;
    if (!place) return;
    var btn = place.querySelector(".movie-page-hero-journal-someday, .abh-taste-someday");
    if (!btn) return;
    var form = journalSheetForm();
    var tmdb = (form && form.getAttribute("data-tmdb-id")) || pageTmdb || btn.getAttribute("data-tmdb") || "";
    var eid = (form && form.getAttribute("data-entry-id")) || btn.getAttribute("data-entry-id") || "0";
    if (window.abhSetIconActive) window.abhSetIconActive(btn, !!onSomeday);
    else {
      btn.classList.toggle("abh-icon-btn-active", !!onSomeday);
      btn.setAttribute("aria-pressed", onSomeday ? "true" : "false");
      btn.disabled = false;
      btn.removeAttribute("aria-disabled");
    }
    var tip = btn.querySelector(".abh-icon-tip");
    if (onSomeday) {
      btn.classList.add("movie-page-hero-journal-someday");
      btn.classList.remove("abh-taste-someday");
      btn.setAttribute("data-entry-id", eid);
      btn.setAttribute("data-someday", "1");
      btn.setAttribute("data-confirm-delete", "1");
      btn.setAttribute("aria-label", "Remove from library");
      if (tip) tip.textContent = "Remove from library";
    } else {
      btn.classList.add("abh-taste-someday");
      btn.classList.remove("movie-page-hero-journal-someday");
      if (tmdb) btn.setAttribute("data-tmdb", tmdb);
      btn.removeAttribute("data-someday");
      btn.removeAttribute("data-confirm-delete");
      btn.setAttribute("aria-label", "Someday");
      if (tip) tip.textContent = "Someday";
      if (eid && eid !== "0") btn.setAttribute("data-entry-id", eid);
      else btn.removeAttribute("data-entry-id");
    }
    // Drop the temporary text Remove link if a prior build added one.
    var link = place.querySelector(".movie-page-hero-journal-remove");
    if (link && link.parentNode) link.parentNode.removeChild(link);
  }
  // Keep movie-page place icons + "In Next Up" in sync after Put back / unqueue
  // from the Next Up modal (and any other abhApplyLibrarySave path).
  window.abhSyncMoviePlaceFromItem = function (item, opts) {
    opts = opts || {};
    var place = moviePlaceRoot();
    if (!place) return;
    var placeTmdb = String(place.getAttribute("data-tmdb") || "").replace(/\D/g, "");
    var itemTmdb = item && item.tmdb != null ? String(item.tmdb).replace(/\D/g, "") : String(opts.tmdb || "").replace(/\D/g, "");
    if (placeTmdb && itemTmdb && placeTmdb !== itemTmdb) return;
    var deleted = !!(opts.deleted || (item && item.deleted));
    var queued = !deleted && !!(item && item.queued);
    var onSomeday = !deleted && !!(item && item.on_someday);
    var watched = !deleted && !!(item && item.watched);
    var loved = !deleted && !!(item && item.loved);
    var eid = item && item.entry_id ? String(item.entry_id) : "";
    var queueBtn = place.querySelector(".abh-mystuff-queue");
    if (queueBtn) {
      if (window.abhSetIconActive) window.abhSetIconActive(queueBtn, queued);
      else {
        queueBtn.classList.toggle("abh-icon-btn-active", queued);
        queueBtn.setAttribute("aria-pressed", queued ? "true" : "false");
      }
      // Busy lock is only for in-flight clicks; never leave this stuck off.
      if (window.abhClearIconBusy) window.abhClearIconBusy(queueBtn);
      else {
        queueBtn.disabled = false;
        queueBtn.removeAttribute("aria-disabled");
      }
      queueBtn.setAttribute("data-queued", queued ? "0" : "1");
      if (eid && eid !== "0") queueBtn.setAttribute("data-entry-id", eid);
      if (itemTmdb) queueBtn.setAttribute("data-tmdb", itemTmdb);
      var putBack = queued && item && item.put_back ? String(item.put_back) : "";
      if (putBack) {
        queueBtn.setAttribute("data-put-back", putBack);
        place.setAttribute("data-put-back", putBack);
      } else {
        queueBtn.removeAttribute("data-put-back");
        place.removeAttribute("data-put-back");
      }
    }
    syncPlaceSomedayButton(place, onSomeday);
    var sawBtn = place.querySelector(".movie-page-hero-journal-open");
    if (sawBtn && window.abhSetIconActive) {
      // Loved implies saw; keep saw gold when loved too.
      window.abhSetIconActive(sawBtn, !!(watched || loved));
    }
    var heartBtn = place.querySelector(".abh-heart-watched");
    if (heartBtn) {
      if (window.abhSetIconActive) window.abhSetIconActive(heartBtn, loved);
      if (eid && eid !== "0") heartBtn.setAttribute("data-entry-id", eid);
    }
    var journal = movieJournalRoot();
    if (journal) syncMovieJournalShelf(journal);
    if (window.abhLockSomedayWhenWatched) window.abhLockSomedayWhenWatched(place);
  };
  function journalViewHasLog(wrap) {
    if (!wrap) return false;
    var view = wrap.querySelector(".movie-page-hero-journal-view");
    if (!view) return false;
    return !!(view.querySelector(".journal-viewing, .journal-viewing-note, .movie-notes-text p"));
  }
  function movieJournalHasWatchLog() {
    var wrap = movieJournalRoot();
    if (wrap && wrap.querySelector(".journal-viewing:not(.journal-viewing--note)")) return true;
    var form = journalSheetForm();
    if (!form || typeof collectViewings !== "function") return false;
    return collectViewings(form).some(function (row) {
      return !!(String((row && row.watched_at) || "").trim() || String((row && row.format) || "").trim());
    });
  }
  function movieJournalHasInfo() {
    if (movieJournalHasWatchLog()) return true;
    var wrap = movieJournalRoot();
    if (wrap && wrap.querySelector(".journal-viewing--note, .movie-notes-text p")) return true;
    var form = journalSheetForm();
    if (!form || typeof collectNotes !== "function") return false;
    return !!(collectNotes(form) || "").trim();
  }
  function setMovieJournalEditing(on, kind) {
    var wrap = document.querySelector(".movie-page-hero-journal");
    if (!wrap) return;
    if (on && inplaceState) parkInplaceRow();
    wrap.classList.toggle("is-inplace", false);
    wrap.classList.toggle("is-editing", !!on);
    wrap.classList.toggle("is-editing-watch", !!on && kind === "watch");
    wrap.classList.toggle("is-editing-note", !!on && kind === "note");
    wrap.classList.toggle("is-editing-one", false);
    wrap.querySelectorAll(".is-editing-this").forEach(function (el) {
      el.classList.remove("is-editing-this");
    });
    var editor = wrap.querySelector(".movie-page-hero-journal-editor");
    var cancelBtn = wrap.querySelector(".movie-page-hero-journal-cancel");
    if (editor) editor.hidden = !on;
    if (cancelBtn) cancelBtn.hidden = !on;
  }
  var inplaceState = null;
  var inplaceSeq = 0;
  function hoistMovieJournalForm() {
    var wrap = movieJournalRoot();
    var form = inlineJournal;
    if (!wrap || !form) return;
    var view = wrap.querySelector(".movie-page-hero-journal-view");
    var editor = wrap.querySelector(".movie-page-hero-journal-editor");
    if (!view || !editor || !editor.contains(form)) return;
    wrap.insertBefore(form, editor);
    form.insertBefore(view, form.firstChild);
  }
  function syncJournalStartButtons() {
    var wrap = movieJournalRoot();
    if (!wrap) return;
    var addWatch = wrap.querySelector(".movie-page-hero-journal-add-watch");
    var addNote = wrap.querySelector(".movie-page-hero-journal-add-note");
    var watchOpen = wrap.classList.contains("is-inplace-watch");
    var noteOpen = wrap.classList.contains("is-inplace-note");
    if (addWatch) {
      addWatch.classList.toggle("is-open", !!watchOpen);
      addWatch.setAttribute("aria-expanded", watchOpen ? "true" : "false");
    }
    if (addNote) {
      addNote.classList.toggle("is-open", !!noteOpen);
      addNote.setAttribute("aria-expanded", noteOpen ? "true" : "false");
    }
  }
  function toggleMovieJournalAdd(kind) {
    if (inplaceState && inplaceState.kind === kind) {
      cancelJournalInplace();
      return;
    }
    if (inplaceState) cancelJournalInplace();
    openJournalInplace(kind, { add: true });
  }
  function setMovieJournalInplace(on, kind) {
    var wrap = movieJournalRoot();
    if (!wrap) return;
    if (!on) {
      wrap.classList.remove("is-nextup-arrive");
      wrap.classList.remove("is-inplace-with-note");
      wrap.classList.remove("is-inplace-watch");
      wrap.classList.remove("is-inplace-note");
      wrap.querySelectorAll(".movie-page-hero-journal-view .journal-viewing").forEach(function (card) {
        dropInplaceChrome(card);
        revealCardDisplay(card);
      });
      revealHiddenInplaceNotes(wrap);
    }
    wrap.classList.toggle("is-inplace", !!on);
    wrap.classList.toggle("is-inplace-watch", !!on && kind === "watch");
    wrap.classList.toggle("is-inplace-note", !!on && kind === "note");
    wrap.classList.toggle("is-editing", false);
    wrap.classList.toggle("is-editing-watch", false);
    wrap.classList.toggle("is-editing-note", false);
    wrap.classList.toggle("is-editing-one", false);
    wrap.querySelectorAll(".is-editing-this").forEach(function (el) {
      el.classList.remove("is-editing-this");
    });
    var editor = wrap.querySelector(".movie-page-hero-journal-editor");
    var cancelBtn = wrap.querySelector(".movie-page-hero-journal-cancel");
    var start = wrap.querySelector(".movie-page-hero-journal-start");
    if (editor) editor.hidden = true;
    if (cancelBtn) cancelBtn.hidden = true;
    if (start) start.hidden = false;
    syncJournalStartButtons();
  }
  function snapshotJournalForm(form) {
    var list = journalLogList(form);
    return {
      html: list ? list.innerHTML : "",
      watched: journalIsWatched(form),
      sawItManual: journalSawItIsManual(form)
    };
  }
  function journalViewList(wrap) {
    wrap = wrap || movieJournalRoot();
    if (!wrap) return null;
    var view = wrap.querySelector(".movie-page-hero-journal-view");
    if (!view) return null;
    var list = view.querySelector(".journal-viewings-list");
    if (list) return list;
    var box = document.createElement("div");
    box.className = "journal-viewings";
    list = document.createElement("ul");
    list.className = "journal-viewings-list";
    box.appendChild(list);
    var meta = view.querySelector(".movie-page-hero-journal-meta");
    var start = view.querySelector(".movie-page-hero-journal-start");
    if (meta) meta.appendChild(box);
    else if (start) view.insertBefore(box, start);
    else view.appendChild(box);
    return list;
  }
  function makeDraftViewCard(kind) {
    var list = journalViewList();
    if (!list) return null;
    var li = document.createElement("li");
    li.className = kind === "note" ? "journal-viewing journal-viewing--note" : "journal-viewing journal-viewing--edit";
    li.setAttribute("data-inplace-draft", "1");
    if (kind === "watch") {
      var lastWatch = null;
      Array.prototype.forEach.call(list.children, function (el) {
        if (el.classList && el.classList.contains("journal-viewing") && !el.classList.contains("journal-viewing--note")) lastWatch = el;
      });
      if (lastWatch && lastWatch.nextSibling) list.insertBefore(li, lastWatch.nextSibling);
      else list.appendChild(li);
    } else {
      // Fresh standalone notes open at the top of the timeline.
      list.insertBefore(li, list.firstChild);
    }
    return li;
  }
  function isInplaceChrome(el) {
    return !!(el && el.classList && (
      el.classList.contains("abh-library-viewing") ||
      el.classList.contains("abh-library-note-row") ||
      el.classList.contains("abh-library-inplace-actions") ||
      el.classList.contains("abh-library-inplace-chips") ||
      el.classList.contains("abh-journal-scheduled-hint") ||
      el.classList.contains("abh-library-inplace-save") ||
      el.classList.contains("abh-library-inplace-cancel") ||
      el.classList.contains("abh-library-inplace-remove")
    ));
  }
  function hideCardDisplay(card) {
    if (!card) return;
    Array.prototype.forEach.call(card.children, function (el) {
      if (isInplaceChrome(el)) return;
      el.hidden = true;
    });
  }
  function dropInplaceChrome(card) {
    if (!card) return;
    card.querySelectorAll(".abh-library-inplace-actions, .abh-library-inplace-save, .abh-library-inplace-cancel, .abh-library-inplace-remove, .abh-library-inplace-chips, .abh-journal-scheduled-hint").forEach(function (el) {
      if (el.parentNode) el.parentNode.removeChild(el);
    });
    card.classList.remove("is-inplace");
    card.classList.remove("is-date-open");
  }
  function revealCardDisplay(card) {
    if (!card) return;
    Array.prototype.forEach.call(card.children, function (el) {
      if (isInplaceChrome(el)) return;
      el.hidden = false;
    });
  }
  function hideMatchingWatchViewNotes(card, extraNote) {
    if (!card || !extraNote) return;
    var area = extraNote.querySelector(".abh-library-note-input");
    var text = area ? (area.value || "").trim() : "";
    if (!text) return;
    var el = card.nextElementSibling;
    while (el && el.classList && el.classList.contains("journal-viewing--note") && el.getAttribute("data-pinned-to-watch") === "1") {
      var next = el.nextElementSibling;
      if ((el.getAttribute("data-note-text") || "").trim() === text) {
        el.hidden = true;
        el.setAttribute("data-hidden-for-inplace", "1");
      }
      el = next;
    }
  }
  function commentIdFromPinnedViewNote(card, text) {
    if (!card) return "";
    var el = card.nextElementSibling;
    while (el && el.classList && el.classList.contains("journal-viewing--note") && el.getAttribute("data-pinned-to-watch") === "1") {
      var noteText = (el.getAttribute("data-note-text") || "").trim();
      if (!text || noteText === text) {
        var id = el.getAttribute("data-comment-id") || "";
        if (id) return id;
      }
      el = el.nextElementSibling;
    }
    return "";
  }
  function revealHiddenInplaceNotes(wrap) {
    wrap = wrap || movieJournalRoot();
    if (!wrap) return;
    wrap.querySelectorAll('.journal-viewing--note[data-hidden-for-inplace="1"]').forEach(function (el) {
      el.hidden = false;
      el.removeAttribute("data-hidden-for-inplace");
    });
  }
  function viewCardForWatchKey(key) {
    var wrap = movieJournalRoot();
    if (!wrap) return null;
    var cards = wrap.querySelectorAll(".movie-page-hero-journal-view .journal-viewing:not(.journal-viewing--note)");
    var match = null;
    Array.prototype.forEach.call(cards, function (card) {
      if (key && card.getAttribute("data-watch-key") === key) match = card;
    });
    return match || cards[0] || null;
  }
  function viewCardForNoteText(text) {
    var wrap = movieJournalRoot();
    if (!wrap) return null;
    var cards = wrap.querySelectorAll(".movie-page-hero-journal-view .journal-viewing--note");
    var match = null;
    Array.prototype.forEach.call(cards, function (card) {
      if ((card.getAttribute("data-note-text") || "") === text) match = card;
    });
    return match || cards[0] || null;
  }
  function parkInplaceRow() {
    if (!inplaceState) return;
    var slot = inplaceState.slot;
    var row = inplaceState.row;
    var extra = inplaceState.noteRow || null;
    var card = inplaceState.card;
    if (card) {
      var parkedPost = card.querySelector(".abh-library-inplace-actions .abh-library-note-post");
      var parkedNote = card.querySelector(".abh-library-note-row");
      if (parkedPost && parkedNote) parkedNote.appendChild(parkedPost);
    }
    var draft = !!(card && card.getAttribute("data-inplace-draft") === "1");
    if (extra && !noteRowIsFilled(extra)) {
      if (extra.parentNode) extra.parentNode.removeChild(extra);
      extra = null;
    }
    if (row && row.classList.contains("abh-library-viewing") && !viewingRowIsFilled(row)) {
      if (row.parentNode) row.parentNode.removeChild(row);
      row = extra;
      extra = null;
    }
    var empty = (!row || (!viewingRowIsFilled(row) && !noteRowIsFilled(row))) && !noteRowIsFilled(extra);
    if (card) {
      dropInplaceChrome(card);
      card.classList.remove("is-inplace");
    }
    if (draft && empty) {
      if (extra && extra.parentNode) extra.parentNode.removeChild(extra);
      if (row && row.parentNode) row.parentNode.removeChild(row);
      if (slot && slot.parentNode) slot.parentNode.removeChild(slot);
      if (card && card.parentNode) card.parentNode.removeChild(card);
      inplaceState = null;
      return;
    }
    if (row && slot && slot.parentNode) {
      slot.parentNode.insertBefore(row, slot);
      if (extra) {
        extra.removeAttribute("data-inplace-row");
        slot.parentNode.insertBefore(extra, slot);
      }
      slot.parentNode.removeChild(slot);
    } else if (slot && slot.parentNode) {
      slot.parentNode.removeChild(slot);
    }
    if (row) row.removeAttribute("data-inplace-row");
    if (card) revealCardDisplay(card);
    revealHiddenInplaceNotes();
    inplaceState = null;
  }
  function inplaceRowGone(row) {
    if (!inplaceState || inplaceState.row !== row) return false;
    var slot = inplaceState.slot;
    var card = inplaceState.card;
    inplaceState = null;
    if (slot && slot.parentNode) slot.parentNode.removeChild(slot);
    if (card && card.parentNode) card.parentNode.removeChild(card);
    setMovieJournalInplace(false);
    return true;
  }
  function inplaceTrashIcon() {
    return <?php echo wp_json_encode( function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'trash' ) : '' ); ?>;
  }
  function makeInplaceActions(forKind, withRemove) {
    var actions = document.createElement("div");
    actions.className = "abh-library-inplace-actions";
    if (forKind) actions.setAttribute("data-inplace-for", forKind);
    var cancelBtn = document.createElement("button");
    cancelBtn.type = "button";
    cancelBtn.className = "abh-library-inplace-cancel";
    cancelBtn.textContent = "Cancel";
    actions.appendChild(cancelBtn);
    var saveBtn = document.createElement("button");
    saveBtn.type = "button";
    saveBtn.className = "abh-library-inplace-save";
    saveBtn.textContent = "Save";
    actions.appendChild(saveBtn);
    if (withRemove) {
      var removeBtn = document.createElement("button");
      removeBtn.type = "button";
      removeBtn.className = "abh-library-inplace-remove";
      removeBtn.setAttribute("aria-label", forKind === "note" ? "Remove note" : "Remove watch");
      removeBtn.innerHTML = inplaceTrashIcon();
      actions.appendChild(removeBtn);
    }
    return actions;
  }
  function chipFormatIcon() {
    return '<svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true" focusable="false"><rect x="3.5" y="8.5" width="17" height="12" rx="1.6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3.5 8.5l3.4-5h4.2L7.6 8.5M10.5 8.5l3.4-5h4.2L14.6 8.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  }
  function viewingDateIsFuture(at) {
    at = String(at || "");
    if (!at) return false;
    if (/^\d{4}$/.test(at)) return parseInt(at, 10) > parseInt(dateToday.slice(0, 4), 10);
    if (/^\d{4}-\d{2}$/.test(at)) return at > dateToday.slice(0, 7);
    if (/^\d{4}-\d{2}-\d{2}$/.test(at)) return at > dateToday;
    return false;
  }
  function makeInplaceChips() {
    var bar = document.createElement("div");
    bar.className = "abh-library-inplace-chips";
    bar.innerHTML =
      '<div class="abh-journal-chip abh-journal-today-chip">' +
        '<button type="button" class="abh-journal-chip-main" aria-pressed="false"><span class="abh-journal-chip-label">Today</span></button>' +
      '</div>' +
      '<div class="abh-journal-chip abh-journal-format-chip">' +
        '<button type="button" class="abh-journal-chip-main" aria-haspopup="listbox" aria-expanded="false">' + chipFormatIcon() + '<span class="abh-journal-chip-label">Format</span></button>' +
        '<button type="button" class="abh-journal-chip-dismiss" hidden aria-label="Remove format">✕</button>' +
        '<div class="abh-journal-format-menu" hidden role="listbox" aria-label="Format"></div>' +
      '</div>';
    return bar;
  }
  function inplaceWatchFromCard(card) {
    return card ? card.querySelector(".abh-library-viewing") : null;
  }
  function inplaceFormatChoices(watch) {
    var select = watch ? watch.querySelector(".abh-library-viewing-format-input") : null;
    var out = [];
    if (!select) return out;
    Array.prototype.forEach.call(select.options, function (opt) {
      if (opt.value) out.push(opt.value);
    });
    var i = out.indexOf("Streaming");
    if (i > 0) {
      out.splice(i, 1);
      out.unshift("Streaming");
    }
    var other = out.indexOf("Other");
    if (other >= 0) {
      out.splice(other, 1);
      out.push("Other");
    }
    return out;
  }
  function syncInplaceChipState(card) {
    if (!card) return;
    var watch = inplaceWatchFromCard(card);
    var at = watch ? composeWatchedAt(watch) : "";
    var select = watch ? watch.querySelector(".abh-library-viewing-format-input") : null;
    var fmt = select ? select.value : "";
    var todayChip = card.querySelector(".abh-journal-today-chip");
    var formatChip = card.querySelector(".abh-journal-format-chip");
    if (todayChip) {
      var todayOn = at === dateToday;
      todayChip.classList.toggle("is-active", todayOn);
      todayChip.setAttribute("aria-pressed", todayOn ? "true" : "false");
      var todayMain = todayChip.querySelector(".abh-journal-chip-main");
      if (todayMain) todayMain.setAttribute("aria-pressed", todayOn ? "true" : "false");
    }
    if (formatChip) {
      var fmtOn = !!fmt;
      formatChip.classList.toggle("is-active", fmtOn);
      formatChip.setAttribute("aria-pressed", fmtOn ? "true" : "false");
      var fmtLabel = formatChip.querySelector(".abh-journal-chip-label");
      if (fmtLabel) fmtLabel.textContent = fmtOn ? fmt : "Format";
      var fmtMain = formatChip.querySelector(".abh-journal-chip-main");
      if (fmtMain) {
        fmtMain.setAttribute("aria-pressed", fmtOn ? "true" : "false");
        if (!formatChip.classList.contains("is-open")) fmtMain.setAttribute("aria-expanded", "false");
      }
      var fmtX = formatChip.querySelector(".abh-journal-chip-dismiss");
      if (fmtX) fmtX.hidden = !fmtOn;
    }
    var hint = card.querySelector(".abh-journal-scheduled-hint");
    if (hint) hint.hidden = !viewingDateIsFuture(at);
    if (at) card.classList.add("is-date-open");
    if (watch && at) {
      card.classList.remove("journal-viewing--note");
      card.classList.add("journal-viewing--edit");
    } else if (!at) {
      card.classList.add("journal-viewing--note");
      card.classList.remove("journal-viewing--edit");
    }
  }
  function mountInplaceChips(card) {
    if (!card || card.querySelector(".abh-library-inplace-chips")) {
      syncInplaceChipState(card);
      return;
    }
    var chips = makeInplaceChips();
    var actions = card.querySelector(".abh-library-inplace-actions");
    if (actions) card.insertBefore(chips, actions);
    else card.appendChild(chips);
    var hint = document.createElement("p");
    hint.className = "abh-journal-scheduled-hint";
    hint.hidden = true;
    hint.textContent = "Scheduled — will appear on your calendar";
    if (actions) card.insertBefore(hint, actions);
    else card.appendChild(hint);
    var post = card.querySelector(".abh-library-note-post");
    if (post && actions) actions.insertBefore(post, actions.firstChild);
    syncInplaceChipState(card);
  }
  function ensureInplaceWatchRow() {
    if (!inplaceState) return null;
    var card = inplaceState.card;
    var existing = card ? inplaceWatchFromCard(card) : null;
    if (existing) return existing;
    var form = journalSheetForm();
    if (!form) return null;
    var watch = addViewingRow(form, { watched_at: "", format: "" });
    if (!watch) return null;
    watch.setAttribute("data-opt-in-date", "1");
    setViewingDate(watch, "");
    if (card) card.insertBefore(watch, card.firstChild);
    if (inplaceState.row && inplaceState.row.classList.contains("abh-library-note-row")) {
      inplaceState.noteRow = pinNoteToWatch(inplaceState.row);
    }
    inplaceState.row = watch;
    inplaceState.kind = "watch";
    inplaceState.unified = true;
    var wrap = movieJournalRoot();
    if (wrap) {
      wrap.classList.add("is-inplace-watch");
      wrap.classList.remove("is-inplace-note");
    }
    return watch;
  }
  function dropEmptyInplaceWatch() {
    if (!inplaceState) return;
    var watch = inplaceState.row;
    if (!watch || !watch.classList.contains("abh-library-viewing")) return;
    if (viewingRowIsFilled(watch)) return;
    var note = inplaceState.noteRow;
    if (watch.parentNode) watch.parentNode.removeChild(watch);
    if (note) unpinNoteFromWatch(note);
    inplaceState.row = note || null;
    inplaceState.noteRow = null;
    inplaceState.kind = "note";
    var card = inplaceState.card;
    if (card) {
      card.classList.add("journal-viewing--note");
      card.classList.remove("journal-viewing--edit");
      card.classList.remove("is-date-open");
      syncInplaceChipState(card);
    }
    var wrap = movieJournalRoot();
    if (wrap) {
      wrap.classList.remove("is-inplace-watch");
      wrap.classList.add("is-inplace-note");
    }
  }
  function stampInplaceToday() {
    var watch = ensureInplaceWatchRow();
    if (!watch) return;
    watch.setAttribute("data-opt-in-date", "1");
    setViewingDate(watch, dateToday);
    var card = inplaceState && inplaceState.card;
    if (card) card.classList.add("is-date-open");
    syncViewingDateControls(watch);
    syncInplaceChipState(card);
    var form = journalSheetForm();
    if (form) {
      syncAddViewingButton(form);
      syncSawItFromWatchDates(form);
    }
  }
  function setInplaceFormat(value) {
    var watch = ensureInplaceWatchRow();
    var select = watch ? watch.querySelector(".abh-library-viewing-format-input") : null;
    if (select) select.value = value || "";
    if (!value) dropEmptyInplaceWatch();
    syncInplaceChipState(inplaceState && inplaceState.card);
  }
  function inplaceFormatMenu() {
    var card = inplaceState && inplaceState.card;
    return card ? card.querySelector(".abh-journal-format-menu") : null;
  }
  function closeInplaceFormatMenu() {
    var card = inplaceState && inplaceState.card;
    var chip = card ? card.querySelector(".abh-journal-format-chip") : null;
    var menu = chip ? chip.querySelector(".abh-journal-format-menu") : null;
    var main = chip ? chip.querySelector(".abh-journal-chip-main") : null;
    if (chip) chip.classList.remove("is-open");
    if (menu) menu.hidden = true;
    if (main) main.setAttribute("aria-expanded", "false");
    var scroll = card ? card.closest(".abh-library-journal-scroll") : null;
    if (scroll) scroll.classList.remove("is-format-menu-open");
  }
  function openInplaceFormatMenu() {
    var watch = ensureInplaceWatchRow();
    var card = inplaceState && inplaceState.card;
    var chip = card ? card.querySelector(".abh-journal-format-chip") : null;
    var menu = chip ? chip.querySelector(".abh-journal-format-menu") : null;
    var main = chip ? chip.querySelector(".abh-journal-chip-main") : null;
    if (!chip || !menu) return;
    var choices = inplaceFormatChoices(watch);
    var current = "";
    var select = watch ? watch.querySelector(".abh-library-viewing-format-input") : null;
    if (select) current = select.value || "";
    menu.innerHTML = choices.map(function (choice) {
      var on = choice === current ? " is-current" : "";
      return '<button type="button" class="abh-journal-format-opt' + on + '" role="option" data-format="' + choice.replace(/"/g, "&quot;") + '"' + (on ? ' aria-selected="true"' : "") + ">" + choice + "</button>";
    }).join("");
    chip.classList.add("is-open");
    menu.hidden = false;
    if (main) main.setAttribute("aria-expanded", "true");
    var scroll = card.closest(".abh-library-journal-scroll");
    if (scroll) scroll.classList.add("is-format-menu-open");
  }
  function toggleInplaceFormatMenu() {
    var card = inplaceState && inplaceState.card;
    var chip = card ? card.querySelector(".abh-journal-format-chip") : null;
    if (chip && chip.classList.contains("is-open")) closeInplaceFormatMenu();
    else openInplaceFormatMenu();
  }
  function cancelInplaceNoteOnly() {
    if (!inplaceState || !inplaceState.noteRow) return;
    var card = inplaceState.card;
    var note = inplaceState.noteRow;
    if (card) {
      var noteActions = card.querySelector('.abh-library-inplace-actions[data-inplace-for="note"]');
      if (noteActions && noteActions.parentNode) noteActions.parentNode.removeChild(noteActions);
    }
    if (note && note.parentNode) note.parentNode.removeChild(note);
    inplaceState.noteRow = null;
    var wrap = movieJournalRoot();
    if (wrap) wrap.classList.remove("is-inplace-with-note");
    syncJournalStartButtons();
    var form = journalSheetForm();
    if (form) syncAddNoteButton(form);
  }
  function cancelInplaceWatchOnly() {
    if (!inplaceState) return;
    if (!inplaceState.noteRow) {
      cancelJournalInplace();
      return;
    }
    var form = journalSheetForm();
    var card = inplaceState.card;
    var watchRow = inplaceState.row;
    var noteRow = inplaceState.noteRow;
    if (card) {
      var watchActions = card.querySelector('.abh-library-inplace-actions[data-inplace-for="watch"]');
      if (watchActions && watchActions.parentNode) watchActions.parentNode.removeChild(watchActions);
      card.querySelectorAll(".abh-library-inplace-actions:not([data-inplace-for])").forEach(function (el) {
        if (el.parentNode) el.parentNode.removeChild(el);
      });
      card.classList.remove("journal-viewing--edit");
      card.classList.add("journal-viewing--note");
    }
    if (watchRow && watchRow.parentNode) watchRow.parentNode.removeChild(watchRow);
    if (noteRow) unpinNoteFromWatch(noteRow);
    inplaceState.kind = "note";
    inplaceState.row = noteRow;
    inplaceState.noteRow = null;
    if (card && !card.querySelector('.abh-library-inplace-actions[data-inplace-for="note"]')) {
      var noteActions = card.querySelector(".abh-library-inplace-actions");
      if (noteActions) noteActions.setAttribute("data-inplace-for", "note");
      else card.appendChild(makeInplaceActions("note"));
    }
    var wrap = movieJournalRoot();
    if (wrap) {
      wrap.classList.remove("is-inplace-with-note");
      wrap.classList.remove("is-inplace-watch");
      wrap.classList.add("is-inplace-note");
    }
    syncJournalStartButtons();
    if (form) {
      reindexViewings(form);
      syncAddViewingButton(form);
      syncAddNoteButton(form);
    }
  }
  function cancelJournalInplace() {
    var form = journalSheetForm();
    var wrap = movieJournalRoot();
    var snap = inplaceState && inplaceState.snap;
    parkInplaceRow();
    if (wrap) {
      wrap.querySelectorAll('[data-inplace-draft="1"]').forEach(function (el) {
        if (el.parentNode) el.parentNode.removeChild(el);
      });
    }
    if (snap && form) {
      var list = journalLogList(form);
      if (list) list.innerHTML = snap.html;
      setJournalWatched(form, snap.watched);
      setJournalSawItManual(form, snap.sawItManual);
      reindexViewings(form);
      syncWatchedFields(form);
      syncAddViewingButton(form);
      syncAddNoteButton(form);
      syncSawItFromWatchDates(form);
    }
    setMovieJournalInplace(false);
    discardEmptyJournalDraft(form, wrap);
  }
  function saveJournalInplace() {
    var form = journalSheetForm();
    if (!form) return;
    var commentTexts = [];
    if (inplaceState) {
      var originalNote = inplaceState.originalNote != null
        ? String(inplaceState.originalNote)
        : ((inplaceState.card && inplaceState.card.getAttribute("data-note-text")) || "");
      [inplaceState.row, inplaceState.noteRow].forEach(function (row) {
        if (!row || !row.querySelector) return;
        var box = notePostBox(row);
        var area = row.querySelector(".abh-library-note-input");
        var text = area ? (area.value || "").trim() : "";
        if (row.classList.contains("abh-library-note-row") && text && text !== originalNote) {
          row.setAttribute("data-comment-dirty", "1");
        }
        if (box && box.checked && text) {
          commentTexts.push(text);
          row.setAttribute("data-comment-checked", "1");
        }
      });
    }
    parkInplaceRow();
    commentTexts.forEach(function (text) {
      form.querySelectorAll(".abh-library-note-row").forEach(function (row) {
        var area = row.querySelector(".abh-library-note-input");
        if (!area || (area.value || "").trim() !== text) return;
        var box = row.querySelector(".abh-library-note-post-box");
        if (!box) return;
        box.disabled = false;
        box.checked = true;
      });
    });
    setMovieJournalInplace(false);
    if (typeof form.requestSubmit === "function") form.requestSubmit();
    else form.dispatchEvent(new Event("submit", { cancelable: true, bubbles: true }));
  }
  function removeJournalInplace() {
    if (!inplaceState) return;
    var form = journalSheetForm();
    var row = inplaceState.row;
    var kind = inplaceState.kind;
    var draft = !!(inplaceState.card && inplaceState.card.getAttribute("data-inplace-draft") === "1");
    if (draft) {
      cancelJournalInplace();
      return;
    }
    var msg = kind === "note" ? "Remove this note from your journal?" : "Remove this watch from your journal?";
    if (!window.confirm(msg)) return;
    if (row && row.parentNode) row.parentNode.removeChild(row);
    if (form) {
      reindexViewings(form);
      syncAddViewingButton(form);
      syncAddNoteButton(form);
    }
    if (inplaceRowGone(row) && form && typeof form.requestSubmit === "function") form.requestSubmit();
  }
  function focusInplaceTodayChip(card) {
    var chip = card && card.querySelector(".abh-journal-today-chip .abh-journal-chip-main");
    if (chip) focusQuiet(chip);
  }
  function focusInplaceRow(row, kind) {
    if (!row) return;
    if (kind === "watch") {
      var card = row.closest(".journal-viewing.is-inplace");
      focusInplaceTodayChip(card);
      return;
    }
    var area = row.querySelector(".abh-library-note-input");
    if (area && typeof area.focus === "function") area.focus();
  }
  function openJournalInplace(kind, opts) {
    opts = opts || {};
    var wrap = movieJournalRoot();
    var form = journalSheetForm();
    if (!wrap || !form) return;
    var snap = inplaceState ? inplaceState.snap : snapshotJournalForm(form);
    parkInplaceRow();
    if ((parseInt(form.getAttribute("data-entry-id"), 10) || 0) < 1) {
      var existing = journalLogList(form);
      if (existing && !existing.children.length) fillJournal(null, "add");
    }
    var card = opts.card || null;
    var row = null;
    var extraNote = null;
    var unified = false;
    if (kind === "watch") {
      if (opts.add) {
        if (!canAddViewing(form)) {
          syncAddViewingButton(form);
          setMovieJournalInplace(false);
          return;
        }
        row = addViewingRow(form, { watched_at: "", format: "" });
        card = makeDraftViewCard("watch");
      } else {
        dropTrailingEmptyViewing(form);
        row = viewingRowForKey(form, opts.watchKey || "");
        if (!card) card = viewCardForWatchKey(opts.watchKey || "");
      }
    } else if (opts.add) {
      if (!canAddNote(form)) {
        syncAddNoteButton(form);
        setMovieJournalInplace(false);
        return;
      }
      row = addNoteRow(form, "", "prepend");
      card = makeDraftViewCard("note");
      unified = true;
    } else {
      dropTrailingEmptyNote(form);
      row = noteRowForText(form, opts.noteText || "");
      if (!card) card = viewCardForNoteText(opts.noteText || "");
    }
    if (!row || !card) {
      setMovieJournalInplace(false);
      return;
    }
    var list = journalLogList(form);
    if (!list) {
      setMovieJournalInplace(false);
      return;
    }
    inplaceSeq += 1;
    var id = "j" + inplaceSeq;
    var slot = document.createElement("div");
    slot.className = "abh-library-inplace-slot";
    slot.setAttribute("data-inplace", id);
    row.setAttribute("data-inplace-row", id);
    if (row.parentNode === list) list.insertBefore(slot, row);
    else list.appendChild(slot);
    hideCardDisplay(card);
    card.classList.add("is-inplace");
    card.appendChild(row);
    if (extraNote) {
      extraNote.setAttribute("data-inplace-row", id + "-note");
      card.appendChild(extraNote);
    }
    var extraText = "";
    if (extraNote) {
      var extraArea = extraNote.querySelector(".abh-library-note-input");
      extraText = extraArea ? (extraArea.value || "").trim() : "";
    }
    var originalNote = extraText || (card.getAttribute("data-note-text") || "");
    var commentId = card.getAttribute("data-comment-id") || "";
    if (!commentId) {
      var noteWithId = card.querySelector("[data-comment-id]");
      if (noteWithId) commentId = noteWithId.getAttribute("data-comment-id") || "";
    }
    if (!commentId && extraNote) commentId = extraNote.getAttribute("data-comment-id") || "";
    if (!commentId) commentId = commentIdFromPinnedViewNote(card, extraText || originalNote);
    if (commentId) {
      if (row.classList.contains("abh-library-note-row")) row.setAttribute("data-comment-id", commentId);
      if (extraNote) extraNote.setAttribute("data-comment-id", commentId);
    }
    if (extraNote) hideMatchingWatchViewNotes(card, extraNote);
    var wrapInplace = movieJournalRoot();
    if (wrapInplace) wrapInplace.classList.toggle("is-inplace-with-note", !!extraNote);
    var showRemove = card.getAttribute("data-inplace-draft") !== "1";
    card.appendChild(makeInplaceActions(unified ? "unified" : kind, showRemove));
    inplaceState = { kind: kind, row: row, card: card, slot: slot, snap: snap, noteRow: extraNote, unified: unified, originalNote: originalNote };
    if (kind === "watch") {
      if (row && row.classList && row.classList.contains("abh-library-viewing")) {
        row.setAttribute("data-opt-in-date", "1");
        var storedAt = row.getAttribute("data-watched-at") || "";
        if (!storedAt) setViewingDate(row, "");
      }
      card.classList.add("is-date-open");
      mountInplaceChips(card);
    }
    setMovieJournalInplace(true, kind);
    if (extraNote) focusInplaceRow(extraNote, "note");
    else focusInplaceRow(row, kind);
    if (card && typeof card.scrollIntoView === "function") {
      try { card.scrollIntoView({ block: "nearest", inline: "nearest" }); } catch (err) {}
    }
    syncAddViewingButton(form);
    syncAddNoteButton(form);
  }
  function openMovieAddWatchForm() {
    if (inplaceState && inplaceState.kind === "watch") return;
    if (inplaceState) cancelJournalInplace();
    openJournalInplace("watch", { add: true });
  }
  function ensureJournalWatched(form) {
    if (!form) return;
    setJournalWatched(form, true);
    form.classList.add("is-watched");
    var extra = form.querySelector(".abh-library-watched-fields");
    if (extra) extra.hidden = false;
    syncAddViewingButton(form);
  }
  function viewingDateMarksSawIt(at) {
    at = String(at || "");
    if (!at) return false;
    if (/^\d{4}$/.test(at)) return parseInt(at, 10) <= parseInt(dateToday.slice(0, 4), 10);
    if (/^\d{4}-\d{2}$/.test(at)) return at <= dateToday.slice(0, 7);
    if (/^\d{4}-\d{2}-\d{2}$/.test(at)) return at <= dateToday;
    return false;
  }
  function journalHasSawItDate(form) {
    var rows = [];
    if (form) {
      Array.prototype.forEach.call(form.querySelectorAll(".abh-library-viewing"), function (row) {
        rows.push(row);
      });
    }
    document.querySelectorAll(".journal-viewing.is-inplace .abh-library-viewing").forEach(function (row) {
      if (rows.indexOf(row) === -1) rows.push(row);
    });
    for (var i = 0; i < rows.length; i++) {
      if (viewingDateMarksSawIt(composeWatchedAt(rows[i]))) return true;
    }
    return false;
  }
  function journalSawItIsManual(form) {
    return !!(form && form.getAttribute("data-saw-it-manual") === "1");
  }
  function setJournalSawItManual(form, on) {
    if (!form) return;
    if (on) form.setAttribute("data-saw-it-manual", "1");
    else form.removeAttribute("data-saw-it-manual");
  }
  function movieSawItIsLoved() {
    var place = movieIconRoot();
    return !!(place && place.querySelector(".abh-heart-watched.abh-icon-btn-active"));
  }
  function setMovieSawItActive(on) {
    var place = movieIconRoot();
    var saw = place && place.querySelector(".movie-page-hero-journal-open");
    if (!saw) return;
    if (window.abhSetIconActive) window.abhSetIconActive(saw, !!on);
    else {
      saw.classList.toggle("abh-icon-btn-active", !!on);
      saw.setAttribute("aria-pressed", on ? "true" : "false");
    }
  }
  function activateSawItFromWatchDate(form) {
    if (!form) return;
    ensureJournalWatched(form);
    setMovieSawItActive(true);
    var place = movieIconRoot();
    if (place) syncPlaceSomedayButton(place, false);
    var journal = movieJournalRoot();
    if (journal) syncMovieJournalShelf(journal);
  }
  function deactivateSawItFromWatchDate(form) {
    if (!form) return;
    setJournalWatched(form, false);
    form.classList.remove("is-watched");
    syncAddViewingButton(form);
    if (!movieSawItIsLoved()) setMovieSawItActive(false);
    var journal = movieJournalRoot();
    if (journal) syncMovieJournalShelf(journal);
  }
  function syncSawItFromWatchDates(form) {
    if (!form) return;
    if (journalHasSawItDate(form) || journalSawItIsManual(form) || movieSawItIsLoved()) {
      activateSawItFromWatchDate(form);
      return;
    }
    deactivateSawItFromWatchDate(form);
  }
  function viewingRowWatchKey(row) {
    var at = composeWatchedAt(row);
    var select = row.querySelector(".abh-library-viewing-format-input");
    var format = select ? select.value : "";
    return at + "|" + encodeURIComponent(format);
  }
  function dropTrailingEmptyViewing(form) {
    if (!form) return;
    var rows = form.querySelectorAll(".abh-library-viewing");
    if (rows.length < 2) return;
    var last = rows[rows.length - 1];
    if (viewingRowIsFilled(last) || !last.parentNode) return;
    last.parentNode.removeChild(last);
    reindexViewings(form);
  }
  function dropTrailingEmptyNote(form) {
    if (!form) return;
    var rows = form.querySelectorAll(".abh-library-note-row");
    if (rows.length < 2) return;
    var last = rows[rows.length - 1];
    if (noteRowIsFilled(last) || !last.parentNode) return;
    last.parentNode.removeChild(last);
  }
  function focusNoteMatchingText(form, text) {
    if (!form) return;
    var rows = form.querySelectorAll(".abh-library-note-row");
    var match = null;
    Array.prototype.forEach.call(rows, function (row) {
      var area = row.querySelector(".abh-library-note-input");
      if (area && (area.value || "") === text) match = row;
    });
    var row = match || rows[0] || null;
    if (!row) return;
    var wrap = document.querySelector(".movie-page-hero-journal");
    form.querySelectorAll(".abh-library-note-row").forEach(function (el) {
      el.classList.toggle("is-editing-this", el === row);
    });
    if (wrap) wrap.classList.toggle("is-editing-one", true);
    var area = row.querySelector(".abh-library-note-input");
    if (area && typeof area.focus === "function") area.focus();
  }
  function viewingRowForKey(form, key) {
    if (!form) return null;
    var match = null;
    var first = null;
    var seen = {};
    walkJournalLog(form, function (row) {
      if (!row.classList || !row.classList.contains("abh-library-viewing")) return;
      if (!first) first = row;
      var base = viewingRowWatchKey(row);
      var occ = seen[base] || 0;
      seen[base] = occ + 1;
      var full = occ > 0 ? base + "|" + occ : base;
      if (key && full === key) match = row;
    });
    if (match || first) return match || first;
    var rows = form.querySelectorAll(".abh-library-viewing");
    seen = {};
    Array.prototype.forEach.call(rows, function (row) {
      var base = viewingRowWatchKey(row);
      var occ = seen[base] || 0;
      seen[base] = occ + 1;
      var full = occ > 0 ? base + "|" + occ : base;
      if (key && full === key) match = row;
    });
    return match || rows[0] || null;
  }
  function noteRowForText(form, text) {
    if (!form) return null;
    var match = null;
    var first = null;
    walkJournalLog(form, function (row) {
      if (!row.classList || !row.classList.contains("abh-library-note-row")) return;
      if (!first) first = row;
      var area = row.querySelector(".abh-library-note-input");
      if (area && (area.value || "") === text) match = row;
    });
    if (match || first) return match || first;
    var rows = form.querySelectorAll(".abh-library-note-row");
    Array.prototype.forEach.call(rows, function (row) {
      var area = row.querySelector(".abh-library-note-input");
      if (area && (area.value || "") === text) match = row;
    });
    return match || rows[0] || null;
  }
  function focusViewingMatchingKey(form, key) {
    var row = viewingRowForKey(form, key);
    if (!row) return;
    var wrap = document.querySelector(".movie-page-hero-journal");
    form.querySelectorAll(".abh-library-viewing").forEach(function (el) {
      el.classList.toggle("is-editing-this", el === row);
    });
    if (wrap) wrap.classList.toggle("is-editing-one", !!key);
    var today = row.querySelector(".abh-library-viewing-today");
    if (today) focusQuiet(today);
  }
  function openMovieJournalPiece(kind, opts) {
    opts = opts || {};
    if (inlineJournal) {
      openJournalInplace(kind, {
        add: opts.add !== false,
        card: opts.card || null,
        watchKey: opts.watchKey || "",
        noteText: opts.noteText || ""
      });
      return;
    }
    var form = journalSheetForm();
    if (form && (parseInt(form.getAttribute("data-entry-id"), 10) || 0) < 1) {
      var existing = journalLogList(form);
      if (existing && !existing.children.length) fillJournal(null, "add");
    }
    setMovieJournalEditing(true, kind);
    if (!form) return;
    if (kind === "watch") {
      if (opts.add === false) {
        dropTrailingEmptyViewing(form);
        focusViewingMatchingKey(form, opts.watchKey || "");
      } else {
        if (canAddViewing(form)) {
          addViewingRow(form, { watched_at: String(schedulingNowYear()), format: "" });
        }
        var todays = form.querySelectorAll(".abh-library-viewing-today");
        if (todays.length) focusQuiet(todays[todays.length - 1]);
      }
    } else {
      if (opts.add === false) {
        dropTrailingEmptyNote(form);
        focusNoteMatchingText(form, opts.noteText || "");
      } else {
        if (canAddNote(form)) {
          addNoteRow(form, "");
        }
        var areas = form.querySelectorAll(".abh-library-note-input");
        if (areas.length && typeof areas[areas.length - 1].focus === "function") {
          areas[areas.length - 1].focus();
        }
      }
    }
    syncAddViewingButton(form);
    syncAddNoteButton(form);
  }
  function discardEmptyJournalDraft(form, wrap) {
    if (!form || !wrap || journalViewHasLog(wrap)) return;
    var list = journalLogList(form);
    if (list) list.innerHTML = "";
    var saw = wrap.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active");
    setJournalWatched(form, !!saw);
    form.classList.toggle("is-watched", journalIsWatched(form));
    syncAddViewingButton(form);
    syncAddNoteButton(form);
  }
  function openJournal(context, item) {
    fillJournal(item || null, context || "add");
    var form = journalSheetForm();
    if (inlineJournal) {
      setMovieJournalEditing(true);
      if (form && typeof form.scrollIntoView === "function") form.scrollIntoView({ block: "nearest" });
      return;
    }
    if (!journalModal) return;
    journalModal.hidden = false;
    document.body.style.overflow = "hidden";
    var submit = journalModal.querySelector("form.abh-library-journal button[type=submit]");
    if (submit) focusQuiet(submit);
  }

  // Inplace watch rows are moved onto the movie-page card (outside the form),
  // so form-only listeners never see them. Fill future years when any year
  // select is focused or opened; rebuild weekday labels when month/year change.
  document.addEventListener("focusin", function (e) {
    if (!e.target || !e.target.classList || !e.target.classList.contains("abh-library-viewing-year")) return;
    ensureViewingYearOptions(e.target);
  });
  document.addEventListener("pointerdown", function (e) {
    if (!e.target || !e.target.classList || !e.target.classList.contains("abh-library-viewing-year")) return;
    ensureViewingYearOptions(e.target);
  });
  document.addEventListener("change", function (e) {
    if (!e.target || !e.target.classList) return;
    if (!(e.target.classList.contains("abh-library-viewing-year") || e.target.classList.contains("abh-library-viewing-month") || e.target.classList.contains("abh-library-viewing-day"))) return;
    var dateRow = e.target.closest(".abh-library-viewing");
    syncViewingDateControls(dateRow);
    var dateForm = journalSheetForm();
    if (dateForm) syncSawItFromWatchDates(dateForm);
    var dateCard = dateRow && dateRow.closest ? dateRow.closest(".journal-viewing.is-inplace") : null;
    if (dateCard) syncInplaceChipState(dateCard);
  });
  document.addEventListener("click", function (e) {
    var todayBtn = e.target.closest(".abh-library-viewing-today");
    if (todayBtn) {
      e.preventDefault();
      var viewingRow = todayBtn.closest(".abh-library-viewing");
      setViewingDate(viewingRow, dateToday);
      var todayForm = journalSheetForm();
      if (todayForm) {
        syncAddViewingButton(todayForm);
        syncSawItFromWatchDates(todayForm);
      }
      var todayCard = viewingRow && viewingRow.closest ? viewingRow.closest(".journal-viewing.is-inplace") : null;
      if (todayCard) {
        todayCard.classList.add("is-date-open");
        syncInplaceChipState(todayCard);
      }
      return;
    }
    var clearDateBtn = e.target.closest(".abh-library-viewing-clear");
    if (!clearDateBtn) return;
    e.preventDefault();
    var datedRow = clearDateBtn.closest(".abh-library-viewing");
    if (viewingAllowsBlankDate(datedRow)) {
      setViewingDate(datedRow, "");
      var datedCard = datedRow.closest ? datedRow.closest(".journal-viewing.is-inplace") : null;
      if (datedCard) {
        datedCard.classList.add("is-date-open");
        syncInplaceChipState(datedCard);
      }
      var optInCard = datedRow && datedRow.closest ? datedRow.closest(".journal-viewing.is-inplace") : null;
      if (optInCard) focusInplaceTodayChip(optInCard);
      var blankForm = journalSheetForm();
      if (blankForm) syncSawItFromWatchDates(blankForm);
      return;
    }
    var datedTodayBtn = datedRow ? datedRow.querySelector(".abh-library-viewing-today") : null;
    setViewingDate(datedRow, String(schedulingNowYear()));
    if (datedTodayBtn) {
      try { datedTodayBtn.focus({ preventScroll: true, focusVisible: false }); }
      catch (err) { datedTodayBtn.focus(); }
    }
    var datedForm = journalSheetForm();
    if (datedForm) {
      syncAddViewingButton(datedForm);
      syncSawItFromWatchDates(datedForm);
    }
  });

  function bindJournalForm(journalForm) {
    if (!journalForm) return;
      journalForm.addEventListener("change", function (e) {
        if (e.target && e.target.name === "watched") {
          syncWatchedFields(journalForm);
        }
        if (e.target && (e.target.classList.contains("abh-library-viewing-year") || e.target.classList.contains("abh-library-viewing-month") || e.target.classList.contains("abh-library-viewing-day"))) {
          syncViewingDateControls(e.target.closest(".abh-library-viewing"));
        }
        if (e.target && e.target.closest(".abh-library-viewing")) {
          syncAddViewingButton(journalForm);
        }
        if (e.target && e.target.closest(".abh-library-note-row")) {
          syncAddNoteButton(journalForm);
        }
      });
      journalForm.addEventListener("input", function (e) {
        if (e.target && e.target.closest(".abh-library-viewing")) {
          syncAddViewingButton(journalForm);
        }
        if (e.target && e.target.closest(".abh-library-note-row")) {
          syncAddNoteButton(journalForm);
        }
      });
      journalForm.addEventListener("keydown", noteHandleKeydown);
      journalForm.addEventListener("pointerdown", beginNoteDrag);
      journalForm.addEventListener("pointermove", moveNoteDrag);
      journalForm.addEventListener("pointerup", endNoteDrag);
      journalForm.addEventListener("pointercancel", endNoteDrag);
      journalForm.addEventListener("click", function (e) {
        if (e.target.closest(".abh-library-viewing-today") || e.target.closest(".abh-library-viewing-clear")) {
          return;
        }
        if (e.target.closest(".abh-library-viewing-add")) {
          e.preventDefault();
          if (!canAddViewing(journalForm)) {
            syncAddViewingButton(journalForm);
            return;
          }
          addViewingRow(journalForm, { watched_at: String(schedulingNowYear()), format: "", note: "" });
          return;
        }
        if (e.target.closest(".abh-library-viewing-remove")) {
          e.preventDefault();
          var row = e.target.closest(".abh-library-viewing");
          if (row && row.parentNode) row.parentNode.removeChild(row);
          reindexViewings(journalForm);
          syncAddViewingButton(journalForm);
          if (inplaceRowGone(row) && typeof journalForm.requestSubmit === "function") journalForm.requestSubmit();
          return;
        }
        if (e.target.closest(".abh-library-note-add")) {
          e.preventDefault();
          if (!canAddNote(journalForm)) {
            syncAddNoteButton(journalForm);
            return;
          }
          var freshNote = addNoteRow(journalForm, "");
          if (freshNote) {
            var noteArea = freshNote.querySelector(".abh-library-note-input");
            if (noteArea && typeof noteArea.focus === "function") noteArea.focus();
            if (typeof freshNote.scrollIntoView === "function") {
              freshNote.scrollIntoView({ block: "nearest", inline: "nearest" });
            }
          }
          syncAddNoteButton(journalForm);
          return;
        }
        if (e.target.closest(".abh-library-note-remove")) {
          e.preventDefault();
          var noteRow = e.target.closest(".abh-library-note-row");
          if (noteRow && noteRow.parentNode) noteRow.parentNode.removeChild(noteRow);
          syncAddNoteButton(journalForm);
          if (inplaceRowGone(noteRow) && typeof journalForm.requestSubmit === "function") journalForm.requestSubmit();
          return;
        }
      });
      journalForm.addEventListener("submit", function (e) {
        e.preventDefault();
        if (inlineJournal && journalForm === inlineJournal && inplaceState) parkInplaceRow();
        var err = journalForm.querySelector(".abh-journal-error");
        function showJournalError(msg) {
          if (!err) return;
          err.textContent = msg || "Could not save journal.";
          err.hidden = false;
        }
        if (err) {
          err.hidden = true;
          err.textContent = "";
        }
        var body = new URLSearchParams();
        body.set("action", "abh_save_library");
        body.set("nonce", nonce);
        body.set("path", window.location.pathname);
        var entryId = journalForm.getAttribute("data-entry-id") || "";
        if (!entryId) {
          var pathMatch = window.location.pathname.match(/\/entry\/(\d+)/);
          if (pathMatch) entryId = pathMatch[1];
        }
        if (entryId) body.set("entry_id", entryId);
        var tmdb = journalForm.getAttribute("data-tmdb-id") || pageTmdb || "";
        if (tmdb) body.set("tmdb_id", tmdb);
        var viewings = collectViewings(journalForm);
        syncSawItFromWatchDates(journalForm);
        body.set("watched", journalIsWatched(journalForm) || journalHasSawItDate(journalForm) ? "1" : "0");
        // Keep Next Up when saving a watch log; Put back clears the queue.
        body.set("notes", collectNotes(journalForm));
        body.set("note_comment", collectNoteComments(journalForm));
        body.set("note_comment_ids", collectNoteCommentIds(journalForm));
        body.set("return_entry", "1");
        body.set("viewings", JSON.stringify(viewings));
        var submit = journalForm.querySelector("button[type=submit]");
        if (submit) submit.disabled = true;
        fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) {
          return res.json().then(function (data) {
            return { ok: res.ok, data: data };
          }).catch(function () {
            return { ok: false, data: { success: false, data: { message: "Could not save journal." } } };
          });
        }).then(function (result) {
          if (submit) submit.disabled = false;
          var data = result.data;
          if (!data || !data.success) {
            var msg = data && data.data && data.data.message ? data.data.message : "Could not save journal.";
            showJournalError(msg);
            return;
          }
          var saved = data.data || {};
          if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(saved);
          dropFromPicks(journalForm.getAttribute("data-tmdb-id") || pageTmdb);
          var comments = saved.comments ? saved.comments : [];
          if (!Array.isArray(comments)) {
            comments = comments && typeof comments === "object"
              ? Object.keys(comments).map(function (k) { return comments[k]; })
              : [];
          }
          // A note that just went out as a comment needs one more beat on screen
          // than a plain save: the notice is the only place the "view comment"
          // link can live, so the page stays put until the member has read it.
          showNoteComments(journalForm, saved, comments);
          clearPostedNoteRows(journalForm, comments);
          stampNoteCommentIds(journalForm, comments);
          paintPostedComments(comments);
          if (comments.length && saved.journal_html) {
            applyMovieJournalView(saved.journal_html);
          }
          var entryHtml = saved.entry_html ? saved.entry_html : "";
          if (document.body.classList.contains("library-entry") && applyEntryUpdate(entryHtml)) {
            if (comments.length) return;
            var editBtn = document.querySelector(".movie-actions .abh-library-edit");
            if (editBtn) focusQuiet(editBtn);
            closeJournal();
            return;
          }
          function reloadSoon() {
            if (typeof window.abhAfterStackSparkle === "function") {
              window.abhAfterStackSparkle(function () { window.location.reload(); });
            } else {
              window.location.reload();
            }
          }
          if (document.body.classList.contains("library-entry")) {
            if (comments.length) {
              closeJournal();
              return;
            }
            reloadSoon();
            return;
          }
          if (document.querySelector(".abh-mystuff-desk") || document.querySelector(".abh-log-calendar")) {
            reloadSoon();
            return;
          }
          var item = saved.item ? saved.item : null;
          if (item && item.entry_id) journalForm.setAttribute("data-entry-id", String(item.entry_id));
          setLibraryState(true, item && item.entry_url ? item.entry_url : "", item && item.queued);
          if (comments.length) return;
          if (inlineJournal && journalForm === inlineJournal) {
            dropFromPicks(pageTmdb);
            reloadSoon();
            return;
          }
          closeJournal();
          focusVisitLibrary();
        }).catch(function () {
          if (submit) submit.disabled = false;
          showJournalError("Could not save journal.");
        });
      });
  }
  if (journalModal) {
    journalModal.addEventListener("click", function (e) {
      if (e.target === journalModal || e.target.closest(".abh-confirm-close")) {
        e.preventDefault();
        closeJournal();
      }
    });
    journalModal.addEventListener("focusin", revealJournalFocusSoon);
    if (window.visualViewport) {
      window.visualViewport.addEventListener("resize", revealJournalFocusSoon);
    }
    bindJournalForm(journalModal.querySelector("form.abh-library-journal"));
  }
  hoistMovieJournalForm();
  scheduleJournalNoteClamp();
  window.addEventListener("resize", scheduleJournalNoteClamp);
  window.addEventListener("load", scheduleJournalNoteClamp);
  bindJournalForm(inlineJournal);
  if (inlineJournal) {
    syncWatchedFields(inlineJournal);
    syncAddViewingButton(inlineJournal);
    syncAddNoteButton(inlineJournal);
    try {
      var arriveJournal = new URLSearchParams(window.location.search).get("journal") || "";
      if (arriveJournal === "watch" || arriveJournal === "1") {
        // Next Up → movie page: gold glow and the unified add card.
        var wrapArrive = movieJournalRoot();
        if (wrapArrive) {
          wrapArrive.classList.add("is-nextup-arrive");
          if (typeof wrapArrive.scrollIntoView === "function") wrapArrive.scrollIntoView({ block: "nearest" });
          window.setTimeout(function () {
            if (wrapArrive) wrapArrive.classList.remove("is-nextup-arrive");
          }, 4500);
        }
        openMovieAddWatchForm();
        if (window.history && history.replaceState) {
          var arriveUrl = new URL(window.location.href);
          arriveUrl.searchParams.delete("journal");
          var arriveQs = arriveUrl.searchParams.toString();
          history.replaceState({}, "", arriveUrl.pathname + (arriveQs ? "?" + arriveQs : "") + arriveUrl.hash);
        }
      }
    } catch (err) {}
  }
  document.addEventListener("pointerdown", beginViewNoteDrag);
  document.addEventListener("pointermove", moveViewNoteDrag);
  document.addEventListener("pointerup", endViewNoteDrag);
  document.addEventListener("pointercancel", endViewNoteDrag);
  document.addEventListener("keydown", viewNoteKeydown);
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape" || !inplaceState) return;
    var menu = inplaceFormatMenu();
    if (menu && !menu.hidden) {
      e.preventDefault();
      closeInplaceFormatMenu();
      return;
    }
    e.preventDefault();
    cancelJournalInplace();
  });
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Enter" || !inplaceState || e.isComposing || e.altKey) return;
    var menu = inplaceFormatMenu();
    if (menu && !menu.hidden) return;
    var t = e.target;
    if (t && t.closest) {
      if (t.closest(".abh-library-inplace-cancel, .abh-library-inplace-remove")) return;
      if (t.closest("textarea.abh-library-note-input") && !e.metaKey && !e.ctrlKey) return;
    }
    e.preventDefault();
    saveJournalInplace();
  });

  document.addEventListener("click", function (e) {
    var catalogBtn = e.target.closest(".abh-front-featured .has-hover-actions .abh-icon-btn, .abh-front-writeup .has-hover-actions .abh-icon-btn");
    if (catalogBtn && catalogBtn.classList.contains("abh-login-gate")) return;
    if (catalogBtn && (catalogBtn.classList.contains("abh-icon-btn-locked") || catalogBtn.getAttribute("aria-disabled") === "true")) return;
    if (catalogBtn) {
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      if (catalogBtn.disabled) return;
      var catalogBody = new URLSearchParams();
      catalogBody.set("nonce", nonce);
      if (catalogBtn.classList.contains("abh-heart-watched")) {
        var turningOnCatalog = !catalogBtn.classList.contains("abh-icon-btn-active");
        if (turningOnCatalog && window.abhConfirmShelfMove) {
          var fromCatalogH = window.abhReadTileState(catalogBtn);
          var toCatalogH = { inLibrary: true, queued: fromCatalogH.queued, watched: true, loved: true };
          if (!window.abhConfirmShelfMove(fromCatalogH, toCatalogH)) return;
        }
        catalogBody.set("action", "abh_library_toggle_love");
        catalogBody.set("entry_id", catalogBtn.getAttribute("data-entry-id") || "");
        catalogBody.set("tmdb_id", catalogBtn.getAttribute("data-tmdb") || "");
      } else if (catalogBtn.classList.contains("abh-mystuff-queue")) {
        var leaveCatalogQ = catalogBtn.getAttribute("data-queued") === "0";
        var fromCatalogQ = window.abhReadTileState ? window.abhReadTileState(catalogBtn) : { inLibrary: true, queued: false, watched: false, loved: false };
        if (leaveCatalogQ) {
          if (!window.abhConfirmLeaveNextUp(fromCatalogQ, catalogBtn)) return;
          catalogBody.set("action", "abh_save_library");
          catalogBody.set("entry_id", catalogBtn.getAttribute("data-entry-id") || "");
          catalogBody.set("tmdb_id", catalogBtn.getAttribute("data-tmdb") || "");
          // Omit watched — put-back restores Picks / keeps Someday or Saw it.
          catalogBody.set("queued", "0");
        } else {
          var toCatalogQ = { inLibrary: true, queued: true, watched: fromCatalogQ.watched, loved: fromCatalogQ.loved };
          if (window.abhConfirmShelfMove && !window.abhConfirmShelfMove(fromCatalogQ, toCatalogQ, catalogBtn)) return;
          catalogBody.set("action", "abh_save_library");
          catalogBody.set("entry_id", catalogBtn.getAttribute("data-entry-id") || "");
          catalogBody.set("tmdb_id", catalogBtn.getAttribute("data-tmdb") || "");
          if (catalogBtn.hasAttribute("data-queued")) catalogBody.set("queued", catalogBtn.getAttribute("data-queued") || "0");
          // Saw it / Someday keep status; Featured Add is origin=featured.
          if (fromCatalogQ.watched) {
            catalogBody.set("watched", "1");
            catalogBody.set("queue_origin", "watched");
          } else if (fromCatalogQ.inLibrary) {
            catalogBody.set("watched", "0");
            catalogBody.set("queue_origin", "someday");
          } else {
            catalogBody.set("queue_origin", "featured");
          }
        }
      } else if (catalogBtn.classList.contains("abh-mystuff-remove")) {
        if (catalogBtn.getAttribute("data-confirm-delete") === "1" && !(catalogBtn.getAttribute("data-unwatch") === "1" ? window.abhConfirmWatchedToSomeday() : window.confirm("Remove this movie from your library?"))) return;
        catalogBody.set("action", "abh_remove_from_library");
        catalogBody.set("entry_id", catalogBtn.getAttribute("data-entry-id") || "");
        if (catalogBtn.getAttribute("data-unqueue") === "1") catalogBody.set("unqueue", "1");
        if (catalogBtn.getAttribute("data-someday") === "1") catalogBody.set("someday", "1");
        if (catalogBtn.getAttribute("data-unwatch") === "1") catalogBody.set("unwatch", "1");
      } else if (catalogBtn.classList.contains("abh-taste-someday")) {
        if (window.abhConfirmShelfMove) {
          var fromCatalogS = window.abhReadTileState(catalogBtn);
          var toCatalogS = { inLibrary: true, queued: false, watched: false, loved: fromCatalogS.loved };
          if (!window.abhConfirmShelfMove(fromCatalogS, toCatalogS)) return;
        }
        catalogBody.set("action", "abh_save_library");
        catalogBody.set("tmdb_id", catalogBtn.getAttribute("data-tmdb") || "");
        catalogBody.set("entry_id", catalogBtn.getAttribute("data-entry-id") || "0");
        catalogBody.set("watched", "0");
        catalogBody.set("queued", "0");
      } else {
        if (window.abhConfirmShelfMove) {
          var fromCatalogM = window.abhReadTileState(catalogBtn);
          var toCatalogM = { inLibrary: true, queued: fromCatalogM.queued, watched: fromCatalogM.watched, loved: fromCatalogM.loved };
          if (catalogBtn.hasAttribute("data-queued")) toCatalogM.queued = catalogBtn.getAttribute("data-queued") === "1";
          toCatalogM.watched = catalogBtn.getAttribute("data-watched") !== "0";
          if (!toCatalogM.watched && !fromCatalogM.queued) {
            toCatalogM.queued = false;
            toCatalogM.loved = false;
          } else if (!toCatalogM.watched) {
            toCatalogM.loved = false;
          }
          if (!window.abhConfirmShelfMove(fromCatalogM, toCatalogM)) return;
        }
        catalogBody.set("action", "abh_library_mark_watch");
        catalogBody.set("entry_id", catalogBtn.getAttribute("data-entry-id") || "");
        catalogBody.set("tmdb_id", catalogBtn.getAttribute("data-tmdb") || "");
        catalogBody.set("watched", catalogBtn.getAttribute("data-watched") === "0" ? "0" : "1");
        // Keep Next Up when marking or unmarking Saw it while queued.
        if (catalogBtn.hasAttribute("data-queued")) {
          catalogBody.set("queued", catalogBtn.getAttribute("data-queued") || "0");
        }
      }
      catalogBtn.disabled = true;
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: catalogBody.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          catalogBtn.disabled = false;
          return;
        }
        if (data.data && data.data.queue_full) {
          catalogBtn.disabled = false;
          if (window.abhOpenQueueFull) {
            var catalogPending = { from: catalogBtn };
            if (catalogBody.get("queue_origin")) catalogPending.queue_origin = catalogBody.get("queue_origin");
            if (catalogBody.get("watched") != null) catalogPending.watched = catalogBody.get("watched");
            if (catalogBody.get("from_picks")) catalogPending.from_picks = catalogBody.get("from_picks");
            window.abhOpenQueueFull(data.data.items || [], catalogBtn.getAttribute("data-tmdb") || "", function () {
              window.location.reload();
            }, catalogPending);
          }
          return;
        }
        if (typeof window.abhApplyLibrarySave === "function") {
          window.abhApplyLibrarySave(data.data);
        }
        window.location.reload();
      }).catch(function () {
        catalogBtn.disabled = false;
      });
      return;
    }
    if (e.target.closest(".abh-journal-today-chip")) {
      e.preventDefault();
      closeInplaceFormatMenu();
      stampInplaceToday();
      return;
    }
    if (e.target.closest(".abh-journal-format-chip .abh-journal-chip-dismiss")) {
      e.preventDefault();
      closeInplaceFormatMenu();
      setInplaceFormat("");
      return;
    }
    var formatOpt = e.target.closest(".abh-journal-format-opt");
    if (formatOpt) {
      e.preventDefault();
      setInplaceFormat(formatOpt.getAttribute("data-format") || "");
      closeInplaceFormatMenu();
      return;
    }
    if (e.target.closest(".abh-journal-format-chip")) {
      e.preventDefault();
      toggleInplaceFormatMenu();
      return;
    }
    closeInplaceFormatMenu();
    if (e.target.closest(".abh-library-inplace-save")) {
      e.preventDefault();
      saveJournalInplace();
      return;
    }
    if (e.target.closest(".abh-library-inplace-cancel")) {
      e.preventDefault();
      var cancelActions = e.target.closest(".abh-library-inplace-actions");
      var cancelFor = cancelActions ? (cancelActions.getAttribute("data-inplace-for") || "") : "";
      if (cancelFor === "note" && inplaceState && inplaceState.noteRow) {
        cancelInplaceNoteOnly();
        return;
      }
      if (cancelFor === "watch" && inplaceState && inplaceState.noteRow) {
        cancelInplaceWatchOnly();
        return;
      }
      cancelJournalInplace();
      return;
    }
    if (e.target.closest(".abh-library-inplace-remove")) {
      e.preventDefault();
      removeJournalInplace();
      return;
    }
    var moreNote = e.target.closest(".movie-page-hero-journal .journal-viewing-note-more");
    if (moreNote) {
      e.preventDefault();
      e.stopPropagation();
      var moreCard = moreNote.closest(".journal-viewing--note");
      if (!moreCard || moreCard.classList.contains("is-inplace")) return;
      var open = !moreCard.classList.contains("is-note-open");
      moreCard.classList.toggle("is-note-open", open);
      moreCard.classList.add("is-clamped");
      journalNoteMoreLabel(moreNote, open);
      if (open && typeof moreCard.scrollIntoView === "function") {
        try { moreCard.scrollIntoView({ block: "nearest", inline: "nearest" }); } catch (err) {}
      }
      return;
    }
    var pencil = e.target.closest(".movie-page-hero-journal-view .journal-viewing-pencil");
    if (pencil) {
      e.preventDefault();
      var card = pencil.closest(".journal-viewing");
      if (!card || card.classList.contains("is-inplace")) return;
      if (card.classList.contains("journal-viewing--note")) {
        openJournalInplace("note", { card: card, noteText: card.getAttribute("data-note-text") || "" });
      } else {
        openJournalInplace("watch", { card: card, watchKey: card.getAttribute("data-watch-key") || "" });
      }
      return;
    }
    var emptyField = e.target.closest(".movie-page-hero-journal-empty");
    if (emptyField) {
      e.preventDefault();
      var emptyWrap = emptyField.closest(".movie-page-hero-journal");
      var emptyNote = emptyWrap ? emptyWrap.querySelector(".movie-page-hero-journal-add-note") : null;
      var emptyPlus = emptyWrap ? emptyWrap.querySelector(".movie-page-hero-journal-add") : null;
      if (emptyNote) emptyNote.click();
      else if (emptyPlus) emptyPlus.click();
      return;
    }
    var addPlus = e.target.closest(".movie-page-hero-journal-add");
    if (addPlus) {
      if (addPlus.classList.contains("abh-login-gate")) return;
      e.preventDefault();
      toggleMovieJournalAdd("watch");
      return;
    }
    var startWatch = e.target.closest(".movie-page-hero-journal-add-watch");
    if (startWatch) {
      if (startWatch.classList.contains("abh-login-gate")) return;
      e.preventDefault();
      toggleMovieJournalAdd("watch");
      return;
    }
    var startNote = e.target.closest(".movie-page-hero-journal-add-note");
    if (startNote) {
      if (startNote.classList.contains("abh-login-gate")) return;
      e.preventDefault();
      toggleMovieJournalAdd("note");
      return;
    }
    var movieOpen = e.target.closest(".movie-page-hero-journal-open");
    if (movieOpen) {
      e.preventDefault();
      var form = journalSheetForm();
      var status = (movieOpen.getAttribute("data-status") || "").toLowerCase();
      var sawActive = movieOpen.classList.contains("abh-icon-btn-active");
      var markingSeen = status === "watched" && !sawActive;
      var unmarkingSeen = status === "watched" && sawActive;
      // Unclick Saw it while Next Up is on: stay in Next Up. Otherwise Someday.
      if (unmarkingSeen) {
        var journalOff = movieOpen.closest(".movie-page-hero-journal") || movieJournalRoot();
        var iconRootOff = movieIconRoot() || journalOff;
        var keepQueue = moviePlaceQueued(iconRootOff);
        if (!keepQueue && !window.abhConfirmWatchedToSomeday()) return;
        // Turning Saw it off also closes the Add watch form opened from it.
        if (inplaceState) cancelJournalInplace();
        if (window.abhSetIconActive) window.abhSetIconActive(movieOpen, false);
        else {
          movieOpen.classList.remove("abh-icon-btn-active");
          movieOpen.setAttribute("aria-pressed", "false");
        }
        var heartOff = iconRootOff ? iconRootOff.querySelector(".abh-heart-watched") : null;
        if (heartOff) {
          if (window.abhSetIconActive) window.abhSetIconActive(heartOff, false);
          else {
            heartOff.classList.remove("abh-icon-btn-active");
            heartOff.setAttribute("aria-pressed", "false");
          }
        }
        var queueOff = iconRootOff ? iconRootOff.querySelector(".abh-mystuff-queue") : null;
        if (queueOff && !keepQueue) {
          if (window.abhSetIconActive) window.abhSetIconActive(queueOff, false);
          else {
            queueOff.classList.remove("abh-icon-btn-active");
            queueOff.setAttribute("aria-pressed", "false");
          }
          queueOff.setAttribute("data-queued", "1");
        }
        syncPlaceSomedayButton(iconRootOff, !keepQueue);
        if (form) {
          setJournalSawItManual(form, false);
          setJournalWatched(form, false);
          syncWatchedFields(form);
        }
        if (journalOff) syncMovieJournalShelf(journalOff);
        var unsawBody = new URLSearchParams();
        unsawBody.set("action", "abh_library_mark_watch");
        unsawBody.set("nonce", nonce);
        unsawBody.set("tmdb_id", (form && form.getAttribute("data-tmdb-id")) || pageTmdb || "");
        unsawBody.set("entry_id", (form && form.getAttribute("data-entry-id")) || "");
        unsawBody.set("watched", "0");
        unsawBody.set("queued", keepQueue ? "1" : "0");
        enqueueMoviePlaceWrite(function () {
          return fetch(ajax, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: unsawBody.toString()
          }).then(function (res) { return res.json(); }).then(function (data) {
            if (!data || !data.success) {
              window.location.reload();
              return;
            }
            if (typeof window.abhApplyLibrarySave === "function") {
              window.abhApplyLibrarySave(data.data, function () { window.location.reload(); });
            } else {
              window.location.reload();
            }
          }).catch(function () {
            window.location.reload();
          });
        });
        return;
      }
      if (form && (status === "unwatched" || status === "watched")) {
        setJournalWatched(form, status === "watched");
        syncWatchedFields(form);
      }
      if (markingSeen) {
        var journal = movieOpen.closest(".movie-page-hero-journal") || movieJournalRoot();
        var iconRoot = movieIconRoot() || journal;
        openMovieAddWatchForm();
        if (form) setJournalSawItManual(form, true);
        if (window.abhSetIconActive) window.abhSetIconActive(movieOpen, true);
        else movieOpen.classList.add("abh-icon-btn-active");
        if (journal) {
          // Keep Next Up when marking Saw it; Put back clears the queue.
          syncPlaceSomedayButton(iconRoot, false);
          syncMovieJournalShelf(journal);
        }
        var sawBody = new URLSearchParams();
        sawBody.set("action", "abh_library_mark_watch");
        sawBody.set("nonce", nonce);
        sawBody.set("tmdb_id", (form && form.getAttribute("data-tmdb-id")) || pageTmdb || "");
        sawBody.set("entry_id", (form && form.getAttribute("data-entry-id")) || "");
        sawBody.set("watched", "1");
        enqueueMoviePlaceWrite(function () {
          return fetch(ajax, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
            body: sawBody.toString()
          }).then(function (res) { return res.json(); }).then(function (data) {
            if (!data || !data.success) {
              if (window.abhSetIconActive) window.abhSetIconActive(movieOpen, false);
              else movieOpen.classList.remove("abh-icon-btn-active");
              if (journal) syncMovieJournalShelf(journal);
              return;
            }
            var item = data.data && data.data.item ? data.data.item : null;
            var id = item && (item.entry_id || item.id) ? String(item.entry_id || item.id) : "";
            if (id && form) form.setAttribute("data-entry-id", id);
            dropFromPicks((form && form.getAttribute("data-tmdb-id")) || pageTmdb);
            if (journal) syncMovieJournalShelf(journal);
            if (typeof window.abhApplyLibrarySave === "function") {
              window.abhApplyLibrarySave(data.data);
            } else if (typeof window.abhPaintNextUpModal === "function" && data.data && data.data.nextup_html != null) {
              window.abhPaintNextUpModal(data.data.nextup_html);
            } else if (typeof window.abhPaintNextUpDock === "function") {
              window.abhPaintNextUpDock();
            }
          }).catch(function () {
            if (window.abhSetIconActive) window.abhSetIconActive(movieOpen, false);
            else movieOpen.classList.remove("abh-icon-btn-active");
            if (journal) syncMovieJournalShelf(journal);
          });
        });
      }
      return;
    }
    var movieCancel = e.target.closest(".movie-page-hero-journal-cancel");
    if (movieCancel) {
      e.preventDefault();
      if (inplaceState) {
        cancelJournalInplace();
        return;
      }
      var cancelWrap = movieCancel.closest(".movie-page-hero-journal") || movieJournalRoot();
      discardEmptyJournalDraft(journalSheetForm(), cancelWrap);
      setMovieJournalEditing(false);
      return;
    }
    var movieUnqueue = e.target.closest(".movie-page-hero-journal-queue[data-entry-id], .movie-page-hero-journal-someday.abh-icon-btn-active[data-entry-id], .movie-page-hero-journal-remove[data-entry-id]");
    if (movieUnqueue) {
      e.preventDefault();
      if (movieUnqueue.disabled) return;
      if (movieUnqueue.getAttribute("data-confirm-delete") === "1" && !window.confirm("Remove this movie from your library?")) return;
      movieUnqueue.disabled = true;
      var drop = new URLSearchParams();
      drop.set("nonce", nonce);
      drop.set("action", "abh_remove_from_library");
      drop.set("entry_id", movieUnqueue.getAttribute("data-entry-id") || "");
      if (movieUnqueue.getAttribute("data-someday") === "1" || movieUnqueue.classList.contains("movie-page-hero-journal-someday") || movieUnqueue.classList.contains("movie-page-hero-journal-remove")) {
        drop.set("someday", "1");
      } else {
        drop.set("unqueue", "1");
      }
      enqueueMoviePlaceWrite(function () {
        return fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: drop.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            movieUnqueue.disabled = false;
            return;
          }
          window.location.reload();
        }).catch(function () {
          movieUnqueue.disabled = false;
        });
      });
      return;
    }
    var movieUnsaw = e.target.closest(".movie-page-hero-journal-saw[data-entry-id]");
    if (movieUnsaw) {
      e.preventDefault();
      if (movieUnsaw.disabled) return;
      pendingBtn = movieUnsaw;
      if (dialog) {
        dialog.hidden = false;
        var unsawCancel = dialog.querySelector(".abh-confirm-cancel");
        if (unsawCancel) unsawCancel.focus();
      } else if (window.confirm("Clear this journal? Notes, Next Up, and Saw it will be removed.")) {
        runRemove(movieUnsaw);
      }
      return;
    }
    var movieQuick = e.target.closest(".movie-page-hero-quick .abh-mystuff-queue, .movie-page-hero-quick .abh-taste-someday, .movie-page-hero-journal-place .abh-mystuff-queue, .movie-page-hero-journal-place .abh-taste-someday, .movie-page-hero-journal-place .movie-page-hero-journal-someday:not(.abh-icon-btn-active), .movie-page-hero-journal-place .abh-mystuff-mark-watch");
    if (movieQuick) {
      e.preventDefault();
      if (movieQuick.disabled || movieQuick.classList.contains("abh-icon-btn-locked") || movieQuick.getAttribute("aria-disabled") === "true") return;
      var isSomedayQuick = movieQuick.classList.contains("abh-taste-someday") || movieQuick.classList.contains("movie-page-hero-journal-someday");
      if (isSomedayQuick) {
        var placeNow = movieQuick.closest(".movie-page-hero-journal-place");
        var sawOn = !!(placeNow && placeNow.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active, .abh-heart-watched.abh-icon-btn-active"));
        if (sawOn) return;
      }
      // Active Next Up again: confirm before unqueue. No other status change.
      if (movieQuick.classList.contains("abh-mystuff-queue") && movieQuick.getAttribute("data-queued") === "0") {
        if (!window.abhConfirmLeaveNextUp(null, movieQuick)) return;
      }
      // Legacy mark-watch Saw it toggle: unmark → Someday confirm.
      if (movieQuick.classList.contains("abh-mystuff-mark-watch")) {
        if (movieQuick.getAttribute("data-watched") === "0") {
          if (!window.abhConfirmWatchedToSomeday()) return;
        }
      }
      movieQuick.disabled = true;
      var dropConjure = false;
      var previewStack = null;
      var quickTmdb = movieQuick.getAttribute("data-tmdb") || pageTmdb || "";
      var body = new URLSearchParams();
      body.set("nonce", nonce);
      body.set("tmdb_id", quickTmdb);
      body.set("path", window.location.pathname);
      var quickForm = journalSheetForm();
      body.set("entry_id", movieQuick.getAttribute("data-entry-id") || (quickForm && quickForm.getAttribute("data-entry-id")) || "");
      if (movieQuick.classList.contains("abh-mystuff-mark-watch")) {
        body.set("action", "abh_library_mark_watch");
        body.set("watched", movieQuick.getAttribute("data-watched") === "0" ? "0" : "1");
        // Keep Next Up when marking Saw it; Put back clears the queue.
      } else {
        body.set("action", "abh_save_library");
        if (isSomedayQuick) {
          body.set("watched", "0");
          body.set("queued", "0");
          // Keep notes, rating, and scheduled dates across Saw it → Someday;
          // past watch dates clear. Clear still sends clear_journal.
          if (typeof window.abhRememberSomedayPills === "function") {
            var harvested = Array.prototype.map.call(
              document.querySelectorAll(".abh-movie-vibes .abh-conjure-pill"),
              function (el) {
                return {
                  id: el.getAttribute("data-mood") || el.getAttribute("data-value") || "",
                  label: (el.textContent || "").trim(),
                  from: el.getAttribute("data-from") || ""
                };
              }
            ).filter(function (p) { return p.id; });
            if (harvested.length) {
              window.abhRememberSomedayPills({
                on_someday: true,
                watched: false,
                queued: false,
                movie_post_id: pageMovieId || (harvested[0] && harvested[0].from) || "",
                conjure_pills: harvested
              });
            }
          }
          var placeNowUi = movieQuick.closest(".movie-page-hero-journal-place") || moviePlaceRoot();
          var queueNow = placeNowUi && placeNowUi.querySelector(".abh-mystuff-queue");
          if (queueNow) {
            if (window.abhSetIconActive) window.abhSetIconActive(queueNow, false);
            else {
              queueNow.classList.remove("abh-icon-btn-active");
              queueNow.setAttribute("aria-pressed", "false");
            }
          }
          if (placeNowUi) syncPlaceSomedayButton(placeNowUi, true);
          var journalNow = movieJournalRoot();
          if (journalNow) syncMovieJournalShelf(journalNow);
          if (typeof window.abhPreviewSomedayAdd === "function") {
            previewStack = window.abhPreviewSomedayAdd();
          }
        } else if (movieQuick.classList.contains("abh-mystuff-queue")) {
          var wantQueue = movieQuick.getAttribute("data-queued") !== "0";
          body.set("queued", wantQueue ? "1" : "0");
          if (wantQueue) {
            dropConjure = true;
            // Saw it → watched; Someday → someday; else catalog (search / film page).
            var placeQueue = movieQuick.closest(".movie-page-hero-journal-place");
            var sawQueued = !!(placeQueue && placeQueue.querySelector(".movie-page-hero-journal-open.abh-icon-btn-active, .abh-heart-watched.abh-icon-btn-active"));
            var somedayQueued = !!(placeQueue && placeQueue.querySelector(".abh-taste-someday.abh-icon-btn-active, .movie-page-hero-journal-someday.abh-icon-btn-active"));
            if (sawQueued) {
              body.set("watched", "1");
              body.set("queue_origin", "watched");
              movieQuick.setAttribute("data-put-back", "watched");
              if (placeQueue) placeQueue.setAttribute("data-put-back", "watched");
            } else if (somedayQueued) {
              body.set("watched", "0");
              body.set("queue_origin", "someday");
              movieQuick.setAttribute("data-put-back", "someday");
              if (placeQueue) placeQueue.setAttribute("data-put-back", "someday");
            } else {
              body.set("queue_origin", "catalog");
              movieQuick.setAttribute("data-put-back", "catalog");
              if (placeQueue) placeQueue.setAttribute("data-put-back", "catalog");
            }
          }
        }
      }
      enqueueMoviePlaceWrite(function () {
        return fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: body.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            if (window.abhClearIconBusy) window.abhClearIconBusy(movieQuick);
            else movieQuick.disabled = false;
            if (previewStack != null && typeof window.abhSyncConjureStack === "function") {
              window.abhSyncConjureStack(previewStack);
            }
            return;
          }
          if (data.data && data.data.queue_full) {
            if (window.abhClearIconBusy) window.abhClearIconBusy(movieQuick);
            else movieQuick.disabled = false;
            if (previewStack != null && typeof window.abhSyncConjureStack === "function") {
              window.abhSyncConjureStack(previewStack);
            }
            if (window.abhOpenQueueFull) {
              var quickPending = { from: movieQuick };
              if (body.get("queue_origin")) quickPending.queue_origin = body.get("queue_origin");
              if (body.get("watched") != null) quickPending.watched = body.get("watched");
              window.abhOpenQueueFull(data.data.items || [], quickTmdb, function () {
                window.location.reload();
              }, quickPending);
            }
            return;
          }
          if (dropConjure && typeof window.abhDropConjureFilm === "function") {
            window.abhDropConjureFilm(pageMovieId, quickTmdb);
          }
          dropFromPicks(quickTmdb);
          var quickItem = data.data && data.data.item ? data.data.item : null;
          setLibraryState(true, quickItem && quickItem.entry_url ? quickItem.entry_url : "", quickItem && quickItem.queued);
          var queueOnlyQuick = movieQuick.classList.contains("abh-mystuff-queue");
          // Queue toggles stay on the movie page — a reload after Add races Remove
          // from the Next Up modal and can leave the icon stuck disabled.
          if (typeof window.abhApplyLibrarySave === "function") {
            window.abhApplyLibrarySave(data.data, queueOnlyQuick ? null : function () { window.location.reload(); });
          } else if (!queueOnlyQuick) {
            window.location.reload();
          }
          if (window.abhClearIconBusy) window.abhClearIconBusy(movieQuick);
          else movieQuick.disabled = false;
        }).catch(function () {
          if (window.abhClearIconBusy) window.abhClearIconBusy(movieQuick);
          else movieQuick.disabled = false;
          if (previewStack != null && typeof window.abhSyncConjureStack === "function") {
            window.abhSyncConjureStack(previewStack);
          }
        });
      });
      return;
    }
    var addBtn = e.target.closest(".abh-library-add");
    if (addBtn) {
      e.preventDefault();
      if (addBtn.disabled) return;
      addBtn.disabled = true;
      var body = new URLSearchParams();
      body.set("action", "abh_save_library");
      body.set("nonce", nonce);
      body.set("path", window.location.pathname);
      if (pageTmdb) body.set("tmdb_id", pageTmdb);
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: body.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        addBtn.disabled = false;
        if (!data || !data.success) return;
        dropFromPicks(pageTmdb);
        if (data.data && data.data.queue_full) {
          if (window.abhOpenQueueFull) {
            window.abhOpenQueueFull(data.data.items || [], pageTmdb, function () {
              if (document.body.classList.contains("single-movie") && libraryUrl) {
                window.location.href = libraryUrl;
              }
            }, { from: addBtn });
          }
          return;
        }
        if (typeof window.abhDropConjureFilm === "function") {
          window.abhDropConjureFilm(pageMovieId, pageTmdb);
        }
        if (document.body.classList.contains("single-movie") && libraryUrl) {
          if (typeof window.abhApplyLibrarySave === "function") {
            window.abhApplyLibrarySave(data.data, function () { window.location.href = libraryUrl; });
          } else {
            window.location.href = libraryUrl;
          }
          return;
        }
        if (typeof window.abhApplyLibrarySave === "function") window.abhApplyLibrarySave(data.data);
        var item = data.data && data.data.item ? data.data.item : null;
        setLibraryState(true, item && item.entry_url ? item.entry_url : "", item && item.queued);
        focusVisitLibrary();
      }).catch(function () {
        addBtn.disabled = false;
      });
      return;
    }
    var heartBtn = e.target.closest(".abh-heart-watched");
    if (heartBtn) {
      e.preventDefault();
      if (heartBtn.disabled) return;
      var moviePlace = heartBtn.closest(".movie-page-hero-journal-place");
      var movieJournal = heartBtn.closest(".movie-page-hero-journal") || (moviePlace ? movieJournalRoot() : null);
      var iconRoot = moviePlace || movieJournal;
      var turningOn = !heartBtn.classList.contains("abh-icon-btn-active");
      if (window.abhConfirmShelfMove) {
        var fromH = window.abhReadTileState(heartBtn);
        if (turningOn) {
          var toH = { inLibrary: true, queued: fromH.queued, watched: true, loved: true };
          if (!window.abhConfirmShelfMove(fromH, toH)) return;
        }
      }
      if (movieJournal && !turningOn) {
        if (window.abhSetIconActive) window.abhSetIconActive(heartBtn, false);
        else heartBtn.classList.remove("abh-icon-btn-active");
      }
      if (movieJournal && turningOn) {
        if (window.abhSetIconActive) window.abhSetIconActive(heartBtn, true);
        else heartBtn.classList.add("abh-icon-btn-active");
        var sawNow = iconRoot ? iconRoot.querySelector(".movie-page-hero-journal-open") : null;
        var becomingSaw = !!(sawNow && !sawNow.classList.contains("abh-icon-btn-active"));
        if (sawNow) {
          if (window.abhSetIconActive) window.abhSetIconActive(sawNow, true);
          else sawNow.classList.add("abh-icon-btn-active");
        }
        // Keep Next Up when loving; Put back clears the queue.
        syncPlaceSomedayButton(iconRoot, false);
        syncMovieJournalShelf(movieJournal);
        var formNow = journalSheetForm();
        if (formNow) {
          var logNow = journalLogList(formNow);
          if ((parseInt(formNow.getAttribute("data-entry-id"), 10) || 0) < 1 && logNow && !logNow.children.length) {
            fillJournal(null, "add");
          }
          setJournalWatched(formNow, true);
          setJournalSawItManual(formNow, true);
          syncWatchedFields(formNow);
        }
        // Loved it also marks Saw it — open Add watch the same way the eye does.
        if (becomingSaw) openMovieAddWatchForm();
        formNow = journalSheetForm();
        if (formNow) setJournalSawItManual(formNow, true);
      }
      heartBtn.disabled = true;
      var heartBody = new URLSearchParams();
      heartBody.set("action", "abh_library_toggle_love");
      heartBody.set("nonce", nonce);
      heartBody.set("entry_id", heartBtn.getAttribute("data-entry-id") || "");
      heartBody.set("tmdb_id", heartBtn.getAttribute("data-tmdb") || "");
      enqueueMoviePlaceWrite(function () {
        return fetch(ajax, {
          method: "POST",
          credentials: "same-origin",
          headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
          body: heartBody.toString()
        }).then(function (res) { return res.json(); }).then(function (data) {
          if (!data || !data.success) {
            if (window.abhClearIconBusy) window.abhClearIconBusy(heartBtn);
            else heartBtn.disabled = false;
            return;
          }
          var loved = !!(data.data && data.data.loved);
          var item = data.data && data.data.item ? data.data.item : null;
          var id = item && (item.entry_id || item.id) ? String(item.entry_id || item.id) : "";
          if (id) heartBtn.setAttribute("data-entry-id", id);
          if (window.abhSetIconActive) window.abhSetIconActive(heartBtn, loved);
          else heartBtn.classList.toggle("abh-icon-btn-active", loved);
          heartBtn.setAttribute("aria-label", "Saw it, loved it!");
          var tip = heartBtn.querySelector(".abh-icon-tip");
          if (tip) tip.textContent = "Saw it, loved it!";
          if (loved) dropFromPicks(heartBtn.getAttribute("data-tmdb") || pageTmdb);
          if (heartBtn.closest(".abh-taste-tile")) return;
          if (movieJournal) {
            var saw = iconRoot ? iconRoot.querySelector(".movie-page-hero-journal-open") : null;
            if (loved && saw) {
              if (window.abhSetIconActive) window.abhSetIconActive(saw, true);
              else saw.classList.add("abh-icon-btn-active");
            }
            if (window.abhSetIconActive) window.abhSetIconActive(heartBtn, loved);
            else heartBtn.classList.toggle("abh-icon-btn-active", loved);
            if (loved) {
              syncPlaceSomedayButton(iconRoot, false);
            }
            var form = journalSheetForm();
            if (form) {
              if (id) form.setAttribute("data-entry-id", id);
              if (loved) {
                setJournalWatched(form, true);
                setJournalSawItManual(form, true);
                syncWatchedFields(form);
              }
            }
            syncMovieJournalShelf(movieJournal);
            if (typeof window.abhApplyLibrarySave === "function") {
              window.abhApplyLibrarySave(data.data);
            } else if (loved && typeof window.abhPaintNextUpModal === "function" && data.data && data.data.nextup_html != null) {
              window.abhPaintNextUpModal(data.data.nextup_html);
            } else if (loved && typeof window.abhPaintNextUpDock === "function") {
              window.abhPaintNextUpDock();
            }
            if (window.abhClearIconBusy) window.abhClearIconBusy(heartBtn);
            return;
          }
          window.location.reload();
        }).catch(function () {
          if (window.abhClearIconBusy) window.abhClearIconBusy(heartBtn);
          else heartBtn.disabled = false;
        });
      });
      return;
    }
    var editBtn = e.target.closest(".abh-library-edit");
    if (!editBtn) return;
    e.preventDefault();
    var entryId = editBtn.getAttribute("data-entry-id") || "";
    if (!entryId) {
      var editMatch = window.location.pathname.match(/\/entry\/(\d+)/);
      if (editMatch) entryId = editMatch[1];
    }
    openEntryJournal(entryId);
  });

  // Opens the journal of a saved film from the entry itself, so notes, viewings
  // and the watched status come from the server rather than from the page.
  window.abhOpenLibraryJournal = function (entryId, hint) {
    openEntryJournal(entryId, hint);
  };

  function openEntryJournal(entryId, hint) {
    if (hint && (hint.title || hint.year)) paintJournalFilmTitle(hint);
    if (!entryId) {
      openJournal("edit", hint || null);
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "abh_library_entry");
    body.set("nonce", nonce);
    body.set("entry_id", entryId);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      var item = data && data.success && data.data ? data.data.item : null;
      openJournal("edit", item || { entry_id: parseInt(entryId, 10) || 0 });
    }).catch(function () {
      openJournal("edit", { entry_id: parseInt(entryId, 10) || 0 });
    });
  }

  if (document.body.classList.contains("single-movie")) {
    var body = new URLSearchParams();
    body.set("action", "abh_library_status");
    body.set("nonce", nonce);
    body.set("path", window.location.pathname);
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      var payload = data && data.success && data.data ? data.data : null;
      var inLibrary = !!(payload && payload.in_library);
      setLibraryState(
        inLibrary,
        payload && payload.entry_url ? payload.entry_url : "",
        payload && payload.queued
      );
      if (inLibrary) focusVisitLibrary();
      else focusAddToLibrary();
    }).catch(function () {
      setLibraryState(false);
      focusAddToLibrary();
    });
  }

  function closeConfirm() {
    if (dialog) dialog.hidden = true;
    if (pendingBtn) pendingBtn.disabled = false;
    pendingBtn = null;
  }

  function runRemove(btn) {
    btn.disabled = true;
    if (btn.classList.contains("movie-page-hero-journal-saw")) {
      var unsaw = new URLSearchParams();
      unsaw.set("nonce", nonce);
      unsaw.set("action", "abh_library_mark_watch");
      unsaw.set("entry_id", btn.getAttribute("data-entry-id") || "");
      unsaw.set("tmdb_id", btn.getAttribute("data-tmdb") || pageTmdb || "");
      unsaw.set("watched", "0");
      unsaw.set("queued", "0");
      unsaw.set("clear_journal", "1");
      fetch(ajax, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
        body: unsaw.toString()
      }).then(function (res) { return res.json(); }).then(function (data) {
        if (!data || !data.success) {
          btn.disabled = false;
          closeConfirm();
          return;
        }
        window.location.reload();
      }).catch(function () {
        btn.disabled = false;
        closeConfirm();
      });
      return;
    }
    var body = new URLSearchParams();
    body.set("action", "abh_remove_from_library");
    body.set("nonce", nonce);
    body.set("path", window.location.pathname);
    if (btn.getAttribute("data-entry-id")) {
      body.set("entry_id", btn.getAttribute("data-entry-id"));
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (res) { return res.json(); }).then(function (data) {
      if (!data || !data.success) {
        btn.disabled = false;
        closeConfirm();
        return;
      }
      if (window.location.pathname.indexOf("/library/entry/") === 0) {
        var back = new URL("/library/", window.location.origin);
        back.search = window.location.search;
        window.location.href = back.toString();
        return;
      }
      if (document.body.classList.contains("single-movie")) {
        window.location.reload();
        return;
      }
      closeConfirm();
      setLibraryState(false);
      btn.disabled = false;
      focusAddToLibrary();
    }).catch(function () {
      btn.disabled = false;
      closeConfirm();
    });
  }

  if (dialog) {
    dialog.addEventListener("click", function (e) {
      if (e.target === dialog || e.target.closest(".abh-confirm-cancel")) {
        e.preventDefault();
        closeConfirm();
      }
    });
    var ok = dialog.querySelector(".abh-confirm-ok");
    if (ok) {
      ok.addEventListener("click", function (e) {
        e.preventDefault();
        if (pendingBtn) runRemove(pendingBtn);
      });
    }
  }
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape") return;
    if (dialog && !dialog.hidden) closeConfirm();
    if (journalModal && !journalModal.hidden) closeJournal();
  });
  document.addEventListener("click", function (e) {
    var btn = e.target.closest(".abh-remove-library");
    if (!btn) return;
    e.preventDefault();
    if (btn.disabled) return;
    pendingBtn = btn;
    if (dialog) {
      dialog.hidden = false;
      var cancel = dialog.querySelector(".abh-confirm-cancel");
      if (cancel) cancel.focus();
    } else if (window.confirm("Clear this journal? Notes, Next Up, and Saw it will be removed.")) {
      runRemove(btn);
    }
  });
});
</script>
	<?php
}, 99 );

add_filter( "registration_redirect", function () {
	return home_url( '/' );
} );

add_action( "register_form", function () {
	if ( empty( $_REQUEST["redirect_to"] ) ) {
		return;
	}
	echo '<input type="hidden" name="redirect_to" value="' . esc_attr( wp_unslash( $_REQUEST["redirect_to"] ) ) . '" />';
} );

add_action( "wp_footer", function () {
	if ( is_user_logged_in() || is_admin() ) {
		return;
	}
	$home     = home_url( "/" );
	$login    = wp_login_url( $home );
	$register = get_permalink( 2112 );
	$register = $register ? $register : wp_registration_url();
	$google = function_exists( "abh_google_button" ) ? abh_google_button( $home ) : "";
	if ( function_exists( 'abh_library_icon_css' ) ) {
		echo '<style id="abh-guest-icon-css">' . abh_library_icon_css() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			. 'html.abh-touch-guest .abh-icon-btn.abh-login-gate .abh-icon-tip{opacity:0!important;visibility:hidden!important;pointer-events:none!important;}'
			. 'html.abh-touch-guest .abh-icon-btn.abh-login-gate.is-tip-armed .abh-icon-tip{opacity:1!important;visibility:visible!important;transform:translate(-50%,0);pointer-events:none;white-space:nowrap;max-width:min(16rem,70vw);text-align:center;}'
			. '#abh-login-prompt.abh-confirm{z-index:100110;}'
			. '</style>';
	}
	$title    = "Save to your library";
	$copy     = "Build your personal library with notes and viewing dates.";
	if ( is_singular( "movie" ) && function_exists( "abh_movie_cf" ) ) {
		$name = abh_movie_cf( "movie_name" );
		if ( $name !== "" ) {
			$copy = sprintf( "Save %s to your library with notes and viewing dates.", $name );
		}
	}
	?>
<div id="abh-login-prompt" class="abh-confirm" hidden>
  <div class="abh-confirm-card abh-login-card" role="dialog" aria-modal="true" aria-labelledby="abh-login-title">
    <button type="button" class="abh-confirm-close" aria-label="Close">&times;</button>
    <p class="abh-login-title" id="abh-login-title"><?php echo esc_html( $title ); ?></p>
    <p class="abh-login-copy"><?php echo esc_html( $copy ); ?></p>
    <?php if ( $google !== "" ) : ?>
    <div class="abh-login-social"><?php echo $google; ?></div>
    <p class="abh-login-divider">or</p>
    <?php endif; ?>
    <p class="abh-login-links">
      <a href="<?php echo esc_url( $login ); ?>">Sign in with email</a>
      <a href="<?php echo esc_url( $register ); ?>">Join free</a>
    </p>
  </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", function () {
  var prompt = document.getElementById("abh-login-prompt");
  if (!prompt) return;
  function closePrompt() {
    prompt.hidden = true;
    document.body.style.overflow = "";
  }
  var titleEl = document.getElementById("abh-login-title");
  var copyEl = prompt.querySelector(".abh-login-copy");
  var origTitle = titleEl ? titleEl.textContent : "";
  var origCopy = copyEl ? copyEl.textContent : "";
  function openPrompt(e) {
    if (e) e.preventDefault();
    var gate = e && e.target && e.target.closest ? e.target.closest(".abh-login-gate") : null;
    if (titleEl) titleEl.textContent = (gate && gate.getAttribute("data-login-title")) || origTitle;
    if (copyEl) copyEl.textContent = (gate && gate.getAttribute("data-login-copy")) || origCopy;
    prompt.hidden = false;
    document.body.style.overflow = "hidden";
  }
  function isLibraryGate(el) {
    if (!el || !el.closest) return false;
    if (el.closest(".abh-library-login")) return true;
    if (el.closest(".abh-login-gate")) return true;
    if (el.closest("form.library-search")) return true;
    if (el.id === "library-search") return true;
    return false;
  }
  function isCoarsePointer() {
    return window.matchMedia && (window.matchMedia("(hover: none)").matches || window.matchMedia("(pointer: coarse)").matches);
  }
  function markTouchGuest() {
    document.documentElement.classList.add("abh-touch-guest");
  }
  if (isCoarsePointer()) markTouchGuest();
  document.addEventListener("pointerdown", function (e) {
    if (e.pointerType === "touch") markTouchGuest();
  }, true);
  function journalGate(el) {
    return el && el.closest ? el.closest(".abh-icon-btn.abh-login-gate") : null;
  }
  var armedGate = null;
  var armedAt = 0;
  function disarmGate() {
    if (armedGate) {
      armedGate.classList.remove("is-tip-armed");
      armedGate = null;
    }
    armedAt = 0;
  }
  function armGate(journal) {
    if (!journal) return;
    if (armedGate === journal) return;
    if (armedGate) armedGate.classList.remove("is-tip-armed");
    armedGate = journal;
    journal.classList.add("is-tip-armed");
    armedAt = Date.now();
  }
  function onJournalArm(e) {
    if (!isCoarsePointer()) return;
    var journal = journalGate(e.target);
    if (journal) armGate(journal);
  }
  document.addEventListener("pointerdown", onJournalArm, true);
  document.addEventListener("click", function (e) {
    if (e.target === prompt || (e.target.closest && e.target.closest("#abh-login-prompt .abh-confirm-close"))) {
      e.preventDefault();
      closePrompt();
      return;
    }
    if (prompt.contains && prompt.contains(e.target)) return;
    var journal = journalGate(e.target);
    if (journal && isCoarsePointer()) {
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      if (armedGate === journal && armedAt && Date.now() - armedAt >= 400) {
        disarmGate();
        openPrompt({ target: journal, preventDefault: function () {} });
        return;
      }
      armGate(journal);
      return;
    }
    if (!journal) disarmGate();
    if (e.target.closest && (e.target.closest("#abh-conjure-dock") || e.target.closest("#abh-conjure-modal"))) {
      if (isLibraryGate(e.target)) {
        e.preventDefault();
        e.stopPropagation();
        if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
        openPrompt(e);
      }
      return;
    }
    if (isLibraryGate(e.target)) {
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      openPrompt(e);
    }
  }, true);
  document.addEventListener("submit", function (e) {
    if (isLibraryGate(e.target)) openPrompt(e);
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && !prompt.hidden) closePrompt();
  });
});
</script>
	<?php
}, 99 );


/* ── Someday Stack Conjure JS ── */
add_action( "wp_footer", function () {
	if ( is_admin() ) {
		return;
	}
	?>
<style id="abh-conjure-nextup-css">
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail{position:absolute;top:8px;left:8px;z-index:12;display:flex;align-items:center;justify-content:flex-start;width:auto;height:auto;margin:0;padding:4px 6px 4px 4px;border-radius:8px;background:rgba(16,26,32,.55);line-height:0;text-decoration:none;opacity:0;visibility:hidden;pointer-events:none;transition:opacity .18s ease,visibility .18s ease;}
.abh-conjure-results .movie-tile:hover .abh-library-tile-poster > a.abh-taste-avail,
.abh-conjure-results .movie-tile:focus-within .abh-library-tile-poster > a.abh-taste-avail,
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail:focus-within,
.abh-conjure-results .movie-tile.is-poster-peek .abh-library-tile-poster > a.abh-taste-avail{opacity:1;visibility:visible;pointer-events:auto;}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icons{margin:0;gap:.35rem;justify-content:flex-start;}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon{width:16px;height:16px;color:#e8eff4;filter:drop-shadow(0 1px 2px rgba(0,0,0,.8));}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:hover,
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:focus-visible{color:#F4C15A;}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon svg{width:16px;height:16px;}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon .abh-icon-tip{top:50%;left:calc(100% + 10px);bottom:auto;transform:translate(4px,-50%);}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon .abh-icon-tip::before{top:50%;left:0;right:auto;bottom:auto;margin:0 0 0 -5px;transform:translateY(-50%) rotate(45deg);border-right:0;border-bottom:0;border-left:1px solid rgba(244,193,90,.35);border-top:1px solid rgba(244,193,90,.35);}
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:hover .abh-icon-tip,
.abh-conjure-results .abh-library-tile-poster > a.abh-taste-avail .abh-avail-icon:focus-visible .abh-icon-tip{transform:translate(0,-50%);}
.abh-conjure-results .abh-taste-listing-cue{appearance:none;-webkit-appearance:none;position:absolute;top:8px;right:8px;left:auto;z-index:12;display:none;align-items:center;justify-content:center;box-sizing:border-box;min-width:26px;height:26px;margin:0;padding:0 6px 3px;border:0;border-radius:8px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 4px 12px rgba(0,0,0,.35);color:#e8eff4;font:inherit;font-size:1.35rem;font-weight:700;line-height:1;letter-spacing:.08em;text-decoration:none;text-shadow:none;cursor:pointer;}
.abh-conjure-results .movie-tile:hover .abh-taste-listing-cue,
.abh-conjure-results .movie-tile:focus-within .abh-taste-listing-cue,
.abh-conjure-results .movie-tile.is-poster-peek .abh-taste-listing-cue{display:flex;}
.abh-conjure-results .abh-taste-listing-cue:hover,
.abh-conjure-results .abh-taste-listing-cue:focus-visible{color:#F4C15A;outline:none;}
.abh-conjure-results .movie-tile:has(.abh-taste-trailer) .abh-syn-preview{opacity:0!important;visibility:hidden!important;}
.abh-conjure-results .movie-tile:has(.abh-taste-trailer):has(.abh-taste-listing-cue:hover) .abh-syn-preview,
.abh-conjure-results .movie-tile:has(.abh-taste-trailer):has(.abh-taste-listing-cue:focus-visible) .abh-syn-preview{opacity:1!important;visibility:visible!important;}
.abh-conjure-results .movie-tile:has(.abh-taste-listing-cue:hover) .abh-taste-trailer,
.abh-conjure-results .movie-tile:has(.abh-taste-listing-cue:focus-visible) .abh-taste-trailer{opacity:0;visibility:hidden;pointer-events:none;}
.abh-conjure-results .abh-shelf-mine{position:static;left:auto;right:auto;bottom:auto;z-index:1;display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:4px;width:100%;max-width:100%;margin:.35rem 0 0;padding:0;background:none;box-shadow:none;transform:none;pointer-events:auto;}
.abh-conjure-results .abh-shelf-mine-chip{display:inline-flex;align-items:center;gap:3px;height:16px;max-width:100%;padding:0 5px 0 3px;border-radius:4px;background:rgba(16,26,32,.92);box-shadow:0 1px 3px rgba(0,0,0,.4);color:#eef4f8;}
.abh-conjure-results .abh-shelf-mine-logo{display:block;width:12px!important;height:12px!important;max-width:12px!important;max-height:12px!important;border-radius:2px;object-fit:contain;flex:0 0 12px;}
.abh-conjure-results .abh-shelf-mine-name{display:inline;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#eef4f8;font-size:9px;font-weight:700;letter-spacing:.02em;line-height:1;text-transform:uppercase;}
.abh-conjure-results .abh-library-tile-poster{margin-bottom:54px;}
.abh-conjure-results .abh-library-tile-poster > .abh-taste-actions{position:absolute;top:100%;left:0;right:0;bottom:auto;z-index:14;display:flex;flex-direction:row;flex-wrap:nowrap;align-items:center;justify-content:center;gap:2px;box-sizing:border-box;width:100%;max-width:214px;margin:-8px auto 0;padding:4px 8px;border-radius:999px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 6px 18px rgba(0,0,0,.4);translate:none;transform:none;opacity:1!important;visibility:visible!important;pointer-events:auto!important;}
.abh-conjure-results .movie-tile:hover .abh-library-tile-poster > .abh-taste-actions,
.abh-conjure-results .movie-tile:focus-within .abh-library-tile-poster > .abh-taste-actions,
.abh-conjure-results .movie-tile.is-poster-peek .abh-library-tile-poster > .abh-taste-actions{opacity:1;visibility:visible;pointer-events:auto!important;}
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn,
.abh-conjure-results .abh-conjure-act.abh-icon-btn,
.abh-conjure-results .abh-conjure-dim.abh-icon-btn{appearance:none;-webkit-appearance:none;position:relative;z-index:6;display:inline-flex;align-items:center;justify-content:center;flex:1 1 0;width:auto!important;max-width:48px;height:auto!important;aspect-ratio:1/1;min-width:0!important;margin:0;padding:0;border:0;border-radius:50%;background:transparent;color:#e8eff4;cursor:pointer;overflow:visible;box-shadow:none;transition:color .2s,transform .15s;touch-action:manipulation;pointer-events:auto;}
.abh-conjure-results .abh-conjure-dim.abh-icon-btn,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:not(.abh-icon-btn-active):not(.abh-conjure-nextup){opacity:.3;cursor:default;pointer-events:none;}
@keyframes abh-nextup-nudge{
  0%,72%,100%{color:#e8eff4;filter:drop-shadow(0 0 0 rgba(244,193,90,0));transform:scale(1);}
  80%{color:#F4C15A;filter:drop-shadow(0 0 8px rgba(244,193,90,.55));transform:scale(1.12);}
}
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:not(.abh-icon-btn-active){animation:abh-nextup-nudge 3.4s ease-in-out infinite;}
.abh-conjure-results .movie-tile:nth-child(2) .abh-conjure-nextup.abh-icon-btn:not(.abh-icon-btn-active){animation-delay:.28s;}
.abh-conjure-results .movie-tile:nth-child(3) .abh-conjure-nextup.abh-icon-btn:not(.abh-icon-btn-active){animation-delay:.56s;}
.abh-conjure-results .movie-tile:nth-child(4) .abh-conjure-nextup.abh-icon-btn:not(.abh-icon-btn-active){animation-delay:.84s;}
@media (prefers-reduced-motion:reduce){
  .abh-conjure-results .abh-conjure-nextup.abh-icon-btn{animation:none;}
}
.abh-conjure-results .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked,
.abh-conjure-results .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked:hover,
.abh-conjure-results .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked:focus-visible{cursor:default;transform:none;pointer-events:none;opacity:.4;}
.abh-conjure-results .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked.abh-icon-btn-active,
.abh-conjure-results .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked.abh-icon-btn-active:hover,
.abh-conjure-results .abh-taste-actions .abh-icon-btn.abh-icon-btn-locked.abh-icon-btn-active:focus-visible{color:#F4C15A!important;-webkit-text-fill-color:#F4C15A;opacity:1!important;transform:none;cursor:default;pointer-events:none;}
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:hover,
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:focus-visible,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:not(.abh-icon-btn-locked):hover,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:not(.abh-icon-btn-locked):focus-visible{background:transparent;color:#F4C15A;outline:none;transform:scale(1.08);animation:none;filter:none;}
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:hover svg,
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:focus-visible svg,
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:hover .abh-library-action-svg,
.abh-conjure-results .abh-conjure-nextup.abh-icon-btn:focus-visible .abh-library-action-svg,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:hover svg,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:focus-visible svg,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:hover .abh-library-action-svg,
.abh-conjure-results .abh-conjure-act.abh-icon-btn:focus-visible .abh-library-action-svg{color:#F4C15A;}
.abh-conjure-nextup:disabled{cursor:default;transform:none;}
.abh-conjure-results .abh-conjure-nextup svg,
.abh-conjure-results .abh-conjure-nextup .abh-library-action-svg,
.abh-conjure-results .abh-conjure-act svg,
.abh-conjure-results .abh-conjure-act .abh-library-action-svg,
.abh-conjure-results .abh-conjure-dim svg,
.abh-conjure-results .abh-conjure-dim .abh-library-action-svg{display:block;width:73%!important;height:auto!important;aspect-ratio:1/1;flex:0 0 auto!important;}
.abh-conjure-nextup .abh-icon-tip,.abh-conjure-someday .abh-icon-tip,.abh-conjure-act .abh-icon-tip{top:auto;bottom:calc(100% + 8px);transform:translate(-50%,4px);}
.abh-conjure-nextup .abh-icon-tip::before,.abh-conjure-someday .abh-icon-tip::before,.abh-conjure-act .abh-icon-tip::before{bottom:auto;top:100%;margin-bottom:0;margin-top:-5px;border-left:0;border-top:0;border-right:1px solid rgba(244,193,90,.35);border-bottom:1px solid rgba(244,193,90,.35);}
.abh-conjure-nextup:hover .abh-icon-tip,.abh-conjure-nextup:focus-visible .abh-icon-tip,
.abh-conjure-someday:hover .abh-icon-tip,.abh-conjure-someday:focus-visible .abh-icon-tip,
.abh-conjure-act:hover .abh-icon-tip,.abh-conjure-act:focus-visible .abh-icon-tip{transform:translate(-50%,0);}
</style>
<script>
window.abhConjureDeskStore = window.abhConjureDeskStore || (function () {
  var KEY = "abh_conjure_desk_v1";
  function stores() {
    var out = [];
    try { if (window.sessionStorage) out.push(window.sessionStorage); } catch (err) {}
    try { if (window.localStorage) out.push(window.localStorage); } catch (err) {}
    return out;
  }
  function sweep(store) {
    ["abh_picks_snap_v33", "abh_picks_snap_v34", "abh_picks_snap_v35", "abh_home_picks_snap_v5", "abh_collage_preview"].forEach(function (k) {
      try { store.removeItem(k); } catch (err) {}
    });
    try {
      for (var i = store.length - 1; i >= 0; i--) {
        var k = store.key(i);
        if (!k || k === KEY || k.indexOf("abh_") !== 0) continue;
        var v = store.getItem(k) || "";
        if (v.length > 8000) store.removeItem(k);
      }
    } catch (err) {}
  }
  function write(packed) {
    if (!packed) return null;
    var json = JSON.stringify(packed);
    var ok = false;
    stores().forEach(function (store) {
      try {
        store.setItem(KEY, json);
        ok = true;
      } catch (err) {
        sweep(store);
        try {
          store.setItem(KEY, json);
          ok = true;
        } catch (err2) {}
      }
    });
    return ok ? packed : null;
  }
  function read() {
    var list = stores();
    for (var i = 0; i < list.length; i++) {
      try {
        var snap = JSON.parse(list[i].getItem(KEY) || "");
        if (snap && snap.items && snap.items.length) return snap;
      } catch (err) {}
    }
    return null;
  }
  function clear() {
    stores().forEach(function (store) {
      try { store.removeItem(KEY); } catch (err) {}
    });
  }
  return { write: write, read: read, clear: clear };
})();
function abhConjureBind(wrap, opts) {
  if (!wrap) return null;
  if (wrap._abhConjure) return wrap._abhConjure;
  wrap.setAttribute("data-abh-bound", "1");
  opts = opts || {};
  var inModal = !!(wrap.closest && wrap.closest("#abh-conjure-modal"));
  var params = inModal ? new URLSearchParams("") : new URLSearchParams(window.location.search);
  var arrivalMood  = inModal ? (opts.mood || wrap.getAttribute("data-mood") || "") : (params.get("mood") || "");
  var arrivalLabel = inModal ? (opts.label || wrap.getAttribute("data-label") || "") : (params.get("label") || "");

  var ajax   = wrap.getAttribute("data-ajax") || wrap.dataset.ajax || "/wp-admin/admin-ajax.php";
  var nonce  = wrap.getAttribute("data-nonce") || wrap.dataset.nonce || "";
  var btn    = wrap.querySelector(".abh-conjure-btn");
  var clearBtn = wrap.querySelector(".abh-conjure-clear");
  var randomBtn = wrap.querySelector(".abh-conjure-random");
  var results = wrap.querySelector(".abh-conjure-results");
  if (inModal && results && results.parentNode) {
    (function () {
      var nav = document.createElement("div");
      nav.className = "abh-conjure-nav";
      nav.hidden = true;
      var countEl = document.createElement("span");
      countEl.className = "abh-conjure-count";
      countEl.setAttribute("aria-live", "polite");
      var rowEl = document.createElement("div");
      rowEl.className = "abh-conjure-nav-row";
      var prevBtn = document.createElement("button");
      prevBtn.type = "button";
      prevBtn.className = "abh-conjure-prev";
      prevBtn.setAttribute("aria-label", "Previous");
      prevBtn.innerHTML = '<span class="abh-conjure-nav-word">Previous</span>';
      var dotsEl = document.createElement("div");
      dotsEl.className = "abh-conjure-dots";
      dotsEl.setAttribute("aria-label", "Card position");
      var nextBtn = document.createElement("button");
      nextBtn.type = "button";
      nextBtn.className = "abh-conjure-next-btn";
      nextBtn.setAttribute("aria-label", "Next");
      nextBtn.innerHTML = '<span class="abh-conjure-nav-word">Next</span>';
      rowEl.appendChild(prevBtn);
      rowEl.appendChild(dotsEl);
      rowEl.appendChild(nextBtn);
      nav.appendChild(countEl);
      nav.appendChild(rowEl);
      var actions = wrap.querySelector(".abh-conjure-desk-actions");
      var slot = actions ? actions.querySelector(".abh-conjure-nav") : null;
      if (slot && slot.parentNode) {
        slot.parentNode.replaceChild(nav, slot);
      } else if (actions) {
        actions.appendChild(nav);
      } else {
        results.parentNode.insertBefore(nav, results.nextSibling);
      }
      var mq = window.matchMedia ? window.matchMedia("(max-width:768px)") : null;
      var timer = null;
      function tiles() { return results.querySelectorAll(".movie-tile:not(.is-leaving)"); }
      function activeIndex() {
        var list = tiles();
        var mid = results.getBoundingClientRect().left + results.clientWidth / 2;
        var best = 0, bd = 1e9;
        Array.prototype.forEach.call(list, function (t, i) {
          var r = t.getBoundingClientRect();
          var d = Math.abs(r.left + r.width / 2 - mid);
          if (d < bd) { bd = d; best = i; }
        });
        return best;
      }
      function go(dir) {
        var list = tiles();
        var n = list.length;
        if (n < 2) return;
        var a = activeIndex();
        var next = Math.max(0, Math.min(n - 1, a + dir));
        if (next === a) return;
        var cur = list[next];
        if (cur && cur.scrollIntoView) cur.scrollIntoView({ behavior: "smooth", inline: "center", block: "nearest" });
      }
      prevBtn.addEventListener("click", function () { go(-1); });
      nextBtn.addEventListener("click", function () { go(1); });
      function sync() {
        var list = tiles();
        var n = list.length;
        nav.hidden = n < 2;
        dotsEl.hidden = n < 2;
        if (dotsEl.children.length !== n) {
          dotsEl.innerHTML = "";
          var i;
          for (i = 0; i < n; i++) {
            (function (idx) {
              var d = document.createElement("button");
              d.type = "button";
              d.className = "dot";
              d.setAttribute("aria-label", "Film " + (idx + 1) + " of " + n);
              d.addEventListener("click", function () {
                var cur = tiles()[idx];
                if (cur && cur.scrollIntoView) cur.scrollIntoView({ behavior: "smooth", inline: "center", block: "nearest" });
              });
              dotsEl.appendChild(d);
            })(i);
          }
        }
        var a = activeIndex();
        Array.prototype.forEach.call(dotsEl.children, function (d, idx) {
          d.classList.toggle("active", idx === a);
          if (idx === a) d.setAttribute("aria-current", "true"); else d.removeAttribute("aria-current");
        });
        countEl.textContent = (n && mq && mq.matches) ? (a + 1) + " of " + n : "";
        prevBtn.disabled = n < 2 || a < 1;
        nextBtn.disabled = n < 2 || a >= n - 1;
      }
      results.addEventListener("scroll", function () {
        clearTimeout(timer);
        timer = setTimeout(sync, 80);
      }, { passive: true });
      window.addEventListener("resize", sync);
      if (window.MutationObserver) {
        new MutationObserver(function (muts) {
          if (muts.some(function (m) { return m.addedNodes && m.addedNodes.length; })) {
            results.style.scrollBehavior = "auto";
            results.scrollLeft = 0;
            results.style.scrollBehavior = "";
          }
          sync();
        }).observe(results, { childList: true });
      }
    })();
  }
  var selected = { moods: [] };
  // True after dice until the member hand-edits pills; tells the server to
  // pad to four from Someday (/ Saw it), never the catalog.
  var fromRandom = false;
  var pinFrom = ((inModal ? (opts.from || wrap.getAttribute("data-from")) : params.get("from")) || "").replace(/\D/g, "");
  var hintPinFrom = "";
  var hintPinMoods = [];
  var appliedHints = false;
  wrap._abhStreamScope = wrap._abhStreamScope || {};

  function includeOn(el) {
    return !!(el && el.getAttribute("aria-pressed") === "true");
  }
  function setInclude(el, on) {
    if (!el) return;
    el.setAttribute("aria-pressed", on ? "true" : "false");
  }
  function paintInclude(opt) {
    if (!opt) return;
    opt.classList.toggle("is-current", includeOn(opt));
  }
  function setOption(opt, on) {
    if (!opt) return;
    setInclude(opt, !!on);
    paintInclude(opt);
  }

  function scopeParams() {
    var s = wrap._abhStreamScope || {};
    var out = "";
    if (s.from_streaming) out += "&from_streaming=1";
    if (s.stream) out += "&stream=" + encodeURIComponent(s.stream);
    if (s.svc) out += "&svc=" + encodeURIComponent(s.svc);
    if (s.exclusive) out += "&exclusive=1";
    var avail = [];
    wrap.querySelectorAll(".abh-conjure-scope-btn[aria-pressed='true']").forEach(function (bit) {
      var key = bit.getAttribute("data-avail") || "";
      if (key) avail.push(key);
    });
    if (avail.length) out += "&avail=" + encodeURIComponent(avail.join(","));
    var seen = wrap.querySelector(".abh-conjure-seen");
    if (includeOn(seen)) out += "&seen=1";
    var stack = wrap.querySelector(".abh-conjure-stack");
    if (stack) out += includeOn(stack) ? "&someday=1" : "&someday=0";
    var featuredBox = wrap.querySelector(".abh-conjure-featured");
    if (featuredBox) out += includeOn(featuredBox) ? "&featured=1" : "&featured=0";
    if (featureReady("tone")) {
      var tone = toneValue();
      if (tone !== 50) out += "&tone=" + encodeURIComponent(String(tone));
    }
    if (featureReady("scare")) {
      var scare = scareValue();
      if (scare !== 50) out += "&scare=" + encodeURIComponent(String(scare));
    }
    var span = yearSpan();
    var yf = yearFromValue();
    var yt = yearToValue();
    if (featureReady("years") && (yf !== span.min || yt !== span.max)) {
      out += "&year_from=" + encodeURIComponent(String(yf));
      out += "&year_to=" + encodeURIComponent(String(yt));
    }
    return out;
  }

  function sliderValue(sel) {
    var el = wrap.querySelector(sel);
    if (!el) return 50;
    var n = parseInt(el.value, 10);
    if (isNaN(n)) return 50;
    return Math.max(0, Math.min(100, n));
  }

  function paintSlider(el) {
    if (!el) return;
    var n = parseInt(el.value, 10);
    if (isNaN(n)) n = 50;
    n = Math.max(0, Math.min(100, n));
    el.style.setProperty("--p", n + "%");
    syncSliderReset();
  }

  function setSlider(sel, n) {
    var el = wrap.querySelector(sel);
    if (!el) return;
    n = parseInt(n, 10);
    if (isNaN(n)) n = 50;
    el.value = String(Math.max(0, Math.min(100, n)));
    paintSlider(el);
  }

  function toneValue() {
    return sliderValue(".abh-conjure-tone-range");
  }

  function setTone(n) {
    setSlider(".abh-conjure-tone-range", n);
  }

  function scareValue() {
    return sliderValue(".abh-conjure-scare-range");
  }

  function setScare(n) {
    setSlider(".abh-conjure-scare-range", n);
  }

  function yearSpan() {
    var axis = wrap.querySelector(".abh-conjure-years");
    var min = axis ? parseInt(axis.getAttribute("data-year-min"), 10) : 1895;
    var max = axis ? parseInt(axis.getAttribute("data-year-max"), 10) : (new Date()).getUTCFullYear();
    if (isNaN(min)) min = 1895;
    if (isNaN(max) || max < min) max = min;
    return { min: min, max: max };
  }

  function yearSliderValue(sel, fallback) {
    var el = wrap.querySelector(sel);
    var span = yearSpan();
    var n = el ? parseInt(el.value, 10) : fallback;
    if (isNaN(n)) n = fallback;
    return Math.max(span.min, Math.min(span.max, n));
  }

  function yearFromValue() {
    return yearSliderValue(".abh-conjure-year-from", yearSpan().min);
  }

  function yearToValue() {
    return yearSliderValue(".abh-conjure-year-to", yearSpan().max);
  }

  function paintYearRange() {
    var span = yearSpan();
    var fromEl = wrap.querySelector(".abh-conjure-year-from");
    var toEl = wrap.querySelector(".abh-conjure-year-to");
    var from = yearFromValue();
    var to = yearToValue();
    if (from > to) {
      if (fromEl && document.activeElement === fromEl) {
        to = from;
        if (toEl) toEl.value = String(to);
      } else {
        from = to;
        if (fromEl) fromEl.value = String(from);
      }
    }
    var range = span.max - span.min;
    var fromP = range > 0 ? ((from - span.min) / range) * 100 : 0;
    var toP = range > 0 ? ((to - span.min) / range) * 100 : 100;
    var rail = wrap.querySelector(".abh-conjure-years-rail");
    [rail, fromEl, toEl].forEach(function (el) {
      if (!el) return;
      el.style.setProperty("--from-p", fromP + "%");
      el.style.setProperty("--to-p", toP + "%");
    });
    var fromLabel = wrap.querySelector(".abh-conjure-year-from-label");
    var toLabel = wrap.querySelector(".abh-conjure-year-to-label");
    if (fromLabel) fromLabel.textContent = String(from);
    if (toLabel) toLabel.textContent = String(to);
    syncSliderReset();
  }

  function setYears(from, to) {
    var span = yearSpan();
    from = parseInt(from, 10);
    to = parseInt(to, 10);
    if (isNaN(from)) from = span.min;
    if (isNaN(to)) to = span.max;
    from = Math.max(span.min, Math.min(span.max, from));
    to = Math.max(span.min, Math.min(span.max, to));
    if (from > to) {
      var tmp = from;
      from = to;
      to = tmp;
    }
    var fromEl = wrap.querySelector(".abh-conjure-year-from");
    var toEl = wrap.querySelector(".abh-conjure-year-to");
    if (fromEl) fromEl.value = String(from);
    if (toEl) toEl.value = String(to);
    paintYearRange();
  }

  function slidersAreDefault() {
    var span = yearSpan();
    return toneValue() === 50 && scareValue() === 50
      && yearFromValue() === span.min && yearToValue() === span.max;
  }

  function defaultAvailKey() {
    var want = wrap.getAttribute("data-avail-default") === "mine" ? "mine" : "local";
    var mineBtn = wrap.querySelector('.abh-conjure-scope-btn[data-avail="mine"]');
    if (want === "mine" && mineBtn && (mineBtn.classList.contains("is-disabled") || mineBtn.getAttribute("aria-disabled") === "true")) {
      return "local";
    }
    return want;
  }
  function applyDefaultAvail() {
    var want = defaultAvailKey();
    wrap.querySelectorAll(".abh-conjure-scope-btn").forEach(function (btn) {
      var key = btn.getAttribute("data-avail") || "";
      btn.setAttribute("aria-pressed", key === want ? "true" : "false");
    });
  }
  function scopeIsDefault() {
    var want = defaultAvailKey();
    var buttons = wrap.querySelectorAll(".abh-conjure-scope-btn");
    var i;
    for (i = 0; i < buttons.length; i++) {
      var on = buttons[i].getAttribute("aria-pressed") === "true";
      var key = buttons[i].getAttribute("data-avail") || "";
      if (key === want) {
        if (!on) return false;
      } else if (on) {
        return false;
      }
    }
    return true;
  }

  function advancedIsDefault() {
    return scopeIsDefault() && slidersAreDefault();
  }

  function syncAdvancedOpen() {
    var advanced = wrap.querySelector(".abh-conjure-advanced");
    if (!advanced || isLocked()) return;
    if (!advancedIsDefault()) advanced.open = true;
  }

  var ADVANCED_PREFS = "abh_conjure_advanced_v1";
  function writeAdvancedPrefs() {
    var seen = wrap.querySelector(".abh-conjure-seen");
    var packed = {
      tone: toneValue(),
      scare: scareValue(),
      year_from: yearFromValue(),
      year_to: yearToValue(),
      seen: includeOn(seen)
    };
    try {
      if (packed.tone === 50 && packed.scare === 50 && packed.year_from === yearSpan().min
          && packed.year_to === yearSpan().max && !packed.seen) {
        sessionStorage.removeItem(ADVANCED_PREFS);
        return;
      }
      sessionStorage.setItem(ADVANCED_PREFS, JSON.stringify(packed));
    } catch (err) {}
  }
  function applyStoredFilters() {
    var p = null;
    try {
      p = JSON.parse(sessionStorage.getItem(ADVANCED_PREFS) || "");
    } catch (err) {}
    if (!p || typeof p !== "object") return;
    if (typeof p.tone === "number") setTone(p.tone);
    if (typeof p.scare === "number") setScare(p.scare);
    setYears(
      typeof p.year_from === "number" ? p.year_from : yearSpan().min,
      typeof p.year_to === "number" ? p.year_to : yearSpan().max
    );
    syncIncludeClasses();
    syncServicesNote();
    syncAdvancedOpen();
  }

  function syncSliderReset() {
    var reset = wrap.querySelector(".abh-conjure-sliders-reset");
    if (reset) reset.hidden = slidersAreDefault();
  }

  function resetSliderValues() {
    setTone(50);
    setScare(50);
    var span = yearSpan();
    setYears(span.min, span.max);
    syncSliderReset();
  }

  function defaultScope() {
    applyDefaultAvail();
    var seen = wrap.querySelector(".abh-conjure-seen");
    if (seen) setOption(seen, false);
    var featured = wrap.querySelector(".abh-conjure-featured");
    if (featured) featured.removeAttribute("data-touched");
    applySourceDefaults();
    syncIncludeClasses();
    resetSliderValues();
    syncUnlocks();
    syncServicesNote();
    writeAdvancedPrefs();
  }

  function orbitPillCount() {
    return wrap.querySelectorAll(".abh-conjure-filters .abh-conjure-pill").length;
  }

  function markAwaiting(on) {
    wrap.classList.toggle("is-awaiting", !!on);
  }

  function emptyPills() {
    selected.moods = [];
    renderPills("moods", [], function (v) { return v; });
    markAwaiting(true);
    syncConjureBtn();
  }

  var filterSeq = 0;
  var filtersBusy = false;
  function stackNeed() {
    return parseInt(wrap.getAttribute("data-need") || "10", 10) || 10;
  }
  function stackCount() {
    return parseInt(wrap.getAttribute("data-stack") || "0", 10) || 0;
  }
  function sawCount() {
    return parseInt(wrap.getAttribute("data-saw-count") || "0", 10) || 0;
  }
  function unlockThresholds() {
    try {
      var raw = wrap.getAttribute("data-unlocks") || "";
      var parsed = raw ? JSON.parse(raw) : null;
      if (parsed && typeof parsed === "object") return parsed;
    } catch (err) {}
    return { stack_solo: 21, seen: 5, intl: 0, disc: 0, hunt: 30, tone: 40, mood: 40, scare: 50, years: 60, nav: 5 };
  }
  function stackSoloAt() {
    var map = unlockThresholds();
    if (typeof map.stack_solo === "number") return map.stack_solo;
    return parseInt(wrap.getAttribute("data-stack-solo") || "21", 10) || 21;
  }
  function sawNeed() {
    var map = unlockThresholds();
    if (typeof map.seen === "number") return map.seen;
    return parseInt(wrap.getAttribute("data-saw-need") || "5", 10) || 5;
  }
  function sourceBand(n) {
    n = parseInt(n, 10) || 0;
    if (n >= stackSoloAt()) return 2;
    if (n >= stackNeed()) return 1;
    return 0;
  }
  function applySourceDefaults() {
    var n = stackCount();
    var featured = wrap.querySelector(".abh-conjure-featured");
    var stackSrc = wrap.querySelector(".abh-conjure-stack");
    if (featured) setOption(featured, n < stackSoloAt());
    if (stackSrc) setOption(stackSrc, n >= stackNeed() && n >= 1 && !stackSrc.classList.contains("is-disabled"));
  }
  function selectedUnlockCount() {
    return stackCount();
  }
  function unlockTip(need, count) {
    var left = Math.max(0, (parseInt(need, 10) || 0) - (parseInt(count, 10) || 0));
    if (left < 1) return "";
    return left === 1 ? "Save 1 more film to unlock" : "Save " + left + " more films to unlock";
  }
  function unlockAt(feature) {
    var map = unlockThresholds();
    if (typeof map[feature] === "number") return map[feature];
    var el = wrap.querySelector('.abh-conjure-control[data-feature="' + feature + '"]');
    if (el) {
      var n = parseInt(el.getAttribute("data-unlock") || "0", 10);
      if (n) return n;
    }
    var cfg = window.abhStackProgression || {};
    return parseInt((cfg.unlocks || {})[feature] || 0, 10) || 0;
  }
  function featureReady(feature) {
    if (feature === "mood") feature = "tone";
    if (feature === "streaming" || feature === "random") return true;
    var at = unlockAt(feature);
    return at < 1 || stackCount() >= at;
  }
  function setControlLocked(el, locked, tip) {
    if (!el) return;
    el.classList.toggle("is-disabled", !!locked);
    el.classList.toggle("abh-conjure-locked", !!locked);
    if (locked) {
      el.setAttribute("aria-disabled", "true");
      if (tip) {
        el.setAttribute("data-tip", tip);
      }
    } else {
      el.removeAttribute("aria-disabled");
      el.removeAttribute("title");
      el.removeAttribute("data-tip");
    }
  }
  function syncUnlocks() {
    var n = selectedUnlockCount();
    var map = unlockThresholds();
    var stripped = false;
    wrap.querySelectorAll(".abh-conjure-scope-btn[data-avail]").forEach(function (btn) {
      var key = btn.getAttribute("data-avail") || "";
      var need = parseInt(btn.getAttribute("data-unlock") || map[key] || "0", 10) || 0;
      var locked = false;
      var tip = "";
      if (key === "mine") {
        locked = !hasMineServices();
        tip = locked ? "Set up your streaming services in Account" : "";
      } else if (need > 0) {
        locked = n < need;
        tip = locked ? unlockTip(need, n) : "";
      }
      var wasOn = btn.getAttribute("aria-pressed") === "true";
      setControlLocked(btn, locked, tip);
      if (locked && wasOn) {
        btn.setAttribute("aria-pressed", "false");
        stripped = true;
      }
    });
    var anyAvail = wrap.querySelector(".abh-conjure-scope-btn[aria-pressed='true']");
    if (!anyAvail) {
      applyDefaultAvail();
      var def = wrap.querySelector(".abh-conjure-scope-btn[aria-pressed='true']");
      if (def && def.classList.contains("abh-conjure-locked")) {
        def.setAttribute("aria-pressed", "false");
        var local = wrap.querySelector('.abh-conjure-scope-btn[data-avail="local"]');
        if (local && !local.classList.contains("abh-conjure-locked")) {
          local.setAttribute("aria-pressed", "true");
        }
      }
    }
    ["tone", "scare", "mood", "years"].forEach(function (feature) {
      var group = wrap.querySelector('.abh-conjure-control[data-feature="' + feature + '"]');
      if (!group) return;
      var need = parseInt(group.getAttribute("data-unlock") || map[feature] || "0", 10) || 0;
      var locked = need > 0 && n < need;
      var tip = locked ? unlockTip(need, n) : "";
      group.classList.toggle("locked-control", locked);
      if (locked) group.setAttribute("aria-disabled", "true");
      else group.removeAttribute("aria-disabled");
      if (tip) {
        group.setAttribute("data-tip", tip);
      } else {
        group.removeAttribute("title");
        group.removeAttribute("data-tip");
      }
      Array.prototype.forEach.call(group.querySelectorAll("input, button"), function (el) {
        el.disabled = locked;
      });
      var label = group.querySelector(".abh-lock-label");
      if (label) label.textContent = tip;
      if (locked && (feature === "tone" || feature === "mood") && toneValue() !== 50) {
        setTone(50);
        stripped = true;
      }
      if (locked && feature === "scare" && scareValue() !== 50) {
        setScare(50);
        stripped = true;
      }
      if (locked && feature === "years") {
        var span = yearSpan();
        if (yearFromValue() !== span.min || yearToValue() !== span.max) {
          setYears(span.min, span.max);
          stripped = true;
        }
      }
    });
    var stackSrc = wrap.querySelector(".abh-conjure-stack");
    if (stackSrc) {
      var stackOff = stackCount() < 1;
      var stackTip = "Save films to your Someday Stack to conjure from it";
      setControlLocked(stackSrc, stackOff, stackOff ? stackTip : "");
      if (stackOff && includeOn(stackSrc)) {
        setOption(stackSrc, false);
        var featuredOn = wrap.querySelector(".abh-conjure-featured");
        if (featuredOn) setOption(featuredOn, true);
        stripped = true;
      }
    }
    var seenSrc = wrap.querySelector(".abh-conjure-seen");
    if (seenSrc) {
      var needSeen = sawNeed();
      var seenOff = sawCount() < needSeen;
      var seenTip = "Log " + needSeen + " films you've seen to conjure from Saw It";
      setControlLocked(seenSrc, seenOff, seenOff ? seenTip : "");
      if (seenOff && includeOn(seenSrc)) {
        setOption(seenSrc, false);
        stripped = true;
      }
    }
    return stripped;
  }
  function isSample() {
    return wrap.classList.contains("is-sample");
  }
  function isLocked() {
    if (isSample()) return false;
    return wrap.classList.contains("is-locked");
  }
  function activeSourceCount() {
    var n = 0;
    wrap.querySelectorAll(".abh-conjure-include[aria-pressed='true'] .abh-conjure-source-count").forEach(function (el) {
      n += parseInt((el.textContent || "0").replace(/\D/g, ""), 10) || 0;
    });
    return n;
  }
  function syncVibeLock() {
    wrap.classList.remove("is-vibes-locked");
  }
  function paintPool(n) {
    var el = wrap.querySelector(".abh-conjure-pool-count");
    if (!el) return;
    n = parseInt(n, 10) || 0;
    if (n < 1) el.textContent = "No titles match";
    else el.textContent = n + (n === 1 ? " title in pool" : " titles in pool");
  }
  function sourceLabels() {
    var names = [];
    wrap.querySelectorAll(".abh-conjure-include[aria-pressed='true'] .abh-conjure-include-label").forEach(function (el) {
      var lab = (el.textContent || "").trim();
      if (lab) names.push(lab);
    });
    return names.length ? names : ["Featured"];
  }
  function availLabels() {
    var names = [];
    wrap.querySelectorAll(".abh-conjure-scope-btn[aria-pressed='true']").forEach(function (btn) {
      var lab = (btn.textContent || "").trim();
      if (lab) names.push(lab);
    });
    return names;
  }
  function drawFromLabel() {
    return sourceLabels().concat(availLabels()).join(", ");
  }
  var statusFromVibe = "";
  var castFromLabel = "";
  function paintDeskStatus() {
    var primary = wrap.querySelector(".abh-conjure-status-primary");
    var n = results ? results.querySelectorAll(".movie-tile").length : 0;
    if (!primary) return;
    var from = statusFromVibe || castFromLabel || drawFromLabel();
    var msg = n ? (n + " conjured from " + from) : ("Conjure from " + drawFromLabel());
    primary.textContent = msg;
    primary.title = msg;
  }
  function syncIncludeClasses() {
    wrap.querySelectorAll(".abh-conjure-include").forEach(paintInclude);
    var featOn = includeOn(wrap.querySelector(".abh-conjure-featured"));
    var stackOn = includeOn(wrap.querySelector(".abh-conjure-stack"));
    var seenOn = includeOn(wrap.querySelector(".abh-conjure-seen"));
    wrap.classList.toggle("is-featured-fill", featOn && !stackOn && !seenOn);
    wrap.classList.toggle("is-including-featured", featOn && stackOn);
    wrap.classList.toggle("is-including-seen", seenOn && stackOn);
    wrap.classList.toggle("is-seen-only", seenOn && !stackOn && !featOn);
    wrap.classList.toggle("is-someday-only", stackOn && !featOn && !seenOn);
    wrap.classList.toggle("is-featured-seen", featOn && seenOn && !stackOn);
  }
  function noteStack(count) {
    var prev = stackCount();
    wrap.setAttribute("data-stack", String(count));
    var featured = wrap.querySelector(".abh-conjure-featured");
    var crossed = sourceBand(prev) !== sourceBand(count);
    if (featured && crossed && featured.getAttribute("data-touched") !== "1") {
      applySourceDefaults();
    }
    syncIncludeClasses();
    var stripped = syncUnlocks();
    syncIncludeClasses();
    var unlocked = (prev < 10 && count >= 10) || (prev < 21 && count >= 21) || (prev < 25 && count >= 25) || (prev < 30 && count >= 30) || (prev < 40 && count >= 40) || (prev < 50 && count >= 50) || (prev < 60 && count >= 60);
    if (stripped && wrap.classList.contains("is-revealed")) runConjure();
    if ((!crossed && !unlocked && !stripped) || isLocked()) return;
    var modalRoot = wrap.closest("#abh-conjure-modal");
    if (modalRoot && (modalRoot.hidden || modalRoot.classList.contains("is-docked"))) return;
    loadFilters();
  }
  function syncFeatures() {
    if (isLocked()) {
      emptyPills();
      paintHub();
      return;
    }
    if (orbitPillCount() > 0) {
      paintHub();
      return;
    }
    var modalRoot = wrap.closest("#abh-conjure-modal");
    if (modalRoot && (modalRoot.hidden || modalRoot.classList.contains("is-docked"))) return;
    loadFilters();
  }
  function setLocked(on) {
    var locked = !!on;
    var wasLocked = wrap.classList.contains("is-locked");
    wrap.classList.toggle("is-locked", locked);
    var note = wrap.querySelector(".abh-conjure-locked-note");
    if (note) note.hidden = !locked;
    var advanced = wrap.querySelector(".abh-conjure-advanced");
    if (advanced && locked) advanced.open = false;
    paintHub();
    if (wasLocked && !locked) syncFeatures();
    else if (locked) {
      // Drop any held results so a prior session's desk cannot sit on top of
      // the locked unlock copy (new / empty Someday accounts).
      emptyPills();
      wrap.classList.remove("is-revealed", "is-casting", "is-blowing", "is-bloom-cycle", "is-iris-blink");
      if (results) results.innerHTML = "";
      resultItems = [];
      sessionItems = [];
    }
  }

  function loadFilters(done) {
    if (isLocked()) {
      emptyPills();
      if (typeof done === "function") done();
      return;
    }
    var seq = ++filterSeq;
    filtersBusy = true;
    paintHub();
    fetch(ajax, {
      method: "POST",
      headers: {"Content-Type":"application/x-www-form-urlencoded"},
      body: "action=abh_library_conjure_filters&nonce=" + encodeURIComponent(nonce) + scopeParams()
    })
    .then(function (r) { return r.json(); })
    .then(function (resp) {
      if (seq !== filterSeq) return;
      filtersBusy = false;
      if (!resp.success) {
        syncConjureBtn();
        if (typeof done === "function") done();
        return;
      }
      var held = selected.moods.slice();
      selected.moods = [];
      renderPills("moods", (resp.data && resp.data.moods) || [], function (v) { return (v && v.label) ? v.label : v; });
      held.forEach(function (mood) {
        var id = String(mood || "").trim();
        if (!id) return;
        if (wrap.querySelector('.abh-conjure-filters .abh-conjure-pill[data-value="' + id + '"]')) {
          applyMood(id);
        }
      });
      applyMood(arrivalMood, arrivalLabel);
      applyRecentMoodHints();
      markAwaiting(orbitPillCount() < 1);
      paintPool(resp.data && typeof resp.data.pool === "number" ? resp.data.pool : 0);
      syncVibeLock();
      paintDeskStatus();
      syncConjureBtn();
      layoutOrbit();
      if (typeof done === "function") done();
    })
    .catch(function () {
      if (seq !== filterSeq) return;
      filtersBusy = false;
      syncConjureBtn();
      if (typeof done === "function") done();
    });
  }

  function dropArrivalParams() {
    if (inModal) return;
    try {
      var u = new URL(window.location.href);
      if (!u.searchParams.has("from") && !u.searchParams.has("mood")) return;
      u.searchParams.delete("from");
      u.searchParams.delete("mood");
      u.searchParams.delete("label");
      history.replaceState({}, "", u.pathname + u.search + u.hash);
    } catch (err) {}
  }

  function mineFilterOn() {
    var el = wrap.querySelector('.abh-conjure-scope-btn[data-avail="mine"]');
    return !!(el && el.getAttribute("aria-pressed") === "true");
  }
  function hasMineServices() {
    return wrap.getAttribute("data-has-services") === "1";
  }
  function syncServicesNote() {
    var note = wrap.querySelector(".abh-conjure-services-note");
    if (!note) return;
    note.hidden = !(featureReady("streaming") && mineFilterOn() && !hasMineServices());
  }
  function servicesEmptyHtml(resp) {
    var url = (resp && resp.data && resp.data.services_url) || wrap.getAttribute("data-services") || "";
    var link = url
      ? '<a href="' + escAttr(url) + '">Add your streaming services</a>'
      : "Add your streaming services";
    return '<p class="abh-conjure-empty">' + link + " to use this filter.</p>";
  }
  function onScopeChange() {
    var stripped = syncUnlocks();
    syncIncludeClasses();
    syncServicesNote();
    writeAdvancedPrefs();
    paintDeskStatus();
    syncVibeLock();
    loadFilters();
    if (stripped && wrap.classList.contains("is-revealed")) {
      runConjure();
    }
  }
  function armConjureTip(el) {
    wrap.querySelectorAll("[data-tip].is-tip-armed").forEach(function (armed) {
      if (armed !== el) armed.classList.remove("is-tip-armed");
    });
    el.classList.toggle("is-tip-armed");
  }
  wrap.addEventListener("click", function (e) {
    var opt = e.target.closest(".abh-conjure-include");
    if (opt && wrap.contains(opt)) {
      if (isSample() || opt.classList.contains("is-disabled") || opt.getAttribute("aria-disabled") === "true") {
        if (opt.getAttribute("data-tip")) {
          e.preventDefault();
          armConjureTip(opt);
        }
        return;
      }
      e.preventDefault();
      setOption(opt, !includeOn(opt));
      var featured = wrap.querySelector(".abh-conjure-featured");
      if (featured) featured.setAttribute("data-touched", "1");
      syncIncludeClasses();
      onScopeChange();
      return;
    }
    var scopeBtn = e.target.closest(".abh-conjure-scope-btn");
    if (!scopeBtn || !wrap.contains(scopeBtn)) return;
    if (isSample() || scopeBtn.classList.contains("is-disabled") || scopeBtn.getAttribute("aria-disabled") === "true") {
      if (scopeBtn.getAttribute("data-tip")) {
        e.preventDefault();
        armConjureTip(scopeBtn);
      }
      return;
    }
    e.preventDefault();
    var on = scopeBtn.getAttribute("aria-pressed") === "true";
    scopeBtn.setAttribute("aria-pressed", on ? "false" : "true");
    onScopeChange();
  });
  syncIncludeClasses();
  var sliderTimer = 0;
  function onSliderChange() {
    if (sliderTimer) window.clearTimeout(sliderTimer);
    sliderTimer = window.setTimeout(function () {
      sliderTimer = 0;
      onScopeChange();
    }, 180);
  }
  wrap.querySelectorAll(".abh-conjure-tone-range, .abh-conjure-scare-range").forEach(function (el) {
    paintSlider(el);
    el.addEventListener("input", function () {
      paintSlider(el);
      onSliderChange();
    });
    el.addEventListener("change", function () {
      paintSlider(el);
      onSliderChange();
    });
  });
  paintYearRange();
  wrap.querySelectorAll(".abh-conjure-year-from, .abh-conjure-year-to").forEach(function (el) {
    el.addEventListener("input", function () {
      el.style.zIndex = "6";
      var other = el.classList.contains("abh-conjure-year-from")
        ? wrap.querySelector(".abh-conjure-year-to")
        : wrap.querySelector(".abh-conjure-year-from");
      if (other) other.style.zIndex = "4";
      paintYearRange();
      onSliderChange();
    });
    el.addEventListener("change", function () {
      paintYearRange();
      onSliderChange();
    });
  });
  var yearRail = wrap.querySelector(".abh-conjure-years-rail");
  if (yearRail) {
    var yearDragEl = null;
    function yearFromClientX(clientX) {
      var span = yearSpan();
      var box = yearRail.getBoundingClientRect();
      var inset = 9;
      var usable = Math.max(1, box.width - inset * 2);
      var p = (clientX - box.left - inset) / usable;
      p = Math.max(0, Math.min(1, p));
      return Math.round(span.min + p * (span.max - span.min));
    }
    function applyYearDrag(el, clientX) {
      if (!el) return;
      var span = yearSpan();
      var year = yearFromClientX(clientX);
      if (el.classList.contains("abh-conjure-year-from")) {
        year = Math.min(year, yearToValue());
      } else {
        year = Math.max(year, yearFromValue());
      }
      year = Math.max(span.min, Math.min(span.max, year));
      el.value = String(year);
      paintYearRange();
      onSliderChange();
    }
    function endYearDrag() {
      yearDragEl = null;
    }
    yearRail.addEventListener("pointerdown", function (e) {
      if (e.button !== 0) return;
      var span = yearSpan();
      if (span.max - span.min < 1) return;
      var fromEl = wrap.querySelector(".abh-conjure-year-from");
      var toEl = wrap.querySelector(".abh-conjure-year-to");
      if (!fromEl || !toEl) return;
      var year = yearFromClientX(e.clientX);
      var nearerFrom = Math.abs(year - yearFromValue()) <= Math.abs(year - yearToValue());
      yearDragEl = nearerFrom ? fromEl : toEl;
      fromEl.style.zIndex = nearerFrom ? "6" : "4";
      toEl.style.zIndex = nearerFrom ? "4" : "6";
      try {
        yearDragEl.focus({ preventScroll: true });
      } catch (err) {
        yearDragEl.focus();
      }
      applyYearDrag(yearDragEl, e.clientX);
      if (yearRail.setPointerCapture) {
        try { yearRail.setPointerCapture(e.pointerId); } catch (err) {}
      }
      e.preventDefault();
    });
    yearRail.addEventListener("pointermove", function (e) {
      if (!yearDragEl) return;
      applyYearDrag(yearDragEl, e.clientX);
    });
    yearRail.addEventListener("pointerup", endYearDrag);
    yearRail.addEventListener("pointercancel", endYearDrag);
  }
  var sliderReset = wrap.querySelector(".abh-conjure-sliders-reset");
  if (sliderReset) {
    sliderReset.addEventListener("click", function () {
      resetSliderValues();
      onScopeChange();
    });
  }
  var advancedPanel = wrap.querySelector(".abh-conjure-advanced");
  if (advancedPanel) {
    advancedPanel.addEventListener("toggle", function () {
      layoutOrbit();
      requestAnimationFrame(layoutOrbit);
    });
  }
  syncSliderReset();

  function layoutOrbit() {
    if (wrap.classList.contains("is-revealed") || wrap.classList.contains("is-casting")) return;
    var dummy = isLocked();
    var pillsBox = dummy
      ? wrap.querySelector(".abh-conjure-locked-preview .abh-conjure-pills")
      : wrap.querySelector(".abh-conjure-filters .abh-conjure-pills");
    var hub = wrap.querySelector(".abh-conjure-hub");
    var orbit = wrap.querySelector(".abh-conjure-orbit");
    if (!pillsBox) {
      if (dummy && orbit) {
        orbit.style.height = "";
        orbit.style.width = "";
      }
      if (dummy) {
        wrap.style.removeProperty("--abh-orbit-size");
        wrap.style.removeProperty("--abh-pill-scale");
      }
      return;
    }
    var pills = Array.prototype.slice.call(pillsBox.querySelectorAll(".abh-conjure-pill"));
    if (!pills.length) return;
    wrap.style.removeProperty("--abh-pill-scale");
    if (!dummy && window.matchMedia && window.matchMedia("(max-width:768px)").matches) {
      pillsBox.style.width = "";
      pillsBox.style.height = "";
      wrap.style.removeProperty("--abh-orbit-size");
      wrap.style.removeProperty("--abh-pill-scale");
      if (orbit) {
        orbit.style.height = "";
        orbit.style.width = "";
      }
      var capMin = 24;
      var capMax = 48;
      var keep = [];
      var rest = [];
      pills.forEach(function (pill) {
        pill.style.transform = "";
        if (pill.classList.contains("is-active")) keep.push(pill);
        else rest.push(pill);
      });
      function setShown(pill, on) {
        pill.classList.toggle("is-parked", !on);
        pill.style.display = on ? "" : "none";
        pill.style.visibility = on ? "" : "hidden";
        pill.style.pointerEvents = on ? "auto" : "none";
      }
      pills.forEach(function (pill) {
        setShown(pill, false);
      });
      keep.forEach(function (pill) {
        setShown(pill, true);
      });
      var shown = keep.slice();
      var card = wrap.closest(".abh-conjure-modal-card");
      var padBot = 16;
      if (card) padBot = parseFloat(window.getComputedStyle(card).paddingBottom) || 16;
      function overflowed() {
        if (!card) return shown.length > capMax;
        var lede = wrap.querySelector(".abh-conjure-lede");
        var last = lede && lede.offsetParent ? lede : pillsBox;
        return last.getBoundingClientRect().bottom + 8 > card.getBoundingClientRect().bottom - padBot;
      }
      var ri;
      for (ri = 0; ri < rest.length && shown.length < capMax; ri++) {
        setShown(rest[ri], true);
        shown.push(rest[ri]);
        if (shown.length > capMin && overflowed()) {
          setShown(rest[ri], false);
          shown.pop();
          break;
        }
      }
      var toolsMobile = wrap.querySelector(".abh-conjure-tools");
      if (toolsMobile) {
        toolsMobile.style.top = "";
        toolsMobile.style.left = "";
        toolsMobile.style.width = "";
        toolsMobile.style.height = "";
        toolsMobile.style.transform = "";
        toolsMobile.style.margin = "";
      }
      return;
    }
    var frame = wrap.closest(".abh-conjure-modal-card") || wrap;
    var cloud = wrap.querySelector(".abh-conjure-cloud");
    var availW = frame.clientWidth || wrap.clientWidth || 640;
    var availH = frame.clientHeight || wrap.clientHeight || availW;
    var advancedEl = wrap.querySelector(".abh-conjure-advanced");
    var scopeH = 0;
    var advancedPos = advancedEl ? window.getComputedStyle(advancedEl).position : "";
    var bodyEl = advancedEl ? advancedEl.querySelector(".abh-conjure-advanced-body") : null;
    var bodyPos = bodyEl ? window.getComputedStyle(bodyEl).position : "";
    var advancedIsRail = advancedPos === "absolute" || bodyPos === "absolute";
    if (advancedEl && !advancedIsRail) {
      scopeH = advancedEl.offsetHeight + 8;
    } else if (!advancedEl) {
      var scopeEl = wrap.querySelector(".abh-conjure-scope");
      scopeH = scopeEl ? scopeEl.offsetHeight + 8 : 0;
      var slidersEl = wrap.querySelector(".abh-conjure-sliders");
      if (slidersEl && slidersEl.offsetParent) scopeH += slidersEl.offsetHeight + 8;
    }
    if (inModal && cloud && cloud.clientHeight > 120) {
      var cloudStyle = window.getComputedStyle(cloud);
      var padX = (parseFloat(cloudStyle.paddingLeft) || 0) + (parseFloat(cloudStyle.paddingRight) || 0);
      var padY = (parseFloat(cloudStyle.paddingTop) || 0) + (parseFloat(cloudStyle.paddingBottom) || 0);
      availW = Math.max(280, (cloud.clientWidth || availW) - padX);
      availH = Math.max(280, cloud.clientHeight - padY);
    } else if (inModal) {
      availW = Math.min(availW, 1120, window.innerWidth - 32);
      availH = Math.min(720, window.innerHeight - 48) - scopeH;
    } else {
      availH = Math.max(280, availH - scopeH);
    }
    var avail = Math.max(280, Math.min(availW, availH));
    var hubW = hub ? hub.offsetWidth : 120;
    var hubH = hub ? hub.offsetHeight : 72;
    var pillH = pills[0].offsetHeight || 24;
    var innerR = Math.max(hubW, hubH) / 2 + 28;
    var gap = inModal ? 8 : 10;
    var ringStep = pillH + (inModal ? 6 : 8);
    var maxR = Math.max(innerR + ringStep, avail / 2 - (inModal ? 14 : 80));
    var i = 0;
    var ring = 0;
    var usedR = innerR;
    var rings = [];
    while (i < pills.length) {
      var r = innerR + ring * ringStep;
      if (r + pillH / 2 > maxR && ring > 0) break;
      var circ = 2 * Math.PI * r;
      var batch = [];
      var used = 0;
      while (i < pills.length) {
        var need = pills[i].offsetWidth + gap;
        if (batch.length && used + need > circ) break;
        batch.push(pills[i]);
        used += need;
        i++;
        if (batch.length === 1 && need > circ) break;
      }
      rings.push({ r: r, batch: batch, used: used, circ: circ });
      usedR = r;
      ring++;
    }
    if (inModal && rings.length) {
      var targetR = maxR - pillH / 2 - 4;
      if (targetR > usedR + 8) {
        var grow = Math.min(1.06, targetR / usedR);
        if (grow > 1.01) {
          rings.forEach(function (info) {
            info.r *= grow;
            info.circ = 2 * Math.PI * info.r;
          });
          usedR = rings[rings.length - 1].r;
        }
      }
    }
    pills.forEach(function (pill, idx) {
      pill.classList.remove("is-parked");
      pill.style.display = "";
      if (idx >= i) {
        pill.style.visibility = "hidden";
        pill.style.pointerEvents = "none";
        pill.style.transform = "translate(-50%,-50%)";
      } else {
        pill.style.visibility = "";
        pill.style.pointerEvents = dummy ? "none" : "";
      }
    });
    var size = Math.min(Math.ceil(usedR * 2 + pillH + 16), Math.floor(avail - 24));
    pillsBox.style.width = size + "px";
    pillsBox.style.height = size + "px";
    wrap.style.setProperty("--abh-orbit-size", size + "px");
    if (orbit) {
      orbit.style.height = size + "px";
      orbit.style.width = size + "px";
    }
    rings.forEach(function (info, ri) {
      var extra = Math.max(0, info.circ - info.used);
      var spread = info.batch.length ? extra / info.batch.length : 0;
      var angle = -Math.PI / 2 + (ri % 2 ? 0.15 : 0);
      info.batch.forEach(function (pill) {
        var w = pill.offsetWidth;
        var step = (w + gap + spread) / info.r;
        var mid = angle + step / 2;
        var x = info.r * Math.cos(mid);
        var y = info.r * Math.sin(mid);
        var deg = (mid * 180) / Math.PI + 90;
        if (deg > 90 && deg < 270) deg += 180;
        pill.style.transform = "translate(-50%,-50%) translate(" + Math.round(x) + "px," + Math.round(y) + "px) rotate(" + deg.toFixed(2) + "deg)";
        angle += step;
      });
    });
    var tools = dummy ? null : wrap.querySelector(".abh-conjure-tools");
    if (tools && cloud && orbit) {
      var cr = cloud.getBoundingClientRect();
      var or = orbit.getBoundingClientRect();
      if (or.width && or.height) {
        tools.style.top = Math.round(or.top - cr.top) + "px";
        tools.style.left = Math.round(or.left - cr.left) + "px";
        tools.style.width = Math.round(or.width) + "px";
        tools.style.height = Math.round(or.height) + "px";
        tools.style.transform = "none";
        tools.style.margin = "0";
      }
    }
  }

  var orbitTimer = 0;
  window.addEventListener("resize", function () {
    // A wrap that has left the document owes nothing to a resize; the modal
    // replaces its stage only when a bind failed, and this keeps a stale one
    // from measuring itself into a ghost.
    if (!wrap.isConnected) return;
    clearTimeout(orbitTimer);
    orbitTimer = setTimeout(layoutOrbit, 80);
  });

  function renderPills(group, items, labelFn) {
    var row = wrap.querySelector('[data-group="' + group + '"]');
    if (!row) return;
    var container = row.querySelector(".abh-conjure-pills");
    if (!container) return;
    container.innerHTML = "";
    if (items.length === 0) {
      row.style.display = "none";
      return;
    }
    row.style.display = "";
    items.forEach(function (val) {
      var id = String( (val && val.id) ? val.id : val ).trim();
      var pill = document.createElement("button");
      pill.type = "button";
      pill.className = "abh-conjure-pill";
      pill.textContent = labelFn(val);
      pill.dataset.value = id;
      pill.addEventListener("click", function () {
        fromRandom = false;
        pill.classList.toggle("is-active");
        var arr = selected[group];
        var idx = arr.indexOf(id);
        if (idx > -1) arr.splice(idx, 1); else arr.push(id);
        syncConjureBtn();
        paintDeskStatus();
      });
      container.appendChild(pill);
    });
  }

  // A mood can arrive from an address (the page) or from the link that opened
  // the modal (a film page's pill). Either way it lands as one more active pill,
  // added once even if the same mood is asked for twice.
  function applyMood(mood, label) {
    mood = String(mood || "").trim();
    if (!mood) return false;
    var container = wrap.querySelector(".abh-conjure-pills");
    if (!container) return false;
    var pill = container.querySelector('.abh-conjure-pill[data-value="' + mood + '"]');
    if (!pill) {
      pill = document.createElement("button");
      pill.type = "button";
      pill.className = "abh-conjure-pill";
      pill.textContent = String(label || "").trim() || mood.replace(/-/g, " ");
      pill.dataset.value = mood;
      pill.addEventListener("click", function () {
        fromRandom = false;
        pill.classList.toggle("is-active");
        var arr = selected.moods;
        var idx = arr.indexOf(mood);
        if (idx > -1) arr.splice(idx, 1); else arr.push(mood);
        syncConjureBtn();
        paintDeskStatus();
      });
      container.appendChild(pill);
    }
    if (pill.parentNode) {
      pill.parentNode.insertBefore(pill, pill.parentNode.firstChild);
    }
    var moodRow = wrap.querySelector('[data-group="moods"]');
    if (moodRow) moodRow.style.display = "";
    if (selected.moods.indexOf(mood) === -1) selected.moods.push(mood);
    pill.classList.add("is-active");
    return true;
  }

  function applyRecentMoodHints() {
    if (arrivalMood || pinFrom || appliedHints) return;
    if (typeof window.abhPeekSomedayPills !== "function") return;
    var hints = window.abhPeekSomedayPills() || [];
    if (!hints.length) return;
    appliedHints = true;
    var container = wrap.querySelector(".abh-conjure-pills");
    var overlap = [];
    var rest = [];
    var fromId = "";
    hints.forEach(function (h) {
      var id = String((h && h.id) || h || "").trim();
      if (!id) return;
      var label = String((h && h.label) || "").trim();
      var el = container ? container.querySelector('.abh-conjure-pill[data-value="' + id + '"]') : null;
      var row = { id: id, label: label || (el ? (el.textContent || "").trim() : "") };
      if (el) overlap.push(row);
      else rest.push(row);
      var hintFrom = String((h && h.from) || "").replace(/\D/g, "");
      if (hintFrom) fromId = hintFrom;
    });
    var pool = overlap.length ? overlap : rest;
    var i;
    for (i = pool.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = pool[i];
      pool[i] = pool[j];
      pool[j] = t;
    }
    hintPinMoods = [];
    pool.slice(0, Math.min(3, pool.length)).forEach(function (h) {
      applyMood(h.id, h.label);
      if (hintPinMoods.indexOf(h.id) === -1) hintPinMoods.push(h.id);
    });
    hintPinFrom = fromId;
  }

  var conjureHtml = <?php echo wp_json_encode( function_exists( 'abh_conjure_hub_face_markup' ) ? abh_conjure_hub_face_markup( 84 ) : ( function_exists( 'abh_conjure_wand_markup' ) ? abh_conjure_wand_markup( 84 ) : '' ) ); ?>;
  var sparkleLayer = wrap.querySelector(".abh-conjure-sparkles");
  var pendingResp = null;
  var sparkleDone = false;
  var sparkleStartTimer = 0;
  var sparkleEndTimer = 0;
  var pillBlowTimer = 0;
  var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  function pickRandomPills() {
    var container = wrap.querySelector(".abh-conjure-filters .abh-conjure-pills");
    var pool = Array.prototype.slice.call(wrap.querySelectorAll(".abh-conjure-filters .abh-conjure-pill"));
    var n = Math.min(15, pool.length);
    var i;
    for (i = pool.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = pool[i];
      pool[i] = pool[j];
      pool[j] = t;
    }
    selected.moods = [];
    pool.forEach(function (pill) {
      pill.classList.remove("is-active");
    });
    pool.slice(0, n).forEach(function (pill) {
      pill.classList.add("is-active");
      var id = pill.dataset.value;
      if (id && selected.moods.indexOf(id) === -1) selected.moods.push(id);
    });
    fromRandom = selected.moods.length > 0;
    if (container) {
      pool.forEach(function (pill) {
        container.appendChild(pill);
      });
    }
    layoutOrbit();
    paintDeskStatus();
  }

  function paintHub() {
    var has = selected.moods.length > 0;
    var locked = isLocked();
    var canRandom = featureReady("random");
    var pills = orbitPillCount();
    if (clearBtn) clearBtn.hidden = locked;
    if (randomBtn) randomBtn.hidden = locked || !canRandom;
    if (!btn) return;
    btn.classList.remove("is-dice");
    if (!btn.querySelector(".abh-conjure-aperture")) {
      btn.innerHTML = conjureHtml;
    }
    if (locked) {
      btn.disabled = true;
      btn.setAttribute("aria-label", "Conjure locked");
      btn.title = "Add ten films to your Someday Stack";
      return;
    }
    btn.setAttribute("aria-label", "Conjure");
    btn.title = "Conjure";
    btn.disabled = false;
  }

  function syncConjureBtn() {
    paintHub();
  }

  function restoreWand() {
    paintHub();
  }

  var hubFlightTimer = 0;
  function hubFlightEls() {
    var hubEl = wrap.querySelector(".abh-conjure-hub");
    if (hubEl) return [hubEl];
    return btn ? [btn] : [];
  }
  function hubFlightNode() {
    return hubFlightEls()[0] || null;
  }
  function hubFlightTransform(el, dx, dy) {
    var center = "translate(-50%,-50%)";
    if (!dx && !dy) return center;
    return center + " translate(" + dx + "px," + dy + "px)";
  }
  var hubRiseTimer = 0;
  var hubBlinkTimer = 0;
  var hubBloomTimer = 0;
  function finishHubFlight() {
    if (hubFlightTimer) {
      clearTimeout(hubFlightTimer);
      hubFlightTimer = 0;
    }
    if (hubRiseTimer) {
      clearTimeout(hubRiseTimer);
      hubRiseTimer = 0;
    }
    wrap.classList.remove("is-rising");
    hubFlightEls().forEach(function (el) {
      el.style.transition = "";
      el.style.transform = "";
    });
  }
  function clearHubFlight() {
    finishHubFlight();
    if (hubBlinkTimer) {
      clearTimeout(hubBlinkTimer);
      hubBlinkTimer = 0;
    }
    if (hubBloomTimer) {
      clearTimeout(hubBloomTimer);
      hubBloomTimer = 0;
    }
    wrap.classList.remove("is-iris-blink");
  }

  function startRevealedBloom() {
    if (!wrap.classList.contains("is-revealed")) return;
    wrap.classList.remove("is-iris-blink");
    wrap.classList.add("is-bloom-cycle");
  }

  function playRevealedIrisThenBloom() {
    if (!wrap.classList.contains("is-revealed")) return;
    if (wrap.classList.contains("is-iris-blink") || wrap.classList.contains("is-bloom-cycle") || hubBloomTimer) return;
    if (reduceMotion) {
      startRevealedBloom();
      return;
    }
    wrap.classList.remove("is-bloom-cycle", "is-iris-blink");
    var stripReset = wrap.querySelector(".abh-iris-strip");
    if (stripReset) void stripReset.offsetWidth;
    wrap.classList.add("is-iris-blink");
    var strip = wrap.querySelector(".abh-iris-strip");
    var finished = false;
    var done = function () {
      if (finished) return;
      finished = true;
      if (hubBlinkTimer) {
        clearTimeout(hubBlinkTimer);
        hubBlinkTimer = 0;
      }
      if (strip) {
        strip.removeEventListener("animationend", onBlink);
        strip.removeEventListener("webkitAnimationEnd", onBlink);
      }
      if (!wrap.classList.contains("is-revealed")) return;
      wrap.classList.remove("is-iris-blink");
      startRevealedBloom();
    };
    var onBlink = function (e) {
      if (e && e.target !== strip) return;
      var name = (e && e.animationName) || "";
      if (name && name !== "abh-shutter-play") return;
      done();
    };
    if (strip) {
      strip.addEventListener("animationend", onBlink);
      strip.addEventListener("webkitAnimationEnd", onBlink);
    }
    hubBlinkTimer = setTimeout(done, 1100);
  }

  function flyHubIntoPlace(first) {
    var flyer = hubFlightNode();
    if (reduceMotion || !flyer || !first) {
      playRevealedIrisThenBloom();
      return;
    }
    wrap.classList.add("is-rising");
    var last = flyer.getBoundingClientRect();
    var dx = Math.round((first.left + first.width / 2) - (last.left + last.width / 2));
    var dy = Math.round((first.top + first.height / 2) - (last.top + last.height / 2));
    var settled = false;
    var settle = function () {
      if (settled) return;
      settled = true;
      flyer.removeEventListener("transitionend", onEnd);
      finishHubFlight();
      playRevealedIrisThenBloom();
    };
    if (!dx && !dy) {
      settle();
      return;
    }
    var fliers = hubFlightEls();
    fliers.forEach(function (el) {
      el.style.transition = "none";
      el.style.transform = hubFlightTransform(el, dx, dy);
    });
    hubFlightTimer = setTimeout(function () {
      hubFlightTimer = 0;
      requestAnimationFrame(function () {
        fliers.forEach(function (el) {
          el.style.transition = "transform 1.05s cubic-bezier(.22,1,.36,1)";
          el.style.transform = hubFlightTransform(el, 0, 0);
        });
        wrap.classList.add("is-rising");
        hubRiseTimer = setTimeout(settle, 1150);
      });
    }, 320);
    function onEnd(e) {
      if (e.propertyName && e.propertyName !== "transform") return;
      settle();
    }
    flyer.addEventListener("transitionend", onEnd);
  }

  function clearSparkleTimers() {
    if (sparkleStartTimer) {
      clearTimeout(sparkleStartTimer);
      sparkleStartTimer = 0;
    }
    if (sparkleEndTimer) {
      clearTimeout(sparkleEndTimer);
      sparkleEndTimer = 0;
    }
    if (pillBlowTimer) {
      clearTimeout(pillBlowTimer);
      pillBlowTimer = 0;
    }
  }

  function phoneConjure() {
    return window.matchMedia && window.matchMedia("(max-width:768px)").matches;
  }

  function armPillBlow() {
    var pillsBox = wrap.querySelector(".abh-conjure-filters .abh-conjure-pills");
    if (!pillsBox) return;
    var pills = Array.prototype.slice.call(pillsBox.querySelectorAll(".abh-conjure-pill"));
    pills.forEach(function (pill) {
      pill.style.removeProperty("--abh-blow-x");
      pill.style.removeProperty("--abh-blow-y");
      pill.style.removeProperty("--abh-blow-r");
      pill.style.removeProperty("animation-delay");
    });
    if (reduceMotion) return;
    var box = pillsBox.getBoundingClientRect();
    var cx = box.left + box.width / 2;
    var cy = box.top + box.height / 2;
    var extraMin = phoneConjure() ? 64 : 110;
    var extraSpan = phoneConjure() ? 72 : 90;
    var shown = 0;
    pills.forEach(function (pill) {
      if (pill.classList.contains("is-parked")) return;
      var r = pill.getBoundingClientRect();
      if (!r.width || !r.height) return;
      var dx = r.left + r.width / 2 - cx;
      var dy = r.top + r.height / 2 - cy;
      var dist = Math.sqrt(dx * dx + dy * dy);
      var extra = extraMin + Math.random() * extraSpan;
      var nx;
      var ny;
      if (dist < 8) {
        var ang = Math.random() * Math.PI * 2;
        nx = Math.cos(ang) * extra;
        ny = Math.sin(ang) * extra;
      } else {
        nx = (dx / dist) * extra;
        ny = (dy / dist) * extra;
      }
      pill.style.setProperty("--abh-blow-x", Math.round(nx) + "px");
      pill.style.setProperty("--abh-blow-y", Math.round(ny) + "px");
      pill.style.setProperty("--abh-blow-r", (Math.random() * 48 - 24).toFixed(1) + "deg");
      pill.style.animationDelay = (shown % 7) * 16 + "ms";
      shown += 1;
    });
  }

  function burstSparkles() {
    clearSparkleTimers();
    sparkleDone = reduceMotion;
    wrap.classList.remove("is-revealed", "is-casting", "is-blowing", "is-bloom-cycle", "is-iris-blink");
    layoutOrbit();
    armPillBlow();
    void wrap.offsetWidth;
    wrap.classList.add("is-casting", "is-blowing");
    if (!sparkleLayer) {
      sparkleDone = true;
      return;
    }
    sparkleLayer.innerHTML = "";
    if (reduceMotion) return;
    sparkleStartTimer = setTimeout(function () {
      sparkleStartTimer = 0;
      if (!wrap.classList.contains("is-casting") || !sparkleLayer) return;
      var flash = wrap.querySelector(".abh-conjure-hub-flash");
      if (flash) {
        flash.classList.remove("is-fire");
        void flash.offsetWidth;
        flash.classList.add("is-fire");
      }
      var n = 36;
      for (var s = 0; s < n; s++) {
        var el = document.createElement("span");
        el.className = "abh-conjure-spark abh-hub-spark" + (s % 3 === 0 ? " is-star" : "");
        var ang = (s / n) * Math.PI * 2 + Math.random() * 0.35;
        var dist = 52 + Math.random() * 90;
        el.style.setProperty("--dx", Math.round(Math.cos(ang) * dist) + "px");
        el.style.setProperty("--dy", Math.round(Math.sin(ang) * dist) + "px");
        el.style.animationDelay = Math.round(Math.random() * 80) + "ms";
        sparkleLayer.appendChild(el);
      }
    }, 40);
    sparkleEndTimer = setTimeout(function () {
      sparkleEndTimer = 0;
      sparkleDone = true;
      if (sparkleLayer) sparkleLayer.innerHTML = "";
      maybeReveal();
    }, 920);
  }

  var resultItems = [];
  var sessionItems = [];
  var refillBusy = false;
  var wantedMoods = [];

  function setWantedMoods(ids) {
    wantedMoods = [];
    (ids || []).forEach(function (id) {
      id = String(id || "").trim().toLowerCase();
      if (id && wantedMoods.indexOf(id) === -1) wantedMoods.push(id);
    });
  }

  function cardTagIds(card) {
    return Array.prototype.map.call(card.querySelectorAll(".abh-conjure-tile-pills .abh-conjure-pill"), function (pill) {
      return pill.getAttribute("data-value") || "";
    }).filter(Boolean);
  }

  function filmIds(item, card) {
    var tmdb = "";
    var pid = "";
    var title = "";
    var year = "";
    if (item) {
      tmdb = String(item.tmdb || "").replace(/\D/g, "");
      pid = String(item.movie_post_id || "");
      title = String(item.title || "").trim().toLowerCase();
      year = String(item.year || "").trim();
    }
    if (card) {
      if (!tmdb) tmdb = String(card.dataset.tmdb || "").replace(/\D/g, "");
      if (!pid || pid === "0") pid = String(card.dataset.movieId || "");
      if (!title) {
        var t = card.querySelector(".abh-library-tile-title");
        title = t ? (t.textContent || "").trim().toLowerCase() : "";
      }
      if (!year) {
        var y = card.querySelector(".abh-library-tile-year");
        year = y ? (y.textContent || "").trim() : "";
      }
    }
    var ids = [];
    if (tmdb) ids.push("t:" + tmdb);
    if (pid && pid !== "0") ids.push("p:" + pid);
    if (title) ids.push("n:" + title + ":" + year);
    return ids;
  }

  function filmKey(item, card) {
    var ids = filmIds(item, card);
    return ids.length ? ids[0] : "";
  }

  function takeFilm(item, card, seen) {
    var ids = filmIds(item, card);
    if (!ids.length) return true;
    var i;
    for (i = 0; i < ids.length; i++) {
      if (seen[ids[i]]) return false;
    }
    for (i = 0; i < ids.length; i++) seen[ids[i]] = true;
    return true;
  }

  function nextUpIcon() {
    return <?php echo wp_json_encode( function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'queue' ) : '' ); ?>;
  }
  function somedayIcon() {
    return <?php echo wp_json_encode( function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'bookmark' ) : '' ); ?>;
  }
  function sawItIcon() {
    return <?php echo wp_json_encode( function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'eye' ) : '' ); ?>;
  }
  function lovedIcon() {
    return <?php echo wp_json_encode( function_exists( 'abh_library_action_icon' ) ? abh_library_action_icon( 'heart' ) : '' ); ?>;
  }
  function paintShelf(html, nextup) {
    if (!html && !nextup) return;
    var created = false;
    Array.prototype.forEach.call(document.querySelectorAll(".abh-shelf"), function (shelf) {
      if (shelf.classList.contains("is-picks") || shelf.classList.contains("is-home") || shelf.classList.contains("is-modal")) return;
      if (shelf.closest && (shelf.closest("#abh-conjure-modal") || shelf.closest("#abh-nextup-modal"))) return;
      var row = shelf.querySelector(".abh-shelf-row");
      if (!row) {
        var empty = shelf.querySelector(".abh-shelf-empty");
        var rail = shelf.querySelector(".abh-shelf-someday-rail") || shelf;
        var stage = document.createElement("div");
        stage.className = "abh-shelf-stage";
        stage.innerHTML = '<div class="abh-shelf-row"></div>';
        if (empty && empty.parentNode) empty.parentNode.replaceChild(stage, empty);
        else {
          var railConjure = rail.querySelector(".abh-shelf-rail-conjure");
          if (railConjure) rail.insertBefore(stage, railConjure);
          else rail.appendChild(stage);
        }
        row = stage.querySelector(".abh-shelf-row");
        created = true;
      }
      if (html) row.innerHTML = html;
      shelf.classList.add("is-sortable");
    });
    if (typeof window.abhPaintNextUpModal === "function") {
      window.abhPaintNextUpModal(nextup || html || "");
    }
    if (created) document.dispatchEvent(new CustomEvent("abh-shelf-rows-updated"));
    if (typeof window.abhShelfPaint === "function") window.abhShelfPaint();
    if (typeof window.abhPaintNextUpDock === "function") window.abhPaintNextUpDock();
  }
  function leaveConjureToSomeday() {
    var url = wrap.getAttribute("data-someday") || "";
    if (inModal && typeof window.abhCloseConjureModal === "function") {
      window.abhCloseConjureModal();
    }
    if (!url) return;
    try {
      var next = new URL(url, window.location.origin);
      var here = window.location;
      var samePath = here.pathname.replace(/\/$/, "") === next.pathname.replace(/\/$/, "");
      var hereQ = new URLSearchParams(here.search);
      var nextQ = next.searchParams;
      if (samePath && hereQ.get("unwatched") === "1" && (nextQ.get("unwatched") === "1" || !nextQ.has("unwatched"))) {
        return;
      }
    } catch (err) {}
    window.location.href = url;
  }
  function dropResultCard(card) {
    if (!card || !card.parentNode) return;
    var gone = {};
    filmIds(null, card).forEach(function (id) { gone[id] = true; });
    function keep(item) {
      return !filmIds(item).some(function (id) { return gone[id]; });
    }
    resultItems = resultItems.filter(keep);
    sessionItems = sessionItems.filter(keep);
    var last = results.querySelectorAll(".movie-tile:not(.is-leaving)").length <= 1;
    card.classList.add("is-leaving");
    window.setTimeout(function () {
      if (card.parentNode) card.parentNode.removeChild(card);
      if (last) leaveConjureToSomeday();
    }, 280);
  }
  function openNextUpFromConjure(html, card, nextup) {
    paintShelf(html || "", nextup || "");
    if (inModal) {
      if (typeof window.abhCloseConjureModal === "function") {
        window.abhCloseConjureModal();
      }
      if (typeof window.abhOpenNextUpModal === "function") {
        window.abhOpenNextUpModal();
      }
      return;
    }
    dropResultCard(card);
  }

  // A film queued from its own page, while this desk is docked, has to leave
  // the held results the same way a Next Up tap on the tile would. No
  // animation and no jump to Someday: the member is still on the film page.
  function dropFilm(movieId, tmdb) {
    movieId = String(movieId || "").replace(/\D/g, "");
    tmdb = String(tmdb || "").replace(/\D/g, "");
    if ((!movieId || movieId === "0") && !tmdb) return false;
    var gone = {};
    if (tmdb) gone["t:" + tmdb] = true;
    if (movieId && movieId !== "0") gone["p:" + movieId] = true;
    function keep(item, card) {
      return !filmIds(item, card).some(function (id) { return gone[id]; });
    }
    resultItems = resultItems.filter(function (item) { return keep(item, null); });
    sessionItems = sessionItems.filter(function (item) { return keep(item, null); });
    Array.prototype.slice.call(results.querySelectorAll(".movie-tile")).forEach(function (card) {
      if (keep(null, card)) return;
      if (card.parentNode) card.parentNode.removeChild(card);
    });
    if (!resultItems.length) {
      if (typeof window.abhClearConjureDesk === "function") {
        window.abhClearConjureDesk();
      }
      return true;
    }
    captureDesk();
    return true;
  }

  function itemTmdb(item) {
    var raw = item && (item.tmdb != null && item.tmdb !== "" ? item.tmdb : item.tmdb_id);
    var tmdb = String(raw || "").replace(/\D/g, "");
    return tmdb === "0" ? "" : tmdb;
  }

  function buildResultCard(item, i) {
    var card = document.createElement("div");
    card.className = "movie-tile";
    card.style.animationDelay = (i * 80) + "ms";
    var entryId = String((item && item.entry_id) || "").replace(/\D/g, "");
    if (entryId === "0") entryId = "";
    var movieId = String((item && (item.movie_post_id || item.movieId)) || "").replace(/\D/g, "");
    if (movieId === "0") movieId = "";
    var tmdb = itemTmdb(item);
    card.dataset.entryId = entryId;
    card.dataset.movieId = movieId;
    card.dataset.tmdb = tmdb;
    var poster = item.poster
      ? '<img src="' + item.poster + '" alt="' + escHtml(item.title) + '" loading="lazy">'
      : '<span class="abh-library-tile-poster-empty">' + escHtml((item.title || "?").charAt(0)) + '</span>';
    var trailer = String(item.trailer || "").replace(/[^A-Za-z0-9_-]/g, "");
    var preview = item.synopsis
      ? '<span class="abh-syn-preview"><span class="abh-syn-preview-copy">' + escHtml(item.synopsis) + '</span></span>'
      : "";
    var play = "";
    if (trailer) {
      play = '<button type="button" class="abh-taste-trailer" data-trailer="' + escAttr(trailer) + '" aria-label="' + escAttr("Play trailer: " + (item.title || "Trailer")) + '"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><polygon points="8.2,5.8 18.2,12 8.2,18.2" fill="currentColor"/></svg><span class="abh-icon-tip" aria-hidden="true">Trailer</span></button>';
    }
    var href = escAttr(item.entry_url || item.permalink || '#');
    var label = item.title || "Movie";
    var watchLabel = "Where to watch: " + label;
    var cueLabel = "Synopsis of " + label;
    var avail = item.avail_html
      ? '<a class="abh-taste-avail" href="' + href + '" aria-label="' + escAttr(watchLabel) + '">' + item.avail_html + '</a>'
      : "";
    var cue = preview
      ? '<a class="abh-taste-listing-cue" href="' + href + '" aria-label="' + escAttr(cueLabel) + '"><span aria-hidden="true">&hellip;</span></a>'
      : "";
    var tmdbAttr = escAttr(tmdb);
    var movieAttr = escAttr(movieId);
    var mine = item.mine_html || "";
    function gateBtn(cls, label, title, copy, icon) {
      return '<button type="button" class="abh-icon-btn abh-conjure-act ' + cls + ' abh-login-gate" data-login-title="' + escAttr(title) + '" data-login-copy="' + escAttr(copy) + '" aria-label="' + escAttr(label) + '" aria-pressed="false">' + icon + '<span class="abh-icon-tip" aria-hidden="true">' + escHtml(label) + '</span></button>';
    }
    function liveBtn(cls, label, on, icon) {
      var extra = on ? " abh-icon-btn-active" : "";
      return '<button type="button" class="abh-icon-btn abh-conjure-act ' + cls + extra + '" data-tmdb="' + tmdbAttr + '" data-movie-id="' + movieAttr + '" aria-label="' + escAttr(label) + '" aria-pressed="' + (on ? "true" : "false") + '">' + icon + '<span class="abh-icon-tip" aria-hidden="true">' + escHtml(label) + '</span></button>';
    }
    function statusBtn(cls, label, on, icon) {
      var extra = " abh-icon-btn-locked" + (on ? " abh-icon-btn-active" : "");
      var tip = on ? label + " — change this on the film page" : label;
      return '<button type="button" class="abh-icon-btn abh-conjure-act ' + cls + extra + '" data-tmdb="' + tmdbAttr + '" data-movie-id="' + movieAttr + '" aria-label="' + escAttr(label) + '" aria-pressed="' + (on ? "true" : "false") + '" aria-disabled="true" tabindex="-1">' + icon + '<span class="abh-icon-tip" aria-hidden="true">' + escHtml(tip) + '</span></button>';
    }
    var someday, nextup, sawIt, loved;
    if (isSample()) {
      someday = gateBtn("abh-conjure-someday", "Someday", "Save it to your Someday Stack", "Join free and this film waits on your stack.", somedayIcon());
      nextup = gateBtn("abh-conjure-nextup", "Next Up", "Save it to Next up", "Join free and this film waits in your queue.", nextUpIcon());
      sawIt = gateBtn("abh-conjure-saw", "Saw it", "Mark it as seen", "Join free to log films you have seen.", sawItIcon());
      loved = gateBtn("abh-conjure-loved", "Saw it, loved it!", "Mark it as loved", "Join free to keep the films you love.", lovedIcon());
    } else {
      var onStack = !!(item && item.on_someday);
      var onQueue = !!(item && item.queued);
      var onSaw = !!(item && item.watched);
      var onLoved = !!(item && item.loved);
      someday = statusBtn("abh-conjure-someday", "Someday", onStack, somedayIcon());
      nextup = onQueue
        ? statusBtn("abh-conjure-nextup", "Next Up", true, nextUpIcon())
        : liveBtn("abh-conjure-nextup", "Next Up", false, nextUpIcon());
      sawIt = statusBtn("abh-conjure-saw", "Saw it", onSaw, sawItIcon());
      loved = statusBtn("abh-conjure-loved", "Saw it, loved it!", onLoved, lovedIcon());
    }
    card.innerHTML =
      '<div class="abh-library-tile-poster">' +
      '<a class="poster-link" href="' + href + '">' +
      poster + preview +
      '</a>' + avail + cue + play +
      '<div class="abh-taste-actions">' + someday + nextup + sawIt + loved + '</div>' +
      '</div>' +
      mine +
      '<div class="abh-library-tile-meta">' +
      '<a class="abh-library-tile-title" href="' + href + '">' + escHtml(item.title) + '</a>' +
      (item.year ? '<span class="abh-library-tile-year">' + escHtml(item.year) + '</span>' : '') +
      tilePillsHtml(item) +
      '</div>';
    function bindPick(btn, save) {
      if (!btn) return;
      ["pointerup", "click"].forEach(function (type) {
        btn.addEventListener(type, function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
          save(btn);
        });
      });
    }
    card.querySelectorAll(".abh-conjure-someday").forEach(function (btn) {
      if (btn.classList.contains("abh-login-gate") || btn.classList.contains("abh-icon-btn-locked")) return;
      bindPick(btn, saveConjureSomeday);
    });
    card.querySelectorAll(".abh-conjure-nextup").forEach(function (btn) {
      if (btn.classList.contains("abh-login-gate") || btn.classList.contains("abh-icon-btn-locked")) return;
      bindPick(btn, saveConjureNextup);
    });
    return card;
  }

  function tilePillsHtml(item) {
    var pills = (item && item.relevance_parts) || [];
    if (!pills.length) return "";
    return '<div class="abh-conjure-tile-pills">' + pills.map(function (p) {
      var id = String( p.id || p.label || "" ).trim();
      return '<button type="button" class="abh-conjure-pill is-active" data-value="' + escAttr(id) + '">' + escHtml(p.label) + '</button>';
    }).join("") + '</div>';
  }

  function itemHasTag(item, tagId, tagLabel) {
    var parts = (item && item.relevance_parts) || [];
    tagId = String(tagId || "").trim().toLowerCase();
    tagLabel = String(tagLabel || "").trim().toLowerCase();
    return parts.some(function (p) {
      var id = String(p.id || "").trim().toLowerCase();
      var lab = String(p.label || "").trim().toLowerCase();
      return (tagId && (id === tagId || lab === tagId)) || (tagLabel && (id === tagLabel || lab === tagLabel));
    });
  }

  function rememberItems(items) {
    items.forEach(function (item) {
      var seen = {};
      filmIds(item).forEach(function (id) { seen[id] = true; });
      if (!Object.keys(seen).length) return;
      var i;
      for (i = 0; i < sessionItems.length; i++) {
        var ids = filmIds(sessionItems[i]);
        var hit = ids.some(function (id) { return seen[id]; });
        if (hit) {
          sessionItems[i] = item;
          return;
        }
      }
      sessionItems.push(item);
    });
  }

  function uniqueFilms(items) {
    var seen = {};
    var out = [];
    (items || []).forEach(function (item) {
      if (!takeFilm(item, null, seen)) return;
      out.push(item);
    });
    return out;
  }

  function noteShown(items) {
    if (isSample()) return;
    var ids = [];
    (items || []).forEach(function (item) {
      var pid = parseInt(item && item.movie_post_id ? item.movie_post_id : "0", 10);
      if (pid && ids.indexOf(pid) === -1) ids.push(pid);
    });
    if (!ids.length) return;
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: {"Content-Type":"application/x-www-form-urlencoded"},
      body: "action=abh_library_conjure_shown&nonce=" + encodeURIComponent(nonce) + "&ids=" + encodeURIComponent(ids.join(","))
    }).catch(function () {});
  }

  function paintResults(items, opts) {
    opts = opts && typeof opts === "object" ? opts : {};
    items = uniqueFilms(items);
    resultItems = items.slice();
    rememberItems(items);
    results.innerHTML = "";
    items.forEach(function (item, i) {
      results.appendChild(buildResultCard(item, i));
    });
    if (opts.note !== false) noteShown(items);
    if (inModal) captureDesk();
    paintDeskStatus();
  }

  function renderResults(resp) {
    results.innerHTML = "";
    resultItems = [];
    if (resp && resp.error) {
      results.innerHTML = '<p class="abh-conjure-empty">Something went wrong. Try again.</p>';
      return;
    }
    if (!resp || !resp.success || !resp.data || !resp.data.items || !resp.data.items.length) {
      if ((resp && resp.data && resp.data.need_services) || (mineFilterOn() && !hasMineServices())) {
        results.innerHTML = servicesEmptyHtml(resp);
        return;
      }
      results.innerHTML = '<p class="abh-conjure-empty">No matches—try loosening the filters.</p>';
      return;
    }
    paintResults(resp.data.items);
  }

  function refillFromTag(tagId, tagLabel) {
    if (refillBusy || !tagId) return;
    tagId = String(tagId).trim();
    if (!tagId) return;
    tagLabel = (tagLabel || "").trim();
    statusFromVibe = tagLabel || tagId;
    selected.moods = [tagId];
    setWantedMoods([tagId]);
    var cards = Array.prototype.slice.call(results.querySelectorAll(".movie-tile"));
    if (!cards.length) return;
    var slotCount = Math.max(4, cards.length);
    var keptIds = {};
    var next = [];
    cards.forEach(function (card, i) {
      var ids = cardTagIds(card);
      var has = ids.indexOf(tagId) > -1 || (tagLabel && ids.indexOf(tagLabel) > -1);
      if (has && resultItems[i]) {
        if (!takeFilm(resultItems[i], card, keptIds)) return;
        next.push(resultItems[i]);
      }
    });
    sessionItems.forEach(function (item) {
      if (next.length >= slotCount) return;
      if (!itemHasTag(item, tagId, tagLabel)) return;
      if (!takeFilm(item, null, keptIds)) return;
      next.push(item);
    });
    var holes = slotCount - next.length;
    if (!holes) {
      paintResults(next);
      return;
    }
    var exclude = [];
    next.forEach(function (item) {
      var pid = parseInt(item.movie_post_id || "0", 10);
      var eid = parseInt(item.entry_id || "0", 10);
      if (pid) exclude.push(String(pid));
      if (eid) exclude.push(String(eid));
    });
    refillBusy = true;
    var body = "action=abh_library_conjure&nonce=" + encodeURIComponent(nonce);
    body += "&moods=" + encodeURIComponent(tagId);
    body += "&limit=" + encodeURIComponent(String(Math.min(20, holes + 4)));
    if (exclude.length) body += "&exclude=" + encodeURIComponent(exclude.join(","));
    body += scopeParams();
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: {"Content-Type":"application/x-www-form-urlencoded"},
      body: body
    })
    .then(function (r) { return r.json(); })
    .then(function (resp) {
      refillBusy = false;
      var incoming = (resp && resp.success && resp.data && resp.data.items) ? resp.data.items : [];
      incoming.forEach(function (item) {
        if (next.length >= slotCount) return;
        if (!takeFilm(item, null, keptIds)) return;
        next.push(item);
      });
      if (next.length) paintResults(next);
      else {
        results.innerHTML = "";
        paintDeskStatus();
      }
    })
    .catch(function () {
      refillBusy = false;
    });
  }

  function maybeReveal() {
    if (!sparkleDone || pendingResp === null) return;
    var flyer = hubFlightNode() || btn;
    var first = flyer ? flyer.getBoundingClientRect() : null;
    wrap.classList.remove("is-casting", "is-blowing");
    wrap.classList.add("is-revealed");
    restoreWand();
    renderResults(pendingResp);
    pendingResp = null;
    flyHubIntoPlace(first);
  }

  // The modal plays the trailer over its own card, and the overlay carries its
  // own close button: the card's X sits under the video, and the film page's
  // lightbox puts the way out on the video for the same reason. The iframe goes
  // into a stage of its own so the button outlives it.
  function playConjureTrailer(key, title) {
    key = String(key || "").replace(/[^A-Za-z0-9_-]/g, "");
    if (!key) return;
    var src = "https://www.youtube-nocookie.com/embed/" + encodeURIComponent(key) + "?rel=0&autoplay=1";
    var modalRoot = document.getElementById("abh-conjure-modal");
    var box = modalRoot ? modalRoot.querySelector(".abh-conjure-trailer") : null;
    var trailerStage = box ? box.querySelector(".abh-conjure-trailer-stage") : null;
    var cardEl = modalRoot ? modalRoot.querySelector(".abh-conjure-modal-card") : null;
    if (inModal && box && cardEl) {
      var host = trailerStage || box;
      var frame = document.createElement("iframe");
      frame.src = src;
      frame.title = title || "Trailer";
      frame.setAttribute("allow", "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share");
      frame.setAttribute("allowfullscreen", "");
      frame.style.cssText = "position:absolute;inset:0;width:100%;height:100%;border:0;display:block;";
      host.innerHTML = "";
      host.appendChild(frame);
      if (trailerStage) {
        trailerStage.style.cssText = "position:absolute;inset:0;width:auto;height:auto;overflow:hidden;border-radius:16px;";
      }
      box.hidden = false;
      box.style.cssText = "display:block;position:absolute;top:0;left:0;right:0;bottom:0;width:100%;height:100%;z-index:20;background:#000;overflow:visible;border-radius:16px;";
      cardEl.style.position = "relative";
      cardEl.style.overflow = "visible";
      cardEl.classList.add("is-playing-trailer");
      return;
    }
    if (typeof window.abhOpenVideoLightbox === "function") {
      window.abhOpenVideoLightbox(src, title || "Trailer");
    }
  }

  function eventFrom(e, sel) {
    var path = [];
    if (e && typeof e.composedPath === "function") {
      try { path = e.composedPath(); } catch (err) { path = []; }
    }
    if (!path.length) {
      var node = e && e.target;
      while (node) {
        path.push(node);
        node = node.parentElement || node.parentNode;
        if (node && node.nodeType !== 1) node = node.parentElement;
      }
    }
    var i;
    for (i = 0; i < path.length; i++) {
      if (path[i] && path[i].nodeType === 1 && path[i].matches && path[i].matches(sel)) return path[i];
    }
    var el = e && e.target;
    if (el && el.nodeType !== 1) el = el.parentElement;
    return el && el.closest ? el.closest(sel) : null;
  }

  function cardTmdb(btn) {
    var card = btn && btn.closest ? btn.closest(".movie-tile") : null;
    var raw = (btn && (btn.getAttribute("data-tmdb") || btn.dataset.tmdb)) || (card && (card.dataset.tmdb || card.getAttribute("data-tmdb"))) || "";
    var tmdb = String(raw).replace(/\D/g, "");
    return tmdb === "0" ? "" : tmdb;
  }

  function cardEntry(btn) {
    var card = btn && btn.closest ? btn.closest(".movie-tile") : null;
    var raw = (card && (card.dataset.entryId || card.getAttribute("data-entry-id"))) || "";
    var id = String(raw).replace(/\D/g, "");
    return id === "0" ? "" : id;
  }

  function cardMovieId(btn) {
    var card = btn && btn.closest ? btn.closest(".movie-tile") : null;
    var raw = (btn && (btn.getAttribute("data-movie-id") || btn.dataset.movieId)) || (card && (card.dataset.movieId || card.getAttribute("data-movie-id"))) || "";
    var id = String(raw).replace(/\D/g, "");
    return id === "0" ? "" : id;
  }

  function cardPath(btn) {
    var card = btn && btn.closest ? btn.closest(".movie-tile") : null;
    var link = card && card.querySelector("a.poster-link, a.abh-library-tile-title");
    var href = (link && link.getAttribute("href")) || "";
    return href && href !== "#" ? href : "";
  }

  function fillSaveIds(body, btn) {
    var tmdb = cardTmdb(btn);
    var entryId = cardEntry(btn);
    var movieId = cardMovieId(btn);
    var path = cardPath(btn);
    if (tmdb) body.set("tmdb_id", tmdb);
    if (entryId) body.set("entry_id", entryId);
    if (movieId) body.set("movie_post_id", movieId);
    if (path) body.set("path", path);
    return !!(tmdb || entryId || movieId || path);
  }

  function noteConjureSave(data) {
    if (data && data.data && data.data.counts && typeof window.abhNoteLibraryCounts === "function") {
      window.abhNoteLibraryCounts(data.data.counts, data.data.item);
    }
  }

  function saveConjureSomeday(somedayBtn) {
    if (!somedayBtn || somedayBtn.disabled) return;
    var turningOff = somedayBtn.classList.contains("abh-icon-btn-active");
    somedayBtn.disabled = true;
    somedayBtn.style.opacity = ".4";
    var somedayBody = new URLSearchParams();
    somedayBody.set("action", "abh_save_library");
    somedayBody.set("nonce", nonce);
    somedayBody.set("watched", "0");
    somedayBody.set("queued", "0");
    if (turningOff) somedayBody.set("remove", "1");
    if (!fillSaveIds(somedayBody, somedayBtn)) {
      somedayBtn.disabled = false;
      somedayBtn.style.opacity = "";
      return;
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: somedayBody.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      somedayBtn.disabled = false;
      somedayBtn.style.opacity = "";
      if (data && data.success) {
        noteConjureSave(data);
        somedayBtn.classList.toggle("abh-icon-btn-active", !turningOff);
        somedayBtn.setAttribute("aria-pressed", turningOff ? "false" : "true");
      }
    }).catch(function () { somedayBtn.disabled = false; somedayBtn.style.opacity = ""; });
  }

  function saveConjureNextup(nextupBtn) {
    if (!nextupBtn || nextupBtn.disabled) return;
    nextupBtn.disabled = true;
    nextupBtn.style.opacity = ".4";
    var body = new URLSearchParams();
    body.set("action", "abh_save_library");
    body.set("nonce", nonce);
    body.set("queued", "1");
    body.set("queue_origin", "catalog");
    body.set("return_shelf", "1");
    if (!fillSaveIds(body, nextupBtn)) {
      nextupBtn.disabled = false;
      nextupBtn.style.opacity = "";
      return;
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (data && data.success && data.data && data.data.queue_full) {
        nextupBtn.disabled = false;
        nextupBtn.style.opacity = "";
        if (typeof window.abhOpenQueueFull === "function") {
          window.abhOpenQueueFull(data.data.items || [], cardTmdb(nextupBtn), function (saved) {
            openNextUpFromConjure(
              saved && saved.data ? saved.data.shelf_html || "" : "",
              nextupBtn.closest(".movie-tile"),
              saved && saved.data ? saved.data.nextup_html || "" : ""
            );
          }, { from: nextupBtn, queue_origin: "catalog" });
        }
        return;
      }
      if (data && data.success) {
        openNextUpFromConjure(
          (data.data && data.data.shelf_html) || "",
          nextupBtn.closest(".movie-tile"),
          (data.data && data.data.nextup_html) || ""
        );
      } else { nextupBtn.disabled = false; nextupBtn.style.opacity = ""; }
    }).catch(function () { nextupBtn.disabled = false; nextupBtn.style.opacity = ""; });
  }

  function saveConjureSaw(sawBtn) {
    if (!sawBtn || sawBtn.disabled) return;
    var turningOff = sawBtn.classList.contains("abh-icon-btn-active");
    if (turningOff && window.abhConfirmWatchedToSomeday && !window.abhConfirmWatchedToSomeday()) return;
    sawBtn.disabled = true;
    sawBtn.style.opacity = ".4";
    var body = new URLSearchParams();
    body.set("action", "abh_library_mark_watch");
    body.set("nonce", nonce);
    body.set("watched", turningOff ? "0" : "1");
    if (!fillSaveIds(body, sawBtn)) {
      sawBtn.disabled = false;
      sawBtn.style.opacity = "";
      return;
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (data && data.success) {
        noteConjureSave(data);
        dropResultCard(sawBtn.closest(".movie-tile"));
      } else {
        sawBtn.disabled = false;
        sawBtn.style.opacity = "";
      }
    }).catch(function () { sawBtn.disabled = false; sawBtn.style.opacity = ""; });
  }

  function saveConjureLoved(lovedBtn) {
    if (!lovedBtn || lovedBtn.disabled) return;
    lovedBtn.disabled = true;
    lovedBtn.style.opacity = ".4";
    var body = new URLSearchParams();
    body.set("action", "abh_library_toggle_love");
    body.set("nonce", nonce);
    if (!fillSaveIds(body, lovedBtn)) {
      lovedBtn.disabled = false;
      lovedBtn.style.opacity = "";
      return;
    }
    fetch(ajax, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (data) {
      if (data && data.success) {
        noteConjureSave(data);
        dropResultCard(lovedBtn.closest(".movie-tile"));
      } else {
        lovedBtn.disabled = false;
        lovedBtn.style.opacity = "";
      }
    }).catch(function () { lovedBtn.disabled = false; lovedBtn.style.opacity = ""; });
  }

  function onConjurePick(e) {
    if (e && e.button) return false;
    if (!wrap.classList.contains("is-revealed")) return false;
    var gateBtnHit = eventFrom(e, ".abh-taste-actions .abh-login-gate");
    if (gateBtnHit && wrap.contains(gateBtnHit)) return false;
    var nextupBtn = eventFrom(e, ".abh-conjure-nextup");
    if (nextupBtn && wrap.contains(nextupBtn)) {
      if (nextupBtn.classList.contains("abh-login-gate")) return false;
      e.preventDefault();
      e.stopPropagation();
      if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();
      saveConjureNextup(nextupBtn);
      return true;
    }
    return false;
  }

  wrap.addEventListener("pointerdown", function (e) {
    var filmLink = eventFrom(e, "a.poster-link, a.abh-library-tile-title, a.abh-taste-listing-cue, a.abh-taste-avail");
    if (filmLink && filmLink.getAttribute("href") && filmLink.getAttribute("href") !== "#") {
      captureDesk();
    }
  }, true);

  wrap.addEventListener("pointerup", onConjurePick, true);

  wrap.addEventListener("click", function (e) {
    if (onConjurePick(e)) return;
    if (!wrap.classList.contains("is-revealed")) return;
    var filmLink = eventFrom(e, "a.poster-link, a.abh-library-tile-title, a.abh-taste-listing-cue, a.abh-taste-avail");
    if (filmLink && filmLink.getAttribute("href") && filmLink.getAttribute("href") !== "#") {
      captureDesk();
    }
    var play = eventFrom(e, ".abh-taste-trailer");
    if (play) {
      e.preventDefault();
      e.stopPropagation();
      var tile = play.closest(".movie-tile");
      var name = tile ? ((tile.querySelector(".abh-library-tile-title") || {}).textContent || "") : "";
      playConjureTrailer(play.getAttribute("data-trailer") || "", name || "Trailer");
      return;
    }
    var pill = eventFrom(e, ".abh-conjure-tile-pills .abh-conjure-pill");
    if (!pill) return;
    e.preventDefault();
    var card = pill.closest(".movie-tile");
    if (!card) return;
    var tagId = pill.getAttribute("data-value") || "";
    var tagLabel = (pill.textContent || "").trim();
    refillFromTag(tagId || tagLabel, tagLabel);
  }, true);

  function runConjure() {
    if (!btn || isLocked()) return;
    btn.disabled = true;
    results.innerHTML = "";
    pendingResp = null;
    statusFromVibe = "";
    castFromLabel = drawFromLabel();
    burstSparkles();

    setWantedMoods(selected.moods);
    var body = "action=abh_library_conjure&nonce=" + encodeURIComponent(nonce);
    if (selected.moods.length) body += "&moods=" + encodeURIComponent(selected.moods.join(","));
    var sendRandom = fromRandom;
    fromRandom = false;
    if (sendRandom) body += "&random=1";
    var sendFrom = pinFrom;
    pinFrom = "";
    if (!sendFrom && hintPinFrom) {
      var usedHint = selected.moods.some(function (mood) {
        return hintPinMoods.indexOf(mood) > -1;
      });
      if (usedHint) sendFrom = hintPinFrom;
    }
    if (hintPinFrom) {
      hintPinFrom = "";
      hintPinMoods = [];
      if (typeof window.abhClearSomedayPills === "function") window.abhClearSomedayPills();
    }
    if (sendFrom) body += "&from=" + encodeURIComponent(sendFrom);
    body += scopeParams();

    fetch(ajax, {
      method: "POST",
      headers: {"Content-Type":"application/x-www-form-urlencoded"},
      body: body
    })
    .then(function (r) { return r.json(); })
    .then(function (resp) {
      pendingResp = resp;
      maybeReveal();
    })
    .catch(function () {
      pendingResp = { error: true };
      maybeReveal();
    });
  }

  btn.addEventListener("click", function () {
    if (isLocked()) return;
    if (btn.disabled) return;
    if (wrap.classList.contains("is-revealed")) {
      resetWheel();
      paintDeskStatus();
      return;
    }
    if (selected.moods.length < 1) fromRandom = true;
    runConjure();
  });
  var filtersToggle = wrap.querySelector(".abh-conjure-filters-toggle");
  if (filtersToggle) {
    filtersToggle.addEventListener("click", function () {
      var on = wrap.classList.toggle("is-rail-open");
      filtersToggle.setAttribute("aria-pressed", on ? "true" : "false");
      filtersToggle.setAttribute("aria-expanded", on ? "true" : "false");
    });
    wrap.addEventListener("click", function (e) {
      if (!wrap.classList.contains("is-rail-open")) return;
      if (e.target.closest(".abh-conjure-rail, .abh-conjure-deskbar")) return;
      wrap.classList.remove("is-rail-open");
      filtersToggle.setAttribute("aria-pressed", "false");
      filtersToggle.setAttribute("aria-expanded", "false");
    });
  }
  function resetWheel() {
    var wasRevealed = wrap.classList.contains("is-revealed");
    var modalRoot = wrap.closest("#abh-conjure-modal");
    pinFrom = "";
    dropArrivalParams();
    clearSparkleTimers();
    wrap.classList.remove("is-casting", "is-blowing", "is-revealed", "is-bloom-cycle", "is-iris-blink");
    statusFromVibe = "";
    castFromLabel = "";
    if (sparkleLayer) sparkleLayer.innerHTML = "";
    results.innerHTML = "";
    resultItems = [];
    sessionItems = [];
    pendingResp = null;
    clearHubFlight();
    restoreWand();
    if (typeof window.abhClearConjureDesk === "function") {
      window.abhClearConjureDesk();
    }
    if (wasRevealed && orbitPillCount() < 1 && modalRoot && !modalRoot.hidden && !modalRoot.classList.contains("is-docked")) {
      loadFilters();
    } else {
      layoutOrbit();
    }
    syncAdvancedOpen();
    paintDeskStatus();
    paintHub();
  }

  function slimDeskItem(item) {
    if (!item || typeof item !== "object") return null;
    var parts = Array.isArray(item.relevance_parts) ? item.relevance_parts : [];
    return {
      entry_id: item.entry_id || 0,
      movie_post_id: item.movie_post_id || 0,
      tmdb: item.tmdb || 0,
      title: String(item.title || ""),
      year: String(item.year || ""),
      poster: String(item.poster || ""),
      trailer: String(item.trailer || ""),
      synopsis: String(item.synopsis || ""),
      permalink: String(item.permalink || ""),
      entry_url: String(item.entry_url || item.permalink || ""),
      avail_html: String(item.avail_html || ""),
      on_someday: !!item.on_someday,
      queued: !!item.queued,
      watched: !!item.watched,
      loved: !!item.loved,
      relevance_parts: parts
    };
  }

  function writeDesk(snap) {
    if (!snap) return null;
    var packed = {
      items: (snap.items || []).map(slimDeskItem).filter(Boolean),
      sessionItems: (snap.sessionItems || []).map(slimDeskItem).filter(Boolean),
      moods: Array.isArray(snap.moods) ? snap.moods.slice() : [],
      avail: Array.isArray(snap.avail) ? snap.avail.slice() : [],
      seen: !!snap.seen,
      tone: typeof snap.tone === "number" ? snap.tone : 50,
      scare: typeof snap.scare === "number" ? snap.scare : 50,
      year_from: typeof snap.year_from === "number" ? snap.year_from : yearSpan().min,
      year_to: typeof snap.year_to === "number" ? snap.year_to : yearSpan().max
    };
    if (!packed.items.length) return null;
    packed.items.forEach(function (item) {
      item.avail_html = "";
      item.synopsis = "";
    });
    packed.sessionItems.forEach(function (item) {
      item.avail_html = "";
      item.synopsis = "";
    });
    if (window.abhConjureDeskStore) {
      return window.abhConjureDeskStore.write(packed);
    }
    try {
      sessionStorage.setItem("abh_conjure_desk_v1", JSON.stringify(packed));
      return packed;
    } catch (err) {}
    return null;
  }

  function captureDesk() {
    if (!wrap.classList.contains("is-revealed") || !resultItems.length) {
      return null;
    }
    var avail = [];
    wrap.querySelectorAll(".abh-conjure-scope-btn[aria-pressed='true']").forEach(function (bit) {
      var key = bit.getAttribute("data-avail") || "";
      if (key) avail.push(key);
    });
    var seen = wrap.querySelector(".abh-conjure-seen");
    var snap = writeDesk({
      items: resultItems,
      sessionItems: sessionItems,
      moods: selected.moods,
      avail: avail,
      seen: includeOn(seen),
      tone: toneValue(),
      scare: scareValue(),
      year_from: yearFromValue(),
      year_to: yearToValue(),
      fromLabel: statusFromVibe || castFromLabel || drawFromLabel()
    });
    writeAdvancedPrefs();
    return snap;
  }

  function restoreDesk(snap) {
    if (!snap || !snap.items || !snap.items.length) {
      return false;
    }
    // Locked Conjure must stay on the unlock note — never replay a desk from
    // another account / earlier session on top of it.
    if (isLocked()) {
      return false;
    }
    try {
      clearSparkleTimers();
      selected.moods = Array.isArray(snap.moods) ? snap.moods.slice() : [];
      wrap.querySelectorAll(".abh-conjure-scope-btn").forEach(function (bit) {
        var key = bit.getAttribute("data-avail") || "";
        var on = Array.isArray(snap.avail) && snap.avail.indexOf(key) > -1;
        bit.setAttribute("aria-pressed", on ? "true" : "false");
      });
      var seen = wrap.querySelector(".abh-conjure-seen");
      if (seen) setOption(seen, !!snap.seen);
      syncIncludeClasses();
      setTone(snap.tone);
      setScare(snap.scare);
      setYears(
        typeof snap.year_from === "number" ? snap.year_from : yearSpan().min,
        typeof snap.year_to === "number" ? snap.year_to : yearSpan().max
      );
      wrap.classList.remove("is-casting", "is-blowing", "is-awaiting");
      wrap.classList.add("is-revealed");
      castFromLabel = snap.fromLabel || drawFromLabel();
      statusFromVibe = "";
      playRevealedIrisThenBloom();
      sessionItems = Array.isArray(snap.sessionItems) ? snap.sessionItems.slice() : [];
      paintResults(snap.items, { note: false });
      restoreWand();
      if (btn) btn.disabled = isLocked();
      writeAdvancedPrefs();
      syncAdvancedOpen();
      return true;
    } catch (err) {
      return false;
    }
  }

  function visiblePills() {
    return Array.prototype.slice.call(wrap.querySelectorAll(".abh-conjure-filters .abh-conjure-pill")).filter(function (pill) {
      return pill.style.visibility !== "hidden";
    });
  }

  if (randomBtn) {
    randomBtn.addEventListener("click", function () {
      if (isLocked() || !featureReady("random")) return;
      if (wrap.classList.contains("is-casting")) return;
      resetWheel();
      pickRandomPills();
      syncConjureBtn();
    });
  }

  if (clearBtn) {
    clearBtn.addEventListener("click", function () {
      if (wrap.classList.contains("is-revealed")) {
        results.innerHTML = "";
        return;
      }
      fromRandom = false;
      selected.moods = [];
      wrap.querySelectorAll(".abh-conjure-pill.is-active").forEach(function (pill) {
        pill.classList.remove("is-active");
      });
      resetWheel();
    });
  }

  function escHtml(s) {
    var box = document.createElement("textarea");
    box.innerHTML = String(s == null ? "" : s);
    var d = document.createElement("div");
    d.textContent = box.value;
    return d.innerHTML;
  }
  function escAttr(s) {
    return s.replace(/&/g,"&amp;").replace(/"/g,"&quot;").replace(/</g,"&lt;").replace(/>/g,"&gt;");
  }

  wrap._abhConjure = {
    applyMood: applyMood,
    layoutOrbit: layoutOrbit,
    reset: function () {
      fromRandom = false;
      selected.moods = [];
      wrap.querySelectorAll(".abh-conjure-pill.is-active").forEach(function (pill) {
        pill.classList.remove("is-active");
      });
      var advanced = wrap.querySelector(".abh-conjure-advanced");
      if (advanced) advanced.open = false;
      defaultScope();
      emptyPills();
      appliedHints = false;
      hintPinFrom = "";
      hintPinMoods = [];
      resetWheel();
      syncAdvancedOpen();
    },
    addMood: function (mood, label) {
      if (!applyMood(mood, label)) return;
      syncConjureBtn();
      layoutOrbit();
      paintDeskStatus();
    },
    setPin: function (id) {
      pinFrom = String(id || "").replace(/\D/g, "");
    },
    setArrival: function (mood, label) {
      arrivalMood = String(mood || "").trim();
      arrivalLabel = String(label || "").trim();
    },
    setScope: function (scope) {
      wrap._abhStreamScope = {
        from_streaming: !!(scope && (scope.from_streaming === "1" || scope.from_streaming === 1 || scope.from_streaming === true)),
        stream: (scope && scope.stream) ? String(scope.stream) : "",
        svc: (scope && scope.svc) ? String(scope.svc) : "",
        exclusive: !!(scope && (scope.exclusive === "1" || scope.exclusive === 1 || scope.exclusive === true))
      };
      selected.moods = [];
      if (isLocked()) emptyPills();
      else loadFilters();
    },
    setLocked: setLocked,
    noteStack: noteStack,
    syncFeatures: syncFeatures,
    captureDesk: captureDesk,
    restoreDesk: restoreDesk,
    dropFilm: dropFilm,
    syncAdvancedOpen: syncAdvancedOpen,
    applyStoredFilters: applyStoredFilters
  };
  applyDefaultAvail();
  syncUnlocks();
  applyStoredFilters();
  paintHub();
  syncServicesNote();
  syncAdvancedOpen();
  syncVibeLock();
  paintDeskStatus();
  loadFilters();
  return wrap._abhConjure;
}
window.abhConjureBind = abhConjureBind;

document.addEventListener("DOMContentLoaded", function () {
  Array.prototype.forEach.call(document.querySelectorAll(".abh-conjure"), function (el) {
    if (el.closest("#abh-conjure-modal")) return;
    abhConjureBind(el);
  });
});
</script>
	<?php
}, 100 );

if ( ! function_exists( 'abh_conjure_wand_urls' ) ) {
function abh_conjure_wand_urls() {
	$ver = '26';
	return array(
		'rest' => plugins_url( 'icons/conjure-wand-rest.png', __DIR__ . '/library-actions.php' ) . '?v=' . $ver,
		'cast' => plugins_url( 'icons/conjure-wand-cast.png', __DIR__ . '/library-actions.php' ) . '?v=' . $ver,
	);
}
}

if ( ! function_exists( 'abh_conjure_wand_markup' ) ) {
function abh_conjure_wand_markup( $px = 24 ) {
	$urls = abh_conjure_wand_urls();
	$px   = max( 12, (int) $px );
	return '<span class="abh-conjure-wand" aria-hidden="true">'
		. '<img class="abh-conjure-wand-rest" src="' . esc_url( $urls['rest'] ) . '" alt="" width="' . $px . '" height="' . $px . '">'
		. '<img class="abh-conjure-wand-cast" src="' . esc_url( $urls['cast'] ) . '" alt="" width="' . $px . '" height="' . $px . '">'
		. '</span>';
}
}

if ( ! function_exists( 'abh_conjure_aperture_url' ) ) {
function abh_conjure_aperture_url() {
	return plugins_url( 'icons/conjure-shutter-strip.png', __DIR__ . '/library-actions.php' ) . '?v=5';
}
}

if ( ! function_exists( 'abh_conjure_aperture_modal_url' ) ) {
function abh_conjure_aperture_modal_url() {
	return plugins_url( 'icons/conjure-shutter-strip-modal.png', __DIR__ . '/library-actions.php' ) . '?v=1';
}
}

if ( ! function_exists( 'abh_conjure_aperture_markup' ) ) {
function abh_conjure_aperture_markup( $px = 24, $bloom = true ) {
	$core = '<span class="abh-iris-strip"></span>';
	if ( $bloom ) {
		$core .= '<span class="abh-aperture-bloom" aria-hidden="true"><span></span><span></span><span></span></span>';
	}
	return '<span class="abh-conjure-wand abh-conjure-aperture" aria-hidden="true">' . $core . '</span>';
}
}

if ( ! function_exists( 'abh_conjure_shutter_cycle_keyframes' ) ) {
function abh_conjure_shutter_cycle_keyframes( $name, $from_pct, $to_pct, $frames = 45 ) {
	$step = '-webkit-animation-timing-function:step-end;animation-timing-function:step-end;';
	$pos  = static function ( $y ) use ( $step ) {
		$y = rtrim( rtrim( sprintf( '%.4f', $y ), '0' ), '.' );
		return 'background-position:0 ' . $y . '%;' . $step;
	};
	$pct  = static function ( $t ) {
		return rtrim( rtrim( sprintf( '%.4f', $t ), '0' ), '.' );
	};
	$css  = '@keyframes ' . $name . '{0%,' . $from_pct . '%{' . $pos( 0 ) . '}';
	$span = $to_pct - $from_pct;
	$last = max( 1, $frames - 1 );
	for ( $i = 0; $i < $frames; $i++ ) {
		$css .= $pct( $from_pct + ( $i / $last ) * $span ) . '%{' . $pos( ( $i / $last ) * 100 ) . '}';
	}
	$css .= $to_pct . '%,100%{' . $pos( 100 ) . '}}';
	return $css;
}
}

if ( ! function_exists( 'abh_conjure_aperture_css' ) ) {
function abh_conjure_aperture_css() {
	$url    = esc_url( abh_conjure_aperture_url() );
	$modal  = esc_url( function_exists( 'abh_conjure_aperture_modal_url' ) ? abh_conjure_aperture_modal_url() : $url );
	$frames = 45;
	$steps  = $frames - 1;
	$size   = '100% ' . ( $frames * 100 ) . '%';
	$paint  = 'background-color:transparent;background-image:url(' . $url . ');background-repeat:no-repeat;background-size:' . $size . ';background-position:0 0;';
	$mpaint = 'background-image:url(' . $modal . ');';
	return '.abh-conjure-aperture,.abh-conjure-btn .abh-conjure-wand.abh-conjure-aperture,#abh-conjure-modal .abh-conjure-btn .abh-conjure-wand.abh-conjure-aperture,#abh-conjure-dock .abh-conjure-wand.abh-conjure-aperture{position:relative;display:block;width:100%;height:100%;max-height:100%;min-height:0;flex:none;aspect-ratio:1/1;box-sizing:border-box;background:transparent;transform-origin:50% 50%;overflow:hidden;border-radius:50%;}'
		. '.abh-conjure-aperture .abh-iris-strip,#abh-conjure-dock .abh-iris-strip,#abh-conjure-modal .abh-iris-strip,.abh-conjure-btn .abh-iris-strip{position:absolute;left:0;top:0;right:0;bottom:0;display:block;width:100%;height:100%;margin:0;padding:0;pointer-events:none;-webkit-mask-image:none;mask-image:none;' . $paint . '}'
		. '#abh-conjure-modal .abh-iris-strip,.abh-conjure-btn .abh-iris-strip{' . $mpaint . '}'
		. '@keyframes abh-shutter-play{from{background-position:0 0}to{background-position:0 100%}}'
		. abh_conjure_shutter_cycle_keyframes( 'abh-shutter-glance', 82, 90, $frames )
		. abh_conjure_shutter_cycle_keyframes( 'abh-shutter-idle', 89, 98, $frames )
		. '.abh-conjure.is-casting .abh-iris-strip,#abh-conjure-dock.is-pop .abh-iris-strip,#abh-conjure-dock.is-idle-blink .abh-iris-strip{animation:abh-shutter-play .95s steps(' . $steps . ') forwards;}'
		. '#abh-conjure-dock.is-pop .abh-iris-strip{animation-duration:.55s;}'
		. '#abh-conjure-dock .abh-conjure-aperture{transform:rotate(var(--abh-idle-from,0deg));}'
		. '@keyframes abh-iris-idle-quarter{from{transform:rotate(var(--abh-idle-from,0deg))}to{transform:rotate(var(--abh-idle-to,-90deg))}}'
		. '#abh-conjure-dock.is-idle-turn .abh-conjure-aperture{animation:abh-iris-idle-quarter var(--abh-idle-dur,.7s) cubic-bezier(.22,1,.36,1) 1 forwards;}'
		. 'body.abh-conjure-modal-open #abh-conjure-dock:not(.is-pop) .abh-iris-strip{animation:none;}'
		. '.abh-conjure.is-revealed .abh-iris-strip{animation:abh-shutter-idle 12s infinite;}'
		. '.abh-conjure.is-revealed.is-rising .abh-iris-strip{animation:none;}'
		. '.abh-conjure.is-revealed.is-iris-blink .abh-iris-strip{animation:abh-shutter-play .95s steps(' . $steps . ') forwards;}'
		. '#abh-conjure-dock.is-pop .abh-conjure-aperture{animation:abh-reel-turn .55s ease-in-out 1;}'
		. '@keyframes abh-iris-cast{from{transform:rotate(0deg)}to{transform:rotate(-360deg)}}'
		. '.abh-conjure.is-casting .abh-conjure-aperture{animation:abh-iris-cast .95s cubic-bezier(.15,.75,.25,1) forwards;}'
		. '@keyframes abh-iris-rise{from{transform:rotate(0deg)}to{transform:rotate(-360deg)}}'
		. '.abh-conjure.is-revealed.is-rising .abh-conjure-aperture{animation:abh-iris-rise 1.05s cubic-bezier(.22,1,.36,1) 1;}'
		. '@keyframes abh-reel-turn{from{transform:rotate(0deg)}to{transform:rotate(-360deg)}}'
		. '.abh-conjure-aperture .abh-aperture-bloom{position:absolute;left:50%;top:50%;width:32%;height:32%;margin:-16% 0 0 -16%;border-radius:50%;pointer-events:none;z-index:4;background:radial-gradient(circle,rgba(255,255,255,.95) 0%,rgba(255,224,138,.7) 36%,rgba(244,193,90,.28) 58%,transparent 76%);opacity:0;transform:scale(.2);animation:abh-aperture-bloom 6s ease-in-out infinite;}'
		. '.abh-conjure-aperture .abh-aperture-bloom > span{position:absolute;left:50%;top:50%;width:22%;height:22%;margin:-11% 0 0 -11%;border-radius:50%;background:#fff8dc;box-shadow:0 0 5px 2px rgba(244,193,90,.85);opacity:0;}'
		. '.abh-conjure-aperture .abh-aperture-bloom > span:nth-child(1){--a:20deg;animation:abh-aperture-mote 6s ease-in-out infinite;}'
		. '.abh-conjure-aperture .abh-aperture-bloom > span:nth-child(2){--a:150deg;animation:abh-aperture-mote 6s ease-in-out infinite .08s;}'
		. '.abh-conjure-aperture .abh-aperture-bloom > span:nth-child(3){--a:260deg;animation:abh-aperture-mote 6s ease-in-out infinite .14s;}'
		. '@keyframes abh-aperture-bloom{0%{opacity:0;transform:scale(.18)}10%{opacity:.95;transform:scale(1)}20%{opacity:0;transform:scale(.2)}100%{opacity:0;transform:scale(.18)}}'
		. '@keyframes abh-aperture-mote{0%{opacity:0;transform:rotate(var(--a,0deg)) translate(0) scale(.3)}8%{opacity:1;transform:rotate(var(--a,0deg)) translate(50%) scale(1)}18%,100%{opacity:0;transform:rotate(var(--a,0deg)) translate(95%) scale(.2)}}'
		. '@keyframes abh-aperture-pulse{0%,100%{opacity:.42;transform:scale(.72)}50%{opacity:.95;transform:scale(1)}}'
		. '@keyframes abh-aperture-pulse-mote{0%,100%{opacity:.2;transform:rotate(var(--a,0deg)) translate(38%) scale(.55)}50%{opacity:.9;transform:rotate(var(--a,0deg)) translate(55%) scale(1)}}'
		. '#abh-conjure-modal .abh-aperture-bloom{animation:abh-aperture-pulse 1.8s ease-in-out infinite;}'
		. '#abh-conjure-modal .abh-aperture-bloom > span:nth-child(1){animation:abh-aperture-pulse-mote 1.8s ease-in-out infinite;}'
		. '#abh-conjure-modal .abh-aperture-bloom > span:nth-child(2){animation:abh-aperture-pulse-mote 1.8s ease-in-out infinite .18s;}'
		. '#abh-conjure-modal .abh-aperture-bloom > span:nth-child(3){animation:abh-aperture-pulse-mote 1.8s ease-in-out infinite .32s;}'
		. '#abh-conjure-modal .abh-conjure.is-casting .abh-aperture-bloom,#abh-conjure-modal .abh-conjure.is-rising .abh-aperture-bloom,#abh-conjure-modal .abh-conjure.is-iris-blink .abh-aperture-bloom,#abh-conjure-modal .abh-conjure.is-revealed:not(.is-bloom-cycle) .abh-aperture-bloom{visibility:hidden;animation:none;opacity:0;}'
		. '#abh-conjure-modal .abh-conjure.is-revealed.is-bloom-cycle .abh-aperture-bloom{visibility:visible;animation:abh-aperture-bloom 6s ease-in-out infinite;}'
		. '#abh-conjure-modal .abh-conjure.is-revealed.is-bloom-cycle .abh-aperture-bloom > span:nth-child(1){animation:abh-aperture-mote 6s ease-in-out infinite;}'
		. '#abh-conjure-modal .abh-conjure.is-revealed.is-bloom-cycle .abh-aperture-bloom > span:nth-child(2){animation:abh-aperture-mote 6s ease-in-out infinite .08s;}'
		. '#abh-conjure-modal .abh-conjure.is-revealed.is-bloom-cycle .abh-aperture-bloom > span:nth-child(3){animation:abh-aperture-mote 6s ease-in-out infinite .14s;}'
		. '#abh-conjure-dock.is-pop .abh-aperture-bloom,body.abh-conjure-modal-open #abh-conjure-dock .abh-aperture-bloom{visibility:hidden;animation:none;}'
		. '@media (prefers-reduced-motion:reduce){#abh-conjure-dock .abh-conjure-aperture,#abh-conjure-dock.is-pop .abh-conjure-aperture,#abh-conjure-dock.is-idle-turn .abh-conjure-aperture,.abh-conjure.is-casting .abh-conjure-aperture,.abh-conjure.is-revealed.is-rising .abh-conjure-aperture,#abh-conjure-dock .abh-iris-strip,.abh-conjure.is-casting .abh-iris-strip,#abh-conjure-dock.is-pop .abh-iris-strip,#abh-conjure-dock.is-idle-blink .abh-iris-strip,.abh-conjure.is-revealed .abh-iris-strip,.abh-conjure.is-revealed.is-iris-blink .abh-iris-strip,.abh-aperture-bloom,.abh-aperture-bloom > span{animation:none;}.abh-aperture-bloom{opacity:0;}}';
}
}

if ( ! function_exists( 'abh_conjure_reel_url' ) ) {
function abh_conjure_reel_url() {
	return plugins_url( 'icons/conjure-reel.png', __DIR__ . '/library-actions.php' ) . '?v=1';
}
}

if ( ! function_exists( 'abh_conjure_reel_markup' ) ) {
function abh_conjure_reel_markup() {
	return '<span class="abh-conjure-wand abh-conjure-reel" aria-hidden="true"></span>';
}
}

if ( ! function_exists( 'abh_conjure_reel_css' ) ) {
function abh_conjure_reel_css() {
	$url = esc_url( abh_conjure_reel_url() );
	return '.abh-conjure-reel{display:block;flex:0 0 auto;box-sizing:border-box;background:#fff;transform-origin:50% 50%;'
		. '-webkit-mask-image:url(' . $url . ');-webkit-mask-repeat:no-repeat;-webkit-mask-position:center;-webkit-mask-size:contain;'
		. 'mask-image:url(' . $url . ');mask-repeat:no-repeat;mask-position:center;mask-size:contain;mask-mode:alpha;}'
		. '#abh-conjure-dock .abh-conjure-reel{--abh-reel-glance-duration:16s;--abh-reel-glance-delay:5s;animation:abh-reel-glance var(--abh-reel-glance-duration) ease-in-out var(--abh-reel-glance-delay) infinite;}'
		. 'body.abh-conjure-modal-open #abh-conjure-dock:not(.is-pop) .abh-conjure-reel{animation:none;}'
		. '#abh-conjure-dock.is-pop .abh-conjure-reel{animation:abh-reel-turn .55s ease-in-out 1;}'
		. '.abh-conjure.is-revealed.is-rising .abh-conjure-reel{animation:abh-reel-turn 1.05s cubic-bezier(.22,1,.36,1) 1;}'
		. '@keyframes abh-reel-turn{from{transform:rotate(0deg)}to{transform:rotate(-360deg)}}'
		. '@keyframes abh-reel-glance{0%,82%{transform:rotate(0deg)}90%{transform:rotate(-360deg)}100%{transform:rotate(-360deg)}}'
		. '.abh-conjure.is-revealed .abh-conjure-reel{animation:abh-reel-spin 6s ease-in-out infinite;}'
		. '@keyframes abh-reel-spin{0%,78%{transform:rotate(0deg)}100%{transform:rotate(-360deg)}}'
		. '@media (prefers-reduced-motion:reduce){#abh-conjure-dock .abh-conjure-reel,#abh-conjure-dock.is-pop .abh-conjure-reel,.abh-conjure.is-casting .abh-conjure-reel,.abh-conjure.is-revealed .abh-conjure-reel,.abh-conjure.is-revealed.is-rising .abh-conjure-reel{animation:none;}}';
}
}

if ( ! function_exists( 'abh_conjure_bolt_markup' ) ) {
function abh_conjure_bolt_markup() {
	return '<span class="abh-conjure-bolt" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" focusable="false"><path fill="currentColor" d="M13.2 2 5 13.4h6.05L8.7 22 19.2 9.4h-6.2L13.2 2z"/></svg></span>';
}
}

if ( ! function_exists( 'abh_conjure_disc_icon_markup' ) ) {
function abh_conjure_disc_icon_markup() {
	return '<svg class="abh-conjure-disc-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false">'
		. '<path fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" d="M12.45 12.22L12.5 12.37L12.52 12.54L12.48 12.73L12.39 12.92L12.25 13.1L12.05 13.25L11.81 13.36L11.53 13.43L11.22 13.43L10.9 13.37L10.58 13.23L10.27 13.02L10.0 12.73L9.77 12.39L9.62 11.98L9.53 11.53L9.54 11.05L9.64 10.56L9.84 10.08L10.15 9.62L10.54 9.22L11.03 8.88L11.59 8.63L12.2 8.49L12.86 8.46L13.53 8.55L14.19 8.78L14.82 9.13L15.39 9.61L15.88 10.21L16.26 10.9L16.51 11.67L16.63 12.5L16.58 13.35L16.38 14.21L16.01 15.03L15.49 15.79L14.82 16.46L14.03 17.02L13.12 17.42L12.14 17.66L11.1 17.72L10.05 17.58L9.02 17.25L8.05 16.73L7.17 16.03L6.41 15.16L5.82 14.15L5.41 13.03L5.21 11.83L5.22 10.59L5.47 9.35L5.94 8.16L6.64 7.05L7.53 6.07L8.61 5.25L9.84 4.63L11.18 4.24L12.59 4.09L14.03 4.2L15.44 4.58L16.79 5.21L18.02 6.09L19.08 7.19L19.94 8.49L20.57 9.94L20.92 11.5L20.99 13.12L20.77 14.75L20.25 16.33L19.44 17.82L18.36 19.15L17.04 20.28"/>'
		. '</svg>';
}
}

if ( ! function_exists( 'abh_conjure_hub_face_markup' ) ) {
function abh_conjure_hub_face_markup( $px = 24, $bloom = true ) {
	return function_exists( 'abh_conjure_aperture_markup' ) ? abh_conjure_aperture_markup( $px, $bloom ) : ( function_exists( 'abh_conjure_reel_markup' ) ? abh_conjure_reel_markup() : ( function_exists( 'abh_conjure_wand_markup' ) ? abh_conjure_wand_markup( $px ) : '' ) );
}
}

if ( ! function_exists( 'abh_conjure_disc_face_css' ) ) {
function abh_conjure_disc_face_css( $sel, $hover = '' ) {
	$sel = trim( (string) $sel );
	if ( $sel === '' ) {
		return '';
	}
	return '';
}
}

if ( ! function_exists( 'abh_conjure_dock_markup' ) ) {
function abh_conjure_dock_markup() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	$guest   = ! is_user_logged_in();
	$stack   = function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0;
	$need    = function_exists( 'abh_conjure_stack_need' ) ? abh_conjure_stack_need() : 10;
	// The wand opens before ten films. Featured tags fill the wheel until Someday takes over.
	$ready   = true;
	$prog       = $guest ? null : ( function_exists( 'abh_stack_progression' ) ? abh_stack_progression( $stack ) : null );
	$tooltip    = ( $guest || $ready )
		? __( 'Conjure', 'abh' )
		: ( $prog && ! empty( $prog['tooltip'] ) ? $prog['tooltip'] : __( 'Add ten films to your Someday Stack', 'abh' ) );
	$teaser     = $prog && ! empty( $prog['teaser'] ) ? (string) $prog['teaser'] : '';
	$open_label = $guest
		? $tooltip
		: ( $ready
			? trim( __( 'Conjure', 'abh' ) . ( $teaser !== '' ? '. ' . $teaser : '' ) )
			: $tooltip );
	$tier_key   = $prog && ! empty( $prog['tier_key'] ) ? (string) $prog['tier_key'] : '';
	ob_start();
	?>
<div id="abh-conjure-dock" class="<?php echo $ready ? 'is-ready' : 'is-locked'; ?>" data-abh-conjure-skin="104" data-stack="<?php echo esc_attr( (string) $stack ); ?>" data-need="<?php echo esc_attr( (string) $need ); ?>" data-tier="<?php echo esc_attr( $tier_key ); ?>" aria-label="<?php echo esc_attr( $open_label ); ?>" data-label-open="<?php echo esc_attr__( 'Conjure', 'abh' ); ?>" data-label-return="<?php echo esc_attr__( 'Return to Conjure results', 'abh' ); ?>" data-label-locked="<?php echo esc_attr__( 'Add ten films to your Someday Stack', 'abh' ); ?>">
  <button type="button" class="abh-conjure-dock-open" aria-label="<?php echo esc_attr( $open_label ); ?>" title="<?php echo esc_attr( $tooltip ); ?>" aria-describedby="abh-conjure-dock-tip">
    <span class="abh-conjure-dock-wrap">
      <span class="abh-conjure-dock-mark" aria-hidden="true"><?php echo abh_conjure_hub_face_markup( 44, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
      <span class="abh-conjure-dock-flash" aria-hidden="true"></span>
      <span class="abh-conjure-dock-sparkles" aria-hidden="true"></span>
    </span>
    <span class="abh-conjure-dock-tooltip" id="abh-conjure-dock-tip"><?php echo esc_html( $tooltip ); ?></span>
  </button>
</div>
	<?php
	return (string) ob_get_clean();
}
}

add_action( "wp_footer", function () {
	if ( is_admin() ) {
		return;
	}
	if ( ! function_exists( 'abh_library_conjure_markup' ) ) {
		return;
	}
	$stack = function_exists( 'abh_library_conjure_stack_count' ) ? abh_library_conjure_stack_count() : 0;
	?>
<style id="abh-conjure-modal-css" data-abh-conjure-skin="160">
#abh-conjure-modal{position:fixed;inset:0;z-index:100091;display:flex;align-items:center;justify-content:center;padding:24px 16px;background:rgba(6,12,16,.84);overflow:auto;}
#abh-conjure-modal[hidden]{display:none!important;}
#abh-conjure-modal .abh-conjure-modal-card{position:relative;overflow:hidden;display:flex;flex-direction:row;justify-content:stretch;box-sizing:border-box;width:min(1120px,100%);height:min(720px,calc(100vh - 48px));max-height:min(720px,calc(100vh - 48px));margin:0 auto;padding:0;border:1px solid rgba(201,140,40,.5);border-radius:16px;background:#13202a;box-shadow:0 24px 64px rgba(0,0,0,.55);}
#abh-conjure-modal:has(.abh-conjure.is-revealed){align-items:center;overflow:hidden;}
#abh-conjure-modal .abh-conjure-modal-card:has(.abh-conjure.is-revealed){height:min(720px,calc(100vh - 48px));max-height:min(720px,calc(100vh - 48px));overflow:hidden;padding:0;margin:0 auto;}
#abh-conjure-modal .abh-conjure-modal-stage:has(.abh-conjure.is-revealed){flex:0 0 auto;padding-top:0;}
#abh-conjure-modal .abh-conjure.is-revealed{flex:1 1 auto;height:100%;min-height:0;}
#abh-conjure-modal .abh-conjure-modal-card:focus{outline:none;}
#abh-conjure-modal .abh-conjure-modal-close{position:static;flex:0 0 auto;z-index:3;width:32px;height:32px;margin:0 0 0 auto;padding:0;border:0;border-radius:999px;background:transparent;color:#8aa0ae;font-size:1.5rem;line-height:1;cursor:pointer;transition:background .2s,color .2s,transform .15s;}
#abh-conjure-modal .abh-conjure-modal-close:hover,#abh-conjure-modal .abh-conjure-modal-close:focus-visible{background:#F4C15A;color:#1a2a35;transform:scale(1.08);outline:none;}
#abh-conjure-modal .abh-conjure-modal-close:focus-visible{outline:2px solid #F4C15A;outline-offset:2px;}
#abh-conjure-modal .abh-conjure-modal-stage{flex:1 1 auto;min-height:0;width:100%;padding:0;display:flex;justify-content:stretch;align-items:stretch;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure{display:flex!important;flex-direction:row!important;align-items:stretch!important;width:100%;height:100%;min-height:0;margin:0;padding:0;overflow:hidden;}
#abh-conjure-modal .abh-conjure-rail{position:relative;z-index:20;width:170px;flex:0 0 170px;display:flex;flex-direction:column;overflow:visible;padding:14px 12px;border-right:1px solid #1a2332;box-sizing:border-box;pointer-events:auto;}
#abh-conjure-modal .abh-conjure-rail-label{margin:0 0 8px;color:#8aa0ae;font-size:9px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;}
#abh-conjure-modal .abh-conjure-rail-divider{height:1px;margin:10px 0;background:#1a2332;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-includes,#abh-conjure-modal .abh-conjure-includes{display:flex!important;flex-direction:column!important;flex-wrap:nowrap!important;align-items:stretch!important;justify-content:flex-start!important;gap:2px;width:100%!important;max-width:none!important;height:auto!important;margin:0!important;padding:0!important;border:0!important;background:transparent!important;border-radius:0!important;position:relative;z-index:2;pointer-events:auto;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-include,#abh-conjure-modal .abh-conjure-include,#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-rail .abh-conjure-include{appearance:none;-webkit-appearance:none;display:flex!important;flex:0 0 auto!important;float:none!important;position:relative!important;top:auto!important;left:auto!important;right:auto!important;justify-content:flex-start;align-items:center;gap:7px;width:100%!important;height:auto!important;min-height:28px!important;margin:0!important;padding:4px 0!important;border:0!important;border-radius:0!important;background:transparent!important;color:#8aa0ae;font:inherit;font-size:11px;font-weight:600;line-height:1.2;text-align:left;white-space:nowrap;cursor:pointer;pointer-events:auto;box-shadow:none;}
#abh-conjure-modal .abh-conjure-include .abh-conjure-include-label{flex:1 1 auto;min-width:0;position:static;}
#abh-conjure-modal .abh-conjure-include .abh-conjure-check{position:static;flex:0 0 13px;}
#abh-conjure-modal .abh-conjure-include.is-current,#abh-conjure-modal .abh-conjure-include[aria-pressed="true"]{color:#F4C15A;background:transparent;}
#abh-conjure-modal .abh-conjure-include[aria-pressed="true"] .abh-conjure-check{background:#F4C15A;border-color:#F4C15A;}
#abh-conjure-modal .abh-conjure-include.is-disabled,#abh-conjure-modal .abh-conjure-include[aria-disabled="true"]{opacity:1;cursor:not-allowed;color:#556677;}
#abh-conjure-modal .abh-conjure-source-count{margin-left:auto;font-size:10px;color:#556677;font-weight:700;}
#abh-conjure-modal .abh-conjure-include[aria-pressed="true"] .abh-conjure-source-count{color:rgba(244,193,90,.45);}
#abh-conjure-modal .abh-conjure-scope{display:flex;flex-direction:column;align-items:stretch;width:100%;margin:0;padding:0;}
#abh-conjure-modal .abh-conjure-scope-avail{display:flex;flex-direction:column;align-items:stretch;gap:2px;}
#abh-conjure-modal .abh-conjure-scope-btn{display:flex;align-items:center;gap:7px;width:100%;margin:0;padding:4px 0;border:0;border-radius:0;background:transparent;color:#8aa0ae;font-size:10px;font-weight:600;justify-content:flex-start;white-space:normal;}
#abh-conjure-modal .abh-conjure-scope-btn[aria-pressed="true"]{background:transparent;border-color:transparent;color:#F4C15A;}
#abh-conjure-modal .abh-conjure-check{width:13px;height:13px;flex:0 0 13px;border:1px solid #2d4452;border-radius:3px;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure-scope-btn[aria-pressed="true"] .abh-conjure-check{background:#F4C15A;border-color:#F4C15A;}
#abh-conjure-modal .abh-conjure-scope-btn.is-disabled,#abh-conjure-modal .abh-conjure-scope-btn.abh-conjure-locked,#abh-conjure-modal .abh-conjure-include.is-disabled{cursor:not-allowed;}
#abh-conjure-modal .abh-conjure-scope-btn.is-disabled > *,#abh-conjure-modal .abh-conjure-scope-btn.abh-conjure-locked > *,#abh-conjure-modal .abh-conjure-include.is-disabled > *{opacity:.35;}
#abh-conjure-modal .abh-conjure-locked[data-tip],#abh-conjure-modal .abh-conjure-include.is-disabled[data-tip],#abh-conjure-modal .abh-conjure-control.locked-control[data-tip]{position:relative;z-index:1;overflow:visible;}
#abh-conjure-modal .abh-conjure-locked[data-tip]:hover,#abh-conjure-modal .abh-conjure-locked[data-tip].is-tip-armed,#abh-conjure-modal .abh-conjure-include.is-disabled[data-tip]:hover,#abh-conjure-modal .abh-conjure-include.is-disabled[data-tip].is-tip-armed,#abh-conjure-modal .abh-conjure-control.locked-control[data-tip]:hover,#abh-conjure-modal .abh-conjure-control.locked-control[data-tip].is-tip-armed{z-index:40;}
#abh-conjure-modal .abh-conjure-locked[data-tip]:hover::after,#abh-conjure-modal .abh-conjure-locked[data-tip].is-tip-armed::after,#abh-conjure-modal .abh-conjure-include.is-disabled[data-tip]:hover::after,#abh-conjure-modal .abh-conjure-include.is-disabled[data-tip].is-tip-armed::after,#abh-conjure-modal .abh-conjure-control.locked-control[data-tip]:hover::after,#abh-conjure-modal .abh-conjure-control.locked-control[data-tip].is-tip-armed::after{
content:attr(data-tip);position:absolute;left:calc(100% + 8px);top:50%;transform:translateY(-50%);z-index:50;width:max-content;max-width:180px;background:#1a2d3a;border:1px solid rgba(244,193,90,.45);border-radius:6px;padding:6px 8px;font-size:10px;font-weight:600;letter-spacing:0;text-transform:none;color:#e2e8f0;white-space:normal;line-height:1.35;pointer-events:none;box-shadow:0 8px 20px rgba(0,0,0,.45);opacity:1;
}
#abh-conjure-modal .abh-conjure-includes:has(.abh-conjure-include.is-disabled[data-tip]:hover),#abh-conjure-modal .abh-conjure-includes:has(.abh-conjure-include.is-disabled[data-tip].is-tip-armed){z-index:30;}
#abh-conjure-modal .abh-conjure-control.locked-control > :not(.abh-lock-overlay){opacity:.35;filter:none;pointer-events:none;}
#abh-conjure-modal .abh-conjure-control.locked-control .abh-lock-overlay{display:none;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-vibe-hint{display:none;margin:0;color:#556677;font-size:9px;line-height:1.3;}
#abh-conjure-modal .abh-conjure.is-vibes-locked .abh-conjure-rail .abh-conjure-vibe-hint{display:block;}
#abh-conjure-modal .abh-conjure-pill.is-active{border-color:#F4C15A;color:#F4C15A;background:rgba(244,193,90,.08);}
#abh-conjure-modal .abh-conjure-vibe-hint{display:none;margin:6px 0 0;color:#556677;font-size:9px;line-height:1.3;}
#abh-conjure-modal .abh-conjure.is-vibes-locked .abh-conjure-vibe-hint{display:block;}
#abh-conjure-modal .abh-conjure.is-vibes-locked .abh-conjure-filters .abh-conjure-pill{opacity:.4;pointer-events:none;}
#abh-conjure-modal .abh-conjure-tile-pills{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:6px;margin:10px 0 0;max-width:100%;flex:0 0 auto;position:relative;z-index:2;overflow:visible;}
#abh-conjure-modal .abh-conjure-tile-pills .abh-conjure-pill,
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-tile-pills .abh-conjure-pill,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-tile-pills .abh-conjure-pill{appearance:none;-webkit-appearance:none;position:static!important;left:auto!important;top:auto!important;transform:none!important;display:inline-flex!important;visibility:visible!important;opacity:1!important;float:none!important;width:auto!important;height:auto!important;max-width:100%;margin:0;padding:6px 10px!important;border:1.5px solid #F4C15A;border-radius:999px;background:rgba(244,193,90,.12);color:#F4C15A;font-size:.68rem!important;font-weight:600;line-height:1.25!important;white-space:nowrap;overflow:visible;flex:0 0 auto;pointer-events:auto;cursor:pointer;}
#abh-conjure-modal .abh-conjure-pool-count{margin:auto 0 0;padding-top:8px;border-top:1px solid #1a2332;color:#556677;font-size:10px;}
#abh-conjure-modal .abh-conjure-main{position:relative;z-index:1;flex:1 1 auto;min-width:0;min-height:0;display:flex;flex-direction:column;overflow:hidden;}
#abh-conjure-modal .abh-conjure-deskbar{display:flex;align-items:center;gap:8px;flex:0 0 auto;min-width:0;padding:10px 12px 10px 16px;border-bottom:1px solid #1a2332;}
#abh-conjure-modal .abh-conjure-status{min-width:0;flex:1 1 0;overflow:hidden;}
#abh-conjure-modal .abh-conjure-status-primary{display:block;margin:0;min-width:0;max-width:100%;color:#e8eff4;font-size:12px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#abh-conjure-modal .abh-conjure-status-secondary{display:none;}
#abh-conjure-modal .abh-conjure-filters-toggle{display:none;appearance:none;margin:0;padding:4px 10px;border:1px solid #2d4452;border-radius:14px;background:transparent;color:#8aa0ae;font:inherit;font-size:11px;cursor:pointer;}
#abh-conjure-modal .abh-conjure-results{flex:1 1 auto;min-height:0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));align-content:start;gap:12px;padding:12px 16px;margin:0;overflow:auto;}
#abh-conjure-modal .abh-conjure-results .movie-tile{width:auto;min-width:0;max-width:none;flex:none;}
#abh-conjure-modal .abh-conjure-results .abh-library-tile-poster,#abh-conjure-modal .abh-conjure-results .abh-library-tile-meta{width:100%;max-width:none;margin-left:0;margin-right:0;}
#abh-conjure-modal .abh-conjure-desk-actions{display:flex;align-items:center;justify-content:center;gap:12px;flex:0 0 auto;padding:0;}
#abh-conjure-modal .abh-conjure-desk-actions:has(.abh-conjure-nav[hidden]){display:none;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-advanced{display:flex;flex-direction:column;align-items:stretch;width:100%;margin:0;padding:0;border:0;background:transparent;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-advanced-toggle{display:none;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-advanced-body{display:block;padding:0;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-sliders{display:flex!important;flex-direction:column;width:100%;margin:0;padding:0;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-tone,#abh-conjure-modal .abh-conjure-rail .abh-conjure-scare,#abh-conjure-modal .abh-conjure-rail .abh-conjure-years{display:grid!important;width:100%;margin:0;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-axis{grid-template-columns:1fr 1fr;column-gap:6px;row-gap:2px;margin:0 0 8px;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-axis-label{font-size:8px;letter-spacing:.04em;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-axis-label.is-start{grid-column:1;grid-row:1;text-align:left;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-axis-label.is-end{grid-column:2;grid-row:1;text-align:right;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-axis-rail{grid-column:1 / -1;grid-row:2;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-rail .abh-conjure-sliders{display:flex!important;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-cloud,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-cloud{display:flex!important;flex:1 1 auto;min-height:0;width:100%;align-items:center;justify-content:center;overflow:hidden;position:relative;left:auto;top:auto;height:auto;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-orbit,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-orbit{display:block!important;position:relative;margin:0 auto;width:var(--abh-orbit-size,min(520px,90%))!important;height:var(--abh-orbit-size,min(520px,90%))!important;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-filters,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-filters{display:block!important;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-tools{display:block;pointer-events:none;z-index:9;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-random:not([hidden]),
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-clear:not([hidden]){display:inline-flex!important;pointer-events:auto;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-results,
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-desk-actions,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-results,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-desk-actions{display:none!important;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-pill,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-pill{position:absolute!important;left:50%;top:50%;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-hub,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-hub{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:92px;height:92px;pointer-events:auto;z-index:5;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-btn,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-btn{width:92px;height:92px;flex:0 0 92px;animation:none;}
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-aperture{animation:abh-iris-cast .95s cubic-bezier(.15,.75,.25,1) forwards;}
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pills{animation:abh-orbit-cast 1.25s cubic-bezier(.12,.7,.28,1) forwards;transform-origin:center center;}
@media (min-width:769px){
#abh-conjure-modal:has(.abh-conjure.is-casting.is-blowing) .abh-conjure-modal-card{overflow:visible;}
#abh-conjure-modal .abh-conjure.is-casting.is-blowing .abh-conjure-cloud,#abh-conjure-modal .abh-conjure.is-casting.is-blowing .abh-conjure-orbit{overflow:visible;}
#abh-conjure-modal .abh-conjure.is-casting.is-blowing .abh-conjure-filters .abh-conjure-pills{overflow:visible;}
#abh-conjure-modal .abh-conjure.is-casting.is-blowing:not(.is-locked) .abh-conjure-filters .abh-conjure-pill{animation:abh-pill-blow-orbit .85s cubic-bezier(.15,.75,.25,1) forwards;pointer-events:none;will-change:margin,opacity,filter;}
}
@keyframes abh-orbit-cast{0%{transform:rotate(0deg);opacity:1;filter:blur(0)}100%{transform:rotate(280deg);opacity:1;filter:blur(0)}}
@keyframes abh-pill-blow{0%{transform:translate(0,0) rotate(0deg) scale(1);opacity:1;filter:blur(0)}28%{opacity:1;filter:blur(0)}100%{transform:translate(var(--abh-blow-x,0px),var(--abh-blow-y,-56px)) rotate(var(--abh-blow-r,12deg)) scale(.82);opacity:0;filter:blur(6px)}}
@keyframes abh-pill-blow-orbit{0%{margin-left:0;margin-top:0;opacity:1;filter:blur(0)}22%{opacity:1;filter:blur(0)}100%{margin-left:var(--abh-blow-x,0px);margin-top:var(--abh-blow-y,-56px);opacity:0;filter:blur(6px)}}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-cloud{display:block!important;position:relative;left:auto;top:auto;width:100%;height:auto;min-height:0;margin:0 auto;padding:14px 0 0;overflow:visible;z-index:6;flex:0 0 auto;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-orbit{display:block!important;position:relative;width:92px!important;height:92px!important;min-height:92px;margin:0 auto;overflow:visible;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-hub{position:relative!important;left:auto!important;top:auto!important;transform:none!important;width:92px;height:92px;margin:0 auto;pointer-events:auto;z-index:5;overflow:visible;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-btn{width:92px;height:92px;flex:0 0 92px;animation:none;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-filters,
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-tools{display:none!important;}
#abh-conjure-modal:has(.abh-conjure.is-rising) .abh-conjure-modal-card{overflow:visible;}
#abh-conjure-modal .abh-conjure.is-revealed.is-rising .abh-conjure-main,
#abh-conjure-modal .abh-conjure.is-revealed.is-rising .abh-conjure-cloud,
#abh-conjure-modal .abh-conjure.is-revealed.is-rising .abh-conjure-orbit,
#abh-conjure-modal .abh-conjure.is-revealed.is-rising .abh-conjure-hub{overflow:visible;}
#abh-conjure-modal .abh-conjure.is-revealed.is-rising .abh-conjure-cloud{z-index:12;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-results .movie-tile{opacity:0;animation:abh-conjure-rise-in .85s cubic-bezier(.22,1,.36,1) forwards;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-results .movie-tile:nth-child(2){animation-delay:.07s;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-results .movie-tile:nth-child(3){animation-delay:.14s;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-results .movie-tile:nth-child(4){animation-delay:.21s;}
@keyframes abh-conjure-rise-in{from{opacity:0;transform:translateY(32px)}to{opacity:1;transform:none}}
#abh-conjure-modal .abh-conjure-results .abh-taste-actions{position:absolute;top:100%;left:0;right:0;bottom:auto;width:100%;max-width:214px;margin:-8px auto 0;padding:4px 8px;gap:2px;border-radius:999px;background:rgba(11,22,32,.62);-webkit-backdrop-filter:blur(8px) saturate(1.15);backdrop-filter:blur(8px) saturate(1.15);box-shadow:0 6px 18px rgba(0,0,0,.4);}
#abh-conjure-modal .abh-conjure-results .abh-library-tile-poster{margin-bottom:54px;}
#abh-conjure-modal .abh-conjure-results .abh-conjure-act{max-width:48px;background:transparent;}
#abh-conjure-modal .abh-conjure-modal-close{width:28px;height:28px;font-size:1.35rem;background:transparent;color:#8aa0ae;}
#abh-conjure-modal .abh-conjure.is-revealed > .abh-conjure-advanced,#abh-conjure-modal .abh-conjure.is-revealed > .abh-conjure-includes{position:static;width:auto;padding:0;margin:0;}
#abh-conjure-modal .abh-conjure-advanced{align-self:stretch;width:100%;margin:0 0 4px;padding:0 28px 0 0;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure-advanced-toggle{min-height:28px;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) > .abh-conjure-advanced{position:absolute;left:0;top:0;bottom:0;width:248px;z-index:9;align-items:stretch;justify-content:flex-start;margin:0;padding:10px 20px 12px 12px;box-sizing:border-box;overflow:visible;background:linear-gradient(90deg,#13202a 82%,rgba(19,32,42,0));}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) > .abh-conjure-advanced .abh-conjure-advanced-toggle{align-self:flex-start;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) > .abh-conjure-advanced .abh-conjure-advanced-body{display:flex;flex-direction:column;align-items:stretch;gap:8px;padding:8px 0 0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-cloud{padding-left:236px;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-scope{flex-direction:column;align-items:stretch;justify-content:flex-start;gap:8px;margin:0;padding:0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-scope-avail{flex-direction:column;align-items:stretch;gap:6px;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-scope-btn{width:100%;justify-content:flex-start;white-space:normal;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-sliders{width:100%;margin:0;padding:4px 0 0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-axis{grid-template-columns:1fr 1fr;column-gap:8px;row-gap:2px;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-axis-label{font-size:.55rem;letter-spacing:.05em;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-axis-label.is-start{grid-column:1;grid-row:1;text-align:left;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-axis-label.is-end{grid-column:2;grid-row:1;text-align:right;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-axis-rail{grid-column:1 / -1;grid-row:2;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-control{margin:0;}
#abh-conjure-modal .abh-conjure-scope{padding-right:0;margin:0 0 10px;flex:0 0 auto;}
#abh-conjure-modal .abh-conjure-services-note{margin:0 0 10px;font-size:.72rem;}
#abh-conjure-modal .abh-conjure-lede{display:block;flex:0 0 auto;margin:2px auto 0;max-width:36rem;padding:0 12px 2px;text-align:center;color:#8aa0ae;font-size:.8rem;font-weight:500;line-height:1.4;}
#abh-conjure-modal .abh-conjure-lede-count{color:#F4C15A;font-weight:700;font-variant-numeric:tabular-nums;}
#abh-conjure-modal .abh-conjure-lede-seen,#abh-conjure-modal .abh-conjure-lede-featured,#abh-conjure-modal .abh-conjure-lede-fill,#abh-conjure-modal .abh-conjure-lede-seen-only,#abh-conjure-modal .abh-conjure-lede-featured-seen{display:none;}
#abh-conjure-modal .abh-conjure.is-including-seen .abh-conjure-lede-seen{display:inline;}
#abh-conjure-modal .abh-conjure.is-including-featured .abh-conjure-lede-featured{display:inline;}
#abh-conjure-modal .abh-conjure.is-featured-fill .abh-conjure-lede-stack,#abh-conjure-modal .abh-conjure.is-seen-only .abh-conjure-lede-stack,#abh-conjure-modal .abh-conjure.is-featured-seen .abh-conjure-lede-stack{display:none;}
#abh-conjure-modal .abh-conjure.is-featured-fill .abh-conjure-lede-fill{display:inline;}
#abh-conjure-modal .abh-conjure.is-seen-only .abh-conjure-lede-seen-only{display:inline;}
#abh-conjure-modal .abh-conjure.is-featured-seen .abh-conjure-lede-featured-seen{display:inline;}
#abh-conjure-modal .abh-conjure-rail .abh-conjure-include:not(.is-disabled):hover{color:#e8eff4;}
#abh-conjure-modal .abh-conjure.is-revealed{position:relative;align-items:stretch;}
#abh-conjure-modal .abh-conjure.is-revealed > .abh-conjure-includes{position:absolute;top:0;right:0;width:min(38rem,calc(100% - 8.25rem));max-width:none;margin:0;}
#abh-conjure-modal .abh-conjure.is-sample .abh-conjure-includes{display:flex!important;}
#abh-conjure-modal .abh-conjure.is-sample .abh-conjure-include.abh-conjure-featured,
#abh-conjure-modal .abh-conjure.is-sample .abh-conjure-scope-btn:not(.is-disabled),
#abh-conjure-modal .abh-conjure.is-sample .abh-conjure-advanced input{
  pointer-events:none;
  cursor:default;
}
#abh-conjure-modal .abh-conjure-lede a{color:#F4C15A;font-weight:700;text-decoration:none;}
#abh-conjure-modal .abh-conjure-lede a:hover,#abh-conjure-modal .abh-conjure-lede a:focus-visible{text-decoration:underline;outline:none;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-lede,#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-lede{display:none;}
#abh-conjure-modal .abh-conjure.is-sample .abh-conjure-advanced{display:block;}
#abh-conjure-modal .abh-conjure-sample-note{display:none;margin:6px auto 0;max-width:36rem;padding:0 12px;text-align:center;}
#abh-conjure-modal .abh-conjure.is-sample .abh-conjure-sample-note{display:block;}
#abh-conjure-modal .abh-conjure-sample-note .abh-login-gate{appearance:none;-webkit-appearance:none;margin:0;padding:0;border:0;background:transparent;color:#9aa8b3!important;font:inherit;font-size:.8rem;font-weight:600;line-height:1.4;cursor:pointer;text-decoration:underline;text-underline-offset:2px;}
#abh-conjure-modal .abh-conjure-sample-note .abh-login-gate:hover,#abh-conjure-modal .abh-conjure-sample-note .abh-login-gate:focus-visible{color:#F4C15A!important;outline:none;}
#abh-conjure-modal .abh-conjure-hub{overflow:visible;}
#abh-conjure-modal .abh-conjure-hub-flash{position:absolute;inset:-12px;border-radius:50%;border:2px solid #FFE08A;box-shadow:0 0 22px 8px rgba(244,193,90,.85);opacity:0;pointer-events:none;z-index:2;}
#abh-conjure-modal .abh-conjure-hub-flash.is-fire{animation:abh-dock-flash .7s ease-out forwards;}
#abh-conjure-modal .abh-conjure-hub{overflow:visible;}
#abh-conjure-modal .abh-conjure-sparkles{z-index:6;overflow:visible;}
#abh-conjure-modal .abh-hub-spark{width:11px;height:11px;margin:-5px 0 0 -5px;border-radius:50%;background:#fff6d4;box-shadow:0 0 14px 6px rgba(244,193,90,1),0 0 26px 10px rgba(255,224,138,.9);opacity:0;animation:abh-dock-spark 1.05s ease-out forwards;}
#abh-conjure-modal .abh-hub-spark.is-star{width:18px;height:18px;margin:-9px 0 0 -9px;border-radius:0;clip-path:polygon(50% 0,62% 38%,100% 50%,62% 62%,50% 100%,38% 62%,0 50%,38% 38%);background:#fff;box-shadow:0 0 16px 7px rgba(244,193,90,.95);}
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-btn{box-shadow:0 0 0 3px #13202A,0 0 28px 12px rgba(244,193,90,.95);}
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-btn:not(:disabled):hover{transform:none;opacity:1;}
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-sparkles{z-index:10;}
@media (prefers-reduced-motion:reduce){#abh-conjure-modal .abh-hub-spark,#abh-conjure-modal .abh-conjure-hub-flash.is-fire,#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-btn{animation:none;}#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pills,#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pill{animation:none;opacity:0;filter:none;transform:none;}}
#abh-conjure-modal .abh-conjure-empty{display:block;justify-self:center;width:auto;max-width:92%;margin:28px auto;text-align:center;font-size:.95rem;font-weight:500;color:#c5d4dc;line-height:1.45;}
#abh-conjure-modal .abh-conjure-empty a,#abh-conjure-modal .abh-conjure-services-note a{color:#F4C15A;font-weight:700;text-decoration:none;}
#abh-conjure-modal .abh-conjure-empty a:hover,#abh-conjure-modal .abh-conjure-empty a:focus-visible,#abh-conjure-modal .abh-conjure-services-note a:hover,#abh-conjure-modal .abh-conjure-services-note a:focus-visible{text-decoration:underline;outline:none;}
#abh-conjure-modal .abh-conjure.is-awaiting .abh-conjure-advanced{margin:0 0 4px;}
#abh-conjure-modal .abh-conjure.is-revealed > .abh-conjure-advanced{display:flex;align-items:flex-start;width:100%;margin:0 0 8px;padding-right:min(40rem,calc(100% - 8.25rem));}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-advanced-toggle{min-height:38px;}
#abh-conjure-modal .abh-conjure-sliders{display:flex;flex-direction:column;gap:2px;width:min(560px,92%);margin:0 auto;padding:2px 0 6px;box-sizing:border-box;flex:0 0 auto;}
#abh-conjure-modal .abh-conjure-control[data-feature="mood"],#abh-conjure-modal .abh-conjure-control[data-feature="tone"],#abh-conjure-modal .abh-conjure-control[data-feature="scare"],#abh-conjure-modal .abh-conjure-control[data-feature="years"]{margin-bottom:0;}
#abh-conjure-modal .abh-conjure-control[data-feature="years"] .abh-conjure-sliders{padding-top:0;}
#abh-conjure-modal .abh-conjure-axis{display:grid;grid-template-columns:8.4rem minmax(0,1fr) 8.4rem;align-items:center;column-gap:14px;width:100%;margin:0;}
#abh-conjure-modal .abh-conjure-axis-label{display:block;color:#8aa0ae;font-size:.62rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;line-height:1.25;user-select:none;}
#abh-conjure-modal .abh-conjure-axis-label.is-start{text-align:right;}
#abh-conjure-modal .abh-conjure-axis-label.is-end{text-align:left;}
#abh-conjure-modal .abh-conjure-axis-rail{position:relative;display:flex;align-items:center;min-width:0;height:24px;}
#abh-conjure-modal .abh-conjure-axis-rail::before{content:"";position:absolute;left:50%;top:50%;width:2px;height:10px;margin:-5px 0 0 -1px;border-radius:1px;background:rgba(232,239,244,.38);pointer-events:none;z-index:0;}
#abh-conjure-modal .abh-conjure-axis-range{-webkit-appearance:none;appearance:none;position:relative;z-index:1;width:100%;height:24px;margin:0;padding:0;border:0;background:transparent;outline:none;box-shadow:none;cursor:pointer;--p:50%;}
#abh-conjure-modal .abh-conjure-axis-range::-webkit-slider-runnable-track{height:6px;border:0;border-radius:999px;background:linear-gradient(to right,#2a3d4a 0%,#2a3d4a min(var(--p),50%),#F4C15A min(var(--p),50%),#F4C15A max(var(--p),50%),#2a3d4a max(var(--p),50%),#2a3d4a 100%);}
#abh-conjure-modal .abh-conjure-axis-range::-webkit-slider-thumb{-webkit-appearance:none;appearance:none;width:18px;height:18px;margin-top:-6px;border:2px solid #13202a;border-radius:50%;background:#F4C15A;box-shadow:0 0 0 1px rgba(244,193,90,.55),0 2px 6px rgba(0,0,0,.35);cursor:pointer;}
#abh-conjure-modal .abh-conjure-axis-range::-moz-range-track{height:6px;border:0;border-radius:999px;background:linear-gradient(to right,#2a3d4a 0%,#2a3d4a min(var(--p),50%),#F4C15A min(var(--p),50%),#F4C15A max(var(--p),50%),#2a3d4a max(var(--p),50%),#2a3d4a 100%);}
#abh-conjure-modal .abh-conjure-axis-range::-moz-range-thumb{width:18px;height:18px;border:2px solid #13202a;border-radius:50%;background:#F4C15A;box-shadow:0 0 0 1px rgba(244,193,90,.55),0 2px 6px rgba(0,0,0,.35);cursor:pointer;}
#abh-conjure-modal .abh-conjure-axis-range:focus,#abh-conjure-modal .abh-conjure-axis-range:focus-visible{outline:none!important;box-shadow:none!important;}
#abh-conjure-modal .abh-conjure-axis-range::-moz-focus-outer{border:0;}
#abh-conjure-modal .abh-conjure-axis-range:focus-visible::-webkit-slider-thumb{box-shadow:0 0 0 2px #13202a,0 0 0 4px #F4C15A;}
#abh-conjure-modal .abh-conjure-axis-range:focus-visible::-moz-range-thumb{box-shadow:0 0 0 2px #13202a,0 0 0 4px #F4C15A;}
#abh-conjure-modal .abh-conjure-years-rail{--from-p:0%;--to-p:100%;cursor:pointer;touch-action:none;}
#abh-conjure-modal .abh-conjure-years-rail::before{content:none;display:none;}
#abh-conjure-modal .abh-conjure-years-rail .abh-conjure-axis-range{position:absolute;left:0;top:0;width:100%;pointer-events:none;}
#abh-conjure-modal .abh-conjure-years-rail .abh-conjure-axis-range::-webkit-slider-thumb{pointer-events:none;position:relative;z-index:2;box-shadow:0 0 0 2px #13202a,0 0 0 3px rgba(244,193,90,.85),0 2px 6px rgba(0,0,0,.35);}
#abh-conjure-modal .abh-conjure-years-rail .abh-conjure-axis-range::-moz-range-thumb{pointer-events:none;box-shadow:0 0 0 2px #13202a,0 0 0 3px rgba(244,193,90,.85),0 2px 6px rgba(0,0,0,.35);}
#abh-conjure-modal .abh-conjure-year-from{z-index:3;}
#abh-conjure-modal .abh-conjure-year-to{z-index:4;}
#abh-conjure-modal .abh-conjure-years-rail .abh-conjure-axis-range::-webkit-slider-runnable-track{background:linear-gradient(to right,#2a3d4a 0%,#2a3d4a var(--from-p),#F4C15A var(--from-p),#F4C15A var(--to-p),#2a3d4a var(--to-p),#2a3d4a 100%);}
#abh-conjure-modal .abh-conjure-years-rail .abh-conjure-axis-range::-moz-range-track{background:linear-gradient(to right,#2a3d4a 0%,#2a3d4a var(--from-p),#F4C15A var(--from-p),#F4C15A var(--to-p),#2a3d4a var(--to-p),#2a3d4a 100%);}
#abh-conjure-modal .abh-conjure-year-from-label,#abh-conjure-modal .abh-conjure-year-to-label{font-variant-numeric:tabular-nums;letter-spacing:.04em;}
#abh-conjure-modal .abh-conjure-sliders-reset{appearance:none;-webkit-appearance:none;display:block;margin:2px auto 0;padding:4px 10px;border:0;background:transparent;color:#8aa0ae;font:inherit;font-size:.62rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;line-height:1.25;cursor:pointer;}
#abh-conjure-modal .abh-conjure-sliders-reset:hover,#abh-conjure-modal .abh-conjure-sliders-reset:focus-visible{color:#F4C15A;outline:none;}
#abh-conjure-modal .abh-conjure-sliders-reset[hidden]{display:none!important;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-rail .abh-conjure-sliders{display:flex!important;width:100%;margin:0;}
#abh-conjure-modal .abh-conjure{margin:0;width:100%;min-height:0;flex:1 1 auto;display:flex;flex-direction:column;align-items:center;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-cloud{flex:1 1 auto;min-height:0;width:100%;display:flex;align-items:center;justify-content:center;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-orbit{margin:0 auto;}
#abh-conjure-modal .abh-conjure-filters .abh-conjure-pill{font-size:.8rem;padding:5px 11px;}
#abh-conjure-modal .abh-conjure-cloud,#abh-conjure-modal .abh-conjure-orbit{margin-left:auto;margin-right:auto;max-width:100%;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-orbit{max-height:none;}
#abh-conjure-modal:has(.abh-conjure-modal-card.is-playing-trailer){overflow:visible;padding-top:64px;}
#abh-conjure-modal .abh-conjure-modal-card.is-playing-trailer{overflow:visible!important;}
#abh-conjure-modal .abh-conjure-trailer{display:none;position:absolute;inset:0;z-index:20;margin:0;background:#000;border-radius:16px;overflow:visible;}
#abh-conjure-modal .abh-conjure-trailer[hidden]{display:none!important;}
#abh-conjure-modal .abh-conjure-trailer-stage{position:absolute;inset:0;overflow:hidden;border-radius:16px;}
#abh-conjure-modal .abh-conjure-trailer iframe{position:absolute;inset:0;width:100%;height:100%;border:0;display:block;}
#abh-conjure-modal .abh-conjure-trailer-close{position:absolute;top:auto;right:0;bottom:calc(100% + 10px);left:auto;z-index:5;width:44px;height:44px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(30,48,60,.88);color:#e8eff4;font-size:1.4rem;line-height:1;cursor:pointer;transition:background .2s,color .2s,transform .15s;}
#abh-conjure-modal .abh-conjure-trailer-close:hover,#abh-conjure-modal .abh-conjure-trailer-close:focus-visible{background:#F4C15A;color:#1a2a35;transform:scale(1.08);outline:none;}
#abh-conjure-modal .abh-conjure-trailer-close:focus-visible{outline:2px solid #F4C15A;outline-offset:2px;}
#abh-conjure-modal .abh-conjure-modal-card.is-playing-trailer .abh-conjure-modal-stage{visibility:hidden;pointer-events:none;}
#abh-conjure-modal .abh-conjure-modal-card.is-playing-trailer .abh-conjure-modal-close{visibility:hidden;}
#abh-conjure-modal .abh-conjure-modal-card.is-playing-trailer .abh-taste-trailer{opacity:0!important;visibility:hidden!important;}
#abh-conjure-modal .abh-conjure-modal-card.is-playing-trailer .abh-conjure-trailer{display:block!important;}
#abh-conjure-dock{position:relative;top:auto;right:auto;z-index:8;display:flex;align-items:center;margin:0;padding:0;border:0;background:transparent;overflow:visible;float:none!important;pointer-events:auto;}
.admin-bar #abh-conjure-dock{top:auto;}
#abh-conjure-dock[hidden]{display:none!important;}
#abh-conjure-dock .abh-conjure-dock-open{appearance:none;-webkit-appearance:none;position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:0;margin:0;padding:0;border:0;border-radius:50%;background:transparent;box-shadow:none;color:#141c22;font:inherit;cursor:pointer;float:none!important;outline:none!important;}
#abh-conjure-dock .abh-conjure-dock-open:hover,#abh-conjure-dock .abh-conjure-dock-open:focus,#abh-conjure-dock .abh-conjure-dock-open:focus-visible{outline:none!important;box-shadow:none;}
#abh-conjure-dock .abh-conjure-dock-open:focus-visible .abh-conjure-dock-mark{outline:none;}
#abh-conjure-dock .abh-conjure-dock-wrap{position:relative;width:var(--abh-invite-chip,52px);height:var(--abh-invite-chip,52px);flex:0 0 var(--abh-invite-chip,52px);overflow:visible;border-radius:50%;box-sizing:border-box;border:1.5px solid #e8eff4;transition:transform .15s,border-color .2s;}
#abh-conjure-dock .abh-conjure-ring-mini{display:none!important;}
#abh-conjure-dock .abh-conjure-dock-mark,.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-mark{position:absolute;inset:0;z-index:2;display:flex;align-items:center;justify-content:center;width:auto!important;height:auto!important;min-width:0;min-height:0;max-width:none;max-height:none;flex:none!important;box-sizing:border-box;overflow:hidden;border:0!important;border-radius:50%;background:transparent;color:#141c22;box-shadow:none;transition:transform .2s,box-shadow .2s,opacity .25s,filter .25s;}
<?php echo function_exists( 'abh_conjure_aperture_css' ) ? abh_conjure_aperture_css() : ( function_exists( 'abh_conjure_reel_css' ) ? abh_conjure_reel_css() : '' ); ?>
.abh-conjure-bolt{display:none!important;}
.abh-conjure-bolt svg{display:block;width:100%;height:100%;}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex:0 0 auto;}
#abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex:0 0 auto;}
#abh-conjure-dock .abh-conjure-dock-open:hover .abh-conjure-dock-wrap,
#abh-conjure-dock .abh-conjure-dock-open:focus-visible .abh-conjure-dock-wrap{
  border-color:#F4C15A;
  transform:scale(1.08);
}
#abh-conjure-dock.is-held .abh-conjure-dock-mark{box-shadow:none;}
#abh-conjure-dock.is-locked .abh-conjure-dock-mark{opacity:.45;filter:grayscale(.35);}
#abh-conjure-dock .abh-conjure-wand{position:relative;display:block;width:100%;height:100%;flex:0 0 auto;z-index:2;}
#abh-conjure-dock .abh-conjure-wand.abh-conjure-aperture{overflow:hidden;max-height:100%;}
#abh-conjure-dock .abh-conjure-wand img:not(.abh-iris-strip){position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none;}
#abh-conjure-dock .abh-conjure-wand-cast{opacity:0;}
#abh-conjure-dock .abh-conjure-dock-sparkles{position:absolute;left:50%;top:50%;width:0;height:0;pointer-events:none;z-index:12;overflow:visible;}
#abh-conjure-dock .abh-conjure-dock-flash{position:absolute;inset:-10px;border-radius:50%;border:2px solid #FFE08A;box-shadow:0 0 18px 6px rgba(244,193,90,.85);opacity:0;pointer-events:none;z-index:4;}
#abh-conjure-dock .abh-conjure-dock-flash.is-fire{animation:abh-dock-flash .7s ease-out forwards;}
#abh-conjure-dock .abh-dock-spark{width:9px;height:9px;margin:-4px 0 0 -4px;border-radius:50%;background:#fff6d4;box-shadow:0 0 12px 5px rgba(244,193,90,1),0 0 22px 8px rgba(255,224,138,.9);opacity:0;animation:abh-dock-spark 1.05s ease-out forwards;}
#abh-conjure-dock .abh-dock-spark.is-star{width:16px;height:16px;margin:-8px 0 0 -8px;border-radius:0;clip-path:polygon(50% 0,62% 38%,100% 50%,62% 62%,50% 100%,38% 62%,0 50%,38% 38%);background:#fff;box-shadow:0 0 14px 6px rgba(244,193,90,.95);}
#abh-conjure-dock .abh-dock-spark.is-glance{width:6px;height:6px;margin:-3px 0 0 -3px;background:#ffe9a8;box-shadow:0 0 8px 3px rgba(244,193,90,.7);animation-name:abh-dock-spark-glance;animation-duration:.85s;}
#abh-conjure-dock .abh-dock-spark.is-glance.is-star{width:9px;height:9px;margin:-4px 0 0 -4px;box-shadow:0 0 10px 3px rgba(244,193,90,.75);}
@keyframes abh-dock-spark-glance{0%{opacity:0;transform:translate(calc(var(--dx) * .62),calc(var(--dy) * .62)) scale(.7)}22%{opacity:.95}100%{opacity:0;transform:translate(var(--dx),var(--dy)) scale(.35)}}
#abh-conjure-dock.is-pop .abh-conjure-dock-mark{animation:abh-dock-pop .55s cubic-bezier(.22,1.35,.32,1);}
@keyframes abh-dock-pop{0%{transform:scale(1)}28%{transform:scale(1.28)}100%{transform:scale(1)}}
@keyframes abh-dock-spark{0%{opacity:1;transform:translate(0,0) scale(1.2)}50%{opacity:1}100%{opacity:0;transform:translate(var(--dx),var(--dy)) scale(.4)}}
@keyframes abh-dock-flash{0%{opacity:.95;transform:scale(.9)}100%{opacity:0;transform:scale(1.65)}}
@media (prefers-reduced-motion:reduce){#abh-conjure-dock.is-pop .abh-conjure-dock-mark{animation:none;}#abh-conjure-dock .abh-dock-spark,#abh-conjure-dock .abh-conjure-dock-flash.is-fire{animation:none;opacity:0;}}
#abh-conjure-dock .abh-conjure-dock-close{display:none!important;}
.abh-top-bar-conjure{overflow:visible;position:relative;z-index:8;display:flex;align-items:center;}
.abh-top-bar-conjure #abh-conjure-dock,
.abh-top-bar-conjure .abh-conjure-dock-open{pointer-events:auto;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-advanced,#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-filters,#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-tools{display:none;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-results{display:none!important;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-locked-note{display:none!important;}
#abh-conjure-modal .abh-conjure.is-locked{flex:1 1 auto;min-height:0;width:100%;}
#abh-conjure-modal .abh-conjure.is-locked:not(.is-revealed) .abh-conjure-cloud{position:relative;display:flex;align-items:center;justify-content:center;flex:1 1 auto;min-height:360px;width:100%;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-btn:disabled{opacity:1;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-preview{position:absolute;inset:0;z-index:1;display:flex;align-items:center;justify-content:center;opacity:.52;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pills{position:relative;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pill{position:absolute!important;left:50%;top:50%;pointer-events:none;transform-origin:center;}
#abh-conjure-modal .abh-conjure-btn{appearance:none;-webkit-appearance:none;box-sizing:border-box;width:92px;height:92px;margin:0;padding:0;border:0!important;border-radius:50%;background:transparent;color:#13202A;display:flex;align-items:center;justify-content:center;flex:0 0 92px;overflow:hidden;line-height:0;box-shadow:none;}
#abh-conjure-modal .abh-conjure-btn:not(:disabled):hover,#abh-conjure-modal .abh-conjure-btn:not(:disabled):focus-visible{box-shadow:0 0 0 2px #F4C15A;}
#abh-conjure-modal .abh-conjure-btn{position:relative;}
#abh-conjure-modal .abh-conjure-btn .abh-conjure-wand{position:relative;display:block;width:100%;height:100%;flex:0 0 auto;}
#abh-conjure-modal .abh-conjure-btn .abh-conjure-wand.abh-conjure-aperture{overflow:hidden;}
#abh-conjure-modal .abh-conjure-hub .abh-conjure-bolt{width:28px;height:28px;}
#abh-conjure-modal .abh-conjure-btn .abh-conjure-wand img:not(.abh-iris-strip){position:absolute;inset:0;width:100%;height:100%;max-width:none;object-fit:contain;pointer-events:none;}
#abh-conjure-modal .abh-conjure-btn .abh-conjure-wand-cast{opacity:0;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-orbit{position:relative;z-index:2;margin:0 auto;overflow:visible;flex:0 0 auto;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-hub{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);width:92px;height:92px;pointer-events:auto;z-index:3;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-note{position:absolute;left:50%;top:50%;z-index:4;margin:0;transform:translate(-50%,58px);width:100%;max-width:20rem;}
#abh-conjure-modal .abh-conjure-locked-note{flex:0 0 auto;display:none;max-width:22rem;padding:0 12px;color:#c5d4dc;font-size:1rem;font-weight:500;line-height:1.45;text-align:center;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-note{display:block;}
#abh-conjure-modal .abh-conjure-locked-note[hidden]{display:none!important;}
#abh-conjure-modal .abh-conjure-locked-note p{margin:0 0 10px;}
#abh-conjure-modal .abh-conjure-locked-note a{color:#F4C15A;font-weight:700;text-decoration:none;}
#abh-conjure-modal .abh-conjure-nav{display:none;}
@media screen and (max-width:768px){
#abh-conjure-modal{padding:8px;align-items:stretch;}
#abh-conjure-modal .abh-conjure-results{display:flex;flex-direction:row;flex-wrap:nowrap;grid-template-columns:none;align-items:flex-start;justify-content:flex-start;gap:0;box-sizing:border-box;width:100%;flex:1 1 auto;min-height:0;padding:8px 0 8px;overflow-x:auto;overflow-y:auto;scroll-snap-type:x mandatory;scroll-behavior:smooth;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch;scrollbar-width:none;-ms-overflow-style:none;}
#abh-conjure-modal .abh-conjure-results::-webkit-scrollbar{display:none;}
#abh-conjure-modal .abh-conjure-results .movie-tile{flex:0 0 100%;width:100%;max-width:none;min-width:0;height:auto;overflow:visible;scroll-snap-align:center;scroll-snap-stop:always;}
#abh-conjure-modal .abh-conjure-results > :not(.movie-tile){flex:0 0 100%;max-width:100%;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure-results .abh-library-tile-poster,#abh-conjure-modal .abh-conjure-results .abh-library-tile-meta{width:100%;max-width:min(220px,calc((100dvh - 22rem) * 2 / 3));margin-left:auto;margin-right:auto;}
#abh-conjure-modal .abh-conjure-results .abh-library-tile-meta{text-align:center;}
#abh-conjure-modal .abh-conjure-results .abh-watch-providers,
#abh-conjure-modal .abh-conjure-results .abh-member-stream-logos,
#abh-conjure-modal .abh-conjure-results .abh-shelf-mine{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;width:100%;max-width:100%;overflow:hidden;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-nav{display:flex;flex-direction:column;align-items:center;gap:2px;position:sticky;bottom:0;z-index:20;padding:6px 0 calc(6px + env(safe-area-inset-bottom,0px));background:linear-gradient(to top,#13202a 65%,rgba(19,32,42,0));}
#abh-conjure-modal .abh-conjure-nav[hidden]{display:none!important;}
#abh-conjure-modal .abh-conjure-count{color:#8a9aa6;font-size:.78rem;font-weight:500;line-height:1.3;}
#abh-conjure-modal .abh-conjure-count:empty{display:none;}
#abh-conjure-modal .abh-conjure-nav-row{display:flex;align-items:center;justify-content:center;gap:10px;}
#abh-conjure-modal .abh-conjure-prev,#abh-conjure-modal .abh-conjure-next-btn{appearance:none;-webkit-appearance:none;display:flex;align-items:center;justify-content:center;width:36px;height:36px;margin:0;padding:0;border:0;border-radius:999px;background:rgba(16,26,32,.72);color:#F4C15A;cursor:pointer;box-shadow:0 6px 16px rgba(0,0,0,.28);flex:0 0 36px;touch-action:manipulation;}
#abh-conjure-modal .abh-conjure-prev::before,#abh-conjure-modal .abh-conjure-next-btn::before{content:"";display:block;width:8px;height:8px;border-right:2px solid currentColor;border-bottom:2px solid currentColor;}
#abh-conjure-modal .abh-conjure-prev::before{transform:translateX(1px) rotate(135deg);}
#abh-conjure-modal .abh-conjure-next-btn::before{transform:translateX(-1px) rotate(-45deg);}
#abh-conjure-modal .abh-conjure-prev:hover,#abh-conjure-modal .abh-conjure-next-btn:hover,#abh-conjure-modal .abh-conjure-prev:focus-visible,#abh-conjure-modal .abh-conjure-next-btn:focus-visible{background:#F4C15A;color:#141c22;outline:none;}
#abh-conjure-modal .abh-conjure-prev:disabled,#abh-conjure-modal .abh-conjure-next-btn:disabled{opacity:.35;cursor:default;background:rgba(16,26,32,.4);}
#abh-conjure-modal .abh-conjure-nav-word{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
#abh-conjure-modal .abh-conjure-dots{display:flex;justify-content:center;align-items:center;gap:2px;min-width:0;}
#abh-conjure-modal .abh-conjure-dots .dot{appearance:none;-webkit-appearance:none;position:relative;width:28px;height:28px;margin:0;padding:0;border:0;background:transparent;cursor:pointer;touch-action:manipulation;}
#abh-conjure-modal .abh-conjure-dots .dot::after{content:"";position:absolute;inset:10px;border-radius:50%;background:rgba(255,255,255,.3);transition:background .2s,transform .2s;}
#abh-conjure-modal .abh-conjure-dots .dot.active::after{background:rgba(255,255,255,.92);transform:scale(1.15);}
#abh-conjure-modal .abh-conjure-dots .dot:focus-visible{outline:2px solid #F4C15A;outline-offset:-4px;border-radius:50%;}
@media (prefers-reduced-motion:reduce){#abh-conjure-modal .abh-conjure-results{scroll-behavior:auto;}}
#abh-conjure-modal .abh-conjure-modal-card{width:100%;height:auto;max-height:calc(100dvh - 16px);padding:12px 16px 16px;overflow:auto;justify-content:flex-start;}
#abh-conjure-modal .abh-conjure-modal-card:has(.abh-conjure.is-revealed){padding:0;height:auto;max-height:calc(100dvh - 16px);}
#abh-conjure-modal .abh-conjure{flex-direction:column!important;}
#abh-conjure-modal .abh-conjure{position:relative;}
#abh-conjure-modal .abh-conjure-deskbar{position:relative;z-index:46;background:#13202a;}
#abh-conjure-modal .abh-conjure-rail{display:flex;flex-direction:column;width:100%;flex:0 0 auto;max-height:0;margin:0;padding:0 18px;overflow:hidden;opacity:0;pointer-events:none;border:0;background:#13202a;transform:translateY(-6px);}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail{display:flex;position:absolute;left:0;right:0;top:49px;z-index:40;flex:none;width:100%;max-height:min(72dvh,calc(100% - 52px));margin:0;padding:12px 18px calc(20px + env(safe-area-inset-bottom,0px));overflow-x:hidden;overflow-y:auto;-webkit-overflow-scrolling:touch;opacity:1;pointer-events:auto;border-bottom:1px solid #1a2332;box-shadow:0 18px 36px rgba(0,0,0,.45);transform:none;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-main{position:relative;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-main::after{content:"";position:absolute;inset:0;z-index:20;background:rgba(6,12,16,.5);pointer-events:auto;}
#abh-conjure-modal .abh-conjure-filters-toggle{display:inline-flex;margin-left:auto;flex:0 0 auto;}
#abh-conjure-modal .abh-conjure-filters-toggle[aria-pressed="true"]{border-color:#F4C15A;color:#F4C15A;background:rgba(244,193,90,.12);}
#abh-conjure-modal .abh-conjure-modal-close{position:static;margin-left:0;width:32px;height:32px;font-size:1.5rem;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail-label{color:#c5d4dc;font-size:11px;letter-spacing:.06em;margin:0 0 10px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail .abh-conjure-include,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-scope-btn{min-height:40px!important;font-size:14px!important;gap:10px;color:#d7e2ea;outline:none;-webkit-tap-highlight-color:transparent;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-locked[data-tip]:hover,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-locked[data-tip]:focus,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-locked[data-tip].is-tip-armed,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-include.is-disabled[data-tip]:hover,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-include.is-disabled[data-tip]:focus,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-include.is-disabled[data-tip].is-tip-armed,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-control.locked-control[data-tip]:hover,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-control.locked-control[data-tip]:focus,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-control.locked-control[data-tip].is-tip-armed{z-index:50;outline:none;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-locked[data-tip]:hover::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-locked[data-tip]:focus::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-locked[data-tip].is-tip-armed::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-include.is-disabled[data-tip]:hover::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-include.is-disabled[data-tip]:focus::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-include.is-disabled[data-tip].is-tip-armed::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-control.locked-control[data-tip]:hover::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-control.locked-control[data-tip]:focus::after,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-control.locked-control[data-tip].is-tip-armed::after{
left:0;right:0;top:calc(100% + 6px);transform:none;width:auto;max-width:none;box-sizing:border-box;font-size:12px;padding:8px 10px;
}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-includes:has(.abh-conjure-include.is-disabled[data-tip]:hover),
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-includes:has(.abh-conjure-include.is-disabled[data-tip]:focus),
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-includes:has(.abh-conjure-include.is-disabled[data-tip].is-tip-armed){z-index:30;overflow:visible;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-check{width:16px;height:16px;flex-basis:16px;border-radius:4px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-source-count{font-size:12px;color:#8aa0ae;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail-divider{margin:14px 0;background:#2a3a4a;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail .abh-conjure-sliders{gap:14px;padding:4px 0 8px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail .abh-conjure-axis{margin:0 0 16px;row-gap:8px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail .abh-conjure-axis-label{font-size:12px;letter-spacing:.03em;color:#c5d4dc;font-weight:600;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-axis-rail{min-height:28px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-pool-count{margin-top:8px;padding-top:14px;font-size:13px;color:#8aa0ae;position:relative;z-index:1;background:#13202a;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-vibes,
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-vibes + .abh-conjure-rail-divider{display:none;}
#abh-conjure-modal .abh-conjure-deskbar{padding-right:12px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-status{display:none!important;}
#abh-conjure-modal .abh-conjure.is-revealed > .abh-conjure-advanced{padding-right:0;}
#abh-conjure-modal .abh-conjure.is-revealed > .abh-conjure-includes{position:static;width:100%;margin:0 0 10px;}
#abh-conjure-modal .abh-conjure-modal-close{position:static;z-index:3;margin:0;}
#abh-conjure-modal .abh-conjure-modal-stage{flex:none;display:block;height:auto;padding:0;align-items:stretch;}
#abh-conjure-modal .abh-conjure{flex:none;min-height:0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed){overflow:auto;}
#abh-conjure-modal .abh-conjure-main{overflow:auto;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-cloud,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-cloud{display:flex!important;flex-direction:column;align-items:center;justify-content:flex-start!important;flex:none;min-height:0;overflow:visible!important;padding:8px 8px 28px;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-orbit,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-orbit{display:flex!important;flex-direction:column;align-items:center;width:100%!important;height:auto!important;min-height:0;margin:0 auto;overflow:visible;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-hub,
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-hub,
#abh-conjure-modal .abh-conjure:not(.is-revealed):not(.is-locked) .abh-conjure-hub{position:relative!important;left:auto!important;top:auto!important;transform:none!important;margin:12px auto 10px!important;order:-1;z-index:3;flex:0 0 auto;overflow:visible;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):not(.is-casting) .abh-conjure-pill,
#abh-conjure-modal .abh-conjure:not(.is-locked):not(.is-casting) .abh-conjure-pill{position:static!important;left:auto!important;top:auto!important;transform:none!important;}
#abh-conjure-modal .abh-conjure.is-casting:not(.is-locked) .abh-conjure-filters .abh-conjure-pill{position:static!important;left:auto!important;top:auto!important;animation:abh-pill-blow .85s cubic-bezier(.15,.75,.25,1) forwards;pointer-events:none;will-change:transform,opacity,filter;}
#abh-conjure-modal .abh-conjure.is-casting .abh-conjure-filters .abh-conjure-pills{animation:none!important;opacity:1;filter:none;transform:none;overflow:visible;}
#abh-conjure-modal .abh-conjure-modal-card:has(.abh-conjure.is-casting){overflow:hidden;}
#abh-conjure-modal .abh-conjure:not(.is-locked) .abh-conjure-pills{display:flex;flex-wrap:wrap;justify-content:center;gap:6px;width:auto!important;height:auto!important;}
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-tools{display:flex!important;justify-content:center;align-items:center;gap:28px;position:static!important;width:auto!important;height:auto!important;top:auto!important;left:auto!important;transform:none!important;margin:0 0 12px!important;padding:0;pointer-events:none;z-index:9;}
#abh-conjure-modal .abh-conjure-random,
#abh-conjure-modal .abh-conjure-clear,
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-random:not([hidden]),
#abh-conjure-modal .abh-conjure:not(.is-revealed) .abh-conjure-clear:not([hidden]){position:static!important;left:auto!important;top:auto!important;right:auto!important;transform:none!important;display:inline-flex!important;pointer-events:auto;}
#abh-conjure-modal .abh-conjure.is-locked:not(.is-revealed) .abh-conjure-cloud{display:flex;align-items:center;justify-content:center;padding:12px 8px;box-sizing:border-box;min-height:320px;}
#abh-conjure-modal .abh-conjure.is-locked:not(.is-revealed) .abh-conjure-orbit{display:block;margin:0 auto;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-hub{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);margin:0;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-note{width:100%;max-width:18rem;padding:12px 8px;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-preview{overflow:visible;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pills{display:block!important;}
#abh-conjure-modal .abh-conjure.is-locked .abh-conjure-locked-preview .abh-conjure-pill{position:absolute!important;left:50%!important;top:50%!important;transform:unset;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):not(.is-locked) .abh-conjure-cloud-lock{position:static;inset:auto;width:100%;z-index:auto;}
#abh-conjure-modal .abh-conjure-advanced{padding-right:0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) > .abh-conjure-advanced{position:static;left:auto;top:auto;bottom:auto;width:auto;overflow:visible;background:none;padding:0;align-items:center;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) > .abh-conjure-advanced .abh-conjure-advanced-toggle{align-self:center;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) > .abh-conjure-advanced .abh-conjure-advanced-body{display:block;padding:10px 0 4px;gap:0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-cloud{padding-left:0;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-scope{flex-direction:row;flex-wrap:wrap;align-items:center;justify-content:center;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-scope-avail{flex-direction:row;flex-wrap:wrap;align-items:center;justify-content:center;}
#abh-conjure-modal .abh-conjure:not(.is-revealed):has(> .abh-conjure-advanced[open]) .abh-conjure-scope-btn{width:auto;white-space:nowrap;}
#abh-conjure-modal .abh-conjure-advanced-toggle{min-height:44px;}
#abh-conjure-modal .abh-conjure-sliders{width:100%;padding:2px 12px 6px;box-sizing:border-box;}
#abh-conjure-modal .abh-conjure-axis{grid-template-columns:1fr 1fr;column-gap:8px;row-gap:2px;}
#abh-conjure-modal .abh-conjure-axis-label{font-size:.55rem;letter-spacing:.05em;}
#abh-conjure-modal .abh-conjure-axis-label.is-start{grid-column:1;grid-row:1;text-align:left;}
#abh-conjure-modal .abh-conjure-axis-label.is-end{grid-column:2;grid-row:1;text-align:right;}
#abh-conjure-modal .abh-conjure-axis-rail{grid-column:1 / -1;grid-row:2;}
#abh-conjure-modal .abh-conjure-axis-range::-webkit-slider-thumb{width:24px;height:24px;margin-top:-9px;}
#abh-conjure-modal .abh-conjure-axis-range::-moz-range-thumb{width:24px;height:24px;}
#abh-conjure-modal .abh-conjure-sliders-reset{font-size:.55rem;min-height:36px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-years-rail{position:relative;height:32px;min-height:32px;}
#abh-conjure-modal .abh-conjure.is-rail-open .abh-conjure-rail .abh-conjure-axis-label{font-size:12px!important;color:#c5d4dc;font-weight:600;}
#abh-conjure-dock .abh-conjure-dock-open{touch-action:manipulation;min-width:44px;min-height:44px;justify-content:center;}
.header-library-invite-conjure{top:auto;bottom:auto;}
#abh-conjure-dock .abh-conjure-dock-wrap{width:var(--abh-invite-chip,44px);height:var(--abh-invite-chip,44px);flex-basis:var(--abh-invite-chip,44px);}
#abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex-basis:auto;}
.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-wand{width:100%;height:100%;flex:0 0 auto;}
#abh-conjure-dock .abh-conjure-bolt{width:12px;height:12px;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-cloud{height:auto!important;min-height:0!important;padding:16px 0 8px!important;margin:0 auto!important;overflow:visible!important;flex:0 0 auto!important;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-orbit{position:relative!important;width:92px!important;height:92px!important;margin:0 auto!important;overflow:visible!important;}
#abh-conjure-modal .abh-conjure.is-revealed .abh-conjure-hub{position:relative!important;left:auto!important;top:auto!important;transform:none!important;width:92px!important;height:92px!important;margin:0 auto!important;}
}
body.abh-conjure-modal-open{overflow:hidden;}
</style>
<?php echo abh_conjure_dock_markup(); ?>
<div id="abh-conjure-modal" hidden data-abh-conjure-skin="21">
  <div class="abh-conjure-modal-card" role="dialog" aria-modal="true" tabindex="-1" aria-label="<?php echo esc_attr__( 'Conjure', 'abh' ); ?>">
    <div class="abh-conjure-modal-stage">
      <?php echo abh_library_conjure_markup( $stack, array( 'shelf' => false, 'anchor' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <div class="abh-conjure-trailer" hidden>
      <div class="abh-conjure-trailer-stage"></div>
      <button type="button" class="abh-conjure-trailer-close" aria-label="<?php echo esc_attr__( 'Close trailer', 'abh' ); ?>">&times;</button>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById("abh-conjure-modal");
  var dockRoot = document.getElementById("abh-conjure-dock");
  if (!modal) return;
  function pinDock() {
    if (!dockRoot) return;
    var slot = document.querySelector(".abh-top-bar-conjure") || document.querySelector(".header-library-invite-conjure");
    if (slot && dockRoot.parentNode !== slot) {
      slot.appendChild(dockRoot);
    }
  }
  pinDock();
  var DESK = "abh_conjure_desk_v1";
  var tool = null;
  var opener = null;
  function cardEl() {
    return modal.querySelector(".abh-conjure-modal-card");
  }
  function dockOpenBtn() {
    return dockRoot ? dockRoot.querySelector(".abh-conjure-dock-open") : null;
  }
  function stopTrailer() {
    var box = modal.querySelector(".abh-conjure-trailer");
    var card = cardEl();
    if (box) {
      var trailerStage = box.querySelector(".abh-conjure-trailer-stage");
      if (trailerStage) {
        trailerStage.innerHTML = "";
        trailerStage.removeAttribute("style");
      }
      box.hidden = true;
      box.removeAttribute("style");
    }
    if (card) {
      card.classList.remove("is-playing-trailer");
      card.style.removeProperty("position");
      card.style.removeProperty("overflow");
    }
  }
  function isPlayingTrailer() {
    var card = cardEl();
    return !!(card && card.classList.contains("is-playing-trailer"));
  }
  function isDocked() {
    return !!(modal && modal.hidden && readDesk());
  }
  function readDesk() {
    if (window.abhConjureDeskStore) {
      return window.abhConjureDeskStore.read();
    }
    try {
      var snap = JSON.parse(sessionStorage.getItem(DESK) || "");
      if (snap && snap.items && snap.items.length) return snap;
    } catch (err) {}
    return null;
  }
  function paintDock(items) {
    if (!dockRoot) return;
    var n = (items || []).length;
    dockRoot.classList.toggle("is-held", n > 0);
    var openBtn = dockOpenBtn();
    if (openBtn) {
      var locked = dockRoot.classList.contains("is-locked");
      var held = dockRoot.getAttribute("data-label-return") || "Return to Conjure results";
      var fresh = dockRoot.getAttribute("data-label-open") || "Conjure";
      var lockLabel = dockRoot.getAttribute("data-label-locked") || "Add ten films to your Someday Stack";
      openBtn.setAttribute("aria-label", locked ? lockLabel : (n ? held : fresh));
      openBtn.setAttribute("title", locked ? lockLabel : fresh);
    }
  }
  function holdDesk() {
    var wrap = modal.querySelector(".abh-conjure");
    var bound = (tool && tool.captureDesk) ? tool : (wrap && wrap._abhConjure);
    if (!bound || typeof bound.captureDesk !== "function") return;
    var snap = bound.captureDesk();
    if (!snap) return;
    paintDock(snap.items);
  }
  function hideChip() {
    var openBtn = dockOpenBtn();
    if (openBtn) openBtn.setAttribute("aria-expanded", "false");
  }
  function clearDesk() {
    if (window.abhConjureDeskStore) {
      window.abhConjureDeskStore.clear();
    } else {
      try {
        sessionStorage.removeItem(DESK);
      } catch (err) {}
    }
    try {
      sessionStorage.removeItem("abh_conjure_advanced_v1");
    } catch (err) {}
    paintDock([]);
    hideChip();
  }
  function ensureTool(opts) {
    var wrap = modal.querySelector(".abh-conjure");
    if (!tool && wrap && window.abhConjureBind) {
      tool = window.abhConjureBind(wrap, opts || {});
    }
    return tool;
  }
  function dock() {
    pinDock();
    stopTrailer();
    modal.hidden = true;
    modal.classList.remove("is-docked");
    document.body.classList.remove("abh-conjure-modal-open");
    resumeDockIdle();
    var card = cardEl();
    if (card) {
      card.setAttribute("aria-modal", "false");
      card.setAttribute("aria-label", "Conjure results");
    }
    if (dockRoot) {
      dockRoot.hidden = false;
      var openBtn = dockOpenBtn();
      if (openBtn) openBtn.setAttribute("aria-expanded", "false");
    }
  }
  function expand() {
    modal.hidden = false;
    modal.classList.remove("is-docked");
    document.body.classList.add("abh-conjure-modal-open");
    pauseDockIdle();
    var card = cardEl();
    if (card) {
      card.setAttribute("aria-modal", "true");
      card.setAttribute("aria-label", "Conjure");
      card.focus();
    }
    var openBtn = dockOpenBtn();
    if (openBtn) openBtn.setAttribute("aria-expanded", "true");
  }
  function closeFilterSheet() {
    var wrap = modal.querySelector(".abh-conjure.is-rail-open");
    if (!wrap) return false;
    wrap.classList.remove("is-rail-open");
    var tog = wrap.querySelector(".abh-conjure-filters-toggle");
    if (tog) {
      tog.setAttribute("aria-pressed", "false");
      tog.setAttribute("aria-expanded", "false");
    }
    var closeBtn = modal.querySelector(".abh-conjure-modal-close");
    if (closeBtn) closeBtn.hidden = false;
    return true;
  }
  function close() {
    if (modal.hidden) return;
    closeFilterSheet();
    stopTrailer();
    modal.hidden = true;
    modal.classList.remove("is-docked");
    document.body.classList.remove("abh-conjure-modal-open");
    resumeDockIdle();
    var card = cardEl();
    if (card) {
      card.setAttribute("aria-modal", "true");
      card.setAttribute("aria-label", "Conjure");
    }
    clearDesk();
    if (tool && typeof tool.reset === "function") tool.reset();
    if (opener && typeof opener.focus === "function") opener.focus();
    opener = null;
  }
  function conjureIsLocked() {
    var wrap = modal.querySelector(".abh-conjure");
    if (wrap && wrap.classList.contains("is-sample")) return false;
    if (dockRoot && dockRoot.classList.contains("is-locked")) return true;
    if (wrap && wrap.classList.contains("is-locked")) return true;
    var need = parseInt((dockRoot && dockRoot.getAttribute("data-need")) || "10", 10) || 10;
    var stack = parseInt((dockRoot && dockRoot.getAttribute("data-stack")) || "0", 10) || 0;
    return stack < need;
  }
  function restoreHeldDesk() {
    var snap = readDesk();
    if (!snap) return false;
    // New / empty-Someday accounts stay on the unlock screen; never revive a
    // previous browser session's results underneath the lock note.
    if (conjureIsLocked()) {
      clearDesk();
      return false;
    }
    ensureTool({});
    if (!tool || typeof tool.restoreDesk !== "function" || !tool.restoreDesk(snap)) {
      return false;
    }
    paintDock(snap.items);
    return true;
  }
  function triggerOpts(trigger) {
    var opts = {
      mood: trigger.getAttribute("data-mood") || "",
      label: trigger.getAttribute("data-label") || "",
      from: trigger.getAttribute("data-from") || "",
      from_streaming: trigger.getAttribute("data-from-streaming") || "",
      stream: trigger.getAttribute("data-stream") || "",
      svc: trigger.getAttribute("data-svc") || "",
      exclusive: trigger.getAttribute("data-exclusive") || ""
    };
    if (opts.mood || opts.from) return opts;
    var href = trigger.getAttribute("href") || "";
    if (!href) return opts;
    try {
      var url = new URL(href, window.location.origin);
      opts.mood  = url.searchParams.get("mood") || "";
      opts.label = url.searchParams.get("label") || "";
      opts.from  = url.searchParams.get("from") || "";
    } catch (err) {}
    return opts;
  }
  function open(opts) {
    opts = opts || {};
    opener = document.activeElement;
    var hinted = (typeof window.abhPeekSomedayPills === "function") ? window.abhPeekSomedayPills() : [];
    var fresh = !!(opts.mood || opts.from || (hinted && hinted.length));
    if (conjureIsLocked()) {
      clearDesk();
      fresh = true;
    }
    if (!fresh && restoreHeldDesk()) {
      expand();
      if (tool && tool.syncAdvancedOpen) tool.syncAdvancedOpen();
      return;
    }
    if (fresh) clearDesk();
    expand();
    var wrap = modal.querySelector(".abh-conjure");
    if (tool && typeof tool.reset === "function") tool.reset();
    if (!tool) {
      tool = wrap && window.abhConjureBind ? window.abhConjureBind(wrap, opts) : null;
    } else if (tool.applyStoredFilters) {
      tool.applyStoredFilters();
    }
    if (tool && tool.setArrival) tool.setArrival(opts.mood || "", opts.label || "");
    if (tool && tool.setScope) tool.setScope(opts);
    if (tool) {
      // Always reset the pin, including to empty: a vibe pill from a film
      // page must not stick after the member opens Conjure from the shelf.
      if (tool.setPin) tool.setPin(opts.from || "");
      if (opts.mood && tool.addMood) tool.addMood(opts.mood, opts.label);
    }
    if (tool && tool.syncAdvancedOpen) tool.syncAdvancedOpen();
    if (tool && tool.layoutOrbit) {
      requestAnimationFrame(function () {
        tool.layoutOrbit();
        setTimeout(tool.layoutOrbit, 60);
        setTimeout(tool.layoutOrbit, 220);
      });
    }
  }
  function tryDockFromDesk() {
    pinDock();
    if (conjureIsLocked()) {
      clearDesk();
      paintDock([]);
      return;
    }
    var snap = readDesk();
    if (!snap) {
      paintDock([]);
      return;
    }
    paintDock(snap.items);
    restoreHeldDesk();
    if (modal.hidden) dock();
  }
  var sparkleHoldUntil = 0;
  var SOMEDAY_PILL_TTL = 120000;
  var SOMEDAY_PILL_STORE = "abh_someday_pills_v1";
  function readStoredPills() {
    try {
      var raw = JSON.parse(sessionStorage.getItem(SOMEDAY_PILL_STORE) || "[]");
      return Array.isArray(raw) ? raw : [];
    } catch (err) {
      return [];
    }
  }
  var somedayPills = readStoredPills();
  function writeStoredPills() {
    try {
      if (!somedayPills.length) sessionStorage.removeItem(SOMEDAY_PILL_STORE);
      else sessionStorage.setItem(SOMEDAY_PILL_STORE, JSON.stringify(somedayPills));
    } catch (err) {}
  }
  function rememberSomedayPills(item) {
    if (!item || item.watched || item.queued || item.on_someday === false) return;
    var pills = item.conjure_pills;
    if (!pills || !pills.length) return;
    var at = Date.now();
    var from = String(item.movie_post_id || item.from || "").replace(/\D/g, "");
    somedayPills = [];
    pills.forEach(function (p) {
      var id = String((p && p.id) || "").trim();
      if (!id) return;
      if (!from) from = String((p && p.from) || "").replace(/\D/g, "");
      somedayPills.push({ id: id, label: String((p && p.label) || ""), at: at, from: from });
    });
    writeStoredPills();
  }
  window.abhRememberSomedayPills = rememberSomedayPills;
  window.abhPeekSomedayPills = function () {
    var now = Date.now();
    somedayPills = somedayPills.filter(function (h) { return now - h.at <= SOMEDAY_PILL_TTL; });
    writeStoredPills();
    return somedayPills.slice();
  };
  window.abhClearSomedayPills = function () {
    somedayPills = [];
    writeStoredPills();
  };
  var idleBeatTO = 0;
  var idleKind = -1;
  var idleFrom = 0;
  var IDLE_GAP = 12000;
  var IDLE_JITTER = 3000;
  function idleGapMs() {
    return Math.round(IDLE_GAP + (Math.random() * 2 - 1) * IDLE_JITTER);
  }
  function dockIdleAperture() {
    return dockRoot ? dockRoot.querySelector(".abh-conjure-aperture") : null;
  }
  function dockIdleStrip() {
    return dockRoot ? dockRoot.querySelector(".abh-iris-strip") : null;
  }
  function stopIdleMotion() {
    if (!dockRoot) return;
    dockRoot.classList.remove("is-idle-turn", "is-idle-blink");
  }
  function cancelGlanceSpark() {
    if (idleBeatTO) {
      clearTimeout(idleBeatTO);
      idleBeatTO = 0;
    }
    stopIdleMotion();
  }
  function pauseDockIdle() {
    cancelGlanceSpark();
  }
  function resumeDockIdle() {
    scheduleIdleBeat(idleGapMs());
  }
  function idleBusy() {
    if (!dockRoot || dockRoot.hidden) return true;
    if (dockRoot.classList.contains("is-pop")) return true;
    if (document.body.classList.contains("abh-conjure-modal-open")) return true;
    if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return true;
    return false;
  }
  function scheduleIdleBeat(ms) {
    if (idleBeatTO) clearTimeout(idleBeatTO);
    idleBeatTO = setTimeout(function () {
      idleBeatTO = 0;
      runIdleBeat();
    }, ms);
  }
  function pickIdleKind() {
    idleKind = Math.random() < 0.62 ? 0 : 1;
    return idleKind;
  }
  function idleTurnDelta() {
    var roll = Math.random();
    var mag;
    if (roll < 0.45) mag = 24 + Math.random() * 42;
    else if (roll < 0.82) mag = 70 + Math.random() * 70;
    else mag = 145 + Math.random() * 95;
    return (Math.random() < 0.5 ? -1 : 1) * mag;
  }
  function afterIdleAnim(el, names, done, waitMs) {
    if (!el) {
      done();
      return;
    }
    var finished = false;
    var onEnd = function (e) {
      if (e && e.target !== el) return;
      var name = (e && e.animationName) || "";
      if (name && names.indexOf(name) === -1) return;
      if (finished) return;
      finished = true;
      el.removeEventListener("animationend", onEnd);
      el.removeEventListener("webkitAnimationEnd", onEnd);
      done();
    };
    el.addEventListener("animationend", onEnd);
    el.addEventListener("webkitAnimationEnd", onEnd);
    setTimeout(onEnd, Math.max(1200, waitMs || 0));
  }
  function runIdleBeat() {
    if (idleBusy()) {
      scheduleIdleBeat(idleGapMs());
      return;
    }
    stopIdleMotion();
    scheduleIdleBeat(idleGapMs());
    var kind = pickIdleKind();
    var aperture = dockIdleAperture();
    var strip = dockIdleStrip();
    if (kind === 0 && aperture) {
      var delta = idleTurnDelta();
      var to = idleFrom + delta;
      var dur = 0.42 + Math.abs(delta) / 210;
      aperture.style.setProperty("--abh-idle-from", idleFrom + "deg");
      aperture.style.setProperty("--abh-idle-to", to + "deg");
      aperture.style.setProperty("--abh-idle-dur", dur.toFixed(2) + "s");
      void aperture.offsetWidth;
      dockRoot.classList.add("is-idle-turn");
      afterIdleAnim(aperture, ["abh-iris-idle-quarter"], function () {
        idleFrom = ((to % 360) + 360) % 360;
        aperture.style.setProperty("--abh-idle-from", idleFrom + "deg");
        dockRoot.classList.remove("is-idle-turn");
      }, dur * 1000 + 280);
      return;
    }
    if (strip) {
      void strip.offsetWidth;
      dockRoot.classList.add("is-idle-blink");
      afterIdleAnim(strip, ["abh-shutter-play"], function () {
        dockRoot.classList.remove("is-idle-blink");
      });
    }
  }
  function burstDockSparkles(opts) {
    opts = opts || {};
    if (!dockRoot) return;
    var layer = dockRoot.querySelector(".abh-conjure-dock-sparkles");
    if (!layer) return;
    if (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    if (opts.quiet && (document.body.classList.contains("abh-conjure-modal-open") || dockRoot.classList.contains("is-pop"))) return;
    layer.innerHTML = "";
    if (!opts.quiet) {
      pauseDockIdle();
      dockRoot.classList.remove("is-pop");
      void dockRoot.offsetWidth;
      dockRoot.classList.add("is-pop");
      setTimeout(function () {
        if (dockRoot) dockRoot.classList.remove("is-pop");
        resumeDockIdle();
      }, 560);
      var flash = dockRoot.querySelector(".abh-conjure-dock-flash");
      if (flash) {
        flash.classList.remove("is-fire");
        void flash.offsetWidth;
        flash.classList.add("is-fire");
      }
    }
    var quiet = !!opts.quiet;
    var n = quiet ? 12 : 32;
    for (var s = 0; s < n; s++) {
      var el = document.createElement("span");
      el.className = "abh-conjure-spark abh-dock-spark" + (quiet ? " is-glance" : "") + (s % (quiet ? 4 : 3) === 0 ? " is-star" : "");
      var ang = (s / n) * Math.PI * 2 + Math.random() * (quiet ? 0.2 : 0.35);
      var dist = quiet ? (30 + Math.random() * 22) : (36 + Math.random() * 48);
      el.style.setProperty("--dx", Math.round(Math.cos(ang) * dist) + "px");
      el.style.setProperty("--dy", Math.round(Math.sin(ang) * dist) + "px");
      el.style.animationDelay = Math.round(Math.random() * (quiet ? 40 : 80)) + "ms";
      layer.appendChild(el);
    }
    setTimeout(function () {
      if (layer) layer.innerHTML = "";
    }, quiet ? 780 : 1200);
    if (!quiet) sparkleHoldUntil = Date.now() + 720;
  }
  function bindIdleBeats() {
    if (!dockRoot || dockRoot._abhIdleBound) return;
    dockRoot._abhIdleBound = true;
    resumeDockIdle();
  }
  bindIdleBeats();
  window.abhPreviewConjureGlance = function () {
    burstDockSparkles({ quiet: true });
  };
  function formatStackCount(n) {
    try {
      return n.toLocaleString();
    } catch (err) {
      return String(n);
    }
  }
  function stackCountDigits(n) {
    var len = String(Math.max(0, parseInt(n, 10) || 0)).length;
    return Math.min(6, Math.max(1, len));
  }
  function paintCountDigits(el, n) {
    if (!el) return;
    el.textContent = String(Math.max(0, parseInt(n, 10) || 0));
    el.setAttribute("data-digits", String(stackCountDigits(n)));
  }
  function stackProgressCopy(count, need) {
    if (count < need) {
      if (count < 1) return { hint: "Save films you want to watch", cue: "" };
      return { hint: (need - count) + " more to your Someday Stack", cue: "" };
    }
    var cue = "";
    if (count === need) cue = "Conjure is ready";
    else if (count >= 25 && count % 25 === 0) cue = "Conjure something new";
    return { hint: cue ? "" : "Someday Stack", cue: cue };
  }
  function stackProgressLabel(count, need, copy) {
    if (copy.cue) return "Someday Stack, " + formatStackCount(count) + " films. " + copy.cue;
    if (count < need) return count + " of " + need + " in your Someday Stack";
    return "Someday Stack, " + formatStackCount(count) + " films";
  }
  function reduceStackMotion() {
    return !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
  }
  function burstMeterSparks(bar) {
    var layer = bar.querySelector(".abh-conjure-stack-progress-sparks");
    if (!layer || reduceStackMotion()) return;
    layer.innerHTML = "";
    var n = 14;
    for (var s = 0; s < n; s++) {
      var el = document.createElement("span");
      el.className = "abh-conjure-spark" + (s % 3 === 0 ? " is-star" : "");
      var ang = (s / n) * Math.PI * 2 + Math.random() * 0.35;
      var dist = 14 + Math.random() * 28;
      el.style.setProperty("--dx", Math.round(Math.cos(ang) * dist) + "px");
      el.style.setProperty("--dy", Math.round(Math.sin(ang) * dist) + "px");
      el.style.animationDelay = Math.round(Math.random() * 90) + "ms";
      layer.appendChild(el);
    }
    setTimeout(function () {
      if (layer) layer.innerHTML = "";
    }, 780);
  }
  function paintStackProgress(count, need) {
    var bars = document.querySelectorAll(".abh-conjure-stack-progress");
    var ready = count >= need;
    var copy = stackProgressCopy(count, need);
    Array.prototype.forEach.call(bars, function (bar) {
      var prev = parseInt(bar.getAttribute("data-count") || "0", 10);
      if (isNaN(prev)) prev = 0;
      var gained = count > prev;
      bar.hidden = false;
      bar.setAttribute("data-count", String(count));
      bar.classList.toggle("is-ready", ready);
      bar.classList.toggle("is-cue", !!copy.cue);
      bar.setAttribute("aria-label", stackProgressLabel(count, need, copy));
      var copyCount = bar.querySelector(".abh-conjure-stack-progress-count");
      if (copyCount) paintCountDigits(copyCount, count);
      var pipsWrap = bar.querySelector(".abh-conjure-stack-progress-pips");
      if (pipsWrap) {
        pipsWrap.hidden = ready;
        var pips = pipsWrap.querySelectorAll(".abh-conjure-stack-progress-pip");
        var lit = Math.min(count, need);
        Array.prototype.forEach.call(pips, function (pip, i) {
          var on = i < lit;
          pip.classList.toggle("is-on", on);
          pip.classList.remove("is-flash");
          if (gained && on && i === lit - 1 && !ready) {
            pip.classList.add("is-flash");
            setTimeout(function () { pip.classList.remove("is-flash"); }, 420);
          }
        });
      }
      var cue = bar.querySelector(".abh-conjure-stack-progress-cue");
      var cueLabel = bar.querySelector(".abh-conjure-stack-progress-cue-label");
      if (cue) {
        cue.hidden = !copy.cue;
        if (copy.cue && cueLabel) cueLabel.textContent = copy.cue;
      }
      var hint = bar.querySelector(".abh-conjure-stack-progress-hint");
      if (hint) {
        hint.hidden = !copy.hint;
        if (copy.hint) hint.textContent = copy.hint;
      }
      if (gained) {
        bar.classList.remove("is-pop");
        void bar.offsetWidth;
        bar.classList.add("is-pop");
        burstMeterSparks(bar);
        setTimeout(function () { bar.classList.remove("is-pop"); }, 620);
      }
    });
  }
  window.abhSyncConjureStack = function (count) {
    count = parseInt(count, 10);
    if (isNaN(count) || count < 0) return;
    var dockNeed = dockRoot ? parseInt(dockRoot.getAttribute("data-need") || "10", 10) : 10;
    if (!dockNeed) dockNeed = 10;
    var wrap = modal.querySelector(".abh-conjure");
    var need = wrap ? (parseInt(wrap.getAttribute("data-need") || "", 10) || dockNeed) : dockNeed;
    if (wrap) {
      var bound = tool || wrap._abhConjure;
      if (bound && typeof bound.noteStack === "function") {
        bound.noteStack(count);
      } else {
        var prevStack = parseInt(wrap.getAttribute("data-stack") || "0", 10) || 0;
        var featured = wrap.querySelector(".abh-conjure-featured");
        var soloAt = parseInt(wrap.getAttribute("data-stack-solo") || "21", 10) || 21;
        var prevBand = prevStack >= soloAt ? 2 : (prevStack >= need ? 1 : 0);
        var nextBand = count >= soloAt ? 2 : (count >= need ? 1 : 0);
        var crossed = prevBand !== nextBand;
        if (featured && crossed && featured.getAttribute("data-touched") !== "1") {
          var featOn = count < soloAt;
          var stackOn = count >= need;
          featured.setAttribute("aria-pressed", featOn ? "true" : "false");
          var chip = wrap.querySelector(".abh-conjure-featured-only");
          if (chip) chip.setAttribute("aria-pressed", featOn && !stackOn ? "true" : "false");
          var opt = featured.closest(".abh-conjure-include");
          if (opt) opt.classList.toggle("is-current", featOn);
          var stackSrc = wrap.querySelector(".abh-conjure-stack");
          if (stackSrc) {
            stackSrc.setAttribute("aria-pressed", stackOn ? "true" : "false");
            var stackChip = wrap.querySelector(".abh-conjure-stack-only");
            if (stackChip) stackChip.setAttribute("aria-pressed", "false");
            var stackOpt = stackSrc.closest(".abh-conjure-include");
            if (stackOpt) stackOpt.classList.toggle("is-current", stackOn);
          }
        }
        wrap.setAttribute("data-stack", String(count));
        var featOnlyOn = wrap.querySelector(".abh-conjure-featured-only");
        var featOnly = !!(featOnlyOn && featOnlyOn.getAttribute("aria-pressed") === "true");
        var featOn = !!(featured && featured.getAttribute("aria-pressed") === "true");
        wrap.classList.toggle("is-featured-fill", featOnly);
        wrap.classList.toggle("is-including-featured", featOn && !featOnly);
      }
      if (bound && typeof bound.setLocked === "function") {
        bound.setLocked(false);
      } else {
        wrap.classList.remove("is-locked");
        var note = wrap.querySelector(".abh-conjure-locked-note");
        if (note) note.hidden = true;
      }
    }
    if (dockRoot) {
      dockRoot.setAttribute("data-stack", String(count));
      dockRoot.classList.remove("is-locked");
      dockRoot.classList.add("is-ready");
      paintDock(readDesk() ? (readDesk().items || []) : []);
    }
    paintStackProgress(count, need);
  };
  window.abhPreviewSomedayAdd = function () {
    var n = dockRoot ? parseInt(dockRoot.getAttribute("data-stack") || "0", 10) : 0;
    if (isNaN(n) || n < 0) n = 0;
    window.abhSyncConjureStack(n + 1);
    return n;
  };
  function paintCatalogTally(sel, n) {
    document.querySelectorAll(sel).forEach(function (el) {
      el.textContent = "(" + n + ")";
    });
  }
  function paintStuffTally(key, n) {
    n = Math.max(0, parseInt(n, 10) || 0);
    var text = "(" + n + ")";
    document.querySelectorAll('.abh-my-stuff-menu a[data-abh-stuff="' + key + '"]').forEach(function (a) {
      var tally = a.querySelector(".abh-my-stuff-tally");
      if (!tally) {
        tally = document.createElement("span");
        tally.className = "abh-my-stuff-tally";
        a.appendChild(document.createTextNode(" "));
        a.appendChild(tally);
      }
      tally.textContent = text;
    });
  }
  function bumpInviteCount(link, num) {
    if (!link || reduceStackMotion()) return;
    link.classList.remove("is-pop");
    void link.offsetWidth;
    link.classList.add("is-pop");
    setTimeout(function () { if (link) link.classList.remove("is-pop"); }, 620);
    if (!num) return;
    num.classList.remove("is-bump");
    void num.offsetWidth;
    num.classList.add("is-bump");
    setTimeout(function () { if (num) num.classList.remove("is-bump"); }, 560);
  }
  function paintHeaderInviteCount(sel, n, one, many) {
    n = Math.max(0, parseInt(n, 10) || 0);
    document.querySelectorAll(sel).forEach(function (link) {
      var prev = parseInt(link.getAttribute("data-count") || "0", 10);
      if (isNaN(prev)) prev = 0;
      link.setAttribute("data-count", String(n));
      var lab = n === 1 ? one : many.replace("%s", String(n));
      link.setAttribute("aria-label", lab);
      link.setAttribute("title", lab);
      var num = link.querySelector(".header-library-invite-icon-count");
      if (num) paintCountDigits(num, n);
      if (n > prev) bumpInviteCount(link, num);
    });
  }
  window.abhNoteLibraryCounts = function (counts, item) {
    if (!counts) return;
    rememberSomedayPills(item);
    if (counts.unwatched != null) {
      window.abhSyncConjureStack(counts.unwatched);
      paintCatalogTally(".abh-my-catalog .abh-home-recent-stack .abh-front-section-tally", parseInt(counts.unwatched, 10) || 0);
      paintStuffTally("someday", counts.unwatched);
    }
    if (counts.calendar != null) {
      var nCal = parseInt(counts.calendar, 10);
      if (isNaN(nCal) || nCal < 0) nCal = 0;
      paintHeaderInviteCount(
        ".header-library-invite-cal",
        nCal,
        "Calendar, 1 date",
        "Calendar, %s dates"
      );
      paintCatalogTally(".abh-my-catalog .abh-home-recent-cal .abh-front-section-tally", nCal);
      paintStuffTally("calendar", nCal);
      document.querySelectorAll(".abh-loop-nav-calendar").forEach(function (a) {
        var tally = a.querySelector(".abh-loop-nav-tally");
        if (!tally) return;
        tally.textContent = " (" + nCal + ")";
        var longEl = a.querySelector(".abh-loop-nav-long");
        var label = longEl ? (longEl.textContent || "").trim() : "Calendar";
        a.setAttribute("aria-label", label + " (" + nCal + ")");
      });
    }
    if (counts.pinboard != null) {
      var nPin = parseInt(counts.pinboard, 10);
      if (isNaN(nPin) || nPin < 0) nPin = 0;
      paintHeaderInviteCount(
        ".header-library-invite-pin",
        nPin,
        "Pinboard, 1 pin",
        "Pinboard, %s pins"
      );
      paintStuffTally("pinboard", nPin);
    }
    if (counts.watched == null) return;
    var saw = document.querySelector(".header-library-invite-sawit");
    if (!saw) return;
    var prev = parseInt(saw.getAttribute("data-count") || "0", 10);
    if (isNaN(prev)) prev = 0;
    var n = parseInt(counts.watched, 10) || 0;
    saw.setAttribute("data-count", String(n));
    var lab = n === 1 ? "Saw it, 1 film" : "Saw it, " + n + " films";
    saw.setAttribute("aria-label", lab);
    saw.setAttribute("title", lab);
    var num = saw.querySelector(".header-library-invite-sawit-count");
    if (num) paintCountDigits(num, n);
    paintCatalogTally(".abh-my-catalog .abh-home-recent-saw .abh-front-section-tally", n);
    paintStuffTally("saw", n);
    if (n > prev) {
      var reduce = !!(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);
      var icon = saw.querySelector(".abh-saw-tv-icon");
      if (icon && !reduce) {
        icon.classList.remove("is-blink");
        void icon.offsetWidth;
        icon.classList.add("is-blink");
        setTimeout(function () { if (icon) icon.classList.remove("is-blink"); }, 450);
      }
      if (!reduce) {
        saw.classList.remove("is-pop");
        void saw.offsetWidth;
        saw.classList.add("is-pop");
        setTimeout(function () { if (saw) saw.classList.remove("is-pop"); }, 620);
        if (num) {
          num.classList.remove("is-bump");
          void num.offsetWidth;
          num.classList.add("is-bump");
          setTimeout(function () { if (num) num.classList.remove("is-bump"); }, 560);
        }
        var flash = saw.querySelector(".abh-saw-tick-flash");
        if (flash) {
          flash.classList.remove("is-fire");
          void flash.offsetWidth;
          flash.classList.add("is-fire");
        }
      }
    }
  };
  window.abhAfterStackSparkle = function (fn) {
    if (typeof fn !== "function") return;
    var wait = Math.max(0, sparkleHoldUntil - Date.now());
    if (!wait) fn();
    else setTimeout(fn, wait);
  };
  function notePicksRestore(restore) {
    if (!restore) return;
    if (typeof window.abhHomePicksBringFront === "function") {
      window.abhHomePicksBringFront(restore);
      return;
    }
    // No Picks shelf on this page (e.g. movie journal). Still pin the snap so
    // the next home boot does not reopen on a stale cursor.
    try {
      sessionStorage.setItem("abh_home_picks_snap_v5", JSON.stringify({
        at: parseInt(restore.cursor, 10) || 0,
        movieId: parseInt(restore.movie_id, 10) || 0,
        tmdb: String(restore.tmdb || "").replace(/\D/g, ""),
        t: Date.now()
      }));
    } catch (err) {}
  }
  window.abhApplyLibrarySave = function (payload, then) {
    var data = payload && payload.counts ? payload : (payload && payload.data ? payload.data : payload);
    if (data && data.counts && typeof window.abhNoteLibraryCounts === "function") {
      window.abhNoteLibraryCounts(data.counts, data.item);
    }
    if (data && data.picks_restore) notePicksRestore(data.picks_restore);
    if (data && data.item && data.item.queued && !data.picks_restore && typeof window.abhPicksDropQueued === "function") {
      window.abhPicksDropQueued(data.item.movie_post_id || 0, data.item.tmdb || "");
    }
    // Sync movie-page icons before Next Up paint so a paint error cannot leave
    // the journal Next Up control stuck disabled / out of date.
    if (typeof window.abhSyncMoviePlaceFromItem === "function") {
      if (data && data.item) {
        window.abhSyncMoviePlaceFromItem(data.item);
      } else if (data && data.picks_restore) {
        // Picks put-back deletes the library row; clear Next Up on this page.
        window.abhSyncMoviePlaceFromItem(null, {
          deleted: true,
          tmdb: data.picks_restore.tmdb || ""
        });
      }
    }
    try {
      if (data && Object.prototype.hasOwnProperty.call(data, "recent_html") && typeof window.abhPaintHomeRecentStack === "function") {
        window.abhPaintHomeRecentStack(data.recent_html);
      }
      if (data && Object.prototype.hasOwnProperty.call(data, "saw_html") && typeof window.abhPaintHomeRecentSaw === "function") {
        window.abhPaintHomeRecentSaw(data.saw_html);
      }
      if (data && Object.prototype.hasOwnProperty.call(data, "calendar_html") && typeof window.abhPaintHomeRecentCal === "function") {
        window.abhPaintHomeRecentCal(data.calendar_html);
      }
      if (data && Object.prototype.hasOwnProperty.call(data, "pinboard_html") && typeof window.abhPaintHomePinboard === "function") {
        window.abhPaintHomePinboard(data.pinboard_html);
      }
      if (data && Object.prototype.hasOwnProperty.call(data, "nextup_html")) {
        if (typeof window.abhPaintNextUpModal === "function") {
          window.abhPaintNextUpModal(data.nextup_html);
        } else if (typeof window.abhPaintNextUpDock === "function") {
          window.abhPaintNextUpDock();
        }
      }
    } catch (err) {}
    if (data && data.item && !data.item.queued && typeof window.abhClearNextUpHold === "function") {
      window.abhClearNextUpHold(data.item);
    }
    if (data && Object.prototype.hasOwnProperty.call(data, "nextup_html") && typeof window.abhSyncListingNextUpHolds === "function") {
      window.abhSyncListingNextUpHolds();
    }
    if (typeof then === "function") window.abhAfterStackSparkle(then);
  };
  (function wrapLibraryFetch() {
    var orig = window.fetch;
    if (!orig || orig._abhNoteCounts) return;
    function actionOf(init) {
      var body = init && init.body;
      if (!body) return "";
      try {
        if (typeof body === "string") {
          var m = body.match(/(?:^|&)action=([^&]*)/);
          return m ? decodeURIComponent(m[1].replace(/\+/g, " ")) : "";
        }
        if (typeof body.get === "function") return body.get("action") || "";
      } catch (err) {}
      return "";
    }
    function wrapped(input, init) {
      var action = actionOf(init);
      var watch = action === "abh_save_library" || action === "abh_library_mark_watch" || action === "abh_remove_from_library" || action === "abh_library_toggle_love" || action === "abh_library_calendar_year" || action === "abh_profile_collage_pin_stills" || action === "abh_profile_collage_place" || action === "abh_profile_collage_place_many" || action === "abh_profile_collage_unplace" || action === "abh_profile_collage_save";
      var req = orig.apply(this, arguments);
      if (!watch) return req;
      return req.then(function (res) {
        try {
          res.clone().json().then(function (data) {
            if (data && data.success && data.data && data.data.counts && typeof window.abhNoteLibraryCounts === "function") {
              window.abhNoteLibraryCounts(data.data.counts, data.data.item);
            }
          }).catch(function () {});
        } catch (err) {}
        return res;
      });
    }
    wrapped._abhNoteCounts = true;
    window.fetch = wrapped;
  })();
  window.abhOpenConjureModal = open;
  window.abhCloseConjureModal = close;
  window.abhHoldConjureDesk = holdDesk;
  window.abhClearConjureDesk = clearDesk;
  window.abhDropConjureFilm = function (movieId, tmdb) {
    movieId = String(movieId || "").replace(/\D/g, "");
    tmdb = String(tmdb || "").replace(/\D/g, "");
    var wrap = modal.querySelector(".abh-conjure");
    var bound = tool || (wrap && wrap._abhConjure);
    if (bound && typeof bound.dropFilm === "function") {
      bound.dropFilm(movieId, tmdb);
    }
    var snap = readDesk();
    if (!snap) {
      paintDock([]);
      return;
    }
    function keep(item) {
      if (!item) return false;
      var tm = String(item.tmdb || "").replace(/\D/g, "");
      var pid = String(item.movie_post_id || item.movieId || "").replace(/\D/g, "");
      if (tmdb && tm === tmdb) return false;
      if (movieId && movieId !== "0" && pid === movieId) return false;
      return true;
    }
    snap.items = (snap.items || []).filter(keep);
    snap.sessionItems = (snap.sessionItems || []).filter(keep);
    if (!snap.items.length) {
      clearDesk();
      return;
    }
    if (window.abhConjureDeskStore) {
      window.abhConjureDeskStore.write(snap);
    } else {
      try {
        sessionStorage.setItem(DESK, JSON.stringify(snap));
      } catch (err) {}
    }
    paintDock(snap.items);
  };
  document.addEventListener("click", function (e) {
    var homeLink = e.target.closest(".abh-conjure-locked-home");
    if (homeLink) {
      e.preventDefault();
      close();
      var href = homeLink.getAttribute("href") || "/";
      try {
        var dest = new URL(href, window.location.origin);
        if (dest.pathname !== window.location.pathname) {
          window.location.href = dest.href;
        }
      } catch (err) {
        window.location.href = href;
      }
      return;
    }
    var openBtn = e.target.closest("[data-abh-open-conjure]");
    if (openBtn) {
      e.preventDefault();
      open(triggerOpts(openBtn));
      return;
    }
    var trailerClose = e.target.closest(".abh-conjure-trailer-close");
    if (trailerClose) {
      e.preventDefault();
      stopTrailer();
      return;
    }
    if (e.target.closest(".abh-conjure-modal-close")) {
      close();
      return;
    }
    if (e.target.closest("#abh-conjure-dock")) {
      e.preventDefault();
      burstDockSparkles();
      if (!modal.hidden) return;
      open({});
      return;
    }
    if (e.target === modal) {
      if (readDesk()) dock();
      else close();
    }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape") return;
    if (isDocked()) return;
    if (modal.hidden) return;
    if (isPlayingTrailer()) {
      stopTrailer();
      return;
    }
    if (closeFilterSheet()) return;
    if (readDesk()) dock();
    else close();
  });
  window.addEventListener("pagehide", function () {
    holdDesk();
  });
  document.addEventListener("visibilitychange", function () {
    if (document.hidden) holdDesk();
  });
  tryDockFromDesk();
  document.addEventListener("DOMContentLoaded", tryDockFromDesk);
  window.addEventListener("pageshow", function () {
    tryDockFromDesk();
  });
})();
</script>
	<?php
}, 101 );
