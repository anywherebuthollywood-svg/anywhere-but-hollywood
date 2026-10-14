<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cached Facebook post metrics for the Movies admin.
 * Engagement (likes / comments / shares) uses the post object.
 * Views, viewers, and link clicks use Insights when the Page token includes
 * read_insights. The site link rides in the Page's first comment, never in the
 * caption, so taps on it arrive in the post's link clicks.
 */

function abh_fb_insights_empty() {
	return array(
		'views'        => null,
		'viewers'      => null,
		'likes'        => 0,
		'comments'     => 0,
		'shares'       => 0,
		'reactions'    => 0,
		'interactions' => 0,
		'clicks'       => null,
		'error'        => '',
	);
}

function abh_fb_insights_get( $movie_id ) {
	$raw = get_post_meta( (int) $movie_id, 'abh_fb_insights', true );
	if ( ! is_array( $raw ) ) {
		return abh_fb_insights_empty();
	}
	return array_merge( abh_fb_insights_empty(), $raw );
}

function abh_fb_insights_at( $movie_id ) {
	return (int) get_post_meta( (int) $movie_id, 'abh_fb_insights_at', true );
}

function abh_fb_insights_has_read_scope() {
	if ( ! function_exists( 'abh_fb_token_scopes' ) ) {
		return false;
	}
	return in_array( 'read_insights', abh_fb_token_scopes(), true );
}

function abh_fb_insights_int( $value ) {
	if ( is_array( $value ) ) {
		$total = 0;
		foreach ( $value as $part ) {
			$total += abh_fb_insights_int( $part );
		}
		return $total;
	}
	if ( is_numeric( $value ) ) {
		return (int) $value;
	}
	return 0;
}

function abh_fb_insights_value( $row ) {
	if ( ! is_array( $row ) || empty( $row['values'] ) || ! is_array( $row['values'] ) ) {
		return null;
	}
	$last = end( $row['values'] );
	if ( ! is_array( $last ) || ! array_key_exists( 'value', $last ) ) {
		return null;
	}
	return $last['value'];
}

/**
 * Link clicks from the post's click breakdown.
 *
 * Facebook returns post_clicks_by_type as something like
 * {"link clicks":210,"other clicks":645,"photo view":413}. The post's footer
 * points at the first comment ("— first comment."), where the plugin posts the
 * movie writeup link, so Facebook counts taps on that comment's link in the
 * post's link clicks. That makes this the closest figure Facebook gives us for
 * people who left for the movie page. Any other link in the same comment (a
 * JustWatch or retailer listing) counts in the same bucket, and the other types
 * are taps inside the post.
 *
 * @param mixed $value Breakdown value from the insights edge.
 * @return int
 */
function abh_fb_insights_link_clicks( $value ) {
	if ( ! is_array( $value ) ) {
		return 0;
	}
	foreach ( $value as $type => $count ) {
		if ( is_string( $type ) && strtolower( trim( $type ) ) === 'link clicks' ) {
			return (int) $count;
		}
	}
	return 0;
}

function abh_fb_fetch_post_engagement( $fb_post_id ) {
	if ( ! function_exists( 'abh_fb_graph_get' ) || ! function_exists( 'abh_fb_page_token' ) ) {
		return new WP_Error( 'abh_fb_insights', 'Facebook is not configured.' );
	}
	$token = abh_fb_page_token();
	if ( $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token is not set.' );
	}
	$url = add_query_arg(
		array(
			'fields'       => 'id,likes.limit(0).summary(true),comments.limit(0).summary(true),shares,reactions.limit(0).summary(true)',
			'access_token' => $token,
		),
		'https://graph.facebook.com/v19.0/' . rawurlencode( (string) $fb_post_id )
	);
	return abh_fb_graph_get( $url );
}

function abh_fb_fetch_post_view_insights( $fb_post_id ) {
	if ( ! function_exists( 'abh_fb_graph_get' ) || ! function_exists( 'abh_fb_page_token' ) ) {
		return new WP_Error( 'abh_fb_insights', 'Facebook is not configured.' );
	}
	$token = abh_fb_page_token();
	if ( $token === '' ) {
		return new WP_Error( 'abh_fb_missing', 'Facebook Page access token is not set.' );
	}
	$url = add_query_arg(
		array(
			'metric'       => 'post_media_view,post_total_media_view_unique,post_clicks_by_type',
			'period'       => 'lifetime',
			'access_token' => $token,
		),
		'https://graph.facebook.com/v19.0/' . rawurlencode( (string) $fb_post_id ) . '/insights'
	);
	return abh_fb_graph_get( $url );
}

