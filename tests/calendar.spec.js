const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { clickFeaturedPoster, signIn, tap } = require('./support/nav');
const { inplaceWatchRow, journalAddWatch, pickJournalFormat, saveJournalInplace, startJournalWatch, watchMovieReload } = require('./support/journal');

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

function titleSortKey(title) {
  let t = String(title || '').trim();
  const low = t.toLowerCase();
  if (low.startsWith('the ')) t = t.slice(4);
  else if (low.startsWith('an ')) t = t.slice(3);
  else if (low.startsWith('a ')) t = t.slice(2);
  return t.trim().toLowerCase();
}

async function undatedPillOrder(cal, titles) {
  return cal.locator('.abh-log-cal-bucket[data-kind="undated"]').evaluate((bucket, want) => {
    const texts = Array.from(bucket.querySelectorAll('.abh-log-cal-item')).map((el) => el.textContent || '');
    return want.map((title) => texts.findIndex((text) => text.includes(title)));
  }, titles);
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

// The month controls (prev/next, the year dropdown, Today) ride the loop-head
// strip with Picks / Featured, so they live outside .abh-log-calendar.
//
// The label draws the full month name and the phone abbreviation inside one
// span and lets CSS choose between them, so assert the full-name span rather
// than the wrapper (whose text is "OctoberOct").
function calNav(page) {
  return page.locator('.abh-library-loop-head-cal .abh-log-cal-nav');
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
    await expect(nav.locator('.abh-log-cal-summary')).toBeVisible();
    await expect(nav.locator('.abh-log-cal-filter')).toHaveText('Show past schedules');
    const summaryBox = await nav.locator('.abh-log-cal-summary').boundingBox();
    const headingBox = await nav.locator('.abh-log-cal-heading').boundingBox();
    const filterBox = await nav.locator('.abh-log-cal-filter').boundingBox();
    expect(summaryBox && headingBox && filterBox).toBeTruthy();
    expect(Math.abs(summaryBox.y - headingBox.y)).toBeLessThan(12);
    expect(Math.abs(filterBox.y - headingBox.y)).toBeLessThan(12);
    const navBox = await nav.boundingBox();
    const coreBox = await nav.locator('.abh-log-cal-nav-core').boundingBox();
    expect(navBox && coreBox).toBeTruthy();
    expect(Math.abs((navBox.x + navBox.width / 2) - (coreBox.x + coreBox.width / 2))).toBeLessThan(24);
    const yearBox = await nav.locator('.abh-log-cal-year-face').boundingBox();
    expect(yearBox).toBeTruthy();
    expect(Math.abs(yearBox.y - headingBox.y)).toBeLessThan(6);
    const chrome = await page.evaluate(() => {
      const clear = (c) => c === 'rgba(0, 0, 0, 0)' || c === 'transparent';
      return {
        head: getComputedStyle(document.querySelector('.abh-library-loop-head-cal')).backgroundColor,
        nav: getComputedStyle(document.querySelector('.abh-library-loop-head-cal > .abh-library-loop-nav')).backgroundColor,
      };
    });
    expect(chrome.head === 'rgba(0, 0, 0, 0)' || chrome.head === 'transparent').toBeTruthy();
    expect(chrome.nav === 'rgba(0, 0, 0, 0)' || chrome.nav === 'transparent').toBeTruthy();
  });

  test('a past planned date leaves the calendar until Show past schedules', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const stamp = new Date(`${today}T12:00:00`);
    stamp.setDate(stamp.getDate() - 1);
    const yesterday = `${stamp.getFullYear()}-${String(stamp.getMonth() + 1).padStart(2, '0')}-${String(stamp.getDate()).padStart(2, '0')}`;
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: yesterday,
      ABH_SCHEDULE: '1',
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = ((seed.rows && seed.rows[0] && seed.rows[0].title) || '').trim();
    expect(title).toBeTruthy();

    const month = yesterday.slice(0, 7);
    await page.goto(`/library/?view=viewings&month=${month}`);
    const day = page.locator(`.abh-log-cal-day[data-date="${yesterday}"]`);
    await expect(day.locator('.abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);

    await page.goto(`/library/?view=viewings&month=${month}&past=1`);
    const shown = page
      .locator(`.abh-log-cal-day[data-date="${yesterday}"] .abh-log-cal-item`)
      .filter({ hasText: title });
    await expect(shown).toHaveCount(1);
    await expect(shown).not.toHaveClass(/is-scheduled/);
    await expect(shown).toHaveClass(/is-planned/);
    await expect(shown.locator('.abh-log-cal-timer')).toHaveCount(1);
    await expect(shown.locator('.abh-log-cal-scheduled')).toHaveCount(0);
  });

  test('assigning to a future day confirms as Schedule', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const stamp = new Date(`${today}T12:00:00`);
    stamp.setDate(stamp.getDate() + 1);
    const tomorrow = `${stamp.getFullYear()}-${String(stamp.getMonth() + 1).padStart(2, '0')}-${String(stamp.getDate()).padStart(2, '0')}`;
    const month = tomorrow.slice(0, 7);
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: month,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const year = seed.rows[0].year;
    await page.goto(`/library/?view=viewings&month=${month}`);
    const cal = page.locator('.abh-log-calendar');
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title });
    await pill.click();
    const monthNames = [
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
    const pretty = `${monthNames[stamp.getMonth()]} ${stamp.getDate()}, ${stamp.getFullYear()}`;
    const who = year ? `${title} (${year})` : title;
    page.once('dialog', (dialog) => {
      expect(dialog.message()).toBe(`Schedule ${who} on ${pretty}?`);
      dialog.accept();
    });
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await cal.locator(`.abh-log-cal-day[data-date="${tomorrow}"] .abh-log-cal-num`).click();
    await saved;
    const onDay = cal.locator(`.abh-log-cal-day[data-date="${tomorrow}"] .abh-log-cal-item`).filter({ hasText: title });
    await expect(onDay).toHaveCount(1);
    await expect(onDay).toHaveClass(/is-scheduled/);
    await expect(onDay.locator('.abh-log-cal-timer')).toHaveCount(1);
    await expect(onDay.locator('.abh-log-cal-scheduled')).toHaveCount(0);
  });

  test('the scheduled count is today and later only', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const addDays = (iso, n) => {
      const stamp = new Date(`${iso}T12:00:00`);
      stamp.setDate(stamp.getDate() + n);
      return `${stamp.getFullYear()}-${String(stamp.getMonth() + 1).padStart(2, '0')}-${String(stamp.getDate()).padStart(2, '0')}`;
    };
    const yesterday = addDays(today, -1);
    const tomorrow = addDays(today, 1);
    const seedOne = (at) => {
      const seed = wp('library-seed', {
        ABH_TEST_LOGIN: MEMBER,
        ABH_ROWS: '1',
        ABH_WATCHED: '1',
        ABH_WATCHED_AT: at,
        ABH_SCHEDULE: '1',
      });
      if (seed.error) {
        throw new Error(seed.error);
      }
      return ((seed.rows && seed.rows[0] && seed.rows[0].title) || '').trim();
    };
    const yesterdayTitle = seedOne(yesterday);
    const todayTitle = seedOne(today);
    const tomorrowTitle = seedOne(tomorrow);
    expect(yesterdayTitle && todayTitle && tomorrowTitle).toBeTruthy();

    const month = today.slice(0, 7);
    await page.goto(`/library/?view=viewings&month=${month}`);
    const cal = page.locator('.abh-log-calendar');
    await expect(cal.locator(`.abh-log-cal-day[data-date="${yesterday}"] .abh-log-cal-item`).filter({ hasText: yesterdayTitle })).toHaveCount(0);
    await expect(cal.locator(`.abh-log-cal-day[data-date="${today}"] .abh-log-cal-item`).filter({ hasText: todayTitle })).toHaveCount(1);
    let want = 1;
    if (tomorrow.slice(0, 7) === month) {
      want += 1;
      await expect(cal.locator(`.abh-log-cal-day[data-date="${tomorrow}"] .abh-log-cal-item`).filter({ hasText: tomorrowTitle })).toHaveCount(1);
    }
    await expect(calNav(page).locator('.abh-log-cal-stat-sched')).toHaveText(
      want === 1 ? '1 scheduled' : `${want} scheduled`
    );
  });

  test('the Calendar tab counts past watch days and the month counts films', async ({ page }) => {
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
    await expect(summary.locator('.abh-log-cal-stat').nth(0)).toHaveText('0 with watch dates');
    await expect(page.locator('.abh-log-cal-bucket[data-kind="undated"] h3')).toHaveText('No watch date (1)');
    await page.goto('/library/?view=viewings&month=2024-05');
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-dated')).toHaveText('2 with watch dates');
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-sched')).toBeHidden();
    await activate(calNav(page).locator('.abh-log-cal-next'));
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', '2024-06');
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-dated')).toHaveText('0 with watch dates');
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-sched')).toBeHidden();
    await page.goto(`/library/?view=viewings&month=${nextMonth}`);
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-dated')).toHaveText('0 with watch dates');
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-sched')).toHaveText('1 scheduled');
    await expect(page.locator('.abh-log-cal-summary .abh-log-cal-stat-sched')).toBeVisible();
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
    const next = nav.locator('.abh-log-cal-next');
    const herePrev = await prev.boundingBox();
    const hereNext = await next.boundingBox();
    await activate(prev);
    await activate(prev);
    await activate(prev);
    const landed = shiftMonth(nowMonth, -3);
    await expect(cal).toHaveAttribute('data-month', landed);
    await expect(nav.locator('.abh-log-cal-month-full')).toHaveText(monthName(landed));
    await expect(page).toHaveURL(new RegExp(`month=${landed}`));
    await expect(next).not.toHaveClass(/is-disabled/);
    await expect(nav.locator('.abh-log-cal-today')).not.toHaveClass(/is-current/);
    const therePrev = await prev.boundingBox();
    const thereNext = await next.boundingBox();
    expect(herePrev && hereNext && therePrev && thereNext).toBeTruthy();
    expect(Math.abs(herePrev.x - therePrev.x)).toBeLessThan(2);
    expect(Math.abs(hereNext.x - thereNext.x)).toBeLessThan(2);

    await activate(nav.locator('.abh-log-cal-today'));
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(nav.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
  });

  test('month clicks keep the arrows in view', async ({ page }) => {
    await signIn(page, MEMBER);
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: '1987',
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '8',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '8',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    const cal = await openCalendar(page);
    const nav = calNav(page);
    const prev = nav.locator('.abh-log-cal-prev');
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"]')).toBeVisible();
    const nowMonth = await cal.getAttribute('data-now');
    await activate(prev);
    await expect(cal).toHaveAttribute('data-month', shiftMonth(nowMonth, -1));
    await expect(nav).toBeInViewport();
    await activate(prev);
    await expect(cal).toHaveAttribute('data-month', shiftMonth(nowMonth, -2));
    await expect(nav).toBeInViewport();
    const scrolled = await page.evaluate(() => window.scrollY);
    expect(scrolled).toBeLessThan(80);
  });

  test('a dated viewing lands on its day and opens the journal', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);
    await tap(modal.locator('.abh-journal-today-chip .abh-journal-chip-main'));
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
    await tap(modal.locator('.abh-journal-today-chip .abh-journal-chip-main'));
    await saveJournal(page, modal);

    await openWriteup(page, 1);
    modal = await openJournal(page);
    await checkWatched(modal);
    await tap(modal.locator('.abh-journal-today-chip .abh-journal-chip-main'));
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

    // One card at a time: Add watch opens a new watch after Save.
    await journalAddWatch(modal).click();
    await expect(inplaceWatchRow(modal)).toBeVisible();
    await setViewingParts(inplaceWatchRow(modal), { year });
    await saveJournal(page, modal);

    await journalAddWatch(modal).click();
    await pickJournalFormat(modal);
    await saveJournal(page, modal);

    const cal = await openCalendar(page);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] h3')).toContainText(`Sometime in ${monthName(nowMonth)}, ${year}`);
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
    await expect(bucket.locator('h3')).toHaveText(`Sometime in ${older} (1)`);
    await expect(bucket.locator('.abh-log-cal-item')).toContainText(title);
    await calNav(page).locator('.abh-log-cal-prev').click();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-item`)).toContainText(title);
  });

  test('undated pills can be dragged onto a year chip', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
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
    const yearChip = cal.locator(`.abh-log-cal-undated-year[data-year="${nowYear}"]`);
    await expect(pill).toBeVisible();
    await expect(pill.locator('.abh-log-cal-handle')).toBeVisible();
    await expect(yearChip).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await pill.locator('.abh-log-cal-handle').dragTo(yearChip);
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
    await first.click();
    await expect(first).not.toHaveClass(/is-cal-selected/);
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
    page.once('dialog', (dialog) => dialog.accept());
    await cal.locator(`.abh-log-cal-undated-year[data-year="${nowYear}"]`).click();
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[0] })).toBeVisible();
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[1] })).toBeVisible();
  });

  test('selected undated pills can be added to the visible year', async ({ page }) => {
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
    await expect(cal.locator('.abh-log-cal-add-to-year-open')).toHaveCount(0);
    const films = cal.locator('.abh-log-cal-undated-films');
    const years = cal.locator('.abh-log-cal-undated-years');
    const filmsBox = await films.boundingBox();
    const yearsBox = await years.boundingBox();
    expect(filmsBox && yearsBox).toBeTruthy();
    expect(yearsBox.y).toBeGreaterThan(filmsBox.y);
    const overflowX = await years.evaluate((el) => getComputedStyle(el).overflowX);
    expect(['auto', 'scroll']).toContain(overflowX);
    const first = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[0] });
    const second = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[1] });
    await first.click();
    await second.click();
    const yearSave = (res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    };
    const saved = Promise.all([
      page.waitForResponse(yearSave, { timeout: 15_000 }),
      page.waitForResponse(yearSave, { timeout: 15_000 }),
    ]);
    page.once('dialog', (dialog) => dialog.accept());
    await cal.locator(`.abh-log-cal-undated-year[data-year="${nowYear}"]`).click();
    await saved;
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[0] })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[0] })).toBeVisible();
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[1] })).toBeVisible();
  });

  test('undated pills can be sorted A-Z or by recently added', async ({ page }) => {
    await signIn(page, MEMBER);
    const first = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (first.error) {
      throw new Error(first.error);
    }
    const second = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (second.error) {
      throw new Error(second.error);
    }
    const older = first.rows[0];
    const newer = second.rows[0];
    const alphaFirst = [older, newer].sort((a, b) => {
      const cmp = titleSortKey(a.title).localeCompare(titleSortKey(b.title));
      if (cmp) return cmp;
      return String(a.year || '').localeCompare(String(b.year || ''));
    })[0];
    const cal = await openCalendar(page);
    const sortAlpha = cal.locator('.abh-log-cal-undated-sort-opt[data-sort="alpha"]');
    const sortRecent = cal.locator('.abh-log-cal-undated-sort-opt[data-sort="recent"]');
    await expect(sortAlpha).toHaveText('A-Z');
    await expect(sortRecent).toHaveText('Recently added');
    await expect(sortRecent).toHaveClass(/is-current/);
    await expect(sortAlpha).not.toHaveClass(/is-current/);
    const olderPill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: older.title });
    const newerPill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: newer.title });
    await expect(olderPill).toBeVisible();
    await expect(newerPill).toBeVisible();
    let order = await undatedPillOrder(cal, [older.title, newer.title]);
    expect(order[0]).toBeGreaterThan(-1);
    expect(order[1]).toBeGreaterThan(-1);
    expect(order[1]).toBeLessThan(order[0]);
    await sortAlpha.click();
    await expect(sortAlpha).toHaveClass(/is-current/);
    await expect(sortRecent).not.toHaveClass(/is-current/);
    order = await undatedPillOrder(cal, [older.title, newer.title]);
    if (alphaFirst.title === older.title) {
      expect(order[0]).toBeLessThan(order[1]);
    } else {
      expect(order[1]).toBeLessThan(order[0]);
    }
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator('.abh-log-cal-undated-sort-opt[data-sort="recent"]')).toHaveClass(/is-current/);
    await expect(after.locator('.abh-log-cal-undated-sort-opt[data-sort="alpha"]')).not.toHaveClass(/is-current/);
    order = await undatedPillOrder(after, [older.title, newer.title]);
    expect(order[1]).toBeLessThan(order[0]);
  });

  test('changing years updates Add to and keeps selected pills', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 2));
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const olderSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: older,
    });
    if (olderSeed.error) {
      throw new Error(olderSeed.error);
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
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    await pill.click();
    await expect(pill).toHaveClass(/is-cal-selected/);
    await cal.locator('.abh-log-cal-years-next').click();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"]`)).toBeInViewport();
    await expect(pill).toHaveClass(/is-cal-selected/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await cal.locator(`.abh-log-cal-undated-year[data-year="${older}"]`).click();
    await saved;
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('a year pill can be removed back to no date', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const yearPill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    await expect(yearPill).toBeVisible();
    await expect(yearPill.locator('.abh-log-cal-handle')).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await yearPill.locator('.abh-log-cal-year-clear').click();
    await saved;
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('a month pill can be removed back to no date', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title });
    await expect(pill).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await pill.locator('.abh-log-cal-year-clear').click();
    await saved;
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('a dated viewing can be removed back to no date', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const iso = `${nowMonth}-11`;
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: iso,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const chip = cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title });
    await expect(chip).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await chip.locator('.abh-log-cal-year-clear').click();
    await saved;
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('Add to lists every year and bolds years that already exist', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const addYear = String(Math.max(1990, parseInt(nowYear, 10) - 3));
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
    await expect(cal.locator('.abh-log-cal-add-year-open')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-add-to-year-open')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-this-year')).toBeHidden();
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    await pill.click();
    await expect(cal.locator(`.abh-log-cal-undated-year[data-year="${nowYear}"]`)).toHaveClass(/is-have/);
    await expect(cal.locator(`.abh-log-cal-undated-year[data-year="${nowYear}"]`)).toHaveClass(/is-current/);
    await expect(cal.locator(`.abh-log-cal-undated-year[data-year="${addYear}"]`)).not.toHaveClass(/is-have/);
    const minYear = await cal.getAttribute('data-year-min');
    const futureYear = String(parseInt(nowYear, 10) + 1);
    await expect(cal.locator(`.abh-log-cal-undated-year[data-year="${minYear}"]`)).toBeAttached();
    await expect(cal.locator(`.abh-log-cal-undated-year[data-year="${nowYear}"]`)).toBeAttached();
    await expect(cal.locator(`.abh-log-cal-undated-year[data-year="${futureYear}"]`)).toHaveCount(0);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await cal.locator(`.abh-log-cal-undated-year[data-year="${addYear}"]`).click();
    await saved;
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${addYear}"]`);
    await expect(bucket).toBeVisible();
    await expect(bucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    const years = await cal.locator('.abh-log-cal-bucket[data-kind="year"]').evaluateAll((els) =>
      els.map((el) => el.getAttribute('data-year'))
    );
    const sorted = years.slice().sort((a, b) => String(b).localeCompare(String(a)));
    expect(years).toEqual(sorted);
  });

  test('selected year pills can be added to a month', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const nowM = parseInt(nowMonth.slice(5, 7), 10);
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const extra = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (extra.error) {
      throw new Error(extra.error);
    }
    const keep = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (keep.error) {
      throw new Error(keep.error);
    }
    const titles = [yearSeed.rows[0].title, extra.rows[0].title];
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(cal.locator('.abh-log-cal-add-to-month-open')).toHaveCount(0);
    const first = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] });
    const second = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] });
    await first.click();
    await second.click();
    await expect(first).toHaveClass(/is-cal-selected/);
    await expect(second).toHaveClass(/is-cal-selected/);
    const otherMonth = nowM > 1 ? `${nowYear}-01` : nowMonth;
    const monthChip = bucket.locator(`.abh-log-cal-year-month[data-month="${otherMonth}"]`);
    const beforeText = (await monthChip.textContent()) || '';
    const beforeN = parseInt((beforeText.match(/\((\d+)\)/) || ['0', '0'])[1], 10);
    const yearSave = (res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    };
    const saved = Promise.all([
      page.waitForResponse(yearSave, { timeout: 15_000 }),
      page.waitForResponse(yearSave, { timeout: 15_000 }),
    ]);
    await bucket.scrollIntoViewIfNeeded();
    page.once('dialog', (dialog) => dialog.accept());
    await monthChip.click();
    await saved;
    await expect(cal).toHaveAttribute('data-month', otherMonth);
    await expect.poll(async () => page.evaluate(() => {
      const days = document.querySelector('.abh-log-cal-days');
      if (!days) return false;
      const r = days.getBoundingClientRect();
      return r.top < window.innerHeight * 0.55 && r.bottom > 0;
    })).toBe(true);
    await expect(monthChip).toHaveText(new RegExp(`\\(${beforeN + 2}\\)`));
    await expect(bucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] h3')).toContainText(`Sometime in ${monthName(otherMonth)}, ${otherMonth.slice(0, 4)}`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
    await expect(bucket.locator('.abh-log-cal-item').filter({ hasText: keep.rows[0].title })).toBeVisible();
  });

  test('canceling a month move leaves year pills in place', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const title = yearSeed.rows[0].title;
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const pill = bucket.locator('.abh-log-cal-item').filter({ hasText: title });
    await pill.click();
    await expect(pill).toHaveClass(/is-cal-selected/);
    page.once('dialog', (dialog) => dialog.dismiss());
    await bucket.locator(`.abh-log-cal-year-month[data-month="${nowMonth}"]`).click();
    await expect(pill).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('a year pill can be dragged onto another year', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 2));
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const olderSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: older,
    });
    if (olderSeed.error) {
      throw new Error(olderSeed.error);
    }
    const title = yearSeed.rows[0].title;
    const cal = await openCalendar(page);
    const yearPill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    const olderBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"]`);
    await expect(yearPill.locator('.abh-log-cal-handle')).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await yearPill.locator('.abh-log-cal-handle').dragTo(olderBucket);
    await saved;
    await expect(olderBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('each year section lists months through today', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const nowM = parseInt(nowMonth.slice(5, 7), 10);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 2));
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const olderSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: older,
    });
    if (olderSeed.error) {
      throw new Error(olderSeed.error);
    }
    const datedNow = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: `${nowMonth}-08`,
    });
    if (datedNow.error) {
      throw new Error(datedNow.error);
    }
    const june = `${older}-06`;
    const datedPast = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: `${june}-15`,
    });
    if (datedPast.error) {
      throw new Error(datedPast.error);
    }
    const cal = await openCalendar(page);
    const current = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-year-month`);
    await expect(current).toHaveCount(nowM);
    await expect(current.last()).toHaveAttribute('data-month', nowMonth);
    await expect(current.last()).toHaveClass(/is-current/);
    await expect(current.last()).toHaveText(/\([1-9]\d*\)/);
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-year-month[data-month="${june}"]`)).toHaveText(/\([1-9]\d*\)/);
    const past = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-year-month`);
    await expect(past).toHaveCount(12);
    await expect(past.first()).toHaveAttribute('data-month', `${older}-01`);
    await expect(past.last()).toHaveAttribute('data-month', `${older}-12`);
    const rowBox = await cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-year-months`).boundingBox();
    const firstBox = await past.first().boundingBox();
    const lastBox = await past.last().boundingBox();
    expect(rowBox && firstBox && lastBox).toBeTruthy();
    expect(firstBox.x - rowBox.x).toBeLessThan(12);
    expect(rowBox.x + rowBox.width - (lastBox.x + lastBox.width)).toBeLessThan(12);
    if (nowM > 1) {
      const prevMonth = shiftMonth(nowMonth, -1);
      await page.goto(`/library/?view=viewings&month=${prevMonth}`);
      const after = page.locator('.abh-log-calendar');
      await expect(after).toHaveAttribute('data-month', prevMonth);
      await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-year-month[data-month="${nowMonth}"]`)).not.toHaveClass(/is-current/);
      await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-year-month[data-month="${prevMonth}"]`)).toHaveClass(/is-current/);
    }
  });

  test('a year pill can be dragged onto a month in that year', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const title = yearSeed.rows[0].title;
    const cal = await openCalendar(page);
    const yearPill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    const monthChip = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-year-month[data-month="${nowMonth}"]`);
    await expect(yearPill.locator('.abh-log-cal-handle')).toBeVisible();
    await expect(monthChip).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    const beforeText = (await monthChip.textContent()) || '';
    const beforeN = parseInt((beforeText.match(/\((\d+)\)/) || ['0', '0'])[1], 10);
    page.once('dialog', (dialog) => dialog.accept());
    await yearPill.locator('.abh-log-cal-handle').dragTo(monthChip);
    await saved;
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(monthChip).toHaveText(new RegExp(`\\(${beforeN + 1}\\)`));
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
  });

  test('a year pill can be dragged onto a day in the displayed month', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const nowM = parseInt(nowMonth.slice(5, 7), 10);
    const viewMonth = nowM > 1 ? `${nowYear}-01` : nowMonth;
    const iso = `${viewMonth}-13`;
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const title = yearSeed.rows[0].title;
    await page.goto(`/library/?view=viewings&month=${viewMonth}`);
    const cal = page.locator('.abh-log-calendar');
    await expect(cal).toHaveAttribute('data-month', viewMonth);
    const yearPill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    const cell = cal.locator(`.abh-log-cal-day[data-date="${iso}"]`);
    await expect(yearPill.locator('.abh-log-cal-handle')).toBeVisible();
    await expect(cell).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await yearPill.locator('.abh-log-cal-handle').dragTo(cell);
    await saved;
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = page.locator('.abh-log-calendar');
    await expect(after.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`)).toContainText(title);
  });

  test('a month pill can be dragged onto a day', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const iso = `${nowMonth}-15`;
    const cal = await openCalendar(page);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title });
    const cell = cal.locator(`.abh-log-cal-day[data-date="${iso}"]`);
    await expect(pill.locator('.abh-log-cal-handle')).toBeVisible();
    await expect(cell).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await pill.locator('.abh-log-cal-handle').dragTo(cell);
    await saved;
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`)).toContainText(title);
  });

  test('selected month pills can be added to a day', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const iso = `${nowMonth}-16`;
    const firstSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (firstSeed.error) {
      throw new Error(firstSeed.error);
    }
    const secondSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (secondSeed.error) {
      throw new Error(secondSeed.error);
    }
    const titles = [firstSeed.rows[0].title, secondSeed.rows[0].title];
    const cal = await openCalendar(page);
    const bucket = cal.locator('.abh-log-cal-bucket[data-kind="month"]');
    await expect(cal.locator('.abh-log-cal-add-to-day-open')).toHaveCount(0);
    const first = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] });
    const second = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] });
    await first.click();
    await second.click();
    await expect(first).toHaveClass(/is-cal-selected/);
    await expect(second).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
    const datedStat = page.locator('.abh-log-cal-summary .abh-log-cal-stat-dated');
    const beforeText = (await datedStat.textContent()) || '';
    const beforeN = parseInt((beforeText.match(/(\d+)/) || ['0', '0'])[1], 10);
    const cell = cal.locator(`.abh-log-cal-day[data-date="${iso}"]`);
    const yearSave = (res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    };
    const saved = Promise.all([
      page.waitForResponse(yearSave, { timeout: 15_000 }),
      page.waitForResponse(yearSave, { timeout: 15_000 }),
    ]);
    page.once('dialog', (dialog) => dialog.accept());
    await cell.locator('.abh-log-cal-num').click();
    await saved;
    await expect(cal.locator('.abh-log-cal-days')).not.toHaveClass(/is-cal-assign/);
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    const afterN = beforeN + 2;
    await expect(datedStat).toHaveText(afterN === 1 ? '1 with watch date' : `${afterN} with watch dates`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: titles[0] })).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: titles[1] })).toHaveCount(0);
    await expect(cell).toHaveClass(/is-filled/);
    const more = cell.locator('button.abh-log-cal-more');
    if (await more.count()) {
      await more.click();
    }
    for (const title of titles) {
      const onDay = cell.locator('.abh-log-cal-item').filter({ hasText: title });
      const inPop = page.locator('#abh-log-cal-pop .abh-log-cal-item').filter({ hasText: title });
      await expect(onDay.or(inPop).first()).toBeVisible();
    }
  });

  test('canceling a day move leaves month pills in place', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const iso = `${nowMonth}-16`;
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item').filter({ hasText: title });
    await pill.click();
    await expect(pill).toHaveClass(/is-cal-selected/);
    page.once('dialog', (dialog) => dialog.dismiss());
    await cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-num`).click();
    await expect(pill).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('a dated viewing can be dragged to another day in the month', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const fromIso = `${nowMonth}-10`;
    const toIso = `${nowMonth}-20`;
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: fromIso,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const fromCell = cal.locator(`.abh-log-cal-day[data-date="${fromIso}"]`);
    const toCell = cal.locator(`.abh-log-cal-day[data-date="${toIso}"]`);
    const chip = fromCell.locator('.abh-log-cal-item').filter({ hasText: title });
    await expect(chip).toBeVisible();
    await expect(chip.locator('.abh-log-cal-handle')).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await chip.locator('.abh-log-cal-handle').dragTo(toCell);
    await saved;
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(toCell.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(fromCell.locator('.abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-day[data-date="${toIso}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
  });

  test('a dated viewing can be dragged back to sometime this month', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const iso = `${nowMonth}-11`;
    const dated = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: iso,
    });
    if (dated.error) {
      throw new Error(dated.error);
    }
    const monthSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (monthSeed.error) {
      throw new Error(monthSeed.error);
    }
    const title = dated.rows[0].title;
    const cal = await openCalendar(page);
    const chip = cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title });
    const monthBucket = cal.locator('.abh-log-cal-bucket[data-kind="month"]');
    await expect(chip).toBeVisible();
    await expect(chip.locator('.abh-log-cal-handle')).toBeVisible();
    await expect(monthBucket).toBeVisible();
    const datedStat = page.locator('.abh-log-cal-summary .abh-log-cal-stat-dated');
    const beforeText = (await datedStat.textContent()) || '';
    const beforeN = parseInt((beforeText.match(/(\d+)/) || ['0', '0'])[1], 10);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await chip.locator('.abh-log-cal-handle').dragTo(monthBucket);
    await saved;
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    const afterN = Math.max(0, beforeN - 1);
    await expect(datedStat).toHaveText(afterN === 1 ? '1 with watch date' : `${afterN} with watch dates`);
    await expect(monthBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('on a phone the years share one swipeable drop field', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 2));
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const olderSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: older,
    });
    if (olderSeed.error) {
      throw new Error(olderSeed.error);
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
    const track = cal.locator('.abh-log-cal-years-track');
    await expect(track).toBeVisible();
    const current = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const past = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${older}"]`);
    await expect(current).toBeInViewport();
    await expect(past).not.toBeInViewport();
    await expect(cal.locator('.abh-log-cal-this-year')).toHaveText(nowYear);
    await cal.locator('.abh-log-cal-years-next').click();
    await expect(past).toBeInViewport();
    await cal.locator('.abh-log-cal-this-year').click();
    await expect(current).toBeInViewport();
    await cal.locator('.abh-log-cal-years-next').click();
    await expect(past).toBeInViewport();
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    await expect(pill.locator('.abh-log-cal-handle')).toBeHidden();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    await pill.click();
    page.once('dialog', (dialog) => dialog.accept());
    await cal.locator(`.abh-log-cal-undated-year[data-year="${older}"]`).click();
    await saved;
    await expect(past.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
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
    await expect(modal.locator('.abh-journal-today-chip')).toBeVisible();
    await expect(row.getByRole('group', { name: 'Date' })).toHaveCount(1);
    await expect(row.getByRole('combobox', { name: 'Format' })).toHaveCount(1);
    await expect(row.getByRole('button', { name: 'Today' })).toHaveCount(0);

    const chip = await modal.locator('.abh-journal-today-chip').evaluate((el) => {
      const box = el.getBoundingClientRect();
      return { x: box.x, y: box.y, width: box.width, height: box.height };
    });
    const dates = await row.locator('.abh-library-viewing-date-input').evaluate((el) => {
      const box = el.getBoundingClientRect();
      return { x: box.x, y: box.y, width: box.width, height: box.height };
    });
    expect(dates.y).toBeGreaterThanOrEqual(chip.y + chip.height - 1);

  });

  test('Clear blanks a watch date and leaves the rest of the row alone', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);

    const row = inplaceWatchRow(modal);
    const clear = row.getByRole('button', { name: 'Clear date' });
    await modal.locator('.abh-journal-today-chip .abh-journal-chip-main').click();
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
    await expect(modal.locator('.abh-journal-today-chip .abh-journal-chip-main')).toBeFocused();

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
    await expect(page.locator('.abh-library-loop-head-cal .abh-log-cal-nav .abh-log-cal-month-full')).toHaveText(monthName(byYear));
  });
});
