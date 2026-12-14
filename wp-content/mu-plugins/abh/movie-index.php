<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function abh_movie_index_language_label( $code ) {
	$code = strtolower( trim( (string) $code ) );
	if ( $code === '' ) {
		return '';
	}
	$names = array(
		'en' => 'English',
		'fr' => 'French',
		'es' => 'Spanish',
		'de' => 'German',
		'it' => 'Italian',
		'ja' => 'Japanese',
		'ko' => 'Korean',
		'zh' => 'Chinese',
		'ru' => 'Russian',
		'pt' => 'Portuguese',
		'sv' => 'Swedish',
		'da' => 'Danish',
		'no' => 'Norwegian',
		'nl' => 'Dutch',
		'pl' => 'Polish',
		'hi' => 'Hindi',
		'ar' => 'Arabic',
		'th' => 'Thai',
		'tr' => 'Turkish',
		'cs' => 'Czech',
		'hu' => 'Hungarian',
		'fi' => 'Finnish',
		'el' => 'Greek',
		'he' => 'Hebrew',
		'id' => 'Indonesian',
		'ro' => 'Romanian',
		'uk' => 'Ukrainian',
		'vi' => 'Vietnamese',
		'cn' => 'Chinese',
		'xx' => '',
	);
	return isset( $names[ $code ] ) && $names[ $code ] !== '' ? $names[ $code ] : $code;
}

function abh_movie_index_per_page() {
	return 50;
}

function abh_movie_index_sort_key() {
	$sort = isset( $_GET['mi_sort'] ) ? sanitize_key( wp_unslash( $_GET['mi_sort'] ) ) : 'title';
	$allowed = array( 'title', 'year', 'runtime', 'language' );
	return in_array( $sort, $allowed, true ) ? $sort : 'title';
}

function abh_movie_index_sort_dir() {
	$dir = isset( $_GET['mi_dir'] ) ? strtolower( (string) wp_unslash( $_GET['mi_dir'] ) ) : 'asc';
	return $dir === 'desc' ? 'desc' : 'asc';
}

function abh_movie_index_page() {
	$page = isset( $_GET['mi_page'] ) ? (int) $_GET['mi_page'] : 1;
	return max( 1, $page );
}

function abh_movie_index_url( $args = array() ) {
	$base = array(
		'mi_sort' => abh_movie_index_sort_key(),
		'mi_dir'  => abh_movie_index_sort_dir(),
		'mi_page' => abh_movie_index_page(),
	);
	$merged = array_merge( $base, $args );
	if ( isset( $merged['mi_page'] ) && is_numeric( $merged['mi_page'] ) && (int) $merged['mi_page'] < 2 ) {
		unset( $merged['mi_page'] );
	}
	if ( isset( $merged['mi_sort'], $merged['mi_dir'] ) && $merged['mi_sort'] === 'title' && $merged['mi_dir'] === 'asc' ) {
		unset( $merged['mi_sort'], $merged['mi_dir'] );
	}
	$url = get_permalink();
	return $merged ? add_query_arg( $merged, $url ) : remove_query_arg( array( 'mi_sort', 'mi_dir', 'mi_page' ), $url );
}

function abh_movie_index_query() {
	$sort     = abh_movie_index_sort_key();
	$dir      = strtoupper( abh_movie_index_sort_dir() );
	$page     = abh_movie_index_page();
	$per_page = abh_movie_index_per_page();
	$args     = array(
		'post_type'              => 'movie',
		'post_status'            => 'publish',
		'posts_per_page'         => $per_page,
		'paged'                  => $page,
		'fields'                 => 'ids',
		'no_found_rows'          => false,
		'suppress_filters'       => true,
		'update_post_meta_cache' => true,
		'update_post_term_cache' => false,
	);
	if ( $sort === 'year' ) {
		$args['meta_key'] = 'cf_release_year';
		$args['orderby']  = 'meta_value';
		$args['order']    = $dir;
	} elseif ( $sort === 'runtime' ) {
		$args['meta_key'] = 'cf_runtime';
		$args['orderby']  = 'meta_value_num';
		$args['order']    = $dir;
	} elseif ( $sort === 'language' ) {
		$args['meta_key'] = 'cf_original_language';
		$args['orderby']  = 'meta_value';
		$args['order']    = $dir;
	} else {
		$args['meta_key']         = 'cf_movie_name';
		$args['orderby']          = 'meta_value';
		$args['order']            = $dir;
		$args['suppress_filters'] = false;
		$args['abh_title_sort']   = true;
	}
	$q = new WP_Query( $args );
	return array(
		'ids'       => array_map( 'intval', (array) $q->posts ),
		'total'     => (int) $q->found_posts,
		'pages'     => max( 1, (int) $q->max_num_pages ),
		'page'      => $page,
		'per_page'  => $per_page,
		'sort'      => abh_movie_index_sort_key(),
		'dir'       => abh_movie_index_sort_dir(),
	);
}

function abh_movie_index_row( $id ) {
	$id   = (int) $id;
	$name = get_post_meta( $id, 'cf_movie_name', true );
	if ( ! is_string( $name ) || $name === '' ) {
		$name = get_the_title( $id );
	}
	$year = (string) get_post_meta( $id, 'cf_release_year', true );
	if ( $year === '' ) {
		$date = (string) get_post_meta( $id, 'cf_release_date', true );
		if ( preg_match( '/^(\d{4})/', $date, $m ) ) {
			$year = $m[1];
		}
	}
	$runtime = (string) get_post_meta( $id, 'cf_runtime', true );
	$lang    = abh_movie_index_language_label( get_post_meta( $id, 'cf_original_language', true ) );
	$poster = function_exists( 'abh_movie_catalog_poster_url' ) ? abh_movie_catalog_poster_url( $id ) : '';
	if ( $poster === '' ) {
		$poster = (string) get_post_meta( $id, 'cf_poster_url', true );
	}
	return array(
		'id'      => $id,
		'url'     => get_permalink( $id ),
		'name'    => $name,
		'year'    => $year,
		'runtime' => $runtime,
		'lang'    => $lang,
		'poster'  => $poster,
	);
}

