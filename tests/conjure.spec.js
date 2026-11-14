const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { PASSWORD, expectSignedIn, signIn, signOut } = require('./support/nav');

const LOGIN = 'abhconjure';
const SUPPORT = '/www/kinsta/public/anywherebuthollywood/tests/support/conjure.php';

// The seeder files a pair of real catalog films on the Someday Stack — two that
// share a vibe label, so the tab's pills have something to answer — one on
// Watched, one on Next Up, and one that nothing streams or pressed. The pool
// rule reads off the answer: a conjure draws from Someday alone, and only from
// the films there is some way to watch.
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

test.describe('conjure', () => {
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

  // The tab's own markup carries the endpoint and the nonce, so the spec asks
  // the server the way the page does rather than minting a nonce it cannot
  // match against the signed-in session.
  async function openConjure(page) {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?view=conjure');
    const conjure = page.locator('.abh-conjure');
    await expect(conjure).toBeVisible();
    return {
      ajax: await conjure.getAttribute('data-ajax'),
      nonce: await conjure.getAttribute('data-nonce'),
    };
  }

  // The Someday films the fixture seeded, in id order, which is the whole pool
  // a conjure is allowed to answer with.
  function somedayIds() {
    return seed.someday.map((film) => film.id).sort((a, b) => a - b);
  }

  async function conjure(page, endpoint, fields) {
    const response = await page.request.post(endpoint.ajax, {
      form: { action: 'abh_library_conjure', nonce: endpoint.nonce, ...fields },
    });
    expect(response.ok()).toBe(true);
    const json = await response.json();
    expect(json.success).toBe(true);
    return json.data;
  }

  test('a pick comes from the Someday stack, never from Watched or Next Up', async ({ page }) => {
    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '20' });
    const ids = data.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b);

    // The whole pool, not a sample of it: both watchable Someday films, both
    // back. The shelf also holds a film nothing streams and nothing was pressed
    // of — not a pick either, and that rule has its own test below.
    expect(data.total).toBe(2);
    expect(ids).toEqual(somedayIds());
    // Watched is the journal: conjure is "what should I watch", not a rerun of it.
    expect(ids).not.toContain(seed.watched.id);
    // Next Up is the queue the member orders by hand; handing one back would be
    // the tool repeating them instead of casting for them.
    expect(ids).not.toContain(seed.nextup.id);

    // A pick from the shelf is a journal row, not a bare catalog page, so the
    // tile carries the entry id and links to the film that row belongs to.
    for (const item of data.items) {
      expect(Number(item.entry_id)).toBeGreaterThan(0);
      expect(String(item.entry_url)).toMatch(/\/movie\/[0-9]+\/?$/);
    }

    await signOut(page);
  });

  test('a shelf film with nothing to watch it on is never offered', async ({ page }) => {
    // A + on a result files the film on Next Up, and a queued film nothing
    // streams anywhere and nothing was pressed of is a dead end. So the shelf's
    // film with no offer in any country and no disc is not a pick at all.
    test.skip(!seed.dark, 'no catalog film without a viewing option to seed from');

    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '20' });
    const ids = data.items.map((item) => Number(item.movie_post_id));

    expect(ids).not.toContain(seed.dark.id);
    // Not a pick that merely ranked last: the count the tab prints leaves it out
    // too, so an empty row says "nothing to watch" rather than "nothing left".
    expect(data.total).toBe(2);

    await signOut(page);
  });

  test('a film pinned from its own page answers even from Next Up', async ({ page }) => {
    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '4', from: String(seed.nextup.id) });

    // `from` is the member's ask, not the tool's suggestion: the film they
    // started from leads the row even though the pool rule keeps it out.
    expect(Number(data.items[0].movie_post_id)).toBe(seed.nextup.id);
    // It still cannot smuggle the rest of the queue in behind it.
    const ids = data.items.map((item) => Number(item.movie_post_id));
    expect(new Set(ids).size).toBe(ids.length);
    const pool = ids.filter((id) => id !== seed.nextup.id).sort((a, b) => a - b);
    expect(pool).toEqual(somedayIds());

    await signOut(page);
  });

  test('the header link opens the tool in a modal instead of the page', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/');

    // The link keeps its href for anyone without the script; for a signed-in
    // member the click is a door, not a trip to another page.
    const cta = page.locator('.abh-header-someday-cta');
    await expect(cta).toBeVisible();
    await cta.click();

    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).toBeVisible();
    // The pair on the shelf share a vibe label, so there is a pill to find. A
    // pill arriving inside the modal is the shelf arriving with it.
    await expect(modal.locator('.abh-conjure-pill').first()).toBeVisible();
    // Nothing navigated: the page underneath is where it was.
    await expect(page).toHaveURL(/\/library\/?$/);

    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();

    await signOut(page);
  });

  // A film page's vibe pill is the same link it always was: for a signed-in
  // member the click is a door, and the mood rides on the anchor's own href
  // rather than on an address the modal does not have.
  test("a film page's vibe pill opens the modal with its mood already picked", async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto(seed.watched.url);

    const pill = page.locator('.abh-movie-vibes [data-abh-open-conjure]').first();
    await expect(pill).toBeVisible();
    const href = new URL(await pill.getAttribute('href'), 'https://example.test');
    const mood = href.searchParams.get('mood');
    const label = href.searchParams.get('label');
    expect(mood).toBeTruthy();
    // The film the pill was read off rides along as `from`, so the cast can
    // answer with that film even when it is not on the member's shelf.
    expect(href.searchParams.get('from')).toBe(String(seed.watched.id));

    const before = page.url();
    await pill.click();

    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    // The pill the film named is the pill the tool holds, already pressed.
    const picked = modal.locator(`.abh-conjure-pill[data-value="${mood}"]`);
    await expect(picked).toHaveClass(/is-active/);
    expect((await picked.textContent()).trim()).toBe(label);
    // The click cast a mood; it did not carry the member off the film's page.
    await expect(page).toHaveURL(before);

    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();

    await signOut(page);
  });
});
