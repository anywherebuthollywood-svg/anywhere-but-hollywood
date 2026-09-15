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

function abh_movie_index_rows() {
	$ids = get_posts(
		array(
			'post_type'              => 'movie',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'suppress_filters'        => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		)
	);
	$rows = array();
	foreach ( $ids as $id ) {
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
		$poster  = get_the_post_thumbnail_url( $id, 'thumbnail' );
		if ( ! $poster ) {
			$poster = (string) get_post_meta( $id, 'cf_poster_url', true );
		}
		$rows[] = array(
			'id'      => $id,
			'url'     => get_permalink( $id ),
			'name'    => $name,
			'year'    => $year,
			'runtime' => $runtime,
			'lang'    => $lang,
			'poster'  => $poster,
		);
	}
	return $rows;
}

function abh_movie_index_shortcode() {
	$rows = abh_movie_index_rows();
	ob_start();
	?>
<div class="abh-movie-index">
  <table class="abh-movie-index-table">
    <caption class="abh-movie-index-hint">Click column headers to sort</caption>
    <thead>
      <tr>
        <th scope="col" data-sort="poster">Poster</th>
        <th scope="col" data-sort="title" class="is-asc">Title</th>
        <th scope="col" data-sort="year">Year</th>
        <th scope="col" data-sort="runtime">Runtime</th>
        <th scope="col" data-sort="language">Language</th>
      </tr>
    </thead>
    <tbody>
<?php foreach ( $rows as $row ) : ?>
      <tr>
        <td class="abh-movie-index-poster" data-sort-value="">
<?php if ( $row['poster'] !== '' ) : ?>
          <a href="<?php echo esc_url( $row['url'] ); ?>"><img src="<?php echo esc_url( $row['poster'] ); ?>" alt="<?php echo esc_attr( $row['name'] ); ?>" width="50" /></a>
<?php endif; ?>
        </td>
        <td class="abh-movie-index-title" data-sort-value="<?php echo esc_attr( strtolower( $row['name'] ) ); ?>">
          <a href="<?php echo esc_url( $row['url'] ); ?>"><?php echo esc_html( $row['name'] ); ?></a>
        </td>
        <td data-sort-value="<?php echo esc_attr( $row['year'] ); ?>"><?php echo esc_html( $row['year'] ); ?></td>
        <td data-sort-value="<?php echo esc_attr( $row['runtime'] ); ?>"><?php echo esc_html( $row['runtime'] ); ?></td>
        <td data-sort-value="<?php echo esc_attr( strtolower( $row['lang'] ) ); ?>"><?php echo esc_html( $row['lang'] ); ?></td>
      </tr>
<?php endforeach; ?>
    </tbody>
  </table>
</div>
<script>
(function () {
  var table = document.querySelector('.abh-movie-index-table');
  if (!table) return;
  var tbody = table.tBodies[0];
  var headers = table.querySelectorAll('th[data-sort]');
  function sortBy(key, dir) {
    var rows = Array.prototype.slice.call(tbody.rows);
    var col = { poster: 0, title: 1, year: 2, runtime: 3, language: 4 }[key];
    if (typeof col === 'undefined') return;
    rows.sort(function (a, b) {
      var av = (a.cells[col] && a.cells[col].getAttribute('data-sort-value')) || '';
      var bv = (b.cells[col] && b.cells[col].getAttribute('data-sort-value')) || '';
      var an = parseFloat(av);
      var bn = parseFloat(bv);
      var cmp;
      if (key === 'runtime' || key === 'year') {
        av = isNaN(an) ? -1 : an;
        bv = isNaN(bn) ? -1 : bn;
        cmp = av - bv;
      } else {
        cmp = String(av).localeCompare(String(bv), undefined, { sensitivity: 'base' });
      }
      return dir === 'desc' ? -cmp : cmp;
    });
    rows.forEach(function (row) { tbody.appendChild(row); });
  }
  Array.prototype.forEach.call(headers, function (th) {
    if (th.getAttribute('data-sort') === 'poster') return;
    th.addEventListener('click', function () {
      var key = th.getAttribute('data-sort');
      var next = th.classList.contains('is-asc') ? 'desc' : 'asc';
      Array.prototype.forEach.call(headers, function (other) {
        other.classList.remove('is-asc', 'is-desc');
      });
      th.classList.add(next === 'asc' ? 'is-asc' : 'is-desc');
      sortBy(key, next);
    });
  });
})();
</script>
	<?php
	return ob_get_clean();
}

add_shortcode( 'abh_movie_index', 'abh_movie_index_shortcode' );
