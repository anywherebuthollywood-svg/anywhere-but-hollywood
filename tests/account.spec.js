const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { expectSignedIn, openFirstWriteup, signIn, signOut, PASSWORD } = require('./support/nav');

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

// WCAG contrast ratio between the first register error's text and the first opaque
// background behind it, so a notice that renders white-on-white fails the suite.
async function errorContrast(page) {
  return page.locator('.abh-register-errors li').first().evaluate((item) => {
    const channels = (value) => (String(value).match(/[\d.]+/g) || []).map(Number);
    const luminance = (rgb) => {
      const linear = rgb.slice(0, 3).map((channel) => {
        const value = channel / 255;
        return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
      });
      return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
    };
    let node = item;
    let backdrop = null;
    while (node && !backdrop) {
      const color = channels(getComputedStyle(node).backgroundColor);
      if (color.length >= 3 && (color.length < 4 || color[3] === 1)) {
        backdrop = color;
      }
      node = node.parentElement;
    }
    const text = luminance(channels(getComputedStyle(item).color));
    const box = luminance(backdrop || [255, 255, 255]);
    return (Math.max(text, box) + 0.05) / (Math.min(text, box) + 0.05);
  });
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
    await signIn(page, UNVERIFIED, PASSWORD);
    await expectSignedIn(page);

    await page.goto('/');
    await page.locator('#primary article.type-movie h2.entry-title').first().click();
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    await expect(page.locator('.abh-comment-verify')).toContainText('Confirm your email to join the discussion');
    await expect(page.locator('#comment')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveCount(0);
    await expect(page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true })).toBeVisible();
    await signOut(page);
  });

  test('a guest rating is saved when an existing account signs in', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await openFirstWriteup(page);
    const movieUrl = page.url();
    await page.getByRole('radio', { name: '4 stars' }).click();
    await expect(page.locator('.abh-guest-keep')).toBeVisible();

    await signIn(page, VERIFIED, PASSWORD, { redirectTo: movieUrl });
    await expect(page.locator('.movie-page-hero-journal')).toBeVisible({ timeout: 20_000 });
    await expect(page.locator('.movie-page-hero-journal-stars [role="img"]')).toHaveAttribute('aria-label', /Rated 4\.0 out of 5/);
    await signOut(page);
  });

  test('registration keeps a guest rating, signs in, and comments after email confirm', async ({ page }) => {
    wp('forget-register');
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
    // An error nobody can read is worse than no error: the dark theme paints every
    // `li` with its light body colour, so assert the notice reads against its own box.
    expect(await errorContrast(page)).toBeGreaterThan(4.5);

    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/\/register\/?/);
    await expect(page.locator('.abh-register')).toContainText("You're in");
    await expect(page.locator('.abh-register')).toContainText('confirmation link');
    await expect(page.locator('.abh-signup-prompts')).toBeVisible();
    await expect(page.getByRole('link', { name: 'Find a film' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Back to the film' })).toHaveCount(0);
    await expectSignedIn(page);
    await page.getByRole('button', { name: 'Skip' }).click();
    await page.getByRole('button', { name: 'Skip' }).click();
    await page.getByRole('button', { name: 'Skip' }).click();
    await expect(page).toHaveURL(/\/library\/?/);

    // Signup hands the confirmation mail to the MTA inside the request, so assert
    // the plugin's own record of a successful wp_mail() rather than polling the
    // mail catcher, whose DevKinsta delivery is batched and can lag by minutes.
    expect(wp('verify-sent').sent).toBe(true);

    // Then redeem a link minted from the same code path the email uses, so the
    // confirm handler, verification flag, and sign-in are still covered.
    const confirm = wp('verify-link');
    if (confirm.error) {
      throw new Error(confirm.error);
    }
    await page.goto(confirm.url);
    await expect(page).not.toHaveURL(/\/login\/?/);
    await expectSignedIn(page);
    if (!/\/movie\/[^/]+\/?$/.test(new URL(page.url()).pathname)) {
      await openFirstWriteup(page);
    }
    await expect(page.locator('#comment')).toBeVisible();
    await expect(page.locator('.abh-comment-verify')).toHaveCount(0);
  });

  test('registration from the homepage asks a first-run question', async ({ page }) => {
    wp('forget-register');
    await page.context().clearCookies();
    await page.goto('/register/');
    await expect(page.locator('.abh-register .abh-login-title')).toHaveText('Join free');
    await page.locator('#abh-user-login').fill(REGISTER);
    await page.locator('#abh-user-email').fill(`${REGISTER}@example.com`);
    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL(/\/register\/?/);
    await expect(page.locator('.abh-register')).toContainText("You're in");
    const signup = page.locator('[data-abh-signup]');
    await expect(signup).toBeVisible();
    await expect(signup.locator('.abh-signup-step')).toContainText('Question 1 of 3');
    await expect(signup.locator('.abh-first-run-prompt')).toHaveCount(1);
    await expect(signup.getByRole('button', { name: 'Skip' })).toBeVisible();
    await expect(signup.getByRole('button', { name: 'Another question' })).toBeVisible();
    const question = signup.locator('.abh-first-run-q');
    const first = (await question.textContent()) || '';
    await signup.getByRole('button', { name: 'Another question' }).click();
    await expect(question).not.toHaveText(first);
    await signup.getByRole('button', { name: 'Skip' }).click();
    await expect(signup.locator('.abh-signup-step')).toContainText('Question 2 of 3');
    await signup.getByRole('button', { name: 'Skip' }).click();
    await expect(signup.locator('.abh-signup-step')).toContainText('Question 3 of 3');
    await signup.getByRole('button', { name: 'Skip' }).click();
    await expect(page).toHaveURL(/\/library\/?/);
    await expect(page.locator('.abh-mystuff-ask')).toHaveCount(0);
    await expect(page.locator('.abh-library-prompt--ongoing')).toHaveCount(0);
    await expectSignedIn(page);
    await signOut(page);
  });

  test('an empty library does not repeat the signup questions', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await signIn(page, VERIFIED, PASSWORD);
    await page.goto('/library/');
    await expect(page.locator('.abh-mystuff-ask')).toHaveCount(0);
    await expect(page.locator('main .abh-first-run-prompt')).toHaveCount(0);
    await expect(page.locator('.abh-library-prompt--ongoing')).toHaveCount(0);
    await signOut(page);
  });

  test('an empty calendar does not show first-run prompts', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await signIn(page, VERIFIED, PASSWORD);
    await page.goto('/library/?view=viewings');
    await expect(page.locator('main .abh-first-run-prompt')).toHaveCount(0);
    await signOut(page);
  });

  test('signing in from login lands on the homepage', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await page.context().clearCookies();
    await page.goto('/');
    await signIn(page, VERIFIED, PASSWORD);
    await expect(page).not.toHaveURL(/wp-admin/);
    await expect(page).not.toHaveURL(/\/library\/?$/);
    // Host-agnostic: the same suite runs against the .local alias, staging, or a
    // PLAYWRIGHT_BASE_URL override, so only the path may be asserted.
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expectSignedIn(page);
    await signOut(page);
  });

  test('signing in after a movie page returns to that movie', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await page.context().clearCookies();
    await openFirstWriteup(page);
    const moviePath = new URL(page.url()).pathname.replace(/\/?$/, '/');
    // The login page carries the referring writeup as redirect_to.
    await signIn(page, VERIFIED, PASSWORD);
    await expect(page).toHaveURL(new RegExp(`${moviePath.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}?$`));
    await expectSignedIn(page);
    await signOut(page);
  });
});