function abh_fb_writeup_needle( $movie_id ) {
	$text = '';
	if ( function_exists( 'abh_fb_format_outbound_message' ) ) {
		$text = abh_fb_format_outbound_message( $movie_id );
	}
	if ( $text === '' ) {
		$text = (string) get_post_meta( $movie_id, 'abh_editorial', true );
	}
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	return $text === '' ? '' : substr( $text, 0, 80 );
}

function abh_fb_relink_movie_post( $movie_id ) {
	$movie_id = (int) $movie_id;
	if ( ! function_exists( 'abh_fb_fetch_page_posts' ) ) {
		return '';
	}
	$posts = abh_fb_fetch_page_posts( 25 );
	if ( is_wp_error( $posts ) || ! is_array( $posts ) ) {
		return '';
	}
	$needle = abh_fb_writeup_needle( $movie_id );
	$when   = (string) get_post_meta( $movie_id, 'abh_fb_post_time', true );
	$ts     = $when !== '' ? strtotime( $when ) : 0;
	foreach ( $posts as $post ) {
		if ( empty( $post['id'] ) ) {
			continue;
		}
		$msg = isset( $post['message'] ) ? trim( preg_replace( '/\s+/', ' ', (string) $post['message'] ) ) : '';
		$created = isset( $post['created_time'] ) ? strtotime( (string) $post['created_time'] ) : 0;
		$same_text = ( $needle !== '' && $msg !== '' && ( strpos( $msg, $needle ) === 0 || strpos( $needle, substr( $msg, 0, 80 ) ) === 0 ) );
		$same_time = ( $ts > 0 && $created > 0 && abs( $created - $ts ) <= 7200 );
		if ( ! $same_text && ! ( $same_time && $needle !== '' && $msg !== '' && stripos( $msg, substr( $needle, 0, 24 ) ) !== false ) ) {
			continue;
		}
		$fb_id = (string) $post['id'];
		update_post_meta( $movie_id, 'abh_fb_post_id', $fb_id );
		if ( ! empty( $post['permalink_url'] ) ) {
			update_post_meta( $movie_id, 'abh_fb_post_url', esc_url_raw( (string) $post['permalink_url'] ) );
		}
		return $fb_id;
	}
	return '';
}

function abh_fb_refresh_movie_insights( $movie_id ) {
	$movie_id = (int) $movie_id;
	$fb_id    = (string) get_post_meta( $movie_id, 'abh_fb_post_id', true );
	if ( $movie_id < 1 || $fb_id === '' ) {
		return new WP_Error( 'abh_fb_insights', 'No Facebook post linked to this movie.' );
	}

	$data = abh_fb_insights_get( $movie_id );
	$eng  = abh_fb_fetch_post_engagement( $fb_id );
	if ( is_wp_error( $eng ) ) {
		$relinked = abh_fb_relink_movie_post( $movie_id );
		if ( $relinked !== '' ) {
			$fb_id = $relinked;
			$eng   = abh_fb_fetch_post_engagement( $fb_id );
		}
	}
	if ( is_wp_error( $eng ) ) {
		$data['error'] = 'Facebook post is missing or not readable. It may be a deleted test post.';
		update_post_meta( $movie_id, 'abh_fb_insights', $data );
		update_post_meta( $movie_id, 'abh_fb_insights_at', time() );
		return $eng;
	}

	$data['likes']     = isset( $eng['likes']['summary']['total_count'] ) ? (int) $eng['likes']['summary']['total_count'] : 0;
	$data['comments']  = isset( $eng['comments']['summary']['total_count'] ) ? (int) $eng['comments']['summary']['total_count'] : 0;
	$data['shares']    = isset( $eng['shares']['count'] ) ? (int) $eng['shares']['count'] : 0;
	$data['reactions'] = isset( $eng['reactions']['summary']['total_count'] ) ? (int) $eng['reactions']['summary']['total_count'] : $data['likes'];
	$data['error']     = '';

	$views = abh_fb_fetch_post_view_insights( $fb_id );
	if ( ! is_wp_error( $views ) && ! empty( $views['data'] ) && is_array( $views['data'] ) ) {
		foreach ( $views['data'] as $row ) {
			$name = isset( $row['name'] ) ? (string) $row['name'] : '';
			$val  = abh_fb_insights_value( $row );
			if ( $name === 'post_media_view' ) {
				$data['views'] = abh_fb_insights_int( $val );
			} elseif ( $name === 'post_total_media_view_unique' ) {
				$data['viewers'] = abh_fb_insights_int( $val );
			} elseif ( $name === 'post_clicks_by_type' ) {
				$data['clicks'] = abh_fb_insights_link_clicks( $val );
			}
		}
	}

	$data['interactions'] = (int) $data['reactions'] + (int) $data['comments'] + (int) $data['shares'];
	update_post_meta( $movie_id, 'abh_fb_insights', $data );
	update_post_meta( $movie_id, 'abh_fb_insights_at', time() );
	return $data;
}

