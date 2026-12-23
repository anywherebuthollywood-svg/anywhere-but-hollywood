const { test, expect } = require('@playwright/test');
const { openHeaderSearch, phoneHeader, signIn } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';

function wp(action, file = 'search-fields.php', env = {}) {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      ...Object.entries(env).flatMap(([key, value]) => ['-e', `${key}=${value}`]),
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      `/www/kinsta/public/anywherebuthollywood/tests/support/${file}`,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function featuredIds(request, query) {
  const response = await request.get(
    `/wp-json/abh/v1/featured?query=${encodeURIComponent(query)}&per_page=20`
  );
  expect(response.ok()).toBeTruthy();
  const rows = await response.json();
  expect(Array.isArray(rows)).toBeTruthy();
  return rows.map((row) => row.id);
}

/**
 * The header box has four modes and they used to read different fields: the
 * Someday Stack read the film's name, year and crew, Featured read the title
 * alone, and no mode read the disc editions filed under a film. One fixture
 * film carries a token in its director, in its cast, and on its disc, and none
 * of those tokens is in its title, so each assertion names one field set.
 *
 * It also carries two editions, one of them a VHS from Japan, because a query
 * is read word by word: "VHS Japan" is a format and a country that no edition
 * title spells out side by side.
 */
test.describe('search fields', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  let fixture;
  let socialWas = '0';

  test.beforeAll(() => {
    const members = wp('ensure', 'members.php');
    if (members.error) {
      throw new Error(members.error);
    }
    socialWas = members.social || '0';
    fixture = wp('seed');
    if (fixture.error) {
      throw new Error(fixture.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
    wp('cleanup', 'members.php', { ABH_SOCIAL_WAS: socialWas });
  });

  async function catalogTmdbIds(request, query) {
    const response = await request.get(
      `/wp-json/abh/v1/search?query=${encodeURIComponent(query)}`
    );
    expect(response.ok()).toBeTruthy();
    const rows = await response.json();
    expect(Array.isArray(rows)).toBeTruthy();
    return rows.map((row) => Number(row.id));
  }

  test('catalog search includes films already on the site, not only TMDB titles', async ({
    request,
  }) => {
    // The director token lives only on the local film record. TMDB has never
    // heard of it, so a catalog that only asked TMDB would come back empty.
    expect(await catalogTmdbIds(request, fixture.token)).toContain(Number(fixture.tmdb));
  });

  test('featured searches the fields the library reads, not just the title', async ({ request }) => {
    // The director and the cast member are each a token found nowhere else, and
    // the film's title carries neither one.
    expect(await featuredIds(request, fixture.token)).toContain(fixture.movie);
    expect(await featuredIds(request, fixture.cast)).toContain(fixture.movie);
    // Parenthetical character names are stripped on the movie page, so they
    // are not a search hit either.
    expect(await featuredIds(request, fixture.hidden)).not.toContain(fixture.movie);
    expect(await featuredIds(request, fixture.place)).toContain(fixture.movie);
    expect(await featuredIds(request, fixture.tag)).toContain(fixture.movie);
    expect(await featuredIds(request, fixture.blurb)).toContain(fixture.movie);
    // A writeup replaces TMDB overview/plot on the page, so those paragraphs
    // are not a second copy of the film in search.
    expect(await featuredIds(request, fixture.tmdb_prose)).not.toContain(fixture.movie);
    // The title still answers, so the wider field set did not replace it.
    expect(await featuredIds(request, fixture.title)).toContain(fixture.movie);
    // Conjure pills rewrite "Road Movie" as "Endless highway"; the stored
    // keyword never uses those words, so this is the flavor label, not a
    // substring of the CSV.
    expect(await featuredIds(request, 'endless highway')).toContain(fixture.movie);
  });

  test('title matches rank above credit matches', () => {
    const ranks = wp('ranks');
    expect(ranks.exact).toBe(0);
    expect(ranks.prefix).toBe(1);
    expect(ranks.word).toBe(2);
    expect(ranks.other).toBe(3);
    expect(ranks.plain).toEqual([
      'Jennifer|2026',
      'Jennifer|1978',
      "Jennifer's Body|2009",
      'What Jennifer Did|2024',
      "Winter's Tale|2014",
    ]);
    expect(ranks.year[0]).toBe('Jennifer|1978');
  });

  test('local search matches a whole word, not a prefix inside one', async () => {
    const boyfriend = wp('ids', 'search-fields.php', { ABH_TEST_Q: 'boyfriend' });
    const boy = wp('ids', 'search-fields.php', { ABH_TEST_Q: 'boy' });
    expect(boyfriend.ids).toContain(fixture.movie);
    expect(boy.ids).not.toContain(fixture.movie);
  });

  test('quoted local search keeps words next to each other', async () => {
    // Title is "Playwright Search Fixture": the two outer words are both
    // there, but not consecutive, so only the unquoted form should hit.
    const apart = wp('ids', 'search-fields.php', { ABH_TEST_Q: '"Playwright Fixture"' });
    const together = wp('ids', 'search-fields.php', { ABH_TEST_Q: '"Search Fixture"' });
    const vibe = wp('ids', 'search-fields.php', { ABH_TEST_Q: '"endless highway"' });
    expect(apart.ids).not.toContain(fixture.movie);
    expect(together.ids).toContain(fixture.movie);
    expect(vibe.ids).toContain(fixture.movie);
  });

  test('featured searches the disc editions filed under a film', async ({ request }) => {
    expect(await featuredIds(request, fixture.upc)).toContain(fixture.movie);
    expect(await featuredIds(request, fixture.label)).toContain(fixture.movie);
    expect(await featuredIds(request, fixture.set)).toContain(fixture.movie);
  });

  test('featured answers a format and a country asked together', async ({ request }) => {
    // "VHS" is the format of the second edition and "Japan" its country, and no
    // edition is titled "VHS Japan": the title reads "VHS · Fixture Tape ·
    // Japan", so a phrase search would find nothing and only counting the words
    // separately finds the film.
    expect(await featuredIds(request, `${fixture.format} ${fixture.country}`)).toContain(
      fixture.movie
    );
    // The order a collector types the two facts in does not matter.
    expect(await featuredIds(request, `${fixture.country} ${fixture.format}`)).toContain(
      fixture.movie
    );
    // One word from the film and one from an edition are counted together.
    expect(await featuredIds(request, `${fixture.token} ${fixture.format}`)).toContain(
      fixture.movie
    );
    // And two words of a title that are not next to each other still reach it.
    expect(await featuredIds(request, 'Playwright Fixture')).toContain(fixture.movie);
  });

  test('featured needs every word of a query, not just one', async ({ request }) => {
    // "VHS" alone reaches the fixture film, so the film staying away is proof
    // that the second word was required rather than ignored.
    expect(await featuredIds(request, 'VHS')).toContain(fixture.movie);
    expect(await featuredIds(request, `VHS zzzz${Date.now()}`)).toEqual([]);
  });

  test('featured ignores a query nothing matches', async ({ request }) => {
    expect(await featuredIds(request, `zzzz${Date.now()}`)).toEqual([]);
  });

  test('the library dropdown finds an entry by its disc edition', async ({ page }) => {
    test.skip(phoneHeader(page), 'phone overlay hides the search-mode sheet');
    await signIn(page, MEMBER);
    await page.goto('/library/');

    const box = await openHeaderSearch(page);
    await box.locator('.abh-search-mode-menu summary').click();
    const someday = box.locator('.abh-search-mode-opt[data-mode="someday"]');
    await someday.click();
    await expect(someday).toHaveAttribute('aria-pressed', 'true');

    const field = box.locator('input[type="search"]');
    const rows = page.locator('.abh-movie-search-results li[data-index]');

    await field.fill(fixture.upc);
    await expect(rows.first()).toContainText(fixture.title, { timeout: 15_000 });

    // Clear the list first: the same row staying put would prove nothing about
    // the second query.
    await field.fill(`zzzz${Date.now()}`);
    await expect(page.locator('.abh-movie-search-results .abh-movie-search-empty')).toContainText(
      'Nothing in the Someday Stack matches.',
      { timeout: 15_000 }
    );

    await field.fill(fixture.token);
    await expect(rows.first()).toContainText(fixture.title, { timeout: 15_000 });

    await field.fill(`zzzz${Date.now()}`);
    await expect(page.locator('.abh-movie-search-results .abh-movie-search-empty')).toContainText(
      'Nothing in the Someday Stack matches.',
      { timeout: 15_000 }
    );
    await field.fill(fixture.place);
    await expect(rows.first()).toContainText(fixture.title, { timeout: 15_000 });

    await field.fill(`zzzz${Date.now()}`);
    await expect(page.locator('.abh-movie-search-results .abh-movie-search-empty')).toContainText(
      'Nothing in the Someday Stack matches.',
      { timeout: 15_000 }
    );
    await field.fill(fixture.tag);
    await expect(rows.first()).toContainText(fixture.title, { timeout: 15_000 });

    // Two words one edition carries but never side by side — its title reads
    // "VHS · Fixture Tape · Japan". Clear the list first, so the row appearing
    // is the combination's doing and not the query before it.
    await field.fill(`zzzz${Date.now()}`);
    await expect(page.locator('.abh-movie-search-results .abh-movie-search-empty')).toContainText(
      'Nothing in the Someday Stack matches.',
      { timeout: 15_000 }
    );

    await field.fill(`${fixture.format} ${fixture.country}`);
    await expect(rows.filter({ hasText: fixture.title }).first()).toBeVisible({
      timeout: 15_000,
    });
  });

  test('the featured dropdown finds a film by its disc edition', async ({ page }) => {
    test.skip(phoneHeader(page), 'phone overlay hides the search-mode sheet');
    await signIn(page, MEMBER);
    await page.goto('/');

    const form = await openHeaderSearch(page);
    await form.locator('input[type="search"]').click();
    await form.locator('.abh-search-mode-menu summary').click();
    const featured = form.locator('.abh-search-mode-opt[data-mode="featured"]');
    await featured.click();
    await expect(featured).toHaveAttribute('aria-pressed', 'true');

    await form.locator('input[type="search"]').fill(fixture.upc);
    const row = page.locator('.abh-movie-search-results li[data-index]').first();
    await expect(row).toContainText(fixture.title, { timeout: 15_000 });
  });
});
