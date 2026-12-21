const { test, expect } = require('@playwright/test');
const { execFileSync } = require('node:child_process');
const { clickFeaturedPoster, expectSignedIn, openFirstWriteup, signIn, signOut, PASSWORD } = require('./support/nav');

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
    await clickFeaturedPoster(page.locator('.abh-front-featured .abh-home-recent-cell').first());
    await expect(page).toHaveURL(/\/movie\/[^/]+\/?$/);
    await expect(page.locator('.abh-comment-verify')).toContainText('Confirm your email to join the discussion');
    await expect(page.locator('#comment')).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'I Watched This' })).toHaveCount(0);
    await expect(page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Someday', exact: true })).toBeVisible();
    await signOut(page);
  });

  test('a guest log is saved when an existing account signs in', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await openFirstWriteup(page);
    const movieUrl = page.url();
    const tmdb = await page.locator('.abh-guest-log').getAttribute('data-tmdb');
    await page.evaluate((id) => {
      localStorage.setItem('abh_guest_library', JSON.stringify({ [id]: { watched: true, rating: 0, poster: '' } }));
    }, tmdb);
    await page.reload();
    await expect(page.locator('.abh-guest-keep')).toBeVisible();

    await signIn(page, VERIFIED, PASSWORD, { redirectTo: movieUrl });
    await expect(page).toHaveURL((url) => url.pathname === '/');
    const featured = page.locator('.abh-front-featured a[href*="/movie/"]').first();
    const href = await featured.getAttribute('href');
    expect(href).toBeTruthy();
    await Promise.all([
      page.waitForURL(/\/movie\//, { timeout: 20_000 }),
      featured.click({ noWaitAfter: true }),
    ]).catch(async () => {
      await page.goto(href, { waitUntil: 'domcontentloaded', timeout: 15_000 }).catch(() => {});
    });
    await expect(page).toHaveURL(/\/movie\//, { timeout: 20_000 });
    await expect(page.locator('.movie-page-hero-journal')).toBeVisible({ timeout: 20_000 });
    await expect(
      page.locator('.movie-page-hero-journal-place').getByRole('button', { name: 'Saw it', exact: true })
    ).toHaveClass(/abh-icon-btn-active/, { timeout: 20_000 });
    await signOut(page);
  });

  test('registration keeps a guest log, signs in, and comments after email confirm', async ({ page }) => {
    wp('forget-register');
    await openFirstWriteup(page);
    const tmdb = await page.locator('.abh-guest-log').getAttribute('data-tmdb');
    await page.evaluate((id) => {
      localStorage.setItem('abh_guest_library', JSON.stringify({ [id]: { watched: true, rating: 0, poster: '' } }));
    }, tmdb);
    await page.reload();
    await page.getByRole('button', { name: 'Create a free account' }).evaluate((el) => el.click());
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
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expect(page.getByRole('heading', { name: 'Picks' })).toBeVisible();
    // Guest-log import may reload once it lands; wait that out so the confirm
    // link is not interrupted by that second navigation.
    await page.waitForFunction(() => {
      try {
        return sessionStorage.getItem('abh_guest_imported') === '1';
      } catch (err) {
        return true;
      }
    }, null, { timeout: 15_000 }).catch(() => {});
    await page.waitForLoadState('domcontentloaded').catch(() => {});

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
    await page.goto(confirm.url, { waitUntil: 'commit' }).catch(() => {});
    await page.waitForURL((url) => url.pathname === '/' || /\/movie\//.test(url.pathname), { timeout: 15_000 });
    await expect(page).not.toHaveURL(/\/login\/?/);
    if (!/\/movie\/[^/]+\/?$/.test(new URL(page.url()).pathname)) {
      await openFirstWriteup(page);
    }
    await expect(page.locator('#comment')).toBeVisible();
    await expect(page.locator('.abh-comment-verify')).toHaveCount(0);
  });

  test('registration from the register page lands on the homepage', async ({ page }) => {
    wp('forget-register');
    await page.context().clearCookies();
    await page.goto('/register/');
    await expect(page.locator('.abh-register .abh-login-title')).toHaveText('Join free');
    await page.locator('#abh-user-login').fill(REGISTER);
    await page.locator('#abh-user-email').fill(`${REGISTER}@example.com`);
    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expect(page.getByRole('heading', { name: 'Picks' })).toBeVisible();
    await page.context().clearCookies();
  });

  test('email confirmation for a new signup lands on the front page', async ({ page }) => {
    wp('forget-register');
    await page.context().clearCookies();
    await page.goto('/register/');
    await page.locator('#abh-user-login').fill(REGISTER);
    await page.locator('#abh-user-email').fill(`${REGISTER}@example.com`);
    await page.locator('#abh-user-pass').fill(PASSWORD);
    await page.locator('#abh-user-pass2').fill(PASSWORD);
    await page.getByRole('button', { name: 'Create account' }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/');
    const stored = wp('verify-redirect');
    expect(stored.ok).toBe(true);
    expect(stored.path === '/' || stored.path === '').toBe(true);
    expect(stored.stored === '' || new URL(stored.stored).pathname === '/').toBe(true);

    const confirm = wp('verify-link');
    if (confirm.error) {
      throw new Error(confirm.error);
    }
    await page.goto(confirm.url, { waitUntil: 'commit' }).catch(() => {});
    await page.waitForURL((url) => url.pathname === '/', { timeout: 15_000 });
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expect(page.getByRole('heading', { name: 'Picks' })).toBeVisible();
    await page.context().clearCookies();
  });

  test('a new Google account is sent to the front page', async () => {
    const landing = wp('google-signup-home');
    if (landing.error) {
      throw new Error(landing.error);
    }
    expect(landing.lands_home).toBe(true);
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
    await expect(page.locator('.abh-library-first-run')).toHaveCount(0);
    await expect(page.getByText('Love any of these and your personal picks will appear')).toHaveCount(0);
    await expect(page.locator('.abh-log-calendar')).toBeVisible();
    await expect(page.locator('.library-search-empty')).toHaveText(
      'No watched films yet. Mark a movie watched in your journal to start the list.'
    );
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

  test('signing in after a movie page lands on the homepage', async ({ page }) => {
    wp('clear-library', { ABH_TEST_LOGIN: VERIFIED });
    await page.context().clearCookies();
    await openFirstWriteup(page);
    await signIn(page, VERIFIED, PASSWORD);
    await expect(page).toHaveURL((url) => url.pathname === '/');
    await expectSignedIn(page);
    await signOut(page);
  });
});