function abh_fb_linked_movie_ids( $since = 0 ) {
	global $wpdb;
	$sql = "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'abh_fb_post_id' AND meta_value <> ''";
	$ids = array_map( 'intval', (array) $wpdb->get_col( $sql ) );
	$ids = array_values( array_filter( $ids ) );
	$dated = array();
	foreach ( $ids as $id ) {
		$when = (string) get_post_meta( $id, 'abh_fb_post_time', true );
		$ts   = $when !== '' ? strtotime( $when ) : 0;
		if ( $since > 0 && $ts < $since ) {
			continue;
		}
		$dated[ $id ] = $ts;
	}
	arsort( $dated, SORT_NUMERIC );
	return array_map( 'intval', array_keys( $dated ) );
}

function abh_fb_refresh_recent_insights( $force = false, $since = 0 ) {
	if ( $since < 1 ) {
		$since = time() - ( 90 * DAY_IN_SECONDS );
	}
	$ids   = abh_fb_linked_movie_ids( $since );
	$ok    = 0;
	$skip  = 0;
	$err   = 0;
	$fresh = $force ? 0 : ( 50 * MINUTE_IN_SECONDS );
	foreach ( $ids as $id ) {
		if ( $fresh && ( time() - abh_fb_insights_at( $id ) ) < $fresh ) {
			$skip++;
			continue;
		}
		$result = abh_fb_refresh_movie_insights( $id );
		if ( is_wp_error( $result ) ) {
			$err++;
		} else {
			$ok++;
		}
	}
	update_option( 'abh_fb_insights_last', time(), false );
	return array(
		'ok'   => $ok,
		'skip' => $skip,
		'err'  => $err,
		'total'=> count( $ids ),
	);
}

add_action( 'abh_fb_comments_cron', 'abh_fb_refresh_recent_insights', 30 );

