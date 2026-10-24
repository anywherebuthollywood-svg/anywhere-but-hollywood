<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Members' physical-media collection and the catalog contributions that earn
 * them credit.
 *
 * The collection is a table rather than user meta because a shelf is queried
 * by disc and by film, and a row must survive a disc being edited. A correction
 * is a pending post until an editor accepts it, so a note in the queue is not
 * counted as a contribution before someone has read it.
 */
define( 'ABH_COLLECTION_DB_VER', 1 );

function abh_collection_enabled() {
	return (string) get_option( 'abh_collection_enabled', '1' ) === '1';
}

function abh_collection_set_enabled( $on ) {
	$on = $on ? '1' : '0';
	update_option( 'abh_collection_enabled', $on, true );
	wp_cache_delete( 'abh_collection_enabled', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
}

function abh_collection_table() {
	global $wpdb;
	return $wpdb->prefix . 'abh_collection';
}

function abh_collection_table_ready() {
	static $ready = false;
	if ( $ready ) {
		return true;
	}
	global $wpdb;
	$table = abh_collection_table();
	$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	$ready = $found === $table;
	return $ready;
}

function abh_collection_install_table() {
	$installed = (int) get_option( 'abh_collection_db_ver', 0 );
	if ( $installed >= ABH_COLLECTION_DB_VER ) {
		return;
	}
	if ( abh_collection_table_ready() ) {
		update_option( 'abh_collection_db_ver', ABH_COLLECTION_DB_VER, true );
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = abh_collection_table();
	$charset = $wpdb->get_charset_collate();
	$sql     = "CREATE TABLE {$table} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		disc_id bigint(20) unsigned NOT NULL,
		movie_id bigint(20) unsigned NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY user_disc (user_id, disc_id),
		KEY user_id (user_id),
		KEY disc_id (disc_id),
		KEY movie_id (movie_id)
	) {$charset};";
	dbDelta( $sql );
	update_option( 'abh_collection_db_ver', ABH_COLLECTION_DB_VER, true );
}

add_action( 'init', 'abh_collection_install_table', 1 );

/**
 * A valid disc is a published physical-media post with a published film parent.
 *
 * @param int $disc_id
 * @return WP_Post|null
 */
function abh_collection_disc_post( $disc_id ) {
	$disc = get_post( (int) $disc_id );
	if ( ! ( $disc instanceof WP_Post ) || $disc->post_type !== 'abh_disc' || $disc->post_status !== 'publish' ) {
		return null;
	}
	$movie = get_post( (int) $disc->post_parent );
	if ( ! ( $movie instanceof WP_Post ) || $movie->post_type !== 'movie' || $movie->post_status !== 'publish' ) {
		return null;
	}
	return $disc;
}

function abh_collection_user_owns( $disc_id, $user_id = 0 ) {
	$disc_id = (int) $disc_id;
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( $disc_id < 1 || $user_id < 1 || ! abh_collection_table_ready() ) {
		return false;
	}
	global $wpdb;
	$table = abh_collection_table();
	return (bool) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE user_id = %d AND disc_id = %d LIMIT 1",
			$user_id,
			$disc_id
		)
	);
}

/**
 * Whether a member owns any edition of a film.
 *
 * The movie page uses this to offer one View Collection button for the whole
 * panel instead of repeating the link on every row.
 *
 * @param int $movie_id
 * @param int $user_id
 * @return bool
 */
function abh_collection_user_owns_movie( $movie_id, $user_id = 0 ) {
	$movie_id = (int) $movie_id;
	$user_id  = $user_id ? (int) $user_id : get_current_user_id();
	if ( $movie_id < 1 || $user_id < 1 || ! abh_collection_table_ready() ) {
		return false;
	}
	global $wpdb;
	$table = abh_collection_table();
	return (bool) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT 1 FROM {$table} WHERE user_id = %d AND movie_id = %d LIMIT 1",
			$user_id,
			$movie_id
		)
	);
}

/**
 * Add or remove one disc from a member's collection.
 *
 * @param int  $user_id
 * @param int  $disc_id
 * @param bool $owns
 * @return bool
 */
function abh_collection_set( $user_id, $disc_id, $owns ) {
	$user_id = (int) $user_id;
	$disc_id = (int) $disc_id;
	if ( ! abh_collection_enabled() || $user_id < 1 || ! abh_collection_disc_post( $disc_id ) || ! abh_collection_table_ready() ) {
		return false;
	}
	global $wpdb;
	$table = abh_collection_table();
	if ( ! $owns ) {
		$wpdb->delete(
			$table,
			array(
				'user_id' => $user_id,
				'disc_id' => $disc_id,
			),
			array( '%d', '%d' )
		);
		do_action( 'abh_collection_changed', $user_id, $disc_id, false );
		return true;
	}
	$movie_id = (int) get_post_field( 'post_parent', $disc_id );
	$exists   = abh_collection_user_owns( $disc_id, $user_id );
	if ( ! $exists ) {
		$wpdb->insert(
			$table,
			array(
				'user_id'    => $user_id,
				'disc_id'    => $disc_id,
				'movie_id'   => $movie_id,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s' )
		);
	}
	do_action( 'abh_collection_changed', $user_id, $disc_id, true );
	return true;
}

function abh_collection_count( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 || ! abh_collection_table_ready() ) {
		return 0;
	}
	global $wpdb;
	$table = abh_collection_table();
	return (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE user_id = %d", $user_id )
	);
}

/**
 * The collection, newest first, with films and rows joined live so a renamed
 * film or an edited edition is never shown from a stale copy.
 *
 * @param int $user_id
 * @param int $limit
 * @return array[]
 */
function abh_collection_items( $user_id, $limit = 500 ) {
	$user_id = (int) $user_id;
	$limit   = max( 1, min( 1000, (int) $limit ) );
	if ( $user_id < 1 || ! abh_collection_table_ready() ) {
		return array();
	}
	global $wpdb;
	$table = abh_collection_table();
	$rows  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT c.disc_id, d.post_parent AS movie_id, c.created_at
			FROM {$table} c
			INNER JOIN {$wpdb->posts} d ON d.ID = c.disc_id AND d.post_type = 'abh_disc' AND d.post_status = 'publish'
			INNER JOIN {$wpdb->posts} p ON p.ID = d.post_parent AND p.post_type = 'movie' AND p.post_status = 'publish'
			WHERE c.user_id = %d
			ORDER BY c.created_at DESC, c.id DESC
			LIMIT %d",
			$user_id,
			$limit
		)
	);
	$out = array();
	foreach ( (array) $rows as $row ) {
		$out[] = array(
			'disc_id'    => (int) $row->disc_id,
			'movie_id'   => (int) $row->movie_id,
			'created_at' => (string) $row->created_at,
		);
	}
	return $out;
}

