const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { clickFeaturedPoster, signIn, tap } = require('./support/nav');
const { inplaceWatchRow, pickJournalFormat, saveJournalInplace, startJournalWatch, watchMovieReload } = require('./support/journal');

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
  await clickFeaturedPoster(cell);
  await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
  // The movie page's inline script binds the library controls on DOMContentLoaded,
  // so a click that lands before that is lost. Wait for it before any caller clicks.
  await page.waitForLoadState('domcontentloaded');
  return name;
}

function shiftMonth(ym, delta) {
  const parts = String(ym).split('-');
  let y = parseInt(parts[0], 10);
  let m = parseInt(parts[1], 10) + delta;
  while (m < 1) {
    m += 12;
    y -= 1;
  }
  while (m > 12) {
    m -= 12;
    y += 1;
  }
  return `${y}-${String(m).padStart(2, '0')}`;
}

function monthName(ym) {
  const names = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
  ];
  return names[parseInt(ym.slice(5, 7), 10) - 1];
}

async function openJournal(page) {
  // The writeup answers in place: "Next Up" saves the film without
  // leaving the page, and the journal folds out of the hero sheet behind it, so
  // no trip to the shelf is needed to write the entry.
  const place = page.locator('.movie-page-hero-journal-place');
  const add = place.getByRole('button', { name: 'Someday', exact: true });
  const sheet = page.locator('.movie-page-hero-journal');
  if (await add.isVisible() && !(await add.evaluate((el) => el.classList.contains('abh-icon-btn-active')))) {
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_save_library');
    }, { timeout: 15_000 });
    const reloaded = watchMovieReload(page);
    await add.click();
    await saved;
    await expect(place.locator('.movie-page-hero-journal-someday, .abh-taste-someday')).toHaveClass(
      /abh-icon-btn-active/,
      { timeout: 15_000 }
    );
    await reloaded;
    await page.waitForLoadState('domcontentloaded');
  }
  await startJournalWatch(page);
  // The Someday save reloads the movie page. If that reload lands after the
  // watch form opens, open the form again on the settled page.
  const settled = await page.waitForEvent('load', { timeout: 1500 }).then(() => true).catch(() => false);
  if (settled || !(await inplaceWatchRow(sheet).isVisible().catch(() => false))) {
    await page.waitForLoadState('domcontentloaded');
    await startJournalWatch(page);
  }
  return sheet;
}

async function saveJournal(page, sheet) {
  await saveJournalInplace(page, sheet);
}

async function checkWatched(modal) {
  await expect(inplaceWatchRow(modal)).toBeVisible();
}

async function chooseSelect(locator, value) {
  await expect(locator).toBeVisible();
  await locator.evaluate((el, next) => {
    el.value = next;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }, value);
  await expect(locator).toHaveValue(value);
}

async function setViewingParts(row, { year = '', month = '', day = '', format = '' } = {}) {
  const yearEl = row.locator('.abh-library-viewing-year');
  const monthEl = row.locator('.abh-library-viewing-month');
  const dayEl = row.locator('.abh-library-viewing-day');
  await chooseSelect(yearEl, year);
  if (year) {
    await expect(monthEl).toBeEnabled();
    await chooseSelect(monthEl, month);
  }
  if (year && month) {
    await expect(dayEl).toBeEnabled();
    await chooseSelect(dayEl, day);
  }
  if (format) {
    await chooseSelect(row.locator('select.abh-library-viewing-format-input'), format);
  }
}

async function openCalendar(page) {
  await page.goto('/library/?view=viewings');
  const cal = page.locator('.abh-log-calendar');
  await expect(cal).toBeVisible();
  return cal;
}

// The month controls (prev/next, the year dropdown, Today) ride the viewings
// toolbar beside the view toggle, so they live outside .abh-log-calendar.
//
// The label draws the full month name and the phone abbreviation inside one
// span and lets CSS choose between them, so assert the full-name span rather
// than the wrapper (whose text is "OctoberOct").
function calNav(page) {
  return page.locator('.controls-bar-viewings .abh-log-cal-nav');
}

// The month controls are <a href> links that the calendar script upgrades into
// in-place month swaps through one delegated handler on document, and that
// handler is the code under test. A real click now reaches them on a phone too:
// the viewings toolbar lets the pill strip scroll its own overflow instead of
// squeezing the nav to zero width, so the arrows keep a tappable centre.
async function activate(locator) {
  await locator.click();
}

