const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { signIn, tap } = require('./support/nav');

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
  const add = page.getByRole('button', { name: 'Add to Library' });
  if (await add.count()) {
    await add.click();
  } else {
    await page.getByRole('button', { name: 'Edit Watchlog' }).click();
  }
  const modal = page.locator('#abh-library-journal-modal');
  await expect(modal).toBeVisible();
  return modal;
}

async function saveJournal(page, modal) {
  await modal.locator('button[type="submit"]').click();
  await expect(modal).toBeHidden({ timeout: 15_000 });
}

async function checkWatched(modal) {
  await modal.locator('label.abh-library-watched').click();
}

async function setViewingParts(row, { year = '', month = '', day = '', format = '' } = {}) {
  const yearEl = row.locator('.abh-library-viewing-year');
  const monthEl = row.locator('.abh-library-viewing-month');
  const dayEl = row.locator('.abh-library-viewing-day');
  await yearEl.selectOption(year);
  if (year) {
    await expect(monthEl).toBeEnabled();
    await monthEl.selectOption(month);
  }
  if (year && month) {
    await expect(dayEl).toBeEnabled();
    if (day) {
      await dayEl.selectOption(day);
    }
  }
  if (format) {
    await row.locator('select.abh-library-viewing-format-input').selectOption(format);
  }
}

