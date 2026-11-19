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
    await page.goto('/');
    const conjure = page.locator('#abh-conjure-modal .abh-conjure');
    await expect(conjure).toHaveCount(1);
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
      expect(String(item.avail_html || '')).toMatch(/abh-avail-icon/);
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

  test('a film pinned from its own page does not answer once it is Watched', async ({ page }) => {
    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '4', from: String(seed.watched.id) });
    const ids = data.items.map((item) => Number(item.movie_post_id));

    // Saw it / Loved it is the journal. A vibe pill still sends `from`, but
    // that pin cannot put a watched film in the row — Conjure is Someday.
    expect(ids).not.toContain(seed.watched.id);
    expect(ids.sort((a, b) => a - b)).toEqual(somedayIds());

    await signOut(page);
  });

  test('the Someday Stack list does not draw Conjure in the page', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');

    await expect(page.locator('#abh-conjure')).toHaveCount(0);
    await expect(page.locator('.abh-library-wrap > .abh-conjure')).toHaveCount(0);
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-pill').first()).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click();

    await signOut(page);
  });

  test('the Someday Stack Conjure wand opens the modal', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    await expect(page.locator('.abh-header-loop-nav .abh-header-conjure-cta')).toHaveCount(0);
    await expect(page.locator('.abh-header-loop-nav .abh-loop-nav-nextup')).toHaveCount(0);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).toBeVisible();
    await expect(modal.locator('.abh-conjure-trailer')).toBeHidden();
    const box = await modal.locator('.abh-conjure-modal-card').boundingBox();
    expect(box.height).toBeLessThanOrEqual(720);
    const orbit = await modal.locator('.abh-conjure-orbit').boundingBox();
    expect(orbit.height).toBeLessThanOrEqual(box.height);
    await modal.locator('.abh-conjure-modal-close').click();
    await expect(modal).toBeHidden();
    await signOut(page);
  });

  test("a film page's vibe pill opens Conjure with its mood already picked", async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto(seed.watched.url);

    const pill = page.locator('.abh-movie-vibes .abh-conjure-pill').first();
    await expect(pill).toBeVisible();
    const href = new URL(await pill.getAttribute('href'), 'https://example.test');
    const mood = href.searchParams.get('mood');
    const label = href.searchParams.get('label');
    expect(mood).toBeTruthy();
    // The film the pill was read off rides along as `from`, so the cast can
    // answer with that film even when it is not on the member's shelf.
    expect(href.searchParams.get('from')).toBe(String(seed.watched.id));

    await pill.click();

    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(page).not.toHaveURL(/unwatched=1/);
    const conjure = modal.locator('.abh-conjure');
    const picked = conjure.locator(`.abh-conjure-pill[data-value="${mood}"]`);
    await expect(picked).toHaveClass(/is-active/);
    expect((await picked.textContent()).trim()).toBe(label);

    await modal.locator('.abh-conjure-btn').click();
    await expect(conjure).toHaveClass(/is-revealed/, { timeout: 15_000 });
    const titles = await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents();
    expect(titles.map((t) => t.trim())).not.toContain(seed.watched.title);

    await modal.locator('.abh-conjure-modal-close').click();
    await expect(modal).toBeHidden();

    await signOut(page);
  });

  test('conjure result tiles put availability, ellipsis, and Next Up on the poster', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click();
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-wand')).toBeVisible();
    await modal.locator('.abh-conjure-btn').click();
    const tile = modal.locator('.abh-conjure-results .movie-tile').first();
    await expect(tile).toBeVisible({ timeout: 15_000 });
    await expect(tile.locator('.abh-conjure-nextup')).toBeHidden();
    await tile.hover();
    await expect(tile.locator('.abh-avail-icon').first()).toBeVisible();
    await expect(tile.locator('.abh-taste-listing-cue')).toBeVisible();
    await expect(tile.locator('.abh-conjure-nextup')).toBeVisible();
    const posterBox = await tile.locator('.abh-library-tile-poster').boundingBox();
    const availBox = await tile.locator('.abh-taste-avail').boundingBox();
    const cueBox = await tile.locator('.abh-taste-listing-cue').boundingBox();
    const nextBox = await tile.locator('.abh-conjure-nextup').boundingBox();
    expect(availBox.y).toBeGreaterThan(posterBox.y - 1);
    expect(availBox.y + availBox.height).toBeLessThan(posterBox.y + posterBox.height / 2);
    expect(availBox.x).toBeLessThan(posterBox.x + posterBox.width / 2);
    expect(cueBox.y).toBeGreaterThan(posterBox.y - 1);
    expect(cueBox.x).toBeGreaterThan(posterBox.x + posterBox.width / 2);
    expect(nextBox.y).toBeGreaterThan(posterBox.y);
    expect(nextBox.y + nextBox.height).toBeLessThanOrEqual(posterBox.y + posterBox.height + 1);
    await modal.locator('.abh-conjure-modal-close').click();
    await signOut(page);
  });

  test('picking conjure results files them on Next Up until the modal is closed', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click();
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-wand')).toBeVisible();
    await modal.locator('.abh-conjure-btn').click();
    const tiles = modal.locator('.abh-conjure-results .movie-tile');
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    await tiles.first().hover();
    await expect(tiles.first().locator('.abh-avail-icon').first()).toBeVisible();
    const live = modal.locator('.abh-conjure-results .movie-tile:not(.is-leaving)');
    const queued = [];
    async function queueNext() {
      const tile = live.first();
      const title = (await tile.locator('.abh-library-tile-title').innerText()).trim();
      expect(title).toBeTruthy();
      queued.push(title);
      const left = await live.count();
      await tile.hover();
      await tile.locator('.abh-conjure-nextup').click();
      if (left > 1) {
        await expect(modal.locator('.abh-conjure-results .movie-tile').filter({ hasText: title })).toHaveCount(0, {
          timeout: 15_000,
        });
        await expect(modal).toBeVisible();
        await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/);
      }
      return title;
    }
    const firstTitle = await queueNext();
    while ((await live.count()) > 0) {
      await queueNext();
    }
    await expect(modal).toBeHidden({ timeout: 15_000 });
    await expect(page).toHaveURL(/unwatched=1/);
    for (const title of queued) {
      await expect(
        page.locator('.abh-shelf.is-someday .abh-shelf-box').filter({ hasText: title })
      ).toBeVisible();
    }
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-revealed/);
    await expect(modal.locator('.abh-conjure-results .movie-tile')).toHaveCount(0);
    await expect(modal.locator('.abh-conjure-filters .abh-conjure-pill').first()).toBeVisible();
    await expect(modal.locator('.abh-conjure-btn')).toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn')).toBeEnabled();
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-dice')).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click();
    await signOut(page);
  });
});
