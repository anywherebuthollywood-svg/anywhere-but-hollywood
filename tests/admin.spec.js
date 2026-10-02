const { test, expect } = require('@playwright/test');
const { expectNoStaffEditLinks, expectSignedOut, mobileNav, openAdminMenu, openDrawer, openFirstWriteup, tap } = require('./support/nav');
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
  await page.context().clearCookies();
  await page.goto('/login/');
  await page.locator('#user_login').fill(ADMIN, { force: true });
  await page.locator('#user_pass').fill(PASSWORD, { force: true });
  await page.getByRole('button', { name: 'Sign in' }).click();
  try {
    await page.waitForURL((url) => {
      const href = url.toString();
      return href.includes('confirm_admin_email') || !href.includes('/login');
    }, { timeout: 20_000 });
  } catch (err) {
    const loginError = page.locator('#login_error');
    if (await loginError.count()) {
      throw new Error(await loginError.innerText());
    }
    throw err;
  }
  if (page.url().includes('confirm_admin_email')) {
    await page.getByRole('link', { name: 'Remind me later' }).click();
    await page.waitForURL((url) => !url.toString().includes('/login'));
  }
  await expect(page).not.toHaveURL(/\/login\/?/);
  await page.goto('/');
  if (await mobileNav(page)) {
    await openDrawer(page);
    await expect(page.locator('#iot-menu-left a[data-abh-admin="1"]')).toBeVisible();
    return;
  }
  await expect(page.getByRole('button', { name: 'Admin' })).toBeVisible();
}

