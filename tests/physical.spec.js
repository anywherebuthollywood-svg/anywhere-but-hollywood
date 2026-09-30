const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');

const PASSWORD = 'Local-playwright-1';
const ADMIN = 'abhplayadmin';

function wp(action, file = 'physical.php') {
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

function onWpAdminDashboard(href) {
  try {
    const path = new URL(href).pathname.replace(/\/+$/, '');
    return path === '/wp-admin' || path === '/wp-admin/index.php';
  } catch (err) {
    return false;
  }
}

async function signIn(page) {
  await page.goto('/login/');
  await page.locator('#user_login').fill(ADMIN, { force: true });
  await page.locator('#user_pass').fill(PASSWORD, { force: true });
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForURL((url) => {
    const href = url.toString();
    return href.includes('confirm_admin_email') || !href.includes('/login');
  });
  if (page.url().includes('confirm_admin_email')) {
    await page.getByRole('link', { name: 'Remind me later' }).click();
    await page.waitForURL((url) => !url.toString().includes('/login'));
  }
  await expect(page).not.toHaveURL(/\/login\/?/);
  await page.waitForLoadState('domcontentloaded');
}

async function openWpAdmin(page, path = '/wp-admin/') {
  await signIn(page);
  const wantDashboard = path === '/wp-admin/' || path === '/wp-admin';
  if (wantDashboard && onWpAdminDashboard(page.url())) {
    return;
  }
  await page.goto(path, { waitUntil: 'domcontentloaded' });
}

async function mailhogBodies() {
  const response = await fetch('http://127.0.0.1:15400/api/v2/messages');
  const data = await response.json();
  return (data.items || []).map((item) => item.Content?.Body || '');
}

test.describe('physical media refresh', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

  test.beforeAll(() => {
    const admin = wp('ensure', 'admin.php');
    if (admin.error) {
      throw new Error(admin.error);
    }
    wp('snapshot');
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('is scheduled, skips removed catalog hits, and prunes filled movies', () => {
    const check = wp('guards');
    expect(check.enabled).toBe(true);
    expect(check.scheduled).toBe(true);
    expect(check.count).toBeGreaterThan(0);
    expect(check.all_imdb).toBe(true);
    expect(check.rejects_catalog).toBe(true);
    expect(check.with).toBeGreaterThan(0);
    expect(check.without).toBeGreaterThan(0);
    expect(check.pruned_kept_empty).toBe(true);
    expect(check.pruned_dropped_listed).toBe(true);
  });

  test('daily cron does not spend lookup quota off Live', () => {
    const check = wp('cron-local');
    expect(check.env).toBe('local');
    expect(check.queue_same).toBe(true);
    expect(check.stamps_same).toBe(true);
    expect(check.due).toBeGreaterThan(0);
  });

  test('refresh leaves member and staff-edited editions alone', () => {
    const check = wp('owned');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.member_id).toBeGreaterThan(0);
    expect(check.skip_member).toBe(true);
    expect(check.skip_staff).toBe(true);
  });

  test('empty listing digest is emailed to the site admin', async () => {
    const sent = wp('mail');
    if (sent.error) {
      throw new Error(sent.error);
    }
    expect(sent.sent).toBe(true);
    let found = false;
    for (let attempt = 0; attempt < 12; attempt += 1) {
      const bodies = await mailhogBodies();
      if (bodies.some((body) => body.includes('UPCMDB did not find') && (body.includes(sent.label) || body.includes(`post=${sent.id}`)))) {
        found = true;
        break;
      }
      await new Promise((resolve) => setTimeout(resolve, 300));
    }
    expect(found).toBe(true);
  });

  test('an admin can dismiss an empty listing notice', async ({ page }) => {
    const notice = wp('setup-notice');
    if (notice.error) {
      throw new Error(notice.error);
    }
    await openWpAdmin(page);
    const box = page.locator('.notice.notice-warning', { hasText: 'UPCMDB found no disc editions' });
    await expect(box).toBeVisible();
    await expect(box).toContainText(notice.label);
    await expect(box).toContainText('Daily lookup does not ask Claude');
    await box.getByRole('link', { name: 'Dismiss', exact: true }).click();
    await expect(page.locator('.notice.notice-warning', { hasText: notice.label })).toHaveCount(0);
  });

  test('writeup draft settings list films without discs', async ({ page }) => {
    const list = wp('empty-listing');
    expect(list.total).toBeGreaterThan(0);
    expect(list.open_capped).toBe(true);
    expect(list.open_empty).toBe(true);
    expect(list.open_unscanned).toBe(true);
    expect(list.more_empty).toBe(true);
    expect(list.open_count + list.more_count).toBe(list.total);

    await openWpAdmin(page, '/wp-admin/options-general.php?page=abh-claude');
    await expect(page.getByText('Physical listing refresh')).toBeVisible();
    await expect(page.getByLabel('Once a day, look up new disc editions from UPCMDB')).toBeChecked();
    await expect(page.getByText('you get an admin notice and email instead of a Claude search')).toBeVisible();
    const box = page.locator('.abh-physical-empty-list');
    await expect(box.getByText(list.total_label, { exact: true })).toBeVisible();
    if (list.open_first) {
      await expect(box.locator('.abh-physical-empty-open').getByRole('link', { name: list.open_first, exact: true })).toBeVisible();
    }
    if (list.more_count > 0) {
      await expect(box.getByText(list.more_summary, { exact: true })).toBeVisible();
      const hidden = box.locator('.abh-physical-empty-more').getByRole('link', { name: list.more_first, exact: true });
      await expect(hidden).toBeHidden();
      await box.locator('.abh-physical-empty-more summary').click();
      await expect(hidden).toBeVisible();
    }
  });

  test('search quota raises an admin notice and email without a live lookup', async ({ page }) => {
    const quota = wp('quota-setup');
    expect(quota.ignored).toBe(true);
    expect(quota.mailed).toBe(true);
    expect(quota.same_alert).toBe(true);
    expect(quota.stored).toBe(true);
    expect(quota.source).toBe('UPCMDB');
    expect(quota.message).toContain('monthly request limit');

    let found = false;
    for (let attempt = 0; attempt < 12; attempt += 1) {
      const bodies = await mailhogBodies();
      if (bodies.some((body) => body.includes('daily physical media lookup stopped') && body.includes(quota.message))) {
        found = true;
        break;
      }
      await new Promise((resolve) => setTimeout(resolve, 300));
    }
    expect(found).toBe(true);

    await openWpAdmin(page);
    const box = page.locator('.notice.notice-error', { hasText: 'monthly request limit' });
    await expect(box).toBeVisible();
    await expect(box).toContainText('daily physical media lookup stopped');
    await box.getByRole('link', { name: 'Dismiss' }).click();
    await expect(page.locator('.notice.notice-error', { hasText: 'monthly request limit' })).toHaveCount(0);
    expect(wp('quota-check').cleared).toBe(true);
  });
});
