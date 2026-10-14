const { test, expect } = require('@playwright/test');
const { waitForMail } = require('./support/mail');
const { execFileSync } = require('node:child_process');
const { PASSWORD, dismissAdminEmailConfirm, signIn: signInAs } = require('./support/nav');

const ADMIN = 'abhplayadmin';

function wp(action, file = 'digest.php') {
  const output = execFileSync(
    'docker',
    [
      'exec',
      '-e',
      `ABH_TEST_ACTION=${action}`,
      'devkinsta_fpm',
      'wp',
      '--allow-root',
      '--path=/www/kinsta/public/anywherebuthollywood',
      'eval-file',
      `/www/kinsta/public/anywherebuthollywood/tests/support/${file}`,
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function signIn(page) {
  const admin = wp('ensure', 'admin.php');
  if (admin.error) {
    throw new Error(admin.error);
  }
  await signInAs(page, ADMIN, PASSWORD, { clearCookies: true });
  await dismissAdminEmailConfirm(page);
  await page.waitForLoadState('domcontentloaded');
}

test.describe('weekly digest', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(90_000);

  test.beforeAll(() => {
    // Compose seeds its own landing rows; the cleanup here removes them.
    wp('cleanup');
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('it names the top five and hands every film the Page sentence', () => {
    const check = wp('compose');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.has_work).toBe(true);
    expect(check.items.length).toBeGreaterThanOrEqual(4);
    expect(check.items.length).toBeLessThanOrEqual(check.limit);

    // Ranking comes from the counter: the seeded films keep their order
    // relative to each other, which is all the harness can promise on a
    // database other specs also write to.
    const order = check.ids.filter((id) => check.seeded_ids.includes(id));
    expect(order.length).toBeGreaterThanOrEqual(4);
    expect(order).toEqual(check.seeded_ids.slice(0, order.length));

    for (const item of check.items) {
      // The same sentence the Page posts, character for character.
      expect(item.offer).toBe(item.page_offer);
      expect(item.offer).toBe(
        item.has_trailer
          ? 'Trailer, viewing options, and personal watchlist'
          : 'Viewing options and personal watchlist'
      );
      expect(item.title.length).toBeGreaterThan(0);
      expect(item.label.startsWith(item.title)).toBe(true);
      expect(item.host).toBe('anywherebuthollywood.com');
      expect(item.path).toBe(item.permalink);
      expect(item.utm).toEqual({
        utm_source: 'email',
        utm_medium: 'email',
        utm_campaign: 'weekly_digest',
        utm_content: 'digest',
      });
      expect(item.poster.startsWith('http')).toBe(true);
      expect(item.excerpt).not.toContain('<');
    }

    expect(check.heading).toContain("This week's top five");
    expect(check.subject).toBe(`[Anywhere But Hollywood] ${check.heading}`);
    expect(check.html_has).toEqual({
      brand: true,
      table: true,
      heading: true,
      label: true,
      sentence: true,
      no_script: true,
      no_style: true,
    });
  });

  test('the window is the week that closed the day before the send', () => {
    const win = wp('window');
    expect(win.send_day.startsWith('Wed')).toBe(true);
    expect(win.send_start_dow).toBe('Wed');
    expect(win.send_end_dow).toBe('Tue');
    expect(win.days_covered).toBe(7);
    // The send happens after the window has ended, never inside it.
    expect(win.send_after_end).toBeGreaterThan(0);
    expect(win.send_label).toMatch(/^\d{1,2} [A-Z][a-z]{2} to \d{1,2} [A-Z][a-z]{2} \d{4}$/);
    expect(win.month_year_label).toMatch(/^\d{1,2} [A-Z][a-z]{2} \d{4} to \d{1,2} [A-Z][a-z]{2} \d{4}$/);
    expect(win.month_year_label).toContain('2025');
    expect(win.month_year_label).toContain('2026');

    // The week the first digest reported: 30 Sep to 6 Oct, sent 7 Oct.
    expect(win.observed_start).toBe('2026-09-30');
    expect(win.observed_end).toBe('2026-10-06');
    expect(win.observed_label).toBe('30 Sep to 6 Oct 2026');
  });

  test('the weekly event follows the switch and lands on Wednesday 14:00', () => {
    const schedule = wp('schedule');
    expect(schedule.next_run_dow).toBe('Wed');
    expect(schedule.next_run_hour).toBe('14');
    expect(schedule.off_clears).toBe(true);
    expect(schedule.on_schedules).toBe(true);
    expect(schedule.scheduled_dow).toBe('Wed');
    expect(schedule.scheduled_hour).toBe('14');
    expect(schedule.restored_off).toBe(true);
  });

  test('it is emailed to the site admin when it runs', async () => {
    const sent = wp('send');
    if (sent.error) {
      throw new Error(sent.error);
    }
    expect(sent.sent).toBe(true);
    expect(sent.to).toBeTruthy();
    expect(sent.ids.length).toBeGreaterThanOrEqual(4);
    expect(sent.subject).toContain('top five');

    // Body assertions still need the catcher, whose delivery is batched locally.
    const arrived = await waitForMail(
      (body) => body.includes('top five') && sent.labels.some((label) => body.includes(label)),
      { attempts: 40, delayMs: 1500 }
    );
    expect(arrived).toBe(true);

    const last = wp('last-run');
    expect(last.last.subject).toBe(sent.subject);
    expect(last.last.sent).toBe(true);
  });

  test('the settings tab carries the switch, the category and the address', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/options-general.php?page=abh&tab=digest');

    await expect(page.locator('.nav-tab-active')).toHaveText('Weekly Digest');
    await expect(page.getByRole('checkbox', { name: 'Send the digest every Wednesday' })).toBeVisible();
    await expect(page.getByLabel('Category')).toBeVisible();
    await expect(page.getByLabel('Send to')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Send now' })).toBeVisible();

    // The preview is the same card the mail carries, from the same builder.
    const [preview] = await Promise.all([
      page.waitForEvent('popup'),
      page.getByRole('link', { name: 'Preview' }).click(),
    ]);
    await preview.waitForLoadState('domcontentloaded');
    const card = await preview.content();
    expect(card).toContain('ANYWHERE BUT HOLLYWOOD');
    expect(card).toContain("This week's top five");
    expect(card).toContain('utm_campaign=weekly_digest');
  });

  test('the switch saves and clears the event again', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/options-general.php?page=abh&tab=digest');

    const box = page.getByRole('checkbox', { name: 'Send the digest every Wednesday' });
    await expect(box).not.toBeChecked();

    await box.check();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.locator('.updated')).toContainText('Saved.');
    await expect(page).toHaveURL(/tab=digest/);
    await expect(page.locator('.nav-tab-active')).toHaveText('Weekly Digest');
    await expect(page.getByRole('checkbox', { name: 'Send the digest every Wednesday' })).toBeChecked();
    // Saving while the switch is on leaves a scheduled run behind.
    await expect(page.locator('.description').last()).toContainText(/Next run: (Wed|\d)/);

    await page.getByRole('checkbox', { name: 'Send the digest every Wednesday' }).uncheck();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.locator('.updated')).toContainText('Saved.');
    await expect(page.getByRole('checkbox', { name: 'Send the digest every Wednesday' })).not.toBeChecked();
    // Clearing the switch takes the event with it.
    await expect(page.locator('.description').last()).toContainText('Next run: not scheduled');
  });
});