test.describe('administrator', { tag: '@local' }, () => {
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

  test('an admin sees Shots, Users, Settings, and Sign Out', async ({ page }) => {
    await signIn(page);
    const menu = await openAdminMenu(page);
    await expectNoStaffEditLinks(menu);
    await expect(menu.getByRole('link', { name: 'Shots', exact: true })).toBeVisible();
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

  test('a writeup page offers Edit writeup under Admin', async ({ page }) => {
    await signIn(page);
    await openFirstWriteup(page);
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit writeup', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit Movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit page' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /page=abh-compose-writeup/);
    await expect(edit).toHaveAttribute('href', /[?&]movie=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/page=abh-compose-writeup/);
    await expect(page).toHaveURL(/[?&]movie=\d+/);
  });

  test('a category archive has no contextual edit link', async ({ page }) => {
    await signIn(page);
    await page.goto('/movies/cult/');
    await expect(page).toHaveURL(/\/movies\/cult\/?$/);
    await expect(page).toHaveTitle(/cult/i);
    const menu = await openAdminMenu(page);
    await expectNoStaffEditLinks(menu);
  });

  test('a catalog page offers Edit Movie under Admin', async ({ page }) => {
    const catalog = wp('catalog-url');
    if (catalog.error) {
      throw new Error(catalog.error);
    }
    test.skip(!catalog.url, 'no catalog movie page is available');
    await signIn(page);
    await page.goto(catalog.url);
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit Movie', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit page' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /page=abh-compose-writeup/);
    await expect(edit).toHaveAttribute('href', /[?&]movie=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/page=abh-compose-writeup/);
    await expect(page).toHaveURL(/[?&]movie=\d+/);
  });

  test('a site page offers Edit page under Admin', async ({ page }) => {
    await signIn(page);
    await page.goto('/about/');
    await expect(page.getByRole('heading', { name: 'About', level: 1 })).toBeVisible();
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit page', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit Movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /post\.php\?post=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/post\.php\?post=\d+/);
    await expect(page).toHaveURL(/action=edit/);
  });

  test('the library page offers Edit page under Admin', async ({ page }) => {
    await signIn(page);
    await page.goto('/library/');
    await expect(page).toHaveURL(/\/library\/?$/);
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit page', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit Movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit post' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /post\.php\?post=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/post\.php\?post=\d+/);
    await expect(page).toHaveURL(/action=edit/);
  });

  test('a blog post offers Edit post under Admin', async ({ page }) => {
    await signIn(page);
    await page.goto('/blog/');
    const cards = page.locator('#primary article.abh-blog-card');
    await expect(cards.first()).toBeVisible();
    await cards.first().locator('h2 a').click();
    await expect(page.locator('h1.entry-title')).toBeVisible();
    await expect(page.locator('h1.entry-title')).not.toHaveText('Blog');
    const menu = await openAdminMenu(page);
    const edit = menu.getByRole('link', { name: 'Edit post', exact: true });
    await expect(edit).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Edit writeup' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit Movie' })).toHaveCount(0);
    await expect(menu.getByRole('link', { name: 'Edit page' })).toHaveCount(0);
    await expect(edit).toHaveAttribute('href', /post\.php\?post=\d+/);
    await edit.click();
    await expect(page).toHaveURL(/post\.php\?post=\d+/);
    await expect(page).toHaveURL(/action=edit/);
  });

  test('Shots opens the scheduled movie list', async ({ page }) => {
    await signIn(page);
    const menu = await openAdminMenu(page);
    await menu.getByRole('link', { name: 'Shots', exact: true }).click();
    await expect(page).toHaveURL(/post_type=movie/);
    await expect(page).toHaveURL(/abh_list=scheduled/);
    await expect(page.getByRole('heading', { name: 'Shots', exact: true, level: 1 })).toBeVisible();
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

  test('homepage uses today when go-live leaves a leftover future stamp', async ({ page }) => {
    const setup = wp('go-live-stamp-setup');
    if (setup.error) {
      throw new Error(setup.error);
    }
    expect(setup.beforeDate).not.toBe(setup.today);

    try {
      await page.goto('/');
      const card = page.locator('#primary article.type-movie').filter({ hasText: setup.title });
      await expect(card.locator('h2.entry-title')).toHaveText(setup.title);
      await expect(card.locator('.entry-meta')).toHaveText(setup.beforeDate);

      const live = wp('go-live-stamp-run');
      if (live.error) {
        throw new Error(live.error);
      }
      expect(live.afterDate).toBe(setup.today);

      await page.goto('/');
      const updated = page.locator('#primary article.type-movie').filter({ hasText: setup.title });
      await expect(updated.locator('h2.entry-title')).toHaveText(setup.title);
      await expect(updated.locator('.entry-meta')).toHaveText(setup.today);
    } finally {
      wp('go-live-stamp-cleanup');
    }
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

  test('Users lists Date joined, Confirmed, Library, and Pages created', async ({ page }) => {
    await signIn(page);
    await page.goto(`/wp-admin/users.php?s=${encodeURIComponent(ADMIN)}`);
    await expect(page.locator('#abh_joined')).toContainText('Date joined');
    await expect(page.locator('#abh_confirmed')).toContainText('Confirmed');
    await expect(page.locator('#abh_library')).toContainText('Library');
    await expect(page.locator('#abh_pages_created')).toContainText('Pages created');
    const row = page.locator('#the-list tr').filter({ hasText: ADMIN });
    if (await mobileNav(page)) {
      await tap(row.locator('.toggle-row'));
    }
    await expect(row.locator('.column-abh_joined')).toBeVisible();
    await expect(row.locator('.column-abh_confirmed')).toContainText('Yes');
    await expect(row.locator('.column-abh_library')).toHaveText('0');
    await expect(row.locator('.column-abh_pages_created')).toHaveText('0');
  });

  test('the next free compose slot is a 9:00 or 3:00 pattern time', () => {
    const check = wp('pattern-slot');
    if (check.error) {
      throw new Error(check.error);
    }
    expect(check.clocks).toEqual(expect.arrayContaining(['09:00', '15:00']));
    expect(check.first).toMatch(/T(09|15):00$/);
    expect(check.second).toMatch(/T(09|15):00$/);
    expect(check.second).not.toBe(check.first);
    expect(check.second > check.first).toBe(true);
    const firstClock = check.first.slice(-5);
    const secondClock = check.second.slice(-5);
    expect(check.clocks).toContain(firstClock);
    expect(check.clocks).toContain(secondClock);
  });
});
