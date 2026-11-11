const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectSignedIn, newAbhContext, signIn, signOut, PASSWORD } = require('./support/nav');

const LOGIN = 'abhtaste';
const SUPPORT = '/www/kinsta/public/anywherebuthollywood/tests/support/taste.php';

// The seeder builds the member's history out of the catalog itself: three
// films of one busy genre rated 5/5/4, a viewing on each, a private note on the
// first, a saved film and one one-star film. It also picks the film the
// ranking ought to reach — a neighbour sharing at least two genres with the
// seeds — so the assertions are about behaviour, not about a fixed id that a
// later unpublish would break.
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

test.describe('taste', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  let seed;

  test.beforeAll(() => {
    seed = wp('seed');
    if (seed.error) {
      throw new Error(seed.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('the ranking reaches a neighbour of the rated films and never carries the note', () => {
    const probe = wp('probe');

    expect(probe.error).toBeUndefined();
    expect(probe.basis).toBe('taste');
    expect(probe.count).toBe(12);
    expect(probe.leak).toBe(false);
    expect(probe.off_site).toEqual([]);

    // A film with four genres in common with the seeds must be reached by the
    // ranker, and nothing the member already owns or rated may be in the row.
    // The row is twelve tiles; a neighbour that ties at its edge is still
    // reached, so the neighbour is looked for in a deeper cut of the same
    // ranking rather than at rank twelve.
    expect(seed.expected_shared_genres).toBeGreaterThanOrEqual(2);
    expect(probe.deep_ids).toContain(seed.expected_id);
    const ids = probe.items.map((item) => item.id);
    probe.library_ids.forEach((id) => {
      expect(ids).not.toContain(id);
      expect(probe.deep_ids).not.toContain(id);
    });

    expect(probe.items[0].reason).toMatch(/^Because you (rated|watched)/);
    expect(probe.items[0].reasons.length).toBeGreaterThanOrEqual(1);
    expect(probe.items[0].reasons.join(' ')).not.toContain(seed.token);
    expect(probe.signals.ratings).toBeGreaterThanOrEqual(3);
    expect(probe.signals.comments).toBeGreaterThanOrEqual(1);
    expect(probe.signals.notes).toBeGreaterThanOrEqual(1);

    // Signing in as this member does not make anyone else's list readable.
    expect(probe.foreign_basis).toBe('none');
    expect(probe.ms).toBeLessThan(5000);
  });

  test('the owner sees the row on their library and no note text anywhere in the page', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/');

    const row = page.locator('.abh-taste');
    await expect(row).toBeVisible();
    await expect(row.locator('.abh-taste-title')).toHaveText('Picks for me');
    await expect(row.locator('.abh-taste-tile')).toHaveCount(6);
    await expect(row.getByRole('button', { name: 'Add to Next Up' }).first()).toBeVisible();
    await expect(row.getByRole('button', { name: 'Add to Someday Stack' }).first()).toBeVisible();
    await expect(row.getByRole('button', { name: 'Mark watched' }).first()).toBeVisible();
    await expect(row.getByRole('button', { name: 'Love' })).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Mark unwatched' })).toHaveCount(0);
    await expect(row.getByRole('button', { name: 'Remove from picks' }).first()).toBeVisible();
    await expect(row.locator('.abh-taste-reason').first()).toContainText('Because you');
    // The row says out loud what it is made of, and that notes are not quoted.
    await expect(row.locator('.abh-taste-lede')).toContainText('never quoted');

    expect(await page.content()).not.toContain(seed.token);
    await signOut(page);
  });

  test('a visitor to the same profile sees the profile but not the row', async ({ browser }, testInfo) => {
    const context = await newAbhContext(browser, testInfo);
    const page = await context.newPage();
    await page.goto(seed.profile);

    await expect(page.locator('.abh-profile-name')).toBeVisible();
    await expect(page.locator('.abh-taste')).toHaveCount(0);
    expect(await page.content()).not.toContain(seed.token);
    await context.close();
  });

  test('a film without a writeup can be recommended, a writeup wins a tie, and a draft stays shut', async ({ page }) => {
    // Created here rather than in beforeAll so the earlier assertions run
    // against the member's real history, without fixture films in the pool.
    const fixture = wp('fixtures');
    expect(fixture.error).toBeUndefined();

    const probe = wp('probe');
    expect(probe.error).toBeUndefined();
    expect(probe.catalog).toBeTruthy();
    const catalog = probe.catalog;

    // The neighbour has no writeup at all, and the ranking still reaches it —
    // inside the twelve tiles the member actually sees.
    expect(catalog.catalog_writeup).toBe(false);
    expect(catalog.catalog_rank).toBeGreaterThanOrEqual(0);
    expect(catalog.catalog_in_row).toBe(true);

    // Its page opens like any other film page — the promise the pool keeps.
    const response = await page.goto(catalog.catalog_url);
    expect(response.status()).toBe(200);
    await expect(page.locator('h1.entry-title')).toContainText(catalog.catalog_title);

    // Two films with identical fingerprints, one carrying a writeup: the scores
    // are the same and the writeup comes first instead of the tie going to id.
    expect(catalog.written_writeup).toBe(true);
    expect(catalog.bare_writeup).toBe(false);
    expect(catalog.written_score).toBe(catalog.bare_score);
    expect(catalog.written_rank).toBeGreaterThanOrEqual(0);
    expect(catalog.tie).toBe('written');

    // A film whose writeup is still a draft is recommended by its catalog page,
    // not by prose: the payload says there is no writeup to read, the link is
    // the bare permalink, and the draft text reaches neither the payload nor
    // the page a visitor lands on.
    expect(catalog.draft_writeup).toBe(false);
    expect(catalog.draft_rank).toBeGreaterThanOrEqual(0);
    expect(catalog.draft_in_row).toBe(true);
    expect(catalog.draft_leak).toBe(false);
    expect(catalog.draft_url).not.toContain('abh_preview');

    const draftResponse = await page.goto(catalog.draft_url);
    expect(draftResponse.status()).toBe(200);
    await expect(page.locator('h1.entry-title')).toContainText(catalog.draft_title);
    // The catalog version, not the writeup: the draft text is not on the page.
    expect(await page.content()).not.toContain(fixture.draft_token);
  });

  test('the REST route answers the owner and refuses everyone else', async ({ page }) => {
    const anonymous = await page.request.get('/wp-json/abh/v1/taste');
    expect(anonymous.status()).toBe(401);

    await signIn(page, LOGIN, PASSWORD);
    await page.goto('/library/');

    // Cookie auth on REST needs the wp_rest nonce; the row publishes it for the
    // owner's own page, which is the same contract a JS client uses.
    const nonce = await page.locator('.abh-taste').getAttribute('data-rest-nonce');
    expect(nonce).toBeTruthy();

    const response = await page.request.get('/wp-json/abh/v1/taste?limit=6&fresh=1', {
      headers: { 'X-WP-Nonce': nonce },
    });
    expect(response.status()).toBe(200);

    const body = await response.json();
    expect(body.basis).toBe('taste');
    expect(body.cached).toBe(false);
    expect(body.items).toHaveLength(6);
    body.items.forEach((item) => {
      expect(item.url).toMatch(/\/movie\//);
      expect(item.title).not.toBe('');
      expect(item.reason).toMatch(/^Because /);
    });
    expect(JSON.stringify(body)).not.toContain(seed.token);
    await signOut(page);
  });
});