function abh_movie_index_sort_header( $key, $label, $current_sort, $current_dir ) {
	$is_current = ( $current_sort === $key );
	$next_dir   = ( $is_current && $current_dir === 'asc' ) ? 'desc' : 'asc';
	$class      = 'abh-movie-index-sort';
	if ( $is_current ) {
		$class .= $current_dir === 'desc' ? ' is-desc' : ' is-asc';
	}
	$url = abh_movie_index_url(
		array(
			'mi_sort' => $key,
			'mi_dir'  => $next_dir,
			'mi_page' => 1,
		)
	);
	return '<th scope="col" class="' . esc_attr( $class ) . '"><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></th>';
}

function abh_movie_index_shortcode() {
	$data  = abh_movie_index_query();
	$sort  = $data['sort'];
	$dir   = $data['dir'];
	$total = $data['total'];
	$page  = $data['page'];
	$pages = $data['pages'];
	$from  = $total ? ( ( $page - 1 ) * $data['per_page'] ) + 1 : 0;
	$to    = min( $total, $page * $data['per_page'] );
	ob_start();
	?>
<div class="abh-movie-index">
  <p class="abh-movie-index-count"><?php
	if ( $total < 1 ) {
		echo 'No movies yet.';
	} else {
		echo esc_html( sprintf( 'Showing %1$s–%2$s of %3$s', number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $total ) ) );
	}
  ?></p>
  <table class="abh-movie-index-table">
    <caption class="abh-movie-index-hint">Click column headers to sort</caption>
    <thead>
      <tr>
        <th scope="col">Poster</th>
        <?php
		echo abh_movie_index_sort_header( 'title', 'Title', $sort, $dir );
		echo abh_movie_index_sort_header( 'year', 'Year', $sort, $dir );
		echo abh_movie_index_sort_header( 'runtime', 'Runtime', $sort, $dir );
		echo abh_movie_index_sort_header( 'language', 'Language', $sort, $dir );
		?>
      </tr>
    </thead>
    <tbody>
<?php foreach ( $data['ids'] as $id ) :
	$row = abh_movie_index_row( $id );
	?>
      <tr>
        <td class="abh-movie-index-poster">
<?php if ( $row['poster'] !== '' ) : ?>
          <a href="<?php echo esc_url( $row['url'] ); ?>"><img src="<?php echo esc_url( $row['poster'] ); ?>" alt="<?php echo esc_attr( $row['name'] ); ?>" width="50" /></a>
<?php endif; ?>
        </td>
        <td class="abh-movie-index-title">
          <a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
        </td>
        <td><?php echo esc_html( $row['year'] ); ?></td>
        <td><?php echo esc_html( $row['runtime'] ); ?></td>
        <td><?php echo esc_html( $row['lang'] ); ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
<?php if ( $pages > 1 ) :
	$links = paginate_links(
		array(
			'base'      => esc_url_raw( abh_movie_index_url( array( 'mi_page' => '%#%' ) ) ),
			'format'    => '',
			'current'   => $page,
			'total'     => $pages,
			'type'      => 'list',
			'prev_text' => 'Previous',
			'next_text' => 'Next',
		)
	);
	if ( $links ) :
		?>
  <nav class="abh-movie-index-pages" aria-label="Movie index pages"><?php echo $links; ?></nav>
<?php
	endif;
endif; ?>
</div>
<style>
.abh-movie-index-count{margin:0 0 .75rem;opacity:.8}
.abh-movie-index-sort a{color:inherit;text-decoration:none}
.abh-movie-index-sort.is-asc a::after{content:" \25B2";font-size:.65em}
.abh-movie-index-sort.is-desc a::after{content:" \25BC";font-size:.65em}
.abh-movie-index-pages{margin:1.25rem 0 0}
.abh-movie-index-pages .page-numbers{display:inline-flex;gap:.35rem;list-style:none;margin:0;padding:0;flex-wrap:wrap}
.abh-movie-index-pages .page-numbers li{margin:0}
.abh-movie-index-pages a,
.abh-movie-index-pages span{display:inline-block;padding:.35rem .65rem;border:1px solid #c5d0d6;border-radius:6px;text-decoration:none}
.abh-movie-index-pages .current{background:#2a4657;border-color:#2a4657;color:#fff}
</style>
	<?php
	return ob_get_clean();
}

add_filter(
	'posts_orderby',
	function ( $orderby, $query ) {
		if ( ! $query instanceof WP_Query || ! $query->get( 'abh_title_sort' ) ) {
			return $orderby;
		}
		if ( ! function_exists( 'abh_title_sort_sql' ) ) {
			return $orderby;
		}
		global $wpdb;
		$dir = strtoupper( (string) $query->get( 'order' ) ) === 'DESC' ? 'DESC' : 'ASC';
		return abh_title_sort_sql( "{$wpdb->postmeta}.meta_value" ) . " {$dir}, {$wpdb->posts}.ID {$dir}";
	},
	10,
	2
);

add_shortcode( 'abh_movie_index', 'abh_movie_index_shortcode' );