/**
 * What a member has given the catalog: published member rows, and corrections
 * an editor has accepted. A pending correction is deliberately not counted.
 *
 * @param int $user_id
 * @return array{editions:int,corrections:int,total:int}
 */
function abh_member_contribution_counts( $user_id ) {
	$user_id = (int) $user_id;
	$empty   = array(
		'editions'    => 0,
		'corrections' => 0,
		'total'       => 0,
	);
	if ( $user_id < 1 ) {
		return $empty;
	}
	$editions = get_posts(
		array(
			'post_type'      => 'abh_disc',
			'post_status'    => 'publish',
			'author'         => $user_id,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'   => 'abh_disc_source',
					'value' => 'member',
				),
			),
		)
	);
	$corrections = get_posts(
		array(
			'post_type'      => 'abh_correction',
			'post_status'    => 'publish',
			'author'         => $user_id,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		)
	);
	$n = count( $editions );
	$m = count( $corrections );
	return array(
		'editions'    => $n,
		'corrections' => $m,
		'total'       => $n + $m,
	);
}

function abh_member_contribution_label( $counts ) {
	$counts = is_array( $counts ) ? $counts : array();
	$ed     = isset( $counts['editions'] ) ? (int) $counts['editions'] : 0;
	$co     = isset( $counts['corrections'] ) ? (int) $counts['corrections'] : 0;
	$bits   = array();
	if ( $ed > 0 ) {
		$bits[] = sprintf( _n( '%s edition', '%s editions', $ed, 'abh' ), number_format_i18n( $ed ) );
	}
	if ( $co > 0 ) {
		$bits[] = sprintf( _n( '%s correction', '%s corrections', $co, 'abh' ), number_format_i18n( $co ) );
	}
	return implode( ' · ', $bits );
}

