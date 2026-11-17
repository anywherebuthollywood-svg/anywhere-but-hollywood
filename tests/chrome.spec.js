const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectLibraryNav, mobileNav, openFirstWriteup, openMyLibrary, signIn, tap } = require('./support/nav');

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
  const title = page.locator('#primary article.type-movie h2.entry-title').nth(index);
  const name = (await title.innerText()).trim();
  await title.click();
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  // The movie page's inline script binds the library controls on DOMContentLoaded,
  // so a click that lands before that is lost. Wait for it before any caller clicks.
  await page.waitForLoadState('domcontentloaded');
  return name;
}

async function addWatched(page) {
  const someday = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true });
  await someday.click();
  await expect(someday).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
  const sheet = page.locator('.movie-page-hero-journal');
  await sheet.locator('.movie-page-hero-journal-open').click();
  await expect(sheet.locator('.movie-page-hero-journal-editor')).toBeVisible();
  await tap(sheet.getByRole('radio', { name: '1 star', exact: true }));
  await sheet.getByRole('button', { name: 'Today' }).click();
  await sheet.locator('button[type="submit"]').click();
  await expect(sheet.locator('.movie-page-hero-journal-editor')).toBeHidden({ timeout: 15_000 });
  // Every caller here wants the shelf next.
  await page.goto('/library/');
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
    await expect(invite.locator('.header-library-invite-signin')).toHaveText('Sign in');
    await expect(invite.locator('.header-library-invite-action')).toHaveText('Join free');
    await expect(invite).not.toHaveClass(/is-logged-in/);
    await expect(invite.locator('.abh-browse-nav')).toHaveCount(0);
    await expect(page.locator('.header-account-area .abh-header-signin')).toHaveCount(0);
    await expect(page.locator('.abh-movie-search input[type="search"]')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Search', exact: true }).first()).toBeVisible();

    if (mobileNav(page)) {
      const dockMin = await page.locator('.header-library-invite-dock').evaluate((el) => getComputedStyle(el).minHeight);
      expect(parseFloat(dockMin)).toBe(0);
    }

    await expectLibraryNav(page, 'login');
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
    await expect(invite.locator('.header-library-invite-signin')).toHaveText('Sign in');
    await expect(invite.locator('.header-library-invite-action')).toHaveText('Join free');
    await expect(invite).not.toHaveClass(/is-logged-in/);
    await expectLibraryNav(page, 'login');
  });

  test('a movie page shows the invite and a non-sticky conversation prompt', async ({ page }) => {
    await openFirstWriteup(page);
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite.locator('.header-library-invite-signin')).toHaveText('Sign in');
    await expect(invite.locator('.header-library-invite-action')).toHaveText('Join free');
    await expectLibraryNav(page, 'login');

    await expect(page.getByRole('button', { name: 'Save with notes' })).toBeVisible();
    await expect(page.locator('.movie-page-avail > .abh-justwatch-title')).toContainText('How to see');

    const jump = page.locator('.abh-comment-jump-wrap');
    if (await jump.count()) {
      const position = await jump.evaluate((el) => getComputedStyle(el).position);
      expect(position).not.toBe('sticky');
      expect(position).not.toBe('fixed');
      await expect(page.locator('.abh-comment-jump')).toContainText('Sign in to add to the conversation');
    }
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

  test('the masthead carries the account menu beside search', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    // The member's account menu lives in the masthead row, at the edge the
    // Admin / Sign out control used to occupy.
    const account = page.locator('.header-library-invite .header-account-menu');
    await expect(account.locator('summary')).toHaveAttribute('aria-label', 'Account menu for Play Member');
    await expect(account.locator('.header-account-name')).toBeHidden();
    // The shelves stay out of the masthead menu; loop nav carries them.
    await expect(account.locator('a').filter({ hasText: /^(Library|Log)$/ })).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(invite.getByRole('button', { name: 'Picks' })).toHaveCount(0);
    await expect(page.locator('.abh-header-banner')).toHaveCount(0);
    await expect(page.locator('.header-promo-area')).toBeVisible();
    const loopNav = page.locator('.abh-header-loop-nav');
    await expect(loopNav.locator('.abh-header-picks-cta')).toHaveText('Picks for me');
    await expect(loopNav.locator('.abh-header-picks-cta')).toHaveAttribute('data-abh-open-picks', '1');
    await expect(loopNav.locator('.abh-loop-nav-someday')).toHaveText('Someday Stack');
    await expect(loopNav.locator('.abh-header-conjure-cta')).toHaveText('Conjure');
    await expect(loopNav.locator('.abh-header-conjure-cta')).toHaveAttribute('data-abh-open-conjure', '1');
    await expect(loopNav.locator('.abh-loop-nav-nextup')).toHaveText('Next Up');
    await expect(loopNav.locator('.abh-loop-nav-nextup')).toHaveAttribute('data-abh-open-nextup', '1');
    await loopNav.locator('.abh-loop-nav-nextup').click();
    await expect(page.locator('#abh-nextup-modal')).toBeVisible();
    await expect(page.locator('#abh-nextup-modal .abh-shelf.is-modal')).toBeVisible();
    await page.locator('#abh-nextup-modal .abh-nextup-modal-close').click();
    await expect(page.locator('#abh-nextup-modal')).toBeHidden();
    await expect(loopNav.locator('.abh-loop-nav-watched')).toHaveText('Saw it');
    await expect(loopNav.locator('.abh-loop-nav-loved')).toHaveText('Loved it');
    await expect(loopNav.locator('.abh-loop-nav-journal')).toHaveText('Journal');
    await expect(loopNav.locator('.abh-loop-nav-pinboard')).toHaveText('Pinboard');
    const rail = page.locator('.abh-shelf.is-home .abh-shelf-home-rail');
    await expect(rail.locator('.abh-shelf-rail-watched')).toBeVisible();
    await expect(rail.locator('.abh-shelf-rail-watched')).toHaveAttribute('href', /watched=1/);
    await expect(rail.locator('.abh-shelf-rail-someday')).toBeVisible();
    await expect(rail.locator('.abh-shelf-rail-someday')).toHaveAttribute('href', /unwatched=1/);
    await expect(rail.locator('.abh-shelf-rail-count')).toHaveCount(2);
    await expect(rail.locator('[data-abh-open-picks]')).toHaveCount(0);
    await expect(page.locator('.abh-shelf.is-home')).toHaveClass(/is-picks/);
    await loopNav.locator('.abh-header-picks-cta').click();
    await expect(page.locator('#abh-picks-modal')).toBeVisible();
    await page.locator('#abh-picks-modal .abh-picks-modal-close').click();
    await expect(page.locator('#abh-picks-modal')).toBeHidden();
    await expect(page.locator('.abh-front-picks')).toHaveCount(0);
    await expect(invite.locator('strong')).toHaveCount(0);
    await expect(invite.locator('.abh-browse-nav')).toHaveCount(0);
    await expect(invite.locator('.header-library-invite-sep-account + .header-account-menu')).toHaveCount(1);
    await expect(page.locator('.header-library-invite-action')).toHaveCount(0);
    await expect(invite.getByText('Open', { exact: true })).toHaveCount(0);
    await expect(invite.locator('.abh-movie-search input[type="search"]')).toBeVisible();

    const layout = await page.evaluate(() => {
      const box = (selector) => {
        const el = document.querySelector(selector);
        const rect = el.getBoundingClientRect();
        return { left: rect.left, right: rect.right, top: rect.top, bottom: rect.bottom };
      };
      return {
        account: box('.header-library-invite .header-account-menu'),
        invite: box('.header-library-invite'),
        search: box('.header-library-invite-search'),
      };
    });
    expect(layout.account.left).toBeGreaterThanOrEqual(layout.search.right - 1);
    // The avatar stays in the masthead on phones too, so the account menu is
    // reachable without opening the drawer; the drawer keeps the member's admin
    // and sign-out rows either way.
    await expect(account).toBeVisible();
    if (!mobileNav(page)) {
      // The menu drops over the sticky nav bar, so it has to out-stack it for
      // its rows to remain clickable.
      await account.locator('summary').click();
      const menu = account.locator('ul');
      await expect(menu).toBeVisible();
      const clickable = await menu.getByRole('link', { name: 'Sign out', exact: true }).evaluate((el) => {
        const rect = el.getBoundingClientRect();
        const hit = document.elementFromPoint(rect.left + rect.width / 2, rect.top + rect.height / 2);
        return hit === el || el.contains(hit);
      });
      expect(clickable).toBe(true);
      await account.locator('summary').click();
    }

    const catalog = invite.getByRole('button', { name: 'Catalog' });
    const featured = invite.getByRole('button', { name: 'Featured' });
    const watched = invite.getByRole('button', { name: 'Saw it', exact: true });
    const someday = invite.getByRole('button', { name: 'Someday Stack' });
    if (mobileNav(page)) {
      await expect(catalog).toBeHidden();
      await expect(featured).toBeHidden();
      await expect(watched).toBeHidden();
      await expect(someday).toBeHidden();
      // The compact layout moves the mode row into the open search sheet.
      await invite.locator('input[type="search"]').click();
      await invite.locator('.abh-search-mode-menu summary').click();
    } else {
      await invite.locator('.abh-search-mode-menu summary').click();
    }
    await expect(catalog).toBeVisible();
    await expect(featured).toBeVisible();
    await expect(watched).toBeVisible();
    await expect(someday).toBeVisible();
    await expect(invite.getByRole('button', { name: 'Library', exact: true })).toHaveCount(0);
    await expect(invite.getByRole('button', { name: 'Collection' })).toHaveCount(0);
    // Catalog is the default mode on every page, the homepage included.
    await expect(catalog).toHaveAttribute('aria-pressed', 'true');
    await expect(featured).toHaveAttribute('aria-pressed', 'false');
    await expect(watched).toHaveAttribute('aria-pressed', 'false');
    await expect(someday).toHaveAttribute('aria-pressed', 'false');
    if (mobileNav(page)) {
      await invite.locator('.abh-movie-search-close').click();
    } else {
      await invite.locator('.abh-search-mode-menu summary').click();
    }
    await expectLibraryNav(page);

    // The invite copy is the affordance for this tap on every layout now that
    // neither menu row carries a library hop, so the helper picks it.
    await openMyLibrary(page);
    await expect(page).toHaveURL(/\/library\/?(?:\?|$)/);
  });

  test('an open header dropdown closes when the click lands outside it', async ({ page }) => {
    test.skip(mobileNav(page), 'the browse and account menus are desktop-only; the drawer owns those links on phones');
    await signIn(page, MEMBER);
    await page.goto('/');
    // The search field is outside every header dropdown but is a safe click:
    // it only focuses the field, so the assertions below see the menus alone.
    const outside = page.locator('.header-library-invite input[type="search"]');
    const dropdowns = [
      page.locator('.header-library-invite .header-account-menu details.abh-browse-menu'),
      page.locator('.header-library-invite .abh-search-mode-menu'),
    ];
    for (const dropdown of dropdowns) {
      await dropdown.locator('summary').click();
      await expect(dropdown).toHaveJSProperty('open', true);
      await outside.click();
      await expect(dropdown).toHaveJSProperty('open', false);
    }
  });

  test('Featured scopes the header search to the front-page writeups', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const form = page.locator('.header-library-invite form.abh-movie-search');
    const input = form.locator('input[type="search"]');
    const firstTitle = (await page.locator('#primary article.type-movie h2.entry-title').first().innerText()).trim();
    expect(firstTitle).not.toBe('');

    // The compact header keeps the mode row inside the open search sheet.
    await input.click();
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

  test('the scope menu stacks above an open result list', async ({ page }) => {
    test.skip(mobileNav(page), 'the compact sheet keeps the result list in flow below the menu');
    await signIn(page, MEMBER);
    await page.goto('/');
    const form = page.locator('.header-library-invite form.abh-movie-search');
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
    await signIn(page, MEMBER);
    await page.goto('/about/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    const account = page.locator('.header-library-invite .header-account-menu');
    await expect(account.locator('summary')).toHaveAttribute('aria-label', 'Account menu for Play Member');
    // The avatar menu stays in the masthead on a phone as well; the drawer is
    // what carries My Library there.
    await expect(account).toBeVisible();
    await expect(account.locator('summary')).toBeVisible();
    await expect(invite.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(invite.locator('strong')).toHaveCount(0);
    await expectLibraryNav(page);
  });

  test('the library page keeps the invite box', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/');
    const invite = page.locator('.header-library-invite');
    await expect(invite).toBeVisible();
    await expect(invite).toHaveClass(/is-logged-in/);
    // The masthead menu no longer repeats the shelves.
    const account = page.locator('.header-library-invite .header-account-menu');
    const summary = account.locator('summary');
    await expect(account.locator('a').filter({ hasText: /^(Library|Log)$/ })).toHaveCount(0);
    await expect(summary).toBeVisible();
    await expect(invite.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(page.locator('.abh-browse-nav')).toHaveCount(0);
    await expect(invite.locator('.abh-movie-search input[type="search"]')).toBeVisible();
    const someday = invite.getByRole('button', { name: 'Someday Stack' });
    // On a phone the scope menu is hidden until the compact search sheet opens,
    // and the sheet is what holds the Catalog / Someday Stack / Saw it / Featured toggle.
    if (mobileNav(page)) {
      await invite.locator('input[type="search"]').click();
      await expect(invite.locator('.abh-movie-search-sheet')).toBeVisible();
    }
    // The scope options live inside the details menu, so open it first.
    await invite.locator('.abh-search-mode-menu summary').click();
    await expect(someday).toBeVisible();
    await expect(invite.getByRole('button', { name: 'Saw it', exact: true })).toBeVisible();
    await expect(invite.getByRole('button', { name: 'Library', exact: true })).toHaveCount(0);
    // The box still opens on Catalog here rather than the member's own rows.
    await expect(invite.getByRole('button', { name: 'Catalog' })).toHaveAttribute('aria-pressed', 'true');
    await expect(someday).toHaveAttribute('aria-pressed', 'false');
    await expectLibraryNav(page);
  });

  test('Saw it and Someday Stack pages open search in that scope', async ({ page }) => {
    await signIn(page, MEMBER);
    const invite = page.locator('.header-library-invite form.abh-movie-search');
    const openModes = async () => {
      if (mobileNav(page)) {
        await invite.locator('input[type="search"]').click();
      }
      await invite.locator('.abh-search-mode-menu summary').click();
    };

    await page.goto('/library/?unwatched=1');
    await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Someday Stack');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="someday"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');

    await page.goto('/library/?watched=1&sort=watched-down');
    await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Saw it');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="watched"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');

    await page.goto('/library/?watched=1&loved=1&sort=watched-down');
    await openModes();
    await expect(invite.locator('.abh-search-mode-label')).toHaveText('Saw it');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="watched"]')).toHaveAttribute('aria-pressed', 'true');
    await expect(invite.locator('.abh-search-mode-opt[data-mode="catalog"]')).toHaveAttribute('aria-pressed', 'false');
  });

  test('the homepage invite docks on scroll', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const bar = page.locator('.navigation-outer-wrapper');
    const box = page.locator('.header-library-invite');
    await expect(box).toBeVisible();
    await expect.poll(async () => bar.evaluate((el) => getComputedStyle(el).position)).toBe('sticky');
    await page.evaluate(() => window.scrollTo(0, 800));
    await expect.poll(async () => box.evaluate((el) => el.getBoundingClientRect().top)).toBeLessThan(80);
    await expect(box).toBeVisible();
    await page.evaluate(() => window.scrollTo(0, 0));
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
    await openWriteup(page, 0);
    await addWatched(page);
    await page.goto('/library/?watched=1');
    await expect(page.locator('.watch-filter')).toHaveCount(0);
    await expect(page.getByRole('radiogroup', { name: 'Watch status' })).toHaveCount(0);
    await expect(page.locator('.watch-loved-chip')).toHaveCount(0);
    await expect(page.locator('.library-count')).toHaveCount(0);
  });

  test('the writeup save link keeps its own colour through hover on a narrow screen', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    // The writeup's save action is the quiet link in the hero, and the compact
    // rules the narrow-screen layout gives the secondary actions used to outrank
    // it: a stuck :hover (touch devices) flattened the CTA into dark text on
    // nothing. It idles grey and answers in the site gold on hover.
    const add = page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true });
    await expect(add).toHaveCSS('color', 'rgb(238, 244, 248)');

    await add.hover();
    await expect(add).toHaveCSS('color', 'rgb(244, 193, 90)');

    await add.click();
    await expect(add).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    const sheet = page.locator('.movie-page-hero-journal');
    await sheet.locator('.movie-page-hero-journal-edit').click();
    const remove = sheet.locator('.abh-remove-library').first();
    await expect(remove).toBeVisible();
    await expect(remove).toHaveCSS('color', 'rgb(195, 210, 220)');
    await remove.hover();
    await expect(remove).toHaveCSS('color', 'rgb(232, 194, 122)');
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
