const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

const SUPPORT = '/www/kinsta/public/anywherebuthollywood/tests/support/offers.php';

function wp(action) {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      SUPPORT,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

test.describe('offers', () => {
  test.describe.configure({ mode: 'serial' });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('spells out ISO country codes', () => {
    const names = wp('country_names');
    expect(names.HN).toBe('Honduras');
    expect(names.GB).toBe('United Kingdom');
    expect(names.US).toBe('United States');
    expect(names.KR).toBe('South Korea');
  });

  test('groups the visitor home country first and only lists countries with offers', () => {
    const seed = wp('seed');
    expect(seed.error).toBeUndefined();
    expect(seed.upserted).toBe(5);
    expect(seed.attribution).toBe('JustWatch');
    expect(seed.home_country).toBe('US');
    expect(seed.domestic_us).toBe('US');
    expect(seed.domestic_keys).toEqual(['flatrate', 'ads']);
    expect(seed.intl_first).toBe('GB');
    expect(seed.intl_codes).toEqual(['GB', 'FR']);
    expect(seed.intl_codes).not.toContain('IT');
    expect(seed.intl_codes).not.toContain('US');
  });

  test('movie-page markup lists international countries and links TMDB not justwatch.com', () => {
    const html = wp('markup');
    expect(html.error).toBeUndefined();
    expect(html.has_us).toBe(true);
    expect(html.has_intl).toBe(true);
    expect(html.has_menu).toBe(true);
    expect(html.choice_count).toBe(2);
    expect(html.menu_summary).toBe('United Kingdom');
    expect(html.current_choice).toBe('GB');
    expect(html.has_note).toBe(false);
    expect(html.has_home_us).toBe(true);
    expect(html.has_fr).toBe(true);
    expect(html.has_gb).toBe(true);
    expect(html.has_italy).toBe(false);
    expect(html.tmdb_link).toBe(true);
    expect(html.justwatch).toBe(true);
    expect(html.jw_dot_com).toBe(false);
  });

  test('lists foreign rent and buy when that is all a country has', () => {
    const html = wp('markup_rent_abroad');
    expect(html.error).toBeUndefined();
    expect(html.nowhere).toBe(false);
    expect(html.hunt).toBe(false);
    expect(html.abroad).toBe(true);
    expect(html.sql_abroad).toBeGreaterThan(0);
    expect(html.intl_count).toBe(1);
    expect(html.stream_count).toBe(0);
    expect(html.has_france).toBe(true);
    expect(html.has_lacinetek).toBe(true);
    expect(html.has_intl).toBe(true);
    expect(html.anywhere_empty).toBe(false);
  });

  test('opens the country menu on a country when the home country has nothing', () => {
    const empty = wp('markup_home_empty');
    expect(empty.error).toBeUndefined();
    expect(empty.home).toBe('');
    expect(empty.intl_codes.length).toBe(2);
    expect(empty.intl_codes).toContain('FR');
    expect(empty.intl_codes).toContain('GB');
    expect(empty.menu_label).toBe('Available internationally');
    expect(empty.menu_summary).toBe(empty.first_intl_name);
    expect(empty.current_choice).toBe(empty.intl_codes[0]);
    expect(empty.has_placeholder).toBe(false);
  });

  test('says a film is listed nowhere at all, not merely nowhere at home', () => {
    const nowhere = wp('gone_all');
    expect(nowhere.error).toBeUndefined();
    expect(nowhere.complete).toBe(true);
    expect(nowhere.home).toBe('');
    expect(nowhere.intl_codes).toEqual([]);
    expect(nowhere.anywhere_text).toBe(true);
    expect(nowhere.anywhere_class).toBe(true);
    expect(nowhere.has_country).toBe(false);
    expect(nowhere.has_menu).toBe(false);
    expect(nowhere.justwatch).toBe(true);
  });

  test('defaults the movie page to the visitor home country', () => {
    const seed = wp('seed_fr');
    expect(seed.home_country).toBe('FR');
    expect(seed.home_code).toBe('FR');
    expect(seed.intl_codes).toEqual(['GB', 'US']);
    expect(seed.intl_codes).not.toContain('FR');
    expect(seed.has_canal).toBe(true);
    expect(seed.has_france).toBe(true);
    expect(seed.tmdb_fr).toBe(true);
    expect(seed.empty_us).toBe(false);
  });

  test('shows similar geo-blocked films, not the film already on the page', () => {
    const beyond = wp('beyond_seed');
    expect(beyond.error).toBeUndefined();
    expect(beyond.attribution).toBe('JustWatch');
    expect(beyond.beyond_home).toBe('US');
    expect(beyond.has_current).toBe(false);
    expect(beyond.has_this_film).toBe(false);
    expect(beyond.blocked_count).toBeGreaterThan(0);
    expect(beyond.has_wtd).toBe(true);
    expect(beyond.has_wtd_sub).toBe(true);
    expect(beyond.wtd_title_class).toBe(true);
    expect(beyond.wtd_empty_class).toBe(true);
    expect(beyond.has_france).toBe(true);
    expect(beyond.has_mlt).toBe(true);
    expect(beyond.jw_dot_com_cards).toBe(false);
    expect(beyond.tmdb_dot_org_cards).toBe(false);
  });

  test('does not treat Apple TV rental at home as being kept from you', () => {
    const rent = wp('beyond_rent_home');
    expect(rent.error).toBeUndefined();
    expect(rent.has_current).toBe(false);
    expect(rent.has_wtd).toBe(true);
  });

  test('keeps the rail when the film streams at home', () => {
    const miss = wp('beyond_miss');
    expect(miss.error).toBeUndefined();
    expect(miss.blocked_is_array).toBe(true);
    // Streamable at home (US Netflix) -> not kept from anyone, no lead card.
    // The heading still renders so a new catalogue page keeps the column.
    expect(miss.has_current).toBe(false);
    expect(miss.has_wtd).toBe(true);
  });

  test('keeps a film on the rail after its 12-hour snapshot ages out', () => {
    // The watch/providers body transient lasts 12 hours; the offers rows it
    // wrote do not. Gating on the transient alone dropped films we still hold
    // data for, which is how live fell to three cards where six qualified.
    const rows = wp('beyond_rows_only');
    expect(rows.error).toBeUndefined();
    expect(rows.fetch_attempted).toBe(false);
    expect(rows.has_snapshot).toBe(true);
    expect(rows.blocked_count).toBe(1);
    expect(rows.titles).toEqual(['Rows Outlive The Cache']);
    // Nothing left to look up, so no after-paint request.
    expect(rows.has_more).toBe(false);
    expect(rows.pending).toBe(false);
  });

  test('asks for the rest when the rail is short and a name is still unlooked up', () => {
    const short = wp('beyond_short_pending');
    expect(short.error).toBeUndefined();
    expect(short.blocked_count).toBe(3);
    expect(short.titles).toEqual(['Known One', 'Known Two', 'Known Three']);
    expect(short.has_more).toBe(true);
    expect(short.pending).toBe(true);
    expect(short.has_ajax).toBe(true);
    // Short rails are held for minutes, not days, so the next view can extend.
    expect(short.rail_ttl).toBeGreaterThan(0);
    expect(short.rail_ttl).toBeLessThanOrEqual(11 * 60);
  });

  test('stops asking and caches for two days once the rail is full', () => {
    const full = wp('beyond_full_no_pending');
    expect(full.error).toBeUndefined();
    expect(full.blocked_count).toBe(4);
    expect(full.titles.length).toBe(4);
    expect(full.has_more).toBe(false);
    expect(full.pending).toBe(false);
    expect(full.rail_cached).toBe(4);
    expect(full.rail_ttl).toBeGreaterThan(24 * 60 * 60);
  });

  test('leaves a short rail alone when the pool is exhausted', () => {
    const one = wp('beyond_pool_exhausted');
    expect(one.error).toBeUndefined();
    expect(one.blocked_count).toBe(1);
    expect(one.has_more).toBe(false);
    expect(one.pending).toBe(false);
    expect(one.rail_ttl).toBeGreaterThan(0);
    expect(one.rail_ttl).toBeLessThanOrEqual(11 * 60);
  });

  test('asks for another TMDB page when the pool only holds page one', () => {
    // Three qualifying films, every one of them already looked up, and the pool
    // stops at TMDB page one: a deeper page can still hold the fourth film.
    const deeper = wp('beyond_depth_room_asks');
    expect(deeper.error).toBeUndefined();
    expect(deeper.blocked_count).toBe(3);
    expect(deeper.pool_depth).toBe(2);
    expect(deeper.has_more).toBe(true);
    expect(deeper.pending).toBe(true);
    expect(deeper.has_ajax).toBe(true);
  });

  test('stops asking once the pool is as deep as TMDB goes', () => {
    const capped = wp('beyond_depth_cap');
    expect(capped.error).toBeUndefined();
    expect(capped.blocked_count).toBe(3);
    expect(capped.pool_depth).toBe(3);
    expect(capped.has_more).toBe(false);
    expect(capped.pending).toBe(false);
    expect(capped.rail_ttl).toBeLessThanOrEqual(11 * 60);
  });

  test('fills the fourth card from the next TMDB page', () => {
    // The live symptom: three cards on a film whose page-one neighbours nearly
    // all stream at home. The reserve page carries the fourth.
    const filled = wp('beyond_widen_fills');
    expect(filled.error).toBeUndefined();
    expect(filled.added).toBe(1);
    expect(filled.pool_size).toBe(4);
    expect(filled.pool_depth).toBe(2);
    expect(filled.blocked_count).toBe(4);
    expect(filled.titles).toEqual(['Known One', 'Known Two', 'Known Three', 'Known Four']);
    // A full rail never asks, even though a deeper page still exists.
    expect(filled.pending).toBe(false);
    expect(filled.rail_cached).toBe(4);
    expect(filled.rail_ttl).toBeGreaterThan(24 * 60 * 60);
  });

  test('does not widen past the page ceiling', () => {
    const capped = wp('beyond_widen_at_cap');
    expect(capped.error).toBeUndefined();
    expect(capped.added).toBe(0);
    expect(capped.pool_size).toBe(3);
    expect(capped.pool_depth).toBe(3);
    expect(capped.blocked_count).toBe(3);
  });

  test('releases the widen lock so the next retry can pull the page after it', () => {
    // Live symptom: three cards, one widening page left, and every after-paint
    // retry blocked by the lock the first widen left behind. The second page
    // must be reachable in the same visit.
    const twice = wp('beyond_widen_twice');
    expect(twice.error).toBeUndefined();
    expect(twice.added_first).toBe(1);
    expect(twice.added_second).toBe(1);
    expect(twice.pool_size).toBe(5);
    expect(twice.pool_depth).toBe(3);
    expect(twice.lock_held).toBe(false);
    expect(twice.blocked_count).toBe(4);
  });

  test('keeps the reserve pages when the pool is rebuilt', () => {
    // A rebuild only re-ranks page one; the pages a widen appended have to
    // survive it, or a rail that needed page three drops back to three cards.
    const kept = wp('beyond_rebuild_keeps_reserve');
    expect(kept.error).toBeUndefined();
    expect(kept.ids).toEqual([900673, 900674, 900677, 900678]);
    expect(kept.titles).toEqual(['Known One', 'Known Two', 'Known Four', 'Known Five']);
  });

  test('leads with discovery titles instead of filling the rail from the catalog', () => {
    // Four slots, and the pool ranks two catalog films above two films the site
    // has no page for. Catalog films already hold provider snapshots, so they
    // used to win on readiness alone and the rail read as a catalog sampler.
    // The discovery pair leads now, whatever order the pool arrived in.
    const bias = wp('beyond_catalog_bias');
    expect(bias.error).toBeUndefined();
    expect(bias.blocked_count).toBe(4);
    expect(bias.titles).toEqual(['Discovery One', 'Discovery Two', 'Catalog One', 'Catalog Two']);
    expect(bias.pending).toBe(false);
    expect(bias.rail_cached).toBe(4);
  });

  test('lets a catalog film take a slot discovery did not fill', () => {
    // One discovery title and one catalog title: the catalog film is still on
    // the rail. Only the geo gate decides who fills the empty slots.
    const backfill = wp('beyond_catalog_backfill');
    expect(backfill.error).toBeUndefined();
    expect(backfill.titles).toEqual(['Discovery One', 'Catalog One']);
  });

  test('splits the pool discovery-first, keeping rank order inside each half', () => {
    // The unlooked-up name lands in the discovery half, ahead of the catalog
    // film, so the refresh budget reaches it before any catalog title.
    const split = wp('beyond_split_order');
    expect(split.error).toBeUndefined();
    expect(split.catalog_flag).toBe(true);
    expect(split.discovery_flag).toBe(false);
    expect(split.off).toEqual([900686, 900683]);
    expect(split.on).toEqual([900681]);
  });

  test('marks a provider gone when the next snapshot drops it', () => {
    wp('seed');
    const dropped = wp('drop_tubi');
    expect(dropped.domestic_names).toEqual(['Netflix']);
    expect(dropped.domestic_names).not.toContain('Tubi TV');
  });
});
