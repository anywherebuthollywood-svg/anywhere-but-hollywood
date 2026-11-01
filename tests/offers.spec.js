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
    expect(seed.upserted).toBe(4);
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
    expect(html.menu_summary).toBe('Choose a country');
    expect(html.current_choice).toBe('');
    expect(html.has_note).toBe(false);
    expect(html.has_home_us).toBe(true);
    expect(html.has_fr).toBe(true);
    expect(html.has_gb).toBe(true);
    expect(html.has_italy).toBe(false);
    expect(html.tmdb_link).toBe(true);
    expect(html.justwatch).toBe(true);
    expect(html.jw_dot_com).toBe(false);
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

  test('keeps Beyond JustWatch listings out of the TMDB groups', () => {
    const beyond = wp('beyond_seed');
    expect(beyond.error).toBeUndefined();
    expect(beyond.attribution).toBe('JustWatch');
    expect(beyond.intl_codes).toEqual(['GB', 'FR']);
    expect(beyond.beyond_intl).toEqual(['ZA']);
    expect(beyond.has_beyond).toBe(true);
    expect(beyond.has_showmax).toBe(true);
    // The old "catalogs JustWatch does not cover" disclaimer was removed; the
    // rail now stands on its own heading, so that copy must stay gone.
    expect(beyond.has_blurb).toBe(false);
    expect(beyond.jw_dot_com).toBe(false);
    expect(beyond.showmax_mixed).toBe(false);
    expect(beyond.has_beyond).toBe(true);
    expect(Array.isArray(beyond.more_like)).toBe(true);
  });

  test('Beyond JustWatch recommends similar films with service links', () => {
    const miss = wp('beyond_miss');
    expect(miss.error).toBeUndefined();
    expect(miss.has_beyond).toBe(true);
    expect(miss.more_like_is_array).toBe(true);
    expect(miss.more_like_bare).toBe(false);
    expect(miss.offers_have_urls).toBe(true);
  });

  test('marks a provider gone when the next snapshot drops it', () => {
    wp('seed');
    const dropped = wp('drop_tubi');
    expect(dropped.domestic_names).toEqual(['Netflix']);
    expect(dropped.domestic_names).not.toContain('Tubi TV');
  });
});
