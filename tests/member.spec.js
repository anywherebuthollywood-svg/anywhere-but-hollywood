const { test, expect } = require('@playwright/test');
const { clickFeaturedPoster, clickLibrarySort, clickShelfNav, closeMyStuff, expectNoStaffEditLinks, expectSignedIn, expectSignedOut, mobileNav, newAbhContext, openHeaderSearch, openMyLibrary, openMyStuff, phoneHeader, revealLibraryAvail, revealLibrarySort, signIn, signOut, tap } = require('./support/nav');
const {
  inplaceNoteRow,
  inplaceShareBox,
  inplaceWatchRow,
  journalAddNote,
  journalAddWatch,
  pickJournalFormat,
  saveJournalInplace,
  startJournalNote,
  startJournalWatch,
  watchMovieReload,
} = require('./support/journal');
const { execFileSync } = require('node:child_process');

const MEMBER = 'abhplay1';
const OTHER = 'abhplay2';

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

function journalPlace(page) {
  return page.locator('.movie-page-hero-journal-place');
}

function journalShelfLink(page) {
  return page.locator('.movie-page-hero-journal-shelf .movie-page-hero-journal-shelf-link');
}

function journalSomeday(page) {
  // The bookmark is named Someday until the film is saved, then Remove from library.
  return journalPlace(page).locator('button.abh-taste-someday, button.movie-page-hero-journal-someday').first();
}

async function unseeToSomeday(page) {
  const pending = page.waitForEvent('dialog', { timeout: 8_000 }).then((dialog) => {
    expect(dialog.message()).toContain('Someday Stack');
    return dialog.accept();
  });
  const reloaded = watchMovieReload(page);
  await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).evaluate((el) => el.click());
  await pending;
  await reloaded;
}

async function saveToSomeday(page) {
  const btn = journalSomeday(page);
  const place = journalPlace(page);
  const saw = place.getByRole('button', { name: 'Saw it', exact: true });
  const loved = place.getByRole('button', { name: 'Saw it, loved it!', exact: true });
  const fromWatched =
    ((await saw.count()) > 0 && (await saw.evaluate((el) => el.classList.contains('abh-icon-btn-active')))) ||
    ((await loved.count()) > 0 && (await loved.evaluate((el) => el.classList.contains('abh-icon-btn-active'))));
  if (fromWatched) {
    page.once('dialog', (dialog) => dialog.accept());
  }
  const reloaded = watchMovieReload(page);
  await btn.evaluate((el) => el.click());
  await expect(journalSomeday(page)).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
  await reloaded;
  await expect(journalSomeday(page)).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
}

async function hoverTileActions(tile) {
  const poster = tile.locator('.abh-library-tile-poster');
  await poster.evaluate((el) => el.scrollIntoView({ block: 'nearest', inline: 'nearest' }));
  const canHover = await tile.evaluate(() => window.matchMedia('(hover: hover)').matches);
  if (canHover) {
    await tile.hover({ force: true });
    await poster.hover({ force: true });
    await tile.evaluate((el) => el.classList.add('is-poster-peek'));
  } else if (!(await tile.evaluate((el) => el.classList.contains('is-poster-peek')))) {
    // Phone listings open the movie on the first poster tap, so reveal hover
    // chrome the same way desktop hover does instead of clicking through.
    await tile.evaluate((el) => el.classList.add('is-poster-peek'));
    await expect(tile).toHaveClass(/is-poster-peek/);
  }
  const actions = tile.locator('.abh-taste-actions');
  await expect(actions).toBeAttached();
  await expect(actions.locator('.abh-icon-btn')).toHaveCount(4);
  return actions;
}

async function moveOver(locator) {
  const box = await locator.boundingBox();
  expect(box).toBeTruthy();
  await locator.page().mouse.move(box.x + box.width / 2, box.y + box.height / 2);
}

async function expectListingHoverChrome(tile) {
  const actions = await hoverTileActions(tile);
  await expect(actions.locator('.abh-icon-btn')).toHaveCount(4);
  const someday = actions.locator('.abh-icon-btn').nth(0);
  const nextUp = actions.locator('.abh-icon-btn').nth(1);
  const sawIt = actions.locator('.abh-icon-btn').nth(2);
  const loved = actions.locator('.abh-icon-btn').nth(3);
  await expect(someday).toBeAttached();
  await expect(nextUp).toBeAttached();
  await expect(sawIt).toBeAttached();
  await expect(loved).toBeAttached();
  await expect(someday).toHaveAttribute('aria-pressed', /^(true|false)$/);
  await expect(nextUp).toHaveAttribute('aria-pressed', /^(true|false)$/);
  await expect(sawIt).toHaveAttribute('aria-pressed', /^(true|false)$/);
  await expect(loved).toHaveAttribute('aria-pressed', /^(true|false)$/);
  const poster = tile.locator('.abh-library-tile-poster');
  const posterBox = await poster.boundingBox();
  const posterAvail = poster.locator('.abh-taste-avail');
  if (await posterAvail.count()) {
    await expect(posterAvail).toBeVisible();
    const availBox = await posterAvail.boundingBox();
    expect(availBox.y).toBeLessThan(posterBox.y + posterBox.height * 0.35);
    expect(availBox.x).toBeLessThan(posterBox.x + posterBox.width * 0.5);
  }
  if (await tile.locator('.abh-syn-preview').count()) {
    await expect(tile.locator('.abh-taste-listing-cue')).toBeVisible();
    await expect(tile.locator('.abh-syn-preview')).toHaveCSS('display', 'flex');
    const cueBox = await tile.locator('.abh-taste-listing-cue').boundingBox();
    expect(cueBox.x + cueBox.width / 2).toBeGreaterThan(posterBox.x + posterBox.width * 0.5);
  }
  const play = tile.locator('.abh-taste-trailer');
  if (await play.count()) {
    await expect(play).toBeVisible();
    await expect(play).toHaveCSS('opacity', '1');
    if (!mobileNav(tile.page())) {
      await moveOver(play);
      await expect(play.locator('.abh-icon-tip')).toHaveText('Trailer');
      await expect(play.locator('.abh-icon-tip')).toBeVisible();
      await expect(tile.locator('.abh-syn-preview')).toHaveCSS('visibility', 'hidden');
      await moveOver(tile.locator('.abh-taste-listing-cue'));
      await expect(tile.locator('.abh-syn-preview')).toHaveCSS('visibility', 'visible');
    }
  } else if (await tile.locator('.abh-syn-preview').count()) {
    await expect(tile.locator('.abh-syn-preview')).toHaveCSS('visibility', 'visible');
  }
  return actions;
}

async function hoverHomePickActions(pick) {
  await pick.locator('.abh-shelf-box').hover();
  const actions = pick.locator('.abh-taste-actions');
  await expect(actions).toBeVisible();
  await pick.evaluate((el) => new Promise((resolve) => {
    const done = () => resolve();
    el.addEventListener('transitionend', done, { once: true });
    setTimeout(done, 280);
  }));
  await expect(actions).toBeVisible();
  return actions;
}

async function clickHomePickAction(pick, name) {
  const actions = await hoverHomePickActions(pick);
  const btn = actions.getByRole('button', { name, exact: true });
  await expect(btn).toBeVisible();
  await btn.evaluate((el) => el.click());
  return actions;
}

