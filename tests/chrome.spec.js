const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { clickFeaturedPoster, expectHeaderShelfLinks, expectLibraryNav, mobileNav, openDrawer, openFirstWriteup, openHeaderSearch, openMyLibrary, openMyStuff, phoneHeader, signIn, tap } = require('./support/nav');
const { inplaceCard, inplaceNoteRow, inplaceWatchRow, journalAddNote, journalAddWatch, saveJournalInplace, startJournalNote, startJournalWatch, watchMovieReload } = require('./support/journal');

const MEMBER = 'abhplay1';

function wp(action, env = {}) {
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
      '/www/kinsta/public/anywherebuthollywood/tests/support/members.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function openWriteup(page, index = 0) {
  await page.goto('/');
  const cell = page.locator('.abh-front-featured .abh-home-recent-cell').nth(index);
  const name = ((await cell.getAttribute('aria-label')) || '').replace(/\s*\(\d{4}\)\s*$/, '').trim();
  const href = await cell.locator('a[href*="/movie/"]').first().getAttribute('href');
  await clickFeaturedPoster(cell);
  try {
    await page.waitForURL(/\/movie\/[^/]+\/?$/, { timeout: 2500 });
  } catch (err) {
    if (!href) {
      throw err;
    }
    await page.goto(href);
  }
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  // The movie page's inline script binds the library controls on DOMContentLoaded,
  // so a click that lands before that is lost. Wait for it before any caller clicks.
  await page.waitForLoadState('domcontentloaded');
  return name;
}

async function addWatched(page) {
  const place = page.locator('.movie-page-hero-journal-place');
  const someday = place.getByRole('button', { name: 'Someday', exact: true });
  if (await someday.count()) {
    const reloaded = watchMovieReload(page);
    await someday.click();
    await expect(place.locator('.movie-page-hero-journal-someday, .abh-taste-someday')).toHaveClass(
      /abh-icon-btn-active/,
      { timeout: 15_000 }
    );
    await reloaded;
  }
  const sheet = await startJournalWatch(page);
  await saveJournalInplace(page, sheet);
  // Every caller here wants the shelf next.
  await page.goto('/library/').catch(async (err) => {
    if (!String(err.message || '').includes('ERR_ABORTED')) throw err;
    await page.waitForLoadState('load').catch(() => {});
    await page.goto('/library/');
  });
}

async function postComment(page, text) {
  wp('release');
  await page.locator('#comment').fill(text);
  await page.getByRole('button', { name: 'Post' }).click();
  await expect(page).not.toHaveURL(/wp-comments-post\.php/);
  await expect(page.locator('.comment-content', { hasText: text })).toBeVisible();
}