add_action(
	'admin_menu',
	function () {
		if ( ! post_type_exists( 'movie' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=movie',
			'Facebook Performance',
			'Facebook',
			'edit_posts',
			'abh-facebook-performance',
			'abh_fb_performance_page'
		);
	}
);

function abh_fb_performance_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$notice = '';
	if ( isset( $_POST['abh_fb_insights_refresh'] ) && check_admin_referer( 'abh_fb_insights_refresh' ) ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 180 );
		}
		if ( ! function_exists( 'abh_fb_page_token' ) || abh_fb_page_token() === '' ) {
			$notice = '<div class="notice notice-error"><p>Set the Page token under Settings → Facebook writeups first.</p></div>';
		} else {
			$out    = abh_fb_refresh_recent_insights( true );
			$notice = '<div class="notice notice-success"><p>Updated ' . esc_html( (string) $out['ok'] ) . ' of ' . esc_html( (string) $out['total'] ) . ' Facebook posts from the last 90 days.';
			if ( $out['err'] ) {
				$notice .= ' ' . esc_html( (string) $out['err'] ) . ' failed.';
			}
			$notice .= '</p></div>';
		}
	}

	$range = isset( $_GET['abh_fb_range'] ) ? sanitize_key( wp_unslash( $_GET['abh_fb_range'] ) ) : '90';
	if ( $range !== 'all' ) {
		$range = '90';
	}
	if ( function_exists( 'abh_fb_page_token' ) && abh_fb_page_token() !== '' && (int) get_option( 'abh_fb_insights_last', 0 ) < 1 ) {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 60 );
		}
		$seed = array_slice( abh_fb_linked_movie_ids( time() - ( 90 * DAY_IN_SECONDS ) ), 0, 12 );
		foreach ( $seed as $seed_id ) {
			abh_fb_refresh_movie_insights( $seed_id );
		}
		if ( $seed ) {
			update_option( 'abh_fb_insights_last', time(), false );
		}
	}

	echo '<div class="wrap"><h1>Facebook Performance</h1>';
	echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '<p>Writeups posted to the Facebook Page. Likes, comments, and shares come from the post. Views and viewers need a Page token with <code>read_insights</code>.</p>';
	echo '<p><strong>Landings</strong> is counted by the site itself: a reader\'s browser reports that the movie page opened, and the source is read from the link\'s <code>utm_source</code>, so it works the same for any outlet, not only Facebook. The split shows underneath when more than one outlet delivered readers. Sign-in as staff, bots, and addresses listed under Settings → Analytics are excluded; signed-in library members count.</p>';
	if ( function_exists( 'abh_fb_page_token' ) && abh_fb_page_token() !== '' && ! abh_fb_insights_has_read_scope() ) {
		echo '<div class="notice notice-warning"><p>This token cannot read Views / Viewers yet. In Graph API Explorer, add <code>read_insights</code>, generate a Page token, and paste it under Settings → Facebook writeups.</p></div>';
	}
	$last = (int) get_option( 'abh_fb_insights_last', 0 );
	echo '<form method="post" style="margin:1rem 0">';
	wp_nonce_field( 'abh_fb_insights_refresh' );
	submit_button( 'Refresh from Facebook', 'secondary', 'abh_fb_insights_refresh', false );
	if ( $last ) {
		echo ' <span class="description">Last refresh: ' . esc_html( wp_date( 'Y-m-d H:i', $last ) ) . '</span>';
	}
	echo '</form>';

	$table = new ABH_FB_Performance_Table();
	$table->range = $range;
	$table->prepare_items();
	echo '<form method="get">';
	echo '<input type="hidden" name="post_type" value="movie" />';
	echo '<input type="hidden" name="page" value="abh-facebook-performance" />';
	$table->display();
	echo '</form></div>';
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class ABH_FB_Performance_Table extends WP_List_Table {
	public $range = '90';

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'facebook_post',
				'plural'   => 'facebook_posts',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		return array(
			'title'        => 'Title',
			'posted'       => 'Posted',
			'landings'     => 'Landings',
			'views'        => 'Views',
			'viewers'      => 'Viewers',
			'clicks'       => 'Clicks to Site',
			'interactions' => 'Interactions',
			'likes'        => 'Likes',
			'comments'     => 'Comments',
			'shares'       => 'Shares',
		);
	}

	protected function get_sortable_columns() {
		return array(
			'posted'       => array( 'posted', true ),
			'landings'     => array( 'landings', false ),
			'views'        => array( 'views', false ),
			'viewers'      => array( 'viewers', false ),
			'clicks'       => array( 'clicks', false ),
			'interactions' => array( 'interactions', false ),
			'likes'        => array( 'likes', false ),
		);
	}

	protected function extra_tablenav( $which ) {
		if ( $which !== 'top' ) {
			return;
		}
		$range = $this->range === 'all' ? 'all' : '90';
		echo '<div class="alignleft actions">';
		echo '<label class="screen-reader-text" for="abh_fb_range">Range</label>';
		echo '<select name="abh_fb_range" id="abh_fb_range">';
		echo '<option value="90"' . selected( $range, '90', false ) . '>Last 90 Days</option>';
		echo '<option value="all"' . selected( $range, 'all', false ) . '>All Posted Writeups</option>';
		echo '</select>';
		submit_button( 'Filter', '', '', false, array( 'id' => 'post-query-submit' ) );
		echo '</div>';
	}

	public function prepare_items() {
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
		$since                 = $this->range === 'all' ? 0 : ( time() - ( 90 * DAY_IN_SECONDS ) );
		$ids                   = abh_fb_linked_movie_ids( $since );
		$rows                  = array();
		// The window the Landings column reads. "All posted writeups" has no
		// natural end, so the column borrows an effectively unbounded window.
		$land_days             = $this->range === 'all' ? 3650 : 90;
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || $post->post_type !== 'movie' ) {
				continue;
			}
			$when = (string) get_post_meta( $id, 'abh_fb_post_time', true );
			$ts   = $when !== '' ? strtotime( $when ) : 0;
			$ins  = abh_fb_insights_get( $id );
			$land = function_exists( 'abh_landings_get' ) ? abh_landings_get( $id, $land_days ) : array( 'total' => 0, 'channels' => array() );
			$rows[] = array(
				'id'           => $id,
				'title'        => get_the_title( $id ),
				'posted'       => $ts,
				'landings'     => (int) $land['total'],
				'landing_days' => $land_days,
				'landing_by'   => (array) $land['channels'],
				'views'        => $ins['views'],
				'viewers'      => $ins['viewers'],
				'clicks'       => $ins['clicks'] === null ? null : (int) $ins['clicks'],
				'interactions' => (int) $ins['interactions'],
				'likes'        => (int) $ins['reactions'] ? (int) $ins['reactions'] : (int) $ins['likes'],
				'comments'     => (int) $ins['comments'],
				'shares'       => (int) $ins['shares'],
				'fb_url'       => (string) get_post_meta( $id, 'abh_fb_post_url', true ),
				'error'        => (string) $ins['error'],
				'at'           => abh_fb_insights_at( $id ),
			);
		}

		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'posted';
		$order   = isset( $_GET['order'] ) && strtolower( (string) wp_unslash( $_GET['order'] ) ) === 'asc' ? 'asc' : 'desc';
		$allowed = array( 'posted', 'landings', 'views', 'viewers', 'clicks', 'interactions', 'likes', 'comments', 'shares', 'title' );
		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = 'posted';
		}
		usort(
			$rows,
			function ( $a, $b ) use ( $orderby, $order ) {
				$av = $a[ $orderby ];
				$bv = $b[ $orderby ];
				if ( $av === $bv ) {
					return 0;
				}
				if ( $av === null ) {
					return 1;
				}
				if ( $bv === null ) {
					return -1;
				}
				$cmp = ( $av < $bv ) ? -1 : 1;
				return $order === 'asc' ? $cmp : -$cmp;
			}
		);

		$per_page = 40;
		$total    = count( $rows );
		$paged    = $this->get_pagenum();
		$this->items = array_slice( $rows, ( $paged - 1 ) * $per_page, $per_page );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	public function column_title( $item ) {
		$edit = get_edit_post_link( $item['id'], 'raw' );
		$name = $item['title'] !== '' ? $item['title'] : '(no title)';
		$html = '<strong>';
		if ( is_string( $edit ) && $edit !== '' ) {
			$html .= '<a href="' . esc_url( $edit ) . '">' . esc_html( $name ) . '</a>';
		} else {
			$html .= esc_html( $name );
		}
		$html .= '</strong>';
		$links = array();
		$view  = get_permalink( $item['id'] );
		if ( is_string( $view ) && $view !== '' ) {
			$links[] = '<a href="' . esc_url( $view ) . '" target="_blank" rel="noopener">View</a>';
		}
		if ( $item['fb_url'] !== '' ) {
			$links[] = '<a href="' . esc_url( $item['fb_url'] ) . '" target="_blank" rel="noopener">Facebook</a>';
		}
		if ( function_exists( 'abh_fb_repair_first_comment_link' ) ) {
			$repair  = wp_nonce_url(
				admin_url( 'admin-post.php?action=abh_fb_repair_link&movie_id=' . (int) $item['id'] ),
				'abh_fb_repair_link_' . (int) $item['id']
			);
			$links[] = '<a href="' . esc_url( $repair ) . '">Repair link</a>';
		}
		if ( $links ) {
			$html .= '<div class="row-actions">' . implode( ' | ', $links ) . '</div>';
		}
		if ( $item['error'] !== '' ) {
			$html .= '<div class="description" style="color:#b32d2e">' . esc_html( $item['error'] ) . '</div>';
		}
		return $html;
	}

	public function column_posted( $item ) {
		if ( $item['posted'] < 1 ) {
			return '—';
		}
		return esc_html( wp_date( 'M j, Y g:i a', $item['posted'] ) );
	}

	/**
	 * Counted page views of the movie page itself.
	 *
	 * This is the first-party figure: the reader's own browser reports that the
	 * page opened, whoever sent them. "Clicks to Site" beside it is Facebook's
	 * own tally, which can only see Facebook. When more than one outlet
	 * delivered readers, the split is shown underneath.
	 */
	public function column_landings( $item ) {
		$total = (int) $item['landings'];
		if ( $total < 1 ) {
			return '<span style="color:#646970">—</span>';
		}
		$days = isset( $item['landing_days'] ) ? (int) $item['landing_days'] : 90;
		$html = '<strong title="' . esc_attr( $days . ' days' ) . '">' . esc_html( number_format_i18n( $total ) ) . '</strong>';
		$by   = isset( $item['landing_by'] ) ? (array) $item['landing_by'] : array();
		if ( count( $by ) > 1 ) {
			$parts = array();
			foreach ( $by as $channel => $hits ) {
				$parts[] = ( (string) $channel === '' ? 'unknown' : (string) $channel ) . ' ' . number_format_i18n( (int) $hits );
			}
			$html .= '<div class="description">' . esc_html( implode( ' · ', $parts ) ) . '</div>';
		}
		return $html;
	}

	public function column_default( $item, $column_name ) {
		if ( ! isset( $item[ $column_name ] ) ) {
			return '—';
		}
		$val = $item[ $column_name ];
		if ( $val === null || $val === '' ) {
			return '<span style="color:#646970">—</span>';
		}
		if ( is_numeric( $val ) ) {
			return esc_html( number_format_i18n( (int) $val ) );
		}
		return esc_html( (string) $val );
	}

	public function no_items() {
		echo 'No Facebook-posted writeups in this range.';
	}
}
