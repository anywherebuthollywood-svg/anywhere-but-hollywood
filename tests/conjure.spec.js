const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { PASSWORD, clickFeaturedPoster, expectSignedIn, mobileNav, signIn, signOut } = require('./support/nav');
const { watchMovieReload } = require('./support/journal');

const LOGIN = 'abhconjure';
const LOCK_LOGIN = 'abhconjurelock';
const SUPPORT = '/www/kinsta/public/anywherebuthollywood/tests/support/conjure.php';

async function openConjureFromHeader(page) {
  await page.locator('#abh-conjure-dock .abh-conjure-dock-open').click();
}

async function expectStackHints(progress, { tier, tierKey, teaser }) {
  await expect(progress).toHaveAttribute('aria-label', new RegExp(teaser, 'i'));
  if (tierKey) {
    await expect(progress).toHaveAttribute('data-tier', tierKey);
  }
  const info = progress.locator('.abh-stack-info');
  if (await info.isVisible()) {
    await expect(progress.locator('.abh-stack-tier')).toHaveText(tier);
    await expect(progress).toContainText(teaser);
  }
}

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
    wp('cleanup', { ABH_TEST_LOGIN: LOCK_LOGIN });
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

  async function revealAdvanced(modal) {
    const details = modal.locator('.abh-conjure-advanced');
    if (await details.isVisible()) {
      return details;
    }
    const filters = modal.locator('.abh-conjure-filters-toggle');
    if (await filters.isVisible()) {
      await filters.click();
    }
    return details;
  }

  async function openAdvanced(modal) {
    const details = modal.locator('.abh-conjure-advanced');
    const filters = modal.locator('.abh-conjure-filters-toggle');
    if (!(await details.isVisible()) && (await filters.isVisible())) {
      await filters.click();
    }
    if (!(await details.isVisible())) {
      return;
    }
    if (!(await details.evaluate((el) => el.open))) {
      await details.locator('summary').evaluate((el) => el.click());
    }
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
  }

  async function visibleOrbitCount(modal) {
    return modal.locator('.abh-conjure-filters .abh-conjure-pill').evaluateAll((els) =>
      els.filter((el) => {
        const style = window.getComputedStyle(el);
        return style.visibility !== 'hidden' && style.display !== 'none' && el.getClientRects().length > 0;
      }).length
    );
  }

  async function waitForPills(modal) {
    const pills = modal.locator('.abh-conjure-filters .abh-conjure-pill');
    try {
      await expect(pills.first()).toBeVisible({ timeout: 8_000 });
      return;
    } catch (err) {
      // The fixture's Someday pair is watchable somewhere, but not always on
      // the opening availability (streams here, or the member's own services).
      await openAdvanced(modal);
      const pressed = modal.locator('.abh-conjure-scope-btn[aria-pressed="true"]').first();
      await expect(pressed).toBeVisible();
      await pressed.click();
    }
    await expect(pills.first()).toBeVisible({ timeout: 15_000 });
  }

  async function pickAVibe(modal) {
    const hub = modal.locator('.abh-conjure-btn');
    if (await hub.isEnabled()) return;
    await modal.locator('.abh-conjure-filters .abh-conjure-pill').first().click({ force: true });
    await expect(hub).toBeEnabled();
  }

  async function clickHub(modal) {
    const hub = modal.locator('.abh-conjure-btn');
    await expect(hub).toBeEnabled();
    await hub.evaluate((el) => el.click());
  }

  async function openConjurePoster(tile) {
    const link = tile.locator('a.poster-link');
    await link.evaluate((el) => el.click());
    // A coarse pointer spends the first tap revealing the poster actions.
    const coarse = await tile.evaluate(() => window.matchMedia('(hover: none)').matches || window.matchMedia('(pointer: coarse)').matches);
    if (coarse && !/\/movie\//.test(new URL(tile.page().url()).pathname)) {
      await link.evaluate((el) => el.click());
    }
  }

  async function revealConjureHoverChrome(tile) {
    await expect(tile.locator('.abh-conjure-nextup')).toBeVisible();
    const canHover = await tile.evaluate(() => window.matchMedia('(hover: hover)').matches);
    if (canHover) {
      await tile.hover();
      return;
    }
    if (await tile.evaluate((el) => el.classList.contains('is-poster-peek'))) return;
    await tile.locator('.abh-library-tile-poster').click({
      position: { x: 36, y: 18 },
      noWaitAfter: true,
      force: true,
    });
    await expect(tile).toHaveClass(/is-poster-peek/);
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
    // Movie permalinks are pretty slugs even when post_name is still the TMDB id.
    for (const item of data.items) {
      expect(Number(item.entry_id)).toBeGreaterThan(0);
      expect(String(item.entry_url)).toMatch(/\/movie\/[^/]+\/?$/);
      expect(String(item.avail_html || '')).toMatch(/abh-avail-icon/);
    }

    await signOut(page);
  });

  test('a film shown three times is retired for months', () => {
    const facts = wp('shown-retire', { ABH_POST_IDS: somedayIds().join(',') });

    expect(facts.error).toBeUndefined();
    expect(facts.ok).toBe(true);
    expect(facts.limit).toBe(3);
    expect(facts.ttl).toBeGreaterThanOrEqual(6 * 30 * 24 * 60 * 60);
    expect(facts.after_two.map(Number)).not.toContain(facts.a);
    expect(facts.after_three.map(Number)).toEqual([facts.a]);
    expect(facts.dropped.map(Number)).toEqual([facts.b]);
    expect(facts.after_rest.map(Number)).not.toContain(facts.a);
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
    await expect(page.locator('.abh-shelf-rail-conjure')).toHaveCount(0);
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(await revealAdvanced(modal)).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await modal.locator('.abh-conjure-modal-close').dispatchEvent('click');
    await expect(modal).toBeHidden();

    await signOut(page);
  });

  test('the Someday Stack Conjure wand opens the modal', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    await expect(page.locator('.abh-header-loop-nav .abh-header-conjure-cta')).toHaveCount(0);
    await expect(page.locator('.abh-header-loop-nav .abh-loop-nav-nextup')).toHaveCount(0);
    const headerDock = page.locator('.abh-top-bar-conjure #abh-conjure-dock');
    await expect(headerDock).toBeVisible();
    await headerDock.locator('.abh-conjure-dock-open').click();
    const headerModal = page.locator('#abh-conjure-modal');
    await expect(headerModal).toBeVisible();
    await headerModal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(headerModal).toBeHidden();
    await expect(headerDock).toBeVisible();
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).toBeVisible();
    const lede = modal.locator('.abh-conjure-lede');
    if (await lede.count()) {
      await expect(lede).toContainText(/Pulling from \d[\d,]* movies? you saved to your Someday Stack/);
    }
    await expect(await revealAdvanced(modal)).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-trailer')).toBeHidden();
    const box = await modal.locator('.abh-conjure-modal-card').boundingBox();
    expect(box).toBeTruthy();
    expect(box.height).toBeLessThanOrEqual(720);
    const orbit = modal.locator('.abh-conjure-orbit');
    if (await orbit.isVisible()) {
      const orbitBox = await orbit.boundingBox();
      expect(orbitBox.height).toBeLessThanOrEqual(box.height);
    }
    await modal.locator('.abh-conjure-modal-close').dispatchEvent('click');
    await expect(modal).toBeHidden();
    await signOut(page);
  });

  test('opening Conjure right after a Someday add pre-selects some of that film\'s pills', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    const pills = await modal.locator('.abh-conjure-filters .abh-conjure-pill').evaluateAll((els) =>
      els.map((el) => ({ id: el.getAttribute('data-value') || '', label: (el.textContent || '').trim() })).filter((p) => p.id)
    );
    test.skip(pills.length < 2, 'need orbit pills to hint');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    const hinted = pills.slice(0, Math.min(5, pills.length));
    const pinFilm = seed.someday[0];
    await page.evaluate(({ list, from }) => {
      const n = parseInt(document.querySelector('#abh-conjure-dock').getAttribute('data-stack') || '0', 10) || 0;
      window.abhNoteLibraryCounts(
        { unwatched: n },
        { on_someday: true, watched: false, queued: false, movie_post_id: from, conjure_pills: list }
      );
    }, { list: hinted, from: pinFilm.id });
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    const active = await modal.locator('.abh-conjure-filters .abh-conjure-pill.is-active').evaluateAll((els) =>
      els.map((el) => el.getAttribute('data-value') || '')
    );
    const hintedIds = hinted.map((p) => p.id);
    expect(active.length).toBeGreaterThan(0);
    expect(active.length).toBeLessThanOrEqual(3);
    expect(active.every((id) => hintedIds.includes(id))).toBe(true);
    const hub = modal.locator('.abh-conjure-btn');
    await expect(hub).toBeEnabled();
    await clickHub(modal);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
    await expect(modal.locator('.abh-conjure-results .abh-library-tile-title').first()).toHaveText(pinFilm.title);
    const vibe = modal.locator('.abh-conjure-results .movie-tile').first().locator('.abh-conjure-tile-pills .abh-conjure-pill').first();
    await expect(vibe).toBeVisible();
    const vibeBox = await vibe.boundingBox();
    expect(vibeBox).toBeTruthy();
    expect(vibeBox.height).toBeGreaterThan(12);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await signOut(page);
  });

  test.describe('iPhone result vibes', () => {
    test.use({
      viewport: { width: 390, height: 844 },
      isMobile: true,
      hasTouch: true,
    });

    test('Conjure from names source and availability only', async ({ page }) => {
      await signIn(page, LOGIN, PASSWORD);
      await expectSignedIn(page);
      await page.goto('/');
      await openConjureFromHeader(page);
      const modal = page.locator('#abh-conjure-modal');
      await expect(modal).toBeVisible();
      await waitForPills(modal);
      const status = modal.locator('.abh-conjure-status-primary');
      await expect(status).toHaveText(/^Conjure from .+, /);
      await expect(status).not.toHaveText(/ · /);
      const pill = modal.locator('.abh-conjure-filters .abh-conjure-pill').first();
      const name = (await pill.innerText()).trim();
      if (!(await pill.evaluate((el) => el.classList.contains('is-active')))) {
        await pill.click({ force: true });
      }
      await expect(status).toHaveText(/^Conjure from .+, /);
      if (name) {
        const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        await expect(status).not.toHaveText(new RegExp(escaped));
      }
      await pickAVibe(modal);
      await clickHub(modal);
      await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
      await expect(status).toHaveText(/^\d+ conjured from .+, /);
      if (name) {
        const escaped = name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        await expect(status).not.toHaveText(new RegExp(escaped));
      }
      const statusBox = await status.boundingBox();
      const filtersBox = await modal.locator('.abh-conjure-filters-toggle').boundingBox();
      expect(statusBox).toBeTruthy();
      expect(filtersBox).toBeTruthy();
      expect(statusBox.x + statusBox.width).toBeLessThanOrEqual(filtersBox.x + 2);
      await expect(status).toHaveCSS('text-overflow', 'ellipsis');
      const hubBox = await modal.locator('.abh-conjure-btn').boundingBox();
      const barBox = await modal.locator('.abh-conjure-deskbar').boundingBox();
      expect(hubBox).toBeTruthy();
      expect(barBox).toBeTruthy();
      expect(hubBox.y).toBeGreaterThanOrEqual(barBox.y + barBox.height - 1);
      await modal.locator('.abh-conjure-modal-close').click({ force: true });
      await signOut(page);
    });

    test('filter edits keep the last conjure from line', async ({ page }) => {
      await signIn(page, LOGIN, PASSWORD);
      await expectSignedIn(page);
      await page.goto('/');
      await openConjureFromHeader(page);
      const modal = page.locator('#abh-conjure-modal');
      await expect(modal).toBeVisible();
      await waitForPills(modal);
      await pickAVibe(modal);
      await clickHub(modal);
      await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
      const status = modal.locator('.abh-conjure-status-primary');
      await expect(status).toHaveText(/^\d+ conjured from /);
      const before = (await status.innerText()).trim();
      const filtersBtn = modal.locator('.abh-conjure-filters-toggle');
      await filtersBtn.click();
      await expect(modal.locator('.abh-conjure')).toHaveClass(/is-rail-open/);
      const featured = modal.locator('.abh-conjure-include.abh-conjure-featured');
      if ((await featured.getAttribute('aria-pressed')) === 'true') {
        await featured.click();
      } else {
        await modal.locator('.abh-conjure-include.abh-conjure-stack').click();
      }
      await filtersBtn.click();
      await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-rail-open/);
      await expect(status).toHaveText(before);
      await modal.locator('.abh-conjure-modal-close').click({ force: true });
      await signOut(page);
    });

    test('locked filter tips stay inside the rail', async ({ page }) => {
      await page.setViewportSize({ width: 390, height: 844 });
      await signIn(page, LOGIN, PASSWORD);
      await expectSignedIn(page);
      await page.goto('/');
      await openConjureFromHeader(page);
      const modal = page.locator('#abh-conjure-modal');
      await expect(modal).toBeVisible();
      await waitForPills(modal);
      await modal.locator('.abh-conjure-filters-toggle').click();
      await expect(modal.locator('.abh-conjure')).toHaveClass(/is-rail-open/);
      const row = modal.locator('.abh-conjure-rail .abh-conjure-include').first();
      await row.evaluate((el) => {
        el.setAttribute('data-tip', 'Log 10 films you have seen to include Saw it.');
        el.classList.add('is-disabled', 'is-tip-armed');
      });
      const pos = await row.evaluate((el) => {
        const after = getComputedStyle(el, '::after');
        const rail = el.closest('.abh-conjure-rail').getBoundingClientRect();
        return {
          content: after.content,
          left: after.left,
          right: after.right,
          transform: after.transform,
          maxWidth: after.maxWidth,
          railWidth: rail.width,
          viewport: window.innerWidth,
        };
      });
      expect(pos.content).not.toBe('none');
      expect(pos.left).toBe('0px');
      expect(pos.right).toBe('0px');
      expect(pos.maxWidth).toBe('none');
      expect(pos.railWidth).toBeLessThanOrEqual(pos.viewport);
      await modal.locator('.abh-conjure-modal-close').click({ force: true });
      await signOut(page);
    });

    test('conjure results keep vibe labels readable', async ({ page }) => {
      await signIn(page, LOGIN, PASSWORD);
      await expectSignedIn(page);
      await page.goto('/');
      await openConjureFromHeader(page);
      const modal = page.locator('#abh-conjure-modal');
      await expect(modal).toBeVisible();
      await waitForPills(modal);
      await pickAVibe(modal);
      await clickHub(modal);
      await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
      const tile = modal.locator('.abh-conjure-results .movie-tile').first();
      await expect(tile).toBeVisible();
      const vibe = tile.locator('.abh-conjure-tile-pills .abh-conjure-pill').first();
      await expect(vibe).toBeVisible();
      await expect(vibe).not.toHaveText(/^\s*$/);
      const vibeBox = await vibe.boundingBox();
      expect(vibeBox).toBeTruthy();
      expect(vibeBox.height).toBeGreaterThan(12);
      const vibeName = (await vibe.innerText()).trim();
      await vibe.click();
      await expect(modal.locator('.abh-conjure-status-primary')).toHaveText(
        new RegExp(`^\\d+ conjured from ${vibeName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}$`)
      );
      const filtersBtn = modal.locator('.abh-conjure-filters-toggle');
      const closeBtn = modal.locator('.abh-conjure-modal-close');
      const filtersBefore = await filtersBtn.boundingBox();
      const closeBefore = await closeBtn.boundingBox();
      expect(closeBefore).toBeTruthy();
      expect(closeBefore.x).toBeGreaterThan(filtersBefore.x + filtersBefore.width - 4);
      expect(Math.abs(closeBefore.y - filtersBefore.y)).toBeLessThan(12);
      await filtersBtn.click();
      await expect(modal.locator('.abh-conjure')).toHaveClass(/is-rail-open/);
      await expect(filtersBtn).toHaveAttribute('aria-expanded', 'true');
      await expect(modal.locator('.abh-conjure-status')).toBeHidden();
      await expect(modal.locator('.abh-conjure-rail-label').filter({ hasText: 'Conjure from' })).toBeVisible();
      await expect(tile).toBeVisible();
      const filtersAfter = await filtersBtn.boundingBox();
      expect(Math.abs(filtersAfter.x - filtersBefore.x)).toBeLessThan(8);
      await filtersBtn.click();
      await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-rail-open/);
      await expect(filtersBtn).toHaveAttribute('aria-expanded', 'false');
      await expect(modal.locator('.abh-conjure-nav')).toBeVisible();
      await expect(modal.locator('.abh-conjure-status-primary')).toBeVisible();
      await modal.locator('.abh-conjure-modal-close').click({ force: true });
      await signOut(page);
    });
  });

  test('empty stored keywords refill from TMDB', async () => {
    const refill = wp('empty-keywords-refill');
    expect(refill.ok).toBe(true);
    expect(refill.got.length).toBeGreaterThan(0);
  });

  test('Nobody speaks English stays off films that actually speak English', async ({ page }) => {
    await page.goto('/movie/1013869/');
    await expect(page.locator('.movie-page-title')).toContainText(/Finally Dawn/i);
    await expect(page.locator('.abh-movie-vibes .abh-conjure-pill').filter({ hasText: 'Nobody speaks English' })).toHaveCount(0);
    const vibes = page.locator('.abh-movie-vibes .abh-conjure-pill');
    await expect(vibes.filter({ hasText: 'Rome' })).toHaveCount(1);
    await expect(vibes.filter({ hasText: 'New life somewhere else' })).toHaveCount(1);
  });

  test('Someday on a movie page pre-selects some of that film\'s Conjure pills', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    let hinted = [];
    let filmTitle = '';
    let found = false;
    await page.goto('/');
    const n = await page.locator('.abh-front-featured .abh-home-recent-cell:not(.is-more)').count();
    for (let i = 0; i < Math.min(n, 5); i++) {
      await page.goto('/');
      await clickFeaturedPoster(page.locator('.abh-front-featured .abh-home-recent-cell:not(.is-more)').nth(i));
      await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
      await page.waitForLoadState('domcontentloaded');
      const vibes = page.locator('.abh-movie-vibes .abh-conjure-pill');
      await vibes.first().waitFor({ state: 'attached', timeout: 8_000 }).catch(() => null);
      if ((await vibes.count()) < 1) continue;
      const someday = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true });
      if (await someday.evaluate((el) => el.classList.contains('abh-icon-btn-active'))) continue;
      filmTitle = (await page.locator('h1').first().innerText()).replace(/\s*\(\d{4}\)\s*$/, '').trim();
      hinted = await vibes.evaluateAll((els) =>
        els.map((el) => el.getAttribute('data-mood') || el.getAttribute('data-value') || '').filter(Boolean)
      );
      const reloaded = watchMovieReload(page);
      await someday.click({ force: true });
      await expect(page.locator('.movie-page-hero-journal-shelf')).toContainText(/Someday/i, { timeout: 15_000 });
      await reloaded;
      await page.waitForLoadState('domcontentloaded');
      found = true;
      break;
    }
    test.skip(!found, 'no homepage writeup with vibe pills left off Someday');
    await expect.poll(async () =>
      page.evaluate(() => (window.abhPeekSomedayPills && window.abhPeekSomedayPills().length) || 0)
    ).toBeGreaterThan(0);
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    const active = await modal.locator('.abh-conjure-filters .abh-conjure-pill.is-active').evaluateAll((els) =>
      els.map((el) => el.getAttribute('data-value') || '')
    );
    expect(active.length).toBeGreaterThan(0);
    expect(active.length).toBeLessThanOrEqual(3);
    expect(active.every((id) => hinted.includes(id))).toBe(true);
    const hub = modal.locator('.abh-conjure-btn');
    await expect(hub).toBeEnabled();
    await hub.evaluate((el) => el.click());
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
    await expect(modal.locator('.abh-conjure-results .abh-library-tile-title').first()).toHaveText(filmTitle);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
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

    await clickHub(modal);
    await expect(conjure).toHaveClass(/is-revealed/, { timeout: 15_000 });
    const titles = await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents();
    expect(titles.map((t) => t.trim())).not.toContain(seed.watched.title);

    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(modal).toBeHidden();

    await signOut(page);
  });

  test('a film-page vibe with nothing on Someday still finds catalog films', async ({ page }) => {
    const probe = wp('catalog-vibe');
    test.skip(!probe.ok, probe.reason || 'need two Fistfight catalog films');
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto(probe.url);

    const pill = page.locator('.abh-movie-vibes .abh-conjure-pill').filter({ hasText: probe.label });
    await expect(pill).toBeVisible();
    await pill.click();

    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    const conjure = modal.locator('.abh-conjure');
    await expect(conjure.locator('.abh-conjure-pill').filter({ hasText: probe.label })).toHaveClass(/is-active/);
    await clickHub(modal);
    await expect(conjure).toHaveClass(/is-revealed/, { timeout: 15_000 });
    await expect(modal.locator('.abh-conjure-empty')).toHaveCount(0);
    const titles = (await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents()).map((t) =>
      t.trim()
    );
    expect(titles.length).toBeGreaterThan(0);
    expect(titles).not.toContain(probe.from_title);
    const catalogTile = modal.locator('.abh-conjure-results .movie-tile').first();
    const title = (await catalogTile.locator('.abh-library-tile-title').innerText()).trim();
    const someday = catalogTile.getByRole('button', { name: 'Someday', exact: true });
    await expect(someday).toBeVisible();
    await expect(someday).toBeDisabled();
    const nextUp = catalogTile.getByRole('button', { name: 'Next Up', exact: true });
    await expect(nextUp).toBeVisible();
    await nextUp.click();
    await expect.poll(async () => {
      if (!(await modal.isVisible())) return true;
      const titles = (await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents()).map((t) =>
        t.trim()
      );
      return !titles.includes(title);
    }, { timeout: 15_000 }).toBe(true);

    const nextUpModal = page.locator('#abh-nextup-modal');
    if (await nextUpModal.isVisible()) {
      await page.keyboard.press('Escape');
      await expect(nextUpModal).toBeHidden();
    }
    if (await modal.isVisible()) {
      await modal.locator('.abh-conjure-modal-close').click({ force: true });
    }
    await signOut(page);
  });

  test('desktop Conjure spins the word cloud and blows it apart together', async ({ page }) => {
    test.skip(mobileNav(page), 'phones blow immediately; desk spins and blows together');
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await clickHub(modal);
    const wrap = modal.locator('.abh-conjure');
    await expect(wrap).toHaveClass(/is-casting/);
    await expect(wrap).toHaveClass(/is-blowing/);
    const names = await modal.locator('.abh-conjure-filters .abh-conjure-pills').evaluate((box) => {
      const pills = [...box.querySelectorAll('.abh-conjure-pill')].filter((el) => {
        const style = window.getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden' && el.getClientRects().length > 0;
      });
      const first = pills[0];
      return {
        wrap: getComputedStyle(box).animationName,
        pill: first ? getComputedStyle(first).animationName : '',
        blowX: first ? getComputedStyle(first).getPropertyValue('--abh-blow-x').trim() : '',
      };
    });
    expect(names.wrap).toMatch(/orbit-cast/);
    expect(names.pill).toMatch(/pill-blow-orbit/);
    expect(names.blowX).toMatch(/-?\d+px/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('mobile Conjure blows the word cloud apart instead of spinning it', async ({ page }) => {
    test.skip(!mobileNav(page), 'desktop spins and blows together');
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await clickHub(modal);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-casting/);
    const names = await modal.locator('.abh-conjure-filters .abh-conjure-pills').evaluate((box) => {
      const pills = [...box.querySelectorAll('.abh-conjure-pill')].filter((el) => {
        const style = window.getComputedStyle(el);
        return style.display !== 'none' && style.visibility !== 'hidden' && el.getClientRects().length > 0;
      });
      const first = pills[0];
      return {
        wrap: getComputedStyle(box).animationName,
        pill: first ? getComputedStyle(first).animationName : '',
        blowX: first ? getComputedStyle(first).getPropertyValue('--abh-blow-x').trim() : '',
      };
    });
    expect(names.wrap).not.toMatch(/orbit-cast/);
    expect(names.pill).toMatch(/pill-blow/);
    expect(names.blowX).toMatch(/-?\d+px/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('dice on the cloud rolls a hand and the hub waits for a pick', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    const hub = modal.locator('.abh-conjure-btn');
    const dice = modal.locator('.abh-conjure-random');
    await expect(hub.locator('.abh-conjure-wand')).toBeVisible();
    await expect(dice).toBeVisible();
    if (await hub.isDisabled()) {
      await dice.click();
      await expect(hub).toBeEnabled();
    }
    const diceBox = await dice.boundingBox();
    const hubBox = await hub.boundingBox();
    const pillsBox = await modal.locator('.abh-conjure-pills').boundingBox();
    expect(diceBox).toBeTruthy();
    expect(hubBox).toBeTruthy();
    expect(pillsBox).toBeTruthy();
    expect(diceBox.width).toBeLessThan(hubBox.width);
    expect(diceBox.x).toBeLessThan(hubBox.x);
    expect(diceBox.y).toBeLessThan(hubBox.y);
    expect(diceBox.x).toBeGreaterThan(pillsBox.x - 40);
    await dice.click();
    await expect(hub).toBeEnabled();
    const active = await modal.locator('.abh-conjure-filters .abh-conjure-pill.is-active').count();
    if (active < 1) {
      await expect(dice).toBeVisible();
    } else {
      expect(active).toBeGreaterThan(0);
    }
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('Advanced opens when filters are not the defaults', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await openAdvanced(modal);
    await modal.locator('.abh-conjure-tone-range').evaluate((el) => {
      el.value = '85';
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await expect(modal.locator('.abh-conjure-sliders-reset')).toBeVisible();
    await modal.locator('.abh-conjure-advanced-toggle').evaluate((el) => el.click());
    await expect(modal.locator('.abh-conjure-advanced')).not.toHaveAttribute('open');
    await pickAVibe(modal);
    await clickHub(modal);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
    await clickHub(modal);
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-revealed/);
    await expect(modal.locator('.abh-conjure-advanced')).toHaveJSProperty('open', true);
    await expect(modal.locator('.abh-conjure-tone')).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await page.goto('/');
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-advanced')).toHaveJSProperty('open', true);
    await expect(modal.locator('.abh-conjure-tone-range')).toHaveValue('50');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('Advanced settings survive visiting a result, not an explicit close', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await clickHub(modal);
    const tile = modal.locator('.abh-conjure-results .movie-tile').first();
    await expect(tile).toBeVisible({ timeout: 15_000 });
    await expect(tile.locator('.abh-conjure-nextup')).toHaveCount(1);
    await expect(tile.locator('.abh-conjure-someday')).toHaveCount(1);
    await modal.locator('.abh-conjure-tone-range').evaluate((el) => {
      el.value = '85';
      el.dispatchEvent(new Event('input', { bubbles: true }));
      el.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await openConjurePoster(tile);
    await expect(page).toHaveURL(/\/movie\//, { timeout: 15_000 });
    await page.locator('#abh-conjure-dock .abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/);
    await clickHub(modal);
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-revealed/);
    await expect(modal.locator('.abh-conjure-advanced')).toHaveJSProperty('open', true);
    await expect(modal.locator('.abh-conjure-tone-range')).toHaveValue('85');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('Advanced keeps the full orbit of pills', async ({ page }) => {
    test.skip(mobileNav(page), 'Advanced is a hidden left rail on the compact Conjure modal');
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await modal.evaluate(() => {
      const wrap = document.querySelector('#abh-conjure-modal .abh-conjure');
      const container = wrap && wrap.querySelector('.abh-conjure-pills');
      if (!wrap || !container) return;
      const extras = [
        'Ghost Story', 'Suburban', 'Explosion', 'Musical', 'Revenge Killing',
        'Economic Miracle', 'Transformation', 'Hilarious', 'Indonesia', 'China',
        '16th Century', 'Slasher Horror', 'Phone Call', 'Vegetarian',
        'Boxing after dark', 'Financial Transactions', '17th Century', 'Sect',
        'Single Mother', 'Norse Mythology', 'Anarchic Comedy', 'Wisconsin',
        'California', 'Teen Movie', 'Grotesque', 'Taxi Driver', 'Buffalo',
        'Nobody speaks English', 'Hispanoamerican', 'Mountain', 'Magic',
        'Space Travel', 'Brother Sister', 'Extinction', 'Policeman'
      ];
      extras.forEach((label, i) => {
        if (container.querySelector('[data-value="extra-' + i + '"]')) return;
        const pill = document.createElement('button');
        pill.type = 'button';
        pill.className = 'abh-conjure-pill';
        pill.dataset.value = 'extra-' + i;
        pill.textContent = label;
        container.appendChild(pill);
      });
      if (wrap._abhConjure && wrap._abhConjure.layoutOrbit) wrap._abhConjure.layoutOrbit();
    });
    const details = modal.locator('.abh-conjure-advanced');
    if (await details.evaluate((el) => el.open)) {
      await details.locator('summary').evaluate((el) => el.click());
      await expect(details).toHaveJSProperty('open', false);
    }
    const total = await modal.locator('.abh-conjure-filters .abh-conjure-pill').count();
    expect(total).toBeGreaterThan(20);
    const closedVisible = await visibleOrbitCount(modal);
    expect(closedVisible).toBeGreaterThan(8);
    await openAdvanced(modal);
    await expect.poll(async () => visibleOrbitCount(modal)).toBeGreaterThanOrEqual(
      Math.floor(closedVisible * (mobileNav(page) ? 0.7 : 0.85))
    );
    if (!mobileNav(page)) {
      const rail = await modal.evaluate((root) => {
        const advanced = root.querySelector('.abh-conjure-advanced');
        return {
          advancedPos: advanced ? getComputedStyle(advanced).position : '',
        };
      });
      expect(['relative', 'static']).toContain(rail.advancedPos);
    }
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('conjure result tiles put availability, ellipsis, and Next Up on the poster', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-wand')).toBeVisible();
    await clickHub(modal);
    await expect(modal.locator('.abh-hub-spark').first()).toBeVisible();
    const tile = modal.locator('.abh-conjure-results .movie-tile').first();
    await expect(tile).toBeVisible({ timeout: 15_000 });
    await expect(tile.locator('.abh-conjure-nextup')).toBeVisible();
    await expect(tile.locator('.abh-taste-actions')).toBeVisible();
    await revealConjureHoverChrome(tile);
    await expect(tile.locator('.abh-avail-icon').first()).toBeVisible();
    await expect(tile.locator('.abh-taste-listing-cue')).toBeVisible();
    const posterBox = await tile.locator('.abh-library-tile-poster').boundingBox();
    const availBox = await tile.locator('.abh-taste-avail').boundingBox();
    const cueBox = await tile.locator('.abh-taste-listing-cue').boundingBox();
    const nextBox = await tile.locator('.abh-conjure-nextup').boundingBox();
    expect(availBox.y).toBeGreaterThan(posterBox.y - 1);
    expect(availBox.y + availBox.height).toBeLessThan(posterBox.y + posterBox.height / 2 + (mobileNav(page) ? 4 : 0));
    expect(availBox.x).toBeLessThan(posterBox.x + posterBox.width / 2);
    expect(cueBox.y).toBeGreaterThan(posterBox.y - 1);
    expect(cueBox.x + cueBox.width).toBeGreaterThan(posterBox.x + posterBox.width / 2);
    expect(cueBox.x + cueBox.width).toBeLessThanOrEqual(posterBox.x + posterBox.width + 2);
    const tileBox = await tile.boundingBox();
    expect(nextBox.y).toBeGreaterThanOrEqual(posterBox.y + posterBox.height - 8);
    expect(nextBox.y + nextBox.height).toBeLessThanOrEqual(tileBox.y + tileBox.height + 1);
    if (mobileNav(page)) {
      const cardBox = await modal.locator('.abh-conjure-modal-card').boundingBox();
      expect(posterBox.width).toBeGreaterThan(cardBox.width * 0.5);
    }
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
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
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await clickHub(modal);
    const tiles = modal.locator('.abh-conjure-results .movie-tile');
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    const titles = (await tiles.locator('.abh-library-tile-title').allTextContents()).map((t) => t.trim());
    expect(titles.length).toBeGreaterThan(0);
    await openConjurePoster(tiles.first());
    await expect(page).toHaveURL(/\/movie\//, { timeout: 15_000 });
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).toBeVisible();
    await expect(page.locator('.abh-top-bar-conjure #abh-conjure-dock')).toBeVisible();
    await expect(modal).toBeHidden();
    await expect(page.locator('body')).not.toHaveClass(/abh-conjure-modal-open/);
    await expect(dock).toHaveClass(/is-held/);
    await expect(dock.locator('.abh-conjure-dock-posters')).toHaveCount(0);
    await expect(dock.locator('.abh-conjure-dock-mark')).toBeVisible();
    const layout = await page.evaluate(() => {
      const box = (selector) => {
        const el = document.querySelector(selector);
        const rect = el.getBoundingClientRect();
        return { left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom };
      };
      return {
        dock: box('#abh-conjure-dock'),
        nextup: box('#abh-nextup-dock'),
        loop: box('.abh-top-bar'),
      };
    });
    expect(layout.nextup.right).toBeLessThanOrEqual(layout.dock.left + 8);
    expect(layout.dock.right).toBeLessThanOrEqual(layout.loop.right + 8);
    expect(layout.dock.top).toBeGreaterThanOrEqual(layout.loop.top - 8);
    expect(layout.dock.bottom).toBeLessThanOrEqual(layout.loop.bottom + 8);
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(dock).toBeVisible();
    await expect(modal).toBeVisible();
    await expect(page.locator('body')).toHaveClass(/abh-conjure-modal-open/);
    const back = (await modal.locator('.abh-conjure-results .abh-library-tile-title').allTextContents()).map((t) => t.trim());
    expect(back).toEqual(titles);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await expect(dock).toBeVisible();
    await expect(dock).not.toHaveClass(/is-held/);
    await signOut(page);
  });

  test('queuing a docked film from its page drops it from Conjure results', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await clickHub(modal);
    const tiles = modal.locator('.abh-conjure-results .movie-tile');
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    const titles = (await tiles.locator('.abh-library-tile-title').allTextContents()).map((t) => t.trim());
    const title = titles[0];
    expect(title).toBeTruthy();
    await openConjurePoster(tiles.first());
    await expect(page).toHaveURL(/\/movie\//, { timeout: 15_000 });
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).toBeVisible();
    const nextUp = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Next Up', exact: true });
    await nextUp.click();
    const full = page.locator('#abh-queue-full');
    if (await full.isVisible()) {
      page.once('dialog', (dialog) => dialog.accept());
      await full.locator('.abh-queue-full-pick').first().click();
    }
    await expect(nextUp).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    if (titles.length === 1) {
      await expect(dock).toBeVisible();
      await expect(dock).not.toHaveClass(/is-held/);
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
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('the modal offers availability toggles and already seen', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(await revealAdvanced(modal)).toBeVisible();
    await expect(modal.getByRole('group', { name: 'Viewing availability' })).toBeVisible();
    await expect(modal.getByRole('button', { name: /Featured/ })).toBeVisible();
    await expect(modal.getByRole('button', { name: /Someday Stack/ })).toBeVisible();
    await expect(modal.getByRole('button', { name: /Saw it/ })).toBeVisible();
    await expect(modal.locator('.abh-conjure-seen')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.getByText('Discovery', { exact: true })).toHaveCount(0);
    await openAdvanced(modal);
    const scope = modal.locator('.abh-conjure-scope');
    await expect(scope.getByRole('button', { name: 'My services' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Streams here' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Streams abroad' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Physical media' })).toBeVisible();
    await expect(scope.getByRole('button', { name: 'Buried treasure' })).toBeVisible();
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
    expect(box.width).toBeGreaterThan(80);
    await rail.evaluate((el, targetYear) => {
      const fromEl = el.querySelector('.abh-conjure-year-from');
      const box = el.getBoundingClientRect();
      const inset = 9;
      const minN = Number(fromEl.min);
      const maxN = Number(el.querySelector('.abh-conjure-year-to').max);
      const usable = Math.max(1, box.width - inset * 2);
      const xAt = (year) => box.left + inset + ((year - minN) / (maxN - minN)) * usable;
      const y = box.top + box.height / 2;
      const fire = (type, x, buttons) => {
        el.dispatchEvent(new PointerEvent(type, {
          bubbles: true,
          cancelable: true,
          clientX: x,
          clientY: y,
          pointerId: 1,
          button: 0,
          buttons: buttons
        }));
      };
      fire('pointerdown', xAt(minN) + 3, 1);
      fire('pointermove', xAt(targetYear), 1);
      fire('pointerup', xAt(targetYear), 0);
    }, 1975);
    const fromN = Number(await fromYear.inputValue());
    expect(fromN).toBeGreaterThanOrEqual(1970);
    expect(fromN).toBeLessThanOrEqual(1980);
    await expect(toYear).toHaveValue(yearMax);
    await expect(years.locator('.abh-conjure-year-from-label')).toHaveText(String(fromN));
    const here = scope.getByRole('button', { name: 'Streams here' });
    await expect(here).toHaveAttribute('aria-pressed', 'true');
    await expect(scope.getByRole('button', { name: 'My services' })).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.getByRole('button', { name: 'Streams abroad' })).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.getByRole('button', { name: 'Physical media' })).toHaveAttribute('aria-pressed', 'false');
    await expect(scope.getByRole('button', { name: 'Buried treasure' })).toHaveAttribute('aria-pressed', 'false');
    await here.click();
    await expect(here).toHaveAttribute('aria-pressed', 'true');
    const seen = modal.locator('.abh-conjure-seen');
    const seenLocked = (await seen.getAttribute('aria-disabled')) === 'true';
    if (seenLocked) {
      await expect(seen).toHaveClass(/is-disabled/);
    } else {
      await seen.click();
      await expect(seen).toHaveAttribute('aria-pressed', 'true');
    }
    await expect(reset).toBeVisible();
    await reset.click();
    await expect(slider).toHaveValue('50');
    await expect(scareSlider).toHaveValue('50');
    await expect(fromYear).toHaveValue(yearMin);
    await expect(toYear).toHaveValue(yearMax);
    await expect(years.locator('.abh-conjure-year-from-label')).toHaveText(yearMin);
    await expect(years.locator('.abh-conjure-year-to-label')).toHaveText(yearMax);
    await expect(reset).toBeHidden();
    await expect(here).toHaveAttribute('aria-pressed', 'true');
    await expect(seen).toHaveAttribute('aria-pressed', seenLocked ? 'false' : 'true');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-seen')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-tone-range')).toHaveValue('50');
    await expect(modal.locator('.abh-conjure-scare-range')).toHaveValue('50');
    await expect(modal.locator('.abh-conjure-year-from')).toHaveValue(yearMin);
    await expect(modal.locator('.abh-conjure-year-to')).toHaveValue(yearMax);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('already seen brings Watched films in, and still leaves Next Up out', async ({ page }) => {
    seed = wp('seed');
    if (seed.error) {
      throw new Error(seed.error);
    }
    const padded = wp('pad-seen');
    if (padded.error) {
      throw new Error(padded.error);
    }
    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '20', seen: '1' });
    const ids = data.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b);

    expect(ids).toEqual(expect.arrayContaining([...somedayIds(), seed.watched.id]));
    expect(ids).not.toContain(seed.nextup.id);
    expect(data.total).toBeGreaterThanOrEqual(3);

    await signOut(page);
  });

  test('a watched film pinned from its page answers when already seen is on', async ({ page }) => {
    const padded = wp('pad-seen');
    if (padded.error) {
      throw new Error(padded.error);
    }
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
    seed = wp('seed');
    if (seed.error) {
      throw new Error(seed.error);
    }
    test.skip(!seed.mine, 'no catalog provider to seed from');

    const empty = await openConjure(page);

    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await openAdvanced(modal);
    const mineBtn = modal.locator('.abh-conjure-scope-btn[data-avail="mine"]');
    await expect(mineBtn).toHaveAttribute('aria-disabled', 'true');
    await expect(mineBtn).toHaveClass(/is-disabled/);
    await expect(mineBtn).toHaveAttribute('data-tip', /streaming services/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });

    const saved = wp('stream-svcs', { ABH_SVCS: String(seed.mine.provider_id) });
    expect(saved.ids).toEqual([seed.mine.provider_id]);
    const on = await conjure(page, empty, { limit: '20', avail: 'mine' });
    expect(on.need_services).toBeFalsy();
    const ids = on.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b);
    expect(ids).toEqual([...seed.mine.on].sort((a, b) => a - b));
    expect(on.total).toBe(seed.mine.on.length);
    for (const id of seed.mine.off) {
      expect(ids).not.toContain(id);
    }
    for (const item of on.items) {
      expect(String(item.mine_html || '')).toContain(`data-svc="${seed.mine.provider_id}"`);
    }

    const both = await conjure(page, empty, { limit: '20', avail: 'mine,local' });
    const local = await conjure(page, empty, { limit: '20', avail: 'local' });
    expect(both.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b)).toEqual(
      local.items.map((item) => Number(item.movie_post_id)).sort((a, b) => a - b)
    );

    wp('stream-svcs');
    await signOut(page);
  });

  test('conjure results show chips for the member\'s streaming services', async ({ page }) => {
    test.skip(!seed.mine || !(seed.mine.on || []).length, 'no film on a seeded service');

    const saved = wp('stream-svcs', { ABH_SVCS: String(seed.mine.provider_id) });
    expect(saved.ids).toEqual([seed.mine.provider_id]);

    const endpoint = await openConjure(page);
    const data = await conjure(page, endpoint, { limit: '20', avail: 'mine' });
    expect(data.need_services).toBeFalsy();
    expect(data.items.length).toBeGreaterThan(0);
    for (const item of data.items) {
      expect(String(item.mine_html || '')).toContain(`data-svc="${seed.mine.provider_id}"`);
    }

    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await waitForPills(modal);
    await pickAVibe(modal);
    await openAdvanced(modal);
    const mineBtn = modal.locator('.abh-conjure-scope-btn[data-avail="mine"]');
    if ((await mineBtn.getAttribute('aria-pressed')) !== 'true') {
      await mineBtn.click();
    }
    await expect(mineBtn).toHaveAttribute('aria-pressed', 'true');
    await clickHub(modal);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-revealed/, { timeout: 15_000 });
    await expect(
      modal.locator(`.abh-conjure-results .abh-shelf-mine [data-svc="${seed.mine.provider_id}"]`).first()
    ).toBeVisible();
    await expect(modal.locator('.abh-conjure-results .abh-shelf-mine-name').first()).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });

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
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });

    const saved = wp('stream-svcs', { ABH_SVCS: String(seed.mine.provider_id) });
    expect(saved.ids).toEqual([seed.mine.provider_id]);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'false');
    await openAdvanced(modal);
    await modal.locator('.abh-conjure-scope-btn[data-avail="local"]').click();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });

    wp('stream-svcs');
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="mine"]')).toHaveAttribute('aria-pressed', 'false');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('buried treasure is offered only when that toggle is on', async ({ page }) => {
    seed = wp('seed');
    if (seed.error) {
      throw new Error(seed.error);
    }
    test.skip(!seed.dark, 'no catalog film without a viewing option to seed from');

    const endpoint = await openConjure(page);
    const off = await conjure(page, endpoint, { limit: '20' });
    expect(off.items.map((item) => Number(item.movie_post_id))).not.toContain(seed.dark.id);

    test.skip(!seed.dark.hunt, 'the unwatchable seed is still in its theatrical window');
    const on = await conjure(page, endpoint, { limit: '20', avail: 'hunt' });
    const ids = on.items.map((item) => Number(item.movie_post_id));
    // The stack is padded with other unwatchable catalog films so conjure
    // unlocks; hunt is allowed to bring those too. Watchable Someday films stay
    // out, and the planted buried-treasure film comes in.
    expect(ids).toContain(seed.dark.id);
    expect(on.total).toBeGreaterThanOrEqual(1);
    for (const film of seed.someday) {
      expect(ids).not.toContain(film.id);
    }

    await signOut(page);
  });

  test('queueing a conjure result opens the Next Up modal', async ({ page }) => {
    await signIn(page, LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/library/?unwatched=1');
    await openConjureFromHeader(page);
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await waitForPills(modal);
    await pickAVibe(modal);
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-wand')).toBeVisible();
    await clickHub(modal);
    const tiles = modal.locator('.abh-conjure-results .movie-tile');
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    await expect(tiles.first().locator('.abh-conjure-nextup')).toBeVisible();
    const title = (await tiles.first().locator('.abh-library-tile-title').innerText()).trim();
    const tmdb = await tiles.first().getAttribute('data-tmdb');
    expect(title).toBeTruthy();
    expect(tmdb).toMatch(/^\d+$/);
    await tiles.first().locator('.abh-conjure-nextup').click();
    await expect(modal).toBeHidden({ timeout: 15_000 });
    const nextUp = page.locator('#abh-nextup-modal');
    await expect(nextUp).toBeVisible();
    // hasText(title) also matches sequels that contain the same words
    // ("Godzilla" in "Godzilla vs. Biollante").
    await expect(nextUp.locator(`.abh-shelf-box[data-tmdb="${tmdb}"]`)).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(nextUp).toBeHidden();
    await expect(page.locator('#abh-nextup-dock .abh-nextup-dock-posters img').first()).toBeVisible();
    await openConjureFromHeader(page);
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-revealed/);
    await expect(modal.locator('.abh-conjure-results .movie-tile')).toHaveCount(0);
    await openAdvanced(modal);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn')).toBeEnabled();
    await expect(modal.locator('.abh-conjure-btn .abh-conjure-wand')).toBeVisible();
    await expect(modal.locator('.abh-conjure-random')).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('a thin Someday Stack does not replay a prior desk', async ({ page }) => {
    const thin = wp('thin-seed', { ABH_TEST_LOGIN: LOCK_LOGIN, ABH_STACK: '3' });
    if (thin.error) {
      throw new Error(thin.error);
    }
    expect(thin.stack).toBe(3);
    await signIn(page, LOCK_LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    await page.evaluate(() => {
      const packed = {
        items: [{ tmdb: 603, title: 'Prior desk film', year: '1999', poster: '' }],
        sessionItems: [],
        moods: [],
        avail: [],
        seen: false,
        tone: 50,
        scare: 50,
      };
      sessionStorage.setItem('abh_conjure_desk_v1', JSON.stringify(packed));
      if (window.abhConjureDeskStore && typeof window.abhConjureDeskStore.write === 'function') {
        window.abhConjureDeskStore.write(packed);
      }
    });
    await page.reload();
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).not.toHaveClass(/is-locked/);
    await dock.locator('.abh-conjure-dock-open').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-locked/);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-featured-fill/);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-featured-fill/);
    await expect(modal.locator('.abh-conjure-results')).toBeHidden();
    await expect(modal.getByText('Prior desk film')).toHaveCount(0);
    await expect(modal.locator('.abh-conjure-results .movie-tile')).toHaveCount(0);
    const held = await page.evaluate(() => {
      if (window.abhConjureDeskStore && typeof window.abhConjureDeskStore.read === 'function') {
        return window.abhConjureDeskStore.read();
      }
      try {
        return JSON.parse(sessionStorage.getItem('abh_conjure_desk_v1') || 'null');
      } catch (err) {
        return null;
      }
    });
    expect(held).toBeFalsy();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });

  test('Conjure uses featured tags until ten Someday films', async ({ page }) => {
    const thin = wp('thin-seed', { ABH_TEST_LOGIN: LOCK_LOGIN, ABH_STACK: '3' });
    if (thin.error) {
      throw new Error(thin.error);
    }
    expect(thin.stack).toBe(3);
    await signIn(page, LOCK_LOGIN, PASSWORD);
    await expectSignedIn(page);
    await page.goto('/');
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).toBeVisible();
    await expect(dock).not.toHaveClass(/is-locked/);
    const progress = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
    await expect(progress).toBeVisible();
    await expect(progress.locator('.abh-conjure-stack-progress-count')).toHaveText('3');
    // The header stack chip is the bookmark and the count. The progress ring
    // stays on the fuller stack control.
    await expect(progress.locator('.header-library-invite-stack-mark .abh-library-action-svg')).toBeVisible();
    await expect(progress.locator('.abh-stack-ring')).toHaveCount(0);
    await expectStackHints(progress, {
      tier: 'Explorer',
      tierKey: 'explorer',
      teaser: 'more to your Someday Stack',
    });
    await dock.locator('.abh-conjure-dock-open').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-locked/);
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-featured-fill/);
    await expect(modal.locator('.abh-conjure-featured')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-stack')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-seen')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.getByRole('button', { name: /Featured/ })).toBeVisible();
    await expect(modal.getByRole('button', { name: /Someday Stack/ })).toBeVisible();
    await expect(modal.getByRole('button', { name: /Saw it/ })).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="intl"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="disc"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="hunt"]')).toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-seen')).toHaveAttribute('aria-disabled', 'true');
    await expect(modal.locator('.abh-conjure')).toHaveClass(/is-featured-fill/);
    await expect(modal.locator('.abh-conjure-filters .abh-conjure-pill').first()).toBeVisible({ timeout: 20000 });
    await expect(modal.locator('.abh-conjure-random')).toBeVisible();
    await modal.locator('.abh-conjure-random').click();
    await expect(modal.locator('.abh-conjure-filters .abh-conjure-pill.is-active').first()).toBeVisible();
    await modal.locator('.abh-conjure-featured').click();
    await expect(modal.locator('.abh-conjure-featured')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-filters .abh-conjure-pill')).toHaveCount(0, { timeout: 15_000 });
    await expect(modal.locator('.abh-conjure-locked-note')).toBeHidden();
    await expect(modal.locator('.abh-conjure-locked-preview')).toHaveCount(0);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(progress).toBeVisible();
    await page.evaluate(() => window.abhSyncConjureStack(10));
    await expect(dock).not.toHaveClass(/is-locked/);
    await expect(progress).toBeVisible();
    await expect(progress).toHaveClass(/is-ready/);
    await expect(progress.locator('.abh-conjure-stack-progress-count')).toHaveText('10');
    await expectStackHints(progress, {
      tier: 'Curious',
      tierKey: 'curious',
      teaser: 'more to random',
    });
    await expect(dock.locator('.abh-conjure-spark').first()).toBeVisible();
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-locked/);
    await expect(modal.locator('.abh-conjure')).not.toHaveClass(/is-featured-fill/);
    await expect(modal.locator('.abh-conjure-featured')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-stack')).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-seen')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-locked-note')).toBeHidden();
    await openAdvanced(modal);
    await expect(modal.locator('.abh-conjure-scope')).toBeVisible();
    await expect(modal.locator('.abh-conjure-control[data-feature="streaming"]')).toHaveCount(0);
    await expect(modal.locator('.abh-conjure-control[data-feature="tone"]')).toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-control[data-feature="scare"]')).toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-control[data-feature="years"]')).toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-control[data-feature="tone"]')).toHaveAttribute('data-tip', /Save 30 more films to unlock/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="local"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="intl"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="disc"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="hunt"]')).toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="hunt"]')).toHaveAttribute('data-tip', /Save 20 more films to unlock/);
    await expect(modal.locator('.abh-conjure-btn')).not.toHaveClass(/is-dice/);
    await expect(modal.locator('.abh-conjure-btn')).toHaveAttribute('aria-label', 'Conjure');
    await expect(modal.locator('.abh-conjure-random')).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await page.evaluate(() => window.abhSyncConjureStack(21));
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure-featured')).toHaveAttribute('aria-pressed', 'false');
    await expect(modal.locator('.abh-conjure-stack')).toHaveAttribute('aria-pressed', 'true');
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await page.evaluate(() => window.abhSyncConjureStack(30));
    await expectStackHints(progress, {
      tier: 'Cinephile',
      tierKey: 'cinephile',
      teaser: 'more to date range',
    });
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await openAdvanced(modal);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="hunt"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-control[data-feature="tone"]')).toHaveClass(/locked-control/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await page.evaluate(() => window.abhSyncConjureStack(40));
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await openAdvanced(modal);
    await expect(modal.locator('.abh-conjure-control[data-feature="tone"]')).not.toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-control[data-feature="scare"]')).toHaveClass(/locked-control/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await page.evaluate(() => window.abhSyncConjureStack(50));
    await expectStackHints(progress, {
      tier: 'Cinephile',
      tierKey: 'cinephile',
      teaser: 'more to date range',
    });
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await openAdvanced(modal);
    await expect(modal.locator('.abh-conjure-control[data-feature="tone"]')).not.toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-control[data-feature="scare"]')).not.toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-control[data-feature="years"]')).toHaveClass(/locked-control/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="disc"]')).not.toHaveClass(/abh-conjure-locked/);
    await expect(modal.locator('.abh-conjure-scope-btn[data-avail="hunt"]')).not.toHaveClass(/abh-conjure-locked/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await page.evaluate(() => window.abhSyncConjureStack(60));
    await expectStackHints(progress, {
      tier: 'Connoisseur',
      tierKey: 'connoisseur',
      teaser: 'more to archivist mode',
    });
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(modal).toBeVisible();
    await openAdvanced(modal);
    await expect(modal.locator('.abh-conjure-control[data-feature="years"]')).not.toHaveClass(/locked-control/);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await signOut(page);
  });
});