async function openCalendar(page) {
  await page.goto('/library/?view=viewings');
  const cal = page.locator('.abh-log-calendar');
  await expect(cal).toBeVisible();
  return cal;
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
    const nowMonth = await cal.getAttribute('data-now');
    const today = await cal.getAttribute('data-today');
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(cal.locator('.abh-log-cal-month')).toHaveText(monthName(nowMonth));
    await expect(cal.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
    await expect(cal.locator(`.abh-log-cal-day[data-date="${today}"]`)).toHaveClass(/is-today/);
    await expect(cal.locator('.abh-log-cal-today')).toHaveClass(/is-current/);
  });

  test('rapid month clicks stay in the client and Today snaps back', async ({ page }) => {
    await signIn(page, MEMBER);
    const cal = await openCalendar(page);
    const nowMonth = await cal.getAttribute('data-now');
    const prev = cal.locator('.abh-log-cal-prev');
    await prev.click();
    await prev.click();
    await prev.click();
    const landed = shiftMonth(nowMonth, -3);
    await expect(cal).toHaveAttribute('data-month', landed);
    await expect(cal.locator('.abh-log-cal-month')).toHaveText(monthName(landed));
    await expect(page).toHaveURL(new RegExp(`month=${landed}`));
    await expect(cal.locator('.abh-log-cal-next')).not.toHaveClass(/is-disabled/);
    await expect(cal.locator('.abh-log-cal-today')).not.toHaveClass(/is-current/);

    await cal.locator('.abh-log-cal-today').click();
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await expect(cal.locator('.abh-log-cal-next')).toHaveClass(/is-disabled/);
  });

  test('a dated viewing lands on its day and opens the journal', async ({ page }) => {
    await signIn(page, MEMBER);
    const title = await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);
    await tap(modal.locator('.abh-library-viewing').first().getByRole('button', { name: 'Today' }));
    await saveJournal(page, modal);
    await expect(page.getByRole('link', { name: 'View Library Entry' })).toBeVisible();

    const cal = await openCalendar(page);
    const today = await cal.getAttribute('data-today');
    const cell = cal.locator(`.abh-log-cal-day[data-date="${today}"]`);
    await expect(cell).toHaveClass(/is-filled/);
    await expect(cell.locator('.abh-log-cal-item')).toContainText(title);
    await cell.locator('.abh-log-cal-item').click();
    await expect(page).toHaveURL(/\/library\/entry\/\d+\/?$/);
    await expect(page.locator('#primary')).toContainText(title);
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
    const first = modal.locator('.abh-library-viewing').first();
    await setViewingParts(first, { year, month });

    await modal.getByRole('button', { name: 'Add viewing' }).click();
    await setViewingParts(modal.locator('.abh-library-viewing').nth(1), { year });

    await modal.getByRole('button', { name: 'Add viewing' }).click();
    const undated = modal.locator('.abh-library-viewing').nth(2);
    await setViewingParts(undated, {});
    await undated.locator('.abh-library-viewing-note-input').fill('No date');
    // The NOTE heading is gone for good: the placeholder names the field, so the
    // accessible name has to come from the input itself.
    await expect(undated.locator('.abh-library-viewing-note-label')).toHaveCount(0);
    await expect(undated.getByLabel('Viewing note')).toHaveCount(1);

    await saveJournal(page, modal);
    await expect(page.getByRole('link', { name: 'View Library Entry' })).toBeVisible();

    const cal = await openCalendar(page);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"]')).toContainText('Sometime this month');
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="month"] .abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"]')).toContainText(`Sometime in ${year}`);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="year"] .abh-log-cal-item')).toContainText(title);
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"]')).toContainText('No watch date');
    await expect(cal.locator('.abh-log-cal-bucket[data-kind="undated"] .abh-log-cal-item')).toContainText(title);
  });

  test('the journal drops its Date, Format, and Rating headers for one Watchlog', async ({ page }) => {
    await signIn(page, MEMBER);
    await openWriteup(page, 0);
    const modal = await openJournal(page);
    await checkWatched(modal);

    await expect(modal.locator('.abh-library-viewings-head')).toHaveCount(0);

    // The fields keep their own names for assistive tech, but the headers that
    // sat above them are gone.
    const row = modal.locator('.abh-library-viewing').first();
    await expect(row.locator('.abh-library-viewing-format-label')).toHaveCount(0);
    await expect(row.locator('.abh-library-viewing-date-label')).toHaveText('Today');
    await expect(row.getByRole('group', { name: 'Date' })).toHaveCount(1);
    await expect(row.getByRole('combobox', { name: 'Format' })).toHaveCount(1);

    // Today rides the date row instead of taking a row of its own.
    const today = await row.getByRole('button', { name: 'Today' }).boundingBox();
    const dates = await row.locator('.abh-library-viewing-date-input').boundingBox();
    const shared = Math.min(today.y + today.height, dates.y + dates.height) - Math.max(today.y, dates.y);
    expect(shared).toBeGreaterThan(today.height / 2);

    // The stars speak for themselves now.
    await expect(modal.locator('.abh-library-rating legend')).toHaveCount(0);
    const rating = modal.getByRole('radiogroup', { name: 'Rating' });
    await expect(rating).toBeVisible();

    // A blank rating centres on the card rather than hugging the left edge.
    const field = await modal.locator('.abh-library-rating').boundingBox();
    const stars = await modal.locator('.abh-library-stars').boundingBox();
    expect(Math.abs(field.x + field.width / 2 - (stars.x + stars.width / 2))).toBeLessThan(8);
  });

  test('search hits jump the calendar to that viewing month', async ({ page }) => {
    await signIn(page, MEMBER);
    const probe = await openCalendar(page);
    const nowMonth = await probe.getAttribute('data-now');
    const pastYear = String(parseInt(nowMonth.slice(0, 4), 10) - 1);
    const past = `${pastYear}-06`;
    const title = await openWriteup(page, 1);
    const modal = await openJournal(page);
    await checkWatched(modal);
    await setViewingParts(modal.locator('.abh-library-viewing').first(), {
      year: pastYear,
      month: '06',
      day: '12',
      format: 'DVD',
    });
    await saveJournal(page, modal);

    const cal = await openCalendar(page);
    await page.locator('#library-search').fill(title);
    await page.locator('#library-search-form').getByRole('button', { name: 'Search' }).click();
    await expect(page.locator('.abh-log-cal-hits')).toContainText(title);
    await page.locator('a.abh-log-cal-hit-date').click();
    await expect(cal).toHaveAttribute('data-month', past);
    await expect(cal.locator('.abh-log-cal-day[data-date="' + past + '-12"] .abh-log-cal-item')).toContainText(title);
    await cal.locator('.abh-log-cal-today').click();
    await expect(cal).toHaveAttribute('data-month', nowMonth);
    await cal.locator('#abh-log-cal-year').selectOption(pastYear);
    const byYear = `${pastYear}-${nowMonth.slice(5, 7)}`;
    await expect(cal).toHaveAttribute('data-month', byYear);
    await expect(cal.locator('.abh-log-cal-month')).toHaveText(monthName(byYear));
  });
});
