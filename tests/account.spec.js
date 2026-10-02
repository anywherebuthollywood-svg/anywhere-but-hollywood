const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectSignedIn, openFirstWriteup, signOut } = require('./support/nav');

const PASSWORD = 'Local-playwright-1';
const VERIFIED = 'abhplayok';
const UNVERIFIED = 'abhplayhold';
const REGISTER = 'abhplayreg';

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
      '/www/kinsta/public/anywherebuthollywood/tests/support/accounts.php',
    ],
    { encoding: 'utf8' }
  );
  const line = output.split('\n').find((row) => row.startsWith('ABH_JSON:'));
  if (!line) {
    throw new Error(output);
  }
  return JSON.parse(line.slice('ABH_JSON:'.length));
}

async function mailItems(email) {
  const items = [];
  for (let start = 0; start < 500; start += 50) {
    const response = await fetch(
      `http://127.0.0.1:15400/api/v2/search?kind=containing&query=${encodeURIComponent(email)}&start=${start}&limit=50`
    );
    const data = await response.json();
    const batch = data.items || [];
    items.push(...batch);
    if (batch.length < 50 || items.length >= (data.total || 0)) {
      break;
    }
  }
  return items;
}

function confirmUrl(body) {
  const match = String(body || '').match(/https?:\/\/\S*abh_confirm=1\S*/);
  return match ? match[0].replace(/&amp;/g, '&') : '';
}

async function confirmLink(email, seenIds) {
  for (let attempt = 0; attempt < 40; attempt += 1) {
    const items = (await mailItems(email))
      .filter((item) => !seenIds.has(item.ID))
      .sort((a, b) => new Date(b.Created) - new Date(a.Created));
    const link = items.map((item) => confirmUrl(item.Content?.Body)).find(Boolean);
    if (link) {
      return link;
    }
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
  throw new Error(`No confirmation link for ${email}`);
}

test.describe('account', () => {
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

  test('a wrong password stays on the login page', async ({ page }) => {
    await page.goto('/login/');
    await page.locator('#user_login').fill(VERIFIED, { force: true });
    await page.locator('#user_pass').fill('not-the-password', { force: true });
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/login\/?/);
    await expect(page.locator('#login_error')).toBeVisible();
  });

  test('an unconfirmed account can sign in but cannot comment', async ({ page }) => {
    await page.goto('/login/');
    await page.locator('#user_login').fill(UNVERIFIED, { force: true });
    await page.locator('#user_pass').fill(PASSWORD, { force: true });
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expectSignedIn(page);

    await page.goto('/');
    await page.locator('#primary article.type-movie h2.entry-title').first().click();
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    await expect(page.locator('.abh-comment-verify')).toContainText('Confirm your email to join the discussion');
    await expect(page.locator('#comment')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'I watched this' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Add to Library' })).toBeVisible();
    await signOut(page);
  });

  test('a guest rating is saved when an existing account signs in', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await openFirstWriteup(page);
    const movieUrl = page.url();
    await page.getByRole('radio', { name: '4 stars' }).click();
    await expect(page.locator('.abh-guest-keep')).toBeVisible();

    await page.goto('/login/?redirect_to=' + encodeURIComponent(movieUrl));
    await page.locator('#user_login').fill(VERIFIED, { force: true });
    await page.locator('#user_pass').fill(PASSWORD, { force: true });
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expect(page.getByRole('link', { name: 'View Library Entry' })).toBeVisible({ timeout: 20_000 });
    await page.getByRole('link', { name: 'View Library Entry' }).click();
    await expect(page.locator('.movie-rating [role="img"]')).toHaveAttribute('aria-label', /Rated 4\.0 out of 5/);
    await signOut(page);
  });

  test('registration keeps a guest rating, signs in, and comments after email confirm', async ({ page }) => {
    wp('forget-register');
    const seenIds = new Set((await mailItems(`${REGISTER}@example.com`)).map((item) => item.ID));
    await openFirstWriteup(page);
    await page.getByRole('radio', { name: '4 stars' }).click();
    await page.getByRole('button', { name: 'Create a free account' }).click();
    const prompt = page.locator('#abh-login-prompt');
    await expect(prompt).toBeVisible();
    await expect(prompt).toContainText('Keep your log');
    await prompt.getByRole('link', { name: 'Join free' }).click();
    await expect(page).toHaveURL(/\/register\/?/);

    await page.locator('#abh-user-login').fill(REGISTER);
    await page.locator('#abh-user-email').fill(`${REGISTER}@example.com`);
    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill('Different-1');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page.locator('.abh-register-errors')).toContainText('Passwords do not match.');

    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).not.toHaveURL(/\/register\/?/);
    await expect(page.getByRole('link', { name: 'View Library Entry' })).toBeVisible({ timeout: 20_000 });
    await expectSignedIn(page);
    await expect(page.getByRole('button', { name: 'I watched this' })).toHaveCount(0);

    const link = await confirmLink(`${REGISTER}@example.com`, seenIds);
    await page.goto(link);
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expectSignedIn(page);
    if (!/\/movie\/[^/]+\/?$/.test(new URL(page.url()).pathname)) {
      await openFirstWriteup(page);
    }
    await expect(page.locator('#comment')).toBeVisible();
    await expect(page.locator('.abh-comment-verify')).toHaveCount(0);
  });

  test('signing in from login lands on the homepage', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await page.context().clearCookies();
    await page.goto('/');
    await page.goto('/login/');
    await page.locator('#user_login').fill(VERIFIED, { force: true });
    await page.locator('#user_pass').fill(PASSWORD, { force: true });
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expect(page).not.toHaveURL(/wp-admin/);
    await expect(page).not.toHaveURL(/\/library\/?$/);
    await expect(page).toHaveURL(/https:\/\/anywherebuthollywood\.local\/?$/);
    await expectSignedIn(page);
    await signOut(page);
  });

  test('signing in after a movie page returns to that movie', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await page.context().clearCookies();
    await openFirstWriteup(page);
    const moviePath = new URL(page.url()).pathname.replace(/\/?$/, '/');
    await page.goto('/login/');
    await page.locator('#user_login').fill(VERIFIED, { force: true });
    await page.locator('#user_pass').fill(PASSWORD, { force: true });
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expect(page).toHaveURL(new RegExp(`${moviePath.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}?$`));
    await expectSignedIn(page);
    await signOut(page);
  });
});
