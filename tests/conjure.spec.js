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
function wp(action, env = {}) {
  const extra = Object.entries(env).flatMap(([key, value]) => ['-e', `${key}=${value}`]);
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      ...extra,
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

  test.afterEach(() => {
    wp('stream-svcs');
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

  async function waitForPills(modal) {
    const pills = modal.locator('.abh-conjure-filters .abh-conjure-pill');
    try {
      await expect(pills.first()).toBeVisible({ timeout: 8_000 });
      return;
    } catch (err) {
      // The fixture's Someday pair is watchable somewhere, but not always on
      // the opening availability (streams here, or the member's own services).
      const pressed = modal.locator('.abh-conjure-scope-btn[aria-pressed="true"]').first();
      await expect(pressed).toBeVisible();
      await pressed.click();
    }
    await expect(pills.first()).toBeVisible({ timeout: 15_000 });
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

  test('a comedy scores funnier than a war film, and the ends of the slider keep only their own', () => {
    const facts = wp('tone-score');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.comedy_funny).toBeGreaterThan(facts.grave_funny);
    expect(facts.comedy_at_funny).toBe(true);
    expect(facts.comedy_at_serious).toBe(false);
    expect(facts.grave_at_serious).toBe(true);
    expect(facts.grave_at_funny).toBe(false);
    expect(facts.mid_lets_both).toBe(true);
    expect(facts.funny_pool.map(Number)).toEqual([facts.comedy]);
    expect(facts.serious_pool.map(Number)).toEqual([facts.grave]);
    expect(facts.mid_pool.map(Number).sort((a, b) => a - b)).toEqual(
      [facts.comedy, facts.grave].sort((a, b) => a - b)
    );
  });

  test('a horror film scores scarier than a comedy, and the ends of the slider keep only their own', () => {
    const facts = wp('scare-score');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.horror_scary).toBeGreaterThan(facts.calm_scary);
    expect(facts.horror_at_scary).toBe(true);
    expect(facts.horror_at_calm).toBe(false);
    expect(facts.calm_at_calm).toBe(true);
    expect(facts.calm_at_scary).toBe(false);
    expect(facts.mid_lets_both).toBe(true);
  });

  test('a year range keeps films inside it and drops the rest once the thumbs move', () => {
    const facts = wp('year-range');

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.span_min).toBe(1895);
    expect(facts.span_max).toBeGreaterThanOrEqual(2026);
    expect(facts.old_year).toBe(1954);
    expect(facts.new_year).toBe(2024);
    expect(facts.blank_year).toBe(0);
    expect(facts.full_lets_old).toBe(true);
    expect(facts.full_lets_new).toBe(true);
    expect(facts.full_lets_blank).toBe(true);
    expect(facts.fifties_old).toBe(true);
    expect(facts.fifties_new).toBe(false);
    expect(facts.fifties_blank).toBe(false);
    expect(facts.twenties_old).toBe(false);
    expect(facts.twenties_new).toBe(true);
    expect(facts.full_pool.map(Number).sort((a, b) => a - b)).toEqual(
      [facts.old, facts.new, facts.blank].sort((a, b) => a - b)
    );
    expect(facts.fifties_pool.map(Number)).toEqual([facts.old]);
    expect(facts.twenties_pool.map(Number)).toEqual([facts.new]);
  });

  test('a densely tagged film does not flood the vibe orbit', async () => {
    const ids = seed.someday.map((film) => film.id).join(',');
    const got = wp('mood-voice', { ABH_POST_IDS: ids });
    if (got.error) {
      throw new Error(got.error);
    }
    expect(got.cap).toBeGreaterThan(0);
    expect(got.max).toBeLessThanOrEqual(got.cap);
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
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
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
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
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
    await waitForPills(modal);
    if (await modal.locator('.abh-conjure-btn').evaluate((el) => el.classList.contains('is-dice'))) {
      await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click();
    }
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

  test('a film page keeps Conjure docked so the same results can come back', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    // A long-lived Chrome profile already holds a Picks HTML snapshot in
    // sessionStorage. That quota is why the dock worked in incognito and not
    // in the main window: Conjure could not write. Fill the store first so
    // the chip still has to land.
    await page.evaluate(() => {
      const chunk = 'x'.repeat(256 * 1024);
      try {
        sessionStorage.setItem('abh_picks_snap_v33', chunk.repeat(8));
      } catch (err) {}
      for (let i = 0; i < 50; i += 1) {
        try {
          sessionStorage.setItem('abh_junk_' + i, chunk);
        } catch (err) {
          break;
        }
      }
    });
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    if (await modal.locator('.abh-conjure-btn').evaluate((el) => el.classList.contains('is-dice'))) {
      await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click();
    }
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await modal.locator('.abh-conjure-btn').click();
    const tiles = modal.locator('.abh-conjure-results .movie-tile');
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    const titles = (await tiles.locator('.abh-library-tile-title').allTextContents()).map((t) => t.trim());
    expect(titles.length).toBeGreaterThan(0);
    await tiles.first().locator('a.poster-link').click();
    await expect(page).toHaveURL(/\/movie\//, { timeout: 15_000 });
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).toBeVisible();
    await expect(modal).toBeHidden();
    await expect(page.locator('body')).not.toHaveClass(/abh-conjure-modal-open/);
    await expect(dock.locator('.abh-conjure-dock-posters img').first()).toBeVisible();
    const dockBox = await dock.boundingBox();
    const view = page.viewportSize();
    expect(dockBox).toBeTruthy();
    expect(view).toBeTruthy();
    if (view.width <= 720) {
      expect(dockBox.y).toBeGreaterThan(view.height / 2);
    } else {
      expect(dockBox.y).toBeLessThan(view.height / 2);
    }
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(dock).toBeHidden();
    await expect(modal).toBeVisible();
    await expect(page.locator('body')).toHaveClass(/abh-conjure-modal-open/);
    const back = (await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents()).map((t) => t.trim());
    expect(back).toEqual(titles);
    await modal.locator('.abh-conjure-modal-close').click();
    await expect(modal).toBeHidden();
    await expect(dock).toBeHidden();
    await signOut(page);
  });

  test('queuing a docked film from its page drops it from Conjure results', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    if (await modal.locator('.abh-conjure-btn').evaluate((el) => el.classList.contains('is-dice'))) {
      await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click();
    }
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await modal.locator('.abh-conjure-btn').click();
    const tiles = modal.locator('.abh-conjure-results .movie-tile');
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    const titles = (await tiles.locator('.abh-library-tile-title').allTextContents()).map((t) => t.trim());
    const title = titles[0];
    expect(title).toBeTruthy();
    await tiles.first().locator('a.poster-link').click();
    await expect(page).toHaveURL(/\/movie\//, { timeout: 15_000 });
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).toBeVisible();
    const nextUp = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Next Up', exact: true });
    await nextUp.click();
    const full = page.locator('#abh-queue-full');
    if (await full.isVisible()) {
      await full.locator('.abh-queue-full-pick').first().click();
    }
    await expect(nextUp).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    if (titles.length === 1) {
      await expect(dock).toBeHidden();
      await signOut(page);
      return;
    }
    await expect(dock).toBeVisible();
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    const back = (await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents()).map((t) =>
      t.trim()
    );
    expect(back).not.toContain(title);
    expect(back).toEqual(titles.slice(1));
    await modal.locator('.abh-conjure-modal-close').click();
    await signOut(page);
  });

  test('the modal offers availability toggles and already seen', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    const scope = modal.locator('.abh-conjure-scope');
    await expect(scope.getByRole('button', { name: 'My streaming services' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Streams here' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Streams abroad' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Physical media' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Buried treasure' })).toBeVisible();
    await expect(scope.getByText('Include already seen', { exact: true })).toBeVisible();
    const tone = modal.locator('.abh-conjure-tone');
    await expect(tone).toBeVisible();
    await expect(tone.getByText('Serious', { exact: true })).toBeVisible();
    await expect(tone.getByText('Funny', { exact: true })).toBeVisible();
    const slider = tone.locator('.abh-conjure-tone-range');
    await expect(slider).toHaveValue('50');
    const reset = modal.locator('.abh-conjure-sliders-reset');
    await expect(reset).toBeHidden();
    await slider.fill('100');
    await expect(slider).toHaveValue('100');
    await expect(reset).toBeVisible();
    const scare = modal.locator('.abh-conjure-scare');
    await expect(scare).toBeVisible();
    await expect(scare.getByText('Not scary at all', { exact: true })).toBeVisible();
    await expect(scare.getByText('Very scary', { exact: true })).toBeVisible();
    const scareSlider = scare.locator('.abh-conjure-scare-range');
    await expect(scareSlider).toHaveValue('50');
    await scareSlider.fill('100');
    await expect(scareSlider).toHaveValue('100');
    await expect(modal.locator('.abh-conjure-budget')).toHaveCount(0);
    const years = modal.locator('.abh-conjure-years');
    await expect(years).toBeVisible();
    const fromYear = years.locator('.abh-conjure-year-from');
    const toYear = years.locator('.abh-conjure-year-to');
    const yearMin = await fromYear.getAttribute('min');
    const yearMax = await toYear.getAttribute('max');
    expect(yearMin).toBe('1895');
    expect(Number(yearMax)).toBeGreaterThanOrEqual(2026);
    await expect(fromYear).toHaveValue(yearMin);
    await expect(toYear).toHaveValue(yearMax);
    await expect(years.locator('.abh-conjure-year-from-label')).toHaveText(yearMin);
    await expect(years.locator('.abh-conjure-year-to-label')).toHaveText(yearMax);
    const rail = years.locator('.abh-conjure-years-rail');
    const box = await rail.boundingBox();
    expect(box).toBeTruthy();
    const minN = Number(yearMin);
    const maxN = Number(yearMax);
    const y = box.y + box.height / 2;
    const xAt = (year) => box.x + ((year - minN) / (maxN - minN)) * box.width;
    await page.mouse.move(xAt(minN) + 3, y);
    await page.mouse.down();
    await page.mouse.move(xAt(1975), y, { steps: 12 });
    await page.mouse.up();
    const fromN = Number(await fromYear.inputValue());
    expect(fromN).toBeGreaterThanOrEqual(1970);
    expect(fromN).toBeLessThanOrEqual(1980);
    await expect(toYear).toHaveValue(yearMax);
    await expect(years.locator('.abh-conjure-year-from-label')).toHaveText(String(fromN));
    const here = scope.getByRole('button', { name: 'Streams here' });
    await expect(here).toHaveAttribute('aria-pressed', 'true');
    await expect(scope.getByRole('button', { name: 'My streaming services' })).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.getByRole('button', { name: 'Streams abroad' })).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.getByRole('button', { name: 'Physical media' })).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.getByRole('button', { name: 'Buried treasure' })).toHaveAttribute('aria-pressed', 'false');
    await here.click();
    await expect(here).toHaveAttribute('aria-pressed', 'false');
    await scope.locator('.abh-conjure-seen').check();
    await expect(scope.locator('.abh-conjure-seen')).toBeChecked();
    await expect(reset).toBeVisible();
    await reset.click();
    await expect(slider).toHaveValue('50');
    await expect(scareSlider).toHaveValue('50');
    await expect(fromYear).toHaveValue(yearMin);
    await expect(toYear).toHaveValue(yearMax);
    await expect(years.locator('.abh-conjure-year-from-label')).toHaveText(yearMin);
    await expect(years.locator('.abh-conjure-year-to-label')).toHaveText(yearMax);
    await expect(reset).toBeHidden();
    await expect(here).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.locator('.abh-conjure-seen')).toBeChecked();
    await modal.locator('.abh-conjure-modal-close').click();
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-seen')).not.toBeChecked();
    await expect(modal.locator('.abh-conjure-tone-range')).toHaveValue('50');
    await expect(modal.locator('.abh-conjure-scare-range')).toHaveValue('50');
    await expect(modal.locator('.abh-conjure-year-from')).toHaveValue(yearMin);
    await expect(modal.locator('.abh-conjure-year-to')).toHaveValue(yearMax);
    await modal.locator('.abh-conjure-modal-close').click();
    await signOut(page);
  });

  test('already seen brings Watched films in, and still leaves Next Up out', async ({ page }) => {
    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '20', seen: '1' });
    const ids = data.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b);

    expect(data.total).toBe(3);
    expect(ids).toEqual([...somedayIds(), seed.watched.id].sort((a, b) => a - b));
    expect(ids).not.toContain(seed.nextup.id);

    await signOut(page);
  });

  test('a watched film pinned from its page answers when already seen is on', async ({ page }) => {
    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, {
      limit: '4',
      from: String(seed.watched.id),
      seen: '1',
    });

    expect(Number(data.items[0].movie_post_id)).toBe(seed.watched.id);
    const ids = data.items.map((item) => Number(item.movie_post_id));
    expect(ids).not.toContain(seed.nextup.id);
    for (const film of seed.someday) {
      expect(ids).toContain(film.id);
    }

    await signOut(page);
  });

  test('my streaming services keeps the pool to services the member has', async ({ page }) => {
    test.skip(!seed.mine, 'no catalog provider to seed from');

    const empty = await openConjure(page);
    const none = await conjure(page, empty, { limit: '20', avail: 'mine' });
    expect(none.items).toEqual([]);
    expect(none.total).toBe(0);

    const saved = wp('stream-svcs', { ABH_SVCS: String(seed.mine.provider_id) });
    expect(saved.ids).toEqual([seed.mine.provider_id]);
    const on = await conjure(page, empty, { limit: '20', avail: 'mine' });
    const ids = on.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b);
    expect(ids).toEqual([...seed.mine.on].sort((a, b) => a - b));
    expect(on.total).toBe(seed.mine.on.length);
    for (const id of seed.mine.off) {
      expect(ids).not.toContain(id);
    }

    const both = await conjure(page, empty, { limit: '20', avail: 'mine,local' });
    const local = await conjure(page, empty, { limit: '20', avail: 'local' });
    expect(both.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b)).toEqual(
      local.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b)
    );

    wp('stream-svcs');
    await signOut(page);
  });

  test('streams abroad keeps films that only stream abroad', async ({ page }) => {
    test.skip(!(seed.here || []).length && !(seed.abroad || []).length, 'no Someday films with a streaming location to compare');

    const endpoint = await openConjure(page);
    const intl = await conjure(page, endpoint, { limit: '20', avail: 'intl' });
    const ids = intl.items.map((item) => Number(item.movie_post_id));
    for (const id of seed.here || []) {
      expect(ids).not.toContain(id);
    }
    for (const id of seed.abroad || []) {
      expect(ids).toContain(id);
    }
    const local = await conjure(page, endpoint, { limit: '20', avail: 'local' });
    const localIds = local.items.map((item) => Number(item.movie_post_id));
    for (const id of seed.abroad || []) {
      expect(localIds).not.toContain(id);
    }

    await signOut(page);
  });

  test('defaults to my streaming services once the member has some', async ({ page }) => {
    test.skip(!seed.mine, 'no catalog provider to seed from');

    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click();

    const saved = wp('stream-svcs', { ABH_SVCS: String(seed.mine.provider_id) });
    expect(saved.ids).toEqual([seed.mine.provider_id]);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-scope-btn[data-avail="local"]').click();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-scope-btn[data-avail="mine"]').click();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click();
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click();

    wp('stream-svcs');
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click();
    await signOut(page);
  });

  test('buried treasure is offered only when that toggle is on', async ({ page }) => {
    test.skip(!seed.dark, 'no catalog film without a viewing option to seed from');

    const endpoint = await openConjure(page);
    const off = await conjure(page, endpoint, { limit: '20' });
    expect(off.items.map((item) => Number(item.movie_post_id))).not.toContain(seed.dark.id);

    test.skip(!seed.dark.hunt, 'the unwatchable seed is still in its theatrical window');
    const on = await conjure(page, endpoint, { limit: '20', avail: 'hunt' });
    const ids = on.items.map((item) => Number(item.movie_post_id));
    expect(ids).toEqual([seed.dark.id]);
    expect(on.total).toBe(1);

    await signOut(page);
  });

  test('picking conjure results files them on Next Up until the modal is closed', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await page.locator('.abh-shelf.is-someday .abh-shelf-rail-conjure').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    if (await modal.locator('.abh-conjure-btn').evaluate((el) => el.classList.contains('is-dice'))) {
      await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click();
    }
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
      const title = (await live.first().locator('.abh-library-tile-title').innerText()).trim();
      expect(title).toBeTruthy();
      queued.push(title);
      const left = await live.count();
      const tile = modal.locator('.abh-conjure-results .movie-tile').filter({ hasText: title }).first();
      await tile.hover();
      await tile.locator('.abh-conjure-nextup').click({ force: true });
      await expect(modal.locator('.abh-conjure-results .movie-tile').filter({ hasText: title })).toHaveCount(0, {
        timeout: 15_000,
      });
      if (left > 1) {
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
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-btn')).toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn')).toBeEnabled();
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-dice')).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click();
    await signOut(page);
  });
});