add_action(
	'init',
	function () {
		register_post_type(
			'abh_correction',
			array(
				'labels'              => array(
					'name'          => 'Corrections',
					'singular_name' => 'Correction',
					'menu_name'     => 'Corrections',
					'add_new_item'  => 'Add correction',
					'edit_item'     => 'Review correction',
					'search_items'  => 'Search corrections',
					'not_found'     => 'No corrections found.',
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=movie',
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'hierarchical'        => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title', 'editor', 'author' ),
			)
		);
	},
	1
);

function abh_correction_disc_id( $correction_id ) {
	return (int) get_post_meta( (int) $correction_id, 'abh_correction_disc', true );
}

function abh_correction_movie_id( $correction_id ) {
	$movie_id = (int) get_post_meta( (int) $correction_id, 'abh_correction_movie', true );
	if ( $movie_id < 1 ) {
		$movie_id = (int) get_post_field( 'post_parent', (int) $correction_id );
	}
	return $movie_id;
}

function abh_correction_source_url( $correction_id ) {
	return (string) get_post_meta( (int) $correction_id, 'abh_correction_source_url', true );
}

/**
 * File a correction for a specific edition. The queue is pending until staff
 * accept it, so submitting one is not itself a credited contribution.
 *
 * @param int    $movie_id
 * @param int    $disc_id
 * @param string $message
 * @param string $source_url
 * @param int    $author_id
 * @return int Correction post ID, or 0.
 */
function abh_correction_submit( $movie_id, $disc_id, $message, $source_url = '', $author_id = 0 ) {
	$movie_id  = (int) $movie_id;
	$disc_id   = (int) $disc_id;
	$author_id = $author_id ? (int) $author_id : get_current_user_id();
	$movie     = get_post( $movie_id );
	$disc      = abh_collection_disc_post( $disc_id );
	if ( $author_id < 1 || ! $movie || $movie->post_type !== 'movie' || $movie->post_status !== 'publish' || ! $disc || (int) $disc->post_parent !== $movie_id ) {
		return 0;
	}
	$message = sanitize_textarea_field( (string) $message );
	if ( strlen( trim( $message ) ) < 5 ) {
		return 0;
	}
	$source_url = function_exists( 'abh_disc_source_url' ) ? abh_disc_source_url( $source_url ) : esc_url_raw( (string) $source_url );
	$title      = 'Correction: ' . get_the_title( $movie_id );
	$disc_title = get_the_title( $disc_id );
	if ( is_string( $disc_title ) && $disc_title !== '' ) {
		$title .= ' — ' . $disc_title;
	}
	$id = wp_insert_post(
		array(
			'post_type'    => 'abh_correction',
			'post_status'  => 'pending',
			'post_author'  => $author_id,
			'post_parent'  => $movie_id,
			'post_title'   => wp_strip_all_tags( $title ),
			'post_content' => $message,
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	update_post_meta( $id, 'abh_correction_disc', $disc_id );
	update_post_meta( $id, 'abh_correction_movie', $movie_id );
	update_post_meta( $id, 'abh_correction_source_url', $source_url );
	update_post_meta( $id, 'abh_correction_submitted_at', time() );
	return (int) $id;
}

function abh_correction_user_over_limit( $user_id ) {
	$user_id = (int) $user_id;
	if ( $user_id < 1 ) {
		return true;
	}
	$count = count(
		get_posts(
			array(
				'post_type'      => 'abh_correction',
				'post_status'    => array( 'pending', 'publish' ),
				'author'         => $user_id,
				'posts_per_page' => 13,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'date_query'     => array(
					array( 'after' => '24 hours ago' ),
				),
			)
		)
	);
	return $count >= 12;
}


function abh_collection_base_url() {
	$base = function_exists( 'abh_nav_library_url' ) ? abh_nav_library_url() : home_url( '/library/' );
	$base = remove_query_arg(
		array( 'view', 'entry', 'pg', 'q', 'sort', 'watched', 'unwatched', 'month', 'calyear' ),
		$base
	);
	return $base;
}

function abh_collection_url() {
	return add_query_arg( 'view', 'collection', abh_collection_base_url() );
}

function abh_missing_editions_url() {
	return add_query_arg( 'view', 'missing', abh_collection_base_url() );
}

function abh_collection_login_url( $movie_id = 0 ) {
	$redirect = $movie_id ? get_permalink( (int) $movie_id ) : abh_collection_url();
	if ( ! is_string( $redirect ) || $redirect === '' ) {
		$redirect = home_url( '/' );
	}
	return wp_login_url( $redirect . '#abh-discs' );
}

function abh_collection_redirect( $movie_id, $args = array() ) {
	if ( ! empty( $_POST['abh_collection_return'] ) ) {
		$url = abh_collection_url();
		if ( ! empty( $args['abh_disc'] ) ) {
			$url = add_query_arg( 'abh_disc', sanitize_key( (string) $args['abh_disc'] ), $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
	if ( function_exists( 'abh_disc_redirect' ) ) {
		abh_disc_redirect( $movie_id, $args );
	}
	wp_safe_redirect( get_permalink( (int) $movie_id ) );
	exit;
}

add_action(
	'template_redirect',
	function () {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || $_SERVER['REQUEST_METHOD'] !== 'POST' || empty( $_POST['abh_disc_action'] ) ) {
			return;
		}
		$action   = sanitize_key( wp_unslash( $_POST['abh_disc_action'] ) );
		$movie_id = isset( $_POST['abh_disc_movie'] ) ? (int) $_POST['abh_disc_movie'] : 0;
		$disc_id  = isset( $_POST['abh_disc_id'] ) ? (int) $_POST['abh_disc_id'] : 0;
		if ( ! in_array( $action, array( 'own', 'unown', 'correct' ), true ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( abh_collection_login_url( $movie_id ) );
			exit;
		}
		if ( $movie_id < 1 ) {
			abh_collection_redirect( $movie_id, array( 'abh_disc' => 'error' ) );
		}
		$nonce_action = $action === 'correct' ? 'abh_correct_disc_' . $disc_id : 'abh_own_disc_' . $disc_id;
		if ( ! isset( $_POST['abh_disc_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['abh_disc_nonce'] ), $nonce_action ) ) {
			abh_collection_redirect( $movie_id, array( 'abh_disc' => 'error', 'abh_disc_msg' => 'Please try again.' ) );
		}
		$disc = abh_collection_disc_post( $disc_id );
		if ( ! $disc || (int) $disc->post_parent !== $movie_id ) {
			abh_collection_redirect( $movie_id, array( 'abh_disc' => 'error', 'abh_disc_msg' => 'Could not find that edition.' ) );
		}
		if ( $action === 'own' || $action === 'unown' ) {
			if ( ! abh_collection_enabled() ) {
				abh_collection_redirect( $movie_id, array( 'abh_disc' => 'error' ) );
			}
			$ok = abh_collection_set( get_current_user_id(), $disc_id, $action === 'own' );
			abh_collection_redirect(
				$movie_id,
				array(
					'abh_disc' => $ok ? ( $action === 'own' ? 'owned' : 'unowned' ) : 'error',
				)
			);
		}
		if ( ! empty( $_POST['abh_disc_website'] ) ) {
			abh_collection_redirect( $movie_id, array( 'abh_disc' => 'corrected' ) );
		}
		if ( abh_correction_user_over_limit( get_current_user_id() ) ) {
			abh_collection_redirect( $movie_id, array( 'abh_disc' => 'error', 'abh_disc_msg' => 'You can send up to 12 corrections per day.' ) );
		}
		$message = isset( $_POST['abh_correction_message'] ) ? wp_unslash( $_POST['abh_correction_message'] ) : '';
		$source  = isset( $_POST['abh_correction_source'] ) ? wp_unslash( $_POST['abh_correction_source'] ) : '';
		$id      = abh_correction_submit( $movie_id, $disc_id, $message, $source );
		abh_collection_redirect(
			$movie_id,
			array(
				'abh_disc'     => $id ? 'corrected' : 'error',
				'abh_disc_msg' => $id ? '' : 'Add a note of at least five characters.',
			)
		);
	},
	5
);


add_action(
	'add_meta_boxes',
	function () {
		add_meta_box(
			'abh_correction_review',
			'Correction review',
			'abh_correction_review_box',
			'abh_correction',
			'side',
			'high'
		);
	}
);

function abh_correction_review_box( $post ) {
	$movie_id = abh_correction_movie_id( $post->ID );
	$disc_id  = abh_correction_disc_id( $post->ID );
	$source   = abh_correction_source_url( $post->ID );
	echo '<p><strong>Film:</strong> ';
	if ( $movie_id && get_edit_post_link( $movie_id ) ) {
		echo '<a href="' . esc_url( get_edit_post_link( $movie_id ) ) . '">' . esc_html( get_the_title( $movie_id ) ) . '</a>';
	} else {
		echo '—';
	}
	echo '</p><p><strong>Edition:</strong> ';
	if ( $disc_id && get_edit_post_link( $disc_id ) ) {
		echo '<a href="' . esc_url( get_edit_post_link( $disc_id ) ) . '">' . esc_html( get_the_title( $disc_id ) ) . '</a>';
	} else {
		echo '—';
	}
	echo '</p>';
	if ( $source !== '' ) {
		echo '<p><strong>Source:</strong> <a href="' . esc_url( $source ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $source ) . '</a></p>';
	}
	echo '<p class="description">Apply the change to the edition first. Accepting is what credits the contributor; it does not edit the edition itself.</p>';
	if ( $post->post_status === 'publish' ) {
		$reviewer = (int) get_post_meta( $post->ID, 'abh_correction_reviewed_by', true );
		echo '<p><strong>Accepted</strong>';
		if ( $reviewer ) {
			$user = get_userdata( $reviewer );
			echo ' by ' . esc_html( $user ? $user->display_name : 'staff' );
		}
		echo '.</p>';
		return;
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="abh_correction_review" />';
	echo '<input type="hidden" name="correction" value="' . (int) $post->ID . '" />';
	wp_nonce_field( 'abh_correction_review_' . $post->ID, 'abh_correction_nonce' );
	echo '<p><button type="submit" name="decision" value="accept" class="button button-primary">Accept for credit</button></p>';
	echo '<p><button type="submit" name="decision" value="decline" class="button">Decline</button></p>';
	echo '</form>';
}

add_action(
	'admin_post_abh_correction_review',
	function () {
		$id = isset( $_POST['correction'] ) ? (int) $_POST['correction'] : 0;
		if ( $id < 1 || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'You cannot review that correction.' );
		}
		check_admin_referer( 'abh_correction_review_' . $id, 'abh_correction_nonce' );
		$decision = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		if ( $decision === 'accept' ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
			update_post_meta( $id, 'abh_correction_reviewed_by', get_current_user_id() );
			update_post_meta( $id, 'abh_correction_reviewed_at', time() );
			$notice = 'accepted';
		} elseif ( $decision === 'decline' ) {
			wp_trash_post( $id );
			$notice = 'declined';
		} else {
			wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
			exit;
		}
		$back = add_query_arg( 'abh_correction', $notice, get_edit_post_link( $id, 'raw' ) );
		wp_safe_redirect( $back );
		exit;
	}
);

add_filter(
	'manage_abh_correction_posts_columns',
	function ( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( $key === 'title' ) {
				$out['abh_film']    = 'Film';
				$out['abh_edition'] = 'Edition';
				$out['abh_source']  = 'Source';
			}
		}
		return $out;
	}
);

add_action(
	'manage_abh_correction_posts_custom_column',
	function ( $column, $post_id ) {
		if ( $column === 'abh_film' ) {
			$movie_id = abh_correction_movie_id( $post_id );
			echo $movie_id ? esc_html( get_the_title( $movie_id ) ) : '—';
		} elseif ( $column === 'abh_edition' ) {
			$disc_id = abh_correction_disc_id( $post_id );
			echo $disc_id ? esc_html( get_the_title( $disc_id ) ) : '—';
		} elseif ( $column === 'abh_source' ) {
			$url = abh_correction_source_url( $post_id );
			echo $url !== '' ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">source</a>' : '—';
		}
	},
	10,
	2
);


function abh_collection_check_icon() {
	return '<svg viewBox="0 0 20 20" width="13" height="13" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m4.5 10.5 3.5 3.5 7.5-8"/></svg>';
}

function abh_collection_plus_icon() {
	return '<svg viewBox="0 0 20 20" width="13" height="13" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" d="M10 4.5v11M4.5 10h11"/></svg>';
}

function abh_collection_correction_icon() {
	return '<svg viewBox="0 0 20 20" width="13" height="13" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" d="M3.5 4.5h13v8h-7l-3 3v-3h-3z"/><path fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" d="M10 6.5v3M10 11.3v.1"/></svg>';
}

/**
 * The per-row ownership toggle. Only a signed-in member sees it: a guest gets
 * the sign-in invitation in the toolbar instead.
 *
 * @param WP_Post $disc
 * @param int     $movie_id
 * @return string
 */
function abh_collection_own_form_html( $disc, $movie_id ) {
	if ( ! abh_collection_enabled() || ! ( $disc instanceof WP_Post ) || ! is_user_logged_in() ) {
		return '';
	}
	$movie_id = (int) $movie_id;
	$disc_id  = (int) $disc->ID;
	$owns     = abh_collection_user_owns( $disc_id );
	// Ownership is a status on the card, not a control: a member manages the
	// shelf from the collection page, where Remove asks for confirmation.
	if ( $owns ) {
		return '<span class="abh-disc-own is-owned" title="In your collection">'
			. abh_collection_check_icon()
			. '<span>Owned</span></span>';
	}
	$label    = 'I own this';
	$html     = '<form class="abh-disc-own-form" method="post" action="' . esc_url( get_permalink( $movie_id ) ) . '#abh-discs">';
	$html    .= '<input type="hidden" name="abh_disc_action" value="own" />';
	$html    .= '<input type="hidden" name="abh_disc_movie" value="' . $movie_id . '" />';
	$html    .= '<input type="hidden" name="abh_disc_id" value="' . $disc_id . '" />';
	$html    .= wp_nonce_field( 'abh_own_disc_' . $disc_id, 'abh_disc_nonce', true, false );
	$html    .= '<button type="submit" class="abh-disc-own" aria-pressed="false" title="Add this edition to your collection">';
	$html    .= abh_collection_plus_icon();
	$html    .= '<span>' . esc_html( $label ) . '</span></button></form>';
	return $html;
}

/**
 * A correction is filed against one edition, so two pressings cannot be
 * confused in the queue.
 *
 * @param WP_Post $disc
 * @param int     $movie_id
 * @return string
 */
function abh_disc_correction_form_html( $disc, $movie_id ) {
	if ( ! ( $disc instanceof WP_Post ) || ! is_user_logged_in() ) {
		return '';
	}
	$movie_id = (int) $movie_id;
	$disc_id  = (int) $disc->ID;
	$html     = '<details class="abh-disc-correct-box">';
	$html    .= '<summary aria-label="Suggest a correction" data-tooltip="Suggest a correction">' . abh_collection_correction_icon() . '<span class="abh-disc-correct-label">Correct</span></summary>';
	$html    .= '<form class="abh-disc-correct-form" method="post" action="' . esc_url( get_permalink( $movie_id ) ) . '#abh-discs">';
	$html    .= '<div class="abh-disc-correct-head"><span>Correct this edition</span><button type="button" class="abh-disc-correct-close" aria-label="Close correction form">&times;</button></div>';
	$html    .= '<input type="hidden" name="abh_disc_action" value="correct" />';
	$html    .= '<input type="hidden" name="abh_disc_movie" value="' . $movie_id . '" />';
	$html    .= '<input type="hidden" name="abh_disc_id" value="' . $disc_id . '" />';
	$html    .= wp_nonce_field( 'abh_correct_disc_' . $disc_id, 'abh_disc_nonce', true, false );
	$html    .= '<p class="abh-disc-honeypot"><label>Website <input type="text" name="abh_disc_website" value="" tabindex="-1" autocomplete="off" /></label></p>';
	$html    .= '<p class="abh-disc-field"><label>What should be corrected?<textarea name="abh_correction_message" rows="3" maxlength="2000" required placeholder="The catalog number is…, the year should be…"></textarea></label></p>';
	$html    .= '<p class="abh-disc-field"><label>Source URL <span>(optional)</span><input type="url" name="abh_correction_source" maxlength="500" placeholder="https://…" /></label></p>';
	$html    .= '<p class="abh-disc-submit"><button type="submit" class="abh-submit button">Send correction</button></p>';
	$html    .= '</form></details>';
	return $html;
}


function abh_collection_styles() {
	$css  = '.abh-collection,.abh-missing{max-width:100%;margin:0;color:#2A4657;}';
	$css .= '.abh-collection-head,.abh-missing-head{margin:0 0 1.1rem;}';
	$css .= '.abh-collection-head h1,.abh-missing-head h1{margin:0 0 .3rem;font-size:1.35rem;line-height:1.2;color:#2A4657;}';
	$css .= '.abh-collection-head p,.abh-missing-head p{margin:.2rem 0;color:#5c6f7c;font-size:.9rem;line-height:1.45;}';
	$css .= '.abh-collection-shelf{display:flex;flex-direction:column;gap:.85rem;}';
	$css .= '.abh-collection-group{display:grid;grid-template-columns:64px minmax(0,1fr);gap:.85rem 1rem;align-items:start;padding:.9rem;border:1px solid rgba(42,70,87,.14);border-radius:16px;background:rgba(255,255,255,.55);}';
	$css .= '.abh-collection-poster{display:block;width:64px;height:96px;border-radius:8px;overflow:hidden;background:#d7dee3;box-shadow:0 6px 16px rgba(15,28,38,.18);text-decoration:none;}';
	$css .= '.abh-collection-poster img{display:block;width:100%;height:100%;object-fit:cover;}';
	$css .= '.abh-collection-poster--empty{box-shadow:none;background:repeating-linear-gradient(-45deg,rgba(42,70,87,.08),rgba(42,70,87,.08) 6px,transparent 6px,transparent 12px);}';
	$css .= '.abh-collection-body{min-width:0;}';
	$css .= '.abh-collection-group-head{display:flex;align-items:baseline;justify-content:space-between;gap:.75rem;margin:0 0 .55rem;}';
	$css .= '.abh-collection-group-head h2{margin:0;font-size:1.05rem;line-height:1.25;}';
	$css .= '.abh-collection-group-head h2 a{color:#2A4657;text-decoration:none;}';
	$css .= '.abh-collection-group-head h2 a:hover,.abh-collection-group-head h2 a:focus{color:#C98C28;}';
	$css .= '.abh-collection-year{font-size:.8rem;font-weight:600;color:#7a8b95;white-space:nowrap;}';
	$css .= '.abh-collection-rows{display:flex;flex-direction:column;gap:.45rem;}';
	$css .= '.abh-collection-row{display:flex;align-items:flex-start;justify-content:space-between;gap:.75rem;padding:.65rem .75rem;border:1px solid rgba(42,70,87,.1);border-radius:12px;background:#fff;}';
	$css .= '.abh-collection-row-main{min-width:0;}';
	$css .= '.abh-collection-format{display:inline-flex;align-items:center;margin:0 .45rem 0 0;padding:.12rem .45rem;border-radius:999px;background:#eef2f4;font-size:.68rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#2A4657;vertical-align:middle;}';
	$css .= '.abh-collection-meta{margin:0;font-size:.82rem;line-height:1.45;color:#5c6f7c;overflow-wrap:anywhere;}';
	$css .= '.abh-collection-detail{vertical-align:middle;}';
	$css .= '.abh-collection-meta a{color:#C98C28;text-decoration:underline;text-underline-offset:2px;}';
	$css .= '.abh-collection-row .abh-disc-trust{display:flex;flex-wrap:wrap;align-items:baseline;gap:3px 8px;margin:.4rem 0 0!important;font-size:.72rem!important;line-height:1.35;color:#6b7c86!important;}';
	$css .= '.abh-collection-row .abh-disc-status{display:inline-block;padding:1px 6px;border-radius:999px;font-weight:700;letter-spacing:.02em;text-transform:uppercase;font-size:.62rem;}';
	$css .= '.abh-collection-row .abh-disc-status--unverified{background:#f0f0f1;color:#50575e;}';
	$css .= '.abh-collection-row .abh-disc-status--verified{background:#edfaef;color:#1e6b34;}';
	$css .= '.abh-collection-row .abh-disc-status--disputed{background:#fcf0f1;color:#b32d2e;}';
	$css .= '.abh-collection-row .abh-disc-trust-source{color:#2A4657;}';
	$css .= '.abh-collection-row .abh-disc-trust-source--none{color:#8c8f94;}';
	$css .= '.abh-collection-remove{flex:0 0 auto;margin:.05rem 0 0;}';
	$css .= '.abh-collection-remove button{display:inline-flex;align-items:center;margin:0;padding:.32rem .7rem;border:1px solid rgba(42,70,87,.18);border-radius:999px;background:transparent;color:#5c6f7c;font:inherit;font-size:.72rem;font-weight:700;letter-spacing:.02em;cursor:pointer;}';
	$css .= '.abh-collection-remove button:hover,.abh-collection-remove button:focus{border-color:#C98C28;color:#2A4657;outline:none;}';
	$css .= '.abh-collection-empty,.abh-missing-empty{padding:1.15rem 1.2rem;border:1px dashed rgba(42,70,87,.24);border-radius:14px;background:rgba(251,248,241,.7);color:#5c6f7c;}';
	$css .= '.abh-collection-empty a,.abh-missing-empty a{color:#C98C28;font-weight:700;}';
	$css .= '.abh-missing-group{margin:0 0 1.35rem;}';
	$css .= '.abh-missing-group h2{margin:0 0 .2rem;font-size:1rem;line-height:1.3;}';
	$css .= '.abh-missing-group .abh-missing-note{margin:0 0 .55rem;color:#5c6f7c;font-size:.86rem;line-height:1.4;}';
	$css .= '.abh-missing-list{list-style:none;margin:0;padding:0;border:1px solid rgba(42,70,87,.14);border-radius:14px;background:rgba(255,255,255,.55);overflow:hidden;}';
	$css .= '.abh-missing-item{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;column-gap:1rem;padding:.7rem .95rem;border-top:1px solid rgba(42,70,87,.08);}';
	$css .= '.abh-missing-item:first-child{border-top:0;}';
	$css .= '.abh-missing-item .abh-missing-title{min-width:0;color:#2A4657;font-weight:700;text-decoration:none;overflow-wrap:anywhere;}';
	$css .= '.abh-missing-item .abh-missing-title:hover,.abh-missing-item .abh-missing-title:focus{color:#C98C28;}';
	$css .= '.abh-missing-item .abh-missing-add{justify-self:end;font-size:.74rem;font-weight:700;color:#C98C28;text-decoration:underline;text-underline-offset:2px;white-space:nowrap;}';
	$css .= '.abh-missing-pages{margin:1.25rem 0 0;}';
	$css .= '@media (max-width:600px){.abh-collection-group{grid-template-columns:48px minmax(0,1fr);gap:.7rem;padding:.75rem;}.abh-collection-poster{width:48px;height:72px;}.abh-collection-row{flex-direction:column;gap:.45rem;}.abh-collection-remove{align-self:flex-start;}}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection,html[data-abh-theme="dark"] .abh-missing{color:#eef4f8;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-head h1,html[data-abh-theme="dark"] .abh-missing-head h1{color:#eef4f8;}';
	$css .= 'html[data-abh-theme="dark"] .entry-content .abh-collection-group-head h2 a,html[data-abh-theme="dark"] .entry-content .abh-missing-item a.abh-missing-title{color:#eef4f8!important;text-decoration:none;}';
	$css .= 'html[data-abh-theme="dark"] .entry-content .abh-collection-group-head h2 a:hover,html[data-abh-theme="dark"] .entry-content .abh-collection-group-head h2 a:focus,html[data-abh-theme="dark"] .entry-content .abh-missing-item a.abh-missing-title:hover,html[data-abh-theme="dark"] .entry-content .abh-missing-item a.abh-missing-title:focus{color:var(--abh-gold)!important;}';
	$css .= 'html[data-abh-theme="dark"] .entry-content .abh-missing-item a.abh-missing-add{color:var(--abh-gold)!important;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-group,html[data-abh-theme="dark"] .abh-collection-row,html[data-abh-theme="dark"] .abh-missing-list{background:rgba(20,43,56,.72);border-color:rgba(238,244,248,.14);}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-format{background:rgba(255,255,255,.08);color:#eef4f8;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-head p,html[data-abh-theme="dark"] .abh-missing-head p,html[data-abh-theme="dark"] .abh-collection-meta,html[data-abh-theme="dark"] .abh-collection-year,html[data-abh-theme="dark"] .abh-missing-group .abh-missing-note{color:#c3d2dc;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-empty,html[data-abh-theme="dark"] .abh-missing-empty{background:rgba(20,43,56,.55);border-color:rgba(238,244,248,.2);color:#c3d2dc;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-remove button{border-color:rgba(238,244,248,.2);color:#c3d2dc;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-row .abh-disc-trust,html[data-abh-theme="dark"] .abh-collection-row .abh-disc-trust-source--none{color:var(--abh-muted)!important;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-row .abh-disc-trust-source{color:var(--abh-gold);}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-row .abh-disc-status--unverified{background:rgba(255,255,255,.1);color:var(--abh-muted);}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-row .abh-disc-status--verified{background:rgba(46,160,67,.2);color:#9be3a9;}';
	$css .= 'html[data-abh-theme="dark"] .abh-collection-row .abh-disc-status--disputed{background:rgba(214,54,56,.2);color:#ffb3b5;}';
	return '<style id="abh-collection-css">' . $css . '</style>';
}

function abh_library_subnav_html( $current ) {
	$items = array(
		'watchlist' => array( abh_collection_base_url(), 'Watchlist' ),
		'watchlog'  => array( add_query_arg( 'view', 'viewings', abh_collection_base_url() ), 'Watchlog' ),
	);
	if ( abh_collection_enabled() ) {
		$items['collection'] = array( abh_collection_url(), 'My collection' );
		$items['missing']    = array( abh_missing_editions_url(), 'Missing editions' );
	}
	$html = '<nav class="abh-library-subnav" aria-label="Library sections">';
	foreach ( $items as $key => $item ) {
		$is_current = $key === $current;
		$html      .= '<a href="' . esc_url( $item[0] ) . '"' . ( $is_current ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html( $item[1] ) . '</a>';
	}
	return $html . '</nav>';
}


function abh_collection_movie_parts( $movie_id ) {
	$movie_id = (int) $movie_id;
	$title    = '';
	$year     = '';
	if ( function_exists( 'abh_claude_movie_label_parts' ) ) {
		$parts = abh_claude_movie_label_parts( $movie_id );
		$title = isset( $parts['title'] ) ? trim( (string) $parts['title'] ) : '';
		$year  = isset( $parts['year'] ) ? trim( (string) $parts['year'] ) : '';
	}
	if ( $title === '' ) {
		$title = get_the_title( $movie_id );
	}
	if ( $year === '' ) {
		$released = (string) get_post_meta( $movie_id, 'cf_release_date', true );
		if ( preg_match( '/^(\d{4})/', $released, $m ) ) {
			$year = $m[1];
		}
	}
	return array(
		'title' => $title !== '' ? $title : 'Movie #' . $movie_id,
		'year'  => $year,
	);
}

function abh_collection_disc_bits( $disc_id ) {
	$disc_id = (int) $disc_id;
	$bits    = array();
	$format  = function_exists( 'abh_disc_format_label' ) ? abh_disc_format_label( abh_disc_meta( $disc_id, 'abh_disc_format' ) ) : '';
	$label   = function_exists( 'abh_disc_meta' ) ? abh_disc_meta( $disc_id, 'abh_disc_label' ) : '';
	$year    = function_exists( 'abh_disc_meta' ) ? abh_disc_meta( $disc_id, 'abh_disc_year' ) : '';
	$catalog = function_exists( 'abh_disc_catalog_number' ) ? abh_disc_catalog_number( abh_disc_meta( $disc_id, 'abh_disc_catalog_number' ) ) : '';
	$upc     = function_exists( 'abh_disc_meta' ) ? abh_disc_meta( $disc_id, 'abh_disc_upc' ) : '';
	if ( $format !== '' ) {
		$bits[] = '<span class="abh-collection-format">' . esc_html( $format ) . '</span>';
	}
	$meta = array();
	if ( $label !== '' ) {
		$meta[] = $label;
	}
	if ( $year !== '' ) {
		$meta[] = $year;
	}
	if ( $catalog !== '' ) {
		$meta[] = 'Cat. ' . $catalog;
	}
	if ( $upc !== '' ) {
		$meta[] = 'UPC ' . $upc;
	}
	$out = implode( '', $bits );
	if ( $meta ) {
		$out .= '<span class="abh-collection-detail">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
	}
	return $out;
}

function abh_collection_markup( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	$items   = abh_collection_items( $user_id );
	$groups  = array();
	foreach ( $items as $item ) {
		$movie_id = (int) $item['movie_id'];
		if ( ! isset( $groups[ $movie_id ] ) ) {
			$parts                  = abh_collection_movie_parts( $movie_id );
			$groups[ $movie_id ]     = array(
				'title'     => $parts['title'],
				'year'      => $parts['year'],
				'permalink' => get_permalink( $movie_id ),
				'rows'      => array(),
			);
		}
		$groups[ $movie_id ]['rows'][] = (int) $item['disc_id'];
	}
	$films = count( $groups );
	$html  = abh_collection_styles();
	$html .= '<section class="abh-collection" aria-labelledby="abh-collection-title">';
	$html .= function_exists( 'abh_disc_notice_html' ) ? abh_disc_notice_html() : '';
	$html .= '<header class="abh-collection-head"><h1 id="abh-collection-title">My collection</h1>';
	$disc_label = sprintf(
		_n( '%s disc', '%s discs', count( $items ), 'abh' ),
		number_format_i18n( count( $items ) )
	);
	$film_label = sprintf(
		_n( '%s film', '%s films', $films, 'abh' ),
		number_format_i18n( $films )
	);
	$html .= '<p>' . esc_html( $disc_label . ' across ' . $film_label . '.' ) . '</p></header>';
	if ( ! $items ) {
		$html .= '<div class="abh-collection-empty"><p>Nothing on your shelf yet. On any film page, choose <strong>I own this</strong> beside the pressing you have.</p>';
		$html .= '<p><a href="' . esc_url( abh_collection_base_url() ) . '">Back to Watchlist</a> · <a href="' . esc_url( abh_missing_editions_url() ) . '">Help fill missing editions</a></p></div>';
		return $html . '</section>';
	}
	$html .= '<div class="abh-collection-shelf">';
	foreach ( $groups as $movie_id => $group ) {
		$href   = is_string( $group['permalink'] ) && $group['permalink'] !== '' ? $group['permalink'] : home_url( '/' );
		$poster = function_exists( 'abh_movie_poster_source_url' ) ? (string) abh_movie_poster_source_url( (int) $movie_id ) : '';
		$html  .= '<article class="abh-collection-group">';
		$html  .= '<a class="abh-collection-poster' . ( $poster === '' ? ' abh-collection-poster--empty' : '' ) . '" href="' . esc_url( $href ) . '" aria-hidden="true" tabindex="-1">';
		if ( $poster !== '' ) {
			$html .= '<img src="' . esc_url( $poster ) . '" alt="" loading="lazy" />';
		}
		$html .= '</a><div class="abh-collection-body">';
		$html .= '<div class="abh-collection-group-head"><h2><a href="' . esc_url( $href ) . '">' . esc_html( $group['title'] ) . '</a></h2>';
		if ( $group['year'] !== '' ) {
			$html .= '<span class="abh-collection-year">' . esc_html( $group['year'] ) . '</span>';
		}
		$html .= '</div><div class="abh-collection-rows">';
		foreach ( $group['rows'] as $disc_id ) {
			$html .= '<div class="abh-collection-row">';
			$html .= '<div class="abh-collection-row-main"><p class="abh-collection-meta">' . abh_collection_disc_bits( $disc_id ) . '</p>';
			if ( function_exists( 'abh_disc_trust_html' ) ) {
				$html .= abh_disc_trust_html( $disc_id );
			}
			$html .= '</div>';
			$html .= '<form class="abh-collection-remove" method="post" action="' . esc_url( $href ) . '#abh-discs" onsubmit="return window.confirm(\'Remove this edition from your collection?\');">';
			$html .= '<input type="hidden" name="abh_disc_action" value="unown" />';
			$html .= '<input type="hidden" name="abh_disc_movie" value="' . (int) $movie_id . '" />';
			$html .= '<input type="hidden" name="abh_disc_id" value="' . (int) $disc_id . '" />';
			$html .= '<input type="hidden" name="abh_collection_return" value="1" />';
			$html .= wp_nonce_field( 'abh_own_disc_' . $disc_id, 'abh_disc_nonce', true, false );
			$html .= '<button type="submit" aria-label="Remove this edition from your collection">Remove</button></form>';
			$html .= '</div>';
		}
		$html .= '</div></div></article>';
	}
	return $html . '</div></section>';
}


function abh_missing_editions_rev() {
	return (string) get_option( 'abh_missing_editions_rev', '1' );
}

function abh_missing_editions_bust() {
	update_option( 'abh_missing_editions_rev', (string) microtime( true ), false );
}

/**
 * Published films with fewer than two editions on file, zero-edition gaps first.
 *
 * A film that is too new to have a disc is not a gap: the same absence window
 * the admin queue uses keeps a fresh release out of the worklist.
 *
 * @param int $limit 0 for the full list; a positive cap is only for tests.
 * @return array{gaps:array,total:int,no_edition:int,thin:int}
 */
function abh_missing_edition_gaps( $limit = 0 ) {
	$limit = max( 0, (int) $limit );
	$key   = 'abh_missing_gaps_all_' . md5( abh_missing_editions_rev() );
	$cache = get_transient( $key );
	if ( is_array( $cache ) ) {
		if ( $limit > 0 ) {
			$cache['gaps'] = array_slice( $cache['gaps'], 0, $limit );
		}
		return $cache;
	}
	global $wpdb;
	$rows = $wpdb->get_results(
		"SELECT p.ID, COUNT(d.ID) AS editions
			FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->posts} d ON d.post_parent = p.ID AND d.post_type = 'abh_disc' AND d.post_status = 'publish'
			WHERE p.post_type = 'movie' AND p.post_status = 'publish'
			GROUP BY p.ID
			HAVING editions < 2
			ORDER BY editions ASC, p.post_title ASC"
	);
	$all         = array();
	$no_edition  = 0;
	$thin        = 0;
	foreach ( (array) $rows as $row ) {
		$movie_id = (int) $row->ID;
		$count    = (int) $row->editions;
		if ( $movie_id < 1 ) {
			continue;
		}
		if ( $count === 0 && function_exists( 'abh_physical_movie_absence_expected' ) && abh_physical_movie_absence_expected( $movie_id ) ) {
			continue;
		}
		$parts = abh_collection_movie_parts( $movie_id );
		$all[] = array(
			'id'       => $movie_id,
			'title'    => $parts['title'],
			'year'     => $parts['year'],
			'editions' => $count,
			'permalink' => get_permalink( $movie_id ),
		);
		if ( $count === 0 ) {
			$no_edition++;
		} else {
			$thin++;
		}
	}
	$out = array(
		'gaps'       => $all,
		'total'      => count( $all ),
		'no_edition' => $no_edition,
		'thin'       => $thin,
	);
	set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
	if ( $limit > 0 ) {
		$out['gaps'] = array_slice( $out['gaps'], 0, $limit );
	}
	return $out;
}

function abh_missing_editions_per_page() {
	return 80;
}

function abh_missing_editions_markup() {
	$data = abh_missing_edition_gaps();
	$html = abh_collection_styles();
	$html .= '<section class="abh-missing" aria-labelledby="abh-missing-title">';
	$html .= '<header class="abh-missing-head"><h1 id="abh-missing-title">Missing editions</h1>';
	$html .= '<p>Films with no edition on file, or only one pressing. If you own a release we are missing, add it to the film page and it will credit you.</p></header>';
	if ( empty( $data['gaps'] ) ) {
		$html .= '<div class="abh-missing-empty"><p>Every published film has at least two editions on file.</p>';
		$html .= '<p><a href="' . esc_url( abh_collection_url() ) . '">Back to my collection</a></p></div>';
		return $html . '</section>';
	}
	$per   = abh_missing_editions_per_page();
	$total = count( $data['gaps'] );
	$pages = max( 1, (int) ceil( $total / $per ) );
	$page  = isset( $_GET['pg'] ) ? max( 1, (int) wp_unslash( $_GET['pg'] ) ) : 1;
	if ( $page > $pages ) {
		$page = $pages;
	}
	$gaps   = array_slice( $data['gaps'], ( $page - 1 ) * $per, $per );
	$groups = array(
		0 => array(
			'label' => 'No edition yet',
			'note'  => 'Nothing has been filed for these films.',
			'rows'  => array(),
		),
		1 => array(
			'label' => 'Only one edition',
			'note'  => 'A second pressing, reissue, or regional release would make the catalog useful.',
			'rows'  => array(),
		),
	);
	foreach ( $gaps as $gap ) {
		$key = $gap['editions'] < 1 ? 0 : 1;
		$groups[ $key ]['rows'][] = $gap;
	}
	foreach ( $groups as $group ) {
		if ( ! $group['rows'] ) {
			continue;
		}
		$html .= '<div class="abh-missing-group"><h2>' . esc_html( $group['label'] ) . '</h2>';
		$html .= '<p class="abh-missing-note">' . esc_html( $group['note'] ) . '</p><ul class="abh-missing-list">';
		foreach ( $group['rows'] as $gap ) {
			$href  = is_string( $gap['permalink'] ) && $gap['permalink'] !== '' ? $gap['permalink'] : home_url( '/' );
			$label = $gap['title'];
			if ( $gap['year'] !== '' ) {
				$label .= ' (' . $gap['year'] . ')';
			}
			$html .= '<li class="abh-missing-item"><a class="abh-missing-title" href="' . esc_url( $href . '#abh-discs' ) . '">' . esc_html( $label ) . '</a>';
			$html .= '<a class="abh-missing-add" href="' . esc_url( $href . '#abh-discs' ) . '">Add one</a></li>';
		}
		$html .= '</ul></div>';
	}
	if ( $pages > 1 ) {
		$links = paginate_links(
			array(
				'base'      => esc_url_raw( add_query_arg( array( 'view' => 'missing', 'pg' => '%#%' ), abh_collection_base_url() ) ),
				'format'    => '',
				'current'   => $page,
				'total'     => $pages,
				'type'      => 'list',
				'prev_text' => 'Previous',
				'next_text' => 'Next',
			)
		);
		if ( $links ) {
			$html .= '<nav class="abh-library-pages abh-missing-pages" aria-label="Missing editions pages">' . $links . '</nav>';
		}
	}
	return $html . '</section>';
}

add_action( 'save_post_abh_disc', 'abh_missing_editions_bust' );
add_action(
	'trashed_post',
	function ( $post_id ) {
		if ( get_post_type( $post_id ) === 'abh_disc' ) {
			abh_missing_editions_bust();
		}
	}
);
add_action(
	'untrashed_post',
	function ( $post_id ) {
		if ( get_post_type( $post_id ) === 'abh_disc' ) {
			abh_missing_editions_bust();
		}
	}
);
add_action(
	'deleted_post',
	function ( $post_id ) {
		if ( get_post_type( $post_id ) !== 'abh_disc' ) {
			return;
		}
		abh_missing_editions_bust();
		if ( abh_collection_table_ready() ) {
			global $wpdb;
			$wpdb->delete( abh_collection_table(), array( 'disc_id' => (int) $post_id ), array( '%d' ) );
		}
	}
);

add_action(
	'deleted_user',
	function ( $user_id ) {
		if ( abh_collection_table_ready() ) {
			global $wpdb;
			$wpdb->delete( abh_collection_table(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
		}
	}
);

add_action(
	'template_redirect',
	function () {
		if ( abh_collection_enabled() ) {
			return;
		}
		if ( ! function_exists( 'abh_library_pages' ) || ! is_page( abh_library_pages() ) ) {
			return;
		}
		$view = isset( $_GET['view'] ) ? sanitize_title( wp_unslash( $_GET['view'] ) ) : '';
		if ( $view !== 'collection' && $view !== 'missing' ) {
			return;
		}
		$home = function_exists( 'abh_library_listing_url' ) ? abh_library_listing_url( 'shelf' ) : abh_collection_base_url();
		wp_safe_redirect( $home );
		exit;
	},
	4
);

add_action(
	'admin_menu',
	function () {
		add_options_page(
			'ABH Collection',
			'ABH Collection',
			'manage_options',
			'abh-collection',
			'abh_collection_settings_page'
		);
	}
);

add_action(
	'admin_init',
	function () {
		if ( empty( $_POST['abh_collection_save'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'abh_collection_settings' );
		abh_collection_set_enabled( ! empty( $_POST['abh_collection_enabled'] ) );
		if ( function_exists( 'abh_settings_url' ) ) {
			wp_safe_redirect( add_query_arg( 'updated', 'true', abh_settings_url( 'collection' ) ) );
			exit;
		}
	}
);

function abh_collection_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$on = abh_collection_enabled();
	echo '<div class="wrap">';
	echo '<h1>ABH Collection</h1>';
	if ( isset( $_GET['updated'] ) ) {
		echo '<div class="updated"><p>Saved.</p></div>';
	}
	$action = function_exists( 'abh_settings_url' ) ? abh_settings_url( 'collection' ) : admin_url( 'options-general.php?page=abh-collection' );
	echo '<form method="post" action="' . esc_url( $action ) . '">';
	wp_nonce_field( 'abh_collection_settings' );
	echo '<input type="hidden" name="abh_collection_save" value="1" />';
	echo '<table class="form-table" role="presentation"><tr>';
	echo '<th scope="row">Physical collection</th><td>';
	echo '<label for="abh_collection_enabled"><input type="checkbox" id="abh_collection_enabled" name="abh_collection_enabled" value="1"' . checked( $on, true, false ) . ' /> Enable member collections</label>';
	echo '<p class="description">When off, Collection and Missing editions leave the account menu and library strip, I own this is hidden on film pages, collection URLs send members to the Watchlist, and the collection search API is closed. Existing ownership rows are kept.</p>';
	echo '</td></tr></table>';
	submit_button( 'Save changes', 'primary', 'submit' );
	echo '</form></div>';
}