test.describe('header chrome as a guest', { tag: '@anonymous' }, () => {
  test('the homepage invite, search, and catalog stay; My Library lives in the drawer', async ({ page }) => {
    await page.goto('/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(page.locator('.abh-header-auth .header-library-invite-signin')).toHaveText('Sign in');
    await expect(page.locator('.abh-header-auth .header-library-invite-action')).toHaveText('Join free');
    await expect(invite.locator('.header-library-invite-signin')).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-action')).toHaveCount(0);
    await expect(invite).not.toHaveClass(/is-logged-in/);
    await expect(page.locator('.iot-menu-left-open')).toHaveCount(0);
    await expect(invite.locator('.abh-browse-nav')).toHaveCount(0);
    await expect(page.locator('.header-account-area .abh-header-signin')).toHaveCount(0);
    await expect(page.locator('.abh-header-search-toggle')).toBeVisible();
    await expect(page.locator('.abh-movie-search input[type="search"]')).toBeHidden();
    await expect(page.getByRole('button', { name: 'Search', exact: true }).first()).toBeVisible();
    await expect(page.locator('.abh-top-bar-conjure #abh-conjure-dock')).toBeVisible();
    await expect(page.locator('.abh-my-stuff')).toHaveCount(0);
    await expect(page.locator('#abh-conjure-dock')).toHaveClass(/is-ready/);
    await expect(page.locator('#abh-conjure-dock .abh-conjure-dock-open')).not.toHaveClass(/abh-login-gate/);
    await page.locator('#abh-conjure-dock .abh-conjure-dock-open').click();
    await expect(page.locator('#abh-conjure-modal')).toBeVisible();
    await expect(page.locator('#abh-login-prompt')).toBeHidden();
    await expect(page.locator('#abh-nextup-dock')).toHaveCount(0);

    if (mobileNav(page)) {
      const dockMin = await page.locator('.header-library-invite-dock').evaluate((el) => getComputedStyle(el).minHeight);
      expect(parseFloat(dockMin)).toBe(0);
    }

    await expectLibraryNav(page, 'login');
  });

  test.describe('iPhone guest header', () => {
    test.use({
      viewport: { width: 390, height: 844 },
      isMobile: true,
      hasTouch: true,
    });

    test('signed-out phone chrome has no Magazinely hamburger', async ({ page }) => {
      await page.goto('/');
      await expect(page.locator('.abh-header-auth .header-library-invite-signin')).toBeVisible();
      await expect(page.locator('.abh-header-auth .header-library-invite-action')).toBeVisible();
      await expect(page.locator('.iot-menu-left-open')).toHaveCount(0);
      await expect(page.locator('#iot-menu-left')).toHaveCount(0);
      await expect(page.locator('.abh-header-search-toggle')).toBeVisible();
    });
  });

  test('Articles sits in the editorial tab row and the homepage editors row uses dummy copy', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('.abh-wordmark-cluster .articles-nav-link')).toHaveCount(0);
    await expect(page.locator('.abh-header-loop-row .abh-header-loop-nav')).toHaveCount(0);
    const articlesDrawer = page.locator('#iot-menu-left a[data-abh-articles="1"]');
    if (await page.locator('.iot-menu-left-open').isVisible()) {
      await expect(articlesDrawer).toHaveText('Articles');
    } else {
      await expect(articlesDrawer).toHaveCount(0);
    }
    const discover = page.locator('.abh-discovery-tabs');
    await expect(discover.locator('a[aria-current="page"]')).toHaveText('Picks');
    await expect(discover.locator('a[href*="/featured"]')).toBeVisible();
    await expect(discover.locator('a[href*="/articles"]')).toHaveText(/Articles/);
    await expect(page.locator('.abh-my-stuff')).toHaveCount(0);
    await expect(page.locator('.abh-front-editors')).toBeVisible();
    await expect(page.locator('.abh-front-editors .article-card')).toHaveCount(3);
    await discover.locator('a[href*="/articles"]').click();
    await expect(page).toHaveURL(/\/articles\/?$/);
    await expect(page.locator('.abh-header-loop-row .abh-header-loop-nav')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-dock .abh-discovery-tabs')).toHaveCount(0);
    await expect(page.locator('#main .abh-discovery-tabs a[href*="/articles"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('.abh-articles-archive-title')).toHaveText('Articles');
    await expect(page.locator('.articles-grid .article-card').first()).toBeVisible();
    await expect(page.locator('.abh-my-catalog')).toHaveCount(0);
    await expect(page.locator('.abh-home-recent-stack')).toHaveCount(0);
    await expect(page.locator('.abh-home-recent-saw')).toHaveCount(0);
    await expect(page.locator('#secondary')).toBeHidden();
    await page.locator('.articles-grid .article-card').first().click();
    await expect(page).toHaveURL(/\/articles\/[^/]+\/?$/);
    await expect(page.locator('.article-body')).toContainText('Dummy copy for layout');
    await expect(page.locator('.abh-header-loop-row .abh-header-loop-nav')).toHaveCount(0);
    wp('ensure');
    await signIn(page, MEMBER);
    await page.goto('/articles/');
    await expect(page.locator('.abh-header-loop-row .abh-header-loop-nav')).toHaveCount(0);
    await expect(page.locator('.abh-library-loop-head .nav-editorial')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-dock .abh-discovery-tabs')).toHaveCount(0);
    const articleTabs = page.locator('#main .abh-discovery-tabs');
    await expect(articleTabs).toBeVisible();
    await expect(articleTabs.locator('a[href*="/articles"]')).toHaveAttribute('aria-current', 'page');
  });

  test('guest Conjure offers featured tags, then asks them to join', async ({ page }) => {
    test.setTimeout(60_000);
    await page.goto('/');
    const dock = page.locator('#abh-conjure-dock');
    await expect(dock).toBeVisible();
    await expect(dock).toHaveClass(/is-ready/);
    await expect(dock.locator('.abh-conjure-dock-open')).not.toHaveClass(/abh-login-gate/);
    await dock.locator('.abh-conjure-dock-open').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(page.locator('#abh-login-prompt')).toBeHidden();
    const conjure = modal.locator('.abh-conjure');
    await expect(conjure).toHaveClass(/is-sample/);
    await expect(conjure).not.toHaveClass(/is-locked/);
    await expect(modal.locator('.abh-conjure-locked-preview')).toBeHidden();
    const featuredSrc = modal.locator('.abh-conjure-include.abh-conjure-featured');
    await expect(featuredSrc).toBeAttached();
    await expect(featuredSrc).toHaveAttribute('aria-pressed', 'true');
    await featuredSrc.dispatchEvent('click');
    await expect(featuredSrc).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-include.abh-conjure-stack')).toHaveAttribute('aria-disabled', 'true');
    await expect(modal.locator('.abh-conjure-include.abh-conjure-seen')).toHaveAttribute('aria-disabled', 'true');
    const streamsHere = modal.locator('.abh-conjure-scope-btn[data-avail="local"]');
    await expect(streamsHere).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-status-primary')).toHaveText('Conjure from Featured, Streams here');
    await streamsHere.dispatchEvent('click');
    await expect(streamsHere).toHaveAttribute('aria-pressed', 'true');
    await expect(modal.locator('.abh-conjure-tone-range')).toBeDisabled();
    await expect(modal.getByText('Join for personalized recs')).toBeVisible();
    const tiles = modal.locator('.abh-conjure-results .movie-tile, .abh-conjure-results a[href*="/movie/"]');
    if ((await tiles.count()) === 0) {
      const pills = modal.locator('.abh-conjure-filters .abh-conjure-pill');
      if (await pills.first().isVisible().catch(() => false)) {
        expect(await pills.count()).toBeGreaterThan(3);
        await pills.first().click();
        await expect(modal.locator('.abh-conjure-status-primary')).toHaveText(
          'Conjure from Featured, Streams here'
        );
      }
      await modal.locator('.abh-conjure-btn').click();
    }
    await expect(tiles.first()).toBeVisible({ timeout: 15_000 });
    const prompt = page.locator('#abh-login-prompt');
    if (!mobileNav(page)) {
      const actions = [
        ['.abh-conjure-someday', 'Save it to your Someday Stack'],
        ['.abh-conjure-nextup', 'Save it to Next up'],
        ['.abh-conjure-saw', 'Mark it as seen'],
        ['.abh-conjure-loved', 'Mark it as loved'],
      ];
      const results = modal.locator('.abh-conjure-results');
      for (const [sel, title] of actions) {
        await results.locator(sel).first().evaluate((el) => el.click());
        await expect(prompt).toBeVisible();
        await expect(prompt.locator('#abh-login-title')).toHaveText(title);
        await prompt.locator('.abh-confirm-close').click();
        await expect(prompt).toBeHidden();
      }
    }
    await expect(prompt).toBeHidden();
    await modal.getByRole('button', { name: 'Join for personalized recs' }).click();
    await expect(prompt).toBeVisible();
    await expect(prompt.locator('#abh-login-title')).toHaveText('Personalized recs');
    await prompt.locator('.abh-confirm-close').click();
    await expect(prompt).toBeHidden();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
  });

  test('the tracked Additional CSS is the stylesheet source', async ({ page }) => {
    await page.goto('/');
    const href = await page.locator('link#abh-custom-css').getAttribute('href');
    expect(href).toBeTruthy();
    expect(href).toContain('/wp-content/mu-plugins/abh/exports/additional-css.css');
    expect(href).not.toContain('/wp-content/uploads/abh-custom.css');
    await expect(page.locator('style#wp-custom-css')).toHaveCount(0);
  });

  test('the site stays dark with no theme toggle', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('.abh-theme-toggle')).toHaveCount(0);
    await expect.poll(async () => page.evaluate(() => document.documentElement.getAttribute('data-abh-theme'))).toBe('dark');
  });

  test('the invite follows a guest onto interior pages and My Library lives in the drawer', async ({ page }) => {
    await page.goto('/about/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(page.locator('.abh-header-auth .header-library-invite-signin')).toHaveText('Sign in');
    await expect(page.locator('.abh-header-auth .header-library-invite-action')).toHaveText('Join free');
    await expect(invite.locator('.header-library-invite-signin')).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-action')).toHaveCount(0);
    await expect(invite).not.toHaveClass(/is-logged-in/);
    await expect(page.locator('.iot-menu-left-open')).toHaveCount(0);
    await expectLibraryNav(page, 'login');
  });

  test('a movie page shows the invite and a non-sticky conversation prompt', async ({ page }) => {
    await openFirstWriteup(page);
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(page.locator('.abh-header-auth .header-library-invite-signin')).toHaveText('Sign in');
    await expect(page.locator('.abh-header-auth .header-library-invite-action')).toHaveText('Join free');
    await expect(invite.locator('.header-library-invite-signin')).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-action')).toHaveCount(0);
    await expectLibraryNav(page, 'login');
    await expect(invite.locator('.abh-browse-nav')).toHaveCount(0);
    const movieNav = page.locator('.abh-movie-loop-head').getByRole('navigation', { name: 'Picks and shelves' });
    await expect(movieNav).toBeVisible();
    await expect(movieNav.locator('.abh-loop-nav-picks')).toBeVisible();
    await expect(movieNav.locator('.abh-loop-nav-featured')).toBeVisible();
    await expect(page.locator('.header-library-invite-stack a')).toHaveClass(/abh-login-gate/);
    await expect(page.locator('.header-library-invite-sawit')).toHaveClass(/abh-login-gate/);
    await expect(page.locator('.header-library-invite-pin')).toHaveClass(/abh-login-gate/);
    await expect(page.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);

    await expect(page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Add to Someday Stack', exact: true })).toBeVisible();
    await expect(page.locator('.movie-page-avail > .abh-justwatch-title')).toContainText('How to see');

    const jump = page.locator('.abh-comment-jump-wrap');
    if (await jump.count()) {
      const position = await jump.evaluate((el) => getComputedStyle(el).position);
      expect(position).not.toBe('sticky');
      expect(position).not.toBe('fixed');
      await expect(page.locator('.abh-comment-jump')).toContainText('Sign in to add to the conversation');
    }
  });

  test('the Featured archive shows the shelves nav', async ({ page }) => {
    await page.goto('/featured/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(page.locator('.abh-header-auth .header-library-invite-signin')).toHaveText('Sign in');
    await expect(invite.locator('.header-library-invite-signin')).toHaveCount(0);
    await expect(invite.locator('.abh-browse-nav')).toHaveCount(0);
    const featuredNav = page.locator('.abh-featured-index').getByRole('navigation', { name: 'Picks and shelves' });
    await expect(featuredNav).toBeVisible();
    await expect(featuredNav.locator('.abh-loop-nav-featured')).toHaveClass(/is-current/);
    await expect(featuredNav.locator('.abh-loop-nav-picks')).toBeVisible();
    await expect(page.locator('.abh-header-nav-row')).toHaveCount(0);
    await expect(featuredNav.locator('.abh-my-stuff')).toHaveCount(0);
    await expect(page.locator('.abh-header-loop-row .abh-my-stuff')).toHaveCount(0);
    await expect(page.locator('h2.abh-front-section-label').first()).toBeVisible();
  });
});

test.describe('header chrome as a member', { tag: '@local' }, () => {
  let socialWas = '0';

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
    socialWas = result.social || '0';
  });

  test.afterAll(() => {
    wp('cleanup', { ABH_SOCIAL_WAS: socialWas });
  });

  test.beforeEach(() => {
    wp('reset');
  });

  test('the Next Up queue has no profile icon; Account lives in My stuff', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toHaveCount(0);
    const stuff = page.locator('.abh-my-stuff').first();
    await stuff.locator('summary').click();
    await expect(stuff.getByRole('link', { name: 'Profile', exact: true })).toBeVisible();
    await expect(stuff.getByRole('link', { name: 'Sign out', exact: true })).toBeVisible();
  });

  test('the editorial card and Picks line up on Featured, Articles, Streaming, and profile', async ({ page }) => {
    await signIn(page, MEMBER);
    const chromeOf = async () => page.evaluate(() => {
      const card = document.querySelector('#primary');
      const picks = document.querySelector('#primary .abh-discovery-tabs a.abh-discovery-tabs__tab');
      if (!card || !picks) return null;
      const c = card.getBoundingClientRect();
      const p = picks.getBoundingClientRect();
      return {
        cardLeft: c.left,
        cardWidth: c.width,
        picksInset: p.left - c.left,
      };
    });
    await page.goto('/');
    const home = await chromeOf();
    expect(home).toBeTruthy();
    for (const path of ['/featured/', '/articles/', '/library/', '/library/?services=1', '/members/abhplay1/']) {
      await page.goto(path);
      const here = await chromeOf();
      expect(here, path).toBeTruthy();
      expect(Math.abs(here.cardLeft - home.cardLeft), `${path} card left`).toBeLessThanOrEqual(2);
      expect(Math.abs(here.cardWidth - home.cardWidth), `${path} card width`).toBeLessThanOrEqual(2);
      expect(Math.abs(here.picksInset - home.picksInset), `${path} Picks inset`).toBeLessThanOrEqual(2);
    }
  });

  test('opening Picks keeps the homepage tapes where they were', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = page.locator('main .abh-shelf.is-home.is-picks');
    const now = shelf.locator('.abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost)').first();
    const nav = page.locator('main > .abh-discovery-tabs');
    await expect(now).toBeVisible();
    const tapeBefore = await now.boundingBox();
    const navBefore = await nav.boundingBox();
    await page.evaluate(() => window.abhOpenPicksModal());
    const modal = page.locator('#abh-picks-modal');
    await expect(modal).toBeVisible({ timeout: 8_000 });
    await expect(modal.locator('.header-account-area')).toBeHidden();
    const tapeAfter = await modal.locator('.abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost)').first().boundingBox();
    const navAfter = await nav.boundingBox();
    expect(tapeBefore).toBeTruthy();
    expect(tapeAfter).toBeTruthy();
    expect(Math.abs(tapeAfter.x - tapeBefore.x)).toBeLessThan(8);
    expect(Math.abs(tapeAfter.y - tapeBefore.y)).toBeLessThan(8);
    expect(Math.abs(tapeAfter.width - tapeBefore.width)).toBeLessThan(8);
    expect(navBefore).toBeTruthy();
    expect(navAfter).toBeTruthy();
    expect(Math.abs(navAfter.x - navBefore.x)).toBeLessThan(8);
    expect(Math.abs(navAfter.y - navBefore.y)).toBeLessThan(8);
    await modal.locator('.abh-picks-modal-close').click({ force: true });
  });

  test('Picks action buttons clear the Featured shelf nav on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 393, height: 852 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = page.locator('main .abh-shelf.is-home.is-picks');
    const actions = shelf.locator('.abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost) > .abh-taste-actions');
    const featuredLabel = page.locator('.abh-front-featured > h2.abh-front-section-label');
    await expect(actions).toBeVisible();
    await expect(featuredLabel).toBeVisible();
    await expect(page.locator('.abh-front-featured .abh-library-loop-nav')).toHaveCount(0);
    const gaps = await page.evaluate(() => {
      const act = document.querySelector(
        'main .abh-shelf.is-home.is-picks .abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost) > .abh-taste-actions'
      );
      const rail = document.querySelector('main .abh-shelf.is-home.is-picks .abh-shelf-home-rail');
      const label = document.querySelector('.abh-front-featured > h2.abh-front-section-label');
      if (!act || !rail || !label) return null;
      const a = act.getBoundingClientRect();
      const r = rail.getBoundingClientRect();
      const n = label.getBoundingClientRect();
      return {
        toFeatured: n.top - a.bottom,
        underActionsInRail: r.bottom - a.bottom,
      };
    });
    expect(gaps).toBeTruthy();
    expect(gaps.toFeatured).toBeGreaterThan(-12);
    // Buttons hang in the bump; the rail should not leave a pocket under them.
    expect(gaps.underActionsInRail).toBeLessThan(8);
  });

  test('the movie poster uses the larger hero size', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const poster = page.locator('.movie-page-hero .poster-hero');
    await expect(poster).toBeVisible();
    const box = await poster.boundingBox();
    expect(box).toBeTruthy();
    if (mobileNav(page)) {
      expect(box.width).toBeGreaterThan(210);
    } else {
      expect(Math.round(box.width)).toBe(240);
      expect(Math.round(box.height)).toBe(360);
    }
  });

  test('journal action icons share the hollow count-icon stroke', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const place = page.locator('.movie-page-hero-journal-place');
    const bookmark = place.getByRole('button', { name: 'Someday', exact: true }).locator('.abh-library-action-svg path').first();
    const eye = place.getByRole('button', { name: 'Saw it', exact: true }).locator('.abh-library-action-svg path').first();
    await expect(bookmark).toHaveAttribute('stroke-width', '1.307');
    await expect(eye).toHaveAttribute('stroke-width', '1.307');
    await expect(bookmark).toHaveAttribute('fill', 'none');
    await expect(eye).toHaveAttribute('fill', 'none');
    const search = page.locator('form.abh-movie-search .abh-movie-search-submit .abh-library-action-svg circle').first();
    await expect(search).toHaveAttribute('stroke-width', '1.307');
    await expect(search).toHaveAttribute('fill', 'none');
  });

  test('Picks journal buttons have room on a phone', async ({ page }) => {
    if (!mobileNav(page)) {
      await page.setViewportSize({ width: 390, height: 844 });
    }
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = page.locator('main .abh-shelf.is-home.is-picks');
    const now = shelf.locator('.abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost)').first();
    const buttons = now.locator('.abh-taste-actions .abh-icon-btn');
    await expect(now).toBeVisible();
    await expect(buttons).toHaveCount(4);
    const rects = [];
    for (const button of await buttons.all()) {
      const box = await button.boundingBox();
      expect(box).toBeTruthy();
      expect(box.width).toBeGreaterThanOrEqual(52);
      expect(box.height).toBeGreaterThanOrEqual(52);
      rects.push(box);
    }
    for (let i = 1; i < rects.length; i += 1) {
      const gap = rects[i].x - (rects[i - 1].x + rects[i - 1].width);
      expect(gap).toBeGreaterThanOrEqual(0);
      expect(gap).toBeLessThan(8);
    }
    const view = page.viewportSize();
    expect(rects[0].x).toBeGreaterThanOrEqual(8);
    expect(rects[rects.length - 1].x + rects[rects.length - 1].width).toBeLessThanOrEqual(view.width - 8);
    const rail = await shelf.locator('.abh-shelf-home-rail').boundingBox();
    const bump = await shelf.locator('.abh-picks-frame-bump:not(.abh-picks-frame-bump-top)').boundingBox();
    const tape = await now.locator('.abh-shelf-box').boundingBox();
    expect(rail).toBeTruthy();
    expect(bump).toBeTruthy();
    expect(tape).toBeTruthy();
    const picksRatio = bump.width / view.width;
    expect(picksRatio).toBeGreaterThan(0.45);
    expect(picksRatio).toBeLessThan(0.72);
    expect(bump.x).toBeGreaterThanOrEqual(rail.x - 2);
    expect(bump.x + bump.width).toBeLessThanOrEqual(rail.x + rail.width + 2);
    const tapeMid = tape.x + tape.width / 2;
    const bumpMid = bump.x + bump.width / 2;
    expect(Math.abs(bumpMid - tapeMid)).toBeLessThan(16);

    const featured = page.locator('.abh-front-featured .abh-home-recent-cell').first();
    await clickFeaturedPoster(featured);
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    await page.waitForLoadState('domcontentloaded');
    const movieBump = await page.locator('.abh-movie-frame-bump').boundingBox();
    expect(movieBump).toBeTruthy();
    expect(Math.abs(picksRatio - movieBump.width / view.width)).toBeLessThan(0.08);

    await page.goto('/');
    await page.evaluate(() => window.abhOpenPicksModal());
    const modal = page.locator('#abh-picks-modal');
    await expect(modal).toBeVisible();
    const modalNow = modal.locator('.abh-shelf-pick.is-picks-now:not(.abh-shelf-picks-ghost)').first();
    const modalButtons = modalNow.locator('.abh-taste-actions .abh-icon-btn');
    await expect(modalButtons).toHaveCount(4);
    const modalFirst = await modalButtons.first().boundingBox();
    const modalLast = await modalButtons.last().boundingBox();
    const modalBump = await modal.locator('.abh-picks-frame-bump:not(.abh-picks-frame-bump-top)').boundingBox();
    expect(modalFirst).toBeTruthy();
    expect(modalLast).toBeTruthy();
    expect(modalBump).toBeTruthy();
    expect(modalFirst.x).toBeGreaterThanOrEqual(8);
    expect(modalLast.x + modalLast.width).toBeLessThanOrEqual(view.width - 8);
    expect(modalBump.width / view.width).toBeLessThan(0.72);
    await modal.locator('.abh-picks-modal-close').click({ force: true });
  });

  test('Featured writeup journal buttons use the movie-page bump', async ({ page }) => {
    if (!mobileNav(page)) {
      await page.setViewportSize({ width: 390, height: 844 });
    }
    await signIn(page, MEMBER);
    await page.goto('/featured/');
    const wrap = page.locator('.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions').first();
    const poster = wrap.locator('.abh-library-tile-poster');
    const buttons = poster.locator('.abh-taste-actions .abh-icon-btn');
    await expect(wrap).toBeVisible();
    await expect(poster.locator('.abh-movie-frame-bump')).toBeVisible();
    await expect(buttons).toHaveCount(4);
    const rects = [];
    for (const button of await buttons.all()) {
      const box = await button.boundingBox();
      expect(box).toBeTruthy();
      expect(box.width).toBeGreaterThanOrEqual(52);
      expect(box.height).toBeGreaterThanOrEqual(52);
      rects.push(box);
    }
    for (let i = 1; i < rects.length; i += 1) {
      const gap = rects[i].x - (rects[i - 1].x + rects[i - 1].width);
      expect(gap).toBeGreaterThanOrEqual(0);
      expect(gap).toBeLessThan(8);
    }
    const view = page.viewportSize();
    const bump = await poster.locator('.abh-movie-frame-bump').boundingBox();
    const media = await poster.locator('.abh-front-writeup-media').boundingBox();
    expect(bump).toBeTruthy();
    expect(media).toBeTruthy();
    expect(bump.width / view.width).toBeGreaterThan(0.45);
    expect(bump.width / view.width).toBeLessThan(0.72);
    expect(Math.abs(bump.x + bump.width / 2 - (media.x + media.width / 2))).toBeLessThan(16);
    expect(rects[0].x).toBeGreaterThanOrEqual(8);
    expect(rects[rects.length - 1].x + rects[rects.length - 1].width).toBeLessThanOrEqual(view.width - 8);
    const article = page.locator('.abh-featured-writeups .abh-front-writeup').first();
    const title = await article.locator('.entry-title').boundingBox();
    expect(title).toBeTruthy();
    expect(title.y).toBeGreaterThan(bump.y + bump.height - 8);
  });

  test('Featured writeup journal buttons stay a hover pill on desktop', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.setViewportSize({ width: 1280, height: 800 });
    await page.goto('/featured/');
    const wrap = page.locator('.abh-featured-writeups .abh-front-writeup-media-wrap.has-hover-actions').first();
    const poster = wrap.locator('.abh-library-tile-poster');
    const actions = poster.locator('.abh-taste-actions');
    await expect(wrap).toBeVisible();
    await expect(poster.locator('.abh-movie-frame-bump')).toBeHidden();
    await poster.hover({ force: true });
    await expect(actions).toBeVisible();
    await expect(actions.locator('.abh-icon-btn')).toHaveCount(4);
    await expect.poll(async () => actions.evaluate((el) => getComputedStyle(el).borderRadius)).toBe('999px');
    const media = await poster.locator('.abh-front-writeup-media').boundingBox();
    const bar = await actions.boundingBox();
    expect(media).toBeTruthy();
    expect(bar).toBeTruthy();
    expect(bar.y).toBeGreaterThan(media.y);
    expect(bar.y + bar.height).toBeLessThan(media.y + media.height + 8);
  });

  test('the masthead carries Conjure in the search bar and the account menu on the shelf header', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite; the collapsed header test covers that layout');
    await signIn(page, MEMBER);
    await page.goto('/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    // Conjure sits on the right of the gold search pill. Account / Sign out
    // live in My stuff, not a masthead profile icon.
    await expect(page.locator('.abh-library-loop-head .header-account-menu')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toHaveCount(0);
    await expect(page.locator('.abh-header-loop-row > .iot-menu-left-open')).toHaveCount(0);
    await expect(page.locator('.header-library-invite .iot-menu-left-open')).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(invite.getByRole('button', { name: 'Picks' })).toHaveCount(0);
    await expect(page.locator('.abh-header-banner')).toHaveCount(0);
    await expect(page.locator('.abh-wordmark')).toHaveAttribute('aria-label', 'Anywhere But Hollywood');
    await expect(page.locator('.abh-wordmark .abh-wordmark-logo')).toBeVisible();
    await expect(page.locator('.header-promo-area')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);
    await expect(page.locator('.abh-discovery-tabs a[aria-current="page"]')).toHaveText('Picks');
    await expect(page.locator('.abh-header-picks-cta')).toHaveCount(0);
    await expect(page.locator('.abh-header-conjure-cta')).toHaveCount(0);
    await page.goto('/library/?treasure=1');
    await expect(page).toHaveURL(/treasure=1/);
    await expect(page).not.toHaveURL(/unwatched=1/);
    await expect(page.locator('.library-shelf-switch .library-shelf-opt.is-current')).toHaveText('Buried treasure');
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('link', { name: 'Streaming', exact: true })).toHaveCount(0);
    await expect(page.getByRole('navigation', { name: 'Picks and shelves' }).getByRole('link', { name: 'Streaming', exact: true })).toHaveCount(0);
    await openMyStuff(page);
    await expect(page.locator('.abh-my-stuff-menu').getByRole('link', { name: /^Streaming/ })).toBeVisible();
    await expect(page.locator('.abh-my-stuff-menu').getByRole('link', { name: 'Pinboard', exact: true })).toHaveCount(0);
    await expect(page.locator('.abh-library-wrap')).toBeVisible();
    await expectHeaderShelfLinks(page);
    const picksOpen = page.locator('[data-abh-open-picks="1"]').first();
    if ((await picksOpen.count()) > 0) {
      await picksOpen.click();
    } else {
      await page.evaluate(() => window.abhOpenPicksModal());
    }
    await expect(page.locator('#abh-picks-modal')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.locator('#abh-picks-modal')).toBeHidden();
    await page.goto('/');
    const rail = page.locator('.abh-shelf.is-home .abh-shelf-home-rail');
    await expect(rail.locator('.abh-shelf-rail-watched')).toHaveCount(0);
    await expect(rail.locator('.abh-shelf-rail-someday')).toHaveCount(0);
    await expect(rail.locator('.abh-shelf-rail-count')).toHaveCount(0);
    await expect(rail.locator('[data-abh-open-picks]')).toHaveCount(0);
    await expect(page.locator('.abh-shelf.is-home')).toHaveClass(/is-picks/);
    await expect(page.locator('.abh-front-picks')).toHaveCount(0);
    await expect(invite.locator('strong')).toHaveCount(0);
    await expect(invite.locator('.abh-browse-nav')).toHaveCount(0);
    await expect(invite.locator('.header-account-menu')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-stack a.abh-conjure-stack-progress')).toBeVisible();
    await expect(page.locator('.header-library-invite-stack .header-library-invite-stack-mark .abh-library-action-svg')).toBeVisible();
    await expect(page.locator('.header-library-invite-stack .abh-stack-ring-count')).toBeVisible();
    await expect(page.locator('.header-library-invite-stack .abh-stack-ring')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-ring-mini')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-stack .abh-stack-info')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-nextup')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar-nextup #abh-nextup-dock')).toHaveCount(1);
    await expect(page.locator('.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-mark')).toBeVisible();
    await expect(page.locator('#abh-conjure-dock .abh-conjure-dock-count')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar-conjure #abh-conjure-dock .abh-conjure-dock-mark .abh-conjure-aperture')).toBeVisible();
    await expect(page.locator('.abh-top-bar-sawit')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-sawit')).toBeVisible();
    await expect(page.locator('.header-library-invite-sawit')).toHaveAttribute('href', /watched=1/);
    await expect(page.locator('.abh-saw-tv-icon')).toBeVisible();
    await expect(page.locator('.header-library-invite-sawit-count')).toBeVisible();
    await expect(page.locator('.header-library-invite-cal')).toBeVisible();
    await expect(page.locator('.header-library-invite-cal')).toHaveAttribute('href', /view=viewings/);
    await expect(page.locator('.header-library-invite-pin')).toBeVisible();
    await expect(page.locator('.header-library-invite-pin')).toHaveAttribute('href', /tab=pinboard/);
    const nextUpDock = page.locator('.abh-top-bar-nextup #abh-nextup-dock');
    await expect(nextUpDock.locator('.abh-nextup-dock-posters > *')).toHaveCount(4);
    await expect(nextUpDock.locator('.abh-nextup-dock-posters')).toBeVisible();
    await expect(nextUpDock.locator('.abh-dock-caption')).toHaveCount(0);
    await expect(page.locator('#abh-conjure-dock .abh-dock-caption')).toHaveCount(0);
    await expect(nextUpDock.locator('.abh-nextup-dock-open')).toHaveAttribute('aria-label', 'Next Up');
    await expect(page.locator('#abh-conjure-dock .abh-conjure-dock-open')).toHaveAttribute('aria-label', /Conjure|Someday Stack/);
    await expect(page.locator('.top-header-wrapper .header-account-menu')).toHaveCount(0);
    await expect(page.locator('.abh-library-loop-head .header-account-menu')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-dock .abh-header-loop-row')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-dock > .header-account-area')).toHaveCount(0);
    await expect(page.locator('.header-library-invite-action')).toHaveCount(0);
    await expect(invite.getByText('Open', { exact: true })).toHaveCount(0);
    await expect(page.locator('.abh-header-search-toggle')).toBeVisible();
    await expect(invite.locator('.abh-movie-search input[type="search"]')).toBeHidden();

    const layout = await page.evaluate(() => {
      const box = (selector) => {
        const el = document.querySelector(selector);
        const rect = el.getBoundingClientRect();
        return { left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom };
      };
      return {
        invite: box('.header-library-invite'),
        search: box('.abh-header-search-toggle'),
        stack: box('.header-library-invite-stack a.abh-conjure-stack-progress'),
        wordmark: box('.abh-wordmark'),
        conjure: box('#abh-conjure-dock .abh-conjure-dock-mark'),
        sawit: box('.header-library-invite-sawit'),
        calendar: box('.header-library-invite-cal'),
        pinboard: box('.header-library-invite-pin'),
        personal: box('.header-library-invite-icons'),
        nextup: box('#abh-nextup-dock'),
        dock: box('.header-library-invite-dock'),
        loop: box('.abh-top-bar'),
        loopInner: box('.abh-header-loop-row'),
        shelf: box('.abh-shelf.is-home'),
        discover: box('.abh-discovery-tabs'),
        stuff: box('.abh-header-loop-row .abh-my-stuff'),
      };
    });
    expect(layout.wordmark.left).toBeGreaterThanOrEqual(layout.loop.left - 4);
    expect(layout.search.left).toBeGreaterThanOrEqual(layout.wordmark.right - 8);
    expect(layout.search.right).toBeLessThanOrEqual(layout.nextup.left + 8);
    expect(layout.nextup.right).toBeLessThanOrEqual(layout.conjure.left + 8);
    expect(layout.conjure.right).toBeLessThanOrEqual(layout.stack.left + 8);
    expect(layout.stack.right).toBeLessThanOrEqual(layout.sawit.left + 8);
    expect(layout.sawit.right).toBeLessThanOrEqual(layout.calendar.left + 8);
    expect(layout.calendar.right).toBeLessThanOrEqual(layout.pinboard.left + 8);
    expect(layout.pinboard.right).toBeLessThanOrEqual(layout.stuff.left + 8);
    expect(layout.sawit.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.sawit.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.calendar.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.calendar.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.pinboard.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.pinboard.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.search.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.search.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.invite.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.invite.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.conjure.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.conjure.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.conjure.left).toBeGreaterThanOrEqual(layout.wordmark.right - 8);
    expect(layout.nextup.left).toBeGreaterThan(layout.search.right - 8);
    expect(layout.nextup.right).toBeLessThanOrEqual(layout.loopInner.right + 8);
    expect(layout.nextup.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.nextup.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    if (!mobileNav(page)) {
      expect(layout.nextup.left).toBeGreaterThanOrEqual(layout.wordmark.right - 4);
      const mid = (layout.loopInner.left + layout.loopInner.right) / 2;
      const clusterMid = (layout.search.left + layout.conjure.right) / 2;
      expect(Math.abs(clusterMid - mid)).toBeLessThan(80);
    }
    await expect(page.locator('.abh-top-bar-end > .abh-top-bar-divider')).toHaveCount(0);
    expect(layout.loop.top).toBeLessThanOrEqual(4);
    expect(layout.loop.left).toBeLessThanOrEqual(4);
    expect(layout.invite.bottom).toBeLessThanOrEqual(layout.shelf.top + 24);
    expect(layout.invite.left).toBeLessThanOrEqual(layout.dock.left + 8);
    expect(layout.invite.right).toBeGreaterThanOrEqual(layout.dock.right - 8);
    expect(layout.stuff.top).toBeGreaterThanOrEqual(layout.loopInner.top - 8);
    expect(layout.stuff.bottom).toBeLessThanOrEqual(layout.loopInner.bottom + 8);
    expect(layout.stuff.right).toBeLessThanOrEqual(layout.loopInner.right + 8);
    expect(layout.stuff.left).toBeGreaterThanOrEqual(layout.pinboard.right - 8);
    expect(layout.personal.left).toBeLessThanOrEqual(layout.stack.left + 4);
    expect(layout.personal.right).toBeGreaterThanOrEqual(layout.stuff.right - 4);
    await expect(page.locator('.abh-header-loop-row .abh-my-stuff')).toHaveCount(1);
    await expect(page.locator('.abh-discovery-tabs .abh-my-stuff')).toHaveCount(0);
    await expect(page.locator('.header-library-invite .abh-my-stuff')).toHaveCount(0);
    if (mobileNav(page)) {
      await expect(page.locator('.abh-header-loop-row > .iot-menu-left-open')).toHaveCount(0);
    } else {
      await openMyStuff(page);
      const stuff = page.locator('.abh-my-stuff-menu');
      await expect(stuff.getByRole('link', { name: /^Streaming/ })).toBeVisible();
      await expect(stuff.getByRole('link', { name: 'Journal', exact: true })).toHaveCount(0);
      await expect(stuff.getByRole('link', { name: 'Sign out', exact: true })).toBeVisible();
      await page.locator('details.abh-my-stuff').first().locator('summary').click();
    }

    await nextUpDock.locator('.abh-nextup-dock-open').click();
    await expect(page.locator('#abh-nextup-modal')).toBeVisible();
    await expect(page.locator('#abh-nextup-modal-title')).toHaveText('Next up');
    const nextUpLayout = await page.evaluate(() => {
      const overlay = document.getElementById('abh-nextup-modal');
      const card = overlay && overlay.querySelector('.abh-nextup-modal-card');
      const tapes = overlay ? Array.from(overlay.querySelectorAll('.abh-shelf-box')) : [];
      if (!overlay || !card) return null;
      const overlayBox = overlay.getBoundingClientRect();
      const cardBox = card.getBoundingClientRect();
      return {
        overlay: overlayBox.height,
        overlayWidth: overlayBox.width,
        card: cardBox.height,
        cardWidth: cardBox.width,
        tapes: tapes.map((el) => {
          const box = el.getBoundingClientRect();
          return { x: box.x, y: box.y, width: box.width, height: box.height };
        }),
      };
    });
    expect(nextUpLayout).toBeTruthy();
    const nextUpWide = ((page.viewportSize() || {}).width || 0) > 720;
    if (nextUpWide) {
      expect(nextUpLayout.cardWidth).toBeLessThanOrEqual(1121);
      expect(nextUpLayout.cardWidth).toBeGreaterThan(nextUpLayout.overlayWidth * 0.6);
      expect(nextUpLayout.card).toBeLessThanOrEqual(nextUpLayout.overlay);
      expect(nextUpLayout.card).toBeGreaterThan(80);
    } else {
      expect(nextUpLayout.cardWidth).toBeGreaterThan(nextUpLayout.overlayWidth - 48);
    }
    nextUpLayout.tapes.forEach((tape) => {
      expect(tape.height).toBeGreaterThan(80);
      expect(tape.height).toBeGreaterThan(tape.width * 0.8);
    });
    if (nextUpLayout.tapes.length >= 2) {
      if (nextUpWide) {
        expect(nextUpLayout.tapes[1].x).toBeGreaterThan(nextUpLayout.tapes[0].x + 40);
        expect(Math.abs(nextUpLayout.tapes[1].y - nextUpLayout.tapes[0].y)).toBeLessThan(48);
      } else {
        expect(nextUpLayout.tapes[1].y).toBeGreaterThan(nextUpLayout.tapes[0].y + nextUpLayout.tapes[0].height - 8);
        expect(Math.abs(nextUpLayout.tapes[1].x - nextUpLayout.tapes[0].x)).toBeLessThan(24);
      }
    } else if (nextUpWide) {
      expect(nextUpLayout.card).toBeLessThan(nextUpLayout.overlay - 24);
    } else {
      // A narrow Next Up card fills the viewport.
      expect(nextUpLayout.card).toBeLessThanOrEqual(nextUpLayout.overlay + 1);
      expect(nextUpLayout.card).toBeGreaterThan(nextUpLayout.overlay - 24);
    }
    await page.keyboard.press('Escape');
    await expect(page.locator('#abh-nextup-modal')).toBeHidden();

    await expect(page.locator('.abh-header-loop-nav .abh-loop-nav-streaming')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar .abh-header-loop-nav .abh-loop-nav-picks')).toHaveCount(0);

    const searchForm = await openHeaderSearch(page);
    const catalog = searchForm.getByRole('button', { name: 'Catalog' });
    const featured = searchForm.getByRole('button', { name: 'Featured' });
    const watched = searchForm.getByRole('button', { name: 'Saw it', exact: true });
    const someday = searchForm.getByRole('button', { name: 'Someday Stack', exact: true });
    await searchForm.locator('.abh-search-mode-menu summary').click();
    await expect(catalog).toBeVisible();
    await expect(featured).toBeVisible();
    await expect(watched).toBeVisible();
    await expect(someday).toBeVisible();
    await expect(searchForm.getByRole('button', { name: 'Library', exact: true })).toHaveCount(0);
    await expect(searchForm.getByRole('button', { name: 'Collection' })).toHaveCount(0);
    // Catalog is the default mode on every page, the homepage included.
    await expect(catalog).toHaveAttribute('aria-pressed', 'true');
    await expect(featured).toHaveAttribute('aria-pressed', 'false');
    await expect(watched).toHaveAttribute('aria-pressed', 'false');
    await expect(someday).toHaveAttribute('aria-pressed', 'false');
    const searchClose = page.locator('.abh-header-search-close');
    if (await searchClose.isVisible().catch(() => false)) {
      await searchClose.click();
    } else {
      await page.keyboard.press('Escape');
    }
    await expectLibraryNav(page);

    // The invite copy is the affordance for this tap on every layout now that
    // neither menu row carries a library hop, so the helper picks it.
    await openMyLibrary(page);
    await expect(page).toHaveURL(/\/library\/?(?:\?|$)/);
  });

  test('the top bar shelf links stay tappable on a phone', async ({ page }) => {
    if (!mobileNav(page)) {
      await page.setViewportSize({ width: 390, height: 844 });
    }
    await signIn(page, MEMBER);
    await page.goto('/library/?tab=pinboard');
    const nav = page.locator('.abh-header-loop-nav');
    const picks = nav.locator('.abh-loop-nav-picks');
    await openMyStuff(page);
    const menu = page.locator('.abh-my-stuff-menu');
    await expect(menu.getByRole('link', { name: /^Someday/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Saw it/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Calendar/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Pinboard/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Someday/ })).toHaveText(/\(\d+\)/);
    await expect(menu.getByRole('link', { name: /^Saw it/ })).toHaveText(/\(\d+\)/);
    await expect(menu.getByRole('link', { name: /^Calendar/ })).toHaveText(/\(\d+\)/);
    await expect(menu.getByRole('link', { name: /^Pinboard/ })).toHaveText(/\(\d+\)/);
    await expect(menu.getByRole('link', { name: /^Streaming/ })).toHaveText(/\(\d+\)/);
    await expect(page.locator('.header-library-invite-stack')).toBeHidden();
    await expect(page.locator('.header-library-invite-sawit-wrap')).toBeHidden();
    await expect(page.locator('.header-library-invite-cal-wrap')).toBeHidden();
    await expect(page.locator('.header-library-invite-pin-wrap')).toBeHidden();
    await expect(menu.getByRole('link', { name: /^Pinboard/ })).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('#abh-library-pinboard-label')).toHaveText('Pinboard');
    await expect(page.locator('.abh-library-loop-head')).toBeVisible();
    await expect(page.locator('.abh-library-loop-head .abh-mystuff-edit')).toHaveText('Edit');
    await expect(page.locator('.abh-library-loop-head [data-abh-share]')).toHaveCount(0);
    await expect(page.locator('.controls-bar')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);
    await expect(nav.locator('a:not(.abh-loop-nav-search)').first()).toHaveClass(/abh-loop-nav-picks/);
    await picks.scrollIntoViewIfNeeded();
    await expect(picks).toBeVisible();
    const streamingLink = menu.getByRole('link', { name: /^Streaming/ });
    const streamingBox = await streamingLink.boundingBox();
    const wordmarkBox = await page.locator('.abh-wordmark').boundingBox();
    expect(streamingBox).toBeTruthy();
    expect(wordmarkBox).toBeTruthy();
    expect(streamingBox.width).toBeGreaterThan(40);
    await menu.getByRole('link', { name: /^Someday/ }).click();
    await expect(page).toHaveURL(/unwatched=1/);
  });

  test('the wordmark letters and silhouette turn gold together on hover', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const wordmark = page.locator('.abh-wordmark');
    const logo = wordmark.locator('.abh-wordmark-logo');
    await expect(wordmark).toBeVisible();
    await expect.poll(async () => wordmark.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(238, 244, 248)');
    await expect.poll(async () => logo.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(238, 244, 248)');
    await wordmark.hover();
    await expect.poll(async () => wordmark.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(244, 193, 90)');
    await expect.poll(async () => logo.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(244, 193, 90)');
  });

  test('the Conjure wheel has no Someday progress ring', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const dock = page.locator('.abh-top-bar-conjure #abh-conjure-dock');
    await expect(dock.locator('.abh-conjure-ring-mini')).toHaveCount(0);
    await expect(dock.locator('.abh-conjure-dock-mark .abh-conjure-aperture')).toBeVisible();
  });

  test('the Someday count sits on the bookmark as a badge and updates', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite; stack tally lives in the loop nav');
    await signIn(page, MEMBER);
    await page.goto('/');
    const stack = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
    const mark = stack.locator('.header-library-invite-stack-mark .abh-library-action-svg');
    const count = stack.locator('.abh-stack-ring-count');
    await expect(stack).toBeVisible();
    await expect(mark).toBeVisible();
    await expect(count).toBeVisible();
    const stackOrder = await page.evaluate(() => {
      const glyph = document.querySelector('.header-library-invite-stack .abh-library-action-svg').getBoundingClientRect();
      const tally = document.querySelector('.header-library-invite-stack .abh-stack-ring-count').getBoundingClientRect();
      return { countTop: tally.top, glyphTop: glyph.top, countRight: tally.right, glyphRight: glyph.right };
    });
    expect(stackOrder.countTop).toBeLessThan(stackOrder.glyphTop + 4);
    expect(stackOrder.countRight).toBeGreaterThan(stackOrder.glyphRight - 4);
    for (const n of [1234, 12345]) {
      await page.evaluate((next) => window.abhSyncConjureStack(next), n);
      await expect(count).toHaveText(String(n));
      await expect(count).toHaveAttribute('data-digits', String(String(n).length));
    }
  });

  test('the Saw it count sits on the eye as a badge', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite; stack tally lives in the loop nav');
    await signIn(page, MEMBER);
    await page.goto('/');
    const saw = page.locator('.header-library-invite-sawit-wrap .header-library-invite-sawit');
    const count = saw.locator('.header-library-invite-sawit-count');
    const icon = saw.locator('.abh-saw-tv-icon');
    await expect(saw).toBeVisible();
    await expect(count).toBeVisible();
    await expect(icon).toBeVisible();
    const order = await page.evaluate(() => {
      const box = (el) => el.getBoundingClientRect();
      const stackCount = box(document.querySelector('.header-library-invite-stack .abh-stack-ring-count'));
      const stackGlyph = box(document.querySelector('.header-library-invite-stack .abh-library-action-svg'));
      const sawCount = box(document.querySelector('.header-library-invite-sawit-count'));
      const sawIcon = box(document.querySelector('.header-library-invite-sawit .abh-saw-tv-icon'));
      return {
        stackCountTop: stackCount.top,
        stackGlyphTop: stackGlyph.top,
        sawCountTop: sawCount.top,
        sawIconTop: sawIcon.top,
        stackCountRight: stackCount.right,
        stackGlyphRight: stackGlyph.right,
        sawCountRight: sawCount.right,
        sawIconRight: sawIcon.right,
      };
    });
    expect(order.stackCountTop).toBeLessThan(order.stackGlyphTop + 4);
    expect(order.sawCountTop).toBeLessThan(order.sawIconTop + 4);
    expect(order.stackCountRight).toBeGreaterThan(order.stackGlyphRight - 4);
    expect(order.sawCountRight).toBeGreaterThan(order.sawIconRight - 4);
  });

  test('the phone header collapses search and keeps the Next Up preview', async ({ page }) => {
    await page.setViewportSize({ width: 393, height: 852 });
    await signIn(page, MEMBER);
    await page.goto('/');
    await expect(page.locator('.abh-top-bar')).toBeVisible();
    await expect(page.locator('.abh-header-search-toggle')).toBeVisible();
    await expect(page.locator('.header-library-invite form.abh-movie-search')).toBeHidden();
    await expect(page.locator('.abh-nextup-dock-compact')).toBeHidden();
    await expect(page.locator('.abh-nextup-dock-strip')).toBeVisible();
    await expect(page.locator('.abh-top-bar-conjure #abh-conjure-dock')).toBeVisible();
    const noOverlap = await page.evaluate(() => {
      const box = (sel) => {
        const el = document.querySelector(sel);
        return el ? el.getBoundingClientRect() : null;
      };
      const hit = (a, b) => a && b && !(a.right <= b.left + 1 || a.left >= b.right - 1 || a.bottom <= b.top + 1 || a.top >= b.bottom - 1);
      const mark = box('.abh-wordmark');
      const search = box('.abh-header-search-toggle');
      const nextup = box('.abh-nextup-dock-strip');
      const conjure = box('.abh-top-bar-conjure #abh-conjure-dock');
      const icons = box('.header-library-invite-icons');
      const row = box('.abh-header-loop-row');
      const mid = box('.abh-header-mid');
      return {
        markSearch: hit(mark, search),
        searchNext: hit(search, nextup),
        nextConjure: hit(nextup, conjure),
        conjureIcons: hit(conjure, icons),
        overflow: !!(icons && row && icons.right > row.right + 2),
        midOffset: mid && row ? Math.abs((mid.left + mid.right) / 2 - (row.left + row.right) / 2) : 999,
      };
    });
    expect(noOverlap.markSearch).toBe(false);
    expect(noOverlap.searchNext).toBe(false);
    expect(noOverlap.nextConjure).toBe(false);
    expect(noOverlap.conjureIcons).toBe(false);
    expect(noOverlap.overflow).toBe(false);
    expect(noOverlap.midOffset).toBeLessThan(16);
    const sizes = await page.evaluate(() => {
      const logo = document.querySelector('.abh-wordmark-logo');
      const row = document.querySelector('.abh-header-loop-row');
      const nextup = document.querySelector('.abh-nextup-dock-strip');
      if (!logo || !row || !nextup) return null;
      const logoBox = logo.getBoundingClientRect();
      const rowBox = row.getBoundingClientRect();
      const nextBox = nextup.getBoundingClientRect();
      return { logoH: logoBox.height, rowH: rowBox.height, nextH: nextBox.height };
    });
    expect(sizes).toBeTruthy();
    expect(sizes.logoH).toBeGreaterThanOrEqual(35);
    expect(sizes.logoH).toBeLessThanOrEqual(37);
    expect(sizes.logoH).toBeLessThanOrEqual(sizes.nextH + 1);
    await expect(page.locator('.header-library-invite-stack')).toBeHidden();
    await expect(page.locator('.header-library-invite-sawit-wrap')).toBeHidden();
    await expect(page.locator('.abh-header-loop-row .abh-my-stuff')).toBeVisible();
    await expect(page.locator('.abh-my-stuff-label')).toHaveCount(0);
    await page.locator('details.abh-my-stuff').first().locator('summary').click();
    const menu = page.locator('.abh-my-stuff-menu');
    await expect(menu.getByRole('link', { name: /^Someday/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Saw it/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Calendar/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: /^Pinboard/ })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Profile', exact: true })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Sign out', exact: true })).toBeVisible();
    await expect(menu.locator('a').last()).toHaveText('Sign out');
    await expect(menu.locator('a[data-abh-signout="1"]')).toHaveAttribute('href', /action=logout/);
    await page.locator('details.abh-my-stuff').first().locator('summary').click();
    await page.locator('.abh-header-search-toggle').click();
    await expect(page.locator('body')).toHaveClass(/is-abh-header-search/);
    const searchClose = page.locator('.abh-movie-search-close');
    if (await searchClose.isVisible().catch(() => false)) {
      await searchClose.click();
    } else {
      await page.keyboard.press('Escape');
    }
    await page.locator('.abh-nextup-dock-strip').click();
    await expect(page.locator('#abh-nextup-modal')).toBeVisible();
  });

  test('the phone header has no hamburger and no profile icon', async ({ page }) => {
    await page.setViewportSize({ width: 393, height: 852 });
    await signIn(page, MEMBER);
    await page.goto('/');
    await expect(page.locator('.abh-header-loop-row > .iot-menu-left-open')).toHaveCount(0);
    await expect(page.locator('.header-library-invite .iot-menu-left-open')).toHaveCount(0);
    await expect(page.locator('.abh-header-start .abh-wordmark, .abh-header-loop-row .abh-wordmark').first()).toBeVisible();
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toBeHidden();
    await openFirstWriteup(page);
    const head = page.locator('.abh-movie-loop-head').first();
    await expect(head).toBeVisible();
    await expect(head.locator('.header-account-menu')).toBeHidden();
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toBeHidden();
    await openMyStuff(page);
    await expect(page.locator('.abh-my-stuff-menu').getByRole('link', { name: /^Calendar/ })).toBeVisible();
    await expect(page.locator('.abh-my-stuff-menu').getByRole('link', { name: /^Streaming/ })).toBeVisible();
  });

  test('the Saw it icon is gold on hover and on the Saw it list', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite');
    await signIn(page, MEMBER);
    await page.goto('/');
    const saw = page.locator('.header-library-invite-sawit-wrap .header-library-invite-sawit');
    const icon = saw.locator('.abh-saw-tv-icon');
    const eye = saw.locator('.abh-saw-tv-eye-open path').first();
    await expect(saw).toBeVisible();
    await expect(saw).not.toHaveClass(/is-current/);
    await expect.poll(async () => icon.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(232, 239, 244)');
    await saw.hover();
    await expect.poll(async () => icon.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(232, 239, 244)');
    await expect.poll(async () => eye.evaluate((el) => getComputedStyle(el).stroke)).toBe('rgb(244, 193, 90)');
    await page.goto('/library/?watched=1');
    const onPage = page.locator('.header-library-invite-sawit-wrap .header-library-invite-sawit');
    await expect(onPage).toHaveClass(/is-current/);
    await expect(onPage).toHaveAttribute('aria-current', 'page');
    await expect.poll(async () =>
      onPage.locator('.abh-saw-tv-icon').evaluate((el) => getComputedStyle(el).color)
    ).toBe('rgb(232, 239, 244)');
    await expect.poll(async () =>
      onPage.locator('.abh-saw-tv-eye-open path').first().evaluate((el) => getComputedStyle(el).stroke)
    ).toBe('rgb(244, 193, 90)');
  });

  test('the stack ring count stays on a muted chip at rest and on hover', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite');
    await signIn(page, MEMBER);
    await page.goto('/');
    const stack = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
    const count = stack.locator('.abh-stack-ring-count');
    const bookmark = stack.locator('.header-library-invite-stack-mark .abh-library-action-svg');
    await expect(stack).toBeVisible();
    await expect(stack).not.toHaveClass(/is-current/);
    await expect.poll(async () => count.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(232, 239, 244)');
    await expect.poll(async () => count.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(42, 58, 74)');
    await expect.poll(async () => bookmark.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(232, 239, 244)');
    await stack.hover();
    await expect.poll(async () => count.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(232, 239, 244)');
    await expect.poll(async () => count.evaluate((el) => getComputedStyle(el).backgroundColor)).toBe('rgb(42, 58, 74)');
    await expect.poll(async () => bookmark.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(244, 193, 90)');
    await page.goto('/library/?unwatched=1');
    const onPage = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
    await expect(onPage).toHaveClass(/is-current/);
    await expect(onPage).toHaveAttribute('aria-current', 'page');
    await expect.poll(async () =>
      onPage.locator('.abh-stack-ring-count').evaluate((el) => getComputedStyle(el).color)
    ).toBe('rgb(232, 239, 244)');
    await expect.poll(async () =>
      onPage.locator('.header-library-invite-stack-mark .abh-library-action-svg').evaluate((el) => getComputedStyle(el).color)
    ).toBe('rgb(244, 193, 90)');
  });

  test('the Conjure reel sparkles on its automatic glance', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const dock = page.locator('.abh-top-bar-conjure #abh-conjure-dock');
    await expect(dock.locator('.abh-conjure-aperture')).toBeVisible();
    await page.evaluate(() => window.abhPreviewConjureGlance && window.abhPreviewConjureGlance());
    await expect(dock.locator('.abh-conjure-spark').first()).toBeVisible();
    await expect(dock).not.toHaveClass(/is-pop/);
  });

  test('clicking Conjure sparkles the mark', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const dock = page.locator('.abh-top-bar-conjure #abh-conjure-dock');
    await expect(dock.locator('.abh-conjure-dock-mark')).toBeVisible();
    await expect(dock.locator('.abh-conjure-aperture')).toBeVisible();
    await dock.locator('.abh-conjure-dock-open').click();
    await expect(dock).toHaveClass(/is-pop/);
    await expect(dock.locator('.abh-conjure-spark').first()).toBeVisible();
  });

  test('adding to the Someday Stack updates the Conjure stack count', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const dock = page.locator('.abh-top-bar-conjure #abh-conjure-dock');
    await expect(dock).toBeVisible();
    await expect(dock.locator('.abh-conjure-dock-mark .abh-conjure-aperture')).toBeVisible();
    const n = Number(await dock.getAttribute('data-stack')) || 0;
    await page.evaluate((next) => window.abhSyncConjureStack(next), n + 1);
    await expect(dock).toHaveAttribute('data-stack', String(n + 1));
    await expect(dock.locator('.abh-conjure-spark')).toHaveCount(0);
  });

  test('adding a watched film blinks the Watched eye', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite');
    await signIn(page, MEMBER);
    await page.goto('/');
    const saw = page.locator('.header-library-invite-sawit-wrap .header-library-invite-sawit');
    await expect(saw.locator('.abh-saw-tv-eye-open')).toBeVisible();
    await expect(saw.locator('.abh-saw-tv-eye-shut')).toBeAttached();
    const n = Number(await saw.getAttribute('data-count')) || 0;
    await page.evaluate((next) => window.abhNoteLibraryCounts({ watched: next }), n + 1);
    await expect(saw.locator('.abh-saw-tv-icon')).toHaveClass(/is-blink/);
    await expect(saw).toHaveClass(/is-pop/);
    await expect(saw.locator('.header-library-invite-sawit-count')).toHaveClass(/is-bump/);
    await expect(saw.locator('.header-library-invite-sawit-count')).toHaveText(String(n + 1));
  });

  test('calendar and pinboard header counts update live', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite');
    await signIn(page, MEMBER);
    await page.goto('/');
    const cal = page.locator('.header-library-invite-cal');
    const pin = page.locator('.header-library-invite-pin');
    await expect(cal).toBeVisible();
    await expect(pin).toBeVisible();
    const nCal = Number(await cal.getAttribute('data-count')) || 0;
    const nPin = Number(await pin.getAttribute('data-count')) || 0;
    await page.evaluate((next) => window.abhNoteLibraryCounts({ calendar: next }), nCal + 1);
    await expect(cal).toHaveAttribute('data-count', String(nCal + 1));
    await expect(cal.locator('.header-library-invite-icon-count')).toHaveText(String(nCal + 1));
    await expect(cal.locator('.header-library-invite-icon-count')).toHaveClass(/is-bump/);
    await page.evaluate((next) => window.abhNoteLibraryCounts({ pinboard: next }), nPin + 1);
    await expect(pin).toHaveAttribute('data-count', String(nPin + 1));
    await expect(pin.locator('.header-library-invite-icon-count')).toHaveText(String(nPin + 1));
  });

  test('the Next Up TV preview golds on hover', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const dock = page.locator('.abh-top-bar-nextup #abh-nextup-dock');
    await expect(dock).toBeVisible();
    const preview = await page.evaluate(() => {
      const els = [...document.querySelectorAll('.abh-top-bar-nextup .abh-nextup-dock-posters > *')];
      const boxes = els.map((el) => el.getBoundingClientRect());
      const empty = document.querySelector('.abh-top-bar-nextup .abh-nextup-dock-slot.is-empty');
      return {
        n: els.length,
        gaps: boxes.slice(1).map((box, i) => box.left - boxes[i].right),
        emptyBorder: empty ? getComputedStyle(empty).borderTopColor : null,
      };
    });
    expect(preview.n).toBe(4);
    expect(preview.gaps.every((gap) => gap >= 2)).toBeTruthy();
    if (preview.emptyBorder) {
      expect(preview.emptyBorder).toBe('rgb(102, 119, 136)');
    }
    const filled = dock.locator('.abh-nextup-dock-posters img').first();
    if (await filled.count()) {
      await expect(filled).toHaveCSS('border-top-color', 'rgb(102, 119, 136)');
    }
    await dock.hover();
    await expect(dock.locator('.abh-nextup-dock-posters')).toHaveCSS('outline-style', 'none');
    const empty = dock.locator('.abh-nextup-dock-slot.is-empty').first();
    if (await empty.count()) {
      await expect(empty).toHaveCSS('border-top-color', 'rgb(244, 193, 90)');
      await expect(empty).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    }
  });

  test('the Next Up control is a play mark with a plus', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const glyph = page.locator('.abh-shelf.is-picks .abh-shelf-pick.is-picks-now .abh-mystuff-queue .abh-queue-svg').first();
    await expect(glyph).toBeAttached();
    await expect(glyph.locator('.abh-icon-play')).toBeAttached();
    await expect(glyph.locator('.abh-queue-plus')).toBeAttached();
    await expect(glyph.locator('.abh-tv-screen')).toHaveCount(0);
    await expect(glyph.locator('polygon')).toHaveCount(0);
  });

  test('adding a Next Up film pulses the preview cards', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const dock = page.locator('.abh-top-bar-nextup #abh-nextup-dock');
    await expect(dock).toBeVisible();
    await page.evaluate(() => {
      const el = document.getElementById('abh-nextup-dock');
      if (!el) return;
      const n = el.querySelectorAll('.abh-nextup-dock-posters img').length;
      el.setAttribute('data-count', String(Math.max(-1, n - 1)));
      if (window.abhPaintNextUpDock) window.abhPaintNextUpDock();
    });
    await expect(dock).toHaveClass(/is-pop/);
    const cards = dock.locator('.abh-nextup-dock-posters img');
    if ((await cards.count()) > 0) {
      await expect(cards.last()).toHaveClass(/is-pulse/);
    }
  });

  test('Someday on a movie page does not spin the Conjure mark', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page);
    const dock = page.locator('.abh-top-bar-conjure #abh-conjure-dock');
    await expect(dock).toBeVisible();
    const someday = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true });
    await someday.click();
    await expect(page.locator('.movie-page-hero-journal-shelf')).toContainText(/Someday/i, { timeout: 15_000 });
    await expect(dock).not.toHaveClass(/is-pop/);
    await expect(dock.locator('.abh-conjure-spark')).toHaveCount(0);
  });

  test('Someday on a movie page pre-selects some of that film\'s Conjure pills', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page);
    const progress = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
    const lockHint = (await progress.getAttribute('aria-label')) || '';
    test.skip(/more to your Someday Stack/i.test(lockHint), 'Conjure still draws from featured for this member');
    const vibes = page.locator('.abh-movie-vibes .abh-conjure-pill');
    test.skip((await vibes.count()) < 1, 'this writeup has no vibe pills');
    const hinted = await vibes.evaluateAll((els) =>
      els.map((el) => el.getAttribute('data-mood') || el.getAttribute('data-value') || '').filter(Boolean)
    );
    const someday = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true });
    test.skip(await someday.evaluate((el) => el.classList.contains('abh-icon-btn-active')), 'already on Someday');
    await someday.click();
    await expect(page.locator('.movie-page-hero-journal-shelf')).toContainText(/Someday/i, { timeout: 15_000 });
    await expect.poll(async () =>
      page.evaluate(() => (window.abhPeekSomedayPills && window.abhPeekSomedayPills().length) || 0)
    ).toBeGreaterThan(0);
    await page.locator('#abh-conjure-dock .abh-conjure-dock-open').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    const activePills = modal.locator('.abh-conjure-filters .abh-conjure-pill.is-active');
    await expect(activePills.first()).toBeVisible({ timeout: 15_000 });
    const active = await activePills.evaluateAll((els) =>
      els.map((el) => el.getAttribute('data-value') || '')
    );
    expect(active.length).toBeGreaterThan(0);
    expect(active.length).toBeLessThanOrEqual(3);
    expect(active.every((id) => hinted.includes(id))).toBe(true);
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
  });

  test('an open header dropdown closes when the click lands outside it', async ({ page }) => {
    test.skip(mobileNav(page), 'the browse and account menus are desktop-only; the drawer owns those links on phones');
    await signIn(page, MEMBER);
    await page.goto('/');
    // The search field is outside every header dropdown but is a safe click:
    // it only focuses the field, so the assertions below see the menus alone.
    const outside = page.locator('.abh-header-start .abh-wordmark').first();
    const dropdowns = [
      page.locator('details.abh-my-stuff').first(),
      page.locator('.header-library-invite .abh-search-mode-menu'),
    ];
    for (const dropdown of dropdowns) {
      if (!(await dropdown.locator('summary').isVisible())) {
        continue;
      }
      await dropdown.locator('summary').click();
      await expect(dropdown).toHaveJSProperty('open', true);
      await outside.click();
      await expect(dropdown).toHaveJSProperty('open', false);
    }
  });

  test('Featured scopes the header search to the front-page writeups', async ({ page }) => {
    test.skip(phoneHeader(page), 'phone overlay hides the search-mode sheet');
    await signIn(page, MEMBER);
    await page.goto('/');
    const firstTitle = ((await page.locator('.abh-front-featured .abh-home-recent-cell').first().getAttribute('aria-label')) || '').trim();
    expect(firstTitle).not.toBe('');
    const form = await openHeaderSearch(page);
    const input = form.locator('input[type="search"]');

    // The compact header keeps the mode row inside the open search sheet.
    if (!phoneHeader(page)) {
      await input.click();
    }
    await form.locator('.abh-search-mode-menu summary').click();
    // setMode() closes the menu, so read the option by its data attribute
    // rather than through the now-hidden role query.
    const featured = form.locator('.abh-search-mode-opt[data-mode="featured"]');
    await featured.click();
    await expect(featured).toHaveAttribute('aria-pressed', 'true');
    await expect(form.locator('.abh-search-mode-label')).toHaveText('Featured');
    await expect(input).toHaveAttribute('placeholder', 'Search featured films…');

    const request = page.waitForRequest((req) => req.url().includes('/wp-json/abh/v1/featured?'));
    await input.fill(firstTitle);
    const featuredRequest = await request;
    expect(featuredRequest.url()).toContain('query=' + encodeURIComponent(firstTitle));

    const results = form.locator('.abh-movie-search-results li[data-index]');
    await expect(results.first()).toBeVisible({ timeout: 15_000 });
    await Promise.all([
      page.waitForURL(/\/movie\/[^/]+\/?$/),
      results.first().click(),
    ]);
  });

  test('Featured pages fill the four-column writeup grid', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    expect(await page.locator('.abh-front-featured .abh-home-recent-cell:not(.is-more)').count()).toBeGreaterThan(5);
    await expect(page.locator('.abh-front-featured .abh-home-recent-cell.is-more')).toHaveAttribute('href', /\/featured\/?/);
    await expect(page.locator('.abh-front-writeup')).toHaveCount(0);
    await page.goto('/featured/');
    await expect(page.locator('.abh-front-writeup')).toHaveCount(16);
    await expect(page.locator('.abh-loop-nav-featured')).toHaveClass(/is-current/);
    const picksLink = page.locator('.abh-library-loop-head a.abh-loop-nav-picks[data-abh-open-picks]');
    await expect(picksLink).toBeVisible();
    await picksLink.click();
    await expect(page.locator('#abh-picks-modal')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.locator('#abh-picks-modal')).toBeHidden();
    const pages = page.locator('.abh-featured-pages');
    await expect(pages).toBeVisible();
    await expect(pages.locator('.page-numbers.current')).toHaveText('1');
    await expect(pages.getByRole('link', { name: 'Next' })).toBeVisible();
    const listBox = await pages.locator('> .page-numbers').boundingBox();
    const cardBox = await page.locator('.abh-front-writeup').first().boundingBox();
    if (!mobileNav(page)) {
      expect(listBox.width).toBeGreaterThan(cardBox.width);
    } else {
      expect(listBox.width).toBeGreaterThanOrEqual(cardBox.width);
    }
    await expect(pages.locator('> .page-numbers')).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await page.goto('/featured/page/2/');
    await expect(page.locator('.abh-front-writeup').first()).toBeVisible();
    if (mobileNav(page)) {
      return;
    }
    await page.goto('/featured/');
    const firstRowFilled = await page.evaluate(() => {
      const cards = [...document.querySelectorAll('.abh-front-writeup')];
      if (cards.length < 4) {
        return false;
      }
      const first = cards.slice(0, 4).map((card) => card.getBoundingClientRect());
      const tops = first.map((box) => Math.round(box.top));
      return tops.every((top) => Math.abs(top - tops[0]) <= 2);
    });
    expect(firstRowFilled).toBe(true);
  });

  test('the scope menu stacks above an open result list', async ({ page }) => {
    test.skip(mobileNav(page), 'the compact sheet keeps the result list in flow below the menu');
    await signIn(page, MEMBER);
    await page.goto('/');
    const form = await openHeaderSearch(page);
    const input = form.locator('input[type="search"]');

    await input.fill('matrix');
    const results = form.locator('.abh-movie-search-results li[data-index]');
    await expect(results.first()).toBeVisible({ timeout: 15_000 });

    // Opening the scope menu after results are showing must raise the menu
    // above them, not bury its options under the result list.
    const menu = form.locator('.abh-search-mode-menu');
    await form.locator('.abh-search-mode-menu summary').click();
    await expect(menu).toHaveJSProperty('open', true);
    const featured = form.locator('.abh-search-mode-opt[data-mode="featured"]');
    await expect(featured).toBeVisible();
    const topAt = async (locator) =>
      locator.evaluate((el) => {
        const box = el.getBoundingClientRect();
        const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
        return Boolean(hit && (hit === el || el.contains(hit)));
      });
    expect(await topAt(featured)).toBe(true);

    // Returning to the field closes the scope menu, so the results become the
    // newest surface and sit above the now-closed menu.
    await input.click();
    await expect(menu).toHaveJSProperty('open', false);
    expect(await topAt(results.first())).toBe(true);

    await form.locator('.abh-search-mode-menu summary').click();
    await featured.click();
    await expect(featured).toHaveAttribute('aria-pressed', 'true');
    await expect(menu).toHaveJSProperty('open', false);
  });

  test('the invite follows a member onto interior pages and My Library lives in the drawer', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite');
    await signIn(page, MEMBER);
    await page.goto('/about/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    await expect(page.locator('.abh-header-loop-row > .iot-menu-left-open')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toHaveCount(0);
    await expect(page.locator('.abh-my-stuff').first()).toBeVisible();
    await expect(invite.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(invite.locator('strong')).toHaveCount(0);
    await expectLibraryNav(page);
  });

  test('the library page keeps the invite box', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite; the collapsed header test covers search');
    await signIn(page, MEMBER);
    await page.goto('/library/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    // The masthead menu no longer repeats the shelves.
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toHaveCount(0);
    const stuff = page.locator('.abh-my-stuff').first();
    await expect(stuff).toBeVisible();
    await stuff.locator('summary').click();
    await expect(stuff.locator('a').filter({ hasText: /^(Library|Log)$/ })).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(page.locator('.abh-browse-nav')).toHaveCount(0);
    const searchForm = await openHeaderSearch(page);
    const someday = searchForm.getByRole('button', { name: 'Someday Stack', exact: true });
    await searchForm.locator('.abh-search-mode-menu summary').click();
    await expect(someday).toBeVisible();
    await expect(searchForm.getByRole('button', { name: 'Saw it', exact: true })).toBeVisible();
    await expect(searchForm.getByRole('button', { name: 'Library', exact: true })).toHaveCount(0);
    // Bare /library/ sends members to the Someday Stack, so search follows that
    // shelf rather than Catalog.
    await expect(searchForm.getByRole('button', { name: 'Catalog' })).toHaveAttribute('aria-pressed', 'false');
    await expect(someday).toHaveAttribute('aria-pressed', 'true');
    await expectLibraryNav(page);
  });

  test('Watched and Someday Stack pages open search in that scope', async ({ page }) => {
    test.skip(phoneHeader(page), 'phone overlay hides the search-mode sheet');
    await signIn(page, MEMBER);
    const openModes = async () => {
      const invite = await openHeaderSearch(page);
      await invite.locator('.abh-search-mode-menu summary').click();
      return invite;
    };

    await page.goto('/library/?unwatched=1');
    let invite = await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Someday Stack');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="someday"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');

    await page.goto('/library/?watched=1&sort=watched-down');
    invite = await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Saw it');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="watched"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');

    await page.goto('/library/?watched=1&loved=1&sort=watched-down');
    invite = await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Saw it');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="watched"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');

    await page.goto('/library/?tab=journal');
    invite = await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Saw it');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="watched"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');
  });

  test('Featured pages open search in Featured scope', async ({ page }) => {
    test.skip(phoneHeader(page), 'phone overlay hides the search-mode sheet');
    await signIn(page, MEMBER);
    const openModes = async () => {
      const invite = await openHeaderSearch(page);
      await invite.locator('.abh-search-mode-menu summary').click();
      return invite;
    };

    await page.goto('/featured/');
    let invite = await openModes();
    await expect(invite).toHaveAttribute('data-mode', 'featured');
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Featured');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="featured"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');
    await expect(invite.locator('input[type="search"]')).toHaveAttribute('placeholder', 'Search featured films…');

    await page.goto('/featured/page/2/');
    invite = await openModes();
    await expect(invite).toHaveAttribute('data-mode', 'featured');
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Featured');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="featured"]')).toHaveAttribute('aria-pressed', 'true');
  });

  test('the homepage search bar stays pinned', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const bar = page.locator('.abh-top-bar');
    const box = page.locator('.header-library-invite');
    const sawit = page.locator('.header-library-invite-sawit-wrap .header-library-invite-sawit');
    const pin = phoneHeader(page)
      ? page.locator('.abh-header-loop-row .abh-my-stuff').first()
      : sawit;
    await expect(box).toBeVisible();
    await expect(pin).toBeVisible();
    await expect.poll(async () => bar.evaluate((el) => getComputedStyle(el).position)).toBe('sticky');
    await page.evaluate(() => {
      document.body.style.minHeight = '4000px';
      window.scrollTo(0, 800);
    });
    await expect.poll(async () => page.evaluate(() => window.scrollY)).toBeGreaterThan(200);
    await expect.poll(async () => bar.evaluate((el) => el.getBoundingClientRect().top)).toBeLessThanOrEqual(1);
    await expect.poll(async () => box.evaluate((el) => el.getBoundingClientRect().top)).toBeLessThan(24);
    await expect(bar).toHaveClass(/is-stuck/);
    await expect(box).toBeVisible();
    await expect(pin).toBeVisible();
    await expect.poll(async () => pin.evaluate((el) => el.getBoundingClientRect().top)).toBeLessThan(80);
    await page.evaluate(() => window.scrollTo(0, 0));
  });

  test('the library search bar sits flush at the top when scrolled', async ({ page }) => {
    test.skip(phoneHeader(page), 'phones hide the search invite; the collapsed header test covers search');
    await signIn(page, MEMBER);
    await page.goto('/library/?watched=1');
    const bar = page.locator('.abh-top-bar');
    const box = page.locator('.header-library-invite');
    await expect(box).toBeVisible();
    await page.evaluate(() => {
      document.body.style.minHeight = '4000px';
      window.scrollTo(0, 1200);
    });
    await expect.poll(async () => bar.evaluate((el) => el.getBoundingClientRect().top)).toBeLessThanOrEqual(1);
    await expect.poll(async () => box.evaluate((el) => el.getBoundingClientRect().top)).toBeLessThan(24);
    await expect(bar).toHaveClass(/is-stuck/);
  });

  test('a journal viewing date jumps to that day on the calendar', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await addWatched(page);
    await page.goto('/library/?watched=1');
    await page.locator('.abh-library-grid .abh-library-tile-title').first().click();
    const date = page.locator('a.journal-viewing-date');
    const href = await date.getAttribute('href');
    expect(href).toMatch(/view=viewings/);
    expect(href).toMatch(/#day-\d{4}-\d{2}-\d{2}/);
    await date.click();
    await expect(page).toHaveURL(/view=viewings/);
    const hash = new URL(page.url()).hash;
    expect(hash).toMatch(/^#day-\d{4}-\d{2}-\d{2}$/);
    const jumped = hash.slice(5);
    await expect(page.locator(`.abh-log-cal-day[data-date="${jumped}"]`)).toHaveClass(/is-jump/);
  });

  test('library watch filters stay on one compact row', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/?watched=1');
    await expect(page.locator('.watch-filter')).toHaveCount(0);
    await expect(page.getByRole('radiogroup', { name: 'Watch status' })).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('checkbox', { name: 'Loved it', exact: true })).toBeVisible();
    await expect(page.locator('.library-journal-chip')).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Library shelves' })).toBeVisible();
    await expect(page.locator('.library-count')).toHaveCount(0);
  });

  test('the writeup save link keeps its own colour through hover on a narrow screen', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    // The writeup's save action is the quiet link in the hero, and the compact
    // rules the narrow-screen layout gives the secondary actions used to outrank
    // it: a stuck :hover (touch devices) flattened the CTA into dark text on
    // nothing. It idles grey and answers in the site gold on hover.
    const place = page.locator('.movie-page-hero-journal-place');
    const add = place.getByRole('button', { name: 'Someday', exact: true });
    await expect(add).toHaveCSS('color', 'rgb(238, 244, 248)');

    await add.hover();
    await expect(add).toHaveCSS('color', 'rgb(244, 193, 90)');

    const reloaded = watchMovieReload(page);
    await add.click();
    await expect(place.locator('.movie-page-hero-journal-someday, .abh-taste-someday')).toHaveClass(
      /abh-icon-btn-active/,
      { timeout: 15_000 }
    );
    await reloaded;
    const sheet = page.locator('.movie-page-hero-journal');
    await journalAddWatch(sheet).click();
    const cancel = sheet.locator('.abh-library-inplace-cancel');
    await expect(cancel).toBeVisible();
    await expect(cancel).toHaveCSS('color', 'rgb(85, 102, 119)');
    await cancel.hover();
    await expect(cancel).toHaveCSS('color', 'rgb(136, 153, 170)');
  });

  test('the movie journal empty state has Add watch and Add note', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    const addWatch = journalAddWatch(journal);
    const addNote = journalAddNote(journal);
    await expect(journal.locator('.movie-page-hero-journal-empty')).toHaveText('Watched it? Drop a note.');
    await expect(addWatch).toBeVisible();
    await expect(addNote).toBeVisible();
    await expect(addWatch).toHaveAttribute('aria-expanded', 'false');
    await expect(addNote).toHaveAttribute('aria-expanded', 'false');
    await addWatch.click();
    await expect(addWatch).toHaveClass(/is-open/);
    await expect(addWatch).toHaveAttribute('aria-expanded', 'true');
    await expect(addNote).toHaveAttribute('aria-expanded', 'false');
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' })).toBeVisible();
    await expect(journal.getByRole('button', { name: 'Format' })).toBeVisible();
    await expect(inplaceCard(journal).getByRole('checkbox', { name: 'Share as comment' })).toHaveCount(0);
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();
    await addNote.click();
    await expect(addNote).toHaveClass(/is-open/);
    await expect(addWatch).not.toHaveClass(/is-open/);
    await expect(inplaceWatchRow(journal)).toHaveCount(0);
    await expect(inplaceNoteRow(journal).locator('.abh-library-note-input')).toBeVisible();
    await expect(journal.locator('.abh-library-inplace-chips')).toHaveCount(0);
    await addNote.click();
    await expect(addNote).not.toHaveClass(/is-open/);
    await expect(journal.locator('.abh-library-inplace-save')).toHaveCount(0);
    await expect(journal.locator('.abh-library-inplace-chips')).toHaveCount(0);
    await expect(journal.locator('.abh-journal-scheduled-hint')).toHaveCount(0);
  });

  test('long journal notes scroll inside the panel instead of stretching the page', async ({ page }) => {
    test.skip(phoneHeader(page), 'narrow movie heroes stack taller than the poster column');
    const note = `${Array(24).fill('Lorem ipsum dolor sit amet, consectetur adipiscing elit.').join(' ')} https://example.com/${'very-long-slug-'.repeat(20)}`;
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(note);
    await saveJournalInplace(page, journal);

    const view = journal.locator('.movie-page-hero-journal-view');
    const card = journal.locator('.journal-viewing--note');
    const more = card.locator('.journal-viewing-note-more');
    await expect(card).toContainText('Lorem ipsum');
    await expect(card).toHaveClass(/is-clamped/);
    await expect(more).toBeVisible();
    await expect(more).toHaveText('more');

    const sizes = await page.evaluate(() => {
      const heroEl = document.querySelector('.movie-page-hero');
      const posterEl = document.querySelector('.movie-page-hero-poster');
      const barEl = document.querySelector('.movie-page-hero-bar');
      const viewEl = document.querySelector('.movie-page-hero-journal-view');
      const noteEl = document.querySelector('.movie-page-hero-journal .journal-viewing-note');
      if (!heroEl || !posterEl || !barEl || !viewEl || !noteEl) return null;
      const heroBox = heroEl.getBoundingClientRect();
      const leftBottom = Math.max(
        posterEl.getBoundingClientRect().bottom,
        barEl.getBoundingClientRect().bottom
      );
      return {
        heroHeight: heroBox.height,
        leftHeight: leftBottom - heroBox.top,
        pageOverflow: document.documentElement.scrollWidth - window.innerWidth,
        noteHeight: noteEl.getBoundingClientRect().height,
        noteWidth: noteEl.getBoundingClientRect().width,
        viewWidth: viewEl.getBoundingClientRect().width,
      };
    });
    expect(sizes).toBeTruthy();
    expect(sizes.heroHeight).toBeLessThan(sizes.leftHeight + 24);
    expect(sizes.noteHeight).toBeLessThan(130);
    expect(sizes.pageOverflow).toBeLessThanOrEqual(2);
    expect(sizes.noteWidth).toBeLessThanOrEqual(sizes.viewWidth + 2);
    await expect(view).toHaveCSS('overflow-y', 'auto');

    const collapsed = sizes.noteHeight;
    await more.click();
    await expect(card).toHaveClass(/is-note-open/);
    await expect(more).toHaveText('less');
    const expanded = await journal.locator('.journal-viewing-note').evaluate((el) => el.getBoundingClientRect().height);
    expect(expanded).toBeGreaterThan(collapsed + 40);
    const heroAfter = await page.evaluate(() => {
      const heroEl = document.querySelector('.movie-page-hero');
      const posterEl = document.querySelector('.movie-page-hero-poster');
      const barEl = document.querySelector('.movie-page-hero-bar');
      const leftBottom = Math.max(
        posterEl.getBoundingClientRect().bottom,
        barEl.getBoundingClientRect().bottom
      );
      return {
        heroHeight: heroEl.getBoundingClientRect().height,
        leftHeight: leftBottom - heroEl.getBoundingClientRect().top,
      };
    });
    expect(heroAfter.heroHeight).toBeLessThan(heroAfter.leftHeight + 24);

    await more.click();
    await expect(more).toHaveText('more');
    await expect(card).not.toHaveClass(/is-note-open/);
  });

  test('a vertical swipe over the movie journal still scrolls the page', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal).toBeVisible();
    if (mobileNav(page)) {
      await expect.poll(async () => journal.evaluate((el) => getComputedStyle(el).overflowY)).toBe('auto');
      await expect.poll(async () => journal.evaluate((el) => getComputedStyle(el).overscrollBehaviorY || getComputedStyle(el).overscrollBehavior)).toMatch(/auto/);
    } else {
      await expect.poll(async () => journal.evaluate((el) => getComputedStyle(el).overflowY)).not.toBe('auto');
    }
    await journal.hover();
    await page.mouse.wheel(0, 480);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(40);
  });

  test('a vertical swipe over the movie journal still scrolls the phone page', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal).toBeVisible();
    await expect.poll(async () => journal.evaluate((el) => getComputedStyle(el).overflowY)).toBe('auto');
    await expect.poll(async () => journal.evaluate((el) => getComputedStyle(el).overscrollBehaviorY || getComputedStyle(el).overscrollBehavior)).toMatch(/auto/);
    await journal.hover();
    await page.mouse.wheel(0, 480);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(40);
  });

  test('conversation tools sit in one row, stay in flow, and the arrow returns to comments', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const older = `chrome-older-${Date.now()}`;
    const newer = `chrome-newer-${Date.now()}`;
    await postComment(page, older);
    expect(wp('approve', { ABH_COMMENT_TOKEN: older }).ids.length).toBeGreaterThan(0);
    await page.reload();
    await postComment(page, newer);
    expect(wp('approve', { ABH_COMMENT_TOKEN: newer }).ids.length).toBeGreaterThan(0);
    await page.reload();

    const tools = page.locator('.abh-comment-tools');
    await expect(tools).toBeVisible();
    await expect(page.locator('.abh-comment-jump')).toContainText('Add to the conversation');
    const jumpPos = await page.locator('.abh-comment-jump-wrap').evaluate((el) => getComputedStyle(el).position);
    expect(jumpPos).not.toBe('sticky');
    expect(jumpPos).not.toBe('fixed');

    const sort = page.locator('#abh-comment-sort-dropdown');
    await expect(sort).toBeVisible();
    const toolsBox = await tools.boundingBox();
    const sortBox = await sort.boundingBox();
    expect(toolsBox && sortBox).toBeTruthy();
    expect(Math.abs(toolsBox.y - sortBox.y)).toBeLessThan(24);

    await expect(page.locator('#respond .form-submit .abh-back-top')).toBeVisible();
    await expect(page.locator('a.abh-back-top')).toHaveAttribute('href', '#comments');

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await tap(page.locator('a.abh-back-top'));
    await expect.poll(async () =>
      page.locator('#comments').evaluate((el) => Math.abs(el.getBoundingClientRect().top))
    ).toBeLessThan(160);

    await tap(page.locator('a.abh-comment-jump'));
    await expect.poll(async () =>
      page.locator('#respond').evaluate((el) => {
        const r = el.getBoundingClientRect();
        return r.top < window.innerHeight && r.bottom > 0;
      })
    ).toBe(true);
  });
});
