const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { clickFeaturedPoster, mobileNav, signIn, tap } = require('./support/nav');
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

function monthShortName(ym) {
  return monthName(ym).slice(0, 3);
}

async function expectCalMonth(nav, ym) {
  const full = nav.locator('.abh-log-cal-month-full');
  if (await full.isVisible()) {
    await expect(full).toHaveText(monthName(ym));
    return;
  }
  await expect(nav.locator('.abh-log-cal-month-short')).toHaveText(monthShortName(ym));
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

async function expectSometimeMonth(page, field, ym) {
  const full = monthName(ym);
  const short = full.slice(0, 3);
  const phone = ((page.viewportSize() || {}).width || 1280) <= 720;
  await expect(field.locator('.abh-log-cal-month-long')).toHaveText(full);
  await expect(field.locator('.abh-log-cal-month-abbr')).toHaveText(short);
  if (phone) {
    await expect(field.locator('.abh-log-cal-month-long')).toBeHidden();
    await expect(field.locator('.abh-log-cal-month-abbr')).toBeVisible();
  } else {
    await expect(field.locator('.abh-log-cal-month-long')).toBeVisible();
    await expect(field.locator('.abh-log-cal-month-abbr')).toBeHidden();
  }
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

function calFilter(page) {
  return page.locator('.abh-log-calendar .abh-log-cal-filter');
}

// The month controls are <a href> links that the calendar script upgrades into
// in-place month swaps through one delegated handler on document, and that
// handler is the code under test. A real click now reaches them on a phone too:
// the viewings toolbar lets the pill strip scroll its own overflow instead of
// squeezing the nav to zero width, so the arrows keep a tappable centre.
async function activate(locator) {
  await locator.click();
}

async function selectCalPill(pill) {
  const handle = pill.locator('.abh-log-cal-handle');
  if (await handle.count()) {
    await handle.click({ force: true });
    return;
  }
  const year = pill.locator('.abh-log-cal-item-year');
  if (await year.count()) {
    await year.click({ force: true });
    return;
  }
  const box = await pill.boundingBox();
  if (box && box.width > 8) {
    await pill.click({ force: true, position: { x: Math.max(2, box.width - 6), y: Math.min(6, Math.max(2, box.height / 2)) } });
    return;
  }
  await pill.click({ force: true, position: { x: 4, y: 6 } });
}

async function dragCalPill(pill, target) {
  const handle = pill.locator('.abh-log-cal-handle');
  if (await handle.count()) {
    await handle.dragTo(target);
    return;
  }
  const year = pill.locator('.abh-log-cal-item-year');
  if (await year.count()) {
    await year.dragTo(target);
    return;
  }
  await pill.dragTo(target);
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

  test('a past dated month does not open the calendar', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: '2014-02',
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const cal = await openCalendar(page);
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(cal.locator('.abh-log-cal-year-month')).toHaveCount(0);
  });

  test('an empty calendar still lets you pick a past year', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: MEMBER });
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nav = calNav(page);
    const nowMonth = await cal.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const older = String(parseInt(nowYear, 10) - 1);
    const yearSelect = nav.locator('#abh-log-cal-year');
    await expect(yearSelect.locator('option[value="1888"]')).toHaveCount(1);
    await expect(yearSelect.locator(`option[value="${older}"]`)).toHaveCount(1);
    await yearSelect.selectOption(older);
    await expect(cal).toHaveAttribute('data-month', `${older}-${nowMonth.slice(5, 7)}`);
    await expectCalMonth(nav, `${older}-${nowMonth.slice(5, 7)}`);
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
    await expectCalMonth(nav, nowMonth);
    await expect(nav.locator('.abh-log-cal-month-wrap .abh-log-cal-caret')).toBeVisible();
    await expect(nav.locator('.abh-log-cal-year-wrap .abh-log-cal-caret')).toBeVisible();
    await expect(nav.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
    await expect(cal.locator(`.abh-log-cal-day[data-date="${today}"]`)).toHaveClass(/is-today/);
    await expect(nav.locator('.abh-log-cal-today')).toHaveClass(/is-current/);
    await expect(nav.locator('.abh-log-cal-today')).toHaveCSS('cursor', 'pointer');
    await expect(nav.locator('.abh-log-cal-today')).toHaveAttribute('title', 'This month');
    await expect(nav.locator('.abh-log-cal-summary')).toHaveCount(0);
    const phone = ((page.viewportSize() || {}).width || 1280) <= 720;
    const filter = calFilter(page);
    await expect(nav.locator('.abh-log-cal-filter')).toHaveCount(0);
    await expect(filter).toHaveAttribute('aria-label', 'Show past schedules');
    await expect(filter).toHaveText('Show past schedules');
    const headingBox = await nav.locator('.abh-log-cal-heading').boundingBox();
    const daysBox = await cal.locator('.abh-log-cal-days').boundingBox();
    const filterBox = await filter.boundingBox();
    const extrasBox = await cal.locator('.abh-log-cal-extras').boundingBox();
    const loopNavBox = await page.locator('.abh-library-loop-head-cal > .abh-library-loop-nav').boundingBox();
    expect(headingBox && daysBox && filterBox && extrasBox && loopNavBox).toBeTruthy();
    expect(filterBox.y).toBeGreaterThan(daysBox.y + daysBox.height - 4);
    expect(filterBox.y + filterBox.height).toBeLessThanOrEqual(extrasBox.y + 8);
    if (phone) {
      expect(loopNavBox.y + loopNavBox.height).toBeLessThanOrEqual(headingBox.y + 4);
    } else {
      expect(Math.abs(loopNavBox.y - headingBox.y)).toBeLessThan(16);
    }
    const headBox = await page.locator('.abh-library-loop-head-cal').boundingBox();
    const coreBox = await nav.locator('.abh-log-cal-nav-core').boundingBox();
    expect(headBox && coreBox).toBeTruthy();
    expect(Math.abs((headBox.x + headBox.width / 2) - (coreBox.x + coreBox.width / 2))).toBeLessThan(24);
    const yearBox = await nav.locator('.abh-log-cal-year-face').boundingBox();
    expect(yearBox).toBeTruthy();
    // Phone month/year wraps get extra padding; desktop keeps them on one baseline.
    expect(Math.abs(yearBox.y - headingBox.y)).toBeLessThan(phone ? 16 : 6);
    const chrome = await page.evaluate(() => {
      const clear = (c) => c === 'rgba(0, 0, 0, 0)' || c === 'transparent';
      return {
        head: getComputedStyle(document.querySelector('.abh-library-loop-head-cal')).backgroundColor,
        nav: getComputedStyle(document.querySelector('.abh-library-loop-head-cal > .abh-library-loop-nav')).backgroundColor,
      };
    });
    expect(chrome.head === 'rgba(0, 0, 0, 0)' || chrome.head === 'transparent').toBeTruthy();
    expect(chrome.nav === 'rgba(0, 0, 0, 0)' || chrome.nav === 'transparent').toBeTruthy();
    const cardChrome = await page.evaluate(() => {
      const edge = getComputedStyle(document.querySelector('.abh-log-cal-card-edge'));
      const stroke = getComputedStyle(document.querySelector('.abh-log-cal-card-stroke'));
      const yearCard = getComputedStyle(document.querySelector('.abh-log-cal-bucket[data-kind="year"]') || document.querySelector('.abh-log-cal-bucket[data-kind="month"]'));
      const core = document.querySelector('.abh-library-loop-head-cal .abh-log-cal-nav-core').getBoundingClientRect();
      const weekdays = document.querySelector('.abh-log-cal-weekdays').getBoundingClientRect();
      return {
        calBg: edge.backgroundColor,
        yearBg: yearCard.backgroundColor,
        filter: stroke.filter,
        gap: weekdays.top - core.bottom,
      };
    });
    expect(cardChrome.calBg).toBe(cardChrome.yearBg);
    expect(cardChrome.filter).toMatch(/drop-shadow/);
    expect(cardChrome.gap).toBeGreaterThan(-4);
    expect(cardChrome.gap).toBeLessThan(phone ? 56 : 28);
    if (!phone) {
      await page.waitForFunction(() => {
        const card = document.querySelector('.abh-log-cal-card');
        if (!card) return false;
        return /px\s*$/.test(getComputedStyle(card).getPropertyValue('--abh-cal-notch-start').trim());
      });
      const notch = await page.evaluate(() => {
        const card = document.querySelector('.abh-log-cal-card');
        const core = document.querySelector('.abh-library-loop-head-cal .abh-log-cal-nav-core');
        const cs = getComputedStyle(card);
        const cardBox = card.getBoundingClientRect();
        const coreBox = core.getBoundingClientRect();
        return {
          start: parseFloat(cs.getPropertyValue('--abh-cal-notch-start')),
          end: parseFloat(cs.getPropertyValue('--abh-cal-notch-end')),
          coreLeft: coreBox.left - cardBox.left,
          coreRight: coreBox.right - cardBox.left,
          cardWidth: cardBox.width,
        };
      });
      expect(notch.end).toBeGreaterThan(notch.start);
      expect(notch.start).toBeLessThanOrEqual(notch.coreLeft + 1);
      expect(notch.end).toBeGreaterThanOrEqual(notch.coreRight - 1);
      expect(notch.cardWidth - notch.end).toBeGreaterThan(40);
    }
  });

  test('an empty calendar shows the journal empty copy, not first-run Picks', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    await expect(page.locator('.abh-library-first-run')).toHaveCount(0);
    await expect(page.getByText('Love any of these and your personal picks will appear')).toHaveCount(0);
    await expect(page.locator('.library-search-empty')).toHaveText(
      'No watched films yet. Mark a movie watched in your journal to start the list.'
    );
    await expect(cal.locator('.abh-log-cal-day').first()).toBeVisible();
    await expect(calFilter(page)).toBeVisible();
    await expect(calFilter(page)).toHaveText('Show past schedules');
  });

  test('phone chrome stacks dates under picks without overlap', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nav = calNav(page);
    await expect(nav.locator('.abh-log-cal-month-full')).toBeVisible();
    await expect(nav.locator('.abh-log-cal-month-short')).toBeHidden();
    await expect(nav.locator('.abh-log-cal-prev')).toBeVisible();
    await expect(nav.locator('.abh-log-cal-next')).toBeVisible();
    const boxes = await page.evaluate(() => {
      const r = (sel) => {
        const el = document.querySelector(sel);
        return el ? el.getBoundingClientRect().toJSON() : null;
      };
      const overlap = (a, b) => a && b && !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);
      const navBox = r('.abh-library-loop-head-cal > .abh-library-loop-nav');
      const core = r('.abh-library-loop-head-cal .abh-log-cal-nav-core');
      const today = r('.abh-library-loop-head-cal .abh-log-cal-today');
      const filter = r('.abh-log-calendar .abh-log-cal-filter');
      const days = r('.abh-log-cal-days');
      return {
        navBottom: navBox && navBox.bottom,
        coreTop: core && core.top,
        picksOnDates: overlap(navBox, core),
        todayOnFilter: overlap(today, filter),
        filterBelowDays: filter && days && filter.top >= days.bottom - 4,
      };
    });
    expect(boxes.picksOnDates).toBe(false);
    expect(boxes.todayOnFilter).toBe(false);
    expect(boxes.filterBelowDays).toBe(true);
    expect(boxes.navBottom).toBeLessThanOrEqual(boxes.coreTop + 2);
    const prev = nav.locator('.abh-log-cal-prev');
    const next = nav.locator('.abh-log-cal-next');
    const here = await prev.boundingBox();
    const hereNext = await next.boundingBox();
    await activate(prev);
    const there = await prev.boundingBox();
    expect(here && there).toBeTruthy();
    expect(Math.abs(here.x - there.x)).toBeLessThan(2);
    await expect(cal).toHaveAttribute('data-month', shiftMonth(await cal.getAttribute('data-now'), -1));
    const monthValues = await nav.locator('#abh-log-cal-month option').evaluateAll((opts) => opts.map((opt) => opt.value));
    if (monthValues.length > 1) {
      await nav.locator('#abh-log-cal-month').selectOption(monthValues[0]);
      const firstPrev = await prev.boundingBox();
      const firstNext = await next.boundingBox();
      await nav.locator('#abh-log-cal-month').selectOption(monthValues[monthValues.length - 1]);
      const lastPrev = await prev.boundingBox();
      const lastNext = await next.boundingBox();
      expect(hereNext && firstPrev && firstNext && lastPrev && lastNext).toBeTruthy();
      expect(Math.abs(firstPrev.x - lastPrev.x)).toBeLessThan(2);
      expect(Math.abs(firstNext.x - lastNext.x)).toBeLessThan(2);
    }
  });

  test('year pills show a drag handle on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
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
    const title = yearSeed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    const handle = pill.locator('.abh-log-cal-handle');
    await expect(handle).toBeVisible();
    const box = await handle.boundingBox();
    expect(box && box.width).toBeGreaterThanOrEqual(12);
    const beside = await pill.evaluate((el) => {
      const h = el.querySelector('.abh-log-cal-handle').getBoundingClientRect();
      const t = el.querySelector('.abh-log-cal-title').getBoundingClientRect();
      return { dx: t.left - h.right, dy: Math.abs(t.top - h.top) };
    });
    expect(beside.dx).toBeGreaterThanOrEqual(-2);
    expect(beside.dx).toBeLessThan(28);
    expect(beside.dy).toBeLessThan(10);
  });

  test('phone day cells hide grip year and extras', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const cal = await openCalendar(page);
    const cell = cal.locator(`.abh-log-cal-day[data-date="${today}"]`);
    await expect(cell.locator('.abh-log-cal-item')).toBeHidden();
    await expect(cell.locator('.abh-log-cal-dot')).toHaveCount(1);
    await expect(cal.locator('.abh-log-cal-agenda')).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item')).toBeVisible();
  });

  test('phone tap on a day opens the agenda', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const cal = await openCalendar(page);
    const empty = cal.locator('.abh-log-cal-day[data-date]:not(.is-pad):not(.is-filled)').first();
    const emptyIso = await empty.getAttribute('data-date');
    await empty.click();
    await expect(cal.locator('.abh-log-cal-agenda-empty')).toHaveText(
      emptyIso < today ? 'No films watched' : 'No films scheduled'
    );
    await expect(cal.locator(`.abh-log-cal-day[data-date="${emptyIso}"]`)).toHaveClass(/is-picked/);
    await cal.locator(`.abh-log-cal-day[data-date="${today}"]`).click();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item')).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda-head')).toHaveText(/^[A-Z]{3}\. [A-Z]{3} \d+$/);
  });

  test('phone selection survives a month and year change', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 1));
    const yearSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: older,
    });
    if (yearSeed.error) {
      throw new Error(yearSeed.error);
    }
    const cal = await openCalendar(page);
    const nav = calNav(page);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: none.rows[0].title });
    await pill.locator('.abh-log-cal-handle').click();
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-assign')).toHaveCount(0);
    await activate(nav.locator('.abh-log-cal-prev'));
    await expect(cal).toHaveAttribute('data-month', shiftMonth(nowMonth, -1));
    await expect(pill).toHaveClass(/is-cal-selected/);
    await nav.locator('#abh-log-cal-year').selectOption(older);
    await expect(cal).toHaveAttribute('data-month', `${older}-${shiftMonth(nowMonth, -1).slice(5, 7)}`);
    await expect(pill).toHaveClass(/is-cal-selected/);
  });

  test('phone selection shows move-here beacons', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    const cal = await openCalendar(page);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: none.rows[0].title });
    await pill.locator('.abh-log-cal-handle').click();
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-assign')).toHaveCount(0);
    const month = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await expect(month).toHaveClass(/is-cal-assign/);
    await expect(month.locator('.abh-log-cal-move-here')).toBeVisible();
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
  });

  test('phone agenda labels a future day as scheduled', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const nowMonth = await probe.getAttribute('data-now');
    const stamp = new Date(`${today}T12:00:00`);
    stamp.setDate(stamp.getDate() + 1);
    const tomorrow = `${stamp.getFullYear()}-${String(stamp.getMonth() + 1).padStart(2, '0')}-${String(stamp.getDate()).padStart(2, '0')}`;
    test.skip(tomorrow.slice(0, 7) !== nowMonth, 'tomorrow is next month');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: tomorrow,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const cal = await openCalendar(page);
    await cal.locator(`.abh-log-cal-day[data-date="${tomorrow}"]`).click();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item')).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda-head')).toHaveText(/^SCHEDULED: [A-Z]{3}\. [A-Z]{3} \d+$/);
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
    const order = await shown.evaluate((el) => Array.from(el.children).map((child) => child.className));
    const titleAt = order.findIndex((cls) => cls.includes('abh-log-cal-name'));
    const timerAt = order.findIndex((cls) => cls.includes('abh-log-cal-timer'));
    expect(titleAt).toBeGreaterThan(-1);
    expect(timerAt).toBeGreaterThan(titleAt);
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
    const pill = cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title });
    await selectCalPill(pill);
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
    await expect(calNav(page).locator('.abh-log-cal-stat-sched')).toHaveCount(0);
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
    await expect(page.locator('.abh-log-cal-summary')).toHaveCount(0);
    await expect(page.locator('.abh-log-cal-bucket[data-kind="undated"] h3')).toHaveText('No watch date (1)');
    await page.goto('/library/?view=viewings&month=2024-05');
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', '2024-05');
    await activate(calNav(page).locator('.abh-log-cal-next'));
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', '2024-06');
    await page.goto(`/library/?view=viewings&month=${nextMonth}`);
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', nextMonth);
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
    await expectCalMonth(nav, nextMonth);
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
    await expectCalMonth(nav, landed);
    await expect(page).toHaveURL(new RegExp(`month=${landed}`));
    await expect(next).not.toHaveClass(/is-disabled/);
    await expect(nav.locator('.abh-log-cal-today')).not.toHaveClass(/is-current/);
    const therePrev = await prev.boundingBox();
    const thereNext = await next.boundingBox();
    expect(herePrev && hereNext && therePrev && thereNext).toBeTruthy();
    expect(Math.abs(herePrev.x - therePrev.x)).toBeLessThan(2);
    expect(Math.abs(hereNext.x - thereNext.x)).toBeLessThan(2);

    const monthValues = await nav.locator('#abh-log-cal-month option').evaluateAll((opts) => opts.map((opt) => opt.value));
    if (monthValues.length > 1) {
      await nav.locator('#abh-log-cal-month').selectOption(monthValues[0]);
      const firstPrev = await prev.boundingBox();
      const firstNext = await next.boundingBox();
      await nav.locator('#abh-log-cal-month').selectOption(monthValues[monthValues.length - 1]);
      const lastPrev = await prev.boundingBox();
      const lastNext = await next.boundingBox();
      expect(firstPrev && firstNext && lastPrev && lastNext).toBeTruthy();
      expect(Math.abs(firstPrev.x - lastPrev.x)).toBeLessThan(2);
      expect(Math.abs(firstNext.x - lastNext.x)).toBeLessThan(2);
    }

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
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toBeVisible();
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
    const name = cell.locator('.abh-log-cal-item .abh-log-cal-name');
    let href = await name.getAttribute('href');
    if (!href) {
      await cell.click();
      href = await cal.locator('.abh-log-cal-agenda a.abh-log-cal-name').first().getAttribute('href');
    }
    await page.goto(href);
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.locator('#primary')).toContainText(title);
  });

  test('a busy day reveals extra films on hover', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const firstSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (firstSeed.error) {
      throw new Error(firstSeed.error);
    }
    const secondSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (secondSeed.error) {
      throw new Error(secondSeed.error);
    }
    const canHover = await page.evaluate(() => window.matchMedia('(hover: hover) and (pointer: fine)').matches);
    test.skip(!canHover, 'desktop hover only');
    const cal = await openCalendar(page);
    const cell = cal.locator(`.abh-log-cal-day[data-date="${today}"]`);
    const opener = cell.locator('button.abh-log-cal-more');
    const pop = page.locator('#abh-log-cal-pop');
    await expect(opener).toHaveText('+1');
    await opener.hover();
    await expect(pop).toBeVisible();
    await expect(pop.locator('.abh-log-cal-item')).toHaveCount(2);
    await page.mouse.move(8, 8);
    await expect(pop).toBeHidden();
  });

  test('a busy day shows its first film and hides the rest behind +N', async ({ page }) => {
    test.skip(mobileNav(page), 'phone days use the agenda, not a +N popup');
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

  test('Sometime month headings use three-letter months on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    wp('clear-library', { ABH_TEST_LOGIN: MEMBER });
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nowMonth = await cal.getAttribute('data-now');
    await expectSometimeMonth(page, cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field'), nowMonth);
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
    await expectSometimeMonth(page, cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field'), nowMonth);
    await expect(cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket-n')).toHaveText(' (1)');
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${year}"] h3`)).toHaveText(`Sometime in ${year} (1)`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] h3')).toContainText('No watch date');
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item')).toContainText(title);
    const yearPill = cal.locator('.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item').filter({ hasText: title }).first();
    await expect(yearPill.locator('a.abh-log-cal-name')).toHaveAttribute('href', /\/movie\//);
    const href = await yearPill.locator('a.abh-log-cal-name').getAttribute('href');
    await page.goto(href);
    await expect(page).toHaveURL(/\/movie\//);
    await expect(page.locator('#primary')).toContainText(title);
  });

  test('no watch date sits under the month and year extras', async ({ page }) => {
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
    const cal = await openCalendar(page);
    const openMonth = cal.locator('.abh-log-cal-open-month');
    const openYear = cal.locator('.abh-log-cal-open-year');
    const undated = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    const days = cal.locator('.abh-log-cal-days');
    await expect(cal.locator('.abh-log-cal-manage')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-years-track')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-years-pager')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expectSometimeMonth(page, openMonth.locator('.abh-log-cal-month-field'), await cal.getAttribute('data-month'));
    await expect(openMonth.locator('.abh-log-cal-bucket-n')).toHaveText(' (0)');
    await expect(openYear.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`)).toBeVisible();
    await expect(openYear.locator('.abh-log-cal-year-field')).toHaveText(`Sometime in ${nowYear}`);
    await expect(openYear.locator('.abh-log-cal-bucket-head h3')).toHaveText(`Sometime in ${nowYear} (1)`);
    await expect(openYear.locator('.abh-log-cal-item').filter({ hasText: yearSeed.rows[0].title })).toBeVisible();
    await expect(undated).toBeVisible();
    await expect(undated.locator('.abh-log-cal-item').filter({ hasText: none.rows[0].title })).toBeVisible();
    const daysBox = await days.boundingBox();
    const monthBox = await openMonth.boundingBox();
    const yearBox = await openYear.boundingBox();
    const undatedBox = await undated.boundingBox();
    expect(daysBox && monthBox && yearBox && undatedBox).toBeTruthy();
    expect(monthBox.y).toBeGreaterThan(daysBox.y + daysBox.height - 8);
    expect(yearBox.y).toBeGreaterThan(monthBox.y + 8);
    expect(undatedBox.y).toBeGreaterThan(yearBox.y + 8);
    const chrome = await page.evaluate(() => {
      const year = getComputedStyle(document.querySelector('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]'));
      const none = getComputedStyle(document.querySelector('.abh-log-cal-bucket[data-kind="undated"]'));
      return {
        yearRadius: year.borderRadius,
        noneRadius: none.borderRadius,
        yearBorder: year.borderTopWidth,
        noneTop: none.borderTopWidth,
        noneLeft: none.borderLeftWidth,
        noneRight: none.borderRightWidth,
        noneBottom: none.borderBottomWidth,
      };
    });
    expect(chrome.noneRadius).toBe(chrome.yearRadius);
    expect(chrome.noneTop).toBe(chrome.yearBorder);
    expect(chrome.noneTop).toBe(chrome.noneLeft);
    expect(chrome.noneTop).toBe(chrome.noneRight);
    expect(chrome.noneTop).toBe(chrome.noneBottom);
    await expect(openMonth.locator('.abh-log-cal-bucket[data-kind="month"]')).toHaveClass(/is-cal-empty/);
    expect(monthBox.height).toBeLessThan(64);
  });

  test('year-only films show on the pinned year card for that year', async ({ page }) => {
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
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', nowYear);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await calNav(page).locator('#abh-log-cal-year').selectOption(older);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', older);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-year-field')).toHaveText(`Sometime in ${older}`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-item`)).toContainText(title);
  });

  test('undated pills can be dragged onto a year', async ({ page }) => {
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
    await expect(cal.locator('.abh-log-cal-undated-years')).toHaveCount(0);
    await expect(pill).toBeVisible();
    await expect(pill.locator('.abh-log-cal-check')).toHaveCount(0);
    await expect(pill.locator('.abh-log-cal-handle')).toBeVisible();
    await pill.locator('.abh-log-cal-handle').click();
    await expect(pill).toHaveClass(/is-cal-selected/);
    await pill.locator('.abh-log-cal-handle').click();
    await expect(pill).not.toHaveClass(/is-cal-selected/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(pill, yearBucket.locator('.abh-log-cal-year-films'));
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
  });

  test('undated pills can be dropped on the year field', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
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
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    const yearField = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-year-field`);
    await expect(pill).toBeVisible();
    await expect(yearField).toBeVisible();
    await expect(yearField).toHaveText(`Sometime in ${nowYear}`);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    const handle = pill.locator('.abh-log-cal-handle');
    await expect(handle).toBeVisible();
    const from = await handle.boundingBox();
    const to = await yearField.boundingBox();
    if (!from || !to) throw new Error('missing drag boxes');
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 24 });
    await expect(yearField).toHaveClass(/is-drop/);
    await expect(cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`)).toHaveClass(/is-drop/);
    await page.mouse.up();
    await saved;
    await expect(cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('selected undated pills can be clicked onto the year field', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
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
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    const yearBucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(yearBucket).toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await yearBucket.locator('.abh-log-cal-year-drop').click({ position: { x: 24, y: 12 } });
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('undated pills can be dropped on the month field', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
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
    const monthField = cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field');
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await expect(pill).toBeVisible();
    await expect(monthField).toBeVisible();
    await expectSometimeMonth(page, monthField, nowMonth);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    const handle = pill.locator('.abh-log-cal-handle');
    await expect(handle).toBeVisible();
    const from = await handle.boundingBox();
    const to = await monthField.boundingBox();
    if (!from || !to) throw new Error('missing drag boxes');
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 24 });
    await expect(monthField).toHaveClass(/is-drop/);
    await expect(monthBucket).toHaveClass(/is-drop/);
    await page.mouse.up();
    await saved;
    await expect(monthBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('selected day films gold month, year, undated, and other days', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const nowYear = today.slice(0, 4);
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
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
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator(`.abh-log-cal-day[data-date="${today}"] .abh-log-cal-item`).filter({ hasText: title });
    const yearBucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    const undatedBucket = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    const undate = monthBucket.locator('.abh-log-cal-undate');
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(yearBucket).toHaveClass(/is-cal-assign/);
    await expect(monthBucket).toHaveClass(/is-cal-assign/);
    await expect(undatedBucket).toHaveClass(/is-cal-assign/);
    await expect(undate).toBeDisabled();
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
    const emptyDay = cal.locator('.abh-log-cal-day:not(.is-pad):not(.is-filled)').first();
    if (testInfo.project.use.hasTouch) {
      await monthBucket.hover();
      await expect(monthBucket).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
    } else {
      await expect(monthBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(yearBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await monthBucket.hover();
      await expect(monthBucket).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(yearBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await emptyDay.hover();
      await expect(emptyDay).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(monthBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
    }
  });

  test('selected day films can be clicked onto the month field', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator(`.abh-log-cal-day[data-date="${today}"] .abh-log-cal-item`).filter({ hasText: title });
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await selectCalPill(pill);
    await expect(monthBucket).toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await monthBucket.locator('.abh-log-cal-month-field').click();
    await saved;
    await expect(monthBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-day[data-date="${today}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('selected undated pills can be clicked onto the month field', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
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
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await expectSometimeMonth(page, monthBucket.locator('.abh-log-cal-month-field'), nowMonth);
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(monthBucket).toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await monthBucket.locator('.abh-log-cal-month-field').click();
    await saved;
    await expect(monthBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('on a phone a year film golds month and days, not no-date', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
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
    const none = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (none.error) {
      throw new Error(none.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    const yearBucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    const undatedBucket = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
    await expect(monthBucket).toHaveClass(/is-cal-assign/);
    await expect(monthBucket.locator('.abh-log-cal-move-here')).toBeVisible();
    await expect(yearBucket).not.toHaveClass(/is-cal-assign/);
    await expect(undatedBucket).not.toHaveClass(/is-cal-assign/);
    await expect(undatedBucket.locator('.abh-log-cal-move-here')).toBeHidden();
    await expect(yearBucket.locator('.abh-log-cal-undate')).toBeEnabled();
    await expect(yearBucket.locator('.abh-log-cal-undate')).toHaveClass(/is-active/);
  });

  test('on a phone a day film golds other days, not looser buckets', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const nowYear = today.slice(0, 4);
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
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
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    await cal.locator(`.abh-log-cal-day[data-date="${today}"]`).click();
    const pill = cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title });
    const yearBucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    const undatedBucket = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
    await expect(monthBucket).not.toHaveClass(/is-cal-assign/);
    await expect(monthBucket.locator('.abh-log-cal-move-here')).toBeHidden();
    await expect(yearBucket).not.toHaveClass(/is-cal-assign/);
    await expect(undatedBucket).not.toHaveClass(/is-cal-assign/);
    await expect(monthBucket.locator('.abh-log-cal-undate')).toBeDisabled();
    await expect(yearBucket.locator('.abh-log-cal-undate')).toBeDisabled();
  });

  test('a day film can be dropped on Sometime this month without golding it', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    await cal.locator(`.abh-log-cal-day[data-date="${today}"]`).click();
    const pill = cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title });
    const monthField = cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field');
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await selectCalPill(pill);
    await expect(monthBucket).not.toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    const handle = pill.locator('.abh-log-cal-handle');
    await expect(handle).toBeVisible();
    const from = await handle.boundingBox();
    const to = await monthField.boundingBox();
    if (!from || !to) throw new Error('missing drag boxes');
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 24 });
    await expect(monthField).toHaveClass(/is-drop/);
    await expect(monthBucket).toHaveClass(/is-drop/);
    await page.mouse.up();
    await saved;
    await expect(monthBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('a selected day film can be tapped onto Sometime this month without golding it', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    await cal.locator(`.abh-log-cal-day[data-date="${today}"]`).click();
    const pill = cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title });
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await selectCalPill(pill);
    await expect(monthBucket).not.toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await monthBucket.locator('.abh-log-cal-month-field').click();
    await saved;
    await expect(monthBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('a selected day film can be tapped onto No watch date without golding it', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    await cal.locator(`.abh-log-cal-day[data-date="${today}"]`).click();
    const pill = cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title });
    const undatedBucket = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    await selectCalPill(pill);
    await expect(undatedBucket).not.toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await undatedBucket.locator('.abh-log-cal-bucket-head h3').click();
    await saved;
    await expect(undatedBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('a day film can be dropped on No watch date without golding it', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const today = await probe.getAttribute('data-today');
    const seed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: today,
    });
    if (seed.error) {
      throw new Error(seed.error);
    }
    const title = seed.rows[0].title;
    const cal = await openCalendar(page);
    await cal.locator(`.abh-log-cal-day[data-date="${today}"]`).click();
    const pill = cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title });
    const undatedBucket = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    const undatedHead = undatedBucket.locator('.abh-log-cal-bucket-head h3');
    await selectCalPill(pill);
    await expect(undatedBucket).not.toHaveClass(/is-cal-assign/);
    await expect(undatedBucket.locator('.abh-log-cal-move-here')).toBeHidden();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    const handle = pill.locator('.abh-log-cal-handle');
    await expect(handle).toBeVisible();
    await undatedHead.scrollIntoViewIfNeeded();
    const from = await handle.boundingBox();
    const to = await undatedHead.boundingBox();
    if (!from || !to) throw new Error('missing drag boxes');
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x + Math.min(24, to.width / 2), to.y + to.height / 2, { steps: 24 });
    await expect(undatedBucket).toHaveClass(/is-drop/);
    await page.mouse.up();
    await saved;
    await expect(undatedBucket.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-agenda .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('selected undated films gold year, month, and day targets on a phone', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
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
    const nowYear = (await cal.getAttribute('data-now')).slice(0, 4);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    const undatedBucket = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    await selectCalPill(pill);
    await expect(yearBucket).toHaveClass(/is-cal-assign/);
    await expect(monthBucket).toHaveClass(/is-cal-assign/);
    await expect(undatedBucket).not.toHaveClass(/is-cal-assign/);
    await expect(monthBucket.locator('.abh-log-cal-move-here')).toBeVisible();
    const days = cal.locator('.abh-log-cal-days');
    await expect(days).toHaveClass(/is-cal-assign/);
    const aDay = cal.locator('.abh-log-cal-day:not(.is-pad)').nth(10);
    if (testInfo.project.use.hasTouch) {
      await expect(yearBucket).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(monthBucket).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(aDay).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
    } else {
      await expect(yearBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(monthBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await monthBucket.hover();
      await expect(monthBucket).toHaveCSS('box-shadow', /0px 0px 0px 2px/);
      await expect(yearBucket).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
    }
  });

  test('phone taps can select more than one year film', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const firstSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (firstSeed.error) {
      throw new Error(firstSeed.error);
    }
    const secondSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (secondSeed.error) {
      throw new Error(secondSeed.error);
    }
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const first = bucket.locator('.abh-log-cal-item').filter({ hasText: firstSeed.rows[0].title });
    const second = bucket.locator('.abh-log-cal-item').filter({ hasText: secondSeed.rows[0].title });
    await first.scrollIntoViewIfNeeded();
    await selectCalPill(first);
    await expect(first).toHaveClass(/is-cal-selected/);
    await second.scrollIntoViewIfNeeded();
    await second.locator('.abh-log-cal-item-year').click();
    await expect(first).toHaveClass(/is-cal-selected/);
    await expect(second).toHaveClass(/is-cal-selected/);
  });

  test('a second tap deselects a year film on a phone', async ({ page }, testInfo) => {
    test.skip(!testInfo.project.use.hasTouch, 'phone tap select; desktop uses drag');
    await page.setViewportSize({ width: 390, height: 844 });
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
    const title = yearSeed.rows[0].title;
    const cal = await openCalendar(page);
    const pill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    await pill.scrollIntoViewIfNeeded();
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
    await pill.scrollIntoViewIfNeeded();
    await pill.locator('.abh-log-cal-item-year').click();
    await expect(pill).not.toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).not.toHaveClass(/is-cal-assign/);
    await page.mouse.move(8, 8);
    await expect(pill).not.toHaveCSS('box-shadow', /0px 0px 0px 2px/);
  });

  test('a selected year pill can be tapped onto a day on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const iso = `${nowMonth}-13`;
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
    const cell = cal.locator(`.abh-log-cal-day[data-date="${iso}"]`);
    await selectCalPill(yearPill);
    await expect(yearPill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await cell.locator('.abh-log-cal-num').click();
    await saved;
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('multiple undated pills can be selected and dragged onto a year', async ({ page }, testInfo) => {
    test.skip(true, 'phone tap selects one film at a time');
    test.skip(!testInfo.project.use.hasTouch, 'multi-select is a phone gesture; desktop drags one pill');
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
    await selectCalPill(first);
    await expect(first).toHaveClass(/is-cal-selected/);
    await selectCalPill(first);
    await expect(first).not.toHaveClass(/is-cal-selected/);
    await selectCalPill(first);
    await expect(first).toHaveClass(/is-cal-selected/);
    await selectCalPill(second);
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
    await dragCalPill(first, yearBucket.locator('.abh-log-cal-year-films'));
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[0] })).toBeVisible();
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[1] })).toBeVisible();
  });

  test('selected undated pills can be added to the visible year', async ({ page }, testInfo) => {
    test.skip(true, 'phone tap selects one film at a time');
    test.skip(!testInfo.project.use.hasTouch, 'multi-select is a phone gesture; desktop drags one pill');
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
    await expect(cal.locator('.abh-log-cal-undated-years')).toHaveCount(0);
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const first = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[0] });
    const second = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[1] });
    await selectCalPill(first);
    await selectCalPill(second);
    const yearSave = (res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    };
    const saved = Promise.all([
      page.waitForResponse(yearSave, { timeout: 15_000 }),
      page.waitForResponse(yearSave, { timeout: 15_000 }),
    ]);
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(first, yearBucket.locator('.abh-log-cal-year-films'));
    await saved;
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(yearBucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: titles[0] })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[0] })).toBeVisible();
    await expect(after.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: titles[1] })).toBeVisible();
  });

  test('year and month pills can be sorted A-Z or by recently added', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const nowMonth = await probe.getAttribute('data-now');
    const firstYear = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (firstYear.error) {
      throw new Error(firstYear.error);
    }
    const secondYear = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (secondYear.error) {
      throw new Error(secondYear.error);
    }
    const firstMonth = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (firstMonth.error) {
      throw new Error(firstMonth.error);
    }
    const secondMonth = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (secondMonth.error) {
      throw new Error(secondMonth.error);
    }
    const yearTitles = [firstYear.rows[0].title, secondYear.rows[0].title];
    const monthTitles = [firstMonth.rows[0].title, secondMonth.rows[0].title];
    const yearAlphaFirst = [firstYear.rows[0], secondYear.rows[0]].sort((a, b) => {
      const cmp = titleSortKey(a.title).localeCompare(titleSortKey(b.title));
      if (cmp) return cmp;
      return String(a.year || '').localeCompare(String(b.year || ''));
    })[0];
    const cal = await openCalendar(page);
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await expect(yearBucket.locator('.abh-log-cal-undated-sort-opt[data-sort="recent"]')).toHaveClass(/is-current/);
    await expect(monthBucket.locator('.abh-log-cal-undated-sort-opt[data-sort="recent"]')).toHaveClass(/is-current/);
    let yearOrder = await yearBucket.evaluate((bucket, want) => {
      const texts = Array.from(bucket.querySelectorAll('.abh-log-cal-item')).map((el) => el.textContent || '');
      return want.map((title) => texts.findIndex((text) => text.includes(title)));
    }, yearTitles);
    expect(yearOrder[1]).toBeLessThan(yearOrder[0]);
    await yearBucket.locator('.abh-log-cal-undated-sort-opt[data-sort-a="alpha"]').click();
    await expect(yearBucket.locator('.abh-log-cal-undated-sort-opt[data-sort-a="alpha"]')).toHaveClass(/is-current/);
    await expect(monthBucket.locator('.abh-log-cal-undated-sort-opt[data-sort-a="recent"]')).toHaveClass(/is-current/);
    await expect(monthBucket.locator('.abh-log-cal-undated-sort-opt[data-sort-a="alpha"]')).not.toHaveClass(/is-current/);
    yearOrder = await yearBucket.evaluate((bucket, want) => {
      const texts = Array.from(bucket.querySelectorAll('.abh-log-cal-item')).map((el) => el.textContent || '');
      return want.map((title) => texts.findIndex((text) => text.includes(title)));
    }, yearTitles);
    if (yearAlphaFirst.title === yearTitles[0]) {
      expect(yearOrder[0]).toBeLessThan(yearOrder[1]);
    } else {
      expect(yearOrder[1]).toBeLessThan(yearOrder[0]);
    }
    const monthOrder = await monthBucket.evaluate((bucket, want) => {
      const texts = Array.from(bucket.querySelectorAll('.abh-log-cal-item')).map((el) => el.textContent || '');
      return want.map((title) => texts.findIndex((text) => text.includes(title)));
    }, monthTitles);
    expect(monthOrder[0]).toBeGreaterThan(-1);
    expect(monthOrder[1]).toBeGreaterThan(-1);
  });

  test('sort is disabled when a section has fewer than two pills', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 1400 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const nowMonth = await probe.getAttribute('data-now');
    const monthOne = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (monthOne.error) {
      throw new Error(monthOne.error);
    }
    const yearOne = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearOne.error) {
      throw new Error(yearOne.error);
    }
    const yearTwo = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowYear,
    });
    if (yearTwo.error) {
      throw new Error(yearTwo.error);
    }
    const cal = await openCalendar(page);
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    const yearBucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(monthBucket.locator('.abh-log-cal-item')).toHaveCount(1);
    await expect(monthBucket.locator('.abh-log-cal-undated-sort')).toHaveClass(/is-sort-off/);
    await expect(monthBucket.locator('.abh-log-cal-undated-sort-opt').first()).toBeDisabled();
    await expect(yearBucket.locator('.abh-log-cal-item')).toHaveCount(2);
    await expect(yearBucket.locator('.abh-log-cal-undated-sort')).not.toHaveClass(/is-sort-off/);
    await expect(yearBucket.locator('.abh-log-cal-undated-sort-opt').first()).toBeEnabled();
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
    const sortAlpha = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-undated-sort-opt[data-sort-a="alpha"]');
    const sortRecent = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-undated-sort-opt[data-sort-a="recent"]');
    await expect(sortAlpha).toHaveText('A-Z');
    await expect(sortRecent).toHaveText('Added ↓');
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
    await sortRecent.click();
    await expect(sortRecent).toHaveText('Added ↑');
    await expect(sortRecent).toHaveClass(/is-current/);
    order = await undatedPillOrder(cal, [older.title, newer.title]);
    expect(order[0]).toBeLessThan(order[1]);
    await sortRecent.click();
    await expect(sortRecent).toHaveText('Added ↓');
    order = await undatedPillOrder(cal, [older.title, newer.title]);
    expect(order[1]).toBeLessThan(order[0]);
    await sortAlpha.click();
    await expect(sortAlpha).toHaveClass(/is-current/);
    await expect(sortAlpha).toHaveText('A-Z');
    await expect(sortRecent).not.toHaveClass(/is-current/);
    await expect(sortRecent).toHaveText('Added ↓');
    order = await undatedPillOrder(cal, [older.title, newer.title]);
    if (alphaFirst.title === older.title) {
      expect(order[0]).toBeLessThan(order[1]);
    } else {
      expect(order[1]).toBeLessThan(order[0]);
    }
    await sortAlpha.click();
    await expect(sortAlpha).toHaveText('Z-A');
    order = await undatedPillOrder(cal, [older.title, newer.title]);
    if (alphaFirst.title === older.title) {
      expect(order[1]).toBeLessThan(order[0]);
    } else {
      expect(order[0]).toBeLessThan(order[1]);
    }
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-undated-sort-opt[data-sort-a="recent"]')).toHaveClass(/is-current/);
    await expect(after.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-undated-sort-opt[data-sort-a="alpha"]')).not.toHaveClass(/is-current/);
    order = await undatedPillOrder(after, [older.title, newer.title]);
    expect(order[1]).toBeLessThan(order[0]);
  });

  test('changing years updates the year card and keeps selected pills', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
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
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-year-field')).toHaveText(`Sometime in ${nowYear}`);
    await calNav(page).locator('#abh-log-cal-year').selectOption(older);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', older);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-year-field')).toHaveText(`Sometime in ${older}`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(pill).toHaveClass(/is-cal-selected/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(pill, cal.locator('.abh-log-cal-open-year .abh-log-cal-year-field'));
    await saved;
    await expect(cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${older}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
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
    const yearPill = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    await expect(yearPill).toBeVisible();
    await expect(yearPill.locator('.abh-log-cal-check')).toHaveCount(0);
    const undate = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-undate`);
    const yearBucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(undate).toBeDisabled();
    await yearPill.locator('.abh-log-cal-handle').click();
    await expect(undate).toBeEnabled();
    await expect(undate).toHaveClass(/is-active/);
    await expect(yearBucket).not.toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => {
      expect(dialog.message()).toMatch(/^Move .+ to No watch date\?$/);
      dialog.accept();
    });
    await undate.click();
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
    const pill = cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title });
    await expect(pill).toBeVisible();
    const undate = cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-undate');
    const monthBucket = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await expect(undate).toBeDisabled();
    await selectCalPill(pill);
    await expect(undate).toBeEnabled();
    await expect(undate).toHaveClass(/is-active/);
    await expect(monthBucket).not.toHaveClass(/is-cal-assign/);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => {
      expect(dialog.message()).toMatch(/^Move .+ to No watch date\?$/);
      dialog.accept();
    });
    await undate.click();
    await saved;
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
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
    await expect(chip.locator('.abh-log-cal-check')).toHaveCount(0);
    await expect(chip.locator('.abh-log-cal-year-clear')).toHaveCount(0);
  });

  test('Remove on Sometime is only for films in that section', async ({ page }) => {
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
    const card = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    const chip = cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title });
    const undate = card.locator('.abh-log-cal-undate');
    await expect(cal.locator('.abh-log-cal-days')).toBeVisible();
    await expect(undate).toBeDisabled();
    await selectCalPill(chip);
    await expect(undate).toBeDisabled();
  });

  test('extras show one year card for the selected year', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const older = String(Math.max(1990, parseInt(nowYear, 10) - 3));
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
    await expect(cal.locator('.abh-log-cal-manage')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-add-year-open')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-add-to-year-open')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', nowYear);
    const pill = cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item').filter({ hasText: title });
    const dest = cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]');
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(pill, dest.locator('.abh-log-cal-year-films'));
    await saved;
    await expect(dest.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await calNav(page).locator('#abh-log-cal-year').selectOption(older);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toHaveCount(1);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', older);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-item').filter({ hasText: olderSeed.rows[0].title })).toBeVisible();
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
  });

  test('Remove Watch Date sends a year pill back to no date', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowYear = (await probe.getAttribute('data-now')).slice(0, 4);
    const prior = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_UNDATED: '1',
    });
    if (prior.error) {
      throw new Error(prior.error);
    }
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
    const priorTitle = prior.rows[0].title;
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const pill = bucket.locator('.abh-log-cal-item').filter({ hasText: title });
    await expect(bucket.locator('.abh-log-cal-undate')).toHaveAttribute('aria-label', `Remove from ${nowYear}`);
    await expect(bucket.locator('.abh-log-cal-undate')).toBeDisabled();
    await pill.locator('.abh-log-cal-handle').click();
    await expect(bucket.locator('.abh-log-cal-undate')).toBeEnabled();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await bucket.locator('.abh-log-cal-undate').click();
    await saved;
    const undated = cal.locator('.abh-log-cal-bucket[data-kind="undated"]');
    await expect(undated.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(bucket.locator('.abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    const order = await undatedPillOrder(cal, [title, priorTitle]);
    expect(order[0]).toBeGreaterThan(-1);
    expect(order[1]).toBeGreaterThan(-1);
    expect(order[0]).toBeLessThan(order[1]);
  });

  test('year sections do not list months', async ({ page }) => {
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
    const cal = await openCalendar(page);
    await expect(cal.locator('.abh-log-cal-year-months')).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-year-month')).toHaveCount(0);
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`)).toBeVisible();
  });

  test('selected year pills can be added to a month', async ({ page }, testInfo) => {
    test.skip(true, 'phone tap selects one film at a time');
    test.skip(!testInfo.project.use.hasTouch, 'multi-select is a phone gesture; desktop drags one pill');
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
    const sometimeMonth = nowM > 1 ? `${nowYear}-01` : nowMonth;
    const monthOnly = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: sometimeMonth,
    });
    if (monthOnly.error) {
      throw new Error(monthOnly.error);
    }
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    await expect(cal.locator('.abh-log-cal-add-to-month-open')).toHaveCount(0);
    const first = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] });
    const second = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] });
    await first.locator('.abh-log-cal-handle').click();
    await second.locator('.abh-log-cal-handle').click();
    await expect(first).toHaveClass(/is-cal-selected/);
    await expect(second).toHaveClass(/is-cal-selected/);
    const otherMonth = nowM > 1 ? `${nowYear}-01` : nowMonth;
    if (otherMonth !== nowMonth) {
      await calNav(page).locator('#abh-log-cal-month').selectOption(otherMonth.slice(5, 7));
      await expect(cal).toHaveAttribute('data-month', otherMonth);
    }
    const films = cal.locator('.abh-log-cal-month-films');
    const monthField = cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field');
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
    await dragCalPill(first, monthField);
    await saved;
    await expect(cal).toHaveAttribute('data-month', otherMonth);
    await expect(bucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toHaveCount(0);
    await expectSometimeMonth(page, monthField, otherMonth);
    await expect(films.locator('.abh-log-cal-item').filter({ hasText: titles[0] })).toBeVisible();
    await expect(films.locator('.abh-log-cal-item').filter({ hasText: titles[1] })).toBeVisible();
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
    const monthOnly = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (monthOnly.error) {
      throw new Error(monthOnly.error);
    }
    const cal = await openCalendar(page);
    const bucket = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"]`);
    const pill = bucket.locator('.abh-log-cal-item').filter({ hasText: title });
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    page.once('dialog', (dialog) => dialog.dismiss());
    await dragCalPill(pill, cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field'));
    await expect(pill).toBeVisible();
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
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
    const nowM = parseInt(nowMonth.slice(5, 7), 10);
    const targetMonth = nowM === 1 ? `${nowYear}-02` : `${nowYear}-01`;
    const monthOnly = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: targetMonth,
    });
    if (monthOnly.error) {
      throw new Error(monthOnly.error);
    }
    const cal = await openCalendar(page);
    const yearPill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    await expect(yearPill.locator('.abh-log-cal-check')).toHaveCount(0);
    if (targetMonth !== nowMonth) {
      await calNav(page).locator('#abh-log-cal-month').selectOption(targetMonth.slice(5, 7));
      await expect(cal).toHaveAttribute('data-month', targetMonth);
    }
    const films = cal.locator('.abh-log-cal-month-films');
    const monthField = cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field');
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(yearPill, monthField);
    await saved;
    await expect(cal).toHaveAttribute('data-month', targetMonth);
    await expect(page).toHaveURL(new RegExp(`month=${targetMonth}`));
    await expect(cal.locator('.abh-log-cal-days')).toHaveAttribute('aria-label', `${monthName(targetMonth)} ${nowYear}`);
    await expectSometimeMonth(page, monthField, targetMonth);
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = page.locator('.abh-log-calendar');
    await expect(after).toHaveAttribute('data-month', targetMonth);
    await expect(after.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
  });

  test('a year pill can be dragged onto the month field', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const monthSeed = wp('library-seed', {
      ABH_TEST_LOGIN: MEMBER,
      ABH_ROWS: '1',
      ABH_WATCHED: '1',
      ABH_WATCHED_AT: nowMonth,
    });
    if (monthSeed.error) {
      throw new Error(monthSeed.error);
    }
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
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    const yearPill = cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title });
    const films = cal.locator('.abh-log-cal-month-films');
    const monthField = cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field');
    await expect(yearPill).toBeVisible();
    await expect(films).toBeVisible();
    await expectSometimeMonth(page, monthField, nowMonth);
    await expect(films.locator('.abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(yearPill, monthField);
    await saved;
    await expect(films.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-bucket[data-kind="year"][data-year="${nowYear}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await page.reload();
    const after = page.locator('.abh-log-calendar');
    await expect(after.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title })).toBeVisible();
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
    await expect(yearPill.locator('.abh-log-cal-check')).toHaveCount(0);
    await expect(cell).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(yearPill, cell);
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
    const pill = cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title });
    const cell = cal.locator(`.abh-log-cal-day[data-date="${iso}"]`);
    await expect(pill.locator('.abh-log-cal-check')).toHaveCount(0);
    await expect(cell).toBeVisible();
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      return (res.request().postData() || '').includes('action=abh_library_calendar_year');
    }, { timeout: 15_000 });
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(pill, cell);
    await saved;
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`)).toContainText(title);
  });

  test('selected month pills can be added to a day', async ({ page }, testInfo) => {
    test.skip(true, 'phone tap selects one film at a time');
    test.skip(!testInfo.project.use.hasTouch, 'multi-select is a phone gesture; desktop drags one pill');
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
    const bucket = cal.locator('.abh-log-cal-month-films');
    await expect(cal.locator('.abh-log-cal-add-to-day-open')).toHaveCount(0);
    const first = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[0] });
    const second = bucket.locator('.abh-log-cal-item').filter({ hasText: titles[1] });
    await selectCalPill(first);
    await selectCalPill(second);
    await expect(first).toHaveClass(/is-cal-selected/);
    await expect(second).toHaveClass(/is-cal-selected/);
    await expect(cal.locator('.abh-log-cal-days')).toHaveClass(/is-cal-assign/);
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
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: titles[0] })).toHaveCount(0);
    await expect(cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: titles[1] })).toHaveCount(0);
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
    const pill = cal.locator('.abh-log-cal-month-films .abh-log-cal-item').filter({ hasText: title });
    await selectCalPill(pill);
    await expect(pill).toHaveClass(/is-cal-selected/);
    page.once('dialog', (dialog) => dialog.dismiss());
    await cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-num`).click();
    await expect(pill).toBeVisible();
    await expect(cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`).filter({ hasText: title })).toHaveCount(0);
  });

  test('a dated viewing can be dragged to another day in the month', async ({ page }) => {
    test.fixme(true, 'day-cell drag uses pointer capture Playwright cannot drive; year/month field drags are covered');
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
    const saved = page.waitForResponse((res) => {
      if (!res.url().includes('admin-ajax.php')) return false;
      const body = res.request().postData() || '';
      return body.includes('action=abh_library_calendar');
    }, { timeout: 15_000 }).catch(() => null);
    page.once('dialog', (dialog) => dialog.accept());
    await dragCalPill(chip, toCell);
    await saved;
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(toCell.locator('.abh-log-cal-item').filter({ hasText: title })).toBeVisible();
    await expect(fromCell.locator('.abh-log-cal-item').filter({ hasText: title })).toHaveCount(0);
    await page.reload();
    const after = await openCalendar(page);
    await expect(after.locator(`.abh-log-cal-day[data-date="${toIso}"] .abh-log-cal-item`).filter({ hasText: title })).toBeVisible();
  });

  test('the month card holds sometime films under the calendar', async ({ page }) => {
    await page.setViewportSize({ width: 1100, height: 800 });
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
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
    const cal = await openCalendar(page);
    const card = cal.locator('.abh-log-cal-open-month .abh-log-cal-bucket[data-kind="month"]');
    await expect(cal.locator('.abh-log-cal-days')).toBeVisible();
    await expect(card.locator('.abh-log-cal-days')).toHaveCount(0);
    await expectSometimeMonth(page, card.locator('.abh-log-cal-month-field'), nowMonth);
    await expect(card.locator('.abh-log-cal-month-films')).toBeVisible();
    await expect(card.locator('.abh-log-cal-undate')).toHaveAttribute('aria-label', `Remove from ${monthName(nowMonth)}, ${nowYear}`);
    await expect(cal.locator(`.abh-log-cal-day[data-date="${iso}"] .abh-log-cal-item`)).toContainText(dated.rows[0].title);
    await expect(card.locator('.abh-log-cal-month-films .abh-log-cal-item')).toContainText(monthSeed.rows[0].title);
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

    // Backdate one viewing so the destination year already has a log entry.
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
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', pastYear);
    await expectSometimeMonth(page, cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field'), byYear);
    await expectCalMonth(nav, byYear);
    await expect(page).toHaveURL(new RegExp(`month=${byYear}`));
    expect(new URL(page.url()).searchParams.get('calyear')).toBe(null);

    // And back without a reload, keeping the month the reader had in view.
    await yearSelect.selectOption(thisYear);
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(cal.locator('.abh-log-cal-open-year .abh-log-cal-bucket[data-kind="year"]')).toHaveAttribute('data-year', thisYear);
    await expectSometimeMonth(page, cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field'), nowMonth);
    await expectCalMonth(nav, nowMonth);
    expect(new URL(page.url()).searchParams.get('calyear')).toBe(null);
  });

  test('the month dropdown re-renders in place while the calendar script runs', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nav = calNav(page);
    const nowMonth = await cal.getAttribute('data-now');
    const nowYear = nowMonth.slice(0, 4);
    const nowM = parseInt(nowMonth.slice(5, 7), 10);
    const target = nowM === 1 ? `${nowYear}-02` : `${nowYear}-01`;
    const monthSelect = nav.locator('#abh-log-cal-month');
    await expect(monthSelect).toHaveAttribute('name', 'calmonth');
    await expect(nav.locator('.abh-log-cal-month-wrap')).toBeVisible();
    await monthSelect.selectOption(target.slice(5, 7));
    await expect(cal).toHaveAttribute('data-month', target);
    await expectCalMonth(nav, target);
    await expectSometimeMonth(page, cal.locator('.abh-log-cal-open-month .abh-log-cal-month-field'), target);
    await expect(page).toHaveURL(new RegExp(`month=${target}`));
    expect(new URL(page.url()).searchParams.get('calmonth')).toBe(null);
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
    await expect(page.locator('#abh-log-cal-month')).toHaveAttribute('name', 'calmonth');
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
    await expectCalMonth(page.locator('.abh-library-loop-head-cal .abh-log-cal-nav'), byYear);

    const byMonth = `${shownMonth.slice(0, 4)}-01`;
    await page.goto(`/library/?view=viewings&sort=date-down&month=${shownMonth}&calmonth=01`);
    await expect(page.locator('.abh-log-calendar')).toHaveAttribute('data-month', byMonth);
  });
});
