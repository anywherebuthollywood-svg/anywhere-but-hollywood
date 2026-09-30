const { test, expect } = require('@playwright/test');
const { expectSignedOut, mobileNav, openAdminMenu, openDrawer, tap } = require('./support/nav');
const { execFileSync } = require('node:child_process');

const PASSWORD = 'Local-playwright-1';
const ADMIN = 'abhplayadmin';

function wp(action) {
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
      '/www/kinsta/public/anywherebuthollywood/tests/support/admin.php',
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
  await page.goto('/login/');
  await page.locator('#user_login').fill(ADMIN, { force: true });
  await page.locator('#user_pass').fill(PASSWORD, { force: true });
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).not.toHaveURL(/\/login\/?/);
  await page.goto('/');
  if (await mobileNav(page)) {
    await openDrawer(page);
    await expect(page.locator('#iot-menu-left a[data-abh-admin="1"]')).toBeVisible();
    return;
  }
  await expect(page.getByRole('button', { name: 'Admin' })).toBeVisible();
}

test.describe('administrator', () => {
  test.describe.configure({ mode: 'serial' });
  test.setTimeout(60_000);

  test.beforeAll(() => {
    const result = wp('ensure');
    if (result.error) {
      throw new Error(result.error);
    }
  });

  test.afterAll(() => {
    wp('cleanup');
  });

  test('an admin sees ABH Shots, Users, Settings, and Sign Out', async ({ page }) => {
    await signIn(page);
    const menu = await openAdminMenu(page);
    await expect(menu.getByRole('link', { name: 'ABH Shots' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Users' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Settings' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Sign Out' })).toBeVisible();

    await menu.getByRole('link', { name: 'Users' }).click();
    await expect(page).toHaveURL(/\/wp-admin\/users\.php/);
    await expect(page.getByRole('heading', { name: 'Users', level: 1 })).toBeVisible();

    await page.goto('/');
    const settings = await openAdminMenu(page);
    await settings.getByRole('link', { name: 'Settings' }).click();
    await expect(page).toHaveURL(/page=abh/);
    await expect(page.getByRole('heading', { name: 'ABH', level: 1 })).toBeVisible();
    await expect(page.locator('.nav-tab-active')).toHaveText('Writeup drafts');

    await page.goto('/');
    const signOut = await openAdminMenu(page);
    await signOut.getByRole('link', { name: 'Sign Out' }).click();
    await expect(page).toHaveURL(/https:\/\/anywherebuthollywood\.local\/?$/);
    await expectSignedOut(page);
  });

  test('ABH Shots opens the scheduled movie list', async ({ page }) => {
    await signIn(page);
    const menu = await openAdminMenu(page);
    await menu.getByRole('link', { name: 'ABH Shots' }).click();
    await expect(page).toHaveURL(/post_type=movie/);
    await expect(page).toHaveURL(/abh_list=scheduled/);
    await expect(page.getByRole('heading', { name: 'ABH Shots', level: 1 })).toBeVisible();
    await expect(page.locator('ul.subsubsub a.current')).toContainText('Scheduled');
    await expect(page.locator('table.wp-list-table')).toBeVisible();
  });

  test('settings tabs open their own forms', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/options-general.php?page=abh-claude');
    await expect(page).toHaveURL(/page=abh/);
    await expect(page).toHaveURL(/tab=writeups/);
    await expect(page.getByRole('heading', { name: 'ABH', level: 1 })).toBeVisible();
    await expect(page.locator('.nav-tab-active')).toHaveText('Writeup drafts');
    await expect(page.getByLabel('Anthropic API key')).toBeVisible();

    const tabs = [
      ['Facebook writeups', 'facebook', 'Facebook Page ID'],
      ['Google sign-in', 'google', 'Client ID'],
      ['Analytics', 'analytics', 'Measurement ID'],
      ['Social', 'social', 'Enable public profiles and follow'],
    ];
    for (const [name, tab, field] of tabs) {
      await page.locator('.abh-settings-tabs').getByRole('link', { name, exact: true }).click();
      await expect(page).toHaveURL(new RegExp(`tab=${tab}`));
      await expect(page.locator('.nav-tab-active')).toHaveText(name);
      await expect(page.getByLabel(field)).toBeVisible();
    }
  });

  test('Quick Edit keeps a go-live time that is not the site clock', async ({ page }) => {
    const scheduled = wp('schedule-setup');
    if (scheduled.error) {
      throw new Error(scheduled.error);
    }

    await signIn(page);
    await page.goto(
      `/wp-admin/edit.php?post_type=movie&abh_list=scheduled&s=${encodeURIComponent(scheduled.title)}`
    );
    const row = page.locator(`#post-${scheduled.id}`);
    await expect(row).toBeVisible();
    await expect(row.locator('.abh-schedule-when')).toHaveText(scheduled.fromLabel);

    await row.hover();
    if (await mobileNav(page)) {
      await tap(row.locator('.toggle-row'));
    }
    await tap(row.locator('button.editinline'));
    const editor = page.locator(`#edit-${scheduled.id}`);
    await expect(editor).toBeVisible();
    const goLive = editor.locator('input[name="abh_writeup_hold_at"]');
    await expect(goLive).toBeVisible();
    await goLive.fill(scheduled.pinWhen);
    await editor.locator('button.save').click();

    await expect(page.locator(`#post-${scheduled.id}`)).toBeVisible();
    await expect(page.locator(`#post-${scheduled.id} .abh-schedule-when`)).toHaveText(scheduled.pinLabel);

    const saved = wp('schedule-check');
    if (saved.error) {
      throw new Error(saved.error);
    }
    expect(saved.when).toBe(scheduled.pinWhen);
    expect(saved.hold).toBe(scheduled.pinTs);
    expect(saved.fbWhen).toBe(scheduled.pinWhen);
  });

  test('go-live replaces a leftover future homepage stamp', () => {
    const result = wp('go-live-stamp');
    if (result.error) {
      throw new Error(result.error);
    }
    expect(result.afterDate).toBe(result.today);
    expect(result.beforeDate).not.toBe(result.today);
  });

  test('compose opens and manual entry stays on the page', async ({ page }) => {
    await signIn(page);
    await page.goto('/wp-admin/options-general.php?page=abh&tab=writeups');
    await page.locator('.wrap a.button', { hasText: 'Compose' }).click();
    await expect(page).toHaveURL(/page=abh-compose-writeup/);
    await expect(page.getByRole('heading', { name: 'Compose', level: 1 })).toBeVisible();
    await expect(page.getByRole('radio', { name: 'From TMDB' })).toBeChecked();

    await page.getByRole('radio', { name: 'Manual Entry' }).click();
    await expect(page.locator('.abh-compose-wrap')).toHaveClass(/is-manual-entry/);
    await expect(page.locator('.abh-write-one-manual-copy')).toContainText('Nothing here is sent to Claude.');
    await expect(page.locator('#abh_tmdb_query')).toBeHidden();
    await expect(page.getByLabel('Title')).toBeVisible();
  });
});
