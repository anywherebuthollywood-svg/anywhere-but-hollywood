const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectSignedIn } = require('./support/nav');

const PASSWORD = 'Local-playwright-1';
const VERIFIED = 'abhplayok';
const UNVERIFIED = 'abhplayhold';
const REGISTER = 'abhplayreg';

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
  const response = await fetch(
    `http://127.0.0.1:15400/api/v2/search?kind=containing&query=${encodeURIComponent(email)}`
  );
  const data = await response.json();
  return data.items || [];
}

function confirmUrl(body) {
  const match = String(body || '').match(/https?:\/\/\S*abh_confirm=1\S*/);
  return match ? match[0].replace(/&amp;/g, '&') : '';
}

async function confirmLink(email, seenIds) {
  for (let attempt = 0; attempt < 20; attempt += 1) {
    const items = (await mailItems(email))
      .filter((item) => !seenIds.has(item.ID))
      .sort((a, b) => new Date(b.Created) - new Date(a.Created));
    const link = items.map((item) => confirmUrl(item.Content?.Body)).find(Boolean);
    if (link) {
      return link;
    }
    await new Promise((resolve) => setTimeout(resolve, 400));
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

  test('an unconfirmed account cannot sign in', async ({ page }) => {
    await page.goto('/login/');
    await page.locator('#user_login').fill(UNVERIFIED, { force: true });
    await page.locator('#user_pass').fill(PASSWORD, { force: true });
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/login\/?/);
    await expect(page.locator('#login_error')).toContainText('Confirm your email before signing in');
  });

  test('registration rejects a mismatch and confirms a new account by email', async ({ page }) => {
    wp('forget-register');
    const seenIds = new Set((await mailItems(`${REGISTER}@example.com`)).map((item) => item.ID));
    await page.goto('/register/');
    await page.locator('#abh-user-login').fill(REGISTER);
    await page.locator('#abh-user-email').fill(`${REGISTER}@example.com`);
    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill('Different-1');
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page.locator('.abh-register-errors')).toContainText('Passwords do not match.');

    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/abh_verify=sent/);
    await expect(page.locator('.abh-register .abh-login-title')).toHaveText('Check your email');

    const link = await confirmLink(`${REGISTER}@example.com`, seenIds);
    await page.goto(link);
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expectSignedIn(page);
  });
});
