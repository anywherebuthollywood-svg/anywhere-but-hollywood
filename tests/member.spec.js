const { test, expect } = require('@playwright/test');
const { expectNoStaffEditLinks, expectSignedIn, expectSignedOut, newAbhContext, openMyLibrary, signIn, signOut, tap } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';
const OTHER = 'abhplay2';
const THIRD = 'abhplay3';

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

function memberContext(browser, testInfo) {
  return newAbhContext(browser, testInfo);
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

async function addToLibrary(page, options = {}) {
  await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
  await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
  if (!options.watched && !options.rating) return;
  await page.locator('.abh-library-tile-title').first().click();
  await expect(page).toHaveURL(/\/movie\//);
  const journal = page.locator('.movie-page-hero-journal');
  await journal.locator('.movie-page-hero-journal-edit').click();
  const label = options.rating === 1 ? '1 star' : `${options.rating || 1} stars`;
  if (options.watched) {
    await journal.locator('label.abh-library-watched').click();
  }
  await journal.getByRole('radio', { name: label, exact: true }).click();
  if (options.watched) {
    await journal.getByRole('button', { name: 'Today' }).click();
  }
  await journal.locator('button[type="submit"]').click();
  await page.waitForLoadState('networkidle', { timeout: 15_000 }).catch(() => {});
}

async function postComment(page, text) {
  wp('release');
  await page.locator('#comment').fill(text);
  await page.getByRole('button', { name: 'Post' }).click();
  await expect(page).not.toHaveURL(/wp-comments-post\.php/);
  await expect(page.locator('.comment-content', { hasText: text })).toBeVisible();
}

async function rateMovie(page, stars) {
  const label = stars === 1 ? '1 star' : `${stars} stars`;
  const inline = page.locator('.movie-page-hero-journal');
  if (await inline.count()) {
    await inline.locator('.movie-page-hero-journal-edit').click();
    await inline.locator('label.abh-library-watched').click();
    await inline.getByRole('radio', { name: label, exact: true }).click();
    await inline.locator('button[type="submit"]').click();
    await page.waitForLoadState('networkidle', { timeout: 15_000 }).catch(() => {});
    await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });
    return;
  }
  await page.getByRole('radio', { name: label, exact: true }).click();
  const modal = page.locator('#abh-library-journal-modal');
  await expect(modal).toBeVisible();
  await modal.locator('button[type="submit"]').click();
  await page.waitForLoadState('networkidle', { timeout: 15_000 }).catch(() => {});
  await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });
}

function averageCopy(avg) {
  const site = `Site average ${avg}`;
  return {
    label: site,
    aria: `Site average ${avg} out of 5`,
  };
}