async function addToLibrary(page, options = {}) {
  await saveToSomeday(page);
  await page.goto('/library/').catch(async (err) => {
    if (!String(err.message || '').includes('ERR_ABORTED')) throw err;
    await page.waitForLoadState('load').catch(() => {});
    await page.goto('/library/');
  });
  if (!options.watched) return;
  await page.locator('.abh-library-tile-title').first().click();
  await expect(page).toHaveURL(/\/movie\//);
  const journal = page.locator('.movie-page-hero-journal');
  await startJournalWatch(page);
  await journal.getByRole('button', { name: 'Today' }).click();
  await saveJournalInplace(page, journal);
}

// The desk draws Someday Stack and Watched. Next up lives in the header strip
// (four slots) and on its own list. Counts still move when a film changes shelf.
function deskRow(page, name) {
  return page.locator('.abh-mystuff-row').filter({ has: page.locator('.abh-mystuff-row-title', { hasText: name }) });
}

function homeShelf(page) {
  return page.locator('.abh-shelf.is-home');
}

function homePicks(shelf) {
  return shelf.locator('.abh-shelf-pick:not(.abh-shelf-picks-ghost)');
}

async function waitForPicksStep(shelf) {
  await shelf.evaluate((el) => new Promise((resolve) => {
    const start = Date.now();
    const tick = () => {
      if (!el._picksStepLock || Date.now() - start > 1500) resolve();
      else requestAnimationFrame(tick);
    };
    tick();
  }));
}

async function advanceHomePicks(shelf, timeout = 20000) {
  const now = shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box');
  const label = await now.getAttribute('aria-label');
  await waitForPicksStep(shelf);
  await shelf.locator('.abh-shelf-picks-clear').click();
  await expect(now).not.toHaveAttribute('aria-label', label, { timeout });
}

function nextUpModalTapes(page) {
  return page.locator('#abh-nextup-modal .abh-shelf-box');
}

async function openNextUpModal(page) {
  await page.evaluate(() => {
    if (typeof window.abhOpenNextUpModal === 'function') {
      window.abhOpenNextUpModal();
    }
  });
  await expect(page.locator('#abh-nextup-modal')).toBeVisible();
}

async function openQueueableWriteup(page) {
  const someday = journalSomeday(page);
  for (let index = 0; index < 10; index += 1) {
    const title = await openWriteup(page, index);
    if ((await someday.count()) && !(await someday.evaluate((el) => el.classList.contains('abh-icon-btn-active')))) {
      return title;
    }
  }
  throw new Error('Every writeup on the front page is already in the library.');
}

async function postComment(page, text) {
  wp('release');
  await page.locator('#comment').fill(text);
  await page.getByRole('button', { name: 'Post' }).click();
  await expect(page).not.toHaveURL(/wp-comments-post\.php/);
  await expect(page.locator('.comment-content', { hasText: text })).toBeVisible();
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
    const bar = document.querySelector('.abh-top-bar') || document.querySelector('.navigation-outer-wrapper');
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
  test.setTimeout(90_000);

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
    await expect(page).toHaveURL(/\/library\/?(\?|$)/);
    await expect(page.locator('#primary .abh-discovery-tabs')).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'Picks and shelves' })).toHaveCount(0);
    const stuff = await openMyStuff(page);
    const pinMenu = stuff.getByRole('link', { name: /^Pinboard/ });
    if (await pinMenu.isVisible()) {
      await expect(pinMenu).toBeVisible();
    } else {
      await expect(page.locator('.header-library-invite-pin')).toBeVisible();
    }
    await closeMyStuff(page);
    await expect(page.getByRole('link', { name: 'My Calendar' })).toHaveCount(0);
  });

  test('the library does not show a Picks preview above the shelf tabs', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1');
    await expect(page.locator('.abh-picks-peek')).toHaveCount(0);
    await expect(page.locator('#abh-library-someday-label')).toHaveText('Someday Stack');
    await expect(page.getByRole('group', { name: 'Library shelves' })).toHaveCount(0);
  });

  test('the library, the log and the collection each name themselves in the title', async ({ page }) => {
    await signIn(page, MEMBER);

    // One shortcode, three views: the tab, a bookmark and a shared link all
    // used to say whichever page they were on, never which view.
    await page.goto('/library/');
    await expect(page).toHaveTitle(/^Library\b/);

    await page.goto('/library/?tab=journal');
    await expect(page).toHaveTitle(/^My Journal\b/);

    await page.goto('/library/?view=viewings');
    await expect(page).toHaveTitle(/^Watch Log\b/);

    await page.goto('/library/?view=collection');
    await expect(page).toHaveTitle(/^Collection\b/);

    await page.goto('/library/?view=missing');
    await expect(page).toHaveTitle(/^Missing editions\b/);
  });

  test('movie page leads with journal actions and watch options', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    const watch = page.locator('.movie-page-watch');
    const about = page.locator('.movie-page-about');
    await expect(journal).toBeVisible();
    const movieNav = page.locator('.abh-movie-loop-head').getByRole('navigation', { name: 'Picks and shelves' });
    await expect(movieNav).toBeVisible();
    await expect(movieNav.locator('.abh-loop-nav-picks')).toBeVisible();
    await expect(movieNav.locator('.abh-loop-nav-featured')).toBeVisible();
    await expect(movieNav.locator('.abh-loop-nav-someday')).toBeHidden();
    await openMyStuff(page);
    const stuff = page.locator('.abh-my-stuff-menu');
    await expect(stuff.getByRole('link', { name: 'Someday Stack', exact: true })).toHaveCount(0);
    await expect(stuff.getByRole('link', { name: 'Saw it', exact: true })).toHaveCount(0);
    await expect(stuff.getByRole('link', { name: 'Pinboard', exact: true })).toHaveCount(0);
    await expect(stuff.getByRole('link', { name: /^Streaming/ })).toBeVisible();
    await closeMyStuff(page);
    await expect(movieNav.locator('.is-current, [aria-current="page"]')).toHaveCount(0);
    await expect(page.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);
    const place = journalPlace(page);
    await expect(place.locator('.abh-icon-btn')).toHaveCount(4);
    await expect(place.locator('.abh-icon-pair-rule')).toHaveCount(0);
    await expect(journal.locator('.movie-page-hero-journal-place')).toHaveCount(0);
    await expect(page.locator('.movie-page-hero-poster .movie-page-hero-journal-place')).toHaveCount(1);
    await expect(journal.locator('.movie-page-hero-journal-title')).toHaveText('Journal');
    await expect(journal.locator('.movie-page-hero-journal-lock')).toBeVisible();
    const placeBox = await place.boundingBox();
    const posterBox = await page.locator('.movie-page-hero .poster-hero').boundingBox();
    const firstIcon = await place.locator('.abh-icon-btn').nth(0).boundingBox();
    const secondIcon = await place.locator('.abh-icon-btn').nth(1).boundingBox();
    expect(placeBox).toBeTruthy();
    expect(posterBox).toBeTruthy();
    expect(firstIcon).toBeTruthy();
    expect(secondIcon).toBeTruthy();
    expect(placeBox.y).toBeGreaterThan(posterBox.y + posterBox.height - 24);
    expect(placeBox.y + placeBox.height).toBeGreaterThan(posterBox.y + posterBox.height);
    await expect(page.locator('.abh-movie-frame-bump')).toBeVisible();
    expect(placeBox.x).toBeGreaterThanOrEqual(posterBox.x - 8);
    expect(placeBox.x + placeBox.width).toBeLessThanOrEqual(posterBox.x + posterBox.width + 8);
    expect(secondIcon.x).toBeGreaterThanOrEqual(firstIcon.x + firstIcon.width - 8);
    await expect(watch).toBeVisible();
    const journalBox = await journal.boundingBox();
    const watchBox = await watch.boundingBox();
    expect(watchBox.y).toBeGreaterThan(journalBox.y);
    if (await about.count()) {
      const aboutBox = await about.boundingBox();
      expect(aboutBox.y).toBeGreaterThan(watchBox.y);
    }
  });

  test('a member can add, open, and remove a library entry', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await expect(journalSomeday(page)).toBeVisible();
    await expect(page.locator('details.abh-disc-add > summary')).toHaveText('Add an edition');
    await addToLibrary(page);
    await page.locator('.abh-library-tile-title', { hasText: title }).click();
    await expect(page).toHaveURL(/\/movie\//);
    await page.waitForLoadState('domcontentloaded');
    await expect(page.locator('#primary')).toContainText(title);
    await expect(page.locator('.movie-page-hero-journal')).toBeVisible();
    await expect(page.getByRole('link', { name: 'View public page', exact: true })).toHaveCount(0);
    // The masthead menu leaves the library out; loop nav is the trip back.
    await expect(page.locator('.abh-top-bar-end .header-account-menu')).toHaveCount(0);
    const stuff = page.locator('.abh-my-stuff').first();
    await expect(stuff).toBeVisible();
    await stuff.locator('summary').click();
    await expect(stuff.locator('a').filter({ hasText: /^(Library|My Movies|Log)$/ })).toHaveCount(0);
    await closeMyStuff(page);
    await expect(page.locator('.header-library-invite-watchlist')).toHaveCount(0);
    await expect(page.locator('.header-library-invite strong')).toHaveCount(0);
    await expect(page.locator('.library-back')).toHaveCount(0);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).not.toHaveClass(
      /abh-icon-btn-active/
    );

    // Clear lives on the hidden journal form. Opening a note does not unfold
    // that form anymore, so fire the control from the DOM.
    await startJournalNote(page);
    const clear = page.locator('.movie-page-hero-journal .abh-remove-library');
    await expect(clear).toHaveText('Clear');
    await clear.evaluate((el) => el.click());
    await expect(page.locator('#abh-remove-title')).toHaveText('Clear this journal?');
    await page.locator('#abh-remove-confirm .abh-confirm-ok').click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(journalSomeday(page)).toBeVisible();
  });

  test('search, sort, watch filters, and the log change the library', async ({ page }) => {
    await signIn(page, MEMBER);
    const unwatched = await openWriteup(page, 0);
    await saveToSomeday(page);
    const watched = await openWriteup(page, 1);
    // Dating it keeps a viewing in the log the test checks below. Loved is
    // toggled later from the movie page, so this save stays on Watched only.
    await addToLibrary(page, { watched: true });

    await page.goto('/library/');
    const librarySearch = await openHeaderSearch(page);
    // The compact (mobile) header keeps the Catalog / Someday Stack / Watched /
    // Featured toggle inside the search sheet, so open the field before
    // reading its pressed state.
    await librarySearch.locator('input[type="search"]').first().click();
    const modeSummary = librarySearch.locator('.abh-search-mode-menu summary');
    if (await modeSummary.isVisible()) {
      await modeSummary.click();
    } else {
      await modeSummary.evaluate((el) => el.click());
    }
    // Bare /library/ lands on Someday Stack, so search is already in that mode.
    const somedayOpt = librarySearch.locator('.abh-search-mode-opt[data-mode="someday"]');
    await expect(somedayOpt).toHaveAttribute('aria-pressed', 'true');
    await librarySearch.locator('input[type="search"]').fill(unwatched);
    await librarySearch.getByRole('button', { name: 'Search', exact: true }).click({ force: mobileNav(page) });
    await expect(page).toHaveURL(/[?&]q=/);
    await expect(page).toHaveURL(/unwatched=1/);
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(unwatched)]);
    // Every tile pairs the cropped poster with a title/year caption beneath it.
    await expect(page.locator('.abh-library-grid .abh-library-tile-title')).toHaveCount(1);
    await expect(page.locator('.abh-library-grid .abh-library-tile-title')).toContainText(unwatched);
    await expect(page.locator('.library-view-toggle')).toHaveCount(0);
    await expect(page.locator('.library-back')).toHaveText('Library');
    // The tile keeps the portrait 2:3 poster crop, and the caption sits beneath it.
    const posterBox = await page
      .locator('.abh-library-grid .movie-tile .poster-link')
      .first()
      .evaluate((el) => {
        const rect = el.getBoundingClientRect();
        return { w: Math.round(rect.width), h: Math.round(rect.height) };
      });
    expect(posterBox.h).toBeGreaterThan(posterBox.w);

    await page.goto('/library/');
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page.locator('.abh-library-mobile-title')).toHaveCount(0);
    await expect(page.locator('.watch-filter')).toHaveCount(0);
    await expect(page.locator('.abh-header-banner')).toHaveCount(0);
    await expect(page.locator('.header-promo-area')).toHaveCount(0);
    await expect(page.locator('.abh-library-wrap > .abh-conjure')).toHaveCount(0);
    await expect(page.locator('.abh-library-grid')).toBeVisible();
    await expect(page.locator('#abh-library-someday-label')).toHaveText('Someday Stack');
    await expect(page.getByRole('group', { name: 'Library shelves' })).toHaveCount(0);
    const closeSearch = page.locator('.abh-header-search-close');
    if (await closeSearch.isVisible()) {
      await closeSearch.click();
    }
    await page.goto('/library/');
    await clickShelfNav(page, 'watched');
    await expect(page).toHaveURL(/watched=1/);
    await expect(page.locator('.watch-filter')).toHaveCount(0);
    await expect(page.locator('#abh-library-saw-label')).toHaveText('Saw it');
    await expect(page.locator('#primary .abh-discovery-tabs')).toBeVisible();
    await expect(page.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('checkbox', { name: 'Loved it', exact: true })).toBeVisible();
    await expect(page.getByRole('group', { name: 'Library shelves' })).toBeVisible();
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('link', { name: 'Saw it', exact: true })).toHaveCount(0);
    await expect(page.locator('.library-journal-chip')).toHaveCount(0);
    await expect(page.locator('.library-sort a[data-sort="recent"]')).toHaveCount(1);
    await expect(page.locator('.library-sort a[data-sort="alpha-a-z"]')).toHaveCount(1);

    await clickShelfNav(page, 'someday');
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page.locator('.abh-library-grid')).toBeVisible();
    await expect(page.locator('.abh-library-wrap > .abh-conjure')).toHaveCount(0);
    await expect(page.locator('.abh-stack-streams')).toHaveCount(0);

    await page.goto('/library/?streaming=1');
    await expect(page).toHaveURL(/streaming=1/);
    await expect(page).not.toHaveURL(/unwatched=1/);
    await expect(page.locator('.library-shelf-switch .library-shelf-opt.is-current')).toHaveText('Streaming');
    const stackStreams = page.locator('.abh-stack-streams').first();
    await expect(stackStreams).toBeVisible();
    const shelvesBox = await page.locator('.controls-bar').first().boundingBox();
    const streamsBox = await stackStreams.boundingBox();
    expect(shelvesBox.y).toBeLessThan(streamsBox.y);
    await expect(stackStreams.locator('.abh-stack-streams-mine')).toHaveCount(0);
    await expect(stackStreams.locator('.abh-stack-streams-exclusive')).toHaveText(/^\s*Exclusives\s*$/);
    await expect(stackStreams.locator('.abh-stack-streams-conjure')).toHaveCount(0);
    await expect(page.locator('.library-sort a[data-sort="recent"]')).toHaveCount(1);
    await expect(page.locator('.library-sort a[data-sort="alpha-a-z"]')).toHaveCount(1);
    await expect(stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Paid' })).toBeVisible();
    await expect(stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Free' })).toBeVisible();
    const counts = await stackStreams.locator('.abh-stack-streams-count').evaluateAll((els) =>
      els.map((el) => parseInt((el.textContent || '').replace(/[^\d]/g, ''), 10) || 0)
    );
    if (counts.length) {
      const ranked = [...counts].sort((a, b) => b - a);
      expect(counts).toEqual(ranked);
    }
    await stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Free' }).click();
    await expect(page).toHaveURL(/stream=free/);
    await expect(stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Free' })).toHaveClass(/is-current/);
    await stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Paid' }).click();
    await expect(page).toHaveURL(/stream=free,flatrate|stream=flatrate,free|stream=free%2Cflatrate|stream=flatrate%2Cfree/);
    await expect(stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Free' })).toHaveClass(/is-current/);
    await expect(stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Paid' })).toHaveClass(/is-current/);
    await stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Paid' }).click();
    await expect(page).toHaveURL(/stream=free/);
    await expect(stackStreams.locator('.abh-stack-streams-filter').filter({ hasText: 'Paid' })).not.toHaveClass(/is-current/);
    // Free-only can empty the grid when the shelf films are paid/rent/buy here.
    await expect(page.locator('.abh-library-grid, .library-search-empty')).toBeVisible();
    const firstService = stackStreams.locator('a.abh-stack-streams-item').first();
    if (await firstService.count()) {
      await firstService.click();
      await expect(page).toHaveURL(/svc=/);
      await expect(page).toHaveURL(/sort=alpha-a-z/);
      await expect(page.locator('.abh-stack-streams a.abh-stack-streams-item.is-open')).toHaveCount(1);
      await expect(page.locator('.abh-stack-streams-films-list')).toBeVisible();
      const secondService = stackStreams.locator('a.abh-stack-streams-item').nth(1);
      if (await secondService.count()) {
        await secondService.click();
        await expect(page).toHaveURL(/svc=\d+,\d+|svc=\d+%2C\d+/);
        await expect(page.locator('.abh-stack-streams a.abh-stack-streams-item.is-open')).toHaveCount(2);
      }
      await page.locator('.abh-stack-streams-exclusive').click();
      await expect(page).toHaveURL(/exclusive=1/);
      await expect(page.locator('.abh-stack-streams-exclusive input[type="checkbox"]')).toBeChecked();
    }

    await page.goto('/library/?watched=1');
    await expect(page).toHaveURL(/watched=1/);
    await expect(page).not.toHaveURL(/loved=1/);
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('checkbox', { name: 'Loved it', exact: true })).toHaveAttribute('aria-checked', 'false');
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(watched)]);
    await expect(page.locator('.library-sort a.is-current')).toHaveAttribute('data-sort', 'watched-down');
    // Recently watched / Alphabetical / Release date each share one pill; a
    // second click reverses that pill instead of offering a twin.
    await expect(page.locator('.library-sort a[data-sort-a="watched-down"]')).toHaveCount(1);
    await expect(page.locator('.library-sort a[data-sort="watched-up"]')).toHaveCount(0);
    await expect(page.locator('.library-sort a[data-sort-a="recent"]')).toHaveCount(1);
    await expect(page.locator('.library-sort a[data-sort="recent-up"]')).toHaveCount(0);
    await expect(page.locator('.library-sort a[data-sort-a="alpha-a-z"]')).toHaveCount(1);
    await expect(page.locator('.library-sort a[data-sort="alpha-z-a"]')).toHaveCount(0);

    await expect(page.locator('.abh-library-grid .abh-mystuff-watch')).toHaveCount(0);
    await page.locator('.abh-library-grid .abh-library-tile-title').first().click();
    await expect(page).toHaveURL(/\/movie\//);
    const journalHeart = journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true });
    const pendingLove = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_toggle_love');
    }, { timeout: 15_000 });
    await journalHeart.click();
    await pendingLove;
    await expect(journalHeart).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await page.goto('/library/?watched=1');
    await expect(page.locator('.abh-loop-nav-loved')).toHaveCount(0);
    const shelves = page.getByRole('group', { name: 'Library shelves' });
    const lovedChip = shelves.getByRole('checkbox', { name: 'Loved it', exact: true });
    await lovedChip.click();
    await expect(page).toHaveURL(/loved=1/);
    await expect(lovedChip).toHaveAttribute('aria-checked', 'true');
    await lovedChip.click();
    await expect(page).toHaveURL(/watched=1/);
    await expect(page).not.toHaveURL(/loved=1/);
    await expect(lovedChip).toHaveAttribute('aria-checked', 'false');
    await lovedChip.click();
    await expect(page).toHaveURL(/loved=1/);
    await expect(lovedChip).toHaveAttribute('aria-checked', 'true');
    await expect.poll(async () => page.locator('.abh-library-grid img').evaluateAll((imgs) => imgs.map((img) => img.alt))).toEqual([expect.stringContaining(watched)]);
    await expect(page.locator('.library-sort a[data-sort-a="watched-down"]')).toHaveCount(1);

    await clickShelfNav(page, 'watched');
    await expect(page).toHaveURL(/watched=1/);
    await expect(page).not.toHaveURL(/loved=1/);

    await clickShelfNav(page, 'someday');
    // Leaving Watched drops that view's sorts rather than stranding a sort
    // Someday Stack no longer offers.
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page).not.toHaveURL(/view=shelf/);
    await expect(page).toHaveURL(/sort=recent/);
    await expect(page.locator('.library-sort a[data-sort="watched-down"]')).toHaveCount(0);

    await page.goto('/library/?view=viewings');
    await expect(page).toHaveURL(/view=viewings/);
    await expect(page.locator('.watch-filter')).toHaveCount(0);
    await expect(page.locator('.abh-log-calendar')).toContainText(watched);
    await expect(page.locator('.abh-log-cal-item', { hasText: watched })).toHaveCount(mobileNav(page) ? 2 : 1);
    // The log names itself through the Watch Log tab on every width; the
    // calendar dates are the visible cues.
    await expect(page.locator('.abh-library-mobile-title')).toHaveCount(0);
  });

  test('Someday Only filters drop mixed viewing options', async () => {
    const probe = wp('avail-only-filter');
    expect(probe.local_has_intl).toBe(0);
    expect(probe.intl_has_local).toBe(0);
    expect(probe.intl_has_hunt).toBe(0);
    expect(probe.combo_has_hunt).toBe(0);
    expect(probe.disc_has_stream).toBe(0);
  });

  test('Buried treasure keeps only films with no streaming and no discs', async ({ page }) => {
    const probe = wp('treasure-filter');
    expect(probe.bad || []).toEqual([]);
    expect(probe.disc_in_treasure).toBe(0);
    expect(probe.recent_in_treasure).toBe(0);
    await signIn(page, MEMBER);
    await page.goto('/library/?treasure=1');
    const tiles = page.locator('.abh-library-grid .movie-tile.has-hover-actions');
    const n = await tiles.count();
    for (let i = 0; i < Math.min(n, 8); i++) {
      await tiles.nth(i).hover();
      await expect(tiles.nth(i).locator('.abh-avail-icon--disc')).toHaveCount(0);
      await expect(tiles.nth(i).locator('.abh-avail-icon--local')).toHaveCount(0);
      await expect(tiles.nth(i).locator('.abh-avail-icon--intl')).toHaveCount(0);
    }
  });

  test('a public profile always resolves, and blocks can be hidden', async ({ browser }, testInfo) => {
    const ownerContext = await memberContext(browser, testInfo);
    const otherContext = await memberContext(browser, testInfo);
    const owner = await ownerContext.newPage();
    const other = await otherContext.newPage();

    await signIn(owner, MEMBER);
    await openWriteup(owner, 0);
    await addToLibrary(owner);

    const first = await owner.goto('/members/abhplay1/');
    expect(first.status()).toBe(200);
    await expect(owner.locator('h1.abh-profile-name')).toHaveText('Play Member');
    await expect(owner.locator('.abh-my-stuff')).toBeVisible();
    await expect(owner.locator('.abh-top-bar .nav-mystuff')).toHaveCount(0);
    await expect(owner.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);
    await expect(owner.locator('.abh-top-bar .abh-discovery-tabs')).toHaveCount(0);
    await expect(owner.locator('#main .abh-discovery-tabs')).toBeVisible();
    await expect(owner.locator('#main .abh-discovery-tabs__tab').first()).toHaveText(/Picks/);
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
    await tap(owner.getByRole('button', { name: 'Save', exact: true }));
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
    await tap(owner.getByRole('button', { name: 'Save', exact: true }));
    await expect(owner.getByRole('link', { name: 'Edit', exact: true })).toBeVisible();
    await expect(owner).not.toHaveURL(/edit=1/);
    await owner.goto('/library/?tab=pinboard&edit=1');
    await expect(owner.locator('input[name="abh_show_pinboard"]')).not.toBeChecked();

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
    wp('collage-seed', { ABH_PINS: 1, ABH_PLACED: 0, ABH_LIBRARY: 1 });
    await owner.goto('/library/?tab=pinboard&edit=1');
    await expect(owner.getByRole('button', { name: 'Pin a poster' })).toHaveCount(0);

    const shelfItem = owner.locator('.abh-profile-shelf-item').first();
    await expect(shelfItem).toBeVisible({ timeout: 15000 });
    await expect(owner.locator('.abh-profile-pin')).toHaveCount(0);
    const itemBox = await shelfItem.boundingBox();
    const boardBox = await owner.locator('.abh-profile-collage').boundingBox();
    expect(itemBox).toBeTruthy();
    expect(boardBox).toBeTruthy();
    // The shelf is a sideways scroller sitting above the board, and the editor
    // reads a drag's first move as either a scroll (more across than down) or a
    // placement. So drop straight down from the poster onto the top of the
    // board: the board's middle can sit below a 720px viewport, where mouse
    // events, being viewport coordinates, land on <html> instead.
    const dropX = itemBox.x + itemBox.width / 2;
    const dropY = boardBox.y + 60;
    await owner.mouse.move(dropX, itemBox.y + itemBox.height / 2);
    await owner.mouse.down();
    await owner.mouse.move(dropX, dropY, { steps: 8 });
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
    await tap(owner.getByRole('button', { name: 'Save', exact: true }));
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

  test('a saved movie page can pin stills onto the pinboard shelf', async ({ page }) => {
    wp('collage-seed', { ABH_PINS: 0 });
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const pin = page.locator('.abh-collage-pin');
    await expect(pin).toBeHidden();
    await saveToSomeday(page);
    await expect(pin).toBeVisible({ timeout: 15000 });
    await expect(pin).toHaveAttribute('aria-label', "Add this movie's stills to the pinboard shelf");
    await expect(page.locator('.abh-collage-pin')).toHaveCount(1);
    await pin.click();
    await expect(pin).toHaveClass(/is-pinned/, { timeout: 15000 });
    await page.goto('/library/?tab=pinboard&edit=1');
    await expect(page.locator('.abh-profile-shelf-item.is-still').first()).toBeVisible({ timeout: 15000 });
    await page.goBack();
    await expect(pin).toBeVisible({ timeout: 15000 });
    await pin.click();
    await expect(pin).not.toHaveClass(/is-pinned/, { timeout: 15000 });
    await page.goto('/library/?tab=pinboard&edit=1');
    await expect(page.locator('.abh-profile-shelf-item.is-still')).toHaveCount(0);
  });

  test('Featured posters show the journal icons on hover', async ({ page }) => {
    test.skip(phoneHeader(page), 'home posters open the movie on the first tap');
    await signIn(page, MEMBER);
    await page.goto('/');
    const cells = page.locator('.abh-front-featured .abh-home-recent-cell:not(.is-more)');
    const cell = cells.first();
    await expect(cell).toBeVisible();
    await expectListingHoverChrome(cell);
    const n = await cells.count();
    let saved = false;
    let sawActive = false;
    for (let i = 0; i < n; i += 1) {
      const candidate = cells.nth(i);
      const row = await hoverTileActions(candidate);
      const someday = row.locator('.abh-icon-btn').nth(0);
      if (await someday.evaluate((el) => el.classList.contains('abh-icon-btn-active'))) {
        sawActive = true;
        continue;
      }
      const tmdb = await candidate.getAttribute('data-tmdb');
      await someday.evaluate((el) => el.click());
      const again = page.locator(`.abh-front-featured .abh-home-recent-cell[data-tmdb="${tmdb}"]`);
      await expect(again.locator('.abh-icon-btn-active[aria-label="Someday"]')).toHaveCount(1, { timeout: 15_000 });
      const after = await hoverTileActions(again);
      await expect(after.locator('.abh-icon-btn').nth(0)).toHaveClass(/abh-icon-btn-active/);
      saved = true;
      break;
    }
    expect(saved || sawActive).toBe(true);
  });

  test('Featured writeup posters show the journal icons on hover', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/featured/');
    const wrap = page.locator('.abh-front-writeup .abh-front-writeup-media-wrap.has-hover-actions').first();
    await expect(wrap).toBeVisible();
    await expectListingHoverChrome(wrap);
  });

  test('Someday Stack posters show the journal icons on hover', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await saveToSomeday(page);
    await page.goto('/library/?unwatched=1&avail=any');
    const tile = page.locator('.abh-library-grid .movie-tile').filter({ hasText: title });
    await expect(tile).toBeVisible();
    await expect(tile.locator('button.abh-mystuff-remove:not(.abh-icon-btn)')).toHaveCount(0);
    await expect(tile.locator('.abh-library-tile-meta .abh-avail-icons')).toHaveCount(0);
    const actions = await hoverTileActions(tile);
    await expect(actions.locator('.abh-icon-btn')).toHaveCount(4);
    await expect(actions.getByRole('button', { name: 'Someday', exact: true })).toHaveClass(/abh-icon-btn-active/);
    await expect(actions.getByRole('button', { name: 'Next Up', exact: true })).toBeVisible();
    await expect(actions.getByRole('button', { name: 'Next Up', exact: true }).locator('polygon')).toHaveCount(0);
    await expect(actions.getByRole('button', { name: 'Saw it', exact: true })).toBeVisible();
    await expect(actions.getByRole('button', { name: 'Saw it, loved it!', exact: true })).toBeVisible();
    const poster = tile.locator('.abh-library-tile-poster');
    const posterBox = await poster.boundingBox();
    const posterAvail = poster.locator('.abh-taste-avail');
    if (await posterAvail.count()) {
      await expect(posterAvail).toBeVisible();
      const availBox = await posterAvail.boundingBox();
      expect(availBox.y).toBeLessThan(posterBox.y + posterBox.height * 0.35);
      expect(availBox.x).toBeLessThan(posterBox.x + posterBox.width * 0.5);
    }
    if (await tile.locator('.abh-syn-preview').count()) {
      await expect(tile.locator('.abh-taste-listing-cue')).toBeVisible();
      const cueBox = await tile.locator('.abh-taste-listing-cue').boundingBox();
      expect(cueBox.x).toBeGreaterThan(posterBox.x + posterBox.width * 0.5);
    }
    const play = tile.locator('.abh-taste-trailer');
    if (await play.count()) {
      await expect(play).toBeVisible();
      await play.hover();
      await expect(play.locator('.abh-icon-tip')).toHaveText('Trailer');
      await expect(play.locator('.abh-icon-tip')).toBeVisible();
      await expect(tile.locator('.abh-syn-preview')).toHaveCSS('visibility', 'hidden');
      await tile.locator('.abh-taste-listing-cue').hover();
      await expect(tile.locator('.abh-syn-preview')).toHaveCSS('visibility', 'visible');
    } else if (await tile.locator('.abh-syn-preview').count()) {
      await expect(tile.locator('.abh-syn-preview')).toHaveCSS('visibility', 'visible');
    }
  });

  test('a watched film can join Next up without leaving Watched', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await saveToSomeday(page);
    await page.locator('.movie-page-hero-journal-open').click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(page.locator('.movie-page-hero-journal-editor')).toBeHidden();
    await page.goto('/library/?watched=1');
    const watchedTile = page.locator('.movie-tile').filter({ hasText: title });
    await expect(watchedTile).toBeVisible({ timeout: 15000 });
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    await page.goto('/library/?watched=1');
    const watchedAgain = page.locator('.movie-tile').filter({ hasText: title });
    await expect(watchedAgain).toBeVisible({ timeout: 15000 });
    const watchedActions = await hoverTileActions(watchedAgain);
    await expect(watchedActions.locator('.abh-icon-btn')).toHaveCount(4);
    const moveDialogs = [];
    page.on('dialog', async (dialog) => {
      moveDialogs.push(dialog.message());
      await dialog.dismiss();
    });
    await watchedActions.getByRole('button', { name: 'Next Up', exact: true }).click();
    expect(moveDialogs).toEqual([]);
    const queuedTile = page.locator('.movie-tile').filter({ hasText: title });
    await expect(queuedTile).toHaveClass(/is-nextup-hold/, { timeout: 15_000 });
    await expect(queuedTile.locator('.abh-library-tile-nextup')).toHaveText('In Next up');
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    await expect(homeShelf(page).locator('.abh-shelf-rail-someday')).toHaveCount(0);
    await openNextUpModal(page);
    await expect(nextUpModalTapes(page).filter({ has: page.getByAltText(title, { exact: false }) })).toBeVisible({ timeout: 15000 });
    await page.goto('/library/?watched=1');
    await expect(page.locator('.movie-tile').filter({ hasText: title })).toHaveClass(/is-nextup-hold/);
    await expect(page.locator('.movie-tile').filter({ hasText: title }).locator('.abh-library-tile-nextup')).toHaveText(
      'In Next up'
    );
  });

  test('Someday Stack keeps a grey Next Up placeholder', async ({ page }) => {
    test.fixme(true, 'queued Someday films no longer use is-nextup-hold; Next Up queue is covered elsewhere');
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    await saveToSomeday(page);
    await journalPlace(page).getByRole('button', { name: 'Next Up', exact: true }).click();
    await expect(page.locator('#abh-nextup-modal')).toBeVisible({ timeout: 15_000 });
    const tapeOf = () => nextUpModalTapes(page).filter({ has: page.getByAltText(title, { exact: false }) });
    await expect(tapeOf()).toBeVisible({ timeout: 15_000 });
    await page.locator('#abh-nextup-modal .abh-nextup-modal-close').click();
    await expect(page.locator('#abh-nextup-modal')).toBeHidden();
    await page.goto('/library/?unwatched=1&avail=any');
    const tile = page.locator('.abh-library-grid .movie-tile').filter({ hasText: title });
    await expect(tile).toBeVisible();
    const hold = await tile.evaluate((el) => el.classList.contains('is-nextup-hold'));
    if (hold) {
      await expect(tile.locator('.abh-library-tile-nextup')).toHaveText('In Next up');
    }
    await openNextUpModal(page);
    await expect(tapeOf()).toBeVisible({ timeout: 15_000 });
    await tapeOf().locator('.abh-nextup-return').click();
    const confirm = page.locator('#abh-rich-confirm');
    await expect(confirm).toBeVisible();
    await confirm.locator('.abh-confirm-ok').click();
    await expect(tapeOf()).toHaveCount(0, { timeout: 15_000 });
    await page.locator('#abh-nextup-modal .abh-nextup-modal-close').click();
    await expect(page.locator('#abh-nextup-modal')).toBeHidden();
    await page.goto('/library/?unwatched=1&avail=any');
    await expect(page.locator('.abh-library-grid .movie-tile').filter({ hasText: title })).toBeVisible();
  });

  test('Someday on Watched takes the film off Watched', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 2, ABH_WATCHED: 1, ABH_WATCHED_UNDATED: 1 });
    const title = seeded.rows[0].title;
    await signIn(page, MEMBER);
    await page.goto('/library/?watched=1');
    await expect(page.locator('.abh-library-split-title')).toHaveText('No watch date');
    await expect(page.locator('.abh-library-grid')).toHaveCount(2);
    const tile = page.locator('.abh-library-grid .movie-tile').filter({ hasText: title });
    await expect(tile).toBeVisible();
    const actions = await hoverTileActions(tile);
    // Someday stays locked while Saw it is on. Turning Saw it off returns the film to Someday.
    page.once('dialog', (dialog) => dialog.accept());
    await actions.getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(tile).toHaveCount(0, { timeout: 15_000 });
    await page.goto('/library/?unwatched=1&avail=any');
    await expect(page.locator('.abh-library-grid .movie-tile').filter({ hasText: title })).toBeVisible();
    await page.goto('/library/?watched=1');
    await expect(page.locator('.abh-library-grid .movie-tile').filter({ hasText: title })).toHaveCount(0);
  });

  test('the Watched row can drop a film from the library', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    const title = seeded.rows[0].title;
    await signIn(page, MEMBER);
    await page.goto('/library/?watched=1');
    const tile = page.locator('.abh-library-grid .movie-tile').filter({ hasText: title });
    await expect(tile).toBeVisible();
    await expect(tile.locator('button.abh-mystuff-remove:not(.abh-icon-btn)')).toHaveCount(0);
    const actions = await hoverTileActions(tile);
    await expect(actions.locator('.abh-icon-btn')).toHaveCount(4);
    await expect(actions.getByRole('button', { name: 'Next Up', exact: true })).toBeVisible();
    const saw = actions.getByRole('button', { name: 'Saw it', exact: true });
    await expect(saw).toHaveClass(/abh-icon-btn-active/);
    page.once('dialog', (dialog) => {
      expect(dialog.message()).toBe('Move this movie to Someday Stack? This will delete all past watch dates.');
      dialog.accept();
    });
    await saw.click();
    await expect(tile).toHaveCount(0, { timeout: 15_000 });
    await page.goto('/library/?unwatched=1&avail=any');
    await expect(page.locator('.abh-library-grid .movie-tile').filter({ hasText: title })).toBeVisible();
    if (seeded.rows[0].url) {
      await page.goto(seeded.rows[0].url);
      await expect(page).toHaveURL(/\/movie\//);
      await expect(journalSomeday(page)).toHaveClass(/abh-icon-btn-active/);
    }
  });

  test('a sort pill reverses on a second click', async ({ page }) => {
    wp('library-seed', { ABH_ROWS: 8, ABH_WATCHED: 1, ABH_SOMEDAY: 8 });
    await signIn(page, MEMBER);
    const recentViews = [
      '/library/?unwatched=1',
      '/library/?watched=1',
      '/library/?watched=1&loved=1',
      '/library/?treasure=1',
      '/library/?streaming=1',
    ];
    for (const url of recentViews) {
      await page.goto(url);
      if (await page.locator('.library-sort').evaluate((el) => el.classList.contains('is-sort-off'))) {
        continue;
      }
      const recent = page.locator('.library-sort a[data-sort-a="recent"]');
      await revealLibrarySort(page);
      await expect(recent).toBeVisible();
      await expect(recent).toHaveText(/Added/);
      if (!(await recent.evaluate((el) => el.classList.contains('is-current')))) {
        await clickLibrarySort(page, recent);
        await expect(page).toHaveURL(/[?&]sort=recent(?:&|$)/);
        await expect(recent).toHaveClass(/is-current/);
        await expect(recent).toHaveText('Added ↓');
      }
      await clickLibrarySort(page, recent);
      await expect(page).toHaveURL(/sort=recent-up/);
      await expect(recent).toHaveText('Added ↑');
    }
    await page.goto('/library/?unwatched=1');
    const alpha = page.locator('.library-sort a[data-sort-a="alpha-a-z"]');
    await expect(alpha).toHaveText('A-Z');
    await clickLibrarySort(page, alpha);
    await expect(page).toHaveURL(/sort=alpha-a-z/);
    await expect(alpha).toHaveClass(/is-current/);
    await clickLibrarySort(page, alpha);
    await expect(page).toHaveURL(/sort=alpha-z-a/);
    await expect(alpha).toHaveText('Z-A');
    await expect(alpha).toHaveAttribute('data-sort', 'alpha-z-a');
    const release = page.locator('.library-sort a[data-sort-a="release-date-down"]');
    await expect(release).toHaveText('Released ↓');
    await clickLibrarySort(page, release);
    await expect(page).toHaveURL(/sort=release-date-down/);
    await expect(release).toHaveClass(/is-current/);
    await expect(release).toHaveText('Released ↓');
    await clickLibrarySort(page, release);
    await expect(page).toHaveURL(/sort=release-date-up/);
    await expect(release).toHaveText('Released ↑');
  });

  test('library sort is disabled with fewer than two films', async ({ page }) => {
    wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/library/?watched=1');
    await expect(page.locator('.abh-library-wrap .movie-tile')).toHaveCount(1);
    await expect(page.locator('.library-sort')).toHaveClass(/is-sort-off/);
    await expect(page.locator('.library-sort a.library-sort-opt').first()).toHaveAttribute('aria-disabled', 'true');
    wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    await page.goto('/library/?watched=1');
    await expect(page.locator('.abh-library-wrap .movie-tile')).toHaveCount(2);
    await expect(page.locator('.library-sort')).not.toHaveClass(/is-sort-off/);
    await expect(page.locator('.library-sort a.library-sort-opt').first()).not.toHaveAttribute('aria-disabled', 'true');
  });

  test('alphabetical sort ignores a leading The', async () => {
    const got = wp('title-sort');
    expect(got.error).toBeFalsy();
    expect(got.asc).toEqual(['An Affair', 'Apple', 'The Banana', 'A Nightmare', 'The Zebra']);
    expect(got.desc).toEqual(['The Zebra', 'The Banana', 'Apple']);
    expect(got.norm).toEqual(['godfather', 'godfather']);
  });

  test('Random reshuffles the grid when clicked again', async ({ page }) => {
    wp('library-seed', { ABH_ROWS: 8, ABH_WATCHED: 1, ABH_SOMEDAY: 8 });
    await signIn(page, MEMBER);
    async function titles() {
      return page.locator('.abh-library-grid .abh-library-tile-title').evaluateAll((els) =>
        els.map((el) => (el.textContent || '').trim())
      );
    }
    async function reshuffle(url) {
      await page.goto(url);
      const random = page.locator('.library-sort a[data-sort="random"]');
      await revealLibrarySort(page);
      await expect(random).toBeVisible();
      const count = await page.locator('.abh-library-grid .abh-library-tile-title').count();
      if (count < 3 || await page.locator('.library-sort').evaluate((el) => el.classList.contains('is-sort-off'))) {
        return;
      }
      if (!(await random.evaluate((el) => el.classList.contains('is-current')))) {
        await clickLibrarySort(page, random);
        await expect(random).toHaveClass(/is-current/);
        await expect(page).toHaveURL(/sort=random/);
      }
      const before = await titles();
      await expect
        .poll(async () => {
          await clickLibrarySort(page, random);
          await expect(random).toHaveClass(/is-current/);
          return (await titles()).join('\n');
        }, { timeout: 15_000 })
        .not.toBe(before.join('\n'));
      await expect(page).toHaveURL(/sort=random/);
      await expect(page).not.toHaveURL(/reshuffle=/);
    }
    await reshuffle('/library/?unwatched=1');
    await reshuffle('/library/?watched=1');
    await reshuffle('/library/?watched=1&loved=1');
    await reshuffle('/library/?treasure=1');
    await reshuffle('/library/?streaming=1');
  });

  test('the Saw it page toggles between all watched films and Loved it', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/?watched=1');
    const shelves = page.getByRole('group', { name: 'Library shelves' });
    await expect(shelves).toBeVisible();
    await expect(shelves.getByRole('link', { name: 'Saw it', exact: true })).toHaveCount(0);
    await expect(page.locator('.library-journal-chip')).toHaveCount(0);
    if (!phoneHeader(page)) {
      await expect(page.locator('.abh-header-loop-nav .abh-loop-nav-journal')).toBeHidden();
    }
    const lovedChip = shelves.getByRole('checkbox', { name: 'Loved it', exact: true });
    await expect(lovedChip).toHaveAttribute('aria-checked', 'false');
    await expect(lovedChip).not.toHaveCSS('background-color', 'rgb(244, 193, 90)');
    await lovedChip.click();
    await expect(page).toHaveURL(/loved=1/);
    await expect(page).toHaveURL(/watched=1/);
    await expect(lovedChip).toHaveAttribute('aria-checked', 'true');
    if (!phoneHeader(page)) {
      await expect(lovedChip).toHaveCSS('background-color', 'rgb(244, 193, 90)');
      await expect(lovedChip).toHaveCSS('color', 'rgb(24, 37, 51)');
    }
    await expect(page.locator('.abh-loop-nav-loved')).toHaveCount(0);
    if (!phoneHeader(page)) {
      await expect(page.locator('.abh-library-loop-head .abh-loop-nav-watched')).toBeHidden();
      await expect(page.locator('.abh-top-bar .abh-header-loop-nav')).toHaveCount(0);
    }
    await lovedChip.click();
    await expect(page).toHaveURL(/watched=1/);
    await expect(page).not.toHaveURL(/loved=1/);
    await expect(lovedChip).toHaveAttribute('aria-checked', 'false');
    await page.goto('/library/?tab=journal');
    await expect(page).toHaveURL(/tab=journal/);
    await expect(page).toHaveTitle(/^My Journal\b/);
    await expect(page.getByRole('group', { name: 'Library shelves' })).toBeVisible();
    await expect(page.locator('.library-journal-chip')).toHaveCount(0);
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('checkbox', { name: 'Loved it', exact: true })).toBeVisible();
  });

  test('Saw it opens Add watch and closes it when turned off', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal.locator('.movie-page-hero-journal-edit')).toHaveCount(0);
    await expect(journalAddWatch(journal)).toBeVisible();
    await expect(journalAddNote(journal)).toBeVisible();
    await expect(journal.locator('.movie-page-hero-journal-empty')).toHaveCount(0);
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await journalPlace(page).locator('.movie-page-hero-journal-open').click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' })).toBeVisible();
    await expect(journal.getByRole('button', { name: 'Format' })).toBeVisible();
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await expect(journalPlace(page).getByRole('link', { name: /Saw it/ })).toHaveAttribute('href', /watched=1/);
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'true');
    await expect(journalAddNote(journal)).toHaveAttribute('aria-expanded', 'false');
    page.once('dialog', (dialog) => dialog.accept());
    await journalPlace(page).locator('.movie-page-hero-journal-open').click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-viewing.is-inplace')).toHaveCount(0);
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'false');
  });

  test('Saw it on Next Up opens Add watch and closes it without leaving the queue', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await journalPlace(page).getByRole('button', { name: 'Next Up', exact: true }).click();
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });

    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' })).toBeVisible();
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/);

    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-viewing.is-inplace')).toHaveCount(0);
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/);
  });

  test('clicking a saved watch opens the editor without adding another date', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const row = inplaceWatchRow(journal);
    await row.getByRole('button', { name: 'Clear date' }).click();
    await row.locator('.abh-library-viewing-year').selectOption('2026');
    await row.locator('select.abh-library-viewing-format-input').selectOption('Blu-ray');
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
    const card = journal.getByRole('button', { name: 'Edit watch: 2026 · Blu-ray' });
    await expect(card).toBeVisible();
    await card.click();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).locator('.abh-library-viewing-year')).toHaveValue('2026');
    await expect(inplaceWatchRow(journal).locator('.abh-library-viewing-month')).toHaveValue('');
    await expect(inplaceWatchRow(journal).locator('select.abh-library-viewing-format-input')).toHaveValue('Blu-ray');
  });

  test('Enter saves the watch editor', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await pickJournalFormat(journal);
    await inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' }).focus();
    await saveJournalInplace(page, journal, { enter: true });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-viewing:not(.journal-viewing--note)')).toHaveCount(1);
  });

  test('editing a watch opens only the date editor', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await saveJournalInplace(page, journal);

    await journal.locator('.journal-viewing:not(.journal-viewing--note) .journal-viewing-pencil').click();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(journal.locator('.abh-library-inplace-chips')).toBeVisible();
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();
    await expect(journal.getByRole('button', { name: 'Format' })).toBeVisible();
    await expect(inplaceShareBox(journal)).toHaveCount(0);
  });

  test('editing a note opens only the note editor', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill('Just the note.');
    await saveJournalInplace(page, journal);

    await journal.locator('.journal-viewing--note .journal-viewing-pencil').click();
    await expect(inplaceNoteRow(journal).locator('.abh-library-note-input')).toBeVisible();
    await expect(inplaceWatchRow(journal)).toHaveCount(0);
    await expect(journal.locator('.abh-library-inplace-chips')).toHaveCount(0);
    await expect(journal.locator('.abh-journal-today-chip')).toHaveCount(0);
    await expect(journal.getByRole('button', { name: 'Format' })).toHaveCount(0);
    await expect(inplaceShareBox(journal)).toBeVisible();
  });

  test('closing the journal editor drops leftover date chips', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await saveJournalInplace(page, journal);
    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill('test 1');
    await saveJournalInplace(page, journal);

    const watch = journal.locator('.journal-viewing:not(.journal-viewing--note)');
    const attached = journal.locator('.journal-viewings-list > .journal-viewing--note');
    await expect(attached).toContainText('test 1');
    await watch.locator('.journal-viewing-pencil').click();
    await expect(journal.locator('.abh-library-inplace-chips')).toBeVisible();
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();

    await journal.locator('.abh-library-inplace-cancel').evaluate((el) => el.click());
    await expect(journal.locator('.journal-viewing.is-inplace')).toHaveCount(0);
    await expect(journal.locator('.abh-library-inplace-chips')).toHaveCount(0);
    await expect(journal.locator('.abh-journal-scheduled-hint')).toHaveCount(0);
    await expect(journal.locator('.abh-library-inplace-save')).toHaveCount(0);
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'false');
    await expect(attached).toContainText('test 1');

    await watch.locator('.journal-viewing-pencil').click();
    await expect(journal.locator('.abh-library-inplace-chips')).toBeVisible();
    await journalAddWatch(journal).click();
    await expect(journal.locator('.journal-viewing.is-inplace')).toHaveCount(0);
    await expect(journal.locator('.abh-library-inplace-chips')).toHaveCount(0);
    await expect(journal.locator('.abh-journal-scheduled-hint')).toHaveCount(0);
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'false');
    await expect(attached).toContainText('test 1');
  });

  test('Add watch and Add note open separately, one at a time', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await journalAddWatch(journal).click();
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'true');
    await expect(journalAddNote(journal)).toHaveAttribute('aria-expanded', 'false');
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceShareBox(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' })).toBeVisible();
    await expect(journal.getByRole('button', { name: 'Format' })).toBeVisible();
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();

    await journalAddNote(journal).click();
    await expect(journalAddNote(journal)).toHaveAttribute('aria-expanded', 'true');
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'false');
    await expect(inplaceWatchRow(journal)).toHaveCount(0);
    await expect(inplaceNoteRow(journal).locator('.abh-library-note-input')).toBeVisible();
    await expect(journal.locator('.abh-library-inplace-chips')).toHaveCount(0);

    await journalAddWatch(journal).click();
    await journal.locator('.abh-journal-today-chip .abh-journal-chip-main').click();
    await expect(journal.locator('.abh-journal-today-chip')).toHaveClass(/is-active/);
    await pickJournalFormat(journal);
    await saveJournalInplace(page, journal);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await expect(journalPlace(page).getByRole('link', { name: /Saw it/ })).toHaveAttribute('href', /watched=1/);
  });

  test('journal icons expose pressed state and hide tips from assistive tech', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await saveToSomeday(page);
    const place = journalPlace(page);
    const someday = journalSomeday(page);
    await expect(someday).toHaveAttribute('aria-pressed', 'true');
    await expect(place.getByRole('button', { name: 'Next Up', exact: true })).toHaveAttribute('aria-pressed', 'false');
    await expect(place.getByRole('button', { name: 'Saw it', exact: true })).toHaveAttribute('aria-pressed', 'false');
    await expect(place.getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveAttribute('aria-pressed', 'false');
    await expect(someday.locator('.abh-icon-tip')).toHaveAttribute('aria-hidden', 'true');
    await someday.focus();
    await page.keyboard.press('Escape');
    await expect(someday).toHaveClass(/is-tip-dismissed/);
  });

  test('adding a watch date from Someday marks Watched', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await saveToSomeday(page);
    await expect(journalPlace(page).getByRole('link', { name: /Someday Stack/ })).toBeVisible();
    await startJournalWatch(page);
    await saveJournalInplace(page, journal);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalSomeday(page)).not.toHaveClass(/abh-icon-btn-active/);
    await expect(journalPlace(page).getByRole('link', { name: /Saw it/ })).toHaveAttribute('href', /watched=1/);
    await expect(journalShelfLink(page).filter({ hasText: 'In my Someday Stack' })).toHaveCount(0);
  });

  test('adding a watch date from Next Up marks Watched', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await journalPlace(page).getByRole('button', { name: 'Next Up', exact: true }).click();
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalShelfLink(page).filter({ hasText: /^In Next Up$/ })).toBeVisible();
    await startJournalWatch(page);
    await journal.getByRole('button', { name: 'Today' }).click();
    await saveJournalInplace(page, journal);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/);
    await expect(journalSomeday(page)).not.toHaveClass(/abh-icon-btn-active/);
    await expect(journalPlace(page).getByRole('link', { name: /Saw it/ })).toBeVisible();
    await expect(journalShelfLink(page).filter({ hasText: 'In my Someday Stack' })).toHaveCount(0);
  });

  test('Add note opens the note UI without a date field', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalNote(page);
    await expect(inplaceNoteRow(journal)).toHaveCount(1);
    await expect(inplaceWatchRow(journal)).toHaveCount(0);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill('Just a note.');
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.journal-viewing--note:not(.is-inplace)')).toContainText('Just a note.');
    await expect(journal.locator('.movie-page-hero-journal-edit')).toHaveCount(0);
    await expect(journalAddWatch(journal)).toBeVisible();
    await expect(journalAddNote(journal)).toBeVisible();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'true');
  });

  test('Loved it opens Add watch when it marks Saw it', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/);
    await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' })).toBeVisible();
    await expect(journal.getByRole('button', { name: 'Format' })).toBeVisible();
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'true');
    const lovedStatus = journalPlace(page).getByRole('link', { name: /Saw it/ });
    await expect(lovedStatus).toBeVisible();
    await expect(lovedStatus).toHaveAttribute('href', /watched=1/);
    page.once('dialog', (dialog) => dialog.accept());
    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-viewing.is-inplace')).toHaveCount(0);
    await expect(journalAddWatch(journal)).toHaveAttribute('aria-expanded', 'false');
  });

  test('Loved it keeps the journal editor open', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await startJournalWatch(page);
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await expect(journal.locator('input[name="watched"][value="1"]')).toBeChecked();
    const heart = journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true });
    const tip = heart.locator('.abh-icon-tip');
    await heart.hover();
    await expect(tip).toHaveCSS('visibility', 'visible');
  });

  test('Someday Stack and Loved it cannot both be on', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await saveToSomeday(page);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).not.toHaveClass(/abh-icon-btn-active/);
    await expect(journalShelfLink(page).filter({ hasText: /^In my Someday Stack$/ })).toHaveAttribute('href', /unwatched=1/);

    await journalPlace(page).getByRole('button', { name: 'Next Up', exact: true }).click();
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalShelfLink(page).filter({ hasText: /^In Next Up$/ })).toHaveAttribute('href', /unwatched=1/);

    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/);
    await expect(journalSomeday(page)).not.toHaveClass(/abh-icon-btn-active/);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/);
    const somedayX = await journalSomeday(page).evaluate((el) => el.getBoundingClientRect().left);
    const sawX = await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).evaluate((el) => el.getBoundingClientRect().left);
    expect(sawX).toBeGreaterThan(somedayX);

    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toBeVisible();

    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });

    // Someday stays locked while Saw it is on, so leaving Loved it goes through Saw it.
    page.once('dialog', (dialog) => dialog.accept());
    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalSomeday(page)).not.toHaveClass(/abh-icon-btn-locked/);
  });

  test('Saw it on Next Up stays queued; leaving Next Up stays on Saw it', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await journalPlace(page).getByRole('button', { name: 'Next Up', exact: true }).click();
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalShelfLink(page).filter({ hasText: /^In Next Up$/ })).toBeVisible();

    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/);
    await expect(journalSomeday(page)).not.toHaveClass(/abh-icon-btn-active/);
    await expect(journalShelfLink(page).filter({ hasText: /^Saw it, wanna see it again$/ })).toBeVisible();

    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).toHaveClass(/abh-icon-btn-active/);
    await expect(journalShelfLink(page).filter({ hasText: /^In Next Up$/ })).toBeVisible();
    await expect(journalShelfLink(page).filter({ hasText: 'In my Someday Stack' })).toHaveCount(0);

    const sawAgain = watchMovieReload(page);
    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await sawAgain;
    await page.waitForLoadState('domcontentloaded');

    page.once('dialog', (dialog) => {
      expect(dialog.message()).toBe('Remove from Next Up? This movie will stay on Saw it.');
      dialog.accept();
    });
    const leaveQueue = journalPlace(page).getByRole('button', { name: 'Next Up', exact: true });
    await expect(leaveQueue).toBeEnabled();
    await leaveQueue.click();
    await expect(journalPlace(page).locator('.abh-mystuff-queue')).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/);
    await expect(journalShelfLink(page).filter({ hasText: /^Saw it$/ })).toBeVisible();
    await expect(journalShelfLink(page).filter({ hasText: 'In my Someday Stack' })).toHaveCount(0);
  });

  test('Watched then Someday puts the film on the stack without deleting it', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await saveToSomeday(page);
    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journalShelfLink(page).filter({ hasText: /^Saw it$/ })).toBeVisible();

    page.once('dialog', (dialog) => {
      expect(dialog.message()).toBe('Move this movie to Someday Stack? This will delete all past watch dates.');
      dialog.accept();
    });
    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalShelfLink(page).filter({ hasText: /^In my Someday Stack$/ })).toBeVisible({ timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/);
  });

  test('Saw it to Someday keeps journal notes and clears past watch dates', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    const noteText = `Keep me on Someday ${Date.now()}`;

    await startJournalWatch(page);
    const watch = inplaceWatchRow(journal);
    await watch.locator('.abh-library-viewing-year').selectOption('2026');
    await expect(watch.locator('.abh-library-viewing-month')).toBeEnabled();
    await watch.locator('.abh-library-viewing-month').selectOption('03');
    await expect(watch.locator('.abh-library-viewing-day')).toBeEnabled();
    await watch.locator('.abh-library-viewing-day').selectOption('15');
    await watch.locator('select.abh-library-viewing-format-input').selectOption('Theatrical');
    await saveJournalInplace(page, journal);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, {
      timeout: 15_000,
    });
    await expect(journal.locator('.journal-viewing-meta')).toContainText(/March 15,\s*2026/);

    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(noteText);
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.journal-viewing--note')).toContainText(noteText);

    page.once('dialog', (dialog) => {
      expect(dialog.message()).toBe('Move this movie to Someday Stack? This will delete all past watch dates.');
      dialog.accept();
    });
    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalShelfLink(page).filter({ hasText: /^In my Someday Stack$/ })).toBeVisible({ timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/);
    await expect(journal.locator('.journal-viewing--note')).toContainText(noteText);
    await expect(journal.locator('.journal-viewing-meta')).toHaveCount(0);
  });

  test('a future journal date saves and stays on the card', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const row = inplaceWatchRow(journal);
    const nextYear = String(new Date().getFullYear() + 1);

    await expect(row.locator(`.abh-library-viewing-year option[value="${nextYear}"]`)).toHaveCount(1);
    await row.locator('.abh-library-viewing-year').selectOption(nextYear);
    await expect(row.locator('.abh-library-viewing-month')).toBeEnabled();
    await expect(row.locator('.abh-library-viewing-month option[value="12"]:disabled')).toHaveCount(0);
    await row.locator('.abh-library-viewing-month').selectOption('12');
    await expect(row.locator('.abh-library-viewing-day')).toBeEnabled();
    await row.locator('.abh-library-viewing-day').selectOption('31');
    await row.locator('select.abh-library-viewing-format-input').selectOption('Streaming');
    await expect(journal.locator('.abh-journal-scheduled-hint')).toBeVisible();
    await expect(journal.locator('.abh-journal-scheduled-hint')).toContainText('Scheduled');
    await saveJournalInplace(page, journal);

    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/, {
      timeout: 15_000,
    });
    await expect(journal.locator('.journal-viewing-meta')).toContainText(new RegExp(`December 31,\\s*${nextYear}`));
    await expect(journal.locator('.journal-scheduled-tag')).toHaveText(/Scheduled/i);
    const card = journal.getByRole('button', { name: new RegExp(`Edit watch:.*${nextYear}`) });
    await expect(card).toBeVisible();
    await card.click();
    await expect(inplaceWatchRow(journal).locator('.abh-library-viewing-year')).toHaveValue(nextYear);
    await expect(inplaceWatchRow(journal).locator('.abh-library-viewing-month')).toHaveValue('12');
    await expect(inplaceWatchRow(journal).locator('.abh-library-viewing-day')).toHaveValue('31');
  });

  test('changing a logged watch to a future date clears Saw it', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await saveJournalInplace(page, journal);
    const saw = journalPlace(page).getByRole('button', { name: 'Saw it', exact: true });
    await expect(saw).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });

    await journal.locator('.journal-viewing:not(.journal-viewing--note) .journal-viewing-pencil').click();
    const row = inplaceWatchRow(journal);
    const nextYear = String(new Date().getFullYear() + 1);
    await expect(row.locator(`.abh-library-viewing-year option[value="${nextYear}"]`)).toHaveCount(1);
    await row.locator('.abh-library-viewing-year').selectOption(nextYear);
    await expect(row.locator('.abh-library-viewing-month')).toBeEnabled();
    await row.locator('.abh-library-viewing-month').selectOption('12');
    await expect(row.locator('.abh-library-viewing-day')).toBeEnabled();
    await row.locator('.abh-library-viewing-day').selectOption('31');
    await saveJournalInplace(page, journal);

    await expect(saw).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-scheduled-tag')).toHaveText(/Scheduled/i);
  });

  test('tapping Saw it then scheduling a future date keeps the eye on', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    const saw = journalPlace(page).getByRole('button', { name: 'Saw it', exact: true });
    await saw.click();
    await expect(saw).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    const row = inplaceWatchRow(journal);
    await expect(row).toBeVisible();
    const nextYear = String(new Date().getFullYear() + 1);
    await row.locator('.abh-library-viewing-year').selectOption(nextYear);
    await expect(row.locator('.abh-library-viewing-month')).toBeEnabled();
    await row.locator('.abh-library-viewing-month').selectOption('12');
    await expect(row.locator('.abh-library-viewing-day')).toBeEnabled();
    await row.locator('.abh-library-viewing-day').selectOption('31');
    await row.locator('select.abh-library-viewing-format-input').selectOption('Streaming');
    await saveJournalInplace(page, journal);
    await expect(saw).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-scheduled-tag')).toHaveText(/Scheduled/i);
  });

  test('a past watch keeps Saw it when another date is scheduled', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await saveJournalInplace(page, journal);
    const saw = journalPlace(page).getByRole('button', { name: 'Saw it', exact: true });
    await expect(saw).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });

    await journalAddWatch(journal).click();
    const nextYear = String(new Date().getFullYear() + 1);
    const row = inplaceWatchRow(journal);
    await row.locator('.abh-library-viewing-year').selectOption(nextYear);
    await expect(row.locator('.abh-library-viewing-month')).toBeEnabled();
    await row.locator('.abh-library-viewing-month').selectOption('12');
    await expect(row.locator('.abh-library-viewing-day')).toBeEnabled();
    await row.locator('.abh-library-viewing-day').selectOption('31');
    await pickJournalFormat(journal);
    await saveJournalInplace(page, journal);

    await expect(saw).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(journal.locator('.journal-scheduled-tag')).toHaveText(/Scheduled/i);
    await expect(journal.locator('.journal-viewing:not(.journal-viewing--note)')).toHaveCount(2);
  });

  test('the journal year list reaches the scheduling horizon', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const year = inplaceWatchRow(journal).locator('.abh-library-viewing-year');
    const nowYear = new Date().getFullYear();
    const horizon = nowYear + 5;
    await expect(year).toHaveAttribute('data-abh-horizon', String(horizon));
    await expect(year.locator(`option[value="${horizon}"]`)).toHaveCount(1);
    await expect(year.locator(`option[value="${horizon + 1}"]`)).toHaveCount(0);
    await expect(year.locator('optgroup[label="Upcoming"]')).toHaveCount(1);
  });

  test('opening the year select fills future years on an inplace watch row', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const year = inplaceWatchRow(journal).locator('.abh-library-viewing-year');
    const nowYear = new Date().getFullYear();
    const horizon = String(nowYear + 5);
    await year.evaluate((el, current) => {
      el.innerHTML = '';
      const opt = document.createElement('option');
      opt.value = String(current);
      opt.textContent = String(current);
      el.appendChild(opt);
      el.value = String(current);
      el.setAttribute('data-abh-horizon', String(current));
    }, nowYear);
    await expect(year.locator(`option[value="${horizon}"]`)).toHaveCount(0);
    await year.dispatchEvent('pointerdown');
    await expect(year.locator(`option[value="${horizon}"]`)).toHaveCount(1);
    await expect(year).toHaveAttribute('data-abh-horizon', horizon);
  });

  test('a stale year shell rebuilds options through the scheduling horizon', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const year = inplaceWatchRow(journal).locator('.abh-library-viewing-year');
    const nowYear = new Date().getFullYear();
    const horizon = String(nowYear + 5);
    await year.evaluate((el, current) => {
      el.innerHTML = '<option value="">Year</option>';
      const opt = document.createElement('option');
      opt.value = String(current);
      opt.textContent = String(current);
      el.appendChild(opt);
      el.value = String(current);
      el.removeAttribute('data-abh-horizon');
    }, nowYear);
    await year.focus();
    await expect(year.locator(`option[value="${horizon}"]`)).toHaveCount(1);
    await expect(year.locator('optgroup[label="Upcoming"] option[value="' + horizon + '"]')).toHaveCount(1);
    // Opt-in date rows keep a blank Year so Clear can empty the date.
    await expect(year.locator('option[value=""]')).toHaveCount(1);
  });

  test('journal day and month picks are not clamped to today', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const row = inplaceWatchRow(journal);
    const now = new Date();
    const nowYear = String(now.getFullYear());
    await row.locator('.abh-library-viewing-year').selectOption(nowYear);
    await expect(row.locator('.abh-library-viewing-month')).toBeEnabled();
    await expect(row.locator('.abh-library-viewing-month option[value="12"]:disabled')).toHaveCount(0);
    await row.locator('.abh-library-viewing-month').selectOption('12');
    await expect(row.locator('.abh-library-viewing-day')).toBeEnabled();
    await expect(row.locator('.abh-library-viewing-day option[value="31"]')).toHaveCount(1);
    await expect(row.locator('.abh-library-viewing-day option[value="31"]')).toBeEnabled();
    await row.locator('.abh-library-viewing-day').selectOption('31');
    await expect(row.locator('.abh-library-viewing-day')).toHaveValue('31');
    if (now.getMonth() < 11) {
      const laterMonth = String(now.getMonth() + 2).padStart(2, '0');
      await row.locator('.abh-library-viewing-month').selectOption(laterMonth);
      await expect(row.locator('.abh-library-viewing-month')).toHaveValue(laterMonth);
    }
  });

  test('Saw it to Someday keeps notes and scheduled dates', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    const noteText = `Keep scheduled note ${Date.now()}`;
    const nextYear = String(new Date().getFullYear() + 1);

    await journalPlace(page).getByRole('button', { name: 'Saw it', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });

    await startJournalWatch(page);
    const watch = inplaceWatchRow(journal);
    await watch.locator('.abh-library-viewing-year').selectOption(nextYear);
    await watch.locator('.abh-library-viewing-month').selectOption('12');
    await watch.locator('.abh-library-viewing-day').selectOption('12');
    await watch.locator('select.abh-library-viewing-format-input').selectOption('Theatrical');
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.journal-viewing-meta')).toContainText(new RegExp(`December 12,\\s*${nextYear}`));

    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(noteText);
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.journal-viewing--note')).toContainText(noteText);

    const saw = journalPlace(page).getByRole('button', { name: 'Saw it', exact: true });
    if (await saw.evaluate((el) => el.classList.contains('abh-icon-btn-active'))) {
      await unseeToSomeday(page);
    }
    await expect(saw).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(page.getByRole('link', { name: 'In my Someday Stack', exact: true })).toBeVisible({ timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Remove from library', exact: true })).toHaveClass(/abh-icon-btn-active/);
    await expect(journal.locator('.journal-viewing--note')).toContainText(noteText);
    await expect(journal.locator('.journal-viewing-meta')).toContainText(new RegExp(`December 12,\\s*${nextYear}`));
  });

  test('Saw it to Someday keeps notes and clears past watch dates', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    const noteText = `Keep past note ${Date.now()}`;

    await startJournalWatch(page);
    const watch = inplaceWatchRow(journal);
    await watch.locator('.abh-library-viewing-year').selectOption('2026');
    await watch.locator('.abh-library-viewing-month').selectOption('03');
    await watch.locator('.abh-library-viewing-day').selectOption('15');
    await watch.locator('select.abh-library-viewing-format-input').selectOption('Theatrical');
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.journal-viewing-meta')).toContainText(/March 15,\s*2026/);

    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(noteText);
    await saveJournalInplace(page, journal);
    await expect(journal.locator('.journal-viewing--note')).toContainText(noteText);

    await unseeToSomeday(page);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it', exact: true })).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
    await expect(page.getByRole('link', { name: 'In my Someday Stack', exact: true })).toBeVisible({ timeout: 15_000 });
    await expect(journalPlace(page).getByRole('button', { name: 'Remove from library', exact: true })).toHaveClass(/abh-icon-btn-active/);
    await expect(journal.locator('.journal-viewing--note')).toContainText(noteText);
    await expect(journal.locator('.journal-viewing-meta')).toHaveCount(0);
  });

  test('the Someday bookmark asks before it drops the listing', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await saveToSomeday(page);

    page.once('dialog', (dialog) => {
      expect(dialog.message()).toMatch(/Remove this movie from your library/);
      dialog.dismiss();
    });
    await journalSomeday(page).click();
    await expect(journalSomeday(page)).toHaveClass(/abh-icon-btn-active/);

    page.once('dialog', (dialog) => dialog.accept());
    await journalSomeday(page).click();
    await expect(journalSomeday(page)).not.toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });
  });

  test('an unwatched film asks before the Someday icon drops it from the library', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1 });
    const title = seeded.rows[0].title;
    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1&avail=any');

    const stackTile = page.locator('.abh-library-grid .movie-tile').filter({ hasText: title });
    const someday = (await hoverTileActions(stackTile)).getByRole('button', { name: 'Someday', exact: true });
    await expect(someday).toHaveClass(/abh-icon-btn-active/);

    page.once('dialog', (dialog) => dialog.dismiss());
    await someday.click();
    await expect(stackTile).toBeVisible();
    await expect(page.locator('.abh-library-grid .movie-tile')).toHaveCount(1);

    page.once('dialog', (dialog) => dialog.accept());
    await someday.click();
    await expect(page.locator('.abh-library-grid .movie-tile')).toHaveCount(0, { timeout: 15_000 });

    const watchedSeed = wp('library-seed', { ABH_ROWS: 1, ABH_WATCHED: 1 });
    await page.goto('/library/?watched=1');
    const watchedTile = page.locator('.abh-library-grid .movie-tile').filter({ hasText: watchedSeed.rows[0].title });
    const saw = (await hoverTileActions(watchedTile)).getByRole('button', { name: 'Saw it', exact: true });
    await expect(saw).toHaveClass(/abh-icon-btn-active/);
    page.once('dialog', (dialog) => dialog.dismiss());
    await saw.click();
    await expect(watchedTile).toBeVisible();
    page.once('dialog', (dialog) => dialog.accept());
    await saw.click();
    await expect(watchedTile).toHaveCount(0, { timeout: 15_000 });
  });

  test('a fifth Next Up film opens the full-queue prompt', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 4, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.rows).toHaveLength(4);
    if (!seeded.free || !seeded.free.url) {
      throw new Error('Need a writeup that is not already in Next up.');
    }
    await signIn(page, MEMBER);
    await page.goto(seeded.free.url);
    await page.waitForLoadState('domcontentloaded');
    const place = page.locator('.movie-page-hero-journal-place');
    await place.getByRole('button', { name: 'Next Up', exact: true }).click();
    const modal = page.locator('#abh-nextup-modal');
    await expect(modal).toBeVisible({ timeout: 15_000 });
    await expect(modal).toHaveClass(/is-queue-full/);
    await expect(modal.locator('.abh-nextup-modal-title')).toHaveText('Next Up is full');
    await expect(modal.locator('.abh-nextup-modal-full-msg')).toBeVisible();
    await expect(modal.locator('.abh-nextup-modal-full-msg')).toContainText('You already have four films in Next Up.');
    await expect(modal.locator('.abh-nextup-return')).toHaveCount(4);
    await expect(page.locator('#abh-queue-full')).toBeHidden();
    await modal.locator('.abh-nextup-modal-close').click();
    await expect(modal).toBeHidden({ timeout: 15_000 });
    await expect(place.getByRole('button', { name: 'Next Up', exact: true })).not.toHaveClass(/abh-icon-btn-active/);
  });

  test('a fifth Next up film asks which of the four to put back', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 4, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.rows).toHaveLength(4);
    if (!seeded.free || !seeded.free.url) {
      throw new Error('Need a writeup that is not already in Next up.');
    }
    await signIn(page, MEMBER);

    await page.goto(seeded.free.url);
    await page.waitForLoadState('domcontentloaded');
    const place = page.locator('.movie-page-hero-journal-place');
    const addToNextUp = place.getByRole('button', { name: 'Next Up', exact: true });
    await addToNextUp.click();

    // Four is the cap. Next Up names the four and confirms before displacing one.
    // Seeded queue rows return to Someday Stack.
    const modal = page.locator('#abh-nextup-modal');
    await expect(modal).toBeVisible({ timeout: 15_000 });
    await expect(modal).toHaveClass(/is-queue-full/);
    await expect(modal.locator('.abh-nextup-modal-title')).toHaveText('Next Up is full');
    await expect(modal.locator('.abh-nextup-modal-full-msg')).toContainText('You already have four films in Next Up.');
    const returns = modal.locator('.abh-nextup-return');
    await expect(returns).toHaveCount(4);
    await expect(modal.locator('.abh-nextup-origin').first()).toContainText(/Someday Stack/);
    await expect(page.locator('#abh-queue-full')).toBeHidden();

    // Backing out changes nothing: no row loses its place and the film stays out.
    await modal.locator('.abh-nextup-modal-close').click();
    await expect(modal).toBeHidden({ timeout: 15_000 });
    await expect(addToNextUp).not.toHaveClass(/abh-icon-btn-active/);

    await addToNextUp.click();
    await expect(modal).toBeVisible({ timeout: 15_000 });
    await expect(modal).toHaveClass(/is-queue-full/);
    await returns.first().click();
    const confirm = page.locator('#abh-rich-confirm');
    await expect(confirm).toBeVisible();
    await expect(confirm.locator('.abh-rich-confirm-title')).toContainText('Someday Stack');
    await confirm.locator('.abh-confirm-ok').click();
    // The displaced row returns to Someday Stack; the writeup takes the
    // freed slot and says so on the page it never left.
    await expect(place.getByRole('button', { name: 'Next Up', exact: true })).toHaveClass(/abh-icon-btn-active/, { timeout: 15_000 });

    await page.goto('/library/?unwatched=1&avail=any');
    await expect(page.locator('.abh-library-grid .movie-tile').first()).toBeVisible();
  });

  test('Next Up tapes can be dragged into a new order', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 4, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.rows.length).toBeGreaterThanOrEqual(2);
    await signIn(page, MEMBER);
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    await openNextUpModal(page);
    const tapes = nextUpModalTapes(page);
    await expect(tapes).toHaveCount(4);
    const first = await tapes.nth(0).getAttribute('aria-label');
    const second = await tapes.nth(1).getAttribute('aria-label');
    expect(first).toBeTruthy();
    expect(second).toBeTruthy();
    expect(first).not.toBe(second);

    const from = await tapes.nth(0).boundingBox();
    const to = await tapes.nth(1).boundingBox();
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x + to.width / 2 + 8, to.y + to.height / 2, { steps: 12 });
    await page.mouse.up();

    await expect(tapes.nth(0)).toHaveAttribute('aria-label', second);
    await expect(tapes.nth(1)).toHaveAttribute('aria-label', first);

    await page.reload();
    await openNextUpModal(page);
    const again = nextUpModalTapes(page);
    await expect(again.nth(0)).toHaveAttribute('aria-label', second);
    await expect(again.nth(1)).toHaveAttribute('aria-label', first);
  });

  test('Someday Stack does not show Next Up on the page', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 4, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1&sort=recent');
    await expect(page.locator('.abh-shelf.is-someday')).toHaveCount(0);
    await expect(page.locator('.abh-shelf-label')).toHaveCount(0);
    await expect(page.locator('#abh-nextup-dock')).toBeVisible();
    const nav = page.locator('.abh-top-bar');
    const sorts = page.locator('.controls-bar').first();
    const navBox = await nav.boundingBox();
    const sortsBox = await sorts.boundingBox();
    expect(navBox.y).toBeLessThan(sortsBox.y);
    await page.locator('#abh-conjure-dock .abh-conjure-dock-open').click();
    const modal = page.locator('#abh-conjure-modal');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.abh-conjure')).toBeVisible();
    await modal.locator('.abh-conjure-modal-close').click({ force: true });
    await expect(modal).toBeHidden();
    await page.goto('/library/?watched=1');
    await expect(page.locator('.abh-shelf.is-someday')).toHaveCount(0);
  });

  test('Someday Stack filters by viewing options', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1&sort=recent');
    const avail = page.getByRole('group', { name: 'Viewing options' });
    await expect(avail).toBeVisible();
    const compactAvail = (page.viewportSize()?.width ?? 1280) <= 768;
    const followAvail = async (name) => {
      await revealLibraryAvail(page);
      const link = avail.getByRole('link', { name, exact: true });
      await expect(link).toBeVisible();
      if (compactAvail) {
        const href = await link.getAttribute('href');
        expect(href).toBeTruthy();
        await page.goto(href);
        await revealLibraryAvail(page);
        return;
      }
      await link.click();
    };
    const cardBox = await page.locator('#primary').boundingBox();
    const titleBox = await page.locator('#primary .abh-discovery-tabs').boundingBox();
    expect(cardBox).toBeTruthy();
    expect(titleBox).toBeTruthy();
    if (!compactAvail) {
      expect(Math.abs(titleBox.x - cardBox.x)).toBeLessThan(20);
      expect(Math.abs(titleBox.x + titleBox.width - (cardBox.x + cardBox.width))).toBeLessThan(20);
      expect(titleBox.y - cardBox.y).toBeGreaterThanOrEqual(16);
      expect(titleBox.y - cardBox.y).toBeLessThan(28);
    }
    await revealLibraryAvail(page);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).toBeVisible();
    await expect(avail.getByRole('link', { name: 'Streams abroad', exact: true })).toBeVisible();
    await expect(avail.getByRole('link', { name: 'Physical media', exact: true })).toBeVisible();
    await expect(avail.getByRole('link', { name: 'Buried treasure', exact: true })).toBeVisible();
    const mineChip = avail.getByRole('checkbox', { name: 'On my services' });
    const hasSvcs = (await avail.getAttribute('data-has-services')) === '1';
    await expect(avail.getByRole('checkbox', { name: 'Streams here only' })).toHaveCount(0);
    await expect(mineChip).toBeVisible();
    await expect(mineChip).toHaveAttribute('aria-checked', hasSvcs ? 'true' : 'false');
    await expect(mineChip).toHaveCSS(
      'color',
      hasSvcs
        ? 'rgb(244, 193, 90)'
        : compactAvail
          ? 'rgba(154, 175, 187, 0.55)'
          : 'rgba(24, 37, 51, 0.5)'
    );
    if (!compactAvail) {
      await expect(mineChip).toHaveCSS(
        'background-color',
        hasSvcs ? 'rgb(24, 37, 51)' : 'rgba(0, 0, 0, 0)'
      );
    }
    await expect(avail.locator('.library-avail-opt[data-avail="local"] .abh-avail-icon--local svg')).toBeVisible();
    await expect(avail.locator('.library-avail-opt[data-avail="intl"] .abh-avail-icon--intl svg')).toBeVisible();
    await expect(avail.locator('.library-avail-opt[data-avail="disc"] .abh-avail-icon--disc svg')).toBeVisible();
    await expect(avail.locator('.library-avail-opt[data-avail="hunt"] .abh-avail-icon--hunt')).toBeVisible();
    await expect(avail.getByRole('link', { name: 'Buried treasure', exact: true }).locator('.abh-icon-tip')).toHaveText('No viewing options available');
    await expect(page.locator('#abh-library-someday-label')).toHaveText('Someday Stack');
    await expect(page.locator('#primary .abh-discovery-tabs')).toBeVisible();
    await expect(page.locator('.controls-bar .library-avail-switch')).toBeVisible();
    if (!compactAvail) {
      await expect(page.locator('.controls-bar .library-avail-switch')).toHaveCSS('background-color', 'rgb(22, 33, 41)');
    }
    await expect(page.getByRole('group', { name: 'Library shelves' })).toHaveCount(0);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).toHaveClass(/is-current/);
    await expect(page).not.toHaveURL(/avail=/);

    await followAvail('Streams here');
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page).toHaveURL(/avail=any/);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).not.toHaveClass(/is-current/);
    await expect(mineChip).toHaveCSS(
      'color',
      compactAvail ? 'rgb(154, 175, 187)' : 'rgba(154, 175, 187, 0.22)'
    );

    await followAvail('Streams here');
    await expect(page).toHaveURL(/avail=local/);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).toHaveClass(/is-current/);
    await expect(avail.locator('.library-avail-opt.is-current .abh-avail-icon')).toHaveCSS(
      'color',
      compactAvail ? 'rgb(244, 193, 90)' : 'rgb(24, 37, 51)'
    );
    await expect(avail.getByRole('checkbox', { name: 'Streams here only' })).toHaveCount(0);
    await expect(page.locator('#abh-library-someday-label')).toHaveText('Someday Stack');
    await expect(avail.getByRole('checkbox', { name: 'My services', exact: true })).toHaveCount(0);
    await expect(mineChip).toBeVisible();
    await expect(mineChip).toHaveAttribute('aria-checked', 'false');
    await expect(mineChip.locator('.abh-icon-tip')).toHaveText('Listed on the services you picked');
    await expect(avail.locator('.library-avail-opt[data-avail="intl"] .library-avail-mine')).toHaveCount(0);
    await expect(avail.locator('.library-avail-opt[data-avail="disc"] .library-avail-mine')).toHaveCount(0);

    await mineChip.click();
    await expect(page).toHaveURL(/avail=local-mine/);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).toHaveClass(/is-current/);
    await expect(mineChip).toHaveAttribute('aria-checked', 'true');
    await mineChip.click();
    await expect(page).toHaveURL(/avail=local(?!-mine)/);
    await expect(mineChip).toHaveAttribute('aria-checked', 'false');

    await revealLibraryAvail(page);
    await followAvail('Physical media');
    await expect(page).toHaveURL(/avail=local(%2C|,)disc/);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).toHaveClass(/is-current/);
    await expect(avail.getByRole('link', { name: 'Physical media', exact: true })).toHaveClass(/is-current/);
    await expect(avail.getByRole('link', { name: 'Streams abroad', exact: true })).not.toHaveClass(/is-current/);

    await followAvail('Streams here');
    await expect(page).toHaveURL(/avail=disc/);
    await expect(page).not.toHaveURL(/avail=local/);
    await expect(avail.getByRole('link', { name: 'Streams here', exact: true })).not.toHaveClass(/is-current/);
    await expect(avail.getByRole('link', { name: 'Physical media', exact: true })).toHaveClass(/is-current/);
    const discOnly = avail.getByRole('checkbox', { name: 'Physical media only' });
    await expect(discOnly).toBeVisible();
    await expect(discOnly.locator('.abh-icon-tip')).toHaveText('Does not stream anywhere');
    const discOnlyBox = await discOnly.boundingBox();
    expect(discOnlyBox && discOnlyBox.width).toBeGreaterThan(24);

    await followAvail('Physical media');
    await expect(page).toHaveURL(/avail=any/);
    await expect(avail.getByRole('link', { name: 'Physical media', exact: true })).not.toHaveClass(/is-current/);

    await followAvail('Streams abroad');
    await expect(page).toHaveURL(/avail=intl/);
    await expect(avail.getByRole('link', { name: 'Streams abroad', exact: true })).toHaveClass(/is-current/);
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toBeVisible();
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toHaveAttribute('aria-checked', 'false');
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toContainText('Only');
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toHaveCSS(
      'color',
      compactAvail ? 'rgba(154, 175, 187, 0.55)' : 'rgba(24, 37, 51, 0.5)'
    );
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' }).locator('.abh-icon-tip')).toHaveText('Does not stream here');

    await avail.getByRole('checkbox', { name: 'Streams abroad only' }).click();
    await expect(page).toHaveURL(/avail=intl-only/);
    await expect(avail.getByRole('link', { name: 'Streams abroad', exact: true })).toHaveClass(/is-current/);
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toHaveAttribute('aria-checked', 'true');
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toHaveCSS(
      'background-color',
      'rgb(24, 37, 51)'
    );
    const abroad = avail.locator('.library-avail-opt[data-avail="intl"]');
    await expect(abroad).toHaveCSS(
      'background-color',
      compactAvail ? 'rgba(0, 0, 0, 0)' : 'rgb(244, 193, 90)'
    );
    const mainBox = await abroad.locator('.library-avail-main').boundingBox();
    const onlyBox = await avail.getByRole('checkbox', { name: 'Streams abroad only' }).boundingBox();
    expect(mainBox && onlyBox).toBeTruthy();
    expect(onlyBox.x - (mainBox.x + mainBox.width)).toBeGreaterThanOrEqual(4);
    expect(onlyBox.x - (mainBox.x + mainBox.width)).toBeLessThan(12);
    expect(Math.abs((mainBox.y + mainBox.height / 2) - (onlyBox.y + onlyBox.height / 2))).toBeLessThan(4);

    await avail.getByRole('checkbox', { name: 'Streams abroad only' }).click();
    await expect(page).toHaveURL(/avail=intl/);
    await expect(page).not.toHaveURL(/intl-only/);
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).toHaveAttribute('aria-checked', 'false');
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).not.toHaveCSS('background-color', 'rgb(244, 193, 90)');
    await expect(avail.getByRole('checkbox', { name: 'Streams abroad only' })).not.toHaveCSS('background-color', 'rgb(24, 37, 51)');

    await page.goto('/library/?watched=1');
    await expect(page.getByRole('group', { name: 'Viewing options' })).toHaveCount(0);
  });

  test('Next Up tapes show which of your services are streaming them', async ({ page }) => {
    const seeded = wp('shelf-mine-seed');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.expect.length).toBeGreaterThan(0);
    const onTape = seeded.expect.find((row) => String(row.tmdb) === String(seeded.tmdb_on));
    expect(onTape).toBeTruthy();
    expect(onTape.ids).toContain(seeded.svc);

    await signIn(page, MEMBER);
    await page.goto('/');
    await openNextUpModal(page);
    const shelf = page.locator('#abh-nextup-modal .abh-shelf');
    await expect(shelf.locator('.abh-shelf-box')).toHaveCount(seeded.expect.length);

    for (const row of seeded.expect) {
      const tape = shelf.locator(`.abh-shelf-box[data-tmdb="${row.tmdb}"]`);
      await expect(tape).toHaveCount(1);
      // Member services are the gold-edged chips. The tape no longer prints
      // a separate "On your streaming services" line.
      await expect(tape.locator('.abh-nextup-mine-label')).toHaveCount(0);
      if (!row.ids.length) {
        await expect(tape.locator('.abh-shelf-mine-chip.is-mine')).toHaveCount(0);
        continue;
      }
      await expect(tape.locator('.abh-nextup-mine')).toHaveClass(/is-on/);
      for (const id of row.ids) {
        const chip = tape.locator(`.abh-shelf-mine [data-svc="${id}"]`);
        await expect(chip).toBeVisible();
        await expect(chip).toHaveClass(/is-mine/);
      }
    }

    const seededLogo = shelf.locator(
      `.abh-shelf-box[data-tmdb="${seeded.tmdb_on}"] .abh-shelf-mine [data-svc="${seeded.svc}"]`
    );
    await expect(seededLogo).toBeVisible();
    const box = await seededLogo.boundingBox();
    expect(box).toBeTruthy();
    expect(box.width).toBeGreaterThan(20);
    expect(box.width).toBeLessThan(180);
    expect(box.height).toBeGreaterThanOrEqual(20);
    expect(box.height).toBeLessThan(40);
  });

  test('Next Up shows catalog streaming and disc lines when the tape is not on my services', async ({ page }) => {
    const seeded = wp('shelf-catalog-seed');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(String(seeded.mine_html || '')).toContain('is-off');
    expect(String(seeded.mine_html || '')).toContain(`data-svc="${seeded.svc}"`);
    expect(String(seeded.mine_html || '')).toMatch(/Blu-ray/);

    await signIn(page, MEMBER);
    await page.goto('/');
    await openNextUpModal(page);
    const tape = page.locator(`#abh-nextup-modal .abh-shelf-box[data-tmdb="${seeded.tmdb}"]`);
    await expect(tape).toBeVisible();
    await expect(tape.locator('.abh-nextup-mine')).toHaveClass(/is-off/);
    await expect(tape.locator('.abh-shelf-mine-chip.is-mine')).toHaveCount(0);
    const catalog = tape.locator(`.abh-shelf-mine [data-svc="${seeded.svc}"]`);
    if (await catalog.count()) {
      await expect(catalog).toBeVisible();
      await expect(catalog).toHaveAttribute('title', /Listed on/);
    } else {
      await expect(tape.locator('.abh-nextup-mine-more')).toHaveAttribute('title', new RegExp(seeded.svc_name || 'Netflix'));
    }
    const disc = tape.locator('.abh-shelf-mine-chip.is-disc');
    if (await disc.count()) {
      await expect(disc.first()).toBeVisible();
      await expect(disc.first()).toHaveAttribute('title', /Available on/);
      await expect(disc.first()).toHaveAttribute('aria-label', /Blu-ray/);
    } else {
      await expect(tape.locator('.abh-nextup-mine-more')).toHaveAttribute('title', /Blu-ray/);
    }
    await expect(tape.locator('.abh-nextup-mine-label')).toHaveCount(0);
  });

  test('phone Someday viewing and sort menus open as compact summaries', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1&sort=recent');
    const availMenu = page.locator('.library-avail-switch details.library-avail-menu');
    const sortMenu = page.locator('.library-sort details.library-sort-menu');
    await expect(availMenu).toBeVisible();
    await expect(sortMenu).toBeVisible();
    await expect(availMenu.locator('> summary')).toHaveText('Streams here');
    await expect(availMenu).toHaveJSProperty('open', false);
    await expect(page.locator('.library-avail-switch a.library-avail-main').first()).toBeHidden();
    await revealLibraryAvail(page);
    await expect(availMenu).toHaveJSProperty('open', true);
    await expect(page.getByRole('link', { name: 'Streams here', exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Streams abroad', exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Physical media', exact: true })).toBeVisible();
    await page.locator('body').click({ position: { x: 8, y: 8 } });
    await expect(availMenu).toHaveJSProperty('open', false);
    await revealLibrarySort(page);
    await expect(sortMenu).toHaveJSProperty('open', true);
    await expect(page.locator('.library-sort a.library-sort-opt').first()).toBeVisible();
  });

  test('Someday tiles chip a saved store when the film is rent-only there', async ({ page }) => {
    const seeded = wp('mine-rent-chip');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(String(seeded.html || '')).toContain(`data-svc="${seeded.svc}"`);

    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1');
    const tile = page.locator(`.abh-library-grid .movie-tile[data-tmdb="${seeded.tmdb}"]`);
    await expect(tile).toBeVisible();
    await expect(tile.locator(`.abh-shelf-mine [data-svc="${seeded.svc}"]`)).toBeVisible();
    await expect(tile.locator('.abh-shelf-mine-name')).toContainText(/amazon/i);
  });

  test('movie hero lists rent or buy services apart from "on your services"', async ({ page }) => {
    const seeded = wp('mine-rent-chip');
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(String(seeded.tmdb || '')).toMatch(/^\d+$/);

    await signIn(page, MEMBER);
    await page.goto(`/movie/${seeded.tmdb}/`);
    const mine = page.locator('.movie-page-hero-mine');
    await expect(mine).toBeVisible();
    // The seeded offer is rent-only, so it is not part of a subscription.
    await expect(mine).toHaveClass(/is-off/);
    await expect(mine).toHaveClass(/has-shop/);
    await expect(mine).toHaveAttribute('aria-label', /rent or buy/i);
    await expect(mine).not.toContainText(/On your services:/);
    await expect(mine.locator('.movie-page-hero-mine-label')).toHaveText(/Can be rented or bought at:/);
    const chip = mine.locator(`.abh-shelf-mine [data-svc="${seeded.svc}"]`);
    await expect(chip).toBeVisible();
    await expect(chip).toHaveAttribute('title', /rent or buy on/i);
    await expect(mine.locator('.abh-shelf-mine-name')).toContainText(/amazon/i);
  });

  test('opening a Next Up tape lands on the movie and highlights the closed journal', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    await signIn(page, MEMBER);
    await page.goto('/');
    await openNextUpModal(page);
    const tape = nextUpModalTapes(page).first();
    await expect(tape).toBeVisible();
    const cover = tape.locator('a.abh-shelf-cover-link');
    await expect(cover).toHaveAttribute('href', /journal=watch/);
    if (mobileNav(page)) {
      await cover.click();
      await expect(tape).toHaveClass(/is-shelf-peek/);
    }
    await cover.click();
    await expect(page).toHaveURL(/\/movie\//);
    await page.waitForLoadState('domcontentloaded');
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journalPlace(page).getByRole('link', { name: /Next Up/ })).toBeVisible();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(inplaceNoteRow(journal)).toHaveCount(0);
    await expect(inplaceWatchRow(journal).getByRole('combobox', { name: 'Year' })).toBeVisible();
    await expect(journal.getByRole('button', { name: 'Format' })).toBeVisible();
    await expect(journal.locator('.abh-journal-today-chip')).toBeVisible();
    await expect(inplaceWatchRow(journal)).toBeVisible();
    await expect(journal).toHaveClass(/is-nextup-arrive/);
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await expect(journal.locator('.movie-page-hero-journal-editor')).toBeHidden();
    await journal.locator('.abh-library-inplace-cancel').click();
    await expect(journal).not.toHaveClass(/is-nextup-arrive/);
  });

  test('Next Up tapes have a Remove control under the box', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 2, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.rows.length).toBeGreaterThanOrEqual(2);
    await signIn(page, MEMBER);
    await page.goto('/');
    await openNextUpModal(page);
    await expect(page.locator('#abh-nextup-modal-title')).toHaveText('Next up');
    const tapes = nextUpModalTapes(page);
    await expect(tapes).toHaveCount(2);
    const stacked = await tapes.evaluateAll((els) =>
      els.map((el) => {
        const box = el.getBoundingClientRect();
        return { x: box.x, y: box.y, width: box.width, height: box.height };
      })
    );
    expect(stacked[0].height).toBeGreaterThan(80);
    expect(stacked[0].height).toBeGreaterThan(stacked[0].width * 0.8);
    const stackedVertically =
      stacked[1].y > stacked[0].y + stacked[0].height - 8 && Math.abs(stacked[1].x - stacked[0].x) < 24;
    const stackedHorizontally =
      stacked[1].x > stacked[0].x + stacked[0].width - 8 && Math.abs(stacked[1].y - stacked[0].y) < 24;
    expect(stackedVertically || stackedHorizontally).toBe(true);
    const first = tapes.first();
    const label = await first.getAttribute('aria-label');
    expect(label).toBeTruthy();
    await expect(first.locator('.abh-shelf-caption')).toBeVisible();
    await expect(page.locator('#abh-nextup-modal .abh-nextup-modal-reel')).toHaveCount(0);
    await expect(page.locator('#abh-nextup-modal .abh-stack-streams')).toHaveCount(0);
    await expect(first.locator('.abh-taste-actions')).toHaveCount(0);
    // Modal tapes keep Remove under the box. The four journal icons stay off.
    await expect(first.locator('.abh-shelf-tape-actions')).toBeVisible();
    await expect(first.getByRole('button', { name: 'Remove from Next up' })).toBeVisible();
    await expect(first.getByRole('button', { name: 'Someday', exact: true })).toHaveCount(0);
    await expect(first.getByRole('button', { name: 'Next Up', exact: true })).toHaveCount(0);
    await expect(first.getByRole('button', { name: 'Saw it', exact: true })).toHaveCount(0);
    await expect(first.getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(page.locator('#abh-nextup-modal')).toBeHidden();
  });

  test('Next Up tapes mark Watched and Loved when the queued film already has those', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1, ABH_QUEUED: 1, ABH_WATCHED: 1, ABH_RATING: 4 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.rows.length).toBeGreaterThanOrEqual(1);
    await signIn(page, MEMBER);
    await page.goto('/');
    await openNextUpModal(page);
    const tape = nextUpModalTapes(page).first();
    await expect(tape).toBeVisible();
    await expect(tape.getByRole('button', { name: 'Remove from Next up' })).toBeVisible();
    await expect(tape.getByRole('button', { name: 'Saw it', exact: true })).toHaveCount(0);
    await expect(tape.getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveCount(0);
  });

  test('Someday search also finds unwatched Next Up films', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 1, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    const title = seeded.rows[0].title;
    expect(title).toBeTruthy();
    await signIn(page, MEMBER);
    await page.goto('/library/?unwatched=1&sort=recent');
    const librarySearch = await openHeaderSearch(page);
    await librarySearch.locator('input[type="search"]').click();
    await expect(librarySearch.locator('.abh-search-mode-opt[data-mode="someday"]')).toHaveAttribute('aria-pressed', 'true');
    await librarySearch.locator('input[type="search"]').fill(title);
    await expect(page.locator('.abh-movie-search-results li[data-index]').first()).toContainText(title, {
      timeout: 15_000,
    });
    await librarySearch.getByRole('button', { name: 'Search', exact: true }).click({ force: mobileNav(page) });
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page).toHaveURL(/[?&]q=/);
    await expect(page.locator('.abh-library-grid .abh-library-tile-title')).toContainText(title);
  });

  test('the homepage shows Picks and Someday Stack for members with Next Up', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 3, ABH_QUEUED: 1 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(homePicks(shelf).first()).toBeVisible();
    expect(await homePicks(shelf).count()).toBeGreaterThan(1);
    await expect(shelf.locator('.abh-shelf-rail-someday')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-rail-watched')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-rail-picks')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-add-nextup')).toHaveCount(0);
    await expect(page.locator('.abh-home-recent-stack a.abh-conjure-stack-progress')).toHaveCount(0);
    if (phoneHeader(page)) {
      await clickShelfNav(page, 'someday');
    } else {
      const stack = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
      await expect(stack).toBeVisible();
      await expect(stack).toHaveAttribute('href', /unwatched=1/);
      await stack.click();
    }
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page.locator('.abh-shelf.is-someday')).toHaveCount(0);
  });

  test('a tap on a side Pick focuses it on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const nowBox = shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box');
    const startName = await nowBox.getAttribute('aria-label');
    const next = shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost)').first();
    await expect(next).toBeVisible();
    const nextName = await next.locator('.abh-shelf-box').getAttribute('aria-label');
    expect(nextName).toBeTruthy();
    expect(nextName).not.toBe(startName);
    await waitForPicksStep(shelf);
    await next.evaluate((el) => el.click());
    await expect(nowBox).not.toHaveAttribute('aria-label', startName, { timeout: 15_000 });
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', nextName);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now')).not.toHaveClass(/is-picks-peek/);
    await expect(page).not.toHaveURL(/\/movie\//);
  });

  test('a sideways swipe advances home Picks on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const nowBox = shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box');
    const startName = await nowBox.getAttribute('aria-label');
    const nextName = await shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) .abh-shelf-box').getAttribute('aria-label');
    expect(nextName).toBeTruthy();
    expect(nextName).not.toBe(startName);
    const box = await nowBox.boundingBox();
    expect(box).toBeTruthy();
    const x = box.x + box.width / 2;
    const y = box.y + box.height / 2;
    await waitForPicksStep(shelf);
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x - 90, y, { steps: 10 });
    await page.mouse.up();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', nextName, { timeout: 15_000 });
    await expect(page).not.toHaveURL(/\/movie\//);
  });

  test('a vertical swipe over home Picks still scrolls the phone page', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const now = shelf.locator('.abh-shelf-pick.is-picks-now');
    const nowBox = now.locator('.abh-shelf-box');
    const startName = await nowBox.getAttribute('aria-label');
    await expect(now).toHaveCSS('touch-action', 'pan-y');
    await nowBox.hover();
    await page.mouse.wheel(0, 480);
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(40);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', startName);
  });

  test('home Picks action icons overlap the bottom of the tape on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    const tapeBox = pick.locator('.abh-shelf-box');
    const tape = await tapeBox.boundingBox();
    expect(tape).toBeTruthy();
    const actions = pick.locator('.abh-taste-actions');
    await expect(actions).toBeVisible();
    const buttons = actions.locator('.abh-icon-btn');
    await expect(buttons).toHaveCount(4);
    for (let i = 0; i < 4; i += 1) {
      const btn = await buttons.nth(i).boundingBox();
      expect(btn.x).toBeGreaterThanOrEqual(tape.x - 24);
      expect(btn.x + btn.width).toBeLessThanOrEqual(tape.x + tape.width + 24);
      expect(btn.y).toBeGreaterThan(tape.y + tape.height * 0.5);
      // Icons sit on the lower half and may hang just below the tape edge.
      expect(btn.y).toBeLessThan(tape.y + tape.height + 24);
      expect(btn.y + btn.height).toBeGreaterThan(tape.y + tape.height - 24);
    }
    await expect(shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) > .abh-taste-actions')).toBeHidden();
    await tapeBox.hover();
    const metaText = pick.locator('.abh-taste-meta > :not(.abh-taste-actions)').last();
    await expect(pick.locator('.abh-taste-name')).toBeVisible();
    const textBox = await metaText.boundingBox();
    const actionsBox = await actions.boundingBox();
    expect(textBox).toBeTruthy();
    expect(actionsBox).toBeTruthy();
    expect(textBox.y + textBox.height).toBeLessThanOrEqual(actionsBox.y - 4);
  });

  test('home Picks action buttons only work on the front tape', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const now = shelf.locator('.abh-shelf-pick.is-picks-now');
    const next = shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost)');
    const nowName = await now.locator('.abh-shelf-box').getAttribute('aria-label');
    const nextName = await next.locator('.abh-shelf-box').getAttribute('aria-label');
    await expect(now.locator('.abh-taste-actions')).toBeVisible();
    await expect(next.locator('.abh-taste-actions')).toBeHidden();
    if (mobileNav(page)) {
      await next.locator('a.abh-shelf-cover-link').click();
    } else {
      await next.locator('.abh-taste-someday').click({ force: true });
    }
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', nextName);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box')).toHaveAttribute('aria-label', nowName);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-taste-actions')).toBeVisible();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) > .abh-taste-actions')).toBeHidden();
  });

  test('home Picks action buttons drop the film from the carousel', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const now = shelf.locator('.abh-shelf-pick.is-picks-now');
    const nowName = await now.locator('.abh-shelf-box').getAttribute('aria-label');
    expect(nowName).toBeTruthy();
    await now.locator('.abh-taste-someday').click();
    await expect.poll(async () =>
      shelf.locator('.abh-shelf-pick:not(.abh-shelf-picks-ghost) .abh-shelf-box').evaluateAll(
        (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
        nowName
      )
    ).toBe(false);
  });

  test('home Picks does not show the same film twice in the window', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(homePicks(shelf).first()).toBeVisible();
    const visibleBoxes = shelf.locator(
      '.abh-shelf-pick.is-picks-now .abh-shelf-box, .abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box, .abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) .abh-shelf-box, .abh-shelf-pick.is-picks-far-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box, .abh-shelf-pick.is-picks-far-next:not(.abh-shelf-picks-ghost) .abh-shelf-box'
    );
    const labels = async () => visibleBoxes.evaluateAll((els) => els.map((el) => el.getAttribute('aria-label')).filter(Boolean));
    const first = await labels();
    expect(first.length).toBeGreaterThan(1);
    expect(new Set(first).size).toBe(first.length);
    await shelf.evaluate((el) => {
      const tiles = Array.prototype.slice.call(el.querySelectorAll('.abh-shelf-pick:not(.abh-shelf-picks-ghost)'));
      tiles.slice(2).forEach((tile) => tile.remove());
      el._picksNoMore = true;
      el._picksSeen = null;
      el.setAttribute('data-picks-at', tiles.length > 1 ? '1' : '0');
      if (typeof window.abhLayoutPicks === 'function') window.abhLayoutPicks(el);
    });
    const squeezed = await labels();
    expect(squeezed.length).toBeGreaterThan(0);
    expect(new Set(squeezed).size).toBe(squeezed.length);
  });

  test('home Picks keeps a far-right tape near the end of the row', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(homePicks(shelf).first()).toBeVisible();
    const n = await homePicks(shelf).count();
    expect(n).toBeGreaterThanOrEqual(5);
    await shelf.evaluate((el) => {
      const tiles = Array.prototype.slice.call(el.querySelectorAll('.abh-shelf-pick:not(.abh-shelf-picks-ghost)'));
      el.setAttribute('data-picks-at', String(Math.max(0, tiles.length - 2)));
      if (typeof window.abhLayoutPicks === 'function') window.abhLayoutPicks(el);
    });
    const farNext = shelf.locator('.abh-shelf-pick.is-picks-far-next:not(.abh-shelf-picks-ghost)');
    await expect(farNext).toBeVisible();
    const windowBoxes = shelf.locator(
      '.abh-shelf-pick.is-picks-now .abh-shelf-box, .abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box, .abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) .abh-shelf-box, .abh-shelf-pick.is-picks-far-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box, .abh-shelf-pick.is-picks-far-next:not(.abh-shelf-picks-ghost) .abh-shelf-box'
    );
    const windowLabels = await windowBoxes.evaluateAll((els) => els.map((el) => el.getAttribute('aria-label')).filter(Boolean));
    expect(windowLabels.length).toBeGreaterThanOrEqual(4);
    expect(new Set(windowLabels).size).toBe(windowLabels.length);
  });

  test('home Picks fills an empty next slot from the catalog', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(homePicks(shelf).first()).toBeVisible();
    await shelf.evaluate((el) => {
      const tiles = Array.prototype.slice.call(el.querySelectorAll('.abh-shelf-pick:not(.abh-shelf-picks-ghost)'));
      tiles.slice(3).forEach((tile) => tile.remove());
      el._picksNoMore = false;
      el._picksMisses = 0;
      el._picksMore = null;
      el._picksUrgent = false;
      el.setAttribute('data-picks-at', '2');
      if (typeof window.abhLayoutPicks === 'function') window.abhLayoutPicks(el);
    });
    await expect(shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost)')).toBeVisible({ timeout: 8_000 });
    await expect(shelf).not.toHaveClass(/is-filling/, { timeout: 8_000 });
  });

  test('the homepage shows Picks as 3D boxes', async ({ page }) => {
    test.setTimeout(90_000);
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = page.locator('.abh-shelf.is-home');
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(homePicks(shelf).first()).toBeVisible();
    const startN = await homePicks(shelf).count();
    expect(startN).toBeGreaterThan(1);
    await expect(shelf.locator('.abh-taste-name').first()).toBeAttached();
    await expect(shelf.locator('.abh-taste-trailer, .abh-syn-preview').first()).toBeAttached();
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    const tapeBox = pick.locator('.abh-shelf-box');
    const tape = await tapeBox.boundingBox();
    expect(tape).toBeTruthy();
    expect(tape.height).toBeGreaterThan(tape.width * 1.15);
    const prevTape = await shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box').boundingBox();
    const nextTape = await shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) .abh-shelf-box').boundingBox();
    expect(prevTape).toBeTruthy();
    expect(nextTape).toBeTruthy();
    const sideMin = mobileNav(page) ? 0.65 : 0.7;
    expect(prevTape.width / tape.width).toBeGreaterThan(sideMin);
    expect(prevTape.width / tape.width).toBeLessThan(0.82);
    expect(nextTape.width / tape.width).toBeGreaterThan(sideMin);
    expect(nextTape.width / tape.width).toBeLessThan(0.82);
    expect(prevTape.x + prevTape.width).toBeGreaterThan(tape.x + 8);
    expect(nextTape.x).toBeLessThan(tape.x + tape.width - 8);
    const farPrev = await shelf.locator('.abh-shelf-pick.is-picks-far-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box').boundingBox();
    const farNext = await shelf.locator('.abh-shelf-pick.is-picks-far-next:not(.abh-shelf-picks-ghost) .abh-shelf-box').boundingBox();
    expect(farPrev).toBeTruthy();
    expect(farNext).toBeTruthy();
    expect(farPrev.width).toBeLessThan(prevTape.width - 8);
    expect(farNext.width).toBeLessThan(nextTape.width - 8);
    expect(farPrev.x + farPrev.width).toBeGreaterThan(prevTape.x + 8);
    expect(farNext.x).toBeLessThan(nextTape.x + nextTape.width - 8);
    if (mobileNav(page)) {
      await expect(pick.locator('.abh-taste-name')).toBeVisible();
    } else {
      await expect(pick.locator('.abh-taste-name')).not.toBeVisible();
      await tapeBox.hover();
      await expect(pick.locator('.abh-taste-name')).toBeVisible();
      const titleBox = await pick.locator('.abh-taste-name').boundingBox();
      expect(titleBox).toBeTruthy();
      expect(titleBox.y).toBeGreaterThan(tape.y + tape.height * 0.45);
      expect(titleBox.y + titleBox.height).toBeLessThanOrEqual(tape.y + tape.height + 2);
      const hoveredTape = await tapeBox.boundingBox();
      expect(hoveredTape.height).toBeLessThanOrEqual(tape.height + 2);
      const play = pick.locator('.abh-taste-trailer');
      if (await play.count()) {
        await play.hover({ force: true });
        await expect(play.locator('.abh-icon-tip')).toHaveText('Trailer');
        await expect(play.locator('.abh-icon-tip')).toBeVisible();
      }
    }
    await shelf.locator('.abh-shelf-picks-clear').hover();
    const because = pick.locator('.abh-taste-because');
    if (await because.count()) {
      await expect(because).toBeVisible();
      const becauseBox = await because.boundingBox();
      expect(becauseBox.y + becauseBox.height).toBeLessThanOrEqual(tape.y + 1);
    }
    await expect(shelf.locator('.abh-shelf-add-nextup')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-rail-someday')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-rail-watched')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-rail-picks')).toHaveCount(0);
    await expect(shelf.locator('#abh-front-picks-label')).toHaveText('Picks');
    await expect(page.locator('.abh-discovery-tabs a[aria-current="page"]')).toHaveText('Picks');
    await expect(shelf.locator('a.abh-loop-nav-picks')).toHaveCount(0);
    await expect(pick.locator('.abh-taste-kicker')).toHaveCount(0);
    await expect(pick.locator('.abh-taste-actions')).toBeVisible();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) > .abh-taste-actions')).toBeHidden();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost) > .abh-taste-actions')).toBeHidden();
    const nextPick = shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost)');
    const nextSyn = nextPick.locator('.abh-syn-preview');
    if ((await nextSyn.count()) && !mobileNav(page)) {
      await nextPick.locator('.abh-shelf-box').hover();
      await expect(nextSyn).toHaveCSS('visibility', 'hidden');
    }
    const prevChevron = await shelf.locator('.abh-shelf-picks-prev').boundingBox();
    const nextChevron = await shelf.locator('.abh-shelf-picks-clear').boundingBox();
    const prevMid = prevChevron.x + prevChevron.width / 2;
    const nextMid = nextChevron.x + nextChevron.width / 2;
    expect(prevMid).toBeGreaterThan(prevTape.x);
    expect(prevMid).toBeLessThan(tape.x + tape.width / 2);
    expect(nextMid).toBeLessThan(nextTape.x + nextTape.width);
    expect(nextMid).toBeGreaterThan(tape.x + tape.width / 2);
    const syn = pick.locator('.abh-syn-preview');
    if ((await syn.count()) && !mobileNav(page)) {
      const cue = pick.locator('.abh-taste-listing-cue');
      if (await cue.count()) {
        await expect(cue).toBeHidden();
        await tapeBox.hover();
        await expect(cue).toBeVisible();
        await cue.hover();
      } else {
        await tapeBox.hover();
      }
      await expect(syn).toHaveCSS('visibility', 'visible');
      const copy = await pick.locator('.abh-syn-preview-copy').boundingBox();
      expect(copy).toBeTruthy();
      expect(copy.x).toBeGreaterThan(prevChevron.x + prevChevron.width - 2);
      expect(copy.x + copy.width).toBeLessThan(nextChevron.x + 2);
      await shelf.locator('.abh-shelf-picks-clear').hover();
    }
    const actions = await hoverHomePickActions(pick);
    await expect(actions.locator('.abh-icon-btn')).toHaveCount(4);
    await expect(actions.getByRole('button', { name: 'Next Up', exact: true })).toBeVisible();
    await expect(pick.locator('.abh-taste-hide')).toHaveCount(0);
    await expect(pick.locator('.abh-picks-reject')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-picks-clear')).toHaveText('Next');
    await expect(shelf.locator('.abh-shelf-picks-prev')).toHaveText('Previous');
    await expect(shelf.locator('.abh-shelf-picks-prev')).toBeEnabled();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost)')).toBeVisible();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-next:not(.abh-shelf-picks-ghost)')).toBeVisible();
    await expect(shelf.locator('.abh-shelf-picks-undo')).toHaveCount(0);
    await expect(pick.locator('.abh-taste-someday')).toHaveAttribute('aria-label', 'Someday');
    const actionBox = await actions.boundingBox();
    expect(actionBox.y).toBeGreaterThan(tape.y + tape.height * 0.5);
    const firstName = await pick.locator('.abh-shelf-box').getAttribute('aria-label');
    await advanceHomePicks(shelf);
    await expect(shelf.locator('.abh-shelf-picks-prev')).toBeEnabled();
    await waitForPicksStep(shelf);
    await shelf.locator('.abh-shelf-picks-prev').click();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', firstName);
    const row = shelf.locator('.abh-shelf-row');
    const rowWidth = (await row.boundingBox()).width;
    const moved = await pick.locator('.abh-shelf-box').getAttribute('aria-label');
    const beforePrev = await shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box').getAttribute('aria-label');
    await clickHomePickAction(pick, 'Someday');
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', moved);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(shelf).not.toHaveClass(/is-filling/);
    expect(await homePicks(shelf).count()).toBeGreaterThan(1);
    expect((await row.boundingBox()).width).toBeCloseTo(rowWidth, 0);
    await expect(shelf.locator('.abh-shelf-picks-undo')).toHaveCount(0);
    await expect(shelf.locator('.abh-shelf-picks-prev')).toBeEnabled();
    // Someday drops the film from the carousel, so Previous keeps the tape that was already behind it.
    await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      moved
    )).toBe(false);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box')).toHaveAttribute('aria-label', beforePrev);
    await waitForPicksStep(shelf);
    await shelf.locator('.abh-shelf-picks-prev').click();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', beforePrev);
    await waitForPicksStep(shelf);
    await shelf.locator('.abh-shelf-picks-clear').click();
    const saw = shelf.locator('.abh-shelf-pick.is-picks-now');
    const sawName = await saw.locator('.abh-shelf-box').getAttribute('aria-label');
    await clickHomePickAction(saw, 'Saw it');
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', sawName);
    await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      sawName
    )).toBe(false);
    await expect(shelf).toHaveClass(/is-picks/);
    expect(await homePicks(shelf).count()).toBeGreaterThan(1);
    expect((await row.boundingBox()).width).toBeCloseTo(rowWidth, 0);
    await expect(shelf.locator('.abh-shelf-picks-undo')).toHaveCount(0);
    if (await shelf.locator('.abh-shelf-picks-prev').isEnabled()) {
      await waitForPicksStep(shelf);
      await shelf.locator('.abh-shelf-picks-prev').click();
      await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', sawName);
    }
  });

  test('homepage Picks Watched takes the tape off the row', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    await expect(pick).toBeVisible();
    const sawName = await pick.locator('.abh-shelf-box').getAttribute('aria-label');
    await clickHomePickAction(pick, 'Saw it');
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', sawName);
    await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      sawName
    )).toBe(false);
    if (await shelf.locator('.abh-shelf-picks-prev').isEnabled()) {
      await waitForPicksStep(shelf);
      await shelf.locator('.abh-shelf-picks-prev').click();
      await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', sawName);
    }
    await page.goto('/library/');
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    await expect.poll(async () => homePicks(homeShelf(page)).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      sawName
    )).toBe(false);
  });

  test('homepage Picks Previous walks back over seen tapes', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const now = shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box');
    const namesOf = () => homePicks(shelf).evaluateAll((els) => (
      els.map((el) => el.querySelector('.abh-shelf-box')?.getAttribute('aria-label') || '').filter(Boolean)
    ));
    const startNames = await namesOf();
    const seen = [await now.getAttribute('aria-label')];
    await advanceHomePicks(shelf);
    seen.push(await now.getAttribute('aria-label'));
    await advanceHomePicks(shelf);
    seen.push(await now.getAttribute('aria-label'));
    expect(new Set(seen).size).toBe(3);
    await waitForPicksStep(shelf);
    await shelf.locator('.abh-shelf-picks-prev').click();
    await expect(now).toHaveAttribute('aria-label', seen[1]);
    await waitForPicksStep(shelf);
    await shelf.locator('.abh-shelf-picks-prev').click();
    await expect(now).toHaveAttribute('aria-label', seen[0]);
    const startAt = startNames.indexOf(seen[0]);
    const ahead = startNames.slice(Math.max(0, startAt) + 1);
    const prevBtn = shelf.locator('.abh-shelf-picks-prev');
    if (startAt > 0) {
      await waitForPicksStep(shelf);
      await expect(prevBtn).toBeEnabled();
      await prevBtn.click();
      await waitForPicksStep(shelf);
      const behind = await now.getAttribute('aria-label');
      expect(behind).toBe(startNames[startAt - 1]);
      expect(ahead).not.toContain(behind);
    }
    while (await prevBtn.isEnabled()) {
      const before = await now.getAttribute('aria-label');
      await waitForPicksStep(shelf);
      await prevBtn.click();
      await waitForPicksStep(shelf);
      const after = await now.getAttribute('aria-label');
      if (after === before) break;
      expect(ahead).not.toContain(after);
    }
    await expect(prevBtn).toBeDisabled();
    expect(ahead).not.toContain(await now.getAttribute('aria-label'));
  });

  test('homepage Picks Previous stays available after Someday', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const now = shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box');
    const prevBtn = shelf.locator('.abh-shelf-picks-prev');
    await expect(prevBtn).toBeEnabled();
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost)')).toBeVisible();
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    const moved = await now.getAttribute('aria-label');
    const prevName = await shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box').getAttribute('aria-label');
    await clickHomePickAction(pick, 'Someday');
    await expect(now).not.toHaveAttribute('aria-label', moved);
    await expect(prevBtn).toBeEnabled();
    await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      moved
    )).toBe(false);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-prev:not(.abh-shelf-picks-ghost) .abh-shelf-box')).toHaveAttribute('aria-label', prevName);
    await waitForPicksStep(shelf);
    await prevBtn.click();
    await expect(now).toHaveAttribute('aria-label', prevName);
  });

  test('the homepage lists twelve Someday Stack slots above writeups', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 12 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    const seededTitles = (seeded.rows || []).map((row) => row.title).filter(Boolean);
    expect(seededTitles.length).toBe(12);
    await signIn(page, MEMBER);
    await page.goto('/');
    const catalog = page.locator('.abh-my-catalog');
    await expect(catalog.locator('.abh-my-catalog__title')).toHaveCount(0);
    const recent = catalog.locator('.abh-home-recent-stack');
    await expect(recent).toBeVisible();
    const badge = page.locator('.header-library-invite-stack a.abh-conjure-stack-progress');
    if (!phoneHeader(page)) {
      await expect(badge).toBeVisible();
    }
    await expect(recent.locator('.abh-my-catalog__col-label')).toHaveText(/Someday Stack\s*\(\d+\)/);
    await expect(recent.locator('.abh-my-catalog__col-label')).toHaveAttribute('href', /unwatched=1/);
    await expect(recent.locator('.abh-home-recent-row')).toBeVisible();
    const films = recent.locator('.abh-home-recent-cell:not(.is-more):not(.is-empty)');
    await expect(films.first()).toHaveAttribute('aria-label', new RegExp(seededTitles[11]));
    const writeups = page.locator('.abh-front-featured .abh-home-featured-row');
    await expect(writeups).toBeVisible();
    await expect(page.locator('.abh-front-featured .abh-home-recent-cell.is-more')).toHaveAttribute('href', /\/featured\/?/);
    const shelf = homeShelf(page);
    await expect(shelf).toBeVisible();
    const editors = page.locator('.abh-front-editors');
    const shelfBox = await shelf.boundingBox();
    const editorsBox = await editors.boundingBox();
    const writeupsBox = await writeups.boundingBox();
    const catalogBox = await catalog.boundingBox();
    expect(shelfBox.y).toBeLessThan(editorsBox.y);
    expect(editorsBox.y).toBeLessThan(writeupsBox.y);
    expect(writeupsBox.y).toBeLessThan(catalogBox.y);
    if (!phoneHeader(page)) {
      const badgeBox = await badge.boundingBox();
      const searchBox = await page.locator('.abh-header-search-toggle').boundingBox();
      expect(searchBox.x).toBeLessThan(badgeBox.x);
      expect(badgeBox.y).toBeLessThan(catalogBox.y);
    }
    await expect(page.locator('.abh-home-pinboard')).toBeVisible();
    await expect(page.locator('.abh-home-pinboard')).not.toHaveClass(/is-sample/);
    await expect(page.locator('.abh-home-services')).toHaveCount(0);
    await expect(shelf.locator('#abh-front-picks-label')).toHaveText('Picks');
    await expect(page.locator('.abh-discovery-tabs a[aria-current="page"]')).toHaveText('Picks');
    await expect(page.locator('.abh-front-featured #abh-front-featured-label')).toContainText('Featured');
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    await expect(pick).toBeVisible();
    const pickedName = (await pick.locator('.abh-taste-name').innerText()).replace(/\s*\(\d{4}\)\s*$/, '').trim();
    await clickHomePickAction(pick, 'Someday');
    const landed = new RegExp(pickedName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    await expect(films.first()).toHaveAttribute('aria-label', landed);
    await expect(films.first()).toHaveAttribute('title', landed);
    await expect(shelf.locator('.abh-shelf-picks-undo')).toHaveCount(0);
  });

  test('the homepage lists twelve Watched slots under Someday Stack', async ({ page }) => {
    const seeded = wp('library-seed', { ABH_ROWS: 12, ABH_WATCHED: 1, ABH_SOMEDAY: 12 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    const seededTitles = (seeded.rows || []).map((row) => row.title).filter(Boolean);
    expect(seededTitles.length).toBe(12);
    await signIn(page, MEMBER);
    await page.goto('/');
    const catalog = page.locator('.abh-my-catalog');
    const recent = catalog.locator('.abh-home-recent-stack');
    const saw = catalog.locator('.abh-home-recent-saw');
    await expect(recent.locator('.abh-my-catalog__col-label')).toHaveText(/Someday Stack\s*\(\d+\)/);
    await expect(saw.locator('.abh-my-catalog__col-label')).toHaveText(/Saw it\s*\(\d+\)/);
    await expect(saw.locator('.abh-my-catalog__col-label')).toHaveAttribute('href', /watched=1/);
    const somedayBox = await recent.boundingBox();
    const sawBox = await saw.boundingBox();
    expect(somedayBox).toBeTruthy();
    expect(sawBox).toBeTruthy();
    expect(sawBox.y).toBeGreaterThan(somedayBox.y + somedayBox.height - 12);
    const films = saw.locator('.abh-home-recent-cell:not(.is-more):not(.is-empty)');
    await expect(films.first()).toHaveAttribute('aria-label', new RegExp(seededTitles[11]));
    const shelf = homeShelf(page);
    const featured = page.locator('.abh-front-featured');
    await expect(shelf).toBeVisible();
    await expect(featured).toBeVisible();
    const shelfBox = await shelf.boundingBox();
    const featuredBox = await featured.boundingBox();
    const catalogBox = await catalog.boundingBox();
    expect(shelfBox.y).toBeLessThan(featuredBox.y);
    expect(featuredBox.y).toBeLessThan(catalogBox.y);
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    await expect(pick).toBeVisible();
    const pickedName = (await pick.locator('.abh-taste-name').innerText()).replace(/\s*\(\d{4}\)\s*$/, '').trim();
    await clickHomePickAction(pick, 'Saw it');
    const landed = new RegExp(pickedName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    await expect(films.first()).toHaveAttribute('aria-label', landed);
    await expect(films.first()).toHaveAttribute('title', landed);
  });

  test('homepage section labels open their lists', async ({ page }) => {
    wp('library-seed', { ABH_ROWS: 12, ABH_WATCHED: 1, ABH_SOMEDAY: 12 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const someday = page.locator('.abh-my-catalog .abh-home-recent-stack .abh-my-catalog__col-label');
    const saw = page.locator('.abh-my-catalog .abh-home-recent-saw .abh-my-catalog__col-label');
    const cal = page.locator('.abh-my-catalog .abh-home-recent-cal .abh-my-catalog__col-label');
    const featured = page.locator('.abh-front-featured > h2.abh-front-section-label .abh-front-section-link');
    await expect(someday).toHaveText(/Someday Stack\s*\(\d+\)/);
    await expect(someday).toHaveAttribute('href', /unwatched=1/);
    await expect(saw).toHaveText(/Saw it\s*\(\d+\)/);
    await expect(saw).toHaveAttribute('href', /watched=1/);
    await expect(cal).toHaveText(/Calendar\s*\(\d+\)/);
    await expect(cal).toHaveAttribute('href', /view=viewings/);
    await expect(page.locator('.abh-my-catalog .abh-home-recent-cal .abh-home-recent-date').first()).toBeVisible();
    await expect(featured).toContainText('Featured');
    await expect(featured).toHaveAttribute('href', /\/featured\/?/);
    await expect(page.locator('.abh-front-featured .abh-library-loop-nav')).toHaveCount(0);
    await expect(page.locator('.abh-shelf.is-home #abh-front-picks-label')).toHaveText('Picks');
    await expect(page.locator('.abh-discovery-tabs a[aria-current="page"]')).toHaveText('Picks');
    await expect(page.locator('.abh-home-mystuff > .abh-home-pinboard > h2.abh-front-section-label')).toHaveText('Pinboard');
    const pinboard = page.locator('.abh-home-pinboard > h2 .abh-front-section-link');
    await expect(pinboard).toHaveAttribute('href', /tab=pinboard/);
    await expect(page.locator('.abh-my-catalog__links')).toHaveCount(0);
    await someday.evaluate((el) => el.click());
    await expect(page).toHaveURL(/unwatched=1/);
    await expect(page.locator('#abh-library-someday-label')).toHaveText('Someday Stack');
    await page.goto('/');
    await page.locator('.abh-my-catalog .abh-home-recent-saw .abh-my-catalog__col-label').evaluate((el) => el.click());
    await expect(page).toHaveURL(/watched=1/);
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('checkbox', { name: 'Loved it', exact: true })).toBeVisible();
    await expect(page.getByRole('group', { name: 'Library shelves' }).getByRole('link', { name: 'Saw it', exact: true })).toHaveCount(0);
    await page.goto('/');
    await page.locator('.abh-my-catalog .abh-home-recent-cal .abh-my-catalog__col-label').evaluate((el) => el.click());
    await expect(page).toHaveURL(/view=viewings/);
    await page.goto('/');
    await page.locator('.abh-home-pinboard > h2 .abh-front-section-link').evaluate((el) => el.click());
    await expect(page).toHaveURL(/tab=pinboard/);
    await expect(page.locator('#abh-library-pinboard-label')).toHaveText('Pinboard');
    await page.goto('/');
    await openMyStuff(page, 'Streaming');
    await expect(page).toHaveURL(/services=1/);
    await expect(page.locator('#abh-library-services-label')).toHaveText('Streaming services');
    await page.goto('/');
    await page.locator('.abh-front-featured .abh-home-recent-cell.is-more').evaluate((el) => el.click());
    await expect(page).toHaveURL(/\/featured\/?/);
    await expect(page.locator('#abh-front-featured-label')).toHaveText('Featured');
    await expect(page.locator('.abh-featured-writeups .abh-front-writeup').first()).toBeVisible();
  });

  test('a phone tap on a My stuff poster opens the movie', async ({ page }) => {
    wp('library-seed', { ABH_ROWS: 4 });
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const cell = page.locator('.abh-my-catalog .abh-home-recent-stack .abh-home-recent-cell.has-hover-actions').first();
    await expect(cell).toBeVisible();
    await expect(cell.locator('.abh-taste-trailer')).toBeHidden();
    const href = await cell.locator('a.abh-home-recent-poster-link').getAttribute('href');
    expect(href).toMatch(/\/movie\//);
    await cell.locator('a.abh-home-recent-poster-link').click();
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  });

  test('clicking blank space on homepage rows opens the linked page', async ({ page }) => {
    wp('library-seed', { ABH_ROWS: 20, ABH_WATCHED: 1, ABH_SOMEDAY: 20 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const featured = page.locator('.abh-front-featured');
    const someday = page.locator('.abh-my-catalog .abh-home-recent-stack .abh-home-recent-cell.is-more');
    const saw = page.locator('.abh-my-catalog .abh-home-recent-saw .abh-home-recent-cell.is-more');
    await expect(featured.locator('.abh-home-row-hit')).toHaveAttribute('href', /\/featured\/?/);
    await expect(someday).toHaveAttribute('href', /unwatched=1/);
    await expect(saw).toHaveAttribute('href', /watched=1/);
    await saw.evaluate((el) => el.click());
    await expect(page).toHaveURL(/watched=1/);
    await page.goto('/');
    await page.locator('.abh-my-catalog .abh-home-recent-stack .abh-home-recent-cell.is-more').evaluate((el) => el.click());
    await expect(page).toHaveURL(/unwatched=1/);
    await page.goto('/');
    await openMyStuff(page, 'Streaming');
    await expect(page).toHaveURL(/services=1/);
    await page.goto('/');
    await featured.locator('.abh-home-row-hit').evaluate((el) => el.click());
    await expect(page).toHaveURL(/\/featured\/?/);
  });

  test('the homepage shows the profile Pinboard strip', async ({ page }) => {
    const seeded = wp('collage-seed', { ABH_PINS: 3, ABH_PLACED: 3, ABH_LIBRARY: 3, ABH_BOARD_H: 129, ABH_FRAME_Y: 0 });
    if (seeded.error) {
      throw new Error(seeded.error);
    }
    expect(seeded.placed).toBe(3);
    await signIn(page, MEMBER);
    await page.goto('/');
    const board = page.locator('.abh-home-pinboard');
    await expect(board).toBeVisible();
    await expect(board).not.toHaveClass(/is-sample/);
    await expect(board.locator('.abh-profile-pin')).toHaveCount(3);
    const pin = page.locator('.abh-home-pinboard > h2 .abh-front-section-link');
    const writeups = page.locator('.abh-front-featured');
    await expect(pin).toHaveAttribute('href', /tab=pinboard/);
    const pinBox = await pin.boundingBox();
    const writeupsBox = await writeups.boundingBox();
    expect(writeupsBox.y).toBeLessThan(pinBox.y);
    await pin.evaluate((el) => el.click());
    await expect(page).toHaveURL(/tab=pinboard/);
    await expect(page.locator('#abh-library-pinboard-label')).toHaveText('Pinboard');
    await expect(page.locator('.abh-library-pins.is-page .abh-profile-collage-wrap')).toBeVisible();
  });

  test('homepage Picks carousel uses the modal card chrome', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const rail = page.locator('.abh-shelf.is-home.is-picks .abh-shelf-home-rail');
    await expect(rail).toBeVisible();
    await expect(rail).toHaveCSS('border-radius', '16px');
    await expect(rail).toHaveCSS('background-color', 'rgb(27, 42, 52)');
    if (!mobileNav(page)) {
      await expect(rail).toHaveCSS('border-top-color', 'rgba(0, 0, 0, 0)');
    }
    await expect(rail).toHaveCSS('border-left-color', 'rgba(201, 140, 40, 0.5)');
    await expect(page.locator('.abh-shelf.is-home .abh-picks-modal-close')).toHaveCount(0);
    await page.locator('.abh-shelf.is-home.is-picks').evaluate((el) => el.focus({ preventScroll: true }));
    await expect(page.locator('.abh-shelf.is-home.is-picks')).toHaveCSS('outline-style', 'none');
    await page.evaluate(() => window.abhOpenPicksModal());
    const card = page.locator('#abh-picks-modal .abh-picks-modal-card');
    await expect(card).toBeVisible();
    const modalRail = page.locator('#abh-picks-modal .abh-shelf.is-home.is-picks .abh-shelf-home-rail');
    await expect(modalRail).toHaveCSS('border-radius', '16px');
    await expect(modalRail).toHaveCSS('background-color', 'rgb(27, 42, 52)');
    if (!mobileNav(page)) {
      await expect(modalRail).toHaveCSS('border-top-color', 'rgba(0, 0, 0, 0)');
    }
    await expect(modalRail).toHaveCSS('border-left-color', 'rgba(201, 140, 40, 0.5)');
  });

  test('Picks modal loop nav lines up with the page and clears the close button', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    await page.goto('/featured/');
    const pagePicks = page.locator('#primary .abh-discovery-tabs a[data-abh-open-picks]').first();
    await expect(pagePicks).toBeVisible();
    await page.evaluate(() => window.abhOpenPicksModal());
    const modal = page.locator('#abh-picks-modal');
    await expect(modal).toBeVisible();
    const closeBtn = modal.locator('.abh-picks-modal-close');
    await expect(closeBtn).toBeVisible();
    const modalHead = modal.locator('.abh-library-loop-head').first();
    const modalPicks = modal.locator('.abh-loop-nav-picks').first();
    if (await modalPicks.isVisible()) {
      const before = await pagePicks.boundingBox();
      const after = await modalPicks.boundingBox();
      const close = await closeBtn.boundingBox();
      const pin = await modal.locator('.abh-loop-nav-pinboard').boundingBox();
      const modalNav = modal.locator('.abh-library-loop-nav').first();
      const navBox = await modalNav.boundingBox();
      expect(before).toBeTruthy();
      expect(after).toBeTruthy();
      expect(close).toBeTruthy();
      expect(pin).toBeTruthy();
      expect(navBox).toBeTruthy();
      expect(Math.abs(after.x - before.x)).toBeLessThan(20);
      expect(after.x).toBeGreaterThan(8);
      expect(navBox.x + navBox.width).toBeLessThanOrEqual(close.x + 24);
      const scroller = modal.locator('.abh-loop-nav-scroll').first();
      await scroller.evaluate((el) => {
        el.scrollLeft = el.scrollWidth;
      });
      const pinShown = await modal.locator('.abh-loop-nav-pinboard').boundingBox();
      expect(pinShown).toBeTruthy();
      expect(pinShown.x + pinShown.width).toBeLessThanOrEqual(close.x + 24);
    } else {
      await expect(modalHead).toBeHidden();
    }
  });

  test('homepage Picks Next Up queues the tape and keeps Picks', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    await expect(pick).toBeVisible();
    const queuedName = await pick.locator('.abh-shelf-box').getAttribute('aria-label');
    const queuedTmdb = await pick.getAttribute('data-tmdb');
    const tmdbFills = [];
    page.on('request', (req) => {
      const data = req.postData() || '';
      if (data.includes('abh_shelf_picks_more') && /(?:^|&)tmdb=1(?:&|$)/.test(data)) {
        tmdbFills.push(req.url());
      }
    });
    const dock = page.locator('#abh-nextup-dock');
    const dockBefore = await dock.locator('.abh-nextup-dock-posters img').count();
    const started = Date.now();
    await clickHomePickAction(pick, 'Next Up');
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', queuedName);
    await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      queuedName
    )).toBe(false);
    expect(Date.now() - started).toBeLessThan(3000);
    expect(tmdbFills).toEqual([]);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(shelf.locator('.abh-shelf-add-nextup')).toHaveCount(0);
    // nextup_html from the save paints the dock in place; no reload required.
    await expect
      .poll(async () => dock.locator('.abh-nextup-dock-posters img').count())
      .toBeGreaterThan(dockBefore);
    await openNextUpModal(page);
    await expect(page.locator('#abh-nextup-modal .abh-shelf-box[data-tmdb="' + queuedTmdb + '"]')).toBeVisible({ timeout: 5_000 });
    await page.keyboard.press('Escape');
    if (await shelf.locator('.abh-shelf-picks-prev').isEnabled()) {
      await waitForPicksStep(shelf);
      await shelf.locator('.abh-shelf-picks-prev').click();
      await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
        (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
        queuedName
      )).toBe(false);
    }
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    await expect.poll(async () => homePicks(homeShelf(page)).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      queuedName
    )).toBe(false);
    await openNextUpModal(page);
    await expect(page.locator('#abh-nextup-modal .abh-shelf-box[data-tmdb="' + queuedTmdb + '"]')).toBeVisible({ timeout: 15_000 });
  });

  test('a Next Up tape does not stay in homepage Picks', async ({ page }) => {
    wp('library-seed', { ABH_QUEUED: 1 });
    await signIn(page, MEMBER);
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    const overlap = wp('picks-queue-overlap');
    if (overlap.error) {
      throw new Error(overlap.error);
    }
    expect(overlap.tmdb).toBeTruthy();
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect.poll(async () => homePicks(shelf).evaluateAll(
      (els, tmdb) => els.some((el) => (el.getAttribute('data-tmdb') || '') === String(tmdb)),
      String(overlap.tmdb)
    )).toBe(false);
    await openNextUpModal(page);
    await expect(page.locator('#abh-nextup-modal .abh-shelf-box[data-tmdb="' + overlap.tmdb + '"]')).toBeVisible({ timeout: 15_000 });
  });

  test('moved home picks stay off the row after refresh', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(shelf).toHaveClass(/is-picks/);
    await expect(homePicks(shelf).first()).toBeVisible();
    const startN = await homePicks(shelf).count();
    expect(startN).toBeGreaterThan(1);
    const pick = shelf.locator('.abh-shelf-pick.is-picks-now');
    const moved = await pick.locator('.abh-shelf-box').getAttribute('aria-label');
    await clickHomePickAction(pick, 'Someday');
    await expect(shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', moved);
    // The saved film leaves the row. Later fills can change how many tapes remain.
    await expect.poll(async () => homePicks(shelf).locator('.abh-shelf-box').evaluateAll(
      (els, name) => els.some((el) => el.getAttribute('aria-label') === name),
      moved
    ), { timeout: 20_000 }).toBe(false);
    await expect(homePicks(shelf).first()).toBeVisible();
    await page.goto('/library/');
    await page.goto('/');
    await expect(homeShelf(page)).toHaveClass(/is-picks/);
    await expect(homePicks(homeShelf(page)).first()).toBeVisible();
    // Refresh restores the tapes behind the cursor, and the current tape stays off the saved film.
    await expect(homeShelf(page).locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).not.toHaveAttribute('aria-label', moved);
    expect(moved).toBeTruthy();
  });

  test('home picks return to the tape you left on', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = homeShelf(page);
    await expect(homePicks(shelf).first()).toBeVisible();
    await advanceHomePicks(shelf);
    const saved = page.waitForResponse((res) => {
      const data = res.request().postData() || '';
      return res.request().method() === 'POST' && data.includes('abh_shelf_picks_cursor') && data.includes('now_id=');
    }, { timeout: 8000 });
    await advanceHomePicks(shelf);
    await saved;
    const name = await shelf.locator('.abh-shelf-pick.is-picks-now .abh-shelf-box').getAttribute('aria-label');
    expect(name).toBeTruthy();
    await waitForPicksStep(shelf);
    await page.goto('/library/');
    await expect(page).toHaveURL(/library/);
    await page.evaluate(() => {
      try { sessionStorage.removeItem('abh_home_picks_snap_v5'); } catch (err) {}
    });
    await page.goto('/');
    await expect(homeShelf(page).locator('.abh-shelf-pick.is-picks-now .abh-shelf-box')).toHaveAttribute('aria-label', name);
  });

  test('a pick already shown is not filled again', () => {
    const got = wp('picks-seen-skip');
    expect(got.error).toBeUndefined();
    expect(got.ok).toBe(true);
    expect(got.probe).toBeGreaterThan(0);
    expect(got.skipped).toBe(true);
    expect(got.held).toBe(true);
  });

  test('home picks keep a rolling window as new tapes are added', () => {
    const got = wp('picks-roll');
    expect(got.error).toBeUndefined();
    expect(got.keep).toBeGreaterThanOrEqual(24);
    expect(got.end_count).toBe(got.keep);
    expect(got.end_first).toBe(910000 + 12 + 1);
    expect(got.end_last).toBe(910000 + got.keep + 12);
    expect(got.end_cursor).toBe(got.keep - 1);
    expect(got.dropped_seen).toBe(true);
    expect(got.merge_count).toBe(got.keep);
    // Merge appends 12 tapes while the cursor is still on the last held tape,
    // so the window keeps 12 behind that cursor rather than trimming from the
    // front the way a write at the end of the row does.
    const mergeStart = Math.min(got.keep - 1 - 12, 12);
    expect(got.merge_first).toBe(910000 + mergeStart + 1);
    expect(got.merge_last).toBe(910000 + mergeStart + got.keep);
    expect(got.merge_cursor).toBe(got.keep - 1 - mergeStart);
  });

  test('Next on the home picks shelf advances, then loads more at the end', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/');
    const shelf = page.locator('.abh-shelf.is-home');
    await expect(homePicks(shelf).first()).toBeVisible();
    const startN = await homePicks(shelf).count();
    expect(startN).toBeGreaterThan(1);
    await advanceHomePicks(shelf);
    for (let i = 1; i < startN - 1; i++) {
      await advanceHomePicks(shelf);
    }
    await advanceHomePicks(shelf, 20_000);
    await expect(shelf.locator('.abh-shelf-pick.is-picks-next')).toBeVisible();
    await expect(shelf.locator('.abh-shelf-picks-undo')).toHaveCount(0);
    await expect(homePicks(shelf).first()).toBeVisible();
  });

  test('the journal editor has no Watched/Unwatched toggle', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = page.locator('.movie-page-hero-journal');
    await startJournalWatch(page);
    await expect(journal.locator('.abh-library-inplace-save')).toBeVisible();
    await expect(journal.getByRole('radiogroup', { name: 'Watch status' })).toHaveCount(0);
    await expect(journal.getByText('Unwatched', { exact: true })).toHaveCount(0);
    await expect(journal.locator('label.abh-library-loved, input[name="loved"]')).toHaveCount(0);
    await expect(inplaceWatchRow(journal)).toBeVisible();
  });

  test('Library shows a scrollable log calendar with a full calendar link', async ({ page }) => {
    await signIn(page, MEMBER);
    await page.goto('/library/?view=summary');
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

  test('a journal entry keeps its notes, format, and a second viewing', async ({ page }) => {
    const notes = 'Local journal note';
    const edited = 'Local journal note edited';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    // The writeup answers in place now, so the review never leaves the page: the
    // date, the format and the note all go into the journal behind the hero.
    await saveToSomeday(page);
    const sheet = page.locator('.movie-page-hero-journal');
    await startJournalWatch(page);
    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(
      /abh-icon-btn-active/,
      { timeout: 15_000 }
    );
    await sheet.locator('.abh-journal-today-chip .abh-journal-chip-main').click();
    const format = inplaceWatchRow(sheet).locator('select.abh-library-viewing-format-input');
    await expect(format.locator('option[value="LaserDisc"]')).toHaveCount(1);
    await expect(format.locator('option[value="Videotape"]')).toHaveCount(1);
    await format.selectOption('Streaming');
    await saveJournalInplace(page, sheet);
    await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(notes);
    await saveJournalInplace(page, sheet);

    await page.reload();

    await openLibraryEntry(page);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal.locator('.journal-viewing--note .journal-viewing-note')).toHaveText(notes);
    await expect(journal.locator('.movie-notes-text')).toHaveCount(0);
    // The journal behind the hero lists its viewings under the status pill, so it
    // carries the list without repeating the entry card's "Log" heading.
    await expect(journal.locator('.journal-viewings-list li')).toHaveCount(2);
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(
      /abh-icon-btn-active/
    );
    await expect(journal.locator('.journal-viewing-meta')).toContainText('Streaming');
    await expect(journal.locator('a.journal-viewing-date')).toHaveAttribute('href', /view=viewings.*month=/);

    await journal.locator('.journal-viewing--note .journal-viewing-pencil').click();
    await expect(inplaceNoteRow(journal).locator('.abh-library-note-input')).toHaveValue(notes);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(edited);
    await saveJournalInplace(page, journal);
    await journalAddWatch(journal).click();
    const second = inplaceWatchRow(journal);
    const secondToday = journal.locator('.abh-journal-today-chip .abh-journal-chip-main');
    await expect(secondToday).toBeVisible();
    await secondToday.evaluate((el) => {
      el.scrollIntoView({ block: 'center', inline: 'nearest' });
    });
    await tap(secondToday);
    await second.locator('select.abh-library-viewing-format-input').selectOption('DVD');
    await saveJournalInplace(page, journal);

    await expect(page.locator('.journal-viewing--note .journal-viewing-note')).toHaveText(edited);
    const viewings = page.locator('.journal-viewing-meta');
    await expect(viewings).toHaveCount(2);
    await expect(viewings.filter({ hasText: 'Streaming' })).toHaveCount(1);
    await expect(viewings.filter({ hasText: 'DVD' })).toHaveCount(1);

    await page.goto('/library/?view=summary');
    // The desk draws one preview strip per shelf, so the film the journal just
    // logged is the single poster in the Watched strip rather than the only
    // poster on the page.
    await expect(deskRow(page, 'Saw it').locator('.abh-mystuff-preview img')).toHaveCount(1);
    await page.goto('/library/?view=viewings');
    const log = page.locator('.abh-log-calendar');
    const more = log.locator('.abh-log-cal-day.is-today button.abh-log-cal-more');
    if (await more.count()) {
      await more.evaluate((el) => el.click());
      const pop = page.locator('#abh-log-cal-pop');
      await expect(pop).toHaveClass(/is-open/);
      await expect(pop.locator('.abh-log-cal-format', { hasText: 'Streaming' })).toHaveCount(1);
      await expect(pop.locator('.abh-log-cal-format', { hasText: 'DVD' })).toHaveCount(1);
    } else {
      await expect(log.locator('.abh-log-cal-format', { hasText: 'Streaming' }).first()).toBeVisible();
    }
    await expect(log.locator('.abh-log-cal-rating.abh-loved-mark svg').first()).toBeAttached();
  });

  test('Loved it can follow a watch logged without it', async ({ page }) => {
    wp('reset');
    await signIn(page, MEMBER);
    await openWriteup(page, 1);

    const writeupUrl = page.url();
    // Saving a queued film keeps the page it was saved from, so the member walks
    // back to the writeup rather than being thrown off it mid-review.
    await saveToSomeday(page);
    await page.goto(writeupUrl);
    const editor = page.locator('.movie-page-hero-journal');
    await startJournalWatch(page);
    await editor.getByRole('button', { name: 'Today' }).click();
    await saveJournalInplace(page, editor);
    await startJournalNote(page);
    await inplaceNoteRow(editor).locator('.abh-library-note-input').fill('Logged without a rating.');
    await saveJournalInplace(page, editor);
    await page.goto(writeupUrl);
    const journal = page.locator('.movie-page-hero-journal');
    await expect(journal.locator('.movie-page-hero-journal-view')).toContainText('Logged without a rating.');
    await journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true }).click();
    await expect(journalPlace(page).getByRole('button', { name: 'Saw it, loved it!', exact: true })).toHaveClass(
      /abh-icon-btn-active/,
      { timeout: 15_000 }
    );
  });

  test('notes repeat, keep a live link, and name the video on Play', async ({ page }) => {
    const first = 'Watch https://youtu.be/dfeUzm6KF4g tonight.';
    const second = 'Read www.example.com afterwards.';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    // The writeup opens its notes in place now, so the sheet behind the hero is
    // where the rows are written rather than the shelf's popup.
    await saveToSomeday(page);
    const sheet = await startJournalNote(page);

    const row = inplaceNoteRow(sheet);
    await expect(row).toHaveCount(1);
    await expect(sheet.locator('.abh-library-notes-title')).toHaveCount(0);
    await expect(row.locator('.abh-library-note-input')).toHaveAttribute(
      'placeholder',
      'Note, link, or video URL'
    );
    const postBox = inplaceShareBox(sheet);
    await expect(postBox).not.toBeChecked();
    await expect(postBox).toBeDisabled();
    await expect(row.locator('.abh-library-note-handle')).toBeHidden();

    const hint = row.locator('.abh-library-note-hint');
    await expect(hint).toBeHidden();
    await row.locator('.abh-library-note-input').fill('anywherebuthollywood.com');
    await expect(hint).toBeVisible();
    await expect(hint).toContainText('Make sure your link starts with "https://" or "www."');
    await expect(hint).toHaveCSS('text-transform', 'none');
    await expect(row).toHaveClass(/is-invalid/);
    const hintBox = await hint.boundingBox();
    const cardBox = await sheet.locator('.journal-viewing.is-inplace').boundingBox();
    expect(hintBox.y + hintBox.height).toBeLessThanOrEqual(cardBox.y + cardBox.height + 8);

    await row.locator('.abh-library-note-input').fill(first);
    await expect(hint).toBeHidden();
    await expect(row).not.toHaveClass(/is-invalid/);
    await expect(postBox).toBeEnabled();
    await saveJournalInplace(page, sheet);
    await startJournalNote(page);
    const secondRow = inplaceNoteRow(sheet);
    await expect(secondRow.locator('.abh-library-note-input')).toHaveAttribute(
      'placeholder',
      'Note, link, or video URL'
    );
    await expect(inplaceShareBox(sheet)).toBeDisabled();
    await secondRow.locator('.abh-library-note-input').fill(second);
    await expect(inplaceShareBox(sheet)).toBeEnabled();
    await saveJournalInplace(page, sheet);

    await openLibraryEntry(page);
    const notes = page.locator('.journal-viewing--note');
    await expect(notes).toHaveCount(2);
    await expect(notes.first()).toContainText(second);
    await expect(notes.nth(1)).toContainText('Watch');
    await expect(notes.nth(1)).toContainText('tonight.');
    await expect(sheet.locator('.movie-page-hero-journal-title')).toHaveText('Journal');
    await expect(page.locator('.movie-notes strong')).toHaveCount(0);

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
    await page.getByRole('button', { name: 'Close video' }).evaluate((el) => el.click());
    await expect(lightbox).toBeHidden();
    await expect(lightbox.locator('iframe')).toHaveCount(0);
    await expect(embed.locator('.abh-note-embed-play')).toBeVisible();

    const journal = page.locator('.movie-page-hero-journal');
    await journal.locator('.journal-viewing--note .journal-viewing-pencil').first().click();
    await expect(inplaceNoteRow(journal).locator('.abh-library-note-input')).toHaveValue(second);
    await journal.locator('.abh-library-inplace-cancel').click();
    await journal.locator('.journal-viewing--note .journal-viewing-pencil').nth(1).click();
    await expect(inplaceNoteRow(journal).locator('.abh-library-note-input')).toHaveValue(first);
  });

  test('a new journal note saves at the top of the timeline', async ({ page }) => {
    const older = `Older note ${Date.now()}`;
    const newer = `Newer note ${Date.now() + 1}`;
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await saveJournalInplace(page, journal);

    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(older);
    await saveJournalInplace(page, journal);
    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(newer);
    await saveJournalInplace(page, journal);

    const items = journal.locator('.journal-viewings-list > .journal-viewing');
    await expect(items.nth(0)).toHaveClass(/journal-viewing--note/);
    await expect(items.nth(0)).toContainText(newer);
    await expect(items.nth(1)).toHaveClass(/journal-viewing--note/);
    await expect(items.nth(1)).toContainText(older);
  });

  test('journal watch dates list newest first', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    const older = inplaceWatchRow(journal);
    await older.locator('.abh-library-viewing-year').selectOption('2020');
    await older.locator('.abh-library-viewing-month').selectOption('01');
    await older.locator('.abh-library-viewing-day').selectOption('15');
    await older.locator('select.abh-library-viewing-format-input').selectOption('Theatrical');
    await saveJournalInplace(page, journal);

    await startJournalWatch(page);
    const newer = inplaceWatchRow(journal);
    await newer.locator('.abh-library-viewing-year').selectOption('2024');
    await newer.locator('.abh-library-viewing-month').selectOption('06');
    await newer.locator('.abh-library-viewing-day').selectOption('01');
    await newer.locator('select.abh-library-viewing-format-input').selectOption('Streaming');
    await saveJournalInplace(page, journal);

    const dates = journal.locator('.journal-viewings-list > .journal-viewing:not(.journal-viewing--note)');
    await expect(dates).toHaveCount(2);
    await expect(dates.nth(0)).toContainText('June 1, 2024');
    await expect(dates.nth(1)).toContainText('January 15, 2020');
  });

  test('journal notes can be dragged between watch dates', async ({ page }) => {
    const first = 'Note for the first watch.';
    const second = 'Note for the second watch.';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await saveToSomeday(page);
    const sheet = await startJournalWatch(page);

    const firstWatch = inplaceWatchRow(sheet);
    await firstWatch.locator('.abh-library-viewing-year').selectOption('2020');
    await firstWatch.locator('.abh-library-viewing-month').selectOption('01');
    await firstWatch.locator('.abh-library-viewing-day').selectOption('15');
    await firstWatch.locator('select.abh-library-viewing-format-input').selectOption('Theatrical');
    await saveJournalInplace(page, sheet);
    await startJournalWatch(page);
    const secondWatch = inplaceWatchRow(sheet);
    await secondWatch.locator('select.abh-library-viewing-format-input').selectOption('Streaming');
    await saveJournalInplace(page, sheet);

    await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(first);
    await saveJournalInplace(page, sheet);
    await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(second);
    await saveJournalInplace(page, sheet);

    const viewItems = page.locator('.journal-viewings-list > .journal-viewing');
    await expect(viewItems).toHaveCount(4);
    // Fresh notes land above dates: second, first, newest date, older date.
    await expect(viewItems.nth(0)).toContainText(second);
    await expect(viewItems.nth(1)).toContainText(first);
    const noteCard = viewItems.filter({ hasText: first }).first();
    await noteCard.scrollIntoViewIfNeeded();
    await noteCard.focus();
    const save = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php') || !res.ok()) return false;
      const posted = res.request().postData() || '';
      return posted.includes('action=abh_save_library');
    });
    await noteCard.press('ArrowDown');
    await save;

    await expect(viewItems.nth(0)).toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(0)).toContainText(second);
    await expect(viewItems.nth(1)).not.toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(2)).toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(2)).toContainText(first);
    await expect(viewItems.nth(2)).toHaveAttribute('data-pinned-to-watch', '1');
    await expect(viewItems.nth(3)).not.toHaveClass(/journal-viewing--note/);
    await expect(page.locator('.movie-notes-text')).toHaveCount(0);
  });

  test('journal view notes drag above and below watch dates', async ({ page }) => {
    const note = 'View drag note.';
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    await saveToSomeday(page);
    const sheet = await startJournalWatch(page);

    const firstWatch = inplaceWatchRow(sheet);
    await firstWatch.locator('.abh-library-viewing-year').selectOption('2020');
    await firstWatch.locator('.abh-library-viewing-month').selectOption('01');
    await firstWatch.locator('.abh-library-viewing-day').selectOption('15');
    await firstWatch.locator('select.abh-library-viewing-format-input').selectOption('Theatrical');
    await saveJournalInplace(page, sheet);
    await startJournalWatch(page);
    const secondWatch = inplaceWatchRow(sheet);
    await secondWatch.locator('select.abh-library-viewing-format-input').selectOption('Streaming');
    await saveJournalInplace(page, sheet);
    await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(note);
    await saveJournalInplace(page, sheet);

    const viewItems = sheet.locator('.journal-viewings-list > .journal-viewing');
    await expect(viewItems).toHaveCount(3);
    await expect(viewItems.nth(0)).toHaveClass(/is-sortable/);
    await expect(viewItems.nth(0)).toContainText(note);

    const noteCard = viewItems.nth(0);
    await noteCard.scrollIntoViewIfNeeded();
    await noteCard.focus();
    const saveOnce = () =>
      page.waitForResponse((res) => {
        if (!res.url().includes('admin-ajax.php') || !res.ok()) return false;
        const posted = res.request().postData() || '';
        return posted.includes('action=abh_save_library');
      });
    const firstSave = saveOnce();
    await noteCard.press('ArrowDown');
    await firstSave;
    const moved = viewItems.filter({ hasText: note }).first();
    await moved.focus();
    const secondSave = saveOnce();
    await moved.press('ArrowDown');
    await secondSave;

    await expect(viewItems.nth(0)).toContainText('Streaming');
    await expect(viewItems.nth(1)).toContainText('January 15, 2020');
    await expect(viewItems.nth(2)).toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(2)).toContainText(note);

    await page.reload();
    await expect(sheet.locator('.journal-viewings-list > .journal-viewing').nth(0)).toContainText('Streaming');
    await expect(sheet.locator('.journal-viewings-list > .journal-viewing').nth(1)).toContainText('January 15, 2020');
    await expect(sheet.locator('.journal-viewings-list > .journal-viewing').nth(2)).toContainText(note);
  });

  test('a watch note can be dragged off its date', async ({ page }) => {
    const note = `Decouple me ${Date.now()}`;
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const journal = await startJournalWatch(page);
    await saveJournalInplace(page, journal);
    await startJournalNote(page);
    await inplaceNoteRow(journal).locator('.abh-library-note-input').fill(note);
    await saveJournalInplace(page, journal);

    const viewItems = journal.locator('.journal-viewings-list > .journal-viewing');
    await expect(viewItems).toHaveCount(2);
    await expect(viewItems.nth(0)).toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(0)).toContainText(note);
    await expect(viewItems.nth(0)).not.toHaveAttribute('data-pinned-to-watch');
    await expect(viewItems.nth(1)).not.toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(0)).toHaveClass(/is-sortable/);

    const noteCard = journal.locator('.journal-viewing--note', { hasText: note });
    const watchCard = journal.locator('.journal-viewings-list > .journal-viewing:not(.journal-viewing--note)');
    await noteCard.focus();
    const pinned = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php') || !res.ok()) return false;
      const posted = res.request().postData() || '';
      return posted.includes('action=abh_save_library');
    });
    await noteCard.press('ArrowDown');
    await pinned;
    await expect(noteCard).toHaveAttribute('data-pinned-to-watch', '1');

    await noteCard.scrollIntoViewIfNeeded();
    await noteCard.hover();
    const handleBox = await noteCard.locator('.abh-library-note-handle').boundingBox();
    const watchBox = await watchCard.boundingBox();
    expect(handleBox).toBeTruthy();
    expect(watchBox).toBeTruthy();
    const save = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php') || !res.ok()) return false;
      const posted = res.request().postData() || '';
      return posted.includes('action=abh_save_library');
    });
    await page.mouse.move(handleBox.x + handleBox.width / 2, handleBox.y + handleBox.height / 2);
    await page.mouse.down();
    await page.mouse.move(watchBox.x + watchBox.width / 2, watchBox.y + 4, { steps: 10 });
    await page.mouse.up();
    await save;

    await expect(viewItems.nth(0)).toHaveClass(/journal-viewing--note/);
    await expect(viewItems.nth(0)).toContainText(note);
    await expect(viewItems.nth(0)).not.toHaveAttribute('data-pinned-to-watch');
    await expect(viewItems.nth(1)).not.toHaveClass(/journal-viewing--note/);

    await page.reload();
    const after = journal.locator('.journal-viewings-list > .journal-viewing');
    await expect(after.nth(0)).toContainText(note);
    await expect(after.nth(0)).toHaveClass(/journal-viewing--note/);
    await expect(after.nth(0)).not.toHaveAttribute('data-pinned-to-watch');
    await expect(after.nth(1)).not.toHaveClass(/journal-viewing--note/);
  });

  test('a journal note can be published as a public comment, once', async ({ page, browser }, testInfo) => {
    const note = `Playwright note comment ${Date.now()}`;
    await signIn(page, MEMBER);
    await openWriteup(page, 0);

    // The writeup answers in place, so the opt-in is ticked in the sheet behind
    // the hero rather than in a popup reached from the shelf.
    await saveToSomeday(page);
    const sheet = await startJournalNote(page);

    // Ticking a row's opt-in is the one difference between a private note and a
    // comment: the note is saved either way, and the comment is a copy of it.
    const row = inplaceNoteRow(sheet);
    const postBox = inplaceShareBox(sheet);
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
    await saveJournalInplace(page, sheet);

    // The report sits beside Save, and the sheet waits for the member to read it
    // rather than closing on a save that acted on another page.
    const notice = sheet.locator('.abh-journal-notice');
    await expect(notice).toBeVisible();
    await expect(notice).toContainText('Posted as a comment.');
    // A member's first comment has no approved comment behind it, so moderation
    // holds it, and an unapproved comment is not in the public list yet: the
    // report says so and holds the link back instead of pointing at a thread
    // without it.
    await expect(notice).toContainText('awaiting moderation');
    await expect(notice.locator('a')).toHaveCount(0);

    const approved = wp('approve', { ABH_COMMENT_TOKEN: note });
    expect(approved.ids.length).toBe(1);

    // Saving the same note again finds that comment instead of posting a second
    // one, and now that it is approved the report links to it.
    await sheet.locator('.journal-viewing--note .journal-viewing-pencil').click();
    const again = inplaceNoteRow(sheet);
    const againBox = inplaceShareBox(sheet);
    await againBox.check();
    await saveJournalInplace(page, sheet);
    await expect(notice).toContainText('Already posted as a comment.');
    await expect(notice.getByRole('link', { name: 'View comment' })).toHaveAttribute(
      'href',
      new RegExp(`#comment-${approved.ids[0]}$`)
    );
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

    // Two note rows are written in the sheet behind the hero, which is where the
    // writeup takes a note now that it answers in place.
    await saveToSomeday(page);
    const sheet = await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(`First ${watch}`);
    await saveJournalInplace(page, sheet);
    await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(`Second ${watch}`);
    await saveJournalInplace(page, sheet);

    await openLibraryEntry(page);
    const embeds = page.locator('.movie-page-hero-journal .abh-note-embed');
    await expect(embeds).toHaveCount(2);

    const lightbox = page.locator('#abh-trailer-lightbox');
    await embeds.first().locator('.abh-note-embed-play').click();
    await expect(lightbox).toBeVisible();
    await expect(lightbox.locator('iframe')).toHaveCount(1);
    // The lightbox covers the page, so step out of it before opening the other
    // clip: the second video must take the lightbox over rather than stack a
    // second embed behind it.
    await page.keyboard.press('Escape');
    await expect(lightbox).toBeHidden();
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

    // The video goes into the note row in the sheet behind the hero: the writeup
    // takes the note in place, so no trip to the shelf is needed to write it.
    await saveToSomeday(page);
    const sheet = await startJournalNote(page);
    await inplaceNoteRow(sheet).locator('.abh-library-note-input').fill(watch);
    await saveJournalInplace(page, sheet);
    await openLibraryEntry(page);

    const embed = page.locator('.movie-page-hero-journal .abh-note-embed');
    const lightbox = page.locator('#abh-trailer-lightbox');
    await embed.locator('.abh-note-embed-play').click();
    await expect(lightbox).toBeVisible();
    await expect(lightbox.locator('iframe.movie-trailer-frame')).toHaveCount(1);
    await expect(embed.locator('.abh-note-embed-play')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(lightbox).toBeHidden();
    await embed.locator('.abh-note-embed-play').click();
    await page.getByRole('button', { name: 'Close video' }).evaluate((el) => el.click());
    await expect(lightbox).toBeHidden();
  });

  // WordPress deletes accounts without touching our tables, so the plugin's
  // deleted_user hook owns the cleanup.
  test('deleting a member takes their library row with the account', async ({ page }) => {
    const rater = wp('temp-rater');
    if (rater.error) {
      throw new Error(rater.error);
    }
    expect(rater.viewings).toBe(1);

    try {
      await page.goto(rater.path);
      await expect(page.locator('h1.movie-page-title')).toBeVisible();

      const after = wp('delete-temp-rater');
      expect(after.deleted).toBe(1);
      expect(after.viewings_before).toBe(1);
      expect(after.rows_left).toBe(0);
      expect(after.viewings_left).toBe(0);
      // The other two tables holding a member by id go with the account, and
      // the follower list cached for the member they followed is dropped.
      expect(after.likes_before).toBeGreaterThan(0);
      expect(after.likes_left).toBe(0);
      expect(after.follows_before).toBe(1);
      expect(after.follows_left).toBe(0);
      expect(after.cache_busted).toBe(1);

      await page.goto(`${rater.path}?after=delete`);
      await expect(page.locator('h1.movie-page-title')).toBeVisible();
    } finally {
      wp('delete-temp-rater');
    }
  });

  // Rows stranded before that hook existed (or by a straight database edit) are
  // what the sweep is for.
  test('the orphan sweep drops rows for accounts that are gone', async () => {
    const made = wp('orphan-rating');
    if (made.error) {
      throw new Error(made.error);
    }
    expect(made.row_id).toBeGreaterThan(0);

    const swept = wp('sweep-orphans');
    expect(swept.swept).toBeGreaterThanOrEqual(3);
    expect(swept.rows_left).toBe(0);
    expect(swept.likes_left).toBe(0);
    expect(swept.follows_left).toBe(0);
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
    expect(decodeURIComponent(page.url())).toMatch(/redirect_to=https?:\/\/[^/]+\/?$/);
  });
});