test.describe('library calendar', { tag: '@local' }, () => {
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

  test('opens on this month and keeps Next off until you leave it', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nav = calNav(page);
    const nowMonth = await cal.getAttribute('data-now');
    const today = await cal.getAttribute('data-today');
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(cal).toHaveAttribute('data-max-month', nowMonth);
    // The month controls sit on the toolbar, not in the grid.
    await expect(nav).toHaveCount(1);
    await expect(cal.locator('.abh-log-cal-nav')).toHaveCount(0);
    await expect(nav.locator('.abh-log-cal-month-full')).toHaveText(monthName(nowMonth));
    await expect(nav.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
    await expect(cal.locator(`.abh-log-cal-day[data-date="${today}"]`)).toHaveClass(/is-today/);
    await expect(nav.locator('.abh-log-cal-today')).toHaveClass(/is-current/);
  });

  test('the Calendar tab counts distinct past watch days', async ({ page }) => {
    const twoDays = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '2',
      ABH_WATCHED: '1',
    });
    if (twoDays.error) {
      throw new Error(twoDays.error);
    }
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nowMonth = await cal.getAttribute('data-now');
    const nextMonth = shiftMonth(nowMonth, 1);
    const sameDay = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: '2024-05-04',
    });
    if (sameDay.error) {
      throw new Error(sameDay.error);
    }
    const future = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: `${nextMonth}-12`,
    });
    if (future.error) {
      throw new Error(future.error);
    }
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    await page.reload();
    await expect(page.locator('.abh-library-loop-nav .abh-loop-nav-calendar .abh-loop-nav-tally')).toHaveText(
      ' (2)'
    );
    const summary = page.locator('.abh-log-cal-summary');
    await expect(summary.locator('.abh-log-cal-stat').nth(0)).toHaveText('2 with watch dates');
    await expect(summary.locator('.abh-log-cal-stat').nth(1)).toHaveText('1 scheduled');
    await expect(page.locator('.abh-log-cal-bucket[data-kind="undated"] h3')).toHaveText('No watch date (1)');
  });

  test('a scheduled future month stays reachable from Today', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nextMonth = shiftMonth(nowMonth, 1);
    const nextYear = nextMonth.slice(0, 4);
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: `${nextMonth}-12`,
      ABH_FORMAT: 'Theatrical',
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = ((seed.rows && seed.rows[0] && seed.rows[0].title) || '').trim();
    expect(title).toBeTruthy();

    // The Calendar tab always opens this month, so the film has to be a Next
    // click away rather than waiting on a typed month in the URL.
    await page.goto(`/library/?view=viewings&month=${nowMonth}`);
    const cal = page.locator('.abh-log-calendar');
    const nav = calNav(page);
    await expect(cal).toBeVisible();
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(cal).toHaveAttribute('data-max-month', nextMonth);
    await expect(nav.locator('.abh-log-cal-next')).not.toHaveClass(/is-disabled/);
    await expect(nav.locator(`#abh-log-cal-year option[value="${nextYear}"]`)).toHaveCount(1);

    await activate(nav.locator('.abh-log-cal-next'));
    await expect(cal).toHaveAttribute('data-month', nextMonth);
    await expect(nav.locator('.abh-log-cal-month-full')).toHaveText(monthName(nextMonth));
    await expect(nav.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
    const cell = cal.locator(`.abh-log-cal-day[data-date="${nextMonth}-12"]`);
    await expect(cell).toHaveClass(/is-filled/);
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await expect(cell.locator('.abh-log-cal-item')).toHaveClass(/is-scheduled/);
  });

  test('rapid month clicks stay in the client and Today snaps back', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nav = calNav(page);
    const nowMonth = await cal.getAttribute('data-now');
    const prev = nav.locator('.abh-log-cal-prev');
    await activate(prev);
    await activate(prev);
    await activate(prev);
    const landed = shiftMonth(nowMonth, -3);
    await expect(cal).toHaveAttribute('data-month', landed);
    await expect(nav.locator('.abh-log-cal-month-full')).toHaveText(monthName(landed));
    await expect(page).toHaveURL(new RegExp(`month=${landed}`));
    await expect(nav.locator('.abh-log-cal-next')).not.toHaveClass(/is-disabled/);
    await expect(nav.locator('.abh-log-cal-today')).not.toHaveClass(/is-current/);

    await activate(nav.locator('.abh-log-cal-today'));
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(nav.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
  });

  test('a dated viewing lands on its day and opens the journal', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);
    await tap(inplaceWatchRow(modal).getByRole('button', { name: 'Today' }));
    await saveJournal(page, modal);

    const cal = await openCalendar(page);
    const today = await cal.getAttribute('data-today');
    const cell = cal.locator(`.abh-log-cal-day[data-date="${today}"]`);
    await expect(cell).toHaveClass(/is-filled/);
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await cell.locator('.abh-log-cal-item .abh-log-cal-name').click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.locator('#primary')).toContainText(title);
  });

  test('a busy day shows its first film and hides the rest behind +N', async ({ page }) => {
    await signIn(page, MEMBER);
    // Two different films on one day, so the cell has to hide one behind the
    // opener and the popup has to list the one it hid, not the one on screen.
    await openWriteup(page, 0);
    let modal = await openJournal(page);
    await checkWatched(modal);
    await tap(inplaceWatchRow(modal).getByRole('button', { name: 'Today' }));
    await saveJournal(page, modal);

    await openWriteup(page, 1);
    modal = await openJournal(page);
    await checkWatched(modal);
    await tap(inplaceWatchRow(modal).getByRole('button', { name: 'Today' }));
    await saveJournal(page, modal);

    const cal = await openCalendar(page);
    const today = await cal.getAttribute('data-today');
    const cell = cal.locator(`.abh-log-cal-day[data-date="${today}"]`);
    await expect(cell).toHaveClass(/is-filled/);

    // Only the first film shows; the rest hang off a More… opener that names
    // the day it hides films from.
    const shown = cell.locator('.abh-log-cal-item');
    await expect(shown).toHaveCount(1);
    const opener = cell.locator('button.abh-log-cal-more');
    await expect(opener).toHaveAttribute('aria-haspopup', 'dialog');
    await expect(opener).toHaveAttribute('aria-expanded', 'false');
    await expect(opener).toHaveText('+1');
    await expect(opener).toHaveAttribute('aria-label', /^Show 1 more film watched on /);

    const pop = page.locator('#abh-log-cal-pop');
    await expect(pop).toBeHidden();

    await opener.click();
    await expect(opener).toHaveAttribute('aria-expanded', 'true');
    await expect(pop).toBeVisible();

    // The popup lists every film from that day, including the one in the cell.
    const popItems = pop.locator('.abh-log-cal-item');
    await expect(popItems).toHaveCount(2);
    const shownTitle = (await shown.locator('.abh-log-cal-title').innerText()).trim();
    const popTitles = (await popItems.locator('.abh-log-cal-title').allInnerTexts()).map((t) => t.trim());
    expect(popTitles).toContain(shownTitle);
    const otherTitle = popTitles.find((t) => t !== shownTitle);
    expect(otherTitle).toBeTruthy();

    // Escape dismisses it, and the same opener brings it back.
    await page.keyboard.press('Escape');
    await expect(pop).toBeHidden();
    await expect(opener).toHaveAttribute('aria-expanded', 'false');
    await opener.click();
    await expect(pop).toBeVisible();

    await popItems.filter({ hasText: otherTitle }).locator('.abh-log-cal-name').click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.locator('#primary')).toContainText(otherTitle);

    await openCalendar(page);
    await cell.locator('.abh-log-cal-item .abh-log-cal-name').click();
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.locator('#primary')).toContainText(shownTitle);
  });

  test('month-only, year-only, and undated viewings sit in the extra buckets', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const year = nowMonth.slice(0, 4);
    const month = nowMonth.slice(5, 7);
    const title = await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);
    await setViewingParts(inplaceWatchRow(modal), { year, month });
    await saveJournal(page, modal);

    // One card at a time: the plus opens a new note-first card after Save.
    await modal.locator('.movie-page-hero-journal-add').click();
    await modal.getByRole('button', { name: 'Add date' }).click();
    await expect(inplaceWatchRow(modal)).toBeVisible();
    await setViewingParts(inplaceWatchRow(modal), { year });
    await saveJournal(page, modal);

    await modal.locator('.movie-page-hero-journal-add').click();
    await pickJournalFormat(modal);
    await saveJournal(page, modal);

    const cal = await openCalendar(page);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"]')).toContainText('Sometime this month');
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toContainText(`Sometime in ${year}`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] h3')).toContainText('No watch date');
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item')).toContainText(title);
  });

  test('year-only films from other years get their own Sometime in buckets', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 2));
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: older,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"]`);
    await expect(bucket.locator('h3')).toHaveText(`Sometime in ${older}`);
    await expect(bucket.locator('.abh-log-cal-item')).toContainText(title);
    await calNav(page).locator('.abh-log-cal-prev').click();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-item`)).toContainText(title);
  });

  test('undated pills can be dragged onto a year bucket', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    const title = none.rows[0].title;
    const cal = await openCalendar(page);
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(yearBucket).toBeVisible();
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    await expect(pill).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await pill.locator('.abh-log-cal-handle').dragTo(yearBucket);
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
  });

  test('multiple undated pills can be selected and dragged onto a year', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '2',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '2',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    const titles = none.rows.map((row) => row.title);
    const cal = await openCalendar(page);
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(yearBucket).toBeVisible();
    const first = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[0] });
    const second = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[1] });
    await first.click();
    await expect(first).toHaveClass(/is-cal-selected/);
    await second.click();
    await expect(second).toHaveClass(/is-cal-selected/);
    const yearSave = (res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    };
    const saved = Promise.all([
      page.waitForResponse(yearSave, { timeout: 15_000 }),
      page.waitForResponse(yearSave, { timeout: 15_000 }),
    ]);
    await first.locator('.abh-log-cal-handle').dragTo(yearBucket);
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[0] })).toBeVisible();
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[1] })).toBeVisible();
  });

  test('Add year creates an empty drop section', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nowYear = (await cal.getAttribute('data-now')).slice(0, 4);
    const addYear = String(Math.max(1990, parseInt(nowYear, 10) - 3));
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${addYear}"]`)).toHaveCount(0);
    await cal.locator('.abh-log-cal-add-year-open').click();
    await cal.locator(`.abh-log-cal-add-year-opt[data-year="${addYear}"]`).click();
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${addYear}"]`);
    await expect(bucket).toBeVisible();
    await expect(bucket.locator('h3')).toHaveText(`Sometime in ${addYear}`);
    const years = await cal.locator('.abh-log-cal-bucket[data-kind="year"]').evaluateAll((els) =>
      els.map((el) => el.getAttribute('data-year'))
    );
    const sorted = years.slice().sort((a, b) => String(b).localeCompare(String(a)));
    expect(years).toEqual(sorted);
    await bucket.locator('.abh-log-cal-year-remove').click();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${addYear}"]`)).toHaveCount(0);
  });

  test('the journal drops its Date, Format, and Rating headers for one Log', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);

    await expect(modal.locator('.abh-library-viewings-head')).toHaveCount(0);

    // The fields keep their own names for assistive tech, but the headers that
    // sat above them are gone.
    const row = inplaceWatchRow(modal);
    await expect(row.locator('.abh-library-viewing-format-label')).toHaveCount(0);
    // Today is a date, so Clear is on the row from the start.
    await expect(row.locator('.abh-library-viewing-date-label')).toHaveText(/^Today/);
    await expect(row.getByRole('button', { name: 'Clear date' })).toBeVisible();
    await expect(row.getByRole('group', { name: 'Date' })).toHaveCount(1);
    await expect(row.getByRole('combobox', { name: 'Format' })).toHaveCount(1);

    // The journal sidebar is narrow, so the three selects sit on the row
    // beneath Today rather than squeezing in beside it.
    const today = await row.getByRole('button', { name: 'Today' }).evaluate((el) => {
      const box = el.getBoundingClientRect();
      return { x: box.x, y: box.y, width: box.width, height: box.height };
    });
    const dates = await row.locator('.abh-library-viewing-date-input').evaluate((el) => {
      const box = el.getBoundingClientRect();
      return { x: box.x, y: box.y, width: box.width, height: box.height };
    });
    expect(dates.y).toBeGreaterThanOrEqual(today.y + today.height - 1);
    expect(dates.width).toBeGreaterThan(today.width);

  });

  test('Clear blanks a watch date and leaves the rest of the row alone', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);

    const row = inplaceWatchRow(modal);
    const clear = row.getByRole('button', { name: 'Clear date' });
    // Today is already a date, so Clear is on the row from the start.
    await expect(clear).toBeVisible();

    await setViewingParts(row, { year: '1994', month: '07', day: '12', format: 'Videotape' });
    await expect(clear).toBeVisible();
    await clear.evaluate((el) => el.click());

    // Opt-in date rows Clear all the way to blank, not back to this year.
    await expect(row.locator('.abh-library-viewing-year')).toHaveValue('');
    await expect(row.locator('.abh-library-viewing-month')).toHaveValue('');
    await expect(row.locator('.abh-library-viewing-month')).toBeDisabled();
    await expect(row.locator('.abh-library-viewing-day')).toBeDisabled();
    await expect(clear).toBeHidden();
    // Only the date went: the row survives, format and all, unlike the row's X.
    await expect(row.locator('select.abh-library-viewing-format-input')).toHaveValue('Videotape');
    // The button hides itself on click, so focus lands on its neighbour rather
    // than falling back to the page behind the sheet.
    await expect(row.getByRole('button', { name: 'Today' })).toBeFocused();

    await saveJournal(page, modal);

    // A blank date is not a viewing, so the calendar has nothing to hang on.
    const cal = await openCalendar(page);
    await expect(cal.getByText('No watched films yet')).toBeVisible();
  });

  test('the year dropdown re-renders in place while the calendar script runs', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const monthPart = nowMonth.slice(5, 7);
    const thisYear = nowMonth.slice(0, 4);
    const pastYear = String(parseInt(thisYear, 10) - 1);
    const byYear = `${pastYear}-${monthPart}`;

    // The dropdown lists only the years the member watched something in, so
    // backdate one viewing before asking the script to switch years.
    await openWriteup(page, 1);
    const modal = await openJournal(page);
    await checkWatched(modal);
    await setViewingParts(inplaceWatchRow(modal), {
      year: pastYear,
      month: monthPart,
      day: '12',
      format: 'DVD',
    });
    await saveJournal(page, modal);

    const cal = await openCalendar(page);
    const nav = calNav(page);
    const yearSelect = nav.locator('#abh-log-cal-year');
    await expect(yearSelect.locator(`option[value="${pastYear}"]`)).toHaveCount(1);

    // Picking a year is handled by the script: the month changes there and
    // then, so the reader never leaves the page.
    await yearSelect.selectOption(pastYear);
    await expect(cal).toHaveAttribute('data-month', byYear);
    await expect(nav.locator('.abh-log-cal-month-full')).toHaveText(monthName(byYear));
    await expect(page).toHaveURL(new RegExp(`month=${byYear}`));
    expect(new URL(page.url()).searchParams.get('calyear')).toBe(null);

    // And back without a reload, keeping the month the reader had in view.
    await yearSelect.selectOption(thisYear);
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(nav.locator('.abh-log-cal-month-full')).toHaveText(monthName(nowMonth));
    expect(new URL(page.url()).searchParams.get('calyear')).toBe(null);
  });

  test('the year dropdown still navigates when the calendar script is not in play', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const shownMonth = await cal.getAttribute('data-month');
    const pastYear = String(parseInt(shownMonth.slice(0, 4), 10) - 1);
    const byYear = `${pastYear}-${shownMonth.slice(5, 7)}`;

    const form = page.locator('form.abh-log-cal-year-form');
    const yearSelect = page.locator('#abh-log-cal-year');
    await expect(form).toHaveAttribute('method', 'get');
    await expect(form.locator('input[name="view"]')).toHaveValue('viewings');
    await expect(form.locator('input[name="month"]')).toHaveValue(shownMonth);
    await expect(yearSelect).toHaveAttribute('name', 'calyear');
    expect(await yearSelect.evaluate((el) => el.form === el.closest('form'))).toBe(true);
    // The Go button is noscript only: with the script running it must not exist.
    await expect(form.locator('button[type="submit"]')).toHaveCount(0);

    // A bare submit bypasses the script, exactly like a no-JS browser does.
    await form.evaluate((el) => el.submit());
    await expect.poll(() => new URL(page.url()).searchParams.get('month')).toBe(shownMonth);
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', shownMonth);

    // The submitted year is transient: the links this render builds must not
    // carry it forward, or the reader could never leave that year again.
    const todayHref = await page.locator('.abh-log-cal-today').getAttribute('href');
    expect(new URL(todayHref).searchParams.has('calyear')).toBe(false);

    // A posted year retargets the month the reader was looking at.
    await page.goto(`/library/?view=viewings&sort=date-down&month=${shownMonth}&calyear=${pastYear}`);
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', byYear);
    await expect(page.locator('.controls-bar-viewings .abh-log-cal-nav .abh-log-cal-month-full')).toHaveText(monthName(byYear));
  });
});