async function openLibraryEntry(page) {
  if (/\/movie\//.test(page.url())) {
    return;
  }
  const title = page.locator('.abh-library-tile-title').first();
  await expect(title).toBeVisible();
  await title.click();
  await expect(page).toHaveURL(/\/movie\//);
}

async function expectAverage(page, avg, yours = '') {
  const copy = averageCopy(avg, yours);
  const block = page.locator('.abh-avg-rating');
  await expect(block).toHaveAttribute('aria-label', copy.aria);
  await expect(block.locator('.abh-avg-label')).toHaveText(copy.label);
  await expect(block.locator('.abh-avg-stars-fill')).toHaveAttribute('style', `width:${(Number(avg) / 5) * 100}%`);
}

function watchFilter(page, value) {
  // Labels read "Watched (n)" and "Someday Stack (n)", so a substring text
  // filter for "Watched" also matches other labels. Key off the radio value.
  return page.locator(`label.watch-filter-opt:has(input[value="${value}"])`);
}

// Where a floating note player sits relative to the viewport, the search bar it
// rides under, and the note row it lines up with: the rects the float test
// reads after every scroll.
async function noteWindowBox(page) {
  return page.evaluate(() => {
    const embed = document.querySelector('.movie-notes .abh-note-embed');
    const bar = document.querySelector('.navigation-outer-wrapper');
    const box = embed.getBoundingClientRect();
    const column = embed.parentElement.getBoundingClientRect();
    return {
      top: Math.round(box.top),
      left: Math.round(box.left),
      right: Math.round(box.right),
      bottom: Math.round(box.bottom),
      width: Math.round(box.width),
      height: Math.round(box.height),
      barBottom: bar ? Math.round(bar.getBoundingClientRect().bottom) : 0,
      column: {
        left: Math.round(column.left),
        right: Math.round(column.right),
        width: Math.round(column.width),
      },
      scrollY: Math.round(window.scrollY),
      viewport: { width: window.innerWidth, height: window.innerHeight },
      // The layout viewport: a page wider than the screen (this one is, on a
      // phone) makes innerWidth wider than the box the window is measured against.
      layoutWidth: document.documentElement.clientWidth,
    };
  });
}

// The float update rides a scroll frame, so assertions wait for the window to
// settle directly under the bar instead of racing the next animation frame.
async function noteTuckedUnderBar(page) {
  await expect
    .poll(async () => {
      const box = await noteWindowBox(page);
      return Math.abs(box.top - (box.barBottom + 10));
    })
    .toBeLessThanOrEqual(1);
  return noteWindowBox(page);
}

let socialWas = '0';

test.describe('member', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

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

  test('signing in does not open wp-admin', async ({ page }) => {
    await signIn(page, MEMBER);
    await expect(page).not.toHaveURL(/wp-admin/);
    await expectSignedIn(page);
  });

  test('a member does not see staff edit links on a writeup', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page);
    await expect(page.getByRole('button', { name: 'Admin' })).toHaveCount(0);
    await expectNoStaffEditLinks(page);
  });

  test('wp-admin sends a member back to My Library', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/wp-admin/');
    await expect(page).toHaveURL(/\/library\/?$/);
    await expect(page.getByRole('navigation', { name: 'My Stuff' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'My Journal' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'My Pinboard' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'My Calendar' })).toHaveCount(0);
  });

  test('the library, the log and the collection each name themselves in the title', async ({ page }) => {
    await signIn(page, MEMBER);

    // One shortcode, three views: the tab, a bookmark and a shared link all
    // used to say whichever page they were on, never which view.
    await page.goto('/library/');
    await expect(page).toHaveTitle(/^My Stuff\b/);

    await page.goto('/library/?tab=journal');
    await expect(page).toHaveTitle(/^My Journal\b/);

    await page.goto('/library/?view=viewings');
    await expect(page).toHaveTitle(/^Watch Log\b/);

    await page.goto('/library/?view=collection');
    await expect(page).toHaveTitle(/^Collection\b/);

    await page.goto('/library/?view=missing');
    await expect(page).toHaveTitle(/^Missing editions\b/);
  });

  test('a member can add, open, and remove a library entry', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await expect(page.getByRole('button', { name: 'Add to Next Up', exact: true })).toBeVisible();
    await expect(page.locator('details.abh-disc-add summary')).toHaveText('Add an edition');
    await addToLibrary(page);
    await page.locator('.abh-library-tile-title', { hasText: title }).click();
    await expect(page).toHaveURL(/\/movie\//);
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('#primary')).toContainText(title);
    await expect(page.locator('.movie-page-hero-journal')).toBeVisible();
    await expect(page.getByRole('link', { name: 'View public page', exact: true })).toHaveCount(0);
    // The masthead menu leaves the library out; the gold pill is the quick trip
    // back to it.
    const account = page.locator('.header-library-invite .header-account-menu');
    await expect(account.locator('summary')).toHaveAttribute('aria-label', 'Account menu for Play Member');
    await expect(account.locator('a').filter({ hasText: /^(Library|My Stuff|Log)$/ })).toHaveCount(0);
    await expect(page.locator('.header-library-invite-watchlist')).toHaveAttribute(
      'href',
      /\/library\/?(\?|$)/
    );
    await expect(page.locator('.header-library-invite strong')).toHaveCount(0);
    await expect(page.locator('.library-back')).toHaveCount(0);
    await expect(page.locator('.movie-page-hero-journal-stars [role="img"]')).toHaveAttribute('aria-label', 'Not rated');

    await expect(page.locator('.abh-remove-library')).toHaveText('Clear');
    await page.locator('.abh-remove-library').click();
    await expect(page.locator('#abh-remove-title')).toHaveText('Clear this journal?');
    await page.locator('#abh-remove-confirm .abh-confirm-ok').click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.getByRole('button', { name: 'Add to Next Up', exact: true })).toBeVisible();
  });

  test('search, sort, watch filters, and the log change the library', async ({ page }) => {
    await signIn(page, MEMBER);
    const unwatched = await openWriteup(page, 0);
    await page.getByRole('button', { name: 'Add to Someday Stack', exact: true }).click();
    await expect(page.getByRole('link', { name: 'Added to Someday Stack' })).toBeVisible({ timeout: 15_000 });
    const watched = await openWriteup(page, 1);
    // A rated watched entry, so the Watched view has both of its own sort pairs
    // to offer; dating it keeps a viewing in the log the test checks below.
    await addToLibrary(page, { watched: true, rating: 5 });

    await page.goto('/library/');
    const librarySearch = page.locator('.header-library-invite form.abh-movie-search');
    // The compact (mobile) header keeps the Catalog / Featured / Watched /
    // Someday Stack toggle inside the search sheet, so open the field before
    // reading its pressed state.
    await librarySearch.locator('input[type="search"]').click();
    await librarySearch.locator('.abh-search-mode-menu summary').click();
    // Catalog is the default mode on every page, the library included, so switch
    // to Someday Stack before searching the member's unwatched rows.
    await expect(librarySearch.getByRole('button', { name: 'Catalog' })).toHaveAttribute('aria-pressed', 'true');
    const somedayOpt = librarySearch.locator('.abh-search-mode-opt[data-mode="someday"]');
    await somedayOpt.click();
    await expect(somedayOpt).toHaveAttribute('aria-pressed', 'true');
    await librarySearch.locator('input[type="search"]').fill(unwatched);
    await librarySearch.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(page).toHaveURL(/[?&]q=/);
    await expect(page).toHaveURL(/unwatched=1/);
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(unwatched)]);
    // Every tile pairs the cropped poster with a title/year caption beneath it.
    await expect(page.locator('.abh-library-grid .abh-library-tile-title')).toHaveCount(1);
    await expect(page.locator('.abh-library-grid .abh-library-tile-title')).toContainText(unwatched);
    await expect(page.locator('.library-view-toggle')).toHaveCount(0);
    await expect(page.locator('.library-back')).toHaveText('My Stuff');
    // The tile is a compact poster crop. Phones crop the 2:3 portrait to a short
    // landscape band (matching the home movie cards); wider viewports keep the
    // portrait 2:3 crop. Either way the caption sits beneath the poster.
    const posterBox = await page
      .locator('.abh-library-grid .movie-tile .poster-link')
      .first()
      .evaluate((el) => {
        const rect = el.getBoundingClientRect();
        return { w: Math.round(rect.width), h: Math.round(rect.height) };
      });
    if ((page.viewportSize()?.width ?? 1280) <= 480) {
      expect(posterBox.h).toBe(210);
      expect(posterBox.w).toBeGreaterThan(posterBox.h);
    } else {
      expect(posterBox.h).toBeGreaterThan(posterBox.w);
    }

    await page.goto('/library/');
    await expect(page.locator('.abh-library-mobile-title')).toHaveCount(0);
    await expect(watchFilter(page, 'summary').locator('input')).toBeChecked();
    await expect(watchFilter(page, 'saved')).toBeVisible();
    await expect(watchFilter(page, 'unwatched')).toBeVisible();
    await expect(watchFilter(page, 'watched')).toBeVisible();
    await expect(watchFilter(page, 'log')).toBeVisible();
    await expect(watchFilter(page, 'favorites')).toBeVisible();
    await page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: 'Next up' }) }).locator('.abh-mystuff-row-title a').click();
    await expect(page).toHaveURL(/list=saved/);
    await expect(watchFilter(page, 'saved')).toBeVisible();
    await page.goto('/library/');
    await page.getByRole('link', { name: /^Watched/ }).click();
    await expect(page).toHaveURL(/watched=1/);
    await expect(watchFilter(page, 'all')).toHaveCount(0);
    await expect(watchFilter(page, 'summary')).toBeVisible();
    await expect(watchFilter(page, 'watched').locator('input')).toBeChecked();
    await expect(page.locator('.library-sort-menu a[data-sort="recent"]')).toHaveCount(1);
    await expect(page.locator('.library-sort-menu a[data-sort="alpha-a-z"]')).toHaveCount(1);

    await watchFilter(page, 'unwatched').click();
    await expect(page).toHaveURL(/unwatched=1/);
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(unwatched)]);
    await expect(page.locator('.library-sort-menu a[data-sort="watched-down"]')).toHaveCount(0);
    await expect(page.locator('.library-sort-menu a[data-sort="rating-down"]')).toHaveCount(0);
    await expect(page.locator('.library-sort-menu a[data-sort="recent"]')).toHaveCount(1);
    await expect(page.locator('.library-sort-menu a[data-sort="alpha-a-z"]')).toHaveCount(1);
    await page.locator('.library-sort-menu summary').click();
    await page.locator('.library-sort-menu a[data-sort="alpha-a-z"]').click();
    await expect(page).toHaveURL(/sort=alpha-a-z/);

    await watchFilter(page, 'watched').click();
    await expect(page).toHaveURL(/watched=1/);
    await expect(page).toHaveURL(/sort=watched-down/);
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(watched)]);
    await expect(page.locator('.library-sort-menu li.is-current a')).toHaveAttribute('data-sort', 'watched-down');
    // The Watched filter is the one view that keeps both sort pairs.
    await expect(page.locator('.library-sort-menu a[data-sort="watched-down"]')).toHaveCount(1);
    await expect(page.locator('.library-sort-menu a[data-sort="watched-up"]')).toHaveCount(1);
    await expect(page.locator('.library-sort-menu a[data-sort="rating-down"]')).toHaveCount(1);
    await expect(page.locator('.library-sort-menu a[data-sort="rating-up"]')).toHaveCount(1);

    await watchFilter(page, 'favorites').click();
    await expect(page).toHaveURL(/list=favorites/);
    await expect(page).toHaveURL(/sort=watched-down/);
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(watched)]);
    await expect(page.locator('.library-sort-menu a[data-sort="watched-down"]')).toHaveCount(1);
    await expect(page.locator('.library-sort-menu a[data-sort="rating-down"]')).toHaveCount(1);

    await watchFilter(page, 'saved').click();
    await expect(page).toHaveURL(/list=saved/);
    await expect(page).toHaveURL(/sort=queue/);
    await expect(page).not.toHaveURL(/watched=1/);
    await expect(page).not.toHaveURL(/unwatched=1/);

    await watchFilter(page, 'summary').click();
    await expect(page).not.toHaveURL(/list=/);
    await expect(page).not.toHaveURL(/watched=/);
    await expect(page.locator('.abh-mystuff-desk')).toBeVisible();
    await expect(watchFilter(page, 'summary').locator('input')).toBeChecked();

    await watchFilter(page, 'unwatched').click();
    // Leaving Next Up or Watched drops those views' sorts rather than
    // stranding a sort Someday Stack no longer offers.
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page).not.toHaveURL(/list=saved/);
    await expect(page).toHaveURL(/sort=recent/);
    await expect(page.locator('.library-sort-menu a[data-sort="watched-down"]')).toHaveCount(0);
    await expect(page.locator('.library-sort-menu a[data-sort="rating-down"]')).toHaveCount(0);

    await watchFilter(page, 'log').click();
    await expect(page).toHaveURL(/view=viewings/);
    await expect(watchFilter(page, 'log').locator('input')).toBeChecked();
    await expect(page.locator('.abh-log-calendar')).toContainText(watched);
    await expect(page.locator('.abh-log-cal-item', { hasText: watched })).toHaveCount(1);
    // The log names itself through the Watch Log tab on every width; the
    // calendar dates are the visible cues.
    await expect(page.locator('.abh-library-mobile-title')).toHaveCount(0);
  });

  test('a public profile always resolves, and blocks can be hidden', async ({ browser }, testInfo) => {
    const ownerContext = await memberContext(browser, testInfo);
    const otherContext = await memberContext(browser, testInfo);
    const owner = await ownerContext.newPage();
    const other = await otherContext.newPage();

    await signIn(owner, MEMBER);
    await openWriteup(owner, 0);
    await addToLibrary(owner);
    await openWriteup(owner, 0);
    await tap(owner.locator('.poster-hero .abh-collage-pin'));
    await expect(owner.locator('.poster-hero .abh-collage-pin')).toHaveClass(/is-pinned/, { timeout: 15000 });

    const first = await owner.goto('/members/abhplay1/');
    expect(first.status()).toBe(200);
    await expect(owner.locator('h1.abh-profile-name')).toHaveText('Play Member');
    await expect(owner.locator('.abh-profile-settings')).toHaveCount(0);
    await expect(owner.locator('.abh-profile-shelf')).toHaveCount(0);
    await expect(owner.getByRole('link', { name: 'Edit pinboard' })).toBeVisible();

    await owner.goto('/library/?tab=pinboard');
    await expect(owner.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    await expect(owner.getByRole('button', { name: 'Profile' })).toHaveCount(0);
    await expect(owner.locator('.abh-profile-shelf')).toHaveCount(0);
    await owner.goto('/library/?tab=pinboard&edit=1');
    await expect(owner.getByRole('button', { name: 'Profile' })).toBeVisible();
    await expect(owner.locator('input[name="abh_show_pinboard"]')).toBeVisible();
    await expect(owner.locator('input[name="abh_show_activity"]')).toHaveCount(0);
    await expect(owner.locator('input[name="abh_show_bio"]')).toHaveCount(0);
    await expect(owner.locator('textarea[name="abh_profile_bio"]')).toHaveCount(0);
    await tap(owner.getByRole('button', { name: 'Save' }));
    await expect(owner.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    await expect(owner).not.toHaveURL(/edit=1/);
    await expect(owner.locator('.abh-profile-shelf')).toHaveCount(0);

    await owner.goto('/members/abhplay1/');
    await expect(owner.locator('.abh-profile-shelf')).toHaveCount(0);

    await signIn(other, OTHER);
    const visit = await other.goto('/members/abhplay1/');
    expect(visit.status()).toBe(200);
    await expect(other.locator('h1.abh-profile-name')).toHaveText('Play Member');
    await tap(other.getByRole('button', { name: 'Follow' }));
    await expect(other.getByRole('button', { name: 'Following' })).toBeVisible();
    await tap(other.getByRole('button', { name: 'Following' }));
    await expect(other.getByRole('button', { name: 'Follow' })).toBeVisible();

    await owner.goto('/library/?tab=pinboard&edit=1');
    await owner.locator('input[name="abh_show_pinboard"]').uncheck();
    await tap(owner.getByRole('button', { name: 'Save' }));

    const stillThere = await other.goto('/members/abhplay1/');
    expect(stillThere.status()).toBe(200);
    await expect(other.locator('h1.abh-profile-name')).toHaveText('Play Member');
    await expect(other.locator('.abh-profile-collage')).toHaveCount(0);

    await ownerContext.close();
    await otherContext.close();
  });

  test('the owner can pin a library poster and a visitor sees a static collage', async ({ browser }, testInfo) => {
    const ownerContext = await memberContext(browser, testInfo);
    const otherContext = await memberContext(browser, testInfo);
    const owner = await ownerContext.newPage();
    const other = await otherContext.newPage();

    await signIn(owner, MEMBER);
    await openWriteup(owner, 0);
    await addToLibrary(owner);
    await openWriteup(owner, 0);
    await tap(owner.locator('.poster-hero .abh-collage-pin'));
    await expect(owner.locator('.poster-hero .abh-collage-pin')).toHaveClass(/is-pinned/, { timeout: 15000 });
    await owner.goto('/library/?tab=pinboard&edit=1');
    await expect(owner.getByRole('button', { name: 'Pin a poster' })).toHaveCount(0);

    const shelfItem = owner.locator('.abh-profile-shelf-item').first();
    await expect(shelfItem).toBeVisible({ timeout: 15000 });
    await expect(owner.locator('.abh-profile-pin')).toHaveCount(0);
    const itemBox = await shelfItem.boundingBox();
    const boardBox = await owner.locator('.abh-profile-collage').boundingBox();
    expect(itemBox).toBeTruthy();
    expect(boardBox).toBeTruthy();
    await owner.mouse.move(itemBox.x + itemBox.width / 2, itemBox.y + itemBox.height / 2);
    await owner.mouse.down();
    await owner.mouse.move(boardBox.x + boardBox.width / 2, boardBox.y + boardBox.height / 2, { steps: 8 });
    await owner.mouse.up();
    const pin = owner.locator('.abh-profile-pin').first();
    await expect(pin).toBeVisible({ timeout: 15000 });
    const before = Number(await pin.getAttribute('data-x'));
    // A tall pinboard can put a pin below a 720px viewport. Mouse events are
    // viewport coordinates, so a drag from an off-screen pin lands on <html>.
    // Scroll it into view first.
    await pin.scrollIntoViewIfNeeded();
    const box = await pin.boundingBox();
    expect(box).toBeTruthy();
    await owner.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await owner.mouse.down();
    await owner.mouse.move(box.x + box.width / 2 + 120, box.y + box.height / 2 + 40, { steps: 8 });
    await owner.mouse.up();
    await expect.poll(async () => Number(await pin.getAttribute('data-x'))).toBeGreaterThan(before);
    await tap(owner.getByRole('button', { name: 'Save' }));
    await expect(owner.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    await expect(owner).not.toHaveURL(/edit=1/);
    const saved = Number(await owner.locator('.abh-profile-pin').first().getAttribute('data-x'));
    expect(saved).toBeGreaterThan(before);

    await signIn(other, OTHER);
    await other.goto('/members/abhplay1/');
    await expect(other.locator('.abh-profile-pin')).toHaveCount(1);
    await expect(other.getByRole('button', { name: 'Pin a poster' })).toHaveCount(0);
    await expect(other.locator('.abh-profile-pin-resize')).toHaveCount(0);
    await expect(other.locator('.abh-profile-pin-unpin')).toHaveCount(0);

    await ownerContext.close();
    await otherContext.close();
  });

  test('a writeup pin adds the poster to the profile collage', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const pin = page.locator('.poster-hero .abh-collage-pin');
    await expect(pin).toBeHidden();
    await addToLibrary(page);
    await openWriteup(page, 0);
    await expect(pin).toBeVisible();
    await pin.click();
    await expect(pin).toHaveClass(/is-pinned/, { timeout: 15000 });
    await pin.click();
    await expect(pin).not.toHaveClass(/is-pinned/, { timeout: 15000 });
    await pin.click();
    await expect(pin).toHaveClass(/is-pinned/, { timeout: 15000 });
    const still = page.locator('.movie-editorial-pinwrap .abh-collage-pin').first();
    if (await still.count()) {
      await still.click();
      await expect(still).toHaveClass(/is-pinned/, { timeout: 15000 });
    }
    await page.goto('/library/?tab=pinboard&edit=1');
    await expect(page.locator('.abh-profile-shelf-item').first()).toBeVisible();
    await expect(page.locator('.abh-profile-pin')).toHaveCount(0);
    await page.goto('/members/abhplay1/');
    await expect(page.locator('.abh-profile-shelf')).toHaveCount(0);
  });

  test('My Stuff can mark a saved film watched without opening the entry', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await addToLibrary(page);
    await page.goto('/library/');
    await expect(page.locator('.abh-mystuff-preview .abh-collage-pin')).toHaveCount(0);
    const saved = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: 'Next up' }) });
    const unwatched = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: /^Someday Stack/ }) });
    const watched = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: /^Watched/ }) });
    const tile = saved.locator('.movie-tile').filter({ hasText: title });
    await expect(tile).toBeVisible();
    await expect(tile.getByRole('button', { name: 'Mark watched', exact: true })).toBeVisible();
    await expect(tile.getByRole('button', { name: 'Move to Someday Stack', exact: true })).toBeVisible();
    await expect(tile.getByRole('button', { name: 'Mark unwatched', exact: true })).toHaveCount(0);
    await expect(unwatched.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0);
    await expect(watched.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0);
    await tile.getByRole('button', { name: 'Mark watched', exact: true }).click();
    const watchedTile = watched.locator('.movie-tile').filter({ hasText: title });
    await expect(watchedTile).toBeVisible({ timeout: 15000 });
    await expect(watched.locator('.movie-tile').first()).toContainText(title);
    await expect(watchedTile.getByRole('button', { name: 'Mark unwatched', exact: true })).toBeVisible();
    await expect(watchedTile.getByRole('button', { name: 'Mark watched', exact: true })).toHaveCount(0);
    await expect(watchedTile.getByRole('button', { name: 'Add to Next Up', exact: true })).toHaveCount(0);
    await expect(saved.locator('.movie-tile').filter({ hasText: title })).toBeVisible();
    await expect(saved.locator('.movie-tile').filter({ hasText: title }).getByRole('button', { name: 'Move to Someday Stack', exact: true })).toHaveCount(0);
    await expect(watchedTile.locator('button.abh-mystuff-rate')).toBeVisible();
    await expect(watchedTile.locator('button.abh-mystuff-rate [role="img"]')).toHaveAttribute('aria-label', /Not rated|Rated /);
    await watchedTile.locator('button.abh-mystuff-rate').click();
    const journal = page.locator('#abh-library-journal-modal');
    await expect(journal).toBeVisible();
    await journal.getByRole('button', { name: 'Close' }).click();
    await expect(journal).toBeHidden();
    await expect(unwatched.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0);
    await watchedTile.getByRole('button', { name: 'Mark unwatched', exact: true }).click();
    await expect(watched.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0, { timeout: 15000 });
    await expect(unwatched.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0);
    await expect(saved.locator('.movie-tile').filter({ hasText: title })).toBeVisible();
    await saved.locator('.movie-tile').filter({ hasText: title }).getByRole('button', { name: 'Remove from Next up' }).click();
    await expect(saved.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0, { timeout: 15000 });
    const unwatchedTile = unwatched.locator('.movie-tile').filter({ hasText: title });
    await expect(unwatchedTile).toBeVisible();
    await expect(unwatchedTile.getByRole('button', { name: 'Mark watched', exact: true })).toBeVisible();
    await expect(unwatchedTile.getByRole('button', { name: 'Add to Next Up', exact: true })).toBeVisible();
    await expect(unwatchedTile.getByRole('button', { name: 'Mark unwatched', exact: true })).toHaveCount(0);
    await expect(unwatchedTile.locator('button.abh-mystuff-rate [role="img"]')).toHaveAttribute('aria-label', 'Not rated');
  });

  test('a watched film can join Next up without leaving Watched', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await addToLibrary(page);
    await page.goto('/library/');
    const saved = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: 'Next up' }) });
    const watched = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: 'Watched' }) });
    const tile = saved.locator('.movie-tile').filter({ hasText: title });
    await tile.getByRole('button', { name: 'Mark watched', exact: true }).click();
    await expect(watched.locator('.movie-tile').filter({ hasText: title })).toBeVisible({ timeout: 15000 });
    await saved.locator('.movie-tile').filter({ hasText: title }).getByRole('button', { name: 'Remove from Next up' }).click();
    await expect(saved.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0, { timeout: 15000 });
    const watchedTile = watched.locator('.movie-tile').filter({ hasText: title });
    await expect(watchedTile).toBeVisible();
    await watchedTile.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(saved.locator('.movie-tile').filter({ hasText: title })).toBeVisible({ timeout: 15000 });
    await expect(watched.locator('.movie-tile').filter({ hasText: title })).toBeVisible();
  });

  test('the Watched row can drop a film from the library', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await addToLibrary(page, { watched: true, rating: 4 });
    await page.goto('/library/');
    const watched = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: /^Watched/ }) });
    const saved = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: 'Next up' }) });
    const someday = page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: /^Someday Stack/ }) });
    const savedTile = saved.locator('.movie-tile').filter({ hasText: title });
    if (await savedTile.count()) {
      await savedTile.getByRole('button', { name: 'Remove from Next up' }).click();
      await expect(savedTile).toHaveCount(0, { timeout: 15_000 });
    }
    const tile = watched.locator('.movie-tile').filter({ hasText: title });
    await expect(tile.getByRole('button', { name: 'Remove from Watched' })).toBeVisible();
    await tile.getByRole('button', { name: 'Remove from Watched' }).click();
    await expect(tile).toHaveCount(0, { timeout: 15_000 });
    await expect(saved.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0);
    await expect(someday.locator('.movie-tile').filter({ hasText: title })).toHaveCount(0);
    await page.goto('/');
    await page.locator('#primary article.type-movie h2.entry-title', { hasText: title }).click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.getByRole('button', { name: 'Add to Next Up', exact: true })).toBeVisible();
  });

  test('unwatching a Next up film leaves it in Next up', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await addToLibrary(page, { watched: true, rating: 4 });
    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.locator('.abh-library-tile-title').first().click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.getByRole('button', { name: 'Remove from Next Up' })).toBeVisible();
    const journal = page.locator('.movie-page-hero-journal');
    await journal.locator('.movie-page-hero-journal-open').first().click();
    await journal.locator('label.abh-library-unwatched').click();
    await journal.locator('button[type="submit"]').click();
    await expect(page.getByRole('button', { name: 'Unwatched' })).toBeVisible({ timeout: 15_000 });
    await expect(page.getByRole('button', { name: 'Remove from Next Up' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Added to Someday Stack' })).toHaveCount(0);
  });

  test('My Stuff shows a scrollable log calendar with a full calendar link', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/');
    const row = page.locator('.abh-mystuff-cal');
    await expect(row).toBeVisible();
    await expect(row.getByRole('link', { name: 'Full watch log' })).toHaveAttribute('href', /view=viewings/);
    await expect(row.locator('.abh-mystuff-cal-scroll')).toBeVisible();
    await expect(row.locator('.abh-mystuff-cal-day')).toHaveCount(42);
    await expect(row.locator('.abh-mystuff-cal-day.is-today')).toHaveCount(1);
    const more = row.locator('.abh-mystuff-cal-day.is-today button.abh-mystuff-cal-more');
    if (await more.count()) {
      await more.click();
      const pop = page.locator('#abh-log-cal-pop');
      await expect(pop).toHaveClass(/is-open/);
      await expect(pop.locator('.abh-log-cal-item').first()).toBeVisible();
    }
  });

  test('a member can post, edit, and delete a comment, and another member can like it', async ({ browser }, testInfo) => {
    const token = `playwright-comment-${Date.now()}`;
    const edited = `${token} edited`;
    const ownerContext = await memberContext(browser, testInfo);
    const otherContext = await memberContext(browser, testInfo);
    const owner = await ownerContext.newPage();
    const other = await otherContext.newPage();

    await signIn(owner, MEMBER);
    await openWriteup(owner, 0);
    await postComment(owner, token);

    const approved = wp('approve', { ABH_COMMENT_TOKEN: token });
    expect(approved.ids.length).toBeGreaterThan(0);
    await owner.reload();

    const comment = owner.locator('.comment', { hasText: token });
    await comment.getByRole('button', { name: 'Edit' }).click();
    const editor = owner.locator('.comment-content.is-editing textarea');
    await editor.fill(edited);
    await owner.locator('.abh-comment-edit-save').click();
    await expect(owner.locator('.comment', { hasText: edited })).toBeVisible();

    await signIn(other, OTHER);
    await other.goto(owner.url());
    const otherComment = other.locator('.comment', { hasText: edited });
    await otherComment.getByRole('button', { name: 'Like' }).click();
    await expect(otherComment.getByRole('button', { name: 'Unlike' })).toBeVisible();

    const writeupUrl = owner.url();
    await owner.goto('/members/abhplay1/');
    await expect(owner.locator('.abh-profile-activity-item').first()).toContainText('Commented on');
    await expect(owner.locator('.abh-profile-activity-item').first()).toContainText(edited);
    const author = other.locator('.comment', { hasText: edited }).locator('.comment-author a').first();
    await expect(author).toHaveAttribute('href', /\/members\/abhplay1\/?/);
    await owner.goto(writeupUrl);

    owner.once('dialog', (dialog) => dialog.accept());
    await owner.locator('.comment', { hasText: edited }).getByRole('button', { name: 'Delete' }).click();
    await expect(owner.locator('.comment', { hasText: edited })).toHaveCount(0);

    await ownerContext.close();
    await otherContext.close();
  });

  test('a journal entry keeps its rating, notes, format, and a second viewing', async ({ page }) => {
    const notes = 'Local journal note';
    const edited = 'Local journal note edited';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.getByRole('radio', { name: '4 stars', exact: true }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();
    await modal.locator('.abh-library-viewing').first().getByRole('button', { name: 'Today' }).click();
    const format = modal.locator('.abh-library-viewing').first().locator('select.abh-library-viewing-format-input');
    await expect(format.locator('option[value="LaserDisc"]')).toHaveCount(1);
    await expect(format.locator('option[value="Videotape"]')).toHaveCount(1);
    await format.selectOption('Streaming');
    await modal.locator('.abh-library-note-input').first().fill(notes);
    await modal.locator('button[type="submit"]').click();
    await expect(page.locator('.abh-remove-library')).toBeVisible();

    await page.reload();
    const avgLabel = await page.locator('.abh-avg-label').innerText();
    expect(avgLabel).toContain('Site average');
    expect(avgLabel).not.toContain('Your rating');
    expect(avgLabel).not.toMatch(/· \d[\d,]* ratings?/);

    await openLibraryEntry(page);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal.locator('.movie-notes-text')).toHaveText(notes);
    await expect(journal.locator('.journal-viewings strong')).toHaveText('Log');
    await expect(journal.locator('.movie-page-hero-journal-stars [role="img"]')).toHaveAttribute('aria-label', /Rated 4\.0 out of 5/);
    await expect(journal.locator('.journal-viewing-meta')).toContainText('Streaming');
    await expect(journal.locator('a.journal-viewing-date')).toHaveAttribute('href', /view=viewings.*month=/);

    await journal.locator('.movie-page-hero-journal-edit').click();
    const form = journal.locator('form.abh-library-journal');
    await expect(form).toHaveAttribute('data-context', 'edit');
    await expect(form.locator('.abh-library-note-input').first()).toHaveValue(notes);
    await form.locator('.abh-library-note-input').first().fill(edited);
    const addViewing = form.getByRole('button', { name: 'Add watch' });
    await expect(addViewing).toBeEnabled();
    await addViewing.click();
    const second = form.locator('.abh-library-viewing').nth(1);
    const secondToday = second.getByRole('button', { name: 'Today' });
    await expect(secondToday).toBeVisible();
    await secondToday.evaluate((el) => {
      el.scrollIntoView({ block: 'center', inline: 'nearest' });
    });
    await tap(secondToday);
    await second.locator('select.abh-library-viewing-format-input').selectOption('DVD');
    await tap(form.getByRole('button', { name: 'Save' }));

    await expect(page.locator('.movie-notes-text')).toHaveText(edited);
    const viewings = page.locator('.journal-viewing-meta');
    await expect(viewings).toHaveCount(2);
    await expect(viewings.filter({ hasText: 'Streaming' })).toHaveCount(1);
    await expect(viewings.filter({ hasText: 'DVD' })).toHaveCount(1);

    await page.goto('/library/');
    await expect(page.locator('.abh-mystuff-preview img')).toHaveCount(1);
    await watchFilter(page, 'log').click();
    const log = page.locator('.abh-log-calendar');
    // The calendar shows one film per day and hides the rest behind +N.
    // The popup lists every viewing from that day.
    await expect(log.locator('.abh-log-cal-format', { hasText: 'Streaming' })).toHaveCount(1);
    await log.locator('.abh-log-cal-day.is-today button.abh-log-cal-more').click();
    const pop = page.locator('#abh-log-cal-pop');
    await expect(pop).toHaveClass(/is-open/);
    await expect(pop.locator('.abh-log-cal-format', { hasText: 'Streaming' })).toHaveCount(1);
    await expect(pop.locator('.abh-log-cal-format', { hasText: 'DVD' })).toHaveCount(1);
    await expect(log.locator('.abh-log-cal-rating [role="img"]').first()).toHaveAttribute('aria-label', /Rated 4\.0 out of 5/);
  });

  test('a writeup offers empty stars until the film has a rating', async ({ page }) => {
    wp('reset');
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    await expect(page.locator('.abh-library-actions')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Add to Next Up', exact: true })).toBeVisible();
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal).toBeVisible();
    await expect(journal.locator('.movie-page-hero-journal-title')).toHaveText('My journal (private)');
    await expect(journal.locator('.movie-page-hero-journal-view')).toBeVisible();
    await journal.locator('.movie-page-hero-journal-edit').click();
    await journal.locator('label.abh-library-watched').click();
    const stars = journal.locator('.abh-library-stars');
    await expect(stars.getByRole('radio', { name: '3 stars', exact: true })).toHaveAttribute('aria-checked', 'false');
    await tap(stars.getByRole('radio', { name: '3 stars', exact: true }));
    await expect(stars.getByRole('radio', { name: '3 stars', exact: true })).toHaveAttribute('aria-checked', 'true');
    await expect(journal.locator('input[name="watched"][value="1"]')).toBeChecked();
    await journal.locator('.abh-library-note-input').first().fill('Opening night at the Rio.');
    await journal.getByRole('button', { name: 'Today' }).click();
    await journal.locator('button[type="submit"]').click();

    await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });
    await expect(page.locator('.abh-member-stars')).toHaveCount(0);
    await openLibraryEntry(page);
    await expect(page.locator('.movie-page-hero-journal-stars [role="img"]')).toHaveAttribute('aria-label', /Rated 3\.0 out of 5/);
  });

  test('stars on a saved but unrated film reach that journal', async ({ page }) => {
    wp('reset');
    await signIn(page, MEMBER);
    await openWriteup(page, 1);

    // A member can log a viewing without rating it, and the writeup keeps
    // offering the stars until they do.
    const writeupUrl = page.url();
    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.goto(writeupUrl);
    const editor = page.locator('.movie-page-hero-journal');
    await editor.locator('.movie-page-hero-journal-edit').click();
    await editor.locator('label.abh-library-watched').click();
    await editor.locator('.abh-library-note-input').first().fill('Logged without a rating.');
    await editor.getByRole('button', { name: 'Today' }).click();
    await editor.locator('button[type="submit"]').click();
    await page.goto(writeupUrl);

    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal.locator('.movie-page-hero-journal-view')).toContainText('Logged without a rating.');
    await journal.locator('.movie-page-hero-journal-edit').click();
    await expect(journal.locator('.abh-library-note-input').first()).toHaveValue('Logged without a rating.');
    await tap(journal.getByRole('radio', { name: '4 stars', exact: true }));
    await expect(journal.getByRole('radio', { name: '4 stars', exact: true })).toHaveAttribute('aria-checked', 'true');
    await journal.locator('button[type="submit"]').click();
    await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });
    await page.reload();
    await expect(page.locator('.movie-page-hero-journal-stars [role="img"]')).toHaveAttribute('aria-label', /Rated 4\.0 out of 5/);
  });

  test('notes repeat, keep a live link, and name the video on Play', async ({ page }) => {
    const first = 'Watch https://youtu.be/dfeUzm6KF4g tonight.';
    const second = 'Read www.example.com afterwards.';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.getByRole('radio', { name: '1 star', exact: true }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();

    const rows = modal.locator('.abh-library-note-row');
    const addNote = modal.getByRole('button', { name: 'Add note' });
    await expect(rows).toHaveCount(1);
    // The button stays inert until the row above it holds something (canAddNote),
    // so the first blank row leaves it disabled.
    await expect(addNote).toBeDisabled();
    // The header is gone for good: the placeholder names the field, so a
    // "Notes, Links, or Videos" heading above it only repeated it.
    await expect(modal.locator('.abh-library-notes-title')).toHaveCount(0);
    await expect(rows.first().locator('.abh-library-note-input')).toHaveAttribute(
      'placeholder',
      'Note, link, or video URL'
    );
    // Publishing a note as a comment is opt-in per row, so a saved note stays
    // private until the member ticks its own box.
    const postBoxes = modal.getByRole('checkbox', { name: 'Post as public comment' });
    await expect(postBoxes).toHaveCount(1);
    await expect(postBoxes).not.toBeChecked();
    // An empty row has nothing to publish, so its opt-in sits inert until the
    // member types into it.
    await expect(postBoxes).toBeDisabled();
    // A lone note has nothing to sort against, so its grip stays out of sight
    // until a second row gives it a job.
    const grips = modal.locator('.abh-library-note-handle');
    await expect(grips).toHaveCount(1);
    await expect(grips.first()).toBeHidden();

    // A URL only becomes a link once it is a full address, so a bare domain is
    // flagged with the required format as it is typed, then cleared once the
    // note holds a usable address.
    const hint = modal.locator('.abh-library-note-hint');
    await expect(hint).toBeHidden();
    await rows.first().locator('.abh-library-note-input').fill('anywherebuthollywood.com');
    await expect(hint).toBeVisible();
    await expect(hint).toContainText('Make sure your link starts with "https://" or "www."');
    // The theme stamps text-transform:uppercase onto .abh-library-notes, which
    // the hint would otherwise inherit; guard the reset so the message does not
    // start shouting in capitals.
    await expect(hint).toHaveCSS('text-transform', 'none');
    await expect(rows.first()).toHaveClass(/is-invalid/);
    // The hint lives below the note field, so the sheet must keep it inside the
    // scroll area: pinning the tapped field to the bottom edge (revealJournalFocus)
    // must not push the hint past it, where the on-screen keyboard would cover it.
    const hintBox = await hint.boundingBox();
    const scrollBox = await modal.locator('.abh-library-journal-scroll').boundingBox();
    expect(hintBox.y + hintBox.height).toBeLessThanOrEqual(scrollBox.y + scrollBox.height + 1);

    await rows.first().locator('.abh-library-note-input').fill(first);
    await expect(hint).toBeHidden();
    await expect(rows.first()).not.toHaveClass(/is-invalid/);
    await expect(addNote).toBeEnabled();
    // The row holds a note now, so its opt-in answers to the member.
    await expect(postBoxes).toBeEnabled();
    await addNote.click();
    await expect(rows).toHaveCount(2);
    // Rows added by the button are cloned from the same template, so the copy
    // matches, opt-in included.
    await expect(rows.nth(1).locator('.abh-library-note-input')).toHaveAttribute(
      'placeholder',
      'Note, link, or video URL'
    );
    await expect(postBoxes).toHaveCount(2);
    await expect(postBoxes.nth(1)).not.toBeChecked();
    // The copy arrives empty, so its opt-in is inert until it gets a note too.
    await expect(postBoxes.nth(1)).toBeDisabled();
    await rows.nth(1).locator('.abh-library-note-input').fill(second);
    await expect(postBoxes.nth(1)).toBeEnabled();

    // The grip sorts rows. notes[] is submitted in DOM order, so moving a row is
    // the whole feature: no separate order field to save or keep in sync.
    await expect(grips).toHaveCount(2);
    await expect(grips.first()).toBeVisible();
    await expect(grips.nth(1)).toBeVisible();
    async function dragRow(from, to) {
      const grip = rows.nth(from).locator('.abh-library-note-handle');
      await grip.scrollIntoViewIfNeeded();
      const gripBox = await grip.boundingBox();
      const targetBox = await rows.nth(to).locator('.abh-library-note-input').boundingBox();
      const above = to < from;
      await page.mouse.move(gripBox.x + gripBox.width / 2, gripBox.y + gripBox.height / 2);
      await page.mouse.down();
      await page.mouse.move(
        targetBox.x + targetBox.width / 2,
        above ? targetBox.y + 2 : targetBox.y + targetBox.height - 2,
        { steps: 8 }
      );
      await page.mouse.up();
    }

    // Keyboard: the focused grip moves its row with the arrow keys.
    await grips.nth(1).focus();
    await page.keyboard.press('ArrowUp');
    await expect(rows.first().locator('.abh-library-note-input')).toHaveValue(second);
    await expect(rows.nth(1).locator('.abh-library-note-input')).toHaveValue(first);
    await page.keyboard.press('ArrowDown');
    await expect(rows.first().locator('.abh-library-note-input')).toHaveValue(first);
    await expect(rows.nth(1).locator('.abh-library-note-input')).toHaveValue(second);

    // Pointer drag (mouse or touch) moves a row the same way.
    await dragRow(1, 0);
    await expect(rows.first().locator('.abh-library-note-input')).toHaveValue(second);
    await expect(rows.nth(1).locator('.abh-library-note-input')).toHaveValue(first);
    await dragRow(0, 1);
    await expect(rows.first().locator('.abh-library-note-input')).toHaveValue(first);
    await expect(rows.nth(1).locator('.abh-library-note-input')).toHaveValue(second);

    await modal.locator('button[type="submit"]').click();
    await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });

    await openLibraryEntry(page);
    const notes = page.locator('.movie-notes-text');
    // One row per paragraph, not the old lead + pull-quote pairing.
    await expect(notes.locator('p')).toHaveCount(2);
    await expect(notes.locator('p').first()).toContainText('Watch');
    await expect(notes.locator('p').first()).toContainText('tonight.');
    await expect(notes.locator('p').nth(1)).toHaveText(second);
    // The view page calls the section Notebook (the CSS uppercases it).
    await expect(page.locator('.movie-notes strong')).toHaveText('Notebook');

    const link = notes.locator('a.abh-note-link', { hasText: 'www.example.com' });
    await expect(link).toHaveAttribute('href', 'https://www.example.com');
    await expect(link).toHaveAttribute('target', '_blank');

    const embed = notes.locator('.abh-note-embed');
    await expect(embed).toHaveAttribute('data-embed-src', /youtube-nocookie\.com\/embed\/dfeUzm6KF4g/);
    await expect(embed.locator('iframe')).toHaveCount(0);
    // The Play control carries the video name (oEmbed title, else the provider).
    await expect(embed.locator('.abh-note-embed-name')).not.toBeEmpty();
    await expect(embed.locator('.abh-note-embed-hint')).toHaveText('Play video');
    await expect(embed.locator('.abh-note-embed-play')).toHaveAttribute('aria-label', /^Play video: /);

    await embed.locator('.abh-note-embed-play').click();
    const lightbox = page.locator('#abh-trailer-lightbox');
    await expect(lightbox).toBeVisible();
    const frame = lightbox.locator('iframe.movie-trailer-frame');
    await expect(frame).toHaveCount(1);
    await expect(frame).toHaveAttribute('src', /youtube-nocookie\.com\/embed\/dfeUzm6KF4g/);
    await expect(embed.locator('.abh-note-embed-play')).toBeVisible();
    await page.getByRole('button', { name: 'Close video' }).click();
    await expect(lightbox).toBeHidden();
    await expect(lightbox.locator('iframe')).toHaveCount(0);
    await expect(embed.locator('.abh-note-embed-play')).toBeVisible();

    // Both rows round-trip back into the editor.
    const journal = page.locator('.movie-page-hero-journal');
    await journal.locator('.movie-page-hero-journal-edit').click();
    const editRows = journal.locator('.abh-library-note-row');
    await expect(editRows).toHaveCount(2);
    await expect(editRows.first().locator('.abh-library-note-input')).toHaveValue(first);
    await expect(editRows.nth(1).locator('.abh-library-note-input')).toHaveValue(second);
  });

  test('a journal note can be published as a public comment, once', async ({ page, browser }, testInfo) => {
    const note = `Playwright note comment ${Date.now()}`;
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.getByRole('radio', { name: '1 star', exact: true }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();

    // Ticking a row's opt-in is the one difference between a private note and a
    // comment: the note is saved either way, and the comment is a copy of it.
    const row = modal.locator('.abh-library-note-row').first();
    const postBox = row.getByRole('checkbox', { name: 'Post as public comment' });
    // There is nothing to publish yet, so the opt-in waits for the note.
    await expect(postBox).toBeDisabled();
    await row.locator('.abh-library-note-input').fill(note);
    await expect(postBox).toBeEnabled();
    await postBox.check();
    // Clearing the note takes the tick with it: a note that is gone has no
    // comment to offer, so the box goes back to being inert and unticked.
    await row.locator('.abh-library-note-input').fill('');
    await expect(postBox).not.toBeChecked();
    await expect(postBox).toBeDisabled();
    await row.locator('.abh-library-note-input').fill(note);
    await expect(postBox).toBeEnabled();
    await postBox.check();
    await modal.locator('button[type="submit"]').click();

    // The report sits beside Save, and the sheet waits for the member to read it
    // rather than closing on a save that acted on another page.
    const notice = modal.locator('.abh-journal-notice');
    await expect(notice).toBeVisible();
    await expect(notice).toContainText('Posted as a comment.');
    // A member's first comment has no approved comment behind it, so moderation
    // holds it, and an unapproved comment is not in the public list yet: the
    // report says so and holds the link back instead of pointing at a thread
    // without it.
    await expect(notice).toContainText('awaiting moderation');
    await expect(notice.locator('a')).toHaveCount(0);
    // The note is still the note, and the row has nothing left to do, so its
    // opt-in clears.
    await expect(row.locator('.abh-library-note-input')).toHaveValue(note);
    await expect(postBox).not.toBeChecked();

    const approved = wp('approve', { ABH_COMMENT_TOKEN: note });
    expect(approved.ids.length).toBe(1);

    // Saving the same note again finds that comment instead of posting a second
    // one, and now that it is approved the report links to it.
    await postBox.check();
    await modal.locator('button[type="submit"]').click();
    await expect(notice).toContainText('Already posted as a comment.');
    await expect(notice.getByRole('link', { name: 'View comment' })).toHaveAttribute(
      'href',
      new RegExp(`#comment-${approved.ids[0]}$`)
    );
    await expect(postBox).not.toBeChecked();
    expect(wp('approve', { ABH_COMMENT_TOKEN: note }).ids.length).toBe(1);

    // It is a public comment on the movie: the author sees it once the page is
    // reloaded, and so does a member who never opened the journal.
    await page.reload();
    await expect(page.locator('.comment', { hasText: note })).toHaveCount(1);
    const movieUrl = page.url();

    const otherContext = await memberContext(browser, testInfo);
    const other = await otherContext.newPage();
    await signIn(other, OTHER);
    await other.goto(movieUrl);
    await expect(other.locator('.comment', { hasText: note })).toHaveCount(1);

    await otherContext.close();
  });

  test('opening one video folds the last one away', async ({ page }) => {
    const watch = 'https://youtu.be/dfeUzm6KF4g';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.getByRole('radio', { name: '1 star', exact: true }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();
    const rows = modal.locator('.abh-library-note-row');
    await rows.first().locator('.abh-library-note-input').fill(`First ${watch}`);
    await modal.getByRole('button', { name: 'Add note' }).click();
    await rows.nth(1).locator('.abh-library-note-input').fill(`Second ${watch}`);
    await modal.locator('button[type="submit"]').click();
    await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });

    await openLibraryEntry(page);
    const embeds = page.locator('.movie-notes .abh-note-embed');
    await expect(embeds).toHaveCount(2);

    const lightbox = page.locator('#abh-trailer-lightbox');
    await embeds.first().locator('.abh-note-embed-play').click();
    await expect(lightbox).toBeVisible();
    await expect(lightbox.locator('iframe')).toHaveCount(1);
    await embeds.nth(1).locator('.abh-note-embed-play').click();
    await expect(lightbox).toBeVisible();
    await expect(lightbox.locator('iframe')).toHaveCount(1);
    await expect(embeds.first().locator('.abh-note-embed-play')).toBeVisible();
    await expect(embeds.nth(1).locator('.abh-note-embed-play')).toBeVisible();
  });

  test('a note video opens in a lightbox', async ({ page }) => {
    const watch = 'https://youtu.be/dfeUzm6KF4g';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    await page.getByRole('button', { name: 'Add to Next Up', exact: true }).click();
    await expect(page).toHaveURL(/\/library\/?(\?|$)/, { timeout: 15_000 });
    await page.getByRole('radio', { name: '1 star', exact: true }).click();
    const modal = page.locator('#abh-library-journal-modal');
    await expect(modal).toBeVisible();
    await modal.locator('.abh-library-note-row').first().locator('.abh-library-note-input').fill(watch);
    await modal.locator('button[type="submit"]').click();
    await expect(page.locator('.abh-remove-library')).toBeVisible({ timeout: 15_000 });
    await openLibraryEntry(page);

    const embed = page.locator('.movie-notes .abh-note-embed');
    const lightbox = page.locator('#abh-trailer-lightbox');
    await embed.locator('.abh-note-embed-play').click();
    await expect(lightbox).toBeVisible();
    await expect(lightbox.locator('iframe.movie-trailer-frame')).toHaveCount(1);
    await expect(embed.locator('.abh-note-embed-play')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(lightbox).toBeHidden();
    await embed.locator('.abh-note-embed-play').click();
    await page.getByRole('button', { name: 'Close video' }).click();
    await expect(lightbox).toBeHidden();
  });

  test('three members set the public average', async ({ page, browser }, testInfo) => {
    const movie = wp('unrated');
    if (movie.error) {
      throw new Error(movie.error);
    }
    const steps = [
      { login: MEMBER, stars: 5, avg: '5.0', count: 1 },
      { login: OTHER, stars: 3, avg: '4.0', count: 2 },
      { login: THIRD, stars: 1, avg: '3.0', count: 3 },
    ];
    let previous = null;

    for (const step of steps) {
      await signIn(page, step.login);
      await page.goto(movie.path);
      await expect(page.locator('h1.movie-page-title')).toContainText(movie.title);
      if (previous) {
        // A film that already has an average shows it above stars this member
        // has not given yet, and the row under it names itself instead of
        // reading as a second copy of the average.
        await expectAverage(page, previous.avg);
        await expect(page.locator('.movie-page-hero-journal')).toBeVisible();
      }
      await rateMovie(page, step.stars);
      await page.reload();
      await expectAverage(page, step.avg, `${step.stars}.0`);
      await signOut(page);
      await expectSignedOut(page);
      previous = step;
    }

    const guestContext = await memberContext(browser, testInfo);
    const guest = await guestContext.newPage();
    await guest.goto(movie.path);
    await expect(guest.locator('h1.movie-page-title')).toContainText(movie.title);
    await expectAverage(guest, '3.0');
    // The guest row keeps its own label under the average, so two rows of stars
    // never read as one another.
    await expect(guest.locator('.abh-rate-label')).toHaveText('Rate this film');
    await guestContext.close();
  });

  // WordPress deletes accounts without touching our tables, so the plugin's
  // deleted_user hook owns the cleanup. A row left behind keeps counting toward
  // a film's average while no page can ever say whose rating it was.
  test('deleting a member takes their rating out of the film', async ({ page }) => {
    const rater = wp('temp-rater');
    if (rater.error) {
      throw new Error(rater.error);
    }
    // The throwaway account holds the film's only rating, so nothing but its
    // deletion can move the average. It also left a like and a follow behind.
    expect(rater.stats.count).toBe(1);
    expect(rater.viewings).toBe(1);

    try {
      await page.goto(rater.path);
      await expectAverage(page, '5.0');

      const after = wp('delete-temp-rater');
      expect(after.deleted).toBe(1);
      expect(after.viewings_before).toBe(1);
      expect(after.rows_left).toBe(0);
      expect(after.viewings_left).toBe(0);
      expect(after.stats.count).toBe(0);
      expect(after.meta.count).toBe(0);
      // The other two tables holding a member by id go with the account, and
      // the follower list cached for the member they followed is dropped.
      expect(after.likes_before).toBeGreaterThan(0);
      expect(after.likes_left).toBe(0);
      expect(after.follows_before).toBe(1);
      expect(after.follows_left).toBe(0);
      expect(after.cache_busted).toBe(1);

      // The query string keeps any page cache from answering with the old HTML.
      await page.goto(`${rater.path}?after=delete`);
      await expect(page.locator('.abh-avg-rating')).toHaveCount(0);
    } finally {
      wp('delete-temp-rater');
    }
  });

  // Rows stranded before that hook existed (or by a straight database edit) are
  // what the sweep is for; it has to drop them and rebuild the film's average.
  test('the orphan sweep drops rows for accounts that are gone', async () => {
    const made = wp('orphan-rating');
    if (made.error) {
      throw new Error(made.error);
    }
    expect(made.stats.count).toBe(1);

    const swept = wp('sweep-orphans');
    expect(swept.swept).toBeGreaterThanOrEqual(3);
    expect(swept.rows_left).toBe(0);
    expect(swept.likes_left).toBe(0);
    expect(swept.follows_left).toBe(0);
    expect(swept.stats.count).toBe(0);
    expect(swept.meta.count).toBe(0);
  });

  test('a member can reply to a comment', async ({ page }) => {
    const token = `playwright-thread-${Date.now()}`;
    const reply = `${token} reply`;
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await postComment(page, token);
    expect(wp('approve', { ABH_COMMENT_TOKEN: token }).ids.length).toBeGreaterThan(0);
    await page.reload();

    const comment = page.locator('.comment', { hasText: token }).first();
    await comment.getByRole('link', { name: 'Reply' }).click();
    await expect(page.locator('#respond')).toContainText('Reply to');
    await postComment(page, reply);
    expect(wp('approve', { ABH_COMMENT_TOKEN: reply }).ids.length).toBeGreaterThan(0);
    await page.reload();
    const replyComment = page.locator('li.comment.depth-2', { hasText: reply });
    await expect(replyComment).toBeVisible();
    await expect(replyComment.locator('xpath=ancestor::ol[contains(@class,"children")]')).toHaveCount(1);
  });

  test('comment sort changes the thread order', async ({ browser }, testInfo) => {
    const older = `playwright-sort-older-${Date.now()}`;
    const newer = `playwright-sort-newer-${Date.now()}`;
    const ownerContext = await memberContext(browser, testInfo);
    const otherContext = await memberContext(browser, testInfo);
    const owner = await ownerContext.newPage();
    const other = await otherContext.newPage();

    await signIn(owner, MEMBER);
    await openWriteup(owner, 0);
    await postComment(owner, older);
    expect(wp('approve', { ABH_COMMENT_TOKEN: older }).ids.length).toBeGreaterThan(0);

    await owner.reload();
    await postComment(owner, newer);
    expect(wp('approve', { ABH_COMMENT_TOKEN: newer }).ids.length).toBeGreaterThan(0);
    await owner.reload();

    await signIn(other, OTHER);
    await other.goto(owner.url());
    const liked = other.locator('li.comment.depth-1', { hasText: older });
    await liked.getByRole('button', { name: 'Like' }).click();
    await expect(liked.getByRole('button', { name: 'Unlike' })).toBeVisible();

    await owner.reload();
    const threads = owner.locator('#comments ol.comment-list > li.comment');
    const sort = owner.locator('#abh-comment-sort-dropdown');
    // The writeup also carries older comments of its own, including the
    // Facebook threads synced onto the front page, so these two are not the
    // first threads on the page. Assert where they sit relative to each other.
    await expect(threads.filter({ hasText: older })).toHaveCount(1);
    await expect(threads.filter({ hasText: newer })).toHaveCount(1);
    const order = () =>
      threads.evaluateAll(
        (els, [first, second]) => {
          const text = els.map((el) => el.textContent || '');
          return {
            older: text.findIndex((row) => row.includes(first)),
            newer: text.findIndex((row) => row.includes(second)),
          };
        },
        [older, newer]
      );
    const expectBefore = async (before, after) => {
      await expect
        .poll(async () => {
          const at = await order();
          return at[before] >= 0 && at[after] >= 0 && at[before] < at[after];
        })
        .toBe(true);
    };

    // A fresh context has no stored preference, so the toolbar defaults to Newest.
    await expect(sort).toHaveValue('newest');
    await expectBefore('newer', 'older');
    await sort.selectOption('newest');
    await expectBefore('newer', 'older');
    await sort.selectOption('oldest');
    await expectBefore('older', 'newer');
    await sort.selectOption('top');
    await expectBefore('older', 'newer');

    await ownerContext.close();
    await otherContext.close();
  });

  test('signing out returns home and My Library requires sign-in', async ({ page }) => {
    await signIn(page, MEMBER);
    await signOut(page);
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expectSignedOut(page);
    await openMyLibrary(page);
    await expect(page).toHaveURL(/\/login\/?/);
    expect(decodeURIComponent(page.url())).toContain('/library');
  });
});
